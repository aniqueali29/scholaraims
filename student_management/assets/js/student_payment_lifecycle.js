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
      timeline.append(text('p', 'No payments or installments in this view.', 'text-muted text-center py-4'));
      return;
    }
    let month = '';
    for (const row of visible) {
      const rowMonth = row.due_date ? new Date(row.due_date + 'T00:00:00').toLocaleDateString('en-PK', { month: 'long', year: 'numeric' }) : 'Date pending';
      if (rowMonth !== month) {
        month = rowMonth;
        timeline.append(text('h6', month, 'mt-4 mb-2 text-primary'));
      }
      const card = text('div', '', 'border rounded p-3 mb-2 bg-white');
      const heading = text('div', '', 'd-flex flex-wrap align-items-start justify-content-between gap-2');
      const identity = text('div', '', 'flex-grow-1');
      identity.append(text('strong', row.title), text('div', [row.purpose, row.session, row.reference].filter(Boolean).join(' · '), 'small text-muted'));
      const badge = text('span', stateText[row.state] || row.state, 'badge text-bg-' + (stateColor[row.state] || 'secondary'));
      heading.append(identity, badge);
      card.append(heading);
      const figures = text('div', '', 'row g-2 mt-1 small');
      for (const [label, value] of [
        [row.estimated ? 'Est. due' : 'Due', dateLabel(row.due_date)], ['Amount', money(row.amount)],
        ['Paid', money(row.paid)], ['Balance', money(row.balance)]
      ]) {
        const cell = text('div', '', 'col-6 col-md-3');
        cell.append(text('span', label + ': ', 'text-muted'), text('strong', value));
        figures.append(cell);
      }
      card.append(figures);
      if (row.payments && row.payments.length) {
        card.append(text('div', 'Received: ' + row.payments.map(payment => dateLabel(payment.date) + ' (' + money(payment.amount) + ')').join(' · '), 'small text-success mt-2'));
      } else if (row.kind === 'planned') {
        card.append(text('div', row.state === 'held'
          ? (row.estimated ? 'Estimated from the admission payment schedule. Actual tuition billing waits for full admission settlement.'
            : 'Billing is on hold until its required conditions are met.')
          : 'Projection only. No challan has been issued for this installment.', 'small text-muted mt-2'));
      }
      timeline.append(card);
    }
  }

  function renderSummary(modal) {
    const summary = modal.querySelector('#studentPaymentLifecycleSummary');
    summary.replaceChildren();
    const issued = rows.filter(row => row.kind !== 'planned' && !['cancelled', 'waived'].includes(row.state));
    const cards = [
      ['Issued', issued.reduce((sum, row) => sum + Number(row.amount), 0)],
      ['Received', issued.reduce((sum, row) => sum + Number(row.paid), 0)],
      ['Outstanding', issued.reduce((sum, row) => sum + Number(row.balance), 0)],
      ['Future projected', rows.filter(row => row.kind === 'planned').reduce((sum, row) => sum + Number(row.amount), 0)]
    ];
    for (const [label, amount] of cards) {
      const column = text('div', '', 'col-6 col-lg-3');
      const card = text('div', '', 'border rounded p-3 h-100');
      card.append(text('div', label, 'small text-muted'), text('strong', money(amount), 'fs-5'));
      column.append(card);
      summary.append(column);
    }
  }

  document.addEventListener('click', async event => {
    const filterButton = event.target.closest('[data-lifecycle-filter]');
    if (filterButton) {
      const modal = filterButton.closest('#studentPaymentLifecycleModal');
      if (!modal) return;
      filter = filterButton.dataset.lifecycleFilter || 'all';
      modal.querySelectorAll('[data-lifecycle-filter]').forEach(button => {
        button.classList.toggle('btn-primary', button === filterButton);
        button.classList.toggle('btn-outline-primary', button !== filterButton);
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
      item.classList.toggle('btn-primary', item === allButton);
      item.classList.toggle('btn-outline-primary', item !== allButton);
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
