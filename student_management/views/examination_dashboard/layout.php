<?php
defined('APP_SECURE') or define('APP_SECURE', true);
require_once __DIR__ . '/../layout/page_header.php';

$cssVersion = file_exists(__DIR__ . '/../../assets/css/examination_dashboard.css')
    ? filemtime(__DIR__ . '/../../assets/css/examination_dashboard.css')
    : getAssetVersion();
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration &amp; Examinations Dashboard — ScholarAIMS</title>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/examination_dashboard.css?v=<?= $cssVersion ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/examination_dashboard.css?v=<?= $cssVersion ?>">
<?php endif; ?>

<main class="sa-module-page examination-dashboard">
    <?php
    renderPageHeader([
        'icon' => 'ti ti-id-badge-2',
        'title' => 'Registration & Examinations',
        'subtitle' => 'Your workspace shows only the tools assigned to your account.',
    ]);
    ?>

    <section class="exam-overview-grid" aria-label="Access overview">
        <article class="exam-overview-card">
            <span class="exam-overview-icon is-blue"><i class="ti ti-apps"></i></span>
            <span>
                <small>Available Tools</small>
                <strong><?= count($examinationTools) ?></strong>
                <span>Permission-based workspaces</span>
            </span>
        </article>
        <article class="exam-overview-card">
            <span class="exam-overview-icon is-green"><i class="ti ti-users"></i></span>
            <span>
                <small>Student Access</small>
                <strong><?= htmlspecialchars($studentAccess, ENT_QUOTES, 'UTF-8') ?></strong>
                <span>Registration student directory</span>
            </span>
        </article>
        <article class="exam-overview-card">
            <span class="exam-overview-icon is-violet"><i class="ti ti-shield-check"></i></span>
            <span>
                <small>Workspace Split</small>
                <strong><?= $academicToolCount ?> + <?= $printToolCount ?></strong>
                <span>Academic + identity tools</span>
            </span>
        </article>
    </section>

    <section class="exam-workspace-panel" aria-labelledby="examWorkspaceTitle">
        <div class="exam-section-heading">
            <div>
                <span class="exam-section-kicker">Assigned Access</span>
                <h3 id="examWorkspaceTitle">Your examination workspace</h3>
                <p>Tools not assigned to your account remain hidden.</p>
            </div>
            <span class="exam-access-count"><?= count($examinationTools) ?> enabled</span>
        </div>

        <div class="exam-tool-grid">
            <?php if ($examinationTools === []): ?>
                <div class="exam-empty-state">
                    <i class="ti ti-lock-access"></i>
                    <strong>No examination tools assigned</strong>
                    <span>Your dashboard access is active, but no operational tools have been assigned yet.</span>
                </div>
            <?php endif; ?>
            <?php foreach ($examinationTools as $tool): ?>
                <a class="exam-tool-card is-<?= htmlspecialchars($tool['tone'], ENT_QUOTES, 'UTF-8') ?> js-load-module"
                   href="<?= htmlspecialchars($tool['module'], ENT_QUOTES, 'UTF-8') ?>"
                   data-module="<?= htmlspecialchars($tool['module'], ENT_QUOTES, 'UTF-8') ?>">
                    <span class="exam-tool-icon"><i class="<?= htmlspecialchars($tool['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></span>
                    <span class="exam-tool-content">
                        <span class="exam-tool-topline">
                            <strong><?= htmlspecialchars($tool['label'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <span class="exam-access-badge"><?= htmlspecialchars($tool['access'], ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                        <span><?= htmlspecialchars($tool['description'], ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                    <i class="ti ti-arrow-up-right exam-tool-arrow" aria-hidden="true"></i>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="exam-access-note" aria-label="Dashboard access policy">
        <i class="ti ti-lock-access"></i>
        <div>
            <strong>Examination Dashboard access is assigned separately.</strong>
            <span>The tools shown here still update automatically from this user’s individual examination permissions.</span>
        </div>
    </section>
</main>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>

