<?php
/**
 * Student Bulk Performance / Marks Entry Modal View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Bulk Performance Modal -->
<div class="modal fade" id="bulkPerformanceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow h-100">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-info">Multi-Student Marks Entry</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body d-flex flex-column">
                <div class="row g-2 mb-3">
                    <div class="col-12">
                        <label class="form-label small fw-bold">Assessment Event</label>
                        <select id="perfAssessmentEvent" class="form-select rounded-pill shadow-sm border-0">
                            <option value="">Select Assessment Event...</option>
                        </select>
                    </div>
                </div>

                <div id="eventMetadataCard" class="card border-0 shadow-sm mb-3 d-none bg-light">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="mb-0 fw-bold text-primary" id="metaSubject"></h6>
                            <span class="badge bg-secondary" id="metaClassSection"></span>
                        </div>
                        <div class="small text-muted d-flex gap-3 flex-wrap">
                            <span><i class="fas fa-tag"></i> Category: <strong id="metaCategory"></strong></span>
                            <span><i class="fas fa-balance-scale"></i> Weight: <strong id="metaWeight"></strong>%</span>
                            <span><i class="fas fa-file-alt"></i> Scheme: <strong id="metaScheme"></strong></span>
                            <span class="ms-auto"><i class="fas fa-star text-warning"></i> Max Marks: <strong id="metaMaxMarks"></strong></span>
                        </div>
                    </div>
                </div>

                <div id="perfSearchRow" class="mb-2 d-none">
                    <input type="text" id="perfStudentSearch" class="form-control form-control-sm rounded-pill" placeholder="Search student or roll no...">
                </div>

                <form method="POST" id="bulkPerfForm" class="flex-grow-1 bulk-perf-form d-flex flex-column" style="min-height: 200px; max-height: 50vh; overflow-y: auto;" data-ajax-self="1">
                     <input type="hidden" name="action" value="save_bulk_performance">
                     <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                     <input type="hidden" name="assessment_event_id" id="hiddenAssessmentEventId">
                     <input type="hidden" id="hiddenEventMaxMarks">
                     
                     <div id="perfStudentsContainer" class="p-2 flex-grow-1">
                         <p class="text-muted text-center small mt-4" id="perfEmptyState">Please select an Assessment Event to load the student roster.</p>
                     </div>
                </form>

                <div id="perfProgressRow" class="d-flex justify-content-between align-items-center mt-2 d-none">
                    <small class="text-muted fw-bold">Entered: <span id="perfEnteredCount" class="text-primary">0</span> / <span id="perfTotalCount">0</span></small>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                 <button type="button" id="btnSubmitBulkPerf" class="btn btn-primary rounded-pill w-100">Save Performance Data</button>
            </div>
        </div>
    </div>
</div>
