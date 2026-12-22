<?php
/**
 * Regression Test: Staff Management Status Filter UI State Binding
 * Verifies that header.php renders staff-specific selector id="staffStatusFilter",
 * data-current-status, and selects the matching option based on $filters['status'].
 */

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', 'test_nonce_' . bin2hex(random_bytes(8)));
}

$headerPath = __DIR__ . '/../student_management/views/settings/staff/header.php';

function renderStaffHeaderForTest(string $headerPath, array $filtersInput): string {
    if (isset($filtersInput['status'])) {
        $_GET['status'] = $filtersInput['status'];
    }

    $filters = $filtersInput;
    $dynamic_roles = [
        'teacher' => 'Teacher',
        'accountant' => 'Accountant'
    ];
    $departments_tree = [];
    $designation_master_list = [
        ['name' => 'Lab Assistant', 'recommended_role' => 'staff'],
        ['name' => 'Assistant Librarian', 'recommended_role' => 'staff'],
    ];
    $filter_counts = [
        'status' => ['active' => 7, 'all' => 10, 'inactive' => 2, 'left' => 1],
        'role' => ['all' => 7, 'teacher' => 4, 'accountant' => 3],
        'dept' => ['all' => 7, 'none' => 3],
        'staff_department' => ['all' => 7, -1 => 7],
        'tech' => [],
        'designation' => ['all' => 7, 'title:lab assistant' => 3, 'title:assistant librarian' => 2, 'title:former title' => 1, 'title:' => 1],
    ];

    ob_start();
    include $headerPath;
    return (string)ob_get_clean();
}

$testCases = [
    'all' => [
        'filters' => ['status' => 'all'],
        'expected_id' => 'id="staffStatusFilter"',
        'expected_data' => 'data-current-status="all"',
        'expected_selected' => '<option value="all" selected'
    ],
    'inactive' => [
        'filters' => ['status' => 'inactive'],
        'expected_id' => 'id="staffStatusFilter"',
        'expected_data' => 'data-current-status="inactive"',
        'expected_selected' => '<option value="inactive" selected'
    ],
    'left' => [
        'filters' => ['status' => 'left'],
        'expected_id' => 'id="staffStatusFilter"',
        'expected_data' => 'data-current-status="left"',
        'expected_selected' => '<option value="left" selected'
    ],
    'active' => [
        'filters' => ['status' => 'active'],
        'expected_id' => 'id="staffStatusFilter"',
        'expected_data' => 'data-current-status="active"',
        'expected_selected' => '<option value="active" selected'
    ],
    'fallback_from_get' => [
        'filters' => [], // no filters['status']
        'get_status' => 'inactive',
        'expected_id' => 'id="staffStatusFilter"',
        'expected_data' => 'data-current-status="inactive"',
        'expected_selected' => '<option value="inactive" selected'
    ]
];

echo "Running Staff Management Status Filter UI Binding Tests...\n";

foreach ($testCases as $name => $case) {
    if (isset($case['get_status'])) {
        $_GET['status'] = $case['get_status'];
    } else {
        unset($_GET['status']);
    }

    $html = renderStaffHeaderForTest($headerPath, $case['filters']);

    if (!str_contains($html, $case['expected_id'])) {
        echo "[FAIL] {$name}: Missing {$case['expected_id']}\n";
        exit(1);
    }
    if (!str_contains($html, $case['expected_data'])) {
        echo "[FAIL] {$name}: Missing {$case['expected_data']}\n";
        exit(1);
    }
    if (!str_contains($html, $case['expected_selected'])) {
        echo "[FAIL] {$name}: Missing {$case['expected_selected']}\n";
        exit(1);
    }

    echo "  [PASS] {$name}: correctly rendered {$case['expected_id']}, {$case['expected_data']}, and {$case['expected_selected']}\n";
}

echo "\nChecking Staff Management JS Selector Wiring...\n";
$jsPath = __DIR__ . '/../student_management/assets/js/staff_management.js';
if (!file_exists($jsPath)) {
    echo "[FAIL] JS file not found at: {$jsPath}\n";
    exit(1);
}

$jsContent = file_get_contents($jsPath);

if (str_contains($jsContent, '#statusFilter')) {
    echo "[FAIL] staff_management.js still contains obsolete selector '#statusFilter'\n";
    exit(1);
}

if (!str_contains($jsContent, '#staffStatusFilter')) {
    echo "[FAIL] staff_management.js does not contain staff-specific selector '#staffStatusFilter'\n";
    exit(1);
}

echo "  [PASS] staff_management.js verified: 0 occurrences of '#statusFilter', uses '#staffStatusFilter' everywhere.\n";

echo "\nChecking Staff Designation Filter UI & JS Wiring...\n";
$designationHtml = renderStaffHeaderForTest($headerPath, [
    'status' => 'active',
    'designation' => 'Assistant Librarian',
]);

foreach (['No active department (7)', 'No active program (3)', 'Assistant Librarian (2)', 'Former Title (1)', 'No designation (1)'] as $expected) {
    if (!str_contains($designationHtml, $expected)) {
        throw new RuntimeException("Missing staff filter count: $expected");
    }
}

if (!str_contains($designationHtml, 'id="designationFilter"')) {
    echo "[FAIL] Header missing designation filter selector.\n";
    exit(1);
}
if (!str_contains($designationHtml, '<option value="Assistant Librarian" selected')) {
    echo "[FAIL] Header does not preserve selected designation filter.\n";
    exit(1);
}
if (!str_contains($jsContent, '#designationFilter')) {
    echo "[FAIL] staff_management.js does not listen to #designationFilter.\n";
    exit(1);
}
if (!str_contains($jsContent, 'designation=')) {
    echo "[FAIL] staff_management.js does not include designation in staff list URL.\n";
    exit(1);
}

echo "  [PASS] designation filter selector, selected value, and JS URL wiring verified.\n";

echo "\nAll Staff Management Status Filter UI Binding & JS Wiring Tests PASSED!\n";
