<?php
/**
 * Student Bulk Promotion & Graduation Modal View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Promote Modal -->
<div class="modal fade student-action-modal" id="promoteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                     <h5 class="modal-title"><i class="fas fa-level-up-alt"></i>Advanced Promotion</h5>
                     <button type="button" id="btnPromotionHistory" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold ms-sm-2">
                         <i class="fas fa-history me-1"></i> Logs
                     </button>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="promoteForm">
                    <input type="hidden" name="action" value="bulk_promote">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                    <div id="promoteIdsContainer"></div>

                    <!-- Action Type Toggle -->
                    <div class="mb-4">
                        <label class="form-label small text-muted fw-bold mb-2">Action Type</label>
                        <div class="promotion-mode-group" role="group" id="actionTypeContainer">
                            <input type="radio" class="btn-check" name="promote_type" id="typePromote" value="promote" checked>
                            <label class="btn btn-outline-success flex-fill rounded-pill border-0 shadow-sm fw-bold py-2 promote-active-success" for="typePromote">
                                Promote to Class
                            </label>

                            <input type="radio" class="btn-check" name="promote_type" id="typeGraduate" value="graduate">
                            <label class="btn btn-outline-primary flex-fill rounded-pill border shadow-sm fw-bold py-2" for="typeGraduate">
                                Mark as Alumni
                            </label>
                            
                            <input type="radio" class="btn-check" name="promote_type" id="typeReadmit" value="readmit">
                            <label class="btn btn-outline-warning flex-fill rounded-pill border shadow-sm fw-bold py-2" for="typeReadmit">
                                Re-Admit
                            </label>
                        </div>
                    </div>

                    <!-- Promote Fields -->
                    <div id="promoteFields">
                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label class="form-label small text-muted fw-bold">Target Class</label>
                                <select class="form-select rounded-pill border-light bg-light py-2" name="promote_class" id="promoteClassInput">
                                    <option value="">-- Choose Class --</option>
                                    <?php foreach ($classes as $c) echo "<option value='" . htmlspecialchars($c) . "'>" . htmlspecialchars($c) . "</option>"; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small text-muted fw-bold">Target Section</label>
                                <select class="form-select rounded-pill border-light bg-light py-2" name="promote_section">
                                    <option value="">No Section</option>
                                    <?php foreach ($sections as $s) echo "<option value='" . htmlspecialchars($s) . "'>" . htmlspecialchars($s) . "</option>"; ?>
                                    <option value="A">Section A</option>
                                    <option value="B">Section B</option>
                                    <option value="C">Section C</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small text-muted fw-bold">Target Session <span class="badge bg-soft-info text-info border-0 ms-1 small">Vital</span></label>
                            <select class="form-select rounded-pill border-light bg-light py-2" name="target_session" required>
                                <?php if ($institution['active_session_id'] == -1): ?>
                                    <option value="-1">All Time (Default)</option>
                                <?php else: ?>
                                    <option value="<?php echo $institution['active_session_id']; ?>">Keep Current Session (<?php echo htmlspecialchars($institution['active_session'] ?? 'Active'); ?>)</option>
                                <?php endif; ?>
                                <optgroup label="Move to Specific Session">
                                    <?php foreach ($sessions as $sess): ?>
                                        <?php if($sess['id'] != $institution['active_session_id']): ?>
                                            <option value="<?php echo $sess['id']; ?>">
                                                <?php echo htmlspecialchars($sess['name']); ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                            <div class="form-text small text-muted"><i class="fas fa-info-circle me-1"></i> Promotion usually involves moving to the <strong>next</strong> session.</div>
                        </div>
                    </div>
                    
                    <!-- Graduate Alert -->
                    <div class="alert alert-light border small text-muted d-none mt-3 rounded-3" id="graduateAlert">
                        <i class="fas fa-info-circle me-1 text-primary"></i> Students will be moved to <strong>Alumni</strong> list.
                    </div>

                    <!-- Submit Button -->
                    <div class="d-grid mt-4">
                        <button type="submit" class="btn btn-success btn-pill-strong shadow-sm btn-success-fixed">
                            Confirm Action
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
