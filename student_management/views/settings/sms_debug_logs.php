<?php
/**
 * ScholarAIMS - SMS Debug: Queue Logs Table Partial
 * Variables: $queue, $page, $per_page, $total_count, $total_pages, $counts, $csrf_token
 */
$page        = (int)($page ?? 1);
$total_pages = (int)($total_pages ?? 1);
$total_count = (int)($total_count ?? 0);

$status_badge = [
    'pending' => 'bg-warning-subtle text-warning border border-warning',
    'sent'    => 'bg-success-subtle text-success border border-success',
    'failed'  => 'bg-danger-subtle text-danger border border-danger',
];
?>
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header bg-white border-0 pt-4 px-4 pb-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="fw-bold mb-0">
            <i class="fas fa-list-ul text-secondary me-2"></i>
            SMS Queue &amp; History
            <span class="badge bg-secondary ms-1"><?= number_format($total_count) ?></span>
        </h6>
        <?php if (!empty($queue)): ?>
        <div class="d-flex gap-2">
            <form method="POST" class="d-inline js-sms-action-form" data-confirm="Remove all pending messages from queue?">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="remove_all_pending">
                <button type="submit" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-ban me-1"></i> Clear Pending
                </button>
            </form>
        </div>
        <?php endif; ?>
    </div>
    <div class="card-body p-0">
        <?php if (empty($queue)): ?>
            <div class="text-center text-muted py-5">
                <i class="fas fa-inbox fa-2x mb-3 d-block opacity-30"></i>
                No messages in the SMS queue.
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small" id="smsQueueTable">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4" style="width:40px;">
                            <input type="checkbox" id="selectAllSms" class="form-check-input">
                        </th>
                        <th>#ID</th>
                        <th>Recipient</th>
                        <th>Phone</th>
                        <th>Mode</th>
                        <th>Status</th>
                        <th>Message</th>
                        <th>Created</th>
                        <th>Processed</th>
                        <th class="pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($queue as $msg): ?>
                    <?php
                        $status  = $msg['status'] ?? 'pending';
                        $badge   = $status_badge[$status] ?? 'bg-light text-muted border';
                        $name    = htmlspecialchars((string)($msg['student_name'] ?? '—'), ENT_QUOTES, 'UTF-8');
                        $phone   = htmlspecialchars((string)($msg['phone_number'] ?? '—'), ENT_QUOTES, 'UTF-8');
                        $mode    = htmlspecialchars((string)($msg['messaging_mode'] ?? 'sms'), ENT_QUOTES, 'UTF-8');
                        $src     = htmlspecialchars((string)($msg['source'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $msgTxt  = htmlspecialchars(mb_strimwidth((string)($msg['message'] ?? ''), 0, 80, '…'), ENT_QUOTES, 'UTF-8');
                        $err     = htmlspecialchars((string)($msg['error_message'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $created = $msg['created_at']   ? date('d M y H:i', strtotime($msg['created_at']))   : '—';
                        $proc    = $msg['processed_at'] ? date('d M y H:i', strtotime($msg['processed_at'])) : '—';
                        $mid     = (int)$msg['id'];
                    ?>
                    <tr data-msg-id="<?= $mid ?>">
                        <td class="ps-4">
                            <input type="checkbox" class="form-check-input sms-row-check" value="<?= $mid ?>">
                        </td>
                        <td class="text-muted"><?= $mid ?></td>
                        <td>
                            <div class="fw-semibold"><?= $name ?></div>
                            <?php if ($src): ?><div class="text-muted" style="font-size:0.72rem;"><?= $src ?></div><?php endif; ?>
                        </td>
                        <td><?= $phone ?></td>
                        <td><span class="badge bg-light text-dark border text-uppercase small"><?= $mode ?></span></td>
                        <td>
                            <span class="badge rounded-pill <?= $badge ?> py-1 px-2"><?= ucfirst($status) ?></span>
                            <?php if ($status === 'failed' && $err): ?>
                                <div class="text-danger mt-1" style="font-size:0.7rem;" title="<?= $err ?>"><?= mb_strimwidth($err, 0, 50, '…') ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="max-width:220px;" class="text-truncate"><?= $msgTxt ?></td>
                        <td class="text-nowrap text-muted"><?= $created ?></td>
                        <td class="text-nowrap text-muted"><?= $proc ?></td>
                        <td class="pe-4 text-nowrap">
                            <?php if ($status === 'failed' || $status === 'pending'): ?>
                            <form method="POST" class="d-inline js-sms-action-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="requeue">
                                <input type="hidden" name="id" value="<?= $mid ?>">
                                <button type="submit" class="btn btn-xs btn-outline-primary py-0 px-2 small">
                                    <i class="fas fa-redo"></i> Retry
                                </button>
                            </form>
                            <?php endif; ?>
                            <form method="POST" class="d-inline ms-1 js-sms-action-form" data-confirm="Remove this message?">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="remove_selected">
                                <input type="hidden" name="ids[]" value="<?= $mid ?>">
                                <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2 small">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="d-flex justify-content-between align-items-center px-4 py-3 border-top small">
            <span class="text-muted">
                Showing <?= number_format(($page - 1) * $per_page + 1) ?>–<?= number_format(min($page * $per_page, $total_count)) ?>
                of <?= number_format($total_count) ?> messages
            </span>
            <nav>
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <button type="button" class="page-link js-page-link" data-page-url="sms_debug.php?p=<?= $page - 1 ?>"><i class="fas fa-chevron-left"></i></button>
                    </li>
                    <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <button type="button" class="page-link js-page-link" data-page-url="sms_debug.php?p=<?= $i ?>"><?= $i ?></button>
                    </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <button type="button" class="page-link js-page-link" data-page-url="sms_debug.php?p=<?= $page + 1 ?>"><i class="fas fa-chevron-right"></i></button>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>

        <?php endif; ?>
    </div>
</div>
