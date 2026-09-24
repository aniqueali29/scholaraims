<?php
/**
 * StudentLocationService
 * Local admission location master data for Province -> District -> Area.
 */

class StudentLocationService
{
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId)
    {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    public function list(): array
    {
        $this->seedDefaultsIfEmpty();
        $stmt = $this->conn->prepare("
            SELECT id, province, district, area, is_active
            FROM student_location_options
            WHERE institution_id = ?
            ORDER BY province ASC, district ASC, area ASC
        ");
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function tree(bool $activeOnly = true): array
    {
        $rows = $this->list();
        $tree = [];
        foreach ($rows as $row) {
            if ($activeOnly && (int)$row['is_active'] !== 1) {
                continue;
            }
            $province = trim((string)$row['province']);
            $district = trim((string)$row['district']);
            $area = trim((string)$row['area']);
            if ($province === '' || $district === '' || $area === '') {
                continue;
            }
            $tree[$province][$district][] = $area;
        }

        foreach ($tree as $province => $districts) {
            foreach ($districts as $district => $areas) {
                $tree[$province][$district] = array_values(array_unique($areas));
            }
        }
        return $tree;
    }

    public function create(array $data): array
    {
        $province = substr(trim((string)($data['province'] ?? '')), 0, 100);
        $district = substr(trim((string)($data['district'] ?? '')), 0, 100);
        $area = substr(trim((string)($data['area'] ?? '')), 0, 150);

        if ($province === '' || $district === '' || $area === '') {
            return ['ok' => false, 'message' => 'Province, district/city, and area/town are required.'];
        }

        $stmt = $this->conn->prepare("
            INSERT INTO student_location_options (institution_id, province, district, area, is_active)
            VALUES (?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE is_active = 1, updated_at = CURRENT_TIMESTAMP
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Unable to prepare location save.'];
        }
        $stmt->bind_param('isss', $this->institutionId, $province, $district, $area);
        $ok = $stmt->execute();
        $stmt->close();

        return ['ok' => $ok, 'message' => $ok ? 'Location saved.' : 'Unable to save location.'];
    }

    public function setActive(int $id, bool $active): bool
    {
        $status = $active ? 1 : 0;
        $stmt = $this->conn->prepare("UPDATE student_location_options SET is_active = ? WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('iii', $status, $id, $this->institutionId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function seedDefaultsIfEmpty(): void
    {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS total FROM student_location_options WHERE institution_id = ?");
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        if ($total > 0) {
            return;
        }

        $defaults = self::defaultRows();
        $stmt = $this->conn->prepare("
            INSERT IGNORE INTO student_location_options (institution_id, province, district, area, is_active)
            VALUES (?, ?, ?, ?, 1)
        ");
        if (!$stmt) {
            return;
        }
        foreach ($defaults as $row) {
            [$province, $district, $area] = $row;
            $stmt->bind_param('isss', $this->institutionId, $province, $district, $area);
            $stmt->execute();
        }
        $stmt->close();
    }

    public static function defaultRows(): array
    {
        return [
            ['Sindh', 'Karachi Central', 'Nazimabad'],
            ['Sindh', 'Karachi Central', 'North Nazimabad'],
            ['Sindh', 'Karachi Central', 'Liaquatabad'],
            ['Sindh', 'Karachi East', 'Gulshan-e-Iqbal'],
            ['Sindh', 'Karachi East', 'Gulistan-e-Jauhar'],
            ['Sindh', 'Karachi South', 'Saddar'],
            ['Sindh', 'Karachi South', 'Clifton'],
            ['Sindh', 'Karachi South', 'Defence'],
            ['Sindh', 'Karachi West', 'Orangi'],
            ['Sindh', 'Korangi', 'Korangi'],
            ['Sindh', 'Korangi', 'Landhi'],
            ['Sindh', 'Malir', 'Malir'],
            ['Sindh', 'Hyderabad', 'Latifabad'],
            ['Sindh', 'Sukkur', 'Sukkur City'],
            ['Punjab', 'Lahore', 'Model Town'],
            ['Punjab', 'Lahore', 'Gulberg'],
            ['Punjab', 'Rawalpindi', 'Saddar'],
            ['Punjab', 'Faisalabad', 'Madina Town'],
            ['Punjab', 'Multan', 'Gulgasht'],
            ['Balochistan', 'Quetta', 'Satellite Town'],
            ['Khyber Pakhtunkhwa', 'Peshawar', 'Hayatabad'],
            ['Islamabad Capital Territory', 'Islamabad', 'G-8'],
            ['Gilgit-Baltistan', 'Gilgit', 'Gilgit City'],
            ['Azad Jammu and Kashmir', 'Muzaffarabad', 'Muzaffarabad City'],
        ];
    }
}
