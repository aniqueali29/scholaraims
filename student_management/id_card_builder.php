<?php
ob_start();
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');

// Security Check
$institution = requireInstitutionApproval($conn);
if (!isModuleEnabled('id_cards', $institution)) {
    echo "<script>if(typeof showToast === 'function') showToast('Module Disabled: Student ID Card Builder is currently inactive.', 'warning'); window.location.href='index.php';</script>";
    exit;
}
$inst_id = $institution['id'];

// 1. Self-Healing Migration: Create id_card_configs table
$conn->query("CREATE TABLE IF NOT EXISTS id_card_configs (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  institution_id    INT NOT NULL,
  card_title        VARCHAR(100) DEFAULT 'STUDENT ID CARD',
  validity_label    VARCHAR(50)  DEFAULT 'Valid Thru',
  show_photo        TINYINT(1)   DEFAULT 1,
  show_qr           TINYINT(1)   DEFAULT 1,
  show_logo         TINYINT(1)   DEFAULT 1,
  show_roll         TINYINT(1)   DEFAULT 1,
  show_department   TINYINT(1)   DEFAULT 1,
  show_program      TINYINT(1)   DEFAULT 1,
  show_blood_group  TINYINT(1)   DEFAULT 0,
  show_phone        TINYINT(1)   DEFAULT 0,
  header_bg_color   VARCHAR(10)  DEFAULT '#1e3a8a',
  header_text_color VARCHAR(10)  DEFAULT '#ffffff',
  accent_color      VARCHAR(10)  DEFAULT '#2563eb',
  card_bg_color     VARCHAR(10)  DEFAULT '#ffffff',
  footer_bg_color   VARCHAR(10)  DEFAULT '#1e3a8a',
  footer_text_color VARCHAR(10)  DEFAULT '#ffffff',
  show_border       TINYINT(1)   DEFAULT 0,
  border_color      VARCHAR(10)  DEFAULT '#000000',
  signature_path    VARCHAR(255) DEFAULT NULL,
  signature_height  INT          DEFAULT 30,
  logo_bg_color     VARCHAR(10)  DEFAULT '#ffffff',
  show_logo_bg      TINYINT(1)   DEFAULT 1,
  back_terms        TEXT         DEFAULT '1. This card is non-transferable.\n2. Loss must be reported immediately.\n3. Misuse of this card is a punishable offense.',
  show_back_blood   TINYINT(1)   DEFAULT 1,
  show_back_session TINYINT(1)   DEFAULT 1,
  show_back_dates   TINYINT(1)   DEFAULT 1,
  show_back_address TINYINT(1)   DEFAULT 1,
  show_back_phone   TINYINT(1)   DEFAULT 1,
  expiry_months     INT          DEFAULT 24,
  back_footer_bg_color   VARCHAR(20) DEFAULT '#1e3a8a',
  back_footer_text_color VARCHAR(20) DEFAULT '#ffffff',
  show_back_fees    TINYINT(1)   DEFAULT 1,
  back_footer_text  VARCHAR(255) DEFAULT 'This card is the property of the institution.',
  signature_label   VARCHAR(100) DEFAULT 'Principal / Controller',
  footer_text       VARCHAR(255) DEFAULT 'If found, please return to the institution.',
  updated_at        TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_inst (institution_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Schema Patch for Footer Colors
$chkFbg = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'footer_bg_color'");
if ($chkFbg->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN footer_bg_color VARCHAR(10) DEFAULT '#1e3a8a' AFTER card_bg_color");
}
$chkFtx = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'footer_text_color'");
if ($chkFtx->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN footer_text_color VARCHAR(10) DEFAULT '#ffffff' AFTER footer_bg_color");
}
$chkBdr = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'show_border'");
if ($chkBdr->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN show_border TINYINT(1) DEFAULT 0 AFTER footer_text_color");
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN border_color VARCHAR(10) DEFAULT '#000000' AFTER show_border");
}
$chkSig = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'signature_path'");
if ($chkSig->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN signature_path VARCHAR(255) DEFAULT NULL AFTER border_color");
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN signature_height INT DEFAULT 30 AFTER signature_path");
}
$chkLbg = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'logo_bg_color'");
if ($chkLbg->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN logo_bg_color VARCHAR(10) DEFAULT '#ffffff' AFTER signature_height");
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN show_logo_bg TINYINT(1) DEFAULT 1 AFTER logo_bg_color");
}
$chkBack = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'back_terms'");
if ($chkBack->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN back_terms TEXT DEFAULT '1. This card is non-transferable.\\n2. Loss must be reported immediately.\\n3. Misuse of this card is a punishable offense.' AFTER show_logo_bg");
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN show_back_blood TINYINT(1) DEFAULT 1 AFTER back_terms");
}
$chkExt = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'back_footer_text'");
if ($chkExt->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN show_back_session TINYINT(1) DEFAULT 1 AFTER show_back_blood");
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN show_back_dates TINYINT(1) DEFAULT 1 AFTER show_back_session");
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN show_back_address TINYINT(1) DEFAULT 1 AFTER show_back_dates");
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN show_back_phone TINYINT(1) DEFAULT 1 AFTER show_back_address");
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN back_footer_text VARCHAR(255) DEFAULT 'This card is the property of the institution.' AFTER show_back_phone");
}
$chkExp = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'expiry_months'");
if ($chkExp->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN expiry_months INT DEFAULT 24 AFTER show_back_phone");
}
$chkBackCol = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'back_footer_bg_color'");
if ($chkBackCol->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN back_footer_bg_color VARCHAR(20) DEFAULT '#1e3a8a' AFTER expiry_months");
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN back_footer_text_color VARCHAR(20) DEFAULT '#ffffff' AFTER back_footer_bg_color");
}
$chkFees = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'show_back_fees'");
if ($chkFees->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN show_back_fees TINYINT(1) DEFAULT 1 AFTER back_footer_text_color");
}
$chkStyle = $conn->query("SHOW COLUMNS FROM id_card_configs LIKE 'logo_style'");
if ($chkStyle->num_rows == 0) {
    $conn->query("ALTER TABLE id_card_configs ADD COLUMN logo_style VARCHAR(20) DEFAULT 'normal' AFTER show_logo");
}

// 2. Fetch current config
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
    
    // Check if AJAX
    $isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');
    
    if ($isAjax) {
        error_reporting(0); // Silence any notices/warnings for clean JSON
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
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
        
        // Handle Signature Upload
        $sig_path = $config['signature_path'];
        if (isset($_FILES['signature_img']) && $_FILES['signature_img']['error'] === 0) {
            $dir = '../uploads/institutions/signatures/';
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            $ext = pathinfo($_FILES['signature_img']['name'], PATHINFO_EXTENSION);
            $new_name = 'sig_' . $inst_id . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['signature_img']['tmp_name'], $dir . $new_name)) {
                $sig_path = 'uploads/institutions/signatures/' . $new_name;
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
                            <input class="form-check-input" type="checkbox" id="selectAllStudents" onclick="toggleAllStudents(this)">
                            <label class="form-check-label small fw-bold" for="selectAllStudents">Select All</label>
                        </div>
                        <span class="badge bg-primary rounded-pill">'.$res->num_rows.'</span>
                      </div>';
            while ($s = $res->fetch_assoc()) {
                $html .= '<div class="list-group-item d-flex align-items-center gap-3 py-2">
                            <input type="checkbox" class="form-check-input student-checkbox" name="student_ids[]" value="'.$s['id'].'">
                            <div class="flex-grow-1">
                                <div class="fw-bold small">'.htmlspecialchars($s['name']).'</div>
                                <div class="text-muted" style="font-size:0.7rem;">'.htmlspecialchars($s['roll_no']).'</div>
                            </div>
                          </div>';
            }
            $html .= '<div class="py-3 sticky-bottom bg-white border-top">
                        <button type="button" onclick="printSelected()" class="btn btn-primary w-100 fw-bold">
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
        $redirect_url = "id_card_print.php?ids=$ids_str";
        if (!empty($fee_filter)) {
            $redirect_url .= "&fee_filter=" . urlencode($fee_filter);
        }
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'redirect' => $redirect_url]); // nosemgrep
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
<style>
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
    .sig-line { width: 80px; height: 1.5px; background: #94a3b8; margin: 2px auto; }
    .sig-auth-label { font-size: .57rem; font-weight: 800; color: #334155; text-transform: uppercase; letter-spacing: .08rem; margin-top: 4px; line-height: 1; }

    .card-foot { height: 25px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; padding: 0 20px; background: #1a2e6e; }
    .foot-address { font-size: .52rem; font-weight: 600; color: rgba(255,255,255,.9); text-align: center; letter-spacing: .02em; }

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
                <button type="button" class="btn btn-sm btn-light border fw-bold text-primary" onclick="loadModule('students.php')">
                    <i class="fas fa-arrow-left me-1"></i> Back to Students
                </button>
            </div>
            
            <form id="idCardForm" data-ajax-self>

                <input type="hidden" name="action" value="save_config">
                <div class="id-card-body">
                    
                    <div class="id-section-title"><i class="ti ti-id"></i> Card Identity</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="id-label">Top Banner Title</label>
                            <input type="text" name="card_title" class="id-input" value="<?= htmlspecialchars($config['card_title']) ?>" oninput="updatePreview()">
                        </div>
                        <div class="col-md-6">
                            <label class="id-label">Validity Label</label>
                            <input type="text" name="validity_label" class="id-input" value="<?= htmlspecialchars($config['validity_label']) ?>" oninput="updatePreview()">
                        </div>
                        <div class="col-md-12">
                            <label class="id-label">Footer Notice / Instructions</label>
                            <input type="text" name="footer_text" class="id-input" value="<?= htmlspecialchars($config['footer_text']) ?>" oninput="updatePreview()">
                        </div>
                    </div>

                    <div class="id-section-title"><i class="ti ti-palette"></i> Colors & Theme</div>
                    <div class="color-picker-grid">
                        <div class="color-box">
                            <input type="color" name="header_bg_color" value="<?= $config['header_bg_color'] ?>" oninput="updatePreview()">
                            <span class="id-label mb-0">Header BG</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="header_text_color" value="<?= $config['header_text_color'] ?>" oninput="updatePreview()">
                            <span class="id-label mb-0">Header Text</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="accent_color" value="<?= $config['accent_color'] ?>" oninput="updatePreview()">
                            <span class="id-label mb-0">Field Labels</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="card_bg_color" value="<?= $config['card_bg_color'] ?>" oninput="updatePreview()">
                            <span class="id-label mb-0">Card Surface</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="footer_bg_color" value="<?= $config['footer_bg_color'] ?? '#1e3a8a' ?>" oninput="updatePreview()">
                            <span class="id-label mb-0">Footer BG</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="footer_text_color" value="<?= $config['footer_text_color'] ?? '#ffffff' ?>" oninput="updatePreview()">
                            <span class="id-label mb-0">Footer Text</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="border_color" value="<?= $config['border_color'] ?? '#000000' ?>" oninput="updatePreview()">
                            <span class="id-label mb-0">Border Color</span>
                        </div>
                        <div class="color-box">
                            <input type="color" name="logo_bg_color" value="<?= $config['logo_bg_color'] ?? '#ffffff' ?>" oninput="updatePreview()">
                            <span class="id-label mb-0">Logo Box BG</span>
                        </div>
                    </div>

                    <div class="id-section-title"><i class="ti ti-layout"></i> Component Toggles</div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Scale Student Photo</span>
                                <input type="checkbox" name="show_photo" <?= $config['show_photo'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Enable Verification QR</span>
                                <input type="checkbox" name="show_qr" <?= $config['show_qr'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Display Roll Number</span>
                                <input type="checkbox" name="show_roll" <?= $config['show_roll'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Institution Logo</span>
                                <input type="checkbox" name="show_logo" <?= $config['show_logo'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-label">Logo Style</label>
                            <select name="logo_style" class="id-input" onchange="updatePreview()">
                                <option value="normal" <?= ($config['logo_style'] ?? 'normal') === 'normal' ? 'selected' : '' ?>>Standard Logo</option>
                                <option value="small" <?= ($config['logo_style'] ?? 'normal') === 'small' ? 'selected' : '' ?>>Compact / Small Logo</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Student Department</span>
                                <input type="checkbox" name="show_department" <?= $config['show_department'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Program / Course</span>
                                <input type="checkbox" name="show_program" <?= $config['show_program'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Enable Card Border</span>
                                <input type="checkbox" name="show_border" <?= $config['show_border'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Logo BG Box</span>
                                <input type="checkbox" name="show_logo_bg" <?= $config['show_logo_bg'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                    </div>

                    <div class="id-section-title"><i class="ti ti-signature"></i> Authority</div>
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="id-label">Signature Label (e.g. Principal)</label>
                            <input type="text" name="signature_label" class="id-input" value="<?= htmlspecialchars($config['signature_label']) ?>" oninput="updatePreview()">
                        </div>
                        <div class="col-md-6">
                            <label class="id-label">Upload Signature Image</label>
                            <input type="file" name="signature_img" class="id-input" accept="image/*" onchange="previewSigFile(this)">
                        </div>
                        <div class="col-md-6">
                            <label class="id-label">Signature Height (px): <span id="sigHVal"><?= $config['signature_height'] ?></span></label>
                            <input type="range" name="signature_height" class="form-range" min="10" max="100" value="<?= $config['signature_height'] ?>" oninput="document.getElementById('sigHVal').innerText=this.value; updatePreview();">
                        </div>
                    </div>

                    <div class="id-section-title"><i class="ti ti-layout-sidebar-right"></i> Back Side Content</div>
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="id-label">Instructions / Terms (Back Side)</label>
                            <textarea name="back_terms" class="id-input" rows="4" oninput="updatePreview()"><?= htmlspecialchars($config['back_terms']) ?></textarea>
                        </div>
                        <div class="col-md-12">
                            <label class="id-label">Back Side Footer Notice</label>
                            <input type="text" name="back_footer_text" class="id-input" value="<?= htmlspecialchars($config['back_footer_text'] ?? 'This card is the property of the institution.') ?>" oninput="updatePreview()">
                        </div>
                        <div class="col-md-12">
                            <div class="color-picker-grid mt-1">
                                <div class="color-box">
                                    <input type="color" name="back_footer_bg_color" value="<?= $config['back_footer_bg_color'] ?? '#1e3a8a' ?>" oninput="updatePreview()">
                                    <div>
                                        <div class="small fw-bold">Footer BG</div>
                                        <div class="text-muted" style="font-size:0.65rem">Back Side</div>
                                    </div>
                                </div>
                                <div class="color-box">
                                    <input type="color" name="back_footer_text_color" value="<?= $config['back_footer_text_color'] ?? '#ffffff' ?>" oninput="updatePreview()">
                                    <div>
                                        <div class="small fw-bold">Footer Text</div>
                                        <div class="text-muted" style="font-size:0.65rem">Back Side</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <label class="id-label">Card Expiry Duration (from Issue Date)</label>
                            <select name="expiry_months" class="id-input" onchange="updatePreview()">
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
                                <input type="checkbox" name="show_back_session" <?= $config['show_back_session'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Issue/Expiry Dates</span>
                                <input type="checkbox" name="show_back_dates" <?= $config['show_back_dates'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Student Address</span>
                                <input type="checkbox" name="show_back_address" <?= $config['show_back_address'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Phone Number</span>
                                <input type="checkbox" name="show_back_phone" <?= $config['show_back_phone'] ? 'checked' : '' ?> onchange="updatePreview()">
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="id-toggle">
                                <span>Show Fee Status</span>
                                <input type="checkbox" name="show_back_fees" <?= ($config['show_back_fees'] ?? 1) ? 'checked' : '' ?> onchange="updatePreview()">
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
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill py-1 px-3" onclick="flipCard()">
                    <i class="ti ti-refresh"></i> Flip Card
                </button>
            </div>
            
            <div class="pv-wrapper">
                <div class="pv-scale-box">
                    <div id="pvCardContainer" onclick="flipCard()">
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
                                    <div class="photo-frame" id="pvPhotoFrame" style="background: #fff; border: 2px solid #1e3a8a;">
                                        <img src="assets/img/student_default.png" alt="Demo Student" style="width: 100%; height: 100%; object-fit: cover;">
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
                                        <div id="pvSigImgWrap" style="height: <?= $config['signature_height'] ?>px; display: flex; align-items: flex-end; justify-content: center;">
                                            <?php if (!empty($config['signature_path'])): ?>
                                                <img src="../<?= $config['signature_path'] ?>" id="pvSigImg" style="height: 100%; object-fit: contain;">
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
                           <div style="padding: 24px; height: 100%; display: flex; flex-direction: column; position: relative; background: #fff;">
                                <h4 style="font-size: 1.15rem; font-weight: 800; color: #1e3a8a; border-bottom: 2px solid #1e3a8a; padding-bottom: 8px; margin-bottom: 15px;" id="backHdr">IMPORTANT INSTRUCTIONS</h4>
                                <div style="font-size: 0.9rem; color: #475569; line-height: 1.8; white-space: pre-line; flex-grow: 1;" id="pvBackTerms">
                                    <?= htmlspecialchars($config['back_terms']) ?>
                                </div>
                                <div style="margin: 10px 0; display: flex; flex-direction: column; gap: 4px;">
                                    <div id="pvBackSessRow" style="font-size: 0.75rem; color: #334155; font-weight: 600;">Academic Session: 2025-2026</div>
                                    <div id="pvBackDateRow" style="font-size: 0.7rem; color: #64748b;">Issued: <?= date('M d, Y') ?> | Expires: Jun 30, 2028</div>
                                    <div id="pvBackAddrRow" style="font-size: 0.7rem; color: #64748b; font-style: italic;">Address: 123 Education Square, North Campus, Karachi, Pakistan.</div>
                                </div>
                                
                                <div id="pvBackFeesRow" style="margin-top: 5px; display: flex; align-items: center; gap: 8px;">
                                    <div style="font-size: 0.7rem; color: #475569; font-weight: 600;">Fee Status:</div>
                                    <div style="background: #ecfdf5; color: #065f46; font-size: 0.65rem; font-weight: 800; padding: 2px 8px; border-radius: 4px; border: 1px solid #a7f3d0; text-transform: uppercase; letter-spacing: 0.05em;">Full Paid</div>
                                    <div style="font-size: 0.65rem; color: #64748b; font-style: italic;">(Rs. 45,000)</div>
                                </div>
                                
                                 <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-top: 10px; padding-top: 10px; border-top: 1px solid #e2e8f0; z-index:1;">
                                     <div style="text-align: right; width: 100%;" id="pvBackPhone">
                                        <div style="font-size: 0.65rem; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.05em;">Contact Phone</div>
                                        <div style="font-size: 1rem; font-weight: 700; color: #1e3a8a;">+92-300-1234567</div>
                                     </div>
                                </div>
                                
                                <div style="height: 30px; background: #1e3a8a; margin: auto -24px -24px -24px; display: flex; align-items: center; justify-content: center;" id="backFoot">
                                    <span style="font-size: 0.65rem; color: #fff; letter-spacing: 0.15em; font-weight: 700; text-transform: uppercase;" id="pvBackFooterText"><?= htmlspecialchars($config['back_footer_text'] ?? 'Scannable Security Card') ?></span>
                                </div>

                                <!-- Minimal Watermark on Back -->
                                <img src="../<?= $institution['logo_path'] ?>" style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 140px; opacity: 0.05; pointer-events: none;">
                           </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- BATCH PRINT PANEL -->
            <div class="sp-panel mt-4">
                <div class="sp-panel-header">
                    <div class="sp-panel-icon" style="background:#f0fdf4;color:#16a34a;"><i class="ti ti-printer"></i></div>
                    <h5 class="sp-panel-title">Print Batch Selector</h5>
                </div>
                <div class="sp-panel-body" style="padding:15px;">
                    <form id="listingForm" action="id_card_builder.php" method="POST" data-ajax-self>

                        <input type="hidden" name="action" value="print_batch">
                        <p class="text-muted small mb-3">Load students by department to generate print-ready cards for the entire batch.</p>
                        <div class="row g-2 mb-3">
                            <div class="col-12">
                                <label class="small fw-bold text-muted mb-1">Filter by Department</label>
                                <select id="printDept" class="id-input" onchange="loadStudents()">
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
                                <select id="printTech" class="id-input" onchange="loadStudents()">
                                    <option value="">-- All --</option>
                                    <?php while($t = $techs->fetch_assoc()): ?>
                                        <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="small fw-bold text-muted mb-1">Session</label>
                                <select id="printSess" class="id-input" onchange="loadStudents()">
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
                                <select id="feeFilter" class="id-input" onchange="loadStudents()">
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
                        <div id="studentListing" style="max-height:350px; overflow-y:auto; display:none;">
                            <!-- AJAX injection -->
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
function flipCard() {
    document.getElementById('pvCardContainer').classList.toggle('is-flipped');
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
    pvPhotoCol.style.display = fd.get('show_photo') ? 'flex' : 'none';
    pvQrCol.style.display = fd.get('show_qr') ? 'flex' : 'none';
    pvLogoBox.style.display = fd.get('show_logo') ? 'flex' : 'none';
    pvWatermark.style.display = fd.get('show_logo') ? 'block' : 'none';
    
    document.getElementById('pvRollRow').style.display = fd.get('show_roll') ? 'flex' : 'none';
    document.getElementById('pvDeptRow').style.display = fd.get('show_department') ? 'flex' : 'none';
    document.getElementById('pvProgRow').style.display = fd.get('show_program') ? 'flex' : 'none';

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
    document.getElementById('pvBackSessRow').style.display = fd.get('show_back_session') ? 'block' : 'none';
    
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
    
    document.getElementById('pvBackDateRow').style.display = fd.get('show_back_dates') ? 'block' : 'none';
    document.getElementById('pvBackAddrRow').style.display = fd.get('show_back_address') ? 'block' : 'none';
    document.getElementById('pvBackPhone').style.display = fd.get('show_back_phone') ? 'block' : 'none';
    document.getElementById('pvBackFeesRow').style.display = fd.get('show_back_fees') ? 'flex' : 'none';
    const feeFilterCont = document.getElementById('feeFilterContainer');
    if (feeFilterCont) feeFilterCont.style.display = fd.get('show_back_fees') ? 'block' : 'none';
    document.getElementById('pvBackFooterText').innerText = fd.get('back_footer_text');
    
    // Colors
    const h_bg = fd.get('header_bg_color');
    const h_txt = fd.get('header_text_color');
    const c_bg = fd.get('card_bg_color');
    const accent = fd.get('accent_color');
    const f_bg = fd.get('footer_bg_color');
    const f_txt = fd.get('footer_text_color');
    const b_color = fd.get('border_color');
    const l_bg_color = fd.get('logo_bg_color');

    pvHeader.style.background = h_bg;
    pvHeader.style.color = h_txt;
    document.getElementById('pvInstName').style.color = h_txt;
    pvTitle.style.color = h_txt; 
    
    document.getElementById('pvFooterBox').style.background = f_bg;
    document.getElementById('pvFooter').style.color = f_txt;
    document.getElementById('pvPhotoFrame').style.borderColor = h_bg;
    document.getElementById('pvActiveChip').style.background = h_bg;

    const logoBox = document.getElementById('pvLogoBox');
    if (fd.get('show_logo_bg')) {
        logoBox.style.background = l_bg_color;
        logoBox.style.border = '1px solid #dde3ef';
    } else {
        logoBox.style.background = 'transparent';
        logoBox.style.border = 'none';
        logoBox.style.boxShadow = 'none';
    }
    
    pvCardFront.style.background = c_bg;
    
    // Apply Back Side Theme
    b_hdr.style.color = h_bg;
    b_hdr.style.borderColor = h_bg;

    const back_f_bg = fd.get('back_footer_bg_color');
    const back_f_tx = fd.get('back_footer_text_color');
    b_foot.style.background = back_f_bg;
    document.getElementById('pvBackFooterText').style.color = back_f_tx;
    
    // Apply border to the sides directly
    if (fd.get('show_border')) {
        pvCardFront.style.border = `2px solid ${b_color}`;
        pvCardBack.style.border  = `2px solid ${b_color}`;
    } else {
        pvCardFront.style.border = '1px solid #e2e8f0';
        pvCardBack.style.border  = '1px solid #e2e8f0';
    }
    document.getElementById('pvCardContainer').style.border = 'none';
    // Set fallback icon color if logo is missing
    const fbIcon = pvLogoBox.querySelector('i');
    if (fbIcon) fbIcon.style.color = h_bg;
    
    // Signature height
    const wrap = document.getElementById('pvSigImgWrap');
    if (wrap) wrap.style.height = fd.get('signature_height') + 'px';
    const pvSigText = document.getElementById('pvSigText');
    if (pvSigText) pvSigText.style.color = h_bg;
    
    // Accent colors for labels
    document.querySelectorAll('.info-lbl').forEach(lbl => lbl.style.color = accent);
}

// Initial update
updatePreview();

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
    
    $('#studentListing').show().html('<div class="p-4 text-center text-muted"><i class="ti ti-loader ti-spin ti-lg"></i> Getting students...</div>');
    
    $.ajax({
        url: 'id_card_builder.php?ajax=1', // Keep ajax=1 for consistency with PHP check
        method: 'POST',
        data: {
            action: 'load_students', // Changed action name
            dept_id: deptId,
            tech_id: techId,
            sess_id: sessId,
            fee_filter: feeFilt // Pass fee filter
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
    let redirectUrl = `id_card_print.php?ids=${selected.join(',')}`;
    if (feeFilt) {
        redirectUrl += `&fee_filter=${encodeURIComponent(feeFilt)}`;
    }
    
    // Open in NEW TAB
    window.open(redirectUrl, '_blank');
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
            imgWrap.innerHTML = `<img src="${e.target.result}" id="pvSigImg" style="height: 100%; object-fit: contain;">`;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function flipCard() {
    document.getElementById('pvCardContainer').classList.toggle('is-flipped');
}

// In updatePreview, handle signature height
const oldUpdatePreview = updatePreview;
updatePreview = function() {
    oldUpdatePreview();
    const fd = new FormData(document.getElementById('idCardForm'));
    const sigH = fd.get('signature_height');
    const wrap = document.getElementById('pvSigImgWrap');
    if (wrap) wrap.style.height = sigH + 'px';
};
</script>
