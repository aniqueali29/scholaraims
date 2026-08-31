<?php

require_once __DIR__ . '/../license_server/config.php';

$identifier = 'DEV_TEST_RATE_' . bin2hex(random_bytes(8));
$endpoint = 'test_login';
$bucketKey = hash('sha256', $endpoint . "\n" . $identifier);

try {
    $cleanup = $l_conn->prepare('DELETE FROM license_rate_limits WHERE bucket_key = ?');
    $cleanup->bind_param('s', $bucketKey);
    $cleanup->execute();
    $cleanup->close();

    $first = is_rate_limited($l_conn, $identifier, $endpoint, 2);
    $second = is_rate_limited($l_conn, $identifier, $endpoint, 2);
    $third = is_rate_limited($l_conn, $identifier, $endpoint, 2);
    if ($first || $second || !$third) {
        throw new RuntimeException('Atomic rate limit did not allow exactly two requests.');
    }
    echo "License rate-limit check passed.\n";
} finally {
    $cleanup = $l_conn->prepare('DELETE FROM license_rate_limits WHERE bucket_key = ?');
    $cleanup->bind_param('s', $bucketKey);
    $cleanup->execute();
    $cleanup->close();
}
