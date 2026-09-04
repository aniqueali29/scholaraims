/**
 * ScholarAIMS - Staff Payroll & EOBI Client Interactions
 */

(function () {
    'use strict';

    // 1. Live 63/17/10/5/5 Gross Salary Breakdown
    const grossInput = document.getElementById('grossSalaryInput');
    const lblBasic = document.getElementById('lblBasic');
    const lblHouse = document.getElementById('lblHouse');
    const lblMedical = document.getElementById('lblMedical');
    const lblConv = document.getElementById('lblConv');
    const lblUtility = document.getElementById('lblUtility');

    function updateBreakdown() {
        if (!grossInput) return;
        const gross = parseFloat(grossInput.value) || 0;
        if (gross <= 0) {
            if (lblBasic) lblBasic.textContent = 'Rs. 0';
            if (lblHouse) lblHouse.textContent = 'Rs. 0';
            if (lblMedical) lblMedical.textContent = 'Rs. 0';
            if (lblConv) lblConv.textContent = 'Rs. 0';
            if (lblUtility) lblUtility.textContent = 'Rs. 0';
            return;
        }

        const basic = Math.round(gross * 0.63);
        const house = Math.round(gross * 0.17);
        const medical = Math.round(gross * 0.10);
        const conv = Math.round(gross * 0.05);
        const utility = Math.round(gross - (basic + house + medical + conv));

        if (lblBasic) lblBasic.textContent = 'Rs. ' + basic.toLocaleString();
        if (lblHouse) lblHouse.textContent = 'Rs. ' + house.toLocaleString();
        if (lblMedical) lblMedical.textContent = 'Rs. ' + medical.toLocaleString();
        if (lblConv) lblConv.textContent = 'Rs. ' + conv.toLocaleString();
        if (lblUtility) lblUtility.textContent = 'Rs. ' + utility.toLocaleString();
    }

    if (grossInput) {
        grossInput.addEventListener('input', updateBreakdown);
    }

    // 2. Save Salary Structure Form
    const salaryForm = document.getElementById('salaryStructureForm');
    if (salaryForm) {
        salaryForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const formData = new FormData(salaryForm);
            formData.append('action', 'configure_staff_salary');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Salary structure saved!', 'success');
                    }
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Error saving salary structure.', 'error');
                    }
                }
            })
            .catch(() => {
                if (typeof showToast === 'function') {
                    showToast('Network error while saving salary structure.', 'error');
                }
            });
        });
    }

    // 3. Compile Monthly Payroll Form
    const compileForm = document.getElementById('compilePayrollForm');
    if (compileForm) {
        compileForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const formData = new FormData(compileForm);
            formData.append('action', 'generate_payroll');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    if (typeof showToast === 'function') {
                        showToast('Monthly payroll compiled successfully!', 'success');
                    }
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Error compiling payroll.', 'error');
                    }
                }
            })
            .catch(() => {
                if (typeof showToast === 'function') {
                    showToast('Network error while compiling payroll.', 'error');
                }
            });
        });
    }

    // 4. View Payroll Summary & Bank Schedule
    window.viewPayrollSummary = function (runId) {
        const formData = new FormData();
        formData.append('action', 'get_payroll_summary');
        formData.append('payroll_run_id', runId);
        formData.append('csrf_token', window.csrfToken || '');

        fetch('payroll_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                renderBankSchedule(data.data);
                const bankTabBtn = document.querySelector('[data-bs-target="#tab-bank"]');
                if (bankTabBtn) {
                    const tab = new bootstrap.Tab(bankTabBtn);
                    tab.show();
                }
            } else {
                if (typeof showToast === 'function') showToast(data.message, 'error');
            }
        });
    };

    function renderBankSchedule(data) {
        const container = document.getElementById('bankScheduleContent');
        if (!container) return;

        const bankItems = data.bank_items || [];
        if (bankItems.length === 0) {
            container.innerHTML = '<div class="alert alert-info border-0 rounded-4 p-3">No staff members configured for direct Bank transfer in this run.</div>';
            return;
        }

        let html = `
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="bankScheduleTable">
                <thead class="bg-light">
                    <tr>
                        <th class="py-3 px-3">EMPLOYEE CODE</th>
                        <th class="py-3 px-3">STAFF NAME</th>
                        <th class="py-3 px-3">CNIC / ID</th>
                        <th class="py-3 px-3">BANK ACCOUNT NO</th>
                        <th class="py-3 px-3 text-end">NET SALARY (PKR)</th>
                    </tr>
                </thead>
                <tbody>`;

        let totalAmount = 0;
        bankItems.forEach(item => {
            const net = parseFloat(item.net_salary) || 0;
            totalAmount += net;
            html += `
            <tr>
                <td class="px-3 fw-bold">${escapeHtml(item.employee_code || '-')}</td>
                <td class="px-3 fw-bold text-dark">${escapeHtml(item.staff_name)}</td>
                <td class="px-3 text-muted">${escapeHtml(item.cnic_no || '-')}</td>
                <td class="px-3 fw-bold text-primary">${escapeHtml(item.bank_account_no || 'N/A')}</td>
                <td class="px-3 fw-bold text-end text-success fs-6">Rs. ${net.toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
            </tr>`;
        });

        html += `
                </tbody>
                <tfoot class="bg-light fw-bold">
                    <tr>
                        <td colspan="4" class="px-3 py-3 text-uppercase text-dark">TOTAL BANK AL FALAH TRANSFER VOLUME:</td>
                        <td class="px-3 py-3 text-end text-success fs-5">Rs. ${totalAmount.toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
                    </tr>
                </tfoot>
            </table>
        </div>`;

        container.innerHTML = html;
    }

    // 5. View EOBI Schedule
    window.viewEobiSchedule = function (runId) {
        const formData = new FormData();
        formData.append('action', 'get_eobi_schedule');
        formData.append('payroll_run_id', runId);
        formData.append('csrf_token', window.csrfToken || '');

        fetch('payroll_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                renderEobiSchedule(data.data);
                const eobiTabBtn = document.querySelector('[data-bs-target="#tab-eobi"]');
                if (eobiTabBtn) {
                    const tab = new bootstrap.Tab(eobiTabBtn);
                    tab.show();
                }
            } else {
                if (typeof showToast === 'function') showToast(data.message, 'error');
            }
        });
    };

    function renderEobiSchedule(data) {
        const container = document.getElementById('eobiScheduleContent');
        if (!container) return;

        const items = data.schedule_items || [];
        if (items.length === 0) {
            container.innerHTML = '<div class="alert alert-info border-0 rounded-4 p-3">No active EOBI contributions in this payroll run.</div>';
            return;
        }

        let html = `
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="py-3 px-3">STAFF NAME</th>
                        <th class="py-3 px-3">CNIC / ID</th>
                        <th class="py-3 px-3">DESIGNATION</th>
                        <th class="py-3 px-3 text-end">BY EMPLOYEE (1%)</th>
                        <th class="py-3 px-3 text-end">BY JPI (5%)</th>
                        <th class="py-3 px-3 text-end">TOTAL DEPOSIT (6%)</th>
                    </tr>
                </thead>
                <tbody>`;

        items.forEach(item => {
            html += `
            <tr>
                <td class="px-3 fw-bold text-dark">${escapeHtml(item.staff_name)}</td>
                <td class="px-3 text-muted">${escapeHtml(item.cnic_no || '-')}</td>
                <td class="px-3">${escapeHtml(item.designation || '-')}</td>
                <td class="px-3 text-end text-danger fw-bold">Rs. ${parseFloat(item.eobi_employee).toFixed(2)}</td>
                <td class="px-3 text-end text-primary fw-bold">Rs. ${parseFloat(item.eobi_employer).toFixed(2)}</td>
                <td class="px-3 text-end text-success fw-bold">Rs. ${parseFloat(item.total_eobi).toFixed(2)}</td>
            </tr>`;
        });

        html += `
                </tbody>
                <tfoot class="bg-light fw-bold">
                    <tr>
                        <td colspan="3" class="px-3 py-3 text-dark text-uppercase">GRAND TOTAL STATUTORY REMITTANCE:</td>
                        <td class="px-3 py-3 text-end text-danger">Rs. ${parseFloat(data.total_employee).toFixed(2)}</td>
                        <td class="px-3 py-3 text-end text-primary">Rs. ${parseFloat(data.total_employer).toFixed(2)}</td>
                        <td class="px-3 py-3 text-end text-success fs-5">Rs. ${parseFloat(data.grand_total).toFixed(2)}</td>
                    </tr>
                </tfoot>
            </table>
        </div>`;

        container.innerHTML = html;
    }

    // 6. Finalize & Lock Payroll Run
    window.finalizePayrollRun = function (runId) {
        const executeLock = () => {
            const formData = new FormData();
            formData.append('action', 'finalize_payroll');
            formData.append('payroll_run_id', runId);
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    if (typeof showToast === 'function') showToast(data.message, 'error');
                }
            });
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm({
                title: 'Finalize Payroll Run?',
                message: 'This will lock all salary figures and freeze calculations for this period. Are you sure?',
                confirmText: 'Finalize & Lock',
                confirmClass: 'btn-success',
                onConfirm: executeLock
            });
        } else {
            executeLock();
        }
    };

    // 7. Export Bank Schedule CSV
    window.exportBankScheduleCsv = function () {
        const table = document.getElementById('bankScheduleTable');
        if (!table) {
            if (typeof showToast === 'function') showToast('Please load a Bank Alfalah schedule first.', 'warning');
            return;
        }

        let csv = [];
        const rows = table.querySelectorAll('tr');
        rows.forEach(row => {
            const cols = row.querySelectorAll('th, td');
            let rowData = [];
            cols.forEach(col => {
                let text = col.innerText.replace(/"/g, '""').trim();
                rowData.push('"' + text + '"');
            });
            csv.push(rowData.join(','));
        });

        const csvContent = 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv.join('\n'));
        const link = document.createElement('a');
        link.setAttribute('href', csvContent);
        link.setAttribute('download', 'Bank_Alfalah_Salary_Advice_' + new Date().toISOString().slice(0, 10) + '.csv');
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    };

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m];
        });
    }

})();
