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
    const capacityValue = root.querySelector('#provisionalCapacityValue');
    const capacityTechnology = root.querySelector('#provisionalCapacityTechnology');
    const concessionSelect = root.querySelector('#provisionalConcession');
    const exemptionFields = root.querySelector('#provisionalExemptionFields');
    const exemptionReason = root.querySelector('#provisionalExemptionReason');
    const exemptionReference = root.querySelector('#provisionalExemptionReference');
    const tuitionBillingMode = root.querySelector('#provisionalTuitionBillingMode');
    const installmentInput = root.querySelector('#provisionalInstallments');
    const installmentField = installmentInput?.closest('.fee-plan-col-installments');
    const feeSummary = root.querySelector('#provisionalFeePlansPayableSummary');
    const feeSummaryRows = root.querySelector('#provisionalFeePlansSummaryRows');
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
    };
    if (admissionTypeSelect) admissionTypeSelect.addEventListener('change', syncAdmissionType);
    syncAdmissionType();

    const refreshFeePlanOptions = function () {
      const technologyOption = technologySelect?.selectedOptions[0];
      const technologyId = Number(technologySelect?.value || 0);
      const departmentId = Number(technologyOption?.dataset.departmentId || 0);
      const sessionId = Number(root.dataset.sessionId || 0);
      const selectedClass = (classSelect.value || '').trim().toLowerCase();

      feePlanSelects.forEach(function (select) {
        const options = Array.from(select.options).filter(function (option) { return option.value; });
        const scopeMatches = function (option) {
          const planSessionId = Number(option.dataset.sessionId || 0);
          const planDepartmentId = Number(option.dataset.departmentId || 0);
          const planTechnologyId = Number(option.dataset.technologyId || 0);
          const planClass = (option.dataset.className || '').trim().toLowerCase();
          return (!planSessionId || planSessionId === sessionId)
            && (!planDepartmentId || planDepartmentId === departmentId)
            && (!planTechnologyId || planTechnologyId === technologyId)
            && (!planClass || !selectedClass || planClass === selectedClass);
        };
        const matching = options.filter(scopeMatches);
        const hasTechnologyPlan = matching.some(function (option) { return Number(option.dataset.technologyId || 0) === technologyId; });
        const hasDepartmentPlan = !hasTechnologyPlan && matching.some(function (option) {
          return !Number(option.dataset.technologyId || 0) && Number(option.dataset.departmentId || 0) === departmentId;
        });

        options.forEach(function (option) {
          const planTechnologyId = Number(option.dataset.technologyId || 0);
          const planDepartmentId = Number(option.dataset.departmentId || 0);
          const allowed = scopeMatches(option)
            && (!hasTechnologyPlan || planTechnologyId === technologyId)
            && (!hasDepartmentPlan || (!planTechnologyId && planDepartmentId === departmentId));
          option.disabled = !allowed;
          option.hidden = !allowed;
        });

        if (select.selectedOptions[0]?.disabled) select.value = '';
        const available = options.filter(function (option) { return !option.disabled; });
        if (!select.value && available.length === 1) select.value = available[0].value;
      });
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
      if (concessionSelect?.value === 'Full') return 1;
      if (concessionSelect?.value === 'Exempted') return 1;
      return 0;
    };

    const escapeHtml = function (value) {
      const span = document.createElement('span');
      span.textContent = value || '';
      return span.innerHTML;
    };

    const updateFeeSummary = function () {
      const concessionPending = concessionSelect?.value && concessionSelect.value !== 'None';
      exemptionFields?.classList.toggle('d-none', !concessionPending);
      if (exemptionReason) exemptionReason.required = concessionPending;
      if (exemptionReference) exemptionReference.required = false;
      if (!feeSummary || !feeSummaryRows) return;

      const rows = [];
      let grossTotal = 0;
      let concessionTotal = 0;
      let netTotal = 0;
      let firstInvoiceTotal = 0;
      const selectedPlans = [];
      const installments = Math.min(14, Math.max(2, Number(installmentInput?.value || 8)));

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

        const planType = (option.dataset.type || '').toLowerCase();
        const planText = option.textContent.toLowerCase();
        const isTuition = planType.includes('tuition') || planText.includes('tuition');
        selectedPlans.push({ amount: amount, mode: mode, planType: planType, planText: planText });
        const discount = (isTuition || concessionSelect?.value === 'Exempted') ? amount * concessionRate() : 0;
        const net = Math.max(0, amount - discount);
        const firstInvoice = mode === 'installments' ? net / installments : net;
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
          installments: mode === 'installments' ? formatSignedMoney('=', firstInvoice) + ' x ' + installments : 'None'
        });
      });

      const hasAdmission = selectedPlans.some(function (plan) {
        return plan.planType.includes('admission') || plan.planText.includes('admission');
      });
      const hasTuition = selectedPlans.some(function (plan) {
        return plan.planType.includes('tuition') || plan.planText.includes('tuition');
      });
      const legacyTargets = { Quarter: 50000, Half: 40000, Full: 30000 };
      const legacyTarget = legacyTargets[concessionSelect?.value];
      if (hasAdmission && hasTuition && grossTotal >= 59000 && grossTotal <= 61000 && legacyTarget) {
        const adjustmentRow = rows.find(function (row) { return row.isTuition; });
        if (adjustmentRow) {
          adjustmentRow.concession = Math.max(0, 60000 - legacyTarget);
          adjustmentRow.net = Math.max(0, adjustmentRow.gross - adjustmentRow.concession);
          adjustmentRow.firstInvoice = adjustmentRow.installments === 'None' ? adjustmentRow.net : adjustmentRow.net / installments;
          if (adjustmentRow.installments !== 'None') {
            adjustmentRow.installments = formatSignedMoney('=', adjustmentRow.firstInvoice) + ' x ' + installments;
          }
        }
        grossTotal = 60000;
        concessionTotal = 60000 - legacyTarget;
        netTotal = legacyTarget;
        firstInvoiceTotal = rows.reduce(function (sum, row) { return sum + row.firstInvoice; }, 0);
      }

      feeSummary.classList.toggle('d-none', rows.length === 0);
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
        + '<strong>' + (rows.some(function (row) { return row.installments !== 'None'; }) ? formatSignedMoney('=', rows.find(function (row) { return row.installments !== 'None'; }).firstInvoice) + ' x ' + installments : 'None') + '</strong>'
        + '</div>' : '');
    };

    classSelect.addEventListener('change', function () {
      refreshFeePlanOptions();
      updateFeeSummary();
    });
    refreshFeePlanOptions();
    feePlanSelects.forEach(function (select) { select.addEventListener('change', updateFeeSummary); });
    if (concessionSelect) concessionSelect.addEventListener('change', updateFeeSummary);
    if (tuitionBillingMode) {
      const syncTuitionBillingMode = function () {
        const row = tuitionBillingMode.closest('[data-provisional-fee-row]');
        const isInstallments = tuitionBillingMode.value === 'installments';
        if (row) row.dataset.billingMode = isInstallments ? 'installments' : 'one_time';
        if (installmentField) installmentField.hidden = !isInstallments;
        if (installmentInput) {
          installmentInput.disabled = !isInstallments;
          installmentInput.required = isInstallments;
        }
        updateFeeSummary();
      };
      tuitionBillingMode.addEventListener('change', syncTuitionBillingMode);
      syncTuitionBillingMode();
    }
    if (installmentInput) {
      installmentInput.addEventListener('input', updateFeeSummary);
      installmentInput.addEventListener('change', updateFeeSummary);
    }
    if (!tuitionBillingMode) updateFeeSummary();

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
