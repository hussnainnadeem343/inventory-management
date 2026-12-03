<?php

namespace App\Http\Controllers\Inventory;

use App\Exports\ProductsSampleExport;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\ProductBatch;
use App\Models\Shop;
use App\Services\ProductSpreadsheetSchema;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

class ProductImportController extends Controller
{
    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $user->isShopAdmin() || $user->hasPermission('products.import'), 403, 'Unauthorized to import products.');

        $shops = $user->isSuperAdmin() ? Shop::where('status', 'active')->orderBy('name')->get() : collect();
        $targetShop = $this->resolveTargetShop($request);
        $isLubeBusiness = $targetShop ? $targetShop->isLube() : false;

        return view('products.import', [
            'shops' => $shops,
            'targetShop' => $targetShop,
            'isLubeBusiness' => $isLubeBusiness,
        ]);
    }

    public function sampleTemplate(Request $request): StreamedResponse|BinaryFileResponse
    {
        $shop = $this->resolveTargetShop($request);
        $isLube = $shop ? $shop->isLube() : false;

        if (strtolower((string) $request->query('format')) === 'xlsx') {
            $filename = 'products_sample_' . ($isLube ? 'lube' : 'retail') . '.xlsx';

            return Excel::download(new ProductsSampleExport($isLube), $filename);
        }

        $definition = ProductSpreadsheetSchema::sampleDefinition($isLube);
        $columns = $definition['headings'];
        $sampleData = $definition['rows'];

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="products_sample_template.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($columns, $sampleData): void {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM so Excel opens it with proper encoding
            fputs($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $columns);
            foreach ($sampleData as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, 200, $headers);
    }

    public function import(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $user->isShopAdmin() || $user->hasPermission('products.import'), 403, 'Unauthorized to import products.');

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240'],
            'shop_id' => ['nullable', 'exists:shops,id'],
        ]);

        $shop = $this->resolveTargetShop($request);
        abort_if(! $shop, 404, 'No active shop found for product import.');

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        $rows = [];
        if (in_array($extension, ['csv', 'txt'], true)) {
            $rows = $this->parseCsv($file->getRealPath());
        } else {
            $rows = $this->parseExcel($file, $extension);
        }

        if (empty($rows)) {
            return back()->with('error', 'The uploaded file is empty or could not be parsed.');
        }

        // Locate the header row (normally row 0, skip any leading blank rows or Excel 'sep=' directive)
        $headers = [];
        while (! empty($rows)) {
            $candidate = array_shift($rows);
            $nonEmpty = array_filter($candidate, fn ($v) => $v !== null && trim((string) $v) !== '');
            if (empty($nonEmpty)) {
                continue;
            }
            $firstCell = strtolower(trim((string) ($candidate[0] ?? '')));
            if (count($nonEmpty) === 1 && str_starts_with($firstCell, 'sep=')) {
                continue;
            }
            $headers = $candidate;
            break;
        }

        $headerMap = $this->mapHeaders($headers);

        if (! isset($headerMap['item_name'])) {
            return back()->with('error', "Could not find 'Item Name' header column in the uploaded file. Please use the sample template.");
        }

        $successCount = 0;
        $skippedCount = 0;
        $failedRecords = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $rowIndex => $rawRow) {
                $rowNumber = $rowIndex + 2; // account for header and 1-based indexing

                if (empty(array_filter($rawRow, fn ($v) => $v !== null && trim((string) $v) !== ''))) {
                    continue; // Skip entirely empty rows
                }

                $itemName = trim((string) ($rawRow[$headerMap['item_name']] ?? ''));
                $rawSku = isset($headerMap['sku']) ? trim((string) ($rawRow[$headerMap['sku']] ?? '')) : '';
                $brandName = isset($headerMap['brand']) ? trim((string) ($rawRow[$headerMap['brand']] ?? '')) : '';
                $categoryName = isset($headerMap['category']) ? trim((string) ($rawRow[$headerMap['category']] ?? '')) : '';

                if ($itemName === '') {
                    $failedRecords[] = [
                        'row' => $rowNumber,
                        'item_name' => '(Blank)',
                        'sku' => $rawSku,
                        'brand' => $brandName,
                        'category' => $categoryName,
                        'reason' => 'Missing item name.',
                    ];
                    $skippedCount++;
                    continue;
                }

                $sku = $rawSku;
                if ($sku === '' || $sku === '-') {
                    $sku = 'SKU-' . strtoupper(Str::random(7));
                }

                // Check duplicate SKU in same shop
                if (InventoryItem::where('shop_id', $shop->id)->where('sku', $sku)->exists()) {
                    $failedRecords[] = [
                        'row' => $rowNumber,
                        'item_name' => $itemName,
                        'sku' => $sku,
                        'brand' => $brandName,
                        'category' => $categoryName,
                        'reason' => "SKU '{$sku}' already exists.",
                    ];
                    $skippedCount++;
                    continue;
                }

                // Resolve Brand & Category IDs (lookup first so duplicate check won't leave orphan records)
                $existingBrand = ($brandName !== '' && $brandName !== '-')
                    ? Brand::where('shop_id', $shop->id)->whereRaw('LOWER(name) = ?', [strtolower($brandName)])->first()
                    : null;
                $existingCategory = ($categoryName !== '' && $categoryName !== '-')
                    ? Category::where('shop_id', $shop->id)->whereRaw('LOWER(name) = ?', [strtolower($categoryName)])->first()
                    : null;

                // Check if same product (Name + Brand + Category) already exists in this shop
                $canCheckDuplicateProduct = ($brandName === '' || $brandName === '-' || $existingBrand !== null)
                    && ($categoryName === '' || $categoryName === '-' || $existingCategory !== null);

                if ($canCheckDuplicateProduct) {
                    $duplicateProductExists = InventoryItem::where('shop_id', $shop->id)
                        ->whereRaw('LOWER(item_name) = ?', [strtolower($itemName)])
                        ->when(
                            $existingBrand !== null,
                            fn ($q) => $q->where('brand_id', $existingBrand->id),
                            fn ($q) => $q->whereNull('brand_id')
                        )
                        ->when(
                            $existingCategory !== null,
                            fn ($q) => $q->where('category_id', $existingCategory->id),
                            fn ($q) => $q->whereNull('category_id')
                        )
                        ->exists();

                    if ($duplicateProductExists) {
                        $failedRecords[] = [
                            'row' => $rowNumber,
                            'item_name' => $itemName,
                            'sku' => $sku,
                            'brand' => $brandName,
                            'category' => $categoryName,
                            'reason' => 'Product with the same Brand and Category already exists.',
                        ];
                        $skippedCount++;
                        continue;
                    }
                }

                // Brand auto-creation or lookup
                $brandId = $existingBrand?->id;
                if ($brandId === null && $brandName !== '' && $brandName !== '-') {
                    $brand = Brand::firstOrCreate(
                        ['shop_id' => $shop->id, 'name' => $brandName],
                        ['status' => 'active', 'created_by' => $user->id]
                    );
                    $brandId = $brand->id;
                }

                // Category auto-creation or lookup
                $categoryId = $existingCategory?->id;
                if ($categoryId === null && $categoryName !== '' && $categoryName !== '-') {
                    $category = Category::firstOrCreate(
                        ['shop_id' => $shop->id, 'name' => $categoryName],
                        ['status' => 'active', 'created_by' => $user->id]
                    );
                    $categoryId = $category->id;
                }

                $rawPackSize = isset($headerMap['pack_size']) ? trim((string) ($rawRow[$headerMap['pack_size']] ?? '')) : '';
                $packSize = $this->parseNumericNullable($rawPackSize);

                $rawLiters = isset($headerMap['liters']) ? trim((string) ($rawRow[$headerMap['liters']] ?? '')) : '';
                $liters = $this->parseNumericNullable($rawLiters);

                $unit = isset($headerMap['unit']) ? strtoupper(trim((string) ($rawRow[$headerMap['unit']] ?? ''))) : '';
                if ($unit === '' || $unit === '-') {
                    $unit = 'PCS';
                }
                $unit = Str::limit($unit, 20, '');

                // Resolve Lube classification if provided
                $rawNature = isset($headerMap['product_nature']) ? strtolower(trim((string) ($rawRow[$headerMap['product_nature']] ?? ''))) : '';
                $rawSubType = isset($headerMap['oil_sub_type']) ? strtolower(trim((string) ($rawRow[$headerMap['oil_sub_type']] ?? ''))) : '';

                $isOil = str_contains($rawNature, 'oil') || str_contains($rawNature, 'lubricant') || in_array($rawSubType, ['packaged', 'loose', 'drum'], true);
                $productType = 'standard';
                $isLoose = false;

                if ($shop->isLube() && $isOil) {
                    if ($rawSubType === 'loose') {
                        $productType = 'loose';
                        $isLoose = true;
                        $liters = 1.0;
                        $packSize = 1.0;
                        if (! isset($headerMap['unit']) || trim((string) ($rawRow[$headerMap['unit']] ?? '')) === '') {
                            $unit = 'LTR';
                        }
                    } elseif ($rawSubType === 'drum') {
                        $productType = 'drum';
                        $isLoose = false;
                        $liters = $liters ?? $packSize;
                        $packSize = $liters;
                        if (! isset($headerMap['unit']) || trim((string) ($rawRow[$headerMap['unit']] ?? '')) === '') {
                            $unit = 'DRUM';
                        }
                    } else {
                        // Packaged oil can / bottle
                        $productType = 'standard';
                        $isLoose = false;
                        $liters = $liters ?? $packSize;
                        $packSize = $liters ?? $packSize;
                    }
                } else {
                    $liters = $shop->isLube() ? null : $liters;
                }

                $purchasePrice = isset($headerMap['purchase_price']) ? max(0, (float) ($rawRow[$headerMap['purchase_price']] ?? 0)) : 0;
                $sellingPrice = isset($headerMap['selling_price']) ? max(0, (float) ($rawRow[$headerMap['selling_price']] ?? 0)) : 0;
                $openingStock = isset($headerMap['opening_stock']) ? max(0, (float) ($rawRow[$headerMap['opening_stock']] ?? 0)) : 0;
                $alertQuantity = isset($headerMap['alert_quantity']) ? max(0, (int) ($rawRow[$headerMap['alert_quantity']] ?? 5)) : 5;

                $status = 'active';
                if (isset($headerMap['status'])) {
                    $rawStatus = strtolower(trim((string) ($rawRow[$headerMap['status']] ?? 'active')));
                    if (in_array($rawStatus, ['active', 'inactive'], true)) {
                        $status = $rawStatus;
                    }
                }

                $expiryDate = null;
                if (isset($headerMap['expiry_date'])) {
                    $rawExpiry = trim((string) ($rawRow[$headerMap['expiry_date']] ?? ''));
                    if ($rawExpiry !== '' && strtoupper($rawExpiry) !== 'N/A') {
                        try {
                            $expiryDate = Carbon::parse($rawExpiry)->format('Y-m-d');
                        } catch (\Throwable) {
                            $expiryDate = null;
                        }
                    }
                }

                $product = InventoryItem::create([
                    'shop_id' => $shop->id,
                    'item_name' => $itemName,
                    'sku' => $sku,
                    'brand_id' => $brandId,
                    'category_id' => $categoryId,
                    'pack_size' => $packSize,
                    'liters' => $liters,
                    'unit' => $unit,
                    'product_type' => $productType,
                    'is_loose' => $isLoose,
                    'purchase_price' => $purchasePrice,
                    'selling_price' => $sellingPrice,
                    'initial_quantity' => $openingStock,
                    'quantity' => $openingStock,
                    'sold_quantity' => 0,
                    'alert_quantity' => $alertQuantity,
                    'expiry_date' => $expiryDate,
                    'status' => $status,
                    'created_by' => $user->id,
                ]);

                if ($openingStock > 0) {
                    $batch = ProductBatch::create([
                        'shop_id' => $shop->id,
                        'inventory_item_id' => $product->id,
                        'batch_no' => 'BATCH-001',
                        'purchase_price' => $purchasePrice,
                        'selling_price' => $sellingPrice,
                        'initial_quantity' => $openingStock,
                        'quantity' => $openingStock,
                        'expiry_date' => $expiryDate,
                        'status' => 'active',
                        'created_by' => $user->id,
                    ]);

                    InventoryTransaction::create([
                        'shop_id' => $shop->id,
                        'inventory_item_id' => $product->id,
                        'product_batch_id' => $batch->id,
                        'transaction_type' => InventoryTransaction::TYPE_STOCK_IN,
                        'quantity' => $openingStock,
                        'balance_before' => 0,
                        'balance_after' => $openingStock,
                        'unit_cost' => $purchasePrice,
                        'unit_sale_price' => $sellingPrice,
                        'expiry_date' => $expiryDate,
                        'notes' => 'Bulk Import Opening Stock',
                        'created_by' => $user->id,
                    ]);
                }

                $successCount++;
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Import failed due to an unexpected error: ' . $e->getMessage());
        }

        $redirectParams = $user->isSuperAdmin() ? ['shop_id' => $shop->id] : [];
        $message = "Imported {$successCount} products successfully into {$shop->name}!";

        if ($skippedCount > 0) {
            return redirect()
                ->route('products.import.create', $redirectParams)
                ->with('warning', "Imported {$successCount} products into {$shop->name}. {$skippedCount} record(s) failed to upload. See Failed Record table below.")
                ->with('failed_records', $failedRecords);
        }

        return redirect()
            ->route('products.import.create', $redirectParams)
            ->with('success', $message);
    }

    private function resolveTargetShop(Request $request): ?Shop
    {
        $user = $request->user();
        if ($user->isSuperAdmin()) {
            $shopId = $request->input('shop_id') ?: $request->query('shop_id') ?: session('dashboard_shop_id');
            if ($shopId) {
                return Shop::find($shopId);
            }

            return Shop::where('status', 'active')->first() ?? Shop::first();
        }

        return $user->shop;
    }

    private function parseNumericNullable(string $raw): ?float
    {
        if ($raw === '' || $raw === '-') {
            return null;
        }

        if (is_numeric($raw)) {
            return max(0, (float) $raw);
        }

        if (preg_match('/([0-9]+(?:\.[0-9]+)?)/', $raw, $matches)) {
            return max(0, (float) $matches[1]);
        }

        return null;
    }

    private function parseCsv(string $path): array
    {
        $rows = [];
        if (($handle = fopen($path, 'r')) !== false) {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                fclose($handle);
                return [];
            }

            // Detect delimiter (comma, semicolon, or tab) from the header line
            $delimiter = ',';
            $commaCount = substr_count($firstLine, ',');
            $semiCount = substr_count($firstLine, ';');
            $tabCount = substr_count($firstLine, "\t");
            if ($semiCount > $commaCount && $semiCount >= $tabCount) {
                $delimiter = ';';
            } elseif ($tabCount > $commaCount && $tabCount > $semiCount) {
                $delimiter = "\t";
            }

            rewind($handle);
            while (($data = fgetcsv($handle, 8192, $delimiter)) !== false) {
                $rows[] = $data;
            }
            fclose($handle);
        }

        return $rows;
    }

    private function parseExcel(UploadedFile $file, string $extension): array
    {
        $readerType = match ($extension) {
            'xls' => ExcelFormat::XLS,
            'xlsx' => ExcelFormat::XLSX,
            default => null,
        };

        try {
            $sheets = Excel::toArray(new class {}, $file, null, $readerType);
            if (! empty($sheets[0])) {
                return $sheets[0];
            }
        } catch (\Throwable) {
            // Fall through to PhpSpreadsheet auto-detection (handles .tmp paths)
        }

        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
            return $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } catch (\Throwable) {
            return [];
        }
    }

    private function mapHeaders(array $headers): array
    {
        $map = [];
        foreach ($headers as $index => $raw) {
            $h = (string) $raw;
            // Strip UTF-8 BOM, UTF-16 BOM, non-breaking spaces, and zero-width characters
            $h = str_replace(["\xEF\xBB\xBF", "\xFF\xFE", "\xFE\xFF", "\xC2\xA0", "\u{200B}"], '', $h);
            $h = strtolower(trim($h));
            $h = str_replace([' ', '_', '-', '(', ')', '.', '/', '"', "'"], '', $h);

            if (in_array($h, ['itemname', 'name', 'productname', 'item', 'product'], true)) {
                $map['item_name'] = $index;
            } elseif (in_array($h, ['sku', 'code', 'barcode', 'itemcode', 'skubarcode'], true)) {
                $map['sku'] = $index;
            } elseif (in_array($h, ['brand', 'brandname'], true)) {
                $map['brand'] = $index;
            } elseif (in_array($h, ['category', 'categoryname', 'cat'], true)) {
                $map['category'] = $index;
            } elseif (in_array($h, ['productclassification', 'productnature', 'classification', 'nature', 'producttype'], true)) {
                $map['product_nature'] = $index;
            } elseif (in_array($h, ['oilsubtype', 'oiltype', 'subtype'], true)) {
                $map['oil_sub_type'] = $index;
            } elseif (in_array($h, ['volumeliters', 'volume', 'liters', 'liter', 'ltr', 'canbottlevolumeliters'], true)) {
                $map['liters'] = $index;
            } elseif (in_array($h, ['packsize', 'pack', 'size', 'packsizepiecesperpack'], true)) {
                $map['pack_size'] = $index;
            } elseif (in_array($h, ['measureunit', 'unit', 'uom'], true)) {
                $map['unit'] = $index;
            } elseif (in_array($h, ['purchaseprice', 'purchasepricers', 'costprice', 'cost', 'buyprice'], true)) {
                $map['purchase_price'] = $index;
            } elseif (in_array($h, ['sellingprice', 'sellingpricers', 'saleprice', 'retailprice', 'price'], true)) {
                $map['selling_price'] = $index;
            } elseif (in_array($h, ['openingstock', 'remainingstock', 'stock', 'quantity', 'qty', 'initialqty'], true)) {
                $map['opening_stock'] = $index;
            } elseif (in_array($h, ['lowstockalertquantity', 'alertquantity', 'alertqty', 'minstock', 'lowstockalert'], true)) {
                $map['alert_quantity'] = $index;
            } elseif (in_array($h, ['expirydate', 'expiry', 'expdate'], true)) {
                $map['expiry_date'] = $index;
            } elseif ($h === 'status') {
                $map['status'] = $index;
            }
        }

        return $map;
    }
}
