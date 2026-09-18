<?php
require_once __DIR__ . '/cli_only.php';
/**
 * CLI Tool: Canonicalize Staff Designations
 * Normalizes messy FoxPro/imported staff designations to safe canonical titles.
 *
 * Usage:
 *   php tools/canonicalize_staff_designations.php [--institution_id=<id>]
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DesignationService.php';

echo "========================================\n";
echo " ScholarAIMS Staff Designation Normalizer\n";
echo "========================================\n\n";

if (!isset($conn) || $conn->connect_error) {
    fwrite(STDERR, "Error: Database connection is not available.\n");
    exit(1);
}

$instId = null;
if (isset($argv) && is_array($argv)) {
    foreach ($argv as $arg) {
        if (str_starts_with($arg, '--institution_id=') || str_starts_with($arg, '--inst=') || str_starts_with($arg, '--institution=')) {
            $instId = (int)trim(explode('=', $arg, 2)[1]);
        }
    }
}

$targetDesc = $instId ? "Institution #{$instId}" : "All Institutions";
echo "Running canonical designation cleanup for: {$targetDesc}...\n";

$res = DesignationService::applyCanonicalCleanup($conn, $instId, 'cli_admin');
if ($res['success']) {
    echo "Success: Cleaned {$res['total_cleaned']} title mapping(s), normalized {$res['total_staff_affected']} staff record(s).\n";
    exit(0);
} else {
    fwrite(STDERR, "Error: " . ($res['message'] ?? 'Unknown error') . "\n");
    exit(1);
}
