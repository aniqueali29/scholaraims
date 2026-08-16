<?php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');

// 1. Get Reference ID
$refId = isset($_GET['ref_id']) ? trim($_GET['ref_id']) : '';
if (empty($refId)) die("Reference ID required");

// Basic format validation for Reference ID
if ($refId !== 'PREVIEW' && !preg_match('/^[A-Z0-9\-]+$/i', $refId)) {
    die("Invalid Reference ID format");
}

// Security: Lock PREVIEW mode to admin/staff sessions only
if ($refId === 'PREVIEW' && (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') === 'student')) {
    die("Unauthorized access to preview mode");
}

// 2. Fetch Submission + Institution Data
if ($refId === 'PREVIEW') {
    $data = [
        'id'               => 0,
        'reference_id'     => 'SA-PREVIEW',
        'institution_name' => 'Sample Institution',
        'address'          => '123 Academic St, Education City',
        'phone'            => '+123 456 7890',
        'logo_path'        => '',
        'session_name'     => '2024-25',
        'created_at'       => date('Y-m-d H:i:s'),
    ];
    $fieldData = [
        'full_name'   => 'John Doe (Preview)',
        'father_name' => 'Father Name Sample',
        'course'      => 'Computer Science',
        'phone'       => '+92301000000',
        'profile_photo' => 'N/A',
    ];
    $instRes = $conn->query("SELECT institution_name, address, phone, logo_path FROM institutions LIMIT 1");
    if ($instRes && $instRes->num_rows > 0) {
        $inst = $instRes->fetch_assoc();
        $data['institution_name'] = $inst['institution_name'];
        $data['address']  = $inst['address'];
        $data['phone']    = $inst['phone'];
        $data['logo_path']= $inst['logo_path'];
    }
} else {
    $stmt = $conn->prepare("SELECT s.*, inst.institution_name, inst.address, inst.phone, inst.logo_path, ses.name as session_name
                          FROM reg_submissions s
                          CROSS JOIN institutions inst
                          LEFT JOIN academic_sessions ses ON s.session_id = ses.id
                          WHERE s.reference_id = ?");
    $stmt->bind_param("s", $refId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    if (!$data) die("Invalid Reference ID");

    $fieldData = [];
    $fieldsRes = $conn->query("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = " . intval($data['id']));
    while ($f = $fieldsRes->fetch_assoc()) {
        $fieldData[$f['field_name']] = $f['field_value'];
    }

    if (strtolower($data['status'] ?? '') === 'rejected') {
        http_response_code(403);
        $applicantName = 'Applicant';
        foreach (['fullName','full_name','name','student_name'] as $nk) {
            if (!empty($fieldData[$nk])) {
                $applicantName = $fieldData[$nk];
                break;
            }
        }
        $instName = !empty($data['institution_name']) ? $data['institution_name'] : 'ScholarAims Institute';
        $instPhone = !empty($data['phone']) ? $data['phone'] : '';
        $sessionTitle = !empty($data['session_name']) ? $data['session_name'] : 'Active Session';
        $portalHome = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/') . '/';

        $logoSrc = '';
        if (!empty($data['logo_path'])) {
            $localLogo = realpath(__DIR__ . '/../' . ltrim($data['logo_path'], '/'));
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
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
            <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
                            <h1 style="font-size: 1.6rem; font-weight: 800; color: var(--text-dark); margin-bottom: 0.5rem;">Admit Card Unavailable</h1>
                            <p style="color: var(--text-muted); font-size: 0.92rem; max-width: 420px; margin: 0 auto; line-height: 1.55;">
                                This registration application has been reviewed and marked as <strong style="color: #dc2626;">Rejected</strong> by the admissions office. Admit cards are only issued for active and approved candidates.
                            </p>
                        </div>

                        <!-- Status Card (Exact match with status result card) -->
                        <div class="status-card" style="margin-top: 0; margin-bottom: 1.5rem;">
                            <div style="margin-bottom: 15px; padding-bottom: 12px; border-bottom: 1px dashed var(--border);">
                                <span class="info-label">Applicant Name</span>
                                <span class="info-val" style="font-size: 1.15rem; color: var(--text-dark);"><?= htmlspecialchars($applicantName, ENT_QUOTES, 'UTF-8') ?></span>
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

// 2.1 Fetch Admit Card Config
$cardConfigRes = $conn->query("SELECT * FROM admit_card_configs LIMIT 1");
$cardConfig    = $cardConfigRes->fetch_assoc();

function getField($keys, $data) {
    foreach ($keys as $k) {
        if (isset($data[$k]) && $data[$k] !== '') return $data[$k];
        foreach ($data as $dk => $dv) {
            if (stripos($dk, $k) !== false && $dv !== '') return $dv;
        }
    }
    return 'N/A';
}

$studentName = getField(['fullName','full_name','name','student_name'], $fieldData);
$fatherName  = getField(['fatherName','father_name','father','guardian','parent'], $fieldData);
$course      = getField(['courseOfInterest','course','program','class','grade','department'], $fieldData);
$phone       = getField(['phoneNumber','phone_number','phone','mobile','contact'], $fieldData);
$cnic        = getField(['cnic','cnic_number','id_card','national_id'], $fieldData);
$dob         = getField(['date_of_birth','dob','birth_date'], $fieldData);
$photo       = getField(['profilePic','profile_photo','photo','picture','image'], $fieldData);

// Helper for Base64 embedding
function getBase64Image($path) {
    if (empty($path)) return '';
    
    // Normalize path and prevent directory traversal
    $realPath = realpath($path);
    if (!$realPath) return '';
    
    // Security: Only allow files from within the project directory
    $projectRoot = realpath(__DIR__ . '/../');
    if (strpos($realPath, $projectRoot) !== 0) return '';

    // Validate MIME type
    if (!function_exists('finfo_open')) {
        // Fallback if Fileinfo extension is missing
        $type = pathinfo($path, PATHINFO_EXTENSION);
        $mime = 'image/' . $type;
    } else {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $realPath);
        finfo_close($finfo);
    }
    
    // Only allow common image types
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
    if (!in_array($mime, $allowedTypes)) return '';

    $data = file_get_contents($realPath);
    return 'data:' . $mime . ';base64,' . base64_encode($data);
}

$photoPath = '';
if (!empty($photo) && $photo !== 'N/A') {
    $photoName = basename($photo);
    $privatePhotoPath = '../storage/registration_uploads/' . $photoName;
    $realPhotoPath = file_exists($privatePhotoPath) ? $privatePhotoPath : 'uploads/' . $photoName;
    $photoPath = getBase64Image($realPhotoPath);
}

$l_style = $cardConfig['logo_style'] ?? 'normal';
$logoSrc = '';
if (!empty($data['logo_path'])) {
    // Check if small logo is requested and exists
    if ($l_style === 'small') {
        // We need to fetch the small logo path from institutions table
        $instSmall = $conn->query("SELECT logo_small_path FROM institutions LIMIT 1")->fetch_assoc();
        if (!empty($instSmall['logo_small_path'])) {
            $logoSrc = getBase64Image('../' . $instSmall['logo_small_path']);
        }
    }
    
    // Fallback to main logo if small logo not found or not requested
    if (empty($logoSrc)) {
        $logoSrc = getBase64Image('../' . $data['logo_path']);
    }
}
if (empty($logoSrc) && !empty($data['logo_url'])) $logoSrc = $data['logo_url'];
if (empty($logoSrc) && !empty($data['voucher_logo_url'])) $logoSrc = $data['voucher_logo_url'];

// 4. Force Download if requested
if (isset($_GET['dl']) && $_GET['dl'] == '1') {
    $safeFilename = preg_replace('/[^A-Z0-9\-]/i', '_', $refId);
    header('Content-Type: text/html');
    header('Content-Disposition: attachment; filename="AdmitCard_' . $safeFilename . '.html"');
}

function isValidHex($color) {
    return preg_match('/^#([a-f0-9]{3}){1,2}$/i', $color);
}

$headerBg     = isset($cardConfig['header_bg_color']) && isValidHex($cardConfig['header_bg_color']) ? $cardConfig['header_bg_color'] : '#1e293b';
$primaryColor = isset($cardConfig['primary_color']) && isValidHex($cardConfig['primary_color']) ? $cardConfig['primary_color'] : '#166534';
$issueDate    = date('d M, Y', strtotime($data['created_at']));
$sessionName  = htmlspecialchars($data['session_name'] ?? 'N/A');
$refDisplay   = htmlspecialchars($data['reference_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admit Card - <?php echo htmlspecialchars($studentName); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400&display=swap');

        *, *::before, *::after {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #e9eef5;
            margin: 0;
            padding: 40px 20px;
            color: #1e293b;
            min-height: 100vh;
        }

        /* ─── Print Button ─────────────────────────────── */
        .print-btn {
            position: fixed;
            top: 24px;
            right: 24px;
            background: #2563eb;
            color: #fff;
            border: none;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 0.9rem;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(37,99,235,0.4);
            display: flex;
            align-items: center;
            gap: 10px;
            z-index: 999;
        }
        .print-btn:hover { background: #1d4ed8; }

        /* ─── Card Wrapper ─────────────────────────────── */
        .admit-card {
            width: 820px;
            margin: 0 auto;
            background: #fff;
            border-radius: 4px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0,0,0,0.12);
            position: relative;
            border: 1px solid #cbd5e1;
        }

        /* ─── Watermark ────────────────────────────────── */
        <?php if (!empty($cardConfig['show_watermark']) && $cardConfig['show_watermark']): ?>
        .admit-card::before {
            content: '<?php echo addslashes($cardConfig['watermark_text'] ?? 'PROVISIONAL'); ?>';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-35deg);
            font-size: 7rem;
            font-weight: 900;
            color: rgba(0,0,0,0.025);
            z-index: 0;
            pointer-events: none;
            white-space: nowrap;
            letter-spacing: 8px;
        }
        <?php endif; ?>

        /* ─── TOP Accent Bar ───────────────────────────── */
        .accent-bar {
            height: 5px;
            background: linear-gradient(90deg, <?php echo $headerBg; ?> 0%, <?php echo $primaryColor; ?> 100%);
        }

        /* ─── Header ───────────────────────────────────── */
        .header {
            background: <?php echo $headerBg; ?>;
            color: #fff;
            padding: 0 40px;
            display: flex;
            justify-content: space-between;
            align-items: stretch;
            min-height: 90px;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 18px;
            padding: 20px 0;
        }

        .logo-wrap {
            width: 58px;
            height: 58px;
            border-radius: 50%;
            background: rgba(255,255,255,0.12);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            border: 2px solid rgba(255,255,255,0.25);
        }
        .logo-wrap img { width: 54px; height: 54px; object-fit: contain; }
        .logo-wrap i { font-size: 1.5rem; color: rgba(255,255,255,0.9); }

        .inst-text h1 {
            margin: 0;
            font-size: 1.3rem;
            font-weight: 800;
            letter-spacing: -0.3px;
            line-height: 1.2;
        }
        .inst-text p {
            margin: 3px 0 0;
            font-size: 0.78rem;
            opacity: 0.65;
            font-weight: 400;
        }

        .header-divider {
            width: 1px;
            background: rgba(255,255,255,0.15);
            margin: 16px 30px;
        }

        .header-right {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: flex-end;
            padding: 20px 0;
        }
        .card-label {
            font-size: 0.68rem;
            letter-spacing: 4px;
            text-transform: uppercase;
            opacity: 0.6;
            font-weight: 600;
            margin-bottom: 4px;
        }
        .card-title-text {
            font-size: 1.6rem;
            font-weight: 900;
            letter-spacing: 3px;
            text-transform: uppercase;
            line-height: 1;
        }
        .card-session {
            margin-top: 6px;
            font-size: 0.75rem;
            opacity: 0.6;
            font-weight: 500;
        }

        /* ─── Sub-header (ref + date strip) ───────────── */
        .subheader {
            background: <?php echo $primaryColor; ?>;
            padding: 8px 40px;
            display: flex;
            gap: 40px;
            align-items: center;
        }
        .subheader-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #fff;
        }
        .subheader-item .sh-label {
            font-size: 0.65rem;
            letter-spacing: 2px;
            text-transform: uppercase;
            opacity: 0.75;
            font-weight: 600;
        }
        .subheader-item .sh-value {
            font-size: 0.9rem;
            font-weight: 800;
            letter-spacing: 1px;
        }
        .sh-sep { color: rgba(255,255,255,0.3); font-size: 1.2rem; }

        /* ─── Body ─────────────────────────────────────── */
        .card-body {
            display: grid;
            grid-template-columns: 1fr 210px;
            gap: 0;
            position: relative;
            z-index: 1;
        }

        /* ─── Info Section ─────────────────────────────── */
        .info-section {
            padding: 30px 35px;
            border-right: 1px solid #e2e8f0;
        }

        .section-label {
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 3px;
            color: <?php echo $primaryColor; ?>;
            font-weight: 700;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .section-label::after {
            content: '';
            flex: 1;
            height: 1px;
            background: linear-spacing;
            background: #e2e8f0;
        }

        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
        }

        .detail-row {
            padding: 12px 0;
            border-bottom: 1px dashed #e2e8f0;
        }
        .detail-row:last-child { border-bottom: none; }
        .detail-row.full-width {
            grid-column: 1 / -1;
        }
        .detail-row .d-label {
            font-size: 0.6rem;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: #94a3b8;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .detail-row .d-value {
            font-size: 1rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.3;
        }
        .detail-row .d-value.highlight {
            color: <?php echo $primaryColor; ?>;
            font-size: 1.05rem;
        }

        /* ─── Photo & Right Panel ───────────────────────── */
        .photo-panel {
            padding: 25px 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 14px;
            background: #f8fafc;
        }

        .photo-frame {
            width: 155px;
            height: 185px;
            border: 3px solid <?php echo $headerBg; ?>;
            border-radius: 6px;
            overflow: hidden;
            background: #e2e8f0;
            position: relative;
        }
        .photo-frame img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .photo-placeholder-inner {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            gap: 8px;
        }
        .photo-placeholder-inner i { font-size: 2.5rem; }
        .photo-placeholder-inner span { font-size: 0.65rem; text-transform: uppercase; letter-spacing: 1px; }

        .photo-caption {
            font-size: 0.6rem;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: #64748b;
            font-weight: 600;
            text-align: center;
        }

        .status-badge {
            background: <?php echo $primaryColor; ?>18;
            color: <?php echo $primaryColor; ?>;
            border: 1.5px solid <?php echo $primaryColor; ?>40;
            border-radius: 4px;
            padding: 5px 14px;
            font-size: 0.75rem;
            font-weight: 800;
            letter-spacing: 2px;
            text-transform: uppercase;
            text-align: center;
            width: 100%;
        }

        <?php if (!empty($cardConfig['show_qr']) && $cardConfig['show_qr']): ?>
        .qr-box {
            width: 80px;
            height: 80px;
            border: 1.5px solid #e2e8f0;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
        }
        .qr-box i { font-size: 2.2rem; color: #cbd5e1; }
        <?php endif; ?>

        /* ─── Footer ───────────────────────────────────── */
        .card-footer {
            border-top: 2px solid #e2e8f0;
            padding: 20px 35px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            background: #fff;
            position: relative;
            z-index: 1;
        }

        .instructions-section h4 {
            margin: 0 0 8px;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: <?php echo $primaryColor; ?>;
            font-weight: 700;
        }
        .instructions-section ul {
            margin: 0;
            padding-left: 14px;
            font-size: 0.68rem;
            color: #64748b;
            line-height: 1.7;
            max-width: 400px;
        }

        .signatures-section {
            display: flex;
            gap: 50px;
        }
        .sig-block {
            text-align: center;
        }
        .sig-line {
            width: 130px;
            border-top: 1.5px solid #94a3b8;
            padding-top: 8px;
            font-size: 0.6rem;
            color: #64748b;
            font-weight: 700;
            letter-spacing: 1.5px;
            text-transform: uppercase;
        }
        .sig-space { height: 36px; }

        /* ─── Bottom accent bar ────────────────────────── */
        .bottom-bar {
            height: 4px;
            background: linear-gradient(90deg, <?php echo $primaryColor; ?> 0%, <?php echo $headerBg; ?> 100%);
        }

        /* ─── Print ────────────────────────────────────── */
        @media print {
            body { background: white; padding: 0; margin: 0; }
            .print-btn { display: none !important; }
            .admit-card { box-shadow: none; width: 100%; border-radius: 0; }
        }
    </style>
    <?php include '../includes/favicons.php'; ?>
</head>
<body>

<button class="print-btn" id="printAdmitCardBtn">
    <i class="fas fa-print"></i> Print Admit Card
</button>

<div class="admit-card">

    <!-- Top accent bar -->
    <div class="accent-bar"></div>

    <!-- Header -->
    <div class="header">
        <div class="header-left">
            <?php if (!empty($cardConfig['show_logo']) && $cardConfig['show_logo']): ?>
            <div class="logo-wrap">
                <?php if ($logoSrc): ?>
                    <img src="<?php echo $logoSrc; ?>" alt="Logo" data-show-next-on-error="flex">
                    <i class="fas fa-graduation-cap" style="display:none;"></i>
                <?php else: ?>
                    <i class="fas fa-graduation-cap"></i>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="inst-text">
                <h1><?php echo htmlspecialchars($data['institution_name']); ?></h1>
                <p><?php echo htmlspecialchars($data['address'] ?: 'Academic Portal'); ?></p>
            </div>
        </div>
        <div class="header-divider"></div>
        <div class="header-right">
            <div class="card-label">Official Document</div>
            <div class="card-title-text"><?php echo htmlspecialchars($cardConfig['card_title'] ?? 'ADMIT CARD'); ?></div>
            <div class="card-session">
                <?php echo htmlspecialchars($cardConfig['subtitle'] ?? 'Registration Session'); ?>:
                <strong><?php echo $sessionName; ?></strong>
            </div>
        </div>
    </div>

    <!-- Sub-header strip -->
    <div class="subheader">
        <div class="subheader-item">
            <i class="fas fa-hashtag" style="opacity:0.6; font-size:0.75rem;"></i>
            <div>
                <div class="sh-label">Reference ID</div>
                <div class="sh-value"><?php echo $refDisplay; ?></div>
            </div>
        </div>
        <div class="sh-sep">|</div>
        <div class="subheader-item">
            <i class="fas fa-calendar-alt" style="opacity:0.6; font-size:0.75rem;"></i>
            <div>
                <div class="sh-label">Date of Issue</div>
                <div class="sh-value"><?php echo $issueDate; ?></div>
            </div>
        </div>
        <div class="sh-sep">|</div>
        <div class="subheader-item">
            <i class="fas fa-circle-dot" style="opacity:0.6; font-size:0.75rem;"></i>
            <div>
                <div class="sh-label">Status</div>
                <div class="sh-value"><?php echo htmlspecialchars($cardConfig['provisional_text'] ?? 'PROVISIONAL'); ?></div>
            </div>
        </div>
    </div>

    <!-- Body -->
    <div class="card-body">

        <!-- Info Left -->
        <div class="info-section">
            <div class="section-label">Applicant Information</div>

            <div class="details-grid">

                <div class="detail-row full-width">
                    <div class="d-label"><?php echo htmlspecialchars($cardConfig['label_name'] ?? 'Full Name'); ?></div>
                    <div class="d-value highlight"><?php echo htmlspecialchars($studentName); ?></div>
                </div>

                <div class="detail-row">
                    <div class="d-label"><?php echo htmlspecialchars($cardConfig['label_father'] ?? 'Father Name'); ?></div>
                    <div class="d-value"><?php echo htmlspecialchars($fatherName); ?></div>
                </div>

                <div class="detail-row">
                    <div class="d-label"><?php echo htmlspecialchars($cardConfig['label_phone'] ?? 'Contact Number'); ?></div>
                    <div class="d-value"><?php echo htmlspecialchars($phone); ?></div>
                </div>

                <?php if ($cnic !== 'N/A'): ?>
                <div class="detail-row">
                    <div class="d-label">CNIC / B-Form No.</div>
                    <div class="d-value"><?php echo htmlspecialchars($cnic); ?></div>
                </div>
                <?php endif; ?>

                <?php if ($dob !== 'N/A'): ?>
                <div class="detail-row">
                    <div class="d-label">Date of Birth</div>
                    <div class="d-value"><?php echo htmlspecialchars($dob); ?></div>
                </div>
                <?php endif; ?>

                <div class="detail-row full-width">
                    <div class="d-label"><?php echo htmlspecialchars($cardConfig['label_course'] ?? 'Course / Program'); ?></div>
                    <div class="d-value"><?php echo htmlspecialchars($course); ?></div>
                </div>

            </div>
        </div>

        <!-- Photo Right Panel -->
        <div class="photo-panel">
            <?php if (!empty($cardConfig['show_photo']) && $cardConfig['show_photo']): ?>
            <div class="photo-frame">
                <?php if ($photoPath): ?>
                    <img src="<?php echo $photoPath; ?>" alt="Student Photo" data-show-next-on-error="flex">
                    <div class="photo-placeholder-inner" style="display:none;">
                        <i class="fas fa-user"></i>
                        <span>Photo</span>
                    </div>
                <?php else: ?>
                    <div class="photo-placeholder-inner">
                        <i class="fas fa-user"></i>
                        <span>Photo</span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="photo-caption">Applicant Photo</div>
            <?php endif; ?>

            <div class="status-badge">
                <?php echo htmlspecialchars($cardConfig['provisional_text'] ?? 'PROVISIONAL'); ?>
            </div>

            <?php if (!empty($cardConfig['show_qr']) && $cardConfig['show_qr']): ?>
            <div class="qr-box">
                <?php 
                $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
                $rawHost = $_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
                $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', $rawHost);
                $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
                $currentUrl = $protocol . "://" . $host . $scriptDir . "/verify/" . urlencode($refId);
                $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($currentUrl); // nosemgrep
                ?>
                <img src="<?php echo htmlspecialchars($qrUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="QR Code" style="width: 100%; height: 100%; padding: 5px;">
            </div>
            <div class="photo-caption">Scan to Verify</div>
            <?php endif; ?>
        </div>

    </div><!-- /.card-body -->

    <!-- Footer -->
    <div class="card-footer">
        <div class="instructions-section">
            <h4><i class="fas fa-circle-info" style="margin-right:5px;"></i> Instructions for Applicant</h4>
            <ul>
                <?php 
                $instructions = $cardConfig['instructions'] ?? '<li>This admit card is provisional and subject to document verification.</li><li>Bring a printed copy during all visits to the institution.</li><li>The Reference ID is required for all future correspondence.</li>';
                // Sanitize HTML but allow basic formatting tags
                echo strip_tags($instructions, '<li><ul><ol><br><b><strong><i>'); 
                ?>
            </ul>
        </div>
        <div class="signatures-section">
            <div class="sig-block">
                <div class="sig-space"></div>
                <div class="sig-line">Applicant Signature</div>
            </div>
            <div class="sig-block">
                <div class="sig-space"></div>
                <div class="sig-line"><?php echo htmlspecialchars($cardConfig['signature_label'] ?? 'Issuing Authority'); ?></div>
            </div>
        </div>
    </div>

    <!-- Bottom accent bar -->
    <div class="bottom-bar"></div>

</div><!-- /.admit-card -->

<script>
    document.getElementById('printAdmitCardBtn')?.addEventListener('click', () => window.print());
    document.querySelectorAll('img[data-show-next-on-error]').forEach(img => {
        img.addEventListener('error', () => {
            img.style.display = 'none';
            if (img.nextElementSibling) {
                img.nextElementSibling.style.display = img.dataset.showNextOnError;
            }
        });
    });
</script>
</body>
</html>
