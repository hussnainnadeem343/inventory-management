@extends('layouts.app')
@section('title', 'Bag Decanting (Open Bag System)')

@section('content')
<div class="container-fluid px-0">
    {{-- HEADER --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1"><i class="bi bi-box-arrow-down text-success me-2"></i>Bag Decanting &amp; Loose Feed Stock</h1>
            <p class="text-muted small mb-0">Decant bulk 50kg, 25kg, or 20kg sealed feed sacks into loose shop-floor inventory (KG &amp; Grams).</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('feed.pos') }}" class="btn btn-outline-success fw-semibold">
                <i class="bi bi-cart-check me-1"></i> Feeds POS Counter
            </a>
            <button type="button" class="btn btn-success fw-semibold" data-bs-toggle="modal" data-bs-target="#decantModal">
                <i class="bi bi-plus-lg me-1"></i> Open a Bag (Decant)
            </button>
        </div>
    </div>

    {{-- STATS CARDS --}}
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-md-4">
            <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 12px; border-left: 4px solid #198754 !important;">
                <div class="text-muted small fw-semibold">TOTAL SACKS OPENED</div>
                <div class="h3 fw-bold text-success mb-0 mt-1">{{ number_format($stats['total_bags'], 1) }} <small class="text-muted fs-6">Bags</small></div>
                <div class="text-muted small mt-1">Deducted from sealed warehouse stock</div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4">
            <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 12px; border-left: 4px solid #0d6efd !important;">
                <div class="text-muted small fw-semibold">TOTAL LOOSE FEED YIELDED</div>
                <div class="h3 fw-bold text-primary mb-0 mt-1">{{ number_format($stats['total_kg'], 3) }} <small class="text-muted fs-6">KG</small></div>
                <div class="text-muted small mt-1">Dispensed to shop-floor loose containers</div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4">
            <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 12px; border-left: 4px solid #6c757d !important;">
                <div class="text-muted small fw-semibold">TOTAL DECANTING OPERATIONS</div>
                <div class="h3 fw-bold text-dark mb-0 mt-1">{{ number_format($stats['total_decantings']) }} <small class="text-muted fs-6">Batches</small></div>
                <div class="text-muted small mt-1">Logged with audit trails &amp; cost updates</div>
            </div>
        </div>
    </div>

    {{-- INFO BANNER --}}
    <div class="alert alert-success bg-success-subtle border-0 shadow-sm d-flex align-items-center gap-3 mb-4" style="border-radius: 12px;">
        <span class="rounded-circle bg-white text-success p-2.5 fs-5 d-flex align-items-center justify-content-center shadow-sm">
            <i class="bi bi-info-circle-fill"></i>
        </span>
        <div class="small">
            <strong>The "Open Bag" System:</strong> In feed shops, bulk sacks (e.g. 50kg Bajra or Broiler Wanda) are stored in the warehouse and opened as needed for customer counter sales. When you open a sack, use <strong>"Open a Bag"</strong> to deduct 1 Bag from sealed inventory and credit <strong>50.000 KG</strong> to loose stock, keeping both sealed counts and open grams 100% accurate!
        </div>
    </div>

    {{-- DECANTINGS LOG TABLE --}}
    <div class="card border-0 shadow-sm" style="border-radius: 12px;">
        <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
            <strong class="text-dark"><i class="bi bi-journal-text me-2"></i>Bag Decanting Operations Log</strong>
            <span class="badge bg-light text-secondary border font-monospace">{{ $decantings->total() }} Records</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light text-secondary small">
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>Source Sealed Bag</th>
                        <th class="text-center">Bags Used</th>
                        <th>Destination Loose Feed</th>
                        <th class="text-end">KG Produced</th>
                        <th class="text-end">Waste / Shrinkage</th>
                        <th class="text-end">Cost / KG</th>
                        <th class="text-end">Selling / KG</th>
                        <th>Operator</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($decantings as $dec)
                        <tr>
                            <td class="small text-muted">{{ $dec->created_at->format('d-M-Y H:i') }}</td>
                            <td>
                                <strong class="d-block text-dark">{{ $dec->bagItem->item_name ?? 'Sealed Bag' }}</strong>
                                <small class="text-muted font-monospace">SKU: {{ $dec->bagItem->sku ?? '-' }}</small>
                            </td>
                            <td class="text-center font-monospace fw-semibold">
                                <span class="badge bg-secondary-subtle text-secondary font-monospace">{{ number_format($dec->bags_used, 1) }} Bag</span>
                            </td>
                            <td>
                                <strong class="d-block text-dark">{{ $dec->looseItem->item_name ?? 'Loose Feed' }}</strong>
                                <small class="text-muted font-monospace">SKU: {{ $dec->looseItem->sku ?? '-' }}</small>
                            </td>
                            <td class="text-end font-monospace fw-bold text-success">
                                {{ number_format($dec->kg_produced, 3) }} KG
                            </td>
                            <td class="text-end font-monospace text-danger small">
                                {{ $dec->waste_kg > 0 ? number_format($dec->waste_kg, 3) . ' KG' : '-' }}
                            </td>
                            <td class="text-end font-monospace fw-semibold">
                                Rs. {{ number_format($dec->cost_per_kg, 2) }}
                            </td>
                            <td class="text-end font-monospace fw-bold text-primary">
                                Rs. {{ number_format($dec->selling_price_per_kg ?? 0, 2) }}
                            </td>
                            <td class="small text-secondary">
                                <i class="bi bi-person me-1"></i>{{ $dec->creator->name ?? 'Admin' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">No bag decanting records logged yet. Click <strong>Open a Bag (Decant)</strong> above to open your first sack.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($decantings->hasPages())
            <div class="card-footer bg-white border-top py-2.5">
                {{ $decantings->links() }}
            </div>
        @endif
    </div>
</div>

{{-- MODAL: DECANT BAG --}}
<div class="modal fade" id="decantModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title h6 text-white"><i class="bi bi-box-arrow-down me-2"></i>Open a Sealed Bag (Decant to Loose Stock)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('feed.decanting.store') }}" id="decantingForm">
                @csrf
                <div class="modal-body">
                    {{-- Source Bag --}}
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Source Sealed Bag in Stock <span class="text-danger">*</span></label>
                        <select name="bag_item_id" id="modalBagSelect" class="form-select form-select-sm" required>
                            <option value="">Choose Sealed Bag SKU</option>
                            @forelse($bagProducts as $prod)
                                @php $bagCap = (float) ($prod->pack_size ?? 50.0); @endphp
                                <option value="{{ $prod->id }}"
                                        data-name="{{ $prod->item_name }}"
                                        data-packsize="{{ $bagCap }}"
                                        data-stock="{{ $prod->quantity }}"
                                        data-unit="{{ $prod->unit ?: 'Bag' }}"
                                        data-cost="{{ $prod->purchase_price ?? 0 }}"
                                        data-price="{{ $prod->selling_price ?? 0 }}">
                                    📦 {{ $prod->item_name }} ({{ number_format($bagCap, 1) }} KG | Available: {{ number_format($prod->quantity, 1) }} {{ $prod->unit ?: 'Bags' }} | Sale: Rs. {{ number_format($prod->selling_price, 2) }})
                                </option>
                            @empty
                                <option value="" disabled>⚠️ No sealed bag products in stock! Please add a product with unit 'BAG' or 'KG'.</option>
                            @endforelse
                        </select>
                        <div class="form-text" style="font-size: 11px;">
                            Only sealed sacks and bag products with available stock appear here.
                        </div>
                    </div>

                    {{-- Destination Loose Feed --}}
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold mb-0">Destination Loose Feed SKU <span class="text-danger">*</span></label>
                            <a href="{{ route('products.create') }}" target="_blank" class="small text-decoration-none" style="font-size: 11px;">+ New Loose SKU</a>
                        </div>
                        <select name="loose_item_id" id="modalLooseSelect" class="form-select form-select-sm" required>
                            <option value="">Choose Loose Feed Product (e.g. Bajra Loose)</option>
                            @forelse($looseProducts as $prod)
                                <option value="{{ $prod->id }}"
                                        data-name="{{ $prod->item_name }}"
                                        data-stock="{{ $prod->quantity }}"
                                        data-unit="{{ $prod->unit ?? 'KG' }}"
                                        data-cost="{{ $prod->purchase_price ?? 0 }}"
                                        data-price="{{ $prod->selling_price ?? 0 }}">
                                    🌾 {{ $prod->item_name }} (Current Loose Stock: {{ number_format($prod->quantity, 3) }} {{ $prod->unit ?? 'KG' }} | Rate: Rs. {{ number_format($prod->selling_price, 2) }}/KG)
                                </option>
                            @empty
                                <option value="" disabled>⚠️ No loose feed products found! Create an item marked as 'Loose Product'.</option>
                            @endforelse
                        </select>
                        <div class="form-text" style="font-size: 11px;">
                            The open container SKU sold to walk-in customers at the POS counter.
                        </div>
                    </div>

                    {{-- Quantities --}}
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Bags to Open <span class="text-danger">*</span></label>
                            <input type="number" step="0.5" min="0.5" name="bags_used" id="modalBagsUsed" class="form-control form-control-sm" value="1" required>
                            <small class="text-muted" id="availStockHint" style="font-size: 11px;">Max available: -</small>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Net Loose KG Yielded <span class="text-danger">*</span></label>
                            <input type="number" step="0.001" min="0.001" name="kg_produced" id="modalKgProduced" class="form-control form-control-sm" placeholder="e.g. 50.000" required>
                            <small class="text-muted" style="font-size: 11px;">Accurate down to grams (0.001 KG)</small>
                        </div>
                    </div>

                    {{-- Residue & Selling Price --}}
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Shrinkage / Dust Waste (KG)</label>
                            <input type="number" step="0.001" min="0" name="waste_kg" id="modalWasteKg" class="form-control form-control-sm" value="0.000" placeholder="0.000">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Selling Rate per KG (Rs.)</label>
                            <input type="number" step="0.5" min="0" name="selling_price_per_kg" id="modalSellingPrice" class="form-control form-control-sm" placeholder="Auto-calculated">
                        </div>
                    </div>

                    {{-- Dynamic Cost Calculation Summary Card --}}
                    <div class="p-2.5 rounded bg-light border mb-3 small" id="calcSummaryCard" style="display: none;">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Total Bag Purchase Cost:</span>
                            <strong class="font-monospace" id="summaryTotalCost">Rs. 0.00</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Calculated Cost / KG:</span>
                            <strong class="font-monospace text-success" id="summaryCostPerKg">Rs. 0.00 / KG</strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted">Selling Rate / KG:</span>
                            <strong class="font-monospace text-primary" id="summarySellingPerKg">Rs. 0.00 / KG</strong>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Notes / Batch Info</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="e.g. Opened fresh 50kg Bajra sack for front counter bucket">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success fw-semibold" id="submitDecantBtn">
                        <i class="bi bi-check2-circle me-1"></i> Confirm &amp; Open Bag
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const bagSelect = document.getElementById('modalBagSelect');
    const looseSelect = document.getElementById('modalLooseSelect');
    const bagsUsedInput = document.getElementById('modalBagsUsed');
    const kgProducedInput = document.getElementById('modalKgProduced');
    const wasteInput = document.getElementById('modalWasteKg');
    const sellingPriceInput = document.getElementById('modalSellingPrice');
    const availStockHint = document.getElementById('availStockHint');
    const calcSummaryCard = document.getElementById('calcSummaryCard');
    const summaryTotalCost = document.getElementById('summaryTotalCost');
    const summaryCostPerKg = document.getElementById('summaryCostPerKg');
    const summarySellingPerKg = document.getElementById('summarySellingPerKg');

    function recalculate() {
        const selectedBagOpt = bagSelect.selectedOptions[0];
        if (!selectedBagOpt || !selectedBagOpt.value) {
            calcSummaryCard.style.display = 'none';
            return;
        }

        const packSize = parseFloat(selectedBagOpt.dataset.packsize) || 50.0;
        const stock = parseFloat(selectedBagOpt.dataset.stock) || 0;
        const bagCost = parseFloat(selectedBagOpt.dataset.cost) || 0;
        const bagPrice = parseFloat(selectedBagOpt.dataset.price) || 0;
        const bagsUsed = parseFloat(bagsUsedInput.value) || 0;
        const waste = parseFloat(wasteInput.value) || 0;

        availStockHint.textContent = 'Max available: ' + stock + ' ' + (selectedBagOpt.dataset.unit || 'Bags');

        // Auto-calculate KG produced if empty or if bags used changed
        const theoreticalKg = Math.max(0, (bagsUsed * packSize) - waste);
        if (!kgProducedInput.dataset.manualEdited) {
            kgProducedInput.value = theoreticalKg.toFixed(3);
        }

        const kgProduced = parseFloat(kgProducedInput.value) || theoreticalKg;
        const totalBagCost = bagsUsed * bagCost;
        const costPerKg = kgProduced > 0 ? (totalBagCost / kgProduced) : 0;

        let sellingPerKg = parseFloat(sellingPriceInput.value);
        if (isNaN(sellingPerKg) || sellingPerKg <= 0) {
            if (bagPrice > 0 && kgProduced > 0) {
                sellingPerKg = (bagsUsed * bagPrice) / kgProduced;
                sellingPriceInput.value = sellingPerKg.toFixed(2);
            }
        }

        summaryTotalCost.textContent = 'Rs. ' + totalBagCost.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        summaryCostPerKg.textContent = 'Rs. ' + costPerKg.toFixed(2) + ' / KG';
        summarySellingPerKg.textContent = 'Rs. ' + (sellingPerKg || 0).toFixed(2) + ' / KG';
        calcSummaryCard.style.display = 'block';
    }

    bagSelect.addEventListener('change', function () {
        kgProducedInput.dataset.manualEdited = '';
        sellingPriceInput.value = '';
        recalculate();
    });

    bagsUsedInput.addEventListener('input', function () {
        kgProducedInput.dataset.manualEdited = '';
        recalculate();
    });

    wasteInput.addEventListener('input', recalculate);
    kgProducedInput.addEventListener('input', function () {
        kgProducedInput.dataset.manualEdited = 'true';
        recalculate();
    });
    sellingPriceInput.addEventListener('input', recalculate);
});
</script>
@endsection
