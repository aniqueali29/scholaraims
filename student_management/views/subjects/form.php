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
        <form method="POST" class="js-add-subject-form">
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
