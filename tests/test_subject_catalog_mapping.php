<?php

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';

function catalog_test_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$name = 'DEV_TEST_CATALOG_' . $suffix;
$code = 'DTC-' . substr($suffix, 0, 6);
$catalogId = 0;
$replacementCatalogId = 0;
$mappingId = 0;

try {
    $institution = $conn->query("SELECT id, COALESCE(active_session_id, -1) AS active_session_id FROM institutions ORDER BY id LIMIT 1")->fetch_assoc();
    catalog_test_assert((bool)$institution, 'A test institution is required.');
    $institutionId = (int)$institution['id'];
    $classStmt = $conn->prepare("SELECT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 ORDER BY id LIMIT 1");
    $classStmt->bind_param('i', $institutionId);
    $classStmt->execute();
    $className = (string)($classStmt->get_result()->fetch_assoc()['class_name'] ?? '');
    $classStmt->close();
    catalog_test_assert($className !== '', 'An active academic class is required.');

    $service = new TimetableService($conn, $institutionId, (int)$institution['active_session_id']);
    $created = $service->addSubjectCatalog([
        'subject_name' => $name,
        'code' => $code,
        'subject_type' => 'both',
        'credit_hours' => '3',
        'weekly_periods' => '4',
    ], 'dev-test@scholaraims.local');
    catalog_test_assert(($created['status'] ?? '') === 'success', $created['message'] ?? 'Catalog creation failed.');
    $catalogId = (int)$created['catalog_id'];

    $duplicate = $service->addSubjectCatalog(['subject_name' => $name], 'dev-test@scholaraims.local');
    catalog_test_assert(($duplicate['status'] ?? '') === 'error', 'Duplicate catalog subject was accepted.');

    $mapped = $service->addSubject(0, 'dev-test@scholaraims.local', [
        'catalog_id' => $catalogId,
        'class_name' => $className,
        'section' => '',
        'technology_id' => '',
        'day' => 'Monday',
        'start_time' => '10:00',
        'end_time' => '09:00',
    ], false, []);
    catalog_test_assert(($mapped['status'] ?? '') === 'success', $mapped['message'] ?? 'Catalog mapping failed.');
    $mappingId = (int)$mapped['subject_id'];

    $verify = $conn->prepare("SELECT catalog_id, subject_name, code FROM subjects WHERE id = ? AND institution_id = ?");
    $verify->bind_param('ii', $mappingId, $institutionId);
    $verify->execute();
    $row = $verify->get_result()->fetch_assoc();
    $verify->close();
    catalog_test_assert((int)($row['catalog_id'] ?? 0) === $catalogId, 'Academic mapping is not linked to the catalog.');
    catalog_test_assert(($row['subject_name'] ?? '') === $name && ($row['code'] ?? '') === $code, 'Academic mapping did not inherit catalog identity.');

    $mappingData = ['catalog_id'=>$catalogId, 'class_name'=>$className, 'section'=>'', 'technology_id'=>''];
    $override = $service->updateSubject($mappingId, 'dev-test@scholaraims.local', $mappingData + [
        'code'=>'LAB ' . $code, 'subject_type'=>'practical', 'credit_hours'=>'2', 'weekly_periods'=>'6',
    ]);
    catalog_test_assert($override['status'] === 'success', $override['message']);
    $retain = $service->updateSubject($mappingId, 'dev-test@scholaraims.local', $mappingData);
    catalog_test_assert($retain['status'] === 'success', $retain['message']);
    $details = $conn->prepare('SELECT s.code, s.subject_type, s.credit_hours, s.weekly_periods, c.code, c.credit_hours
        FROM subjects s JOIN subject_catalog c ON c.institution_id=s.institution_id AND c.id=s.catalog_id
        WHERE s.institution_id=? AND s.id=?');
    $details->execute([$institutionId, $mappingId]);
    catalog_test_assert($details->get_result()->fetch_row() === ['LAB ' . $code,'practical',2,6,$code,3], 'Preserve mapping overrides and catalog defaults separately.');
    $replacementName = $name . '_REPLACEMENT';
    $replacement = $service->addSubjectCatalog([
        'subject_name' => $replacementName,
        'subject_type' => 'theory',
        'credit_hours' => '2',
        'weekly_periods' => '3',
    ], 'dev-test@scholaraims.local');
    catalog_test_assert(($replacement['status'] ?? '') === 'success', $replacement['message'] ?? 'Replacement catalog creation failed.');
    $replacementCatalogId = (int)$replacement['catalog_id'];

    $updated = $service->updateSubject($mappingId, 'dev-test@scholaraims.local', [
        'catalog_id' => $replacementCatalogId,
        'class_name' => $className,
        'section' => '',
        'technology_id' => '',
        'teacher_id' => '',
    ], false, []);
    catalog_test_assert(($updated['status'] ?? '') === 'success', $updated['message'] ?? 'Catalog remapping failed.');
    $verify = $conn->prepare("SELECT catalog_id, subject_name FROM subjects WHERE id = ? AND institution_id = ?");
    $verify->bind_param('ii', $mappingId, $institutionId);
    $verify->execute();
    $row = $verify->get_result()->fetch_assoc();
    $verify->close();
    catalog_test_assert((int)($row['catalog_id'] ?? 0) === $replacementCatalogId && ($row['subject_name'] ?? '') === $replacementName, 'Edit mapping did not switch to the selected catalog subject.');

    echo "Subject catalog mapping checks passed.\n";
} finally {
    if ($mappingId > 0) {
        $stmt = $conn->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->bind_param('i', $mappingId);
        $stmt->execute();
        $stmt->close();
    }
    if ($catalogId > 0) {
        $stmt = $conn->prepare('DELETE FROM subject_catalog WHERE id = ?');
        $stmt->bind_param('i', $catalogId);
        $stmt->execute();
        $stmt->close();
    }
    if ($replacementCatalogId > 0) {
        $stmt = $conn->prepare('DELETE FROM subject_catalog WHERE id = ?');
        $stmt->bind_param('i', $replacementCatalogId);
        $stmt->execute();
        $stmt->close();
    }
}
