<section class="history-panel" aria-labelledby="recipientName">
    <div class="history-profile">
        <div class="history-avatar" aria-hidden="true">
            <?php if ($person_avatar): ?>
                <img src="<?= htmlspecialchars($person_avatar) ?>" alt="">
            <?php else: ?>
                <i class="ti <?= htmlspecialchars($report_data['person_icon'] ?? 'ti-user') ?>"></i>
            <?php endif; ?>
        </div>
        <div>
            <h3 id="recipientName"><?= htmlspecialchars($person_name) ?></h3>
            <?php if ($person_meta): ?><p><?= htmlspecialchars($person_meta) ?></p><?php endif; ?>
            <div class="history-contact">
                <?php if ($phone && $phone !== 'N/A'): ?>
                    <span><i class="ti ti-phone"></i> <?= htmlspecialchars($phone) ?></span>
                <?php endif; ?>
                <?php if (!empty($person_email)): ?>
                    <a href="mailto:<?= htmlspecialchars($person_email) ?>"><i class="ti ti-mail"></i> <?= htmlspecialchars($person_email) ?></a>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($student_id): ?>
            <button type="button" class="history-link js-btn-load-module" data-module="student_performance_view.php?student_id=<?= (int)$student_id ?>">View profile <i class="ti ti-external-link"></i></button>
        <?php endif; ?>
    </div>
    <dl class="comm-recipient-stats">
        <?php foreach ([
            'delivered' => ['Delivered', 'checks'],
            'accepted' => ['Accepted', 'send'],
            'pending' => ['Queued', 'clock'],
            'failed' => ['Issues', 'alert-circle'],
        ] as $key => [$label, $icon]): ?>
            <div class="history-<?= $key ?>">
                <dt><i class="ti ti-<?= $icon ?>" aria-hidden="true"></i><?= $label ?></dt>
                <dd><?= (int)($stats[$key] ?? 0) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
</section>
