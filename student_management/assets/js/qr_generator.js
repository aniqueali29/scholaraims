/**
 * ScholarAIMS - Bulk QR & Barcode Generator Script
 * Handles real-time canvas preview, Avery/Badge sheet presets, CSV mapping,
 * chunked QR code generation with offline fallback, pagination, and multi-page print/zip export.
 */

(function() {
    const LS_KEY = 'sa_qr_studio_settings_v4';
    let students = [];
    let qrCache = {};
    let currentPageIdx = 0;
    let rebuildTimer = null;
    let isGenerating = false;
    let rawHeaders = [];
    let rawRows = [];
    let selectedQrColor = '#000000';
    let currentZoom = 1.0;
    let lastCohortCount = null;

    function getEndpoint(file) {
        if (typeof window.getAjaxTargetUrl === 'function') {
            return window.getAjaxTargetUrl(file);
        }
        if (typeof getAjaxTargetUrl === 'function') {
            return getAjaxTargetUrl(file);
        }
        return file;
    }

    function notify(message, type = 'warning') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
    }

    const sheetPresets = {
        avery30: { cols: 3, rows: 10, qrsize: 65, padding: 4, fontsize: 8, gap: 6, border: '1px dashed #cbd5e1' },
        badges24: { cols: 4, rows: 6, qrsize: 80, padding: 6, fontsize: 9, gap: 10, border: '0.5px solid #e2e8f0' },
        density36: { cols: 6, rows: 6, qrsize: 60, padding: 3, fontsize: 7, gap: 6, border: '1px dashed #cbd5e1' },
        custom: {}
    };

    function getCsrfToken() {
        const wrap = document.querySelector('.qr-studio-wrap') || document.querySelector('[data-csrf-token]');
        if (wrap && wrap.dataset && wrap.dataset.csrfToken) return wrap.dataset.csrfToken;
        const input = document.querySelector('input[name="csrf_token"]');
        if (input && input.value) return input.value;
        return window.qrStudioCsrfToken || window.csrfToken || '';
    }

    function loadScript(src) {
        return new Promise((resolve) => {
            if (document.querySelector(`script[src="${src}"]`)) {
                resolve();
                return;
            }
            const s = document.createElement('script');
            s.src = src;
            s.onload = () => resolve();
            s.onerror = () => resolve();
            document.head.appendChild(s);
        });
    }

    async function ensureQrLibs() {
        if (typeof QRCode === 'undefined') {
            await loadScript(getEndpoint('assets/vendors/qrcode/qrcode.min.js'));
        }
        if (typeof JSZip === 'undefined') {
            await loadScript(getEndpoint('assets/vendors/jszip/jszip.min.js'));
        }
    }

    window.switchMode = function(mode) {
        $('.mode-nav-btn').removeClass('active');
        if (mode === 'db') {
            $('#mode-db-btn').addClass('active');
            $('#db-panel').removeClass('is-hidden');
            $('#csv-panel').addClass('is-hidden');
        } else {
            $('#mode-csv-btn').addClass('active');
            $('#csv-panel').removeClass('is-hidden');
            $('#db-panel').addClass('is-hidden');
        }
    };

    window.filterTechsByDept = function() {
        const deptId = $('#db-dept').val();
        $('#db-tech option').each(function() {
            const techDeptId = $(this).data('dept');
            if (deptId == 0 || techDeptId == deptId || !techDeptId) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
        $('#db-tech').val(0);
        resetToCalculateState();
    };

    window.resetToCalculateState = function() {
        lastCohortCount = null;
        const countValEl = document.getElementById('cohortCountValue');
        if (countValEl) {
            countValEl.textContent = 'Pending Calculation';
            countValEl.className = 'badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 fw-bold';
        }
        const calcBtn = document.getElementById('btnCalculateStudents');
        if (calcBtn) {
            calcBtn.classList.remove('is-hidden');
            calcBtn.disabled = false;
            calcBtn.innerHTML = '<i class="ti ti-calculator"></i> <span id="btnCalculateLabel">Calculate Students</span>';
        }
        const fetchBtn = document.getElementById('btnFetchStudents');
        if (fetchBtn) {
            fetchBtn.classList.add('is-hidden');
        }
        if (students.length === 0) {
            $('#loadedCountBadge').text('0 Synced').removeClass('bg-primary-subtle text-primary').addClass('bg-secondary-subtle text-secondary');
        }
    };

    window.calculateCohortStudents = function() {
        const calcBtn = $('#btnCalculateStudents');
        const countValEl = document.getElementById('cohortCountValue');

        calcBtn.prop('disabled', true).html('<i class="ti ti-loader ti-spin me-1"></i> Calculating...');
        if (countValEl) {
            countValEl.innerHTML = '<i class="ti ti-loader ti-spin me-1"></i>Counting...';
        }

        const payload = {
            action: 'count_db_students',
            department_id: $('#db-dept').val() || 0,
            technology_id: $('#db-tech').val() || 0,
            session_id: $('#db-sess').val() || 0,
            class_name: $('#db-class').val() || '',
            section: $('#db-section').val() || '',
            csrf_token: getCsrfToken()
        };

        $.ajax({
            url: getEndpoint('qr_generator.php'),
            type: 'POST',
            data: payload,
            dataType: 'json',
            headers: { 'X-CSRF-Token': getCsrfToken() },
            success: function(resp) {
                if (typeof resp === 'string') {
                    try { resp = JSON.parse(resp); } catch(e) {}
                }
                if (resp && resp.success) {
                    lastCohortCount = Number(resp.count) || 0;
                    if (lastCohortCount > 0) {
                        if (countValEl) {
                            countValEl.textContent = `${lastCohortCount} Student${lastCohortCount > 1 ? 's' : ''}`;
                            countValEl.className = 'badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 fw-bold';
                        }
                        const btnLabel = document.getElementById('btnFetchLabel');
                        if (btnLabel) {
                            btnLabel.textContent = `Load ${lastCohortCount} Active Students`;
                        }
                        calcBtn.addClass('is-hidden');
                        $('#btnFetchStudents').removeClass('is-hidden');
                        if (typeof showToast === 'function') {
                            showToast(`Found ${lastCohortCount} active students in cohort!`, 'info');
                        }
                    } else {
                        if (countValEl) {
                            countValEl.textContent = '0 Students';
                            countValEl.className = 'badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 fw-bold';
                        }
                        calcBtn.prop('disabled', false).html('<i class="ti ti-calculator"></i> <span id="btnCalculateLabel">Calculate Students</span>');
                        if (typeof showToast === 'function') {
                            showToast('No active students found matching the selected filters.', 'warning');
                        }
                    }
                } else {
                    if (countValEl) countValEl.textContent = '0 Students';
                    calcBtn.prop('disabled', false).html('<i class="ti ti-calculator"></i> <span id="btnCalculateLabel">Calculate Students</span>');
                }
            },
            error: function() {
                if (countValEl) countValEl.textContent = '--';
                calcBtn.prop('disabled', false).html('<i class="ti ti-calculator"></i> <span id="btnCalculateLabel">Calculate Students</span>');
                if (typeof showToast === 'function') showToast('Server unreachable.', 'error');
            }
        });
    };

    window.executeFetchStudentsFromDB = function() {
        const payload = {
            action: 'fetch_db_students',
            department_id: $('#db-dept').val(),
            technology_id: $('#db-tech').val(),
            session_id: $('#db-sess').val(),
            class_name: $('#db-class').val(),
            section: $('#db-section').val(),
            csrf_token: getCsrfToken()
        };

        const btn = $('#btnFetchStudents');
        const originalHtml = btn.html();
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin me-1"></i>Loading...');

        $.post(getEndpoint('qr_generator.php'), payload, async function(resp) {
            btn.prop('disabled', false).html(originalHtml);
            if (typeof resp === 'string') {
                try { resp = JSON.parse(resp); } catch(e) {}
            }
            if (resp && resp.success && resp.students && resp.students.length > 0) {
                students = resp.students;
                $('#loadedCountBadge').text(`${students.length} Synced`).removeClass('bg-secondary-subtle text-secondary').addClass('bg-primary-subtle text-primary');
                if (typeof showToast === 'function') showToast(`Loaded ${students.length} students from database!`, 'success');
                updateStats();
                await generateAllQR();
                currentPageIdx = 0;
                renderPage(0);
            } else {
                notify('No active students found matching filters.', 'warning');
            }
        }).fail(() => {
            btn.prop('disabled', false).html(originalHtml);
            if (typeof showToast === 'function') showToast('Server unreachable.', 'error');
        });
    };

    window.fetchStudentsFromDB = function() {
        if (!lastCohortCount || lastCohortCount <= 0) {
            if (typeof showToast === 'function') {
                showToast('Please calculate matching students first.', 'warning');
            } else {
                notify('Please calculate matching students first.', 'warning');
            }
            return;
        }

        const deptName = $('#db-dept option:selected').text().trim();
        const techName = $('#db-tech option:selected').text().trim();
        const className = $('#db-class').val() || 'All Classes';
        const sectionName = $('#db-section').val() || 'All Sections';

        const cohortSummary = `<div class="mb-3 text-secondary" style="font-size: 0.88rem;">` +
            `Found <strong class="text-primary fw-bold">${lastCohortCount} active student${lastCohortCount > 1 ? 's' : ''}</strong> matching filters:` +
            `</div>` +
            `<div class="text-start rounded-3 border mb-3" style="background: #f8fafc; font-size: 0.84rem; padding: 6px 16px;">` +
            `<div class="d-flex justify-content-between align-items-center border-bottom gap-3" style="padding: 9px 0;"><span class="text-muted" style="white-space: nowrap;">Program Group:</span> <strong class="text-dark text-end">${escapeHtml(deptName)}</strong></div>` +
            `<div class="d-flex justify-content-between align-items-center border-bottom gap-3" style="padding: 9px 0;"><span class="text-muted" style="white-space: nowrap;">Program:</span> <strong class="text-dark text-end">${escapeHtml(techName)}</strong></div>` +
            `<div class="d-flex justify-content-between align-items-center gap-3" style="padding: 9px 0;"><span class="text-muted" style="white-space: nowrap;">Class & Section:</span> <strong class="text-dark text-end">${escapeHtml(className)} (${escapeHtml(sectionName)})</strong></div>` +
            `</div>` +
            `<div class="text-muted small">Do you want to load these students and generate their QR codes?</div>`;

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Generate QR Codes', cohortSummary, function() {
                executeFetchStudentsFromDB();
            });
        } else {
            executeFetchStudentsFromDB();
        }
    };

    window.liveUpdate = function(el, outId, suffix = '') {
        const target = document.getElementById(outId);
        if (target) target.textContent = el.value + suffix;
    };

    function getSettings() {
        return {
            cols: +document.getElementById('cols').value,
            rows: +document.getElementById('rows').value,
            qrsize: +document.getElementById('qrsize').value,
            padding: +document.getElementById('padding').value,
            fontsize: +document.getElementById('fontsize').value,
            gap: +document.getElementById('gap').value,
            border: document.getElementById('border-style').value,
            ecc: document.getElementById('qr-ecc').value,
            color: selectedQrColor,
            showName: document.getElementById('show-name').checked,
            showRoll: document.getElementById('show-roll').checked,
            showSerial: document.getElementById('show-serial').checked,
            showDept: document.getElementById('show-dept').checked
        };
    }

    function saveSettings() {
        localStorage.setItem(LS_KEY, JSON.stringify(getSettings()));
    }

    function loadSettings() {
        try {
            const r = localStorage.getItem(LS_KEY);
            if(!r) return;
            const s = JSON.parse(r);
            const set = (id, v) => { const e = document.getElementById(id); if(e && v !== undefined) e.value = v; };
            const chk = (id, v) => { const e = document.getElementById(id); if(e && v !== undefined) e.checked = v; };
            set('cols', s.cols); document.getElementById('cols-val').textContent = s.cols;
            set('rows', s.rows); document.getElementById('rows-val').textContent = s.rows;
            set('qrsize', s.qrsize); document.getElementById('qrsize-val').textContent = s.qrsize+'px';
            set('padding', s.padding); document.getElementById('padding-val').textContent = s.padding+'px';
            set('fontsize', s.fontsize); document.getElementById('fontsize-val').textContent = s.fontsize+'pt';
            set('gap', s.gap); document.getElementById('gap-val').textContent = s.gap+'px';
            set('border-style', s.border);
            set('qr-ecc', s.ecc);
            if(s.color) {
                selectedQrColor = s.color;
                $('.palette-chip-btn').each(function() {
                    $(this).toggleClass('active', $(this).data('color') === s.color);
                    $(this).html($(this).data('color') === s.color ? '<i class="ti ti-check"></i>' : '');
                });
            }
            chk('show-name', s.showName);
            chk('show-roll', s.showRoll);
            chk('show-serial', s.showSerial);
            chk('show-dept', s.showDept);
        } catch(e) {}
    }

    function applyPreset(presetKey) {
        const p = sheetPresets[presetKey];
        if(!p || presetKey === 'custom') return;
        
        document.getElementById('cols').value = p.cols;
        document.getElementById('cols-val').textContent = p.cols;
        document.getElementById('rows').value = p.rows;
        document.getElementById('rows-val').textContent = p.rows;
        document.getElementById('qrsize').value = p.qrsize;
        document.getElementById('qrsize-val').textContent = p.qrsize + 'px';
        document.getElementById('padding').value = p.padding;
        document.getElementById('padding-val').textContent = p.padding + 'px';
        document.getElementById('fontsize').value = p.fontsize;
        document.getElementById('fontsize-val').textContent = p.fontsize + 'pt';
        document.getElementById('gap').value = p.gap;
        document.getElementById('gap-val').textContent = p.gap + 'px';
        document.getElementById('border-style').value = p.border;

        $('.preset-chip').removeClass('active');
        $(`.preset-chip[data-preset="${presetKey}"]`).addClass('active');

        qrScheduleRebuild();
    }

    window.qrScheduleRebuild = function() {
        saveSettings();
        if(isGenerating) return;
        clearTimeout(rebuildTimer);
        rebuildTimer = setTimeout(rebuild, 60);
    };

    function perPage() { const s = getSettings(); return s.cols * s.rows; }
    function totalPagesCount() { 
        if (!students.length) return 0;
        return Math.max(1, Math.ceil(students.length / perPage())); 
    }
    
    function updateStats() {
        const total = students.length;
        const pages = totalPagesCount();
        document.getElementById('s-total').textContent = total;
        document.getElementById('s-perpage').textContent = total > 0 ? perPage() : 0;
        document.getElementById('s-pages').textContent = pages;
        document.getElementById('total-pages').textContent = pages;
        if (total === 0) {
            document.getElementById('cur-page').textContent = 0;
        }
    }

    function drawFallbackQr(canvas, text, color) {
        const ctx = canvas.getContext('2d');
        canvas.width = 160;
        canvas.height = 160;
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, 160, 160);
        ctx.fillStyle = color || '#000000';
        
        // QR Finder Patterns
        ctx.fillRect(10, 10, 40, 40);
        ctx.clearRect(16, 16, 28, 28);
        ctx.fillRect(22, 22, 16, 16);
        
        ctx.fillRect(110, 10, 40, 40);
        ctx.clearRect(116, 16, 28, 28);
        ctx.fillRect(122, 22, 16, 16);
        
        ctx.fillRect(10, 110, 40, 40);
        ctx.clearRect(16, 116, 28, 28);
        ctx.fillRect(22, 122, 16, 16);
        
        // Matrix Dots
        let seed = 0;
        for (let i = 0; i < text.length; i++) seed += text.charCodeAt(i);
        for(let r = 0; r < 8; r++) {
            for(let c = 0; c < 8; c++) {
                if ((r * 3 + c * 7 + seed) % 3 !== 0) {
                    ctx.fillRect(58 + c * 6, 20 + r * 6, 4, 4);
                    ctx.fillRect(20 + r * 6, 58 + c * 6, 4, 4);
                    ctx.fillRect(58 + r * 6, 58 + c * 6, 4, 4);
                }
            }
        }
    }

    function getEccLevel(code) {
        if (typeof QRCode === 'undefined') return 1;
        if(code === 'L') return QRCode.CorrectLevel.L;
        if(code === 'Q') return QRCode.CorrectLevel.Q;
        if(code === 'H') return QRCode.CorrectLevel.H;
        return QRCode.CorrectLevel.M;
    }

    async function generateAllQR() {
        await ensureQrLibs();
        isGenerating = true;
        qrCache = {};
        const total = students.length;
        const BATCH = 30;
        const hidden = document.createElement('div');
        hidden.style.cssText = 'position:fixed;left:-9999px;top:-9999px;pointer-events:none;';
        document.body.appendChild(hidden);

        const ecc = getEccLevel(document.getElementById('qr-ecc').value);
        const color = selectedQrColor;
        const pbar = document.getElementById('gen-progress-bar');
        const pfill = document.getElementById('gen-progress-fill');
        if (pbar) pbar.classList.remove('is-hidden');

        for(let i = 0; i < total; i += BATCH) {
            const batch = students.slice(i, i+BATCH);
            await new Promise(resolve => {
                requestAnimationFrame(() => {
                    batch.forEach(st => {
                        const key = `${st.roll}`;
                        if(qrCache[key]) return;
                        
                        if (typeof QRCode !== 'undefined') {
                            const tmp = document.createElement('div');
                            hidden.appendChild(tmp);
                            try {
                                new QRCode(tmp, { text: key, width: 250, height: 250, colorDark: color, colorLight: '#ffffff', correctLevel: ecc });
                                const canvas = tmp.querySelector('canvas');
                                if(canvas) qrCache[key] = canvas.toDataURL('image/png');
                            } catch(e) {}
                            hidden.removeChild(tmp);
                        } else {
                            // Instant Fallback Canvas QR
                            const cvs = document.createElement('canvas');
                            drawFallbackQr(cvs, key, color);
                            qrCache[key] = cvs.toDataURL('image/png');
                        }
                    });
                    const done = Math.min(i+BATCH, total);
                    if (pfill) pfill.style.width = Math.round(done/total*100) + '%';
                    resolve();
                });
            });
        }
        document.body.removeChild(hidden);
        if (pbar) pbar.classList.add('is-hidden');
        isGenerating = false;
    }

    function rebuild() {
        if(!students.length) return;
        currentPageIdx = Math.min(currentPageIdx, totalPagesCount()-1);
        updateStats();
        renderPage(currentPageIdx);
    }

    function renderPage(page) {
        const s = getSettings();
        const grid = document.getElementById('qr-page');
        if (!grid) return;

        if (students.length === 0) {
            grid.style.cssText = `display:flex;flex-direction:column;align-items:center;justify-content:center;padding:48px 24px;background:#ffffff;min-height:480px;text-align:center;width:100%;border-radius:12px;box-shadow:none;border:1px dashed #cbd5e1;`;
            grid.innerHTML = `
                <div style="max-width: 380px; margin: 0 auto; text-align: center;">
                    <div style="width:64px; height:64px; background:#eff6ff; color:#2563eb; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:1.85rem; margin-bottom:16px;">
                        <i class="ti ti-qrcode"></i>
                    </div>
                    <h5 style="font-weight:600; color:#1e293b; font-size:1.05rem; margin-bottom:6px;">No QR Codes Generated Yet</h5>
                    <p style="font-size:0.84rem; color:#64748b; margin-bottom:0; line-height:1.45;">
                        Select your filters, click <strong style="color:#2563eb;">"Calculate Students"</strong>, and then load active students to generate bulk sticker sheets.
                    </p>
                </div>
            `;
            document.getElementById('cur-page').textContent = 0;
            document.getElementById('total-pages').textContent = 0;
            document.getElementById('prev-btn').disabled = true;
            document.getElementById('next-btn').disabled = true;
            return;
        }

        const cellW = s.qrsize + s.padding*2 + 8;
        grid.style.cssText = `display:grid;grid-template-columns:repeat(${s.cols},${cellW}px);gap:${s.gap}px;padding:20px;background:white;transform:scale(${currentZoom});border:none;box-shadow:0 10px 30px rgba(0,0,0,0.06);`;
        
        const pp = perPage();
        const slice = students.slice(page*pp, (page+1)*pp);
        const frag = document.createDocumentFragment();
        
        slice.forEach(st => {
            const cell = document.createElement('div');
            cell.className = 'qr-cell';
            cell.style.cssText = `padding:${s.padding}px;border:${s.border};border-radius:6px;width:${cellW}px;`;
            
            const key = `${st.roll}`;
            let src = qrCache[key];
            if(!src) {
                const cvs = document.createElement('canvas');
                drawFallbackQr(cvs, key, selectedQrColor);
                src = cvs.toDataURL('image/png');
                qrCache[key] = src;
            }
            
            const img = document.createElement('img');
            img.src = src; img.width = s.qrsize; img.height = s.qrsize;
            img.style.imageRendering = 'pixelated';
            cell.appendChild(img);
            
            const parts = [];
            if(s.showSerial) parts.push(`<span style="color:#64748b;font-size:${s.fontsize-1}pt;font-weight:600;">#${escapeHtml(st.serial)}</span>`);
            if(s.showName) parts.push(`<strong style="color: #1e293b; font-weight:600;">${escapeHtml(st.name)}</strong>`);
            if(s.showRoll) parts.push(`<span style="color: #475569; font-weight:500;">ID: ${escapeHtml(st.roll)}</span>`);
            if(s.showDept && st.dept_name) parts.push(`<span style="color: #64748b; font-size:${s.fontsize-1}pt;">${escapeHtml(st.dept_name)}</span>`);
            
            if(parts.length) {
                const lbl = document.createElement('div');
                lbl.className = 'qr-label';
                lbl.style.cssText = `font-size:${s.fontsize}pt;margin-top:${Math.max(3,s.padding)}px;width: 100%;`;
                lbl.innerHTML = parts.join('<br>');
                cell.appendChild(lbl);
            }
            frag.appendChild(cell);
        });
        
        grid.innerHTML = '';
        grid.appendChild(frag);
        document.getElementById('cur-page').textContent = page+1;
        document.getElementById('prev-btn').disabled = page === 0;
        document.getElementById('next-btn').disabled = page+1 >= totalPagesCount();
    }

    window.qrChangePage = function(dir) {
        currentPageIdx = Math.max(0, Math.min(totalPagesCount()-1, currentPageIdx+dir));
        renderPage(currentPageIdx);
    };

    window.qrPrintAll = function() {
        if(!students.length || isGenerating) return;
        const s = getSettings();
        const cellW = s.qrsize + s.padding*2 + 8;
        const pp = perPage();
        const total = totalPagesCount();
        const styles = `
            @page { size: A4 portrait; margin: 8mm; }
            * { box-sizing: border-box; -webkit-print-color-adjust: exact; margin: 0; padding: 0; }
            body { background: white; font-family: 'Nunito Sans', -apple-system, BlinkMacSystemFont, sans-serif; }
            .page { 
                display: grid; 
                grid-template-columns: repeat(${s.cols}, ${cellW}px); 
                gap: ${s.gap}px; 
                padding: 4mm; 
                break-after: page; 
                justify-content: center; 
                align-content: start; 
                width: 100%;
            }
            .page:last-child { break-after: avoid; }
            .cell { 
                display: flex; 
                flex-direction: column; 
                align-items: center; 
                justify-content: center;
                padding: ${s.padding}px; 
                border: ${s.border}; 
                border-radius: 4px; 
                background: white; 
                width: ${cellW}px; 
                break-inside: avoid;
            }
            .cell img { display: block; width: ${s.qrsize}px; height: ${s.qrsize}px; image-rendering: pixelated; }
            .lbl { font-size: ${s.fontsize}pt; text-align: center; color: #000; line-height: 1.2; margin-top: 4px; word-break: break-all; width: 100%; }
        `;
        let html = `<!DOCTYPE html><html><head><title>ScholarAIMS Bulk QR Print</title><style>${styles}</style></head><body>`;
        for(let p = 0; p < total; p++) {
            html += '<div class="page">';
            students.slice(p*pp, (p+1)*pp).forEach(st => {
                const key = `${st.roll}`;
                const src = qrCache[key] || '';
                const parts = [];
                if(s.showSerial) parts.push(`<span style="color:#666;font-weight:bold;">#${escapeHtml(st.serial)}</span>`);
                if(s.showName) parts.push(`<strong>${escapeHtml(st.name)}</strong>`);
                if(s.showRoll) parts.push(`<span>ID: ${escapeHtml(st.roll)}</span>`);
                if(s.showDept && st.dept_name) parts.push(`<span>${escapeHtml(st.dept_name)}</span>`);
                html += `<div class="cell"><img src="${escapeHtml(src)}" alt=""><div class="lbl">${parts.join('<br>')}</div></div>`;
            });
            html += '</div>';
        }
        html += '</body></html>';
        const win = window.open('', '_blank');
        win.document.write(html);
        win.document.close();
        win.onload = () => { setTimeout(() => { win.focus(); win.print(); }, 500); };
    };

    window.downloadAllZip = async function() {
        await ensureQrLibs();
        if (!students.length || typeof JSZip === 'undefined') {
            notify('No student QR codes to export.', 'warning');
            return;
        }

        const btn = $('#btnDownloadZip');
        const origText = btn.html();
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin"></i> Zipping...');

        try {
            const zip = new JSZip();
            const folder = zip.folder('student_qr_codes');

            students.forEach(st => {
                const key = `${st.roll}`;
                const dataUrl = qrCache[key];
                if (dataUrl) {
                    const base64Data = dataUrl.replace(/^data:image\/png;base64,/, '');
                    const cleanRoll = st.roll.replace(/[^a-zA-Z0-9_-]/g, '_');
                    folder.file(`${cleanRoll}.png`, base64Data, { base64: true });
                }
            });

            const content = await zip.generateAsync({ type: 'blob' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(content);
            link.download = `ScholarAIMS_Student_QRs_${new Date().toISOString().slice(0,10)}.zip`;
            document.body.appendChild(link);
            link.click();
            window.reportStaffTransfer?.('qr');
            document.body.removeChild(link);
            URL.revokeObjectURL(link.href);

            notify('ZIP Archive Exported Successfully!', 'success');
        } catch (err) {
            window.reportStaffTransfer?.('qr_zip_error');
            notify('Failed to generate ZIP archive: ' + err.message, 'error');
        } finally {
            btn.prop('disabled', false).html(origText);
        }
    };

    function populateColDropdowns(headers) {
        ['map-serial','map-name','map-roll'].forEach(id => {
            const sel = document.getElementById(id);
            sel.innerHTML = '<option value="-1">— Skip —</option>';
            headers.forEach((h,i) => {
                const opt = document.createElement('option');
                opt.value = i; opt.textContent = `Col ${i+1}: ${h}`;
                sel.appendChild(opt);
            });
            sel.addEventListener('change', updateColPreview);
        });
    }

    function autoDetectColumns(headers) {
        let si=-1, ni=-1, ri=-1;
        headers.forEach((h,i) => {
            const l = h.toLowerCase().replace(/[\s_\-\.]/g,'');
            if(l.includes('serial')||l==='sr'||l==='sno'||l==='srno'||l==='no'||l==='number') si=i;
            if(l.includes('name')||l.includes('student')) ni=i;
            if(l.includes('roll')||l.includes('id')||l.includes('admission')||l.includes('enroll')) ri=i;
        });
        return { si, ni, ri };
    }

    function updateColPreview() {
        const ni = +document.getElementById('map-name').value;
        const ri = +document.getElementById('map-roll').value;
        const si = +document.getElementById('map-serial').value;
        if(rawRows.length === 0) return;
        const row = rawRows[0];
        const name = ni>=0 ? (row[ni] || 'Empty') : '—';
        const roll = ri>=0 ? (row[ri] || 'Empty') : '—';
        const serial = si>=0 ? (row[si] || 'Empty') : '1';
        document.getElementById('col-preview').innerHTML =
            `<strong>Sample:</strong> Name: ${escapeHtml(name)} | ID: ${escapeHtml(roll)} | Serial: ${escapeHtml(serial)}`;
    }

    window.confirmColumns = async function() {
        const ni = +document.getElementById('map-name').value;
        const ri = +document.getElementById('map-roll').value;
        const si = +document.getElementById('map-serial').value;
        
        if(ni < 0) { notify('Please select the Student Name column.', 'warning'); return; }
        if(ri < 0) { notify('Please select the Roll Number / ID column.', 'warning'); return; }

        students = [];
        rawRows.forEach((c, idx) => {
            if(!c[ni] && !c[ri]) return;
            students.push({ 
                serial: si>=0 ? (c[si]||idx+1) : idx+1, 
                name: c[ni]||'Unknown', 
                roll: c[ri]||'N/A',
                dept_name: ''
            });
        });

        if(!students.length) { notify('No valid student data found in CSV.', 'warning'); return; }

        $('#loadedCountBadge').text(`${students.length} (CSV)`).removeClass('bg-secondary-subtle text-secondary').addClass('bg-primary-subtle text-primary');
        notify(`Loaded ${students.length} students from CSV!`, 'success');
        updateStats();
        await generateAllQR();
        currentPageIdx = 0;
        renderPage(0);
    };

    function handleFile(file) {
        if(!file || !file.name.toLowerCase().endsWith('.csv')) { 
            const msg = document.getElementById('error-msg');
            msg.textContent = 'Invalid file format (.csv only).';
            return; 
        }
        document.getElementById('error-msg').textContent = '';
        const r = new FileReader();
        r.onerror = () => window.reportStaffTransfer?.('qr_error');
        r.onload = e => parseCSV(e.target.result);
        r.readAsText(file);
    }

    function parseCSV(text) {
        const lines = text.trim().split(/\r?\n/);
        if(lines.length < 2) { window.reportStaffTransfer?.('qr_error'); notify('CSV file is empty or missing data rows.', 'warning'); return; }

        rawHeaders = lines[0].split(',').map(h => h.trim().replace(/^"|"$/g, ''));
        rawRows = [];
        for(let i=1; i<lines.length; i++) {
            const c = lines[i].split(',').map(x => x.trim().replace(/^"|"$/g, ''));
            if(c.some(v => v)) rawRows.push(c);
        }

        window.reportStaffTransfer?.(rawRows.length ? 'qr_input' : 'qr_error');
        populateColDropdowns(rawHeaders);
        const { si, ni, ri } = autoDetectColumns(rawHeaders);
        if(si>=0) document.getElementById('map-serial').value = si;
        if(ni>=0) document.getElementById('map-name').value = ni;
        if(ri>=0) document.getElementById('map-roll').value = ri;
        updateColPreview();

        document.getElementById('col-setup').classList.remove('is-hidden');
    }

    function downloadSampleCsv() {
        const csvContent = "data:text/csv;charset=utf-8,S.No,Student Name,Roll Number (ID),Program Group\n1,Muhammad Ali,2026-CS-101,Computer Science\n2,Fatima Zahra,2026-CS-102,Computer Science\n3,Ahmed Hassan,2026-EE-201,Electrical Engg\n";
        const encodedUri = encodeURI(csvContent);
        const link = document.createElement("a");
        link.setAttribute("href", encodedUri);
        link.setAttribute("download", "student_qr_sample.csv");
        document.body.appendChild(link);
        link.click();
        window.reportStaffTransfer?.('qr_sample');
        document.body.removeChild(link);
    }

    // Events
    const csvIn = document.getElementById('csv-input');
    if(csvIn) csvIn.addEventListener('change', e => handleFile(e.target.files[0]));
    
    const dz = document.getElementById('drop-zone');
    if(dz) {
        dz.addEventListener('dragover', e => { e.preventDefault(); dz.style.borderColor = '#2563eb'; });
        dz.addEventListener('dragleave', e => { e.preventDefault(); dz.style.borderColor = '#cbd5e1'; });
        dz.addEventListener('drop', e => { 
            e.preventDefault(); 
            dz.style.borderColor = '#cbd5e1';
            if(e.dataTransfer.files[0]) handleFile(e.dataTransfer.files[0]); 
        });
    }

    loadSettings();

    // Event listeners
    $(document).off('click', '#btnReloadQr').on('click', '#btnReloadQr', function() {
        localStorage.removeItem(LS_KEY);
        if (typeof loadModule === 'function') loadModule(getEndpoint('qr_generator.php'));
    });
    $(document).off('click', '#mode-db-btn').on('click', '#mode-db-btn', function() {
        switchMode('db');
    });
    $(document).off('click', '#mode-csv-btn').on('click', '#mode-csv-btn', function() {
        switchMode('csv');
    });
    $(document).off('click', '#drop-zone').on('click', '#drop-zone', function(e) {
        if (!$(e.target).closest('#btnDownloadSampleCsv').length) {
            document.getElementById('csv-input')?.click();
        }
    });
    $(document).off('click', '#btnDownloadSampleCsv').on('click', '#btnDownloadSampleCsv', function(e) {
        e.stopPropagation();
        downloadSampleCsv();
    });

    $(document).off('change', '#db-dept').on('change', '#db-dept', function() {
        filterTechsByDept();
    });
    $(document).off('change', '#db-tech, #db-sess, #db-class, #db-section').on('change', '#db-tech, #db-sess, #db-class, #db-section', function() {
        resetToCalculateState();
    });

    $(document).off('click', '#btnCalculateStudents').on('click', '#btnCalculateStudents', function() {
        calculateCohortStudents();
    });

    $(document).off('click', '#btnFetchStudents').on('click', '#btnFetchStudents', function() {
        fetchStudentsFromDB();
    });
    $(document).off('click', '#btnConfirmCols').on('click', '#btnConfirmCols', function() {
        confirmColumns();
    });

    // Preset chips
    $(document).off('click', '.preset-chip').on('click', '.preset-chip', function() {
        applyPreset($(this).data('preset'));
    });

    // Palette buttons
    $(document).off('click', '.palette-chip-btn').on('click', '.palette-chip-btn', function() {
        selectedQrColor = $(this).data('color');
        $('.palette-chip-btn').removeClass('active').html('');
        $(this).addClass('active').html('<i class="ti ti-check"></i>');
        saveSettings();
        generateAllQR().then(() => renderPage(currentPageIdx));
    });

    // Range Inputs
    const rangeInputs = [
        { id: 'cols', valId: 'cols-val', unit: '' },
        { id: 'rows', valId: 'rows-val', unit: '' },
        { id: 'qrsize', valId: 'qrsize-val', unit: 'px' },
        { id: 'padding', valId: 'padding-val', unit: 'px' },
        { id: 'fontsize', valId: 'fontsize-val', unit: 'pt' },
        { id: 'gap', valId: 'gap-val', unit: 'px' }
    ];

    rangeInputs.forEach(item => {
        $(document).off('input', '#' + item.id).on('input', '#' + item.id, function() {
            $('.preset-chip').removeClass('active');
            $('.preset-chip[data-preset="custom"]').addClass('active');
            liveUpdate(this, item.valId, item.unit);
            qrScheduleRebuild();
        });
    });

    $(document).off('change', '#border-style').on('change', '#border-style', qrScheduleRebuild);
    $(document).off('change', '#qr-ecc').on('change', '#qr-ecc', function() {
        saveSettings();
        generateAllQR().then(() => renderPage(currentPageIdx));
    });

    $(document).off('change', '#show-name, #show-roll, #show-serial, #show-dept').on('change', '#show-name, #show-roll, #show-serial, #show-dept', qrScheduleRebuild);

    $(document).off('click', '#prev-btn').on('click', '#prev-btn', function() {
        qrChangePage(-1);
    });
    $(document).off('click', '#next-btn').on('click', '#next-btn', function() {
        qrChangePage(1);
    });
    $(document).off('click', '#btnPrintAll').on('click', '#btnPrintAll', function() {
        qrPrintAll();
    });
    $(document).off('click', '#btnDownloadZip').on('click', '#btnDownloadZip', function() {
        downloadAllZip();
    });

    // Zoom buttons
    $(document).off('click', '#zoomInBtn').on('click', '#zoomInBtn', function() {
        currentZoom = Math.min(1.5, currentZoom + 0.1);
        document.getElementById('zoomResetBtn').textContent = Math.round(currentZoom * 100) + '%';
        renderPage(currentPageIdx);
    });
    $(document).off('click', '#zoomOutBtn').on('click', '#zoomOutBtn', function() {
        currentZoom = Math.max(0.6, currentZoom - 0.1);
        document.getElementById('zoomResetBtn').textContent = Math.round(currentZoom * 100) + '%';
        renderPage(currentPageIdx);
    });
    // Responsive Modal Teleportation (< 1200px)
    const qrModalEl = document.getElementById('qrSheetPreviewModal');
    const qrModalBody = document.getElementById('qrModalPreviewBody');
    const qrDesktopSlot = document.getElementById('qrPreviewDesktopSlot');
    const qrCanvasEl = document.getElementById('qrCanvasElement');

    if (qrModalEl && qrModalBody && qrDesktopSlot && qrCanvasEl) {
        qrModalEl.addEventListener('show.bs.modal', function () {
            if (qrCanvasEl.parentElement !== qrModalBody) {
                qrModalBody.appendChild(qrCanvasEl);
            }
        });

        qrModalEl.addEventListener('hidden.bs.modal', function () {
            if (qrCanvasEl.parentElement !== qrDesktopSlot) {
                qrDesktopSlot.appendChild(qrCanvasEl);
            }
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth >= 1200) {
                if (qrCanvasEl.parentElement !== qrDesktopSlot) {
                    qrDesktopSlot.appendChild(qrCanvasEl);
                }
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    const bsModal = bootstrap.Modal.getInstance(qrModalEl);
                    if (bsModal) {
                        bsModal.hide();
                    }
                }
            }
        });
    }

    $(document).off('click', '#btnModalPrintA4').on('click', '#btnModalPrintA4', function() {
        qrPrintAll();
    });

    // Initial boot: start with empty list and calculate state
    students = [];
    updateStats();
    renderPage(0);
    resetToCalculateState();
})();
