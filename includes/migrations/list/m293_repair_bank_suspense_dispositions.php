<?php

/** Repair partially applied m289 schemas and rerun its safe provenance backfill. */
return static function (mysqli $conn): bool {
    $repair = require __DIR__ . '/m289_bank_suspense_dispositions.php';
    if (!is_callable($repair) || $repair($conn) !== true) {
        throw new RuntimeException('m293 could not repair the bank-suspense disposition schema.');
    }
    return true;
};
