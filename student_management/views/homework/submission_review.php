<?php
/**
 * View Partial: Homework Submissions Review Table & Analytics Dashboard
 * Portal-aligned homework submissions review page
 */
require_once __DIR__ . '/../layout/page_header.php';
?>
<div class="sa-module-page learning-results homework-review-page results-dashboard-wrapper">
    <?php ob_start(); ?>
            <div class="dropdown">
                <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 dropdown-toggle text-nowrap shadow-sm sa-btn-export" type="button" data-bs-toggle="dropdown" style="min-width: 120px;">
                    <i class="fas fa-file-export me-2"></i>Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu" style="min-width: 220px;">
                    <li><button type="button" class="dropdown-item py-2 js-export-homework" data-format="pdf">
                        <i class="fas fa-file-pdf me-2 text-danger"></i>PDF File
                    </button></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><button type="button" class="dropdown-item py-2 js-export-homework" data-format="csv">
                        <i class="fas fa-file-csv me-2 text-success"></i>CSV File
                    </button></li>
                </ul>
            </div>
    <?php
    $reviewHeaderActions = ob_get_clean();
    ob_start();
    ?>
        <span class="sa-page-meta-item">Class: <b class="text-dark"><?php echo htmlspecialchars($hw['class_name'] ?: 'All Classes'); ?></b><?php if (!empty($hw['section'])): ?> (Section <b class="text-dark"><?php echo htmlspecialchars($hw['section']); ?></b>)<?php endif; ?></span>
        <span class="sa-page-meta-item">Subject: <b class="text-dark"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></b></span>
        <span class="sa-page-meta-item">Total marks:  <b class="text-dark"><?php echo (float)$hw['total_marks']; ?></b></span>
        <span class="sa-page-meta-item">Due date: <b class="text-dark"><?php echo htmlspecialchars(formatDisplayDate($hw['due_date'] ?? null, 'No Due Date'), ENT_QUOTES, 'UTF-8'); ?></b></span>
    <?php
    $reviewHeaderMeta = ob_get_clean();
    renderPageHeader([
        'title' => (string)($hw['title'] ?? 'Assignment Submissions'),
        'meta' => $reviewHeaderMeta,
        'actions' => $reviewHeaderActions,
        'breadcrumb' => [
            ['html' => '<button type="button" class="btn btn-link text-primary text-decoration-none fw-semibold js-load-homework p-0 align-baseline"><i class="fas fa-arrow-left me-1"></i> Assignments</button>'],
            ['label' => 'Assignment review'],
        ],
    ]);
    ?>

    <?php
    $resultMetrics = [
        ['paper-plane', 'Submitted', $stats['submitted_count'] . ' / ' . $stats['total_students'], 'Students in this class'],
        ['chart-line', 'Average grade', $stats['graded_count'] ? $stats['class_avg'] . '%' : '—', $stats['graded_count'] . ' graded'],
        ['clock', 'Late submissions', $stats['late_count'], ($stats['submitted_count'] - $stats['late_count']) . ' on time'],
        ['hourglass-half', 'Not submitted', $stats['pending_count'], 'Awaiting work'],
    ];
    include __DIR__ . '/../layout/learning_results_summary.php';
    ?>

    <!-- 3. Submissions Table & Management Card -->
    <div class="custom-table-card">
        <!-- Toolbar Header with Tabs and Search -->
        <div class="lr-toolbar submissions-toolbar p-3 border-bottom d-flex flex-column flex-lg-row justify-content-between align-items-stretch align-items-lg-center gap-3">
            <!-- Filter Tabs -->
            <div class="filter-tabs-row" id="statusFilterTabs">
                <button type="button" class="filter-tab-pill active" data-filter="all">
                    <span>All students</span>
                    <span class="tab-badge"><?php echo $stats['total_students']; ?></span>
                </button>
                <button type="button" class="filter-tab-pill" data-filter="submitted">
                    <span>Submitted</span>
                    <span class="tab-badge"><?php echo $stats['submitted_count']; ?></span>
                </button>
                <button type="button" class="filter-tab-pill" data-filter="late">
                    <span>Late</span>
                    <span class="tab-badge bg-danger text-white"><?php echo $stats['late_count']; ?></span>
                </button>
                <button type="button" class="filter-tab-pill" data-filter="pending">
                    <span>Not submitted</span>
                    <span class="tab-badge"><?php echo $stats['pending_count']; ?></span>
                </button>
            </div>

            <!-- Search Container -->
            <div class="d-flex align-items-center gap-2">
                <div class="position-relative d-flex align-items-center">
                    <i class="fas fa-search results-search-icon-pos"></i>
                    <input type="text" id="subSearchInput" class="results-table-search search-input-clearable" aria-label="Search by student name or roll number" placeholder="Search name or roll number">
                    <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
                </div>
            </div>
        </div>

        <!-- Table Content Area -->
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="submissionsTable">
                <thead>
                    <tr>
                        <th class="ps-4" style="width: 40px;"><input type="checkbox" id="selectAllSubmissions" class="form-check-input"></th>
                        <th>STUDENT DETAILS</th>
                        <th class="text-center">STATUS</th>
                        <th>SUBMITTED AT</th>
                        <th class="text-center">GRADE</th>
                        <th class="text-end pe-4">ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($submissions)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                <i class="fas fa-users fs-2 mb-2 d-block opacity-50"></i>
                                No students found for this class.
                            </td>
                        </tr>
                    <?php else: 
                        $colors = ['#eff6ff', '#f0fdf4', '#fef2f2', '#fff7ed', '#f0f9ff'];
                        $textColors = ['#1d4ed8', '#16a34a', '#dc2626', '#d97706', '#0891b2'];
                    ?>
                        <?php foreach ($submissions as $sub): 
                            $isSub = !empty($sub['submission_id']);
                            $isLate = $sub['is_late'] ?? false;
                            $statusBadge = '';
                            $filterStatus = 'pending';
                            
                            if (empty($sub['has_work'])) {
                                $statusBadge = '<span class="status-badge badge-ended">Not submitted</span>';
                                $filterStatus = 'pending';
                            } else {
                                $filterStatus = 'submitted';
                                if ($isLate) $filterStatus .= ' late';
                                
                                if ($sub['status'] === 'approved') {
                                    $statusBadge = '<span class="status-badge badge-active">Approved</span>';
                                } elseif ($sub['status'] === 'rejected') {
                                    $statusBadge = '<span class="status-badge badge-late">Rejected</span>';
                                } else {
                                    $statusBadge = '<span class="status-badge badge-primary">Submitted</span>';
                                }
                                
                                if ($isLate) {
                                    $statusBadge .= ' <span class="badge badge-late ms-1" style="font-size:0.65rem;">LATE</span>';
                                }
                            }
                            
                            $safeData = htmlspecialchars(json_encode($sub), ENT_QUOTES, 'UTF-8');
                            $initial = strtoupper(substr($sub['name'] ?? 'S', 0, 1));
                            $colorIndex = (crc32($sub['name'] ?? 'Student') % count($colors));
                            $avatarTone = 'avatar-tone-' . abs($colorIndex);
                        ?>
                        <tr class="submission-row" data-status="<?php echo $filterStatus; ?>">
                            <td class="ps-4">
                                <input type="checkbox" class="form-check-input hw-checkbox sub-checkbox" data-id="<?php echo $sub['student_id']; ?>">
                            </td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="subject-avatar me-3 <?php echo $avatarTone; ?>">
                                        <?php echo $initial; ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark" style="font-size: 0.92rem;"><?php echo htmlspecialchars($sub['name']); ?></div>
                                        <div class="small text-muted" style="font-size: 0.76rem;">Roll: <b class="text-dark"><?php echo htmlspecialchars($sub['roll_no']); ?></b> • Sec: <?php echo htmlspecialchars($sub['student_section'] ?? 'A'); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-center"><?php echo $statusBadge; ?></td>
                            <td class="small text-muted">
                                <?php echo !empty($sub['has_work']) && !empty($sub['submitted_at']) ? date('d M, h:i A', strtotime($sub['submitted_at'])) : '-'; ?>
                            </td>
                            <td class="text-center">
                                <span class="fw-bold <?php echo ($sub['grade'] !== null && $sub['grade'] !== '') ? 'text-primary' : 'text-muted'; ?>">
                                    <?php echo ($sub['grade'] !== null && $sub['grade'] !== '') ? htmlspecialchars($sub['grade']) . ' / ' . (float)$hw['total_marks'] : '-'; ?>
                                </span>
                            </td>
                            <td class="text-end pe-4">
                                <?php if ($isSub): ?>
                                    <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold js-open-review-modal" data-submission="<?php echo $safeData; ?>">
                                        <i class="fas fa-eye me-1"></i> Review
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-sm btn-light rounded-pill px-3 border disabled fw-semibold" style="opacity: 0.6;">
                                        <i class="fas fa-clock me-1"></i> Pending
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <div id="noSubmissionMatch" class="text-center py-5 text-muted" style="display: none;">
                <i class="fas fa-search fs-2 mb-2 d-block opacity-50"></i>
                No students match your search filter.
            </div>
        </div>

        <!-- 4. Client-Side Slice Pagination Bar -->
        <div class="lr-footer px-4 py-3 border-top bg-light d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2" id="paginationControlsContainer">
            <div class="text-muted small">
                Showing <b id="pageShowingStart">1</b> to <b id="pageShowingEnd">50</b> of <b id="pageTotalRecords"><?php echo count($submissions); ?></b> entries
            </div>
            <div class="d-flex align-items-center gap-3">
                <select id="pageSizeSelect" class="form-select form-select-sm rounded-pill border bg-white shadow-none page-size-select">
                    <option value="25">25 per page</option>
                    <option value="50" selected>50 per page</option>
                    <option value="100">100 per page</option>
                    <option value="all">Show All</option>
                </select>
                <nav>
                    <ul class="pagination pagination-sm mb-0 gap-1" id="paginationNav">
                        <!-- Rendered by homework_review.js -->
                    </ul>
                </nav>
            </div>
        </div>
    </div>
</div>

<!-- Floating Bulk Action Bar -->
<div class="bulk-action-bar" id="bulkMenuBar">
    <div class="bulk-selection">
        <span class="bulk-count" id="selectedCount">0</span>
        <span>Selected</span>
    </div>
    <div class="bulk-actions">
        <button type="button" class="bulk-btn js-open-bulk-grade">
            <i class="fas fa-edit text-primary"></i> Bulk Grade
        </button>
        <button type="button" class="bulk-btn js-bulk-action" data-status="approved">
            <i class="fas fa-check-circle text-success"></i> Approve
        </button>
        <button type="button" class="bulk-btn js-bulk-action" data-status="rejected">
            <i class="fas fa-times-circle text-danger"></i> Reject
        </button>
        <button type="button" class="bulk-btn js-bulk-zero">
            <i class="fas fa-minus-circle text-warning"></i> Mark Zero
        </button>
    </div>
    <button type="button" class="bulk-btn-close js-clear-selection" title="Cancel">
        <i class="fas fa-times"></i>
    </button>
</div>
