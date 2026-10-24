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
                <p class="text-muted mb-0">Choose an attempt to review its answers.</p>
            </div>
            <div class="modal-footer border-top-0 py-2 px-4">
                <button type="button" class="btn btn-sm btn-light border rounded-3 px-3 fw-bold" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE; ?>">
function escapeQuizReviewHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[character]);
}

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
    if (window.SAOperationalLoaders) window.SAOperationalLoaders.showQuizAttemptReview(body);
    else if (window.SASkeleton) window.SASkeleton.replace(body, 'details', 'Loading quiz attempt review');

    if (!modalEl.dataset.loaderCleanupBound) {
        modalEl.addEventListener('hidden.bs.modal', function() {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(body);
            else if (window.SASkeleton) window.SASkeleton.hide(body);
        });
        modalEl.dataset.loaderCleanupBound = '1';
    }

    const fd = new FormData();
    fd.append('action', 'get_review_data');
    fd.append('attempt_id', attemptId);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');

    fetch(`quiz_results.php?quiz_id=<?php echo $quiz_id ?? 0; ?>`, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(body);
            else if (window.SASkeleton) window.SASkeleton.hide(body);
            if (res.success && res.data) {
                let html = '';
                const incidents = Array.isArray(res.violation_events) ? res.violation_events : [];
                if (incidents.length) {
                    html += `<div class="alert alert-warning border-warning-subtle mb-3">
                        <div class="fw-bold mb-2"><i class="fas fa-shield-alt me-1"></i> Anti-cheat incidents</div>
                        ${incidents.map(incident => `<div class="small d-flex justify-content-between gap-3">
                            <span>Focus loss ${escapeQuizReviewHtml(incident.violation_number)}/${escapeQuizReviewHtml(incident.violation_limit)}${incident.terminal_outcome === 'disqualified' ? ' · Disqualified' : ''}</span>
                            <time>${escapeQuizReviewHtml(incident.occurred_at)}</time>
                        </div>`).join('')}
                    </div>`;
                }
                res.data.forEach((q, idx) => {
                    const isCorrect = (q.is_correct == 1);
                    const selectedKey = /^[A-D]$/.test(String(q.selected_option || '')) ? String(q.selected_option) : '';
                    const correctKey = /^[A-D]$/.test(String(q.correct_option || '')) ? String(q.correct_option) : '';
                    const selected = selectedKey || 'None';
                    const correct = correctKey || '-';
                    const questionText = escapeQuizReviewHtml(q.question_text);
                    const selectedText = selectedKey ? escapeQuizReviewHtml(q['option_' + selectedKey.toLowerCase()] || '') : 'No answer';
                    const correctText = correctKey ? escapeQuizReviewHtml(q['option_' + correctKey.toLowerCase()] || '') : '';
                    
                    html += `
                        <div class="p-3 mb-3 rounded-3 border ${isCorrect ? 'border-success-subtle bg-success-subtle bg-opacity-10' : 'border-danger-subtle bg-danger-subtle bg-opacity-10'}">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge ${isCorrect ? 'bg-success' : 'bg-danger'} px-2 py-1">Question ${idx + 1}</span>
                                <span class="badge ${isCorrect ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'} border">
                                    ${isCorrect ? '<i class="fas fa-check me-1"></i> Correct' : '<i class="fas fa-times me-1"></i> Incorrect'}
                                </span>
                            </div>
                            <div class="fw-semibold text-dark mb-2">${questionText}</div>
                            <div class="small">
                                <div class="mb-1">Selected Answer: <b class="${isCorrect ? 'text-success' : 'text-danger'}">${selected}</b> (${selectedText})</div>
                                ${!isCorrect ? `<div class="text-success">Correct Answer: <b>${correct}</b> (${correctText})</div>` : ''}
                            </div>
                        </div>
                    `;
                });
                body.innerHTML = html;
            } else {
                body.innerHTML = `<div class="alert alert-danger mb-0">${escapeQuizReviewHtml(res.error || 'Failed to load review data.')}</div>`;
            }
        })
        .catch(() => {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(body);
            else if (window.SASkeleton) window.SASkeleton.hide(body);
            body.innerHTML = `<div class="alert alert-danger mb-0">Network error loading submission review.</div>`;
        });
});
</script>
