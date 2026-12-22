<?php
/**
 * Tab 3: Batch Operations & Printable Slips Partial
 */
?>
<form id="scBatchForm" method="POST" action="student_credential_settings.php">
    <input type="hidden" name="action" value="batch_reset">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="download_csv" id="batchDownloadCsv" value="0">
    <div class="sc-batch-grid">
        <section class="sc-card" aria-labelledby="scSelectionTitle">
            <div class="sc-card-header">
                <h3 class="sc-card-title" id="scSelectionTitle"><i class="ti ti-users-group"></i>Select students</h3>
            </div>
            <div class="sc-card-body">
            <div class="sc-selection">
                <div class="sc-field">
                    <label class="sc-form-label" for="batch_session_id">Academic Session</label>
                    <select class="sc-select" id="batch_session_id" name="session_id">
                        <option value="">All Sessions</option>
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?= (int)$s['id']; ?>" <?= !empty($s['is_active']) ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($s['session_name'], ENT_QUOTES, 'UTF-8'); ?><?= !empty($s['is_active']) ? ' (Active)' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sc-field">
                    <label class="sc-form-label" for="batch_technology_id">Technology / Program</label>
                    <select class="sc-select" id="batch_technology_id" name="technology_id">
                        <option value="">All Technologies</option>
                        <?php foreach ($technologies as $t): ?>
                            <option value="<?= (int)$t['id']; ?>">
                                <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($t['code'] ?? 'GEN', ENT_QUOTES, 'UTF-8'); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sc-field">
                    <label class="sc-form-label" for="batch_class_name">Class / Year</label>
                    <select class="sc-select" id="batch_class_name" name="class_name">
                        <option value="">All Classes</option>
                        <?php foreach ($classList as $cls): ?>
                            <option value="<?= htmlspecialchars($cls, ENT_QUOTES, 'UTF-8'); ?>">
                                <?= htmlspecialchars($cls, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sc-field">
                    <label class="sc-form-label" for="batch_section">Section</label>
                    <select class="sc-select" id="batch_section" name="section">
                        <option value="">All Sections</option>
                        <?php foreach ($sectionList as $sec): ?>
                            <option value="<?= htmlspecialchars($sec, ENT_QUOTES, 'UTF-8'); ?>">
                                Section <?= htmlspecialchars($sec, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sc-field">
                    <label class="sc-form-label" for="batch_status">Enrollment Status</label>
                    <select class="sc-select" id="batch_status" name="status">
                        <option value="" selected>Active &amp; Pending Payment</option>
                        <option value="active">Active Students Only</option>
                        <option value="pending_payment">Pending Payment Only</option>
                        <option value="all">All Enrolled (Including Inactive / Suspended)</option>
                    </select>
                </div>
            </div>
            <!-- Pre-Reset Live Cohort Summary & Large Cohort Warning -->
            <div id="batchCohortBanner" role="status" class="sc-match-summary" style="display: none;">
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
            </div>
        </section>
        <section class="sc-card" aria-labelledby="scPasswordTitle">
            <div class="sc-card-header">
                <h3 class="sc-card-title" id="scPasswordTitle"><i class="ti ti-key"></i>Password options</h3>
            </div>
            <div class="sc-card-body">
            <!-- Uninitialized Credentials Filter Switch -->
            <div class="sc-scope">
                <div class="form-check form-switch d-flex align-items-center gap-2 mb-1">
                    <input class="form-check-input" type="checkbox" role="switch" id="batch_uninitialized_only" name="uninitialized_only" value="1" style="cursor: pointer;">
                    <label class="form-check-label fw-semibold text-dark mb-0" for="batch_uninitialized_only" style="cursor: pointer;">
                        Only students without credentials
                    </label>
                </div>
                <div class="sc-form-hint ms-4">
                    Skip students who already have a password.
                </div>
            </div>
                <label class="sc-form-label" for="batch_override_password">Custom password <span class="text-secondary">(optional)</span></label>
                <input type="text" class="sc-input" id="batch_override_password" name="override_password"
                       placeholder="Default: <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $settings['password_pattern'])), ENT_QUOTES, 'UTF-8') ?>" aria-describedby="scOverrideHint">
                <p class="sc-form-hint" id="scOverrideHint">Leave blank to use the default rule. A custom password applies to every selected student.</p>
            <!-- Action Buttons -->
            <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center pt-3 border-top">
                <!-- Primary Action -->
                <button type="button" class="btn btn-primary sc-apply" id="btnBatchResetOnly">
                    <i class="ti ti-key me-1"></i> Apply Passwords
                </button>
            </div>
            </div>
        </section>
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

<section id="slipTrackingPanel" class="sc-card sc-card-body" aria-labelledby="slipTrackingTitle">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h6 class="sc-card-title" id="slipTrackingTitle"><i class="ti ti-printer me-1"></i> Printable slips</h6>
        <button type="button" class="btn btn-outline-primary btn-sm rounded-pill" id="copyIdCardSlipStatus">
            <i class="ti ti-copy me-1"></i> Same as ID Card
        </button>
    </div>
    <p class="small text-secondary mb-3">Uses the student filters above. Printing leaves passwords unchanged. Check paper records before marking older slips.</p>
    <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <div class="flex-grow-1 sc-slip-filter">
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
</section>
