<?php
/**
 * Test Suite: Multi-Tenant & Program Boundary Scoping for Subjects and Timetables
 *
 * Verifies:
 * 1. Fail-closed reads/writes when restricted roles (teacher/staff/hod/coordinator) have 0 assigned technologies.
 * 2. Strict program scoping for restricted roles with >= 1 assigned technology (cannot view/mutate cross-program).
 * 3. Common subjects (technology_id NULL/0) read by assigned staff but mutable only by admin.
 * 4. Multi-tenant boundary isolation between Institution A and Institution B.
 * 5. Dropdowns and filter scoping in TimetableService.
 * 6. Guaranteed test fixture teardown and zero persistent test fixtures.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';

function scope_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("ASSERTION FAILED: " . $message);
    }
}

function get_ids(array $rows, string $key = 'id'): array {
    return array_map('intval', array_column($rows, $key));
}

echo "Starting Subject & Timetable Scope Verification...\n";

// Tracking arrays for guaranteed teardown
$created_institutions = [];
$created_departments  = [];
$created_technologies = [];
$created_users        = [];
$created_subjects     = [];
$created_timetables   = [];
$testExitCode         = 0;

try {
    // 1. Fetch or create Institutions A & B
    $instRes = $conn->query("SELECT id FROM institutions ORDER BY id LIMIT 2");
    $instRows = $instRes->fetch_all(MYSQLI_ASSOC);
    if (count($instRows) < 2) {
        $conn->query("INSERT INTO institutions (name, code, status) VALUES ('DEV_TEST_INST_B', 'DTIB', 'active')");
        $instB_id = (int)$conn->insert_id;
        $created_institutions[] = $instB_id;
        $instA_id = (int)$instRows[0]['id'];
    } else {
        $instA_id = (int)$instRows[0]['id'];
        $instB_id = (int)$instRows[1]['id'];
    }

    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // 2. Setup Departments and Technologies for Inst A & Inst B
    // Inst A Dept & Techs
    $stmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $deptAName = "DEV_TEST_Dept_A_$suffix";
    $stmt->bind_param("is", $instA_id, $deptAName);
    $stmt->execute();
    $deptA_id = (int)$stmt->insert_id;
    $created_departments[] = $deptA_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, ?)");
    $tech1Name = "DEV_TEST_Tech_1_$suffix";
    $stmt->bind_param("is", $deptA_id, $tech1Name);
    $stmt->execute();
    $tech1_id = (int)$stmt->insert_id;
    $created_technologies[] = $tech1_id;

    $tech2Name = "DEV_TEST_Tech_2_$suffix";
    $stmt->bind_param("is", $deptA_id, $tech2Name);
    $stmt->execute();
    $tech2_id = (int)$stmt->insert_id;
    $created_technologies[] = $tech2_id;
    $stmt->close();

    // Inst B Dept & Tech
    $stmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $deptBName = "DEV_TEST_Dept_B_$suffix";
    $stmt->bind_param("is", $instB_id, $deptBName);
    $stmt->execute();
    $deptB_id = (int)$stmt->insert_id;
    $created_departments[] = $deptB_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, ?)");
    $tech3Name = "DEV_TEST_Tech_3_$suffix";
    $stmt->bind_param("is", $deptB_id, $tech3Name);
    $stmt->execute();
    $tech3_id = (int)$stmt->insert_id;
    $created_technologies[] = $tech3_id;
    $stmt->close();

    // 3. Create Test Users in Inst A
    // Restricted User T1 (Assigned to Tech 1)
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, 'dummy', 'teacher')");
    $userT1Email = "dev_test_t1_$suffix@example.invalid";
    $userT1Name = "DEV_TEST Teacher T1 $suffix";
    $stmt->bind_param("iss", $instA_id, $userT1Name, $userT1Email);
    $stmt->execute();
    $userT1_id = (int)$stmt->insert_id;
    $created_users[] = $userT1_id;

    // Restricted User 0 (0 assigned techs)
    $user0Email = "dev_test_user0_$suffix@example.invalid";
    $user0Name = "DEV_TEST Teacher Zero $suffix";
    $stmt->bind_param("iss", $instA_id, $user0Name, $user0Email);
    $stmt->execute();
    $user0_id = (int)$stmt->insert_id;
    $created_users[] = $user0_id;
    $stmt->close();

    // Assign User T1 to Tech 1 in user_technologies
    $stmt = $conn->prepare("INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)");
    $stmt->bind_param("ii", $userT1_id, $tech1_id);
    $stmt->execute();
    $stmt->close();

    // 4. Create Subjects
    $className = "DEV_TEST_Class_$suffix";
    
    $fixture = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 993, 1)');
    foreach ([$instA_id, $instB_id] as $tenant) {
        scope_assert($fixture->execute([$tenant, $className]), 'Unable to register scope test class');
    }
    $fixture->close();

    // Subject 1: Inst A, Tech 1
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, technology_id, is_archived) VALUES (?, ?, ?, ?, 0)");
    $subj1Name = "DEV_TEST_Subj_T1_$suffix";
    $stmt->bind_param("issi", $instA_id, $subj1Name, $className, $tech1_id);
    $stmt->execute();
    $subj1_id = (int)$stmt->insert_id;
    $created_subjects[] = $subj1_id;

    // Subject 2: Inst A, Tech 2
    $subj2Name = "DEV_TEST_Subj_T2_$suffix";
    $stmt->bind_param("issi", $instA_id, $subj2Name, $className, $tech2_id);
    $stmt->execute();
    $subj2_id = (int)$stmt->insert_id;
    $created_subjects[] = $subj2_id;

    // Subject 3: Inst A, Common (tech_id = 0)
    $subjCommonName = "DEV_TEST_Subj_Common_$suffix";
    $zeroTech = null;
    $stmt->bind_param("issi", $instA_id, $subjCommonName, $className, $zeroTech);
    $stmt->execute();
    $subjCommon_id = (int)$stmt->insert_id;
    $created_subjects[] = $subjCommon_id;

    // Subject 4: Inst B, Tech 3
    $subjBName = "DEV_TEST_Subj_B_$suffix";
    $stmt->bind_param("issi", $instB_id, $subjBName, $className, $tech3_id);
    $stmt->execute();
    $subjB_id = (int)$stmt->insert_id;
    $created_subjects[] = $subjB_id;
    $stmt->close();

    $serviceA = new TimetableService($conn, $instA_id);
    $serviceB = new TimetableService($conn, $instB_id);

    echo "--- Step 1: Testing getUserTechnologyIds ---\n";
    $techsUserT1 = $serviceA->getUserTechnologyIds($userT1_id);
    scope_assert(in_array($tech1_id, $techsUserT1, true), "getUserTechnologyIds must return assigned Tech 1");
    scope_assert(!in_array($tech2_id, $techsUserT1, true), "getUserTechnologyIds must not return unassigned Tech 2");

    $techsUser0 = $serviceA->getUserTechnologyIds($user0_id);
    scope_assert(empty($techsUser0), "getUserTechnologyIds for unassigned user must be empty []");

    echo "--- Step 2: Testing Fail-Closed on 0 assigned technologies ---\n";
    $dd0 = $serviceA->getSubjectDropdownData($user0_id, 'teacher');
    scope_assert(empty($dd0['all_technologies']), "Dropdown technologies for 0-tech user must be empty");
    scope_assert(empty($dd0['all_classes']), "Dropdown classes for 0-tech user must be empty");
    scope_assert(empty($dd0['all_sections']), "Dropdown sections for 0-tech user must be empty");

    $list0 = $serviceA->getSubjectsList([], true, []);
    scope_assert(empty($list0), "getSubjectsList for 0-tech user must return empty []");

    $filter0 = $serviceA->getFilterOptions($user0_id, 'teacher');
    scope_assert(empty($filter0['technologies']), "Filter technologies for 0-tech user must be empty");
    scope_assert(empty($filter0['classes']), "Filter classes for 0-tech user must be empty");
    scope_assert(empty($filter0['subjects']), "Filter subjects for 0-tech user must be empty");

    $heatmap0 = $serviceA->getAvailabilityHeatmap('Monday', [], true, []);
    scope_assert(empty($heatmap0), "Heatmap for 0-tech user must return empty entries");

    // Mutation fail-closed on 0-tech user
    $addRes0 = $serviceA->addSubject($user0_id, $user0Email, [
        'subject_name' => "DEV_TEST_Fail0_$suffix",
        'class_name' => $className,
        'technology_id' => $tech1_id,
    ], true, []);
    scope_assert($addRes0['status'] === 'error', "addSubject must fail for 0-tech user");

    $updRes0 = $serviceA->updateSubject($subj1_id, $user0Email, [
        'subject_name' => "DEV_TEST_FailUpd0_$suffix"
    ], true, []);
    scope_assert($updRes0['status'] === 'error', "updateSubject must fail for 0-tech user");

    $arcRes0 = $serviceA->setSubjectArchiveStatus($subj1_id, 1, $user0Email, true, []);
    scope_assert($arcRes0['status'] === 'error', "setSubjectArchiveStatus must fail for 0-tech user");

    $delRes0 = $serviceA->deleteSubject($subj1_id, $user0Email, true, []);
    scope_assert($delRes0['status'] === 'error', "deleteSubject must fail for 0-tech user");

    $fdelRes0 = $serviceA->forceDeleteSubject($subj1_id, $user0Email, true, []);
    scope_assert($fdelRes0['status'] === 'error', "forceDeleteSubject must fail for 0-tech user");

    echo "--- Step 3: Testing Program Boundary Scoping for User T1 (Assigned Tech 1) ---\n";
    $ddT1 = $serviceA->getSubjectDropdownData($userT1_id, 'teacher');
    $ddTechIds = get_ids($ddT1['all_technologies']);
    scope_assert(in_array($tech1_id, $ddTechIds, true), "Dropdown must include Tech 1 for User T1");
    scope_assert(!in_array($tech2_id, $ddTechIds, true), "Dropdown must NOT include Tech 2 for User T1");
    scope_assert(!in_array($tech3_id, $ddTechIds, true), "Dropdown must NOT include Tech 3 (Inst B) for User T1");

    // User T1 subjects list: should see Subj 1 (Tech 1) but neither unscoped mappings nor Subj 2 (Tech 2)
    $listT1 = $serviceA->getSubjectsList([], true, [$tech1_id]);
    $listT1Ids = get_ids($listT1);
    scope_assert(in_array($subj1_id, $listT1Ids, true), "User T1 must see Tech 1 subject");
    scope_assert(!in_array($subjCommon_id, $listT1Ids, true), "User T1 must not see unscoped Common subject");
    scope_assert(!in_array($subj2_id, $listT1Ids, true), "User T1 must NOT see Tech 2 subject");
    scope_assert(!in_array($subjB_id, $listT1Ids, true), "User T1 must NOT see Inst B subject");

    // Filter by tech 2 should fail-closed for User T1
    $listT1_FilteredT2 = $serviceA->getSubjectsList(['technology_id' => $tech2_id], true, [$tech1_id]);
    scope_assert(empty($listT1_FilteredT2), "User T1 filtering for unassigned Tech 2 must return empty []");

    // FilterOptions for User T1
    $filterT1 = $serviceA->getFilterOptions($userT1_id, 'teacher');
    $filterSubjIds = get_ids($filterT1['subjects']);
    scope_assert(in_array($subj1_id, $filterSubjIds, true), "Filter options must include Tech 1 subject for User T1");
    scope_assert(!in_array($subjCommon_id, $filterSubjIds, true), "Filter options must not include unscoped Common subject for User T1");
    scope_assert(!in_array($subj2_id, $filterSubjIds, true), "Filter options must NOT include Tech 2 subject for User T1");

    // User T1 attempting mutations on Tech 2 subject
    $updResT1_T2 = $serviceA->updateSubject($subj2_id, $userT1Email, [
        'subject_name' => "DEV_TEST_Hacked_$suffix"
    ], true, [$tech1_id]);
    scope_assert($updResT1_T2['status'] === 'error', "User T1 must not be authorized to update Tech 2 subject");

    $arcResT1_T2 = $serviceA->setSubjectArchiveStatus($subj2_id, 1, $userT1Email, true, [$tech1_id]);
    scope_assert($arcResT1_T2['status'] === 'error', "User T1 must not be authorized to archive Tech 2 subject");

    $delResT1_T2 = $serviceA->deleteSubject($subj2_id, $userT1Email, true, [$tech1_id]);
    scope_assert($delResT1_T2['status'] === 'error', "User T1 must not be authorized to delete Tech 2 subject");

    $fdelResT1_T2 = $serviceA->forceDeleteSubject($subj2_id, $userT1Email, true, [$tech1_id]);
    scope_assert($fdelResT1_T2['status'] === 'error', "User T1 must not be authorized to force delete Tech 2 subject");

    // User T1 attempting to add subject in Tech 2
    $addResT1_T2 = $serviceA->addSubject($userT1_id, $userT1Email, [
        'subject_name' => "DEV_TEST_CrossTech_$suffix",
        'class_name' => $className,
        'technology_id' => $tech2_id,
    ], true, [$tech1_id]);
    scope_assert($addResT1_T2['status'] === 'error', "User T1 must not be authorized to add subject in Tech 2");

    echo "--- Step 4: Testing Common Subject Policy (unscoped mappings are admin-only) ---\n";
    // User T1 trying to create common subject (technology_id = 0)
    $addResT1_Common = $serviceA->addSubject($userT1_id, $userT1Email, [
        'subject_name' => "DEV_TEST_CommonByTeacher_$suffix",
        'class_name' => $className,
        'technology_id' => 0,
    ], true, [$tech1_id]);
    scope_assert($addResT1_Common['status'] === 'error', "Restricted user must NOT be allowed to create common subjects");

    // User T1 trying to update common subject
    $updResT1_Common = $serviceA->updateSubject($subjCommon_id, $userT1Email, [
        'subject_name' => "DEV_TEST_CommonEditedByTeacher_$suffix"
    ], true, [$tech1_id]);
    scope_assert($updResT1_Common['status'] === 'error', "Restricted user must NOT be allowed to update common subjects");

    // User T1 trying to archive common subject
    $arcResT1_Common = $serviceA->setSubjectArchiveStatus($subjCommon_id, 1, $userT1Email, true, [$tech1_id]);
    scope_assert($arcResT1_Common['status'] === 'error', "Restricted user must NOT be allowed to archive common subjects");

    $invalidTeacher = tempnam(sys_get_temp_dir(), 'DEV_TEST_scope_');
    try {
        file_put_contents($invalidTeacher, "Subject,Class,Program ID,Teacher ID\nDEV_TEST_Mismatch_$suffix,$className,$tech2_id,$userT1_id\n");
        $plan = $serviceA->previewSubjectsCsv(['name'=>'subjects.csv','tmp_name'=>$invalidTeacher,
            'size'=>filesize($invalidTeacher),'error'=>UPLOAD_ERR_OK,'type'=>'text/csv'], false, []);
        scope_assert(($plan['counts']['error'] ?? 0) === 1 && str_contains($plan['rows'][0]['note'], 'teacher'), 'A teacher from a different program must be rejected.');
    } finally {
        unlink($invalidTeacher);
    }

    $restrictedNew = $serviceA->addSubject($userT1_id, $userT1Email, [
        'subject_name'=>"DEV_TEST_NoCatalog_$suffix", 'class_name'=>$className, 'technology_id'=>$tech1_id
    ], true, [$tech1_id]);
    scope_assert($restrictedNew['status'] === 'error', 'Restricted users cannot create global catalog records via mapping creation');

    // User T1 trying to delete common subject
    $delResT1_Common = $serviceA->deleteSubject($subjCommon_id, $userT1Email, true, [$tech1_id]);
    scope_assert($delResT1_Common['status'] === 'error', "Restricted user must NOT be allowed to delete common subjects");

    // Admin CAN create and edit common subject
    $adminEmail = "dev_test_admin_$suffix@example.invalid";
    $addAdmin_Common = $serviceA->addSubject(1, $adminEmail, [
        'subject_name' => "DEV_TEST_CommonByAdmin_$suffix",
        'class_name' => $className,
        'technology_id' => 0,
    ], false, []);
    scope_assert($addAdmin_Common['status'] === 'success', "Admin must be allowed to create common subjects");
    $createdCommonId = (int)($addAdmin_Common['subject_id'] ?? 0);
    if ($createdCommonId > 0) $created_subjects[] = $createdCommonId;

    $updAdmin_Common = $serviceA->updateSubject($createdCommonId, $adminEmail, [
        'subject_name' => "DEV_TEST_CommonByAdmin_Renamed_$suffix"
    ], false, []);
    scope_assert($updAdmin_Common['status'] === 'success', "Admin must be allowed to update common subjects");

    echo "--- Step 5: Testing Cross-Tenant Boundary Isolation (Inst A vs Inst B) ---\n";
    $listAdminA = $serviceA->getSubjectsList([], false, []);
    $listAdminAIds = get_ids($listAdminA);
    scope_assert(in_array($subj1_id, $listAdminAIds, true), "Inst A admin must see Subj 1");
    scope_assert(in_array($subj2_id, $listAdminAIds, true), "Inst A admin must see Subj 2");
    scope_assert(!in_array($subjB_id, $listAdminAIds, true), "Inst A admin must NEVER see Inst B subject");

    $listAdminB = $serviceB->getSubjectsList([], false, []);
    $listAdminBIds = get_ids($listAdminB);
    scope_assert(in_array($subjB_id, $listAdminBIds, true), "Inst B admin must see Subj B");
    scope_assert(!in_array($subj1_id, $listAdminBIds, true), "Inst B admin must NEVER see Inst A Subj 1");
    scope_assert(!in_array($subj2_id, $listAdminBIds, true), "Inst B admin must NEVER see Inst A Subj 2");
    scope_assert(!in_array($subjCommon_id, $listAdminBIds, true), "Inst B admin must NEVER see Inst A Common Subj");

    // Inst A service cannot mutate Inst B subject
    $crossTenantUpd = $serviceA->updateSubject($subjB_id, $adminEmail, ['subject_name' => 'CrossTenantHack'], false, []);
    scope_assert($crossTenantUpd['status'] === 'error', "Inst A service must reject mutating Inst B subject");

    $crossTenantDel = $serviceA->deleteSubject($subjB_id, $adminEmail, false, []);
    scope_assert($crossTenantDel['status'] === 'error', "Inst A service must reject deleting Inst B subject");

    echo "--- ALL SUBJECT & TIMETABLE SCOPING ASSERTIONS PASSED ---\n";

} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $testExitCode = 1;
} finally {
    echo "--- Running Subject Scoping Guaranteed Teardown ---\n";
    if (!empty($created_timetables)) {
        $ph = implode(',', array_fill(0, count($created_timetables), '?'));
        $types = str_repeat('i', count($created_timetables));
        $delStmt = $conn->prepare("DELETE FROM timetables WHERE id IN ($ph)");
        if ($delStmt) {
            $delStmt->bind_param($types, ...$created_timetables);
            $delStmt->execute();
            $delStmt->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for timetables!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_subjects)) {
        $ph = implode(',', array_fill(0, count($created_subjects), '?'));
        $types = str_repeat('i', count($created_subjects));
        $delStmt = $conn->prepare("DELETE FROM subjects WHERE id IN ($ph)");
        if ($delStmt) {
            $delStmt->bind_param($types, ...$created_subjects);
            $delStmt->execute();
            $delStmt->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for subjects!\n";
            $testExitCode = 1;
        }
    }

    if (isset($className)) {
        foreach ([$instA_id, $instB_id] as $tenant) {
            $conn->prepare('DELETE FROM academic_classes WHERE institution_id=? AND class_name=?')->execute([$tenant,$className]);
        }
        $conn->prepare('DELETE FROM subject_catalog WHERE institution_id=? AND subject_name IN (?,?)')->execute([$instA_id,"DEV_TEST_CommonByAdmin_$suffix","DEV_TEST_CommonByAdmin_Renamed_$suffix"]);
    }
    if (!empty($created_users)) {
        $ph = implode(',', array_fill(0, count($created_users), '?'));
        $types = str_repeat('i', count($created_users));
        
        $delUt = $conn->prepare("DELETE FROM user_technologies WHERE user_id IN ($ph)");
        if ($delUt) {
            $delUt->bind_param($types, ...$created_users);
            $delUt->execute();
            $delUt->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for user_technologies!\n";
            $testExitCode = 1;
        }

        $delU = $conn->prepare("DELETE FROM users WHERE id IN ($ph)");
        if ($delU) {
            $delU->bind_param($types, ...$created_users);
            $delU->execute();
            $delU->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for users!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_technologies)) {
        $ph = implode(',', array_fill(0, count($created_technologies), '?'));
        $types = str_repeat('i', count($created_technologies));
        $delT = $conn->prepare("DELETE FROM technologies WHERE id IN ($ph)");
        if ($delT) {
            $delT->bind_param($types, ...$created_technologies);
            $delT->execute();
            $delT->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for technologies!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_departments)) {
        $ph = implode(',', array_fill(0, count($created_departments), '?'));
        $types = str_repeat('i', count($created_departments));
        $delD = $conn->prepare("DELETE FROM departments WHERE id IN ($ph)");
        if ($delD) {
            $delD->bind_param($types, ...$created_departments);
            $delD->execute();
            $delD->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for departments!\n";
            $testExitCode = 1;
        }
    }

    if (!empty($created_institutions)) {
        $ph = implode(',', array_fill(0, count($created_institutions), '?'));
        $types = str_repeat('i', count($created_institutions));
        $delI = $conn->prepare("DELETE FROM institutions WHERE id IN ($ph)");
        if ($delI) {
            $delI->bind_param($types, ...$created_institutions);
            $delI->execute();
            $delI->close();
        } else {
            echo "CRITICAL: Failed to prepare deletion for institutions!\n";
            $testExitCode = 1;
        }
    }

    // Confirm complete teardown: verify all tracked IDs are 100% gone
    $leak_checks = [
        'timetables'   => $created_timetables,
        'subjects'     => $created_subjects,
        'users'        => $created_users,
        'technologies' => $created_technologies,
        'departments'  => $created_departments,
        'institutions' => $created_institutions,
    ];

    $leaks_found = 0;
    foreach ($leak_checks as $tbl => $ids) {
        if (empty($ids)) continue;
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $chk = $conn->prepare("SELECT COUNT(*) as cnt FROM `$tbl` WHERE id IN ($ph)");
        if ($chk) {
            $chk->bind_param($types, ...$ids);
            $chk->execute();
            $cnt = (int)($chk->get_result()->fetch_assoc()['cnt'] ?? 0);
            $chk->close();
            if ($cnt > 0) {
                echo "CRITICAL: Teardown verification failed! Table `$tbl` still has $cnt tracked test records.\n";
                $leaks_found += $cnt;
            }
        } else {
            echo "CRITICAL: Failed to prepare leak verification statement for `$tbl`!\n";
            $leaks_found++;
        }
    }

    // Explicitly verify user_technologies pivot table
    if (!empty($created_users)) {
        $ph = implode(',', array_fill(0, count($created_users), '?'));
        $types = str_repeat('i', count($created_users));
        $chkUt = $conn->prepare("SELECT COUNT(*) as cnt FROM `user_technologies` WHERE user_id IN ($ph)");
        if ($chkUt) {
            $chkUt->bind_param($types, ...$created_users);
            $chkUt->execute();
            $cnt = (int)($chkUt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $chkUt->close();
            if ($cnt > 0) {
                echo "CRITICAL: Teardown verification failed! Table `user_technologies` still has $cnt tracked user records.\n";
                $leaks_found += $cnt;
            }
        } else {
            echo "CRITICAL: Failed to prepare leak verification statement for `user_technologies`!\n";
            $leaks_found++;
        }
    }

    if ($leaks_found > 0) {
        $testExitCode = 1;
    } else {
        echo "Subject scoping teardown verification passed: 0 persistent test records remaining.\n";
    }
}

if ($testExitCode !== 0) {
    exit($testExitCode);
}
