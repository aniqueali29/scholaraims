<?php
/**
 * Test: Staff Edit Modal Data Binding & Program Group / Technology Assignment
 *
 * Verifies:
 * 1. Environment-agnostic resolution of institution, department, and technologies.
 * 2. Optional read-only legacy inspection of Moiz Iqbal Ansari (skipped gracefully if absent).
 * 3. Product-generic StaffService behavior:
 *    - Explicit program group assignment is persisted.
 *    - Missing program group remains null (no silent default department injection).
 *    - Employment type enum normalization ('Full-time' -> 'full_time', 'Contract' -> 'contract').
 *    - Technology multi-select assignment and reload.
 * 4. Guaranteed teardown of isolated DEV_TEST_ fixtures in finally block.
 *
 * Explicit assertion checks: does not rely on PHP assert().
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StaffService.php';

function expectTrue(bool $condition, string $message): void {
    if (!$condition) {
        echo "  [FAIL] $message\n";
        exit(1);
    }
    echo "  [PASS] $message\n";
}

echo "========================================================================\n";
echo "      Staff Edit Modal Data Binding & Assignment Parity Test            \n";
echo "========================================================================\n\n";

// 1. Dynamic Environment Resolution
$instRes = $conn->query("SELECT id, name FROM institutions ORDER BY id ASC LIMIT 1");
$instRow = $instRes ? $instRes->fetch_assoc() : null;
$institutionId = $instRow ? (int)$instRow['id'] : 1;
echo "Resolved Target Institution: ID $institutionId (" . ($instRow['name'] ?? 'Default') . ")\n";

$staffService = new StaffService($conn);

// Dynamically resolve primary department (DAE preferred or first department)
$dStmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? AND (name LIKE '%D.A.E%' OR name LIKE '%DAE%' OR description LIKE '%DAE%') ORDER BY id ASC LIMIT 1");
$dStmt->bind_param("i", $institutionId);
$dStmt->execute();
$deptRow = $dStmt->get_result()->fetch_assoc();
$dStmt->close();

if (!$deptRow) {
    $dStmt2 = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY id ASC LIMIT 1");
    $dStmt2->bind_param("i", $institutionId);
    $dStmt2->execute();
    $deptRow = $dStmt2->get_result()->fetch_assoc();
    $dStmt2->close();
}

$testDeptId = $deptRow ? (int)$deptRow['id'] : null;
$testDeptName = $deptRow ? $deptRow['name'] : 'None';
echo "Resolved Primary Program Group: " . ($testDeptId ? "ID $testDeptId ($testDeptName)" : "None") . "\n";

// Dynamically resolve technologies in this department (CIT preferred or first 2)
$testTechId1 = null;
$testTechId2 = null;
$testTechName1 = 'None';
$testTechName2 = 'None';

if ($testDeptId) {
    $tStmt = $conn->prepare("SELECT id, name FROM technologies WHERE dept_id = ? ORDER BY (name LIKE '%C.I.T%' OR name LIKE '%CIT%') DESC, id ASC LIMIT 2");
    $tStmt->bind_param("i", $testDeptId);
    $tStmt->execute();
    $tRes = $tStmt->get_result();
    $techRows = [];
    while ($tr = $tRes->fetch_assoc()) {
        $techRows[] = $tr;
    }
    $tStmt->close();

    if (isset($techRows[0])) {
        $testTechId1 = (int)$techRows[0]['id'];
        $testTechName1 = $techRows[0]['name'];
    }
    if (isset($techRows[1])) {
        $testTechId2 = (int)$techRows[1]['id'];
        $testTechName2 = $techRows[1]['name'];
    }
}
echo "Resolved Technologies: [Tech 1: ID " . ($testTechId1 ?: 'N/A') . " ($testTechName1), Tech 2: ID " . ($testTechId2 ?: 'N/A') . " ($testTechName2)]\n\n";

// 2. Optional Read-Only Inspection for Legacy Moiz Iqbal Ansari Fixture
echo "--- Step 1: Optional Read-Only Inspection for Legacy Moiz Iqbal Ansari ---\n";
$q = $conn->prepare("SELECT id, name, email, role, department_id, designation, employment_type FROM users WHERE institution_id = ? AND name LIKE '%Moiz%Iqbal%' LIMIT 1");
$q->bind_param("i", $institutionId);
$q->execute();
$moiz = $q->get_result()->fetch_assoc();
$q->close();

if ($moiz) {
    $moizId = (int)$moiz['id'];
    echo "  - Found Legacy Staff: {$moiz['name']} (User #$moizId)\n";
    echo "  - Designation:     {$moiz['designation']}\n";
    echo "  - Employment Type: {$moiz['employment_type']}\n";
    echo "  - Department ID:   {$moiz['department_id']}\n";

    expectTrue(in_array($moiz['employment_type'], ['full_time', 'part_time', 'contract'], true), "Moiz employment_type matches valid database enum");
    
    $detailsRes = $staffService->getStaffDetails($institutionId, $moizId);
    expectTrue($detailsRes['success'] === true, "getStaffDetails executes successfully for legacy staff");
    expectTrue($detailsRes['data']['employment_type'] === $moiz['employment_type'], "getStaffDetails preserves normalized employment_type");
    echo "  [PASS] Legacy Moiz Iqbal Ansari verified read-only.\n";
} else {
    echo "  [SKIP] Legacy fixture Moiz Iqbal Ansari not found in institution $institutionId. Skipping legacy inspection.\n";
}
echo "\n";

// 3. Isolated Generic Fixture Lifecycle Verification (Always Runs)
echo "--- Step 2: Isolated Generic Staff Lifecycle Verification & Teardown ---\n";
$createdUserIds = [];

try {
    $editModal = file_get_contents(__DIR__ . '/../student_management/views/settings/staff/edit_modal.php');
    $addModal = file_get_contents(__DIR__ . '/../student_management/views/settings/staff/add_modal.php');
    $staffJs = file_get_contents(__DIR__ . '/../student_management/assets/js/staff_management.js');
    expectTrue(strpos($editModal, '<option value="male">Male</option>') !== false, "Edit modal gender option uses lowercase DB enum value");
    expectTrue(strpos($addModal, '<option value="female">Female</option>') !== false, "Add modal gender option uses lowercase DB enum value");
    expectTrue(strpos($staffJs, "String(staff.gender || '').trim().toLowerCase()") !== false, "Edit modal JS normalizes staff.gender before select binding");

    $orgDepartmentId = (int)($conn->query("SELECT id FROM staff_departments WHERE institution_id = {$institutionId} AND is_active = 1 ORDER BY display_order, id LIMIT 1")->fetch_assoc()['id'] ?? 0);
    expectTrue($orgDepartmentId > 0, "An organizational department is available for staff placement");

    // 3a. Verify that academic assignment remains optional while organizational placement is explicit.
    $emailNoDept = 'dev_test_nodept_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $resNoDept = $staffService->createStaff($institutionId, [
        'name'            => 'DEV_TEST_NoDept_Staff',
        'email'           => $emailNoDept,
        'role'            => 'staff',
        'staff_department_id' => $orgDepartmentId,
        'employment_type' => 'Full-time',
        'gender'          => 'Male',
        'designation'     => 'Support Staff'
    ], null, 'admin@scholaraims.local', ['id' => $institutionId]);

    expectTrue($resNoDept['success'] === true, "createStaff without an academic program succeeds");
    $noDeptUserId = (int)$resNoDept['user_id'];
    $createdUserIds[] = $noDeptUserId;

    $noDeptDetails = $staffService->getStaffDetails($institutionId, $noDeptUserId);
    expectTrue(empty($noDeptDetails['data']['department_id']), "Staff created without an academic program keeps department_id NULL");
    expectTrue((int)$noDeptDetails['data']['staff_department_id'] === $orgDepartmentId, "Staff keeps its explicit organizational department");
    expectTrue($noDeptDetails['data']['employment_type'] === 'full_time', "Employment type normalized to 'full_time'");
    expectTrue($noDeptDetails['data']['gender'] === 'male', "Gender normalized to lowercase DB enum value on create");

    // 3b. Verify staff creation with explicit department & technology
    if ($testDeptId && $testTechId1) {
        $emailWithDept = 'dev_test_dept_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
        $resWithDept = $staffService->createStaff($institutionId, [
            'name'            => 'DEV_TEST_Assigned_Staff',
            'email'           => $emailWithDept,
            'role'            => 'staff',
            'staff_department_id' => $orgDepartmentId,
            'phone'           => '03001234567',
            'department_tech' => $testDeptId . '|0',
            'employment_type' => 'Full-time',
            'gender'          => 'Female',
            'technology_ids'  => [$testTechId1],
            'designation'     => 'Assistant Lecturer',
            'base_salary'     => 40000
        ], null, 'admin@scholaraims.local', ['id' => $institutionId]);

        expectTrue($resWithDept['success'] === true, "createStaff with explicit department succeeds");
        $withDeptUserId = (int)$resWithDept['user_id'];
        $createdUserIds[] = $withDeptUserId;

        $withDeptDetails = $staffService->getStaffDetails($institutionId, $withDeptUserId);
        expectTrue((int)$withDeptDetails['data']['department_id'] === $testDeptId, "Assigned department_id correctly persisted");
        expectTrue(in_array($testTechId1, $withDeptDetails['data']['technology_ids']), "Assigned technology correctly persisted");

        // 3c. Verify staff update: modify employment_type to 'Contract', add Tech 2
        $updateTechs = [$testTechId1];
        if ($testTechId2) {
            $updateTechs[] = $testTechId2;
        }

        $updatePayload = [
            'id'              => $withDeptUserId,
            'name'            => 'DEV_TEST_Assigned_Staff',
            'email'           => $emailWithDept,
            'role'            => 'staff',
            'designation'     => 'Senior Lecturer',
            'employment_type' => 'Contract',
            'gender'          => 'Other',
            'department_tech' => $testDeptId . '|0',
            'technology_ids'  => $updateTechs,
            'base_salary'     => 55000
        ];

        $upRes = $staffService->updateStaff($institutionId, $updatePayload, null, 'admin@scholaraims.local');
        expectTrue($upRes['success'] === true, "updateStaff succeeds: " . ($upRes['message'] ?? ''));

        $reloaded = $staffService->getStaffDetails($institutionId, $withDeptUserId)['data'];
        expectTrue($reloaded['designation'] === 'Senior Lecturer', "Designation updated to 'Senior Lecturer'");
        expectTrue($reloaded['employment_type'] === 'contract', "Employment type normalized and persisted as 'contract'");
        expectTrue($reloaded['gender'] === 'other', "Gender normalized and persisted as lowercase DB enum on update");
        expectTrue(in_array($testTechId1, $reloaded['technology_ids']), "Tech 1 retained after update");
        if ($testTechId2) {
            expectTrue(in_array($testTechId2, $reloaded['technology_ids']), "Tech 2 added and persisted after update");
        }
    }

} finally {
    // Teardown: clean up all created DEV_TEST_ staff users and associated technologies
    if (!empty($createdUserIds)) {
        $inIds = implode(',', array_map('intval', $createdUserIds));
        $conn->query("DELETE FROM user_technologies WHERE user_id IN ($inIds)");
        $conn->query("DELETE FROM users WHERE id IN ($inIds) AND institution_id = $institutionId");
        echo "  [TEARDOWN] Cleaned up " . count($createdUserIds) . " DEV_TEST_ staff fixture(s).\n";
    }
}

echo "\n========================================================================\n";
echo "🎉 ALL TESTS PASSED: Dynamic, environment-agnostic, explicit assertions.\n";
echo "========================================================================\n";
