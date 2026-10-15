<!-- Global Toast Notifications Container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3 toast-container-high">
    <!-- Toasts get injected here -->
</div>

<!-- Global Confirmation Modal -->
<div class="modal fade smart-confirm-modal" id="smartConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered smart-confirm-dialog">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-body p-4 text-center">
                <div class="mb-3 text-warning">
                    <i class="fas fa-exclamation-circle fa-3x"></i>
                </div>
                <h5 class="fw-bold mb-2" id="smartConfirmTitle">Confirmation</h5>
                <p class="text-muted small mb-4" id="smartConfirmMessage">Are you sure you want to proceed?</p>
                <div class="d-flex gap-2 justify-content-center mt-3">
                    <button type="button" class="btn btn-light fw-bold px-4 py-2 smart-confirm-cancel" data-smart-confirm-cancel>Cancel</button>
                    <button type="button" class="btn btn-primary fw-bold px-4 py-2 smart-confirm-btn" id="smartConfirmBtn">Confirm</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Global Prompt Modal -->
<div class="modal fade smart-confirm-modal" id="smartPromptModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered smart-confirm-dialog">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-body p-4">
                <div class="mb-3 text-center text-primary">
                    <i class="fas fa-edit fa-3x"></i>
                </div>
                <h5 class="fw-bold mb-2 text-center" id="smartPromptTitle">Input Required</h5>
                <p class="text-muted small mb-3 text-center" id="smartPromptMessage">Please enter a value:</p>
                <div class="mb-4">
                    <input type="text" id="smartPromptInput" class="form-control rounded-pill px-3 shadow-none border-primary border-opacity-25" placeholder="Enter here...">
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-0 flex-grow-1 fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary rounded-pill px-0 flex-grow-1 fw-bold" id="smartPromptBtn">Submit</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
/**
 * Display a global toast notification
 * @param {string} message - The message to display
 * @param {string} type - 'success', 'danger', 'warning', 'info'
 * @param {number} delay - Duration in ms (default 5000)
 */
window.showToast = function(message, type = 'danger', delay = 5000) {
    // Map simplified types to Bootstrap colors
    const typeMap = {
        'success': 'success',
        'error': 'danger',    // Alias
        'danger': 'danger',
        'warning': 'warning',
        'info': 'primary'
    };
    
    const bsType = typeMap[type] || 'primary';
    
    // Icons
    const icons = {
        'success': 'fas fa-check-circle',
        'danger': 'fas fa-times-circle',
        'warning': 'fas fa-exclamation-triangle',
        'primary': 'fas fa-info-circle'
    };
    const iconClass = icons[bsType] || 'fas fa-bell';

    // Unique ID
    const toastId = 'toast-' + Date.now() + '-' + Math.floor(Math.random() * 1000);

    // Template
    const textColor = bsType === 'warning' ? 'text-dark' : 'text-white';
    const template = `
    <div id="${toastId}" class="toast align-items-center bg-${bsType} ${textColor} border-0 shadow-lg mb-2 slide-in-bottom" role="alert" aria-live="assertive" aria-atomic="true">
      <div class="d-flex">
        <div class="toast-body fw-medium">
          <i class="${iconClass} me-2 fs-5 align-middle"></i>
          <span class="align-middle" data-toast-message></span>
        </div>
        <button type="button" class="btn-close ${bsType === 'warning' ? '' : 'btn-close-white'} me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
    `;

    // Inject into the dedicated high-layer container. Keep it attached directly
    // to <body> so parent stacking contexts from SPA modules cannot trap it
    // behind Bootstrap modals/backdrops.
    let container = document.querySelector('.toast-container-high');
    if (!container) {
        container = document.createElement('div');
        container.className = 'toast-container position-fixed bottom-0 end-0 p-3 toast-container-high';
    }
    document.body.appendChild(container);
    container.classList.remove('top-0');
    container.classList.add('bottom-0', 'end-0');
    container.style.setProperty('z-index', '2147483647', 'important');
    container.style.setProperty('position', 'fixed', 'important');
    container.style.setProperty('right', '0', 'important');
    container.style.setProperty('bottom', '0', 'important');
    container.style.setProperty('top', 'auto', 'important');
    
    // Create element from string
    const tempDiv = document.createElement('div');
    tempDiv.innerHTML = template.trim();
    const toastEl = tempDiv.firstChild;
    toastEl.querySelector('[data-toast-message]').textContent = message;
    
    container.appendChild(toastEl);

    // Bootstrap Initialization
    if (typeof bootstrap !== 'undefined') {
        const toast = new bootstrap.Toast(toastEl, { delay: delay });
        toast.show();
        
        // Auto-remove from DOM after hide
        toastEl.addEventListener('hidden.bs.toast', function () {
            toastEl.remove();
        });
    } else {
        // Fallback for non-BS environments
        toastEl.classList.add('show');
        setTimeout(() => toastEl.remove(), delay);
    }
}

/**
 * Global smart confirmation dialog
 * @param {string} title - Modal title
 * @param {string} message - Modal message
 * @param {function} onConfirm - Callback on confirmation
 * @param {object} options - Optional confirmLabel and cancelLabel overrides
 */
window.smartConfirm = function(title, message, onConfirm, options = {}) {
    let modalEl = document.getElementById('smartConfirmModal');
    
    // RESCUE: If modal is missing from DOM, recreate it on the fly (Issue 31)
    if (!modalEl) {
        const modalHtml = `
        <div class="modal fade smart-confirm-modal" id="smartConfirmModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-sm modal-dialog-centered smart-confirm-dialog">
                <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                    <div class="modal-body p-4 text-center">
                        <div class="mb-3 text-warning"><i class="fas fa-exclamation-circle fa-3x"></i></div>
                        <h5 class="fw-bold mb-2" id="smartConfirmTitle">Confirmation</h5>
                        <p class="text-muted small mb-4" id="smartConfirmMessage">Are you sure you want to proceed?</p>
                        <div class="d-flex gap-2 justify-content-center mt-3">
                            <button type="button" class="btn btn-light fw-bold px-4 py-2 smart-confirm-cancel" data-smart-confirm-cancel>Cancel</button>
                            <button type="button" class="btn btn-primary fw-bold px-4 py-2 smart-confirm-btn" id="smartConfirmBtn">Confirm</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>`;
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        modalEl = document.getElementById('smartConfirmModal');
    }

    const closeConfirm = () => {
        if (modalEl.contains(document.activeElement)) {
            document.activeElement.blur();
        }
        modalEl.classList.remove('show', 'is-open');
        modalEl.setAttribute('aria-hidden', 'true');
        modalEl.removeAttribute('aria-modal');
        modalEl.removeAttribute('role');
        document.body.classList.remove('modal-open');
        document.querySelectorAll('.smart-confirm-backdrop').forEach(backdrop => backdrop.remove());
    };

    modalEl.removeAttribute('aria-hidden');
    modalEl.setAttribute('aria-modal', 'true');
    modalEl.setAttribute('role', 'dialog');
    document.getElementById('smartConfirmTitle').innerText = title;
    const confirmMsgEl = document.getElementById('smartConfirmMessage');
    if (confirmMsgEl) {
        if (typeof message === 'string' && message.includes('<') && message.includes('>')) {
            confirmMsgEl.innerHTML = message;
        } else {
            confirmMsgEl.textContent = message;
        }
    }
    
    const confirmBtn = document.getElementById('smartConfirmBtn');
    const cancelBtn = modalEl.querySelector('[data-smart-confirm-cancel]');
    
    // Use a fresh listener to avoid multiple callbacks
    const newConfirmBtn = confirmBtn.cloneNode(true);
    confirmBtn.parentNode.replaceChild(newConfirmBtn, confirmBtn);
    const newCancelBtn = cancelBtn ? cancelBtn.cloneNode(true) : null;
    if (cancelBtn && newCancelBtn) {
        cancelBtn.parentNode.replaceChild(newCancelBtn, cancelBtn);
    }
    
    const isActionConfirm = (typeof onConfirm === 'function');
    if (newCancelBtn) {
        newCancelBtn.style.display = isActionConfirm ? '' : 'none';
        newCancelBtn.textContent = options.cancelLabel || 'Cancel';
    }
    newConfirmBtn.textContent = options.confirmLabel || (isActionConfirm ? 'Confirm' : 'OK');
    
    newConfirmBtn.addEventListener('click', function() {
        if (isActionConfirm) {
            onConfirm();
        }
        closeConfirm();
    });
    if (newCancelBtn) {
        newCancelBtn.addEventListener('click', closeConfirm);
    }
    
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop fade show smart-confirm-backdrop';
    backdrop.addEventListener('click', closeConfirm);
    document.body.appendChild(backdrop);
    document.body.classList.add('modal-open');
    modalEl.classList.add('show', 'is-open');
    newConfirmBtn.focus();
}

/**
 * Global smart prompt dialog
 * @param {string} title - Modal title
 * @param {string} message - Modal message
 * @param {string} defaultValue - Initial input value
 * @param {function} onSubmit - Callback with input value
 */
window.smartPrompt = function(title, message, defaultValue, onSubmit) {
    let modalEl = document.getElementById('smartPromptModal');
    if (!modalEl) {
        const modalHtml = `
        <div class="modal fade smart-confirm-modal" id="smartPromptModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-sm modal-dialog-centered smart-confirm-dialog">
                <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                    <div class="modal-body p-4">
                        <div class="mb-3 text-center text-primary"><i class="fas fa-edit fa-3x"></i></div>
                        <h5 class="fw-bold mb-2 text-center" id="smartPromptTitle">Input Required</h5>
                        <p class="text-muted small mb-3 text-center" id="smartPromptMessage">Please enter a value:</p>
                        <div class="mb-4">
                            <input type="text" id="smartPromptInput" class="form-control rounded-pill px-3 shadow-none border-primary border-opacity-25" placeholder="Enter here...">
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light rounded-pill px-0 flex-grow-1 fw-bold" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary rounded-pill px-0 flex-grow-1 fw-bold" id="smartPromptBtn">Submit</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>`;
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        modalEl = document.getElementById('smartPromptModal');
    }
    const inputEl = document.getElementById('smartPromptInput');
    if (!modalEl || !inputEl) {
        if (typeof window.showToast === 'function') {
            window.showToast('Input dialog is unavailable. Please refresh and try again.', 'danger');
        }
        return;
    }

    const returnFocusEl = document.activeElement;
    const hostModalEl = Array.from(document.querySelectorAll('.modal.show')).find(
        candidate => candidate !== modalEl && !candidate.classList.contains('smart-confirm-modal')
    ) || null;
    if (hostModalEl) {
        // Keep nested prompts inside Bootstrap's active focus trap so the input remains editable.
        hostModalEl.appendChild(modalEl);
    }

    const closePrompt = () => {
        if (modalEl.contains(document.activeElement)) {
            document.activeElement.blur();
        }
        modalEl.classList.remove('show', 'is-open');
        modalEl.setAttribute('aria-hidden', 'true');
        modalEl.removeAttribute('aria-modal');
        modalEl.removeAttribute('role');
        document.querySelectorAll('.smart-prompt-backdrop').forEach(backdrop => backdrop.remove());
        document.body.appendChild(modalEl);
        document.body.classList.toggle('modal-open', !!document.querySelector('.modal.show'));
        if (returnFocusEl instanceof HTMLElement && returnFocusEl.isConnected) {
            returnFocusEl.focus();
        }
    };

    modalEl.removeAttribute('aria-hidden');
    modalEl.setAttribute('aria-modal', 'true');
    modalEl.setAttribute('role', 'dialog');
    document.getElementById('smartPromptTitle').innerText = title;
    document.getElementById('smartPromptMessage').innerText = message;
    inputEl.value = defaultValue || '';
    
    const submitBtn = document.getElementById('smartPromptBtn');
    const cancelBtn = modalEl.querySelector('[data-bs-dismiss="modal"]');
    const newSubmitBtn = submitBtn.cloneNode(true);
    submitBtn.parentNode.replaceChild(newSubmitBtn, submitBtn);
    const newCancelBtn = cancelBtn ? cancelBtn.cloneNode(true) : null;
    if (cancelBtn && newCancelBtn) {
        cancelBtn.parentNode.replaceChild(newCancelBtn, cancelBtn);
    }
    
    const handleSubmit = () => {
        const value = inputEl.value;
        if (typeof onSubmit === 'function') onSubmit(value);
        closePrompt();
    };

    newSubmitBtn.addEventListener('click', handleSubmit);
    if (newCancelBtn) {
        newCancelBtn.addEventListener('click', closePrompt);
    }
    inputEl.onkeydown = (e) => { if (e.key === 'Enter') handleSubmit(); };
    
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop fade show smart-confirm-backdrop smart-prompt-backdrop';
    backdrop.addEventListener('click', closePrompt);
    (hostModalEl || document.body).appendChild(backdrop);
    document.body.classList.add('modal-open');
    modalEl.classList.add('show', 'is-open');
    setTimeout(() => inputEl.focus(), 500);
}

// Add simple animation styles
if (!window._toast_style_applied) {
    const toastStyle = document.createElement('style');
    const cspNonce = document.querySelector('script[nonce]')?.nonce || '';
    if (cspNonce) toastStyle.setAttribute('nonce', cspNonce);
    toastStyle.innerHTML = `
        .slide-in-bottom { animation: slideInBottom 0.3s cubic-bezier(0.25, 0.46, 0.45, 0.94) both; }
        .toast-container,
        .toast-container-high {
            position: fixed !important;
            z-index: 2147483647 !important;
            pointer-events: none;
        }
        .toast-container .toast,
        .toast-container-high .toast {
            pointer-events: auto;
        }
        .smart-confirm-modal { z-index: 11050; display: none; }
        .smart-confirm-modal.is-open { display: block; }
        .smart-confirm-dialog {
            z-index: 11051;
            max-width: 420px;
            width: calc(100% - 2rem);
            margin: 1.75rem auto;
        }
        .smart-confirm-backdrop { z-index: 11040; }
        .smart-confirm-cancel,
        .smart-confirm-btn {
            border-radius: 10px;
            min-width: 110px;
            font-size: 0.85rem;
        }
        .smart-confirm-cancel {
            border: 1px solid #e2e8f0;
        }
        .smart-confirm-btn {
            background: #2563eb;
            border: none;
        }
        @keyframes slideInBottom {
            0% { transform: translateY(20px); opacity: 0; }
            100% { transform: translateY(0); opacity: 1; }
        }
        /* Dark Mode Overrides for Confirm Modal */
        body.dark-mode #smartConfirmModal .modal-content {
            background-color: #1e1e1e !important;
            color: #fff !important;
            border: 1px solid #333 !important;
        }
        body.dark-mode #smartConfirmModal .btn-light {
            background-color: #333 !important;
            color: #fff !important;
            border: none !important;
        }
        body.dark-mode #smartConfirmModal .text-muted {
            color: #aaa !important;
        }
    `;
    document.head.appendChild(toastStyle);
    window._toast_style_applied = true;
}
</script>
