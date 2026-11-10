(function () {
  const page = document.getElementById('emergencyReceiptsPage');
  if (!page || page.dataset.initialized === '1') return;
  page.dataset.initialized = '1';
  const notify = (message, type) => typeof window.showToast === 'function' ? window.showToast(message, type || 'info') : console[type === 'error' ? 'error' : 'log'](message);
  const navigateActivity = (tab, targetPage, limit) => {
    const params = new URLSearchParams({
      tab,
      recent_page: tab === 'recent' ? String(targetPage) : String(page.dataset.recentPage || 1),
      batch_page: tab === 'batches' ? String(targetPage) : String(page.dataset.batchPage || 1),
      limit: String(limit || page.dataset.limit || 25)
    });
    const moduleUrl = `emergency_receipts.php?${params.toString()}`;
    if (typeof window.loadModule === 'function') window.loadModule(moduleUrl);
    else window.location.href = `${window.location.pathname}?${params.toString()}`;
  };
  page.querySelectorAll('.emergency-page-link').forEach(button => button.addEventListener('click', () => {
    if (!button.closest('.page-item')?.classList.contains('disabled')) navigateActivity(button.dataset.tab || 'recent', Number(button.dataset.page || 1));
  }));
  page.querySelectorAll('.emergency-page-size').forEach(select => select.addEventListener('change', () => {
    const tab = select.closest('#batch-history-pane') ? 'batches' : 'recent';
    navigateActivity(tab, 1, Number(select.value || 25));
  }));
  const requestKey = () => (window.crypto && typeof window.crypto.randomUUID === 'function')
    ? window.crypto.randomUUID()
    : `${Date.now()}-${Math.random().toString(16).slice(2)}-${Math.random().toString(16).slice(2)}`;
  const submit = async form => {
    const response = await fetch('emergency_receipts.php?ajax=1', { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
    return response.json();
  };
  const printBatch = batchId => {
    const form = document.createElement('form');
    form.method = 'post'; form.action = page.dataset.printUrl || 'print-emergency-receipts'; form.target = '_blank';
    const csrf = document.createElement('input'); csrf.type = 'hidden'; csrf.name = 'csrf_token'; csrf.value = page.dataset.csrf || '';
    const id = document.createElement('input'); id.type = 'hidden'; id.name = 'batch_id'; id.value = String(batchId);
    form.append(csrf, id); document.body.appendChild(form); form.submit();
    window.setTimeout(() => form.remove(), 10000);
  };
  const batch = document.getElementById('emergencyBatchForm');
  if (batch) batch.addEventListener('submit', async event => {
    event.preventDefault(); const button = batch.querySelector('button[type="submit"]'); button.disabled = true;
    try { const result = await submit(batch); notify(result.message, result.status === 'success' ? 'success' : 'error'); if (result.status === 'success') { printBatch(result.batch_id); window.setTimeout(() => window.location.reload(), 1500); } }
    catch (_) { notify('Unable to reserve the receipt batch.', 'error'); } finally { button.disabled = false; }
  });
  const unavailable = document.getElementById('emergencyUnavailableForm');
  if (unavailable) unavailable.addEventListener('submit', async event => {
    event.preventDefault(); const button = unavailable.querySelector('button[type="submit"]'); button.disabled = true;
    try { const result = await submit(unavailable); notify(result.message, result.status === 'success' ? 'success' : 'error'); if (result.status === 'success') window.location.reload(); }
    catch (_) { notify('Unable to update the controlled voucher.', 'error'); } finally { button.disabled = false; }
  });
  const custody = document.getElementById('emergencyCustodyForm');
  if (custody) custody.addEventListener('submit', async event => {
    event.preventDefault(); const button = custody.querySelector('button[type="submit"]'); button.disabled = true;
    try { const result = await submit(custody); notify(result.message, result.status === 'success' ? 'success' : 'error'); if (result.status === 'success') window.location.reload(); }
    catch (_) { notify('Unable to transfer controlled batch custody.', 'error'); } finally { button.disabled = false; }
  });
  const refundForm = document.getElementById('refundEmergencyCreditForm');
  document.querySelectorAll('.refundEmergencyCredit').forEach(button => button.addEventListener('click', () => {
    if (!refundForm || !window.bootstrap) return;
    refundForm.querySelector('[name="student_credit_id"]').value = button.dataset.creditId || '';
    refundForm.querySelector('[name="admission_id"]').value = button.dataset.admissionId || '';
    refundForm.querySelector('[name="refund_request_key"]').value = requestKey();
    refundForm.querySelector('[name="amount"]').value = button.dataset.amount || '';
    refundForm.querySelector('[name="amount"]').max = button.dataset.amount || '';
    document.getElementById('refundEmergencyCreditLabel').textContent = `${button.dataset.receipt}: available Rs. ${button.dataset.amount}`;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('refundEmergencyCreditModal')).show();
  }));
  if (refundForm) refundForm.addEventListener('submit', async event => {
    event.preventDefault(); const button = refundForm.querySelector('button[type="submit"]'); button.disabled = true;
    try { const result = await submit(refundForm); notify(result.message, result.status === 'success' ? 'success' : 'error'); if (result.status === 'success') window.location.reload(); }
    catch (_) { notify('Unable to record the credit refund.', 'error'); } finally { button.disabled = false; }
  });
  const sourceCorrectionForm = document.getElementById('correctCollectionSourcesForm');
  document.querySelectorAll('.correctCollectionSources').forEach(button => button.addEventListener('click', () => {
    if (!sourceCorrectionForm || !window.bootstrap) return;
    sourceCorrectionForm.reset();
    sourceCorrectionForm.querySelector('[name="student_credit_id"]').value = button.dataset.creditId || '';
    sourceCorrectionForm.querySelector('[name="source_1_reference"]').value = button.dataset.receipt || '';
    sourceCorrectionForm.querySelector('[name="source_1_date"]').value = button.dataset.date || '';
    document.getElementById('correctCollectionSummary').textContent = `${button.dataset.receipt}: the two sources must total Rs. ${Number(button.dataset.amount || 0).toFixed(2)}.`;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('correctCollectionSourcesModal')).show();
  }));
  if (sourceCorrectionForm) sourceCorrectionForm.addEventListener('submit', async event => {
    event.preventDefault();
    const button = sourceCorrectionForm.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
      const result = await submit(sourceCorrectionForm);
      notify(result.message, result.status === 'success' ? 'success' : 'error');
      if (result.status === 'success') window.location.reload();
    } catch (_) {
      notify('Unable to save the collection-source correction.', 'error');
    } finally {
      button.disabled = false;
    }
  });
  const resolveModal = document.getElementById('resolveEmergencyCreditModal');
  const resolveCreditId = document.getElementById('resolveCreditId');
  const resolveInvoice = document.getElementById('resolveCreditInvoice');
  const resolveAmount = document.getElementById('resolveCreditAmount');
  const resolveSummary = document.getElementById('resolveCreditSummary');
  const creditPost = async (action, values) => {
    const data = new FormData();
    data.set('csrf_token', page.dataset.csrf || ''); data.set('action', action);
    Object.entries(values || {}).forEach(([key, value]) => data.set(key, value));
    const response = await fetch('emergency_receipts.php?ajax=1', { method: 'POST', body: data, credentials: 'same-origin' });
    return response.json();
  };
  const loadCredit = async creditId => {
    const result = await creditPost('credit_options', { student_credit_id: creditId });
    if (result.status !== 'success') throw new Error(result.message || 'Unable to load the credit.');
    const credit = result.credit;
    resolveSummary.textContent = `${credit.receipt_code} — ${credit.student_name} (${credit.roll_no}) — available Rs. ${Number(credit.available_amount).toFixed(2)}`;
    resolveAmount.dataset.available = String(credit.available_amount);
    resolveInvoice.innerHTML = '';
    (result.invoices || []).forEach(invoice => {
      const option = document.createElement('option'); option.value = invoice.id;
      option.dataset.outstanding = invoice.outstanding;
      option.textContent = `${invoice.consumer_number} — ${invoice.title} — due Rs. ${Number(invoice.outstanding).toFixed(2)}`;
      resolveInvoice.appendChild(option);
    });
    const maximum = Math.min(Number(credit.available_amount), Number(resolveInvoice.selectedOptions[0]?.dataset.outstanding || 0));
    resolveAmount.value = maximum > 0 ? maximum.toFixed(2) : '';
    resolveAmount.max = maximum > 0 ? String(maximum) : '';
  };
  if (resolveInvoice) resolveInvoice.addEventListener('change', () => {
    const outstanding = Number(resolveInvoice.selectedOptions[0]?.dataset.outstanding || 0);
    const available = Number(resolveAmount.dataset.available || 0);
    const maximum = Math.min(available, outstanding); resolveAmount.max = String(maximum); resolveAmount.value = maximum > 0 ? maximum.toFixed(2) : '';
  });
  document.querySelectorAll('.resolveEmergencyCredit').forEach(button => button.addEventListener('click', async () => {
    if (!resolveModal || !window.bootstrap) return;
    resolveCreditId.value = button.dataset.creditId || '';
    try { await loadCredit(resolveCreditId.value); bootstrap.Modal.getOrCreateInstance(resolveModal).show(); }
    catch (error) { notify(error.message, 'error'); }
  }));
  const runResolution = async (button, action, values) => {
    button.disabled = true;
    try { const result = await creditPost(action, { student_credit_id: resolveCreditId.value, ...values }); notify(result.message, result.status === 'success' ? 'success' : 'error'); if (result.status === 'success') window.location.reload(); }
    catch (_) { notify('Unable to resolve the emergency credit.', 'error'); } finally { button.disabled = false; }
  };
  const retryCredit = document.getElementById('retryEmergencyCredit');
  if (retryCredit) retryCredit.addEventListener('click', () => runResolution(retryCredit, 'retry_credit', {}));
  const allocateCredit = document.getElementById('allocateEmergencyCredit');
  if (allocateCredit) allocateCredit.addEventListener('click', () => runResolution(allocateCredit, 'allocate_credit', { invoice_id: resolveInvoice.value, amount: resolveAmount.value }));
  const reassignCredit = document.getElementById('reassignEmergencyCredit');
  if (reassignCredit) reassignCredit.addEventListener('click', () => runResolution(reassignCredit, 'reassign_credit', { roll_no: document.getElementById('resolveCreditRoll').value }));
})();
