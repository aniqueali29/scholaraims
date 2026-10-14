<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/FoxPro2026IncrementalContractService.php';

$source = 'C:/Users/hp/Desktop/jinnah/addmition.dbf';
if (!is_file($source)) {
    fwrite(STDERR, "FAIL: FoxPro source is unavailable.\n");
    exit(1);
}

$preview = (new FoxPro2026IncrementalContractService($conn, 1, 3, $source))->preview();
$byRoll = [];
foreach ($preview['candidates'] as $row) $byRoll[$row['roll_no']] = $row;
$loadLive = static function(string $roll) use ($conn): ?array {
    $stmt = $conn->prepare("SELECT s.id, a.fee_plan_id, a.billing_mode, a.installment_count,
            a.first_installment_amount, a.recurring_amount, a.contract_net_amount,
            a.next_installment_no, a.next_due_date,
            COALESCE((SELECT SUM(i.total_amount) FROM fee_invoices i
                WHERE i.institution_id=a.institution_id AND i.fee_assignment_id=a.id
                  AND i.status NOT IN ('cancelled','exempted')),0)
            + COALESCE((SELECT SUM(fii.amount-fii.discount_amount)
                FROM fee_invoice_items fii JOIN fee_invoices legacy
                  ON legacy.id=fii.invoice_id AND legacy.institution_id=fii.institution_id
                WHERE fii.institution_id=a.institution_id AND fii.fee_assignment_id=a.id
                  AND legacy.fee_assignment_id IS NULL
                  AND legacy.status NOT IN ('cancelled','exempted')),0) billed
        FROM students s
        JOIN student_fee_plan_assignments a
          ON a.institution_id=s.institution_id AND a.student_id=s.id
         AND a.session_id=s.session_id AND a.financial_purpose='tuition' AND a.status='active'
        WHERE s.institution_id=1 AND s.session_id=3 AND s.roll_no=?
        LIMIT 1");
    $stmt->bind_param('s', $roll);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
};
$saqib = $byRoll['26-ELT-27'] ?? $loadLive('26-ELT-27');
$ai32 = $byRoll['26-AI-32'] ?? $loadLive('26-AI-32');
$ai29 = $byRoll['26-AI-29'] ?? $loadLive('26-AI-29');
$ahsan = $byRoll['26-MT-62'] ?? $loadLive('26-MT-62');
$saqibUnbilled = isset($byRoll['26-ELT-27']) ? (float)$saqib['unbilled_net'] : (float)$saqib['contract_net_amount'] - (float)$saqib['billed'];
$ai32Unbilled = isset($byRoll['26-AI-32']) ? (float)$ai32['unbilled_net'] : (float)$ai32['contract_net_amount'] - (float)$ai32['billed'];
$ai29Unbilled = isset($byRoll['26-AI-29']) ? (float)$ai29['unbilled_net'] : (float)$ai29['contract_net_amount'] - (float)$ai29['billed'];
$ahsanUnbilled = isset($byRoll['26-MT-62']) ? (float)$ahsan['unbilled_net'] : (float)$ahsan['contract_net_amount'] - (float)$ahsan['billed'];
$checks = [
    'reconciliation is idempotent after application' => $preview['candidate_count'] === 0,
    'cash is preserved by invoice split' => abs((float)$preview['issued_total_after'] - (float)$preview['preserved_paid_total']) < 0.009,
    'Saqib is monthly 5,000' => $saqib && ($saqib['mode'] ?? $saqib['billing_mode']) === 'installments' && abs((float)$saqib['recurring_amount'] - 5000) < 0.009,
    'Saqib retains 35,000 unbilled' => abs($saqibUnbilled - 35000) < 0.009,
    'Saqib next date follows source date' => $saqib && ($saqib['next_due_date'] ?? null) === '2026-11-08',
    'AI-32 uses the AI plan' => $ai32 && (int)($ai32['target_tuition_plan_id'] ?? $ai32['fee_plan_id']) === 2213,
    'AI-32 is monthly 6,000 with 42,000 unbilled' => $ai32 && abs((float)$ai32['recurring_amount'] - 6000) < 0.009 && abs($ai32Unbilled - 42000) < 0.009,
    'AI-29 remains deferred' => $ai29 && ($ai29['mode'] ?? $ai29['billing_mode']) === 'deferred' && abs($ai29Unbilled - 21000) < 0.009,
    'MT-62 is monthly 5,000' => $ahsan && ($ahsan['mode'] ?? $ahsan['billing_mode']) === 'installments' && abs((float)$ahsan['recurring_amount'] - 5000) < 0.009,
    'MT-62 retains 35,000 unbilled' => abs($ahsanUnbilled - 35000) < 0.009,
    'MT-62 next date follows its first FoxPro receipt' => $ahsan && ($ahsan['next_due_date'] ?? null) === '2026-10-21',
];

$failed = 0;
foreach ($checks as $label => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . ": {$label}\n";
    if (!$ok) $failed++;
}
echo count($checks) . " checks, {$failed} failures.\n";
exit($failed === 0 ? 0 : 1);
