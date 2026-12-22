<section class="history-panel" aria-labelledby="historyTitle">
    <header class="history-heading">
        <h3 id="historyTitle">Message history</h3>
        <span><?= (int)$total_rows ?> <?= $total_rows === 1 ? 'message' : 'messages' ?></span>
    </header>
    <?php if (empty($logs)): ?>
        <div class="history-empty">
            <?php include __DIR__ . '/messages_icon.php'; ?>
            <h4>No messages found</h4>
            <p><?= $searchQuery !== '' ? 'No messages match your search.' : 'SMS and WhatsApp messages for this recipient will appear here.' ?></p>
        </div>
    <?php endif; ?>
    <?php foreach ($logs as $log):
        $actualStatus = (string)($log['status'] ?? 'unknown');
        $tone = match ($actualStatus) {
            'delivered' => 'delivered',
            'provider_accepted', 'sent' => 'accepted',
            'pending', 'processing', 'retry' => 'pending',
            'failed', 'dead_letter', 'blocked', 'uncertain' => 'failed',
            default => 'neutral',
        };
        $isWhatsApp = $log['messaging_mode'] === 'whatsapp';
        $logTime = new DateTimeImmutable((string)$log['created_at'], $reportTimezone);
    ?>
        <article class="history-message">
            <i aria-hidden="true" class="ti <?= $isWhatsApp ? 'ti-brand-whatsapp' : 'ti-message' ?>"></i>
            <div>
                <header>
                    <strong><?= $isWhatsApp ? 'WhatsApp' : 'SMS' ?></strong>
                    <time datetime="<?= $logTime->format('c') ?>"><?= $logTime->format('d M Y, h:i A') ?></time>
                    <span class="history-<?= $tone ?>"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $actualStatus))) ?></span>
                </header>
                <p><?= nl2br(htmlspecialchars($log['message'])) ?></p>
                <?php if ($tone === 'failed' && !empty($log['safe_error_code'])): ?>
                    <small class="history-failed"><i class="ti ti-alert-circle"></i> <?= htmlspecialchars(str_replace('_', ' ', $log['safe_error_code'])) ?></small>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>

    <?php if ($total_pages > 1): ?>
        <?php
            $pageQuery = array_filter([
                'student_id' => !empty($student_id) ? (int)$student_id : null,
                'user_id' => !empty($user_id) ? (int)$user_id : null,
                'phone' => empty($student_id) && empty($user_id) && !empty($phone) ? $phone : null,
                'q' => $searchQuery !== '' ? $searchQuery : null,
            ], static fn($value) => $value !== null && $value !== '');
        ?>
        <nav class="d-flex justify-content-between align-items-center flex-wrap gap-2 p-3" aria-label="Communication history pages">
            <span class="small fw-bold text-muted">Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
            <div class="d-flex gap-2">
                <?php if ($page > 1): ?>
                    <a class="btn btn-sm btn-light border js-btn-load-module" data-module="sms_report.php?<?php echo htmlspecialchars(http_build_query($pageQuery + ['page' => $page - 1]), ENT_QUOTES, 'UTF-8'); ?>" href="?<?php echo htmlspecialchars(http_build_query($pageQuery + ['page' => $page - 1]), ENT_QUOTES, 'UTF-8'); ?>">Previous</a>
                <?php endif; ?>
                <?php if ($page < $total_pages): ?>
                    <a class="btn btn-sm btn-light border js-btn-load-module" data-module="sms_report.php?<?php echo htmlspecialchars(http_build_query($pageQuery + ['page' => $page + 1]), ENT_QUOTES, 'UTF-8'); ?>" href="?<?php echo htmlspecialchars(http_build_query($pageQuery + ['page' => $page + 1]), ENT_QUOTES, 'UTF-8'); ?>">Next</a>
                <?php endif; ?>
            </div>
        </nav>
    <?php endif; ?>
</section>

<div id="messenger-context" 
     data-name="<?php echo htmlspecialchars($person_name); ?>" 
     data-phone="<?php echo htmlspecialchars($phone ?? ''); ?>" 
     data-student-id="<?php echo isset($student_id) && (int)$student_id > 0 ? (int)$student_id : ''; ?>" 
     style="display: none;"></div>
