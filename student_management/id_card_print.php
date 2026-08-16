<?php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/app_context.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

if (!checkPermission('id_card_builder')) {
    http_response_code(403);
    die("Access denied.");
}

$isSample = (isset($_GET['sample']) && (int)$_GET['sample'] === 1) || (isset($_POST['ids']) && $_POST['ids'] === 'sample');

if (!$isSample) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        die("Invalid request method.");
    }

    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        die("Invalid security token.");
    }

    if (empty($_POST['ids'])) die("No student IDs provided.");
}

$configRes = $conn->prepare("SELECT * FROM id_card_configs WHERE institution_id = ?");
$configRes->bind_param("i", $inst_id);
$configRes->execute();
$config = $configRes->get_result()->fetch_assoc();
if (!$config) die("ID Card not configured.");

if ($isSample) {
    // Check if we have at least one real student to use realistic demo data
    $sampleStmt = $conn->prepare("SELECT s.*, d.name as dept_name, t.name as tech_name, asess.name as session_name FROM students s LEFT JOIN departments d ON s.department_id = d.id LEFT JOIN technologies t ON s.technology_id = t.id LEFT JOIN academic_sessions asess ON s.session_id = asess.id WHERE s.institution_id = ? LIMIT 1");
    $sampleStmt->bind_param("i", $inst_id);
    $sampleStmt->execute();
    $sampleStudent = $sampleStmt->get_result()->fetch_assoc();
    if ($sampleStudent) {
        $students = [$sampleStudent];
    } else {
        $students = [[
            'id' => 1,
            'name' => 'Muhammad Ali',
            'roll_no' => '2026-CS-101',
            'dept_name' => 'Comp. Science',
            'tech_name' => 'BSCS',
            'session_name' => '2025-2026',
            'blood_group' => 'O+',
            'phone' => '+92-300-1234567',
            'photo' => '',
            'created_at' => date('Y-m-d')
        ]];
    }
} else {
    $ids = array_values(array_map('intval', array_filter(explode(',', $_POST['ids']), 'is_numeric')));
    if (empty($ids)) die("Invalid IDs.");

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT s.*, d.name as dept_name, t.name as tech_name, asess.name as session_name FROM students s LEFT JOIN departments d ON s.department_id = d.id LEFT JOIN technologies t ON s.technology_id = t.id LEFT JOIN academic_sessions asess ON s.session_id = asess.id WHERE s.id IN ($placeholders) AND s.institution_id = ?"; // nosemgrep
    $stmt = $conn->prepare($sql); // nosemgrep
    $types = str_repeat('i', count($ids)) . 'i';
    $params = array_merge($ids, [$inst_id]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    if (empty($students)) die("No records found.");
}

function b64img($path) {
    if (empty($path) || !file_exists($path)) return '';
    $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $data = @file_get_contents($path);
    if (!$data) return '';
    $mime = $ext === 'png' ? 'image/png' : ($ext === 'gif' ? 'image/gif' : 'image/jpeg');
    return 'data:' . $mime . ';base64,' . base64_encode($data);
}

require_once(__DIR__ . '/../includes/phpqrcode.php');

function qrBase64($data) {
    if (empty($data)) return '';
    ob_start();
    QRcode::png((string)$data, null, QR_ECLEVEL_L, 4, 1);
    $imageData = ob_get_clean();
    if (!$imageData) return '';
    return 'data:image/png;base64,' . base64_encode($imageData);
}

$hdr_bg  = $config['header_bg_color']   ?? '#1a2e6e';
$hdr_txt = $config['header_text_color'] ?? '#ffffff';
$acc     = $config['accent_color']      ?? '#1a2e6e';
$card_bg = $config['card_bg_color']     ?? '#f0f4f8';
$ftr_bg  = $config['footer_bg_color']   ?? $hdr_bg;
$ftr_txt = $config['footer_text_color'] ?? $hdr_txt;
$b_show  = (bool)($config['show_border'] ?? false);
$b_color = $config['border_color']      ?? '#000000';
$sig_h   = $config['signature_height']  ?? 30;
$l_bg    = $config['logo_bg_color']      ?? '#ffffff';
$l_bg_s  = (bool)($config['show_logo_bg'] ?? true);
$b_terms = $config['back_terms'] ?? '';
$b_footer = $config['back_footer_text'] ?? 'Scannable Security Card';
$show_b_blood = (bool)($config['show_back_blood'] ?? true);
$show_b_sess  = (bool)($config['show_back_session'] ?? true);
$show_b_dates = (bool)($config['show_back_dates'] ?? true);
$show_b_addr  = (bool)($config['show_back_address'] ?? true);
$show_b_phone = (bool)($config['show_back_phone'] ?? true);
$show_b_fees  = (isset($config['show_back_fees']) && (int)$config['show_back_fees'] === 1);
$exp_m        = (int)($config['expiry_months'] ?? 24);
$fee_filter   = $_POST['fee_filter'] ?? '';
$b_ftr_bg     = $config['back_footer_bg_color'] ?? $hdr_bg;
$b_ftr_tx     = $config['back_footer_text_color'] ?? $hdr_txt;

$l_style      = $config['logo_style'] ?? 'normal';
$main_logo_p  = !empty($institution['logo_path']) ? '../' . $institution['logo_path'] : '';
$small_logo_p = !empty($institution['logo_small_path']) ? '../' . $institution['logo_small_path'] : $main_logo_p;
$logo_to_use  = ($l_style === 'small') ? $small_logo_p : $main_logo_p;

$logo_b64 = b64img($logo_to_use);
$sig_b64  = b64img(!empty($config['signature_path']) ? '../' . $config['signature_path'] : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ID Cards | ScholarAims</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800;900&family=Raleway:wght@400;600;700;800;900&family=Nunito+Sans:wght@300;400;600;700;800&family=Dancing+Script:wght@700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style nonce="<?= CSP_NONCE ?>">
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Nunito Sans', sans-serif; background: #dde3ef; -webkit-print-color-adjust: exact; print-color-adjust: exact; }

/* ── Toolbar ── */
.toolbar {
    position: sticky; top: 0; z-index: 1000;
    background: #fff; border-bottom: 1px solid #d6dce8; height: 54px;
    padding: 0 28px; display: flex; align-items: center; justify-content: space-between;
}
.tbar-l { display: flex; align-items: center; gap: 10px; font-weight: 700; color: #1e293b; font-size: .92rem; }
.tbar-l i { color: <?= $hdr_bg ?>; font-size: 1.2rem; }
.tbar-l small { font-weight: 400; color: #94a3b8; }
.default-institution-icon { font-size: 2rem; color: <?= $hdr_bg ?>; }
.qr-fallback-icon, .is-hidden { display: none !important; }
.sig-inner { height: <?= (int)$sig_h ?>px; display: flex; align-items: flex-end; justify-content: center; }
.sig-img { height: 100%; object-fit: contain; }
.back-address-row { margin-top: 5px; }
.fee-status-row { margin-top: 5px; display: flex; align-items: center; gap: 5px; }
.fee-status-label { font-size: 0.72rem; }
.fee-payable-note { font-size: 0.65rem; color: #64748b; font-style: italic; }
.back-contact-wrap { text-align: right; width: 100%; }
.btn-print {
    background: <?= $hdr_bg ?>; color: #fff; border: none; cursor: pointer;
    padding: 9px 22px; border-radius: 8px; font-weight: 700; font-size: .82rem;
    display: flex; align-items: center; gap: 7px;
}
.btn-print:hover { opacity: .85; }

.canvas { padding: 36px 20px 80px; display: flex; justify-content: center; }
.id-grid { display: grid; grid-template-columns: repeat(auto-fill, 480px); gap: 32px; justify-content: center; }

/* ── CARD SHELL ──
   Reference card ratio ≈ 1.55:1 → 480 × 310px on screen
   At print: 85.6mm × 54mm (CR-80)
*/
.id-card {
    width: 480px; height: 320px;
    background: <?= $card_bg ?>;
    border-radius: 18px;
    overflow: hidden;
    display: flex; flex-direction: column;
    box-shadow: 0 20px 60px rgba(0,0,0,.14);
    position: relative;
    <?php if ($b_show): ?>
    border: .1px <?= $b_color ?> solid !important;
    <?php endif; ?>
}

/* ── 1. HEADER ── dark band, logo left + text, NO QR */
.card-head {
    height: 82px; flex-shrink: 0;
    background: <?= $hdr_bg ?>;
    padding: 0 20px;
    display: flex; align-items: center; gap: 16px;
}
.head-logo {
    width: 60px; height: 60px; border-radius: 12px;
    <?php if ($l_bg_s): ?>
    background: <?= $l_bg ?>; padding: 5px;
    box-shadow: 0 4px 12px rgba(0,0,0,.2);
    <?php else: ?>
    background: transparent; padding: 0; box-shadow: none;
    <?php endif; ?>
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0; overflow: hidden;
}
.head-logo img { width: 100%; height: 100%; object-fit: contain; }
.head-text {}
/* Serif font for institution name — matching reference exactly */
.head-inst  { font-family: 'Playfair Display', serif; font-size: 1.35rem; font-weight: 700; color: <?= $hdr_txt ?>; line-height: 1.1; letter-spacing: .01em; }
.head-sub   { font-family: 'Nunito Sans', sans-serif; font-size: .7rem; font-weight: 600; color: <?= $hdr_txt ?>; opacity: 0.8; letter-spacing: .06em; text-transform: uppercase; margin-top: 5px; }

/* ── 2. BODY ── white/light area */
.card-body {
    flex: 1;
    padding: 20px 20px 0 20px;
    display: flex; gap: 16px;
    position: relative; overflow: hidden;
}

/* Watermark logo in center of body */
.watermark {
    position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);
    width: 160px; height: 160px; opacity: .2; pointer-events: none;
}
.watermark img { width: 100%; height: 100%; object-fit: contain; }

/* Col A: Photo */
.col-photo {
    flex-shrink: 0;
    display: flex; flex-direction: column; align-items: center; gap: 7px;
    z-index: 1; width: 100px;
}
.photo-frame {
    width: 96px; height: 116px;
    border-radius: 10px; overflow: hidden;
    border: 3px solid <?= $hdr_bg ?>;
    background: #dce4f0;
    display: flex; align-items: center; justify-content: center;
}
.photo-frame img { width: 100%; height: 100%; object-fit: cover; display: block; }
.photo-frame i { font-size: 2.5rem; color: #94a3b8; }
.active-chip {
    background: <?= $hdr_bg ?>; color: #fff;
    font-size: .46rem; font-weight: 800; letter-spacing: .08em;
    text-transform: uppercase; padding: 4px 14px; border-radius: 20px;
}

/* Col B: Info */
.col-info {
    flex: 1; z-index: 1; padding-top: 0;
}
.info-name {
    /* Raleway ExtraBold matching the wide geometric uppercase in reference */
    font-family: 'Raleway', sans-serif;
    font-size: .9rem; font-weight: 700; color: #0f172a;
    letter-spacing: .04em; text-transform: uppercase;
    margin-bottom: 12px; line-height: 1;
}
.info-row {
    display: flex; align-items: baseline; margin-bottom: 7px; font-size: .75rem;
}
.info-lbl { font-family: 'Nunito Sans', sans-serif; color: <?= $acc ?>; font-weight: 400; width: 100px; flex-shrink: 0; }
.info-val { font-family: 'Nunito Sans', sans-serif; color: #0f172a; font-weight: 700; font-size: .82rem; }

/* Col C: QR + Signature */
.col-right {
    flex-shrink: 0; width: 100px; z-index: 1;
    display: flex; flex-direction: column; align-items: flex-end; justify-content: space-between;
    padding-bottom: 10px;
}
.qr-wrap {
    width: 100px; height: 100px;
    background: #fff; border-radius: 12px; padding: 5px;
    border: 1.5px solid #dde3ef;
    box-shadow: 0 4px 12px rgba(0,0,0,.08);
    overflow: hidden; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
}
.qr-wrap img { width: 100% !important; height: 100% !important; object-fit: contain; display: block; }
.qr-wrap i { font-size: 2rem; color: #cbd5e1; }
.sig-area { text-align: center; padding-bottom: 2px; }
.sig-text { font-family: 'Dancing Script', cursive; font-size: 1.1rem; color: #334155; }
.sig-line { width: 80px; height: 1px; background: #94a3b8; margin-left: auto; margin-top: 2px; }

/* ── 3. FOOTER ── dark band with address centered */
.card-foot {
    height: 25px; flex-shrink: 0;
    background: <?= $ftr_bg ?>;
    padding: 0 20px;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
}
.foot-address {
    font-size: .52rem; font-weight: 600; color: <?= $ftr_txt ?>;
    text-align: center; letter-spacing: .02em; line-height: 1.3;
}
.foot-address small {
    display: block; font-size: .44rem; font-weight: 400; color: rgba(255,255,255,.6); margin-top: 1px;
}

/* Principal/Controller moved into sig area */
.sig-area { text-align: center; width: 100px; display: flex; flex-direction: column; align-items: center; }
.sig-auth-label {
    font-size: .57rem;
    font-weight: 800;
    color: #334155;
    text-transform: uppercase;
    letter-spacing: .1rem;
    margin-top: 4px;
    line-height: 1.1;
}
.sig-text { font-family: 'Dancing Script', cursive; font-size: 1.1rem; color: #334155; line-height: 1; }
.sig-line { width: 80px; height: 1.5px; background: #94a3b8; margin: 2px auto; }

/* ── 4. BACK SIDE ── */
.id-card-back {
    width: 480px; height: 320px;
    background: #ffffff;
    border-radius: 18px;
    overflow: hidden;
    display: flex; flex-direction: column;
    box-shadow: 0 20px 60px rgba(0,0,0,.14);
    position: relative;
    padding: 24px;
    <?php if ($b_show): ?>
    border: .1px <?= $b_color ?> solid !important;
    <?php endif; ?>
}
.back-hdr { font-size: 1rem; font-weight: 800; color: <?= $hdr_bg ?>; border-bottom: 2px solid <?= $hdr_bg ?>; padding-bottom: 6px; margin-bottom: 8px; text-transform: uppercase; font-family: 'Raleway', sans-serif; }
.back-terms { font-size: 0.8rem; color: #475569; line-height: 1.6; white-space: pre-line; flex-grow: 1; font-family: 'Nunito Sans', sans-serif; }
.back-info-box { margin: 5px 0; display: flex; flex-direction: column; gap: 3px; }
.back-info-row { font-size: 0.72rem; color: #334155; }
.back-info-lbl { font-weight: 700; color: <?= $acc ?>; }
.back-flex { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 8px; padding-top: 8px; border-top: 1px solid #e2e8f0; }
.back-blood-lbl { font-size: 0.65rem; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.05em; }
.back-blood-val { font-size: 1.1rem; font-weight: 800; color: #dc2626; }
.back-phone-val { font-size: 1.1rem; font-weight: 700; color: <?= $hdr_bg ?>; }
.back-foot { 
    height: 30px; background: <?= $b_ftr_bg ?>; 
    margin: auto -24px -24px -24px; padding: 0 24px;
    display: flex; align-items: center; justify-content: center; flex-shrink: 0; 
    border-bottom-left-radius: 14px; border-bottom-right-radius: 14px;
}
.back-foot-text { font-size: 0.65rem; color: <?= $b_ftr_tx ?>; letter-spacing: 0.15em; font-weight: 700; text-transform: uppercase; }
.back-watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 140px; opacity: 0.05; pointer-events: none; }

@media print {
    @page {
        size: A4 portrait;
        margin: 5mm;
    }

    body { background: #fff; }
    .toolbar { display: none !important; }

    .canvas {
        padding: 0;
        display: block;
    }

    .id-grid {
        display: flex;
        flex-direction: column;
        gap: 2mm;
        align-items: center;
        width: 100%;
    }

    /* ── THE TRICK ──
       scale(0.68) → card renders at ~326×217px ≈ 86mm × 57mm
       → fits TWO cards side-by-side on A4 portrait comfortably.
    */
    .id-card, .id-card-back {
        width: 480px !important;
        height: 320px !important;
        transform: scale(0.68);
        transform-origin: top left;
        /* visual width = 326.4px, height = 217.6px */
        margin-right:  calc(480px * 0.68 - 480px); /* -153.6px */
        margin-bottom: calc(320px * 0.68 - 320px); /* -102.4px */
        border-radius: 14px !important;
        box-shadow: none !important;
        border: .1px #1e293b solid !important;
        page-break-inside: avoid;
        break-inside: avoid;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .card-bundle {
        display: flex;
        gap: 1mm;
        page-break-inside: avoid;
        break-inside: avoid;
        margin-bottom: 2mm;
        justify-content: center;
    }
}
</style>
</head>
<body>

<div class="toolbar">
    <div class="tbar-l">
        <i class="fas fa-id-card"></i>
        ID Card Batch Preview
        <small>&nbsp;—&nbsp;<?= (int)count($students) ?> student<?= count($students) > 1 ? 's' : '' // nosemgrep ?></small>
    </div>
    <button class="btn-print" id="btnPrintIdCards">
        <i class="fas fa-print"></i> Print Cards
    </button>
</div>

<div class="canvas">
<div class="id-grid">
<?php foreach ($students as $s):
    $img_file = !empty($s['student_image']) ? basename($s['student_image']) : '';
    $photo_path = !empty($img_file) && $img_file !== 'student_default.png' && file_exists('../registration-portal/uploads/' . $img_file) 
        ? '../registration-portal/uploads/' . $img_file 
        : 'assets/img/student_default.png';
    $photo_data = b64img($photo_path);
?>
<div class="card-bundle">
<div class="id-card">

    <!-- ① Header Band -->
    <div class="card-head">
        <?php if ($config['show_logo']): ?>
        <div class="head-logo">
            <?php if ($logo_b64): ?>
                <img src="<?= $logo_b64 ?>" alt="Logo">
            <?php else: ?>
                <i class="fas fa-university default-institution-icon"></i>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="head-text">
            <div class="head-inst"><?= htmlspecialchars($institution['institution_name']) ?></div>
            <div class="head-sub"><?= htmlspecialchars($config['card_title'] ?? 'Student ID Card (Verified)') ?></div>
        </div>
    </div>

    <!-- ② Body -->
    <div class="card-body">

        <!-- Watermark -->
        <?php if ($logo_b64 && $config['show_logo']): ?>
        <div class="watermark">
            <img src="<?= $logo_b64 ?>" alt="">
        </div>
        <?php endif; ?>

        <!-- Photo column -->
        <?php if ($config['show_photo']): ?>
        <div class="col-photo">
            <div class="photo-frame">
                <?php if ($photo_data): ?>
                    <img src="<?= htmlspecialchars($photo_data, ENT_QUOTES, 'UTF-8') ?>" alt="">
                <?php else: ?>
                    <i class="fas fa-user"></i>
                <?php endif; ?>
            </div>
            <span class="active-chip">Active</span>
        </div>
        <?php endif; ?>

        <!-- Info column -->
        <div class="col-info">
            <div class="info-name"><?= htmlspecialchars($s['name']) ?></div>

            <?php if ($config['show_roll']): ?>
            <div class="info-row">
                <span class="info-lbl">Enrollment No</span>
                <span class="info-val"><?= htmlspecialchars($s['roll_no'] ?: '—') ?></span>
            </div>
            <?php endif; ?>

            <?php if ($config['show_department']): ?>
            <div class="info-row">
                <span class="info-lbl">Department</span>
                <span class="info-val"><?= htmlspecialchars($s['dept_name'] ?? 'N/A') ?></span>
            </div>
            <?php endif; ?>

            <?php if ($config['show_program']): ?>
            <div class="info-row">
                <span class="info-lbl">Program</span>
                <span class="info-val"><?= htmlspecialchars($s['tech_name'] ?? 'N/A') ?></span>
            </div>
            <?php endif; ?>

            <div class="info-row">
                <span class="info-lbl">Class/Year</span>
                <span class="info-val"><?= htmlspecialchars($s['class_name'] ?? 'N/A') ?></span>
            </div>
        </div>

        <!-- QR + Signature -->
        <?php if ($config['show_qr']): 
            $qr_b64 = qrBase64($s['roll_no'] ?: $s['id']);
        ?>
        <div class="col-right">
            <div class="qr-wrap">
                <?php if (!empty($qr_b64)): ?>
                    <img src="<?= $qr_b64 ?>" class="js-qr-img" alt="QR">
                <?php else: ?>
                    <i class="fas fa-qrcode"></i>
                <?php endif; ?>
            </div>
            <div class="sig-area">
                <div class="sig-inner">
                    <?php if ($sig_b64): ?>
                        <img src="<?= $sig_b64 ?>" class="sig-img">
                    <?php else: ?>
                        <div class="sig-text">Signature.</div>
                    <?php endif; ?>
                </div>
                <div class="sig-line"></div>
                <!-- Principal/Controller BELOW signature line -->
                <div class="sig-auth-label"><?= htmlspecialchars($config['signature_label']) ?></div>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <!-- ③ Footer — address centered full width -->
    <div class="card-foot">
        <div class="foot-address">
            <?php
                // Use footer_text as address; fallback to institution_name
                $addr = !empty($config['footer_text'])
                    ? $config['footer_text']
                    : htmlspecialchars($institution['institution_name']);
            ?>
            <?= htmlspecialchars($addr) ?>
        </div>
    </div>

</div>

<!-- Back Side -->
<div class="id-card-back">
    <h4 class="back-hdr">Important Instructions</h4>
    <div class="back-terms"><?= htmlspecialchars($b_terms) ?></div>

    <div class="back-info-box">
        <?php if ($show_b_sess): ?>
            <div class="back-info-row"><span class="back-info-lbl">Academic Session:</span> <?= htmlspecialchars($s['session_name'] ?? 'N/A') ?></div>
        <?php endif; ?>
        
        <?php if ($show_b_dates): ?>
            <div class="back-info-row"><span class="back-info-lbl">Issued:</span> <?= htmlspecialchars(date('M d, Y', strtotime($s['created_at'])), ENT_QUOTES, 'UTF-8') ?> | <span class="back-info-lbl">Expires:</span> <?= htmlspecialchars(date('M d, Y', strtotime($s['created_at'] . " + $exp_m months")), ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($show_b_addr): ?>
            <div class="back-info-row back-address-row"><span class="back-info-lbl">Resident Address:</span> <?= htmlspecialchars($s['address'] ?? 'N/A') ?></div>
        <?php endif; ?>
    </div>

    <?php 
    if ($show_b_fees): 
        // Real logic for fee status (can be filtered by specific fee title)
        $fSql = "SELECT SUM(total_amount - IFNULL(discount_amount, 0)) as total_payable, SUM(paid_amount) as total_paid
                 FROM fee_invoices WHERE student_id = ? AND institution_id = ?";
        
        if (!empty($fee_filter)) {
            $fSql .= " AND title = ?";
        }

        $fStmt = $conn->prepare($fSql);
        if (!empty($fee_filter)) {
            $fStmt->bind_param("iis", $s['id'], $inst_id, $fee_filter);
        } else {
            $fStmt->bind_param("ii", $s['id'], $inst_id);
        }
        $fStmt->execute();
        $fees = $fStmt->get_result()->fetch_assoc();
        
        $payable = (float)($fees['total_payable'] ?? 0);
        $paid    = (float)($fees['total_paid'] ?? 0);
        
        $fLabel = "Unpaid"; $fClass = "f-unpaid";
        if ($payable <= 0) {
            $fLabel = "N/A"; $fClass = "f-paid";
        } elseif ($paid >= $payable) {
            $fLabel = "Full Paid"; $fClass = "f-paid";
        } elseif ($paid > 0) {
            $fLabel = "Partial"; $fClass = "f-partial";
        }
    ?>
    <style nonce="<?= CSP_NONCE ?>">
        .f-badge { display:inline-block; font-size: 0.65rem; font-weight: 800; padding: 2px 8px; border-radius: 4px; text-transform: uppercase; letter-spacing: 0.05em; margin-left: 5px; }
        .f-paid { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .f-partial { background: #fff7ed; color: #9a3412; border: 1px solid #fed7aa; }
        .f-unpaid { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
    </style>
    <div class="fee-status-row">
        <span class="back-info-lbl fee-status-label">Fee Status:</span>
        <span class="f-badge <?= $fClass ?>"><?= $fLabel ?></span>
        <span class="fee-payable-note">(Rs. <?= number_format($payable) ?>)</span>
    </div>
    <?php endif; ?>

    <div class="back-flex">
        <?php if ($show_b_phone): ?>
        <div class="back-contact-wrap">
            <div class="back-blood-lbl">Contact Number</div>
            <div class="back-phone-val"><?= htmlspecialchars($s['phone'] ?: '—') ?></div>
        </div>
        <?php endif; ?>
    </div>

    <div class="back-foot">
        <span class="back-foot-text"><?= htmlspecialchars($b_footer) ?></span>
    </div>

    <?php if ($logo_b64): ?>
        <img src="<?= $logo_b64 ?>" class="back-watermark" alt="">
    <?php endif; ?>
</div>
</div><!-- End bundle -->

<?php endforeach; ?>
</div>
</div>

<script nonce="<?= CSP_NONCE ?>">
window.addEventListener('load', () => {
    // Check if images are loaded or failed
    document.querySelectorAll('img').forEach(img => {
        if (!img.complete || !img.naturalWidth) {
            img.classList.add('is-hidden');
            if (img.nextElementSibling) img.nextElementSibling.classList.remove('qr-fallback-icon', 'is-hidden');
        }
    });
});
document.addEventListener('error', function(e) {
    if (e.target && e.target.tagName === 'IMG' && e.target.classList.contains('js-qr-img')) {
        e.target.classList.add('is-hidden');
        if (e.target.nextElementSibling) e.target.nextElementSibling.classList.remove('qr-fallback-icon', 'is-hidden');
    }
}, true);
document.getElementById('btnPrintIdCards')?.addEventListener('click', () => window.print());
</script>
</body>
</html>
