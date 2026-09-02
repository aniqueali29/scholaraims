<?php
/**
 * ScholarAIMS - Library Books Inventory Controller
 * Refactored Orchestrator Controller (Step 97)
 */

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/version.php');
require_once('../includes/LibraryService.php');

$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function libraryBooksJson($payload, $code = 200) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryBooksJson(['success' => false, 'message' => 'Authentication required.'], 401);
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

if (!checkPermission('library')) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryBooksJson(['success' => false, 'message' => 'Access denied.'], 403);
    }
    echo "<div class='alert alert-danger m-4'>Access denied. You do not have permission to access Library Management.</div>";
    exit;
}

$admin_email = $_SESSION['email'] ?? 'Unknown Staff';

// 1. Template Download & AJAX POST Action Handlers via Service Layer
if (isset($_GET['action']) && $_GET['action'] === 'download_import_template') {
    LibraryService::downloadBooksCsvTemplate();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        libraryBooksJson(['success' => false, 'message' => 'Security token expired or invalid.'], 403);
    }

    $action = $_POST['action'];

    if ($action === 'download_import_template') {
        LibraryService::downloadBooksCsvTemplate();
    }

    if ($action === 'add_book') {
        $result = LibraryService::addBook($conn, $inst_id, $_POST, $admin_email);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    if ($action === 'edit_book') {
        $result = LibraryService::editBook($conn, $inst_id, $_POST, $admin_email);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    if ($action === 'delete_book') {
        $book_id = intval($_POST['id'] ?? 0);
        $result = LibraryService::deleteBook($conn, $inst_id, $book_id, $admin_email);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    // Phase 2: Bulk Category Update
    if ($action === 'bulk_category') {
        $ids = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : explode(',', (string)($_POST['ids'] ?? ''));
        $category = (string)($_POST['category'] ?? '');
        $result = LibraryService::bulkUpdateCategory($conn, $inst_id, $ids, $category, $admin_email);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    // Phase 2: Bulk Rack Update
    if ($action === 'bulk_rack') {
        $ids = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : explode(',', (string)($_POST['ids'] ?? ''));
        $rack = (string)($_POST['rack'] ?? '');
        $result = LibraryService::bulkUpdateRack($conn, $inst_id, $ids, $rack, $admin_email);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    // Phase 2: Bulk Stock Adjustment with Reason
    if ($action === 'bulk_stock_adjust') {
        $ids = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : explode(',', (string)($_POST['ids'] ?? ''));
        $mode = (string)($_POST['mode'] ?? 'add');
        $amount = (int)($_POST['amount'] ?? 0);
        $reason = (string)($_POST['reason'] ?? '');
        $result = LibraryService::bulkAdjustStock($conn, $inst_id, $ids, $mode, $amount, $reason, $admin_email);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    // Phase 2: Bulk Deletion with Loan & Reservation Safety
    if ($action === 'bulk_delete_books') {
        $ids = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : explode(',', (string)($_POST['ids'] ?? ''));
        $result = LibraryService::bulkDeleteBooks($conn, $inst_id, $ids, $admin_email);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    // Phase 2: CSV Import Step 1 Dry-Run Validation
    if ($action === 'validate_import_csv') {
        $result = LibraryService::validateBooksCsv($conn, $inst_id, $_FILES['csv_file'] ?? []);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    // Phase 2: CSV Import Step 2 Confirmed Batch Execution
    if ($action === 'confirm_import_csv') {
        $rows = json_decode((string)($_POST['rows_json'] ?? '[]'), true) ?: [];
        $strategy = (string)($_POST['duplicate_strategy'] ?? 'skip');
        $result = LibraryService::executeBooksImport($conn, $inst_id, $rows, $strategy, $admin_email);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    // Phase 3 / Milestone 3: Stock Adjustment Audit History
    if ($action === 'get_stock_history') {
        $book_id = (int)($_POST['book_id'] ?? 0);
        $history = LibraryService::getStockAdjustmentHistory($conn, $inst_id, $book_id);
        libraryBooksJson(['success' => true, 'history' => $history]);
    }

    // Phase 3 / Milestone 3: Reservation Queue Details
    if ($action === 'get_reservation_queue') {
        $book_id = (int)($_POST['book_id'] ?? 0);
        $queue = LibraryService::getReservationQueue($conn, $inst_id, $book_id);
        libraryBooksJson(['success' => true, 'queue' => $queue]);
    }

    // Phase 3 / Milestone 3: Cancel Active/Waiting Reservation
    if ($action === 'cancel_reservation') {
        $resv_id = (int)($_POST['reservation_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? 'Staff cancellation'));
        $result = LibraryService::cancelReservation($conn, $inst_id, $resv_id, $reason, $admin_email);
        libraryBooksJson($result, $result['success'] ? 200 : 400);
    }

    // Reservation History / Audit Trail
    if ($action === 'get_reservation_history') {
        $book_id = (int)($_POST['book_id'] ?? 0);
        $history = LibraryService::getReservationHistory($conn, $inst_id, $book_id);
        libraryBooksJson(['success' => true, 'history' => $history]);
    }

    libraryBooksJson(['success' => false, 'message' => 'Invalid action specified.'], 400);
}

// 2. Query Catalog Data via Service Layer
$active_search = trim((string)($_GET['search'] ?? ''));
$active_category = trim((string)($_GET['category'] ?? ''));
$active_rack = trim((string)($_GET['rack'] ?? ''));
$active_source = trim((string)($_GET['book_source'] ?? $_GET['source'] ?? ''));
$active_stock_status = trim((string)($_GET['stock_status'] ?? 'all'));
$active_sort = trim((string)($_GET['sort_by'] ?? ''));
$current_page = max(1, (int)($_GET['page'] ?? 1));
$rawPerPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
$per_page = in_array($rawPerPage, [10, 25, 50, 100], true) ? $rawPerPage : 10;

$catalogData = LibraryService::getBooksList($conn, $inst_id, [
    'search'       => $active_search,
    'category'     => $active_category,
    'rack'         => $active_rack,
    'book_source'  => $active_source,
    'source'       => $active_source,
    'stock_status' => $active_stock_status,
    'sort_by'      => $active_sort,
    'page'         => $current_page,
    'per_page'     => $per_page
]);

$books = $catalogData['books'];
$total_records = $catalogData['total_records'];
$total_pages = $catalogData['total_pages'];
$current_page = $catalogData['current_page'];
$has_filters = $catalogData['has_filters_applied'];

$categories = LibraryService::getCategories($conn, $inst_id);
$racks = LibraryService::getRacks($conn, $inst_id);
$sources = LibraryService::getSources($conn, $inst_id);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/library/books/books_layout.php');
