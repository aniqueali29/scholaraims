/**
 * ScholarAIMS - Student ID Card Designer Studio Script
 * Handles real-time DOM preview canvas synchronization, dynamic palette presets,
 * signature uploads, card flip rotation, dirty tracking, and batch printing.
 */

(function() {
    const themePresets = {
        classic: {
            header_bg_color: '#1e3a8a',
            header_text_color: '#ffffff',
            accent_color: '#2563eb',
            card_bg_color: '#ffffff',
            footer_bg_color: '#1e3a8a',
            footer_text_color: '#ffffff',
            border_color: '#1e3a8a',
            logo_bg_color: '#ffffff',
            back_footer_bg_color: '#1e3a8a',
            back_footer_text_color: '#ffffff'
        },
        emerald: {
            header_bg_color: '#065f46',
            header_text_color: '#ffffff',
            accent_color: '#059669',
            card_bg_color: '#ffffff',
            footer_bg_color: '#065f46',
            footer_text_color: '#ffffff',
            border_color: '#065f46',
            logo_bg_color: '#ffffff',
            back_footer_bg_color: '#065f46',
            back_footer_text_color: '#ffffff'
        },
        indigo: {
            header_bg_color: '#312e81',
            header_text_color: '#ffffff',
            accent_color: '#0284c7',
            card_bg_color: '#f8fafc',
            footer_bg_color: '#312e81',
            footer_text_color: '#ffffff',
            border_color: '#312e81',
            logo_bg_color: '#ffffff',
            back_footer_bg_color: '#312e81',
            back_footer_text_color: '#ffffff'
        },
        crimson: {
            header_bg_color: '#881337',
            header_text_color: '#ffffff',
            accent_color: '#e11d48',
            card_bg_color: '#ffffff',
            footer_bg_color: '#881337',
            footer_text_color: '#ffffff',
            border_color: '#881337',
            logo_bg_color: '#ffffff',
            back_footer_bg_color: '#881337',
            back_footer_text_color: '#ffffff'
        },
        slate: {
            header_bg_color: '#0f172a',
            header_text_color: '#ffffff',
            accent_color: '#0891b2',
            card_bg_color: '#ffffff',
            footer_bg_color: '#0f172a',
            footer_text_color: '#ffffff',
            border_color: '#0f172a',
            logo_bg_color: '#ffffff',
            back_footer_bg_color: '#0f172a',
            back_footer_text_color: '#ffffff'
        }
    };

    let initialFormSnapshot = null;

    function getCsrfToken() {
        const wrap = document.querySelector('.id-builder-wrap') || document.querySelector('[data-csrf-token]');
        if (wrap && wrap.dataset && wrap.dataset.csrfToken) return wrap.dataset.csrfToken;
        const input = document.querySelector('input[name="csrf_token"]');
        if (input && input.value) return input.value;
        return window.idCardBuilderCsrfToken || window.csrfToken || '';
    }

    function flipCard(e) {
        if (e && typeof e.preventDefault === 'function') {
            e.preventDefault();
        }
        const container = document.getElementById('pvCardContainer');
        if (container) {
            container.classList.toggle('is-flipped');
        }
    }
    window.flipIdCard = flipCard;

    function setVisible(el, visible) {
        if (el) el.classList.toggle('is-hidden', !visible);
    }

    function safeColor(value, fallback) {
        return /^#[a-f0-9]{3}([a-f0-9]{3})?$/i.test(value || '') ? value : fallback;
    }

    function applyPreviewTheme(values) {
        const theme = document.getElementById('idCardPreviewTheme');
        if (!theme) return;

        const border = values.showBorder ? `2px solid ${values.borderColor}` : '1px solid #e2e8f0';
        const logoBox = values.showLogoBg
            ? `background:${values.logoBg};border:1px solid #dde3ef;`
            : 'background:transparent;border:none;box-shadow:none;';

        theme.textContent = `
            #pvHeader{background:${values.headerBg};color:${values.headerText}}
            #pvInstName,#pvTitle{color:${values.headerText}}
            #pvFooterBox{background:${values.footerBg}}
            #pvFooter{color:${values.footerText}}
            #pvPhotoFrame{border-color:${values.headerBg}}
            #pvActiveChip{background:${values.headerBg}}
            #pvLogoBox{${logoBox}}
            #pvLogoBox i{color:${values.headerBg}}
            #pvCardFront{background:${values.cardBg};border:${border}}
            #pvCardBack{border:${border}}
            #backHdr{color:${values.headerBg};border-color:${values.headerBg}}
            #backFoot{background:${values.backFooterBg}}
            #pvBackFooterText{color:${values.backFooterText}}
            #pvSigImgWrap{height:${values.signatureHeight}px}
            #pvSigText{color:${values.headerBg}}
            .info-lbl{color:${values.accent}}
        `;
    }

    function getFormSnapshot() {
        const form = document.getElementById('idCardForm');
        if (!form) return '';
        const entries = [];
        const elements = form.querySelectorAll('input:not([type="file"]), select, textarea');
        elements.forEach(el => {
            if (el.type === 'checkbox') {
                entries.push(`${el.name}=${el.checked}`);
            } else {
                entries.push(`${el.name}=${el.value}`);
            }
        });
        return entries.join('&');
    }

    function updateDirtyState() {
        const current = getFormSnapshot();
        const isDirty = initialFormSnapshot !== null && current !== initialFormSnapshot;
        const statusContainer = document.getElementById('idDirtyStatus');
        const resetBtn = document.getElementById('idResetBtn');
        
        if (statusContainer) {
            if (isDirty) {
                statusContainer.innerHTML = `<span class="status-indicator status-dirty"><i class="ti ti-alert-circle"></i> Unsaved changes</span>`;
            } else {
                statusContainer.innerHTML = `<span class="status-indicator status-saved"><i class="ti ti-circle-check"></i> All changes saved</span>`;
            }
        }
        if (resetBtn) {
            resetBtn.disabled = !isDirty;
        }
    }

    function updatePreview() {
        const form = document.getElementById('idCardForm');
        if (!form) return;
        const fd = new FormData(form);
        
        // UI Elements
        const pvCardFront = document.getElementById('pvCardFront');
        const pvCardBack = document.getElementById('pvCardBack');
        const pvHeader = document.getElementById('pvHeader');
        const pvTitle = document.getElementById('pvTitle');
        const pvValidLabel = document.getElementById('pvValidLabel');
        const pvFooter = document.getElementById('pvFooter');
        const pvSig = document.getElementById('pvSig');
        const pvPhotoCol = document.getElementById('pvPhotoCol');
        const pvQrCol = document.getElementById('pvQrCol');
        const pvLogoBox = document.getElementById('pvLogoBox');
        const pvWatermark = document.getElementById('pvWatermark');
        const b_hdr = document.getElementById('backHdr');
        const b_foot = document.getElementById('backFoot');
        
        // Toggles
        setVisible(pvPhotoCol, !!fd.get('show_photo'));
        setVisible(pvQrCol, !!fd.get('show_qr'));
        setVisible(pvLogoBox, !!fd.get('show_logo'));
        setVisible(pvWatermark, !!fd.get('show_logo'));
        
        setVisible(document.getElementById('pvRollRow'), !!fd.get('show_roll'));
        setVisible(document.getElementById('pvDeptRow'), !!fd.get('show_department'));
        setVisible(document.getElementById('pvProgRow'), !!fd.get('show_program'));

        // Logo Swap
        const logoImg = document.getElementById('pvLogoImg');
        const wmImg = document.getElementById('pvWatermarkImg');
        const logoStyle = fd.get('logo_style');
        if (logoImg && wmImg) {
            const newSrc = logoStyle === 'small' ? logoImg.dataset.small : logoImg.dataset.main;
            logoImg.src = newSrc;
            wmImg.src = newSrc;
        }
        
        // Text Front
        if (pvTitle) pvTitle.innerText = fd.get('card_title') || '';
        if (pvValidLabel) pvValidLabel.innerText = fd.get('validity_label') || '';
        if (pvFooter) pvFooter.innerText = fd.get('footer_text') || '';
        if (pvSig) pvSig.innerText = fd.get('signature_label') || '';
        
        // Text Back
        const pvBackTerms = document.getElementById('pvBackTerms');
        if (pvBackTerms) pvBackTerms.innerText = fd.get('back_terms') || '';
        setVisible(document.getElementById('pvBackSessRow'), !!fd.get('show_back_session'));
        
        // Dynamic Expiry Calculation for Preview
        const expMonths = parseInt(fd.get('expiry_months') || 24);
        const issueDate = new Date();
        const expiryDate = new Date();
        expiryDate.setMonth(issueDate.getMonth() + expMonths);
        
        const formatDate = (date) => {
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            return months[date.getMonth()] + ' ' + date.getDate() + ', ' + date.getFullYear();
        };
        
        const pvBackDateRow = document.getElementById('pvBackDateRow');
        if (pvBackDateRow) {
            pvBackDateRow.innerHTML = `Issued: ${formatDate(issueDate)} | Expires: ${formatDate(expiryDate)}`;
        }
        
        setVisible(document.getElementById('pvBackDateRow'), !!fd.get('show_back_dates'));
        setVisible(document.getElementById('pvBackAddrRow'), !!fd.get('show_back_address'));
        setVisible(document.getElementById('pvBackPhone'), !!fd.get('show_back_phone'));
        setVisible(document.getElementById('pvBackFeesRow'), !!fd.get('show_back_fees'));
        const feeFilterCont = document.getElementById('feeFilterContainer');
        setVisible(feeFilterCont, !!fd.get('show_back_fees'));
        
        const pvBackFooterText = document.getElementById('pvBackFooterText');
        if (pvBackFooterText) pvBackFooterText.innerText = fd.get('back_footer_text') || '';
        
        // Colors
        applyPreviewTheme({
            headerBg: safeColor(fd.get('header_bg_color'), '#1e3a8a'),
            headerText: safeColor(fd.get('header_text_color'), '#ffffff'),
            cardBg: safeColor(fd.get('card_bg_color'), '#ffffff'),
            accent: safeColor(fd.get('accent_color'), '#2563eb'),
            footerBg: safeColor(fd.get('footer_bg_color'), '#1e3a8a'),
            footerText: safeColor(fd.get('footer_text_color'), '#ffffff'),
            borderColor: safeColor(fd.get('border_color'), '#000000'),
            logoBg: safeColor(fd.get('logo_bg_color'), '#ffffff'),
            backFooterBg: safeColor(fd.get('back_footer_bg_color'), '#1e3a8a'),
            backFooterText: safeColor(fd.get('back_footer_text_color'), '#ffffff'),
            signatureHeight: Math.max(10, Math.min(100, parseInt(fd.get('signature_height') || 30, 10))),
            showBorder: !!fd.get('show_border'),
            showLogoBg: !!fd.get('show_logo_bg')
        });

        updateDirtyState();
    }

    function applyPreset(presetKey) {
        const palette = themePresets[presetKey];
        if (!palette) return;

        const form = document.getElementById('idCardForm');
        if (!form) return;

        Object.keys(palette).forEach(name => {
            const input = form.querySelector(`[name="${name}"]`);
            if (input) {
                input.value = palette[name];
            }
        });

        document.querySelectorAll('.preset-card').forEach(card => {
            card.classList.toggle('active', card.dataset.preset === presetKey);
        });

        updatePreview();
    }

    function handleIdCardDesignerChange(target) {
        if (!target || !target.matches('input, select, textarea')) return;

        if (target.name === 'signature_img') {
            previewSigFile(target);
            updateDirtyState();
            return;
        }

        if (target.name === 'signature_height') {
            const sigHVal = document.getElementById('sigHVal');
            if (sigHVal) sigHVal.innerText = target.value + 'px';
        }

        if (target.type === 'color') {
            document.querySelectorAll('.preset-card').forEach(c => c.classList.remove('active'));
        }

        updatePreview();
    }

    window.previewSigFile = function(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const imgWrap = document.getElementById('pvSigImgWrap');
                if (imgWrap) {
                    imgWrap.innerHTML = `<img src="${e.target.result}" id="pvSigImg" alt="Signature">`;
                }
            };
            reader.readAsDataURL(input.files[0]);
        }
    };

    window.openSampleIdCardPrint = function() {
        let base = (typeof getAppBasePath === 'function') ? getAppBasePath() : '';
        if (!base && window.location.pathname.includes('/scholaraims')) {
            base = '/scholaraims';
        }
        const printUrl = (base ? base + '/' : '/') + 'print-id-cards?sample=1';
        window.open(printUrl, '_blank');
    };

    // Tab Switching & Global Event Listeners
    document.addEventListener('click', function(e) {
        const tabBtn = e.target.closest('.id-tab-btn');
        if (tabBtn) {
            const tabTarget = tabBtn.dataset.tab;
            document.querySelectorAll('.id-tab-btn').forEach(b => {
                b.classList.remove('active');
                b.setAttribute('aria-selected', 'false');
            });
            document.querySelectorAll('.id-tab-pane').forEach(p => p.classList.remove('active'));
            
            tabBtn.classList.add('active');
            tabBtn.setAttribute('aria-selected', 'true');
            const pane = document.getElementById(tabTarget);
            if (pane) pane.classList.add('active');
            return;
        }

        const presetCard = e.target.closest('.preset-card');
        if (presetCard) {
            applyPreset(presetCard.dataset.preset);
            return;
        }

        const actionEl = e.target.closest('[data-id-card-action]');
        if (actionEl && actionEl.dataset.idCardAction === 'flip-card') {
            flipCard();
        }
    });

    // Reset Discard button
    document.getElementById('idResetBtn')?.addEventListener('click', function() {
        if (!initialFormSnapshot) return;
        const form = document.getElementById('idCardForm');
        if (!form) return;

        const params = new URLSearchParams(initialFormSnapshot);
        form.querySelectorAll('input:not([type="file"]), select, textarea').forEach(el => {
            if (el.type === 'checkbox') {
                el.checked = params.get(el.name) === 'true';
            } else if (params.has(el.name)) {
                el.value = params.get(el.name);
            }
        });

        const sigHVal = document.getElementById('sigHVal');
        const sigRange = form.querySelector('[name="signature_height"]');
        if (sigHVal && sigRange) sigHVal.innerText = sigRange.value + 'px';

        updatePreview();
    });

    const idCardForm = document.getElementById('idCardForm');
    if (idCardForm) {
        idCardForm.addEventListener('input', function(e) {
            handleIdCardDesignerChange(e.target);
        });
        idCardForm.addEventListener('change', function(e) {
            handleIdCardDesignerChange(e.target);
        });
    }

    // Initial update & snapshot
    initialFormSnapshot = getFormSnapshot();
    updatePreview();

    function filterTechsByDept() {
        const deptId = $('#printDept').val();
        $('#printTech option').each(function() {
            const techDeptId = $(this).data('dept');
            if (!deptId || !techDeptId || techDeptId == deptId) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
        if ($('#printTech option:selected').is(':hidden')) {
            $('#printTech').val('');
        }
    }

    $('#printDept').on('change', filterTechsByDept);
    $('#listingForm').on('change', 'select', loadStudents);
    $(document).on('change', '#selectAllStudents', function() {
        toggleAllStudents(this);
    });
    $(document).on('click', '#printSelectedBtn', printSelected);

    // AJAX Save Designer
    $('#idCardForm').on('submit', function(e) {
        e.preventDefault();
        const btn = $('#saveIdBtn');
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin"></i> Saving...');
        
        const formData = new FormData(this);
        
        $.ajax({
            url: 'id_card_builder.php?ajax=1',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(resp) {
                if (resp.success) {
                    if (typeof showToast === 'function') showToast('Identity Card Design Saved Successfully!', 'success');
                    initialFormSnapshot = getFormSnapshot();
                    updateDirtyState();
                    if (formData.get('signature_img') && formData.get('signature_img').size > 0) {
                        setTimeout(() => {
                            if (typeof loadModule === 'function') loadModule('id_card_builder.php');
                        }, 1200);
                    }
                } else {
                    if (typeof showToast === 'function') showToast('Error: ' + (resp.message || 'Failed to save'), 'error');
                }
            },
            error: () => { if (typeof showToast === 'function') showToast('Server unreachable.', 'error'); },
            complete: () => { btn.prop('disabled', false).html('<i class="ti ti-device-floppy"></i> Save Card Config'); }
        });
    });

    function loadStudents() {
        const deptId = $('#printDept').val();
        const techId = $('#printTech').val();
        const sessId = $('#printSess').val();
        const feeFilt = $('#feeFilter').val();
        
        $('#studentListing').removeClass('is-hidden').html('<div class="p-4 text-center text-muted"><i class="ti ti-loader ti-spin ti-lg"></i> Getting students...</div>');
        
        $.ajax({
            url: 'id_card_builder.php?ajax=1',
            method: 'POST',
            data: {
                action: 'load_students',
                dept_id: deptId,
                tech_id: techId,
                sess_id: sessId,
                fee_filter: feeFilt,
                csrf_token: getCsrfToken()
            },
            success: function(resp) {
                if (resp && resp.success) {
                    $('#studentListing').html(resp.html);
                } else {
                    const msg = (resp && resp.message) ? resp.message : 'Failed to load students.';
                    $('#studentListing').html('<div class="alert alert-danger p-2 small m-2"><i class="ti ti-alert-circle"></i> ' + msg + '</div>');
                }
            },
            error: function(xhr) {
                let msg = 'Server unreachable.';
                try {
                    const res = JSON.parse(xhr.responseText);
                    if (res && res.message) msg = res.message;
                } catch(e) {}
                $('#studentListing').html('<div class="alert alert-danger p-2 small m-2"><i class="ti ti-alert-circle"></i> ' + msg + '</div>');
            }
        });
    }

    function printSelected() {
        const selected = [];
        $('.student-checkbox:checked').each(function() {
            selected.push($(this).val());
        });
        
        if (selected.length === 0) {
            if (typeof showToast === 'function') showToast('Please select at least one student.', 'warning');
            else alert('Please select at least one student.');
            return;
        }
        
        const feeFilt = $('#feeFilter').val();
        const form = document.createElement('form');
        form.method = 'POST';
        
        let base = (typeof getAppBasePath === 'function') ? getAppBasePath() : '';
        if (!base && window.location.pathname.includes('/scholaraims')) {
            base = '/scholaraims';
        }
        form.action = (base ? base + '/' : '/') + 'print-id-cards';
        form.target = '_blank';

        {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids';
            input.value = selected.join(',');
            form.appendChild(input);
        }

        {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'fee_filter';
            input.value = feeFilt || '';
            form.appendChild(input);
        }

        {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'csrf_token';
            input.value = getCsrfToken();
            form.appendChild(input);
        }
        
        document.body.appendChild(form);
        form.submit();
        form.remove();
        if (typeof showToast === 'function') showToast('Generating print batch...', 'success');
    }

    function toggleAllStudents(master) {
        $('.student-checkbox:visible').prop('checked', $(master).is(':checked'));
    }

    $(document).on('input keyup change', '#studentSearchInput', function() {
        const q = $(this).val().toLowerCase().trim();
        let visibleCount = 0;
        let totalCount = 0;
        
        $('#studentListing .student-row-item').each(function() {
            totalCount++;
            const searchData = ($(this).data('search') || '').toString();
            if (!q || searchData.indexOf(q) !== -1) {
                $(this).css('display', 'flex');
                visibleCount++;
            } else {
                $(this).css('display', 'none');
            }
        });

        const countBadge = $('#selectedStudentCountBadge');
        if (countBadge.length) {
            if (q) {
                countBadge.text(`${visibleCount} of ${totalCount} Students`);
            } else {
                countBadge.text(`${totalCount} Students`);
            }
        }

        let noMatch = $('#noStudentSearchMatch');
        if (visibleCount === 0 && totalCount > 0) {
            if (!noMatch.length) {
                $('#studentListing .list-group').append('<div id="noStudentSearchMatch" class="text-center py-4 text-muted small"><i class="ti ti-search-off fs-4 d-block mb-1 text-secondary"></i>No matching students found.</div>');
            } else {
                noMatch.show();
            }
        } else if (noMatch.length) {
            noMatch.hide();
        }
    });

    document.getElementById('idTopTestPrintBtn')?.addEventListener('click', openSampleIdCardPrint);
    document.getElementById('studioPrintSampleBtn')?.addEventListener('click', openSampleIdCardPrint);
})();