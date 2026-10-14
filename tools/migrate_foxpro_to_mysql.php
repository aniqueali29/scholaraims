<?php
require_once __DIR__ . '/cli_only.php';

/**
 * ScholarAIMS - FoxPro DBF to MySQL Migration Tool (Module G)
 * 
 * Inspects legacy FoxPro DBF staging files, validates headers, and reports
 * planned migration operations without mutating database state.
 * 
 * Usage:
 *   php tools/migrate_foxpro_to_mysql.php --source=<path> [options]
 * 
 * Options:
 *   --source=<path>            Directory containing legacy FoxPro .dbf files
 *   --dry-run                  Inspect files and report planned operations without DB writes (default)
 *   --execute                  Execute migration (requires --institution-id=<ID>)
 *   --institution-id=<ID>      Target institution ID for multi-tenant scoping
 *   --generate-manifest=<path> Generate an unapproved execution manifest
 *   --approve-manifest=<path>  Approve a generated manifest using APP_KEY HMAC
 *   --approved-by=<identity>   Required operator identity for manifest approval
 *   --manifest=<path>          Approved manifest required by --execute
 *   --format=<text|json>       Output format: text or json (default: text)
 *   --help, -h                 Display help and exit
 */

/**
 * Classifies migration warnings into security and severity tiers
 */
class FoxProWarningClassifier {
    public const SEVERITY_BLOCKING = 'blocking';
    public const SEVERITY_REVIEW_REQUIRED = 'review_required';
    public const SEVERITY_INFORMATIONAL = 'informational';

    public static function classify(string $message): string {
        $lower = strtolower($message);

        if (
            str_contains($lower, 'unbalanced') ||
            str_contains($lower, 'cannot be resolved') ||
            str_contains($lower, 'missing or empty roll_no') ||
            str_contains($lower, 'premature eof') ||
            str_contains($lower, 'truncated record') ||
            str_contains($lower, 'unapproved table') ||
            str_contains($lower, 'hash mismatch') ||
            str_contains($lower, 'tamper') ||
            str_contains($lower, 'institution mismatch') ||
            str_contains($lower, 'source directory mismatch') ||
            str_contains($lower, 'negative fee amount') ||
            str_contains($lower, 'negative amount') ||
            str_contains($lower, '[blocking]')
        ) {
            return self::SEVERITY_BLOCKING;
        }

        if (
            str_contains($lower, 'duplicate') ||
            str_contains($lower, 'conflict') ||
            str_contains($lower, 'orphan') ||
            str_contains($lower, 'unmatched') ||
            str_contains($lower, 'missing') ||
            str_contains($lower, 'invalid date') ||
            str_contains($lower, 'malformed date') ||
            str_contains($lower, 'parse failure') ||
            str_contains($lower, 'unexpected logical') ||
            str_contains($lower, 'unknown') ||
            str_contains($lower, 'unrecognized') ||
            str_contains($lower, 'non-positive') ||
            str_contains($lower, '[review_required]')
        ) {
            return self::SEVERITY_REVIEW_REQUIRED;
        }

        return self::SEVERITY_INFORMATIONAL;
    }

    public static function classifyAll(array $warnings): array {
        $result = [
            self::SEVERITY_BLOCKING => [],
            self::SEVERITY_REVIEW_REQUIRED => [],
            self::SEVERITY_INFORMATIONAL => []
        ];
        foreach ($warnings as $w) {
            $msg = is_array($w) ? ($w['message'] ?? '') : (string)$w;
            $sev = is_array($w) && isset($w['severity']) ? $w['severity'] : self::classify($msg);
            $result[$sev][] = $msg;
        }
        return $result;
    }
}

/**
 * Security and allowlist governance for production FoxPro imports
 */
class FoxProMigrationSecurity {
    /**
     * Explicit allowlist of DBF tables permitted in --execute mode
     */
    public const ALLOWED_EXECUTE_DBFS = [
        'addmition.dbf',
        'student.dbf',
        'students.dbf',
        'voucher_mas.dbf',
        'voucher_det.dbf',
        'other_fee.dbf',
        'other_fee_ii.dbf',
        'fee.dbf',
        'feerec.dbf',
        'voucher.dbf',
        'vouchers.dbf'
    ];

    public static function isAllowedForExecute(string $filename): bool {
        return in_array(strtolower(basename($filename)), self::ALLOWED_EXECUTE_DBFS, true);
    }

    private static function canonicalize($value) {
        if (!is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }
        return $value;
    }

    private static function getApprovalKey(): string {
        require_once __DIR__ . '/../includes/EnvLoader.php';
        EnvLoader::load();

        $key = defined('APP_ENCRYPTION_KEY')
            ? (string)APP_ENCRYPTION_KEY
            : (string)($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '');
        if ($key === '') {
            throw new RuntimeException('APP_KEY is required to approve or verify a migration manifest.');
        }
        return $key;
    }

    public static function computeApprovalHash(array $manifest): string {
        unset($manifest['approval_hash']);
        $payload = json_encode(self::canonicalize($manifest), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            throw new RuntimeException('Unable to serialize migration manifest for approval.');
        }
        return hash_hmac('sha256', $payload, self::getApprovalKey());
    }

    public static function computePlanHash(array $manifest): string {
        foreach (['mode', 'manifest_version', 'migration_tool_sha256', 'created_at', 'approved', 'approved_by', 'approved_at', 'approval_hash', 'plan_sha256'] as $field) {
            unset($manifest[$field]);
        }
        $payload = json_encode(self::canonicalize($manifest), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            throw new RuntimeException('Unable to serialize migration plan.');
        }
        return hash('sha256', $payload);
    }
}

class FoxProDbfReader {
    /**
     * Decode text from legacy encoding (default CP1252 / Windows-1252) to UTF-8
     */
    public static function decodeString(string $val, string $encoding = 'CP1252'): string {
        $encoding = strtoupper(trim($encoding));
        if ($encoding === 'UTF-8' || $encoding === 'UTF8') {
            return $val;
        }
        if ($encoding === 'CP1252') {
            $encoding = 'Windows-1252';
        }
        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($val, 'UTF-8', $encoding);
            if ($converted !== false) {
                return $converted;
            }
        }
        if (function_exists('iconv')) {
            $converted = @iconv($encoding, 'UTF-8//IGNORE', $val);
            if ($converted !== false) {
                return $converted;
            }
        }
        return $val;
    }

    /**
     * Parse and type-cast a single field value from raw DBF bytes
     */
    public static function parseFieldValue(
        string $raw,
        string $type,
        int $decimals,
        string $encoding,
        string $tableName,
        string $fieldName,
        int $recordIndex,
        array &$warnings
    ): mixed {
        $trimmed = trim($raw, "\0 \t\n\r");

        switch ($type) {
            case 'C': // Character string
            case 'M': // Memo string reference / inline text
                return self::decodeString($trimmed, $encoding);

            case 'N': // Numeric
            case 'F': // Float
                if ($trimmed === '') {
                    return null;
                }
                if (!is_numeric($trimmed)) {
                    $warnings[] = "Table '{$tableName}': Field '{$fieldName}' numeric parse failure on value '{$trimmed}' in record {$recordIndex}.";
                    return null;
                }
                return ($decimals > 0 || str_contains($trimmed, '.')) ? (float)$trimmed : (int)$trimmed;

            case 'D': // Date YYYYMMDD
                if ($trimmed === '' || $trimmed === '00000000') {
                    return null;
                }
                if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $trimmed, $m)) {
                    $year = (int)$m[1];
                    $month = (int)$m[2];
                    $day = (int)$m[3];
                    if (checkdate($month, $day, $year)) {
                        return sprintf('%04d-%02d-%02d', $year, $month, $day);
                    } else {
                        $warnings[] = "Table '{$tableName}': Field '{$fieldName}' invalid date '{$trimmed}' in record {$recordIndex}.";
                        return null;
                    }
                } else {
                    $warnings[] = "Table '{$tableName}': Field '{$fieldName}' malformed date '{$trimmed}' in record {$recordIndex}.";
                    return null;
                }

            case 'L': // Logical / Boolean
                if ($trimmed === '' || $trimmed === '?') {
                    return null;
                }
                $first = strtoupper($trimmed[0]);
                if ($first === 'T' || $first === 'Y' || $first === '1') {
                    return true;
                }
                if ($first === 'F' || $first === 'N' || $first === '0') {
                    return false;
                }
                $warnings[] = "Table '{$tableName}': Field '{$fieldName}' unexpected logical value '{$trimmed}' in record {$recordIndex}.";
                return null;

            default:
                $warnings[] = "Table '{$tableName}': Unknown field type '{$type}' for field '{$fieldName}' in record {$recordIndex}.";
                return self::decodeString(trim($raw, "\0"), $encoding);
        }
    }

    /**
     * Parse binary dBASE / FoxPro DBF header and metadata (calls parseFile)
     * 
     * @param string $filePath Absolute or relative path to .dbf file
     * @param array $options Configuration options: 'encoding', 'sample_size'
     * @return array|null Metadata array on success, null on read failure
     */
    public static function parseHeader(string $filePath, array $options = []): ?array {
        return self::parseFile($filePath, $options);
    }

    /**
     * Full binary DBF inspection: header geometry, field descriptors,
     * record counts, active record sampling, and data quality validation.
     */
    public static function parseFile(string $filePath, array $options = []): ?array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return null;
        }

        $encoding = $options['encoding'] ?? 'CP1252';
        $sampleSize = isset($options['sample_size']) ? max(0, (int)$options['sample_size']) : 5;

        $fp = @fopen($filePath, 'rb');
        if (!$fp) {
            return null;
        }

        $header = fread($fp, 32);
        if (strlen($header) < 32) {
            fclose($fp);
            return null;
        }

        $version = ord($header[0]);
        $updateYear = ord($header[1]) + (ord($header[1]) < 70 ? 2000 : 1900);
        $updateMonth = ord($header[2]);
        $updateDay = ord($header[3]);
        $updateDate = sprintf('%04d-%02d-%02d', $updateYear, $updateMonth, $updateDay);

        $recordCount = unpack('V', substr($header, 4, 4))[1];
        $headerLength = unpack('v', substr($header, 8, 2))[1];
        $recordLength = unpack('v', substr($header, 10, 2))[1];

        $tableName = strtolower(pathinfo($filePath, PATHINFO_FILENAME));
        $warnings = [];

        // Parse field descriptors between offset 32 and headerLength
        $fields = [];
        if ($headerLength > 32) {
            fseek($fp, 32);
            $fieldBlock = fread($fp, $headerLength - 32);
            $numDescriptors = (int)(strlen($fieldBlock) / 32);

            for ($i = 0; $i < $numDescriptors; $i++) {
                $fChunk = substr($fieldBlock, $i * 32, 32);
                if (strlen($fChunk) < 32 || ord($fChunk[0]) === 0x0D) {
                    break;
                }
                $name = trim(substr($fChunk, 0, 11), "\0 \t\n\r");
                $type = strtoupper(chr(ord($fChunk[11])));
                $length = ord($fChunk[16]);
                $decimals = ord($fChunk[17]);

                if (!in_array($type, ['C', 'M', 'N', 'F', 'D', 'L', 'B', 'I', 'Y', 'T'], true)) {
                    $warnings[] = "Table '{$tableName}': Unrecognized field type '{$type}' for field '{$name}'.";
                }

                $fields[] = [
                    'name'     => $name,
                    'type'     => $type,
                    'length'   => $length,
                    'decimals' => $decimals
                ];
            }
        }

        // Check for empty required-looking operational tables
        $coreTables = ['student', 'students', 'stu_info', 'feerec', 'feerec1', 'fee_rec', 'fee_rec1', 'fees', 'voucher', 'vouchers', 'salary', 'staff', 'payroll', 'marks'];
        if (in_array($tableName, $coreTables, true) && $recordCount === 0) {
            $warnings[] = "Table '{$tableName}' is empty (0 records) but is a key operational table.";
        }

        // Count deleted records and sample active records
        $deletedCount = 0;
        $sampleRecords = [];

        if ($recordCount > 0 && $recordLength > 0 && $headerLength > 0) {
            fseek($fp, $headerLength);
            for ($r = 0; $r < $recordCount; $r++) {
                $rawRecord = fread($fp, $recordLength);
                if ($rawRecord === false || strlen($rawRecord) === 0) {
                    $warnings[] = "Table '{$tableName}': Premature EOF at record index {$r}. Expected {$recordCount} records.";
                    break;
                }
                if (strlen($rawRecord) < $recordLength) {
                    $warnings[] = "Table '{$tableName}': Truncated record encountered at record index {$r} (read " . strlen($rawRecord) . " of {$recordLength} bytes).";
                    break;
                }

                $flag = $rawRecord[0];
                if ($flag === '*') {
                    $deletedCount++;
                    continue; // Skip deleted records from samples
                }

                // Sample active records up to sample size
                if (count($sampleRecords) < $sampleSize) {
                    $record = [];
                    $offset = 1; // Skip 1-byte deletion flag
                    foreach ($fields as $f) {
                        $fName = $f['name'];
                        $fType = $f['type'];
                        $fLen = $f['length'];
                        $fDec = $f['decimals'];

                        $rawVal = ($offset + $fLen <= strlen($rawRecord))
                            ? substr($rawRecord, $offset, $fLen)
                            : substr($rawRecord, $offset);
                        $offset += $fLen;

                        $record[$fName] = self::parseFieldValue($rawVal, $fType, $fDec, $encoding, $tableName, $fName, $r, $warnings);
                    }
                    $sampleRecords[] = $record;
                }
            }
        }

        fclose($fp);

        $activeCount = max(0, $recordCount - $deletedCount);

        return [
            'file_name'      => basename($filePath),
            'table_name'     => $tableName,
            'version'        => $version,
            'update_date'    => $updateDate,
            'record_count'   => $recordCount,
            'header_length'  => $headerLength,
            'record_length'  => $recordLength,
            'active_count'   => $activeCount,
            'deleted_count'  => $deletedCount,
            'field_count'    => count($fields),
            'fields'         => $fields,
            'sample_records' => $sampleRecords,
            'warnings'       => $warnings
        ];
    }
}

/**
 * ScholarAIMS - FoxPro Student Profile & Admissions DBF Import Mapper (Module G Chunk E)
 * 
 * Maps legacy FoxPro student DBF tables, normalizes student identity, resolves field aliases,
 * detects duplicates, conflicts, direct 2nd-year lateral entries, and preserves legacy reference metadata.
 */
class FoxProStudentMapper {
    /**
     * Dictionary of common FoxPro field aliases mapped to canonical student fields
     */
    public const FIELD_ALIASES = [
        'roll_no'            => ['r_no', 'rollno', 'roll_no', 'rno', 'cur_roll', 'current_roll'],
        'old_roll_no'        => ['old_r_no', 'old_roll', 'old_roll_no', 'oldrno', 'o_roll_no', 'prev_roll'],
        'full_name'          => ['c_name', 'name', 'student_name', 's_name', 'st_name', 'candidate_name'],
        'father_name'        => ['f_name', 'father_name', 'fname', 'father', 'fa_name'],
        'father_cnic'        => ['f_cnic', 'father_cnic', 'guardian_cnic'],
        'father_profession'  => ['profession', 'father_profession', 'occupation'],
        'class_year'         => ['class', 'class_name', 'part', 'study_year', 'year'],
        'technology_program' => ['t_code', 'tech_code', 'technology', 'program', 'dept_code', 'trade', 'tech'],
        'session_year'       => ['session', 'sess', 'adm_year', 'year_adm', 'batch', 'session_year'],
        'admission_form_no'  => ['form_no', 'admission_form_no', 'application_no'],
        'admission_type'     => ['adm_type', 'admission_type', 'type', 'entry_type'],
        'admission_date'     => ['adm_date', 'admission_date', 'date_adm', 'adm_dt', 'do_adm'],
        'shift'              => ['shift', 'timing', 'shift_code'],
        'gender'             => ['gender', 'sex'],
        'dob'                => ['dob', 'birth_date', 'b_date'],
        'phone'              => ['phone', 'cell', 'mobile', 'contact'],
        'address'            => ['address', 'addr'],
        'cnic'               => ['cnic', 'b_form', 'nic'],
        'religion'           => ['religion']
    ];

    /**
     * Standard polytechnic / DAE and vocational technology codes in Pakistan
     */
    public const STANDARD_TECH_CODES = [
        'CIT', 'CIVIL', 'ELECTRICAL', 'MECHANICAL', 'ELECTRONICS', 'AUTO',
        'RAC', 'ARCH', 'CH', 'ET', 'MT', 'CT', 'GEN', 'TEX', 'COMP',
        'IT', 'SW', 'CS', 'CIV', 'ELE', 'MEC', 'ELT', 'AUT', 'DAE',
        'BBA', 'BSCS', 'FSC', 'ICS'
    ];

    /**
     * Detect if a DBF filename or table name represents a student/admission table
     */
    public static function isStudentTable(string $fileName): bool {
        $baseName = pathinfo($fileName, PATHINFO_FILENAME);
        return (bool)preg_match('/^(add?mi[st][st]?ion|student|stu_info|stuinfo)/i', $baseName);
    }

    /**
     * Resolve DBF field list against known canonical field aliases
     */
    public static function resolveFieldMap(array $dbfFields): array {
        $normalizedDbf = [];
        foreach ($dbfFields as $f) {
            $rawName = is_array($f) ? $f['name'] : (string)$f;
            $norm = strtolower(trim($rawName));
            $normalizedDbf[$norm] = $rawName;
        }

        $usedDbfFields = [];
        $mapping = [];

        foreach (self::FIELD_ALIASES as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                $cleanAlias = strtolower(str_replace(['_', '-'], '', $alias));
                foreach ($normalizedDbf as $normKey => $actualName) {
                    if (in_array($actualName, $usedDbfFields, true)) {
                        continue;
                    }
                    $cleanKey = strtolower(str_replace(['_', '-'], '', $normKey));
                    if ($cleanKey === $cleanAlias) {
                        $mapping[$canonical] = $actualName;
                        $usedDbfFields[] = $actualName;
                        break 2;
                    }
                }
            }
        }

        return $mapping;
    }

    /**
     * Normalize calendar dates from various legacy formats to YYYY-MM-DD or null
     */
    public static function normalizeDate(?string $rawDate): ?string {
        if ($rawDate === null) {
            return null;
        }
        $val = trim($rawDate);
        if ($val === '' || $val === '00000000' || $val === '0000-00-00' || $val === '//') {
            return null;
        }
        // YYYYMMDD
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $val, $m)) {
            if (checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                return sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
            }
            return null;
        }
        // YYYY-MM-DD
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $val, $m)) {
            if (checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                return $val;
            }
            return null;
        }
        // DD/MM/YYYY or DD-MM-YYYY
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $val, $m)) {
            $d = (int)$m[1];
            $mo = (int)$m[2];
            $y = (int)$m[3];
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
            return null;
        }
        return null;
    }

    public static function installmentAcademicYear(int $installmentNo): int {
        if (in_array($installmentNo, [1, 2, 3, 10, 13, 14], true)) return 1;
        if (in_array($installmentNo, [4, 5, 6, 11], true)) return 2;
        return 3;
    }

    /**
     * Normalize the 14 FoxPro installment slots and three annual balance inputs.
     */
    public static function buildInstallmentSnapshot(array $legacy): array {
        $truthy = static function ($value): bool {
            if (is_bool($value)) return $value;
            return in_array(strtoupper(trim((string)$value)), ['1', 'T', 'Y', '.T.', 'TRUE'], true);
        };
        $date = static function ($value): ?string {
            return self::normalizeDate($value === null ? null : (string)$value);
        };

        $installments = [];
        $paidByYear = [1 => 0.0, 2 => 0.0, 3 => 0.0];
        $hasData = false;
        for ($number = 1; $number <= 14; $number++) {
            $year = self::installmentAcademicYear($number);
            $amount = max(0.0, (float)($legacy['AMOUNT' . $number] ?? 0));
            $paidFlag = $truthy($legacy['AM' . $number] ?? false);
            $legacyDate = $date($legacy['DATE' . $number] ?? null);
            $challan = trim((string)($legacy['V_NO' . $number] ?? ''));
            $paymentDate = $date($legacy['DA' . $number] ?? null);
            $paymentTime = trim((string)($legacy['TM' . $number] ?? ''));
            $cashier = trim((string)($legacy['NAM' . $number] ?? ''));
            $paidByYear[$year] += $amount;
            if ($amount > 0 || $paidFlag || $legacyDate || $challan !== '' || $paymentDate || $paymentTime !== '' || $cashier !== '') $hasData = true;
            $installments[] = [
                'installment_no' => $number,
                'academic_year_no' => $year,
                'legacy_date' => $legacyDate,
                'challan_number' => $challan !== '' ? $challan : null,
                'paid_flag' => $paidFlag,
                'paid_amount' => round($amount, 2),
                'payment_date' => $paymentDate,
                'payment_time' => $paymentTime !== '' ? $paymentTime : null,
                'cashier_code' => $cashier !== '' ? $cashier : null,
            ];
        }

        $years = [];
        for ($year = 1; $year <= 3; $year++) {
            $ceiling = max(0.0, (float)($legacy['AMOUNTA' . $year] ?? 0));
            $retained = max(0.0, (float)($legacy['RET_AMOUN' . $year] ?? 0));
            if ($ceiling > 0 || $retained > 0) $hasData = true;
            $years[] = [
                'academic_year_no' => $year,
                'annual_ceiling' => round($ceiling, 2),
                'recorded_paid' => round($paidByYear[$year], 2),
                'retained_credit' => round($retained, 2),
                'balance_amount' => round($ceiling - $paidByYear[$year] - $retained, 2),
            ];
        }

        return ['has_data' => $hasData, 'installments' => $installments, 'years' => $years];
    }

    /**
     * Build detailed student/admission dry-run import plan
     */
    public static function buildStudentImportPlan(
        string $filePath,
        array $meta,
        array $options = [],
        ?mysqli $conn = null,
        ?int $institutionId = null
    ): array {
        $encoding = $options['encoding'] ?? 'CP1252';
        $tableName = $meta['table_name'] ?? basename($filePath);
        $recordCount = (int)($meta['record_count'] ?? 0);
        $headerLength = (int)($meta['header_length'] ?? 0);
        $recordLength = (int)($meta['record_length'] ?? 0);
        $fields = $meta['fields'] ?? [];

        $sourceHash = file_exists($filePath) ? hash_file('sha256', $filePath) : null;
        $fieldMap = self::resolveFieldMap($fields);

        // Precompute field offsets
        $fieldOffsets = [];
        $curOffset = 1; // skip 1-byte deletion flag
        foreach ($fields as $f) {
            $fieldOffsets[$f['name']] = [
                'offset'   => $curOffset,
                'length'   => (int)$f['length'],
                'type'     => $f['type'],
                'decimals' => (int)($f['decimals'] ?? 0)
            ];
            $curOffset += (int)$f['length'];
        }

        // Known technologies for validation (legacy/default presets or tenant technologies)
        $validTechCodes = self::STANDARD_TECH_CODES;
        $tenantValidationSkipped = true;
        if ($conn instanceof mysqli && $institutionId !== null && $institutionId > 0) {
            $stmt = $conn->prepare("SELECT t.code FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $institutionId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    if (!empty($row['code'])) {
                        $validTechCodes[] = strtoupper(trim($row['code']));
                    }
                }
                $stmt->close();
                $tenantValidationSkipped = false;
            }
        }
        $validTechCodes = array_unique($validTechCodes);

        $notes = [];
        if ($tenantValidationSkipped) {
            $notes[] = "Tenant context omitted or inactive: technology codes validated against legacy/default presets only. Institution-specific validation skipped.";
        }

        $fp = @fopen($filePath, 'rb');
        if (!$fp) {
            return [
                'source_file'           => basename($filePath),
                'source_hash'           => $sourceHash,
                'table_name'            => $tableName,
                'status'                => 'error',
                'message'               => "Unable to open file for student import plan: {$filePath}",
                'total_records'         => $recordCount,
                'active_records_count'  => 0,
                'deleted_records_count' => 0,
                'direct_2nd_year_count' => 0,
                'duplicate_count'       => 0,
                'conflict_count'        => 0,
                'field_mappings'        => $fieldMap,
                'duplicates'            => [],
                'conflicts'             => [],
                'planned_records'       => [],
                'warnings'              => ["Unable to open file {$filePath}"]
            ];
        }

        $planWarnings = [];
        $plannedRecords = [];
        $duplicates = [];
        $conflicts = [];
        $seenRolls = []; // normalized roll_no => ['first_index' => r, 'full_name' => name, 'raw_roll' => roll]
        $direct2ndYearCount = 0;
        $deletedCount = 0;

        fseek($fp, $headerLength);

        for ($r = 0; $r < $recordCount; $r++) {
            $rawRecord = fread($fp, $recordLength);
            if ($rawRecord === false || strlen($rawRecord) < $recordLength) {
                $planWarnings[] = "Table '{$tableName}': Premature EOF or truncated record at index {$r}.";
                break;
            }

            $flag = $rawRecord[0];
            if ($flag === '*') {
                $deletedCount++;
                continue; // Exclude deleted student rows from planned active imports
            }

            $rowWarnings = [];

            // Extract mapped fields using fieldOffsets
            $getFieldValue = function(?string $canonField) use ($fieldMap, $fieldOffsets, $rawRecord, $encoding, $tableName, $r, &$rowWarnings): ?string {
                if ($canonField === null || !isset($fieldMap[$canonField])) {
                    return null;
                }
                $actualName = $fieldMap[$canonField];
                if (!isset($fieldOffsets[$actualName])) {
                    return null;
                }
                $info = $fieldOffsets[$actualName];
                $rawChunk = substr($rawRecord, $info['offset'], $info['length']);
                $parsed = FoxProDbfReader::parseFieldValue(
                    $rawChunk,
                    $info['type'],
                    $info['decimals'],
                    $encoding,
                    $tableName,
                    $actualName,
                    $r,
                    $rowWarnings
                );
                if ($parsed === null) {
                    return null;
                }
                $valStr = trim((string)$parsed);
                return $valStr === '' ? null : $valStr;
            };
            $getExactField = function(string $fieldName) use ($fieldOffsets, $rawRecord, $encoding, $tableName, $r, &$rowWarnings) {
                if (!isset($fieldOffsets[$fieldName])) return null;
                $info = $fieldOffsets[$fieldName];
                return FoxProDbfReader::parseFieldValue(
                    substr($rawRecord, $info['offset'], $info['length']),
                    $info['type'],
                    $info['decimals'],
                    $encoding,
                    $tableName,
                    $fieldName,
                    $r,
                    $rowWarnings
                );
            };

            $rollNoRaw      = $getFieldValue('roll_no');
            $oldRollNoRaw   = $getFieldValue('old_roll_no');
            $fullNameRaw    = $getFieldValue('full_name');
            $fatherNameRaw  = $getFieldValue('father_name');
            $fatherCnicRaw  = $getFieldValue('father_cnic');
            $fatherProfRaw  = $getFieldValue('father_profession');
            $classYearRaw   = $getFieldValue('class_year');
            $techRaw        = $getFieldValue('technology_program');
            $sessionYearRaw = $getFieldValue('session_year');
            $formNoRaw      = $getFieldValue('admission_form_no');
            $admTypeRaw     = $getFieldValue('admission_type');
            $admDateRaw     = $getFieldValue('admission_date');
            $religionRaw    = $getFieldValue('religion');

            // Normalized identity
            $rollNo = $rollNoRaw !== null ? trim($rollNoRaw) : null;
            $oldRollNo = $oldRollNoRaw !== null ? trim($oldRollNoRaw) : null;
            $fullName = $fullNameRaw !== null ? trim($fullNameRaw) : null;
            $fatherName = $fatherNameRaw !== null ? trim($fatherNameRaw) : null;
            $fatherCnic = $fatherCnicRaw !== null ? trim($fatherCnicRaw) : null;
            $fatherProfession = $fatherProfRaw !== null ? trim($fatherProfRaw) : null;
            $classYear = $classYearRaw !== null ? trim($classYearRaw) : null;
            $techProgram = $techRaw !== null ? trim($techRaw) : null;
            $sessionYear = $sessionYearRaw !== null ? trim($sessionYearRaw) : null;
            $admissionFormNo = $formNoRaw !== null ? trim($formNoRaw) : null;
            $admissionDate = self::normalizeDate($admDateRaw);
            $religion = $religionRaw !== null ? trim($religionRaw) : null;
            $legacyInstallmentFields = [];
            foreach (['AMOUNTA1', 'AMOUNTA2', 'AMOUNTA3', 'RET_AMOUN1', 'RET_AMOUN2', 'RET_AMOUN3'] as $fieldName) {
                $legacyInstallmentFields[$fieldName] = $getExactField($fieldName);
            }
            for ($installmentNo = 1; $installmentNo <= 14; $installmentNo++) {
                foreach (['DATE', 'V_NO', 'AMOUNT', 'AM', 'DA', 'TM', 'NAM'] as $prefix) {
                    $fieldName = $prefix . $installmentNo;
                    $legacyInstallmentFields[$fieldName] = $getExactField($fieldName);
                }
            }
            $installmentSnapshot = self::buildInstallmentSnapshot($legacyInstallmentFields);

            // Direct-second-year lateral detection
            $isDirect2ndYear = false;
            if ($admTypeRaw !== null && preg_match('/direct|2nd|second|lateral|^d$/i', $admTypeRaw)) {
                $isDirect2ndYear = true;
            } elseif ($rollNo !== null && preg_match('/(-II-|-2-|-D-|-D\d|D\d{2,3}|direct|lateral)/i', $rollNo)) {
                $isDirect2ndYear = true;
            } elseif ($classYear !== null && preg_match('/2nd|second|part[- ]?2|ii/i', $classYear)) {
                $isDirect2ndYear = true;
            }

            // Admission type normalization
            if ($isDirect2ndYear) {
                $admissionType = 'direct_2nd_year';
                $direct2ndYearCount++;
            } elseif ($admTypeRaw !== null) {
                $lowerAdm = strtolower(trim($admTypeRaw));
                if (str_contains($lowerAdm, 'reg') || $lowerAdm === 'r') {
                    $admissionType = 'regular';
                } elseif (str_contains($lowerAdm, 'trans')) {
                    $admissionType = 'transfer';
                } else {
                    $admissionType = $lowerAdm;
                }
            } else {
                $admissionType = 'regular';
            }

            // Data Quality Check 1: Missing roll_no
            $rollDisplay = $rollNo !== null ? $rollNo : '[EMPTY]';
            if ($rollNo === null || $rollNo === '') {
                $warn = "Table '{$tableName}': Record #" . ($r + 1) . " has missing or empty roll_no.";
                $rowWarnings[] = "Missing required roll_no.";
                $planWarnings[] = $warn;
            }

            // Data Quality Check 2: Missing full_name
            if ($fullName === null || $fullName === '') {
                $warn = "Table '{$tableName}': Record #" . ($r + 1) . " (Roll: '{$rollDisplay}') has missing or empty full_name.";
                $rowWarnings[] = "Missing required full_name.";
                $planWarnings[] = $warn;
            }

            // Data Quality Check 3: Duplicate and conflicting roll numbers
            if ($rollNo !== null && $rollNo !== '') {
                $normRoll = strtoupper($rollNo);
                if (isset($seenRolls[$normRoll])) {
                    $prev = $seenRolls[$normRoll];
                    $normCurName = strtolower($fullName ?? '');
                    $normPrevName = strtolower($prev['full_name'] ?? '');

                    if ($normCurName !== '' && $normPrevName !== '' && $normCurName === $normPrevName) {
                        // Duplicate record with same name
                        $warn = "Table '{$tableName}': Record #" . ($r + 1) . " has duplicate roll_no '{$rollNo}' (matches record #" . ($prev['first_index'] + 1) . ").";
                        $rowWarnings[] = "Duplicate roll_no '{$rollNo}' matches record #" . ($prev['first_index'] + 1) . ".";
                        $planWarnings[] = $warn;
                        $duplicates[] = [
                            'roll_no'          => $rollNo,
                            'first_record'     => $prev['first_index'],
                            'duplicate_record' => $r,
                            'full_name'        => $fullName
                        ];
                    } else {
                        // Conflicting record with different student name
                        $warn = "Table '{$tableName}': Record #" . ($r + 1) . " has conflicting roll_no '{$rollNo}' with name '{$fullName}' (differs from record #" . ($prev['first_index'] + 1) . " '{$prev['full_name']}').";
                        $rowWarnings[] = "Conflicting roll_no '{$rollNo}' with different student name (previously '{$prev['full_name']}').";
                        $planWarnings[] = $warn;
                        $conflicts[] = [
                            'roll_no'          => $rollNo,
                            'first_record'     => $prev['first_index'],
                            'first_name'       => $prev['full_name'],
                            'conflict_record'  => $r,
                            'conflict_name'    => $fullName
                        ];
                    }
                } else {
                    $seenRolls[$normRoll] = [
                        'first_index' => $r,
                        'full_name'   => $fullName,
                        'raw_roll'    => $rollNo
                    ];
                }
            }

            // Data Quality Check 4: Unknown technology code
            if ($techProgram !== null && $techProgram !== '') {
                $cleanTech = strtoupper($techProgram);
                if (!in_array($cleanTech, $validTechCodes, true)) {
                    $warn = "Table '{$tableName}': Record #" . ($r + 1) . " (Roll: '{$rollDisplay}') has technology code '{$techProgram}' unrecognized against legacy/default presets.";
                    $rowWarnings[] = "Technology code '{$techProgram}' unrecognized against legacy/default presets.";
                    $planWarnings[] = $warn;
                }
            }

            // Build planned student record
            $plannedRecords[] = [
                'source_file'              => basename($filePath),
                'legacy_record_index'      => $r,
                'legacy_deleted'           => false,
                'legacy_reference'         => [
                    'legacy_table'        => $tableName,
                    'legacy_record_index' => $r,
                    'legacy_roll_no'      => $rollNoRaw,
                    'source_hash'         => $sourceHash
                ],
                'planned_student_identity' => [
                    'roll_no'            => $rollNo,
                    'old_roll_no'        => $oldRollNo,
                    'full_name'          => $fullName,
                    'father_name'        => $fatherName,
                    'father_cnic'        => $fatherCnic,
                    'father_profession'  => $fatherProfession,
                    'religion'           => $religion,
                    'class_year'         => $classYear,
                    'technology_program' => $techProgram,
                    'session_year'       => $sessionYear,
                    'admission_form_no'  => $admissionFormNo,
                    'admission_type'     => $admissionType,
                    'admission_date'     => $admissionDate,
                    'is_direct_2nd_year' => $isDirect2ndYear
                ],
                'planned_installment_snapshot' => $installmentSnapshot['has_data'] ? $installmentSnapshot : null,
                'planned_target_tables'    => $installmentSnapshot['has_data']
                    ? ['students', 'fee_legacy_installments', 'fee_legacy_year_balances']
                    : ['students'],
                'warnings'                 => $rowWarnings
            ];
        }

        fclose($fp);

        return [
            'source_file'                => basename($filePath),
            'source_hash'                => $sourceHash,
            'table_name'                 => $tableName,
            'status'                     => empty($planWarnings) ? 'valid' : 'warning',
            'total_records'              => $recordCount,
            'active_records_count'       => count($plannedRecords),
            'deleted_records_count'      => $deletedCount,
            'direct_2nd_year_count'      => $direct2ndYearCount,
            'duplicate_count'            => count($duplicates),
            'conflict_count'             => count($conflicts),
            'field_mappings'             => $fieldMap,
            'tenant_validation_skipped'  => $tenantValidationSkipped,
            'notes'                      => $notes,
            'duplicates'                 => $duplicates,
            'conflicts'                  => $conflicts,
            'planned_records'            => $plannedRecords,
            'warnings'                   => $planWarnings
        ];
    }
}

/**
 * FoxPro Fee & Challan Payment DBF Mapper & Staging Validator (Module G Chunk F)
 * 
 * Maps legacy FoxPro fee and challan tables (FEEREC, FEEREC1, FEES, VOUCHER_MAS, VOUCHER102, OTHER_FEE, etc.)
 * to planned ScholarAIMS fee invoices and payment records.
 * Resolves legacy field aliases, validates roll numbers against planned student admissions,
 * flags defect records (orphans, duplicates, conflicts, missing roll numbers, non-positive amounts, invalid dates),
 * and preserves legacy reference tracking metadata with zero database writes during dry-run.
 */
class FoxProFeeMapper {

    /**
     * Determine if a given table filename represents an active student fee payment, challan, or receipt ledger.
     * Institutional fee schedules/rates (fee.dbf, fees.dbf) and catalogs (other_name.dbf, counter_fee_name.dbf)
     * are explicitly excluded from fee payments.
     */
    public static function isFeeTable(string $tableName): bool {
        $clean = strtolower(pathinfo(trim($tableName), PATHINFO_FILENAME));

        // Explicitly exclude fee rate structures and fee head catalogs
        if (self::isFeeStructureTable($clean)) {
            return false;
        }

        $feePaymentKeywords = [
            'feerec',
            'feerec1',
            'fee_rec',
            'fee_rec1',
            'voucher_mas',
            'voucher_det',
            'voucher100',
            'voucher101',
            'voucher102',
            'other_fee',
            'other_fee_ii'
        ];

        if (in_array($clean, $feePaymentKeywords, true)) {
            return true;
        }

        // Match table patterns starting with feerec, fee_rec, other_fee, or specific voucher prefixes
        if (preg_match('/^(feerec|fee_rec|other_fee|voucher10\d|voucher_mas|voucher_det)/i', $clean)) {
            return true;
        }

        return false;
    }

    /**
     * Determine if a given table represents institutional fee rate structures, catalogs, or scratchpads
     */
    public static function isFeeStructureTable(string $tableName): bool {
        $clean = strtolower(pathinfo(trim($tableName), PATHINFO_FILENAME));
        $structureKeywords = [
            'fee',
            'fees',
            'fee_calc',
            'other_name',
            'counter_fee_name',
            'voucher_other_name'
        ];

        return in_array($clean, $structureKeywords, true);
    }

    /**
     * Case-insensitive resolution of legacy DBF field names to canonical fee fields
     */
    public static function resolveFieldMap(array $fields): array {
        $aliases = [
            'roll_no'        => ['roll_no', 'rollno', 'r_no', 'rno', 'cur_roll', 'current_roll', 'student_id', 's_roll_no', 'st_no'],
            'challan_no'     => ['challan_no', 'challan', 'ch_no', 'vno', 'v_no', 'voucher_no', 'cno', 'slip_no', 'bill_no', 'rg_ch_no', 'v_no1'],
            'amount'         => ['amount', 'total_amount', 'fee_amount', 'paid_amount', 'amt', 'charges', 'net_amount', 'total', 'sub_total1', 'amount1', 'rg_amount'],
            'payment_date'   => ['date_rec', 'fee_date', 'pay_date', 'payment_date', 'da1', 'date', 'rec_date', 'ch_date', 'post_date', 'rg_fee_da2'],
            'receipt_no'     => ['receipt_no', 'rec_no', 'rcpt_no', 'sno', 'sr_no', 'no'],
            'fee_head'       => ['head_id', 'head_name', 'desc', 'fee_head', 'head', 'fee_type', 'particulars', 'remarks'],
            'payment_method' => ['mode', 'pay_mode', 'cash_bank', 'bank', 'type', 'method'],
            'month'          => ['month', 'fee_month', 'mo', 'm_no', 'period_month', 'month_name'],
            'year'           => ['year', 'fee_year', 'yr', 'session_year', 'term', 'year_adm'],
            'cashier'        => ['nam1', 'cashier', 'user', 'post_by', 'operator', 'name_e', 'login_name']
        ];

        $fieldMap = [];
        $fieldNamesLower = [];
        foreach ($fields as $f) {
            $fieldNamesLower[strtolower($f['name'])] = $f['name'];
        }

        foreach ($aliases as $canonical => $candidates) {
            foreach ($candidates as $candidate) {
                if (isset($fieldNamesLower[$candidate])) {
                    $fieldMap[$canonical] = $fieldNamesLower[$candidate];
                    break;
                }
            }
        }

        return $fieldMap;
    }

    /**
     * Normalize date string to YYYY-MM-DD format
     */
    public static function normalizeDate(?string $raw): ?string {
        if ($raw === null) {
            return null;
        }
        $val = trim($raw);
        if ($val === '' || $val === '00000000' || $val === '0000-00-00') {
            return null;
        }

        // YYYYMMDD
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $val, $m)) {
            $y = (int)$m[1];
            $mo = (int)$m[2];
            $d = (int)$m[3];
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
            return null;
        }

        // YYYY-MM-DD
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $val, $m)) {
            $y = (int)$m[1];
            $mo = (int)$m[2];
            $d = (int)$m[3];
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
            return null;
        }

        // DD/MM/YYYY or DD-MM-YYYY
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $val, $m)) {
            $d = (int)$m[1];
            $mo = (int)$m[2];
            $y = (int)$m[3];
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
            return null;
        }

        return null;
    }

    /**
     * Normalize amount value to numeric float or null
     */
    public static function normalizeAmount($raw): ?float {
        if ($raw === null) {
            return null;
        }
        $clean = trim((string)$raw);
        if ($clean === '' || !is_numeric($clean)) {
            return null;
        }
        return (float)$clean;
    }

    /**
     * Build stable, column-safe identities for one legacy invoice and payment.
     * The legacy reference is part of the title because fee_invoices currently
     * enforces uniqueness by institution, student, title, and due date.
     */
    public static function buildInvoiceIdentity(
        string $feeHead,
        ?string $month,
        ?string $challanNo,
        ?string $receiptNo,
        ?string $sourceHash,
        int $recordIndex
    ): array {
        $compactRef = static function (string $value): string {
            $value = trim($value);
            return strlen($value) <= 50
                ? $value
                : substr($value, 0, 33) . '-' . strtoupper(substr(hash('sha256', $value), 0, 16));
        };

        $seed = trim((string)$sourceHash) . '|' . $recordIndex . '|' . $feeHead . '|' . (string)$month;
        $fallback = 'LEG-' . strtoupper(substr(hash('sha256', $seed), 0, 16));
        $invoiceRef = $compactRef(trim((string)$challanNo) ?: (trim((string)$receiptNo) ?: $fallback));
        $paymentRef = $compactRef(trim((string)$receiptNo) ?: 'LEG-P-' . strtoupper(substr(hash('sha256', $seed . '|payment'), 0, 16)));

        $baseTitle = trim($feeHead) ?: 'Legacy Fee';
        if (trim((string)$month) !== '') {
            $baseTitle .= ' (' . trim((string)$month) . ')';
        }
        $suffix = ' [Legacy ' . $invoiceRef . ']';
        $maxBaseBytes = max(0, 255 - strlen($suffix));
        $baseTitle = function_exists('mb_strcut')
            ? mb_strcut($baseTitle, 0, $maxBaseBytes, 'UTF-8')
            : substr($baseTitle, 0, $maxBaseBytes);

        return [
            'title' => $baseTitle . $suffix,
            'consumer_number' => $invoiceRef,
            'transaction_ref' => $paymentRef,
        ];
    }

    /**
     * Build detailed fee and challan payment dry-run import plan
     */
    public static function buildFeeImportPlan(
        string $filePath,
        array $meta,
        array $options = [],
        ?mysqli $conn = null,
        ?int $institutionId = null,
        array $knownStudentRolls = []
    ): array {
        $encoding = $options['encoding'] ?? 'CP1252';
        $tableName = $meta['table_name'] ?? basename($filePath);
        $recordCount = (int)($meta['record_count'] ?? 0);
        $headerLength = (int)($meta['header_length'] ?? 0);
        $recordLength = (int)($meta['record_length'] ?? 0);
        $fields = $meta['fields'] ?? [];

        $sourceHash = file_exists($filePath) ? hash_file('sha256', $filePath) : null;
        $fieldMap = self::resolveFieldMap($fields);

        // Precompute field offsets
        $fieldOffsets = [];
        $curOffset = 1; // skip 1-byte deletion flag
        foreach ($fields as $f) {
            $fieldOffsets[$f['name']] = [
                'offset'   => $curOffset,
                'length'   => (int)$f['length'],
                'type'     => $f['type'],
                'decimals' => (int)($f['decimals'] ?? 0)
            ];
            $curOffset += (int)$f['length'];
        }

        // If tenant DB is provided, load existing database student roll numbers
        $tenantValidationSkipped = true;
        $notes = [];
        if ($conn instanceof mysqli && $institutionId !== null && $institutionId > 0) {
            $stmt = $conn->prepare("SELECT roll_no, name AS full_name FROM students WHERE institution_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $institutionId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    if (!empty($row['roll_no'])) {
                        $norm = strtoupper(trim($row['roll_no']));
                        if (!isset($knownStudentRolls[$norm])) {
                            $knownStudentRolls[$norm] = [
                                'full_name' => trim($row['full_name']),
                                'source'    => 'database'
                            ];
                        }
                    }
                }
                $stmt->close();
                $tenantValidationSkipped = false;
            }
        }

        if ($tenantValidationSkipped) {
            $notes[] = "Tenant context omitted or inactive: student cross-reference validated against planned student admissions only. Database validation skipped.";
        }

        $fp = @fopen($filePath, 'rb');
        if (!$fp) {
            return [
                'source_file'               => basename($filePath),
                'source_hash'               => $sourceHash,
                'table_name'                => $tableName,
                'status'                    => 'error',
                'message'                   => "Unable to open file for fee import plan: {$filePath}",
                'total_records'             => $recordCount,
                'active_records_count'      => 0,
                'deleted_records_count'     => 0,
                'total_amount_collected'    => 0.0,
                'orphan_count'              => 0,
                'duplicate_count'           => 0,
                'conflict_count'            => 0,
                'missing_roll_count'        => 0,
                'field_mappings'            => $fieldMap,
                'tenant_validation_skipped' => $tenantValidationSkipped,
                'notes'                     => $notes,
                'orphans'                   => [],
                'duplicates'                => [],
                'conflicts'                 => [],
                'planned_records'           => [],
                'warnings'                  => ["Unable to open file {$filePath}"]
            ];
        }

        $planWarnings = [];
        $plannedRecords = [];
        $orphans = [];
        $duplicates = [];
        $conflicts = [];
        $seenChallans = [];
        $deletedCount = 0;
        $missingRollCount = 0;
        $totalCollectedAmount = 0.0;

        fseek($fp, $headerLength);

        for ($r = 0; $r < $recordCount; $r++) {
            $rawRecord = fread($fp, $recordLength);
            if ($rawRecord === false || strlen($rawRecord) < $recordLength) {
                $planWarnings[] = "Table '{$tableName}': Premature EOF or truncated record at index {$r}.";
                break;
            }

            // Check deletion flag (0x2A / '*')
            if (ord($rawRecord[0]) === 0x2A) {
                $deletedCount++;
                continue;
            }

            $rowWarnings = [];

            // Helper to fetch parsed value by canonical field key
            $getFieldValue = function(string $canonicalKey) use ($fieldMap, $fieldOffsets, $rawRecord, $encoding, $tableName, $r, &$rowWarnings) {
                if (!isset($fieldMap[$canonicalKey])) {
                    return null;
                }
                $actualName = $fieldMap[$canonicalKey];
                if (!isset($fieldOffsets[$actualName])) {
                    return null;
                }
                $info = $fieldOffsets[$actualName];
                $rawChunk = substr($rawRecord, $info['offset'], $info['length']);
                $parsed = FoxProDbfReader::parseFieldValue(
                    $rawChunk,
                    $info['type'],
                    $info['decimals'],
                    $encoding,
                    $tableName,
                    $actualName,
                    $r,
                    $rowWarnings
                );
                if ($parsed === null) {
                    return null;
                }
                $valStr = trim((string)$parsed);
                return $valStr === '' ? null : $valStr;
            };

            // Helper to get raw trimmed chunk before type parsing
            $getRawChunk = function(string $canonicalKey) use ($fieldMap, $fieldOffsets, $rawRecord) {
                if (!isset($fieldMap[$canonicalKey])) {
                    return null;
                }
                $actualName = $fieldMap[$canonicalKey];
                if (!isset($fieldOffsets[$actualName])) {
                    return null;
                }
                $info = $fieldOffsets[$actualName];
                $trimmed = trim(substr($rawRecord, $info['offset'], $info['length']), "\0 \t\n\r");
                return $trimmed === '' ? null : $trimmed;
            };

            $rollNoRaw     = $getFieldValue('roll_no');
            $challanRaw    = $getFieldValue('challan_no');
            $amountRaw     = $getFieldValue('amount');
            $dateRaw       = $getFieldValue('payment_date');
            $rawDate       = $getRawChunk('payment_date');
            $receiptRaw    = $getFieldValue('receipt_no');
            $headRaw       = $getFieldValue('fee_head');
            $methodRaw     = $getFieldValue('payment_method');
            $monthRaw      = $getFieldValue('month');
            $yearRaw       = $getFieldValue('year');
            $cashierRaw    = $getFieldValue('cashier');

            // Normalized identity & payment details
            $rollNo        = $rollNoRaw !== null ? trim($rollNoRaw) : null;
            $challanNo     = $challanRaw !== null ? trim($challanRaw) : null;
            $amount        = self::normalizeAmount($amountRaw);
            $paymentDate   = self::normalizeDate($dateRaw ?? $rawDate);
            $receiptNo     = $receiptRaw !== null ? trim($receiptRaw) : null;
            $feeHead       = $headRaw !== null ? trim($headRaw) : 'Tuition / General Fee';
            $paymentMethod = $methodRaw !== null ? strtolower(trim($methodRaw)) : 'cash';
            $month         = $monthRaw !== null ? trim($monthRaw) : null;
            $year          = $yearRaw !== null ? trim($yearRaw) : null;
            $cashier       = $cashierRaw !== null ? trim($cashierRaw) : null;

            // Defect Check 1: Missing roll_no
            $isMissingRoll = false;
            if ($rollNo === null || $rollNo === '') {
                $isMissingRoll = true;
                $missingRollCount++;
                $amtDisplay = $amount !== null ? number_format($amount, 2) : '0.00';
                $warn = "Table '{$tableName}': Record #" . ($r + 1) . " has payment amount {$amtDisplay} but missing or empty roll_no.";
                $rowWarnings[] = "Missing required roll_no.";
                $planWarnings[] = $warn;
            }

            // Defect Check 2: Orphan receipt (roll_no not in planned students or DB)
            $isOrphan = false;
            $matchedStudent = null;
            if ($rollNo !== null && $rollNo !== '') {
                $normRoll = strtoupper($rollNo);
                if (!isset($knownStudentRolls[$normRoll])) {
                    $isOrphan = true;
                    $challanDisplay = $challanNo !== null ? $challanNo : '[NO_CHALLAN]';
                    $warn = "Table '{$tableName}': Record #" . ($r + 1) . " (Challan: '{$challanDisplay}') references student roll_no '{$rollNo}' which does not exist in planned student admissions or database.";
                    $rowWarnings[] = "Orphan receipt: student roll_no '{$rollNo}' not found.";
                    $planWarnings[] = $warn;
                    $orphans[] = [
                        'record_index' => $r,
                        'roll_no'      => $rollNo,
                        'challan_no'   => $challanNo,
                        'amount'       => $amount,
                        'payment_date' => $paymentDate
                    ];
                } else {
                    $matchedStudent = $knownStudentRolls[$normRoll];
                }
            }

            // Defect Check 3: Invalid or non-positive amount
            if ($amount === null || $amount <= 0) {
                $warn = "Table '{$tableName}': Record #" . ($r + 1) . " (Challan: '" . ($challanNo ?? 'N/A') . "') has invalid or non-positive fee amount '" . ($amountRaw ?? '') . "'.";
                $rowWarnings[] = "Invalid or non-positive fee amount.";
                $planWarnings[] = $warn;
            } else {
                $totalCollectedAmount += $amount;
            }

            // Defect Check 4: Invalid payment date
            if ($rawDate !== null && $rawDate !== '00000000' && $rawDate !== '0000-00-00' && $rawDate !== '//' && $paymentDate === null) {
                $warn = "Table '{$tableName}': Record #" . ($r + 1) . " has invalid payment date '{$rawDate}'.";
                $rowWarnings[] = "Invalid payment date.";
                $planWarnings[] = $warn;
            }

            // Defect Check 5: Duplicate and conflicting challan numbers
            if ($challanNo !== null && $challanNo !== '') {
                $normChallan = strtoupper($challanNo);
                if (isset($seenChallans[$normChallan])) {
                    $prev = $seenChallans[$normChallan];
                    $prevRoll = strtoupper($prev['roll_no'] ?? '');
                    $curRoll = strtoupper($rollNo ?? '');

                    if ($prevRoll !== '' && $curRoll !== '' && $prevRoll === $curRoll && abs(($prev['amount'] ?? 0) - ($amount ?? 0)) < 0.001) {
                        // Exact duplicate challan (same student and same amount)
                        $warn = "Table '{$tableName}': Record #" . ($r + 1) . " has duplicate challan_no '{$challanNo}' (matches record #" . ($prev['first_index'] + 1) . ").";
                        $rowWarnings[] = "Duplicate challan_no '{$challanNo}' matches record #" . ($prev['first_index'] + 1) . ".";
                        $planWarnings[] = $warn;
                        $duplicates[] = [
                            'challan_no'        => $challanNo,
                            'roll_no'           => $rollNo,
                            'amount'            => $amount,
                            'first_record'      => $prev['first_index'],
                            'duplicate_record'  => $r
                        ];
                    } else {
                        // Conflicting challan (assigned to different student or different amount)
                        $warn = "Table '{$tableName}': Record #" . ($r + 1) . " has conflicting challan_no '{$challanNo}' for roll_no '{$rollNo}' (previously assigned to record #" . ($prev['first_index'] + 1) . " roll_no '{$prev['roll_no']}').";
                        $rowWarnings[] = "Conflicting challan_no '{$challanNo}' assigned to multiple students or differing amounts.";
                        $planWarnings[] = $warn;
                        $conflicts[] = [
                            'challan_no'        => $challanNo,
                            'first_record'      => $prev['first_index'],
                            'first_roll'        => $prev['roll_no'],
                            'first_amount'      => $prev['amount'],
                            'conflict_record'   => $r,
                            'conflict_roll'     => $rollNo,
                            'conflict_amount'   => $amount
                        ];
                    }
                } else {
                    $seenChallans[$normChallan] = [
                        'first_index' => $r,
                        'roll_no'     => $rollNo,
                        'amount'      => $amount,
                        'date'        => $paymentDate
                    ];
                }
            }

            // Build planned fee payment record
            $plannedRecords[] = [
                'source_file'            => basename($filePath),
                'legacy_record_index'    => $r,
                'legacy_deleted'         => false,
                'legacy_reference'       => [
                    'legacy_table'        => $tableName,
                    'legacy_record_index' => $r,
                    'legacy_roll_no'      => $rollNoRaw,
                    'legacy_challan_no'   => $challanRaw,
                    'source_hash'         => $sourceHash
                ],
                'planned_fee_payment'    => [
                    'roll_no'           => $rollNo,
                    'challan_no'        => $challanNo,
                    'amount'            => $amount,
                    'payment_date'      => $paymentDate,
                    'receipt_no'        => $receiptNo,
                    'fee_head'          => $feeHead,
                    'payment_method'    => $paymentMethod,
                    'month'             => $month,
                    'year'              => $year,
                    'cashier'           => $cashier,
                    'is_orphan'         => $isOrphan,
                    'matched_student'   => $matchedStudent['full_name'] ?? null
                ],
                'planned_target_tables'  => ['fee_invoices', 'fee_payments'],
                'warnings'               => $rowWarnings
            ];

            foreach ($rowWarnings as $rw) {
                if (!in_array($rw, $planWarnings, true)) {
                    $planWarnings[] = $rw;
                }
            }
        }

        fclose($fp);

        return [
            'source_file'               => basename($filePath),
            'source_hash'               => $sourceHash,
            'table_name'                => $tableName,
            'status'                    => empty($planWarnings) ? 'valid' : 'warning',
            'total_records'             => $recordCount,
            'active_records_count'      => count($plannedRecords),
            'deleted_records_count'     => $deletedCount,
            'total_amount_collected'    => $totalCollectedAmount,
            'orphan_count'              => count($orphans),
            'duplicate_count'           => count($duplicates),
            'conflict_count'            => count($conflicts),
            'missing_roll_count'        => $missingRollCount,
            'field_mappings'            => $fieldMap,
            'tenant_validation_skipped' => $tenantValidationSkipped,
            'notes'                     => $notes,
            'orphans'                   => $orphans,
            'duplicates'                => $duplicates,
            'conflicts'                 => $conflicts,
            'planned_records'           => $plannedRecords,
            'warnings'                  => $planWarnings
        ];
    }
}

/**
 * ScholarAIMS - FoxPro Accounting & Daybook DBF Mapper (Module G Chunk G)
 * 
 * Maps legacy FoxPro accounting voucher tables (VOUCHER, VOUCHERS, VOUCH, DAYBOOK, JOURNAL, CASHBOOK, BANKBOOK, LEDGER)
 * to ScholarAIMS double-entry ledger entities (accounting_vouchers & accounting_ledger_entries).
 */
class FoxProVoucherMapper {
    /**
     * Determine if a given table represents general accounting vouchers or daybook ledgers
     */
    public static function isVoucherTable(string $tableName): bool {
        $clean = strtolower(pathinfo(trim($tableName), PATHINFO_FILENAME));

        // Exclude student and admission tables
        if (FoxProStudentMapper::isStudentTable($clean)) {
            return false;
        }

        // Exclude fee payment tables and fee structure tables (handled in Chunk F / fee management)
        if (FoxProFeeMapper::isFeeTable($clean) || FoxProFeeMapper::isFeeStructureTable($clean)) {
            return false;
        }

        $voucherKeywords = [
            'voucher',
            'vouchers',
            'vouch',
            'daybook',
            'journal',
            'cashbook',
            'bankbook',
            'ledger'
        ];

        if (in_array($clean, $voucherKeywords, true)) {
            return true;
        }

        if (preg_match('/^(voucher|vouchers|vouch|daybook|journal|cashbook|bankbook|ledger)(\d*|_.*)?$/i', $clean)) {
            return true;
        }

        return false;
    }

    /**
     * Case-insensitive resolution of legacy DBF field names to canonical voucher fields
     */
    public static function resolveFieldMap(array $fields): array {
        $aliases = [
            'voucher_no'      => ['voucher_no', 'v_no', 'vno', 'vouch_no', 'vr_no', 'vrno', 'bill_no', 'ref_no', 'doc_no', 'sno', 'cno'],
            'voucher_type'    => ['voucher_type', 'v_type', 'vtype', 'type', 'vr_type', 'tr_type', 'trans_type', 'mode', 'v_mode'],
            'voucher_date'    => ['voucher_date', 'v_date', 'vdate', 'date', 'trans_date', 'vr_date', 'post_date', 'entry_date', 'da1', 'ch_date'],
            'debit'           => ['debit', 'dr', 'dr_amount', 'debit_amt', 'damount', 'amount_dr', 'dr_amt'],
            'credit'          => ['credit', 'cr', 'cr_amount', 'credit_amt', 'camount', 'amount_cr', 'cr_amt'],
            'amount'          => ['amount', 'total_amount', 'amt', 'total', 'net_amount', 'charges', 'paid_amount', 'v_amount'],
            'account_code'    => ['account_code', 'acc_code', 'ac_code', 'code', 'head_code', 'gl_code', 'acc_no', 'head_id', 'a_code'],
            'account_name'    => ['account_name', 'acc_name', 'ac_name', 'head_name', 'particulars', 'particular', 'title', 'account', 'head'],
            'description'     => ['narration', 'desc', 'description', 'remarks', 'details', 'memo', 'note', 'rem'],
            'cheque_no'       => ['cheque_no', 'chq_no', 'chk_no', 'check_no', 'draft_no', 'slip_no'],
            'bank_name'       => ['bank_name', 'bank', 'branch', 'bank_branch'],
            'dr_cr_indicator' => ['dr_cr', 'd_c', 'type_dc', 'dc', 'entry_type', 'sign'],
            'challan_no'      => ['challan_no', 'challan', 'ch_no', 'slip_no', 'rg_ch_no'],
            'roll_no'         => ['roll_no', 'rollno', 'r_no', 'rno', 'student_id'],
            'cashier'         => ['operator', 'user', 'posted_by', 'post_by', 'nam1', 'username', 'created_by']
        ];

        $resolved = [];
        foreach ($aliases as $canonical => $possibleNames) {
            foreach ($fields as $f) {
                $fName = strtolower(trim($f['name'] ?? ''));
                if (in_array($fName, $possibleNames, true)) {
                    $resolved[$canonical] = $f['name'];
                    break;
                }
            }
        }

        return $resolved;
    }

    /**
     * Standardize legacy voucher type to canonical code (CRV, CPV, BRV, BPV, JV)
     */
    public static function normalizeVoucherType(?string $raw, string $voucherNo = ''): ?string {
        if ($raw !== null && trim($raw) !== '') {
            $u = strtoupper(trim($raw));
            if (in_array($u, ['CRV', 'CPV', 'BRV', 'BPV', 'JV'], true)) {
                return $u;
            }
            if ($u === 'CR' || str_contains($u, 'CASH RECEIPT') || str_contains($u, 'CASH_REC')) {
                return 'CRV';
            }
            if ($u === 'CP' || str_contains($u, 'CASH PAYMENT') || str_contains($u, 'CASH_PAY')) {
                return 'CPV';
            }
            if ($u === 'BR' || str_contains($u, 'BANK RECEIPT') || str_contains($u, 'BANK_REC')) {
                return 'BRV';
            }
            if ($u === 'BP' || str_contains($u, 'BANK PAYMENT') || str_contains($u, 'BANK_PAY')) {
                return 'BPV';
            }
            if ($u === 'JVR' || $u === 'JOURNAL' || $u === 'GEN' || $u === 'GENERAL') {
                return 'JV';
            }
        }

        // Infer from voucher number prefix if available
        if ($voucherNo !== '') {
            $normNo = strtoupper(trim($voucherNo));
            if (preg_match('/^(CRV|CR)[\-_0-9]/i', $normNo)) return 'CRV';
            if (preg_match('/^(CPV|CP)[\-_0-9]/i', $normNo)) return 'CPV';
            if (preg_match('/^(BRV|BR)[\-_0-9]/i', $normNo)) return 'BRV';
            if (preg_match('/^(BPV|BP)[\-_0-9]/i', $normNo)) return 'BPV';
            if (preg_match('/^(JV|JVR)[\-_0-9]/i', $normNo)) return 'JV';
        }

        return null;
    }

    /**
     * Parse date string into YYYY-MM-DD or return null
     */
    public static function normalizeDate(?string $raw): ?string {
        if ($raw === null) {
            return null;
        }

        $clean = trim($raw);
        if ($clean === '' || $clean === '00000000' || $clean === '0000-00-00') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            [$y, $m, $d] = explode('-', $clean);
            return checkdate((int)$m, (int)$d, (int)$y) ? $clean : null;
        }

        if (preg_match('/^\d{8}$/', $clean)) {
            $y = substr($clean, 0, 4);
            $m = substr($clean, 4, 2);
            $d = substr($clean, 6, 2);
            return checkdate((int)$m, (int)$d, (int)$y) ? "{$y}-{$m}-{$d}" : null;
        }

        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $clean, $matches)) {
            $d = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
            $m = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
            $y = $matches[3];
            if (checkdate((int)$m, (int)$d, (int)$y)) {
                return "{$y}-{$m}-{$d}";
            }
            if (checkdate((int)$d, (int)$m, (int)$y)) {
                return "{$y}-{$d}-{$m}";
            }
        }

        return null;
    }

    /**
     * Parse numeric amounts into rounded 2-decimal floats
     */
    public static function normalizeAmount($raw): ?float {
        if ($raw === null) {
            return null;
        }
        $str = trim((string)$raw);
        if ($str === '' || !is_numeric($str)) {
            return null;
        }
        return round((float)$str, 2);
    }

    /**
     * Build comprehensive dry-run voucher import plan
     */
    public static function buildVoucherImportPlan(
        string $filePath,
        array $tableMeta,
        array $options,
        ?mysqli $conn = null,
        ?int $institutionId = null,
        array $knownFeeChallans = [],
        array $knownStudentRolls = [],
        array &$globalSeenVouchers = []
    ): array {
        $tableName = $tableMeta['table_name'] ?? pathinfo($filePath, PATHINFO_FILENAME);
        $fields = $tableMeta['fields'] ?? [];
        $recordCount = (int)($tableMeta['record_count'] ?? 0);
        $recordLength = (int)($tableMeta['record_length'] ?? 0);
        $headerLength = (int)($tableMeta['header_length'] ?? 0);
        $encoding = $options['encoding'] ?? 'CP1252';

        $fieldMap = self::resolveFieldMap($fields);

        // Precompute field byte offsets within record
        $fieldOffsets = [];
        $currentOffset = 1; // Byte 0 is deletion flag
        foreach ($fields as $f) {
            $fName = $f['name'];
            $fLen = (int)$f['length'];
            $fieldOffsets[$fName] = [
                'offset' => $currentOffset,
                'length' => $fLen,
                'type'   => $f['type']
            ];
            $currentOffset += $fLen;
        }

        $fp = @fopen($filePath, 'rb');
        if (!$fp) {
            return [
                'source_file' => basename($filePath),
                'table_name'  => $tableName,
                'status'      => 'error',
                'warnings'    => ["Unable to open DBF file at {$filePath}"]
            ];
        }

        $activeRows = [];
        $deletedCount = 0;
        $planWarnings = [];

        for ($r = 0; $r < $recordCount; $r++) {
            $recordPos = $headerLength + ($r * $recordLength);
            fseek($fp, $recordPos, SEEK_SET);
            $recordData = fread($fp, $recordLength);
            if (strlen($recordData) < $recordLength) {
                $planWarnings[] = "Table '{$tableName}': Premature EOF at record #" . ($r + 1);
                break;
            }

            $delFlag = ord($recordData[0]);
            if ($delFlag === 0x2A || $recordData[0] === '*') {
                $deletedCount++;
                continue;
            }

            $sourceHash = hash('sha256', $recordData);

            $getChunk = function(string $canonical) use ($fieldMap, $fieldOffsets, $recordData, $encoding): ?string {
                if (!isset($fieldMap[$canonical])) {
                    return null;
                }
                $origName = $fieldMap[$canonical];
                if (!isset($fieldOffsets[$origName])) {
                    return null;
                }
                $meta = $fieldOffsets[$origName];
                $rawChunk = substr($recordData, $meta['offset'], $meta['length']);
                if ($rawChunk === false) {
                    return null;
                }
                $trimmed = trim($rawChunk);
                if ($trimmed === '') {
                    return null;
                }
                if ($encoding !== 'UTF-8') {
                    $conv = @iconv($encoding, 'UTF-8//IGNORE', $trimmed);
                    if ($conv !== false) {
                        return trim($conv);
                    }
                }
                return $trimmed;
            };

            $getRawChunk = function(string $canonical) use ($fieldMap, $fieldOffsets, $recordData): ?string {
                if (!isset($fieldMap[$canonical])) return null;
                $origName = $fieldMap[$canonical];
                if (!isset($fieldOffsets[$origName])) return null;
                $meta = $fieldOffsets[$origName];
                $rawChunk = substr($recordData, $meta['offset'], $meta['length']);
                return $rawChunk !== false ? trim($rawChunk) : null;
            };

            $vNoRaw       = $getChunk('voucher_no');
            $vTypeRaw     = $getChunk('voucher_type');
            $vDateRaw     = $getChunk('voucher_date');
            $vDateRawOrig = $getRawChunk('voucher_date');
            $debitRaw     = $getChunk('debit');
            $creditRaw    = $getChunk('credit');
            $amountRaw    = $getChunk('amount');
            $accCodeRaw   = $getChunk('account_code');
            $accNameRaw   = $getChunk('account_name');
            $descRaw      = $getChunk('description');
            $chqNoRaw     = $getChunk('cheque_no');
            $bankRaw      = $getChunk('bank_name');
            $dcRaw        = $getChunk('dr_cr_indicator');
            $cashierRaw   = $getChunk('cashier');
            $challanRaw   = $getChunk('challan_no');
            $rollRaw      = $getChunk('roll_no');

            $activeRows[] = [
                'record_index'    => $r,
                'source_hash'     => $sourceHash,
                'v_no_raw'        => $vNoRaw,
                'v_type_raw'      => $vTypeRaw,
                'v_date_raw'      => $vDateRaw,
                'v_date_raw_orig' => $vDateRawOrig,
                'debit_raw'       => $debitRaw,
                'credit_raw'      => $creditRaw,
                'amount_raw'      => $amountRaw,
                'acc_code_raw'    => $accCodeRaw,
                'acc_name_raw'    => $accNameRaw,
                'desc_raw'        => $descRaw,
                'chq_no_raw'      => $chqNoRaw,
                'bank_raw'        => $bankRaw,
                'dc_raw'          => $dcRaw,
                'cashier_raw'     => $cashierRaw,
                'challan_raw'     => $challanRaw,
                'roll_raw'        => $rollRaw
            ];
        }

        fclose($fp);

        // Group consecutive rows with the same voucher_no as multi-row vouchers.
        // If a voucher_no that was previously finalized appears again (either in this file or across staged files), track as duplicate voucher.
        $voucherGroups = [];
        $duplicateVouchers = [];
        $currentGroup = null;

        foreach ($activeRows as $row) {
            $rawVNo = $row['v_no_raw'];
            $vKey = !empty($rawVNo) ? strtoupper(trim($rawVNo)) : null;

            if ($vKey === null) {
                if ($currentGroup !== null) {
                    $voucherGroups[] = $currentGroup;
                    if ($currentGroup['v_key'] !== null && !isset($globalSeenVouchers[$currentGroup['v_key']])) {
                        $globalSeenVouchers[$currentGroup['v_key']] = [
                            'voucher_no'   => $currentGroup['v_no'],
                            'source_file'  => basename($filePath),
                            'table_name'   => $tableName,
                            'record_index' => $currentGroup['rows'][0]['record_index']
                        ];
                    }
                    $currentGroup = null;
                }
                $voucherGroups[] = [
                    'v_key' => null,
                    'v_no'  => 'ROW-' . ($row['record_index'] + 1),
                    'rows'  => [$row]
                ];
                continue;
            }

            if (isset($globalSeenVouchers[$vKey])) {
                if ($currentGroup !== null) {
                    $voucherGroups[] = $currentGroup;
                    if ($currentGroup['v_key'] !== null && !isset($globalSeenVouchers[$currentGroup['v_key']])) {
                        $globalSeenVouchers[$currentGroup['v_key']] = [
                            'voucher_no'   => $currentGroup['v_no'],
                            'source_file'  => basename($filePath),
                            'table_name'   => $tableName,
                            'record_index' => $currentGroup['rows'][0]['record_index']
                        ];
                    }
                    $currentGroup = null;
                }

                $existing = $globalSeenVouchers[$vKey];
                $isCrossFile = ($existing['source_file'] !== basename($filePath));
                $duplicateVouchers[] = [
                    'voucher_no'       => trim($rawVNo),
                    'first_record'     => $existing['record_index'],
                    'duplicate_record' => $row['record_index'],
                    'first_source'     => $existing['source_file'],
                    'duplicate_source' => basename($filePath),
                    'is_cross_file'    => $isCrossFile
                ];

                if ($isCrossFile) {
                    $planWarnings[] = "Table '{$tableName}': Duplicate voucher_no '" . trim($rawVNo) . "' detected at record #" . ($row['record_index'] + 1) . " (already defined in '{$existing['source_file']}' at record #" . ($existing['record_index'] + 1) . ").";
                } else {
                    $planWarnings[] = "Table '{$tableName}': Duplicate voucher_no '" . trim($rawVNo) . "' detected at record #" . ($row['record_index'] + 1);
                }
                continue;
            }

            if ($currentGroup !== null) {
                if ($currentGroup['v_key'] === $vKey) {
                    $currentGroup['rows'][] = $row;
                    continue;
                } else {
                    $voucherGroups[] = $currentGroup;
                    if ($currentGroup['v_key'] !== null && !isset($globalSeenVouchers[$currentGroup['v_key']])) {
                        $globalSeenVouchers[$currentGroup['v_key']] = [
                            'voucher_no'   => $currentGroup['v_no'],
                            'source_file'  => basename($filePath),
                            'table_name'   => $tableName,
                            'record_index' => $currentGroup['rows'][0]['record_index']
                        ];
                    }
                    $currentGroup = null;
                }
            }

            $currentGroup = [
                'v_key' => $vKey,
                'v_no'  => trim($rawVNo),
                'rows'  => [$row]
            ];
        }

        if ($currentGroup !== null) {
            $voucherGroups[] = $currentGroup;
            if ($currentGroup['v_key'] !== null && !isset($globalSeenVouchers[$currentGroup['v_key']])) {
                $globalSeenVouchers[$currentGroup['v_key']] = [
                    'voucher_no'   => $currentGroup['v_no'],
                    'source_file'  => basename($filePath),
                    'table_name'   => $tableName,
                    'record_index' => $currentGroup['rows'][0]['record_index']
                ];
            }
        }

        $plannedVouchers = [];
        $unbalancedVouchers = [];
        $feeCrossReferencesCount = 0;
        $sumDebit = 0.0;
        $sumCredit = 0.0;

        foreach ($voucherGroups as $group) {
            $rows = $group['rows'];
            $firstRow = $rows[0];
            $vNo = $group['v_no'];

            if (empty($firstRow['v_no_raw'])) {
                $planWarnings[] = "Table '{$tableName}': Record #" . ($firstRow['record_index'] + 1) . " has missing or empty voucher_no.";
            }

            // Normalize voucher type
            $vType = self::normalizeVoucherType($firstRow['v_type_raw'], $vNo);
            if ($vType === null) {
                $vType = 'JV'; // Standard general journal voucher fallback
                if (!empty($firstRow['v_type_raw'])) {
                    $planWarnings[] = "Table '{$tableName}': Voucher '{$vNo}' has unrecognized voucher type '{$firstRow['v_type_raw']}'.";
                }
            }

            // Normalize date
            $vDate = self::normalizeDate($firstRow['v_date_raw']);
            if ($vDate === null && !empty($firstRow['v_date_raw_orig'])) {
                $planWarnings[] = "Table '{$tableName}': Voucher '{$vNo}' has invalid voucher date '{$firstRow['v_date_raw_orig']}'.";
            }
            $fiscalYear = $vDate ? substr($vDate, 0, 4) : date('Y');

            // Build planned ledger entries
            $entries = [];
            $isMultiRow = count($rows) > 1;

            if ($isMultiRow) {
                // Multi-row voucher: each row contributes an entry
                foreach ($rows as $rEntry) {
                    $dr = self::normalizeAmount($rEntry['debit_raw']);
                    $cr = self::normalizeAmount($rEntry['credit_raw']);
                    $amt = self::normalizeAmount($rEntry['amount_raw']);

                    if (($dr === null || $dr == 0.0) && ($cr === null || $cr == 0.0) && $amt !== null && $amt > 0) {
                        $dc = strtoupper(trim((string)($rEntry['dc_raw'] ?? '')));
                        if ($dc === 'D' || $dc === 'DR') {
                            $dr = $amt;
                            $cr = 0.0;
                        } elseif ($dc === 'C' || $dc === 'CR') {
                            $cr = $amt;
                            $dr = 0.0;
                        } else {
                            $dr = $amt;
                            $cr = 0.0;
                        }
                    }

                    $drVal = (float)($dr ?? 0.0);
                    $crVal = (float)($cr ?? 0.0);

                    if ($drVal <= 0 && $crVal <= 0 && $amt === null) {
                        $planWarnings[] = "Table '{$tableName}': Voucher '{$vNo}' record #" . ($rEntry['record_index'] + 1) . " has invalid or non-positive amount.";
                    }

                    $accName = $rEntry['acc_name_raw'] ?? ($drVal > 0 ? 'General Debit Account' : 'General Credit Account');

                    $entries[] = [
                        'account_code' => $rEntry['acc_code_raw'] ?? null,
                        'account_name' => $accName,
                        'debit'        => $drVal,
                        'credit'       => $crVal,
                        'narration'    => $rEntry['desc_raw'] ?? null
                    ];
                }
            } else {
                // Single row voucher
                $dr = self::normalizeAmount($firstRow['debit_raw']);
                $cr = self::normalizeAmount($firstRow['credit_raw']);
                $amt = self::normalizeAmount($firstRow['amount_raw']);

                if ($dr !== null && $cr !== null && $dr > 0 && $cr > 0) {
                    // Row has both debit and credit amounts
                    $entries[] = [
                        'account_code' => $firstRow['acc_code_raw'] ?? null,
                        'account_name' => $firstRow['acc_name_raw'] ?: 'Debit Ledger Leg',
                        'debit'        => (float)$dr,
                        'credit'       => 0.0,
                        'narration'    => $firstRow['desc_raw'] ?? null
                    ];
                    $entries[] = [
                        'account_code' => null,
                        'account_name' => 'Credit Ledger Leg',
                        'debit'        => 0.0,
                        'credit'       => (float)$cr,
                        'narration'    => $firstRow['desc_raw'] ?? null
                    ];
                } else {
                    $voucherAmt = $amt ?? ($dr ?? $cr);
                    if ($voucherAmt === null || $voucherAmt <= 0) {
                        $planWarnings[] = "Table '{$tableName}': Voucher '{$vNo}' has invalid or non-positive amount.";
                        $voucherAmt = 0.0;
                    }

                    $accName = $firstRow['acc_name_raw'] ?: 'General Account';
                    $bankName = $firstRow['bank_raw'] ?: 'Bank Account';

                    switch ($vType) {
                        case 'CRV': // Cash Receipt: Debit Cash, Credit Income/Account
                            $entries[] = [
                                'account_code' => null,
                                'account_name' => 'Cash in Hand',
                                'debit'        => (float)$voucherAmt,
                                'credit'       => 0.0,
                                'narration'    => $firstRow['desc_raw'] ?? 'Cash receipt'
                            ];
                            $entries[] = [
                                'account_code' => $firstRow['acc_code_raw'] ?? null,
                                'account_name' => $accName,
                                'debit'        => 0.0,
                                'credit'       => (float)$voucherAmt,
                                'narration'    => $firstRow['desc_raw'] ?? null
                            ];
                            break;
                        case 'CPV': // Cash Payment: Debit Expense/Account, Credit Cash
                            $entries[] = [
                                'account_code' => $firstRow['acc_code_raw'] ?? null,
                                'account_name' => $accName,
                                'debit'        => (float)$voucherAmt,
                                'credit'       => 0.0,
                                'narration'    => $firstRow['desc_raw'] ?? null
                            ];
                            $entries[] = [
                                'account_code' => null,
                                'account_name' => 'Cash in Hand',
                                'debit'        => 0.0,
                                'credit'       => (float)$voucherAmt,
                                'narration'    => $firstRow['desc_raw'] ?? 'Cash payment'
                            ];
                            break;
                        case 'BRV': // Bank Receipt: Debit Bank, Credit Income/Account
                            $entries[] = [
                                'account_code' => null,
                                'account_name' => $bankName,
                                'debit'        => (float)$voucherAmt,
                                'credit'       => 0.0,
                                'narration'    => $firstRow['desc_raw'] ?? 'Bank deposit receipt'
                            ];
                            $entries[] = [
                                'account_code' => $firstRow['acc_code_raw'] ?? null,
                                'account_name' => $accName,
                                'debit'        => 0.0,
                                'credit'       => (float)$voucherAmt,
                                'narration'    => $firstRow['desc_raw'] ?? null
                            ];
                            break;
                        case 'BPV': // Bank Payment: Debit Expense/Account, Credit Bank
                            $entries[] = [
                                'account_code' => $firstRow['acc_code_raw'] ?? null,
                                'account_name' => $accName,
                                'debit'        => (float)$voucherAmt,
                                'credit'       => 0.0,
                                'narration'    => $firstRow['desc_raw'] ?? null
                            ];
                            $entries[] = [
                                'account_code' => null,
                                'account_name' => $bankName,
                                'debit'        => 0.0,
                                'credit'       => (float)$voucherAmt,
                                'narration'    => $firstRow['desc_raw'] ?? 'Bank disbursement'
                            ];
                            break;
                        case 'JV':
                        default:
                            $entries[] = [
                                'account_code' => $firstRow['acc_code_raw'] ?? null,
                                'account_name' => $accName,
                                'debit'        => (float)$voucherAmt,
                                'credit'       => 0.0,
                                'narration'    => $firstRow['desc_raw'] ?? null
                            ];
                            $entries[] = [
                                'account_code' => null,
                                'account_name' => 'Journal Clearing Account',
                                'debit'        => 0.0,
                                'credit'       => (float)$voucherAmt,
                                'narration'    => $firstRow['desc_raw'] ?? null
                            ];
                            break;
                    }
                }
            }

            // Calculate totals
            $vDebit = 0.0;
            $vCredit = 0.0;
            foreach ($entries as $e) {
                $vDebit += round($e['debit'], 2);
                $vCredit += round($e['credit'], 2);
            }
            $vDebit = round($vDebit, 2);
            $vCredit = round($vCredit, 2);

            // Double-entry balancing verification
            $isBalanced = (abs($vDebit - $vCredit) <= 0.01);
            if (!$isBalanced) {
                $discrepancy = round(abs($vDebit - $vCredit), 2);
                $unbalancedVouchers[] = [
                    'voucher_no'     => $vNo,
                    'voucher_type'   => $vType,
                    'voucher_date'   => $vDate,
                    'total_debit'    => $vDebit,
                    'total_credit'   => $vCredit,
                    'discrepancy'    => $discrepancy,
                    'record_indices' => array_column($rows, 'record_index')
                ];
                $planWarnings[] = "Table '{$tableName}': Voucher '{$vNo}' is unbalanced: Total Debit ({$vDebit}) != Total Credit ({$vCredit}). Discrepancy: {$discrepancy}.";
            }

            // Fee collection cross-referencing
            $crossRef = null;
            $matchedFeeChallan = null;
            if (!empty($firstRow['challan_raw'])) {
                $normCh = strtoupper(trim($firstRow['challan_raw']));
                if (isset($knownFeeChallans[$normCh])) {
                    $matchedFeeChallan = $knownFeeChallans[$normCh];
                }
            }
            if ($matchedFeeChallan === null && !empty($firstRow['desc_raw'])) {
                foreach ($knownFeeChallans as $kCh => $chData) {
                    if (stripos($firstRow['desc_raw'], $kCh) !== false) {
                        $matchedFeeChallan = $chData;
                        break;
                    }
                }
            }
            if ($matchedFeeChallan !== null) {
                $feeCrossReferencesCount++;
                $crossRef = [
                    'type'         => 'fee_payment',
                    'challan_no'   => $matchedFeeChallan['challan_no'],
                    'matched'      => true,
                    'roll_no'      => $matchedFeeChallan['roll_no'] ?? null,
                    'fee_amount'   => $matchedFeeChallan['amount'] ?? null,
                    'source_table' => $matchedFeeChallan['source_table'] ?? null
                ];
            } elseif (!empty($firstRow['desc_raw']) && preg_match('/\b(salary|payroll|eobi|provident|gratuity)\b/i', $firstRow['desc_raw'])) {
                $crossRef = [
                    'type'    => 'payroll_disbursement',
                    'matched' => true
                ];
            }

            $sumDebit += $vDebit;
            $sumCredit += $vCredit;

            $plannedVouchers[] = [
                'source_file'           => basename($filePath),
                'voucher_no'            => $vNo,
                'voucher_type'          => $vType,
                'voucher_date'          => $vDate,
                'fiscal_year'           => $fiscalYear,
                'total_debit'           => $vDebit,
                'total_credit'          => $vCredit,
                'is_balanced'           => $isBalanced,
                'description'           => $firstRow['desc_raw'] ?? null,
                'cheque_no'             => $firstRow['chq_no_raw'] ?? null,
                'bank_name'             => $firstRow['bank_raw'] ?? null,
                'cross_reference'       => $crossRef,
                'entries'               => $entries,
                'legacy_reference'      => [
                    'legacy_table'        => $tableName,
                    'legacy_record_index' => $firstRow['record_index'],
                    'legacy_voucher_no'   => $firstRow['v_no_raw'],
                    'legacy_voucher_type' => $firstRow['v_type_raw'],
                    'source_hash'         => $firstRow['source_hash']
                ],
                'planned_target_tables' => ['accounting_vouchers', 'accounting_ledger_entries']
            ];
        }

        $tenantValidationSkipped = true;
        $notes = [];
        if ($institutionId !== null && $institutionId > 0 && $conn !== null) {
            $tenantValidationSkipped = false;
        } else {
            $notes[] = "Tenant context omitted or inactive (--institution-id omitted). Voucher plan compiled using offline validation with zero database queries.";
        }

        return [
            'source_file'                    => basename($filePath),
            'source_hash'                    => !empty($activeRows) ? $activeRows[0]['source_hash'] : null,
            'table_name'                     => $tableName,
            'status'                         => empty($planWarnings) ? 'valid' : 'warning',
            'total_records'                  => $recordCount,
            'active_records_count'           => count($activeRows),
            'deleted_records_count'          => $deletedCount,
            'planned_vouchers_count'         => count($plannedVouchers),
            'total_debit_amount'             => round($sumDebit, 2),
            'total_credit_amount'            => round($sumCredit, 2),
            'unbalanced_vouchers_count'      => count($unbalancedVouchers),
            'duplicate_vouchers_count'       => count($duplicateVouchers),
            'fee_cross_references_count'     => $feeCrossReferencesCount,
            'field_mappings'                 => $fieldMap,
            'tenant_validation_skipped'      => $tenantValidationSkipped,
            'notes'                          => $notes,
            'unbalanced'                     => $unbalancedVouchers,
            'duplicates'                     => $duplicateVouchers,
            'planned_records'                => $plannedVouchers,
            'warnings'                       => $planWarnings
        ];
    }
}

class FoxProMigrator {
    private ?mysqli $conn;

    public function __construct(?mysqli $conn = null) {
        $this->conn = $conn;
    }

    /**
     * Resolve database connection on-demand (only needed for execute mode verification)
     */
    private function getDbConnection(): ?mysqli {
        if ($this->conn !== null) {
            return $this->conn;
        }

        global $conn;
        if ($conn instanceof mysqli && !$conn->connect_error) {
            $this->conn = $conn;
            return $this->conn;
        }

        $dbConfigPath = __DIR__ . '/../connection/db_config.php';
        if (file_exists($dbConfigPath)) {
            require_once $dbConfigPath;
            if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
                $this->conn = $conn;
            }
        }

        return $this->conn;
    }

    /**
     * Check if the target institution ID exists in the database
     */
    public function institutionExists(int $institutionId): bool {
        $db = $this->getDbConnection();
        if (!$db) {
            return false;
        }

        $stmt = $db->prepare("SELECT id FROM institutions WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();

        return $exists;
    }

    /**
     * Map legacy FoxPro DBF table names to ScholarAIMS domain target
     */
    public static function mapTargetTable(string $tableName): array {
        $key = strtolower(trim($tableName));
        
        if (FoxProStudentMapper::isStudentTable($key)) {
            return [
                'module'       => 'Students & Admissions',
                'target_table' => 'students',
                'strategy'     => 'Upsert roll_no and student profiles with institution scoping'
            ];
        }

        if (FoxProFeeMapper::isFeeTable($key)) {
            return [
                'module'       => 'Fee Management',
                'target_table' => 'fee_invoices / fee_payments',
                'strategy'     => 'Map challan payments to invoices and captured payment records'
            ];
        }

        if (FoxProFeeMapper::isFeeStructureTable($key)) {
            return [
                'module'       => 'Fee Management',
                'target_table' => 'fee_structures / fee_heads',
                'strategy'     => 'Reference fee rate schedules and chargeable head definitions'
            ];
        }

        if (FoxProVoucherMapper::isVoucherTable($key)) {
            return [
                'module'       => 'Accounting & Daybook',
                'target_table' => 'accounting_vouchers / accounting_ledger_entries',
                'strategy'     => 'Translate legacy CRV/BRV/CPV/BPV into double-entry ledger entries'
            ];
        }

        switch ($key) {
            case 'student':
            case 'students':
            case 'stu_info':
                return [
                    'module'       => 'Students & Admissions',
                    'target_table' => 'students',
                    'strategy'     => 'Upsert roll_no and student profiles with institution scoping'
                ];
            case 'feerec':
            case 'feerec1':
            case 'fee_rec':
            case 'fee_rec1':
                return [
                    'module'       => 'Fee Management',
                    'target_table' => 'fee_invoices / fee_payments',
                    'strategy'     => 'Map challan payments to invoices and captured payment records'
                ];
            case 'fees':
            case 'fee':
            case 'fee_calc':
            case 'other_name':
            case 'counter_fee_name':
            case 'voucher_other_name':
                return [
                    'module'       => 'Fee Management',
                    'target_table' => 'fee_structures / fee_heads',
                    'strategy'     => 'Reference fee rate schedules and chargeable head definitions'
                ];
            case 'voucher':
            case 'vouchers':
            case 'vouch':
                return [
                    'module'       => 'Accounting & Daybook',
                    'target_table' => 'accounting_vouchers / accounting_ledger_entries',
                    'strategy'     => 'Translate legacy CRV/BRV/CPV/BPV into double-entry ledger entries'
                ];
            case 'salary':
            case 'staff':
            case 'payroll':
            case 'emp':
                return [
                    'module'       => 'Staff Payroll & EOBI',
                    'target_table' => 'staff_payroll_runs / staff_salary_structures',
                    'strategy'     => 'Map staff profiles, allowances, and historical payroll batches'
                ];
            case 'marks':
            case 'exam':
            case 'result':
            case 'results':
                return [
                    'module'       => 'Examinations',
                    'target_table' => 'exam_results / admit_cards',
                    'strategy'     => 'Map subject term and final marks under institution exam policies'
                ];
            case 'attend':
            case 'attendance':
                return [
                    'module'       => 'Attendance Operations',
                    'target_table' => 'student_attendance / staff_attendance',
                    'strategy'     => 'Map date-wise attendance status records'
                ];
            default:
                return [
                    'module'       => 'Legacy Reference',
                    'target_table' => 'raw_legacy_' . $key,
                    'strategy'     => 'Staged reference table (historical archiving)'
                ];
        }
    }

    /**
     * Parse CLI arguments into structured options map
     */
    public static function parseArgs(array $argv): array {
        $options = [
            'mode'              => 'dry-run',
            'source'            => null,
            'institution_id'    => null,
            'format'            => 'text',
            'encoding'          => 'CP1252',
            'sample_size'       => 5,
            'manifest'          => null,
            'generate_manifest' => null,
            'approve_manifest'  => null,
            'approved_by'       => null,
            'help'              => false
        ];

        for ($i = 1; $i < count($argv); $i++) {
            $arg = $argv[$i];

            if ($arg === '--help' || $arg === '-h') {
                $options['help'] = true;
            } elseif ($arg === '--dry-run') {
                $options['mode'] = 'dry-run';
            } elseif ($arg === '--execute') {
                $options['mode'] = 'execute';
            } elseif (str_starts_with($arg, '--source=')) {
                $options['source'] = trim(substr($arg, 9));
            } elseif ($arg === '--source' && isset($argv[$i + 1])) {
                $options['source'] = trim($argv[++$i]);
            } elseif (str_starts_with($arg, '--institution-id=') || str_starts_with($arg, '--institution_id=')) {
                $val = trim(explode('=', $arg, 2)[1]);
                $options['institution_id'] = is_numeric($val) ? (int)$val : $val;
            } elseif (($arg === '--institution-id' || $arg === '--institution_id') && isset($argv[$i + 1])) {
                $val = trim($argv[++$i]);
                $options['institution_id'] = is_numeric($val) ? (int)$val : $val;
            } elseif (str_starts_with($arg, '--format=')) {
                $options['format'] = strtolower(trim(substr($arg, 9)));
            } elseif ($arg === '--format' && isset($argv[$i + 1])) {
                $options['format'] = strtolower(trim($argv[++$i]));
            } elseif (str_starts_with($arg, '--encoding=')) {
                $options['encoding'] = trim(substr($arg, 11));
            } elseif ($arg === '--encoding' && isset($argv[$i + 1])) {
                $options['encoding'] = trim($argv[++$i]);
            } elseif (str_starts_with($arg, '--sample-size=') || str_starts_with($arg, '--sample_size=')) {
                $val = trim(explode('=', $arg, 2)[1]);
                $options['sample_size'] = is_numeric($val) ? max(0, (int)$val) : 5;
            } elseif (($arg === '--sample-size' || $arg === '--sample_size') && isset($argv[$i + 1])) {
                $val = trim($argv[++$i]);
                $options['sample_size'] = is_numeric($val) ? max(0, (int)$val) : 5;
            } elseif (str_starts_with($arg, '--manifest=')) {
                $options['manifest'] = trim(substr($arg, 11));
            } elseif ($arg === '--manifest' && isset($argv[$i + 1])) {
                $options['manifest'] = trim($argv[++$i]);
            } elseif (str_starts_with($arg, '--generate-manifest=')) {
                $options['generate_manifest'] = trim(substr($arg, 20));
            } elseif ($arg === '--generate-manifest' && isset($argv[$i + 1])) {
                $options['generate_manifest'] = trim($argv[++$i]);
            } elseif (str_starts_with($arg, '--approve-manifest=')) {
                $options['approve_manifest'] = trim(substr($arg, 19));
            } elseif ($arg === '--approve-manifest' && isset($argv[$i + 1])) {
                $options['approve_manifest'] = trim($argv[++$i]);
            } elseif (str_starts_with($arg, '--approved-by=')) {
                $options['approved_by'] = trim(substr($arg, 14));
            } elseif ($arg === '--approved-by' && isset($argv[$i + 1])) {
                $options['approved_by'] = trim($argv[++$i]);
            }
        }

        return $options;
    }

    /**
     * Generate an auditable migration manifest file binding source hashes, file list, and target institution
     */
    public function generateManifestFile(string $sourceDir, array $options, string $manifestPath): int {
        $manifest = $this->buildMigrationManifest($sourceDir, $options);
        if (isset($manifest['_scan_error'])) {
            $this->printError("Failed to open source directory: {$sourceDir}");
            return 1;
        }

        $manifest['manifest_version'] = '1.0';
        $manifest['migration_tool_sha256'] = hash_file('sha256', __FILE__);
        $manifest['created_at'] = gmdate('c');
        $manifest['approved'] = false;
        $manifest['approved_by'] = null;
        $manifest['approved_at'] = null;
        $manifest['approval_hash'] = null;

        $dir = dirname($manifestPath);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            $this->printError("Failed to create directory for manifest: {$dir}");
            return 1;
        }

        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($manifestPath, $json) === false) {
            $this->printError("Failed to write manifest file: {$manifestPath}");
            return 1;
        }

        $counts = $manifest['warning_counts'] ?? ['blocking' => 0, 'review_required' => 0, 'informational' => 0];
        echo "Manifest generated successfully:\n";
        echo "  Path: " . (realpath($manifestPath) ?: $manifestPath) . "\n";
        echo "  Target Institution: #" . ($manifest['target_institution_id'] ?? '[none]') . "\n";
        echo "  Files Tracked: " . count($manifest['source_files'] ?? []) . "\n";
        echo "  Warnings: Blocking: {$counts['blocking']}, Review Required: {$counts['review_required']}, Informational: {$counts['informational']}\n";
        echo "  Status: Unapproved (run with --approve-manifest=" . escapeshellarg($manifestPath) . " to approve)\n";

        return 0;
    }

    /**
     * Approve a migration manifest, binding source directory, file hashes, institution, and warning totals
     */
    public function approveManifestFile(string $manifestPath, string $approvedBy): int {
        if (!file_exists($manifestPath) || !is_readable($manifestPath)) {
            $this->printError("Manifest file not found or unreadable: {$manifestPath}");
            return 1;
        }

        $content = file_get_contents($manifestPath);
        $manifest = json_decode($content, true);
        if (!is_array($manifest)) {
            $this->printError("Invalid JSON in manifest file: {$manifestPath}");
            return 1;
        }

        $approvedBy = trim($approvedBy);
        if ($approvedBy === '' || strlen($approvedBy) > 120 || preg_match('/[\x00-\x1F\x7F]/', $approvedBy)) {
            $this->printError('Cannot approve manifest: --approved-by must be an explicit printable identity of 1 to 120 characters.');
            return 1;
        }

        $sourceDir = $manifest['source'] ?? '';
        $targetInstId = (int)($manifest['target_institution_id'] ?? 0);
        $sourceFiles = $manifest['source_files'] ?? [];
        $counts = $manifest['warning_counts'] ?? ['blocking' => 0, 'review_required' => 0, 'informational' => 0];

        if ($targetInstId <= 0) {
            $this->printError("Cannot approve manifest: Target institution ID is missing or invalid.");
            return 1;
        }

        // Check for unapproved tables
        $unapproved = [];
        foreach ($sourceFiles as $fname => $finfo) {
            if (!FoxProMigrationSecurity::isAllowedForExecute($fname)) {
                $unapproved[] = $fname;
            }
        }
        if (!empty($unapproved)) {
            $this->printError("Cannot approve manifest: Contains unapproved table(s): " . implode(', ', $unapproved) . ". Execute mode allowlist only permits: " . implode(', ', FoxProMigrationSecurity::ALLOWED_EXECUTE_DBFS));
            return 1;
        }

        // Check blocking warnings
        if (($counts['blocking'] ?? 0) > 0) {
            $this->printError("Cannot approve manifest: Contains {$counts['blocking']} blocking warning(s). Execute mode requires 0 blocking warnings.");
            return 1;
        }

        $manifest['approved'] = true;
        $manifest['approved_by'] = $approvedBy;
        $manifest['approved_at'] = gmdate('c');
        try {
            $manifest['plan_sha256'] = FoxProMigrationSecurity::computePlanHash($manifest);
            $manifest['approval_hash'] = FoxProMigrationSecurity::computeApprovalHash($manifest);
        } catch (RuntimeException $e) {
            $this->printError('Cannot approve manifest: ' . $e->getMessage());
            return 1;
        }

        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($manifestPath, $json) === false) {
            $this->printError("Failed to save approved manifest: {$manifestPath}");
            return 1;
        }

        echo "Manifest approved successfully:\n";
        echo "  Path: " . (realpath($manifestPath) ?: $manifestPath) . "\n";
        echo "  Approved By: {$approvedBy}\n";
        echo "  Approval HMAC: {$manifest['approval_hash']}\n";
        echo "  Target Institution: #{$targetInstId}\n";

        return 0;
    }

    /**
     * Main execution entry point
     */
    public function run(array $argv): int {
        $options = self::parseArgs($argv);

        if ($options['help']) {
            $this->printHelp();
            return 0;
        }

        // 1. Handle Approve Manifest Mode (does not require --source)
        if (!empty($options['approve_manifest'])) {
            return $this->approveManifestFile($options['approve_manifest'], (string)($options['approved_by'] ?? ''));
        }

        // Validate source directory
        $source = $options['source'];
        if (empty($source) || !is_dir($source)) {
            $this->printError("Missing or invalid source directory: " . ($source ?? '[none specified]'));
            return 1;
        }

        // 2. Handle Generate Manifest Mode
        if (!empty($options['generate_manifest'])) {
            return $this->generateManifestFile($source, $options, $options['generate_manifest']);
        }

        // 3. Handle Execute Mode
        if ($options['mode'] === 'execute') {
            $instId = $options['institution_id'];
            if (empty($instId) || !is_int($instId) || $instId <= 0) {
                $this->printError("--execute mode requires a valid --institution-id=<ID> (positive integer).");
                return 1;
            }

            $db = $this->getDbConnection();
            if (!$db) {
                $this->printError("Database connection failed. Unable to verify institution ID {$instId}.");
                return 1;
            }

            if (!$this->institutionExists($instId)) {
                $this->printError("Target institution ID {$instId} does not exist in database.");
                return 1;
            }

            return $this->runExecute($source, $options, $instId, $db);
        }

        // 4. Handle Dry-Run Mode (Default)
        return $this->runDryRun($source, $options);
    }

    /**
     * Build the three-pass migration manifest (shared by both dry-run and execute modes).
     * Returns the full manifest array; never writes to the database.
     */
    private function buildMigrationManifest(string $sourceDir, array $options): array {
        $files = @scandir($sourceDir);
        if ($files === false) {
            return ['_scan_error' => true, 'source' => $sourceDir];
        }

        $dbfFiles = [];
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            if (preg_match('/\.dbf$/i', $f)) {
                $dbfFiles[] = rtrim($sourceDir, '/\\') . DIRECTORY_SEPARATOR . $f;
            }
        }

        $instId         = $options['institution_id'] ?? null;
        $hasValidTenant = is_int($instId) && $instId > 0;
        $dbConn         = $hasValidTenant ? $this->getDbConnection() : null;

        if (empty($dbfFiles)) {
            return [
                'status'                => 'notice',
                'mode'                  => $options['mode'] ?? 'dry-run',
                'source'                => realpath($sourceDir) ?: $sourceDir,
                'target_institution_id' => $instId,
                'encoding'              => $options['encoding'],
                'sample_size'           => $options['sample_size'],
                'message'               => 'No .dbf files found in source directory.',
                'summary'               => [
                    'table_count'                        => 0,
                    'raw_records'                        => 0,
                    'active_records'                     => 0,
                    'deleted_records'                    => 0,
                    'total_warnings'                     => 0,
                    'database_writes'                    => 0,
                    'planned_students_count'             => 0,
                    'direct_second_year_count'           => 0,
                    'student_duplicates_count'           => 0,
                    'student_conflicts_count'            => 0,
                    'planned_fee_payments_count'         => 0,
                    'fee_total_collected_amount'         => 0.0,
                    'fee_orphan_receipts_count'          => 0,
                    'fee_duplicate_challans_count'       => 0,
                    'fee_conflicts_count'                => 0,
                    'planned_vouchers_count'             => 0,
                    'voucher_total_debit_amount'         => 0.0,
                    'voucher_total_credit_amount'        => 0.0,
                    'voucher_unbalanced_count'           => 0,
                    'voucher_duplicate_count'            => 0,
                    'voucher_fee_cross_references_count' => 0
                ],
                'student_admissions_plan'  => [],
                'fee_payments_plan'        => [],
                'accounting_vouchers_plan' => [],
                'warnings'                 => [],
                'tables'                   => []
            ];
        }

        $tablesReport           = [];
        $sourceFiles            = [];
        $allWarnings            = [];
        $studentPlans           = [];
        $feePlans               = [];
        $voucherPlans           = [];
        $totalRawRecords        = 0;
        $totalActiveRecords     = 0;
        $totalDeletedRecords    = 0;
        $totalPlannedStudents   = 0;
        $totalPlannedLegacyYearBalances = 0;
        $totalPlannedLegacyInstallments = 0;
        $totalDirect2ndYear     = 0;
        $totalDuplicates        = 0;
        $totalConflicts         = 0;
        $totalPlannedFeePayments = 0;
        $totalFeeCollectedAmount = 0.0;
        $totalFeeOrphans        = 0;
        $totalFeeDuplicates     = 0;
        $totalFeeConflicts      = 0;
        $totalPlannedVouchers   = 0;
        $totalVoucherDebitAmount  = 0.0;
        $totalVoucherCreditAmount = 0.0;
        $totalVoucherUnbalanced   = 0;
        $totalVoucherDuplicates   = 0;
        $totalVoucherFeeCrossRefs = 0;

        $parsedTables      = [];
        $knownStudentRolls = [];
        $knownFeeChallans  = [];

        // Pass 1: Parse all DBFs and build student admission plans to index all planned student roll numbers
        foreach ($dbfFiles as $filePath) {
            $meta = FoxProDbfReader::parseFile($filePath, [
                'encoding'    => $options['encoding'],
                'sample_size' => $options['sample_size']
            ]);
            $fName = basename($filePath);
            $isAllowed = FoxProMigrationSecurity::isAllowedForExecute($fName);
            $sourceFiles[$fName] = [
                'filename'               => $fName,
                'sha256'                 => file_exists($filePath) ? hash_file('sha256', $filePath) : '',
                'size'                   => file_exists($filePath) ? filesize($filePath) : 0,
                'record_count'           => (int)($meta['record_count'] ?? 0),
                'is_allowed_for_execute' => $isAllowed
            ];

            if (!$meta) {
                $errTable = [
                    'file_name' => $fName,
                    'status'    => 'error',
                    'message'   => 'Failed to parse DBF binary header.',
                    'warnings'  => ["Failed to parse DBF binary header for " . $fName]
                ];
                $tablesReport[] = $errTable;
                $allWarnings[]  = "Failed to parse DBF binary header for " . $fName;
                continue;
            }

            if (($options['mode'] ?? '') === 'execute' && !$isAllowed) {
                $meta['warnings'][] = "Table '{$fName}' is not in the execute mode allowlist. Execution blocked.";
            }

            $target = self::mapTargetTable($meta['table_name']);
            $meta['target_module']   = $target['module'];
            $meta['target_table']    = $target['target_table'];
            $meta['import_strategy'] = $target['strategy'];

            // Process student tables in Pass 1 to index all planned student roll numbers
            if (FoxProStudentMapper::isStudentTable($meta['file_name'])) {
                $studentPlan = FoxProStudentMapper::buildStudentImportPlan(
                    $filePath,
                    $meta,
                    $options,
                    $dbConn,
                    $hasValidTenant ? $instId : null
                );
                $meta['student_import_plan'] = $studentPlan;
                $studentPlans[$meta['file_name']] = $studentPlan;

                $totalPlannedStudents += $studentPlan['active_records_count'];
                $totalDirect2ndYear   += $studentPlan['direct_2nd_year_count'];
                $totalDuplicates      += count($studentPlan['duplicates']);
                $totalConflicts       += count($studentPlan['conflicts']);

                // Index planned rolls for student cross-referencing
                foreach ($studentPlan['planned_records'] as $pRec) {
                    $snapshot = $pRec['planned_installment_snapshot'] ?? null;
                    if ($snapshot) {
                        $totalPlannedLegacyYearBalances += count($snapshot['years'] ?? []);
                        $totalPlannedLegacyInstallments += count($snapshot['installments'] ?? []);
                    }
                    $pRoll = $pRec['planned_student_identity']['roll_no'] ?? null;
                    if ($pRoll !== null && $pRoll !== '') {
                        $normPRoll = strtoupper(trim($pRoll));
                        $knownStudentRolls[$normPRoll] = [
                            'full_name'          => $pRec['planned_student_identity']['full_name'] ?? null,
                            'technology_program' => $pRec['planned_student_identity']['technology_program'] ?? null,
                            'source'             => 'planned_admissions'
                        ];
                    }
                }

                foreach ($studentPlan['warnings'] as $sw) {
                    $meta['warnings'][] = $sw;
                }
            }

            $parsedTables[] = [
                'file_path' => $filePath,
                'meta'      => $meta
            ];
        }

        // Pass 2: Process fee tables using the compiled $knownStudentRolls and index fee challans
        foreach ($parsedTables as $entry) {
            $filePath = $entry['file_path'];
            $meta     = $entry['meta'];

            if (FoxProFeeMapper::isFeeTable($meta['file_name'])) {
                $feePlan = FoxProFeeMapper::buildFeeImportPlan(
                    $filePath,
                    $meta,
                    $options,
                    $dbConn,
                    $hasValidTenant ? $instId : null,
                    $knownStudentRolls
                );
                $meta['fee_import_plan'] = $feePlan;
                $feePlans[$meta['file_name']] = $feePlan;

                $totalPlannedFeePayments += $feePlan['active_records_count'];
                $totalFeeCollectedAmount += $feePlan['total_amount_collected'];
                $totalFeeOrphans         += $feePlan['orphan_count'];
                $totalFeeDuplicates      += $feePlan['duplicate_count'];
                $totalFeeConflicts       += $feePlan['conflict_count'];

                // Index planned fee challans for voucher cross-referencing
                foreach ($feePlan['planned_records'] as $pFeeRec) {
                    $pFee = $pFeeRec['planned_fee_payment'] ?? [];
                    $chNo = $pFee['challan_no'] ?? null;
                    if (!empty($chNo)) {
                        $normCh = strtoupper(trim((string)$chNo));
                        $knownFeeChallans[$normCh] = [
                            'challan_no'   => $chNo,
                            'roll_no'      => $pFee['roll_no'] ?? null,
                            'amount'       => (float)($pFee['amount'] ?? 0),
                            'payment_date' => $pFee['payment_date'] ?? null,
                            'fee_head'     => $pFee['fee_head'] ?? null,
                            'source_table' => $meta['table_name']
                        ];
                    }
                }

                foreach ($feePlan['warnings'] as $fw) {
                    $meta['warnings'][] = $fw;
                }
            }
        }

        // Pass 3: Process voucher tables using compiled $knownFeeChallans & $knownStudentRolls, and finalize tables report
        $globalSeenVouchers = [];
        foreach ($parsedTables as $entry) {
            $filePath = $entry['file_path'];
            $meta     = $entry['meta'];

            // Attach fee import plan if processed in Pass 2
            if (isset($feePlans[$meta['file_name']])) {
                $meta['fee_import_plan'] = $feePlans[$meta['file_name']];
                foreach ($feePlans[$meta['file_name']]['warnings'] as $fw) {
                    if (!in_array($fw, $meta['warnings'], true)) {
                        $meta['warnings'][] = $fw;
                    }
                }
            }

            // Process voucher tables in Pass 3
            if (FoxProVoucherMapper::isVoucherTable($meta['file_name'])) {
                $voucherPlan = FoxProVoucherMapper::buildVoucherImportPlan(
                    $filePath,
                    $meta,
                    $options,
                    $dbConn,
                    $hasValidTenant ? $instId : null,
                    $knownFeeChallans,
                    $knownStudentRolls,
                    $globalSeenVouchers
                );
                $meta['voucher_import_plan'] = $voucherPlan;
                $voucherPlans[$meta['file_name']] = $voucherPlan;

                $totalPlannedVouchers       += $voucherPlan['planned_vouchers_count'];
                $totalVoucherDebitAmount    += $voucherPlan['total_debit_amount'];
                $totalVoucherCreditAmount   += $voucherPlan['total_credit_amount'];
                $totalVoucherUnbalanced     += $voucherPlan['unbalanced_vouchers_count'];
                $totalVoucherDuplicates     += $voucherPlan['duplicate_vouchers_count'];
                $totalVoucherFeeCrossRefs   += $voucherPlan['fee_cross_references_count'];

                foreach ($voucherPlan['warnings'] as $vw) {
                    if (!in_array($vw, $meta['warnings'], true)) {
                        $meta['warnings'][] = $vw;
                    }
                }
            }

            $meta['status'] = empty($meta['warnings']) ? 'valid' : 'warning';

            $totalRawRecords     += $meta['record_count'];
            $totalActiveRecords  += $meta['active_count'];
            $totalDeletedRecords += $meta['deleted_count'];
            foreach ($meta['warnings'] as $w) {
                $allWarnings[] = $w;
            }

            $tablesReport[] = $meta;
        }

        $classifiedWarnings = FoxProWarningClassifier::classifyAll($allWarnings);
        $warningCounts = [
            'blocking'        => count($classifiedWarnings[FoxProWarningClassifier::SEVERITY_BLOCKING]),
            'review_required' => count($classifiedWarnings[FoxProWarningClassifier::SEVERITY_REVIEW_REQUIRED]),
            'informational'   => count($classifiedWarnings[FoxProWarningClassifier::SEVERITY_INFORMATIONAL]),
        ];

        return [
            'status'                => 'success',
            'mode'                  => $options['mode'] ?? 'dry-run',
            'source'                => realpath($sourceDir) ?: $sourceDir,
            'target_institution_id' => $instId,
            'encoding'              => $options['encoding'],
            'sample_size'           => $options['sample_size'],
            'summary'               => [
                'table_count'                        => count($tablesReport),
                'raw_records'                        => $totalRawRecords,
                'active_records'                     => $totalActiveRecords,
                'deleted_records'                    => $totalDeletedRecords,
                'total_warnings'                     => count($allWarnings),
                'warning_counts'                     => $warningCounts,
                'database_writes'                    => 0,
                'planned_students_count'             => $totalPlannedStudents,
                'planned_legacy_year_balances_count' => $totalPlannedLegacyYearBalances,
                'planned_legacy_installments_count'  => $totalPlannedLegacyInstallments,
                'direct_second_year_count'           => $totalDirect2ndYear,
                'student_duplicates_count'           => $totalDuplicates,
                'student_conflicts_count'            => $totalConflicts,
                'planned_fee_payments_count'         => $totalPlannedFeePayments,
                'fee_total_collected_amount'         => $totalFeeCollectedAmount,
                'fee_orphan_receipts_count'          => $totalFeeOrphans,
                'fee_duplicate_challans_count'       => $totalFeeDuplicates,
                'fee_conflicts_count'                => $totalFeeConflicts,
                'planned_vouchers_count'             => $totalPlannedVouchers,
                'voucher_total_debit_amount'         => round($totalVoucherDebitAmount, 2),
                'voucher_total_credit_amount'        => round($totalVoucherCreditAmount, 2),
                'voucher_unbalanced_count'           => $totalVoucherUnbalanced,
                'voucher_duplicate_count'            => $totalVoucherDuplicates,
                'voucher_fee_cross_references_count' => $totalVoucherFeeCrossRefs
            ],
            'source_files'             => $sourceFiles,
            'warning_counts'           => $warningCounts,
            'classified_warnings'      => $classifiedWarnings,
            'approved'                 => false,
            'approved_by'              => null,
            'approved_at'              => null,
            'approval_hash'            => null,
            'student_admissions_plan'  => $studentPlans,
            'fee_payments_plan'        => $feePlans,
            'accounting_vouchers_plan' => $voucherPlans,
            'warnings'                 => $allWarnings,
            'tables'                   => $tablesReport
        ];
    }

    /**
     * Execute dry-run inspection without database modifications
     */
    private function runDryRun(string $sourceDir, array $options): int {
        $manifest = $this->buildMigrationManifest($sourceDir, $options);

        if (isset($manifest['_scan_error'])) {
            $this->printError("Failed to open source directory: {$sourceDir}");
            return 1;
        }

        $tablesReport     = $manifest['tables'];
        $allWarnings      = $manifest['warnings'];
        $studentPlans     = $manifest['student_admissions_plan'];
        $feePlans         = $manifest['fee_payments_plan'];
        $voucherPlans     = $manifest['accounting_vouchers_plan'];
        $s                = $manifest['summary'];

        $totalRawRecords        = $s['raw_records'];
        $totalActiveRecords     = $s['active_records'];
        $totalDeletedRecords    = $s['deleted_records'];
        $totalPlannedStudents   = $s['planned_students_count'];
        $totalPlannedLegacyYearBalances = $s['planned_legacy_year_balances_count'] ?? 0;
        $totalPlannedLegacyInstallments = $s['planned_legacy_installments_count'] ?? 0;
        $totalDirect2ndYear     = $s['direct_second_year_count'];
        $totalDuplicates        = $s['student_duplicates_count'];
        $totalConflicts         = $s['student_conflicts_count'];
        $totalPlannedFeePayments     = $s['planned_fee_payments_count'];
        $totalFeeCollectedAmount     = $s['fee_total_collected_amount'];
        $totalFeeOrphans             = $s['fee_orphan_receipts_count'];
        $totalFeeDuplicates          = $s['fee_duplicate_challans_count'];
        $totalFeeConflicts           = $s['fee_conflicts_count'];
        $totalPlannedVouchers        = $s['planned_vouchers_count'];
        $totalVoucherDebitAmount     = $s['voucher_total_debit_amount'];
        $totalVoucherCreditAmount    = $s['voucher_total_credit_amount'];
        $totalVoucherUnbalanced      = $s['voucher_unbalanced_count'];
        $totalVoucherDuplicates      = $s['voucher_duplicate_count'];
        $totalVoucherFeeCrossRefs    = $s['voucher_fee_cross_references_count'];

        if ($manifest['status'] === 'notice') {

            // Empty directory notice
            if (!empty($options['manifest'])) {
                $this->writeManifestFile($options['manifest'], $manifest);
            }
            if ($options['format'] === 'json') {
                echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
            } else {
                echo "Notice: No .dbf files found in source directory: {$sourceDir}\n";
            }
            return 0;
        }

        // Write manifest file if requested
        if (!empty($options['manifest'])) {
            if (!$this->writeManifestFile($options['manifest'], $manifest)) {
                return 1;
            }
        }

        if ($options['format'] === 'json') {
            echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
            return 0;
        }

        // Render formatted text report
        echo "=================================================================\n";
        echo " ScholarAIMS — FoxPro DBF Migration Dry-Run Inspection Tool\n";
        echo " Mode: DRY-RUN (Zero database writes performed)\n";
        echo "=================================================================\n\n";

        echo "Source Directory : " . (realpath($sourceDir) ?: $sourceDir) . "\n";
        echo "Text Encoding    : {$options['encoding']}\n";
        echo "Sample Size      : {$options['sample_size']} active records / table\n";
        if (!empty($options['institution_id'])) {
            echo "Target Tenant    : Institution #{$options['institution_id']}\n";
        }
        echo "DBF Tables Found : " . count($tablesReport) . "\n";
        echo "Total Raw Records: " . number_format($totalRawRecords) . "\n";
        echo "Active Records   : " . number_format($totalActiveRecords) . "\n";
        echo "Deleted Records  : " . number_format($totalDeletedRecords) . "\n";
        echo "Total Warnings   : " . count($allWarnings) . "\n\n";

        echo "-----------------------------------------------------------------\n";
        echo "INSPECTED DBF TABLES & PLANNED TARGET MAPPINGS:\n";
        echo "-----------------------------------------------------------------\n";

        foreach ($tablesReport as $idx => $t) {
            $num = $idx + 1;
            if (($t['status'] ?? '') === 'error') {
                echo "{$num}. [INVALID] {$t['file_name']}: {$t['message']}\n";
                continue;
            }

            echo sprintf(
                "%d. %s (Table: %s)%s\n",
                $num,
                $t['file_name'],
                strtoupper($t['table_name']),
                (!empty($t['warnings']) ? ' [FLAGS DETECTED]' : '')
            );
            echo sprintf(
                "   Records : %s total | %s active | %s deleted\n",
                number_format($t['record_count']),
                number_format($t['active_count']),
                number_format($t['deleted_count'])
            );
            echo sprintf(
                "   Geometry: Header %d bytes | Record %d bytes | Fields: %d\n",
                $t['header_length'],
                $t['record_length'],
                $t['field_count']
            );
            echo sprintf(
                "   Target  : [%s] -> %s\n",
                $t['target_module'],
                $t['target_table']
            );
            echo sprintf(
                "   Strategy: %s\n",
                $t['import_strategy']
            );

            if (!empty($t['student_import_plan'])) {
                $sp = $t['student_import_plan'];
                echo sprintf(
                    "   Student Plan: %s planned active | %s deleted excluded | %s direct 2nd-year | %s duplicates | %s conflicts\n",
                    number_format($sp['active_records_count']),
                    number_format($sp['deleted_records_count']),
                    number_format($sp['direct_2nd_year_count']),
                    number_format($sp['duplicate_count']),
                    number_format($sp['conflict_count'])
                );
                if (!empty($sp['field_mappings'])) {
                    $mapPairs = [];
                    foreach ($sp['field_mappings'] as $canon => $orig) {
                        $mapPairs[] = "{$canon}<-{$orig}";
                    }
                    echo "   Aliases Map : " . implode(', ', array_slice($mapPairs, 0, 5)) . (count($mapPairs) > 5 ? ' ...' : '') . "\n";
                }
                if (!empty($sp['notes'])) {
                    foreach ($sp['notes'] as $note) {
                        echo "   Validation  : {$note}\n";
                    }
                }
            }

            if (!empty($t['fee_import_plan'])) {
                $fp = $t['fee_import_plan'];
                echo sprintf(
                    "   Fee Plan    : %s planned payments | %s deleted excluded | %s orphans | %s duplicates | %s conflicts | Total: PKR %s\n",
                    number_format($fp['active_records_count']),
                    number_format($fp['deleted_records_count']),
                    number_format($fp['orphan_count']),
                    number_format($fp['duplicate_count']),
                    number_format($fp['conflict_count']),
                    number_format($fp['total_amount_collected'] ?? 0, 2)
                );
                if (!empty($fp['field_mappings'])) {
                    $mapPairs = [];
                    foreach ($fp['field_mappings'] as $canon => $orig) {
                        $mapPairs[] = "{$canon}<-{$orig}";
                    }
                    echo "   Aliases Map : " . implode(', ', array_slice($mapPairs, 0, 6)) . (count($mapPairs) > 6 ? ' ...' : '') . "\n";
                }
                if (!empty($fp['notes'])) {
                    foreach ($fp['notes'] as $note) {
                        echo "   Validation  : {$note}\n";
                    }
                }
            }

            if (!empty($t['voucher_import_plan'])) {
                $vp = $t['voucher_import_plan'];
                echo sprintf(
                    "   Voucher Plan: %s planned vouchers | %s active records | %s deleted excluded | %s unbalanced | %s duplicates | %s fee cross-refs\n",
                    number_format($vp['planned_vouchers_count']),
                    number_format($vp['active_records_count']),
                    number_format($vp['deleted_records_count']),
                    number_format($vp['unbalanced_vouchers_count']),
                    number_format($vp['duplicate_vouchers_count']),
                    number_format($vp['fee_cross_references_count'])
                );
                echo sprintf(
                    "   Totals      : Dr PKR %s | Cr PKR %s\n",
                    number_format($vp['total_debit_amount'], 2),
                    number_format($vp['total_credit_amount'], 2)
                );
                if (!empty($vp['field_mappings'])) {
                    $mapPairs = [];
                    foreach ($vp['field_mappings'] as $canon => $orig) {
                        $mapPairs[] = "{$canon}<-{$orig}";
                    }
                    echo "   Aliases Map : " . implode(', ', array_slice($mapPairs, 0, 6)) . (count($mapPairs) > 6 ? ' ...' : '') . "\n";
                }
                if (!empty($vp['notes'])) {
                    foreach ($vp['notes'] as $note) {
                        echo "   Validation  : {$note}\n";
                    }
                }
            }

            if (!empty($t['fields'])) {
                $fieldSummary = array_map(function($f) {
                    return "{$f['name']} ({$f['type']}:{$f['length']})";
                }, array_slice($t['fields'], 0, 6));
                $more = count($t['fields']) > 6 ? ' ... (+' . (count($t['fields']) - 6) . ' more)' : '';
                echo "   Fields  : " . implode(', ', $fieldSummary) . "{$more}\n";
            }

            if (!empty($t['sample_records'])) {
                echo "   Sampled Records (" . count($t['sample_records']) . "):\n";
                foreach ($t['sample_records'] as $sIdx => $sRec) {
                    $pairs = [];
                    foreach ($sRec as $k => $v) {
                        $vStr = is_null($v) ? 'NULL' : (is_bool($v) ? ($v ? 'TRUE' : 'FALSE') : (string)$v);
                        $pairs[] = "{$k}={$vStr}";
                    }
                    echo "     [" . ($sIdx + 1) . "] " . implode(' | ', array_slice($pairs, 0, 5)) . (count($pairs) > 5 ? ' ...' : '') . "\n";
                }
            }

            if (!empty($t['warnings'])) {
                echo "   Warnings (" . count($t['warnings']) . "):\n";
                foreach ($t['warnings'] as $w) {
                    echo "     ! {$w}\n";
                }
            }

            echo "\n";
        }

        if (!empty($studentPlans)) {
            echo "-----------------------------------------------------------------\n";
            echo "STUDENT PROFILE & ADMISSIONS IMPORT SUMMARY (MODULE G):\n";
            echo "-----------------------------------------------------------------\n";
            echo " Total Planned Active Students : " . number_format($totalPlannedStudents) . "\n";
            echo " Planned Annual Balance Rows   : " . number_format($totalPlannedLegacyYearBalances) . "\n";
            echo " Planned Installment Audit Rows: " . number_format($totalPlannedLegacyInstallments) . "\n";
            echo " Direct Second Year Candidates : " . number_format($totalDirect2ndYear) . "\n";
            echo " Flagged Duplicate Roll Numbers: " . number_format($totalDuplicates) . "\n";
            echo " Flagged Name Conflicts        : " . number_format($totalConflicts) . "\n";
            echo " Target Domain Tables          : students, fee_legacy_year_balances, fee_legacy_installments\n";
            echo " State Mutation                : 0 database writes (Manifest plan only)\n\n";
        }

        if (!empty($feePlans)) {
            echo "-----------------------------------------------------------------\n";
            echo "FEE & CHALLAN PAYMENT IMPORT SUMMARY (MODULE G):\n";
            echo "-----------------------------------------------------------------\n";
            echo " Total Planned Fee Payments    : " . number_format($totalPlannedFeePayments) . "\n";
            echo " Total Fee Collected (PKR)     : " . number_format($totalFeeCollectedAmount, 2) . "\n";
            echo " Flagged Orphan Receipts       : " . number_format($totalFeeOrphans) . "\n";
            echo " Flagged Duplicate Challans    : " . number_format($totalFeeDuplicates) . "\n";
            echo " Flagged Challan Conflicts     : " . number_format($totalFeeConflicts) . "\n";
            echo " Target Domain Tables          : fee_invoices, fee_payments\n";
            echo " State Mutation                : 0 database writes (Manifest plan only)\n\n";
        }

        if (!empty($voucherPlans)) {
            echo "-----------------------------------------------------------------\n";
            echo "ACCOUNTING & DAYBOOK IMPORT SUMMARY (MODULE G):\n";
            echo "-----------------------------------------------------------------\n";
            echo " Total Planned Vouchers        : " . number_format($totalPlannedVouchers) . "\n";
            echo " Total Planned Debit (PKR)     : " . number_format($totalVoucherDebitAmount, 2) . "\n";
            echo " Total Planned Credit (PKR)    : " . number_format($totalVoucherCreditAmount, 2) . "\n";
            echo " Flagged Unbalanced Vouchers   : " . number_format($totalVoucherUnbalanced) . "\n";
            echo " Flagged Duplicate Vouchers    : " . number_format($totalVoucherDuplicates) . "\n";
            echo " Fee Receipt Cross-References  : " . number_format($totalVoucherFeeCrossRefs) . "\n";
            echo " Target Domain Tables          : accounting_vouchers, accounting_ledger_entries\n";
            echo " State Mutation                : 0 database writes (Manifest plan only)\n\n";
        }

        if (!empty($allWarnings)) {
            echo "-----------------------------------------------------------------\n";
            echo "SUMMARY OF WARNINGS & DATA QUALITY FLAGS (" . count($allWarnings) . "):\n";
            echo "-----------------------------------------------------------------\n";
            foreach (array_slice($allWarnings, 0, 10) as $w) {
                echo " ! {$w}\n";
            }
            if (count($allWarnings) > 10) {
                echo " ! ... (+" . (count($allWarnings) - 10) . " more warnings)\n";
            }
            echo "\n";
        }

        if (!empty($options['manifest'])) {
            echo "[MANIFEST] Dry-run manifest written to: {$options['manifest']}\n\n";
        }

        echo "=================================================================\n";
        echo "DRY-RUN COMPLETE: Staging data inspected. Zero database mutations made.\n";
        echo "=================================================================\n";

        return 0;
    }

    /**
     * Execute live import of all three plan phases inside a single atomic MySQL transaction.
     * Fail-closed: any error triggers ROLLBACK and returns a non-zero exit code.
     * Idempotent: students already existing by roll_no are skipped (logged), not overwritten.
     */
    private function runExecute(string $sourceDir, array $options, int $instId, mysqli $db): int {
        // Enforce Manifest Approval Gate for Execute Mode
        if (empty($options['manifest'])) {
            $this->printError("--execute mode requires an approved manifest via --manifest=<path>.");
            return 1;
        }

        $manifestPath = $options['manifest'];
        if (!file_exists($manifestPath) || !is_readable($manifestPath)) {
            $this->printError("Manifest file not found or unreadable: {$manifestPath}");
            return 1;
        }

        $approvedManifest = json_decode(file_get_contents($manifestPath), true);
        if (!is_array($approvedManifest)) {
            $this->printError("Invalid JSON in manifest file: {$manifestPath}");
            return 1;
        }

        if (empty($approvedManifest['approved'])) {
            $this->printError("Manifest is not approved: {$manifestPath}. Execute mode requires an approved manifest.");
            return 1;
        }

        if ((int)($approvedManifest['target_institution_id'] ?? 0) !== $instId) {
            $this->printError("Institution mismatch: Manifest approved for institution #{$approvedManifest['target_institution_id']}, but execute requested for #{$instId}.");
            return 1;
        }

        $normManifestDir = str_replace('\\', '/', realpath($approvedManifest['source']) ?: $approvedManifest['source']);
        $normSourceDir = str_replace('\\', '/', realpath($sourceDir) ?: $sourceDir);
        if (strcasecmp($normManifestDir, $normSourceDir) !== 0) {
            $this->printError("Source directory mismatch: Manifest source '{$normManifestDir}' does not match execute source '{$normSourceDir}'.");
            return 1;
        }

        try {
            $expectedHash = FoxProMigrationSecurity::computeApprovalHash($approvedManifest);
        } catch (RuntimeException $e) {
            $this->printError('Manifest approval verification failed: ' . $e->getMessage());
            return 1;
        }
        if (!hash_equals($expectedHash, (string)($approvedManifest['approval_hash'] ?? ''))) {
            $this->printError("Manifest approval HMAC verification failed: Manifest content or approval signature has been tampered with.");
            return 1;
        }

        $approvedToolHash = (string)($approvedManifest['migration_tool_sha256'] ?? '');
        $currentToolHash = (string)hash_file('sha256', __FILE__);
        if ($approvedToolHash === '' || !hash_equals($approvedToolHash, $currentToolHash)) {
            $this->printError('Migration tool changed after manifest generation. Generate and approve a new manifest before execution.');
            return 1;
        }

        // Verify that source files on disk match the approved manifest hashes exactly
        $sourceFiles = $approvedManifest['source_files'] ?? [];
        foreach ($sourceFiles as $fname => $info) {
            $fPath = rtrim($sourceDir, '/\\') . DIRECTORY_SEPARATOR . $fname;
            if (!file_exists($fPath)) {
                $this->printError("Source file missing after approval: {$fname}");
                return 1;
            }
            if (!FoxProMigrationSecurity::isAllowedForExecute($fname)) {
                $this->printError("Unapproved table in approved manifest: {$fname}. Execute mode allowlist only permits: " . implode(', ', FoxProMigrationSecurity::ALLOWED_EXECUTE_DBFS));
                return 1;
            }
            $currentHash = hash_file('sha256', $fPath);
            if (!hash_equals($info['sha256'] ?? '', $currentHash)) {
                $this->printError("Source file changed after approval: {$fname} (hash mismatch). Expected {$info['sha256']}, got {$currentHash}.");
                return 1;
            }
        }

        // Check for unapproved or extra tables in source directory
        $diskFiles = @scandir($sourceDir);
        if ($diskFiles !== false) {
            foreach ($diskFiles as $df) {
                if ($df === '.' || $df === '..') continue;
                if (preg_match('/\.dbf$/i', $df)) {
                    if (!FoxProMigrationSecurity::isAllowedForExecute($df)) {
                        $this->printError("Unapproved table found in source directory: {$df}. Execute mode allowlist only permits: " . implode(', ', FoxProMigrationSecurity::ALLOWED_EXECUTE_DBFS));
                        return 1;
                    }
                    if (!isset($sourceFiles[$df]) && !isset($sourceFiles[strtolower($df)])) {
                        $this->printError("Unapproved table added to source directory after approval: {$df}.");
                        return 1;
                    }
                }
            }
        }

        // Check blocking warnings in manifest
        $blockingCount = (int)($approvedManifest['warning_counts']['blocking'] ?? 0);
        if ($blockingCount > 0) {
            $this->printError("Manifest contains {$blockingCount} blocking warning(s). Execute mode requires 0 blocking warnings.");
            return 1;
        }

        // Build the manifest (all three passes; no DB writes during planning)
        $opts = array_merge($options, ['mode' => 'execute', 'institution_id' => $instId]);
        $manifest = $this->buildMigrationManifest($sourceDir, $opts);

        if (isset($manifest['_scan_error'])) {
            $this->printError("Failed to open source directory: {$sourceDir}");
            return 1;
        }

        try {
            $currentPlanHash = FoxProMigrationSecurity::computePlanHash($manifest);
        } catch (RuntimeException $e) {
            $this->printError('Migration plan verification failed: ' . $e->getMessage());
            return 1;
        }
        if (!hash_equals((string)($approvedManifest['plan_sha256'] ?? ''), $currentPlanHash)) {
            $this->printError('Migration plan changed after approval. Generate and approve a new manifest before execution.');
            return 1;
        }

        $studentPlans = $manifest['student_admissions_plan']  ?? [];
        $feePlans     = $manifest['fee_payments_plan']         ?? [];
        $voucherPlans = $manifest['accounting_vouchers_plan']  ?? [];
        $allWarnings  = $manifest['warnings']                  ?? [];

        $isJson = ($options['format'] === 'json');

        if (!$isJson) {
            echo "=================================================================\n";
            echo " ScholarAIMS — FoxPro DBF Migration Execute Mode\n";
            echo "=================================================================\n";
            echo " Target Institution : #{$instId}\n";
            echo " Source Directory   : " . (realpath($sourceDir) ?: $sourceDir) . "\n";
            echo " Planned Students   : " . number_format($manifest['summary']['planned_students_count']) . "\n";
            echo " Planned Fee Pmts   : " . number_format($manifest['summary']['planned_fee_payments_count']) . "\n";
            echo " Planned Vouchers   : " . number_format($manifest['summary']['planned_vouchers_count']) . "\n";
            echo " Pre-flight Warnings: " . count($allWarnings) . "\n";
            echo "-----------------------------------------------------------------\n";
        }

        // Counters
        $studentsInserted   = 0;
        $studentsSkipped    = 0;
        $legacyYearsWritten = 0;
        $legacyInstallmentsWritten = 0;
        $invoicesInserted   = 0;
        $paymentsInserted   = 0;
        $feeSkipped         = 0;
        $vouchersInserted   = 0;
        $ledgerInserted     = 0;
        $voucherSkipped     = 0;
        $errors             = [];

        // Begin atomic transaction
        $db->autocommit(false);
        $db->begin_transaction();

        try {
            // -------------------------------------------------------------------
            // PHASE 1: Students
            // Upsert strategy: skip if roll_no already exists for this institution.
            // -------------------------------------------------------------------
            $rollToStudentId = []; // roll_no (upper) => student.id

            // Pre-load existing rolls for this institution to enable O(1) skip check
            $existingRolls = [];
            $stExist = $db->prepare("SELECT id, roll_no FROM students WHERE institution_id = ?");
            if ($stExist) {
                $stExist->bind_param("i", $instId);
                $stExist->execute();
                $resExist = $stExist->get_result();
                while ($row = $resExist->fetch_assoc()) {
                    $existingRolls[strtoupper(trim($row['roll_no']))] = (int)$row['id'];
                }
                $stExist->close();
            }
            // Seed rollToStudentId from pre-existing students
            foreach ($existingRolls as $normRoll => $sid) {
                $rollToStudentId[$normRoll] = $sid;
            }

            $technologyMap = [];
            $technologyResult = $db->prepare("SELECT t.id, t.code, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ?");
            if ($technologyResult) {
                $technologyResult->bind_param('i', $instId);
                $technologyResult->execute();
                foreach ($technologyResult->get_result()->fetch_all(MYSQLI_ASSOC) as $technology) {
                    foreach ([$technology['code'], $technology['name']] as $key) {
                        $key = strtoupper(trim((string)$key));
                        if ($key !== '') $technologyMap[$key] = (int)$technology['id'];
                    }
                }
                $technologyResult->close();
            }

            $sessionMap = [];
            $sessionYears = [];
            $sessionResult = $db->prepare('SELECT id, name, session_name, start_date FROM academic_sessions WHERE institution_id = ?');
            if ($sessionResult) {
                $sessionResult->bind_param('i', $instId);
                $sessionResult->execute();
                foreach ($sessionResult->get_result()->fetch_all(MYSQLI_ASSOC) as $session) {
                    foreach ([$session['name'], $session['session_name']] as $key) {
                        $key = strtoupper(trim((string)$key));
                        if ($key !== '') $sessionMap[$key] = (int)$session['id'];
                    }
                    $year = substr((string)($session['start_date'] ?? ''), 0, 4);
                    if (preg_match('/^\d{4}$/', $year)) $sessionYears[$year][] = (int)$session['id'];
                }
                $sessionResult->close();
            }
            foreach ($sessionYears as $year => $ids) {
                if (count(array_unique($ids)) === 1) $sessionMap[$year] = $ids[0];
            }

            $stStu = $db->prepare(
                "INSERT INTO students
                    (institution_id, session_id, technology_id, roll_no, old_roll_no, admission_form_no, name, father_name,
                     father_cnic, father_profession, religion,
                     class_name, enrollment_date, admission_type, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW(), NOW())"
            );
            if (!$stStu) {
                throw new RuntimeException("Prepare failed for students INSERT: " . $db->error);
            }

            $unmatchedPrograms = [];
            $unmatchedSessions = [];
            foreach ($studentPlans as $fileName => $studentPlan) {
                foreach ($studentPlan['planned_records'] as $rec) {
                    $identity = $rec['planned_student_identity'];
                    $rollNo   = $identity['roll_no'] ?? null;
                    if ($rollNo === null || $rollNo === '') {
                        $studentsSkipped++;
                        continue;
                    }

                    $normRoll = strtoupper(trim($rollNo));
                    if (isset($existingRolls[$normRoll])) {
                        // Already in DB — skip, map ID for fee phase
                        $studentsSkipped++;
                        continue;
                    }

                    $oldRollNo     = $identity['old_roll_no']     ?? null;
                    $formNo        = $identity['admission_form_no'] ?? null;
                    $fullName      = $identity['full_name']        ?? null;
                    $fatherName    = $identity['father_name']      ?? null;
                    $fatherCnic    = $identity['father_cnic']      ?? null;
                    $fatherProf    = $identity['father_profession'] ?? null;
                    $religion      = $identity['religion']         ?? null;
                    $className     = $identity['class_year']       ?? null;
                    $admDate       = $identity['admission_date']   ?? null;
                    $rawAdmType    = $identity['admission_type']   ?? 'regular';
                    $technologyKey = strtoupper(trim((string)($identity['technology_program'] ?? '')));
                    $sessionKey    = strtoupper(trim((string)($identity['session_year'] ?? '')));
                    $technologyId  = $technologyKey !== '' ? ($technologyMap[$technologyKey] ?? null) : null;
                    $sessionId     = $sessionKey !== '' ? ($sessionMap[$sessionKey] ?? null) : null;

                    if ($technologyKey !== '' && $technologyId === null) {
                        $unmatchedPrograms[$technologyKey] = ($unmatchedPrograms[$technologyKey] ?? 0) + 1;
                    }
                    if ($sessionKey !== '' && $sessionId === null) {
                        $unmatchedSessions[$sessionKey] = ($unmatchedSessions[$sessionKey] ?? 0) + 1;
                    }

                    // Map admission_type to ENUM values accepted by students table
                    $admTypeMap = [
                        'regular'        => 'regular',
                        'direct_2nd_year'=> 'direct_2nd_year',
                        'transfer'       => 'transfer',
                        'readmission'    => 'readmission'
                    ];
                    $admissionType = $admTypeMap[strtolower($rawAdmType)] ?? 'regular';

                    $stStu->bind_param(
                        "iiisssssssssss",
                        $instId,
                        $sessionId,
                        $technologyId,
                        $rollNo,
                        $oldRollNo,
                        $formNo,
                        $fullName,
                        $fatherName,
                        $fatherCnic,
                        $fatherProf,
                        $religion,
                        $className,
                        $admDate,
                        $admissionType
                    );

                    if (!$stStu->execute()) {
                        throw new RuntimeException("Student INSERT failed for roll '{$rollNo}': " . $stStu->error);
                    }

                    $newStudentId = (int)$db->insert_id;
                    $rollToStudentId[$normRoll] = $newStudentId;
                    $existingRolls[$normRoll]   = $newStudentId; // prevent re-insert within same run
                    $studentsInserted++;
                }
            }
            $stStu->close();

            if (!$isJson) {
                echo "[EXECUTE] Students imported: {$studentsInserted} inserted, {$studentsSkipped} skipped (already exist).\n";
                if (!empty($unmatchedPrograms)) {
                    $upList = [];
                    foreach ($unmatchedPrograms as $uProg => $uCount) {
                        $upList[] = "{$uProg} ({$uCount}x)";
                    }
                    echo "  [NOTICE] Unmatched technology programs left null: " . implode(', ', $upList) . "\n";
                }
                if (!empty($unmatchedSessions)) {
                    $usList = [];
                    foreach ($unmatchedSessions as $uSess => $uCount) {
                        $usList[] = "{$uSess} ({$uCount}x)";
                    }
                    echo "  [NOTICE] Unmatched academic sessions left null: " . implode(', ', $usList) . "\n";
                }
            }

            // Preserve FoxPro annual ceilings, retained credits, and all 14 installment audit slots.
            $stLegacyYear = $db->prepare(
                "INSERT INTO fee_legacy_year_balances
                    (institution_id, student_id, source_hash, source_record_index, legacy_roll_no,
                     academic_year_no, annual_ceiling, recorded_paid, retained_credit, balance_amount)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE student_id = VALUES(student_id), legacy_roll_no = VALUES(legacy_roll_no),
                    annual_ceiling = VALUES(annual_ceiling), recorded_paid = VALUES(recorded_paid),
                    retained_credit = VALUES(retained_credit), balance_amount = VALUES(balance_amount)"
            );
            $stLegacyInstallment = $db->prepare(
                "INSERT INTO fee_legacy_installments
                    (institution_id, student_id, source_hash, source_record_index, legacy_roll_no,
                     installment_no, academic_year_no, legacy_date, challan_number, paid_flag,
                     paid_amount, payment_date, payment_time, cashier_code)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE student_id = VALUES(student_id), legacy_roll_no = VALUES(legacy_roll_no),
                    academic_year_no = VALUES(academic_year_no), legacy_date = VALUES(legacy_date),
                    challan_number = VALUES(challan_number), paid_flag = VALUES(paid_flag),
                    paid_amount = VALUES(paid_amount), payment_date = VALUES(payment_date),
                    payment_time = VALUES(payment_time), cashier_code = VALUES(cashier_code)"
            );
            if (!$stLegacyYear || !$stLegacyInstallment) {
                throw new RuntimeException('Prepare failed for FoxPro installment snapshots: ' . $db->error);
            }
            foreach ($studentPlans as $studentPlan) {
                foreach ($studentPlan['planned_records'] as $rec) {
                    $snapshot = $rec['planned_installment_snapshot'] ?? null;
                    $rollNo = trim((string)($rec['planned_student_identity']['roll_no'] ?? ''));
                    $studentId = $rollNo !== '' ? ($rollToStudentId[strtoupper($rollNo)] ?? null) : null;
                    if (!$snapshot || !$studentId) continue;
                    $sourceHash = (string)($rec['legacy_reference']['source_hash'] ?? '');
                    $sourceRecordIndex = (int)($rec['legacy_record_index'] ?? 0);
                    if (!preg_match('/^[a-f0-9]{64}$/i', $sourceHash)) {
                        throw new RuntimeException("Invalid source hash for legacy installment record {$sourceRecordIndex}.");
                    }
                    foreach ($snapshot['years'] as $year) {
                        $yearNo = (int)$year['academic_year_no'];
                        $annual = (float)$year['annual_ceiling'];
                        $recordedPaid = (float)$year['recorded_paid'];
                        $retained = (float)$year['retained_credit'];
                        $balance = (float)$year['balance_amount'];
                        $stLegacyYear->bind_param('iisisidddd', $instId, $studentId, $sourceHash, $sourceRecordIndex, $rollNo, $yearNo, $annual, $recordedPaid, $retained, $balance);
                        if (!$stLegacyYear->execute()) throw new RuntimeException('Legacy year snapshot write failed: ' . $stLegacyYear->error);
                        if ($stLegacyYear->affected_rows > 0) $legacyYearsWritten++;
                    }
                    foreach ($snapshot['installments'] as $installment) {
                        $number = (int)$installment['installment_no'];
                        $yearNo = (int)$installment['academic_year_no'];
                        $legacyDate = $installment['legacy_date'];
                        $challan = $installment['challan_number'];
                        $paidFlag = !empty($installment['paid_flag']) ? 1 : 0;
                        $paidAmount = (float)$installment['paid_amount'];
                        $paymentDate = $installment['payment_date'];
                        $paymentTime = $installment['payment_time'];
                        $cashier = $installment['cashier_code'];
                        $stLegacyInstallment->bind_param('iisisiissidsss', $instId, $studentId, $sourceHash, $sourceRecordIndex, $rollNo, $number, $yearNo, $legacyDate, $challan, $paidFlag, $paidAmount, $paymentDate, $paymentTime, $cashier);
                        if (!$stLegacyInstallment->execute()) throw new RuntimeException('Legacy installment snapshot write failed: ' . $stLegacyInstallment->error);
                        if ($stLegacyInstallment->affected_rows > 0) $legacyInstallmentsWritten++;
                    }
                }
            }
            $stLegacyYear->close();
            $stLegacyInstallment->close();
            if (!$isJson) echo "[EXECUTE] Legacy installment snapshots: {$legacyYearsWritten} annual rows, {$legacyInstallmentsWritten} installment rows written.\n";

            // -------------------------------------------------------------------
            // PHASE 2: Fee Invoices & Payments
            // One fee_invoices row per challan, one fee_payments row per invoice.
            // Orphans (roll not in rollToStudentId) are skipped.
            // -------------------------------------------------------------------
            $stInvoice = $db->prepare(
                "INSERT INTO fee_invoices
                    (institution_id, student_id, title, due_date, total_amount,
                     paid_amount, status, consumer_number, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'paid', ?, NOW(), NOW())"
            );
            if (!$stInvoice) {
                throw new RuntimeException("Prepare failed for fee_invoices INSERT: " . $db->error);
            }

            $stPayment = $db->prepare(
                "INSERT INTO fee_payments
                    (institution_id, invoice_id, student_id, amount,
                     payment_method, transaction_ref, payment_date, status, notes, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'captured', ?, NOW(), NOW())"
            );
            if (!$stPayment) {
                throw new RuntimeException("Prepare failed for fee_payments INSERT: " . $db->error);
            }

            // Track already-inserted challan numbers and receipts (pre-load from DB for idempotency)
            $insertedChallans = [];
            $stExistChall = $db->prepare("SELECT consumer_number FROM fee_invoices WHERE institution_id = ? AND consumer_number IS NOT NULL");
            if ($stExistChall) {
                $stExistChall->bind_param("i", $instId);
                $stExistChall->execute();
                $resChall = $stExistChall->get_result();
                while ($row = $resChall->fetch_assoc()) {
                    $cn = trim((string)$row['consumer_number']);
                    if ($cn !== '') {
                        $insertedChallans[strtoupper($cn)] = true;
                    }
                }
                $stExistChall->close();
            }

            $insertedReceipts = [];
            $stExistRec = $db->prepare("SELECT transaction_ref FROM fee_payments WHERE institution_id = ? AND transaction_ref IS NOT NULL");
            if ($stExistRec) {
                $stExistRec->bind_param("i", $instId);
                $stExistRec->execute();
                $resRec = $stExistRec->get_result();
                while ($row = $resRec->fetch_assoc()) {
                    $tr = trim((string)$row['transaction_ref']);
                    if ($tr !== '') {
                        $insertedReceipts[strtoupper($tr)] = true;
                    }
                }
                $stExistRec->close();
            }

            foreach ($feePlans as $fileName => $feePlan) {
                foreach ($feePlan['planned_records'] as $rec) {
                    $payment = $rec['planned_fee_payment'];

                    // Skip orphan receipts
                    if (!empty($payment['is_orphan'])) {
                        $feeSkipped++;
                        continue;
                    }

                    $rollNo = $payment['roll_no'] ?? null;
                    if ($rollNo === null || $rollNo === '') {
                        $feeSkipped++;
                        continue;
                    }

                    $normRoll  = strtoupper(trim($rollNo));
                    $studentId = $rollToStudentId[$normRoll] ?? null;
                    if ($studentId === null) {
                        $feeSkipped++;
                        continue;
                    }

                    $amount      = (float)($payment['amount'] ?? 0);
                    $challanNo   = $payment['challan_no']    ?? null;
                    $payDate     = $payment['payment_date']  ?? date('Y-m-d');
                    $feeHead     = $payment['fee_head']      ?? 'Legacy Fee';
                    $payMethod   = $payment['payment_method'] ?? 'cash';
                    $receiptNo   = $payment['receipt_no']    ?? null;

                    $identity = FoxProFeeMapper::buildInvoiceIdentity(
                        (string)$feeHead,
                        isset($payment['month']) ? (string)$payment['month'] : null,
                        $challanNo !== null ? (string)$challanNo : null,
                        $receiptNo !== null ? (string)$receiptNo : null,
                        isset($rec['legacy_reference']['source_hash']) ? (string)$rec['legacy_reference']['source_hash'] : null,
                        (int)($rec['legacy_record_index'] ?? 0)
                    );
                    $invoiceRef = $identity['consumer_number'];
                    $paymentRef = $identity['transaction_ref'];

                    // Skip already-written challans or receipts (duplicates flagged in dry-run or already in DB)
                    if (isset($insertedChallans[strtoupper($invoiceRef)])) {
                        $feeSkipped++;
                        continue;
                    }
                    if (isset($insertedReceipts[strtoupper($paymentRef)])) {
                        $feeSkipped++;
                        continue;
                    }

                    // Ensure valid non-zero amount
                    if ($amount <= 0) {
                        $feeSkipped++;
                        continue;
                    }

                    // Insert fee_invoices
                    $title = $identity['title'];
                    $stInvoice->bind_param(
                        "iissdds",
                        $instId,
                        $studentId,
                        $title,
                        $payDate,
                        $amount,
                        $amount,
                        $invoiceRef
                    );
                    if (!$stInvoice->execute()) {
                        throw new RuntimeException("fee_invoices INSERT failed (challan '{$challanNo}'): " . $stInvoice->error);
                    }
                    $invoiceId = (int)$db->insert_id;
                    $invoicesInserted++;

                    // Insert fee_payments
                    $notes = "Legacy FoxPro import" . ($challanNo ? ", challan {$challanNo}" : '');
                    $stPayment->bind_param(
                        "iiidssss",
                        $instId,
                        $invoiceId,
                        $studentId,
                        $amount,
                        $payMethod,
                        $paymentRef,
                        $payDate,
                        $notes
                    );
                    if (!$stPayment->execute()) {
                        throw new RuntimeException("fee_payments INSERT failed (invoice {$invoiceId}): " . $stPayment->error);
                    }
                    $paymentsInserted++;

                    $insertedChallans[strtoupper($invoiceRef)] = true;
                    $insertedReceipts[strtoupper($paymentRef)] = true;
                }
            }
            $stInvoice->close();
            $stPayment->close();

            if (!$isJson) {
                echo "[EXECUTE] Fee payments imported: {$invoicesInserted} invoices, {$paymentsInserted} payments, {$feeSkipped} skipped.\n";
            }

            // -------------------------------------------------------------------
            // PHASE 3: Accounting Vouchers & Ledger Entries
            // Resolve voucher types and accounts from DB; auto-seed defaults if absent.
            // -------------------------------------------------------------------

            // Helper: resolve or create accounting_voucher_types row, returns type_id
            $voucherTypeCache = [];
            $resolveVoucherType = function(string $typeCode) use ($db, $instId, &$voucherTypeCache): ?int {
                $cacheKey = $typeCode . ':' . $instId;
                if (isset($voucherTypeCache[$cacheKey])) {
                    return $voucherTypeCache[$cacheKey];
                }
                // Look up existing
                $st = $db->prepare("SELECT id FROM accounting_voucher_types WHERE institution_id = ? AND type_code = ? LIMIT 1");
                if ($st) {
                    $st->bind_param("is", $instId, $typeCode);
                    $st->execute();
                    $res = $st->get_result();
                    if ($row = $res->fetch_assoc()) {
                        $id = (int)$row['id'];
                        $st->close();
                        $voucherTypeCache[$cacheKey] = $id;
                        return $id;
                    }
                    $st->close();
                }
                // Auto-seed the voucher type
                $labelMap  = ['CRV' => 'Cash Receipt', 'BRV' => 'Bank Receipt', 'CPV' => 'Cash Payment', 'BPV' => 'Bank Payment', 'JV' => 'Journal Voucher'];
                $label     = $labelMap[$typeCode] ?? $typeCode;
                $cashbook  = in_array($typeCode, ['CRV', 'CPV'], true) ? 1 : 0;
                $bankbook  = in_array($typeCode, ['BRV', 'BPV'], true) ? 1 : 0;
                $st2 = $db->prepare(
                    "INSERT INTO accounting_voucher_types (institution_id, type_code, label, prefix, affects_cashbook, affects_bankbook)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                if (!$st2) {
                    return null;
                }
                $st2->bind_param("isssii", $instId, $typeCode, $label, $typeCode, $cashbook, $bankbook);
                $st2->execute();
                $id = (int)$db->insert_id;
                $st2->close();
                $voucherTypeCache[$cacheKey] = $id;
                return $id > 0 ? $id : null;
            };

            // Helper: resolve or create accounting_accounts row, returns account_id
            $accountCache = [];
            $resolveAccount = function(?string $accountCode, ?string $accountName) use ($db, $instId, &$accountCache): ?int {
                $lookupCode = trim((string)($accountCode ?? $accountName ?? ''));
                if ($lookupCode === '') {
                    $lookupCode = 'LEGACY_UNCLASSIFIED';
                }
                $cacheKey = strtoupper($lookupCode) . ':' . $instId;
                if (isset($accountCache[$cacheKey])) {
                    return $accountCache[$cacheKey];
                }
                // Look up by account_code first, then by name
                $st = $db->prepare("SELECT id FROM accounting_accounts WHERE institution_id = ? AND account_code = ? LIMIT 1");
                if ($st) {
                    $normCode = strtoupper($lookupCode);
                    $st->bind_param("is", $instId, $normCode);
                    $st->execute();
                    $res = $st->get_result();
                    if ($row = $res->fetch_assoc()) {
                        $id = (int)$row['id'];
                        $st->close();
                        $accountCache[$cacheKey] = $id;
                        return $id;
                    }
                    $st->close();
                }
                // Auto-create minimal account record
                $newCode  = strtoupper($lookupCode);
                $newName  = !empty($accountName) ? $accountName : $lookupCode;
                if (strlen($newCode) > 40) {
                    return null;
                }
                $st2 = $db->prepare(
                    "INSERT INTO accounting_accounts
                        (institution_id, account_code, account_name, account_type, normal_balance)
                     VALUES (?, ?, ?, 'asset', 'debit')"
                );
                if (!$st2) {
                    return null;
                }
                $st2->bind_param("iss", $instId, $newCode, $newName);
                if (!$st2->execute()) {
                    $st2->close();
                    return null;
                }
                $id = (int)$db->insert_id;
                $st2->close();
                $accountCache[$cacheKey] = $id;
                return $id > 0 ? $id : null;
            };

            // Track already-imported voucher numbers (pre-load existing from DB for idempotency)
            $insertedVoucherNos = [];
            $stExistVNo = $db->prepare("SELECT id, voucher_no FROM accounting_vouchers WHERE institution_id = ?");
            if ($stExistVNo) {
                $stExistVNo->bind_param("i", $instId);
                $stExistVNo->execute();
                $resVNo = $stExistVNo->get_result();
                while ($row = $resVNo->fetch_assoc()) {
                    $vn = trim((string)$row['voucher_no']);
                    if ($vn !== '') {
                        $insertedVoucherNos[strtoupper($vn)] = (int)$row['id'];
                    }
                }
                $stExistVNo->close();
            }

            $stVoucher = $db->prepare(
                "INSERT INTO accounting_vouchers
                    (institution_id, voucher_type_id, voucher_no, voucher_date, fiscal_year,
                     description, source_module, status, posted_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'foxpro_etl', 'posted', NOW(), NOW(), NOW())"
            );
            if (!$stVoucher) {
                throw new RuntimeException("Prepare failed for accounting_vouchers INSERT: " . $db->error);
            }

            $stLedger = $db->prepare(
                "INSERT INTO accounting_ledger_entries
                    (institution_id, voucher_id, account_id, entry_date, description, debit, credit, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
            );
            if (!$stLedger) {
                throw new RuntimeException("Prepare failed for accounting_ledger_entries INSERT: " . $db->error);
            }

            foreach ($voucherPlans as $fileName => $voucherPlan) {
                foreach ($voucherPlan['planned_records'] as $vRec) {
                    $vNo   = $vRec['voucher_no']   ?? null;
                    $vType = $vRec['voucher_type']  ?? 'JV';
                    $vDate = $vRec['voucher_date']  ?? date('Y-m-d');
                    $fYear = $vRec['fiscal_year']   ?? (string)date('Y');
                    $vDesc = $vRec['description']   ?? null;

                    if ($vNo === null || $vNo === '') {
                        $voucherSkipped++;
                        continue;
                    }

                    // Skip cross-file duplicates or already-existing vouchers
                    $normVNo = strtoupper(trim($vNo));
                    if (isset($insertedVoucherNos[$normVNo])) {
                        $voucherSkipped++;
                        continue;
                    }

                    // Enforce double-entry balance invariant in live execute mode (fail-closed)
                    if (empty($vRec['is_balanced'])) {
                        $dr = number_format((float)($vRec['total_debit'] ?? 0), 2);
                        $cr = number_format((float)($vRec['total_credit'] ?? 0), 2);
                        throw new RuntimeException("Unbalanced voucher '{$vNo}' detected in '{$fileName}' (Total Dr {$dr} != Total Cr {$cr}). Execute aborted to preserve double-entry accounting integrity.");
                    }

                    $typeId = $resolveVoucherType($vType);
                    if ($typeId === null) {
                        throw new RuntimeException("Could not resolve or create voucher type '{$vType}' for voucher '{$vNo}' in '{$fileName}'. Execute aborted.");
                    }

                    // Verify entries exist and pre-resolve all accounts before inserting voucher
                    $entries = $vRec['entries'] ?? [];
                    if (empty($entries)) {
                        throw new RuntimeException("Voucher '{$vNo}' in '{$fileName}' has no ledger entries. Execute aborted.");
                    }

                    $resolvedEntries = [];
                    foreach ($entries as $eIdx => $entry) {
                        $accCode  = $entry['account_code'] ?? null;
                        $accName  = $entry['account_name'] ?? null;
                        $debit    = (float)($entry['debit']  ?? 0);
                        $credit   = (float)($entry['credit'] ?? 0);
                        $narr     = $entry['narration'] ?? $vDesc;

                        $accountId = $resolveAccount($accCode, $accName);
                        if ($accountId === null) {
                            $codeDisplay = $accCode ?? ($accName ?? '[EMPTY]');
                            throw new RuntimeException("Could not resolve or create account for voucher '{$vNo}', entry #{$eIdx} ('{$codeDisplay}') in '{$fileName}'. Execute aborted to prevent incomplete ledger postings.");
                        }

                        $resolvedEntries[] = [
                            'account_id' => $accountId,
                            'entry_date' => $vDate,
                            'narration'  => $narr,
                            'debit'      => $debit,
                            'credit'     => $credit
                        ];
                    }

                    $stVoucher->bind_param(
                        "iissss",
                        $instId,
                        $typeId,
                        $vNo,
                        $vDate,
                        $fYear,
                        $vDesc
                    );
                    if (!$stVoucher->execute()) {
                        throw new RuntimeException("accounting_vouchers INSERT failed for '{$vNo}': " . $stVoucher->error);
                    }
                    $voucherId = (int)$db->insert_id;
                    $insertedVoucherNos[$normVNo] = $voucherId;
                    $vouchersInserted++;

                    // Insert pre-resolved ledger entries
                    foreach ($resolvedEntries as $re) {
                        $stLedger->bind_param(
                            "iiiisdd",
                            $instId,
                            $voucherId,
                            $re['account_id'],
                            $re['entry_date'],
                            $re['narration'],
                            $re['debit'],
                            $re['credit']
                        );
                        if (!$stLedger->execute()) {
                            throw new RuntimeException("accounting_ledger_entries INSERT failed (voucher '{$vNo}'): " . $stLedger->error);
                        }
                        $ledgerInserted++;
                    }
                }
            }
            $stVoucher->close();
            $stLedger->close();

            if (!$isJson) {
                echo "[EXECUTE] Vouchers imported: {$vouchersInserted} vouchers, {$ledgerInserted} ledger entries, {$voucherSkipped} skipped.\n";
            }

            // Commit all three phases atomically
            $db->commit();
            $db->autocommit(true);

        } catch (RuntimeException $e) {
            $db->rollback();
            $db->autocommit(true);
            if ($isJson) {
                echo json_encode([
                    'mode'            => 'execute',
                    'institution_id'  => $instId,
                    'error'           => $e->getMessage(),
                    'database_writes' => 0
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
            } else {
                $this->printError("Import failed — transaction rolled back. Reason: " . $e->getMessage());
            }
            return 1;
        }

        $totalDbWrites = $studentsInserted + $legacyYearsWritten + $legacyInstallmentsWritten + $invoicesInserted + $paymentsInserted + $vouchersInserted + $ledgerInserted;

        if (!$isJson) {
            if (!empty($errors)) {
                echo "[EXECUTE] Non-fatal import warnings (" . count($errors) . "):\n";
                foreach (array_slice($errors, 0, 10) as $err) {
                    echo "  ! {$err}\n";
                }
            }

            echo "-----------------------------------------------------------------\n";
            echo "[EXECUTE] SUMMARY:\n";
            echo "  Students inserted   : {$studentsInserted}\n";
            echo "  Students skipped    : {$studentsSkipped}\n";
            echo "  Legacy year rows    : {$legacyYearsWritten}\n";
            echo "  Legacy inst. rows   : {$legacyInstallmentsWritten}\n";
            echo "  Fee invoices        : {$invoicesInserted}\n";
            echo "  Fee payments        : {$paymentsInserted}\n";
            echo "  Fee records skipped : {$feeSkipped}\n";
            echo "  Vouchers inserted   : {$vouchersInserted}\n";
            echo "  Ledger entries      : {$ledgerInserted}\n";
            echo "  Vouchers skipped    : {$voucherSkipped}\n";
            echo "  Total DB writes     : {$totalDbWrites}\n";
            echo "=================================================================\n";
            echo "[EXECUTE] COMPLETE: Institution #{$instId} hydrated successfully.\n";
            echo "=================================================================\n";
        }

        // JSON format output
        if ($isJson) {
            $jsonOut = [
                'mode'            => 'execute',
                'institution_id'  => $instId,
                'database_writes' => $totalDbWrites,
                'students_inserted'   => $studentsInserted,
                'students_skipped'    => $studentsSkipped,
                'legacy_year_rows_written' => $legacyYearsWritten,
                'legacy_installment_rows_written' => $legacyInstallmentsWritten,
                'invoices_inserted'   => $invoicesInserted,
                'payments_inserted'   => $paymentsInserted,
                'fee_skipped'         => $feeSkipped,
                'vouchers_inserted'   => $vouchersInserted,
                'ledger_inserted'     => $ledgerInserted,
                'vouchers_skipped'    => $voucherSkipped,
                'errors'              => $errors
            ];
            echo json_encode($jsonOut, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        }

        return 0;
    }

    private function writeManifestFile(string $filePath, array $data): bool {
        $dir = dirname($filePath);
        if (!empty($dir) && !is_dir($dir)) {
            if (!@mkdir($dir, 0777, true) && !is_dir($dir)) {
                $this->printError("Failed to create manifest directory: {$dir}");
                return false;
            }
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents($filePath, $json) === false) {
            $this->printError("Failed to write manifest file: {$filePath}");
            return false;
        }
        return true;
    }

    private function printError(string $message): void {
        fwrite(STDERR, "[ERROR] {$message}\n");
    }

    private function printHelp(): void {
        echo <<<HELP
ScholarAIMS - FoxPro DBF to MySQL Migration Tool (Module G)

Usage:
  php tools/migrate_foxpro_to_mysql.php --source=<path> [options]

Options:
  --source=<path>            Directory containing legacy FoxPro .dbf files (required)
  --dry-run                  Inspect DBF staging files and output planned operations (default)
  --execute                  Execute migration (requires --institution-id=<ID>)
  --institution-id=<ID>      Target institution ID for multi-tenant scoping
  --encoding=<enc>           Character encoding for legacy DBF text (default: CP1252)
  --sample-size=<N>          Number of active records to sample per table (default: 5)
  --manifest=<path>          Dry-run output path, or approved manifest for --execute
  --generate-manifest=<path> Generate an unapproved execution manifest
  --approve-manifest=<path>  Approve a generated manifest using APP_KEY HMAC
  --approved-by=<identity>   Required operator identity for manifest approval
  --format=<text|json>       Output format: text or json (default: text)
  --help, -h                 Show this help message and exit

Examples:
  php tools/migrate_foxpro_to_mysql.php --source=storage/staging/dbfs --dry-run
  php tools/migrate_foxpro_to_mysql.php --source=storage/staging/dbfs --sample-size=10 --manifest=manifest.json
  php tools/migrate_foxpro_to_mysql.php --source=storage/staging/dbfs --institution-id=1 --generate-manifest=manifest.json
  php tools/migrate_foxpro_to_mysql.php --approve-manifest=manifest.json --approved-by="Finance Administrator"
  php tools/migrate_foxpro_to_mysql.php --source=storage/staging/dbfs --dry-run --format=json
  php tools/migrate_foxpro_to_mysql.php --source=storage/staging/dbfs --execute --institution-id=1 --manifest=manifest.json

HELP;
    }
}

// Auto-run if executed directly via CLI
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $migrator = new FoxProMigrator();
    exit($migrator->run($argv ?? []));
}
