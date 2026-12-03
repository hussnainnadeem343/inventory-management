<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSaleRequest;
use App\Models\CounterOpening;
use App\Models\Customer;
use App\Models\Finance\Account;
use App\Models\Finance\Payment;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shop;
use App\Services\Finance\JournalEntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SaleController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $shopId = $user->isSuperAdmin() ? $request->query('shop_id') : $user->shop_id;
        $search = trim((string) $request->query('search'));
        $paymentMethod = $request->query('payment_method');
        $paymentStatus = $request->query('payment_status');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $query = Sale::query()
            ->with(['shop', 'creator', 'customer', 'items.inventoryItem'])
            ->when($shopId, fn ($q) => $q->where('sales.shop_id', $shopId))
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_no', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            })
            ->when($paymentMethod, fn ($q) => $q->where('payment_method', $paymentMethod))
            ->when($paymentStatus, function ($q, $paymentStatus) {
                if ($paymentStatus === 'unpaid') {
                    $q->where('due_amount', '>', 0);
                } else {
                    $q->where('payment_status', $paymentStatus);
                }
            })
            ->when($startDate, fn ($q) => $q->whereDate('created_at', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('created_at', '<=', $endDate));

        $totalSalesAmount = (clone $query)->sum('total_amount');
        $totalDueAmount = (clone $query)->sum('due_amount');
        $sales = $query->latest()->paginate(15)->withQueryString();

        return view('sales.index', [
            'sales' => $sales,
            'totalSalesAmount' => (float) $totalSalesAmount,
            'totalDueAmount' => (float) $totalDueAmount,
            'search' => $search,
            'paymentMethod' => $paymentMethod,
            'paymentStatus' => $paymentStatus,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'shopId' => $shopId,
            'shops' => $user->isSuperAdmin() ? Shop::orderBy('name')->get() : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $shops = collect();

        if ($user->isSuperAdmin()) {
            $shops = Shop::where('status', 'active')->orderBy('name')->get();
            $shopId = $request->query('shop_id') ? (int) $request->query('shop_id') : session('dashboard_shop_id', $shops->first()?->id);
            $currentShop = $shopId ? $shops->firstWhere('id', $shopId) : $shops->first();
            $shopId = $currentShop?->id;
        } else {
            $shopId = $user->shop_id;
            $currentShop = $user->shop;
        }

        abort_if(! $currentShop, 404, 'No active shop available for POS billing.');

        // Load active items with remaining stock for fast instant search
        $products = InventoryItem::query()
            ->where('shop_id', $shopId)
            ->where('status', 'active')
            ->with([
                'brand:id,name',
                'category:id,name',
                'batches' => fn ($q) => $q->active()->fifo(),
            ])
            ->orderBy('item_name')
            ->get(['id', 'item_name', 'sku', 'brand_id', 'category_id', 'quantity', 'selling_price', 'pack_size', 'unit']);

        $customers = Customer::query()
            ->where('shop_id', $shopId)
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'current_balance', 'credit_limit']);

        $recentSales = Sale::query()
            ->where('shop_id', $shopId)
            ->latest('id')
            ->limit(50)
            ->get(['id', 'invoice_no', 'customer_id', 'customer_name', 'total_amount', 'due_amount', 'created_at']);

        $counterState = CounterOpening::resolveDailyStateForUser($user);

        return view('sales.create', [
            'currentShop' => $currentShop,
            'shops' => $shops,
            'products' => $products,
            'customers' => $customers,
            'recentSales' => $recentSales,
            ...$counterState,
        ]);
    }

    public function openCounter(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = now()->toDateString();

        $shopId = $user->isSuperAdmin()
            ? (int) ($request->input('shop_id') ?: session('dashboard_shop_id') ?: Shop::value('id'))
            : $user->shop_id;

        $existing = CounterOpening::where('user_id', $user->id)
            ->whereDate('opened_date', $today)
            ->first();

        if ($existing) {
            return response()->json([
                'success' => true,
                'already_opened' => true,
                'opened_at' => $existing->opened_at?->toIso8601String(),
                'message' => 'Counter is already open for today.',
            ]);
        }

        $opening = CounterOpening::create([
            'shop_id' => $shopId,
            'user_id' => $user->id,
            'opened_date' => $today,
            'opened_at' => now(),
        ]);

        session(["pos_open_counter_popup_seen_{$user->id}_{$today}" => true]);

        return response()->json([
            'success' => true,
            'already_opened' => false,
            'opened_at' => $opening->opened_at->toIso8601String(),
            'message' => 'Counter opened successfully for today.',
        ]);
    }

    public function store(StoreSaleRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $shopId = $user->isSuperAdmin()
            ? (int) ($request->input('shop_id') ?: session('dashboard_shop_id') ?: Shop::first()->id)
            : $user->shop_id;

        $shop = Shop::findOrFail($shopId);

        $sale = DB::transaction(function () use ($validated, $shop, $user): Sale {
            // Generate clean, short unique invoice number: INV-1001, INV-1002...
            $lastSale = Sale::where('shop_id', $shop->id)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            $nextNumber = 1001;
            if ($lastSale && preg_match('/(\d+)$/', $lastSale->invoice_no, $matches)) {
                $nextNumber = max(1001, ((int) $matches[1]) + 1);
            }

            $invoiceNo = 'INV-' . $nextNumber;

            while (Sale::where('shop_id', $shop->id)->where('invoice_no', $invoiceNo)->exists()) {
                $nextNumber++;
                $invoiceNo = 'INV-' . $nextNumber;
            }

            $rawItems = $validated['items'];
            $lineItemsData = [];
            $grossSubtotal = 0;
            $itemsDiscountTotal = 0;
            $totalUnits = 0;

            foreach ($rawItems as $itemInput) {
                $qty = (float) $itemInput['quantity'];
                $unitPrice = (float) $itemInput['unit_price'];
                $itemDiscount = (isset($itemInput['discount']) && $itemInput['discount'] !== '' && $user->hasPermission('pos.discount_item'))
                    ? max(0, (float) $itemInput['discount'])
                    : 0;

                if ($qty <= 0) {
                    continue;
                }

                $product = InventoryItem::query()
                    ->lockForUpdate()
                    ->where('shop_id', $shop->id)
                    ->findOrFail($itemInput['inventory_item_id']);

                $available = (float) $product->quantity;
                if ($qty > $available) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock for '{$product->item_name}'. Available: " . number_format($available, 2) . ", requested: {$qty}.",
                    ]);
                }

                $oldStock = $available;
                $product->quantity -= $qty;
                $product->sold_quantity += $qty;
                $product->save();

                // Auto-FIFO: Deduct from active product batches
                $batches = ProductBatch::where('shop_id', $shop->id)
                    ->where('inventory_item_id', $product->id)
                    ->active()
                    ->fifo()
                    ->lockForUpdate()
                    ->get();

                $remainingToDeduct = $qty;
                $primaryBatchId = null;
                $consumedBatches = [];
                $totalBatchCost = 0;

                foreach ($batches as $batch) {
                    if ($remainingToDeduct <= 0) {
                        break;
                    }
                    if ($primaryBatchId === null) {
                        $primaryBatchId = $batch->id;
                    }

                    $deduct = min((float) $batch->quantity, $remainingToDeduct);
                    $batch->quantity -= $deduct;
                    if ($batch->quantity <= 0) {
                        $batch->status = 'depleted';
                    }
                    $batch->save();

                    $batchCost = (float) $batch->purchase_price;
                    $totalBatchCost += ($deduct * $batchCost);
                    $consumedBatches[] = [
                        'batch_id' => $batch->id,
                        'quantity' => $deduct,
                        'unit_cost' => $batchCost,
                    ];
                    $remainingToDeduct -= $deduct;
                }

                if ($remainingToDeduct > 0) {
                    $fallbackCost = (float) ($product->purchase_price ?? 0);
                    $totalBatchCost += ($remainingToDeduct * $fallbackCost);
                    $consumedBatches[] = [
                        'batch_id' => null,
                        'quantity' => $remainingToDeduct,
                        'unit_cost' => $fallbackCost,
                    ];
                }

                $effectiveUnitCost = $qty > 0 ? round($totalBatchCost / $qty, 2) : (float) ($product->purchase_price ?? 0);
                $grossLineTotal = round($qty * $unitPrice, 2);
                $lineTotal = max(0, $grossLineTotal - $itemDiscount);

                $grossSubtotal += $grossLineTotal;
                $itemsDiscountTotal += $itemDiscount;
                $totalUnits += $qty;

                $lineItemsData[] = [
                    'product' => $product,
                    'quantity' => $qty,
                    'unit_cost' => $effectiveUnitCost,
                    'unit_price' => $unitPrice,
                    'discount' => $itemDiscount,
                    'line_total' => $lineTotal,
                    'primary_batch_id' => $primaryBatchId,
                    'consumed_batches' => $consumedBatches,
                    'old_stock' => $oldStock,
                    'new_stock' => $product->quantity,
                ];
            }

            if (empty($lineItemsData)) {
                throw ValidationException::withMessages([
                    'items' => 'Sale must include at least one valid item with quantity greater than zero.',
                ]);
            }

            $billDiscount = $user->hasPermission('pos.discount_bill')
                ? max(0, round((float) ($validated['discount'] ?? 0), 2))
                : 0.0;
            $taxableAmount = max(0, round($grossSubtotal - $itemsDiscountTotal - $billDiscount, 2));
            $taxPercentage = max(0, min(100, round((float) ($validated['tax_percentage'] ?? 0), 2)));
            $taxMode = $validated['tax_mode'] ?? (($taxPercentage > 0 && empty($validated['tax_amount'])) ? 'percent' : 'amount');

            if ($taxMode === 'percent' && $taxPercentage > 0) {
                $taxAmount = round($taxableAmount * ($taxPercentage / 100), 2);
            } else {
                $taxAmount = max(0, round((float) ($validated['tax_amount'] ?? 0), 2));
            }

            $totalAmount = max(0, round($taxableAmount + $taxAmount, 2));

            $paymentMethod = $validated['payment_method'];
            $hasExplicitPaid = isset($validated['paid_amount']) && $validated['paid_amount'] !== '' && $validated['paid_amount'] !== null;

            if ($paymentMethod === 'credit') {
                $paidAmount = $hasExplicitPaid ? max(0, round((float) $validated['paid_amount'], 2)) : 0.0;
                $dueAmount = max(0, round($totalAmount - $paidAmount, 2));
                $changeAmount = max(0, round($paidAmount - $totalAmount, 2));
            } else {
                $paidAmount = $hasExplicitPaid ? max(0, round((float) $validated['paid_amount'], 2)) : $totalAmount;
                if ($paidAmount < $totalAmount) {
                    throw ValidationException::withMessages([
                        'paid_amount' => "Paid amount cannot be less than Net Payable (Rs. " . number_format($totalAmount, 2) . "). Select 'Credit' payment method to record a credit or partial payment.",
                    ]);
                }
                $dueAmount = 0.0;
                $changeAmount = max(0, round($paidAmount - $totalAmount, 2));
            }

            $paymentStatus = $dueAmount <= 0 ? 'paid' : ($paidAmount > 0 ? 'partial' : 'due');

            // Resolve or create Customer record
            $customer = null;
            $customerName = trim((string) ($validated['customer_name'] ?? ''));
            $customerPhone = trim((string) ($validated['customer_phone'] ?? ''));

            if (!empty($validated['customer_id'])) {
                $customer = Customer::where('shop_id', $shop->id)
                    ->lockForUpdate()
                    ->findOrFail($validated['customer_id']);
                $customerName = $customerName !== '' ? $customerName : $customer->name;
                $customerPhone = $customerPhone !== '' ? $customerPhone : ($customer->phone ?? '');
            } elseif ($paymentMethod === 'credit' || $dueAmount > 0) {
                $customerQuery = Customer::where('shop_id', $shop->id)->lockForUpdate();
                if ($customerPhone !== '') {
                    $customer = (clone $customerQuery)->where('phone', $customerPhone)->first();
                }
                if (! $customer && $customerName !== '') {
                    $customer = (clone $customerQuery)->whereRaw('LOWER(name) = ?', [strtolower($customerName)])->first();
                }
                if (! $customer) {
                    $customer = Customer::create([
                        'shop_id' => $shop->id,
                        'name' => $customerName,
                        'phone' => $customerPhone !== '' ? $customerPhone : null,
                        'opening_balance' => 0,
                        'current_balance' => 0,
                        'status' => 'active',
                        'created_by' => $user->id,
                    ]);
                }
            }

            // Enforce optional credit limit if configured on the customer
            if ($customer && $dueAmount > 0 && (float) $customer->credit_limit > 0) {
                $projectedBalance = round((float) $customer->current_balance + $dueAmount, 2);
                if ($projectedBalance > (float) $customer->credit_limit) {
                    throw ValidationException::withMessages([
                        'customer_id' => "Credit limit exceeded for '{$customer->name}'. Limit: Rs. " . number_format((float) $customer->credit_limit, 2) . ", Current Due: Rs. " . number_format((float) $customer->current_balance, 2) . ", New Due: Rs. " . number_format($dueAmount, 2) . ".",
                    ]);
                }
            }

            $sale = Sale::create([
                'shop_id' => $shop->id,
                'invoice_no' => $invoiceNo,
                'customer_id' => $customer?->id,
                'customer_name' => $customerName !== '' ? $customerName : null,
                'customer_phone' => $customerPhone !== '' ? $customerPhone : null,
                'total_items' => count($lineItemsData),
                'subtotal' => $grossSubtotal,
                'items_discount_total' => $itemsDiscountTotal,
                'discount' => $billDiscount,
                'tax_percentage' => $taxPercentage,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'paid_amount' => $paidAmount,
                'change_amount' => $changeAmount,
                'due_amount' => $dueAmount,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            if ($customer && $dueAmount > 0) {
                $customer->increment('current_balance', $dueAmount);
            }

            foreach ($lineItemsData as $item) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'shop_id' => $shop->id,
                    'inventory_item_id' => $item['product']->id,
                    'product_batch_id' => $item['primary_batch_id'],
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                    'unit_price' => $item['unit_price'],
                    'discount' => $item['discount'],
                    'line_total' => $item['line_total'],
                ]);

                foreach ($item['consumed_batches'] as $cb) {
                    InventoryTransaction::create([
                        'shop_id' => $shop->id,
                        'sale_id' => $sale->id,
                        'inventory_item_id' => $item['product']->id,
                        'product_batch_id' => $cb['batch_id'],
                        'transaction_type' => InventoryTransaction::TYPE_SALE,
                        'quantity' => $cb['quantity'],
                        'balance_before' => $item['old_stock'],
                        'balance_after' => $item['new_stock'],
                        'unit_cost' => $cb['unit_cost'],
                        'unit_sale_price' => $item['unit_price'],
                        'notes' => "Invoice #{$invoiceNo}",
                        'created_by' => $user->id,
                    ]);
                }
            }

            return $sale;
        });

        // Auto post double-entry financial voucher for sale
        try {
            app(JournalEntryService::class)->recordSaleEntry($sale);
        } catch (\Throwable) {
            // Gracefully continue
        }

        return redirect()->route('sales.receipt', $sale)->with('success', "Sale completed successfully! Invoice #{$sale->invoice_no} generated.");
    }

    public function show(Request $request, Sale $sale): View
    {
        $this->authorizeSaleShop($request->user(), $sale);

        $sale->load([
            'shop',
            'creator',
            'customer',
            'items.inventoryItem.brand',
            'items.inventoryItem.category',
            'payments.paymentAccount',
            'payments.creator',
            'returns.creator',
        ]);

        $paymentAccounts = collect();
        if ((float) $sale->due_amount > 0) {
            Account::ensureStandardAccountsExistForShop($sale->shop_id);
            $paymentAccounts = Account::forShop($sale->shop_id)
                ->where('account_head_id', 1)
                ->whereIn('code', ['1001', '1002'])
                ->orderBy('code')
                ->get();
        }

        return view('sales.show', [
            'sale' => $sale,
            'paymentAccounts' => $paymentAccounts,
        ]);
    }

    public function collectPayment(Request $request, Sale $sale, JournalEntryService $journalService): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeSaleShop($user, $sale);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'string', 'in:cash,card,bank_transfer,cheque'],
            'payment_account_id' => ['nullable', 'exists:accounts,id'],
            'payment_date' => ['nullable', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = DB::transaction(function () use ($user, $sale, $validated, $journalService): Payment {
            $lockedSale = Sale::where('id', $sale->id)->lockForUpdate()->firstOrFail();
            $currentDue = round((float) $lockedSale->due_amount, 2);

            if ($currentDue <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'This invoice has already been paid in full.',
                ]);
            }

            $amount = round((float) $validated['amount'], 2);
            if ($amount > $currentDue) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment amount cannot exceed remaining due balance of Rs. ' . number_format($currentDue, 2) . '.',
                ]);
            }

            Account::ensureStandardAccountsExistForShop($lockedSale->shop_id);

            $paymentAccountId = $validated['payment_account_id'] ?? null;
            if (! $paymentAccountId) {
                $targetCode = in_array($validated['payment_method'], ['card', 'bank_transfer', 'cheque'], true) ? '1002' : '1001';
                $account = Account::forShop($lockedSale->shop_id)->where('code', $targetCode)->first()
                    ?? Account::forShop($lockedSale->shop_id)->where('code', '1001')->first();
                $paymentAccountId = $account?->id;
            }

            $prefix = 'CR-' . now()->format('Ym') . '-';
            $count = Payment::where('voucher_no', 'like', "{$prefix}%")->count() + 1;
            $voucherNo = $prefix . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            while (Payment::where('voucher_no', $voucherNo)->exists()) {
                $count++;
                $voucherNo = $prefix . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            }

            $payment = Payment::create([
                'shop_id' => $lockedSale->shop_id,
                'type' => Payment::TYPE_CUSTOMER_RECEIPT,
                'customer_id' => $lockedSale->customer_id,
                'sale_id' => $lockedSale->id,
                'payment_account_id' => $paymentAccountId,
                'voucher_no' => $voucherNo,
                'payment_date' => $validated['payment_date'] ?? now()->toDateString(),
                'amount' => $amount,
                'payment_method' => $validated['payment_method'],
                'reference_no' => $validated['reference_no'] ?? null,
                'notes' => $validated['notes'] ?? "Due collection against Invoice #{$lockedSale->invoice_no}",
                'created_by' => $user->id,
            ]);

            $newDue = max(0, round($currentDue - $amount, 2));
            $lockedSale->update([
                'paid_amount' => round((float) $lockedSale->paid_amount + $amount, 2),
                'due_amount' => $newDue,
                'payment_status' => $newDue <= 0 ? 'paid' : 'partial',
            ]);

            if ($lockedSale->customer_id) {
                $customer = Customer::where('id', $lockedSale->customer_id)->lockForUpdate()->first();
                if ($customer) {
                    $newCustBal = max(0, round((float) $customer->current_balance - $amount, 2));
                    $customer->update(['current_balance' => $newCustBal]);
                }
            }

            try {
                $journalService->recordCustomerReceiptEntry($payment);
            } catch (\Throwable) {
                // Gracefully continue if accounts missing
            }

            return $payment;
        });

        return redirect()
            ->route('sales.show', $sale)
            ->with('success', "Received Rs. " . number_format((float) $payment->amount, 2) . " (Voucher #{$payment->voucher_no}).");
    }

    public function receipt(Request $request, Sale $sale): View
    {
        $this->authorizeSaleShop($request->user(), $sale);

        $sale->load(['shop', 'creator', 'customer', 'items.inventoryItem']);

        return view('sales.receipt', [
            'sale' => $sale,
        ]);
    }

    private function authorizeSaleShop($user, Sale $sale): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        if ($sale->shop_id !== $user->shop_id) {
            abort(403, 'Unauthorized. This invoice belongs to a different shop.');
        }
    }
}
