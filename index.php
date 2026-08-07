<?php

if (!file_exists('.env') || !file_exists('install/install.lock')) {
    header("Location: install/index.php");
    exit();
}

require_once 'includes/session_config.php';
include 'connection/db_config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: auth/login.php");
    exit();
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_management/student_portal.php");
} else {
    header("Location: student_management/index.php");
}

exit();

?>