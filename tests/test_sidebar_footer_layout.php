<?php

$sidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
$styles = file_get_contents(__DIR__ . '/../student_management/assets/css/app_shell.css');

$checks = [
    'profile link has a dedicated layout class' => strpos($sidebar, 'class="sidebar-profile-link js-load-module') !== false,
    'profile link can shrink inside the footer' => preg_match('/\.sidebar-profile-link\s*\{[^}]*min-width:\s*0;[^}]*overflow:\s*hidden;/s', $styles) === 1,
    'user information can shrink and truncate' => preg_match('/\.sidebar-user-info\s*\{[^}]*min-width:\s*0;[^}]*overflow:\s*hidden;/s', $styles) === 1,
    'logout button keeps separation from the name' => preg_match('/\.sidebar-logout-btn\s*\{[^}]*flex-shrink:\s*0;[^}]*margin-left:\s*8px;/s', $styles) === 1,
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}.\n");
        exit(1);
    }
}

echo "Sidebar footer long-name layout check passed.\n";
