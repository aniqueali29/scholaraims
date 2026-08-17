<?php
/**
 * Student 360 Profile - Header Summary Partial
 * Displays student name, roll number, class/section metadata, and print trigger.
 */
?>
<div class="row align-items-center mb-4">
    <div class="col-md-8">
        <h2 class="glass-header mb-0">
            <?= htmlspecialchars($student['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
        </h2>
        <div class="d-flex align-items-center gap-3 mt-2">
            <span class="badge bg-primary text-white rounded-pill px-3 shadow-sm">
                Roll #<?= htmlspecialchars($student['roll_no'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <span class="small fw-bold text-dark"><i class="fas fa-layer-group me-1 text-secondary"></i> Class <?= htmlspecialchars($student['class_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
            <span class="small fw-bold text-dark"><i class="fas fa-users-rectangle me-1 text-secondary"></i> Section <?= htmlspecialchars($student['section'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    </div>
    <div class="col-md-4 text-md-end mt-3 mt-md-0">
        <button data-student-modal-action="print" class="btn print-btn rounded-pill px-4 me-2">
            <i class="fas fa-print me-2"></i>Print Report
        </button>
    </div>
</div>
