@extends('layouts.app')

@section('title', 'POS Counter Billing')

@section('content')
<style>
    /* Remove native number spinners completely in POS */
    input[type=number]::-webkit-inner-spin-button,
    input[type=number]::-webkit-outer-spin-button {
        -webkit-appearance: none !important;
        margin: 0 !important;
    }
    input[type=number] {
        -moz-appearance: textfield !important;
    }

    /* Cart Table Input Sizing */
    .cart-qty-box {
        min-width: 105px;
        max-width: 120px;
    }
    .cart-price-box {
        min-width: 115px;
        max-width: 135px;
    }
    .cart-discount-box {
        min-width: 95px;
        max-width: 115px;
    }
    .cart-qty-box .input-qty {
        font-weight: 700 !important;
        font-size: 0.95rem !important;
        padding-left: 3px !important;
        padding-right: 3px !important;
    }
    .cart-price-box .input-price,
    .cart-discount-box .input-item-discount {
        font-weight: 600 !important;
        font-size: 0.92rem !important;
        padding-left: 6px !important;
        padding-right: 6px !important;
    }
</style>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
    <div>
        <h2 class="h4 fw-bold mb-1"><i class="bi bi-cart3 text-primary me-2"></i>POS Counter Billing</h2>
        <p class="text-secondary mb-0">
            Active Store: <strong class="text-dark">{{ $currentShop->name }}</strong> ({{ $currentShop->code }})
        </p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        @if(auth()->user()->isSuperAdmin() && $shops->count() > 1)
            <form method="get" action="{{ route('pos') }}" class="d-flex align-items-center gap-2">
                <label class="form-label mb-0 fw-semibold text-secondary small text-nowrap">Shop:</label>
                <select name="shop_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach($shops as $s)
                        <option value="{{ $s->id }}" @selected($currentShop->id == $s->id)>{{ $s->name }} ({{ $s->code }})</option>
                    @endforeach
                </select>
            </form>
        @endif
        <button type="button" id="btn_toggle_return_mode" class="btn btn-danger btn-sm fw-semibold" title="Switch to Customer Return & Refund flow">
            <i class="bi bi-arrow-return-left me-1"></i>Return
        </button>
        <a href="{{ route('sales.returns.index') }}" class="btn btn-outline-secondary btn-sm" title="View processed sales returns">
            <i class="bi bi-clock-history me-1"></i>Returns
        </a>
        <a href="{{ route('sales.customers.index', ['due_only' => 1]) }}" class="btn btn-outline-warning btn-sm" title="View customer credit & due balances">
            <i class="bi bi-journal-text me-1"></i>Customer Credit
        </a>
        <a href="{{ route('sales.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-receipt me-1"></i>Past Invoices
        </a>
        @if(auth()->user()->hasPermission('reports.sales'))
            <a href="{{ route('reports.cash-register') }}" class="btn btn-outline-danger btn-sm" title="Reconcile and close daily cash drawer">
                <i class="bi bi-lock-fill me-1"></i>Close Cash
            </a>
        @endif
    </div>
</div>

<x-errors />

<form id="pos_form" method="post" action="{{ route('sales.store') }}">
    @csrf
    @if(auth()->user()->isSuperAdmin())
        <input type="hidden" name="shop_id" value="{{ $currentShop->id }}">
    @endif

    <div class="row g-3">
        {{-- Left Column: Search & Cart Items --}}
        <div class="col-lg-8">
            {{-- Fast Product Picker --}}
            <div class="card p-3 mb-3 shadow-sm border-primary-subtle">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <label class="form-label mb-0 fw-bold"><i class="bi bi-upc-scan me-1 text-primary"></i>Scan Barcode or Search Product:</label>
                </div>
                <div class="row g-2">
                    <div class="col-md-9">
                        <select id="product_search_picker" class="form-select searchable-select">
                            <option value="">-- Type product name, SKU or brand... --</option>
                            @foreach($products as $prod)
                                @php
                                    $activeBatch = $prod->batches?->first();
                                    $effectivePrice = ($activeBatch && $activeBatch->selling_price > 0)
                                        ? (float) $activeBatch->selling_price
                                        : (float) ($prod->selling_price ?? 0);
                                @endphp
                                <option value="{{ $prod->id }}"
                                    data-id="{{ $prod->id }}"
                                    data-name="{{ $prod->item_name }}"
                                    data-sku="{{ $prod->sku }}"
                                    data-stock="{{ (float) $prod->quantity }}"
                                    data-price="{{ $effectivePrice }}"
                                    data-batch="{{ $activeBatch?->batch_no ?? '' }}"
                                    data-brand="{{ $prod->brand?->name ?? '' }}"
                                    data-pack="{{ $prod->pack_label ?? '' }}">
                                    {{ $prod->item_name }} ({{ $prod->sku }}) &bull; Stock: {{ number_format($prod->quantity, 0) }} &bull; Rs. {{ number_format($effectivePrice, 2) }}@if($activeBatch && $activeBatch->batch_no) [{{ $activeBatch->batch_no }}]@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="button" id="btn_add_to_cart" class="btn btn-primary w-100">
                            <i class="bi bi-plus-circle me-1"></i>Add to Bill
                        </button>
                    </div>
                </div>
            </div>

            {{-- Cart Items Table --}}
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center py-2">
                    <div class="fw-bold"><i class="bi bi-basket3 me-1"></i>Sale Basket (<span id="cart_count_badge">0</span> items)</div>
                    <button type="button" id="btn_clear_cart" class="btn btn-sm btn-outline-danger py-0" style="display: none;">
                        <i class="bi bi-trash3 me-1"></i>Clear All
                    </button>
                </div>
                <div class="table-responsive" style="min-height: 280px;">
                    <table class="table table-hover align-middle mb-0" id="cart_table">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 3%;" class="text-center">#</th>
                                <th style="width: 32%;">Product</th>
                                <th style="width: 18%;" class="text-center">Quantity</th>
                                <th style="width: 15%;" class="text-end">Price (Rs.)</th>
                                <th style="width: 15%;" class="text-end">Discount (Rs.)</th>
                                <th style="width: 14%;" class="text-end">Total (Rs.)</th>
                                <th style="width: 3%;" class="text-center"></th>
                            </tr>
                        </thead>
                        <tbody id="cart_items_tbody">
                            <tr id="cart_empty_row">
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="bi bi-cart-x fs-1 d-block mb-2 text-secondary opacity-50"></i>
                                    <strong>Your sale basket is empty</strong>
                                    <div class="small">Search and add products above to start billing.</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Right Column: Checkout & Summary --}}
        <div class="col-lg-4">
            <div class="card shadow-sm sticky-top" style="top: 85px;">
                <div class="card-header bg-light py-2">
                    <h3 class="h6 mb-0 fw-bold"><i class="bi bi-calculator me-1"></i>Bill & Checkout</h3>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Total Line Items:</span>
                        <strong id="summary_total_items">0</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Gross Subtotal:</span>
                        <strong class="fs-6" id="summary_subtotal">Rs. 0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2 text-danger">
                        <span>Item Discounts:</span>
                        <strong id="summary_items_discount">- Rs. 0.00</strong>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small text-secondary mb-1">Bill Discount / Round-off (Rs.):</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">Rs.</span>
                            <input type="number" step="any" min="0" name="discount" id="input_discount" class="form-control text-end fw-semibold" value="{{ old('discount', 0) }}" {{ auth()->user()->hasPermission('pos.discount_bill') ? '' : 'readonly title="Requires bill discount permission"' }}>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small text-secondary mb-1">Tax (% or Rs.):</label>
                        <input type="hidden" name="tax_mode" id="input_tax_mode" value="{{ old('tax_mode', 'amount') }}">
                        <div class="row g-2">
                            <div class="col-5">
                                <div class="input-group input-group-sm">
                                    <input type="number" step="any" min="0" max="100" name="tax_percentage" id="input_tax_percent" class="form-control text-end fw-semibold" value="{{ old('tax_percentage', 0) }}" placeholder="0" title="Tax Percentage (%)">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                            <div class="col-7">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">Rs.</span>
                                    <input type="number" step="any" min="0" name="tax_amount" id="input_tax_amount" class="form-control text-end fw-semibold" value="{{ old('tax_amount', 0) }}" placeholder="0" title="Tax Amount (Rs.)">
                                </div>
                            </div>
                        </div>
                    </div>

                    <hr class="my-3">

                    <div class="bg-primary-subtle p-3 rounded-3 mb-3 border border-primary-subtle">
                        <div class="text-secondary small fw-semibold">Net Payable:</div>
                        <div class="text-primary fw-bold display-6" id="summary_net_total" style="font-size: 2rem;">Rs. 0.00</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Payment Method <span class="text-danger">*</span></label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="payment_method" id="pay_cash" value="cash" @checked(old('payment_method', 'cash') === 'cash')>
                            <label class="btn btn-outline-secondary btn-sm" for="pay_cash"><i class="bi bi-cash me-1"></i>Cash</label>

                            <input type="radio" class="btn-check" name="payment_method" id="pay_card" value="card" @checked(old('payment_method') === 'card')>
                            <label class="btn btn-outline-secondary btn-sm" for="pay_card"><i class="bi bi-credit-card me-1"></i>Card</label>

                            <input type="radio" class="btn-check" name="payment_method" id="pay_bank" value="bank_transfer" @checked(old('payment_method') === 'bank_transfer')>
                            <label class="btn btn-outline-secondary btn-sm" for="pay_bank"><i class="bi bi-bank me-1"></i>Bank</label>

                            <input type="radio" class="btn-check" name="payment_method" id="pay_credit" value="credit" @checked(old('payment_method') === 'credit')>
                            <label class="btn btn-outline-warning text-dark btn-sm" for="pay_credit"><i class="bi bi-journal-text me-1"></i>Credit</label>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small text-secondary mb-1" id="label_paid_amount">Cash Received:</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">Rs.</span>
                                <input type="number" step="any" min="0" name="paid_amount" id="input_paid_amount" class="form-control text-end fw-bold" value="{{ old('paid_amount') }}" placeholder="Full">
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label small text-secondary mb-1" id="label_change_due">Change Return:</label>
                            <div class="form-control form-control-sm text-end fw-bold bg-light text-success" id="display_change">
                                Rs. 0.00
                            </div>
                        </div>
                    </div>

                    {{-- Customer details (Optional for Cash, Required for Credit) --}}
                    <div class="accordion accordion-flush mb-3" id="customerAccordion">
                        <div class="accordion-item border rounded-2">
                            <h2 class="accordion-header">
                                <button class="accordion-button {{ old('payment_method') === 'credit' ? '' : 'collapsed' }} py-2 px-3 small text-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#customerFields">
                                    <i class="bi bi-person me-2"></i>Customer Info / Credit Account
                                    <span id="credit_customer_req_hint" class="badge text-bg-warning ms-2" style="display: none;">Required for Credit</span>
                                </button>
                            </h2>
                            <div id="customerFields" class="accordion-collapse collapse {{ old('payment_method') === 'credit' ? 'show' : '' }} p-2">
                                <div class="mb-2">
                                    <label class="form-label small text-secondary mb-1">Registered Customer:</label>
                                    <select name="customer_id" id="select_customer_id" class="form-select form-select-sm searchable-select">
                                        <option value="">-- New / Walk-in Customer --</option>
                                        @foreach($customers as $cust)
                                            <option value="{{ $cust->id }}"
                                                data-name="{{ $cust->name }}"
                                                data-phone="{{ $cust->phone ?? '' }}"
                                                data-balance="{{ (float) $cust->current_balance }}"
                                                data-limit="{{ (float) $cust->credit_limit }}"
                                                @selected(old('customer_id') == $cust->id)>
                                                {{ $cust->name }}{{ $cust->phone ? ' (' . $cust->phone . ')' : '' }}@if((float) $cust->current_balance > 0) - Due: Rs. {{ number_format($cust->current_balance, 2) }}@endif
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div id="customer_credit_badge" class="alert alert-warning py-1.5 px-2 small mb-2" style="display: none;"></div>
                                <div class="mb-2">
                                    <input type="text" name="customer_name" id="input_customer_name" class="form-control form-control-sm" value="{{ old('customer_name') }}" placeholder="Customer Name">
                                </div>
                                <div class="mb-2">
                                    <input type="text" name="customer_phone" id="input_customer_phone" class="form-control form-control-sm" value="{{ old('customer_phone') }}" placeholder="Phone Number">
                                </div>
                                <div>
                                    <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Sale Notes...">{{ old('notes') }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <button type="submit" id="btn_submit_sale" class="btn btn-success btn-lg w-100 py-3 fw-bold shadow" disabled>
                        <i class="bi bi-lightning-charge-fill me-1"></i>Complete Sale & Invoice
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

{{-- CUSTOMER RETURN FLOW SECTION (Shown when POS Return button is clicked) --}}
<form id="pos_return_form" method="post" action="{{ route('sales.returns.store') }}" style="display: none;">
    @csrf
    <input type="hidden" name="_return_mode" value="1">
    @if(auth()->user()->isSuperAdmin())
        <input type="hidden" name="shop_id" value="{{ $currentShop->id }}">
    @endif

    <div class="alert alert-danger d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3 shadow-sm">
        <div>
            <strong class="fs-6"><i class="bi bi-arrow-return-left me-2"></i>Customer Return &amp; Refund Mode</strong>
            <div class="small">Select product(s) directly or load from a past invoice to restock inventory and process refund / credit adjustment.</div>
        </div>
        <button type="button" id="btn_back_to_sale_mode" class="btn btn-light btn-sm fw-semibold text-nowrap">
            <i class="bi bi-cart3 me-1"></i>Back to Sale Billing
        </button>
    </div>

    <div class="row g-3">
        {{-- Left Column: Invoice Lookup, Product Picker & Return Basket --}}
        <div class="col-lg-8">
            <div class="card p-3 mb-3 shadow-sm border-danger-subtle">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-bold text-secondary mb-1">
                            <i class="bi bi-receipt me-1 text-danger"></i>Load From Past Invoice (Optional):
                        </label>
                        <select name="sale_id" id="return_sale_select" class="form-select form-select-sm searchable-select">
                            <option value="">-- Direct Product Return (No Invoice) --</option>
                            @foreach($recentSales as $rs)
                                <option value="{{ $rs->id }}" @selected(old('sale_id') == $rs->id)>
                                    {{ $rs->invoice_no }} &bull; {{ $rs->customer_name ?: 'Walk-in' }} &bull; Rs. {{ number_format($rs->total_amount, 2) }}@if((float)$rs->due_amount > 0) (Due: Rs. {{ number_format($rs->due_amount, 2) }})@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-bold text-secondary mb-1">
                            <i class="bi bi-upc-scan me-1 text-danger"></i>Select Product to Return:
                        </label>
                        <div class="row g-2">
                            <div class="col-8">
                                <select id="return_product_picker" class="form-select form-select-sm searchable-select">
                                    <option value="">-- Search product name or SKU... --</option>
                                    @foreach($products as $prod)
                                        @php
                                            $activeBatch = $prod->batches?->first();
                                            $effectivePrice = ($activeBatch && $activeBatch->selling_price > 0)
                                                ? (float) $activeBatch->selling_price
                                                : (float) ($prod->selling_price ?? 0);
                                        @endphp
                                        <option value="{{ $prod->id }}"
                                            data-id="{{ $prod->id }}"
                                            data-name="{{ $prod->item_name }}"
                                            data-sku="{{ $prod->sku }}"
                                            data-price="{{ $effectivePrice }}"
                                            data-brand="{{ $prod->brand?->name ?? '' }}">
                                            {{ $prod->item_name }} ({{ $prod->sku }}) &bull; Rs. {{ number_format($effectivePrice, 2) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-4">
                                <button type="button" id="btn_add_to_return" class="btn btn-danger btn-sm w-100 h-100">
                                    <i class="bi bi-plus-circle me-1"></i>Add Return
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-danger-subtle">
                <div class="card-header bg-white d-flex justify-content-between align-items-center py-2">
                    <div class="fw-bold text-danger"><i class="bi bi-box-arrow-in-left me-1"></i>Return Items Basket (<span id="return_count_badge">0</span> items)</div>
                    <button type="button" id="btn_clear_return" class="btn btn-sm btn-outline-danger py-0" style="display: none;">
                        <i class="bi bi-trash3 me-1"></i>Clear Return
                    </button>
                </div>
                <div class="table-responsive" style="min-height: 260px;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 4%;" class="text-center">#</th>
                                <th style="width: 38%;">Product</th>
                                <th style="width: 20%;" class="text-center">Return Qty</th>
                                <th style="width: 18%;" class="text-end">Refund Price (Rs.)</th>
                                <th style="width: 15%;" class="text-end">Line Refund (Rs.)</th>
                                <th style="width: 5%;" class="text-center"></th>
                            </tr>
                        </thead>
                        <tbody id="return_items_tbody">
                            <tr id="return_empty_row">
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="bi bi-arrow-return-left fs-1 d-block mb-2 text-danger opacity-50"></i>
                                    <strong>No items added for return</strong>
                                    <div class="small">Select a product above or load a past invoice to begin the return flow.</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Right Column: Refund Summary & Reason --}}
        <div class="col-lg-4">
            <div class="card shadow-sm border-danger-subtle sticky-top" style="top: 85px;">
                <div class="card-header bg-danger-subtle py-2">
                    <h3 class="h6 mb-0 fw-bold text-danger"><i class="bi bi-cash-coin me-1"></i>Return &amp; Refund Summary</h3>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Total Units Returned:</span>
                        <strong id="return_summary_units">0</strong>
                    </div>

                    <div class="bg-danger-subtle p-3 rounded-3 mb-3 border border-danger-subtle">
                        <div class="text-secondary small fw-semibold">Total Refund / Credit Amount:</div>
                        <div class="text-danger fw-bold display-6" id="return_summary_total" style="font-size: 2rem;">Rs. 0.00</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Refund Method <span class="text-danger">*</span></label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="refund_method" id="ref_cash" value="cash" @checked(old('refund_method', 'cash') === 'cash')>
                            <label class="btn btn-outline-secondary btn-sm" for="ref_cash">Cash</label>

                            <input type="radio" class="btn-check" name="refund_method" id="ref_card" value="card" @checked(old('refund_method') === 'card')>
                            <label class="btn btn-outline-secondary btn-sm" for="ref_card">Card</label>

                            <input type="radio" class="btn-check" name="refund_method" id="ref_bank" value="bank_transfer" @checked(old('refund_method') === 'bank_transfer')>
                            <label class="btn btn-outline-secondary btn-sm" for="ref_bank">Bank</label>

                            <input type="radio" class="btn-check" name="refund_method" id="ref_credit" value="credit_adjustment" @checked(old('refund_method') === 'credit_adjustment')>
                            <label class="btn btn-outline-warning text-dark btn-sm" for="ref_credit">Credit Adj.</label>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Return Reason <span class="text-danger">*</span></label>
                        <input type="text" name="reason" id="return_reason_input" list="returnReasonOptions" class="form-control form-control-sm" value="{{ old('reason', 'Customer Return') }}" placeholder="e.g. Defective, Wrong Item..." required>
                        <datalist id="returnReasonOptions">
                            <option value="Defective / Damaged">
                            <option value="Wrong Item / Specification">
                            <option value="Customer Changed Mind">
                            <option value="Expired / Near Expiry">
                            <option value="Excess Quantity Purchased">
                        </datalist>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">
                            Customer Account
                            <span id="return_customer_req_badge" class="badge text-bg-warning ms-1" style="display: none;">Required for Credit Adj.</span>
                        </label>
                        <select name="customer_id" id="return_customer_id" class="form-select form-select-sm searchable-select mb-2">
                            <option value="">-- Walk-in / Select Customer --</option>
                            @foreach($customers as $cust)
                                <option value="{{ $cust->id }}"
                                    data-name="{{ $cust->name }}"
                                    data-phone="{{ $cust->phone ?? '' }}"
                                    data-balance="{{ (float) $cust->current_balance }}"
                                    @selected(old('customer_id') == $cust->id)>
                                    {{ $cust->name }}{{ $cust->phone ? ' (' . $cust->phone . ')' : '' }}@if((float) $cust->current_balance > 0) - Due: Rs. {{ number_format($cust->current_balance, 2) }}@endif
                                </option>
                            @endforeach
                        </select>
                        <div id="return_customer_balance_hint" class="alert alert-warning py-1 px-2 small mb-2" style="display: none;"></div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <input type="text" name="customer_name" id="return_customer_name" class="form-control form-control-sm" value="{{ old('customer_name') }}" placeholder="Customer Name">
                            </div>
                            <div class="col-6">
                                <input type="text" name="customer_phone" id="return_customer_phone" class="form-control form-control-sm" value="{{ old('customer_phone') }}" placeholder="Phone">
                            </div>
                        </div>
                        <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Optional return notes...">{{ old('notes') }}</textarea>
                    </div>

                    <button type="submit" id="btn_submit_return" class="btn btn-danger btn-lg w-100 py-3 fw-bold shadow" disabled>
                        <i class="bi bi-arrow-return-left me-1"></i>Complete Return &amp; Restock
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<x-open-counter-modal :should-show="$shouldShowOpenCounterPopup ?? false" :shop-id="$currentShop->id" />
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const productPicker = document.getElementById('product_search_picker');
    const btnAddToCart = document.getElementById('btn_add_to_cart');
    const tbody = document.getElementById('cart_items_tbody');
    const emptyRow = document.getElementById('cart_empty_row');
    const cartCountBadge = document.getElementById('cart_count_badge');
    const btnClearCart = document.getElementById('btn_clear_cart');
    const summaryTotalItems = document.getElementById('summary_total_items');
    const summarySubtotal = document.getElementById('summary_subtotal');
    const inputDiscount = document.getElementById('input_discount');
    const inputTaxMode = document.getElementById('input_tax_mode');
    const inputTaxPercent = document.getElementById('input_tax_percent');
    const inputTaxAmount = document.getElementById('input_tax_amount');
    const summaryNetTotal = document.getElementById('summary_net_total');
    const inputPaidAmount = document.getElementById('input_paid_amount');
    const labelPaidAmount = document.getElementById('label_paid_amount');
    const labelChangeDue = document.getElementById('label_change_due');
    const displayChange = document.getElementById('display_change');
    const btnSubmitSale = document.getElementById('btn_submit_sale');
    const paymentMethodRadios = document.querySelectorAll('input[name="payment_method"]');
    const customerFieldsCollapse = document.getElementById('customerFields');
    const selectCustomerId = document.getElementById('select_customer_id');
    const inputCustomerName = document.getElementById('input_customer_name');
    const inputCustomerPhone = document.getElementById('input_customer_phone');
    const customerCreditBadge = document.getElementById('customer_credit_badge');
    const creditCustomerReqHint = document.getElementById('credit_customer_req_hint');

    let cart = [];

    function getSelectedPaymentMethod() {
        const checked = document.querySelector('input[name="payment_method"]:checked');
        return checked ? checked.value : 'cash';
    }

    function syncCustomerRequirement() {
        const isCredit = getSelectedPaymentMethod() === 'credit';
        const hasRegisteredCustomer = selectCustomerId && selectCustomerId.value !== '';

        if (creditCustomerReqHint) {
            creditCustomerReqHint.style.display = isCredit ? 'inline-block' : 'none';
        }
        if (inputCustomerName) {
            inputCustomerName.required = isCredit && !hasRegisteredCustomer;
            inputCustomerName.placeholder = isCredit && !hasRegisteredCustomer
                ? 'Customer Name (Required for Credit)'
                : 'Customer Name';
        }
        if (isCredit && customerFieldsCollapse && !customerFieldsCollapse.classList.contains('show')) {
            bootstrap.Collapse.getOrCreateInstance(customerFieldsCollapse, { toggle: false }).show();
        }
        if (labelPaidAmount) {
            labelPaidAmount.textContent = isCredit ? 'Advance Paid (Rs.):' : 'Cash Received:';
        }
        if (inputPaidAmount) {
            inputPaidAmount.placeholder = isCredit ? '0 (Credit)' : 'Full';
        }
    }

    function updateCustomerInfoDisplay() {
        if (!selectCustomerId) return;
        const opt = selectCustomerId.options[selectCustomerId.selectedIndex];
        if (opt && opt.value) {
            const name = opt.getAttribute('data-name') || '';
            const phone = opt.getAttribute('data-phone') || '';
            const bal = parseFloat(opt.getAttribute('data-balance')) || 0;
            const limit = parseFloat(opt.getAttribute('data-limit')) || 0;

            if (inputCustomerName) inputCustomerName.value = name;
            if (inputCustomerPhone) inputCustomerPhone.value = phone;

            if (customerCreditBadge) {
                let msg = `<strong>Current Due:</strong> Rs. ${bal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
                if (limit > 0) {
                    const remaining = Math.max(0, limit - bal);
                    msg += ` &bull; <strong>Limit:</strong> Rs. ${limit.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})} (Avail: Rs. ${remaining.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})})`;
                }
                customerCreditBadge.innerHTML = msg;
                customerCreditBadge.style.display = 'block';
            }
        } else {
            if (customerCreditBadge) {
                customerCreditBadge.style.display = 'none';
                customerCreditBadge.innerHTML = '';
            }
        }
        syncCustomerRequirement();
    }

    function addSelectedProduct() {
        const selectedOption = productPicker.options[productPicker.selectedIndex];
        if (!selectedOption || !selectedOption.value) return;

        const id = parseInt(selectedOption.getAttribute('data-id'));
        const name = selectedOption.getAttribute('data-name');
        const sku = selectedOption.getAttribute('data-sku');
        const stock = parseFloat(selectedOption.getAttribute('data-stock')) || 0;
        const price = parseFloat(selectedOption.getAttribute('data-price')) || 0;
        const batch = selectedOption.getAttribute('data-batch') || '';
        const brand = selectedOption.getAttribute('data-brand') || '';
        const pack = selectedOption.getAttribute('data-pack') || '';

        if (stock <= 0) {
            alert(`'${name}' is currently out of stock (Stock: 0).`);
            return;
        }

        // Check if already in cart
        const existing = cart.find(item => item.id === id);
        if (existing) {
            if (existing.quantity + 1 > stock) {
                alert(`Cannot add more. Only ${stock} units in stock for '${name}'.`);
                return;
            }
            existing.quantity += 1;
        } else {
            cart.push({
                id: id,
                name: name,
                sku: sku,
                batch: batch,
                stock: stock,
                price: price,
                discount: 0,
                quantity: 1,
                brand: brand,
                pack: pack
            });
        }

        // Reset selector
        if (productPicker.tomselect) {
            productPicker.tomselect.clear();
        } else {
            productPicker.value = '';
        }

        renderCart();
    }

    btnAddToCart.addEventListener('click', addSelectedProduct);

    // Auto add when selecting in TomSelect
    if (productPicker.tomselect) {
        productPicker.tomselect.on('change', function(val) {
            if (val) {
                addSelectedProduct();
            }
        });
    }

    function renderCart() {
        tbody.innerHTML = '';

        if (cart.length === 0) {
            tbody.appendChild(emptyRow);
            cartCountBadge.textContent = '0';
            btnClearCart.style.display = 'none';
            btnSubmitSale.disabled = true;
            updateTotals();
            return;
        }

        btnClearCart.style.display = 'inline-block';
        btnSubmitSale.disabled = false;
        cartCountBadge.textContent = cart.length;

        cart.forEach((item, index) => {
            const tr = document.createElement('tr');
            const grossLine = item.quantity * item.price;
            const itemDisc = Math.max(0, parseFloat(item.discount) || 0);
            const lineTotal = Math.max(0, grossLine - itemDisc).toFixed(2);

            tr.innerHTML = `
                <td class="text-secondary small text-center">${index + 1}</td>
                <td>
                    <div class="fw-semibold text-dark text-break">${item.name}</div>
                    <div class="small text-secondary">
                        <code>${item.sku}</code>
                        ${item.brand ? '&bull; ' + item.brand : ''}
                        ${item.pack ? '&bull; ' + item.pack : ''}
                        ${item.batch ? '&bull; <span class="badge text-bg-info text-dark border"><i class="bi bi-box-seam me-1"></i>' + item.batch + '</span>' : ''}
                        &bull; <span class="badge text-bg-light border">Stock: ${item.stock}</span>
                    </div>
                    <input type="hidden" name="items[${index}][inventory_item_id]" value="${item.id}">
                </td>
                <td class="text-center">
                    <div class="input-group input-group-sm flex-nowrap cart-qty-box mx-auto">
                        <button type="button" class="btn btn-outline-secondary px-2 btn-qty-minus" data-index="${index}">-</button>
                        <input type="number" step="any" min="0.01" max="${item.stock}" name="items[${index}][quantity]"
                               class="form-control text-center input-qty" data-index="${index}" value="${item.quantity}">
                        <button type="button" class="btn btn-outline-secondary px-2 btn-qty-plus" data-index="${index}">+</button>
                    </div>
                </td>
                <td class="text-end text-nowrap fw-semibold text-secondary">
                    Rs. ${Number(item.price).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}
                    <input type="hidden" name="items[${index}][unit_price]" value="${item.price.toFixed(2)}">
                </td>
                <td class="text-end">
                    <div class="input-group input-group-sm flex-nowrap cart-discount-box ms-auto">
                        <span class="input-group-text px-2 py-0 text-muted small bg-light">Rs.</span>
                        <input type="number" step="any" min="0" name="items[${index}][discount]"
                               class="form-control text-end input-item-discount text-danger" data-index="${index}" value="${itemDisc > 0 ? itemDisc : ''}" placeholder="0" {{ auth()->user()->hasPermission('pos.discount_item') ? '' : 'readonly title="Requires item discount permission"' }}>
                    </div>
                </td>
                <td class="text-end fw-bold text-dark fs-6 text-nowrap">
                    Rs. <span class="line-total">${Number(lineTotal).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-link text-danger p-0 btn-remove-item" data-index="${index}" title="Remove item">
                        <i class="bi bi-x-circle fs-5"></i>
                    </button>
                </td>
            `;

            tbody.appendChild(tr);
        });

        attachRowEvents();
        updateTotals();
    }

    function attachRowEvents() {
        document.querySelectorAll('.btn-qty-plus').forEach(btn => {
            btn.addEventListener('click', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                if (cart[idx].quantity + 1 > cart[idx].stock) {
                    alert(`Maximum stock limit reached (${cart[idx].stock} units).`);
                    return;
                }
                cart[idx].quantity += 1;
                renderCart();
            });
        });

        document.querySelectorAll('.btn-qty-minus').forEach(btn => {
            btn.addEventListener('click', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                if (cart[idx].quantity > 1) {
                    cart[idx].quantity -= 1;
                    renderCart();
                } else {
                    cart.splice(idx, 1);
                    renderCart();
                }
            });
        });

        document.querySelectorAll('.input-qty').forEach(input => {
            input.addEventListener('change', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                let val = parseFloat(this.value) || 1;
                if (val <= 0) val = 1;
                if (val > cart[idx].stock) {
                    alert(`Only ${cart[idx].stock} units available.`);
                    val = cart[idx].stock;
                }
                cart[idx].quantity = val;
                renderCart();
            });
        });

        document.querySelectorAll('.input-price').forEach(input => {
            input.addEventListener('change', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                let val = parseFloat(this.value) || 0;
                if (val < 0) val = 0;
                cart[idx].price = val;
                renderCart();
            });
        });

        document.querySelectorAll('.input-item-discount').forEach(input => {
            input.addEventListener('input', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                let val = parseFloat(this.value) || 0;
                if (val < 0) val = 0;
                cart[idx].discount = val;
                const gross = cart[idx].quantity * cart[idx].price;
                const net = Math.max(0, gross - val);
                const row = this.closest('tr');
                if (row) {
                    const lineTotalSpan = row.querySelector('.line-total');
                    if (lineTotalSpan) {
                        lineTotalSpan.textContent = Number(net.toFixed(2)).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    }
                }
                updateTotals();
            });
        });

        document.querySelectorAll('.btn-remove-item').forEach(btn => {
            btn.addEventListener('click', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                cart.splice(idx, 1);
                renderCart();
            });
        });
    }

    function updateTotals() {
        let grossSubtotal = 0;
        let itemsDiscountTotal = 0;
        let totalItems = 0;

        cart.forEach(item => {
            const gross = (item.quantity * item.price);
            const disc = Math.max(0, parseFloat(item.discount) || 0);
            grossSubtotal += gross;
            itemsDiscountTotal += disc;
            totalItems += item.quantity;
        });

        const billDiscount = Math.max(0, parseFloat(inputDiscount.value) || 0);
        const taxableSubtotal = Math.max(0, grossSubtotal - itemsDiscountTotal - billDiscount);
        const taxMode = inputTaxMode ? inputTaxMode.value : 'amount';

        let taxAmount = 0;
        if (taxMode === 'percent' && inputTaxPercent) {
            const taxPct = Math.max(0, Math.min(100, parseFloat(inputTaxPercent.value) || 0));
            taxAmount = Number(((taxableSubtotal * taxPct) / 100).toFixed(2));
            if (inputTaxAmount) {
                inputTaxAmount.value = taxAmount > 0 ? taxAmount.toFixed(2) : '0';
            }
        } else {
            taxAmount = Math.max(0, parseFloat(inputTaxAmount ? inputTaxAmount.value : 0) || 0);
            if (inputTaxPercent && document.activeElement !== inputTaxPercent) {
                inputTaxPercent.value = (taxableSubtotal > 0 && taxAmount > 0)
                    ? ((taxAmount / taxableSubtotal) * 100).toFixed(2)
                    : '0';
            }
        }

        const netTotal = Math.max(0, taxableSubtotal + taxAmount);

        summaryTotalItems.textContent = totalItems.toFixed(totalItems % 1 === 0 ? 0 : 2);
        summarySubtotal.textContent = 'Rs. ' + grossSubtotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const summaryItemsDisc = document.getElementById('summary_items_discount');
        if (summaryItemsDisc) {
            summaryItemsDisc.textContent = '- Rs. ' + itemsDiscountTotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }
        summaryNetTotal.textContent = 'Rs. ' + netTotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});

        const isCredit = getSelectedPaymentMethod() === 'credit';
        const rawPaid = inputPaidAmount.value.trim();
        const paid = rawPaid === '' ? (isCredit ? 0 : netTotal) : Math.max(0, parseFloat(rawPaid) || 0);
        const change = Math.max(0, paid - netTotal);
        const due = Math.max(0, netTotal - paid);

        if (isCredit) {
            if (due > 0) {
                if (labelChangeDue) labelChangeDue.textContent = 'Balance Due (Credit):';
                displayChange.className = 'form-control form-control-sm text-end fw-bold bg-warning-subtle text-danger';
                displayChange.textContent = 'Rs. ' + due.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            } else {
                if (labelChangeDue) labelChangeDue.textContent = 'Change Return:';
                displayChange.className = 'form-control form-control-sm text-end fw-bold bg-light text-success';
                displayChange.textContent = 'Rs. ' + change.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            }
        } else {
            if (labelChangeDue) labelChangeDue.textContent = due > 0 ? 'Short / Due:' : 'Change Return:';
            if (rawPaid !== '' && paid < netTotal) {
                displayChange.className = 'form-control form-control-sm text-end fw-bold bg-light text-danger';
                displayChange.textContent = 'Due: Rs. ' + due.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            } else if (rawPaid !== '' && change > 0) {
                displayChange.className = 'form-control form-control-sm text-end fw-bold bg-light text-success';
                displayChange.textContent = 'Rs. ' + change.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            } else {
                displayChange.textContent = 'Rs. 0.00';
                displayChange.className = 'form-control form-control-sm text-end fw-bold bg-light text-muted';
            }
        }
    }

    inputDiscount.addEventListener('input', updateTotals);
    if (inputTaxPercent) {
        inputTaxPercent.addEventListener('input', function() {
            if (inputTaxMode) inputTaxMode.value = 'percent';
            updateTotals();
        });
    }
    if (inputTaxAmount) {
        inputTaxAmount.addEventListener('input', function() {
            if (inputTaxMode) inputTaxMode.value = 'amount';
            updateTotals();
        });
    }
    inputPaidAmount.addEventListener('input', updateTotals);

    paymentMethodRadios.forEach(radio => {
        radio.addEventListener('change', function() {
            syncCustomerRequirement();
            updateTotals();
        });
    });

    if (selectCustomerId) {
        selectCustomerId.addEventListener('change', updateCustomerInfoDisplay);
        if (selectCustomerId.tomselect) {
            selectCustomerId.tomselect.on('change', updateCustomerInfoDisplay);
        }
    }

    syncCustomerRequirement();
    updateCustomerInfoDisplay();

    btnClearCart.addEventListener('click', function() {
        if (confirm('Are you sure you want to clear all items from the sale basket?')) {
            cart = [];
            renderCart();
        }
    });

    // =========================================================================
    // POS CUSTOMER RETURN FLOW
    // =========================================================================
    const posSaleForm = document.getElementById('pos_form');
    const posReturnForm = document.getElementById('pos_return_form');
    const btnToggleReturnMode = document.getElementById('btn_toggle_return_mode');
    const btnBackToSaleMode = document.getElementById('btn_back_to_sale_mode');
    const returnSaleSelect = document.getElementById('return_sale_select');
    const returnProductPicker = document.getElementById('return_product_picker');
    const btnAddToReturn = document.getElementById('btn_add_to_return');
    const returnTbody = document.getElementById('return_items_tbody');
    const returnEmptyRow = document.getElementById('return_empty_row');
    const returnCountBadge = document.getElementById('return_count_badge');
    const btnClearReturn = document.getElementById('btn_clear_return');
    const returnSummaryUnits = document.getElementById('return_summary_units');
    const returnSummaryTotal = document.getElementById('return_summary_total');
    const btnSubmitReturn = document.getElementById('btn_submit_return');
    const returnCustomerId = document.getElementById('return_customer_id');
    const returnCustomerName = document.getElementById('return_customer_name');
    const returnCustomerPhone = document.getElementById('return_customer_phone');
    const returnCustomerBalanceHint = document.getElementById('return_customer_balance_hint');
    const returnCustomerReqBadge = document.getElementById('return_customer_req_badge');
    const refundMethodRadios = document.querySelectorAll('input[name="refund_method"]');

    let returnCart = [];

    function setPosMode(mode) {
        const isReturn = mode === 'return';
        if (posSaleForm) posSaleForm.style.display = isReturn ? 'none' : 'block';
        if (posReturnForm) posReturnForm.style.display = isReturn ? 'block' : 'none';
        if (btnToggleReturnMode) {
            btnToggleReturnMode.className = isReturn
                ? 'btn btn-outline-primary btn-sm fw-semibold'
                : 'btn btn-danger btn-sm fw-semibold';
            btnToggleReturnMode.innerHTML = isReturn
                ? '<i class="bi bi-cart3 me-1"></i>Sale Mode'
                : '<i class="bi bi-arrow-return-left me-1"></i>Return';
        }
    }

    if (btnToggleReturnMode) {
        btnToggleReturnMode.addEventListener('click', function() {
            const isCurrentlyReturn = posReturnForm && posReturnForm.style.display !== 'none';
            setPosMode(isCurrentlyReturn ? 'sale' : 'return');
        });
    }
    if (btnBackToSaleMode) {
        btnBackToSaleMode.addEventListener('click', () => setPosMode('sale'));
    }

    @if(old('_return_mode') == '1' || request()->query('mode') === 'return')
        setPosMode('return');
    @endif

    function getSelectedRefundMethod() {
        const checked = document.querySelector('input[name="refund_method"]:checked');
        return checked ? checked.value : 'cash';
    }

    function syncReturnCustomerUI() {
        const isCreditAdj = getSelectedRefundMethod() === 'credit_adjustment';
        if (returnCustomerReqBadge) {
            returnCustomerReqBadge.style.display = isCreditAdj ? 'inline-block' : 'none';
        }
        if (returnCustomerId) {
            returnCustomerId.required = isCreditAdj;
        }
        if (returnCustomerId && returnCustomerBalanceHint) {
            const opt = returnCustomerId.options[returnCustomerId.selectedIndex];
            if (opt && opt.value) {
                const bal = parseFloat(opt.getAttribute('data-balance')) || 0;
                returnCustomerBalanceHint.innerHTML = `<strong>Customer Due Balance:</strong> Rs. ${bal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
                returnCustomerBalanceHint.style.display = 'block';
                if (returnCustomerName && !returnCustomerName.value) {
                    returnCustomerName.value = opt.getAttribute('data-name') || '';
                }
                if (returnCustomerPhone && !returnCustomerPhone.value) {
                    returnCustomerPhone.value = opt.getAttribute('data-phone') || '';
                }
            } else {
                returnCustomerBalanceHint.style.display = 'none';
            }
        }
    }

    refundMethodRadios.forEach(r => r.addEventListener('change', syncReturnCustomerUI));
    if (returnCustomerId) {
        returnCustomerId.addEventListener('change', function() {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.value) {
                if (returnCustomerName) returnCustomerName.value = opt.getAttribute('data-name') || '';
                if (returnCustomerPhone) returnCustomerPhone.value = opt.getAttribute('data-phone') || '';
            }
            syncReturnCustomerUI();
        });
        if (returnCustomerId.tomselect) {
            returnCustomerId.tomselect.on('change', function() {
                const opt = returnCustomerId.options[returnCustomerId.selectedIndex];
                if (opt && opt.value) {
                    if (returnCustomerName) returnCustomerName.value = opt.getAttribute('data-name') || '';
                    if (returnCustomerPhone) returnCustomerPhone.value = opt.getAttribute('data-phone') || '';
                }
                syncReturnCustomerUI();
            });
        }
    }
    syncReturnCustomerUI();

    function addSelectedReturnProduct() {
        if (!returnProductPicker) return;
        const opt = returnProductPicker.options[returnProductPicker.selectedIndex];
        if (!opt || !opt.value) return;

        const id = parseInt(opt.getAttribute('data-id'));
        const name = opt.getAttribute('data-name');
        const sku = opt.getAttribute('data-sku');
        const price = parseFloat(opt.getAttribute('data-price')) || 0;
        const brand = opt.getAttribute('data-brand') || '';

        const existing = returnCart.find(i => i.id === id);
        if (existing) {
            if (existing.maxQty !== null && existing.quantity + 1 > existing.maxQty) {
                alert(`Cannot return more than ${existing.maxQty} units from this invoice.`);
                return;
            }
            existing.quantity += 1;
        } else {
            returnCart.push({
                id: id,
                name: name,
                sku: sku,
                brand: brand,
                price: price,
                quantity: 1,
                maxQty: null
            });
        }

        if (returnProductPicker.tomselect) {
            returnProductPicker.tomselect.clear();
        } else {
            returnProductPicker.value = '';
        }

        renderReturnCart();
    }

    if (btnAddToReturn) {
        btnAddToReturn.addEventListener('click', addSelectedReturnProduct);
    }
    if (returnProductPicker && returnProductPicker.tomselect) {
        returnProductPicker.tomselect.on('change', function(val) {
            if (val) addSelectedReturnProduct();
        });
    }

    function loadInvoiceForReturn(saleId) {
        if (!saleId) return;
        fetch(`{{ url('/sales-returns/invoice-items') }}/${saleId}`, {
            headers: { 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(data => {
            if (data.customer_id && returnCustomerId) {
                if (returnCustomerId.tomselect) {
                    returnCustomerId.tomselect.setValue(String(data.customer_id));
                } else {
                    returnCustomerId.value = String(data.customer_id);
                }
            }
            if (returnCustomerName) returnCustomerName.value = data.customer_name || '';
            if (returnCustomerPhone) returnCustomerPhone.value = data.customer_phone || '';
            syncReturnCustomerUI();

            if (Array.isArray(data.items) && data.items.length > 0) {
                returnCart = data.items.map(item => ({
                    id: item.inventory_item_id,
                    name: item.name,
                    sku: item.sku,
                    brand: item.brand || '',
                    price: parseFloat(item.unit_price) || 0,
                    quantity: parseFloat(item.remaining_quantity) || 1,
                    maxQty: parseFloat(item.remaining_quantity) || null
                }));
            } else {
                returnCart = [];
                alert('All items on this invoice have already been returned.');
            }
            renderReturnCart();
        })
        .catch(() => {
            alert('Unable to load invoice items. You can still select products manually.');
        });
    }

    if (returnSaleSelect) {
        returnSaleSelect.addEventListener('change', function() {
            if (this.value) loadInvoiceForReturn(this.value);
        });
        if (returnSaleSelect.tomselect) {
            returnSaleSelect.tomselect.on('change', function(val) {
                if (val) loadInvoiceForReturn(val);
            });
        }
    }

    function updateReturnTotals() {
        let totalUnits = 0;
        let totalRefund = 0;
        returnCart.forEach(item => {
            totalUnits += item.quantity;
            totalRefund += (item.quantity * item.price);
        });
        if (returnSummaryUnits) returnSummaryUnits.textContent = totalUnits.toFixed(totalUnits % 1 === 0 ? 0 : 2);
        if (returnSummaryTotal) returnSummaryTotal.textContent = 'Rs. ' + totalRefund.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function renderReturnCart() {
        if (!returnTbody) return;
        returnTbody.innerHTML = '';

        if (returnCart.length === 0) {
            returnTbody.appendChild(returnEmptyRow);
            if (returnCountBadge) returnCountBadge.textContent = '0';
            if (btnClearReturn) btnClearReturn.style.display = 'none';
            if (btnSubmitReturn) btnSubmitReturn.disabled = true;
            updateReturnTotals();
            return;
        }

        if (btnClearReturn) btnClearReturn.style.display = 'inline-block';
        if (btnSubmitReturn) btnSubmitReturn.disabled = false;
        if (returnCountBadge) returnCountBadge.textContent = returnCart.length;

        returnCart.forEach((item, index) => {
            const tr = document.createElement('tr');
            const lineTotal = (item.quantity * item.price).toFixed(2);
            const maxAttr = item.maxQty !== null ? `max="${item.maxQty}"` : '';

            tr.innerHTML = `
                <td class="text-secondary small text-center">${index + 1}</td>
                <td>
                    <div class="fw-semibold text-dark">${item.name}</div>
                    <div class="small text-secondary">
                        <code>${item.sku}</code>
                        ${item.brand ? '&bull; ' + item.brand : ''}
                        ${item.maxQty !== null ? '&bull; <span class="badge text-bg-warning text-dark">Max Returnable: ' + item.maxQty + '</span>' : ''}
                    </div>
                    <input type="hidden" name="items[${index}][inventory_item_id]" value="${item.id}">
                </td>
                <td class="text-center">
                    <div class="input-group input-group-sm flex-nowrap cart-qty-box mx-auto">
                        <button type="button" class="btn btn-outline-secondary px-2 btn-ret-qty-minus" data-index="${index}">-</button>
                        <input type="number" step="any" min="0.01" ${maxAttr} name="items[${index}][quantity]"
                               class="form-control text-center input-ret-qty" data-index="${index}" value="${item.quantity}">
                        <button type="button" class="btn btn-outline-secondary px-2 btn-ret-qty-plus" data-index="${index}">+</button>
                    </div>
                </td>
                <td class="text-end">
                    <div class="input-group input-group-sm flex-nowrap cart-price-box ms-auto">
                        <span class="input-group-text px-2 py-0 text-muted small bg-light">Rs.</span>
                        <input type="number" step="any" min="0" name="items[${index}][unit_price]"
                               class="form-control text-end input-ret-price" data-index="${index}" value="${item.price.toFixed(2)}">
                    </div>
                </td>
                <td class="text-end fw-bold text-danger fs-6 text-nowrap">
                    Rs. <span class="ret-line-total">${Number(lineTotal).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-link text-danger p-0 btn-remove-ret-item" data-index="${index}" title="Remove">
                        <i class="bi bi-x-circle fs-5"></i>
                    </button>
                </td>
            `;
            returnTbody.appendChild(tr);
        });

        attachReturnRowEvents();
        updateReturnTotals();
    }

    function attachReturnRowEvents() {
        document.querySelectorAll('.btn-ret-qty-plus').forEach(btn => {
            btn.addEventListener('click', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                if (returnCart[idx].maxQty !== null && returnCart[idx].quantity + 1 > returnCart[idx].maxQty) {
                    alert(`Maximum returnable quantity is ${returnCart[idx].maxQty}.`);
                    return;
                }
                returnCart[idx].quantity += 1;
                renderReturnCart();
            });
        });

        document.querySelectorAll('.btn-ret-qty-minus').forEach(btn => {
            btn.addEventListener('click', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                if (returnCart[idx].quantity > 1) {
                    returnCart[idx].quantity -= 1;
                } else {
                    returnCart.splice(idx, 1);
                }
                renderReturnCart();
            });
        });

        document.querySelectorAll('.input-ret-qty').forEach(input => {
            input.addEventListener('change', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                let val = parseFloat(this.value) || 1;
                if (val <= 0) val = 1;
                if (returnCart[idx].maxQty !== null && val > returnCart[idx].maxQty) {
                    alert(`Maximum returnable quantity is ${returnCart[idx].maxQty}.`);
                    val = returnCart[idx].maxQty;
                }
                returnCart[idx].quantity = val;
                renderReturnCart();
            });
        });

        document.querySelectorAll('.input-ret-price').forEach(input => {
            input.addEventListener('input', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                let val = Math.max(0, parseFloat(this.value) || 0);
                returnCart[idx].price = val;
                const row = this.closest('tr');
                if (row) {
                    const span = row.querySelector('.ret-line-total');
                    if (span) {
                        span.textContent = Number((returnCart[idx].quantity * val).toFixed(2)).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    }
                }
                updateReturnTotals();
            });
        });

        document.querySelectorAll('.btn-remove-ret-item').forEach(btn => {
            btn.addEventListener('click', function() {
                const idx = parseInt(this.getAttribute('data-index'));
                returnCart.splice(idx, 1);
                renderReturnCart();
            });
        });
    }

    if (btnClearReturn) {
        btnClearReturn.addEventListener('click', function() {
            if (confirm('Clear all items from the return basket?')) {
                returnCart = [];
                renderReturnCart();
            }
        });
    }
});
</script>
@endpush
