<?php
/** Build a clean upload package for the central License Server controller. */

$root = realpath(__DIR__ . '/..');
$source = $root . DIRECTORY_SEPARATOR . 'license_server';
$outputDir = $root . DIRECTORY_SEPARATOR . 'dist';
$output = $outputDir . DIRECTORY_SEPARATOR . 'scholaraims-license-server-deploy.zip';

if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "ZipArchive is required.\n");
    exit(1);
}
if (!is_dir($source)) {
    fwrite(STDERR, "License server source directory is missing.\n");
    exit(1);
}
if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
    fwrite(STDERR, "Unable to create dist directory.\n");
    exit(1);
}

$excludedNames = ['.env', 'license_server.zip'];
$excludedPrefixes = ['storage/'];
$zip = new ZipArchive();
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Unable to create deployment archive.\n");
    exit(1);
}

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);
$count = 0;
foreach ($iterator as $file) {
    if (!$file->isFile()) {
        continue;
    }
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
    if (in_array(basename($relative), $excludedNames, true)) {
        continue;
    }
    foreach ($excludedPrefixes as $prefix) {
        if (str_starts_with($relative, $prefix)) {
            continue 2;
        }
    }
    $zip->addFile($file->getPathname(), $relative);
    $count++;
}
$zip->close();

echo "Created {$output} with {$count} files.\n";
