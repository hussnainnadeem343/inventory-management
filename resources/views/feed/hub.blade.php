@extends('layouts.app')
@section('title', 'Pets & Feeds Desk Hub')

@section('content')
<div class="mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-1 small text-muted">
            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" class="text-decoration-none text-muted">Dashboard</a></li>
            <li class="breadcrumb-item active text-dark fw-semibold" aria-current="page">Pets &amp; Feed</li>
        </ol>
    </nav>
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h4 class="mb-0 fw-bold"><i class="bi bi-basket2 text-success me-2"></i>Pets &amp; Feeds Desk Hub</h4>
            <small class="text-secondary">Operational launchpad for grain counter POS, reverse bi-directional calculator, and bulk bag decanting</small>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('feed.pos') }}" class="btn btn-success fw-semibold">
                <i class="bi bi-cart-check me-1"></i> Open Feeds POS
            </a>
            <a href="{{ route('feed.decanting.index') }}" class="btn btn-outline-success fw-semibold">
                <i class="bi bi-box-arrow-down me-1"></i> Open a Bag (Decant)
            </a>
        </div>
    </div>
</div>

{{-- KPI METRICS CARDS --}}
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 12px; border-left: 4px solid #198754 !important;">
            <div class="text-muted small fw-semibold text-uppercase">Open Loose Feed Stock</div>
            <div class="h3 fw-bold text-success mb-0 mt-1 font-monospace">{{ number_format($stats['looseFeedStockKg'], 3) }} <small class="text-muted fs-6">KG</small></div>
            <div class="text-muted small mt-1">{{ $stats['looseFeedCount'] }} open containers on shop floor</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 12px; border-left: 4px solid #0d6efd !important;">
            <div class="text-muted small fw-semibold text-uppercase">Sealed Sacks in Warehouse</div>
            <div class="h3 fw-bold text-primary mb-0 mt-1 font-monospace">{{ number_format($stats['sealedBagsCount'], 1) }} <small class="text-muted fs-6">Bags</small></div>
            <div class="text-muted small mt-1">Full 50kg/25kg bulk bags</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 12px; border-left: 4px solid #f59e0b !important;">
            <div class="text-muted small fw-semibold text-uppercase">Today's Counter Sales</div>
            <div class="h3 fw-bold text-warning mb-0 mt-1 font-monospace">Rs. {{ number_format($stats['todayFeedSales'], 2) }}</div>
            <div class="text-muted small mt-1">Walk-in loose &amp; packaged billing</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 12px; border-left: 4px solid #6b7280 !important;">
            <div class="text-muted small fw-semibold text-uppercase">Decanting Operations</div>
            <div class="h3 fw-bold text-dark mb-0 mt-1 font-monospace">{{ number_format($stats['decantingsCount']) }} <small class="text-muted fs-6">Logged</small></div>
            <div class="text-muted small mt-1">Audit-tracked sack openings</div>
        </div>
    </div>
</div>

{{-- MODULE ACTION CARDS --}}
@php
    $user = auth()->user();
    $cards = [
        [
            'title' => 'Feeds POS Counter',
            'desc' => 'Counter sales terminal with Bi-Directional Calculator ("100 rupay ka do" vs KG), decimal gram deduction & thermal receipt',
            'route' => route('feed.pos'),
            'icon' => 'bi-cart-check',
            'color' => '#198754',
            'bg' => '#e8f5e9',
            'can' => true,
        ],
        [
            'title' => 'Bag Decanting (Open Bag System)',
            'desc' => 'Deduct 1 sealed bulk sack from warehouse inventory and credit exact KG to shop-floor loose containers',
            'route' => route('feed.decanting.index'),
            'icon' => 'bi-box-arrow-down',
            'color' => '#0d6efd',
            'bg' => '#e7f1ff',
            'can' => true,
        ],
        [
            'title' => 'Stock & Inventory Catalog',
            'desc' => 'Manage all feed SKUs, birds seeds, wanda, medicines, cages and accessories with alert quantities',
            'route' => route('stock.index'),
            'icon' => 'bi-boxes',
            'color' => '#8b5cf6',
            'bg' => '#f3e8ff',
            'can' => true,
        ],
        [
            'title' => 'Purchases & Procurement',
            'desc' => 'Log supplier bulk bag procurement, Goods Received Notes (GRN), and inward delivery gate passes',
            'route' => route('purchases.index'),
            'icon' => 'bi-truck',
            'color' => '#ea580c',
            'bg' => '#fff7ed',
            'can' => true,
        ],
    ];
@endphp

<div class="row g-3">
    @foreach($cards as $card)
        @if($card['can'])
            <div class="col-md-6 col-lg-3">
                <a href="{{ $card['route'] }}" class="card h-100 text-decoration-none border-0 shadow-sm p-3 transition-lift" style="border-radius: 14px; background: #fff;">
                    <div class="d-flex align-items-center mb-3">
                        <div class="d-flex align-items-center justify-content-center rounded-3 me-3" style="width: 48px; height: 48px; background: {{ $card['bg'] }}; color: {{ $card['color'] }}; font-size: 1.4rem;">
                            <i class="bi {{ $card['icon'] }}"></i>
                        </div>
                        <h6 class="mb-0 fw-bold text-dark">{{ $card['title'] }}</h6>
                    </div>
                    <p class="text-muted small mb-0 flex-grow-1" style="line-height: 1.45;">{{ $card['desc'] }}</p>
                    <div class="mt-3 text-end">
                        <span class="small fw-semibold" style="color: {{ $card['color'] }};">Open <i class="bi bi-arrow-right"></i></span>
                    </div>
                </a>
            </div>
        @endif
    @endforeach
</div>

<style>
.transition-lift {
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}
.transition-lift:hover {
    transform: translateY(-3px);
    box-shadow: 0 0.5rem 1.25rem rgba(0,0,0,0.08) !important;
}
</style>
@endsection
