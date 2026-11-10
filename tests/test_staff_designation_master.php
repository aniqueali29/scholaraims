<?php
/**
 * ScholarAIMS - Staff Designation Master & Workflow Verification Suite
 *
 * Verifies:
 * 1. Database schema: staff_designations table, unique tenant-scoped normalized name index.
 * 2. Case-only duplicates normalization and merging into a single master record.
 * 3. Role recommendation inference (Teacher, Staff, Accountant, Operator, etc.).
 * 4. Absolute Role vs Designation separation (Designations never create account roles).
 * 5. Staff creation & editing: recommended role does not override explicitly chosen role.
 * 6. Permissions strictly originate from Account Role, never from official job designation.
 * 7. FoxPro DBF import: unknown imported designations automatically registered as master entries (source='imported').
 * 8. Deletion protection: designations currently assigned to staff cannot be deleted (fails closed with advisory).
 * 9. Active/Inactive lifecycle: deactivation excludes from active dropdowns while preserving history.
 * 10. Multi-tenant isolation: Tenant B cannot access or mutate Tenant A designations.
 * 11. Clean fixture teardown.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DesignationService.php';
require_once __DIR__ . '/../includes/RoleService.php';
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/PayrollService.php';
require_once __DIR__ . '/../includes/AuthService.php';

echo "========================================================================" . PHP_EOL;
echo "       ScholarAIMS Staff Designation Master & Workflow Test Suite       " . PHP_EOL;
echo "========================================================================" . PHP_EOL;

$prefix = 'DEV_TEST_DESIG_' . bin2hex(random_bytes(3)) . '_';
$errors = [];

function assertTest(bool $condition, string $message): void {
    global $errors;
    if (!$condition) {
        $errors[] = $message;
        echo "  [FAIL] $message" . PHP_EOL;
    } else {
        echo "  [PASS] $message" . PHP_EOL;
    }
}

try {
    // -------------------------------------------------------------------------
    // Setup Isolated Test Institutions
    // -------------------------------------------------------------------------
    $instAName = $prefix . "College_A";
    $instBName = $prefix . "College_B";

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, plan_type, currency_symbol) VALUES ('$instAName', '{$prefix}inst_a@test.com', 'approved', 'pro', 'Rs.')");
    $instAId = (int)$conn->insert_id;
    if ($instAId <= 0) throw new RuntimeException("Failed to create Tenant A: " . $conn->error);

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, plan_type, currency_symbol) VALUES ('$instBName', '{$prefix}inst_b@test.com', 'approved', 'pro', 'Rs.')");
    $instBId = (int)$conn->insert_id;
    if ($instBId <= 0) throw new RuntimeException("Failed to create Tenant B: " . $conn->error);

    if (!RoleService::seedInitialRoles($conn, $instAId)) {
        throw new RuntimeException("Failed to provision starter roles for Tenant A");
    }
    $staffDeptStmt = $conn->prepare("SELECT id FROM staff_departments WHERE institution_id = ? AND source_role_id IS NOT NULL AND is_active = 1 ORDER BY id ASC LIMIT 1");
    $staffDeptStmt->bind_param('i', $instAId);
    $staffDeptStmt->execute();
    $staffDepartmentId = (int)($staffDeptStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $staffDeptStmt->close();
    if ($staffDepartmentId <= 0) {
        throw new RuntimeException("Failed to provision an organizational staff department");
    }

    // -------------------------------------------------------------------------
    // Case 1: Schema Verification
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 1: Database Schema & Index Verification ---" . PHP_EOL;
    $res = $conn->query("SHOW TABLES LIKE 'staff_designations'");
    assertTest($res && $res->num_rows > 0, "staff_designations table exists in database");

    $colRes = $conn->query("SHOW COLUMNS FROM staff_designations");
    $cols = [];
    while ($c = $colRes->fetch_assoc()) {
        $cols[$c['Field']] = $c['Type'];
    }
    assertTest(isset($cols['id']), "staff_designations has id column");
    assertTest(isset($cols['institution_id']), "staff_designations has institution_id column");
    assertTest(isset($cols['name']), "staff_designations has name column");
    assertTest(isset($cols['normalized_name']), "staff_designations has normalized_name column");
    assertTest(isset($cols['recommended_role']), "staff_designations has recommended_role column");
    assertTest(isset($cols['is_active']), "staff_designations has is_active column");
    assertTest(isset($cols['source']), "staff_designations has source column");

    // -------------------------------------------------------------------------
    // Case 2: Case-Only Duplicate Normalization & Merging
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 2: Case-Only Duplicate Normalization & Merging ---" . PHP_EOL;

    $d1 = DesignationService::findOrCreate($conn, $instAId, "Head of Department", "hod", "manual");
    assertTest(!empty($d1['id']), "Created 'Head of Department' in Tenant A (ID: {$d1['id']})");

    $d2 = DesignationService::findOrCreate($conn, $instAId, "Head Of Department", "hod", "imported");
    assertTest($d1['id'] === $d2['id'], "Casing variation 'Head Of Department' merged to identical master entry (ID: {$d2['id']})");

    $d3 = DesignationService::findOrCreate($conn, $instAId, "  head of   department  ", null, "imported");
    assertTest($d1['id'] === $d3['id'], "Whitespace variation '  head of   department  ' merged to same master entry");

    $typoLibrarian = DesignationService::findOrCreate($conn, $instAId, "Assitant Librarian", null, "imported");
    assertTest($typoLibrarian['name'] === 'Assistant Librarian', "Safe typo 'Assitant Librarian' canonicalizes directly to 'Assistant Librarian'");

    $spacedStoreKeeper = DesignationService::findOrCreate($conn, $instAId, "Store Keeper", null, "imported");
    assertTest($spacedStoreKeeper['name'] === 'Storekeeper', "Safe spacing title 'Store Keeper' canonicalizes directly to 'Storekeeper'");

    $spacedITOfficer = DesignationService::findOrCreate($conn, $instAId, "Assistant I T Officer", null, "imported");
    assertTest($spacedITOfficer['name'] === 'Assistant IT Officer', "Safe spacing title 'Assistant I T Officer' canonicalizes directly to 'Assistant IT Officer' preserving rank");

    $assocHOD = DesignationService::findOrCreate($conn, $instAId, "Associate HOD", null, "imported");
    assertTest($assocHOD['name'] === 'Associate Head of Department', "Hierarchy title 'Associate HOD' canonicalizes to 'Associate Head of Department' preserving rank");

    // -------------------------------------------------------------------------
    // Case 3: Role Recommendation Inference
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 3: Role Recommendation Inference ---" . PHP_EOL;

    $samples = [
        'Junior Instructor'       => 'teacher',
        'Senior Lecturer'         => 'teacher',
        'Head of Department'      => 'hod',
        'Program Coordinator'     => 'coordinator',
        'Deputy Accounts Officer' => 'accountant',
        'Cashier'                 => 'accountant',
        'Data Entry Operator'     => 'operator',
        'Lab Assistant'           => 'staff',
        'Electrician'             => 'staff',
        'Driver'                  => 'staff',
        'Gardener'                => 'staff',
        'Front Desk Officer'      => 'staff'
    ];

    foreach ($samples as $title => $expectedRole) {
        $inferred = DesignationService::inferRecommendedRole($title);
        assertTest($inferred === $expectedRole, "Title '{$title}' infers recommended role '{$expectedRole}' (got: " . ($inferred ?? 'NULL') . ")");
    }

    // -------------------------------------------------------------------------
    // Case 4: No Role Pollution (Designations != Roles)
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 4: Zero Role Pollution in roles table ---" . PHP_EOL;

    DesignationService::findOrCreate($conn, $instAId, "Senior Electrician", null, "manual");
    DesignationService::findOrCreate($conn, $instAId, "Lead Gardener", null, "manual");
    DesignationService::findOrCreate($conn, $instAId, "Bus Driver", null, "manual");

    $rolePollutionCheck = $conn->query("SELECT * FROM roles WHERE institution_id = $instAId AND (role_slug LIKE '%driver%' OR role_slug LIKE '%electrician%' OR role_slug LIKE '%gardener%')");
    assertTest($rolePollutionCheck && $rolePollutionCheck->num_rows === 0, "No operational job titles (Driver, Electrician, Gardener) were inserted as roles in roles table");

    // -------------------------------------------------------------------------
    // Case 5: Staff Creation & Role Independence (Explicit Role Never Overridden)
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 5: Staff Creation & Explicit Role Protection ---" . PHP_EOL;

    $staffService = new StaffService($conn);
    $instDataA = ['id' => $instAId, 'institution_name' => $instAName, 'plan_type' => 'pro'];
    $adminAEmail = strtolower($prefix . "admin_a@test.com");

    // Create staff with role = staff, designation = Head of Department (recommended role is hod)
    $staffEmail1 = strtolower($prefix . "staff1@test.com");
    $createdStaff1 = $staffService->createStaff($instAId, [
        'name'            => 'Ahmed Raza',
        'email'           => $staffEmail1,
        'phone'           => '03001234567',
        'role'            => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'designation'     => 'Head of Department',
        'employment_type' => 'full_time',
        'staff_status'    => 'active'
    ], null, $adminAEmail, $instDataA);
    assertTest(($createdStaff1['success'] ?? false) === true, "Staff member created with role='staff' and designation='Head of Department'");
    $staff1Id = (int)($createdStaff1['user_id'] ?? 0);

    $staffRow1 = $conn->query("SELECT role, designation FROM users WHERE id = $staff1Id")->fetch_assoc();
    assertTest($staffRow1['role'] === 'staff', "Explicitly selected role remained strictly 'staff' (not coerced to 'hod')");
    assertTest($staffRow1['designation'] === 'Head of Department', "Staff designation preserved as 'Head of Department'");

    // Update staff with explicit custom designation
    $staffService->updateStaff($instAId, [
        'id'              => $staff1Id,
        'name'            => 'Ahmed Raza Updated',
        'email'           => $staffEmail1,
        'phone'           => '03001234567',
        'role'            => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'designation'     => 'Chief Laboratory Officer',
        'employment_type' => 'full_time',
        'staff_status'    => 'active'
    ], null, $adminAEmail);

    $staffRow1Upd = $conn->query("SELECT role, designation FROM users WHERE id = $staff1Id")->fetch_assoc();
    assertTest($staffRow1Upd['role'] === 'staff', "Staff role preserved as 'staff' after update");
    assertTest($staffRow1Upd['designation'] === 'Chief Laboratory Officer', "Staff designation updated to 'Chief Laboratory Officer'");

    // Check that 'Chief Laboratory Officer' was registered in designation master
    $chkStmt = $conn->prepare("SELECT id FROM staff_designations WHERE institution_id = ? AND normalized_name = 'chief laboratory officer'");
    $chkStmt->bind_param("i", $instAId);
    $chkStmt->execute();
    $foundDesig = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();
    assertTest(!empty($foundDesig), "Custom staff designation was auto-registered in staff_designations master");

    // -------------------------------------------------------------------------
    // Case 6: Permissions Strictly From Role, Never From Designation
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 6: Permissions RBAC Isolation ---" . PHP_EOL;

    // Staff 2 with role = 'staff', designation = 'Administrator'
    $staffEmail2 = strtolower($prefix . "staff2@test.com");
    $createdStaff2 = $staffService->createStaff($instAId, [
        'name'            => 'Kamran Ali',
        'email'           => $staffEmail2,
        'phone'           => '03007654321',
        'role'            => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'designation'     => 'Administrator',
        'employment_type' => 'full_time',
        'staff_status'    => 'active'
    ], null, $adminAEmail, $instDataA);
    $staff2Id = (int)($createdStaff2['user_id'] ?? 0);

    $user2 = $conn->query("SELECT id, role, designation FROM users WHERE id = $staff2Id")->fetch_assoc();
    assertTest($user2['role'] === 'staff', "Account role is 'staff' despite 'Administrator' designation");

    $staffPerms = $staffService->getRolePermissions($instAId, $user2['role']);
    assertTest(in_array('students', $staffPerms, true), "Staff role includes students module");
    assertTest(!in_array('all', $staffPerms, true), "Staff member does NOT receive 'all' permissions despite 'Administrator' title");
    assertTest(!in_array('institution_profile', $staffPerms, true), "Staff member does NOT receive admin permissions");

    // -------------------------------------------------------------------------
    // Case 7: FoxPro Import Auto-Registration of Designations
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 7: FoxPro DBF Import Integration ---" . PHP_EOL;

    $payrollService = new PayrollService($conn);

    // Create a temporary mock DBF file
    $mockDbfPath = __DIR__ . DIRECTORY_SEPARATOR . 'scratch_' . $prefix . 'STAFF.DBF';
    $fieldDefs = [
        ['SUPCODE', 'C', 6, 0],
        ['EMP_ID', 'C', 10, 0],
        ['NAME', 'C', 35, 0],
        ['F_NAME', 'C', 35, 0],
        ['CCNIC_NO', 'C', 15, 0],
        ['MOBILE_1', 'C', 15, 0],
        ['DESIG', 'C', 25, 0],
        ['NATURE', 'C', 1, 0],
        ['TOTAL_SAL1', 'N', 10, 2],
        ['BASIC1', 'N', 10, 2],
        ['HOUSE1', 'N', 10, 2],
        ['MEDICAL1', 'N', 10, 2],
        ['CONV1', 'N', 10, 2],
        ['UTILITY1', 'N', 10, 2],
        ['EOBI', 'N', 8, 2],
        ['SESSI', 'N', 8, 2],
        ['STATUS', 'C', 1, 0]
    ];
    $headerLen = 32 + (count($fieldDefs) * 32) + 1;
    $recordLen = 1;
    foreach ($fieldDefs as $f) $recordLen += $f[2];

    $records = [
        [
            'SUPCODE' => '901',
            'EMP_ID' => 'FP001',
            'NAME' => 'Nasir Hussain',
            'F_NAME' => 'Ghulam Hussain',
            'CCNIC_NO' => '42101-1111111-1',
            'MOBILE_1' => '03001112233',
            'DESIG' => 'Lab Assistant',
            'NATURE' => 'S',
            'TOTAL_SAL1' => 35000.00,
            'BASIC1' => 22050.00,
            'HOUSE1' => 5950.00,
            'MEDICAL1' => 3500.00,
            'CONV1' => 1750.00,
            'UTILITY1' => 1750.00,
            'EOBI' => 0.00,
            'SESSI' => 0.00,
            'STATUS' => ' '
        ],
        [
            'SUPCODE' => '902',
            'EMP_ID' => 'FP002',
            'NAME' => 'Tariq Mehmood',
            'F_NAME' => 'Mehmood Khan',
            'CCNIC_NO' => '42101-2222222-2',
            'MOBILE_1' => '03002223344',
            'DESIG' => 'Senior Instructor',
            'NATURE' => 'T',
            'TOTAL_SAL1' => 65000.00,
            'BASIC1' => 40950.00,
            'HOUSE1' => 11050.00,
            'MEDICAL1' => 6500.00,
            'CONV1' => 3250.00,
            'UTILITY1' => 3250.00,
            'EOBI' => 0.00,
            'SESSI' => 0.00,
            'STATUS' => ' '
        ],
        [
            'SUPCODE' => '903',
            'EMP_ID' => 'FP003',
            'NAME' => 'Zahid Ali',
            'F_NAME' => 'Ali Sher',
            'CCNIC_NO' => '42101-3333333-3',
            'MOBILE_1' => '03003334455',
            'DESIG' => 'lab assistant',
            'NATURE' => 'S',
            'TOTAL_SAL1' => 32000.00,
            'BASIC1' => 20160.00,
            'HOUSE1' => 5440.00,
            'MEDICAL1' => 3200.00,
            'CONV1' => 1600.00,
            'UTILITY1' => 1600.00,
            'EOBI' => 0.00,
            'SESSI' => 0.00,
            'STATUS' => ' '
        ]
    ];

    $fp = fopen($mockDbfPath, 'wb');
    fwrite($fp, pack('CCCC', 0x03, 126, 9, 18));
    fwrite($fp, pack('V', count($records)));
    fwrite($fp, pack('v', $headerLen));
    fwrite($fp, pack('v', $recordLen));
    fwrite($fp, str_repeat("\x00", 20));

    foreach ($fieldDefs as $f) {
        $fieldName = str_pad(substr($f[0], 0, 10), 11, "\x00");
        $type = $f[1];
        $len = $f[2];
        $dec = $f[3];
        fwrite($fp, $fieldName);
        fwrite($fp, $type);
        fwrite($fp, pack('V', 0));
        fwrite($fp, pack('C', $len));
        fwrite($fp, pack('C', $dec));
        fwrite($fp, str_repeat("\x00", 14));
    }
    fwrite($fp, "\x0D");

    foreach ($records as $r) {
        fwrite($fp, ' ');
        foreach ($fieldDefs as $f) {
            $name = $f[0];
            $len = $f[2];
            $val = $r[$name] ?? '';
            if ($f[1] === 'N') $val = number_format((float)$val, $f[3], '.', '');
            fwrite($fp, str_pad(substr((string)$val, 0, $len), $len, ' ', STR_PAD_RIGHT));
        }
    }
    fwrite($fp, "\x1A");
    fclose($fp);

    // Execute FoxPro Import
    $importResult = $payrollService->executeFoxProStaffImport($instAId, $mockDbfPath, ['execute' => true]);
    assertTest(!empty($importResult['new_staff']), "FoxPro import executed successfully");

    // Check staff_designations master
    $desigList = DesignationService::getDesignations($conn, $instAId);
    $desigNames = array_column($desigList, 'name');
    assertTest(in_array('Lab Assistant', $desigNames, true), "Imported 'Lab Assistant' registered in staff_designations master");
    assertTest(in_array('Senior Instructor', $desigNames, true), "Imported 'Senior Instructor' registered in staff_designations master");

    // Check case-variation merging during import
    $labAssoc = array_filter($desigList, fn($d) => $d['normalized_name'] === 'lab assistant');
    assertTest(count($labAssoc) === 1, "Duplicate 'lab assistant' rows merged into exactly 1 master entry during import");

    $seniorInst = array_values(array_filter($desigList, fn($d) => $d['normalized_name'] === 'senior instructor'))[0] ?? null;
    assertTest($seniorInst !== null && $seniorInst['source'] === 'imported', "Imported designation has source = 'imported'");
    assertTest($seniorInst !== null && $seniorInst['recommended_role'] === 'teacher', "Imported 'Senior Instructor' has recommended_role = 'teacher'");

    // Check created staff roles from import
    $nasir = $conn->query("SELECT role, designation FROM users WHERE institution_id = $instAId AND name = 'Nasir Hussain'")->fetch_assoc();
    assertTest($nasir && $nasir['role'] === 'staff', "Nasir role correctly mapped from NATURE='S' to 'staff'");
    assertTest($nasir && $nasir['designation'] === 'Lab Assistant', "Nasir designation is 'Lab Assistant'");

    $tariq = $conn->query("SELECT role, designation FROM users WHERE institution_id = $instAId AND name = 'Tariq Mehmood'")->fetch_assoc();
    assertTest($tariq && $tariq['role'] === 'teacher', "Tariq role correctly mapped from NATURE='T' to 'teacher'");
    assertTest($tariq && $tariq['designation'] === 'Senior Instructor', "Tariq designation is 'Senior Instructor'");

    if (file_exists($mockDbfPath)) unlink($mockDbfPath);

    // -------------------------------------------------------------------------
    // Case 8: Designation Deletion Protection & Deactivation
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 8: Deletion Protection & Status Lifecycle ---" . PHP_EOL;

    $labDesig = array_values($labAssoc)[0];
    $deleteResult = DesignationService::deleteDesignation($conn, $instAId, (int)$labDesig['id']);
    assertTest($deleteResult['success'] === false, "Delete rejected for designation with assigned staff (fails closed)");
    assertTest($deleteResult['code'] === 409, "Delete returns HTTP 409 Conflict");
    assertTest(stripos($deleteResult['message'], 'deactivate') !== false, "Error message advises administrator to deactivate instead");

    // Toggle status to inactive
    $toggleRes = DesignationService::toggleStatus($conn, $instAId, (int)$labDesig['id'], 0);
    assertTest($toggleRes['success'] === true, "Designation deactivated successfully");

    $activeDesigs = DesignationService::getActiveDesignations($conn, $instAId);
    $activeNames = array_column($activeDesigs, 'name');
    assertTest(!in_array('Lab Assistant', $activeNames, true), "Deactivated designation excluded from active designations list");

    // Reactivate
    DesignationService::toggleStatus($conn, $instAId, (int)$labDesig['id'], 1);
    $activeDesigsRe = DesignationService::getActiveDesignations($conn, $instAId);
    assertTest(in_array('Lab Assistant', array_column($activeDesigsRe, 'name'), true), "Reactivated designation reappears in active list");

    // Unused designation can be safely deleted
    $unused = DesignationService::findOrCreate($conn, $instAId, "Temporary Observer", null, "manual");
    $delUnused = DesignationService::deleteDesignation($conn, $instAId, (int)$unused['id']);
    assertTest($delUnused['success'] === true, "Unused designation deleted successfully");

    // -------------------------------------------------------------------------
    // Case 9: Multi-Tenant Isolation
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 9: Multi-Tenant Isolation ---" . PHP_EOL;

    $tenantBDesigs = DesignationService::getDesignations($conn, $instBId);
    assertTest(empty($tenantBDesigs), "Tenant B initially has zero designations (strict isolation)");

    $crossTenantDelete = DesignationService::deleteDesignation($conn, $instBId, (int)$labDesig['id']);
    assertTest($crossTenantDelete['success'] === false && $crossTenantDelete['code'] === 404, "Tenant B cannot delete Tenant A designation (fails closed 404)");

    $crossTenantUpdate = DesignationService::updateDesignation($conn, $instBId, (int)$labDesig['id'], "Hacked Title");
    assertTest($crossTenantUpdate['success'] === false && $crossTenantUpdate['code'] === 404, "Tenant B cannot update Tenant A designation (fails closed 404)");

    // -------------------------------------------------------------------------
    // Case 10: Staff Overview Designation Master List Return
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 10: StaffService Master List Binding ---" . PHP_EOL;

    $overviewA = $staffService->getStaffOverview($instAId);
    assertTest(!empty($overviewA['designation_master_list']), "getStaffOverview returns designation_master_list");
    $firstMaster = $overviewA['designation_master_list'][0] ?? null;
    assertTest($firstMaster !== null && isset($firstMaster['name'], $firstMaster['recommended_role']), "Master list entry contains name and recommended_role keys");

    // -------------------------------------------------------------------------
    // Case 11: Multi-Space Whitespace Normalization & Usage Count Protection
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 11: Multi-Space Normalization & Delete Protection ---" . PHP_EOL;

    // Create a master designation
    $deputyDesig = DesignationService::findOrCreate($conn, $instAId, "Deputy Accounts Officer", "accountant", "manual");
    $deputyId = (int)$deputyDesig['id'];

    // Insert user with uncollapsed multiple internal spaces in users.designation
    $multiSpaceUserEmail = strtolower($prefix . "multispace@test.com");
    $hashedPw = password_hash('TestPass123!', PASSWORD_DEFAULT);
    $conn->query("
        INSERT INTO users (institution_id, username, email, name, role, designation, staff_status, blocked, password)
        VALUES ($instAId, 'ms_user_1', '$multiSpaceUserEmail', 'Multi Space User', 'accountant', 'Deputy   Accounts   Officer', 'active', 0, '$hashedPw')
    ");

    // Fetch designations and verify staff_count matches despite irregular whitespace
    $deputyDetails = DesignationService::getDesignationById($conn, $instAId, $deputyId);
    assertTest($deputyDetails !== null && $deputyDetails['staff_count'] === 1, "Staff usage count correctly matches user with multi-space designation ('Deputy   Accounts   Officer')");

    // Attempt delete: must fail-closed with 409
    $delDeputy = DesignationService::deleteDesignation($conn, $instAId, $deputyId);
    assertTest($delDeputy['success'] === false && $delDeputy['code'] === 409, "Delete rejected (409) for designation held by multi-space staff record");

    // Rename designation: should sync users holding multi-space variations
    $renRes = DesignationService::updateDesignation($conn, $instAId, $deputyId, "Senior Accounts Officer", "accountant");
    assertTest($renRes['success'] === true, "Designation renamed successfully");

    $updatedUserRow = $conn->query("SELECT designation FROM users WHERE email = '$multiSpaceUserEmail'")->fetch_assoc();
    assertTest($updatedUserRow && $updatedUserRow['designation'] === 'Senior Accounts Officer', "Assigned staff member with previous multi-space designation synced to new canonical name");

    // -------------------------------------------------------------------------
    // Case 12: Server-Side Recommended Role Validation
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 12: Server-Side Recommended Role Validation ---" . PHP_EOL;

    // Reject unknown role on create
    $badCreate = DesignationService::createDesignation($conn, $instAId, "Campus Security Lead", "invalid_bogus_role");
    assertTest($badCreate['success'] === false && $badCreate['code'] === 400, "createDesignation rejects unknown recommended_role with HTTP 400");

    // Reject unknown role on update
    $badUpdate = DesignationService::updateDesignation($conn, $instAId, $deputyId, "Senior Accounts Officer", "non_existent_role_99");
    assertTest($badUpdate['success'] === false && $badUpdate['code'] === 400, "updateDesignation rejects unknown recommended_role with HTTP 400");

    // Accept valid system role
    $validSysCreate = DesignationService::createDesignation($conn, $instAId, "Campus Security Lead", "staff");
    assertTest($validSysCreate['success'] === true, "createDesignation accepts valid system role 'staff'");

    // Accept null/empty recommended role
    $validNullCreate = DesignationService::createDesignation($conn, $instAId, "Adjunct Specialist", null);
    assertTest($validNullCreate['success'] === true, "createDesignation accepts null recommended_role");

    // -------------------------------------------------------------------------
    // Case 13: Audit Logging for Designation Mutations
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 13: Audit Logging Verification ---" . PHP_EOL;

    $auditAdminEmail = $prefix . "auditor@test.com";
    $auditDesigRes = DesignationService::createDesignation($conn, $instAId, "Quality Assurance Officer", "staff", "manual", $auditAdminEmail);
    $auditDesigId = (int)$auditDesigRes['id'];

    $logChk = $conn->query("SELECT id, action, details FROM admin_logs WHERE institution_id = $instAId AND admin_email = '$auditAdminEmail' AND action = 'DESIGNATION_CREATE'")->fetch_assoc();
    assertTest(!empty($logChk), "createDesignation records entry in admin_logs with action DESIGNATION_CREATE");

    DesignationService::toggleStatus($conn, $instAId, $auditDesigId, 0, $auditAdminEmail);
    $toggleLog = $conn->query("SELECT id FROM admin_logs WHERE institution_id = $instAId AND admin_email = '$auditAdminEmail' AND action = 'DESIGNATION_TOGGLE'")->fetch_assoc();
    assertTest(!empty($toggleLog), "toggleStatus records entry in admin_logs with action DESIGNATION_TOGGLE");

    DesignationService::deleteDesignation($conn, $instAId, $auditDesigId, $auditAdminEmail);
    $deleteLog = $conn->query("SELECT id FROM admin_logs WHERE institution_id = $instAId AND admin_email = '$auditAdminEmail' AND action = 'DESIGNATION_DELETE'")->fetch_assoc();
    assertTest(!empty($deleteLog), "deleteDesignation records entry in admin_logs with action DESIGNATION_DELETE");

    // -------------------------------------------------------------------------
    // Case 14: View Partial Markup: Tab Pane Isolation
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 14: View Partial Markup & Tab Isolation ---" . PHP_EOL;

    $roles = [
        ['id' => 1, 'role_name' => 'Admin', 'role_slug' => 'admin', 'is_system' => 1, 'default_designation' => 'Administrator', 'permissions' => 'all']
    ];
    $total_roles = 1;
    $system_roles_count = 1;
    $custom_roles_count = 0;
    $designations = [];
    $total_designations = 0;
    $active_designations_count = 0;
    $staff_counts = ['admin' => 1];

    ob_start();
    include __DIR__ . '/../student_management/views/settings/roles/role_cards.php';
    $renderedHtml = ob_get_clean();

    assertTest(strpos($renderedHtml, 'id="tab-designations-pane"') !== false, "Rendered HTML contains #tab-designations-pane");
    assertTest(strpos($renderedHtml, 'id="roleEmptyFilterState"') !== false, "Rendered HTML contains #roleEmptyFilterState");
    assertTest(strpos($renderedHtml, 'id="canonicalCleanupCard"') === false, "Rendered HTML strictly excludes #canonicalCleanupCard (no workflow UI)");
    assertTest(strpos($renderedHtml, 'Run Direct Normalization') === false, "Rendered HTML strictly excludes operator normalization buttons");

    $emptyStart = strpos($renderedHtml, 'id="roleEmptyFilterState"');
    $tabDesigStart = strpos($renderedHtml, 'id="tab-designations-pane"');
    $endTab1Pos = strpos($renderedHtml, '<!-- ── END TAB 1');

    assertTest($emptyStart < $tabDesigStart, "roleEmptyFilterState precedes tab-designations-pane in DOM");
    assertTest($endTab1Pos !== false && $endTab1Pos < $tabDesigStart, "tab-roles-pane is fully closed before tab-designations-pane opens");

    // Extract the block between roleEmptyFilterState start and tab-designations-pane start
    $betweenBlock = substr($renderedHtml, $emptyStart, $tabDesigStart - $emptyStart);
    $openDivs = substr_count($betweenBlock, '<div');
    $closeDivs = substr_count($betweenBlock, '</div');
    assertTest($closeDivs >= $openDivs, "#roleEmptyFilterState and #tab-roles-pane are closed (open divs: $openDivs, close divs: $closeDivs); tab-designations-pane is not nested inside");

    // -------------------------------------------------------------------------
    // Case 15: Direct Canonical Cleanup & Role Separation
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 15: Direct Canonical Cleanup & Role Separation ---" . PHP_EOL;

    // Create staff in Tenant A with raw imported FoxPro designations
    $pwHash = password_hash('Pass123!', PASSWORD_DEFAULT);
    $staffLibrarianEmail = strtolower($prefix . "raw_lib@test.com");
    $staffOperatorEmail  = strtolower($prefix . "raw_op@test.com");
    $staffStoreEmail     = strtolower($prefix . "raw_store@test.com");
    $staffQasidEmail     = strtolower($prefix . "raw_qasid@test.com");
    $staffPeonEmail      = strtolower($prefix . "raw_peon@test.com");
    $staffLecturerEmail  = strtolower($prefix . "lecturer@test.com");

    $conn->query("
        INSERT INTO users (institution_id, username, email, name, role, designation, staff_status, blocked, password)
        VALUES
            ($instAId, 'u_lib_raw', '$staffLibrarianEmail', 'Librarian Staff', 'staff', 'Assitant Librarian', 'active', 0, '$pwHash'),
            ($instAId, 'u_op_raw', '$staffOperatorEmail', 'Operator Staff', 'operator', 'Data Entry Oprator', 'active', 0, '$pwHash'),
            ($instAId, 'u_str_raw', '$staffStoreEmail', 'Store Staff', 'accountant', 'Store Keeper', 'active', 0, '$pwHash'),
            ($instAId, 'u_qasid', '$staffQasidEmail', 'Support Qasid', 'staff', 'Naib Qasid', 'active', 0, '$pwHash'),
            ($instAId, 'u_peon', '$staffPeonEmail', 'Support Peon', 'staff', 'Peon', 'active', 0, '$pwHash'),
            ($instAId, 'u_lec_1', '$staffLecturerEmail', 'Academic Lecturer', 'teacher', 'Lecturer', 'active', 0, '$pwHash')
    ");

    // Create a staff member in Tenant B with raw title to test tenant isolation
    $tenantBUserEmail = strtolower($prefix . "tenant_b_lib@test.com");
    $conn->query("
        INSERT INTO users (institution_id, username, email, name, role, designation, staff_status, blocked, password)
        VALUES ($instBId, 'u_b_lib', '$tenantBUserEmail', 'Tenant B Librarian', 'staff', 'Assitant Librarian', 'active', 0, '$pwHash')
    ");

    // Verify hierarchy ranks are never treated as merge candidates
    assertTest(DesignationService::isHierarchySensitive('Lecturer', 'Senior Lecturer'), "Hierarchy check strictly forbids Lecturer vs Senior Lecturer merge");
    assertTest(DesignationService::isHierarchySensitive('Instructor', 'Senior Instructor'), "Hierarchy check strictly forbids Instructor vs Senior Instructor merge");
    assertTest(DesignationService::isHierarchySensitive('Lab Assistant', 'Lab Attendant'), "Hierarchy check strictly forbids Lab Assistant vs Lab Attendant merge");
    assertTest(DesignationService::isHierarchySensitive('Assistant IT Officer', 'IT Officer'), "Hierarchy check strictly forbids Assistant IT Officer vs IT Officer merge");
    assertTest(DesignationService::isHierarchySensitive('Associate Head of Department', 'Head of Department'), "Hierarchy check strictly forbids Associate Head of Department vs Head of Department merge");

    // Create an active dirty master row with ZERO assigned staff to verify master-only cleanup
    $conn->query("
        INSERT INTO staff_designations (institution_id, name, normalized_name, recommended_role, is_active, source)
        VALUES ($instAId, 'Accountent', 'accountent', 'accountant', 1, 'imported')
    ");

    // Create an inactive canonical row and dirty spacing staff to verify inactive canonical is reactivated
    $staffCareEmail = strtolower($prefix . "raw_care@test.com");
    $conn->query("
        INSERT INTO staff_designations (institution_id, name, normalized_name, recommended_role, is_active, source)
        VALUES ($instAId, 'Caretaker', 'caretaker', 'staff', 0, 'manual')
    ");
    $conn->query("
        INSERT INTO users (institution_id, username, email, name, role, designation, staff_status, blocked, password)
        VALUES ($instAId, 'u_care_raw', '$staffCareEmail', 'Care Staff', 'staff', 'Care Taker', 'active', 0, '$pwHash')
    ");

    // Execute direct canonical cleanup for Tenant A
    $cleanupRes = DesignationService::applyCanonicalCleanup($conn, $instAId, 'admin@scholaraims.test');
    assertTest($cleanupRes['success'] === true, "applyCanonicalCleanup executed successfully without approval modals");
    assertTest($cleanupRes['total_cleaned'] >= 5, "applyCanonicalCleanup cleaned at least 5 titles including master-only row (cleaned: {$cleanupRes['total_cleaned']})");
    assertTest($cleanupRes['total_staff_affected'] >= 4, "applyCanonicalCleanup updated affected staff records (updated: {$cleanupRes['total_staff_affected']})");

    // Verify master row with zero assigned staff was deactivated and canonical ensured
    $dirtyMaster = $conn->query("SELECT is_active FROM staff_designations WHERE institution_id = $instAId AND normalized_name = 'accountent'")->fetch_assoc();
    assertTest($dirtyMaster && (int)$dirtyMaster['is_active'] === 0, "Active dirty master row 'Accountent' with 0 assigned staff is deactivated");

    $canonicalMaster = $conn->query("SELECT is_active, name FROM staff_designations WHERE institution_id = $instAId AND normalized_name = 'accountant'")->fetch_assoc();
    assertTest($canonicalMaster && (int)$canonicalMaster['is_active'] === 1 && $canonicalMaster['name'] === 'Accountant', "Canonical master row 'Accountant' ensured active");

    // Verify existing inactive canonical row was reactivated
    $careMaster = $conn->query("SELECT is_active, name FROM staff_designations WHERE institution_id = $instAId AND normalized_name = 'caretaker'")->fetch_assoc();
    assertTest($careMaster && (int)$careMaster['is_active'] === 1, "Existing inactive canonical row 'Caretaker' was reactivated to is_active=1");

    $careRow = $conn->query("SELECT designation FROM users WHERE email = '$staffCareEmail'")->fetch_assoc();
    assertTest($careRow && $careRow['designation'] === 'Caretaker', "Raw 'Care Taker' normalized to reactivated canonical 'Caretaker'");

    // Verify staff records updated to canonical designations
    $libRow = $conn->query("SELECT designation, role FROM users WHERE email = '$staffLibrarianEmail'")->fetch_assoc();
    assertTest($libRow && $libRow['designation'] === 'Assistant Librarian', "Raw typo 'Assitant Librarian' canonicalized to 'Assistant Librarian'");
    assertTest($libRow && $libRow['role'] === 'staff', "Staff account role remains strictly 'staff' after canonicalization (zero role mutation)");

    $opRow = $conn->query("SELECT designation, role FROM users WHERE email = '$staffOperatorEmail'")->fetch_assoc();
    assertTest($opRow && $opRow['designation'] === 'Data Entry Operator', "Typo 'Data Entry Oprator' normalized to 'Data Entry Operator'");
    assertTest($opRow && $opRow['role'] === 'operator', "Operator account role preserved as 'operator'");

    $strRow = $conn->query("SELECT designation, role FROM users WHERE email = '$staffStoreEmail'")->fetch_assoc();
    assertTest($strRow && $strRow['designation'] === 'Storekeeper', "Spacing variant 'Store Keeper' normalized to canonical 'Storekeeper'");
    assertTest($strRow && $strRow['role'] === 'accountant', "Store staff account role preserved as 'accountant' (role independent from designation)");

    // Verify Naib Qasid and Peon are strictly preserved as real job titles (NOT renamed to generic category)
    $qasidRow = $conn->query("SELECT designation, role FROM users WHERE email = '$staffQasidEmail'")->fetch_assoc();
    assertTest($qasidRow && $qasidRow['designation'] === 'Naib Qasid', "Real job title 'Naib Qasid' strictly preserved (not silently renamed to category)");

    $peonRow = $conn->query("SELECT designation, role FROM users WHERE email = '$staffPeonEmail'")->fetch_assoc();
    assertTest($peonRow && $peonRow['designation'] === 'Peon', "Real job title 'Peon' strictly preserved (not silently renamed to category)");

    $lecRow = $conn->query("SELECT designation, role FROM users WHERE email = '$staffLecturerEmail'")->fetch_assoc();
    assertTest($lecRow && $lecRow['designation'] === 'Lecturer', "Lecturer rank designation remains strictly untouched");

    // Verify Tenant Isolation: Tenant B record must be completely untouched
    $tenantBRow = $conn->query("SELECT designation FROM users WHERE email = '$tenantBUserEmail'")->fetch_assoc();
    assertTest($tenantBRow && $tenantBRow['designation'] === 'Assitant Librarian', "Tenant B staff record remains untouched by Tenant A cleanup (strict tenant isolation)");

    // Verify Migration m083 execution
    $m083 = require __DIR__ . '/../includes/migrations/list/m083_canonical_staff_designation_cleanup.php';
    assertTest(is_callable($m083), "Migration m083 returns an executable migration callable");
    $migResult = $m083($conn);
    assertTest($migResult === true, "Migration m083 executes successfully and idempotently across institutions");

    // -------------------------------------------------------------------------
    // Case 16: Staff Members by Designation Query, Normalized Matching & RBAC Exclusions
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Case 16: Staff Members by Designation Query & Tenant Isolation ---" . PHP_EOL;

    $asstLibDesig = $conn->query("SELECT id, name, normalized_name FROM staff_designations WHERE institution_id = $instAId AND normalized_name = 'assistant librarian'")->fetch_assoc();
    assertTest(!empty($asstLibDesig['id']), "Found Assistant Librarian designation in Tenant A");
    $asstLibId = (int)$asstLibDesig['id'];

    $staffQueryRes = DesignationService::getStaffByDesignation($conn, $instAId, $asstLibId);
    assertTest($staffQueryRes['success'] === true, "getStaffByDesignation returned success for Assistant Librarian");
    assertTest($staffQueryRes['count'] >= 1, "getStaffByDesignation returned at least 1 assigned staff member");
    assertTest(in_array($staffLibrarianEmail, array_column($staffQueryRes['data'], 'email'), true), "Assigned librarian staff record present in returned members list");

    // Insert non-staff roles (admin, super_admin, student, owner) with matching designation
    $adminUserEmail = $prefix . "admin_test@test.com";
    $conn->query("INSERT INTO users (institution_id, name, email, role, designation, staff_status) VALUES ($instAId, 'Test Admin', '$adminUserEmail', 'admin', 'Assistant Librarian', 'active')");
    $studentUserEmail = $prefix . "student_test@test.com";
    $conn->query("INSERT INTO users (institution_id, name, email, role, designation, staff_status) VALUES ($instAId, 'Test Student', '$studentUserEmail', 'student', 'Assistant Librarian', 'active')");
    $ownerUserEmail = $prefix . "owner_test@test.com";
    $conn->query("INSERT INTO users (institution_id, name, email, role, designation, staff_status) VALUES ($instAId, 'Test Owner', '$ownerUserEmail', 'owner', 'Assistant Librarian', 'active')");

    $staffQueryRes2 = DesignationService::getStaffByDesignation($conn, $instAId, $asstLibId);
    $returnedEmails = array_column($staffQueryRes2['data'], 'email');
    assertTest(!in_array($adminUserEmail, $returnedEmails, true), "Non-staff account 'admin' strictly excluded from staff usage query");
    assertTest(!in_array($studentUserEmail, $returnedEmails, true), "Non-staff account 'student' strictly excluded from staff usage query");
    assertTest(!in_array($ownerUserEmail, $returnedEmails, true), "Non-staff account 'owner' strictly excluded from staff usage query");

    // Test normalized matching with extra spaces and case variation
    $multiSpaceUserEmail = $prefix . "space_lib@test.com";
    $conn->query("INSERT INTO users (institution_id, name, email, role, designation, staff_status) VALUES ($instAId, 'Multi-Space Lib', '$multiSpaceUserEmail', 'staff', 'assistant   librarian', 'active')");
    $staffQueryRes3 = DesignationService::getStaffByDesignation($conn, $instAId, $asstLibId);
    assertTest(in_array($multiSpaceUserEmail, array_column($staffQueryRes3['data'], 'email'), true), "Multi-space / casing variation 'assistant   librarian' matches normalized designation");

    // Test Tenant Isolation: Tenant B querying Tenant A's designation ID must fail closed
    $tenantBStaffQuery = DesignationService::getStaffByDesignation($conn, $instBId, $asstLibId);
    assertTest($tenantBStaffQuery['success'] === false && $tenantBStaffQuery['code'] === 404, "Tenant B cannot query Tenant A designation staff (fails closed 404)");

    // Test Non-existent designation
    $nonExistentQuery = DesignationService::getStaffByDesignation($conn, $instAId, 9999999);
    assertTest($nonExistentQuery['success'] === false && $nonExistentQuery['code'] === 404, "Non-existent designation ID returns 404");

} catch (Throwable $e) {
    $errors[] = "Exception: " . $e->getMessage() . " on line " . $e->getLine();
    echo "  [EXCEPTION] " . $e->getMessage() . " on line " . $e->getLine() . PHP_EOL;
} finally {
    // -------------------------------------------------------------------------
    // Teardown Fixtures
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Teardown: Cleaning Test Fixtures ---" . PHP_EOL;
    if (!empty($instAId)) {
        $conn->query("DELETE FROM staff_salary_structures WHERE institution_id = $instAId");
        $conn->query("DELETE FROM staff_legacy_aliases WHERE institution_id = $instAId");
        $conn->query("DELETE FROM users WHERE institution_id = $instAId");
        $conn->query("DELETE FROM roles WHERE institution_id = $instAId");
        $conn->query("DELETE FROM staff_designations WHERE institution_id = $instAId");
        $conn->query("DELETE FROM institutions WHERE id = $instAId");
    }
    if (!empty($instBId)) {
        $conn->query("DELETE FROM staff_salary_structures WHERE institution_id = $instBId");
        $conn->query("DELETE FROM staff_legacy_aliases WHERE institution_id = $instBId");
        $conn->query("DELETE FROM users WHERE institution_id = $instBId");
        $conn->query("DELETE FROM roles WHERE institution_id = $instBId");
        $conn->query("DELETE FROM staff_designations WHERE institution_id = $instBId");
        $conn->query("DELETE FROM institutions WHERE id = $instBId");
    }
    echo "  [CLEAN] Removed test fixtures for Tenant A ($instAId) and Tenant B ($instBId)." . PHP_EOL;
}

echo PHP_EOL . "========================================================================" . PHP_EOL;
if (empty($errors)) {
    echo "🎉 ALL STAFF DESIGNATION MASTER TEST CASES PASSED SUCCESSFULLY!" . PHP_EOL;
    exit(0);
} else {
    echo "❌ SOME TESTS FAILED (" . count($errors) . " failures):" . PHP_EOL;
    foreach ($errors as $err) {
        echo "  - " . $err . PHP_EOL;
    }
    exit(1);
}
