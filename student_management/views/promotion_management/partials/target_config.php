<?php
/**
 * Promotion Management - Target Configuration Partial
 * Authoritative target class and section controls tied to Classes & Sections.
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="pm-card h-100">
    <div class="pm-card-header">
        <h5 class="pm-card-title">
            <span class="badge bg-success text-white rounded-pill px-2 py-1 me-1">Step 2</span>
            <span>Target Destination (Action & Placement)</span>
        </h5>
        <span class="badge bg-light text-secondary border">Academic Destination</span>
    </div>
    <div class="pm-card-body">
        <form id="targetConfigForm" onsubmit="return false;">
            <!-- Action Type Selection -->
            <div class="mb-3">
                <label class="pm-form-label">Action Type</label>
                <div class="pm-mode-selector" id="actionTypeSelector" role="group">
                    <button type="button" class="pm-mode-btn active" data-action="promote" id="modeBtnPromote">
                        <i class="ti ti-arrow-up-circle"></i>
                        <span>Promote to Class</span>
                    </button>
                    <button type="button" class="pm-mode-btn" data-action="graduate" id="modeBtnGraduate">
                        <i class="ti ti-certificate"></i>
                        <span>Mark as Alumni</span>
                    </button>
                    <button type="button" class="pm-mode-btn" data-action="readmit" id="modeBtnReadmit">
                        <i class="ti ti-rotate"></i>
                        <span>Re-Admit</span>
                    </button>
                </div>
            </div>

            <!-- Target Session -->
            <div class="mb-3" id="targetSessionGroup">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <label class="pm-form-label mb-0" for="targetSession">
                        Target Academic Session
                    </label>
                    <span class="badge bg-soft-info text-info border-0 px-2 py-0 small">Vital</span>
                </div>
                <select class="form-select pm-select w-100" id="targetSession" name="target_session" required>
                    <option value="">-- Choose Target Session --</option>
                    <?php foreach ($targetOptions['sessions'] as $sess): ?>
                        <?php $isAct = ($sess['id'] == $targetOptions['active_session_id']); ?>
                        <option value="<?= (int)$sess['id'] ?>" <?= $isAct ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sess['name'], ENT_QUOTES, 'UTF-8') ?>
                            <?= $sess['is_active'] ? ' (Current Active)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text text-muted small mt-1">
                    <i class="ti ti-info-circle me-1"></i>Promotion normally moves students to the upcoming academic session.
                </div>
            </div>

            <!-- Target Class & Section Controls (for Promote / Re-Admit) -->
            <div id="targetClassSectionFields">
                <div class="row g-3">
                    <!-- Target Class -->
                    <div class="col-md-6">
                        <label class="pm-form-label" for="targetClass">
                            Target Class <span class="text-danger">*</span>
                        </label>
                        <select class="form-select pm-select w-100" id="targetClass" name="target_class">
                            <option value="">-- Choose Class --</option>
                            <?php foreach ($targetOptions['classes'] as $cls): ?>
                                <option value="<?= htmlspecialchars($cls, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($cls, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text text-muted small mt-1">
                            Configured in Classes &amp; Sections.
                        </div>
                    </div>

                    <!-- Target Section (Dynamically updated via JS) -->
                    <div class="col-md-6">
                        <label class="pm-form-label" for="targetSection">
                            Target Section
                        </label>
                        <select class="form-select pm-select w-100" id="targetSection" name="target_section">
                            <option value="">-- Select Target Class First --</option>
                        </select>
                        <div class="form-text text-muted small mt-1" id="targetSectionHelp">
                            Configured sections for selected class.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Alumni Notice Box (Shown when Graduate / Alumni mode active) -->
            <div class="pm-info-box pm-info-alumni d-none mt-3" id="alumniNoticeBox">
                <div class="d-flex align-items-start gap-2">
                    <i class="ti ti-school text-primary fs-5 mt-1"></i>
                    <div>
                        <strong class="d-block text-dark">Alumni Archival Workflow</strong>
                        Selected students will be transitioned to <strong>Graduated</strong> lifecycle status and placed in the permanent Alumni directory. No target class or section is required.
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-5">
                        <label class="pm-form-label" for="completionDate">Completion date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control pm-select" id="completionDate" value="<?= htmlspecialchars((new DateTimeImmutable('now', $inst_tz))->format('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" max="<?= htmlspecialchars((new DateTimeImmutable('now', $inst_tz))->format('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-7">
                        <label class="pm-form-label" for="completionRemarks">Graduation remarks</label>
                        <input type="text" class="form-control pm-select" id="completionRemarks" maxlength="500" placeholder="Course completed / graduated">
                    </div>
                </div>
            </div>

            <!-- Re-admission Notice Box -->
            <div class="pm-info-box pm-info-readmit d-none mt-3" id="readmitNoticeBox">
                <div class="d-flex align-items-start gap-2">
                    <i class="ti ti-rotate text-warning fs-5 mt-1"></i>
                    <div>
                        <strong class="d-block text-dark">Student Re-Admission Workflow</strong>
                        Restores graduated, archived, or inactive students back into an active class and section within the chosen academic session.
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
