<?php
/**
 * ScholarAIMS - Uniform Purchasing Form Print Controller
 */

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/StudentService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institutionId = (int)$institution['id'];

$role = strtolower((string)($_SESSION['role'] ?? ''));
$canPrintAdmissionForm = checkPermission('admission_lifecycle') || in_array($role, ['admin', 'super_admin'], true);
if (!$canPrintAdmissionForm) {
    http_response_code(403);
    die('Access Denied: Admission permission required.');
}

$studentId = (int)($_GET['student_id'] ?? 0);
if ($studentId <= 0) {
    http_response_code(400);
    die('Invalid student.');
}

$activeSessionId = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$student = (new StudentService($conn, $institutionId, $activeSessionId))->getUniformFormData($studentId);

if (!$student) {
    http_response_code(404);
    die('Student not found.');
}

$allowedPrintStatuses = ['pending_confirmation', 'active'];
if (!in_array((string)($student['student_status'] ?? ''), $allowedPrintStatuses, true) || empty($student['voucher_no'])) {
    http_response_code(403);
    die('Uniform form is available only after fee payment has been collected.');
}

$e = static fn($value): string => htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
$appRootUrl = getAppBaseUrl();
$logoPath = !empty($institution['logo_path']) ? $appRootUrl . ltrim((string)$institution['logo_path'], '/') : '';
$instName = $institution['institution_name'] ?? $institution['name'] ?? 'Jinnah Polytechnic Institute';
$contact = $student['phone'] ?: ($student['parent_phone'] ?? '');
$classLine = trim((string)($student['admission_class'] ?? $student['class_name'] ?? ''));
if (!empty($student['admission_section'])) {
    $classLine .= ' (' . $student['admission_section'] . ')';
}
$orderDate = !empty($student['order_date']) ? date('d M Y', strtotime((string)$student['order_date'])) : date('d M Y');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Uniform Purchasing Form - <?= $e($student['name']) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #111827; background: #f3f4f6; }
        .toolbar { padding: 12px 18px; background: #111827; color: #fff; display: flex; gap: 10px; justify-content: flex-end; }
        .toolbar button { border: 0; border-radius: 999px; padding: 8px 16px; font-weight: 700; cursor: pointer; }
        .sheet { width: 210mm; min-height: 297mm; margin: 14px auto; padding: 10mm 18mm 14mm; background: #fff; box-shadow: 0 10px 30px rgba(15,23,42,.16); }
        .header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 9px; margin-bottom: 22px; }
        .logo { width: 260px; height: 120px; object-fit: contain; margin-bottom: 10px; }
        h1 { margin: 0; font-size: 23px; letter-spacing: 0; text-transform: uppercase; }
        h2 { margin: 7px 0 0; font-size: 19px; text-decoration: underline; text-transform: uppercase; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 34px; margin-top: 18px; }
        .field { display: grid; grid-template-columns: 34mm 1fr; align-items: end; font-size: 15px; min-height: 30px; }
        .line { border-bottom: 1px solid #111827; min-height: 24px; padding: 0 5px 3px; }
        .sizes { width: 82%; margin: 32px auto 20px; border-collapse: collapse; font-size: 15px; text-align: center; }
        .sizes th, .sizes td { border: 1px solid #111827; padding: 11px 10px; height: 44px; }
        .sizes th:first-child, .sizes td:first-child { text-align: left; font-weight: 700; width: 125px; }
        .note { margin-top: 24px; display: grid; grid-template-columns: 68mm 1fr; align-items: end; font-size: 15px; }
        .box-line { border: 1px solid #111827; min-height: 38px; }
        .deposit { margin-top: 32px; font-size: 15px; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 80px; margin-top: 76px; font-size: 15px; }
        .sig { border-top: 1px solid #111827; padding-top: 8px; text-align: center; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; box-shadow: none; width: auto; min-height: auto; }
            @page { size: A4 portrait; margin: 10mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print</button>
        <button type="button" onclick="window.close()">Close</button>
    </div>

    <main class="sheet">
        <header class="header">
            <?php if ($logoPath !== ''): ?>
                <img class="logo" src="<?= $e($logoPath) ?>" alt="">
            <?php endif; ?>
            <h1><?= $e($instName) ?></h1>
            <h2>Uniform Purchasing Form</h2>
        </header>

        <section class="grid">
            <div class="field"><span>Student Name</span><span class="line"><?= $e($student['name']) ?></span></div>
            <div class="field"><span>Father Name</span><span class="line"><?= $e($student['father_name']) ?></span></div>
            <div class="field"><span>Class</span><span class="line"><?= $e($classLine) ?></span></div>
            <div class="field"><span>Contact no.</span><span class="line"><?= $e($contact) ?></span></div>
            <div class="field"><span>Technology</span><span class="line"><?= $e($student['technology_name'] ?? 'General') ?></span></div>
            <div class="field"><span>Voucher no.</span><span class="line"><?= $e($student['voucher_no'] ?? $student['admission_form_no'] ?? '') ?></span></div>
            <div class="field"><span>Date of Order</span><span class="line"><?= $e($orderDate) ?></span></div>
            <div class="field"><span>Date of Delivery</span><span class="line">&nbsp;</span></div>
        </section>

        <table class="sizes">
            <tr>
                <th>Sizes</th>
                <th>Small</th>
                <th>Medium</th>
                <th>Large</th>
                <th>X-Large</th>
                <th>Price</th>
            </tr>
            <tr>
                <td>Collar</td>
                <td>14 1/2</td>
                <td>15 1/2</td>
                <td>16 1/2</td>
                <td>17</td>
                <td>1500</td>
            </tr>
        </table>

        <div class="note">
            <span>Note: Which size is suitable for you?</span>
            <span class="box-line"></span>
        </div>

        <p class="deposit">Attach a copy of deposit slip.</p>

        <section class="signatures">
            <div class="sig">Student's Signature</div>
            <div class="sig">In-charge Signature</div>
        </section>
    </main>
</body>
</html>
