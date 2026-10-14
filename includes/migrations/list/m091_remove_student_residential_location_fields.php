<?php
/**
 * Migration m091: Remove student residential location fields with safe data archival.
 */
return function(mysqli $conn): bool {
    $columns = ['residential_province', 'residential_city', 'residential_area'];
    $existingColumns = [];

    foreach ($columns as $column) {
        $check = $conn->query("SHOW COLUMNS FROM `students` LIKE '{$column}'");
        if ($check && $check->num_rows > 0) {
            $existingColumns[] = $column;
        }
    }

    if (!empty($existingColumns)) {
        // Safe archival: if any records have non-empty residential location, preserve into address before dropping
        $selectParts = ['id', 'address'];
        $whereParts = [];
        foreach ($existingColumns as $column) {
            $selectParts[] = $column;
            $whereParts[] = "({$column} IS NOT NULL AND {$column} != '')";
        }
        $checkData = $conn->query("SELECT " . implode(', ', $selectParts) . " FROM `students` WHERE " . implode(' OR ', $whereParts));
        if ($checkData && $checkData->num_rows > 0) {
            while ($row = $checkData->fetch_assoc()) {
                $addrParts = array_filter([$row['residential_area'] ?? '', $row['residential_city'] ?? '', $row['residential_province'] ?? '']);
                if (!empty($addrParts)) {
                    $extra = " [Residential: " . implode(', ', $addrParts) . "]";
                    $sId = (int)$row['id'];
                    $currentAddress = (string)($row['address'] ?? '');
                    if (!str_contains($currentAddress, $extra)) {
                        $escaped = $conn->real_escape_string($extra);
                        $conn->query("UPDATE `students` SET `address` = CONCAT(IFNULL(`address`, ''), '{$escaped}') WHERE `id` = {$sId}");
                    }
                }
            }
        }

        foreach ($existingColumns as $column) {
            $check = $conn->query("SHOW COLUMNS FROM `students` LIKE '{$column}'");
            if ($check && $check->num_rows > 0 && !$conn->query("ALTER TABLE `students` DROP COLUMN `{$column}`")) {
                throw new RuntimeException("m091 failed dropping students.{$column}: " . $conn->error);
            }
        }
    }

    return true;
};
