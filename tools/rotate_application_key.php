<?php
require_once __DIR__ . '/cli_only.php';

$root = dirname(__DIR__);
$envPath = $root . '/.env';
$licensePath = $root . '/config/license.key';
$backupDir = $root . '/storage/backups';

if (!is_file($envPath)) {
    fwrite(STDERR, ".env not found\n");
    exit(1);
}

$env = file_get_contents($envPath);
if (!preg_match('/^APP_KEY=(.+)$/m', $env, $m)) {
    fwrite(STDERR, "APP_KEY missing in .env\n");
    exit(1);
}

$oldKey = trim($m[1]);
$newKey = bin2hex(random_bytes(32));

function licenseLocalKey($appKey) {
    return hash('sha256', 'license_local_key_' . $appKey);
}

function decodeLicenseFile($path, $appKey) {
    if (!is_file($path)) return null;
    $storage = json_decode(file_get_contents($path), true);
    if (!$storage || empty($storage['payload']) || empty($storage['signature'])) {
        throw new RuntimeException("Invalid license.key format.");
    }

    $localKey = licenseLocalKey($appKey);
    $expected = hash_hmac('sha256', $storage['payload'], $localKey);
    if (!hash_equals($expected, $storage['signature'])) {
        throw new RuntimeException("license.key signature does not match current APP_KEY.");
    }

    $combined = base64_decode($storage['payload'], true);
    $ivLen = openssl_cipher_iv_length('aes-256-cbc');
    $plain = openssl_decrypt(substr($combined, $ivLen), 'aes-256-cbc', $localKey, 0, substr($combined, 0, $ivLen));
    if ($plain === false) {
        throw new RuntimeException("Unable to decrypt license.key.");
    }

    return json_decode($plain, true);
}

function encodeLicenseFile($path, array $data, $appKey) {
    $localKey = licenseLocalKey($appKey);
    $iv = random_bytes(openssl_cipher_iv_length('aes-256-cbc'));
    $encrypted = openssl_encrypt(json_encode($data), 'aes-256-cbc', $localKey, 0, $iv);
    if ($encrypted === false) {
        throw new RuntimeException("Unable to encrypt license.key.");
    }

    $payload = base64_encode($iv . $encrypted);
    $storage = [
        'payload' => $payload,
        'signature' => hash_hmac('sha256', $payload, $localKey),
        'timestamp' => time(),
    ];
    file_put_contents($path, json_encode($storage));
}

function backupKeys($appKey) {
    return [
        hash_hmac('sha256', 'enc_key_v1', $appKey, true),
        hash_hmac('sha256', 'mac_key_v1', $appKey, true),
    ];
}

function reencryptBackupContent($path, $oldKey, $newKey) {
    $raw = file_get_contents($path);
    $magic = 'SA_ENC_V1';
    $magicLen = strlen($magic);
    if (substr($raw, 0, $magicLen) !== $magic) {
        throw new RuntimeException("Unsupported backup format: " . basename($path));
    }

    // Check if container uses BACKUP_RECOVERY_KEY
    if (strlen($raw) >= 12 && (ord($raw[9]) & 1) === 1) {
        $metaLen = unpack('n', substr($raw, 10, 2))[1] ?? 0;
        $metaJson = substr($raw, 12, $metaLen);
        $meta = json_decode($metaJson, true);
        if (is_array($meta) && ($meta['k'] ?? '') === 'recovery') {
            // Encrypted with separate BACKUP_RECOVERY_KEY; not tied to APP_KEY.
            return null;
        }
    }

    [$oldEncKey, $oldMacKey] = backupKeys($oldKey);
    $iv = substr($raw, $magicLen, 16);
    $tag = substr($raw, $magicLen + 16, 32);
    $ciphertext = substr($raw, $magicLen + 48);
    $expected = hash_hmac('sha256', $magic . $iv . $ciphertext, $oldMacKey, true);
    if (!hash_equals($expected, $tag)) {
        throw new RuntimeException("Backup HMAC mismatch: " . basename($path));
    }

    $plain = openssl_decrypt($ciphertext, 'aes-256-cbc', $oldEncKey, OPENSSL_RAW_DATA, $iv);
    if ($plain === false) {
        throw new RuntimeException("Unable to decrypt backup: " . basename($path));
    }

    [$newEncKey, $newMacKey] = backupKeys($newKey);
    $newIv = random_bytes(16);
    $newCiphertext = openssl_encrypt($plain, 'aes-256-cbc', $newEncKey, OPENSSL_RAW_DATA, $newIv);
    if ($newCiphertext === false) {
        throw new RuntimeException("Unable to encrypt backup: " . basename($path));
    }

    $newTag = hash_hmac('sha256', $magic . $newIv . $newCiphertext, $newMacKey, true);
    return $magic . $newIv . $newTag . $newCiphertext;
}

try {
    $licenseData = decodeLicenseFile($licensePath, $oldKey);

    $backupPayloads = [];
    $skippedRecoveryCount = 0;
    foreach (glob($backupDir . '/*.slbackup') ?: [] as $backupPath) {
        $payload = reencryptBackupContent($backupPath, $oldKey, $newKey);
        if ($payload !== null) {
            $backupPayloads[$backupPath] = $payload;
        } else {
            $skippedRecoveryCount++;
        }
    }

    if ($licenseData !== null) {
        encodeLicenseFile($licensePath, $licenseData, $newKey);
    }
    foreach ($backupPayloads as $backupPath => $payload) {
        file_put_contents($backupPath, $payload);
    }

    $env = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=' . $newKey, $env);
    file_put_contents($envPath, $env);

    echo "APP_KEY rotated. Re-encrypted license.key"
        . (count($backupPayloads) > 0 ? " and " . count($backupPayloads) . " app-keyed backup archive(s)" : "")
        . ($skippedRecoveryCount > 0 ? " ($skippedRecoveryCount recovery-keyed backup archive(s) preserved)" : "")
        . ".\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Rotation failed: " . $e->getMessage() . "\n");
    exit(1);
}
