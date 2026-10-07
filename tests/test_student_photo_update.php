<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';

function photoUpdateAssert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function photoUpdateUpload(): array {
    $path = tempnam(sys_get_temp_dir(), 'sa_photo_');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
    file_put_contents($path, $png);
    return [
        'name' => 'student.png',
        'type' => 'image/png',
        'tmp_name' => $path,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($path),
    ];
}

$suffix = strtolower(bin2hex(random_bytes(4)));
$institutionIds = [];
$savedImages = [];
$oldImage = 'student_20261007_110400_' . str_pad(substr($suffix, 0, 8), 12, '0') . '.png';
$oldPath = __DIR__ . '/../uploads/student_images/' . $oldImage;

try {
    $institutionStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    foreach (['a', 'b'] as $tenant) {
        $name = 'DEV_TEST_Photo_' . strtoupper($tenant) . '_' . $suffix;
        $email = "dev_test_photo_{$tenant}_{$suffix}@example.invalid";
        $institutionStmt->bind_param('ss', $name, $email);
        $institutionStmt->execute();
        $institutionIds[] = (int)$conn->insert_id;
    }
    $institutionStmt->close();

    if (!is_dir(dirname($oldPath))) mkdir(dirname($oldPath), 0755, true);
    file_put_contents($oldPath, 'old test photo');
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, student_image, status) VALUES (?, ?, 'DEV_TEST Photo Student', ?, 'active')");
    $roll = 'DEV-PHOTO-' . strtoupper($suffix);
    $studentStmt->bind_param('iss', $institutionIds[0], $roll, $oldImage);
    $studentStmt->execute();
    $studentId = (int)$conn->insert_id;
    $studentStmt->close();

    $serviceA = new StudentService($conn, $institutionIds[0]);
    $upload = photoUpdateUpload();
    $result = $serviceA->updateStudentPhoto($studentId, $upload, 'DEV_TEST@example.invalid');
    photoUpdateAssert(($result['status'] ?? '') === 'success', 'Photo-only update failed.');
    $savedImages[] = (string)$result['filename'];
    photoUpdateAssert(!is_file($oldPath), 'Replaced custom photo was not removed.');
    photoUpdateAssert(is_file(__DIR__ . '/../uploads/student_images/' . $result['filename']), 'New photo file was not stored.');

    $serviceB = new StudentService($conn, $institutionIds[1]);
    $crossTenantUpload = photoUpdateUpload();
    $crossTenantResult = $serviceB->updateStudentPhoto($studentId, $crossTenantUpload, 'DEV_TEST@example.invalid');
    @unlink($crossTenantUpload['tmp_name']);
    photoUpdateAssert(($crossTenantResult['status'] ?? '') === 'error', 'Cross-tenant photo update was not rejected.');

    echo "Student photo-only update test passed.\n";
} finally {
    foreach ($institutionIds as $institutionId) {
        $deleteStudents = $conn->prepare('DELETE FROM students WHERE institution_id = ?');
        $deleteStudents->bind_param('i', $institutionId);
        $deleteStudents->execute();
        $deleteStudents->close();
        $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $deleteInstitution->bind_param('i', $institutionId);
        $deleteInstitution->execute();
        $deleteInstitution->close();
    }
    @unlink($oldPath);
    foreach ($savedImages as $image) {
        @unlink(__DIR__ . '/../uploads/student_images/' . basename($image));
    }
}
