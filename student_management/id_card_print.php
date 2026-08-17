<?php
/**
 * ScholarAIMS - Student ID Card Print Engine & Document Generator
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from monolithic template into clean Controller + Modular Views.
 */

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/app_context.php');

$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];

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

// Extract Template Design Variables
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
<link rel="stylesheet" href="assets/css/id_card_print.css">
<style nonce="<?= CSP_NONCE ?>">
:root {
    --hdr-bg: <?= $hdr_bg ?>;
    --hdr-txt: <?= $hdr_txt ?>;
    --acc-color: <?= $acc ?>;
    --card-bg: <?= $card_bg ?>;
    --ftr-bg: <?= $ftr_bg ?>;
    --ftr-txt: <?= $ftr_txt ?>;
    --sig-h: <?= (int)$sig_h ?>px;
    --b-ftr-bg: <?= $b_ftr_bg ?>;
    --b-ftr-tx: <?= $b_ftr_tx ?>;
    --l-bg: <?= $l_bg ?>;
}
.head-logo {
    <?php if ($l_bg_s): ?>
    background: var(--l-bg, #ffffff); padding: 5px;
    box-shadow: 0 4px 12px rgba(0,0,0,.2);
    <?php else: ?>
    background: transparent; padding: 0; box-shadow: none;
    <?php endif; ?>
}
<?php if ($b_show): ?>
.id-card, .id-card-back {
    border: .1px <?= $b_color ?> solid !important;
}
<?php endif; ?>
</style>
</head>
<body>

<!-- 1. Print Toolbar Partial -->
<?php require __DIR__ . '/views/students/id_card/print_toolbar.php'; ?>

<!-- 2. Printable ID Card Canvas -->
<div class="canvas">
<div class="id-grid">
<?php foreach ($students as $s): ?>
<div class="card-bundle">
    <!-- Front Side Partial -->
    <?php require __DIR__ . '/views/students/id_card/card_front.php'; ?>

    <!-- Back Side Partial -->
    <?php require __DIR__ . '/views/students/id_card/card_back.php'; ?>
</div><!-- End bundle -->
<?php endforeach; ?>
</div>
</div>

<!-- 3. Print Scripts Partial -->
<?php require __DIR__ . '/views/students/id_card/print_scripts.php'; ?>
</body>
</html>
