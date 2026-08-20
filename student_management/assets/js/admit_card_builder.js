/**
 * ScholarAIMS - Admit Card Designer Studio Script
 * Handles real-time DOM preview canvas synchronization, dynamic palette presets,
 * zoom scaling, dirty state tracking, and AJAX saving/resetting.
 */

(function() {
    function getCsrfToken() {
        const wrap = document.querySelector('.admit-builder-wrap');
        return wrap ? (wrap.dataset.csrfToken || '') : (window.admitCardBuilderCsrfToken || '');
    }

    let isDirty = false;
    let currentZoom = 1.0;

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

        // Visibility Toggles
        $('#previewLogoImg').toggle($('#in_show_logo').is(':checked'));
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

        setDirty(true);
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

        const hbg = $(this).data('hbg');
        const htext = $(this).data('htext');
        const prim = $(this).data('prim');

        $('#in_header_bg_color').val(hbg);
        $('#hex_header_bg').val(hbg);
        $('#in_header_text_color').val(htext);
        $('#hex_header_text').val(htext);
        $('#in_primary_color').val(prim);
        $('#hex_primary_color').val(prim);

        updateLivePreview();
    });

    // Add Bullet Helper
    $(document).on('click', '#btnAddSampleRule', function() {
        const area = $('#in_instructions');
        area.val(area.val() + '\n<li>New candidate rule text here.</li>');
        updateLivePreview();
    });

    // Zoom Controls
    $(document).on('click', '#zoomInBtn', function() {
        currentZoom = Math.min(1.4, currentZoom + 0.1);
        $('#liveAdmitCard').css('transform', `scale(${currentZoom})`);
        $('#zoomResetBtn').text(Math.round(currentZoom * 100) + '%');
    });
    $(document).on('click', '#zoomOutBtn', function() {
        currentZoom = Math.max(0.6, currentZoom - 0.1);
        $('#liveAdmitCard').css('transform', `scale(${currentZoom})`);
        $('#zoomResetBtn').text(Math.round(currentZoom * 100) + '%');
    });
    $(document).on('click', '#zoomResetBtn', function() {
        currentZoom = 1.0;
        $('#liveAdmitCard').css('transform', 'scale(1.0)');
        $('#zoomResetBtn').text('100%');
    });

    // Print Test PDF
    $(document).on('click', '#btnPrintTestCard', function() {
        window.open('../registration-portal/admit-card/PREVIEW', '_blank');
    });

    // Reset Handler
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
                        if (typeof window.showToast === 'function') {
                            window.showToast('Admit card designer reset to industry defaults.', 'success');
                        }
                    } else {
                        if (typeof window.showToast === 'function') {
                            window.showToast('Reset failed: ' + response.message, 'danger');
                        }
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
})();
