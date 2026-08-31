<?php
/**
 * Moves the remaining registration portal uploads under the main uploads directory.
 */
return function($conn) {
    $sourceDir = dirname(__DIR__, 3) . '/registration-portal/uploads';
    $targetDir = dirname(__DIR__, 3) . '/uploads/registration/legacy';

    if (!is_dir($sourceDir)) return true;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) return false;

    $update = $conn->prepare("UPDATE reg_submissions SET payment_proof = ? WHERE payment_proof = ?");
    if (!$update) return false;

    foreach (new DirectoryIterator($sourceDir) as $file) {
        if (!$file->isFile()) continue;

        $name = $file->getFilename();
        if ($name[0] === '.') continue;
        $source = $file->getPathname();
        $target = $targetDir . '/' . $name;

        if (is_file($target) && hash_file('sha256', $target) !== hash_file('sha256', $source)) {
            error_log('[MIGRATION_ERROR] Registration portal upload name collision: ' . $name);
            $update->close();
            return false;
        }
        if (!is_file($target) && !copy($source, $target)) {
            $update->close();
            return false;
        }

        $newPath = 'uploads/registration/legacy/' . $name;
        $oldPath = 'registration-portal/uploads/' . $name;
        $update->bind_param('ss', $newPath, $oldPath);
        if (!$update->execute() || !unlink($source)) {
            $update->close();
            return false;
        }
    }

    $update->close();
    return true;
};
