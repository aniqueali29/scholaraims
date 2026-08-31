<?php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/registration_context.php');

// Helper to Number to Words (Simplified for PKR)
if (!function_exists('convertNumberToWords')) {
    function convertNumberToWords($number) {
        $hyphen      = '-';
        $conjunction = ' and ';
        $separator   = ', ';
        $negative    = 'negative ';
        $dictionary  = array(
            0                   => 'Zero',
            1                   => 'One',
            2                   => 'Two',
            3                   => 'Three',
            4                   => 'Four',
            5                   => 'Five',
            6                   => 'Six',
            7                   => 'Seven',
            8                   => 'Eight',
            9                   => 'Nine',
            10                  => 'Ten',
            11                  => 'Eleven',
            12                  => 'Twelve',
            13                  => 'Thirteen',
            14                  => 'Fourteen',
            15                  => 'Fifteen',
            16                  => 'Sixteen',
            17                  => 'Seventeen',
            18                  => 'Eighteen',
            19                  => 'Nineteen',
            20                  => 'Twenty',
            30                  => 'Thirty',
            40                  => 'Forty',
            50                  => 'Fifty',
            60                  => 'Sixty',
            70                  => 'Seventy',
            80                  => 'Eighty',
            90                  => 'Ninety',
            100                 => 'Hundred',
            1000                => 'Thousand',
            1000000             => 'Million',
            1000000000          => 'Billion',
            1000000000000       => 'Trillion'
        );

        if (!is_numeric($number)) return false;
        $string = $fraction = null;
        if (strpos($number, '.') !== false) {
            list($number, $fraction) = explode('.', $number);
        }
        switch (true) {
            case $number < 21:
                $string = $dictionary[$number];
                break;
            case $number < 100:
                $tens   = ((int) ($number / 10)) * 10;
                $units  = $number % 10;
                $string = $dictionary[$tens];
                if ($units) $string .= $hyphen . $dictionary[$units];
                break;
            case $number < 1000:
                $hundreds  = (int) ($number / 100);
                $remainder = $number % 100;
                $string = $dictionary[$hundreds] . ' ' . $dictionary[100];
                if ($remainder) $string .= $conjunction . convertNumberToWords($remainder);
                break;
            default:
                $baseUnit = (int) pow(1000, floor(log($number, 1000)));
                $numBaseUnits = (int) ($number / $baseUnit);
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
}

if (!function_exists('numberToWords')) {
    function numberToWords($number, $INST_CURRENCY_NAME = 'Rupees') {
        if (empty($number) || $number == 0) return $INST_CURRENCY_NAME . " Zero Only";
        return $INST_CURRENCY_NAME . " " . convertNumberToWords((int)$number) . " Only";
    }
}

// 1. Get Reference ID
$refId = isset($_GET['ref_id']) ? trim($_GET['ref_id']) : (isset($_GET['ref']) ? trim($_GET['ref']) : '');
if (empty($refId)) die("Reference ID required");

// Security: Lock PREVIEW mode to admin/staff sessions only
if ($refId === 'PREVIEW' && (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') === 'student')) {
    die("Unauthorized access to preview mode");
}

// 2. Fetch Submission + Institution Data
$data = null;
if ($refId === 'PREVIEW') {
    $instRes = $conn->query("SELECT * FROM institutions LIMIT 1");
    $inst = $instRes->fetch_assoc();
    $data = array_merge($inst, [
        'id' => 'TEMP',
        'amount' => $inst['registration_fee'] ?? 0,
        'reference_id' => 'PENDING',
        'institution_name' => $inst['institution_name'] ?? 'ScholarAims Institute'
    ]);
    $name = $_GET['name'] ?? 'Applicant';
} else {
    $institution = resolveRegistrationInstitution($conn);
    if (!$institution) die("Registration portal not found");
    $institutionId = (int)$institution['id'];
    $stmt = $conn->prepare("SELECT s.*, ses.name AS session_name, inst.institution_name, inst.phone, inst.bank_name, inst.account_title, inst.account_number, inst.challan_instructions, inst.voucher_logo_url, inst.logo_path
                          FROM reg_submissions s
                          JOIN academic_sessions ses ON s.session_id = ses.id AND ses.institution_id = ?
                          JOIN institutions inst ON ses.institution_id = inst.id
                          WHERE s.reference_id = ?");
    $stmt->bind_param("is", $institutionId, $refId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();

    if (!$data) die("Invalid Reference ID");

    $name = "Applicant";
    $nameStmt = $conn->prepare("SELECT field_value FROM reg_submission_data WHERE submission_id = ? AND (field_name LIKE '%name%') LIMIT 1");
    $nameStmt->bind_param("i", $data['id']);
    $nameStmt->execute();
    $nameRes = $nameStmt->get_result()->fetch_assoc();
    if ($nameRes) $name = $nameRes['field_value'];

    if (strtolower($data['status'] ?? '') === 'rejected') {
        http_response_code(403);
        $instName = !empty($data['institution_name']) ? $data['institution_name'] : 'ScholarAims Institute';
        $instPhone = !empty($data['phone']) ? $data['phone'] : '';
        $sessionTitle = !empty($data['session_name']) ? $data['session_name'] : 'Active Session';
        $portalHome = getAppBaseUrl() . 'registration-portal/';

        $raw_logo = !empty($data['voucher_logo_url']) ? $data['voucher_logo_url'] : ($data['logo_path'] ?? '');
        $logoSrc = '';
        if (!empty($raw_logo)) {
            $localLogo = realpath(__DIR__ . '/../' . ltrim($raw_logo, '/'));
            if ($localLogo && file_exists($localLogo)) {
                $ext = strtolower(pathinfo($localLogo, PATHINFO_EXTENSION));
                $mime = ($ext === 'svg') ? 'image/svg+xml' : 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext);
                $logoSrc = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($localLogo));
            }
        }
        require_once(__DIR__ . '/../includes/version.php');
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Application Status | <?= htmlspecialchars($instName, ENT_QUOTES, 'UTF-8') ?></title>
            <link rel="stylesheet" href="../student_management/assets/vendors/font-awesome-6/css/all.min.css">
            <link rel="stylesheet" href="../student_management/assets/css/app_shell.css">
            <link rel="stylesheet" href="<?= $portalHome ?>css/style.css?v=<?= getAssetVersion() ?>">
            <?php include __DIR__ . '/../includes/favicons.php'; ?>
        </head>
        <body>
            <div class="registration-container">
                <div class="bg-overlay"></div>
                
                <div class="registration-card" style="max-width: 520px; min-height: auto; flex-direction: column; padding: 0; margin: auto; z-index: 2;">
                    <!-- Header with Institute Branding -->
                    <div style="padding: 2.25rem 2rem 0; text-align: center;">
                        <?php if (!empty($logoSrc)): ?>
                            <img src="<?= $logoSrc ?>" alt="Logo" style="max-height: 55px; width: auto; margin: 0 auto 10px; display: block; object-fit: contain;">
                        <?php else: ?>
                            <i class="fas fa-graduation-cap logo-icon" style="font-size: 2rem; margin-bottom: 8px; display: inline-block;"></i>
                        <?php endif; ?>
                        <h2 style="font-size: 1.25rem; font-weight: 700; color: var(--text-dark); margin-bottom: 2px;"><?= htmlspecialchars($instName, ENT_QUOTES, 'UTF-8') ?></h2>
                        <p style="font-size: 0.82rem; color: var(--text-muted); margin-bottom: 0;">Online Registration Portal</p>
                    </div>

                    <!-- Content Area -->
                    <div style="padding: 1.75rem 2rem 2rem;">
                        <div style="text-align: center; margin-bottom: 1.5rem;">
                            <div class="success-icon" style="background: #fee2e2; color: #dc2626; box-shadow: 0 0 0 8px #fef2f2; margin: 0 auto 1.25rem auto;">
                                <i class="fas fa-ban"></i>
                            </div>
                            <h1 style="font-size: 1.6rem; font-weight: 800; color: var(--text-dark); margin-bottom: 0.5rem;">Fee Challan Unavailable</h1>
                            <p style="color: var(--text-muted); font-size: 0.92rem; max-width: 420px; margin: 0 auto; line-height: 1.55;">
                                This registration application has been reviewed and marked as <strong style="color: #dc2626;">Rejected</strong> by the admissions office. Payment vouchers are only issued for active candidate applications.
                            </p>
                        </div>

                        <!-- Status Card (Exact match with status result card) -->
                        <div class="status-card" style="margin-top: 0; margin-bottom: 1.5rem;">
                            <div style="margin-bottom: 15px; padding-bottom: 12px; border-bottom: 1px dashed var(--border);">
                                <span class="info-label">Applicant Name</span>
                                <span class="info-val" style="font-size: 1.15rem; color: var(--text-dark);"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>

                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px;">
                                <div>
                                    <span class="info-label">Current Status</span>
                                    <div class="status-badge" style="background: #fee2e2; color: #dc2626;">
                                        <i class="fas fa-circle" style="font-size: 0.5rem;"></i>
                                        <span>Rejected</span>
                                    </div>
                                </div>
                                <div style="text-align: right;">
                                    <span class="info-label">Reference ID</span>
                                    <span class="info-val ref-value"><?= htmlspecialchars($refId, ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </div>

                            <div class="grid-info" style="margin: 1.2rem 0; padding: 1.2rem 0;">
                                <div>
                                    <span class="info-label">Academic Session</span>
                                    <span class="info-val"><?= htmlspecialchars($sessionTitle, ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <div>
                                    <span class="info-label">Review Result</span>
                                    <span class="info-val" style="color: #dc2626;">Non-Eligible</span>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div style="display: flex; gap: 12px;" class="tracking-actions">
                            <a href="<?= $portalHome ?>?track=<?= urlencode($refId) ?>" class="btn btn-primary" style="flex: 1; height: 48px; justify-content: center; text-decoration: none;">
                                <i class="fas fa-search"></i> Track Status
                            </a>
                            <a href="<?= $portalHome ?>" class="btn btn-secondary" style="flex: 1; height: 48px; justify-content: center; text-decoration: none;">
                                <i class="fas fa-user-plus"></i> New Application
                            </a>
                        </div>
                    </div>

                    <!-- Footer Strip -->
                    <div style="background: var(--sidebar-bg); border-top: 1px solid var(--border); padding: 14px 2rem; font-size: 0.82rem; color: var(--text-muted); display: flex; justify-content: space-between; align-items: center; border-radius: 0 0 var(--radius-xl) var(--radius-xl);">
                        <span>Need help? Contact Admissions</span>
                        <?php if (!empty($instPhone)): ?>
                            <span style="font-weight: 600; color: var(--text-body);"><i class="fas fa-phone me-1" style="color: var(--primary);"></i> <?= htmlspecialchars($instPhone, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}

// 3. Formatting
$bank_name = !empty($data['bank_name']) ? $data['bank_name'] : "Any Bank";
$acc_num = !empty($data['account_number']) ? $data['account_number'] : "-------------------";
$raw_logo = !empty($data['voucher_logo_url']) ? $data['voucher_logo_url'] : ($data['logo_path'] ?? '');

$logo_src = '';
if (!empty($raw_logo)) {
    if (str_starts_with($raw_logo, 'http') || str_starts_with($raw_logo, 'data:')) {
        $logo_src = $raw_logo;
    } else {
        $localPath = realpath(__DIR__ . '/../' . ltrim($raw_logo, '/'));
        if ($localPath && file_exists($localPath)) {
            $ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION));
            $mime = ($ext === 'svg') ? 'image/svg+xml' : 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext);
            $logo_src = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($localPath));
        }
    }
}

$currencyRes = $conn->query("SELECT currency_symbol, currency_name FROM institutions LIMIT 1");
$currencyRow = ($currencyRes && $currencyRes->num_rows > 0) ? $currencyRes->fetch_assoc() : [];
$INST_CURRENCY_SYMBOL = !empty($currencyRow['currency_symbol']) ? $currencyRow['currency_symbol'] : 'Rs.';
$INST_CURRENCY_NAME   = !empty($currencyRow['currency_name'])   ? $currencyRow['currency_name']   : 'Rupees';

$amount_in_words = numberToWords($data['amount'], $INST_CURRENCY_NAME);
$copies = ['Bank Copy', 'Office Copy', 'Student/Cust File Copy', 'Student/Customer Copy'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Registration Challan - <?php echo htmlspecialchars($refId, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="stylesheet" href="../student_management/assets/css/app_shell.css">
    <style>
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body { 
            margin: 0; 
            padding: 0; 
            background: #fff; 
            font-family: 'Inter', -apple-system, sans-serif; 
            font-size: 13px; 
            color: #333; 
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        
        .page-container {
            width: 325mm;
            height: 180mm;
            background: white;
            margin: 0 auto;
            padding: 8mm;
            display: flex;
            justify-content: space-between;
            overflow: hidden;
        }

        .voucher-column {
            width: 24%;
            height: 100%;
            border-right: 1px dashed #d1d1d1;
            padding: 20px 10px;
            display: flex;
            flex-direction: column;
            position: relative;
        }
        .voucher-column:last-child { border-right: none; }

        .header { 
            display: flex; 
            align-items: center; 
            margin-bottom: 12px; 
            min-height: 55px;
            position: relative;
        }
        
        .inst-logo-section {
            display: flex;
            align-items: center;
            flex: 1;
        }

        .logo-box { width: 42px; margin-right: 10px; flex-shrink: 0; }
        .logo-box img { max-width: 100%; max-height: 42px; display: block; filter: saturate(1.2); }
        
        .inst-info { flex: 1; }
        .inst-name { 
            font-weight: 600; 
            font-size: 12px; 
            line-height: 1.2; 
            text-transform: uppercase; 
            margin-bottom: 2px;
            color: #212121;
            letter-spacing: -0.1px;
        }
        
        .inst-sub { font-size: 10px; color: #555; font-weight: 400; }

        .copy-label { 
            position: absolute; 
            top: -16px; 
            right: 0; 
            font-weight: 600; 
            font-size: 12px; 
            text-transform: uppercase; 
            color: #222;
            line-height: 1.2;
        }
        
        .details-section { 
            margin-bottom: 12px; 
            line-height: 1.7; 
            color: #555; 
            letter-spacing: -0.1px;
        }
        .headings{
            font-weight: 600; 
            font-size: 14px; 
            line-height: 1.8; 
            margin-bottom: 5px;
        }
        .row-kv { }
        .key { font-weight: 500; width: 95px; flex-shrink: 0; color: #666; font-size: 12.5px; }
        .val { flex: 1; font-weight: 400; color: #4d4747ff !important;  letter-spacing: 0.1px; }
        
        .fee-table { width: 100%; border-collapse: collapse; margin: 15px 0; table-layout: fixed; }
        .fee-table th { 
            border: 1px solid #dcdcdc; 
            padding: 4px 8px; 
            background: #f8f9fa; 
            text-align: left; 
            font-weight: 700; 
            font-size: 12px;
            color: #004d40;
            height: 25px;
        }
        .fee-table td { 
            border: 1px solid #dcdcdc; 
            padding: 2px !important; 
            vertical-align: top; 
            color: #004d40;
        }
        .desc-cell { height: 40px; line-height: 1.4; padding: 4px 8px !important; }
        .amt-cell { text-align: center; padding: 4px 8px !important; }

        .amt-words { 
            font-size: 13.5px; 
            margin-bottom: 25px; 
            min-height: 35px; 
            font-weight: 500; 
            border-bottom: 1px solid #f0f0f0; 
            padding-bottom: 8px; 
            color: #444;
            letter-spacing: -0.1px;
        }

        .footer-sig { margin-top: auto; display: flex; justify-content: space-between; padding: 20px 5px 30px 5px; }
        .sig-box { 
            text-align: center; 
            border-top: 1.2px solid #666; 
            width: 44%; 
            font-size: 10px; 
            padding-top: 8px; 
            font-weight: 500;
            color: #555;
        }
        
        .meta-info { 
            font-size: 9px; 
            color: #888; 
            margin-top: 5px; 
            line-height: 1.5; 
            border-top: 1px solid #f2f2f2; 
            padding-top: 10px; 
        }

        #downloadBtn {
            position: fixed;
            top: 20px;
            right: 20px;
            background-color: #0d6efd;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 50px;
            font-family: 'Inter', sans-serif;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            transition: background-color 0.2s;
            z-index: 9999;
        }
        #downloadBtn:hover {
            background-color: #0b5ed7;
        }

        @media print {
            body { background: white; -webkit-print-color-adjust: exact !important; }
            .page-container { 
                margin: 0; 
                padding: 5mm; 
                height: 180mm !important; 
                width: 297mm !important; 
                overflow: hidden;
            }
            @page { 
                size: A4 landscape; 
                margin: 0; 
            }
            .voucher-column { border-right: 1px dashed #999; }
            #downloadBtn { display: none !important; }
        }
    </style>
    <?php include __DIR__ . '/../includes/favicons.php'; ?>
</head>
<body>

    <button id="downloadBtn">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" style="margin-right: 8px;">
            <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/>
            <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/>
        </svg>
        Download PDF
    </button>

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
                            <img src="<?php echo htmlspecialchars($logo_src); ?>" data-fallback-id="<?php echo $safe_id; ?>">
                        <?php endif; ?>
                        <div id="<?php echo $safe_id; ?>" style="display: <?php echo empty($logo_src) ? 'block' : 'none'; ?>;">
                            <svg viewBox="0 0 24 24" width="35" height="35"><path fill="#004d40" d="M12,3L1,9L12,15L21,10.09V17H23V9M5,13.18V17.18L12,21L19,17.18V13.18L12,17L5,13.18Z" /></svg>
                        </div>
                    </div>
                    <div class="inst-info">
                        <div class="inst-name"><?php echo htmlspecialchars($data['institution_name'] ?: 'ScholarAims Institute'); ?></div>
                        <div class="inst-sub">Software Generated Payment Challan</div>
                    </div>
                </div>
            </div>

            <div class="details-section">
                <div class="headings">
                    <div class="row-kv">Voucher #: <?php echo htmlspecialchars($data['id']); ?></div>
                    <div class="row-kv">Acc #: <?php echo htmlspecialchars($acc_num); ?></div>
                    <div class="row-kv"><b><?php echo htmlspecialchars($bank_name); ?></b></div>
                </div>
                <div class="row-kv"><span class="key">Issued Date:</span> <span class="val"><b><?php echo date('d-m-Y'); ?></b></span></div>
                <div class="row-kv"><span class="key">Due Date:</span> <span class="val"><b><?php echo date('d-m-Y', strtotime('+10 days')); ?></b></span></div>
                <div class="row-kv" style="margin-top:2px;"><span class="key">Payment:</span> <span class="val"><b>Cash at Bank</b></span></div>
                <div class="row-kv" style="margin-top:4px;"><span class="key">Name:</span> <span class="val"><b><?php echo htmlspecialchars($name); ?></b></span></div>
            </div>

            <table class="fee-table">
                <thead>
                    <tr>
                        <th style="width: 70%;">Description</th>
                        <th style="text-align: right;">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="desc-cell">Application/Registration Fee</td>
                        <td class="amt-cell">
                            <?php echo $INST_CURRENCY_SYMBOL; ?> <?php echo number_format($data['amount']); ?>/=
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="amt-words">
                <?php echo $amount_in_words; ?>
            </div>

            <?php if (!empty($data['challan_instructions'])): ?>
                <div style="font-size: 10px; color: #444; margin-bottom: 15px; border: 1px dashed #ccc; padding: 5px; background: #fafafa;">
                    <b>NOTE:</b> <?php echo nl2br(htmlspecialchars($data['challan_instructions'])); ?>
                </div>
            <?php endif; ?>

            <div class="footer-sig">
                 <div class="sig-box">Cashier's Sign</div>
                 <div class="sig-box">Depositor's Sign</div>
            </div>
            
            <div class="meta-info">
                <strong>Ref ID: <?php echo htmlspecialchars($data['reference_id'] . '_' . substr(md5($data['id']), 0, 5)); ?></strong><br>
                By: Admin System<br>
                For Bank related query / issue contact Administrator.<br>
                Generated via Students Portal.
            </div>

        </div>
        <?php endforeach; ?>
    </div>
<script>
    document.getElementById('downloadBtn')?.addEventListener('click', () => window.print());
    document.querySelectorAll('img[data-fallback-id]').forEach(img => {
        img.addEventListener('error', () => {
            img.style.display = 'none';
            const fallback = document.getElementById(img.dataset.fallbackId);
            if (fallback) fallback.style.display = 'block';
        });
    });
</script>
</body>
</html>
