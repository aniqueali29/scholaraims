<?php
/**
 * ScholarAIMS - Finance Help & Operations Training Page Controller
 * Thin Controller -> View Partial architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl());
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/url_helpers.php');

// Canonical Clean URL Enforcement (/finance-help)
enforceCleanAppRoute('finance_help.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
$userEmail = $_SESSION['email'] ?? '';
$userId = (int)($_SESSION['user_id'] ?? 0);

// RBAC Permission Check
$has_finance_module = isModuleEnabled('finance', $institution);
$can_see_finance_help = $has_finance_module && (
    checkPermission('finance') ||
    checkPermission('fee_invoices') ||
    checkPermission('staff_management') ||
    in_array($_SESSION['role'] ?? '', ['super_admin', 'admin', 'institution_admin', 'accountant', 'staff'], true)
);

if (!$can_see_finance_help) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access. Finance permission required.']);
        exit;
    }
    header("Location: index.php?error=unauthorized");
    exit;
}

// Render Presentation Layout View
require_once(__DIR__ . '/views/finance_help/layout.php');
