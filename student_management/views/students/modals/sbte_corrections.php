<div class="modal fade" id="sbteQueue" tabindex="-1" aria-labelledby="sbteQueueTitle">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
        <div class="modal-content border-0 rounded-4">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <i class="fas fa-clipboard-check text-primary bg-primary-subtle rounded-3 p-3" aria-hidden="true"></i>
                    <div>
                        <h2 id="sbteQueueTitle" class="modal-title fs-5 fw-bold">SBTE dispatch corrections</h2>
                        <small class="text-muted"><?= $can_review_dispatch ? 'All requests' : 'My requests' ?> · All sessions · Times in UTC</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="sbte-queue-toolbar mb-3">
                    <label class="fw-semibold" for="sbteQueueStatus">Request status</label>
                    <select id="sbteQueueStatus" class="form-select">
                        <option value="0">Pending</option><option value="1">Decision history</option>
                    </select>
                </div>
                <div id="sbteQueueRows" aria-live="polite"></div>
                <template id="sbteQueueEmpty">
                    <div class="sbte-queue-empty">
                        <i class="fas fa-inbox fs-3 text-primary mb-3" aria-hidden="true"></i>
                        <h3 class="fs-6 fw-bold">No requests pending</h3>
                        <p class="mb-0 small text-muted">
                            <?php if ($can_request_dispatch): ?>
                                Open a student marked <strong>Sent to SBTE</strong>. In the actions menu, choose
                                <strong>SBTE Registration</strong>, then <strong>Request correction</strong>.
                                A different reviewer must approve the change.
                            <?php else: ?>
                                Requests from authorized staff will appear here for independent review.
                            <?php endif; ?>
                        </p>
                    </div>
                </template>
                <button type="button" class="btn btn-outline-primary rounded-pill" id="sbteMore" hidden>Show more</button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
