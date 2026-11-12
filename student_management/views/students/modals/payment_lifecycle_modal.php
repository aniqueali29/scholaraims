<div class="modal fade payment-lifecycle-modal" id="studentPaymentLifecycleModal" tabindex="-1" aria-labelledby="studentPaymentLifecycleTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="payment-lifecycle-heading">
                    <span class="payment-lifecycle-heading-icon" aria-hidden="true"><i class="fas fa-file-invoice-dollar"></i></span>
                    <div>
                    <h5 class="modal-title" id="studentPaymentLifecycleTitle">Payment Lifecycle</h5>
                    <small id="studentPaymentLifecycleStudent"></small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="payment-lifecycle-note"><i class="fas fa-circle-info" aria-hidden="true"></i><span>Issued charges show recorded payments. Future installments are projections and may change when billing or payment terms change.</span></div>
                <div id="studentPaymentLifecycleLoading" class="text-center text-muted py-5" role="status">Loading payment history and schedule…</div>
                <div id="studentPaymentLifecycleContent" class="d-none">
                    <div id="studentPaymentLifecycleSummary" class="payment-lifecycle-summary"></div>
                    <div class="payment-lifecycle-toolbar">
                        <h6>Payment timeline</h6>
                        <div class="payment-lifecycle-filters" id="studentPaymentLifecycleFilters" role="group" aria-label="Filter payment lifecycle">
                        <button type="button" class="is-active" data-lifecycle-filter="all" aria-pressed="true">All</button>
                        <button type="button" data-lifecycle-filter="upcoming" aria-pressed="false">Upcoming</button>
                        <button type="button" data-lifecycle-filter="unpaid" aria-pressed="false">Unpaid</button>
                        <button type="button" data-lifecycle-filter="overdue" aria-pressed="false">Overdue</button>
                        <button type="button" data-lifecycle-filter="paid" aria-pressed="false">Paid</button>
                        </div>
                    </div>
                    <div id="studentPaymentLifecycleTimeline"></div>
                </div>
            </div>
        </div>
    </div>
</div>
