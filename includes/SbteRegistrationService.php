<?php

require_once __DIR__ . '/audit_helpers.php';

require_once __DIR__ . '/SbteDispatchCorrections.php';

class SbteRegistrationService {
    use SbteDispatchCorrections;
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId, private ?AuditEventWriterInterface $correctionAudit = null) {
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
        if (!in_array($label, ['Date from','Date to'], true) && $value > date('Y-m-d')) throw new DomainException("{$label} cannot be in the future.");
        return $value;
    }

    private function lifecycleStatus(?string $formIssueDate, ?string $formReturnedDate, ?string $forwardDate): array {
        if ($forwardDate !== null) return ['key' => 'sent', 'label' => 'Sent to SBTE'];
        if ($formReturnedDate !== null) return ['key' => 'received', 'label' => 'REG Received'];
        if ($formIssueDate !== null) return ['key' => 'awaiting_return', 'label' => 'Issued — Awaiting Return'];
        return ['key' => 'not_issued', 'label' => 'Not Issued'];
    }

    private function getPaymentEntries(int $registrationId): array {
        if ($registrationId <= 0) return [];
        $stmt = $this->conn->prepare("SELECT sequence_no, fee_type, amount, bank_submission_date, challan_number
            FROM student_sbte_fee_entries
            WHERE institution_id = ? AND registration_id = ?
            ORDER BY sequence_no");
        if (!$stmt) return [];
        $stmt->bind_param('ii', $this->institutionId, $registrationId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    private function getPaymentEntriesForRegistrations(array $registrationIds): array {
        $registrationIds = array_values(array_unique(array_filter(array_map('intval', $registrationIds), static fn(int $id): bool => $id > 0)));
        if (!$registrationIds) return [];
        $placeholders = implode(',', array_fill(0, count($registrationIds), '?'));
        $stmt = $this->conn->prepare("SELECT registration_id, sequence_no, fee_type, amount, bank_submission_date, challan_number
            FROM student_sbte_fee_entries
            WHERE institution_id = ? AND registration_id IN ({$placeholders})
            ORDER BY registration_id, sequence_no");
        if (!$stmt) return [];
        $params = [$this->institutionId, ...$registrationIds];
        $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $stmt->execute();
        $grouped = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $grouped[(int)$row['registration_id']][] = $row;
        }
        $stmt->close();
        return $grouped;
    }

    private function parsePaymentEntries(array $data): array {
        $rawEntries = isset($data['payments']) && is_array($data['payments']) ? array_values($data['payments']) : [];
        if (!$rawEntries && (array_key_exists('total_fees', $data) || array_key_exists('received_date', $data) || array_key_exists('challan_number', $data))) {
            $rawEntries[] = [
                'amount' => $data['total_fees'] ?? null,
                'bank_submission_date' => $data['received_date'] ?? null,
                'challan_number' => $data['challan_number'] ?? null,
            ];
        }
        if (count($rawEntries) > 4) throw new DomainException('A maximum of four SBTE fee rounds is allowed.');

        $entries = [];
        $seenChallans = [];
        foreach ($rawEntries as $index => $rawEntry) {
            if (!is_array($rawEntry)) continue;
            $amountInput = trim((string)($rawEntry['amount'] ?? ''));
            if ($amountInput !== '' && (!is_numeric($amountInput) || (float)$amountInput < 0 || (float)$amountInput > 10000000)) {
                throw new DomainException('Each SBTE fee amount must be between 0 and 10,000,000.');
            }
            $amount = $amountInput === '' ? null : number_format((float)$amountInput, 2, '.', '');
            $bankDate = $this->optionalDate($rawEntry['bank_submission_date'] ?? null, 'Submitted to bank date');
            $challan = $this->optionalText($rawEntry['challan_number'] ?? null, 'Challan number');
            if ($amount === null && $bankDate === null && $challan === null) continue;
            if ($index > 0 && !isset($entries[$index - 1])) {
                throw new DomainException('Complete fee rounds in order before adding another late fee.');
            }
            if ($challan !== null) {
                $challanKey = mb_strtolower($challan);
                if (isset($seenChallans[$challanKey])) throw new DomainException('Each SBTE challan number must be unique in this registration.');
                $seenChallans[$challanKey] = true;
            }
            $entries[$index] = [
                'sequence_no' => $index + 1,
                'fee_type' => $index === 0 ? 'registration' : 'late_fee',
                'amount' => $amount,
                'bank_submission_date' => $bankDate,
                'challan_number' => $challan,
            ];
        }
        return array_values($entries);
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

    public function buildReport(array $input, int $limit = 500, int $offset = 0): array {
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

        $cohort = ($input['cohort'] ?? 'active') === 'history' ? 'history' : 'active';
        $where = [
            's.institution_id = ?',
            $cohort === 'active' ? "s.status = 'active'" : "s.status NOT IN ('pending_payment', 'pending_confirmation')",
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
            $where[] = "(s.name LIKE ? OR s.father_name LIKE ? OR COALESCE(NULLIF(sa.roll_number, ''), s.roll_no) LIKE ? OR r.registration_form_number LIKE ? OR EXISTS (
                SELECT 1 FROM student_sbte_fee_entries sfe_search
                WHERE sfe_search.institution_id = s.institution_id AND sfe_search.registration_id = r.id AND sfe_search.challan_number LIKE ?
            ))";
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
        $offset = max(0, $offset);
        $fromSql = "FROM students s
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
                LEFT JOIN (
                    SELECT institution_id, registration_id,
                           SUM(COALESCE(amount, 0)) AS total_amount,
                           MAX(CASE WHEN sequence_no = 1 THEN amount END) AS registration_fee,
                           SUM(CASE WHEN sequence_no > 1 THEN COALESCE(amount, 0) ELSE 0 END) AS late_fee_total,
                           COUNT(*) AS payment_rounds,
                           MAX(bank_submission_date) AS latest_bank_submission_date,
                           SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(challan_number, '') ORDER BY sequence_no DESC SEPARATOR '||'), '||', 1) AS latest_challan_number
                    FROM student_sbte_fee_entries
                    GROUP BY institution_id, registration_id
                ) fee_summary ON fee_summary.institution_id = r.institution_id AND fee_summary.registration_id = r.id
                WHERE " . implode(' AND ', $where);

        $countStmt = $this->conn->prepare("SELECT COUNT(*) AS total {$fromSql}");
        if (!$countStmt) throw new RuntimeException('Unable to count the SBTE registration report.');
        $countStmt->bind_param($types, ...$params);
        $countStmt->execute();
        $total = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $countStmt->close();
        if ($total > 0 && $offset >= $total) {
            $offset = (int)(floor(($total - 1) / $limit) * $limit);
        }

        $sql = "SELECT s.id AS student_id, s.name, s.father_name,
                       COALESCE(NULLIF(sa.roll_number, ''), s.roll_no) AS roll_no,
                       COALESCE(NULLIF(sa.class_name, ''), s.class_name) AS class_name,
                       COALESCE(NULLIF(sa.section, ''), s.section) AS section,
                       COALESCE(NULLIF(sa.shift, ''), s.shift) AS shift,
                       COALESCE(t.name, 'Not assigned') AS technology_name,
                       sess.id AS session_id, sess.session_name, r.id AS registration_id,
                       r.registration_form_number, r.form_issue_date,
                       COALESCE(fee_summary.total_amount, r.total_fees) AS total_fees,
                       COALESCE(fee_summary.registration_fee, r.total_fees) AS registration_fee,
                       COALESCE(fee_summary.late_fee_total, 0) AS late_fee_total,
                       COALESCE(fee_summary.payment_rounds, IF(r.total_fees IS NOT NULL OR r.received_date IS NOT NULL OR r.challan_number IS NOT NULL, 1, 0)) AS payment_rounds,
                       COALESCE(fee_summary.latest_bank_submission_date, r.received_date) AS received_date,
                       COALESCE(fee_summary.latest_challan_number, r.challan_number) AS challan_number,
                       r.form_returned_date, r.sbte_forward_date
                {$fromSql}
                ORDER BY sess.is_active DESC, sess.id DESC, technology_name, class_name, section, roll_no, s.name
                LIMIT {$limit} OFFSET {$offset}";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare the SBTE registration report.');
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $paymentsByRegistration = $this->getPaymentEntriesForRegistrations(array_column($rows, 'registration_id'));
        foreach ($rows as &$row) {
            $registrationId = (int)($row['registration_id'] ?? 0);
            $row['payments'] = $paymentsByRegistration[$registrationId] ?? [];
            if (!$row['payments'] && ($row['total_fees'] !== null || $row['received_date'] !== null || $row['challan_number'] !== null)) {
                $row['payments'][] = ['registration_id' => $registrationId, 'sequence_no' => 1, 'fee_type' => 'registration',
                    'amount' => $row['registration_fee'], 'bank_submission_date' => $row['received_date'], 'challan_number' => $row['challan_number']];
            }
        }
        unset($row);

        $truncated = $offset + count($rows) < $total;
        $summary = ['not_issued' => 0, 'awaiting_return' => 0, 'received' => 0, 'sent' => 0, 'overdue' => 0,
            'registration_fees' => 0.0, 'late_fees' => 0.0, 'total_fees' => 0.0, 'students_with_late_fees' => 0, 'total' => count($rows)];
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
            $summary['registration_fees'] += (float)($row['registration_fee'] ?? 0);
            $summary['late_fees'] += (float)($row['late_fee_total'] ?? 0);
            $summary['total_fees'] += (float)($row['total_fees'] ?? 0);
            if ((int)($row['payment_rounds'] ?? 0) > 1) $summary['students_with_late_fees']++;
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
                'registration_fees' => 0.0,
                'late_fees' => 0.0,
                'total_fees' => 0.0,
                'students_with_late_fees' => 0,
            ];
            $breakdown[$group]['total']++;
            $breakdown[$group][$lifecycle['key']]++;
            if ($row['is_overdue']) $breakdown[$group]['overdue']++;
            $breakdown[$group]['registration_fees'] += (float)($row['registration_fee'] ?? 0);
            $breakdown[$group]['late_fees'] += (float)($row['late_fee_total'] ?? 0);
            $breakdown[$group]['total_fees'] += (float)($row['total_fees'] ?? 0);
            if ((int)($row['payment_rounds'] ?? 0) > 1) $breakdown[$group]['students_with_late_fees']++;
        }
        unset($row);
        foreach ($breakdown as &$group) {
            $group['returned_rate'] = $group['total'] > 0 ? round((($group['received'] + $group['sent']) / $group['total']) * 100, 1) : 0.0;
            $group['sent_rate'] = $group['total'] > 0 ? round(($group['sent'] / $group['total']) * 100, 1) : 0.0;
        }
        unset($group);

        return [
            'filters' => compact('cohort', 'sessionId', 'technologyId', 'className', 'section', 'status', 'dateBasis', 'dateFrom', 'dateTo', 'overdueDays', 'search'),
            'rows' => $rows,
            'summary' => $summary,
            'breakdown' => array_values($breakdown),
            'truncated' => $truncated,
            'limit' => $limit,
            'offset' => $offset,
            'total' => $total,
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
            return ['not_issued' => 0, 'awaiting_return' => 0, 'received' => 0, 'sent' => 0, 'overdue' => 0, 'total' => 0];
        }
        if ($requestedTechnology > 0) {
            $technologyColumn = $sessionScoped ? 'COALESCE(sa.technology_id, s.technology_id)' : 's.technology_id';
            $where .= " AND {$technologyColumn} = ?";
            $params[] = $requestedTechnology;
            $types .= 'i';
        } elseif ($restricted) {
            if (!$allowedTechnologyIds) {
                return ['not_issued' => 0, 'awaiting_return' => 0, 'received' => 0, 'sent' => 0, 'overdue' => 0, 'total' => 0];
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
            SUM(r.form_issue_date IS NOT NULL AND r.form_returned_date IS NULL AND DATEDIFF(CURDATE(), r.form_issue_date) > 7) AS overdue,
            COUNT(*) AS total
            {$from}{$where}");
        if (!$stmt) return ['not_issued' => 0, 'awaiting_return' => 0, 'received' => 0, 'sent' => 0, 'overdue' => 0, 'total' => 0];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return array_map('intval', [
            'not_issued' => $row['not_issued'] ?? 0,
            'awaiting_return' => $row['awaiting_return'] ?? 0,
            'received' => $row['received'] ?? 0,
            'sent' => $row['sent'] ?? 0,
            'overdue' => $row['overdue'] ?? 0,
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
                   r.id AS registration_id, r.registration_form_number, r.form_issue_date, r.total_fees,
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
        $registrationId = (int)($row['registration_id'] ?? 0);
        unset($row['registration_id']);
        foreach (['registration_form_number', 'form_issue_date', 'total_fees', 'received_date', 'challan_number', 'form_returned_date', 'sbte_forward_date', 'updated_at'] as $field) {
            $registration[$field] = $row[$field] ?? null;
            unset($row[$field]);
        }
        $registration['payments'] = $this->getPaymentEntries($registrationId);
        if (!$registration['payments'] && ($registration['total_fees'] !== null || $registration['received_date'] !== null || $registration['challan_number'] !== null)) {
            $registration['payments'][] = [
                'sequence_no' => 1,
                'fee_type' => 'registration',
                'amount' => $registration['total_fees'],
                'bank_submission_date' => $registration['received_date'],
                'challan_number' => $registration['challan_number'],
            ];
        }
        $registration['revision'] = hash('sha256', serialize($registration));
        $registration['lifecycle_status'] = $this->lifecycleStatus(
            $registration['form_issue_date'],
            $registration['form_returned_date'],
            $registration['sbte_forward_date']
        );
        return ['status' => 'success', 'student' => $row, 'registration' => $registration];
    }

    public function bulkForward(array $studentIds, int $sessionId, string $forwardDate, int $userId, string $userEmail): array {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn(int $id): bool => $id > 0)));
        if (!$studentIds || $sessionId <= 0) {
            return ['status' => 'error', 'message' => 'Select students from one academic session.'];
        }
        if (count($studentIds) > 500) {
            return ['status' => 'error', 'message' => 'Send a maximum of 500 applications at one time.'];
        }
        try {
            $forwardDate = $this->optionalDate($forwardDate, 'SBTE sent date') ?? '';
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
        if ($forwardDate === '') {
            return ['status' => 'error', 'message' => 'Select the date these applications were sent to SBTE.'];
        }

        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $sql = "UPDATE student_sbte_registrations r
                JOIN students s ON s.id = r.student_id AND s.institution_id = r.institution_id
                SET r.sbte_forward_date = ?, r.updated_by = ?
                WHERE r.institution_id = ? AND r.academic_session_id = ?
                  AND r.student_id IN ({$placeholders})
                  AND r.form_returned_date IS NOT NULL
                  AND r.form_returned_date <= ?
                  AND r.total_fees IS NOT NULL AND r.received_date IS NOT NULL
                  AND NULLIF(TRIM(r.challan_number),'') IS NOT NULL
                  AND NOT EXISTS (
                      SELECT 1 FROM student_sbte_fee_entries sfe
                      WHERE sfe.institution_id = r.institution_id AND sfe.registration_id = r.id
                        AND (sfe.amount IS NULL OR sfe.bank_submission_date IS NULL OR NULLIF(TRIM(sfe.challan_number), '') IS NULL)
                  )
                  AND r.sbte_forward_date IS NULL";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return ['status' => 'error', 'message' => 'Unable to prepare the SBTE bulk dispatch.'];
        $params = [$forwardDate, $userId, $this->institutionId, $sessionId, ...$studentIds, $forwardDate];
        $stmt->bind_param('siii' . str_repeat('i', count($studentIds)) . 's', ...$params);
        if (!$stmt->execute()) {
            $stmt->close();
            return ['status' => 'error', 'message' => 'Unable to send the selected applications to SBTE.'];
        }
        $sent = $stmt->affected_rows;
        $stmt->close();
        $skipped = count($studentIds) - $sent;
        if ($sent < 1) {
            return ['status' => 'error', 'message' => 'None of the selected forms are ready. Mark each form as REG Received first.'];
        }
        logAdminAction($this->conn, $this->institutionId, $userEmail, 'SBTE_REGISTRATION_BULK_FORWARD', "Sent {$sent} SBTE application(s) for session ID {$sessionId} on {$forwardDate}; skipped {$skipped}.");
        return [
            'status' => 'success',
            'message' => "{$sent} application(s) marked as sent to SBTE" . ($skipped ? "; {$skipped} not-ready or already-sent record(s) skipped." : '.'),
            'sent_count' => $sent,
            'skipped_count' => $skipped,
        ];
    }

    public function save(int $studentId, int $sessionId, array $data, int $userId, string $userEmail): array {
        $current = $this->get($studentId, $sessionId);
        if (($current['status'] ?? '') !== 'success') return $current;

        try {
            $registrationNumber = $this->optionalText($data['registration_form_number'] ?? null, 'Registration form number');
            $formIssueDate = $this->optionalDate($data['form_issue_date'] ?? null, 'Form issue date');
            $formReturnedDate = $this->optionalDate($data['form_returned_date'] ?? null, 'Form returned date');
            $forwardDate = $this->optionalDate($data['sbte_forward_date'] ?? null, 'SBTE forward date');
            $paymentEntries = $this->parsePaymentEntries($data);
            $primaryPayment = $paymentEntries[0] ?? null;
            $prerequisitesComplete = $registrationNumber !== null && $formIssueDate !== null;
            $currentPayments = $current['registration']['payments'] ?? [];
            if (!$prerequisitesComplete && ($paymentEntries || $currentPayments)) {
                throw new DomainException('Complete the registration form number and form issue date before steps 3–5.');
            }
            $primaryPaymentComplete = $primaryPayment !== null
                && !in_array(null, [$primaryPayment['amount'], $primaryPayment['bank_submission_date'], $primaryPayment['challan_number']], true);
            $prior = $current['registration'];
            if ($prior['sbte_forward_date']) throw new DomainException('This registration has already been dispatched and is locked.');
            if ($prior['form_returned_date'] && (!$formReturnedDate || count($paymentEntries) < count($currentPayments))) {
                throw new DomainException('A returned form must retain its return date and recorded fee rounds.');
            }
            if ($formReturnedDate !== null && !$primaryPaymentComplete) {
                throw new DomainException('Complete the first five registration fields before marking the form as returned.');
            }
            if ($prior['form_returned_date']) {
                foreach ($currentPayments as $i => $paid) {
                    foreach (['amount','bank_submission_date','challan_number'] as $field) {
                        if ($paid[$field] === null) continue;
                        $next = $paymentEntries[$i][$field] ?? null;
                        if ($next === null || ($field === 'amount' ? (float)$next !== (float)$paid[$field] : (string)$next !== (string)$paid[$field])) {
                            throw new DomainException('Recorded fee evidence cannot be replaced after return.');
                        }
                    }
                }
            }
            $hasIncompletePayment = array_filter($paymentEntries, static fn(array $entry): bool => in_array(null, [$entry['amount'], $entry['bank_submission_date'], $entry['challan_number']], true));
            if ($forwardDate !== null && $hasIncompletePayment) {
                throw new DomainException('Complete every added SBTE fee round before sending the registration to SBTE.');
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

        $this->conn->begin_transaction();
        try {
            $lock = $this->conn->prepare('SELECT id FROM students WHERE institution_id=? AND id=? FOR UPDATE');
            $lock->bind_param('ii', $this->institutionId, $studentId);
            $lock->execute();
            $lock->get_result();
            $registrationLock = $this->conn->prepare('SELECT id FROM student_sbte_registrations WHERE institution_id=? AND student_id=? AND academic_session_id=? FOR UPDATE');
            $registrationLock->bind_param('iii', $this->institutionId, $studentId, $sessionId);
            $registrationLock->execute();
            $registrationLock->get_result();
            $fresh = $this->get($studentId, $sessionId);
            if (($fresh['registration']['revision'] ?? null) !== $prior['revision']
                || ($data['revision'] ?? $prior['revision']) !== $prior['revision']) {
                throw new DomainException('Registration changed. Reopen the form before saving.');
            }
            $this->persistRegistration($studentId,$sessionId,$registrationNumber,$formIssueDate,$paymentEntries,$formReturnedDate,$forwardDate,$userId);
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to save the SBTE registration record.'];
        }

        $status = $this->lifecycleStatus($formIssueDate, $formReturnedDate, $forwardDate);
        $paymentCount = count($paymentEntries);
        logAdminAction($this->conn, $this->institutionId, $userEmail, 'SBTE_REGISTRATION_UPDATE', "Updated SBTE registration for student ID {$studentId}, session ID {$sessionId} ({$paymentCount} fee round(s); status: {$status['label']}).");

        $saved = $this->get($studentId, $sessionId);
        $saved['message'] = 'SBTE registration saved.';
        return $saved;
    }

    // Caller holds the registration lock and owns the transaction.
    private function persistRegistration(int $studentId,int $sessionId,?string $registrationNumber,?string $formIssueDate,
        array $paymentEntries,?string $formReturnedDate,?string $forwardDate,int $userId, ?array $previousFees = null): void
    {
        $totalFees = $paymentEntries[0]['amount'] ?? null;
        $receivedDate = $paymentEntries[0]['bank_submission_date'] ?? null;
        $challanNumber = $paymentEntries[0]['challan_number'] ?? null;
        $stmt = $this->conn->prepare("INSERT INTO student_sbte_registrations
            (institution_id, student_id, academic_session_id, registration_form_number, form_issue_date,
             total_fees, received_date, challan_number, form_returned_date, sbte_forward_date, created_by, updated_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE registration_form_number = VALUES(registration_form_number),
                form_issue_date = VALUES(form_issue_date), total_fees = VALUES(total_fees),
                received_date = VALUES(received_date), challan_number = VALUES(challan_number),
                form_returned_date = VALUES(form_returned_date),
                sbte_forward_date = VALUES(sbte_forward_date), updated_by = VALUES(updated_by)");
        if (!$stmt) throw new RuntimeException('Unable to prepare the SBTE registration update.');
        $stmt->bind_param('iiisssssssii', $this->institutionId, $studentId, $sessionId, $registrationNumber,
            $formIssueDate, $totalFees, $receivedDate, $challanNumber, $formReturnedDate, $forwardDate, $userId, $userId);
        if (!$stmt->execute()) throw new RuntimeException('Unable to update the SBTE registration.');
        $stmt->close();

        $idStmt = $this->conn->prepare("SELECT id FROM student_sbte_registrations WHERE institution_id = ? AND student_id = ? AND academic_session_id = ? LIMIT 1");
        if (!$idStmt) throw new RuntimeException('Unable to locate the SBTE registration.');
        $idStmt->bind_param('iii', $this->institutionId, $studentId, $sessionId);
        $idStmt->execute();
        $registrationId = (int)($idStmt->get_result()->fetch_assoc()['id'] ?? 0);
        $idStmt->close();
        if ($registrationId <= 0) throw new RuntimeException('Unable to locate the saved SBTE registration.');

        // Approved corrections preserve the original fee IDs and creator attribution.
        if ($previousFees === null) {
            $deleteStmt = $this->conn->prepare("DELETE FROM student_sbte_fee_entries WHERE institution_id = ? AND registration_id = ?");
            if (!$deleteStmt) throw new RuntimeException('Unable to prepare the SBTE fee update.');
            $deleteStmt->bind_param('ii', $this->institutionId, $registrationId);
            if (!$deleteStmt->execute()) throw new RuntimeException('Unable to replace the SBTE fee entries.');
            $deleteStmt->close();
        }

        if ($paymentEntries) {
            $paymentStmt = $this->conn->prepare("INSERT INTO student_sbte_fee_entries
                (institution_id, registration_id, sequence_no, fee_type, amount, bank_submission_date, challan_number, created_by, updated_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE fee_type=VALUES(fee_type), amount=VALUES(amount),
                    bank_submission_date=VALUES(bank_submission_date), challan_number=VALUES(challan_number),
                    updated_by=VALUES(updated_by)");
            if (!$paymentStmt) throw new RuntimeException('Unable to prepare the SBTE fee entries.');
            foreach ($paymentEntries as $index => $entry) {
                if (($previousFees[$index] ?? null) === $entry) continue;
                $sequence = (int)$entry['sequence_no'];
                $feeType = (string)$entry['fee_type'];
                $amount = $entry['amount'];
                $bankDate = $entry['bank_submission_date'];
                $challan = $entry['challan_number'];
                $paymentStmt->bind_param('iiissssii', $this->institutionId, $registrationId, $sequence, $feeType, $amount, $bankDate, $challan, $userId, $userId);
                if (!$paymentStmt->execute()) throw new RuntimeException('Unable to save an SBTE fee entry.');
            }
            $paymentStmt->close();
        }
    }
}
