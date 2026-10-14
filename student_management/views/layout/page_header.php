<?php
/**
 * Shared portal page header.
 */
if (!function_exists('renderPageHeader')) {
    function renderPageHeader(array $config): void {
        $icon = trim((string)($config['icon'] ?? ''));
        $title = (string)($config['title'] ?? '');
        $subtitle = (string)($config['subtitle'] ?? '');
        $meta = (string)($config['meta'] ?? '');
        $actions = (string)($config['actions'] ?? '');
        $breadcrumb = $config['breadcrumb'] ?? [];
        $titleClass = trim((string)($config['title_class'] ?? ''));
        ?>
        <div class="sa-page-header">
            <div class="sa-page-header-main">
                <?php if (!empty($breadcrumb)): ?>
                    <div class="sa-page-breadcrumb">
                        <?php foreach ($breadcrumb as $index => $item): ?>
                            <?php if ($index > 0): ?><span class="sa-page-breadcrumb-sep">/</span><?php endif; ?>
                            <?php if (!empty($item['html'])): ?>
                                <?= $item['html'] ?>
                            <?php else: ?>
                                <span><?= htmlspecialchars((string)($item['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h2 class="head-header sa-page-title <?= htmlspecialchars($titleClass, ENT_QUOTES, 'UTF-8') ?>">
                    <?php if ($icon !== ''): ?>
                        <i class="<?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?> text-primary page-title-icon"></i>
                    <?php endif; ?>
                    <span><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></span>
                </h2>

                <?php if ($meta !== ''): ?>
                    <div class="sa-page-meta"><?= $meta ?></div>
                <?php elseif ($subtitle !== ''): ?>
                    <p class="page-subtitle sa-page-subtitle"><?= htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>

            <?php if ($actions !== ''): ?>
                <div class="sa-page-header-actions">
                    <?= $actions ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
