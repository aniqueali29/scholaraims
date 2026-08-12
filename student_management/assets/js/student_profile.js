(function() {
    function showProfileToast(message, type) {
        if (typeof window.showToast === 'function') {
            window.showToast(message, type);
        }
    }

    function submitProfileForm(e, form) {
        e.preventDefault();
        const btn = form.querySelector('button[type="submit"]');
        if (!btn) return;

        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';

        fetch('student_profile.php?ajax=1', {
            method: 'POST',
            body: new FormData(form)
        })
            .then((response) => response.json())
            .then((data) => {
                if (data.status === 'success') {
                    showProfileToast(data.message, 'success');
                } else if (data.status === 'info') {
                    showProfileToast(data.message, 'info');
                } else {
                    showProfileToast(data.message, 'danger');
                }
            })
            .catch((error) => {
                console.error('Error:', error);
                showProfileToast('An error occurred while saving.', 'danger');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = originalText;
            });
    }

    document.querySelectorAll('.student-profile-toast[data-message]').forEach((toast) => {
        showProfileToast(toast.dataset.message || '', toast.dataset.type || 'info');
        toast.remove();
    });

    if (window.studentProfileHandlersBound) return;
    window.studentProfileHandlersBound = true;

    document.addEventListener('submit', function(e) {
        if (e.target?.matches('#formStudentProfile')) {
            submitProfileForm(e, e.target);
        }
    });
})();
