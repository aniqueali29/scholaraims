<?php
/**
 * Student Filters & Action Bar View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
require_once __DIR__ . '/../layout/page_header.php';
?>

<div class="sa-module-page students-page-wrap">

    <?php ob_start(); ?>
        <div>
            <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm sa-btn-export" type="button" data-students-action="open-export-modal" style="min-width: 120px;">
                <i class="fas fa-file-export me-2"></i>Export
            </button>
        </div>
    <?php
    $studentsHeaderActions = ob_get_clean();
    $isExaminationStudents = ($students_context ?? 'academic') === 'examination';
    renderPageHeader([
        'icon' => 'fas fa-users',
        'title' => 'Students',
        'subtitle' => $isExaminationStudents
            ? 'Registration and examination roster from canonical student records'
            : "Manage your institution's student records",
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

    <?php if (($students_context ?? 'academic') === 'admission'): ?>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3 admission-queue-filters" aria-label="Admission work queues">
        <?php
        $queueOptions = [
            'awaiting_payment' => ['Awaiting Payments', 'fa-receipt'],
            'details_missing' => ['Details Missing', 'fa-clipboard-list'],
            'ready' => ['Ready to Confirm', 'fa-check-circle'],
            'confirmed' => ['Confirmed', 'fa-user-check'],
        ];
        foreach ($queueOptions as $queueKey => [$queueLabel, $queueIcon]):
            $queueActive = ($admission_queue_filter ?? '') === $queueKey;
        ?>
        <button type="button"
            class="btn btn-sm <?php echo $queueActive ? 'btn-primary' : 'btn-outline-secondary'; ?> rounded-pill px-3 js-admission-queue-filter"
            data-admission-queue="<?php echo htmlspecialchars($queueKey, ENT_QUOTES, 'UTF-8'); ?>"
            aria-pressed="<?php echo $queueActive ? 'true' : 'false'; ?>">
            <i class="fas <?php echo htmlspecialchars($queueIcon, ENT_QUOTES, 'UTF-8'); ?> me-1"></i>
            <?php echo htmlspecialchars($queueLabel, ENT_QUOTES, 'UTF-8'); ?>
            <span class="badge <?php echo $queueActive ? 'bg-white text-primary' : 'bg-secondary-subtle text-secondary'; ?> ms-1"><?php echo (int)($admission_queue_counts[$queueKey] ?? 0); ?></span>
        </button>
        <?php endforeach; ?>
        <?php if (($admission_queue_filter ?? '') !== ''): ?>
        <button type="button" class="btn btn-sm btn-link text-secondary js-admission-queue-filter" data-admission-queue="" title="Clear admission queue filter">
            <i class="fas fa-times"></i><span class="visually-hidden">Clear queue filter</span>
        </button>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Student Filter Toolbar (One Row Responsive) -->
    <form id="bulkForm" method="POST" action="students.php" data-ajax-self="1">
    <div class="student-filter-bar mb-4">
        <input type="hidden" id="studentsContext" value="<?php echo htmlspecialchars($students_context ?? 'academic', ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" id="admissionQueueFilter" value="<?php echo htmlspecialchars($admission_queue_filter ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="action" value="bulk_delete">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

        <div class="student-filter-bar-inner">
            <!-- Select All Checkbox -->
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
                    <?php foreach (['Morning', 'Evening', 'Weekend'] as $shift): ?>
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

                <?php if ($isExaminationStudents): ?>
                <select id="sbteStatusFilter" class="filter-select" aria-label="Filter by SBTE registration status">
                    <option value="all" <?php echo ($sbte_status_filter ?? 'all') === 'all' ? 'selected' : ''; ?>>All SBTE Statuses</option>
                    <option value="not_issued" <?php echo ($sbte_status_filter ?? '') === 'not_issued' ? 'selected' : ''; ?>>Form Not Issued</option>
                    <option value="awaiting_return" <?php echo ($sbte_status_filter ?? '') === 'awaiting_return' ? 'selected' : ''; ?>>Issued — Awaiting Return</option>
                    <option value="received" <?php echo ($sbte_status_filter ?? '') === 'received' ? 'selected' : ''; ?>>REG Received</option>
                    <option value="sent" <?php echo ($sbte_status_filter ?? '') === 'sent' ? 'selected' : ''; ?>>Sent to SBTE</option>
                </select>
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

            <!-- Search (Single Row Right) -->
            <div class="search-wrap">
                <div class="search-box position-relative d-inline-flex align-items-center">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" id="liveSearch" class="search-input search-input-clearable" aria-label="Search students" placeholder="Search name or roll no..." value="<?php echo htmlspecialchars($search_roll, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>
        </div>
    </div>
