<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AcademicClassService.php';
require_once __DIR__ . '/../includes/FeeCatalogService.php';

function class_identity_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$institutionId = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));

try {
    $name = "DEV_TEST_CLASS_IDENTITY_{$suffix}";
    $code = "DTCI_{$suffix}";
    $email = strtolower($code) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, institution_code, email, approval_status, is_demo) VALUES (?, ?, ?, 'approved', 1)");
    $stmt->bind_param('sss', $name, $code, $email);
    class_identity_assert($stmt->execute(), 'Dedicated test institution could not be created.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();
    class_identity_assert($institutionId > 1, 'Test must never use the primary customer institution.');

    $service = new AcademicClassService($conn, $institutionId);
    $legacy = $service->resolveForWrite('Legacy Grade');
    class_identity_assert(!$legacy['valid'], 'Unknown free-text classes must be rejected before class setup exists.');

    $canonical = "DEV_TEST_1st Year {$suffix}";
    $alias = "DEV_TEST_1st {$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1), (?, ?, 1, 2, 0)');
    $stmt->bind_param('isis', $institutionId, $canonical, $institutionId, $alias);
    class_identity_assert($stmt->execute(), 'Class fixtures could not be created.');
    $stmt->close();

    $classes = $service->getActiveClasses();
    class_identity_assert(array_column($classes, 'class_name') === [$canonical], 'Only active configured classes must be returned.');

    $resolved = $service->resolveForWrite(strtolower($canonical));
    class_identity_assert($resolved['valid'] && $resolved['class_name'] === $canonical && $resolved['academic_class_id'] > 0, 'Configured class must resolve to its canonical spelling and ID.');

    $aliasKey = strtolower(preg_replace('/[^a-z0-9]+/i', '', $alias));
    $aliasStmt = $conn->prepare('INSERT INTO academic_class_aliases (institution_id, academic_class_id, alias_name, alias_key) VALUES (?, ?, ?, ?)');
    $canonicalId = (int)$resolved['academic_class_id'];
    $aliasStmt->bind_param('iiss', $institutionId, $canonicalId, $alias, $aliasKey);
    class_identity_assert($aliasStmt->execute(), 'Class alias fixture could not be created.');
    $aliasStmt->close();

    $resolvedAlias = $service->resolveForWrite($alias);
    class_identity_assert($resolvedAlias['valid'] && $resolvedAlias['class_name'] === $canonical && (int)$resolvedAlias['academic_class_id'] === $canonicalId, 'Registered aliases must resolve to canonical class identity.');

    $rejected = $service->resolveForWrite("UNKNOWN_{$suffix}");
    class_identity_assert(!$rejected['valid'], 'Unregistered class text must be rejected after class setup exists.');

    $feeCatalog = new FeeCatalogService($conn, $institutionId);
    $invalidFee = $feeCatalog->saveStructure("DEV_TEST_INVALID_{$suffix}", 100, 'one-time', "UNKNOWN_{$suffix}", null, null, 'codex@test.invalid');
    class_identity_assert($invalidFee['status'] === 'error', 'Fee structures must reject unknown class text.');
    $validFee = $feeCatalog->saveStructure("DEV_TEST_VALID_{$suffix}", 100, 'one-time', strtolower($canonical), null, null, 'codex@test.invalid');
    class_identity_assert($validFee['status'] === 'success', 'Fee structures must accept configured classes.');
    $stmt = $conn->prepare('SELECT id, class_name, academic_class_id FROM fee_structures WHERE institution_id = ? AND title = ?');
    $validFeeTitle = "DEV_TEST_VALID_{$suffix}";
    $stmt->bind_param('is', $institutionId, $validFeeTitle);
    $stmt->execute();
    $storedFee = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    class_identity_assert((string)($storedFee['class_name'] ?? '') === $canonical, 'Fee structure class scope must be stored canonically.');
    class_identity_assert((int)($storedFee['academic_class_id'] ?? 0) === $canonicalId, 'Fee structure stores the canonical class ID.');

    $aliasUpdate = $conn->prepare('UPDATE fee_structures SET class_name = ? WHERE id = ? AND institution_id = ?');
    $feeId = (int)$storedFee['id'];
    $aliasUpdate->bind_param('sii', $alias, $feeId, $institutionId);
    class_identity_assert($aliasUpdate->execute(), 'Database trigger accepted the registered class alias.');
    $aliasUpdate->close();
    $storedAfterAlias = $conn->query("SELECT class_name, academic_class_id FROM fee_structures WHERE id = {$feeId}")->fetch_assoc();
    class_identity_assert((string)$storedAfterAlias['class_name'] === $canonical && (int)$storedAfterAlias['academic_class_id'] === $canonicalId, 'Database trigger rewrites aliases to the canonical snapshot and ID.');

    $unknownBlocked = false;
    try {
        $unknown = "UNKNOWN_{$suffix}";
        $unknownUpdate = $conn->prepare('UPDATE fee_structures SET class_name = ? WHERE id = ? AND institution_id = ?');
        $unknownUpdate->bind_param('sii', $unknown, $feeId, $institutionId);
        $unknownBlocked = !$unknownUpdate->execute();
        $unknownUpdate->close();
    } catch (Throwable $e) {
        $unknownBlocked = str_contains($e->getMessage(), 'valid active academic class');
    }
    class_identity_assert($unknownBlocked, 'Database boundary rejects unregistered free-text class writes.');

    $timetableSource = file_get_contents(__DIR__ . '/../includes/TimetableService.php');
    class_identity_assert(str_contains($timetableSource, "'online_classes'"), 'Class and section rename propagation must include online classes.');
    class_identity_assert(str_contains($timetableSource, 'UPDATE fee_plans SET applies_to_class'), 'Class rename propagation must include fee plans.');
    class_identity_assert(str_contains($timetableSource, 'UPDATE grading_scheme_assignments'), 'Class rename propagation must include grading assignments.');
    $studentSource = file_get_contents(__DIR__ . '/../includes/StudentService.php');
    class_identity_assert(str_contains($studentSource, '$classResolution = $classService->resolveForWrite($cls);'), 'CSV student import must use canonical class resolution.');

    echo "Academic class identity checks passed.\n";
} finally {
    if ($institutionId > 1) {
        $stmt = $conn->prepare('DELETE FROM fee_structures WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare('DELETE FROM academic_class_aliases WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}
