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
            <h5 class="fw-800 m-0 text-slate-800" style="color: #1e293b; letter-spacing: -0.01em;">COMMUNICATION TIMELINE</h5>
            <span class="badge bg-slate-100 text-slate-500 rounded-pill px-3 py-1 fw-bold" style="background: #f1f5f9; color: #64748b; font-size: 0.65rem;">
                LATEST 200 EVENTS
            </span>
        </div>
        
        <div class="timeline-premium mt-3 <?php echo empty($logs) ? 'no-timeline' : ''; ?>">
            <?php if (empty($logs)): ?>
                <div class="bg-white rounded-4 border p-5 text-center shadow-sm" style="border-color: #e2e8f0 !important;">
                    <div class="rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 64px; height: 64px; background: #eef2ff; color: #6366f1;">
                        <i class="ti ti-message-dots fs-2"></i>
                    </div>
                    <h5 class="fw-800 text-dark mb-1" style="font-size: 1.1rem;">No History Available</h5>
                    <p class="text-muted small mb-0">Messages and emails will appear here automatically as they are queued or sent.</p>
                </div>
            <?php else: ?>
                <?php foreach ($logs as $log): 
                    $isEmail     = ($log['messaging_mode'] ?? '') === 'email';
                    $safeStatus  = in_array($log['status'], ['sent', 'failed', 'pending', 'queued'], true) ? $log['status'] : 'unknown';
                    
                    $iconClass = 'ti ti-check';
                    if ($safeStatus === 'failed') $iconClass = 'ti ti-x';
                    if (in_array($safeStatus, ['pending', 'queued'], true)) $iconClass = 'ti ti-loader-2';
                    $nodeColor = $isEmail ? '#2563eb' : '#4f46e5';
                ?>
                    <div class="timeline-msg-container">
                        <div class="timeline-node" style="border-color: <?php echo htmlspecialchars($nodeColor); ?>;"></div>
                        <div class="msg-bubble-premium">
                            <?php if ($isEmail): ?>
                                <div class="d-flex align-items-center gap-2 mb-2 pb-2" style="border-bottom: 1px dashed #e2e8f0;">
                                    <span style="background:#eff6ff; color:#2563eb; border-radius:8px; padding:4px 10px; font-size:0.7rem; font-weight:800; text-transform:uppercase; letter-spacing:0.05em;">
                                        <i class="ti ti-mail me-1"></i>EMAIL
                                    </span>
                                    <span class="text-muted small fw-bold text-truncate" style="max-width:200px;">
                                        To: <?php echo htmlspecialchars($log['email_to'] ?? '—'); ?>
                                    </span>
                                </div>
                                <?php if (!empty($log['email_subject'])): ?>
                                <div class="fw-700 mb-1" style="font-size:0.8rem; color:#475569;">
                                    <i class="ti ti-tag me-1 opacity-50"></i><?php echo htmlspecialchars($log['email_subject']); ?>
                                </div>
                                <?php endif; ?>
                            <?php endif; ?>
                            <div class="msg-content"><?php echo nl2br(htmlspecialchars($log['message'])); ?></div>
                            <div class="msg-footer">
                                <div class="d-flex align-items-center gap-2 small fw-bold text-slate-400">
                                    <i class="ti ti-clock"></i>
                                    <?php 
                                        $log_time = strtotime($log['created_at']);
                                        echo date('d M, Y', $log_time); 
                                    ?> 
                                    <span class="opacity-50">•</span>
                                    <?php echo date('h:i A', $log_time); ?>
                                </div>
                                <span class="status-badge status-<?php echo $safeStatus; ?>">
                                    <i class="<?php echo htmlspecialchars($iconClass); ?> me-1"></i>
                                    <?php echo htmlspecialchars(strtoupper($log['status'])); ?>
                                </span>
                            </div>
                            <?php if ($log['status'] === 'failed' && !empty($log['error_message'])): ?>
                                <div class="mt-3 p-3 rounded-3 small border-start border-4" style="background: #fef2f2; color: #b91c1c; border-color: #ef4444;">
                                    <i class="ti ti-alert-circle me-1 fw-bold"></i>
                                    <strong>Delivery Issue:</strong> <?php echo htmlspecialchars($log['error_message']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (count($logs) === 200): ?>
                <div class="text-center mt-4 p-3 bg-slate-50 rounded-4 border border-dashed border-slate-200">
                    <p class="text-slate-500 mb-0 fw-bold small">
                        <i class="ti ti-info-circle me-1"></i> You are viewing the latest 200 events. Contact your administrator if older history is required.
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div id="messenger-context" 
     data-name="<?php echo htmlspecialchars($person_name); ?>" 
     data-phone="<?php echo htmlspecialchars($phone ?? ''); ?>" 
     data-student-id="<?php echo isset($student_id) && (int)$student_id > 0 ? (int)$student_id : ''; ?>" 
     style="display: none;"></div>
