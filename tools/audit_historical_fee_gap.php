<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';
define('SUPPRESS_ERROR_HANDLER', true);

$options = getopt('', ['env::']);
$envPath = trim((string)($options['env'] ?? ''));
if ($envPath !== '') {
    $env = [];
    foreach (@file($envPath, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $env[trim($key)] = trim(trim($value), "\"'");
    }
    foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $key) {
        if (empty($env[$key])) {
            throw new RuntimeException("Missing {$key} in env file.");
        }
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = mysqli_init();
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 15);
    $conn->real_connect($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME'], (int)$env['DB_PORT']);
    $conn->set_charset('utf8mb4');
} else {
    require_once __DIR__ . '/../connection/db_config.php';
}

function hfgRows(mysqli $db, string $sql, string $types = '', array $params = []): array
{
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException($db->error);
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

$institutionId = 1;
$sessions = hfgRows(
    $conn,
    'SELECT id,name,start_date,end_date,is_active FROM academic_sessions WHERE institution_id=? ORDER BY start_date,id',
    'i',
    [$institutionId]
);

$cohorts = [];
$detail = ['invoices' => [], 'payments' => []];
foreach (['B25Y2', 'B24Y3'] as $code) {
    $plan = hfgRows(
        $conn,
        'SELECT id,session_id,name,short_code FROM fee_plans WHERE institution_id=? AND short_code=? ORDER BY id DESC LIMIT 1',
        'is',
        [$institutionId, $code]
    )[0] ?? null;
    if (!$plan) {
        throw new RuntimeException("Missing fee plan {$code}.");
    }
    $planId = (int)$plan['id'];
    $studentControl = hfgRows(
        $conn,
        "SELECT COUNT(DISTINCT student_id) students FROM fee_invoices WHERE institution_id=? AND fee_plan_id=?",
        'ii',
        [$institutionId, $planId]
    )[0];
    $history = hfgRows(
        $conn,
        "SELECT i.session_id,s.name session_name,i.academic_year_no,COUNT(*) invoices,COUNT(DISTINCT i.student_id) students,COALESCE(SUM(i.total_amount),0) billed,COALESCE(SUM(i.paid_amount),0) invoice_paid,COUNT(p.id) payments,COALESCE(SUM(CASE WHEN p.status='captured' THEN p.amount ELSE 0 END),0) payment_paid
         FROM fee_invoices current_invoice
         JOIN fee_invoices i ON i.institution_id=current_invoice.institution_id AND i.student_id=current_invoice.student_id
         LEFT JOIN academic_sessions s ON s.institution_id=i.institution_id AND s.id=i.session_id
         LEFT JOIN fee_payments p ON p.institution_id=i.institution_id AND p.invoice_id=i.id AND p.status='captured'
         WHERE current_invoice.institution_id=? AND current_invoice.fee_plan_id=?
         GROUP BY i.session_id,s.name,i.academic_year_no
         ORDER BY s.start_date,i.academic_year_no",
        'ii',
        [$institutionId, $planId]
    );
    $cohorts[$code] = ['plan' => $plan, 'student_control' => $studentControl, 'history' => $history];

    $detail['invoices'][$code] = hfgRows(
        $conn,
        "SELECT i.id,i.student_id,i.session_id,s.name session_name,i.academic_year_no,i.title,i.total_amount,i.paid_amount,i.discount_amount,i.status,i.due_date,COALESCE(i.issued_at,i.created_at) issue_date
         FROM (SELECT DISTINCT student_id FROM fee_invoices WHERE institution_id=? AND fee_plan_id=?) roster
         JOIN fee_invoices i ON i.institution_id=? AND i.student_id=roster.student_id
         LEFT JOIN academic_sessions s ON s.institution_id=i.institution_id AND s.id=i.session_id
         ORDER BY i.student_id,i.session_id,i.academic_year_no,i.id",
        'iii',
        [$institutionId, $planId, $institutionId]
    );
    $detail['payments'][$code] = hfgRows(
        $conn,
        "SELECT p.id,p.student_id,p.invoice_id,i.session_id,s.name session_name,i.academic_year_no,i.title invoice_title,p.transaction_ref,p.payment_date,p.amount,p.status,p.payment_method
         FROM (SELECT DISTINCT student_id FROM fee_invoices WHERE institution_id=? AND fee_plan_id=?) roster
         JOIN fee_payments p ON p.institution_id=? AND p.student_id=roster.student_id AND p.status='captured'
         JOIN fee_invoices i ON i.institution_id=p.institution_id AND i.id=p.invoice_id
         LEFT JOIN academic_sessions s ON s.institution_id=i.institution_id AND s.id=i.session_id
         ORDER BY p.student_id,p.payment_date,p.id",
        'iii',
        [$institutionId, $planId, $institutionId]
    );
}

$areeb = hfgRows(
    $conn,
    "SELECT s.id student_id,s.roll_no,s.old_roll_no,s.name,i.id invoice_id,i.session_id,ax.name session_name,i.academic_year_no,i.title,i.total_amount,i.paid_amount,i.status,p.id payment_id,p.transaction_ref,p.payment_date,p.amount,p.status payment_status
     FROM students s
     LEFT JOIN fee_invoices i ON i.institution_id=s.institution_id AND i.student_id=s.id
     LEFT JOIN academic_sessions ax ON ax.institution_id=i.institution_id AND ax.id=i.session_id
     LEFT JOIN fee_payments p ON p.institution_id=i.institution_id AND p.invoice_id=i.id
     WHERE s.institution_id=? AND (s.old_roll_no='24-DAE-MEC-E-R-18' OR s.roll_no='24-DAE-MEC-E-R-18')
     ORDER BY i.session_id,i.academic_year_no,i.id,p.id",
    'i',
    [$institutionId]
);

echo json_encode(
    ['sessions' => $sessions, 'cohorts' => $cohorts, 'areeb_ali' => $areeb],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
) . PHP_EOL;

$detailJson = json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$detailBlob = base64_encode(gzencode($detailJson, 9));
echo 'HFG_DETAIL_SHA256=' . hash('sha256', $detailJson) . PHP_EOL;
echo 'HFG_DETAIL_BYTES=' . strlen($detailJson) . PHP_EOL;
foreach (str_split($detailBlob, 3000) as $index => $chunk) {
    echo 'HFG_DETAIL_' . str_pad((string)($index + 1), 4, '0', STR_PAD_LEFT) . '=' . $chunk . PHP_EOL;
}
echo 'HFG_DETAIL_END' . PHP_EOL;
