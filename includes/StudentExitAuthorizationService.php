<?php

require_once __DIR__ . '/security.php';

final class StudentExitAuthorizationService {
    private mysqli $conn;
    private int $institutionId;
    private int $sessionId;

    public function __construct(mysqli $conn, int $institutionId, int $sessionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->sessionId = $sessionId;
    }

    public function searchStudents(string $query): array {
        $query = trim($query);
        if (mb_strlen($query) < 2) return [];
        $like = '%' . $query . '%';
        $sql = "SELECT s.id, s.name,
                       COALESCE(sa.roll_number, s.roll_no) AS roll_no,
                       COALESCE(sa.class_name, s.class_name) AS class_name,
                       COALESCE(sa.section, s.section) AS section
                FROM students s
                LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id FROM student_admissions sa2
                    WHERE sa2.student_id = s.id AND sa2.institution_id = s.institution_id AND sa2.status = 'active'
                    ORDER BY sa2.id DESC LIMIT 1
                )
                WHERE s.institution_id = ? AND s.status = 'active'
                  AND (s.name LIKE ? OR COALESCE(sa.roll_number, s.roll_no) LIKE ?)";
        if ($this->sessionId > 0) $sql .= ' AND COALESCE(sa.academic_session_id, s.session_id) = ?';
        $sql .= ' ORDER BY s.name ASC LIMIT 20';
        $stmt = $this->conn->prepare($sql);
        if ($this->sessionId > 0) {
            $stmt->bind_param('issi', $this->institutionId, $like, $like, $this->sessionId);
        } else {
            $stmt->bind_param('iss', $this->institutionId, $like, $like);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function create(array $input, int $actorId, string $actorEmail, bool $canCreateRecurring): array {
        $studentId = (int)($input['student_id'] ?? 0);
        $type = strtolower(trim((string)($input['authorization_type'] ?? 'temporary')));
        $reason = trim((string)($input['reason'] ?? ''));
        $notes = trim((string)($input['notes'] ?? ''));
        if (!in_array($type, ['temporary', 'emergency', 'recurring'], true)) {
            return ['success' => false, 'message' => 'Select a valid authorization type.'];
        }
        if ($type === 'recurring' && !$canCreateRecurring) {
            return ['success' => false, 'message' => 'You do not have permission to create recurring authorizations.'];
        }
        if ($studentId < 1 || mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            return ['success' => false, 'message' => 'Select a student and enter a clear reason.'];
        }

        $validFrom = $this->normalizeDateTime((string)($input['valid_from'] ?? ''));
        $validUntil = $this->normalizeDateTime((string)($input['valid_until'] ?? ''), true);
        $expectedReturn = $this->normalizeDateTime((string)($input['expected_return_at'] ?? ''), true);
        if ($validFrom === null || ($type !== 'recurring' && $validUntil === null)) {
            return ['success' => false, 'message' => 'Valid from and valid until are required for one-time passes.'];
        }
        if ($validUntil !== null && $validUntil < $validFrom) {
            return ['success' => false, 'message' => 'Valid until must be after valid from.'];
        }
        if ($expectedReturn !== null && $expectedReturn < $validFrom) {
            return ['success' => false, 'message' => 'Expected return must be after valid from.'];
        }

        $startTime = $this->normalizeTime((string)($input['allowed_start_time'] ?? ''));
        $endTime = $this->normalizeTime((string)($input['allowed_end_time'] ?? ''));
        if (($startTime === null) !== ($endTime === null)) {
            return ['success' => false, 'message' => 'Provide both allowed start and end times, or leave both blank.'];
        }
        if ($startTime !== null && $endTime < $startTime) {
            return ['success' => false, 'message' => 'Allowed end time must be after allowed start time.'];
        }

        $weekdays = null;
        if ($type === 'recurring') {
            $days = array_values(array_unique(array_filter(array_map('intval', (array)($input['allowed_weekdays'] ?? [])), fn($day) => $day >= 1 && $day <= 7)));
            sort($days);
            if (!$days) return ['success' => false, 'message' => 'Select at least one weekday for recurring authorization.'];
            $weekdays = implode(',', $days);
        }
        if (!$this->hasUsableMoment($validFrom, $validUntil, $startTime, $endTime, $weekdays)) {
            return ['success' => false, 'message' => 'The validity dates, weekdays, and allowed hours do not contain any usable exit time.'];
        }

        $this->conn->begin_transaction();
        try {
            $student = $this->findActiveStudent($studentId, true);
            if (!$student) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'Active student not found in the current institution and session.'];
            }

            $existingId = $this->findDuplicateActiveAuthorization(
                $studentId,
                $type,
                $reason,
                $notes,
                $validFrom,
                $validUntil,
                $startTime,
                $endTime,
                $weekdays,
                $expectedReturn
            );
            if ($existingId > 0) {
                $this->conn->commit();
                return ['success' => true, 'message' => 'Exit authorization already exists.', 'id' => $existingId, 'duplicate' => true];
            }

            $stmt = $this->conn->prepare(
                'INSERT INTO student_exit_authorizations
                 (institution_id, session_id, student_id, authorization_type, reason, notes, valid_from, valid_until,
                  allowed_start_time, allowed_end_time, allowed_weekdays, expected_return_at, created_by)
                 VALUES (?, ?, ?, ?, ?, NULLIF(?, \'\'), ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param(
                'iiisssssssssi',
                $this->institutionId,
                $this->sessionId,
                $studentId,
                $type,
                $reason,
                $notes,
                $validFrom,
                $validUntil,
                $startTime,
                $endTime,
                $weekdays,
                $expectedReturn,
                $actorId
            );
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException($error ?: 'Authorization could not be saved.');
            }
            $id = (int)$this->conn->insert_id;
            $stmt->close();
            if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'STUDENT_EXIT_AUTHORIZATION_CREATED', "Created {$type} exit authorization #{$id} for {$student['name']} ({$student['roll_no']}).")) {
                throw new RuntimeException('Authorization audit could not be recorded.');
            }
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Exit authorization create failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Authorization could not be saved. Please try again.'];
        }
        return ['success' => true, 'message' => 'Exit authorization created.', 'id' => $id];
    }

    public function revoke(int $id, string $reason, int $actorId, string $actorEmail): array {
        $reason = trim($reason);
        if ($id < 1 || mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            return ['success' => false, 'message' => 'Enter a revocation reason.'];
        }
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                "UPDATE student_exit_authorizations
                 SET status = 'revoked', revoked_by = ?, revoked_at = NOW(), revocation_reason = ?
                 WHERE id = ? AND institution_id = ? AND (session_id = ? OR ? <= 0) AND status = 'active'"
            );
            $stmt->bind_param('isiiii', $actorId, $reason, $id, $this->institutionId, $this->sessionId, $this->sessionId);
            if (!$stmt->execute()) throw new RuntimeException('Authorization could not be revoked.');
            $changed = $stmt->affected_rows === 1;
            $stmt->close();
            if (!$changed) throw new DomainException('Active authorization not found.');
            if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'STUDENT_EXIT_AUTHORIZATION_REVOKED', "Revoked exit authorization #{$id}. The revocation reason is retained in the authorization record.")) {
                throw new RuntimeException('Authorization audit could not be recorded.');
            }
            $this->conn->commit();
            return ['success' => true, 'message' => 'Exit authorization revoked.'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Active authorization not found.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Exit authorization revoke failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Authorization could not be revoked. Please try again.'];
        }
    }

    public function list(array $filters = [], int $page = 1, int $limit = 100, ?int &$total = null, bool $includeSensitive = true): array {
        $status = strtolower(trim((string)($filters['status'] ?? 'active')));
        $search = trim((string)($filters['search'] ?? ''));
        $where = ['a.institution_id = ?'];
        $types = 'i';
        $params = [$this->institutionId];
        if ($this->sessionId > 0) {
            $where[] = 'a.session_id = ?';
            $types .= 'i';
            $params[] = $this->sessionId;
        }
        if ($status === 'active') $where[] = "a.status = 'active' AND a.valid_from <= NOW() AND (a.valid_until IS NULL OR a.valid_until >= NOW())";
        elseif ($status === 'scheduled') $where[] = "a.status = 'active' AND a.valid_from > NOW()";
        elseif ($status === 'expired') $where[] = "a.status = 'active' AND a.valid_until < NOW()";
        elseif (in_array($status, ['used', 'revoked'], true)) {
            $where[] = 'a.status = ?';
            $types .= 's';
            $params[] = $status;
        }
        if ($search !== '') {
            $where[] = $includeSensitive
                ? '(s.name LIKE ? OR COALESCE(sa.roll_number, s.roll_no) LIKE ? OR a.reason LIKE ?)'
                : '(s.name LIKE ? OR COALESCE(sa.roll_number, s.roll_no) LIKE ?)';
            $like = '%' . $search . '%';
            $types .= $includeSensitive ? 'sss' : 'ss';
            array_push($params, $like, $like);
            if ($includeSensitive) $params[] = $like;
        }
        $countSql = "SELECT COUNT(*) AS total
                     FROM student_exit_authorizations a
                     JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
                     LEFT JOIN student_admissions sa ON sa.id = (
                         SELECT sa2.id FROM student_admissions sa2
                         WHERE sa2.student_id = s.id AND sa2.institution_id = s.institution_id
                           AND sa2.academic_session_id = a.session_id
                         ORDER BY (sa2.status = 'active') DESC, sa2.id DESC LIMIT 1
                     )
                     WHERE " . implode(' AND ', $where);
        $countStmt = $this->conn->prepare($countSql);
        $countStmt->bind_param($types, ...$params);
        $countStmt->execute();
        $total = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $countStmt->close();

        $page = max(1, $page);
        $limit = max(10, min(100, $limit));
        $offset = ($page - 1) * $limit;
        $sql = "SELECT a.*, s.name AS student_name,
                       COALESCE(sa.roll_number, s.roll_no) AS roll_no,
                       COALESCE(sa.class_name, s.class_name) AS class_name,
                       COALESCE(sa.section, s.section) AS section,
                       u.name AS created_by_name,
                       (SELECT COUNT(*) FROM student_exit_authorization_uses x WHERE x.authorization_id = a.id) AS use_count,
                       (SELECT MAX(CONCAT(x.used_date, ' ', x.checkout_time)) FROM student_exit_authorization_uses x WHERE x.authorization_id = a.id) AS last_used_at
                FROM student_exit_authorizations a
                JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
                LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id FROM student_admissions sa2
                    WHERE sa2.student_id = s.id AND sa2.institution_id = s.institution_id
                      AND sa2.academic_session_id = a.session_id
                    ORDER BY (sa2.status = 'active') DESC, sa2.id DESC LIMIT 1
                )
                LEFT JOIN users u ON u.id = a.created_by AND u.institution_id = a.institution_id
                WHERE " . implode(' AND ', $where) . '
                ORDER BY a.created_at DESC, a.id DESC LIMIT ? OFFSET ?';
        $stmt = $this->conn->prepare($sql);
        $pageParams = array_merge($params, [$limit, $offset]);
        $stmt->bind_param($types . 'ii', ...$pageParams);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as &$row) {
            if ($row['status'] === 'active' && strtotime($row['valid_from']) > time()) $row['display_status'] = 'scheduled';
            elseif ($row['status'] === 'active' && $row['valid_until'] !== null && strtotime($row['valid_until']) < time()) $row['display_status'] = 'expired';
            else $row['display_status'] = $row['status'];
            if (!$includeSensitive) {
                unset($row['reason'], $row['notes'], $row['revocation_reason']);
            }
        }
        unset($row);
        return $rows;
    }

    public function stats(): array {
        $stmt = $this->conn->prepare(
            "SELECT
                COALESCE(SUM(status = 'active' AND valid_from <= NOW() AND (valid_until IS NULL OR valid_until >= NOW())), 0) AS active,
                COALESCE(SUM(status = 'active' AND authorization_type = 'emergency' AND valid_from <= NOW() AND (valid_until IS NULL OR valid_until >= NOW())), 0) AS emergency,
                COALESCE(SUM(status = 'active' AND authorization_type = 'recurring' AND valid_from <= NOW() AND (valid_until IS NULL OR valid_until >= NOW())), 0) AS recurring,
                COALESCE(SUM(status = 'used'), 0) AS used
             FROM student_exit_authorizations WHERE institution_id = ? AND (session_id = ? OR ? <= 0)"
        );
        $stmt->bind_param('iii', $this->institutionId, $this->sessionId, $this->sessionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return array_map('intval', $row);
    }

    public function findUsableForCheckout(int $studentId, string $date, string $time): ?array {
        $when = $date . ' ' . $time;
        $stmt = $this->conn->prepare(
            "SELECT a.*
             FROM student_exit_authorizations a
             WHERE a.institution_id = ? AND a.student_id = ? AND a.status = 'active'
               AND (a.session_id = ? OR ? <= 0)
               AND a.valid_from <= ? AND (a.valid_until IS NULL OR a.valid_until >= ?)
               AND (a.allowed_start_time IS NULL OR a.allowed_start_time <= ?)
               AND (a.allowed_end_time IS NULL OR a.allowed_end_time >= ?)
             ORDER BY FIELD(a.authorization_type, 'emergency', 'temporary', 'recurring'), a.created_at DESC"
        );
        $stmt->bind_param('iiiissss', $this->institutionId, $studentId, $this->sessionId, $this->sessionId, $when, $when, $time, $time);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as $row) {
            if ($this->isUsableRow($row, $date, $time)) return $row;
        }
        return null;
    }

    public function consumeForCheckout(int $authorizationId, int $studentId, ?int $attendanceId, string $date, string $time, int $actorId): array {
        $stmt = $this->conn->prepare(
            'SELECT * FROM student_exit_authorizations
             WHERE id = ? AND institution_id = ? AND student_id = ?
               AND (session_id = ? OR ? <= 0) FOR UPDATE'
        );
        $stmt->bind_param('iiiii', $authorizationId, $this->institutionId, $studentId, $this->sessionId, $this->sessionId);
        $stmt->execute();
        $authorization = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$authorization || !$this->isUsableRow($authorization, $date, $time)) {
            return ['success' => false, 'message' => 'Exit authorization is no longer valid.'];
        }

        $stmt = $this->conn->prepare(
            'INSERT INTO student_exit_authorization_uses
             (institution_id, authorization_id, student_id, attendance_id, used_date, checkout_time, verified_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('iiiissi', $this->institutionId, $authorizationId, $studentId, $attendanceId, $date, $time, $actorId);
        if (!$stmt->execute()) {
            $message = $stmt->errno === 1062 ? 'This exact exit use was already recorded.' : 'Exit authorization usage could not be recorded.';
            $stmt->close();
            return ['success' => false, 'message' => $message];
        }
        $stmt->close();
        if ($authorization['authorization_type'] !== 'recurring') {
            $stmt = $this->conn->prepare("UPDATE student_exit_authorizations SET status = 'used' WHERE id = ? AND institution_id = ?");
            if (!$stmt) return ['success' => false, 'message' => 'Exit authorization status could not be updated.'];
            $stmt->bind_param('ii', $authorizationId, $this->institutionId);
            $updated = $stmt->execute() && $stmt->affected_rows === 1;
            $stmt->close();
            if (!$updated) return ['success' => false, 'message' => 'Exit authorization status could not be updated.'];
        }
        return ['success' => true, 'authorization' => $authorization];
    }

    private function findActiveStudent(int $studentId, bool $forUpdate = false): ?array {
        $sql = "SELECT s.id, s.name, COALESCE(sa.roll_number, s.roll_no) AS roll_no
                FROM students s
                LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id FROM student_admissions sa2
                    WHERE sa2.student_id = s.id AND sa2.institution_id = s.institution_id AND sa2.status = 'active'
                    ORDER BY sa2.id DESC LIMIT 1
                )
                WHERE s.id = ? AND s.institution_id = ? AND s.status = 'active'";
        if ($this->sessionId > 0) $sql .= ' AND COALESCE(sa.academic_session_id, s.session_id) = ?';
        $stmt = $this->conn->prepare($sql . ' LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : ''));
        if ($this->sessionId > 0) $stmt->bind_param('iii', $studentId, $this->institutionId, $this->sessionId);
        else $stmt->bind_param('ii', $studentId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    private function findDuplicateActiveAuthorization(
        int $studentId,
        string $type,
        string $reason,
        string $notes,
        string $validFrom,
        ?string $validUntil,
        ?string $startTime,
        ?string $endTime,
        ?string $weekdays,
        ?string $expectedReturn
    ): int {
        $stmt = $this->conn->prepare(
            "SELECT id FROM student_exit_authorizations
             WHERE institution_id = ? AND student_id = ? AND (session_id = ? OR ? <= 0) AND status = 'active'
               AND authorization_type = ? AND reason = ? AND notes <=> NULLIF(?, '')
               AND valid_from = ? AND valid_until <=> ?
               AND allowed_start_time <=> ? AND allowed_end_time <=> ?
               AND allowed_weekdays <=> ? AND expected_return_at <=> ?
             LIMIT 1"
        );
        $stmt->bind_param(
            'iiiisssssssss',
            $this->institutionId,
            $studentId,
            $this->sessionId,
            $this->sessionId,
            $type,
            $reason,
            $notes,
            $validFrom,
            $validUntil,
            $startTime,
            $endTime,
            $weekdays,
            $expectedReturn
        );
        $stmt->execute();
        $id = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
        $stmt->close();
        return $id;
    }

    private function hasUsableMoment(string $validFrom, ?string $validUntil, ?string $startTime, ?string $endTime, ?string $weekdays): bool {
        if ($startTime === null && $weekdays === null) return true;
        $from = new DateTimeImmutable($validFrom);
        $until = $validUntil !== null ? new DateTimeImmutable($validUntil) : $from->modify('+7 days');
        $allowedDays = $weekdays === null ? null : array_map('intval', explode(',', $weekdays));
        $day = $from->setTime(0, 0);
        $lastDay = $until->setTime(0, 0);
        for ($checked = 0; $day <= $lastDay && $checked < 8; $checked++, $day = $day->modify('+1 day')) {
            if ($allowedDays !== null && !in_array((int)$day->format('N'), $allowedDays, true)) continue;
            $windowStart = $startTime !== null ? new DateTimeImmutable($day->format('Y-m-d') . ' ' . $startTime) : $day;
            $windowEnd = $endTime !== null ? new DateTimeImmutable($day->format('Y-m-d') . ' ' . $endTime) : $day->setTime(23, 59, 59);
            if ($windowStart < $from) $windowStart = $from;
            if ($windowEnd > $until) $windowEnd = $until;
            if ($windowStart <= $windowEnd) return true;
        }
        return false;
    }

    private function isUsableRow(array $row, string $date, ?string $time = null): bool {
        if (($row['status'] ?? '') !== 'active') return false;
        $when = strtotime($date . ' ' . ($time ?? '12:00:00'));
        if ($when < strtotime((string)$row['valid_from'])) return false;
        if (!empty($row['valid_until']) && $when > strtotime((string)$row['valid_until'])) return false;
        if (($row['authorization_type'] ?? '') === 'recurring') {
            $day = (int)date('N', strtotime($date));
            $days = array_map('intval', explode(',', (string)($row['allowed_weekdays'] ?? '')));
            if (!in_array($day, $days, true)) return false;
        }
        if ($time !== null) {
            if (!empty($row['allowed_start_time']) && $time < $row['allowed_start_time']) return false;
            if (!empty($row['allowed_end_time']) && $time > $row['allowed_end_time']) return false;
        }
        return true;
    }

    private function normalizeDateTime(string $value, bool $allowEmpty = false): ?string {
        $value = trim($value);
        if ($value === '') return $allowEmpty ? null : null;
        $date = DateTime::createFromFormat('Y-m-d\TH:i', $value) ?: DateTime::createFromFormat('Y-m-d H:i:s', $value);
        return $date && in_array($date->format('Y-m-d\TH:i'), [substr($value, 0, 16), str_replace(' ', 'T', substr($value, 0, 16))], true)
            ? $date->format('Y-m-d H:i:s')
            : null;
    }

    private function normalizeTime(string $value): ?string {
        $value = trim($value);
        if ($value === '') return null;
        $date = DateTime::createFromFormat('H:i', $value);
        return $date && $date->format('H:i') === $value ? $value . ':00' : null;
    }
}
