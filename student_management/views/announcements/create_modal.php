<?php
/**
 * View Partial: Create New Announcement Modal & Floating Action Button
 * 
 * Variables expected:
 * - $classes: array
 * - $sms_settings: array
 */
?>
<!-- Persistent Floating Action Button -->
<button class="floating-add-btn" data-bs-toggle="modal" data-bs-target="#newAnnouncementModal" title="Create New Post">
    <i class="fas fa-plus"></i>
</button>

<!-- Premium Modal -->
<div class="modal fade" id="newAnnouncementModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0">
            <div class="modal-header">
                <h4 class="modal-title fw-800 text-dark">Create Update</h4>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="newAnnouncementForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_announcement">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    
                    <div class="mb-4">
                        <label class="form-label">Title Headline</label>
                        <input type="text" name="title" class="form-control shadow-none" required placeholder="What's the update about?">
                    </div>

                    <div class="row g-4 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Recipient Group</label>
                            <select name="audience" class="form-select shadow-none">
                                <option value="all">Everyone (Public)</option>
                                <option value="students">Students Only</option>
                                <option value="teachers">Staff / Teachers</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Target Class</label>
                            <select name="target_class" class="form-select shadow-none">
                                <option value="all">All Classes</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo htmlspecialchars($c); ?>">Class <?php echo htmlspecialchars($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row g-4 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Category</label>
                            <select name="category" class="form-select shadow-none">
                                <option value="General">General</option>
                                <option value="Academic">Academic</option>
                                <option value="Holiday">Holiday</option>
                                <option value="Event">Event</option>
                                <option value="Fee Notice">Fee Notice</option>
                                <option value="Result">Result</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Priority</label>
                            <select name="priority" class="form-select shadow-none">
                                <option value="info">Normal</option>
                                <option value="warning">Important</option>
                                <option value="urgent">Urgent</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Detailed Message</label>
                        <textarea name="message" class="form-control shadow-none" rows="5" required placeholder="Write your announcement details here..."></textarea>
                    </div>
                    
                    <div class="mb-4">
                        <label class="form-label">Attachment (Optional)</label>
                        <input type="file" name="attachment" class="form-control shadow-none">
                        <div class="form-text mt-2 small opacity-50">Supported: PDF, Images, DOC</div>
                    </div>

                    <div class="p-4 rounded-4 bg-light border border-dashed border-primary border-opacity-25">
                        <div class="form-check form-switch mb-2">
                             <input class="form-check-input" type="checkbox" name="send_broadcast_alert" value="1" id="broadcastToggle">
                             <label class="form-check-label fw-bold text-primary" for="broadcastToggle">Broadcast via SMS / WhatsApp</label>
                        </div>
                        <p class="small text-muted mb-3 lh-sm">Notify recipients immediately via their registered phone numbers.</p>
                        
                        <div id="broadcastOptions" class="is-hidden">
                            <div class="d-flex gap-3 mt-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="alert_mode" id="modeSMS" value="sms" <?php echo ($sms_settings['messaging_mode'] ?? 'sms') === 'sms' ? 'checked' : ''; ?>>
                                    <label class="form-check-label small fw-bold" for="modeSMS">Send via SMS</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="alert_mode" id="modeWA" value="whatsapp" <?php echo ($sms_settings['messaging_mode'] ?? 'sms') === 'whatsapp' ? 'checked' : ''; ?>>
                                    <label class="form-check-label small fw-bold text-success" for="modeWA"><i class="fab fa-whatsapp"></i> WhatsApp</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pb-4 px-4">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="annSubmitBtn" class="btn btn-primary rounded-pill px-5 fw-bold shadow-lg">
                        Post Announcement
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
