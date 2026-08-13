<?php
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');

$institution = requireInstitutionApproval($conn);

// 1. Validate Login & Permissions
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit("Access Denied");
}
if ($_SESSION['role'] !== 'student') {
    if (!checkPermission('finance')) {
        http_response_code(403);
        exit("Access Denied: Permission 'finance' required.");
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed.");
}

if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    exit("Access Denied: Invalid security token.");
}

// 2. Validate Input
$postedTokens = $_POST['tokens'] ?? [];
if (!is_array($postedTokens)) {
    $postedTokens = explode(',', (string)$postedTokens);
}
$tokens = array_values(array_filter(array_map('trim', $postedTokens), function($t) {
    return preg_match('/^[a-zA-Z0-9_\-]+$/', $t);
}));
if (empty($tokens)) die("Invalid tokens provided.");
$institution_id = (int)($_SESSION['institution_id'] ?? 0);

// 3. Fetch Invoices
// nosemgrep: php.lang.security.injection.tainted-sql-string -- $placeholders is implode of '?' only; $tokens are validated by preg_match allowlist on line 21
$placeholders = implode(',', array_fill(0, count($tokens), '?'));
$sql = "SELECT i.id as invoice_id, i.student_id, i.title, i.total_amount, i.due_date, i.created_at as issue_date, i.consumer_number, i.late_fee_applied, s.name as student_name, s.father_name, s.roll_no, s.class_name, inst.institution_name as inst_name, inst.logo_path, inst.voucher_logo_url, inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions FROM fee_invoices i LEFT JOIN students s ON i.student_id = s.id LEFT JOIN institutions inst ON i.institution_id = inst.id WHERE i.token IN ($placeholders) AND i.institution_id = ?"; // nosemgrep

$stmt = $conn->prepare($sql); // nosemgrep
$types = str_repeat('s', count($tokens)) . 'i';
$params = array_merge($tokens, [$institution_id]);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$results = $stmt->get_result();

$invoices = [];
while ($row = $results->fetch_assoc()) {
    $invoices[] = $row;
}

if (empty($invoices))
    die("No valid invoices found for the provided tokens.");

// Helper to Number to Words
function convertNumberToWords($number) {
    $hyphen = '-';
    $conjunction = ' and ';
    $separator = ', ';
    $dictionary = array(
        0 => 'Zero', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
        10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen',
        20 => 'Twenty', 30 => 'Thirty', 40 => 'Forty', 50 => 'Fifty', 60 => 'Sixty', 70 => 'Seventy', 80 => 'Eighty', 90 => 'Ninety',
        100 => 'Hundred', 1000 => 'Thousand', 1000000 => 'Million', 1000000000 => 'Billion'
    );

    if (!is_numeric($number)) return false;
    if (strpos($number, '.') !== false) {
        list($number, $fraction) = explode('.', $number);
    }
    switch (true) {
        case $number < 21: $string = $dictionary[$number]; break;
        case $number < 100:
            $tens = ((int)($number / 10)) * 10;
            $units = $number % 10;
            $string = $dictionary[$tens];
            if ($units) $string .= $hyphen . $dictionary[$units];
            break;
        case $number < 1000:
            $hundreds = (int)($number / 100);
            $remainder = $number % 100;
            $string = $dictionary[$hundreds] . ' ' . $dictionary[100];
            if ($remainder) $string .= $conjunction . convertNumberToWords($remainder);
            break;
        default:
            $baseUnit = (int)pow(1000, floor(log($number, 1000)));
            $numBaseUnits = (int)($number / $baseUnit);
            $remainder = $number % $baseUnit;
            $string = convertNumberToWords($numBaseUnits) . ' ' . $dictionary[$baseUnit];
            if ($remainder) {
                $string .= $remainder < 100 ? $conjunction : $separator;
                $string .= convertNumberToWords($remainder);
            }
            break;
    }
    return $string;
}

function numberToWords($number) {
    if ($number == 0) return INST_CURRENCY_NAME . " Zero Only";
    return INST_CURRENCY_NAME . " " . convertNumberToWords($number) . " Only";
}

$copies = ['Bank Copy', 'Office Copy', 'Student/Cust File Copy', 'Student/Customer Copy'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Bulk Print Challans (<?php echo count($invoices); ?>)</title>
    <style nonce="<?php echo CSP_NONCE; ?>">
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body { margin: 0; padding: 0; background: #fff; font-family: 'Inter', -apple-system, sans-serif; font-size: 13px; color: #333; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }
        .page-container { width: 325mm; height: 180mm; background: white; margin: 0 auto; padding: 8mm; display: flex; justify-content: space-between; overflow: hidden; }
        .voucher-column { width: 24%; height: 100%; border-right: 1px dashed #d1d1d1; padding: 20px 10px; display: flex; flex-direction: column; position: relative; }
        .voucher-column:last-child { border-right: none; }
        .header { display: flex; align-items: center; margin-bottom: 12px; min-height: 55px; position: relative; }
        .inst-logo-section { display: flex; align-items: center; flex: 1; }
        .logo-box { width: 42px; margin-right: 10px; flex-shrink: 0; }
        .logo-box img { max-width: 100%; max-height: 42px; display: block; filter: saturate(1.2); }
        .inst-info { flex: 1; }
        .inst-name { font-weight: 600; font-size: 12px; line-height: 1.2; text-transform: uppercase; margin-bottom: 2px; color: #212121; letter-spacing: -0.1px; }
        .inst-sub { font-size: 10px; color: #555; font-weight: 400; }
        .copy-label { position: absolute; top: -16px; right: 0; font-weight: 600; font-size: 12px; text-transform: uppercase; line-height: 1.2; color: #222; }
        .details-section { margin-bottom: 12px; line-height: 1.7; color: #555; letter-spacing: -0.1px; }
        .headings { font-weight: 600; font-size: 14px; line-height: 1.8; margin-bottom: 5px; }
        .row-kv { }
        .key { font-weight: 500; width: 95px; flex-shrink: 0; color: #666; font-size: 12.5px; }
        .val { flex: 1; font-weight: 600; color: #111; font-size: 13.5px; letter-spacing: 0.2px; }
        .fee-table { width: 100%; border-collapse: collapse; margin: 15px 0; table-layout: fixed; }
        .fee-table th { border: 1px solid #dcdcdc; padding: 4px 8px; background: #f8f9fa; text-align: left; font-weight: 700; font-size: 12px; color: #004d40; }
        .fee-table td { border: 1px solid #dcdcdc; padding: 4px 8px; vertical-align: top; color: #004d40; }
        .fallback-logo { display: block; }
        .fallback-logo.is-hidden { display: none; }
        .row-payment { margin-top: 2px; }
        .row-student-name { margin-top: 4px; }
        .desc-col { width: 70%; }
        .amount-col { text-align: right; }
        .fee-title-cell { height: 40px; line-height: 1.4; }
        .fee-amount-cell { text-align: center; }
        .challan-note { font-size: 10px; color: #444; margin-bottom: 15px; border: 1px dashed #ccc; padding: 5px; background: #fafafa; }
        .is-hidden { display: none !important; }
        .amt-words { font-size: 13.5px; margin-bottom: 25px; min-height: 35px; font-weight: 500; border-bottom: 1px solid #f0f0f0; padding-bottom: 8px; color: #444; letter-spacing: -0.1px; }
        .footer-sig { margin-top: auto; display: flex; justify-content: space-between; padding: 20px 5px 30px 5px; }
        .sig-box { text-align: center; border-top: 1.2px solid #666; width: 44%; font-size: 10px; padding-top: 8px; font-weight: 500; color: #555; }
        .meta-info { font-size: 9px; color: #888; margin-top: 5px; line-height: 1.5; border-top: 1px solid #f2f2f2; padding-top: 10px; }
        #printBtn { position: fixed; top: 20px; right: 20px; background: #0d6efd; color: white; border: none; padding: 12px 24px; border-radius: 50px; font-weight: 600; cursor: pointer; box-shadow: 0 4px 15px rgba(0,0,0,0.2); z-index: 10000; display: flex; align-items: center; gap: 8px; }
        @media print {
            body { background: white; }
            .page-container { margin: 0; padding: 5mm; height: 180mm !important; width: 297mm !important; box-shadow: none; page-break-after: always; }
            #printBtn { display: none; }
            @page { size: A4 landscape; margin: 0; }
        }
    </style>
</head>
<body>
    <button id="printBtn">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/><path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/></svg>
        Print All (<?php echo count($invoices); ?>)
    </button>
    <?php foreach ($invoices as $data): 
        // Just-in-Time Late Fee Application
        if (($data['late_fee_applied'] ?? 0) == 0) {
            $policy_stmt = $conn->prepare("SELECT late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
            $policy_stmt->bind_param("i", $institution_id);
            $policy_stmt->execute();
            $policy = $policy_stmt->get_result()->fetch_assoc();
            $policy_stmt->close();
            if ($policy && floatval($policy['late_fee_value']) > 0) {
                $grace = intval($policy['late_fee_grace_days']);
                $due_dt = new DateTime($data['due_date']);
                $today = new DateTime('now', new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi'));
                $threshold = clone $due_dt;
                if ($grace > 0) $threshold->modify("+$grace days");
                if ($today->format('Y-m-d') > $threshold->format('Y-m-d')) {
                    $fee_rate = floatval($policy['late_fee_value']);
                    $fee_amt = ($policy['late_fee_type'] === 'fixed') ? $fee_rate : ($data['total_amount'] * ($fee_rate / 100));
                    $fee_amt = round($fee_amt, 2);
                    $upd = $conn->prepare("UPDATE fee_invoices SET total_amount = total_amount + ?, late_fee_applied = 1, late_fee_amount = ?, title = CONCAT(title, ' + Late Fee') WHERE id = ? AND late_fee_applied = 0");
                    $upd->bind_param("ddi", $fee_amt, $fee_amt, $data['invoice_id']);
                    if ($upd->execute() && $upd->affected_rows > 0) {
                        $data['total_amount'] += $fee_amt;
                        $data['title'] .= ' + Late Fee';
                    }
                    $upd->close();
                }
            }
        }
        $amount_in_words = numberToWords($data['total_amount']);
        $acc_num = !empty($data['account_number']) ? $data['account_number'] : "-------------------";
        $bank_name = !empty($data['bank_name']) ? $data['bank_name'] : "Any Scheduled Bank";
        $logo_src = !empty($data['voucher_logo_url']) ? $data['voucher_logo_url'] : $data['logo_path'];
        if (!empty($logo_src) && strpos($logo_src, 'http') === false) {
            $script_path = $_SERVER['SCRIPT_NAME'];
            $app_root_url = str_replace('/student_management/print_bulk_challans.php', '', $script_path);
            $logo_src = $app_root_url . '/' . ltrim($logo_src, '/');
        }
    ?>
    <div class="page-container">
        <?php foreach ($copies as $copy_name): 
            $safe_id = 'fb_' . str_replace([' ', '/'], '_', $copy_name);
        ?>
        <div class="voucher-column">
            <div class="header">
                <div class="copy-label"><?php echo strtoupper($copy_name); ?></div>
                <div class="inst-logo-section">
                    <div class="logo-box">
                        <?php if (!empty($logo_src)): ?>
                            <img src="<?php echo htmlspecialchars($logo_src); ?>" class="js-challan-logo" data-fallback-id="<?php echo $safe_id . '_' . $data['invoice_id']; ?>">
                        <?php endif; ?>
                        <div id="<?php echo $safe_id . '_' . $data['invoice_id']; ?>" class="fallback-logo <?php echo empty($logo_src) ? '' : 'is-hidden'; ?>">
                            <svg viewBox="0 0 24 24" width="35" height="35"><path fill="#004d40" d="M12,3L1,9L12,15L21,10.09V17H23V9M5,13.18V17.18L12,21L19,17.18V13.18L12,17L5,13.18Z" /></svg>
                        </div>
                    </div>
                    <div class="inst-info">
                        <div class="inst-name"><?php echo htmlspecialchars($data['inst_name']); ?></div>
                        <div class="inst-sub">Software Generated Payment Challan</div>
                    </div>
                </div>
            </div>
            <div class="details-section">
                <div class="headings">
                    <div class="row-kv">Voucher #: <?php echo $data['invoice_id']; ?></div>
                    <div class="row-kv">Acc #: <?php echo htmlspecialchars($acc_num); ?></div>
                    <div class="row-kv"><b><?php echo htmlspecialchars($bank_name); ?></b></div>
                </div>
                <div class="row-kv"><span class="key">Session:</span> <span class="val"><b><?php echo htmlspecialchars($institution['active_session'] ?? 'Active'); ?></b></span></div>
                <div class="row-kv"><span class="key">Issued Date:</span> <span class="val"><b><?php echo date('d-m-Y', strtotime($data['issue_date'])); ?></b></span></div>
                <div class="row-kv"><span class="key">Due Date:</span> <span class="val"><b><?php echo date('d-m-Y', strtotime($data['due_date'])); ?></b></span></div>
                <div class="row-kv row-payment"><span class="key">Payment:</span> <span class="val"><b>Cash at Bank</b></span></div>
                <div class="row-kv row-student-name"><span class="key">Name:</span> <span class="val"><b><?php echo htmlspecialchars($data['student_name']); ?></b></span></div>
                <div class="row-kv"><span class="key">ID/Roll:</span> <span class="val"><b><?php echo htmlspecialchars($data['roll_no']); ?></b></span></div>
            </div>
            <table class="fee-table">
                <thead><tr><th class="desc-col">Description</th><th class="amount-col">Amount</th></tr></thead>
                <tbody>
                    <tr>
                        <td class="fee-title-cell"><?php echo htmlspecialchars($data['title']); ?></td>
                        <td class="fee-amount-cell"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($data['total_amount']); ?>/=</td>
                    </tr>
                </tbody>
            </table>
            <div class="amt-words"><?php echo $amount_in_words; ?></div>
            <?php if (!empty($data['challan_instructions'])): ?>
                <div class="challan-note">
                    <b>NOTE:</b> <?php echo nl2br(htmlspecialchars($data['challan_instructions'])); ?>
                </div>
            <?php endif; ?>
            <div class="footer-sig">
                 <div class="sig-box">Cashier's Sign</div>
                 <div class="sig-box">Depositor's Sign</div>
            </div>
            <div class="meta-info">
                <?php if (!empty($data['consumer_number'])): ?>
                    <strong>Ref ID: <?php echo htmlspecialchars((string)$data['consumer_number']); ?></strong><br>
                <?php endif; ?>
                By: <?php echo $_SESSION['username'] ?? 'User'; ?><br>
                For Bank related query / issue contact Administrator.<br>
                Generated via Students Portal.
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <script nonce="<?php echo CSP_NONCE; ?>">
    if (window.history && window.history.replaceState) {
        window.history.replaceState(
            null,
            document.title,
            <?php
            $cleanBulkVoucherPath = rtrim(str_replace('/student_management', '', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/bank-vouchers/' . count($invoices) . '-items';
            echo json_encode($cleanBulkVoucherPath, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
            ?>
        );
    }
    document.getElementById('printBtn')?.addEventListener('click', () => window.print());
    document.addEventListener('error', function(e) {
        if (e.target && e.target.tagName === 'IMG' && e.target.classList.contains('js-challan-logo')) {
            e.target.classList.add('is-hidden');
            const fallbackId = e.target.dataset.fallbackId;
            if (fallbackId) {
                const fallbackEl = document.getElementById(fallbackId);
                if (fallbackEl) fallbackEl.classList.remove('is-hidden');
            }
        }
    }, true);
    </script>
</body>
</html>
