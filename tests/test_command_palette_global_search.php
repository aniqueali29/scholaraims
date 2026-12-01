<?php

$root = dirname(__DIR__);
$js = (string)file_get_contents($root . '/student_management/assets/js/app_command_palette.js');
$css = (string)file_get_contents($root . '/student_management/assets/css/app_shell.css');
$modal = (string)file_get_contents($root . '/student_management/views/layout/modals/command_palette.php');
$footer = (string)file_get_contents($root . '/student_management/views/layout/app_footer.php');

$checks = [
    'Page search is sourced from the permission-filtered sidebar' => str_contains($js, ".left-sidebar a.sidebar-link[data-module]"),
    'Current-page searchable rows and cards are indexed' => str_contains($js, "'tbody tr', '.list-group-item', '.card'"),
    'Arbitrary visible page text is indexed' => str_contains($js, 'document.createTreeWalker(root, NodeFilter.SHOW_TEXT)'),
    'Existing page filters can receive the global query' => str_contains($js, "dispatchEvent(new Event('input', { bubbles: true }))"),
    'Content results scroll to their source element' => str_contains($js, "scrollIntoView({ block: 'center', behavior: 'smooth' })"),
    'Content hits have visible temporary highlighting' => str_contains($css, '.sa-global-search-hit'),
    'The palette explains its expanded scope' => str_contains($modal, 'Search pages, page content, students, staff, or invoices'),
    'Palette JavaScript cache key changes with the file' => str_contains($footer, "filemtime(__DIR__ . '/../../assets/js/app_command_palette.js')"),
];

$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$passed) $failed++;
}

exit($failed === 0 ? 0 : 1);
