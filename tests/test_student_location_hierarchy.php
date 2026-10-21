<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentLocationService.php';

$passed = 0;
$failed = 0;
$assert = static function(bool $condition, string $message) use (&$passed, &$failed): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    $condition ? $passed++ : $failed++;
};

$institution = $conn->query('SELECT id FROM institutions ORDER BY id ASC LIMIT 1')->fetch_assoc();
if (!$institution) {
    fwrite(STDERR, "No institution available for location hierarchy test.\n");
    exit(1);
}

$institutionId = (int)$institution['id'];
$prefix = 'DEV_TEST_LOC_' . strtoupper(bin2hex(random_bytes(4)));
$service = new StudentLocationService($conn, $institutionId);
$sidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
$admissionModal = file_get_contents(__DIR__ . '/../student_management/views/students/modals/edit_student_modal.php');
$locationLayout = file_get_contents(__DIR__ . '/../student_management/views/student_locations/location_layout.php');

$assert(!str_contains($sidebar, '>Locations<'), 'Locations is not exposed as an Admission sidebar item');
$assert(
    str_contains($admissionModal, 'href="admission-locations"')
        && str_contains($admissionModal, 'Add more locations from here'),
    'Admission details provide a direct link beneath Domicile Location'
);
$assert(
    str_contains($locationLayout, 'Area / Town <span class="fw-normal">(optional)</span>')
        && !preg_match('/name="area"[^>]*required/', $locationLayout),
    'Area/Town is optional in location create and edit forms'
);

try {
    $created = $service->create([
        'province' => $prefix,
        'city' => 'Test City',
        'district' => 'Test District',
        'area' => 'Test Area',
    ]);
    $assert($created['ok'] === true, 'Creates a four-level location row');

    $stmt = $conn->prepare('SELECT id FROM student_location_options WHERE institution_id = ? AND province = ? LIMIT 1');
    $stmt->bind_param('is', $institutionId, $prefix);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $locationId = (int)($row['id'] ?? 0);
    $assert($locationId > 0, 'Created location is tenant-scoped');

    $tree = $service->tree(true);
    $assert(($tree[$prefix]['Test City']['Test District'][0] ?? '') === 'Test Area', 'Tree exposes Province > City > District > Area');

    $updated = $service->update($locationId, [
        'province' => $prefix,
        'city' => 'Updated City',
        'district' => '',
        'area' => 'Updated Area',
    ]);
    $assert($updated['ok'] === true, 'Locations page service can edit a row');
    $tree = $service->tree(true);
    $assert(($tree[$prefix]['Updated City'][''][0] ?? '') === 'Updated Area', 'District is optional for city-wide areas');

    $withoutArea = $service->create([
        'province' => $prefix,
        'city' => 'No Area City',
        'district' => 'Optional District',
        'area' => '',
    ]);
    $assert($withoutArea['ok'] === true, 'Backend accepts a location without Area/Town');
    $tree = $service->tree(true);
    $assert(
        isset($tree[$prefix]['No Area City'])
            && array_key_exists('Optional District', $tree[$prefix]['No Area City'])
            && $tree[$prefix]['No Area City']['Optional District'] === [],
        'Location picker keeps City and District entries when Area/Town is blank'
    );

    $assert($service->setActive($locationId, false), 'Location can be hidden');
    $tree = $service->tree(true);
    $assert(!isset($tree[$prefix]['Updated City']), 'Hidden location is excluded from the student picker');
} finally {
    $stmt = $conn->prepare('DELETE FROM student_location_options WHERE institution_id = ? AND province = ?');
    $stmt->bind_param('is', $institutionId, $prefix);
    $stmt->execute();
    $stmt->close();
}

echo "Passed: {$passed}, Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
