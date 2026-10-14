<?php
/**
 * Tab 4: Credential Lookup & 1-Click Reset Partial
 */
?>
<div class="sc-card">
    <div class="sc-card-header flex-wrap gap-2">
        <h5 class="sc-card-title">
            <i class="ti ti-search"></i>
            <span>Student Credential Lookup &amp; Fast Reset</span>
        </h5>
        <div class="d-flex align-items-center gap-2">
            <span class="badge rounded-pill bg-light text-secondary" id="lookupCountBadge">
                Showing <?= count($initialStudents); ?> Students
            </span>
        </div>
    </div>
    <div class="sc-card-body">
        <!-- Live Search & Filter Bar -->
        <div class="d-flex align-items-center gap-2 mb-4 flex-wrap">
            <div class="sc-search-wrap">
                <i class="ti ti-search sc-search-icon"></i>
                <input type="text" class="form-control sc-search-input" id="lookupSearchInput"
                       placeholder="Search by name, roll no, phone, email, username, or class..." autocomplete="off">
            </div>
            <button type="button" class="btn sc-clear-btn" id="btnClearLookup">
                <i class="ti ti-backspace"></i>
                <span>Clear Filter</span>
            </button>
        </div>

        <!-- Student Credentials Table -->
        <div class="table-responsive border rounded-3">
            <table class="sc-table" id="scLookupTable">
                <thead>
                    <tr>
                        <th>Roll No</th>
                        <th>Student Name</th>
                        <th>Class &amp; Section</th>
                        <th>Portal Username</th>
                        <th>Account Status</th>
                        <th>Password Policy</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="lookupTableBody">
                    <?php if (empty($initialStudents)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="ti ti-search fs-2 opacity-50 d-block mb-2"></i>
                                <span>Search by name, roll no, phone, email, username, or class.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($initialStudents as $stu): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-light text-dark font-monospace fw-bold px-2 py-1">
                                        <?= htmlspecialchars($stu['roll_no'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td>
                                    <strong class="text-dark"><?= htmlspecialchars($stu['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <?php if (!empty($stu['phone'])): ?>
                                        <div class="text-secondary small" style="font-size: 0.75rem;"><?= htmlspecialchars($stu['phone'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($stu['email'])): ?>
                                        <div class="text-muted small text-truncate" style="font-size: 0.75rem; max-width: 240px;" title="<?= htmlspecialchars($stu['email'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="ti ti-mail me-1"></i><?= htmlspecialchars($stu['email'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($stu['class_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                                    <?php if (!empty($stu['section'])): ?>
                                        <span class="text-muted small ms-1">(<?= htmlspecialchars($stu['section'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-purple-subtle text-purple font-monospace px-2 py-1">
                                        <?= htmlspecialchars($stu['username'] ?: 'Not Provisioned', ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($stu['blocked'])): ?>
                                        <span class="sc-badge sc-badge-blocked">
                                            <i class="ti ti-ban"></i> Suspended
                                        </span>
                                    <?php elseif (($stu['status'] ?? '') === 'pending_payment'): ?>
                                        <span class="sc-badge sc-badge-warning">
                                            <i class="ti ti-clock"></i> Pending Payment
                                        </span>
                                    <?php else: ?>
                                        <span class="sc-badge sc-badge-active">
                                            <i class="ti ti-circle-check"></i> Active
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($stu['force_password_change'])): ?>
                                        <span class="badge bg-warning-subtle text-warning small px-2 py-1" title="Must change password on first login">
                                            <i class="ti ti-rotate-clockwise-2 me-1"></i> Change on 1st Login
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">Standard</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-primary btn-reset-pattern"
                                                data-id="<?= (int)$stu['id']; ?>"
                                                data-name="<?= htmlspecialchars($stu['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-roll="<?= htmlspecialchars($stu['roll_no'], ENT_QUOTES, 'UTF-8'); ?>"
                                                title="Reset to default institutional pattern">
                                            <i class="ti ti-rotate-2"></i> Default
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary btn-custom-pass"
                                                data-id="<?= (int)$stu['id']; ?>"
                                                data-name="<?= htmlspecialchars($stu['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-roll="<?= htmlspecialchars($stu['roll_no'], ENT_QUOTES, 'UTF-8'); ?>"
                                                title="Set custom password">
                                            <i class="ti ti-edit"></i>
                                        </button>
                                        <a href="<?= htmlspecialchars(getAppBaseUrl()); ?>print-credential-slips?student_id=<?= (int)$stu['id']; ?>"
                                           target="_blank" class="btn btn-outline-secondary" title="Print admission credential slip">
                                            <i class="ti ti-printer"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: Single Student Custom Password Reset -->
<div class="modal fade" id="modalSingleReset" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">
                    <i class="ti ti-key text-primary me-2"></i>Set Student Password
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formSingleReset">
                <input type="hidden" name="action" value="single_reset">
                <input type="hidden" name="student_id" id="sr_student_id" value="0">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                
                <div class="modal-body p-4">
                    <p class="text-secondary small mb-3">
                        Configuring credentials for <strong id="sr_student_name" class="text-dark"></strong>
                        (Roll: <span id="sr_student_roll" class="font-monospace"></span>)
                    </p>

                    <div class="mb-3">
                        <label class="sc-form-label" for="sr_custom_password">New Password</label>
                        <div class="input-group">
                            <input type="text" class="form-control sc-input font-monospace" id="sr_custom_password" name="custom_password"
                                   placeholder="Enter new password (min <?= (int)$settings['min_password_length']; ?> chars)" required>
                            <button type="button" class="btn btn-outline-secondary" id="btnGenerateRandom">
                                <i class="ti ti-wand"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="sr_use_pattern" name="use_pattern" value="1">
                        <label class="form-check-label small text-secondary" for="sr_use_pattern">
                            Or check this box to use the institutional default pattern (<code><?= htmlspecialchars($settings['password_pattern'], ENT_QUOTES, 'UTF-8'); ?></code>)
                        </label>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4" id="btnSubmitSingleReset">
                        <i class="ti ti-check me-1"></i> Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Fast Credential Result / Copy -->
<div class="modal fade" id="modalCredentialSuccess" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom bg-success-subtle">
                <h5 class="modal-title fw-bold text-success">
                    <i class="ti ti-circle-check me-2"></i>Credentials Ready
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-secondary small mb-3" id="csMessage">Student credentials updated successfully.</p>

                <div class="p-3 bg-light rounded-3 border text-start mb-3">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary small">Student Name:</span>
                        <strong class="text-dark small" id="csName">-</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary small">Roll Number:</span>
                        <strong class="text-dark small font-monospace" id="csRoll">-</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary small">Portal Username:</span>
                        <strong class="text-primary font-monospace" id="csUsername">-</strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="text-secondary small">Password:</span>
                        <div class="d-flex align-items-center gap-2">
                            <span class="font-monospace fw-bold text-dark fs-6" id="csPassword">-</span>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" id="btnCopyPassword" title="Copy to clipboard">
                                <i class="ti ti-copy"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top bg-light justify-content-between">
                <a href="#" target="_blank" class="btn btn-outline-secondary rounded-pill" id="btnCsPrintSlip">
                    <i class="ti ti-printer me-1"></i> Print Slip
                </a>
                <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>
