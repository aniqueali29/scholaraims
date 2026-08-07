<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
session_unset();
session_destroy();

$redirect = isset($_GET['redirect']) ? urlencode($_GET['redirect']) : '';
$location = "login.php";
if (!empty($redirect)) {
    $location .= "?redirect=" . $redirect;
}

header("Location: " . $location);
exit();
?>
