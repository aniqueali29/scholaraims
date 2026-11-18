/**
 * ScholarAIMS - Student ID Card Designer Studio Script
 * Handles real-time DOM preview canvas synchronization, dynamic palette presets,
 * signature uploads, card flip rotation, dirty tracking, and batch printing.
 */

(function() {
    // Teardown previous listeners for the ID Card Builder module
    $(document).off('.idCardBuilder');
    $(window).off('.idCardBuilder');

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

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getEndpoint(file) {
        if (typeof window.getAjaxTargetUrl === 'function') {
            return window.getAjaxTargetUrl(file);
        }
        if (typeof getAjaxTargetUrl === 'function') {
            return getAjaxTargetUrl(file);
        }
        return file;
    }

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

    function setText(id, value) {
        const element = document.getElementById(id);
        if (element) element.textContent = value || '';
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
            .pv-scale-box,#pvCardContainer,.pv-side{width:${values.cardWidth}px;height:${values.cardHeight}px}
            .pv-wrapper{--card-preview-height:${values.cardHeight}px;--card-preview-68:${Math.ceil(values.cardHeight * 0.68 + 26)}px;--card-preview-58:${Math.ceil(values.cardHeight * 0.58 + 22)}px;--card-preview-48:${Math.ceil(values.cardHeight * 0.48 + 20)}px;--card-preview-42:${Math.ceil(values.cardHeight * 0.42 + 20)}px}
            #pvWatermark{width:${values.watermarkSize}px;height:${values.watermarkSize}px;opacity:${values.watermarkOpacity / 100}}
            #backHdr{color:${values.headerBg};border-color:${values.headerBg}}
            .back-contact-phone{color:${values.headerBg}}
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
        setVisible(pvWatermark, !!fd.get('show_logo') && !!fd.get('show_watermark'));

        setVisible(document.getElementById('pvRollRow'), !!fd.get('show_roll'));
        setVisible(document.getElementById('pvFatherRow'), !!fd.get('show_father_name'));
        setVisible(document.getElementById('pvDeptRow'), !!fd.get('show_department'));
        setVisible(document.getElementById('pvProgRow'), !!fd.get('show_program'));
        setVisible(document.getElementById('pvSessionRow'), !!fd.get('show_front_session'));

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
        if (pvFooter) pvFooter.innerText = fd.get('footer_text') || '';
        if (pvSig) pvSig.innerText = fd.get('signature_label') || '';
        setText('pvRollLabel', fd.get('roll_label'));
        setText('pvFatherLabel', fd.get('father_label'));
        setText('pvProgramGroupLabel', fd.get('program_group_label'));
        setText('pvTechnologyLabel', fd.get('technology_label'));
        setText('pvSessionLabel', fd.get('session_label'));

        // Text Back
        const pvBackTerms = document.getElementById('pvBackTerms');
        if (pvBackTerms) pvBackTerms.innerText = fd.get('back_terms') || '';
        setText('backHdr', fd.get('back_details_heading'));
        setText('pvIssueDateLabel', fd.get('issue_date_label'));
        setText('pvValidLabel', fd.get('validity_label'));
        setText('pvAddressLabel', fd.get('address_label'));
        setText('pvStudentPhoneLabel', fd.get('student_phone_label'));
        setText('pvParentPhoneLabel', fd.get('parent_phone_label'));
        setText('pvTermsHeading', fd.get('terms_heading'));
        setText('pvWebsiteLabel', fd.get('website_label'));
        setText('pvWebsiteText', fd.get('website_text'));
        setText('pvCollegeNoLabel', fd.get('college_no_label'));
        setText('pvCollegeNoText', fd.get('college_no_text'));
        setText('pvCollegeWhatsappLabel', fd.get('college_whatsapp_label'));
        setText('pvCollegeWhatsappText', fd.get('college_whatsapp_text') || '—');

        // Dynamic Expiry Calculation for Preview
        const expMonths = parseInt(fd.get('expiry_months') || 12);
        const issueDate = new Date();
        const expiryDate = new Date();
        expiryDate.setMonth(issueDate.getMonth() + expMonths);

        const formatDate = (date) => {
            return String(date.getMonth() + 1).padStart(2, '0') + '/' + date.getFullYear();
        };
        setText('pvIssueDateValue', formatDate(issueDate));
        setText('pvValidDateValue', formatDate(expiryDate));

        setVisible(document.getElementById('pvBackDateRow'), !!fd.get('show_back_dates'));
        setVisible(document.getElementById('pvBackAddrRow'), !!fd.get('show_back_address'));
        const showStudentPhone = !!fd.get('show_student_phone');
        const showParentPhone = !!fd.get('show_parent_phone');
        setVisible(document.getElementById('pvBackPhone'), showStudentPhone || showParentPhone);
        setVisible(document.getElementById('pvStudentPhoneBlock'), showStudentPhone);
        setVisible(document.getElementById('pvParentPhoneBlock'), showParentPhone);
        const feeFilterCont = document.getElementById('feeFilterContainer');
        setVisible(feeFilterCont, false);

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
            watermarkSize: Math.max(80, Math.min(220, parseInt(fd.get('watermark_size') || 145, 10))),
            watermarkOpacity: Math.max(1, Math.min(20, parseInt(fd.get('watermark_opacity') || 12, 10))),
            cardHeight: Math.max(320, Math.min(480, parseInt(fd.get('card_height') || 358, 10))),
            cardWidth: Math.max(440, Math.min(600, parseInt(fd.get('card_width') || 480, 10))),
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
        if (target.name === 'watermark_size') {
            const value = document.getElementById('watermarkSizeVal');
            if (value) value.innerText = target.value + 'px';
        }
        if (target.name === 'watermark_opacity') {
            const value = document.getElementById('watermarkOpacityVal');
            if (value) value.innerText = target.value + '%';
        }
        if (target.name === 'card_height') {
            const value = document.getElementById('cardHeightVal');
            if (value) value.innerText = target.value + 'px';
        }
        if (target.name === 'card_width') {
            const value = document.getElementById('cardWidthVal');
            if (value) value.innerText = target.value + 'px';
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
        const printUrl = window.SAUrls ? window.SAUrls.appPath('print-id-cards?sample=1') : 'print-id-cards?sample=1';
        window.open(printUrl, '_blank');
    };

    // Tab Switching & Global Event Listeners
    $(document).on('click.idCardBuilder', '.id-tab-btn', function(e) {
        const tabTarget = $(this).data('tab');
        $('.id-tab-btn').removeClass('active').attr('aria-selected', 'false');
        $('.id-tab-pane').removeClass('active');

        $(this).addClass('active').attr('aria-selected', 'true');
        $('#' + tabTarget).addClass('active');
    });

    $(document).on('click.idCardBuilder', '.preset-card', function(e) {
        applyPreset($(this).data('preset'));
    });

    $(document).on('click.idCardBuilder', '[data-id-card-action="flip-card"]', function(e) {
        flipCard();
    });

    // Reset Discard button
    $(document).on('click.idCardBuilder', '#idResetBtn', function() {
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
        const watermarkSize = form.querySelector('[name="watermark_size"]');
        const watermarkOpacity = form.querySelector('[name="watermark_opacity"]');
        const watermarkSizeVal = document.getElementById('watermarkSizeVal');
        const watermarkOpacityVal = document.getElementById('watermarkOpacityVal');
        const cardHeight = form.querySelector('[name="card_height"]');
        const cardHeightVal = document.getElementById('cardHeightVal');
        const cardWidth = form.querySelector('[name="card_width"]');
        const cardWidthVal = document.getElementById('cardWidthVal');
        if (watermarkSize && watermarkSizeVal) watermarkSizeVal.innerText = watermarkSize.value + 'px';
        if (watermarkOpacity && watermarkOpacityVal) watermarkOpacityVal.innerText = watermarkOpacity.value + '%';
        if (cardHeight && cardHeightVal) cardHeightVal.innerText = cardHeight.value + 'px';
        if (cardWidth && cardWidthVal) cardWidthVal.innerText = cardWidth.value + 'px';

        updatePreview();
    });

    $(document).on('input.idCardBuilder change.idCardBuilder', '#idCardForm input, #idCardForm select, #idCardForm textarea', function(e) {
        handleIdCardDesignerChange(e.target);
    });

    // Initial update & snapshot
    initialFormSnapshot = getFormSnapshot();
    updatePreview();

    let lastIdCohortCount = null;

    function resetIdCalculateState() {
        lastIdCohortCount = null;
        const countValEl = document.getElementById('idCohortCountValue');
        if (countValEl) {
            countValEl.textContent = 'Pending Calculation';
            countValEl.className = 'badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 fw-bold';
        }
        const calcBtn = document.getElementById('btnCalculateIdStudents');
        if (calcBtn) {
            calcBtn.classList.remove('is-hidden');
            calcBtn.disabled = false;
            calcBtn.innerHTML = '<i class="ti ti-calculator me-1"></i> <span id="btnCalculateIdLabel">Calculate Students</span>';
        }
        const loadBtn = document.getElementById('btnLoadIdStudents');
        if (loadBtn) {
            loadBtn.classList.add('is-hidden');
        }
        $('#studentListing').addClass('is-hidden').empty();
    }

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
        resetIdCalculateState();
    }

    function calculateIdStudents() {
        const calcBtn = $('#btnCalculateIdStudents');
        const countValEl = document.getElementById('idCohortCountValue');

        calcBtn.prop('disabled', true).html('<i class="ti ti-loader ti-spin me-1"></i> Calculating...');
        if (countValEl) {
            countValEl.innerHTML = '<i class="ti ti-loader ti-spin me-1"></i>Counting...';
        }

        const deptId    = $('#printDept').val() || 0;
        const techId    = $('#printTech').val() || 0;
        const sessId    = $('#printSess').val() || 0;
        const className = $('#printClass').val() || '';
        const section   = $('#printSection').val() || '';
        const cardStatus = $('#printCardStatus').val() || '';

        $.ajax({
            url: getEndpoint('id_card_builder.php?ajax=1'),
            type: 'POST',
            data: {
                action: 'count_students',
                dept_id: deptId,
                tech_id: techId,
                sess_id: sessId,
                class_name: className,
                section: section,
                card_status: cardStatus,
                csrf_token: getCsrfToken()
            },
            dataType: 'json',
            headers: { 'X-CSRF-Token': getCsrfToken() },
            success: function(resp) {
                if (typeof resp === 'string') {
                    try { resp = JSON.parse(resp); } catch(e) {}
                }
                if (resp && resp.success) {
                    lastIdCohortCount = Number(resp.count) || 0;
                    if (lastIdCohortCount > 0) {
                        if (countValEl) {
                            countValEl.textContent = `${lastIdCohortCount} Student${lastIdCohortCount > 1 ? 's' : ''}`;
                            countValEl.className = 'badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 fw-bold';
                        }
                        const loadLabel = document.getElementById('btnLoadIdLabel');
                        if (loadLabel) {
                            loadLabel.textContent = `Load ${lastIdCohortCount} Active Students`;
                        }
                        calcBtn.addClass('is-hidden');
                        $('#btnLoadIdStudents').removeClass('is-hidden');
                        if (typeof showToast === 'function') {
                            showToast(`Found ${lastIdCohortCount} active students in cohort!`, 'info');
                        }
                    } else {
                        if (countValEl) {
                            countValEl.textContent = '0 Students';
                            countValEl.className = 'badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 fw-bold';
                        }
                        calcBtn.prop('disabled', false).html('<i class="ti ti-calculator me-1"></i> <span id="btnCalculateIdLabel">Calculate Students</span>');
                        if (typeof showToast === 'function') {
                            showToast('No active students found matching the selected filters.', 'warning');
                        }
                    }
                } else {
                    if (countValEl) countValEl.textContent = '0 Students';
                    calcBtn.prop('disabled', false).html('<i class="ti ti-calculator me-1"></i> <span id="btnCalculateIdLabel">Calculate Students</span>');
                }
            },
            error: function() {
                if (countValEl) countValEl.textContent = '--';
                calcBtn.prop('disabled', false).html('<i class="ti ti-calculator me-1"></i> <span id="btnCalculateIdLabel">Calculate Students</span>');
                if (typeof showToast === 'function') showToast('Server unreachable.', 'error');
            }
        });
    }

    function fetchIdStudentsWithConfirm() {
        if (!lastIdCohortCount || lastIdCohortCount <= 0) {
            if (typeof showToast === 'function') {
                showToast('Please calculate matching students first.', 'warning');
            }
            return;
        }

        const deptName    = $('#printDept option:selected').text().trim();
        const techName    = $('#printTech option:selected').text().trim();
        const className   = $('#printClass').val() || 'All Classes';
        const sectionName = $('#printSection').val() || 'All Sections';

        const cohortSummary = `<div class="mb-3 text-secondary" style="font-size: 0.88rem;">` +
            `Found <strong class="text-primary fw-bold">${lastIdCohortCount} active student${lastIdCohortCount > 1 ? 's' : ''}</strong> matching filters:` +
            `</div>` +
            `<div class="text-start rounded-3 border mb-3" style="background: #f8fafc; font-size: 0.84rem; padding: 6px 16px;">` +
            `<div class="d-flex justify-content-between align-items-center border-bottom gap-3" style="padding: 9px 0;"><span class="text-muted" style="white-space: nowrap;">Program Group:</span> <strong class="text-dark text-end">${escapeHtml(deptName)}</strong></div>` +
            `<div class="d-flex justify-content-between align-items-center border-bottom gap-3" style="padding: 9px 0;"><span class="text-muted" style="white-space: nowrap;">Program:</span> <strong class="text-dark text-end">${escapeHtml(techName)}</strong></div>` +
            `<div class="d-flex justify-content-between align-items-center gap-3" style="padding: 9px 0;"><span class="text-muted" style="white-space: nowrap;">Class & Section:</span> <strong class="text-dark text-end">${escapeHtml(className)} (${escapeHtml(sectionName)})</strong></div>` +
            `</div>` +
            `<div class="text-muted small">Do you want to load these students to select and print ID cards?</div>`;

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Load ID Cards Roster', cohortSummary, function() {
                loadStudents();
            });
        } else {
            loadStudents();
        }
    }

    function loadStudents() {
        const deptId    = $('#printDept').val() || 0;
        const techId    = $('#printTech').val() || 0;
        const sessId    = $('#printSess').val() || 0;
        const className = $('#printClass').val() || '';
        const section   = $('#printSection').val() || '';
        const cardStatus = $('#printCardStatus').val() || '';
        const feeFilt   = $('#feeFilter').val() || '';

        $('#studentListing').removeClass('is-hidden').html('<div class="p-4 text-center text-muted"><i class="ti ti-loader ti-spin ti-lg"></i> Getting students...</div>');

        $.ajax({
            url: getEndpoint('id_card_builder.php?ajax=1'),
            method: 'POST',
            data: {
                action: 'load_students',
                dept_id: deptId,
                tech_id: techId,
                sess_id: sessId,
                class_name: className,
                section: section,
                card_status: cardStatus,
                fee_filter: feeFilt,
                csrf_token: getCsrfToken()
            },
            success: function(resp) {
                if (typeof resp === 'string') {
                    try { resp = JSON.parse(resp); } catch(e) {}
                }
                if (resp && resp.success) {
                    $('#studentListing').html(resp.html);
                    if (typeof showToast === 'function') showToast('Loaded students roster!', 'success');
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
            return;
        }

        const feeFilt = $('#feeFilter').val();
        const form = document.createElement('form');
        form.method = 'POST';

        form.action = window.SAUrls ? window.SAUrls.appPath('print-id-cards') : 'print-id-cards';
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

    // Filter and Action Event Listeners
    $(document).on('change.idCardBuilder', '#printDept', filterTechsByDept);
    $(document).on('change.idCardBuilder', '#printTech, #printSess, #printClass, #printSection, #printCardStatus, #feeFilter', resetIdCalculateState);
    $(document).on('click.idCardBuilder', '.id-card-mark', function() {
        const ids = $('.student-checkbox:checked').map(function() { return $(this).val(); }).get();
        const status = $(this).data('status');
        if (!ids.length) {
            if (typeof showToast === 'function') showToast('Select students first.', 'warning');
            return;
        }
        const message = `Mark ${ids.length} selected student card${ids.length === 1 ? '' : 's'} as ${status}? Verify printed cards before confirming.`;
        const submit = function() {
            $.ajax({
                url: getEndpoint('id_card_builder.php?ajax=1'),
                type: 'POST',
                dataType: 'json',
                data: { action: 'mark_card_status', student_ids: ids, card_status: status, csrf_token: getCsrfToken() },
                success: function(resp) {
                    if (typeof showToast === 'function') showToast(resp.message || 'Card status updated.', resp.success ? 'success' : 'error');
                    if (resp.success) { calculateIdStudents(); loadStudents(); }
                },
                error: function() { if (typeof showToast === 'function') showToast('Could not update card status.', 'error'); }
            });
        };
        if (typeof smartConfirm === 'function') smartConfirm('Update ID Card Status', message, submit);
    });
    $(document).on('click.idCardBuilder', '#btnCalculateIdStudents', calculateIdStudents);
    $(document).on('click.idCardBuilder', '#btnLoadIdStudents', fetchIdStudentsWithConfirm);
    $(document).on('change.idCardBuilder', '#selectAllStudents', function() {
        toggleAllStudents(this);
    });
    $(document).on('click.idCardBuilder', '#printSelectedBtn, #btnGenerateBatch', printSelected);

    // AJAX Save Designer
    $(document).on('submit.idCardBuilder', '#idCardForm', function(e) {
        e.preventDefault();
        const btn = $('#saveIdBtn');
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin"></i> Saving...');

        const formData = new FormData(this);

        $.ajax({
            url: getEndpoint('id_card_builder.php?ajax=1'),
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
                            if (typeof loadModule === 'function') loadModule(getEndpoint('id_card_builder.php'));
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

    $(document).on('keydown.idCardBuilder', '#studentSearchInput', function(e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const q = $(this).val().toLowerCase().trim();
        let visibleCount = 0;
        let totalCount = 0;

        $('#studentListing .student-row-item').each(function() {
            totalCount++;
            const searchData = ($(this).data('search') || '').toString();
            const isMatch = (!q || searchData.indexOf(q) !== -1);
            if (isMatch) {
                this.style.setProperty('display', 'flex', 'important');
                $(this).removeClass('is-hidden');
                visibleCount++;
            } else {
                this.style.setProperty('display', 'none', 'important');
                $(this).addClass('is-hidden');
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

    // Small Screen Preview Modal Teleportation & Resize Sync
    $(document).on('show.bs.modal.idCardBuilder', '#idCardPreviewModal', function() {
        const previewCardEl = document.getElementById('idPreviewCardElement');
        const modalBodyEl = document.getElementById('idModalPreviewBody');
        if (previewCardEl && modalBodyEl && previewCardEl.parentElement !== modalBodyEl) {
            modalBodyEl.appendChild(previewCardEl);
        }
    });

    $(document).on('hidden.bs.modal.idCardBuilder', '#idCardPreviewModal', function() {
        const previewCardEl = document.getElementById('idPreviewCardElement');
        const desktopSlotEl = document.getElementById('idPreviewDesktopSlot');
        if (previewCardEl && desktopSlotEl) {
            const stickySlot = desktopSlotEl.querySelector('.id-preview-sticky') || desktopSlotEl;
            if (previewCardEl.parentElement !== stickySlot) {
                stickySlot.appendChild(previewCardEl);
            }
        }
    });

    $(window).on('resize.idCardBuilder', function() {
        if (window.innerWidth >= 1200) {
            const previewCardEl = document.getElementById('idPreviewCardElement');
            const desktopSlotEl = document.getElementById('idPreviewDesktopSlot');
            const previewModalEl = document.getElementById('idCardPreviewModal');
            if (previewCardEl && desktopSlotEl) {
                const stickySlot = desktopSlotEl.querySelector('.id-preview-sticky') || desktopSlotEl;
                if (previewCardEl.parentElement !== stickySlot) {
                    stickySlot.appendChild(previewCardEl);
                }
            }
            if (previewModalEl && window.bootstrap && window.bootstrap.Modal) {
                const modalInstance = window.bootstrap.Modal.getInstance(previewModalEl);
                if (modalInstance) {
                    modalInstance.hide();
                }
            }
        }
    });

    $(document).on('click.idCardBuilder', '#idTopTestPrintBtn, #studioPrintSampleBtn', openSampleIdCardPrint);
})();
