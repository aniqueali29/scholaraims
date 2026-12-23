(function () {
  'use strict';

  function initProvisionalAdmission(container) {
    const scope = container || document;
    const root = scope.matches && scope.matches('[data-provisional-admission]')
      ? scope
      : scope.querySelector('[data-provisional-admission]');
    if (!root || root.dataset.initialized === '1') return;
    root.dataset.initialized = '1';

    const classSelect = root.querySelector('#provisionalClass');
    const sectionSelect = root.querySelector('#provisionalSection');
    const admissionTypeSelect = root.querySelector('#provisionalAdmissionType');
    const admissionTypeHelp = root.querySelector('#provisionalAdmissionTypeHelp');
    const technologySelect = root.querySelector('#provisionalTechnology');
    const shiftSelect = root.querySelector('#provisionalShift');
    const rollPreview = root.querySelector('#provisionalRollPreview');
    const capacityValue = root.querySelector('#provisionalCapacityValue');
    const capacityTechnology = root.querySelector('#provisionalCapacityTechnology');
    const concessionSelect = root.querySelector('#provisionalConcession');
    const exemptionFields = root.querySelector('#provisionalExemptionFields');
    const exemptionReason = root.querySelector('#provisionalExemptionReason');
    const exemptionReference = root.querySelector('#provisionalExemptionReference');
    const exemptionScopeFields = root.querySelector('#provisionalExemptionScopeFields');
    const exemptionScope = root.querySelector('#provisionalExemptionScope');
    const tuitionBillingMode = root.querySelector('#provisionalTuitionBillingMode');
    const admissionBillingMode = root.querySelector('#provisionalAdmissionBillingMode');
    const admissionPlanSelect = root.querySelector('#provisionalAdmissionPlan');
    const admissionInstallmentFields = root.querySelector('#provisionalAdmissionInstallmentFields');
    const admissionInstallments = root.querySelector('#provisionalAdmissionInstallments');
    const admissionInitialInstallments = root.querySelector('#provisionalAdmissionInitialInstallments');
    const admissionFirstAmount = root.querySelector('#provisionalAdmissionFirstAmount');
    const admissionLaterAmount = root.querySelector('#provisionalAdmissionLaterAmount');
    const admissionIntervalMonths = root.querySelector('#provisionalAdmissionIntervalMonths');
    const admissionArrangementNotes = root.querySelector('#provisionalAdmissionArrangementNotes');
    const tuitionPlanSelect = root.querySelector('#provisionalTuitionPlan');
    const tuitionDiscountPolicy = root.querySelector('#provisionalTuitionDiscountPolicy');
    const installmentInput = root.querySelector('#provisionalInstallments');
    const initialInstallmentInput = root.querySelector('#provisionalInitialInstallments');
    const installmentField = installmentInput?.closest('.fee-plan-col-installments');
    const firstAmountInput = root.querySelector('#provisionalFirstAmount');
    const recurringAmountInput = root.querySelector('#provisionalRecurringAmount');
    const secondAmountInput = root.querySelector('#provisionalSecondAmount');
    const intervalMonthsInput = root.querySelector('#provisionalIntervalMonths');
    const installmentFields = root.querySelectorAll('[data-installment-field]');
    const monthlyFields = root.querySelectorAll('[data-monthly-field]');
    const promiseFields = root.querySelectorAll('[data-promise-field]');
    const arrangementNotes = root.querySelector('[data-arrangement-notes]');
    const promiseDueDate = root.querySelector('#provisionalPromiseDueDate');
    const feeSummary = root.querySelector('#provisionalFeePlansPayableSummary');
    const feeSummaryRows = root.querySelector('#provisionalFeePlansSummaryRows');
    const admissionDepositNote = root.querySelector('#provisionalAdmissionDepositNote');
    const feePlanSelects = root.querySelectorAll('.provisional-fee-plan-select');
    if (!classSelect || !sectionSelect) return;

    let sections = {};
    try {
        sections = JSON.parse(root.dataset.classSections || '{}');
    } catch (_) {
        sections = {};
    }

    const renderSections = function () {
      const values = Array.isArray(sections[classSelect.value]) ? sections[classSelect.value] : [];
      sectionSelect.replaceChildren(new Option(values.length ? 'Select section' : 'No sections configured', ''));
      values.forEach(function (section) { sectionSelect.add(new Option(section, section)); });
      sectionSelect.disabled = values.length === 0;
    };

    classSelect.addEventListener('change', renderSections);
    renderSections();

    let rollPreviewRequestSequence = 0;
    const refreshRollPreview = function () {
      if (!rollPreview || !root.dataset.rollPreviewUrl) return;
      const technologyId = Number(technologySelect?.value || 0);
      const className = (classSelect.value || '').trim();
      const section = (sectionSelect.value || '').trim();
      if (!technologyId || !className || !section) {
        rollPreview.textContent = 'Select class and section';
        rollPreview.classList.remove('text-danger');
        rollPreview.classList.add('text-primary');
        return;
      }

      const requestSequence = ++rollPreviewRequestSequence;
      rollPreview.textContent = 'Checking...';
      rollPreview.classList.remove('text-danger');
      rollPreview.classList.add('text-primary');
      const params = new URLSearchParams({
        technology_id: String(technologyId),
        class_name: className,
        section: section,
        shift: shiftSelect?.value || 'Morning',
        admission_type: admissionTypeSelect?.value || 'regular'
      });
      fetch(root.dataset.rollPreviewUrl + '&' + params.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      })
        .then(function (response) { return response.json(); })
        .then(function (payload) {
          if (requestSequence !== rollPreviewRequestSequence) return;
          if (payload.status !== 'success' || !payload.roll_no) throw new Error(payload.message || 'Unable to preview roll number.');
          rollPreview.textContent = payload.roll_no;
        })
        .catch(function () {
          if (requestSequence !== rollPreviewRequestSequence) return;
          rollPreview.textContent = 'Preview unavailable';
          rollPreview.classList.remove('text-primary');
          rollPreview.classList.add('text-danger');
        });
    };

    sectionSelect.addEventListener('change', refreshRollPreview);
    if (shiftSelect) shiftSelect.addEventListener('change', refreshRollPreview);

    const syncAdmissionType = function () {
      if (!admissionTypeSelect) return;
      const directEntry = admissionTypeSelect.value === 'direct_2nd_year';
      let firstYearTwoOption = null;
      Array.from(classSelect.options).forEach(function (option) {
        if (!option.value) return;
        const isYearTwo = Number(option.dataset.academicYear || 0) === 2;
        option.hidden = directEntry && !isYearTwo;
        option.disabled = directEntry && !isYearTwo;
        if (isYearTwo && !firstYearTwoOption) firstYearTwoOption = option;
      });
      if (directEntry && Number(classSelect.selectedOptions[0]?.dataset.academicYear || 0) !== 2) {
        classSelect.value = firstYearTwoOption?.value || '';
        classSelect.dispatchEvent(new Event('change'));
      }
      if (admissionTypeHelp) {
        admissionTypeHelp.textContent = directEntry
          ? 'Direct entry starts in academic Year 2 and follows the normal progression afterward.'
          : 'Regular admission starts in the selected class and follows the normal progression.';
      }
      refreshRollPreview();
    };
    if (admissionTypeSelect) admissionTypeSelect.addEventListener('change', syncAdmissionType);
    syncAdmissionType();

    let packageRequestSequence = 0;
    const prefillInstallmentTerms = function () {
      if (!installmentInput || !firstAmountInput || !recurringAmountInput) return;
      if (tuitionBillingMode?.value !== 'installments') {
        firstAmountInput.setCustomValidity('');
        recurringAmountInput.setCustomValidity('');
        if (secondAmountInput) secondAmountInput.value = '';
        return;
      }
      const amount = Number(tuitionPlanSelect?.selectedOptions[0]?.dataset.amount || 0);
      const installments = Math.min(14, Math.max(2, Number(installmentInput.value || 8)));
      const dueNow = Math.min(installments - 1, Math.max(0, Number(initialInstallmentInput?.value ?? 1)));
      if (amount <= 0) {
        const help = root.querySelector('#provisionalTuitionScheduleHelp');
        if (help) help.textContent = '';
        firstAmountInput.setCustomValidity('');
        recurringAmountInput.setCustomValidity('');
        if (secondAmountInput) secondAmountInput.value = '';
        return;
      }
      if (!installmentInput.value) installmentInput.value = String(installments);
      if (initialInstallmentInput) {
        initialInstallmentInput.max = String(installments - 1);
        initialInstallmentInput.value = String(dueNow);
      }
      const splitAmount = (Math.round((amount / installments) * 100) / 100).toFixed(2);
      if (firstAmountInput.value === '' || firstAmountInput.dataset.autoSplit === '1') {
        firstAmountInput.value = (Math.round((Number(splitAmount) * Math.max(1, dueNow)) * 100) / 100).toFixed(2);
        firstAmountInput.dataset.autoSplit = '1';
      }
      if (recurringAmountInput.value === '' || recurringAmountInput.dataset.autoSplit === '1') {
        recurringAmountInput.value = splitAmount;
        recurringAmountInput.dataset.autoSplit = '1';
      }
      const first = Number(firstAmountInput.value || 0);
      const recurring = Number(recurringAmountInput.value || 0);
      const gap = Math.round((amount - first - recurring * (installments - Math.max(1, dueNow))) * 100) / 100;
      const catchUp = dueNow === 1 && installments - dueNow > 1
        && Math.abs(recurring - Number(splitAmount)) < 0.01 && gap > 0
        ? Math.round((recurring + gap) * 100) / 100 : 0;
      if (secondAmountInput) secondAmountInput.value = catchUp > 0 ? catchUp.toFixed(2) : '';
      const priorLaterCount = Math.max(0, installments - Math.max(1, dueNow) - 1);
      const remainingLast = Math.round((amount - first
        - (priorLaterCount > 0 ? (catchUp || recurring) : 0)
        - recurring * Math.max(0, priorLaterCount - 1)) * 100) / 100;
      const valid = first > 0 && first < amount && recurring > 0 && catchUp < amount - first && remainingLast > 0;
      const suggestedCount = recurring > 0 && first > 0 && first < amount
        ? Math.ceil((amount - first) / recurring) + Math.max(1, dueNow) : 0;
      const message = valid ? '' : 'These installments exceed the tuition package. Try ' + suggestedCount + ' installments or reduce the later amount.';
      firstAmountInput.setCustomValidity(message);
      recurringAmountInput.setCustomValidity(message);
      const help = root.querySelector('#provisionalTuitionScheduleHelp');
      if (help) help.textContent = valid
        ? (dueNow === 0 ? 'Month 1 next month: ' + formatMoney(first) + '. Month 2 onward: ' : 'Month 2: ')
          + formatMoney(dueNow === 0 ? recurring : catchUp || recurring) + (dueNow === 0 ? '' : '. Month 3 onward: ' + formatMoney(recurring))
          + '. Final payment: ' + formatMoney(remainingLast) + '. Package total: ' + formatMoney(amount) + '.'
        : message;
    };

    const refreshFeePlanOptions = function () {
      const technologyId = Number(technologySelect?.value || 0);
      const selectedClass = (classSelect.value || '').trim();
      if (!root.dataset.plansUrl || !technologyId || !selectedClass) return Promise.resolve();

      const requestSequence = ++packageRequestSequence;
      const separator = root.dataset.plansUrl.indexOf('?') === -1 ? '?' : '&';
      const url = root.dataset.plansUrl + separator
        + 'technology_id=' + encodeURIComponent(technologyId)
        + '&class_name=' + encodeURIComponent(selectedClass);
      feePlanSelects.forEach(function (select) { select.disabled = true; });

      return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (response) {
          if (!response.ok) throw new Error('Unable to load eligible fee packages.');
          return response.json();
        })
        .then(function (payload) {
          if (requestSequence !== packageRequestSequence) return;
          if (payload.status !== 'success' || !Array.isArray(payload.plans)) {
            throw new Error(payload.message || 'Unable to load eligible fee packages.');
          }
          const admissionPlans = payload.plans.filter(function (plan) {
            return String(plan.plan_type || '').toLowerCase() === 'admission';
          });
          const tuitionPlans = payload.plans.filter(function (plan) {
            return ['tuition', 'monthly', 'regular'].includes(String(plan.plan_type || '').toLowerCase());
          });
          [[root.querySelector('#provisionalAdmissionPlan'), admissionPlans, 'Select admission package'],
           [tuitionPlanSelect, tuitionPlans, 'Select tuition package']].forEach(function (entry) {
            const select = entry[0];
            if (!select) return;
            const previous = select.value;
            select.replaceChildren(new Option(entry[2], ''));
            entry[1].forEach(function (plan) {
              const option = new Option(String(plan.formatted_label || plan.name || ''), String(plan.id));
              option.dataset.type = String(plan.plan_type || '');
              option.dataset.amount = String(plan.total_amount || 0);
              option.dataset.tuitionAmount = String(plan.tuition_amount || 0);
              option.dataset.discountPolicies = JSON.stringify(plan.discount_policies || []);
              option.dataset.sessionId = String(plan.session_id || 0);
              option.dataset.departmentId = String(plan.department_id || 0);
              option.dataset.technologyId = String(plan.technology_id || 0);
              option.dataset.className = String(plan.applies_to_class || '');
              select.add(option);
            });
            if (Array.from(select.options).some(function (option) { return option.value === previous; })) {
              select.value = previous;
            } else if (entry[1].length === 1) {
              select.value = String(entry[1][0].id);
            }
            select.disabled = false;
          });
          refreshDiscountPolicies();
          prefillAdmissionTerms();
          prefillInstallmentTerms(true);
          updateFeeSummary();
        })
        .catch(function (error) {
          if (requestSequence !== packageRequestSequence) return;
          feePlanSelects.forEach(function (select) { select.disabled = false; });
          if (typeof window.showToast === 'function') window.showToast(error.message, 'error');
        });
    };

    const refreshDiscountPolicies = function () {
      if (!tuitionDiscountPolicy || !tuitionPlanSelect) return;
      const currentId = tuitionDiscountPolicy.value;
      let policies = [];
      try {
        policies = JSON.parse(tuitionPlanSelect.selectedOptions[0]?.dataset.discountPolicies || '[]');
      } catch (_) {
        policies = [];
      }
      const sessionId = Number(root.dataset.sessionId || 0);
      const billingMode = tuitionBillingMode?.value || 'installments';
      tuitionDiscountPolicy.replaceChildren(new Option('No payment discount', ''));
      if (billingMode === 'installments' && Number(tuitionPlanSelect.selectedOptions[0]?.dataset.tuitionAmount) > 0) {
        JSON.parse(tuitionDiscountPolicy.dataset.rates || '[]').forEach(function (rate) {
          const choice = new Option(rate + '% off tuition', 'installment:' + rate);
          Object.assign(choice.dataset, {type: 'percent', value: String(rate), scope: 'tuition'});
          tuitionDiscountPolicy.add(choice);
        });
      }
      policies.forEach(function (policy) {
        if (Number(policy.session_id || 0) > 0 && Number(policy.session_id) !== sessionId) return;
        const valueLabel = policy.discount_type === 'percent'
          ? Number(policy.discount_value || 0) + '%'
          : formatMoney(policy.discount_value || 0);
        const scope = policy.discount_scope === 'tuition' ? 'tuition only' : 'whole package';
        const lumpSumOnly = policy.payment_condition === 'lump_sum';
        const option = new Option(String(policy.name || 'Discount') + ' — ' + valueLabel + ' (' + scope + (lumpSumOnly ? ', lump-sum only' : '') + ')', String(policy.id));
        option.dataset.type = String(policy.discount_type || '');
        option.dataset.value = String(policy.discount_value || 0);
        option.dataset.scope = String(policy.discount_scope || 'package');
        option.dataset.condition = String(policy.payment_condition || 'none');
        option.disabled = lumpSumOnly && !['one_time', 'annual'].includes(billingMode);
        tuitionDiscountPolicy.add(option);
      });
      if (Array.from(tuitionDiscountPolicy.options).some(function (option) { return option.value === currentId && !option.disabled; })) {
        tuitionDiscountPolicy.value = currentId;
      }
      const concessionPending = Boolean(concessionSelect?.value && concessionSelect.value !== 'None');
      if (concessionPending) tuitionDiscountPolicy.value = '';
      tuitionDiscountPolicy.disabled = concessionPending;
    };

    const syncExclusiveDiscounts = function (source) {
      if (!concessionSelect || !tuitionDiscountPolicy) return;
      if (source === tuitionDiscountPolicy && tuitionDiscountPolicy.value) {
        concessionSelect.value = 'None';
      } else if (concessionSelect.value !== 'None') {
        tuitionDiscountPolicy.value = '';
      }
      refreshDiscountPolicies();
      prefillInstallmentTerms();
      updateFeeSummary();
    };

    const refreshCapacity = function () {
      if (!technologySelect || !capacityValue || !root.dataset.capacityUrl) return;
      capacityValue.textContent = 'Checking availability...';
      capacityValue.classList.remove('text-success', 'text-danger');
      capacityValue.classList.add('text-muted');

      const separator = root.dataset.capacityUrl.indexOf('?') === -1 ? '?' : '&';
      fetch(root.dataset.capacityUrl + separator + 'technology_id=' + encodeURIComponent(technologySelect.value), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(function (response) {
          if (!response.ok) throw new Error('Unable to load seat availability.');
          return response.json();
        })
        .then(function (payload) {
          if (payload.status !== 'success' || !payload.capacity) throw new Error(payload.message || 'Unable to load seat availability.');
          const info = payload.capacity;
          if (capacityTechnology) capacityTechnology.textContent = info.technology_name || technologySelect.options[technologySelect.selectedIndex].text;
          capacityValue.textContent = info.is_unlimited
            ? 'Available'
            : String(info.available_seats || 0) + ' of ' + String(info.seat_capacity || 0) + ' available';
          capacityValue.classList.remove('text-muted', 'text-success', 'text-danger');
          capacityValue.classList.add(info.is_full ? 'text-danger' : 'text-success');
        })
        .catch(function () {
          capacityValue.textContent = 'Availability unavailable';
          capacityValue.classList.remove('text-muted', 'text-success');
          capacityValue.classList.add('text-danger');
        });
    };

    if (technologySelect) technologySelect.addEventListener('change', function () {
      refreshCapacity();
      refreshFeePlanOptions();
      updateFeeSummary();
      refreshRollPreview();
    });

    const formatMoney = function (amount) {
      return (root.dataset.currencySymbol || 'Rs.') + ' ' + Number(amount || 0).toLocaleString(undefined, {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2
      });
    };

    const formatSignedMoney = function (sign, amount) {
      return sign + ' ' + formatMoney(amount);
    };

    const concessionRate = function () {
      if (concessionSelect?.value === 'Half') return 0.5;
      if (concessionSelect?.value === 'Quarter') return 0.25;
      if (concessionSelect?.value === 'Full') return 0.75;
      if (concessionSelect?.value === 'Exempted') return 1;
      return 0;
    };

    const escapeHtml = function (value) {
      const span = document.createElement('span');
      span.textContent = value || '';
      return span.innerHTML;
    };

    const moneyRound = value => Math.round(value * 100 + 1e-7) / 100;
    const updateFeeSummary = function () {
      const concessionPending = concessionSelect?.value && concessionSelect.value !== 'None';
      const needsExemptionScope = concessionSelect?.value === 'Exempted';
      exemptionFields?.classList.toggle('d-none', !concessionPending);
      exemptionScopeFields?.classList.toggle('d-none', !needsExemptionScope);
      if (exemptionReason) exemptionReason.required = concessionPending;
      if (exemptionReference) exemptionReference.required = false;
      if (exemptionScope) {
        exemptionScope.disabled = !needsExemptionScope;
        exemptionScope.required = needsExemptionScope;
        if (!needsExemptionScope) exemptionScope.value = '';
      }
      if (!feeSummary || !feeSummaryRows) return;

      const rows = [];
      let grossTotal = 0;
      let concessionTotal = 0;
      let netTotal = 0;
      let firstInvoiceTotal = 0;
      const installments = Math.min(14, Math.max(2, Number(installmentInput?.value || 8)));
      const dueNow = Math.min(installments - 1, Math.max(0, Number(initialInstallmentInput?.value ?? 1)));

      feePlanSelects.forEach(function (select) {
        const option = select.selectedOptions[0];
        const amount = option?.value ? Number(option.dataset.amount || 0) : 0;
        const row = select.closest('[data-provisional-fee-row]');
        const mode = row?.dataset.billingMode || 'one_time';
        const badge = row?.querySelector('.plan-badge');

        if (badge) {
          badge.textContent = amount > 0 ? formatMoney(amount) : '';
          badge.classList.toggle('d-none', amount <= 0);
        }
        if (amount <= 0) return;

        const isTuition = select === tuitionPlanSelect;
        const paymentPolicy = isTuition ? tuitionDiscountPolicy?.selectedOptions[0] : null;
        const policyType = (paymentPolicy?.dataset.type || '').toLowerCase();
        const policyValue = Number(paymentPolicy?.dataset.value || 0);
        const policyScope = (paymentPolicy?.dataset.scope || 'package').toLowerCase();
        const tuitionAmount = Number(option.dataset.tuitionAmount || 0);
        const policyBase = policyScope === 'tuition' ? tuitionAmount : amount;
        const exemptionTargeted = concessionSelect?.value === 'Exempted'
          && (exemptionScope?.value === 'both' || (isTuition ? exemptionScope?.value === 'tuition' : exemptionScope?.value === 'admission'));
        const rawDiscount = paymentPolicy?.value
          ? (policyType === 'percent' ? policyBase * Math.min(policyValue, 100) / 100 : Math.min(policyValue, policyBase))
          : ((concessionSelect?.value === 'Exempted' ? exemptionTargeted : isTuition) ? amount * concessionRate() : 0);
        const discount = paymentPolicy?.value
          ? Math.max(0, Math.min(moneyRound(rawDiscount), moneyRound(policyBase - 0.01)))
          : moneyRound(rawDiscount);
        const net = moneyRound(Math.max(0, amount - discount));
        const configuredFirst = Number((isTuition ? firstAmountInput : admissionFirstAmount)?.value || 0);
        const admissionBillingCount = Math.min(Math.max(1, Number(admissionInstallments?.value || 2) - 1), Math.max(1, Number(admissionInitialInstallments?.value || 1)));
        const configuredRecurring = isTuition ? Number(recurringAmountInput?.value || 0) : (mode === 'installments'
          ? Math.max(0, (amount - configuredFirst) / Math.max(1, Number(admissionInstallments?.value || 2) - admissionBillingCount)) : 0);
        const configuredSecond = isTuition ? Number(secondAmountInput?.value || 0) : 0;
        const scheduleFactor = amount > 0 ? net / amount : 1;
        const netFirst = configuredFirst > 0 ? moneyRound(configuredFirst * scheduleFactor) : 0;
        const netRecurring = configuredRecurring > 0 ? moneyRound(configuredRecurring * scheduleFactor) : 0;
        const netSecond = configuredSecond > 0 ? moneyRound(configuredSecond * scheduleFactor) : 0;
        const rowInstallments = isTuition ? installments : Math.min(14, Math.max(2, Number(admissionInstallments?.value || 4)));
        const tuitionHeld = isTuition && (admissionBillingMode?.value === 'installments' || (mode === 'installments' && dueNow === 0));
        const firstInvoice = tuitionHeld ? 0 : mode === 'installments'
          ? Math.min(net, netFirst > 0 ? netFirst : (netRecurring > 0 ? netRecurring : net / rowInstallments))
          : (mode === 'deferred' ? Math.min(net, netFirst) : net);
        if (isTuition && mode === 'installments' && paymentPolicy?.value && netFirst && netRecurring) {
          const later = rowInstallments - Math.max(1, dueNow) - 1;
          const last = moneyRound(net - netFirst - (later ? netSecond || netRecurring : 0)
            - Math.max(0, later - 1) * netRecurring);
          const help = root.querySelector('#provisionalTuitionScheduleHelp');
          if (help && firstAmountInput.validity.valid && recurringAmountInput.validity.valid) {
            help.textContent = 'Enter amounts before discount. Savings ' + formatMoney(discount)
              + ' · Net total ' + formatMoney(net) + ' · First payment ' + formatMoney(netFirst)
              + (later && netSecond ? ' · Second ' + formatMoney(netSecond) : '')
              + (later > (netSecond ? 1 : 0) ? ' · Regular ' + formatMoney(netRecurring) : '')
              + ' · Final ' + formatMoney(last);
          }
        }
        grossTotal += amount;
        concessionTotal += discount;
        netTotal += net;
        firstInvoiceTotal += firstInvoice;
        rows.push({
          label: option.textContent.trim(),
          gross: amount,
          concession: discount,
          net: net,
          firstInvoice: firstInvoice,
          isTuition: isTuition,
          mode: mode,
          configuredFirst: configuredFirst,
          configuredRecurring: configuredRecurring,
          installments: tuitionHeld ? 'Starts next month after admission is paid' : mode === 'installments'
            ? (netRecurring > 0
              ? (netSecond > 0 ? formatSignedMoney('=', netSecond) + ' next; then ' : '')
                + formatSignedMoney('=', netRecurring) + ' monthly; ' + (isTuition ? dueNow : admissionBillingCount) + ' due now; next ' + (isTuition ? dueNow + 1 : admissionBillingCount + 1) + '/' + rowInstallments
              : formatSignedMoney('=', firstInvoice) + ' x ' + rowInstallments)
            : (mode === 'deferred' ? formatSignedMoney('=', Math.max(0, net - firstInvoice)) + ' promised' : 'None')
        });
      });

      feeSummary.classList.toggle('d-none', rows.length === 0);
      if (admissionDepositNote) {
        const depositMode = admissionBillingMode?.value === 'installments' && Number(admissionPlanSelect?.selectedOptions[0]?.dataset.amount || 0) > 0;
        admissionDepositNote.classList.toggle('d-none', !depositMode);
        if (depositMode) admissionDepositNote.textContent = 'Initial challan: ' + formatMoney(rows.find(function (row) { return !row.isTuition; })?.firstInvoice || 0)
          + ' admission only. Tuition challans begin no earlier than the month after the admission balance is fully paid.';
      }
      feeSummaryRows.innerHTML = rows.map(function (row) {
        return '<div class="fee-plan-summary-row">'
          + '<span class="fee-plan-summary-package" title="' + escapeHtml(row.label) + '">' + escapeHtml(row.label) + '</span>'
          + '<strong>' + formatSignedMoney('+', row.gross) + '</strong>'
          + '<strong>' + formatSignedMoney('-', row.concession) + '</strong>'
          + '<strong>' + formatSignedMoney('=', row.net) + '</strong>'
          + '<strong>' + formatSignedMoney('=', row.firstInvoice) + '</strong>'
          + '<strong>' + row.installments + '</strong>'
          + '</div>';
      }).join('') + (rows.length ? '<div class="fee-plan-summary-row fee-plan-summary-total">'
        + '<span>Total</span>'
        + '<strong>' + formatSignedMoney('+', grossTotal) + '</strong>'
        + '<strong>' + formatSignedMoney('-', concessionTotal) + '</strong>'
        + '<strong>' + formatSignedMoney('=', netTotal) + '</strong>'
        + '<strong>' + formatSignedMoney('=', firstInvoiceTotal) + '</strong>'
        + '<strong>' + (rows.filter(function (row) { return row.installments !== 'None'; }).length === 1
          ? rows.find(function (row) { return row.installments !== 'None'; }).installments
          : (rows.some(function (row) { return row.installments !== 'None'; }) ? 'Mixed schedules' : 'None')) + '</strong>'
        + '</div>' : '');
    };

    classSelect.addEventListener('change', function () {
      refreshFeePlanOptions();
      updateFeeSummary();
      refreshRollPreview();
    });
    refreshFeePlanOptions();
    feePlanSelects.forEach(function (select) {
      select.addEventListener('change', function () {
        if (select === tuitionPlanSelect) {
          refreshDiscountPolicies();
          prefillInstallmentTerms(true);
        } else if (select === admissionPlanSelect) {
          prefillAdmissionTerms();
        }
        updateFeeSummary();
      });
    });
    if (tuitionDiscountPolicy) tuitionDiscountPolicy.addEventListener('change', function () { syncExclusiveDiscounts(tuitionDiscountPolicy); });
    if (concessionSelect) concessionSelect.addEventListener('change', function () { syncExclusiveDiscounts(concessionSelect); });
    if (exemptionScope) exemptionScope.addEventListener('change', updateFeeSummary);
    const prefillAdmissionTerms = function () {
      if (!admissionFirstAmount || !admissionInstallments) return;
      if (admissionInitialInstallments) {
        admissionInitialInstallments.max = String(Math.max(1, Number(admissionInstallments.value || 2) - 1));
        if (Number(admissionInitialInstallments.value) > Number(admissionInitialInstallments.max)) admissionInitialInstallments.value = admissionInitialInstallments.max;
      }
      const amount = Number(admissionPlanSelect?.selectedOptions[0]?.dataset.amount || 0);
      const count = Math.max(2, Number(admissionInstallments.value || 4));
      const firstCount = Math.min(count - 1, Math.max(1, Number(admissionInitialInstallments?.value || 1)));
      if (amount > 0 && admissionFirstAmount.dataset.edited !== '1') admissionFirstAmount.value = (Math.round(amount * firstCount / count * 100) / 100).toFixed(2);
      if (admissionLaterAmount) admissionLaterAmount.value = amount > 0 && Number(admissionFirstAmount.value) < amount
        ? ((amount - Number(admissionFirstAmount.value || 0)) / (count - firstCount)).toFixed(2) : '';
    };
    if (admissionBillingMode) {
      admissionBillingMode.addEventListener('change', function () {
        const installmentsMode = admissionBillingMode.value === 'installments';
        admissionBillingMode.closest('[data-provisional-fee-row]').dataset.billingMode = admissionBillingMode.value;
        admissionInstallmentFields?.classList.toggle('d-none', !installmentsMode);
        root.querySelector('#provisionalAdmissionInstallmentHelp')?.classList.toggle('d-none', !installmentsMode);
        [admissionInstallments, admissionInitialInstallments].forEach(function (field) { field?.classList.toggle('d-none', !installmentsMode); });
        root.querySelectorAll('[data-admission-one-time-placeholder]').forEach(function (field) { field.classList.toggle('d-none', installmentsMode); });
        [admissionInstallments, admissionInitialInstallments, admissionFirstAmount, admissionIntervalMonths, admissionArrangementNotes].forEach(function (field) {
          if (field) { field.disabled = !installmentsMode; field.required = installmentsMode && field !== admissionArrangementNotes; }
        });
        if (installmentsMode) prefillAdmissionTerms();
        if (tuitionBillingMode) {
          if (installmentsMode && tuitionBillingMode.value !== 'installments') {
            tuitionBillingMode.value = 'installments';
            tuitionBillingMode.closest('[data-provisional-fee-row]').dataset.billingMode = 'installments';
            tuitionBillingMode.dispatchEvent(new Event('change'));
          }
          Array.from(tuitionBillingMode.options).forEach(function (option) {
            option.disabled = installmentsMode && option.value !== 'installments';
          });
        }
        const countLabel = root.querySelector('#provisionalTuitionCountLabel');
        const firstLabel = root.querySelector('#provisionalTuitionFirstLabel');
        const dateLabel = root.querySelector('#provisionalTuitionDateLabel');
        if (countLabel) countLabel.textContent = installmentsMode ? 'First Billing Count' : 'Due Now (0 = next month)';
        if (firstLabel) firstLabel.textContent = 'First amount';
        if (dateLabel) dateLabel.textContent = installmentsMode ? 'Not Before Tuition Date' : 'First Due Date';
        root.querySelector('#provisionalTuitionDateHelp')?.classList.toggle('d-none', !installmentsMode && Number(initialInstallmentInput?.value ?? 1) !== 0);
        updateFeeSummary();
      });
      admissionBillingMode.dispatchEvent(new Event('change'));
    }
    admissionInstallments?.addEventListener('input', function () { prefillAdmissionTerms(); updateFeeSummary(); });
    admissionInitialInstallments?.addEventListener('input', function () { prefillAdmissionTerms(); updateFeeSummary(); });
    admissionFirstAmount?.addEventListener('input', function () { admissionFirstAmount.dataset.edited = '1'; prefillAdmissionTerms(); updateFeeSummary(); });
    [admissionIntervalMonths, admissionArrangementNotes].forEach(function (field) { field?.addEventListener('change', updateFeeSummary); });
    if (tuitionBillingMode) {
      const syncTuitionBillingMode = function () {
        const row = tuitionBillingMode.closest('[data-provisional-fee-row]');
        const mode = tuitionBillingMode.value;
        const isInstallments = mode === 'installments';
        const isDeferred = mode === 'deferred';
        if (row) row.dataset.billingMode = mode;
        if (installmentField) installmentField.hidden = !isInstallments;
        installmentFields.forEach(function (field) { field.classList.toggle('d-none', !(isInstallments || isDeferred)); });
        monthlyFields.forEach(function (field) { field.classList.toggle('d-none', !isInstallments); });
        promiseFields.forEach(function (field) { field.classList.toggle('d-none', !isDeferred); });
        arrangementNotes?.classList.toggle('d-none', !(isInstallments || isDeferred));
        if (installmentInput) {
          installmentInput.disabled = !isInstallments;
          installmentInput.required = isInstallments;
        }
        if (initialInstallmentInput) {
          initialInstallmentInput.disabled = !isInstallments;
          initialInstallmentInput.required = isInstallments;
        }
        if (firstAmountInput) {
          firstAmountInput.required = isInstallments || isDeferred;
          firstAmountInput.readOnly = false;
        }
        if (recurringAmountInput) {
          recurringAmountInput.required = isInstallments;
          recurringAmountInput.readOnly = false;
        }
        if (promiseDueDate) promiseDueDate.required = isDeferred;
        if (!isInstallments) {
          firstAmountInput?.setCustomValidity('');
          recurringAmountInput?.setCustomValidity('');
          const scheduleHelp = root.querySelector('#provisionalTuitionScheduleHelp');
          if (scheduleHelp) scheduleHelp.textContent = '';
        }
        if (isInstallments) prefillInstallmentTerms(true);
        refreshDiscountPolicies();
        updateFeeSummary();
      };
      tuitionBillingMode.addEventListener('change', syncTuitionBillingMode);
      syncTuitionBillingMode();
    }
    if (installmentInput) {
      installmentInput.addEventListener('input', function () {
        prefillInstallmentTerms(false);
        updateFeeSummary();
      });
      installmentInput.addEventListener('change', function () {
        prefillInstallmentTerms(false);
        updateFeeSummary();
      });
    }
    if (initialInstallmentInput) {
      initialInstallmentInput.addEventListener('input', function () {
        prefillInstallmentTerms(false);
        updateFeeSummary();
        root.querySelector('#provisionalTuitionDateHelp')?.classList.toggle('d-none', admissionBillingMode?.value !== 'installments' && Number(initialInstallmentInput.value) !== 0);
      });
      initialInstallmentInput.addEventListener('change', function () {
        prefillInstallmentTerms(false);
        updateFeeSummary();
      });
    }
    if (firstAmountInput) {
      firstAmountInput.addEventListener('input', function () {
        delete firstAmountInput.dataset.autoSplit;
        prefillInstallmentTerms(false);
      });
    }
    if (recurringAmountInput) {
      recurringAmountInput.addEventListener('input', function () { delete recurringAmountInput.dataset.autoSplit; prefillInstallmentTerms(false); });
    }
    [firstAmountInput, recurringAmountInput, intervalMonthsInput, promiseDueDate].forEach(function (input) {
      if (!input) return;
      input.addEventListener('input', updateFeeSummary);
      input.addEventListener('change', updateFeeSummary);
    });
    prefillInstallmentTerms(true);
    updateFeeSummary();

    const approverSearch = root.querySelector('#provisionalApproverSearch');
    const approverItems = root.querySelectorAll('.approver-item');
    const approverCheckboxes = root.querySelectorAll('.js-approver-checkbox');
    const approverCountLabel = root.querySelector('#provisionalApproverSelectedCount');

    if (approverSearch) {
      approverSearch.addEventListener('input', function () {
        const term = (approverSearch.value || '').trim().toLowerCase();
        approverItems.forEach(function (item) {
          const name = (item.dataset.approverName || '').toLowerCase();
          item.classList.toggle('d-none', term !== '' && name.indexOf(term) === -1);
        });
      });
    }

    const updateApproverSelection = function () {
      const selected = Array.from(approverCheckboxes).filter(function (cb) { return cb.checked; });
      if (approverCountLabel) {
        approverCountLabel.textContent = selected.length + (selected.length === 1 ? ' approver selected' : ' approvers selected');
      }
    };
    approverCheckboxes.forEach(function (cb) {
      cb.addEventListener('change', updateApproverSelection);
    });
    updateApproverSelection();

    const form = root.querySelector('.js-provisional-admission-form');
    if (form) {
      form.addEventListener('submit', function (e) {
        const concessionPending = concessionSelect && concessionSelect.value && concessionSelect.value !== 'None';
        if (concessionPending) {
          const selected = Array.from(approverCheckboxes).filter(function (cb) { return cb.checked; });
          if (selected.length === 0) {
            e.preventDefault();
            e.stopPropagation();
            if (typeof window.showToast === 'function') {
              window.showToast('Please select at least one eligible staff approver for this concession request.', 'warning');
            }
            if (approverSearch) approverSearch.focus();
            return false;
          }
        }
      }, true);
    }
  }

  window.initProvisionalAdmission = initProvisionalAdmission;
  initProvisionalAdmission(document);
})();
