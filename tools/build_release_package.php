<?php
require_once __DIR__ . '/cli_only.php';
/**
 * ScholarAIMS - Production Release Packager
 * 
 * Packages the application for production deployment by removing all sensitive
 * development artifacts, logs, notes, and local secrets.
 * 
 * Usage:
 *   php tools/build_release_package.php
 *   php tools/build_release_package.php --dev
 */

require_once __DIR__ . '/../includes/version.php';

$rootDir = realpath(__DIR__ . '/..');
$version = defined('SA_VERSION') ? SA_VERSION : (defined('APP_VERSION') ? APP_VERSION : 'latest');
$isDevFlag = in_array('--dev', $argv ?? [], true);
$isDev = $isDevFlag || strpos($version, '-dev') !== false;
$distDir = $rootDir . DIRECTORY_SEPARATOR . 'dist';
$artifactVersion = $isDevFlag && strpos($version, '-dev') === false
    ? $version . '-dev-' . gmdate('Ymd-His')
    : $version;
$zipName = $isDev ? "scholaraims-v{$artifactVersion}.zip" : "scholaraims-v{$version}-production.zip";
$zipPath = $distDir . DIRECTORY_SEPARATOR . $zipName;
$packageLabel = $isDev ? 'Development build' : 'Production release';

$isForce = in_array('--force', $argv ?? [], true) || in_array('-f', $argv ?? [], true);

if (file_exists($zipPath) && !$isForce) {
    fwrite(STDERR, "Error: Release package {$zipName} already exists.\n");
    fwrite(STDERR, "To rebuild this exact artifact, pass --force. Otherwise bump SA_VERSION or use --dev.\n");
    exit(1);
}

if (!is_dir($distDir)) {
    mkdir($distDir, 0755, true);
}

if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "Error: ZipArchive extension is required.\n");
    exit(1);
}

echo "========================================\n";
echo " ScholarAIMS Release Packager\n";
echo " Version: {$version} ({$packageLabel})\n";
echo " Target:  {$zipPath}\n";
echo "========================================\n\n";

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Error: Unable to create {$zipPath}\n");
    exit(1);
}

// Exclusion rules (Sensitive files, dev notes, license server, local caches)
$excludedPatterns = [
    '^\.git',
    '^\.github',
    '^\.agents',
    '^\.claude',
    '^\.codex',
    '^\.env(?!\.example$)(?:$|\.)',
    '^config\/license\.key',
    '^config\/backup_recovery\.key',
    '^config\/addon_entitlements\.key',
    '^config\/addon_entitlements\/',
    '^install\/install\.lock',
    '^license_server',
    '^Plan and Management of the Project(?:\/|$)',
    '^graphify-out',
    '^documentation',
    '^uploads/(?!\\.htaccess$|\\.gitkeep$)',
    '^registration-portal\/uploads',
    '^backups(?:\/|$)',
    '^(?:outputs|reports)(?:/|$)',
    '^storage/tmp(?:/|$)',
    '^storage\/registration_uploads',
    '^storage\/locks',
    '^storage\/exports(?:\/|$)',
    '^storage\/student_deletion_archives(?:\/|$)',
    '^storage/backups/(?!\\.htaccess$|\\.gitkeep$)',
    '^storage\/backups\/.*\.slbackup$',
    '^storage\/backups\/.*\.zip$',
    '^storage\/backups\/.*\.sql$',
    '^student_management\/addons\/scholaraims_addon\.json$',
    '^strix_runs',
    '^scratch',
    '^playwright(?:\/|$)',
    '\.log$',
    '(?:^|\/)(?:\.DS_Store|Thumbs\.db)$',
    '^\.semgrepignore',
    '^skills-lock\.json$',
    '^package-lock\.json$',
    '^(?!README\.md$).*\.md$',
    '^docs',
    '^dist',
    '^tests',
    '^node_modules',
    '^\.env\.e2e',
    '^tools\/(?!cli_only\.php$|run_database_migrations\.php$|run_email_queue_worker\.php$|reconcile_uncertain_email\.php$|check_email_provider_health\.php$|install_email_queue_scheduler\.ps1$|run_sms_queue_worker\.php$|run_attendance_worker\.php$|run_exam_impact_worker\.php$|run_provisional_expiry_worker\.php$|install_sms_queue_scheduler\.ps1$|install_queue_workers\.sh$)',
];

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootDir, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);

$count = 0;
foreach ($files as $file) {
    $filePath = $file->getRealPath();
    if ($file->isLink() || !$filePath || !str_starts_with($filePath, $rootDir . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Unexpected file outside release tree or symbolic link.');
    }
    $relative = substr($filePath, strlen($rootDir) + 1);
    $normalized = str_replace('\\', '/', $relative);

    $exclude = false;
    foreach ($excludedPatterns as $pattern) {
        if (preg_match("#{$pattern}#i", $normalized)) {
            $exclude = true;
            break;
        }
    }

    if ($exclude) {
        continue;
    }

    if (!$zip->addFile($filePath, $normalized)) {
        throw new RuntimeException("Cannot package {$normalized}");
    }
    $count++;
}

// Ensure .env.example exists in the archive
$envExample = $rootDir . DIRECTORY_SEPARATOR . '.env.example';
if (file_exists($envExample)) {
    $zip->addFile($envExample, '.env.example');
}

foreach (['email_queue', 'sms_queue', 'provisional_expiry', 'attendance', 'exam_impact'] as $worker) {
    if ($zip->locateName("tools/run_{$worker}_worker.php") === false) {
        $zip->unchangeAll();
        $zip->close();
        throw new RuntimeException("Missing required worker: {$worker}");
    }
}
if (!$zip->close()) {
    fwrite(STDERR, "Error: Unable to finalize {$zipPath}\n");
    exit(1);
}

$sizeMB = round(filesize($zipPath) / (1024 * 1024), 2);
echo "Successfully packaged {$count} files into {$zipName} ({$sizeMB} MB)\n";
echo "{$packageLabel} ready at: {$zipPath}\n";
