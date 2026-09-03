<?php
require_once __DIR__ . '/cli_only.php';

if (!in_array('--confirm', $argv, true)) {
    fwrite(STDERR, "Usage: php tools/setup_release_test_fixture.php --confirm\n");
    exit(64);
}

$releaseRoot = dirname(__DIR__, 2) . '/scholaraims_release_test';
$envPath = $releaseRoot . '/.env';
if (!is_file($envPath)) {
    fwrite(STDERR, "Release-test environment file was not found.\n");
    exit(1);
}

$env = [];
foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $env[trim($key)] = trim($value);
}

foreach (['DB_HOST', 'DB_NAME', 'DB_USER'] as $required) {
    if (empty($env[$required])) {
        fwrite(STDERR, "Release-test database configuration is incomplete.\n");
        exit(1);
    }
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'] ?? '', $env['DB_NAME']);
    $conn->set_charset('utf8mb4');

    $institution = $conn->query("SELECT id FROM institutions WHERE id = 1 AND approval_status = 'approved' LIMIT 1")->fetch_assoc();
    if (!$institution) {
        $conn->query("INSERT INTO institutions (id, institution_name, institution_code, email, approval_status) VALUES (1, 'ScholarAIMS Release Academy', 'SA-REL-01', 'admin@scholaraims.test', 'approved') ON DUPLICATE KEY UPDATE approval_status = 'approved'");
    }

    $email = 'release_admin@scholaraims.test';
    $password = 'ReleaseAdminPass123!';
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $permissions = 'all';

    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existing) {
        $stmt = $conn->prepare("UPDATE users SET password = ?, role = 'institution_admin', permissions = ?, institution_id = 1, is_verified = 1, blocked = 0, two_factor_enabled = 0 WHERE id = ?");
        $stmt->bind_param('ssi', $hash, $permissions, $existing['id']);
        $stmt->execute();
        $stmt->close();
        echo "Updated release-test administrator fixture.\n";
    } else {
        $name = 'Release Test Administrator';
        $username = 'release_admin';
        $stmt = $conn->prepare("INSERT INTO users (name, slug, email, username, password, role, permissions, institution_id, is_verified, blocked, two_factor_enabled) VALUES (?, ?, ?, ?, ?, 'institution_admin', ?, 1, 1, 0, 0)");
        $stmt->bind_param('ssssss', $name, $username, $email, $username, $hash, $permissions);
        $stmt->execute();
        $stmt->close();
        echo "Created release-test administrator fixture.\n";
    }

    // Provision local testbed license key for release staging verification
    $sourceKey = dirname(__DIR__) . '/config/license.key';
    $targetKey = $releaseRoot . '/config/license.key';
    if (is_file($sourceKey) && !is_file($targetKey)) {
        if (!is_dir(dirname($targetKey))) {
            mkdir(dirname($targetKey), 0755, true);
        }
        copy($sourceKey, $targetKey);
        echo "Provisioned release-test license key fixture.\n";
    }

    // Ensure LICENSE_VERIFY_URL points to local test controller
    $envRaw = file_get_contents($envPath);
    if (!str_contains($envRaw, 'LICENSE_VERIFY_URL=')) {
        file_put_contents($envPath, "\nLICENSE_VERIFY_URL=http://localhost/scholaraims/license_server/api/verify-license.php\n", FILE_APPEND);
        echo "Configured release-test LICENSE_VERIFY_URL override.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Release-test fixture setup failed: {$e->getMessage()}\n");
    exit(1);
}
