<?php
/**
 * Import the reviewed FoxPro records 9334-9368 that are absent from the
 * 2026-2027 ScholarAIMS cohort.
 *
 * Usage:
 *   php tools/import_foxpro_2026_remaining_students.php --dry-run
 *   php tools/import_foxpro_2026_remaining_students.php --execute
 *   php tools/import_foxpro_2026_remaining_students.php --self-test
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/migrate_foxpro_to_mysql.php';
require_once __DIR__ . '/../includes/StudentCredentialService.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

const FOXPRO_REMAINING_INSTITUTION_ID = 1;
const FOXPRO_REMAINING_SESSION_ID = 3;
const FOXPRO_REMAINING_FIRST_RECORD = 9334;
const FOXPRO_REMAINING_LAST_RECORD = 9368;
const FOXPRO_REMAINING_SOURCE_SHA256 = 'bfb039593d9cf80c4e5cc896ddfb3dcfa9f7bc8c5b37d1e4e17172bf63a2ba5b';

function foxproRemainingTruthy(mixed $value): bool
{
    return in_array(strtoupper(trim((string)$value)), ['1', 'T', 'Y', '.T.', 'TRUE'], true);
}

function foxproRemainingDate(mixed $value): ?string
{
    return FoxProStudentMapper::normalizeDate($value === null ? null : (string)$value);
}

function foxproRemainingPhone(mixed $value): ?string
{
    $digits = preg_replace('/\D+/', '', trim((string)$value));
    if ($digits === '' || strlen($digits) < 7 || preg_match('/^0+$/', $digits)) {
        return null;
    }
    return strlen($digits) === 10 && str_starts_with($digits, '3') ? '0' . $digits : $digits;
}

function foxproRemainingInvoice(float $payable, float $paid): array
{
    $payable = round(max(0.0, $payable), 2);
    $paid = round(max(0.0, $paid), 2);
    if ($paid > $payable + 0.009) {
        throw new RuntimeException("Captured FoxPro payments {$paid} exceed payable amount {$payable}.");
    }
    return [
        'total' => $payable,
        'paid' => $paid,
        'balance' => round($payable - $paid, 2),
        'status' => $paid <= 0.009 ? 'unpaid' : ($paid + 0.009 >= $payable ? 'paid' : 'partial'),
    ];
}

function foxproRemainingBackup(): array
{
    $files = glob(dirname(__DIR__) . '/backups/scholaraims_*.sql') ?: [];
    $files = array_values(array_filter($files, static fn(string $file): bool =>
        (bool)preg_match('/^scholaraims_(canonical|prod_backup)_.*\.sql$/i', basename($file))
    ));
    usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
    if (!$files) {
        throw new RuntimeException('No canonical or production SQL backup is available.');
    }
    $file = $files[0];
    $ageHours = (time() - filemtime($file)) / 3600;
    $sizeMb = filesize($file) / 1024 / 1024;
    if ($ageHours > 24 || $sizeMb < 1) {
        throw new RuntimeException('The newest SQL backup is older than 24 hours or smaller than 1 MB.');
    }
    return ['file' => basename($file), 'age_hours' => round($ageHours, 2), 'size_mb' => round($sizeMb, 2)];
}

if (in_array('--self-test', $argv, true)) {
    assert(foxproRemainingInvoice(60000.0, 56000.0) === [
        'total' => 60000.0,
        'paid' => 56000.0,
        'balance' => 4000.0,
        'status' => 'partial',
    ]);
    assert(foxproRemainingInvoice(40000.0, 40000.0)['status'] === 'paid');
    echo "PASS: remaining-cohort invoice calculations preserve source liability and receipts.\n";
    exit(0);
}

$execute = in_array('--execute', $argv, true);
$dbfPath = 'C:\\Users\\hp\\Desktop\\jinnah\\addmition.dbf';
if (!is_file($dbfPath)) {
    throw new RuntimeException("FoxPro source not found: {$dbfPath}");
}
$sourceHash = strtolower((string)hash_file('sha256', $dbfPath));
if (!hash_equals(FOXPRO_REMAINING_SOURCE_SHA256, $sourceHash)) {
    throw new RuntimeException("FoxPro source hash changed. Expected " . FOXPRO_REMAINING_SOURCE_SHA256 . ", found {$sourceHash}. Re-audit before importing.");
}

$technologyMap = [
    'chemical' => 9,
    'software' => 2,
    'electronics' => 6,
    'electrical' => 3,
    'c i t' => 8,
    'mechanical' => 4,
    'civil' => 5,
    'r a c t' => 7,
    'artificial inte' => 1000,
    'artificial intelligence' => 1000,
];

$meta = FoxProDbfReader::parseHeader($dbfPath, ['sample_size' => 0]);
if (!$meta || (int)$meta['record_count'] < FOXPRO_REMAINING_LAST_RECORD) {
    throw new RuntimeException('FoxPro source does not contain the reviewed record range.');
}
$fieldOffsets = [];
$offset = 1;
foreach ($meta['fields'] as $field) {
    $fieldOffsets[strtoupper($field['name'])] = [
        'offset' => $offset,
        'length' => (int)$field['length'],
        'type' => (string)$field['type'],
        'decimals' => (int)($field['decimals'] ?? 0),
    ];
    $offset += (int)$field['length'];
}

$fp = fopen($dbfPath, 'rb');
if (!$fp) {
    throw new RuntimeException('Unable to open the FoxPro source.');
}
fseek($fp, (int)$meta['header_length'] + (FOXPRO_REMAINING_FIRST_RECORD - 1) * (int)$meta['record_length']);
$candidates = [];
$quarantined = [];

for ($recordNo = FOXPRO_REMAINING_FIRST_RECORD; $recordNo <= FOXPRO_REMAINING_LAST_RECORD; $recordNo++) {
    $rawRecord = fread($fp, (int)$meta['record_length']);
    if ($rawRecord === false || strlen($rawRecord) !== (int)$meta['record_length']) {
        fclose($fp);
        throw new RuntimeException("Truncated FoxPro record {$recordNo}.");
    }
    $warnings = [];
    $get = static function (string $name) use ($fieldOffsets, $rawRecord, $recordNo, &$warnings): mixed {
        $name = strtoupper($name);
        if (!isset($fieldOffsets[$name])) {
            return null;
        }
        $field = $fieldOffsets[$name];
        return FoxProDbfReader::parseFieldValue(
            substr($rawRecord, $field['offset'], $field['length']),
            $field['type'],
            $field['decimals'],
            'CP1252',
            'addmition',
            $name,
            $recordNo,
            $warnings
        );
    };

    $fullRoll = trim((string)$get('ROLL_NO'));
    $shortRoll = trim((string)$get('OLD_ROLL_N'));
    $name = trim((string)$get('NAME'));
    $fatherName = trim((string)$get('F_NAME'));
    $formNo = trim((string)$get('FORM_NO'));
    $admissionDate = foxproRemainingDate($get('DATE'));
    $rawTechnology = strtolower(trim((string)$get('TECH')));
    $technologyId = $technologyMap[$rawTechnology] ?? null;
    $profileComplete = $rawRecord[0] !== '*'
        && !foxproRemainingTruthy($get('DELETE'))
        && foxproRemainingTruthy($get('CHECK'))
        && $fullRoll !== '' && $shortRoll !== '' && $name !== '' && $fatherName !== ''
        && $formNo !== '' && $admissionDate !== null && $technologyId !== null;

    $payments = [];
    for ($slot = 1; $slot <= 14; $slot++) {
        $amount = round(max(0.0, (float)$get('AMOUNT' . $slot)), 2);
        $voucher = trim((string)$get('V_NO' . $slot));
        $paidFlag = foxproRemainingTruthy($get('AM' . $slot));
        $paymentDate = foxproRemainingDate($get('DA' . $slot)) ?: foxproRemainingDate($get('DATE' . $slot));
        if ($amount <= 0.0 && $voucher === '' && !$paidFlag && $paymentDate === null) {
            continue;
        }
        if ($amount <= 0.0 || $voucher === '' || $paymentDate === null) {
            $warnings[] = "Installment {$slot} has incomplete payment evidence.";
            continue;
        }
        $payments[] = [
            'slot' => $slot,
            'amount' => $amount,
            'voucher' => $voucher,
            'date' => $paymentDate,
            'cashier' => trim((string)$get('NAM' . $slot)),
        ];
    }
    $paidTotal = round(array_sum(array_column($payments, 'amount')), 2);
    $sourceAnnualTarget = round(max(0.0, (float)$get('AMOUNTA1')), 2);
    $rawConcession = trim((string)$get('CONCESSION'));
    $concessionType = match (strtolower($rawConcession)) {
        'half' => 'Half',
        'full' => 'Full',
        'quarter' => 'Quarter',
        default => 'None',
    };

    if (!$profileComplete) {
        $quarantined[] = [
            'record' => $recordNo,
            'roll' => $shortRoll ?: $fullRoll,
            'name' => $name,
            'reason' => 'Incomplete or unchecked source identity; no fee liability will be guessed.',
        ];
        continue;
    }

    $feeInference = null;
    if ($sourceAnnualTarget <= 0.0) {
        if ($paidTotal > 0.0 && $technologyId !== 1000 && $concessionType === 'None') {
            $sourceAnnualTarget = 60000.0;
            $feeInference = 'Regular Rs.60,000 package inferred from a complete checked profile and captured FoxPro receipt.';
        } else {
            $quarantined[] = [
                'record' => $recordNo,
                'roll' => $shortRoll,
                'name' => $name,
                'reason' => 'No supported first-year fee target.',
            ];
            continue;
        }
    }

    $usesAiPackage = $technologyId === 1000 && in_array($sourceAnnualTarget, [44000.0, 68000.0], true);
    $tuitionPlanId = $usesAiPackage ? 2213 : 2;
    $grossPackage = $usesAiPackage ? 68000.0 : 60000.0;
    if ($sourceAnnualTarget < 20000.0 || $sourceAnnualTarget > $grossPackage) {
        $quarantined[] = [
            'record' => $recordNo,
            'roll' => $shortRoll,
            'name' => $name,
            'reason' => "Unsupported first-year target {$sourceAnnualTarget} for gross package {$grossPackage}.",
        ];
        continue;
    }

    $discount = round($grossPackage - $sourceAnnualTarget, 2);
    if ($discount > 0.0 && $concessionType === 'None') {
        $concessionType = 'Custom/Legacy';
    }
    $invoice = foxproRemainingInvoice($sourceAnnualTarget, $paidTotal);
    $phone = foxproRemainingPhone($get('CONTACT'))
        ?: foxproRemainingPhone($get('CONTACT_1'))
        ?: foxproRemainingPhone($get('PHONE'));
    $parentPhone = foxproRemainingPhone($get('CONTACT_2')) ?: $phone;
    $lastPaymentDate = $payments ? max(array_column($payments, 'date')) : $admissionDate;

    $candidates[] = [
        'record' => $recordNo,
        'roll_no' => $shortRoll,
        'old_roll_no' => $fullRoll,
        'form_no' => $formNo,
        'name' => $name,
        'father_name' => $fatherName,
        'father_cnic' => trim((string)$get('F_CNIC')) ?: null,
        'cnic' => trim((string)$get('CNIC')) ?: null,
        'phone' => $phone,
        'parent_phone' => $parentPhone,
        'address' => trim((string)$get('ADDRESS')) ?: null,
        'dob' => foxproRemainingDate($get('BIRTH_DATE')),
        'religion' => trim((string)$get('RELIGION')) ?: 'Islam',
        'technology_id' => $technologyId,
        'technology_name' => trim((string)$get('TECH')),
        'admission_date' => $admissionDate,
        'concession_type' => $concessionType,
        'gross_package' => $grossPackage,
        'net_package' => $sourceAnnualTarget,
        'discount' => $discount,
        'discount_reason' => $discount > 0.0 ? "{$concessionType} FoxPro concession" : null,
        'tuition_plan_id' => $tuitionPlanId,
        'invoice' => $invoice,
        'payments' => $payments,
        'last_payment_date' => $lastPaymentDate,
        'fee_inference' => $feeInference,
        'source_warnings' => $warnings,
        'remarks' => trim((string)$get('REM')),
    ];
}
fclose($fp);

if (count($candidates) !== 34 || count($quarantined) !== 1 || (int)$quarantined[0]['record'] !== 9354) {
    throw new RuntimeException('Reviewed cohort shape changed; expected 34 importable and FoxPro record 9354 quarantined.');
}

$existingCheck = $conn->prepare("
    SELECT s.id, s.roll_no, s.old_roll_no
    FROM students s
    LEFT JOIN student_admissions sa
      ON sa.student_id = s.id AND sa.institution_id = s.institution_id
    WHERE s.institution_id = ?
      AND (s.roll_no = ? OR s.old_roll_no = ? OR sa.legacy_import_key = ?)
    GROUP BY s.id, s.roll_no, s.old_roll_no
");
$institutionId = FOXPRO_REMAINING_INSTITUTION_ID;
$sessionId = FOXPRO_REMAINING_SESSION_ID;
$missing = [];
$existing = [];
foreach ($candidates as $candidate) {
    $legacyKey = "ADM_{$candidate['record']}_{$candidate['old_roll_no']}";
    $existingCheck->bind_param('isss', $institutionId, $candidate['roll_no'], $candidate['old_roll_no'], $legacyKey);
    $existingCheck->execute();
    $matches = $existingCheck->get_result()->fetch_all(MYSQLI_ASSOC);
    if (count($matches) > 1) {
        throw new RuntimeException("Multiple ScholarAIMS identities match {$candidate['roll_no']}.");
    }
    if ($matches) {
        $existing[] = $candidate + ['student_id' => (int)$matches[0]['id']];
    } else {
        $missing[] = $candidate;
    }
}
$existingCheck->close();

echo "FoxPro 2026-2027 remaining-student import\n";
echo "Mode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Source SHA-256: {$sourceHash}\n";
echo "Reviewed records: 35; importable: 34; already present: " . count($existing) . "; pending: " . count($missing) . "; quarantined: 1\n\n";
printf("%-5s %-12s %-25s %-12s %-13s %10s %10s %10s\n", 'REC', 'ROLL', 'STUDENT', 'TECH', 'CONCESSION', 'INVOICE', 'PAID', 'BALANCE');
foreach ($candidates as $candidate) {
    printf(
        "%-5d %-12s %-25s %-12s %-13s %10.2f %10.2f %10.2f%s\n",
        $candidate['record'],
        $candidate['roll_no'],
        substr($candidate['name'], 0, 25),
        substr($candidate['technology_name'], 0, 12),
        $candidate['concession_type'],
        $candidate['invoice']['total'],
        $candidate['invoice']['paid'],
        $candidate['invoice']['balance'],
        $candidate['fee_inference'] ? ' *' : ''
    );
}
foreach ($quarantined as $row) {
    echo "\n[QUARANTINED] Record {$row['record']} {$row['roll']} {$row['name']}: {$row['reason']}\n";
}
echo "* Fee target inferred from the established regular package and an exact captured source receipt.\n";

if (!$execute) {
    echo "\nDry-run complete; no database changes were made.\n";
    exit(0);
}

if (!$missing) {
    echo "\nNothing to import; all 34 reviewed students are already present.\n";
    exit(0);
}
$backup = foxproRemainingBackup();
echo "\nBackup guard: {$backup['file']} ({$backup['size_mb']} MB, {$backup['age_hours']} hours old)\n";

$planItemIds = [];
$planItemStmt = $conn->prepare("SELECT id, plan_id, label FROM fee_plan_items WHERE plan_id IN (1, 2, 2213) ORDER BY sort_order, id");
$planItemStmt->execute();
$planItemResult = $planItemStmt->get_result();
while ($row = $planItemResult->fetch_assoc()) {
    if ((int)$row['plan_id'] === 1 && $row['label'] === 'Admission Fee') $planItemIds[1] = (int)$row['id'];
    if (in_array((int)$row['plan_id'], [2, 2213], true) && $row['label'] === 'General Tuition Fee') $planItemIds[(int)$row['plan_id']] = (int)$row['id'];
}
$planItemStmt->close();
foreach ([1, 2, 2213] as $planId) {
    if (empty($planItemIds[$planId])) throw new RuntimeException("Required fee-plan item missing for plan {$planId}.");
}

$studentInsert = $conn->prepare("
    INSERT INTO students (
        institution_id, session_id, technology_id, roll_no, old_roll_no, admission_form_no,
        name, father_name, father_cnic, cnic, phone, parent_phone, address, dob, religion,
        class_name, academic_class_id, department_id, section, admission_type, shift, status,
        student_image, enrollment_date, fee_plan_id, username, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
        '1st Year', 2, 2, 'A', 'regular', 'Morning', 'active', 'placeholder.png', ?, ?, ?, NOW(), NOW())
");
$admissionInsert = $conn->prepare("
    INSERT INTO student_admissions (
        institution_id, student_id, roll_number, admission_form_no, academic_session_id,
        department_id, technology_id, academic_class_id, class_name, section, admission_type,
        shift, status, admission_date, concession_type, legacy_source, legacy_record_no,
        legacy_import_key, remarks, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, 2, ?, 2, '1st Year', 'A', 'regular', 'Morning', 'active', ?, ?,
        'addmition.dbf', ?, ?, ?, NOW(), NOW())
");
$formInsert = $conn->prepare("
    INSERT INTO admission_form_vouchers (
        institution_id, session_id, technology_id, student_id, voucher_no, token, candidate_name,
        father_name, phone, amount, paid_amount, payment_method, status, workflow_status,
        issue_date, due_date, paid_at, notes, created_by, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1000.00, 1000.00, 'cash', 'paid', 'converted', ?, ?, ?, ?, 'FoxPro Migration', NOW(), NOW())
");
$assignmentInsert = $conn->prepare("
    INSERT INTO student_fee_plan_assignments (
        institution_id, session_id, student_id, fee_plan_id, billing_mode, installment_count,
        academic_year_no, start_date, first_due_date, status, active_unique_key, created_at, updated_at
    ) VALUES (?, ?, ?, ?, 'one_time', NULL, 1, '2026-07-01', '2026-07-01', 'active', ?, NOW(), NOW())
");
$invoiceInsert = $conn->prepare("
    INSERT INTO fee_invoices (
        institution_id, session_id, student_id, fee_plan_id, installment_no, installment_count,
        academic_year_no, title, due_date, total_amount, discount_amount, discount_reason,
        paid_amount, status, consumer_number, token, created_at, updated_at
    ) VALUES (?, ?, ?, ?, NULL, NULL, 1, '1st Year - Fee Package', ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
");
$itemInsert = $conn->prepare("
    INSERT INTO fee_invoice_items (
        institution_id, invoice_id, fee_plan_item_id, fee_assignment_id, fee_head_code,
        fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order,
        created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, 'tuition_academic', ?, 0.00, ?, ?, NOW(), NOW())
");
$paymentInsert = $conn->prepare("
    INSERT INTO fee_payments (
        institution_id, session_id, invoice_id, student_id, amount, payment_method,
        transaction_ref, payment_date, status, notes, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, 'cash', ?, ?, 'captured', ?, NOW(), NOW())
");
$userInsert = $conn->prepare("
    INSERT INTO users (
        institution_id, name, email, username, password, role, department_id, technology_id,
        phone, cnic, dob, address, default_session_id, is_verified, force_password_change,
        last_password_change, created_at, updated_at
    ) VALUES (?, ?, NULL, ?, ?, 'student', 2, ?, ?, ?, ?, ?, ?, 1, ?, NOW(), NOW(), NOW())
");
foreach ([$studentInsert, $admissionInsert, $formInsert, $assignmentInsert, $invoiceInsert, $itemInsert, $paymentInsert, $userInsert] as $statement) {
    if (!$statement) throw new RuntimeException('Unable to prepare one or more import statements: ' . $conn->error);
}

$credentialService = new StudentCredentialService($conn, FOXPRO_REMAINING_INSTITUTION_ID);
$credentialSettings = $credentialService->getSettings();
$forceChange = !empty($credentialSettings['force_password_change']) ? 1 : 0;
$inserted = [];

$conn->begin_transaction();
try {
    foreach ($missing as $candidate) {
        $context = [
            'roll_no' => $candidate['roll_no'],
            'name' => $candidate['name'],
            'technology_id' => $candidate['technology_id'],
            'session_id' => FOXPRO_REMAINING_SESSION_ID,
            'dob' => $candidate['dob'],
        ];
        $username = $credentialService->generateUsername($candidate['roll_no'], $candidate['name'], $credentialSettings, $context);
        $temporaryPassword = $credentialService->generateDefaultPassword($context, $credentialSettings);
        $passwordHash = password_hash($temporaryPassword, PASSWORD_DEFAULT, ['cost' => 10]);

        $studentInsert->bind_param(
            'iiisssssssssssssis',
            $institutionId,
            $sessionId,
            $candidate['technology_id'], $candidate['roll_no'], $candidate['old_roll_no'], $candidate['form_no'],
            $candidate['name'], $candidate['father_name'], $candidate['father_cnic'], $candidate['cnic'],
            $candidate['phone'], $candidate['parent_phone'], $candidate['address'], $candidate['dob'],
            $candidate['religion'], $candidate['admission_date'], $candidate['tuition_plan_id'], $username
        );
        if (!$studentInsert->execute()) throw new RuntimeException("Student insert failed for {$candidate['roll_no']}: {$studentInsert->error}");
        $studentId = (int)$conn->insert_id;

        $legacyKey = "ADM_{$candidate['record']}_{$candidate['old_roll_no']}";
        $remarks = trim($candidate['remarks']);
        if ($remarks === '') $remarks = "Imported from FoxPro record {$candidate['record']}.";
        if ($candidate['fee_inference']) $remarks .= ' ' . $candidate['fee_inference'];
        $admissionInsert->bind_param(
            'iissiississ',
            $institutionId, $studentId, $candidate['roll_no'], $candidate['form_no'], $sessionId,
            $candidate['technology_id'], $candidate['admission_date'], $candidate['concession_type'],
            $candidate['record'], $legacyKey, $remarks
        );
        if (!$admissionInsert->execute()) throw new RuntimeException("Admission insert failed for {$candidate['roll_no']}: {$admissionInsert->error}");

        $formToken = bin2hex(random_bytes(32));
        $paidAt = $candidate['admission_date'] . ' 10:00:00';
        $formNotes = "Admission form purchase from FoxPro form {$candidate['form_no']} record {$candidate['record']}";
        $formInsert->bind_param(
            'iiiisssssssss',
            $institutionId, $sessionId, $candidate['technology_id'], $studentId,
            $candidate['form_no'], $formToken, $candidate['name'], $candidate['father_name'], $candidate['phone'],
            $candidate['admission_date'], $candidate['admission_date'], $paidAt, $formNotes
        );
        if (!$formInsert->execute()) throw new RuntimeException("Form voucher insert failed for {$candidate['roll_no']}: {$formInsert->error}");

        $admissionKey = "{$institutionId}_{$studentId}_1";
        $admissionPlanId = 1;
        $assignmentInsert->bind_param('iiiis', $institutionId, $sessionId, $studentId, $admissionPlanId, $admissionKey);
        if (!$assignmentInsert->execute()) throw new RuntimeException("Admission plan assignment failed for {$candidate['roll_no']}: {$assignmentInsert->error}");
        $admissionAssignmentId = (int)$conn->insert_id;

        $tuitionKey = "{$institutionId}_{$studentId}_{$candidate['tuition_plan_id']}";
        $assignmentInsert->bind_param('iiiis', $institutionId, $sessionId, $studentId, $candidate['tuition_plan_id'], $tuitionKey);
        if (!$assignmentInsert->execute()) throw new RuntimeException("Tuition plan assignment failed for {$candidate['roll_no']}: {$assignmentInsert->error}");
        $tuitionAssignmentId = (int)$conn->insert_id;

        $invoice = $candidate['invoice'];
        $dueDate = $invoice['status'] === 'paid' ? $candidate['last_payment_date'] : '2026-11-15';
        $invoiceToken = bin2hex(random_bytes(32));
        $invoiceInsert->bind_param(
            'iiiisddsdsss',
            $institutionId, $sessionId, $studentId, $candidate['tuition_plan_id'], $dueDate,
            $invoice['total'], $candidate['discount'], $candidate['discount_reason'], $invoice['paid'],
            $invoice['status'], $candidate['roll_no'], $invoiceToken
        );
        if (!$invoiceInsert->execute()) throw new RuntimeException("Invoice insert failed for {$candidate['roll_no']}: {$invoiceInsert->error}");
        $invoiceId = (int)$conn->insert_id;

        $admissionAmount = min(20000.0, $invoice['total']);
        $admissionPaid = min($invoice['paid'], $admissionAmount);
        $admissionCode = 'ADMISSION-LEGACY';
        $admissionTitle = 'Admission & Non-recurring Charges';
        $admissionSort = 1;
        $itemInsert->bind_param(
            'iiiissddi',
            $institutionId, $invoiceId, $planItemIds[1], $admissionAssignmentId,
            $admissionCode, $admissionTitle, $admissionAmount, $admissionPaid, $admissionSort
        );
        if (!$itemInsert->execute()) throw new RuntimeException("Admission invoice item failed for {$candidate['roll_no']}: {$itemInsert->error}");

        $tuitionAmount = round($invoice['total'] - $admissionAmount, 2);
        $tuitionPaid = round($invoice['paid'] - $admissionPaid, 2);
        $tuitionPlanId = (int)$candidate['tuition_plan_id'];
        $tuitionCode = 'TUITION-LEGACY';
        $tuitionTitle = 'Tuition & Recurring Charges';
        $tuitionSort = 2;
        $itemInsert->bind_param(
            'iiiissddi',
            $institutionId, $invoiceId, $planItemIds[$tuitionPlanId], $tuitionAssignmentId,
            $tuitionCode, $tuitionTitle, $tuitionAmount, $tuitionPaid, $tuitionSort
        );
        if (!$itemInsert->execute()) throw new RuntimeException("Tuition invoice item failed for {$candidate['roll_no']}: {$itemInsert->error}");

        foreach ($candidate['payments'] as $payment) {
            $transactionRef = "ADM-P-{$candidate['record']}-INS{$payment['slot']}-{$payment['voucher']}";
            $paymentNotes = "addmition.dbf record {$candidate['record']} installment {$payment['slot']} voucher {$payment['voucher']}";
            if ($payment['cashier'] !== '') $paymentNotes .= " cashier {$payment['cashier']}";
            $paymentInsert->bind_param(
                'iiiidsss',
                $institutionId, $sessionId, $invoiceId, $studentId, $payment['amount'],
                $transactionRef, $payment['date'], $paymentNotes
            );
            if (!$paymentInsert->execute()) throw new RuntimeException("Payment insert failed for {$candidate['roll_no']}: {$paymentInsert->error}");
        }

        $userInsert->bind_param(
            'isssissssii',
            $institutionId, $candidate['name'], $username, $passwordHash, $candidate['technology_id'],
            $candidate['phone'], $candidate['cnic'], $candidate['dob'], $candidate['address'], $sessionId, $forceChange
        );
        if (!$userInsert->execute()) throw new RuntimeException("Portal account insert failed for {$candidate['roll_no']}: {$userInsert->error}");

        $reconcile = $conn->prepare("
            SELECT fi.total_amount, fi.discount_amount, fi.paid_amount, fi.status,
                   (SELECT COUNT(*) FROM fee_invoice_items fii WHERE fii.institution_id = fi.institution_id AND fii.invoice_id = fi.id) item_count,
                   (SELECT COALESCE(SUM(fii.amount),0) FROM fee_invoice_items fii WHERE fii.institution_id = fi.institution_id AND fii.invoice_id = fi.id) item_total,
                   (SELECT COALESCE(SUM(fii.paid_amount),0) FROM fee_invoice_items fii WHERE fii.institution_id = fi.institution_id AND fii.invoice_id = fi.id) item_paid,
                   (SELECT COALESCE(SUM(fp.amount),0) FROM fee_payments fp WHERE fp.institution_id = fi.institution_id AND fp.invoice_id = fi.id AND fp.status = 'captured') payment_total,
                   (SELECT COUNT(*) FROM student_fee_plan_assignments a WHERE a.institution_id = fi.institution_id AND a.student_id = fi.student_id AND a.session_id = fi.session_id AND a.status = 'active') assignment_count
            FROM fee_invoices fi WHERE fi.institution_id = ? AND fi.id = ?
        ");
        $reconcile->bind_param('ii', $institutionId, $invoiceId);
        $reconcile->execute();
        $check = $reconcile->get_result()->fetch_assoc();
        $reconcile->close();
        if (!$check
            || abs((float)$check['total_amount'] - $invoice['total']) > 0.009
            || abs((float)$check['discount_amount'] - $candidate['discount']) > 0.009
            || abs((float)$check['paid_amount'] - $invoice['paid']) > 0.009
            || abs((float)$check['item_total'] - $invoice['total']) > 0.009
            || abs((float)$check['item_paid'] - $invoice['paid']) > 0.009
            || abs((float)$check['payment_total'] - $invoice['paid']) > 0.009
            || (int)$check['item_count'] !== 2
            || (int)$check['assignment_count'] !== 2
            || $check['status'] !== $invoice['status']) {
            throw new RuntimeException("Financial reconciliation failed for {$candidate['roll_no']}.");
        }

        $inserted[] = ['record' => $candidate['record'], 'student_id' => $studentId, 'roll_no' => $candidate['roll_no'], 'invoice_id' => $invoiceId, 'username' => $username];
        echo "[OK] {$candidate['record']} {$candidate['roll_no']} {$candidate['name']} — invoice {$invoice['total']}, paid {$invoice['paid']}, balance {$invoice['balance']}\n";
    }

    logAdminAction($conn, FOXPRO_REMAINING_INSTITUTION_ID, 'system-cli', 'FOXPRO_2026_REMAINING_STUDENTS_IMPORT', json_encode([
        'source_sha256' => $sourceHash,
        'source_records' => [FOXPRO_REMAINING_FIRST_RECORD, FOXPRO_REMAINING_LAST_RECORD],
        'inserted' => $inserted,
        'quarantined' => $quarantined,
        'backup' => $backup['file'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $conn->commit();
} catch (Throwable $exception) {
    $conn->rollback();
    throw $exception;
}

echo "\nCommitted " . count($inserted) . " students with reconciled invoices, items, payments, concessions, assignments, admissions, form vouchers, and portal accounts.\n";
echo "FoxPro record 9354 remains quarantined because its identity and financial record are incomplete.\n";
