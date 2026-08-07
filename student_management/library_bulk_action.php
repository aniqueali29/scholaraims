<?php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'Admin' && !checkPermission('library'))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access Denied.']);
    exit;
}

$action = $_POST['action'] ?? '';
$raw    = $_POST['ids']    ?? '';

// Validate and sanitize IDs — integers only
$ids = array_filter(array_map('intval', explode(',', $raw)), fn($id) => $id > 0);

if (empty($ids)) {
    echo json_encode(['success' => false, 'message' => 'No valid IDs provided.']);
    exit;
}

$id_list = implode(',', $ids); // safe — all verified integers

// --- EXPORT CSV ---
if ($action === 'export_csv') {
    $q = $conn->query("
        SELECT t.id, b.title, t.issue_date, t.due_date, t.return_date, t.status, t.borrower_type,
               t.fine_amount, t.lost_penalty_fee,
               COALESCE(s.name, u.name) as borrower_name
        FROM library_transactions t
        JOIN library_books b ON t.book_id = b.id
        LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
        LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
        WHERE t.institution_id = $inst_id AND t.id IN ($id_list)
        ORDER BY t.id DESC
    ");

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="library_transactions_' . date('Y-m-d') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Borrower', 'Type', 'Book Title', 'Issue Date', 'Due Date', 'Return Date', 'Status', 'Fine (PKR)', 'Penalty (PKR)']);
    if ($q) {
        while ($row = $q->fetch_assoc()) {
            fputcsv($out, [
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
            ]);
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

    $updated = 0;
    foreach ($ids as $id) {
        $stmt->bind_param('sii', $today, $id, $inst_id);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            // Restore book stock
            $r = $conn->query("SELECT book_id FROM library_transactions WHERE id = $id");
            if ($r && $row = $r->fetch_assoc()) {
                $conn->query("UPDATE library_books SET available_qty = available_qty + 1 WHERE id = {$row['book_id']} AND institution_id = $inst_id");
            }
            $updated++;
        }
    }
    $stmt->close();

    echo json_encode([
        'success' => true,
        'message' => "$updated transaction(s) marked as returned."
    ]);
    exit;
}

// --- DELETE ---
if ($action === 'delete') {
    $result = $conn->query("DELETE FROM library_transactions WHERE id IN ($id_list) AND institution_id = $inst_id");
    $deleted = $conn->affected_rows;

    echo json_encode([
        'success' => $result !== false,
        'message' => $result ? "$deleted transaction(s) deleted." : 'Delete failed: ' . $conn->error
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action.']);
