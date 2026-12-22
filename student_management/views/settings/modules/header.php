<?php
/**
 * ScholarAIMS - Module Management Header Partial
 */
if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
    <div class="module-save-actions">
        <span class="module-pending" role="status"></span>
        <button type="button" class="btn btn-primary btn-save-settings" data-module-action="save-all-settings">
            <i class="ti ti-device-floppy"></i> Save changes
        </button>
    </div>
<?php
renderPageHeader([
    'title' => 'Module configuration',
    'subtitle' => 'Choose which modules staff can use and which pages students can open.',
    'actions' => ob_get_clean(),
]);
$moduleTabs = [
    'institution' => ['Institution', 'ti-building', count($all_modules)],
    'portal' => ['Student portal', 'ti-school', count($student_portal_modules)],
    'addons' => ['Add-ons', 'ti-puzzle', null],
];
?>
<div class="nav module-nav" role="tablist" aria-label="Module configuration">
    <?php foreach ($moduleTabs as $tab => [$label, $icon, $count]): ?>
        <button class="nav-link<?= $tab === 'institution' ? ' active' : '' ?>" id="modules-<?= $tab ?>-tab"
                data-bs-toggle="tab" data-bs-target="#modules-<?= $tab ?>" type="button" role="tab"
                aria-controls="modules-<?= $tab ?>" aria-selected="<?= $tab === 'institution' ? 'true' : 'false' ?>">
            <i class="ti <?= $icon ?>" aria-hidden="true"></i><?= $label ?>
            <?php if ($count !== null): ?><span><?= $count ?></span><?php endif; ?>
        </button>
    <?php endforeach; ?>
</div>
