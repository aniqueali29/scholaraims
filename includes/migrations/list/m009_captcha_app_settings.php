<?php
/**
 * m009_captcha_app_settings.php
 * Adds database-managed CAPTCHA settings for client/admin control.
 */
return function($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(50) NOT NULL,
        setting_value TEXT DEFAULT NULL,
        PRIMARY KEY (setting_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        error_log("[MIGRATION_ERROR] Failed to ensure app_settings table: " . $conn->error);
        return false;
    }

    $defaults = [
        'captcha_provider' => 'math',
        'turnstile_site_key' => '',
        'turnstile_secret_key' => '',
    ];

    $stmt = $conn->prepare("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)");
    if (!$stmt) {
        error_log("[MIGRATION_ERROR] Failed to prepare CAPTCHA setting defaults: " . $conn->error);
        return false;
    }

    foreach ($defaults as $key => $value) {
        $stmt->bind_param("ss", $key, $value);
        if (!$stmt->execute()) {
            error_log("[MIGRATION_ERROR] Failed to insert CAPTCHA setting '{$key}': " . $stmt->error);
            $stmt->close();
            return false;
        }
    }

    $stmt->close();
    return true;
};
