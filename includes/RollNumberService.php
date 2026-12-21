<?php
require_once __DIR__ . '/AcademicShiftService.php';

require_once __DIR__ . '/AuditEventService.php';
/**
 * RollNumberService - Domain Service for Customizable Roll Number Generation & Lateral Admissions
 * ScholarAIMS Modular Architecture (Strict Service Layer)
 * Implements reverse-engineered logic from FoxPro (creat_old_roll_no.scx, direct2ndyear.scx, addmition.scx)
 */

require_once(__DIR__ . '/student_security_helpers.php');
require_once(__DIR__ . '/audit_helpers.php');

class RollNumberService {
    private mysqli $conn;
    private int $institutionId;

    private int $actorUserId;

    public function __construct(mysqli $conn, int $institutionId, int $actorUserId = 0) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->actorUserId = $actorUserId;
    }

    private function configuredShiftCodes(): array {
        $stmt = $this->conn->prepare('SELECT academic_shifts FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $shifts = $stmt->get_result()->fetch_assoc()['academic_shifts'] ?? null;
        return $shifts === null ? [] : AcademicShiftService::codes(json_decode($shifts, true, 512, JSON_THROW_ON_ERROR));
    }

    private function normalizeJsonMap($value, array $defaults, bool $classes = false): string {
        $map = is_array($value) ? $value : json_decode((string)$value, true);
        if (!is_array($map)) {
            $map = $defaults;
        }

        $clean = [];
        foreach ($map as $key => $code) {
            $key = strtolower(trim((string)$key));
            $code = strtoupper(trim((string)$code));
            if ($key !== '' && $code !== '' && ($classes ? strlen($key) <= 100 : preg_match('/^[a-z0-9_-]{1,50}$/', $key)) && preg_match('/^[A-Z0-9_-]{1,20}$/', $code)) {
                $clean[$key] = $code;
            }
        }

        return json_encode($clean ?: $defaults);
    }

    private function decodeMap(?string $json, array $defaults): array {
        $map = json_decode((string)$json, true);
        return is_array($map) ? $map : $defaults;
    }

    public function resolveSessionId(int $requestedSessionId, ?int $fallbackSessionId = null): ?int {
        if ($requestedSessionId <= 0) return $fallbackSessionId;
        $stmt = $this->conn->prepare('SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1');
        if (!$stmt) return $fallbackSessionId;
        $stmt->bind_param('ii', $requestedSessionId, $this->institutionId);
        $stmt->execute();
        $found = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $found ? $requestedSessionId : $fallbackSessionId;
    }

    private function normalizeShiftTemplateMap($value, string $fallbackTemplate): string {
        $map = is_array($value) ? $value : json_decode((string)$value, true);
        if (!is_array($map)) {
            $map = [];
        }

        $clean = [];
        foreach (array_map('strtolower', AcademicShiftService::names($this->conn, $this->institutionId, true)) as $shift) {
            $template = trim((string)($map[$shift] ?? $fallbackTemplate));
            $clean[$shift] = $template !== '' ? $template : $fallbackTemplate;
        }

        return json_encode($clean);
    }

    private function resolveShiftTemplate(array $config, array $context): string {
        $fallback = (string)($config['format_template'] ?? '{YEAR_2}-{TECH_CODE}-{SEQ}');
        $shift = strtolower(trim((string)($context['shift'] ?? 'morning')));
        $key = $shift;
        $map = $this->decodeMap($config['shift_template_map'] ?? null, []);
        $template = trim((string)($map[$key] ?? ''));
        return $template !== '' ? $template : $fallback;
    }

    private function mapCode(string $raw, array $map, string $fallback): string {
        $normalized = strtolower(trim($raw));
        foreach ($map as $key => $code) {
            if (strtolower(trim((string)$key)) === $normalized) {
                return strtoupper(trim((string)$code));
            }
        }
        return $fallback;
    }

    public static function templateError(string $pattern): ?string {
        if (!preg_match('/\{SEQ(?:_PAD[2-5])?\}/i', $pattern)) return 'Include {SEQ} in each shift pattern.';
        $literal = preg_replace('/\{(?:YEAR_[24]|SESSION|PROGRAM_CODE|TECH_CODE2?|SHIFT_CODE|TYPE_CODE|SECTION|CLASS_CODE|SEQ(?:_PAD[2-5])?)\}/i', '', $pattern);
        if (preg_match('~[^A-Za-z0-9_./-]~', $literal)) return 'Use the listed fields, letters, digits and separators - _ / . only.';
        if (strlen($pattern) > 255 || strlen($literal) >= 50) return 'Shorten the pattern. Roll numbers can contain up to 50 characters.';
        return null;
    }

    private function renderTemplate(string $template, array $tokens): string {
        $result = $template;
        foreach ($tokens as $key => $val) {
            $result = str_ireplace('{' . $key . '}', $val, $result);
        }
        return sanitizeRollNumber($result);
    }

    /**
     * Fetch all roll number configurations for the institution
     */
    public function getConfigurations(): array {
        $stmt = $this->conn->prepare("SELECT * FROM `roll_number_configurations` WHERE `institution_id` = ? ORDER BY `is_default` DESC, `id` ASC");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $result;
    }

    /**
     * Fetch active default configuration
     */
    public function getDefaultConfiguration(): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM `roll_number_configurations` WHERE `institution_id` = ? AND `is_default` = 1 LIMIT 1");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($res) return $res;

        // Fallback: any config
        $stmt = $this->conn->prepare("SELECT * FROM `roll_number_configurations` WHERE `institution_id` = ? ORDER BY `id` ASC LIMIT 1");
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $res;
    }

    /**
     * Save or update a roll number configuration
     */
    public function saveConfiguration(array $data): array {
        $id = intval($data['id'] ?? 0);
        $name = trim($data['name'] ?? 'Custom Pattern');
        $formatTemplate = trim($data['format_template'] ?? '{YEAR_2}-{PROGRAM_CODE}-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}');
        $shiftTemplateMap = $this->normalizeShiftTemplateMap($data['shift_template_map'] ?? '', $formatTemplate);
        $resetScope = $data['reset_scope'] ?? 'tech_shift_session';
        $seqPadding = max(1, min(6, intval($data['seq_padding'] ?? 1)));
        $startingSeq = max(1, intval($data['starting_seq'] ?? 1));
        $allowManualOverride = !empty($data['allow_manual_override']) ? 1 : 0;
        $isDefault = !empty($data['is_default']) ? 1 : 0;
        $advanceShared = isset($data['advance_shared_counter']) ? (int)!empty($data['advance_shared_counter']) : ($id ? null : 1);
        $defaultProgramCode = strtoupper(trim((string)($data['default_program_code'] ?? 'GEN'))) ?: 'GEN';
        $shiftCodeMap = $this->normalizeJsonMap($data['shift_code_map'] ?? '', ['morning' => 'M', 'evening' => 'E', 'weekend' => 'W']);
        $admissionTypeCodeMap = $this->normalizeJsonMap($data['admission_type_code_map'] ?? '', ['regular' => 'R', 'direct_2nd_year' => 'D', 'transfer' => 'T', 'readmission' => 'A']);
        $classCodeMap = $this->normalizeJsonMap($data['class_code_map'] ?? '', ['1st Year' => '1', '2nd Year' => '2', '3rd Year' => '3'], true);
        $oldRollTemplate = trim((string)($data['old_roll_template'] ?? '{YEAR_2}-{TECH_CODE2}-{SEQ}')) ?: '{YEAR_2}-{TECH_CODE2}-{SEQ}';
        $oldRollTemplateDirect = trim((string)($data['old_roll_template_direct'] ?? '{YEAR_2}-{TECH_CODE2}-D-{SEQ}')) ?: '{YEAR_2}-{TECH_CODE2}-D-{SEQ}';

        if ($codes = $this->configuredShiftCodes()) $shiftCodeMap = json_encode($codes);
        if ($id > 0) {
            $owner = $this->conn->prepare('SELECT id FROM roll_number_configurations WHERE id = ? AND institution_id = ?');
            $owner->bind_param('ii', $id, $this->institutionId);
            $owner->execute();
            if (!$owner->get_result()->fetch_row()) return ['success' => false, 'message' => 'Configuration not found.'];
        }
        if (!preg_match('/^[A-Z0-9_-]{1,20}$/D', $defaultProgramCode) || $startingSeq > 2147483647) {
            return ['success' => false, 'message' => 'Check the program code and starting sequence.'];
        }
        $validScopes = ['institution', 'session', 'program_session', 'tech_shift_session'];
        if (!in_array($resetScope, $validScopes, true)) {
            return ['success' => false, 'message' => 'Choose a valid counter scope.'];
        }

        foreach (array_merge([$formatTemplate], $this->decodeMap($shiftTemplateMap, [])) as $pattern) {
            $error = self::templateError($pattern);
            if ($error) return ['success' => false, 'message' => $error];
        }

        $this->conn->begin_transaction();
        if ($isDefault) {
            $resetStmt = $this->conn->prepare("UPDATE `roll_number_configurations` SET `is_default` = 0 WHERE `institution_id` = ?");
            $resetStmt->bind_param("i", $this->institutionId);
            $resetStmt->execute();
            $resetStmt->close();
        }

        if ($id > 0) {
            $stmt = $this->conn->prepare("UPDATE `roll_number_configurations` SET
                `name` = ?, `format_template` = ?, `shift_template_map` = ?, `default_program_code` = ?, `shift_code_map` = ?,
                `admission_type_code_map` = ?, `class_code_map` = ?, `old_roll_template` = ?, `old_roll_template_direct` = ?,
                `reset_scope` = ?, `seq_padding` = ?, `starting_seq` = ?, `allow_manual_override` = ?, `is_default` = ?, `advance_shared_counter` = COALESCE(?, `advance_shared_counter`)
                WHERE `id` = ? AND `institution_id` = ?");
            $stmt->bind_param("ssssssssssiiiiiii", $name, $formatTemplate, $shiftTemplateMap, $defaultProgramCode, $shiftCodeMap, $admissionTypeCodeMap, $classCodeMap, $oldRollTemplate, $oldRollTemplateDirect, $resetScope, $seqPadding, $startingSeq, $allowManualOverride, $isDefault, $advanceShared, $id, $this->institutionId);
            $success = $stmt->execute();
            $stmt->close();
            $configId = $id;
        } else {
            $stmt = $this->conn->prepare("INSERT INTO `roll_number_configurations`
                (`institution_id`, `name`, `format_template`, `shift_template_map`, `default_program_code`, `shift_code_map`, `admission_type_code_map`, `class_code_map`, `old_roll_template`, `old_roll_template_direct`, `reset_scope`, `seq_padding`, `starting_seq`, `allow_manual_override`, `is_default`, `advance_shared_counter`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issssssssssiiiii", $this->institutionId, $name, $formatTemplate, $shiftTemplateMap, $defaultProgramCode, $shiftCodeMap, $admissionTypeCodeMap, $classCodeMap, $oldRollTemplate, $oldRollTemplateDirect, $resetScope, $seqPadding, $startingSeq, $allowManualOverride, $isDefault, $advanceShared);
            $success = $stmt->execute();
            $newId = $stmt->insert_id;
            $stmt->close();
            $configId = $newId;
        }
        if (!$success || $configId <= 0) {
            $this->conn->rollback();
            return ['success' => false, 'id' => $configId, 'message' => $id > 0 ? 'Failed to update configuration.' : 'Failed to create configuration.'];
        }
        $auditRecorded = (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => $this->actorUserId,
            'action_code' => $id > 0 ? 'ROLL_NUMBER_CONFIG_UPDATED' : 'ROLL_NUMBER_CONFIG_CREATED',
            'module' => 'admission',
            'target_type' => 'roll_number_configuration',
            'target_id' => (string)$configId,
            'target_label' => $name,
            'severity' => 'notice',
            'summary' => $id > 0 ? 'Roll-number configuration updated.' : 'Roll-number configuration created.',
            'metadata' => [
                'reset_scope' => $resetScope,
                'sequence_padding' => $seqPadding,
                'starting_sequence' => $startingSeq,
                'manual_override_allowed' => (bool)$allowManualOverride,
                'is_default' => (bool)$isDefault,
            ],
        ]);
        if (!$auditRecorded) {
            $this->conn->rollback();
            return ['success' => false, 'id' => $configId, 'message' => 'Configuration was not saved because audit evidence was unavailable.'];
        }
        $this->conn->commit();
        return ['success' => true, 'id' => $configId, 'message' => $id > 0 ? 'Configuration updated successfully.' : 'Configuration created successfully.'];
    }

    /**
     * Reset sequence counter for a specific configuration and scope
     */
    public function resetSequence(int $configId, ?string $scopeKey = null): bool {
        $this->conn->begin_transaction();
        if ($scopeKey !== null && $scopeKey !== '') {
            $stmt = $this->conn->prepare("DELETE FROM `roll_number_sequences` WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ?");
            $stmt->bind_param("iis", $this->institutionId, $configId, $scopeKey);
        } else {
            $stmt = $this->conn->prepare("DELETE FROM `roll_number_sequences` WHERE `institution_id` = ? AND `config_id` = ?");
            $stmt->bind_param("ii", $this->institutionId, $configId);
        }
        $res = $stmt->execute();
        $stmt->close();
        if ($res) {
            $res = (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institutionId,
                'actor_user_id' => $this->actorUserId,
                'action_code' => 'ROLL_NUMBER_SEQUENCE_RESET',
                'module' => 'admission',
                'target_type' => 'roll_number_configuration',
                'target_id' => (string)$configId,
                'severity' => 'warning',
                'retention_class' => 'critical',
                'summary' => 'Roll-number sequence reset.',
                'metadata' => ['scope_key' => $scopeKey ?: 'all'],
            ]);
        }
        if ($res) {
            $this->conn->commit();
        } else {
            $this->conn->rollback();
        }
        return $res;
    }

    /**
     * Resolve technology discipline code from technology_id
     */
    public function resolveTechnologyCode(?int $technologyId): string {
        if (!$technologyId || $technologyId <= 0) {
            return 'GEN';
        }

        $stmt = $this->conn->prepare("
            SELECT t.`code`, t.`name`
            FROM `technologies` t
            JOIN `departments` d ON d.`id` = t.`dept_id`
            WHERE t.`id` = ? AND d.`institution_id` = ?
            LIMIT 1
        ");
        $stmt->bind_param("ii", $technologyId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) return 'GEN';

        if (!empty($row['code'])) {
            return strtoupper(trim($row['code']));
        }

        // Generate short code from name
        $name = strtoupper(trim($row['name']));
        if (str_contains($name, 'MECH')) return 'MEC';
        if (str_contains($name, 'ELEC') || str_contains($name, 'POWER')) return 'ELT';
        if (str_contains($name, 'CIVIL')) return 'CVL';
        if (str_contains($name, 'COMP') || str_contains($name, 'CIT')) return 'CIT';
        if (str_contains($name, 'SOFT')) return 'SOF';
        if (str_contains($name, 'REF') || str_contains($name, 'RAC')) return 'RAC';
        if (str_contains($name, 'CHEM')) return 'CH';
        if (str_contains($name, 'AUTO')) return 'AU';

        $words = preg_split('/\s+/', $name);
        if (count($words) >= 3) {
            return substr($words[0], 0, 1) . substr($words[1], 0, 1) . substr($words[2], 0, 1);
        }
        return substr(preg_replace('/[^A-Z0-9]/', '', $name), 0, 3) ?: 'GEN';
    }

    /**
     * Resolve academic session year string (e.g. 2026, 26)
     */
    public function resolveSessionYear(?int $sessionId): array {
        $currFull = (int)date('Y');
        $currTwo = (int)date('y');
        $sessionName = (string)$currFull;

        if ($sessionId && $sessionId > 0) {
            $stmt = $this->conn->prepare("SELECT `name`, `start_date` FROM `academic_sessions` WHERE `id` = ? AND `institution_id` = ? LIMIT 1");
            $stmt->bind_param("ii", $sessionId, $this->institutionId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $sessionName = $row['name'];
                if (!empty($row['start_date']) && preg_match('/^(\d{4})/', $row['start_date'], $m)) {
                    $currFull = (int)$m[1];
                    $currTwo = (int)substr($m[1], 2, 2);
                } elseif (preg_match('/(20\d{2})/', $sessionName, $m)) {
                    $currFull = (int)$m[1];
                    $currTwo = (int)substr($m[1], 2, 2);
                }
            }
        }

        return [
            'year_4' => sprintf('%04d', $currFull),
            'year_2' => sprintf('%02d', $currTwo),
            'session_name' => $sessionName
        ];
    }

    /**
     * Construct the scope key based on the configuration's reset_scope
     */
    public function buildScopeKey(string $resetScope, array $tokens): string {
        switch ($resetScope) {
            case 'institution':
                return 'GLOBAL';
            case 'session':
                return $tokens['YEAR_4'] . ':SESSION';
            case 'program_session':
                return $tokens['YEAR_4'] . ':' . $tokens['PROGRAM_CODE'] . ':' . $tokens['TECH_CODE'];
            case 'tech_shift_session':
            default:
                return $tokens['YEAR_4'] . ':' . $tokens['TECH_CODE'] . ':' . $tokens['SHIFT_CODE'] . ':' . $tokens['TYPE_CODE'];
        }
    }

    /**
     * Build token dictionary from admission context
     */
    public function extractTokens(array $context, ?array $config = null): array {
        $sessionId = !empty($context['session_id']) ? intval($context['session_id']) : null;
        $sessionData = $this->resolveSessionYear($sessionId);

        $techId = !empty($context['technology_id']) ? intval($context['technology_id']) : null;
        $techCode = !empty($context['tech_code']) ? strtoupper(trim($context['tech_code'])) : $this->resolveTechnologyCode($techId);

        $programCode = !empty($context['program_code'])
            ? strtoupper(trim($context['program_code']))
            : strtoupper(trim((string)($config['default_program_code'] ?? 'GEN')));

        $shiftRaw = strtolower(trim($context['shift'] ?? 'morning'));
        $shiftCode = $this->mapCode($shiftRaw, $this->decodeMap($config['shift_code_map'] ?? null, [
            'morning' => 'M',
            'evening' => 'E',
            'weekend' => 'W'
        ]), str_starts_with($shiftRaw, 'e') ? 'E' : (str_starts_with($shiftRaw, 'w') ? 'W' : 'M'));

        $shiftCode = $this->configuredShiftCodes()[$shiftRaw] ?? $shiftCode;
        $admTypeRaw = strtolower(trim($context['admission_type'] ?? 'regular'));
        $typeCode = $this->mapCode($admTypeRaw, $this->decodeMap($config['admission_type_code_map'] ?? null, [
            'regular' => 'R',
            'direct_2nd_year' => 'D',
            'transfer' => 'T',
            'readmission' => 'A'
        ]), $admTypeRaw === 'direct_2nd_year' || str_contains($admTypeRaw, 'direct') || str_contains($admTypeRaw, 'lateral') ? 'D' : ($admTypeRaw === 'transfer' ? 'T' : ($admTypeRaw === 'readmission' ? 'A' : 'R')));

        $section = strtoupper(trim($context['section'] ?? 'A'));
        $className = trim($context['class_name'] ?? '1st Year');
        $classCode = $this->mapCode($className, $this->decodeMap($config['class_code_map'] ?? null, [
            '1st Year' => '1',
            '2nd Year' => '2',
            '3rd Year' => '3'
        ]), str_contains($className, '2') || $typeCode === 'D' ? '2' : (str_contains($className, '3') ? '3' : '1'));

        return [
            'YEAR_4'       => $sessionData['year_4'],
            'YEAR_2'       => $sessionData['year_2'],
            'SESSION'      => preg_replace('/[^a-zA-Z0-9]/', '', $sessionData['session_name']),
            'PROGRAM_CODE' => $programCode,
            'TECH_CODE'    => $techCode,
            'TECH_CODE2'   => substr($techCode, 0, 2),
            'SHIFT_CODE'   => $shiftCode,
            'TYPE_CODE'    => $typeCode,
            'SECTION'      => $section ?: 'A',
            'CLASS_CODE'   => $classCode
        ];
    }

    /**
     * Preview roll number generation without committing sequence increment
     */
    public function previewRollNumber(string $template, array $sampleContext, int $padding = 1, int $previewSeq = 1, ?array $config = null): string {
        if ($config) {
            $template = $this->resolveShiftTemplate($config, $sampleContext);
        }
        $tokens = $this->extractTokens($sampleContext, $config);

        $seqRaw = (string)$previewSeq;
        $tokens['SEQ']      = $seqRaw;
        $tokens['SEQ_PAD2'] = str_pad($seqRaw, 2, '0', STR_PAD_LEFT);
        $tokens['SEQ_PAD3'] = str_pad($seqRaw, 3, '0', STR_PAD_LEFT);
        $tokens['SEQ_PAD4'] = str_pad($seqRaw, 4, '0', STR_PAD_LEFT);
        $tokens['SEQ_PAD5'] = str_pad($seqRaw, 5, '0', STR_PAD_LEFT);

        // Standard sequence token with specified padding
        if ($padding > 1) {
            $tokens['SEQ'] = str_pad($seqRaw, $padding, '0', STR_PAD_LEFT);
        }

        return $this->renderTemplate($template, $tokens);
    }

    public function previewOldRollNumber(array $sampleContext, int $padding = 1, int $previewSeq = 1, ?array $config = null): string {
        $tokens = $this->extractTokens($sampleContext, $config);
        $seqRaw = (string)$previewSeq;
        $tokens['SEQ']      = $padding > 1 ? str_pad($seqRaw, $padding, '0', STR_PAD_LEFT) : $seqRaw;
        $tokens['SEQ_PAD2'] = str_pad($seqRaw, 2, '0', STR_PAD_LEFT);
        $tokens['SEQ_PAD3'] = str_pad($seqRaw, 3, '0', STR_PAD_LEFT);
        $tokens['SEQ_PAD4'] = str_pad($seqRaw, 4, '0', STR_PAD_LEFT);
        $tokens['SEQ_PAD5'] = str_pad($seqRaw, 5, '0', STR_PAD_LEFT);

        $directCode = $this->decodeMap($config['admission_type_code_map'] ?? null, ['direct_2nd_year' => 'D'])['direct_2nd_year'] ?? 'D';
        $template = $tokens['TYPE_CODE'] === $directCode
            ? ($config['old_roll_template_direct'] ?? '{YEAR_2}-{TECH_CODE2}-D-{SEQ}')
            : ($config['old_roll_template'] ?? '{YEAR_2}-{TECH_CODE2}-{SEQ}');

        return $this->renderTemplate($template, $tokens);
    }

    /**
     * Generate next authoritative Roll Number with atomic sequence lock
     */
    public function generateRollNumber(array $context, ?int $configId = null, bool $commitSequence = true): array {
        $config = null;
        if ($configId && $configId > 0) {
            $stmt = $this->conn->prepare("SELECT * FROM `roll_number_configurations` WHERE `id` = ? AND `institution_id` = ? LIMIT 1");
            $stmt->bind_param("ii", $configId, $this->institutionId);
            $stmt->execute();
            $config = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }

        if (!$config) {
            $config = $this->getDefaultConfiguration();
        }

        if (!$config) {
            $config = [
                'id' => 0,
                'format_template' => '{YEAR_2}-{PROGRAM_CODE}-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}',
                'reset_scope' => 'tech_shift_session',
                'seq_padding' => 1,
                'starting_seq' => 1,
                'allow_manual_override' => 1
            ];
        }

        $tokens = $this->extractTokens($context, $config);
        $scopeKey = $this->buildScopeKey($config['reset_scope'], $tokens);
        $padding = max(1, intval($config['seq_padding'] ?? 1));
        $startingSeq = max(1, intval($config['starting_seq'] ?? 1));

        $maxAttempts = 1;
        $maxScanDistance = 5000;
        $attempt = 0;
        $assignedSeq = 0;
        $generatedRoll = '';

        while ($attempt < $maxAttempts) {
            $attempt++;
            $cId = intval($config['id']);
            $currentSeq = 0;

            if ($commitSequence) {
                // Lock the scope while choosing the first free sequence.
                $seqStmt = $this->conn->prepare("SELECT `current_seq` FROM `roll_number_sequences`
                    WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ? FOR UPDATE");
                $seqStmt->bind_param("iis", $this->institutionId, $cId, $scopeKey);
                $seqStmt->execute();
                $seqRow = $seqStmt->get_result()->fetch_assoc();
                $seqStmt->close();
                $currentSeq = $seqRow ? intval($seqRow['current_seq']) : 0;
            } else {
                // Read-only next expected sequence
                $seqStmt = $this->conn->prepare("SELECT `current_seq` FROM `roll_number_sequences`
                    WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ?");
                $seqStmt->bind_param("iis", $this->institutionId, $cId, $scopeKey);
                $seqStmt->execute();
                $seqRow = $seqStmt->get_result()->fetch_assoc();
                $seqStmt->close();
                $currentSeq = $seqRow ? intval($seqRow['current_seq']) : 0;
            }

            // Active roll numbers must be unique; released transfer/void gaps are reusable.
            // Shared counters must advance even when the visible prefix changes.
            $scanSeq = empty($config['advance_shared_counter']) || $config['reset_scope'] === 'tech_shift_session'
                ? $startingSeq : max($startingSeq, $currentSeq + 1);
            $scanLimit = max($startingSeq, $currentSeq + 1) + $maxScanDistance;
            while ($scanSeq <= $scanLimit) {
                $seqStr = (string)$scanSeq;
                $tokens['SEQ']      = $padding > 1 ? str_pad($seqStr, $padding, '0', STR_PAD_LEFT) : $seqStr;
                $tokens['SEQ_PAD2'] = str_pad($seqStr, 2, '0', STR_PAD_LEFT);
                $tokens['SEQ_PAD3'] = str_pad($seqStr, 3, '0', STR_PAD_LEFT);
                $tokens['SEQ_PAD4'] = str_pad($seqStr, 4, '0', STR_PAD_LEFT);
                $tokens['SEQ_PAD5'] = str_pad($seqStr, 5, '0', STR_PAD_LEFT);

                $candidateRoll = $this->renderTemplate($this->resolveShiftTemplate($config, $context), $tokens);
                if (strlen($candidateRoll) > 50 || $scanSeq > 2147483647) {
                    return ['success' => false, 'message' => 'Shorten the roll number pattern or lower the sequence.'];
                }
                if (!rollNumberExists($this->conn, $this->institutionId, $candidateRoll)) {
                    $assignedSeq = $scanSeq;
                    $generatedRoll = $candidateRoll;
                    break 2;
                }
                $scanSeq++;
            }

            if ($commitSequence) {
                break;
            }
        }

        if (empty($generatedRoll)) {
            return [
                'success' => false,
                'message' => 'Unable to generate a unique roll number for the configured pattern. Please check roll number settings or existing imported rolls.'
            ];
        }

        if ($commitSequence) {
            $storedSeq = max($currentSeq, $assignedSeq);
            if ($currentSeq > 0) {
                $upd = $this->conn->prepare("UPDATE `roll_number_sequences` SET `current_seq` = ?
                    WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ?");
                $upd->bind_param("iiis", $storedSeq, $this->institutionId, $cId, $scopeKey);
                $upd->execute();
                $upd->close();
            } else {
                $ins = $this->conn->prepare("INSERT INTO `roll_number_sequences`
                    (`institution_id`, `config_id`, `scope_key`, `current_seq`)
                    VALUES (?, ?, ?, ?)");
                $ins->bind_param("iisi", $this->institutionId, $cId, $scopeKey, $storedSeq);
                $ins->execute();
                $ins->close();
            }
        }

        $oldTemplate = $tokens['TYPE_CODE'] === ($this->decodeMap($config['admission_type_code_map'] ?? null, ['direct_2nd_year' => 'D'])['direct_2nd_year'] ?? 'D')
            ? ($config['old_roll_template_direct'] ?? '{YEAR_2}-{TECH_CODE2}-D-{SEQ}')
            : ($config['old_roll_template'] ?? '{YEAR_2}-{TECH_CODE2}-{SEQ}');
        $oldRollNo = $this->renderTemplate($oldTemplate, $tokens);

        return [
            'success'               => true,
            'roll_no'               => $generatedRoll,
            'old_roll_no'           => $oldRollNo,
            'sequence'              => $assignedSeq,
            'scope_key'             => $scopeKey,
            'allow_manual_override' => (bool)$config['allow_manual_override'],
            'config_id'             => intval($config['id']),
            'tokens'                => $tokens
        ];
    }

    /**
     * Release an abandoned high-water sequence after an audited manual roll correction.
     * Ordinary deletion/void workflows do not call this method, so their issued numbers
     * remain consumed. Only the current assignments for this exact configured scope are
     * used to move the counter backwards.
     */
    public function reconcileSequenceAfterRollCorrection(array $context, string $oldRoll, ?int $configId = null): array {
        $config = null;
        if ($configId && $configId > 0) {
            $stmt = $this->conn->prepare("SELECT * FROM `roll_number_configurations` WHERE `id` = ? AND `institution_id` = ? LIMIT 1");
            if (!$stmt) {
                return ['success' => false, 'message' => 'Unable to prepare roll-number configuration lookup.'];
            }
            $stmt->bind_param('ii', $configId, $this->institutionId);
            $stmt->execute();
            $config = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        if (!$config) {
            $config = $this->getDefaultConfiguration();
        }
        if (!$config) {
            return ['success' => true, 'reconciled' => false, 'current_seq' => 0];
        }

        $tokens = $this->extractTokens($context, $config);
        $scopeKey = $this->buildScopeKey((string)$config['reset_scope'], $tokens);
        $configId = (int)$config['id'];

        $sequenceStmt = $this->conn->prepare("SELECT `current_seq` FROM `roll_number_sequences`
            WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ? FOR UPDATE");
        if (!$sequenceStmt) {
            return ['success' => false, 'message' => 'Unable to prepare roll-number sequence lookup.'];
        }
        $sequenceStmt->bind_param('iis', $this->institutionId, $configId, $scopeKey);
        $sequenceStmt->execute();
        $sequence = $sequenceStmt->get_result()->fetch_assoc();
        $sequenceStmt->close();
        if (!$sequence) {
            return ['success' => true, 'reconciled' => false, 'current_seq' => 0];
        }

        $marker = 'SEQUENCEMARKER';
        foreach (['SEQ', 'SEQ_PAD2', 'SEQ_PAD3', 'SEQ_PAD4', 'SEQ_PAD5'] as $key) {
            $tokens[$key] = $marker;
        }
        $patternRoll = $this->renderTemplate($this->resolveShiftTemplate($config, $context), $tokens);
        if (!str_contains($patternRoll, $marker)) {
            return ['success' => false, 'message' => 'The active roll-number template has no sequence token.'];
        }
        $pattern = '/^' . str_replace(preg_quote($marker, '/'), '(\d+)', preg_quote($patternRoll, '/')) . '$/i';

        $storedSequence = (int)$sequence['current_seq'];
        if (!preg_match($pattern, $oldRoll, $oldMatch) || (int)$oldMatch[1] !== $storedSequence) {
            return ['success' => true, 'reconciled' => false, 'current_seq' => $storedSequence];
        }

        $rollStmt = $this->conn->prepare("SELECT `roll_no` AS `roll_number` FROM `students`
            WHERE `institution_id` = ? AND `roll_no` IS NOT NULL AND `roll_no` <> ''
            UNION
            SELECT `roll_number` FROM `student_admissions`
            WHERE `institution_id` = ? AND `status` = 'active' AND `roll_number` IS NOT NULL AND `roll_number` <> ''");
        if (!$rollStmt) {
            return ['success' => false, 'message' => 'Unable to inspect current roll-number assignments.'];
        }
        $rollStmt->bind_param('ii', $this->institutionId, $this->institutionId);
        $rollStmt->execute();
        $rolls = $rollStmt->get_result();
        $highestAssigned = 0;
        while ($row = $rolls->fetch_assoc()) {
            if (preg_match($pattern, (string)$row['roll_number'], $matches)) {
                $highestAssigned = max($highestAssigned, (int)$matches[1]);
            }
        }
        $rollStmt->close();

        if ($highestAssigned === $storedSequence) {
            return ['success' => true, 'reconciled' => false, 'current_seq' => $storedSequence];
        }

        $updateStmt = $this->conn->prepare("UPDATE `roll_number_sequences` SET `current_seq` = ?
            WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ?");
        if (!$updateStmt) {
            return ['success' => false, 'message' => 'Unable to prepare roll-number sequence reconciliation.'];
        }
        $updateStmt->bind_param('iiis', $highestAssigned, $this->institutionId, $configId, $scopeKey);
        $ok = $updateStmt->execute();
        $updateStmt->close();
        if (!$ok) {
            return ['success' => false, 'message' => 'Unable to reconcile the roll-number sequence.'];
        }

        return [
            'success' => true,
            'reconciled' => true,
            'previous_seq' => $storedSequence,
            'current_seq' => $highestAssigned,
            'scope_key' => $scopeKey,
        ];
    }

    /**
     * Process Direct 2nd Year Lateral Admission
     * Replaces direct2ndyear.scx logic from FoxPro
     */
    public function processDirect2ndYearAdmission(array $data): array {
        $data['admission_type'] = 'direct_2nd_year';
        $data['class_name'] = '2nd Year';

        // Auto-generate roll number if not manually forced
        if (empty($data['roll_no'])) {
            $rollGen = $this->generateRollNumber($data, null, true);
            if (!$rollGen['success']) {
                return ['success' => false, 'message' => 'Failed to generate Direct 2nd Year Roll Number.'];
            }
            $data['roll_no'] = $rollGen['roll_no'];
            $data['old_roll_no'] = $rollGen['old_roll_no'];
        }

        return [
            'success' => true,
            'roll_no' => $data['roll_no'],
            'old_roll_no' => $data['old_roll_no'] ?? '',
            'admission_type' => 'direct_2nd_year',
            'class_name' => '2nd Year',
            'data' => $data
        ];
    }

    /**
     * Get technologies for dropdown presentation
     */
    public function getTechnologiesForDropdown(): array {
        $stmt = $this->conn->prepare("SELECT t.id, t.name, t.code, d.name as dept_name
                                      FROM technologies t
                                      JOIN departments d ON d.id = t.dept_id
                                      WHERE d.institution_id = ?
                                      ORDER BY t.name ASC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    /**
     * Update institution-owned program short codes used by roll number tokens.
     */
    public function updateTechnologyCodes(array $codes): array {
        if (empty($codes)) {
            return ['success' => false, 'message' => 'No program codes were submitted.'];
        }

        $lookupStmt = $this->conn->prepare("
            SELECT t.`code`
            FROM `technologies` t
            JOIN `departments` d ON d.`id` = t.`dept_id`
            WHERE t.`id` = ? AND d.`institution_id` = ?
            LIMIT 1
        ");
        if (!$lookupStmt) {
            return ['success' => false, 'message' => 'Unable to prepare program code lookup.'];
        }

        $stmt = $this->conn->prepare("
            UPDATE `technologies` t
            JOIN `departments` d ON d.`id` = t.`dept_id`
            SET t.`code` = ?
            WHERE t.`id` = ? AND d.`institution_id` = ?
        ");
        if (!$stmt) {
            $lookupStmt->close();
            return ['success' => false, 'message' => 'Unable to prepare program code update.'];
        }

        $sequenceStmt = $this->conn->prepare("
            UPDATE `roll_number_sequences`
            SET `scope_key` = REPLACE(`scope_key`, ?, ?)
            WHERE `institution_id` = ? AND `scope_key` LIKE ?
        ");
        if (!$sequenceStmt) {
            $lookupStmt->close();
            $stmt->close();
            return ['success' => false, 'message' => 'Unable to prepare sequence counter sync.'];
        }

        $this->conn->begin_transaction();
        $updated = 0;
        foreach ($codes as $technologyId => $code) {
            $technologyId = (int)$technologyId;
            if ($technologyId <= 0) {
                continue;
            }

            $code = strtoupper(trim((string)$code));
            if ($code !== '' && !preg_match('/^[A-Z0-9_-]{1,20}$/', $code)) {
                $this->conn->rollback();
                $lookupStmt->close();
                $stmt->close();
                $sequenceStmt->close();
                return ['success' => false, 'message' => 'Program codes may use letters, numbers, hyphen, or underscore only.'];
            }

            $lookupStmt->bind_param("ii", $technologyId, $this->institutionId);
            $lookupStmt->execute();
            $oldRow = $lookupStmt->get_result()->fetch_assoc();
            if (!$oldRow) {
                continue;
            }

            $dbCode = $code === '' ? null : $code;
            $stmt->bind_param("sii", $dbCode, $technologyId, $this->institutionId);
            if (!$stmt->execute()) {
                $this->conn->rollback();
                $lookupStmt->close();
                $stmt->close();
                $sequenceStmt->close();
                return ['success' => false, 'message' => 'Failed to save one or more program codes.'];
            }

            $oldRawCode = trim((string)($oldRow['code'] ?? ''));
            $oldCodeVariants = array_unique(array_filter([$oldRawCode, strtoupper($oldRawCode)]));
            foreach ($oldCodeVariants as $oldCode) {
                if ($oldCode === '' || $code === '' || $oldCode === $code) {
                    continue;
                }

                $needle = ':' . $oldCode . ':';
                $replacement = ':' . $code . ':';
                $like = '%:' . $oldCode . ':%';
                $sequenceStmt->bind_param("ssis", $needle, $replacement, $this->institutionId, $like);
                if (!$sequenceStmt->execute()) {
                    $this->conn->rollback();
                    $lookupStmt->close();
                    $stmt->close();
                    $sequenceStmt->close();
                    return ['success' => false, 'message' => 'Program code saved, but sequence counters could not be synced.'];
                }
            }
            $updated += $stmt->affected_rows >= 0 ? 1 : 0;
        }
        $auditRecorded = (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => $this->actorUserId,
            'action_code' => 'ROLL_NUMBER_PROGRAM_CODES_UPDATED',
            'module' => 'admission',
            'target_type' => 'technology_codes',
            'target_id' => 'bulk',
            'severity' => 'notice',
            'summary' => 'Roll-number program short codes updated.',
            'metadata' => ['submitted_count' => count($codes), 'updated_count' => $updated],
        ]);
        if (!$auditRecorded) {
            $this->conn->rollback();
            $lookupStmt->close();
            $stmt->close();
            $sequenceStmt->close();
            return ['success' => false, 'message' => 'Program codes were not saved because audit evidence was unavailable.'];
        }
        $this->conn->commit();

        $lookupStmt->close();
        $stmt->close();
        $sequenceStmt->close();

        return ['success' => true, 'message' => "Program short codes saved successfully.", 'updated' => $updated];
    }

    /**
     * Get academic sessions for institution
     */
    public function getAcademicSessions(): array {
        $stmt = $this->conn->prepare("SELECT id, name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    /**
     * Get active sequence status records
     */
    public function getActiveSequences(int $limit = 30): array {
        $stmt = $this->conn->prepare("SELECT s.*, c.name as config_name
                                      FROM roll_number_sequences s
                                      JOIN roll_number_configurations c ON c.id = s.config_id
                                      WHERE s.institution_id = ?
                                      ORDER BY s.updated_at DESC LIMIT ?");
        if (!$stmt) return [];
        $stmt->bind_param("ii", $this->institutionId, $limit);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }
}
