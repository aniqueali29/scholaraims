<?php
require_once __DIR__ . '/includes/url_helpers.php';

header('Location: ' . getAppBaseUrl() . 'install/index.php', true, 302);
exit;
