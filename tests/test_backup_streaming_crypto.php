<?php

$testAppKey = 'SA_' . bin2hex(random_bytes(16));
$testRecoveryKey = 'SA-RK1-' . base64_encode(random_bytes(32));
putenv('APP_KEY=' . $testAppKey);
putenv('BACKUP_RECOVERY_KEY=' . $testRecoveryKey);
$_ENV['APP_KEY'] = $testAppKey;
$_ENV['BACKUP_RECOVERY_KEY'] = $testRecoveryKey;
require_once __DIR__ . '/../includes/BackupEngine.php';

$tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scholaraims_backup_crypto_' . bin2hex(random_bytes(6));
if (!mkdir($tempDir, 0700, true) && !is_dir($tempDir)) {
    throw new RuntimeException('Unable to create test directory.');
}
$plain = $tempDir . DIRECTORY_SEPARATOR . 'plain.zip';
$encrypted = $tempDir . DIRECTORY_SEPARATOR . 'archive.slbackup';
$decrypted = $tempDir . DIRECTORY_SEPARATOR . 'restored.zip';
$exitCode = 1;

try {
    $content = random_bytes((2 * 1024 * 1024) + 37);
    file_put_contents($plain, $content, LOCK_EX);

    $encrypt = new ReflectionMethod(BackupEngine::class, 'encryptArchive');
    $encrypt->setAccessible(true);
    $encrypt->invoke(null, $plain, $encrypted);

    $decrypt = new ReflectionMethod(BackupEngine::class, 'decryptArchiveFile');
    $decrypt->setAccessible(true);
    $decrypt->invoke(null, $encrypted, $decrypted);

    $checks = [
        'Encrypted archive exists' => is_file($encrypted) && filesize($encrypted) > filesize($plain),
        'SA_ENC_V1 header is present' => file_get_contents($encrypted, false, null, 0, 9) === 'SA_ENC_V1',
        'Streaming round trip preserves bytes' => hash_file('sha256', $plain) === hash_file('sha256', $decrypted),
    ];

    $failed = 0;
    foreach ($checks as $label => $passed) {
        echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
        if (!$passed) $failed++;
    }
    $exitCode = $failed === 0 ? 0 : 1;
} finally {
    foreach ([$plain, $encrypted, $decrypted] as $file) {
        if (is_file($file)) @unlink($file);
    }
    @rmdir($tempDir);
}
exit($exitCode);
