<?php
/**
 * ScholarAIMS - Student ID Card Print Engine & Document Generator
 * Refactored Orchestrator Controller (Step 56)
 */

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/IdCardService.php');
require_once('../includes/AttachmentService.php');

$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];

requireLogin($_SERVER['REQUEST_URI'] ?? null);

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

// 1. Fetch Configuration via Service Layer
$config = IdCardService::getIdCardConfig($conn, $inst_id);
if (!$config) die("ID Card not configured.");

// 2. Fetch Student Roster via Service Layer
$ids = [];
if (!$isSample) {
    $ids = array_values(array_map('intval', array_filter(explode(',', $_POST['ids']), 'is_numeric')));
    if (empty($ids)) die("Invalid IDs.");
}

$students = IdCardService::getStudentsForIdCardPrint($conn, $inst_id, $ids, $isSample);
if (empty($students)) die("No records found.");

// 3. Helper Functions for Image & QR Base64 Encoding
function b64img($path) {
    if (empty($path) || !file_exists($path)) return '';
    $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $data = @file_get_contents($path);
    if (!$data) return '';
    $mime = $ext === 'png' ? 'image/png' : ($ext === 'gif' ? 'image/gif' : 'image/jpeg');
    return 'data:' . $mime . ';base64,' . base64_encode($data);
}

require_once(__DIR__ . '/../includes/qr_image_helper.php');

function qrBase64($data) {
    return scholarAimsQrDataUri((string)$data);
}

// 4. Extract Template Design Variables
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
$show_watermark = (bool)($config['show_watermark'] ?? true);
$watermark_size = max(80, min(220, (int)($config['watermark_size'] ?? 145)));
$watermark_opacity = max(1, min(20, (int)($config['watermark_opacity'] ?? 12)));
$card_height = max(320, min(480, (int)($config['card_height'] ?? 358)));
$card_width = max(440, min(600, (int)($config['card_width'] ?? 480)));
$printable_width = 200 * (96 / 25.4);
$printable_height = 287 * (96 / 25.4);
$width_scale = ($printable_width - (1 * 96 / 25.4)) / (2 * $card_width);
$height_scale = ($printable_height - (3 * 96 / 25.4)) / (4 * $card_height);
$card_print_scale = max(0.24, min(0.68, $width_scale * 0.97, $height_scale * 0.97));
$card_print_width = round($card_width * $card_print_scale, 1);
$card_print_height = round($card_height * $card_print_scale, 1);
$card_print_bundle_width = round(($card_print_width * 2) + (1 * 96 / 25.4), 1);
$card_print_margin_right = round(($card_width * $card_print_scale) - $card_width, 1);
$card_print_margin_bottom = round(($card_height * $card_print_scale) - $card_height, 1);
$b_terms = $config['back_terms'] ?? '';
$b_footer = $config['back_footer_text'] ?? 'Scannable Security Card';
$show_b_blood = (bool)($config['show_back_blood'] ?? true);
$show_b_sess  = (bool)($config['show_back_session'] ?? true);
$show_b_dates = (bool)($config['show_back_dates'] ?? true);
$show_b_addr  = (bool)($config['show_back_address'] ?? true);
$show_b_phone = (bool)($config['show_back_phone'] ?? true);
$show_student_phone = (bool)($config['show_student_phone'] ?? $show_b_phone);
$show_parent_phone = (bool)($config['show_parent_phone'] ?? $show_b_phone);
$show_b_fees  = (isset($config['show_back_fees']) && (int)$config['show_back_fees'] === 1);
$exp_m        = (int)($config['expiry_months'] ?? 12);
$fee_filter   = $_POST['fee_filter'] ?? '';
$b_ftr_bg     = $config['back_footer_bg_color'] ?? $hdr_bg;
$b_ftr_tx     = $config['back_footer_text_color'] ?? $hdr_txt;

$l_style      = $config['logo_style'] ?? 'normal';
$main_logo_p  = !empty($institution['logo_path']) ? '../' . $institution['logo_path'] : '';
$small_logo_p = !empty($institution['logo_small_path']) ? '../' . $institution['logo_small_path'] : $main_logo_p;
$logo_to_use  = ($l_style === 'small') ? $small_logo_p : $main_logo_p;
$logo_b64     = b64img($logo_to_use);
$sig_b64      = b64img(!empty($config['signature_path']) ? '../' . $config['signature_path'] : '');
$website_text = trim((string)($config['website_text'] ?? '')) ?: trim((string)($institution['website'] ?? ''));
$college_no_text = trim((string)($config['college_no_text'] ?? '')) ?: trim((string)($institution['phone'] ?? ''));

// 5. Render Layout Shell
require_once(__DIR__ . '/views/students/id_card/id_card_print_layout.php');
