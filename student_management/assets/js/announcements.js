/**
 * ScholarAIMS - Campus Announcements Client Script
 * Handles real-time search filtering, dynamic broadcast toggles, and deletion confirmations.
 */

(function() {
    'use strict';

    function setGlobalLoaderVisible(isVisible) {
        const loader = document.getElementById('loader');
        if (loader) loader.hidden = !isVisible;
    }

    function confirmDeleteAnn(form) {
        const performDelete = function() {
            if (typeof loadModule === 'function') {
                setGlobalLoaderVisible(true);
                const fd = new FormData(form);
                fetch('announcements.php?ajax=1', { method: 'POST', body: fd })
                    .then(r => r.text())
                    .then(html => {
                        setGlobalLoaderVisible(false);
                        const moduleContent = document.getElementById('module-content');
                        if (moduleContent) moduleContent.innerHTML = html;
                        else loadModule('announcements.php');
                    })
                    .catch(err => {
                        console.error(err);
                        setGlobalLoaderVisible(false);
                        if (typeof showToast === 'function') showToast('Error archiving announcement', 'error');
                    });
            } else {
                form.submit();
            }
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm(
                'Delete Announcement',
                'Delete this announcement and cancel any pending broadcast messages?',
                performDelete
            );
        } else {
            if (typeof showToast === 'function') showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    // Delegated Event Handlers
    if (!window.announcementHandlersBound) {
        window.announcementHandlersBound = true;

        document.addEventListener('click', function(event) {
            const button = event.target.closest('[data-announcement-action="delete"]');
            if (!button) return;
            event.preventDefault();
            confirmDeleteAnn(button.form);
        });

        document.addEventListener('change', function(event) {
            const audience = event.target.closest('#newAnnouncementForm [name="audience"]');
            if (audience) {
                const targetClass = audience.form.querySelector('[name="target_class"]');
                if (targetClass) {
                    const staffOnly = audience.value === 'teachers';
                    if (staffOnly) targetClass.value = 'all';
                    targetClass.disabled = staffOnly;
                }
                return;
            }

            const toggle = event.target.closest('#broadcastToggle');
            if (!toggle) return;
            const options = document.getElementById('broadcastOptions');
            if (options) {
                options.classList.toggle('is-hidden', !toggle.checked);
            }
        });

        document.addEventListener('input', function(event) {
            const input = event.target;
            if (input.id !== 'announcementSearch' || input.value || !input.defaultValue) return;
            if (typeof loadModule === 'function') loadModule('announcements.php');
            else window.location.href = 'announcements.php';
        });

        document.addEventListener('keydown', function(event) {
            const searchInput = event.target.closest('#announcementSearch');
            if (!searchInput || event.key !== 'Enter') return;
            event.preventDefault();

            const query = searchInput.value.trim();
            const target = 'announcements.php' + (query ? '?q=' + encodeURIComponent(query) : '');
            if (typeof loadModule === 'function') loadModule(target);
            else window.location.href = target;
        });
    }

    window.confirmDeleteAnn = confirmDeleteAnn;
})();
