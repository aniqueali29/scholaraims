<?php
require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/AttendanceKioskDeviceService.php';

/** Process due automatic absences for every approved tenant. */
function runAttendanceAutomation(mysqli $conn): array
{
    $lockName = 'scholaraims:attendance-automation';
    $lock = $conn->prepare('SELECT GET_LOCK(?, 0)');
    $lock->bind_param('s', $lockName);
    $lock->execute();
    $acquired = (int)($lock->get_result()->fetch_row()[0] ?? 0) === 1;
    $lock->close();
    if (!$acquired) return ['success' => true, 'skipped' => true, 'tenants' => 0, 'marked' => 0, 'errors' => []];

    $tenants = 0;
    $marked = 0;
    $errors = [];
    try {
        $devices = new AttendanceKioskDeviceService($conn);
        $result = $conn->query("SELECT id, active_session_id FROM institutions WHERE approval_status = 'approved' AND active_session_id > 0 ORDER BY id");
        if (!$result) throw new RuntimeException('Unable to load institutions for attendance automation.');
        while ($institution = $result->fetch_assoc()) {
            $institutionId = (int)$institution['id'];
            $sessionId = (int)$institution['active_session_id'];
            try {
                $service = new AttendanceService($conn, $institutionId, $sessionId, 0);
                $settings = $service->getGlobalAttendanceSettings();
                $tenant = $devices->institutionSettings($institutionId);
                if (!$tenant) throw new RuntimeException('Unable to read attendance settings.');
                $service->syncTimezone($tenant['timezone']);
                $processed = $service->triggerAutomatedAbsents($settings, date('Y-m-d'));
                $marked += is_int($processed) ? $processed : 0;
                $tenants++;
            } catch (Throwable $e) {
                $errors[] = "Institution {$institutionId}: {$e->getMessage()}";
            }
        }
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    } finally {
        $release = $conn->prepare('SELECT RELEASE_LOCK(?)');
        $release->bind_param('s', $lockName);
        $release->execute();
        $release->close();
    }

    return ['success' => !$errors, 'skipped' => false, 'tenants' => $tenants, 'marked' => $marked, 'errors' => $errors];
}

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $outcome = runAttendanceAutomation($conn);
    foreach ($outcome['errors'] as $error) fwrite(STDERR, $error . PHP_EOL);
    echo !empty($outcome['skipped'])
        ? "Attendance automation worker is already active.\n"
        : "Attendance automation: tenants={$outcome['tenants']} marked={$outcome['marked']}\n";
    exit(!empty($outcome['success']) ? 0 : 1);
}
