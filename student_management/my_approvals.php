<?php
/** ScholarAIMS - targeted fee-concession approval inbox. */
ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/FeeExemptionService.php');
require_once __DIR__ . '/views/layout/page_header.php';

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');
requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'message' => 'Unauthorized']);

if (!checkPermission('approve_fee_exemption')) {
    http_response_code(403);
    if ($isAjax) exit(json_encode(['success' => false, 'message' => 'Access Denied: Approve Fee Concessions permission is required.']));
    die("<div class='alert alert-danger m-4'>Error 403: Access Denied. Approve Fee Concessions permission is required.</div>");
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institutionId = (int)$institution['id'];
$sessionId = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$userId = (int)($_SESSION['user_id'] ?? 0);
$canManageAssignments = checkPermission('staff_management');
$allowedTabs = ['pending', 'approved', 'rejected', 'all'];
if ($canManageAssignments) $allowedTabs[] = 'assignment_required';
$tab = strtolower(trim((string)($_GET['tab'] ?? 'pending')));
if (!in_array($tab, $allowedTabs, true)) $tab = 'pending';
$search = trim((string)($_GET['q'] ?? ''));

$service = new FeeExemptionService($conn, $institutionId, $sessionId);
$counts = $service->getMyApprovalsCounts($userId, $canManageAssignments);
$requests = $service->getMyApprovals($userId, ['tab' => $tab, 'q' => $search], $canManageAssignments);

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$concessionName = static fn($value): string => (string)$value === 'LumpSum10' ? 'Lump-sum 10%' : (string)$value;
$scopeLabel = static fn(array $row): string => match ((string)($row['requested_fee_scope'] ?? '')) {
    'admission' => 'Admission fee',
    'tuition' => 'Tuition fee',
    'both' => 'Admission + tuition',
    default => (string)($row['requested_concession_type'] ?? '') === 'Exempted' ? 'Admission + tuition' : 'Tuition fee',
};
$tabUrl = static function (string $targetTab) use ($search): string {
    $url = 'my_approvals.php?tab=' . rawurlencode($targetTab);
    return $search === '' ? $url : $url . '&q=' . rawurlencode($search);
};

ob_start();
?>
<div class="approval-header-actions" aria-label="Approval queue summary">
    <?php if ($canManageAssignments && !empty($counts['assignment_required'])): ?>
        <a href="<?= $h($tabUrl('assignment_required')) ?>" data-module="<?= $h($tabUrl('assignment_required')) ?>" class="approval-summary-pill approval-summary-warning">
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i><span><strong><?= (int)$counts['assignment_required'] ?></strong> need assignment</span>
        </a>
    <?php endif; ?>
    <span class="approval-summary-pill"><i class="fas fa-clock" aria-hidden="true"></i><span><strong><?= (int)$counts['pending'] ?></strong> pending</span></span>
</div>
<?php $headerActions = ob_get_clean(); ?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Approvals - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/my_approvals.css?v=<?= filemtime(__DIR__ . '/assets/css/my_approvals.css') ?>">
</head>
<body class="bg-light">
<?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
<link rel="stylesheet" href="assets/css/my_approvals.css?v=<?= filemtime(__DIR__ . '/assets/css/my_approvals.css') ?>">
<?php endif; ?>

<div class="sa-module-page approvals-page">
    <?php renderPageHeader([
        'icon' => 'fas fa-clipboard-check',
        'title' => 'My Approvals',
        'subtitle' => 'Review fee-concession requests assigned to your account.',
        'actions' => $headerActions,
    ]); ?>

    <section class="sa-card approval-card" aria-labelledby="approvalQueueTitle">
        <h3 id="approvalQueueTitle" class="visually-hidden">Approval queue</h3>
        <div class="approval-toolbar">
            <nav class="approval-tabs" aria-label="Approval status">
                <a class="approval-tab <?= $tab === 'pending' ? 'active' : '' ?>" href="<?= $h($tabUrl('pending')) ?>" data-module="<?= $h($tabUrl('pending')) ?>" <?= $tab === 'pending' ? 'aria-current="page"' : '' ?>>Pending <span><?= (int)$counts['pending'] ?></span></a>
                <?php if ($canManageAssignments): ?>
                    <a class="approval-tab <?= $tab === 'assignment_required' ? 'active' : '' ?>" href="<?= $h($tabUrl('assignment_required')) ?>" data-module="<?= $h($tabUrl('assignment_required')) ?>" <?= $tab === 'assignment_required' ? 'aria-current="page"' : '' ?>>Assignment Required <span class="approval-count-warning"><?= (int)$counts['assignment_required'] ?></span></a>
                <?php endif; ?>
                <a class="approval-tab <?= $tab === 'approved' ? 'active' : '' ?>" href="<?= $h($tabUrl('approved')) ?>" data-module="<?= $h($tabUrl('approved')) ?>" <?= $tab === 'approved' ? 'aria-current="page"' : '' ?>>Approved <span><?= (int)$counts['approved'] ?></span></a>
                <a class="approval-tab <?= $tab === 'rejected' ? 'active' : '' ?>" href="<?= $h($tabUrl('rejected')) ?>" data-module="<?= $h($tabUrl('rejected')) ?>" <?= $tab === 'rejected' ? 'aria-current="page"' : '' ?>>Rejected <span><?= (int)$counts['rejected'] ?></span></a>
                <a class="approval-tab <?= $tab === 'all' ? 'active' : '' ?>" href="<?= $h($tabUrl('all')) ?>" data-module="<?= $h($tabUrl('all')) ?>" <?= $tab === 'all' ? 'aria-current="page"' : '' ?>>All <span><?= (int)$counts['total'] ?></span></a>
            </nav>

            <form method="get" action="my_approvals.php" class="approval-search" role="search">
                <input type="hidden" name="tab" value="<?= $h($tab) ?>">
                <i class="fas fa-search" aria-hidden="true"></i>
                <label class="visually-hidden" for="approvalSearch">Search approvals</label>
                <input id="approvalSearch" type="text" name="q" placeholder="Search student, roll or reference" value="<?= $h($search) ?>">
                <?php if ($search !== ''): ?><a href="my_approvals.php?tab=<?= $h($tab) ?>" data-module="my_approvals.php?tab=<?= $h($tab) ?>" class="approval-search-clear" aria-label="Clear search"><i class="fas fa-times" aria-hidden="true"></i></a><?php endif; ?>
            </form>
        </div>

        <div class="table-responsive">
            <table class="sa-table approval-table">
                <thead><tr><th>Request</th><th>Student</th><th>Concession</th><th>Reason / office order</th><th>Requested by</th><th>Assignment</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                <?php if (empty($requests)): ?>
                    <tr><td colspan="8" class="approval-empty-cell"><div class="approval-empty-state">
                        <span class="approval-empty-icon"><i class="fas fa-clipboard-check" aria-hidden="true"></i></span>
                        <h4>No <?= $tab === 'assignment_required' ? 'unassigned' : ($tab !== 'all' ? $h($tab) : '') ?> approvals found</h4>
                        <p><?= $tab === 'assignment_required' ? 'Every active request currently has an eligible approver.' : 'Concession requests assigned to your account will appear here.' ?></p>
                    </div></td></tr>
                <?php else: ?>
                    <?php foreach ($requests as $row):
                        $caseState = (string)$row['status'];
                        $myStatus = (string)($row['assignment_status'] ?? 'pending');
                    ?>
                    <tr>
                        <td><strong class="approval-reference"><?= $h($row['authority_reference']) ?></strong></td>
                        <td><strong><?= $h($row['student_name']) ?></strong><small><?= $h($row['provisional_reference'] ?: $row['roll_no']) ?></small><small><?= $h($row['technology_name'] ?: $row['class_name']) ?></small></td>
                        <td><span class="approval-badge approval-badge-primary"><?= $h($concessionName($row['requested_concession_type'])) ?></span><small><?= $h($scopeLabel($row)) ?></small></td>
                        <td><span><?= $h($row['reason']) ?></span><?php if (!empty($row['external_reference'])): ?><small>Order: <?= $h($row['external_reference']) ?></small><?php endif; ?></td>
                        <td><span><?= $h($row['requested_by_name'] ?: 'System user') ?></span><small><?= $h(date('M d, Y h:i A', strtotime((string)$row['requested_at']))) ?></small></td>
                        <td>
                            <?php if (!empty($row['assignment_required'])): ?>
                                <span class="approval-badge approval-badge-warning"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Required</span>
                            <?php else: ?>
                                <span class="approval-badge approval-badge-<?= $myStatus === 'completed' ? 'success' : ($myStatus === 'closed' ? 'neutral' : 'info') ?>"><?= $h(ucfirst($myStatus)) ?></span>
                                <?php if ($myStatus === 'completed'): ?><small>Decided by you</small><?php elseif ($myStatus === 'closed'): ?><small>Decided by peer</small><?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td><span class="approval-badge approval-badge-<?= $caseState === 'approved' ? 'success' : ($caseState === 'rejected' ? 'danger' : 'warning') ?>"><?= $h(ucfirst($caseState)) ?></span></td>
                        <td class="text-end"><a class="btn <?= !empty($row['assignment_required']) ? 'sa-btn-primary' : 'sa-btn-outline' ?> approval-action" href="<?= $h(getAppBaseUrl()) ?>fee-concession-case?id=<?= (int)$row['id'] ?>" target="_blank" rel="noopener"><i class="fas <?= !empty($row['assignment_required']) ? 'fa-user-plus' : 'fa-file-lines' ?>" aria-hidden="true"></i><?= !empty($row['assignment_required']) ? 'Assign' : 'View file' ?></a></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php if (!$isAjax): ?>
<?php include('../includes/toast_notifications.php'); ?>
</body>
</html>
<?php endif; ?>
<?php ob_end_flush(); ?>
