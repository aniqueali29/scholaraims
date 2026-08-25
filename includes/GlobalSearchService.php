<?php
/**
 * ScholarAIMS Global Real-time Search Service Layer
 * Centralizes NLP-lite Intent Detection, Navigation Catalog, Technology Isolation,
 * and Multi-Domain Database Search Queries (Students, Staff, Invoices, SMS Queue).
 */

class GlobalSearchService {

    /**
     * Main search orchestrator
     */
    public static function search(
        mysqli $conn,
        int $instId,
        int $userId,
        string $role,
        ?int $activeSessionId,
        string $rawQuery,
        array $institution
    ): array {
        $user_role = strtolower($role ?: 'staff');
        $restricted_roles = ['teacher', 'staff', 'hod', 'coordinator'];
        $is_restricted = in_array($user_role, $restricted_roles, true);

        $is_admin_role = in_array($role, ['super_admin', 'owner', 'institution_admin', 'admin'], true);
        $can_search_students = $is_admin_role || self::canAny(['students', 'attendance', 'performance', 'finance', 'fee_invoices', 'announcements', 'sms_monitoring']);
        $can_search_staff = $is_admin_role || self::canAny(['staff_management']);
        $can_search_finance = $is_admin_role || self::canAny(['finance', 'fee_invoices']);
        $can_search_sms = $is_admin_role || self::canAny(['announcements', 'sms_monitoring']);

        if (!$can_search_students && !$can_search_staff && !$can_search_finance && !$can_search_sms) {
            return [];
        }

        // Fetch assigned technologies for technology isolation
        $user_tech_ids = self::getUserTechnologyIds($conn, $userId, $instId);

        // 1. Smart Intent Detection (NLP-lite)
        $intentData = self::detectIntent($rawQuery);
        $intent = $intentData['intent'];
        $searchTerm = $intentData['searchTerm'];
        $dataIntent = ($intent === 'communication' && !isModuleEnabled('communication_logs', $institution)) ? null : $intent;

        $results = [];

        // 2. Static Module Dictionary Search
        if (!$intent || $intent === 'module') {
            $moduleResults = self::searchModules($searchTerm, $is_admin_role, $institution);
            if (!empty($moduleResults)) {
                $results = array_merge($results, $moduleResults);
            }
        }

        // 3. Dynamic Data Search
        // A. Students Search
        if ($can_search_students) {
            $studentResults = self::searchStudents($conn, $instId, $activeSessionId, $searchTerm, $dataIntent, $is_restricted, $user_tech_ids);
            if (!empty($studentResults)) {
                $results = array_merge($results, $studentResults);
            }
        }

        // B. Staff Search
        if ($can_search_staff) {
            $staffResults = self::searchStaff($conn, $instId, $searchTerm, $dataIntent, $is_restricted, $user_tech_ids);
            if (!empty($staffResults)) {
                $results = array_merge($results, $staffResults);
            }
        }

        // C. Invoices Search
        if ($can_search_finance && isModuleEnabled('finance', $institution) && (!$intent || $intent === 'fee')) {
            $invoiceResults = self::searchInvoices($conn, $instId, $activeSessionId, $searchTerm, $is_restricted, $user_tech_ids);
            if (!empty($invoiceResults)) {
                $results = array_merge($results, $invoiceResults);
            }
        }

        // D. SMS Messages Search
        if ($can_search_sms && isModuleEnabled('communication_logs', $institution)) {
            $smsResults = self::searchSms($conn, $instId, $searchTerm);
            if (!empty($smsResults)) {
                $results = array_merge($results, $smsResults);
            }
        }

        return $results;
    }

    /**
     * Check if current user has any of the given permissions
     */
    public static function canAny(array $permissions): bool {
        foreach ($permissions as $permission) {
            if (checkPermission($permission)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Resolve assigned technology IDs for restricted roles
     */
    public static function getUserTechnologyIds(mysqli $conn, int $userId, int $instId): array {
        $user_tech_ids = [];
        if ($userId > 0) {
            $stmt = $conn->prepare("SELECT ut.technology_id FROM user_technologies ut JOIN users u ON ut.user_id = u.id JOIN technologies t ON ut.technology_id = t.id JOIN departments d ON t.dept_id = d.id WHERE ut.user_id = ? AND u.institution_id = ? AND d.institution_id = ?");
            if ($stmt) {
                $stmt->bind_param("iii", $userId, $instId, $instId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($ut_row = $res->fetch_assoc()) {
                    $user_tech_ids[] = intval($ut_row['technology_id']);
                }
                $stmt->close();
            }
        }

        // Fallback to session tech if pivot is empty (legacy support)
        if (empty($user_tech_ids) && isset($_SESSION['technology_id']) && (int)$_SESSION['technology_id'] > 0) {
            $user_tech_ids[] = intval($_SESSION['technology_id']);
        }

        return $user_tech_ids;
    }

    /**
     * Detect search intent from query string (NLP-lite)
     */
    public static function detectIntent(string $rawQuery): array {
        $intent = null;
        $searchTerm = $rawQuery;
        $words = explode(' ', strtolower($rawQuery));
        $intentKeys = [
            'fee' => ['fees', 'fee', 'invoice', 'pay', 'billing', 'challan'],
            'attendance' => ['attendance', 'absent', 'present', 'att'],
            'performance' => ['performance', 'marks', 'grades', 'result', 'report'],
            'profile' => ['profile', 'details', 'about', 'student'],
            'communication' => ['sms', 'message', 'text', 'whatsapp', 'email', 'mail', 'logs', 'communication', 'alert']
        ];

        foreach ($intentKeys as $key => $synonyms) {
            foreach ($synonyms as $syn) {
                if (in_array($syn, $words, true)) {
                    $intent = $key;
                    $searchTerm = trim(str_ireplace($syn, '', $rawQuery));
                    break 2;
                }
            }
        }

        return [
            'intent' => $intent,
            'searchTerm' => $searchTerm !== '' ? $searchTerm : $rawQuery
        ];
    }

    /**
     * System module catalog dictionary
     */
    public static function getModules(): array {
        return [
            ['key' => 'students', 'title' => 'Student Management', 'url' => 'students.php', 'icon' => 'ti ti-users', 'tags' => 'admissions registration students list profiles', 'permissions' => ['students']],
            ['key' => 'attendance', 'title' => 'Attendance Dashboard', 'url' => 'attendance.php', 'icon' => 'ti ti-calendar-time', 'tags' => 'mark attendance daily logs history reports records', 'permissions' => ['attendance']],
            ['key' => 'performance', 'title' => 'Performance Analytics', 'url' => 'performance.php', 'icon' => 'ti ti-chart-bar', 'tags' => 'reports grades metrics marks result exam', 'permissions' => ['performance']],
            ['key' => 'finance', 'title' => 'Fee Structures & Expenses', 'url' => 'fees.php', 'icon' => 'ti ti-cash', 'tags' => 'structures payments accounting finance expenses', 'permissions' => ['finance']],
            ['key' => 'fee_invoices', 'title' => 'Fee Invoices & Payments', 'url' => 'fee_invoices.php', 'icon' => 'ti ti-file-invoice', 'tags' => 'invoices payments challan billing finance accounting collect', 'permissions' => ['fee_invoices']],
            ['key' => 'academics', 'title' => 'Homework & Academics', 'url' => 'homework.php', 'icon' => 'ti ti-notebook', 'tags' => 'assignments tasks academics study notes', 'permissions' => ['homework']],
            ['key' => 'academics', 'title' => 'Quizzes & Online Exams', 'url' => 'quizzes.php', 'icon' => 'ti ti-clipboard-text', 'tags' => 'tests examinations academics paper mcqs', 'permissions' => ['quizzes']],
            ['key' => 'registration', 'title' => 'Online Registration Builder', 'url' => 'registration_builder.php', 'icon' => 'ti ti-user-plus', 'tags' => 'forms setup admissions online', 'permissions' => ['registration_form']],
            ['key' => 'builder', 'title' => 'ID & Admit Cards', 'url' => 'admit_card_builder.php', 'icon' => 'ti ti-id-badge', 'tags' => 'exams roll number identity badges cards identity admin', 'permissions' => ['admit_card_builder', 'id_card_builder']],
            ['key' => 'builder', 'title' => 'Bulk QR Generator', 'url' => 'qr_generator.php', 'icon' => 'ti ti-qrcode', 'tags' => 'bulk qr generator scan attendance cards admission students', 'permissions' => ['qr_generator']],
            ['key' => 'communication', 'title' => 'School Announcements', 'url' => 'announcements.php', 'icon' => 'ti ti-speakerphone', 'tags' => 'broadcast notice news general communication', 'permissions' => ['announcements']],
            ['key' => 'communication_logs', 'title' => 'Communication Logs', 'url' => 'sms_report.php', 'icon' => 'ti ti-message-dots', 'tags' => 'sms email message logs communication history reports', 'permissions' => ['announcements', 'sms_monitoring']],
            ['key' => 'email_center', 'title' => 'Email Center', 'url' => 'email_center.php', 'icon' => 'ti ti-mail-cog', 'tags' => 'email smtp mail logs queue templates delivery communication', 'permissions' => ['institution_profile']],
            ['key' => 'sms_monitoring', 'title' => 'SMS Monitor', 'url' => 'sms_debug.php', 'icon' => 'ti ti-message-report', 'tags' => 'sms monitoring queue diagnostics gateway delivery', 'permissions' => ['sms_monitoring']],
            ['key' => 'timetable', 'title' => 'Schedules & Timetables', 'url' => 'timetables.php', 'icon' => 'ti ti-calendar', 'tags' => 'slots schedule periods timing classes', 'permissions' => ['timetable', 'subjects']],
            ['key' => 'core_setup', 'title' => 'School Structure (Subjects/Classes)', 'url' => 'departments.php', 'icon' => 'ti ti-settings', 'tags' => 'setup organization departments classes sections subjects', 'permissions' => ['departments', 'manage_classes', 'subjects']],
            ['key' => 'staff_management', 'title' => 'Staff & User Management', 'url' => 'settings/staff_management.php', 'icon' => 'ti ti-users-group', 'tags' => 'teachers employees users password access permissions', 'permissions' => ['staff_management']],
        ];
    }

    /**
     * Search static module dictionary
     */
    public static function searchModules(string $searchTerm, bool $isAdminRole, array $institution): array {
        $results = [];
        $modules = self::getModules();

        foreach ($modules as $mod) {
            if (!$isAdminRole && !self::canAny($mod['permissions'])) {
                continue;
            }

            if (!in_array($mod['key'], ['staff_management', 'institution_profile', 'students', 'module_management', 'fee_invoices'], true) && !isModuleEnabled($mod['key'], $institution)) {
                continue;
            }

            $searchText = $mod['title'] . ' ' . $mod['tags'];
            if (stripos($searchText, $searchTerm) !== false) {
                $results[] = [
                    'id'    => $mod['url'],
                    'type'  => 'module',
                    'title' => $mod['title'],
                    'url'   => $mod['url'],
                    'icon'  => $mod['icon'],
                    'meta'  => 'Quick Access'
                ];
            }
        }
        return $results;
    }

    /**
     * Search students with intent and technology isolation
     */
    public static function searchStudents(
        mysqli $conn,
        int $instId,
        ?int $activeSessionId,
        string $searchTerm,
        ?string $intent,
        bool $isRestricted,
        array $userTechIds
    ): array {
        $results = [];
        $q = "%$searchTerm%";

        $sql = "SELECT id, name, roll_no, class_name, section, parent_phone, email FROM students WHERE (name LIKE ? OR roll_no LIKE ? OR parent_phone LIKE ? OR email LIKE ?) AND institution_id = ?";
        $params = [$q, $q, $q, $q, $instId];
        $types = "ssssi";

        if ($activeSessionId && $activeSessionId > 0) {
            $sql .= " AND session_id = ?";
            $params[] = $activeSessionId;
            $types .= "i";
        }

        if ($isRestricted && !empty($userTechIds)) {
            $userTechIds = array_values(array_filter(array_map('intval', $userTechIds), static fn($id) => $id > 0));
            if (!empty($userTechIds)) {
                $placeholders = implode(',', array_fill(0, count($userTechIds), '?'));
                $sql .= " AND technology_id IN ($placeholders)";
                $types .= str_repeat('i', count($userTechIds));
                array_push($params, ...$userTechIds);
            } else {
                $sql .= " AND 1 = 0";
            }
        } elseif ($isRestricted) {
            $sql .= " AND 1 = 0";
        }

        $sql .= " LIMIT 8";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $title = $row['name'];
                $url = 'student_performance_view.php?student_id=' . $row['id'];
                $icon = 'ti ti-school';
                $typeText = 'STUDENT';
                $meta = "Roll: " . $row['roll_no'] . " | " . $row['class_name'] . " (" . $row['section'] . ")";
                if (!empty($row['parent_phone'])) $meta .= " | Ph: " . $row['parent_phone'];
                if (!empty($row['email'])) $meta .= " | Email: " . $row['email'];

                if ($intent === 'fee') {
                    $title = "Collect Fee: " . $row['name'];
                    $url = 'fee_invoices.php?q_inv=' . urlencode($row['roll_no']);
                    $icon = 'ti ti-currency-dollar';
                    $typeText = 'ACTION';
                } elseif ($intent === 'attendance') {
                    $title = "Attendance: " . $row['name'];
                    $url = 'attendance_records.php?q_student_id=' . $row['id'];
                    $icon = 'ti ti-calendar-event';
                    $typeText = 'ACTION';
                } elseif ($intent === 'communication' || (preg_match('/^\+?\d+$/', $searchTerm) && stripos($row['parent_phone'] ?? '', $searchTerm) !== false)) {
                    $title = "Communication History: " . $row['name'];
                    $url = 'sms_report.php?student_id=' . $row['id'];
                    $icon = 'ti ti-message-2-share';
                    $typeText = 'COMMUNICATION LOGS';
                }

                $results[] = [
                    'id'         => $row['id'],
                    'student_id' => $row['id'],
                    'type'       => strtolower($typeText),
                    'title'      => $title,
                    'url'        => $url,
                    'icon'       => $icon,
                    'meta'       => $meta,
                    'phone'      => $row['parent_phone'] ?? '',
                    'email'      => $row['email'] ?? ''
                ];
            }
            $stmt->close();
        }

        return $results;
    }

    /**
     * Search staff with technology isolation & phone lookup
     */
    public static function searchStaff(
        mysqli $conn,
        int $instId,
        string $searchTerm,
        ?string $intent,
        bool $isRestricted,
        array $userTechIds
    ): array {
        $results = [];
        $q = "%$searchTerm%";

        $sql = "SELECT id, name, username, phone, role, email FROM users WHERE institution_id = ? AND (name LIKE ? OR username LIKE ? OR phone LIKE ? OR email LIKE ?) AND role != 'student'";
        $params = [$instId, $q, $q, $q, $q];
        $types = "issss";

        if ($isRestricted && !empty($userTechIds)) {
            $userTechIds = array_values(array_filter(array_map('intval', $userTechIds), static fn($id) => $id > 0));
            if (!empty($userTechIds)) {
                $placeholders = implode(',', array_fill(0, count($userTechIds), '?'));
                $sql .= " AND (technology_id IN ($placeholders) OR role IN ('super_admin', 'owner', 'institution_admin'))";
                $types .= str_repeat('i', count($userTechIds));
                array_push($params, ...$userTechIds);
            } else {
                $sql .= " AND 1 = 0";
            }
        } elseif ($isRestricted) {
            $sql .= " AND 1 = 0";
        }

        $sql .= " LIMIT 5";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $icon = 'ti ti-user-star';
                if ($row['role'] === 'teacher') $icon = 'ti ti-presentation';

                $typeText = 'STAFF';
                $title = $row['name'];
                $url = 'settings/staff_profile.php?id=' . $row['id'];
                $meta = ucfirst($row['role']) . " | @" . $row['username'];
                if (!empty($row['phone'])) $meta .= " | Ph: " . $row['phone'];
                if (!empty($row['email'])) $meta .= " | Email: " . $row['email'];

                if ($intent === 'communication' || (preg_match('/^\+?\d+$/', $searchTerm) && stripos($row['phone'] ?? '', $searchTerm) !== false) || (strpos($searchTerm, '@') !== false && stripos($row['email'] ?? '', $searchTerm) !== false)) {
                    $title = "Communication History: " . $row['name'];
                    $url = !empty($row['phone']) ? 'sms_report.php?phone=' . urlencode($row['phone']) : 'sms_report.php?email=' . urlencode($row['email']);
                    $icon = 'ti ti-message-report';
                    $typeText = 'COMMUNICATION LOGS';
                }

                $results[] = [
                    'id'    => $row['id'],
                    'type'  => strtolower($typeText),
                    'title' => $title,
                    'url'   => $url,
                    'icon'  => $icon,
                    'meta'  => $meta,
                    'email' => $row['email'] ?? ''
                ];
            }
            $stmt->close();
        }

        return $results;
    }

    /**
     * Search fee invoices with session & student scoping
     */
    public static function searchInvoices(
        mysqli $conn,
        int $instId,
        ?int $activeSessionId,
        string $searchTerm,
        bool $isRestricted,
        array $userTechIds
    ): array {
        $results = [];
        $q = "%$searchTerm%";

        $sql = "SELECT i.id, s.name as student_name, i.status FROM fee_invoices i JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id WHERE (s.name LIKE ? OR s.roll_no LIKE ? OR CAST(i.id AS CHAR) LIKE ?) AND i.institution_id = ? AND i.session_id = ?";
        $params = [$q, $q, $q, $instId, (int)$activeSessionId];
        $types = "sssii";

        if ($isRestricted && !empty($userTechIds)) {
            $userTechIds = array_values(array_filter(array_map('intval', $userTechIds), static fn($id) => $id > 0));
            if (!empty($userTechIds)) {
                $placeholders = implode(',', array_fill(0, count($userTechIds), '?'));
                $sql .= " AND s.technology_id IN ($placeholders)";
                $types .= str_repeat('i', count($userTechIds));
                array_push($params, ...$userTechIds);
            } else {
                $sql .= " AND 1 = 0";
            }
        } elseif ($isRestricted) {
            $sql .= " AND 1 = 0";
        }

        $sql .= " LIMIT 5";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $results[] = [
                    'id'    => $row['id'],
                    'type'  => 'invoice',
                    'title' => "Invoice #" . $row['id'],
                    'url'   => 'fee_invoices.php?view_id=' . $row['id'],
                    'icon'  => 'ti ti-receipt-2',
                    'meta'  => "Student: " . $row['student_name'] . " (" . strtoupper($row['status']) . ")"
                ];
            }
            $stmt->close();
        }

        return $results;
    }

    /**
     * Search SMS queue grouped by recipient
     */
    public static function searchSms(mysqli $conn, int $instId, string $searchTerm): array {
        $results = [];
        $q = "%$searchTerm%";

        $stmt = $conn->prepare("
            SELECT s1.id, s1.message, s1.phone_number, s1.student_id, s1.status, s1.created_at,
                   COALESCE(std.name, 'Staff/Guest') as recipient_name
            FROM sms_queue s1
            JOIN (
                SELECT MAX(id) as max_id
                FROM sms_queue
                WHERE institution_id = ? AND message LIKE ?
                GROUP BY COALESCE(student_id, 0), phone_number
            ) s2 ON s1.id = s2.max_id
            LEFT JOIN students std ON s1.student_id = std.id AND std.institution_id = s1.institution_id
            WHERE s1.institution_id = ?
            ORDER BY s1.created_at DESC
            LIMIT 5
        ");

        if ($stmt) {
            $stmt->bind_param("isi", $instId, $q, $instId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $url = "sms_report.php?phone=" . urlencode($row['phone_number']);
                if ((int)$row['student_id'] > 0) {
                    $url = "sms_report.php?student_id=" . (int)$row['student_id'];
                }

                $msgSnippet = mb_substr(strip_tags($row['message']), 0, 40);
                if (mb_strlen($row['message']) > 40) $msgSnippet .= "...";

                $results[] = [
                    'id'    => $row['student_id'] ?: $row['phone_number'],
                    'type'  => 'sms',
                    'title' => $row['recipient_name'],
                    'url'   => $url,
                    'icon'  => 'ti ti-messages',
                    'meta'  => $msgSnippet . " (" . date('d M', strtotime($row['created_at'])) . ")"
                ];
            }
            $stmt->close();
        }

        return $results;
    }
}
