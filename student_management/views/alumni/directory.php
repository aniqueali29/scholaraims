<?php
$routeLabels = [
    'regular' => 'Regular',
    'direct_2nd_year' => 'Direct 2nd Year',
    'transfer' => 'Transfer',
    'readmission' => 'Re-admission',
    'promotion' => 'Promotion',
];

$pageUrl = static function (int $page): string {
    $query = array_merge($_GET, ['page' => $page]);
    return 'alumni.php?' . http_build_query($query);
};

$paginationPages = [];
if ($directory['totalPages'] > 1) {
    $lastPage = (int)$directory['totalPages'];
    foreach ([1, $directory['page'] - 2, $directory['page'] - 1, $directory['page'], $directory['page'] + 1, $directory['page'] + 2, $lastPage] as $page) {
        if ($page >= 1 && $page <= $lastPage) $paginationPages[$page] = $page;
    }
    ksort($paginationPages);
}
?>
<section class="alumni-directory" aria-labelledby="alumniDirectoryTitle">
    <div class="alumni-directory-heading">
        <div>
            <h2 id="alumniDirectoryTitle">Completed awards</h2>
            <p><?= number_format($directory['total']) ?> matching record<?= $directory['total'] === 1 ? '' : 's' ?></p>
        </div>
        <span class="alumni-result-range">
            <?php if ($directory['total']): ?>Showing <?= number_format($directory['offset'] + 1) ?>–<?= number_format(min($directory['offset'] + count($directory['rows']), $directory['total'])) ?><?php endif; ?>
        </span>
    </div>

    <?php if (!$directory['rows']): ?>
        <div class="alumni-empty">
            <span class="alumni-empty-icon"><i class="fas fa-user-graduate"></i></span>
            <strong>No alumni records found</strong>
            <span>Try clearing one or more filters.</span>
            <a href="alumni.php" data-module="alumni.php" class="btn btn-outline-primary rounded-pill mt-3">Clear filters</a>
        </div>
    <?php else: ?>
        <div class="alumni-results-wrap" id="alumniResultsWrap">
            <div class="alumni-list-header" aria-hidden="true">
                <span>Alumnus</span><span>Program</span><span>Academic path</span><span>Completion</span><span>Contact</span><span>Status</span><span></span>
            </div>
            <div class="alumni-grid" id="alumniGrid" data-layout="card">
                <?php foreach ($directory['rows'] as $alumnus):
                    $imageFile = basename((string)($alumnus['student_image'] ?? ''));
                    $image = ($imageFile !== ''
                        && !in_array($imageFile, ['placeholder.png', 'student_default.png'], true)
                        && AttachmentService::resolveFilePath($imageFile))
                        ? getAppBaseUrl() . 'attachment/' . rawurlencode($imageFile)
                        : 'assets/img/student_default.png';
                    $routeLabel = $routeLabels[$alumnus['entry_route']] ?? ucwords(str_replace('_', ' ', (string)$alumnus['entry_route']));
                    $program = (string)($alumnus['technology_name'] ?: 'Not recorded');
                    $academicPath = (string)($alumnus['attended_classes'] ?: $alumnus['final_class'] ?: 'Not recorded');
                    $completionDate = $alumnus['completion_date'] ? date('d M Y', strtotime((string)$alumnus['completion_date'])) : 'Unknown';
                    $relationshipLabel = $alumnus['current_relationship'] === 'current_student' ? 'Alumni + Current Student' : 'Alumni';
                ?>
                <article class="alumni-card">
                    <div class="alumni-person">
                        <img src="<?= htmlspecialchars($image, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string)$alumnus['student_name'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy" decoding="async">
                        <div class="alumni-person-copy">
                            <h3><?= htmlspecialchars((string)$alumnus['student_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <span><?= htmlspecialchars((string)$alumnus['final_roll_no'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>

                    <div class="alumni-program">
                        <strong><?= htmlspecialchars($program, ENT_QUOTES, 'UTF-8') ?></strong>
                        <span><?= htmlspecialchars((string)($alumnus['department_name'] ?: 'Program not assigned'), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                    <div class="alumni-academic">
                        <span class="alumni-route"><?= htmlspecialchars($routeLabel, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="alumni-muted"><?= htmlspecialchars($academicPath, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                    <div class="alumni-completion">
                        <strong><?= htmlspecialchars($completionDate, ENT_QUOTES, 'UTF-8') ?></strong>
                        <span><?= htmlspecialchars((string)($alumnus['session_name'] ?: 'Session not recorded'), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                    <div class="alumni-contact">
                        <span><i class="fas fa-phone" aria-hidden="true"></i><?= htmlspecialchars((string)($alumnus['phone'] ?: 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></span>
                        <span><i class="fas fa-envelope" aria-hidden="true"></i><?= htmlspecialchars((string)($alumnus['email'] ?: 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                    <div class="alumni-status">
                        <span class="alumni-badge<?= $alumnus['current_relationship'] === 'current_student' ? ' active' : '' ?>"><?= htmlspecialchars($relationshipLabel, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if ($alumnus['data_quality'] === 'needs_review'): ?><span class="alumni-quality"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> Needs review</span><?php else: ?><span class="alumni-quality verified"><i class="fas fa-circle-check" aria-hidden="true"></i> Verified</span><?php endif; ?>
                    </div>

                    <div class="alumni-card-action">
                        <a class="btn btn-sm btn-outline-primary rounded-pill" href="print_student_dossier.php?student_id=<?= (int)$alumnus['student_id'] ?>" target="_blank" rel="noopener" title="Open dossier" aria-label="Open dossier for <?= htmlspecialchars((string)$alumnus['student_name'], ENT_QUOTES, 'UTF-8') ?>">
                            <i class="fas fa-folder-open me-1" aria-hidden="true"></i><span>Dossier</span>
                        </a>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($paginationPages): ?>
        <nav class="alumni-pagination" aria-label="Alumni pages">
            <?php if ($directory['page'] > 1): ?><a href="<?= htmlspecialchars($pageUrl($directory['page'] - 1), ENT_QUOTES, 'UTF-8') ?>" data-module="<?= htmlspecialchars($pageUrl($directory['page'] - 1), ENT_QUOTES, 'UTF-8') ?>" aria-label="Previous page"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
            <?php $previousPage = 0; foreach ($paginationPages as $page): ?>
                <?php if ($previousPage && $page > $previousPage + 1): ?><span class="alumni-page-gap">…</span><?php endif; ?>
                <a href="<?= htmlspecialchars($pageUrl($page), ENT_QUOTES, 'UTF-8') ?>" data-module="<?= htmlspecialchars($pageUrl($page), ENT_QUOTES, 'UTF-8') ?>" class="<?= $page === $directory['page'] ? 'active' : '' ?>"<?= $page === $directory['page'] ? ' aria-current="page"' : '' ?>><?= $page ?></a>
            <?php $previousPage = $page; endforeach; ?>
            <?php if ($directory['page'] < $directory['totalPages']): ?><a href="<?= htmlspecialchars($pageUrl($directory['page'] + 1), ENT_QUOTES, 'UTF-8') ?>" data-module="<?= htmlspecialchars($pageUrl($directory['page'] + 1), ENT_QUOTES, 'UTF-8') ?>" aria-label="Next page"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
