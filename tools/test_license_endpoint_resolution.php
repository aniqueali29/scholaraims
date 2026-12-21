<?php
require_once __DIR__ . '/cli_only.php';
/**
 * ScholarAIMS - License Endpoint Resolution Architecture Test Suite
 * 
 * Validates strict separation between customer portal and licensing controller,
 * elimination of automatic localhost fallback, URL safety validation, and deterministic resolution.
 */

require_once __DIR__ . '/../includes/license_helper.php';

echo "=================================================================\n";
echo " SCHOLARAIMS LICENSE ENDPOINT RESOLUTION TEST SUITE\n";
echo "=================================================================\n\n";

$passCount = 0;
$failCount = 0;

function runTestCase($name, $closure) {
    global $passCount, $failCount;
    try {
        $result = $closure();
        if ($result === true) {
            echo "[PASS] $name\n";
            $passCount++;
        } else {
            echo "[FAIL] $name - Assertion returned false\n";
            $failCount++;
        }
    } catch (Throwable $e) {
        echo "[FAIL] $name - Exception: " . $e->getMessage() . "\n";
        $failCount++;
    }
}

// Helper to simulate environment and server host
function setupEnv($envVerifyUrl, $envServerUrl, $httpHost) {
    LicenseHelper::resetApiUrl();
    
    // Clear and set environment
    if ($envVerifyUrl !== null) {
        $_ENV['LICENSE_VERIFY_URL'] = $envVerifyUrl;
        $_SERVER['LICENSE_VERIFY_URL'] = $envVerifyUrl;
        putenv("LICENSE_VERIFY_URL=$envVerifyUrl");
    } else {
        $_ENV['LICENSE_VERIFY_URL'] = '';
        $_SERVER['LICENSE_VERIFY_URL'] = '';
        putenv("LICENSE_VERIFY_URL=");
    }

    if ($envServerUrl !== null) {
        $_ENV['LICENSE_SERVER_URL'] = $envServerUrl;
        $_SERVER['LICENSE_SERVER_URL'] = $envServerUrl;
        putenv("LICENSE_SERVER_URL=$envServerUrl");
    } else {
        $_ENV['LICENSE_SERVER_URL'] = '';
        $_SERVER['LICENSE_SERVER_URL'] = '';
        putenv("LICENSE_SERVER_URL=");
    }

    if ($httpHost !== null) {
        $_SERVER['HTTP_HOST'] = $httpHost;
    } else {
        unset($_SERVER['HTTP_HOST']);
    }
}

// CASE 1: No environment override, Portal host: localhost
runTestCase("Case 1: No env override, Portal host = 'localhost' -> https://scholaraims.pro/api/verify-license.php", function() {
    setupEnv(null, null, 'localhost');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === 'https://scholaraims.pro/api/verify-license.php';
});

// CASE 2: No environment override, Portal host: 127.0.0.1
runTestCase("Case 2: No env override, Portal host = '127.0.0.1' -> https://scholaraims.pro/api/verify-license.php", function() {
    setupEnv(null, null, '127.0.0.1');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === 'https://scholaraims.pro/api/verify-license.php';
});

// CASE 3: No environment override, Portal host: school.example.com
runTestCase("Case 3: No env override, Portal host = 'school.example.com' -> https://scholaraims.pro/api/verify-license.php", function() {
    setupEnv(null, null, 'school.example.com');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === 'https://scholaraims.pro/api/verify-license.php';
});

// CASE 4: Explicit LICENSE_VERIFY_URL (Localhost development)
runTestCase("Case 4: Explicit LICENSE_VERIFY_URL=http://localhost/scholaraims/license_server/api/verify-license.php", function() {
    $expected = 'http://localhost/scholaraims/license_server/api/verify-license.php';
    setupEnv($expected, null, 'localhost');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === $expected;
});

// CASE 5a: Explicit valid HTTPS custom testing endpoint (Full path)
runTestCase("Case 5a: Explicit custom HTTPS endpoint (full path)", function() {
    $custom = 'https://custom-licensing.internal:8443/api/verify-license.php';
    setupEnv($custom, null, 'production-school.edu');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === $custom;
});

// CASE 5b: Explicit valid HTTPS custom testing endpoint (Base server URL normalization)
runTestCase("Case 5b: Explicit custom HTTPS base server URL normalization", function() {
    $base = 'https://staging-licensing.test/controller';
    setupEnv($base, null, 'staging-school.edu');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === 'https://staging-licensing.test/controller/api/verify-license.php';
});

// CASE 5c: Fallback alias LICENSE_SERVER_URL
runTestCase("Case 5c: Compatibility alias LICENSE_SERVER_URL used when LICENSE_VERIFY_URL unset", function() {
    setupEnv(null, 'https://fallback-license.internal', 'school.edu');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === 'https://fallback-license.internal/api/verify-license.php';
});

// CASE 6a: Malformed/unsafe URL - Invalid scheme (ftp://)
runTestCase("Case 6a: Malformed scheme ftp:// rejected -> falls back to production default", function() {
    setupEnv('ftp://scholaraims.pro/api/verify-license.php', null, 'localhost');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === 'https://scholaraims.pro/api/verify-license.php';
});

// CASE 6b: Malformed/unsafe URL - javascript: pseudo-protocol
runTestCase("Case 6b: Dangerous scheme javascript: rejected -> falls back to production default", function() {
    setupEnv('javascript:alert(1)', null, 'localhost');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === 'https://scholaraims.pro/api/verify-license.php';
});

// CASE 6c: Malformed/unsafe URL - Not a URL string
runTestCase("Case 6c: Non-URL string 'not_a_valid_url' rejected -> falls back to production default", function() {
    setupEnv('not_a_valid_url', null, '127.0.0.1');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === 'https://scholaraims.pro/api/verify-license.php';
});

// CASE 6d: Malformed/unsafe URL - Missing host
runTestCase("Case 6d: Missing host 'http:///api/verify-license.php' rejected -> falls back to production default", function() {
    setupEnv('http:///api/verify-license.php', null, 'localhost');
    $endpoint = LicenseHelper::getApiUrl();
    return $endpoint === 'https://scholaraims.pro/api/verify-license.php';
});

// CASE 7: validateAndNormalizeUrl helper isolated verification
runTestCase("Case 7: validateAndNormalizeUrl() unit audit", function() {
    $c1 = LicenseHelper::validateAndNormalizeUrl('') === null;
    $c2 = LicenseHelper::validateAndNormalizeUrl('http://') === null;
    $c3 = LicenseHelper::validateAndNormalizeUrl('http://127.0.0.1:8000') === 'http://127.0.0.1:8000/api/verify-license.php';
    $c4 = LicenseHelper::validateAndNormalizeUrl('https://scholaraims.pro/') === 'https://scholaraims.pro/api/verify-license.php';
    $c5 = LicenseHelper::validateAndNormalizeUrl('https://scholaraims.pro/api/verify-license.php') === 'https://scholaraims.pro/api/verify-license.php';
    return $c1 && $c2 && $c3 && $c4 && $c5;
});

echo "\n=================================================================\n";
runTestCase('Signed domain matches controller normalization without changing the installation host', function () {
    $normalize = new ReflectionMethod(LicenseHelper::class, 'verificationDomain');
    foreach (['localhost:34871' => 'localhost', '127.0.0.1:8080' => '127.0.0.1',
              'WWW.School.Example:443' => 'school.example', 'school.example' => 'school.example'] as $host => $expected) {
        $_SERVER['HTTP_HOST'] = $host;
        if ($normalize->invoke(null, LicenseHelper::getHost()) !== $expected || LicenseHelper::getHost() !== $host) {
            return false;
        }
    }
    return true;
});
echo "RESULT: $passCount passed, $failCount failed\n";
echo "=================================================================\n";

// Reset environment at end
setupEnv(null, null, null);
if (file_exists(__DIR__ . '/../.env')) {
    EnvLoader::load(__DIR__ . '/../.env');
}

exit($failCount === 0 ? 0 : 1);
