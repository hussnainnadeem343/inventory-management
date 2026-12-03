<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Finance\Account;
use App\Models\Finance\Payment;
use App\Models\Sale;
use App\Models\Shop;
use App\Services\Finance\JournalEntryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $shopId = $user->isSuperAdmin() ? $request->query('shop_id') : $user->shop_id;
        $search = trim((string) $request->query('search'));
        $dueOnly = $request->boolean('due_only');

        $query = Customer::query()
            ->with('shop')
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($dueOnly, fn ($q) => $q->where('current_balance', '>', 0));

        $baseSummaryQuery = Customer::query()->when($shopId, fn ($q) => $q->where('shop_id', $shopId));
        $totalCustomers = (clone $baseSummaryQuery)->count();
        $customersWithDue = (clone $baseSummaryQuery)->where('current_balance', '>', 0)->count();
        $totalReceivable = (float) (clone $baseSummaryQuery)->sum('current_balance');

        $customers = $query->orderByDesc('current_balance')->orderBy('name')->paginate(15)->withQueryString();

        return view('sales.customers.index', [
            'customers' => $customers,
            'totalCustomers' => $totalCustomers,
            'customersWithDue' => $customersWithDue,
            'totalReceivable' => $totalReceivable,
            'search' => $search,
            'dueOnly' => $dueOnly,
            'shopId' => $shopId,
            'shops' => $user->isSuperAdmin() ? Shop::orderBy('name')->get() : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $shopId = $user->isSuperAdmin() ? (int) $request->query('shop_id', $user->shop_id) : $user->shop_id;

        return view('sales.customers.create', [
            'shopId' => $shopId,
            'shops' => $user->isSuperAdmin() ? Shop::where('status', 'active')->orderBy('name')->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $shopId = $user->isSuperAdmin()
            ? (int) ($request->input('shop_id') ?: session('dashboard_shop_id') ?: Shop::firstOrFail()->id)
            : $user->shop_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'in:active,inactive'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $openingBal = round((float) ($validated['opening_balance'] ?? 0), 2);

        $customer = Customer::create([
            'shop_id' => $shopId,
            'name' => trim($validated['name']),
            'phone' => !empty($validated['phone']) ? trim($validated['phone']) : null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'credit_limit' => round((float) ($validated['credit_limit'] ?? 0), 2),
            'opening_balance' => $openingBal,
            'current_balance' => $openingBal,
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
            'created_by' => $user->id,
        ]);

        return redirect()
            ->route('sales.customers.show', $customer)
            ->with('success', "Customer '{$customer->name}' created successfully.");
    }

    public function show(Request $request, Customer $customer): View
    {
        $this->authorizeCustomerShop($request->user(), $customer);

        $customer->load(['shop', 'creator']);

        $sales = Sale::where('customer_id', $customer->id)
            ->with(['creator'])
            ->latest('created_at')
            ->paginate(15, ['*'], 'sales_page');

        $payments = Payment::where('customer_id', $customer->id)
            ->with(['paymentAccount', 'sale', 'creator'])
            ->latest('payment_date')
            ->latest('id')
            ->paginate(15, ['*'], 'payments_page');

        $unpaidSales = Sale::where('customer_id', $customer->id)
            ->where('due_amount', '>', 0)
            ->orderBy('id')
            ->get(['id', 'invoice_no', 'total_amount', 'paid_amount', 'due_amount', 'created_at']);

        Account::ensureStandardAccountsExistForShop($customer->shop_id);
        $paymentAccounts = Account::forShop($customer->shop_id)
            ->where('account_head_id', 1)
            ->whereIn('code', ['1001', '1002'])
            ->orderBy('code')
            ->get();

        return view('sales.customers.show', [
            'customer' => $customer,
            'sales' => $sales,
            'payments' => $payments,
            'unpaidSales' => $unpaidSales,
            'paymentAccounts' => $paymentAccounts,
        ]);
    }

    public function edit(Request $request, Customer $customer): View
    {
        $this->authorizeCustomerShop($request->user(), $customer);

        return view('sales.customers.edit', [
            'customer' => $customer,
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerShop($request->user(), $customer);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'in:active,inactive'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $customer->update([
            'name' => trim($validated['name']),
            'phone' => !empty($validated['phone']) ? trim($validated['phone']) : null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'credit_limit' => round((float) ($validated['credit_limit'] ?? 0), 2),
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()
            ->route('sales.customers.show', $customer)
            ->with('success', "Customer '{$customer->name}' updated successfully.");
    }

    public function collectPayment(Request $request, Customer $customer, JournalEntryService $journalService): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeCustomerShop($user, $customer);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'string', 'in:cash,card,bank_transfer,cheque'],
            'payment_account_id' => ['nullable', 'exists:accounts,id'],
            'sale_id' => ['nullable', 'integer', 'exists:sales,id'],
            'payment_date' => ['nullable', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = DB::transaction(function () use ($user, $customer, $validated, $journalService): Payment {
            $lockedCustomer = Customer::where('id', $customer->id)->lockForUpdate()->firstOrFail();
            $currentBal = round((float) $lockedCustomer->current_balance, 2);

            if ($currentBal <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'This customer has no outstanding credit balance.',
                ]);
            }

            $amount = round((float) $validated['amount'], 2);
            if ($amount > $currentBal) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment amount cannot exceed customer balance due of Rs. ' . number_format($currentBal, 2) . '.',
                ]);
            }

            $specificSale = null;
            if (!empty($validated['sale_id'])) {
                $specificSale = Sale::where('id', $validated['sale_id'])
                    ->where('customer_id', $lockedCustomer->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            Account::ensureStandardAccountsExistForShop($lockedCustomer->shop_id);

            $paymentAccountId = $validated['payment_account_id'] ?? null;
            if (! $paymentAccountId) {
                $targetCode = in_array($validated['payment_method'], ['card', 'bank_transfer', 'cheque'], true) ? '1002' : '1001';
                $account = Account::forShop($lockedCustomer->shop_id)->where('code', $targetCode)->first()
                    ?? Account::forShop($lockedCustomer->shop_id)->where('code', '1001')->first();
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
                'shop_id' => $lockedCustomer->shop_id,
                'type' => Payment::TYPE_CUSTOMER_RECEIPT,
                'customer_id' => $lockedCustomer->id,
                'sale_id' => $specificSale?->id,
                'payment_account_id' => $paymentAccountId,
                'voucher_no' => $voucherNo,
                'payment_date' => $validated['payment_date'] ?? now()->toDateString(),
                'amount' => $amount,
                'payment_method' => $validated['payment_method'],
                'reference_no' => $validated['reference_no'] ?? null,
                'notes' => $validated['notes'] ?? ($specificSale ? "Payment against Invoice #{$specificSale->invoice_no}" : 'Customer credit account settlement'),
                'created_by' => $user->id,
            ]);

            // Settle invoices (specific invoice first if provided, then oldest open invoices FIFO)
            $remainingToAllocate = $amount;

            if ($specificSale && (float) $specificSale->due_amount > 0) {
                $apply = min((float) $specificSale->due_amount, $remainingToAllocate);
                $newDue = max(0, round((float) $specificSale->due_amount - $apply, 2));
                $specificSale->update([
                    'paid_amount' => round((float) $specificSale->paid_amount + $apply, 2),
                    'due_amount' => $newDue,
                    'payment_status' => $newDue <= 0 ? 'paid' : 'partial',
                ]);
                $remainingToAllocate = round($remainingToAllocate - $apply, 2);
            }

            if ($remainingToAllocate > 0) {
                $openInvoices = Sale::where('customer_id', $lockedCustomer->id)
                    ->where('due_amount', '>', 0)
                    ->when($specificSale, fn ($q) => $q->where('id', '!=', $specificSale->id))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($openInvoices as $inv) {
                    if ($remainingToAllocate <= 0) {
                        break;
                    }
                    $invDue = (float) $inv->due_amount;
                    $apply = min($invDue, $remainingToAllocate);
                    $newDue = max(0, round($invDue - $apply, 2));
                    $inv->update([
                        'paid_amount' => round((float) $inv->paid_amount + $apply, 2),
                        'due_amount' => $newDue,
                        'payment_status' => $newDue <= 0 ? 'paid' : 'partial',
                    ]);
                    $remainingToAllocate = round($remainingToAllocate - $apply, 2);
                }
            }

            $newBalance = max(0, round($currentBal - $amount, 2));
            $lockedCustomer->update(['current_balance' => $newBalance]);

            try {
                $journalService->recordCustomerReceiptEntry($payment);
            } catch (\Throwable) {
                // Gracefully continue if accounts missing
            }

            return $payment;
        });

        return redirect()
            ->route('sales.customers.show', $customer)
            ->with('success', "Collected Rs. " . number_format((float) $payment->amount, 2) . " (Voucher #{$payment->voucher_no}).");
    }

    private function authorizeCustomerShop($user, Customer $customer): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        if ($customer->shop_id !== $user->shop_id) {
            abort(403, 'Unauthorized. This customer belongs to a different shop.');
        }
    }
}
