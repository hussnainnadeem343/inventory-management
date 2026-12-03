@extends('layouts.app')

@section('title', 'Customer Credit & Receivables')

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
    <div>
        <h2 class="h4 fw-bold mb-1"><i class="bi bi-people text-primary me-2"></i>Customer Credit &amp; Receivables</h2>
        <p class="text-secondary mb-0">Track customer udhaar balances, credit limits, and collect due payments.</p>
    </div>

    <div class="d-flex gap-2">
        <a href="{{ route('pos') }}" class="btn btn-outline-success">
            <i class="bi bi-cart3 me-1"></i>POS Billing
        </a>
        <a href="{{ route('sales.customers.create') }}" class="btn btn-primary">
            <i class="bi bi-person-plus me-1"></i>Add Customer
        </a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="card kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Registered Customers</div>
                    <div class="kpi-value text-primary">{{ number_format($totalCustomers) }}</div>
                </div>
                <span class="kpi-icon"><i class="bi bi-people-fill"></i></span>
            </div>
            <div class="small text-secondary mt-1">Active &amp; credit profiles</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Customers With Due</div>
                    <div class="kpi-value text-warning">{{ number_format($customersWithDue) }}</div>
                </div>
                <span class="kpi-icon" style="background: #fef3c7; color: #d97706;"><i class="bi bi-clock-history"></i></span>
            </div>
            <div class="small text-secondary mt-1">Accounts with unpaid balance</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Total Credit Receivable</div>
                    <div class="kpi-value text-danger">Rs. {{ number_format($totalReceivable, 2) }}</div>
                </div>
                <span class="kpi-icon" style="background: #fee2e2; color: #dc2626;"><i class="bi bi-journal-text"></i></span>
            </div>
            <div class="small text-secondary mt-1">Outstanding customer dues</div>
        </div>
    </div>
</div>

<div class="card p-3 mb-3 shadow-sm">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-lg-5 col-md-6">
            <label class="form-label">Search Customer</label>
            <input class="form-control" name="search" value="{{ $search }}" placeholder="Customer name, phone or email">
        </div>

        @if(auth()->user()->isSuperAdmin() && $shops->count() > 1)
            <div class="col-lg-3 col-md-3">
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
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="due_only" value="1" id="dueOnlyCheck" @checked($dueOnly)>
                <label class="form-check-label fw-semibold" for="dueOnlyCheck">Only With Due</label>
            </div>
        </div>

        <div class="col-lg-2 d-flex gap-1">
            <button class="btn btn-primary w-100" type="submit">Filter</button>
            <a class="btn btn-outline-secondary" href="{{ route('sales.customers.index') }}" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
        </div>
    </form>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Customer</th>
                    @if(auth()->user()->isSuperAdmin())
                        <th>Shop</th>
                    @endif
                    <th>Phone</th>
                    <th class="text-end">Credit Limit</th>
                    <th class="text-end">Current Due (Receivable)</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($customers as $customer)
                    <tr>
                        <td>
                            <a href="{{ route('sales.customers.show', $customer) }}" class="fw-bold text-decoration-none text-dark">
                                {{ $customer->name }}
                            </a>
                            @if($customer->address)
                                <div class="small text-muted">{{ \Illuminate\Support\Str::limit($customer->address, 45) }}</div>
                            @endif
                        </td>
                        @if(auth()->user()->isSuperAdmin())
                            <td><span class="badge text-bg-light border">{{ $customer->shop->name ?? '-' }}</span></td>
                        @endif
                        <td class="font-monospace small">{{ $customer->phone ?: '-' }}</td>
                        <td class="text-end small text-secondary">
                            {{ (float) $customer->credit_limit > 0 ? 'Rs. ' . number_format($customer->credit_limit, 2) : 'Unlimited' }}
                        </td>
                        <td class="text-end fw-bold fs-6 {{ (float) $customer->current_balance > 0 ? 'text-danger' : 'text-success' }}">
                            Rs. {{ number_format($customer->current_balance, 2) }}
                        </td>
                        <td class="text-center">
                            <span class="badge text-bg-{{ $customer->status === 'active' ? 'success' : 'secondary' }}">
                                {{ ucfirst($customer->status) }}
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-flex justify-content-end gap-1">
                                <a href="{{ route('sales.customers.show', $customer) }}" class="btn btn-sm btn-outline-primary py-0">
                                    Ledger / Collect
                                </a>
                                <a href="{{ route('sales.customers.edit', $customer) }}" class="btn btn-sm btn-outline-secondary py-0">
                                    Edit
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ auth()->user()->isSuperAdmin() ? 7 : 6 }}" class="text-center py-5 text-muted">
                            <i class="bi bi-people fs-1 d-block mb-2 opacity-50"></i>
                            <p class="mb-2">No customers found.</p>
                            <a href="{{ route('sales.customers.create') }}" class="btn btn-sm btn-primary">Add First Customer</a>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $customers->links() }}</div>
@endsection
