<?php
/**
 * Tab 3: Batch Operations & Printable Slips Partial
 */
?>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="sc-card">
            <div class="sc-card-header">
                <h5 class="sc-card-title">
                    <i class="ti ti-users-group"></i>
                    <span>Batch Credential Generation &amp; Distribution</span>
                </h5>
                <span class="badge rounded-pill bg-purple-subtle text-purple fw-semibold px-3 py-1">Cohort Distribution</span>
            </div>
            <div class="sc-card-body">
                <p class="text-secondary small mb-4">
                    Generate initial default passwords, export credential rosters for staff, or print tear-off credential distribution slips for an entire class or section.
                </p>

                <form id="scBatchForm" method="POST" action="student_credential_settings.php">
                    <input type="hidden" name="action" value="batch_reset">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="download_csv" id="batchDownloadCsv" value="0">

                    <!-- Filter Cascade -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="sc-form-label" for="batch_session_id">Academic Session</label>
                            <select class="sc-select" id="batch_session_id" name="session_id">
                                <option value="">-- All Sessions --</option>
                                <?php foreach ($sessions as $s): ?>
                                    <option value="<?= (int)$s['id']; ?>" <?= !empty($s['is_active']) ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($s['session_name'], ENT_QUOTES, 'UTF-8'); ?><?= !empty($s['is_active']) ? ' (Active)' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="sc-form-label" for="batch_technology_id">Technology / Program</label>
                            <select class="sc-select" id="batch_technology_id" name="technology_id">
                                <option value="">-- All Technologies --</option>
                                <?php foreach ($technologies as $t): ?>
                                    <option value="<?= (int)$t['id']; ?>">
                                        <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($t['code'] ?? 'GEN', ENT_QUOTES, 'UTF-8'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="sc-form-label" for="batch_class_name">Class / Year</label>
                            <select class="sc-select" id="batch_class_name" name="class_name">
                                <option value="">-- All Classes --</option>
                                <?php foreach ($classList as $cls): ?>
                                    <option value="<?= htmlspecialchars($cls, ENT_QUOTES, 'UTF-8'); ?>">
                                        <?= htmlspecialchars($cls, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="sc-form-label" for="batch_section">Section</label>
                            <select class="sc-select" id="batch_section" name="section">
                                <option value="">-- All Sections --</option>
                                <?php foreach ($sectionList as $sec): ?>
                                    <option value="<?= htmlspecialchars($sec, ENT_QUOTES, 'UTF-8'); ?>">
                                        Section <?= htmlspecialchars($sec, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="sc-form-label" for="batch_status">Enrollment Status</label>
                            <select class="sc-select" id="batch_status" name="status">
                                <option value="" selected>Active &amp; Pending Payment</option>
                                <option value="active">Active Students Only</option>
                                <option value="pending_payment">Pending Payment Only</option>
                                <option value="all">All Enrolled (Including Inactive / Suspended)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Optional Override Password -->
                    <div class="p-3 bg-light rounded-3 border mb-4">
                        <label class="sc-form-label mb-1" for="batch_override_password">
                            Custom Password Override (Optional)
                        </label>
                        <input type="text" class="sc-input" id="batch_override_password" name="override_password"
                               placeholder="Leave empty to use institutional pattern (<?= htmlspecialchars($settings['password_pattern'], ENT_QUOTES, 'UTF-8'); ?>)">
                        <div class="sc-form-hint">
                            If empty, the configured default pattern (e.g. <code><?= htmlspecialchars($settings['password_prefix'], ENT_QUOTES, 'UTF-8'); ?>[RollNo]</code>) will be applied individually to each student.
                        </div>
                    </div>

                    <!-- Uninitialized Credentials Filter Switch -->
                    <div class="p-3 bg-light rounded-3 border mb-3">
                        <div class="form-check form-switch d-flex align-items-center gap-2 mb-1">
                            <input class="form-check-input" type="checkbox" role="switch" id="batch_uninitialized_only" name="uninitialized_only" value="1" style="cursor: pointer;">
                            <label class="form-check-label fw-semibold text-dark mb-0" for="batch_uninitialized_only" style="cursor: pointer;">
                                Only reset students without initialized credentials
                            </label>
                        </div>
                        <div class="sc-form-hint ms-4">
                            Recommended for ongoing admissions. Skips students who already have active login credentials to avoid changing their existing passwords.
                        </div>
                    </div>

                    <!-- Pre-Reset Live Cohort Summary & Large Cohort Warning -->
                    <div id="batchCohortBanner" class="p-3 mb-3 rounded-3 border bg-white shadow-xs" style="display: none;">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-primary-subtle text-primary p-2 rounded-circle">
                                    <i class="ti ti-users"></i>
                                </span>
                                <div>
                                    <span class="fw-bold text-dark" id="batchCohortSummaryText">Calculating matched students...</span>
                                    <div class="small text-secondary" id="batchCohortSubtext"></div>
                                </div>
                            </div>
                            <div id="batchCohortWarning" class="alert alert-warning py-1 px-3 small mb-0 rounded-pill d-none">
                                <i class="ti ti-alert-triangle me-1"></i> Large cohort (&gt;50). Processing runs in safe chunks.
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center pt-3 border-top">
                        <!-- Primary Action -->
                        <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm" id="btnBatchResetOnly">
                            <i class="ti ti-key me-1"></i> Apply Passwords
                        </button>
                    </div>

                    <!-- Chunked Processing Progress Bar Container -->
                    <div id="batchProgressCard" class="mt-3 p-3 rounded-3 border border-primary-subtle bg-primary-subtle" style="display: none;">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="small fw-bold text-primary" id="batchProgressStatus">
                                <i class="ti ti-loader rotate me-1"></i> Initializing credential batch...
                            </span>
                            <span class="badge bg-primary text-white" id="batchProgressPct">0%</span>
                        </div>
                        <div class="progress" style="height: 10px; border-radius: 999px; background: rgba(59, 130, 246, 0.2);">
                            <div id="batchProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%; border-radius: 999px;"></div>
                        </div>
                        <div class="d-flex justify-content-between small text-secondary mt-1">
                            <span id="batchProgressDetails">Connecting to server...</span>
                            <span class="text-muted" style="font-size: 0.75rem;">Chunk size: 20 students</span>
                        </div>
                    </div>

                    <!-- Post-Apply Success Notification Box (Appears smoothly once applied) -->
                    <div id="batchSuccessCard" class="mt-3 p-3 rounded-3 border border-success-subtle bg-success-subtle" style="display: none;">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-success rounded-circle p-2 text-white">
                                    <i class="ti ti-check"></i>
                                </span>
                                <div>
                                    <strong class="text-success d-block" id="batchSuccessTitle">Passwords Applied Successfully!</strong>
                                    <span class="text-secondary small" id="batchSuccessDesc">Cohort credentials are initialized. You can now print slips or preview the spreadsheet.</span>
                                </div>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-purple rounded-pill px-3 text-white" id="btnBatchSuccessPrint" style="background: #7c3aed;">
                                    <i class="ti ti-printer me-1"></i> Print Slips
                                </button>
                                <button type="button" class="btn btn-sm btn-success rounded-pill px-3 text-white" id="btnBatchSuccessCsv">
                                    <i class="ti ti-file-spreadsheet me-1"></i> Export CSV
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Batch Guidance Panel -->
    <div class="col-lg-4">
        <div class="sc-card">
            <div class="sc-card-header">
                <h6 class="sc-card-title">
                    <i class="ti ti-help-circle text-info"></i> How Distribution Works
                </h6>
            </div>
            <div class="sc-card-body">
                <h6 class="fw-bold text-dark mb-2" style="font-size: 0.9rem;">1. Apply Passwords</h6>
                <p class="text-secondary small mb-3">
                    Select the target session, program, and class. Click <strong>Apply Passwords</strong> to securely hash and assign credentials to all matched students.
                </p>

                <h6 class="fw-bold text-dark mb-2" style="font-size: 0.9rem;">2. Interactive CSV Preview</h6>
                <p class="text-secondary small mb-3">
                    Click <strong>Export CSV</strong> to open the full interactive spreadsheet preview with quick search, copy to clipboard, and instant CSV file download.
                </p>

                <h6 class="fw-bold text-dark mb-2" style="font-size: 0.9rem;">3. Physical Distribution Slips</h6>
                <p class="text-secondary small mb-3">
                    Click <strong>Print Slips</strong> to generate tear-off orientation cards formatted for A4 paper with customizable 4, 6, 8, or 10 cards per sheet.
                </p>

                <div class="alert alert-warning py-2 px-3 small mb-0 rounded-3">
                    <i class="ti ti-alert-triangle me-1"></i>
                    <strong>Important:</strong> Performing a batch reset updates the hashed password for all matched students immediately.
                </div>
            </div>
        </div>
    </div>
    <div class="col-12" id="slipTrackingPanel">
        <div class="sc-card">
            <div class="sc-card-header flex-wrap gap-2">
                <h5 class="sc-card-title"><i class="ti ti-printer"></i> Credential Slip Distribution</h5>
                <button type="button" class="btn btn-outline-primary btn-sm rounded-pill" id="copyIdCardSlipStatus">
                    <i class="ti ti-copy me-1"></i> Same as ID Card
                </button>
            </div>
            <div class="sc-card-body">
                <p class="small text-secondary mb-3">Uses the session, program, class, section, and enrollment filters above. Older slips start Unmarked; check your paper records before marking them.</p>
                <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
                    <div class="flex-grow-1" style="max-width: 280px">
                        <label for="slipStatusFilter" class="sc-form-label">Slip status</label>
                        <select id="slipStatusFilter" class="sc-select">
                            <option value="">All students</option><option value="unmarked">Unmarked</option>
                            <option value="printed">Printed or delivered</option><option value="delivered">Delivered</option>
                        </select>
                    </div>
                    <button type="button" class="btn btn-primary" id="loadSlipRoster">Load students</button>
                </div>
                <div id="slipRoster" class="border rounded-3 overflow-auto d-none" style="max-height: 420px"></div>
                <div id="slipRosterActions" class="d-none flex-wrap gap-2 mt-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm slip-mark" data-status="unmarked">Mark unmarked</button>
                    <button type="button" class="btn btn-outline-primary btn-sm slip-mark" data-status="printed">Mark printed</button>
                    <button type="button" class="btn btn-outline-success btn-sm slip-mark" data-status="delivered">Mark delivered</button>
                    <button type="button" class="btn btn-primary btn-sm" id="printSelectedSlips">Print selected slips</button>
                </div>
            </div>
        </div>
    </div>
</div>
