<?php
/**
 * ScholarAIMS Global Real-time Search Service Layer
 * Centralizes NLP-lite Intent Detection, Navigation Catalog, Technology Isolation,
 * and Multi-Domain Database Search Queries (Students, Staff, Invoices, SMS Queue).
 */

require_once __DIR__ . '/StaffService.php';
require_once __DIR__ . '/app_context.php';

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
        $is_restricted = !hasInstitutionWideAcademicScopeForRole($role);

        $can_search_students = self::canAny(['students', 'attendance', 'performance', 'finance', 'fee_invoices', 'announcements', 'communication_logs']);
        $can_view_student_contacts = self::canAny(['students', 'announcements']);
        $can_search_staff = self::canAny(['staff_management', 'communication_logs']);
        $can_search_finance = self::canAny(['fee_invoices', 'fee_invoice_view']);
        $can_search_sms = self::canAny(['communication_logs']);

        if (!$can_search_students && !$can_search_staff && !$can_search_finance && !$can_search_sms) {
            return [];
        }

        // Fetch assigned technologies for technology isolation
        $user_tech_ids = self::getUserTechnologyIds($conn, $userId);

        // 1. Smart Intent Detection (NLP-lite)
        $intentData = self::detectIntent($rawQuery);
        $intent = $intentData['intent'];
        $searchTerm = $intentData['searchTerm'];

        $results = [];

        // 2. Static Module Dictionary Search
        if (!$intent || $intent === 'module') {
            $moduleResults = self::searchModules($searchTerm, $institution);
            if (!empty($moduleResults)) {
                $results = array_merge($results, $moduleResults);
            }
        }

        // 3. Dynamic Data Search
        // A. Students Search
        if ($can_search_students && ($intent !== 'fee' || $can_search_finance)
            && ($intent !== 'attendance' || checkPermission('attendance_records'))) {
            $studentResults = self::searchStudents($conn, $instId, $activeSessionId, $searchTerm, $intent, $is_restricted, $user_tech_ids, $can_view_student_contacts);
            if (!empty($studentResults)) {
                $results = array_merge($results, $studentResults);
            }
        }

        // B. Staff Search
        if ($can_search_staff) {
            $staffResults = self::searchStaff($conn, $instId, $searchTerm, $intent, $is_restricted, $user_tech_ids);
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
        if ($can_search_sms) {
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
    public static function getUserTechnologyIds(mysqli $conn, int $userId): array {
        $user_tech_ids = [];
        if ($userId > 0) {
            $stmt = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $userId);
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
            'communication' => ['sms', 'message', 'text', 'whatsapp', 'logs', 'communication', 'alert']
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
            ['key' => 'students', 'title' => 'Alumni Directory', 'url' => 'alumni.php', 'icon' => 'ti ti-certificate', 'tags' => 'alumni graduates graduation completed passed out direct entry readmission', 'permissions' => ['students']],
            ['key' => 'attendance', 'title' => 'Attendance Dashboard', 'url' => 'attendance.php', 'icon' => 'ti ti-calendar-time', 'tags' => 'mark attendance daily logs history reports records', 'permissions' => ['attendance']],
            ['key' => 'performance', 'title' => 'Performance Analytics', 'url' => 'performance.php', 'icon' => 'ti ti-chart-bar', 'tags' => 'reports grades metrics marks result exam', 'permissions' => ['performance']],
            ['key' => 'finance', 'title' => 'Fee Management', 'url' => 'fees.php', 'icon' => 'ti ti-cash', 'tags' => 'structures payments accounting finance bank scroll', 'permissions' => ['fee_management', 'finance']],
            ['key' => 'finance', 'title' => 'Expense Management', 'url' => 'expense_management.php', 'icon' => 'ti ti-receipt', 'tags' => 'expenses tracker accounting costs spending finance bills', 'permissions' => ['expense_management', 'finance']],
            ['key' => 'fee_invoices', 'title' => 'Fee Invoices & Payments', 'url' => 'fee_invoices.php', 'icon' => 'ti ti-file-invoice', 'tags' => 'invoices payments challan billing finance accounting collect', 'permissions' => ['fee_invoices', 'fee_invoice_view']],
            ['key' => 'academics', 'title' => 'Assignments', 'url' => 'homework.php', 'icon' => 'ti ti-notebook', 'tags' => 'assignments homework academics study notes', 'permissions' => ['homework']],
            ['key' => 'academics', 'title' => 'Quizzes & Online Exams', 'url' => 'quizzes.php', 'icon' => 'ti ti-clipboard-text', 'tags' => 'tests examinations academics paper mcqs', 'permissions' => ['quizzes']],
            ['key' => 'registration', 'title' => 'Online Admission Form Builder', 'url' => 'registration_builder.php', 'icon' => 'ti ti-user-plus', 'tags' => 'forms setup admissions online registration', 'permissions' => ['registration_form']],
            ['key' => 'admit_cards', 'title' => 'Admit Card Designer', 'url' => 'admit_card_builder.php', 'icon' => 'ti ti-id-badge', 'tags' => 'exams roll slips admit cards', 'permissions' => ['admit_card_builder']],
            ['key' => 'id_cards', 'title' => 'Student ID Cards', 'url' => 'id_card_builder.php', 'icon' => 'ti ti-id', 'tags' => 'academic identity badges print', 'permissions' => ['id_card_builder']],
            ['key' => 'core_setup', 'title' => 'Roll Number & Shift', 'url' => 'roll_number_settings.php', 'icon' => 'ti ti-number', 'tags' => 'academic setup settings pattern sequence roll numbers shifts morning evening', 'permissions' => ['roll_number_settings']],
            ['key' => 'qr_generator', 'title' => 'Bulk QR Generator', 'url' => 'qr_generator.php', 'icon' => 'ti ti-qrcode', 'tags' => 'bulk qr generator scan attendance cards admission students', 'permissions' => ['qr_generator']],
            ['key' => 'announcements', 'title' => 'School Announcements', 'url' => 'announcements.php', 'icon' => 'ti ti-speakerphone', 'tags' => 'broadcast notice news general communication', 'permissions' => ['announcements']],
            ['key' => 'email_center', 'title' => 'Email Center', 'url' => 'email_center.php', 'icon' => 'ti ti-mail-cog', 'tags' => 'email smtp mail logs queue templates delivery communication', 'permissions' => ['email_administration']],
            ['key' => 'timetable', 'title' => 'Schedules & Timetables', 'url' => 'timetables.php', 'icon' => 'ti ti-calendar', 'tags' => 'slots schedule periods timing classes', 'permissions' => ['timetable']],
            ['key' => 'core_setup', 'title' => 'Programs', 'url' => 'departments.php', 'icon' => 'ti ti-settings', 'tags' => 'setup organization departments', 'permissions' => ['departments']],
            ['key' => 'core_setup', 'title' => 'Classes & Sections', 'url' => 'manage_classes.php', 'icon' => 'ti ti-folders', 'tags' => 'setup classes sections', 'permissions' => ['manage_classes']],
            ['key' => 'core_setup', 'title' => 'Subjects', 'url' => 'subjects.php', 'icon' => 'ti ti-books', 'tags' => 'setup subjects', 'permissions' => ['subjects']],
            ['key' => 'staff_management', 'title' => 'Staff & User Management', 'url' => 'settings/staff_management.php', 'icon' => 'ti ti-users-group', 'tags' => 'teachers employees users password access permissions', 'permissions' => ['staff_management']],
        ];
    }

    /**
     * Search static module dictionary
     */
    public static function searchModules(string $searchTerm, array $institution): array {
        $results = [];
        $modules = self::getModules();

        foreach ($modules as $mod) {
            if (!self::canAny($mod['permissions'])) {
                continue;
            }

            if (!in_array($mod['key'], ['staff_management', 'institution_profile', 'email_center', 'students', 'module_management', 'fee_invoices'], true) && !isModuleEnabled($mod['key'], $institution)) {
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
        array $userTechIds,
        bool $canViewContacts
    ): array {
        $results = [];
        $q = "%$searchTerm%";

        if ($canViewContacts) {
            $sql = "SELECT id, name, roll_no, class_name, section, phone, parent_phone, email FROM students WHERE (name LIKE ? OR roll_no LIKE ? OR phone LIKE ? OR parent_phone LIKE ? OR email LIKE ?) AND institution_id = ?";
            $params = [$q, $q, $q, $q, $q, $instId];
            $types = "sssssi";
        } else {
            $sql = "SELECT id, name, roll_no, class_name, section, '' AS phone, '' AS parent_phone, '' AS email FROM students WHERE (name LIKE ? OR roll_no LIKE ?) AND institution_id = ?";
            $params = [$q, $q, $instId];
            $types = "ssi";
        }

        if ($activeSessionId && $activeSessionId > 0) {
            $sql .= " AND session_id = ?";
            $params[] = $activeSessionId;
            $types .= "i";
        }

        if ($isRestricted && !empty($userTechIds)) {
            $safeIds = implode(',', array_map('intval', $userTechIds));
            $sql .= " AND technology_id IN ($safeIds)";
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
                $contactPhone = trim((string)($row['phone'] ?: $row['parent_phone']));
                if ($contactPhone !== '') $meta .= " | Ph: " . $contactPhone;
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
                } elseif ($canViewContacts && ($intent === 'communication' || (preg_match('/^\+?\d+$/', $searchTerm) && stripos($contactPhone, $searchTerm) !== false))) {
                    $title = "SMS History: " . $row['name'];
                    $url = 'sms_report.php?student_id=' . $row['id'];
                    $icon = 'ti ti-message-2-share';
                    $typeText = 'SMS REPORT';
                }

                $results[] = [
                    'id'         => $row['id'],
                    'student_id' => $row['id'],
                    'type'       => strtolower($typeText),
                    'title'      => $title,
                    'url'        => $url,
                    'icon'       => $icon,
                    'meta'       => $meta,
                    'phone'      => $contactPhone,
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
            $safeIds = implode(',', array_map('intval', $userTechIds));
            $sql .= " AND (technology_id IN ($safeIds) OR role IN ('super_admin', 'owner'))";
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
                $url = 'settings/staff_profile.php?id=' . $row['id'] . '&profile_token=' . urlencode(StaffService::getStaffProfileToken((int)$row['id'], $instId));
                $meta = ucfirst($row['role']) . " | @" . $row['username'];
                if (!empty($row['phone'])) $meta .= " | Ph: " . $row['phone'];
                if (!empty($row['email'])) $meta .= " | Email: " . $row['email'];

                if ($intent === 'communication' || (preg_match('/^\+?\d+$/', $searchTerm) && stripos($row['phone'] ?? '', $searchTerm) !== false)) {
                    $title = "SMS History: " . $row['name'];
                    $url = 'sms_report.php?user_id=' . (int)$row['id'];
                    $icon = 'ti ti-message-report';
                    $typeText = 'SMS REPORT';
                }

                $results[] = [
                    'id'    => $row['id'],
                    'type'  => strtolower($typeText),
                    'title' => $title,
                    'url'   => $url,
                    'icon'  => $icon,
                    'meta'  => $meta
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

        $sql = "SELECT i.id, s.name as student_name, i.status FROM fee_invoices i JOIN students s ON i.student_id = s.id WHERE (s.name LIKE ? OR s.roll_no LIKE ? OR CAST(i.id AS CHAR) LIKE ?) AND i.institution_id = ? AND i.session_id = ?";
        $params = [$q, $q, $q, $instId, (int)$activeSessionId];
        $types = "sssii";

        if ($isRestricted && !empty($userTechIds)) {
            $safeIds = implode(',', array_map('intval', $userTechIds));
            $sql .= " AND s.technology_id IN ($safeIds)";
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
            SELECT s1.id, s1.message, s1.phone_number, s1.student_id, s1.recipient_user_id, s1.status, s1.created_at,
                   COALESCE(std.name, usr.name, s1.recipient_name_snapshot, 'Unassigned recipient') as recipient_name
            FROM sms_queue s1
            JOIN (
                SELECT MAX(id) as max_id
                FROM sms_queue
                WHERE institution_id = ? AND (message LIKE ? OR phone_number LIKE ?)
                GROUP BY COALESCE(student_id, 0), COALESCE(recipient_user_id, 0), phone_number
            ) s2 ON s1.id = s2.max_id
            LEFT JOIN students std ON s1.student_id = std.id
            LEFT JOIN users usr ON s1.recipient_user_id = usr.id AND usr.institution_id = s1.institution_id
            ORDER BY s1.created_at DESC
            LIMIT 5
        ");

        if ($stmt) {
            $stmt->bind_param("iss", $instId, $q, $q);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $url = "sms_report.php?phone=" . urlencode($row['phone_number']);
                if ((int)$row['student_id'] > 0) {
                    $url = "sms_report.php?student_id=" . (int)$row['student_id'];
                } elseif ((int)$row['recipient_user_id'] > 0) {
                    $url = "sms_report.php?user_id=" . (int)$row['recipient_user_id'];
                }

                $msgSnippet = mb_substr(strip_tags($row['message']), 0, 40);
                if (mb_strlen($row['message']) > 40) $msgSnippet .= "...";

                $results[] = [
                    'id'    => $row['student_id'] ?: ($row['recipient_user_id'] ?: $row['phone_number']),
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
