<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/FoxProPercentageDiscountReconciliationService.php';
require_once dirname(__DIR__) . '/includes/FeeInvoiceService.php';

$sourceDirectory = 'C:\\Users\\hp\\Desktop\\jinnah';
$preview = (new FoxProPercentageDiscountReconciliationService(
    $conn,
    1,
    $sourceDirectory . '\\addmition.dbf',
    $sourceDirectory . '\\fee.dbf'
))->preview();

$checks = [
    'both sessions expose exactly 35 verified 10% source records' => (int)$preview['target_count'] === 35,
    'all verified discounts are represented by proper contracts' => (int)$preview['already_correct_count'] === 35,
    'reconciliation is idempotent' => (int)$preview['repair_count'] === 0,
    'there are no ambiguous source or ledger blockers' => (int)$preview['blocker_count'] === 0,
];

$stmt = $conn->prepare("SELECT a.contract_gross_amount,a.contract_discount_amount,a.contract_net_amount,p.discount_type,p.discount_value FROM students s JOIN student_fee_plan_assignments a ON a.student_id=s.id AND a.institution_id=s.institution_id JOIN fee_concession_policies p ON p.id=a.discount_policy_id AND p.institution_id=a.institution_id WHERE s.institution_id=1 AND s.roll_no='26-CT-25' AND a.financial_purpose='tuition' AND a.status='active'");
$stmt->execute();
$muddasar = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();
$checks['Muddasar has the verified tuition contract'] = abs((float)($muddasar['contract_gross_amount'] ?? 0) - 40000.0) < 0.009
    && abs((float)($muddasar['contract_discount_amount'] ?? 0) - 4000.0) < 0.009
    && abs((float)($muddasar['contract_net_amount'] ?? 0) - 36000.0) < 0.009
    && ($muddasar['discount_type'] ?? '') === 'percent'
    && abs((float)($muddasar['discount_value'] ?? 0) - 10.0) < 0.009;

$sessionId = (int)($conn->query("SELECT id FROM academic_sessions WHERE institution_id = 1 AND name = '2026-2027' LIMIT 1")->fetch_assoc()['id'] ?? 0);
$invoiceService = new FeeInvoiceService($conn, 1, $sessionId);
$areebOverview = $invoiceService->getInvoicesOverview(['q_inv' => '26-AI-6', 'f_status' => 'all', 'f_sess' => $sessionId], 1, 10);
$areeb = $areebOverview['invoices'][0] ?? [];
$checks['invoice overview exposes Muhammad Areeb lump-sum policy, rate, gross, and discount'] =
    ($areeb['concession_summary'] ?? '') === '10% lump-sum discount'
    && ($areeb['concession_rate'] ?? '') === '10%'
    && abs((float)($areeb['contract_gross_amount'] ?? 0) - 68000.0) < 0.009
    && abs((float)($areeb['contract_discount_amount'] ?? 0) - 4800.0) < 0.009
    && abs((float)($areeb['total_amount'] ?? 0) - 63200.0) < 0.009;

$qfOverview = $invoiceService->getInvoicesOverview(['q_inv' => '26-SWT-7', 'f_status' => 'all', 'f_sess' => $sessionId], 1, 10);
$hfOverview = $invoiceService->getInvoicesOverview(['q_inv' => '26-SWT-9', 'f_status' => 'all', 'f_sess' => $sessionId], 1, 10);
$checks['invoice overview labels QF and HF concessions with their recorded rates'] =
    (($qfOverview['invoices'][0]['concession_summary'] ?? '') === 'QF — 25% concession')
    && (($hfOverview['invoices'][0]['concession_summary'] ?? '') === 'HF — 50% concession');

$areebExport = $invoiceService->getInvoicesForExport([
    'q_inv' => '26-AI-6',
    'f_status' => 'all',
    'f_sess' => $sessionId,
    'f_type' => 'student_invoices',
], 10);
$exportRow = $areebExport[0] ?? [];
$checks['invoice export carries the same authoritative concession fields'] =
    ($exportRow['concession_rate'] ?? '') === '10%'
    && str_contains((string)($exportRow['concession_policy'] ?? ''), 'Lump-sum Payment 10%')
    && abs((float)($exportRow['contract_gross_amount'] ?? 0) - 68000.0) < 0.009
    && abs((float)($exportRow['contract_discount_amount'] ?? 0) - 4800.0) < 0.009;

$failures = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS' : 'FAIL') . ": $label\n";
    if (!$passed) $failures++;
}
echo count($checks) . " checks, $failures failures.\n";
exit($failures > 0 ? 1 : 0);
