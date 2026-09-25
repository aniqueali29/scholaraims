<?php
/**
 * Admission Form Vouchers
 * Pre-admission Rs.1000 form fee vouchers created before student registration.
 */

ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/AdmissionFormVoucherService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

$can_manage_finance = checkPermission('finance') || checkPermission('fee_invoices');
$can_view_invoices = checkPermission('fee_invoices');
if (!$can_manage_finance) {
    http_response_code(403);
    die('Access Denied.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {
    $inst_tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

$service = new AdmissionFormVoucherService($conn, $institution_id, $active_session_id, $inst_tz);
$notice = null;
$currentUserEmail = (string)($_SESSION['email'] ?? $_SESSION['username'] ?? 'system');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenOk = !empty($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token']);
    if (!$tokenOk) {
        $notice = ['status' => 'error', 'message' => 'Invalid security token. Please refresh and try again.'];
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        if ($action === 'create_voucher') {
            $notice = $service->create($_POST, $currentUserEmail);
        } elseif ($action === 'mark_paid') {
            $notice = $service->markPaid((int)($_POST['id'] ?? 0), $currentUserEmail);
        } elseif ($action === 'cancel_voucher') {
            $notice = $service->cancel((int)($_POST['id'] ?? 0), $currentUserEmail);
        }
    }
}

$filters = [
    'q' => $_GET['q'] ?? '',
    'status' => $_GET['status'] ?? 'all',
    'session_id' => $_GET['session_id'] ?? '',
    'technology_id' => $_GET['technology_id'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
];
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = max(10, min(100, (int)($_GET['limit'] ?? 25)));
$totalRows = $service->count($filters);
$totalPages = max(1, (int)ceil($totalRows / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
}
$rows = $service->list($filters, $page, $limit);
$options = $service->getFilterOptions();
$today = (new DateTime('now', $inst_tz))->format('Y-m-d');
$buildPageUrl = function (int $targetPage) use ($filters, $limit): string {
    $query = array_filter([
        'q' => trim((string)($filters['q'] ?? '')),
        'session_id' => trim((string)($filters['session_id'] ?? '')),
        'technology_id' => trim((string)($filters['technology_id'] ?? '')),
        'status' => trim((string)($filters['status'] ?? 'all')),
        'date_from' => trim((string)($filters['date_from'] ?? '')),
        'date_to' => trim((string)($filters['date_to'] ?? '')),
        'limit' => $limit,
        'page' => $targetPage,
    ], static fn($v) => $v !== '' && $v !== null);
    return 'admission_form_vouchers.php?' . http_build_query($query);
};
$exportParams = [
    'source' => 'admission_form_vouchers',
    'q' => trim((string)($filters['q'] ?? '')),
    'session_id' => trim((string)($filters['session_id'] ?? '')),
    'technology_id' => trim((string)($filters['technology_id'] ?? '')),
    'status' => trim((string)($filters['status'] ?? 'all')),
    'date_from' => trim((string)($filters['date_from'] ?? '')),
    'date_to' => trim((string)($filters['date_to'] ?? '')),
];
$exportParams = array_filter($exportParams, static fn($v) => $v !== '' && $v !== null);

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $_SESSION['csp_nonce'] ?? '');
}

if (empty($_GET['ajax'])):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admission Form Vouchers - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<div class="sa-module-page finance-container">
    <div class="d-md-flex align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                <i class="fas fa-file-signature text-primary"></i>
                <span>Admission Form Vouchers</span>
            </h4>
            <div class="text-muted small">Issue, collect, and convert admission form fee vouchers before the student profile exists.</div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-3 mt-md-0">
            <div class="dropdown">
                <button class="btn btn-outline-success rounded-pill px-4 dropdown-toggle" type="button" id="btnVoucherExport" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-file-export me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="btnVoucherExport">
                    <li>
                        <a href="preview?<?php echo htmlspecialchars(http_build_query($exportParams + ['doc_type' => 'pdf']), ENT_QUOTES, 'UTF-8'); ?>" target="scholaraims_voucher_preview" class="dropdown-item">
                            <i class="fas fa-file-pdf me-2 text-danger"></i> PDF Preview
                        </a>
                    </li>
                    <li>
                        <a href="preview?<?php echo htmlspecialchars(http_build_query($exportParams + ['doc_type' => 'csv']), ENT_QUOTES, 'UTF-8'); ?>" target="scholaraims_voucher_preview" class="dropdown-item">
                            <i class="fas fa-file-csv me-2 text-success"></i> CSV Preview
                        </a>
                    </li>
                </ul>
            </div>
            <?php if ($can_view_invoices): ?>
                <a href="fee_invoices.php" data-module="fee_invoices.php" class="btn btn-outline-primary rounded-pill px-4">
                    <i class="fas fa-file-invoice me-1"></i> Go to Invoices
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($notice): ?>
        <div class="alert alert-<?php echo ($notice['status'] ?? '') === 'success' ? 'success' : 'danger'; ?> rounded-4 shadow-sm">
            <?php echo htmlspecialchars((string)($notice['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
            <?php if (!empty($notice['token'])): ?>
                <a class="alert-link ms-2" href="<?php echo htmlspecialchars(getAppBaseUrl() . 'print-admission-form-voucher?token=' . rawurlencode((string)$notice['token']), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Print now</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-4">
            <form method="post" action="admission_form_vouchers.php" class="row g-3 align-items-end">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="create_voucher">
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted">Candidate Name</label>
                    <input type="text" name="candidate_name" class="form-control rounded-pill" required placeholder="Student name">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Father Name</label>
                    <input type="text" name="father_name" class="form-control rounded-pill" placeholder="Father / guardian">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Phone</label>
                    <input type="text" name="phone" class="form-control rounded-pill" placeholder="03xxxxxxxxx">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Amount</label>
                    <input type="number" name="amount" class="form-control rounded-pill" value="1000" min="1" max="100000" step="1">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Due Date</label>
                    <input type="date" name="due_date" class="form-control rounded-pill" value="<?php echo htmlspecialchars($today, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted">Session</label>
                    <select name="session_id" class="form-select rounded-pill">
                        <?php foreach ($options['sessions'] as $session): ?>
                            <option value="<?php echo (int)$session['id']; ?>" <?php echo (int)$session['id'] === (int)$active_session_id ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($session['session_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted">Technology / Program</label>
                    <select name="technology_id" class="form-select rounded-pill" required>
                        <option value="">Select technology/program</option>
                        <?php foreach ($options['technologies'] as $tech): ?>
                            <option value="<?php echo (int)$tech['id']; ?>"><?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-muted">Note</label>
                    <input type="text" name="notes" class="form-control rounded-pill" placeholder="Optional">
                </div>
                <div class="col-md-2 d-grid">
                    <button class="btn btn-primary rounded-pill fw-semibold" type="submit">
                        <i class="fas fa-plus me-1"></i> Create Voucher
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-body p-4 pb-2">
            <form method="get" action="admission_form_vouchers.php" class="row g-3 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Search</label>
                    <div class="position-relative">
                        <input type="text" name="q" value="<?php echo htmlspecialchars((string)$filters['q'], ENT_QUOTES, 'UTF-8'); ?>" class="form-control rounded-pill search-input-clearable" placeholder="Voucher, name, father, phone">
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Session</label>
                    <select name="session_id" class="form-select rounded-pill">
                        <option value="">All Sessions</option>
                        <?php foreach ($options['sessions'] as $session): ?>
                            <option value="<?php echo (int)$session['id']; ?>" <?php echo (int)$filters['session_id'] === (int)$session['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($session['session_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Program</label>
                    <select name="technology_id" class="form-select rounded-pill">
                        <option value="">All Programs</option>
                        <?php foreach ($options['technologies'] as $tech): ?>
                            <option value="<?php echo (int)$tech['id']; ?>" <?php echo (int)$filters['technology_id'] === (int)$tech['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Status</label>
                    <select name="status" class="form-select rounded-pill">
                        <?php foreach (['all' => 'All Status', 'unpaid' => 'Unpaid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'] as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo (string)$filters['status'] === $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-bold text-muted">From</label>
                    <input type="date" name="date_from" value="<?php echo htmlspecialchars((string)$filters['date_from'], ENT_QUOTES, 'UTF-8'); ?>" class="form-control rounded-pill">
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-bold text-muted">To</label>
                    <input type="date" name="date_to" value="<?php echo htmlspecialchars((string)$filters['date_to'], ENT_QUOTES, 'UTF-8'); ?>" class="form-control rounded-pill">
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-bold text-muted">Limit</label>
                    <select name="limit" class="form-select rounded-pill">
                        <?php foreach ([25, 50, 100] as $limitOption): ?>
                            <option value="<?php echo $limitOption; ?>" <?php echo $limit === $limitOption ? 'selected' : ''; ?>><?php echo $limitOption; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1 d-grid gap-2">
                    <button class="btn btn-outline-primary rounded-pill fw-semibold" type="submit">Filter</button>
                </div>
            </form>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 small text-muted">
                <div>
                    Showing <?php echo empty($rows) ? 0 : (($page - 1) * $limit + 1); ?>-<?php echo min($totalRows, $page * $limit); ?>
                    of <?php echo (int)$totalRows; ?> vouchers
                    <a href="admission_form_vouchers.php" data-module="admission_form_vouchers.php" class="ms-2 text-decoration-none">Reset</a>
                </div>
                <?php if ($totalRows > 0): ?>
                    <div>Page <?php echo (int)$page; ?> of <?php echo (int)$totalPages; ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Voucher</th>
                        <th>Candidate</th>
                        <th>Session / Program</th>
                        <th>Linked Student</th>
                        <th>Issue / Due</th>
                        <th class="text-end">Amount</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-5">No admission form vouchers found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $row): ?>
                        <?php $status = strtolower((string)$row['status']); ?>
                        <tr>
                            <td class="fw-bold font-monospace"><?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars((string)$row['candidate_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted"><?php echo htmlspecialchars(trim((string)$row['father_name'] . ' ' . (string)$row['phone']), ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td>
                                <div><?php echo htmlspecialchars((string)($row['session_name'] ?? 'No session'), ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted"><?php echo htmlspecialchars((string)($row['technology_name'] ?? 'Program not selected'), ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td>
                                <?php if (!empty($row['student_id'])): ?>
                                    <div class="fw-semibold text-dark"><?php echo htmlspecialchars((string)($row['linked_student_name'] ?? 'Linked student'), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="small text-muted font-monospace"><?php echo htmlspecialchars((string)($row['linked_roll_no'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php else: ?>
                                    <span class="badge rounded-pill text-bg-light border text-muted">Pending admission</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?php echo htmlspecialchars(date('M d, Y', strtotime((string)$row['issue_date'])), ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted">Due <?php echo htmlspecialchars(date('M d, Y', strtotime((string)$row['due_date'])), ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td class="text-end fw-bold"><?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)$row['amount'], 2); ?></td>
                            <td>
                                <span class="badge rounded-pill <?php echo $status === 'paid' ? 'text-bg-success' : ($status === 'cancelled' ? 'text-bg-secondary' : 'text-bg-warning'); ?>">
                                    <?php echo strtoupper(htmlspecialchars($status, ENT_QUOTES, 'UTF-8')); ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <?php if ($status === 'paid' && empty($row['student_id'])): ?>
                                    <a class="btn btn-sm btn-outline-primary rounded-pill px-3" href="<?php echo htmlspecialchars('student_create.php?admission_form_no=' . rawurlencode((string)$row['voucher_no']), ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars('student_create.php?admission_form_no=' . rawurlencode((string)$row['voucher_no']), ENT_QUOTES, 'UTF-8'); ?>" title="Create admission from this paid voucher">
                                        <i class="fas fa-user-plus me-1"></i> Admit
                                    </a>
                                <?php endif; ?>
                                <a class="btn btn-sm btn-outline-secondary rounded-circle" href="<?php echo htmlspecialchars(getAppBaseUrl() . 'print-admission-form-voucher?token=' . rawurlencode((string)$row['token']), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="Print">
                                    <i class="fas fa-print"></i>
                                </a>
                                <?php if ($status !== 'paid' && $status !== 'cancelled'): ?>
                                    <form method="post" action="admission_form_vouchers.php" class="d-inline js-voucher-confirm" data-confirm-title="Collect Form Fee" data-confirm-message="Mark this admission form voucher as paid?">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="action" value="mark_paid">
                                        <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                        <button class="btn btn-sm btn-success rounded-pill px-3" type="submit" title="Collect form fee">
                                            <i class="fas fa-cash-register me-1"></i> Collect
                                        </button>
                                    </form>
                                    <form method="post" action="admission_form_vouchers.php" class="d-inline js-voucher-confirm" data-confirm-title="Cancel Voucher" data-confirm-message="Cancel this unpaid voucher? This keeps the record but removes it from active follow-up.">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="action" value="cancel_voucher">
                                        <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                        <button class="btn btn-sm btn-outline-danger rounded-circle" type="submit" title="Cancel voucher">
                                            <i class="fas fa-ban"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPages > 1): ?>
            <div class="card-footer bg-white border-0 py-3">
                <nav aria-label="Admission voucher pages">
                    <ul class="pagination pagination-sm justify-content-end mb-0">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo htmlspecialchars($buildPageUrl(max(1, $page - 1)), ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($buildPageUrl(max(1, $page - 1)), ENT_QUOTES, 'UTF-8'); ?>">Previous</a>
                        </li>
                        <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                            <li class="page-item <?php echo $p === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo htmlspecialchars($buildPageUrl($p), ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($buildPageUrl($p), ENT_QUOTES, 'UTF-8'); ?>"><?php echo (int)$p; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo htmlspecialchars($buildPageUrl(min($totalPages, $page + 1)), ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($buildPageUrl(min($totalPages, $page + 1)), ENT_QUOTES, 'UTF-8'); ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (empty($_GET['ajax'])): ?>
<script src="assets/js/admission_form_vouchers.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>
</body>
</html>
<?php endif; ?>
<?php ob_end_flush(); ?>
