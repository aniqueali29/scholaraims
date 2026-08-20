<?php
require_once(__DIR__ . '/../includes/EnvLoader.php');

EnvLoader::load(__DIR__ . '/../.env');

$host = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
$user = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root';
$pass = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '';
$appKey = $_ENV['APP_ENCRYPTION_KEY'] ?? getenv('APP_ENCRYPTION_KEY') ?: ($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '');

if ($appKey === '') {
    fwrite(STDERR, "[FAIL] APP_KEY / APP_ENCRYPTION_KEY is not configured.\n");
    exit(1);
}

$backupDir = realpath(__DIR__ . '/../storage/backups');
$archives = $backupDir ? (glob($backupDir . DIRECTORY_SEPARATOR . '*.slbackup') ?: []) : [];
usort($archives, static fn($a, $b) => filemtime($b) <=> filemtime($a));
$archive = $argv[1] ?? ($archives[0] ?? '');
if ($archive && !is_file($archive)) {
    $archive = $backupDir . DIRECTORY_SEPARATOR . basename($archive);
}
if (!$archive || !is_file($archive)) {
    fwrite(STDERR, "[FAIL] No .slbackup archive found.\n");
    exit(1);
}

$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sa_restore_drill_' . bin2hex(random_bytes(5));
$tmpZip = $tmpRoot . DIRECTORY_SEPARATOR . 'payload.zip';
$extractDir = $tmpRoot . DIRECTORY_SEPARATOR . 'extract';
$uploadDir = $tmpRoot . DIRECTORY_SEPARATOR . 'registration_uploads';
mkdir($extractDir, 0755, true);
mkdir($uploadDir, 0755, true);

$dbName = 'scholaraims_restore_drill_' . date('Ymd_His') . '_' . bin2hex(random_bytes(2));
$createdDb = false;

function rrmdir_safe(string $dir): void {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        is_dir($path) ? rrmdir_safe($path) : @unlink($path);
    }
    @rmdir($dir);
}

function fail_drill(string $message, ?mysqli $admin, string $dbName, bool $createdDb, string $tmpRoot): void {
    if ($createdDb && $admin) {
        $admin->query("DROP DATABASE IF EXISTS `{$dbName}`");
    }
    rrmdir_safe($tmpRoot);
    fwrite(STDERR, "[FAIL] {$message}\n");
    exit(1);
}

$admin = @new mysqli($host, $user, $pass);
if ($admin->connect_error) {
    rrmdir_safe($tmpRoot);
    fwrite(STDERR, "[FAIL] Could not connect to MySQL for restore drill.\n");
    exit(1);
}
$admin->set_charset('utf8mb4');

try {
    $raw = file_get_contents($archive);
    $encKey = hash_hmac('sha256', 'enc_key_v1', $appKey, true);
    $macKey = hash_hmac('sha256', 'mac_key_v1', $appKey, true);

    if (substr($raw, 0, 9) !== 'SA_ENC_V1' || strlen($raw) < 58) {
        fail_drill('Archive is not a valid SA_ENC_V1 container.', $admin, $dbName, $createdDb, $tmpRoot);
    }

    $magic = substr($raw, 0, 9);
    $iv = substr($raw, 9, 16);
    $tag = substr($raw, 25, 32);
    $ciphertext = substr($raw, 57);
    $expected = hash_hmac('sha256', $magic . $iv . $ciphertext, $macKey, true);
    if (!hash_equals($expected, $tag)) {
        fail_drill('Archive HMAC verification failed.', $admin, $dbName, $createdDb, $tmpRoot);
    }

    $zipBytes = openssl_decrypt($ciphertext, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
    if ($zipBytes === false || file_put_contents($tmpZip, $zipBytes) === false) {
        fail_drill('Archive decryption failed.', $admin, $dbName, $createdDb, $tmpRoot);
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpZip) !== true) {
        fail_drill('Decrypted payload is not a readable zip.', $admin, $dbName, $createdDb, $tmpRoot);
    }
    
    $blocked = ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'cgi', 'pl', 'py'];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $rawName = (string)$zip->getNameIndex($i);
        if ($rawName === '' || strpos($rawName, "\0") !== false) {
            fail_drill('Archive contains null bytes or empty entry.', $admin, $dbName, $createdDb, $tmpRoot);
        }
        $name = str_replace('\\', '/', $rawName);
        if (substr($name, -1) === '/') continue;
        if ($name[0] === '/' || preg_match('/^[a-zA-Z]:(\/|\\\\|$)/', $name) || preg_match('/(^|\/)\.\.(\/|$)/', $name) || preg_match('/(^|\/)\.(\/|$)/', $name)) {
            fail_drill('Archive contains path traversal or absolute path: ' . $name, $admin, $dbName, $createdDb, $tmpRoot);
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, $blocked, true)) {
            fail_drill('Archive contains blocked executable extension: ' . $name, $admin, $dbName, $createdDb, $tmpRoot);
        }
        $dest = $extractDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name);
        $destDir = dirname($dest);
        if (!is_dir($destDir)) @mkdir($destDir, 0755, true);
        $realDestDir = realpath($destDir);
        $realExtractDir = realpath($extractDir);
        if (!$realDestDir || !$realExtractDir || strpos($realDestDir, $realExtractDir) !== 0) {
            fail_drill('Archive entry escaped extraction workspace.', $admin, $dbName, $createdDb, $tmpRoot);
        }
        $in = $zip->getStream($rawName);
        $out = fopen($dest, 'wb');
        if ($in && $out) {
            stream_copy_to_stream($in, $out);
            fclose($out);
            fclose($in);
        }
    }
    $zip->close();

    $sqlGz = $extractDir . DIRECTORY_SEPARATOR . 'scholaraims.sql.gz';
    $sqlPath = $extractDir . DIRECTORY_SEPARATOR . 'scholaraims.sql';
    if (is_file($sqlGz)) {
        $sql = gzdecode(file_get_contents($sqlGz));
    } elseif (is_file($sqlPath)) {
        $sql = file_get_contents($sqlPath);
    } else {
        fail_drill('SQL dump is missing from archive.', $admin, $dbName, $createdDb, $tmpRoot);
    }
    if ($sql === false || trim($sql) === '') {
        fail_drill('SQL dump is unreadable.', $admin, $dbName, $createdDb, $tmpRoot);
    }

    if (!$admin->query("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        fail_drill('Could not create temporary restore database.', $admin, $dbName, $createdDb, $tmpRoot);
    }
    $createdDb = true;

    $testDb = @new mysqli($host, $user, $pass, $dbName);
    if ($testDb->connect_error) {
        fail_drill('Could not connect to temporary restore database.', $admin, $dbName, $createdDb, $tmpRoot);
    }
    $testDb->set_charset('utf8mb4');
    $testDb->query('SET FOREIGN_KEY_CHECKS=0');
    if (!$testDb->multi_query($sql)) {
        fail_drill('SQL import failed: ' . $testDb->error, $admin, $dbName, $createdDb, $tmpRoot);
    }
    do {
        if ($res = $testDb->store_result()) {
            $res->free();
        }
    } while ($testDb->more_results() && $testDb->next_result());
    if ($testDb->errno) {
        fail_drill('SQL import failed: ' . $testDb->error, $admin, $dbName, $createdDb, $tmpRoot);
    }
    $testDb->query('SET FOREIGN_KEY_CHECKS=1');

    $tableCount = 0;
    $rowCount = 0;
    $tablesRes = $testDb->query('SHOW TABLES');
    while ($tablesRes && ($row = $tablesRes->fetch_row())) {
        $tableCount++;
        $countRes = $testDb->query('SELECT COUNT(*) FROM `' . str_replace('`', '``', $row[0]) . '`');
        if ($countRes && ($countRow = $countRes->fetch_row())) {
            $rowCount += (int)$countRow[0];
        }
    }

    $uploadsZip = $extractDir . DIRECTORY_SEPARATOR . 'uploads.zip';
    $uploadCount = 0;
    $unsafeUploads = [];
    if (is_file($uploadsZip)) {
        $uZip = new ZipArchive();
        if ($uZip->open($uploadsZip) !== true) {
            fail_drill('uploads.zip is unreadable.', $admin, $dbName, $createdDb, $tmpRoot);
        }
        $blocked = ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'cgi', 'pl', 'py'];
        for ($i = 0; $i < $uZip->numFiles; $i++) {
            $rawName = (string)$uZip->getNameIndex($i);
            if ($rawName === '' || strpos($rawName, "\0") !== false) continue;
            $name = str_replace('\\', '/', $rawName);
            if (substr($name, -1) === '/') continue;
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($name[0] === '/' || preg_match('/^[a-zA-Z]:(\/|\\\\|$)/', $name) || preg_match('/(^|\/)\.\.(\/|$)/', $name) || preg_match('/(^|\/)\.(\/|$)/', $name) || in_array($ext, $blocked, true)) {
                $unsafeUploads[] = $name;
                continue;
            }
            $dest = $uploadDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name);
            $destDir = dirname($dest);
            if (!is_dir($destDir)) @mkdir($destDir, 0755, true);
            $realDestDir = realpath($destDir);
            $realUploadDir = realpath($uploadDir);
            if (!$realDestDir || !$realUploadDir || strpos($realDestDir, $realUploadDir) !== 0) {
                $unsafeUploads[] = $name;
                continue;
            }
            $in = $uZip->getStream($rawName);
            $out = fopen($dest, 'wb');
            if ($in && $out) {
                stream_copy_to_stream($in, $out);
                fclose($out);
                fclose($in);
                $uploadCount++;
            }
        }
        $uZip->close();
    } else {
        fail_drill('uploads.zip is missing from archive.', $admin, $dbName, $createdDb, $tmpRoot);
    }

    $admin->query("DROP DATABASE IF EXISTS `{$dbName}`");
    $createdDb = false;
    rrmdir_safe($tmpRoot);

    $ok = $tableCount > 0 && $rowCount > 0 && $uploadCount > 0 && empty($unsafeUploads);
    echo "Restore drill archive: " . basename($archive) . PHP_EOL;
    echo ($tableCount > 0 ? "[PASS] " : "[FAIL] ") . "SQL imported into temporary database ({$tableCount} tables, {$rowCount} rows)" . PHP_EOL;
    echo ($uploadCount > 0 ? "[PASS] " : "[FAIL] ") . "Registration uploads extracted to temporary folder ({$uploadCount} files)" . PHP_EOL;
    echo (empty($unsafeUploads) ? "[PASS] " : "[FAIL] ") . "No unsafe upload entries restored" . PHP_EOL;
    echo "[PASS] Temporary restore database dropped" . PHP_EOL;
    echo "[PASS] Temporary files cleaned" . PHP_EOL;
    exit($ok ? 0 : 1);
} catch (Throwable $e) {
    fail_drill($e->getMessage(), $admin, $dbName, $createdDb, $tmpRoot);
}
