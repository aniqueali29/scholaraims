<?php

final class FinanceFollowUpService
{
    private const ISSUE_TYPES = [
        'payment_not_received' => 'Payment not received',
        'wrong_amount' => 'Wrong amount',
        'wrong_invoice' => 'Wrong invoice',
        'payment_date' => 'Payment date correction',
        'duplicate_payment' => 'Duplicate payment',
        'refund' => 'Refund required',
        'other' => 'Other',
    ];

    private const STATUSES = [
        'open' => 'Open',
        'contacted' => 'Contacted',
        'promised' => 'Promise to pay',
        'waiting_correction' => 'Correction required',
        'resolved' => 'Resolved',
    ];

    public function __construct(private mysqli $conn, private int $institutionId)
    {
    }

    public static function issueTypes(): array
    {
        return self::ISSUE_TYPES;
    }

    public static function statuses(): array
    {
        return self::STATUSES;
    }

    public function getAssignableUsers(): array
    {
        $stmt = $this->conn->prepare("SELECT id, name, role, designation FROM users WHERE institution_id = ? AND blocked = 0 AND role NOT IN ('student','parent') AND COALESCE(staff_status, 'active') <> 'left' ORDER BY name ASC");
        if (!$stmt) return [];
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function getActiveSummaries(array $studentIds, ?int $sessionId): array
    {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn(int $id): bool => $id > 0)));
        if (!$studentIds) return [];
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $sql = "SELECT c.id, c.student_id, c.issue_type, c.status, c.follow_up_date, c.updated_at, u.name AS assigned_name
                FROM finance_follow_up_cases c
                LEFT JOIN users u ON u.id = c.assigned_to_user_id AND u.institution_id = c.institution_id
                WHERE c.institution_id = ? AND c.student_id IN ($placeholders) AND c.active_key IS NOT NULL";
        $params = [$this->institutionId, ...$studentIds];
        $types = 'i' . str_repeat('i', count($studentIds));
        if ($sessionId !== null) {
            $sql .= ' AND c.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        $sql .= ' ORDER BY c.updated_at DESC, c.id DESC';
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $map = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $map[(int)$row['student_id']] ??= $row;
        }
        $stmt->close();
        return $map;
    }

    public function getStudentCaseFile(int $studentId, ?int $sessionId): array
    {
        $this->requireStudent($studentId);
        $sql = "SELECT c.*, u.name AS assigned_name
                FROM finance_follow_up_cases c
                LEFT JOIN users u ON u.id = c.assigned_to_user_id AND u.institution_id = c.institution_id
                WHERE c.institution_id = ? AND c.student_id = ?";
        $params = [$this->institutionId, $studentId];
        $types = 'ii';
        if ($sessionId !== null) {
            $sql .= ' AND c.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        $sql .= ' ORDER BY (c.active_key IS NOT NULL) DESC, c.updated_at DESC, c.id DESC LIMIT 20';
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to load finance follow-up cases.');
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $cases = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $active = null;
        foreach ($cases as $case) {
            if ($case['active_key'] !== null) {
                $active = $case;
                break;
            }
        }

        $events = [];
        if ($cases) {
            $caseIds = array_map(static fn(array $case): int => (int)$case['id'], $cases);
            $placeholders = implode(',', array_fill(0, count($caseIds), '?'));
            $eventSql = "SELECT e.*, u.name AS actor_name, a.name AS assigned_name
                         FROM finance_follow_up_events e
                         LEFT JOIN users u ON u.id = e.created_by AND u.institution_id = e.institution_id
                         LEFT JOIN users a ON a.id = e.assigned_to_user_id AND a.institution_id = e.institution_id
                         WHERE e.institution_id = ? AND e.case_id IN ($placeholders)
                         ORDER BY e.created_at DESC, e.id DESC LIMIT 50";
            $eventStmt = $this->conn->prepare($eventSql);
            if ($eventStmt) {
                $params = [$this->institutionId, ...$caseIds];
                $types = 'i' . str_repeat('i', count($caseIds));
                $eventStmt->bind_param($types, ...$params);
                $eventStmt->execute();
                $events = $eventStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $eventStmt->close();
            }
        }
        return ['active_case' => $active, 'events' => $events];
    }

    public function save(array $input, int $actorUserId): array
    {
        $studentId = (int)($input['student_id'] ?? 0);
        $sessionId = isset($input['session_id']) && (int)$input['session_id'] > 0 ? (int)$input['session_id'] : null;
        $caseId = (int)($input['case_id'] ?? 0);
        $issueType = trim((string)($input['issue_type'] ?? ''));
        $status = trim((string)($input['status'] ?? 'open'));
        $note = trim((string)($input['note'] ?? ''));
        $assignedTo = isset($input['assigned_to_user_id']) && (int)$input['assigned_to_user_id'] > 0 ? (int)$input['assigned_to_user_id'] : null;
        $followUpDate = trim((string)($input['follow_up_date'] ?? '')) ?: null;

        if (!isset(self::ISSUE_TYPES[$issueType])) throw new InvalidArgumentException('Select a valid issue type.');
        if (!isset(self::STATUSES[$status])) throw new InvalidArgumentException('Select a valid case status.');
        if ($note === '' || mb_strlen($note) > 2000) throw new InvalidArgumentException('Enter a note of up to 2,000 characters.');
        if ($followUpDate !== null && !self::validDate($followUpDate)) throw new InvalidArgumentException('Enter a valid follow-up date.');
        $student = $this->requireStudent($studentId);
        $this->requireSession($sessionId);
        $this->requireAssignee($assignedTo);

        $this->conn->begin_transaction();
        try {
            $previousStatus = null;
            if ($caseId > 0) {
                $case = $this->getCaseForUpdate($caseId, $studentId);
                $previousStatus = (string)$case['status'];
            } else {
                $activeKey = $this->activeKey($studentId, $sessionId);
                $find = $this->conn->prepare('SELECT id, status FROM finance_follow_up_cases WHERE institution_id = ? AND active_key = ? FOR UPDATE');
                $find->bind_param('is', $this->institutionId, $activeKey);
                $find->execute();
                $existing = $find->get_result()->fetch_assoc();
                $find->close();
                if ($existing) {
                    $caseId = (int)$existing['id'];
                    $previousStatus = (string)$existing['status'];
                }
            }

            $activeKey = $status === 'resolved' ? null : $this->activeKey($studentId, $sessionId);
            if ($caseId > 0) {
                $stmt = $this->conn->prepare('UPDATE finance_follow_up_cases SET issue_type = ?, status = ?, note = ?, assigned_to_user_id = ?, follow_up_date = ?, active_key = ?, updated_by = ? WHERE id = ? AND institution_id = ? AND student_id = ?');
                $stmt->bind_param('sssissiiii', $issueType, $status, $note, $assignedTo, $followUpDate, $activeKey, $actorUserId, $caseId, $this->institutionId, $studentId);
            } else {
                $studentName = (string)$student['name'];
                $rollNo = (string)($student['roll_no'] ?? '');
                $stmt = $this->conn->prepare('INSERT INTO finance_follow_up_cases (institution_id, session_id, student_id, student_name, roll_no, issue_type, status, note, assigned_to_user_id, follow_up_date, active_key, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('iiisssssissii', $this->institutionId, $sessionId, $studentId, $studentName, $rollNo, $issueType, $status, $note, $assignedTo, $followUpDate, $activeKey, $actorUserId, $actorUserId);
            }
            if (!$stmt->execute()) throw new RuntimeException('Unable to save the finance follow-up case.');
            if ($caseId <= 0) $caseId = (int)$stmt->insert_id;
            $stmt->close();

            $eventType = $previousStatus === null ? 'created' : ($status === 'resolved' ? 'resolved' : 'updated');
            $event = $this->conn->prepare('INSERT INTO finance_follow_up_events (institution_id, case_id, event_type, from_status, to_status, note, assigned_to_user_id, follow_up_date, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $event->bind_param('iissssisi', $this->institutionId, $caseId, $eventType, $previousStatus, $status, $note, $assignedTo, $followUpDate, $actorUserId);
            if (!$event->execute()) throw new RuntimeException('Unable to record the finance follow-up history.');
            $event->close();

            $this->conn->commit();
            return ['id' => $caseId, 'status' => $status, 'status_label' => self::STATUSES[$status]];
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    private function requireStudent(int $studentId): array
    {
        $stmt = $this->conn->prepare('SELECT id, name, roll_no FROM students WHERE institution_id = ? AND id = ? LIMIT 1');
        $stmt->bind_param('ii', $this->institutionId, $studentId);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student) throw new InvalidArgumentException('Student not found.');
        return $student;
    }

    private function requireSession(?int $sessionId): void
    {
        if ($sessionId === null) return;
        $stmt = $this->conn->prepare('SELECT 1 FROM academic_sessions WHERE institution_id = ? AND id = ? LIMIT 1');
        $stmt->bind_param('ii', $this->institutionId, $sessionId);
        $stmt->execute();
        $valid = $stmt->get_result()->num_rows === 1;
        $stmt->close();
        if (!$valid) throw new InvalidArgumentException('Academic session not found.');
    }

    private function requireAssignee(?int $userId): void
    {
        if ($userId === null) return;
        $stmt = $this->conn->prepare("SELECT 1 FROM users WHERE institution_id = ? AND id = ? AND blocked = 0 AND role NOT IN ('student','parent') LIMIT 1");
        $stmt->bind_param('ii', $this->institutionId, $userId);
        $stmt->execute();
        $valid = $stmt->get_result()->num_rows === 1;
        $stmt->close();
        if (!$valid) throw new InvalidArgumentException('Assigned staff member is not available.');
    }

    private function getCaseForUpdate(int $caseId, int $studentId): array
    {
        $stmt = $this->conn->prepare('SELECT id, status FROM finance_follow_up_cases WHERE id = ? AND institution_id = ? AND student_id = ? FOR UPDATE');
        $stmt->bind_param('iii', $caseId, $this->institutionId, $studentId);
        $stmt->execute();
        $case = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$case) throw new InvalidArgumentException('Finance follow-up case not found.');
        return $case;
    }

    private function activeKey(int $studentId, ?int $sessionId): string
    {
        return $studentId . ':' . ($sessionId ?? 0);
    }

    private static function validDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
