<?php
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentCredentialService.php';

$session = $conn->query('SELECT institution_id, id FROM academic_sessions WHERE institution_id > 0 LIMIT 1')->fetch_assoc();
if (!$session) { echo "SKIP: no academic session\n"; exit(0); }
$instId = (int)$session['institution_id'];
$sessionId = (int)$session['id'];
$service = new StudentCredentialService($conn, $instId);
$conn->begin_transaction();
try {
    $roll = 'DEV_TEST_SLIP_' . bin2hex(random_bytes(5));
    $add = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, status) VALUES (?, ?, ?, 'DEV_TEST_SLIP', 'active')");
    $add->bind_param('iis', $instId, $sessionId, $roll);
    $add->execute();
    $id = (int)$conn->insert_id;
    $add->close();
    $filters = ['session_id' => $sessionId, 'slip_status' => 'unmarked'];
    $unmarked = $service->getSlipRoster($filters);
    if (!in_array($id, array_map('intval', array_column($unmarked, 'id')), true)) throw new RuntimeException('New student missing from Unmarked.');
    $card = $conn->prepare("INSERT INTO student_id_card_status (institution_id, student_id, session_id, status, updated_by) VALUES (?, ?, ?, 'printed', 'DEV_TEST_SLIP')");
    $card->bind_param('iii', $instId, $id, $sessionId);
    $card->execute();
    $card->close();
    $preview = $service->copyIdCardStatus(['session_id' => $sessionId, 'student_id' => $id], 'DEV_TEST_SLIP', true);
    if ($preview['status'] !== 'success' || $preview['count'] < 1) throw new RuntimeException('ID card copy preview missed an unmarked slip.');
    $mark = $conn->prepare("INSERT INTO student_credential_slip_status (institution_id, student_id, session_id, status, updated_by) VALUES (?, ?, ?, 'printed', 'DEV_TEST_SLIP')");
    $mark->bind_param('iii', $instId, $id, $sessionId);
    $mark->execute();
    $mark->close();
    $afterCopyPreview = $service->copyIdCardStatus(['session_id' => $sessionId, 'student_id' => $id], 'DEV_TEST_SLIP', true);
    if ($afterCopyPreview['status'] !== 'success' || $afterCopyPreview['count'] !== 0) throw new RuntimeException('ID card copy would overwrite an existing slip status.');
    $filters['slip_status'] = 'printed';
    $printed = $service->getSlipRoster($filters);
    if (!in_array($id, array_map('intval', array_column($printed, 'id')), true)) throw new RuntimeException('Marked student missing from Printed.');
    $selected = $service->getFilterSlipData(['selected_ids' => [$id]], 10);
    if (count($selected) !== 1 || (int)$selected[0]['id'] !== $id) throw new RuntimeException('Selected read-only print includes other students.');
    $other = (new StudentCredentialService($conn, $instId + 1000000))->getSlipRoster($filters);
    if ($other) throw new RuntimeException('Credential slip status leaked across tenants.');
    echo "PASS: slip status filtering and tenant scope\n";
} finally {
    $conn->rollback();
}
