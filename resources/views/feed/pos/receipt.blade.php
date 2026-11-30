<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feeds Invoice #{{ $sale->invoice_no }} - {{ $sale->shop->name ?? 'Pets & Feeds' }}</title>
    <style>
        @page {
            margin: 0;
            size: 80mm auto;
        }
        body {
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            line-height: 1.35;
            color: #000;
            background: #fff;
            width: 78mm;
            margin: 0 auto;
            padding: 8px 4px;
        }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .fw-bold { font-weight: bold; }
        .divider { border-top: 1px dashed #000; margin: 6px 0; }
        .double-divider { border-top: 2px solid #000; margin: 6px 0; }
        .d-flex { display: flex; justify-content: space-between; }
        table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
        th, td { padding: 3px 0; }
        .badge { display: inline-block; padding: 2px 5px; border: 1px solid #000; font-weight: bold; }
        @media print {
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>

    <div class="no-print" style="margin-bottom: 12px; text-align: center;">
        <button onclick="window.print()" style="padding: 6px 14px; font-weight: bold; background: #198754; color: #fff; border: 0; border-radius: 4px; cursor: pointer;">
            🖨️ Print Receipt (80mm)
        </button>
        <button onclick="window.close()" style="padding: 6px 14px; margin-left: 8px; border: 1px solid #ccc; background: #fff; border-radius: 4px; cursor: pointer;">
            Close
        </button>
    </div>

    <div class="text-center">
        <h2 style="margin: 0; font-size: 16px; text-transform: uppercase;">{{ $sale->shop->name ?? 'PETS & FEEDS SHOP' }}</h2>
        <div style="font-size: 11px;">{{ $sale->shop->address ?? 'Grain Market, Main Road' }}</div>
        <div style="font-size: 11px;">Tel: {{ $sale->shop->phone ?? '+92 300 0000000' }}</div>
    </div>

    <div class="divider"></div>

    <div class="d-flex">
        <span>INVOICE #: <strong>{{ $sale->invoice_no }}</strong></span>
        <span>{{ $sale->created_at->format('d-M-y H:i') }}</span>
    </div>
    <div class="d-flex">
        <span>Customer: {{ $sale->customer_name ?: 'Walk-in' }}</span>
        <span>Cashier: {{ $sale->creator->name ?? 'Admin' }}</span>
    </div>
    @if($sale->customer_phone)
        <div style="font-size: 11px;">Contact: {{ $sale->customer_phone }}</div>
    @endif

    <div class="double-divider"></div>

    <table>
        <thead>
            <tr style="border-bottom: 1px dashed #000;">
                <th style="text-align: left; width: 48%;">ITEM</th>
                <th class="text-end" style="width: 26%;">QTY/WT</th>
                <th class="text-end" style="width: 26%;">TOTAL</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sale->items as $item)
                @php
                    $product = $item->inventoryItem;
                    $unit = $product ? ($product->unit ?: ($product->isLoose() ? 'KG' : 'PCS')) : 'Unit';
                    $isLoose = $product && $product->isLoose();
                    $qtyFormatted = $isLoose ? number_format($item->quantity, 3) . ' KG' : (rtrim(rtrim(number_format($item->quantity, 3), '0'), '.') . ' ' . $unit);
                @endphp
                <tr>
                    <td colspan="3" style="padding-top: 4px; font-weight: bold;">
                        {{ $product->item_name ?? 'Item' }}
                        @if($isLoose)
                            <span style="font-size: 10px; font-weight: normal;">(Open Feed)</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="font-size: 10.5px; color: #444; padding-left: 6px;">
                        @ Rs. {{ number_format($item->unit_price, 2) }}/{{ $unit }}
                    </td>
                    <td class="text-end font-monospace" style="font-size: 11px;">
                        {{ $qtyFormatted }}
                    </td>
                    <td class="text-end font-monospace fw-bold">
                        {{ number_format($item->line_total, 2) }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="divider"></div>

    <div class="d-flex" style="margin-bottom: 2px;">
        <span>Gross Subtotal:</span>
        <span class="text-end font-monospace">Rs. {{ number_format($sale->subtotal, 2) }}</span>
    </div>

    @if($sale->discount > 0 || $sale->items_discount_total > 0)
        <div class="d-flex" style="margin-bottom: 2px; color: #555;">
            <span>Total Discount:</span>
            <span class="text-end font-monospace">- Rs. {{ number_format($sale->discount + $sale->items_discount_total, 2) }}</span>
        </div>
    @endif

    <div class="double-divider"></div>

    <div class="d-flex fw-bold" style="font-size: 14px; margin-bottom: 4px;">
        <span>NET PAYABLE:</span>
        <span class="text-end font-monospace">Rs. {{ number_format($sale->total_amount, 2) }}</span>
    </div>

    <div class="d-flex" style="margin-bottom: 2px;">
        <span>Payment Method:</span>
        <span class="text-end fw-bold" style="text-transform: uppercase;">{{ $sale->payment_method }}</span>
    </div>

    <div class="d-flex" style="margin-bottom: 2px;">
        <span>Cash Tendered:</span>
        <span class="text-end font-monospace">Rs. {{ number_format($sale->paid_amount, 2) }}</span>
    </div>

    @if($sale->change_amount > 0)
        <div class="d-flex fw-bold" style="margin-bottom: 2px;">
            <span>Change Return:</span>
            <span class="text-end font-monospace">Rs. {{ number_format($sale->change_amount, 2) }}</span>
        </div>
    @endif

    <div class="divider"></div>

    <div class="text-center" style="margin-top: 10px; font-size: 11px;">
        <div class="fw-bold">*** QUALITY FEEDS &amp; PET SUPPLIES ***</div>
        <div>Weight certified accurate down to grams.</div>
        <div>Thank you for your visit!</div>
    </div>

    <script>
        window.addEventListener('load', function() {
            setTimeout(function() {
                window.print();
            }, 300);
        });
    </script>
</body>
</html>
