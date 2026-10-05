<?php
/**
 * Lightweight deferred data for the Finance Executive dashboard.
 */

require_once(__DIR__ . '/../includes/session_config.php');
include(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/DashboardService.php');
require_once(__DIR__ . '/../includes/DaybookService.php');
require_once(__DIR__ . '/../includes/FinanceOverviewService.php');

header('Content-Type: application/json');
requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Unauthorized']);

$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => $check['message']]);
    exit;
}

$institution = $check['institution'];
$capabilities = DashboardService::resolveDashboardCapabilities($_SESSION, $institution);
if (empty($capabilities['allowed_views']['finance'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Finance dashboard access denied.']);
    exit;
}

$institutionId = (int)$institution['id'];
$liquidity = (new DaybookService($conn, $institutionId))->getLiquiditySummary();
$sessionId = (int)($institution['active_session_id'] ?? 0);
try {
    $timezone = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
} catch (Throwable $e) {
    $timezone = new DateTimeZone('Asia/Karachi');
}
$overview = new FinanceOverviewService($conn, $institutionId, $sessionId > 0 ? $sessionId : null, $timezone);

echo json_encode([
    'success' => true,
    'currency' => $institution['currency_symbol'] ?? 'Rs.',
    'liquidity' => $liquidity,
    'today_collections' => $overview->getTodayFeeCollections(),
    'monthly_trends' => $overview->getMonthlyFinancialTrends(6),
]);
