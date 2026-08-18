<?php
/**
 * Student Filters & Action Bar View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>

<!-- Floating Add Button -->
<button class="floating-add-btn" type="button" data-bs-toggle="collapse" data-bs-target="#addStudentCollapse" aria-expanded="false" title="Add New Student">
    <i class="fas fa-plus"></i>
</button>

<div class="students-page-wrap">
    
    <!-- Header & Stats -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
                <i class="fas fa-users text-primary page-title-icon"></i>
                Students
            </h2>
            <p class="text-secondary mb-0">
                Manage your institution's student records 
            </p>
        </div>
        <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
            <button type="button" id="exportBtn" class="btn btn-outline-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" style="min-width: 120px;">
                <i class="fas fa-file-export me-2"></i>Export
            </button>
            <button type="button" class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" data-bs-toggle="modal" data-bs-target="#importModal" style="min-width: 120px;">
                <i class="fas fa-file-import me-2"></i>Import
            </button>
        </div>
    </div>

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

    <!-- Collapsible Add Form -->
    <div class="collapse mb-4" id="addStudentCollapse">
        <div class="glass-panel border-primary border-opacity-25">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="text-primary fw-bold"><i class="fas fa-user-plus me-2"></i>New Registration</h5>
                <button type="button" class="btn-close" data-bs-toggle="collapse" data-bs-target="#addStudentCollapse"></button>
            </div>
            <form method="POST" id="addStudentForm" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add_student">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <div class="row g-3">
                    <div class="col-12 col-md-4 d-flex align-items-center mb-3">
                        <div class="position-relative me-3">
                            <img id="add_img_preview" src="assets/img/student_default.png" class="rounded-circle border shadow-sm student-photo-preview">
                            <label for="add_image_input" class="btn btn-xs btn-primary position-absolute bottom-0 end-0 rounded-circle p-1 student-photo-btn">
                                <i class="fas fa-camera"></i>
                            </label>
                        </div>
                        <div class="flex-grow-1">
                            <label class="form-label small text-muted fw-bold">Student Photograph</label>
                            <input type="file" name="student_image" id="add_image_input" class="form-control form-control-sm rounded-pill" accept="image/*">
                            <div class="form-text x-small">Professional JPG/PNG up to 2MB</div>
                        </div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label class="form-label small text-muted fw-bold">Registration / Roll No</label>
                        <input type="text" class="form-control rounded-pill" name="roll_no" required placeholder="e.g. 202604">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small text-muted fw-bold">Student Full Name</label>
                        <input type="text" class="form-control rounded-pill" name="name" required placeholder="John Doe">
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small text-muted fw-bold">Father Name</label>
                        <input type="text" class="form-control rounded-pill" name="father_name">
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small text-muted fw-bold">Class</label>
                        <input type="text" class="form-control rounded-pill" name="class_name" placeholder="e.g. 10th" list="classList">
                        <datalist id="classList">
                            <?php foreach ($classes as $c) echo "<option value='" . htmlspecialchars($c) . "'>"; ?>
                        </datalist>
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small text-muted fw-bold">Section</label>
                        <input type="text" class="form-control rounded-pill" name="section" placeholder="e.g. A" list="sectionList">
                        <datalist id="sectionList">
                            <?php foreach ($sections as $s) echo "<option value='" . htmlspecialchars($s) . "'>"; ?>
                        </datalist>
                    </div>
                    <div class="col-12 col-sm-6 col-md-3<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                        <label class="form-label small text-muted fw-bold">Department</label>
                        <select class="form-select rounded-pill" name="department_id" id="add_department_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                            <option value="">-- Select Department --</option>
                            <?php foreach ($all_departments as $dept): ?>
                                <option value="<?php echo (int)$dept['id']; ?>" <?php if ($is_restricted_role && isset($_SESSION['department_id']) && (int)$_SESSION['department_id'] === (int)$dept['id']) echo 'selected'; ?>><?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-md-3<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                        <label class="form-label small text-muted fw-bold">Technology / Program</label>
                        <select class="form-select rounded-pill" name="technology_id" id="add_technology_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                            <option value="">-- Select Technology --</option>
                            <?php foreach ($all_technologies as $tech): ?>
                                <option value="<?php echo $tech['id']; ?>" data-dept="<?php echo $tech['dept_id']; ?>" <?php if ($is_restricted_role && $user_tech_id == $tech['id']) echo 'selected'; ?>><?php echo htmlspecialchars($tech['tech_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($is_restricted_role): ?>
                        <input type="hidden" name="department_id" value="<?php echo htmlspecialchars($_SESSION['department_id'] ?? ''); ?>">
                        <input type="hidden" name="technology_id" value="<?php echo htmlspecialchars($user_tech_id); ?>">
                    <?php endif; ?>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small text-muted fw-bold">Assigned Fee Plan</label>
                        <select class="form-select rounded-pill border-primary" name="fee_plan_id">
                            <option value="">-- No Plan Assigned --</option>
                            <?php foreach ($all_fee_plans as $plan): ?>
                                <option value="<?php echo $plan['id']; ?>"><?php echo htmlspecialchars($plan['name']); ?> (<?php echo ucfirst($plan['plan_type']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small text-muted fw-bold">Email</label>
                        <input type="email" class="form-control rounded-pill" name="email">
                    </div>
                    <div class="col-12 col-sm-6 col-md-4">
                        <label class="form-label small text-muted fw-bold">Student Phone</label>
                        <input type="tel" class="form-control rounded-pill phone-input" name="phone" id="add_phone">
                    </div>
                    <div class="col-12 col-sm-6 col-md-4">
                        <label class="form-label small text-muted fw-bold">Parent Phone</label>
                        <input type="tel" class="form-control rounded-pill phone-input" name="parent_phone" id="add_parent_phone" placeholder="Twilio Alert Number">
                    </div>
                    
                    <div class="col-12 col-sm-4 col-md-2">
                         <label class="form-label small text-muted fw-bold">Gender</label>
                         <select class="form-select rounded-pill" name="gender">
                             <option value="">Select...</option>
                             <option value="Male">Male</option>
                             <option value="Female">Female</option>
                             <option value="Other">Other</option>
                         </select>
                    </div>
                    <div class="col-12 col-sm-4 col-md-3">
                         <label class="form-label small text-muted fw-bold">Date of Birth</label>
                         <input type="date" class="form-control rounded-pill" name="dob">
                    </div>
                    <div class="col-12 col-sm-4 col-md-3">
                         <label class="form-label small text-muted fw-bold">CNIC / ID Card</label>
                         <input type="text" class="form-control rounded-pill" name="cnic" placeholder="00000-0000000-0">
                    </div>
                    <div class="col-12 col-md-4">
                         <label class="form-label small text-muted fw-bold">Residential Address</label>
                         <input type="text" class="form-control rounded-pill" name="address" placeholder="Main St, City...">
                    </div>

                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small text-muted fw-bold">Enrollment Date</label>
                        <input type="date" class="form-control rounded-pill" name="enrollment_date" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="col-12 mt-4 d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm w-100 w-sm-auto">
                            <i class="fas fa-save me-2"></i>Save Student
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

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
                <select id="classFilter" class="filter-select">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo htmlspecialchars($class); ?>" <?php echo $class_filter === $class ? 'selected' : ''; ?>>
                            Class <?php echo htmlspecialchars($class); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="sectionFilter" class="filter-select">
                    <option value="">All Sections</option>
                    <?php foreach ($sections as $section): ?>
                        <option value="<?php echo htmlspecialchars($section); ?>" <?php echo $section_filter === $section ? 'selected' : ''; ?>>
                            Sec <?php echo htmlspecialchars($section); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="statusFilter" class="filter-select">
                    <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="suspended" <?php echo $status_filter === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                    <option value="graduated" <?php echo $status_filter === 'graduated' ? 'selected' : ''; ?>>Graduated</option>
                    <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Students</option>
                </select>

                <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
                <select id="techFilter" class="filter-select">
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

                <select id="studentLimitFilter" class="filter-select">
                    <option value="12" <?php echo $students_limit === 12 ? 'selected' : ''; ?>>12 / page</option>
                    <option value="24" <?php echo $students_limit === 24 ? 'selected' : ''; ?>>24 / page</option>
                    <option value="48" <?php echo $students_limit === 48 ? 'selected' : ''; ?>>48 / page</option>
                    <option value="96" <?php echo $students_limit === 96 ? 'selected' : ''; ?>>96 / page</option>
                </select>
            </div>

            <!-- Search (Single Row Right) -->
            <div class="search-wrap ms-auto">
                <div class="search-box position-relative d-inline-flex align-items-center">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" id="liveSearch" class="search-input search-input-clearable" placeholder="Search name or roll no..." value="<?php echo htmlspecialchars($search_roll, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>
        </div>
    </div>
