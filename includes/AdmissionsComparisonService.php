<?php
require_once __DIR__ . '/AcademicShiftService.php';
/**
 * Tenant-scoped actual-admissions comparison reporting.
 */
class AdmissionsComparisonService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $timezone;

    private const STATUS_SCOPES = [
        'confirmed' => ['active', 'frozen', 'completed'],
        'provisional' => ['provisional', 'pending_payment', 'pending_confirmation'],
        'all_lifecycle' => ['active', 'frozen', 'completed', 'provisional', 'pending_payment', 'pending_confirmation'],
    ];
    private const ADMISSION_TYPES = ['all', 'regular', 'direct_2nd_year', 'transfer'];
    private function shiftOptions(): array {
        return array_merge(['all'], AcademicShiftService::names($this->conn, $this->institutionId, true), ['Other / Unmapped']);
    }
    private const BREAKDOWNS = ['technology_shift', 'city', 'grade'];
    private const ACADEMIC_GRADES = ['A++', 'A+', 'A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'U'];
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
                'SELECT id, session_name, start_date, end_date, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY start_date DESC, id DESC',
                'i',
                [$this->institutionId]
            ),
            'technologies' => $this->technologies(0),
            'status_scopes' => [
                ['value' => 'confirmed', 'label' => 'Confirmed admissions'],
                ['value' => 'provisional', 'label' => 'Provisional admissions'],
                ['value' => 'all_lifecycle', 'label' => 'Confirmed and provisional'],
            ],
            'admission_types' => self::ADMISSION_TYPES,
            'shifts' => $this->shiftOptions(),
            'modes' => ['same_point', 'full_session'],
            'breakdowns' => self::BREAKDOWNS,
            'grades' => array_merge(['all'], self::ACADEMIC_GRADES, ['not_recorded']),
        ];
    }

    public function build(array $params): array {
        $filters = $this->resolveFilters($params);
        return $this->buildComparison($filters);
    }

    public function buildSingleSession(array $params): array {
        $filters = $this->resolveSingleFilters($params);
        $comparison = $this->buildComparison($filters);
        $isCity = $filters['breakdown'] === 'city';
        $isGrade = $filters['breakdown'] === 'grade';
        $rows = array_map(static function (array $row) use ($isCity, $isGrade): array {
            $single = [
                'count' => (int)$row['current_count'],
                'share_percent' => (float)$row['current_share_percent'],
            ];
            if ($isCity) {
                $single['city_name'] = (string)$row['city_name'];
            } elseif ($isGrade) {
                $single['grade_name'] = (string)$row['grade_name'];
            } else {
                $single['technology_id'] = (int)$row['technology_id'];
                $single['technology_name'] = (string)$row['technology_name'];
                $single['shift'] = (string)$row['shift'];
            }
            return $single;
        }, $comparison['rows']);
        $subtotals = array_map(static fn(array $row): array => [
            'technology_id' => (int)$row['technology_id'],
            'technology_name' => (string)$row['technology_name'],
            'count' => (int)$row['current_count'],
        ], $comparison['subtotals']);

        return [
            'filters' => [
                'session_id' => (int)$filters['current_session']['id'],
                'as_of_date' => $filters['as_of_date'],
                'status_scope' => $filters['status_scope'],
                'technology_id' => $filters['technology_id'],
                'shift' => $filters['shift'],
                'admission_type' => $filters['admission_type'],
                'grade' => $filters['grade'],
                'breakdown' => $filters['breakdown'],
            ],
            'metadata' => [
                'session' => $filters['current_session'],
                'cutoff' => $filters['current_cutoff'],
                'status_label' => $this->statusLabel($filters['status_scope']),
                'count_basis' => 'First Year and direct-entry admissions per session; promotions excluded',
                'city_source' => $comparison['metadata']['city_source'] ?? null,
                'city_coverage' => isset($comparison['metadata']['city_coverage']) ? [
                    'recorded' => $comparison['metadata']['city_coverage']['current_recorded'],
                    'total' => $comparison['metadata']['city_coverage']['current_total'],
                    'percent' => $comparison['metadata']['city_coverage']['current_percent'],
                ] : null,
                'grade_coverage' => isset($comparison['metadata']['grade_coverage']) ? [
                    'recorded' => $comparison['metadata']['grade_coverage']['current_recorded'],
                    'total' => $comparison['metadata']['grade_coverage']['current_total'],
                    'percent' => $comparison['metadata']['grade_coverage']['current_percent'],
                ] : null,
                'generated_at' => $comparison['metadata']['generated_at'],
            ],
            'rows' => $rows,
            'subtotals' => $subtotals,
            'totals' => ['count' => (int)$comparison['totals']['current_count']],
        ];
    }

    private function buildComparison(array $filters): array {
        $aggregates = $this->fetchAggregates($filters);
        if ($filters['breakdown'] === 'city') {
            return $this->buildCityComparison($filters, $aggregates);
        }
        if ($filters['breakdown'] === 'grade') {
            return $this->buildGradeComparison($filters, $aggregates);
        }
        $technologies = $this->technologies($filters['technology_id']);
        // Keep the legacy report columns until a campus configures its own shifts.
        $setup = $this->fetchOne('SELECT academic_shifts FROM institutions WHERE id = ?', 'i', [$this->institutionId]);
        $shiftNames = isset($setup['academic_shifts'])
            ? AcademicShiftService::names($this->conn, $this->institutionId) : ['Morning', 'Evening'];
        foreach ($aggregates as $row) {
            $shift = (string)$row['shift_group'];
            if (!in_array($shift, $shiftNames, true)) {
                $shiftNames[] = $shift;
            }
        }
        if ($filters['shift'] !== 'all' && !in_array($filters['shift'], $shiftNames, true)) {
            $shiftNames[] = $filters['shift'];
        }
        if ($filters['shift'] !== 'all') {
            $shiftNames = [$filters['shift']];
        }

        $counts = [];
        $hasUnmappedTechnology = false;
        foreach ($aggregates as $row) {
            $technologyId = (int)($row['technology_id'] ?? 0);
            if ($technologyId < 1 || !$this->containsTechnology($technologies, $technologyId)) {
                $technologyId = 0;
                $hasUnmappedTechnology = true;
            }
            $sessionId = (int)$row['academic_session_id'];
            $shift = (string)$row['shift_group'];
            $counts[$sessionId][$technologyId][$shift] = ($counts[$sessionId][$technologyId][$shift] ?? 0) + (int)$row['student_count'];
        }
        if ($hasUnmappedTechnology && $filters['technology_id'] === 0) {
            $technologies[] = ['id' => 0, 'name' => 'Unmapped Technology'];
        }

        $rows = [];
        $subtotals = [];
        $totals = ['previous_count' => 0, 'current_count' => 0];
        foreach ($technologies as $technology) {
            $technologyId = (int)$technology['id'];
            $subtotal = ['technology_id' => $technologyId, 'technology_name' => (string)$technology['name'], 'previous_count' => 0, 'current_count' => 0];
            foreach ($shiftNames as $shift) {
                $previous = $counts[$filters['comparison_session']['id']][$technologyId][$shift] ?? 0;
                $current = $counts[$filters['current_session']['id']][$technologyId][$shift] ?? 0;
                $rows[] = $this->comparisonRow($technologyId, (string)$technology['name'], $shift, $previous, $current, 0);
                $subtotal['previous_count'] += $previous;
                $subtotal['current_count'] += $current;
            }
            $subtotals[] = $this->withChange($subtotal);
            $totals['previous_count'] += $subtotal['previous_count'];
            $totals['current_count'] += $subtotal['current_count'];
        }

        foreach ($rows as &$row) {
            $row['current_share_percent'] = $totals['current_count'] > 0
                ? round(($row['current_count'] / $totals['current_count']) * 100, 2)
                : 0.0;
        }
        unset($row);

        return [
            'filters' => [
                'current_session_id' => $filters['current_session']['id'],
                'comparison_session_id' => $filters['comparison_session']['id'],
                'mode' => $filters['mode'],
                'as_of_date' => $filters['as_of_date'],
                'status_scope' => $filters['status_scope'],
                'technology_id' => $filters['technology_id'],
                'shift' => $filters['shift'],
                'admission_type' => $filters['admission_type'],
                'grade' => $filters['grade'],
                'breakdown' => $filters['breakdown'],
            ],
            'metadata' => [
                'current_session' => $filters['current_session'],
                'comparison_session' => $filters['comparison_session'],
                'current_cutoff' => $filters['current_cutoff'],
                'comparison_cutoff' => $filters['comparison_cutoff'],
                'elapsed_days' => $filters['elapsed_days'],
                'mode_label' => $filters['mode_label'],
                'status_label' => $this->statusLabel($filters['status_scope']),
                'count_basis' => 'First Year and direct-entry admissions per session; promotions excluded',
                'generated_at' => (new DateTimeImmutable('now', $this->timezone))->format(DateTimeInterface::ATOM),
            ],
            'rows' => $rows,
            'subtotals' => $subtotals,
            'totals' => $this->withChange($totals),
        ];
    }

    private function resolveSingleFilters(array $params): array {
        $sessionId = $this->filterId($params['session_id'] ?? ($this->activeSessionId ?: 0), 'Academic session', false);
        $session = $this->session($sessionId);
        if (!$session) {
            throw new InvalidArgumentException('Select a valid academic session.');
        }
        $start = $this->date((string)$session['start_date'], 'Academic session start date');
        $end = $this->date((string)$session['end_date'], 'Academic session end date');
        $today = new DateTimeImmutable('today', $this->timezone);
        if ($end < $start || $start > $today) {
            throw new InvalidArgumentException('Academic session boundaries are invalid or the session has not started yet.');
        }
        $asOf = isset($params['as_of_date']) && (string)$params['as_of_date'] !== ''
            ? $this->date((string)$params['as_of_date'], 'As-of date')
            : ($end < $today ? $end : $today);
        if ($asOf < $start || $asOf > $today) {
            throw new InvalidArgumentException('As-of date must fall between the session start and today.');
        }
        $cutoff = $asOf > $end ? $end : $asOf;
        $statusScope = (string)($params['status_scope'] ?? 'confirmed');
        if (!isset(self::STATUS_SCOPES[$statusScope])) throw new InvalidArgumentException('Invalid admission status scope.');
        $admissionType = (string)($params['admission_type'] ?? 'all');
        if (!in_array($admissionType, self::ADMISSION_TYPES, true)) throw new InvalidArgumentException('Invalid admission type.');
        $shift = (string)($params['shift'] ?? 'all');
        if (!in_array($shift, $this->shiftOptions(), true)) throw new InvalidArgumentException('Invalid shift.');
        $technologyId = $this->filterId($params['technology_id'] ?? 0, 'Technology', true);
        if ($technologyId > 0 && !$this->technologies($technologyId)) throw new InvalidArgumentException('Select a valid technology for this institution.');
        $breakdown = (string)($params['breakdown'] ?? 'technology_shift');
        if (!in_array($breakdown, self::BREAKDOWNS, true)) throw new InvalidArgumentException('Invalid admissions breakdown.');
        $grade = $this->resolveGradeFilter($params['grade'] ?? 'all');

        return [
            'current_session' => $session,
            'comparison_session' => $session,
            'mode' => 'single_session',
            'as_of_date' => $cutoff->format('Y-m-d'),
            'status_scope' => $statusScope,
            'statuses' => self::STATUS_SCOPES[$statusScope],
            'technology_id' => $technologyId,
            'shift' => $shift,
            'admission_type' => $admissionType,
            'grade' => $grade,
            'breakdown' => $breakdown,
            'current_cutoff' => $cutoff->format('Y-m-d'),
            'comparison_cutoff' => $cutoff->format('Y-m-d'),
            'elapsed_days' => null,
            'mode_label' => 'Single-session intake through selected date',
        ];
    }

    public function auditCityCoverage(array $params = []): array {
        $sessionId = $this->filterId($params['session_id'] ?? 0, 'Academic session', true);
        $sessions = $sessionId > 0 ? array_filter([$this->session($sessionId)]) : $this->getFilterOptions()['sessions'];
        if ($sessionId > 0 && empty($sessions)) {
            throw new InvalidArgumentException('Select a valid academic session.');
        }

        $results = [];
        $unresolved = [];
        foreach ($sessions as $session) {
            try {
                $report = $this->buildSingleSession([
                    'session_id' => (int)$session['id'],
                    'status_scope' => 'confirmed',
                    'breakdown' => 'city',
                ]);
            } catch (InvalidArgumentException $e) {
                if ($sessionId > 0) throw $e;
                continue;
            }
            $coverage = $report['metadata']['city_coverage'];
            $sessionUnresolved = $this->unresolvedCityRows((int)$session['id'], (string)$report['metadata']['cutoff']);
            $notRecorded = (int)$coverage['total'] - (int)$coverage['recorded'];
            if (count($sessionUnresolved) !== $notRecorded) {
                throw new RuntimeException('City coverage audit did not reconcile to the canonical admissions cohort.');
            }
            $results[] = [
                'session_id' => (int)$session['id'],
                'session_name' => (string)$session['session_name'],
                'cutoff' => (string)$report['metadata']['cutoff'],
                'confirmed_admissions' => (int)$coverage['total'],
                'city_recorded' => (int)$coverage['recorded'],
                'not_recorded' => $notRecorded,
                'coverage_percent' => (float)$coverage['percent'],
            ];
            array_push($unresolved, ...$sessionUnresolved);
        }

        $reviewSources = ['domicile_town' => 0, 'residential_city' => 0, 'none' => 0];
        foreach ($unresolved as $row) $reviewSources[$row['review_source']]++;
        return [
            'generated_at' => (new DateTimeImmutable('now', $this->timezone))->format(DateTimeInterface::ATOM),
            'institution_id' => $this->institutionId,
            'city_source' => 'students.domicile_district',
            'write_operations' => 0,
            'policy' => 'Structured values are review clues only; no automatic backfill is approved.',
            'sessions' => $results,
            'summary' => [
                'confirmed_admissions' => array_sum(array_column($results, 'confirmed_admissions')),
                'city_recorded' => array_sum(array_column($results, 'city_recorded')),
                'not_recorded' => count($unresolved),
                'review_sources' => $reviewSources,
            ],
            'unresolved' => $unresolved,
        ];
    }

    private function unresolvedCityRows(int $sessionId, string $cutoff): array {
        $sourcePlaceholders = implode(',', array_fill(0, count(self::EXCLUDED_SOURCES), '?'));
        $types = 'iis' . str_repeat('s', count(self::EXCLUDED_SOURCES));
        $binds = [$this->institutionId, $sessionId, $cutoff, ...self::EXCLUDED_SOURCES];
        $residentialProvince = $this->columnExists('students', 'residential_province') ? 's.residential_province' : "''";
        $residentialCity = $this->columnExists('students', 'residential_city') ? 's.residential_city' : "''";
        $rows = $this->fetchAll(
            "SELECT ranked.student_id, ranked.reference, ranked.student_name, ranked.legacy_source,
                    ranked.domicile_province, ranked.domicile_town,
                    ranked.residential_province, ranked.residential_city
             FROM (
                 SELECT sa.student_id,
                     COALESCE(NULLIF(sa.provisional_reference, ''), NULLIF(sa.roll_number, ''), s.roll_no) AS reference,
                     s.name AS student_name, sa.legacy_source,
                     s.domicile_province, s.domicile_district, s.domicile_town,
                     {$residentialProvince} AS residential_province, {$residentialCity} AS residential_city,
                     ROW_NUMBER() OVER (
                         PARTITION BY sa.academic_session_id, sa.student_id
                         ORDER BY CASE sa.status WHEN 'active' THEN 1 WHEN 'frozen' THEN 2 WHEN 'completed' THEN 3 ELSE 4 END,
                             COALESCE(sa.confirmed_at, sa.created_at) DESC, sa.id DESC
                     ) AS canonical_rank
                 FROM student_admissions sa
                 JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
                 WHERE sa.institution_id = ? AND sa.academic_session_id = ? AND sa.admission_date <= ?
                   AND sa.status IN ('active','frozen','completed')
                   AND COALESCE(sa.admission_type, 'regular') <> 'promotion'
                   AND (sa.legacy_source IS NULL OR sa.legacy_source NOT IN ({$sourcePlaceholders}))
             ) ranked
             WHERE ranked.canonical_rank = 1 AND TRIM(COALESCE(ranked.domicile_district, '')) = ''
             ORDER BY ranked.student_name, ranked.student_id",
            $types,
            $binds
        );
        return array_map(static function (array $row) use ($sessionId): array {
            $domicileTown = trim((string)($row['domicile_town'] ?? ''));
            $residentialCity = trim((string)($row['residential_city'] ?? ''));
            $reviewSource = $domicileTown !== '' ? 'domicile_town' : ($residentialCity !== '' ? 'residential_city' : 'none');
            return [
                'session_id' => $sessionId,
                'student_id' => (int)$row['student_id'],
                'reference' => (string)$row['reference'],
                'student_name' => (string)$row['student_name'],
                'legacy_source' => (string)($row['legacy_source'] ?? ''),
                'review_source' => $reviewSource,
                'review_value' => $reviewSource === 'domicile_town' ? $domicileTown : ($reviewSource === 'residential_city' ? $residentialCity : ''),
                'domicile_province' => (string)($row['domicile_province'] ?? ''),
                'residential_province' => (string)($row['residential_province'] ?? ''),
            ];
        }, $rows);
    }

    private function columnExists(string $table, string $column): bool {
        return $this->fetchOne(
            'SELECT 1 AS found FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1',
            'ss',
            [$table, $column]
        ) !== null;
    }

    public function explain(array $params): array {
        $filters = $this->resolveFilters($params);
        [$sql, $types, $binds] = $this->aggregateQuery($filters);
        return $this->fetchAll('EXPLAIN ' . $sql, $types, $binds);
    }

    private function resolveFilters(array $params): array {
        $currentId = $this->filterId($params['current_session_id'] ?? ($this->activeSessionId ?: 0), 'Current session', false);
        $current = $this->session($currentId);
        if (!$current) {
            throw new InvalidArgumentException('Select a valid current academic session.');
        }
        $comparisonId = $this->filterId($params['comparison_session_id'] ?? 0, 'Comparison session', true);
        $comparison = $comparisonId > 0 ? $this->session($comparisonId) : $this->previousSession((string)$current['start_date']);
        if (!$comparison || (int)$comparison['id'] === (int)$current['id'] || $comparison['end_date'] >= $current['start_date']) {
            throw new InvalidArgumentException('Select an earlier comparison academic session.');
        }

        $mode = (string)($params['mode'] ?? 'same_point');
        if (!in_array($mode, ['same_point', 'full_session'], true)) {
            throw new InvalidArgumentException('Invalid comparison mode.');
        }
        $statusScope = (string)($params['status_scope'] ?? 'confirmed');
        if (!isset(self::STATUS_SCOPES[$statusScope])) {
            throw new InvalidArgumentException('Invalid admission status scope.');
        }
        $admissionType = (string)($params['admission_type'] ?? 'all');
        if (!in_array($admissionType, self::ADMISSION_TYPES, true)) {
            throw new InvalidArgumentException('Invalid admission type.');
        }
        $shift = (string)($params['shift'] ?? 'all');
        if (!in_array($shift, $this->shiftOptions(), true)) {
            throw new InvalidArgumentException('Invalid shift.');
        }
        $technologyId = $this->filterId($params['technology_id'] ?? 0, 'Technology', true);
        if ($technologyId > 0 && !$this->technologies($technologyId)) {
            throw new InvalidArgumentException('Select a valid technology for this institution.');
        }
        $breakdown = (string)($params['breakdown'] ?? 'technology_shift');
        if (!in_array($breakdown, self::BREAKDOWNS, true)) {
            throw new InvalidArgumentException('Invalid admissions breakdown.');
        }
        $grade = $this->resolveGradeFilter($params['grade'] ?? 'all');

        $currentStart = $this->date((string)$current['start_date'], 'Current session start date');
        $currentEnd = $this->date((string)$current['end_date'], 'Current session end date');
        $comparisonStart = $this->date((string)$comparison['start_date'], 'Comparison session start date');
        $comparisonEnd = $this->date((string)$comparison['end_date'], 'Comparison session end date');
        $today = new DateTimeImmutable('today', $this->timezone);
        if ($currentEnd < $currentStart || $comparisonEnd < $comparisonStart) {
            throw new InvalidArgumentException('Academic session boundaries are invalid.');
        }
        if ($currentStart > $today) {
            throw new InvalidArgumentException('Current academic session has not started yet.');
        }

        $elapsedDays = null;
        if ($mode === 'full_session') {
            $currentCutoff = $currentEnd < $today ? $currentEnd : $today;
            $comparisonCutoff = $comparisonEnd;
            $asOfDate = null;
            $modeLabel = $currentEnd > $today
                ? 'Completed prior session vs current intake to date'
                : 'Full-session comparison';
        } else {
            $asOfDate = $this->date((string)($params['as_of_date'] ?? (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d')), 'As-of date');
            if ($asOfDate < $currentStart) {
                throw new InvalidArgumentException('As-of date cannot be before the current session starts.');
            }
            if ($asOfDate > $today) {
                throw new InvalidArgumentException('As-of date cannot be in the future.');
            }
            $currentCutoff = $asOfDate > $currentEnd ? $currentEnd : $asOfDate;
            $elapsedDays = (int)$currentStart->diff($currentCutoff)->format('%a');
            $comparisonCutoff = $comparisonStart->modify('+' . $elapsedDays . ' days');
            if ($comparisonCutoff > $comparisonEnd) {
                $comparisonCutoff = $comparisonEnd;
            }
            $asOfDate = $asOfDate->format('Y-m-d');
            $modeLabel = 'Equivalent elapsed-time comparison';
        }

        return [
            'current_session' => $current,
            'comparison_session' => $comparison,
            'mode' => $mode,
            'as_of_date' => $asOfDate,
            'status_scope' => $statusScope,
            'statuses' => self::STATUS_SCOPES[$statusScope],
            'technology_id' => $technologyId,
            'shift' => $shift,
            'admission_type' => $admissionType,
            'grade' => $grade,
            'breakdown' => $breakdown,
            'current_cutoff' => $currentCutoff->format('Y-m-d'),
            'comparison_cutoff' => $comparisonCutoff->format('Y-m-d'),
            'elapsed_days' => $elapsedDays,
            'mode_label' => $modeLabel,
        ];
    }

    private function fetchAggregates(array $filters): array {
        [$sql, $types, $binds] = $this->aggregateQuery($filters);
        return $this->fetchAll($sql, $types, $binds);
    }

    private function aggregateQuery(array $filters): array {
        $statusPlaceholders = implode(',', array_fill(0, count($filters['statuses']), '?'));
        $sourcePlaceholders = implode(',', array_fill(0, count(self::EXCLUDED_SOURCES), '?'));
        $where = [
            'sa.institution_id = ?',
            'sa.academic_session_id IN (?, ?)',
            '((sa.academic_session_id = ? AND sa.admission_date <= ?) OR (sa.academic_session_id = ? AND sa.admission_date <= ?))',
            "sa.status IN ({$statusPlaceholders})",
            "COALESCE(sa.admission_type, 'regular') <> 'promotion'",
            "(sa.legacy_source IS NULL OR sa.legacy_source NOT IN ({$sourcePlaceholders}))",
        ];
        $types = 'iiiisis' . str_repeat('s', count($filters['statuses']) + count(self::EXCLUDED_SOURCES));
        $binds = [
            $this->institutionId,
            $filters['current_session']['id'],
            $filters['comparison_session']['id'],
            $filters['current_session']['id'],
            $filters['current_cutoff'],
            $filters['comparison_session']['id'],
            $filters['comparison_cutoff'],
            ...$filters['statuses'],
            ...self::EXCLUDED_SOURCES,
        ];
        $outerWhere = ['ranked.canonical_rank = 1'];
        if ($filters['technology_id'] > 0) {
            $outerWhere[] = 'ranked.technology_id = ?';
            $types .= 'i';
            $binds[] = $filters['technology_id'];
        }
        if ($filters['admission_type'] !== 'all') {
            $outerWhere[] = 'ranked.admission_type = ?';
            $types .= 's';
            $binds[] = $filters['admission_type'];
        }
        [$shiftExpr, $shiftParams] = AcademicShiftService::reportGroup(AcademicShiftService::names($this->conn, $this->institutionId, true));
        $shiftTypes = str_repeat('s', count($shiftParams));
        if ($filters['shift'] !== 'all') {
            $outerWhere[] = $shiftExpr . ' = ?';
            $types .= $shiftTypes;
            array_push($binds, ...$shiftParams);
            $types .= 's';
            $binds[] = $filters['shift'];
        }
        if ($filters['grade'] !== 'all') {
            $outerWhere[] = $filters['grade'] === 'not_recorded'
                ? "ranked.academic_grade = 'Not Recorded'"
                : 'ranked.academic_grade = ?';
            if ($filters['grade'] !== 'not_recorded') {
                $types .= 's';
                $binds[] = $filters['grade'];
            }
        }
        if ($filters['breakdown'] === 'city') {
            $groupSelect = 'ranked.domicile_city';
            $groupBy = 'ranked.academic_session_id, ranked.domicile_city';
            $orderBy = "ranked.academic_session_id, (ranked.domicile_city = 'Not Recorded'), ranked.domicile_city";
        } elseif ($filters['breakdown'] === 'grade') {
            $groupSelect = 'ranked.academic_grade';
            $groupBy = 'ranked.academic_session_id, ranked.academic_grade';
            $orderBy = 'ranked.academic_session_id, ranked.academic_grade';
        } else {
            $types = $shiftTypes . $types;
            $binds = array_merge($shiftParams, $binds);
            $groupSelect = "ranked.technology_id, {$shiftExpr} AS shift_group";
            $groupBy = 'ranked.academic_session_id, ranked.technology_id, shift_group';
            $orderBy = 'ranked.academic_session_id, ranked.technology_id, shift_group';
        }
        $sql = "SELECT ranked.academic_session_id, {$groupSelect}, COUNT(*) AS student_count
            FROM (
                SELECT sa.academic_session_id, sa.student_id, sa.technology_id, sa.shift, sa.admission_type,
                    CASE
                        WHEN TRIM(COALESCE(s.domicile_district, '')) = '' THEN 'Not Recorded'
                        ELSE TRIM(s.domicile_district)
                    END AS domicile_city,
                    CASE
                        WHEN UPPER(TRIM(COALESCE(s.ssc_letter_grade, ''))) IN ('A++','A+','A','B+','B','C+','C','D+','D','E','F','U')
                            THEN UPPER(TRIM(s.ssc_letter_grade))
                        ELSE 'Not Recorded'
                    END AS academic_grade,
                    ROW_NUMBER() OVER (
                        PARTITION BY sa.academic_session_id, sa.student_id
                        ORDER BY
                            CASE sa.status WHEN 'active' THEN 1 WHEN 'frozen' THEN 2 WHEN 'completed' THEN 3 ELSE 4 END,
                            COALESCE(sa.confirmed_at, sa.created_at) DESC,
                            sa.id DESC
                    ) AS canonical_rank
                FROM student_admissions sa
                JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
                WHERE " . implode(' AND ', $where) . "
            ) ranked
            WHERE " . implode(' AND ', $outerWhere) . "
            GROUP BY {$groupBy}
            ORDER BY {$orderBy}";
        return [$sql, $types, $binds];
    }

    private function buildCityComparison(array $filters, array $aggregates): array {
        $counts = [];
        $cities = [];
        foreach ($aggregates as $aggregate) {
            $sessionId = (int)$aggregate['academic_session_id'];
            $city = (string)$aggregate['domicile_city'];
            $count = (int)$aggregate['student_count'];
            $counts[$sessionId][$city] = $count;
            $cities[$city] = true;
        }
        $cityNames = array_keys($cities);
        usort($cityNames, static function (string $left, string $right): int {
            if ($left === 'Not Recorded') return 1;
            if ($right === 'Not Recorded') return -1;
            return strcasecmp($left, $right);
        });

        $previousSessionId = (int)$filters['comparison_session']['id'];
        $currentSessionId = (int)$filters['current_session']['id'];
        $totals = ['previous_count' => 0, 'current_count' => 0];
        $rows = [];
        foreach ($cityNames as $city) {
            $previous = $counts[$previousSessionId][$city] ?? 0;
            $current = $counts[$currentSessionId][$city] ?? 0;
            $rows[] = $this->withChange([
                'city_name' => $city,
                'previous_count' => $previous,
                'current_count' => $current,
                'current_share_percent' => 0.0,
            ]);
            $totals['previous_count'] += $previous;
            $totals['current_count'] += $current;
        }
        foreach ($rows as &$row) {
            $row['current_share_percent'] = $totals['current_count'] > 0
                ? round(((int)$row['current_count'] / $totals['current_count']) * 100, 2)
                : 0.0;
        }
        unset($row);

        $previousRecorded = $totals['previous_count'] - ($counts[$previousSessionId]['Not Recorded'] ?? 0);
        $currentRecorded = $totals['current_count'] - ($counts[$currentSessionId]['Not Recorded'] ?? 0);
        return [
            'filters' => [
                'current_session_id' => $currentSessionId,
                'comparison_session_id' => $previousSessionId,
                'mode' => $filters['mode'],
                'as_of_date' => $filters['as_of_date'],
                'status_scope' => $filters['status_scope'],
                'technology_id' => $filters['technology_id'],
                'shift' => $filters['shift'],
                'admission_type' => $filters['admission_type'],
                'grade' => $filters['grade'],
                'breakdown' => 'city',
            ],
            'metadata' => [
                'current_session' => $filters['current_session'],
                'comparison_session' => $filters['comparison_session'],
                'current_cutoff' => $filters['current_cutoff'],
                'comparison_cutoff' => $filters['comparison_cutoff'],
                'elapsed_days' => $filters['elapsed_days'],
                'mode_label' => $filters['mode_label'],
                'status_label' => $this->statusLabel($filters['status_scope']),
                'count_basis' => 'First Year and direct-entry admissions per session; promotions excluded',
                'city_source' => 'Student domicile district/city',
                'city_coverage' => [
                    'previous_recorded' => $previousRecorded,
                    'previous_total' => $totals['previous_count'],
                    'previous_percent' => $totals['previous_count'] > 0 ? round(($previousRecorded / $totals['previous_count']) * 100, 2) : 0.0,
                    'current_recorded' => $currentRecorded,
                    'current_total' => $totals['current_count'],
                    'current_percent' => $totals['current_count'] > 0 ? round(($currentRecorded / $totals['current_count']) * 100, 2) : 0.0,
                ],
                'generated_at' => (new DateTimeImmutable('now', $this->timezone))->format(DateTimeInterface::ATOM),
            ],
            'rows' => $rows,
            'subtotals' => [],
            'totals' => $this->withChange($totals),
        ];
    }

    private function buildGradeComparison(array $filters, array $aggregates): array {
        $counts = [];
        foreach ($aggregates as $aggregate) {
            $counts[(int)$aggregate['academic_session_id']][(string)$aggregate['academic_grade']] = (int)$aggregate['student_count'];
        }

        $gradeNames = $filters['grade'] === 'all'
            ? array_merge(self::ACADEMIC_GRADES, ['Not Recorded'])
            : [$filters['grade'] === 'not_recorded' ? 'Not Recorded' : $filters['grade']];
        $previousSessionId = (int)$filters['comparison_session']['id'];
        $currentSessionId = (int)$filters['current_session']['id'];
        $totals = ['previous_count' => 0, 'current_count' => 0];
        $rows = [];
        foreach ($gradeNames as $grade) {
            $previous = $counts[$previousSessionId][$grade] ?? 0;
            $current = $counts[$currentSessionId][$grade] ?? 0;
            $rows[] = $this->withChange([
                'grade_name' => $grade,
                'previous_count' => $previous,
                'current_count' => $current,
                'current_share_percent' => 0.0,
            ]);
            $totals['previous_count'] += $previous;
            $totals['current_count'] += $current;
        }
        foreach ($rows as &$row) {
            $row['current_share_percent'] = $totals['current_count'] > 0
                ? round(((int)$row['current_count'] / $totals['current_count']) * 100, 2)
                : 0.0;
        }
        unset($row);

        $previousRecorded = $totals['previous_count'] - ($counts[$previousSessionId]['Not Recorded'] ?? 0);
        $currentRecorded = $totals['current_count'] - ($counts[$currentSessionId]['Not Recorded'] ?? 0);
        return [
            'filters' => [
                'current_session_id' => $currentSessionId,
                'comparison_session_id' => $previousSessionId,
                'mode' => $filters['mode'],
                'as_of_date' => $filters['as_of_date'],
                'status_scope' => $filters['status_scope'],
                'technology_id' => $filters['technology_id'],
                'shift' => $filters['shift'],
                'admission_type' => $filters['admission_type'],
                'grade' => $filters['grade'],
                'breakdown' => 'grade',
            ],
            'metadata' => [
                'current_session' => $filters['current_session'],
                'comparison_session' => $filters['comparison_session'],
                'current_cutoff' => $filters['current_cutoff'],
                'comparison_cutoff' => $filters['comparison_cutoff'],
                'elapsed_days' => $filters['elapsed_days'],
                'mode_label' => $filters['mode_label'],
                'status_label' => $this->statusLabel($filters['status_scope']),
                'count_basis' => 'First Year and direct-entry admissions per session; promotions excluded',
                'grade_source' => 'Student previous academic record',
                'grade_coverage' => [
                    'previous_recorded' => $previousRecorded,
                    'previous_total' => $totals['previous_count'],
                    'previous_percent' => $totals['previous_count'] > 0 ? round(($previousRecorded / $totals['previous_count']) * 100, 2) : 0.0,
                    'current_recorded' => $currentRecorded,
                    'current_total' => $totals['current_count'],
                    'current_percent' => $totals['current_count'] > 0 ? round(($currentRecorded / $totals['current_count']) * 100, 2) : 0.0,
                ],
                'generated_at' => (new DateTimeImmutable('now', $this->timezone))->format(DateTimeInterface::ATOM),
            ],
            'rows' => $rows,
            'subtotals' => [],
            'totals' => $this->withChange($totals),
        ];
    }

    private function resolveGradeFilter($value): string {
        $grade = strtoupper(trim((string)$value));
        if ($grade === '' || $grade === 'ALL') return 'all';
        if ($grade === 'NOT_RECORDED' || $grade === 'NOT RECORDED') return 'not_recorded';
        if (!in_array($grade, self::ACADEMIC_GRADES, true)) {
            throw new InvalidArgumentException('Invalid previous academic grade.');
        }
        return $grade;
    }

    private function session(int $id): ?array {
        if ($id < 1) {
            return null;
        }
        return $this->fetchOne(
            'SELECT id, session_name, start_date, end_date FROM academic_sessions WHERE id = ? AND institution_id = ?',
            'ii',
            [$id, $this->institutionId]
        );
    }

    private function previousSession(string $currentStart): ?array {
        return $this->fetchOne(
            'SELECT id, session_name, start_date, end_date FROM academic_sessions WHERE institution_id = ? AND end_date < ? ORDER BY end_date DESC, start_date DESC, id DESC LIMIT 1',
            'is',
            [$this->institutionId, $currentStart]
        );
    }

    private function technologies(int $technologyId): array {
        $sql = 'SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ?';
        $types = 'i';
        $binds = [$this->institutionId];
        if ($technologyId > 0) {
            $sql .= ' AND t.id = ?';
            $types .= 'i';
            $binds[] = $technologyId;
        }
        $sql .= ' ORDER BY t.name, t.id';
        return $this->fetchAll($sql, $types, $binds);
    }

    private function comparisonRow(int $technologyId, string $technologyName, string $shift, int $previous, int $current, float $share): array {
        return $this->withChange([
            'technology_id' => $technologyId,
            'technology_name' => $technologyName,
            'shift' => $shift,
            'previous_count' => $previous,
            'current_count' => $current,
            'current_share_percent' => $share,
        ]);
    }

    private function withChange(array $row): array {
        $previous = (int)$row['previous_count'];
        $current = (int)$row['current_count'];
        $row['change'] = $current - $previous;
        $row['change_percent'] = $previous > 0 ? round((($current - $previous) / $previous) * 100, 2) : null;
        return $row;
    }

    private function containsTechnology(array $technologies, int $id): bool {
        foreach ($technologies as $technology) {
            if ((int)$technology['id'] === $id) {
                return true;
            }
        }
        return false;
    }

    private function statusLabel(string $scope): string {
        return match ($scope) {
            'provisional' => 'Provisional admissions',
            'all_lifecycle' => 'Confirmed and provisional admissions',
            default => 'Confirmed admissions (active, frozen, completed)',
        };
    }

    private function date(string $value, string $label): DateTimeImmutable {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($label . ' must be a valid date in YYYY-MM-DD format.');
        }
        return $date;
    }

    private function filterId(mixed $value, string $label, bool $allowZero): int {
        $minimum = $allowZero ? 0 : 1;
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
        if ($id === false) {
            throw new InvalidArgumentException($label . ' must be a valid numeric identifier.');
        }
        return (int)$id;
    }

    private function fetchOne(string $sql, string $types, array $binds): ?array {
        $rows = $this->fetchAll($sql, $types, $binds);
        return $rows[0] ?? null;
    }

    private function fetchAll(string $sql, string $types, array $binds): array {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare admissions comparison query: ' . $this->conn->error);
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$binds);
        }
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to run admissions comparison query: ' . $error);
        }
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }
}
