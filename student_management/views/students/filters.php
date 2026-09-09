<?php
/**
 * Student Filters & Action Bar View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
require_once __DIR__ . '/../layout/page_header.php';
?>

<!-- Floating Add Button -->
<a href="students/create" class="floating-add-btn js-btn-load-module" data-module="student_create.php" title="Add New Student" aria-label="Add New Student">
    <i class="fas fa-plus"></i>
</a>

<div class="sa-module-page students-page-wrap">
    
    <?php ob_start(); ?>
        <a href="students/create" class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm js-btn-load-module" data-module="student_create.php" style="min-width: 130px;">
            <i class="fas fa-user-plus me-2"></i>Add Student
        </a>
        <div class="dropdown">
            <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 dropdown-toggle text-nowrap shadow-sm sa-btn-export" type="button" data-bs-toggle="dropdown" style="min-width: 120px;">
                <i class="fas fa-file-export me-2"></i>Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu" style="min-width: 220px;">
                <li><button type="button" class="dropdown-item py-2" data-students-action="export" data-format="pdf">
                    <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Records (PDF)
                </button></li>
                <li><hr class="dropdown-divider"></li>
                <li><button type="button" class="dropdown-item py-2" data-students-action="export" data-format="csv">
                    <i class="fas fa-file-csv me-2 text-success"></i>Raw Records (CSV)
                </button></li>
            </ul>
        </div>
        <button type="button" class="btn btn-outline-secondary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" data-bs-toggle="modal" data-bs-target="#importModal" style="min-width: 120px;">
            <i class="fas fa-file-import me-2"></i>Import
        </button>
    <?php
    $studentsHeaderActions = ob_get_clean();
    renderPageHeader([
        'icon' => 'fas fa-users',
        'title' => 'Students',
        'subtitle' => "Manage your institution's student records",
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

    <!-- Student Filter Toolbar (One Row Responsive) -->
    <form id="bulkForm" method="POST">
    <div class="student-filter-bar mb-4">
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

                <select id="statusFilter" class="filter-select" aria-label="Filter by student status">
                    <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="suspended" <?php echo $status_filter === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                    <option value="graduated" <?php echo $status_filter === 'graduated' ? 'selected' : ''; ?>>Graduated</option>
                    <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Students</option>
                </select>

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

                <select id="studentLimitFilter" class="filter-select" aria-label="Students per page">
                    <option value="12" <?php echo $students_limit === 12 ? 'selected' : ''; ?>>12 / page</option>
                    <option value="24" <?php echo $students_limit === 24 ? 'selected' : ''; ?>>24 / page</option>
                    <option value="48" <?php echo $students_limit === 48 ? 'selected' : ''; ?>>48 / page</option>
                    <option value="96" <?php echo $students_limit === 96 ? 'selected' : ''; ?>>96 / page</option>
                </select>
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
