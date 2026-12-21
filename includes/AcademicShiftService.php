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

    public static function studentCounts(mysqli $conn, int $id): array {
        $stmt = $conn->prepare('SELECT LOWER(TRIM(shift)) AS shift_name, COUNT(*) AS total
            FROM students WHERE institution_id = ? GROUP BY LOWER(TRIM(shift))');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        return array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'total', 'shift_name');
    }

    // Run under the catalog write lock. The caller rolls back all cleanup on any blocker.
    private static function prepareRemoval(mysqli $conn, int $id, string $name, string $code): ?string {
        foreach ([
            'students' => ['student', 'shift'],
            'student_admissions' => ['admission record', 'shift'],
            'student_admission_status_history' => ['admission history record', 'old_shift', 'new_shift'],
            'student_transfer_requests' => ['transfer request', 'old_shift', 'new_shift'],
            'attendance_sessions' => ['attendance session', 'schedule_shift'],
            'timetables' => ['timetable entry', 'schedule_shift'],
            'fee_orphan_counter_receipts' => ['historical receipt', 'shift'],
        ] as $table => $fields) {
            $label = array_shift($fields);
            $conditions = implode(' OR ', array_map(fn($field) => "LOWER(TRIM($field)) = LOWER(?)", $fields));
            $stmt = $conn->prepare("SELECT COUNT(*) FROM $table WHERE institution_id = ? AND ($conditions) FOR UPDATE");
            $params = array_fill(0, count($fields), $name);
            $stmt->bind_param('i' . str_repeat('s', count($fields)), $id, ...$params);
            $stmt->execute();
            $count = (int)$stmt->get_result()->fetch_row()[0];
            if ($count) {
                if ($count > 1) $label = $label === 'timetable entry' ? 'timetable entries' : $label . 's';
                return "$name is linked to $count $label. Deactivate it instead.";
            }
        }
        $stmt = $conn->prepare("SELECT 1 FROM roll_number_sequences WHERE institution_id = ?
            AND scope_key LIKE '%:%:%:%' AND SUBSTRING_INDEX(SUBSTRING_INDEX(scope_key, ':', 3), ':', -1) = ? LIMIT 1 FOR UPDATE");
        $stmt->bind_param('is', $id, $code);
        $stmt->execute();
        if ($stmt->get_result()->fetch_row()) return "$name has a roll number counter for code $code. Deactivate it instead.";

        $stmt = $conn->prepare('SELECT id, format_template, shift_template_map, shift_code_map
            FROM roll_number_configurations WHERE institution_id = ? ORDER BY id FOR UPDATE');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        // RollNumberService expands the base template and catalog codes into per-shift maps.
        // Remove only those redundant keys. Never drop an override or change another shift.
        $defaults = array_change_key_case(self::DEFAULTS);
        foreach ($stmt->get_result() as $config) {
            $configId = (int)$config['id'];
            foreach (['shift_template_map' => 'template', 'shift_code_map' => 'code'] as $column => $label) {
                $raw = $config[$column];
                if ($raw === null || trim($raw) === '') continue;
                $map = json_decode($raw, true);
                if (!is_array($map)) return "Roll number configuration #$configId has an invalid shift $label map.";
                $changed = false;
                foreach ($map as $key => $value) {
                    if (strcasecmp(trim((string)$key), $name) !== 0) continue;
                    $base = $label === 'template' ? $config['format_template'] : ($defaults[strtolower($name)] ?? $code);
                    if (!is_string($value) || (trim($value) !== '' && trim($value) !== trim($base))) {
                        return "$name has a custom shift $label in roll number configuration #$configId. Deactivate it instead.";
                    }
                    unset($map[$key]);
                    $changed = true;
                }
                if (!$changed) continue;
                $json = json_encode((object)$map, JSON_THROW_ON_ERROR);
                $update = $conn->prepare("UPDATE roll_number_configurations SET $column = ? WHERE institution_id = ? AND id = ?");
                $update->bind_param('sii', $json, $id, $configId);
                if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('Shift cleanup failed.');
            }
        }
        return null;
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
            if ($removed !== '') {
                $reason = self::prepareRemoval($conn, $id, $removed, $current[$removed]['code']);
                if ($reason !== null) {
                    $conn->rollback();
                    return $error($reason);
                }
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
