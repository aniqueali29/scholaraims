<section class="lr-summary" aria-label="Results summary">
    <?php foreach ($resultMetrics as [$icon, $label, $value, $detail]): ?>
        <article>
            <i class="fas fa-<?= htmlspecialchars($icon) ?>" aria-hidden="true"></i>
            <div>
                <span><?= htmlspecialchars($label) ?></span>
                <strong><?= htmlspecialchars((string)$value) ?></strong>
                <small><?= htmlspecialchars($detail) ?></small>
            </div>
        </article>
    <?php endforeach; ?>
</section>
