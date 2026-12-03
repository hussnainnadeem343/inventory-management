@extends('layouts.app')

@section('title', 'Invoice #' . $sale->invoice_no)

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
    <div>
        <h2 class="h4 fw-bold mb-1"><i class="bi bi-receipt text-primary me-2"></i>Invoice Details</h2>
        <p class="text-secondary mb-0">Invoice #<strong>{{ $sale->invoice_no }}</strong> &bull; {{ $sale->created_at->format('d-M-Y h:i A') }}</p>
    </div>

    <div class="d-flex gap-2">
        <a href="{{ route('sales.receipt', $sale) }}" target="_blank" class="btn btn-outline-dark">
            <i class="bi bi-printer me-1"></i>Thermal Receipt (80mm)
        </a>
        <button type="button" onclick="window.print()" class="btn btn-outline-primary">
            <i class="bi bi-file-earmark-pdf me-1"></i>Print A4 Invoice
        </button>
        <a href="{{ route('pos') }}" class="btn btn-success">
            <i class="bi bi-plus-circle me-1"></i>New Sale (POS)
        </a>
    </div>
</div>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card p-4 shadow-sm border" id="printable_invoice">
            {{-- Header --}}
            <div class="row border-bottom pb-3 mb-3">
                <div class="col-sm-7">
                    <h3 class="h4 fw-bold text-primary mb-1">{{ $sale->shop->name }}</h3>
                    <div class="text-secondary small">
                        <div>Branch Code: <strong>{{ $sale->shop->code }}</strong> &bull; {{ $sale->shop->business_type ?? 'Retail Store' }}</div>
                        @if($sale->shop->address)
                            <div><i class="bi bi-geo-alt me-1"></i>{{ $sale->shop->address }}</div>
                        @endif
                        @if($sale->shop->phone)
                            <div><i class="bi bi-telephone me-1"></i>{{ $sale->shop->phone }}</div>
                        @endif
                    </div>
                </div>
                <div class="col-sm-5 text-sm-end mt-2 mt-sm-0">
                    @php
                        $dueAmt = (float) $sale->due_amount;
                        $paidAmt = (float) $sale->paid_amount;
                    @endphp
                    @if($dueAmt > 0 && $paidAmt > 0)
                        <div class="badge bg-warning text-dark fs-6 mb-1">PARTIAL CREDIT INVOICE</div>
                    @elseif($dueAmt > 0)
                        <div class="badge bg-danger fs-6 mb-1">CREDIT / UNPAID INVOICE</div>
                    @else
                        <div class="badge bg-primary fs-6 mb-1">PAID INVOICE</div>
                    @endif
                    <div class="font-monospace fw-bold fs-5 text-dark">{{ $sale->invoice_no }}</div>
                    <div class="text-secondary small">Date: {{ $sale->created_at->format('d-M-Y h:i A') }}</div>
                    <div class="text-secondary small">Cashier: {{ $sale->creator->name ?? 'Staff' }}</div>
                </div>
            </div>

            {{-- Customer Info (if available) --}}
            @if($sale->customer_name || $sale->customer_phone)
                <div class="bg-light p-3 rounded-2 mb-3">
                    <div class="row">
                        <div class="col-sm-6">
                            <span class="text-secondary small">Customer Name:</span>
                            <div class="fw-semibold">
                                @if($sale->customer)
                                    <a href="{{ route('sales.customers.show', $sale->customer) }}" class="text-decoration-none">
                                        {{ $sale->customer_name ?: $sale->customer->name }} <i class="bi bi-box-arrow-up-right small ms-1 d-print-none"></i>
                                    </a>
                                @else
                                    {{ $sale->customer_name ?: 'Walk-in Customer' }}
                                @endif
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-secondary small">Phone Number:</span>
                            <div class="fw-semibold">{{ $sale->customer_phone ?: 'N/A' }}</div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Items Table --}}
            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 5%;">#</th>
                            <th style="width: 40%;">Item Description</th>
                            <th style="width: 12%;" class="text-center">Brand</th>
                            <th style="width: 13%;" class="text-end">Price (Rs.)</th>
                            <th style="width: 8%;" class="text-center">Qty</th>
                            <th style="width: 10%;" class="text-end">Discount</th>
                            <th style="width: 12%;" class="text-end">Total (Rs.)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sale->items as $idx => $item)
                            <tr>
                                <td class="text-secondary small">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $item->inventoryItem?->item_name ?? 'Item' }}</div>
                                    <code class="small text-secondary">{{ $item->inventoryItem?->sku ?? '' }}</code>
                                    @if($item->inventoryItem?->pack_label)
                                        <small class="text-muted">({{ $item->inventoryItem->pack_label }})</small>
                                    @endif
                                </td>
                                <td class="text-center small">{{ $item->inventoryItem?->brand?->name ?? '-' }}</td>
                                <td class="text-end">Rs. {{ number_format($item->unit_price, 2) }}</td>
                                <td class="text-center fw-bold">{{ number_format($item->quantity, 0) }}</td>
                                <td class="text-end {{ $item->discount > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">
                                    {{ $item->discount > 0 ? '- Rs. ' . number_format($item->discount, 2) : '-' }}
                                </td>
                                <td class="text-end fw-semibold">Rs. {{ number_format($item->line_total, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Financial Summary Breakdown --}}
            <div class="row justify-content-end mb-3">
                <div class="col-md-5">
                    <div class="table-responsive">
                        <table class="table table-sm table-borderless mb-0">
                            <tbody>
                                <tr>
                                    <td class="text-secondary">Gross Subtotal:</td>
                                    <td class="text-end fw-semibold">Rs. {{ number_format($sale->subtotal, 2) }}</td>
                                </tr>
                                @if($sale->items_discount_total > 0)
                                    <tr>
                                        <td class="text-danger">Item Discounts:</td>
                                        <td class="text-end text-danger fw-semibold">- Rs. {{ number_format($sale->items_discount_total, 2) }}</td>
                                    </tr>
                                @endif
                                @if($sale->discount > 0)
                                    <tr>
                                        <td class="text-danger">Bill Discount:</td>
                                        <td class="text-end text-danger fw-semibold">- Rs. {{ number_format($sale->discount, 2) }}</td>
                                    </tr>
                                @endif
                                @if((float) $sale->tax_amount > 0)
                                    <tr>
                                        <td class="text-secondary">Tax{{ (float) ($sale->tax_percentage ?? 0) > 0 ? ' (' . (float) $sale->tax_percentage . '%)' : '' }}:</td>
                                        <td class="text-end fw-semibold">+ Rs. {{ number_format($sale->tax_amount, 2) }}</td>
                                    </tr>
                                @endif
                                <tr class="border-top border-bottom">
                                    <td class="fs-6 fw-bold text-dark py-2">Net Total:</td>
                                    <td class="fs-6 fw-bold text-primary text-end py-2">Rs. {{ number_format($sale->total_amount, 2) }}</td>
                                </tr>
                                <tr>
                                    <td class="text-secondary small">Payment Method:</td>
                                    <td class="text-end fw-semibold text-uppercase small">{{ str($sale->payment_method)->replace('_', ' ') }}</td>
                                </tr>
                                <tr>
                                    <td class="text-secondary small">Paid Amount:</td>
                                    <td class="text-end fw-semibold small">Rs. {{ number_format($sale->paid_amount, 2) }}</td>
                                </tr>
                                @if((float) $sale->due_amount > 0)
                                    <tr>
                                        <td class="text-danger fw-bold small">Balance Due (Credit):</td>
                                        <td class="text-end text-danger fw-bold small">Rs. {{ number_format($sale->due_amount, 2) }}</td>
                                    </tr>
                                @endif
                                @if($sale->change_amount > 0)
                                    <tr>
                                        <td class="text-success small">Change Returned:</td>
                                        <td class="text-end text-success fw-bold small">Rs. {{ number_format($sale->change_amount, 2) }}</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            @if($sale->notes)
                <div class="alert alert-light border py-2 px-3 small text-secondary">
                    <strong>Notes:</strong> {{ $sale->notes }}
                </div>
            @endif

            {{-- Printable Official Authorization Signatures Footer (Print Only) --}}
            <div class="d-none d-print-block print-signature-block mb-4">
                <div class="row text-center">
                    <div class="col-4">
                        <div class="border-top border-dark pt-2 mx-3">
                            <strong class="d-block text-dark small text-uppercase">Prepared / Cashier</strong>
                            <span class="text-secondary" style="font-size: 11px;">{{ $sale->creator->name ?? 'Staff' }}</span>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="border-top border-dark pt-2 mx-3">
                            <strong class="d-block text-dark small text-uppercase">Customer Acknowledgment</strong>
                            <span class="text-secondary" style="font-size: 11px;">Received in Good Condition</span>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="border-top border-dark pt-2 mx-3">
                            <strong class="d-block text-dark small text-uppercase">Authorized Signature</strong>
                            <span class="text-secondary" style="font-size: 11px;">Store Manager / Stamp</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Footer --}}
            <div class="border-top pt-3 text-center text-secondary small">
                <p class="mb-0">Thank you for your business! Please retain this receipt for any exchange within 7 days.</p>
                <div class="text-muted" style="font-size: 11px;">Powered by DenFin ERP</div>
            </div>
        </div>

        @if((float) $sale->due_amount > 0)
            <div class="card border-warning-subtle shadow-sm mt-3 d-print-none">
                <div class="card-header bg-warning-subtle py-2">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-cash-coin me-2 text-warning"></i>Receive Credit Payment (Remaining Due: Rs. {{ number_format($sale->due_amount, 2) }})</h6>
                </div>
                <div class="card-body">
                    <form method="post" action="{{ route('sales.collect-payment', $sale) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Amount (Rs.) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" max="{{ $sale->due_amount }}" name="amount" class="form-control form-control-sm fw-bold" value="{{ $sale->due_amount }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Payment Method <span class="text-danger">*</span></label>
                            <select name="payment_method" class="form-select form-select-sm" required>
                                <option value="cash">Cash</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="card">Card</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>
                        @if(isset($paymentAccounts) && $paymentAccounts->isNotEmpty())
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Deposit Account</label>
                                <select name="payment_account_id" class="form-select form-select-sm">
                                    @foreach($paymentAccounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Ref # / Date</label>
                            <input type="text" name="reference_no" class="form-control form-control-sm" placeholder="Optional Ref #">
                        </div>
                        <div class="col-md-9">
                            <input type="text" name="notes" class="form-control form-control-sm" placeholder="Notes (optional)">
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-success btn-sm w-100 fw-semibold">
                                <i class="bi bi-check2-circle me-1"></i>Record Payment
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @if($sale->payments && $sale->payments->isNotEmpty())
            <div class="card shadow-sm mt-3 d-print-none">
                <div class="card-header bg-white py-2">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-clock-history me-1 text-success"></i>Credit Payment Collection History</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th>Voucher #</th>
                                <th>Date</th>
                                <th>Method</th>
                                <th>Account</th>
                                <th>Received By</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sale->payments as $pay)
                                <tr>
                                    <td class="font-monospace fw-semibold small">{{ $pay->voucher_no }}</td>
                                    <td class="small">{{ $pay->payment_date?->format('d-M-Y') }}</td>
                                    <td class="small">{{ ucfirst(str_replace('_', ' ', $pay->payment_method)) }}</td>
                                    <td class="small">{{ $pay->paymentAccount?->name ?? '-' }}</td>
                                    <td class="small">{{ $pay->creator?->name ?? '-' }}</td>
                                    <td class="text-end fw-bold text-success">Rs. {{ number_format($pay->amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if($sale->returns && $sale->returns->isNotEmpty())
            <div class="card shadow-sm mt-3 d-print-none">
                <div class="card-header bg-white py-2">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-arrow-return-left me-1 text-danger"></i>Linked Sales Returns</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th>Return #</th>
                                <th>Date</th>
                                <th>Method</th>
                                <th>Reason</th>
                                <th class="text-end">Refunded</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sale->returns as $ret)
                                <tr>
                                    <td><a href="{{ route('sales.returns.show', $ret) }}" class="font-monospace fw-semibold text-danger text-decoration-none">{{ $ret->return_no }}</a></td>
                                    <td class="small">{{ $ret->created_at?->format('d-M-Y h:i A') }}</td>
                                    <td class="small">{{ ucfirst(str_replace('_', ' ', $ret->refund_method)) }}</td>
                                    <td class="small">{{ $ret->reason }}</td>
                                    <td class="text-end fw-bold text-danger">Rs. {{ number_format($ret->total_refund, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
