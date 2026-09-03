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
 */

require_once __DIR__ . '/../includes/version.php';

$rootDir = realpath(__DIR__ . '/..');
$version = defined('SA_VERSION') ? SA_VERSION : (defined('APP_VERSION') ? APP_VERSION : 'latest');
$isDev = strpos($version, '-dev') !== false;
$distDir = $rootDir . DIRECTORY_SEPARATOR . 'dist';
$zipName = $isDev ? "scholaraims-v{$version}.zip" : "scholaraims-v{$version}-production.zip";
$zipPath = $distDir . DIRECTORY_SEPARATOR . $zipName;
$packageLabel = $isDev ? 'Development build' : 'Production release';

$isForce = in_array('--force', $argv ?? [], true) || in_array('-f', $argv ?? [], true);

if (file_exists($zipPath) && !$isDev && !$isForce) {
    fwrite(STDERR, "Error: Release package {$zipName} already exists.\n");
    fwrite(STDERR, "To rebuild the existing release, pass --force. Otherwise bump SA_VERSION in includes/version.php.\n");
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
    '^\.agents',
    '^\.claude',
    '^\.codex',
    '^\.env$',
    '^\.env\.tmp\.',
    '^config\/license\.key',
    '^config\/backup_recovery\.key',
    '^install\/install\.lock',
    '^license_server',
    '^graphify-out',
    '^documentation',
    '^uploads/(?!\\.htaccess$|\\.gitkeep$)',
    '^registration-portal\/uploads',
    '^storage\/registration_uploads',
    '^storage/backups/(?!\\.htaccess$|\\.gitkeep$)',
    '^storage\/backups\/.*\.slbackup$',
    '^storage\/backups\/.*\.zip$',
    '^storage\/backups\/.*\.sql$',
    '^student_management\/addons\/scholaraims_addon\.json$',
    '^strix_runs',
    '^scratch',
    '^\.semgrepignore',
    '^skills-lock\.json$',
    '^package-lock\.json$',
    '^production\.md$',
    '^(issue|issues|index_issues|session|security|modernization|moderization|walkthrough|implementation_plan|RELEASE_CHECKLIST|AGENTS|POST_OPTIMIZATION_FINAL_AUDIT|features_dashboard|subject|teacher|subject_batch)\.md$',
    '^docs',
    '^dist',
    '^tests',
    '^node_modules',
    '^\.env\.e2e',
    '^playwright-report',
    '^test-results',
    '^tools\/(?!cli_only\.php$|run_database_migrations\.php$|run_email_queue_worker\.php$)',
];

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootDir, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);

$count = 0;
foreach ($files as $file) {
    $filePath = $file->getRealPath();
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

    $zip->addFile($filePath, $normalized);
    $count++;
}

// Ensure .env.example exists in the archive
$envExample = $rootDir . DIRECTORY_SEPARATOR . '.env.example';
if (file_exists($envExample)) {
    $zip->addFile($envExample, '.env.example');
}

if (!$zip->close()) {
    fwrite(STDERR, "Error: Unable to finalize {$zipPath}\n");
    exit(1);
}

$sizeMB = round(filesize($zipPath) / (1024 * 1024), 2);
echo "Successfully packaged {$count} files into {$zipName} ({$sizeMB} MB)\n";
echo "{$packageLabel} ready at: {$zipPath}\n";
