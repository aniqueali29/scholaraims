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
                <span class="badge rounded-pill bg-purple-subtle text-purple fw-semibold px-3 py-1">
                    Cohort Distribution
                </span>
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
                                <option value="active" selected>Active Students</option>
                                <option value="pending_payment">Pending Payment</option>
                                <option value="">All Enrolled</option>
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

                    <!-- Action Buttons -->
                    <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-3" id="btnBatchPrintCurrent" title="Print slips for matched students without modifying existing passwords">
                            <i class="ti ti-printer me-1"></i> Print Slips (Current)
                        </button>
                        <button type="button" class="btn btn-outline-purple rounded-pill px-3" id="btnBatchResetAndPrint" style="border-color: #8b5cf6; color: #7c3aed;">
                            <i class="ti ti-refresh-dot me-1"></i> Reset &amp; Print Slips
                        </button>
                        <button type="button" class="btn btn-outline-primary rounded-pill px-3" id="btnBatchDownloadCsv">
                            <i class="ti ti-file-spreadsheet me-1"></i> Reset &amp; Download CSV
                        </button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4" id="btnBatchResetOnly">
                            <i class="ti ti-refresh me-1"></i> Apply Passwords
                        </button>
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
                <h6 class="fw-bold text-dark mb-2" style="font-size: 0.9rem;">1. Beginning of Academic Year</h6>
                <p class="text-secondary small mb-3">
                    Filter by the incoming Class and Section (e.g. <em>1st Year, Sec A</em>), then click <strong>Print Distribution Slips</strong> to generate physical credential cards formatted 4-per-page for student orientation.
                </p>

                <h6 class="fw-bold text-dark mb-2" style="font-size: 0.9rem;">2. Class Teacher Roster</h6>
                <p class="text-secondary small mb-3">
                    Click <strong>Reset &amp; Download CSV Roster</strong> to obtain a master spreadsheet containing Student Names, Roll Numbers, Usernames, and Initial Passwords for class records.
                </p>

                <div class="alert alert-warning py-2 px-3 small mb-0 rounded-3">
                    <i class="ti ti-alert-triangle me-1"></i>
                    <strong>Important:</strong> Performing a batch reset updates the hashed password for all matched students immediately.
                </div>
            </div>
        </div>
    </div>
</div>
