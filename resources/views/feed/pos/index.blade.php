@extends('layouts.app')
@section('title', 'Feeds & Pet Counter POS')

@section('content')
<div class="container-fluid px-0">
    {{-- TOP BAR --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3 bg-white p-3 rounded-3 shadow-sm border">
        <div class="d-flex align-items-center gap-3">
            <span class="rounded-3 bg-success text-white p-2.5 fs-4 d-flex align-items-center justify-content-center shadow-sm" style="width: 46px; height: 46px;">
                <i class="bi bi-basket2"></i>
            </span>
            <div>
                <h1 class="h5 fw-bold mb-0 text-dark">Feeds &amp; Pet Counter POS</h1>
                <small class="text-muted">
                    <span class="fw-semibold text-success">{{ $shop->name }}</span> • Cashier: {{ auth()->user()->name }}
                </small>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('feed.decanting.index') }}" class="btn btn-sm btn-outline-success fw-semibold">
                <i class="bi bi-box-arrow-down me-1"></i> Open a Bag (Decant)
            </a>
            <a href="{{ route('feed.hub') }}" class="btn btn-sm btn-outline-secondary fw-semibold">
                <i class="bi bi-grid me-1"></i> Feeds Hub
            </a>
            <button type="button" class="btn btn-sm btn-light border" onclick="location.reload();" title="Refresh Products">
                <i class="bi bi-arrow-clockwise"></i>
            </button>
        </div>
    </div>

    {{-- MAIN DUAL PANE WORKSPACE --}}
    <div class="row g-3">
        {{-- LEFT PANE: PRODUCT SELECTION & SEARCH --}}
        <div class="col-lg-7 col-xl-8">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                <div class="card-body p-3">
                    {{-- Search & Tabs --}}
                    <div class="row g-2 mb-3">
                        <div class="col-md-7">
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" id="posSearchInput" class="form-control border-start-0 ps-0" placeholder="Search loose feed (Bajra, Wanda), sacks, cages, or scan barcode..." autofocus>
                                <button type="button" class="btn btn-outline-secondary border" id="clearSearchBtn" style="display: none;">&times;</button>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="btn-group w-100" role="group">
                                <button type="button" class="btn btn-sm btn-outline-primary active filter-tab-btn" data-filter="all">All</button>
                                <button type="button" class="btn btn-sm btn-outline-success filter-tab-btn" data-filter="loose">🌾 Loose Feeds</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary filter-tab-btn" data-filter="packaged">📦 Packaged</button>
                            </div>
                        </div>
                    </div>

                    {{-- Products Container --}}
                    <div class="pos-products-grid" style="max-height: calc(100vh - 280px); overflow-y: auto; padding-right: 4px;">
                        {{-- LOOSE FEEDS SECTION --}}
                        <div id="looseFeedsSection">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1.5 fw-semibold">
                                    <i class="bi bi-basket2 me-1"></i> Loose Feeds (Sold by KG / Rs. Bi-Directional Calculator)
                                </span>
                                <small class="text-muted">{{ $looseProducts->count() }} items available</small>
                            </div>

                            <div class="row g-2 mb-3" id="looseProductsRow">
                                @forelse($looseProducts as $prod)
                                    @php
                                        $stock = (float) $prod->quantity;
                                        $price = (float) $prod->selling_price;
                                    @endphp
                                    <div class="col-sm-6 col-md-4 col-xl-3 product-card-col" data-name="{{ strtolower($prod->item_name) }}" data-sku="{{ strtolower($prod->sku) }}" data-type="loose">
                                        <div class="card h-100 border product-card shadow-sm hover-elevate cursor-pointer border-success-subtle"
                                             onclick="openReverseCalc({{ json_encode([
                                                 'id' => $prod->id,
                                                 'name' => $prod->item_name,
                                                 'sku' => $prod->sku,
                                                 'price' => $price,
                                                 'stock' => $stock,
                                                 'unit' => $prod->unit ?: 'KG',
                                                 'is_loose' => true
                                             ]) }})">
                                            <div class="card-body p-2.5 d-flex flex-column justify-content-between">
                                                <div>
                                                    <div class="d-flex justify-content-between align-items-start gap-1 mb-1">
                                                        <span class="badge bg-success text-white" style="font-size: 10px;">🌾 LOOSE</span>
                                                        <span class="badge {{ $stock > 0 ? 'bg-light text-dark border' : 'bg-danger text-white' }}" style="font-size: 10px;">
                                                            {{ number_format($stock, 3) }} KG
                                                        </span>
                                                    </div>
                                                    <div class="fw-bold text-dark text-truncate" title="{{ $prod->item_name }}">{{ $prod->item_name }}</div>
                                                    @if($prod->brand)
                                                        <small class="text-muted d-block text-truncate" style="font-size: 11px;">{{ $prod->brand->name }}</small>
                                                    @endif
                                                </div>
                                                <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <span class="fw-bold text-success font-monospace" style="font-size: 13.5px;">Rs. {{ number_format($price, 2) }}</span>
                                                        <small class="text-muted" style="font-size: 10px;">/KG</small>
                                                    </div>
                                                    <span class="btn btn-sm btn-outline-success p-1 py-0" style="font-size: 11px;" title="Sell by KG or Rupees">
                                                        <i class="bi bi-calculator"></i>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="col-12 py-3 text-center text-muted">
                                        No loose feed products available. Click <a href="{{ route('feed.decanting.index') }}">Open a Bag (Decant)</a> to pour bulk sacks into loose stock.
                                    </div>
                                @endforelse
                            </div>
                        </div>

                        {{-- PACKAGED SACKS & ACCESSORIES SECTION --}}
                        <div id="packagedSection">
                            <div class="d-flex align-items-center justify-content-between mb-2 mt-2">
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1.5 fw-semibold">
                                    <i class="bi bi-box-seam me-1"></i> Packaged Sacks, Treats &amp; Accessories
                                </span>
                                <small class="text-muted">{{ $packagedProducts->count() }} items available</small>
                            </div>

                            <div class="row g-2" id="packagedProductsRow">
                                @forelse($packagedProducts as $prod)
                                    @php
                                        $stock = (float) $prod->quantity;
                                        $price = (float) $prod->selling_price;
                                        $unit = $prod->unit ?: 'PCS';
                                    @endphp
                                    <div class="col-sm-6 col-md-4 col-xl-3 product-card-col" data-name="{{ strtolower($prod->item_name) }}" data-sku="{{ strtolower($prod->sku) }}" data-type="packaged">
                                        <div class="card h-100 border product-card shadow-sm hover-elevate cursor-pointer border-light"
                                             onclick="addPackagedItem({{ json_encode([
                                                 'id' => $prod->id,
                                                 'name' => $prod->item_name,
                                                 'sku' => $prod->sku,
                                                 'price' => $price,
                                                 'stock' => $stock,
                                                 'unit' => $unit,
                                                 'is_loose' => false
                                             ]) }})">
                                            <div class="card-body p-2.5 d-flex flex-column justify-content-between">
                                                <div>
                                                    <div class="d-flex justify-content-between align-items-start gap-1 mb-1">
                                                        <span class="badge bg-secondary-subtle text-secondary" style="font-size: 10px;">{{ $unit }}</span>
                                                        <span class="badge {{ $stock > 0 ? 'bg-light text-dark border' : 'bg-danger text-white' }}" style="font-size: 10px;">
                                                            {{ number_format($stock, 1) }} left
                                                        </span>
                                                    </div>
                                                    <div class="fw-bold text-dark text-truncate" title="{{ $prod->item_name }}">{{ $prod->item_name }}</div>
                                                    @if($prod->category)
                                                        <small class="text-muted d-block text-truncate" style="font-size: 11px;">{{ $prod->category->name }}</small>
                                                    @endif
                                                </div>
                                                <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center">
                                                    <span class="fw-bold text-dark font-monospace" style="font-size: 13.5px;">Rs. {{ number_format($price, 2) }}</span>
                                                    <button type="button" class="btn btn-sm btn-primary p-1 py-0" style="font-size: 11px;">
                                                        <i class="bi bi-plus-lg"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="col-12 py-3 text-center text-muted">
                                        No packaged products found.
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- RIGHT PANE: ACTIVE CART & CHECKOUT --}}
        <div class="col-lg-5 col-xl-4">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                <div class="card-header bg-white border-bottom py-2.5 d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark"><i class="bi bi-cart3 text-success me-1.5"></i>Current Bill Basket</span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace" id="cartCountBadge">0 Items</span>
                </div>
                <div class="card-body p-3 d-flex flex-column justify-content-between" style="min-height: calc(100vh - 280px);">
                    {{-- Customer Info --}}
                    <div>
                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label small mb-1 fw-semibold">Customer Name</label>
                                <input type="text" id="customerName" class="form-control form-control-sm" placeholder="Walk-in Customer" value="Walk-in Customer">
                            </div>
                            <div class="col-5">
                                <label class="form-label small mb-1 fw-semibold">Phone (Optional)</label>
                                <input type="text" id="customerPhone" class="form-control form-control-sm" placeholder="0300-xxxxxxx">
                            </div>
                        </div>

                        {{-- Cart Table --}}
                        <div class="table-responsive border rounded-3 mb-3" style="max-height: 250px; overflow-y: auto;">
                            <table class="table table-sm align-middle mb-0" id="cartTable">
                                <thead class="table-light text-secondary small">
                                    <tr>
                                        <th style="width: 44%;">Item</th>
                                        <th class="text-end" style="width: 26%;">Qty/Wt</th>
                                        <th class="text-end" style="width: 22%;">Total</th>
                                        <th style="width: 8%;"></th>
                                    </tr>
                                </thead>
                                <tbody id="cartTableBody">
                                    <tr id="emptyCartRow">
                                        <td colspan="4" class="text-center text-muted py-4 small">
                                            <i class="bi bi-basket3 d-block fs-3 mb-1 text-secondary opacity-50"></i>
                                            Bill basket is empty.<br>Tap any loose feed or packaged item on the left.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Billing Calculations & Tender --}}
                    <div class="border-top pt-2.5">
                        <div class="d-flex justify-content-between mb-1 small">
                            <span class="text-muted">Gross Subtotal:</span>
                            <span class="font-monospace fw-semibold" id="cartSubtotal">Rs. 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2 small">
                            <span class="text-muted">Bill Discount (Rs.):</span>
                            <input type="number" step="1" min="0" id="cartDiscount" class="form-control form-control-sm text-end font-monospace" style="width: 90px; height: 26px;" value="0">
                        </div>

                        {{-- Net Payable Highlight --}}
                        <div class="p-2.5 rounded-3 bg-success-subtle border border-success-subtle mb-3 d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-success fw-bold text-uppercase d-block" style="font-size: 11px;">Net Total Payable</small>
                                <div class="h4 fw-bold text-success mb-0 font-monospace" id="cartNetTotal">Rs. 0.00</div>
                            </div>
                            <span class="badge bg-success text-white px-2.5 py-1.5"><i class="bi bi-cash-stack me-1"></i>PKR</span>
                        </div>

                        {{-- Payment Method Selection --}}
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Payment Mode</label>
                            <div class="btn-group w-100" role="group">
                                <input type="radio" class="btn-check" name="payment_method" id="payCash" value="cash" checked autocomplete="off">
                                <label class="btn btn-sm btn-outline-success" for="payCash">💵 Cash</label>

                                <input type="radio" class="btn-check" name="payment_method" id="payCard" value="card" autocomplete="off">
                                <label class="btn btn-sm btn-outline-primary" for="payCard">💳 Card</label>

                                <input type="radio" class="btn-check" name="payment_method" id="payBank" value="bank_transfer" autocomplete="off">
                                <label class="btn btn-sm btn-outline-secondary" for="payBank">🏦 Bank</label>

                                <input type="radio" class="btn-check" name="payment_method" id="payCredit" value="credit" autocomplete="off">
                                <label class="btn btn-sm btn-outline-warning" for="payCredit">📒 Khata</label>
                            </div>
                        </div>

                        {{-- Cash Tendered & Change --}}
                        <div class="row g-2 mb-3" id="cashTenderRow">
                            <div class="col-6">
                                <label class="form-label small mb-1 fw-semibold">Cash Tendered (Rs.)</label>
                                <input type="number" step="1" id="cashTenderedInput" class="form-control form-control-sm font-monospace" placeholder="0.00">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1 fw-semibold">Change Return</label>
                                <div class="form-control form-control-sm bg-light font-monospace fw-bold text-end text-primary" id="changeReturnText">Rs. 0.00</div>
                            </div>
                        </div>

                        {{-- Action Buttons --}}
                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-success fw-bold py-2.5 shadow-sm" id="checkoutBtn" disabled>
                                <i class="bi bi-printer me-1.5"></i> COMPLETE SALE &amp; PRINT BILL
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="clearCartBtn" style="display: none;">
                                <i class="bi bi-trash me-1"></i> Clear Basket
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- MODAL: BI-DIRECTIONAL (REVERSE) LOOSE FEED CALCULATOR --}}
<div class="modal fade" id="reverseCalcModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-success text-white py-3">
                <div>
                    <h5 class="modal-title h6 text-white mb-0" id="calcItemName">Product Name</h5>
                    <small class="text-white opacity-75" id="calcItemMeta">Rate: Rs. 0.00 / KG • Stock: 0.000 KG</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                {{-- RATE BANNER --}}
                <div class="alert alert-success bg-success-subtle border-0 py-2.5 px-3 mb-3 d-flex justify-content-between align-items-center rounded-3">
                    <span class="small fw-semibold text-success"><i class="bi bi-tag-fill me-1"></i>Official Rate:</span>
                    <strong class="font-monospace text-success fs-6" id="calcRateDisplay">Rs. 200.00 / KG</strong>
                </div>

                {{-- TWO LINKED INPUT BOXES --}}
                <div class="row g-3 align-items-center mb-3">
                    {{-- Option 1: Weight in KG --}}
                    <div class="col-5">
                        <label class="form-label small fw-bold text-dark mb-1">Option 1: By Weight</label>
                        <div class="input-group">
                            <input type="number" step="0.001" min="0.001" id="inputWeightKg" class="form-control form-control-lg font-monospace fw-bold text-success border-success" placeholder="0.500">
                            <span class="input-group-text bg-success-subtle text-success fw-bold border-success">KG</span>
                        </div>
                    </div>

                    {{-- Reverse Arrow Icon --}}
                    <div class="col-2 text-center pt-3">
                        <span class="badge bg-light text-muted border p-2 rounded-circle shadow-sm" title="Bi-directional linked conversion">
                            <i class="bi bi-arrow-left-right fs-5 text-success"></i>
                        </span>
                    </div>

                    {{-- Option 2: Cash Amount in Rupees --}}
                    <div class="col-5">
                        <label class="form-label small fw-bold text-dark mb-1">Option 2: By Cash (Rs.)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-primary-subtle text-primary fw-bold border-primary">Rs.</span>
                            <input type="number" step="1" min="1" id="inputCashRs" class="form-control form-control-lg font-monospace fw-bold text-primary border-primary" placeholder="100">
                        </div>
                    </div>
                </div>

                {{-- QUICK BUTTONS: WEIGHT --}}
                <div class="mb-3">
                    <label class="form-label text-muted small fw-semibold mb-1.5 d-flex justify-content-between">
                        <span>Quick Weight Buttons:</span>
                        <small class="text-secondary">Tap to auto-fill</small>
                    </label>
                    <div class="d-flex flex-wrap gap-1.5">
                        <button type="button" class="btn btn-sm btn-outline-success font-monospace px-2.5 py-1 quick-weight-btn" data-weight="0.250">250g (¼ KG)</button>
                        <button type="button" class="btn btn-sm btn-outline-success font-monospace px-2.5 py-1 quick-weight-btn" data-weight="0.500">500g (½ KG)</button>
                        <button type="button" class="btn btn-sm btn-outline-success font-monospace px-2.5 py-1 quick-weight-btn" data-weight="1.000">1.0 KG</button>
                        <button type="button" class="btn btn-sm btn-outline-success font-monospace px-2.5 py-1 quick-weight-btn" data-weight="2.000">2.0 KG</button>
                        <button type="button" class="btn btn-sm btn-outline-success font-monospace px-2.5 py-1 quick-weight-btn" data-weight="2.500">2.5 KG</button>
                        <button type="button" class="btn btn-sm btn-outline-success font-monospace px-2.5 py-1 quick-weight-btn" data-weight="5.000">5.0 KG</button>
                    </div>
                </div>

                {{-- QUICK BUTTONS: RUPEES --}}
                <div class="mb-3">
                    <label class="form-label text-muted small fw-semibold mb-1.5 d-flex justify-content-between">
                        <span>Quick Rupees Buttons (Cash Amount):</span>
                        <small class="text-secondary">"100 rupay ka do"</small>
                    </label>
                    <div class="d-flex flex-wrap gap-1.5">
                        <button type="button" class="btn btn-sm btn-outline-primary font-monospace px-2.5 py-1 quick-cash-btn" data-cash="50">Rs. 50</button>
                        <button type="button" class="btn btn-sm btn-outline-primary font-monospace px-2.5 py-1 quick-cash-btn" data-cash="100">Rs. 100</button>
                        <button type="button" class="btn btn-sm btn-outline-primary font-monospace px-2.5 py-1 quick-cash-btn" data-cash="150">Rs. 150</button>
                        <button type="button" class="btn btn-sm btn-outline-primary font-monospace px-2.5 py-1 quick-cash-btn" data-cash="200">Rs. 200</button>
                        <button type="button" class="btn btn-sm btn-outline-primary font-monospace px-2.5 py-1 quick-cash-btn" data-cash="500">Rs. 500</button>
                        <button type="button" class="btn btn-sm btn-outline-primary font-monospace px-2.5 py-1 quick-cash-btn" data-cash="1000">Rs. 1,000</button>
                    </div>
                </div>

                {{-- CALCULATION PREVIEW BOX --}}
                <div class="p-3 rounded-3 bg-light border text-center mb-2">
                    <span class="text-muted small d-block mb-1">Resulting Order Line:</span>
                    <div class="h5 fw-bold mb-0 text-dark">
                        <span class="text-success font-monospace" id="calcPreviewWeight">0.000 KG</span>
                        <span class="text-muted mx-1.5">=</span>
                        <span class="text-primary font-monospace" id="calcPreviewTotal">Rs. 0.00</span>
                    </div>
                    <small class="text-danger mt-1 d-none" id="calcStockWarning">⚠️ Requested weight exceeds available loose stock!</small>
                </div>
            </div>
            <div class="modal-footer bg-light py-2.5 d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success fw-bold px-4 shadow-sm" id="calcAddToBillBtn">
                    <i class="bi bi-cart-plus me-1.5"></i> Add to Bill
                </button>
            </div>
        </div>
    </div>
</div>

{{-- MODAL: SUCCESS SALE & THERMAL PRINT --}}
<div class="modal fade" id="saleSuccessModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg text-center p-4">
            <div class="mb-3">
                <span class="rounded-circle bg-success text-white p-3 fs-2 d-inline-flex align-items-center justify-content-center shadow">
                    <i class="bi bi-check2"></i>
                </span>
            </div>
            <h5 class="fw-bold text-dark mb-1">Sale Completed!</h5>
            <div class="text-muted small mb-2">Invoice #<strong class="text-dark font-monospace" id="successInvoiceNo">PF-1001</strong></div>
            <div class="h4 fw-bold text-success font-monospace mb-3" id="successNetTotal">Rs. 0.00</div>

            <div class="d-grid gap-2">
                <a href="#" id="successPrintBtn" target="_blank" class="btn btn-success fw-semibold">
                    <i class="bi bi-printer me-1"></i> Print Thermal Receipt
                </a>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" id="newSaleBtn">
                    <i class="bi bi-plus-lg me-1"></i> New Counter Sale
                </button>
            </div>
        </div>
    </div>
</div>

<style>
.hover-elevate {
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}
.hover-elevate:hover {
    transform: translateY(-2px);
    box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.08) !important;
}
.cursor-pointer {
    cursor: pointer;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // --- STATE ---
    let cart = [];
    let currentCalcProduct = null;
    const reverseModal = new bootstrap.Modal(document.getElementById('reverseCalcModal'));
    const successModal = new bootstrap.Modal(document.getElementById('saleSuccessModal'));

    // DOM Elements
    const searchInput = document.getElementById('posSearchInput');
    const clearSearchBtn = document.getElementById('clearSearchBtn');
    const filterTabs = document.querySelectorAll('.filter-tab-btn');
    const productCols = document.querySelectorAll('.product-card-col');

    // Cart DOM
    const cartTableBody = document.getElementById('cartTableBody');
    const emptyCartRow = document.getElementById('emptyCartRow');
    const cartCountBadge = document.getElementById('cartCountBadge');
    const cartSubtotalEl = document.getElementById('cartSubtotal');
    const cartDiscountInput = document.getElementById('cartDiscount');
    const cartNetTotalEl = document.getElementById('cartNetTotal');
    const cashTenderedInput = document.getElementById('cashTenderedInput');
    const changeReturnText = document.getElementById('changeReturnText');
    const checkoutBtn = document.getElementById('checkoutBtn');
    const clearCartBtn = document.getElementById('clearCartBtn');

    // Calc Modal DOM
    const calcItemName = document.getElementById('calcItemName');
    const calcItemMeta = document.getElementById('calcItemMeta');
    const calcRateDisplay = document.getElementById('calcRateDisplay');
    const inputWeightKg = document.getElementById('inputWeightKg');
    const inputCashRs = document.getElementById('inputCashRs');
    const calcPreviewWeight = document.getElementById('calcPreviewWeight');
    const calcPreviewTotal = document.getElementById('calcPreviewTotal');
    const calcStockWarning = document.getElementById('calcStockWarning');
    const calcAddToBillBtn = document.getElementById('calcAddToBillBtn');

    // --- SEARCH & FILTER ---
    searchInput.addEventListener('input', function () {
        const query = this.value.trim().toLowerCase();
        clearSearchBtn.style.display = query.length > 0 ? 'block' : 'none';
        applyFilters();
    });

    clearSearchBtn.addEventListener('click', function () {
        searchInput.value = '';
        this.style.display = 'none';
        applyFilters();
        searchInput.focus();
    });

    filterTabs.forEach(btn => {
        btn.addEventListener('click', function () {
            filterTabs.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            applyFilters();
        });
    });

    function applyFilters() {
        const query = searchInput.value.trim().toLowerCase();
        const activeTab = document.querySelector('.filter-tab-btn.active').dataset.filter;

        productCols.forEach(col => {
            const name = col.dataset.name || '';
            const sku = col.dataset.sku || '';
            const type = col.dataset.type || '';

            const matchesQuery = query === '' || name.includes(query) || sku.includes(query);
            const matchesTab = activeTab === 'all' || activeTab === type;

            col.style.display = (matchesQuery && matchesTab) ? '' : 'none';
        });
    }

    // --- REVERSE CALCULATOR LOGIC (BI-DIRECTIONAL) ---
    window.openReverseCalc = function(product) {
        currentCalcProduct = product;
        calcItemName.textContent = product.name;
        calcItemMeta.textContent = 'Rate: Rs. ' + product.price.toFixed(2) + ' / ' + product.unit + ' • Stock: ' + product.stock.toFixed(3) + ' ' + product.unit;
        calcRateDisplay.textContent = 'Rs. ' + product.price.toFixed(2) + ' / ' + product.unit;

        // Default to 0.500 KG (or 500 grams)
        inputWeightKg.value = '0.500';
        updateFromWeight();
        reverseModal.show();

        setTimeout(() => {
            inputCashRs.focus();
            inputCashRs.select();
        }, 400);
    };

    function updateFromWeight() {
        if (!currentCalcProduct) return;
        const rate = currentCalcProduct.price || 0;
        const weight = parseFloat(inputWeightKg.value) || 0;
        const total = weight * rate;

        inputCashRs.value = Math.round(total);
        renderCalcPreview(weight, total);
    }

    function updateFromCash() {
        if (!currentCalcProduct) return;
        const rate = currentCalcProduct.price || 0;
        const cash = parseFloat(inputCashRs.value) || 0;
        const weight = rate > 0 ? (cash / rate) : 0;

        // Display weight down to grams (3 decimal places)
        inputWeightKg.value = weight.toFixed(3);
        renderCalcPreview(weight, cash);
    }

    function renderCalcPreview(weight, total) {
        calcPreviewWeight.textContent = weight.toFixed(3) + ' ' + (currentCalcProduct ? currentCalcProduct.unit : 'KG');
        calcPreviewTotal.textContent = 'Rs. ' + total.toFixed(2);

        if (currentCalcProduct && weight > currentCalcProduct.stock) {
            calcStockWarning.classList.remove('d-none');
            calcStockWarning.textContent = '⚠️ Requested weight (' + weight.toFixed(3) + ' KG) exceeds available open stock (' + currentCalcProduct.stock.toFixed(3) + ' KG)!';
        } else {
            calcStockWarning.classList.add('d-none');
        }
    }

    inputWeightKg.addEventListener('input', updateFromWeight);
    inputCashRs.addEventListener('input', updateFromCash);

    // Quick Weight Buttons
    document.querySelectorAll('.quick-weight-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            inputWeightKg.value = parseFloat(this.dataset.weight).toFixed(3);
            updateFromWeight();
        });
    });

    // Quick Cash Buttons
    document.querySelectorAll('.quick-cash-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            inputCashRs.value = this.dataset.cash;
            updateFromCash();
        });
    });

    // Add To Bill from Reverse Calculator
    calcAddToBillBtn.addEventListener('click', function () {
        if (!currentCalcProduct) return;
        const weight = parseFloat(inputWeightKg.value) || 0;
        const rate = currentCalcProduct.price || 0;
        const lineTotal = parseFloat((weight * rate).toFixed(2));

        if (weight <= 0) {
            alert('Please specify a valid weight or rupees amount.');
            return;
        }

        addItemToCart({
            item_id: currentCalcProduct.id,
            name: currentCalcProduct.name,
            unit: currentCalcProduct.unit || 'KG',
            is_loose: true,
            unit_price: rate,
            quantity: weight,
            discount: 0,
            line_total: lineTotal
        });

        reverseModal.hide();
    });

    // --- PACKAGED ITEMS ADD TO CART ---
    window.addPackagedItem = function(product) {
        const existing = cart.find(i => i.item_id === product.id && !i.is_loose);
        if (existing) {
            existing.quantity += 1;
            existing.line_total = parseFloat((existing.quantity * existing.unit_price).toFixed(2));
        } else {
            cart.push({
                item_id: product.id,
                name: product.name,
                unit: product.unit || 'PCS',
                is_loose: false,
                unit_price: product.price,
                quantity: 1,
                discount: 0,
                line_total: product.price
            });
        }
        renderCart();
    };

    function addItemToCart(item) {
        // If same loose product already in cart, ask or append
        const existing = cart.find(i => i.item_id === item.item_id);
        if (existing && existing.is_loose) {
            existing.quantity = parseFloat((existing.quantity + item.quantity).toFixed(3));
            existing.line_total = parseFloat((existing.quantity * existing.unit_price).toFixed(2));
        } else {
            cart.push(item);
        }
        renderCart();
    }

    // --- CART RENDERING & CALCULATIONS ---
    function renderCart() {
        cartTableBody.innerHTML = '';

        if (cart.length === 0) {
            cartTableBody.appendChild(emptyCartRow);
            cartCountBadge.textContent = '0 Items';
            cartSubtotalEl.textContent = 'Rs. 0.00';
            cartNetTotalEl.textContent = 'Rs. 0.00';
            checkoutBtn.disabled = true;
            clearCartBtn.style.display = 'none';
            changeReturnText.textContent = 'Rs. 0.00';
            return;
        }

        let grossSubtotal = 0;

        cart.forEach((item, index) => {
            grossSubtotal += item.line_total;

            const tr = document.createElement('tr');
            const qtyLabel = item.is_loose ? item.quantity.toFixed(3) + ' ' + item.unit : item.quantity + ' ' + item.unit;

            tr.innerHTML = `
                <td>
                    <strong class="d-block text-dark text-truncate" style="max-width: 140px;" title="${item.name}">${item.name}</strong>
                    <small class="text-muted" style="font-size: 10px;">@ Rs. ${item.unit_price.toFixed(2)}/${item.unit}</small>
                </td>
                <td class="text-end font-monospace">
                    ${item.is_loose ? `<span class="badge bg-success-subtle text-success">${qtyLabel}</span>` : `
                        <div class="input-group input-group-sm justify-content-end" style="width: 75px; margin-left: auto;">
                            <input type="number" step="1" min="1" class="form-control form-control-sm text-center p-0 packaged-qty-input" data-index="${index}" value="${item.quantity}">
                        </div>
                    `}
                </td>
                <td class="text-end font-monospace fw-bold text-dark">
                    Rs. ${item.line_total.toFixed(2)}
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm text-danger p-0 delete-cart-btn" data-index="${index}" title="Remove item">
                        <i class="bi bi-x-circle"></i>
                    </button>
                </td>
            `;
            cartTableBody.appendChild(tr);
        });

        // Packaged item quantity change listener
        document.querySelectorAll('.packaged-qty-input').forEach(input => {
            input.addEventListener('change', function () {
                const idx = parseInt(this.dataset.index);
                const newQty = parseFloat(this.value) || 1;
                cart[idx].quantity = Math.max(1, newQty);
                cart[idx].line_total = parseFloat((cart[idx].quantity * cart[idx].unit_price).toFixed(2));
                renderCart();
            });
        });

        // Delete button listener
        document.querySelectorAll('.delete-cart-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const idx = parseInt(this.dataset.index);
                cart.splice(idx, 1);
                renderCart();
            });
        });

        const discount = parseFloat(cartDiscountInput.value) || 0;
        const netTotal = Math.max(0, grossSubtotal - discount);

        cartCountBadge.textContent = cart.length + ' Items';
        cartSubtotalEl.textContent = 'Rs. ' + grossSubtotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        cartNetTotalEl.textContent = 'Rs. ' + netTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        checkoutBtn.disabled = false;
        clearCartBtn.style.display = 'block';

        updateChangeReturn(netTotal);
    }

    function updateChangeReturn(netTotal) {
        const tendered = parseFloat(cashTenderedInput.value);
        if (!isNaN(tendered) && tendered > 0) {
            const change = Math.max(0, tendered - netTotal);
            changeReturnText.textContent = 'Rs. ' + change.toFixed(2);
        } else {
            changeReturnText.textContent = 'Rs. 0.00';
        }
    }

    cartDiscountInput.addEventListener('input', () => renderCart());
    cashTenderedInput.addEventListener('input', function () {
        const gross = cart.reduce((acc, i) => acc + i.line_total, 0);
        const discount = parseFloat(cartDiscountInput.value) || 0;
        updateChangeReturn(Math.max(0, gross - discount));
    });

    clearCartBtn.addEventListener('click', function () {
        if (confirm('Are you sure you want to clear the entire basket?')) {
            cart = [];
            renderCart();
        }
    });

    // --- CHECKOUT SUBMISSION ---
    checkoutBtn.addEventListener('click', async function () {
        if (cart.length === 0) return;

        const customerName = document.getElementById('customerName').value.trim() || 'Walk-in Customer';
        const customerPhone = document.getElementById('customerPhone').value.trim() || '';
        const paymentMethod = document.querySelector('input[name="payment_method"]:checked').value;
        const discount = parseFloat(cartDiscountInput.value) || 0;
        const gross = cart.reduce((acc, i) => acc + i.line_total, 0);
        const netTotal = Math.max(0, gross - discount);
        const paidAmount = parseFloat(cashTenderedInput.value) || netTotal;

        const payload = {
            customer_name: customerName,
            customer_phone: customerPhone,
            payment_method: paymentMethod,
            discount: discount,
            paid_amount: paidAmount,
            items: cart.map(i => ({
                item_id: i.item_id,
                quantity: i.quantity,
                unit_price: i.unit_price,
                discount: 0,
                line_total: i.line_total
            }))
        };

        checkoutBtn.disabled = true;
        checkoutBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Processing Sale...';

        try {
            const response = await fetch("{{ route('feed.pos.store') }}", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": "{{ csrf_token() }}"
                },
                body: JSON.stringify(payload)
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                const errMsg = data.message || (data.errors ? Object.values(data.errors).flat().join('\n') : 'Error completing sale.');
                alert('Checkout failed: ' + errMsg);
                checkoutBtn.disabled = false;
                checkoutBtn.innerHTML = '<i class="bi bi-printer me-1.5"></i> COMPLETE SALE &amp; PRINT BILL';
                return;
            }

            // Success!
            document.getElementById('successInvoiceNo').textContent = data.invoice_no;
            document.getElementById('successNetTotal').textContent = 'Rs. ' + parseFloat(data.net_total).toFixed(2);
            document.getElementById('successPrintBtn').href = data.receipt_url;

            // Reset cart
            cart = [];
            cashTenderedInput.value = '';
            cartDiscountInput.value = '0';
            renderCart();

            // Auto trigger thermal receipt print in new popup
            window.open(data.receipt_url, '_blank', 'width=450,height=650');

            successModal.show();
        } catch (err) {
            alert('A network or server error occurred: ' + err.message);
        } finally {
            checkoutBtn.disabled = false;
            checkoutBtn.innerHTML = '<i class="bi bi-printer me-1.5"></i> COMPLETE SALE &amp; PRINT BILL';
        }
    });

    document.getElementById('newSaleBtn').addEventListener('click', function () {
        searchInput.focus();
    });
});
</script>
@endsection
