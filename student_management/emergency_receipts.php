<?php
ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
requireLogin($_SERVER['REQUEST_URI'] ?? null);
require_once('../includes/app_context.php');
require_once('../includes/url_helpers.php');
require_once('../includes/EmergencyReceiptService.php');
require_once('../includes/FeeCollectionReconciliationService.php');
require_once('../includes/AdmissionRefundService.php');
enforceCleanAppRoute('emergency_receipts.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$isAjax = isset($_GET['ajax']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
$canView = isModuleEnabled('finance', $institution) && checkPermission('emergency_receipts');
if (!$canView) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') { header('Content-Type: application/json'); echo json_encode(['status'=>'error','message'=>'Emergency receipt permission is required.']); exit; }
    header('Location: index.php?error=unauthorized'); exit;
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
try { $instTz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi'); } catch (Throwable) { $instTz = new DateTimeZone('Asia/Karachi'); }
$service = new EmergencyReceiptService($conn,$institution_id,$active_session_id,(int)($_SESSION['user_id'] ?? 0),$instTz);
$collectionReconciliationService = new FeeCollectionReconciliationService($conn,$institution_id,(int)($_SESSION['user_id'] ?? 0),$instTz);
$refundService = new AdmissionRefundService($conn, $institution_id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) { echo json_encode(['status'=>'error','message'=>'Invalid or expired security token.','new_csrf'=>$_SESSION['csrf_token']]); exit; }
    $action=(string)($_POST['action'] ?? '');
    if ($action === 'create_batch') {
        if (!checkPermission('emergency_receipt_issue')) $response=['status'=>'error','message'=>'You cannot issue emergency receipt batches.'];
        else $response=$service->createBatch((int)($_POST['quantity'] ?? 0),(int)($_POST['assigned_to_user_id'] ?? 0),(string)($_POST['notes'] ?? ''));
    } elseif ($action === 'transfer_custody') {
        if (!checkPermission('emergency_receipt_issue')) $response=['status'=>'error','message'=>'You cannot transfer controlled receipt stock.'];
        else $response=$service->transferBatchCustody((int)($_POST['batch_id'] ?? 0),(int)($_POST['assigned_to_user_id'] ?? 0),(string)($_POST['reason'] ?? ''));
    } elseif ($action === 'mark_unavailable') {
        if (!checkPermission('emergency_receipt_issue')) $response=['status'=>'error','message'=>'You cannot control emergency receipt stock.'];
        else $response=$service->markUnavailable((string)($_POST['receipt_code'] ?? ''),(string)($_POST['receipt_status'] ?? ''),(string)($_POST['reason'] ?? ''));
    } elseif ($action === 'credit_options') {
        if (!checkPermission('emergency_receipt_reconcile')) $response=['status'=>'error','message'=>'You cannot manage emergency credits.'];
        else $response=$service->creditOptions((int)($_POST['student_credit_id'] ?? 0));
    } elseif ($action === 'retry_credit') {
        if (!checkPermission('emergency_receipt_reconcile')) $response=['status'=>'error','message'=>'You cannot manage emergency credits.'];
        else $response=$service->retryCredit((int)($_POST['student_credit_id'] ?? 0),$institution,$userEmail);
    } elseif ($action === 'allocate_credit') {
        if (!checkPermission('emergency_receipt_reconcile')) $response=['status'=>'error','message'=>'You cannot manage emergency credits.'];
        else $response=$service->applyCreditToInvoice((int)($_POST['student_credit_id'] ?? 0),(int)($_POST['invoice_id'] ?? 0),(float)($_POST['amount'] ?? 0),$institution,$userEmail);
    } elseif ($action === 'reassign_credit') {
        if (!checkPermission('emergency_receipt_reconcile')) $response=['status'=>'error','message'=>'You cannot manage emergency credits.'];
        else $response=$service->reassignCredit((int)($_POST['student_credit_id'] ?? 0),(string)($_POST['roll_no'] ?? ''),$userEmail);
    } elseif ($action === 'correct_collection_sources') {
        if (!checkPermission('emergency_receipt_reconcile')) $response=['status'=>'error','message'=>'You cannot correct emergency collection sources.'];
        else {
            $response=$collectionReconciliationService->recordForCredit((int)($_POST['student_credit_id'] ?? 0),[
                ['source_kind'=>'emergency_voucher','reference_no'=>(string)($_POST['source_1_reference'] ?? ''),'amount'=>(float)($_POST['source_1_amount'] ?? 0),'received_date'=>(string)($_POST['source_1_date'] ?? '')],
                ['source_kind'=>'local_voucher','reference_no'=>(string)($_POST['source_2_reference'] ?? ''),'amount'=>(float)($_POST['source_2_amount'] ?? 0),'received_date'=>(string)($_POST['source_2_date'] ?? '')],
            ],(string)($_POST['reason'] ?? ''));
        }
    } elseif ($action === 'refund_credit') {
        if (!checkPermission('issue_refund') && !checkPermission('finance') && !in_array($_SESSION['role'] ?? '', ['accountant','super_admin'], true)) {
            $response=['status'=>'error','message'=>'Refund permission is required.'];
        } else {
            $refund=$refundService->issueRefund((int)($_POST['admission_id'] ?? 0),[
                'amount'=>(float)($_POST['amount'] ?? 0),
                'student_credit_id'=>(int)($_POST['student_credit_id'] ?? 0),
                'refund_date'=>(string)($_POST['refund_date'] ?? ''),
                'refund_method'=>(string)($_POST['refund_method'] ?? 'cash'),
                'reference_no'=>trim((string)($_POST['reference_no'] ?? '')) ?: null,
                'reason'=>(string)($_POST['reason'] ?? 'Return unapplied emergency advance'),
            ],(int)($_SESSION['user_id'] ?? 0));
            $response=['status'=>!empty($refund['success'])?'success':'error','message'=>$refund['message'] ?? 'Unable to refund the credit.'] + $refund;
        }
    } else $response=['status'=>'error','message'=>'Invalid action.'];
    $response['new_csrf']=$_SESSION['csrf_token']; echo json_encode($response); exit;
}

$canIssue=checkPermission('emergency_receipt_issue');
$canReconcile=checkPermission('emergency_receipt_reconcile');
$canResolveCredit=$canReconcile;
$canRefund=checkPermission('issue_refund') || checkPermission('finance') || in_array($_SESSION['role'] ?? '', ['accountant','super_admin'], true);
$pageLimit=(int)($_GET['limit'] ?? 25);
if (!in_array($pageLimit,[10,25,50,100],true)) $pageLimit=25;
$data=$service->dashboard((int)($_GET['recent_page'] ?? 1),(int)($_GET['batch_page'] ?? 1),$pageLimit);
require __DIR__.'/views/fees/emergency_receipts_layout.php';
