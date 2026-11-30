<?php

namespace App\Http\Controllers\Feed;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FeedPosController extends Controller
{
    protected function getActiveShopId(): ?int
    {
        $user = auth()->user();
        if ($user->shop_id) {
            return $user->shop_id;
        }

        $sessionShopId = session('dashboard_shop_id');
        if ($sessionShopId) {
            return (int) $sessionShopId;
        }

        return Shop::where('status', 'active')->first()?->id;
    }

    public function index(Request $request): View
    {
        $shopId = $this->getActiveShopId();
        $shop = Shop::find($shopId);

        abort_if(! $shop, 404, 'No active shop available for Feeds POS counter.');

        // 1. Loose Feed Products (Open containers sold by KG & Grams)
        $looseProducts = InventoryItem::forShop($shopId)
            ->where('status', 'active')
            ->whereNotNull('selling_price')
            ->where('selling_price', '>', 0)
            ->where(function ($q) {
                $q->where('is_loose', true)
                  ->orWhere('product_type', 'loose')
                  ->orWhereIn('unit', ['KG', 'GRAM', 'kg', 'gm']);
            })
            ->with(['brand', 'category'])
            ->orderBy('item_name')
            ->get();

        // 2. Packaged Feeds, Sacks, Treats & Accessories (Bowls, Cages, Shampoo, Collars, Sealed Sacks)
        $packagedProducts = InventoryItem::forShop($shopId)
            ->where('status', 'active')
            ->whereNotNull('selling_price')
            ->where('selling_price', '>', 0)
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->where('is_loose', false)->orWhereNull('is_loose');
                })->where(function ($sub) {
                    $sub->whereNull('product_type')->orWhere('product_type', '!=', 'loose');
                })->whereNotIn('unit', ['KG', 'GRAM', 'kg', 'gm']);
            })
            ->with(['brand', 'category'])
            ->orderBy('item_name')
            ->get();

        return view('feed.pos.index', compact('shop', 'looseProducts', 'packagedProducts'));
    }

    public function search(Request $request): JsonResponse
    {
        $shopId = $this->getActiveShopId();
        $query = trim((string) $request->query('q', ''));

        if (empty($query)) {
            return response()->json([]);
        }

        $items = InventoryItem::forShop($shopId)
            ->where('status', 'active')
            ->whereNotNull('selling_price')
            ->where('selling_price', '>', 0)
            ->where(function ($q) use ($query) {
                $q->where('item_name', 'like', "%{$query}%")
                  ->orWhere('sku', 'like', "%{$query}%");
            })
            ->with(['brand:id,name', 'category:id,name'])
            ->limit(20)
            ->get();

        return response()->json($items);
    }

    public function store(Request $request): JsonResponse
    {
        $shopId = $this->getActiveShopId();
        $shop = Shop::findOrFail($shopId);
        $user = auth()->user();

        $validated = $request->validate([
            'customer_name' => 'nullable|string|max:150',
            'customer_phone' => 'nullable|string|max:50',
            'payment_method' => 'required|string|in:cash,card,bank_transfer,credit',
            'paid_amount' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|exists:inventory_items,id',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.line_total' => 'required|numeric|min:0',
        ]);

        return DB::transaction(function () use ($validated, $shop, $user) {
            // 1. Generate unique invoice number
            $lastSale = Sale::where('shop_id', $shop->id)
                ->where('invoice_no', 'like', 'PF-%')
                ->latest('id')
                ->first();

            $nextNumber = 1001;
            if ($lastSale && preg_match('/PF-(\d+)$/', $lastSale->invoice_no, $matches)) {
                $nextNumber = max(1001, ((int) $matches[1]) + 1);
            }
            $invoiceNo = 'PF-' . $nextNumber;
            while (Sale::where('shop_id', $shop->id)->where('invoice_no', $invoiceNo)->exists()) {
                $nextNumber++;
                $invoiceNo = 'PF-' . $nextNumber;
            }

            $lineItemsData = [];
            $grossSubtotal = 0.0;
            $itemsDiscountTotal = 0.0;

            // 2. Process and lock each inventory item
            foreach ($validated['items'] as $itemInput) {
                $itemId = (int) $itemInput['item_id'];
                $qty = (float) $itemInput['quantity'];
                $unitPrice = (float) $itemInput['unit_price'];
                $itemDiscount = (float) ($itemInput['discount'] ?? 0);
                $lineTotal = (float) $itemInput['line_total'];

                $product = InventoryItem::where('shop_id', $shop->id)
                    ->lockForUpdate()
                    ->findOrFail($itemId);

                // Stock availability check
                if ((float) $product->quantity < $qty) {
                    $unitLabel = $product->unit ?: 'units';
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock for '{$product->item_name}'. Available: {$product->quantity} {$unitLabel}, Requested: {$qty} {$unitLabel}."
                    ]);
                }

                // Decrement stock down to exact decimal
                $oldQty = (float) $product->quantity;
                $newQty = max(0, $oldQty - $qty);
                $oldSold = (float) $product->sold_quantity;
                $newSold = $oldSold + $qty;

                $product->update([
                    'quantity' => $newQty,
                    'sold_quantity' => $newSold,
                ]);

                // Record Inventory Transaction
                InventoryTransaction::create([
                    'shop_id' => $shop->id,
                    'inventory_item_id' => $product->id,
                    'transaction_type' => InventoryTransaction::TYPE_SALE,
                    'quantity' => -$qty,
                    'balance_before' => $oldQty,
                    'balance_after' => $newQty,
                    'unit_cost' => $product->purchase_price ?? 0,
                    'notes' => "Feeds POS counter sale {$invoiceNo}",
                    'created_by' => $user->id,
                ]);

                $grossSubtotal += ($qty * $unitPrice);
                $itemsDiscountTotal += $itemDiscount;

                $lineItemsData[] = [
                    'inventory_item_id' => $product->id,
                    'quantity' => $qty,
                    'unit_cost' => (float) ($product->purchase_price ?? 0),
                    'unit_price' => $unitPrice,
                    'discount' => $itemDiscount,
                    'line_total' => $lineTotal,
                ];
            }

            $billDiscount = (float) ($validated['discount'] ?? 0);
            $netTotal = max(0, round($grossSubtotal - $itemsDiscountTotal - $billDiscount, 2));
            $paidAmount = isset($validated['paid_amount']) ? (float) $validated['paid_amount'] : $netTotal;
            $changeAmount = max(0, round($paidAmount - $netTotal, 2));

            // 3. Create Sale record
            $sale = Sale::create([
                'shop_id' => $shop->id,
                'invoice_no' => $invoiceNo,
                'customer_name' => ($validated['customer_name'] ?? null) ?: 'Walk-in Customer',
                'customer_phone' => $validated['customer_phone'] ?? null,
                'total_items' => count($lineItemsData),
                'subtotal' => $grossSubtotal,
                'items_discount_total' => $itemsDiscountTotal,
                'discount' => $billDiscount,
                'total_amount' => $netTotal,
                'payment_method' => $validated['payment_method'],
                'paid_amount' => $paidAmount,
                'change_amount' => $changeAmount,
                'notes' => ($validated['notes'] ?? null) ?: 'Feeds & Pets counter sale',
                'created_by' => $user->id,
            ]);

            // 4. Create Sale Items
            foreach ($lineItemsData as $li) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'shop_id' => $shop->id,
                    'inventory_item_id' => $li['inventory_item_id'],
                    'quantity' => $li['quantity'],
                    'unit_cost' => $li['unit_cost'],
                    'unit_price' => $li['unit_price'],
                    'discount' => $li['discount'],
                    'line_total' => $li['line_total'],
                ]);
            }

            return response()->json([
                'success' => true,
                'invoice_no' => $sale->invoice_no,
                'sale_id' => $sale->id,
                'net_total' => $sale->total_amount,
                'receipt_url' => route('feed.pos.receipt', $sale),
                'message' => "Sale completed successfully! Invoice #{$sale->invoice_no} generated.",
            ]);
        });
    }

    public function receipt(Sale $sale): View
    {
        $shopId = $this->getActiveShopId();
        if ($sale->shop_id !== $shopId && ! auth()->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized access to invoice receipt.');
        }

        $sale->load(['shop', 'creator', 'items.inventoryItem']);

        return view('feed.pos.receipt', compact('sale'));
    }
}
