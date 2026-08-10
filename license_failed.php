<?php
$query = $_SERVER['QUERY_STRING'] ?? '';
$target = 'student_management/license_failed.php' . ($query !== '' ? '?' . $query : '');
header('Location: ' . $target, true, 302);
exit;
