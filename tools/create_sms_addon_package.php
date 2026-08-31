<?php
require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../includes/EnvLoader.php';

EnvLoader::load(__DIR__ . '/../.env');

$institutionId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($institutionId === false || $institutionId === null) {
    fwrite(STDERR, "Usage: php tools/create_sms_addon_package.php <institution-id>\n");
    exit(1);
}

$secret = (string)(getenv('ADDON_SIGNING_SECRET') ?: ($_ENV['ADDON_SIGNING_SECRET'] ?? ''));
if (strlen($secret) < 32) {
    fwrite(STDERR, "ADDON_SIGNING_SECRET is missing or too short.\n");
    exit(1);
}

$outputDir = dirname(__DIR__) . '/dist';
if (!is_dir($outputDir) && !mkdir($outputDir, 0750, true) && !is_dir($outputDir)) {
    fwrite(STDERR, "Unable to create the dist directory.\n");
    exit(1);
}

$manifest = [
    'module' => 'sms_pro',
    'institution_id' => $institutionId,
    'signature' => hash_hmac('sha256', 'sms_pro|' . $institutionId, $secret),
];
$outputPath = $outputDir . '/scholaraims-sms-pro-addon-' . $institutionId . '.zip';

$zip = new ZipArchive();
if ($zip->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Unable to create the addon package.\n");
    exit(1);
}

if (!$zip->addFromString('scholaraims_addon.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))) {
    $zip->close();
    fwrite(STDERR, "Unable to write the addon manifest.\n");
    exit(1);
}

$zip->close();
echo "Created signed Pro SMS addon package: {$outputPath}\n";
