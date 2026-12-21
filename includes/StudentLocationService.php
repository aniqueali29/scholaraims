<?php
/**
 * StudentLocationService
 * Local admission location master data for Province -> City -> District -> Area.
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
            SELECT id, province, city, district, area, is_active
            FROM student_location_options
            WHERE institution_id = ?
            ORDER BY province ASC, city ASC, district ASC, area ASC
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
            $city = trim((string)$row['city']);
            $district = trim((string)$row['district']);
            $area = trim((string)$row['area']);
            if ($province === '' || $city === '') {
                continue;
            }
            $tree[$province][$city][$district] ??= [];
            if ($area !== '') {
                $tree[$province][$city][$district][] = $area;
            }
        }

        foreach ($tree as $province => $cities) {
            foreach ($cities as $city => $districts) {
                foreach ($districts as $district => $areas) {
                    $tree[$province][$city][$district] = array_values(array_unique($areas));
                }
            }
        }
        return $tree;
    }

    public function create(array $data): array
    {
        $province = substr(trim((string)($data['province'] ?? '')), 0, 100);
        $city = substr(trim((string)($data['city'] ?? '')), 0, 100);
        $district = substr(trim((string)($data['district'] ?? '')), 0, 100);
        $area = substr(trim((string)($data['area'] ?? '')), 0, 150);

        if ($province === '' || $city === '') {
            return ['ok' => false, 'message' => 'Province and city are required. District and area/town are optional.'];
        }

        $stmt = $this->conn->prepare("
            INSERT INTO student_location_options (institution_id, province, city, district, area, is_active)
            VALUES (?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE is_active = 1, updated_at = CURRENT_TIMESTAMP
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Unable to prepare location save.'];
        }
        $stmt->bind_param('issss', $this->institutionId, $province, $city, $district, $area);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            require_once __DIR__ . '/AuditEventService.php';
            (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institutionId,
                'actor_user_id' => (int)($_SESSION['user_id'] ?? 0),
                'action_code' => 'STUDENT_LOCATION_CREATED',
                'module' => 'student',
                'target_type' => 'student_location',
                'target_label' => "{$province} / {$city} / {$area}",
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => "Added student location: {$city}, {$province} ({$area})",
                'details' => "Student location option added: Province={$province}, City={$city}, District={$district}, Area={$area}.",
                'metadata' => ['province' => $province, 'city' => $city, 'district' => $district, 'area' => $area],
            ]);
        }

        return ['ok' => $ok, 'message' => $ok ? 'Location saved.' : 'Unable to save location.'];
    }

    public function update(int $id, array $data): array
    {
        $province = substr(trim((string)($data['province'] ?? '')), 0, 100);
        $city = substr(trim((string)($data['city'] ?? '')), 0, 100);
        $district = substr(trim((string)($data['district'] ?? '')), 0, 100);
        $area = substr(trim((string)($data['area'] ?? '')), 0, 150);
        if ($id <= 0 || $province === '' || $city === '') {
            return ['ok' => false, 'message' => 'Province and city are required. District and area/town are optional.'];
        }

        $stmt = $this->conn->prepare("
            UPDATE student_location_options
            SET province = ?, city = ?, district = ?, area = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND institution_id = ?
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Unable to prepare location update.'];
        }
        $stmt->bind_param('ssssii', $province, $city, $district, $area, $id, $this->institutionId);
        try {
            $ok = $stmt->execute();
        } catch (Throwable $e) {
            $ok = false;
        }
        $stmt->close();
        if ($ok) {
            require_once __DIR__ . '/AuditEventService.php';
            (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institutionId,
                'actor_user_id' => (int)($_SESSION['user_id'] ?? 0),
                'action_code' => 'STUDENT_LOCATION_UPDATED',
                'module' => 'student',
                'target_type' => 'student_location',
                'target_id' => (string)$id,
                'target_label' => "{$province} / {$city} / {$area}",
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => "Updated student location #{$id}: {$city}, {$province}",
                'details' => "Student location #{$id} updated: Province={$province}, City={$city}, District={$district}, Area={$area}.",
                'metadata' => ['location_id' => $id, 'province' => $province, 'city' => $city, 'district' => $district, 'area' => $area],
            ]);
        }
        return ['ok' => $ok, 'message' => $ok ? 'Location updated.' : 'Unable to update location. It may duplicate another row.'];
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
        if ($ok) {
            require_once __DIR__ . '/AuditEventService.php';
            (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institutionId,
                'actor_user_id' => (int)($_SESSION['user_id'] ?? 0),
                'action_code' => 'STUDENT_LOCATION_STATUS_UPDATED',
                'module' => 'student',
                'target_type' => 'student_location',
                'target_id' => (string)$id,
                'target_label' => 'Location #' . $id,
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => "Set location #{$id} status to " . ($active ? 'active' : 'inactive'),
                'details' => "Location #{$id} status updated to " . ($active ? 'active' : 'inactive') . ".",
                'metadata' => ['location_id' => $id, 'is_active' => $active],
            ]);
        }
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
            INSERT IGNORE INTO student_location_options (institution_id, province, city, district, area, is_active)
            VALUES (?, ?, ?, ?, ?, 1)
        ");
        if (!$stmt) {
            return;
        }
        foreach ($defaults as $row) {
            [$province, $city, $district, $area] = $row;
            $stmt->bind_param('issss', $this->institutionId, $province, $city, $district, $area);
            $stmt->execute();
        }
        $stmt->close();
    }

    public static function defaultRows(): array
    {
        $rows = [
            ['Sindh', 'Karachi Central', 'Liaquatabad'],
            ['Sindh', 'Karachi Central', 'Nazimabad'],
            ['Sindh', 'Karachi Central', 'North Nazimabad'],
            ['Sindh', 'Karachi Central', 'Gulberg'],
            ['Sindh', 'Karachi Central', 'New Karachi'],
            ['Sindh', 'Karachi East', 'Gulshan-e-Iqbal'],
            ['Sindh', 'Karachi East', 'Gulzar-e-Hijri'],
            ['Sindh', 'Karachi East', 'Ferozabad'],
            ['Sindh', 'Karachi East', 'Jamshed Quarters'],
            ['Sindh', 'Karachi South', 'Saddar'],
            ['Sindh', 'Karachi South', 'Aram Bagh'],
            ['Sindh', 'Karachi South', 'Civil Lines'],
            ['Sindh', 'Karachi South', 'Lyari'],
            ['Sindh', 'Karachi South', 'Garden'],
            ['Sindh', 'Karachi West', 'Manghopir'],
            ['Sindh', 'Karachi West', 'Orangi Town'],
            ['Sindh', 'Karachi West', 'Mominabad'],
            ['Sindh', 'Korangi', 'Korangi'],
            ['Sindh', 'Korangi', 'Landhi'],
            ['Sindh', 'Korangi', 'Model Colony'],
            ['Sindh', 'Korangi', 'Shah Faisal Town'],
            ['Sindh', 'Malir', 'Airport'],
            ['Sindh', 'Malir', 'Bin Qasim'],
            ['Sindh', 'Malir', 'Ibrahim Hyderi'],
            ['Sindh', 'Malir', 'Murad Memon'],
            ['Sindh', 'Malir', 'Gadap'],
            ['Sindh', 'Malir', 'Shah Mureed'],
            ['Sindh', 'Keamari', 'Baldia'],
            ['Sindh', 'Keamari', 'Harbour'],
            ['Sindh', 'Keamari', 'Mauripur'],
            ['Sindh', 'Hyderabad', 'Hyderabad City'],
            ['Sindh', 'Hyderabad', 'Hyderabad Latifabad'],
            ['Sindh', 'Hyderabad', 'Hyderabad Qasimabad'],
            ['Sindh', 'Hyderabad', 'Hyderabad Rural'],
            ['Sindh', 'Dadu', 'Dadu'],
            ['Sindh', 'Dadu', 'Johi'],
            ['Sindh', 'Dadu', 'Khairpur Nathan Shah'],
            ['Sindh', 'Dadu', 'Mehar'],
            ['Sindh', 'Sukkur', 'Sukkur City'],
            ['Sindh', 'Sukkur', 'New Sukkur'],
            ['Sindh', 'Sukkur', 'Rohri'],
            ['Sindh', 'Sukkur', 'Pano Aqil'],
            ['Sindh', 'Sukkur', 'Salehpat'],
            ['Sindh', 'Larkana', 'Larkana'],
            ['Sindh', 'Larkana', 'Ratodero'],
            ['Sindh', 'Larkana', 'Dokri'],
            ['Sindh', 'Larkana', 'Bakrani'],
            ['Punjab', 'Lahore', 'Lahore City'],
            ['Punjab', 'Lahore', 'Shalimar'],
            ['Punjab', 'Lahore', 'Model Town'],
            ['Punjab', 'Lahore', 'Raiwind'],
            ['Punjab', 'Lahore', 'Cantonment'],
            ['Punjab', 'Faisalabad', 'Faisalabad City'],
            ['Punjab', 'Faisalabad', 'Faisalabad Sadar'],
            ['Punjab', 'Faisalabad', 'Chak Jhumra'],
            ['Punjab', 'Faisalabad', 'Jaranwala'],
            ['Punjab', 'Faisalabad', 'Sammundri'],
            ['Punjab', 'Faisalabad', 'Tandlianwala'],
            ['Punjab', 'Rawalpindi', 'Rawalpindi'],
            ['Punjab', 'Rawalpindi', 'Gujar Khan'],
            ['Punjab', 'Rawalpindi', 'Kahuta'],
            ['Punjab', 'Rawalpindi', 'Kotli Sattian'],
            ['Punjab', 'Rawalpindi', 'Taxila'],
            ['Punjab', 'Rawalpindi', 'Kallar Syedan'],
            ['Balochistan', 'Quetta', 'Satellite Town'],
            ['Khyber Pakhtunkhwa', 'Peshawar', 'Hayatabad'],
            ['Islamabad Capital Territory', 'Islamabad', 'G-8'],
            ['Gilgit-Baltistan', 'Gilgit', 'Gilgit City'],
            ['Azad Jammu and Kashmir', 'Muzaffarabad', 'Muzaffarabad City'],
        ];
        $karachiDistricts = ['Karachi Central', 'Karachi East', 'Karachi South', 'Karachi West', 'Keamari', 'Korangi', 'Malir'];
        return array_map(static function(array $row) use ($karachiDistricts): array {
            [$province, $districtOrCity, $area] = $row;
            return in_array($districtOrCity, $karachiDistricts, true)
                ? [$province, 'Karachi', $districtOrCity, $area]
                : [$province, $districtOrCity, '', $area];
        }, $rows);
    }
}
