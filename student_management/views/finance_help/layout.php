<?php
/**
 * ScholarAIMS - Finance Help & Training Page Presentation View
 * Beginner-Friendly, Card & Accordion Based, Product-Neutral, No Inline Styles
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

require_once __DIR__ . '/../layout/page_header.php';

// Header Action: Clean header without external/redundant print buttons
$helpHeaderActions = '';

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance Operations &amp; Training Help - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/finance_help.css?v=<?php echo getAssetVersion(); ?>">
    <?php include __DIR__ . '/../layout/direct_entry_tour_head.php'; ?>
</head>
<body class="bg-light">
<?php else: ?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/finance_help.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/vendors/driverjs/driver.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/finance_tour.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page finance-help-page" id="financeHelpContainer" data-tour="help-container">
    <?php
    renderPageHeader([
        'icon'     => 'fas fa-book-reader',
        'title'    => 'Finance Staff Operations & Training Guide',
        'subtitle' => 'Plain-English procedures, step-by-step workflows, and daily checklists for campus staff',
        'actions'  => $helpHeaderActions,
    ]);
    ?>

    <!-- Welcome Banner Card -->
    <div class="fh-banner-card" data-tour="help-banner">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div class="fh-banner-text-wrap">
                <div class="fh-banner-badge">
                    <i class="fas fa-shield-alt me-1.5"></i> Standard Operating Procedures
                </div>
                <h1 class="fh-banner-title text-white">Welcome to the Campus Finance Guide</h1>
                <p class="fh-banner-desc">
                    Plain-English procedures, step-by-step cashier workflows, vendor bill logging, monthly payroll compiles, and general daybook reconciliations. Click any topic below to open instant desk instructions.
                </p>
            </div>
            <div class="fh-banner-meta d-none d-md-flex align-items-center gap-2">
                <div class="fh-stat-pill">
                    <span class="fh-stat-num">13</span>
                    <span class="fh-stat-label">SOP Topics</span>
                </div>
                <div class="fh-stat-pill">
                    <span class="fh-stat-num">5</span>
                    <span class="fh-stat-label">Staff Desks</span>
                </div>
                <button type="button" class="fh-stat-pill fh-stat-tour-btn" id="fhStartTourBtn" title="Launch Interactive Guided Tour (Alt + G)">
                    <i class="fas fa-compass text-warning"></i>
                    <span>Tour <kbd class="fh-kbd">Alt+G</kbd></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Live Search & Accordion Controls Bar -->
    <div class="fh-controls-bar">
        <div class="fh-search-wrap">
            <i class="fas fa-search fh-search-icon"></i>
            <input type="text" id="fhSearchInput" class="fh-search-input" placeholder="Search guide topics, workflows, or terms (e.g. challan, fee collection, EOBI, daybook)..." aria-label="Search Finance Help" data-tour="help-search">
            <button type="button" class="fh-search-clear d-none" id="fhSearchClear" aria-label="Clear Search">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="fh-action-buttons">
            <button type="button" class="fh-btn-toggle" id="fhExpandAll" title="Expand all training accordions">
                <i class="fas fa-angles-down me-1"></i> Expand All
            </button>
            <button type="button" class="fh-btn-toggle" id="fhCollapseAll" title="Collapse all training accordions">
                <i class="fas fa-angles-up me-1"></i> Collapse All
            </button>
        </div>
    </div>

    <!-- Quick Jump Navigation Bar -->
    <div class="fh-quick-nav-container">
        <div class="fh-quick-nav-header">
            <span class="fh-quick-nav-title"><i class="fas fa-bolt text-warning me-1.5"></i> Quick Jump to Topic:</span>
        </div>
        <div class="fh-quick-nav" data-tour="help-quick-nav">
            <a class="fh-nav-chip chip-roles" data-target="sec-roles"><i class="fas fa-users"></i> Staff Roles</a>
            <a class="fh-nav-chip chip-dashboard" data-target="sec-dashboard"><i class="fas fa-chart-pie"></i> Dashboard</a>
            <a class="fh-nav-chip chip-fees" data-target="sec-fees"><i class="fas fa-receipt"></i> Fee Collection</a>
            <a class="fh-nav-chip chip-challan" data-target="sec-challan"><i class="fas fa-file-invoice"></i> Challan Printing</a>
            <a class="fh-nav-chip chip-bank-scroll text-muted" data-target="sec-bank-scroll"><i class="fas fa-university"></i> Bank Scrolls (Disabled)</a>
            <a class="fh-nav-chip chip-expenses" data-target="sec-expenses"><i class="fas fa-shopping-cart"></i> Expenses &amp; Bills</a>
            <a class="fh-nav-chip chip-approvals" data-target="sec-approvals"><i class="fas fa-check-double"></i> Approvals</a>
            <a class="fh-nav-chip chip-payroll" data-target="sec-payroll"><i class="fas fa-money-check-alt"></i> Payroll &amp; Welfare</a>
            <a class="fh-nav-chip chip-salary" data-target="sec-salary-sched"><i class="fas fa-file-invoice-dollar"></i> Salary Registers</a>
            <a class="fh-nav-chip chip-daybook" data-target="sec-daybook"><i class="fas fa-book"></i> Daybook Basics</a>
            <a class="fh-nav-chip chip-reports" data-target="sec-reports"><i class="fas fa-chart-line"></i> Financial Reports</a>
            <a class="fh-nav-chip chip-statuses" data-target="sec-statuses"><i class="fas fa-tags"></i> Status Meanings</a>
            <a class="fh-nav-chip chip-checklists" data-target="sec-checklists"><i class="fas fa-calendar-check"></i> Checklists</a>
            <a class="fh-nav-chip chip-troubleshoot" data-target="sec-troubleshoot"><i class="fas fa-life-ring"></i> Troubleshooting</a>
        </div>
    </div>

    <!-- Staff Roles & Responsibility Grid -->
    <div class="mb-4" id="sec-roles">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div>
                <h2 class="h5 fw-bold text-dark mb-0">Who Does What? (Staff Roles)</h2>
                <small class="text-muted">Click any role card to view the standard operating procedure for that desk</small>
            </div>
            <span class="badge bg-light text-secondary border px-2.5 py-1.5 d-none d-sm-inline-flex align-items-center gap-1">
                <i class="fas fa-hand-pointer text-primary"></i> Click role to view SOP
            </span>
        </div>
        <div class="fh-role-grid" data-tour="help-roles-grid">
            <div class="fh-role-card cashier" data-target="sec-fees" role="button" tabindex="0">
                <div class="fh-role-header">
                    <div class="fh-role-icon cashier"><i class="fas fa-cash-register"></i></div>
                    <div>
                        <h3 class="fh-role-name">Cashier</h3>
                        <span class="fh-role-screen">Fee Management</span>
                    </div>
                </div>
                <p class="fh-role-desc">Receives counter cash, prints student payment receipts, and reconciles cash on hand before closing.</p>
                <div class="fh-role-action">View Cashier SOP <i class="fas fa-arrow-right ms-1"></i></div>
            </div>
            <div class="fh-role-card clerk" data-target="sec-expenses" role="button" tabindex="0">
                <div class="fh-role-header">
                    <div class="fh-role-icon clerk"><i class="fas fa-user-edit"></i></div>
                    <div>
                        <h3 class="fh-role-name">Admin Clerk</h3>
                        <span class="fh-role-screen">Invoices &amp; Bills</span>
                    </div>
                </div>
                <p class="fh-role-desc">Generates student billing invoices, registers new vendors, and enters itemized purchase bills.</p>
                <div class="fh-role-action">View Clerk SOP <i class="fas fa-arrow-right ms-1"></i></div>
            </div>
            <div class="fh-role-card accountant" data-target="sec-daybook" role="button" tabindex="0">
                <div class="fh-role-header">
                    <div class="fh-role-icon accountant"><i class="fas fa-calculator"></i></div>
                    <div>
                        <h3 class="fh-role-name">Accountant</h3>
                        <span class="fh-role-screen">Daybook &amp; Scrolls</span>
                    </div>
                </div>
                <p class="fh-role-desc">Imports bank scrolls, posts accounts ledger vouchers, balances cashbook/bankbook, and generates audits.</p>
                <div class="fh-role-action">View Accountant SOP <i class="fas fa-arrow-right ms-1"></i></div>
            </div>
            <div class="fh-role-card payroll" data-target="sec-payroll" role="button" tabindex="0">
                <div class="fh-role-header">
                    <div class="fh-role-icon payroll"><i class="fas fa-id-card-clip"></i></div>
                    <div>
                        <h3 class="fh-role-name">Payroll Officer</h3>
                        <span class="fh-role-screen">Staff Payroll</span>
                    </div>
                </div>
                <p class="fh-role-desc">Maintains salary structures, compiles monthly payroll runs, tracks welfare deductions, and exports bank salary lists.</p>
                <div class="fh-role-action">View Payroll SOP <i class="fas fa-arrow-right ms-1"></i></div>
            </div>
            <div class="fh-role-card principal" data-target="sec-approvals" role="button" tabindex="0">
                <div class="fh-role-header">
                    <div class="fh-role-icon principal"><i class="fas fa-shield-halved"></i></div>
                    <div>
                        <h3 class="fh-role-name">Principal / Reviewer</h3>
                        <span class="fh-role-screen">Approvals &amp; Rollup</span>
                    </div>
                </div>
                <p class="fh-role-desc">Reviews pending purchase bills, sanctions disbursements, and monitors operating cashflow margins.</p>
                <div class="fh-role-action">View Approval SOP <i class="fas fa-arrow-right ms-1"></i></div>
            </div>
        </div>
    </div>

    <!-- Accordion Training Modules -->
    <div class="accordion" id="financeHelpAccordion" data-tour="help-accordion">

        <!-- 1. Finance Dashboard Overview -->
        <div class="fh-accordion-item" id="sec-dashboard">
            <h2 class="fh-accordion-header" id="headingDashboard">
                <button class="fh-accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseDashboard" aria-expanded="true" aria-controls="collapseDashboard">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">1</span>
                        <span>Finance Dashboard Overview</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseDashboard" class="accordion-collapse collapse show fh-accordion-collapse" aria-labelledby="headingDashboard">
                <div class="fh-accordion-body">
                    <p>The Finance Dashboard provides an immediate executive snapshot of institutional cashflow. Here is how to read the primary metrics:</p>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6 col-lg-3">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="badge bg-primary mb-1">Total Billed</span>
                                <div class="fw-bold text-dark mt-1">Expected Inflow</div>
                                <small class="text-muted">Face value of all student invoices issued for the period. This is billed income, not money yet collected.</small>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-3">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="badge bg-success mb-1">Total Collected</span>
                                <div class="fw-bold text-dark mt-1">Actual Realized Cash</div>
                                <small class="text-muted">Physical currency, verified bank deposits, and online transactions received into campus funds.</small>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-3">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="badge bg-danger mb-1">Pending / Defaulters</span>
                                <div class="fw-bold text-dark mt-1">Outstanding Balances</div>
                                <small class="text-muted">Unpaid fees after subtracting approved concessions and discounts. Represents student dues.</small>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-3">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="badge bg-info text-white mb-1">Total Expenses</span>
                                <div class="fw-bold text-dark mt-1">Operational Spending</div>
                                <small class="text-muted">Approved and paid utility, maintenance, and purchase bills. Excludes draft or rejected bills.</small>
                            </div>
                        </div>
                    </div>
                    <div class="fh-alert tip">
                        <i class="fas fa-lightbulb"></i>
                        <div><strong>Pro Tip for Principals:</strong> Always check the <strong>Net Operating Margin</strong> percentage. If your margin is positive, your fee collections exceed the combined total of staff payroll and operational bills.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Fee Collection -->
        <div class="fh-accordion-item" id="sec-fees">
            <h2 class="fh-accordion-header" id="headingFees">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseFees" aria-expanded="false" aria-controls="collapseFees">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">2</span>
                        <span>Fee Collection &amp; Payment Receipts</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseFees" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingFees">
                <div class="fh-accordion-body">
                    <p>Follow these steps whenever a student or parent pays fees at the counter:</p>
                    <ul class="fh-steps-list">
                        <li class="fh-step-item">
                            <span class="fh-step-num">1</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Open Fee Management</div>
                                <p class="fh-step-desc">From the left sidebar, click <strong>Fee Management</strong> and locate the <strong>Record Payment</strong> button.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">2</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Find the Student</div>
                                <p class="fh-step-desc">Search by student name, roll number, or printed challan barcode number. The screen will instantly display their outstanding fee balance.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">3</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Enter Payment Details</div>
                                <p class="fh-step-desc">Type the exact amount received. If they pay in full, the invoice status becomes <strong>Paid</strong>. If they pay a portion, it becomes <strong>Partial</strong>.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">4</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Select Payment Mode &amp; Date</div>
                                <p class="fh-step-desc">Choose <strong>Cash</strong> for counter currency, <strong>Bank Transfer</strong> for deposit slips, or <strong>Online</strong>. Make sure the payment date reflects the actual receipt date.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">5</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Save &amp; Print Receipt</div>
                                <p class="fh-step-desc">Click <strong>Save Payment</strong>, then click <strong>Print Receipt</strong> to hand an official stamped receipt to the student.</p>
                            </div>
                        </li>
                    </ul>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 border">
                                <h4 class="h6 fw-bold text-success mb-2"><i class="fas fa-check-circle me-1"></i> Before You Click Save</h4>
                                <ul class="fh-check-list mb-0">
                                    <li><i class="fas fa-check"></i> Count the physical cash notes twice.</li>
                                    <li><i class="fas fa-check"></i> Confirm student name and class match the payee.</li>
                                    <li><i class="fas fa-check"></i> Verify the academic session is correct.</li>
                                </ul>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 border">
                                <h4 class="h6 fw-bold text-danger mb-2"><i class="fas fa-circle-exclamation me-1"></i> Common Mistakes to Avoid</h4>
                                <ul class="fh-check-list mb-0">
                                    <li><i class="fas fa-times text-danger"></i> Do not select "Cash" if payment arrived via bank transfer.</li>
                                    <li><i class="fas fa-times text-danger"></i> Do not apply manual fee discounts after recording payment without adjusting the invoice balance.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Challan Printing -->
        <div class="fh-accordion-item" id="sec-challan">
            <h2 class="fh-accordion-header" id="headingChallan">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseChallan" aria-expanded="false" aria-controls="collapseChallan">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">3</span>
                        <span>Bank Deposit Challan Printing</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseChallan" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingChallan">
                <div class="fh-accordion-body">
                    <p>Challans enable students to deposit fees directly at partner bank branches without bringing physical cash to campus.</p>
                    <div class="fh-alert info">
                        <i class="fas fa-info-circle"></i>
                        <div>Each printed challan sheet contains standardized copies: <strong>Bank Copy</strong> (kept by the bank teller), <strong>Accounts Copy</strong> (returned to the institute), and <strong>Student Copy</strong> (retained for personal proof).</div>
                    </div>
                    <ul class="fh-steps-list">
                        <li class="fh-step-item">
                            <span class="fh-step-num">1</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Single Student Challan</div>
                                <p class="fh-step-desc">In <strong>Fee Management &rarr; Invoices</strong>, locate the student and click the printer icon labeled <strong>Print Challan</strong>.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">2</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Whole Class Bulk Printing</div>
                                <p class="fh-step-desc">To print an entire section at once, select the Class and Session filter at the top and click <strong>Bulk Print Challans</strong>. The system prepares a continuous print job with clean page breaks.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">3</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Printing Guidelines</div>
                                <p class="fh-step-desc">In your browser print dialog, set Margins to <em>Default</em> or <em>None</em> and ensure <em>Background Graphics</em> is checked so table borders and bank headers print clearly.</p>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- 4. Bank Scroll Import (Temporarily Disabled) -->
        <div class="fh-accordion-item" id="sec-bank-scroll">
            <h2 class="fh-accordion-header" id="headingBankScroll">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseBankScroll" aria-expanded="false" aria-controls="collapseBankScroll">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">4</span>
                        <span>Bank Scroll Batch Import &amp; Reconciliation <span class="badge bg-secondary ms-2 small">Temporarily Disabled</span></span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseBankScroll" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingBankScroll">
                <div class="fh-accordion-body">
                    <div class="alert alert-warning mb-3"><i class="fas fa-info-circle me-1"></i><strong>Feature Temporarily Disabled:</strong> Bank Scroll Batch Import and Reconciliation has been temporarily retired from the user interface. Direct challan payments and manual entry remain fully active.</div>
                    <ul class="fh-steps-list">
                        <li class="fh-step-item">
                            <span class="fh-step-num">1</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Upload the Statement</div>
                                <p class="fh-step-desc">Click the <strong>Bank Scroll</strong> tab inside Fee Management. Click <strong>Upload Bank Scroll</strong> and select the CSV file provided by the bank.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">2</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Automated Matching Preview</div>
                                <p class="fh-step-desc">The engine checks challan numbers and amounts against unpaid student records. Rows matching perfectly are highlighted in green.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">3</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Confirm &amp; Post</div>
                                <p class="fh-step-desc">Click <strong>Confirm &amp; Post Payments</strong>. The system records all matched payments and generates corresponding bank receipts automatically.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">4</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Resolve Unmatched Exceptions</div>
                                <p class="fh-step-desc">If rows fail to match (e.g. invalid challan entered by a teller), click <strong>Export Exceptions CSV</strong> to share the list with the bank manager.</p>
                            </div>
                        </li>
                    </ul>
                    <div class="fh-alert warn">
                        <i class="fas fa-triangle-exclamation"></i>
                        <div><strong>Duplicate Warning:</strong> Do not upload the same bank file twice. The system will detect already-processed challan numbers and protect against double-crediting.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. Expense and Vendor Bills -->
        <div class="fh-accordion-item" id="sec-expenses">
            <h2 class="fh-accordion-header" id="headingExpenses">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseExpenses" aria-expanded="false" aria-controls="collapseExpenses">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">5</span>
                        <span>Expense Management &amp; Multi-Item Vendor Bills</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseExpenses" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingExpenses">
                <div class="fh-accordion-body">
                    <p>All institutional purchases (such as laboratory supplies, examination stationery, building maintenance, and utility bills) are tracked in <strong>Expense Management</strong>.</p>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 border">
                                <h4 class="h6 fw-bold text-dark mb-2"><i class="fas fa-address-book text-primary me-1"></i> Adding a New Vendor / Supplier</h4>
                                <ol class="ps-3 mb-0 small text-muted">
                                    <li>Open <strong>Expense Management &rarr; Vendors / Suppliers</strong> tab.</li>
                                    <li>Click <strong>Add Vendor</strong>.</li>
                                    <li>Fill in Vendor Name, Contact Person, Phone, Email, Address, and NTN / Tax ID.</li>
                                    <li>Click <strong>Save Vendor</strong>.</li>
                                </ol>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 border">
                                <h4 class="h6 fw-bold text-dark mb-2"><i class="fas fa-receipt text-success me-1"></i> Recording a Multi-Item Bill</h4>
                                <ol class="ps-3 mb-0 small text-muted">
                                    <li>Click <strong>Record Expense</strong> button.</li>
                                    <li>Select Vendor, enter Bill Number, Bill Date, and Bill Total.</li>
                                    <li>Under Line Items, enter Item Description, Quantity, and Unit Price.</li>
                                    <li>Add additional rows using <strong>+ Add Item Row</strong>.</li>
                                    <li>Ensure Line Items sum equals the Bill Total, then click Save.</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                    <div class="fh-alert danger">
                        <i class="fas fa-lock"></i>
                        <div><strong>Audit Protection Guard:</strong> If a vendor has previous purchase history, the system will not allow permanent deletion. Instead, clicking delete will set the vendor to <strong>Inactive</strong>. This ensures past purchase records and balance audits remain accurate forever.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 6. Approval and Payment -->
        <div class="fh-accordion-item" id="sec-approvals">
            <h2 class="fh-accordion-header" id="headingApprovals">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseApprovals" aria-expanded="false" aria-controls="collapseApprovals">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">6</span>
                        <span>Expense Review, Approvals &amp; Payments</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseApprovals" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingApprovals">
                <div class="fh-accordion-body">
                    <p>To prevent unauthorized spending, high-value purchases follow a clear review path:</p>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <span class="fh-badge submitted">1. Submitted</span>
                        <i class="fas fa-arrow-right text-muted"></i>
                        <span class="fh-badge approved">2. Approved</span>
                        <i class="fas fa-arrow-right text-muted"></i>
                        <span class="fh-badge paid">3. Paid</span>
                        <i class="fas fa-arrow-right text-muted"></i>
                        <span class="fh-badge posted">4. Posted to Daybook</span>
                    </div>
                    <ul class="fh-steps-list">
                        <li class="fh-step-item">
                            <span class="fh-step-num">1</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Clerk Submits Requisition</div>
                                <p class="fh-step-desc">The bill is entered with status <strong>Submitted</strong>. It appears in the yellow warning alert as an upcoming liability.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">2</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Supervisor / Principal Review</div>
                                <p class="fh-step-desc">The reviewer clicks the bill eye icon to inspect itemized rows. They click <strong>Approve</strong> or <strong>Reject</strong> (with an explanatory note).</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">3</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Disbursement &amp; Daybook Auto-Post</div>
                                <p class="fh-step-desc">When payment is disbursed to the vendor, the cashier clicks <strong>Mark as Paid</strong> and checks <strong>Post to Daybook</strong>. The system automatically books the cash or bank payment voucher.</p>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- 7. Payroll and EOBI -->
        <div class="fh-accordion-item" id="sec-payroll">
            <h2 class="fh-accordion-header" id="headingPayroll">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapsePayroll" aria-expanded="false" aria-controls="collapsePayroll">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">7</span>
                        <span>Staff Payroll &amp; Statutory Welfare (EOBI/SESSI)</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapsePayroll" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingPayroll">
                <div class="fh-accordion-body">
                    <p>Staff Payroll handles monthly salaries, legal welfare contributions, staff loan installments, and income tax withholdings.</p>
                    <div class="p-3 bg-light rounded-3 border mb-3">
                        <h4 class="h6 fw-bold text-dark mb-1">Standard Gross Salary Parts</h4>
                        <p class="small text-muted mb-2">When you enter an employee's Gross Salary, the system automatically decomposes it into five official components:</p>
                        <div class="d-flex flex-wrap gap-2">
                            <span class="badge bg-secondary">Basic Salary: 63%</span>
                            <span class="badge bg-secondary">House Rent: 17%</span>
                            <span class="badge bg-secondary">Medical: 10%</span>
                            <span class="badge bg-secondary">Conveyance: 5%</span>
                            <span class="badge bg-secondary">Utility: 5%</span>
                        </div>
                    </div>
                    <div class="fh-alert info">
                        <i class="fas fa-hand-holding-heart"></i>
                        <div><strong>EOBI Contributions:</strong> The system automatically deducts <strong>1% Employee Share</strong> from the staff member's pay slip and calculates <strong>5% Institution Share</strong> based on the legal statutory minimum wage.</div>
                    </div>
                    <ul class="fh-steps-list">
                        <li class="fh-step-item">
                            <span class="fh-step-num">1</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Compile Monthly Draft</div>
                                <p class="fh-step-desc">Open <strong>Staff Payroll &rarr; Payroll Runs</strong> and click <strong>Generate Monthly Payroll</strong>. The system pro-rates mid-month joiners, computes unpaid leave deductions, and recovers loan installments.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">2</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Review the Draft</div>
                                <p class="fh-step-desc">Check gross, deductions, and net payable columns. Make any required manual adjustments.</p>
                            </div>
                        </li>
                        <li class="fh-step-item">
                            <span class="fh-step-num">3</span>
                            <div class="fh-step-content">
                                <div class="fh-step-title">Finalize &amp; Lock</div>
                                <p class="fh-step-desc">Click <strong>Finalize Payroll</strong>. The run is now locked as an immutable official record and ready for bank export.</p>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- 8. Bank/Cheque Salary Schedules -->
        <div class="fh-accordion-item" id="sec-salary-sched">
            <h2 class="fh-accordion-header" id="headingSalarySched">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseSalarySched" aria-expanded="false" aria-controls="collapseSalarySched">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">8</span>
                        <span>Bank Salary Scrolls &amp; Cheque Registers</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseSalarySched" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingSalarySched">
                <div class="fh-accordion-body">
                    <p>Once monthly payroll is finalized, generate disbursement documents based on staff payment methods:</p>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100">
                                <h4 class="h6 fw-bold text-primary mb-2"><i class="fas fa-building-columns me-1"></i> Bank Transfer Staff</h4>
                                <p class="small text-muted mb-2">Click <strong>Export Bank Scroll CSV</strong>. Deliver this file to your commercial bank for direct electronic account crediting.</p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100">
                                <h4 class="h6 fw-bold text-success mb-2"><i class="fas fa-money-check me-1"></i> Cheque Payment Staff</h4>
                                <p class="small text-muted mb-2">Click <strong>Print Cheque Register</strong>. Opens a formal sheet with cheque numbers and signature blocks for the Principal.</p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100">
                                <h4 class="h6 fw-bold text-warning text-dark mb-2"><i class="fas fa-money-bill-wave me-1"></i> Cash Staff</h4>
                                <p class="small text-muted mb-2">Click <strong>Print Cash Disbursement Sheet</strong>. Staff sign or thumbprint next to their envelope amount.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 9. Daybook Basics -->
        <div class="fh-accordion-item" id="sec-daybook">
            <h2 class="fh-accordion-header" id="headingDaybook">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseDaybook" aria-expanded="false" aria-controls="collapseDaybook">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">9</span>
                        <span>Accounting Daybook Basics (The Institute's Diary)</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseDaybook" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingDaybook">
                <div class="fh-accordion-body">
                    <p>The <strong>Accounting Daybook</strong> is the master accounts ledger. It records every rupee that enters or leaves the institution.</p>
                    <table class="fh-table">
                        <thead>
                            <tr>
                                <th>Voucher</th>
                                <th>Full Name</th>
                                <th>What it Records</th>
                                <th>Impacts Which Book?</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="fh-badge paid">CRV</span></td>
                                <td>Cash Receipt Voucher</td>
                                <td>Physical cash received at the fee counter</td>
                                <td>Cash Book (Inflow)</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge approved">BRV</span></td>
                                <td>Bank Receipt Voucher</td>
                                <td>Money deposited via bank challan or online transfer</td>
                                <td>Bank Book (Inflow)</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge rejected">CPV</span></td>
                                <td>Cash Payment Voucher</td>
                                <td>Physical cash spent on petty supplies or cash salaries</td>
                                <td>Cash Book (Outflow)</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge submitted">BPV</span></td>
                                <td>Bank Payment Voucher</td>
                                <td>Cheques issued to vendors or bank salary transfers</td>
                                <td>Bank Book (Outflow)</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge draft">JV</span></td>
                                <td>Journal Voucher</td>
                                <td>Non-cash accounting corrections or opening balances</td>
                                <td>Ledger Only</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="fh-alert tip">
                        <i class="fas fa-magic"></i>
                        <div><strong>Automatic Posting:</strong> You rarely need to type manual vouchers! Recording student payments, approving vendor bills, or disbursing salaries automatically writes balanced vouchers for you.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 10. Reports -->
        <div class="fh-accordion-item" id="sec-reports">
            <h2 class="fh-accordion-header" id="headingReports">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseReports" aria-expanded="false" aria-controls="collapseReports">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">10</span>
                        <span>Financial Reports &amp; Audit Health</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseReports" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingReports">
                <div class="fh-accordion-body">
                    <p>Open <strong>Fee Reports</strong> in the sidebar to access financial statements:</p>
                    <ul class="fh-check-list">
                        <li><i class="fas fa-file-invoice"></i> <strong>Fee Collections &amp; Defaulters:</strong> Student-by-student collection records, overdue days, and outstanding balances.</li>
                        <li><i class="fas fa-university text-muted"></i> <strong>Bank Reconciliation (Temporarily Retired):</strong> Bank scroll reconciliation is currently disabled.</li>
                        <li><i class="fas fa-layer-group"></i> <strong>Fee Heads Analysis:</strong> Categorizes revenues into Tuition, Auxiliary, and Examination funds.</li>
                        <li><i class="fas fa-scale-balanced"></i> <strong>Accounts Ledger &amp; Trial Balance:</strong> Proves arithmetic double-entry balance across all campus accounts.</li>
                        <li><i class="fas fa-chart-line"></i> <strong>Finance Rollup Dashboard:</strong> executive summary with cashflow surplus and posting checks.</li>
                    </ul>
                    <div class="p-3 bg-light rounded-3 border mt-3">
                        <h4 class="h6 fw-bold text-dark mb-2">Understanding the Posting Check Indicator:</h4>
                        <div class="d-flex flex-column gap-2 small">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-success"><i class="fas fa-check"></i> Balanced</span>
                                <span>All collected fees, vendor bills, and salaries have matching Daybook vouchers.</span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-warning text-dark"><i class="fas fa-clock"></i> Warning</span>
                                <span>A slight variance or pending un-cleared item exists.</span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-danger"><i class="fas fa-exclamation"></i> Needs Review</span>
                                <span>A bill was paid or fee collected without ticking "Post to Daybook". Click the card to post missing vouchers.</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 11. Meaning of Statuses -->
        <div class="fh-accordion-item" id="sec-statuses">
            <h2 class="fh-accordion-header" id="headingStatuses">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseStatuses" aria-expanded="false" aria-controls="collapseStatuses">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">11</span>
                        <span>Financial Status Dictionary (Plain English)</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseStatuses" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingStatuses">
                <div class="fh-accordion-body">
                    <table class="fh-table">
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th>What it Means</th>
                                <th>Does it Affect Cash Balance?</th>
                                <th>Can it be Changed?</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="fh-badge draft">Draft</span></td>
                                <td>Work in progress. Bill or payroll run is still being prepared.</td>
                                <td><strong>NO</strong></td>
                                <td>YES, editable by creator</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge submitted">Submitted</span></td>
                                <td>Requisition sent to supervisor or principal for sign-off.</td>
                                <td><strong>NO</strong> (Warning metric only)</td>
                                <td>Admin/Reviewer review</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge approved">Approved</span></td>
                                <td>Authorized by management; awaiting payment release.</td>
                                <td><strong>NO</strong> (Until paid)</td>
                                <td>Must reject to alter</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge rejected">Rejected</span></td>
                                <td>Declined by management with explanation.</td>
                                <td><strong>NO</strong> (Value is zero)</td>
                                <td>Can reopen to correct</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge paid">Paid</span></td>
                                <td>Payment completed to vendor or received from student.</td>
                                <td><strong>YES</strong> (If posted)</td>
                                <td>Permanent</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge posted">Posted</span></td>
                                <td>Recorded permanently into Accounts Ledger Daybook.</td>
                                <td><strong>YES</strong></td>
                                <td>Immutable (Void only)</td>
                            </tr>
                            <tr>
                                <td><span class="fh-badge locked">Locked</span></td>
                                <td>Sealed for the month (used for Payroll cycles).</td>
                                <td><strong>YES</strong> (Upon payout)</td>
                                <td>Immutable official record</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- 12. Daily/Weekly/Monthly Checklist -->
        <div class="fh-accordion-item" id="sec-checklists">
            <h2 class="fh-accordion-header" id="headingChecklists">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseChecklists" aria-expanded="false" aria-controls="collapseChecklists">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">12</span>
                        <span>Daily, Weekly &amp; Monthly Finance Routine</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseChecklists" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingChecklists">
                <div class="fh-accordion-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100">
                                <h4 class="h6 fw-bold text-primary mb-2"><i class="fas fa-sun me-1"></i> Daily Routine (Cashier)</h4>
                                <ul class="fh-check-list small mb-0">
                                    <li><i class="fas fa-check"></i> Record all counter fee receipts before 3:00 PM.</li>
                                    <li><i class="fas fa-check"></i> Issue printed, stamped slips for every payment.</li>
                                    <li><i class="fas fa-check"></i> Count cash drawer and balance against Daybook.</li>
                                    <li><i class="fas fa-check"></i> Deposit surplus cash into the campus bank account.</li>
                                </ul>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100">
                                <h4 class="h6 fw-bold text-success mb-2"><i class="fas fa-calendar-week me-1"></i> Weekly Routine (Accountant)</h4>
                                <ul class="fh-check-list small mb-0">
                                    <li><i class="fas fa-check"></i> Download and import bank collection scroll.</li>
                                    <li><i class="fas fa-check"></i> Resolve unmatched challan exceptions.</li>
                                    <li><i class="fas fa-check"></i> Review pending vendor bills with the Principal.</li>
                                    <li><i class="fas fa-check"></i> Confirm Audit Status is <strong>Balanced</strong>.</li>
                                </ul>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100">
                                <h4 class="h6 fw-bold text-purple mb-2"><i class="fas fa-calendar-alt me-1"></i> Monthly Cutoff (Payroll &amp; Admin)</h4>
                                <ul class="fh-check-list small mb-0">
                                    <li><i class="fas fa-check"></i> <strong>25th</strong>: Enter unpaid leaves &amp; loan adjustments.</li>
                                    <li><i class="fas fa-check"></i> <strong>28th</strong>: Compile monthly payroll draft.</li>
                                    <li><i class="fas fa-check"></i> <strong>30th</strong>: Finalize and lock payroll run.</li>
                                    <li><i class="fas fa-check"></i> Deliver bank salary scroll to the bank.</li>
                                    <li><i class="fas fa-check"></i> Submit monthly EOBI welfare payment.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 13. Troubleshooting -->
        <div class="fh-accordion-item" id="sec-troubleshoot">
            <h2 class="fh-accordion-header" id="headingTroubleshoot">
                <button class="fh-accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTroubleshoot" aria-expanded="false" aria-controls="collapseTroubleshoot">
                    <span class="fh-header-title-group">
                        <span class="fh-section-badge">13</span>
                        <span>Troubleshooting Guide (If Something Goes Wrong)</span>
                    </span>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </h2>
            <div id="collapseTroubleshoot" class="accordion-collapse collapse fh-accordion-collapse" aria-labelledby="headingTroubleshoot">
                <div class="fh-accordion-body">
                    <div class="d-flex flex-column gap-3">
                        <div class="p-3 bg-light rounded-3 border">
                            <h4 class="h6 fw-bold text-dark mb-1"><i class="fas fa-question-circle text-primary me-1"></i> "The system says line items do not match the bill total."</h4>
                            <p class="small text-muted mb-0"><strong>Solution:</strong> The Bill Total at the top of the modal must equal the sum of all item rows below. If your bill total is Rs. 10,000, ensure your item quantities and unit prices sum up to exactly Rs. 10,000.</p>
                        </div>
                        <div class="p-3 bg-light rounded-3 border">
                            <h4 class="h6 fw-bold text-dark mb-1"><i class="fas fa-question-circle text-primary me-1"></i> "I recorded a fee payment against the wrong student roll number."</h4>
                            <p class="small text-muted mb-0"><strong>Solution:</strong> Do not delete the student or create dummy invoices. Inform the chief accountant immediately to void the receipt with an audit explanation, then re-record the payment against the correct student.</p>
                        </div>
                        <div class="p-3 bg-light rounded-3 border">
                            <h4 class="h6 fw-bold text-dark mb-1"><i class="fas fa-question-circle text-primary me-1"></i> "Why is my submitted expense bill not showing in the monthly expense total?"</h4>
                            <p class="small text-muted mb-0"><strong>Solution:</strong> This is an intentional security guard! Submitted bills have not yet been approved by management. The system will not recognize them as spent money until the Principal approves and marks them as paid.</p>
                        </div>
                        <div class="p-3 bg-light rounded-3 border">
                            <h4 class="h6 fw-bold text-dark mb-1"><i class="fas fa-question-circle text-primary me-1"></i> "I finalized payroll, but an employee had an extra deduction that was missed."</h4>
                            <p class="small text-muted mb-0"><strong>Solution:</strong> Finalized payroll cycles are permanently locked to preserve legal audit integrity. Record the deduction under <strong>Staff Loans / Adjustments</strong>; the system will automatically deduct it from the employee's upcoming month's salary.</p>
                        </div>
                        <div class="p-3 bg-light rounded-3 border">
                            <h4 class="h6 fw-bold text-dark mb-1"><i class="fas fa-question-circle text-primary me-1"></i> "The Posting Check indicator is showing a Needs Review alert."</h4>
                            <p class="small text-muted mb-0"><strong>Solution:</strong> An operator recorded a fee collection or paid an expense bill without checking the "Post to Daybook" option. Click the audit card to view the unposted items, then click <strong>Post Missing Voucher</strong> to resolve the discrepancy.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="assets/js/finance_help.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
<?php include __DIR__ . '/../layout/direct_entry_tour_footer.php'; ?>
</body>
</html>
<?php endif; ?>



