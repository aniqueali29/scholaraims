<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$read = static function (string $path) use ($root): string {
    $contents = file_get_contents($root . '/' . $path);
    if ($contents === false) {
        throw new RuntimeException('Unable to read ' . $path);
    }
    return $contents;
};

$header = $read('student_management/views/settings/backups/backup_header.php');
$cards = $read('student_management/views/settings/backups/backup_cards.php');
$table = $read('student_management/views/settings/backups/backup_table.php');
$modals = $read('student_management/views/settings/backups/backup_modals.php');
$script = $read('student_management/assets/js/system_backups.js');
$styles = $read('student_management/assets/css/system_backups.css');
$backupUi = $header . $cards . $table . $modals . $script;

$assert(!str_contains($backupUi, 'fab fa-') && !preg_match('/\bfa-[23]x\b/', $backupUi), 'Backup UI uses SPA-safe Tabler icons instead of optional Font Awesome classes.');
$assert(str_contains($header, 'backup-header-actions') && !str_contains($header, 'class="d-flex flex-wrap flex-md-nowrap'), 'The backup actions avoid the shared horizontally scrolling header utility.');
$assert(str_contains($header, 'data-bs-display="static"') && str_contains($script, 'initBackupToolsMenuPortal') && str_contains($script, 'document.body.appendChild(menu)'), 'The open Backup Tools menu is portaled outside clipping and stacking parents without competing Popper positioning.');
$assert(str_contains($styles, '.backup-tools-menu.backup-tools-menu-portal') && str_contains($styles, 'z-index: 2050'), 'The portaled Backup Tools menu renders in the foreground.');
$assert(str_contains($table, 'data-label="Archive"') && str_contains($table, 'data-label="Actions"') && str_contains($table, 'data-label="Progress"'), 'Archive and audit cells expose labels for responsive cards.');
$assert(str_contains($styles, '.backup-table tbody tr:not(.backup-empty-row)') && str_contains($styles, 'grid-template-columns: repeat(2, minmax(0, 1fr))'), 'Backup records become two-column cards on mobile.');
$assert(str_contains($styles, '.backup-tabs') && str_contains($styles, 'grid-template-columns: repeat(2, minmax(0, 1fr))'), 'Backup Console navigation is a compact two-tab mobile control.');
$assert(str_contains($cards, 'backup-drive-footer') && str_contains($cards, 'backup-scheduler-footer'), 'Drive and scheduler controls have dedicated responsive layouts.');

exit($failures === 0 ? 0 : 1);
