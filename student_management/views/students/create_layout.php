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
    <title>Prepare Admission - ScholarAIMS</title>
    
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
    <link rel="stylesheet" href="assets/vendors/cropperjs/cropper.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= $pageHeaderCssVersion ?>">
    <link rel="stylesheet" href="assets/css/students.css?v=<?= $studentsCssVersion ?>">
</head>
<body class="bg-light">
<?php endif; ?>

<?php if ($isAjax): ?>
<link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
<link rel="stylesheet" href="assets/vendors/cropperjs/cropper.min.css">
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
    <a href="students?context=admission" class="btn btn-outline-secondary rounded-pill px-3 px-md-4 shadow-sm js-btn-load-module text-nowrap" data-module="students.php?context=admission">
        <i class="fas fa-arrow-left me-2"></i>Back to Admissions
    </a>
    <?php
    $createHeaderActions = ob_get_clean();

    renderPageHeader([
        'icon' => 'fas fa-user-plus',
        'title' => 'Prepare Admission',
        'subtitle' => 'Create a provisional admission and generate the complete fee challan schedule',
        'breadcrumb' => [
            ['label' => 'Campus Management'],
            ['html'  => '<a href="students?context=admission" class="js-btn-load-module" data-module="students.php?context=admission">Admission</a>'],
            ['label' => 'Prepare Admission'],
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
    <?php if (!empty($import_details)): ?>
        <div class="alert alert-light border rounded-4 shadow-sm mb-4">
            <div class="fw-bold text-dark mb-2">Import Results</div>
            <ul class="small text-muted mb-0 ps-3">
                <?php foreach (array_slice($import_details, 0, 50) as $detail): ?>
                    <li><?= htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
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
        <!-- Academic session is selected explicitly in Academic Placement below -->
        <input type="hidden" name="require_placement" value="1">

        <div class="row g-3">
            <!-- Single Column: Personal, Father, Academic, and Actions -->
            <div class="col-12">
                <!-- Section 1: Personal Details -->
                <div class="card border-0 shadow-sm rounded-4 mb-3 overflow-hidden">
                    <div class="card-header bg-white border-bottom border-light-subtle py-2 px-3 d-flex align-items-center gap-2">
                        <div class="avatar-icon-sm bg-success bg-opacity-10 text-success rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <i class="fas fa-id-card"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Personal Detail</h6>
                            <span class="text-muted small">Student identity, contact, and residential record</span>
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-3">
                            <div class="col-12 col-md-3 col-xl-2 text-center">
                                <div class="p-2 border rounded-4 bg-light bg-opacity-50 h-100 d-flex flex-column align-items-center justify-content-center">
                                    <div class="position-relative mb-2">
                                        <img id="create_img_preview" src="assets/img/student_default.png" class="rounded-circle border shadow-xs" alt="Student Preview" style="width: 76px; height: 76px; object-fit: cover;">
                                        <label for="create_image_input" class="btn btn-primary position-absolute bottom-0 end-0 rounded-circle p-0 d-flex align-items-center justify-content-center shadow-xs" style="width: 26px; height: 26px; cursor: pointer;" title="Upload Photograph">
                                            <i class="fas fa-camera fa-xs"></i>
                                        </label>
                                        <button type="button" id="btnRemoveStudentImage" class="btn btn-danger position-absolute top-0 end-0 rounded-circle p-0 d-none d-inline-flex align-items-center justify-content-center shadow-xs" style="width: 22px; height: 22px;" title="Remove Photograph" aria-label="Remove photograph">
                                            <i class="fas fa-times fa-xs"></i>
                                        </button>
                                    </div>
                                    <input type="file" name="student_image" id="create_image_input" class="d-none" accept="image/jpeg,image/png,image/webp">
                                    <div class="d-grid gap-1 w-100 px-2">
                                        <button type="button" id="btnChooseImage" class="btn btn-sm btn-outline-primary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;">
                                            <i class="fas fa-upload me-1"></i>Upload Photo
                                        </button>
                                        <button type="button" id="btnLivePhoto" class="btn btn-sm btn-primary rounded-pill px-2 py-0.5" style="font-size: 0.75rem;" data-bs-toggle="modal" data-bs-target="#studentCameraModal">
                                            <i class="fas fa-video me-1"></i>Live Photo
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-md-9 col-xl-10">
                                <div class="row g-3">
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <label class="form-label small text-muted fw-bold mb-1">Student Full Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control rounded-pill" name="name" id="create_name" required placeholder="e.g. John Doe" value="<?= htmlspecialchars($formData['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback small ps-2">Valid student name required (letters, spaces, dots).</div>
                                    </div>
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <label class="form-label small text-muted fw-bold mb-1">Gender <span class="text-danger">*</span></label>
                                        <select class="form-select rounded-pill" name="gender">
                                            <option value="">Select Gender...</option>
                                            <option value="Male" <?= (($formData['gender'] ?? '') === 'Male' ? 'selected' : '') ?>>Male</option>
                                            <option value="Female" <?= (($formData['gender'] ?? '') === 'Female' ? 'selected' : '') ?>>Female</option>
                                            <option value="Other" <?= (($formData['gender'] ?? '') === 'Other' ? 'selected' : '') ?>>Other</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <label class="form-label small text-muted fw-bold mb-1">Date of Birth <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control rounded-pill" name="dob" id="create_dob" value="<?= htmlspecialchars($formData['dob'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback small ps-2">Please enter a valid date of birth.</div>
                                    </div>
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <label class="form-label small text-muted fw-bold mb-1">National ID / CNIC / B-Form <span class="fw-normal">(Optional)</span></label>
                                        <input type="text" class="form-control rounded-pill" name="cnic" id="create_cnic" placeholder="00000-0000000-0" value="<?= htmlspecialchars($formData['cnic'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback small ps-2">If provided, enter a valid Pakistani CNIC / B-Form (00000-0000000-0).</div>
                                    </div>
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <label class="form-label small text-muted fw-bold mb-1">Religion</label>
                                        <select class="form-select rounded-pill" name="religion">
                                            <option value="">Select Religion...</option>
                                            <?php foreach (['Islam', 'Christianity', 'Hinduism', 'Sikhism', 'Other'] as $religionOption): ?>
                                                <option value="<?= htmlspecialchars($religionOption, ENT_QUOTES, 'UTF-8') ?>" <?= (($formData['religion'] ?? '') === $religionOption ? 'selected' : '') ?>>
                                                    <?= htmlspecialchars($religionOption, ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <label class="form-label small text-muted fw-bold mb-1">Nationality <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control rounded-pill" name="nationality" placeholder="e.g. Pakistani" value="<?= htmlspecialchars($formData['nationality'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Place of Birth <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="place_of_birth" placeholder="City / town" value="<?= htmlspecialchars($formData['place_of_birth'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Domicile Location</label>
                                <input type="text" class="form-control rounded-pill js-location-picker" data-location-group="domicile" placeholder="Click to select province, city, district, and area/town" value="<?= htmlspecialchars(implode(' / ', array_filter([$formData['domicile_province'] ?? '', $formData['domicile_city'] ?? '', $formData['domicile_district'] ?? '', $formData['domicile_town'] ?? ''])), ENT_QUOTES, 'UTF-8') ?>" readonly>
                                <input type="hidden" name="domicile_province" value="<?= htmlspecialchars($formData['domicile_province'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="domicile_city" value="<?= htmlspecialchars($formData['domicile_city'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="domicile_district" value="<?= htmlspecialchars($formData['domicile_district'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="domicile_town" value="<?= htmlspecialchars($formData['domicile_town'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Student Email Address</label>
                                <input type="email" class="form-control rounded-pill" name="email" id="create_email" placeholder="student@example.com" value="<?= htmlspecialchars($formData['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="invalid-feedback small ps-2">Please enter a valid email address.</div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Student Mobile Phone <span class="text-danger">*</span></label>
                                <input type="tel" class="form-control rounded-pill phone-input" name="phone" id="create_phone" placeholder="0300 1234567" value="<?= htmlspecialchars($formData['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label small text-muted fw-bold mb-1">Residential Address</label>
                                <textarea class="form-control rounded-4" name="address" rows="2" placeholder="Street address, neighborhood, city..."><?= htmlspecialchars($formData['address'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label small text-muted fw-bold mb-1">Permanent Address <span class="text-danger">*</span></label>
                                <textarea class="form-control rounded-4" name="permanent_address" rows="2" placeholder="Permanent home address..."><?= htmlspecialchars($formData['permanent_address'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Father Details -->
                <div class="card border-0 shadow-sm rounded-4 mb-3 overflow-hidden">
                    <div class="card-header bg-white border-bottom border-light-subtle py-2 px-3 d-flex align-items-center gap-2">
                        <div class="avatar-icon-sm bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <i class="fas fa-user-tie"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Father Details</h6>
                            <span class="text-muted small">Father or guardian information for records and alerts</span>
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Father / Guardian Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="father_name" placeholder="Father or legal guardian's name" value="<?= htmlspecialchars($formData['father_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Father CNIC</label>
                                <input type="text" class="form-control rounded-pill" name="father_cnic" id="create_father_cnic" placeholder="00000-0000000-0" value="<?= htmlspecialchars($formData['father_cnic'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="invalid-feedback small ps-2">Valid Pakistani CNIC required (00000-0000000-0).</div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Father Profession</label>
                                <input type="text" class="form-control rounded-pill" name="father_profession" placeholder="Occupation / profession" value="<?= htmlspecialchars($formData['father_profession'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small text-muted fw-bold mb-1">Parent / Guardian Phone <span class="text-danger">*</span></label>
                                <input type="tel" class="form-control rounded-pill phone-input" name="parent_phone" id="create_parent_phone" placeholder="0300 1234567" value="<?= htmlspecialchars($formData['parent_phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="form-text small text-muted ps-2">Used for guardian contact and student alerts.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Parent / Guardian Email</label>
                                <input type="email" class="form-control rounded-pill" name="parent_email" id="create_parent_email" maxlength="255" placeholder="guardian@example.com" value="<?= htmlspecialchars($formData['parent_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="form-text small text-muted ps-2">Receives fee receipts and concession decisions when provided.</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Previous Academic Record -->
                <?php
                $isPrevAcadSkipped = (($formData['previous_academic_record_status'] ?? 'pending') === 'pending' || !empty($formData['skip_previous_academic']));
                ?>
                <div class="card border-0 shadow-sm rounded-4 mb-3 overflow-hidden" id="section_previous_academic_record">
                    <div class="card-header bg-white border-bottom border-light-subtle py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center gap-2">
                        <div class="avatar-icon-sm bg-info bg-opacity-10 text-info rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <i class="fas fa-certificate"></i>
                        </div>
                        <div>
                            <div class="d-flex align-items-center gap-2">
                                <h6 class="fw-bold mb-0 text-dark">Previous Academic Record</h6>
                                <span id="academic_record_status_badge" class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-0 small <?= $isPrevAcadSkipped ? '' : 'd-none' ?>">
                                    <i class="fas fa-clock me-1"></i>Skipped (Pending)
                                </span>
                            </div>
                            <span class="text-muted small">SSC / TSC record from the physical admission form</span>
                        </div>
                        </div>
                        <div class="d-flex align-items-center gap-2 ms-auto">
                            <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                                <input class="form-check-input cursor-pointer" type="checkbox" role="switch" id="skip_previous_academic" name="skip_previous_academic" value="1" <?= (($formData['previous_academic_record_status'] ?? 'pending') === 'pending' || !empty($formData['skip_previous_academic'])) ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-semibold text-muted user-select-none cursor-pointer" for="skip_previous_academic">
                                    Skip for now (Mark pending)
                                </label>
                            </div>
                            <input type="hidden" name="previous_academic_record_status" id="create_previous_academic_record_status" value="<?= (($formData['previous_academic_record_status'] ?? 'pending') === 'pending' || !empty($formData['skip_previous_academic'])) ? 'pending' : 'complete' ?>">
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <div id="academic_record_pending_note" class="alert alert-warning py-2 px-3 mb-3 small rounded-3 <?= $isPrevAcadSkipped ? '' : 'd-none' ?>">
                            <i class="fas fa-clock me-1 text-warning"></i><strong>Pending:</strong> Academic record documents are awaited. Admission will be recorded with Previous Academic Record Pending.
                        </div>
                        <div class="academic-record-fields-wrap <?= $isPrevAcadSkipped ? 'is-skipped' : '' ?>" id="create_academic_record_fields_wrap">
                            <div class="academic-record-disabled-overlay <?= $isPrevAcadSkipped ? '' : 'd-none' ?>" id="create_academic_record_overlay" title="Section skipped. Uncheck 'Skip for now' to enter academic details.">
                                <div class="academic-record-disabled-badge">
                                    <i class="fas fa-lock text-warning"></i> Section Disabled &mdash; Skipped (Pending Documents)
                                </div>
                            </div>
                            <div class="row g-3" id="create_academic_record_fields">
                            <div class="col-12 col-md-6 col-xl-3">
                                <label class="form-label small text-muted fw-bold mb-1">Exam Passed <span class="text-danger">*</span></label>
                                <?php
                                $examPassedOptions = ['SSC/KHI', 'TSC', 'Ziauddin Board', 'Federal Board', 'O Level', 'Aga Khan Board'];
                                $examPassedValue = trim((string)($formData['ssc_exam_passed'] ?? ''));
                                $examPassedChoice = in_array($examPassedValue, $examPassedOptions, true) ? $examPassedValue : ($examPassedValue !== '' ? 'Other' : '');
                                ?>
                                <input type="hidden" name="ssc_exam_passed" id="create_ssc_exam_passed" value="<?= htmlspecialchars($examPassedValue, ENT_QUOTES, 'UTF-8') ?>" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                                <select class="form-select rounded-pill js-ssc-exam-passed-choice" id="create_ssc_exam_passed_choice" data-target="create_ssc_exam_passed" data-other="create_ssc_exam_passed_other" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                                    <option value="">Select Exam Passed...</option>
                                    <?php foreach ($examPassedOptions as $examPassedOption): ?>
                                        <option value="<?= htmlspecialchars($examPassedOption, ENT_QUOTES, 'UTF-8') ?>" <?= $examPassedChoice === $examPassedOption ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($examPassedOption, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="Other" <?= $examPassedChoice === 'Other' ? 'selected' : '' ?>>Other</option>
                                </select>
                                <input type="text" class="form-control rounded-pill mt-2 <?= $examPassedChoice === 'Other' ? '' : 'd-none' ?>" id="create_ssc_exam_passed_other" placeholder="Enter exam passed" value="<?= htmlspecialchars($examPassedChoice === 'Other' ? $examPassedValue : '', ENT_QUOTES, 'UTF-8') ?>" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <label class="form-label small text-muted fw-bold mb-1">Exam Level <span class="text-danger">*</span></label>
                                <select class="form-select rounded-pill" name="ssc_board" id="create_ssc_board" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                                    <option value="">Select Exam Level...</option>
                                    <?php foreach (['Matric', 'Intermediate'] as $boardOption): ?>
                                        <option value="<?= htmlspecialchars($boardOption, ENT_QUOTES, 'UTF-8') ?>" <?= (($formData['ssc_board'] ?? '') === $boardOption ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($boardOption, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <label class="form-label small text-muted fw-bold mb-1">Roll / Seat No <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="ssc_roll_no" placeholder="Roll or seat no" value="<?= htmlspecialchars($formData['ssc_roll_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <label class="form-label small text-muted fw-bold mb-1">Passing Year <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="ssc_passing_year" id="create_ssc_passing_year" placeholder="e.g. 2026" value="<?= htmlspecialchars($formData['ssc_passing_year'] ?? '', ENT_QUOTES, 'UTF-8') ?>" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                                <div class="invalid-feedback small ps-2">Valid 4-digit passing year required.</div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <label class="form-label small text-muted fw-bold mb-1">Marks Obtained <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="ssc_marks_obtained" id="create_ssc_marks_obtained" placeholder="Obtained" value="<?= htmlspecialchars($formData['ssc_marks_obtained'] ?? '', ENT_QUOTES, 'UTF-8') ?>" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                                <div class="invalid-feedback small ps-2">Obtained marks cannot exceed total.</div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <label class="form-label small text-muted fw-bold mb-1">Total Marks <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="ssc_total_marks" id="create_ssc_total_marks" placeholder="Total" value="<?= htmlspecialchars($formData['ssc_total_marks'] ?? '', ENT_QUOTES, 'UTF-8') ?>" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                                <div class="invalid-feedback small ps-2">Total marks must be a valid number.</div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <label class="form-label small text-muted fw-bold mb-1">Percentage <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="ssc_grade" id="create_ssc_grade" placeholder="Percentage" value="<?= htmlspecialchars($formData['ssc_grade'] ?? '', ENT_QUOTES, 'UTF-8') ?>" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <label class="form-label small text-muted fw-bold mb-1">Grade <span class="text-danger">*</span></label>
                                <select class="form-select rounded-pill" name="ssc_letter_grade" id="create_ssc_letter_grade" <?= $isPrevAcadSkipped ? 'disabled' : '' ?>>
                                    <option value="">Select Grade...</option>
                                    <?php foreach (['A++', 'A+', 'A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'U'] as $gradeOption): ?>
                                        <option value="<?= $gradeOption ?>" <?= (($formData['ssc_letter_grade'] ?? '') === $gradeOption ? 'selected' : '') ?>><?= $gradeOption ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        </div>
                    </div>
                </div>

                <!-- Section 4: Academic Assignment -->
                <div class="card border-0 shadow-sm rounded-4 mb-3 overflow-hidden">
                    <div class="card-header bg-white border-bottom border-light-subtle py-2 px-3 d-flex align-items-center gap-2">
                        <div class="avatar-icon-sm bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <i class="fas fa-graduation-cap"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Academic Placement & Enrollment</h6>
                            <span class="text-muted small">Program, class, roll number, and fee structure assignment</span>
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-3">
                            <div class="col-12 col-md-6 col-xl-4">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label small text-muted fw-bold mb-0">Admission / Form No <span class="text-danger">*</span></label>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-danger d-none" id="btnClearVoucher" style="font-size: 0.775rem;">
                                        <i class="fas fa-times-circle me-1"></i>Clear Voucher
                                    </button>
                                </div>
                                <input type="text" class="form-control rounded-pill" name="admission_form_no" id="create_admission_form_no" required placeholder="Paid Form Voucher No" value="<?= htmlspecialchars($formData['admission_form_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="form-text small" id="admissionVoucherHint">Enter paid form voucher no to fetch saved candidate details.</div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small text-muted fw-bold mb-1">Academic Session <span class="text-danger">*</span></label>
                                <select class="form-select rounded-pill" name="session_id" id="create_session_id" required>
                                    <?php foreach ($sessions as $s): ?>
                                        <option value="<?= (int)$s['id'] ?>" <?= ((int)($formData['session_id'] ?? $active_session_id) === (int)$s['id'] ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8') ?><?= (!empty($s['is_active']) ? ' (Active)' : '') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-6 col-xl-4<?= ($is_restricted_role ? ' d-none' : '') ?>">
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
                            <div class="col-12 col-md-6 col-xl-4<?= ($is_restricted_role ? ' d-none' : '') ?>">
                                <label class="form-label small text-muted fw-bold mb-1">Technology / Program <span class="text-danger">*</span></label>
                                <select class="form-select rounded-pill" name="technology_id" id="create_technology_id" required <?= ($is_restricted_role ? 'disabled' : '') ?>>
                                    <option value="">-- Select Technology / Program --</option>
                                    <?php foreach ($all_technologies as $tech): ?>
                                        <option value="<?= (int)$tech['id'] ?>" data-dept="<?= (int)$tech['dept_id'] ?>" <?= (($formData['technology_id'] ?? '') == $tech['id'] || ($is_restricted_role && $user_tech_id == $tech['id']) ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($tech['tech_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback small ps-2">Technology / Program is required.</div>
                                <div id="techCapacityFeedback" class="mt-2 small px-2.5 py-1.5 rounded-3" style="display: none;"></div>
                            </div>
                            <?php if ($is_restricted_role): ?>
                                <input type="hidden" name="department_id" value="<?= htmlspecialchars((string)($_SESSION['department_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="technology_id" value="<?= (int)$user_tech_id ?>">
                            <?php endif; ?>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small text-muted fw-bold mb-1">Class / Grade <span class="text-danger">*</span></label>
                                <select class="form-select rounded-pill" name="class_name" id="create_class_name" required>
                                    <option value="">-- Select Class --</option>
                                    <?php foreach ($classes as $c): ?>
                                        <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" <?= (($formData['class_name'] ?? '') === $c ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback small ps-2">Class / Grade is required.</div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small text-muted fw-bold mb-1">Section <span class="text-danger">*</span></label>
                                <select class="form-select rounded-pill" name="section" id="create_section" required data-selected-section="<?= htmlspecialchars($formData['section'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                    <option value="">-- Select Section --</option>
                                </select>
                                <div class="invalid-feedback small ps-2">Section is required.</div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small text-muted fw-bold mb-1">Shift <span class="text-danger">*</span></label>
                                <select class="form-select rounded-pill" name="shift" id="create_shift" required>
                                    <option value="">-- Select Shift --</option>
                                    <?php foreach (AcademicShiftService::names($conn, (int)$institution['id']) as $shiftOption): ?>
                                        <option value="<?= htmlspecialchars($shiftOption, ENT_QUOTES, 'UTF-8') ?>" <?= (($formData['shift'] ?? '') === $shiftOption ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($shiftOption, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback small ps-2">Shift is required.</div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small text-muted fw-bold mb-1">Registration / Roll No <span class="text-danger">*</span></label>
                                <input type="text" class="form-control rounded-pill" name="roll_no" id="create_roll_no" required readonly maxlength="50" placeholder="Auto generated from Roll Number & Shift" value="<?= htmlspecialchars($formData['roll_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="old_roll_no" id="create_old_roll_no" value="<?= htmlspecialchars($formData['old_roll_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="roll_auto" value="1">
                                <input type="hidden" name="admission_type" value="<?= htmlspecialchars($formData['admission_type'] ?? 'regular', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="form-text small ps-2" id="rollNumberHint">Select technology, class, section, and shift to generate the next roll number.</div>
                                <div class="invalid-feedback small ps-2">Valid roll number required (up to 50 characters).</div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small text-muted fw-bold mb-1">Enrollment Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control rounded-pill" name="enrollment_date" value="<?= htmlspecialchars($formData['enrollment_date'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small text-muted fw-bold mb-1" for="create_concession_type">
                                    <i class="fas fa-tag me-1 text-warning"></i>Concession / Scholarship
                                </label>
                                <select class="form-select rounded-pill" name="concession_type" id="create_concession_type">
                                    <option value="None" <?= (($formData['concession_type'] ?? 'None') === 'None' ? 'selected' : '') ?>>None (Full Fee)</option>
                                    <option value="Half" <?= (($formData['concession_type'] ?? '') === 'Half' ? 'selected' : '') ?>>Half Freeship (50% off tuition)</option>
                                    <option value="Quarter" <?= (($formData['concession_type'] ?? '') === 'Quarter' ? 'selected' : '') ?>>Quarter Freeship (25% off tuition)</option>
                                    <option value="Full" <?= (($formData['concession_type'] ?? '') === 'Full' ? 'selected' : '') ?>>Full Concession (75% tuition waiver)</option>
                                </select>
                                <div class="form-text small ps-2">Scholarship status from FoxPro/institutional records.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label small text-muted fw-bold mb-1" for="create_admission_remarks">
                                    <i class="fas fa-note-sticky me-1 text-primary"></i>Remarks
                                </label>
                                <textarea class="form-control rounded-3" name="admission_remarks" id="create_admission_remarks" rows="3" maxlength="2000" placeholder="Fee promise, special policy, approval, or other admission notes"><?= htmlspecialchars($formData['admission_remarks'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                                <div class="form-text small ps-2">Saved with this admission record and shown in the student's admission history.</div>
                            </div>
                            <div class="col-12" id="techCapacityOverrideSection" style="display: none;">
                                <div class="p-3 border border-warning rounded-4 bg-warning bg-opacity-10">
                                    <div class="d-flex align-items-center gap-2 mb-2 text-warning-emphasis fw-bold small">
                                        <i class="fas fa-shield-alt text-warning"></i>
                                        <span>Administrative Capacity Override</span>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" name="override_quota" id="create_override_quota" value="1">
                                        <label class="form-check-label small fw-semibold" for="create_override_quota">
                                            Authorize admission beyond program seat capacity
                                        </label>
                                    </div>
                                    <div id="overrideReasonGroup" style="display: none;">
                                        <label class="form-label small text-muted fw-bold mb-1" for="create_override_reason">
                                            Override Reason <span class="text-danger">*</span>
                                        </label>
                                        <input type="text" class="form-control form-control-sm rounded-pill" name="override_quota_reason" id="create_override_reason" placeholder="e.g. Authorized by Principal / Executive Council Exception">
                                        <div class="form-text text-muted small" style="font-size: 0.74rem;">
                                            This override will be permanently logged in the audit trail with your administrative credentials.
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-md-12">
                                <div class="fee-plans-builder-card mb-2">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom border-light-subtle">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="fee-plans-header-icon">
                                                <i class="fas fa-file-invoice-dollar"></i>
                                            </div>
                                            <div>
                                                <label class="form-label small text-dark fw-bold mb-0" style="font-size: 0.925rem;">Assigned Fee Packages</label>
                                                <div class="text-muted" style="font-size: 0.775rem;">Package values come from Fee Management. Only the amount due now is invoiced; future installments or promise balances are stored and issued gradually.</div>
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1.5 shadow-xs d-inline-flex align-items-center gap-1.5" id="btnAddFeePlanRow">
                                            <span>Add Package</span>
                                        </button>
                                    </div>
                                    
                                    <div id="feePlansRowsContainer" class="d-flex flex-column gap-2 mt-2">
                                        <!-- Dynamic fee plan rows will be inserted here -->
                                    </div>
                                    <div id="feePlansEmptyNotice" class="fee-plan-empty-box">
                                        <div class="fw-semibold text-dark">No fee packages assigned yet</div>
                                    </div>
                                    <div id="feePlansPayableSummary" class="fee-plan-total-summary d-none" aria-live="polite">
                                        <div class="fee-plan-summary-row fee-plan-summary-head">
                                            <span>Package</span>
                                            <span>Regular</span>
                                            <span>Concession</span>
                                            <span>Net Payable</span>
                                            <span>First Invoice</span>
                                            <span>Installments</span>
                                        </div>
                                        <div id="feePlansSummaryRows"></div>
                                    </div>
                                    <div class="fee-plan-email-toggle">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <span class="fee-plan-email-icon"><i class="fas fa-envelope"></i></span>
                                            <div class="min-w-0">
                                                <div class="fee-plan-email-title">Email generated invoices</div>
                                                <div class="fee-plan-email-subtitle">Send invoice email to the student after registration.</div>
                                            </div>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="emailGeneratedInvoices" name="email_generated_invoices" value="1" <?= !empty($formData['email_generated_invoices']) ? 'checked' : '' ?>>
                                            <label class="visually-hidden" for="emailGeneratedInvoices">Email generated invoices</label>
                                        </div>
                                    </div>
                                    <div class="fee-plan-email-toggle">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <span class="fee-plan-email-icon"><i class="fas fa-print"></i></span>
                                            <div class="min-w-0">
                                                <div class="fee-plan-email-title">Print generated invoices</div>
                                                <div class="fee-plan-email-subtitle">Open package challans for printing after registration.</div>
                                            </div>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="printGeneratedInvoices" name="print_generated_invoices" value="1" <?= array_key_exists('print_generated_invoices', $formData) ? (!empty($formData['print_generated_invoices']) ? 'checked' : '') : 'checked' ?>>
                                            <label class="visually-hidden" for="printGeneratedInvoices">Print generated invoices</label>
                                        </div>
                                    </div>
                                    <input type="hidden" name="fee_plan_id" id="create_fee_plan_id" value="<?= htmlspecialchars((string)($formData['fee_plan_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 5: Documents Checklist -->
                <div class="card border-0 shadow-sm rounded-4 mb-3 overflow-hidden">
                    <div class="card-header bg-white border-bottom border-light-subtle py-2 px-3 d-flex align-items-center gap-2">
                        <div class="avatar-icon-sm bg-warning bg-opacity-10 text-warning rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <i class="fas fa-clipboard-check"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Documents Submitted</h6>
                            <span class="text-muted small">Optional checklist for the physical admission file</span>
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="row g-2 align-items-stretch">
                                    <?php
                                    $docChecks = [
                                        'docs_provisional_certificate' => 'Provisional certificate',
                                        'docs_marks_sheet' => 'Marks sheet',
                                        'docs_photographs' => '4 x Photographs',
                                        'docs_cnic_bform' => 'Student CNIC / Form-B / birth certificate / parent CNIC',
                                        'docs_migration_certificate' => 'Migration certificate',
                                    ];
                                    foreach ($docChecks as $field => $label):
                                        $docColClass = ($field === 'docs_cnic_bform') ? 'col-12 col-lg-6' : 'col-12 col-md-6 col-lg-3';
                                    ?>
                                        <div class="<?= $docColClass ?>">
                                            <div class="form-check rounded-3 border bg-light bg-opacity-50 px-3 py-2 h-100 d-flex align-items-center gap-2">
                                                <input class="form-check-input flex-shrink-0 mt-0 ms-0" type="checkbox" name="<?= htmlspecialchars($field, ENT_QUOTES, 'UTF-8') ?>" value="1" id="create_<?= htmlspecialchars($field, ENT_QUOTES, 'UTF-8') ?>" <?= !empty($formData[$field]) ? 'checked' : '' ?>>
                                                <label class="form-check-label small lh-sm" for="create_<?= htmlspecialchars($field, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end mb-3">
                    <button type="submit" id="btnSubmitStudent" class="btn btn-primary rounded-pill py-2 px-5 fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2 text-nowrap">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>Create Admission &amp; Challans</span>
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<?php require __DIR__ . '/modals/import_csv_modal.php'; ?>

<div class="modal fade" id="studentCameraModal" tabindex="-1" aria-labelledby="studentCameraModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content student-camera-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="studentCameraModalLabel"><i class="fas fa-camera me-2 text-primary"></i>Take Student Photo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="studentCameraError" class="alert alert-warning d-none mb-3"></div>
                <div id="studentCameraQuality" class="student-camera-quality student-camera-quality-neutral mb-2" aria-live="polite">
                    <span class="student-camera-quality-title">Position face inside frame</span>
                    <span class="student-camera-quality-detail">Keep the face centered with clear light.</span>
                </div>
                <div class="student-camera-stage">
                    <video id="studentCameraVideo" class="student-camera-video" autoplay playsinline muted></video>
                    <img id="studentCameraCropImage" class="student-camera-crop d-none" alt="Captured student photo">
                    <div class="student-camera-ratio-badge" aria-hidden="true">1:1 Square</div>
                    <div class="student-camera-guide" aria-hidden="true"></div>
                </div>
            </div>
            <div class="modal-footer d-flex flex-wrap justify-content-between gap-2">
                <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Cancel</button>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" id="btnRetakeStudentPhoto" class="btn btn-outline-primary rounded-pill d-none">
                        <i class="fas fa-rotate-left me-1"></i>Retake
                    </button>
                    <button type="button" id="btnCaptureStudentPhoto" class="btn btn-primary rounded-pill">
                        <i class="fas fa-camera me-1"></i>Capture
                    </button>
                    <button type="button" id="btnUseStudentPhoto" class="btn btn-success rounded-pill d-none">
                        <i class="fas fa-check me-1"></i>Use Photo
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Dependencies & Module JavaScript -->
<script src="assets/vendors/intl-tel-input/js/intlTelInput.min.js"></script>
<script src="assets/vendors/cropperjs/cropper.min.js"></script>
<?php if (!$isAjax): ?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>

<script nonce="<?= CSP_NONCE ?>">
    window.currentCsrfToken = "<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>";
    window.USER_TECH_ID = "<?= $is_restricted_role ? (int)$user_tech_id : '' ?>";
    window.INST_CURRENCY_SYMBOL = <?= json_encode(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.') ?>;
    window.scholarStudentCreateClassSections = <?= json_encode($class_sections ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.allFeePlansData = <?= json_encode($all_fee_plans ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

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
        window.reportStaffTransfer?.('credentials');
        document.body.removeChild(link);
    })();
    <?php endif; ?>
</script>
<script src="assets/js/students.js?v=<?= getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>
<script src="assets/js/student_create.js?v=<?= getAssetVersion() . '_' . (file_exists(__DIR__ . '/../../assets/js/student_create.js') ? filemtime(__DIR__ . '/../../assets/js/student_create.js') : '1') ?>" nonce="<?= CSP_NONCE ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
