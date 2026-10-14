<?php

final class AnnouncementPopupService
{
    public static function staffCanAccessAnnouncement(mysqli $conn, int $institutionId, int $userId, int $sessionId, int $announcementId): bool
    {
        $stmt = $conn->prepare(
            "SELECT 1
             FROM announcements a
             JOIN users u ON u.id=? AND u.institution_id=a.institution_id
             WHERE a.id=? AND a.institution_id=?
               AND a.audience IN ('all','teachers')
               AND (a.session_id IS NULL OR a.session_id=?)
               AND u.role<>'student' AND u.blocked=0 AND u.staff_status='active'
             LIMIT 1"
        );
        if (!$stmt) return false;
        $stmt->bind_param('iiii', $userId, $announcementId, $institutionId, $sessionId);
        $stmt->execute();
        $allowed = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $allowed;
    }

    public static function next(
        mysqli $conn,
        int $institutionId,
        int $userId,
        string $role,
        ?int $studentId,
        int $sessionId,
        string $loginSessionHash
    ): ?array {
        self::assertLoginSessionHash($loginSessionHash);
        self::assertRecipientIsActive($conn, $institutionId, $userId, $role, $studentId);

        $conn->begin_transaction();
        try {
            $announcement = self::findEligible($conn, $institutionId, $userId, $role, $studentId, $sessionId, $loginSessionHash, null, true);
            if (!$announcement) {
                $conn->commit();
                return null;
            }

            $stmt = $conn->prepare(
                'INSERT INTO announcement_popup_acknowledgements
                    (institution_id, announcement_id, user_id, login_session_hash, student_id, first_presented_at)
                 VALUES (?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE first_presented_at = first_presented_at'
            );
            if (!$stmt) throw new RuntimeException('Unable to prepare popup presentation.');
            $studentValue = $role === 'student' ? $studentId : null;
            $stmt->bind_param('iiisi', $institutionId, $announcement['id'], $userId, $loginSessionHash, $studentValue);
            if (!$stmt->execute()) throw new RuntimeException('Unable to record popup presentation.');
            $stmt->close();

            $timer = $conn->prepare(
                'SELECT GREATEST(0, ? - TIMESTAMPDIFF(SECOND, first_presented_at, NOW())) AS remaining_seconds
                 FROM announcement_popup_acknowledgements
                 WHERE institution_id=? AND announcement_id=? AND user_id=? AND login_session_hash=?'
            );
            if (!$timer) throw new RuntimeException('Unable to prepare popup timer.');
            $delay = (int)$announcement['popup_delay_seconds'];
            $timer->bind_param('iiiis', $delay, $institutionId, $announcement['id'], $userId, $loginSessionHash);
            if (!$timer->execute()) throw new RuntimeException('Unable to load popup timer.');
            $remaining = (int)($timer->get_result()->fetch_assoc()['remaining_seconds'] ?? $delay);
            $timer->close();
            $conn->commit();

            return [
                'id' => (int)$announcement['id'],
                'title' => (string)$announcement['title'],
                'message' => (string)$announcement['message'],
                'category' => (string)$announcement['category'],
                'priority' => (string)$announcement['priority'],
                'created_at' => (string)$announcement['created_at'],
                'has_attachment' => !empty($announcement['attachment_path']),
                'remaining_seconds' => $remaining,
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    public static function acknowledge(
        mysqli $conn,
        int $institutionId,
        int $userId,
        string $role,
        ?int $studentId,
        int $sessionId,
        int $announcementId,
        string $loginSessionHash
    ): array {
        self::assertLoginSessionHash($loginSessionHash);
        self::assertRecipientIsActive($conn, $institutionId, $userId, $role, $studentId);
        if ($announcementId <= 0) return ['acknowledged' => false, 'message' => 'Invalid announcement.'];

        $conn->begin_transaction();
        try {
            $announcement = self::findEligible($conn, $institutionId, $userId, $role, $studentId, $sessionId, $loginSessionHash, $announcementId, true);
            if (!$announcement) {
                $existing = $conn->prepare(
                    'SELECT acknowledged_at FROM announcement_popup_acknowledgements
                     WHERE institution_id=? AND announcement_id=? AND user_id=? AND login_session_hash=?'
                );
                if (!$existing) throw new RuntimeException('Unable to inspect popup acknowledgement.');
                $existing->bind_param('iiis', $institutionId, $announcementId, $userId, $loginSessionHash);
                $existing->execute();
                $row = $existing->get_result()->fetch_assoc();
                $existing->close();
                $conn->commit();
                return !empty($row['acknowledged_at'])
                    ? ['acknowledged' => true, 'remaining_seconds' => 0]
                    : ['acknowledged' => false, 'message' => 'Announcement is no longer available.'];
            }

            $timer = $conn->prepare(
                'SELECT TIMESTAMPDIFF(SECOND, first_presented_at, NOW()) AS viewed_seconds, acknowledged_at
                 FROM announcement_popup_acknowledgements
                 WHERE institution_id=? AND announcement_id=? AND user_id=? AND login_session_hash=? FOR UPDATE'
            );
            if (!$timer) throw new RuntimeException('Unable to prepare acknowledgement timer.');
            $timer->bind_param('iiis', $institutionId, $announcementId, $userId, $loginSessionHash);
            $timer->execute();
            $row = $timer->get_result()->fetch_assoc();
            $timer->close();
            if (!$row) {
                $conn->commit();
                return ['acknowledged' => false, 'message' => 'Open the announcement before acknowledging it.'];
            }
            if (!empty($row['acknowledged_at'])) {
                $conn->commit();
                return ['acknowledged' => true, 'remaining_seconds' => 0];
            }

            $viewed = max(0, (int)$row['viewed_seconds']);
            $delay = (int)$announcement['popup_delay_seconds'];
            if ($viewed < $delay) {
                $conn->commit();
                return ['acknowledged' => false, 'remaining_seconds' => $delay - $viewed, 'message' => 'Please finish reading the announcement.'];
            }

            $update = $conn->prepare(
                'UPDATE announcement_popup_acknowledgements
                 SET acknowledged_at=NOW(), viewed_seconds=?
                 WHERE institution_id=? AND announcement_id=? AND user_id=? AND login_session_hash=? AND acknowledged_at IS NULL'
            );
            if (!$update) throw new RuntimeException('Unable to prepare popup acknowledgement.');
            $update->bind_param('iiiis', $viewed, $institutionId, $announcementId, $userId, $loginSessionHash);
            if (!$update->execute()) throw new RuntimeException('Unable to save popup acknowledgement.');
            $update->close();
            $conn->commit();
            return ['acknowledged' => true, 'remaining_seconds' => 0];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    private static function assertLoginSessionHash(string $loginSessionHash): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $loginSessionHash)) {
            throw new InvalidArgumentException('Invalid announcement login session.');
        }
    }

    private static function assertRecipientIsActive(mysqli $conn, int $institutionId, int $userId, string $role, ?int $studentId): void
    {
        $stmt = $conn->prepare('SELECT role, username, blocked, staff_status FROM users WHERE id=? AND institution_id=? LIMIT 1');
        if (!$stmt) throw new RuntimeException('Unable to verify popup recipient.');
        $stmt->bind_param('ii', $userId, $institutionId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$user || !empty($user['blocked'])) throw new RuntimeException('Popup recipient is not active.');

        if ($role === 'student') {
            if (($user['role'] ?? '') !== 'student' || !$studentId) throw new RuntimeException('Student profile is unavailable.');
            $student = $conn->prepare("SELECT username FROM students WHERE id=? AND institution_id=? AND status='active' LIMIT 1");
            if (!$student) throw new RuntimeException('Unable to verify student popup recipient.');
            $student->bind_param('ii', $studentId, $institutionId);
            $student->execute();
            $studentRow = $student->get_result()->fetch_assoc();
            $student->close();
            if (!$studentRow || empty($user['username']) || !hash_equals((string)$user['username'], (string)($studentRow['username'] ?? ''))) {
                throw new RuntimeException('Student profile is not linked to this account.');
            }
        } elseif (($user['role'] ?? '') === 'student' || ($user['staff_status'] ?? 'active') !== 'active') {
            throw new RuntimeException('Staff profile is not active.');
        }
    }

    private static function findEligible(
        mysqli $conn,
        int $institutionId,
        int $userId,
        string $role,
        ?int $studentId,
        int $sessionId,
        string $loginSessionHash,
        ?int $announcementId,
        bool $lock
    ): ?array {
        $idClause = $announcementId ? ' AND a.id=?' : '';
        $lockClause = $lock ? ' FOR UPDATE' : '';
        if ($role === 'student') {
            $student = $conn->prepare('SELECT class_name, session_id FROM students WHERE id=? AND institution_id=? AND status=\'active\' LIMIT 1');
            if (!$student) throw new RuntimeException('Unable to load student popup scope.');
            $student->bind_param('ii', $studentId, $institutionId);
            $student->execute();
            $scope = $student->get_result()->fetch_assoc();
            $student->close();
            if (!$scope) return null;
            $className = (string)($scope['class_name'] ?? '');
            $studentSession = (int)($scope['session_id'] ?? 0);
            $sql = "SELECT a.id, a.title, a.message, a.category, a.priority, a.attachment_path,
                           a.popup_delay_seconds, a.created_at
                    FROM announcements a
                    LEFT JOIN announcement_popup_acknowledgements x
                      ON x.institution_id=a.institution_id AND x.announcement_id=a.id
                     AND x.user_id=? AND x.login_session_hash=?
                    WHERE a.institution_id=? AND a.show_login_popup=1
                      AND a.audience IN ('all','students')
                      AND (a.target_class='all' OR a.target_class=?)
                      AND (a.session_id IS NULL OR a.session_id=?)
                      AND x.acknowledged_at IS NULL{$idClause}
                    ORDER BY FIELD(a.priority,'urgent','warning','info'), a.created_at ASC, a.id ASC
                    LIMIT 1{$lockClause}";
            $stmt = $conn->prepare($sql);
            if (!$stmt) throw new RuntimeException('Unable to prepare student popup.');
            if ($announcementId) $stmt->bind_param('isisii', $userId, $loginSessionHash, $institutionId, $className, $studentSession, $announcementId);
            else $stmt->bind_param('isisi', $userId, $loginSessionHash, $institutionId, $className, $studentSession);
        } else {
            $sql = "SELECT a.id, a.title, a.message, a.category, a.priority, a.attachment_path,
                           a.popup_delay_seconds, a.created_at
                    FROM announcements a
                    LEFT JOIN announcement_popup_acknowledgements x
                      ON x.institution_id=a.institution_id AND x.announcement_id=a.id
                     AND x.user_id=? AND x.login_session_hash=?
                    WHERE a.institution_id=? AND a.show_login_popup=1
                      AND a.audience IN ('all','teachers')
                      AND (a.session_id IS NULL OR a.session_id=?)
                      AND x.acknowledged_at IS NULL{$idClause}
                    ORDER BY FIELD(a.priority,'urgent','warning','info'), a.created_at ASC, a.id ASC
                    LIMIT 1{$lockClause}";
            $stmt = $conn->prepare($sql);
            if (!$stmt) throw new RuntimeException('Unable to prepare staff popup.');
            if ($announcementId) $stmt->bind_param('isiii', $userId, $loginSessionHash, $institutionId, $sessionId, $announcementId);
            else $stmt->bind_param('isii', $userId, $loginSessionHash, $institutionId, $sessionId);
        }
        if (!$stmt->execute()) throw new RuntimeException('Unable to load popup announcement.');
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }
}
