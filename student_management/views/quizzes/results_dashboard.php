<?php
/**
 * View Partial: Quiz Results Analytics Dashboard (Rebuilt Premium UI)
 */
require_once __DIR__ . '/../layout/page_header.php';

$total_marks = max(1, intval($quiz['total_marks'] ?? 1));
$passing_pct = intval($quiz['passing_percentage'] ?? 50);
$completed_count = intval($analytics['completed'] ?? 0);
$total_attempts = intval($analytics['total_attempts'] ?? 0);
$avg_perf = floatval($analytics['avg_score'] ?? 0);
$pass_rate = floatval($analytics['pass_rate'] ?? 0);
$passed_count = intval($analytics['passed'] ?? 0);
$failed_count = intval($analytics['failed'] ?? 0);
$disqualified_count = intval($analytics['disqualified'] ?? 0);
$top_score = floatval($analytics['highest_score'] ?? 0);

$violations_total = intval($analytics['violations'] ?? 0);

ob_start();
?>
<div class="dropdown">
    <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 dropdown-toggle text-nowrap shadow-sm sa-btn-export" type="button" data-bs-toggle="dropdown" style="min-width: 120px;">
        <i class="fas fa-file-export me-2"></i>Export
    </button>
    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu" style="min-width: 220px;">
        <li>
            <form method="POST" action="preview" target="scholaraims_quiz_preview" class="m-0">
                <input type="hidden" name="source" value="quiz_results">
                <input type="hidden" name="doc_type" value="pdf">
                <input type="hidden" name="quiz_id" value="<?php echo (int)$quiz_id; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <button type="submit" class="dropdown-item py-2">
                    <i class="fas fa-file-pdf me-2 text-danger"></i>PDF File
                </button>
            </form>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <form method="POST" action="preview" target="scholaraims_quiz_preview" class="m-0">
                <input type="hidden" name="source" value="quiz_results">
                <input type="hidden" name="doc_type" value="csv">
                <input type="hidden" name="quiz_id" value="<?php echo (int)$quiz_id; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <button type="submit" class="dropdown-item py-2">
                    <i class="fas fa-file-csv me-2 text-success"></i>CSV File
                </button>
            </form>
        </li>
    </ul>
</div>
<?php
$quizResultsHeaderActions = ob_get_clean();

ob_start();
?>
<span class="sa-page-meta-item">Class:<b><?php echo htmlspecialchars($quiz['class_name'] ?: 'All Classes'); ?></b></span>
<?php if (!empty($quiz['subject_name'])): ?>
    <span class="sa-page-meta-item">Subject:<b><?php echo htmlspecialchars($quiz['subject_name']); ?></b></span>
<?php endif; ?>
<span class="sa-page-meta-item">Marks:<b><?php echo $total_marks; ?></b></span>
<span class="sa-page-meta-item">Passing:<b><?php echo $passing_pct; ?>%</b> (<?php echo round(($total_marks * $passing_pct) / 100, 1); ?> pts)</span>
<span class="sa-page-meta-item">Duration:<b><?php echo intval($quiz['duration_minutes'] ?? 30); ?>m</b></span>
<?php
$quizResultsHeaderMeta = ob_get_clean();
?>
<div class="sa-module-page results-dashboard-wrapper">
    <?php renderPageHeader([
        'title' => (string)$quiz['title'],
        'meta' => $quizResultsHeaderMeta,
        'actions' => $quizResultsHeaderActions,
        'breadcrumb' => [
            ['html' => '<button type="button" class="btn btn-link text-primary text-decoration-none fw-semibold js-btn-load-module p-0 align-baseline" data-module="quizzes.php"><i class="fas fa-arrow-left me-1"></i> Quizzes</button>'],
            ['label' => 'Analytics & Submissions'],
        ],
    ]); ?>

    <!-- 2. Rich KPI Stat Cards Grid (Responsive 2x2 on Mobile, 4x1 on Desktop) -->
    <div class="row g-2 g-sm-3 mb-3">
        <!-- Card 1: Submissions -->
        <div class="col-6 col-md-3">
            <div class="kpi-stat-card">
                <div class="d-flex justify-content-between align-items-start gap-1">
                    <div class="min-w-0">
                        <div class="kpi-label">Submissions</div>
                        <div class="kpi-number text-primary"><?php echo $completed_count; ?></div>
                    </div>
                    <div class="kpi-icon-box kpi-icon-blue flex-shrink-0">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
                <div class="kpi-subtext mt-3 pt-2 border-top d-flex justify-content-between align-items-center gap-1">
                    <span>Total</span>
                    <span class="fw-bold text-dark"><?php echo $total_attempts; ?></span>
                </div>
            </div>
        </div>

        <!-- Card 2: Average Score -->
        <div class="col-6 col-md-3">
            <div class="kpi-stat-card">
                <div class="d-flex justify-content-between align-items-start gap-1">
                    <div class="min-w-0">
                        <div class="kpi-label">Avg Score</div>
                        <div class="kpi-number text-success"><?php echo $avg_perf; ?> <span class="fs-6 fw-normal text-muted">/<?php echo $total_marks; ?></span></div>
                    </div>
                    <div class="kpi-icon-box kpi-icon-green flex-shrink-0">
                        <i class="fas fa-chart-line"></i>
                    </div>
                </div>
                <div class="kpi-subtext mt-3 pt-2 border-top d-flex justify-content-between align-items-center gap-1">
                    <span>Accuracy</span>
                    <span class="fw-bold text-success"><?php echo ($total_marks > 0) ? round(($avg_perf / $total_marks) * 100, 1) : 0; ?>%</span>
                </div>
            </div>
        </div>

        <!-- Card 3: Passing Rate -->
        <div class="col-6 col-md-3">
            <div class="kpi-stat-card">
                <div class="d-flex justify-content-between align-items-start gap-1">
                    <div class="min-w-0">
                        <div class="kpi-label">Pass Rate</div>
                        <div class="kpi-number text-purple" style="color: #7c3aed;"><?php echo $pass_rate; ?>%</div>
                    </div>
                    <div class="kpi-icon-box kpi-icon-purple flex-shrink-0">
                        <i class="fas fa-award"></i>
                    </div>
                </div>
                <div class="kpi-subtext mt-3 pt-2 border-top d-flex justify-content-between align-items-center gap-1">
                    <span>P / F</span>
                    <span><b class="text-success"><?php echo $passed_count; ?></b>/<b class="text-danger"><?php echo $failed_count; ?></b></span>
                </div>
            </div>
        </div>

        <!-- Card 4: Top Score -->
        <div class="col-6 col-md-3">
            <div class="kpi-stat-card">
                <div class="d-flex justify-content-between align-items-start gap-1">
                    <div class="min-w-0">
                        <div class="kpi-label">Top Score</div>
                        <div class="kpi-number text-amber" style="color: #d97706;"><?php echo $top_score; ?> <span class="fs-6 fw-normal text-muted">/<?php echo $total_marks; ?></span></div>
                    </div>
                    <div class="kpi-icon-box kpi-icon-amber flex-shrink-0">
                        <i class="fas fa-trophy"></i>
                    </div>
                </div>
                <div class="kpi-subtext mt-3 pt-2 border-top d-flex justify-content-between align-items-center gap-1">
                    <span>Violations</span>
                    <span class="fw-bold <?php echo $violations_total > 0 ? 'text-danger' : 'text-muted'; ?>"><?php echo $violations_total; ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Submissions Table & Management Card -->
    <div class="custom-table-card">
        <?php if (!empty($attempts_truncated)): ?>
            <div class="alert alert-info rounded-0 border-0 border-bottom mb-0 px-3 py-2" role="status">
                <i class="fas fa-circle-info me-1"></i>
                Showing the first <?php echo count($attempts); ?> of <?php echo $attempts_total; ?> attempts for on-screen filtering. Export includes every attempt.
            </div>
        <?php endif; ?>
        <!-- Toolbar Header -->
        <div class="p-3 border-bottom d-flex flex-column flex-lg-row justify-content-between align-items-stretch align-items-lg-center gap-3">
            <!-- Filter Tabs -->
            <div class="filter-tabs-row" id="resultsFilterTabs">
                <button type="button" class="filter-tab-pill active" data-filter="all">
                    <span>All Submissions</span>
                    <span class="tab-badge"><?php echo $total_attempts; ?></span>
                </button>
                <button type="button" class="filter-tab-pill" data-filter="passed">
                    <span>Passed</span>
                    <span class="tab-badge"><?php echo $passed_count; ?></span>
                </button>
                <button type="button" class="filter-tab-pill" data-filter="failed">
                    <span>Failed</span>
                    <span class="tab-badge"><?php echo $failed_count; ?></span>
                </button>
                <?php if ($disqualified_count > 0): ?>
                    <button type="button" class="filter-tab-pill filter-tab-pill-danger" data-filter="disqualified">
                        <span>Disqualified</span>
                        <span class="tab-badge"><?php echo $disqualified_count; ?></span>
                    </button>
                <?php endif; ?>
                <?php if ($violations_total > 0): ?>
                    <button type="button" class="filter-tab-pill filter-tab-pill-danger" data-filter="violations">
                        <span><i class="fas fa-exclamation-triangle me-1"></i> Violations</span>
                        <span class="tab-badge"><?php echo $violations_total; ?></span>
                    </button>
                <?php endif; ?>
            </div>

            <!-- Search and Action Container -->
            <div class="d-flex align-items-center gap-2">
                <div class="position-relative d-flex align-items-center">
                    <i class="fas fa-search results-search-icon-pos"></i>
                    <input type="text" id="quizStudentSearch" class="results-table-search search-input-clearable" placeholder="Search student name or roll no...">
                    <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
                </div>
                <?php if (!empty($can_manage_quiz)): ?>
                    <button type="button" class="quiz-reset-attempts-btn flex-shrink-0" id="btnBulkDeleteAttempts" style="display: none;">
                        <i class="fas fa-undo" aria-hidden="true"></i>
                        <span>Reset selected</span>
                        <span class="quiz-reset-count">0</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Table Content Area -->
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="quizResultsTable">
                <thead>
                    <tr>
                        <th class="ps-4 select-col"><?php if (!empty($can_manage_quiz)): ?><input type="checkbox" id="checkAllAttempts" class="form-check-input"><?php endif; ?></th>
                        <th style="width: 70px;">Rank</th>
                        <th>Student Details</th>
                        <th>Score & Accuracy</th>
                        <th>Status</th>
                        <th>Date Taken</th>
                        <th>Anti-Cheat</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody id="quizResultsTableBody">
                    <?php if (empty($attempts)): ?>
                        <tr>
                            <td colspan="8">
                                <div class="empty-state py-5">
                                    <div class="empty-state-icon">
                                        <i class="fas fa-user-clock"></i>
                                    </div>
                                    <div class="empty-state-title">No Submissions Recorded Yet</div>
                                    <div class="empty-state-text">Students enrolled in this class will appear here once they complete or start the assessment.</div>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($attempts as $idx => $att): 
                            $score = floatval($att['score'] ?? 0);
                            $percentage = ($total_marks > 0) ? round(($score / $total_marks) * 100, 1) : 0;
                            $disqualified = ($att['completion_reason'] ?? '') === 'disqualified';
                            $passed = !$disqualified && ($percentage >= $passing_pct);
                            $status = $att['status'] ?? 'pending';
                            $violations = intval($att['violations_count'] ?? 0);
                            $rank = isset($att['result_rank']) ? (int)$att['result_rank'] : null;
                            $medalClass = ($rank === 1) ? 'medal-gold' : (($rank === 2) ? 'medal-silver' : (($rank === 3) ? 'medal-bronze' : 'medal-regular'));
                        ?>
                            <tr class="result-item" data-status="<?php echo $disqualified ? 'disqualified' : ($status === 'completed' ? ($passed ? 'passed' : 'failed') : 'ongoing'); ?>" data-violations="<?php echo $violations > 0 ? '1' : '0'; ?>">
                                <td class="ps-4">
                                    <?php if (!empty($can_manage_quiz)): ?><input type="checkbox" class="form-check-input js-attempt-checkbox" value="<?php echo $att['id']; ?>"><?php endif; ?>
                                </td>
                                <td>
                                    <span class="rank-badge-medal <?php echo $medalClass; ?>">
                                        <?php if ($rank === null): ?>
                                            <span aria-label="Not ranked">—</span>
                                        <?php elseif ($rank <= 3): ?>
                                            <i class="fas fa-crown"></i>
                                        <?php else: ?>
                                            #<?php echo $rank; ?>
                                        <?php endif; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <?php if (!empty($att['student_image'])): ?>
                                            <img src="<?php echo htmlspecialchars($att['student_image']); ?>" class="result-avatar object-fit-cover me-3 border shadow-sm" alt="">
                                        <?php else: ?>
                                            <div class="rounded-circle bg-light text-primary fw-bold d-flex align-items-center justify-content-center me-3 result-avatar border shadow-sm">
                                                <?php echo strtoupper(substr($att['student_name'] ?? 'S', 0, 1)); ?>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <div class="fw-bold text-dark"><?php echo htmlspecialchars($att['student_name']); ?></div>
                                            <div class="small text-muted">Roll: <b><?php echo htmlspecialchars($att['roll_no']); ?></b> • Class <?php echo htmlspecialchars($att['class_name']); ?><?php if (!empty($att['section'])): ?> (<?php echo htmlspecialchars($att['section']); ?>)<?php endif; ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <?php if ($status === 'completed'): ?>
                                            <span class="fw-bold fs-6 <?php echo $passed ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo $score; ?>
                                            </span>
                                            <span class="text-muted small">/ <?php echo $total_marks; ?></span>
                                            <span class="badge <?php echo $passed ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'; ?> rounded-pill px-2 py-0 ms-1 fw-bold">
                                                <?php echo $percentage; ?>%
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted fw-semibold">Pending submission</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="progress rounded-pill bg-light border" style="height: 5px; width: 130px;">
                                        <div class="progress-bar rounded-pill <?php echo $status === 'completed' ? ($passed ? 'bg-success' : 'bg-danger') : 'bg-secondary'; ?>" style="width: <?php echo $status === 'completed' ? min(100, $percentage) : 0; ?>%;"></div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($disqualified): ?>
                                        <span class="status-badge badge-ended text-danger">
                                            <i class="fas fa-ban me-1"></i> Disqualified
                                        </span>
                                    <?php elseif ($status === 'completed'): ?>
                                        <span class="status-badge <?php echo $passed ? 'badge-active' : 'badge-ended text-danger'; ?>">
                                            <i class="fas <?php echo $passed ? 'fa-check-circle' : 'fa-times-circle'; ?> me-1"></i>
                                            <?php echo $passed ? 'Passed' : 'Failed'; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="status-badge badge-upcoming">
                                            <i class="fas fa-spinner fa-spin me-1"></i> In Progress
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="small text-dark fw-semibold"><?php echo !empty($att['submit_time']) ? date('M d, Y', strtotime($att['submit_time'])) : date('M d, Y', strtotime($att['start_time'])); ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?php echo !empty($att['submit_time']) ? date('h:i A', strtotime($att['submit_time'])) : date('h:i A', strtotime($att['start_time'])); ?></div>
                                </td>
                                <td>
                                    <?php if ($violations > 0): ?>
                                        <span class="badge bg-warning-subtle text-warning border px-2 py-1 rounded-pill fw-bold" title="<?php echo $violations; ?> Anti-cheat window switch violations">
                                            <i class="fas fa-exclamation-triangle me-1"></i> <?php echo $violations; ?> Flag<?php echo $violations > 1 ? 's' : ''; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border px-2 py-1 rounded-pill font-monospace" style="font-size: 0.72rem;">
                                            <i class="fas fa-shield-alt text-success me-1"></i> Clean
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-4 text-end">
                                    <button type="button" class="btn btn-light btn-sm rounded-circle action-circle-btn border shadow-none d-inline-flex align-items-center justify-content-center js-btn-view-review" data-attempt-id="<?php echo $att['id']; ?>" data-name="<?php echo htmlspecialchars($att['student_name']); ?>" title="Review Student Answers">
                                        <i class="fas fa-eye text-primary"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <div id="noQuizResultsMatch" class="text-center py-5 text-muted" style="display: none;">
                <i class="fas fa-search fs-2 mb-2 d-block opacity-50"></i>
                No quiz submissions match your filter criteria.
            </div>
        </div>

        <!-- 4. Client-Side Slice Pagination Bar -->
        <div class="px-4 py-3 border-top bg-light d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2" id="quizPaginationControls">
            <div class="text-muted small">
                Showing <b id="quizPageShowingStart">1</b> to <b id="quizPageShowingEnd">50</b> of <b id="quizPageTotalRecords"><?php echo count($attempts); ?></b> entries
            </div>
            <div class="d-flex align-items-center gap-3">
                <select id="quizPageSizeSelect" class="form-select form-select-sm rounded-pill border bg-white shadow-none page-size-select">
                    <option value="25">25 per page</option>
                    <option value="50" selected>50 per page</option>
                    <option value="100">100 per page</option>
                    <option value="all">Show All</option>
                </select>
                <nav>
                    <ul class="pagination pagination-sm mb-0 gap-1" id="quizPaginationNav">
                        <!-- Rendered by script -->
                    </ul>
                </nav>
            </div>
        </div>
    </div>
</div>

<!-- Review Modal Partial -->
<?php include('review_modal.php'); ?>

<script nonce="<?= CSP_NONCE; ?>">
// Filter Tab Pills, Search, Slice Pagination & Bulk Actions Logic
(function() {
    let activeFilter = 'all';
    let currentPage = 1;
    let pageSize = 50;

    const searchInput = document.getElementById('quizStudentSearch');
    const filterTabs = document.querySelectorAll('#resultsFilterTabs .filter-tab-pill');
    const allRows = Array.from(document.querySelectorAll('.result-item'));
    const checkAll = document.getElementById('checkAllAttempts');
    const bulkBtn = document.getElementById('btnBulkDeleteAttempts');
    const pageSizeSelect = document.getElementById('quizPageSizeSelect');
    const paginationNav = document.getElementById('quizPaginationNav');
    const showingStart = document.getElementById('quizPageShowingStart');
    const showingEnd = document.getElementById('quizPageShowingEnd');
    const totalRecordsEl = document.getElementById('quizPageTotalRecords');
    const noMatchEl = document.getElementById('noQuizResultsMatch');

    let filteredRows = [...allRows];

    function applyFilters(resetPage = true) {
        const query = (searchInput?.value || '').toLowerCase().trim();

        filteredRows = allRows.filter(row => {
            const status = row.dataset.status;
            const hasViolations = row.dataset.violations === '1';
            const text = row.textContent.toLowerCase();

            let matchesTab = true;
            if (activeFilter === 'passed') matchesTab = (status === 'passed');
            else if (activeFilter === 'failed') matchesTab = (status === 'failed');
            else if (activeFilter === 'violations') matchesTab = hasViolations;

            let matchesSearch = (!query || text.includes(query));
            return matchesTab && matchesSearch;
        });

        if (resetPage) currentPage = 1;
        renderPagination();
        updateBulkBtn();
    }

    function renderPagination() {
        const total = filteredRows.length;
        const size = (pageSize === 'all') ? total : parseInt(pageSize, 10);
        const totalPages = Math.max(1, Math.ceil(total / (size || 1)));

        if (currentPage > totalPages) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;

        const startIndex = (size === 'all') ? 0 : (currentPage - 1) * size;
        const endIndex = (size === 'all') ? total : Math.min(startIndex + size, total);

        allRows.forEach(row => { row.style.display = 'none'; });

        for (let i = startIndex; i < endIndex; i++) {
            if (filteredRows[i]) {
                filteredRows[i].style.display = '';
            }
        }

        if (showingStart) showingStart.innerText = total === 0 ? 0 : startIndex + 1;
        if (showingEnd) showingEnd.innerText = endIndex;
        if (totalRecordsEl) totalRecordsEl.innerText = total;

        if (noMatchEl) {
            noMatchEl.style.display = (total === 0 && allRows.length > 0) ? 'block' : 'none';
        }

        if (paginationNav) {
            if (totalPages <= 1 || size === 'all') {
                paginationNav.innerHTML = '';
                return;
            }

            let html = '';
            const prevDisabled = currentPage <= 1 ? 'disabled' : '';
            html += `
                <li class="page-item ${prevDisabled}">
                    <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-quiz-page-btn" data-page="${currentPage - 1}">
                        <i class="fas fa-chevron-left small"></i>
                    </button>
                </li>`;

            const startP = Math.max(1, currentPage - 2);
            const endP = Math.min(totalPages, currentPage + 2);

            if (startP > 1) {
                html += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-quiz-page-btn" data-page="1">1</button></li>`;
                if (startP > 2) html += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent">...</span></li>`;
            }

            for (let p = startP; p <= endP; p++) {
                const isActive = p === currentPage;
                const activeClass = isActive ? 'text-white page-link-active-blue' : 'bg-white text-dark';
                html += `
                    <li class="page-item ${isActive ? 'active' : ''}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none js-quiz-page-btn ${activeClass}" data-page="${p}">${p}</button>
                    </li>`;
            }

            if (endP < totalPages) {
                if (endP < totalPages - 1) html += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent">...</span></li>`;
                html += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-quiz-page-btn" data-page="${totalPages}">${totalPages}</button></li>`;
            }

            const nextDisabled = currentPage >= totalPages ? 'disabled' : '';
            html += `
                <li class="page-item ${nextDisabled}">
                    <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-quiz-page-btn" data-page="${currentPage + 1}">
                        <i class="fas fa-chevron-right small"></i>
                    </button>
                </li>`;

            paginationNav.innerHTML = html;
        }
    }

    applyFilters(true);

    filterTabs.forEach(tab => {
        tab.addEventListener('click', function() {
            filterTabs.forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            activeFilter = this.dataset.filter || 'all';
            applyFilters(true);
        });
    });

    searchInput?.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        applyFilters(true);
    });
    window.filterQuizResults = () => applyFilters(true);

    pageSizeSelect?.addEventListener('change', function() {
        pageSize = this.value;
        applyFilters(true);
    });

    document.addEventListener('click', function(e) {
        const pageBtn = e.target.closest('.js-quiz-page-btn');
        if (pageBtn && !pageBtn.closest('.disabled')) {
            const targetPage = parseInt(pageBtn.getAttribute('data-page'), 10);
            if (!isNaN(targetPage) && targetPage !== currentPage) {
                currentPage = targetPage;
                renderPagination();
                const tableCard = document.querySelector('.custom-table-card');
                if (tableCard) {
                    tableCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
        }
    });

    // Bulk selection
    function updateBulkBtn() {
        if (!bulkBtn) return;
        const checked = document.querySelectorAll('.js-attempt-checkbox:checked').length;
        bulkBtn.style.display = (checked > 0) ? 'inline-flex' : 'none';
        const countBadge = bulkBtn.querySelector('.quiz-reset-count');
        if (countBadge) countBadge.textContent = String(checked);
    }

    if (checkAll && bulkBtn) {
        checkAll.addEventListener('change', function() {
            document.querySelectorAll('.js-attempt-checkbox').forEach(cb => {
                if (cb.closest('tr').style.display !== 'none') {
                    cb.checked = this.checked;
                }
            });
            updateBulkBtn();
        });

        document.addEventListener('change', function(e) {
            if (e.target.classList.contains('js-attempt-checkbox')) {
                updateBulkBtn();
            }
        });

        bulkBtn.addEventListener('click', function() {
            const selected = Array.from(document.querySelectorAll('.js-attempt-checkbox:checked')).map(cb => parseInt(cb.value, 10));
            if (!selected.length) return;

            const doReset = () => {
                const fd = new FormData();
                fd.append('action', 'delete_attempts');
                selected.forEach(id => fd.append('ids[]', id));
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
                              document.querySelector('[data-csrf-token]')?.getAttribute('data-csrf-token') ||
                              window.currentCsrfToken ||
                              '';
                fd.append('csrf_token', token);

                const quizId = <?php echo (int)($quiz_id ?? 0); ?>;
                const endpoint = `quiz_results.php?quiz_id=${quizId}`;
                const ajaxUrl = typeof getAjaxTargetUrl === 'function' ? getAjaxTargetUrl(endpoint) : endpoint;

                fetch(ajaxUrl, { 
                    method: 'POST', 
                    body: fd,
                    headers: {
                        'X-CSRF-Token': token,
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                    .then(r => r.json())
                    .then(res => {
                        if (res.success) {
                            if (typeof window.showToast === 'function') window.showToast(res.message || 'Attempts reset successfully.', 'success');
                            if (typeof window.loadModule === 'function') {
                                window.loadModule(endpoint);
                            } else {
                                window.location.reload();
                            }
                        } else {
                            if (typeof window.showToast === 'function') {
                                window.showToast(res.error || 'Failed to reset attempts.', 'error');
                            }
                        }
                    })
                    .catch(() => {
                        if (typeof window.showToast === 'function') {
                            window.showToast('Network error resetting attempts.', 'error');
                        }
                    });
            };

            const confirmMsg = `Are you sure you want to reset and delete ${selected.length} attempt(s)? Students will be allowed to retake.`;
            if (typeof window.smartConfirm === 'function') {
                window.smartConfirm('Reset Attempts', confirmMsg, doReset);
            } else if (typeof window.showToast === 'function') {
                window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'error');
            }
        });
    }
})();
</script>
