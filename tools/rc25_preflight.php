<?php
declare(strict_types=1);

// Standalone operator tool. Never bootstrap the application or load .env.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(2);
}
ini_set('display_errors', '0');
const RC25_HASH = 'b3aaa005ecdd867dd28771c17603728fbe8a10dd3b7426eb87abde5aceface2d';
$mode = $argv[1] ?? '';
if ($argc !== 2 || !in_array($mode, ['--local-test', '--production-read-only'], true)) {
    fwrite(STDERR, "Use --local-test or --production-read-only with private JSON on stdin. No connection attempted.\n");
    exit(2);
}
$local = $mode === '--local-test';
$stage = 'input';
$failures = 0;
function checkRc25(string $label, bool $ok): void
{
    global $failures;
    if (!$ok) {
        ++$failures;
    }
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
}

try {
    $c = json_decode(stream_get_contents(STDIN, 16385), true, 8, JSON_THROW_ON_ERROR);
    $keys = ['archive', 'root', 'database', 'port', 'user', 'password', 'dataDir'];
    if (!is_array($c) || array_diff(array_keys($c), $keys)) {
        throw new InvalidArgumentException();
    }
    foreach ($keys as $key) {
        if ($key === 'port') {
            continue;
        }
        if (!is_string($c[$key] ?? null) || trim($c[$key]) === '' || str_contains($c[$key], "\0")) {
            throw new InvalidArgumentException();
        }
    }
    if (!is_int($c['port'] ?? null) || $c['port'] < 1 || $c['port'] > 65535
        || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $c['database'])
        || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $c['user']) || strtolower($c['user']) === 'root'
        || ($local && ($c['port'] < 1024 || in_array($c['port'], [3306, 3307], true)
            || !preg_match('/^(DEV_TEST|RELEASE_TEST|E2E_TEST)_/', $c['database'])
            || !str_starts_with($c['user'], 'DEV_TEST_')))) {
        throw new InvalidArgumentException();
    }
    foreach (['root', 'archive', 'dataDir'] as $key) {
        $path = str_replace('\\', '/', $c[$key]);
        if (!preg_match('~^(?:[a-zA-Z]:)?/(?!/)~', $path)) {
            throw new InvalidArgumentException();
        }
    }
    $root = realpath($c['root']);
    if (!$root || !is_dir($root) || ($local && !str_starts_with(basename($c['dataDir']), 'DEV_TEST_portal_'))) {
        throw new InvalidArgumentException();
    }
    echo $local ? "RC25 LOCAL TEST\n" : "RC25 PRODUCTION READ-ONLY\n";
    $stage = 'runtime';
    checkRc25('PHP 8.1 or later', PHP_VERSION_ID >= 80100);
    foreach (['mysqli', 'openssl', 'curl', 'zip', 'zlib', 'mbstring', 'fileinfo'] as $ext) {
        checkRc25("PHP $ext", extension_loaded($ext));
    }
    $stage = 'archive';
    checkRc25('Pinned RC25 ZIP SHA-256', is_file($c['archive']) && hash_equals(RC25_HASH, hash_file('sha256', $c['archive'])));
    if ($failures) {
        exit(1);
    }
    $zip = new ZipArchive();
    if ($zip->open($c['archive'], ZipArchive::RDONLY) !== true) {
        throw new RuntimeException();
    }
    $mismatch = 0;
    for ($i = 0; $i < $zip->numFiles; ++$i) {
        $name = $zip->getNameIndex($i);
        $file = $root . '/' . $name;
        if (!is_file($file) || !is_readable($file) || hash_file('sha256', $file) !== hash('sha256', $zip->getFromIndex($i))) {
            ++$mismatch;
        }
    }
    checkRc25('Attendance worker required by queue installer', $zip->locateName('tools/run_attendance_worker.php') !== false);
    $zip->close();
    checkRc25("Extracted payload ($mismatch mismatches)", !$mismatch);
    foreach (['storage', 'storage/backups', 'uploads'] as $dir) {
        checkRc25("$dir writable by CLI account", is_dir("$root/$dir") && is_writable("$root/$dir"));
    }
    checkRc25('Installer locked', is_file("$root/install/install.lock"));
    foreach (['license_server', '.git', 'playwright', 'tests'] as $dir) {
        checkRc25("Excluded directory absent ($dir)", !file_exists("$root/$dir"));
    }
    if ($failures) {
        exit(1);
    }

    $stage = 'database connection';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = mysqli_init();
    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 4);
    $db->real_connect('127.0.0.1', $c['user'], $c['password'], $c['database'], $c['port']);
    unset($c['password']);
    $stage = 'database identity';
    $db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
    $select = static function (string $sql) use ($db): array {
        $statement = $db->prepare($sql);
        $statement->execute();
        return $statement->get_result()->fetch_row() ?? [];
    };
    [$schema, $port, $dir, $version] = $select('SELECT DATABASE(), @@port, @@datadir, VERSION()');
    $normalize = static fn(string $path): string => rtrim(str_replace('\\', '/', $path), '/');
    $match = strcasecmp($schema, $c['database']) === 0 && (int)$port === $c['port']
        && $normalize($dir) === $normalize($c['dataDir']);
    checkRc25('Expected schema, port and data directory', $match);
    if (!$match) {
        $db->rollback();
        exit(1);
    }
    echo 'Database engine ' . preg_replace('/[^a-zA-Z0-9._-]/', '', $version) . PHP_EOL;
    $stage = 'database capabilities';
    checkRc25('InnoDB and utf8mb4', (int)$select("SELECT COUNT(*) FROM information_schema.ENGINES
        WHERE ENGINE='InnoDB' AND SUPPORT IN ('YES','DEFAULT')")[0] === 1
        && $select("SELECT CONVERT('rc24' USING utf8mb4)")[0] === 'rc24');
    checkRc25('Core tables use InnoDB', (int)$select("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN
        ('users','students','fee_invoices','fee_payments','fee_payment_suspense','email_worker_heartbeats','sms_worker_heartbeats')")[0] === 7);
    $type = $select("SELECT COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_payment_suspense' AND COLUMN_NAME='status'")[0] ?? '';
    checkRc25('Migration 343 suspense states', str_starts_with($type, 'enum(')
        && !array_diff(['pending','applied','refunded','credited','rejected'], str_getcsv(substr($type, 5, -1), ',', "'", '')));
    foreach (['email', 'sms'] as $channel) {
        $stage = "$channel heartbeat";
        $row = $select("SELECT TIMESTAMPDIFF(SECOND, heartbeat_at, NOW()), status, COALESCE(last_error,'')=''
            FROM {$channel}_worker_heartbeats WHERE worker_key='{$channel}_queue'");
        checkRc25("$channel worker heartbeat within 120s and no error", $row && $row[0] !== null
            && $row[0] >= 0 && $row[0] <= 120 && in_array($row[1], ['idle','running'], true) && (bool)$row[2]);
    }
    $stage = 'email audit health';
    checkRc25('No recent email audit failures', (bool)($select("SELECT last_audit_failure_at IS NULL
        OR TIMESTAMPDIFF(SECOND, last_audit_failure_at, NOW()) > 300
        FROM email_worker_heartbeats WHERE worker_key='email_queue'")[0] ?? false));
    $db->rollback();
    $db->close();
    echo $failures ? "HOLD\n" : "Automated checks passed. Manual release checks still required.\n";
    exit($failures ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, "[FAIL] Check $stage. Details suppressed to protect credentials.\n");
    exit($stage === 'input' ? 2 : 1);
}
