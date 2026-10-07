<?php
/**
 * Student CSV Import Modal View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered student-import-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-primary">Import Students</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="small text-muted">
                        <i class="fas fa-info-circle me-1"></i> Ensure your CSV matches the format below.
                    </div>
                    <button type="button" id="downloadTemplateBtn" class="btn btn-sm btn-outline-primary rounded-pill">
                        <i class="fas fa-download me-1"></i> Download Template
                    </button>
                </div>
                
                <div class="alert alert-light border small text-muted mb-3">
                    <strong>Expected Columns:</strong> Roll No, Name, Father Name, Father CNIC, Father Profession, Religion, Admission/Form No, Gender, DOB, Address, CNIC, Phone, Parent Phone, Class, Section, Email, Technology, Program Group, Concession / Scholarship, Enrollment Date, Fee Package 1, Billing Mode 1, Installments 1, First Due Date 1, Fee Package 2, Billing Mode 2, Installments 2, First Due Date 2
                    <div class="mt-1"><strong>Package rule:</strong> use admission package plus one tuition package. New records accept None, Half, Quarter, Full, HF, QF, or FF; historical imports remain readable.</div>
                </div>

                <form method="POST" enctype="multipart/form-data" id="importStudentForm">
                    <input type="hidden" name="action" value="import_csv">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                    
                    <div class="mb-4">
                        <div class="drop-zone border-2 border-dashed border-primary rounded-4 p-5 text-center bg-light" id="dropZone">
                            <input type="file" id="csvFileInput" name="csv_file" class="d-none" accept=".csv">
                            <div id="dropZoneContent">
                                <i class="fas fa-file-csv fa-3x text-primary mb-3"></i>
                                <h6 class="fw-bold text-dark">Click to upload CSV</h6>
                                <p class="text-muted small mb-0">or drag and drop file here</p>
                            </div>
                            <div id="fileInfo" class="d-none">
                                <i class="fas fa-file-check fa-3x text-success mb-3"></i>
                                <h6 class="fw-bold text-dark" id="fileName">filename.csv</h6>
                                <p class="text-success small mb-0" id="fileStatus">Ready to preview</p>
                                <button type="button" id="resetImportBtn" class="btn btn-sm btn-outline-danger rounded-pill mt-3">Remove</button>
                            </div>
                        </div>
                    </div>

                    <!-- Preview Section -->
                    <div id="csvPreviewContainer" class="d-none">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold m-0 text-secondary">Data Preview <span id="previewCount" class="badge bg-light text-dark border ms-2"></span></h6>
                            <div id="validationStatus"></div>
                        </div>
                        <div class="table-responsive border rounded-3 mb-3 preview-table-wrap">
                            <table class="table table-sm table-striped mb-0 small" id="previewTable">
                                <thead class="bg-light sticky-top"></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary rounded-pill py-2" id="btnImport" disabled>
                            <i class="fas fa-file-import me-2"></i>Upload & Import
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
