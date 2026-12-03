@props([
    'shouldShow' => false,
    'shopId' => null,
])

<div class="modal fade" id="openCounterModal" tabindex="-1" aria-labelledby="openCounterModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white py-2.5">
                <h5 class="modal-title h6 fw-bold mb-0" id="openCounterModalLabel">
                    <i class="bi bi-shop-window me-2"></i>Open Counter
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center py-4">
                <div class="mb-2 text-primary">
                    <i class="bi bi-cash-register fs-1"></i>
                </div>
                <h6 class="fw-bold mb-1">Open Counter</h6>
                <p class="text-secondary small mb-0">
                    Click <strong>Open Counter</strong> to start your POS billing session for today ({{ now()->format('d M Y') }}).
                </p>
                <div id="openCounterError" class="alert alert-danger py-1.5 px-2 small mt-3 mb-0" style="display: none;"></div>
            </div>
            <div class="modal-footer justify-content-center border-top-0 pt-0 pb-3 gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Close</button>
                <button type="button" id="btnConfirmOpenCounter" class="btn btn-primary btn-sm px-4 fw-semibold">
                    <i class="bi bi-unlock me-1"></i>Open Counter
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('openCounterModal');
    const btnOpenCounter = document.getElementById('btnConfirmOpenCounter');
    const errBox = document.getElementById('openCounterError');
    if (!modalEl || !btnOpenCounter || typeof bootstrap === 'undefined') return;

    const shouldShowFromServer = @json((bool) $shouldShow);
    const storageKey = 'denfin_open_counter_seen_{{ auth()->id() }}_{{ now()->toDateString() }}';

    if (shouldShowFromServer) {
        let seenLocally = false;
        try {
            seenLocally = localStorage.getItem(storageKey) === '1';
        } catch (e) {}

        if (!seenLocally) {
            try {
                localStorage.setItem(storageKey, '1');
            } catch (e) {}
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }

    btnOpenCounter.addEventListener('click', function () {
        if (errBox) {
            errBox.style.display = 'none';
            errBox.textContent = '';
        }

        const originalHtml = btnOpenCounter.innerHTML;
        btnOpenCounter.disabled = true;
        btnOpenCounter.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Opening...';

        fetch('{{ route('pos.open-counter') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                shop_id: @json($shopId)
            })
        })
        .then(async (res) => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Unable to open counter.');
            }
            try {
                localStorage.setItem(storageKey, '1');
            } catch (e) {}
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        })
        .catch((err) => {
            if (errBox) {
                errBox.textContent = err.message || 'Unable to open counter.';
                errBox.style.display = 'block';
            }
        })
        .finally(() => {
            btnOpenCounter.disabled = false;
            btnOpenCounter.innerHTML = originalHtml;
        });
    });
});
</script>
@endpush
