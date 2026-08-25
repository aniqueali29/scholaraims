<?php
/**
 * ScholarAIMS - SMS Debug: Modern Queue Logs Table Partial
 * Variables: $queue, $page, $per_page, $total_count, $total_pages, $counts, $csrf_token
 */
$page        = (int)($page ?? 1);
$total_pages = (int)($total_pages ?? 1);
$total_count = (int)($total_count ?? 0);
?>
<div class="sms-logs-card">
    <div class="sms-logs-header">
        <div class="d-flex align-items-center gap-3">
            <h6 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                <i class="fas fa-list-check text-primary"></i>
                Queue &amp; Delivery History
            </h6>
            <span class="badge bg-light text-secondary border fw-semibold rounded-pill px-3 py-1">
                <?= number_format($total_count) ?> Records
            </span>
        </div>

        <div class="sms-search-dock">
            <!-- Search Input -->
            <div class="sms-search-wrap">
                <input type="text" id="smsQueueSearch" class="sms-search-input" placeholder="Search recipient, phone, msg...">
            </div>

            <!-- Status Filter -->
            <select id="smsStatusFilter" class="sms-status-select">
                <option value="">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="sent">Sent</option>
                <option value="failed">Failed</option>
            </select>

            <!-- Bulk Delete Action (Appears when rows selected) -->
            <button type="button" class="btn btn-sm btn-danger rounded-pill px-3 d-none align-items-center gap-2" id="btnDeleteSelected">
                <i class="fas fa-trash-can"></i> Delete (<span id="selectedCount">0</span>)
            </button>

            <?php if (!empty($counts['pending'])): ?>
                <form method="POST" class="d-inline js-sms-action-form" data-confirm="Remove all pending messages from queue?">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="remove_all_pending">
                    <button type="submit" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                        <i class="fas fa-ban me-1 text-danger"></i> Clear Pending
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body p-0">
        <?php if (empty($queue)): ?>
            <div class="text-center text-muted py-5 my-4">
                <div class="mb-3">
                    <div class="d-inline-flex align-items-center justify-content-center bg-light rounded-circle" style="width:72px;height:72px;">
                        <i class="fas fa-inbox fa-2x text-muted opacity-50"></i>
                    </div>
                </div>
                <h6 class="fw-bold text-dark mb-1">SMS Queue is Empty</h6>
                <p class="text-muted small mb-0">No SMS messages have been queued or sent yet.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="sms-table" id="smsQueueTable">
                    <thead>
                        <tr>
                            <th class="sms-col-check ps-3">
                                <input type="checkbox" id="selectAllSms" class="form-check-input">
                            </th>
                            <th class="sms-col-id">#ID</th>
                            <th class="sms-col-recipient">Recipient</th>
                            <th class="sms-col-phone">Phone</th>
                            <th class="sms-col-status">Status</th>
                            <th class="sms-col-message">Message</th>
                            <th class="sms-col-date">Created</th>
                            <th class="sms-col-date">Processed</th>
                            <th class="sms-col-actions text-end pe-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($queue as $msg): ?>
                        <?php
                            $status  = strtolower((string)($msg['status'] ?? 'pending'));
                            $name    = htmlspecialchars((string)($msg['student_name'] ?? '—'), ENT_QUOTES, 'UTF-8');
                            $phone   = htmlspecialchars((string)($msg['phone_number'] ?? '—'), ENT_QUOTES, 'UTF-8');
                            $src     = htmlspecialchars((string)($msg['source'] ?? ''), ENT_QUOTES, 'UTF-8');
                            $rawMsg  = (string)($msg['message'] ?? '');
                            $msgTxt  = htmlspecialchars(mb_strimwidth($rawMsg, 0, 45, '...'), ENT_QUOTES, 'UTF-8');
                            $fullMsg = htmlspecialchars($rawMsg, ENT_QUOTES, 'UTF-8');
                            $err     = htmlspecialchars((string)($msg['error_message'] ?? ''), ENT_QUOTES, 'UTF-8');
                            $created = $msg['created_at']   ? date('d M Y, H:i', strtotime($msg['created_at']))   : '—';
                            $proc    = $msg['processed_at'] ? date('d M Y, H:i', strtotime($msg['processed_at'])) : '—';
                            $mid     = (int)$msg['id'];
                        ?>
                        <tr class="sms-table-row" data-msg-id="<?= $mid ?>" data-status="<?= $status ?>" data-search-content="<?= strtolower($name . ' ' . $phone . ' ' . $rawMsg . ' ' . $mid . ' ' . $src) ?>">
                            <td class="sms-col-check ps-3" data-label="">
                                <input type="checkbox" class="form-check-input sms-row-check" value="<?= $mid ?>">
                            </td>
                            <td class="sms-col-id text-muted fw-bold small" data-label="ID">#<?= $mid ?></td>
                            <td class="sms-col-recipient" data-label="Recipient">
                                <div class="sms-recipient-name"><?= $name ?></div>
                                <?php if ($src): ?>
                                    <div class="sms-source-tag"><i class="fas fa-tag me-1"></i><?= $src ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="sms-col-phone" data-label="Phone">
                                <span class="sms-phone-badge"><?= $phone ?></span>
                            </td>
                            <td class="sms-col-status" data-label="Status">
                                <span class="sms-status-pill <?= $status ?>">
                                    <?php if ($status === 'sent'): ?>
                                        <i class="fas fa-check"></i>
                                    <?php elseif ($status === 'pending'): ?>
                                        <i class="fas fa-clock"></i>
                                    <?php else: ?>
                                        <i class="fas fa-triangle-exclamation"></i>
                                    <?php endif; ?>
                                    <?= ucfirst($status) ?>
                                </span>
                                <?php if ($status === 'failed' && $err): ?>
                                    <div class="sms-error-hint" title="<?= $err ?>">
                                        <i class="fas fa-circle-exclamation me-1"></i><?= $err ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="sms-col-message" data-label="Message">
                                <button type="button" class="sms-msg-preview" data-full-message="<?= $fullMsg ?>" title="View full message">
                                    <?= $msgTxt ?>
                                </button>
                            </td>
                            <td class="sms-col-date text-nowrap text-secondary small" data-label="Created"><?= $created ?></td>
                            <td class="sms-col-date text-nowrap text-secondary small" data-label="Processed"><?= $proc ?></td>
                            <td class="sms-col-actions text-end pe-3 text-nowrap" data-label="Actions">
                                <div class="d-inline-flex gap-1">
                                    <?php if ($status === 'failed' || $status === 'pending'): ?>
                                        <form method="POST" class="d-inline js-sms-action-form">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="requeue">
                                            <input type="hidden" name="id" value="<?= $mid ?>">
                                            <button type="submit" class="btn-row-action" title="Retry / Requeue Message">
                                                <i class="fas fa-rotate-right"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" class="d-inline js-sms-action-form" data-confirm="Delete message #<?= $mid ?>?">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="remove_selected">
                                        <input type="hidden" name="ids[]" value="<?= $mid ?>">
                                        <button type="submit" class="btn-row-action btn-row-danger" title="Delete Message">
                                            <i class="fas fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- No Search Matches Notice -->
            <div id="noSearchMatches" class="text-center text-muted py-5 d-none">
                <i class="fas fa-filter-circle-xmark fa-2x text-muted opacity-50 mb-2"></i>
                <h6 class="fw-bold text-dark mb-1">No Matching Messages Found</h6>
                <p class="small text-muted mb-0">Try changing your search query or status filter.</p>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-center px-4 py-3 border-top small gap-2 bg-light">
                <span class="text-secondary fw-semibold">
                    Showing <?= number_format(($page - 1) * $per_page + 1) ?>–<?= number_format(min($page * $per_page, $total_count)) ?>
                    of <?= number_format($total_count) ?> messages
                </span>
                <nav>
                    <ul class="pagination pagination-sm mb-0 gap-1">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <button type="button" class="page-link rounded-2 js-page-link" data-page-url="sms_debug.php?p=<?= $page - 1 ?>">
                                <i class="fas fa-chevron-left small"></i>
                            </button>
                        </li>
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <button type="button" class="page-link rounded-2 js-page-link" data-page-url="sms_debug.php?p=<?= $i ?>"><?= $i ?></button>
                        </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                            <button type="button" class="page-link rounded-2 js-page-link" data-page-url="sms_debug.php?p=<?= $page + 1 ?>">
                                <i class="fas fa-chevron-right small"></i>
                            </button>
                        </li>
                    </ul>
                </nav>
            </div>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</div>

<div class="sms-message-modal" id="smsMessageModal" hidden>
    <div class="sms-message-modal-backdrop" data-sms-modal-close></div>
    <div class="sms-message-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="smsMessageModalTitle">
        <div class="sms-message-modal-header">
            <h6 id="smsMessageModalTitle">Full Message</h6>
            <button type="button" class="sms-message-modal-close" data-sms-modal-close aria-label="Close full message">
                <i class="fas fa-xmark"></i>
            </button>
        </div>
        <div class="sms-message-modal-body" id="smsMessageModalBody"></div>
    </div>
</div>
