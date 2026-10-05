<?php
/**
 * View Partial: Communication Timeline Messages Stream
 * 
 * Variables expected:
 * - $logs: array
 * - $person_name: string
 * - $phone: ?string
 * - $student_id: ?int
 */
?>
<div class="row g-4">
    <div class="col-12">
        <div class="sticky-header d-flex justify-content-between align-items-center px-2">
            <h5 class="fw-800 m-0 text-slate-800" style="color: #1e293b; letter-spacing: -0.01em;">SMS &amp; WHATSAPP TIMELINE</h5>
            <span class="badge bg-slate-100 text-slate-500 rounded-pill px-3 py-1 fw-bold" style="background: #f1f5f9; color: #64748b; font-size: 0.65rem;">
                <?php echo (int)$total_rows; ?> EVENTS
            </span>
        </div>
        
        <div class="timeline-premium mt-3 <?php echo empty($logs) ? 'no-timeline' : ''; ?>">
            <?php if (empty($logs)): ?>
                <div class="bg-white rounded-4 border p-5 text-center shadow-sm" style="border-color: #e2e8f0 !important;">
                    <div class="rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 64px; height: 64px; background: #eef2ff; color: #6366f1;">
                        <i class="ti ti-message-dots fs-2"></i>
                    </div>
                    <h5 class="fw-800 text-dark mb-1" style="font-size: 1.1rem;">No History Available</h5>
                    <p class="text-muted small mb-0">SMS and WhatsApp activity will appear here automatically.</p>
                </div>
            <?php else: ?>
                <?php foreach ($logs as $log): 
                    $actualStatus = (string)($log['status'] ?? 'unknown');
                    $safeStatus = match ($actualStatus) {
                        'delivered' => 'sent',
                        'failed', 'dead_letter', 'blocked', 'uncertain' => 'failed',
                        'pending', 'processing', 'retry' => 'pending',
                        'provider_accepted', 'sent' => 'sent',
                        'canceled' => 'unknown',
                        default => 'unknown',
                    };
                    
                    $iconClass = 'ti ti-check';
                    if ($safeStatus === 'failed') $iconClass = 'ti ti-x';
                    if (in_array($safeStatus, ['pending', 'queued'], true)) $iconClass = 'ti ti-loader-2';
                    $nodeColor = '#4f46e5';
                ?>
                    <div class="timeline-msg-container">
                        <div class="timeline-node" style="border-color: <?php echo htmlspecialchars($nodeColor); ?>;"></div>
                        <div class="msg-bubble-premium">
                            <div class="msg-content"><?php echo nl2br(htmlspecialchars($log['message'])); ?></div>
                            <div class="msg-footer">
                                <div class="d-flex align-items-center gap-2 small fw-bold text-slate-400">
                                    <i class="ti ti-clock"></i>
                                    <?php 
                                        $logTime = new DateTimeImmutable((string)$log['created_at'], $reportTimezone);
                                        echo $logTime->format('d M, Y');
                                    ?> 
                                    <span class="opacity-50">•</span>
                                    <?php echo $logTime->format('h:i A'); ?>
                                </div>
                                <span class="status-badge status-<?php echo $safeStatus; ?>">
                                    <i class="<?php echo htmlspecialchars($iconClass); ?> me-1"></i>
                                    <?php echo htmlspecialchars(strtoupper(str_replace('_', ' ', $actualStatus))); ?>
                                </span>
                            </div>
                            <?php if (in_array($actualStatus, ['failed', 'dead_letter', 'blocked', 'uncertain'], true) && !empty($log['safe_error_code'])): ?>
                                <div class="mt-3 p-3 rounded-3 small border-start border-4" style="background: #fef2f2; color: #b91c1c; border-color: #ef4444;">
                                    <i class="ti ti-alert-circle me-1 fw-bold"></i>
                                    <strong>Delivery Issue:</strong> <?php echo htmlspecialchars(str_replace('_', ' ', $log['safe_error_code'])); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($total_pages > 1): ?>
                <?php
                    $pageQuery = array_filter([
                        'student_id' => !empty($student_id) ? (int)$student_id : null,
                        'user_id' => !empty($user_id) ? (int)$user_id : null,
                        'phone' => empty($student_id) && empty($user_id) && !empty($phone) ? $phone : null,
                        'q' => $searchQuery !== '' ? $searchQuery : null,
                    ], static fn($value) => $value !== null && $value !== '');
                ?>
                <nav class="d-flex justify-content-between align-items-center mt-4" aria-label="Communication history pages">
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
        </div>
    </div>
</div>

<div id="messenger-context" 
     data-name="<?php echo htmlspecialchars($person_name); ?>" 
     data-phone="<?php echo htmlspecialchars($phone ?? ''); ?>" 
     data-student-id="<?php echo isset($student_id) && (int)$student_id > 0 ? (int)$student_id : ''; ?>" 
     style="display: none;"></div>
