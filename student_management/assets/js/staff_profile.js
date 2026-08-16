/**
 * ScholarAIMS - Staff & Faculty Profile Studio Script
 */

(function() {
    'use strict';

    function getCsrfToken() {
        return window.CSRF_TOKEN || 
               document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('[data-csrf-token]')?.getAttribute('data-csrf-token') ||
               '';
    }

    // Avatar Upload Trigger
    function handleAvatarUpload(fileInput) {
        if (!fileInput || !fileInput.files || !fileInput.files[0]) return;
        const file = fileInput.files[0];

        const fd = new FormData();
        fd.append('action', 'upload_avatar');
        fd.append('avatar', file);
        fd.append('csrf_token', getCsrfToken());

        const urlParams = new URLSearchParams(window.location.search);
        const userId = urlParams.get('id') || '';
        if (userId) fd.append('user_id', userId);

        const avatarImg = document.getElementById('spAvatarImg');
        const uploadBtn = document.getElementById('btnAvatarUpload');
        const origIcon = uploadBtn ? uploadBtn.innerHTML : '';

        if (uploadBtn) {
            uploadBtn.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:12px;height:12px;"></span>';
        }

        fetch('staff_profile.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    if (avatarImg) avatarImg.src = data.path;
                    if (typeof showToast === 'function') showToast('Profile avatar updated successfully!', 'success');
                    else alert('Profile avatar updated successfully!');
                } else {
                    if (typeof showToast === 'function') showToast(data.message || 'Avatar upload failed.', 'error');
                    else alert(data.message || 'Avatar upload failed.');
                }
            })
            .catch(err => {
                if (typeof showToast === 'function') showToast('Upload network error: ' + err.message, 'error');
            })
            .finally(() => {
                if (uploadBtn) uploadBtn.innerHTML = origIcon;
                fileInput.value = '';
            });
    }

    // Password Visibility Toggle
    function togglePassword(btn) {
        const input = btn.previousElementSibling;
        if (!input) return;
        const isPass = input.type === 'password';
        input.type = isPass ? 'text' : 'password';
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = isPass ? 'fas fa-eye-slash' : 'fas fa-eye';
        }
    }

    // Password Strength Meter
    function updatePasswordStrength(val) {
        const bar = document.getElementById('spStrengthBar');
        if (!bar) return;

        let score = 0;
        if (val.length >= 8) score += 25;
        if (/[A-Z]/.test(val)) score += 25;
        if (/[0-9]/.test(val)) score += 25;
        if (/[^A-Za-z0-9]/.test(val)) score += 25;

        bar.style.width = score + '%';
        if (score <= 25) bar.style.backgroundColor = '#ef4444';
        else if (score <= 50) bar.style.backgroundColor = '#f59e0b';
        else if (score <= 75) bar.style.backgroundColor = '#3b82f6';
        else bar.style.backgroundColor = '#10b981';
    }

    if (!window.staffProfileHandlersBound) {
        window.staffProfileHandlersBound = true;

        document.addEventListener('click', function(e) {
            const uploadTrigger = e.target.closest('#btnAvatarUpload');
            if (uploadTrigger) {
                e.preventDefault();
                const fileInput = document.getElementById('spAvatarFileInput');
                if (fileInput) fileInput.click();
                return;
            }

            const passToggle = e.target.closest('.sp-pass-toggle');
            if (passToggle) {
                e.preventDefault();
                togglePassword(passToggle);
            }
        });

        document.addEventListener('change', function(e) {
            if (e.target && e.target.id === 'spAvatarFileInput') {
                handleAvatarUpload(e.target);
            }
        });

        document.addEventListener('input', function(e) {
            if (e.target && e.target.id === 'spNewPassword') {
                updatePasswordStrength(e.target.value);
            }
        });
    }
})();
