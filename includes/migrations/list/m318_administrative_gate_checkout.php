<?php

return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM global_attendance LIKE 'checkout_is_administrative'");
    return $column->num_rows > 0 || $conn->query(
        'ALTER TABLE global_attendance ADD checkout_is_administrative TINYINT(1) NOT NULL DEFAULT 0 AFTER checkout_time'
    );
};
