<?php
defined('APP_SECURE') || define('APP_SECURE', true);
require_once __DIR__ . '/../layout/page_header.php';

$alumniCssFile = __DIR__ . '/../../assets/css/alumni.css';
$alumniJsFile = __DIR__ . '/../../assets/js/alumni.js';
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
<link rel="stylesheet" href="assets/css/alumni.css?v=<?= file_exists($alumniCssFile) ? filemtime($alumniCssFile) : getAssetVersion() ?>">

<div class="sa-module-page alumni-page" id="alumniPage">
    <?php ob_start(); ?>
        <div class="btn-group alumni-layout-toggle shadow-sm" role="group" aria-label="Alumni layout">
            <button type="button" class="btn btn-outline-primary active" data-alumni-layout="card" aria-pressed="true" title="Card view">
                <i class="fas fa-border-all"></i><span class="d-none d-xl-inline ms-2">Cards</span>
            </button>
            <button type="button" class="btn btn-outline-primary" data-alumni-layout="list" aria-pressed="false" title="Table view">
                <i class="fas fa-list"></i><span class="d-none d-xl-inline ms-2">Table</span>
            </button>
        </div>
        <div class="dropdown">
            <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 dropdown-toggle shadow-sm" type="button" data-bs-toggle="dropdown">
                <i class="fas fa-file-export me-2"></i>Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2">
                <li><button type="button" class="dropdown-item py-2" data-alumni-export="pdf"><i class="fas fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                <li><button type="button" class="dropdown-item py-2" data-alumni-export="csv"><i class="fas fa-file-csv me-2 text-success"></i>CSV</button></li>
            </ul>
        </div>
    <?php
    $alumniHeaderActions = ob_get_clean();
    renderPageHeader([
        'icon' => 'fas fa-user-graduate',
        'title' => 'Alumni Directory',
        'subtitle' => 'Completed awards, direct-entry graduates, and re-admitted alumni',
        'actions' => $alumniHeaderActions,
    ]);
    ?>

    <section class="alumni-kpis" aria-label="Alumni summary">
        <article class="alumni-kpi-card"><span class="alumni-kpi-icon is-blue"><i class="fas fa-graduation-cap"></i></span><div><span>Completed awards</span><strong><?= number_format($directory['kpis']['total']) ?></strong></div></article>
        <article class="alumni-kpi-card"><span class="alumni-kpi-icon is-violet"><i class="fas fa-route"></i></span><div><span>Direct entry</span><strong><?= number_format($directory['kpis']['direct_entry']) ?></strong></div></article>
        <article class="alumni-kpi-card"><span class="alumni-kpi-icon is-green"><i class="fas fa-user-check"></i></span><div><span>Currently re-admitted</span><strong><?= number_format($directory['kpis']['readmitted']) ?></strong></div></article>
        <article class="alumni-kpi-card<?= $directory['kpis']['needs_review'] ? ' needs-review' : '' ?>"><span class="alumni-kpi-icon is-amber"><i class="fas fa-clipboard-check"></i></span><div><span>Needs review</span><strong><?= number_format($directory['kpis']['needs_review']) ?></strong></div></article>
    </section>

    <?php include __DIR__ . '/filters.php'; ?>
    <?php include __DIR__ . '/directory.php'; ?>
</div>
<script src="assets/js/alumni.js?v=<?= file_exists($alumniJsFile) ? filemtime($alumniJsFile) : getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>
