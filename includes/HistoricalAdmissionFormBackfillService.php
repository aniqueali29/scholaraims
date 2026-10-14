<?php
declare(strict_types=1);

/**
 * HistoricalAdmissionFormBackfillService
 *
 * Dedicated service for backfilling historical admission-form vouchers
 * from legacy FoxPro addmition.dbf into ScholarAIMS.
 *
 * Strictly scoped by institution_id (fail-closed).
 * Supports read-only dry-run analysis and strict hash-gated execution.
 */

require_once dirname(__DIR__) . '/tools/StreamingDbfReader.php';
require_once __DIR__ . '/AuditEventService.php';

class HistoricalAdmissionFormBackfillService {
    private mysqli $conn;
    private int $institutionId;
    private string $sourceFile;
    private ?string $toolFile;

    private const TARGET_COHORTS = [
        '2024' => '2024-2025',
        '2025' => '2025-2026',
        '2026' => '2026-2027',
    ];

    public function __construct(
        mysqli $conn,
        int $institutionId,
        string $sourceFile = 'C:\\Users\\hp\\Desktop\\jinnah\\addmition.dbf',
        ?string $toolFile = null
    ) {
        if ($institutionId <= 0) {
            throw new InvalidArgumentException("A valid positive institution_id is required.");
        }
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->sourceFile = $sourceFile;
        $this->toolFile = $toolFile ?? __FILE__;
    }

    public static function canonicalIdentity(?string $value): string {
        return (string)preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string)$value)));
    }

    public static function canonicalRoll(?string $value): string {
        $roll = strtoupper(trim((string)$value));
        $roll = (string)preg_replace('/[\s_]+/', '-', $roll);
        $roll = (string)preg_replace('/-0*([0-9]+)/', '-$1', $roll);
        return trim($roll, '-');
    }

    public static function baseCohortYear(?string $value): string {
        $year = strtoupper(trim((string)$value));
        return trim((string)preg_replace('/(?:-|\s)*II$/i', '', $year));
    }

    public static function isDirectSecondYear(array $record): bool {
        return str_contains(strtoupper((string)($record['YEAR_ADM'] ?? '')), 'II')
            || strcasecmp(trim((string)($record['COURSE'] ?? '')), 'Diploma 2nd Year Admission') === 0
            || strtoupper(trim((string)($record['COR_NO'] ?? ''))) === 'D';
    }

    public static function cleanDate(?string $value): ?string {
        $value = trim((string)$value);
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $parts)) {
            return null;
        }
        $year = (int)$parts[1];
        $month = (int)$parts[2];
        $day = (int)$parts[3];

        // Normalize common FoxPro 4-digit year typos
        if ($year === 206) $year = 2026;
        if ($parts[1] === '0206') $year = 2026;
        if ($parts[1] === '0024') $year = 2024;
        if ($parts[1] === '0025') $year = 2025;

        if (!checkdate($month, $day, $year)) {
            return null;
        }
        // Plausibility bounds for this historical migration
        if ($year < 2000 || $year > 2030) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * Resolves tenant academic sessions for the 3 target cohorts.
     */
    public function resolveCohortSessions(): array {
        $sessions = [];
        $stmt = $this->conn->prepare("
            SELECT id, session_name, start_date, end_date
            FROM academic_sessions
            WHERE institution_id = ?
        ");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $byName = [];
        while ($row = $res->fetch_assoc()) {
            $byName[$row['session_name']] = [
                'id' => (int)$row['id'],
                'session_name' => $row['session_name'],
                'start_date' => $row['start_date'],
                'end_date' => $row['end_date'],
            ];
        }
        $stmt->close();

        foreach (self::TARGET_COHORTS as $baseYear => $canonicalName) {
            if (!isset($byName[$canonicalName])) {
                throw new RuntimeException("Required session '{$canonicalName}' not found for institution ID {$this->institutionId}.");
            }
            $sessions[$baseYear] = $byName[$canonicalName];
        }

        return $sessions;
    }

    /**
     * Generates a complete read-only manifest and planned actions.
     */
    public function generateManifest(): array {
        if (!file_exists($this->sourceFile)) {
            throw new RuntimeException("Source DBF file not found: {$this->sourceFile}");
        }

        $sourceSha256 = hash_file('sha256', $this->sourceFile);
        $sourceSize = filesize($this->sourceFile);
        $sourceMtime = date('c', filemtime($this->sourceFile));
        $toolSha256 = file_exists($this->toolFile) ? hash_file('sha256', $this->toolFile) : null;

        $sessions = $this->resolveCohortSessions();
        $cohortSessionIds = [];
        foreach ($sessions as $baseYear => $sData) {
            $cohortSessionIds[$baseYear] = $sData['id'];
        }

        // 1. Load existing students for this institution
        $stmt = $this->conn->prepare("
            SELECT id, name, roll_no, old_roll_no, father_name, phone, technology_id
            FROM students
            WHERE institution_id = ?
        ");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $studentsRes = $stmt->get_result();
        $studentsById = [];
        $studentsByRoll = [];
        while ($st = $studentsRes->fetch_assoc()) {
            $sId = (int)$st['id'];
            $studentsById[$sId] = $st;
            foreach ([$st['roll_no'], $st['old_roll_no']] as $r) {
                $norm = self::canonicalIdentity($r);
                if ($norm !== '') {
                    $studentsByRoll[$norm][$sId] = $st;
                }
            }
        }
        $stmt->close();

        // 2. Load existing admissions for this institution
        $stmt = $this->conn->prepare("
            SELECT id, student_id, roll_number, academic_session_id, status, admission_date,
                   technology_id, legacy_source, legacy_record_no
            FROM student_admissions
            WHERE institution_id = ?
        ");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $admRes = $stmt->get_result();
        $admissionsByRecord = []; // [legacy_source][record_no][session_id] => [rows]
        $admissionsByStudentSession = []; // [student_id][session_id] => [rows]
        while ($a = $admRes->fetch_assoc()) {
            $recNo = $a['legacy_record_no'] !== null ? (int)$a['legacy_record_no'] : null;
            $sessId = (int)$a['academic_session_id'];
            $stId = (int)$a['student_id'];
            $src = (string)($a['legacy_source'] ?? '');
            if ($recNo !== null && $src !== '') {
                $admissionsByRecord[$src][$recNo][$sessId][] = $a;
            }
            $admissionsByStudentSession[$stId][$sessId][] = $a;
        }
        $stmt->close();

        // 3. Load existing admission form vouchers for this institution
        $stmt = $this->conn->prepare("
            SELECT id, session_id, student_id, voucher_no, legacy_source, legacy_record_no,
                   legacy_form_no, workflow_status, status
            FROM admission_form_vouchers
            WHERE institution_id = ?
        ");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $vouchRes = $stmt->get_result();
        $existingVouchersByStudentSession = [];
        $existingVouchersByRecord = [];
        $existingVoucherNumbers = [];
        while ($v = $vouchRes->fetch_assoc()) {
            $vSess = (int)$v['session_id'];
            $vStId = (int)$v['student_id'];
            $vNo = strtoupper(trim((string)$v['voucher_no']));
            if ($vStId > 0) {
                $existingVouchersByStudentSession[$vSess][$vStId][] = $v;
            }
            if (!empty($v['legacy_source']) && $v['legacy_record_no'] !== null) {
                $existingVouchersByRecord[$v['legacy_source']][(int)$v['legacy_record_no']] = $v;
            }
            $existingVoucherNumbers[$vNo] = (int)$v['id'];
        }
        $stmt->close();

        // 4. Scan DBF
        $reader = new StreamingDbfReader($this->sourceFile);
        $header = $reader->getHeader();

        $summary = [
            'total_source_records' => $header['recordCount'],
            'physical_deleted'     => 0,
            'other_cohorts'        => 0,
            'blank_vacated'        => 0,
            'named_cohort_forms'   => 0,
            'existing_vouchers'    => 0,
            'planned_inserts'      => 0,
            'quarantined'          => 0,
            'cancellations'        => 0,
            'check_false'          => 0,
            'by_cohort' => [
                '2024' => ['named' => 0, 'blank' => 0, 'existing_voucher' => 0, 'planned_insert' => 0, 'quarantine' => 0, 'cancelled' => 0, 'check_false' => 0],
                '2025' => ['named' => 0, 'blank' => 0, 'existing_voucher' => 0, 'planned_insert' => 0, 'quarantine' => 0, 'cancelled' => 0, 'check_false' => 0],
                '2026' => ['named' => 0, 'blank' => 0, 'existing_voucher' => 0, 'planned_insert' => 0, 'quarantine' => 0, 'cancelled' => 0, 'check_false' => 0],
            ],
        ];

        // Track form numbers for deterministic duplicate handling
        $formNumbersInDataset = [];
        $candidates = [];
        $quarantineList = [];
        $cancelledList = [];
        $checkFalseList = [];
        $nameMismatches = [];

        // First pass: identify duplicates and collect candidates
        $reader->readRecords(function(array $record, int $recNo, bool $isDeleted) use (
            &$summary, &$formNumbersInDataset, &$candidates, &$quarantineList, &$cancelledList,
            &$checkFalseList, &$nameMismatches, $sessions, $cohortSessionIds, $studentsById,
            $studentsByRoll, $admissionsByRecord, $admissionsByStudentSession,
            $existingVouchersByStudentSession, $existingVouchersByRecord
        ) {
            if ($isDeleted) {
                $summary['physical_deleted']++;
                return;
            }

            $rawYear = trim((string)($record['YEAR_ADM'] ?? ''));
            $baseYear = self::baseCohortYear($rawYear);

            if (!isset(self::TARGET_COHORTS[$baseYear])) {
                $summary['other_cohorts']++;
                return;
            }

            $name = trim((string)($record['NAME'] ?? ''));
            if ($name === '') {
                $summary['blank_vacated']++;
                $summary['by_cohort'][$baseYear]['blank']++;
                return;
            }

            $summary['named_cohort_forms']++;
            $summary['by_cohort'][$baseYear]['named']++;

            $targetSessionId = $cohortSessionIds[$baseYear];
            $formNo = trim((string)($record['FORM_NO'] ?? ''));
            if ($formNo !== '') {
                $formNumbersInDataset[$formNo][] = $recNo;
            }

            // Cancellation detection (Admission lifecycle cancellation evidence in source)
            $isDel = in_array(strtoupper(trim((string)($record['DELETE'] ?? ''))), ['T', 'Y', '1'], true);
            if ($isDel) {
                $summary['cancellations']++;
                $summary['by_cohort'][$baseYear]['cancelled']++;
                $cancelledList[] = [
                    'legacy_record_no' => $recNo,
                    'cohort'           => $baseYear,
                    'name'             => $name,
                    'del_date'         => trim((string)($record['DEL_DATE'] ?? '')),
                    'remarks'          => trim((string)($record['REM'] ?? '')),
                    'admission_status' => $matchedAdmission['status'] ?? 'unknown',
                    'note'             => 'Source DELETE indicates subsequent admission cancellation/transfer; form voucher workflow remains converted.',
                ];
            }

            // Check = false detection
            $isCheck = in_array(strtoupper(trim((string)($record['CHECK'] ?? ''))), ['T', 'Y', '1'], true);
            if (!$isCheck) {
                $summary['check_false']++;
                $summary['by_cohort'][$baseYear]['check_false']++;
                $checkFalseList[] = [
                    'legacy_record_no' => $recNo,
                    'cohort'           => $baseYear,
                    'name'             => $name,
                    'remarks'          => trim((string)($record['REM'] ?? '')),
                ];
            }

            // Admission date validation
            $rawDate = trim((string)($record['DATE'] ?? ''));
            $cleanedDate = self::cleanDate($rawDate);
            if ($cleanedDate === null) {
                $summary['quarantined']++;
                $summary['by_cohort'][$baseYear]['quarantine']++;
                $quarantineList[] = [
                    'legacy_record_no' => $recNo,
                    'cohort'           => $baseYear,
                    'name'             => $name,
                    'raw_date'         => $rawDate,
                    'reason'           => "Invalid or out-of-range admission date: '{$rawDate}'",
                ];
                return; // Do not plan insert for quarantined record
            }

            // Matching student
            $matchedStudentId = null;
            $matchedAdmission = null;

            // Step 1: Exact admission identity (addmition.dbf, legacy_record_no = recNo, session_id = targetSessionId)
            if (isset($admissionsByRecord['addmition.dbf'][$recNo][$targetSessionId])) {
                $admList = $admissionsByRecord['addmition.dbf'][$recNo][$targetSessionId];
                if (count($admList) === 1) {
                    $matchedAdmission = $admList[0];
                    $matchedStudentId = (int)$matchedAdmission['student_id'];
                }
            }

            // Step 2: Check other provenance markers (excluded / quarantine)
            if (!$matchedStudentId) {
                foreach (['addmition.dbf_excluded', 'addmition.dbf_quarantine'] as $altSource) {
                    if (isset($admissionsByRecord[$altSource][$recNo][$targetSessionId])) {
                        $admList = $admissionsByRecord[$altSource][$recNo][$targetSessionId];
                        if (count($admList) === 1) {
                            $matchedAdmission = $admList[0];
                            $matchedStudentId = (int)$matchedAdmission['student_id'];
                            break;
                        }
                    }
                }
            }

            // Step 3: Roll matching constrained by institution and session
            if (!$matchedStudentId) {
                $candidateRolls = [
                    trim((string)($record['OLD_ROLL_N'] ?? '')),
                    trim((string)($record['ROLL_NO'] ?? '')),
                ];
                $matchedStudentCandidates = [];
                foreach ($candidateRolls as $cr) {
                    $normRoll = self::canonicalIdentity($cr);
                    if ($normRoll !== '' && isset($studentsByRoll[$normRoll])) {
                        foreach ($studentsByRoll[$normRoll] as $stCandidate) {
                            $stCandidateId = (int)$stCandidate['id'];
                            if (isset($admissionsByStudentSession[$stCandidateId][$targetSessionId])) {
                                $matchedStudentCandidates[$stCandidateId] = $stCandidate;
                            }
                        }
                    }
                }
                if (count($matchedStudentCandidates) === 1) {
                    $matchedStudentId = (int)array_key_first($matchedStudentCandidates);
                    $matchedAdmission = $admissionsByStudentSession[$matchedStudentId][$targetSessionId][0];
                } elseif (count($matchedStudentCandidates) > 1) {
                    $summary['quarantined']++;
                    $summary['by_cohort'][$baseYear]['quarantine']++;
                    $quarantineList[] = [
                        'legacy_record_no' => $recNo,
                        'cohort'           => $baseYear,
                        'name'             => $name,
                        'reason'           => 'Multiple student matches found for roll number',
                    ];
                    return;
                }
            }

            if (!$matchedStudentId || !isset($studentsById[$matchedStudentId])) {
                $summary['quarantined']++;
                $summary['by_cohort'][$baseYear]['quarantine']++;
                $quarantineList[] = [
                    'legacy_record_no' => $recNo,
                    'cohort'           => $baseYear,
                    'name'             => $name,
                    'reason'           => 'No matching student profile found in database',
                ];
                return;
            }

            $st = $studentsById[$matchedStudentId];

            // Name check
            $normDbName = (string)preg_replace('/[^A-Z]/', '', strtoupper((string)$st['name']));
            $normSrcName = (string)preg_replace('/[^A-Z]/', '', strtoupper($name));
            if ($normDbName !== $normSrcName) {
                $nameMismatches[] = [
                    'legacy_record_no' => $recNo,
                    'cohort'           => $baseYear,
                    'student_id'       => $matchedStudentId,
                    'source_name'      => $name,
                    'current_db_name'  => $st['name'],
                ];
            }

            // Existing voucher check
            $hasExistingVoucher = false;
            if (isset($existingVouchersByRecord['addmition.dbf'][$recNo])) {
                $hasExistingVoucher = true;
            } elseif (isset($existingVouchersByStudentSession[$targetSessionId][$matchedStudentId])) {
                $hasExistingVoucher = true;
            }

            if ($hasExistingVoucher) {
                $summary['existing_vouchers']++;
                $summary['by_cohort'][$baseYear]['existing_voucher']++;
                return; // Already linked, skip insert
            }

            $summary['planned_inserts']++;
            $summary['by_cohort'][$baseYear]['planned_insert']++;

            $candidates[] = [
                'legacy_record_no'   => $recNo,
                'source_cohort'      => $baseYear,
                'session_id'         => $targetSessionId,
                'student_id'         => $matchedStudentId,
                'candidate_name'     => !empty(trim((string)$st['name'])) ? trim((string)$st['name']) : $name,
                'source_name'        => $name,
                'father_name'        => !empty(trim((string)$st['father_name'])) ? trim((string)$st['father_name']) : trim((string)($record['F_NAME'] ?? '')),
                'phone'              => !empty(trim((string)$st['phone'])) ? trim((string)$st['phone']) : trim((string)($record['CONTACT'] ?? $record['PHONE'] ?? '')),
                'technology_id'      => (int)($matchedAdmission['technology_id'] ?? $st['technology_id'] ?? 0),
                'raw_form_no'        => $formNo,
                'issue_date'         => $cleanedDate,
                'due_date'           => $cleanedDate,
                'admission_status'   => $matchedAdmission['status'] ?? 'active',
                'is_cancelled_source'=> $isDel,
                'is_check_false'     => !$isCheck,
            ];
        }, true);

        // Deterministic durable run identifier derived from source hash, institution, and target cohorts
        $runId = 'HAB-' . substr(hash('sha256', $sourceSha256 . ':' . $this->institutionId . ':' . json_encode($sessions)), 0, 16);

        // Second pass: Assign deterministic collision-safe voucher numbers
        $plannedOperations = [];
        $assignedVoucherNumbers = $existingVoucherNumbers;

        foreach ($candidates as $cand) {
            $recNo = $cand['legacy_record_no'];
            $rawFormNo = $cand['raw_form_no'];
            $isDuplicateInSource = isset($formNumbersInDataset[$rawFormNo]) && count($formNumbersInDataset[$rawFormNo]) > 1;

            if ($rawFormNo !== '' && !$isDuplicateInSource && !isset($assignedVoucherNumbers[strtoupper($rawFormNo)])) {
                $voucherNo = $rawFormNo;
            } elseif ($rawFormNo !== '') {
                $voucherNo = "{$rawFormNo}-{$recNo}";
            } else {
                $voucherNo = "FORM-{$cand['source_cohort']}-{$recNo}";
            }

            $assignedVoucherNumbers[strtoupper($voucherNo)] = $recNo;

            $plannedOperations[] = [
                'institution_id'   => $this->institutionId,
                'session_id'       => $cand['session_id'],
                'technology_id'    => $cand['technology_id'] > 0 ? $cand['technology_id'] : null,
                'student_id'       => $cand['student_id'],
                'voucher_no'       => $voucherNo,
                'candidate_name'   => $cand['candidate_name'],
                'source_name'      => $cand['source_name'],
                'father_name'      => $cand['father_name'],
                'phone'            => $cand['phone'],
                'amount'           => 1000.00,
                'paid_amount'      => 0.00,
                'payment_method'   => null,
                'status'           => 'unpaid',
                'workflow_status'  => 'converted',
                'issue_date'       => $cand['issue_date'],
                'due_date'         => $cand['due_date'],
                'paid_at'          => null,
                'legacy_source'    => 'addmition.dbf',
                'legacy_record_no' => $recNo,
                'legacy_form_no'   => $rawFormNo !== '' ? $rawFormNo : null,
                'source_cohort'    => $cand['source_cohort'],
                'is_historical'    => 1,
                'fee_verified'     => 0,
                'notes'            => "Historical Admission Form voucher backfilled from FoxPro addmition.dbf; Rs. 1,000 face amount approved by management, payment unverified [run:{$runId}]",
                'created_by'       => 'Historical FoxPro Backfill',
            ];
        }

        $cliFile = dirname(__DIR__) . '/tools/backfill_historical_admission_forms.php';
        $cliSha256 = file_exists($cliFile) ? hash_file('sha256', $cliFile) : null;
        $serviceFile = __FILE__;
        $serviceSha256 = hash_file('sha256', $serviceFile);
        $migrationFile = __DIR__ . '/migrations/list/m184_admission_form_voucher_provenance.php';
        $migrationSha256 = file_exists($migrationFile) ? hash_file('sha256', $migrationFile) : null;

        $manifest = [
            'metadata' => [
                'generated_at'    => date('c'),
                'institution_id'  => $this->institutionId,
                'run_id'          => $runId,
                'source_file'     => str_replace('\\', '/', $this->sourceFile),
                'source_sha256'   => $sourceSha256,
                'source_size'     => $sourceSize,
                'source_mtime'    => $sourceMtime,
                'cli_file'        => $cliFile ? str_replace('\\', '/', $cliFile) : null,
                'cli_sha256'      => $cliSha256,
                'service_file'    => str_replace('\\', '/', $serviceFile),
                'service_sha256'  => $serviceSha256,
                'migration_file'  => $migrationFile ? str_replace('\\', '/', $migrationFile) : null,
                'migration_sha256'=> $migrationSha256,
                'tool_file'       => str_replace('\\', '/', $this->toolFile),
                'tool_sha256'     => $toolSha256,
                'database'        => (string)($this->conn->query("SELECT DATABASE()")->fetch_row()[0] ?? 'scholaraims'),
            ],
            'sessions'            => $sessions,
            'summary'             => $summary,
            'quarantined_records' => $quarantineList,
            'cancelled_records'   => $cancelledList,
            'check_false_records' => $checkFalseList,
            'name_mismatches'     => $nameMismatches,
            'planned_inserts'     => $plannedOperations,
        ];

        $manifest['manifest_sha256'] = hash('sha256', (string)json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $manifest;
    }

    /**
     * Executes the backfill strictly within a transaction and under all safety gates.
     */
    public function execute(array $manifest, string $expectedManifestChecksum): array {
        // Gate 0: Database identity verification (fail-closed against cross-DB execution)
        $currentDb = (string)($this->conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '');
        $manifestDb = (string)($manifest['metadata']['database'] ?? '');
        if ($manifestDb === '' || $currentDb !== $manifestDb) {
            throw new RuntimeException("Database mismatch! Manifest was generated for database '{$manifestDb}', but active connection is '{$currentDb}'. Aborting.");
        }

        // Gate 1a: Check command-line checksum against embedded checksum
        $embeddedChecksum = (string)($manifest['manifest_sha256'] ?? '');
        if ($embeddedChecksum === '' || !hash_equals($expectedManifestChecksum, $embeddedChecksum)) {
            throw new RuntimeException("Manifest checksum mismatch! Expected: {$expectedManifestChecksum}, embedded: {$embeddedChecksum}");
        }

        // Gate 1b: Recompute payload checksum from manifest contents (tamper detection)
        $payloadToVerify = $manifest;
        unset($payloadToVerify['manifest_sha256']);
        $recomputedChecksum = hash('sha256', (string)json_encode($payloadToVerify, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if (!hash_equals($embeddedChecksum, $recomputedChecksum)) {
            throw new RuntimeException("Manifest payload has been tampered with or corrupted! Embedded hash: {$embeddedChecksum}, recomputed hash: {$recomputedChecksum}");
        }

        // Gate 2: Check source DBF hash
        $currentSourceHash = hash_file('sha256', $this->sourceFile);
        if (!hash_equals((string)($manifest['metadata']['source_sha256'] ?? ''), $currentSourceHash)) {
            throw new RuntimeException("Source DBF hash changed since manifest generation! Aborting.");
        }

        // Gate 3: Check code integrity (CLI tool, Service, Migration m184)
        $cliFile = dirname(__DIR__) . '/tools/backfill_historical_admission_forms.php';
        if (isset($manifest['metadata']['cli_sha256'])) {
            $currentCliHash = file_exists($cliFile) ? hash_file('sha256', $cliFile) : '';
            if (!hash_equals((string)$manifest['metadata']['cli_sha256'], $currentCliHash)) {
                throw new RuntimeException("CLI tool file has been modified since manifest generation! Aborting.");
            }
        }
        if (isset($manifest['metadata']['service_sha256'])) {
            $currentServiceHash = hash_file('sha256', __FILE__);
            if (!hash_equals((string)$manifest['metadata']['service_sha256'], $currentServiceHash)) {
                throw new RuntimeException("HistoricalAdmissionFormBackfillService file has been modified since manifest generation! Aborting.");
            }
        }
        $migrationFile = __DIR__ . '/migrations/list/m184_admission_form_voucher_provenance.php';
        if (isset($manifest['metadata']['migration_sha256'])) {
            $currentMigrationHash = file_exists($migrationFile) ? hash_file('sha256', $migrationFile) : '';
            if (!hash_equals((string)$manifest['metadata']['migration_sha256'], $currentMigrationHash)) {
                throw new RuntimeException("Migration m184 file has been modified since manifest generation! Aborting.");
            }
        }
        if ($this->toolFile && file_exists($this->toolFile)) {
            $currentToolHash = hash_file('sha256', $this->toolFile);
            if (!hash_equals((string)($manifest['metadata']['tool_sha256'] ?? ''), $currentToolHash)) {
                throw new RuntimeException("Migration tool has been modified since manifest generation! Aborting.");
            }
        }

        // Gate 4: Institution scope verification
        if ((int)$manifest['metadata']['institution_id'] !== $this->institutionId) {
            throw new RuntimeException("Manifest target institution ({$manifest['metadata']['institution_id']}) does not match service institution ({$this->institutionId}).");
        }

        $runId = (string)($manifest['metadata']['run_id'] ?? '');
        if (!preg_match('/\AHAB-[a-f0-9]{16}\z/', $runId)) {
            throw new RuntimeException('Invalid or missing backfill run ID. Aborting.');
        }

        $planned = $manifest['planned_inserts'] ?? [];
        if (empty($planned)) {
            return [
                'status'  => 'success',
                'message' => 'No planned inserts to execute.',
                'inserted'=> 0,
            ];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                INSERT INTO admission_form_vouchers (
                    institution_id, session_id, technology_id, student_id,
                    voucher_no, token, candidate_name, father_name, phone,
                    amount, paid_amount, payment_method, status, workflow_status,
                    issue_date, due_date, paid_at, notes, legacy_source,
                    legacy_record_no, legacy_form_no, source_cohort,
                    is_historical, fee_verified, created_by, created_at, updated_at
                ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, NOW(), NOW()
                )
            ");

            if (!$stmt) {
                throw new RuntimeException("Prepare voucher insert failed: " . $this->conn->error);
            }

            $insertedCount = 0;
            foreach ($planned as $p) {
                if (!str_contains((string)($p['notes'] ?? ''), "[run:{$runId}]")) {
                    throw new RuntimeException("Planned record {$p['legacy_record_no']} is not stamped with run ID {$runId}. Aborting.");
                }
                $token = bin2hex(random_bytes(32));
                $amount = (float)$p['amount'];
                $paidAmount = (float)$p['paid_amount'];
                $paymentMethod = $p['payment_method'];
                $paidAt = $p['paid_at'];

                $stmt->bind_param(
                    "iiiisssssddssssssssisisss",
                    $this->institutionId,
                    $p['session_id'],
                    $p['technology_id'],
                    $p['student_id'],
                    $p['voucher_no'],
                    $token,
                    $p['candidate_name'],
                    $p['father_name'],
                    $p['phone'],
                    $amount,
                    $paidAmount,
                    $paymentMethod,
                    $p['status'],
                    $p['workflow_status'],
                    $p['issue_date'],
                    $p['due_date'],
                    $paidAt,
                    $p['notes'],
                    $p['legacy_source'],
                    $p['legacy_record_no'],
                    $p['legacy_form_no'],
                    $p['source_cohort'],
                    $p['is_historical'],
                    $p['fee_verified'],
                    $p['created_by']
                );

                if (!$stmt->execute()) {
                    throw new RuntimeException("Insert failed for record {$p['legacy_record_no']} ({$p['voucher_no']}): " . $stmt->error);
                }
                $insertedCount++;
            }
            $stmt->close();

            // Record audit event
            $auditService = new AuditEventService($this->conn);
            $auditService->record([
                'institution_id'   => $this->institutionId,
                'action_code'      => 'ADMISSION_FORM_VOUCHERS_HISTORICAL_BACKFILL',
                'actor_user_id'    => null,
                'actor_email'      => 'migration_cli@scholaraims.pro',
                'actor_category'   => 'system',
                'system_identity'  => 'historical_admission_form_backfill',
                'module'           => 'admissions',
                'severity'         => 'notice',
                'summary'          => "Backfilled {$insertedCount} historical admission form vouchers from FoxPro addmition.dbf" . ($runId !== '' ? " for run {$runId}" : ""),
                'details'          => "Backfilled historical admission form vouchers for cohorts 2024, 2025, 2026. Inserted: {$insertedCount}. Run ID: {$runId}. Manifest SHA256: {$embeddedChecksum}.",
                'metadata'         => [
                    'run_id'          => $runId,
                    'manifest_sha256' => $embeddedChecksum,
                    'inserted_count'  => $insertedCount,
                    'source_sha256'   => $currentSourceHash,
                ],
            ]);

            $this->conn->commit();

            return [
                'status'   => 'success',
                'inserted' => $insertedCount,
                'message'  => "Successfully backfilled {$insertedCount} admission form vouchers.",
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw new RuntimeException("Backfill transaction failed and rolled back: " . $e->getMessage(), (int)$e->getCode(), $e);
        }
    }

    /**
     * Safely rolls back backfilled vouchers scoped strictly to this run.
     * Guarantees zero deletion of existing 25 FoxPro Migration vouchers (IDs 778-802)
     * or portal-issued vouchers.
     */
    public function rollback(array $manifest, string $expectedManifestChecksum, bool $dryRun = true): array {
        // Gate 0: Database identity verification
        $currentDb = (string)($this->conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '');
        $manifestDb = (string)($manifest['metadata']['database'] ?? '');
        if ($manifestDb === '' || $currentDb !== $manifestDb) {
            throw new RuntimeException("Database mismatch! Manifest database ('{$manifestDb}') does not match active connection database ('{$currentDb}'). Aborting.");
        }

        // Gate 1a: Manifest checksum match
        $embeddedChecksum = (string)($manifest['manifest_sha256'] ?? '');
        if ($embeddedChecksum === '' || !hash_equals($expectedManifestChecksum, $embeddedChecksum)) {
            throw new RuntimeException("Manifest checksum mismatch! Expected: {$expectedManifestChecksum}, embedded: {$embeddedChecksum}");
        }

        // Gate 1b: Recompute payload hash from manifest content
        $payloadToVerify = $manifest;
        unset($payloadToVerify['manifest_sha256']);
        $recomputedChecksum = hash('sha256', (string)json_encode($payloadToVerify, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if (!hash_equals($embeddedChecksum, $recomputedChecksum)) {
            throw new RuntimeException("Manifest payload has been tampered with or corrupted! Embedded hash: {$embeddedChecksum}, recomputed hash: {$recomputedChecksum}");
        }

        // Gate 2: Institution scope verification
        if ((int)($manifest['metadata']['institution_id'] ?? 0) !== $this->institutionId) {
            throw new RuntimeException("Institution ID mismatch! Manifest institution: {$manifest['metadata']['institution_id']}, service institution: {$this->institutionId}.");
        }

        $planned = $manifest['planned_inserts'] ?? [];
        $runId = (string)($manifest['metadata']['run_id'] ?? '');

        if (!preg_match('/\AHAB-[a-f0-9]{16}\z/', $runId)) {
            throw new RuntimeException('Invalid or missing rollback run ID. Aborting.');
        }

        if (empty($planned)) {
            return [
                'status'            => $dryRun ? 'dry_run' : 'success',
                'matching_count'    => 0,
                'deleted_count'     => 0,
                'min_id'            => null,
                'max_id'            => null,
                'run_id'            => $runId,
                'protected_25_safe' => true,
                'message'           => 'No planned inserts in manifest to rollback.',
            ];
        }

        // Extract exact legacy record identities from manifest
        $targetRecordNos = array_values(array_unique(array_filter(array_map('intval', array_column($planned, 'legacy_record_no')))));
        if (empty($targetRecordNos)) {
            return [
                'status'            => $dryRun ? 'dry_run' : 'success',
                'matching_count'    => 0,
                'deleted_count'     => 0,
                'min_id'            => null,
                'max_id'            => null,
                'run_id'            => $runId,
                'protected_25_safe' => true,
                'message'           => 'No valid legacy record numbers found in manifest.',
            ];
        }

        // Query candidate vouchers strictly matching the backfill criteria, run ID, and exact record identities
        $chunks = array_chunk($targetRecordNos, 500);
        $matchingRows = [];

        $transactionStarted = false;
        if (!$dryRun) {
            $this->conn->begin_transaction();
            $transactionStarted = true;
        }

        try {

        foreach ($chunks as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $sql = "
                SELECT id, voucher_no, session_id, legacy_record_no, created_by, is_historical, notes
                FROM admission_form_vouchers
                WHERE institution_id = ?
                  AND is_historical = 1
                  AND legacy_source = 'addmition.dbf'
                  AND created_by = 'Historical FoxPro Backfill'
                  AND notes LIKE ?
                  AND legacy_record_no IN ($placeholders)
                ORDER BY id ASC
            ";
            $types = 'is' . str_repeat('i', count($chunk));
            $runNotePattern = "%[run:{$runId}]%";
            $params = array_merge([$this->institutionId, $runNotePattern], $chunk);

            $findStmt = $this->conn->prepare($sql);
            if (!$findStmt) {
                throw new RuntimeException("Prepare rollback query failed: " . $this->conn->error);
            }
            $findStmt->bind_param($types, ...$params);
            $findStmt->execute();
            $rows = $findStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $findStmt->close();
            $matchingRows = array_merge($matchingRows, $rows);
        }

        // Deduplicate rows by ID and sort ascending
        $matchingById = [];
        foreach ($matchingRows as $mr) {
            $matchingById[(int)$mr['id']] = $mr;
        }
        ksort($matchingById);
        $matchingRows = array_values($matchingById);

        // Strict failsafe assertion: NEVER match protected FoxPro Migration records (IDs 778-802 or records 9309-9333)
        $protectedRecords = range(9309, 9333);
        foreach ($matchingRows as $mr) {
            if (in_array((int)$mr['legacy_record_no'], $protectedRecords, true) || $mr['created_by'] === 'FoxPro Migration') {
                throw new RuntimeException("CRITICAL SAFETY ABORT: Rollback candidate selection intersected with protected FoxPro Migration voucher ID {$mr['id']} (record {$mr['legacy_record_no']})! Aborting immediately.");
            }
        }

        $matchingCount = count($matchingRows);
        $minId = $matchingCount > 0 ? (int)$matchingRows[0]['id'] : null;
        $maxId = $matchingCount > 0 ? (int)$matchingRows[$matchingCount - 1]['id'] : null;

        if ($dryRun) {
            return [
                'status'            => 'dry_run',
                'matching_count'    => $matchingCount,
                'min_id'            => $minId,
                'max_id'            => $maxId,
                'run_id'            => $runId,
                'protected_25_safe' => true,
                'message'           => "Rollback dry-run: {$matchingCount} backfilled vouchers identified for removal strictly matching manifest"
                    . ($runId !== '' ? " run {$runId}" : "")
                    . ($matchingCount > 0 ? " (ID range: {$minId} to {$maxId})." : ".")
                    . " Pre-existing FoxPro vouchers (IDs 778-802) and portal vouchers are strictly protected.",
            ];
        }

        if ($matchingCount === 0) {
            if ($transactionStarted) {
                $this->conn->commit();
            }
            return [
                'status'            => 'success',
                'deleted_count'     => 0,
                'min_id'            => null,
                'max_id'            => null,
                'run_id'            => $runId,
                'protected_25_safe' => true,
                'message'           => "No backfilled vouchers matching manifest" . ($runId !== '' ? " run {$runId}" : "") . " found to rollback for institution {$this->institutionId}.",
            ];
        }

            $deletedRows = 0;
            foreach (array_chunk(array_keys($matchingById), 500) as $idChunk) {
                $placeholders = implode(',', array_fill(0, count($idChunk), '?'));
                $delSql = "
                    DELETE FROM admission_form_vouchers
                    WHERE institution_id = ?
                      AND is_historical = 1
                      AND legacy_source = 'addmition.dbf'
                      AND created_by = 'Historical FoxPro Backfill'
                      AND notes LIKE ?
                      AND id IN ($placeholders)
                ";
                $types = 'is' . str_repeat('i', count($idChunk));
                $runNotePattern = "%[run:{$runId}]%";
                $delParams = array_merge([$this->institutionId, $runNotePattern], $idChunk);

                $delStmt = $this->conn->prepare($delSql);
                if (!$delStmt) {
                    throw new RuntimeException("Prepare delete failed: " . $this->conn->error);
                }
                $delStmt->bind_param($types, ...$delParams);
                $delStmt->execute();
                $deletedRows += $delStmt->affected_rows;
                $delStmt->close();
            }

            if ($deletedRows !== $matchingCount) {
                throw new RuntimeException("Rollback count mismatch: reviewed {$matchingCount} rows but deleted {$deletedRows}. Aborting.");
            }

            $auditService = new AuditEventService($this->conn);
            $auditService->record([
                'institution_id'   => $this->institutionId,
                'action_code'      => 'ADMISSION_FORM_VOUCHERS_HISTORICAL_ROLLBACK',
                'actor_user_id'    => null,
                'actor_email'      => 'migration_cli@scholaraims.pro',
                'actor_category'   => 'system',
                'system_identity'  => 'historical_admission_form_backfill',
                'module'           => 'admissions',
                'severity'         => 'warning',
                'summary'          => "Rolled back {$deletedRows} historical admission form vouchers" . ($runId !== '' ? " for run {$runId}" : ""),
                'details'          => "Rolled back {$deletedRows} backfilled vouchers strictly matching manifest" . ($runId !== '' ? " run {$runId}" : "") . " (ID range: {$minId} to {$maxId}). Protected 25 historical vouchers (IDs 778-802) preserved.",
                'metadata'         => [
                    'run_id'          => $runId,
                    'manifest_sha256' => $expectedManifestChecksum,
                    'deleted_count'   => $deletedRows,
                    'min_id'          => $minId,
                    'max_id'          => $maxId,
                ],
            ]);

            $this->conn->commit();

            return [
                'status'        => 'success',
                'deleted_count' => $deletedRows,
                'run_id'        => $runId,
                'min_id'        => $minId,
                'max_id'        => $maxId,
                'message'       => "Successfully rolled back {$deletedRows} backfilled vouchers strictly matching manifest" . ($runId !== '' ? " run {$runId}" : "") . " (IDs {$minId} to {$maxId}). Protected vouchers (IDs 778-802) remain intact.",
            ];
        } catch (Throwable $e) {
            if ($transactionStarted) {
                $this->conn->rollback();
            }
            throw new RuntimeException("Rollback transaction failed and rolled back: " . $e->getMessage(), (int)$e->getCode(), $e);
        }
    }
}
