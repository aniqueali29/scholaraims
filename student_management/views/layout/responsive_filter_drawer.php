<?php
/**
 * Shared responsive filter shell.
 * Desktop: renders the supplied controls inline.
 * Mobile/tablet: renders the same controls in a left offcanvas drawer.
 */
if (!function_exists('renderResponsiveFilterDrawer')) {
    function renderResponsiveFilterDrawer(array $config): void
    {
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($config['id'] ?? 'responsiveFilters')) ?: 'responsiveFilters';
        $title = trim((string)($config['title'] ?? 'Filters')) ?: 'Filters';
        $content = (string)($config['content'] ?? '');
        $activeCount = max(0, (int)($config['active_count'] ?? 0));
        ?>
        <button type="button"
                class="sa-filter-drawer-trigger sa-mobile-fab d-lg-none"
                data-bs-toggle="offcanvas"
                data-bs-target="#<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>"
                aria-controls="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>"
                aria-label="Open <?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>"
                title="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>">
            <i class="fas fa-filter" aria-hidden="true"></i>
            <?php if ($activeCount > 0): ?>
                <span class="sa-filter-drawer-count" aria-label="<?= $activeCount ?> active filters"><?= $activeCount ?></span>
            <?php endif; ?>
        </button>

        <aside class="offcanvas-lg offcanvas-start sa-filter-drawer"
               tabindex="-1"
               id="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>"
               aria-labelledby="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>Label">
            <div class="offcanvas-header d-lg-none">
                <h5 class="offcanvas-title" id="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>Label">
                    <i class="fas fa-sliders me-2 text-primary" aria-hidden="true"></i><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>" aria-label="Close"></button>
            </div>
            <div class="offcanvas-body">
                <?= $content ?>
            </div>
        </aside>
        <?php
    }
}

