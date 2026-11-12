<?php
/**
 * Student ID Card Designer - Left Column Form Tabs Partial
 * 
 * Variables expected:
 * - $config: array of id card configuration
 */
?>
<div class="id-card-designer">
    <!-- TAB NAVIGATION HEADER -->
    <div class="id-tabs-nav" role="tablist">
        <button type="button" class="id-tab-btn active" data-tab="tab-identity" role="tab" aria-selected="true" aria-controls="tab-identity" id="tabbtn-tab-identity" tabindex="0">
            <i class="ti ti-id"></i>
            <span>Identity</span>
        </button>
        <button type="button" class="id-tab-btn" data-tab="tab-theme" role="tab" aria-selected="false" aria-controls="tab-theme" id="tabbtn-tab-theme" tabindex="0">
            <i class="ti ti-palette"></i>
            <span>Theme</span>
        </button>
        <button type="button" class="id-tab-btn" data-tab="tab-layout" role="tab" aria-selected="false" aria-controls="tab-layout" id="tabbtn-tab-layout" tabindex="0">
            <i class="ti ti-layout-grid"></i>
            <span>Layout</span>
        </button>
        <button type="button" class="id-tab-btn" data-tab="tab-authority" role="tab" aria-selected="false" aria-controls="tab-authority" id="tabbtn-tab-authority" tabindex="0">
            <i class="ti ti-signature"></i>
            <span>Signature</span>
        </button>
    </div>

    <form id="idCardForm" data-ajax-self>
        <input type="hidden" name="action" value="save_config">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        
        <div class="id-card-body">
            
            <!-- TAB 1: IDENTITY & CONTENT -->
            <div class="id-tab-pane active" id="tab-identity" role="tabpanel" aria-labelledby="tabbtn-tab-identity">
                <div class="id-section-title"><i class="ti ti-id"></i> Front Identity Details</div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="id-label">Top Banner Title</label>
                        <input type="text" name="card_title" class="id-input" value="<?= htmlspecialchars($config['card_title'] ?? 'STUDENT ID CARD') ?>" placeholder="e.g. STUDENT ID CARD">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Roll Number Label</label>
                        <input type="text" name="roll_label" class="id-input" value="<?= htmlspecialchars($config['roll_label'] ?? 'Roll No.') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Father Name Label</label>
                        <input type="text" name="father_label" class="id-input" value="<?= htmlspecialchars($config['father_label'] ?? 'Father Name') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Program Group Label</label>
                        <input type="text" name="program_group_label" class="id-input" value="<?= htmlspecialchars($config['program_group_label'] ?? 'Program Group') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Technology Label</label>
                        <input type="text" name="technology_label" class="id-input" value="<?= htmlspecialchars($config['technology_label'] ?? 'Technology') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Session Label</label>
                        <input type="text" name="session_label" class="id-input" value="<?= htmlspecialchars($config['session_label'] ?? 'Session') ?>">
                    </div>
                    <div class="col-md-12">
                        <label class="id-label">Front Footer Notice / Return Instruction</label>
                        <input type="text" name="footer_text" class="id-input" value="<?= htmlspecialchars($config['footer_text'] ?? 'If found, please return to the institution.') ?>" placeholder="e.g. If found, please return to institution.">
                    </div>
                </div>

                <div class="id-section-title"><i class="ti ti-list-details"></i> Back Important Details</div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="id-label">Details Heading</label>
                        <input type="text" name="back_details_heading" class="id-input" value="<?= htmlspecialchars($config['back_details_heading'] ?? 'IMPORTANT Details') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Issue Date Label</label>
                        <input type="text" name="issue_date_label" class="id-input" value="<?= htmlspecialchars($config['issue_date_label'] ?? 'Date Issue') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Valid Until Label</label>
                        <input type="text" name="validity_label" class="id-input" value="<?= htmlspecialchars($config['validity_label'] ?? 'Valid up to') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Address Label</label>
                        <input type="text" name="address_label" class="id-input" value="<?= htmlspecialchars($config['address_label'] ?? 'Address') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Student Phone Label</label>
                        <input type="text" name="student_phone_label" class="id-input" value="<?= htmlspecialchars($config['student_phone_label'] ?? 'Phone Cell') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Parent Phone Label</label>
                        <input type="text" name="parent_phone_label" class="id-input" value="<?= htmlspecialchars($config['parent_phone_label'] ?? 'Parent Cell') ?>">
                    </div>
                    <div class="col-md-12">
                        <label class="id-label">Terms Heading</label>
                        <input type="text" name="terms_heading" class="id-input" value="<?= htmlspecialchars($config['terms_heading'] ?? 'Instructions / Terms') ?>">
                    </div>
                    <div class="col-md-12">
                        <label class="id-label">Instructions / Terms (Back Side)</label>
                        <textarea name="back_terms" class="id-input" rows="3" placeholder="Enter terms of use or instructions..."><?= htmlspecialchars($config['back_terms'] ?? "1. This card is non-transferable.\n2. Loss must be reported immediately.") ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Website Label</label>
                        <input type="text" name="website_label" class="id-input" value="<?= htmlspecialchars($config['website_label'] ?? 'Website') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">Website Value</label>
                        <input type="text" name="website_text" class="id-input" value="<?= htmlspecialchars(($config['website_text'] ?? '') !== '' ? $config['website_text'] : ($institution['website'] ?? '')) ?>" placeholder="www.example.edu.pk">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">College Number Label</label>
                        <input type="text" name="college_no_label" class="id-input" value="<?= htmlspecialchars($config['college_no_label'] ?? 'College Cell') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">College Number Value</label>
                        <input type="text" name="college_no_text" class="id-input" value="<?= htmlspecialchars(($config['college_no_text'] ?? '') !== '' ? $config['college_no_text'] : ($institution['phone'] ?? '')) ?>" placeholder="0300 0000000">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">College WhatsApp Label</label>
                        <input type="text" name="college_whatsapp_label" class="id-input" value="<?= htmlspecialchars($config['college_whatsapp_label'] ?? 'College WhatsApp') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="id-label">College WhatsApp Number</label>
                        <input type="tel" name="college_whatsapp_text" class="id-input" value="<?= htmlspecialchars($config['college_whatsapp_text'] ?? '') ?>" placeholder="+923001234567">
                    </div>
                    <div class="col-md-12">
                        <label class="id-label">Back Side Footer Notice</label>
                        <input type="text" name="back_footer_text" class="id-input" value="<?= htmlspecialchars($config['back_footer_text'] ?? 'This card is the property of the institution.') ?>">
                    </div>
                </div>
            </div>

            <!-- TAB 2: THEME & STYLING -->
            <div class="id-tab-pane" id="tab-theme" role="tabpanel" aria-labelledby="tabbtn-tab-theme">
                
                <!-- 1-CLICK PRESETS -->
                <div class="presets-wrap">
                    <label class="id-label mb-1">1-Click Curated Presets</label>
                    <div class="presets-grid">
                        <div class="preset-card" data-preset="classic" title="Classic Academic">
                            <div class="preset-title"><i class="ti ti-school"></i> Classic</div>
                            <div class="preset-swatches">
                                <div class="preset-swatch" style="background:#1e3a8a"></div>
                                <div class="preset-swatch" style="background:#2563eb"></div>
                                <div class="preset-swatch" style="background:#ffffff; border:1px solid #e2e8f0;"></div>
                                <div class="preset-swatch" style="background:#1e3a8a"></div>
                            </div>
                        </div>
                        <div class="preset-card" data-preset="emerald" title="Emerald Campus">
                            <div class="preset-title"><i class="ti ti-leaf"></i> Emerald</div>
                            <div class="preset-swatches">
                                <div class="preset-swatch" style="background:#065f46"></div>
                                <div class="preset-swatch" style="background:#059669"></div>
                                <div class="preset-swatch" style="background:#ffffff; border:1px solid #e2e8f0;"></div>
                                <div class="preset-swatch" style="background:#065f46"></div>
                            </div>
                        </div>
                        <div class="preset-card" data-preset="indigo" title="Modern Indigo">
                            <div class="preset-title"><i class="ti ti-sparkles"></i> Indigo</div>
                            <div class="preset-swatches">
                                <div class="preset-swatch" style="background:#312e81"></div>
                                <div class="preset-swatch" style="background:#0284c7"></div>
                                <div class="preset-swatch" style="background:#f8fafc; border:1px solid #e2e8f0;"></div>
                                <div class="preset-swatch" style="background:#312e81"></div>
                            </div>
                        </div>
                        <div class="preset-card" data-preset="crimson" title="Crimson Heritage">
                            <div class="preset-title"><i class="ti ti-award"></i> Crimson</div>
                            <div class="preset-swatches">
                                <div class="preset-swatch" style="background:#881337"></div>
                                <div class="preset-swatch" style="background:#e11d48"></div>
                                <div class="preset-swatch" style="background:#ffffff; border:1px solid #e2e8f0;"></div>
                                <div class="preset-swatch" style="background:#881337"></div>
                            </div>
                        </div>
                        <div class="preset-card" data-preset="slate" title="Sleek Slate">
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

                <div class="id-section-title"><i class="ti ti-palette"></i> Custom Color Palette</div>
                <div class="color-picker-grid mb-4">
                    <div class="color-box">
                        <input type="color" name="header_bg_color" value="<?= $config['header_bg_color'] ?>">
                        <div>
                            <div class="small fw-bold">Header BG</div>
                            <div class="text-muted small">Front header bar</div>
                        </div>
                    </div>
                    <div class="color-box">
                        <input type="color" name="header_text_color" value="<?= $config['header_text_color'] ?>">
                        <div>
                            <div class="small fw-bold">Header Text</div>
                            <div class="text-muted small">Institute name / title</div>
                        </div>
                    </div>
                    <div class="color-box">
                        <input type="color" name="accent_color" value="<?= $config['accent_color'] ?>">
                        <div>
                            <div class="small fw-bold">Field Labels</div>
                            <div class="text-muted small">Label accents</div>
                        </div>
                    </div>
                    <div class="color-box">
                        <input type="color" name="card_bg_color" value="<?= $config['card_bg_color'] ?>">
                        <div>
                            <div class="small fw-bold">Card Surface</div>
                            <div class="text-muted small">Main background</div>
                        </div>
                    </div>
                    <div class="color-box">
                        <input type="color" name="footer_bg_color" value="<?= $config['footer_bg_color'] ?? '#1e3a8a' ?>">
                        <div>
                            <div class="small fw-bold">Footer BG</div>
                            <div class="text-muted small">Front bottom bar</div>
                        </div>
                    </div>
                    <div class="color-box">
                        <input type="color" name="footer_text_color" value="<?= $config['footer_text_color'] ?? '#ffffff' ?>">
                        <div>
                            <div class="small fw-bold">Footer Text</div>
                            <div class="text-muted small">Front footer label</div>
                        </div>
                    </div>
                    <div class="color-box">
                        <input type="color" name="border_color" value="<?= $config['border_color'] ?? '#000000' ?>">
                        <div>
                            <div class="small fw-bold">Border Color</div>
                            <div class="text-muted small">Outer card stroke</div>
                        </div>
                    </div>
                    <div class="color-box">
                        <input type="color" name="logo_bg_color" value="<?= $config['logo_bg_color'] ?? '#ffffff' ?>">
                        <div>
                            <div class="small fw-bold">Logo Box BG</div>
                            <div class="text-muted small">Logo container background</div>
                        </div>
                    </div>
                    <div class="color-box">
                        <input type="color" name="back_footer_bg_color" value="<?= $config['back_footer_bg_color'] ?? '#1e3a8a' ?>">
                        <div>
                            <div class="small fw-bold">Back Footer BG</div>
                            <div class="text-muted small">Back side bottom bar</div>
                        </div>
                    </div>
                    <div class="color-box">
                        <input type="color" name="back_footer_text_color" value="<?= $config['back_footer_text_color'] ?? '#ffffff' ?>">
                        <div>
                            <div class="small fw-bold">Back Footer Text</div>
                            <div class="text-muted small">Back footer label</div>
                        </div>
                    </div>
                </div>

                <div class="id-section-title"><i class="ti ti-brush"></i> Presentation Styling</div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Enable Outer Border</span>
                                <span class="id-toggle-desc">Adds a border stroke around card</span>
                            </div>
                            <input type="checkbox" name="show_border" <?= $config['show_border'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Logo Background Box</span>
                                <span class="id-toggle-desc">Framed box behind institution logo</span>
                            </div>
                            <input type="checkbox" name="show_logo_bg" <?= $config['show_logo_bg'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-12">
                        <label class="id-label mt-2">Logo Style</label>
                        <select name="logo_style" class="id-input">
                            <option value="normal" <?= ($config['logo_style'] ?? 'normal') === 'normal' ? 'selected' : '' ?>>Standard Full Logo</option>
                            <option value="small" <?= ($config['logo_style'] ?? 'normal') === 'small' ? 'selected' : '' ?>>Compact / Icon Logo</option>
                        </select>
                    </div>
                    <div class="col-md-12 mt-3">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Front Logo Watermark</span>
                                <span class="id-toggle-desc">Show the institution logo behind student details</span>
                            </div>
                            <input type="checkbox" name="show_watermark" <?= ($config['show_watermark'] ?? 1) ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6 mt-3">
                        <label class="id-label d-flex justify-content-between align-items-center mb-1">
                            <span>Watermark Size</span>
                            <span id="watermarkSizeVal" class="badge bg-primary-subtle text-primary fw-bold px-2 py-0.5 rounded-pill"><?= (int)($config['watermark_size'] ?? 145) ?>px</span>
                        </label>
                        <input type="range" name="watermark_size" class="form-range mt-1" min="80" max="220" step="5" value="<?= (int)($config['watermark_size'] ?? 145) ?>">
                    </div>
                    <div class="col-md-6 mt-3">
                        <label class="id-label d-flex justify-content-between align-items-center mb-1">
                            <span>Watermark Opacity</span>
                            <span id="watermarkOpacityVal" class="badge bg-primary-subtle text-primary fw-bold px-2 py-0.5 rounded-pill"><?= (int)($config['watermark_opacity'] ?? 12) ?>%</span>
                        </label>
                        <input type="range" name="watermark_opacity" class="form-range mt-1" min="1" max="20" step="1" value="<?= (int)($config['watermark_opacity'] ?? 12) ?>">
                    </div>
                    <div class="col-md-6 mt-3">
                        <label class="id-label d-flex justify-content-between align-items-center mb-1">
                            <span>Complete Card Width</span>
                            <span id="cardWidthVal" class="badge bg-primary-subtle text-primary fw-bold px-2 py-0.5 rounded-pill"><?= (int)($config['card_width'] ?? 480) ?>px</span>
                        </label>
                        <input type="range" name="card_width" class="form-range mt-1" min="440" max="600" step="2" value="<?= (int)($config['card_width'] ?? 480) ?>">
                    </div>
                    <div class="col-md-6 mt-3">
                        <label class="id-label d-flex justify-content-between align-items-center mb-1">
                            <span>Complete Card Height</span>
                            <span id="cardHeightVal" class="badge bg-primary-subtle text-primary fw-bold px-2 py-0.5 rounded-pill"><?= (int)($config['card_height'] ?? 358) ?>px</span>
                        </label>
                        <input type="range" name="card_height" class="form-range mt-1" min="320" max="480" step="2" value="<?= (int)($config['card_height'] ?? 358) ?>">
                    </div>
                    <div class="col-12"><div class="form-text text-muted small">Default size: 480 × 358px. The height includes approximately 1 cm above the original card.</div></div>
                </div>
            </div>

            <!-- TAB 3: LAYOUT & MODULES -->
            <div class="id-tab-pane" id="tab-layout" role="tabpanel" aria-labelledby="tabbtn-tab-layout">
                <div class="id-section-title"><i class="ti ti-layout-navbar"></i> Front Card Elements</div>
                <div class="row g-2 mb-4">
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Student Photo</span>
                                <span class="id-toggle-desc">Display student portrait avatar</span>
                            </div>
                            <input type="checkbox" name="show_photo" <?= $config['show_photo'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Verification QR Code</span>
                                <span class="id-toggle-desc">Renders scannable security QR</span>
                            </div>
                            <input type="checkbox" name="show_qr" <?= $config['show_qr'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Enrollment / Roll No</span>
                                <span class="id-toggle-desc">Display student enrollment ID</span>
                            </div>
                            <input type="checkbox" name="show_roll" <?= $config['show_roll'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Father Name</span>
                                <span class="id-toggle-desc">Display father or guardian name</span>
                            </div>
                            <input type="checkbox" name="show_father_name" <?= ($config['show_father_name'] ?? 1) ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Institution Logo</span>
                                <span class="id-toggle-desc">Show logo in header and watermark</span>
                            </div>
                            <input type="checkbox" name="show_logo" <?= $config['show_logo'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Student Program Group</span>
                                <span class="id-toggle-desc">Show faculty / program group name</span>
                            </div>
                            <input type="checkbox" name="show_department" <?= $config['show_department'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Program / Course</span>
                                <span class="id-toggle-desc">Show degree / technology course</span>
                            </div>
                            <input type="checkbox" name="show_program" <?= $config['show_program'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Academic Session</span>
                                <span class="id-toggle-desc">Show the student's intake session</span>
                            </div>
                            <input type="checkbox" name="show_front_session" <?= ($config['show_front_session'] ?? 1) ? 'checked' : '' ?>>
                        </label>
                    </div>
                </div>

                <div class="id-section-title"><i class="ti ti-layout-sidebar-right"></i> Back Card Details</div>
                <div class="row g-2 mb-3">
                    <input type="hidden" name="show_back_session" value="0">
                    <input type="hidden" name="show_back_fees" value="0">
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Issue & Expiry Dates</span>
                                <span class="id-toggle-desc">Calculated validity timeline</span>
                            </div>
                            <input type="checkbox" name="show_back_dates" <?= $config['show_back_dates'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Student Address</span>
                                <span class="id-toggle-desc">Print residential address</span>
                            </div>
                            <input type="checkbox" name="show_back_address" <?= $config['show_back_address'] ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Student Phone</span>
                                <span class="id-toggle-desc">Show the student's cell number</span>
                            </div>
                            <input type="checkbox" name="show_student_phone" <?= ($config['show_student_phone'] ?? $config['show_back_phone'] ?? 1) ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-toggle-card">
                            <div class="id-toggle-meta">
                                <span class="id-toggle-title">Parent Phone</span>
                                <span class="id-toggle-desc">Show the parent or guardian number</span>
                            </div>
                            <input type="checkbox" name="show_parent_phone" <?= ($config['show_parent_phone'] ?? $config['show_back_phone'] ?? 1) ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="id-label mb-1">Card Expiry Duration</label>
                        <select name="expiry_months" class="id-input">
                            <option value="3" <?= ($config['expiry_months'] ?? 12) == 3 ? 'selected' : '' ?>>3 Months</option>
                            <option value="6" <?= ($config['expiry_months'] ?? 12) == 6 ? 'selected' : '' ?>>6 Months</option>
                            <option value="12" <?= ($config['expiry_months'] ?? 12) == 12 ? 'selected' : '' ?>>1 Year</option>
                            <option value="24" <?= ($config['expiry_months'] ?? 12) == 24 ? 'selected' : '' ?>>2 Years</option>
                            <option value="36" <?= ($config['expiry_months'] ?? 12) == 36 ? 'selected' : '' ?>>3 Years</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- TAB 4: AUTHORITY & SIGNATURE -->
            <div class="id-tab-pane" id="tab-authority" role="tabpanel" aria-labelledby="tabbtn-tab-authority">
                <div class="id-section-title"><i class="ti ti-signature"></i> Authority Designation & Signature</div>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="id-label">Signature Designation (e.g. Principal / Controller)</label>
                        <input type="text" name="signature_label" class="id-input" value="<?= htmlspecialchars($config['signature_label']) ?>" placeholder="e.g. Principal">
                    </div>
                    <div class="col-12">
                        <label class="id-label">Upload Official Signature</label>
                        <input type="file" name="signature_img" class="form-control" accept="image/*">
                        <div class="form-text text-muted small mt-1">PNG with transparent background recommended (Max 2MB).</div>
                    </div>
                    <div class="col-12">
                        <label class="id-label d-flex justify-content-between align-items-center mb-1">
                            <span>Signature Display Height</span>
                            <span id="sigHVal" class="badge bg-primary-subtle text-primary fw-bold px-2 py-0.5 rounded-pill"><?= $config['signature_height'] ?>px</span>
                        </label>
                        <input type="range" name="signature_height" class="form-range mt-1" min="10" max="100" value="<?= $config['signature_height'] ?>">
                    </div>
                </div>
            </div>

        </div>

        <!-- STICKY SAVE DOCK -->
        <div class="id-save-dock">
            <div class="id-dirty-status" id="idDirtyStatus">
                <span class="status-indicator status-saved"><i class="ti ti-circle-check"></i> All changes saved</span>
            </div>
            <div class="id-dock-actions">
                <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex d-xl-none align-items-center justify-content-center gap-1" data-bs-toggle="modal" data-bs-target="#idCardPreviewModal" id="idDockPreviewBtn">
                    <i class="ti ti-eye"></i> Preview
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="idResetBtn" disabled>
                    <i class="ti ti-arrow-back-up"></i> Discard
                </button>
                <button type="submit" class="btn-save-id" id="saveIdBtn">
                    <i class="ti ti-device-floppy"></i> Save Card Config
                </button>
            </div>
        </div>

    </form>
</div>
