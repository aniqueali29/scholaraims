<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
session_unset();
session_destroy();

$redirect = isset($_GET['redirect']) ? $_GET['redirect'] : null;
header("Location: " . getLoginUrl($redirect));
exit();
?>
