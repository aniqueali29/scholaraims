<?php
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate'); // HTTP 1.1.
header('Pragma: no-cache'); // HTTP 1.0.
header('Expires: 0'); // Proxies.
require_once('../../connection/db_config.php');

// Fetch active session or specific session if provided
$sessionId = $_GET['session_id'] ?? null;

if (!$sessionId) {
    $sessionRes = $conn->query("SELECT id FROM academic_sessions WHERE is_active = 1 LIMIT 1");
    if ($sessionRes && $sessionRes->num_rows > 0) {
        $sessionId = $sessionRes->fetch_assoc()['id'];
    }
}

// Check if registration is open for this session
$isOpen = false;
if ($sessionId) {
    $stmt = $conn->prepare("SELECT is_registration_open FROM reg_session_configs WHERE session_id = ?");
    $sess_id = (int)$sessionId;
    $stmt->bind_param("i", $sess_id);
    $stmt->execute();
    $configRes = $stmt->get_result();
    if ($configRes && $configRes->num_rows > 0) {
        $isOpen = (bool)$configRes->fetch_assoc()['is_registration_open'];
    }
}

// Fetch Steps and Fields
$steps = [];
$stepsRes = $conn->query("SELECT * FROM reg_form_steps WHERE is_active = 1 ORDER BY step_number ASC");

if ($stepsRes) {
    while ($step = $stepsRes->fetch_assoc()) {
        $fields = [];
        $stepId = $step['id'];
        $fieldsRes = $conn->query("SELECT * FROM reg_form_fields WHERE step_id = $stepId AND is_active = 1 ORDER BY sort_order ASC");
        
        if ($fieldsRes) {
            while ($field = $fieldsRes->fetch_assoc()) {
                $field['is_required'] = (int)$field['is_required'];
                $field['id'] = (int)$field['id'];
                if ($field['field_options']) {
                    $field['field_options'] = explode(',', $field['field_options']);
                }
                $field['is_conditional'] = (int)$field['is_conditional'];
                $field['logic_rules'] = $field['logic_rules'] ? json_decode($field['logic_rules'], true) : null;
                $fields[] = $field;
            }
        }
        
        $step['fields'] = $fields;
        $steps[] = $step;
    }
}

// Fetch payment settings
$instRes = $conn->query("SELECT registration_fee, bank_details, enable_registration_payment FROM institutions LIMIT 1");
$inst = ($instRes && $instRes->num_rows > 0) ? $instRes->fetch_assoc() : [];
$fee = $inst['registration_fee'] ?? 0;
$bank = $inst['bank_details'] ?? '';
$isPayEnabled = (int)($inst['enable_registration_payment'] ?? 1);

header('Content-Type: application/json');
echo json_encode([ // nosemgrep
    'success' => true,
    'session_id' => $sessionId,
    'is_open' => $isOpen,
    'steps' => $steps,
    'payment' => [
        'enabled' => $isPayEnabled,
        'fee' => (float)$fee,
        'bank_details' => $bank
    ]
]);
?>
