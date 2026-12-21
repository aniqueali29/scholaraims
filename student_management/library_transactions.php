<?php
/**
 * ScholarAIMS - Library Transactions & Lending Controller
 * Refactored Orchestrator Controller (Step 94)
 */

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/email_service.php');
require_once('../includes/version.php');
require_once('../includes/LibraryService.php');

$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function libraryTransactionsJson($payload, $code = 200) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

requireLogin(
    $_SERVER['REQUEST_URI'] ?? null,
    $isAjax || $_SERVER['REQUEST_METHOD'] === 'POST',
    ['success' => false, 'message' => 'Authentication required.']
);

if (!checkPermission('library_transactions') && !checkPermission('library')) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryTransactionsJson(['success' => false, 'message' => 'Access denied.'], 403);
    }
    echo "<div class='alert alert-danger m-4'>Access denied. You do not have permission to access Library Transactions.</div>";
    exit;
}

$admin_email = $_SESSION['email'] ?? 'Unknown Staff';
$inst_name = $institution['institution_name'] ?? 'ScholarAims Library';

// 1. AJAX POST Action Handlers via Service Layer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        libraryTransactionsJson(['success' => false, 'message' => 'Security token expired or invalid.'], 403);
    }

    $action = $_POST['action'];
    requirePageAction('library_transactions', $action);

    if ($action === 'search_issue_options') {
        $type = trim((string)($_POST['option_type'] ?? ''));
        $query = trim((string)($_POST['q'] ?? ''));
        $results = LibraryService::searchIssueOptions($conn, $inst_id, $type, $query);
        libraryTransactionsJson(['success' => true, 'results' => $results]);
    }

    if ($action === 'issue_book') {
        $result = LibraryService::issueBook($conn, $inst_id, $_POST, $admin_email, $inst_name);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    if ($action === 'return_book') {
        $result = LibraryService::returnBook($conn, $inst_id, $_POST, $admin_email, $inst_name);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    if ($action === 'renew_book') {
        $result = LibraryService::renewBook($conn, $inst_id, $_POST, $admin_email, $inst_name);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    if ($action === 'mark_lost') {
        $result = LibraryService::markBookLost($conn, $inst_id, $_POST, $admin_email);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    if ($action === 'report_damage') {
        $result = LibraryService::reportBookDamage($conn, $inst_id, $_POST, $admin_email, $inst_name);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    // Milestone 4: Desk Scanner Book Resolution
    if ($action === 'scan_resolve_book') {
        $code = trim((string)($_POST['code'] ?? ''));
        $result = LibraryService::resolveScanBook($conn, $inst_id, $code);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    // Milestone 4: Desk Scanner Borrower Resolution
    if ($action === 'scan_resolve_borrower') {
        $code = trim((string)($_POST['code'] ?? ''));
        $result = LibraryService::resolveScanBorrower($conn, $inst_id, $code);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    // Milestone 4: Fast-Track Desk Issue
    if ($action === 'quick_desk_issue') {
        $bookId = (int)($_POST['book_id'] ?? 0);
        $borrowerType = (string)($_POST['borrower_type'] ?? 'student');
        $borrowerId = (int)($_POST['borrower_id'] ?? 0);
        $dueDate = trim((string)($_POST['due_date'] ?? ''));
        $result = LibraryService::quickDeskIssue($conn, $inst_id, $bookId, $borrowerType, $borrowerId, $dueDate, $admin_email, $inst_name);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    // Milestone 4: Fast-Track Desk Return
    if ($action === 'quick_desk_return') {
        $txId = (int)($_POST['transaction_id'] ?? 0);
        $fineAmount = floatval($_POST['fine_amount'] ?? 0);
        $result = LibraryService::quickDeskReturn($conn, $inst_id, $txId, $fineAmount, $admin_email, $inst_name);
        libraryTransactionsJson($result, $result['success'] ? 200 : 400);
    }

    libraryTransactionsJson(['success' => false, 'message' => 'Invalid action specified.'], 400);
}

// 2. Query Transactions via Service Layer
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

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/library/transactions/transactions_layout.php');
