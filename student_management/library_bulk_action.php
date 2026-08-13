<?php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || ($_SESSION['role'] !== 'Admin' && !checkPermission('library'))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access Denied.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$action = $_POST['action'] ?? '';
$raw    = $_POST['ids']    ?? '';

// Validate and sanitize IDs — integers only
$ids = array_values(array_filter(array_map('intval', explode(',', $raw)), fn($id) => $id > 0));

if (empty($ids)) {
    echo json_encode(['success' => false, 'message' => 'No valid IDs provided.']);
    exit;
}

$placeholders = implode(',', array_fill(0, count($ids), '?')); // only '?' chars -- nosemgrep: php.lang.security.injection.tainted-sql-string

// --- EXPORT CSV ---
if ($action === 'export_csv') {
    $sql = "SELECT t.id, b.title, t.issue_date, t.due_date, t.return_date, t.status, t.borrower_type, t.fine_amount, t.lost_penalty_fee, COALESCE(s.name, u.name) as borrower_name FROM library_transactions t JOIN library_books b ON t.book_id = b.id LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student' LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff' WHERE t.institution_id = ? AND t.id IN ($placeholders) ORDER BY t.id DESC"; // nosemgrep

    $stmt_csv = $conn->prepare($sql); // nosemgrep
    $types = "i" . str_repeat("i", count($ids));
    $params = array_merge([$inst_id], $ids);
    $stmt_csv->bind_param($types, ...$params);
    $stmt_csv->execute();
    $q = $stmt_csv->get_result();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="library_transactions_' . date('Y-m-d') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Borrower', 'Type', 'Book Title', 'Issue Date', 'Due Date', 'Return Date', 'Status', 'Fine (PKR)', 'Penalty (PKR)']);
    if ($q) {
        while ($row = $q->fetch_assoc()) {
            fputcsv($out, sanitizeCsvRow([
                $row['id'],
                $row['borrower_name'],
                $row['borrower_type'],
                $row['title'],
                $row['issue_date'],
                $row['due_date'],
                $row['return_date'] ?? '',
                $row['status'],
                number_format($row['fine_amount'], 2),
                number_format($row['lost_penalty_fee'], 2),
            ]));
        }
    }
    fclose($out);
    exit;
}

// All other actions return JSON
header('Content-Type: application/json');

// --- MARK AS RETURNED ---
if ($action === 'mark_returned') {
    $today = date('Y-m-d');
    $stmt  = $conn->prepare("
        UPDATE library_transactions 
        SET status = 'returned', return_date = ?
        WHERE id = ? AND institution_id = ? AND status = 'issued'
    ");
    $stmt_get_book = $conn->prepare("SELECT book_id FROM library_transactions WHERE id = ? AND institution_id = ?");
    $stmt_upd_book = $conn->prepare("UPDATE library_books SET available_qty = available_qty + 1 WHERE id = ? AND institution_id = ?");

    $updated = 0;
    foreach ($ids as $id) {
        $stmt->bind_param('sii', $today, $id, $inst_id);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            // Restore book stock
            $stmt_get_book->bind_param('ii', $id, $inst_id);
            $stmt_get_book->execute();
            $r = $stmt_get_book->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $book_id_to_restore = (int)$row['book_id'];
                $stmt_upd_book->bind_param('ii', $book_id_to_restore, $inst_id);
                $stmt_upd_book->execute();
            }
            $updated++;
        }
    }
    $stmt->close();
    $stmt_get_book->close();
    $stmt_upd_book->close();

    echo json_encode([
        'success' => true,
        'message' => "$updated transaction(s) marked as returned."
    ]);
    exit;
}

// --- DELETE ---
if ($action === 'delete') {
    $sql = "DELETE FROM library_transactions WHERE id IN ($placeholders) AND institution_id = ?"; // nosemgrep
    $stmt_del = $conn->prepare($sql); // nosemgrep
    $types = str_repeat("i", count($ids)) . "i";
    $params = array_values(array_merge($ids, [$inst_id]));
    $stmt_del->bind_param($types, ...$params);
    $result = $stmt_del->execute();
    $deleted = (int)$stmt_del->affected_rows;

    header('Content-Type: application/json');
    echo json_encode([ // nosemgrep
        'success' => $result !== false,
        'message' => $result ? "$deleted transaction(s) deleted." : 'Delete failed'
    ]);
    exit;
}

header('Content-Type: application/json');
echo json_encode(['success' => false, 'message' => 'Unknown action.']);
