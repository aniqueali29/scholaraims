<?php
/**
 * ScholarAIMS - Grading Setup Service
 */
require_once(__DIR__ . '/app_context.php');

require_once __DIR__ . '/GradingEngine.php';

class GradingSetupService {
    public static function getSetupOptions(mysqli $conn, int $institution_id): array {
        $sessions = [];
        $subjects = [];

        $stmt = $conn->prepare("SELECT id, COALESCE(NULLIF(session_name,''),name) AS session_name FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, session_name DESC");
        if ($stmt) {
            $stmt->bind_param("i", $institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $sessions[] = $row;
            $stmt->close();
        }

        $stmt = $conn->prepare("SELECT id, subject_name FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0 ORDER BY subject_name");
        if ($stmt) {
            $stmt->bind_param("i", $institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $subjects[] = $row;
            $stmt->close();
        }

        return ['sessions' => $sessions, 'subjects' => $subjects];
    }

    public static function getGradingSchemesWithCategories(mysqli $conn, int $institution_id, ?int $sessionId = null): array {
        $schemes = self::getGradingSchemes($conn, $institution_id, $sessionId);
        foreach ($schemes as &$scheme) {
            $scheme['categories'] = self::getCategories($conn, $institution_id, (int)$scheme['id']);
            $scheme['total_weight'] = 0;
            foreach ($scheme['categories'] as $category) {
                $scheme['total_weight'] += (float)$category['weight_percentage'];
            }
        }
        unset($scheme);
        return $schemes;
    }
    
    public static function getGradingSchemes(mysqli $conn, int $institution_id, ?int $sessionId = null): array {
        $schemes = [];
        if ($sessionId === null) {
            $stmt = $conn->prepare("SELECT * FROM grading_schemes WHERE institution_id = ? ORDER BY created_at DESC");
            $stmt->bind_param("i", $institution_id);
        } else {
            $stmt = $conn->prepare("SELECT s.*, COALESCE(NULLIF(ac.session_name,''),ac.name) AS session_name,
                NOT EXISTS (SELECT 1 FROM grading_scheme_assignments a WHERE a.scheme_id=s.id AND a.academic_session_id=ac.id) AS shared
                FROM grading_schemes s JOIN academic_sessions ac ON ac.institution_id=s.institution_id AND ac.id=?
                WHERE s.institution_id=? AND " . GradingEngine::SESSION_SCOPE . " ORDER BY shared, s.id DESC");
            $stmt->bind_param('ii', $sessionId, $institution_id);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            if (isset($row['shared'])) $row['shared'] = (bool)$row['shared'];
            $schemes[] = $row;
        }
        $stmt->close();
        return $schemes;
    }
    
    public static function inWorkspace(mysqli $conn, int $tenant, int $session, string $action, array $input): bool {
        if ($session <= 0) return false;
        if (in_array($action, ['get_events','create_event'], true)) {
            return (int)($input['session_id'] ?? 0) === $session;
        }
        if ($action === 'delete_event') {
            $id = (int)($input['event_id'] ?? 0);
            $stmt = $conn->prepare('SELECT id FROM assessment_events WHERE institution_id=? AND academic_session_id=? AND id=?');
        } elseif (in_array($action, ['update_status','delete_scheme','add_category','delete_category'], true)) {
            $category = $action === 'delete_category';
            $id = (int)($input[$category ? 'category_id' : 'scheme_id'] ?? 0);
            $stmt = $conn->prepare("SELECT s.id FROM grading_schemes s
                JOIN academic_sessions ac ON ac.institution_id=s.institution_id
                " . ($category ? "JOIN grading_categories c ON c.scheme_id=s.id" : "") . "
                WHERE s.institution_id=? AND ac.id=? AND " . ($category ? 'c.id' : 's.id') . "=? AND " . GradingEngine::SESSION_SCOPE);
        } else {
            return true;
        }
        $stmt->bind_param('iii', $tenant, $session, $id);
        $stmt->execute();
        $allowed = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $allowed;
    }

    public static function createGradingScheme(mysqli $conn, int $institution_id, string $name, int $user_id, ?int $sessionId = null): array {
        if (empty(trim($name))) return ['status' => 'error', 'message' => 'Scheme name is required.'];
        
        if ($sessionId === null) return self::insertScheme($conn, $institution_id, $name, $user_id);
        if (!$conn->begin_transaction()) return ['status'=>'error', 'message'=>'Could not start grading setup.'];
        try {
            $result = self::insertScheme($conn, $institution_id, $name, $user_id);
            if ($result['status'] !== 'success') {
                $conn->rollback();
                return $result;
            }
            $map = $conn->prepare("INSERT INTO grading_scheme_assignments (scheme_id, academic_session_id)
                SELECT ?, id FROM academic_sessions WHERE id=? AND institution_id=?");
            $map->bind_param('iii', $result['id'], $sessionId, $institution_id);
            $map->execute();
            $bound = $map->affected_rows === 1;
            $map->close();
            if (!$bound || !$conn->commit()) throw new RuntimeException('Session binding failed.');
            return $result;
        } catch (Throwable $error) {
            $conn->rollback();
            return ['status'=>'error', 'message'=>'Could not save the scheme for this academic session.'];
        }
    }

    private static function insertScheme(mysqli $conn, int $institution_id, string $name, int $user_id): array {
        $stmt = $conn->prepare("INSERT INTO grading_schemes (institution_id, name, status, created_by) VALUES (?, ?, 'Draft', ?)");
        $stmt->bind_param("isi", $institution_id, $name, $user_id);
        if ($stmt->execute()) {
            $id = $conn->insert_id;
            $stmt->close();
            require_once __DIR__ . '/AuditEventService.php';
            (new AuditEventService($conn))->record([
                'institution_id' => $institution_id,
                'actor_user_id' => $user_id > 0 ? $user_id : null,
                'action_code' => 'GRADING_SCHEME_CREATED',
                'module' => 'exam',
                'target_type' => 'grading_scheme',
                'target_id' => (string)$id,
                'target_label' => $name,
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => "Created grading scheme '{$name}'",
                'details' => "Grading scheme created with ID {$id}.",
                'metadata' => ['scheme_id' => $id, 'scheme_name' => $name],
            ]);
            return ['status' => 'success', 'message' => 'Grading scheme created.', 'id' => $id];
        }
        return ['status' => 'error', 'message' => 'Database error: ' . $conn->error];
    }
    
    public static function updateGradingSchemeStatus(mysqli $conn, int $institution_id, int $scheme_id, string $status, int $user_id = 0): array {
        $allowed = ['Draft', 'Active', 'Archived'];
        if (!in_array($status, $allowed)) return ['status' => 'error', 'message' => 'Invalid status.'];
        
        // Validation: If Activating, check if total weight is exactly 100%
        if ($status === 'Active') {
            $stmt = $conn->prepare("
                SELECT SUM(c.weight_percentage) as total
                FROM grading_categories c
                JOIN grading_schemes s ON c.scheme_id = s.id
                WHERE c.scheme_id = ? AND s.institution_id = ?
            ");
            $stmt->bind_param("ii", $scheme_id, $institution_id);
            $stmt->execute();
            $total = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
            $stmt->close();
            if (floatval($total) !== 100.00) {
                return ['status' => 'error', 'message' => 'Total weight of categories must equal exactly 100% to activate. Currently at ' . floatval($total) . '%'];
            }
        }
        
        $stmt = $conn->prepare("UPDATE grading_schemes SET status = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("sii", $status, $scheme_id, $institution_id);
        if ($stmt->execute()) {
            $stmt->close();
            require_once __DIR__ . '/AuditEventService.php';
            (new AuditEventService($conn))->record([
                'institution_id' => $institution_id,
                'actor_user_id' => $user_id > 0 ? $user_id : null,
                'action_code' => 'GRADING_SCHEME_STATUS_UPDATED',
                'module' => 'exam',
                'target_type' => 'grading_scheme',
                'target_id' => (string)$scheme_id,
                'target_label' => 'Grading Scheme #' . $scheme_id,
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => "Updated grading scheme #{$scheme_id} status to {$status}",
                'details' => "Grading scheme #{$scheme_id} status set to {$status}.",
                'metadata' => ['scheme_id' => $scheme_id, 'status' => $status],
            ]);
            return ['status' => 'success', 'message' => 'Status updated to ' . $status];
        }
        return ['status' => 'error', 'message' => 'Database error.'];
    }

    public static function deleteScheme(mysqli $conn, int $institution_id, int $scheme_id, int $user_id): array {
        $stmt = $conn->prepare("SELECT s.name, s.status,
                                      (SELECT COUNT(*) FROM grading_categories c WHERE c.scheme_id = s.id) AS category_count
                               FROM grading_schemes s
                               WHERE s.id = ? AND s.institution_id = ?");
        $stmt->bind_param('ii', $scheme_id, $institution_id);
        $stmt->execute();
        $scheme = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$scheme) return ['status' => 'error', 'message' => 'Grading scheme not found.'];
        if (!in_array($scheme['status'], ['Draft', 'Archived'], true)) return ['status' => 'error', 'message' => 'Archive this scheme first, then remove its unused categories.'];
        if ((int)$scheme['category_count'] > 0) return ['status' => 'error', 'message' => 'Remove this scheme’s unused categories first, then remove the empty scheme.'];

        $conn->begin_transaction();
        try {
            $delete = $conn->prepare("DELETE FROM grading_schemes WHERE id = ? AND institution_id = ? AND status IN ('Draft', 'Archived')");
            $delete->bind_param('ii', $scheme_id, $institution_id);
            if (!$delete->execute() || $delete->affected_rows !== 1) throw new RuntimeException('Scheme removal failed.');
            $delete->close();

            require_once __DIR__ . '/AuditEventService.php';
            $audited = (new AuditEventService($conn))->record([
                'institution_id' => $institution_id,
                'actor_user_id' => $user_id > 0 ? $user_id : null,
                'action_code' => 'GRADING_SCHEME_DELETED',
                'module' => 'exam',
                'target_type' => 'grading_scheme',
                'target_id' => (string)$scheme_id,
                'target_label' => (string)$scheme['name'],
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'operational',
                'summary' => "Removed empty grading scheme '{$scheme['name']}'",
                'details' => "Empty {$scheme['status']} grading scheme #{$scheme_id} was removed.",
                'metadata' => ['scheme_id' => $scheme_id, 'status' => $scheme['status']],
            ]);
            if (!$audited) throw new RuntimeException('Scheme removal could not be audited.');
            $conn->commit();
            return ['status' => 'success', 'message' => 'Grading scheme removed.'];
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Grading scheme removal failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The grading scheme could not be removed safely.'];
        }
    }
    
    public static function getCategories(mysqli $conn, int $institution_id, int $scheme_id): array {
        $categories = [];
        $stmt = $conn->prepare("
            SELECT c.*
            FROM grading_categories c
            JOIN grading_schemes s ON c.scheme_id = s.id
            WHERE c.scheme_id = ? AND s.institution_id = ?
            ORDER BY c.id ASC
        ");
        $stmt->bind_param("ii", $scheme_id, $institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $categories[] = $row;
        }
        $stmt->close();
        return $categories;
    }
    
    public static function addCategory(mysqli $conn, int $institution_id, int $scheme_id, string $name, float $weight, string $aggMethod, int $user_id = 0): array {
        if (empty($name) || $weight <= 0 || $weight > 100) {
            return ['status' => 'error', 'message' => 'Valid category name and weight are required.'];
        }
        if (!in_array($aggMethod, ['Simple Average', 'Marks-Weighted Average'], true)) {
            return ['status' => 'error', 'message' => 'Invalid aggregation method.'];
        }

        // Must check if scheme is active or locked
        $check = $conn->prepare("SELECT status FROM grading_schemes WHERE id = ? AND institution_id = ?");
        $check->bind_param("ii", $scheme_id, $institution_id);
        $check->execute();
        $row = $check->get_result()->fetch_assoc();
        $status = $row['status'] ?? '';
        $check->close();

        if (!$row) {
            return ['status' => 'error', 'message' => 'Grading scheme not found.'];
        }
        
        if ($status !== 'Draft') {
            return ['status' => 'error', 'message' => 'Categories can only be modified while the scheme is in Draft status.'];
        }
        
        $stmt = $conn->prepare("INSERT INTO grading_categories (scheme_id, name, weight_percentage, aggregation_method) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isds", $scheme_id, $name, $weight, $aggMethod);
        if ($stmt->execute()) {
            $catId = $conn->insert_id;
            $stmt->close();
            require_once __DIR__ . '/AuditEventService.php';
            (new AuditEventService($conn))->record([
                'institution_id' => $institution_id,
                'actor_user_id' => $user_id > 0 ? $user_id : null,
                'action_code' => 'GRADING_CATEGORY_CREATED',
                'module' => 'exam',
                'target_type' => 'grading_category',
                'target_id' => (string)$catId,
                'target_label' => $name,
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => "Added grading category '{$name}' ({$weight}%)",
                'details' => "Category '{$name}' added to scheme #{$scheme_id}. Weight: {$weight}%, Method: {$aggMethod}.",
                'metadata' => [
                    'scheme_id' => $scheme_id,
                    'category_id' => $catId,
                    'category_name' => $name,
                    'weight' => $weight,
                    'agg_method' => $aggMethod,
                ],
            ]);
            return ['status' => 'success', 'message' => 'Category added.'];
        }
        return ['status' => 'error', 'message' => 'Database error.'];
    }

    public static function deleteCategory(mysqli $conn, int $institution_id, int $category_id, int $user_id = 0): array {
        $check = $conn->prepare("
            SELECT COUNT(*) as c
            FROM assessment_events e
            JOIN grading_categories c ON e.category_id = c.id
            JOIN grading_schemes s ON c.scheme_id = s.id
            WHERE e.category_id = ? AND s.institution_id = ?
        ");
        $check->bind_param("ii", $category_id, $institution_id);
        $check->execute();
        $count = (int)($check->get_result()->fetch_assoc()['c'] ?? 0);
        $check->close();

        if ($count > 0) {
            return ['status' => 'error', 'message' => 'Cannot delete this category. It is referenced by ' . $count . ' assessment events.'];
        }

        $stmt = $conn->prepare("
            SELECT s.id AS scheme_id, s.status
            FROM grading_schemes s
            JOIN grading_categories c ON c.scheme_id = s.id
            WHERE c.id = ? AND s.institution_id = ?
        ");
        $stmt->bind_param("ii", $category_id, $institution_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return ['status' => 'error', 'message' => 'Category not found.'];
        }
        if (!in_array($row['status'], ['Draft', 'Archived'], true)) {
            return ['status' => 'error', 'message' => 'Archive the active scheme before removing categories.'];
        }
        $stmt = $conn->prepare("
            DELETE c
            FROM grading_categories c
            JOIN grading_schemes s ON c.scheme_id = s.id
            WHERE c.id = ? AND s.institution_id = ?
        ");
        $stmt->bind_param("ii", $category_id, $institution_id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $stmt->close();
            require_once __DIR__ . '/AuditEventService.php';
            (new AuditEventService($conn))->record([
                'institution_id' => $institution_id,
                'actor_user_id' => $user_id > 0 ? $user_id : null,
                'action_code' => 'GRADING_CATEGORY_DELETED',
                'module' => 'exam',
                'target_type' => 'grading_category',
                'target_id' => (string)$category_id,
                'target_label' => 'Category #' . $category_id,
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'operational',
                'summary' => "Deleted grading category #{$category_id}",
                'details' => "Grading category #{$category_id} deleted from scheme #{$row['scheme_id']}.",
                'metadata' => ['category_id' => $category_id, 'scheme_id' => $row['scheme_id'] ?? null],
            ]);
            return ['status' => 'success', 'message' => 'Category deleted.'];
        }
        $stmt->close();
        return ['status' => 'error', 'message' => 'Database error.'];
    }

    public static function getAssessmentEvents(mysqli $conn, int $institution_id, int $session_id): array {
        $events = [];
        $q = "SELECT e.*, c.name as category_name, s.name as scheme_name,
                     (SELECT COUNT(*) FROM quizzes q WHERE q.assessment_event_id = e.id AND q.institution_id = e.institution_id) AS quiz_links,
                     (SELECT COUNT(*) FROM homework h WHERE h.assessment_event_id = e.id AND h.institution_id = e.institution_id) AS homework_links
              FROM assessment_events e 
              JOIN grading_categories c ON e.category_id = c.id
              JOIN grading_schemes s ON c.scheme_id = s.id
              WHERE e.institution_id = ? AND e.academic_session_id = ? AND e.source_type = 'manual'
              ORDER BY e.created_at DESC";
        $stmt = $conn->prepare($q);
        $stmt->bind_param("ii", $institution_id, $session_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $events[] = $row;
        }
        $stmt->close();
        return $events;
    }

    public static function deleteAssessmentEvent(mysqli $conn, int $institution_id, int $event_id, int $user_id): array {
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT e.title,
                                          (SELECT COUNT(*) FROM performance p WHERE p.assessment_event_id = e.id AND p.institution_id = e.institution_id) AS record_count,
                                          (SELECT COUNT(*) FROM quizzes q WHERE q.assessment_event_id = e.id AND q.institution_id = e.institution_id) AS quiz_links,
                                          (SELECT COUNT(*) FROM homework h WHERE h.assessment_event_id = e.id AND h.institution_id = e.institution_id) AS homework_links
                                   FROM assessment_events e
                                   WHERE e.id = ? AND e.institution_id = ? AND e.source_type = 'manual'
                                   FOR UPDATE");
            $stmt->bind_param('ii', $event_id, $institution_id);
            $stmt->execute();
            $event = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$event) throw new InvalidArgumentException('Manual exam not found.');
            if ((int)$event['record_count'] > 0 || (int)$event['quiz_links'] > 0 || (int)$event['homework_links'] > 0) {
                throw new InvalidArgumentException('This manual exam already has marks or linked work, so it cannot be removed.');
            }

            $delete = $conn->prepare("DELETE FROM assessment_events WHERE id = ? AND institution_id = ? AND source_type = 'manual'");
            $delete->bind_param('ii', $event_id, $institution_id);
            if (!$delete->execute() || $delete->affected_rows !== 1) throw new RuntimeException('Manual exam removal failed.');
            $delete->close();

            require_once __DIR__ . '/AuditEventService.php';
            $audited = (new AuditEventService($conn))->record([
                'institution_id' => $institution_id,
                'actor_user_id' => $user_id > 0 ? $user_id : null,
                'action_code' => 'ASSESSMENT_EVENT_DELETED',
                'module' => 'exam',
                'target_type' => 'assessment_event',
                'target_id' => (string)$event_id,
                'target_label' => (string)$event['title'],
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'operational',
                'summary' => "Removed unused manual exam '{$event['title']}'",
                'details' => "Unused manual exam #{$event_id} was removed.",
                'metadata' => ['event_id' => $event_id],
            ]);
            if (!$audited) throw new RuntimeException('Manual exam removal could not be audited.');
            $conn->commit();
            return ['status' => 'success', 'message' => 'Unused manual exam removed.'];
        } catch (InvalidArgumentException $e) {
            $conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Assessment event removal failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The manual exam could not be removed safely.'];
        }
    }

    public static function getAssessmentEventsWithCounts(mysqli $conn, int $institution_id, int $session_id): array {
        $events = self::getAssessmentEvents($conn, $institution_id, $session_id);
        if (empty($events)) return $events;

        $ids = array_map('intval', array_column($events, 'id'));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids)) . 'i';
        $params = array_merge($ids, [$institution_id]);
        $counts = [];

        $stmt = $conn->prepare("SELECT assessment_event_id, COUNT(*) as c FROM performance WHERE assessment_event_id IN ($placeholders) AND institution_id = ? GROUP BY assessment_event_id");
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $counts[(int)$row['assessment_event_id']] = (int)$row['c'];
            }
            $stmt->close();
        }

        foreach ($events as &$event) {
            $event['records_count'] = $counts[(int)$event['id']] ?? 0;
        }
        unset($event);
        return $events;
    }

    public static function createAssessmentEvent(mysqli $conn, int $institution_id, int $category_id, string $title, int $session_id, ?int $subject_id, float $max_marks, string $date, int $user_id): array {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 255 || $max_marks <= 0 || $max_marks > 9999.99) {
            return ['status' => 'error', 'message' => 'Title and a valid Maximum Marks (>0) are required.'];
        }
        if ($subject_id === null || $subject_id <= 0) {
            return ['status' => 'error', 'message' => 'A subject is required for an assessment event.'];
        }
        $dateValue = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dateValue || $dateValue->format('Y-m-d') !== $date) {
            return ['status' => 'error', 'message' => 'Invalid assessment date.'];
        }

        $sessionStmt = $conn->prepare('SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?');
        $sessionStmt->bind_param('ii', $session_id, $institution_id);
        $sessionStmt->execute();
        $sessionFound = (bool)$sessionStmt->get_result()->fetch_assoc();
        $sessionStmt->close();
        if (!$sessionFound) {
            return ['status' => 'error', 'message' => 'Academic session not found.'];
        }

        $subjectStmt = $conn->prepare('SELECT id FROM subjects WHERE id = ? AND institution_id = ? AND COALESCE(is_archived, 0) = 0');
        $subjectStmt->bind_param('ii', $subject_id, $institution_id);
        $subjectStmt->execute();
        $subjectFound = (bool)$subjectStmt->get_result()->fetch_assoc();
        $subjectStmt->close();
        if (!$subjectFound) {
            return ['status' => 'error', 'message' => 'Subject not found.'];
        }

        $stmt = $conn->prepare("
            SELECT s.status
            FROM grading_schemes s
            JOIN grading_categories c ON c.scheme_id = s.id
            JOIN academic_sessions ac ON ac.institution_id=s.institution_id AND ac.id=?
            WHERE c.id = ? AND s.institution_id = ? AND " . GradingEngine::SESSION_SCOPE);
        $stmt->bind_param("iii", $session_id, $category_id, $institution_id);
        $stmt->execute();
        $status = $stmt->get_result()->fetch_assoc()['status'] ?? '';
        $stmt->close();

        if ($status !== 'Active') {
            return ['status' => 'error', 'message' => 'Cannot create an event. The grading scheme is not Active.'];
        }

        if ($user_id<=0 || !$conn->begin_transaction()) {
            return ['status'=>'error','message'=>'A staff account and a transaction are required.'];
        }
        try {
            $stmt = $conn->prepare("INSERT INTO assessment_events (institution_id, category_id, title, academic_session_id, subject_id, max_marks, date_conducted, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', ?)");
            $stmt->bind_param("iisiidsi", $institution_id, $category_id, $title, $session_id, $subject_id, $max_marks, $date, $user_id);
            if (!$stmt->execute()) throw new RuntimeException('Assessment insert failed.');
            $eventId = $conn->insert_id;
            $stmt->close();
            require_once __DIR__ . '/AuditEventService.php';
            $audited = (new AuditEventService($conn))->record([
                'institution_id' => $institution_id,
                'actor_user_id' => $user_id > 0 ? $user_id : null,
                'action_code' => 'ASSESSMENT_EVENT_CREATED',
                'module' => 'exam',
                'target_type' => 'assessment_event',
                'target_id' => (string)$eventId,
                'target_label' => $title,
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'critical',
                'summary' => "Created assessment event '{$title}'",
                'details' => "Assessment event created. Subject ID: {$subject_id}, Max marks: {$max_marks}, Date: {$date}.",
                'metadata' => [
                    'event_id' => $eventId,
                    'category_id' => $category_id,
                    'subject_id' => $subject_id,
                    'max_marks' => $max_marks,
                    'date' => $date,
                ],
            ]);
            if (!$audited || !$conn->commit()) throw new RuntimeException('Assessment audit or commit failed.');
            return ['status' => 'success', 'message' => 'Assessment Event created.'];
        } catch (Throwable $error) {
            $conn->rollback();
            return ['status'=>'error','message'=>'Could not save the assessment and its audit record.'];
        }
    }
}
