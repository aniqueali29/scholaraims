<?php
/**
 * ScholarAIMS - Production Release Packager
 * 
 * Packages the application for production deployment by removing all sensitive
 * development artifacts, logs, notes, and local secrets.
 * 
 * Usage:
 *   php tools/package_release.php
 */

require_once __DIR__ . '/../includes/version.php';

$rootDir = realpath(__DIR__ . '/..');
$version = defined('SA_VERSION') ? SA_VERSION : (defined('APP_VERSION') ? APP_VERSION : 'latest');
$distDir = $rootDir . DIRECTORY_SEPARATOR . 'dist';
$zipName = "scholaraims-v{$version}-production.zip";
$zipPath = $distDir . DIRECTORY_SEPARATOR . $zipName;

if (!is_dir($distDir)) {
    mkdir($distDir, 0755, true);
}

if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "Error: ZipArchive extension is required.\n");
    exit(1);
}

echo "========================================\n";
echo " ScholarAIMS Production Packager\n";
echo " Version: {$version}\n";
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
    '^\.env$',
    '^\.env\.tmp\.',
    '^config\/license\.key',
    '^install\/install\.lock',
    '^license_server',
    '^storage\/backups\/.*\.slbackup$',
    '^storage\/backups\/.*\.zip$',
    '^storage\/backups\/.*\.sql$',
    '^strix_runs',
    '^scratch',
    '^\.semgrepignore',
    '^skills-lock\.json$',
    '^(issue|issues|index_issues|session|security|modernization|moderization|walkthrough|implementation_plan|RELEASE_CHECKLIST)\.md$',
    '^dist',
    '^tools\/(package_release|audit_script_nonces|rotate_app_key|security_route_check|ui_css_consistency_audit|verify_modernization|restore_drill|verify_backup_archive|production_readiness_audit|performance_audit|vendor_assets_downloader)\.php',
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

$zip->close();

$sizeMB = round(filesize($zipPath) / (1024 * 1024), 2);
echo "Successfully packaged {$count} files into {$zipName} ({$sizeMB} MB)\n";
echo "Clean production release ready at: {$zipPath}\n";