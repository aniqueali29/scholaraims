(function () {
  'use strict';

  function initSecurityCenter() {
    const root = document.querySelector('[data-security-center]');
    if (!root || root.dataset.bound === '1') return;
    root.dataset.bound = '1';
    const csrf = root.dataset.csrf || '';

    const tabs = Array.from(root.querySelectorAll('[data-security-tab]'));
    tabs.forEach((button, index) => {
      button.tabIndex = button.classList.contains('active') ? 0 : -1;
      button.addEventListener('keydown', (event) => {
        const positions = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1 };
        const next = positions[event.key];
        if (!Number.isInteger(next)) return;
        event.preventDefault();
        const target = tabs[(next + tabs.length) % tabs.length];
        target.focus();
        target.click();
      });
      button.addEventListener('click', () => {
        tabs.forEach((item) => {
          const selected = item === button;
          item.tabIndex = selected ? 0 : -1;
          item.classList.toggle('active', selected);
          item.setAttribute('aria-selected', selected ? 'true' : 'false');
        });
        root.querySelectorAll('[data-security-panel]').forEach((panel) => panel.classList.toggle('active', panel.dataset.securityPanel === button.dataset.securityTab));
      });
    });

    function bindSearch(inputSelector, itemSelector) {
      const input = root.querySelector(inputSelector);
      if (!input) return;
      const items = Array.from(root.querySelectorAll(itemSelector));
      const empty = input.closest('[data-security-panel]').querySelector('[data-search-empty]');
      input.addEventListener('input', () => {
        const needle = input.value.trim().toLowerCase();
        items.forEach((item) => {
          item.hidden = needle !== '' && !(item.dataset.search || '').includes(needle);
        });
        empty.hidden = !items.length || items.some(item => !item.hidden);
      });
    }
    bindSearch('[data-session-search]', '[data-session-table] tbody tr[data-search]');
    bindSearch('[data-alert-search]', '[data-alert-list] [data-search]');

    async function submit(action, payload) {
      const body = new URLSearchParams(Object.assign({ action, csrf_token: csrf }, payload));
      const endpoint = window.SAUrls && typeof window.SAUrls.studentManagement === 'function'
        ? window.SAUrls.studentManagement('security_center_ajax.php')
        : 'student_management/security_center_ajax.php';
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: body.toString()
      });
      const data = await response.json().catch(() => ({ success: false, message: 'Invalid server response.' }));
      if (!response.ok || !data.success) throw new Error(data.message || 'Security action failed.');
      if (typeof window.showToast === 'function') window.showToast(data.message || 'Security action completed.', 'success');
      window.setTimeout(() => window.location.reload(), 350);
    }

    function confirmAction(title, message, callback) {
      if (typeof window.smartConfirm === 'function') window.smartConfirm(title, message, callback);
      else if (typeof window.showToast === 'function') window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
    }

    root.addEventListener('click', (event) => {
      const refresh = event.target.closest('[data-security-refresh]');
      if (refresh) { window.location.reload(); return; }
      const one = event.target.closest('[data-revoke-session]');
      if (one) {
        confirmAction('Revoke session', 'This device will be signed out on its next request.', () => submit('revoke_session', { session_id: one.dataset.revokeSession }).catch(showError));
        return;
      }
      const all = event.target.closest('[data-revoke-account]');
      if (all) {
        confirmAction('Log out all devices', 'All other active sessions for this account will be revoked.', () => submit('revoke_account', { user_id: all.dataset.revokeAccount }).catch(showError));
        return;
      }
      const alertButton = event.target.closest('[data-alert-action]');
      if (alertButton) submit(alertButton.dataset.alertAction, { alert_id: alertButton.dataset.alertId }).catch(showError);
    });

    function showError(error) {
      if (typeof window.showToast === 'function') window.showToast(error.message || 'Security action failed.', 'danger');
    }
  }

  window.initSecurityCenter = initSecurityCenter;
  initSecurityCenter();
})();
