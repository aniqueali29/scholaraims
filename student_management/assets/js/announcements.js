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
                'Archive Announcement', 
                'Are you sure you want to archive this announcement? It will no longer be visible to students or other staff.', 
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
            const toggle = event.target.closest('#broadcastToggle');
            if (!toggle) return;
            const options = document.getElementById('broadcastOptions');
            if (options) {
                options.classList.toggle('is-hidden', !toggle.checked);
            }
        });

        document.addEventListener('keydown', function(event) {
            const searchInput = event.target.closest('#announcementSearch');
            if (!searchInput || event.key !== 'Enter') return;
            event.preventDefault();

            const filter = searchInput.value.toLowerCase().trim();
            const cards = document.querySelectorAll('.announcement-card');
            
            cards.forEach(card => {
                const title = card.querySelector('.ann-title')?.innerText.toLowerCase() || '';
                const message = card.querySelector('.ann-body')?.innerText.toLowerCase() || '';
                const category = card.querySelector('.category-pill')?.innerText.toLowerCase() || '';
                const wrapper = card.closest('.col-12');
                
                const matches = (filter === '' || title.includes(filter) || message.includes(filter) || category.includes(filter));
                if (wrapper) {
                    wrapper.classList.toggle('is-hidden', !matches);
                }
            });
        });
    }

    window.confirmDeleteAnn = confirmDeleteAnn;
})();
