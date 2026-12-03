<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSaleReturnRequest;
use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Shop;
use App\Services\Finance\JournalEntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SaleReturnController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $shopId = $user->isSuperAdmin() ? $request->query('shop_id') : $user->shop_id;
        $search = trim((string) $request->query('search'));
        $refundMethod = $request->query('refund_method');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $query = SaleReturn::query()
            ->with(['shop', 'sale', 'customer', 'creator', 'items.inventoryItem'])
            ->when($shopId, fn ($q) => $q->where('sale_returns.shop_id', $shopId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('return_no', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%")
                        ->orWhereHas('sale', fn ($sq) => $sq->where('invoice_no', 'like', "%{$search}%"));
                });
            })
            ->when($refundMethod, fn ($q) => $q->where('refund_method', $refundMethod))
            ->when($startDate, fn ($q) => $q->whereDate('created_at', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('created_at', '<=', $endDate));

        $totalRefundAmount = (float) (clone $query)->sum('total_refund');
        $returns = $query->latest()->paginate(15)->withQueryString();

        return view('sales.returns.index', [
            'returns' => $returns,
            'totalRefundAmount' => $totalRefundAmount,
            'search' => $search,
            'refundMethod' => $refundMethod,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'shopId' => $shopId,
            'shops' => $user->isSuperAdmin() ? Shop::orderBy('name')->get() : collect(),
        ]);
    }

    public function invoiceItems(Request $request, Sale $sale): JsonResponse
    {
        $user = $request->user();
        if (! $user->isSuperAdmin() && $sale->shop_id !== $user->shop_id) {
            abort(403, 'Unauthorized.');
        }

        $sale->load(['items.inventoryItem.brand', 'customer']);

        $alreadyReturnedByItem = DB::table('sale_return_items')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->where('sale_returns.sale_id', $sale->id)
            ->whereNull('sale_returns.deleted_at')
            ->groupBy('sale_return_items.inventory_item_id')
            ->selectRaw('sale_return_items.inventory_item_id, COALESCE(SUM(sale_return_items.quantity), 0) as returned_qty')
            ->pluck('returned_qty', 'inventory_item_id');

        $items = $sale->items->map(function ($item) use ($alreadyReturnedByItem) {
            $soldQty = (float) $item->quantity;
            $returnedQty = (float) ($alreadyReturnedByItem[$item->inventory_item_id] ?? 0);
            $remainingQty = max(0, round($soldQty - $returnedQty, 2));
            $effectiveUnitPrice = $soldQty > 0 ? round((float) $item->line_total / $soldQty, 2) : (float) $item->unit_price;

            return [
                'inventory_item_id' => $item->inventory_item_id,
                'name' => $item->inventoryItem?->item_name ?? 'Item',
                'sku' => $item->inventoryItem?->sku ?? '',
                'brand' => $item->inventoryItem?->brand?->name ?? '',
                'sold_quantity' => $soldQty,
                'returned_quantity' => $returnedQty,
                'remaining_quantity' => $remainingQty,
                'unit_price' => $effectiveUnitPrice,
            ];
        })->filter(fn ($i) => $i['remaining_quantity'] > 0)->values();

        return response()->json([
            'sale_id' => $sale->id,
            'invoice_no' => $sale->invoice_no,
            'customer_id' => $sale->customer_id,
            'customer_name' => $sale->customer_name ?: ($sale->customer?->name ?? ''),
            'customer_phone' => $sale->customer_phone ?: ($sale->customer?->phone ?? ''),
            'payment_method' => $sale->payment_method,
            'due_amount' => (float) $sale->due_amount,
            'items' => $items,
        ]);
    }

    public function store(StoreSaleReturnRequest $request, JournalEntryService $journalService): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $shopId = $user->isSuperAdmin()
            ? (int) ($request->input('shop_id') ?: session('dashboard_shop_id') ?: Shop::firstOrFail()->id)
            : $user->shop_id;

        $shop = Shop::findOrFail($shopId);

        $saleReturn = DB::transaction(function () use ($validated, $shop, $user): SaleReturn {
            $lastReturn = SaleReturn::where('shop_id', $shop->id)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            $nextNumber = 1001;
            if ($lastReturn && preg_match('/(\d+)$/', $lastReturn->return_no, $matches)) {
                $nextNumber = max(1001, ((int) $matches[1]) + 1);
            }

            $returnNo = 'RET-' . $nextNumber;
            while (SaleReturn::where('shop_id', $shop->id)->where('return_no', $returnNo)->exists()) {
                $nextNumber++;
                $returnNo = 'RET-' . $nextNumber;
            }

            $linkedSale = null;
            $soldQtyByItem = [];
            $alreadyReturnedByItem = [];

            if (!empty($validated['sale_id'])) {
                $linkedSale = Sale::where('shop_id', $shop->id)
                    ->with('items')
                    ->lockForUpdate()
                    ->findOrFail($validated['sale_id']);

                foreach ($linkedSale->items as $si) {
                    $soldQtyByItem[$si->inventory_item_id] = ($soldQtyByItem[$si->inventory_item_id] ?? 0) + (float) $si->quantity;
                }

                $alreadyReturnedByItem = DB::table('sale_return_items')
                    ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                    ->where('sale_returns.sale_id', $linkedSale->id)
                    ->whereNull('sale_returns.deleted_at')
                    ->groupBy('sale_return_items.inventory_item_id')
                    ->selectRaw('sale_return_items.inventory_item_id, COALESCE(SUM(sale_return_items.quantity), 0) as returned_qty')
                    ->pluck('returned_qty', 'inventory_item_id')
                    ->all();
            }

            // Aggregate quantities per product for invoice cap validation
            $requestedQtyByItem = [];
            foreach ($validated['items'] as $row) {
                $itemId = (int) $row['inventory_item_id'];
                $requestedQtyByItem[$itemId] = ($requestedQtyByItem[$itemId] ?? 0) + (float) $row['quantity'];
            }

            if ($linkedSale) {
                foreach ($requestedQtyByItem as $itemId => $reqQty) {
                    $soldQty = (float) ($soldQtyByItem[$itemId] ?? 0);
                    $alreadyReturned = (float) ($alreadyReturnedByItem[$itemId] ?? 0);
                    $remaining = max(0, round($soldQty - $alreadyReturned, 2));

                    if ($soldQty <= 0) {
                        throw ValidationException::withMessages([
                            'items' => "Selected product is not part of Invoice #{$linkedSale->invoice_no}.",
                        ]);
                    }
                    if ($reqQty > $remaining) {
                        throw ValidationException::withMessages([
                            'items' => "Return quantity ({$reqQty}) exceeds remaining returnable quantity ({$remaining}) on Invoice #{$linkedSale->invoice_no}.",
                        ]);
                    }
                }
            }

            $lineItemsData = [];
            $totalRefund = 0.0;

            foreach ($validated['items'] as $itemInput) {
                $qty = round((float) $itemInput['quantity'], 2);
                $unitPrice = round((float) $itemInput['unit_price'], 2);
                if ($qty <= 0) {
                    continue;
                }

                $product = InventoryItem::query()
                    ->lockForUpdate()
                    ->where('shop_id', $shop->id)
                    ->findOrFail($itemInput['inventory_item_id']);

                $oldStock = (float) $product->quantity;
                $product->quantity = round($oldStock + $qty, 2);
                $product->sold_quantity = max(0, round((float) $product->sold_quantity - $qty, 2));
                $product->save();

                $lineTotal = round($qty * $unitPrice, 2);
                $totalRefund = round($totalRefund + $lineTotal, 2);

                $lineItemsData[] = [
                    'product' => $product,
                    'quantity' => $qty,
                    'unit_cost' => (float) ($product->purchase_price ?? 0),
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'old_stock' => $oldStock,
                    'new_stock' => (float) $product->quantity,
                ];
            }

            if (empty($lineItemsData)) {
                throw ValidationException::withMessages([
                    'items' => 'Return must include at least one valid product with quantity greater than zero.',
                ]);
            }

            $refundMethod = $validated['refund_method'];
            $customerId = $validated['customer_id'] ?? $linkedSale?->customer_id;
            $customer = null;

            if ($customerId) {
                $customer = Customer::where('shop_id', $shop->id)
                    ->lockForUpdate()
                    ->findOrFail($customerId);
            }

            if ($refundMethod === 'credit_adjustment') {
                if (! $customer) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'Please select a registered customer to adjust their credit balance.',
                    ]);
                }

                $currentBal = round((float) $customer->current_balance, 2);
                if ($totalRefund > $currentBal) {
                    throw ValidationException::withMessages([
                        'refund_method' => "Credit adjustment (Rs. " . number_format($totalRefund, 2) . ") cannot exceed customer's current due balance (Rs. " . number_format($currentBal, 2) . ").",
                    ]);
                }

                $remainingToSettle = $totalRefund;

                if ($linkedSale && (float) $linkedSale->due_amount > 0) {
                    $apply = min((float) $linkedSale->due_amount, $remainingToSettle);
                    $newDue = max(0, round((float) $linkedSale->due_amount - $apply, 2));
                    $linkedSale->update([
                        'due_amount' => $newDue,
                        'payment_status' => $newDue <= 0 ? 'paid' : ((float) $linkedSale->paid_amount > 0 ? 'partial' : 'due'),
                    ]);
                    $remainingToSettle = round($remainingToSettle - $apply, 2);
                }

                if ($remainingToSettle > 0) {
                    $openInvoices = Sale::where('customer_id', $customer->id)
                        ->where('due_amount', '>', 0)
                        ->when($linkedSale, fn ($q) => $q->where('id', '!=', $linkedSale->id))
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    foreach ($openInvoices as $inv) {
                        if ($remainingToSettle <= 0) {
                            break;
                        }
                        $apply = min((float) $inv->due_amount, $remainingToSettle);
                        $newDue = max(0, round((float) $inv->due_amount - $apply, 2));
                        $inv->update([
                            'due_amount' => $newDue,
                            'payment_status' => $newDue <= 0 ? 'paid' : ((float) $inv->paid_amount > 0 ? 'partial' : 'due'),
                        ]);
                        $remainingToSettle = round($remainingToSettle - $apply, 2);
                    }
                }

                $customer->update([
                    'current_balance' => max(0, round($currentBal - $totalRefund, 2)),
                ]);
            }

            $customerName = trim((string) ($validated['customer_name'] ?? ''));
            $customerPhone = trim((string) ($validated['customer_phone'] ?? ''));
            if ($customer) {
                $customerName = $customerName !== '' ? $customerName : $customer->name;
                $customerPhone = $customerPhone !== '' ? $customerPhone : ($customer->phone ?? '');
            } elseif ($linkedSale) {
                $customerName = $customerName !== '' ? $customerName : ($linkedSale->customer_name ?? '');
                $customerPhone = $customerPhone !== '' ? $customerPhone : ($linkedSale->customer_phone ?? '');
            }

            $saleReturn = SaleReturn::create([
                'shop_id' => $shop->id,
                'return_no' => $returnNo,
                'sale_id' => $linkedSale?->id,
                'customer_id' => $customer?->id,
                'customer_name' => $customerName !== '' ? $customerName : null,
                'customer_phone' => $customerPhone !== '' ? $customerPhone : null,
                'total_items' => count($lineItemsData),
                'total_refund' => $totalRefund,
                'refund_method' => $refundMethod,
                'reason' => trim($validated['reason']),
                'notes' => $validated['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            foreach ($lineItemsData as $item) {
                SaleReturnItem::create([
                    'sale_return_id' => $saleReturn->id,
                    'shop_id' => $shop->id,
                    'inventory_item_id' => $item['product']->id,
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                    'unit_price' => $item['unit_price'],
                    'line_total' => $item['line_total'],
                ]);

                InventoryTransaction::create([
                    'shop_id' => $shop->id,
                    'sale_id' => $linkedSale?->id,
                    'inventory_item_id' => $item['product']->id,
                    'transaction_type' => InventoryTransaction::TYPE_CUSTOMER_RETURN,
                    'quantity' => $item['quantity'],
                    'balance_before' => $item['old_stock'],
                    'balance_after' => $item['new_stock'],
                    'unit_cost' => $item['unit_cost'],
                    'unit_sale_price' => $item['unit_price'],
                    'notes' => "POS Return #{$returnNo}: " . trim($validated['reason']),
                    'created_by' => $user->id,
                ]);
            }

            return $saleReturn;
        });

        try {
            $journalService->recordSaleReturnEntry($saleReturn);
        } catch (\Throwable) {
            // Gracefully continue if accounts are not configured
        }

        return redirect()
            ->route('sales.returns.show', $saleReturn)
            ->with('success', "Return #{$saleReturn->return_no} processed and stock restored successfully.");
    }

    public function show(Request $request, SaleReturn $saleReturn): View
    {
        $this->authorizeReturnShop($request->user(), $saleReturn);

        $saleReturn->load(['shop', 'sale', 'customer', 'creator', 'items.inventoryItem.brand']);

        return view('sales.returns.show', [
            'saleReturn' => $saleReturn,
        ]);
    }

    public function receipt(Request $request, SaleReturn $saleReturn): View
    {
        $this->authorizeReturnShop($request->user(), $saleReturn);

        $saleReturn->load(['shop', 'sale', 'customer', 'creator', 'items.inventoryItem']);

        return view('sales.returns.receipt', [
            'saleReturn' => $saleReturn,
        ]);
    }

    private function authorizeReturnShop($user, SaleReturn $saleReturn): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        if ($saleReturn->shop_id !== $user->shop_id) {
            abort(403, 'Unauthorized. This return belongs to a different shop.');
        }
    }
}
