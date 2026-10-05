<?php
declare(strict_types=1);

/**
 * Read-only audit of confirmed-admission domicile-city coverage.
 * No execute mode exists: structured alternatives are emitted for manual review only.
 *
 * Usage:
 *   php tools/audit_admission_city_coverage.php --institution-id=1
 *   php tools/audit_admission_city_coverage.php --institution-id=1 --session-id=3 --json
 */
require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionsComparisonService.php';

$optionValue = static function (string $name) use ($argv): ?string {
    $prefix = '--' . $name . '=';
    foreach ($argv as $argument) {
        if (str_starts_with($argument, $prefix)) return substr($argument, strlen($prefix));
    }
    return null;
};
$positiveId = static function (?string $value, string $label, bool $allowZero = false): int {
    $minimum = $allowZero ? 0 : 1;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
    if ($id === false) throw new InvalidArgumentException("{$label} must be a valid numeric identifier.");
    return (int)$id;
};

try {
    $institutionId = $positiveId($optionValue('institution-id'), 'Institution');
    $sessionId = $positiveId($optionValue('session-id') ?? '0', 'Academic session', true);
    $timezoneColumn = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'institutions' AND COLUMN_NAME = 'timezone' LIMIT 1");
    $timezoneSelect = $timezoneColumn && $timezoneColumn->num_rows > 0 ? ', timezone' : ", 'Asia/Karachi' AS timezone";
    $institutionStmt = $conn->prepare('SELECT id, institution_name, active_session_id' . $timezoneSelect . ' FROM institutions WHERE id = ?');
    if (!$institutionStmt) throw new RuntimeException('Unable to prepare institution lookup: ' . $conn->error);
    $institutionStmt->bind_param('i', $institutionId);
    $institutionStmt->execute();
    $institution = $institutionStmt->get_result()->fetch_assoc();
    $institutionStmt->close();
    if (!$institution) throw new InvalidArgumentException('Institution was not found.');

    try {
        $timezone = new DateTimeZone((string)($institution['timezone'] ?: 'Asia/Karachi'));
    } catch (Throwable $e) {
        $timezone = new DateTimeZone('Asia/Karachi');
    }
    $service = new AdmissionsComparisonService($conn, $institutionId, (int)$institution['active_session_id'], $timezone);
    $audit = $service->auditCityCoverage(['session_id' => $sessionId]);
    $audit['institution_name'] = (string)$institution['institution_name'];

    if (in_array('--json', $argv, true)) {
        echo json_encode($audit, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    }

    echo "Admission city coverage audit (read-only)\n";
    echo "Institution: {$audit['institution_name']} (#{$institutionId})\n";
    echo "Canonical city source: {$audit['city_source']}\n";
    echo "Policy: {$audit['policy']}\n\n";
    printf("%-12s %-12s %10s %10s %12s %10s\n", 'Session', 'Cutoff', 'Confirmed', 'Recorded', 'Not Recorded', 'Coverage');
    foreach ($audit['sessions'] as $session) {
        printf(
            "%-12s %-12s %10d %10d %12d %9.2f%%\n",
            $session['session_name'],
            $session['cutoff'],
            $session['confirmed_admissions'],
            $session['city_recorded'],
            $session['not_recorded'],
            $session['coverage_percent']
        );
    }
    echo "\nUnresolved confirmed admissions: {$audit['summary']['not_recorded']}\n";
    echo "Structured clues for manual review: domicile town {$audit['summary']['review_sources']['domicile_town']}, residential city {$audit['summary']['review_sources']['residential_city']}\n";
    echo "No structured clue: {$audit['summary']['review_sources']['none']}\n";
    echo "Write operations: 0\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'City coverage audit failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
