<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';

function liveRows(mysqli $db, string $sql, string $types = '', array $params = []): array {
    $stmt = $db->prepare($sql);
    if (!$stmt) throw new RuntimeException($db->error);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

$institutionId = 1;
$sessionId = (int)(liveRows($conn, 'SELECT active_session_id FROM institutions WHERE id=?', 'i', [$institutionId])[0]['active_session_id'] ?? 0);
if ($sessionId <= 0) throw new RuntimeException('No active session.');

$plans = liveRows($conn, "SELECT id,short_code,name,total_amount,is_active FROM fee_plans WHERE institution_id=? AND session_id=? AND short_code IN ('B25Y2','B24Y3') ORDER BY short_code", 'ii', [$institutionId,$sessionId]);
$report = ['active_session_id'=>$sessionId,'packages'=>[]];
$planIds = [];
foreach ($plans as $plan) {
    $planId = (int)$plan['id']; $planIds[$planId] = (string)$plan['short_code'];
    $assignments = liveRows($conn, "SELECT COUNT(*) c,COALESCE(SUM(contract_net_amount),0) net FROM student_fee_plan_assignments WHERE institution_id=? AND fee_plan_id=? AND status='active'", 'ii', [$institutionId,$planId])[0];
    $invoices = liveRows($conn, 'SELECT COUNT(*) c,COALESCE(SUM(total_amount),0) total,COALESCE(SUM(paid_amount),0) paid,COALESCE(SUM(total_amount-paid_amount),0) balance FROM fee_invoices WHERE institution_id=? AND fee_plan_id=?', 'ii', [$institutionId,$planId])[0];
    $payments = liveRows($conn, "SELECT COUNT(*) c,COALESCE(SUM(p.amount),0) total FROM fee_payments p JOIN fee_invoices i ON i.institution_id=p.institution_id AND i.id=p.invoice_id WHERE p.institution_id=? AND i.fee_plan_id=? AND p.status='captured'", 'ii', [$institutionId,$planId])[0];
    $report['packages'][$plan['short_code']] = ['plan'=>$plan,'assignments'=>$assignments,'invoices'=>$invoices,'payments'=>$payments];
}

$service = new FeeInvoiceService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi'));
$overview = $service->getInvoicesOverview(['f_sess'=>$sessionId,'f_status'=>'all','f_type'=>'student_invoices','_export'=>1], 1, 50001);
$visible = [];
foreach ($planIds as $planId => $code) $visible[$code] = ['student_groups'=>0,'invoice_children'=>0,'total'=>0.0,'paid'=>0.0,'balance'=>0.0];
foreach ($overview['invoices'] as $group) {
    $found = [];
    foreach (($group['invoice_children'] ?? []) as $child) {
        $planId = (int)($child['fee_plan_id'] ?? 0);
        if (!isset($planIds[$planId])) continue;
        $code = $planIds[$planId]; $found[$code] = true;
        $visible[$code]['invoice_children']++;
        $visible[$code]['total'] += (float)$child['total_amount'];
        $visible[$code]['paid'] += (float)$child['paid_amount'];
        $visible[$code]['balance'] += max(0.0, (float)$child['total_amount'] - (float)$child['paid_amount']);
    }
    foreach (array_keys($found) as $code) $visible[$code]['student_groups']++;
}
foreach ($visible as &$row) foreach (['total','paid','balance'] as $key) $row[$key] = round($row[$key], 2);
unset($row);
$report['invoice_overview'] = ['total_student_groups'=>(int)$overview['total_records'],'loaded_student_groups'=>count($overview['invoices']),'visible_packages'=>$visible];
$report['active_students'] = liveRows($conn, "SELECT class_name,COUNT(*) c FROM students WHERE institution_id=? AND session_id=? AND status='active' AND class_name IN ('2nd Year','3rd Year') GROUP BY class_name ORDER BY class_name", 'ii', [$institutionId,$sessionId]);

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
