<!-- Global Toast Notifications Container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 10600">
    <!-- Toasts get injected here -->
</div>

<!-- Global Confirmation Modal -->
<div class="modal fade" id="smartConfirmModal" tabindex="-1" style="display: none; z-index: 105000;">
    <div class="modal-dialog modal-sm modal-dialog-centered" style="z-index: 105001;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-body p-4 text-center">
                <div class="mb-3 text-warning">
                    <i class="fas fa-exclamation-circle fa-3x"></i>
                </div>
                <h5 class="fw-bold mb-2" id="smartConfirmTitle">Confirmation</h5>
                <p class="text-muted small mb-4" id="smartConfirmMessage">Are you sure you want to proceed?</p>
                <div class="d-flex gap-2 justify-content-center mt-3">
                    <button type="button" class="btn btn-light fw-bold px-4 py-2" data-bs-dismiss="modal" style="border-radius: 10px; border: 1px solid #e2e8f0; min-width: 110px; font-size: 0.85rem;">Cancel</button>
                    <button type="button" class="btn btn-primary fw-bold px-4 py-2" id="smartConfirmBtn" style="border-radius: 10px; background: #2563eb; border: none; min-width: 110px; font-size: 0.85rem;">Confirm</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Global Prompt Modal -->
<div class="modal fade" id="smartPromptModal" tabindex="-1" style="display: none; z-index: 105000;">
    <div class="modal-dialog modal-sm modal-dialog-centered" style="z-index: 105001;">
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
          <span class="align-middle">${message}</span>
        </div>
        <button type="button" class="btn-close ${bsType === 'warning' ? '' : 'btn-close-white'} me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
    `;

    // Inject into container
    const container = document.querySelector('.toast-container');
    if (!container) {
        console.error('Toast container not found!');
        return;
    }
    
    // Create element from string
    const tempDiv = document.createElement('div');
    tempDiv.innerHTML = template.trim();
    const toastEl = tempDiv.firstChild;
    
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
        toastEl.style.display = 'block';
        setTimeout(() => toastEl.remove(), delay);
    }
}

/**
 * Global smart confirmation dialog
 * @param {string} title - Modal title
 * @param {string} message - Modal message
 * @param {function} onConfirm - Callback on confirmation
 */
window.smartConfirm = function(title, message, onConfirm) {
    let modalEl = document.getElementById('smartConfirmModal');
    
    // RESCUE: If modal is missing from DOM, recreate it on the fly (Issue 31)
    if (!modalEl) {
        console.warn('SmartConfirm: Modal missing, recreating...');
        const modalHtml = `
        <div class="modal fade" id="smartConfirmModal" tabindex="-1" style="display: none; z-index: 10500;">
            <div class="modal-dialog modal-sm modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                    <div class="modal-body p-4 text-center">
                        <div class="mb-3 text-warning"><i class="fas fa-exclamation-circle fa-3x"></i></div>
                        <h5 class="fw-bold mb-2" id="smartConfirmTitle">Confirmation</h5>
                        <p class="text-muted small mb-4" id="smartConfirmMessage">Are you sure you want to proceed?</p>
                        <div class="d-flex gap-2 justify-content-center mt-3">
                            <button type="button" class="btn btn-light fw-bold px-4 py-2" data-bs-dismiss="modal" style="border-radius: 10px; border: 1px solid #e2e8f0; min-width: 110px; font-size: 0.85rem;">Cancel</button>
                            <button type="button" class="btn btn-primary fw-bold px-4 py-2" id="smartConfirmBtn" style="border-radius: 10px; background: #2563eb; border: none; min-width: 110px; font-size: 0.85rem;">Confirm</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>`;
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        modalEl = document.getElementById('smartConfirmModal');
    }

    if (typeof bootstrap === 'undefined') {
        // Fallback to native ONLY if bootstrap itself is missing
        if (confirm(message)) onConfirm();
        return;
    }

    const modal = new bootstrap.Modal(modalEl);
    modalEl.removeAttribute('aria-hidden');
    document.getElementById('smartConfirmTitle').innerText = title;
    document.getElementById('smartConfirmMessage').innerHTML = message;
    
    const confirmBtn = document.getElementById('smartConfirmBtn');
    
    // Use a fresh listener to avoid multiple callbacks
    const newConfirmBtn = confirmBtn.cloneNode(true);
    confirmBtn.parentNode.replaceChild(newConfirmBtn, confirmBtn);
    
    newConfirmBtn.addEventListener('click', function() {
        onConfirm();
        modal.hide();
    });
    
    modal.show();
}

/**
 * Global smart prompt dialog
 * @param {string} title - Modal title
 * @param {string} message - Modal message
 * @param {string} defaultValue - Initial input value
 * @param {function} onSubmit - Callback with input value
 */
window.smartPrompt = function(title, message, defaultValue, onSubmit) {
    const modalEl = document.getElementById('smartPromptModal');
    const inputEl = document.getElementById('smartPromptInput');
    if (!modalEl || !inputEl || typeof bootstrap === 'undefined') {
        const val = prompt(message, defaultValue);
        if (val !== null) onSubmit(val);
        return;
    }

    const modal = new bootstrap.Modal(modalEl);
    document.getElementById('smartPromptTitle').innerText = title;
    document.getElementById('smartPromptMessage').innerText = message;
    inputEl.value = defaultValue || '';
    
    const submitBtn = document.getElementById('smartPromptBtn');
    const newSubmitBtn = submitBtn.cloneNode(true);
    submitBtn.parentNode.replaceChild(newSubmitBtn, submitBtn);
    
    const handleSubmit = () => {
        const value = inputEl.value;
        onSubmit(value);
        modal.hide();
    };

    newSubmitBtn.addEventListener('click', handleSubmit);
    inputEl.onkeydown = (e) => { if (e.key === 'Enter') handleSubmit(); };
    
    modal.show();
    setTimeout(() => inputEl.focus(), 500);
}

// Add simple animation styles
// Add simple animation styles
if (!window._toast_style_applied) {
    const toastStyle = document.createElement('style');
    const cspNonce = document.querySelector('script[nonce]')?.nonce || '';
    if (cspNonce) toastStyle.setAttribute('nonce', cspNonce);
    toastStyle.innerHTML = `
        .slide-in-bottom { animation: slideInBottom 0.3s cubic-bezier(0.25, 0.46, 0.45, 0.94) both; }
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
