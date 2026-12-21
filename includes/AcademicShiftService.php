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

    public static function save(mysqli $conn, int $id, array $input, string $actor): array {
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
            if (!$lock->get_result()->fetch_row() || array_diff_key(self::catalog($conn, $id), $rows)) {
                $conn->rollback();
                return $error('Keep existing shift names for historical records. Disable a shift to retire it.');
            }
            $stmt = $conn->prepare('UPDATE institutions SET academic_shifts = ? WHERE id = ?');
            $stmt->bind_param('si', $json, $id);
            if (!$stmt->execute()) throw new RuntimeException('Could not save shifts.');
            logAdminAction($conn, $id, $actor, 'MODULE_CONFIG_UPDATE', 'Academic shifts updated: ' . implode(', ', array_keys($rows)));
            $conn->commit();
            return ['status' => 'success', 'message' => 'Academic shifts saved.'];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }
}
