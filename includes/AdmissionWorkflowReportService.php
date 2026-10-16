<?php
/**
 * Tenant-scoped admission workflow snapshot reporting.
 */
require_once __DIR__ . '/StudentService.php';
require_once __DIR__ . '/AdmissionPaymentGateService.php';

class AdmissionWorkflowReportService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $timezone;

    private const STAGES = ['all', 'awaiting_payment', 'details_missing', 'ready', 'confirmed'];
    private const HOLD_STATES = ['all', 'active', 'expiring', 'expired', 'none'];
    private const SHIFTS = ['all', 'Morning', 'Evening', 'Weekend', 'Other / Unmapped'];
    private const ADMISSION_TYPES = ['all', 'regular', 'direct_2nd_year', 'transfer'];
    private const EXCLUDED_SOURCES = [
        'foxpro_hierarchy_backfill',
        'scholaraims_pre_lifecycle',
        'addmition.dbf_excluded',
        'addmition.dbf_quarantine',
        'promotion_management',
    ];

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $timezone = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->timezone = $timezone ?? new DateTimeZone('Asia/Karachi');
    }

    public function getFilterOptions(): array {
        return [
            'sessions' => $this->fetchAll(
                'SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY start_date DESC, id DESC',
                'i',
                [$this->institutionId]
            ),
            'technologies' => $this->fetchAll(
                'SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ? ORDER BY t.name, t.id',
                'i',
                [$this->institutionId]
            ),
            'stages' => self::STAGES,
            'hold_states' => self::HOLD_STATES,
            'shifts' => self::SHIFTS,
            'admission_types' => self::ADMISSION_TYPES,
        ];
    }

    public function build(array $params): array {
        $filters = $this->resolveFilters($params);
        $records = $this->fetchRecords($filters);
        $studentIds = array_map(static fn(array $row): int => (int)$row['id'], $records);
        $payments = (new AdmissionPaymentGateService($this->conn, $this->institutionId, $this->timezone))
            ->getEligibilityForStudents($studentIds);
        $studentService = new StudentService($this->conn, $this->institutionId, $filters['session_id'], $this->timezone);
        $now = new DateTimeImmutable('now', $this->timezone);
        $expiringAt = $now->modify('+24 hours');
        $summary = [
            'awaiting_payment' => 0,
            'details_missing' => 0,
            'ready' => 0,
            'confirmed' => 0,
            'outstanding_required_amount' => 0.0,
            'holds' => ['active' => 0, 'expiring' => 0, 'expired' => 0, 'none' => 0],
            'history_recorded' => 0,
            'history_total' => count($records),
            'history_coverage_percent' => 0.0,
            'oldest_actionable_at' => null,
        ];
        $rows = [];
        foreach ($records as $record) {
            $readiness = null;
            $studentStatus = strtolower((string)$record['status']);
            if ($studentStatus === 'pending_payment') {
                $stage = 'awaiting_payment';
            } elseif ($studentStatus === 'pending_confirmation') {
                $readiness = $studentService->getAdmissionProfileReadiness($record);
                $stage = !empty($readiness['complete']) ? 'ready' : 'details_missing';
            } else {
                $stage = 'confirmed';
            }

            $holdState = 'none';
            $holdValue = trim((string)($record['seat_reserved_until'] ?? ''));
            if ($holdValue !== '') {
                $holdDate = new DateTimeImmutable($holdValue, $this->timezone);
                $holdState = $holdDate < $now ? 'expired' : ($holdDate <= $expiringAt ? 'expiring' : 'active');
            }
            $payment = $payments[(int)$record['id']] ?? [];
            $outstanding = 0.0;
            $nextDueDate = null;
            $seenInvoices = [];
            foreach (array_merge($payment['admission_invoices'] ?? [], $payment['tuition_first_invoices'] ?? []) as $invoice) {
                $invoiceId = (int)($invoice['invoice_id'] ?? 0);
                if ($invoiceId < 1 || isset($seenInvoices[$invoiceId])) continue;
                $seenInvoices[$invoiceId] = true;
                if (strtolower((string)($invoice['invoice_status'] ?? '')) === 'cancelled') continue;
                $outstanding += max(0.0, (float)$invoice['total_amount'] - (float)$invoice['paid_amount']);
                if ($nextDueDate === null && $outstanding > 0 && !empty($invoice['due_date'])) {
                    $nextDueDate = (string)$invoice['due_date'];
                }
            }
            $summary[$stage]++;
            if ($stage === 'awaiting_payment') $summary['outstanding_required_amount'] += $outstanding;
            $summary['holds'][$holdState]++;
            $stageEnteredAt = trim((string)($record['stage_entered_at'] ?? '')) ?: null;
            if ($stageEnteredAt !== null) {
                $summary['history_recorded']++;
                if ($stage !== 'confirmed' && ($summary['oldest_actionable_at'] === null || $stageEnteredAt < $summary['oldest_actionable_at'])) {
                    $summary['oldest_actionable_at'] = $stageEnteredAt;
                }
            }

            $rows[] = [
                'student_id' => (int)$record['id'],
                'admission_id' => (int)$record['admission_id'],
                'technology_id' => (int)($record['lifecycle_technology_id'] ?? 0),
                'admission_status' => (string)($record['admission_status'] ?? ''),
                'reference' => (string)($record['provisional_reference'] ?: $record['roll_number']),
                'student_name' => (string)$record['name'],
                'father_name' => (string)($record['father_name'] ?? ''),
                'phone' => (string)($record['phone'] ?? ''),
                'email' => (string)($record['email'] ?? ''),
                'technology_name' => (string)($record['technology_name'] ?? 'Unmapped Technology'),
                'shift' => $this->normalizedShift((string)$record['admission_shift']),
                'admission_type' => (string)$record['lifecycle_admission_type'],
                'stage' => $stage,
                'stage_label' => $this->stageLabel($stage),
                'missing_fields' => $readiness['missing_fields'] ?? [],
                'payment_eligible' => !empty($payment['eligible']),
                'payment_message' => (string)($payment['message'] ?? ''),
                'outstanding_required_amount' => round($outstanding, 2),
                'next_due_date' => $nextDueDate,
                'hold_state' => $holdState,
                'seat_reserved_until' => $holdValue !== '' ? $holdValue : null,
                'stage_entered_at' => $stageEnteredAt,
            ];
        }
        $summary['outstanding_required_amount'] = round($summary['outstanding_required_amount'], 2);
        $summary['history_coverage_percent'] = $summary['history_total'] > 0
            ? round(($summary['history_recorded'] / $summary['history_total']) * 100, 2)
            : 0.0;

        $filteredRows = array_values(array_filter($rows, static function (array $row) use ($filters): bool {
            return ($filters['stage'] === 'all' || $row['stage'] === $filters['stage'])
                && ($filters['hold_state'] === 'all' || $row['hold_state'] === $filters['hold_state']);
        }));
        return [
            'filters' => $filters,
            'metadata' => [
                'session' => $filters['session'],
                'generated_at' => $now->format(DateTimeInterface::ATOM),
                'history_duration_available' => $summary['history_total'] > 0 && $summary['history_recorded'] === $summary['history_total'],
                'count_basis' => 'First Year and direct-entry admissions in the selected session; promotions excluded',
            ],
            'summary' => $summary,
            'rows' => $filteredRows,
            'matching_records' => count($filteredRows),
        ];
    }

    /**
     * Build the read-only operational snapshot used by the Admissions dashboard.
     */
    public function buildDashboardSnapshot(): array {
        $report = $this->build([
            'session_id' => $this->activeSessionId ?: 0,
            'stage' => 'all',
            'hold_state' => 'all',
        ]);
        $summary = $report['summary'];
        $rows = $report['rows'];

        $actionable = array_values(array_filter(
            $rows,
            static fn(array $row): bool => ($row['stage'] ?? '') !== 'confirmed'
        ));
        $priority = static function (array $row): int {
            return match ((string)($row['hold_state'] ?? 'none')) {
                'expired' => 0,
                'expiring' => 1,
                default => match ((string)($row['stage'] ?? '')) {
                    'ready' => 2,
                    'details_missing' => 3,
                    default => 4,
                },
            };
        };
        usort($actionable, static function (array $left, array $right) use ($priority): int {
            $rank = $priority($left) <=> $priority($right);
            if ($rank !== 0) return $rank;
            return strcmp(
                (string)($left['seat_reserved_until'] ?? $left['stage_entered_at'] ?? '9999-12-31'),
                (string)($right['seat_reserved_until'] ?? $right['stage_entered_at'] ?? '9999-12-31')
            );
        });
        foreach ($actionable as &$row) {
            $row['priority_label'] = match ((string)($row['hold_state'] ?? 'none')) {
                'expired' => 'Hold Expired',
                'expiring' => 'Hold Expiring',
                default => (string)($row['stage_label'] ?? 'Action Required'),
            };
        }
        unset($row);

        $programs = [];
        $distribution = [];
        foreach ($rows as $row) {
            $technologyId = (int)($row['technology_id'] ?? 0);
            $technologyName = (string)($row['technology_name'] ?? 'Unmapped Technology');
            $shift = (string)($row['shift'] ?? 'Other / Unmapped');
            $programKey = $technologyId > 0 ? (string)$technologyId : 'unmapped';
            if (!isset($programs[$programKey])) {
                $programs[$programKey] = [
                    'technology_id' => $technologyId,
                    'technology_name' => $technologyName,
                    'confirmed' => 0,
                    'provisional' => 0,
                ];
            }
            if (in_array((string)($row['admission_status'] ?? ''), ['active', 'frozen'], true)) {
                $programs[$programKey]['confirmed']++;
            } elseif (in_array((string)($row['stage'] ?? ''), ['details_missing', 'ready'], true)
                || in_array((string)($row['hold_state'] ?? ''), ['active', 'expiring'], true)) {
                $programs[$programKey]['provisional']++;
            }

            $distributionKey = $programKey . '|' . $shift;
            if (!isset($distribution[$distributionKey])) {
                $distribution[$distributionKey] = [
                    'technology_name' => $technologyName,
                    'shift' => $shift,
                    'confirmed' => 0,
                    'provisional' => 0,
                    'total' => 0,
                ];
            }
            $distribution[$distributionKey]['total']++;
            $distribution[$distributionKey][($row['stage'] ?? '') === 'confirmed' ? 'confirmed' : 'provisional']++;
        }

        $capacityRows = $this->fetchAll(
            "SELECT t.id, t.name, t.seat_capacity,
                    COUNT(DISTINCT CASE
                        WHEN r.status = 'approved' AND r.student_id IS NULL AND r.archived_at IS NULL THEN r.id
                    END) AS online_reservations
             FROM technologies t
             JOIN departments d ON d.id = t.dept_id
             LEFT JOIN reg_submissions r ON r.technology_id = t.id AND r.session_id = ?
             WHERE d.institution_id = ?
             GROUP BY t.id, t.name, t.seat_capacity
             ORDER BY t.name, t.id",
            'ii',
            [(int)$report['filters']['session_id'], $this->institutionId]
        );
        $capacity = [];
        foreach ($capacityRows as $capacityRow) {
            $key = (string)(int)$capacityRow['id'];
            $counts = $programs[$key] ?? ['confirmed' => 0, 'provisional' => 0];
            $limit = (int)$capacityRow['seat_capacity'];
            $onlineReservations = (int)$capacityRow['online_reservations'];
            $occupied = (int)$counts['confirmed'] + (int)$counts['provisional'] + $onlineReservations;
            $capacity[] = [
                'technology_id' => (int)$capacityRow['id'],
                'technology_name' => (string)$capacityRow['name'],
                'seat_capacity' => $limit,
                'confirmed' => (int)$counts['confirmed'],
                'provisional' => (int)$counts['provisional'],
                'online_reservations' => $onlineReservations,
                'occupied' => $occupied,
                'available' => $limit > 0 ? max(0, $limit - $occupied) : null,
                'utilization_percent' => $limit > 0 ? round(($occupied / $limit) * 100, 1) : null,
            ];
        }
        usort($capacity, static function (array $left, array $right): int {
            $leftUsage = $left['utilization_percent'] ?? -1;
            $rightUsage = $right['utilization_percent'] ?? -1;
            return $rightUsage <=> $leftUsage ?: strcmp($left['technology_name'], $right['technology_name']);
        });
        $distribution = array_values($distribution);
        usort($distribution, static function (array $left, array $right): int {
            return (int)$right['total'] <=> (int)$left['total']
                ?: strcmp($left['technology_name'] . $left['shift'], $right['technology_name'] . $right['shift']);
        });

        $online = $this->fetchOne(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN r.status = 'pending' THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN r.status = 'approved' THEN 1 ELSE 0 END) AS approved,
                    SUM(CASE WHEN r.status = 'rejected' THEN 1 ELSE 0 END) AS rejected
             FROM reg_submissions r
             JOIN academic_sessions s ON s.id = r.session_id
             WHERE r.session_id = ? AND s.institution_id = ?",
            'ii',
            [(int)$report['filters']['session_id'], $this->institutionId]
        ) ?? [];

        $totalLifecycle = (int)$summary['awaiting_payment'] + (int)$summary['details_missing']
            + (int)$summary['ready'] + (int)$summary['confirmed'];

        return [
            'session' => $report['metadata']['session'],
            'summary' => array_merge($summary, [
                'total_lifecycle' => $totalLifecycle,
                'active_holds' => (int)$summary['holds']['active'] + (int)$summary['holds']['expiring'],
                'conversion_percent' => $totalLifecycle > 0
                    ? round(((int)$summary['confirmed'] / $totalLifecycle) * 100, 1)
                    : 0.0,
            ]),
            'action_queue' => array_slice($actionable, 0, 8),
            'program_capacity' => array_slice($capacity, 0, 8),
            'program_distribution' => array_slice($distribution, 0, 6),
            'online_applications' => [
                'total' => (int)($online['total'] ?? 0),
                'pending' => (int)($online['pending'] ?? 0),
                'approved' => (int)($online['approved'] ?? 0),
                'rejected' => (int)($online['rejected'] ?? 0),
            ],
            'metadata' => $report['metadata'],
        ];
    }

    private function resolveFilters(array $params): array {
        $sessionId = $this->id($params['session_id'] ?? ($this->activeSessionId ?: 0), 'Academic session', false);
        $session = $this->fetchOne('SELECT id, session_name FROM academic_sessions WHERE id = ? AND institution_id = ?', 'ii', [$sessionId, $this->institutionId]);
        if (!$session) throw new InvalidArgumentException('Select a valid academic session.');
        $technologyId = $this->id($params['technology_id'] ?? 0, 'Technology', true);
        $technology = null;
        if ($technologyId > 0) {
            $technology = $this->fetchOne('SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE t.id = ? AND d.institution_id = ?', 'ii', [$technologyId, $this->institutionId]);
            if (!$technology) throw new InvalidArgumentException('Select a valid technology for this institution.');
        }
        $stage = (string)($params['stage'] ?? 'all');
        $holdState = (string)($params['hold_state'] ?? 'all');
        $shift = (string)($params['shift'] ?? 'all');
        $admissionType = (string)($params['admission_type'] ?? 'all');
        if (!in_array($stage, self::STAGES, true)) throw new InvalidArgumentException('Invalid workflow stage.');
        if (!in_array($holdState, self::HOLD_STATES, true)) throw new InvalidArgumentException('Invalid hold state.');
        if (!in_array($shift, self::SHIFTS, true)) throw new InvalidArgumentException('Invalid shift.');
        if (!in_array($admissionType, self::ADMISSION_TYPES, true)) throw new InvalidArgumentException('Invalid admission type.');
        return [
            'session_id' => $sessionId,
            'session' => $session,
            'technology_id' => $technologyId,
            'technology_name' => $technology['name'] ?? null,
            'stage' => $stage,
            'hold_state' => $holdState,
            'shift' => $shift,
            'admission_type' => $admissionType,
            'search' => substr(trim((string)($params['search'] ?? '')), 0, 100),
        ];
    }

    private function fetchRecords(array $filters): array {
        $sourcePlaceholders = implode(',', array_fill(0, count(self::EXCLUDED_SOURCES), '?'));
        $where = [
            'ranked.canonical_rank = 1',
            "ranked.admission_status IN ('pending_payment','pending_confirmation','active','frozen','completed')",
            "((ranked.admission_status IN ('pending_payment','pending_confirmation') AND ranked.student_status = ranked.admission_status) OR (ranked.admission_status IN ('active','frozen','completed') AND ranked.student_status = 'active'))",
        ];
        $types = 'ii' . str_repeat('s', count(self::EXCLUDED_SOURCES));
        $binds = [$this->institutionId, $filters['session_id'], ...self::EXCLUDED_SOURCES];
        if ($filters['technology_id'] > 0) {
            $where[] = 'ranked.lifecycle_technology_id = ?';
            $types .= 'i';
            $binds[] = $filters['technology_id'];
        }
        if ($filters['admission_type'] !== 'all') {
            $where[] = 'ranked.lifecycle_admission_type = ?';
            $types .= 's';
            $binds[] = $filters['admission_type'];
        }
        if ($filters['shift'] !== 'all') {
            $where[] = "CASE WHEN LOWER(TRIM(ranked.admission_shift)) = 'morning' THEN 'Morning' WHEN LOWER(TRIM(ranked.admission_shift)) = 'evening' THEN 'Evening' WHEN LOWER(TRIM(ranked.admission_shift)) = 'weekend' THEN 'Weekend' ELSE 'Other / Unmapped' END = ?";
            $types .= 's';
            $binds[] = $filters['shift'];
        }
        if ($filters['search'] !== '') {
            $where[] = '(ranked.name LIKE ? OR ranked.father_name LIKE ? OR ranked.phone LIKE ? OR ranked.email LIKE ? OR ranked.roll_number LIKE ? OR ranked.provisional_reference LIKE ?)';
            $term = '%' . $filters['search'] . '%';
            $types .= 'ssssss';
            array_push($binds, $term, $term, $term, $term, $term, $term);
        }
        $sql = "SELECT ranked.*
            FROM (
                SELECT s.*, sa.id AS admission_id, sa.roll_number, sa.provisional_reference,
                    sa.technology_id AS lifecycle_technology_id, sa.shift AS admission_shift,
                    sa.admission_type AS lifecycle_admission_type,
                    sa.status AS admission_status, sa.seat_reserved_until,
                    t.name AS technology_name,
                    (SELECT MAX(h.created_at) FROM student_admission_status_history h
                     WHERE h.institution_id = sa.institution_id AND h.admission_id = sa.id AND h.status_after = sa.status) AS stage_entered_at,
                    s.status AS student_status,
                    ROW_NUMBER() OVER (PARTITION BY sa.student_id ORDER BY sa.id DESC) AS canonical_rank
                FROM student_admissions sa
                JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
                LEFT JOIN (technologies t JOIN departments d ON d.id = t.dept_id)
                  ON t.id = sa.technology_id AND d.institution_id = sa.institution_id
                WHERE sa.institution_id = ? AND sa.academic_session_id = ?
                  AND COALESCE(sa.admission_type, 'regular') <> 'promotion'
                  AND (sa.legacy_source IS NULL OR sa.legacy_source NOT IN ({$sourcePlaceholders}))
            ) ranked
            WHERE " . implode(' AND ', $where) . '
            ORDER BY FIELD(ranked.student_status, \'pending_payment\', \'pending_confirmation\', \'active\'), ranked.seat_reserved_until, ranked.name, ranked.admission_id';
        return $this->fetchAll($sql, $types, $binds);
    }

    private function normalizedShift(string $shift): string {
        return match (strtolower(trim($shift))) {
            'morning' => 'Morning',
            'evening' => 'Evening',
            'weekend' => 'Weekend',
            default => 'Other / Unmapped',
        };
    }

    public function stageLabel(string $stage): string {
        return match ($stage) {
            'awaiting_payment' => 'Awaiting Payment',
            'details_missing' => 'Details Missing',
            'ready' => 'Ready to Confirm',
            'confirmed' => 'Confirmed',
            default => 'All Stages',
        };
    }

    private function id(mixed $value, string $label, bool $allowZero): int {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $allowZero ? 0 : 1]]);
        if ($id === false) throw new InvalidArgumentException($label . ' must be a valid numeric identifier.');
        return (int)$id;
    }

    private function fetchOne(string $sql, string $types, array $binds): ?array {
        return $this->fetchAll($sql, $types, $binds)[0] ?? null;
    }

    private function fetchAll(string $sql, string $types, array $binds): array {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare admission workflow report query: ' . $this->conn->error);
        if ($types !== '') $stmt->bind_param($types, ...$binds);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to run admission workflow report query: ' . $error);
        }
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }
}
