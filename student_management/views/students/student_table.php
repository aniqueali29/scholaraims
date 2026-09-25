<?php
/**
 * Student Grid / Table & Pagination View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>

<!-- Students Grid -->
<?php if (empty($students)): ?>
    <div class="text-center py-5 glass-panel">
        <div class="opacity-25 mb-3">
            <i class="fas fa-user-graduate fa-4x"></i>
        </div>
        <h4 class="text-muted">No students found</h4>
        <p class="text-secondary">Get started by adding a new student.</p>
        <?php if (!empty($can_add_students)): ?>
        <a href="student_create.php" class="btn btn-primary rounded-pill mt-2 js-btn-load-module" data-module="student_create.php">
            <i class="fas fa-plus me-2"></i>Add Student
        </a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="student-results-wrap" id="studentResultsWrap">
        <div class="students-list-header" id="studentsListHeader" aria-hidden="true">
            <span class="list-head-student">Student</span>
            <span>Roll No. / Status</span>
            <span>Account / Class</span>
            <span>Concession</span>
            <span class="text-end">Actions</span>
        </div>
    <div class="row g-3" id="studentsGrid" data-layout="card">
        <?php foreach ($students as $student): ?>
            <?php
                $displayRoll = $student['admission_roll'] ?? $student['roll_no'] ?? '';
                $displayClass = $student['session_class_name'] ?? $student['class_name'] ?? '-';
                $displaySection = $student['session_section'] ?? $student['section'] ?? '-';
            ?>
            <div class="col-md-6 col-lg-4 student-item" data-name="<?php echo strtolower($student['name']); ?>" data-roll="<?php echo strtolower($displayRoll); ?>">
                <div class="student-card">
                    <div class="form-check card-checkbox">
                        <input class="form-check-input student-checkbox" type="checkbox" name="selected_students[]" value="<?php echo $student['id']; ?>">
                    </div>

                    <div class="d-flex align-items-start student-card-main">
                        <div class="student-avatar-wrap flex-shrink-0 me-3 position-relative">
                            <?php
                                $imageFile = basename((string)($student['student_image'] ?? ''));
                                $img_p = ($imageFile !== '' && !in_array($imageFile, ['placeholder.png', 'student_default.png'], true) && class_exists('AttachmentService') && AttachmentService::resolveFilePath($imageFile))
                                    ? (function_exists('getAppBaseUrl') ? getAppBaseUrl() : '../') . "attachment/" . rawurlencode($imageFile)
                                    : "assets/img/student_default.png";
                            ?>
                            <img src="<?php echo htmlspecialchars($img_p, ENT_QUOTES, 'UTF-8'); ?>" class="student-avatar-img shadow-sm" alt="Student" loading="lazy" decoding="async">
                        </div>
                        <div class="flex-grow-1 overflow-hidden student-details">

                            <h6 class="student-name text-truncate" title="<?php echo htmlspecialchars(ucwords(strtolower($student['name'])), ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars(ucwords(strtolower($student['name'])), ENT_QUOTES, 'UTF-8'); ?>
                            </h6>

                            <!-- Badges Row -->
                            <div class="d-flex align-items-center gap-2 mb-3 student-badges">
                                <span class="badge-pro badge-pro-blue">
                                    <?php echo htmlspecialchars($displayRoll); ?>
                                </span>
                                 <?php
                                     $admStatus = strtolower($student['admission_status'] ?? $student['status'] ?? 'active');
                                 ?>
                                 <?php if ($admStatus === 'frozen'): ?>
                                     <span class="badge-pro" style="background:#e0f2fe;color:#0284c7;border:1px solid #7dd3fc;"><i class="fas fa-snowflake me-1"></i>FROZEN</span>
                                 <?php elseif ($admStatus === 'cancelled'): ?>
                                     <span class="badge-pro badge-pro-red"><i class="fas fa-times-circle me-1"></i>CANCELLED</span>
                                 <?php elseif ($admStatus === 'dropped_out'): ?>
                                     <span class="badge-pro badge-pro-gold"><i class="fas fa-user-minus me-1"></i>DROPPED OUT</span>
                                 <?php elseif ($admStatus === 'completed'): ?>
                                     <span class="badge-pro" style="background:#f3e8ff;color:#7e22ce;border:1px solid #d8b4fe;"><i class="fas fa-user-graduate me-1"></i>COMPLETED</span>
                                 <?php elseif ($admStatus === 'transferred'): ?>
                                     <span class="badge-pro" style="background:#e0e7ff;color:#4338ca;border:1px solid #a5b4fc;"><i class="fas fa-exchange-alt me-1"></i>TRANSFERRED</span>
                                 <?php elseif ($admStatus === 're_admitted'): ?>
                                     <span class="badge-pro" style="background:#ccfbf1;color:#0f766e;border:1px solid #5eead4;"><i class="fas fa-redo me-1"></i>RE-ADMITTED</span>
                                 <?php elseif (($student['status'] ?? 'active') === 'pending_payment'): ?>
                                     <span class="badge-pro badge-pro-gold">PENDING PAYMENT</span>
                                 <?php elseif (($student['status'] ?? 'active') === 'suspended'): ?>
                                     <span class="badge-pro badge-pro-red">SUSPENDED</span>
                                 <?php else: ?>
                                     <span class="badge-pro badge-pro-green">ACTIVE</span>
                                 <?php endif; ?>
                            </div>

                            <div class="student-concession">
                            <?php
                                $concessionType = $student['concession_type'] ?? 'None';
                                $concessionBadges = [
                                    'Half'         => ['label' => 'HF - Half Freeship',    'style' => 'background:#fef9c3;color:#854d0e;border:1px solid #fde047;'],
                                    'Quarter'      => ['label' => 'QF - Quarter Freeship', 'style' => 'background:#fffbeb;color:#b45309;border:1px solid #fcd34d;'],
                                    'Full'         => ['label' => 'FF - Full Freeship',    'style' => 'background:#dcfce7;color:#166534;border:1px solid #86efac;'],
                                    'Re-Adm'       => ['label' => 'Re-Adm',               'style' => 'background:#e0e7ff;color:#4338ca;border:1px solid #a5b4fc;'],
                                    'Custom/Legacy'=> ['label' => 'Custom',               'style' => 'background:#f3f4f6;color:#374151;border:1px solid #d1d5db;'],
                                ];
                                if (!empty($concessionBadges[$concessionType])):
                                    $cb = $concessionBadges[$concessionType];
                            ?>
                            <div class="mb-2">
                                <span class="badge-pro" style="<?= htmlspecialchars($cb['style'], ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-tag me-1"></i><?= htmlspecialchars($cb['label'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <?php endif; ?>
                            </div>

                            <!-- Unified Info Pill -->
                            <div class="d-flex gap-2 mb-3 student-info">
                                <div class="info-pill">
                                 <div class="meta-text" title="Username">
                                    <i class="fas fa-user-circle"></i>
                                    <?php echo htmlspecialchars($student['username'] ?? '-'); ?>
                                 </div>
                                    <i class="fas fa-graduation-cap"></i>
                                    <?php echo htmlspecialchars($displayClass); ?>
                                    <span class="text-muted mx-1">&bull;</span>
                                    Sec <?php echo htmlspecialchars($displaySection); ?>
                                </div>
                            </div>

                             <div class="d-flex gap-1 justify-content-end student-actions">
                                 <?php if (!empty($student['admission_id'])): ?>
                                 <button type="button" class="card-action-btn js-btn-lifecycle text-primary"
                                     data-student-id="<?php echo htmlspecialchars($student['id']); ?>"
                                     data-student-name="<?php echo htmlspecialchars($student['name'], ENT_QUOTES); ?>"
                                     data-admission-id="<?php echo htmlspecialchars($student['admission_id'] ?? ''); ?>"
                                     data-admission-status="<?php echo htmlspecialchars($admStatus); ?>"
                                     title="Admission Lifecycle Actions">
                                     <i class="fas fa-history"></i>
                                 </button>
                                 <?php endif; ?>
                                 <button type="button" class="card-action-btn js-btn-edit-student"
                                     data-id="<?php echo htmlspecialchars($student['id']); ?>"
                                     data-roll="<?php echo htmlspecialchars($student['roll_no']); ?>"
                                     data-name="<?php echo htmlspecialchars($student['name']); ?>"
                                     data-father="<?php echo htmlspecialchars($student['father_name'] ?? ''); ?>"
                                     data-father_cnic="<?php echo htmlspecialchars($student['father_cnic'] ?? ''); ?>"
                                     data-father_profession="<?php echo htmlspecialchars($student['father_profession'] ?? ''); ?>"
                                     data-gender="<?php echo htmlspecialchars($student['gender'] ?? ''); ?>"
                                     data-dob="<?php echo htmlspecialchars($student['dob'] ?? ''); ?>"
                                     data-address="<?php echo htmlspecialchars($student['address'] ?? ''); ?>"
                                     data-nationality="<?php echo htmlspecialchars($student['nationality'] ?? ''); ?>"
                                     data-place_of_birth="<?php echo htmlspecialchars($student['place_of_birth'] ?? ''); ?>"
                                     data-permanent_address="<?php echo htmlspecialchars($student['permanent_address'] ?? ''); ?>"
                                     data-domicile_province="<?php echo htmlspecialchars($student['domicile_province'] ?? ''); ?>"
                                     data-domicile_district="<?php echo htmlspecialchars($student['domicile_district'] ?? ''); ?>"
                                     data-domicile_town="<?php echo htmlspecialchars($student['domicile_town'] ?? ''); ?>"
                                     data-cnic="<?php echo htmlspecialchars($student['cnic'] ?? ''); ?>"
                                     data-religion="<?php echo htmlspecialchars($student['religion'] ?? ''); ?>"
                                     data-admission_form_no="<?php echo htmlspecialchars($student['admission_form_no'] ?? ''); ?>"
                                     data-email="<?php echo htmlspecialchars($student['email'] ?? ''); ?>"
                                     data-phone="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>"
                                     data-parent_phone="<?php echo htmlspecialchars($student['parent_phone'] ?? ''); ?>"
                                     data-class="<?php echo htmlspecialchars($student['class_name'] ?? ''); ?>"
                                     data-section="<?php echo htmlspecialchars($student['section'] ?? ''); ?>"
                                     data-shift="<?php echo htmlspecialchars($student['shift'] ?? 'Morning'); ?>"
                                     data-technology="<?php echo htmlspecialchars($student['technology_id'] ?? ''); ?>"
                                     data-department="<?php echo htmlspecialchars($student['department_id'] ?? ''); ?>"
                                     data-image="<?php echo htmlspecialchars($student['student_image'] ?? 'placeholder.png'); ?>"
                                     data-plan="<?php echo htmlspecialchars($student['fee_plan_id'] ?? ''); ?>"
                                     data-concession="<?php echo htmlspecialchars($student['concession_type'] ?? 'None', ENT_QUOTES, 'UTF-8'); ?>"
                                     data-created_at="<?php echo htmlspecialchars($student['created_at'] ?? ''); ?>"
                                     data-updated_at="<?php echo htmlspecialchars($student['updated_at'] ?? ''); ?>"
                                     title="Edit">
                                     <i class="fas fa-pen"></i>
                                 </button>

                                 <button type="button" class="card-action-btn js-btn-view-details" data-username="<?php echo htmlspecialchars($student['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" title="Performance">
                                     <i class="fas fa-chart-line"></i>
                                 </button>
                                 <button type="button" class="card-action-btn js-btn-change-pass" data-student-id="<?php echo $student['id']; ?>" data-student-name="<?php echo htmlspecialchars($student['name'], ENT_QUOTES); ?>" title="Password">
                                     <i class="fas fa-key"></i>
                                 </button>
                                 <button type="button" class="card-action-btn text-danger js-btn-suspend" data-student-id="<?php echo $student['id']; ?>" data-student-status="<?php echo htmlspecialchars($student['status'] ?? 'active'); ?>" data-reason="<?php echo htmlspecialchars($student['suspension_reason'] ?? ''); ?>" title="Suspend">
                                     <i class="fas fa-ban"></i>
                                 </button>
                             </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    </div>
<?php endif; ?>

<?php
    $students_from = $students_total > 0 ? $students_offset + 1 : 0;
    $students_to = min($students_offset + count($students), $students_total);
    $pagination_start = max(1, $students_page - 2);
    $pagination_end = min($students_total_pages, $students_page + 2);
?>

<div class="students-pagination-wrap d-flex flex-column flex-md-row align-items-center justify-content-between gap-3 mt-4">
    <div class="text-muted small">
        Showing <?php echo (int)$students_from; ?>-<?php echo (int)$students_to; ?> of <?php echo (int)$students_total; ?> students
    </div>
    <?php if ($students_total_pages > 1): ?>
        <nav class="students-pagination-nav" aria-label="Students pagination">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?php echo $students_page <= 1 ? 'disabled' : ''; ?>">
                    <button type="button" class="page-link js-student-page" data-page="<?php echo max(1, $students_page - 1); ?>">Prev</button>
                </li>
                <?php for ($p = $pagination_start; $p <= $pagination_end; $p++): ?>
                    <li class="page-item <?php echo $p === $students_page ? 'active' : ''; ?>">
                        <button type="button" class="page-link js-student-page" data-page="<?php echo (int)$p; ?>"><?php echo (int)$p; ?></button>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?php echo $students_page >= $students_total_pages ? 'disabled' : ''; ?>">
                    <button type="button" class="page-link js-student-page" data-page="<?php echo min($students_total_pages, $students_page + 1); ?>">Next</button>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
</div>
</form><!-- End Bulk Form -->
</div>
