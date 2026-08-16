<?php
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate'); // HTTP 1.1.
header('Pragma: no-cache'); // HTTP 1.0.
header('Expires: 0'); // Proxies.
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/registration_context.php');

$inst = resolveRegistrationInstitution($conn);
if (!$inst) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Registration portal not found']);
    exit;
}

$institutionId = (int)$inst['id'];
$_SESSION['institution_id'] = $institutionId;

// Fetch active session or specific session if provided
$sessionId = $_GET['session_id'] ?? null;

if (!$sessionId) {
    $sessionId = getRegistrationActiveSessionId($conn, $institutionId);
} else {
    $sessionId = (int)$sessionId;
    $stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
    $stmt->bind_param("ii", $sessionId, $institutionId);
    $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        $sessionId = 0;
    }
    $stmt->close();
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
    $stmt->close();
}

// Fetch Steps and Fields (Scoped by Institution)
$steps = [];
$stmt_steps = $conn->prepare("SELECT * FROM reg_form_steps WHERE inst_id = ? AND is_active = 1 ORDER BY step_number ASC");
$stmt_steps->bind_param("i", $institutionId);
$stmt_steps->execute();
$stepsRes = $stmt_steps->get_result();

if ($stepsRes) {
    while ($step = $stepsRes->fetch_assoc()) {
        $fields = [];
        $stepId = (int)$step['id'];
        $stmt_f = $conn->prepare("SELECT * FROM reg_form_fields WHERE step_id = ? AND is_active = 1 ORDER BY sort_order ASC");
        $stmt_f->bind_param("i", $stepId);
        $stmt_f->execute();
        $fieldsRes = $stmt_f->get_result();
        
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
        $stmt_f->close();
        
        $step['fields'] = $fields;
        $steps[] = $step;
    }
}
$stmt_steps->close();

// Fetch payment settings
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
