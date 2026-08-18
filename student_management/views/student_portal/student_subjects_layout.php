<?php
/**
 * ScholarAIMS - Student Subjects View Presentation Layout Shell
 * Extracted View Partial (Step 61)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="student-subjects-page">
<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2 subject-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
            <?php if ($section): ?>
                <i class="fas fa-chevron-right mx-2 subject-breadcrumb-icon"></i> Section <?php echo htmlspecialchars($section); ?>
            <?php endif; ?>
            <i class="fas fa-chevron-right mx-2 subject-breadcrumb-icon"></i> Subjects
        </div>
    </div>
</div>

<div class="row">
    <?php if(empty($subjects)): ?>
        <div class="col-12 grid-margin stretch-card">
            <div class="card">
                <div class="card-body text-center">
                    <h4 class="card-title text-muted opacity-50">No Subjects Found</h4>
                    <p><?php echo $class_name ? "No subjects are currently listed for your class." : "You have not been assigned to a class yet."; ?></p>
                </div>
            </div>
        </div>
    <?php else: ?>
        <?php foreach($subjects as $sub): 
            $colors = ['primary', 'success', 'warning', 'info', 'danger'];
            $colorIndex = crc32($sub['subject_name']) % count($colors);
            $color = $colors[$colorIndex];
        ?>
        <div class="col-md-4 grid-margin stretch-card">
            <div class="card card-<?php echo $color; ?>">
                 <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                             <div class="icon-box bg-<?php echo $color; ?> bg-opacity-10 text-<?php echo $color; ?> rounded-circle d-flex align-items-center justify-content-center subject-icon-box">
                                <span class="h4 mb-0 font-weight-bold"><?php echo strtoupper(substr($sub['subject_name'], 0, 1)); ?></span>
                             </div>
                             <div class="badge badge-outline-<?php echo $color; ?>">Active</div>
                        </div>
                        <h4 class="card-title mb-2"><?php echo htmlspecialchars($sub['subject_name']); ?></h4>
                        <div class="d-flex align-items-center gap-2">
                           <p class="text-muted mb-0">Class <?php echo htmlspecialchars($sub['class_name']); ?></p>
                           <?php if (!empty($sub['section'])): ?>
                               <span class="badge bg-info bg-opacity-10 text-info border-info border-opacity-25 rounded-pill px-2 subject-section-badge">
                                   Sec <?php echo htmlspecialchars($sub['section']); ?>
                               </span>
                           <?php endif; ?>
                        </div>
                    </div>
                 </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</div>
