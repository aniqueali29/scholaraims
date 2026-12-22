<?php
/**
 * ScholarAIMS - SMS Debug: Modern Queue Logs Table Partial
 * Variables: $queue, $page, $per_page, $total_count, $total_pages, $counts, $csrf_token
 */
$page        = (int)($page ?? 1);
$total_pages = (int)($total_pages ?? 1);
$total_count = (int)($total_count ?? 0);
?>
<div class="sms-logs-card ec-panel">
    <div class="sms-logs-header ec-panel-header">
        <div class="d-flex align-items-center gap-3">
            <h6 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                <i class="fas fa-list-check text-primary"></i>
                Queue &amp; Delivery History
            </h6>
            <div class="ec-tabs" role="tablist" aria-label="SMS record filters">
                <button type="button" class="ec-tab active" data-sms-status-filter="" aria-selected="true">All</button>
                <button type="button" class="ec-tab" data-sms-status-filter="failed" aria-selected="false">Failed</button>
                <button type="button" class="ec-tab" data-sms-status-filter="sent" aria-selected="false">Sent</button>
                <button type="button" class="ec-tab" data-sms-status-filter="pending" aria-selected="false">Pending</button>
                <button type="button" class="ec-tab" data-sms-status-filter="provider_accepted" aria-selected="false">Accepted</button>
            </div>
        </div>

        <div class="sms-search-dock ec-toolbar">
            <!-- Search Input -->
            <div class="sms-search-wrap">
                <input type="search" id="smsQueueSearch" class="sms-search-input ec-input ec-search-input" aria-label="Search current SMS page" placeholder="Search this page">
            </div>

            <select id="smsPageSize" class="ec-input ec-page-size" aria-label="Records per page">
                <?php foreach ([10, 25, 50] as $size): ?>
                    <option value="<?= $size ?>" <?= (int)$per_page === $size ? 'selected' : '' ?>><?= $size ?> / page</option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="ec-icon-btn" id="smsRefreshRecords" title="Refresh records" aria-label="Refresh records"><i class="fas fa-rotate-right"></i></button>
        </div>
    </div>

    <div class="ec-list">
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
            <div class="table-responsive ec-table-wrap">
                <table class="ec-table" id="smsQueueTable">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Recipient / Item</th>
                            <th>Subject / Value</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Processed</th>
                            <th>Action</th>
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
                            $errRaw  = trim((string)($msg['error_message'] ?? '')) ?: trim((string)($msg['safe_error_code'] ?? ''));
                            $err     = htmlspecialchars($errRaw, ENT_QUOTES, 'UTF-8');
                            $created = $msg['created_at']   ? date('d M Y, H:i', strtotime($msg['created_at']))   : '—';
                            $proc    = $msg['processed_at'] ? date('d M Y, H:i', strtotime($msg['processed_at'])) : '—';
                            $mid     = (int)$msg['id'];
                        ?>
                        <tr class="sms-table-row" data-msg-id="<?= $mid ?>" data-status="<?= $status ?>" data-search-content="<?= strtolower($name . ' ' . $phone . ' ' . $fullMsg . ' ' . $mid . ' ' . $src) ?>">
                            <td class="ec-col-type" data-label="Type">
                                SMS
                                <div class="ec-meta">#<?= $mid ?></div>
                            </td>
                            <td class="ec-col-recipient" data-label="Recipient / Item">
                                <div class="sms-recipient-name"><?= $name ?></div>
                                <div class="ec-meta"><?= $phone ?><?php if ($src): ?> &middot; <?= $src ?><?php endif; ?></div>
                            </td>
                            <td class="ec-col-subject" data-label="Subject / Value">
                                <button type="button" class="sms-msg-preview" data-full-message="<?= $fullMsg ?>" title="View full message">
                                    <?= $msgTxt ?>
                                </button>
                                <?php if (in_array($status, ['failed', 'retry', 'dead_letter', 'uncertain', 'blocked'], true) && $err): ?>
                                    <div class="sms-error-hint" title="<?= $err ?>">
                                        <i class="fas fa-circle-exclamation me-1"></i><?= $err ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="ec-col-status" data-label="Status">
                                <span class="ec-status ec-status-<?= htmlspecialchars(preg_replace('/[^a-z0-9_-]/', '', $status), ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars(str_replace('_', ' ', $status), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td class="ec-col-date" data-label="Created"><?= $created ?></td>
                            <td class="ec-col-date" data-label="Processed"><?= $proc ?></td>
                            <td class="ec-col-action" data-label="Action">
                                <?php if ($canManageSms && $status === 'failed'): ?>
                                        <form method="POST" class="d-inline js-sms-action-form">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="requeue">
                                            <input type="hidden" name="id" value="<?= $mid ?>">
                                            <button type="submit" class="ec-row-action" title="Retry / Requeue Message">
                                                <i class="fas fa-rotate-right"></i><span>Retry</span>
                                            </button>
                                        </form>
                                <?php endif; ?>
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
            <div class="ec-pagination">
                <div class="ec-page-info">
                    Showing <?= number_format(($page - 1) * $per_page + 1) ?>–<?= number_format(min($page * $per_page, $total_count)) ?>
                    of <?= number_format($total_count) ?> messages
                </div>
                <div class="ec-page-controls">
                    <button type="button" class="ec-page-btn js-page-link <?= $page <= 1 ? 'disabled' : '' ?>" data-page-url="sms_debug.php?p=<?= $page - 1 ?>&amp;per_page=<?= (int)$per_page ?>">Prev</button>
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                        <button type="button" class="ec-page-btn js-page-link <?= $i === $page ? 'active' : '' ?>" data-page-url="sms_debug.php?p=<?= $i ?>&amp;per_page=<?= (int)$per_page ?>"><?= $i ?></button>
                        <?php endfor; ?>
                    <button type="button" class="ec-page-btn js-page-link <?= $page >= $total_pages ? 'disabled' : '' ?>" data-page-url="sms_debug.php?p=<?= $page + 1 ?>&amp;per_page=<?= (int)$per_page ?>">Next</button>
                </div>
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
