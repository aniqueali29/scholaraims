<?php
/**
 * AdmissionReportsService
 * Shared report source for the admission reports page and preview exports.
 */

class AdmissionReportsService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $timezone;

    private const CONFIRMED_ADMISSION_STATUSES = ['active', 'frozen', 'completed'];

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $timezone = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->timezone = $timezone ?? new DateTimeZone('Asia/Karachi');
    }

    public static function statusLabel(string $stage): string {
        return match ($stage) {
            'pending_admission' => 'Form Sold - Pending Admission',
            'admitted' => 'Converted to Admission',
            'unpaid' => 'Unpaid',
            'unpaid_due' => 'Unpaid - Due',
            'unpaid_overdue' => 'Overdue / Ghosted',
            'cancelled' => 'Cancelled',
            default => 'All Status',
        };
    }

    public static function statusBadge(string $stage): string {
        return match ($stage) {
            'pending_admission' => 'text-bg-warning',
            'admitted' => 'text-bg-success',
            'unpaid' => 'text-bg-secondary',
            'unpaid_due' => 'text-bg-secondary',
            'unpaid_overdue' => 'text-bg-danger',
            'cancelled' => 'text-bg-light text-muted border',
            default => 'text-bg-light text-dark',
        };
    }

    public function getFilterOptions(): array {
        $sessions = [];
        $stmt = $this->conn->prepare("SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, session_name DESC");
        if ($stmt) {
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        $technologies = [];
        $stmt = $this->conn->prepare("SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ? ORDER BY t.name ASC");
        if ($stmt) {
            $stmt->bind_param('i', $this->institutionId);
            $stmt->execute();
            $technologies = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        return ['sessions' => $sessions, 'technologies' => $technologies];
    }

    public function build(array $params): array {
        $todayObj = new DateTime('now', $this->timezone);
        $dateTo = $this->strictDate(
            (string)($params['date_to'] ?? $todayObj->format('Y-m-d')),
            'Date To'
        );
        $dateFrom = $this->strictDate(
            (string)($params['date_from'] ?? (new DateTime($dateTo, $this->timezone))->modify('first day of this month')->format('Y-m-d')),
            'Date From'
        );
        if ($dateFrom > $dateTo) {
            throw new InvalidArgumentException('Date From cannot be after Date To.');
        }

        $sessionId = (int)($params['session_id'] ?? ($this->activeSessionId ?: 0));
        $technologyId = (int)($params['technology_id'] ?? 0);
        $status = trim((string)($params['status'] ?? 'all'));
        $validStatuses = ['all', 'pending_admission', 'admitted', 'unpaid', 'cancelled'];
        if (!in_array($status, $validStatuses, true)) {
            $status = 'all';
        }
        $range = trim((string)($params['range'] ?? ''));
        if (!in_array($range, ['today', 'week', 'month'], true)) {
            $range = '';
        }
        $dateBasis = trim((string)($params['date_basis'] ?? 'issue'));
        if (!in_array($dateBasis, ['issue', 'payment'], true)) {
            $dateBasis = 'issue';
        }
        $dateExpr = $dateBasis === 'payment' ? 'DATE(v.paid_at)' : 'v.issue_date';
        $todaySql = $todayObj->format('Y-m-d');
        $limit = max(1, min(2000, (int)($params['limit'] ?? 150)));
        $selectedProgramName = $technologyId > 0 ? $this->getProgramName($technologyId) : 'All Programs';

        $where = ['v.institution_id = ?', "{$dateExpr} BETWEEN ? AND ?"];
        $types = 'iss';
        $binds = [$this->institutionId, $dateFrom, $dateTo];
        if ($sessionId > 0) {
            $where[] = 'v.session_id = ?';
            $types .= 'i';
            $binds[] = $sessionId;
        }
        if ($technologyId > 0) {
            $where[] = $this->programExpr() . ' = ?';
            $types .= 'i';
            $binds[] = $technologyId;
        }

        $confirmedExpr = $this->confirmedExpr();
        $statusCondition = match ($status) {
            'pending_admission' => "v.status = 'paid' AND NOT ({$confirmedExpr})",
            'admitted' => $confirmedExpr,
            'unpaid' => "v.status = 'unpaid'",
            'cancelled' => "v.status = 'cancelled'",
            default => ''
        };
        if ($statusCondition !== '') {
            $where[] = $statusCondition;
        }
        $whereSql = implode(' AND ', $where);
        $joins = $this->baseJoins();

        $funnelRaw = $this->fetchOne(
            "SELECT
                COUNT(*) AS total_vouchers,
                SUM(CASE WHEN v.status != 'cancelled' THEN 1 ELSE 0 END) AS active_forms_issued,
                SUM(CASE WHEN v.status = 'unpaid' AND NOT ({$confirmedExpr}) THEN 1 ELSE 0 END) AS unpaid_ghosted,
                SUM(CASE WHEN v.status = 'unpaid' AND NOT ({$confirmedExpr}) AND v.due_date < '{$todaySql}' THEN 1 ELSE 0 END) AS unpaid_overdue,
                SUM(CASE WHEN v.status = 'unpaid' AND NOT ({$confirmedExpr}) AND (v.due_date IS NULL OR v.due_date >= '{$todaySql}') THEN 1 ELSE 0 END) AS unpaid_due,
                SUM(CASE WHEN v.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_vouchers,
                SUM(CASE WHEN v.status = 'paid' AND v.fee_verified = 1 THEN 1 ELSE 0 END) AS forms_sold,
                SUM(CASE WHEN v.status = 'paid' AND v.fee_verified = 1 AND NOT ({$confirmedExpr}) THEN 1 ELSE 0 END) AS pending_followup,
                SUM(CASE WHEN {$confirmedExpr} THEN 1 ELSE 0 END) AS admissions_confirmed,
                COALESCE(SUM(CASE WHEN v.status = 'paid' AND v.fee_verified = 1 THEN v.paid_amount ELSE 0 END), 0) AS form_revenue,
                COALESCE(SUM(CASE WHEN v.status = 'paid' AND v.fee_verified = 1 AND NOT ({$confirmedExpr}) THEN v.paid_amount ELSE 0 END), 0) AS pending_revenue,
                COALESCE(SUM(CASE WHEN {$confirmedExpr} AND v.fee_verified = 1 THEN v.paid_amount ELSE 0 END), 0) AS admitted_revenue
             FROM admission_form_vouchers v
             {$joins}
             WHERE {$whereSql}",
            $types,
            $binds
        );

        $totalVouchers = (int)($funnelRaw['total_vouchers'] ?? 0);
        $formsSold = (int)($funnelRaw['forms_sold'] ?? 0);
        $admissionsConfirmed = (int)($funnelRaw['admissions_confirmed'] ?? 0);
        $conversionRate = $formsSold > 0 ? round(($admissionsConfirmed / $formsSold) * 100, 1) : 0.0;
        $overallConversionRate = $conversionRate;

        if ($status !== 'all') {
            $baseWhere = ['v.institution_id = ?', "{$dateExpr} BETWEEN ? AND ?"];
            $baseTypes = 'iss';
            $baseBinds = [$this->institutionId, $dateFrom, $dateTo];
            if ($sessionId > 0) {
                $baseWhere[] = 'v.session_id = ?';
                $baseTypes .= 'i';
                $baseBinds[] = $sessionId;
            }
            if ($technologyId > 0) {
                $baseWhere[] = $this->programExpr() . ' = ?';
                $baseTypes .= 'i';
                $baseBinds[] = $technologyId;
            }
            $overallRaw = $this->fetchOne(
                "SELECT
                    SUM(CASE WHEN v.status = 'paid' AND v.fee_verified = 1 THEN 1 ELSE 0 END) AS forms_sold,
                    SUM(CASE WHEN {$confirmedExpr} THEN 1 ELSE 0 END) AS admissions_confirmed
                 FROM admission_form_vouchers v
                 {$joins}
                 WHERE " . implode(' AND ', $baseWhere),
                $baseTypes,
                $baseBinds
            );
            $baseSold = (int)($overallRaw['forms_sold'] ?? 0);
            $baseConfirmed = (int)($overallRaw['admissions_confirmed'] ?? 0);
            $overallConversionRate = $baseSold > 0 ? round(($baseConfirmed / $baseSold) * 100, 1) : 0.0;
        }

        $programFunnel = $this->fetchAll(
            "SELECT
                CASE WHEN td.id IS NULL THEN 'Not Selected' ELSE t.name END AS program_name,
                COUNT(*) AS forms_issued,
                SUM(CASE WHEN v.status = 'paid' AND v.fee_verified = 1 THEN 1 ELSE 0 END) AS forms_sold,
                SUM(CASE WHEN v.status = 'unpaid' AND NOT ({$confirmedExpr}) THEN 1 ELSE 0 END) AS unpaid_ghosted,
                SUM(CASE WHEN v.status = 'unpaid' AND NOT ({$confirmedExpr}) AND v.due_date < '{$todaySql}' THEN 1 ELSE 0 END) AS unpaid_overdue,
                SUM(CASE WHEN v.status = 'unpaid' AND NOT ({$confirmedExpr}) AND (v.due_date IS NULL OR v.due_date >= '{$todaySql}') THEN 1 ELSE 0 END) AS unpaid_due,
                SUM(CASE WHEN v.status = 'paid' AND v.fee_verified = 1 AND NOT ({$confirmedExpr}) THEN 1 ELSE 0 END) AS pending_admission,
                SUM(CASE WHEN {$confirmedExpr} THEN 1 ELSE 0 END) AS admissions_confirmed,
                COALESCE(SUM(CASE WHEN v.status = 'paid' AND v.fee_verified = 1 THEN v.paid_amount ELSE 0 END), 0) AS program_revenue
             FROM admission_form_vouchers v
             {$joins}
             WHERE {$whereSql}
             GROUP BY (CASE WHEN td.id IS NULL THEN 0 ELSE " . $this->programExpr() . " END), program_name
             ORDER BY forms_sold DESC, forms_issued DESC, program_name ASC",
            $types,
            $binds
        );

        $actionableLeads = $this->fetchAll(
            "SELECT
                v.id,
                v.token,
                v.voucher_no,
                v.candidate_name,
                v.father_name,
                v.phone,
                v.email,
                v.amount,
                v.paid_amount,
                v.status AS raw_status,
                v.student_id,
                v.issue_date,
                v.due_date,
                v.paid_at,
                CASE WHEN td.id IS NULL THEN 'Not Selected' ELSE t.name END AS program_name,
                s.roll_no AS linked_roll_no,
                s.username AS linked_username,
                s.class_name,
                s.section,
                sa.status AS admission_status,
                CASE
                    WHEN v.status = 'cancelled' THEN 'cancelled'
                    WHEN {$confirmedExpr} THEN 'admitted'
                    WHEN v.status = 'unpaid' AND v.due_date < '{$todaySql}' THEN 'unpaid_overdue'
                    WHEN v.status = 'unpaid' THEN 'unpaid_due'
                    ELSE 'pending_admission'
                END AS funnel_status
             FROM admission_form_vouchers v
             {$joins}
             WHERE {$whereSql}
             ORDER BY
                CASE
                    WHEN v.status = 'paid' AND NOT ({$confirmedExpr}) THEN 1
                    WHEN {$confirmedExpr} THEN 2
                    WHEN v.status = 'unpaid' THEN 3
                    ELSE 4
                END ASC,
                v.issue_date DESC,
                v.id DESC
             LIMIT ?",
            $types . 'i',
            array_merge($binds, [$limit])
        );

        $reservationWhere = [
            'sa.institution_id = ?',
            'sa.provisional_reference IS NOT NULL',
            "sa.status IN ('pending_payment', 'expired')",
            "(sa.status = 'expired' OR sa.seat_reserved_until <= DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 24 HOUR))",
        ];
        $reservationTypes = 'i';
        $reservationBinds = [$this->institutionId];
        if ($sessionId > 0) {
            $reservationWhere[] = 'sa.academic_session_id = ?';
            $reservationTypes .= 'i';
            $reservationBinds[] = $sessionId;
        }
        if ($technologyId > 0) {
            $reservationWhere[] = 'sa.technology_id = ?';
            $reservationTypes .= 'i';
            $reservationBinds[] = $technologyId;
        }
        $reservationAlerts = $this->fetchAll(
            "SELECT sa.id AS admission_id, sa.student_id, sa.provisional_reference,
                    sa.status AS admission_status, sa.seat_reserved_until,
                    s.name AS candidate_name, v.voucher_no, t.name AS program_name,
                    CASE
                        WHEN sa.status = 'expired' THEN 'expired'
                        WHEN sa.seat_reserved_until <= CURRENT_TIMESTAMP
                         AND EXISTS (
                            SELECT 1 FROM fee_payments p
                            WHERE p.institution_id = sa.institution_id
                              AND p.student_id = sa.student_id
                              AND p.status = 'captured'
                         ) THEN 'manual_review'
                        WHEN sa.seat_reserved_until <= CURRENT_TIMESTAMP THEN 'expired_unprocessed'
                        ELSE 'expiring'
                    END AS reservation_state
             FROM student_admissions sa
             JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
             LEFT JOIN admission_form_vouchers v ON v.student_id = sa.student_id AND v.institution_id = sa.institution_id
             LEFT JOIN technologies t ON t.id = sa.technology_id
             LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = sa.institution_id
             WHERE " . implode(' AND ', $reservationWhere) . "
             ORDER BY
                CASE
                    WHEN sa.status = 'expired' THEN 1
                    WHEN sa.seat_reserved_until <= CURRENT_TIMESTAMP THEN 2
                    ELSE 3
                END,
                sa.seat_reserved_until,
                sa.id",
            $reservationTypes,
            $reservationBinds
        );
        $reservationCounts = ['expiring' => 0, 'expired' => 0, 'manual_review' => 0];
        foreach ($reservationAlerts as $alert) {
            $state = (string)($alert['reservation_state'] ?? '');
            if ($state === 'expiring') {
                $reservationCounts['expiring']++;
            } elseif ($state === 'manual_review') {
                $reservationCounts['manual_review']++;
            } else {
                $reservationCounts['expired']++;
            }
        }

        $displayFormsIssued = $status === 'all'
            ? (int)($funnelRaw['active_forms_issued'] ?? 0)
            : $totalVouchers;

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'session_filter' => $sessionId,
            'technology_filter' => $technologyId,
            'status_filter' => $status,
            'range_filter' => $range,
            'date_basis' => $dateBasis,
            'selected_program_name' => $selectedProgramName,
            'actionable_total' => $totalVouchers,
            'actionable_limit' => $limit,
            'funnelKPIs' => [
                'forms_issued' => $displayFormsIssued,
                'total_vouchers' => $totalVouchers,
                'forms_sold' => $formsSold,
                'unpaid_ghosted' => (int)($funnelRaw['unpaid_ghosted'] ?? 0),
                'unpaid_overdue' => (int)($funnelRaw['unpaid_overdue'] ?? 0),
                'unpaid_due' => (int)($funnelRaw['unpaid_due'] ?? 0),
                'cancelled_vouchers' => (int)($funnelRaw['cancelled_vouchers'] ?? 0),
                'pending_followup' => (int)($funnelRaw['pending_followup'] ?? 0),
                'admissions_confirmed' => $admissionsConfirmed,
                'form_revenue' => (float)($funnelRaw['form_revenue'] ?? 0.0),
                'pending_revenue' => (float)($funnelRaw['pending_revenue'] ?? 0.0),
                'admitted_revenue' => (float)($funnelRaw['admitted_revenue'] ?? 0.0),
                'conversion_rate' => $overallConversionRate,
                'subset_conversion_rate' => $conversionRate,
            ],
            'programFunnel' => $programFunnel,
            'actionableLeads' => $actionableLeads,
            'reservationAlerts' => $reservationAlerts,
            'reservationCounts' => $reservationCounts,
        ];
    }

    private function strictDate(string $date, string $label): string {
        $value = trim($date);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->timezone);
        $errors = DateTimeImmutable::getLastErrors();
        $hasErrors = is_array($errors)
            && ((int)$errors['warning_count'] > 0 || (int)$errors['error_count'] > 0);
        if (!$dt || $hasErrors || $dt->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException("{$label} must be a valid date in YYYY-MM-DD format.");
        }
        return $value;
    }

    private function confirmedExpr(): string {
        $statuses = "'" . implode("','", self::CONFIRMED_ADMISSION_STATUSES) . "'";
        return "v.student_id IS NOT NULL AND v.student_id > 0 AND sa.id IS NOT NULL AND sa.status IN ({$statuses}) AND COALESCE(sa.admission_type, 'regular') <> 'promotion' AND COALESCE(sa.legacy_source, '') <> 'promotion_management'";
    }

    private function programExpr(): string {
        return "CASE WHEN " . $this->confirmedExpr() . " THEN COALESCE(sa.technology_id, v.technology_id) ELSE v.technology_id END";
    }

    private function baseJoins(): string {
        $programExpr = $this->programExpr();
        return "LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id
                    FROM student_admissions sa2
                    WHERE sa2.institution_id = v.institution_id
                      AND sa2.student_id = v.student_id
                      AND sa2.academic_session_id = v.session_id
                       AND COALESCE(sa2.admission_type, 'regular') <> 'promotion'
                       AND COALESCE(sa2.legacy_source, '') <> 'promotion_management'
                    ORDER BY CASE sa2.status
                        WHEN 'active' THEN 1
                        WHEN 'frozen' THEN 2
                        WHEN 'completed' THEN 3
                        WHEN 'pending_payment' THEN 4
                        WHEN 'cancelled' THEN 5
                        WHEN 'dropped_out' THEN 6
                        ELSE 99
                    END, sa2.id DESC
                    LIMIT 1
                )
                LEFT JOIN technologies t ON t.id = {$programExpr}
                LEFT JOIN departments td ON td.id = t.dept_id AND td.institution_id = v.institution_id
                LEFT JOIN students s ON s.id = v.student_id AND s.institution_id = v.institution_id";
    }

    private function fetchOne(string $sql, string $types, array $params): array {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return $row;
    }

    private function getProgramName(int $technologyId): string {
        $row = $this->fetchOne(
            "SELECT t.name
             FROM technologies t
             JOIN departments d ON d.id = t.dept_id
             WHERE t.id = ? AND d.institution_id = ?
             LIMIT 1",
            'ii',
            [$technologyId, $this->institutionId]
        );
        return (string)($row['name'] ?? 'Selected Program');
    }

    private function fetchAll(string $sql, string $types, array $params): array {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }
}
