<?php
/**
 * ScholarAIMS - Financial Accounting & Daybook Controller
 * Orchestration controller & CSRF-protected AJAX endpoints for Module F
 *
 * Implements reverse-engineered FoxPro accounting logic (vouch.dbf, cash_rec.scx, bank_rec.scx)
 * Decoupled Controller -> Service Layer (DaybookService) -> View Partials architecture.
 */

ob_start();

require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null, !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
require_once(__DIR__ . '/../includes/DaybookService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';

// Permission check: explicit accounting or finance permission.
$can_manage = checkPermission('accounting_daybook') || checkPermission('finance');
if (!$can_manage) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Access Denied: Insufficient permissions for Accounting Daybook.']);
        exit;
    }
    http_response_code(403);
    die("Access Denied: Insufficient permissions.");
}

$daybookService = new DaybookService($conn, $institution_id, (int)($_SESSION['user_id'] ?? 0));
// A read-only visit or denied POST must never create accounting records.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['action']) && checkPermission('daybook_config')) {
    $daybookService->ensureDefaultVoucherTypes();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ==========================================
// AJAX DISPATCHER (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');

    $action = trim($_POST['action'] ?? '');
    requirePageAction('daybook', $action);

    // Strict CSRF verification for all state mutations
    if (in_array($action, ['save_account', 'save_voucher_type', 'post_voucher', 'save_account_mapping'], true)) {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            echo json_encode(['success' => false, 'message' => 'Invalid or expired CSRF security token.']);
            exit;
        }
    }

    if ($action === 'save_account') {
        $res = $daybookService->saveAccount([
            'account_id'       => (int)($_POST['account_id'] ?? 0),
            'account_code'     => $_POST['account_code'] ?? '',
            'account_name'     => $_POST['account_name'] ?? '',
            'account_type'     => $_POST['account_type'] ?? 'asset',
            'normal_balance'   => $_POST['normal_balance'] ?? 'debit',
            'opening_balance'  => (float)($_POST['opening_balance'] ?? 0),
            'is_cash_account'  => !empty($_POST['is_cash_account']) ? 1 : 0,
            'is_bank_account'  => !empty($_POST['is_bank_account']) ? 1 : 0,
        ]);
        echo json_encode($res);
        exit;
    }

    if ($action === 'save_voucher_type') {
        $res = $daybookService->saveVoucherType([
            'voucher_type_id'  => (int)($_POST['voucher_type_id'] ?? 0),
            'type_code'        => $_POST['type_code'] ?? '',
            'label'            => $_POST['label'] ?? '',
            'prefix'           => $_POST['prefix'] ?? '',
            'affects_cashbook' => !empty($_POST['affects_cashbook']) ? 1 : 0,
            'affects_bankbook' => !empty($_POST['affects_bankbook']) ? 1 : 0,
        ]);
        echo json_encode($res);
        exit;
    }

    if ($action === 'post_voucher') {
        $typeCode = trim($_POST['type_code'] ?? '');
        $date = trim($_POST['voucher_date'] ?? date('Y-m-d'));
        $description = trim($_POST['description'] ?? '');
        $rawEntries = $_POST['entries'] ?? [];

        if (is_string($rawEntries)) {
            $rawEntries = json_decode($rawEntries, true) ?: [];
        }

        if (!is_array($rawEntries) || count($rawEntries) === 0) {
            echo json_encode(['success' => false, 'message' => 'Voucher requires at least two balanced ledger entries.']);
            exit;
        }

        $userId = (int)($_SESSION['user_id'] ?? 0);
        $res = $daybookService->postVoucher($typeCode, $date, $rawEntries, $description, $userId);
        echo json_encode($res);
        exit;
    }

    if ($action === 'fetch_daybook_summary' || $action === 'get_daybook_summary') {
        $date = trim($_POST['date'] ?? date('Y-m-d'));
        if (!DateTime::createFromFormat('Y-m-d', $date)) {
            $date = date('Y-m-d');
        }
        $summary = $daybookService->getDaybookSummary($date);
        echo json_encode(['success' => true, 'date' => $date, 'summary' => $summary]);
        exit;
    }

    if ($action === 'get_voucher_details') {
        $voucherId = (int)($_POST['voucher_id'] ?? 0);
        $voucher = $daybookService->getVoucherDetails($voucherId);
        if ($voucher) {
            echo json_encode(['success' => true, 'voucher' => $voucher]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Voucher not found or access denied.']);
        }
        exit;
    }

    if ($action === 'save_account_mapping') {
        $key = trim($_POST['mapping_key'] ?? '');
        $accId = (int)($_POST['account_id'] ?? 0);
        $ok = $daybookService->saveAccountMapping($key, $accId);
        echo json_encode([
            'success' => $ok,
            'message' => $ok ? 'Account mapping saved successfully.' : 'Failed to save account mapping.'
        ]);
        exit;
    }

    if ($action === 'get_account_mappings') {
        $mappings = $daybookService->getAccountMappings();
        echo json_encode(['success' => true, 'mappings' => $mappings]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action requested.']);
    exit;
}

// ==========================================
// GET AJAX DISPATCHER
// ==========================================
if (isset($_GET['action'])) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');
    $action = trim($_GET['action']);

    if ($action === 'fetch_daybook_summary' || $action === 'get_daybook_summary') {
        $date = trim($_GET['date'] ?? date('Y-m-d'));
        if (!DateTime::createFromFormat('Y-m-d', $date)) {
            $date = date('Y-m-d');
        }
        $summary = $daybookService->getDaybookSummary($date);
        echo json_encode(['success' => true, 'date' => $date, 'summary' => $summary]);
        exit;
    }

    if ($action === 'get_voucher_details') {
        $voucherId = (int)($_GET['voucher_id'] ?? 0);
        $voucher = $daybookService->getVoucherDetails($voucherId);
        if (!$voucher) {
            echo json_encode(['success' => false, 'message' => 'Voucher not found or access denied.']);
            exit;
        }
        echo json_encode(['success' => true, 'voucher' => $voucher]);
        exit;
    }
}

// ==========================================
// VIEW ORCHESTRATION & PRESENTATION DATA
// ==========================================
$active_tab = trim($_GET['tab'] ?? 'daybook');
$filter_date = trim($_GET['date'] ?? date('Y-m-d'));
if (!DateTime::createFromFormat('Y-m-d', $filter_date)) {
    $filter_date = date('Y-m-d');
}

$summary = $daybookService->getDaybookSummary($filter_date);
$accounts = $daybookService->getAccounts();
$voucher_types = $daybookService->getVoucherTypes();
$daily_vouchers = $daybookService->getRecentVouchers(50, $filter_date);
$recent_vouchers = $daybookService->getRecentVouchers(50);
$account_mappings = $daybookService->getAccountMappings();

// Date range for Accounting Reports tab (Trial Balance, Cash Book, Bank Book, Voucher Journal)
$report_start_date = trim($_GET['start_date'] ?? date('Y-m-01'));
$report_end_date = trim($_GET['end_date'] ?? date('Y-m-t'));
if (!DateTime::createFromFormat('Y-m-d', $report_start_date)) {
    $report_start_date = date('Y-m-01');
}
if (!DateTime::createFromFormat('Y-m-d', $report_end_date)) {
    $report_end_date = date('Y-m-t');
}
if ($report_start_date > $report_end_date) {
    [$report_start_date, $report_end_date] = [$report_end_date, $report_start_date];
}

$trial_balance = null;
$cash_book = null;
$bank_book = null;
$voucher_summary = null;

if ($active_tab === 'reports') {
    $trial_balance = $daybookService->getTrialBalance($report_start_date, $report_end_date);
    $cash_book = $daybookService->getCashBook($report_start_date, $report_end_date);
    $bank_book = $daybookService->getBankBook($report_start_date, $report_end_date);
    $voucher_summary = $daybookService->getVoucherSummary($report_start_date, $report_end_date);
}

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

require_once(__DIR__ . '/views/daybook/daybook_layout.php');

if (ob_get_level() > 0) ob_end_flush();
