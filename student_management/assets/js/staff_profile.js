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
        const profileToken = urlParams.get('profile_token') || '';
        if (userId) fd.append('user_id', userId);
        if (profileToken) fd.append('profile_token', profileToken);

        const avatarImg = document.getElementById('spAvatarImg');
        const uploadBtn = document.getElementById('btnAvatarUpload');
        const origIcon = uploadBtn ? uploadBtn.innerHTML : '';

        if (uploadBtn) {
            uploadBtn.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:12px;height:12px;"></span>';
        }

        const targetUrl = 'staff_profile.php' + (window.location.search ? window.location.search : '');
        fetch(targetUrl, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    if (avatarImg) avatarImg.src = data.path;
                    if (typeof showToast === 'function') showToast('Profile avatar updated successfully!', 'success');
                } else {
                    if (typeof showToast === 'function') showToast(data.message || 'Avatar upload failed.', 'error');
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

    function applyAvatarFallback(img) {
        if (img.dataset.fallbackSrc && img.src !== img.dataset.fallbackSrc) {
            img.src = img.dataset.fallbackSrc;
            img.classList.add('p-2', 'bg-white');
            img.style.objectFit = 'contain';
            return;
        }

        const initial = (img.dataset.initial || 'S').slice(0, 1).toUpperCase();
        const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96"><rect width="96" height="96" rx="20" fill="#eef2ff"/><text x="48" y="58" text-anchor="middle" font-family="Arial,sans-serif" font-size="34" font-weight="800" fill="#4f46e5">' + initial + '</text></svg>';
        img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
        img.classList.remove('p-2');
        img.style.objectFit = 'cover';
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

        document.addEventListener('error', function(e) {
            if (e.target && e.target.id === 'spAvatarImg' && e.target.tagName === 'IMG' && e.target.dataset.fallbackApplied !== '2') {
                e.target.dataset.fallbackApplied = e.target.dataset.fallbackApplied === '1' ? '2' : '1';
                applyAvatarFallback(e.target);
            }
        }, true);
    }
})();
