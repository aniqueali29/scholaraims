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

    function profileCsrfToken() {
        return document.querySelector('#formStudentProfile input[name="csrf_token"]')?.value || '';
    }

    function postProfileAction(fields) {
        const body = new FormData();
        body.append('csrf_token', profileCsrfToken());
        Object.entries(fields).forEach(([key, value]) => body.append(key, String(value)));
        return fetch('student_profile.php?ajax=1', { method: 'POST', body })
            .then((response) => response.json());
    }

    function setButtonBusy(button, busy, busyLabel) {
        if (!button) return;
        if (busy) {
            button.dataset.originalHtml = button.innerHTML;
            button.disabled = true;
            button.innerHTML = `<i class="fas fa-spinner fa-spin me-1"></i> ${busyLabel}`;
        } else {
            button.disabled = false;
            button.innerHTML = button.dataset.originalHtml || button.innerHTML;
        }
    }

    function requestEmailOtp(button) {
        const emailInput = document.getElementById('studentProfileEmail');
        if (!emailInput || !emailInput.checkValidity()) {
            const help = document.getElementById('studentEmailChangeHelp');
            if (help) help.textContent = 'Enter a valid email address before requesting the verification code.';
            emailInput?.reportValidity();
            emailInput?.focus();
            return;
        }

        setButtonBusy(button, true, 'Sending...');
        postProfileAction({ action: 'request_email_change', email: emailInput.value })
            .then((data) => {
                if (data.status !== 'success') throw new Error(data.message || 'The verification email could not be sent.');
                document.getElementById('studentEmailChangeRequestId').value = data.request_id || '';
                document.getElementById('studentEmailPendingAddress').textContent = emailInput.value.trim();
                document.getElementById('studentEmailOtpPanel').classList.remove('d-none');
                document.getElementById('studentEmailChangeHelp').textContent = 'The code expires in 10 minutes. Your current email remains active until verification succeeds.';
                document.getElementById('studentEmailOtp').value = '';
                document.getElementById('studentEmailOtp').focus();
                showProfileToast(data.message, 'success');
            })
            .catch((error) => showProfileToast(error.message || 'The verification email could not be sent.', 'danger'))
            .finally(() => setButtonBusy(button, false, 'Sending...'));
    }

    function verifyEmailOtp(button) {
        const otpInput = document.getElementById('studentEmailOtp');
        const requestId = document.getElementById('studentEmailChangeRequestId')?.value || '';
        if (!otpInput || !otpInput.checkValidity() || !/^\d{6}$/.test(otpInput.value.trim())) {
            otpInput?.reportValidity();
            return;
        }

        setButtonBusy(button, true, 'Verifying...');
        postProfileAction({ action: 'verify_email_change', request_id: requestId, otp: otpInput.value.trim() })
            .then((data) => {
                if (data.status !== 'success') throw new Error(data.message || 'The verification code could not be confirmed.');
                const emailInput = document.getElementById('studentProfileEmail');
                const requestButton = document.getElementById('studentEmailRequestOtp');
                emailInput.value = data.email || emailInput.value;
                emailInput.disabled = true;
                requestButton.disabled = true;
                document.getElementById('studentEmailOtpPanel').classList.add('d-none');
                document.getElementById('studentEmailChangeHelp').textContent = 'If you have any issue related to your email, please contact your IT Department.';
                showProfileToast(data.message, 'success');
            })
            .catch((error) => showProfileToast(error.message || 'The verification code could not be confirmed.', 'danger'))
            .finally(() => {
                if (!document.getElementById('studentEmailOtpPanel')?.classList.contains('d-none')) {
                    setButtonBusy(button, false, 'Verifying...');
                }
            });
    }

    document.querySelectorAll('.student-profile-toast[data-message]').forEach((toast) => {
        showProfileToast(toast.dataset.message || '', toast.dataset.type || 'info');
        toast.remove();
    });

    if (!window.studentProfileFormHandlersBound) {
        window.studentProfileFormHandlersBound = true;
        document.addEventListener('submit', function(e) {
            if (e.target?.matches('#formStudentProfile')) {
                submitProfileForm(e, e.target);
            }
        });
    }

    if (!window.studentProfileEmailHandlersBound) {
        window.studentProfileEmailHandlersBound = true;
        document.addEventListener('click', function(e) {
            const requestButton = e.target.closest('#studentEmailRequestOtp');
            if (requestButton) {
                requestEmailOtp(requestButton);
                return;
            }
            const verifyButton = e.target.closest('#studentEmailVerifyOtp');
            if (verifyButton) verifyEmailOtp(verifyButton);
        });

        document.addEventListener('keydown', function(e) {
            if (e.key !== 'Enter') return;
            if (e.target?.matches('#studentProfileEmail')) {
                e.preventDefault();
                document.getElementById('studentEmailRequestOtp')?.click();
            } else if (e.target?.matches('#studentEmailOtp')) {
                e.preventDefault();
                document.getElementById('studentEmailVerifyOtp')?.click();
            }
        });
    }
})();
