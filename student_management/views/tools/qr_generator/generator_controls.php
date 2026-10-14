<?php
/**
 * Bulk QR & Barcode Generator - Left Column Controls Partial
 * 
 * Variables expected:
 * - $departments: array
 * - $technologies: array
 * - $sessions: array
 * - $classes: array
 * - $sections: array
 * - $active_sess: int
 */
?>
<div>
    <!-- SECTION 1: DATA SOURCE -->
    <div class="qr-studio-card">
        <div class="qr-card-header">
            <h5 class="qr-card-title"><i class="ti ti-database text-primary"></i> 1. Student Cohort / Source</h5>
            <span id="loadedCountBadge" class="badge bg-secondary-subtle text-secondary fw-semibold rounded-pill">0 Synced</span>
        </div>
        
        <div class="qr-card-body">
            
            <!-- Mode Switcher -->
            <div class="mode-switcher-nav">
                <button type="button" class="mode-nav-btn active" id="mode-db-btn">
                    <i class="ti ti-database"></i> <span>Database Cohort</span>
                </button>
                <button type="button" class="mode-nav-btn" id="mode-csv-btn">
                    <i class="ti ti-file-spreadsheet"></i> <span>CSV File Import</span>
                </button>
            </div>

            <!-- DB Filters -->
            <div id="db-panel">
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <label class="form-label-studio">Program Group</label>
                        <select id="db-dept" class="form-control-studio">
                            <option value="0">All Program Groups</option>
                            <?php foreach($departments as $d): ?>
                                <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label-studio">Technology / Program</label>
                        <select id="db-tech" class="form-control-studio">
                            <option value="0">All Technologies</option>
                            <?php foreach($technologies as $t): ?>
                                <option value="<?php echo $t['id']; ?>" data-dept="<?php echo $t['dept_id']; ?>"><?php echo htmlspecialchars($t['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label-studio">Session</label>
                        <select id="db-sess" class="form-control-studio">
                            <option value="0">All Sessions</option>
                            <?php foreach($sessions as $s): ?>
                                <option value="<?php echo $s['id']; ?>" <?php echo ($s['id'] == $active_sess) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($s['name']); ?> <?php echo ($s['id'] == $active_sess) ? '(Active)' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-sm-3">
                        <label class="form-label-studio">Class</label>
                        <select id="db-class" class="form-control-studio">
                            <option value="">All</option>
                            <?php foreach($classes as $c): ?>
                                <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-sm-3">
                        <label class="form-label-studio">Section</label>
                        <select id="db-section" class="form-control-studio">
                            <option value="">All</option>
                            <?php foreach($sections as $s): ?>
                                <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Live Cohort Count Preview Banner -->
                <div id="cohortCountBar" class="cohort-count-banner d-flex align-items-center justify-content-between p-2 px-3 mt-3 rounded-3 border" style="background: #f8fafc; font-size: 0.82rem;">
                    <span class="text-secondary d-flex align-items-center gap-2">
                        <i class="ti ti-users text-primary"></i>
                        <span>Matching Students:</span>
                    </span>
                    <span id="cohortCountValue" class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 fw-bold">
                        Pending Calculation
                    </span>
                </div>

                <!-- 1. Calculate Button (Visible by default & on every filter change) -->
                <button type="button" class="btn-studio btn-studio-primary w-100 mt-2" id="btnCalculateStudents">
                    <i class="ti ti-calculator"></i> <span id="btnCalculateLabel">Calculate Students</span>
                </button>

                <!-- 2. Load Button (Revealed after successful calculation) -->
                <button type="button" class="btn-studio btn-studio-primary w-100 mt-2 is-hidden" id="btnFetchStudents">
                    <i class="ti ti-bolt"></i> <span id="btnFetchLabel">Load Active Students</span>
                </button>
            </div>

            <!-- CSV Dropzone -->
            <div id="csv-panel" class="is-hidden">
                <div class="csv-dropzone-studio" id="drop-zone">
                    <input type="file" id="csv-input" accept=".csv">
                    <div style="font-size:28px; color:var(--qr-primary); margin-bottom:4px;"><i class="ti ti-cloud-upload"></i></div>
                    <div class="fw-semibold text-dark small mb-1">Click or drag student CSV here</div>
                    <div class="text-muted" style="font-size:0.75rem;">Columns: Name, Roll No / ID</div>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
                    <button type="button" class="btn btn-link btn-sm text-primary text-decoration-none p-0" id="btnDownloadSampleCsv" style="font-size:0.78rem;">
                        <i class="ti ti-download me-1"></i> Download Sample CSV
                    </button>
                    <span id="error-msg" class="text-danger fw-semibold" style="font-size:0.75rem;"></span>
                </div>

                <!-- Column Mapping Dropdowns (CSV) -->
                <div id="col-setup" class="border-top mt-3 pt-3 is-hidden">
                    <div class="fw-semibold small text-dark mb-2"><i class="ti ti-columns"></i> Map CSV Headers</div>
                    <div class="row g-2">
                        <div class="col-12 col-sm-6">
                            <label class="form-label-studio">Student Name *</label>
                            <select id="map-name" class="form-control-studio"></select>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label-studio">Roll No. / ID *</label>
                            <select id="map-roll" class="form-control-studio"></select>
                        </div>
                        <div class="col-12">
                            <label class="form-label-studio">Serial Number (Optional)</label>
                            <select id="map-serial" class="form-control-studio"></select>
                        </div>
                    </div>
                    <div class="alert alert-light border p-2 mt-2 mb-2" style="font-size:0.72rem;" id="col-preview"></div>
                    <button type="button" class="btn-studio btn-studio-primary w-100" id="btnConfirmCols">
                        <i class="ti ti-check"></i> Generate from CSV
                    </button>
                </div>
            </div>

        </div>
    </div>

    <!-- SECTION 2: SHEET PRESETS & DIMENSIONS -->
    <div class="qr-studio-card">
        <div class="qr-card-header">
            <h5 class="qr-card-title"><i class="ti ti-layout-grid text-primary"></i> 2. Sheet Layout Presets</h5>
        </div>
        <div class="qr-card-body">
            
            <div class="presets-grid-studio">
                <div class="preset-chip active" data-preset="avery30">
                    <div class="preset-chip-title"><i class="ti ti-tags"></i> Avery 30 Sheet</div>
                    <div class="preset-chip-desc">3 × 10 (30 Stickers/A4)</div>
                </div>
                <div class="preset-chip" data-preset="badges24">
                    <div class="preset-chip-title"><i class="ti ti-id-badge"></i> Desk Badges</div>
                    <div class="preset-chip-desc">4 × 6 (24 Tags/A4)</div>
                </div>
                <div class="preset-chip" data-preset="density36">
                    <div class="preset-chip-title"><i class="ti ti-grid-dots"></i> Density 36</div>
                    <div class="preset-chip-desc">6 × 6 (36 Compact Tags)</div>
                </div>
                <div class="preset-chip" data-preset="custom">
                    <div class="preset-chip-title"><i class="ti ti-adjustments"></i> Custom Grid</div>
                    <div class="preset-chip-desc">Manual Sliders</div>
                </div>
            </div>

            <!-- Custom Grid Sliders -->
            <div class="row g-2 mb-2">
                <div class="col-12 col-sm-6">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label-studio mb-0">Columns</label>
                        <span class="badge bg-light text-dark" id="cols-val">3</span>
                    </div>
                    <input type="range" class="form-range" id="cols" min="1" max="10" value="3" step="1">
                </div>
                <div class="col-12 col-sm-6">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label-studio mb-0">Rows</label>
                        <span class="badge bg-light text-dark" id="rows-val">10</span>
                    </div>
                    <input type="range" class="form-range" id="rows" min="1" max="15" value="10" step="1">
                </div>
                <div class="col-12 col-sm-6">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label-studio mb-0">QR Size</label>
                        <span class="badge bg-light text-dark" id="qrsize-val">65px</span>
                    </div>
                    <input type="range" class="form-range" id="qrsize" min="40" max="220" value="65" step="2">
                </div>
                <div class="col-12 col-sm-6">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label-studio mb-0">Font Size</label>
                        <span class="badge bg-light text-dark" id="fontsize-val">8pt</span>
                    </div>
                    <input type="range" class="form-range" id="fontsize" min="5" max="16" value="8" step="1">
                </div>
                <div class="col-12 col-sm-6">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label-studio mb-0">Cell Padding</label>
                        <span class="badge bg-light text-dark" id="padding-val">4px</span>
                    </div>
                    <input type="range" class="form-range" id="padding" min="0" max="25" value="4" step="1">
                </div>
                <div class="col-12 col-sm-6">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label-studio mb-0">Cell Gap</label>
                        <span class="badge bg-light text-dark" id="gap-val">6px</span>
                    </div>
                    <input type="range" class="form-range" id="gap" min="0" max="30" value="6" step="1">
                </div>
            </div>

        </div>
    </div>

    <!-- SECTION 3: STYLING & FIELDS -->
    <div class="qr-studio-card">
        <div class="qr-card-header">
            <h5 class="qr-card-title"><i class="ti ti-palette text-primary"></i> 3. QR Colors & Fields</h5>
        </div>
        <div class="qr-card-body">
            
            <label class="form-label-studio mb-2">QR Code Color</label>
            <div class="palette-chips-row flex-wrap">
                <div class="palette-chip-btn active" data-color="#000000" style="background:#000000;" title="Classic Black"><i class="ti ti-check"></i></div>
                <div class="palette-chip-btn" data-color="#1e3a8a" style="background:#1e3a8a;" title="Royal Navy"></div>
                <div class="palette-chip-btn" data-color="#065f46" style="background:#065f46;" title="Forest Emerald"></div>
                <div class="palette-chip-btn" data-color="#881337" style="background:#881337;" title="Crimson Heritage"></div>
                <div class="palette-chip-btn" data-color="#312e81" style="background:#312e81;" title="Deep Indigo"></div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label-studio">Error Correction</label>
                    <select id="qr-ecc" class="form-control-studio">
                        <option value="L">L (7% - Compact)</option>
                        <option value="M" selected>M (15% - Standard)</option>
                        <option value="Q">Q (25% - High)</option>
                        <option value="H">H (30% - Maximum)</option>
                    </select>
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label-studio">Sticker Border</label>
                    <select id="border-style" class="form-control-studio">
                        <option value="1px dashed #cbd5e1">✂️ Scissor Cut-Lines</option>
                        <option value="0.5px solid #e2e8f0">Thin Solid Border</option>
                        <option value="none">No Border</option>
                    </select>
                </div>
            </div>

            <label class="form-label-studio mb-1">Visible Label Fields</label>
            <div class="d-flex flex-column gap-1">
                <label class="toggle-row-studio">
                    <input type="checkbox" id="show-name" checked>
                    <span>Student Full Name</span>
                </label>
                <label class="toggle-row-studio">
                    <input type="checkbox" id="show-roll" checked>
                    <span>Roll Number / ID</span>
                </label>
                <label class="toggle-row-studio">
                    <input type="checkbox" id="show-serial">
                    <span>Serial # / Index</span>
                </label>
                <label class="toggle-row-studio">
                    <input type="checkbox" id="show-dept">
                    <span>Program / Class Subtitle</span>
                </label>
            </div>

        </div>

        <!-- Sticky Actions Bar -->
        <div class="studio-actions-bar">
            <!-- Modal Trigger on Viewports < 1200px -->
            <button type="button" class="btn-studio btn-studio-preview-dock d-inline-flex d-xl-none" id="btnDockQrPreviewModal" data-bs-toggle="modal" data-bs-target="#qrSheetPreviewModal">
                <i class="ti ti-eye"></i> <span class="d-none d-sm-inline">Sheet </span>Preview
            </button>
            <button type="button" class="btn-studio" id="btnDownloadZip" title="Download ZIP with individual PNG QR files named by student roll numbers">
                <i class="ti ti-file-zip text-primary"></i> Export ZIP
            </button>
            <button type="button" class="btn-studio btn-studio-primary" id="btnPrintAll">
                <i class="ti ti-printer"></i> Print A4 PDF
            </button>
        </div>
    </div>
</div>
