<?php
/**
 * ScholarAIMS - Unified Document & Data Preview Presentation Layout Shell
 * High-aesthetic workbench interface inspired by Google Drive & Notion document viewers.
 */

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', '');
}
$previewAssetBase = (function_exists('getAppBaseUrl') ? getAppBaseUrl() : '/') . 'student_management/';
$previewAssetBaseEsc = htmlspecialchars($previewAssetBase, ENT_QUOTES, 'UTF-8');
$previewCssFile = __DIR__ . '/../../assets/css/document_preview.css';
$previewCssVersion = getAssetVersion() . '_' . (file_exists($previewCssFile) ? filemtime($previewCssFile) : '1');
$previewJsFile = __DIR__ . '/../../assets/js/document_preview.js';
$previewJsVersion = getAssetVersion() . '_' . (file_exists($previewJsFile) ? filemtime($previewJsFile) : '1');
$previewSourceClass = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($previewData['source'] ?? '')));
$previewColumnCount = count($doc_type === 'pdf' ? ($pdf_columns ?? $columns) : $columns);
$previewColumnLayoutClass = $previewColumnCount > 12 ? ' preview-columns-wide' : '';
$previewColumnLayoutClass .= $previewColumnCount > 18 ? ' preview-columns-ultra-wide' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if (!empty($_SESSION['user_id']) && empty($_SESSION['impersonation']) && empty($_SESSION['is_demo']) && ($_SESSION['role'] ?? 'student') !== 'student'): ?>
    <script nonce="<?= CSP_NONCE ?>">
        try {
            const theme = localStorage.getItem('sa.workspace.<?= (int)$_SESSION['institution_id'] ?>.<?= (int)$_SESSION['user_id'] ?>.theme');
            if (theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches))
                document.documentElement.dataset.workspaceTheme = 'dark';
        } catch {}
    </script>
    <?php endif; ?>
    <title><?= htmlspecialchars($doc_title, ENT_QUOTES, 'UTF-8') ?> - Preview - ScholarAIMS</title>
    <?php include __DIR__ . '/../../../includes/favicons.php'; ?>
    <link href="<?= $previewAssetBaseEsc ?>assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= $previewAssetBaseEsc ?>assets/vendors/font-awesome-6/css/all.min.css" rel="stylesheet">
    <link href="<?= $previewAssetBaseEsc ?>assets/css/document_preview.css?v=<?= $previewCssVersion ?>" rel="stylesheet">
</head>
<body class="doc-preview-body preview-source-<?= htmlspecialchars($previewSourceClass, ENT_QUOTES, 'UTF-8') ?><?= $previewColumnLayoutClass ?>">

    <!-- ── Top Document Preview Toolbar ─────────────────────────────── -->
    <header class="preview-toolbar d-flex flex-wrap align-items-center justify-content-between gap-3">
        <!-- Left: Document Identity & Close -->
        <div class="d-flex align-items-center gap-3 preview-title-wrap">
            <button type="button" class="btn-preview-tool" id="btnClosePreview" title="Close Preview Window">
                <i class="fas fa-arrow-left"></i> <span>Close</span>
            </button>
            <div class="border-start border-secondary ps-3 my-1">
                <div class="d-flex align-items-center gap-2">
                    <h1 class="preview-title preview-title-limit text-truncate" title="<?= htmlspecialchars($doc_title, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($doc_title, ENT_QUOTES, 'UTF-8') ?>
                    </h1>
                    <span class="doc-pill <?= $doc_type === 'pdf' ? 'doc-pill-pdf' : 'doc-pill-csv' ?>">
                        <?= $doc_type === 'workbook' ? 'LIVE REPORT' : strtoupper($doc_type) ?>
                    </span>
                </div>
                <div class="preview-meta preview-meta-limit text-truncate">
                    <?= htmlspecialchars($institution_name, ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($doc_subtitle, ENT_QUOTES, 'UTF-8') ?>
                </div>
            </div>
        </div>

        <!-- Center: Zoom & Display Controls (PDF Mode) -->
        <?php if ($doc_type === 'pdf'): ?>
            <div class="d-flex align-items-center gap-1 mx-auto my-1">
                <button type="button" class="btn-preview-tool" id="btnZoomOut" title="Zoom Out (Ctrl -)">
                    <i class="fas fa-minus"></i>
                </button>
                <div class="zoom-badge" id="zoomLevelText" title="Current Zoom">100%</div>
                <button type="button" class="btn-preview-tool" id="btnZoomIn" title="Zoom In (Ctrl +)">
                    <i class="fas fa-plus"></i>
                </button>
                <button type="button" class="btn-preview-tool ms-1" id="btnZoomReset" title="Reset Zoom">
                    <i class="fas fa-undo"></i>
                </button>
                <button type="button" class="btn-preview-tool" id="btnFitWidth" title="Fit to Page Width">
                    <i class="fas fa-arrows-alt-h"></i> <span>Fit</span>
                </button>
            </div>
        <?php endif; ?>

        <!-- Right: Primary Actions (Print / Download / Fullscreen) -->
        <div class="d-flex align-items-center gap-2 ms-auto">
            <?php if ($doc_type === 'pdf'): ?>
                <button type="button" class="btn-preview-primary" id="btnPrintDoc" title="Print or Save Document">
                    <i class="fas fa-print"></i> <span>Print / Save PDF</span>
                </button>
            <?php endif; ?>

            <button type="button" class="btn-preview-tool" id="btnFullscreen" title="Toggle Fullscreen View">
                <i class="fas fa-expand"></i>
            </button>
        </div>
    </header>

    <!-- ── Main Document Workbench ──────────────────────────────────── -->
    <main class="preview-workbench">
        <?php if ($doc_type === 'pdf'): ?>
            <?php include __DIR__ . '/pdf_canvas.php'; ?>
        <?php elseif ($doc_type === 'workbook'): ?>
            <?php include __DIR__ . '/workbook_grid.php'; ?>
        <?php else: ?>
            <?php include __DIR__ . '/csv_grid.php'; ?>
        <?php endif; ?>
    </main>

    <!-- Script Assets -->
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">
    <script nonce="<?= CSP_NONCE ?>" data-preview="<?= htmlspecialchars($transferPreview ?? '', ENT_QUOTES) ?>" src="<?= $previewAssetBaseEsc ?>assets/js/staff_transfers.js?v=<?= filemtime(__DIR__.'/../../assets/js/staff_transfers.js') ?>"></script>
    <script nonce="<?= CSP_NONCE ?>" src="<?= $previewAssetBaseEsc ?>assets/js/document_preview.js?v=<?= $previewJsVersion ?>"></script>
</body>
</html>
