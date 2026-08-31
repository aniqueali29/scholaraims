/**
 * ScholarAIMS - Fees & Finance Management Client JavaScript
 * Comprehensive Controller for Modals, Expenses, Payroll, Fee Plans, POS, and Ledgers.
 */

(function() {
    'use strict';

    window.FinanceModule = window.FinanceModule || {};
    window.currentCsrfToken = window.currentCsrfToken || '';

    // --- CSRF SYNC LOGIC ---
    window.updateCsrfState = function(token) {
        if (!token) return;
        if (window.currentCsrfToken === token) return;
        window.currentCsrfToken = token;
        document.querySelectorAll('input[name="csrf_token"]').forEach(el => el.value = token);
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getModal(id) {
        const el = document.getElementById(id);
        if (!el) return null;
        if (typeof bootstrap === 'undefined') {
            console.error('Bootstrap JS not loaded');
            return null;
        }
        return bootstrap.Modal.getOrCreateInstance(el);
    }

    const fm = window.FinanceModule;
    fm.expModal = null;
    fm.bulkModal = null;
    fm.payModal = null;
    fm.createInvModal = null;
    fm.structModal = null;
    fm.vRefModal = null;
    fm.editStructModal = null;
    fm.planModal = null;
    fm.cloneModal = null;

    // --- EXPENSES MANAGEMENT ---
    window.openExpenseModal = function() {
        const modal = getModal('expenseModal');
        if (modal) {
            fm.expModal = modal;
            modal.show();
        }
    };

    window.recordExpense = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast(d.message, 'success');
                const modal = bootstrap.Modal.getInstance(document.getElementById('expenseModal'));
                if (modal) modal.hide();
                setTimeout(() => {
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=expenses');
                    else window.location.href = 'fees.php?tab=expenses';
                }, 300);
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error recording expense', 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        });
    };

    window.deleteExpense = function(id) {
        window.smartConfirm('Delete Expense', 'Are you sure you want to delete this expense record?', function() {
            const fd = new FormData();
            fd.append('action', 'delete_expense');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=expenses');
                    else window.location.href = 'fees.php?tab=expenses';
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error deleting expense', 'danger');
                }
            });
        });
    };

    // --- STAFF PAYROLL MANAGEMENT ---
    window.recordSalary = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast(d.message, 'success');
                setTimeout(() => {
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=salary');
                    else window.location.href = 'fees.php?tab=salary';
                }, 300);
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error recording salary', 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        });
    };

    window.fetchStaffBaseSalary = function(select) {
        const userId = select.value;
        const amountInput = document.getElementById('salaryAmountInput');
        if (!userId || !amountInput) {
            if (amountInput) amountInput.value = '';
            return;
        }
        const fd = new FormData();
        fd.append('action', 'get_staff_base_salary');
        fd.append('user_id', userId);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.status === 'success') {
                amountInput.value = d.salary;
                amountInput.classList.add('bg-success-subtle');
                setTimeout(() => amountInput.classList.remove('bg-success-subtle'), 1000);
            }
        });
    };

    window.voidSalary = function(id) {
        window.smartConfirm('Void Payroll', 'Are you sure you want to void this payroll record? This action will be logged.', function() {
            const fd = new FormData();
            fd.append('action', 'void_salary');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=salary');
                    else window.location.href = 'fees.php?tab=salary';
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error voiding salary', 'danger');
                }
            });
        });
    };

    window.printSalaryReceipt = function(id) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'print_salary.php';
        form.target = '_blank';

        const fields = { id, csrf_token: window.currentCsrfToken || '' };
        Object.keys(fields).forEach((name) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = fields[name];
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        form.remove();
    };

    window.exportPayroll = function(format) {
        if (format === 'excel') format = 'csv';
        if (typeof showToast === 'function') showToast(`Exporting payroll as ${format.toUpperCase()}...`, 'info');
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_payroll_preview';

        const fields = { 
            source: 'staff_payroll',
            doc_type: format, 
            csrf_token: window.currentCsrfToken || '' 
        };
        Object.keys(fields).forEach((name) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = fields[name];
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        form.remove();
    };

    // --- PAYMENT SETTINGS & CSV IMPORT ---
    window.saveSettings = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (btn) btn.disabled = false;
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast('Settings saved successfully.', 'success');
                setTimeout(() => {
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=settings');
                    else window.location.href = 'fees.php?tab=settings';
                }, 200);
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error saving settings', 'danger');
            }
        })
        .catch(err => {
            if (btn) btn.disabled = false;
            console.error(err);
        });
    };

    window.clearPaymentSettings = function() {
        window.smartConfirm('Remove Integration', 'Are you sure you want to remove payment settings?', function() {
            const pref = document.getElementById('pref_in');
            const key = document.getElementById('key_in');
            if (pref) pref.value = '';
            if (key) key.value = '';

            const form = document.getElementById('settingsForm');
            if (form) {
                const fd = new FormData(form);
                fd.set('csrf_token', window.currentCsrfToken);
                fetch('fees.php?ajax=1', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                    if (typeof showToast === 'function') showToast('Settings cleared.', 'success');
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=settings');
                });
            }
        });
    };

    window.importHistoricalData = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const origBtnHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Importing...';
            btn.disabled = true;
        }

        const formData = new FormData(form);
        formData.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (btn) {
                btn.innerHTML = origBtnHtml;
                btn.disabled = false;
            }
            if (data.new_csrf) window.updateCsrfState(data.new_csrf);
            if (data.status === 'success') {
                if (typeof showToast === 'function') showToast(data.message, 'success', 7000);
                setTimeout(() => {
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=settings');
                    else window.location.reload();
                }, 1500);
            } else if (data.status === 'warning') {
                if (typeof showToast === 'function') showToast(data.message, 'warning', 8000);
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Import failed. Please check your file.', 'danger', 8000);
            }
        })
        .catch(err => {
            if (btn) {
                btn.innerHTML = origBtnHtml;
                btn.disabled = false;
            }
            if (typeof showToast === 'function') showToast('Network error during import. Please try again.', 'danger', 8000);
            console.error('[Import Error]', err);
        });
    };

    window.toggleLateFeeUnit = function() {
        const typeEl = document.getElementById('lateFeeType');
        const unitSpan = document.getElementById('lateFeeUnit');
        if (!typeEl || !unitSpan) return;
        if (typeEl.value === 'percentage') {
            unitSpan.textContent = '%';
        } else {
            unitSpan.textContent = window.INST_CURRENCY_SYMBOL || 'PKR';
        }
    };

    // --- QUICK FEE TYPES & STRUCTURES ---
    window.openStructureModal = function() {
        const modal = getModal('structModal');
        if (modal) {
            fm.structModal = modal;
            modal.show();
        }
    };

    window.submitStructureManual = function() {
        const form = document.getElementById('structForm');
        if (!form) return;

        const title = document.getElementById('structTitle').value.trim();
        const amount = document.getElementById('structAmount').value.trim();

        if (!title || !amount) {
            if (typeof showToast === 'function') showToast('Please fill in both title and amount.', 'warning');
            return;
        }
        const btn = form.querySelector('button[type="button"], button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
            if (d.status === 'success') {
                form.reset();
                if (fm.structModal) fm.structModal.hide();
                if (typeof showToast === 'function') showToast('Fee structure saved successfully.', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error saving structure', 'danger');
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
            console.error(err);
        });
    };

    window.openEditStructureModal = function(st) {
        if (typeof st === 'string') {
            try { st = JSON.parse(st); } catch(e) { return; }
        }

        document.getElementById('editStructId').value       = st.id || '';
        document.getElementById('editStructTitle').value    = st.title || '';
        document.getElementById('editStructAmount').value   = st.amount || '';
        document.getElementById('editStructCategory').value = st.category || 'General';
        document.getElementById('editStructDesc').value     = st.description || '';

        const freqSel = document.getElementById('editStructFreq');
        if (freqSel) freqSel.value = st.frequency || 'monthly';

        const dtSel = document.getElementById('editStructDeptTech');
        if (dtSel) {
            const dtVal = (st.department_id || '') + '_' + (st.technology_id || '');
            let matched = false;
            for (const opt of dtSel.options) {
                if (opt.value === dtVal) { dtSel.value = opt.value; matched = true; break; }
            }
            if (!matched && st.department_id) dtSel.value = st.department_id + '_';
            if (!matched && !st.department_id) dtSel.value = '';
        }

        const modal = getModal('editStructModal');
        if (modal) {
            fm.editStructModal = modal;
            modal.show();
        }
    };

    window.submitEditStructure = function() {
        const form = document.getElementById('editStructForm');
        if (!form) return;

        const title = document.getElementById('editStructTitle').value.trim();
        const amount = document.getElementById('editStructAmount').value.trim();

        if (!title || !amount) {
            if (typeof showToast === 'function') showToast('Please fill in both title and amount.', 'warning');
            return;
        }
        const btn = form.querySelector('button[type="button"], button[type="submit"]');
        const orig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
            if (d.status === 'success') {
                if (fm.editStructModal) fm.editStructModal.hide();
                if (typeof showToast === 'function') showToast('Fee type updated successfully.', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error updating fee type', 'danger');
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
            console.error(err);
        });
    };

    window.deleteStructure = function(id) {
        window.smartConfirm('Delete Fee Type', 'Are you sure you want to delete this fee structure?', function() {
            const fd = new FormData();
            fd.append('action', 'delete_structure');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast('Fee structure deleted.', 'success');
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                    else window.location.reload();
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error deleting structure', 'danger');
                }
            });
        });
    };

    // --- FEE PLAN MANAGEMENT ---
    window.openCloneModal = function(id, name) {
        document.getElementById('cloneSourceId').value = id;
        document.getElementById('cloneSourceName').value = name;
        document.getElementById('cloneNewName').value = name + ' (Clone)';
        const modal = getModal('clonePlanModal');
        if (modal) { fm.cloneModal = modal; modal.show(); }
    };

    window.submitClonePlan = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Cloning...';
        }
        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (fm.cloneModal) fm.cloneModal.hide();
                if (typeof showToast === 'function') showToast(d.message, 'success');
                if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                else window.location.reload();
            } else {
                if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
                if (typeof showToast === 'function') showToast(d.message || 'Error cloning plan', 'danger');
            }
        })
        .catch(err => {
            if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
            console.error(err);
        });
    };

    let _planItemIdx = 0;
    function buildPlanItemRow(label, amount, notes, mandatory) {
        const idx = _planItemIdx++;
        const row = document.createElement('div');
        row.className = 'd-flex align-items-center px-3 py-2 border-top plan-item-row';
        row.innerHTML = `
            <div class="plan-item-label-cell">
                <input type="text" name="item_label[]" class="form-control form-control-sm rounded-3 border-0 bg-light" placeholder="e.g. Admission Fee" value="${(label||'').replace(/"/g,'&quot;')}" required>
            </div>
            <div class="plan-item-amount-cell">
                <input type="number" step="0.01" name="item_amount[]" class="form-control form-control-sm rounded-3 border-0 bg-light plan-item-amt" placeholder="0.00" value="${parseFloat(amount||0).toFixed(2)}">
            </div>
            <div class="plan-item-notes-cell">
                <input type="text" name="item_notes[]" class="form-control form-control-sm rounded-3 border-0 bg-light" placeholder="Optional note" value="${(notes||'').replace(/"/g,'&quot;')}">
            </div>
            <div class="plan-item-required-cell">
                <div class="form-check d-flex justify-content-center mb-0">
                    <input class="form-check-input" type="checkbox" name="item_mandatory[${idx}]" ${mandatory !== false && mandatory != 0 ? 'checked' : ''} value="1">
                </div>
            </div>
            <div class="plan-item-remove-cell">
                <button type="button" class="btn btn-sm btn-light text-danger rounded-circle p-0 d-flex align-items-center justify-content-center plan-item-remove-btn" data-fees-action="remove-plan-item">
                    <i class="fas fa-times plan-item-remove-icon"></i>
                </button>
            </div>`;
        return row;
    }

    window.recalcPlanTotal = function() {
        let total = 0;
        document.querySelectorAll('#planItemsContainer .plan-item-amt').forEach(inp => {
            total += parseFloat(inp.value || 0);
        });
        const el = document.getElementById('planTotal');
        if (el) el.textContent = (window.INST_CURRENCY_SYMBOL || 'PKR') + ' ' + total.toLocaleString('en-PK', {minimumFractionDigits:2, maximumFractionDigits:2});
    };

    window.addPlanItem = function(label, amount, notes, mandatory) {
        const container = document.getElementById('planItemsContainer');
        if (!container) return;
        container.appendChild(buildPlanItemRow(label, amount, notes, mandatory));
        window.recalcPlanTotal();
    };

    window.openPlanModal = function(id) {
        const title = document.getElementById('planModalTitle');
        const form  = document.getElementById('planForm');
        const container = document.getElementById('planItemsContainer');

        if (form) form.reset();
        if (container) container.innerHTML = '';
        document.getElementById('planId').value = 0;
        if (title) title.innerHTML = '<i class="fas fa-layer-group me-2 text-primary"></i>Create Fee Plan';
        _planItemIdx = 0;
        window.recalcPlanTotal();

        const modal = getModal('planModal');
        if (!modal) return;
        fm.planModal = modal;

        if (id) {
            const fd = new FormData();
            fd.append('action', 'get_plan_details');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.status !== 'success') {
                    if (typeof showToast === 'function') showToast(d.message || 'Failed to load plan', 'danger');
                    return;
                }
                const p = d.plan;
                if (title) title.innerHTML = '<i class="fas fa-pen me-2 text-primary"></i>Edit Fee Plan';
                document.getElementById('planId').value    = p.id;
                document.getElementById('planName').value  = p.name || '';
                document.getElementById('planType').value  = p.plan_type || 'custom';
                document.getElementById('planDesc').value  = p.description || '';
                document.getElementById('planClass').value = p.applies_to_class || '';

                const dtSel = document.getElementById('planDeptTech');
                if (dtSel) {
                    const dtVal = (p.department_id || '') + '_' + (p.technology_id || '');
                    let matched = false;
                    for (const opt of dtSel.options) { if (opt.value === dtVal) { dtSel.value = opt.value; matched = true; break; } }
                    if (!matched && p.department_id) dtSel.value = p.department_id + '_';
                    if (!matched && !p.department_id) dtSel.value = '';
                }

                (d.items || []).forEach(item => {
                    window.addPlanItem(item.label, item.amount, item.notes, item.is_mandatory);
                });
                modal.show();
            })
            .catch(() => { if (typeof showToast === 'function') showToast('Network error loading plan.', 'danger'); });
            return;
        }

        window.addPlanItem('', 0, '', true);
        window.addPlanItem('', 0, '', true);
        modal.show();
    };

    window.submitPlanForm = function() {
        const form = document.getElementById('planForm');
        if (!form || !form.checkValidity()) { if (form) form.reportValidity(); return; }

        const items = document.querySelectorAll('#planItemsContainer .plan-item-row');
        if (items.length === 0) {
            if (typeof showToast === 'function') showToast('Please add at least one fee item.', 'warning');
            return;
        }

        const saveBtn = form.parentElement.querySelector('[data-fees-action="submit-plan-form"]');
        const orig = saveBtn ? saveBtn.innerHTML : '';
        if (saveBtn) { saveBtn.disabled = true; saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...'; }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (saveBtn) { saveBtn.disabled = false; saveBtn.innerHTML = orig; }
            if (d.status === 'success') {
                if (fm.planModal) fm.planModal.hide();
                if (typeof showToast === 'function') showToast('Fee plan saved successfully!', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error saving plan', 'danger');
            }
        })
        .catch(() => {
            if (saveBtn) { saveBtn.disabled = false; saveBtn.innerHTML = orig; }
            if (typeof showToast === 'function') showToast('Network error. Please try again.', 'danger');
        });
    };

    window.deletePlan = function(id) {
        window.smartConfirm('Delete Fee Plan', 'This will permanently delete the fee plan and all its line items. Continue?', function() {
            const fd = new FormData();
            fd.append('action', 'delete_plan');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast('Fee plan deleted.', 'success');
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                    else window.location.reload();
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error deleting plan', 'danger');
                }
            });
        });
    };

    // --- BULK INVOICING ---
    window.showBulkModal = function() {
        const modal = getModal('bulkModal');
        if (modal) {
            fm.bulkModal = modal;
            modal.show();
            const form = document.getElementById('bulkForm');
            if (form) form.reset();
            const msg = document.getElementById('bulkMsg');
            if (msg) msg.innerText = '';
        }
    };

    window.submitBulkGen = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerText : '';
        if (btn) {
            btn.disabled = true;
            btn.innerText = 'Processing... (This may take time)';
        }

        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (fm.bulkModal) fm.bulkModal.hide();
                if (typeof showToast === 'function') showToast(d.message, 'success');
                if (typeof loadModule === 'function') loadModule('fees.php');
                else window.location.reload();
            } else {
                if (btn) {
                    btn.disabled = false;
                    btn.innerText = originalText;
                }
                const msg = document.getElementById('bulkMsg');
                if (msg) {
                    msg.innerHTML = '<span class="text-danger"></span>';
                    msg.querySelector('span').textContent = d.message || 'Error generating invoices';
                }
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.innerText = originalText;
            }
            console.error(err);
        });
    };

    // --- CREATE SINGLE INVOICE ---
    let searchTimer = null;
    window.filterStudents = function(input) {
        const q = input.value;
        const list = document.getElementById('stdMatchList');
        const dropdown = document.getElementById('stdDropdown');

        if (searchTimer) clearTimeout(searchTimer);
        if (q.length < 1) {
            if (dropdown) dropdown.classList.add('d-none');
            return;
        }

        searchTimer = setTimeout(() => {
            const fd = new FormData();
            fd.append('action', 'search_students');
            fd.append('q', q);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (!list) return;
                list.innerHTML = '';
                if (data.length > 0) {
                    data.forEach(s => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action cursor-pointer';
                        li.onclick = () => window.selectStudent(s.id, s.name, s.class_name, s.roll_number);
                        const safeName = escapeHtml(s.name);
                        const safeClass = escapeHtml(s.class_name);
                        const safeRoll = escapeHtml(s.roll_number);
                        const safeTech = escapeHtml(s.tech_name || '');

                        li.innerHTML = `<div class="fw-bold text-dark">${safeName}</div>
                                        <div class="text-muted small">Roll #: ${safeRoll} \u2022 ${safeClass} Class ${safeTech ? '\u2022 ' + safeTech : ''}</div>`;
                        list.appendChild(li);
                    });
                    dropdown.classList.remove('d-none');
                } else {
                    dropdown.classList.add('d-none');
                }
            });
        }, 300);
    };

    window.selectStudent = function(id, name, cls, roll) {
        const inp = document.getElementById('stdSearchInput');
        if (inp) inp.value = name + ' (Roll: ' + roll + ')';
        const hiddenInp = document.getElementById('hiddenStudentId');
        if (hiddenInp) hiddenInp.value = id;
        const dd = document.getElementById('stdDropdown');
        if (dd) dd.classList.add('d-none');
    };

    window.showCreateInvoiceModal = function() {
        const modal = getModal('createInvoiceModal');
        if (modal) { fm.createInvModal = modal; modal.show(); }
    };

    window.submitCreateInvoice = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        if (!btn) return;
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating...';

        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                 if (fm.createInvModal) fm.createInvModal.hide();
                 if (typeof showToast === 'function') showToast(d.message, 'success');
                 if (typeof loadModule === 'function') loadModule('fees.php');
                 else window.location.reload();
            } else {
                 btn.disabled = false;
                 btn.innerHTML = originalText;
                 if (typeof showToast === 'function') showToast(d.message || 'Error creating invoice', 'danger');
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = originalText;
            console.error(err);
        });
    };

    window.autoFillInvoice = function(select) {
        const opt = select.options[select.selectedIndex];
        const form = select.closest('form');
        if (opt.value) {
            form.querySelector('input[name="title"]').value = opt.getAttribute('data-title');
            form.querySelector('input[name="amount"]').value = opt.getAttribute('data-amount');
        } else {
            form.querySelector('input[name="title"]').value = '';
            form.querySelector('input[name="amount"]').value = '';
        }
    };

    window.resetFeeDropdown = function(input) {
        const form = input.closest('form');
        const select = form.querySelector('select');
        if (select) select.value = "";
    };

    // --- VOUCHER REF LOOKUP & PAYMENT ---
    window.openVoucherRefModal = function() {
        const modal = getModal('voucherRefModal');
        if (modal) {
            fm.vRefModal = modal;
            document.getElementById('voucherRefInput').value = '';
            document.getElementById('voucherLookupMsg').innerText = '';
            modal.show();
        }
    };

    window.findInvoiceByRef = function(e) {
        e.preventDefault();
        const ref = document.getElementById('voucherRefInput').value.trim();
        const btn = document.getElementById('findVoucherBtn');
        const msg = document.getElementById('voucherLookupMsg');

        btn.disabled = true;
        btn.innerText = 'Searching...';
        msg.innerText = '';

        const fd = new FormData();
        fd.append('action', 'find_invoice_by_ref');
        fd.append('ref', ref);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            btn.disabled = false;
            btn.innerText = 'Find & Collect';
            if (d.status === 'success') {
                if (fm.vRefModal) fm.vRefModal.hide();
                setTimeout(() => {
                    window.openPaymentModal(d.invoice);
                }, 350);
            } else {
                msg.className = 'mt-3 text-center small fw-bold text-danger';
                msg.textContent = d.message;
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerText = 'Find & Collect';
            console.error(err);
        });
    };

    window.selectMethod = function(val, el) {
        document.getElementById('selectedMethod').value = val;
        document.querySelectorAll('.method-card').forEach(c => c.classList.remove('active'));
        el.classList.add('active');
    };

    window.openPaymentModal = function(inv) {
        document.getElementById('payInvId').value = inv.id;
        document.getElementById('payStudentName').innerText = inv.student_name;

        const meta = document.getElementById('payStudentMeta');
        if (meta) meta.innerText = (inv.class_name || 'N/A') + ' Class | Roll #' + (inv.roll_no || 'N/A');

        const ref = document.getElementById('payInvRef');
        if (ref) {
            let refText = '#' + inv.id;
            if (inv.consumer_number) refText += ' (' + inv.consumer_number + ')';
            ref.innerText = refText;
        }

        const total = parseFloat(inv.total_amount || 0);
        const paidAm = parseFloat(inv.paid_amount || 0);
        const pending = Math.max(0, total - paidAm);

        const outEl = document.getElementById('payOutstanding');
        if (outEl) outEl.innerText = (window.INST_CURRENCY_SYMBOL || 'PKR') + ' ' + pending.toFixed(2);

        const payInp = document.getElementById('payAmount');
        if (payInp) payInp.value = pending.toFixed(2);

        const paidEl = document.getElementById('payAlreadyPaid');
        if (paidEl) paidEl.innerText = (window.INST_CURRENCY_SYMBOL || 'PKR') + ' ' + paidAm.toFixed(2);

        const modal = getModal('payModal');
        if (modal) {
            fm.payModal = modal;
            modal.show();
        }
    };

    window.submitPayment = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Recording...';
        }
        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (fm.payModal) fm.payModal.hide();
                if (typeof showToast === 'function') showToast(d.message || 'Payment recorded successfully', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php');
                else window.location.reload();
            } else {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
                if (typeof showToast === 'function') showToast(d.message || 'Error recording payment', 'danger');
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
            console.error(err);
        });
    };

    // --- SPLIT INVOICE ---
    let currentSplitTotal = 0;
    let currentInvoiceDueDate = '';

    window.splitInvoice = function(id, total, originalDueDate) {
        window.smartConfirm('Split Invoice', 'Are you sure you want to split this invoice? You will be able to set custom due dates.', function() {
            document.getElementById('splitInvId').value = id;
            currentSplitTotal = total;
            currentInvoiceDueDate = originalDueDate || new Date().toISOString().split('T')[0];

            document.getElementById('splitTotalDisplay').innerText = total.toLocaleString();
            document.getElementById('splitParts').value = 2;
            window.updateSplitPreview();

            const modal = getModal('splitModal');
            if (modal) modal.show();
        });
    };

    window.updateSplitPreview = function() {
        const partsEl = document.getElementById('splitParts');
        if (!partsEl) return;
        const parts = parseInt(partsEl.value);
        const container = document.getElementById('datesContainer');
        if (!container) return;
        container.innerHTML = '';

        const baseAmount = Math.round((currentSplitTotal / parts) * 100) / 100;
        const remainder = Math.round((currentSplitTotal - (baseAmount * parts)) * 100) / 100;
        let baseDateObj = new Date(currentInvoiceDueDate || new Date());

        for (let i = 1; i <= parts; i++) {
            let amount = baseAmount;
            if (i === 1) amount += remainder;

            let rowDate = new Date(baseDateObj);
            if (i > 1) {
                rowDate.setMonth(baseDateObj.getMonth() + (i - 1));
            }
            let dateStr = rowDate.toISOString().split('T')[0];

            const row = document.createElement('div');
            row.className = 'd-flex align-items-center gap-2 mb-2';
            row.innerHTML = `
                <div class="badge bg-white text-secondary border fees-date-number">#${i}</div>
                <div class="flex-grow-1">
                    <input type="date" name="due_dates[]" class="form-control form-control-sm fw-bold text-dark" value="${dateStr}" required>
                </div>
                <div class="fw-bold text-dark small fees-date-amount">
                    ${amount.toLocaleString()}
                </div>
            `;
            container.appendChild(row);
        }
    };

    window.submitSplit = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
        }

        const formData = new FormData(form);
        formData.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.new_csrf) window.updateCsrfState(data.new_csrf);
            if (data.status === 'success') {
                const modal = bootstrap.Modal.getInstance(document.getElementById('splitModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast(data.message, 'success');
                setTimeout(() => {
                    if (typeof loadModule === 'function') loadModule('fees.php');
                    else window.location.reload();
                }, 500);
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Error splitting invoice', 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        });
    };

    // --- DISCOUNT & LATE FEES ---
    window.openDiscountModal = function(id) {
        document.getElementById('discInvId').value = id;
        const modal = getModal('discountModal');
        if (modal) modal.show();
    };

    window.submitDiscount = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                const modal = bootstrap.Modal.getInstance(document.getElementById('discountModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast('Discount applied successfully', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error applying discount', 'danger');
                if (btn) btn.disabled = false;
            }
        });
    };

    window.openScannerModal = function() {
        const modal = getModal('scannerModal');
        if (!modal) return;
        modal.show();

        const scanLoading = document.getElementById('scanLoading');
        const scanResult = document.getElementById('scanResult');
        const scanZero = document.getElementById('scanZero');

        if (scanLoading) scanLoading.classList.remove('d-none');
        if (scanResult) scanResult.classList.add('d-none');
        if (scanZero) scanZero.classList.add('d-none');

        const fd = new FormData();
        fd.append('action', 'scan_late_fees');
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (scanLoading) scanLoading.classList.add('d-none');
            if (d.count > 0) {
                const lateCount = document.getElementById('lateCount');
                const lateVol = document.getElementById('lateVol');
                if (lateCount) lateCount.innerText = d.count;
                if (lateVol) lateVol.innerText = parseFloat(d.pending_vol).toLocaleString();
                if (scanResult) scanResult.classList.remove('d-none');
            } else {
                if (scanZero) scanZero.classList.remove('d-none');
            }
        });
    };

    window.submitLateFee = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerText : '';

        window.smartConfirm('Apply Late Fees', 'Are you sure you want to apply penalties to all overdue invoices?', function() {
            if (btn) {
                btn.disabled = true;
                btn.innerText = 'Applying...';
            }

            const fd = new FormData(e.target);
            fd.set('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('scannerModal'));
                    if (modal) modal.hide();
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    if (typeof loadModule === 'function') loadModule('fees.php');
                    else window.location.reload();
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error applying late fees', 'danger');
                    if (btn) {
                        btn.disabled = false;
                        btn.innerText = originalText;
                    }
                }
            })
            .catch(err => {
                console.error(err);
                if (btn) {
                    btn.disabled = false;
                    btn.innerText = originalText;
                }
            });
        });
    };

    // --- STUDENT LEDGER & PRINTING ---
    window.openLedger = function(studentId) {
        const modal = getModal('ledgerModal');
        if (modal) modal.show();

        const body = document.getElementById('ledgerTableBody');
        if (body) body.innerHTML = '<tr><td colspan="6" class="text-center py-5"><div class="spinner-border spinner-border-sm text-primary"></div><p class="small text-muted mt-2">Generating account statement...</p></td></tr>';

        const fd = new FormData();
        fd.append('action', 'get_student_ledger');
        fd.append('student_id', studentId);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.status === 'success') {
                const nameEl = document.getElementById('ledgerStudentName');
                if (nameEl) nameEl.innerText = d.student.name;
                const metaEl = document.getElementById('ledgerStudentMeta');
                if (metaEl) metaEl.innerText = `${d.student.class_name} Class` + (d.student.section ? ` (${d.student.section})` : '') + ` | Roll No: ${d.student.roll_no}`;

                const cur = window.INST_CURRENCY_CODE || 'PKR';
                const billedEl = document.getElementById('lgTotalBilled');
                if (billedEl) billedEl.innerText = cur + ' ' + parseFloat(d.summary.total_billed).toLocaleString();
                const paidEl = document.getElementById('lgTotalPaid');
                if (paidEl) paidEl.innerText = cur + ' ' + parseFloat(d.summary.total_paid).toLocaleString();
                const balEl = document.getElementById('lgBalance');
                if (balEl) balEl.innerText = cur + ' ' + parseFloat(d.summary.balance).toLocaleString();

                if (body) {
                    body.innerHTML = '';
                    if (!d.history || d.history.length === 0) {
                        body.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted small">No invoice history found.</td></tr>';
                    } else {
                        d.history.forEach(row => {
                            const date = new Date(row.created_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                            const safeTitle = escapeHtml(row.title || '');
                            let statusBadge = `<span class="badge rounded-pill bg-danger bg-opacity-10 text-danger px-3 fees-status-small">Unpaid</span>`;
                            if (row.status === 'paid') statusBadge = `<span class="badge rounded-pill bg-success bg-opacity-10 text-success px-3 fees-status-small">Paid</span>`;
                            if (row.status === 'partial') statusBadge = `<span class="badge rounded-pill bg-warning bg-opacity-10 text-warning px-3 fees-status-small">Partial</span>`;

                            const tr = document.createElement('tr');
                            tr.className = "border-bottom-0";
                            tr.innerHTML = `
                                <td class="small py-3 ps-3 text-muted">${date}</td>
                                <td><div class="fw-bold text-dark small">${safeTitle}</div></td>
                                <td class="small fw-bold text-end text-dark">${cur} ${parseFloat(row.total_amount).toLocaleString()}</td>
                                <td class="small text-muted text-end">${cur} ${parseFloat(row.discount_amount || 0).toLocaleString()}</td>
                                <td class="small text-success fw-bold text-end">${cur} ${parseFloat(row.paid_amount).toLocaleString()}</td>
                                <td class="text-center">${statusBadge}</td>
                            `;
                            body.appendChild(tr);
                        });
                    }
                }
            } else {
                if (typeof showToast === 'function') showToast(d.message, 'danger');
            }
        });
    };

    window.voidPayment = function(payId, amount) {
        window.smartConfirm('Void Payment', `Are you sure you want to void this payment of ${amount}? This will increase the invoice balance and revert its status.`, function() {
            const fd = new FormData();
            fd.append('action', 'void_payment');
            fd.append('payment_id', payId);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    const modalEl = document.getElementById('ledgerModal');
                    if (modalEl) {
                        const modal = bootstrap.Modal.getInstance(modalEl);
                        if (modal) modal.hide();
                    }
                    if (typeof loadModule === 'function') loadModule('fees.php');
                    else window.location.reload();
                } else {
                    if (typeof showToast === 'function') showToast(d.message, 'danger');
                }
            });
        });
    };

    window.printLedger = function() {
        const escapeHtml = (unsafe) => {
            return String(unsafe || '').replace(/[&<"'>]/g, function (m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
            });
        };

        const student = escapeHtml(document.getElementById('ledgerStudentName')?.innerText || 'Student');
        const meta = escapeHtml(document.getElementById('ledgerStudentMeta')?.innerText || 'Student Financial Ledger');
        const totalBilled = escapeHtml(document.getElementById('lgTotalBilled')?.innerText || 'PKR 0');
        const totalPaid = escapeHtml(document.getElementById('lgTotalPaid')?.innerText || 'PKR 0');
        const balance = escapeHtml(document.getElementById('lgBalance')?.innerText || 'PKR 0');

        const win = window.open('', '_blank');
        if (!win) {
            if (typeof showToast === 'function') showToast('Popup blocked! Please allow popups for this site.', 'warning');
            return;
        }

        const invoicesTable = document.getElementById('ledgerTable')?.cloneNode(true);
        const paymentsTable = document.getElementById('ledgerPaymentTable')?.cloneNode(true);

        if (invoicesTable) {
            invoicesTable.querySelectorAll('.no-print, button, .btn-link').forEach(el => el.remove());
        }
        if (paymentsTable) {
            paymentsTable.querySelectorAll('.no-print, button, .btn-link').forEach(el => el.remove());
        }

        const instName = escapeHtml(window.institutionName || 'ScholarAIMS');
        const instAddr = escapeHtml(window.institutionAddress || 'Official Student Statement');
        const logoUrl = window.institutionLogo ? (window.institutionLogo.startsWith('http') ? window.institutionLogo : (window.location.origin + '/' + window.institutionLogo.replace(/^\.\.\//, ''))) : '';
        const instLogo = logoUrl ? `<img src="${escapeHtml(logoUrl)}" class="inst-logo" alt="" onerror="this.style.display='none'">` : `<div class="inst-brand-text" style="font-size: 18px; font-weight: 800; color: #4338ca; text-transform: uppercase;">${instName}</div>`;
        const cspNonce = document.querySelector('script[nonce]')?.nonce || document.querySelector('style[nonce]')?.nonce || '';

        const htmlPayload = `<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Account Statement - ${student}</title>
    <style nonce="${cspNonce}">
        @page { size: A4 portrait; margin: 12mm 15mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; color: #1e293b; background: #ffffff; padding: 32px 36px; font-size: 13px; line-height: 1.5; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .statement-wrap { max-width: 820px; margin: 0 auto; }
        .header-section { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #e2e8f0; padding-bottom: 18px; margin-bottom: 22px; }
        .doc-title { font-size: 24px; font-weight: 800; color: #0f172a; letter-spacing: -0.5px; margin-bottom: 4px; }
        .doc-subtitle { color: #64748b; font-size: 12px; }
        .inst-info-box { text-align: right; }
        .inst-brand-text { font-size: 18px; font-weight: 800; color: #4338ca; text-transform: uppercase; letter-spacing: -0.3px; }
        .inst-logo { max-height: 55px; max-width: 180px; object-fit: contain; }
        .inst-addr { font-size: 11px; color: #64748b; margin-top: 3px; }
        .info-grid { display: flex; gap: 16px; margin-bottom: 22px; width: 100%; }
        .info-card { flex: 1; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 16px; }
        .info-card.inst { text-align: right; }
        .info-label { font-size: 10px; text-transform: uppercase; font-weight: 700; color: #64748b; letter-spacing: 0.5px; margin-bottom: 3px; }
        .info-value { font-size: 15px; font-weight: 700; color: #0f172a; }
        .info-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .summary-box { display: flex; gap: 14px; margin-bottom: 24px; width: 100%; }
        .summary-card { flex: 1; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; }
        .summary-card.billed { background: #f8fafc; }
        .summary-card.paid { background: #f0fdf4; border-color: #bbf7d0; }
        .summary-card.balance { background: #fef2f2; border-color: #fecaca; }
        .summary-card .s-label { font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: #64748b; margin-bottom: 4px; }
        .summary-card .s-val { font-size: 19px; font-weight: 800; color: #0f172a; }
        .summary-card.paid .s-val { color: #059669; }
        .summary-card.balance .s-val { color: #dc2626; }
        .section-title { font-size: 12.5px; font-weight: 800; text-transform: uppercase; color: #1e293b; letter-spacing: 0.5px; margin-top: 22px; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 12px; }
        th { background: #f8fafc !important; color: #475569; font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 0.5px; padding: 9px 12px; border: 1px solid #e2e8f0; text-align: left; }
        td { padding: 9px 12px; border: 1px solid #e2e8f0; color: #1e293b; vertical-align: middle; }
        tr:nth-child(even) td { background: #fcfdfe; }
        .text-end, th.text-end, td.text-end { text-align: right !important; }
        .text-center, th.text-center, td.text-center { text-align: center !important; }
        .text-muted { color: #64748b; }
        .fw-bold { font-weight: 700; }
        .badge, .inv-status, [class*="bg-danger"], [class*="bg-success"], [class*="bg-warning"], [class*="bg-light"] { display: inline-block; padding: 3px 8px; border-radius: 6px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .text-danger, [class*="bg-danger"], [class*="status-unpaid"] { background: #fee2e2 !important; color: #b91c1c !important; }
        .text-success, [class*="bg-success"], [class*="status-paid"] { background: #dcfce7 !important; color: #15803d !important; }
        .text-warning, [class*="bg-warning"], [class*="status-partial"] { background: #fef3c7 !important; color: #b45309 !important; }
        .border { border: 1px solid #cbd5e1; }
        .footer-note { font-size: 11px; color: #94a3b8; text-align: center; margin-top: 36px; border-top: 1px solid #e2e8f0; padding-top: 16px; line-height: 1.6; }
        @media print { body { padding: 0; } .no-print { display: none !important; } }
    </style>
</head>
<body>
    <div class="statement-wrap" style="max-width: 820px; margin: 0 auto;">
        <div class="header-section" style="display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #e2e8f0; padding-bottom: 18px; margin-bottom: 22px;">
            <div>
                <h1 class="doc-title" style="font-size: 24px; font-weight: 800; color: #0f172a; margin-bottom: 4px;">Account Statement</h1>
                <p class="doc-subtitle" style="color: #64748b; font-size: 12px;">Report generated on ${new Date().toLocaleDateString('en-US', { dateStyle: 'long' })}</p>
            </div>
            <div class="inst-info-box" style="text-align: right;">
                ${instLogo}
                <div class="inst-addr" style="font-size: 11px; color: #64748b; margin-top: 3px;">${instAddr}</div>
            </div>
        </div>

        <div class="info-grid" style="display: flex; gap: 16px; margin-bottom: 22px; width: 100%;">
            <div class="info-card" style="flex: 1; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 16px;">
                <div class="info-label" style="font-size: 10px; text-transform: uppercase; font-weight: 700; color: #64748b; letter-spacing: 0.5px; margin-bottom: 3px;">Prepared For</div>
                <div class="info-value" style="font-size: 15px; font-weight: 700; color: #0f172a;">${student}</div>
                <div class="info-sub" style="font-size: 12px; color: #475569; margin-top: 2px;">${meta}</div>
            </div>
            <div class="info-card inst" style="flex: 1; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 16px; text-align: right;">
                <div class="info-label" style="font-size: 10px; text-transform: uppercase; font-weight: 700; color: #64748b; letter-spacing: 0.5px; margin-bottom: 3px;">Issuing Authority</div>
                <div class="info-value" style="font-size: 15px; font-weight: 700; color: #0f172a;">${instName}</div>
                <div class="info-sub" style="font-size: 12px; color: #475569; margin-top: 2px;">Student Financial Records</div>
            </div>
        </div>

        <div class="summary-box" style="display: flex; gap: 14px; margin-bottom: 24px; width: 100%;">
            <div class="summary-card billed" style="flex: 1; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px;">
                <div class="s-label" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: #64748b; margin-bottom: 4px;">Total Billed</div>
                <div class="s-val" style="font-size: 19px; font-weight: 800; color: #0f172a;">${totalBilled}</div>
            </div>
            <div class="summary-card paid" style="flex: 1; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 14px 16px;">
                <div class="s-label" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: #64748b; margin-bottom: 4px;">Total Paid</div>
                <div class="s-val" style="font-size: 19px; font-weight: 800; color: #059669;">${totalPaid}</div>
            </div>
            <div class="summary-card balance" style="flex: 1; background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 14px 16px;">
                <div class="s-label" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: #64748b; margin-bottom: 4px;">Outstanding Balance</div>
                <div class="s-val" style="font-size: 19px; font-weight: 800; color: #dc2626;">${balance}</div>
            </div>
        </div>

        <div class="section-title" style="font-size: 12.5px; font-weight: 800; text-transform: uppercase; color: #1e293b; margin-top: 22px; margin-bottom: 10px;">Invoice History</div>
        ${invoicesTable ? invoicesTable.outerHTML : '<p style="color: #64748b;">No invoices recorded.</p>'}

        <div class="section-title" style="font-size: 12.5px; font-weight: 800; text-transform: uppercase; color: #1e293b; margin-top: 22px; margin-bottom: 10px;">Transaction Receipts</div>
        ${paymentsTable ? paymentsTable.outerHTML : '<p style="color: #64748b;">No payment records found.</p>'}

        <div class="footer-note" style="font-size: 11px; color: #94a3b8; text-align: center; margin-top: 36px; border-top: 1px solid #e2e8f0; padding-top: 16px;">
            This is a computer-generated account statement and does not require a physical signature.<br>
            <strong>ScholarAIMS Finance Management System</strong> | Generated on ${new Date().toLocaleString()}
        </div>
    </div>
</body>
</html>`;

        win.document.open();
        win.document.write(htmlPayload);
        win.document.close();

        setTimeout(() => {
            win.focus();
            win.print();
        }, 300);
    };

    // --- DELEGATED EVENT LISTENERS ---
    if (!window.feesDelegatedEventsBound) {
        window.feesDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
            const el = e.target.closest('[data-fees-action]');
            if (!el) return;

            const action = el.dataset.feesAction;
            if (action === 'load-module') {
                if (typeof loadModule === 'function') loadModule(el.dataset.module || 'fees.php');
                else window.location.href = el.dataset.module || 'fees.php';
            }
            if (action === 'open-plan-modal') window.openPlanModal(el.dataset.id || null);
            if (action === 'open-structure-modal') window.openStructureModal();
            if (action === 'open-clone-modal') window.openCloneModal(el.dataset.id, el.dataset.name || '');
            if (action === 'delete-plan') window.deletePlan(el.dataset.id);
            if (action === 'open-edit-structure-modal') {
                try {
                    window.openEditStructureModal(JSON.parse(el.dataset.structure || '{}'));
                } catch (err) {
                    if (typeof showToast === 'function') showToast('Unable to load fee type details.', 'danger');
                }
            }
            if (action === 'delete-structure') window.deleteStructure(el.dataset.id);
            if (action === 'open-expense-modal') window.openExpenseModal();
            if (action === 'delete-expense') window.deleteExpense(el.dataset.id);
            if (action === 'export-payroll') window.exportPayroll(el.dataset.format || 'excel');
            if (action === 'print-salary-receipt') window.printSalaryReceipt(el.dataset.id);
            if (action === 'void-salary') window.voidSalary(el.dataset.id);
            if (action === 'submit-plan-form') window.submitPlanForm();
            if (action === 'add-plan-item') window.addPlanItem();
            if (action === 'submit-structure-manual') window.submitStructureManual();
            if (action === 'submit-edit-structure') window.submitEditStructure();
            if (action === 'select-method') window.selectMethod(el.dataset.method || 'cash', el);
            if (action === 'print-ledger') window.printLedger();
            if (action === 'void-payment') window.voidPayment(el.dataset.id, parseFloat(el.dataset.amount || 0));
            if (action === 'remove-plan-item') {
                el.closest('.plan-item-row')?.remove();
                if (typeof window.recalcPlanTotal === 'function') window.recalcPlanTotal();
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-fees-submit]');
            if (!form) return;

            if (form.dataset.feesSubmit === 'record-salary') window.recordSalary(e);
            if (form.dataset.feesSubmit === 'record-expense') window.recordExpense(e);
            if (form.dataset.feesSubmit === 'save-settings') window.saveSettings(e);
            if (form.dataset.feesSubmit === 'import-historical-data') window.importHistoricalData(e);
            if (form.dataset.feesSubmit === 'submit-payment') window.submitPayment(e);
            if (form.dataset.feesSubmit === 'submit-bulk-gen') window.submitBulkGen(e);
            if (form.dataset.feesSubmit === 'submit-create-invoice') window.submitCreateInvoice(e);
            if (form.dataset.feesSubmit === 'find-invoice-by-ref') window.findInvoiceByRef(e);
            if (form.dataset.feesSubmit === 'submit-clone-plan') window.submitClonePlan(e);
            if (form.dataset.feesSubmit === 'submit-split') window.submitSplit(e);
            if (form.dataset.feesSubmit === 'submit-discount') window.submitDiscount(e);
            if (form.dataset.feesSubmit === 'submit-late-fee') window.submitLateFee(e);
        });

        document.addEventListener('change', function(e) {
            if (e.target.matches('#salaryStaffSelect')) window.fetchStaffBaseSalary(e.target);
            if (e.target.matches('#lateFeeType')) window.toggleLateFeeUnit();
            if (e.target.matches('#feeTypeSelect')) window.autoFillInvoice(e.target);
            if (e.target.matches('#splitParts')) window.updateSplitPreview();
        });

        document.addEventListener('input', function(e) {
            if (e.target.matches('#planItemsContainer .plan-item-amt') && typeof window.recalcPlanTotal === 'function') window.recalcPlanTotal();
            if (e.target.matches('[data-fees-input="reset-fee-dropdown"]')) window.resetFeeDropdown(e.target);
            if (e.target.matches('#stdSearchInput')) window.filterStudents(e.target);
        });

        document.addEventListener('focusin', function(e) {
            if (e.target.matches('#stdSearchInput')) window.filterStudents(e.target);
        });
    }

    // --- TAB PERSISTENCE ---
    const tabButtons = document.querySelectorAll('#financeTabs button[data-bs-toggle="tab"]');
    tabButtons.forEach(btn => {
        btn.addEventListener('shown.bs.tab', function(e) {
            const tabId = e.target.getAttribute('data-bs-target').replace('#', '');
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabId);
            window.history.replaceState(window.history.state, '', url);
        });
    });

})(window.FinanceModule);


