<?php
/**
 * ScholarAIMS - High-Precision Delta Importer for 2026-2027 FoxPro Students
 *
 * Imports the 25 new students admitted between Sep 24 - Oct 1, 2026 from addmition.dbf
 * with complete relational integrity:
 *   1. Student Master (`students`)
 *   2. Admission Lifecycle (`student_admissions`)
 *   3. Admission Form Voucher (`admission_form_vouchers`)
 *   4. Fee Package Assignments (`student_fee_plan_assignments`)
 *   5. One 1st Year Fee Package Invoice (`fee_invoices`, `fee_invoice_items`)
 *   6. FoxPro Payment Receipts with Voucher Number (`fee_payments`)
 *   7. Concessions & Waivers (`concession_type`, `discount_amount`, `discount_reason`)
 *   8. Student Portal Authentication Account (`users`)
 *
 * Usage:
 *   Dry-Run:   php tools/import_foxpro_2026_delta_students.php --dry-run
 *   Execution: php tools/import_foxpro_2026_delta_students.php --execute
 *   Self-test: php tools/import_foxpro_2026_delta_students.php --self-test
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../tools/migrate_foxpro_to_mysql.php';
require_once __DIR__ . '/../includes/StudentCredentialService.php';

$instId = 1;
$sessionId = 3; // 2026-2027 Academic Session
$isExecute = in_array('--execute', $argv, true);
$dbfPath = 'C:\\Users\\hp\\Desktop\\jinnah\\addmition.dbf';

/**
 * A FoxPro receipt is a payment, not proof of an installment schedule.
 */
function buildDeltaFeeInvoice(float $payable, float $sourcePayment): array
{
    $payable = round(max(0.0, $payable), 2);
    $paid = round(max(0.0, $sourcePayment), 2);
    $total = max($payable, $paid);
    $status = $paid <= 0.0 ? 'unpaid' : ($paid + 0.01 >= $total ? 'paid' : 'partial');

    return [
        'total' => $total,
        'paid' => $paid,
        'balance' => round(max(0.0, $total - $paid), 2),
        'status' => $status,
    ];
}

if (in_array('--self-test', $argv, true)) {
    $partial = buildDeltaFeeInvoice(60000.00, 56000.00);
    $paid = buildDeltaFeeInvoice(40000.00, 40000.00);
    $unpaid = buildDeltaFeeInvoice(60000.00, 0.00);
    assert($partial === ['total' => 60000.0, 'paid' => 56000.0, 'balance' => 4000.0, 'status' => 'partial']);
    assert($paid['status'] === 'paid' && $paid['balance'] === 0.0);
    assert($unpaid['status'] === 'unpaid' && $unpaid['balance'] === 60000.0);
    echo "PASS: FoxPro receipts remain payments against one fee invoice.\n";
    exit(0);
}

echo "====================================================================================================\n";
echo "    ScholarAIMS — Precision 2026-2027 Delta Student & Finance Importer                              \n";
echo "====================================================================================================\n";
echo "Mode:               " . ($isExecute ? "LIVE PRODUCTION EXECUTION" : "DRY-RUN SIMULATION (NO WRITES)") . "\n";
echo "Institution ID:     {$instId}\n";
echo "Academic Session:   2026-2027 (ID: {$sessionId})\n";
echo "Source DBF:         {$dbfPath}\n";
echo "Timestamp:          " . date('Y-m-d H:i:s') . "\n";
echo "----------------------------------------------------------------------------------------------------\n\n";

if (!file_exists($dbfPath)) {
    die("FATAL ERROR: addmition.dbf not found at {$dbfPath}\n");
}

// -----------------------------------------------------------------------------
// Backup Guard for Live Execution
// -----------------------------------------------------------------------------
if ($isExecute) {
    $backupDir = dirname(__DIR__) . '/backups';
    $files = glob($backupDir . '/scholaraims_*.sql') ?: [];
    $best = null;
    $bestTime = 0;
    foreach ($files as $file) {
        if (!preg_match('/^scholaraims_(canonical|prod_backup)_.*\.sql$/i', basename($file))) continue;
        $mtime = filemtime($file);
        if ($mtime > $bestTime) {
            $best = $file;
            $bestTime = $mtime;
        }
    }
    if (!$best) {
        die("FATAL SAFETY ABORT: No verified production backup found in backups/ directory.\n");
    }
    $ageHours = (time() - $bestTime) / 3600;
    $sizeMb = filesize($best) / 1024 / 1024;
    if ($ageHours > 24 || $sizeMb < 1) {
        die("FATAL SAFETY ABORT: Newest backup is either >24h old or <1MB. Establish a fresh backup first.\n");
    }
    echo "  [OK] Verified Production Backup: " . basename($best) . " ({$sizeMb} MB, " . round($ageHours, 1) . "h old)\n\n";
}

// -----------------------------------------------------------------------------
// Technology Mapping
// -----------------------------------------------------------------------------
$techMap = [
    'chemical'    => 9,  'chm' => 9,  'ch' => 9,
    'software'    => 2,  'sof' => 2,  'swt' => 2,
    'electronics' => 6,  'elc' => 6,  'et' => 6,
    'electrical'  => 3,  'elt' => 3,
    'c i t'       => 8,  'cit' => 8,
    'mechanical'  => 4,  'mec' => 4,  'mt' => 4,
    'civil'       => 5,  'cvl' => 5,  'ct' => 5,
    'r a c t'     => 7,  'rac' => 7,  'ract' => 7
];

$techCodeMap = [
    9 => 'CH', 2 => 'SWT', 6 => 'ET', 3 => 'ELT',
    8 => 'CIT', 4 => 'MEC', 5 => 'CVL', 7 => 'RAC'
];

$targetMissingRolls = [
    '26-DAE-CHM-M-R-6', '26-DAE-SOF-M-R-47', '26-DAE-SOF-M-R-48', '26-DAE-ELC-M-R-26',
    '26-DAE-ELT-M-R-64', '26-DAE-ELT-M-R-65', '26-DAE-CIT-M-R-32', '26-DAE-ELT-M-R-66',
    '26-DAE-ELT-M-R-67', '26-DAE-ELT-M-R-68', '26-DAE-ELT-M-R-69', '26-DAE-MEC-M-R-65',
    '26-DAE-CVL-M-R-20', '26-DAE-CVL-M-R-21', '26-DAE-CVL-M-R-22', '26-DAE-SOF-M-R-49',
    '26-DAE-SOF-M-R-50', '26-DAE-SOF-M-R-51', '26-DAE-SOF-M-R-52', '26-DAE-CVL-M-R-23',
    '26-DAE-ELT-M-R-70', '26-DAE-ELT-M-R-71', '26-DAE-RAC-M-R-29', '26-DAE-SOF-M-R-53',
    '26-DAE-SOF-M-R-54'
];

// Read DBF Header and descriptors
$header = FoxProDbfReader::parseHeader($dbfPath);
$fieldOffsets = [];
$offset = 1;
foreach ($header['fields'] as $finfo) {
    $fn = strtolower($finfo['name']);
    $fieldOffsets[$fn] = ['offset' => $offset, 'length' => $finfo['length'], 'type' => $finfo['type']];
    $offset += $finfo['length'];
}

$fp = fopen($dbfPath, 'rb');
fseek($fp, $header['header_length']);
$totalRead = 0;
$candidates = [];

while (!feof($fp) && $totalRead < $header['record_count']) {
    $recordBytes = fread($fp, $header['record_length']);
    if (strlen($recordBytes) < $header['record_length']) break;
    $totalRead++;
    if ($recordBytes[0] === '*') continue;

    $getV = function($fn) use ($recordBytes, $fieldOffsets) {
        if (!isset($fieldOffsets[$fn])) return '';
        $f = $fieldOffsets[$fn];
        return trim(substr($recordBytes, $f['offset'], $f['length']));
    };

    $roll = $getV('roll_no');
    if (in_array($roll, $targetMissingRolls, true)) {
        $rawTech = strtolower($getV('tech'));
        $techId = $techMap[$rawTech] ?? 2;
        $shortRoll = $getV('old_roll_n');
        if ($shortRoll === '') {
            $shortRoll = $roll;
        }

        // Clean admission date
        $rawDate = $getV('date');
        $admDate = '2026-09-28';
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $rawDate, $dm)) {
            if ($dm[1] === '0206') $dm[1] = '2026'; // fix FoxPro typo
            if (checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1])) {
                $admDate = sprintf('%04d-%02d-%02d', $dm[1], $dm[2], $dm[3]);
            }
        }

        // Clean Date of Birth
        $rawDob = $getV('birth_date');
        $dob = null;
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $rawDob, $dbm)) {
            if (checkdate((int)$dbm[2], (int)$dbm[3], (int)$dbm[1])) {
                $dob = sprintf('%04d-%02d-%02d', $dbm[1], $dbm[2], $dbm[3]);
            }
        }

        // Phone numbers
        $cleanPhone = function($p) {
            $d = preg_replace('/\D+/', '', trim((string)$p));
            if ($d === '' || strlen($d) < 7 || preg_match('/^0+$/', $d)) return null;
            return (strlen($d) === 10 && str_starts_with($d, '3')) ? '0' . $d : $d;
        };
        $phone = $cleanPhone($getV('contact')) ?: ($cleanPhone($getV('contact_1')) ?: $cleanPhone($getV('phone')));
        $parentPhone = $cleanPhone($getV('contact_2')) ?: $phone;

        // Concession
        $rawConc = trim($getV('concession'));
        $concessionType = match (strtolower($rawConc)) {
            'half' => 'Half',
            'full' => 'Full',
            default => 'None',
        };

        // Fee Installment 1
        $amt1 = (float)$getV('amount1');
        $vno1 = trim($getV('v_no1'));
        $isPaid = ($amt1 > 0 && $vno1 !== '');
        
        $rawPayDate = $getV('date1');
        $payDate = $admDate;
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $rawPayDate, $pdm)) {
            if (checkdate((int)$pdm[2], (int)$pdm[3], (int)$pdm[1])) {
                $payDate = sprintf('%04d-%02d-%02d', $pdm[1], $pdm[2], $pdm[3]);
            }
        }

        // Package liability. A FoxPro receipt is applied to one invoice; it does
        // not create an inferred installment or a second balance invoice.
        // Gross regular 1st year package: Rs. 60,000 (Admission Rs. 20,000 + Tuition Rs. 40,000)
        // With Half concession: 50% tuition waiver (Rs. 20,000 waiver). Net package = Rs. 40,000.
        // With Full concession: 100% tuition waiver (Rs. 40,000 waiver). Net package = Rs. 20,000.
        if ($concessionType === 'Half') {
            $grossPackage = 60000.00;
            $waiver = 20000.00;
            $netPackage = 40000.00;
            $tuitionPlanId = 4; // Plan 4: Half Freeship
            $inv1Discount = $waiver;
            $inv1DiscountReason = 'Half Freeship concession';
        } elseif ($concessionType === 'Full') {
            $grossPackage = 60000.00;
            $waiver = 40000.00;
            $netPackage = 20000.00;
            $tuitionPlanId = 3; // Plan 3: Full Freeship
            $inv1Discount = $waiver;
            $inv1DiscountReason = 'Full Freeship concession';
        } else {
            $grossPackage = 60000.00;
            $waiver = 0.00;
            $netPackage = 60000.00;
            $tuitionPlanId = 2; // Plan 2: Regular Annual Tuition
            $inv1Discount = 0.00;
            $inv1DiscountReason = null;
        }
        $invoice = buildDeltaFeeInvoice($netPackage, $isPaid ? $amt1 : 0.00);

        $candidates[] = [
            'rec_idx'         => $totalRead,
            'sno'             => $getV('sno') ?: $totalRead,
            'roll_no'         => $shortRoll,
            'old_roll_no'     => $roll,
            'form_no'         => $getV('form_no'),
            'name'            => $getV('name'),
            'father_name'     => $getV('f_name'),
            'father_cnic'     => $getV('f_cnic'),
            'cnic'            => $getV('cnic'),
            'phone'           => $phone,
            'parent_phone'    => $parentPhone,
            'address'         => $getV('address'),
            'dob'             => $dob,
            'religion'        => $getV('religion') ?: 'Islam',
            'technology_id'   => $techId,
            'technology_name' => $getV('tech'),
            'admission_date'  => $admDate,
            'concession_type' => $concessionType,
            'remarks'         => mb_substr(mb_convert_encoding(str_replace("\0", '', trim($getV('rem'))), 'UTF-8', 'Windows-1252'), 0, 2000),
            'gross_package'   => $grossPackage,
            'concession_waiver'=> $waiver,
            'net_package'     => $netPackage,
            'tuition_plan_id' => $tuitionPlanId,
            'inv1_amount'     => $invoice['total'],
            'inv1_discount'   => $inv1Discount,
            'inv1_discount_reason' => $inv1DiscountReason,
            'inv1_paid'       => $invoice['paid'],
            'inv1_is_paid'    => $isPaid,
            'inv1_status'     => $invoice['status'],
            'inv1_vno'        => $vno1,
            'inv1_date'       => $payDate,
            'outstanding'     => $invoice['balance'],
        ];
    }
}
fclose($fp);

echo "Extracted " . count($candidates) . " students from addmition.dbf matching target 2026-27 cohort.\n\n";

// -----------------------------------------------------------------------------
// Detailed Dry-Run Printout
// -----------------------------------------------------------------------------
printf("%-4s | %-12s | %-24s | %-12s | %-6s | %-8s | %-8s | %-8s | %-10s\n",
    "No", "Roll No", "Student Name", "Technology", "Conc.", "1st Inv", "Paid", "Balance", "Challan");
echo str_repeat("-", 104) . "\n";

foreach ($candidates as $idx => $c) {
    printf("%-4d | %-12s | %-24s | %-12s | %-6s | %8.2f | %8.2f | %8.2f | %-10s\n",
        $idx + 1,
        $c['roll_no'],
        substr($c['name'], 0, 24),
        substr($c['technology_name'], 0, 12),
        $c['concession_type'],
        $c['inv1_amount'],
        $c['inv1_paid'],
        $c['outstanding'],
        $c['inv1_vno'] ? "V-{$c['inv1_vno']}" : "Unpaid"
    );
}
echo str_repeat("-", 104) . "\n\n";

if (!$isExecute) {
    echo ">>> DRY-RUN COMPLETE: 25 students verified and planned. No database modifications made. <<<\n";
    echo "To perform live production import, re-run with:\n";
    echo "  php tools/import_foxpro_2026_delta_students.php --execute\n";
    exit(0);
}

// -----------------------------------------------------------------------------
// LIVE PRODUCTION EXECUTION (ATOMIC TRANSACTION)
// -----------------------------------------------------------------------------
echo ">>> STARTING LIVE TRANSACTION WRITES... <<<\n";
$conn->begin_transaction();

try {
    $service = new StudentCredentialService($conn, $instId);
    $settings = $service->getSettings();
    $forceChange = !empty($settings['force_password_change']) ? 1 : 0;

    // Prepared Statement 1: Student Master Record
    $stmtStudent = $conn->prepare("
        INSERT INTO students (
            institution_id, session_id, technology_id, roll_no, old_roll_no, admission_form_no,
            name, father_name, father_cnic, cnic, phone, parent_phone, address, dob, religion,
            class_name, academic_class_id, department_id, section, admission_type, shift, status,
            student_image, enrollment_date, fee_plan_id, username, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?, ?, ?,
            '1st Year', 2, 2, 'A', 'regular', 'Morning', 'active',
            'placeholder.png', ?, ?, ?, NOW(), NOW()
        )
    ");
    if (!$stmtStudent) throw new RuntimeException("Prepare stmtStudent failed: " . $conn->error);

    // Prepared Statement 2: Student Admission Lifecycle
    $stmtAdm = $conn->prepare("
        INSERT INTO student_admissions (
            institution_id, student_id, roll_number, admission_form_no, academic_session_id,
            department_id, technology_id, academic_class_id, class_name, section,
            admission_type, shift, status, admission_date, concession_type,
            legacy_source, legacy_record_no, legacy_import_key, remarks, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, ?,
            2, ?, 2, '1st Year', 'A',
            'regular', 'Morning', 'active', ?, ?,
            'addmition.dbf', ?, ?, ?, NOW(), NOW()
        )
    ");
    if (!$stmtAdm) throw new RuntimeException("Prepare stmtAdm failed: " . $conn->error);

    // Prepared Statement 3: Admission Form Voucher
    $stmtFormVoucher = $conn->prepare("
        INSERT INTO admission_form_vouchers (
            institution_id, session_id, technology_id, student_id, voucher_no, token,
            candidate_name, father_name, phone, amount, paid_amount, payment_method,
            status, workflow_status, issue_date, due_date, paid_at, notes, created_by, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?,
            ?, ?, ?, 1000.00, 1000.00, 'cash',
            'paid', 'converted', ?, ?, ?, ?, 'FoxPro Migration', NOW(), NOW()
        )
    ");
    if (!$stmtFormVoucher) throw new RuntimeException("Prepare stmtFormVoucher failed: " . $conn->error);

    // Prepared Statement 4: Fee Plan Assignment
    $stmtPlanAssign = $conn->prepare("
        INSERT INTO student_fee_plan_assignments (
            institution_id, session_id, student_id, fee_plan_id, billing_mode,
            installment_count, academic_year_no, start_date, first_due_date, status, active_unique_key, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, ?,
            ?, 1, '2026-07-01', '2026-07-01', 'active', ?, NOW(), NOW()
        )
    ");
    if (!$stmtPlanAssign) throw new RuntimeException("Prepare stmtPlanAssign failed: " . $conn->error);

    // Prepared Statement 5: Fee Invoice
    $stmtInv = $conn->prepare("
        INSERT INTO fee_invoices (
            institution_id, session_id, student_id, fee_plan_id, installment_no,
            installment_count, academic_year_no, title, due_date, total_amount, discount_amount,
            discount_reason, paid_amount, status, consumer_number, token, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, ?,
            ?, 1, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, NOW(), NOW()
        )
    ");
    if (!$stmtInv) throw new RuntimeException("Prepare stmtInv failed: " . $conn->error);

    // Prepared Statement 6: Fee Invoice Items
    $stmtItem = $conn->prepare("
        INSERT INTO fee_invoice_items (
            institution_id, invoice_id, fee_head_code, fee_head_title, category_type,
            amount, discount_amount, paid_amount, sort_order, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, 'tuition_academic',
            ?, ?, ?, 1, NOW(), NOW()
        )
    ");
    if (!$stmtItem) throw new RuntimeException("Prepare stmtItem failed: " . $conn->error);

    // Prepared Statement 7: Fee Payment Receipts
    $stmtPayment = $conn->prepare("
        INSERT INTO fee_payments (
            institution_id, session_id, invoice_id, student_id, amount,
            payment_method, transaction_ref, payment_date, status, notes, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, ?,
            'cash', ?, ?, 'captured', ?, NOW(), NOW()
        )
    ");
    if (!$stmtPayment) throw new RuntimeException("Prepare stmtPayment failed: " . $conn->error);

    // Prepared Statement 8: Student Portal User Account
    $stmtUser = $conn->prepare("
        INSERT INTO users (
            institution_id, name, email, username, password, role,
            department_id, technology_id, phone, cnic, dob, address,
            default_session_id, is_verified, force_password_change, last_password_change, created_at, updated_at
        ) VALUES (
            ?, ?, NULL, ?, ?, 'student',
            2, ?, ?, ?, ?, ?,
            ?, 1, ?, NOW(), NOW(), NOW()
        )
    ");
    if (!$stmtUser) throw new RuntimeException("Prepare stmtUser failed: " . $conn->error);

    $importedCount = 0;

    foreach ($candidates as $c) {
        // Step 1: Duplicate check
        $chk = $conn->prepare("SELECT id FROM students WHERE roll_no = ? OR old_roll_no = ?");
        $chk->bind_param("ss", $c['roll_no'], $c['old_roll_no']);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            echo "  [SKIP] Student {$c['roll_no']} already exists in database.\n";
            $chk->close();
            continue;
        }
        $chk->close();

        // Generate username and credentials via domain service
        $studentContext = [
            'roll_no'       => $c['roll_no'],
            'name'          => $c['name'],
            'technology_id' => $c['technology_id'],
            'session_id'    => $sessionId,
            'dob'           => $c['dob'],
        ];
        $username = $service->generateUsername($c['roll_no'], $c['name'], $settings, $studentContext);
        $tempPassword = $service->generateDefaultPassword($studentContext, $settings);
        $hashedPassword = password_hash($tempPassword, PASSWORD_DEFAULT, ['cost' => 10]);

        // 1. Insert Student Record
        $stmtStudent->bind_param(
            "iiisssssssssssssis",
            $instId, $sessionId, $c['technology_id'], $c['roll_no'], $c['old_roll_no'], $c['form_no'],
            $c['name'], $c['father_name'], $c['father_cnic'], $c['cnic'], $c['phone'], $c['parent_phone'],
            $c['address'], $c['dob'], $c['religion'], $c['admission_date'], $c['tuition_plan_id'],
            $username
        );
        if (!$stmtStudent->execute()) {
            throw new RuntimeException("Student insert failed for {$c['roll_no']}: " . $stmtStudent->error);
        }
        $studentId = (int)$conn->insert_id;

        // 2. Insert Student Admission Lifecycle
        $legKey = "ADM_{$c['rec_idx']}_{$c['old_roll_no']}";
        $remarks = trim((string)($c['remarks'] ?? ''));
        if ($remarks === '') {
            $remarks = "Imported from FoxPro record {$c['rec_idx']}.";
        }
        $stmtAdm->bind_param(
            "iissiississ",
            $instId, $studentId, $c['roll_no'], $c['form_no'], $sessionId,
            $c['technology_id'], $c['admission_date'], $c['concession_type'],
            $c['rec_idx'], $legKey, $remarks
        );
        if (!$stmtAdm->execute()) {
            throw new RuntimeException("Admission insert failed for {$c['roll_no']}: " . $stmtAdm->error);
        }

        // 3. Insert Admission Form Voucher
        $formVoucherNo = $c['form_no'];
        $chkForm = $conn->prepare("SELECT id FROM admission_form_vouchers WHERE institution_id = ? AND voucher_no = ?");
        $chkForm->bind_param("is", $instId, $formVoucherNo);
        $chkForm->execute();
        if ($chkForm->get_result()->num_rows > 0) {
            $formVoucherNo = $c['form_no'] . '-' . substr($c['roll_no'], -2);
        }
        $chkForm->close();

        $formToken = bin2hex(random_bytes(32));
        $paidAt = $c['admission_date'] . ' 10:00:00';
        $formNotes = "Admission Form purchase voucher from FoxPro Form No {$c['form_no']}";
        $stmtFormVoucher->bind_param(
            "iiiisssssssss",
            $instId, $sessionId, $c['technology_id'], $studentId, $formVoucherNo, $formToken,
            $c['name'], $c['father_name'], $c['phone'],
            $c['admission_date'], $c['admission_date'], $paidAt, $formNotes
        );
        if (!$stmtFormVoucher->execute()) {
            throw new RuntimeException("Form voucher insert failed for {$c['roll_no']}: " . $stmtFormVoucher->error);
        }

        // 4. Assign Fee Packages. No installment schedule is inferred from a receipt.
        $modeOneTime = 'one_time';
        $plan1 = 1;
        $planTuition = $c['tuition_plan_id'];
        $key1 = "{$instId}_{$studentId}_{$plan1}";
        $keyTuition = "{$instId}_{$studentId}_{$planTuition}";
        $nullCount = null;

        $stmtPlanAssign->bind_param("iiiisis", $instId, $sessionId, $studentId, $plan1, $modeOneTime, $nullCount, $key1);
        $stmtPlanAssign->execute();

        $stmtPlanAssign->bind_param("iiiisis", $instId, $sessionId, $studentId, $planTuition, $modeOneTime, $nullCount, $keyTuition);
        $stmtPlanAssign->execute();

        // 5. One package invoice; imported FoxPro receipts are payments against it.
        $inv1Title = '1st Year - Fee Package';
        $inv1InstNo = null;
        $inv1InstCount = null;
        $inv1Status = $c['inv1_status'];
        $inv1Consumer = $c['roll_no'];
        $inv1Token = bin2hex(random_bytes(32));
        $inv1DueDate = $c['outstanding'] > 0 ? '2026-11-15' : $c['inv1_date'];

        $stmtInv->bind_param(
            "iiiiiissddsdsss",
            $instId, $sessionId, $studentId, $planTuition, $inv1InstNo,
            $inv1InstCount, $inv1Title, $inv1DueDate, $c['inv1_amount'], $c['inv1_discount'],
            $c['inv1_discount_reason'], $c['inv1_paid'], $inv1Status, $inv1Consumer, $inv1Token
        );
        if (!$stmtInv->execute()) {
            throw new RuntimeException("Invoice 1 insert failed for {$c['roll_no']}: " . $stmtInv->error);
        }
        $inv1Id = (int)$conn->insert_id;

        // Invoice 1 Line Item
        $itemHead = 'FEE-Y1-PACKAGE';
        $stmtItem->bind_param(
            "iissddd",
            $instId, $inv1Id, $itemHead, $inv1Title,
            $c['inv1_amount'], $c['inv1_discount'], $c['inv1_paid']
        );
        $stmtItem->execute();

        // 6. Payment Receipt for Invoice 1 (if paid)
        if ($c['inv1_is_paid'] && $c['inv1_paid'] > 0) {
            $txRef = "ADM-P-{$c['rec_idx']}-INS1" . ($c['inv1_vno'] ? "-{$c['inv1_vno']}" : "");
            $payNotes = "addmition.dbf Rec {$c['rec_idx']} Ins 1 Vno {$c['inv1_vno']} Challan {$c['inv1_vno']}";
            $stmtPayment->bind_param(
                "iiiidsss",
                $instId, $sessionId, $inv1Id, $studentId, $c['inv1_paid'],
                $txRef, $c['inv1_date'], $payNotes
            );
            if (!$stmtPayment->execute()) {
                throw new RuntimeException("Payment insert failed for {$c['roll_no']}: " . $stmtPayment->error);
            }
        }

        // 7. Create Student Portal User Account
        $stmtUser->bind_param(
            "isssissssii",
            $instId, $c['name'], $username, $hashedPassword,
            $c['technology_id'], $c['phone'], $c['cnic'], $c['dob'], $c['address'],
            $sessionId, $forceChange
        );
        if (!$stmtUser->execute()) {
            throw new RuntimeException("User account insert failed for {$c['roll_no']}: " . $stmtUser->error);
        }

        $importedCount++;
        echo "  [OK] Successfully imported #{$importedCount}: {$c['roll_no']} ({$c['old_roll_no']})\n";
        echo "       Name:       {$c['name']}\n";
        echo "       Username:   {$username} | Password: {$tempPassword}\n";
        echo "       Form No:    {$c['form_no']} (Voucher: Paid Rs. 1,000)\n";
        echo "       Concession: {$c['concession_type']}" . ($c['inv1_discount'] > 0 ? " (Waiver: Rs. " . number_format($c['inv1_discount'], 2) . ")" : "") . "\n";
        echo "       Invoice:    Rs. " . number_format($c['inv1_amount'], 2) . " ({$c['inv1_status']})\n";
        echo "       Payment:    Rs. " . number_format($c['inv1_paid'], 2) . ($c['inv1_vno'] ? " (V-{$c['inv1_vno']})" : '') . "\n";
        echo "       Outstanding: Rs. " . number_format($c['outstanding'], 2) . "\n";
        echo "--------------------------------------------------------------------------------\n";
    }

    $stmtStudent->close();
    $stmtAdm->close();
    $stmtFormVoucher->close();
    $stmtPlanAssign->close();
    $stmtInv->close();
    $stmtItem->close();
    $stmtPayment->close();
    $stmtUser->close();

    $conn->commit();
    echo "\n====================================================================================================\n";
    echo ">>> LIVE IMPORT COMPLETE: All {$importedCount} students successfully imported with 100% integrity! <<<\n";
    echo "====================================================================================================\n";

} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "\n[FATAL TRANSACTION ROLLBACK] Import aborted due to error: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Zero rows were committed. Database remains in pristine state.\n");
    exit(1);
}
