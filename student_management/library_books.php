<?php
/**
 * ScholarAIMS - Library Books Inventory Controller
 * Modernized & Modularized (optimized.md Architecture)
 */

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/version.php');
require_once('../includes/LibraryService.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];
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

// ==========================================
// 1. AJAX POST ACTION HANDLERS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        libraryBooksJson(['success' => false, 'message' => 'Security token expired or invalid.'], 403);
    }

    $action = $_POST['action'];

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

    libraryBooksJson(['success' => false, 'message' => 'Unknown action.'], 400);
}

// ==========================================
// 2. QUERY CATALOG DATA VIA SERVICE LAYER
// ==========================================
$active_search = trim($_GET['search'] ?? '');
$active_category = trim($_GET['category'] ?? '');
$current_page = max(1, (int)($_GET['page'] ?? 1));
$rawPerPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
$per_page = in_array($rawPerPage, [10, 25, 50, 100], true) ? $rawPerPage : 10;

$catalogData = LibraryService::getBooksList($conn, $inst_id, [
    'search' => $active_search,
    'category' => $active_category,
    'page' => $current_page,
    'per_page' => $per_page
]);

$books = $catalogData['books'];
$total_records = $catalogData['total_records'];
$total_pages = $catalogData['total_pages'];
$categories = LibraryService::getCategories($conn, $inst_id);
?>

<link rel="stylesheet" href="assets/css/library.css?v=<?= getAssetVersion() ?>">

<div class="container-fluid py-3 px-4">
    <?php include('views/library/books/books_header.php'); ?>
    <?php include('views/library/books/books_toolbar.php'); ?>
    <?php include('views/library/books/books_table.php'); ?>
    <?php include('views/library/books/books_modals.php'); ?>
</div>

<script src="assets/js/library_books.js?v=<?= getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>
