<?php
require_once __DIR__ . '/../layout/page_header.php';
$locationPostUrl = getAppBaseUrl() . 'student_management/student_locations.php';
$studentsCssFile = __DIR__ . '/../../assets/css/students.css';
$studentsCssVersion = getAssetVersion() . '_' . (file_exists($studentsCssFile) ? filemtime($studentsCssFile) : '1');
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admission Locations - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/students.css?v=<?= $studentsCssVersion ?>">
</head>
<body class="bg-light">
<?php endif; ?>

<?php if ($isAjax): ?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
<link rel="stylesheet" href="assets/css/students.css?v=<?= $studentsCssVersion ?>">
<?php endif; ?>

<link rel="stylesheet" href="assets/css/admission_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/admission_workspace.css') ?>">
<div class="sa-module-page adm-workspace adm-locations students-create-page-wrap py-2">
    <?php
    ob_start();
    ?>
    <a href="admission-form-vouchers" class="btn btn-primary rounded-pill px-3 px-md-4 shadow-sm js-btn-load-module" data-module="admission_form_vouchers.php">
        <i class="fas fa-clipboard-list me-2"></i>Admission Intake
    </a>
    <?php
    $actions = ob_get_clean();
    renderPageHeader([
        'icon' => 'fas fa-map-location-dot',
        'title' => 'Admission locations',
        'subtitle' => 'Manage the address options applicants can select on admission forms.',
        'breadcrumb' => [
            ['label' => 'Campus Management'],
            ['label' => 'Admission'],
            ['label' => 'Locations'],
        ],
        'actions' => $actions,
    ]);
    ?>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= $e($messageType) ?> rounded-4 shadow-sm mb-3"><?= $e($message) ?></div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-3">
            <h3 class="adm-section-title"><i class="ti ti-map-pin" aria-hidden="true"></i>Add a location</h3>
            <form method="post" action="<?= $e($locationPostUrl) ?>" class="row g-3 align-items-end">
                <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="add_location">
                <div class="col-12 col-md-6 col-xl-2">
                    <label for="adm-province" class="form-label small fw-bold text-muted mb-1">Province / State</label>
                    <input id="adm-province" type="text" name="province" class="form-control rounded-pill" placeholder="e.g. Sindh" required>
                </div>
                <div class="col-12 col-md-6 col-xl-2">
                    <label for="adm-city" class="form-label small fw-bold text-muted mb-1">City</label>
                    <input id="adm-city" type="text" name="city" class="form-control rounded-pill" placeholder="e.g. Karachi" required>
                </div>
                <div class="col-12 col-md-6 col-xl-2">
                    <label for="adm-district" class="form-label small fw-bold text-muted mb-1">District <span class="fw-normal">(optional)</span></label>
                    <input id="adm-district" type="text" name="district" class="form-control rounded-pill" placeholder="e.g. Karachi Central">
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label for="adm-area" class="form-label small fw-bold text-muted mb-1">Area / Town <span class="fw-normal">(optional)</span></label>
                    <input id="adm-area" type="text" name="area" class="form-control rounded-pill" placeholder="e.g. Nazimabad">
                </div>
                <div class="col-12 col-xl-3">
                    <button type="submit" class="btn btn-primary rounded-pill w-100">
                        <i class="fas fa-plus me-2"></i>Add Location
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-header bg-white border-bottom border-light-subtle px-3 py-3 d-flex justify-content-between align-items-center">
            <div>
                <h6 class="fw-bold mb-0 text-dark">Saved locations</h6>
                <div class="small text-muted">Edit a row directly, then save it. Active rows appear in the Add/Edit Student location popup.</div>
            </div>
            <span class="badge rounded-pill text-bg-light border"><?= count($locations) ?> rows</span>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Province / State</th>
                        <th>City</th>
                        <th>District</th>
                        <th>Area / Town</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($locations)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No locations added yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($locations as $row): ?>
                        <?php $editFormId = 'editLocation' . (int)$row['id']; ?>
                        <tr>
                            <td><input form="<?= $editFormId ?>" type="text" name="province" class="form-control form-control-sm" value="<?= $e($row['province']) ?>" aria-label="Province or state" required></td>
                            <td><input form="<?= $editFormId ?>" type="text" name="city" class="form-control form-control-sm" value="<?= $e($row['city']) ?>" aria-label="City" required></td>
                            <td><input form="<?= $editFormId ?>" type="text" name="district" class="form-control form-control-sm" value="<?= $e($row['district']) ?>" placeholder="Optional" aria-label="District"></td>
                            <td><input form="<?= $editFormId ?>" type="text" name="area" class="form-control form-control-sm" value="<?= $e($row['area']) ?>" placeholder="Optional" aria-label="Area or town"></td>
                            <td>
                                <span class="badge rounded-pill <?= (int)$row['is_active'] === 1 ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= (int)$row['is_active'] === 1 ? 'Active' : 'Hidden' ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <form method="post" action="<?= $e($locationPostUrl) ?>" id="<?= $editFormId ?>" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="edit_location">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-primary rounded-pill px-3">Save</button>
                                </form>
                                <form method="post" action="<?= $e($locationPostUrl) ?>" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="toggle_location">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= (int)$row['is_active'] === 1 ? 0 : 1 ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                                        <?= (int)$row['is_active'] === 1 ? 'Hide' : 'Show' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if (!$isAjax): ?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
