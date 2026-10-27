<?php
require_once __DIR__ . '/includes/EnvLoader.php';

if (!EnvLoader::getEnvPath() || !file_exists(__DIR__ . '/install/install.lock')) {
    header("Location: install/index.php");
    exit();
}

require_once __DIR__ . '/includes/security_headers.php';
include __DIR__ . '/connection/db_config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl());
    exit();
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: " . getAppBaseUrl() . "portal");
} else {
    header("Location: " . getAppBaseUrl() . "dashboard");
}

exit();

?>
