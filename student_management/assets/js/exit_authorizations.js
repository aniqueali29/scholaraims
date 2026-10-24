(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || window.currentCsrfToken || '';
    const endpoint = 'student_exit_authorizations.php?ajax=1';
    const feedback = document.getElementById('exitAuthFeedback');

    function notify(message, success) {
        if (typeof window.showToast === 'function') {
            window.showToast(message, success ? 'success' : 'error');
            return;
        }
        if (!feedback) return;
        feedback.className = `alert alert-${success ? 'success' : 'danger'}`;
        feedback.textContent = message;
        feedback.classList.remove('d-none');
    }

    function post(formData) {
        if (!formData.has('csrf_token')) formData.append('csrf_token', csrf);
        return fetch(endpoint, { method: 'POST', body: formData, headers: { 'X-CSRF-Token': csrf } })
            .then(async response => {
                const data = await response.json().catch(() => ({ success: false, message: 'Invalid server response.' }));
                if (!response.ok && !data.message) data.message = 'Request failed.';
                return data;
            });
    }

    const filterForm = document.getElementById('exitAuthorizationFilters');
    filterForm?.addEventListener('submit', event => {
        event.preventDefault();
        const params = new URLSearchParams(new FormData(filterForm));
        const module = `student_exit_authorizations.php?${params.toString()}`;
        if (typeof window.loadModule === 'function') window.loadModule(module);
        else window.location.href = module;
    });

    const type = document.getElementById('exitAuthType');
    const weekdays = document.getElementById('exitAuthWeekdays');
    const validUntil = document.getElementById('exitAuthValidUntil');
    const validUntilLabel = document.getElementById('exitAuthValidUntilLabel');
    function syncTypeFields() {
        const recurring = type?.value === 'recurring';
        weekdays?.classList.toggle('d-none', !recurring);
        if (validUntil) validUntil.required = !recurring;
        if (validUntilLabel) validUntilLabel.textContent = recurring ? 'Expires (optional)' : 'Expires';
    }
    type?.addEventListener('change', syncTypeFields);
    syncTypeFields();

    const studentSearch = document.getElementById('exitAuthStudentSearch');
    const studentResults = document.getElementById('exitAuthStudentResults');
    const studentId = document.getElementById('exitAuthStudentId');
    const selectedStudent = document.getElementById('exitAuthSelectedStudent');
    let searchTimer;
    studentSearch?.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        studentResults?.querySelector('button')?.click();
    });
    studentSearch?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        if (studentId) studentId.value = '';
        if (selectedStudent) selectedStudent.textContent = '';
        const query = studentSearch.value.trim();
        if (query.length < 2) {
            studentResults?.classList.add('d-none');
            return;
        }
        searchTimer = setTimeout(() => {
            if (studentResults) {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.showExitStudentLookup(studentResults);
                else if (window.SASkeleton) window.SASkeleton.replace(studentResults, 'lookup', 'Searching students for exit authorization');
                studentResults.classList.remove('d-none');
            }
            const data = new FormData();
            data.append('action', 'search_students');
            data.append('query', query);
            post(data).then(result => {
                if (!studentResults) return;
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(studentResults);
                else if (window.SASkeleton) window.SASkeleton.hide(studentResults);
                studentResults.innerHTML = '';
                if (!result.success) {
                    const error = document.createElement('div');
                    error.className = 'list-group-item text-danger';
                    error.textContent = result.message || 'Student search failed.';
                    studentResults.appendChild(error);
                    return;
                }
                (result.students || []).forEach(student => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'list-group-item list-group-item-action';
                    button.textContent = `${student.name} — ${student.roll_no} — ${student.class_name || ''}${student.section ? ` / ${student.section}` : ''}`;
                    button.addEventListener('click', () => {
                        if (studentId) studentId.value = student.id;
                        studentSearch.value = `${student.name} (${student.roll_no})`;
                        if (selectedStudent) selectedStudent.textContent = 'Student selected';
                        studentResults.classList.add('d-none');
                    });
                    studentResults.appendChild(button);
                });
                if (!result.students?.length) studentResults.innerHTML = '<div class="list-group-item text-muted">No active students found.</div>';
                studentResults.classList.remove('d-none');
            }).catch(() => {
                if (!studentResults) return;
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(studentResults);
                else if (window.SASkeleton) window.SASkeleton.hide(studentResults);
                studentResults.innerHTML = '<div class="list-group-item text-danger">Student search failed. Please try again.</div>';
                studentResults.classList.remove('d-none');
            });
        }, 250);
    });

    const createForm = document.getElementById('createExitAuthorizationForm');
    createForm?.addEventListener('submit', event => {
        event.preventDefault();
        if (createForm.dataset.submitting === '1') return;
        if (!studentId?.value) {
            notify('Select a student from the search results.', false);
            return;
        }
        const button = createForm.querySelector('button[type="submit"]');
        createForm.dataset.submitting = '1';
        button.disabled = true;
        const data = new FormData(createForm);
        post(data).then(result => {
            notify(result.message || 'Request completed.', !!result.success);
            if (result.success) {
                bootstrap.Modal.getInstance(document.getElementById('createExitAuthorizationModal'))?.hide();
                if (typeof window.loadModule === 'function') window.loadModule('student_exit_authorizations.php');
                else window.location.reload();
            }
        }).finally(() => {
            delete createForm.dataset.submitting;
            button.disabled = false;
        });
    });

    document.querySelectorAll('.js-revoke-exit-auth').forEach(button => button.addEventListener('click', () => {
        document.getElementById('revokeExitAuthorizationId').value = button.dataset.id || '';
        document.getElementById('revokeExitAuthorizationStudent').textContent = `Revoke authorization for ${button.dataset.student || 'this student'}?`;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('revokeExitAuthorizationModal')).show();
    }));

    const revokeForm = document.getElementById('revokeExitAuthorizationForm');
    revokeForm?.addEventListener('submit', event => {
        event.preventDefault();
        const button = revokeForm.querySelector('button[type="submit"]');
        button.disabled = true;
        const data = new FormData(revokeForm);
        data.append('action', 'revoke');
        post(data).then(result => {
            notify(result.message || 'Request completed.', !!result.success);
            if (result.success) {
                bootstrap.Modal.getInstance(document.getElementById('revokeExitAuthorizationModal'))?.hide();
                if (typeof window.loadModule === 'function') window.loadModule('student_exit_authorizations.php');
                else window.location.reload();
            }
        }).finally(() => { button.disabled = false; });
    });
})();
