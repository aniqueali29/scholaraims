<?php if (!empty($dossier['attachments'])): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0"><i class="fas fa-paperclip me-2 text-secondary"></i>Uploaded Registration Documents</h5>
                    <?php if ($dossier['submission_id'] > 0): ?>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 js-export-attachments" data-submission-id="<?php echo (int)$dossier['submission_id']; ?>">
                            <i class="fas fa-file-archive me-1"></i> Download All (ZIP)
                        </button>
                    <?php endif; ?>
                </div>
                <div class="row g-3">
                    <?php foreach ($dossier['attachments'] as $att): 
                        $file_ext = strtolower(pathinfo($att['field_value'], PATHINFO_EXTENSION));
                        $is_img = in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                        $is_pdf = ($file_ext === 'pdf');
                        $icon = 'fa-file text-secondary';
                        if ($is_img) $icon = 'fa-file-image text-primary';
                        elseif ($is_pdf) $icon = 'fa-file-pdf text-danger';
                    ?>
                        <div class="col-6 col-md-3">
                            <div class="p-3 border rounded-3 text-center h-100 d-flex flex-column justify-content-between">
                                <div class="mb-2">
                                    <i class="fas <?php echo $icon; ?> fa-2x mb-2"></i>
                                    <div class="fw-bold text-truncate small"><?php echo htmlspecialchars($att['field_label'] ?? $att['field_name']); ?></div>
                                </div>
                                <div>
                                    <a href="../api/view_attachment.php?file=<?php echo urlencode($att['field_value']); ?>" target="_blank" class="btn btn-sm btn-light border rounded-pill px-3 w-100">
                                        <i class="fas fa-eye me-1"></i> View
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
