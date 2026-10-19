<?php

class StudentNotificationService {
    public function __construct(private mysqli $conn, private int $institutionId) {}

    public function notifyAudience(string $sourceType, int $sourceId, string $title, string $message, string $route, array $audience, int $sessionId = 0): int {
        $sql = "INSERT INTO student_notifications
                    (institution_id, student_id, source_type, source_id, title, message, route)
                SELECT ?, s.id, ?, ?, ?, ?, ?
                FROM students s
                WHERE s.institution_id = ? AND s.status = 'active'";
        $params = [$this->institutionId, $sourceType, $sourceId, $title, $message, $route, $this->institutionId];
        $types = 'isisssi';

        if ($sessionId > 0) {
            $sql .= ' AND s.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if (($audience['class_name'] ?? 'All') !== 'All') {
            $sql .= ' AND s.class_name = ?';
            $params[] = $audience['class_name'];
            $types .= 's';
        }
        foreach (['section' => 's', 'department_id' => 'i', 'technology_id' => 'i'] as $field => $type) {
            if (!empty($audience[$field])) {
                $sql .= " AND s.{$field} = ?";
                $params[] = $audience[$field];
                $types .= $type;
            }
        }
        $sql .= ' ON DUPLICATE KEY UPDATE title = VALUES(title), message = VALUES(message), route = VALUES(route)';

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare student notifications.');
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to publish student notifications: ' . $error);
        }
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }

    public function replaceAudience(string $sourceType, int $sourceId, string $title, string $message, string $route, array $audience, int $sessionId = 0): int {
        if (!$this->deleteBySource($sourceType, $sourceId)) throw new RuntimeException('Unable to replace student notifications.');
        return $this->notifyAudience($sourceType, $sourceId, $title, $message, $route, $audience, $sessionId);
    }

    public function notifyAcademicAudience(string $sourceType, int $sourceId, string $title, string $message, string $route, array $audience, int $sessionId = 0): int {
        $sql = "INSERT INTO student_notifications
                    (institution_id, student_id, source_type, source_id, title, message, route)
                SELECT ?, cohort.student_id, ?, ?, ?, ?, ?
                FROM (
                    SELECT s.id AS student_id, sa.academic_session_id AS session_id, sa.class_name, sa.section, sa.department_id, sa.technology_id
                    FROM students s
                    JOIN student_admissions sa ON sa.id = (
                        SELECT MAX(sa2.id) FROM student_admissions sa2
                        WHERE sa2.institution_id = s.institution_id AND sa2.student_id = s.id AND sa2.status = 'active'
                    )
                    WHERE s.institution_id = ? AND s.status = 'active'
                    UNION ALL
                    SELECT s.id, s.session_id, s.class_name, s.section, s.department_id, s.technology_id
                    FROM students s
                    WHERE s.institution_id = ? AND s.status = 'active'
                      AND NOT EXISTS (
                          SELECT 1 FROM student_admissions history
                          WHERE history.institution_id = s.institution_id AND history.student_id = s.id
                      )
                ) cohort
                WHERE 1 = 1";
        $params = [$this->institutionId, $sourceType, $sourceId, $title, $message, $route, $this->institutionId, $this->institutionId];
        $types = 'isisssii';

        if ($sessionId > 0) {
            $sql .= ' AND cohort.session_id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if (($audience['class_name'] ?? 'All') !== 'All') {
            $sql .= ' AND cohort.class_name = ?';
            $params[] = $audience['class_name'];
            $types .= 's';
        }
        foreach (['section' => 's', 'department_id' => 'i', 'technology_id' => 'i'] as $field => $type) {
            if (!empty($audience[$field])) {
                $sql .= " AND cohort.{$field} = ?";
                $params[] = $audience[$field];
                $types .= $type;
            }
        }
        $sql .= ' ON DUPLICATE KEY UPDATE title = VALUES(title), message = VALUES(message), route = VALUES(route)';

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare academic student notifications.');
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to publish academic student notifications: ' . $error);
        }
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }

    public function replaceAcademicAudience(string $sourceType, int $sourceId, string $title, string $message, string $route, array $audience, int $sessionId = 0): int {
        if (!$this->deleteBySource($sourceType, $sourceId)) throw new RuntimeException('Unable to replace academic student notifications.');
        return $this->notifyAcademicAudience($sourceType, $sourceId, $title, $message, $route, $audience, $sessionId);
    }

    public function getForStudent(int $studentId, int $limit = 10): array {
        $limit = max(1, min(25, $limit));
        $stmt = $this->conn->prepare('SELECT id, source_type, title, message, route, is_read, created_at FROM student_notifications WHERE institution_id = ? AND student_id = ? ORDER BY created_at DESC, id DESC LIMIT ?');
        $stmt->bind_param('iii', $this->institutionId, $studentId, $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function getUnreadCount(int $studentId): int {
        $stmt = $this->conn->prepare('SELECT COUNT(*) FROM student_notifications WHERE institution_id = ? AND student_id = ? AND is_read = 0');
        $stmt->bind_param('ii', $this->institutionId, $studentId);
        $stmt->execute();
        $count = (int)$stmt->get_result()->fetch_row()[0];
        $stmt->close();
        return $count;
    }

    public function getUnreadCountBySource(int $studentId, string $sourceType): int {
        $stmt = $this->conn->prepare('SELECT COUNT(*) FROM student_notifications WHERE institution_id = ? AND student_id = ? AND source_type = ? AND is_read = 0');
        $stmt->bind_param('iis', $this->institutionId, $studentId, $sourceType);
        $stmt->execute();
        $count = (int)$stmt->get_result()->fetch_row()[0];
        $stmt->close();
        return $count;
    }

    public function markRead(int $notificationId, int $studentId): bool {
        $stmt = $this->conn->prepare('UPDATE student_notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE id = ? AND institution_id = ? AND student_id = ?');
        $stmt->bind_param('iii', $notificationId, $this->institutionId, $studentId);
        $ok = $stmt->execute() && $stmt->affected_rows > 0;
        $stmt->close();
        return $ok;
    }

    public function markAllRead(int $studentId, ?string $excludedSourceType = null): int {
        $sql = 'UPDATE student_notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE institution_id = ? AND student_id = ? AND is_read = 0';
        if ($excludedSourceType !== null) $sql .= ' AND source_type <> ?';
        $stmt = $this->conn->prepare($sql);
        if ($excludedSourceType !== null) $stmt->bind_param('iis', $this->institutionId, $studentId, $excludedSourceType);
        else $stmt->bind_param('ii', $this->institutionId, $studentId);
        $stmt->execute();
        $updated = $stmt->affected_rows;
        $stmt->close();
        return $updated;
    }

    public function deleteBySource(string $sourceType, int $sourceId): bool {
        $stmt = $this->conn->prepare('DELETE FROM student_notifications WHERE institution_id = ? AND source_type = ? AND source_id = ?');
        if (!$stmt) return false;
        $stmt->bind_param('isi', $this->institutionId, $sourceType, $sourceId);
        $deleted = $stmt->execute();
        $stmt->close();
        return $deleted;
    }

    public function countReadOlderThan(int $days): int {
        $days = max(30, min(730, $days));
        $cutoff = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        $stmt = $this->conn->prepare('SELECT COUNT(*) FROM student_notifications WHERE institution_id = ? AND is_read = 1 AND read_at < ?');
        $stmt->bind_param('is', $this->institutionId, $cutoff);
        $stmt->execute();
        $count = (int)$stmt->get_result()->fetch_row()[0];
        $stmt->close();
        return $count;
    }

    public function deleteReadOlderThan(int $days): int {
        $days = max(30, min(730, $days));
        $cutoff = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        $stmt = $this->conn->prepare('DELETE FROM student_notifications WHERE institution_id = ? AND is_read = 1 AND read_at < ?');
        $stmt->bind_param('is', $this->institutionId, $cutoff);
        $stmt->execute();
        $deleted = $stmt->affected_rows;
        $stmt->close();
        return $deleted;
    }
}
