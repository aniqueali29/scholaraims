<?php
/**
 * LifecycleFeature: Dynamic Schema & Feature Capability Detector
 * 
 * Determines whether the Admission Lifecycle tables are installed in the active database.
 * - When installed (e.g. `scholaraims_lifecycle_test`): activates normalized admission-aware behavior.
 * - When NOT installed (e.g. live `scholaraims` before schema migration): falls back cleanly
 *   to legacy `students`-only behavior with zero SQL errors or runtime interruptions.
 */
class LifecycleFeature {
    private static ?bool $isAvailable = null;
    private static ?string $checkedDatabase = null;

    /**
     * Check if lifecycle schema is present in the connected database.
     * Caches result per database connection.
     */
    public static function isAvailable(mysqli $conn): bool {
        $dbName = null;
        $dbRes = $conn->query("SELECT DATABASE()");
        if ($dbRes && ($row = $dbRes->fetch_row())) {
            $dbName = $row[0];
        }

        if (self::$isAvailable !== null && self::$checkedDatabase === $dbName) {
            return self::$isAvailable;
        }

        self::$checkedDatabase = $dbName;
        if (!$dbName) {
            self::$isAvailable = false;
            return false;
        }

        // Verify all 4 core lifecycle tables exist
        $tables = [
            'student_admissions',
            'student_admission_status_history',
            'student_admission_roll_history',
            'student_admission_refunds'
        ];

        $ph = implode("','", $tables);
        $escapedDb = $conn->real_escape_string($dbName);
        $res = $conn->query("
            SELECT COUNT(*) FROM information_schema.TABLES 
            WHERE TABLE_SCHEMA = '$escapedDb' AND TABLE_NAME IN ('$ph')
        ");
        
        $count = $res ? (int)$res->fetch_row()[0] : 0;
        self::$isAvailable = ($count === 4);
        return self::$isAvailable;
    }

    /**
     * Force-reset cache (useful in test harnesses or immediately after running a migration)
     */
    public static function resetCache(): void {
        self::$isAvailable = null;
        self::$checkedDatabase = null;
    }
}
