<?php
/**
 * Remove only the isolated v4.4.0-rc1 installer validation target.
 */

declare(strict_types=1);

$expectedDir = 'C:\xampp\htdocs\scholaraims_release_installer_440rc1';
$expectedDb = 'scholaraims_release_installer_440rc1';

if ($expectedDb !== 'scholaraims_release_installer_440rc1') {
    fwrite(STDERR, "[SAFETY ERROR] Unexpected database target.\n");
    exit(1);
}

if (file_exists($expectedDir)) {
    $resolved = realpath($expectedDir);
    $normalizedExpected = strtolower(str_replace('/', '\\', rtrim($expectedDir, '\\/')));
    $normalizedResolved = $resolved === false ? '' : strtolower(str_replace('/', '\\', rtrim($resolved, '\\/')));
    if ($normalizedResolved !== $normalizedExpected || is_link($expectedDir)) {
        fwrite(STDERR, "[SAFETY ERROR] Installer target resolves outside the expected directory.\n");
        exit(1);
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($resolved, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $path = $item->getPathname();
        if ($item->isLink()) {
            unlink($path);
        } elseif ($item->isDir()) {
            rmdir($path);
        } else {
            unlink($path);
        }
    }
    rmdir($resolved);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('localhost', 'root', '');
$conn->query("DROP DATABASE IF EXISTS `{$expectedDb}`");
$dbEscaped = $conn->real_escape_string($expectedDb);
$remaining = (int)$conn->query(
    "SELECT COUNT(*) AS count FROM information_schema.schemata WHERE schema_name = '{$dbEscaped}'"
)->fetch_assoc()['count'];
$conn->close();

if (file_exists($expectedDir) || $remaining !== 0) {
    fwrite(STDERR, "[FAIL] Isolated installer target cleanup was incomplete.\n");
    exit(1);
}

echo "[PASS] Removed only {$expectedDir} and {$expectedDb}.\n";
