/**
 * ScholarAIMS - Interactive Guided Tour System for Campus Finance Pages
 * Triggered via keyboard shortcut: ALT + G
 * Uses locally vendored Driver.js with zero external CDN dependencies.
 */

(function () {
    'use strict';

    // Global state guard
    let currentDriverInstance = null;
    let currentlyOpenModal = null;
    let currentlyOpenDropdown = null;

    /**
     * Resolve Driver.js constructor from local IIFE or global
     */
    function getDriverConstructor() {
        if (typeof window.driver === 'function') {
            return window.driver;
        }
        if (window.driver && typeof window.driver.js === 'function') {
            return window.driver.js;
        }
        if (window.driver && window.driver.js && typeof window.driver.js.driver === 'function') {
            return window.driver.js.driver;
        }
        return null;
    }

    /**
     * Helper: Format step description with structured purpose, usage, and mistake avoidance
     */
    function formatPopover(purpose, usage, avoid) {
        let html = '<div class="tour-step-content">';
        if (purpose) {
            html += `<div class="tour-step-purpose">${purpose}</div>`;
        }
        if (usage) {
            html += `<div class="tour-step-usage"><i class="fas fa-hand-pointer text-primary me-1"></i><strong>Action:</strong> ${usage}</div>`;
        }
        if (avoid) {
            html += `<div class="tour-step-avoid"><i class="fas fa-exclamation-triangle text-danger me-1"></i><strong>Avoid:</strong> ${avoid}</div>`;
        }
        html += '</div>';
        return html;
    }

    /**
     * Helper: safely query a comma-separated selector list.
     */
    function findFirstElement(selector) {
        if (!selector) return null;
        if (typeof selector !== 'string') {
            return selector instanceof Element ? selector : null;
        }
        const selectors = selector.split(',').map(part => part.trim()).filter(Boolean);
        for (let i = 0; i < selectors.length; i++) {
            try {
                const el = document.querySelector(selectors[i]);
                if (el) return el;
            } catch (e) {}
        }
        return null;
    }

    /**
     * Helper: Safely activate a tab (handles nested parent + child tabs)
     */
    function activateTab(tabSelector) {
        if (!tabSelector) return;
        const tabBtn = findFirstElement(tabSelector);
        if (!tabBtn) return;

        // Check if tab is already active
        if (tabBtn.classList.contains('active')) return;

        // If tab button is inside a parent tab pane that is inactive, activate parent first
        const parentPane = tabBtn.closest('.tab-pane');
        if (parentPane && !parentPane.classList.contains('active')) {
            const parentId = parentPane.id;
            const parentBtn = document.querySelector(`[data-bs-target="#${parentId}"], [href="#${parentId}"]`);
            if (parentBtn) {
                if (window.bootstrap && window.bootstrap.Tab) {
                    try {
                        window.bootstrap.Tab.getOrCreateInstance(parentBtn).show();
                    } catch (e) {}
                }
                try {
                    parentBtn.click();
                } catch (e) {}
            }
        }

        if (window.bootstrap && window.bootstrap.Tab) {
            try {
                window.bootstrap.Tab.getOrCreateInstance(tabBtn).show();
            } catch (e) {}
        }
        try {
            tabBtn.click();
        } catch (e) {}
    }

    /**
     * Helper: Safely expand an accordion collapse if closed
     */
    function activateAccordion(collapseSelector) {
        if (!collapseSelector) return;
        const collapseElem = findFirstElement(collapseSelector);
        if (!collapseElem) return;

        if (!collapseElem.classList.contains('show')) {
            if (window.bootstrap && window.bootstrap.Collapse) {
                try {
                    window.bootstrap.Collapse.getOrCreateInstance(collapseElem, { toggle: false }).show();
                } catch (e) {}
            }
            const btn = collapseElem.previousElementSibling?.querySelector('button');
            if (btn) btn.classList.remove('collapsed');
        }
    }

    /**
     * Helper: Safely open a modal for inspection and track it for cleanup
     */
    function openModalForStep(modalSelector) {
        if (!modalSelector) return;
        const modalElem = findFirstElement(modalSelector);
        if (!modalElem) return;

        if (modalElem.classList.contains('show')) return;

        if (window.bootstrap && window.bootstrap.Modal) {
            try {
                const modalInstance = window.bootstrap.Modal.getOrCreateInstance(modalElem, {
                    backdrop: 'static',
                    keyboard: false
                });
                modalInstance.show();
                currentlyOpenModal = modalInstance;
            } catch (e) {}
        }
    }

    /**
     * Helper: Close any modals opened during the tour
     */
    function closeOpenModals() {
        if (currentlyOpenModal) {
            try {
                currentlyOpenModal.hide();
            } catch (e) {}
            currentlyOpenModal = null;
        }
        document.querySelectorAll('.modal.show').forEach(m => {
            try {
                const inst = window.bootstrap?.Modal?.getInstance(m);
                if (inst) inst.hide();
                else m.classList.remove('show');
            } catch (e) {}
        });
        document.querySelectorAll('.modal .driver-active-element').forEach(el => {
            el.classList.remove('driver-active-element');
        });
        document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
    }

    /**
     * Helper: Open a dropdown menu for demonstration
     */
    function openDropdownForStep(triggerSelector) {
        closeOpenDropdowns();
        if (!triggerSelector) return;
        const trigger = findFirstElement(triggerSelector);
        if (!trigger) return;

        if (window.bootstrap && window.bootstrap.Dropdown) {
            try {
                const dd = window.bootstrap.Dropdown.getOrCreateInstance(trigger);
                dd.show();
                currentlyOpenDropdown = dd;
            } catch (e) {}
        }
    }

    /**
     * Helper: Close open dropdown menus
     */
    function closeOpenDropdowns() {
        if (currentlyOpenDropdown) {
            try {
                currentlyOpenDropdown.hide();
            } catch (e) {}
            currentlyOpenDropdown = null;
        }
        document.querySelectorAll('.dropdown-menu.show').forEach(m => {
            m.classList.remove('show');
            const parent = m.closest('.dropdown');
            if (parent) {
                const btn = parent.querySelector('[data-bs-toggle="dropdown"]');
                if (btn) btn.classList.remove('show');
            }
        });
    }

    /**
     * Helper: Ensure modal state during step transition
     */
    function ensureModalState(targetElement, requiredModalSelector) {
        if (requiredModalSelector) {
            openModalForStep(requiredModalSelector);
            return;
        }
        if (currentlyOpenModal) {
            const openElem = currentlyOpenModal._element || document.querySelector('.modal.show');
            if (openElem && targetElement && openElem.contains(targetElement)) {
                return; // Target element is inside the open modal, keep it open!
            }
            closeOpenModals();
        }
    }

    /**
     * Helper: Clean up any modals or dropdowns opened by the tour
     */
    function closeTourArtifacts() {
        closeOpenModals();
        closeOpenDropdowns();
    }

    /**
     * Detect the currently active finance page / module
     */
    function detectCurrentFinanceModule() {
        const path = window.location.pathname.toLowerCase();
        const search = window.location.search.toLowerCase();

        // 1. DOM Container checks (fastest and most reliable in SPA)
        if (document.querySelector('[data-tour="help-container"]') || document.getElementById('financeHelpContainer')) {
            return 'finance_help';
        }
        if (document.querySelector('[data-tour="reports-container"]') || document.querySelector('.fee-reports-page-wrap') || document.getElementById('feeReportViewTabs')) {
            return 'fee_reports';
        }
        if (document.querySelector('[data-tour="expense-container"]') || document.querySelector('.expense-nav-tabs') || document.getElementById('tab-expenses-btn') || document.getElementById('tab-pane-expenses')) {
            return 'expense_management';
        }
        if (document.querySelector('[data-tour="payroll-container"]') || document.getElementById('payrollTabs') || document.getElementById('tab_payroll_runs')) {
            return 'payroll';
        }
        if (document.querySelector('[data-tour="daybook-container"]') || document.getElementById('daybookTabs') || document.getElementById('metricCashClosing')) {
            return 'daybook';
        }
        if (document.querySelector('[data-tour="settings-container"]') || document.getElementById('financeSettingsTabsContent') || document.getElementById('financeSettingsTabs')) {
            return 'finance_settings';
        }
        if (document.querySelector('[data-tour="invoices-container"]') || document.getElementById('invoicesTable') || document.querySelector('.invoice-filter-toolbar') || (document.querySelector('.sa-module-page') && path.includes('invoices'))) {
            return 'fee_invoices';
        }
        if (document.querySelector('[data-tour="fees-container"]') || document.getElementById('financeTabs') || document.getElementById('revenueChart') || document.querySelector('.fees-plan-card') || path.includes('finance')) {
            return 'fees';
        }

        // 2. URL route fallbacks
        if (path.includes('finance-help')) return 'finance_help';
        if (path.includes('fee-reports') || search.includes('fee_reports')) return 'fee_reports';
        if (path.includes('expense-management') || search.includes('expense_management')) return 'expense_management';
        if (path.includes('payroll') || search.includes('payroll.php')) return 'payroll';
        if (path.includes('daybook') || search.includes('daybook.php')) return 'daybook';
        if (path.includes('finance-settings') || search.includes('finance_settings')) return 'finance_settings';
        if (path.includes('invoices') || search.includes('fee_invoices')) return 'fee_invoices';
        if (path.includes('finance') || search.includes('fees.php')) return 'fees';

        return null;
    }

    /**
     * Master Step Registry for all 8 Finance Modules
     */
    const TOUR_REGISTRY = {
        // ==========================================
        // 1. Fee Management & Dashboard (/finance)
        // ==========================================
        'fees': [
            {
                element: '.sa-page-header-main, .sa-page-header h1, .sa-page-header h4, .page-header h1, .page-header h4',
                title: 'Finance Dashboard & Operations',
                purpose: 'Central operational cockpit for tuition structures, billing packages, and bank collections.',
                usage: 'View high-level fee KPIs, monitor monthly trends, and configure academic fee plans.',
                avoid: 'Do not modify an active fee plan mid-session without consulting the academic head.'
            },
            {
                element: '[data-tour="fees-btn-go-invoices"], .btn-go-invoices',
                title: 'Go to Invoices Ledger',
                purpose: 'Quick shortcut button linking directly to the full student fee invoices register.',
                usage: 'Click here whenever you need to search individual student challans or record payments.',
                avoid: 'Use this button rather than reloading the page to maintain fast application state.'
            },
            {
                element: '[data-tour="fees-kpi-billed"], [data-tour="fees-kpi-expected"], .stat-card:nth-child(1)',
                title: 'Total Billed Amount',
                purpose: 'Displays the gross invoice volume generated across all students in the active academic session.',
                usage: 'Review this card at month-start to ensure all enrolled student invoices were billed.',
                avoid: 'Remember that Total Billed includes both received money and uncollected student dues.'
            },
            {
                element: '[data-tour="fees-kpi-collected"], .stat-card:nth-child(2)',
                title: 'Total Collected Amount',
                purpose: 'Shows verified liquid cash and bank collections realized from student fees to date.',
                usage: 'Compare this figure against bank deposits to verify that cashiers have deposited funds.',
                avoid: 'Cash in cashier hands is included here; reconcile physical cash at the end of every day.'
            },
            {
                element: '[data-tour="fees-kpi-pending"], [data-tour="fees-kpi-outstanding"], .stat-card:nth-child(3)',
                title: 'Pending Dues Balance',
                purpose: 'Reflects uncollected tuition and outstanding balances across enrolled student accounts.',
                usage: 'Use this metric to measure collection efficiency and trigger overdue reminder notices.',
                avoid: 'Do not ignore rising pending balances; review the Defaulters list on the Reports page.'
            },
            {
                element: '[data-tour="fees-chart-card"], #revenueChart, .analytics-card',
                title: '6-Month Revenue Trends Chart',
                purpose: 'Visual comparison of billed amounts versus realized cash collections over the last six months.',
                usage: 'Identify seasonal collection dips or peak admission billing months at a single glance.',
                avoid: 'If the collected line drops significantly below billed, investigate overdue challans.'
            },
            {
                element: '.realtime-badge',
                title: 'Live Sync Indicator',
                purpose: 'Confirms that metric calculations reflect real-time live system records without delay.',
                usage: 'New payments captured at the counter update this chart immediately upon saving.',
                avoid: 'There is no need to manually refresh the page after recording counter receipts.'
            },
            {
                element: '[data-tour="fees-tabs"], #financeTabs',
                title: 'Finance Operations Tabs',
                purpose: 'Switches between Fee Plans & Structures and Bank Statement Reconciliation tools.',
                usage: 'Click any tab pill to access its specific operational forms and tables.',
                avoid: 'Always ensure your desired tab is highlighted before uploading bulk files.'
            },
            {
                element: '[data-tour="fees-tab-plans"], [data-bs-target="#structures"]',
                activateTab: '[data-tour="fees-tab-plans"], [data-bs-target="#structures"]',
                title: 'Fee Structures & Plans Tab',
                purpose: 'Contains all pre-defined tuition packages, admission bundles, and quick recurring fee heads.',
                usage: 'Click to view, create, clone, or modify tuition fee rates for academic classes.',
                avoid: 'Do not delete a structure that is already referenced by issued student invoices.'
            },
            {
                element: '[data-tour="fees-btn-new-plan"], [data-tour="fees-btn-create-plan"], [data-fees-action="open-plan-modal"]',
                title: 'Create Fee Plan Button',
                purpose: 'Opens the builder dialog to bundle multi-item fee breakdowns (e.g. Tuition + Lab + Exam).',
                usage: 'Click before a new term starts to configure grouped packages for admission or semester fees.',
                avoid: 'Make sure all individual line items sum up to the exact intended installment package.'
            },
            {
                element: '[data-tour="fees-btn-quick-type"], [data-fees-action="open-structure-modal"]',
                title: 'Quick Fee Type Button',
                purpose: 'Quickly creates single-amount fee categories such as ID card replacement or sports charges.',
                usage: 'Use this for standalone ad-hoc charges that do not require complex itemized breakdowns.',
                avoid: 'Do not create duplicate quick types with identical names; reuse existing fee heads.'
            },
            {
                element: '[data-tour="fees-plans-list"], [data-tour="fees-plans-grid"], .fees-plan-card, #structures',
                title: 'Fee Packages & Multi-Item Plans',
                purpose: 'Shows detailed cards for each grouped plan, displaying category badges and total package amounts.',
                usage: 'Inspect the itemized breakdown or click the clone icon to replicate for the next year.',
                avoid: 'Never edit an existing plan after students have already been billed against it.'
            },
            {
                element: '[data-tour="fees-structures-list"], .fees-structure-card, .mt-4',
                title: 'Single Recurring Fee Types',
                purpose: 'Lists active recurring fee types grouped by category (General, Tuition, Transport).',
                usage: 'Review monthly tuition rates and frequency schedules applied during invoice generation.',
                avoid: 'Deactivate obsolete fee types instead of deleting them if historical bills exist.'
            },
            {
                element: '[data-fees-subview="concessions"], #subtab-concessions-btn',
                activateTab: '[data-fees-subview="concessions"], #subtab-concessions-btn',
                title: 'Concession Policies Workspace',
                purpose: 'Defines institutional fee discount rules automatically applied to fee plans during invoice generation.',
                usage: 'Click to configure percentage or fixed-amount concessions such as Sibling, Merit, or Staff child discounts.',
                avoid: 'Ensure policy criteria match campus scholarship bylaws before setting them to active.'
            },
            {
                element: '[data-fees-action="open-concession-modal"]',
                title: 'Add Concession Policy Button',
                purpose: 'Opens the slide-over offcanvas drawer to create a new auto-discount rule.',
                usage: 'Specify the linked fee plan, deduction value, and rationale for student ledger transparency.',
                avoid: 'Do not set fixed concession values higher than the total fee plan rate.'
            }
        ],

        // ==========================================
        // 2. Invoices Standalone View (/invoices)
        // ==========================================
        'fee_invoices': [
            {
                element: '[data-tour="invoices-header"], [data-tour="inv-header"], .sa-page-header-main, .sa-page-header h4, .page-header h4',
                title: 'Student Invoices Ledger',
                purpose: 'Complete directory of all issued student billing challans across the entire campus.',
                usage: 'Search, filter, collect counter payments, print 3-part bank challans, and track balances.',
                avoid: 'Always double-check the active session filter before doing bulk printing operations.'
            },
            {
                element: '[data-tour="invoices-btn-generate"], [data-tour="inv-btn-collect"], .invoice-btn-collect',
                title: 'Collect Fee Counter Action',
                purpose: 'Opens the quick voucher lookup modal to accept payment by entering a student challan number.',
                usage: 'Click when a student stands at the counter with physical cash or a bank deposit slip.',
                avoid: 'Always verify the student name on screen matches the student standing at the counter.'
            },
            {
                element: '[data-tour="invoices-btn-create"], [data-tour="inv-btn-create"], .invoice-btn-create',
                title: 'Create Single Invoice',
                purpose: 'Manually generates an individual billing challan for a single student.',
                usage: 'Use when billing a transfer-in student or issuing an individual supplementary charge.',
                avoid: 'Do not create individual invoices if class-wide bulk billing will be run later.'
            },
            {
                element: '[data-tour="invoices-btn-bulk"], [data-tour="inv-btn-bulk"], .invoice-btn-bulk',
                title: 'Bulk Class Invoicing Kit',
                purpose: 'Generates hundreds of student invoices simultaneously by class, department, or session.',
                usage: 'Click at the start of each month or semester to issue batch bills with automated due dates.',
                avoid: 'Review class student counts before clicking Confirm to avoid issuing duplicate invoices.'
            },
            {
                element: '[data-tour="invoices-search"], [data-tour="inv-search"], #invoiceSearch',
                title: 'Student & Consumer Search',
                purpose: 'Real-time search input filtering by Student Name, Roll Number, or Challan Barcode.',
                usage: 'Type any 3 characters or scan a barcode with your scanner to instantly find an invoice.',
                avoid: 'Remember to clear the search input when you want to view the full class roster again.'
            },
            {
                element: '[data-tour="invoices-filter-session"], [data-tour="inv-filter-session"], #filterSession',
                title: 'Academic Session Filter',
                purpose: 'Restricts the invoice register to a specific academic year or enrollment intake.',
                usage: 'Select an older academic year when auditing past dues or historical payments.',
                avoid: 'Keep this set to the Active Session for daily cashier collection routines.'
            },
            {
                element: '[data-tour="invoices-filter-class"], [data-tour="inv-filter-dept"], #filterDeptTech',
                title: 'Department & Program Filter',
                purpose: 'Narrows the invoice table to a specific department, faculty, or degree program.',
                usage: 'Filter by program group when generating program fee clearance reports.',
                avoid: 'Reset this filter to All Program Groups when searching for a student of unknown program.'
            },
            {
                element: '[data-tour="invoices-filter-status"], [data-tour="inv-filter-status"], #filterStatus',
                title: 'Payment Status Filter',
                purpose: 'Filters records by payment lifecycle: All, Paid, Unpaid, Partial, or Overdue.',
                usage: 'Select Unpaid or Overdue to quickly identify students who have not cleared fees.',
                avoid: 'Do not assume a student is paid without verifying the green Paid status badge.'
            },
            {
                element: '[data-tour="invoices-btn-late-fees"], [data-tour="inv-btn-late-fees"], [data-fee-action="open-scanner-modal"]',
                title: 'Automated Late Fee Scanner',
                purpose: 'Scans all overdue invoices and applies institutional late fine policies automatically.',
                usage: 'Run this tool after the payment grace period expires to append late fines to overdue bills.',
                avoid: 'Do not run late fee scanner if the campus management has granted a general deadline extension.'
            },
            {
                element: '[data-tour="invoices-btn-export"], [data-tour="inv-btn-export"], .sa-btn-export',
                title: 'Export Records Dropdown',
                purpose: 'Downloads filtered invoice records in formula-sanitized Excel CSV or printable PDF format.',
                usage: 'Export lists for administrative meetings, banking submission, or program audits.',
                avoid: 'Do not modify exported CSV figures outside the system for official auditing.'
            },
            {
                element: '.btn-refresh-module',
                title: 'Live Refresh Button',
                purpose: 'Re-syncs the table records directly without a full browser reload.',
                usage: 'Click after another cashier records payments on another terminal to see new updates.',
                avoid: 'Avoid performing hard browser page reloads; use this in-app refresh button.'
            },
            {
                element: '[data-tour="invoices-table"], [data-tour="inv-table-wrap"], [data-tour="inv-table"], .invoice-table',
                title: 'Invoices Master Ledger',
                purpose: 'Comprehensive data table showing roll numbers, student names, due dates, and balances.',
                usage: 'Sort columns by clicking header arrows, select multiple rows, or perform row actions.',
                avoid: 'Do not mark an invoice as paid unless payment funds have physically cleared.'
            },
            {
                element: '[data-tour="invoices-col-select"], [data-tour="inv-col-select"], #selectAllInvoices',
                title: 'Select All Rows Checkbox',
                purpose: 'Selects all visible student invoice rows for batch printing or bulk actions.',
                usage: 'Check this box to print challans in bulk or mark multiple pre-verified bank slips as paid.',
                avoid: 'Be cautious when performing bulk operations; verify the total row selection count first.'
            },
            {
                element: '[data-tour="invoices-col-student"], [data-tour="inv-col-student"], .invoice-col-student',
                title: 'Student Information Column',
                purpose: 'Displays student full name, roll number, class grade, and academic technology.',
                usage: 'Click any student name to open the detailed Student Academic Ledger and payment history.',
                avoid: 'Always confirm the student father name in the ledger if two students share similar names.'
            },
            {
                element: '[data-tour="invoices-col-due"], [data-tour="inv-col-due"], .invoice-col-due',
                title: 'Payment Due Date',
                purpose: 'The deadline date by which tuition fees must be deposited before late fines accrue.',
                usage: 'Monitor this date to determine whether a student qualifies for examination clearance.',
                avoid: 'Invoices with passed due dates automatically shift to red Overdue status.'
            },
            {
                element: '[data-tour="invoices-col-amounts"], [data-tour="inv-col-amounts"], .invoice-col-amounts',
                title: 'Total & Realized Balances',
                purpose: 'Shows the full invoiced amount and the portion already collected in green.',
                usage: 'Compare Paid vs Total to check if an invoice has a partial installment balance.',
                avoid: 'Do not issue a final clearance certificate until the remaining balance reaches zero.'
            },
            {
                element: '[data-tour="invoices-col-status"], [data-tour="inv-col-status"], .invoice-col-status',
                title: 'Color-Coded Status Badges',
                purpose: 'Instant visual indicator: Green for Paid, Red for Unpaid, Yellow for Partial, Dark for Overdue.',
                usage: 'Quickly spot delinquent accounts or verify successful payment posting.',
                avoid: 'Partial status indicates that money was received, but an outstanding balance remains.'
            },
            {
                element: '[data-tour="invoices-row-actions"], [data-tour="inv-row-actions"], .invoice-action-buttons',
                title: 'Row Action Buttons',
                purpose: 'Quick action icons: Collect Payment (green hand), Print Challan (printer), and More Options.',
                usage: 'Click Collect to record payment, or Print Challan to print the official 3-part bank slip.',
                avoid: 'Do not click delete on an invoice unless it was generated in error with zero payments.'
            },
            {
                element: '[data-tour="invoices-pagination"], [data-tour="inv-pagination"], .invoice-pagination-bar',
                title: 'Pagination & Records Count',
                purpose: 'Displays current record range, total invoices count, and page navigation buttons.',
                usage: 'Switch between pages or change the page limit dropdown to view up to 200 records.',
                avoid: 'Remember that filters apply across all pages, not just the currently viewed page.'
            },
            {
                element: '[data-tour="invoices-modal-record-payment"], [data-tour="inv-modal-pay"], #payModal',
                openModal: '[data-tour="invoices-modal-record-payment"], #payModal',
                title: 'Collect Payment Dialog',
                purpose: 'Secure modal window to record cash, bank, or online payments against an issued invoice.',
                usage: 'Verify student identity, enter received amount, and pick the matching payment channel.',
                avoid: 'Never collect payment without issuing an official receipt to the student or guardian.'
            },
            {
                element: '#payAmount, [data-tour="inv-pay-input"]',
                title: 'Received Payment Amount',
                purpose: 'Input field where the cashier logs the exact amount handed over by the student.',
                usage: 'Supports full payment or partial installments; remaining balance updates automatically.',
                avoid: 'Do not enter an amount greater than the outstanding invoice balance.'
            },
            {
                element: '.method-grid, [data-tour="inv-pay-methods"]',
                title: 'Payment Channel Selection',
                purpose: 'Specifies whether funds were paid via Cash Counter, Direct Bank Deposit, or Online Slip.',
                usage: 'Click the appropriate payment method icon so daybook cash and bank registers balance accurately.',
                avoid: 'Selecting Bank for cash received will cause cash drawer discrepancies at day-end.'
            },
            {
                element: '[data-tour="invoices-modal-record-payment-close"], [data-tour="inv-modal-pay-close"], #payModal .btn-close',
                title: 'Close Modal Without Saving',
                purpose: 'Safely dismisses the payment dialog without submitting any record or mutating financial data.',
                usage: 'Click whenever payment cannot be verified or student requests to pay at a later time.',
                avoid: 'Form inputs are reset upon closing to prevent accidental cross-student payments.'
            },
            {
                element: '#tab-bank-scroll-btn, button[data-bs-target="#bank_scroll"]',
                activateTab: '#tab-bank-scroll-btn, button[data-bs-target="#bank_scroll"]',
                title: 'Bank Scroll Reconciliation Tab',
                purpose: 'Automated tool to bulk-match commercial bank daily deposit statements against student challans.',
                usage: 'Switch to this tab to upload bank statement CSV files and automatically reconcile hundreds of student payments.',
                avoid: 'Never upload duplicate bank files; verify statement deposit dates before processing.'
            },
            {
                element: '[data-tour="fees-scroll-kpis"], #scrollStatBatches, #bank_scroll .row.g-3',
                title: 'Reconciliation Performance Summary',
                purpose: 'Displays Total Batches, Total Rows Scanned, Cleared Fee Payments, and Flagged Exceptions.',
                usage: 'Verify that Unresolved Exceptions remain zero after processing bank statements.',
                avoid: 'Do not leave exceptions uninspected; mismatched challans must be resolved in the review workspace.'
            },
            {
                element: '[data-tour="fees-btn-upload-scroll"], button[data-bs-target="#uploadBankScrollModal"]',
                title: 'Upload Bank Scroll Button',
                purpose: 'Opens the file uploader dialog to select the bank branch CSV deposit statement.',
                usage: 'Click to select your bank statement file, choose the bank institution, and start staged matching.',
                avoid: 'Ensure the file format adheres to standard bank export columns (Date, Ref, Amount).'
            },
            {
                element: '[data-tour="fees-scroll-table"], #bankScrollBatchesTable',
                title: 'Bank Statement Batches Table',
                purpose: 'Audit log of past bank uploads with row counts, matched totals, and processing statuses.',
                usage: 'Click Reconcile on any batch row to inspect matched receipts, view reasons, or download exception CSVs.',
                avoid: 'Always download the exception file if any challans failed to reconcile automatically.'
            }
        ],

        // ==========================================
        // 3. Fee Reports & Analytics (/fee-reports)
        // ==========================================
        'fee_reports': [
            {
                element: '.sa-page-header-main, .sa-page-header h1, .sa-page-header h4, .page-header h1, .page-header h4',
                title: 'Finance Reports & Analytics Hub',
                purpose: 'Consolidated reporting and audit center for leadership, accountants, and external reviewers.',
                usage: 'Audit daily counter cash, inspect defaulter lists, and verify bank reconciliation.',
                avoid: 'Always verify your reporting period selector before presenting figures to the board.'
            },
            {
                element: '[data-tour="reports-btn-export"], .fee-reports-header-actions, .sa-btn-export',
                title: 'Certified Export Options',
                purpose: 'Generates official financial reports in formula-protected CSV format or printable summaries.',
                usage: 'Click Export to save formal reconciliation statements for institutional archives.',
                avoid: 'Never present draft un-reconciled numbers as official certified financial audits.',
                side: 'left',
                align: 'center'
            },
            {
                element: '[data-tour="reports-quick-filters"], .fee-report-quick-filters',
                title: 'Quick Reporting Periods',
                purpose: 'One-click preset buttons: This Week, This Month, This Year, or Custom Range.',
                usage: 'Click This Month for monthly cashier closeouts, or This Year for annual balance sheets.',
                avoid: 'Ensure you click Generate after adjusting custom start and end date pickers.'
            },
            {
                element: '[data-fee-reports-filter="custom"]',
                title: 'Custom Date Range Option',
                purpose: 'Reveals the From and To date selectors for quarterly or multi-month financial reviews.',
                usage: 'Click Custom Range, select your dates, then click the blue Generate button to recalculate.',
                avoid: 'Ensure the start date precedes the end date to avoid query filter errors.'
            },
            {
                element: '[data-tour="reports-btn-generate"], button.fee-report-gen-btn',
                title: 'Generate Report Button',
                purpose: 'Executes financial calculation formulas across all student fee accounts for selected dates.',
                usage: 'Click whenever dates or filters change to refresh all analytical cards below.',
                avoid: 'Wait for the report to compile; large multi-year date ranges may take a few seconds.'
            },
            {
                element: '[data-tour="reports-kpi-billed"], .fee-report-kpi-billed',
                title: 'Total Invoiced Revenue',
                purpose: 'Total value of all student billing challans created within the selected time period.',
                usage: 'Represents the gross revenue entitlement of the campus before discounts and arrears.',
                avoid: 'Do not confuse Total Billed with cash currently residing in the campus bank account.'
            },
            {
                element: '[data-tour="reports-kpi-collected"], .fee-report-kpi-collected',
                title: 'Realized Collections',
                purpose: 'Actual cleared fee money received via cash counter receipts and bank transfers.',
                usage: 'Use this realized figure as your official income figure when preparing operating budgets.',
                avoid: 'Check the payment methods breakdown below to see the cash versus bank split.'
            },
            {
                element: '[data-tour="reports-kpi-discount"], .fee-report-kpi-discount',
                title: 'Concessions & Scholarships Granted',
                purpose: 'Total authorized fee waivers, sibling discounts, and merit scholarships deducted.',
                usage: 'Monitor total fee concessions to ensure discount policies remain within budget caps.',
                avoid: 'All discounts must have documented administrative approvals in student files.'
            },
            {
                element: '[data-tour="reports-kpi-outstanding"], .fee-report-kpi-outstanding, .fee-report-kpi-pending',
                title: 'Outstanding Student Balances',
                purpose: 'Remaining unpaid student balances accrued from invoices billed in this date window.',
                usage: 'Compare this with collections to calculate your institutional recovery percentage.',
                avoid: 'High outstanding amounts indicate a need for active follow-up by the cashier office.'
            },
            {
                element: '[data-tour="reports-breakdowns"], [data-tour="reports-payment-methods"], .fee-report-breakdowns-row',
                title: 'Payment Channels Breakdown',
                purpose: 'Shows exact distribution of cash payments, bank deposits, and online transfers.',
                usage: 'Verify that cash collected matches physical cashier deposit envelopes submitted daily.',
                avoid: 'Any variance between cashbook totals and physical cash must be investigated immediately.'
            },
            {
                element: '[data-tour="reports-tabs"], #feeReportViewTabs',
                title: 'Reporting Domain Tabs',
                purpose: 'Switches between Collections, Defaulters, Bank Reconciliation, Fee Heads, and Ledger.',
                usage: 'Click any domain tab to view its dedicated line-item analytical register.',
                avoid: 'Audit each tab systematically during monthly account finalization routines.'
            },
            {
                element: '[data-tour="reports-tab-collections"], #tab-collections-btn',
                activateTab: '[data-tour="reports-tab-collections"], #tab-collections-btn',
                title: 'Fee Collections Journal Tab',
                purpose: 'Transaction-by-transaction diary of every payment voucher captured at the counter or bank.',
                usage: 'Inspect receipt dates, student roll numbers, payment methods, and cashier initials.',
                avoid: 'Never discard printed counter receipt duplicates; match them against this table.'
            },
            {
                element: '[data-tour="reports-collections-table"], #tab-collections .table-responsive, #reportsTable',
                title: 'Collection Audit Ledger',
                purpose: 'Searchable collection table supporting sorting by date, receipt ID, and payment channel.',
                usage: 'Use the quick search box to find specific student receipt records.',
                avoid: 'Voided payments will display with strikethrough styling and are excluded from net income.'
            },
            {
                element: '[data-tour="reports-tab-defaulters"], #tab-defaulters-btn',
                activateTab: '[data-tour="reports-tab-defaulters"], #tab-defaulters-btn',
                title: 'Outstanding & Defaulters Tab',
                purpose: 'Targeted list of all students whose invoice deadlines have passed without full payment.',
                usage: 'Export this list to send SMS/email fee reminders or enforce admit card holds.',
                avoid: 'Check if a student has an approved management extension before withholding admit cards.'
            },
            {
                element: '[data-tour="reports-defaulters-table"], #tab-defaulters .table-responsive, #defaultersTable',
                title: 'Overdue Defaulters Table',
                purpose: 'Displays student contacts, parent phone numbers, days overdue, and outstanding dues.',
                usage: 'Account clerks use this table during weekly collection follow-up calls.',
                avoid: 'Do not manually alter defaulter balances here; adjustments must occur on the invoice.'
            },
            {
                element: '[data-tour="reports-tab-reconciliation"], #tab-reconciliation-btn',
                activateTab: '[data-tour="reports-tab-reconciliation"], #tab-reconciliation-btn',
                title: 'Bank Reconciliation Tab',
                purpose: 'Compares bank statement scroll records against internal tuition payment entries.',
                usage: 'Verify that the unreconciled difference remains at zero across all accounts.',
                avoid: 'Unmatched entries indicate unrecorded bank charges or unidentified student deposits.'
            },
            {
                element: '[data-tour="reports-tab-fee-heads"], #tab-fee-heads-btn',
                activateTab: '[data-tour="reports-tab-fee-heads"], #tab-fee-heads-btn',
                title: 'Fee Categories & Heads Tab',
                purpose: 'Breaks down total collections by individual fee head (Tuition, Lab, Admission, Sports).',
                usage: 'Inspect which revenue streams generate the majority of institutional cashflow.',
                avoid: 'Do not allocate general payments to restricted fee heads like security deposits.'
            },
            {
                element: '[data-tour="reports-tab-ledger"], #tab-ledger-btn',
                activateTab: '[data-tour="reports-tab-ledger"], #tab-ledger-btn',
                title: 'Accounts Ledger Journal Tab',
                purpose: 'Double-entry daybook view showing balanced debit and credit entries for fee transactions.',
                usage: 'Auditors review this tab to verify that cash debits match fee revenue credits.',
                avoid: 'All ledger entries must balance; discrepancies indicate posting errors.'
            },
            {
                element: '[data-tour="reports-tab-rollup"], #tab-rollup-btn',
                activateTab: '[data-tour="reports-tab-rollup"], #tab-rollup-btn',
                title: 'Executive Cross-Module Rollup Tab',
                purpose: 'Combines Fee Revenue, Vendor Outflows, Staff Salaries, and Cashbook Balances.',
                usage: 'Review net operational margins and overall campus financial stability at high level.',
                avoid: 'Review this tab weekly with the Principal to ensure positive operating cashflow.'
            },
            {
                element: '#tab-rollup .badge, #tab-rollup .card',
                title: 'Posting Check Audit Indicator',
                purpose: 'Verifies that all operational bills, fee receipts, and payroll runs are posted to Daybook.',
                usage: 'If the badge indicates unposted entries, click the auto-post button to sync vouchers.',
                avoid: 'Do not finalize financial periods while unposted transaction warnings exist.'
            }
        ],

        // ==========================================
        // 4. Expense Management (/expense-management)
        // ==========================================
        'expense_management': [
            {
                element: '.sa-page-header-main, .sa-page-header h1, .sa-page-header h4, .page-header h1, .page-header h4',
                title: 'Expense & Procurement Manager',
                purpose: 'Tracks institutional expenditures, multi-item supplier bills, and vendor records.',
                usage: 'Enter utility bills, lab supply purchases, and process vendor approval workflows.',
                avoid: 'Do not pay supplier invoices without attaching verified itemized receipts.'
            },
            {
                element: '[data-tour="expense-btn-record"], button[data-fees-action="open-expense-modal"]',
                title: 'Record Expense Button',
                purpose: 'Opens the multi-item procurement bill builder to enter a new supplier invoice.',
                usage: 'Click to record bills with item descriptions, quantities, and unit prices.',
                avoid: 'The line item sum must match the bill total exactly or saving will be blocked.'
            },
            {
                element: '[data-tour="expense-btn-vendor"], button[data-fees-action="open-vendor-modal"]',
                title: 'Add Vendor Button',
                purpose: 'Registers a new external commercial vendor, contractor, or equipment supplier.',
                usage: 'Enter company name, NTN tax ID, representative contact details, and payment terms.',
                avoid: 'Check if the vendor already exists in the catalog before adding a duplicate.'
            },
            {
                element: '[data-tour="expense-btn-export"], a[title="Download Expense Report CSV"], .sa-module-page .btn-outline-secondary',
                title: 'Export Expenses CSV',
                purpose: 'Downloads filtered expenditure transactions in certified spreadsheet format.',
                usage: 'Click to export itemized purchasing registers for monthly financial audits.',
                avoid: 'Do not edit exported spreadsheets outside the system for official tax submissions.'
            },
            {
                element: '[data-tour="expense-warning-pending"], .pending-warning-card',
                title: 'Pending Approvals Warning Banner',
                purpose: 'Alerts administrators when submitted expense bills are awaiting approval authorization.',
                usage: 'Supervisors must review and approve pending bills before cashiers can disburse funds.',
                avoid: 'Pending amounts are excluded from finalized expenditures until approved.'
            },
            {
                element: '[data-tour="expense-tabs"], .expense-nav-tabs',
                title: 'Expense Tracker vs Vendor Directory',
                purpose: 'Toggles between active institutional purchase bills and the registered vendor directory.',
                usage: 'Click Vendors & Suppliers to add contractors or update tax details.',
                avoid: 'Do not create duplicate vendor entries for the same commercial supplier.'
            },
            {
                element: '[data-tour="expense-filter-bar"], #expenseFilterForm',
                title: 'Period & Category Filtering Bar',
                purpose: 'Quickly filters expenditure records by preset dates (This Month, Year) or Category.',
                usage: 'Filter by Utilities to audit electricity, gas, and internet disbursements.',
                avoid: 'Remember to click Reset if expected bills appear missing from the register.'
            },
            {
                element: '[data-tour="expense-kpi-total"], .stat-card.expense-report-card:nth-child(1), .expense-kpi-danger',
                title: 'Total Expenditures Outflow',
                purpose: 'Total finalized operating money spent across all approved and paid institutional bills.',
                usage: 'Compare total expenditures against monthly budget allocations to avoid cost overruns.',
                avoid: 'Draft and rejected bills are excluded from this finalized spending figure.'
            },
            {
                element: '[data-tour="expense-kpi-avg"], .expense-kpi-primary',
                title: 'Average Bill Value',
                purpose: 'Statistical average expenditure per approved transaction in the selected period.',
                usage: 'Monitor average procurement size to detect shifts in purchasing patterns.',
                avoid: 'Extreme one-off capital purchases (e.g. lab machinery) will skew this metric.'
            },
            {
                element: '[data-tour="expense-kpi-highest"], .expense-kpi-warning',
                title: 'Peak Outflow Record',
                purpose: 'Identifies the single largest financial disbursement recorded within the selected period.',
                usage: 'Inspect peak expenditures to ensure large disbursements had proper executive approval.',
                avoid: 'All major outflows should have verified tender documents and receipts attached.'
            },
            {
                element: '[data-tour="expense-chart-category"], .expense-category-scroll, .expense-cat-progress',
                title: 'Category Spending Allocations',
                purpose: 'Visual progress bars showing percentage distribution across Utilities, Rent, and Supplies.',
                usage: 'Review category allocations to ensure academic resources receive appropriate funding.',
                avoid: 'If General category exceeds 20%, re-categorize bills into descriptive heads.'
            },
            {
                element: '.expense-top-table',
                title: 'Highest Institutional Outflows Table',
                purpose: 'Lists the top 5 largest expenditure transactions recorded in the current period.',
                usage: 'Auditors quickly inspect major disbursements directly from this summary table.',
                avoid: 'Ensure every top disbursement has a corresponding Daybook voucher posted.'
            },
            {
                element: '[data-tour="expense-table"], #tab-pane-expenses table, #tab-pane-expenses .table-responsive',
                title: 'Expenses Ledger Register',
                purpose: 'Main table listing bill numbers, titles, vendors, expense dates, amounts, and statuses.',
                usage: 'Review line items, track payment clearance, or initiate voucher posting.',
                avoid: 'Do not pay supplier invoices before goods have been received and verified.'
            },
            {
                element: '#tab-pane-expenses .badge',
                title: 'Status Lifecycle Badges',
                purpose: 'Color-coded stages: Draft (gray), Submitted (blue), Approved (warning), and Paid (green).',
                usage: 'Track each procurement invoice from initial quote to final cashier disbursement.',
                avoid: 'Only bills in Approved status can be disbursed and paid by the cashier.'
            },
            {
                element: '#tab-pane-expenses .btn-sm',
                title: 'Bill Actions Menu',
                purpose: 'Row actions: View Line Items, Authorize Approval, Mark as Paid, and Post to Daybook.',
                usage: 'Supervisors click Approve; cashiers click Mark as Paid after handing over funds.',
                avoid: 'Once marked as Paid and posted to Daybook, a bill cannot be edited or deleted.'
            },
            {
                element: '[data-tour="expense-tab-vendors"], #tab-vendors-btn',
                activateTab: '[data-tour="expense-tab-vendors"], #tab-vendors-btn',
                title: 'Vendors & Suppliers Catalog Tab',
                purpose: 'Master directory of all registered commercial suppliers, contractors, and merchants.',
                usage: 'Click to maintain phone numbers, bank account IBANs, and corporate tax credentials.',
                avoid: 'Vendors with past transaction history cannot be deleted; they will be soft-deactivated.'
            },
            {
                element: '[data-tour="expense-vendors-table"], #tab-pane-vendors table, #tab-pane-vendors .table-responsive',
                title: 'Vendor Master Directory',
                purpose: 'Lists company names, contact persons, phone numbers, and NTN tax identifiers.',
                usage: 'Keep supplier payment terms and representative contact details updated here.',
                avoid: 'Ensure vendor tax status is verified before releasing large commercial payments.'
            },
            {
                element: '[data-tour="expense-modal-record"], #expenseModal',
                openModal: '[data-tour="expense-modal-record"], #expenseModal',
                title: 'Record Expense & Bill Modal',
                purpose: 'Standardized purchasing form for logging multi-item supplier bills with tax and receipts.',
                usage: 'Fill in bill details and add item lines to calculate exact disbursement totals.',
                avoid: 'Do not click Save without attaching or filing the physical receipt in the accounts office.'
            },
            {
                element: '[data-tour="expense-input-title"], #expenseTitleInput',
                title: 'Bill Title & Description Field',
                purpose: 'Descriptive title summarizing the institutional purpose of the purchase.',
                usage: 'Enter clear descriptions like "Annual Science Lab Glassware Replenishment".',
                avoid: 'Avoid generic single-word titles like "Items" or "Purchase".'
            },
            {
                element: '[data-tour="expense-select-vendor"], #expenseVendorSelect',
                title: 'Supplier Selection Dropdown',
                purpose: 'Associates the bill with a verified vendor from your registered supplier catalog.',
                usage: 'Select the registered supplier, or leave as None for minor direct internal expenses.',
                avoid: 'Always link commercial purchases to vendors for accurate annual vendor tax reporting.'
            },
            {
                element: '[data-tour="expense-select-category"], #expenseCategorySelect',
                title: 'Expense Category Selector',
                purpose: 'Assigns the disbursement to the correct institutional accounting expenditure head.',
                usage: 'Select Utilities, Maintenance, Office Supplies, or Rent.',
                avoid: 'Categorize accurately to ensure accurate annual expenditure balance sheets.'
            },
            {
                element: '#expensePaymentMethodSelect',
                title: 'Cash (CPV) vs Bank (BPV) Selection',
                purpose: 'Determines whether disbursement draws from physical cashier safe or campus bank account.',
                usage: 'Select Cash for safe cash payouts, or Bank Transfer / Cheque for banking payments.',
                avoid: 'Ensure sufficient cash resides in safe before authorizing cash disbursements.'
            },
            {
                element: '[data-tour="expense-modal-record-close"], #expenseModal .btn-close',
                title: 'Close Modal Without Saving',
                purpose: 'Safely dismisses the expense recording dialog without submitting any record or mutating financial data.',
                usage: 'Click whenever bill details need re-checking with the supplier before logging.',
                avoid: 'Dismissing the modal resets inputs to prevent accidental draft saves.'
            }
        ],

        // ==========================================
        // 5. Staff Payroll & EOBI (/payroll)
        // ==========================================
        'payroll': [
            {
                element: '.sa-page-header-main, .sa-page-header h1, .sa-page-header h4, .page-header h1, .page-header h4',
                title: 'Staff Payroll & Compliance Hub',
                purpose: 'Comprehensive compensation engine managing salary allocations, statutory EOBI, and taxes.',
                usage: 'Compile monthly salary sheets, manage staff structures, and export bank advice registers.',
                avoid: 'Do not finalize payroll until all monthly unpaid leaves have been logged in the system.'
            },
            {
                element: '[data-tour="payroll-btn-run"], button[data-bs-target="#compilePayrollModal"]',
                title: 'Run Monthly Payroll Button',
                purpose: 'Launches the monthly payroll compilation wizard for all active campus staff.',
                usage: 'Click around the 28th of each month to compute gross salaries and net disbursements.',
                avoid: 'Finalizing locks the payroll run permanently. Review all draft columns carefully.'
            },
            {
                element: '[data-tour="payroll-kpi-net"], .payroll-card:nth-child(1)',
                title: 'Net Disbursed Salary Volume',
                purpose: 'Total net salary payout volume across all configured teaching and administrative staff.',
                usage: 'Verify this net total against your campus bank account balance before issuing cheques.',
                avoid: 'Ensure payroll account has sufficient liquid funds to honor total net disbursements.'
            },
            {
                element: '[data-tour="payroll-kpi-staff"], .payroll-card:nth-child(2)',
                title: 'Active Staff Profiles Count',
                purpose: 'Shows number of staff members configured with active monthly salary structures.',
                usage: 'Confirm that all newly hired faculty members appear in this configured count.',
                avoid: 'Staff without salary structures cannot be compiled into monthly payroll drafts.'
            },
            {
                element: '[data-tour="payroll-kpi-eobi"], .payroll-card:nth-child(3)',
                title: 'Monthly EOBI Remittance',
                purpose: 'Combined statutory EOBI pension fund contribution (5% Employer + 1% Employee).',
                usage: 'Prepare the monthly institutional EOBI challan based on this verified amount.',
                avoid: 'Failure to deposit statutory contributions by the 15th may attract late surcharges.'
            },
            {
                element: '[data-tour="payroll-kpi-wage"], .payroll-card:nth-child(4)',
                title: 'Statutory Minimum Wage Benchmark',
                purpose: 'Monitors institutional compliance against the government gazetted minimum wage floor.',
                usage: 'Ensure all entry-level support staff meet or exceed the official statutory benchmark.',
                avoid: 'Setting base compensation below statutory minimum wage is legally prohibited.'
            },
            {
                element: '[data-tour="payroll-tabs"], #payrollTabs',
                title: 'Payroll Operations Tabs',
                purpose: 'Organizes Monthly Runs, Salary Structures, Staff Loans, Bank Lists, and Returns.',
                usage: 'Navigate systematically through each phase of monthly compensation processing.',
                avoid: 'Do not alter salary structures while a monthly draft compilation is in progress.'
            },
            {
                element: '[data-tour="payroll-tab-runs"], [data-payroll-tab="runs"]',
                activateTab: '[data-tour="payroll-tab-runs"], [data-payroll-tab="runs"]',
                title: 'Monthly Compilation Runs Tab',
                purpose: 'Historical archive and active draft register of all monthly payroll compilation cycles.',
                usage: 'Review draft calculations, approve monthly registers, and download summary reports.',
                avoid: 'Always inspect the draft calculation before clicking the Lock/Finalize button.'
            },
            {
                element: '[data-tour="payroll-btn-adjustments"], #btnOpenMonthAdjustmentsModal',
                title: 'Monthly Leave & Adjustment Log',
                purpose: 'Logs unpaid leaves, overtime bonuses, and special allowances for the active month.',
                usage: 'Enter pro-rata joining days or unpaid leave counts before running compilation.',
                avoid: 'Leave adjustments must be saved before compiling the monthly payroll draft.'
            },
            {
                element: '[data-tour="payroll-btn-export"], #btnExportPayroll',
                title: 'Export Salary Register',
                purpose: 'Downloads full payroll registers in spreadsheet format with all deduction columns.',
                usage: 'Save official payroll sheets for institutional accounting archives and auditors.',
                avoid: 'Do not modify exported figures outside the system for official auditing.'
            },
            {
                element: '[data-tour="payroll-runs-table"], .payroll-runs-table',
                title: 'Compiled Monthly Cycles Table',
                purpose: 'Chronological table showing Gross, Deductions, Net Payable, EOBI, and Status per cycle.',
                usage: 'Click into any cycle to inspect staff pay-slips, tax withholdings, and loan repayments.',
                avoid: 'Cycles marked Draft are editable; cycles marked Finalized are permanently locked.'
            },
            {
                element: '[data-tour="payroll-run-actions"], .payroll-run-actions-cell, .payroll-action-menu-btn',
                title: 'Run Actions Menu',
                purpose: 'Access cycle actions: Lock & Finalize, Print Staff Pay-slips, and Post to Daybook.',
                usage: 'After principal signs the draft, finalize the run and post the salary voucher to Daybook.',
                avoid: 'Once finalized, a payroll run cannot be unfinalized or edited.'
            },
            {
                element: '[data-tour="payroll-tab-structures"], [data-payroll-tab="structures"]',
                activateTab: '[data-tour="payroll-tab-structures"], [data-payroll-tab="structures"]',
                title: 'Salary Structures Tab',
                purpose: 'Defines individual base compensation, allowances, and statutory deduction flags per employee.',
                usage: 'Set up each staff member compensation package upon onboarding or annual increment.',
                avoid: 'Do not change an employee structure midway through an unfinalized payroll draft.'
            },
            {
                element: '[data-tour="payroll-struct-card"], #tab-structures .table, #tab-structures .payroll-card',
                title: 'Standard Salary Breakdown Engine',
                purpose: 'Automatically allocates Gross Salary into Basic, House Rent, Medical, and utility allowances.',
                usage: 'Ensures tax-efficient compensation structures aligned with statutory labor standards.',
                avoid: 'Manual overrides must still preserve compliant base salary ratios.'
            },
            {
                element: '[data-tour="payroll-tab-loans"], [data-payroll-tab="loans"]',
                activateTab: '[data-tour="payroll-tab-loans"], [data-payroll-tab="loans"]',
                title: 'Staff Loans & Advances Tab',
                purpose: 'Manages employee advances and tracks automated monthly salary recovery installments.',
                usage: 'Log staff emergency loans; monthly deduction will auto-deduct during payroll runs.',
                avoid: 'Do not set monthly loan installment higher than 30% of employee take-home pay.'
            },
            {
                element: '[data-tour="payroll-tab-bank"], [data-payroll-tab="bank"]',
                activateTab: '[data-tour="payroll-tab-bank"], [data-payroll-tab="bank"]',
                title: 'Bank Transfer Schedule Tab',
                purpose: 'Generates bank advice letters and commercial bank CSV account disbursement schedules.',
                usage: 'Upload this schedule to the corporate banking portal for automatic direct deposits.',
                avoid: 'Verify employee bank account numbers before transmitting the transfer schedule.'
            },
            {
                element: '[data-tour="payroll-tab-eobi"], [data-payroll-tab="eobi"]',
                activateTab: '[data-tour="payroll-tab-eobi"], [data-payroll-tab="eobi"]',
                title: 'EOBI Statutory Contributions Tab',
                purpose: 'Audits employee pension numbers and exact 5% employer + 1% employee contribution totals.',
                usage: 'Reconcile with monthly institutional pension submission schedules.',
                avoid: 'Do not exclude eligible confirmed staff from statutory pension schedules.'
            },
            {
                element: '[data-tour="payroll-tab-reports"], [data-payroll-tab="reports"]',
                activateTab: '[data-tour="payroll-tab-reports"], [data-payroll-tab="reports"]',
                title: 'Statutory Remittance Reports Tab',
                purpose: 'Provides monthly and annual reports for income tax withholding and provincial levies.',
                usage: 'Print official remittance reports for institutional tax consultants and auditors.',
                avoid: 'Verify that reported figures match deposited bank challans exactly.'
            },
            {
                element: '[data-tour="payroll-tab-annual"], [data-payroll-tab="annual"]',
                activateTab: '[data-tour="payroll-tab-annual"], [data-payroll-tab="annual"]',
                title: 'Annual Progression & Tax Certificates Tab',
                purpose: '12-month calendar progression matrices and official Section 149 Annual Tax Certificates.',
                usage: 'Print individual income tax withholding certificates for staff members at tax year-end.',
                avoid: 'Draft runs are excluded from annual returns to prevent distortions.'
            },
            {
                element: '[data-tour="payroll-modal-compile"], #compilePayrollModal',
                openModal: '[data-tour="payroll-modal-compile"], #compilePayrollModal',
                title: 'Monthly Payroll Wizard Modal',
                purpose: 'Compilation dialog to select billing month and execute compensation calculations.',
                usage: 'Select the month and year, then click Compile Draft to inspect calculations.',
                avoid: 'Do not confirm compilation until all staff leave adjustments are logged.'
            },
            {
                element: '[data-tour="payroll-modal-compile-close"], #compilePayrollModal .btn-close',
                title: 'Close Modal Without Running',
                purpose: 'Safely exits the compilation wizard without triggering any payroll compilation or calculation.',
                usage: 'Click whenever adjustments or staff structures need review before compiling.',
                avoid: 'Closing the wizard preserves existing payroll state without any changes.'
            }
        ],

        // ==========================================
        // 6. Accounting Daybook (/daybook)
        // ==========================================
        'daybook': [
            {
                element: '.sa-page-header-main, .sa-page-header h1, .sa-page-header h4, .page-header h1, .page-header h4',
                title: 'Accounting Daybook & Accounts Ledger',
                purpose: 'The central double-entry financial diary recording all institutional money movements.',
                usage: 'View daily transaction journals, cashbooks, bankbooks, and chart of accounts.',
                avoid: 'Never create duplicate manual vouchers for auto-posted fee or payroll entries.'
            },
            {
                element: '[data-tour="daybook-btn-post"], button[data-bs-target="#postVoucherModal"]',
                title: 'Post Manual Voucher Button',
                purpose: 'Opens the double-entry voucher dialog for manual transactions, adjustments, or transfers.',
                usage: 'Select voucher type (Cash Receipt, Payment, Bank Transfer, Journal) and enter lines.',
                avoid: 'Every voucher must balance: Total Debits must equal Total Credits exactly.'
            },
            {
                element: '[data-tour="daybook-kpi-cash"], #metricCashClosing',
                title: 'Cash in Hand Closing Safe Balance',
                purpose: 'The verified physical cash balance residing in the campus cashier safe.',
                usage: 'Compare this closing balance against physical cash counted in the safe at day-end.',
                avoid: 'Do not keep excessive cash on campus; deposit surplus into the bank account.'
            },
            {
                element: '[data-tour="daybook-kpi-bank"], #metricBankClosing',
                title: 'Total Bank Accounts Cleared Balance',
                purpose: 'The combined ledger balance of all operational institutional bank accounts.',
                usage: 'Reconcile this with your bank statement to ensure all charges and deposits match.',
                avoid: 'Unrecorded bank charges will cause variance between bank statements and ledger.'
            },
            {
                element: '[data-tour="daybook-kpi-accounts"], .daybook-card:nth-child(3)',
                title: 'Active Chart of Accounts',
                purpose: 'Total number of configured asset, liability, equity, income, and expense accounts.',
                usage: 'Maintain a clean account hierarchy to ensure accurate balance sheets.',
                avoid: 'Do not create separate accounts for minor items; group under descriptive heads.'
            },
            {
                element: '[data-tour="daybook-kpi-types"], .daybook-card:nth-child(4)',
                title: 'Voucher Types Configured',
                purpose: 'Shows active transaction sequences: Cash Receipt (CRV), Payment (CPV), Bank Receipt (BRV), etc.',
                usage: 'Each voucher type maintains an independent sequential audit numbering sequence.',
                avoid: 'Do not alter voucher prefixes midway through an active fiscal year.'
            },
            {
                element: '[data-tour="daybook-tabs"], #daybookTabs',
                title: 'Accounting Registers Tabs',
                purpose: 'Toggles between Daily Daybook, Posted Vouchers, Chart of Accounts, and Types.',
                usage: 'Explore your account hierarchy or review historical vouchers.',
                avoid: 'Do not delete an active account head that contains historical ledger entries.'
            },
            {
                element: '[data-tour="daybook-tab-journal"], #tab-daybook-btn',
                activateTab: '[data-tour="daybook-tab-journal"], #tab-daybook-btn',
                title: 'Daily Daybook Journal Tab',
                purpose: 'Daily operational diary summarizing opening funds, daily receipts, payments, and closing balances.',
                usage: 'Review at the end of each business day to reconcile cash and bank receipts.',
                avoid: 'Never close the daily cashier desk until the closing balance matches cash counted.'
            },
            {
                element: '[data-tour="daybook-date-filter"], #daybookDateInput',
                title: 'Reconciliation Date Selector',
                purpose: 'Filters all daily cashbook and bankbook totals to the selected business date.',
                usage: 'Select past dates to audit historical daily cash sheets and transactions.',
                avoid: 'Remember to reset back to Today when recording current daily transactions.'
            },
            {
                element: '[data-tour="daybook-today-shortcut"], #btnTodayShortcut',
                title: 'Today Date Shortcut',
                purpose: 'Instantly resets the Daybook filter to today business date with a single click.',
                usage: 'Use this quick shortcut when returning from auditing past daybook records.',
                avoid: 'No need to manually pick today date from the date calendar.'
            },
            {
                element: '[data-tour="daybook-cashbook-summary"], #dispCashOpening, .col-lg-6:first-child',
                title: 'Cashbook Receipts & Outflows Summary',
                purpose: 'Detailed cash summary: Opening Cash + Cash Receipts - Cash Payments = Closing Cash.',
                usage: 'Audit counter cash intake from student fees and disbursements for office supplies.',
                avoid: 'Closing cash cannot be negative; negative cash indicates unrecorded receipts.'
            },
            {
                element: '[data-tour="daybook-bankbook-summary"], #dispBankOpening, .col-lg-6:last-child',
                title: 'Bankbook Receipts & Payments Summary',
                purpose: 'Detailed bank summary: Opening Bank + Bank Deposits - Bank Outflows = Closing Bank.',
                usage: 'Compare this closing bank total against your online commercial bank account statement.',
                avoid: 'Reconcile bank charges and interest credits regularly to keep balances in sync.'
            },
            {
                element: '#pane-daybook .table, #pane-daybook .table-responsive',
                title: 'Daily Vouchers Journal Table',
                purpose: 'Chronological register of every voucher created or auto-posted on the selected date.',
                usage: 'Click any voucher row to inspect balanced debit/credit lines and audit descriptions.',
                avoid: 'Do not delete auto-posted fee vouchers directly; void the payment receipt instead.'
            },
            {
                element: '[data-tour="daybook-tab-vouchers"], #tab-vouchers-btn',
                activateTab: '[data-tour="daybook-tab-vouchers"], #tab-vouchers-btn',
                title: 'Posted Vouchers Archive Tab',
                purpose: 'Historical master archive of all finalized financial vouchers across the institute.',
                usage: 'Search past vouchers by number, date, account code, or narration keyword.',
                avoid: 'Finalized vouchers cannot be modified; post a reversing adjustment voucher instead.'
            },
            {
                element: '[data-tour="daybook-tab-accounts"], #tab-accounts-btn',
                activateTab: '[data-tour="daybook-tab-accounts"], #tab-accounts-btn',
                title: 'Chart of Accounts Tab',
                purpose: 'Organized accounting hierarchy categorizing Assets, Liabilities, Income, and Expenses.',
                usage: 'Add new account heads or review opening balances for the fiscal year.',
                avoid: 'Do not create duplicate account heads for existing expense categories.'
            },
            {
                element: '[data-tour="daybook-tab-types"], #tab-types-btn',
                activateTab: '[data-tour="daybook-tab-types"], #tab-types-btn',
                title: 'Voucher Types Configuration Tab',
                purpose: 'Defines voucher prefix rules, numbering patterns, and cash/bankbook associations.',
                usage: 'Configure whether a voucher type affects cashbook, bankbook, or journal only.',
                avoid: 'Do not disable default system voucher types (CRV, CPV, BRV, BPV, JV).'
            },
            {
                element: '[data-tour="daybook-tab-mappings"], #tab-mappings-btn',
                activateTab: '[data-tour="daybook-tab-mappings"], #tab-mappings-btn',
                title: 'Automated Posting Rules Tab',
                purpose: 'Links operational events (Fee Collection, Vendor Bill, Payroll) to default accounts.',
                usage: 'Ensure fee collections auto-post to Student Fee Revenue and Cash/Bank accounts.',
                avoid: 'Keep automated account mappings valid to prevent unposted transaction warnings.'
            },
            {
                element: '[data-tour="daybook-modal-post"], #postVoucherModal',
                openModal: '[data-tour="daybook-modal-post"], #postVoucherModal',
                title: 'Post Transaction Voucher Modal',
                purpose: 'Double-entry voucher builder for manual receipts, payments, and journal adjustments.',
                usage: 'Select voucher type, enter date, add account lines, and ensure debits equal credits.',
                avoid: 'Vouchers cannot be saved if Total Debits do not equal Total Credits exactly.'
            },
            {
                element: '[data-tour="daybook-post-type"], #voucherTypeSelect',
                title: 'Voucher Sequence Selector',
                purpose: 'Chooses transaction sequence: Cash Receipt, Cash Payment, Bank Receipt, Bank Payment, or JV.',
                usage: 'Select the appropriate voucher type based on whether cash or bank accounts are moved.',
                avoid: 'Use Journal Voucher (JV) only for non-cash adjustment entries.'
            },
            {
                element: '[data-tour="daybook-post-date"], #voucherDate',
                title: 'Transaction Accounting Date',
                purpose: 'The official effective business date for this financial entry in the accounts ledger.',
                usage: 'Enter the actual date the money moved or transaction occurred.',
                avoid: 'Posting transactions to closed fiscal periods may cause audit discrepancies.'
            },
            {
                element: '[data-tour="daybook-modal-post-close"], #postVoucherModal .btn-close',
                title: 'Close Voucher Modal Safely',
                purpose: 'Safely closes the voucher creation dialog without saving or altering ledger entries.',
                usage: 'Click whenever you are done inspecting voucher parameters or cancel manual entry.',
                avoid: 'Exiting the dialog discards unposted voucher draft lines safely.'
            }
        ],

        // ==========================================
        // 7. Finance Settings (/finance-settings)
        // ==========================================
        'finance_settings': [
            {
                element: '.sa-page-header, .page-header',
                title: 'Finance Settings & Policy Hub',
                purpose: 'Central policy configuration engine for institutional banking, challans, and payroll rules.',
                usage: 'Set up bank accounts, customize challan templates, configure late fines, and set tax rules.',
                avoid: 'Consult institutional leadership before altering statutory tax or deduction parameters.'
            },
            {
                element: '#financeSettingsTabs',
                title: 'Settings Policy Areas Tabs',
                purpose: 'Organizes settings into Banking, Challan Print, Salary Rules, Tax, EOBI, and Import.',
                usage: 'Click any category tab to view and modify institutional financial parameters.',
                avoid: 'Remember to click Save Settings inside each tab after updating policy fields.'
            },
            {
                element: '[data-tab-name="voucher_bank"]',
                activateTab: '[data-tab-name="voucher_bank"]',
                title: 'Voucher & Banking Setup Tab',
                purpose: 'Maintains institutional bank account details, branch names, and account numbers.',
                usage: 'Configure the primary fee collection bank account printed on student challans.',
                avoid: 'Double-check account numbers and IBANs carefully to prevent misdirected deposits.'
            },
            {
                element: '#tab-voucher-bank .card:first-child, #tab-voucher-bank table',
                title: 'Campus Bank Accounts Register',
                purpose: 'Lists all authorized institutional bank accounts used for collections and payouts.',
                usage: 'Keep account titles, branch codes, and current ledger balances updated.',
                avoid: 'Deactivate closed bank accounts so cashiers do not select them by mistake.'
            },
            {
                element: '[data-tab-name="challan_print"]',
                activateTab: '[data-tab-name="challan_print"]',
                title: 'Challan & Printing Rules Tab',
                purpose: 'Configures 3-part bank challan print templates, copy headers, and late fee policies.',
                usage: 'Customize copy titles (Student Copy, Bank Copy, Institute Copy) and bank instructions.',
                avoid: 'Ensure bank payment instructions match the commercial bank terms exactly.'
            },
            {
                element: '#tab-challan-print input[name*="copy"], #tab-challan-print .form-control',
                title: 'Challan Copies Customization',
                purpose: 'Labels for each segment of the standard 3-part student fee challan.',
                usage: 'Verify that standard titles (Student Copy, Bank Copy, Accounts Copy) are maintained.',
                avoid: 'Do not remove copy labels; banks require designated copies for processing.'
            },
            {
                element: '#tab-challan-print .card:last-child',
                title: 'Late Fee Calculation Slabs & Grace Period',
                purpose: 'Sets the grace period (e.g. 10 days) and fixed or per-day late fine amounts.',
                usage: 'Adjust late fine amounts applied when students pay after the due date.',
                avoid: 'Setting excessive late fines without notice may cause student disputes.'
            },
            {
                element: '[data-tab-name="salary_policy"]',
                activateTab: '[data-tab-name="salary_policy"]',
                title: 'Salary & Deductions Policy Tab',
                purpose: 'Defines monthly compensation rules: working day divisors, leave allowances, and rates.',
                usage: 'Configure how excess staff leaves and mid-month pro-rations are computed.',
                avoid: 'Changing the divisor midway through a school year affects historical consistency.'
            },
            {
                element: '#tab-salary-policy input[name="salary_day_divisor"], #tab-salary-policy .card:first-child',
                title: 'Monthly Salary Day Divisor',
                purpose: 'The standard divisor (default: 30 days) used to compute per-day salary for leave deductions.',
                usage: 'Keep set to 30 days in accordance with standard labor compensation conventions.',
                avoid: 'Do not change to 22 or 26 days without updating employee contract terms.'
            },
            {
                element: '#tab-salary-policy input[name="paid_leaves_per_month"], #tab-salary-policy .form-check',
                title: 'Staff Leave Entitlement & Deduction Mode',
                purpose: 'Monthly paid leave allowance per employee before salary deductions take effect.',
                usage: 'Set monthly entitlement (e.g. 2 paid leaves); excess leaves trigger pro-rata deductions.',
                avoid: 'Ensure leave policies match the institutional faculty handbook.'
            },
            {
                element: '[data-tab-name="tax_statutory"]',
                activateTab: '[data-tab-name="tax_statutory"]',
                title: 'Statutory Income Tax Tab',
                purpose: 'Configures annual salary tax exemption ceilings and progressive withholding tax slabs.',
                usage: 'Update tax slabs whenever federal fiscal budget amendments are gazetted.',
                avoid: 'Applying outdated tax slabs will result in under-withholding liabilities.'
            },
            {
                element: '#tab-tax-statutory table, #tab-tax-statutory .card',
                title: 'Income Tax Slabs & Annual Exemption Table',
                purpose: 'Progressive tax tiers with minimum thresholds, maximum limits, and percentage rates.',
                usage: 'Verify that Tier 1 reflects the official tax-free annual income ceiling.',
                avoid: 'Do not delete intermediate tax tiers; maintain contiguous salary brackets.'
            },
            {
                element: '[data-tab-name="eobi_policy"]',
                activateTab: '[data-tab-name="eobi_policy"]',
                title: 'EOBI Pension Rules Tab',
                purpose: 'Maintains statutory minimum wage benchmarks and employer/employee contribution rates.',
                usage: 'Update minimum wage amounts whenever statutory labor gazette notices are published.',
                avoid: 'EOBI employer share is mandatory for all eligible confirmed staff.'
            },
            {
                element: '#tab-eobi-policy input[name*="wage"], #tab-eobi-policy .card',
                title: 'Statutory Minimum Wage Rate',
                purpose: 'The statutory wage floor used to compute standard 5% employer and 1% employee contributions.',
                usage: 'Verify that the minimum wage rate matches current official labor department rates.',
                avoid: 'Contributions computed on below-statutory wages will be rejected by the pension fund.'
            },
            {
                element: '[data-tab-name="data_import"]',
                activateTab: '[data-tab-name="data_import"]',
                title: 'Historical Data Import Tab',
                purpose: 'Bulk migration tool to import legacy financial records, past challans, and balances.',
                usage: 'Use during campus onboarding to migrate legacy student billing history.',
                avoid: 'Always verify a small sample batch before uploading complete multi-year archives.'
            },
            {
                element: '#tab-data-import a[href*="download_csv_template"], #tab-data-import .btn-outline-primary',
                title: 'Download Excel CSV Template',
                purpose: 'Provides the exact formatted spreadsheet template required for successful data import.',
                usage: 'Download this template and copy your legacy records into its designated columns.',
                avoid: 'Do not rename or rearrange columns in the CSV template; column order is strict.'
            },
            {
                element: '#tab-data-import input[type="file"], #tab-data-import .border-dashed',
                title: 'Historical Data File Uploader',
                purpose: 'Upload area to select and import verified historical financial spreadsheets.',
                usage: 'Select your populated CSV file and click Import Historical Records to process.',
                avoid: 'Verify that student roll numbers match existing enrolled students before importing.'
            }
        ],

        // ==========================================
        // 8. Finance Help & Guide (/finance-help)
        // ==========================================
        'finance_help': [
            {
                element: '.sa-page-header-main, .sa-page-header, .page-header',
                title: 'Finance Help & Operations Guide',
                purpose: 'Step-by-step training manual, operational routines, and troubleshooting reference for staff.',
                usage: 'Review daily cashier workflows, verify role boundaries, and print reference manuals.',
                avoid: 'Share this guide with new cashiers and clerks during their onboarding week.'
            },
            {
                element: '[data-tour="help-banner"], .fh-banner-card',
                title: 'Operations Manual & SOP Overview',
                purpose: 'Executive orientation explaining campus finance workflows, desk boundaries, and compliance rules.',
                usage: 'Review daily cashier routines, verify approval thresholds, and train incoming finance staff.',
                avoid: 'Never disburse institutional funds without authorized approval signatures.'
            },
            {
                element: '[data-tour="help-search"], #fhSearchInput, [data-tour="fh-search"]',
                title: 'Instant Keyword Search',
                purpose: 'Searches all training modules and automatically expands matching instructions.',
                usage: 'Type keywords like "challan", "eobi", "vendor", or "reconciliation" for instant answers.',
                avoid: 'Use simple single-word search terms for the most accurate training results.'
            },
            {
                element: '[data-tour="help-quick-nav"], .fh-category-pills, [data-tour="fh-categories"]',
                title: 'Topic Category Filter Pills',
                purpose: 'Quickly filters training topics by domain: Fee Collection, Invoices, Expenses, Payroll.',
                usage: 'Click any category pill to focus solely on instructions relevant to your specific desk.',
                avoid: 'Click All Topics when you want to view the full operational manual again.'
            },
            {
                element: '[data-tour="help-roles-grid"], #sec-roles, [data-tour="fh-roles"]',
                title: 'Finance Staff Role Matrix',
                purpose: 'Clearly defines operational boundaries for Cashiers, Clerks, Accountants, and Principals.',
                usage: 'Consult this matrix to see which desk is authorized to handle each financial task.',
                avoid: 'Cashiers focus on counter payments; accountants handle ledger reconciliations.'
            },
            {
                element: '[data-tour="help-accordion"], #financeHelpAccordion, [data-tour="fh-accordion"]',
                title: 'Training Modules Accordion',
                purpose: 'Thirteen interactive training sections covering all daily, weekly, and monthly procedures.',
                usage: 'Click any topic header to view numbered instructions, tips, and common mistakes.',
                avoid: 'Do not skip the "Before You Save" checks when recording payments.'
            },
            {
                element: '[data-bs-target="#collapseDashboard"], #sec-dashboard',
                activateAccordion: '#collapseDashboard',
                title: 'Finance Dashboard & Overview Training',
                purpose: 'Explains total billed metrics, realized cash collection ratios, and revenue trend curves.',
                usage: 'Learn how to interpret dashboard KPI cards and identify seasonal billing patterns.',
                avoid: 'Total Billed is an accounting entitlement, not cash in hand.'
            },
            {
                element: '[data-bs-target="#collapseFees"], #sec-fees',
                activateAccordion: '#collapseFees',
                title: 'Counter Fee Collection Workflow',
                purpose: 'Numbered step-by-step instructions for accepting student cash or bank slips at the counter.',
                usage: 'Follow this exact sequence when recording payments to prevent receipt errors.',
                avoid: 'Always hand over the printed cashier payment receipt to the student immediately.'
            },
            {
                element: '[data-bs-target="#collapseChallan"], #sec-challan',
                activateAccordion: '#collapseChallan',
                title: 'Bank Challan Printing Instructions',
                purpose: 'Explains the 3-part bank challan format (Student Copy, Bank Copy, Institute Copy).',
                usage: 'Guide students on how to deposit fees at authorized commercial bank branches.',
                avoid: 'Do not accept handwritten modifications on printed bank challans.'
            },
            {
                element: '[data-bs-target="#collapseBankScroll"], #sec-bank-scroll',
                activateAccordion: '#collapseBankScroll',
                title: 'Bank Statement Reconciliation Routine',
                purpose: 'Step-by-step protocol for uploading daily bank CSV statements and clearing deposits.',
                usage: 'Perform this clearing routine every morning as soon as bank statements arrive.',
                avoid: 'Investigate any un-reconciled rows immediately with the bank branch.'
            },
            {
                element: '[data-bs-target="#collapseExpenses"], #sec-expenses',
                activateAccordion: '#collapseExpenses',
                title: 'Expense & Supplier Bills Procedure',
                purpose: 'Explains procurement bill entry, line item itemization, and vendor tracking.',
                usage: 'Follow this workflow to enter supplier invoices and attach verified item receipts.',
                avoid: 'Do not pay supplier invoices without obtaining authorized management approval.'
            },
            {
                element: '[data-bs-target="#collapseApprovals"], #sec-approvals',
                activateAccordion: '#collapseApprovals',
                title: 'Bill Approvals & Cashier Disbursement',
                purpose: 'Two-tier verification protocol: Management approval followed by cashier cash/bank payment.',
                usage: 'Never disburse funds until the green Approved status badge is confirmed on screen.',
                avoid: 'Cashiers must never pay unapproved or draft supplier bills.'
            },
            {
                element: '[data-bs-target="#collapsePayroll"], #sec-payroll',
                activateAccordion: '#collapsePayroll',
                title: 'Monthly Staff Salaries & EOBI Engine',
                purpose: 'Details monthly salary draft compilation, allowance allocations, and pension rules.',
                usage: 'Review compensation rules and learn how pro-rata unpaid leaves are deducted.',
                avoid: 'Do not finalize monthly payroll until all leave adjustments are entered.'
            },
            {
                element: '[data-bs-target="#collapseSalarySched"], #sec-salary-sched',
                activateAccordion: '#collapseSalarySched',
                title: 'Salary Bank Advice & Cheque Schedules',
                purpose: 'Generates commercial bank advice letters and branch-ready direct deposit spreadsheets.',
                usage: 'Export bank transfer schedules to process automated staff compensation.',
                avoid: 'Check staff IBAN numbers before dispatching the bank schedule.'
            },
            {
                element: '[data-bs-target="#collapseDaybook"], #sec-daybook',
                activateAccordion: '#collapseDaybook',
                title: 'Accounting Daybook Balancing',
                purpose: 'Explains daily cashbook and bankbook reconciliation against physical safe cash.',
                usage: 'Follow the end-of-day checklist to balance cash in hand before leaving the desk.',
                avoid: 'Never carry forward cash variances to the next day without logging an explanation.'
            },
            {
                element: '[data-bs-target="#collapseReports"], #sec-reports',
                activateAccordion: '#collapseReports',
                title: 'Audit Reports & Reconciliation Analytics',
                purpose: 'Covers fee collection ledgers, defaulter follow-up rosters, and accounting summaries.',
                usage: 'Generate periodic audits for institutional leadership and governing boards.',
                avoid: 'Do not present un-reconciled preliminary figures as official balance sheets.'
            },
            {
                element: '[data-bs-target="#collapseStatuses"], #sec-statuses',
                activateAccordion: '#collapseStatuses',
                title: 'Transaction Statuses Reference',
                purpose: 'Visual glossary of invoice, bill, and payroll lifecycle stages across the system.',
                usage: 'Understand what Paid, Unpaid, Partial, Draft, Approved, and Posted indicate.',
                avoid: 'Do not confuse Draft (editable) with Finalized (permanently locked) records.'
            },
            {
                element: '[data-bs-target="#collapseChecklists"], #sec-checklists',
                activateAccordion: '#collapseChecklists',
                title: 'Daily & Monthly Routine Checklists',
                purpose: 'Printable daily cashier checklist, weekly audit checklist, and month-end closing steps.',
                usage: 'Print this section and pin it at the cashier counter as a daily operational checklist.',
                avoid: 'Never skip the daily evening cash count check.'
            },
            {
                element: '[data-bs-target="#collapseTroubleshoot"], #sec-troubleshoot',
                activateAccordion: '#collapseTroubleshoot',
                title: 'Troubleshooting & Problem Resolution',
                purpose: 'Quick solutions for common operational issues: duplicate payments, wrong dates, unposted bills.',
                usage: 'Consult this guide first whenever a transaction error occurs before calling IT support.',
                avoid: 'Do not create manual ledger adjustments without following the corrective steps listed here.'
            }
        ]
    };

    /**
     * Start the Guided Tour for the current module
     */
    function startFinanceTour() {
        // Prevent duplicate instances
        if (currentDriverInstance && currentDriverInstance.isActive()) {
            currentDriverInstance.destroy();
            currentDriverInstance = null;
        }

        closeTourArtifacts();

        const DriverConstructor = getDriverConstructor();
        if (!DriverConstructor) {
            console.warn('[Finance Tour] Driver.js library is not available.');
            return;
        }

        const moduleKey = detectCurrentFinanceModule();
        if (!moduleKey || !TOUR_REGISTRY[moduleKey]) {
            showToastMessage('Guided Tour is available on Finance, Invoices, Expenses, Payroll, Daybook, and Settings pages.', 'info');
            return;
        }

        const rawSteps = TOUR_REGISTRY[moduleKey];

        // Resolve steps: keep steps whose elements exist or can be activated via tab/modal
        const validSteps = [];
        for (let i = 0; i < rawSteps.length; i++) {
            const stepDef = rawSteps[i];

            // If step requires tab activation, check if tab exists
            if (stepDef.activateTab) {
                const tabExists = findFirstElement(stepDef.activateTab);
                if (!tabExists) continue;
            }

            // If step requires modal opening, check if modal exists
            if (stepDef.openModal) {
                const modalExists = findFirstElement(stepDef.openModal);
                if (!modalExists) continue;
            }

            // Check if element selector matches anything in DOM
            const elem = findFirstElement(stepDef.element);
            if (!elem && !stepDef.activateTab && !stepDef.openModal) {
                // Skip missing element gracefully
                continue;
            }

            validSteps.push(stepDef);
        }

        if (validSteps.length === 0) {
            showToastMessage('No interactive tour elements found for this page state.', 'info');
            return;
        }

        // Build Driver.js formatted step definitions
        const driverSteps = validSteps.map((stepDef) => {
            return {
                element: findFirstElement(stepDef.element) || stepDef.element,
                onHighlightStarted: (element) => {
                    const targetEl = element || findFirstElement(stepDef.element);

                    // Clean up any lingering active element classes across the DOM
                    document.querySelectorAll('.driver-active-element').forEach(el => {
                        if (el !== targetEl && el !== element) {
                            el.classList.remove('driver-active-element');
                        }
                    });

                    // Activate tab if needed before highlighting
                    if (stepDef.activateTab) {
                        activateTab(stepDef.activateTab);
                    }
                    // Auto-activate containing tab pane if element is currently hidden inside inactive tab
                    if (targetEl) {
                        const pane = targetEl.closest('.tab-pane');
                        if (pane && !pane.classList.contains('active') && !pane.classList.contains('show')) {
                            const paneId = pane.id;
                            if (paneId) {
                                activateTab(`[data-bs-target="#${paneId}"], [href="#${paneId}"], [data-tab-name="${paneId}"]`);
                            }
                        }
                    }
                    // Activate accordion if needed
                    if (stepDef.activateAccordion) {
                        activateAccordion(stepDef.activateAccordion);
                    }
                    // Manage modal lifecycle
                    ensureModalState(targetEl, stepDef.openModal);

                    // Auto-scroll modal body if target is inside an open modal
                    if (targetEl && targetEl.closest && targetEl.closest('.modal')) {
                        const modalBody = targetEl.closest('.modal-body') || targetEl.closest('.modal-content');
                        if (modalBody && typeof targetEl.scrollIntoView === 'function') {
                            try {
                                targetEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                            } catch (e) {}
                        }
                    }

                    // Manage dropdown lifecycle
                    if (stepDef.openDropdown) {
                        openDropdownForStep(stepDef.openDropdown);
                    } else {
                        closeOpenDropdowns();
                    }
                },
                popover: {
                    title: stepDef.title,
                    description: formatPopover(stepDef.purpose, stepDef.usage, stepDef.avoid),
                    side: stepDef.side || 'bottom',
                    align: stepDef.align || 'start'
                }
            };
        });

        // Instantiate Driver.js
        const driverConfig = {
            animate: true,
            allowClose: true,
            showButtons: ['next', 'previous', 'close'],
            overlayOpacity: 0.72,
            stagePadding: 8,
            stageRadius: 8,
            smoothScroll: true,
            showProgress: true,
            progressText: 'Step {{current}} of {{total}}',
            nextBtnText: 'Next &rarr;',
            prevBtnText: '&larr; Previous',
            doneBtnText: 'Finish Tour',
            steps: driverSteps,
            onCloseClick: () => {
                if (currentDriverInstance) {
                    currentDriverInstance.destroy();
                }
            },
            onDestroyed: () => {
                document.querySelectorAll('.driver-active-element').forEach(el => {
                    el.classList.remove('driver-active-element');
                });
                closeTourArtifacts();
                currentDriverInstance = null;
                showToastMessage(`🎉 You completed the ${getModuleFriendlyName(moduleKey)} Tour!`, 'success');
            }
        };

        // Notify user of tour start
        showToastMessage(`Starting ${getModuleFriendlyName(moduleKey)} Guided Tour...`, 'info');

        currentDriverInstance = DriverConstructor(driverConfig);
        currentDriverInstance.drive();

    }

    /**
     * Resolve user-friendly module name for toast guide
     */
    function getModuleFriendlyName(moduleKey) {
        const names = {
            'fees': 'Fee Management & Structures',
            'fee_invoices': 'Invoices & Bank Reconciliation',
            'expense_management': 'Expense Management',
            'payroll': 'Payroll & Salary',
            'daybook': 'Accounting Daybook',
            'fee_reports': 'Finance Reports',
            'finance_settings': 'Finance Settings',
            'finance_help': 'Finance Help'
        };
        return names[moduleKey] || 'Finance';
    }

    /**
     * Non-intrusive interactive Toast Guide prompt for Finance workspaces
     */
    function renderFinanceTourToastGuide() {
        // If a tour is currently active, do not show guide prompt
        if (currentDriverInstance && currentDriverInstance.isActive && currentDriverInstance.isActive()) {
            return;
        }

        const moduleKey = detectCurrentFinanceModule();
        if (!moduleKey || !TOUR_REGISTRY[moduleKey]) {
            const existing = document.getElementById('financeTourGuideToast');
            if (existing) existing.remove();
            return;
        }

        const sessionDismissKey = 'sa_tour_guide_dismissed_' + moduleKey;
        try {
            if (sessionStorage.getItem(sessionDismissKey)) return;
        } catch (e) {}

        const existing = document.getElementById('financeTourGuideToast');
        if (existing) existing.remove();

        const toast = document.createElement('div');
        toast.id = 'financeTourGuideToast';
        toast.className = 'tour-guide-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        const moduleName = getModuleFriendlyName(moduleKey);

        toast.innerHTML = `
            <div class="tour-guide-toast-inner">
                <div class="tour-guide-toast-icon">
                    <i class="fas fa-compass"></i>
                </div>
                <div class="tour-guide-toast-body">
                    <div class="tour-guide-toast-title">
                        <span>${moduleName} Tour</span>
                        <span class="badge rounded-pill bg-primary-subtle text-primary tour-guide-kbd-badge">Alt + G</span>
                    </div>
                    <p class="tour-guide-toast-desc mb-0">Take a quick interactive walkthrough of this workspace.</p>
                </div>
                <div class="tour-guide-toast-actions">
                    <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1 fw-bold tour-guide-start-btn" id="btnStartTourFromToast">
                        <i class="fas fa-play me-1"></i>Start
                    </button>
                    <button type="button" class="btn-close btn-close-white tour-guide-close-btn" id="btnCloseTourGuideToast" aria-label="Dismiss guide"></button>
                </div>
            </div>
        `;

        document.body.appendChild(toast);

        const startBtn = document.getElementById('btnStartTourFromToast');
        if (startBtn) {
            startBtn.addEventListener('click', function() {
                toast.classList.add('tour-guide-hiding');
                setTimeout(() => toast.remove(), 250);
                startFinanceTour();
            });
        }

        const closeBtn = document.getElementById('btnCloseTourGuideToast');
        if (closeBtn) {
            closeBtn.addEventListener('click', function() {
                try {
                    sessionStorage.setItem(sessionDismissKey, '1');
                } catch (e) {}
                toast.classList.add('tour-guide-hiding');
                setTimeout(() => toast.remove(), 250);
            });
        }

        // Auto-dismiss after 12 seconds
        setTimeout(() => {
            if (toast && toast.parentNode && !toast.classList.contains('tour-guide-hiding')) {
                toast.classList.add('tour-guide-hiding');
                setTimeout(() => toast.remove(), 250);
            }
        }, 12000);
    }

    /**
     * Non-intrusive toast notification helper
     */
    function showToastMessage(msg, type = 'info') {
        // Use in-app toast if available
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type === 'success' ? 'success' : 'info');
            return;
        }

        // Fallback minimal floating notification
        const existing = document.getElementById('tourFloatingToast');
        if (existing) existing.remove();

        const toast = document.createElement('div');
        toast.id = 'tourFloatingToast';
        toast.className = 'tour-launch-toast';
        toast.innerHTML = `<i class="fas fa-route text-primary"></i> <span>${msg}</span>`;
        document.body.appendChild(toast);

        setTimeout(() => {
            if (toast && toast.parentNode) {
                toast.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
                toast.style.opacity = '0';
                toast.style.transform = 'translateY(12px)';
                setTimeout(() => toast.remove(), 400);
            }
        }, 3200);
    }

    /**
     * Bind Keyboard Shortcut (ALT + G) globally
     */
    function bindTourShortcut() {
        window.addEventListener('keydown', function (e) {
            // Check for ALT + G (case-insensitive, code 'KeyG' or keyCode 71)
            const isGKey = (e.key === 'g' || e.key === 'G' || e.code === 'KeyG' || e.keyCode === 71);
            if (e.altKey && isGKey && !e.ctrlKey && !e.metaKey) {
                e.preventDefault();
                startFinanceTour();
            }
        }, false);
    }

    // Initialize keyboard listener
    bindTourShortcut();

    // Auto-prompt guide toast on initial page load after short delay
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(renderFinanceTourToastGuide, 1500));
    } else {
        setTimeout(renderFinanceTourToastGuide, 1500);
    }

    // Expose programmatic triggers globally
    window.startFinanceTour = startFinanceTour;
    window.detectCurrentFinanceModule = detectCurrentFinanceModule;
    window.renderFinanceTourToastGuide = renderFinanceTourToastGuide;

})();
