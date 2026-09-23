<?php
/**
 * ScholarAIMS — Audit FoxPro Concession Discrepancies
 *
 * Identifies students whose total fee ceiling or invoiced amount is below the normal
 * standard fee package for their session & program, but whose stored concession_type is 'None'.
 * These indicate custom/discretionary concessions or legacy reductions without explicit FoxPro labels.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$instId = 1;
$options = getopt('', ['session::', 'json::']);
$sessionFilter = isset($options['session']) ? (int)$options['session'] : null;

// Baseline normal fees by technology code for DAE programs:
// Default DAE: Y1=60000, Y2=40000, Y3=40000
// Artificial Intelligence: Y1=68000, Y2=48000, Y3=48000
$normalFees = [
    'AI' => [1 => 68000.0, 2 => 48000.0, 3 => 48000.0],
    'default' => [1 => 60000.0, 2 => 40000.0, 3 => 40000.0],
];

echo "===============================================================================\n";
echo "    ScholarAIMS — Below-Normal Fee & Concession Audit Report                  \n";
echo "===============================================================================\n";
echo "Active Database: " . $conn->query("SELECT DATABASE()")->fetch_row()[0] . "\n";
echo "Institution ID:  {$instId}\n";
if ($sessionFilter) {
    echo "Session Filter:  {$sessionFilter}\n";
}
echo "Timestamp:       " . date('Y-m-d H:i:s') . "\n\n";

$whereSession = $sessionFilter ? "AND sa.academic_session_id = {$sessionFilter}" : "";

$sql = "
    SELECT sa.id as admission_id, sa.roll_number, sa.concession_type, sa.class_name,
           s.id as student_id, s.name, s.father_name, s.phone,
           t.code as tech_code, t.name as tech_name,
           ses.id as session_id, ses.session_name,
           COALESCE(SUM(i.total_amount), 0) as total_invoiced,
           COALESCE(SUM(i.paid_amount), 0) as total_paid,
           COALESCE(SUM(i.total_amount - i.paid_amount), 0) as balance
    FROM student_admissions sa
    JOIN students s ON sa.student_id = s.id AND s.institution_id = sa.institution_id
    LEFT JOIN technologies t ON sa.technology_id = t.id
    LEFT JOIN academic_sessions ses ON sa.academic_session_id = ses.id
    LEFT JOIN fee_invoices i ON i.student_id = s.id AND i.institution_id = sa.institution_id
    WHERE sa.institution_id = ?
      AND (sa.concession_type = 'None' OR sa.concession_type IS NULL OR sa.concession_type = '')
      {$whereSession}
    GROUP BY sa.id
    HAVING total_invoiced > 0
    ORDER BY ses.id DESC, t.name ASC, sa.roll_number ASC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $instId);
$stmt->execute();
$res = $stmt->get_result();

$discrepancies = [];
$statsBySession = [];

while ($row = $res->fetch_assoc()) {
    $techCode = strtoupper(trim((string)($row['tech_code'] ?? '')));
    $techName = trim((string)($row['tech_name'] ?? ''));
    $isAi = ($techCode === 'AI' || stripos($techName, 'Artificial') !== false);
    $ruleKey = $isAi ? 'AI' : 'default';

    // Determine year number from class name
    $cls = strtolower($row['class_name'] ?? '');
    $yearNo = 1;
    if (str_contains($cls, '2nd') || str_contains($cls, 'second') || str_contains($cls, 'year 2')) {
        $yearNo = 2;
    } elseif (str_contains($cls, '3rd') || str_contains($cls, 'third') || str_contains($cls, 'year 3')) {
        $yearNo = 3;
    }

    $expected = $normalFees[$ruleKey][$yearNo] ?? $normalFees['default'][1];
    $invoiced = (float)$row['total_invoiced'];

    // If invoiced is less than normal package fee, flag as custom/discretionary concession
    if ($invoiced < $expected) {
        $diff = round($expected - $invoiced, 2);
        $pct = round(($diff / $expected) * 100, 1);
        $row['expected_normal'] = $expected;
        $row['discount_amount'] = $diff;
        $row['implied_discount_pct'] = $pct;
        $row['year_no'] = $yearNo;

        $sessName = $row['session_name'] ?: "Session #{$row['session_id']}";
        $statsBySession[$sessName] = ($statsBySession[$sessName] ?? 0) + 1;
        $discrepancies[] = $row;
    }
}
$stmt->close();

$totalCount = count($discrepancies);
echo "Total Discrepant Students Found: {$totalCount}\n\n";

echo "Breakdown by Academic Session:\n";
foreach ($statsBySession as $sess => $cnt) {
    echo "  - {$sess}: {$cnt} students\n";
}

echo "\nSample Discrepancy Records (Top 25):\n";
echo str_pad("Roll Number", 15) . str_pad("Student Name", 28) . str_pad("Tech", 18) . str_pad("Invoiced", 12) . str_pad("Normal", 12) . str_pad("Discount", 12) . "Implied %\n";
echo str_repeat("-", 105) . "\n";

foreach (array_slice($discrepancies, 0, 25) as $d) {
    echo str_pad($d['roll_number'], 15) .
         str_pad(substr($d['name'], 0, 26), 28) .
         str_pad(substr($d['tech_name'] ?? 'General', 0, 16), 18) .
         str_pad(number_format($d['total_invoiced'], 0), 12) .
         str_pad(number_format($d['expected_normal'], 0), 12) .
         str_pad(number_format($d['discount_amount'], 0), 12) .
         "{$d['implied_discount_pct']}%\n";
}

// Write JSON artifact
$reportPath = __DIR__ . '/reports/concession_discrepancy_audit.json';
if (!is_dir(dirname($reportPath))) {
    mkdir(dirname($reportPath), 0777, true);
}
file_put_contents($reportPath, json_encode([
    'timestamp' => date('c'),
    'institution_id' => $instId,
    'total_discrepancies' => $totalCount,
    'session_breakdown' => $statsBySession,
    'discrepancies' => $discrepancies
], JSON_PRETTY_PRINT));

echo "\nReport saved to: " . realpath($reportPath) . "\n";
echo "Audit complete.\n";
