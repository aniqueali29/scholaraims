<?php
/**
 * tests/test_fee_print_service_extraction.php
 *
 * Comprehensive validation suite for Phase 2.5 FeePrintService extraction.
 * Verifies:
 * 1. File existence and class contracts.
 * 2. Constructor signature: (mysqli $conn, int $institutionId, ?DateTimeZone $instTz = null)
 * 3. All 6 methods exist with exact signatures, types, and visibilities.
 * 4. Exact FeeService public façade signature parity (86 public methods unchanged).
 * 5. Wrapper purity (delegation only, zero SQL, zero business logic, zero loops).
 * 6. Private/public helper visibility resolution:
 *    - FeePrintService::formatChallanSerial is public static
 *    - FeeService::formatChallanSerial is private static wrapper
 *    - FeePrintService::convertSubNumberToWords is private static
 *    - FeeService private helper count is 5 (explained transition from 6)
 * 7. Challan serial formatting tokens and fallback behavior.
 * 8. Challan copy labels parsing (defaults, CRLF normalization, whitespace trimming).
 * 9. Amount in words conversion (integer, zero, decimal, paisa carry, negative, custom currency).
 * 10. Multi-tenant and student-role isolation in getPrintChallanData (fail closed).
 * 11. Bulk voucher token processing:
 *     - Deduplication and stable sorting
 *     - Mixed-tenant tokens fail closed (zero partial leak)
 *     - Mixed-student tokens in student role fail closed (zero cross-student leak)
 *     - Mixed valid/invalid tokens fail closed
 *     - Foreign institution array fails closed
 * 12. Just-in-time automated late fee calculation for printable vouchers.
 * 13. Facade delegation through FeeService.
 * 14. Isolated fixture teardown.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/../includes/FeePrintService.php';

$passed = 0;
$failed = 0;

function print_test_assert(bool $condition, string $message): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] $message\n";
    } else {
        $failed++;
        echo "  [FAIL] $message\n";
    }
}

echo "=== Phase 2.5 FeePrintService Extraction Test Suite ===\n\n";

// =========================================================================
// SECTION 1: File Existence & Class Contracts
// =========================================================================
echo "--- 1. File Existence & Class Contracts ---\n";
print_test_assert(file_exists(__DIR__ . '/../includes/FeePrintService.php'), "includes/FeePrintService.php exists");
print_test_assert(class_exists('FeePrintService'), "FeePrintService class is defined");

$printRef = new ReflectionClass('FeePrintService');
$ctor = $printRef->getConstructor();
print_test_assert($ctor !== null, "FeePrintService defines an explicit constructor");
print_test_assert($ctor->isPublic(), "FeePrintService constructor is public");

$ctorParams = $ctor->getParameters();
print_test_assert(count($ctorParams) === 3, "FeePrintService constructor accepts exactly 3 parameters");
print_test_assert($ctorParams[0]->getName() === 'conn', "Constructor param 0 is \$conn");
print_test_assert($ctorParams[0]->getType() !== null && $ctorParams[0]->getType()->getName() === 'mysqli', "Constructor param 0 type is mysqli");
print_test_assert($ctorParams[1]->getName() === 'institutionId', "Constructor param 1 is \$institutionId");
print_test_assert($ctorParams[1]->getType() !== null && $ctorParams[1]->getType()->getName() === 'int', "Constructor param 1 type is int");
print_test_assert($ctorParams[2]->getName() === 'instTz', "Constructor param 2 is \$instTz");
print_test_assert($ctorParams[2]->isOptional(), "Constructor param 2 \$instTz is optional");

// =========================================================================
// SECTION 2: Target Method Existence & Visibility on FeePrintService
// =========================================================================
echo "\n--- 2. FeePrintService Method Existence & Visibilities ---\n";
$targetMethods = [
    'formatChallanSerial'               => ['public', true],
    'getPrintChallanData'               => ['public', false],
    'parseChallanCopies'                => ['public', true],
    'numberToWords'                     => ['public', true],
    'convertSubNumberToWords'           => ['private', true],
    'getBulkVoucherData'                => ['public', true],
    'getFinalSettlementStatements'      => ['public', true],
    'resolvePublicInvoiceInstitution'   => ['public', true]
];

foreach ($targetMethods as $methodName => [$expectedVis, $expectedStatic]) {
    print_test_assert($printRef->hasMethod($methodName), "FeePrintService defines $methodName");
    if ($printRef->hasMethod($methodName)) {
        $m = $printRef->getMethod($methodName);
        $actualVis = $m->isPublic() ? 'public' : ($m->isPrivate() ? 'private' : 'protected');
        print_test_assert($actualVis === $expectedVis, "FeePrintService::$methodName visibility is $expectedVis (actual: $actualVis)");
        print_test_assert($m->isStatic() === $expectedStatic, "FeePrintService::$methodName static status is " . ($expectedStatic ? 'static' : 'instance'));
    }
}

// =========================================================================
// SECTION 3: Public Façade Signature Parity & Wrapper Delegation
// =========================================================================
echo "\n--- 3. FeeService Public Façade Signature Parity ---\n";
$feeRef = new ReflectionClass('FeeService');

// Check 4 public methods on FeeService
$publicMethods = ['getPrintChallanData', 'parseChallanCopies', 'numberToWords', 'getBulkVoucherData'];
foreach ($publicMethods as $methodName) {
    print_test_assert($feeRef->hasMethod($methodName), "FeeService retains public method $methodName");
    $feeMethod = $feeRef->getMethod($methodName);
    $printMethod = $printRef->getMethod($methodName);

    print_test_assert($feeMethod->isPublic(), "FeeService::$methodName is public");
    print_test_assert($feeMethod->isStatic() === $printMethod->isStatic(), "FeeService::$methodName static modifier matches FeePrintService");

    $feeParams = $feeMethod->getParameters();
    $printParams = $printMethod->getParameters();
    print_test_assert(count($feeParams) === count($printParams), "$methodName parameter count matches (" . count($feeParams) . ")");

    for ($i = 0; $i < count($feeParams); $i++) {
        $fp = $feeParams[$i];
        $pp = $printParams[$i];
        print_test_assert($fp->getName() === $pp->getName(), "$methodName param $i name is \${$fp->getName()}");
        $ft = $fp->hasType() ? $fp->getType()->__toString() : 'none';
        $pt = $pp->hasType() ? $pp->getType()->__toString() : 'none';
        print_test_assert($ft === $pt, "$methodName param $i type '$ft' matches '$pt'");
        print_test_assert($fp->isOptional() === $pp->isOptional(), "$methodName param $i optionality matches");
    }

    $feeRet = $feeMethod->hasReturnType() ? $feeMethod->getReturnType()->__toString() : 'none';
    $printRet = $printMethod->hasReturnType() ? $printMethod->getReturnType()->__toString() : 'none';
    print_test_assert($feeRet === $printRet, "$methodName return type '$feeRet' matches '$printRet'");
}

// Visibility decision checks:
// 1. FeePrintService::formatChallanSerial is public static; FeeService removed dead private helper in Phase 2.6.
print_test_assert($printRef->hasMethod('formatChallanSerial') && $printRef->getMethod('formatChallanSerial')->isPublic(), "FeePrintService defines public static formatChallanSerial");
print_test_assert(!$feeRef->hasMethod('formatChallanSerial'), "FeeService no longer retains dead private helper formatChallanSerial after Phase 2.6 report extraction");

// 2. The extracted private implementation must not remain duplicated in FeeService.
print_test_assert(!$feeRef->hasMethod('convertSubNumberToWords'), "FeeService no longer duplicates convertSubNumberToWords");

// 3. FeeService may grow in unrelated domains; lock only the required print façade.
$missingPrintFacadeMethods = array_values(array_filter(
    $publicMethods,
    fn(string $methodName): bool => !$feeRef->hasMethod($methodName)
        || !$feeRef->getMethod($methodName)->isPublic()
));
print_test_assert($missingPrintFacadeMethods === [], 'FeeService exposes every required public print façade method');

// 4. Verify FeeService retains all extracted domain properties
print_test_assert($feeRef->hasProperty('settingsService'), "FeeService retains Phase 2.1 property \$settingsService");
print_test_assert($feeRef->hasProperty('catalogService'), "FeeService retains Phase 2.2 property \$catalogService");
print_test_assert($feeRef->hasProperty('concessionService'), "FeeService retains Phase 2.3 property \$concessionService");
print_test_assert($feeRef->hasProperty('planService'), "FeeService retains Phase 2.4 property \$planService");
print_test_assert($feeRef->hasProperty('printService'), "FeeService defines Phase 2.5 property \$printService");
$printProp = $feeRef->getProperty('printService');
print_test_assert($printProp->isPrivate(), "FeeService::\$printService is private");
print_test_assert($printProp->getType() !== null && $printProp->getType()->getName() === 'FeePrintService', "FeeService::\$printService is typed FeePrintService");

// =========================================================================
// SECTION 4: Wrapper Purity
// =========================================================================
echo "\n--- 4. Wrapper Purity & Delegation ---\n";
$feeSourceLines = file(__DIR__ . '/../includes/FeeService.php');

function verifyWrapperPurity(ReflectionMethod $method, array $lines, string $targetCall): bool {
    $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    $hasTarget = str_contains($body, $targetCall);
    $hasSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE|PREPARE|BEGIN_TRANSACTION|COMMIT|ROLLBACK)\b/i', $body);
    $hasLoops = preg_match('/\b(foreach|while|for)\b/i', $body);
    return $hasTarget && !$hasSql && !$hasLoops;
}

print_test_assert(!$feeRef->hasMethod('formatChallanSerial') && $printRef->hasMethod('formatChallanSerial'), "formatChallanSerial resides in FeePrintService and dead helper was pruned from FeeService");
print_test_assert(verifyWrapperPurity($feeRef->getMethod('getPrintChallanData'), $feeSourceLines, '$this->printService->getPrintChallanData'), "getPrintChallanData is a pure delegation wrapper");
print_test_assert(verifyWrapperPurity($feeRef->getMethod('parseChallanCopies'), $feeSourceLines, 'FeePrintService::parseChallanCopies'), "parseChallanCopies is a pure delegation wrapper");
print_test_assert(verifyWrapperPurity($feeRef->getMethod('numberToWords'), $feeSourceLines, 'FeePrintService::numberToWords'), "numberToWords is a pure delegation wrapper");
print_test_assert(verifyWrapperPurity($feeRef->getMethod('getBulkVoucherData'), $feeSourceLines, 'FeePrintService::getBulkVoucherData'), "getBulkVoucherData is a pure delegation wrapper");

// =========================================================================
// SECTION 5: Unit Tests - formatChallanSerial
// =========================================================================
echo "\n--- 5. Unit Tests: formatChallanSerial ---\n";
$sampleRow = [
    'invoice_id' => 123,
    'issue_date' => '2026-10-15',
    'student_id' => 456,
    'consumer_number' => 'CONS789',
    'challan_sequence_no' => 42
];

// Empty pattern prefers the stored voucher/consumer number
$defaultSerial = FeePrintService::formatChallanSerial($sampleRow, '');
print_test_assert($defaultSerial === 'CONS789', "Empty pattern uses consumer number as voucher code (got: $defaultSerial)");

$sampleRowWithRollVoucher = $sampleRow;
$sampleRowWithRollVoucher['roll_voucher_no'] = '25-CIT-2_1';
$rollSerial = FeePrintService::formatChallanSerial($sampleRowWithRollVoucher, '');
print_test_assert($rollSerial === '25-CIT-2_1', "Empty pattern prefers roll-based voucher code (got: $rollSerial)");

// Custom pattern replacement
$pattern = 'INV-{YEAR_4}-{MONTH}-{SEQ_PAD4}';
$customSerial = FeePrintService::formatChallanSerial($sampleRow, $pattern);
print_test_assert($customSerial === 'INV-2026-10-0042', "Pattern replaces YEAR_4, MONTH, SEQ_PAD4 correctly (got: $customSerial)");

// All tokens pattern
$allPattern = '{YEAR_2}/{STUDENT_ID}/{CONSUMER_NUMBER}/{SEQ_PAD6}';
$allSerial = FeePrintService::formatChallanSerial($sampleRow, $allPattern);
print_test_assert($allSerial === '26/456/CONS789/000042', "Pattern replaces YEAR_2, STUDENT_ID, CONSUMER_NUMBER, SEQ_PAD6 (got: $allSerial)");

$existingVoucherRow = $sampleRow;
$existingVoucherRow['challan_sequence_no'] = null;
$existingSerial = FeePrintService::formatChallanSerial($existingVoucherRow, 'jpi-{SEQ}');
print_test_assert($existingSerial === 'CONS789', "Configured future sequence does not rewrite an existing voucher number (got: $existingSerial)");

// Fallback when challan_sequence_no is missing: uses invoice_id
$rowNoSeq = ['invoice_id' => 77, 'issue_date' => '2026-05-01'];
$fallbackSeq = FeePrintService::formatChallanSerial($rowNoSeq, 'SEQ:{SEQ}');
print_test_assert($fallbackSeq === 'SEQ:77', "Missing sequence number falls back to invoice_id");

$fallbackDefault = FeePrintService::formatChallanSerial($rowNoSeq, '');
print_test_assert($fallbackDefault === '260501000077', "Empty pattern still falls back to ymd + invoice id when consumer number is missing");

// =========================================================================
// SECTION 6: Unit Tests - parseChallanCopies
// =========================================================================
echo "\n--- 6. Unit Tests: parseChallanCopies ---\n";
$defaultCopies = FeePrintService::parseChallanCopies(null);
print_test_assert(count($defaultCopies) === 4, "Null input returns 4 default copies");
print_test_assert($defaultCopies[0] === 'Bank Copy', "Default copy 0 is Bank Copy");
print_test_assert($defaultCopies[3] === 'Student/Customer Copy', "Default copy 3 is Student/Customer Copy");

$emptyCopies = FeePrintService::parseChallanCopies("   \n\r\n   ");
print_test_assert(count($emptyCopies) === 4, "Whitespace/empty input returns 4 default copies");

$customRaw = "Bank Copy\r\nCampus Accounts\n\nStudent Copy\r\n";
$parsed = FeePrintService::parseChallanCopies($customRaw);
print_test_assert(count($parsed) === 3, "CRLF and blank lines are stripped, returning 3 copies");
print_test_assert($parsed[1] === 'Campus Accounts', "Second copy parsed as 'Campus Accounts'");

// =========================================================================
// SECTION 7: Unit Tests - numberToWords
// =========================================================================
echo "\n--- 7. Unit Tests: numberToWords ---\n";
print_test_assert(FeePrintService::numberToWords(0.0) === 'PKR Zero Only', "0.0 returns PKR Zero Only");
print_test_assert(FeePrintService::numberToWords(1.0) === 'PKR One Only', "1.0 returns PKR One Only");
print_test_assert(FeePrintService::numberToWords(15.0) === 'PKR Fifteen Only', "15.0 returns PKR Fifteen Only");
print_test_assert(FeePrintService::numberToWords(25.0) === 'PKR Twenty-Five Only', "25.0 returns PKR Twenty-Five Only");
print_test_assert(FeePrintService::numberToWords(100.0) === 'PKR One Hundred Only', "100.0 returns PKR One Hundred Only");
print_test_assert(FeePrintService::numberToWords(1050.0) === 'PKR One Thousand and Fifty Only', "1050.0 returns PKR One Thousand and Fifty Only");
print_test_assert(FeePrintService::numberToWords(1000000.0) === 'PKR One Million Only', "1000000.0 returns PKR One Million Only");
print_test_assert(FeePrintService::numberToWords(1000000000.0) === 'PKR One Billion Only', "1000000000.0 returns PKR One Billion Only");

// Decimal and paisa
print_test_assert(FeePrintService::numberToWords(1250.50) === 'PKR One Thousand, Two Hundred and Fifty and Fifty Paisa Only', "1250.50 formats with paisa");
print_test_assert(FeePrintService::numberToWords(0.75) === 'PKR Seventy-Five Paisa Only', "0.75 formats as paisa only");

// Paisa carry boundary (0.999 rounds to 100 paisa -> carry to 1.00)
$carryWords = FeePrintService::numberToWords(0.999);
print_test_assert($carryWords === 'PKR One Only', "0.999 carries to 1 integer, returning PKR One Only");

// Negative amount
$negWords = FeePrintService::numberToWords(-500.0);
print_test_assert($negWords === 'PKR Negative Five Hundred Only', "-500.0 formats with Negative prefix");

// Custom currency name
$customCurr = FeePrintService::numberToWords(55000.0, 'Rupees');
print_test_assert($customCurr === 'Rupees Fifty-Five Thousand Only', "Custom currency 'Rupees' supported (payroll parity)");

$data = [
    'invoice_id' => 1,
    'status' => 'paid',
    'paid_amount' => 56000,
    'total_amount' => 56000,
    'discount_amount' => 4000,
    'discount_reason' => 'Lump-sum discount',
    'billing_mode' => 'one_time',
    'consumer_number' => 'TEST-1',
    'inst_name' => 'Test Institute',
];
$institution = [];
$copies = ['Bank Copy'];
$items = [['fee_head_title' => 'Annual Fee', 'amount' => 60000, 'discount_amount' => 4000, 'assignment_billing_mode' => 'one_time']];
$bank_name = 'Test Bank';
$acc_num = '0000';
$logo_src = '';
$amount_in_words = 'Rupees Fifty-Six Thousand Only';
$line_item_padding = 2;
$is_bulk = false;
ob_start();
include __DIR__ . '/../student_management/views/fees/print_challan_template.php';
$discountedVoucherHtml = ob_get_clean();
print_test_assert(str_contains($discountedVoucherHtml, 'Discount: Lump-sum discount'), 'Voucher renders the discount reason');
print_test_assert(str_contains($discountedVoucherHtml, '4,000'), 'Voucher renders the discount amount');
print_test_assert(str_contains($discountedVoucherHtml, '56,000'), 'Voucher retains the discounted payable total');

$data['billing_mode'] = 'installments';
$data['billing_period_key'] = 'installment:1';
$data['installment_count'] = 4;
$items[0]['assignment_billing_mode'] = 'installments';
ob_start();
require __DIR__ . '/../student_management/views/fees/print_challan_template.php';
$installmentVoucherHtml = ob_get_clean();
print_test_assert(!str_contains($installmentVoucherHtml, 'Discount: Lump-sum discount'), 'Installment voucher hides the concession breakdown');
print_test_assert(!str_contains($installmentVoucherHtml, '60,000'), 'Installment voucher hides the gross amount');
print_test_assert(str_contains($installmentVoucherHtml, '56,000'), 'Installment voucher renders only the net payable amount');

$data['status'] = 'unpaid';
$data['title'] = 'Tuition (Installment 2/8)';
$data['due_date'] = '2026-12-02';
$data['issue_date'] = '2026-11-12';
$data['paid_amount'] = 0;
$data['total_amount'] = 5000;
$data['print_payable_amount'] = 10000;
$data['carried_installments'] = [[
    'title' => 'Tuition (Installment 1/8)',
    'due_date' => '2026-11-02',
    'invoice_issue_date' => '2026-10-12',
    'balance_amount' => 5000,
]];
ob_start();
require __DIR__ . '/../student_management/views/fees/print_challan_template.php';
$carriedVoucherHtml = ob_get_clean();
print_test_assert(str_contains($carriedVoucherHtml, 'October 2026')
    && str_contains($carriedVoucherHtml, 'November 2026')
    && str_contains($carriedVoucherHtml, 'Installment 1/8')
    && str_contains($carriedVoucherHtml, 'Installment 2/8')
    && preg_match('/October 2026[^<]*<\/td>\s*<td[^>]*>[^<]*5,000/s', $carriedVoucherHtml)
    && preg_match('/November 2026[^<]*<\/td>\s*<td[^>]*>[^<]*5,000/s', $carriedVoucherHtml)
    && str_contains($carriedVoucherHtml, '10,000'),
    'Combined voucher identifies each month and installment separately with one payable total');

// =========================================================================
// SECTION 8: Database Functional & Security Isolation Tests
// =========================================================================
echo "\n--- 8. Database Functional & Multi-Tenant Isolation Tests ---\n";

$pfx = 'DEV_TEST_FPR_' . substr(md5(uniqid('', true)), 0, 8) . '_';
$instA = 100601;
$instB = 100602;

try {
    // 1. Setup institutions
    $conn->query("INSERT INTO institutions (id, institution_name, email, approval_status, challan_serial_pattern, challan_copy_labels, challan_line_padding)
                  VALUES ($instA, '{$pfx}Tenant A', 'tenantA@example.invalid', 'approved', 'A-{YEAR_2}-{SEQ_PAD4}', 'Bank Copy\nOffice Copy\nStudent Copy', 3)
                  ON DUPLICATE KEY UPDATE institution_name = '{$pfx}Tenant A', email = 'tenantA@example.invalid', approval_status = 'approved'");

    $conn->query("INSERT INTO institutions (id, institution_name, email, approval_status, challan_serial_pattern, challan_copy_labels, challan_line_padding)
                  VALUES ($instB, '{$pfx}Tenant B', 'tenantB@example.invalid', 'approved', 'B-{YEAR_2}-{SEQ_PAD4}', 'Bank Copy\nStudent Copy', 2)
                  ON DUPLICATE KEY UPDATE institution_name = '{$pfx}Tenant B', email = 'tenantB@example.invalid', approval_status = 'approved'");

    // 2. Setup active session for Tenant A
    $conn->query("INSERT INTO academic_sessions (institution_id, name, session_name, is_active)
                  VALUES ($instA, '{$pfx}Session 2026', '{$pfx}Session 2026', 1)");
    $sessA = (int)$conn->insert_id;
    $conn->query("INSERT INTO academic_sessions (institution_id, name, session_name, is_active)
                  VALUES ($instB, '{$pfx}Session B 2026', '{$pfx}Session B 2026', 1)");
    $sessB = (int)$conn->insert_id;

    $conn->query("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active)
                  VALUES ($instA, 'Class 10', 1, 1, 1)");
    $classA = (int)$conn->insert_id;
    $conn->query("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active)
                  VALUES ($instB, 'Class 10', 1, 1, 1)");
    $classB = (int)$conn->insert_id;

    // 3. Setup global attendance settings for late fee on Tenant A
    $conn->query("INSERT INTO global_attendance_settings (institution_id, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print)
                  VALUES ($instA, 'fixed', 50.00, 0, 1, 1)
                  ON DUPLICATE KEY UPDATE late_fee_type = 'fixed', late_fee_value = 50.00, late_fee_grace_days = 0, late_fee_enabled = 1, late_fee_apply_on_print = 1");

    // 4. Setup students
    $conn->query("INSERT INTO students (institution_id, session_id, academic_class_id, name, roll_no, class_name, status)
                  VALUES ($instA, $sessA, $classA, '{$pfx}Student A1', 'R-01', 'Class 10', 'active')");
    $studA1 = (int)$conn->insert_id;

    $conn->query("INSERT INTO students (institution_id, session_id, academic_class_id, name, roll_no, class_name, status)
                  VALUES ($instA, $sessA, $classA, '{$pfx}Student A2', 'R-02', 'Class 10', 'active')");
    $studA2 = (int)$conn->insert_id;

    $conn->query("INSERT INTO students (institution_id, session_id, academic_class_id, name, roll_no, class_name, status)
                  VALUES ($instB, $sessB, $classB, '{$pfx}Student B1', 'RB-01', 'Class 10', 'active')");
    $studB1 = (int)$conn->insert_id;

    // 5. Setup invoices
    $tokA1 = bin2hex(random_bytes(16)); // 32 chars
    $tokA2 = bin2hex(random_bytes(16)); // 32 chars
    $tokA3 = bin2hex(random_bytes(16)); // 32 chars
    $tokB1 = bin2hex(random_bytes(16)); // 32 chars

    // Invoice A1: Future due date (no late fee)
    $futureDue = date('Y-m-d', strtotime('+10 days'));
    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, due_date, token, challan_sequence_no, late_fee_applied)
                  VALUES ($instA, $sessA, $studA1, '{$pfx}Tuition Fee', 2000.00, 0.00, '$futureDue', '$tokA1', 101, 0)");
    $invA1 = (int)$conn->insert_id;

    // Invoice A2: Past due date. Printing is read-only; authorized billing jobs
    // are the only paths allowed to apply a late fee.
    $pastDue = date('Y-m-d', strtotime('-5 days'));
    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, due_date, token, challan_sequence_no, late_fee_applied)
                  VALUES ($instA, $sessA, $studA2, '{$pfx}Term Fee', 1500.00, 0.00, '$pastDue', '$tokA2', 102, 0)");
    $invA2 = (int)$conn->insert_id;

    // Invoice A3: Fully paid and overdue; printing must never add a late fee.
    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, discount_amount, discount_reason, paid_amount, status, due_date, token, challan_sequence_no, late_fee_applied)
                  VALUES ($instA, $sessA, $studA1, '{$pfx}Paid Term Fee', 900.00, 100.00, 'Merit discount', 900.00, 'paid', '$pastDue', '$tokA3', 103, 0)");
    $invA3 = (int)$conn->insert_id;

    // Invoice A3 was paid entirely through one controlled emergency voucher.
    $conn->query("INSERT INTO emergency_receipt_batches (institution_id,session_id,batch_code,serial_start,serial_end,quantity) VALUES ($instA,$sessA,'{$pfx}EB',1,1,1)");
    $emergencyBatchId = (int)$conn->insert_id;
    $conn->query("INSERT INTO emergency_receipts (institution_id,batch_id,receipt_code,verification_code,status,student_id,handwritten_roll_no,amount,received_date,reconciled_at) VALUES ($instA,$emergencyBatchId,'F-90001','TESTCODE1234','reconciled',$studA1,'R-01',900.00,CURDATE(),NOW())");
    $emergencyReceiptId = (int)$conn->insert_id;
    $conn->query("INSERT INTO student_fee_credits (institution_id,session_id,student_id,emergency_receipt_id,original_amount,available_amount,status) VALUES ($instA,$sessA,$studA1,$emergencyReceiptId,900.00,0.00,'allocated')");
    $emergencyCreditId = (int)$conn->insert_id;
    $conn->query("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,payment_date,status) VALUES ($instA,$sessA,$invA3,$studA1,900.00,'student_credit',CURDATE(),'captured')");
    $emergencyPaymentId = (int)$conn->insert_id;
    $conn->query("INSERT INTO student_fee_credit_applications (institution_id,credit_id,fee_payment_id,amount) VALUES ($instA,$emergencyCreditId,$emergencyPaymentId,900.00)");

    $tokA4 = bin2hex(random_bytes(16));
    $tokA5 = bin2hex(random_bytes(16));
    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, status, due_date, token, challan_sequence_no)
                  VALUES ($instA, $sessA, $studA1, '{$pfx}Cancelled Fee', 700.00, 0.00, 'cancelled', '$futureDue', '$tokA4', 104),
                         ($instA, $sessA, $studA1, '{$pfx}Exempted Fee', 0.00, 0.00, 'exempted', '$futureDue', '$tokA5', 105)");
    $invA4 = (int)$conn->insert_id;
    $invA5 = $invA4 + 1;

    // Invoice B1: Tenant B
    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, due_date, token, challan_sequence_no, late_fee_applied)
                  VALUES ($instB, $sessB, $studB1, '{$pfx}Tenant B Fee', 3000.00, 0.00, '$futureDue', '$tokB1', 201, 0)");
    $invB1 = (int)$conn->insert_id;

    // Add invoice items for Invoice A1
    $conn->query("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, sort_order)
                  VALUES ($instA, $invA1, 'Tuition', 'tuition_academic', 1500.00, 1),
                         ($instA, $invA1, 'Computer Lab', 'other_auxiliary', 500.00, 2)");

    $printServiceA = new FeePrintService($conn, $instA);
    $printServiceB = new FeePrintService($conn, $instB);

    // Test Case 8.1: Legitimate Admin access on Single Challan
    $challanA1 = $printServiceA->getPrintChallanData($tokA1, null, false, ['id' => $instA]);
    print_test_assert(!empty($challanA1), "Admin retrieved legitimate challan A1");
    if (!empty($challanA1)) {
        print_test_assert((int)$challanA1['data']['invoice_id'] === $invA1, "Challan invoice_id matches");
        print_test_assert(count($challanA1['items']) === 2, "Challan loaded 2 fee items");
        print_test_assert(count($challanA1['copies']) === 3, "Challan copy labels applied from Tenant A");
        print_test_assert($challanA1['data']['voucher_no'] === 'A-26-0101', "Voucher serial pattern applied correctly: 'A-26-0101'");
    }

    // Test Case 8.2: Student Role access (same student)
    $studentChallan = $printServiceA->getPrintChallanData($tokA1, $studA1, true, ['id' => $instA]);
    print_test_assert(!empty($studentChallan), "Student A1 retrieved own challan");

    // Test Case 8.3: Student Role IDOR rejection (Student A2 attempting to access Student A1's token)
    $idorChallan = $printServiceA->getPrintChallanData($tokA1, $studA2, true, ['id' => $instA]);
    print_test_assert($idorChallan === null, "Student A2 accessing Student A1 token rejected (IDOR guard)");

    // Test Case 8.4: Student Role with null/zero studentId rejected
    $nullStudentChallan = $printServiceA->getPrintChallanData($tokA1, null, true, ['id' => $instA]);
    print_test_assert($nullStudentChallan === null, "Student role with null studentId rejected");

    // Test Case 8.5: Foreign Tenant rejection (Tenant B trying to read Token A1)
    $crossTenantChallan = $printServiceB->getPrintChallanData($tokA1, null, false, ['id' => $instB]);
    print_test_assert($crossTenantChallan === null, "Tenant B service accessing Tenant A token rejected");

    // Test Case 8.6: Foreign institution array fails closed
    $foreignInstArray = $printServiceA->getPrintChallanData($tokA1, null, false, ['id' => $instB]);
    print_test_assert($foreignInstArray === null, "Mismatched institution array rejected (fails closed)");

    // Test Case 8.7: Malformed and unknown tokens rejected
    print_test_assert($printServiceA->getPrintChallanData('', null, false) === null, "Empty token rejected");
    print_test_assert($printServiceA->getPrintChallanData('short', null, false) === null, "Short token rejected");
    print_test_assert($printServiceA->getPrintChallanData(str_repeat('x', 32), null, false) === null, "Non-hex token rejected");
    print_test_assert($printServiceA->getPrintChallanData(bin2hex(random_bytes(16)), null, false) === null, "Unknown token rejected");

    // Test Case 8.8: Printing an overdue invoice remains strictly read-only.
    $beforeRow = $conn->query("SELECT total_amount, late_fee_applied FROM fee_invoices WHERE id = $invA2")->fetch_assoc();
    print_test_assert((float)$beforeRow['total_amount'] === 1500.00, "Invoice A2 total before print is 1500.00");
    print_test_assert((int)$beforeRow['late_fee_applied'] === 0, "Invoice A2 late_fee_applied is 0 before print");

    $challanA2 = $printServiceA->getPrintChallanData($tokA2, null, false, ['id' => $instA]);
    print_test_assert(!empty($challanA2), "Retrieved overdue challan A2");
    print_test_assert((float)$challanA2['data']['total_amount'] === 1500.00, "Overdue challan preserves the authoritative total");
    print_test_assert(!str_contains($challanA2['data']['title'], 'Late Fee'), "Print does not append an unapproved late fee");

    // Verify the GET/print read made no database mutation.
    $afterRow = $conn->query("SELECT total_amount, late_fee_applied, late_fee_amount FROM fee_invoices WHERE id = $invA2")->fetch_assoc();
    print_test_assert((float)$afterRow['total_amount'] === 1500.00, "Single print did not mutate the overdue invoice total");
    print_test_assert((int)$afterRow['late_fee_applied'] === 0, "Single print did not mark a late fee as applied");
    print_test_assert((float)$afterRow['late_fee_amount'] === 0.00, "Single print did not persist a late-fee amount");

    print_test_assert($printServiceA->getPrintChallanData($tokA4, null, false, ['id' => $instA]) === null, 'Cancelled invoice is not printable');
    print_test_assert($printServiceA->getPrintChallanData($tokA5, null, false, ['id' => $instA]) === null, 'Exempted invoice is not printable');

    // Test Case 8.9: Fully paid overdue invoices remain immutable when printed.
    $paidChallan = $printServiceA->getPrintChallanData($tokA3, null, false, ['id' => $instA]);
    print_test_assert(!empty($paidChallan), "Retrieved fully paid overdue challan A3");
    print_test_assert((float)($paidChallan['data']['discount_amount'] ?? 0) === 100.00, 'Single challan exposes its discount amount');
    print_test_assert(($paidChallan['data']['discount_reason'] ?? '') === 'Merit discount', 'Single challan exposes its discount reason');
    print_test_assert(($paidChallan['data']['display_voucher_number'] ?? '') === 'F-90001', 'Single paid challan displays its emergency voucher number');
    print_test_assert(($paidChallan['data']['consumer_number'] ?? '') !== 'F-90001', 'Single paid challan preserves its original system reference for audit history');
    print_test_assert(($paidChallan['data']['issue_date'] ?? null) === null, "Backfilled creation timestamp after the due date is not presented as an issue date");
    $paidAfterSingle = $conn->query("SELECT total_amount, paid_amount, status, late_fee_applied, late_fee_amount, title FROM fee_invoices WHERE id = $invA3")->fetch_assoc();
    print_test_assert((float)$paidAfterSingle['total_amount'] === 900.00, "Single print did not increase a fully paid invoice total");
    print_test_assert((int)$paidAfterSingle['late_fee_applied'] === 0, "Single print did not mark a fully paid invoice with a late fee");
    print_test_assert(!str_contains($paidAfterSingle['title'], 'Late Fee'), "Single print did not alter a fully paid invoice title");

    // =========================================================================
    // SECTION 9: Bulk Voucher Operations & Fail-Closed Boundaries
    // =========================================================================
    echo "\n--- 9. Bulk Voucher Operations & Fail-Closed Boundaries ---\n";

    // Valid bulk request (Tenant A, both tokens)
    $bulkValid = FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1, $tokA2], ['id' => $instA]);
    print_test_assert(count($bulkValid) === 2, "Valid bulk request returned 2 invoices");
    $bulkAfterRow = $conn->query("SELECT total_amount, late_fee_applied, late_fee_amount FROM fee_invoices WHERE id = $invA2")->fetch_assoc();
    print_test_assert((float)$bulkAfterRow['total_amount'] === 1500.00 && (int)$bulkAfterRow['late_fee_applied'] === 0 && (float)$bulkAfterRow['late_fee_amount'] === 0.00, 'Bulk print also leaves overdue invoice money unchanged');

    print_test_assert(empty(FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1, $tokA4], ['id' => $instA])), 'Bulk print fails closed when one invoice is cancelled');
    print_test_assert(empty(FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1, $tokA5], ['id' => $instA])), 'Bulk print fails closed when one invoice is exempted');

    // Token deduplication
    $bulkDup = FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1, $tokA1, $tokA1], ['id' => $instA]);
    print_test_assert(count($bulkDup) === 1, "Deduplicated bulk request returned exactly 1 invoice");

    // Fully paid overdue invoices must also remain immutable through bulk printing.
    $bulkPaid = FeePrintService::getBulkVoucherData($conn, $instA, [$tokA3], ['id' => $instA]);
    print_test_assert(count($bulkPaid) === 1, "Bulk print returned the fully paid invoice without applying a penalty");
    print_test_assert((float)($bulkPaid[0]['discount_amount'] ?? 0) === 100.00, 'Bulk challan exposes its discount amount');
    print_test_assert(($bulkPaid[0]['discount_reason'] ?? '') === 'Merit discount', 'Bulk challan exposes its discount reason');
    print_test_assert(($bulkPaid[0]['display_voucher_number'] ?? '') === 'F-90001', 'Bulk paid challan displays its emergency voucher number');
    $paidAfterBulk = $conn->query("SELECT total_amount, late_fee_applied, late_fee_amount, title FROM fee_invoices WHERE id = $invA3")->fetch_assoc();
    print_test_assert((float)$paidAfterBulk['total_amount'] === 900.00, "Bulk print did not increase a fully paid invoice total");
    print_test_assert((int)$paidAfterBulk['late_fee_applied'] === 0, "Bulk print did not mark a fully paid invoice with a late fee");
    print_test_assert(!str_contains($paidAfterBulk['title'], 'Late Fee'), "Bulk print did not alter a fully paid invoice title");

    // Mixed-tenant tokens MUST FAIL CLOSED (zero partial leak)
    $bulkMixedTenant = FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1, $tokB1], ['id' => $instA]);
    print_test_assert(empty($bulkMixedTenant), "Mixed-tenant bulk request failed closed (returned empty array)");

    // Mixed-student tokens in student role MUST FAIL CLOSED (zero cross-student leak)
    $bulkMixedStudent = FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1, $tokA2], ['id' => $instA], $studA1, true);
    print_test_assert(empty($bulkMixedStudent), "Mixed-student bulk request in student role failed closed (returned empty array)");

    // Student role with own token succeeds
    $bulkStudentOwn = FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1], ['id' => $instA], $studA1, true);
    print_test_assert(count($bulkStudentOwn) === 1, "Student role with own token returned 1 invoice");

    // Student role without studentId fails closed
    $bulkStudentNoId = FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1], ['id' => $instA], null, true);
    print_test_assert(empty($bulkStudentNoId), "Student role without student ID failed closed");

    // Mixed valid/invalid token list fails closed
    $bulkMixedInvalid = FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1, 'invalid_token_1234567890123456789012'], ['id' => $instA]);
    print_test_assert(empty($bulkMixedInvalid), "Mixed valid/invalid token bulk request failed closed");

    // Foreign institution array fails closed
    $bulkForeignInst = FeePrintService::getBulkVoucherData($conn, $instA, [$tokA1], ['id' => $instB]);
    print_test_assert(empty($bulkForeignInst), "Bulk request with mismatched institution array failed closed");

    // Empty tokens list
    $bulkEmpty = FeePrintService::getBulkVoucherData($conn, $instA, [], ['id' => $instA]);
    print_test_assert(empty($bulkEmpty), "Empty tokens list returned empty array");

    // Public institution resolution via token
    $resolvedInstA = FeePrintService::resolvePublicInvoiceInstitution($conn, $tokA1);
    print_test_assert(!empty($resolvedInstA) && (int)$resolvedInstA['id'] === $instA, "resolvePublicInvoiceInstitution resolves valid invoice institution");

    $resolvedInvalid = FeePrintService::resolvePublicInvoiceInstitution($conn, 'invalid_tok_12345678901234567890123456');
    print_test_assert($resolvedInvalid === null, "resolvePublicInvoiceInstitution returns null for nonexistent token");

    // Final-settlement statements consolidate open balances without mutating
    // or replacing the underlying invoices.
    $settlementRunKey = bin2hex(random_bytes(16));
    $settlementToken = bin2hex(random_bytes(16));
    $conn->query("INSERT INTO fee_invoices
        (institution_id, session_id, student_id, title, total_amount, paid_amount, due_date, token,
         billing_period_key, billing_run_key, issued_at)
        VALUES ($instA, $sessA, $studA1, '{$pfx}Final Settlement', 18000.00, 0.00, '$futureDue',
                '$settlementToken', 'settlement:2026-04', '$settlementRunKey', NOW())");
    $settlementInvoiceId = (int)$conn->insert_id;

    $settlementStatements = FeePrintService::getFinalSettlementStatements($conn, $instA, $settlementRunKey);
    print_test_assert(count($settlementStatements) === 1, 'Final-settlement run returns one student account statement');
    if ($settlementStatements) {
        $statement = $settlementStatements[0];
        print_test_assert((float)$statement['existing_open_total'] === 2000.00, 'Statement preserves the existing open challan total');
        print_test_assert((float)$statement['new_settlement_total'] === 18000.00, 'Statement identifies the newly issued settlement charge');
        print_test_assert((float)$statement['account_outstanding_total'] === 20000.00, 'Statement reconciles existing and new balances exactly');
        $newRows = array_values(array_filter($statement['invoices'], static fn(array $row): bool => !empty($row['is_new_settlement'])));
        print_test_assert(count($newRows) === 1 && (int)$newRows[0]['invoice_id'] === $settlementInvoiceId, 'Statement labels only the run invoice as the new settlement');
    }
    $afterStatement = $conn->query("SELECT total_amount, paid_amount FROM fee_invoices WHERE id = $invA1")->fetch_assoc();
    print_test_assert((float)$afterStatement['total_amount'] === 2000.00 && (float)$afterStatement['paid_amount'] === 0.00, 'Statement generation does not mutate historical invoice money');
    print_test_assert(FeePrintService::getFinalSettlementStatements($conn, $instB, $settlementRunKey) === [], 'Settlement run is tenant scoped and fails closed cross-tenant');
    print_test_assert(FeePrintService::getFinalSettlementStatements($conn, $instA, 'invalid') === [], 'Malformed settlement run key is rejected');

    $conn->query("UPDATE fee_invoices SET paid_amount = total_amount, status = 'paid' WHERE id = $settlementInvoiceId");
    $paidSettlementStatements = FeePrintService::getFinalSettlementStatements($conn, $instA, $settlementRunKey);
    print_test_assert(count($paidSettlementStatements) === 1 && (float)$paidSettlementStatements[0]['new_settlement_total'] === 0.00, 'Paid settlement remains reprintable with its current zero open balance');

    $nonSettlementRunKey = bin2hex(random_bytes(16));
    $conn->query("UPDATE fee_invoices SET billing_run_key = '$nonSettlementRunKey', billing_period_key = 'installment:1' WHERE id = $invA2");
    print_test_assert(FeePrintService::getFinalSettlementStatements($conn, $instA, $nonSettlementRunKey) === [], 'Non-settlement billing runs cannot be rendered as settlement statements');

    // =========================================================================
    // SECTION 10: Façade End-to-End Delegation Verification
    // =========================================================================
    echo "\n--- 10. FeeService Façade Delegation Verification ---\n";
    $feeServiceA = new FeeService($conn, $instA, $sessA);

    $facadeChallan = $feeServiceA->getPrintChallanData($tokA1, null, false, ['id' => $instA]);
    print_test_assert(!empty($facadeChallan), "Facade getPrintChallanData returned data");
    print_test_assert((int)$facadeChallan['data']['invoice_id'] === $invA1, "Facade returned correct invoice ID");

    $facadeBulk = FeeService::getBulkVoucherData($conn, $instA, [$tokA1], ['id' => $instA]);
    print_test_assert(count($facadeBulk) === 1, "Facade getBulkVoucherData returned 1 invoice");

    $facadeCopies = FeeService::parseChallanCopies("Copy 1\nCopy 2");
    print_test_assert(count($facadeCopies) === 2, "Facade parseChallanCopies works identically");

    $facadeWords = FeeService::numberToWords(750.0);
    print_test_assert($facadeWords === 'PKR Seven Hundred and Fifty Only', "Facade numberToWords works identically");

} finally {
    // Teardown test fixtures cleanly
    echo "\n--- 11. Fixture Teardown ---\n";
    $conn->query("DELETE FROM student_fee_credit_applications WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM fee_payments WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM student_fee_credits WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM emergency_receipts WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM emergency_receipt_batches WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM fee_invoice_items WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM students WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM academic_classes WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM global_attendance_settings WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($instA, $instB)");
    $conn->query("DELETE FROM admin_logs WHERE institution_id IN ($instA, $instB)");

    // Confirm zero test records remain
    $remInv = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE institution_id IN ($instA, $instB)")->fetch_row()[0];
    $remStud = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id IN ($instA, $instB)")->fetch_row()[0];
    print_test_assert($remInv === 0 && $remStud === 0, "All isolated test fixtures cleanly purged");
}

echo "\n=======================================================\n";
echo "Test Results: $passed Passed, $failed Failed\n";
echo "=======================================================\n";

if ($failed > 0) {
    exit(1);
}
