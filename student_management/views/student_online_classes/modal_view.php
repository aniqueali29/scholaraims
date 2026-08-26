<!-- VIEW CLASS DETAILS MODAL -->
<div class="modal fade" id="viewClassModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold">Class Information</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="card border border-light shadow-sm rounded-4 p-4 bg-light">
                    <!-- Title -->
                    <div class="mb-3">
                        <label class="text-muted small fw-bold text-uppercase mb-1">Class Topic</label>
                        <h4 class="fw-bold text-dark mb-0" id="modalTopic">-</h4>
                        <div class="text-primary fw-semibold mt-1" id="modalSubject">-</div>
                    </div>

                    <!-- Meta Grid -->
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1">Date & Time</label>
                            <div class="fw-semibold text-dark" id="modalDateTime">-</div>
                        </div>
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1">Duration</label>
                            <div class="fw-semibold text-dark" id="modalDuration">-</div>
                        </div>
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1">Platform</label>
                            <div class="fw-semibold text-dark" id="modalPlatform">-</div>
                        </div>
                        <div class="col-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1">Teacher</label>
                            <div class="fw-semibold text-dark" id="modalTeacher">-</div>
                        </div>
                    </div>

                    <!-- Meeting ID / Pass (Optional) -->
                    <div id="modalCreds" class="mb-3 p-3 bg-white rounded-3 border d-none">
                        <div class="row">
                            <div class="col-6" id="modalIdContainer">
                                <small class="text-muted d-block">Meeting ID:</small>
                                <span class="fw-bold font-monospace text-dark" id="modalMeetingId">-</span>
                            </div>
                            <div class="col-6" id="modalPassContainer">
                                <small class="text-muted d-block">Passcode:</small>
                                <span class="fw-bold font-monospace text-dark" id="modalMeetingPass">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Description -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-1">Description / Instructions</label>
                        <div class="bg-white rounded-3 p-3 border text-secondary small" id="modalDescription">
                            No special instructions provided.
                        </div>
                    </div>

                    <!-- Action Button -->
                    <div class="d-grid d-none" id="modalActionContainer">
                        <a id="modalJoinBtn" target="_blank" rel="noopener noreferrer" class="btn btn-primary rounded-pill py-2 fw-bold shadow-sm">
                            <i class="fas fa-external-link-alt me-2"></i>Launch Class Link
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
