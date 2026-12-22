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
            <i class="ti ti-route" aria-hidden="true"></i>
            <span>Destination</span>
        </h5>
    </div>
    <div class="pm-card-body">
        <form id="targetConfigForm" onsubmit="return false;">
            <!-- Target Session -->
            <div class="mb-3" id="targetSessionGroup">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <label class="pm-form-label mb-0" for="targetSession">
                        Target Academic Session
                    </label>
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
                        <strong class="d-block text-dark">Graduation</strong>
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
                        <strong class="d-block text-dark">Readmission</strong>
                        Restores graduated, archived, or inactive students back into an active class and section within the chosen academic session.
                    </div>
                </div>
            </div>
        </form>
        <div class="pm-preview">
            <!-- Transition Flow Display -->
            <div class="pm-transition-flow" id="summaryTransitionFlow">
                <span class="pm-transition-pill" id="summaryFromBadge">Source Pool</span>
                <span class="pm-transition-arrow"><i class="ti ti-arrow-right"></i></span>
                <span class="pm-transition-pill pm-transition-target" id="summaryToBadge">Select Target Class</span>
            </div>

            <!-- Session Transition Badge -->
            <div class="small text-secondary" id="summarySessionBadge">
                Session: Current
            </div>
        </div>
    </div>
</div>
