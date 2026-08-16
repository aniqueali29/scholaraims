<?php
/**
 * ScholarAIMS - Library Transactions & Lending Controller
 * Modernized & Modularized (optimized.md Architecture)
 */

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/email_service.php');
require_once('../includes/version.php');
require_once('../includes/LibraryService.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function libraryTransactionsJson($payload, $code = 200) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryTransactionsJson(['success' => false, 'message' => 'Authentication required.'], 401);
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

if (!checkPermission('library')) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryTransactionsJson(['success' => false, 'message' => 'Access denied.'], 403);
    }
    echo "<div class='alert alert-danger m-4'>Access denied. You do not have permission to access Library Transactions.</div>";
    exit;
}

$admin_email = $_SESSION['email'] ?? 'Unknown Staff';
$inst_name = $institution['institution_name'] ?? 'ScholarAims Library';

// ==========================================
// 1. AJAX POST ACTION HANDLERS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        libraryTransactionsJson(['success' => false, 'message' => 'Security token expired or invalid.'], 403);
    }

    $action = $_POST['action'];

    if ($action === 'issue_book') {
        $result = LibraryService::issueBook($conn, $inst_id, $_POST, $admin_email, $inst_name);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    if ($action === 'return_book') {
        $result = LibraryService::returnBook($conn, $inst_id, $_POST, $admin_email, $inst_name);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    if ($action === 'mark_lost') {
        $result = LibraryService::markBookLost($conn, $inst_id, $_POST, $admin_email);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    libraryTransactionsJson(['success' => false, 'message' => 'Unknown action.'], 400);
}

// ==========================================
// 2. QUERY TRANSACTIONS VIA SERVICE LAYER
// ==========================================
$active_status = trim($_GET['status'] ?? '');
$active_search = trim($_GET['search'] ?? '');
$current_page = max(1, (int)($_GET['page'] ?? 1));
$rawPerPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
$per_page = in_array($rawPerPage, [10, 25, 50, 100], true) ? $rawPerPage : 10;

$txData = LibraryService::getTransactionsList($conn, $inst_id, [
    'status' => $active_status,
    'search' => $active_search,
    'page' => $current_page,
    'per_page' => $per_page
]);

$transactions = $txData['transactions'];
$total_records = $txData['total_records'];
$total_pages = $txData['total_pages'];

// Data for Modals
$available_books = LibraryService::getAvailableBooksDropdown($conn, $inst_id);
$borrowers = LibraryService::getBorrowersDropdown($conn, $inst_id);
?>

<link rel="stylesheet" href="assets/css/library.css?v=<?= getAssetVersion() ?>">

<div class="container-fluid py-3 px-4">
    <?php include('views/library/transactions/transactions_header.php'); ?>
    <?php include('views/library/transactions/transactions_toolbar.php'); ?>
    <?php include('views/library/transactions/transactions_table.php'); ?>
    <?php include('views/library/transactions/transactions_modals.php'); ?>
</div>

<script src="assets/js/library_transactions.js?v=<?= getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>
