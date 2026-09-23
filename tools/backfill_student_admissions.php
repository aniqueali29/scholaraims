<?php
/**
 * Backfill Tool: Existing Students -> student_admissions
 * TARGET: `scholaraims_lifecycle_test` ONLY
 */

$targetDb = 'scholaraims_lifecycle_test';
$conn = new mysqli('localhost', 'root', '', $targetDb);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error . "\n");
}

// Strict Database Guard
$currentDb = $conn->query("SELECT DATABASE()")->fetch_row()[0];
if ($currentDb !== $targetDb) {
    die("FATAL SECURITY GUARD: Connected to '$currentDb' instead of '$targetDb'! Aborting immediately.\n");
}

echo "===============================================================================\n";
echo "    ScholarAIMS — Backfilling Existing Students into student_admissions         \n";
echo "===============================================================================\n";
echo "Active Database: $currentDb (GUARD VERIFIED [OK])\n";
echo "Timestamp:       " . date('Y-m-d H:i:s') . "\n\n";

// Count students before
$inst1Before = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id = 1")->fetch_row()[0];
$totalBefore = (int)$conn->query("SELECT COUNT(*) FROM students")->fetch_row()[0];

echo "Step 1: Baseline Student Counts Before Backfill:\n";
echo "  - Institution 1 Students: $inst1Before (Expected 615)\n";
echo "  - Total All Students:     $totalBefore (Expected 740)\n\n";

// Clear student_admissions in test db if any prior attempt
$conn->query("SET FOREIGN_KEY_CHECKS = 0");
$conn->query("TRUNCATE TABLE student_admission_status_history");
$conn->query("TRUNCATE TABLE student_admission_roll_history");
$conn->query("TRUNCATE TABLE student_admission_refunds");
$conn->query("TRUNCATE TABLE student_admissions");
$conn->query("SET FOREIGN_KEY_CHECKS = 1");

// Read all students
$sql = "SELECT s.*, t.dept_id AS tech_dept_id 
        FROM students s 
        LEFT JOIN technologies t ON s.technology_id = t.id 
        ORDER BY s.id ASC";
$res = $conn->query($sql);

$conn->begin_transaction();

$stmtAdm = $conn->prepare("INSERT INTO `student_admissions` (
    `institution_id`, `student_id`, `roll_number`, `admission_form_no`,
    `academic_session_id`, `department_id`, `technology_id`,
    `class_name`, `section`, `admission_type`, `shift`, `status`,
    `admission_date`, `legacy_source`, `legacy_import_key`, `remarks`, `created_at`
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

$stmtHist = $conn->prepare("INSERT INTO `student_admission_status_history` (
    `institution_id`, `student_id`, `admission_id`, `action_type`,
    `status_before`, `status_after`, `effective_date`, `new_roll_number`,
    `new_session_id`, `new_department_id`, `new_technology_id`, `new_shift`,
    `new_admission_type`, `legacy_source`, `remarks`, `created_at`
) VALUES (?, ?, ?, 'reactivate', 'new', ?, ?, ?, ?, ?, ?, ?, ?, 'scholaraims_pre_lifecycle', 'Initial baseline admission backfill', ?)");

$stmtRoll = $conn->prepare("INSERT INTO `student_admission_roll_history` (
    `institution_id`, `student_id`, `admission_id`, `old_roll_number`,
    `new_roll_number`, `change_type`, `effective_date`, `reason`,
    `legacy_source`, `created_at`
) VALUES (?, ?, ?, ?, ?, 'initial_allotment', ?, 'Initial admission roll allotment', 'scholaraims_pre_lifecycle', ?)");

$backfilledCount = 0;
$incompleteCount = 0;
$incompleteDetails = [];

while ($s = $res->fetch_assoc()) {
    $studentId = (int)$s['id'];
    $instId = (int)$s['institution_id'];
    $rollNo = trim($s['roll_no'] ?? '');
    $formNo = trim($s['admission_form_no'] ?? '');
    $sessionId = (int)($s['session_id'] ?? 0);
    $deptId = (int)($s['department_id'] ?? 0);
    $techId = !empty($s['technology_id']) ? (int)$s['technology_id'] : null;
    $className = trim($s['class_name'] ?? '');
    $section = trim($s['section'] ?? '');
    $admType = trim($s['admission_type'] ?? 'regular');
    $shift = trim($s['shift'] ?? 'Morning');
    $rawStatus = trim($s['status'] ?? 'active');
    $enrollDate = trim($s['enrollment_date'] ?? '');
    $createdAt = $s['created_at'];

    // Data completeness checking and safe defaults
    $isIncomplete = false;
    $issues = [];

    if ($deptId <= 0 && !empty($s['tech_dept_id'])) {
        $deptId = (int)$s['tech_dept_id'];
    }
    // Verify department exists
    $deptValid = false;
    if ($deptId > 0) {
        $checkDept = $conn->query("SELECT id FROM departments WHERE id = $deptId");
        if ($checkDept && $checkDept->num_rows > 0) {
            $deptValid = true;
        }
    }
    if (!$deptValid) {
        $deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = $instId ORDER BY id ASC LIMIT 1");
        if ($deptRes && $row = $deptRes->fetch_row()) {
            $deptId = (int)$row[0];
        } else {
            $deptResGlobal = $conn->query("SELECT id FROM departments ORDER BY id ASC LIMIT 1");
            $deptId = (int)($deptResGlobal->fetch_row()[0] ?? 1);
        }
        $issues[] = "Invalid/missing department_id -> resolved to $deptId";
        $isIncomplete = true;
    }

    // Verify session exists
    $sessValid = false;
    if ($sessionId > 0) {
        $checkSess = $conn->query("SELECT id FROM academic_sessions WHERE id = $sessionId");
        if ($checkSess && $checkSess->num_rows > 0) {
            $sessValid = true;
        }
    }
    if (!$sessValid) {
        $sessRes = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = $instId ORDER BY is_active DESC, id DESC LIMIT 1");
        if ($sessRes && $row = $sessRes->fetch_row()) {
            $validSessionId = (int)$row[0];
        } else {
            $sessResGlobal = $conn->query("SELECT id FROM academic_sessions ORDER BY id ASC LIMIT 1");
            $validSessionId = (int)($sessResGlobal->fetch_row()[0] ?? 1);
        }
        $issues[] = "Invalid/missing session_id ($sessionId -> resolved to $validSessionId)";
        $sessionId = $validSessionId;
        $isIncomplete = true;
    }

    // Verify technology if present
    if (!empty($techId)) {
        $checkTech = $conn->query("SELECT id FROM technologies WHERE id = $techId");
        if (!$checkTech || $checkTech->num_rows === 0) {
            $issues[] = "Invalid technology_id ($techId -> resolved to NULL)";
            $techId = null;
            $isIncomplete = true;
        }
    }

    if (empty($className)) {
        $className = 'First Year';
        $issues[] = "Missing class_name (fallback to 'First Year')";
        $isIncomplete = true;
    }

    if (empty($enrollDate) || $enrollDate === '0000-00-00') {
        $enrollDate = !empty($createdAt) ? substr($createdAt, 0, 10) : date('Y-m-d');
        $issues[] = "Missing enrollment_date (fallback to created_at: $enrollDate)";
        $isIncomplete = true;
    }

    if ($isIncomplete) {
        $incompleteCount++;
        if (count($incompleteDetails) < 15) {
            $incompleteDetails[] = [
                'student_id' => $studentId,
                'roll_no' => $rollNo,
                'name' => $s['name'],
                'issues' => $issues
            ];
        }
    }

    // Map status
    $admStatus = 'active';
    if ($rawStatus === 'graduated') $admStatus = 'completed';
    elseif (in_array($rawStatus, ['inactive', 'suspended'])) $admStatus = 'inactive';
    elseif ($rawStatus === 'pending_payment') $admStatus = 'active';

    $legacySource = 'scholaraims_pre_lifecycle';
    $importKey = "scholaraims:student:{$studentId}";
    $remarks = 'Backfilled from existing ScholarAIMS student profile';

    // Insert student_admissions (17 parameters: iissiiissssssssss)
    $stmtAdm->bind_param(
        'iissiiissssssssss',
        $instId, $studentId, $rollNo, $formNo,
        $sessionId, $deptId, $techId,
        $className, $section, $admType, $shift, $admStatus,
        $enrollDate, $legacySource, $importKey, $remarks, $createdAt
    );
    if (!$stmtAdm->execute()) {
        $conn->rollback();
        die("FATAL error inserting student_admissions for student ID $studentId: " . $stmtAdm->error . "\n");
    }
    $admissionId = $stmtAdm->insert_id;

    // Insert status history (12 parameters: iiissssiisss)
    $stmtHist->bind_param(
        'iiissssiisss',
        $instId, $studentId, $admissionId,
        $admStatus, $enrollDate, $rollNo,
        $sessionId, $deptId, $techId, $shift,
        $admType, $createdAt
    );
    if (!$stmtHist->execute()) {
        $conn->rollback();
        die("FATAL error inserting status history for student ID $studentId: " . $stmtHist->error . "\n");
    }

    // Insert roll history (7 parameters: iiissss)
    $oldRollEmpty = '';
    $stmtRoll->bind_param(
        'iiissss',
        $instId, $studentId, $admissionId,
        $oldRollEmpty, $rollNo, $enrollDate,
        $createdAt
    );
    if (!$stmtRoll->execute()) {
        $conn->rollback();
        die("FATAL error inserting roll history for student ID $studentId: " . $stmtRoll->error . "\n");
    }

    $backfilledCount++;
}

$conn->commit();
echo "Step 2: Backfill Execution Complete:\n";
echo "  - Total student_admissions inserted:            $backfilledCount\n";
echo "  - Incomplete student profiles needing fallback: $incompleteCount\n\n";

if ($incompleteCount > 0) {
    echo "Sample Incomplete Records Reported (Safe Fallbacks Applied):\n";
    foreach ($incompleteDetails as $inc) {
        echo "  - ID {$inc['student_id']} (Roll: {$inc['roll_no']}, Name: {$inc['name']}): " . implode(', ', $inc['issues']) . "\n";
    }
    echo "\n";
}

// Verification Phase
$inst1After = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id = 1")->fetch_row()[0];
$totalAfter = (int)$conn->query("SELECT COUNT(*) FROM students")->fetch_row()[0];
$admInst1 = (int)$conn->query("SELECT COUNT(*) FROM student_admissions WHERE institution_id = 1")->fetch_row()[0];
$admTotal = (int)$conn->query("SELECT COUNT(*) FROM student_admissions")->fetch_row()[0];

echo "Step 3: Verification Parity Drill:\n";
echo "  - Inst 1 Students Before: $inst1Before | After: $inst1After\n";
echo "  - Total Students Before:  $totalBefore | After: $totalAfter\n";
echo "  - Inst 1 student_admissions: $admInst1\n";
echo "  - Total student_admissions:  $admTotal\n\n";

if ($inst1Before === $inst1After && $totalBefore === $totalAfter && $admTotal === $totalAfter) {
    echo ">>> PARITY VERIFIED 100%! Zero student profile count changes. 1-to-1 admission backfill successful! <<<\n";
} else {
    die("FATAL: Student count changed or admission mismatch detected!\n");
}

$conn->close();
