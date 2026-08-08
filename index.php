<?php

if (!file_exists('.env') || !file_exists('install/install.lock')) {
    header("Location: install/index.php");
    exit();
}

require_once 'includes/session_config.php';
include 'connection/db_config.php';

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