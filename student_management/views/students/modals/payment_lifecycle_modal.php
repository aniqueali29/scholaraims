<div class="modal fade" id="studentPaymentLifecycleModal" tabindex="-1" aria-labelledby="studentPaymentLifecycleTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="studentPaymentLifecycleTitle">Payment Lifecycle</h5>
                    <small class="text-muted" id="studentPaymentLifecycleStudent"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-muted small mb-3">Issued charges show recorded payments. Future installments are projections and may change when billing or payment terms change.</div>
                <div id="studentPaymentLifecycleLoading" class="text-center text-muted py-5">Loading payment history and schedule…</div>
                <div id="studentPaymentLifecycleContent" class="d-none">
                    <div id="studentPaymentLifecycleSummary" class="row g-2 mb-3"></div>
                    <div class="d-flex flex-wrap gap-2 mb-3" id="studentPaymentLifecycleFilters" role="group" aria-label="Filter payment lifecycle">
                        <button type="button" class="btn btn-sm btn-primary" data-lifecycle-filter="all">All</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-lifecycle-filter="upcoming">Upcoming</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-lifecycle-filter="unpaid">Unpaid</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-lifecycle-filter="overdue">Overdue</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-lifecycle-filter="paid">Paid</button>
                    </div>
                    <div id="studentPaymentLifecycleTimeline"></div>
                </div>
            </div>
        </div>
    </div>
</div>
