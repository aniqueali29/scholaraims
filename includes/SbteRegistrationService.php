<?php

require_once __DIR__ . '/audit_helpers.php';

class SbteRegistrationService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    private function optionalText(mixed $value, string $label): ?string {
        $value = trim((string)$value);
        if ($value === '') return null;
        if (mb_strlen($value) > 100) {
            throw new DomainException("{$label} cannot exceed 100 characters.");
        }
        return $value;
    }

    private function optionalDate(mixed $value, string $label): ?string {
        $value = trim((string)$value);
        if ($value === '') return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
            throw new DomainException("{$label} must be a valid date.");
        }
        return $value;
    }

    private function lifecycleStatus(?string $formIssueDate, ?string $formReturnedDate, ?string $forwardDate): array {
        if ($forwardDate !== null) return ['key' => 'sent', 'label' => 'Sent to SBTE'];
        if ($formReturnedDate !== null) return ['key' => 'received', 'label' => 'REG Received'];
        if ($formIssueDate !== null) return ['key' => 'awaiting_return', 'label' => 'Issued — Awaiting Return'];
        return ['key' => 'not_issued', 'label' => 'Not Issued'];
    }

    public function getReportFilterOptions(): array {
        $options = ['sessions' => [], 'technologies' => [], 'classes' => [], 'sections' => []];
        $queries = [
            'sessions' => "SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, start_date DESC, id DESC",
            'technologies' => "SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id AND d.institution_id = ? ORDER BY t.name",
            'classes' => "SELECT DISTINCT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 ORDER BY COALESCE(sequence_no, 999), class_name",
            'sections' => "SELECT DISTINCT section FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 ORDER BY section",
        ];
        foreach ($queries as $key => $sql) {
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) continue;
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $options[$key] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        return $options;
    }

    public function buildReport(array $input, int $limit = 500): array {
        $allowedStatuses = ['all', 'not_issued', 'awaiting_return', 'received', 'sent', 'overdue'];
        $status = strtolower(trim((string)($input['registration_status'] ?? $input['sbte_status'] ?? 'all')));
        if (!in_array($status, $allowedStatuses, true)) $status = 'all';

        $sessionId = max(0, (int)($input['session_id'] ?? $input['session'] ?? 0));
        $technologyId = max(0, (int)($input['technology_id'] ?? $input['technology'] ?? 0));
        $className = trim((string)($input['class_name'] ?? $input['class'] ?? ''));
        $section = trim((string)($input['section'] ?? ''));
        $search = trim((string)($input['search'] ?? ''));
        $overdueDays = max(1, min(365, (int)($input['overdue_days'] ?? 7)));
        $dateBasis = strtolower(trim((string)($input['date_basis'] ?? 'issue')));
        $dateColumns = ['issue' => 'r.form_issue_date', 'returned' => 'r.form_returned_date', 'sent' => 'r.sbte_forward_date'];
        if (!isset($dateColumns[$dateBasis])) $dateBasis = 'issue';
        $dateFrom = $this->optionalDate($input['date_from'] ?? null, 'Date from');
        $dateTo = $this->optionalDate($input['date_to'] ?? null, 'Date to');
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            throw new InvalidArgumentException('Date from cannot be later than date to.');
        }

        $where = [
            's.institution_id = ?',
            "s.status NOT IN ('pending_payment', 'pending_confirmation')",
            '(s.session_id = sess.id OR sa.id IS NOT NULL)',
        ];
        $params = [$this->institutionId];
        $types = 'i';
        if ($sessionId > 0) {
            $where[] = 'sess.id = ?';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if ($technologyId > 0) {
            $where[] = 'COALESCE(sa.technology_id, s.technology_id) = ?';
            $params[] = $technologyId;
            $types .= 'i';
        }
        if ($className !== '') {
            $where[] = "COALESCE(NULLIF(sa.class_name, ''), s.class_name) = ?";
            $params[] = $className;
            $types .= 's';
        }
        if ($section !== '') {
            $where[] = "COALESCE(NULLIF(sa.section, ''), s.section) = ?";
            $params[] = $section;
            $types .= 's';
        }
        if ($search !== '') {
            $where[] = "(s.name LIKE ? OR s.father_name LIKE ? OR COALESCE(NULLIF(sa.roll_number, ''), s.roll_no) LIKE ? OR r.registration_form_number LIKE ? OR r.challan_number LIKE ?)";
            $needle = '%' . $search . '%';
            array_push($params, $needle, $needle, $needle, $needle, $needle);
            $types .= 'sssss';
        }
        if ($status === 'not_issued') $where[] = 'r.form_issue_date IS NULL';
        if ($status === 'awaiting_return') $where[] = 'r.form_issue_date IS NOT NULL AND r.form_returned_date IS NULL';
        if ($status === 'received') $where[] = 'r.form_returned_date IS NOT NULL AND r.sbte_forward_date IS NULL';
        if ($status === 'sent') $where[] = 'r.sbte_forward_date IS NOT NULL';
        if ($status === 'overdue') $where[] = "r.form_issue_date IS NOT NULL AND r.form_returned_date IS NULL AND DATEDIFF(CURDATE(), r.form_issue_date) > {$overdueDays}";
        if ($dateFrom !== null) {
            $where[] = $dateColumns[$dateBasis] . ' >= ?';
            $params[] = $dateFrom;
            $types .= 's';
        }
        if ($dateTo !== null) {
            $where[] = $dateColumns[$dateBasis] . ' <= ?';
            $params[] = $dateTo;
            $types .= 's';
        }

        $limit = max(1, min(50000, $limit));
        $sql = "SELECT s.id AS student_id, s.name, s.father_name,
                       COALESCE(NULLIF(sa.roll_number, ''), s.roll_no) AS roll_no,
                       COALESCE(NULLIF(sa.class_name, ''), s.class_name) AS class_name,
                       COALESCE(NULLIF(sa.section, ''), s.section) AS section,
                       COALESCE(NULLIF(sa.shift, ''), s.shift) AS shift,
                       COALESCE(t.name, 'Not assigned') AS technology_name,
                       sess.id AS session_id, sess.session_name,
                       r.registration_form_number, r.form_issue_date, r.total_fees,
                       r.received_date, r.challan_number, r.form_returned_date, r.sbte_forward_date
                FROM students s
                JOIN academic_sessions sess ON sess.institution_id = s.institution_id
                LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id FROM student_admissions sa2
                    WHERE sa2.student_id = s.id AND sa2.institution_id = s.institution_id
                      AND sa2.academic_session_id = sess.id
                    ORDER BY sa2.id DESC LIMIT 1
                )
                LEFT JOIN technologies t ON t.id = COALESCE(sa.technology_id, s.technology_id)
                    AND EXISTS (SELECT 1 FROM departments d WHERE d.id = t.dept_id AND d.institution_id = s.institution_id)
                LEFT JOIN student_sbte_registrations r ON r.student_id = s.id
                    AND r.institution_id = s.institution_id AND r.academic_session_id = sess.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY sess.is_active DESC, sess.id DESC, technology_name, class_name, section, roll_no, s.name
                LIMIT " . ($limit + 1);
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare the SBTE registration report.');
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $truncated = count($rows) > $limit;
        if ($truncated) array_pop($rows);
        $summary = ['not_issued' => 0, 'awaiting_return' => 0, 'received' => 0, 'sent' => 0, 'overdue' => 0, 'total' => count($rows)];
        $breakdown = [];
        $today = new DateTimeImmutable('today');
        foreach ($rows as &$row) {
            $lifecycle = $this->lifecycleStatus($row['form_issue_date'], $row['form_returned_date'], $row['sbte_forward_date']);
            $row['lifecycle_status'] = $lifecycle['key'];
            $row['lifecycle_label'] = $lifecycle['label'];
            $row['pending_days'] = null;
            if ($lifecycle['key'] === 'awaiting_return') {
                $issued = new DateTimeImmutable($row['form_issue_date']);
                $row['pending_days'] = max(0, (int)$issued->diff($today)->format('%r%a'));
            }
            $row['is_overdue'] = $row['pending_days'] !== null && $row['pending_days'] > $overdueDays;
            $row['aging_band'] = $row['pending_days'] === null ? '—' : ($row['pending_days'] <= 7 ? '0–7 days' : ($row['pending_days'] <= 14 ? '8–14 days' : ($row['pending_days'] <= 30 ? '15–30 days' : '31+ days')));
            $summary[$lifecycle['key']]++;
            if ($row['is_overdue']) $summary['overdue']++;
            $group = $row['technology_name'] . ' · ' . ($row['class_name'] ?: 'No class');
            if (!isset($breakdown[$group])) $breakdown[$group] = [
                'group' => $group,
                'technology_name' => $row['technology_name'],
                'class_name' => $row['class_name'] ?: 'No class',
                'total' => 0,
                'not_issued' => 0,
                'awaiting_return' => 0,
                'received' => 0,
                'sent' => 0,
                'overdue' => 0,
            ];
            $breakdown[$group]['total']++;
            $breakdown[$group][$lifecycle['key']]++;
            if ($row['is_overdue']) $breakdown[$group]['overdue']++;
        }
        unset($row);
        foreach ($breakdown as &$group) {
            $group['returned_rate'] = $group['total'] > 0 ? round((($group['received'] + $group['sent']) / $group['total']) * 100, 1) : 0.0;
            $group['sent_rate'] = $group['total'] > 0 ? round(($group['sent'] / $group['total']) * 100, 1) : 0.0;
        }
        unset($group);

        return [
            'filters' => compact('sessionId', 'technologyId', 'className', 'section', 'status', 'dateBasis', 'dateFrom', 'dateTo', 'overdueDays', 'search'),
            'rows' => $rows,
            'summary' => $summary,
            'breakdown' => array_values($breakdown),
            'truncated' => $truncated,
            'limit' => $limit,
        ];
    }

    public function getStatusCounts(array $filters, array $technologyIds = [], bool $restricted = false): array {
        $sessionId = (int)($filters['session'] ?? 0);
        $sessionScoped = $sessionId > 0;
        $from = $sessionScoped
            ? "FROM students s
               LEFT JOIN student_admissions sa ON sa.student_id = s.id
                AND sa.institution_id = s.institution_id AND sa.academic_session_id = ?
               LEFT JOIN student_sbte_registrations r ON r.student_id = s.id
                AND r.institution_id = s.institution_id AND r.academic_session_id = ?"
            : "FROM students s
               LEFT JOIN student_sbte_registrations r ON r.student_id = s.id
                AND r.institution_id = s.institution_id AND r.academic_session_id = s.session_id";
        $params = $sessionScoped ? [$sessionId, $sessionId, $this->institutionId, $sessionId] : [$this->institutionId];
        $types = $sessionScoped ? 'iiii' : 'i';
        $where = ' WHERE s.institution_id = ?' . ($sessionScoped ? ' AND (s.session_id = ? OR sa.id IS NOT NULL)' : '');

        $status = trim((string)($filters['status'] ?? 'active'));
        if ($status !== 'all') {
            $where .= ' AND s.status = ?';
            $params[] = $status;
            $types .= 's';
        }
        foreach (['class' => 'class_name', 'section' => 'section', 'shift' => 'shift'] as $key => $column) {
            $value = trim((string)($filters[$key] ?? ''));
            if ($value !== '') {
                $placementColumn = $sessionScoped ? "COALESCE(NULLIF(sa.{$column}, ''), s.{$column})" : "s.{$column}";
                $where .= " AND {$placementColumn} = ?";
                $params[] = $value;
                $types .= 's';
            }
        }

        $requestedTechnology = (int)($filters['technology'] ?? 0);
        $allowedTechnologyIds = array_values(array_filter(array_map('intval', $technologyIds), static fn(int $id): bool => $id > 0));
        if ($restricted && $requestedTechnology > 0 && !in_array($requestedTechnology, $allowedTechnologyIds, true)) {
            return ['not_issued' => 0, 'awaiting_return' => 0, 'received' => 0, 'sent' => 0, 'total' => 0];
        }
        if ($requestedTechnology > 0) {
            $technologyColumn = $sessionScoped ? 'COALESCE(sa.technology_id, s.technology_id)' : 's.technology_id';
            $where .= " AND {$technologyColumn} = ?";
            $params[] = $requestedTechnology;
            $types .= 'i';
        } elseif ($restricted) {
            if (!$allowedTechnologyIds) {
                return ['not_issued' => 0, 'awaiting_return' => 0, 'received' => 0, 'sent' => 0, 'total' => 0];
            }
            $technologyColumn = $sessionScoped ? 'COALESCE(sa.technology_id, s.technology_id)' : 's.technology_id';
            $where .= " AND {$technologyColumn} IN (" . implode(',', array_fill(0, count($allowedTechnologyIds), '?')) . ')';
            array_push($params, ...$allowedTechnologyIds);
            $types .= str_repeat('i', count($allowedTechnologyIds));
        }

        $stmt = $this->conn->prepare("SELECT
            SUM(r.form_issue_date IS NULL) AS not_issued,
            SUM(r.form_issue_date IS NOT NULL AND r.form_returned_date IS NULL) AS awaiting_return,
            SUM(r.form_returned_date IS NOT NULL AND r.sbte_forward_date IS NULL) AS received,
            SUM(r.sbte_forward_date IS NOT NULL) AS sent,
            COUNT(*) AS total
            {$from}{$where}");
        if (!$stmt) return ['not_issued' => 0, 'awaiting_return' => 0, 'received' => 0, 'sent' => 0, 'total' => 0];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return array_map('intval', [
            'not_issued' => $row['not_issued'] ?? 0,
            'awaiting_return' => $row['awaiting_return'] ?? 0,
            'received' => $row['received'] ?? 0,
            'sent' => $row['sent'] ?? 0,
            'total' => $row['total'] ?? 0,
        ]);
    }

    public function get(int $studentId, int $sessionId): array {
        if ($studentId <= 0 || $sessionId <= 0) {
            return ['status' => 'error', 'message' => 'Select a valid student and academic session.'];
        }

        $stmt = $this->conn->prepare("SELECT s.id, s.name, s.father_name, s.cnic,
                   COALESCE(NULLIF(sa.roll_number, ''), s.roll_no) AS roll_no,
                   COALESCE(NULLIF(sa.class_name, ''), s.class_name) AS class_name,
                   COALESCE(NULLIF(sa.section, ''), s.section) AS section,
                   COALESCE(NULLIF(sa.shift, ''), s.shift) AS shift,
                   t.name AS technology_name, sess.session_name,
                   r.registration_form_number, r.form_issue_date, r.total_fees,
                   r.received_date, r.challan_number, r.form_returned_date,
                   r.sbte_forward_date, r.updated_at
            FROM students s
            JOIN academic_sessions sess ON sess.id = ? AND sess.institution_id = s.institution_id
            LEFT JOIN student_admissions sa ON sa.student_id = s.id
                AND sa.institution_id = s.institution_id AND sa.academic_session_id = sess.id
            LEFT JOIN technologies t ON t.id = COALESCE(sa.technology_id, s.technology_id)
                AND EXISTS (SELECT 1 FROM departments d WHERE d.id = t.dept_id AND d.institution_id = s.institution_id)
            LEFT JOIN student_sbte_registrations r ON r.student_id = s.id
                AND r.institution_id = s.institution_id AND r.academic_session_id = sess.id
            WHERE s.id = ? AND s.institution_id = ?
              AND (s.session_id = sess.id OR sa.id IS NOT NULL)
            ORDER BY sa.id DESC
            LIMIT 1");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to load the SBTE registration record.'];
        }
        $stmt->bind_param('iii', $sessionId, $studentId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return ['status' => 'error', 'message' => 'Student was not found in this academic session.'];
        }

        $registration = [];
        foreach (['registration_form_number', 'form_issue_date', 'total_fees', 'received_date', 'challan_number', 'form_returned_date', 'sbte_forward_date', 'updated_at'] as $field) {
            $registration[$field] = $row[$field] ?? null;
            unset($row[$field]);
        }
        $registration['lifecycle_status'] = $this->lifecycleStatus(
            $registration['form_issue_date'],
            $registration['form_returned_date'],
            $registration['sbte_forward_date']
        );
        return ['status' => 'success', 'student' => $row, 'registration' => $registration];
    }

    public function save(int $studentId, int $sessionId, array $data, int $userId, string $userEmail): array {
        $current = $this->get($studentId, $sessionId);
        if (($current['status'] ?? '') !== 'success') return $current;

        try {
            $registrationNumber = $this->optionalText($data['registration_form_number'] ?? null, 'Registration form number');
            $formIssueDate = $this->optionalDate($data['form_issue_date'] ?? null, 'Form issue date');
            $receivedDate = $this->optionalDate($data['received_date'] ?? null, 'Submitted to bank date');
            $challanNumber = $this->optionalText($data['challan_number'] ?? null, 'Challan number');
            $formReturnedDate = $this->optionalDate($data['form_returned_date'] ?? null, 'Form returned date');
            $forwardDate = $this->optionalDate($data['sbte_forward_date'] ?? null, 'SBTE forward date');
            $feesInput = trim((string)($data['total_fees'] ?? ''));
            if ($feesInput !== '' && (!is_numeric($feesInput) || (float)$feesInput < 0 || (float)$feesInput > 10000000)) {
                throw new DomainException('Total fees must be between 0 and 10,000,000.');
            }
            $totalFees = $feesInput === '' ? null : number_format((float)$feesInput, 2, '.', '');
            $prerequisitesComplete = $registrationNumber !== null && $formIssueDate !== null;
            $downstreamProvided = $totalFees !== null || $receivedDate !== null || $challanNumber !== null;
            $currentRegistration = $current['registration'] ?? [];
            $downstreamAlreadyExists = !empty($currentRegistration['total_fees'])
                || !empty($currentRegistration['received_date'])
                || !empty($currentRegistration['challan_number']);
            if (!$prerequisitesComplete && ($downstreamProvided || $downstreamAlreadyExists)) {
                throw new DomainException('Complete the registration form number and form issue date before steps 3–5.');
            }
            $firstFiveComplete = !in_array(null, [$registrationNumber, $formIssueDate, $totalFees, $receivedDate, $challanNumber], true);
            $wasAlreadyReturned = !empty($current['registration']['form_returned_date']);
            if ($formReturnedDate !== null && !$firstFiveComplete && !$wasAlreadyReturned) {
                throw new DomainException('Complete the first five registration fields before marking the form as returned.');
            }
            if ($formReturnedDate !== null && $formIssueDate !== null && $formReturnedDate < $formIssueDate) {
                throw new DomainException('Form returned date cannot be earlier than the form issue date.');
            }
            if ($forwardDate !== null && $formReturnedDate === null) {
                throw new DomainException('Mark the registration form as returned before sending it to SBTE.');
            }
            if ($forwardDate !== null && $formReturnedDate !== null && $forwardDate < $formReturnedDate) {
                throw new DomainException('SBTE sent date cannot be earlier than the form returned date.');
            }
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }

        $stmt = $this->conn->prepare("INSERT INTO student_sbte_registrations
            (institution_id, student_id, academic_session_id, registration_form_number, form_issue_date,
             total_fees, received_date, challan_number, form_returned_date, sbte_forward_date, created_by, updated_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE registration_form_number = VALUES(registration_form_number),
                form_issue_date = VALUES(form_issue_date), total_fees = VALUES(total_fees),
                received_date = VALUES(received_date), challan_number = VALUES(challan_number),
                form_returned_date = VALUES(form_returned_date),
                sbte_forward_date = VALUES(sbte_forward_date), updated_by = VALUES(updated_by)");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to save the SBTE registration record.'];
        }
        $stmt->bind_param(
            'iiisssssssii',
            $this->institutionId,
            $studentId,
            $sessionId,
            $registrationNumber,
            $formIssueDate,
            $totalFees,
            $receivedDate,
            $challanNumber,
            $formReturnedDate,
            $forwardDate,
            $userId,
            $userId
        );
        if (!$stmt->execute()) {
            $stmt->close();
            return ['status' => 'error', 'message' => 'Unable to save the SBTE registration record.'];
        }
        $stmt->close();

        $filled = count(array_filter([$registrationNumber, $formIssueDate, $totalFees, $receivedDate, $challanNumber, $formReturnedDate, $forwardDate], static fn($value) => $value !== null));
        $status = $this->lifecycleStatus($formIssueDate, $formReturnedDate, $forwardDate);
        logAdminAction($this->conn, $this->institutionId, $userEmail, 'SBTE_REGISTRATION_UPDATE', "Updated SBTE registration for student ID {$studentId}, session ID {$sessionId} ({$filled}/7 milestones recorded; status: {$status['label']}).");

        $saved = $this->get($studentId, $sessionId);
        $saved['message'] = 'SBTE registration saved.';
        return $saved;
    }
}
