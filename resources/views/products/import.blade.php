@extends('layouts.app')

@section('title', 'Import Bulk Product')

@section('content')
@php
    $templateQueryParams = array_filter(['shop_id' => $targetShop?->id]);
@endphp

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
    <div>
        <h2 class="h4 fw-bold mb-1">
            <i class="bi bi-file-earmark-spreadsheet text-success me-2"></i>Import Bulk Product
        </h2>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="text-secondary small">
                Target Store: <strong class="text-dark">{{ $targetShop?->name ?? 'Default Shop' }}</strong>
            </span>
            @if($isLubeBusiness)
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                    <i class="bi bi-droplet-half me-1"></i> Auto Lube &amp; Oil Station Format
                </span>
            @else
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                    <i class="bi bi-shop me-1"></i> Standard Retail Format
                </span>
            @endif
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('products.template', array_merge($templateQueryParams, ['format' => 'xlsx'])) }}" class="btn btn-outline-success">
            <i class="bi bi-file-earmark-excel me-1"></i>Download Sample Excel (.xlsx)
        </a>
        <a href="{{ route('products.template', $templateQueryParams) }}" class="btn btn-outline-secondary">
            <i class="bi bi-filetype-csv me-1"></i>Download Sample CSV (.csv)
        </a>
        <a href="{{ route('products.index') }}" class="btn btn-outline-dark">
            <i class="bi bi-arrow-left me-1"></i>Back to Products
        </a>
    </div>
</div>

<x-errors />

<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold"><i class="bi bi-cloud-arrow-up text-primary me-2"></i>Upload Excel / CSV File</h5>
            </div>
            <div class="card-body p-4">
                @if(auth()->user()->isSuperAdmin() && $shops->count() > 1)
                    <form method="get" action="{{ route('products.import.create') }}" class="mb-3">
                        <label class="form-label fw-semibold">Switch Target Store (updates template format by business type)</label>
                        <select name="shop_id" class="form-select" onchange="this.form.submit()">
                            @foreach($shops as $shop)
                                <option value="{{ $shop->id }}" @selected($targetShop?->id == $shop->id)>
                                    {{ $shop->name }} ({{ $shop->code }}) &mdash; {{ $shop->business_type ?: 'Retail & General Business' }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif

                <form action="{{ route('products.import') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @if(auth()->user()->isSuperAdmin() && $targetShop)
                        <input type="hidden" name="shop_id" value="{{ $targetShop->id }}">
                    @endif

                    <div class="mb-4">
                        <label class="form-label fw-semibold">Select Spreadsheet File <span class="text-danger">*</span></label>
                        <input type="file" name="file" class="form-control form-control-lg @error('file') is-invalid @enderror" accept=".csv,.txt,.xlsx,.xls" required>
                        @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text mt-2">
                            Accepted formats: <code>.xlsx</code>, <code>.xls</code>, <code>.csv</code>, <code>.txt</code> (Max size: 10MB)
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('products.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" class="btn btn-success px-4 fw-semibold">
                            <i class="bi bi-cloud-arrow-up me-1"></i>Import Bulk Products
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card shadow-sm h-100 bg-light border">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold"><i class="bi bi-info-circle text-primary me-2"></i>Import Guidelines</h5>
            </div>
            <div class="card-body">
                <ul class="small text-secondary mb-3 ps-3">
                    <li class="mb-1"><strong>Required column:</strong> <code>Item Name</code></li>
                    <li class="mb-1"><strong>Brands &amp; Categories:</strong> Automatically created if they do not already exist in the store.</li>
                    <li class="mb-1"><strong>SKU:</strong> Optional &mdash; auto-generated if left blank, or skipped if a duplicate SKU already exists.</li>
                    <li class="mb-1"><strong>Pricing:</strong> Include <code>Purchase Price</code> and <code>Selling Price</code> to record cost and retail rates.</li>
                    <li class="mb-1"><strong>Opening Stock:</strong> Any positive quantity creates an initial <code>BATCH-001</code> and stock-in audit record.</li>
                    @if($isLubeBusiness)
                        <li class="mb-1">
                            <strong>Lube Classification:</strong> Use <code>oil</code> or <code>general</code> in <code>Product Classification</code>.
                            For oils, set <code>Oil Sub-Type</code> to <code>packaged</code>, <code>loose</code>, or <code>drum</code> and specify <code>Volume (Liters)</code>.
                        </li>
                    @endif
                </ul>

                <div class="alert alert-info py-2 px-3 small mb-0">
                    <i class="bi bi-lightbulb me-1"></i>
                    Tip: Download the <strong>Sample Excel (.xlsx)</strong> above so your column headers match your store's exact business type.
                </div>
            </div>
        </div>
    </div>
</div>

@php
    $failedRecords = session('failed_records', []);
@endphp

@if(!empty($failedRecords))
    <div class="card border-danger-subtle shadow-sm">
        <div class="card-header bg-danger-subtle py-2.5 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-danger">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>Failed Record
            </h6>
            <span class="badge text-bg-danger">{{ count($failedRecords) }} Failed</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width: 80px;" class="text-center">Row #</th>
                        <th>Item Name</th>
                        <th>SKU</th>
                        <th>Brand</th>
                        <th>Category</th>
                        <th>Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($failedRecords as $fail)
                        <tr>
                            <td class="text-center fw-bold font-monospace">{{ $fail['row'] }}</td>
                            <td class="fw-semibold text-dark">{{ $fail['item_name'] ?: '-' }}</td>
                            <td class="font-monospace text-secondary">{{ $fail['sku'] ?: '-' }}</td>
                            <td>{{ $fail['brand'] ?: '-' }}</td>
                            <td>{{ $fail['category'] ?: '-' }}</td>
                            <td class="text-danger fw-semibold">{{ $fail['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
