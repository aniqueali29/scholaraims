/**
 * ScholarAIMS - Admit Card Designer Studio Script
 * Handles real-time DOM preview canvas synchronization, dynamic palette presets,
 * zoom scaling, dirty state tracking, and in-memory discard without page reload.
 */

(function() {
    function getCsrfToken() {
        const wrap = document.querySelector('.admit-builder-wrap');
        return wrap ? (wrap.dataset.csrfToken || '') : (window.admitCardBuilderCsrfToken || '');
    }

    let isDirty = false;
    let currentZoom = 1.0;
    let initialFormSnapshot = null;

    function getFormSnapshot() {
        const form = document.getElementById('admitCardForm');
        if (!form) return '';
        const entries = [];
        const elements = form.querySelectorAll('input:not([type="file"]), select, textarea');
        elements.forEach(el => {
            if (el.type === 'checkbox') {
                entries.push(`${el.name}=${el.checked}`);
            } else {
                entries.push(`${el.name}=${encodeURIComponent(el.value)}`);
            }
        });
        return entries.join('&');
    }

    // Tabs Switcher
    $(document).on('click', '.admit-tab-btn', function() {
        const target = $(this).data('tab');
        $('.admit-tab-btn').removeClass('active');
        $(this).addClass('active');
        $('.admit-tab-pane').removeClass('active');
        $('#' + target).addClass('active');
    });

    // Mark Dirty
    function setDirty(state = true) {
        isDirty = state;
        const badge = $('#saveStatusBadge');
        if (badge.length) {
            if (state) {
                badge.removeClass('status-saved').addClass('status-dirty')
                     .html('<i class="ti ti-alert-triangle"></i> Unsaved changes');
            } else {
                badge.removeClass('status-dirty').addClass('status-saved')
                     .html('<i class="ti ti-circle-check"></i> All changes saved');
            }
        }
        $('#admitDockResetBtn').prop('disabled', !state);
    }

    function checkDirtyState() {
        const current = getFormSnapshot();
        const hasChanged = initialFormSnapshot !== null && current !== initialFormSnapshot;
        setDirty(hasChanged);
    }

    // Real-Time Preview Updater
    function updateLivePreview() {
        // Text Fields
        $('#previewCardTitle').text($('#in_card_title').val() || 'ADMIT CARD');
        $('#previewProvText').text($('#in_provisional_text').val() || 'PROVISIONAL');
        $('#previewWatermark').text($('#in_watermark_text').val() || 'PROVISIONAL');
        
        // Colors
        const hBg = $('#in_header_bg_color').val();
        const hText = $('#in_header_text_color').val();
        const prim = $('#in_primary_color').val();

        $('#previewHeader').css({ 'background': hBg, 'color': hText });
        $('#previewAccentBar').css('background', `linear-gradient(90deg, ${hBg} 0%, ${prim} 100%)`);

        // Visibility & Logo Style Switch
        const logoImg = $('#previewLogoImg');
        logoImg.toggle($('#in_show_logo').is(':checked'));
        if (logoImg.length) {
            const mainLogoSrc = logoImg.attr('data-main');
            const smallLogoSrc = logoImg.attr('data-small');
            if ($('#in_logo_style').val() === 'small' && smallLogoSrc) {
                logoImg.attr('src', smallLogoSrc);
            } else if (mainLogoSrc) {
                logoImg.attr('src', mainLogoSrc);
            }
        }
        $('#previewPhotoBox').toggle($('#in_show_photo').is(':checked'));
        $('#previewQrBox').toggle($('#in_show_qr').is(':checked'));
        $('#previewWatermark').toggle($('#in_show_watermark').is(':checked'));

        // Labels
        $('#previewLblName').text($('#in_label_name').val() || 'Student Name');
        $('#previewLblFather').text($('#in_label_father').val() || 'Father Name');
        $('#previewLblCourse').text($('#in_label_course').val() || 'Course / Program');
        $('#previewLblPhone').text($('#in_label_phone').val() || 'Contact Number');
        $('#previewLblRef').text($('#in_label_ref').val() || 'Reference ID');
        $('#previewLblDate').text($('#in_label_date').val() || 'Date of Issue');
        $('#previewLblStatus').text($('#in_label_status').val() || 'Status');
        $('#previewSigLabel').text($('#in_signature_label').val() || 'Issuing Authority');

        // Instructions
        $('#previewInstList').html($('#in_instructions').val());

        checkDirtyState();
    }

    // Bind Live Inputs
    $(document).on('input change', '.live-input', updateLivePreview);

    // Color Pickers Sync
    $(document).on('input', '#in_header_bg_color', function() {
        $('#hex_header_bg').val(this.value);
        $('.preset-card').removeClass('active');
        updateLivePreview();
    });
    $(document).on('input', '#hex_header_bg', function() {
        if (/^#[0-9A-Fa-f]{6}$/.test(this.value)) {
            $('#in_header_bg_color').val(this.value);
            $('.preset-card').removeClass('active');
            updateLivePreview();
        }
    });

    $(document).on('input', '#in_header_text_color', function() {
        $('#hex_header_text').val(this.value);
        $('.preset-card').removeClass('active');
        updateLivePreview();
    });
    $(document).on('input', '#hex_header_text', function() {
        if (/^#[0-9A-Fa-f]{6}$/.test(this.value)) {
            $('#in_header_text_color').val(this.value);
            $('.preset-card').removeClass('active');
            updateLivePreview();
        }
    });

    $(document).on('input', '#in_primary_color', function() {
        $('#hex_primary_color').val(this.value);
        $('.preset-card').removeClass('active');
        updateLivePreview();
    });
    $(document).on('input', '#hex_primary_color', function() {
        if (/^#[0-9A-Fa-f]{6}$/.test(this.value)) {
            $('#in_primary_color').val(this.value);
            $('.preset-card').removeClass('active');
            updateLivePreview();
        }
    });

    // Preset Palettes Click
    $(document).on('click', '.preset-card', function() {
        $('.preset-card').removeClass('active');
        $(this).addClass('active');

        const hBg = $(this).data('hbg');
        const hTxt = $(this).data('htxt');
        const prim = $(this).data('prim');

        $('#in_header_bg_color').val(hBg);
        $('#hex_header_bg').val(hBg);

        $('#in_header_text_color').val(hTxt);
        $('#hex_header_text').val(hTxt);

        $('#in_primary_color').val(prim);
        $('#hex_primary_color').val(prim);

        updateLivePreview();
    });

    // Zoom Controls
    function applyZoom(factor) {
        currentZoom = Math.min(Math.max(factor, 0.5), 1.5);
        const card = $('#liveAdmitCard');
        if (currentZoom === 1.0) {
            card.css('transform', '');
            $('#zoomResetBtn').text('100%');
        } else {
            card.css('transform', `scale(${currentZoom})`);
            $('#zoomResetBtn').text(Math.round(currentZoom * 100) + '%');
        }
    }

    $(document).on('click', '#zoomInBtn', function() {
        applyZoom(currentZoom + 0.1);
    });
    $(document).on('click', '#zoomOutBtn', function() {
        applyZoom(currentZoom - 0.1);
    });
    $(document).on('click', '#zoomResetBtn', function() {
        currentZoom = 1.0;
        $('#liveAdmitCard').css('transform', '');
        $('#zoomResetBtn').text('100%');
    });

    // Print Test PDF
    $(document).on('click', '#btnPrintTestCard', function() {
        window.open('../registration-portal/admit-card/PREVIEW', '_blank');
    });

    // Reset Defaults Handler
    $(document).on('click', '#admitResetBtn', function() {
        const resetCb = function() {
            $.ajax({
                url: 'admit_card_builder.php',
                type: 'POST',
                data: { reset_to_default: 1, csrf_token: getCsrfToken() },
                success: function(response) {
                    if (response.success) {
                        if (typeof loadModule === 'function') {
                            loadModule('admit_card_builder.php');
                        } else {
                            location.reload();
                        }
                    } else if (typeof window.showToast === 'function') {
                        window.showToast('Reset failed: ' + (response.message || 'Unknown error'), 'danger');
                    }
                },
                error: function() {
                    if (typeof window.showToast === 'function') {
                        window.showToast('Reset request failed. Please check network connection.', 'danger');
                    }
                }
            });
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm('Reset to Default', 'Are you sure you want to revert all admit card settings to their default values?', resetCb);
        } else if (typeof window.showToast === 'function') {
            window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    });

    // AJAX Save Form Handler
    $(document).on('submit', '#admitCardForm', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const btn = $('#btnSaveAdmitCard');
        const origHtml = btn.html();
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin"></i> Saving...');
        
        const formData = $(this).serialize() + '&save_config=1';
        
        $.ajax({
            url: 'admit_card_builder.php',
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(response) {
                btn.prop('disabled', false).html(origHtml);
                if (response.success) {
                    initialFormSnapshot = getFormSnapshot();
                    setDirty(false);
                    if (typeof window.showToast === 'function') {
                        window.showToast('Admit Card configuration saved successfully!', 'success');
                    }
                } else {
                    if (typeof window.showToast === 'function') {
                        window.showToast('Update failed: ' + (response.message || 'Unknown error'), 'danger');
                    }
                }
            },
            error: function() {
                btn.prop('disabled', false).html(origHtml);
                if (typeof window.showToast === 'function') {
                    window.showToast('Save failed. Please check network connection.', 'danger');
                }
            }
        });
    });

    // In-Memory Discard Changes (No Page Reload)
    $(document).on('click', '#admitDockResetBtn', function(e) {
        e.preventDefault();
        if (!initialFormSnapshot) return;
        const form = document.getElementById('admitCardForm');
        if (!form) return;

        const params = new URLSearchParams(initialFormSnapshot);
        form.querySelectorAll('input:not([type="file"]), select, textarea').forEach(el => {
            if (el.type === 'checkbox') {
                el.checked = params.get(el.name) === 'true';
            } else if (params.has(el.name)) {
                el.value = decodeURIComponent(params.get(el.name));
            }
        });

        // Sync hex color inputs
        $('#hex_header_bg').val($('#in_header_bg_color').val());
        $('#hex_header_text').val($('#in_header_text_color').val());
        $('#hex_primary_color').val($('#in_primary_color').val());

        updateLivePreview();
        setDirty(false);
        if (typeof window.showToast === 'function') {
            window.showToast('Unsaved changes discarded.', 'info');
        }
    });

    // Responsive Modal Teleportation (< 1200px)
    const admitModalEl = document.getElementById('admitCardPreviewModal');
    const admitModalBody = document.getElementById('admitModalPreviewBody');
    const admitDesktopSlot = document.getElementById('admitPreviewDesktopSlot');
    const admitCardEl = document.getElementById('admitPreviewCardElement');

    if (admitModalEl && admitModalBody && admitDesktopSlot && admitCardEl) {
        admitModalEl.addEventListener('show.bs.modal', function () {
            if (admitCardEl.parentElement !== admitModalBody) {
                admitModalBody.appendChild(admitCardEl);
            }
        });

        admitModalEl.addEventListener('hidden.bs.modal', function () {
            if (admitCardEl.parentElement !== admitDesktopSlot) {
                admitDesktopSlot.appendChild(admitCardEl);
            }
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth >= 1200) {
                if (admitCardEl.parentElement !== admitDesktopSlot) {
                    admitDesktopSlot.appendChild(admitCardEl);
                }
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    const bsModal = bootstrap.Modal.getInstance(admitModalEl);
                    if (bsModal) {
                        bsModal.hide();
                    }
                }
            }
        });
    }

    $(document).on('click', '#admitModalPrintBtn', function() {
        const btn = document.getElementById('btnPrintTestCard');
        if (btn) btn.click();
    });

    // Initialize snapshot on load
    initialFormSnapshot = getFormSnapshot();
})();
