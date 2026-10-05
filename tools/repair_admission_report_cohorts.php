<?php
declare(strict_types=1);

/**
 * Generates and optionally applies the reviewed 2025/2026 admission cohort repair.
 * Default mode is read-only. Apply mode requires the exact manifest checksum.
 */

require_once __DIR__ . '/StreamingDbfReader.php';

function fail(string $message, int $code = 1): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit($code);
}

function canonicalIdentity(?string $value): string {
    return (string)preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string)$value)));
}

function canonicalRoll(?string $value): string {
    $roll = strtoupper(trim((string)$value));
    $roll = (string)preg_replace('/[\s_]+/', '-', $roll);
    $roll = (string)preg_replace('/-0*([0-9]+)/', '-$1', $roll);
    return trim($roll, '-');
}

function cleanDate(?string $value): ?string {
    $value = trim((string)$value);
    if (!preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $parts)) {
        return null;
    }
    if (!checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', (int)$parts[1], (int)$parts[2], (int)$parts[3]);
}

function baseCohortYear(?string $value): string {
    $year = strtoupper(trim((string)$value));
    return trim((string)preg_replace('/(?:-|\s)*II$/', '', $year));
}

function truthyFoxpro(?string $value): bool {
    return in_array(strtoupper(trim((string)$value)), ['T', 'Y', '1'], true);
}

function sourceShift(array $record): string {
    $letter = strtoupper(trim((string)($record['LETTER'] ?? '')));
    $shift = strtoupper(trim((string)($record['SHIFT'] ?? '')));
    $course = strtoupper(trim((string)($record['COURSE'] ?? '')));
    return ($letter === 'E' || $shift === 'E' || $shift === 'EVENING' || str_contains($course, 'EVE'))
        ? 'Evening'
        : 'Morning';
}

function isDirectSecondYear(array $record): bool {
    return str_contains(strtoupper((string)($record['YEAR_ADM'] ?? '')), 'II')
        || strcasecmp(trim((string)($record['COURSE'] ?? '')), 'Diploma 2nd Year Admission') === 0
        || strtoupper(trim((string)($record['COR_NO'] ?? ''))) === 'D';
}

function sourceTechnologyCode(array $record, array $config): string {
    foreach ([trim((string)($record['TECH'] ?? '')), trim((string)($record['SYMBOL'] ?? ''))] as $candidate) {
        if ($candidate === '') {
            continue;
        }
        foreach ($config['technologies'] as $sourceName => $technology) {
            foreach ([$sourceName, $technology['canonical_name'] ?? '', $technology['code'] ?? ''] as $known) {
                if ($known !== '' && canonicalIdentity($candidate) === canonicalIdentity((string)$known)) {
                    return strtoupper((string)$technology['code']);
                }
            }
        }
    }
    return '';
}

function scholarRoll(array $record, array $config): string {
    $collegeRoll = canonicalRoll($record['OLD_ROLL_N'] ?? '');
    if ($collegeRoll !== '') {
        return $collegeRoll;
    }

    $boardRoll = canonicalRoll($record['ROLL_NO'] ?? '');
    if (!preg_match('/^(\d{2})-DAE-[A-Z0-9]+-[ME]-[R0-9]+-(\d+)$/', $boardRoll, $parts)) {
        return $boardRoll;
    }
    $technologyCode = sourceTechnologyCode($record, $config);
    if ($technologyCode === '') {
        return '';
    }
    return $parts[1] . '-' . $technologyCode . (isDirectSecondYear($record) ? '-II-' : '-') . (int)$parts[2];
}

function rowFingerprint(array $row): string {
    $fields = [
        'id', 'student_id', 'academic_session_id', 'department_id', 'technology_id',
        'academic_class_id', 'class_name', 'admission_type', 'shift', 'status',
        'admission_date', 'cancellation_date', 'cancellation_reason', 'legacy_source',
        'legacy_record_no', 'legacy_import_key', 'remarks', 'updated_at',
    ];
    $snapshot = [];
    foreach ($fields as $field) {
        $snapshot[$field] = $row[$field] ?? null;
    }
    return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function manifestPayload(array $manifest): string {
    unset($manifest['manifest_sha256']);
    return (string)json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function fetchRows(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Database prepare failed: ' . $conn->error);
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        throw new RuntimeException('Database query failed: ' . $stmt->error);
    }
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function repairSummaryTemplate(): array {
    return [
        'reportable' => 0,
        'updates' => 0,
        'inserts' => 0,
        'unchanged' => 0,
        'cancellations' => 0,
        'late_entries' => 0,
        'quarantined_dates' => 0,
        'blank_vacated' => 0,
        'physical_deleted' => 0,
        'excluded_lifecycle' => 0,
        'conflicts' => 0,
    ];
}

function buildManifest(mysqli $conn, int $institutionId, string $sourceFile, array $config): array {
    $sessionConfig = [
        '2025' => ['name' => '2025-2026', 'start' => '2025-07-01', 'end' => '2026-06-30'],
        '2026' => ['name' => '2026-2027', 'start' => '2026-07-01', 'end' => '2027-06-30'],
    ];

    $sessions = [];
    foreach ($sessionConfig as $year => $expected) {
        $rows = fetchRows(
            $conn,
            'SELECT id, institution_id, name, session_name, start_date, end_date FROM academic_sessions WHERE institution_id = ? AND (name = ? OR session_name = ?)',
            'iss',
            [$institutionId, $expected['name'], $expected['name']]
        );
        if (count($rows) !== 1) {
            throw new RuntimeException("Expected exactly one tenant session {$expected['name']}; found " . count($rows));
        }
        $sessions[$year] = $rows[0] + $expected;
    }

    $technologyRows = fetchRows(
        $conn,
        'SELECT t.id, t.dept_id, t.name, t.code FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ?',
        'i',
        [$institutionId]
    );
    $technologyMap = [];
    foreach ($technologyRows as $technology) {
        foreach ([$technology['name'], $technology['code']] as $identity) {
            if (canonicalIdentity($identity) !== '') {
                $technologyMap[canonicalIdentity($identity)] = $technology;
            }
        }
    }

    $classRows = fetchRows(
        $conn,
        'SELECT id, class_name, academic_year_no FROM academic_classes WHERE institution_id = ?',
        'i',
        [$institutionId]
    );
    $classMap = [];
    foreach ($classRows as $classRow) {
        $classMap[(int)$classRow['academic_year_no']] = $classRow;
    }

    $studentRows = fetchRows(
        $conn,
        'SELECT id, institution_id, roll_no, old_roll_no, name, father_name, cnic, session_id, technology_id, status, updated_at FROM students WHERE institution_id = ?',
        'i',
        [$institutionId]
    );
    $studentsByRoll = [];
    foreach ($studentRows as $student) {
        foreach ([$student['roll_no'], $student['old_roll_no']] as $roll) {
            $key = canonicalIdentity($roll);
            if ($key !== '') {
                $studentsByRoll[$key][(int)$student['id']] = $student;
            }
        }
    }

    $admissionRows = fetchRows(
        $conn,
        'SELECT id, student_id, academic_session_id, department_id, technology_id, academic_class_id, class_name, admission_type, shift, status, admission_date, cancellation_date, cancellation_reason, legacy_source, legacy_record_no, legacy_import_key, remarks, updated_at FROM student_admissions WHERE institution_id = ?',
        'i',
        [$institutionId]
    );
    $admissionsByRecord = [];
    $admissionsByStudentSession = [];
    $importKeys = [];
    foreach ($admissionRows as $admission) {
        if ($admission['legacy_record_no'] !== null) {
            $admissionsByRecord[(int)$admission['legacy_record_no']][] = $admission;
        }
        $admissionsByStudentSession[(int)$admission['student_id']][(int)$admission['academic_session_id']][] = $admission;
        if (trim((string)$admission['legacy_import_key']) !== '') {
            $importKeys[(string)$admission['legacy_import_key']] = (int)$admission['id'];
        }
    }

    $manifest = [
        'metadata' => [
            'goal' => 'AR-G2R',
            'generated_at' => date('c'),
            'institution_id' => $institutionId,
            'database' => (string)($conn->query('SELECT DATABASE()')->fetch_row()[0] ?? ''),
            'source_file' => str_replace('\\', '/', $sourceFile),
            'source_sha256' => hash_file('sha256', $sourceFile),
            'execution_mode' => 'READ_ONLY_MANIFEST',
        ],
        'sessions' => $sessions,
        'summary' => ['all' => repairSummaryTemplate(), '2025' => repairSummaryTemplate(), '2026' => repairSummaryTemplate()],
        'expected_matrix' => ['2025' => [], '2026' => []],
        'operations' => [],
        'classifications' => [
            'late_entries' => [],
            'quarantined_dates' => [],
            'cancellations' => [],
            'blank_vacated' => [],
            'physical_deleted' => [],
            'conflicts' => [],
        ],
    ];

    $addCount = static function(array &$target, string $year, string $field): void {
        $target['summary']['all'][$field]++;
        $target['summary'][$year][$field]++;
    };
    $addClassification = static function(array &$target, string $year, string $field, array $row) use ($addCount): void {
        $addCount($target, $year, $field);
        $target['classifications'][$field][] = $row;
    };

    $reader = new StreamingDbfReader($sourceFile);
    $reader->readRecords(function(array $record, int $recordNo, bool $physicalDeleted) use (
        &$manifest,
        $sessionConfig,
        $sessions,
        $config,
        $technologyMap,
        $classMap,
        $studentsByRoll,
        $admissionsByRecord,
        $admissionsByStudentSession,
        $importKeys,
        $addCount,
        $addClassification
    ): void {
        $year = baseCohortYear($record['YEAR_ADM'] ?? '');
        if (!isset($sessionConfig[$year])) {
            return;
        }

        $name = trim((string)($record['NAME'] ?? ''));
        $dateRaw = trim((string)($record['DATE'] ?? ''));
        $admissionDate = cleanDate($dateRaw);
        $sourceBase = [
            'source_record' => $recordNo,
            'cohort_year' => $year,
            'student_name' => $name,
            'father_name' => trim((string)($record['F_NAME'] ?? '')),
            'college_roll' => scholarRoll($record, $config),
            'board_roll' => canonicalRoll($record['ROLL_NO'] ?? ''),
            'source_date' => $admissionDate ?? $dateRaw,
        ];

        $sessionId = (int)$sessions[$year]['id'];

        if ($physicalDeleted || $name === '') {
            $classification = $physicalDeleted ? 'physical_deleted' : 'blank_vacated';
            $reason = $physicalDeleted
                ? 'Physically deleted FoxPro source row.'
                : 'Blank/vacated FoxPro source slot.';
            $addClassification($manifest, $year, $classification, $sourceBase);
            $exactRows = array_values(array_filter(
                $admissionsByRecord[$recordNo] ?? [],
                static fn(array $row): bool => (int)$row['academic_session_id'] === $sessionId
                    && $row['legacy_source'] === 'addmition.dbf'
            ));
            if (count($exactRows) > 1) {
                $addClassification($manifest, $year, 'conflicts', $sourceBase + ['reason' => 'Multiple source-linked lifecycle rows represent an excluded slot.']);
            } elseif (count($exactRows) === 1 && in_array((string)$exactRows[0]['status'], ['active', 'frozen', 'completed'], true)) {
                $admission = $exactRows[0];
                $manifest['operations'][] = [
                    'type' => 'exclude',
                    'source' => $sourceBase,
                    'student_id' => (int)$admission['student_id'],
                    'admission_id' => (int)$admission['id'],
                    'before_fingerprint' => rowFingerprint($admission),
                    'before' => $admission,
                    'after' => [
                        'status' => 'dropped_out',
                        'legacy_source' => 'addmition.dbf_excluded',
                        'legacy_record_no' => $recordNo,
                        'reason' => $reason,
                    ],
                ];
                $addCount($manifest, $year, 'excluded_lifecycle');
            }
            return;
        }

        $technologyCode = sourceTechnologyCode($record, $config);
        $technology = $technologyMap[canonicalIdentity($technologyCode)] ?? null;
        $direct = isDirectSecondYear($record);
        $class = $classMap[$direct ? 2 : 1] ?? null;
        $studentMatches = array_values($studentsByRoll[canonicalIdentity($sourceBase['college_roll'])] ?? []);
        $businessCancelled = truthyFoxpro($record['DELETE'] ?? '');
        $implausibleDate = $admissionDate === null || (int)substr($admissionDate, 0, 4) > ((int)$year + 2);
        $lateEntry = !$implausibleDate && $admissionDate > $sessionConfig[$year]['end'];

        if (!$technology || !$class || count($studentMatches) > 1) {
            $sourceBase['reason'] = !$technology
                ? 'Technology mapping is missing.'
                : (!$class ? 'Academic class mapping is missing.' : 'Multiple tenant students match the source roll.');
            $addClassification($manifest, $year, 'conflicts', $sourceBase);
            return;
        }

        $student = $studentMatches[0] ?? null;
        $targetAdmissions = $student
            ? ($admissionsByStudentSession[(int)$student['id']][$sessionId] ?? [])
            : [];
        $exactTarget = array_values(array_filter(
            $admissionsByRecord[$recordNo] ?? [],
            static fn(array $row): bool => (int)$row['academic_session_id'] === $sessionId
                && (!$student || (int)$row['student_id'] === (int)$student['id'])
        ));
        $admission = count($exactTarget) === 1 ? $exactTarget[0] : (count($targetAdmissions) === 1 ? $targetAdmissions[0] : null);

        if (count($exactTarget) > 1 || (count($exactTarget) === 0 && count($targetAdmissions) > 1)) {
            $sourceBase['reason'] = 'Multiple target-session lifecycle rows require manual resolution.';
            $addClassification($manifest, $year, 'conflicts', $sourceBase);
            return;
        }
        if ($student && !$admission) {
            $sourceBase['reason'] = 'Student exists but no unambiguous target-session lifecycle row was found.';
            $addClassification($manifest, $year, 'conflicts', $sourceBase);
            return;
        }
        if ($admission && !in_array((string)$admission['legacy_source'], ['addmition.dbf', 'addmition.dbf_quarantine', 'foxpro_hierarchy_backfill', 'scholaraims_pre_lifecycle'], true)) {
            $sourceBase['reason'] = 'A newer native lifecycle row owns this student and cohort.';
            $sourceBase['admission_id'] = (int)$admission['id'];
            $sourceBase['legacy_source'] = $admission['legacy_source'];
            $addClassification($manifest, $year, 'conflicts', $sourceBase);
            return;
        }

        if ($businessCancelled) {
            if (!$student || !$admission) {
                $sourceBase['reason'] = 'Cancelled source row has no unambiguous lifecycle row.';
                $addClassification($manifest, $year, 'conflicts', $sourceBase);
                return;
            }
            $cancelDate = cleanDate($record['DEL_DATE'] ?? '') ?? $admissionDate;
            $cancelReason = 'Cancelled in FoxPro: ' . trim((string)($record['REM'] ?? ''));
            $addClassification($manifest, $year, 'cancellations', $sourceBase + ['admission_id' => (int)$admission['id']]);
            if (
                $admission['status'] === 'cancelled'
                && $admission['admission_date'] === $admissionDate
                && $admission['cancellation_date'] === $cancelDate
                && $admission['cancellation_reason'] === $cancelReason
                && $admission['legacy_source'] === 'addmition.dbf'
                && (int)$admission['legacy_record_no'] === $recordNo
            ) {
                $addCount($manifest, $year, 'unchanged');
                return;
            }
            $operation = [
                'type' => 'cancel',
                'source' => $sourceBase,
                'student_id' => (int)$student['id'],
                'admission_id' => (int)$admission['id'],
                'before_fingerprint' => rowFingerprint($admission),
                'before' => $admission,
                'after' => [
                    'admission_date' => $admissionDate,
                    'status' => 'cancelled',
                    'cancellation_date' => $cancelDate,
                    'cancellation_reason' => $cancelReason,
                    'legacy_source' => 'addmition.dbf',
                    'legacy_record_no' => $recordNo,
                ],
            ];
            $manifest['operations'][] = $operation;
            return;
        }

        if ($implausibleDate) {
            $quarantineNote = "AR-G2R quarantine: source admission date {$dateRaw} requires correction.";
            $addClassification($manifest, $year, 'quarantined_dates', $sourceBase + ['reason' => 'Source date is invalid or implausible for the cohort.']);
            if (
                $admission
                && $admission['legacy_source'] === 'addmition.dbf_quarantine'
                && (int)$admission['legacy_record_no'] === $recordNo
                && str_contains((string)$admission['remarks'], $quarantineNote)
            ) {
                $addCount($manifest, $year, 'unchanged');
                return;
            }
            if ($admission) {
                $manifest['operations'][] = [
                    'type' => 'quarantine',
                    'source' => $sourceBase,
                    'student_id' => (int)$student['id'],
                    'admission_id' => (int)$admission['id'],
                    'before_fingerprint' => rowFingerprint($admission),
                    'before' => $admission,
                    'after' => [
                        'legacy_source' => 'addmition.dbf_quarantine',
                        'legacy_record_no' => $recordNo,
                        'remarks_append' => $quarantineNote,
                    ],
                ];
            }
            return;
        }

        $matrixKey = ($technology['name'] ?? $technologyCode) . '|' . sourceShift($record);
        if (!$lateEntry) {
            $addCount($manifest, $year, 'reportable');
            $manifest['expected_matrix'][$year][$matrixKey] = ($manifest['expected_matrix'][$year][$matrixKey] ?? 0) + 1;
        } else {
            $addClassification($manifest, $year, 'late_entries', $sourceBase);
        }

        $after = [
            'academic_session_id' => $sessionId,
            'department_id' => (int)$technology['dept_id'],
            'technology_id' => (int)$technology['id'],
            'academic_class_id' => (int)$class['id'],
            'class_name' => (string)$class['class_name'],
            'admission_type' => $direct ? 'direct_2nd_year' : 'regular',
            'shift' => sourceShift($record),
            'admission_date' => $admissionDate,
            'legacy_source' => 'addmition.dbf',
            'legacy_record_no' => $recordNo,
        ];

        if (!$student) {
            $operation = [
                'type' => 'insert',
                'source' => $sourceBase,
                'student' => [
                    'session_id' => $sessionId,
                    'technology_id' => (int)$technology['id'],
                    'roll_no' => $sourceBase['college_roll'],
                    'old_roll_no' => $sourceBase['board_roll'],
                    'admission_form_no' => trim((string)($record['FORM_NO'] ?? '')),
                    'name' => $name,
                    'father_name' => trim((string)($record['F_NAME'] ?? '')),
                    'father_cnic' => trim((string)($record['F_CNIC'] ?? '')),
                    'cnic' => trim((string)($record['CNIC'] ?? '')),
                    'email' => trim((string)($record['E_MAIL'] ?? '')),
                    'phone' => trim((string)($record['CONTACT'] ?? '')),
                    'address' => trim((string)($record['ADDRESS'] ?? '')),
                    'department_id' => (int)$technology['dept_id'],
                    'class_name' => (string)$class['class_name'],
                    'admission_type' => $after['admission_type'],
                    'shift' => $after['shift'],
                    'enrollment_date' => $admissionDate,
                ],
                'admission' => $after + [
                    'roll_number' => $sourceBase['college_roll'],
                    'admission_form_no' => trim((string)($record['FORM_NO'] ?? '')),
                    'section' => trim((string)($record['LETTER'] ?? '')),
                    'status' => 'active',
                    'concession_type' => trim((string)($record['CONCESSION'] ?? 'None')) ?: 'None',
                    'legacy_import_key' => "cohort-repair:addmition:{$recordNo}",
                    'remarks' => 'AR-G2R restored from FoxPro source record ' . $recordNo,
                ],
            ];
            $manifest['operations'][] = $operation;
            $addCount($manifest, $year, 'inserts');
            return;
        }

        $changed = false;
        foreach ($after as $field => $value) {
            if ((string)($admission[$field] ?? '') !== (string)$value) {
                $changed = true;
                break;
            }
        }
        if (!$changed) {
            $addCount($manifest, $year, 'unchanged');
            return;
        }

        $newImportKey = (string)$admission['legacy_import_key'];
        if ((string)$admission['legacy_source'] !== 'addmition.dbf' || (int)$admission['legacy_record_no'] !== $recordNo) {
            $newImportKey = "cohort-repair:addmition:{$recordNo}";
            if (isset($importKeys[$newImportKey]) && $importKeys[$newImportKey] !== (int)$admission['id']) {
                $sourceBase['reason'] = 'Deterministic repair import key is already owned by another admission.';
                $addClassification($manifest, $year, 'conflicts', $sourceBase);
                return;
            }
        }
        $after['legacy_import_key'] = $newImportKey;
        $manifest['operations'][] = [
            'type' => 'update',
            'source' => $sourceBase,
            'student_id' => (int)$student['id'],
            'admission_id' => (int)$admission['id'],
            'before_fingerprint' => rowFingerprint($admission),
            'before' => $admission,
            'after' => $after,
        ];
        $addCount($manifest, $year, 'updates');
    }, true);
    $reader->close();

    $operationIndexesByAdmission = [];
    foreach ($manifest['operations'] as $index => $operation) {
        if (isset($operation['admission_id'])) {
            $operationIndexesByAdmission[(int)$operation['admission_id']][] = $index;
        }
    }
    $dropOperationIndexes = [];
    foreach ($operationIndexesByAdmission as $admissionId => $indexes) {
        if (count($indexes) < 2) {
            continue;
        }
        $types = array_map(static fn(int $index): string => (string)$manifest['operations'][$index]['type'], $indexes);
        sort($types);
        if ($types === ['exclude', 'update']) {
            foreach ($indexes as $index) {
                if ($manifest['operations'][$index]['type'] === 'exclude') {
                    $year = (string)$manifest['operations'][$index]['source']['cohort_year'];
                    $manifest['summary']['all']['excluded_lifecycle']--;
                    $manifest['summary'][$year]['excluded_lifecycle']--;
                    $dropOperationIndexes[$index] = true;
                }
            }
            continue;
        }
        throw new RuntimeException("Admission {$admissionId} is targeted by multiple incompatible repair operations.");
    }
    if ($dropOperationIndexes) {
        $manifest['operations'] = array_values(array_filter(
            $manifest['operations'],
            static fn(array $operation, int $index): bool => !isset($dropOperationIndexes[$index]),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    foreach ($manifest['expected_matrix'] as &$matrix) {
        ksort($matrix);
    }
    unset($matrix);
    $manifest['metadata']['operation_count'] = count($manifest['operations']);
    $manifest['manifest_sha256'] = hash('sha256', manifestPayload($manifest));
    return $manifest;
}

function currentAdmission(mysqli $conn, int $institutionId, int $admissionId): array {
    $rows = fetchRows(
        $conn,
        'SELECT id, student_id, academic_session_id, department_id, technology_id, academic_class_id, class_name, admission_type, shift, status, admission_date, cancellation_date, cancellation_reason, legacy_source, legacy_record_no, legacy_import_key, remarks, updated_at FROM student_admissions WHERE institution_id = ? AND id = ?',
        'ii',
        [$institutionId, $admissionId]
    );
    if (count($rows) !== 1) {
        throw new RuntimeException("Admission {$admissionId} no longer exists in the target tenant.");
    }
    return $rows[0];
}

function applyManifest(mysqli $conn, array $manifest, string $providedSha, string $sourceFile, bool $commit = true): array {
    $storedSha = (string)($manifest['manifest_sha256'] ?? '');
    $actualSha = hash('sha256', manifestPayload($manifest));
    if ($storedSha === '' || !hash_equals($storedSha, $actualSha) || !hash_equals($storedSha, $providedSha)) {
        throw new RuntimeException('Manifest checksum validation failed. Regenerate and review the manifest.');
    }
    if (!hash_equals((string)$manifest['metadata']['source_sha256'], (string)hash_file('sha256', $sourceFile))) {
        throw new RuntimeException('FoxPro source changed after manifest generation.');
    }
    if ((int)$manifest['summary']['all']['conflicts'] !== 0) {
        throw new RuntimeException('Manifest contains unresolved conflicts and cannot be applied.');
    }

    $institutionId = (int)$manifest['metadata']['institution_id'];
    $result = ['updated' => 0, 'inserted_students' => 0, 'inserted_admissions' => 0, 'cancelled' => 0, 'excluded' => 0, 'quarantined' => 0];
    $conn->begin_transaction();
    try {
        foreach ($manifest['operations'] as $operation) {
            $type = (string)$operation['type'];
            if ($type === 'insert') {
                $student = $operation['student'];
                $check = fetchRows(
                    $conn,
                    'SELECT id FROM students WHERE institution_id = ? AND session_id = ? AND roll_no = ?',
                    'iis',
                    [$institutionId, (int)$student['session_id'], (string)$student['roll_no']]
                );
                if ($check) {
                    throw new RuntimeException('Student roll appeared after manifest review: ' . $student['roll_no']);
                }
                $stmt = $conn->prepare(
                    'INSERT INTO students (institution_id, session_id, technology_id, roll_no, old_roll_no, admission_form_no, name, father_name, father_cnic, cnic, email, phone, address, class_name, department_id, admission_type, shift, status, enrollment_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'active\', ?)'
                );
                $stmt->bind_param(
                    'iiisssssssssssisss',
                    $institutionId,
                    $student['session_id'],
                    $student['technology_id'],
                    $student['roll_no'],
                    $student['old_roll_no'],
                    $student['admission_form_no'],
                    $student['name'],
                    $student['father_name'],
                    $student['father_cnic'],
                    $student['cnic'],
                    $student['email'],
                    $student['phone'],
                    $student['address'],
                    $student['class_name'],
                    $student['department_id'],
                    $student['admission_type'],
                    $student['shift'],
                    $student['enrollment_date']
                );
                if (!$stmt->execute()) {
                    throw new RuntimeException('Student insert failed: ' . $stmt->error);
                }
                $studentId = (int)$conn->insert_id;
                $stmt->close();

                $admission = $operation['admission'];
                $stmt = $conn->prepare(
                    'INSERT INTO student_admissions (institution_id, student_id, roll_number, admission_form_no, academic_session_id, department_id, technology_id, academic_class_id, class_name, section, admission_type, shift, status, admission_date, concession_type, legacy_source, legacy_record_no, legacy_import_key, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'iissiiiissssssssiss',
                    $institutionId,
                    $studentId,
                    $admission['roll_number'],
                    $admission['admission_form_no'],
                    $admission['academic_session_id'],
                    $admission['department_id'],
                    $admission['technology_id'],
                    $admission['academic_class_id'],
                    $admission['class_name'],
                    $admission['section'],
                    $admission['admission_type'],
                    $admission['shift'],
                    $admission['status'],
                    $admission['admission_date'],
                    $admission['concession_type'],
                    $admission['legacy_source'],
                    $admission['legacy_record_no'],
                    $admission['legacy_import_key'],
                    $admission['remarks']
                );
                if (!$stmt->execute()) {
                    throw new RuntimeException('Admission insert failed: ' . $stmt->error);
                }
                $admissionId = (int)$conn->insert_id;
                $stmt->close();

                $stmt = $conn->prepare(
                    "INSERT INTO student_admission_status_history (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, reason, remarks, new_roll_number, new_session_id, new_department_id, new_technology_id, new_shift, new_admission_type, legacy_source, legacy_record_no) VALUES (?, ?, ?, 'reactivate', 'active', 'active', ?, 'AR-G2R cohort restoration', ?, ?, ?, ?, ?, ?, ?, 'addmition.dbf', ?)"
                );
                $stmt->bind_param(
                    'iiisssiiissi',
                    $institutionId,
                    $studentId,
                    $admissionId,
                    $admission['admission_date'],
                    $admission['remarks'],
                    $admission['roll_number'],
                    $admission['academic_session_id'],
                    $admission['department_id'],
                    $admission['technology_id'],
                    $admission['shift'],
                    $admission['admission_type'],
                    $admission['legacy_record_no']
                );
                if (!$stmt->execute()) {
                    throw new RuntimeException('Admission history insert failed: ' . $stmt->error);
                }
                $stmt->close();
                $result['inserted_students']++;
                $result['inserted_admissions']++;
                continue;
            }

            $admissionId = (int)$operation['admission_id'];
            $current = currentAdmission($conn, $institutionId, $admissionId);
            if (!hash_equals((string)$operation['before_fingerprint'], rowFingerprint($current))) {
                throw new RuntimeException("Admission {$admissionId} changed after manifest review.");
            }

            if ($type === 'update') {
                $after = $operation['after'];
                $stmt = $conn->prepare(
                    'UPDATE student_admissions SET academic_session_id = ?, department_id = ?, technology_id = ?, academic_class_id = ?, class_name = ?, admission_type = ?, shift = ?, admission_date = ?, legacy_source = ?, legacy_record_no = ?, legacy_import_key = ?, remarks = CONCAT_WS("\n", NULLIF(remarks, ""), ?) WHERE institution_id = ? AND id = ?'
                );
                $note = 'AR-G2R reconciled from FoxPro source record ' . $operation['source']['source_record'];
                $stmt->bind_param(
                    'iiiisssssissii',
                    $after['academic_session_id'],
                    $after['department_id'],
                    $after['technology_id'],
                    $after['academic_class_id'],
                    $after['class_name'],
                    $after['admission_type'],
                    $after['shift'],
                    $after['admission_date'],
                    $after['legacy_source'],
                    $after['legacy_record_no'],
                    $after['legacy_import_key'],
                    $note,
                    $institutionId,
                    $admissionId
                );
                if (!$stmt->execute()) {
                    throw new RuntimeException("Admission {$admissionId} update failed: " . $stmt->error);
                }
                $stmt->close();
                $result['updated']++;
                continue;
            }

            if ($type === 'cancel') {
                $after = $operation['after'];
                $stmt = $conn->prepare(
                    "UPDATE student_admissions SET status = 'cancelled', admission_date = ?, cancellation_date = ?, cancellation_reason = ?, legacy_source = 'addmition.dbf', legacy_record_no = ?, remarks = CONCAT_WS('\n', NULLIF(remarks, ''), ?) WHERE institution_id = ? AND id = ?"
                );
                $note = 'AR-G2R restored FoxPro cancellation.';
                $stmt->bind_param('sssisii', $after['admission_date'], $after['cancellation_date'], $after['cancellation_reason'], $after['legacy_record_no'], $note, $institutionId, $admissionId);
                if (!$stmt->execute()) {
                    throw new RuntimeException("Admission {$admissionId} cancellation failed: " . $stmt->error);
                }
                $stmt->close();
                $stmt = $conn->prepare(
                    "INSERT INTO student_admission_status_history (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, reason, remarks, legacy_source, legacy_record_no) VALUES (?, ?, ?, 'cancel', ?, 'cancelled', ?, ?, 'AR-G2R restored source cancellation', 'addmition.dbf', ?)"
                );
                $stmt->bind_param('iiisssi', $institutionId, $operation['student_id'], $admissionId, $current['status'], $after['cancellation_date'], $after['cancellation_reason'], $after['legacy_record_no']);
                if (!$stmt->execute()) {
                    throw new RuntimeException("Admission {$admissionId} cancellation history failed: " . $stmt->error);
                }
                $stmt->close();
                $result['cancelled']++;
                continue;
            }

            if ($type === 'exclude') {
                $after = $operation['after'];
                $stmt = $conn->prepare(
                    "UPDATE student_admissions SET status = 'dropped_out', legacy_source = ?, legacy_record_no = ?, cancellation_reason = ?, remarks = CONCAT_WS('\n', NULLIF(remarks, ''), ?) WHERE institution_id = ? AND id = ?"
                );
                $note = 'AR-G2R excluded non-reportable legacy source slot.';
                $stmt->bind_param('sissii', $after['legacy_source'], $after['legacy_record_no'], $after['reason'], $note, $institutionId, $admissionId);
                if (!$stmt->execute()) {
                    throw new RuntimeException("Admission {$admissionId} exclusion failed: " . $stmt->error);
                }
                $stmt->close();
                $effectiveDate = cleanDate($operation['source']['source_date']) ?? (string)$current['admission_date'];
                $stmt = $conn->prepare(
                    "INSERT INTO student_admission_status_history (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, reason, remarks, legacy_source, legacy_record_no) VALUES (?, ?, ?, 'dropout', ?, 'dropped_out', ?, ?, 'AR-G2R preserved excluded source slot', 'addmition.dbf', ?)"
                );
                $stmt->bind_param('iiisssi', $institutionId, $operation['student_id'], $admissionId, $current['status'], $effectiveDate, $after['reason'], $after['legacy_record_no']);
                if (!$stmt->execute()) {
                    throw new RuntimeException("Admission {$admissionId} exclusion history failed: " . $stmt->error);
                }
                $stmt->close();
                $result['excluded']++;
                continue;
            }

            if ($type === 'quarantine') {
                $after = $operation['after'];
                $stmt = $conn->prepare(
                    'UPDATE student_admissions SET legacy_source = ?, legacy_record_no = ?, remarks = CONCAT_WS("\n", NULLIF(remarks, ""), ?) WHERE institution_id = ? AND id = ?'
                );
                $stmt->bind_param('sisii', $after['legacy_source'], $after['legacy_record_no'], $after['remarks_append'], $institutionId, $admissionId);
                if (!$stmt->execute()) {
                    throw new RuntimeException("Admission {$admissionId} quarantine failed: " . $stmt->error);
                }
                $stmt->close();
                $result['quarantined']++;
                continue;
            }

            throw new RuntimeException('Unknown manifest operation: ' . $type);
        }
        if ($commit) {
            $conn->commit();
        }
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    }
    return $result;
}

function databaseParity(mysqli $conn, array $manifest): array {
    $institutionId = (int)$manifest['metadata']['institution_id'];
    $result = ['totals' => [], 'matrix_matches' => [], 'actual_matrix' => []];
    foreach (['2025', '2026'] as $year) {
        $sessionId = (int)$manifest['sessions'][$year]['id'];
        $cutoff = (string)$manifest['sessions'][$year]['end'];
        $stmt = $conn->prepare(
            "SELECT t.name technology, CASE WHEN UPPER(sa.shift) = 'EVENING' THEN 'Evening' ELSE 'Morning' END shift_name, COUNT(DISTINCT sa.student_id) total
             FROM student_admissions sa
             JOIN technologies t ON t.id = sa.technology_id
             WHERE sa.institution_id = ?
               AND sa.academic_session_id = ?
               AND sa.legacy_source = 'addmition.dbf'
               AND sa.status IN ('active', 'frozen', 'completed')
               AND sa.admission_date <= ?
             GROUP BY t.name, shift_name"
        );
        if (!$stmt) {
            throw new RuntimeException('Parity query prepare failed: ' . $conn->error);
        }
        $stmt->bind_param('iis', $institutionId, $sessionId, $cutoff);
        if (!$stmt->execute()) {
            throw new RuntimeException('Parity query failed: ' . $stmt->error);
        }
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $matrix = [];
        foreach ($rows as $row) {
            $matrix[$row['technology'] . '|' . $row['shift_name']] = (int)$row['total'];
        }
        ksort($matrix);
        $result['actual_matrix'][$year] = $matrix;
        $result['totals'][$year] = array_sum($matrix);
        $result['matrix_matches'][$year] = $matrix === $manifest['expected_matrix'][$year];
    }
    return $result;
}

$options = getopt('', ['source::', 'institution-id::', 'output::', 'manifest::', 'apply-sha::', 'dry-run', 'db::', 'help']);
if (isset($options['help'])) {
    echo "Usage:\n";
    echo "  php tools/repair_admission_report_cohorts.php [--source=FILE] [--institution-id=ID] [--output=FILE] [--db=NAME]\n";
    echo "  php tools/repair_admission_report_cohorts.php --manifest=FILE --apply-sha=SHA256 [--dry-run] [--source=FILE] [--db=NAME]\n";
    exit(0);
}

$config = require __DIR__ . '/migration_config.php';
$sourceFile = (string)($options['source'] ?? (rtrim((string)$config['source_directory'], '\\/') . DIRECTORY_SEPARATOR . 'addmition.dbf'));
$institutionId = (int)($options['institution-id'] ?? $config['target_institution_id']);
$outputFile = (string)($options['output'] ?? (__DIR__ . '/reports/admission_cohort_repair_manifest.json'));
if (!is_file($sourceFile)) {
    fail('FoxPro source file not found: ' . $sourceFile);
}
if ($institutionId <= 0) {
    fail('A positive --institution-id is required.');
}

define('SUPPRESS_ERROR_HANDLER', true);
require dirname(__DIR__) . '/connection/db_config.php';
if (!isset($conn) || !($conn instanceof mysqli)) {
    fail('Database connection is unavailable.');
}
if (!empty($options['db'])) {
    $database = (string)$options['db'];
    if (!preg_match('/^[A-Za-z0-9_]+$/', $database) || !$conn->select_db($database)) {
        fail('Invalid or unavailable database: ' . $database);
    }
}

try {
    if (!empty($options['apply-sha'])) {
        $manifestFile = (string)($options['manifest'] ?? $outputFile);
        $json = is_file($manifestFile) ? file_get_contents($manifestFile) : false;
        $manifest = $json !== false ? json_decode($json, true, 512, JSON_THROW_ON_ERROR) : null;
        if (!is_array($manifest)) {
            throw new RuntimeException('Reviewed manifest file is unavailable.');
        }
        $dryRun = isset($options['dry-run']);
        $result = applyManifest($conn, $manifest, (string)$options['apply-sha'], $sourceFile, !$dryRun);
        $parity = databaseParity($conn, $manifest);
        if ($dryRun) {
            $conn->rollback();
        }
        echo json_encode(['mode' => $dryRun ? 'DRY_RUN_ROLLED_BACK' : 'APPLIED', 'applied' => $result, 'parity' => $parity], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        if ($parity['totals']['2025'] !== 713 || $parity['totals']['2026'] !== 308 || in_array(false, $parity['matrix_matches'], true)) {
            fail('Repair transaction committed, but parity verification failed.', 2);
        }
        exit(0);
    }

    $manifest = buildManifest($conn, $institutionId, $sourceFile, $config);
    $directory = dirname($outputFile);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create manifest output directory.');
    }
    $encodedManifest = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($encodedManifest === false || file_put_contents($outputFile, $encodedManifest . PHP_EOL) === false) {
        throw new RuntimeException('Unable to write repair manifest.');
    }
    echo json_encode([
        'manifest' => str_replace('\\', '/', $outputFile),
        'manifest_sha256' => $manifest['manifest_sha256'],
        'summary' => $manifest['summary'],
        'operation_count' => count($manifest['operations']),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $error) {
    fail('AR-G2R failed: ' . $error->getMessage());
}
