# ScholarAIMS Internal Finance Training & Operations Guide

> **Document Classification:** Internal Training & Engineering Reference  
> **Audience:** Product Owners, Institutional Administrators, Finance Staff, QA Testers, and Software Engineers  
> **Applicable Version:** ScholarAIMS v4.3.0+  
> **Branch:** `4.3.0-dev` / Current Development Snapshot

---

## Table of Contents
1. [Introduction & Core Philosophy](#1-introduction--core-philosophy)
2. [Full Finance Module Map](#2-full-finance-module-map)
   - [2.1 Fee Management & Student Billing](#21-fee-management--student-billing)
   - [2.2 Invoice Engine & Bank Scroll Reconciliation](#22-invoice-engine--bank-scroll-reconciliation)
   - [2.3 Standalone Expense Management](#23-standalone-expense-management)
   - [2.4 Vendor & Supplier Master Catalog](#24-vendor--supplier-master-catalog)
   - [2.5 Staff Payroll, EOBI & Statutory Compliance](#25-staff-payroll-eobi--statutory-compliance)
   - [2.6 Accounting Daybook & General Ledger](#26-accounting-daybook--general-ledger)
   - [2.7 Cross-Module Finance Overview & Rollups](#27-cross-module-finance-overview--rollups)
3. [End-to-End Operational Workflows](#3-end-to-end-operational-workflows)
   - [Workflow A: Student Fee Lifecycle (Structure → Invoice → Payment → Receipt → CRV/BRV Voucher)](#workflow-a-student-fee-lifecycle)
   - [Workflow B: Vendor Procurement Lifecycle (Bill → Items → Submit → Approval → CPV/BPV Voucher)](#workflow-b-vendor-procurement-lifecycle)
   - [Workflow C: Staff Payroll Lifecycle (Salary Matrix → Run Draft → Deductions → Finalize & Lock → Disbursement Vouchers)](#workflow-c-staff-payroll-lifecycle)
   - [Workflow D: Double-Entry Daybook Ledger Flow & Financial Reporting](#workflow-d-double-entry-daybook-ledger-flow--financial-reporting)
4. [Financial Status Dictionary (Plain English)](#4-financial-status-dictionary-plain-english)
5. [What Affects Final Financial Totals (The Math of the System)](#5-what-affects-final-financial-totals-the-math-of-the-system)
   - [Cash Inflows vs. Potential Receivables](#cash-inflows-vs-potential-receivables)
   - [Operational Outflows vs. Pending Commitments](#operational-outflows-vs-pending-commitments)
   - [Payroll Draft vs. Disbursed Outflow](#payroll-draft-vs-disbursed-outflow)
   - [Sub-Ledger vs. Daybook Posted Totals](#sub-ledger-vs-daybook-posted-totals)
6. [Operational Walkthrough of Important Finance Pages](#6-operational-walkthrough-of-important-finance-pages)
   - [Page 1: Fee Management (`/fees`)](#page-1-fee-management-fees)
   - [Page 2: Expense Management (`/expense-management`)](#page-2-expense-management-expense-management)
   - [Page 3: Staff Payroll & Compliance (`/payroll`)](#page-3-staff-payroll--compliance-payroll)
   - [Page 4: Accounting Daybook (`/daybook`)](#page-4-accounting-daybook-daybook)
   - [Page 5: Finance Reports & Analytics Hub (`/fee-reports`)](#page-5-finance-reports--analytics-hub-fee-reports)
7. [Browser Testing & QA Verification Checklist](#7-browser-testing--qa-verification-checklist)
8. [Developer Bug-Finding & Architectural Checklist](#8-developer-bug-finding--architectural-checklist)
9. [Product Roadmap & Remaining FoxPro Parity Milestones](#9-product-roadmap--remaining-foxpro-parity-milestones)

---

## 1. Introduction & Core Philosophy

ScholarAIMS features an integrated, institutional-grade finance ecosystem designed for schools, colleges, and polytechnic institutes. It handles everything from student billing and fee collections to vendor procurement, staff payroll, statutory taxes (EOBI, SESSI, Income Tax), and double-entry general ledger accounting.

### Key Architectural Pillars
1. **Three-Tier Architecture**: Every finance feature strictly follows `Thin Controller -> Domain Service Layer -> Clean View Partials`. Business calculations and database queries never live in controllers or templates.
2. **Fail-Closed Multi-Tenancy**: Every financial record is strictly scoped by `institution_id`. Institutions can never view or modify another institution's financial ledgers.
3. **Double-Entry Integrity**: Sub-ledgers (Fees, Expenses, Payroll) post directly into an automated **Accounting Daybook**. Every voucher balances debits and credits with zero rounding leakage.
4. **Auditability & Traceability**: Transactions cannot be silently cross-linked or duplicated. Posted Daybook vouchers are protected from casual deletion, and duplicate submissions are blocked at the database engine level where source links exist.
5. **Product Neutrality**: Customer-facing text, reports, and UI elements are strictly product-neutral. Local board names, specific commercial banks, or legacy file extensions are never hardcoded; they are dynamically driven by institution settings.
6. **Modern User Experience**: Zero native browser popup dialogs (`alert()`, `confirm()`, `prompt()`). All user feedback uses sleek non-blocking toasts (`showToast()`) and in-app modal confirmations (`smartConfirm()`).

---

## 2. Full Finance Module Map

The financial subsystem is organized into seven interconnected functional modules:

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                       SCHOLARAIMS FINANCE ECOSYSTEM                         │
└─────────────────────────────────────────────────────────────────────────────┘
          │                                                    │
    [INCOME / REVENUE]                                 [EXPENSES / OUTFLOWS]
          │                                                    │
 ┌─────────────────┐                                    ┌─────────────────┐
 │ Fee Management  │                                    │ Expense & Vendor│
 │ • Fee Plans     │                                    │ • Vendor Master │
 │ • Invoicing     │                                    │ • Multi-Item    │
 │ • Offline/Online│                                    │ • Approvals     │
 │ • Bank Scrolls  │                                    │ • Outflows      │
 └────────┬────────┘                                    └────────┬────────┘
          │ (Fee Payments)                                       │ (Vendor Bills)
          ▼                                                      ▼
 ┌────────────────────────────────────────────────────────────────────────┐
 │                      ACCOUNTING DAYBOOK (GL)                           │
 │  • Cash Receipts (CRV)                  • Cash Payments (CPV)          │
 │  • Bank Receipts (BRV)                  • Bank Payments (BPV)          │
 │  • Journal Vouchers (JV)                • Chart of Accounts            │
 └────────────────────────────────┬───────────────────────────────────────┘
                                  ▲
                                  │ (Payroll Disbursement)
                         ┌────────┴────────┐
                         │ Staff Payroll   │
                         │ • 63/17/10/5/5  │
                         │ • EOBI & SESSI  │
                         │ • Income Tax    │
                         │ • Loans/Advances│
                         └─────────────────┘
                                  │
                                  ▼
 ┌────────────────────────────────────────────────────────────────────────┐
 │               EXECUTIVE FINANCE OVERVIEW & REPORTING HUB               │
 │  • Real-Time Operating Surplus/Deficit (Cashflow Margin %)             │
 │  • Sub-Ledger vs. Daybook Posting Health Audit                         │
 │  • Statutory Compliance Matrix & Trial Balance                         │
 └────────────────────────────────────────────────────────────────────────┘
```

---

### 2.1 Fee Management & Student Billing
- **Service Layer**: [`FeeService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php)
- **Controller**: [`fees.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php)
- **Core Purpose**: Configures fee plans per department, academic session, program, and year. Manages student fee structures, tuition components, laboratory fees, examination fees, and auxiliary fees.
- **Key Capabilities**:
  - Direct 2nd-year students use the same fee package as regular students in the selected academic year; the admission type does not remove fee items.
  - Configurable challan sequence numbering (by institution, session, or calendar year).
  - Multi-copy bank/office printable challan templates with custom copy titles and line padding.

### 2.2 Invoice Engine & Bank Scroll Reconciliation
- **Service Layer**: [`FeeService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php)
- **Controller**: [`fees.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php), [`fee_reports.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php)
- **Core Purpose**: Generates mass or individual student invoices, accepts partial or full payments, processes discounts and late fines, and imports bank collection scrolls.
- **Key Capabilities**:
  - Bank scroll CSV ingestion with alias header mapping.
  - Staged auto-matching engine (matches consumer number/challan ID, rolls, and amounts).
  - Exception handling with downloadable unmatched discrepancy CSVs.

### 2.3 Standalone Expense Management
- **Service Layer**: [`ExpenseService.php`](file:///c:/xampp/htdocs/scholaraims/includes/ExpenseService.php)
- **Controller**: [`expense_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/expense_management.php)
- **Core Purpose**: Tracks institutional operational expenditures, utility bills, maintenance costs, laboratory supplies, and administrative expenses.
- **Key Capabilities**:
  - Supports multi-item itemized supplier bills (e.g. 10 beakers, 5 burners).
  - Dynamic line item math with strict bill total reconciliation.
  - Approval workflow state machine with controlled transitions between `draft`, `submitted`, `approved`, `rejected`, and `paid`.
  - Pending expense warning banners indicating upcoming unapproved liabilities.

### 2.4 Vendor & Supplier Master Catalog
- **Service Layer**: [`ExpenseService.php`](file:///c:/xampp/htdocs/scholaraims/includes/ExpenseService.php)
- **View Partials**: [`tab_vendors.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/fees/tab_vendors.php), [`modal_vendor.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/fees/modal_vendor.php)
- **Core Purpose**: Maintains a centralized commercial directory of approved vendors, contractors, stationery providers, and equipment suppliers.
- **Key Capabilities**:
  - Per-institution unique vendor name constraints.
  - NTN / Tax ID, representative contact details, phone/email, and physical address tracking.
  - **Soft Deactivation Guard**: Vendors with linked historical expense bills cannot be hard-deleted from the database; the system soft-deactivates them (`is_active = 0`) to preserve historical audit trails.

### 2.5 Staff Payroll, EOBI & Statutory Compliance
- **Service Layer**: [`PayrollService.php`](file:///c:/xampp/htdocs/scholaraims/includes/PayrollService.php)
- **Controller**: [`payroll.php`](file:///c:/xampp/htdocs/scholaraims/student_management/payroll.php)
- **Core Purpose**: Computes monthly staff compensation, legal welfare deductions, employee/employer retirement shares, and income tax withholdings.
- **Key Capabilities**:
  - **63/17/10/5/5 Gross Salary Allocation**: Configurable decomposition into Basic Salary (63%), House Rent (17%), Medical Allowance (10%), Conveyance (5%), and Utility Allowance (5%).
  - **EOBI Dual Contribution Engine**: Automatically splits retirement contributions into employee share (1%) and institution/employer share (5%) based on effective minimum wage policies.
  - **SESSI Social Security Workflow**: Configurable wage ceilings, employee/employer percentage splits, and eligibility tracking.
  - **Income Tax Withholding (Section 149)**: Progressive tax slab engine with automatic annualization (`monthly_x12`) and official annual employee tax certificates.
  - **Staff Loans & Advances**: Tracks principal disbursement, monthly installment deduction recovery, manual adjustments, and pause/resume flags.

### 2.6 Accounting Daybook & General Ledger
- **Service Layer**: [`DaybookService.php`](file:///c:/xampp/htdocs/scholaraims/includes/DaybookService.php)
- **Controller**: [`daybook.php`](file:///c:/xampp/htdocs/scholaraims/student_management/daybook.php)
- **Core Purpose**: The financial brain and double-entry general ledger of the institution.
- **Key Capabilities**:
  - Tenant-scoped Chart of Accounts (Assets, Liabilities, Equity, Revenue, Expenses).
  - Five core voucher types:
    - **CRV** (Cash Receipt Voucher): Cash fee payments.
    - **BRV** (Bank Receipt Voucher): Bank deposits, challan collections, online transfers.
    - **CPV** (Cash Payment Voucher): Petty cash payments, cash expense bills, cash salaries.
    - **BPV** (Bank Payment Voucher): Cheque disbursements, vendor bank transfers, bank payroll.
    - **JV** (Journal Voucher): Non-cash ledger adjustments and balance corrections.
  - Immutable sequential numbering per fiscal year (e.g. `CPV-2026-00004`).
  - Automated hooks from Fees, Expenses, and Payroll with database-level duplicate prevention (`FOR UPDATE` locking and composite keys on `institution_id, source_module, source_id`).

### 2.7 Cross-Module Finance Overview & Rollups
- **Service Layer**: [`FinanceOverviewService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FinanceOverviewService.php)
- **Controller**: [`fee_reports.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php) (`tab=rollup`)
- **Core Purpose**: Executive decision dashboard consolidating fee revenues, vendor expenses, payroll obligations, statutory liabilities, and cash balances into a unified real-time overview.
- **Key Capabilities**:
  - Real-time Operating Surplus / Deficit calculation and operating margin percentage.
  - **Sub-Ledger to Daybook Posting Audit Matrix**: Cross-checks whether every collected rupee and disbursed payment has been posted to the General Ledger. Flags discrepancies as `HEALTHY`, `WARNING`, or `ACTION_REQUIRED`.

---

## 3. End-to-End Operational Workflows

### Workflow A: Student Fee Lifecycle
How money flows from student admission to the general ledger.

```
┌──────────────────┐
│   Fee Plan       │ (Defines tuition, lab, exam components)
└────────┬─────────┘
         │ 1. Assign / Generate Invoices
         ▼
┌──────────────────┐
│   Fee Invoice    │ (Status: unpaid | overdue | partial)
│   + Challan      │ (3 or 4 copies for Bank / Student / Accounts)
└────────┬─────────┘
         │ 2. Student pays via Cash, Bank Challan, or Online
         ▼
┌──────────────────┐
│  Record Payment  │ (Validates amount, updates invoice to paid/partial)
└────────┬─────────┘
         │ 3. Automated Accounting Hook
         ▼
┌──────────────────┐
│ Daybook Voucher  │
│  CRV (if Cash)   │ Debit: Cash in Hand (Asset)   Credit: Fee Income (Revenue)
│  BRV (if Bank)   │ Debit: Bank Account (Asset)   Credit: Fee Income (Revenue)
└──────────────────┘
```

1. **Fee Plan Setup**: Admin configures the semester/annual fee structure.
2. **Invoice Generation**: System issues invoices with unique challan numbers.
3. **Payment Receipt**:
   - **Counter Collection**: Cashier records payment directly in `/fees`.
   - **Bank Scroll Import**: Accounts uploads the bank's daily collection CSV; the system reconciles records in bulk.
4. **Daybook Auto-Posting**:
   - Cash collections post a **CRV** into the Daybook.
   - Bank collections post a **BRV** into the Daybook.
   - The invoice balance decrements immediately, and student receipt slips become printable.

---

### Workflow B: Vendor Procurement Lifecycle
How institutional purchases are verified, approved, and accounted for.

```
┌─────────────────────────┐
│ Vendor Master Setup     │ (Register supplier name, NTN, contact info)
└───────────┬─────────────┘
            │ 1. Record Bill
            ▼
┌─────────────────────────┐
│ Multi-Item Vendor Bill  │ (Header: Total 15,000 | Line items sum: 15,000)
│ Status: 'draft'         │ (Draft bills DO NOT count as operational outflows)
└───────────┬─────────────┘
            │ 2. Submit for Approval
            ▼
┌─────────────────────────┐
│ Status: 'submitted'     │ (Surfaces in Finance Overview as Pending Warning)
└───────────┬─────────────┘
            │ 3. Principal / Admin Review
     ┌──────┴──────┐
     ▼             ▼
[Rejected]    [Approved]
(With reason) (Ready for payment)
                   │ 4. Issue Payment (Cash / Bank / Cheque)
                   ▼
              [Paid & Posted]
              • Expense marked 'paid'
              • CPV posted if paid in Cash
              • BPV posted if paid via Bank / Cheque
              • Debit: Expense Account (e.g. Lab Consumables)
              • Credit: Cash / Bank Account
```

1. **Vendor Registration**: Admin creates the vendor in the Vendor Catalog.
2. **Bill Entry**: Operator inputs the supplier bill number, bill date, and adds itemized rows.
   - *Validation Guard*: The header bill total must match the sum of all item rows exactly (`$headerTotal == $itemSum`). If they differ by more than the system rounding tolerance, saving is rejected.
3. **Workflow Routing**:
   - Bill starts as `draft` or `submitted`.
   - Authorized manager clicks **Approve** or **Reject**. If rejected, an explanation must be provided.
4. **Payment & Voucher Posting**:
   - When payment is disbursed, the admin checks **Post to Daybook**.
   - The system validates ledger mapping, increments the sequential voucher counter, debits the appropriate expense category, and credits cash or bank.

---

### Workflow C: Staff Payroll Lifecycle
How monthly staff salaries and welfare withholdings are processed.

```
┌─────────────────────────┐
│ Staff Salary Structures │ (Set Gross Salary; 63/17/10/5/5 split computed)
└───────────┬─────────────┘
            │ 1. Monthly Run Generation (e.g. September 2026)
            ▼
┌─────────────────────────┐
│ Monthly Payroll Draft   │ (Computes pro-rata joining, excess leaves,
│ Status: 'draft'         │  staff loan recoveries, EOBI 1%, SESSI, Income Tax)
└───────────┬─────────────┘
            │ 2. Verification & Adjustments
            ▼
┌─────────────────────────┐
│ Finalize & Lock Run     │ (Run is IMMUTABLE; status becomes 'finalized')
└───────────┬─────────────┘
            │ 3. Generate Schedules & Pay Slips
     ┌──────┼───────────────────────────┐
     ▼      ▼                           ▼
[Bank List] [Cheque Register]      [Cash Sheet]
(Scroll CSV)(salary72 formal print)(Disbursement sheet)
     │      │                           │
     └──────┴─────────────┬─────────────┘
                          │ 4. Accounting Hook
                          ▼
            ┌───────────────────────────┐
            │ Daybook Disbursement Post │
            │ • CPV for Cash staff      │
            │ • BPV for Bank/Cheque     │
            │ Debit: Gross Salaries     │
            │ Credit: EOBI Payable      │
            │ Credit: SESSI Payable     │
            │ Credit: Tax Withholding   │
            │ Credit: Loan Receivables  │
            │ Credit: Cash / Bank       │
            └───────────────────────────┘
```

1. **Salary Base**: Each employee has an approved Gross Salary. The system decomposes it into Basic, House Rent, Medical, Conveyance, and Utility.
2. **Generate Draft Run**: On payroll cutoff day, admin compiles the draft. The system:
   - Deducts unworked days if staff joined mid-month.
   - Calculates excess unpaid leaves using the configured salary divisor (e.g. 30 days).
   - Deducts staff loan repayment installments.
   - Calculates statutory EOBI (1% employee, 5% employer) and SESSI contributions.
   - Computes monthly income tax withholding using annual tax brackets.
3. **Finalize & Lock**: The administrator inspects figures and clicks **Finalize Payroll**. The run is now locked.
4. **Disbursement & Accounting**:
   - Finance exports the bank transfer scroll or prints the formal cheque register.
   - Daybook vouchers are posted cleanly, booking the salary expense and establishing credit liability accounts.

---

### Workflow D: Double-Entry Daybook Ledger Flow & Financial Reporting
How accounting records guarantee institutional balance.

```
                           ┌────────────────────────┐
                           │   CHART OF ACCOUNTS    │
                           │ Assets (Cash, Bank)    │
                           │ Liabilities (Statutory)│
                           │ Revenue (Student Fees) │
                           │ Expenses (Ops, Salary) │
                           └───────────┬────────────┘
                                       │
                ┌──────────────────────┴──────────────────────┐
                ▼                                             ▼
     [Cashbook Summary]                               [Bankbook Summary]
  • CRV (Fee collections)                          • BRV (Online/Challans)
  • CPV (Petty cash / vendor)                      • BPV (Vendor / Payroll)
                │                                             │
                └──────────────────────┬──────────────────────┘
                                       ▼
                         ┌──────────────────────────┐
                         │   GENERAL LEDGER (GL)    │
                         │    & TRIAL BALANCE       │
                         │ Total Debits == Credits  │
                         └─────────────┬────────────┘
                                       ▼
                         ┌──────────────────────────┐
                         │ EXECUTIVE FINANCE ROLLUP │
                         │ • Net Operating Margin % │
                         │ • Posting Audit Health   │
                         └──────────────────────────┘
```

1. Every transaction requires at least two ledger lines (Debit and Credit).
2. The system enforces: $\sum \text{Debits} = \sum \text{Credits}$ with an allowable variance of $\le 0.01$.
3. Financial reports read directly from posted vouchers:
   - **Cash Book**: Filtered by accounts flagged `is_cash_account = 1`.
   - **Bank Book**: Filtered by accounts flagged `is_bank_account = 1`.
   - **Trial Balance**: Aggregates all ledger debits and credits across all account heads to prove arithmetic balance.
   - **Finance Rollup**: Compares operational sub-ledger totals with Daybook posted totals to detect unposted transactions.

---

## 4. Financial Status Dictionary (Plain English)

To eliminate confusion between academic staff, accountants, and software testers, the table below defines every status used in the finance engine:

| Status Code | Plain English Meaning | Operational Impact | Does it affect GL Cash Balance? | Can it be edited? |
| :--- | :--- | :--- | :--- | :--- |
| **`draft`** | *Work in progress.* A newly created invoice, expense bill, or payroll run that is not yet ready for management review. | Internal notes only. Excluded from all final financial reports. | **NO** | **YES** |
| **`submitted`** | *Awaiting review.* An expense bill or requisition that has been formally handed over to the supervisor or principal for sign-off. | Excluded from realized outflows. Counted in Finance Overview as a **Pending Warning** metric. | **NO** | **Admin Only** |
| **`approved`** | *Sanctioned.* The purchase or expenditure has been authorized by management, but funds have not yet been disbursed to the vendor. | Counted in operational expense reporting as an approved commitment. | **NO** (until paid/posted) | Limited workflow actions only |
| **`rejected`** | *Declined.* Management reviewed the bill and declined payment (e.g. incorrect items, unverified service). | Excluded from operational outflows. Displays rejection explanation where captured. | **NO** | Can return to draft if correction is needed |
| **`paid`** | *Settled.* The student has paid the invoice, or the institution has disbursed money to the vendor. | Realized transaction. Reduces invoice balance or marks bill as cleared. | **YES** (if posted to Daybook) | Terminal for expense workflow |
| **`posted`** | *Recorded in General Ledger.* The transaction has generated a permanent Daybook voucher (CRV, BRV, CPV, BPV, or JV). | Double-entry ledger entries exist. Appears in Cash Book, Bank Book, and Trial Balance. | **YES** | **IMMUTABLE** (Void only) |
| **`locked`** | *Sealed.* The payroll cycle is closed for the month. No further salary modifications, leave deduction overrides, or adjustments can occur. | Establishes the authoritative payroll liabilities for the month. Enables bank export and voucher posting. | **YES** (upon disbursement post) | **IMMUTABLE** |

---

## 5. What Affects Final Financial Totals (The Math of the System)

Administrators often ask: *"Why does my Cashflow Overview differ from my total billed invoices?"*  
ScholarAIMS separates **accrual billing** from **realized cash movement**. Here is how figures are computed:

### Cash Inflows vs. Potential Receivables
- **Total Billed**: The face value of all invoices issued for the academic session. This represents potential revenue, **not** money in the bank.
- **Total Collected**: The actual sum of cash, cheques, and online transfers received (`fee_payments` with status `captured` or `success`). **Only this number increases institutional cash.**
- **Outstanding Receivables / Defaulters**: $(\text{Total Billed} - \text{Total Collected} - \text{Discounts})$. This represents unpaid student dues. It does **not** count toward current liquid assets.

### Operational Outflows vs. Pending Commitments
- **Realized Operational Expenses**: The sum of all expenses with status **`approved`** or **`paid`**.
- **Pending Expense Warnings**: Bills with status **`draft`** or **`submitted`** are **never** subtracted from current cash. Instead, they are surfaced in warning cards:  
  $$\text{Pending Risk} = \sum \text{Bills in Draft / Submitted}$$
  This warns the principal of upcoming liabilities without distorting current operating margin.
- **Rejected Expenses**: Bills with status **`rejected`** have an effective value of **0.00** and never affect financial totals.

### Payroll Draft vs. Disbursed Outflow
- When a monthly payroll run is in **`draft`**, it is considered a projection. It does **not** count toward disbursed operational outflows.
- Once the payroll run is **`finalized`** and **`posted`**, the Net Salary becomes a recognized operational outflow, and statutory withholdings become balance-sheet liabilities.

### Sub-Ledger vs. Daybook Posted Totals
The **Finance Overview & Rollup** dashboard compares two independent layers:
1. **Sub-Ledger Total**: Realized fee payments + realized expenses + disbursed payroll.
2. **Daybook Posted Total**: The sum of all posted CRV, BRV, CPV, and BPV vouchers.

$$\text{Reconciliation Gap} = \text{Sub-Ledger Total} - \text{Daybook Posted Total}$$

- If $\text{Gap} = 0.00$: Status is **HEALTHY** (green). Every rupee collected or spent has an accounting voucher.
- If $\text{Gap} > 0.00$: Status is **ACTION_REQUIRED** (red). An operator collected fees or paid a bill without checking the "Post to Daybook" option.

---

## 6. Operational Walkthrough of Important Finance Pages

### Page 1: Fee Management (`/fees`)
- **Primary Function**: Manages student invoices, billing plans, offline counter collections, and bank scrolls.
- **Key Interface Controls**:
  - **Record Payment**: Opens the manual payment modal for single student fee collection.
  - **Import Bank Scroll**: Uploads the bank's daily collection CSV for automated batch reconciliation.
  - **Generate Challan**: Prints official 3-copy or 4-copy bank deposit slips.
  - **Fee Plans Tab**: Configures class tuition schedules and installment due dates.
- **Checklist Before Saving**:
  - Verify that the payment date matches the actual bank deposit date, not today's date.
  - Ensure the payment method (Cash vs. Bank Transfer) is selected accurately to route to the correct Daybook voucher type.
- **Mistakes to Avoid**:
  - *Never* apply a manual discount after a payment has already been recorded without adjusting the invoice balance.
  - *Do not* re-import the same bank scroll file twice; inspect the batch status log to ensure duplicate rows are skipped.

---

### Page 2: Expense Management (`/expense-management`)
- **Primary Function**: Manages institutional purchases, multi-item supplier bills, vendor records, and approval lifecycles.
- **Key Interface Controls**:
  - **Record Expense**: Opens the supplier bill modal with dynamic line item addition.
  - **Vendors Catalog Tab**: Accesses the commercial supplier master directory.
  - **Approve / Reject Buttons**: Allows supervisors to authorize or decline submitted bills.
  - **Post to Daybook**: Automatically generates a balanced CPV or BPV accounting voucher.
  - **Export CSV**: Downloads a formula-safe Excel register of all institutional expenses.
- **Checklist Before Saving**:
  - Verify that the header **Bill Total** equals the sum of the line item rows exactly.
  - If paying in cash, confirm that petty cash is on hand before clicking "Post to Daybook".
- **Mistakes to Avoid**:
  - *Do not* attempt to delete a vendor that has active expense history. The system will soft-deactivate them to preserve auditability.
  - *Avoid* entering utility bills as lump sums without recording the bill/consumer number for audit tracking.

---

### Page 3: Staff Payroll & Compliance (`/payroll`)
- **Primary Function**: Staff salary structures, monthly payroll runs, leave deductions, EOBI/SESSI welfare management, and Section 149 tax certificates.
- **Key Interface Controls**:
  - **Compile Monthly Draft**: Calculates gross, deductions, and net salary for all active staff.
  - **Finalize Payroll**: Permanently locks the payroll run and enables disbursement exports.
  - **Disburse (Bank / Cheque / Cash)**: Triggers automated Daybook BPV/CPV voucher creation.
  - **Export Bank Scroll**: Downloads the formatted salary transfer CSV for the commercial bank.
  - **Annual Returns Tab**: Generates the 12-month statutory progression matrix and employee withholding certificates.
- **Checklist Before Saving**:
  - Verify that all unpaid leave deductions and loan adjustments have been entered before clicking **Finalize**.
  - Confirm the EOBI minimum wage threshold matches current statutory regulations.
- **Mistakes to Avoid**:
  - *Never* attempt to modify an employee's gross salary after the monthly draft has been compiled without recompiling the draft.
  - *Do not* disburse payroll without checking that the bank balance covers the total net salary.

---

### Page 4: Accounting Daybook (`/daybook`)
- **Primary Function**: The central double-entry general ledger.
- **Key Interface Controls**:
  - **New Voucher**: Manual voucher entry modal (CRV, BRV, CPV, BPV, JV) for general accounting entries.
  - **Chart of Accounts**: Configures asset, liability, equity, revenue, and expense heads.
  - **Filter by Date / Type**: Displays the daily cashbook, bankbook, or chronological transaction register.
  - **Void Voucher**: Voids a transaction with a required audit explanation (prevents silent deletions).
- **Checklist Before Saving**:
  - Ensure total debits equal total credits.
  - Enter a descriptive narration explaining the business rationale for manual journal vouchers.
- **Mistakes to Avoid**:
  - *Do not* create duplicate manual vouchers for fee payments or payroll runs that were already posted automatically from their respective modules.
  - *Never* edit an account code once transactions have been posted to it.

---

### Page 5: Finance Reports & Analytics Hub (`/fee-reports`)
- **Primary Function**: Comprehensive multi-tab reporting suite for auditors, principals, and governing boards.
- **Key Tabs**:
  - **Collections & Defaulters**: Student-wise collection log and active overdue defaulter list.
  - **Bank Reconciliation**: Compares imported bank scroll collections against ledger deposits.
  - **Fee Heads & Categories**: Categorizes income into Tuition, Auxiliary, and Examination revenues.
  - **General Ledger**: Displays the Trial Balance, Cash Book, and Bank Book.
  - **Finance Rollup & Overview**: Executive 6-KPI dashboard with cashflow surplus and posting audit health.
- **Checklist Before Saving / Exporting**:
  - Verify that the date range filter covers the exact reporting period desired (e.g. Fiscal Year vs. Academic Session).

---

## 7. Browser Testing & QA Verification Checklist

For QA engineers and manual testers verifying the finance module on staging or local testbeds:

- [ ] **TC-FIN-01: Fee Collection & Daybook Hook**
  - Record a PKR 5,000 cash payment for an unpaid invoice.
  - Verify the invoice status updates to `paid` or `partial`.
  - Navigate to `/daybook` and confirm a **CRV** voucher was posted with:
    - Debit: Cash in Hand (PKR 5,000.00)
    - Credit: Fee Income (PKR 5,000.00)
  - Verify that re-submitting the payment does not create a duplicate voucher.

- [ ] **TC-FIN-02: Vendor Multi-Item Bill Total Mismatch Guard**
  - Open `/expense-management` and click **Record Expense**.
  - Enter Bill Total as `10,000.00`.
  - Add two line items: Item A (`4,000.00`) and Item B (`5,000.00`) (Sum = 9,000.00).
  - Click Save. Verify that the UI displays a validation error and blocks submission.
  - Update Item B to `6,000.00` (Sum = 10,000.00) and click Save. Verify the bill saves successfully.

- [ ] **TC-FIN-03: Expense Approval Lifecycle & Warning Metrics**
  - Create an expense bill with status `submitted` for PKR 15,000.
  - Navigate to `/fee-reports?tab=rollup`.
  - Confirm that **Total Operational Expenses** does **NOT** include the 15,000.
  - Confirm that the **Pending Expense Approvals** warning card displays `1 pending bill (PKR 15,000.00)`.
  - Return to `/expense-management`, approve the bill, disburse in Cash, and check "Post to Daybook".
  - Verify that the bill status updates to `paid` and a **CPV** voucher appears in `/daybook`.

- [ ] **TC-FIN-04: Vendor Deletion vs. Soft Deactivation**
  - Create a new vendor "Alpha Test Supplies" with zero linked expenses.
  - Delete the vendor. Confirm it is permanently removed from the database.
  - Create "Beta Chemical Corp" and link an expense bill to it.
  - Attempt to delete "Beta Chemical Corp".
  - Confirm the system retains the record, sets `is_active = 0`, and displays a badge indicating soft deactivation.

- [ ] **TC-FIN-05: Monthly Payroll Compilation & Finalization Lock**
  - Navigate to `/payroll` and compile a draft for the current month.
  - Verify that staff salaries decompose according to the 63/17/10/5/5 formula.
  - Verify that EOBI (1% employee, 5% employer) is calculated correctly.
  - Click **Finalize Payroll**. Confirm modal confirmation appears.
  - Confirm that after finalization, salary adjustment inputs are disabled/read-only.
  - Click **Disburse Bank**. Confirm a balanced **BPV** voucher is generated in `/daybook`.

- [ ] **TC-FIN-06: Sub-Ledger Posting Audit Health Transitions**
  - On a fresh testbed, record an expense without checking "Post to Daybook".
  - Open `/fee-reports?tab=rollup`.
  - Verify that the Sub-Ledger Audit card flags the gap as **ACTION_REQUIRED** or **WARNING**.
  - Navigate to `/daybook`, post the corresponding voucher, and return to the rollup tab.
  - Verify that the audit status transitions to **HEALTHY** (green checkmark).

- [ ] **TC-FIN-07: CSV Export Security & Formatting**
  - On `/expense-management` and `/payroll`, trigger CSV exports.
  - Open the CSV files in a text editor.
  - Verify that the file begins with the UTF-8 BOM (`\xEF\xBB\xBF`).
  - Verify that any cell containing formulas (e.g. starting with `=`, `+`, `-`, `@`) has a prepended single quote (`'`) to neutralize CSV injection.

---

## 8. Developer Bug-Finding & Architectural Checklist

When reviewing code, implementing new features, or reviewing pull requests in the finance domain, engineers must enforce these eight mandatory rules:

1. **Strict Multi-Tenant Scoping (`institution_id`)**
   - *Rule*: Every single `SELECT`, `INSERT`, `UPDATE`, and `DELETE` query across `fee_*`, `expense_*`, `staff_payroll_*`, and `accounting_*` tables **must** include `institution_id = ?`.
   - *Check*: Look for queries joining tables without scoping both sides (e.g. `JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id`).

2. **Zero Native Browser Dialogs**
   - *Rule*: Never write `alert()`, `confirm()`, or `prompt()`.
   - *Check*: Use `showToast(msg, 'success'|'error')` for notices and `smartConfirm(msg, callback)` for confirmations.

3. **100% Prepared SQL Statements**
   - *Rule*: Zero string concatenation in SQL queries.
   - *Check*: Search for `$conn->query("... $var ...")`. All user and session variables must be bound via `$stmt->bind_param()`.

4. **Atomic Transactions with Guaranteed Rollback**
   - *Rule*: State-changing operations touching multiple tables (e.g. marking an expense paid AND posting a Daybook voucher) must be wrapped in `$conn->begin_transaction()`, `try { ... $conn->commit(); } catch { $conn->rollback(); }`.
   - *Check*: If voucher insertion fails, ensure the expense status does not remain `paid` while unvouchered.

5. **Idempotency & Duplicate Prevention**
   - *Rule*: Automated hooks from external modules must prevent duplicate voucher creation.
   - *Check*: Verify that `accounting_vouchers` has a composite unique key on `(institution_id, source_module, source_id)` and uses `SELECT ... FOR UPDATE` locking during post operations.

6. **Formula-Safe CSV Exports**
   - *Rule*: Any user-supplied text exported to CSV must be sanitized against spreadsheet formula injection.
   - *Check*: Verify that `preg_match('/^[=\+\-\@\t\r]/', $val)` prepends a single quote (`'`) and the output streams `\xEF\xBB\xBF` (UTF-8 BOM).

7. **Product Neutrality**
   - *Rule*: Never hardcode customer-specific names (e.g. "Bank Alfalah", "SBTE", "Jinnah Polytechnic") into core controllers, service classes, or templates.
   - *Check*: Labels must be derived from institution settings or generic classification helpers (e.g. `FeeService::classifyFeeCategory()`).

8. **Thin Controller Pattern**
   - *Rule*: Controllers (`student_management/*.php`) must only check permissions, authenticate CSRF, parse input, call a domain service method, and load the view. Zero SQL or business math in controllers.

---

## 9. Product Roadmap & Remaining FoxPro Parity Milestones

ScholarAIMS has achieved **100% completion of Phase 6 (Finance Parity)**, including:
- Phase 6.1: Standalone Expense Management & Period Reports
- Phase 6.2: Payroll Statutory & Compilation Reports (EOBI/SESSI/Tax)
- Phase 6.3: Cross-Module Finance Overview & Rollup Dashboard
- Phase 6.4: Annual Statutory Returns & Section 149 Tax Certificates
- Phase 6.5: Advanced Vendor/Supplier Management with Daybook Auto-Posting

### Upcoming Development Milestones (From `foxpro_updates.md`)
The remaining legacy FoxPro migration backlog focuses on academic evaluation and historical data warehousing:

1. **Technical Board & Sessional Examination Parity**
   - Multi-component evaluation engine: Theory, Practical, and Sessional continuous assessment.
   - Configurable board grading scales, grace marks rules, and official gazette sheet compilation.
   - Automated admit card exam clearance tied to fee clearance and minimum attendance thresholds.

2. **Legacy DBF / FoxPro Automated ETL Migration Pipeline**
   - Server-side parser for legacy FoxPro database files (`STUDENT.DBF`, `VOUCH.DBF`, `FEE.DBF`, `SALARY.DBF`).
   - Staging table validation, field mapping dictionary, and automated data import tooling with conflict detection.

3. **Historical Data Archiving & Multi-Decade Ledger Warehousing**
   - High-performance database indexing and historical data partitioning to allow 10+ year student ledger lookups without degrading active session operational speed.

---
*End of Finance Training & Operations Guide. For technical architecture questions, consult [`PROJECT_CONTEXT.md`](file:///c:/xampp/htdocs/scholaraims/docs/PROJECT_CONTEXT.md) and [`AGENTS.md`](file:///c:/xampp/htdocs/scholaraims/AGENTS.md).*

