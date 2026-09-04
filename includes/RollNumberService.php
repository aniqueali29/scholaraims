<?php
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

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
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
        $formatTemplate = trim($data['format_template'] ?? '{YEAR_2}-DAE-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}');
        $resetScope = $data['reset_scope'] ?? 'tech_shift_session';
        $seqPadding = max(1, min(6, intval($data['seq_padding'] ?? 1)));
        $startingSeq = max(1, intval($data['starting_seq'] ?? 1));
        $allowManualOverride = !empty($data['allow_manual_override']) ? 1 : 0;
        $isDefault = !empty($data['is_default']) ? 1 : 0;

        $validScopes = ['institution', 'session', 'program_session', 'tech_shift_session'];
        if (!in_array($resetScope, $validScopes, true)) {
            $resetScope = 'tech_shift_session';
        }

        // Basic sanity check on template
        if (empty($formatTemplate) || (stripos($formatTemplate, '{SEQ') === false && stripos($formatTemplate, '{SEQ_PAD') === false)) {
            return ['success' => false, 'message' => 'Template must contain a sequence token such as {SEQ} or {SEQ_PAD3}.'];
        }

        if ($isDefault) {
            $resetStmt = $this->conn->prepare("UPDATE `roll_number_configurations` SET `is_default` = 0 WHERE `institution_id` = ?");
            $resetStmt->bind_param("i", $this->institutionId);
            $resetStmt->execute();
            $resetStmt->close();
        }

        if ($id > 0) {
            $stmt = $this->conn->prepare("UPDATE `roll_number_configurations` SET 
                `name` = ?, `format_template` = ?, `reset_scope` = ?, `seq_padding` = ?, 
                `starting_seq` = ?, `allow_manual_override` = ?, `is_default` = ? 
                WHERE `id` = ? AND `institution_id` = ?");
            $stmt->bind_param("sssiiiiii", $name, $formatTemplate, $resetScope, $seqPadding, $startingSeq, $allowManualOverride, $isDefault, $id, $this->institutionId);
            $success = $stmt->execute();
            $stmt->close();
            return ['success' => $success, 'id' => $id, 'message' => $success ? 'Configuration updated successfully.' : 'Failed to update configuration.'];
        } else {
            $stmt = $this->conn->prepare("INSERT INTO `roll_number_configurations` 
                (`institution_id`, `name`, `format_template`, `reset_scope`, `seq_padding`, `starting_seq`, `allow_manual_override`, `is_default`) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssiiii", $this->institutionId, $name, $formatTemplate, $resetScope, $seqPadding, $startingSeq, $allowManualOverride, $isDefault);
            $success = $stmt->execute();
            $newId = $stmt->insert_id;
            $stmt->close();
            return ['success' => $success, 'id' => $newId, 'message' => $success ? 'Configuration created successfully.' : 'Failed to create configuration.'];
        }
    }

    /**
     * Reset sequence counter for a specific configuration and scope
     */
    public function resetSequence(int $configId, ?string $scopeKey = null): bool {
        if ($scopeKey !== null && $scopeKey !== '') {
            $stmt = $this->conn->prepare("DELETE FROM `roll_number_sequences` WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ?");
            $stmt->bind_param("iis", $this->institutionId, $configId, $scopeKey);
        } else {
            $stmt = $this->conn->prepare("DELETE FROM `roll_number_sequences` WHERE `institution_id` = ? AND `config_id` = ?");
            $stmt->bind_param("ii", $this->institutionId, $configId);
        }
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    }

    /**
     * Resolve technology discipline code from technology_id
     */
    public function resolveTechnologyCode(?int $technologyId): string {
        if (!$technologyId || $technologyId <= 0) {
            return 'GEN';
        }

        $stmt = $this->conn->prepare("SELECT `code`, `name` FROM `technologies` WHERE `id` = ? LIMIT 1");
        $stmt->bind_param("i", $technologyId);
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
    public function extractTokens(array $context): array {
        $sessionId = !empty($context['session_id']) ? intval($context['session_id']) : null;
        $sessionData = $this->resolveSessionYear($sessionId);

        $techId = !empty($context['technology_id']) ? intval($context['technology_id']) : null;
        $techCode = !empty($context['tech_code']) ? strtoupper(trim($context['tech_code'])) : $this->resolveTechnologyCode($techId);

        $programCode = !empty($context['program_code']) ? strtoupper(trim($context['program_code'])) : 'DAE';

        $shiftRaw = strtolower(trim($context['shift'] ?? 'morning'));
        $shiftCode = 'M';
        if (str_starts_with($shiftRaw, 'e')) $shiftCode = 'E';
        elseif (str_starts_with($shiftRaw, 'w')) $shiftCode = 'W';

        $admTypeRaw = strtolower(trim($context['admission_type'] ?? 'regular'));
        $typeCode = 'R';
        if ($admTypeRaw === 'direct_2nd_year' || str_contains($admTypeRaw, 'direct') || str_contains($admTypeRaw, 'lateral')) {
            $typeCode = 'D';
        } elseif ($admTypeRaw === 'transfer') {
            $typeCode = 'T';
        } elseif ($admTypeRaw === 'readmission') {
            $typeCode = 'A';
        }

        $section = strtoupper(trim($context['section'] ?? 'A'));
        $className = trim($context['class_name'] ?? '1st Year');
        $classCode = '1';
        if (str_contains($className, '2') || $typeCode === 'D') {
            $classCode = '2';
        } elseif (str_contains($className, '3')) {
            $classCode = '3';
        }

        return [
            'YEAR_4'       => $sessionData['year_4'],
            'YEAR_2'       => $sessionData['year_2'],
            'SESSION'      => preg_replace('/[^a-zA-Z0-9]/', '', $sessionData['session_name']),
            'PROGRAM_CODE' => $programCode,
            'TECH_CODE'    => $techCode,
            'SHIFT_CODE'   => $shiftCode,
            'TYPE_CODE'    => $typeCode,
            'SECTION'      => $section ?: 'A',
            'CLASS_CODE'   => $classCode
        ];
    }

    /**
     * Preview roll number generation without committing sequence increment
     */
    public function previewRollNumber(string $template, array $sampleContext, int $padding = 1, int $previewSeq = 1): string {
        $tokens = $this->extractTokens($sampleContext);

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

        $result = $template;
        foreach ($tokens as $key => $val) {
            $result = str_ireplace('{' . $key . '}', $val, $result);
        }

        return $result;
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
            // Absolute fallback pattern
            $config = [
                'id' => 0,
                'format_template' => '{YEAR_2}-DAE-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}',
                'reset_scope' => 'tech_shift_session',
                'seq_padding' => 1,
                'starting_seq' => 1,
                'allow_manual_override' => 1
            ];
        }

        $tokens = $this->extractTokens($context);
        $scopeKey = $this->buildScopeKey($config['reset_scope'], $tokens);
        $padding = max(1, intval($config['seq_padding'] ?? 1));
        $startingSeq = max(1, intval($config['starting_seq'] ?? 1));

        $maxAttempts = 15;
        $attempt = 0;
        $assignedSeq = 0;
        $generatedRoll = '';

        while ($attempt < $maxAttempts) {
            $attempt++;

            if ($commitSequence) {
                // High-concurrency atomic counter:
                // Check if scope row exists
                $cId = intval($config['id']);
                $seqStmt = $this->conn->prepare("SELECT `current_seq` FROM `roll_number_sequences` 
                    WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ? FOR UPDATE");
                $seqStmt->bind_param("iis", $this->institutionId, $cId, $scopeKey);
                $seqStmt->execute();
                $seqRow = $seqStmt->get_result()->fetch_assoc();
                $seqStmt->close();

                if ($seqRow) {
                    $nextSeq = intval($seqRow['current_seq']) + 1;
                    $upd = $this->conn->prepare("UPDATE `roll_number_sequences` SET `current_seq` = ? 
                        WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ?");
                    $upd->bind_param("iiis", $nextSeq, $this->institutionId, $cId, $scopeKey);
                    $upd->execute();
                    $upd->close();
                    $assignedSeq = $nextSeq;
                } else {
                    $assignedSeq = $startingSeq;
                    $ins = $this->conn->prepare("INSERT INTO `roll_number_sequences` 
                        (`institution_id`, `config_id`, `scope_key`, `current_seq`) 
                        VALUES (?, ?, ?, ?)");
                    $ins->bind_param("iisi", $this->institutionId, $cId, $scopeKey, $assignedSeq);
                    $ins->execute();
                    $ins->close();
                }
            } else {
                // Read-only next expected sequence
                $cId = intval($config['id']);
                $seqStmt = $this->conn->prepare("SELECT `current_seq` FROM `roll_number_sequences` 
                    WHERE `institution_id` = ? AND `config_id` = ? AND `scope_key` = ?");
                $seqStmt->bind_param("iis", $this->institutionId, $cId, $scopeKey);
                $seqStmt->execute();
                $seqRow = $seqStmt->get_result()->fetch_assoc();
                $seqStmt->close();
                $assignedSeq = $seqRow ? (intval($seqRow['current_seq']) + 1) : $startingSeq;
            }

            // Build roll string
            $seqStr = (string)$assignedSeq;
            $tokens['SEQ']      = $seqStr;
            $tokens['SEQ_PAD2'] = str_pad($seqStr, 2, '0', STR_PAD_LEFT);
            $tokens['SEQ_PAD3'] = str_pad($seqStr, 3, '0', STR_PAD_LEFT);
            $tokens['SEQ_PAD4'] = str_pad($seqStr, 4, '0', STR_PAD_LEFT);
            $tokens['SEQ_PAD5'] = str_pad($seqStr, 5, '0', STR_PAD_LEFT);

            if ($padding > 1) {
                $tokens['SEQ'] = str_pad($seqStr, $padding, '0', STR_PAD_LEFT);
            }

            $candidateRoll = $config['format_template'];
            foreach ($tokens as $k => $v) {
                $candidateRoll = str_ireplace('{' . $k . '}', $v, $candidateRoll);
            }
            $candidateRoll = sanitizeRollNumber($candidateRoll);

            // Verify uniqueness in students table
            if (!rollNumberExists($this->conn, $this->institutionId, $candidateRoll)) {
                $generatedRoll = $candidateRoll;
                break;
            }

            // If collision occurred in uncommitted mode, just increment assignedSeq and loop
            if (!$commitSequence) {
                $startingSeq = $assignedSeq + 1;
            }
        }

        if (empty($generatedRoll)) {
            // Absolute emergency fallback with random entropy
            $generatedRoll = $tokens['YEAR_2'] . '-' . $tokens['PROGRAM_CODE'] . '-' . $tokens['TECH_CODE'] . '-' . $tokens['SHIFT_CODE'] . '-' . $tokens['TYPE_CODE'] . '-' . bin2hex(random_bytes(2));
        }

        // Also generate legacy abbreviated old_roll_no (e.g. 26-ET-45 or 19-MT-II-1)
        $techAbbr = substr($tokens['TECH_CODE'], 0, 2);
        if ($tokens['TYPE_CODE'] === 'D') {
            $oldRollNo = $tokens['YEAR_2'] . '-' . $techAbbr . 'T-II-' . $assignedSeq;
        } else {
            $oldRollNo = $tokens['YEAR_2'] . '-' . $techAbbr . 'T-' . $assignedSeq;
        }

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
}
