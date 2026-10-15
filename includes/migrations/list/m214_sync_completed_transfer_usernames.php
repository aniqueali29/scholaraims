<?php
/**
 * Reconcile student usernames left behind by completed roll-changing transfers.
 *
 * The repair is deliberately narrow: it only touches a student's current roll when
 * that roll is the destination of the student's latest completed transfer and the
 * linked student account still matches students.username.
 */
return function(mysqli $conn): bool {
    require_once __DIR__ . '/../../StudentCredentialService.php';

    $rows = $conn->query("
        SELECT r.id AS request_id, r.institution_id, r.student_id,
               r.new_roll_number, s.name, s.username, s.session_id,
               s.technology_id, s.class_name, s.section,
               a.academic_session_id,
               u.id AS account_user_id, u.username AS account_username
        FROM student_transfer_requests r
        JOIN students s
          ON s.id = r.student_id AND s.institution_id = r.institution_id
        JOIN student_admissions a
          ON a.id = r.admission_id AND a.institution_id = r.institution_id
        JOIN users u
          ON u.institution_id = s.institution_id
         AND u.role = 'student'
         AND u.username = s.username
        WHERE r.status = 'completed'
          AND r.transfer_type IN ('shift', 'technology')
          AND NULLIF(TRIM(r.new_roll_number), '') IS NOT NULL
          AND r.new_roll_number <> COALESCE(r.old_roll_number, '')
          AND s.roll_no = r.new_roll_number
          AND r.id = (
              SELECT MAX(r2.id)
              FROM student_transfer_requests r2
              WHERE r2.institution_id = r.institution_id
                AND r2.student_id = r.student_id
                AND r2.status = 'completed'
                AND r2.transfer_type IN ('shift', 'technology')
                AND NULLIF(TRIM(r2.new_roll_number), '') IS NOT NULL
                AND r2.new_roll_number <> COALESCE(r2.old_roll_number, '')
          )
    ");
    if (!$rows) {
        return false;
    }

    $conn->begin_transaction();
    try {
        while ($row = $rows->fetch_assoc()) {
            $institutionId = (int)$row['institution_id'];
            $studentId = (int)$row['student_id'];
            $userId = (int)$row['account_user_id'];
            $credentialService = new StudentCredentialService($conn, $institutionId);
            $newUsername = $credentialService->generateUsername(
                (string)$row['new_roll_number'],
                (string)$row['name'],
                null,
                [
                    'exclude_user_id' => $userId,
                    'session_id' => (int)($row['academic_session_id'] ?: $row['session_id']),
                    'academic_session_id' => (int)($row['academic_session_id'] ?: $row['session_id']),
                    'technology_id' => (int)$row['technology_id'],
                    'class_name' => (string)$row['class_name'],
                    'section' => (string)$row['section'],
                ]
            );

            if ($newUsername === (string)$row['account_username']) {
                continue;
            }

            $updateUser = $conn->prepare("
                UPDATE users SET username = ?
                WHERE id = ? AND institution_id = ? AND role = 'student'
            ");
            if (!$updateUser) {
                throw new RuntimeException('Unable to prepare transferred account reconciliation.');
            }
            $updateUser->bind_param('sii', $newUsername, $userId, $institutionId);
            if (!$updateUser->execute() || $updateUser->affected_rows !== 1) {
                $error = $updateUser->error;
                $updateUser->close();
                throw new RuntimeException('Unable to reconcile transferred account username: ' . $error);
            }
            $updateUser->close();

            $updateStudent = $conn->prepare("
                UPDATE students SET username = ?
                WHERE id = ? AND institution_id = ?
            ");
            if (!$updateStudent) {
                throw new RuntimeException('Unable to prepare transferred student reconciliation.');
            }
            $updateStudent->bind_param('sii', $newUsername, $studentId, $institutionId);
            if (!$updateStudent->execute() || $updateStudent->affected_rows !== 1) {
                $error = $updateStudent->error;
                $updateStudent->close();
                throw new RuntimeException('Unable to reconcile transferred student username: ' . $error);
            }
            $updateStudent->close();
        }

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('[MIGRATION_M214_ERROR] ' . $e->getMessage());
        return false;
    }
};
