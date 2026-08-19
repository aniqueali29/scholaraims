<?php
/**
 * View Partial: SMS Queue Table & Pagination
 * 
 * Variables expected:
 * - $queue: array
 * - $total_count: int
 * - $total_pages: int
 * - $page: int
 * - $per_page: int
 * - $settings: array
 */
?>
<div class="sms-panel">
    <div class="sms-panel-header">
        <div class="sms-panel-title">
            <i class="fas fa-inbox me-2" style="color: var(--blue);"></i> SMS Queue (<?= htmlspecialchars(number_format($total_count)) ?> total — Page <?= (int)$page ?>/<?= (int)$total_pages ?>)
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" id="btnDeleteSelected" class="btn-sms btn-danger-sms btn-icon-sms" style="display:none;background:#be123c;">
                <i class="fas fa-check-double"></i> Delete Selected (<span id="selectedCount">0</span>)
            </button>
            
            <button id="btnToggleAutoSend" class="btn-sms <?= !empty($settings['auto_send_sms']) ? 'btn-primary-sms' : 'btn-light-sms' ?> btn-icon-sms">
                <i class="fas <?= !empty($settings['auto_send_sms']) ? 'fa-toggle-on' : 'fa-toggle-off' ?>"></i> Auto-Send: <?= !empty($settings['auto_send_sms']) ? 'ON' : 'OFF' ?>
            </button>

            <button type="button" id="btnProcessPending" class="btn-sms btn-primary-sms btn-icon-sms"><i class="fas fa-play"></i> Process Pending</button>
            <button type="button" id="btnRequeueFailed" class="btn-sms btn-warning-sms btn-icon-sms"><i class="fas fa-sync"></i> Re-queue Failed</button>

            <div style="position:relative; display:inline-block;" id="moreActionsContainer">
                <button id="btnMoreActions" class="btn-sms btn-light-sms btn-icon-sms" style="background:#f1f5f9;">More <i class="fas fa-chevron-down" style="font-size:0.6rem;"></i></button>
                <div id="moreActionsMenu" style="display:none; position:absolute; right:0; top:calc(100% + 5px); background:#fff; border:1px solid var(--border); border-radius:8px; box-shadow:var(--shadow-lg); z-index:100; min-width:180px; overflow:hidden;">
                    <button type="button" id="btnPurgePending" style="display:block;width:100%;border:0;background:#fff;text-align:left;padding:10px 14px;text-decoration:none;color:var(--red);font-size:0.75rem;font-weight:600;border-bottom:1px solid #f1f5f9;">
                        <i class="fas fa-times-circle"></i> Purge Pending
                    </button>
                    <button type="button" id="btnClearHistory" style="display:block;width:100%;border:0;background:#fff;text-align:left;padding:10px 14px;text-decoration:none;color:var(--muted);font-size:0.75rem;font-weight:600;">
                        <i class="fas fa-trash"></i> Clear History
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php if (empty($queue)): ?>
        <div class="empty-state-sms">
            <div class="icon" style="font-size: 2.8rem; color: #94a3b8; margin-bottom: 12px;"><i class="fas fa-inbox"></i></div>
            <p>No messages in queue. Scan a student to generate one.</p>
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="sms-table">
            <thead>
                <tr>
                    <th style="width:40px;"><input type="checkbox" id="selectAllCols"></th>
                    <th style="cursor: pointer;" class="js-sortable-th" data-col-index="1">ID <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                    <th style="cursor: pointer;" class="js-sortable-th" data-col-index="2">Recipient <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                    <th style="cursor: pointer;" class="js-sortable-th" data-col-index="3">Status <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                    <th style="cursor: pointer;" class="js-sortable-th" data-col-index="4">Source <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                    <th style="cursor: pointer;" class="js-sortable-th" data-col-index="5">Mode <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                    <th style="cursor: pointer;" class="js-sortable-th" data-col-index="6">Contact <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                    <th style="cursor: pointer;" class="js-sortable-th" data-col-index="7">Message Preview <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                    <th style="cursor: pointer;" class="js-sortable-th" data-col-index="8">Error / Action <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                    <th style="cursor: pointer;" class="js-sortable-th" data-col-index="9">Time <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($queue as $row): 
                    $safe_id = (int)$row['id'];
                    $raw_st = $row['status'] ?? 'pending';
                    $safe_status = in_array($raw_st, ['pending','sent','failed']) ? $raw_st : 'pending';
                ?>
                    <tr class="sms-row" data-id="<?= $safe_id ?>">
                        <td><input type="checkbox" class="sms-checkbox" value="<?= $safe_id ?>"></td>
                        <td style="font-weight:700;color:var(--muted);">#<?= $safe_id ?></td>
                        <td class="recipient-cell">
                            <div class="recipient-name"><?= !empty($row['student_name']) ? htmlspecialchars($row['student_name']) : '<span style="opacity:0.6;">System Notification</span>' ?></div>
                            <div class="recipient-sub"><?= !empty($row['student_email']) ? htmlspecialchars($row['student_email']) : '' ?></div>
                        </td>
                        <td><span class="pill pill-<?= $safe_status ?>"><?= $safe_status ?></span></td>
                        <td style="text-transform:uppercase;font-size:0.72rem;font-weight:700;">
                            <?php 
                                $src = $row['source'] ?? 'general';
                                $src_color = ($src === 'attendance') ? 'color:#2563eb; background:#eff6ff; border:1px solid #dbeafe;' : (($src === 'finance') ? 'color:#059669; background:#ecfdf5; border:1px solid #d1fae5;' : 'color:var(--muted); background:#f8fafc; border:1px solid var(--border);');
                                echo "<span style='padding:2px 6px; border-radius:4px; font-size:0.65rem; $src_color'>".htmlspecialchars(strtoupper($src))."</span>";
                            ?>
                        </td>
                        <td style="text-transform:uppercase;font-size:0.72rem;font-weight:600;">
                            <?= htmlspecialchars($row['messaging_mode']) ?>
                        </td>
                        <td class="phone-cell"><?= (!empty($row['phone_number']) && $row['phone_number'] !== 'N/A') ? htmlspecialchars($row['phone_number']) : '<span style="opacity:0.4;">—</span>' ?></td>
                        <td class="msg-preview" title="<?= htmlspecialchars($row['message']) ?>" style="cursor: help;"><?= htmlspecialchars($row['message']) ?></td>
                        <td class="error-cell">
                            <?php if ($row['status'] === 'sent'): ?>
                                <span style="color:var(--green); font-weight:600;"><i class="fas fa-check-circle"></i> Success</span>
                            <?php elseif ($row['status'] === 'failed'): ?>
                                <div style="display:flex; flex-direction:column; gap:6px;">
                                    <span title="<?= htmlspecialchars($row['error_message']) ?>"><?= $row['error_message'] ? htmlspecialchars(substr($row['error_message'], 0, 40)) . (strlen($row['error_message']) > 40 ? '...' : '') : 'Unknown Error' ?></span>
                                    <button type="button" class="btn-sms btn-primary-sms btn-icon-sms js-requeue-single" data-id="<?= $safe_id ?>" style="width:fit-content; padding:2px 8px; font-size:0.65rem;">
                                        <i class="fas fa-redo"></i> Re-queue
                                    </button>
                                </div>
                            <?php else: ?>
                                <span style="color:var(--muted);">— Waiting —</span>
                            <?php endif; ?>
                        </td>
                        <td style="color:var(--muted);font-size:0.75rem;">
                            <?php
                            $displayTime = (!empty($row['processed_at']) && $row['status'] === 'sent') ? $row['processed_at'] : $row['created_at'];
                            echo htmlspecialchars(date('h:i A', strtotime($displayTime)));
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if ($total_pages > 1): ?>
    <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-top:1px solid var(--border);background:#f8fafc;flex-wrap:wrap;gap:10px;">
        <div style="font-size:0.78rem;color:var(--muted);font-weight:600;">
            Showing <?= htmlspecialchars(number_format(($page - 1) * $per_page + 1)) ?>–<?= htmlspecialchars(number_format(min($page * $per_page, $total_count))) ?> of <?= htmlspecialchars(number_format($total_count)) ?> messages
        </div>
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
            <?php if ($page > 1): ?>
                <button type="button" class="btn-sms btn-light-sms btn-icon-sms js-page-link" data-page-url="sms_debug.php?page=<?= (int)$page - 1 ?>">‹ Prev</button>
            <?php endif; ?>

            <?php
                $start_pg = max(1, $page - 2);
                $end_pg = min($total_pages, $page + 2);
                if ($start_pg > 1) echo '<span style="color:var(--muted);padding:0 4px;">...</span>';
                for ($i = $start_pg; $i <= $end_pg; $i++):
                    $active = ($i === $page) ? 'background:var(--blue);color:#fff;' : '';
            ?>
                <button type="button" class="btn-sms btn-light-sms btn-icon-sms js-page-link" data-page-url="sms_debug.php?page=<?= (int)$i ?>" style="min-width:34px;<?= htmlspecialchars($active, ENT_QUOTES, 'UTF-8') ?>"><?= (int)$i ?></button>
            <?php endfor;
                if ($end_pg < $total_pages) echo '<span style="color:var(--muted);padding:0 4px;">...</span>';
            ?>

            <?php if ($page < $total_pages): ?>
                <button type="button" class="btn-sms btn-light-sms btn-icon-sms js-page-link" data-page-url="sms_debug.php?page=<?= (int)$page + 1 ?>">Next ›</button>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
