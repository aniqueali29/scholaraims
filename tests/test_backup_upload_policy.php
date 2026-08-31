<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/BackupService.php';

$archive = tempnam(sys_get_temp_dir(), 'sa-backup-test-');
file_put_contents($archive, "PK\x03\x04test");

try {
    $method = new ReflectionMethod(BackupService::class, 'importUploadedBackupArchive');
    $method->setAccessible(true);
    $result = $method->invoke(null, $conn, [
        'error' => UPLOAD_ERR_OK,
        'name' => 'legacy-backup.zip',
        'tmp_name' => $archive,
        'size' => filesize($archive),
    ]);

    if (($result['success'] ?? true) !== false || !str_contains((string)($result['message'] ?? ''), 'Only encrypted .slbackup')) {
        throw new RuntimeException('Legacy ZIP upload was not rejected by the restore policy.');
    }

    echo "Backup upload policy check passed.\n";
} finally {
    @unlink($archive);
}
