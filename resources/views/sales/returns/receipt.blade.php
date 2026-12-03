<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Return Slip #{{ $saleReturn->return_no }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Courier New', Courier, monospace; }
        body { background: #fff; color: #000; font-size: 13px; line-height: 1.35; padding: 10px; max-width: 320px; margin: auto; }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .fw-bold { font-weight: bold; }
        .border-top { border-top: 1px dashed #000; }
        .my-2 { margin-top: 8px; margin-bottom: 8px; }
        .py-1 { padding-top: 4px; padding-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { padding: 3px 0; font-size: 12px; }
        th { border-bottom: 1px dashed #000; text-align: left; }
        .no-print-bar { background: #f4f4f4; padding: 10px; margin-bottom: 15px; text-align: center; font-family: sans-serif; border-radius: 6px; }
        .btn { background: #dc2626; color: #fff; border: 0; padding: 6px 14px; font-size: 13px; font-weight: bold; cursor: pointer; border-radius: 4px; }
        .btn-secondary { background: #6c757d; text-decoration: none; display: inline-block; margin-left: 6px; }
        @media print { .no-print-bar { display: none !important; } body { max-width: 100%; padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print-bar">
        <button class="btn" onclick="window.print()">Print Return Slip</button>
        <a href="{{ route('sales.returns.show', $saleReturn) }}" class="btn btn-secondary">Close</a>
    </div>

    <div class="text-center">
        <h2 class="fw-bold" style="font-size: 17px;">{{ $saleReturn->shop->name }}</h2>
        <div style="font-size: 11px;">SALES RETURN SLIP</div>
    </div>

    <div class="border-top my-2"></div>

    <div style="font-size: 11px;">
        <div><strong>Return #:</strong> {{ $saleReturn->return_no }}</div>
        @if($saleReturn->sale)
            <div><strong>Orig. Invoice:</strong> {{ $saleReturn->sale->invoice_no }}</div>
        @endif
        <div><strong>Date:</strong> {{ $saleReturn->created_at->format('d/m/Y h:i A') }}</div>
        @if($saleReturn->customer_name)
            <div><strong>Customer:</strong> {{ $saleReturn->customer_name }}</div>
        @endif
        <div><strong>Reason:</strong> {{ $saleReturn->reason }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 55%;">Item</th>
                <th style="width: 15%; text-align: center;">Qty</th>
                <th style="width: 30%; text-align: right;">Refund</th>
            </tr>
        </thead>
        <tbody>
            @foreach($saleReturn->items as $item)
                <tr>
                    <td>
                        {{ $item->inventoryItem?->item_name ?? 'Product' }}
                        <div style="font-size: 10px;">{{ $item->quantity }} x {{ number_format($item->unit_price, 2) }}</div>
                    </td>
                    <td class="text-center">{{ number_format($item->quantity, 2) }}</td>
                    <td class="text-end">{{ number_format($item->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="border-top my-2"></div>

    <table style="font-size: 12px;">
        <tr class="fw-bold" style="font-size: 14px;">
            <td class="py-1">TOTAL REFUND:</td>
            <td class="text-end py-1">Rs. {{ number_format($saleReturn->total_refund, 2) }}</td>
        </tr>
        <tr>
            <td>Method:</td>
            <td class="text-end">{{ ucfirst(str_replace('_', ' ', $saleReturn->refund_method)) }}</td>
        </tr>
    </table>

    <div class="border-top my-2"></div>
    <div class="text-center" style="font-size: 11px;">Items restocked into inventory.</div>
</body>
</html>
