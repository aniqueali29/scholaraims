(function () {
  'use strict';
  if (window.studentPaymentLifecycleBound) return;
  window.studentPaymentLifecycleBound = true;

  const money = value => 'Rs. ' + Number(value || 0).toLocaleString('en-PK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const dateLabel = value => value ? new Date(value + 'T00:00:00').toLocaleDateString('en-PK', { day: '2-digit', month: 'short', year: 'numeric' }) : 'Date pending';
  const stateText = {
    paid: 'Paid', paid_late: 'Paid after due date', partial: 'Partially paid',
    partial_overdue: 'Partially paid · overdue', overdue: 'Overdue · unpaid',
    unpaid: 'Unpaid', due_today: 'Due today', upcoming: 'Upcoming · not billed',
    billing_pending: 'Billing pending · planned date passed', held: 'On hold · not billed',
    waived: 'Waived', cancelled: 'Cancelled'
  };
  const stateColor = {
    paid: 'success', paid_late: 'warning', partial: 'info', partial_overdue: 'danger',
    overdue: 'danger', unpaid: 'secondary', due_today: 'warning', upcoming: 'primary',
    billing_pending: 'warning', held: 'secondary', waived: 'secondary', cancelled: 'secondary'
  };
  const text = (tag, value, className) => {
    const element = document.createElement(tag);
    element.textContent = value;
    if (className) element.className = className;
    return element;
  };
  let rows = [];
  let filter = 'all';
  let requestSequence = 0;

  function matches(row) {
    if (filter === 'all') return true;
    if (filter === 'upcoming') return ['upcoming', 'held', 'billing_pending', 'due_today'].includes(row.state);
    if (filter === 'unpaid') return ['unpaid', 'partial', 'due_today'].includes(row.state);
    if (filter === 'overdue') return ['overdue', 'partial_overdue'].includes(row.state);
    if (filter === 'paid') return ['paid', 'paid_late'].includes(row.state);
    return true;
  }

  function renderTimeline(modal) {
    const timeline = modal.querySelector('#studentPaymentLifecycleTimeline');
    timeline.replaceChildren();
    const visible = rows.filter(matches);
    if (!visible.length) {
      timeline.append(text('p', 'No payments or installments in this view.', 'payment-lifecycle-empty'));
      return;
    }
    let month = '';
    for (const row of visible) {
      const rowMonth = row.due_date ? new Date(row.due_date + 'T00:00:00').toLocaleDateString('en-PK', { month: 'long', year: 'numeric' }) : 'Date pending';
      if (rowMonth !== month) {
        month = rowMonth;
        timeline.append(text('h6', month, 'payment-lifecycle-month'));
      }
      const card = text('div', '', 'payment-lifecycle-item is-' + row.state);
      const heading = text('div', '', 'payment-lifecycle-item-heading');
      const identity = text('div', '', 'payment-lifecycle-item-identity');
      identity.append(text('strong', row.title), text('div', [row.purpose, row.session, row.reference].filter(Boolean).join(' · '), 'payment-lifecycle-item-meta'));
      const badge = text('span', row.concession_pending ? 'Concession approval pending' : (stateText[row.state] || row.state), 'payment-lifecycle-status text-bg-' + (row.concession_pending ? 'warning' : (stateColor[row.state] || 'secondary')));
      heading.append(identity, badge);
      card.append(heading);
      const figures = text('div', '', 'payment-lifecycle-figures');
      for (const [label, value] of [
        [row.estimated ? 'Est. due' : 'Due', dateLabel(row.due_date)], ['Amount', money(row.amount)],
        ['Paid', money(row.paid)], ['Balance', money(row.balance)]
      ]) {
        const cell = text('div', '', 'payment-lifecycle-figure');
        cell.append(text('span', label), text('strong', value));
        figures.append(cell);
      }
      card.append(figures);
      if (row.concession_pending) {
        card.append(text('div', 'Shown at the current invoiced rate. Tuition payment and challan printing are on hold until the concession is decided.', 'payment-lifecycle-item-note'));
      }
      if (row.payments && row.payments.length) {
        card.append(text('div', 'Received: ' + row.payments.map(payment => dateLabel(payment.date) + ' (' + money(payment.amount) + ')').join(' · '), 'payment-lifecycle-item-note is-received'));
      } else if (row.kind === 'planned') {
        card.append(text('div', row.state === 'held'
          ? (row.estimated ? 'Estimated from the admission payment schedule. Actual tuition billing waits for full admission settlement.'
            : 'Billing is on hold until its required conditions are met.')
          : 'Projection only. No challan has been issued for this installment.', 'payment-lifecycle-item-note'));
      }
      timeline.append(card);
    }
  }

  function renderSummary(modal) {
    const summary = modal.querySelector('#studentPaymentLifecycleSummary');
    summary.replaceChildren();
    const issued = rows.filter(row => row.kind !== 'planned' && !['cancelled', 'waived'].includes(row.state));
    const cards = [
      ['Issued', issued.reduce((sum, row) => sum + Number(row.amount), 0), 'fa-file-invoice', 'issued'],
      ['Received', issued.reduce((sum, row) => sum + Number(row.paid), 0), 'fa-circle-check', 'received'],
      ['Outstanding', issued.reduce((sum, row) => sum + Number(row.balance), 0), 'fa-clock', 'outstanding'],
      ['Future projected', rows.filter(row => row.kind === 'planned').reduce((sum, row) => sum + Number(row.amount), 0), 'fa-calendar-days', 'projected']
    ];
    for (const [label, amount, icon, tone] of cards) {
      const card = text('div', '', 'payment-lifecycle-summary-card is-' + tone);
      const symbol = text('span', '', 'payment-lifecycle-summary-icon');
      const iconElement = text('i', '', 'fas ' + icon);
      iconElement.setAttribute('aria-hidden', 'true');
      symbol.append(iconElement);
      card.append(symbol, text('span', label, 'payment-lifecycle-summary-label'), text('strong', money(amount)));
      summary.append(card);
    }
  }

  document.addEventListener('click', async event => {
    const filterButton = event.target.closest('[data-lifecycle-filter]');
    if (filterButton) {
      const modal = filterButton.closest('#studentPaymentLifecycleModal');
      if (!modal) return;
      filter = filterButton.dataset.lifecycleFilter || 'all';
      modal.querySelectorAll('[data-lifecycle-filter]').forEach(button => {
        button.classList.toggle('is-active', button === filterButton);
        button.setAttribute('aria-pressed', button === filterButton ? 'true' : 'false');
      });
      renderTimeline(modal);
      return;
    }
    const button = event.target.closest('.js-btn-payment-lifecycle');
    if (!button) return;
    event.preventDefault();
    const currentRequest = ++requestSequence;
    const modal = document.getElementById('studentPaymentLifecycleModal');
    if (!modal || !window.bootstrap?.Modal) return;
    modal.querySelector('#studentPaymentLifecycleStudent').textContent = '';
    const loading = modal.querySelector('#studentPaymentLifecycleLoading');
    const content = modal.querySelector('#studentPaymentLifecycleContent');
    loading.textContent = 'Loading payment history and schedule…';
    loading.classList.remove('d-none');
    content.classList.add('d-none');
    filter = 'all';
    const allButton = modal.querySelector('[data-lifecycle-filter="all"]');
    modal.querySelectorAll('[data-lifecycle-filter]').forEach(item => {
      item.classList.toggle('is-active', item === allButton);
      item.setAttribute('aria-pressed', item === allButton ? 'true' : 'false');
    });
    window.bootstrap.Modal.getOrCreateInstance(modal).show();
    const body = new FormData();
    body.append('action_fetch', 'student_payment_lifecycle');
    body.append('student_id', button.dataset.studentId || '');
    body.append('csrf_token', window.currentCsrfToken || '');
    try {
      const context = ['academic', 'admission', 'examination'].includes(button.dataset.context) ? button.dataset.context : 'academic';
      const response = await fetch('students.php?context=' + encodeURIComponent(context), {
        method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });
      const data = await response.json();
      if (currentRequest !== requestSequence) return;
      if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Unable to load payment lifecycle.');
      rows = data.rows || [];
      modal.querySelector('#studentPaymentLifecycleStudent').textContent = [data.student?.name, data.student?.roll_no, 'As of ' + dateLabel(data.as_of)].filter(Boolean).join(' · ');
      renderSummary(modal);
      renderTimeline(modal);
      loading.classList.add('d-none');
      content.classList.remove('d-none');
    } catch (error) {
      if (currentRequest === requestSequence) loading.textContent = error.message || 'Unable to load payment lifecycle.';
    }
  });
})();
