<?php
ob_start();
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function idCardBuilderDeny($message = 'Access denied.', $statusCode = 403) {
    global $isAjax;
    http_response_code($statusCode);
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
    } else {
        echo "<div class='alert alert-danger m-4'>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</div>";
    }
    exit;
}

if (empty($_SESSION['user_id']) || (($_SESSION['role'] ?? '') === 'student')) {
    idCardBuilderDeny('Please sign in with a staff account.', 401);
}

// Security Check
$institution = requireInstitutionApproval($conn);
if (!isModuleEnabled('id_cards', $institution)) {
    header('Location: index.php');
    exit;
}
$inst_id = $institution['id'];

if (!checkPermission('id_card_builder')) {
    idCardBuilderDeny('You do not have permission to manage ID card settings.');
}

// 1. Fetch current config. Schema is owned by includes/migrations/list.
$configQuery = $conn->prepare("SELECT * FROM id_card_configs WHERE institution_id = ?");
$configQuery->bind_param("i", $inst_id);
$configQuery->execute();
$config = $configQuery->get_result()->fetch_assoc();

if (!$config) {
    $conn->query("INSERT INTO id_card_configs (institution_id) VALUES ($inst_id)");
    $configQuery->execute();
    $config = $configQuery->get_result()->fetch_assoc();
}

// 3. Handle POST Actions (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($isAjax) {
        error_reporting(0); // Silence any notices/warnings for clean JSON
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
    }

    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
        exit;
    }

    if ($_POST['action'] === 'save_config') {
        $title    = strip_tags($_POST['card_title']);
        $validity = strip_tags($_POST['validity_label']);
        $footer   = strip_tags($_POST['footer_text']);
        $sig      = strip_tags($_POST['signature_label']);
        
        // Validate hex colors
        $h_bg     = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['header_bg_color']) ? $_POST['header_bg_color'] : '#1e3a8a';
        $h_text   = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['header_text_color']) ? $_POST['header_text_color'] : '#ffffff';
        $accent   = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['accent_color']) ? $_POST['accent_color'] : '#2563eb';
        $c_bg     = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['card_bg_color']) ? $_POST['card_bg_color'] : '#ffffff';
        $f_bg     = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['footer_bg_color']) ? $_POST['footer_bg_color'] : '#1e3a8a';
        $f_text   = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['footer_text_color']) ? $_POST['footer_text_color'] : '#ffffff';
        $b_color  = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['border_color']) ? $_POST['border_color'] : '#000000';
        $l_bg     = preg_match('/^#[a-fA-F0-9]{3,6}$/', $_POST['logo_bg_color']) ? $_POST['logo_bg_color'] : '#ffffff';
        $sig_h    = intval($_POST['signature_height'] ?? 30);
        
        // Handle Signature Upload (Strict MIME & Magic-Byte Validation)
        $sig_path = $config['signature_path'];
        if (isset($_FILES['signature_img']) && $_FILES['signature_img']['error'] === UPLOAD_ERR_OK) {
            $validation = validateUploadedFile($_FILES['signature_img'], ['image'], 2 * 1024 * 1024);
            if ($validation['valid']) {
                $dir = '../uploads/institutions/signatures/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $ext = $validation['ext'];
                $new_name = 'sig_' . $inst_id . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                if (move_uploaded_file($_FILES['signature_img']['tmp_name'], $dir . $new_name)) {
                    $sig_path = 'uploads/institutions/signatures/' . $new_name;
                }
            } else {
                idCardBuilderDeny($validation['error'], 400);
            }
        }
        
        $s_photo  = isset($_POST['show_photo']) ? 1 : 0;
        $s_qr     = isset($_POST['show_qr']) ? 1 : 0;
        $s_logo   = isset($_POST['show_logo']) ? 1 : 0;
        $s_roll   = isset($_POST['show_roll']) ? 1 : 0;
        $s_dept   = isset($_POST['show_department']) ? 1 : 0;
        $s_prog   = isset($_POST['show_program']) ? 1 : 0;
        $s_blood  = isset($_POST['show_blood_group']) ? 1 : 0;
        $s_phone  = isset($_POST['show_phone']) ? 1 : 0;
        $s_border = isset($_POST['show_border']) ? 1 : 0;
        $s_l_bg   = isset($_POST['show_logo_bg']) ? 1 : 0;
        $s_b_blood = isset($_POST['show_back_blood']) ? 1 : 0;
        $s_b_sess  = isset($_POST['show_back_session']) ? 1 : 0;
        $s_b_dates = isset($_POST['show_back_dates']) ? 1 : 0;
        $s_b_addr  = isset($_POST['show_back_address']) ? 1 : 0;
        $s_b_phone = isset($_POST['show_back_phone']) ? 1 : 0;
        $s_b_fees  = isset($_POST['show_back_fees']) ? 1 : 0;
        $exp_m     = $_POST['expiry_months'] ?? 24;
        $b_terms  = $_POST['back_terms'] ?? '';
        $b_footer = $_POST['back_footer_text'] ?? '';
        $b_bg_col = $_POST['back_footer_bg_color'] ?? '#1e3a8a';
        $b_tx_col = $_POST['back_footer_text_color'] ?? '#ffffff';
        $l_style  = $_POST['logo_style'] ?? 'normal';

        $upd = $conn->prepare("UPDATE id_card_configs SET 
            card_title=?, validity_label=?, footer_text=?, signature_label=?,
            header_bg_color=?, header_text_color=?, accent_color=?, card_bg_color=?,
            footer_bg_color=?, footer_text_color=?, border_color=?,
            signature_path=?, signature_height=?, logo_bg_color=?,
            back_terms=?, back_footer_text=?, back_footer_bg_color=?, back_footer_text_color=?,
            show_photo=?, show_qr=?, show_logo=?, show_roll=?, 
            show_department=?, show_program=?, show_blood_group=?, show_phone=?, show_border=?, show_logo_bg=?, 
            show_back_blood=?, show_back_session=?, show_back_dates=?, show_back_address=?, show_back_phone=?, show_back_fees=?,
            expiry_months=?, logo_style=?
            WHERE institution_id = ?");
        
        $upd->bind_param("ssssssssssssisssssiiiiiiiiiiiiiiiiisi", 
            $title, $validity, $footer, $sig,
            $h_bg, $h_text, $accent, $c_bg,
            $f_bg, $f_text, $b_color, $sig_path,
            $sig_h,
            $l_bg, $b_terms, $b_footer, $b_bg_col, $b_tx_col,
            $s_photo, $s_qr, $s_logo, $s_roll, 
            $s_dept, $s_prog, $s_blood, $s_phone, $s_border, $s_l_bg,
            $s_b_blood, $s_b_sess, $s_b_dates, $s_b_addr, $s_b_phone, $s_b_fees,
            $exp_m, $l_style, $inst_id);
        
        if ($upd->execute()) {
             logAdminAction($conn, $inst_id, $_SESSION['email'], "ID_CARD_CONFIG_UPDATE", "Updated Student ID Card designer configuration.");
             if ($isAjax) echo json_encode(['success' => true]);
             else $success = "Settings updated!";
        } else {
             if ($isAjax) echo json_encode(['success' => false, 'message' => $conn->error]);
             else $error = "Failed: " . $conn->error;
        }
        if ($isAjax) exit;
    }

    // Load students for batch printing
    if ($_POST['action'] === 'load_students') { // Changed from fetch_students to load_students
        $dept_id = intval($_POST['dept_id'] ?? 0);
        $tech_id = intval($_POST['tech_id'] ?? 0);
        $sess_id = intval($_POST['sess_id'] ?? 0);
        $fee_filter = $_POST['fee_filter'] ?? ''; // Added fee_filter
        
        $where = "WHERE institution_id = ?";
        $params = [$inst_id];
        $types = "i";
        
        if ($dept_id > 0) { $where .= " AND department_id = ?"; $params[] = $dept_id; $types .= "i"; }
        if ($tech_id > 0) { $where .= " AND technology_id = ?"; $params[] = $tech_id; $types .= "i"; }
        
        // [SESSION ISOLATION] Default to active session if none specified
        $active_sess = $institution['active_session_id'] ?? 0;
        if ($sess_id > 0) {
            $where .= " AND session_id = ?";
            $params[] = $sess_id;
            $types .= "i";
        } elseif ($active_sess > 0) {
            $where .= " AND session_id = ?";
            $params[] = $active_sess;
            $types .= "i";
        }
        
        $sql = "SELECT id, roll_no, name FROM students $where AND status = 'active' ORDER BY roll_no";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        
        $html = '<div class="list-group list-group-flush border-top mt-2">';
        if ($res->num_rows === 0) {
            $html .= '<div class="text-center py-4 text-muted small">No active students found in this department.</div>';
        } else {
            $html .= '<div class="p-2 bg-light d-flex justify-content-between align-items-center">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="selectAllStudents">
                            <label class="form-check-label small fw-bold" for="selectAllStudents">Select All</label>
                        </div>
                        <span class="badge bg-primary rounded-pill">'.$res->num_rows.'</span>
                      </div>';
            while ($s = $res->fetch_assoc()) {
                $html .= '<div class="list-group-item d-flex align-items-center gap-3 py-2">
                            <input type="checkbox" class="form-check-input student-checkbox" name="student_ids[]" value="'.$s['id'].'">
                            <div class="flex-grow-1">
                                <div class="fw-bold small">'.htmlspecialchars($s['name']).'</div>
                                <div class="text-muted student-roll-note">'.htmlspecialchars($s['roll_no']).'</div>
                            </div>
                          </div>';
            }
            $html .= '<div class="py-3 sticky-bottom bg-white border-top">
                        <button type="button" id="printSelectedBtn" class="btn btn-primary w-100 fw-bold">
                            <i class="ti ti-printer"></i> Generate Print Batch
                        </button>
                      </div>';
        }
        $html .= '</div>';
        echo json_encode(['success' => true, 'html' => $html]);
        exit;
    }

    if ($_POST['action'] === 'print_batch') { 
        $student_ids = isset($_POST['student_ids']) ? $_POST['student_ids'] : [];
        $fee_filter = $_POST['fee_filter'] ?? ''; 
        if (empty($student_ids)) {
             echo json_encode(['success' => false, 'message' => 'Please select at least one student.']);
             exit;
        }
        $ids_str = implode(',', array_map('intval', $student_ids));
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'ids' => $ids_str, 'fee_filter' => $fee_filter]);
        exit;
    }
}

// Fetch Departments, Techs, Sessions
$depts = $conn->query("SELECT id, name FROM departments WHERE institution_id = $inst_id ORDER BY name");
$techs = $conn->query("SELECT t.id, t.name FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = $inst_id ORDER BY t.name");
$sessions = $conn->query("SELECT id, name FROM academic_sessions WHERE institution_id = $inst_id ORDER BY id DESC");
$fee_structs = $conn->query("SELECT DISTINCT title FROM fee_structures WHERE institution_id = $inst_id ORDER BY title ASC");
?>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800;900&family=Raleway:wght@400;600;700;800;900&family=Nunito+Sans:wght@300;400;600;700;800&family=Dancing+Script:wght@700&display=swap" rel="stylesheet">
<style nonce="<?= CSP_NONCE ?>">
    .student-roll-note { font-size: 0.7rem; }
    .back-side-note { font-size: 0.65rem; }
    .id-builder-wrap { padding: 20px; max-width: 1200px; margin: 0 auto; overflow-x: hidden; padding-bottom: 100px; }
    .id-grid { display: grid; grid-template-columns: 1fr 400px; gap: 30px; }
    
    @media (max-width: 1100px) {
        .id-grid { grid-template-columns: 1fr; }
        .id-preview-sticky { position: static; }
    }

    @media (max-width: 768px) {
        .id-builder-wrap {
            padding: 10px !important;
            padding-bottom: 200px !important; /* Extra space for dropdowns */
            overflow-x: visible !important;
        }
        .id-card-header {
            flex-direction: column;
            align-items: flex-start !important;
            gap: 12px;
            padding: 15px;
        }
        .id-card-title {
            font-size: 1rem;
        }
        .id-card-header button {
            width: 100%;
            justify-content: center;
            display: flex;
        }
        .color-picker-grid {
            grid-template-columns: 1fr;
        }
        .id-card-body {
            padding: 15px;
        }
    }

    /* Designer Form */
    .id-card-designer { background: #fff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
    .id-card-header { padding: 20px 24px; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; }
    .id-card-title { font-size: 1.1rem; font-weight: 700; color: #1e293b; margin:0; }
    .id-card-body { padding: 24px; }
    
    .id-section-title { font-size: 0.75rem; font-weight: 800; color: #3b82f6; text-transform: uppercase; letter-spacing: 0.05em; margin: 24px 0 12px; display: flex; align-items: center; gap: 8px; }
    .id-section-title:first-child { margin-top: 0; }
    
    .id-label { font-size: 0.85rem; font-weight: 600; color: #475569; margin-bottom: 6px; display: block; }
    .id-input { width: 100%; padding: 10px 14px; border: 1.5px solid #e2e8f0; border-radius: 10px; font-size: 0.9rem; transition: all 0.2s; }
    .id-input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); }
    
    /* Toggle Switch */
    .id-toggle { display: flex; align-items: center; justify-content: space-between; padding: 10px 14px; background: #f8fafc; border-radius: 10px; margin-bottom: 8px; border: 1px solid #f1f5f9; cursor: pointer; }
    .id-toggle:hover { background: #f1f5f9; }
    .id-toggle span { font-size: 0.88rem; font-weight: 500; color: #334155; }
    .id-toggle input { width: 18px; height: 18px; cursor: pointer; }

    /* Live Preview Container */
    .id-preview-sticky { position: sticky; top: 100px; align-self: start; perspective: 1500px; }
    
    .pv-wrapper {
        width: 100%;
        display: flex;
        justify-content: center;
        margin-bottom: 20px;
    }

    .pv-scale-box {
        transform: scale(0.7);
        transform-origin: top center;
        width: 480px;
        height: 320px;
    }

    @media (max-width: 500px) {
        .pv-scale-box {
            transform: scale(0.65);
            width: 100%; /* Let it shrink to fit container */
            max-width: 320px; /* Footprint should be small on mobile */
            height: 220px; /* Reduced footprint height */
        }
    }

    #pvCardContainer {
        width: 480px;
        height: 320px;
        transition: transform 0.8s cubic-bezier(0.4, 0, 0.2, 1);
        transform-style: preserve-3d;
        position: relative;
        cursor: pointer;
    }
    #pvCardContainer.is-flipped { transform: rotateY(180deg); }

    .pv-side {
        position: absolute;
        width: 480px;
        height: 320px;
        top: 0;
        left: 0;
        backface-visibility: hidden;
        border-radius: 18px;
        overflow: hidden;
        box-sizing: border-box;
        box-shadow: 0 15px 50px rgba(0,0,0,0.15);
    }

    #pvCardFront { 
        background: #f0f4f8; display: flex; flex-direction: column; z-index: 2;
        border: 1px solid #e2e8f0;
    }
    
    #pvCardBack {
        transform: rotateY(180deg);
        background: #fdfdfd; display: flex; flex-direction: column; z-index: 1;
        border: 1px solid #e2e8f0;
    }

    /* Styles from id_card_print.php adapted for preview */
    .card-head { height: 82px; flex-shrink: 0; display: flex; align-items: center; gap: 16px; padding: 0 20px; }
    .head-logo { width: 60px; height: 60px; border-radius: 12px; background: #fff; padding: 5px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,.2); }
    .head-logo img { width: 100%; height: 100%; object-fit: contain; }
    .head-inst { font-family: 'Playfair Display', serif; font-size: 1.35rem; font-weight: 700; line-height: 1.1; letter-spacing: .01em; color: #fff; }
    .head-sub { font-family: 'Nunito Sans', sans-serif; font-size: .7rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; margin-top: 5px; color: rgba(255,255,255,.7); }

    .card-body { flex: 1; padding: 20px 20px 0 20px; display: flex; gap: 16px; position: relative; overflow: hidden; }
    .watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 160px; height: 160px; opacity: .2; pointer-events: none; }
    .watermark img { width: 100%; height: 100%; object-fit: contain; }

    .col-photo { flex-shrink: 0; display: flex; flex-direction: column; align-items: center; gap: 7px; z-index: 1; width: 100px; }
    .photo-frame { width: 96px; height: 116px; border-radius: 10px; overflow: hidden; border: 3px solid #1a2e6e; background: #dce4f0; display: flex; align-items: center; justify-content: center; }
    .photo-frame-default { background: #fff; border: 2px solid #1e3a8a; }
    .photo-frame img { width: 100%; height: 100%; object-fit: cover; }
    .photo-frame i { font-size: 2.5rem; color: #94a3b8; }
    .active-chip { background: #1a2e6e; color: #fff; font-size: .46rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; padding: 4px 14px; border-radius: 20px; }

    .col-info { flex: 1; z-index: 1; padding-top: 5px; }
    .info-name { font-family: 'Raleway', sans-serif; font-size: .95rem; font-weight: 700; color: #0f172a; letter-spacing: .04em; text-transform: uppercase; margin-bottom: 12px; line-height: 1; }
    .info-row { display: flex; align-items: baseline; margin-bottom: 7px; font-size: .75rem; }
    .info-lbl { font-family: 'Nunito Sans', sans-serif; color: #4b5675; font-weight: 400; width: 100px; flex-shrink: 0; }
    .info-val { font-family: 'Nunito Sans', sans-serif; color: #0f172a; font-weight: 700; font-size: .82rem; }

    .col-right { flex-shrink: 0; width: 100px; z-index: 1; display: flex; flex-direction: column; align-items: flex-end; justify-content: space-between; padding-bottom: 10px; }
    .qr-wrap { width: 100px; height: 100px; background: #fff; border-radius: 12px; padding: 5px; border: 1.5px solid #dde3ef; box-shadow: 0 4px 12px rgba(0,0,0,.08); overflow: hidden; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
    .qr-wrap i { font-size: 2rem; color: #cbd5e1; }
    
    .sig-area { text-align: center; width: 100px; display: flex; flex-direction: column; align-items: center; }
    .sig-text { font-family: 'Dancing Script', cursive; font-size: 1.1rem; color: #334155; line-height: 1; }
    .sig-img-wrap { height: 30px; display: flex; align-items: flex-end; justify-content: center; }
    .sig-img-wrap img { height: 100%; object-fit: contain; }
    .sig-line { width: 80px; height: 1.5px; background: #94a3b8; margin: 2px auto; }
    .sig-auth-label { font-size: .57rem; font-weight: 800; color: #334155; text-transform: uppercase; letter-spacing: .08rem; margin-top: 4px; line-height: 1; }

    .card-foot { height: 25px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; padding: 0 20px; background: #1a2e6e; }
    .foot-address { font-size: .52rem; font-weight: 600; color: rgba(255,255,255,.9); text-align: center; letter-spacing: .02em; }

    .back-preview-inner { padding: 24px; height: 100%; display: flex; flex-direction: column; position: relative; background: #fff; }
    .back-preview-title { font-size: 1.15rem; font-weight: 800; color: #1e3a8a; border-bottom: 2px solid #1e3a8a; padding-bottom: 8px; margin-bottom: 15px; }
    .back-preview-terms { font-size: 0.9rem; color: #475569; line-height: 1.8; white-space: pre-line; flex-grow: 1; }
    .back-preview-meta { margin: 10px 0; display: flex; flex-direction: column; gap: 4px; }
    .back-preview-session { font-size: 0.75rem; color: #334155; font-weight: 600; }
    .back-preview-date,
    .back-preview-address { font-size: 0.7rem; color: #64748b; }
    .back-preview-address { font-style: italic; }
    .back-fees-row { margin-top: 5px; display: flex; align-items: center; gap: 8px; }
    .back-fees-label { font-size: 0.7rem; color: #475569; font-weight: 600; }
    .back-fees-status { background: #ecfdf5; color: #065f46; font-size: 0.65rem; font-weight: 800; padding: 2px 8px; border-radius: 4px; border: 1px solid #a7f3d0; text-transform: uppercase; letter-spacing: 0.05em; }
    .back-fees-amount { font-size: 0.65rem; color: #64748b; font-style: italic; }
    .back-contact-row { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 10px; padding-top: 10px; border-top: 1px solid #e2e8f0; z-index: 1; }
    .back-contact { text-align: right; width: 100%; }
    .back-contact-label { font-size: 0.65rem; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.05em; }
    .back-contact-phone { font-size: 1rem; font-weight: 700; color: #1e3a8a; }
    .back-foot { height: 30px; background: #1e3a8a; margin: auto -24px -24px -24px; display: flex; align-items: center; justify-content: center; }
    .back-footer-text { font-size: 0.65rem; color: #fff; letter-spacing: 0.15em; font-weight: 700; text-transform: uppercase; }
    .back-watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 140px; opacity: 0.05; pointer-events: none; }
    .batch-print-icon { background: #f0fdf4; color: #16a34a; }
    .student-listing { max-height: 350px; overflow-y: auto; }
    .is-hidden { display: none !important; }
    .logo-box-plain { background: transparent; border: none; box-shadow: none; }

    .btn-save-id { background: #2563eb; color: #fff; border: none; padding: 14px; border-radius: 12px; font-weight: 700; cursor: pointer; width: 100%; margin-top: 25px; transition: all 0.25s; display: flex; align-items: center; justify-content: center; gap: 10px; box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.2); }
    .btn-save-id:hover { background: #1d4ed8; transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(37, 99, 235, 0.3); }

    .color-picker-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; }
    .color-box { display: flex; align-items: center; gap: 12px; padding: 10px; background: #f8fafc; border-radius: 10px; border: 1px solid #f1f5f9; transition: border-color 0.2s; }
    .color-box:hover { border-color: #cbd5e1; }
    .color-box input[type="color"] { border: none; width: 34px; height: 34px; cursor: pointer; background: none; border-radius: 6px; }
    
    /* Panel Overrides */
    .sp-panel { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: visible; position: relative; }
    .sp-panel-header { padding: 15px 20px; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; gap: 12px; }
    .sp-panel-icon { width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
    .sp-panel-title { font-size: 1rem; font-weight: 700; color: #1e293b; margin: 0; }
    .sp-panel-body { padding: 15px; overflow: visible; }
</style>

<div class="id-builder-wrap">
    <div class="id-grid">
        
        <!-- DESIGNER FORM -->
        <div class="id-card-designer">
            <div class="id-card-header">
                <h5 class="id-card-title">Student ID Card Designer</h5>
                <button type="button" id="idBackToStudentsBtn" class="btn btn-sm btn-light border fw-bold text-primary">
                    <i class="fas fa-arrow-left me-1"></i> Back to Students
                </button>
            </div>
            
            <form id="idCardForm" data-ajax-self>

                <input type="hidden" name="action" value="save_config">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <div class="id-card-body">
                    
                    <div class="id-section-title"><i class="ti ti-id"></i> Card Identity</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="id-label">Top Banner Title</label>
                            <input type="text" name="card_title" class="id-input" value="<?= htmlspecialchars($config['card_title']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="id-label">Validity Label</label>
                            <input type="text" name="validity_label" class="id-input" value="<?= htmlspecialchars($config['validity_label']) ?>">
                        </div>
                        <div class="col-md-12">
                            <label class="id-label">Footer Notice / Instructions</label>
                            <input type="text" name="footer_text" class="id-input" value="<?= htmlspecialchars($config['footer_text']) ?>">
                        </div>
                    </div>

                    <div class="id-section-title"><i class="ti ti-palette"></i> Colors & Theme</div>
                    <div class="color-picker-grid">
                        <div class="color-box">
                            <input type="color" name="header_bg_color" value="<?= $config['header_bg_color'] ?>">
                            <span class="id-label mb-0">Header BG</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="header_text_color" value="<?= $config['header_text_color'] ?>">
                            <span class="id-label mb-0">Header Text</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="accent_color" value="<?= $config['accent_color'] ?>">
                            <span class="id-label mb-0">Field Labels</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="card_bg_color" value="<?= $config['card_bg_color'] ?>">
                            <span class="id-label mb-0">Card Surface</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="footer_bg_color" value="<?= $config['footer_bg_color'] ?? '#1e3a8a' ?>">
                            <span class="id-label mb-0">Footer BG</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="footer_text_color" value="<?= $config['footer_text_color'] ?? '#ffffff' ?>">
                            <span class="id-label mb-0">Footer Text</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="border_color" value="<?= $config['border_color'] ?? '#000000' ?>">
                            <span class="id-label mb-0">Border Color</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="logo_bg_color" value="<?= $config['logo_bg_color'] ?? '#ffffff' ?>">
                            <span class="id-label mb-0">Logo Box BG</span>
                        </div>
                    </div>

                    <div class="id-section-title"><i class="ti ti-layout"></i> Component Toggles</div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Scale Student Photo</span>
                                <input type="checkbox" name="show_photo" <?= $config['show_photo'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Enable Verification QR</span>
                                <input type="checkbox" name="show_qr" <?= $config['show_qr'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Display Roll Number</span>
                                <input type="checkbox" name="show_roll" <?= $config['show_roll'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Institution Logo</span>
                                <input type="checkbox" name="show_logo" <?= $config['show_logo'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-label">Logo Style</label>
                            <select name="logo_style" class="id-input">
                                <option value="normal" <?= ($config['logo_style'] ?? 'normal') === 'normal' ? 'selected' : '' ?>>Standard Logo</option>
                                <option value="small" <?= ($config['logo_style'] ?? 'normal') === 'small' ? 'selected' : '' ?>>Compact / Small Logo</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Student Department</span>
                                <input type="checkbox" name="show_department" <?= $config['show_department'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Program / Course</span>
                                <input type="checkbox" name="show_program" <?= $config['show_program'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Enable Card Border</span>
                                <input type="checkbox" name="show_border" <?= $config['show_border'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Logo BG Box</span>
                                <input type="checkbox" name="show_logo_bg" <?= $config['show_logo_bg'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                    </div>

                    <div class="id-section-title"><i class="ti ti-signature"></i> Authority</div>
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="id-label">Signature Label (e.g. Principal)</label>
                            <input type="text" name="signature_label" class="id-input" value="<?= htmlspecialchars($config['signature_label']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="id-label">Upload Signature Image</label>
                            <input type="file" name="signature_img" class="id-input" accept="image/*">
                        </div>
                        <div class="col-md-6">
                            <label class="id-label">Signature Height (px): <span id="sigHVal"><?= $config['signature_height'] ?></span></label>
                            <input type="range" name="signature_height" class="form-range" min="10" max="100" value="<?= $config['signature_height'] ?>">
                        </div>
                    </div>

                    <div class="id-section-title"><i class="ti ti-layout-sidebar-right"></i> Back Side Content</div>
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="id-label">Instructions / Terms (Back Side)</label>
                            <textarea name="back_terms" class="id-input" rows="4"><?= htmlspecialchars($config['back_terms']) ?></textarea>
                        </div>
                        <div class="col-md-12">
                            <label class="id-label">Back Side Footer Notice</label>
                            <input type="text" name="back_footer_text" class="id-input" value="<?= htmlspecialchars($config['back_footer_text'] ?? 'This card is the property of the institution.') ?>">
                        </div>
                        <div class="col-md-12">
                            <div class="color-picker-grid mt-1">
                                <div class="color-box">
                                    <input type="color" name="back_footer_bg_color" value="<?= $config['back_footer_bg_color'] ?? '#1e3a8a' ?>">
                                    <div>
                                        <div class="small fw-bold">Footer BG</div>
                                        <div class="text-muted back-side-note">Back Side</div>
                                    </div>
                                </div>
                                <div class="color-box">
                                    <input type="color" name="back_footer_text_color" value="<?= $config['back_footer_text_color'] ?? '#ffffff' ?>">
                                    <div>
                                        <div class="small fw-bold">Footer Text</div>
                                        <div class="text-muted back-side-note">Back Side</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <label class="id-label">Card Expiry Duration (from Issue Date)</label>
                            <select name="expiry_months" class="id-input">
                                <option value="3" <?= ($config['expiry_months'] ?? 24) == 3 ? 'selected' : '' ?>>3 Months</option>
                                <option value="6" <?= ($config['expiry_months'] ?? 24) == 6 ? 'selected' : '' ?>>6 Months</option>
                                <option value="12" <?= ($config['expiry_months'] ?? 24) == 12 ? 'selected' : '' ?>>1 Year</option>
                                <option value="24" <?= ($config['expiry_months'] ?? 24) == 24 ? 'selected' : '' ?>>2 Years</option>
                                <option value="36" <?= ($config['expiry_months'] ?? 24) == 36 ? 'selected' : '' ?>>3 Years</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Show Session</span>
                                <input type="checkbox" name="show_back_session" <?= $config['show_back_session'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Issue/Expiry Dates</span>
                                <input type="checkbox" name="show_back_dates" <?= $config['show_back_dates'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Student Address</span>
                                <input type="checkbox" name="show_back_address" <?= $config['show_back_address'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Phone Number</span>
                                <input type="checkbox" name="show_back_phone" <?= $config['show_back_phone'] ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Show Fee Status</span>
                                <input type="checkbox" name="show_back_fees" <?= ($config['show_back_fees'] ?? 1) ? 'checked' : '' ?>>
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="btn-save-id" id="saveIdBtn">
                        <i class="ti ti-device-floppy"></i> Save Card Designer Config
                    </button>
                    
                </div>
            </form>
        </div>

        <!-- LIVE PREVIEW & BATCH PRINT -->
        <div class="id-preview-sticky">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold text-muted small"><i class="ti ti-eye"></i> 3D Professional Preview</span>
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill py-1 px-3" data-id-card-action="flip-card">
                    <i class="ti ti-refresh"></i> Flip Card
                </button>
            </div>
            
            <div class="pv-wrapper">
                <div class="pv-scale-box">
                    <div id="pvCardContainer" data-id-card-action="flip-card">
                        <!-- FRONT SIDE -->
                        <div id="pvCardFront" class="pv-side">
                            <!-- Header -->
                            <div class="card-head" id="pvHeader">
                                <div class="head-logo" id="pvLogoBox">
                                    <?php 
                                        $main_logo = getInstitutionLogo($institution);
                                        $small_logo = !empty($institution['logo_small_path']) ? '../' . $institution['logo_small_path'] : $main_logo;
                                        $current_logo = ($config['logo_style'] ?? 'normal') === 'small' ? $small_logo : $main_logo;
                                    ?>
                                    <img src="<?= $current_logo ?>" id="pvLogoImg" alt="Logo" data-main="<?= $main_logo ?>" data-small="<?= $small_logo ?>">
                                </div>
                                <div class="head-text">
                                    <div class="head-inst" id="pvInstName"><?= htmlspecialchars($institution['institution_name']) ?></div>
                                    <div class="head-sub" id="pvTitle"><?= htmlspecialchars($config['card_title']) ?></div>
                                </div>
                            </div>
                            
                            <!-- Body -->
                            <div class="card-body">
                                <div class="watermark" id="pvWatermark">
                                    <img src="<?= $current_logo ?>" id="pvWatermarkImg" alt="Watermark">
                                </div>

                                <div class="col-photo" id="pvPhotoCol">
                                    <div class="photo-frame photo-frame-default" id="pvPhotoFrame">
                                        <img src="assets/img/student_default.png" alt="Demo Student">
                                    </div>
                                    <span class="active-chip" id="pvActiveChip">Active</span>
                                </div>

                                <div class="col-info">
                                    <div class="info-name">Muhammad Ali</div>
                                    
                                    <div class="info-row" id="pvRollRow">
                                        <span class="info-lbl">Enrollment No</span>
                                        <span class="info-val">2026-CS-101</span>
                                    </div>
                                    <div class="info-row" id="pvDeptRow">
                                        <span class="info-lbl">Program</span>
                                        <span class="info-val">Comp. Science</span>
                                    </div>
                                    <div class="info-row" id="pvProgRow">
                                        <span class="info-lbl">Department</span>
                                        <span class="info-val">BSCS</span>
                                    </div>
                                    <div class="info-row">
                                        <span class="info-lbl" id="pvValidLabel"><?= htmlspecialchars($config['validity_label']) ?></span>
                                        <span class="info-val">2026 - 2030</span>
                                    </div>
                                </div>

                                <div class="col-right" id="pvQrCol">
                                    <div class="qr-wrap" id="pvQrBox"><i class="ti ti-qrcode"></i></div>
                                    <div class="sig-area">
                                        <div id="pvSigImgWrap" class="sig-img-wrap" data-signature-height="<?= (int) $config['signature_height'] ?>">
                                            <?php if (!empty($config['signature_path'])): ?>
                                                <img src="../<?= $config['signature_path'] ?>" id="pvSigImg" alt="Signature">
                                            <?php else: ?>
                                                <div class="sig-text" id="pvSigText">Signature.</div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="sig-line"></div>
                                        <div class="sig-auth-label" id="pvSig"><?= htmlspecialchars($config['signature_label']) ?></div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Footer -->
                            <div class="card-foot" id="pvFooterBox">
                                <div class="foot-address" id="pvFooter"><?= htmlspecialchars($config['footer_text']) ?></div>
                            </div>
                        </div>

                        <!-- BACK SIDE -->
                        <div id="pvCardBack" class="pv-side">
                           <div class="back-preview-inner">
                                <h4 class="back-preview-title" id="backHdr">IMPORTANT INSTRUCTIONS</h4>
                                <div class="back-preview-terms" id="pvBackTerms">
                                    <?= htmlspecialchars($config['back_terms']) ?>
                                </div>
                                <div class="back-preview-meta">
                                    <div id="pvBackSessRow" class="back-preview-session">Academic Session: 2025-2026</div>
                                    <div id="pvBackDateRow" class="back-preview-date">Issued: <?= date('M d, Y') ?> | Expires: Jun 30, 2028</div>
                                    <div id="pvBackAddrRow" class="back-preview-address">Address: 123 Education Square, North Campus, Karachi, Pakistan.</div>
                                </div>
                                
                                <div id="pvBackFeesRow" class="back-fees-row">
                                    <div class="back-fees-label">Fee Status:</div>
                                    <div class="back-fees-status">Full Paid</div>
                                    <div class="back-fees-amount">(Rs. 45,000)</div>
                                </div>
                                
                                 <div class="back-contact-row">
                                     <div class="back-contact" id="pvBackPhone">
                                        <div class="back-contact-label">Contact Phone</div>
                                        <div class="back-contact-phone">+92-300-1234567</div>
                                     </div>
                                </div>
                                
                                <div class="back-foot" id="backFoot">
                                    <span class="back-footer-text" id="pvBackFooterText"><?= htmlspecialchars($config['back_footer_text'] ?? 'Scannable Security Card') ?></span>
                                </div>

                                <!-- Minimal Watermark on Back -->
                                <img src="../<?= $institution['logo_path'] ?>" class="back-watermark" alt="Watermark">
                           </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- BATCH PRINT PANEL -->
            <div class="sp-panel mt-4">
                <div class="sp-panel-header">
                    <div class="sp-panel-icon batch-print-icon"><i class="ti ti-printer"></i></div>
                    <h5 class="sp-panel-title">Print Batch Selector</h5>
                </div>
                <div class="sp-panel-body">
                    <form id="listingForm" action="id_card_builder.php" method="POST" data-ajax-self>

                        <input type="hidden" name="action" value="print_batch">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        <p class="text-muted small mb-3">Load students by department to generate print-ready cards for the entire batch.</p>
                        <div class="row g-2 mb-3">
                            <div class="col-12">
                                <label class="small fw-bold text-muted mb-1">Filter by Department</label>
                                <select id="printDept" class="id-input">
                                    <option value="">-- All Departments --</option>
                                    <?php 
                                    $depts->data_seek(0);
                                    while($d = $depts->fetch_assoc()): ?>
                                        <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-muted mb-1">Technology</label>
                                <select id="printTech" class="id-input">
                                    <option value="">-- All --</option>
                                    <?php while($t = $techs->fetch_assoc()): ?>
                                        <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-muted mb-1">Session</label>
                                <select id="printSess" class="id-input">
                                    <option value="">-- Active Session --</option>
                                    <?php 
                                    $sessions->data_seek(0); 
                                    $active_sess_id = $institution['active_session_id'] ?? 0;
                                    while($s = $sessions->fetch_assoc()): ?>
                                        <option value="<?= $s['id'] ?>" <?= ($s['id'] == $active_sess_id) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($s['name']) ?> <?= ($s['id'] == $active_sess_id) ? '(Active)' : '' ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-12" id="feeFilterContainer">
                                <label class="small fw-bold text-muted mb-1">Display Fee Status For:</label>
                                <select id="feeFilter" class="id-input">
                                    <option value="">-- All Fee Categories --</option>
                                    <?php 
                                    if ($fee_structs):
                                        while($fs = $fee_structs->fetch_assoc()): ?>
                                            <option value="<?= htmlspecialchars($fs['title']) ?>"><?= htmlspecialchars($fs['title']) ?></option>
                                        <?php endwhile; 
                                    endif;
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div id="studentListing" class="student-listing is-hidden">
                            <!-- AJAX injection -->
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>
</div>

<style nonce="<?= CSP_NONCE ?>" id="idCardPreviewTheme"></style>

<script nonce="<?= CSP_NONCE ?>">
function flipCard() {
    document.getElementById('pvCardContainer').classList.toggle('is-flipped');
}

function setVisible(el, visible) {
    if (el) el.classList.toggle('is-hidden', !visible);
}

function safeColor(value, fallback) {
    return /^#[a-f0-9]{3}([a-f0-9]{3})?$/i.test(value || '') ? value : fallback;
}

function applyPreviewTheme(values) {
    const theme = document.getElementById('idCardPreviewTheme');
    if (!theme) return;

    const border = values.showBorder ? `2px solid ${values.borderColor}` : '1px solid #e2e8f0';
    const logoBox = values.showLogoBg
        ? `background:${values.logoBg};border:1px solid #dde3ef;`
        : 'background:transparent;border:none;box-shadow:none;';

    theme.textContent = `
        #pvHeader{background:${values.headerBg};color:${values.headerText}}
        #pvInstName,#pvTitle{color:${values.headerText}}
        #pvFooterBox{background:${values.footerBg}}
        #pvFooter{color:${values.footerText}}
        #pvPhotoFrame{border-color:${values.headerBg}}
        #pvActiveChip{background:${values.headerBg}}
        #pvLogoBox{${logoBox}}
        #pvLogoBox i{color:${values.headerBg}}
        #pvCardFront{background:${values.cardBg};border:${border}}
        #pvCardBack{border:${border}}
        #backHdr{color:${values.headerBg};border-color:${values.headerBg}}
        #backFoot{background:${values.backFooterBg}}
        #pvBackFooterText{color:${values.backFooterText}}
        #pvSigImgWrap{height:${values.signatureHeight}px}
        #pvSigText{color:${values.headerBg}}
        .info-lbl{color:${values.accent}}
    `;
}

function updatePreview() {
    const form = document.getElementById('idCardForm');
    const fd = new FormData(form);
    
    // UI Elements
    const pvCardFront = document.getElementById('pvCardFront');
    const pvCardBack = document.getElementById('pvCardBack');
    const pvHeader = document.getElementById('pvHeader');
    const pvTitle = document.getElementById('pvTitle');
    const pvValidLabel = document.getElementById('pvValidLabel');
    const pvFooter = document.getElementById('pvFooter');
    const pvSig = document.getElementById('pvSig');
    const pvPhotoCol = document.getElementById('pvPhotoCol');
    const pvQrCol = document.getElementById('pvQrCol');
    const pvLogoBox = document.getElementById('pvLogoBox');
    const pvWatermark = document.getElementById('pvWatermark');
    const b_hdr = document.getElementById('backHdr');
    const b_foot = document.getElementById('backFoot');
    
    // Toggles
    setVisible(pvPhotoCol, !!fd.get('show_photo'));
    setVisible(pvQrCol, !!fd.get('show_qr'));
    setVisible(pvLogoBox, !!fd.get('show_logo'));
    setVisible(pvWatermark, !!fd.get('show_logo'));
    
    setVisible(document.getElementById('pvRollRow'), !!fd.get('show_roll'));
    setVisible(document.getElementById('pvDeptRow'), !!fd.get('show_department'));
    setVisible(document.getElementById('pvProgRow'), !!fd.get('show_program'));

    // Logo Swap
    const logoImg = document.getElementById('pvLogoImg');
    const wmImg = document.getElementById('pvWatermarkImg');
    const logoStyle = fd.get('logo_style');
    if (logoImg && wmImg) {
        const newSrc = logoStyle === 'small' ? logoImg.dataset.small : logoImg.dataset.main;
        logoImg.src = newSrc;
        wmImg.src = newSrc;
    }
    
    // Text Front
    pvTitle.innerText = fd.get('card_title');
    pvValidLabel.innerText = fd.get('validity_label');
    pvFooter.innerText = fd.get('footer_text');
    pvSig.innerText = fd.get('signature_label');
    
    // Text Back
    document.getElementById('pvBackTerms').innerText = fd.get('back_terms');
    setVisible(document.getElementById('pvBackSessRow'), !!fd.get('show_back_session'));
    
    // Dynamic Expiry Calculation for Preview
    const expMonths = parseInt(fd.get('expiry_months') || 24);
    const issueDate = new Date();
    const expiryDate = new Date();
    expiryDate.setMonth(issueDate.getMonth() + expMonths);
    
    const formatDate = (date) => {
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return months[date.getMonth()] + ' ' + date.getDate() + ', ' + date.getFullYear();
    };
    
    document.getElementById('pvBackDateRow').innerHTML = `Issued: ${formatDate(issueDate)} | Expires: ${formatDate(expiryDate)}`;
    
    setVisible(document.getElementById('pvBackDateRow'), !!fd.get('show_back_dates'));
    setVisible(document.getElementById('pvBackAddrRow'), !!fd.get('show_back_address'));
    setVisible(document.getElementById('pvBackPhone'), !!fd.get('show_back_phone'));
    setVisible(document.getElementById('pvBackFeesRow'), !!fd.get('show_back_fees'));
    const feeFilterCont = document.getElementById('feeFilterContainer');
    setVisible(feeFilterCont, !!fd.get('show_back_fees'));
    document.getElementById('pvBackFooterText').innerText = fd.get('back_footer_text');
    
    // Colors
    applyPreviewTheme({
        headerBg: safeColor(fd.get('header_bg_color'), '#1e3a8a'),
        headerText: safeColor(fd.get('header_text_color'), '#ffffff'),
        cardBg: safeColor(fd.get('card_bg_color'), '#ffffff'),
        accent: safeColor(fd.get('accent_color'), '#2563eb'),
        footerBg: safeColor(fd.get('footer_bg_color'), '#1e3a8a'),
        footerText: safeColor(fd.get('footer_text_color'), '#ffffff'),
        borderColor: safeColor(fd.get('border_color'), '#000000'),
        logoBg: safeColor(fd.get('logo_bg_color'), '#ffffff'),
        backFooterBg: safeColor(fd.get('back_footer_bg_color'), '#1e3a8a'),
        backFooterText: safeColor(fd.get('back_footer_text_color'), '#ffffff'),
        signatureHeight: Math.max(10, Math.min(100, parseInt(fd.get('signature_height') || 30, 10))),
        showBorder: !!fd.get('show_border'),
        showLogoBg: !!fd.get('show_logo_bg')
    });
}

// Initial update
updatePreview();

function handleIdCardDesignerChange(target) {
    if (!target || !target.matches('input, select, textarea')) return;

    if (target.name === 'signature_img') {
        previewSigFile(target);
        return;
    }

    if (target.name === 'signature_height') {
        const sigHVal = document.getElementById('sigHVal');
        if (sigHVal) sigHVal.innerText = target.value;
    }

    updatePreview();
}

const idCardForm = document.getElementById('idCardForm');
if (idCardForm) {
    idCardForm.addEventListener('input', function(e) {
        handleIdCardDesignerChange(e.target);
    });
    idCardForm.addEventListener('change', function(e) {
        handleIdCardDesignerChange(e.target);
    });
}

document.addEventListener('click', function(e) {
    const actionEl = e.target.closest('[data-id-card-action]');
    if (actionEl && actionEl.dataset.idCardAction === 'flip-card') {
        flipCard();
    }

    if (e.target.closest('#idBackToStudentsBtn')) {
        loadModule('students.php');
    }
});

$('#listingForm').on('change', 'select', loadStudents);
$(document).on('change', '#selectAllStudents', function() {
    toggleAllStudents(this);
});
$(document).on('click', '#printSelectedBtn', printSelected);

// AJAX Save Designer
$('#idCardForm').on('submit', function(e) {
    e.preventDefault();
    const btn = $('#saveIdBtn');
    btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin"></i> Processing...');
    
    const formData = new FormData(this);
    
    $.ajax({
        url: 'id_card_builder.php?ajax=1',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function(resp) {
            if (resp.success) {
                if (typeof showToast === 'function') showToast('Identity Card Design Saved Successfully!', 'success');
                // Optional: refresh page to update path if file was uploaded
                if (formData.get('signature_img') && formData.get('signature_img').size > 0) {
                    setTimeout(() => loadModule('id_card_builder.php'), 1500);
                }
            } else {
                if (typeof showToast === 'function') showToast('Error: ' + resp.message, 'error');
            }
        },
        error: () => { if (typeof showToast === 'function') showToast('Server unreachable.', 'error'); },
        complete: () => { btn.prop('disabled', false).html('<i class="ti ti-device-floppy"></i> Save Card Designer Config'); }
    });
});

function loadStudents() {
    const deptId = $('#printDept').val();
    const techId = $('#printTech').val();
    const sessId = $('#printSess').val();
    const feeFilt = $('#feeFilter').val(); // Get fee filter value
    
    $('#studentListing').removeClass('is-hidden').html('<div class="p-4 text-center text-muted"><i class="ti ti-loader ti-spin ti-lg"></i> Getting students...</div>');
    
    $.ajax({
        url: 'id_card_builder.php?ajax=1', // Keep ajax=1 for consistency with PHP check
        method: 'POST',
        data: {
            action: 'load_students', // Changed action name
            dept_id: deptId,
            tech_id: techId,
            sess_id: sessId,
            fee_filter: feeFilt, // Pass fee filter
            csrf_token: <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>
        },
        success: function(resp) {
            if (resp.success) {
                $('#studentListing').html(resp.html);
            } else {
                $('#studentListing').html('<div class="alert alert-danger p-2 small m-2">Failed to load students.</div>');
            }
        },
        error: () => {
            $('#studentListing').html('<div class="alert alert-danger p-2 small m-2">Server unreachable.</div>');
        }
    });
}

// AJAX Batch Print - Open in New Tab
function printSelected() {
    const selected = [];
    $('.student-checkbox:checked').each(function() {
        selected.push($(this).val());
    });
    
    if (selected.length === 0) {
        if (typeof showToast === 'function') showToast('Please select at least one student.', 'warning');
        else alert('Please select at least one student.');
        return;
    }
    
    const feeFilt = $('#feeFilter').val();
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'id_card_print.php';
    form.target = '_blank';

    {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'ids';
        input.value = selected.join(',');
        form.appendChild(input);
    }

    {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'fee_filter';
        input.value = feeFilt || '';
        form.appendChild(input);
    }

    {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'csrf_token';
        input.value = <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>;
        form.appendChild(input);
    }
    
    document.body.appendChild(form);
    form.submit();
    form.remove();
    if (typeof showToast === 'function') showToast('Generating print batch...', 'success');
}

function toggleAllStudents(master) {
    $('.student-checkbox').prop('checked', $(master).is(':checked'));
}

function previewSigFile(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            let imgWrap = document.getElementById('pvSigImgWrap');
            imgWrap.innerHTML = `<img src="${e.target.result}" id="pvSigImg" alt="Signature">`;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

</script>
