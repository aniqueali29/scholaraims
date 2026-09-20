<?php
require_once __DIR__ . '/cli_only.php';
require_once(__DIR__ . '/../includes/EnvLoader.php');
require_once(__DIR__ . '/../includes/SecurityHelper.php');
require_once(__DIR__ . '/../includes/BackupEngine.php');

EnvLoader::load(__DIR__ . '/../.env');

if (!defined('APP_ENCRYPTION_KEY') || APP_ENCRYPTION_KEY === '') {
    $appKey = $_ENV['APP_ENCRYPTION_KEY'] ?? getenv('APP_ENCRYPTION_KEY') ?: ($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '');
    if ($appKey !== '') {
        define('APP_ENCRYPTION_KEY', $appKey);
    }
}

if (!defined('APP_ENCRYPTION_KEY') || APP_ENCRYPTION_KEY === '') {
    fwrite(STDERR, "[FAIL] APP_KEY / APP_ENCRYPTION_KEY is not configured.\n");
    exit(1);
}

$backupDir = realpath(__DIR__ . '/../storage/backups');
if (!$backupDir) {
    fwrite(STDERR, "[FAIL] storage/backups is missing.\n");
    exit(1);
}

$target = $argv[1] ?? '';
if ($target === '') {
    $files = glob($backupDir . DIRECTORY_SEPARATOR . '*.slbackup') ?: [];
    usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    $target = $files[0] ?? '';
} else {
    $target = $backupDir . DIRECTORY_SEPARATOR . basename($target);
}

if (!$target || !is_file($target)) {
    fwrite(STDERR, "[FAIL] No .slbackup archive found.\n");
    exit(1);
}

$recoveryKey = null;
if (!empty($argv[2])) {
    $bundle = BackupEngine::parseRecoveryKeyText((string)file_get_contents($argv[2]));
    $recoveryKey = $bundle['backup_recovery_key'] ?? trim((string)file_get_contents($argv[2]));
}

$raw = file_get_contents($target);
if (substr($raw, 0, 9) !== 'SA_ENC_V1' || strlen($raw) < 58) {
    fwrite(STDERR, "[FAIL] Archive is not a valid SA_ENC_V1 container.\n");
    exit(1);
}

try {
    $zipBytes = BackupEngine::decryptBackupContainerForVerification($raw, $recoveryKey);
} catch (Throwable $e) {
    fwrite(STDERR, "[FAIL] " . $e->getMessage() . "\n");
    exit(1);
}

if (!class_exists('ZipArchive')) {
    echo "[SKIP] PHP extension 'zip' (ZipArchive) is not loaded in CLI environment.\n";
    exit(0);
}

$tmpZip = tempnam(sys_get_temp_dir(), 'sa_backup_');
file_put_contents($tmpZip, $zipBytes);

$zip = new ZipArchive();
if ($zip->open($tmpZip) !== true) {
    @unlink($tmpZip);
    fwrite(STDERR, "[FAIL] Decrypted payload is not a readable zip.\n");
    exit(1);
}

$entries = [];
$blockedExtensions = ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1'];
$unsafe = [];
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
    $entries[] = $name;
    if ($name === '' || $name[0] === '/' || preg_match('/(^|\/)\.\.(\/|$)/', $name)) {
        $unsafe[] = $name;
    }
}

$hasManifest = in_array('manifest.json', $entries, true);
$hasSql = in_array('scholaraims.sql.gz', $entries, true) || in_array('scholaraims.sql', $entries, true);
$hasUploadsZip = in_array('uploads.zip', $entries, true);
$hasLicenseCache = in_array('config/license.key', $entries, true);

$uploadCount = 0;
$uploadUnsafe = [];
$uploadRoots = [];
if ($hasUploadsZip) {
    $uploadsZipBytes = $zip->getFromName('uploads.zip');
    $tmpUploads = tempnam(sys_get_temp_dir(), 'sa_uploads_');
    file_put_contents($tmpUploads, $uploadsZipBytes);

    $uZip = new ZipArchive();
    if ($uZip->open($tmpUploads) === true) {
        for ($i = 0; $i < $uZip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$uZip->getNameIndex($i));
            if ($name === '' || substr($name, -1) === '/') continue;
            $uploadCount++;
            $uploadRoots[strtok($name, '/')] = true;
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($name[0] === '/' || preg_match('/(^|\/)\.\.(\/|$)/', $name) || in_array($ext, $blockedExtensions, true)) {
                $uploadUnsafe[] = $name;
            }
        }
        $uZip->close();
    } else {
        $uploadUnsafe[] = 'uploads.zip unreadable';
    }
    @unlink($tmpUploads);
}

$zip->close();
@unlink($tmpZip);

$passes = [
    'SA_ENC_V1 container' => true,
    'HMAC verified' => true,
    'Manifest present' => $hasManifest,
    'Database dump present' => $hasSql,
    'Uploads package present' => $hasUploadsZip,
    'License cache present when available' => !is_file(__DIR__ . '/../config/license.key') || $hasLicenseCache,
    'No unsafe master zip paths' => empty($unsafe),
    'No unsafe upload entries' => empty($uploadUnsafe),
];

$ok = !in_array(false, $passes, true);
echo "Backup archive: " . basename($target) . PHP_EOL;
foreach ($passes as $label => $pass) {
    echo ($pass ? "[PASS] " : "[FAIL] ") . $label . PHP_EOL;
}
echo "Master entries: " . count($entries) . PHP_EOL;
echo "Upload entries: " . $uploadCount . PHP_EOL;
echo "Upload roots: " . (!empty($uploadRoots) ? implode(', ', array_keys($uploadRoots)) : 'none') . PHP_EOL;
if (!empty($unsafe)) {
    echo "Unsafe master entries: " . implode(', ', $unsafe) . PHP_EOL;
}
if (!empty($uploadUnsafe)) {
    echo "Unsafe upload entries: " . implode(', ', $uploadUnsafe) . PHP_EOL;
}

exit($ok ? 0 : 1);
