/**
 * Modern In-Page Confirmation Modal for Scholar Aims License Server
 */
function showServerConfirm(message, onConfirm, options = {}) {
    const title = options.title || 'Confirm Action';
    const confirmText = options.confirmText || 'Confirm';
    const isDanger = options.isDanger !== false;

    let modalEl = document.getElementById('serverConfirmModal');
    if (!modalEl) {
        modalEl = document.createElement('div');
        modalEl.id = 'serverConfirmModal';
        modalEl.className = 'modal fade';
        modalEl.tabIndex = -1;
        modalEl.innerHTML = `
            <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
                <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
                    <div class="modal-header border-0 pb-0 pt-4 px-4">
                        <h5 class="modal-title fw-bold fs-5" id="serverConfirmTitle" style="color: #111827;"></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body px-4 py-3 text-muted" id="serverConfirmBody" style="font-size: 0.95rem; line-height: 1.5;"></div>
                    <div class="modal-footer border-0 px-4 pb-4 pt-2 gap-2">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" id="serverConfirmBtn" class="btn rounded-pill px-4 fw-bold"></button>
                    </div>
                </div>
            </div>
        `;
        document.body.appendChild(modalEl);
    }

    document.getElementById('serverConfirmTitle').textContent = title;
    document.getElementById('serverConfirmBody').textContent = message;

    const confirmBtn = document.getElementById('serverConfirmBtn');
    confirmBtn.textContent = confirmText;
    confirmBtn.className = isDanger 
        ? 'btn btn-danger rounded-pill px-4 fw-bold' 
        : 'btn btn-primary rounded-pill px-4 fw-bold';

    if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
        const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        
        const newConfirmBtn = confirmBtn.cloneNode(true);
        confirmBtn.parentNode.replaceChild(newConfirmBtn, confirmBtn);
        
        newConfirmBtn.addEventListener('click', function() {
            bsModal.hide();
            if (typeof onConfirm === 'function') {
                onConfirm();
            }
        });

        bsModal.show();
    } else {
        // Fallback to native window.confirm if Bootstrap JS fails to load
        if (window.confirm(message)) {
            if (typeof onConfirm === 'function') {
                onConfirm();
            }
        }
    }
}
