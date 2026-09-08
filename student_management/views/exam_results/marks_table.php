<?php
/**
 * Marks Entry Table Partial for Exam & Sessional Marks module
 */
?>
<div class="card border-0 shadow-sm rounded-3 overflow-hidden marks-table-card">
    <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom">
        <div>
            <h5 class="fw-bold mb-0 d-flex align-items-center gap-2" id="tableHeaderSubjectName">
                <span>Select a subject to begin marks entry</span>
            </h5>
            <div class="text-muted small mt-1" id="tableHeaderPolicyInfo">
                Policy: <span class="fw-medium text-dark" id="lblCurrentPolicyName">Default Exam Policy</span>
                &bull; Pass Threshold: <span class="fw-medium text-dark" id="lblCurrentPassPct">40%</span>
                &bull; Grace Limit: <span class="fw-medium text-dark" id="lblCurrentGraceLimit">5 marks</span>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-light text-dark border px-3 py-2" id="badgeShowingCount">Showing 0 students</span>
            <button type="button" class="btn btn-sm btn-primary" id="btnTableSaveAll">
                <i class="ti ti-device-floppy me-1"></i> Save Changes
            </button>
        </div>
    </div>

    <!-- Active Policy Breakdown Alert -->
    <div class="bg-light px-4 py-2 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2 text-muted small" id="policyComponentsLegend">
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <span class="fw-semibold text-dark"><i class="ti ti-info-circle me-1 text-primary"></i> Assessment Weights:</span>
            <span id="legendComponentsList">
                <span class="badge bg-primary-subtle text-primary me-1">Sessional (20%)</span>
                <span class="badge bg-info-subtle text-info me-1">Board Exam (80%)</span>
            </span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-success-subtle text-success">Pass &ge; 40%</span>
            <span class="badge bg-warning-subtle text-warning">Grace Awarded (&le; 5m)</span>
            <span class="badge bg-danger-subtle text-danger">Fail &lt; 40%</span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="marksEntryTable">
            <thead class="table-light text-uppercase fs-7">
                <tr>
                    <th scope="col" class="text-center marks-col-index">#</th>
                    <th scope="col" class="marks-col-roll">Roll No</th>
                    <th scope="col" class="marks-col-student">Student Name</th>
                    <!-- Dynamic Component Columns -->
                    <th scope="col" class="text-center comp-col comp-col-1 marks-col-component" id="thComp1">
                        Sessional<br><small class="text-muted fw-normal">(Max 100 &bull; 20%)</small>
                    </th>
                    <th scope="col" class="text-center comp-col comp-col-2 marks-col-component" id="thComp2">
                        Board Exam<br><small class="text-muted fw-normal">(Max 100 &bull; 80%)</small>
                    </th>
                    <th scope="col" class="text-center marks-col-weighted">Weighted %</th>
                    <th scope="col" class="text-center marks-col-grace">Grace</th>
                    <th scope="col" class="text-center marks-col-final">Final %</th>
                    <th scope="col" class="text-center marks-col-grade">Grade</th>
                    <th scope="col" class="text-center marks-col-status">Status</th>
                    <th scope="col" class="marks-col-remarks">Remarks</th>
                    <th scope="col" class="text-center marks-col-action">Action</th>
                </tr>
            </thead>
            <tbody id="marksTableBody">
                <tr id="emptyRowPlaceholder">
                    <td colspan="12" class="text-center py-5 text-muted">
                        <i class="ti ti-file-analytics fs-1 d-block mb-2 opacity-50"></i>
                        Please choose an Academic Session and Subject above to load the student roster.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="card-footer bg-white py-3 px-4 d-flex justify-content-between align-items-center border-top flex-wrap gap-2">
        <div class="text-muted small">
            Tip: Press <kbd>Tab</kbd> or <kbd>Enter</kbd> to quickly navigate between marks entry fields.
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnResetAllInputs">
                <i class="ti ti-refresh me-1"></i> Reset
            </button>
            <button type="button" class="btn btn-primary btn-sm" id="btnSaveBottom">
                <i class="ti ti-device-floppy me-1"></i> Save All Marks
            </button>
        </div>
    </div>
</div>
