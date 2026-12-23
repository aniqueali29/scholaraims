function updateFileLabel(input) {
    const label = document.getElementById('fileLabel');
    const dropZone = document.getElementById('dropZone');
    
    if (input.files && input.files[0]) {
        const fileName = input.files[0].name;
        label.innerHTML = '<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i> </span>';
        label.querySelector('span').append(document.createTextNode(fileName));
        if (dropZone) {
            dropZone.classList.add('border-primary', 'bg-primary', 'bg-opacity-10');
            dropZone.classList.remove('border-dashed', 'bg-light');
        }
    } else {
        if (label) label.innerText = 'Drag & drop or Click to Browse';
        if (dropZone) {
            dropZone.classList.remove('border-primary', 'bg-primary', 'bg-opacity-10');
            dropZone.classList.add('border-dashed', 'bg-light');
        }
    }
}

document.querySelectorAll('.student-homework-toast[data-message]').forEach(function(toast) {
    if (typeof window.showToast === 'function') {
        window.showToast(toast.dataset.message || '', toast.dataset.type || 'info');
    }
    toast.remove();
});

function homeworkFileUrl(kind, id) {
    return `../api/view_homework_file.php?kind=${encodeURIComponent(kind)}&id=${encodeURIComponent(id)}`;
}

function viewAssignment(data) {
    document.getElementById('viewTitle').innerText = data.title;
    document.getElementById('viewDueDate').innerText = data.due_date;
    document.getElementById('viewDescription').innerText = data.description || 'No description provided.';
    
    // Status Badge Logic
    const badge = document.getElementById('viewStatus');
    badge.className = 'badge border rounded-pill px-3 py-2 fw-bold';
    if (data.sub_status === 'submitted') {
        badge.classList.add('bg-info', 'bg-opacity-10', 'text-info', 'border-info');
        badge.innerText = 'SUBMITTED';
    } else if (data.sub_status === 'approved') {
        badge.classList.add('bg-success', 'bg-opacity-10', 'text-success', 'border-success');
        badge.innerText = 'APPROVED';
    } else if (data.sub_status === 'rejected') {
        badge.classList.add('bg-danger', 'bg-opacity-10', 'text-danger', 'border-danger');
        badge.innerText = 'REJECTED';
    } else {
        badge.classList.add('bg-secondary', 'bg-opacity-10', 'text-secondary', 'border-secondary');
        badge.innerText = 'NOT SUBMITTED';
    }

    // Feedback & Grade Display
    const feedbackSection = document.getElementById('feedbackSection');
    const hasGrade = data.grade != null && data.grade !== '';
    if (hasGrade || data.feedback) {
        feedbackSection.classList.remove('d-none');
        const gradeDisplay = document.getElementById('viewGradeDisplay');
        if (hasGrade) {
            gradeDisplay.innerHTML = '<i class="fas fa-star me-2"></i>Grade: <span class="text-primary"></span>';
            gradeDisplay.querySelector('span').textContent = `${data.grade} / ${Number(data.total_marks)}`;
        } else {
            gradeDisplay.innerText = 'Grade: Not Assigned';
        }
        document.getElementById('viewFeedback').innerText = data.feedback || 'No written feedback provided.';
    } else {
        feedbackSection.classList.add('d-none');
    }

    // Attachments
    const attContainer = document.getElementById('viewAttachments');
    if (data.file_path) {
        const fileUrl = homeworkFileUrl('assignment', data.id);
        const isImage = data.file_path.match(/\.(jpg|jpeg|png|gif|webp)$/i);
        
        if (isImage) {
            attContainer.innerHTML = `
                <div class="position-relative overflow-hidden rounded-3 border shadow-sm homework-attachment-thumb">
                    <img src="${fileUrl}" class="w-100 h-100" id="viewAttImg">
                    <a href="${fileUrl}&amp;download=1" class="position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center bg-dark bg-opacity-50 opacity-0 hover-opacity-100 text-white text-decoration-none transition-all" download>
                        <i class="fas fa-download"></i>
                    </a>
                </div>
            `;
            const imgEl = document.getElementById('viewAttImg');
            if (imgEl) {
                imgEl.addEventListener('error', function() {
                    this.src = '../assets/img/logo.png';
                });
            }
        } else {
            attContainer.innerHTML = `
                <a href="${fileUrl}&amp;download=1" class="d-flex align-items-center p-3 rounded-3 border text-decoration-none text-dark bg-white shadow-sm hover-shadow transition-all homework-file-link" download>
                    <div class="bg-primary bg-opacity-10 text-primary rounded-circle p-2 me-3">
                        <i class="fas fa-file-alt fa-lg"></i>
                    </div>
                    <div>
                        <div class="fw-bold small text-truncate homework-file-name">Attachment</div>
                        <div class="small text-muted homework-file-help">Click to download</div>
                    </div>
                </a>
            `;
        }
    } else {
        attContainer.innerHTML = `
            <div class="bg-light rounded-3 p-4 text-center w-100 border border-dashed text-muted small">
                No reference materials attached.
            </div>
        `;
    }

    new bootstrap.Modal(document.getElementById('viewAssignmentModal')).show();
}

function openSubmitModal(data) {
    const id = document.getElementById('submitHwId');
    if (id.value !== String(data.id)) {
        id.form.reset();
        updateFileLabel(id.form.querySelector('#fileInput'));
    }
    id.value = data.id;
    new bootstrap.Modal(document.getElementById('submitAssignmentModal')).show();
}

// AJAX Submission Fix & SPA Event Lifecycle
(function(){
    if (typeof $ !== 'undefined') {
        $(document).off('.studentHomework');

        $(document).on('submit.studentHomework', '#submitHomeworkForm', function(e) {
            e.preventDefault();
            const form = this;
            const btn = form.querySelector('button[type="submit"]');
            const originalText = btn ? btn.innerHTML : '';

            const submitOnce = function() {
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Submitting...';
                }

                const formData = new FormData(form);
                formData.set('action', 'submit_assignment');

                fetch('student_homework.php?ajax=1', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(async response => {
                    const raw = await response.text();
                    let data;
                    try {
                        data = JSON.parse(raw);
                    } catch (error) {
                        throw new Error('The server did not return a valid upload response. Please try again.');
                    }
                    if (!response.ok || !data.success) {
                        throw new Error(data.message || 'The assignment could not be submitted.');
                    }
                    bootstrap.Modal.getInstance(document.getElementById('submitAssignmentModal'))?.hide();
                    form.reset();
                    updateFileLabel(form.querySelector('#fileInput'));
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    if (typeof loadModule === 'function') loadModule('student_homework.php');
                })
                .catch(err => {
                    console.error('Submission Error:', err);
                    if (typeof showToast === 'function') showToast('Error: ' + err.message, 'danger');
                })
                .finally(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = originalText;
                    }
                });
            };

            if (typeof window.smartConfirm === 'function') {
                window.smartConfirm(
                    'Submit Assignment',
                    'Once submitted, you cannot replace or resubmit this assignment. Please review your file, link, and notes before continuing.',
                    submitOnce
                );
            } else if (typeof showToast === 'function') {
                showToast('Confirmation is unavailable. Refresh the page and try again.', 'danger');
            }
        });

        $(document).on('change.studentHomework', '#fileInput', function() {
            if (typeof updateFileLabel === 'function') updateFileLabel(this);
        });

        $(document).on('click.studentHomework', '.js-btn-open-submit[data-hw]', function() {
            try {
                const data = JSON.parse(this.dataset.hw);
                if (typeof openSubmitModal === 'function') openSubmitModal(data);
            } catch (err) {}
        });

        $(document).on('click.studentHomework', '.js-btn-view-assignment[data-hw]', function() {
            try {
                const data = JSON.parse(this.dataset.hw);
                if (typeof viewAssignment === 'function') viewAssignment(data);
            } catch (err) {}
        });
    }
})();
