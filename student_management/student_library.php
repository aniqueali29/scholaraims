<?php
require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/LibraryService.php');

// 1. Authorization
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'student' && (empty($_SESSION['is_demo']) || $_SESSION['is_demo'] !== true))) {
    http_response_code(403);
    die("Access Denied. Students only.");
}

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die("Access Denied. Student authorization required.");
}

$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    die("Institution context error.");
}
$inst_id = (int)$check['institution']['id'];

// 2. Handle AJAX Book Reservation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reserve_book') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
        exit;
    }

    $book_id = (int)($_POST['book_id'] ?? 0);
    $res = LibraryService::reserveBookForStudent($conn, $student_id, $inst_id, $book_id);
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

// 3. Fetch Library Data
$filters = [
    'search'   => trim($_GET['search'] ?? ''),
    'category' => trim($_GET['category'] ?? '')
];
$libraryData = LibraryService::getStudentLibraryOverview($conn, $student_id, $inst_id, $filters);
?>

<div class="student-library-page">
    <!-- Breadcrumb -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex align-items-center text-muted small mb-2">
                <i class="fas fa-home me-2"></i> Home 
                <i class="fas fa-chevron-right mx-2 text-muted library-breadcrumb-icon"></i> Library
            </div>
        </div>
    </div>

    <!-- Stat KPIs -->
    <?php include __DIR__ . '/views/student_library/kpis.php'; ?>

    <!-- Tab Bar -->
    <?php include __DIR__ . '/views/student_library/tabs.php'; ?>

    <!-- Tab Panes -->
    <div class="tab-content" id="libraryTabsContent">
        <!-- Catalog Pane -->
        <div class="tab-pane fade show active" id="catalog-pane" role="tabpanel">
            <?php include __DIR__ . '/views/student_library/catalog_table.php'; ?>
        </div>

        <!-- History Pane -->
        <div class="tab-pane fade" id="history-pane" role="tabpanel">
            <?php include __DIR__ . '/views/student_library/history_table.php'; ?>
        </div>
    </div>
</div>

<script src="assets/js/student_library.js"></script>
