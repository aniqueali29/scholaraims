<?php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function registrationBuilderDeny($message = 'Access denied.', $statusCode = 403) {
    global $isAjax;
    http_response_code($statusCode);
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
    } else {
        echo "<div class='alert alert-danger m-4'>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</div>";
    }
    exit;
}

if (empty($_SESSION['user_id']) || (($_SESSION['role'] ?? '') === 'student')) {
    registrationBuilderDeny('Please sign in with a staff account.', 401);
}

// Security Check: Only institution admins/staff can manage registration form
$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

if (!checkPermission('registration_form')) {
    registrationBuilderDeny('You do not have permission to manage the registration form.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        registrationBuilderDeny('Invalid security token.');
    }
}

// Handle AJAX Actions
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    if ($action === 'add_step') {
        $title = $_POST['title'];
        $desc = $_POST['description'];
        
        $res = $conn->query("SELECT MAX(step_number) as max_step FROM reg_form_steps");
        $max = $res->fetch_assoc()['max_step'] ?? 0;
        $next = $max + 1;

        $stmt = $conn->prepare("INSERT INTO reg_form_steps (step_number, title, description, is_active) VALUES (?, ?, ?, 1)");
        $stmt->bind_param("iss", $next, $title, $desc);
        if ($stmt->execute()) {
            $new_id = $stmt->insert_id;
            logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_STEP_ADD", "Added registration step: $title (ID: $new_id)");
            echo json_encode(['success' => true, 'id' => $new_id]);
        } else echo json_encode(['success' => false, 'message' => $conn->error]);
        exit;
    }

    if ($action === 'add_field') {
        $stepId = $_POST['step_id'];
        $label = $_POST['label'];
        $name = $_POST['name'];
        $type = $_POST['type'] ?? 'text';
        $placeholder = $_POST['placeholder'] ?? '';
        $required = (isset($_POST['required']) && $_POST['required'] == 1) ? 1 : 0;
        $options = $_POST['options'] ?? '';
        $is_conditional = (isset($_POST['is_conditional']) && $_POST['is_conditional'] == 1) ? 1 : 0;
        $logic_rules = ($is_conditional && isset($_POST['logic_rules'])) ? $_POST['logic_rules'] : null;

        $stmt_m = $conn->prepare("SELECT MAX(sort_order) as max_sort FROM reg_form_fields WHERE step_id = ?");
        $stmt_m->bind_param("i", $stepId);
        $stmt_m->execute();
        $res = $stmt_m->get_result();
        $max = ($res && $row = $res->fetch_assoc()) ? ($row['max_sort'] ?? 0) : 0;
        $next = $max + 1;
        $stmt_m->close();

        $stmt = $conn->prepare("INSERT INTO reg_form_fields (step_id, field_label, field_name, field_type, placeholder, is_required, sort_order, field_options, is_conditional, logic_rules, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $stmt->bind_param("issssissis", $stepId, $label, $name, $type, $placeholder, $required, $next, $options, $is_conditional, $logic_rules);
        if ($stmt->execute()) {
            logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_FIELD_ADD", "Added field '$label' ($name) to step ID: $stepId");
            echo json_encode(['success' => true]);
        } else echo json_encode(['success' => false, 'message' => $conn->error]);
        exit;
    }

    if ($action === 'update_field') {
        $id = intval($_POST['id']);
        $label = $_POST['label'];
        $name = $_POST['name'];
        $type = $_POST['type'] ?? 'text';
        $placeholder = $_POST['placeholder'] ?? '';
        $required = (isset($_POST['required']) && $_POST['required'] == 1) ? 1 : 0;
        $options = $_POST['options'] ?? '';
        $is_conditional = (isset($_POST['is_conditional']) && $_POST['is_conditional'] == 1) ? 1 : 0;
        $logic_rules = ($is_conditional && isset($_POST['logic_rules'])) ? $_POST['logic_rules'] : null;

        $stmt = $conn->prepare("UPDATE reg_form_fields SET field_label = ?, field_name = ?, field_type = ?, placeholder = ?, is_required = ?, field_options = ?, is_conditional = ?, logic_rules = ? WHERE id = ?");
        $stmt->bind_param("ssssisisi", $label, $name, $type, $placeholder, $required, $options, $is_conditional, $logic_rules, $id);
        if ($stmt->execute()) {
            logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_FIELD_UPDATE", "Updated field '$label' ($name) ID: $id");
            echo json_encode(['success' => true]);
        } else echo json_encode(['success' => false, 'message' => $conn->error]);
        exit;
    }

    if ($action === 'delete_field') {
        $id = intval($_POST['id']);
        // Fetch info for logging
        $stmt_chk = $conn->prepare("SELECT field_label, field_name FROM reg_form_fields WHERE id = ?");
        $stmt_chk->bind_param("i", $id);
        $stmt_chk->execute();
        $f_chk = $stmt_chk->get_result();
        $f_info = ($f_chk && $r = $f_chk->fetch_assoc()) ? $r : [];
        $f_label = $f_info['field_label'] ?? 'Unknown';
        $stmt_chk->close();

        $stmt_del = $conn->prepare("DELETE FROM reg_form_fields WHERE id = ?");
        $stmt_del->bind_param("i", $id);
        $stmt_del->execute();
        $stmt_del->close();

        logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_FIELD_DELETE", "Deleted registration field: $f_label (ID: $id)");
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'toggle_session') {
        $sessionId = intval($_POST['session_id']);
        $status = $_POST['status'] ? 1 : 0;
        $stmt_cfg = $conn->prepare("INSERT INTO reg_session_configs (session_id, is_registration_open) VALUES (?, ?) ON DUPLICATE KEY UPDATE is_registration_open = ?");
        $stmt_cfg->bind_param("iii", $sessionId, $status, $status);
        $stmt_cfg->execute();
        $stmt_cfg->close();
        
        $stmt_s = $conn->prepare("SELECT name FROM academic_sessions WHERE id = ?");
        $stmt_s->bind_param("i", $sessionId);
        $stmt_s->execute();
        $s_chk = $stmt_s->get_result();
        $s_name = ($s_chk && $r = $s_chk->fetch_assoc()) ? $r['name'] : "ID: $sessionId";
        $stmt_s->close();

        logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_SESSION_TOGGLE", "Toggled registration " . ($status ? 'ON' : 'OFF') . " for session: $s_name");
        
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'toggle_global_registration') {
        $status = $_POST['status'] ? 1 : 0;
        $stmt_g = $conn->prepare("UPDATE institutions SET is_registration_active = ? WHERE id = ?");
        $stmt_g->bind_param("ii", $status, $inst_id);
        if ($stmt_g->execute()) {
            logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_GLOBAL_TOGGLE", "Toggled global registration portal " . ($status ? 'ON' : 'OFF'));
            // Clear session cache
            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }
        }
        $stmt_g->close();
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'delete_step') {
        $id = intval($_POST['id']);
        $conn->begin_transaction();
        try {
            // Delete associated fields first
            $stmt_f = $conn->prepare("DELETE FROM reg_form_fields WHERE step_id = ?");
            $stmt_f->bind_param("i", $id);
            $stmt_f->execute();
            $stmt_f->close();

            // Delete the step
            $stmt_s = $conn->prepare("DELETE FROM reg_form_steps WHERE id = ?");
            $stmt_s->bind_param("i", $id);
            $stmt_s->execute();
            $stmt_s->close();
            
            // Reorder remaining steps
            $res = $conn->query("SELECT id FROM reg_form_steps ORDER BY step_number ASC");
            $stmt_u = $conn->prepare("UPDATE reg_form_steps SET step_number = ? WHERE id = ?");
            $i = 1;
            while($row = $res->fetch_assoc()) {
                $step_id_val = intval($row['id']);
                $stmt_u->bind_param("ii", $i, $step_id_val);
                $stmt_u->execute();
                $i++;
            }
            $stmt_u->close();
            
            $conn->commit();
            logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_STEP_DELETE", "Deleted registration step ID: $id and reordered remaining steps.");
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'reorder_steps') {
        $order = $_POST['order']; // Array of step IDs
        $stmt_o = $conn->prepare("UPDATE reg_form_steps SET step_number = ? WHERE id = ?");
        foreach ($order as $index => $id) {
            $stepNumber = $index + 1;
            $step_id_val = intval($id);
            $stmt_o->bind_param("ii", $stepNumber, $step_id_val);
            $stmt_o->execute();
        }
        $stmt_o->close();
        logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_STEP_REORDER", "Reordered registration form steps.");
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'reorder_fields') {
        $order = $_POST['order']; // Array of field IDs
        $stmt_rf = $conn->prepare("UPDATE reg_form_fields SET sort_order = ? WHERE id = ?");
        foreach ($order as $index => $id) {
            $sortOrder = $index + 1;
            $field_id_val = intval($id);
            $stmt_rf->bind_param("ii", $sortOrder, $field_id_val);
            $stmt_rf->execute();
        }
        $stmt_rf->close();
        logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_FIELD_REORDER", "Reordered fields in a registration step.");
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'reset_to_default') {
        $conn->begin_transaction();
        try {
            // Clear ALL existing fields and steps
            $conn->query("DELETE FROM reg_form_fields");
            $conn->query("DELETE FROM reg_form_steps");

            // Default steps definition
            $defaultSteps = [
                [
                    'number' => 1,
                    'title'  => 'Personal Details',
                    'desc'   => 'Provide your personal and contact information.',
                    'fields' => [
                        ['Full Name',         'full_name',       'text',     'e.g. Ali Hassan',        1, null],
                        ['Father Name',       'father_name',     'text',     'e.g. Hassan Ali',        1, null],
                        ['Date of Birth',     'date_of_birth',   'date',     '',                       1, null],
                        ['Gender',            'gender',          'dropdown', 'Select Gender',          1, 'Male,Female,Other'],
                        ['CNIC / B-Form No.', 'cnic',            'text',     'e.g. 35201-1234567-1',   1, null],
                        ['Email Address',     'email',           'email',    'e.g. ali@email.com',     1, null],
                        ['Phone Number',      'phone',           'tel',      'e.g. 03001234567',       1, null],
                        ['Home Address',      'address',         'textarea', 'Enter full home address', 0, null],
                    ],
                ],
                [
                    'number' => 2,
                    'title'  => 'Academic Information',
                    'desc'   => 'Provide your previous academic records.',
                    'fields' => [
                        ['Previous Qualification', 'prev_qualification', 'text',     'e.g. Matric, FSc',              1, null],
                        ['Board / University',     'board_university',   'text',     'e.g. FBISE',                    1, null],
                        ['Passing Year',           'passing_year',       'number',   'e.g. 2023',                     1, null],
                        ['Obtained Marks',         'obtained_marks',     'number',   'e.g. 850',                      0, null],
                        ['Total Marks',            'total_marks',        'number',   'e.g. 1100',                     0, null],
                    ],
                ],
                [
                    'number' => 3,
                    'title'  => 'Document Upload',
                    'desc'   => 'Upload required supporting documents.',
                    'fields' => [
                        ['Profile Photo',           'profile_photo',   'file', 'Upload passport-size photo', 1, null],
                        ['CNIC / B-Form Copy',      'cnic_copy',       'file', 'Upload scanned copy',        1, null],
                        ['Previous Marksheet',      'prev_marksheet',  'file', 'Upload marksheet / DMC',     1, null],
                    ],
                ],
                [
                    'number' => 4,
                    'title'  => 'Review & Submit',
                    'desc'   => 'Review all provided information before final submission.',
                    'fields' => [
                        ['Terms & Conditions', 'terms_agreed', 'checkbox', 'I agree to the terms and conditions', 1, null],
                    ],
                ],
            ];

            foreach ($defaultSteps as $s) {
                $stmt = $conn->prepare("INSERT INTO reg_form_steps (step_number, title, description, is_active) VALUES (?, ?, ?, 1)");
                $stmt->bind_param('iss', $s['number'], $s['title'], $s['desc']);
                $stmt->execute();
                $stepId = $stmt->insert_id;
                $sort = 1;
                foreach ($s['fields'] as $f) {
                    $stmt2 = $conn->prepare("INSERT INTO reg_form_fields (step_id, field_label, field_name, field_type, placeholder, is_required, sort_order, field_options, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
                    $stmt2->bind_param('issssiss', $stepId, $f[0], $f[1], $f[2], $f[3], $f[4], $sort, $f[5]);
                    $stmt2->execute();
                    $sort++;
                }
            }

            $conn->commit();
            logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_RESET", "Reset registration form to default configuration.");
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'rename_step') {
        $id = intval($_POST['id']);
        $title = $_POST['title'];
        $stmt = $conn->prepare("UPDATE reg_form_steps SET title = ? WHERE id = ?");
        $stmt->bind_param("si", $title, $id);
        if ($stmt->execute()) {
            logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_STEP_RENAME", "Renamed step ID: $id to '$title'");
            echo json_encode(['success' => true]);
        } else echo json_encode(['success' => false, 'message' => $conn->error]);
        exit;
    }

    if ($action === 'save_payment_settings') {
        $fee = floatval($_POST['registration_fee'] ?? 0);
        $bank = $_POST['bank_details'] ?? '';
        $support = $_POST['support_link'] ?? '';
        $enablePayment = isset($_POST['enable_registration_payment']) ? 1 : 0;
        
        $stmt = $conn->prepare("UPDATE institutions SET registration_fee = ?, challan_instructions = ?, support_link = ?, enable_registration_payment = ? WHERE id = ?");
        $stmt->bind_param("dssii", $fee, $bank, $support, $enablePayment, $inst_id);
        if ($stmt->execute()) {
            logAdminAction($conn, $inst_id, $_SESSION['email'], "REG_PAYMENT_CONFIG", "Updated registration payment settings. Fee: $fee, Payment Enabled: " . ($enablePayment ? 'Yes' : 'No'));
            // Clear session cache
            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }
            echo json_encode(['success' => true]);
        } else {
             echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit;
    }
}

// Fetch Institution Info for Payment Settings
$instRes = $conn->prepare("SELECT registration_fee, challan_instructions, bank_details, support_link, currency_symbol, currency_name, is_registration_active, enable_registration_payment FROM institutions WHERE id = ?");
$instRes->bind_param("i", $inst_id);
$instRes->execute();
$instData = $instRes->get_result()->fetch_assoc();
$currencySymbol = !empty($instData['currency_symbol']) ? $instData['currency_symbol'] : 'Rs.';
$isRegActive = isset($instData['is_registration_active']) ? $instData['is_registration_active'] : 0;
$enablePayment = isset($instData['enable_registration_payment']) ? $instData['enable_registration_payment'] : 1;

// Fetch Data
$steps = [];
$res = $conn->query("SELECT * FROM reg_form_steps ORDER BY step_number ASC");
while ($row = $res->fetch_assoc()) {
    $row['fields'] = [];
    $sid = intval($row['id']);
    $fres = $conn->query("SELECT * FROM reg_form_fields WHERE step_id = $sid ORDER BY sort_order ASC");
    while ($f = $fres->fetch_assoc()) $row['fields'][] = $f;
    $steps[] = $row;
}

$sessions = [];
$sres = $conn->query("SELECT s.*, c.is_registration_open FROM academic_sessions s LEFT JOIN reg_session_configs c ON s.id = c.session_id ORDER BY s.id DESC");
while ($row = $sres->fetch_assoc()) $sessions[] = $row;

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Registration Form Builder | Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>

    <style nonce="<?= CSP_NONCE ?>">
        body { 
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
            background-color: #f8fafc;
        }
        .builder-container { max-width: 100%; margin: 0 auto; padding: 25px; }
        .builder-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .head-header { font-weight: 500; letter-spacing: -0.5px; color: #1e293b; margin: 0; }
        .btn-portal { 
            background: #4f46e5; color: white; border-radius: 50px; padding: 12px 28px; font-weight: 500; 
            box-shadow: 0 10px 15px -3px rgba(79, 70, 229, 0.3); border: none; transition: all 0.3s;
            cursor: pointer; display: inline-flex; align-items: center; gap: 8px; text-decoration: none;
            font-size: 0.9rem;
        }
        .btn-portal:hover { background: #4338ca; color: white; transform: translateY(-1px); box-shadow: 0 12px 20px -3px rgba(79, 70, 229, 0.4); }

        .builder-card { background: white; border-radius: 16px; border: 1px solid #f1f5f9; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); margin-bottom: 20px; overflow: hidden; }
        .builder-card-header { padding: 15px 20px; border-bottom: 1px solid #e2e8f0; background: #fdfdfd; display: flex; justify-content: space-between; align-items: center; }
        .builder-card-body { padding: 20px; }
        .step-item { border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 15px; }
        .step-header { background: #f8faff; padding: 12px 15px; cursor: pointer; display: flex; justify-content: space-between; align-items: center; font-weight: 600; }
        .step-fields { padding: 15px; display: none; background: white; }
        .step-fields.active { display: block; border-top: 1px solid #e2e8f0; }
        .builder-btn { padding: 8px 16px; border-radius: 6px; border: 1px solid transparent; cursor: pointer; font-weight: 600; font-size: 0.85rem; transition: all 0.2s; }
        .builder-btn-primary { background: #2563eb; color: white; }
        .builder-btn-primary:hover { background: #1d4ed8; }
        .builder-btn-danger { background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; }
        .builder-btn-danger:hover { background: #fecaca; }
        .builder-btn-sm { padding: 4px 10px; font-size: 0.75rem; }
        .builder-input, .builder-select { padding: 8px 12px; border: 1px solid #e2e8f0; border-radius: 6px; outline: none; width: 100%; font-size: 0.9rem; }
        .builder-input:focus { border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37,99,235,0.1); }
        

        .sortable-ghost { background-color: #f1f5f9; border: 2px dashed #2563eb; opacity: 0.5; }
        .drag-handle:hover { color: #2563eb !important; cursor: move; }

        .field-table { width: 100%; border-collapse: collapse; }
        .field-table th { text-align: left; font-size: 0.75rem; color: #64748b; padding: 10px; border-bottom: 2px solid #f1f5f9; text-transform: uppercase; }
        .field-table td { padding: 12px 10px; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; }
        
        /* Modal Style Override */
        .builder-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; }
        .builder-modal.is-open { display: flex; }
        .builder-modal-content { background: white; padding: 25px; border-radius: 12px; width: 100%; max-width: 500px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1); }
        .builder-page-icon { font-size: 1.8rem; }
        .builder-subtitle { color: #64748b; font-weight: 600; font-size: 0.9rem; }
        .builder-title-sm { margin: 0; font-size: 1.1rem; }
        .builder-actions { display: flex; gap: 10px; align-items: center; }
        .builder-reset-btn { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
        .builder-sky-btn { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
        .builder-btn-icon { margin-right: 5px; }
        .builder-empty { text-align: center; padding: 40px; color: #64748b; }
        .builder-empty-icon { font-size: 3rem; opacity: 0.2; margin-bottom: 15px; display: block; }
        .builder-drag-muted { cursor: grab; color: #cbd5e1; }
        .builder-step-handle { margin-right: 15px; }
        .builder-grow { flex-grow: 1; }
        .builder-th-sm { width: 40px; }
        .builder-code { background: #f1f5f9; padding: 2px 5px; border-radius: 4px; color: #2563eb; }
        .builder-type-badge { background: #e0e7ff; color: #4338ca; padding: 2px 8px; border-radius: 10px; font-size: 0.75rem; }
        .builder-check { color: #10b981; }
        .builder-cross { color: #d1d5db; }
        .builder-row-actions { display: flex; gap: 5px; justify-content: flex-end; }
        .builder-add-field { margin-top: 20px; border-top: 1px solid #f1f5f9; padding: 15px; background: #fafafa; border-radius: 8px; }
        .builder-add-field-title { margin: 0 0 15px; font-size: 0.95rem; }
        .builder-label-sm { font-size: 0.8rem; color: #64748b; }
        .builder-label-xs { font-size: 0.7rem; color: #64748b; }
        .builder-options { margin-top: 10px; }
        .builder-conditional { margin-top: 15px; padding-top: 10px; border-top: 1px dashed #eee; }
        .builder-logic-box { margin-top: 10px; background: #fff; padding: 10px; border-radius: 8px; border: 1px solid #eee; }
        .builder-form-footer { margin-top: 15px; display: flex; align-items: center; justify-content: space-between; }
        .builder-inline-check { cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 0.9rem; }
        .builder-section-row { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; }
        .builder-section-title { font-weight: 600; font-size: 0.95rem; }
        .builder-section-help { font-size: 0.8rem; color: #64748b; margin: 4px 0 0; }
        .builder-session-row { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid #f1f5f9; }
        .builder-active-badge { font-size: 0.7rem; background: #dcfce7; color: #166534; padding: 1px 6px; border-radius: 4px; }
        .builder-setting-row { display: flex; justify-content: space-between; align-items: center; padding-bottom: 15px; border-bottom: 1px dashed #f1f5f9; margin-bottom: 15px; }
        .builder-setting-help { font-size: 0.75rem; color: #94a3b8; margin: 0; }
        .builder-field-block { margin-bottom: 15px; }
        .builder-note { font-size: 0.7rem; color: #94a3b8; margin-top: 5px; }
        .builder-textarea-fixed { resize: none; }
        .builder-full-btn { width: 100%; }
        .builder-tip { background: #eff6ff; border-color: #bfdbfe; }
        .builder-tip-title { margin: 0; color: #1e3a8a; font-size: 0.95rem; }
        .builder-tip-copy { font-size: 0.8rem; color: #1e40af; margin-top: 5px; }
        .builder-modal-title { margin-top: 0; }
        .builder-modal-wide { max-width: 600px; }
        .builder-modal-field-label { font-size: 0.8rem; color: #64748b; font-weight: 600; }
        .builder-edit-logic-wrap { margin-top: 20px; padding-top: 15px; border-top: 1px dashed #e2e8f0; }
        .builder-edit-check-label { font-weight: 700; color: #1e293b; }
        .builder-edit-logic-box { margin-top: 15px; background: #f8fafc; padding: 15px; border-radius: 12px; border: 1px solid #e2e8f0; }
        .builder-logic-copy { margin-top: 0; font-size: 0.75rem; color: #64748b; font-weight: 600; }
        .builder-block-label { font-size: 0.7rem; color: #64748b; display: block; margin-bottom: 4px; }
        .builder-modal-footer { margin-top: 25px; display: flex; align-items: center; gap: 15px; }
        .builder-modal-actions { margin-left: auto; display: flex; gap: 10px; }
    </style>

    <div class="builder-container">
        <!-- Header Area -->
        <div class="builder-header">
            <div>
                <h2 class="head-header d-flex align-items-center gap-3">
                    <i class="fas fa-user-plus text-primary builder-page-icon"></i>
                    Registration Form Builder
                </h2>
                <div class="d-flex align-items-center gap-2 mt-2 builder-subtitle">
                    <i class="fas fa-info-circle"></i>
                    <span>Design and manage your online registration steps and fields</span>
                </div>
            </div>
            <div>
                <a href="../registration-portal/" target="_blank" class="btn-portal">
                    <i class="fas fa-external-link-alt"></i>View Public Portal
                </a>
            </div>
        </div>

        <div class="builder-layout-grid">
            <!-- Main Content: Steps and Fields -->
            <div>
                <div class="builder-card">
                    <div class="builder-card-header">
                        <h3 class="builder-title-sm">Form Configuration</h3>
                        <div class="builder-actions">
                            <button type="button" class="builder-btn builder-btn-sm builder-reset-btn" data-builder-action="reset-default">
                                <i class="fas fa-undo-alt builder-btn-icon"></i>Back To Default
                            </button>
                            <button type="button" class="builder-btn builder-btn-primary builder-btn-sm" data-builder-action="show-add-step">+ Add New Step</button>
                        </div>
                    </div>
                    <div class="builder-card-body sortable-steps">
                        <?php if (empty($steps)): ?>
                            <div class="builder-empty">
                                <i class="fas fa-th-list builder-empty-icon"></i>
                                <p>No steps configured yet. Click "Add New Step" to get started.</p>
                            </div>
                        <?php endif; ?>

                        <?php foreach($steps as $stepIdx => $step): ?>

                            <div class="step-item" data-id="<?= $step['id'] ?>">
                                <div class="step-header">
                                    <div class="step-drag-handle builder-drag-muted builder-step-handle"><i class="fas fa-grip-vertical"></i></div>
                                    <span data-builder-action="toggle-step" data-id="<?= $step['id'] ?>" class="builder-grow">
                                        Step <?= $step['step_number'] ?>: <span id="step-title-text-<?= $step['id'] ?>"><?= htmlspecialchars($step['title']) ?></span>
                                    </span>
                                    <div class="builder-actions">
                                        <button type="button" class="builder-btn builder-btn-sm builder-sky-btn" data-builder-action="rename-step" data-id="<?= $step['id'] ?>" data-title="<?= htmlspecialchars($step['title'], ENT_QUOTES, 'UTF-8') ?>" title="Rename Step">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button type="button" class="builder-btn builder-btn-danger builder-btn-sm" data-builder-action="delete-step" data-id="<?= $step['id'] ?>" title="Delete Step">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                        <i class="fas fa-chevron-down" data-builder-action="toggle-step" data-id="<?= $step['id'] ?>"></i>
                                    </div>
                                </div>
                                <div class="step-fields" id="step-fields-<?= $step['id'] ?>">
                                <div class="responsive-table-wrapper">
                                    <table class="field-table">
                                        <thead>
                                            <tr>
                                                <th class="builder-th-sm"></th>
                                                <th>Label</th>
                                                <th>Name / Key</th>
                                                <th>Type</th>
                                                <th>Required</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody class="sortable-fields" data-step-id="<?= $step['id'] ?>">
                                            <?php foreach($step['fields'] as $field): ?>
                                                <tr data-id="<?= $field['id'] ?>">
                                                    <td class="drag-handle builder-drag-muted" data-label="Reorder"><i class="fas fa-grip-vertical"></i></td>
                                                    <td data-label="Label"><?= htmlspecialchars($field['field_label']) ?></td>
                                                    <td data-label="Name / Key"><code class="builder-code"><?= htmlspecialchars($field['field_name']) ?></code></td>
                                                    <td data-label="Type"><span class="badge builder-type-badge"><?= strtoupper($field['field_type']) ?></span></td>
                                                    <td data-label="Required"><?= $field['is_required'] ? '<i class="fas fa-check-circle builder-check"></i>' : '<i class="fas fa-times-circle builder-cross"></i>' ?></td>
                                                    <td data-label="Action">
                                                        <div class="builder-row-actions">
                                                            <button type="button" class="builder-btn builder-btn-sm builder-sky-btn" data-builder-action="edit-field" data-field='<?= htmlspecialchars(json_encode($field), ENT_QUOTES, 'UTF-8') ?>'><i class="fas fa-edit"></i></button>
                                                            <button type="button" class="builder-btn builder-btn-danger builder-btn-sm" data-builder-action="delete-field" data-id="<?= $field['id'] ?>"><i class="fas fa-trash"></i></button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                    <div class="builder-add-field">
                                        <h4 class="builder-add-field-title">Add New Field to this Step</h4>
                                        <form data-builder-submit="add-field" data-step-id="<?= $step['id'] ?>">
                                            <div class="form-grid">
                                                <div>
                                                    <label class="builder-label-sm">Display Label</label>
                                                    <input type="text" name="label" class="builder-input" placeholder="e.g. Home Address" required>
                                                </div>
                                                <div>
                                                    <label class="builder-label-sm">Database Key (No spaces)</label>
                                                    <input type="text" name="name" class="builder-input" placeholder="e.g. home_address" required>
                                                </div>
                                                <div>
                                                    <label class="builder-label-sm">Input Type</label>
                                                    <select name="type" class="builder-select" data-builder-change="toggle-options">
                                                        <option value="text">Text Input</option>
                                                        <option value="number">Number Input</option>
                                                        <option value="email">Email</option>
                                                        <option value="tel">Phone Number</option>
                                                        <option value="date">Date Picker</option>
                                                        <option value="textarea">Textarea (Multiline)</option>
                                                        <option value="dropdown">Select Dropdown</option>
                                                        <option value="checkbox">Single Checkbox</option>
                                                        <option value="file">File Upload</option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="builder-label-sm">Placeholder / Hint</label>
                                                    <input type="text" name="placeholder" class="builder-input" placeholder="Enter your address...">
                                                </div>
                                            </div>
                                            <div class="options-container builder-options" hidden>
                                                <label class="builder-label-sm">Dropdown Options (Comma Separated)</label>
                                                <input type="text" name="options" class="builder-input" placeholder="Option 1, Option 2, Option 3">
                                            </div>

                                            <div class="builder-conditional">
                                                <label class="builder-checkbox-wrapper fw-semibold">
                                                     <input type="checkbox" name="is_conditional" data-builder-change="toggle-inline-logic">
                                                     <span>Is this a Conditional Field?</span>
                                                </label>
                                                <div class="builder-logic-box" hidden>
                                                    <div class="form-grid">
                                                        <div>
                                                            <label class="builder-label-xs">Parent Field Key</label>
                                                            <input type="text" name="logic_field" class="builder-input" placeholder="e.g. gender">
                                                        </div>
                                                        <div>
                                                            <label class="builder-label-xs">Expected Value</label>
                                                            <input type="text" name="logic_value" class="builder-input" placeholder="e.g. Male">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="builder-form-footer">
                                                <label class="builder-inline-check">
                                                    <input type="checkbox" name="required"> Mark as Required
                                                </label>
                                                <button type="submit" class="builder-btn builder-btn-primary">Add Field</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Sidebar: Sessions & Settings -->
            <div>
                <div class="builder-card">
                    <div class="builder-card-header">
                        <h3 class="builder-title-sm">Global Portal Status</h3>
                    </div>
                    <div class="builder-card-body">
                        <div class="builder-section-row">
                            <div>
                                <div class="builder-section-title">Online Registration Portal</div>
                                <p class="builder-section-help">Turn on/off the entire registration portal instantly.</p>
                            </div>
                            <label class="builder-switch">
                                <input type="checkbox" <?= $isRegActive ? 'checked' : '' ?> data-builder-change="toggle-global">
                                <span class="builder-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="builder-card">
                    <div class="builder-card-header">
                        <h3 class="builder-title-sm">Session Control</h3>
                    </div>
                    <div class="builder-card-body">
                        <p class="text-muted mb-4">Enable online registration for specific academic sessions here.</p>
                        <?php foreach($sessions as $s): ?>
                            <div class="builder-session-row">
                                <div>
                                    <div class="builder-section-title"><?= htmlspecialchars($s['name']) ?></div>
                                    <?php if ($s['is_active']): ?>
                                        <span class="builder-active-badge">Active Session</span>
                                    <?php endif; ?>
                                </div>
                                <label class="builder-switch">
                                    <input type="checkbox" <?= $s['is_registration_open'] ? 'checked' : '' ?> data-builder-change="toggle-session" data-session-id="<?= $s['id'] ?>">
                                    <span class="builder-slider"></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="builder-card">
                    <div class="builder-card-header">
                        <h3 class="builder-title-sm">Portal & Payment Settings</h3>
                    </div>
                    <div class="builder-card-body">
                        <form data-builder-submit="save-payment">
                            <div class="builder-setting-row">
                                <div>
                                    <div class="builder-section-title">Enable Registration Payment</div>
                                    <p class="builder-setting-help">If disabled, students can register for free.</p>
                                </div>
                                <label class="builder-switch">
                                    <input type="checkbox" name="enable_registration_payment" <?= $enablePayment ? 'checked' : '' ?>>
                                    <span class="builder-slider"></span>
                                </label>
                            </div>

                            <div class="builder-field-block">
                                <label class="builder-label-sm">Registration Fee (<?= htmlspecialchars($currencySymbol) ?>)</label>
                                <input type="number" name="registration_fee" class="builder-input" value="<?= $instData['registration_fee'] ?? 0 ?>" step="0.01" placeholder="0.00">
                                <p class="builder-note">This amount will be required if payment is enabled.</p>
                            </div>
                            <div class="builder-field-block">
                                <label class="builder-label-sm">Contact Support Link</label>
                                <input type="text" name="support_link" class="builder-input" value="<?= htmlspecialchars($instData['support_link'] ?? '') ?>" placeholder="https://wa.me/yournumber or email link">
                                <p class="builder-note">Link for footer support text.</p>
                            </div>
                            <div class="mb-4">
                                <label class="builder-label-sm">Bank/Payment Instructions</label>
                                <textarea name="bank_details" class="builder-input builder-textarea-fixed" rows="4" placeholder="Enter bank account details or payment instructions for the student..."><?= htmlspecialchars($instData['challan_instructions'] ?? $instData['bank_details'] ?? '') ?></textarea>
                            </div>
                            <button type="submit" class="builder-btn builder-btn-primary builder-full-btn">Save All Settings</button>
                        </form>
                    </div>
                </div>

                <div class="builder-card builder-tip">
                    <div class="builder-card-body">
                        <h4 class="builder-tip-title">Integration Tip</h4>
                        <p class="builder-tip-copy">All submissions are saved in <code>reg_submissions</code> table. You can review them from the "Student Admissions" module (coming soon).</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Step Modal -->
    <div id="addStepModal" class="builder-modal">
        <div class="builder-modal-content">
            <h3 class="builder-modal-title">Add New Form Step</h3>
            <form data-builder-submit="save-step">
                <div class="builder-field-block">
                    <label class="d-block mb-1 fw-semibold">Step Title</label>
                    <input type="text" name="title" class="builder-input" placeholder="e.g. Parental Information" required>
                </div>
                <div class="builder-field-block">
                    <label class="d-block mb-1 fw-semibold">Description (Optional)</label>
                    <textarea name="description" class="builder-input" rows="3" placeholder="Explain what the user should provide in this step..."></textarea>
                </div>
                <div class="builder-row-actions">
                    <button type="button" class="builder-btn" data-builder-action="hide-add-step">Cancel</button>
                    <button type="submit" class="builder-btn builder-btn-primary">Create Step</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Field Modal -->
    <div id="editFieldModal" class="builder-modal">
        <div class="builder-modal-content builder-modal-wide">
            <h3 class="builder-modal-title">Edit Field</h3>
            <form id="editFieldForm" data-builder-submit="update-field">
                <input type="hidden" name="id" id="edit_field_id">
                <div class="form-grid">
                    <div>
                        <label class="builder-modal-field-label">Display Label</label>
                        <input type="text" name="label" id="edit_field_label" class="builder-input" required>
                    </div>
                    <div>
                        <label class="builder-modal-field-label">Database Key (No spaces)</label>
                        <input type="text" name="name" id="edit_field_name" class="builder-input" required>
                    </div>
                    <div>
                        <label class="builder-modal-field-label">Input Type</label>
                        <select name="type" id="edit_field_type" class="builder-select" data-builder-change="toggle-options">
                            <option value="text">Text Input</option>
                            <option value="number">Number Input</option>
                            <option value="email">Email</option>
                            <option value="tel">Phone Number</option>
                            <option value="date">Date Picker</option>
                            <option value="textarea">Textarea (Multiline)</option>
                            <option value="dropdown">Select Dropdown</option>
                            <option value="checkbox">Single Checkbox</option>
                            <option value="file">File Upload</option>
                        </select>
                    </div>
                    <div>
                        <label class="builder-modal-field-label">Placeholder / Hint</label>
                        <input type="text" name="placeholder" id="edit_field_placeholder" class="builder-input">
                    </div>
                </div>
                <div id="edit_options_container" class="options-container mt-3" hidden>
                    <label class="builder-modal-field-label">Dropdown Options (Comma Separated)</label>
                    <input type="text" name="options" id="edit_field_options" class="builder-input">
                </div>

                <div class="builder-edit-logic-wrap">
                    <label class="builder-checkbox-wrapper builder-edit-check-label">
                         <input type="checkbox" name="is_conditional" id="edit_field_conditional" data-builder-change="toggle-edit-logic">
                         <span>Is this a Conditional Field?</span>
                    </label>
                    <div id="edit_logic_container" class="builder-edit-logic-box" hidden>
                        <p class="builder-logic-copy">Show this field only if:</p>
                        <div class="form-grid">
                            <div>
                                <label class="builder-block-label">Parent Field Key</label>
                                <input type="text" name="logic_field" id="edit_logic_field" class="builder-input" placeholder="e.g. gender">
                            </div>
                            <div>
                                <label class="builder-block-label">Expected Value</label>
                                <input type="text" name="logic_value" id="edit_logic_value" class="builder-input" placeholder="e.g. Male">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="builder-modal-footer">
                    <label class="builder-checkbox-wrapper">
                        <input type="checkbox" name="required" id="edit_field_required">
                        <span>Mark as Required</span>
                    </label>
                    <div class="builder-modal-actions">
                        <button type="button" class="builder-btn" data-builder-action="hide-edit-field">Cancel</button>
                        <button type="submit" class="builder-btn builder-btn-primary">Save Changes</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script nonce="<?= CSP_NONCE ?>">
    (function() {
        const registrationBuilderCsrfToken = <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>;

        function attachRegistrationBuilderCsrf(formData) {
            formData.set('csrf_token', registrationBuilderCsrfToken);
            return formData;
        }

        document.addEventListener('click', function(e) {
            const el = e.target.closest('[data-builder-action]');
            if (!el) return;

            const action = el.dataset.builderAction;
            if (action === 'reset-default') window.resetBuilderToDefault();
            if (action === 'show-add-step') window.showAddStepModal();
            if (action === 'hide-add-step') window.hideAddStepModal();
            if (action === 'hide-edit-field') window.hideEditFieldModal();
            if (action === 'toggle-step') window.toggleBuilderStep(el.dataset.id);
            if (action === 'rename-step') window.renameBuilderStep(el.dataset.id, el.dataset.title || '');
            if (action === 'delete-step') window.deleteBuilderStep(el.dataset.id);
            if (action === 'delete-field') window.deleteBuilderField(el.dataset.id);
            if (action === 'edit-field') {
                try {
                    window.editBuilderField(JSON.parse(el.dataset.field || '{}'));
                } catch (err) {
                    showToast('Unable to load field details.', 'error');
                }
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-builder-submit]');
            if (!form) return;

            const action = form.dataset.builderSubmit;
            if (action === 'add-field') window.addBuilderField(e, form.dataset.stepId);
            if (action === 'save-payment') window.savePaymentSettings(e);
            if (action === 'save-step') window.saveBuilderStep(e);
            if (action === 'update-field') window.updateBuilderField(e);
        });

        document.addEventListener('change', function(e) {
            const el = e.target.closest('[data-builder-change]');
            if (!el) return;

            const action = el.dataset.builderChange;
            if (action === 'toggle-options') window.toggleBuilderOptions(el);
            if (action === 'toggle-edit-logic') window.toggleBuilderLogic(el);
            if (action === 'toggle-inline-logic') {
                const logic = el.closest('label')?.nextElementSibling;
                if (logic) logic.hidden = !el.checked;
            }
            if (action === 'toggle-global') window.toggleGlobalRegistration(el.checked);
            if (action === 'toggle-session') window.toggleBuilderSession(el.dataset.sessionId, el.checked);
        });

        // Use window.functionName to ensure global scope when loaded via AJAX
        window.toggleBuilderStep = function(id) {
            const el = document.getElementById(`step-fields-${id}`);
            if (!el) return;
            el.classList.toggle('active');
            const icon = el.previousElementSibling.querySelector('.fa-chevron-down, .fa-chevron-up');
            if (icon) {
                icon.classList.toggle('fa-chevron-down');
                icon.classList.toggle('fa-chevron-up');
            }
        };

        window.toggleBuilderOptions = function(select) {
            const container = select.closest('form').querySelector('.options-container');
            if (container) {
                container.hidden = select.value !== 'dropdown';
            }
        };

        window.showAddStepModal = function() { 
            const modal = document.getElementById('addStepModal');
            if (modal) modal.classList.add('is-open');
        };
        
        window.hideAddStepModal = function() { 
            const modal = document.getElementById('addStepModal');
            if (modal) modal.classList.remove('is-open');
        };

        window.saveBuilderStep = async function(e) {
            e.preventDefault();
            const formData = new FormData(e.target);
            formData.append('action', 'add_step');
            attachRegistrationBuilderCsrf(formData);
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                showToast('New step added successfully', 'success');
                refreshBuilder();
            } else {
                showToast(data.message, 'error');
            }
        };

        window.addBuilderField = async function(e, stepId) {
            e.preventDefault();
            const form = e.target;
            const formData = new FormData(form);
            formData.append('action', 'add_field');
            formData.append('step_id', stepId);
            formData.append('required', form.required.checked ? 1 : 0);
            formData.append('is_conditional', form.is_conditional.checked ? 1 : 0);

            if (form.is_conditional.checked) {
                const logic = {
                    field: form.logic_field.value,
                    value: form.logic_value.value
                };
                formData.append('logic_rules', JSON.stringify(logic));
            }

            attachRegistrationBuilderCsrf(formData);
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                showToast('Field added successfully', 'success');
                refreshBuilder();
            } else {
                showToast(data.message, 'error');
            }
        };

        window.editBuilderField = function(field) {
            document.getElementById('edit_field_id').value = field.id;
            document.getElementById('edit_field_label').value = field.field_label;
            document.getElementById('edit_field_name').value = field.field_name;
            document.getElementById('edit_field_type').value = field.field_type;
            document.getElementById('edit_field_placeholder').value = field.placeholder;
            document.getElementById('edit_field_required').checked = field.is_required == 1;
            document.getElementById('edit_field_options').value = field.field_options || '';
            
            // Conditional Logic population
            const isCond = parseInt(field.is_conditional) === 1;
            document.getElementById('edit_field_conditional').checked = isCond;
            const logicContainer = document.getElementById('edit_logic_container');
            logicContainer.hidden = !isCond;
            
            if (field.logic_rules) {
                try {
                    const rules = JSON.parse(field.logic_rules);
                    document.getElementById('edit_logic_field').value = rules.field || '';
                    document.getElementById('edit_logic_value').value = rules.value || '';
                } catch(e) {
                    document.getElementById('edit_logic_field').value = '';
                    document.getElementById('edit_logic_value').value = '';
                }
            } else {
                document.getElementById('edit_logic_field').value = '';
                document.getElementById('edit_logic_value').value = '';
            }

            const optionsContainer = document.getElementById('edit_options_container');
            if (field.field_type === 'dropdown') {
                optionsContainer.hidden = false;
            } else {
                optionsContainer.hidden = true;
            }
            
            document.getElementById('editFieldModal').classList.add('is-open');
        };

        window.toggleBuilderLogic = function(checkbox) {
            document.getElementById('edit_logic_container').hidden = !checkbox.checked;
        }

        window.hideEditFieldModal = function() {
            document.getElementById('editFieldModal').classList.remove('is-open');
        };

        window.updateBuilderField = async function(e) {
            e.preventDefault();
            const form = e.target;
            const formData = new FormData(form);
            formData.append('action', 'update_field');
            formData.append('required', form.required.checked ? 1 : 0);
            formData.append('is_conditional', form.is_conditional.checked ? 1 : 0);

            if (form.is_conditional.checked) {
                const logic = {
                    field: document.getElementById('edit_logic_field').value,
                    value: document.getElementById('edit_logic_value').value
                };
                formData.append('logic_rules', JSON.stringify(logic));
            }

            attachRegistrationBuilderCsrf(formData);
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                showToast('Field updated successfully', 'success');
                hideEditFieldModal();
                refreshBuilder();
            } else {
                showToast(data.message, 'error');
            }
        };

        window.deleteBuilderField = async function(id) {
            smartConfirm('Delete Field', 'Are you sure you want to delete this field?', async () => {
                const formData = new FormData();
                formData.append('action', 'delete_field');
                formData.append('id', id);
                attachRegistrationBuilderCsrf(formData);
                await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
                showToast('Field deleted', 'info');
                refreshBuilder();
            });
        };

        window.deleteBuilderStep = async function(id) {
            smartConfirm('Delete Step', 'WARNING: Deleting this step will also remove ALL fields within it. Continue?', async () => {
                const formData = new FormData();
                formData.append('action', 'delete_step');
                formData.append('id', id);
                attachRegistrationBuilderCsrf(formData);
                const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    showToast('Step and all its fields deleted', 'info');
                    refreshBuilder();
                } else {
                    showToast(data.message, 'error');
                }
            });
        };

        window.renameBuilderStep = async function(id, currentTitle) {
            smartPrompt('Rename Step', 'Enter new title for this step:', currentTitle, async (newTitle) => {
                if (newTitle.trim() === '' || newTitle === currentTitle) return;
                
                const formData = new FormData();
                formData.append('action', 'rename_step');
                formData.append('id', id);
                formData.append('title', newTitle.trim());
                attachRegistrationBuilderCsrf(formData);
                
                const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    showToast('Step renamed successfully', 'success');
                    refreshBuilder();
                } else {
                    showToast(data.message, 'error');
                }
            });
        };

        window.toggleBuilderSession = async function(sessionId, status) {
            const formData = new FormData();
            formData.append('action', 'toggle_session');
            formData.append('session_id', sessionId);
            formData.append('status', status ? 1 : 0);
            attachRegistrationBuilderCsrf(formData);
            
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                showToast('Session accessibility updated', 'success');
            } else {
                showToast(data.message, 'error');
            }
        };

        window.toggleGlobalRegistration = async function(status) {
            const formData = new FormData();
            formData.append('action', 'toggle_global_registration');
            formData.append('status', status ? 1 : 0);
            attachRegistrationBuilderCsrf(formData);
            
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                showToast('Global portal status updated', 'success');
            } else {
                showToast(data.message, 'error');
            }
        };

        window.savePaymentSettings = async function(e) {
            e.preventDefault();
            const formData = new FormData(e.target);
            formData.append('action', 'save_payment_settings');
            attachRegistrationBuilderCsrf(formData);
            
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                showToast('Payment settings saved', 'success');
            } else {
                showToast(data.message, 'error');
            }
        };

        function refreshBuilder() {
            if (typeof loadModule === 'function') {
                loadModule('registration_builder.php', null, false);
            } else {
                location.reload();
            }
        }

        window.resetBuilderToDefault = function() {
            smartConfirm(
                'Reset to Default',
                'This will DELETE all current steps and fields and restore the default form structure. This action cannot be undone. Are you sure?',
                async () => {
                    const formData = new FormData();
                    formData.append('action', 'reset_to_default');
                    attachRegistrationBuilderCsrf(formData);
                    const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
                    const data = await res.json();
                    if (data.success) {
                        showToast('Form restored to default successfully', 'success');
                        refreshBuilder();
                    } else {
                        showToast(data.message || 'Reset failed', 'error');
                    }
                }
            );
        };

        // Initialize SortableJS with a safety check for the library
        window.initBuilderSortable = function() {
            if (typeof Sortable === 'undefined') {
                console.log('Waiting for SortableJS...');
                setTimeout(window.initBuilderSortable, 200);
                return;
            }

            document.querySelectorAll('.sortable-fields').forEach(el => {
                new Sortable(el, {
                    handle: '.drag-handle',
                    animation: 150,
                    ghostClass: 'sortable-ghost',
                    onEnd: async function(evt) {
                        const order = Array.from(el.querySelectorAll('tr')).map(tr => tr.dataset.id);
                        const formData = new FormData();
                        formData.append('action', 'reorder_fields');
                        order.forEach(id => formData.append('order[]', id));
                        attachRegistrationBuilderCsrf(formData);
                        
                        await fetch('registration_builder.php?ajax=1', {
                            method: 'POST',
                            body: formData
                        });
                    }
                });
            });

            const stepsEl = document.querySelector('.sortable-steps');
            if (stepsEl) {
                new Sortable(stepsEl, {
                    handle: '.step-drag-handle',
                    animation: 150,
                    ghostClass: 'sortable-ghost',
                    onEnd: async function(evt) {
                        const order = Array.from(stepsEl.querySelectorAll('.step-item')).map(div => div.dataset.id);
                        const formData = new FormData();
                        formData.append('action', 'reorder_steps');
                        order.forEach(id => formData.append('order[]', id));
                        attachRegistrationBuilderCsrf(formData);
                        
                        await fetch('registration_builder.php?ajax=1', {
                            method: 'POST',
                            body: formData
                        });
                        refreshBuilder(); // Refresh to update step numbers in UI
                    }
                });
            }
            console.log('SortableJS Initialized');
        };

        // Start initialization
        window.initBuilderSortable();
    })();
    </script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
