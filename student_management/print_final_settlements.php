<?php
/**
 * Authenticated final-settlement account statement printer.
 * This document consolidates balances for review without replacing invoices.
 */
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/FeePrintService.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
    http_response_code(403);
    exit('Access Denied: Invalid security token.');
}

$institution = requireInstitutionApproval($conn);
requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');
if (!checkPermission('fee_invoice_view')) {
    http_response_code(403);
    exit("Access Denied: Permission 'fee_invoice_view' required.");
}

$runKey = trim((string)($_POST['billing_run_key'] ?? ''));
$statements = FeePrintService::getFinalSettlementStatements($conn, (int)$institution['id'], $runKey);
if (!$statements) {
    http_response_code(404);
    exit('No valid final-settlement statements were found for this institution.');
}

$documentTitle = 'Final Settlement Account Statements';
include __DIR__ . '/views/fees/final_settlement_statement.php';
