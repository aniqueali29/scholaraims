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
                <div class="row g-2 mb-3" id="perfFilterRow">
                    <div class="col-md-3" id="perfSubjectCol">
                        <label class="form-label small fw-bold">Select Subject</label>
                        <select id="perfSubject" class="form-select form-select-sm rounded-pill">
                            <option value="">Choose Subject...</option>
                            <?php foreach ($subjects as $s) echo "<option value='{$s['id']}'>" . htmlspecialchars($s['subject_name']) . "</option>"; ?>
                        </select>
                    </div>
                     <div class="col-md-3" id="perfClassCol">
                         <label class="form-label small fw-bold">Filter Class</label>
                         <select id="perfClass" class="form-select form-select-sm rounded-pill">
                            <option value="">Select Class...</option>
                            <?php foreach ($classes as $c) echo "<option value='" . htmlspecialchars($c) . "'>" . htmlspecialchars($c) . "</option>"; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Exam Type</label>
                        <input type="text" id="perfExamType" class="form-control form-control-sm rounded-pill" list="examTypeList" placeholder="e.g. Midterm">
                        <datalist id="examTypeList">
                            <option value="Exam">
                            <option value="Midterm">
                            <option value="Final Exam">
                            <option value="Quiz">
                            <option value="Weekly Test">
                        </datalist>
                    </div>
                    <div class="col-md-3" id="perfDateCol">
                        <label class="form-label small fw-bold">Exam Date</label>
                        <input type="date" id="perfDate" class="form-control form-control-sm rounded-pill" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>

                <form method="POST" id="bulkPerfForm" class="flex-grow-1 bulk-perf-form">
                     <input type="hidden" name="action" value="save_bulk_performance">
                     <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                     <input type="hidden" name="subject_id" id="hiddenSubjectId">
                     <input type="hidden" name="exam_date" id="hiddenExamDate">
                     <input type="hidden" name="exam_type" id="hiddenExamType">
                     
                     <div id="perfStudentsContainer" class="p-2">
                         <p class="text-muted text-center small mt-4">Select a class to load students.</p>
                     </div>
                </form>
            </div>
            <div class="modal-footer border-0 pt-0">
                 <button type="button" id="btnSubmitBulkPerf" class="btn btn-primary rounded-pill w-100">Save Performance Data</button>
            </div>
        </div>
    </div>
</div>
