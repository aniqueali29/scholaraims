<?php
/**
 * ScholarAIMS - Student Library Catalog & Portal Controller
 * Refactored Orchestrator Controller (Step 100)
 */

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/LibraryService.php');

// 1. Authorization
requireLogin($_SERVER['REQUEST_URI'] ?? null);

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
$institution = $check['institution'];
requireStudentPortalModuleEnabled('library', $institution);
$inst_id = (int)$check['institution']['id'];

// 2. Handle AJAX Book Reservation via Service Layer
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

// 3. Fetch Library Data via Service Layer
$filters = [
    'search'   => trim($_GET['search'] ?? ''),
    'category' => trim($_GET['category'] ?? '')
];
$libraryData = LibraryService::getStudentLibraryOverview($conn, $student_id, $inst_id, $filters);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_library/student_library_layout.php');
