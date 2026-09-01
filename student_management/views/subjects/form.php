<?php
/**
 * ScholarAIMS - Subjects Module: Add Subject Form Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="col-md-4">
    <div class="glass-panel h-100">
        <h5 class="fw-bold mb-3 text-dark"><i class="fas fa-plus-circle me-2 text-primary"></i>Add Subject</h5>
        <form method="POST" class="js-add-subject-form" data-ajax-self>
            <input type="hidden" name="action" value="add_subject">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            
            <div class="mb-3">
                <label class="form-label small fw-bold text-muted">Class Name</label>
                <select name="class_name" class="form-select rounded-pill bg-light border-0" required>
                    <option value="" selected disabled>Select Class</option>
                    <?php foreach ($all_classes as $c): ?>
                        <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-bold text-muted">Section (Optional)</label>
                <select name="section" id="sectionSelect" class="form-select rounded-pill bg-light border-0">
                    <option value="">-- No Section --</option>
                    <?php foreach ($all_sections as $s): ?>
                        <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'style="display:none;"' : ''; ?>>
                <label class="form-label-pro small">Technology / Program</label>
                <select class="form-select rounded-pill" name="technology_id" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? '' : 'required'; ?>>
                    <?php if (!$is_restricted_role): ?>
                        <option value="">-- Optional Technology --</option>
                    <?php endif; ?>
                    <?php foreach ($all_technologies as $tech): ?>
                        <option value="<?php echo (int)$tech['id']; ?>"><?php echo htmlspecialchars($tech['tech_name']); ?> (<?php echo htmlspecialchars($tech['dept_name']); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?>
                <input type="hidden" name="technology_id" value="<?php echo (int)($user_tech_ids[0] ?? 0); ?>">
            <?php endif; ?>

            <div class="mb-4">
                <label class="form-label small fw-bold text-muted">Subject Name</label>
                <input type="text" name="subject_name" class="form-control rounded-pill bg-light border-0" required placeholder="e.g. Mathematics">
            </div>

            <div class="mb-4">
                <label class="form-label small fw-bold text-muted">Subject Code <span class="fw-normal">(Optional)</span></label>
                <input type="text" name="code" class="form-control rounded-pill bg-light border-0 text-uppercase" maxlength="20" pattern="[A-Za-z0-9-]+" placeholder="e.g. MATH-101">
                <div class="form-text small">Letters, numbers, and hyphens only.</div>
            </div>

            <div class="row g-2 mb-4">
                <div class="col-12">
                    <label class="form-label small fw-bold text-muted">Subject Type</label>
                    <select name="subject_type" class="form-select rounded-pill bg-light border-0">
                        <option value="theory">Theory</option>
                        <option value="practical">Practical</option>
                        <option value="both">Theory &amp; Practical</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-bold text-muted">Credit Hours</label>
                    <input type="number" name="credit_hours" class="form-control rounded-pill bg-light border-0" min="1" max="20" step="1" placeholder="e.g. 3">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-bold text-muted">Weekly Periods</label>
                    <input type="number" name="weekly_periods" class="form-control rounded-pill bg-light border-0" min="1" max="30" step="1" placeholder="e.g. 4">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-bold text-muted">Assigned Teacher <span class="fw-normal">(Optional)</span></label>
                    <select name="teacher_id" class="form-select rounded-pill bg-light border-0"><option value="">Unassigned</option><?php foreach ($subject_teachers as $teacher): ?><option value="<?php echo (int)$teacher['id']; ?>"><?php echo htmlspecialchars($teacher['name']); ?></option><?php endforeach; ?></select>
                </div>
            </div>
            
            <button type="submit" class="btn btn-primary w-100 rounded-pill shadow-sm fw-bold">
                <i class="fas fa-plus me-1"></i> Add Subject
            </button>
            <p class="text-muted small mt-3 mb-0 text-center">
                <i class="fas fa-magic text-primary me-1"></i>
                Subjects are <strong>automatically scheduled</strong> across the week (8 AM - 4 PM). You can adjust them in the Timetable module.
            </p>
        </form>
    </div>
</div>
