@extends('layouts.app')

@section('title', 'Return Slip #' . $saleReturn->return_no)

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
    <div>
        <h2 class="h4 fw-bold mb-1"><i class="bi bi-arrow-return-left text-danger me-2"></i>Customer Return &amp; Credit Note</h2>
        <p class="text-secondary mb-0">Return #<strong>{{ $saleReturn->return_no }}</strong> &bull; {{ $saleReturn->created_at->format('d-M-Y h:i A') }}</p>
    </div>

    <div class="d-flex gap-2">
        <a href="{{ route('sales.returns.receipt', $saleReturn) }}" target="_blank" class="btn btn-outline-dark">
            <i class="bi bi-printer me-1"></i>Thermal Return Slip (80mm)
        </a>
        <button type="button" onclick="window.print()" class="btn btn-outline-primary">
            <i class="bi bi-file-earmark-pdf me-1"></i>Print A4 Note
        </button>
        <a href="{{ route('pos') }}" class="btn btn-success">
            <i class="bi bi-cart3 me-1"></i>Back to POS
        </a>
    </div>
</div>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card p-4 shadow-sm border">
            <div class="row border-bottom pb-3 mb-3">
                <div class="col-sm-7">
                    <h3 class="h4 fw-bold text-primary mb-1">{{ $saleReturn->shop->name }}</h3>
                    <div class="text-secondary small">
                        <div>Branch Code: <strong>{{ $saleReturn->shop->code }}</strong></div>
                        @if($saleReturn->shop->address)
                            <div>{{ $saleReturn->shop->address }}</div>
                        @endif
                        @if($saleReturn->shop->phone)
                            <div>{{ $saleReturn->shop->phone }}</div>
                        @endif
                    </div>
                </div>
                <div class="col-sm-5 text-sm-end mt-2 mt-sm-0">
                    <div class="badge bg-danger fs-6 mb-1">SALES RETURN / CREDIT NOTE</div>
                    <div class="font-monospace fw-bold fs-5 text-dark">{{ $saleReturn->return_no }}</div>
                    <div class="text-secondary small">Date: {{ $saleReturn->created_at->format('d-M-Y h:i A') }}</div>
                    <div class="text-secondary small">Processed By: {{ $saleReturn->creator->name ?? 'Staff' }}</div>
                    @if($saleReturn->sale)
                        <div class="text-secondary small">Original Invoice: <a href="{{ route('sales.show', $saleReturn->sale) }}" class="font-monospace fw-semibold">{{ $saleReturn->sale->invoice_no }}</a></div>
                    @endif
                </div>
            </div>

            <div class="bg-light p-3 rounded-2 mb-3">
                <div class="row">
                    <div class="col-sm-4">
                        <span class="text-secondary small">Customer:</span>
                        <div class="fw-semibold">
                            @if($saleReturn->customer)
                                <a href="{{ route('sales.customers.show', $saleReturn->customer) }}" class="text-decoration-none">{{ $saleReturn->customer_name ?: $saleReturn->customer->name }}</a>
                            @else
                                {{ $saleReturn->customer_name ?: 'Walk-in Customer' }}
                            @endif
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <span class="text-secondary small">Phone:</span>
                        <div class="fw-semibold">{{ $saleReturn->customer_phone ?: 'N/A' }}</div>
                    </div>
                    <div class="col-sm-4">
                        <span class="text-secondary small">Return Reason:</span>
                        <div class="fw-semibold text-danger">{{ $saleReturn->reason }}</div>
                    </div>
                </div>
            </div>

            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 5%;">#</th>
                            <th style="width: 45%;">Returned Item</th>
                            <th style="width: 15%;" class="text-center">Brand</th>
                            <th style="width: 10%;" class="text-center">Qty</th>
                            <th style="width: 12%;" class="text-end">Refund Rate (Rs.)</th>
                            <th style="width: 13%;" class="text-end">Total (Rs.)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($saleReturn->items as $idx => $item)
                            <tr>
                                <td class="text-secondary small">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $item->inventoryItem?->item_name ?? 'Item' }}</div>
                                    <code class="small text-secondary">{{ $item->inventoryItem?->sku ?? '' }}</code>
                                </td>
                                <td class="text-center small">{{ $item->inventoryItem?->brand?->name ?? '-' }}</td>
                                <td class="text-center fw-bold">{{ number_format($item->quantity, 2) }}</td>
                                <td class="text-end">Rs. {{ number_format($item->unit_price, 2) }}</td>
                                <td class="text-end fw-semibold text-danger">Rs. {{ number_format($item->line_total, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="row justify-content-end mb-3">
                <div class="col-md-5">
                    <table class="table table-sm table-borderless mb-0">
                        <tr class="border-top border-bottom">
                            <td class="fs-6 fw-bold text-dark py-2">Total Refunded / Credited:</td>
                            <td class="fs-6 fw-bold text-danger text-end py-2">Rs. {{ number_format($saleReturn->total_refund, 2) }}</td>
                        </tr>
                        <tr>
                            <td class="text-secondary small">Refund Method:</td>
                            <td class="text-end fw-semibold text-uppercase small">{{ str($saleReturn->refund_method)->replace('_', ' ') }}</td>
                        </tr>
                    </table>
                </div>
            </div>

            @if($saleReturn->notes)
                <div class="alert alert-light border py-2 px-3 small text-secondary">
                    <strong>Notes:</strong> {{ $saleReturn->notes }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
