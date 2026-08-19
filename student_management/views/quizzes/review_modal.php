<?php
/**
 * View Partial: Student Attempt Review Modal
 */
?>
<div class="modal fade" id="attemptReviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3 px-4">
                <div>
                    <h6 class="modal-title fw-bold text-dark mb-0" id="reviewModalStudentName">Student Attempt Review</h6>
                    <span class="small text-muted" id="reviewModalSubtitle">Marked options vs correct answer key</span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" id="reviewModalBody">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top-0 py-2 px-4">
                <button type="button" class="btn btn-sm btn-light border rounded-3 px-3 fw-bold" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE; ?>">
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.js-btn-view-review');
    if (!btn) return;

    const attemptId = btn.dataset.attemptId;
    const studentName = btn.dataset.name || 'Student';
    
    document.getElementById('reviewModalStudentName').innerText = `${studentName}'s Submission`;
    const modalEl = document.getElementById('attemptReviewModal');
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();

    const body = document.getElementById('reviewModalBody');
    body.innerHTML = `<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></div>`;

    const fd = new FormData();
    fd.append('action', 'get_review_data');
    fd.append('attempt_id', attemptId);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');

    fetch(`quiz_results.php?quiz_id=<?php echo $quiz_id ?? 0; ?>`, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.success && res.data) {
                let html = '';
                res.data.forEach((q, idx) => {
                    const isCorrect = (q.is_correct == 1);
                    const selected = q.selected_option || 'None';
                    const correct = q.correct_option || 'A';
                    
                    html += `
                        <div class="p-3 mb-3 rounded-3 border ${isCorrect ? 'border-success-subtle bg-success-subtle bg-opacity-10' : 'border-danger-subtle bg-danger-subtle bg-opacity-10'}">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge ${isCorrect ? 'bg-success' : 'bg-danger'} px-2 py-1">Question ${idx + 1}</span>
                                <span class="badge ${isCorrect ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'} border">
                                    ${isCorrect ? '<i class="fas fa-check me-1"></i> Correct' : '<i class="fas fa-times me-1"></i> Incorrect'}
                                </span>
                            </div>
                            <div class="fw-semibold text-dark mb-2">${q.question_text}</div>
                            <div class="small">
                                <div class="mb-1">Selected Answer: <b class="${isCorrect ? 'text-success' : 'text-danger'}">${selected}</b> (${q['option_' + selected.toLowerCase()] || 'No answer'})</div>
                                ${!isCorrect ? `<div class="text-success">Correct Answer: <b>${correct}</b> (${q['option_' + correct.toLowerCase()] || ''})</div>` : ''}
                            </div>
                        </div>
                    `;
                });
                body.innerHTML = html;
            } else {
                body.innerHTML = `<div class="alert alert-danger mb-0">${res.error || 'Failed to load review data.'}</div>`;
            }
        })
        .catch(() => {
            body.innerHTML = `<div class="alert alert-danger mb-0">Network error loading submission review.</div>`;
        });
});
</script>
