<?php
/**
 * Finance Settings - Historic Data Import Tab Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="tab-pane fade <?= $active_tab === 'data_import' ? 'show active' : '' ?>" id="tab-data-import" role="tabpanel">
    <div class="card finance-settings-card border-0 shadow-sm rounded-4 p-4">
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fs-card-icon-green">
                <i class="fas fa-file-csv fs-5"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-0 text-dark">Historical Financial Data Import</h5>
                <p class="text-muted small mb-0">Import historic fee challans, payments, and legacy balances via verified CSV batch upload</p>
            </div>
        </div>

        <form id="importFinanceForm" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="import_historic_csv">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

            <div class="row g-4 mb-4">
                <div class="col-lg-8">
                    <div class="p-4 rounded-4 text-center border-2 border-dashed bg-light fs-import-dropzone">
                        <div class="d-flex justify-content-center mb-3">
                            <div class="rounded-circle d-flex align-items-center justify-content-center bg-white shadow-sm fs-upload-icon-circle">
                                <i class="fas fa-cloud-arrow-up text-primary fs-4"></i>
                            </div>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Choose CSV File to Import</h6>
                        <p class="text-muted small mb-3">Must adhere to the standard historical template (UTF-8, comma-separated)</p>
                        <input type="file" class="form-control mx-auto fs-file-input" name="csv_file" accept=".csv" required>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="p-3 rounded-4 bg-light border h-100 d-flex flex-column justify-content-between">
                        <div>
                            <h6 class="fw-bold text-dark mb-2"><i class="fas fa-info-circle text-info me-2"></i>Import Guidelines</h6>
                            <ul class="small text-muted ps-3 mb-3 d-flex flex-column gap-1.5">
                                <li>Use student IDs from this institution. Historical receipts do not send confirmation emails.</li>
                                <li>Upload up to 500 records from the active session. Matching records are skipped. Conflicts cancel the import.</li>
                                <li>Use paid, partial or unpaid. Enter cash for receipts and leave unpaid receipt fields blank. Reconcile bank payments separately.</li>
                                <li>Amounts must be numeric without currency symbols.</li>
                                <li>Dates should be formatted as <code>YYYY-MM-DD</code>.</li>
                            </ul>
                        </div>
                        <a href="finance_settings.php?action=download_csv_template" class="btn btn-outline-primary rounded-pill w-100 fw-bold py-2 shadow-xs">
                            <i class="fas fa-download me-2"></i>Download Sample CSV
                        </a>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-success rounded-pill px-4 py-2.5 fw-bold shadow-sm" id="btnSubmitImport">
                    <i class="fas fa-file-import me-2"></i>Start CSV Import
                </button>
            </div>
        </form>
    </div>
</div>
