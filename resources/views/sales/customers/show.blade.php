@extends('layouts.app')

@section('title', 'Customer Ledger - ' . $customer->name)

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
    <div>
        <h2 class="h4 fw-bold mb-1">{{ $customer->name }}</h2>
        <p class="text-secondary mb-0">
            @if($customer->phone)<i class="bi bi-telephone me-1"></i>{{ $customer->phone }} &bull; @endif
            {{ $customer->shop->name ?? '' }}
        </p>
    </div>

    <div class="d-flex gap-2">
        <a href="{{ route('sales.customers.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Customers
        </a>
        <a href="{{ route('sales.customers.edit', $customer) }}" class="btn btn-outline-primary">
            <i class="bi bi-pencil me-1"></i>Edit
        </a>
        <a href="{{ route('pos') }}" class="btn btn-success">
            <i class="bi bi-cart3 me-1"></i>New POS Sale
        </a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card kpi-card h-100">
            <div class="kpi-label">CURRENT BALANCE DUE</div>
            <div class="kpi-value {{ (float) $customer->current_balance > 0 ? 'text-danger' : 'text-success' }}">
                Rs. {{ number_format($customer->current_balance, 2) }}
            </div>
            <div class="small text-secondary mt-1">Opening Balance: Rs. {{ number_format($customer->opening_balance, 2) }}</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card kpi-card h-100">
            <div class="kpi-label">CREDIT LIMIT</div>
            <div class="kpi-value text-dark">
                {{ (float) $customer->credit_limit > 0 ? 'Rs. ' . number_format($customer->credit_limit, 2) : 'Unlimited' }}
            </div>
            @if((float) $customer->credit_limit > 0)
                @php $availableCredit = max(0, (float) $customer->credit_limit - (float) $customer->current_balance); @endphp
                <div class="small text-secondary mt-1">Available Credit: Rs. {{ number_format($availableCredit, 2) }}</div>
            @else
                <div class="small text-secondary mt-1">No cap configured</div>
            @endif
        </div>
    </div>
    <div class="col-md-4">
        <div class="card kpi-card h-100">
            <div class="kpi-label">CONTACT &amp; ADDRESS</div>
            <div class="small mt-1">
                <div><strong>Phone:</strong> {{ $customer->phone ?: 'N/A' }}</div>
                <div><strong>Email:</strong> {{ $customer->email ?: 'N/A' }}</div>
                <div><strong>Address:</strong> {{ $customer->address ?: 'N/A' }}</div>
            </div>
        </div>
    </div>
</div>

@if((float) $customer->current_balance > 0)
    <div class="card border-warning-subtle shadow-sm mb-4">
        <div class="card-header bg-warning-subtle py-2">
            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-cash-coin me-2 text-warning"></i>Receive Credit Payment (Settle Due)</h6>
        </div>
        <div class="card-body">
            <form method="post" action="{{ route('sales.customers.collect-payment', $customer) }}" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Amount (Rs.) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0.01" max="{{ $customer->current_balance }}" name="amount" class="form-control fw-bold" value="{{ old('amount', $customer->current_balance) }}" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Method <span class="text-danger">*</span></label>
                    <select name="payment_method" class="form-select" required>
                        <option value="cash">Cash</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="card">Card</option>
                        <option value="cheque">Cheque</option>
                    </select>
                </div>

                @if($paymentAccounts->isNotEmpty())
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Deposit To</label>
                        <select name="payment_account_id" class="form-select">
                            @foreach($paymentAccounts as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Apply To Invoice</label>
                    <select name="sale_id" class="form-select">
                        <option value="">Auto-settle oldest unpaid (FIFO)</option>
                        @foreach($unpaidSales as $uSale)
                            <option value="{{ $uSale->id }}">
                                {{ $uSale->invoice_no }} (Due: Rs. {{ number_format($uSale->due_amount, 2) }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Date / Reference</label>
                    <div class="input-group">
                        <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}">
                        <input type="text" name="reference_no" class="form-control" placeholder="Ref #">
                    </div>
                </div>

                <div class="col-md-9">
                    <input type="text" name="notes" class="form-control form-control-sm" placeholder="Optional payment remarks...">
                </div>
                <div class="col-md-3 text-end">
                    <button type="submit" class="btn btn-success w-100 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i>Receive Payment
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white py-2.5 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-receipt me-1 text-primary"></i>Customer Invoices</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Invoice #</th>
                            <th>Date</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Paid</th>
                            <th class="text-end">Due</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($sales as $sale)
                            <tr>
                                <td>
                                    <a href="{{ route('sales.show', $sale) }}" class="fw-bold font-monospace text-decoration-none">
                                        {{ $sale->invoice_no }}
                                    </a>
                                </td>
                                <td class="small text-secondary">{{ $sale->created_at->format('d-M-Y') }}</td>
                                <td class="text-end fw-semibold">Rs. {{ number_format($sale->total_amount, 2) }}</td>
                                <td class="text-end text-success small">Rs. {{ number_format($sale->paid_amount, 2) }}</td>
                                <td class="text-end fw-bold {{ (float) $sale->due_amount > 0 ? 'text-danger' : 'text-muted' }}">
                                    Rs. {{ number_format($sale->due_amount, 2) }}
                                </td>
                                <td class="text-center">
                                    @php
                                        $statusColor = match($sale->payment_status ?? 'paid') {
                                            'paid' => 'success',
                                            'partial' => 'warning',
                                            'due' => 'danger',
                                            default => 'secondary',
                                        };
                                    @endphp
                                    <span class="badge text-bg-{{ $statusColor }}">{{ ucfirst($sale->payment_status ?? 'paid') }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">No invoices recorded for this customer.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($sales->hasPages())
                <div class="p-2 border-top">{{ $sales->links() }}</div>
            @endif
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white py-2.5">
                <h6 class="mb-0 fw-bold"><i class="bi bi-wallet2 me-1 text-success"></i>Payment Receipts</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Voucher #</th>
                            <th>Date</th>
                            <th>Method</th>
                            <th class="text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($payments as $pay)
                            <tr>
                                <td>
                                    <div class="fw-bold font-monospace small">{{ $pay->voucher_no }}</div>
                                    @if($pay->sale)
                                        <small class="text-muted">{{ $pay->sale->invoice_no }}</small>
                                    @endif
                                </td>
                                <td class="small text-secondary">{{ $pay->payment_date->format('d-M-Y') }}</td>
                                <td class="small">{{ ucfirst(str_replace('_', ' ', $pay->payment_method)) }}</td>
                                <td class="text-end fw-bold text-success">Rs. {{ number_format($pay->amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center py-4 text-muted">No credit payments collected yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($payments->hasPages())
                <div class="p-2 border-top">{{ $payments->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
