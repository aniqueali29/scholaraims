<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';

$controller = file_get_contents(__DIR__ . '/../student_management/students.php');
$filters = file_get_contents(__DIR__ . '/../student_management/views/students/filters.php');
$script = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
$service = file_get_contents(__DIR__ . '/../includes/StudentService.php');
$preview = file_get_contents(__DIR__ . '/../includes/PreviewService.php');

$checks = [
    "\$photo_status_filter = strtolower(trim(\$_GET['photo_status'] ?? 'all'))" => $controller,
    "'photo_status' => \$photo_status_filter" => $controller,
    'id="photoStatusFilter"' => $filters,
    '>Has Image<' => $filters,
    '>No Image<' => $filters,
    "params.append('photo_status', photoStatusVal)" => $script,
    "'photoStatusFilter'" => $script,
    "\$photoStatus === 'has'" => $service,
    "\$photoStatus === 'missing'" => $service,
    "'photo_status' => \$params['photo_status'] ?? 'all'" => $preview,
];

foreach ($checks as $needle => $haystack) {
    if (strpos($haystack, $needle) === false) {
        fwrite(STDERR, "FAIL: Student photo filter is missing: {$needle}\n");
        exit(1);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = 0;

try {
    $institutionName = "DEV_TEST_Photo_Filter_{$suffix}";
    $institutionEmail = strtolower($institutionName) . '@example.invalid';
    $institution = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $institution->bind_param('ss', $institutionName, $institutionEmail);
    $institution->execute();
    $institutionId = (int)$conn->insert_id;
    $institution->close();

    $student = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, student_image, status) VALUES (?, 0, ?, ?, ?, 'active')");
    foreach ([
        ['HAS', 'real-photo.webp'],
        ['EMPTY', ''],
        ['DEFAULT', 'student_default.png'],
        ['PLACEHOLDER', 'placeholder.png'],
        ['USER_PLACEHOLDER', 'user-placeholder.png'],
    ] as [$label, $image]) {
        $roll = "DEV_TEST_{$label}_{$suffix}";
        $name = "Photo Filter {$label}";
        $student->bind_param('isss', $institutionId, $roll, $name, $image);
        $student->execute();
    }
    $student->close();

    $service = new StudentService($conn, $institutionId, 0);
    $baseFilters = ['session' => 'all', 'status' => 'all', 'limit' => 'all'];
    $withImages = $service->getStudentsPaginated($baseFilters + ['photo_status' => 'has'], [], false);
    $withoutImages = $service->getStudentsPaginated($baseFilters + ['photo_status' => 'missing'], [], false);

    if ((int)$withImages['total'] !== 1 || (int)$withoutImages['total'] !== 4) {
        fwrite(STDERR, "FAIL: Photo filter returned unexpected totals.\n");
        exit(1);
    }
} finally {
    if ($institutionId > 0) {
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
}

echo "Student photo filter wiring and query checks passed.\n";
