<?php
/**
 * Student Filters & Action Bar View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
require_once __DIR__ . '/../layout/page_header.php';
require_once __DIR__ . '/../layout/responsive_filter_drawer.php';
?>

<?php if (($students_context ?? '') === 'admission'): ?>
<link rel="stylesheet" href="assets/css/admission_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/admission_workspace.css') ?>">
<?php endif; ?>
<div class="sa-module-page students-page-wrap<?= ($students_context ?? 'academic') === 'academic' ? ' academic-workspace' : '' ?><?= ($students_context ?? '') === 'admission' ? ' adm-workspace adm-directory' : '' ?><?= !empty($is_examination_context) ? ' examination-roster' : '' ?>">

    <?php ob_start(); ?>
        <div class="d-flex align-items-center gap-2">
            <?php if (!empty($can_request_dispatch) || !empty($can_review_dispatch)): ?>
                <button class="btn btn-outline-primary rounded-pill text-nowrap shadow-sm sa-btn-export" type="button"
                        id="sbteQueueOpen" aria-label="Dispatch corrections" title="Dispatch corrections" aria-haspopup="dialog">
                    <i class="fas fa-clipboard-check" aria-hidden="true"></i><span class="sa-btn-export-label">Dispatch corrections</span>
                </button>
            <?php endif; ?>
            <button class="btn btn-outline-primary rounded-pill text-nowrap shadow-sm sa-btn-export" type="button" data-students-action="open-export-modal" aria-label="Export students" title="Export students">
                <i class="fas fa-file-export" aria-hidden="true"></i><span class="sa-btn-export-label">Export</span>
            </button>
        </div>
    <?php
    $studentsHeaderActions = ob_get_clean();
    $isExaminationStudents = ($students_context ?? 'academic') === 'examination';
    $isAcademicStudents = ($students_context ?? 'academic') === 'academic';
    $studentActiveFilterCount = (int)(trim((string)$class_filter) !== '')
        + (int)(trim((string)$section_filter) !== '')
        + (int)(trim((string)($shift_filter ?? '')) !== '')
        + (int)((string)$status_filter !== 'active')
        + (int)((int)($session_filter ?? 0) !== (int)$active_session_id)
        + (int)(trim((string)($technology_filter ?? '')) !== '')
        + (int)((string)($concession_filter ?? 'all') !== 'all')
        + (int)((string)($academic_record_filter ?? 'all') !== 'all')
        + (int)((string)($photo_status_filter ?? 'all') !== 'all')
        + (int)((string)($sbte_status_filter ?? 'all') !== 'all')
        + (int)(trim((string)$search_roll) !== '');
    renderPageHeader([
        'icon' => ($isExaminationStudents || $isAcademicStudents) ? '' : 'fas fa-users',
        'title' => 'Students',
        'subtitle' => $isExaminationStudents
            ? 'Registration and examination roster from canonical student records'
            : ($isAcademicStudents ? 'Find students by class, section or program and review their records.' : "Manage your institution's student records"),
        'actions' => $studentsHeaderActions,
    ]);
    ?>

    <?php if ($is_suspended): ?>
        <div class="alert alert-danger shadow-sm border-0 rounded-3" role="alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-ban fa-2x me-3"></i>
                <div>
                    <h5 class="alert-heading fw-bold">Account Suspended</h5>
                    <p class="mb-0"><?php echo htmlspecialchars($suspension_message); ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Student Filter Toolbar -->
    <form id="bulkForm" method="POST" action="students.php" data-ajax-self="1">
    <div class="student-filter-bar mb-4">
        <input type="hidden" id="studentsContext" value="<?php echo htmlspecialchars($students_context ?? 'academic', ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" id="admissionQueueFilter" value="<?php echo htmlspecialchars($admission_queue_filter ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="action" value="bulk_delete">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

        <div class="student-filter-bar-inner">
            <?php ob_start(); ?>
            <div class="student-filter-drawer-content">
            <!-- Bulk selection belongs with the other list controls. -->
            <div class="select-all-wrap">
                <div class="form-check m-0 d-flex align-items-center">
                    <input class="form-check-input checkbox-md cursor-pointer border-secondary m-0" type="checkbox" id="selectAll">
                    <label class="form-check-label ms-2 small fw-bold text-secondary cursor-pointer user-select-none text-nowrap" for="selectAll">
                        Select All
                    </label>
                </div>
            </div>

            <!-- Filters Group -->
            <div class="filters-group">
                <select id="classFilter" class="filter-select" aria-label="Filter by class">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo htmlspecialchars($class); ?>" <?php echo $class_filter === $class ? 'selected' : ''; ?>>
                            Class <?php echo htmlspecialchars($class); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="sectionFilter" class="filter-select" aria-label="Filter by section">
                    <option value="">All Sections</option>
                    <?php foreach ($sections as $section): ?>
                        <option value="<?php echo htmlspecialchars($section); ?>" <?php echo $section_filter === $section ? 'selected' : ''; ?>>
                            Sec <?php echo htmlspecialchars($section); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="shiftFilter" class="filter-select" aria-label="Filter by shift">
                    <option value="">All Shifts</option>
                    <?php foreach (AcademicShiftService::names($conn, (int)$institution['id'], true) as $shift): ?>
                        <option value="<?php echo $shift; ?>" <?php echo ($shift_filter ?? '') === $shift ? 'selected' : ''; ?>>
                            <?php echo $shift; ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="statusFilter" class="filter-select" aria-label="Filter by student status">
                    <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                    <?php if (($students_context ?? 'academic') === 'admission'): ?>
                    <option value="pending_payment" <?php echo $status_filter === 'pending_payment' ? 'selected' : ''; ?>>Pending Payment</option>
                    <option value="pending_confirmation" <?php echo $status_filter === 'pending_confirmation' ? 'selected' : ''; ?>>Pending Confirmation</option>
                    <?php endif; ?>
                    <option value="suspended" <?php echo $status_filter === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                    <option value="graduated" <?php echo $status_filter === 'graduated' ? 'selected' : ''; ?>>Graduated</option>
                    <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Students</option>
                </select>

                <select id="sessionFilter" class="filter-select" aria-label="Filter by session">
                    <option value="all" <?php echo (int)($session_filter ?? 0) === -1 ? 'selected' : ''; ?>>All Sessions</option>
                    <?php foreach ($sessions as $session): ?>
                        <?php
                            $sessionId = (int)($session['id'] ?? 0);
                            $sessionName = $session['session_name'] ?? $session['name'] ?? '';
                        ?>
                        <option value="<?php echo $sessionId; ?>" <?php echo (int)($session_filter ?? 0) === $sessionId ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sessionName, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="concessionFilter" class="filter-select" aria-label="Filter by concession type">
                    <option value="all" <?php echo ($concession_filter ?? 'all') === 'all' ? 'selected' : ''; ?>>All Concessions</option>
                    <option value="any" <?php echo ($concession_filter ?? '') === 'any' ? 'selected' : ''; ?>>Concessions Only (Any)</option>
                    <option value="Half" <?php echo ($concession_filter ?? '') === 'Half' ? 'selected' : ''; ?>>Half Freeship</option>
                    <option value="Quarter" <?php echo ($concession_filter ?? '') === 'Quarter' ? 'selected' : ''; ?>>Quarter Freeship</option>
                    <option value="Full" <?php echo ($concession_filter ?? '') === 'Full' ? 'selected' : ''; ?>>Full Freeship</option>
                    <option value="Exempted" <?php echo ($concession_filter ?? '') === 'Exempted' ? 'selected' : ''; ?>>Exempted</option>
                    <option value="None" <?php echo ($concession_filter ?? '') === 'None' ? 'selected' : ''; ?>>No Concession</option>
                </select>

                <select id="academicRecordFilter" class="filter-select" aria-label="Filter by previous academic record">
                    <option value="all" <?php echo ($academic_record_filter ?? 'all') === 'all' ? 'selected' : ''; ?>>All Academic Records</option>
                    <option value="complete" <?php echo ($academic_record_filter ?? '') === 'complete' ? 'selected' : ''; ?>>Record Complete</option>
                    <option value="pending" <?php echo ($academic_record_filter ?? '') === 'pending' ? 'selected' : ''; ?>>Record Pending</option>
                </select>

                <select id="photoStatusFilter" class="filter-select" aria-label="Filter by student image">
                    <option value="all" <?php echo ($photo_status_filter ?? 'all') === 'all' ? 'selected' : ''; ?>>All Images</option>
                    <option value="has" <?php echo ($photo_status_filter ?? '') === 'has' ? 'selected' : ''; ?>>Has Image</option>
                    <option value="missing" <?php echo ($photo_status_filter ?? '') === 'missing' ? 'selected' : ''; ?>>No Image</option>
                </select>

                <?php if ($isExaminationStudents): ?>
                <select id="sbteStatusFilter" class="filter-select" aria-label="Filter by SBTE registration status">
                    <option value="all" <?php echo ($sbte_status_filter ?? 'all') === 'all' ? 'selected' : ''; ?>>All SBTE Statuses</option>
                    <option value="not_issued" <?php echo ($sbte_status_filter ?? '') === 'not_issued' ? 'selected' : ''; ?>>Form Not Issued</option>
                    <option value="awaiting_return" <?php echo ($sbte_status_filter ?? '') === 'awaiting_return' ? 'selected' : ''; ?>>Issued — Awaiting Return</option>
                    <option value="received" <?php echo ($sbte_status_filter ?? '') === 'received' ? 'selected' : ''; ?>>REG Received</option>
                    <option value="sent" <?php echo ($sbte_status_filter ?? '') === 'sent' ? 'selected' : ''; ?>>Sent to SBTE</option>
                </select>
                <?php elseif ($isAcademicStudents): ?>
                <input type="hidden" id="sbteStatusFilter" value="<?php echo htmlspecialchars($sbte_status_filter ?? 'all', ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
                <select id="techFilter" class="filter-select" aria-label="Filter by technology">
                    <option value="">All Techs</option>
                    <?php foreach ($all_technologies as $tech): ?>
                        <?php if (!$is_restricted_role || in_array($tech['id'], $user_tech_ids)): ?>
                            <option value="<?php echo $tech['id']; ?>" <?php echo $technology_filter == $tech['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($tech['tech_name']); ?>
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>

            </div>

            <!-- Search -->
            <div class="search-wrap">
                <div class="search-box position-relative d-inline-flex align-items-center">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" id="liveSearch" class="search-input search-input-clearable" aria-label="Search students" placeholder="Search name or roll no..." value="<?php echo htmlspecialchars($search_roll, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>
            <button type="button" class="btn btn-outline-secondary d-lg-none sa-filter-drawer-reset" data-students-action="reset-filters">
                <i class="fas fa-rotate-left me-2"></i>Reset filters
            </button>
            </div>
            <?php
            $studentFilterControls = ob_get_clean();
            renderResponsiveFilterDrawer([
                'id' => 'studentFilterDrawer',
                'title' => 'Filter students',
                'content' => $studentFilterControls,
                'active_count' => $studentActiveFilterCount,
            ]);
            ?>
        </div>
    </div>
