<?php
final class AcademicShiftService {
    private const DEFAULTS = ['Morning' => 'M', 'Evening' => 'E', 'Weekend' => 'W'];

    public static function catalog(mysqli $conn, int $id): array {
        $stmt = $conn->prepare('SELECT academic_shifts FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if (!$row) return [];
        if ($row['academic_shifts'] !== null) {
            return json_decode($row['academic_shifts'], true, 512, JSON_THROW_ON_ERROR);
        }
        // Preserve any legacy institution-specific codes until the first explicit save.
        $stmt = $conn->prepare('SELECT shift_code_map FROM roll_number_configurations WHERE institution_id = ? ORDER BY is_default DESC, id ASC LIMIT 1');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $codes = json_decode($stmt->get_result()->fetch_assoc()['shift_code_map'] ?? '{}', true);
        $rows = [];
        foreach (self::DEFAULTS as $name => $code) {
            $rows[$name] = ['code' => $codes[strtolower($name)] ?? $code, 'active' => true];
        }
        return $rows;
    }

    public static function names(mysqli $conn, int $id, bool $history = false): array {
        $rows = self::catalog($conn, $id);
        return array_keys($history ? $rows : array_filter($rows, fn($r) => $r['active']));
    }

    /** Pair the SQL fragment with the values to bind at its position. */
    public static function reportGroup(array $names, bool $workflow = false): array {
        $field = $workflow ? 'ranked.admission_shift' : 'ranked.shift';
        if (!$names) return ["'Other / Unmapped'", []];
        $sql = "CASE LOWER(TRIM($field))";
        $params = [];
        foreach ($names as $name) {
            $sql .= ' WHEN ? THEN ?';
            $params[] = strtolower($name);
            $params[] = $name;
        }
        return [$sql . " ELSE 'Other / Unmapped' END", $params];
    }

    public static function reportOptions(mysqli $conn, int $id): array {
        $names = self::names($conn, $id, true);
        return array_combine($names, $names);
    }

    public static function codes(array $rows): array {
        return array_change_key_case(array_map(fn($r) => $r['code'], $rows));
    }

    public static function revision(array $catalog): string {
        return hash('sha256', json_encode($catalog, JSON_THROW_ON_ERROR));
    }

    // Shift names identify historical records. Check under the catalog write lock.
    private static function inUse(mysqli $conn, int $id, string $name, string $code): bool {
        foreach ([
            'students' => ['shift'],
            'student_admissions' => ['shift'],
            'student_admission_status_history' => ['old_shift', 'new_shift'],
            'student_transfer_requests' => ['old_shift', 'new_shift'],
            'attendance_sessions' => ['schedule_shift'],
            'timetables' => ['schedule_shift'],
            'fee_orphan_counter_receipts' => ['shift'],
        ] as $table => $fields) {
            $conditions = implode(' OR ', array_map(fn($field) => "LOWER(TRIM($field)) = LOWER(?)", $fields));
            $stmt = $conn->prepare("SELECT 1 FROM $table WHERE institution_id = ? AND ($conditions) LIMIT 1 FOR UPDATE");
            $params = array_fill(0, count($fields), $name);
            $stmt->bind_param('i' . str_repeat('s', count($fields)), $id, ...$params);
            $stmt->execute();
            if ($stmt->get_result()->fetch_row()) return true;
        }
        $stmt = $conn->prepare("SELECT 1 FROM roll_number_sequences WHERE institution_id = ?
            AND scope_key LIKE '%:%:%:%' AND SUBSTRING_INDEX(SUBSTRING_INDEX(scope_key, ':', 3), ':', -1) = ? LIMIT 1 FOR UPDATE");
        $stmt->bind_param('is', $id, $code);
        $stmt->execute();
        if ($stmt->get_result()->fetch_row()) return true;

        $stmt = $conn->prepare('SELECT shift_template_map, shift_code_map FROM roll_number_configurations WHERE institution_id = ? FOR UPDATE');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        foreach ($stmt->get_result() as $config) {
            foreach ($config as $map) {
                if (!$map) continue;
                $keys = array_change_key_case(json_decode($map, true, 512, JSON_THROW_ON_ERROR));
                if (array_key_exists(strtolower($name), $keys)) return true;
            }
        }
        return false;
    }

    public static function save(mysqli $conn, int $id, array $input, string $actor, string $removed = '', ?string $revision = null): array {
        $error = fn($message) => ['status' => 'error', 'message' => $message];
        $rows = [];
        $names = $codes = [];
        foreach ($input as $item) {
            if (!is_array($item) || !is_string($item['name'] ?? null) || !is_string($item['code'] ?? null)) {
                return $error('Enter a shift name and code.');
            }
            $name = trim($item['name']);
            $code = strtoupper(trim($item['code']));
            if (!preg_match('/^[a-z][a-z0-9 _-]{0,19}$/iD', $name) || in_array(strtolower($name), ['all','constructor','prototype'], true)) {
                return $error('Use a shift name of up to 20 characters starting with a letter. “All” is reserved.');
            }
            if (!preg_match('/^[A-Z0-9_-]{1,20}$/D', $code)) return $error('Enter a code for each shift using letters, digits, hyphens or underscores.');
            if (isset($names[strtolower($name)]) || isset($codes[$code])) return $error('Each shift needs a unique name and code.');
            $names[strtolower($name)] = $codes[$code] = true;
            $rows[$name] = ['code' => $code, 'active' => !empty($item['active'])];
        }
        if (!in_array(true, array_column($rows, 'active'), true)) return $error('Keep at least one shift active.');
        $json = json_encode($rows, JSON_THROW_ON_ERROR);
        if (strlen($json) > 65535) return $error('Too many shifts.');
        $conn->begin_transaction();
        try {
            $lock = $conn->prepare('SELECT id FROM institutions WHERE id = ? FOR UPDATE');
            $lock->bind_param('i', $id);
            $lock->execute();
            if (!$lock->get_result()->fetch_row()) throw new RuntimeException('Institution unavailable.');
            $current = self::catalog($conn, $id);
            $missing = array_keys(array_diff_key($current, $rows));
            if (($revision !== null && $revision !== self::revision($current))
                || $missing !== ($removed === '' ? [] : [$removed]) || ($removed !== '' && $revision === null)) {
                $conn->rollback();
                return $error('Shift list changed. Reload the page and try again.');
            }
            if ($removed !== '' && self::inUse($conn, $id, $removed, $current[$removed]['code'])) {
                $conn->rollback();
                return $error('This shift is linked to records or roll number settings. Deactivate it instead.');
            }
            $stmt = $conn->prepare('UPDATE institutions SET academic_shifts = ? WHERE id = ?');
            $stmt->bind_param('si', $json, $id);
            if (!$stmt->execute()) throw new RuntimeException('Could not save shifts.');
            logAdminAction($conn, $id, $actor, 'MODULE_CONFIG_UPDATE', ($removed ? 'Removed ' . $removed . '. ' : '') . 'Academic shifts updated: ' . implode(', ', array_keys($rows)));
            $conn->commit();
            return ['status' => 'success', 'message' => 'Academic shifts saved.'];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }
}
