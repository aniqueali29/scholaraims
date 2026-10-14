<?php
/**
 * Moves legacy registration uploads under the main uploads directory.
 */
return function($conn) {
    $sourceDir = dirname(__DIR__, 3) . '/storage/registration_uploads';
    $targetDir = dirname(__DIR__, 3) . '/uploads/registration/legacy';

    if (!is_dir($sourceDir)) {
        return true;
    }
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        error_log('[MIGRATION_ERROR] Could not create consolidated registration upload directory.');
        return false;
    }

    $update = $conn->prepare("UPDATE reg_submissions SET payment_proof = ? WHERE payment_proof = ? OR payment_proof = ?");
    if (!$update) {
        error_log('[MIGRATION_ERROR] Could not prepare registration upload path update: ' . $conn->error);
        return false;
    }

    foreach (new DirectoryIterator($sourceDir) as $file) {
        if (!$file->isFile()) continue;

        $name = $file->getFilename();
        if ($name[0] === '.') continue;
        $source = $file->getPathname();
        $target = $targetDir . '/' . $name;

        if (is_file($target) && hash_file('sha256', $target) !== hash_file('sha256', $source)) {
            error_log('[MIGRATION_ERROR] Registration upload name collision: ' . $name);
            $update->close();
            return false;
        }
        if (!is_file($target) && !copy($source, $target)) {
            error_log('[MIGRATION_ERROR] Could not copy registration upload: ' . $name);
            $update->close();
            return false;
        }

        $newPath = 'uploads/registration/legacy/' . $name;
        $oldPath = 'storage/registration_uploads/' . $name;
        $update->bind_param('sss', $newPath, $oldPath, $name);
        if (!$update->execute()) {
            error_log('[MIGRATION_ERROR] Could not update registration upload path: ' . $update->error);
            $update->close();
            return false;
        }

        if (!unlink($source)) {
            error_log('[MIGRATION_ERROR] Could not remove migrated registration upload: ' . $name);
            $update->close();
            return false;
        }
    }

    $update->close();
    return true;
};
