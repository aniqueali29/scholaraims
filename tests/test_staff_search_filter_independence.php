<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StaffService.php';

function staff_search_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("[FAIL] {$message}");
    }
    echo "[PASS] {$message}\n";
}

$institution = $conn->query('SELECT id FROM institutions ORDER BY id ASC LIMIT 1')->fetch_assoc();
$institutionId = (int)($institution['id'] ?? 0);
staff_search_assert($institutionId > 0, 'test institution exists');

$suffix = bin2hex(random_bytes(5));
$prefix = 'DEV_TEST_SearchIndependent_' . $suffix;
$password = password_hash('TestPass123!', PASSWORD_BCRYPT);
$createdIds = [];

try {
    foreach ([['Needle', 'teacher'], ['Other', 'accountant'], ['ProtectedAdmin', 'admin']] as [$name, $role]) {
        $email = strtolower($prefix . '_' . $name) . '@scholaraims.test';
        $fullName = $prefix . '_' . $name;
        $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, is_verified, created_at) VALUES (?, ?, ?, ?, ?, 'active', 0, 1, NOW())");
        $stmt->bind_param('issss', $institutionId, $fullName, $email, $password, $role);
        staff_search_assert($stmt->execute(), "created {$name} staff fixture");
        $createdIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $service = new StaffService($conn);
    $baseline = $service->getStaffOverview($institutionId, ['status' => 'active'], 1, 20);
    $searched = $service->getStaffOverview($institutionId, [
        'status' => 'active',
        'search' => $prefix . '_Needle',
    ], 1, 20);

    staff_search_assert((int)$searched['total_records'] === 1, 'search narrows only the staff rows');
    staff_search_assert(($searched['filters']['role'] ?? '') === '', 'search does not select a role filter');
    staff_search_assert(($searched['filters']['dept'] ?? '') === '', 'search does not select a program filter');
    staff_search_assert(($searched['filters']['designation'] ?? '') === '', 'search does not select a designation filter');
    staff_search_assert($searched['filter_counts'] === $baseline['filter_counts'], 'search leaves all independent filter counts unchanged');

    $hiddenAdmin = $service->getStaffOverview($institutionId, ['status' => 'active', 'search' => $prefix . '_ProtectedAdmin'], 1, 20);
    staff_search_assert((int)$hiddenAdmin['total_records'] === 0, 'administrator remains hidden from ordinary staff overview');

    $visibleAdmin = $service->getStaffOverview($institutionId, ['status' => 'active', 'search' => $prefix . '_ProtectedAdmin'], 1, 20, true);
    staff_search_assert((int)$visibleAdmin['total_records'] === 1, 'super-admin overview can list and search administrator accounts');
    staff_search_assert((int)($visibleAdmin['filter_counts']['role']['admin'] ?? 0) >= 1, 'super-admin role counts include administrator accounts');
} finally {
    if ($createdIds) {
        $placeholders = implode(',', array_fill(0, count($createdIds), '?'));
        $types = str_repeat('i', count($createdIds));
        $stmt = $conn->prepare("DELETE FROM users WHERE institution_id = ? AND id IN ({$placeholders})");
        $params = array_merge([$institutionId], $createdIds);
        $stmt->bind_param('i' . $types, ...$params);
        $stmt->execute();
        $stmt->close();
    }
}

echo "Staff search/filter independence checks passed.\n";
