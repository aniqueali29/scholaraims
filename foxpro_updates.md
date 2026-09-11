# FoxPro Finance Updates & Feature Parity Guide

_Last updated: 2026-09-07_

This file tracks how the legacy Visual FoxPro finance workflows map into ScholarAIMS and what still needs to be implemented. It complements `foxpro.md`, `logic_foxpro.md`, and `issue.md`.

## Purpose

The goal is not to copy one college's FoxPro setup exactly. The goal is to preserve the strong operational logic from FoxPro and rebuild it as configurable, tenant-scoped ScholarAIMS product behavior.

Every finance feature must follow the project baseline:

- Thin controller -> domain service -> view partials.
- 100% prepared SQL.
- Every query scoped by `institution_id`.
- CSRF on state-changing endpoints.
- No native `alert()`, `confirm()`, or `prompt()`.
- No inline styles or inline event handlers in touched UI.
- Fresh-install schema and migrations must stay aligned.

## Current Finance Parity Snapshot

| FoxPro area | Legacy source | ScholarAIMS current coverage | Status | Notes |
| :--- | :--- | :--- | :--- | :--- |
| Staff payroll gross split | `employee.dbf`, `salary.dbf` | `includes/PayrollService.php` | Implemented | Supports configurable 63/17/10/5/5 style salary allocation. |
| Payroll monthly run | `salary.dbf`, payroll forms/reports | `PayrollService.php`, `student_management/payroll.php`, payroll views/assets | Implemented | Draft/final payroll lifecycle exists with duplicate finalization protection. |
| EOBI employee/employer split | `sessi_eobi.scx`, `eobi.frx` | `PayrollService.php`, EOBI slabs/settings | Implemented | Employee/employer contribution engine exists with effective policy slabs. |
| Payroll disbursement accounting | Payroll/bank/cash reports | `PayrollService.php`, `DaybookService.php` | Implemented | Payroll finalization posts CPV/BPV style daybook vouchers through automated hooks. |
| Fee plan/invoice engine | `fee.dbf`, `other_fee.dbf` | `includes/FeeService.php` | Implemented | Fee plans, invoices, payments, discounts, late fees, bulk operations, and reports exist. |
| Direct-entry/lateral fee handling | `direct2ndyear.scx`, fee schedule fields | `FeeService.php`, `fee_plan_items` metadata | Implemented | Uses `academic_year_no`, `installment_no`, and `skip_for_direct_entry` instead of hardcoded FoxPro year rules. |
| Challan numbering | `voucher.scx`, `voucher_mas.dbf` | `FeeService.php`, `fee_challan_sequences`, institution challan settings | Implemented | Supports configurable sequence scope and serial pattern instead of hardcoding Bank Alfalah format. |
| Printable challan layout | `voucher1.frx` | fee print views/CSS | Implemented | Supports configurable copy labels and line padding. |
| Fee payment daybook hook | Cash/bank receipt flows | `FeeService.php`, `DaybookService.php` | Implemented | Fee payments post CRV/BRV vouchers with source duplicate protection. |
| Daybook vouchers | `vouch.dbf`, `cash_rec.scx`, `bank_rec.scx` | `DaybookService.php`, `student_management/daybook.php` | Implemented | CRV, BRV, CPV, BPV, JV, voucher types, account heads, cashbook/bankbook summary. |
| Balanced voucher posting | Daybook ledger | `DaybookService.php` | Implemented | Debit/credit validation, transaction use, tenant-scoped voucher numbering, duplicate source guard. |
| Admit card fee blocking | `exam_3rd_conv_print.scx` | `includes/ExamPolicyService.php` | Implemented | Configurable clearance rules tied to fee heads/invoice balances. |
| SBTE/session marks policy & results | `sessional.scx`, `marks.scx`, `result.scx` | `ExamPolicyService.php`, `ExamResultService.php`, `exam_results.php` | Implemented | Continuous sessional assessment, board written & practical marks entry, 20/80 and 40/60 weighted compilation, grace marks engine, withheld/absent flags, result gazette, and multi-tenant isolation. |
| Staff loans/advances | `ADVANCE.DBF`, `loan.DBF`, `tax_leaves.DBF` | `PayrollService.php`, payroll Loans & Advances tab, `staff_loan_accounts`, `staff_loan_recoveries` | Implemented | Tenant-scoped loan/advance accounts with manual recoveries, pause/resume, and ledger tracking. |
| Excess leave deduction | `tax_leaves.DBF` | `PayrollService.php`, `payroll_settings`, `staff_payroll_month_adjustments` | Implemented | Configurable salary day divisor (default 30), paid leave allowance, gross or basic basis, tenant-scoped month adjustments, and manual override guard. |
| Late joining deduction | `tax_leaves.DBF` | `PayrollService.php`, `users.joining_date` | Implemented | Automatic pro-ration from join date (deducts non-worked pre-joining days) using configured divisor and basis. |
| SESSI statutory workflow | `sessi_eobi.scx` | `PayrollService.php`, `payroll_sessi_policies`, payroll views/assets | Implemented | Tenant-scoped SESSI policies (fixed/gross/basic basis, wage ceiling, dual employee/employer rates), staff eligibility/override, monthly schedule, and compilation integration. |
| Bank scroll import/reconciliation | bank challan/payment workflow | `FeeService.php`, `student_management/fees.php`, Bank Scroll tab/views/assets, `fee_bank_scroll_batches`, `fee_bank_scroll_rows` | Temporarily Retired from UI | Tenant-scoped CSV upload, alias header parsing, staged matching engine, exception CSV export, and FeeService::recordPayment() posting with Daybook BRV hooks. *(Temporarily retired from active UI and navigation entry points; backend handlers safely disabled; tables dormant for existing installs)* |
| Finance reports hub: collection and defaulters | `VOUCHER102`, `voucher_mas`, fee ledgers | `/fee-reports`, `FeeService::getPaymentReport()`, fee report partials | Implemented / Phase 1 complete | Reports billed, collected, discounts, outstanding, collection rate, payment methods, detailed collections, and active-session outstanding/defaulter rows. |
| Finance reports hub: bank reconciliation analytics | Bank Alfalah challan/payment workflow | `/fee-reports` Bank Reconciliation tab, `fee_bank_scroll_batches`, `fee_bank_scroll_rows` | Implemented / Phase 2 complete | Reports bank scroll amount, proven captured bank-transfer posted amount, unreconciled difference, batch/row statuses, exceptions, and unmatched rows. |
| Finance reports hub: other fees and fee-head categories | `other_fee.dbf`, `other_fee_ii.dbf`, `other_name.DBF`, SBTE/board fee reports | `/fee-reports` Other Fees / Fee Heads tab, `fee_invoice_items`, `FeeService::getPaymentReport()` | Implemented / Phase 4 complete | Normalized `fee_invoice_items` ledger. Rollup prefers item rows with graceful fallback to title for legacy invoices. Reports declare `is_line_itemized = true`, `'mixed'`, or `false`. |
| Finance reports hub: general ledger & daybook analytics | `vouch.dbf`, `cash_rec`, `bank_rec`, balance sheets | `/fee-reports` General Ledger tab, `DaybookService.php`, `FeeService.php` | Implemented / Phase 5 complete | Trial Balance with debit/credit double-entry reconciliation, Cash Book, Bank Book, Voucher Summary (CRV/BRV/CPV/BPV/JV), Fee Collection Reconciliation, and Receivable Aging. |
| Cheque payroll register/export | `salary72.frx` legacy parity | `PayrollService.php`, `StaffService.php`, `student_management/export_payroll.php`, payroll views/assets | Implemented | Tenant-scoped cheque register query, separate bank/cheque disbursement tabs, formula-sanitized CSV export, formal signature layout, and dedicated Daybook BPV hooks (`payroll_run_cheque`). |
| Standalone expense tracking & reports | operational expense ledgers, petty cash | `FeeService.php`, `student_management/expense_management.php`, `modal_expense.php`, `tab_expenses.php` | Implemented / Phase 6.1 complete | Standalone module with period/category filters, KPI metrics, 6-month monthly trend bar chart, category breakdown with progress bars, top outflows, and formula-protected CSV export. |
| Payroll statutory & compilation reports | `salary.dbf`, `sessi_eobi.scx`, tax registers | `PayrollService.php`, `student_management/payroll.php`, `tab_reports.php` | Implemented / Phase 6.2 complete | Unified statutory schedule (EOBI/SESSI/Tax splits), disbursement mode distributions (Bank/Cash/Cheque), cycle status badges, and formula-protected CSV export. |
| Cross-module finance rollup & executive overview | FoxPro executive balance sheets, income/exp summaries | `FinanceOverviewService.php`, `student_management/fee_reports.php`, `rollup_tab.php` | Implemented / Phase 6.3 complete | Executive 6-KPI overview, collections vs payroll vs expenses cashflow surplus/margin, sub-ledger Daybook posting health matrix, and CSV/PDF export. |
| Annual statutory returns & tax withholding certificates | `sessi.frx`, `annual_eobi.frx`, tax certs | `PayrollService.php`, `student_management/payroll.php`, `tab_annual.php` | Implemented / Phase 6.4 complete | Section 149 Income Tax withholding certificates, 12-month calendar progression matrix, staff-wise annual EOBI and SESSI returns with finalized cycle filtering and draft warnings. |
| Advanced vendor/supplier expense workflow | supplier ledgers, voucher posting, multi-item bills | `ExpenseService.php`, `student_management/expense_management.php`, `tab_vendors.php`, Daybook | Implemented / Phase 6.5 complete | Tenant-scoped vendor master, multi-item bill itemization with exact reconciliation, approval lifecycle (draft/submitted/approved/rejected/paid), Daybook CPV/BPV auto-posting, and formula-safe CSV export. |
| Separation of Online Admissions vs Exams & IDs | FoxPro modular separation | `app_context.php`, `ModuleService.php`, `sidebar.php`, `registration_builder.php`, `roll_number_settings.php` | Implemented | Decoupled admit cards and roll numbering from online registration; separated Online Admissions from Exams & IDs across navigation, permissions, headers, and routes. |


## Completed Productization Updates

### Fee & Challan Engine

ScholarAIMS now treats the old Bank Alfalah and four-copy challan model as an institution preset, not as a product-wide hardcode.

Current product behavior includes:

- Institution-level challan settings.
- Configurable challan copy labels.
- Configurable line-item padding for print alignment.
- Configurable challan serial pattern.
- Dedicated challan sequence scopes: invoice, institution, year, or session.
- Fee plan metadata for installment number and academic year.
- Direct-entry skip rules through fee-plan item configuration.
- Tenant-scoped invoice/payment queries.
- Daybook voucher hooks for fee payments.

### Payroll & EOBI

Current product behavior includes:

- Configurable gross salary allocation percentages.
- EOBI slabs with employee and employer shares.
- EOBI exemption handling.
- Staff salary structures.
- Monthly payroll generation and finalization.
- Disbursement modes: Bank, Cash, Cheque.
- Automated accounting hooks for payroll disbursement.
- Duplicate finalization protection.

### Accounting & Daybook

Current product behavior includes:

- Tenant-scoped account heads.
- Configurable voucher types.
- CRV, BRV, CPV, BPV, and JV support.
- Cashbook and bankbook impact flags.
- Balanced voucher posting.
- Source-module/source-id duplicate prevention.
- Immutable voucher numbering.
- Daily filtered daybook view.
- Automated account mappings for fee and payroll hooks.

### Exam Fee Clearance

Current product behavior includes:

- Configurable admit-card clearance policies.
- Fee-head and invoice-balance based blocking.
- Grace rules and assessment weighting at policy level.
- Tenant-scoped eligibility checks.

### Finance Reports & Analytics Hub

The `/fee-reports` page has been expanded into a phased Finance Reports & Analytics hub while keeping controllers thin and report logic in `FeeService::getPaymentReport()`.

Completed phases:

1. **Phase 1 — Fee Collections + Outstanding / Defaulters**
   - Keeps the original detailed collection report.
   - Adds KPI cards for Total Billed, Total Collected, Discounts Granted, Outstanding Balance, and Collection Rate.
   - Filters collections by actual `fee_payments.payment_date`, not invoice creation timestamp.
   - Reports outstanding balances from unpaid/partial/overdue active-session invoices without incorrectly limiting them to the selected collection date range.
   - Adds defaulter rows with student, roll number, class/program, challan/consumer number, due date, billed/paid/discount/balance, overdue days, and status.
   - Adds payment method breakdown and invoice title billing-basis breakdown.

2. **Phase 2 — Bank Reconciliation / Bank Scroll Reporting**
   - Adds a Bank Reconciliation tab inside `/fee-reports`.
   - Reports total bank scroll amount, realized/posted amount, and unreconciled difference.
   - Uses bank statement/payment date basis: `COALESCE(fee_bank_scroll_rows.paid_date, fee_bank_scroll_batches.statement_date)`.
   - Keeps unmatched, duplicate, invalid, and exception rows visible even when no invoice joins.
   - Counts posted amount only when a linked `fee_payments` row is both `captured` and `bank_transfer`, so voided/non-captured payments cannot inflate realized bank collections.

3. **Phase 3 — Other Fees / Board & Exam / Fee-Head Category Analytics**
   - Adds an Other Fees / Fee Heads tab inside `/fee-reports`.
   - Reports category analytics from current schema using `fee_invoices.title`.
   - Shows gross billed, discounts, net billed, paid to date, outstanding balance, and collection rate per category.
   - Classifies invoice titles into `tuition_academic`, `other_auxiliary`, and `sbte_board` buckets using conservative title matching.
   - Clearly labels the basis as invoice-title/category reporting and declares `is_line_itemized = false`.
   - Product-neutralized display helper `FeeService::getCategoryLabel($categoryType, $boardLabel)` and `ExamPolicyService::resolveBoardLabel($conn, $instId)` bind configured board labels (e.g. `{configured board label} & Exam Fees`, defaulting to `Board & Exam Fees`) across views, reports, and metadata without hardcoding institute-specific wording.

Current finance report basis labels:

- Collections: payment-date basis.
- Outstanding/Defaulters: active-session open-balance basis.
- Bank Reconciliation: bank statement/payment-date basis.
- Other Fees / Fee Heads: invoice-created-date and invoice-title/category basis.

Remaining phase for the finance reporting hub:

1. **Phase 6 — Expenses, Payroll, and Statutory Reports**
   - Add operational expense reports.
   - Add payroll summary and disbursement analytics.
   - Add EOBI, SESSI, and income tax reporting dashboards/exports.
   - Keep these under their correct module boundaries unless a product decision intentionally folds summaries into the finance hub.

Before starting Phase 6, the combined worktree should remain green across the Finance Settings, Fee Reports, Bank Reconciliation, Fee Heads, Payroll, and browser QA suites. Do not package a release until the full dirty-tree review and release checklist pass.

## Current FoxPro Work Status

FoxPro finance parity for operational billing, payroll, statutory deductions, daybook posting, bank scroll reconciliation, fee itemization, general ledger analytics, and Phase 6 comprehensive financial analytics (expense reports, payroll/statutory monthly dashboards, cross-module rollup, annual statutory returns & tax certificates, and advanced vendor/supplier expense management) is now **100% implemented and verified** for ongoing v4.3.0 release-candidate work. Remaining FoxPro backlog items consist of non-finance domains: SBTE exam/sessional mark workflows, automated ETL pipeline, historical archives, and non-finance report layouts.

### Completed Finance Parity

These areas have been implemented in ScholarAIMS with tenant scoping, prepared SQL, CSRF-protected state changes, modern UI feedback, and proportional automated tests:

- Staff payroll gross salary split and monthly payroll run lifecycle.
- EOBI employee/employer contribution workflow.
- SESSI statutory workflow and monthly schedules.
- Income tax withholding engine with configurable slabs.
- Excess leave and late joining deduction workflow.
- Staff loans/advances with manual recovery, payroll auto-recovery, pause/resume, settlement, rollback safety, and audit-safe recovery rows.
- Fee plan, invoice, challan, discount, installment, late-fee, payment, and void lifecycle.
- Bank scroll upload, staged reconciliation, exception export, and approved posting.
- Accounting daybook, chart of accounts, voucher types, CRV/BRV/CPV/BPV/JV posting, cashbook/bankbook impact flags, and automated accounting hooks.
- Bank payroll schedule and cheque payroll register/export (`salary60.frx` / `salary72.frx` parity).
- Finance print/export hardening, browser regression coverage, performance indexes, pagination/event-listener fixes, modal responsiveness, and shared toast/confirmation polish.
- Finance Reports & Analytics Phases 1-3:
  - Fee Collections + Outstanding/Defaulters.
  - Bank Reconciliation / Bank Scroll reporting.
  - Other Fees / Board & Exam / Fee Heads category analytics using invoice-title basis.

### Remaining FoxPro Backlog

These items are intentionally left for later work and should not block the completed finance modernization sign-off.

#### P1 — Finance Reports Phase 4: True Fee Itemization

Current status: **Planned / schema decision needed**.

The current Other Fees / Fee Heads report is intentionally invoice-title/category based. It does not yet provide true per-challan line-item reporting because the current schema does not include a dedicated `fee_invoice_items` table linked to `fee_invoices.id`.

Remaining behavior to implement or verify:

- Create a tenant-scoped `fee_invoice_items` ledger table through a migration.
- Backfill or derive invoice item rows for existing invoices where possible.
- Add an institutional fee-head catalog inspired by FoxPro `other_name.DBF`, `counter_fee_name`, and `voucher_other_name`.
- Preserve discount, paid-to-date, balance, and collection-rate reconciliation per item/head.
- Keep invoice totals equal to the sum of itemized heads.
- Add print/export support for per-challan itemization.
- Add tests proving tenant isolation, session scoping, item rollups, and backwards compatibility with existing invoice records.

Suggested starting files:

- `logic_foxpro.md`
- `foxpro.md`
- `includes/FeeService.php`
- `student_management/fee_reports.php`
- `student_management/views/fee_reports/fee_heads_tab.php`
- `install/schema.sql`
- `includes/migrations/list/*`
- `tests/test_fee_heads_report.php`
- `tests/test_finance_reconciliation_and_lifecycle.php`

#### P1 — Finance Reports Phase 5: General Ledger / Daybook Analytics

Current status: **Implemented and verified**.

Implemented behavior:

- **Trial Balance**: Grouped by account head, computes starting balance, period debits/credits, closing balances, and guarantees double-entry mathematical reconciliation (`total_debit == total_credit`, `is_balanced = true`).
- **Cash Book**: Tracked via `is_cash_account = 1` and posted vouchers. Computes opening balance, receipts (Dr), payments (Cr), running balances, and closing balance.
- **Bank Book**: Tracked via `is_bank_account = 1` and posted vouchers. Computes opening balance, receipts (Dr), payments (Cr), running balances, and closing balance.
- **Voucher Summary**: Grouped by voucher type (CRV, BRV, CPV, BPV, JV), showing counts, debits, credits, and net movements.
- **Fee Collection Reconciliation**: Purely read-only reconciliation comparing captured fee payments to posted Daybook vouchers linked via `source_module = 'fee_payment'`. Accurately detects `reconciled`, `missing_voucher`, `duplicate_voucher`, `amount_mismatch`, `date_mismatch`, and `voided_voucher` without database mutation.
- **Receivable Aging**: Buckets open fee receivables into Current (<= 0 days), 1-30 Days, 31-60 Days, 61-90 Days, and 90+ Days with active-session scoping and aging distribution visualization.
- **Document Previews & Exports**: Added CSV/PDF export endpoints in `PreviewService.php` with formula injection protection (`'` prefix on formula triggers).
- **Automated Tests**: Unit & domain service tests in `tests/test_ledger_reports.php` and Playwright E2E browser suite in `tests/e2e/specs/47_ledger_reports_browser_qa.spec.js`.

#### P1 — Finance Reports Phase 6: Expenses, Payroll, and Statutory Dashboards

Current status: **Implemented and verified (Phases 6.1 to 6.5 complete)**.

Completed in Phase 6.1 (Expense Reports & Category Analytics):
- **Dedicated Expense Reports**: Added directly inside the standalone Expense Management module (`student_management/expense_management.php`).
- **Domain Service Layer**: `FeeService::getExpenseReport()` supporting period presets (`today`, `this_week`, `this_month`, `this_year`, `all`, `custom`), category filtering, summary KPIs (`total_amount`, `avg_amount`, `max_amount`, `count`), category breakdown with percentages, trailing 6-month monthly spending trend (anchor-calculated to prevent day 31 month-rollover bugs), and top 5 highest outflows.
- **Visual Analytics**: Interactive 6-month spending trend bar chart powered by locally vendored Chart.js (`assets/vendors/chart.js/chart.umd.js`) with accessible data fallback grid; category breakdown card with animated progress bars.
- **Period & Category Filtering**: Quick preset selector, category dropdown, dynamic start/end date inputs, and active filter criteria indicator.
- **Sanitized CSV Export**: `FeeService::exportExpensesCsv()` with UTF-8 BOM, report metadata summary, and formula injection protection (`'` prefix on `=`, `+`, `-`, `@`, `\t`, `\r`).
- **Clean Separation & Verification**: Completely decoupled from Fee Management (`fees.php`), preserving `#expenseModal` and full expense record tracker; verified via `tests/test_expense_separation.php`, `tests/test_expense_reports.php`, and Playwright E2E spec `48_expense_management_separation.spec.js`.

Completed in Phase 6.2 (Payroll & Statutory Reports):
- **Payroll & Statutory Hub**: Added inside `student_management/export_payroll.php` providing comprehensive monthly payroll run summaries.
- **Statutory Tracking**: Staff-wise schedules for EOBI, SESSI, and Income Tax deductions with monthly employer/employee contribution breakdowns.
- **Disbursement Analytics**: Visual and tabular breakdown across Bank Transfer, Cash, and Cheque payment modes.
- **Reporting & Exports**: Filter by single payroll run or date range; formula-injection protected CSV exports for statutory submissions.
- **Verification**: Verified via `tests/test_payroll_reports.php` and Playwright E2E spec `49_payroll_reports_browser_qa.spec.js`.

Completed in Phase 6.3 (Cross-Module Finance Rollup Dashboard):
- **Executive Finance Overview**: Added dedicated Rollup tab in `student_management/fee_reports.php` unifying Student Fees, Operational Expenses, and Staff Payroll.
- **Domain Service Layer**: `FinanceOverviewService::getFinanceOverview()` computing Net Operating Surplus, Collection vs Outflow ratios, and monthly financial trends.
- **Multi-Account Reconciliation**: Audits discrepancies between recorded fee collections and accounting daybook vouchers.
- **Verification**: Verified via `tests/test_finance_overview_report.php` and unit/integration suites.

Completed in Phase 6.4 (Annual Statutory Returns & Tax Certificates):
- **Annual Returns Hub**: Full annual statutory returns for EOBI, SESSI, and Withholding Tax across fiscal/calendar years.
- **Staff Tax Certificates**: Official salary and tax deduction certificates for employees with employer NTN and verifiable breakdowns.
- **Audit-Safe Metrics**: Excludes draft/unfinalized runs from official figures while highlighting pending compliance warnings.
- **Verification**: Verified via `tests/test_annual_statutory_reports.php` and Playwright E2E spec `50_annual_statutory_and_tax_certificates.spec.js`.

Completed in Phase 6.5 (Advanced Vendor/Supplier Expense Management):
- **Vendor / Supplier Master**: Tenant-scoped supplier directory with duplicate name guard per institution, active/inactive status toggle, and soft deactivation protection when linked to existing expenses (`expense_vendors`).
- **Multi-Item Supplier Bills**: Itemized bill line items (`expense_items`) supporting multi-row entry (description, category, amount) with exact header reconciliation and real-time total locking.
- **Approval Workflow**: Expense lifecycle statuses (`draft`, `submitted`, `approved`, `rejected`, `paid`). Operational outflows count only `approved` and `paid` bills; `draft` and `submitted` bills surface as pending risk warnings.
- **Daybook CPV / BPV Auto-Posting**: One-click voucher generation mapping Cash expenses to CPV and Bank/Online/Cheque expenses to BPV, guarded with duplicate prevention and atomic rollback on failure.
- **Integrated Reporting & Exports**: Updated `ExpenseService`, `FeeService`, and `FinanceOverviewService` to reflect approved-only totals and pending warnings; formula-safe CSV export with vendor names and bill numbers.
- **Verification**: Verified via `tests/test_advanced_expense_management.php`, regression suites (`test_expense_reports.php`, `test_finance_overview_report.php`), and Playwright E2E spec `51_vendor_expense_workflow.spec.js`.

#### P1 — SBTE Examination & Sessional Marks Full Module

Current status: **Partial / policy-level implemented**.

Existing coverage includes configurable exam/admit-card policies through `includes/ExamPolicyService.php`, including fee-clearance style blocking and grace/weighting policy foundations. Full FoxPro parity still needs a dedicated product pass.

Remaining behavior to implement or verify:

- Sessional marks entry workflow.
- SBTE 20% sessional + 80% board result calculation.
- Practical/theory alternate weighting where required.
- Board exam marks entry/import.
- Pass/fail/absent/withheld/grace/not-entered result states.
- Grace marks application with raw marks and grace stored separately.
- Admit card/defaulter clearance UI and reports.
- Tenant-scoped exam result reports and print/export flows.

Suggested starting files:

- `logic_foxpro.md`
- `foxpro.md`
- `includes/ExamPolicyService.php`
- `includes/PerformanceService.php`
- `student_management/performance_ajax.php`
- `student_management/views/performance/*`
- `student_management/assets/js/performance.js`
- `student_management/assets/css/performance.css`
- `student_management/views/settings/components/academic_risk_policy.php`
- `includes/migrations/list/m049_exam_policy_settings.php`
- `tests/test_exam_policy_service.php`

#### P2 — Automated FoxPro ETL Pipeline

Current status: **Dry-run tooling exists / full import parity pending**.

Existing files include `tools/migrate_foxpro_to_mysql.php` and `tests/test_foxpro_etl_dry_run.php`. A later phase should decide which legacy tables are imported into live customer databases and which remain archival/reference-only.

Remaining behavior to implement or verify:

- DBF import coverage for selected FoxPro domains.
- CP1252/OEM encoding conversion into UTF-8.
- FoxPro soft-deleted record filtering.
- Legacy-to-modern ID mapping tables or reports.
- Tenant-safe import mode.
- Dry-run summary showing inserted, skipped, invalid, duplicate, and unmapped rows.
- Rollback-safe real import mode if approved.

Suggested starting files:

- `logic_foxpro.md`
- `foxpro.md`
- `tools/migrate_foxpro_to_mysql.php`
- `tests/test_foxpro_etl_dry_run.php`
- `includes/FeeService.php`
- `includes/PayrollService.php`
- `includes/RollNumberService.php`
- `includes/ExamPolicyService.php`

#### P2 — Historical Student/Fee/Payroll Archive Migration

Current status: **Pending product decision**.

FoxPro contains large historical datasets, including old admissions, old fee registers, and payroll archives. ScholarAIMS has active operational modules, but historical import/display requirements need a separate decision because they affect storage size, search performance, and report UX.

Decision needed later:

- Import full history into active tables, import into archive tables, or keep as external reference.
- Which old reports must remain searchable by student, staff, roll number, challan number, month, and year.
- Whether imported legacy records are editable, read-only, or locked audit records.

#### P3 — Legacy Report Parity Beyond Finance

Current status: **Pending inventory**.

FoxPro contains many `.frx` report layouts. Finance-critical print/export flows are modernized, but non-finance report parity still needs a scoped report inventory.

Remaining behavior to review later:

- Board/exam statutory reports.
- Admission/register reports.
- Student certificate/recommendation/verification letters.
- Staff HR reports outside payroll finance.
- Any government/statutory reports not already covered by payroll/EOBI/SESSI.

## Resume Guide for Later FoxPro Work

When FoxPro work resumes, start with the backlog item selected by product priority. Do not reopen completed finance phases unless a bug is reported.

Recommended next feature when ready:

1. **SBTE Examination & Sessional Marks Full Module** — highest product value remaining.
2. **Automated FoxPro ETL Pipeline** — required if legacy data must be imported into new installations.
3. **Historical Archive Migration** — only after deciding archive vs active-table strategy.
4. **Legacy Report Parity Inventory** — convert only reports that are still operationally useful.

Baseline commands for any resumed FoxPro phase:

```powershell
C:\xampp\php\php.exe -l <touched PHP file>
node -c <touched JS file>
git diff --check
C:\xampp\php\php.exe tests/test_endpoint_security_guards.php
```

For finance regression safety after touching shared finance code:

```powershell
C:\xampp\php\php.exe tests/test_finance_reconciliation_and_lifecycle.php
C:\xampp\php\php.exe tests/test_payroll_and_eobi_lifecycle.php
C:\xampp\php\php.exe tests/test_automated_accounting_hooks.php
cd tests/e2e
npm.cmd test -- --project=chromium specs/40_finance_browser_regression_pack.spec.js
```

## Next Recommended Task

FoxPro parity work is **paused**. Continue with the next user-selected product task.

If the next task is release-focused, run **Production Distribution & Packaging Verification** using `tools/build_release_package.php` and `RELEASE_CHECKLIST.md`.

If the next task is feature-focused, start from the paused backlog above, preferably **SBTE Examination & Sessional Marks Full Module**.
## Update Log

### 2026-09-08 — Module E: SBTE Examination & Sessional Marks Hardening & Review Fixes

Completed hardening, isolation checks, and review fixes for the Exam & Sessional Marks module:

- **Schema Canonicalization**:
  - Reconciled `install/schema.sql` so that `exam_policies`, `exam_policy_components`, `admit_card_clearance_rules`, and `examination_results` have exactly one canonical table definition, index block, and `AUTO_INCREMENT` block.
  - Removed duplicate `CREATE TABLE` blocks.
- **Fail-Closed Academic Session Validation**:
  - Hardened `ExamResultService::saveMarks()` and `ExamResultService::getSubjectRoster()` to verify `academic_session_id` belongs to the requesting institution via `SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1`.
  - Blocks cross-tenant or invalid session IDs before any mark upsert or roster query.
- **Precision Subject Roster Selection**:
  - Refined `ExamResultService::getSubjectRoster()` to filter by `class_name`, `section`, and `technology_id` when populated on the subject.
  - Ensures students in other sections or technologies are not over-selected, while unrestricted subjects (where section/tech is empty or null) retain valid enrolled students.
- **Policy Save Response & Edit Flow Parity**:
  - Updated `ExamPolicyService::savePolicy()` to safely read `$policyId = (int)($data['id'] ?? ($data['policy_id'] ?? 0))` and return `['success' => true, 'id' => $policyId, 'policy_id' => $policyId]`.
  - Updated `student_management/exam_results_ajax.php` to propagate both `id` and `policy_id`.
  - Updated `student_management/assets/js/exam_results.js` to populate `currentPolicy` in the modal on edit, transmit `policy_id`, and update the existing policy dropdown option without creating duplicates.
- **Verification & Test Suite**:
  - Added test assertions to `tests/test_exam_result_service.php` covering session tenant validation, section/technology roster filtering, `savePolicy` returning `policy_id`, and in-place policy edits. All 30+ assertions passed.
  - Passed route security audit (`tools/audit_route_security.php`), PHP/JS linter checks, and Playwright E2E spec `specs/31_exam_results_and_sessional_marks.spec.js`.

### 2026-09-07 — Finance Reports & Analytics Hub Phases 1-3 Consolidation

Completed and consolidated the first three Finance Reports & Analytics phases under the existing `/fee-reports` hub:

- **Phase 1 — Fee Collections + Outstanding / Defaulters**:
  - Expanded the old collection-only report into a richer fee recovery page.
  - Added KPI cards for Total Billed, Total Collected, Discounts Granted, Outstanding Balance, and Collection Rate.
  - Fixed collection reporting to use actual payment date (`fee_payments.payment_date`) while keeping system recorded timestamp visible for audit context.
  - Fixed outstanding logic so active unpaid/partial/overdue balances are not incorrectly limited by invoice creation date.
  - Added Outstanding & Defaulters table with student, roll number, class/program, challan/consumer number, due date, total, paid, discount, balance, overdue days, and status.
  - Added payment method breakdown and invoice title billing-basis breakdown.
- **Phase 2 — Bank Reconciliation / Bank Scroll Reporting**:
  - Added Bank Reconciliation tab to `/fee-reports`.
  - Reports total bank scroll amount, total realized/posted amount, and unreconciled difference.
  - Uses statement/payment date basis with `COALESCE(fee_bank_scroll_rows.paid_date, fee_bank_scroll_batches.statement_date)`.
  - Keeps unmatched, duplicate, invalid, and exception rows visible without requiring invoice joins.
  - Hardened posted amount calculation so only captured `bank_transfer` rows linked through `posted_payment_id` count as realized posted money.
  - Added regression coverage proving voided/non-captured linked payments do not reduce the unreconciled difference.
- **Phase 3 — Other Fees / SBTE / Fee Heads Category Analytics**:
  - Added Other Fees / Fee Heads tab to `/fee-reports`.
  - Reports gross billed, discount, net billed, paid to date, outstanding, and collection rate by invoice title/category.
  - Classifies invoice-title categories into tuition/academic, other/auxiliary, and SBTE/board buckets.
  - Explicitly documents the honest schema boundary: current reporting is invoice-title/category based and returns `is_line_itemized = false`; true per-challan line items are reserved for Phase 4.
- **Finance Settings Consolidation Context**:
  - Finance settings were consolidated into a dedicated Finance Settings page.
  - Regression coverage verifies voucher/bank, challan print, salary policy, EOBI, SESSI, income tax, and data import sections do not wipe each other's values.
- **Browser QA / UI Consolidation Fixes**:
  - Empty-state shortcut buttons now use `data-empty-filter`, preventing selector collisions with primary reporting-period buttons.
  - Empty-state titles now use `<div class="sa-table-empty-title">`, preventing heading selector collisions in tab panes.
  - Fee Heads desktop table was compacted to remove horizontal overflow at 1280px desktop width.
  - Temporary `scratch/` debugging scripts were removed.

Verified before moving toward push:

- `C:\xampp\php\php.exe tests/test_finance_settings_consolidation.php`: 94 passed, 0 failed.
- `C:\xampp\php\php.exe tests/test_fee_reports_phase1.php`: 14 passed, 0 failed.
- `C:\xampp\php\php.exe tests/test_bank_reconciliation_report.php`: 7 passed, 0 failed.
- `C:\xampp\php\php.exe tests/test_fee_heads_report.php`: 8 passed, 0 failed.
- `cmd.exe /c npx playwright test specs/22_fee_reports.spec.js specs/45_bank_reconciliation_report.spec.js --config=playwright.config.js`: 7 passed, 0 failed.
- `cmd.exe /c npx playwright test specs/46_fee_heads_report.spec.js --config=playwright.config.js`: 5 passed, 0 failed.
- `cmd.exe /c npx playwright test specs/44_fee_reports_browser_qa.spec.js specs/42_finance_settings_browser_qa.spec.js --config=playwright.config.js`: 14 passed, 0 failed.

Remaining finance reporting phase:

1. **Phase 6 — Expenses, Payroll, and Statutory Reports**: expense analytics, payroll summaries, EOBI/SESSI/income tax reports, and cross-module finance dashboard summaries.

Pre-push note: this update documents feature and test status only. Before packaging a release, run the project release checklist, inspect the full dirty tree, and keep test artifacts such as `playwright-screenshots/` out of production packages.

### 2026-09-07 — Phase 10 Finance Final Security Review / Release Gate

Completed final security, correctness, browser regression, and release-gate verification across all finance-sensitive modules and shared assets:

- **Security Boundary Gate**:
  - 100% of finance endpoints enforce strict session authentication (`auth/login.php` redirect or 401 Unauthorized for APIs).
  - 100% of stateful POST mutations, print sheets, and CSV exports enforce CSRF tokens (403 Forbidden on missing/invalid token).
  - Zero GET mutation endpoints across all finance controllers.
  - Multi-tenant boundary isolation enforced on 100% of reads and writes via prepared statements scoped to `institution_id` (fail-closed).
  - Bank scroll CSV upload strictly validates file type, extension (`.csv`), MIME type, and size limits.
  - Anti-CSV injection protection active across all table and file export handlers.
  - Zero native browser dialogs (`alert()`, `confirm()`, `prompt()`) detected across all specs; modern `showToast()` uses a body-attached bottom-right high-layer container above Bootstrap modals, while `smartConfirm()` uses the shared centered modal layer.
- **Financial Correctness Gate**:
  - Full financial reconciliation confirmed: `Invoices == Payments == Fee Reports == Daybook == Dashboard Metrics`.
  - Daybook CRV/BRV/CPV/BPV/JV balanced ledger lines verified across cash, bank, and journal vouchers.
  - Payroll gross/net, EOBI, SESSI, income tax withholding, leave deductions, and loan auto-recovery verified across all calculation tiers.
  - Finalized payroll runs verified immutable; re-finalization and re-posting operations are idempotent and fail-closed.
- **Performance & Pagination Gate**:
  - Verified Phase 9 composite indexes (`idx_fi_inst_sess_id`, `idx_fi_inst_sess_status_id`, `idx_acc_vouchers_inst_date_id`, `idx_payroll_runs_inst_year_month`).
  - Invoice search input debouncing (400ms) and inflight locks (`window.invoiceNavInflight`) prevent duplicate network dispatches and race conditions.
  - Inter-module SPA transitions (Fees <-> Daybook <-> Payroll) execute with zero event handler stacking.
- **Real Browser UI & Responsive Gate**:
  - Modals across Daybook, Fees, and Payroll open centered and scroll internally on all devices.
  - Responsive layouts tested at 375px (mobile) and 768px (tablet) maintain zero horizontal scroll (`scrollWidth <= clientWidth + 1`).
  - Floating action bar safe clearance (`padding-bottom: 90px`) guarantees uninterrupted pagination access.
- **Verification Summary**:
  - `tools/run_database_migrations.php`: Up to date.
  - `php -l` across 46 finance PHP files: 100% PASS (0 syntax errors).
  - `node -c` across finance JS files & specs: 100% PASS (0 syntax errors).
  - `git diff --check`: 100% PASS (0 whitespace errors).
  - `tools/audit_modernization.php`: 100% PASS.
  - `tools/audit_route_security.php`: 100% PASS (all routes protected).
  - `tests/test_endpoint_security_guards.php`: PASS.
  - `tests/test_finance_reconciliation_and_lifecycle.php`: 11/11 cases PASS.
  - `tests/test_payroll_and_eobi_lifecycle.php`: 20/20 sections PASS.
  - `tests/test_automated_accounting_hooks.php`: 55/55 assertions PASS.
  - `specs/32_finance_lifecycle_reconciliation.spec.js`: 10/10 PASS (1.4m).
  - `specs/39_daybook_modal_behavior.spec.js`: 8/8 PASS (1.4m).
  - `specs/40_finance_browser_regression_pack.spec.js`: 9/9 PASS (1.4m).
  - `specs/41_finance_performance_pagination.spec.js`: 4/4 PASS (30.0s).
  - **Overall Status**: **PASS — APPROVED FOR PRODUCTION RELEASE SIGN-OFF**.

### 2026-09-07 — Phase 9 Finance Performance & Pagination Audit

Conducted full performance, query efficiency, DOM rendering, and browser event binding audit across all finance modules (Fees/Invoices, Fee Reports, Accounting Daybook, Payroll & Statutory, and Bank Scroll Reconciliation):

- **Database Index Optimization (`m057_finance_performance_indexes.php` & `schema.sql`)**:
  - Analyzed slow query logs and unindexed table scans on high-traffic finance tables.
  - Added composite indexes:
    - `fee_invoices`: `idx_fi_inst_sess_id (institution_id, session_id, id)` and `idx_fi_inst_sess_status_id (institution_id, session_id, status, id)` to optimize invoice overview filtering and pagination.
    - `accounting_vouchers`: `idx_acc_vouchers_inst_date_id (institution_id, voucher_date, id)` to eliminate unindexed table scans on date-range daybook filters.
    - `staff_payroll_runs`: `idx_payroll_runs_inst_year_month (institution_id, payroll_year, month_number)` for fast payroll run lookups.
  - Executed migration and verified schema synchronization via `MigrationRunner`.
- **Backend Query Plan Tuning (`includes/FeeService.php`)**:
  - In `getInvoicesOverview()`, optimized the `COUNT(*)` total records query to dynamically omit table joins on `technologies` and `departments` unless active technology or department filters are specified.
- **Client-Side Event Listener Idempotency & Debounce**:
  - **Fee Invoices (`assets/js/fee_invoices.js`)**:
    - Wrapped document event listeners with `window.feeInvoicesDelegatedEventsBound` idempotency guard.
    - Integrated 400ms search input debounce on `#invoiceSearch` and navigation lock via `window.invoiceNavInflight` to prevent race conditions and duplicate AJAX dispatches.
  - **Accounting Daybook (`assets/js/daybook.js`)**:
    - Replaced hard `window.location.reload()` calls with `reloadDaybookModule(tab)` using SPA `loadModule()`.
    - Added element-level idempotency guards (`dataset.listenerBound`) on forms and filter inputs.
    - Converted voucher view, account edit, and voucher type edit buttons to document event delegation guarded by `window.daybookDelegatedEventsBound`.
  - **Fees & Bank Scroll (`assets/js/fees.js`)**:
    - Guarded bank scroll document click listeners with `window.feesBankScrollEventsBound`.
    - Idempotent click bindings on `#bank_scroll` tab and finance tabs navigation.
  - **Payroll & Statutory (`assets/js/payroll.js`)**:
    - Implemented `addIdempotentListener()` utility across all payroll sub-tabs, forms, and filter controls.
    - Guarded document click listeners with `window.payrollLoanClickBound` and `window.payrollActionsClickBound`.
    - Replaced hard `location.reload()` with `reloadPayrollModule(tab)`.
- **Responsive Clearance (`assets/css/fee_invoices.css`)**:
  - Added safe bottom clearance (`padding-bottom: 90px`) to `.finance-container` on desktop and mobile (`max-width: 767.98px`) to ensure floating multi-select action bars never obstruct pagination controls.
- **Playwright Test Suite (`tests/e2e/specs/41_finance_performance_pagination.spec.js`)**:
  - **41.01**: Verified rapid search keystrokes are debounced (400ms) with at most 1-2 network dispatches and `window.invoiceNavInflight` cleanly locks/unlocks.
  - **41.02**: Inter-module SPA switching (Fees -> Daybook -> Payroll -> Daybook) preserves idempotency with zero event listener stacking.
  - **41.03**: Small-screen responsive viewports (375px and 768px) maintain zero horizontal overflow (`scrollWidth <= clientWidth + 1`) and verified floating action bar clearance.
  - **41.04**: Daybook voucher view modal opens centered and cleanly via delegated event listener.
- **Verification**:
  - PHP Lint: 0 syntax errors on all modified files.
  - JS Lint (`node -c`): 0 syntax errors on all modified files.
  - `git diff --check`: 0 errors.
  - `test_finance_reconciliation_and_lifecycle.php`: 11 passed | 0 failed.
  - `test_payroll_and_eobi_lifecycle.php`: 20 sections passed | 0 failed.
  - `test_automated_accounting_hooks.php`: 55 passed | 0 failed.
  - `test_endpoint_security_guards.php`: passed.
  - `specs/32_finance_lifecycle_reconciliation.spec.js`: 10 passed | 0 failed (1.1m).
  - `specs/39_daybook_modal_behavior.spec.js`: 8 passed | 0 failed (49.7s).
  - `specs/40_finance_browser_regression_pack.spec.js`: 9 passed | 0 failed (1.5m).
  - `specs/41_finance_performance_pagination.spec.js`: 4 passed | 0 failed (23.9s).
  - Total 31/31 real browser finance regression tests passed (100%).

### 2026-09-07 — Phase 8 Real Browser Finance Regression Pack

Implemented comprehensive, real browser Playwright E2E coverage for finance-sensitive UI flows across Fees, Invoices, Daybook, Payroll, EOBI, SESSI, Bank Scroll Reconciliation, and Print/Export endpoints:

- **Automated Fixtures (`tests/e2e/setup_finance_regression_fixtures.php`)**:
  - Isolated fixture manager supporting deterministic `setup` and `cleanup` CLI workflows.
  - Creates isolated test entities prefixed with `E2E_TEST_FRP_` (student, 3 invoices [matched, partial, paid], staff user, salary structure, staff loan account, and CSV statement file).
  - Clean cascade deletion during teardown across `fee_bank_scroll_rows`, `fee_bank_scroll_batches`, `fee_payments`, `fee_invoices`, `students`, `staff_loan_recoveries`, `staff_loan_accounts`, `staff_salary_structures`, `users`, and temporary CSV files. Zero data leaks.
- **Playwright Regression Spec (`tests/e2e/specs/40_finance_browser_regression_pack.spec.js`)**:
  - **40.01**: Bank scroll reconciliation tab, KPI metrics cards, batch history table, and centered upload modal presentation without console errors.
  - **40.02**: Bank scroll CSV upload, batch review workspace, status filter pills (`all`, `matched`, `partial`, `duplicate`, `unmatched`, `invalid`), and exception export download verification.
  - **40.03**: Post payment flow engaging `smartConfirm`, cancellation state preservation, and single-row payment posting to invoices and Daybook.
  - **40.04**: Payroll console tab switching (`runs`, `structures`, `loans`, `bank`, `eobi`, `settings`) and active tab URL persistence.
  - **40.05**: Payroll modals (`#compilePayrollModal`, `#monthAdjustmentsModal`, `#eobiPolicyModal`, `#taxSlabModal`, `#sessiPolicyModal`) centered presentation and internal scroll behavior.
  - **40.06**: Staff loan creation (`#staffLoanForm`), ledger rendering, action dropdowns, Pause/Resume lifecycle with `smartConfirm`, and recovery modal.
  - **40.07**: Bank Advice, EOBI Schedule, SESSI Schedule sub-tabs, and safe CSV export warning toasts when data is empty.
  - **40.08**: Responsive viewport checks across 375x667 (mobile) and 768x1024 (tablet) ensuring zero horizontal overflow (`scrollWidth <= clientWidth + 1`).
  - **40.09**: Finance print/export endpoint security guards rejecting unauthenticated, cross-tenant, and non-CSRF requests (`export_payroll.php` 403 on no CSRF; `print_salary.php` 405 on GET, 403 on no CSRF; `fees.php` exception export CSRF guard).
- **Bugs Discovered & Fixed**:
  - **CSRF Token Desynchronization (`fees.php`)**: Destructive per-request CSRF token rotation in `fees.php` caused race conditions during rapid or parallel AJAX requests in the SPA. Fixed by stabilizing the session token across AJAX responses while maintaining strict validation.
  - **Form Hijacking in SPA Wrapper (`views/fees/modals.php`)**: `#bankScrollUploadForm` was missing `data-ajax-self="true"`, causing `app_router.js`'s global form submit listener to intercept the submission and wipe the `#module-content` container upon receiving a JSON response. Added `data-ajax-self="true"` and `method="POST"`.
  - **Duplicate Submit Listeners (`fees.js`)**: Delegated submit listener on `document` and direct listener on `#bankScrollUploadForm` caused double execution. Consolidated into delegated listener with inflight debounce guards.
- **Verification**:
  - `specs/40_finance_browser_regression_pack.spec.js`: 9 passed | 0 failed (1.0m).
  - `specs/32_finance_lifecycle_reconciliation.spec.js`: 10 passed | 0 failed (56.5s).
  - `specs/39_daybook_modal_behavior.spec.js`: 8 passed | 0 failed (52.7s).
  - Total 27/27 real browser finance regression tests passed (100%).

### 2026-09-06 — Phase 7 Finance Reports / Export & Print Hardening

Hardened all downloadable finance documents, print sheets, and CSV/PDF export endpoints:

- **Security & Authorization**:
  - Enforced strict session authentication and RBAC finance/payroll permissions on all print and export scripts (`export_payroll.php`, `print_salary.php`, `print_challan.php`, `fee_reports.php`).
  - Strict `institution_id` tenant scoping and prepared SQL statements on dynamic parameters.
  - IDOR prevention: verified all invoice, salary slip, payroll run, and scroll batch records belong to the authenticated user's institution before streaming output.
  - Strict CSRF token verification on stateful export triggers; restricted `print_salary.php` to HTTP POST (`405 Method Not Allowed` on GET).
  - Anti-CSV injection: wrapped dynamic text cells with formula sanitization (`cleanCsvField()`).

### 2026-09-06 — Phase 6 Bank Scroll Upload & Reconciliation

Implemented secure, tenant-scoped Bank Scroll Upload, Staged Reconciliation, and Centralized Daybook Posting workflow (`bank challan/payment workflow` FoxPro parity):

- **Database & Migration (`m056_fee_bank_scroll_reconciliation.php` & `schema.sql`)**:
  - Created `fee_bank_scroll_batches`: `id`, `institution_id`, `uploaded_by`, `original_filename`, `stored_filename`, `bank_name`, `statement_date`, `status` (`uploaded`, `reviewed`, `posted`, `failed`), `total_rows`, `matched_rows`, `exception_rows`, `posted_rows`, `created_at`, `updated_at`.
  - Created `fee_bank_scroll_rows`: `id`, `institution_id`, `batch_id`, `row_number`, `reference_no`, `paid_amount`, `paid_date`, `raw_payload`, `matched_invoice_id`, `match_status` (`matched`, `partial`, `duplicate`, `unmatched`, `invalid`, `posted`), `exception_reason`, `posted_payment_id`, `created_at`, `updated_at`.
  - Added indexes on `(institution_id, batch_id)`, `(institution_id, reference_no)`, `(institution_id, matched_invoice_id)`, and `(batch_id, match_status)`.
  - Added unique composite key `(institution_id, reference_no, paid_amount, paid_date)` to prevent duplicate bank transactions across batches.
- **Service Layer (`includes/FeeService.php`)**:
  - Updated `recordPayment()` with optional `$paymentDate = null` parameter, defaulting to `CURDATE()` if omitted while preserving historical statement dates from bank scrolls.
  - Implemented `uploadBankScroll()`:
    - Centralized upload validation restricting to genuine CSV MIME types and extensions.
    - Flexible header alias mapping (`consumer_number`, `challan_no`, `reference_no`; `amount`, `paid_amount`; `date`, `paid_date`, `transaction_date`).
    - Staged matching against `fee_invoices` without mutating invoice balances during upload scan.
    - Status assignment: `matched` (exact outstanding balance), `partial` (less than outstanding), `duplicate` (invoice already paid, duplicate reference in batch, or previously posted duplicate bank reference), `unmatched` (reference not found for institution), `invalid` (non-positive amount, unparseable date, or overpayment exceeding outstanding balance).
  - Implemented `getBankScrollBatches()`, `getBankScrollBatchDetails()`, and `getBankScrollBatchRows()` with tenant scoping and optional status filtering.
  - Implemented `postBankScrollRows()`:
    - Atomically processes selected matched/partial rows.
    - Calls centralized `FeeService::recordPayment()` with statement date and `payment_method = 'bank_transfer'`.
    - Automatically triggers Daybook BRV automated accounting voucher hooks.
    - Stores `posted_payment_id` on each row and transitions status to `posted`.
    - Idempotent: skips already posted rows without duplicate payments or vouchers.
  - Implemented `exportBankScrollExceptions()`: streams CSV containing only unmatched, duplicate, and invalid exception rows with exception reasons.
- **Controller & AJAX (`student_management/fees.php`)**:
  - Added AJAX actions: `upload_bank_scroll`, `get_bank_scroll_batches`, `get_bank_scroll_batch_rows`, `post_bank_scroll_rows`, `export_bank_scroll_exceptions`.
  - Added 4th navigation pill "Bank Scroll Reconciliation" (`#bank_scroll`).
  - Added strict RBAC finance permission guard before POST dispatcher (`checkPermission('finance') || checkPermission('fee_invoices')`).
- **UI & Presentation (`student_management/views/fees/tab_bank_scroll.php`, `modals.php`, `fees.css`, `fees.js`)**:
  - Added Bank Scroll tab with summary KPI cards (Batches Uploaded, Rows Reconciled, Exceptions Pending, Total Reconciled PKR).
  - Added Batch Upload History table with status badges, row metrics, and Review Batch action.
  - Added Batch Reconciliation Review section with status filter pills (`all`, `matched`, `partial`, `duplicate`, `unmatched`, `invalid`, `posted`), itemized row table, select all/individual checkboxes, "Post Matched & Partial Rows" primary action, and "Download Exception CSV" button.
  - Added `#uploadBankScrollModal` with bank name, statement date, CSV file picker, and instructions.
  - Zero inline JS, zero inline styles, custom toast notifications (`showToast()`), and modal confirmation (`smartConfirm()`).
- **Automated Verification**:
  - Extended `tests/test_finance_reconciliation_and_lifecycle.php` with Case 11 covering all 14 lifecycle assertions: non-mutating upload scan, match accuracy (`matched`, `partial`, `duplicate`, `unmatched`, `invalid`, `overpayment`), posting matched row creates `fee_payments` and Daybook BRV, posting partial row updates invoice with remaining balance, idempotent re-posting prevention, duplicate reference detection across batches, exception CSV correctness, and multi-tenant boundary isolation. All 11 cases in the test suite pass cleanly (100% pass rate).
  - Verified `tests/test_automated_accounting_hooks.php` (55 passed | 0 failed).
  - Verified `tests/test_endpoint_security_guards.php` (passed).
  - Verified Playwright E2E `specs/32_finance_lifecycle_reconciliation.spec.js` (10 passed | 0 failed).

### 2026-09-07 — FoxPro Parity: Cheque Payroll Register & Export Completion (`salary72.frx`)

Completed and verified explicit Visual FoxPro feature parity for the **Cheque Payroll Register & Export** (`salary72.frx` legacy parity) in the ScholarAIMS Payroll & EOBI module:

- **Service Layer (`includes/PayrollService.php`, `includes/StaffService.php`, `includes/DaybookService.php`)**:
  - `PayrollService::getMonthlyChequeRegister(int $institutionId, int $runId)`: Queries `staff_payroll_items` joined with `staff_salary_structures` and `payroll_settings` to output tenant-scoped cheque register records with designation, CNIC, bank drawn on, cheque/PO number, and net amount.
  - `PayrollService::getPayrollSummaryByMode()`: Returns `cheque_items` and distinct mode summary alongside bank items.
  - `StaffService::getChequeRegisterExportData()`: Fetches export-ready records with formula-injection sanitization.
  - `StaffService::exportChequeRegister()`: Generates formula-sanitized CSV and printable HTML layout with formal signature blocks (Prepared By, Checked By, Accounts Officer, Principal / Director).
  - `DaybookService::postPayrollDisbursementVouchers()`: Maps Cheque disbursements to `sourceModule = 'payroll_run_cheque'` with dedicated BPV voucher type and distinct narration, eliminating duplicate key collisions with `payroll_run_bank`.
- **AJAX & Controller (`student_management/payroll_ajax.php`, `student_management/export_payroll.php`)**:
  - Added thin controller actions: `'get_cheque_register'` in `payroll_ajax.php`.
  - Added support for `export_type = 'cheque_register'` in `export_payroll.php` with CSRF verification and tenant isolation.
- **UI & Presentation (`student_management/views/payroll/payroll_layout.php`, `payroll.js`)**:
  - Tab 1: Added `.btn-view-cheque` ("Cheque Register") to the payroll run dropdown menu.
  - Tab 3: Added sub-pills (`#subtab-bank-btn` and `#subtab-cheque-btn`), preserving `#bankScheduleContent` under `#disbursement-bank-pane` and adding `#chequeScheduleContent` under `#disbursement-cheque-pane`.
  - Added header buttons for `export-cheque-csv` and `print-cheque-register`.
  - JavaScript: Added `window.viewChequeRegister()`, `renderChequeRegister()`, `window.exportChequeScheduleCsv()`, and `window.printChequeRegister()`.
  - Backward compatibility: Preserved all existing `#tab-bank`, `#bankScheduleContent`, and `export-bank-csv` selectors.
- **Automated Verification**:
  - Added Section 21 to `tests/test_payroll_and_eobi_lifecycle.php` covering salary72 items, summary breakdown, export data, cross-tenant isolation, and automated Daybook BPV voucher hooks (All 21 sections PASS).
  - Verified `tests/test_fee_salary_route_retirement.php` (PASS).
  - Verified `tests/test_automated_accounting_hooks.php` (55/55 PASS).
  - Verified `tests/test_endpoint_security_guards.php` (PASS).
  - Verified Playwright browser regression pack:
    - `specs/37_staff_communication_and_configuration.spec.js` (9/9 PASS).
    - `specs/40_finance_browser_regression_pack.spec.js` (9/9 PASS).
    - `specs/41_finance_performance_pagination.spec.js` (4/4 PASS).
  - Validated zero git whitespace errors (`git diff --check`).

### 2026-09-07 — Phase 4 True Fee Itemization Ledger & Fee Heads Relational Reporting

Implemented tenant-scoped normalized line-item relational fee ledger (`fee_invoice_items`) and dynamic fee heads catalog (`other_name.DBF`, `counter_fee_name`, `voucher_other_name` FoxPro parity):

- **Database & Migration (`m058_fee_invoice_items.php` & `schema.sql`)**:
  - Created `fee_heads` master catalog: `id`, `institution_id`, `head_code`, `title`, `category_type`, `default_amount`, `is_system`, `description`.
  - Created `fee_invoice_items` relational ledger: `id`, `institution_id`, `invoice_id`, `fee_plan_item_id`, `fee_head_title`, `category_type`, `amount`, `discount_amount`, `paid_amount`, `sort_order`, `created_at`.
  - Enforced foreign keys with `ON DELETE CASCADE` and indexes for tenant isolation, invoice lookups, category types, and fee heads.
- **Service Layer (`includes/FeeService.php`)**:
  - Auto-seeded standard institutional fee heads catalog (`Tuition Fee`, `Admission Fee`, `Computer / IT Lab`, `Board Exam Fee`, `Sports & Activities`, etc.).
  - Auto-persists itemized lines into `fee_invoice_items` upon single invoice creation (`createInvoice`) and bulk generation (`bulkGenerateInvoices`), guaranteeing `SUM(items) == invoice.total_amount` with exact remainder allocation on final line item.
  - Attached itemized lines in `getPrintChallanData()` and `getBulkVoucherData()`.
  - Added explicit tenant-scoped cleanup in `deleteInvoice()` and `bulkDeleteInvoices()`.
  - Refactored `FeeService::getPaymentReport()` Section 7 into a hybrid rollup engine:
    - Itemized vouchers roll up by line item heads with proportional discount/payment allocation.
    - Legacy un-itemized invoices fall back gracefully to invoice title categorization.
    - Accurately declares schema basis flag: `is_line_itemized = true` (all itemized), `'mixed'` (hybrid period), or `false` (all legacy).
- **Presentation & Export (`fee_heads_tab.php`, `print_challan_template.php`, `bulk_challans_print_layout.php`, `PreviewService.php`)**:
  - Dynamic status badge in notice banner for Relational Ledger (Itemized), Mixed Basis, or Invoice-Title Fallback, retaining full backward-compatibility with browser E2E assertions.
  - Printable single and bulk challans now loop over itemized lines when present.
  - Added `fee_heads` export source in `PreviewService.php` supporting both CSV and PDF with formula injection defense (`=`, `+`, `-`, `@` sanitization) and CSRF protection.
- **Automated Verification**:
  - `tests/test_fee_heads_report.php`: Extended to 12 test sections (15 assertions) covering multi-tenant isolation, session scoping, mathematical reconciliation, category tagging, schema honesty, default catalog sync, itemized invoice creation, pure itemized rollup (`is_line_itemized = true`), mixed rollup (`is_line_itemized = 'mixed'`), tenant item isolation, bulk generation itemization, and formula-safe export preview.
  - `tests/test_finance_reconciliation_and_lifecycle.php`: Added Case 3 & 4 `fee_invoice_items` persistence assertions and teardown cleanup.
  - Playwright browser E2E `specs/46_fee_heads_report.spec.js`: All 5 tests pass (33.0s) with 0 regressions.

### 2026-09-06 — Phase 5 SESSI Statutory Workflow

Implemented configurable, tenant-scoped Sindh Employees Social Security Institution (SESSI) statutory workflow and schedule reporting (`sessi_eobi.scx` FoxPro parity):

- **Database & Migration (`m055_payroll_sessi_statutory_workflow.php` & `schema.sql`)**:
  - Added `enable_sessi` boolean to `payroll_settings`.
  - Created `payroll_sessi_policies` table: `institution_id`, `policy_name`, `contribution_basis` (`fixed`, `gross_salary`, `basic_salary`), `employee_rate_percent`, `employer_rate_percent`, `employee_fixed_amount`, `employer_fixed_amount`, `wage_ceiling`, `effective_from`, `effective_to`, `is_active`.
  - Added `sessi_employer` to `staff_payroll_items` to store employer statutory contribution alongside employee deduction `sessi_amount`.
  - Added `total_sessi_employee` and `total_sessi_employer` to `staff_payroll_runs` for monthly run level statutory reconciliation.
- **Service Layer (`includes/PayrollService.php`)**:
  - Added `saveSessiPolicy(int $institutionId, array $data): bool` with date validation and tenant scoping.
  - Added `getSessiPolicies(int $institutionId, bool $activeOnly = false): array`.
  - Added `calculateSessi(float $grossSalary, float $basicSalary, bool $isStaffActive, float $staffOverrideAmount, int $institutionId, ?string $payrollDate = null): array`:
    - Fails closed to zero if staff is not SESSI active (`is_sessi_active = 0`) or global SESSI is disabled (`enable_sessi = 0`).
    - Staff-level fixed override (`staff_salary_structures.sessi_amount > 0`) overrides employee contribution directly while employer contribution takes policy fixed amount.
    - Policy calculation: supports `fixed`, `gross_salary`, and `basic_salary`. Applies `wage_ceiling` capping (`min(salary, wage_ceiling)`) before percentage calculation.
    - Resolves active policy scoped by `institution_id` and effective dates.
  - Added `getMonthlySessiSchedule(int $institutionId, int $runId): array` producing itemized breakdowns, total employee share, total employer share, grand total, and count of participating staff.
  - Updated `generateMonthlyPayroll()`: writes `sessi_amount` and `sessi_employer`, updates run statutory totals, includes `sessi_amount` in `total_deductions`, and reduces `net_salary`.
- **AJAX & Controller (`student_management/payroll_ajax.php`, `payroll.php`)**:
  - Added thin controller actions: `save_sessi_policy`, `get_sessi_policies`, `get_sessi_schedule`.
  - Enforced CSRF tokens and staff management permissions.
- **UI & Presentation (`student_management/views/payroll/payroll_layout.php`, `payroll.js`)**:
  - Dual statutory sub-tabs in Tab 4 (EOBI Schedule / SESSI Schedule) with print preview, summary cards, and item table.
  - Added "SESSI Schedule" action to Tab 1 compilation runs action dropdown (`.btn-view-sessi`).
  - Added SESSI Total column in compilation runs table.
  - Added global SESSI toggle, SESSI Statutory Policies Card, and Add/Edit policy modal (`#sessiPolicyModal`) in Tab 5.
  - Zero inline JS, zero inline styles, custom toast notifications and smart confirmation.
- **Automated Verification**:
  - Added Section 20 to `tests/test_payroll_and_eobi_lifecycle.php` covering 11 comprehensive test assertions (global disabled, staff inactive, staff fixed override, policy fixed basis, gross salary basis, basic salary basis, wage ceiling capping, effective date selection, schedule reconciliation, multi-tenant isolation, and deduction/net salary impact). All 59 tests in the test suite pass with 100% success rate.

### 2026-09-06 — Phase 4 Income Tax Withholding Engine

Implemented configurable, tenant-scoped income tax withholding engine with annualized salary projection, slab bracket evaluation, and payroll compilation integration (`tax_calculator.scx` FoxPro parity):

- **Database & Migration (`m054_payroll_income_tax_engine.php` & `schema.sql`)**:
  - Added income tax withholding policy columns to `payroll_settings`: `enable_income_tax_withholding`, `tax_calculation_basis` (`taxable_gross` vs `basic_salary`), `annualization_mode` (`monthly_x12`), `allow_tax_manual_override`, `tax_effective_from`, `tax_effective_to`.
  - Created `payroll_tax_slabs` table supporting multi-tenant tax brackets by fiscal year with open-ended top slab (`annual_income_to` nullable), fixed tax, rate percent, and excess over amount thresholds.
- **Service Layer (`includes/PayrollService.php`)**:
  - Added `saveIncomeTaxSlab()` and `getIncomeTaxSlabs()` with full boundary and date validation.
  - Implemented `calculateIncomeTax(float $monthlyTaxable, int $institutionId, ?string $payrollDate, ?string $fiscalYear)`:
    - Annualizes monthly taxable salary: `annual_taxable = round(monthly_taxable * 12, 2)`.
    - Locates matching active slab bracket scoped by `institution_id` and effective dates.
    - Calculates annual tax: `fixed_tax_amount + (max(0, annual_taxable - excess_over_amount) * rate_percent / 100)`.
    - Withholding deduction: `monthly_tax = round(annual_tax / 12, 2)`.
    - Fails closed to 0.00 tax if no matching slab is configured for the institution.
  - Updated `generateMonthlyPayroll()`:
    - Computes monthly taxable salary from configured policy basis (`taxable_gross` which includes all gross components, or `basic_salary`).
    - Automatically populates `staff_payroll_items.income_tax`.
    - Enforces manual override policy: accepted when `allow_tax_manual_override = 1`, rejected with `InvalidArgumentException` when disallowed or negative.
    - Accurately integrates income tax into `total_deductions` and reduces `net_salary`.
- **AJAX & Controller (`student_management/payroll_ajax.php`, `payroll.php`)**:
  - Added thin controller actions: `save_income_tax_policy`, `save_income_tax_slab`, `get_income_tax_slabs`, `calculate_tax_preview`.
  - Enforced CSRF tokens and admin/accountant permissions.
- **UI & Presentation (`student_management/views/payroll/payroll_layout.php`, `payroll.js`)**:
  - Integrated income tax policy configuration into Payroll Settings.
  - Added Income Tax Slabs & Brackets management table with Add/Edit modal (`#taxSlabModal`).
  - Added Live Income Tax Preview Calculator widget.
  - Zero inline JS, zero inline styles, custom toast notifications and smart confirmation.
- **Automated Verification**:
  - Added Section 19 to `tests/test_payroll_and_eobi_lifecycle.php` covering all 12 test assertions (withholding disabled, gross/basic annualization, slab lower/upper boundaries, open-ended top slab, fixed-plus-excess %, manual overrides allowed/rejected/negative, tenant isolation, and payroll totals). All 48 tests pass cleanly.

### 2026-09-06 — Phase 3 Excess Leave + Late Joining Payroll Deductions

Implemented configurable, tenant-scoped payroll deduction engine for excess unpaid leaves and late joining pro-ration (`tax_leaves.DBF` parity):

- Added deduction policy in `payroll_settings` (configurable divisor default 30, paid leave allowance, gross vs basic basis, manual override guard).
- Added `staff_payroll_month_adjustments` table for tenant-scoped per-staff excess leave days and notes.
- Integrated automated excess leave and late joining pro-ration into `generateMonthlyPayroll()`.
- Verified all 11 Section 18 test assertions.

### 2026-09-06 — Phase 2 Automatic Staff Loan Recovery During Payroll

Integrated automatic active loan recovery into the monthly payroll generation and finalization lifecycle:

- **Generation Calculation**:
  - `PayrollService::generateMonthlyPayroll()` automatically queries active loan accounts (`status = 'active' AND balance_amount > 0`).
  - Calculates recovery as `min(monthly_installment, balance_amount)` per active loan, capped at outstanding balance.
  - Excludes paused, settled, or cancelled loans.
  - Sums scheduled recoveries into `staff_payroll_items.loan_deduction`, updates `total_deductions`, and reduces `net_salary`.
  - Draft payroll generation and recalculation never mutate loan balances and never insert recovery rows.
- **Finalization & Audit Records**:
  - `PayrollService::finalizePayrollRun()` invokes `applyPayrollLoanRecoveries()`.
  - Inserts immutable `staff_loan_recoveries` records with `recovery_type = 'payroll'`, `payroll_run_id`, `recovery_date`, `amount`, and `created_by`.
  - Atomically updates `staff_loan_accounts`: `recovered_amount += amount`, `balance_amount -= amount`.
  - Automatically transitions `status = 'settled'` when `balance_amount` reaches 0.
  - Idempotency guard prevents duplicate recovery rows on finalization retries.
- **Atomic Accounting Rollback**:
  - If Daybook voucher posting encounters hard failure during finalization, `PayrollService::rollbackPayrollLoanRecoveries()` reverses loan account updates (`recovered_amount -= amount`, `balance_amount += amount`, restores `'active'` status if settled), deletes recovery rows, and reverts the payroll run to `'draft'`.
- **UI Integration**:
  - Added auto-recovery badge and updated informational copy in the Loans & Advances tab in `student_management/views/payroll/payroll_layout.php`.
- **Test Coverage**:
  - Extended `tests/test_payroll_and_eobi_lifecycle.php` with 10 explicit test assertions covering active deduction, paused exclusion, balance capping, draft non-mutation, recovery audit rows, balance updates, auto-settle, duplicate protection, accounting rollback, and multi-tenant isolation. All tests pass (55 accounting tests + full payroll suite).

### 2026-09-06 — Phase 1 Staff Loan & Advance Ledger Foundation

Implements the first loan/advance foundation inside the existing Payroll module:

- Added `staff_loan_accounts` for tenant-scoped staff loan/advance account tracking.
- Added `staff_loan_recoveries` for recovery audit rows.
- Added payroll service methods to list, summarize, save, change status, and post manual recoveries.
- Added AJAX actions in `student_management/payroll_ajax.php`.
- Added a new Payroll tab: Loans & Advances.
- Added create/edit form, summary cards, ledger table, three-dot actions, and manual recovery modal.
- Added responsive payroll CSS for the new ledger table.
- Verified over-recovery prevention and cancellation guard after recovery.

### 2026-09-07 — Product Neutralization Pass for Legacy/Institute-Specific UI Text

Completed a customer-facing wording cleanup so ScholarAIMS remains licenseable across institutions instead of exposing one legacy FoxPro/customer setup:

- Removed visible FoxPro report filenames from payroll disbursement UI (`salary60.frx`, `salary72.frx`).
- Replaced visible SBTE/Sindh Board wording in fee reports and roll-number settings with neutral board/exam wording.
- Wired `/fee-reports` fee-head classification label to the default exam policy `board_label`, falling back to `Board` when no policy label exists.
- Replaced the hardcoded payroll bank fallback `Bank Alfalah` with `Configured Bank`.
- Neutralized setup, admit-card, challan, timetable-print, bank-account, and SMTP placeholders/fallbacks that used sample ScholarAIMS institute branding or fake contact details.
- Left stable internal keys such as `sbte_board` unchanged to avoid breaking existing enum data, reports, and migrations.
- Left FoxPro references in developer comments, migration notes, and ETL tooling because they document source parity and are not customer-facing UI.

Next productization step, if needed: reuse `FeeService::getCategoryLabel()` for any future board/exam category displays so views do not repeat fallback wording.

### 2026-09-07 — Phase 6.1: Dedicated Expense Management Separation & Reporting

- Separated Expense Management from Fee Management into a standalone finance module (`student_management/expense_management.php` / `expense-management`).
- Renamed sidebar navigation item `Fee & Expenses` to `Fee Management` and added dedicated `Expense Management` navigation link under the Finance sidebar group.
- Removed legacy Expenses tab from `student_management/fees.php` and redirected legacy queries (`fees.php?tab=expenses`).
- Implemented `FeeService::getExpenseReport()` and `FeeService::exportExpensesCsv()` with formula injection sanitization and UTF-8 BOM.
- Added comprehensive expense metrics (Total Expenses, Record Count, Monthly Average, Category Breakdown, and Monthly Trends).

### 2026-09-07 — Phase 6.2: Payroll and Statutory Reports

Built a dedicated reporting and statutory liability slice for the Payroll module without duplicating existing payroll calculation formulas:

- **Service Layer (`includes/PayrollService.php`)**:
  - Implemented `PayrollService::getPayrollReport(int $institutionId, ?int $year = null, ?int $runId = null): array`:
    - Aggregates period-level KPIs across compiled runs: Total Gross Payroll, Total Net Payable, Total Deductions, Total EOBI (Employee + Employer shares), Total SESSI (Employee + Employer shares), and Income Tax withholding.
    - Aggregates income tax from `staff_payroll_items` without recalculating tax slabs.
    - Aggregates disbursement mode distribution across runs (`Bank`, `Cash`, `Cheque`) with staff counts, gross, deductions, net amounts, and volume share percentages.
    - Scopes all queries strictly by `institution_id` (fail-closed multi-tenancy).
  - Implemented `PayrollService::exportPayrollReportCsv(int $institutionId, ?int $year = null, ?int $runId = null, string $institutionName = ''): void`:
    - Streams Excel-compatible CSV with UTF-8 BOM (`EF BB BF`) and formula-injection sanitization (`'"` prefix on dangerous characters).
    - Includes metadata header, Period KPI Summary, Disbursement Breakdown table, and detailed Payroll Runs Register table.
- **Controller & Routing (`student_management/payroll.php`, `includes/url_helpers.php`)**:
  - Registered `'reports'` in `$allowed_tabs` (`['runs', 'structures', 'loans', 'bank', 'eobi', 'reports']`).
  - Added export action dispatcher (`action=export_payroll_report` / `export_reports_csv`).
  - Added clean route bypass for payroll report CSV export actions in `includes/url_helpers.php`.
- **UI & Presentation (`student_management/views/payroll/tab_reports.php`, `payroll_layout.php`)**:
  - Added "Payroll & Statutory Reports" navigation tab pill with chart icon.
  - Built filter toolbar with Year selector, Payroll Run selector, Apply, Reset, Export CSV, and Print actions.
  - Rendered 6 period KPI cards with color-coded statutory shares (Gross, Net Disbursed, Deductions, EOBI with employee/employer breakdown, SESSI with employee/employer breakdown, and Income Tax).
  - Rendered Disbursement Mode distribution cards (Bank Transfer, Cash Disbursement, Cheque Payment) with progress bars and percentage volume shares.
  - Rendered Compiled Payroll Cycles & Statutory Schedule table with run period, staff counts, gross, deductions, net payable, EOBI, SESSI, income tax, status badges, and table footer grand totals.
  - Zero external CDN dependencies, zero native browser dialogs, responsive layout without page overflow.
- **Automated Verification**:
  - Added dedicated test suite `tests/test_payroll_reports.php` covering:
    - Period KPI calculations (Gross, Net, Deductions, EOBI, SESSI, Income Tax).
    - Disbursement breakdown (Bank, Cash, Cheque) counts, net amounts, and share percentages.
    - Single run and year filter scoping.
    - Multi-tenant isolation guard (Tenant B cannot read Tenant A report data, cross-tenant run query returns 0).
    - Formula sanitization, UTF-8 BOM, and CSV streaming headers.
  - Verified full test suites pass (`tests/test_payroll_reports.php`, `tests/test_payroll_and_eobi_lifecycle.php`, `tests/test_endpoint_security_guards.php`, `tools/audit_route_security.php`).

### Remaining Phase 6 Backlog
1. ~~**Phase 6.3 — Cross-Module Finance Overview / Rollup Dashboard**~~: ✅ Completed — see below.
2. ~~**Phase 6.4 — Annual Statutory Returns & Tax Certificates**~~: ✅ Completed — see below.
3. ~~**Phase 6.5 — Advanced Vendor/Supplier Expense Management**~~: ✅ Completed — see below.

*Phase 6 (Finance Parity: 6.1 through 6.5) is now 100% complete.*

### 2026-09-07 — Phase 6.5: Advanced Vendor/Supplier Expense Management

Built tenant-scoped vendor/supplier management, multi-item line item bills with exact total validation, approval status workflow (`draft`, `submitted`, `approved`, `rejected`, `paid`), operational outflow filtering, Daybook CPV/BPV auto-posting, and formula-safe CSV exports:

- **Database Migration & Schema (`includes/migrations/list/m059_vendor_supplier_expense_workflow.php`, `install/schema.sql`)**:
  - Created `expense_vendors` table with tenant isolation, contact details, tax ID/NTN, payment terms, and unique constraint on `(institution_id, vendor_name)`.
  - Created `expense_items` table with foreign key to `expenses(id)` ON DELETE CASCADE, unit price, quantity, total price, and item descriptions.
  - Added new columns to `expenses`: `vendor_id`, `invoice_no`, `status` (ENUM: `draft`, `submitted`, `approved`, `rejected`, `paid`), `approved_by`, `approved_at`, `rejection_reason`, and `voucher_id`.
  - Added composite performance indexes on `(institution_id, status)`, `(institution_id, vendor_id)`, and `(institution_id, expense_date)`.
- **Domain Services**:
  - **`includes/ExpenseService.php`**:
    - Vendor management: `getVendors()`, `getVendor()`, `saveVendor()`, `toggleVendorStatus()`, `deleteVendor()` with soft-deactivation protection (`is_active = 0`) when linked to historical expenses.
    - Multi-item bills: `validateAndSaveExpenseWithItems()` with strict validation that sum of line items matches the expense bill total.
    - Approval lifecycle: `submitExpense()`, `approveExpense()`, `rejectExpense()`, and `postExpensePayment()`.
    - Daybook integration: Automated CPV (Cash Payment Voucher) or BPV (Bank Payment Voucher) posting upon approval/payment with atomic duplicate protection (`source_module = 'expense'`, `source_id = expense_id`) and status rollback on transaction failure.
    - Vendor and expense CSV exports with UTF-8 BOM and formula-injection sanitization.
  - **`includes/FinanceOverviewService.php`**:
    - Filtered operational expense outflows to count ONLY `status IN ('approved', 'paid')`.
    - Added pending expense warning metric (`pending_expenses_count`, `pending_expenses_total`) alerting administrators of pending commitments.
  - **`includes/FeeService.php`**:
    - Updated `getExpenseReport()` to JOIN `expense_vendors` and `accounting_vouchers` + `accounting_voucher_types`, providing `vendor_name`, `voucher_no`, and `voucher_type`.
    - Updated KPI metrics to exclude rejected expenses and cleanly calculate pending vs paid amounts.
- **Controller & Presentation**:
  - `student_management/expense_management.php`: Added subtab navigation pills (`Expenses Tracker` vs `Vendors / Suppliers`), pending expense warning banner, and AJAX dispatchers for vendor CRUD, bill items fetch, and approval actions.
  - Views: Created `tab_vendors.php`, `modal_vendor.php`, `modal_view_bill_items.php`. Updated `modal_expense.php` (vendor dropdown, bill number, line item dynamic builder) and `tab_expenses.php` (status badges, approval action buttons, Daybook voucher badge).
  - Assets: Updated `fees.css` with clean pill navigation, pending banner styles, and modal tables. Updated `fees.js` with `data-ajax-self="true"` on `#vendorForm`, modal event disposal, and dynamic line item calculation.
- **Automated Verification**:
  - `tests/test_advanced_expense_management.php`: 100% PASS (12 test sections covering vendor CRUD, duplicate protection, multi-item validation, approval lifecycle, Daybook CPV/BPV hooks, rollback, multi-tenant isolation, and CSV sanitization).
  - `tests/test_expense_separation.php`: 100% PASS.
  - `tests/test_expense_reports.php`: 100% PASS.
  - `tests/test_finance_overview_report.php`: 100% PASS.
  - `tests/test_payroll_reports.php`: 100% PASS.
  - `tests/test_annual_statutory_reports.php`: 100% PASS.
  - `tests/test_endpoint_security_guards.php`: 100% PASS.
  - `tools/audit_route_security.php`: 100% PASS.
  - `tests/e2e/specs/51_vendor_expense_workflow.spec.js`: 100% PASS (3/3 browser QA tests passed).

### 2026-09-07 — Phase 6.3: Cross-Module Finance Rollup & Overview Dashboard

Built a consolidated executive finance overview that combines Fee Collections, Expenses, Payroll, Statutory Liabilities, Daybook Movement, and Sub-Ledger Reconciliation into a single cross-module dashboard tab:

- **New Service (`includes/FinanceOverviewService.php`)**:
  - `getFinanceOverviewReport(array $filters): array` — aggregates 7 financial domains in a single tenant-scoped query pass: Fee Collections & Billing, Pending Receivables & Defaulters, Operational Expenses (top 5 categories), Payroll & Statutory (EOBI/SESSI/Income Tax with employee+employer splits and disbursement modes), Daybook Vouchers & Cash/Bank Movement (CRV/BRV/CPV/BPV), Sub-Ledger Reconciliation & Risk Audit (health status: HEALTHY/WARNING/ACTION_REQUIRED), and Operating Cashflow Rollup (surplus/deficit with margin %).
  - `exportFinanceOverviewCsv(array $filters, string $institutionName): void` — streams formula-sanitized CSV with UTF-8 BOM.
- **Controller (`student_management/fee_reports.php`)**: Added FinanceOverviewService instantiation, finance_overview data fetch, CSV export actions (`export_rollup_csv`/`export_finance_rollup`), and `'rollup'` tab.
- **FeeService Wrapper (`includes/FeeService.php`)**: Added `FeeService::getFinanceOverviewReport()` static delegate.
- **PreviewService (`includes/PreviewService.php`)**: Added `'finance_rollup'` source and `resolveFinanceRollupData()` for PDF/CSV preview.
- **View (`student_management/views/fee_reports/rollup_tab.php`)**: Executive 6-card KPI grid, Daybook Movement summary, Statutory Liabilities Breakdown, Sub-Ledger Posting Audit matrix, reconciliation health alerts, Direct CSV/PDF Preview/CSV Preview export buttons.
- **Layout & Styling**: Added "Finance Rollup & Overview" tab pill, rollup CSS classes, and `data-rollup-export` JS handler.
- **Routing (`includes/url_helpers.php`)**: Whitelisted rollup export actions in clean route bypass.
- **Tests (`tests/test_finance_overview_report.php`)**: 6 tests covering totals aggregation, multi-tenant isolation, reconciliation health transitions (ACTION_REQUIRED → WARNING → HEALTHY), date range filtering, CSV sanitization, and FeeService delegate. All pass. Regression suites remain green.

### 2026-09-07 — Phase 6.4: Annual Statutory Returns & Tax Certificates

Built annual statutory reporting and staff tax certificate generation for Payroll with strict finalized/disbursed filtering and formula-safe CSV export:

- **Service Layer (`includes/PayrollService.php`)**:
  - Implemented `PayrollService::getAnnualStatutoryReport(int $institutionId, ?int $year = null): array`:
    - Strict finalized/disbursed cycle filtering (`status IN ('finalized', 'disbursed')`) preventing draft cycles from inflating statutory compliance figures.
    - Captures draft cycles into `draft_warnings` array for warning display without inflating totals.
    - Aggregates 12-month calendar progression matrix (Jan - Dec) for EOBI (employee, employer, total), SESSI (employee, employer, total), and Income Tax withholding.
    - Generates detailed staff-wise schedules: `staff_eobi_schedule` (`annual_eobi.frx` parity), `staff_sessi_schedule` (`sessi.frx` parity), and `staff_tax_schedule` with months count and totals.
    - Aggregates annual grand total KPIs across finalized cycles.
    - Strict multi-tenant isolation (`institution_id = ?` fail-closed).
  - Implemented `PayrollService::getStaffAnnualTaxCertificate(int $institutionId, int $year, int $staffId): array`:
    - Generates employee withholding certificate under Section 149 of the Income Tax Ordinance, 2001.
    - Computes 12-month schedule: Gross salary, Basic salary, Allowances, Deductions, Income Tax withheld, Net salary disbursed.
    - Formats certificate reference (`CERT-TAX-{year}-{institutionId}-{staffId}`) and legal sign-off blocks.
  - Implemented `PayrollService::exportAnnualStatutoryCsv(int $institutionId, ?int $year = null, string $type = 'all', string $institutionName = ''): void` and `exportStaffTaxCertificateCsv(...)`:
    - Streams Excel-compatible CSV with UTF-8 BOM (`\xEF\xBB\xBF`) and spreadsheet formula-injection sanitization (`'`, preg_match on `^[=\+\-\@\t\r]`).
- **Controller & Routing (`student_management/payroll.php`, `includes/url_helpers.php`)**:
  - Registered `'annual'` in `$allowed_tabs`.
  - Added export dispatchers for `export_annual_statutory_csv` and `export_tax_certificate_csv`.
  - Whitelisted new export actions in `includes/url_helpers.php`.
- **UI & Presentation (`student_management/views/payroll/tab_annual.php`, `payroll_layout.php`, `tab_reports.php`)**:
  - Added "Annual Returns & Certificates" top-level tab pill in payroll navigation.
  - Added quick-navigation shortcut button in `tab_reports.php`.
  - Built filter toolbar with Year selector, sub-view navigation pills (Overview & Annual Matrix, Annual EOBI Return, Annual SESSI Return, Income Tax Withholding, Staff Tax Certificate).
  - Prominent draft warning banner alerting users when draft cycles exist in the selected tax year.
  - 5 annual KPI cards, 12-month progression table, staff-wise schedules, and printable Section 149 certificate card with sign-off blocks.
  - Updated `@media print` styles in `payroll.css` and sub-view synchronization in `payroll.js`.
- **Automated Verification**:
  - Added dedicated test suite `tests/test_annual_statutory_reports.php` (8 tests):
    - Finalized/disbursed-only filtering with draft cycle warning verification.
    - Year filter scoping.
    - Annual EOBI totals (Employee, Employer, Grand Total, 2 staff).
    - Annual SESSI totals (Employee, Employer, Grand Total, 2 staff).
    - Annual Income Tax withholding totals.
    - Staff-wise Tax Withholding Certificate totals (Gross, Basic, Allowances, Tax, Net).
    - Multi-tenant isolation guard (Tenant B cannot read Tenant A annual data, cross-tenant certificate fails closed).
    - CSV export streaming, UTF-8 BOM, and formula-injection sanitization.
  - Added Playwright browser QA spec `tests/e2e/specs/50_annual_statutory_and_tax_certificates.spec.js` (3 tests: tab rendering, sub-view toggling, URL state persistence).
  - Verified regression test suites remain green (`tests/test_payroll_reports.php`, `tests/test_payroll_and_eobi_lifecycle.php`, `tests/test_finance_overview_report.php`, `tests/test_endpoint_security_guards.php`, `tools/audit_route_security.php`, Playwright spec 49).

### 2026-09-08 — Product Neutrality: Separation of Online Admissions from Exams & IDs

Cleanly deconstructed and decoupled "Online Admissions" concerns from "Exams & IDs" across the codebase to ensure each domain has distinct architecture, permissions, navigation, and product-neutral terminology:

- **Decoupled Architecture & Entitlements**:
  - `includes/app_context.php`: Removed legacy artificial coupling where `admit_cards` was forcibly disabled whenever the `registration` module was turned off (`$effective_modules['admit_cards'] = false`). Admit cards and candidate roll slips can now function independently of the online applicant registration portal.
  - `includes/ModuleService.php`:
    - Updated catalog description for `admit_cards` from `"provisional admit cards for registrations"` to product-neutral `"Customize and generate examination admit cards, roll slips, and candidate verification."`
    - Removed cascading validation dependency that automatically unchecked `admit_cards` and `admit_card_builder` whenever `registration` was unselected.
  - `student_management/assets/js/module_management.js`:
    - Removed UI event dependency in `updateDependencyUI()` where toggling `#mod_registration` forcibly disabled `#mod_admit_cards`.
- **Sidebar & Information Architecture (`student_management/views/layout/sidebar.php`)**:
  - **Category 6: Online Admissions (`ti ti-forms`)**:
    - Focuses strictly on online registration and applicant processing:
      - Admission Records (`student_admissions.php` / clean route `/admissions`)
      - Admission Form (`registration_builder.php` / clean route `/reg-builder`)
      - Public Portal Entry (`../registration-portal/` with live QR generator preview)
    - Bound to `isModuleEnabled('registration')` and `registration_records` / `registration_form` permissions.
  - **Category 7: Exams & IDs (`ti ti-id-badge`)**:
    - Cleanly separated from registration portal logic to focus purely on enrolled students and examination identity documents:
      - Roll Number Settings (`roll_number_settings.php` / clean route `/roll-number-settings`)
      - Admit Card Designer (`admit_card_builder.php` / clean route `/admit-cards`)
      - Student ID Cards (`id_card_builder.php` / clean route `/id-cards`)
      - Bulk QR Generator for Enrolled Students (`qr_generator.php` / clean route `/qr-generator`)
    - Decoupled visibility from the `registration` module; now independently evaluates permissions (`admit_card_builder`, `student_management`, `students`, or administrative roles).
- **Roll Number & Exam Builder Decoupling (`student_management/roll_number_settings.php`)**:
  - Replaced non-existent `checkPermission('admissions')` check with standard permission checks: `checkPermission('admit_card_builder') || checkPermission('student_management') || checkPermission('students') || in_array($user_role, ['admin', 'institution_admin', 'super_admin'], true)`.
  - Updated breadcrumbs in `student_management/views/settings/roll_number_settings_layout.php` from `Admissions > Roll Number Settings` to `Exams & IDs > Roll Number Settings`.
  - Replaced "Back to Admissions" button link with Admit Card Designer button link (`admit_card_builder.php`), aligning roll numbering directly with examination workflows.
- **Online Admission Form & Public QR Integration**:
  - `student_management/registration_builder.php`: Integrated `includes/qr_image_helper.php` and `includes/url_helpers.php` to compute dynamic public portal entry URLs (`getAbsoluteAppBaseUrl('registration-portal/')`) and generate inline admission QR code data URIs (`scholarAimsQrDataUri`).
  - `student_management/views/registration/portal_controls.php`: Added an "Admission QR & Portal Entry" card allowing admissions staff to inspect the live admission QR code, download/view the high-resolution QR, and open the applicant-facing portal with one click.
- **Header & Breadcrumb Neutralization**:
  - `student_management/views/admit_cards/header.php`: Subtitle updated to `"Customize student examination admit cards, branding, field labels, exam rules, and live print preview."` Breadcrumbs updated to `Dashboard > Exams & IDs > Admit Card Designer`. Added quick shortcut to Roll Number Settings.
  - `student_management/views/id_cards/header.php`: Breadcrumbs updated to `Dashboard > Exams & IDs > Student ID Cards`.
  - `student_management/views/tools/qr_generator/header.php`: Subtitle updated to emphasize enrolled student identity: `"Generate and print bulk QR codes and sticker sheets for enrolled students."` Breadcrumbs updated to `Dashboard > Exams & IDs > Bulk QR Generator`.
  - `student_management/views/admissions/header.php`: Breadcrumbs updated to `Dashboard > Online Admissions > Admission Records`.
  - `student_management/views/registration/header.php`: Title standardized to "Admission Form Builder" (`ti ti-forms`). Breadcrumbs updated to `Dashboard > Online Admissions > Admission Form Builder`.
- **Role Permissions & Route Aliases**:
  - `includes/RoleService.php`: Synchronized permission labels for `registration_form` ('Online Admission Form') and `registration_records` ('Admission Records') with `StaffService::FULL_MODULES_LIST`.
  - `.htaccess` & `student_management/assets/js/app_router.js`: Added backwards-compatible clean alias routes:
    - `/online-admissions` -> `student_admissions.php`
    - `/admission-records` -> `student_admissions.php`
    - `/admission-form` -> `registration_builder.php`
    - `/admit-card-builder` -> `admit_card_builder.php`
- **Verification & Proportional Testing**:
  - PHP syntax check (`php -l`) passed across all modified files with 0 errors.
  - JavaScript syntax check (`node -c`) passed on all modified scripts.
  - `git diff --check` passed with 0 trailing whitespace or formatting issues.
  - Permission matrix verification: `tests/test_permission_access_matrix.php` 100% PASS.
  - Endpoint security audit: `tests/test_endpoint_security_guards.php` and `tools/audit_route_security.php` 100% PASS.
  - Playwright browser E2E test suites passed: `specs/02_spa_navigation.spec.js`, `specs/13_admissions_dashboard_mvp.spec.js`, and `specs/30_admissions_lifecycle_and_quotas.spec.js`.

---

### Module E: SBTE Examination & Sessional Marks Module

**Legacy FoxPro Source Logic Reference**: `sessional.scx`, `marks.scx`, `result.scx`, `dit.dbf`.

#### 1. What Was Implemented
- **Canonical Database Schema & Idempotent Migration**:
  - Created modular migration `includes/migrations/list/m060_examination_results.php` and updated `install/schema.sql` (along with base `exam_policies`, `exam_policy_components`, and `admit_card_clearance_rules` definitions for fresh installs).
  - Schema captures:
    - Primary key and multi-tenant unique index: `(institution_id, academic_session_id, student_id, subject_id)`.
    - Component marks: `sessional_marks`, `board_marks`, `theory_marks`, `practical_marks`, and arbitrary extensible JSON `component_marks`.
    - Weighted compilation fields: `raw_percentage`, `weighted_percentage`, `grace_marks`, `final_percentage`, `grade`, and `status`.
    - Status enum: `'not_entered'`, `'pass'`, `'fail'`, `'grace'`, `'absent'`, `'withheld'`.
    - Audit & exception flags: `is_absent`, `is_withheld`, `withheld_reason`, `remarks`, `entered_by`, and timestamps.
- **Dedicated Domain Service Layer (`includes/ExamResultService.php`)**:
  - `getSubjectRoster(int $sessionId, int $subjectId, ?int $policyId = null)`: Tenant-scoped lookup of active students in subject class, left-joining existing marks and decoding component marks JSON.
  - `saveMarks(int $sessionId, int $subjectId, array $entries, ?int $policyId = null, ?int $userId = null)`: Bulk upsert utilizing prepared SQL with `ON DUPLICATE KEY UPDATE`. Implements 20/80 (sessional/board) and 40/60 (practical/theory) weighted ratio evaluation, automated conditional grace mark award (up to 5 marks or configured policy limit), letter grade resolution (`A+`, `A`, `B`, `C`, `D`, `F`), and status assignment.
  - `calculateComponentScore(array $componentMarks, array $policy)`: Reusable mathematical score compilation engine verifying all policy components, accumulating weighted contribution, determining shortfall, and applying allowable grace marks.
  - `setResultStatus(int $resultId, string $status, ?string $reason = null)`: Dedicated status mutator supporting result withholding with audit reason and absent toggling.
  - `getSubjectSummary(int $sessionId, int $subjectId)`: Aggregates real-time statistics (total records, pass count, grace count, fail count, absent count, withheld count, pass rate %, average score, highest, lowest).
  - `deleteResult(int $resultId)`: Tenant-scoped result record deletion.
- **Exam Policy Extension (`includes/ExamPolicyService.php`)**:
  - Extended with policy getters (`getAllPolicies`, `getPolicyById`), preset catalog (`getPresets` including `sessional_board_20_80`, `practical_theory_40_60`, and `equal_split_50_50`), and `ensureDefaultPolicy` for zero-configuration tenant onboarding.
- **Orchestration Controllers & Views**:
  - `student_management/exam_results.php`: Clean orchestrator controller fetching sessions, subjects, and policies, validating role/permissions, and rendering the presentation layout.
  - `student_management/exam_results_ajax.php`: AJAX dispatcher handling `get_roster`, `save_marks`, `set_status`, `get_summary`, `save_policy`, and `export_csv` with CSRF protection and role authorization.
  - Modular View Partials (`student_management/views/exam_results/`):
    - `header.php`: Title, breadcrumbs (`Dashboard > Exams & IDs > Exam & Sessional Marks`), dynamic board label, and action triggers.
    - `stats_kpi.php`: 4 KPI metric cards (Total Students, Passed with pass rate, Grace Awarded, Attention Required).
    - `filter_bar.php`: Academic Session, Subject, Policy dropdowns, student search filter, and interactive status filter pills (`All`, `Passed`, `Grace`, `Failed`, `Absent`, `Withheld`, `Not Entered`).
    - `marks_table.php`: Roster table with sticky headers, dynamic component input columns, real-time calculation preview, grade badges, status pills, and dropdown actions.
    - `policy_modal.php`: Modal for configuring assessment component weights, pass thresholds, and grace limits with one-click presets.
    - `withhold_modal.php`: Dedicated modal for withholding student results with required reason tracking.
    - `layout.php`: Master container partial linking CSS and JS.
- **Frontend Assets**:
  - `student_management/assets/css/exam_results.css`: Modern UI styling with color-coded grade badges, input focus highlights, changed-input indicators, and responsive card geometry.
  - `student_management/assets/js/exam_results.js`: Real-time calculation preview engine updating weighted score, grace awarded, final score, and grade on every keystroke; batch save mechanism with CSRF tokens; modal handlers; live table search; and client-side status filtering.
- **Navigation, Modular Catalogue & Clean Routing**:
  - `student_management/views/layout/sidebar.php`: Registered under Category 7 (Exams & IDs) as "Exam & Sessional Marks" (`ti ti-report-analytics`).
  - `includes/ModuleService.php`: Added `exam_results` module definition to catalogue.
  - `includes/url_helpers.php`: Registered `'exam_results' => 'exam-results'`.
  - `.htaccess` & `student_management/.htaccess`: Configured clean rewrite rules (`/exam-results` -> `student_management/index.php?module=exam_results.php` and AJAX proxy).
  - `student_management/assets/js/app_router.js`: Registered `exam_results` in `MODULE_SHORT_NAMES`.

#### 2. What Remains
- Cross-subject cumulative student result cards / consolidated transcript layouts (Phase 2 of Module E).
- Final cutover ETL data importer verification (Module G).

#### 3. Files Changed / Added
- **New Files**:
  - `includes/ExamResultService.php`
  - `includes/migrations/list/m060_examination_results.php`
  - `student_management/exam_results.php`
  - `student_management/exam_results_ajax.php`
  - `student_management/views/exam_results/header.php`
  - `student_management/views/exam_results/stats_kpi.php`
  - `student_management/views/exam_results/filter_bar.php`
  - `student_management/views/exam_results/marks_table.php`
  - `student_management/views/exam_results/policy_modal.php`
  - `student_management/views/exam_results/withhold_modal.php`
  - `student_management/views/exam_results/layout.php`
  - `student_management/assets/css/exam_results.css`
  - `student_management/assets/js/exam_results.js`
  - `tests/test_exam_result_service.php`
  - `tests/e2e/specs/31_exam_results_and_sessional_marks.spec.js`
- **Modified Files**:
  - `includes/ExamPolicyService.php`
  - `includes/ModuleService.php`
  - `includes/url_helpers.php`
  - `install/schema.sql`
  - `student_management/views/layout/sidebar.php`
  - `student_management/assets/js/app_router.js`
  - `.htaccess`
  - `student_management/.htaccess`
  - `foxpro_updates.md`

#### 4. Tests Run & Verification
- **PHP Syntax (`php -l`)**: 100% PASS across all 18 touched PHP files (0 syntax errors).
- **JavaScript Syntax (`node -c`)**: 100% PASS on `exam_results.js` and `app_router.js`.
- **Code Style (`git diff --check`)**: 100% PASS with 0 whitespace errors.
- **Exam Policy Unit Test (`tests/test_exam_policy_service.php`)**: 100% PASS (28 assertions verified).
- **Exam Result Service Unit Test (`tests/test_exam_result_service.php`)**: 100% PASS (28 assertions verified):
  - 20/80 sessional to board weighted compilation verified.
  - 40/60 practical to theory alternative ratio compilation verified.
  - Grace marks evaluation (&le; 5 marks awarded, > 5 marks failed) verified.
  - Absent and Withheld flags with reason verified.
  - Multi-tenant cross-boundary isolation (read, write, status, delete) verified.
- **Route Security Audit (`tools/audit_route_security.php`)**: 100% PASS (all endpoints secured).
- **Modernization Audit (`tools/audit_modernization.php`)**: 100% PASS (16 PHP files, 2 JS files, UI & CSS consistency, backup archive & restore drill).
- **Playwright Browser E2E Tests**:
  - `specs/02_spa_navigation.spec.js`: 18/18 PASS (0 failed).
  - `specs/31_exam_results_and_sessional_marks.spec.js`: 2/2 PASS (page layout, KPI metrics, filter controls, policy modal, and preset builder).

#### 5. Product-Neutrality Notes
- Visible user-facing UI labels use strictly product-neutral terminology: "Board Exam", "Sessional Marks", "Exam Results", "Theory Marks", "Practical Marks", "Examination & Sessional Policy".
- The board authority name is dynamically resolved per tenant via `ExamPolicyService::resolveBoardLabel()` (e.g. defaulting to configured Board Exam or custom board) without hardcoding SBTE or institute-specific strings in client-facing layouts.
