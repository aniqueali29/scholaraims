<?php
/**
 * ScholarAIMS — Live Concession Diagnostic Tool
 *
 * Inspects financial ledger, invoices, and discount allocations for live concession cases.
 *
 * Usage:
 *   php tools/diagnose_concession_live_case.php [--roll-no=26-ET-58] [--institution-id=1]
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';

$options = getopt('', [
    'roll-no::',
    'institution-id::',
    'help'
]);

if (isset($options['help'])) {
    echo "Usage: php tools/diagnose_concession_live_case.php [--roll-no=ROLL] [--institution-id=ID]\n";
    exit(0);
}

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 1;
$rollNo = isset($options['roll-no']) ? trim((string)$options['roll-no']) : '26-ET-58';

echo "===============================================================================\n";
echo "   ScholarAIMS — Live Concession Case Diagnostic: {$rollNo}                    \n";
echo "===============================================================================\n";

global $conn;

$stmt = $conn->prepare("
    SELECT s.id as student_id, s.name, s.roll_no, s.class_name,
           sa.id as admission_id, sa.concession_type, sa.status as admission_status, sa.academic_session_id
    FROM students s
    LEFT JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id AND sa.status = 'active'
    WHERE s.roll_no = ? AND s.institution_id = ?
    ORDER BY sa.id DESC
    LIMIT 1
");
$stmt->bind_param("si", $rollNo, $institutionId);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$student) {
    echo "Student with Roll No '{$rollNo}' not found in institution ID {$institutionId}.\n";
    exit(1);
}

echo "Student ID:       " . $student['student_id'] . "\n";
echo "Name:             " . $student['name'] . "\n";
echo "Class:            " . $student['class_name'] . "\n";
echo "Concession Type:  " . ($student['concession_type'] ?: 'None') . "\n";
echo "Admission Status: " . $student['admission_status'] . "\n";
echo "Session ID:       " . $student['academic_session_id'] . "\n\n";

$studentId = (int)$student['student_id'];

// Fetch Invoices
$invStmt = $conn->prepare("
    SELECT fi.id, fi.title, fi.fee_plan_id, fi.session_id, fi.total_amount,
           fi.discount_amount, fi.discount_reason, fi.paid_amount, fi.status
    FROM fee_invoices fi
    WHERE fi.student_id = ? AND fi.institution_id = ?
    ORDER BY fi.id ASC
");
$invStmt->bind_param("ii", $studentId, $institutionId);
$invStmt->execute();
$invoices = $invStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$invStmt->close();

echo "Invoices (" . count($invoices) . "):\n";
echo sprintf("%-6s | %-32s | %8s | %8s | %8s | %-7s | %s\n",
    "ID", "Title", "Net Total", "Discount", "Paid", "Status", "Reason"
);
echo str_repeat("-", 100) . "\n";

foreach ($invoices as $inv) {
    echo sprintf("#%-5d | %-32s | %8.2f | %8.2f | %8.2f | %-7s | %s\n",
        $inv['id'],
        substr($inv['title'], 0, 32),
        (float)$inv['total_amount'],
        (float)$inv['discount_amount'],
        (float)$inv['paid_amount'],
        $inv['status'],
        (string)($inv['discount_reason'] ?? '-')
    );

    // Items
    $itStmt = $conn->prepare("
        SELECT id, fee_head_title, amount, discount_amount, paid_amount
        FROM fee_invoice_items
        WHERE invoice_id = ? AND institution_id = ?
        ORDER BY id ASC
    ");
    $itStmt->bind_param("ii", $inv['id'], $institutionId);
    $itStmt->execute();
    $items = $itStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itStmt->close();

    foreach ($items as $it) {
        echo sprintf("       -> Item #%-5d %-28s Gross: %8.2f | Disc: %8.2f | Paid: %8.2f\n",
            $it['id'],
            substr($it['fee_head_title'], 0, 28),
            (float)$it['amount'],
            (float)$it['discount_amount'],
            (float)$it['paid_amount']
        );
    }
}

// Student Financial Ledger
$payService = new FeePaymentService($conn, $institutionId);
$ledger = $payService->getStudentLedger($studentId);

if (($ledger['status'] ?? '') === 'success') {
    $sum = $ledger['summary'];
    echo "\nFinancial Ledger Summary:\n";
    echo "  Total Billed:   PKR " . number_format((float)$sum['total_billed'], 2) . "\n";
    echo "  Total Paid:     PKR " . number_format((float)$sum['total_paid'], 2) . "\n";
    echo "  Total Discount: PKR " . number_format((float)$sum['total_discount'], 2) . "\n";
    echo "  Net Balance:    PKR " . number_format((float)$sum['balance'], 2) . "\n";
    echo "  Double Discounting Check: " . (abs((float)$sum['balance'] - ((float)$sum['total_billed'] - (float)$sum['total_paid'])) < 0.01 ? "PASSED (Clean)" : "FAILED") . "\n";
} else {
    echo "\nLedger lookup failed: " . ($ledger['message'] ?? 'Unknown error') . "\n";
}
echo "===============================================================================\n";
