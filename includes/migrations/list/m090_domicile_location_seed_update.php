<?php
/**
 * Migration m090: Add expanded Domicile province/district/town options.
 */
return function(mysqli $conn): bool {
    $tableCheck = $conn->query("SHOW TABLES LIKE 'student_location_options'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return true;
    }

    $institutionIds = [];
    $res = $conn->query("SELECT id FROM institutions");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $institutionIds[] = (int)$row['id'];
        }
    }
    if (!$institutionIds) {
        return true;
    }

    $rows = [
        ['Sindh', 'Karachi Central', 'Liaquatabad'],
        ['Sindh', 'Karachi Central', 'North Nazimabad'],
        ['Sindh', 'Karachi Central', 'Nazimabad'],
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
    ];

    $stmt = $conn->prepare("
        INSERT IGNORE INTO student_location_options (institution_id, province, district, area, is_active)
        VALUES (?, ?, ?, ?, 1)
    ");
    if (!$stmt) {
        throw new RuntimeException('m090 failed preparing location seed insert: ' . $conn->error);
    }

    foreach ($institutionIds as $institutionId) {
        foreach ($rows as $row) {
            [$province, $district, $area] = $row;
            $stmt->bind_param('isss', $institutionId, $province, $district, $area);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('m090 failed inserting location seed: ' . $stmt->error);
            }
        }
    }
    $stmt->close();

    return true;
};
