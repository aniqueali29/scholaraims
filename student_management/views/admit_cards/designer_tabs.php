<?php
/**
 * Admit Card Designer - Left Column Designer Tabs Partial
 * 
 * Variables expected:
 * - $config: array of admit card configuration
 */
?>
<div class="admit-studio-card">
    
    <!-- Tab Navigation -->
    <div class="admit-tabs-header">
        <button type="button" class="admit-tab-btn active" data-tab="tab-identity">
            <i class="ti ti-id-badge-2"></i> <span>Identity</span>
        </button>
        <button type="button" class="admit-tab-btn" data-tab="tab-theme">
            <i class="ti ti-palette"></i> <span>Theme</span>
        </button>
        <button type="button" class="admit-tab-btn" data-tab="tab-fields">
            <i class="ti ti-list-check"></i> <span>Fields</span>
        </button>
        <button type="button" class="admit-tab-btn" data-tab="tab-rules">
            <i class="ti ti-file-text"></i> <span>Rules</span>
        </button>
    </div>

    <form id="admitCardForm" method="POST" data-ajax-self>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        
        <div class="admit-tab-content">
            
            <!-- TAB 1: IDENTITY -->
            <div class="admit-tab-pane active" id="tab-identity">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label-admit">Card Main Title</label>
                        <input type="text" name="card_title" id="in_card_title" class="form-control-admit live-input" value="<?= htmlspecialchars($config['card_title']) ?>">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label-admit">Subtitle Label</label>
                        <input type="text" name="subtitle" id="in_subtitle" class="form-control-admit live-input" value="<?= htmlspecialchars($config['subtitle']) ?>">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label-admit">Provisional Tag</label>
                        <input type="text" name="provisional_text" id="in_provisional_text" class="form-control-admit live-input" value="<?= htmlspecialchars($config['provisional_text']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label-admit">Watermark Background Text</label>
                        <input type="text" name="watermark_text" id="in_watermark_text" class="form-control-admit live-input" value="<?= htmlspecialchars($config['watermark_text']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label-admit">Logo Display Style</label>
                        <select name="logo_style" id="in_logo_style" class="form-control-admit live-input">
                            <option value="normal" <?= ($config['logo_style'] ?? 'normal') === 'normal' ? 'selected' : '' ?>>Standard Logo (Recommended)</option>
                            <option value="small" <?= ($config['logo_style'] ?? 'normal') === 'small' ? 'selected' : '' ?>>Compact / Small Logo</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- TAB 2: THEME & COLORS -->
            <div class="admit-tab-pane" id="tab-theme">
                <?php 
                $curHbg  = strtolower($config['header_bg_color'] ?? '#1e3a8a');
                $curPrim = strtolower($config['primary_color'] ?? '#2563eb');
                ?>
                <!-- 1-CLICK PRESETS -->
                <div class="presets-wrap">
                    <label class="form-label-admit mb-1">1-Click Curated Presets</label>
                    <div class="presets-grid">
                        <div class="preset-card <?= ($curHbg === '#1e3a8a' && $curPrim === '#2563eb') ? 'active' : '' ?>" data-preset="classic" data-hbg="#1e3a8a" data-htext="#ffffff" data-prim="#2563eb" title="Classic Academic">
                            <div class="preset-title"><i class="ti ti-school"></i> Classic</div>
                            <div class="preset-swatches">
                                <div class="preset-swatch" style="background:#1e3a8a"></div>
                                <div class="preset-swatch" style="background:#2563eb"></div>
                                <div class="preset-swatch" style="background:#ffffff; border:1px solid #e2e8f0;"></div>
                                <div class="preset-swatch" style="background:#1e3a8a"></div>
                            </div>
                        </div>
                        <div class="preset-card <?= ($curHbg === '#065f46' && $curPrim === '#059669') ? 'active' : '' ?>" data-preset="emerald" data-hbg="#065f46" data-htext="#ffffff" data-prim="#059669" title="Emerald Campus">
                            <div class="preset-title"><i class="ti ti-leaf"></i> Emerald</div>
                            <div class="preset-swatches">
                                <div class="preset-swatch" style="background:#065f46"></div>
                                <div class="preset-swatch" style="background:#059669"></div>
                                <div class="preset-swatch" style="background:#ffffff; border:1px solid #e2e8f0;"></div>
                                <div class="preset-swatch" style="background:#065f46"></div>
                            </div>
                        </div>
                        <div class="preset-card <?= ($curHbg === '#312e81' && $curPrim === '#0284c7') ? 'active' : '' ?>" data-preset="indigo" data-hbg="#312e81" data-htext="#ffffff" data-prim="#0284c7" title="Modern Indigo">
                            <div class="preset-title"><i class="ti ti-sparkles"></i> Indigo</div>
                            <div class="preset-swatches">
                                <div class="preset-swatch" style="background:#312e81"></div>
                                <div class="preset-swatch" style="background:#0284c7"></div>
                                <div class="preset-swatch" style="background:#f8fafc; border:1px solid #e2e8f0;"></div>
                                <div class="preset-swatch" style="background:#312e81"></div>
                            </div>
                        </div>
                        <div class="preset-card <?= ($curHbg === '#881337' && $curPrim === '#e11d48') ? 'active' : '' ?>" data-preset="crimson" data-hbg="#881337" data-htext="#ffffff" data-prim="#e11d48" title="Crimson Heritage">
                            <div class="preset-title"><i class="ti ti-award"></i> Crimson</div>
                            <div class="preset-swatches">
                                <div class="preset-swatch" style="background:#881337"></div>
                                <div class="preset-swatch" style="background:#e11d48"></div>
                                <div class="preset-swatch" style="background:#ffffff; border:1px solid #e2e8f0;"></div>
                                <div class="preset-swatch" style="background:#881337"></div>
                            </div>
                        </div>
                        <div class="preset-card <?= ($curHbg === '#0f172a' && $curPrim === '#0891b2') ? 'active' : '' ?>" data-preset="slate" data-hbg="#0f172a" data-htext="#ffffff" data-prim="#0891b2" title="Sleek Slate">
                            <div class="preset-title"><i class="ti ti-shield"></i> Slate</div>
                            <div class="preset-swatches">
                                <div class="preset-swatch" style="background:#0f172a"></div>
                                <div class="preset-swatch" style="background:#0891b2"></div>
                                <div class="preset-swatch" style="background:#ffffff; border:1px solid #e2e8f0;"></div>
                                <div class="preset-swatch" style="background:#0f172a"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="font-size: 0.78rem; font-weight: 800; color: #3b82f6; text-transform: uppercase; letter-spacing: 0.05em; margin: 20px 0 12px; display: flex; align-items: center; gap: 8px;">
                    <i class="ti ti-palette"></i> Custom Color Palette
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label-admit">Header Background Color</label>
                        <div class="color-input-pair">
                            <input type="color" name="header_bg_color" id="in_header_bg_color" class="color-picker-square live-color-picker" value="<?= $config['header_bg_color'] ?>">
                            <input type="text" id="hex_header_bg" class="form-control-admit color-hex-text" value="<?= $config['header_bg_color'] ?>">
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label-admit">Header Text Color</label>
                        <div class="color-input-pair">
                            <input type="color" name="header_text_color" id="in_header_text_color" class="color-picker-square live-color-picker" value="<?= $config['header_text_color'] ?>">
                            <input type="text" id="hex_header_text" class="form-control-admit color-hex-text" value="<?= $config['header_text_color'] ?>">
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label-admit">Accent Line & Primary Brand Color</label>
                        <div class="color-input-pair">
                            <input type="color" name="primary_color" id="in_primary_color" class="color-picker-square live-color-picker" value="<?= $config['primary_color'] ?>">
                            <input type="text" id="hex_primary_color" class="form-control-admit color-hex-text" value="<?= $config['primary_color'] ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 3: FIELDS & TOGGLES -->
            <div class="admit-tab-pane" id="tab-fields">
                <label class="form-label-admit mb-2">Component Visibility Toggles</label>
                
                <label class="toggle-item-admit">
                    <span>Display Institution Logo</span>
                    <input type="checkbox" name="show_logo" id="in_show_logo" class="live-input" <?= $config['show_logo'] ? 'checked' : '' ?>>
                </label>
                <label class="toggle-item-admit">
                    <span>Display Student Photo</span>
                    <input type="checkbox" name="show_photo" id="in_show_photo" class="live-input" <?= $config['show_photo'] ? 'checked' : '' ?>>
                </label>
                <label class="toggle-item-admit">
                    <span>Display Verification QR Code</span>
                    <input type="checkbox" name="show_qr" id="in_show_qr" class="live-input" <?= $config['show_qr'] ? 'checked' : '' ?>>
                </label>
                <label class="toggle-item-admit">
                    <span>Enable Background Watermark</span>
                    <input type="checkbox" name="show_watermark" id="in_show_watermark" class="live-input" <?= $config['show_watermark'] ? 'checked' : '' ?>>
                </label>

                <label class="form-label-admit mt-3 mb-2">Custom Data Row Labels</label>
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <label class="form-label-admit">Student Name</label>
                        <input type="text" name="label_name" id="in_label_name" class="form-control-admit live-input" value="<?= htmlspecialchars($config['label_name']) ?>">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label-admit">Father Name</label>
                        <input type="text" name="label_father" id="in_label_father" class="form-control-admit live-input" value="<?= htmlspecialchars($config['label_father']) ?>">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label-admit">Course / Program</label>
                        <input type="text" name="label_course" id="in_label_course" class="form-control-admit live-input" value="<?= htmlspecialchars($config['label_course']) ?>">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label-admit">Contact Number</label>
                        <input type="text" name="label_phone" id="in_label_phone" class="form-control-admit live-input" value="<?= htmlspecialchars($config['label_phone']) ?>">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label-admit">Reference ID</label>
                        <input type="text" name="label_ref" id="in_label_ref" class="form-control-admit live-input" value="<?= htmlspecialchars($config['label_ref']) ?>">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label-admit">Date of Issue</label>
                        <input type="text" name="label_date" id="in_label_date" class="form-control-admit live-input" value="<?= htmlspecialchars($config['label_date']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label-admit">Status Row Label</label>
                        <input type="text" name="label_status" id="in_label_status" class="form-control-admit live-input" value="<?= htmlspecialchars($config['label_status']) ?>">
                    </div>
                </div>
            </div>

            <!-- TAB 4: RULES & SIGNATURE -->
            <div class="admit-tab-pane" id="tab-rules">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label-admit">Signature Authority Title</label>
                        <input type="text" name="signature_label" id="in_signature_label" class="form-control-admit live-input" value="<?= htmlspecialchars($config['signature_label']) ?>">
                    </div>
                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label-admit mb-0">Candidate Instructions (HTML / List)</label>
                            <button type="button" class="btn btn-link btn-sm text-primary p-0" id="btnAddSampleRule" style="font-size:0.75rem; text-decoration:none;">
                                <i class="ti ti-plus"></i> Add Bullet
                            </button>
                        </div>
                        <textarea name="instructions" id="in_instructions" class="form-control-admit live-input" rows="6" style="font-family:monospace; font-size:0.8rem;"><?= htmlspecialchars($config['instructions']) ?></textarea>
                        <div class="text-muted mt-1" style="font-size:0.72rem;">
                            <i class="ti ti-info-circle me-1"></i> Wrap each rule inside <code>&lt;li&gt;Your Rule Here&lt;/li&gt;</code>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- STICKY SAVE DOCK -->
        <div class="admit-save-dock">
            <div class="admit-dirty-status" id="admitDirtyStatus">
                <span class="status-indicator status-saved" id="saveStatusBadge">
                    <i class="ti ti-circle-check"></i> All changes saved
                </span>
            </div>
            <div class="admit-dock-actions">
                <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex d-xl-none align-items-center justify-content-center gap-1" data-bs-toggle="modal" data-bs-target="#admitCardPreviewModal" id="admitDockPreviewBtn">
                    <i class="ti ti-eye"></i> Preview
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center gap-1" id="admitDockResetBtn">
                    <i class="ti ti-arrow-back-up"></i> Discard
                </button>
                <button type="submit" name="save_config" class="btn-save-admit" id="btnSaveAdmitCard">
                    <i class="ti ti-device-floppy"></i> Save Card Config
                </button>
            </div>
        </div>

    </form>

</div>
