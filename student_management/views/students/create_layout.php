<?php
/**
 * Add Student Presentation Shell View Partial
 * ScholarAIMS Enterprise Architecture
 */

require_once __DIR__ . '/../layout/page_header.php';

$studentsCssFile = __DIR__ . '/../../assets/css/students.css';
$studentsCssVersion = getAssetVersion() . '_' . (file_exists($studentsCssFile) ? filemtime($studentsCssFile) : '1');
$pageHeaderCssFile = __DIR__ . '/../../assets/css/page_header.css';
$pageHeaderCssVersion = getAssetVersion() . '_' . (file_exists($pageHeaderCssFile) ? filemtime($pageHeaderCssFile) : '1');
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Student - ScholarAIMS</title>
    
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= $pageHeaderCssVersion ?>">
    <link rel="stylesheet" href="assets/css/students.css?v=<?= $studentsCssVersion ?>">
</head>
<body class="bg-light">
<?php endif; ?>

<?php if ($isAjax): ?>
<link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= $pageHeaderCssVersion ?>">
<link rel="stylesheet" href="assets/css/students.css?v=<?= $studentsCssVersion ?>">
<?php endif; ?>

<div class="sa-module-page students-create-page-wrap py-2">
    <?php
    ob_start();
    ?>
    <button type="button" class="btn btn-primary rounded-pill px-3 px-md-4 shadow-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#importModal">
        <i class="fas fa-file-import me-2"></i>Import
    </button>
    <a href="students" class="btn btn-outline-secondary rounded-pill px-3 px-md-4 shadow-sm js-btn-load-module text-nowrap" data-module="students.php">
        <i class="fas fa-arrow-left me-2"></i>Back to Students
    </a>
    <?php
    $createHeaderActions = ob_get_clean();

    renderPageHeader([
        'icon' => 'fas fa-user-plus',
        'title' => 'Add Student',
        'subtitle' => 'Enroll and register a new student record into your institution directory',
        'breadcrumb' => [
            ['label' => 'Academic'],
            ['html'  => '<a href="students" class="js-btn-load-module" data-module="students.php">Students</a>'],
            ['label' => 'Add Student'],
        ],
        'actions' => $createHeaderActions,
    ]);
    ?>

    <!-- Feedback Banner (if server-side message exists) -->
    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= ($messageType === 'success' ? 'success' : 'danger') ?> alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-<?= ($messageType === 'success' ? 'check-circle' : 'exclamation-triangle') ?> fa-lg me-3"></i>
                <div class="fw-semibold"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div id="studentCreateFeedback" class="d-none alert alert-danger rounded-4 shadow-sm mb-4" role="alert">
        <div class="d-flex align-items-center">
            <i class="fas fa-exclamation-triangle fa-lg me-3"></i>
            <div id="studentCreateFeedbackMsg" class="fw-semibold"></div>
        </div>
    </div>

    <!-- Main Creation Form -->
    <form id="createStudentForm" data-ajax-self method="POST" action="student_create.php" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="action" value="add_student">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

        <div class="row g-4">
            <!-- Left Column: Academic & Personal Information -->
            <div class="col-12 col-xl-8">
                <!-- Section 1: Academic Assignment -->
                <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden">
                    <div class="card-header bg-white border-bottom border-light-subtle py-3 px-4 d-flex align-items-center gap-2">
                        <div class="avatar-icon-sm bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <i class="fas fa-graduation-cap"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Academic Placement & Enrollment</h6>
                            <span class="text-muted small">Program, class, roll number, and fee structure assignment</span>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Registration / Roll No <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="roll_no" id="create_roll_no" required readonly placeholder="Auto generated from Roll Number Settings" value="<?= htmlspecialchars($formData['roll_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="old_roll_no" id="create_old_roll_no" value="<?= htmlspecialchars($formData['old_roll_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="roll_auto" value="1">
                                <input type="hidden" name="shift" value="<?= htmlspecialchars($formData['shift'] ?? 'Morning', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="admission_type" value="<?= htmlspecialchars($formData['admission_type'] ?? 'regular', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="form-text small ps-2" id="rollNumberHint">Select class, section, and program to generate the next roll number.</div>
                                <div class="invalid-feedback small ps-2">Roll number could not be generated.</div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Enrollment Date</label>
                                <input type="date" class="form-control rounded-pill" name="enrollment_date" value="<?= htmlspecialchars($formData['enrollment_date'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Class / Grade</label>
                                <select class="form-select rounded-pill" name="class_name" id="create_class_name">
                                    <option value="">-- Select Class --</option>
                                    <?php foreach ($classes as $c): ?>
                                        <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" <?= (($formData['class_name'] ?? '') === $c ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Section</label>
                                <select class="form-select rounded-pill" name="section" id="create_section" data-selected-section="<?= htmlspecialchars($formData['section'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                    <option value="">-- Select Section --</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-6<?= ($is_restricted_role ? ' d-none' : '') ?>">
                                <label class="form-label small text-muted fw-bold mb-1">Program Group</label>
                                <select class="form-select rounded-pill" name="department_id" id="create_department_id" <?= ($is_restricted_role ? 'disabled' : '') ?>>
                                    <option value="">-- Select Program Group --</option>
                                    <?php foreach ($all_departments as $dept): ?>
                                        <option value="<?= (int)$dept['id'] ?>" <?= (($formData['department_id'] ?? '') == $dept['id'] || ($is_restricted_role && isset($_SESSION['department_id']) && (int)$_SESSION['department_id'] === (int)$dept['id']) ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-6<?= ($is_restricted_role ? ' d-none' : '') ?>">
                                <label class="form-label small text-muted fw-bold mb-1">Technology / Program</label>
                                <select class="form-select rounded-pill" name="technology_id" id="create_technology_id" <?= ($is_restricted_role ? 'disabled' : '') ?>>
                                    <option value="">-- Select Technology / Program --</option>
                                    <?php foreach ($all_technologies as $tech): ?>
                                        <option value="<?= (int)$tech['id'] ?>" data-dept="<?= (int)$tech['dept_id'] ?>" <?= (($formData['technology_id'] ?? '') == $tech['id'] || ($is_restricted_role && $user_tech_id == $tech['id']) ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($tech['tech_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php if ($is_restricted_role): ?>
                                <input type="hidden" name="department_id" value="<?= htmlspecialchars((string)($_SESSION['department_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="technology_id" value="<?= (int)$user_tech_id ?>">
                            <?php endif; ?>
                            <div class="col-12 col-md-12">
                                <label class="form-label small text-muted fw-bold mb-1">Assigned Fee Plan</label>
                                <select class="form-select rounded-pill border-primary border-opacity-50" name="fee_plan_id" id="create_fee_plan_id">
                                    <option value="">-- No Fee Plan Assigned (Optional) --</option>
                                    <?php foreach ($all_fee_plans as $plan): ?>
                                        <option value="<?= (int)$plan['id'] ?>"
                                            data-short-code="<?= htmlspecialchars($plan['short_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-total-amount="<?= (float)($plan['total_amount'] ?? 0) ?>"
                                            <?= (($formData['fee_plan_id'] ?? '') == $plan['id'] ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($plan['formatted_label'] ?? ($plan['name'] . ' (' . ucfirst($plan['plan_type']) . ')'), ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text small text-muted ps-2">Assigning a fee plan automates recurring tuition invoice generation.</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Personal Details -->
                <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden">
                    <div class="card-header bg-white border-bottom border-light-subtle py-3 px-4 d-flex align-items-center gap-2">
                        <div class="avatar-icon-sm bg-success bg-opacity-10 text-success rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <i class="fas fa-id-card"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Personal Identity</h6>
                            <span class="text-muted small">Student personal information, gender, and family record</span>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Student Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="name" id="create_name" required placeholder="e.g. John Doe" value="<?= htmlspecialchars($formData['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="invalid-feedback small ps-2">Valid student name required (letters, spaces, dots).</div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Father / Guardian Name</label>
                                <input type="text" class="form-control rounded-pill" name="father_name" placeholder="Father or legal guardian's name" value="<?= htmlspecialchars($formData['father_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small text-muted fw-bold mb-1">Gender</label>
                                <select class="form-select rounded-pill" name="gender">
                                    <option value="">Select Gender...</option>
                                    <option value="Male" <?= (($formData['gender'] ?? '') === 'Male' ? 'selected' : '') ?>>Male</option>
                                    <option value="Female" <?= (($formData['gender'] ?? '') === 'Female' ? 'selected' : '') ?>>Female</option>
                                    <option value="Other" <?= (($formData['gender'] ?? '') === 'Other' ? 'selected' : '') ?>>Other</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small text-muted fw-bold mb-1">Date of Birth</label>
                                <input type="date" class="form-control rounded-pill" name="dob" value="<?= htmlspecialchars($formData['dob'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small text-muted fw-bold mb-1">National ID / CNIC / B-Form</label>
                                <input type="text" class="form-control rounded-pill" name="cnic" placeholder="00000-0000000-0" value="<?= htmlspecialchars($formData['cnic'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label small text-muted fw-bold mb-1">Residential Address</label>
                                <textarea class="form-control rounded-4" name="address" rows="2" placeholder="Street address, neighborhood, city..."><?= htmlspecialchars($formData['address'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Contact & Alerts -->
                <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden">
                    <div class="card-header bg-white border-bottom border-light-subtle py-3 px-4 d-flex align-items-center gap-2">
                        <div class="avatar-icon-sm bg-info bg-opacity-10 text-info rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <i class="fas fa-phone-alt"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Contact Information & Messaging Channels</h6>
                            <span class="text-muted small">Phone numbers for automated SMS/WhatsApp alerts and email notifications</span>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label small text-muted fw-bold mb-1">Student Email Address</label>
                                <input type="email" class="form-control rounded-pill" name="email" id="create_email" placeholder="student@example.com" value="<?= htmlspecialchars($formData['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="invalid-feedback small ps-2">Please enter a valid email address.</div>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small text-muted fw-bold mb-1">Student Mobile Phone</label>
                                <input type="tel" class="form-control rounded-pill phone-input" name="phone" id="create_phone" placeholder="0300 1234567" value="<?= htmlspecialchars($formData['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small text-muted fw-bold mb-1">Parent / Guardian Alert Phone</label>
                                <input type="tel" class="form-control rounded-pill phone-input" name="parent_phone" id="create_parent_phone" placeholder="Twilio/SMS Alert Number" value="<?= htmlspecialchars($formData['parent_phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="form-text small text-muted ps-2">Receives automated attendance and fee challan SMS.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Photograph & Summary -->
            <div class="col-12 col-xl-4">
                <!-- Photograph Card -->
                <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden">
                    <div class="card-header bg-white border-bottom border-light-subtle py-3 px-4 d-flex align-items-center gap-2">
                        <div class="avatar-icon-sm bg-warning bg-opacity-10 text-warning rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <i class="fas fa-camera"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Profile Photograph</h6>
                            <span class="text-muted small">Student ID & Portal picture</span>
                        </div>
                    </div>
                    <div class="card-body p-4 text-center">
                        <div class="position-relative d-inline-block mb-3">
                            <img id="create_img_preview" src="assets/img/student_default.png" class="rounded-circle border shadow-sm" alt="Student Preview" style="width: 140px; height: 140px; object-fit: cover;">
                            <label for="create_image_input" class="btn btn-primary position-absolute bottom-0 end-0 rounded-circle p-0 d-flex align-items-center justify-content-center shadow" style="width: 40px; height: 40px; cursor: pointer;" title="Upload Photograph">
                                <i class="fas fa-camera"></i>
                            </label>
                        </div>
                        <div>
                            <input type="file" name="student_image" id="create_image_input" class="form-control form-control-sm rounded-pill d-none" accept="image/jpeg,image/png,image/webp">
                            <button type="button" id="btnChooseImage" class="btn btn-sm btn-outline-primary rounded-pill px-3 mb-2">
                                <i class="fas fa-upload me-1"></i> Choose Image
                            </button>
                            <div class="text-muted small">Allowed formats: JPG, PNG, WebP (Max 2MB).</div>
                        </div>
                    </div>
                </div>

                <!-- Account Credentials Information Card -->
                <div class="card border-0 shadow-sm rounded-4 mb-4 bg-primary bg-opacity-10 border border-primary border-opacity-25">
                    <div class="card-body p-4">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="fas fa-key text-primary"></i>
                            <h6 class="fw-bold mb-0 text-primary">Automated Student Account</h6>
                        </div>
                        <p class="text-muted small mb-0">
                            Upon registration, ScholarAIMS automatically provisions a student portal account with a secure temporary password. The generated credentials will be confirmed immediately following submission.
                        </p>
                    </div>
                </div>

                <!-- Action Card -->
                <div class="card border-0 shadow-sm rounded-4 sticky-top" style="top: 80px;">
                    <div class="card-body p-4">
                        <div class="d-grid gap-2">
                            <button type="submit" id="btnSubmitStudent" class="btn btn-primary rounded-pill py-2.5 fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2">
                                <i class="fas fa-save"></i>
                                <span>Register Student</span>
                            </button>
                            <a href="students" class="btn btn-outline-secondary rounded-pill py-2.5 js-btn-load-module d-flex align-items-center justify-content-center gap-2" data-module="students.php">
                                <i class="fas fa-times"></i>
                                <span>Cancel & Return</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<?php require __DIR__ . '/modals/import_csv_modal.php'; ?>

<!-- Dependencies & Module JavaScript -->
<script src="assets/vendors/intl-tel-input/js/intlTelInput.min.js"></script>
<?php if (!$isAjax): ?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>

<script nonce="<?= CSP_NONCE ?>">
    window.currentCsrfToken = "<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>";
    window.USER_TECH_ID = "<?= $is_restricted_role ? (int)$user_tech_id : '' ?>";
    window.scholarStudentCreateClassSections = <?= json_encode($class_sections ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    <?php if (!empty($auto_download_csv)): ?>
    (function() {
        const csvContent = <?= json_encode($auto_download_csv) ?>;
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.setAttribute("href", url);
        link.setAttribute("download", "Imported_Credentials_<?= date('Y-m-d') ?>.csv");
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    })();
    <?php endif; ?>
</script>
<script src="assets/js/students.js?v=<?= getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>
<script src="assets/js/student_create.js?v=<?= getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
