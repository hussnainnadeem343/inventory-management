@extends('layouts.app')

@section('title', 'Sales Returns & Refunds')

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
    <div>
        <h2 class="h4 fw-bold mb-1"><i class="bi bi-arrow-return-left text-danger me-2"></i>Sales Returns &amp; Refunds</h2>
        <p class="text-secondary mb-0">History of all customer returns processed from the POS terminal.</p>
    </div>

    <div class="d-flex gap-2">
        <a href="{{ route('pos', ['mode' => 'return']) }}" class="btn btn-danger">
            <i class="bi bi-arrow-return-left me-1"></i>+ Process POS Return
        </a>
        <a href="{{ route('pos') }}" class="btn btn-outline-success">
            <i class="bi bi-cart3 me-1"></i>POS Billing
        </a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="card kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Filtered Returns</div>
                    <div class="kpi-value text-primary">{{ number_format($returns->total()) }}</div>
                </div>
                <span class="kpi-icon"><i class="bi bi-arrow-return-left"></i></span>
            </div>
            <div class="small text-secondary mt-1">Total return vouchers</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Total Refunded / Credited</div>
                    <div class="kpi-value text-danger">Rs. {{ number_format($totalRefundAmount, 2) }}</div>
                </div>
                <span class="kpi-icon" style="background: #fee2e2; color: #dc2626;"><i class="bi bi-cash-coin"></i></span>
            </div>
            <div class="small text-secondary mt-1">Sum of filtered returns</div>
        </div>
    </div>
</div>

<div class="card p-3 mb-3 shadow-sm">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-lg-3 col-md-6">
            <label class="form-label">Search</label>
            <input class="form-control" name="search" value="{{ $search }}" placeholder="Return #, Invoice #, Customer">
        </div>

        @if(auth()->user()->isSuperAdmin() && $shops->count() > 1)
            <div class="col-lg-2 col-md-3">
                <label class="form-label">Shop</label>
                <select class="form-select" name="shop_id">
                    <option value="">All Shops</option>
                    @foreach($shops as $s)
                        <option value="{{ $s->id }}" @selected($shopId == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="col-lg-2 col-md-3">
            <label class="form-label">Refund Method</label>
            <select class="form-select" name="refund_method">
                <option value="">All Methods</option>
                <option value="cash" @selected($refundMethod === 'cash')>Cash</option>
                <option value="card" @selected($refundMethod === 'card')>Card</option>
                <option value="bank_transfer" @selected($refundMethod === 'bank_transfer')>Bank</option>
                <option value="credit_adjustment" @selected($refundMethod === 'credit_adjustment')>Credit Adjustment</option>
            </select>
        </div>

        <div class="col-lg-2 col-md-3">
            <label class="form-label">From Date</label>
            <input type="date" class="form-control" name="start_date" value="{{ $startDate }}">
        </div>

        <div class="col-lg-2 col-md-3">
            <label class="form-label">To Date</label>
            <input type="date" class="form-control" name="end_date" value="{{ $endDate }}">
        </div>

        <div class="col-lg-1 d-flex gap-1">
            <button class="btn btn-primary w-100" type="submit">Filter</button>
            <a class="btn btn-outline-secondary" href="{{ route('sales.returns.index') }}" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
        </div>
    </form>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Return #</th>
                    <th>Date &amp; Time</th>
                    @if(auth()->user()->isSuperAdmin())
                        <th>Shop</th>
                    @endif
                    <th>Original Invoice</th>
                    <th>Customer</th>
                    <th class="text-center">Items</th>
                    <th class="text-end">Refund Total</th>
                    <th class="text-center">Refund Method</th>
                    <th>Reason</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($returns as $ret)
                    <tr>
                        <td>
                            <a href="{{ route('sales.returns.show', $ret) }}" class="fw-bold font-monospace text-decoration-none text-danger">
                                {{ $ret->return_no }}
                            </a>
                        </td>
                        <td class="text-secondary small">{{ $ret->created_at->format('d-M-Y h:i A') }}</td>
                        @if(auth()->user()->isSuperAdmin())
                            <td><span class="badge text-bg-light border">{{ $ret->shop->name ?? '-' }}</span></td>
                        @endif
                        <td>
                            @if($ret->sale)
                                <a href="{{ route('sales.show', $ret->sale) }}" class="font-monospace small text-decoration-none">{{ $ret->sale->invoice_no }}</a>
                            @else
                                <span class="text-muted small">Direct Return</span>
                            @endif
                        </td>
                        <td>
                            @if($ret->customer)
                                <a href="{{ route('sales.customers.show', $ret->customer) }}" class="fw-semibold text-decoration-none text-dark">{{ $ret->customer->name }}</a>
                            @elseif($ret->customer_name)
                                <span class="fw-semibold">{{ $ret->customer_name }}</span>
                            @else
                                <span class="text-muted small">Walk-in</span>
                            @endif
                        </td>
                        <td class="text-center fw-bold">{{ $ret->total_items }}</td>
                        <td class="text-end fw-bold text-danger">Rs. {{ number_format($ret->total_refund, 2) }}</td>
                        <td class="text-center">
                            <span class="badge text-bg-{{ $ret->refund_method === 'credit_adjustment' ? 'warning' : 'secondary' }}">
                                {{ ucfirst(str_replace('_', ' ', $ret->refund_method)) }}
                            </span>
                        </td>
                        <td class="small text-secondary">{{ \Illuminate\Support\Str::limit($ret->reason, 40) }}</td>
                        <td class="text-end">
                            <div class="d-flex justify-content-end gap-1">
                                <a href="{{ route('sales.returns.show', $ret) }}" class="btn btn-sm btn-outline-primary py-0" style="font-size: 11px;">View</a>
                                <a href="{{ route('sales.returns.receipt', $ret) }}" target="_blank" class="btn btn-sm btn-outline-dark py-0" style="font-size: 11px;" title="Thermal Slip"><i class="bi bi-printer"></i></a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ auth()->user()->isSuperAdmin() ? 10 : 9 }}" class="text-center py-5 text-muted">
                            <i class="bi bi-arrow-return-left fs-1 d-block mb-2 opacity-50"></i>
                            <p class="mb-2">No sales returns recorded yet.</p>
                            <a href="{{ route('pos', ['mode' => 'return']) }}" class="btn btn-sm btn-danger">Process Return on POS</a>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $returns->links() }}</div>
@endsection
