# ScholarAIMS — Fee Reports UI Standardization Audit

This document establishes the verified inventory and structural audit of all 12 dedicated fee reports in ScholarAIMS. Every field, ID, service call, export action, and legacy constraint below has been verified directly against the live codebase (`student_management/fee_reports.php`, `includes/FeeReportService.php`, `student_management/views/fee_reports/*`, and `tests/`).

---

## 1. Master Report Inventory & Standardization Matrix

| # | Canonical Route | Existing View Partial | Service Method / Data Source | Filter Form ID | Current KPI Count | Primary Table ID | Export Action | Print Action | FoxPro / Legacy Logic | Existing Empty State | Browser-Test Coverage | Inconsistency / Risk |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| **1** | `/fee-reports/overview` | `rollup_tab.php` (with `stat_cards.php`, `breakdowns.php`) | `FeeService::getPaymentReport()` & `FinanceOverviewService::getFinanceOverviewReport()` | *None* (uses global presets & `#customDateForm`) | 5 in `stat_cards.php` + 4 in `rollup_tab.php` | *None* (Breakdown tables: Payment Methods, Invoice Titles) | PDF & CSV (`data-fee-reports-action="export-pdf"`, `data-fee-reports-action="export-csv"`, `data-rollup-export="csv"`) | *None* | Executive financial rollup, accrual vs cash basis, cross-module Daybook vouchers | Sub-pane empty notices (`sa-table-empty-state`) | `44.01`, `44.03`, `44.06` | Mixes dashboard cards, breakdown tables, and multi-domain rollup into one view without standardized container shells. |
| **2** | `/fee-reports/daily-cash` | `daily_cash_tab.php` | `FeeService::getDailyCashCollectionReport()` | `dailyCashFilterForm` | 4 cards (Collections, Cash, Bank/Digital, Unique Students) | `dailyCashTable` | CSV (`export_daily_cash_csv`, `#exportDailyCashBtn`) | A4 Print (`type=daily_cash`, `#printDailyCashBtn`) | `fee_daily.scx`, `fee_daily.frx`, `fee_daily_yearwise.frx`, cashier shift tracking, 1st/2nd/3rd academic year grouping | `.daily-cash-empty-row.report-empty-row` with standardized `.sa-table-empty-state` and Payment Register action | `44.02`, `44.05`, `44.07`-`44.13`, `tests/test_fee_reports_legacy_parity.php` | Phase 1 pilot migrated to the shared context, filter, KPI, content, empty-state, and disclosure components. |
| **3** | `/fee-reports/payments` | `payments_table.php` | `FeeService::getPaymentReport()` | *None* (inherits global date presets) | 0 inside partial (5 in overview header) | `reportsTable` | PDF & CSV (`header.php` dropdown) | *None* | Chronological collection receipts, payment date basis (`p.payment_date`), cashier audit | `.report-empty-row` with `.sa-table-empty-state` and period switch buttons | `44.04 (payments)` | Lacks dedicated filter panel and dedicated KPI strip when viewed in isolation. |
| **4** | `/fee-reports/challan-register` | `challan_register_tab.php` | `FeeService::getChallanRegisterReport()` | `challanRegisterFilterForm` | 4 cards (Issued, Paid, Open/Partial, Outstanding) | `challanRegisterTable` | CSV (`export_challan_register_csv`, `#exportChallanRegisterBtn`) | A4 Print (`type=challans`, `#printChallanRegisterBtn`) | `voucher.scx`, `voucher1.frx`, `voucher_mas.dbf`, `YEAR(DATE()) - PADL(cno, 6, "0")` | `.sa-table-empty-state` with date range clear action | `44.04 (challan-register)` | Embedded inner title and separate card container; actions duplicated between top and table. |
| **5** | `/fee-reports/defaulters` | `defaulters_table.php` | `FeeService::getPaymentReport()` | *None* (inherits session/global filters) | 4 cards (Outstanding Balance, Defaulter Invoices, Unique Students, Overdue Invoices) | `defaultersTable` | PDF & CSV (`header.php` dropdown) | *None* | Invoice aging, outstanding balance formula, session clearance | `.defaulter-empty-row` with standardized `report_empty_state.php` | `44.04 (defaulters)`, `44.09e` | Batch B standardized layout completed and accepted (`8bee718`). Wrapped in context strip, 4-KPI grid, content shell, empty state, and disclosures; tour anchor `data-tour="reports-defaulters-table"` preserved. |
| **6** | `/fee-reports/installment-balances` | `installment_balance_tab.php` | `FeeService::getStudentInstallmentBalanceReport()` | `installmentBalanceFilterForm` | 4 cards (Students, Installments, Paid Amount, Outstanding Balance) | `installmentBalanceTable`, `foxproYearBalanceTable`, `foxproInstallmentAuditTable` | CSV (`export_student_installment_balances_csv`, `#exportInstallmentBalancesBtn`) | *None* | FoxPro 14-installment matrix, non-sequential year grouping (Y1: 1,2,3,10,13,14; Y2: 4,5,6,11; Y3: 7,8,9,12), `AMOUNTA(year) - SUM(AMOUNT) - RET_AMOUN(year)` | Standardized `report_empty_state.php` | `44.04 (installment-balances)`, `44.05`, `44.09f`, `44.11` | Batch B standardized layout completed and accepted (`8bee718`). Preserves filter shell `#installmentBalanceFilterForm`, reset button, 4-KPI grid, authoritative table `#installmentBalanceTable`, historical snapshot `#foxproInstallmentSnapshot`, audit tables, and disclosures. |
| **7** | `/fee-reports/fee-heads` | `fee_heads_tab.php` | `FeeService::getPaymentReport()` | *None* (Filter pills: all, tuition, other, board) | 4 cards (Tuition, Other, Board/SBTE, Rate) | `feeHeadsTable` | PDF & CSV (`data-fee-heads-export`) | *None* | Item-level vs invoice-title classification fallback, SBTE board fees | `.fee-head-empty-row` | `44.04 (fee-heads)`, `specs/46_fee_heads_report.spec.js` | Uses filter pills rather than form inputs; inner header duplicates page header; export dropdown inside tab card. |
| **8** | `/fee-reports/other-fees` | `other_fee_register_tab.php` | `FeeService::getOtherFeeReport()` | `otherFeeFilterForm` | 4 cards (Charges, Gross, Discount, Outstanding) | `otherFeeRegisterTable` | CSV (`export_other_fee_csv`, `#exportOtherFeeRegisterBtn`) | *None* | `other_fee.dbf`, `other_fee_ii.dbf`, auxiliary charges, board exam fees | Table empty row (`colspan`) | `44.04 (other-fees)` | Inline alert notices; custom export button floating top-right instead of page header. |
| **9** | `/fee-reports/concessions` | `concession_tab.php` | `FeeService::getConcessionReport()` | `concessionFilterForm` | 4 cards (Total Discount, Beneficiaries, Invoiced Value, Waiver Rate) | `concessionRegisterTable`, `foxproLegacyCreditTable` | CSV (`export_concession_csv`, `#exportConcessionRegisterBtn`) | *None* | `exemption.scx`, 100% Freeship, 50% Half, 25% Quarter, Re-Admission, itemized vs header fallback, `RET_AMOUN` credit audit | Table empty row (`colspan`) | `44.04 (concessions)` | Inner header and disclaimer alert; secondary audit table lacks unified disclosure wrapper. |
| **10** | `/fee-reports/student-ledger` | `ledger_tab.php` | `FeeService::getPaymentReport()` | *None* (Sub-tab navigation) | Variable per sub-tab (Trial Balance: 3, Cash Book: 3, Bank Book: 3, Voucher Summary: 3, Reconciliation: 4, Aging: 5) | `trialBalanceTable`, `cashBookTable`, `bankBookTable`, `voucherSummaryTable`, `feeReconTable`, `receivableAgingTable` | CSV (`data-ledger-export`) | *None* | Double-entry general ledger, CRV/BRV/CPV/BPV/JV vouchers, Cash & Bank book reconciliation, 30/60/90-day aging | Custom empty states per sub-table | `44.04 (student-ledger)`, `specs/47_ledger_reports_browser_qa.spec.js` | Sub-tabs have varying card shapes, mixed export dropdowns, and deep accounting structures that require careful containment. |
| **11** | `/fee-reports/admit-card-clearance` | `admit_card_clearance_tab.php` | `ExamPolicyService::getAdmitCardClearanceReport()` | `admitCardClearanceFilterForm` | 4 cards (Eligible, Blocked, Rules, Assessed) | `admitCardClearanceTable` | CSV (`export_admit_card_clearance_csv`, `#exportAdmitCardClearanceBtn`) | *None* | `exam_3rd_conv_print.scx`, SBTE exam financial clearance rules (convocation, project, study visit, 14 installments) | Table empty row (`colspan`) | `44.04 (admit-card-clearance)` | Policy configuration warning alerts styled inline; filter form lacks icon reset button. |
| **12** | `/fee-reports/reconciliation` | `reconciliation_tab.php` | `FeeService::getPaymentReport()` | *None* | 4 cards (Batches, Bank Amount, Posted Amount, Difference) | `bankScrollTable` | *None* (Retired) | *None* | Retired bank scroll automation notice, migration guide to Daybook | Empty historical table notice | `44.04 (reconciliation)`, `specs/45_bank_reconciliation_report.spec.js` | Displays historical guidance; has legacy table IDs for test assertions that must remain intact. |

---

## 2. Standardized Visual Architecture (Phase 1 Contract)

All report pages will follow a strict, scannable vertical structure:

```text
┌───────────────────────────────────────────────────────────────────────────────┐
│ 1. Unified Page Header (renderPageHeader)                                     │
│    - Canonical Report Title & Subtitle                                        │
│    - Top-Aligned Header Actions (Print Register, Export CSV/PDF dropdowns)   │
├───────────────────────────────────────────────────────────────────────────────┤
│ 2. Report Context / Basis Row (report_context.php)                            │
│    - Date Basis Badge (e.g. p.payment_date, i.created_at)                     │
│    - Active Session / Scope indicator                                         │
│    - Compact FoxPro lineage / audit note                                      │
├───────────────────────────────────────────────────────────────────────────────┤
│ 3. Filter Panel (report_filter_shell.php)                                     │
│    - Responsive grid (Date, Technology, Academic Year, Shift, Method, Cashier)│
│    - Primary Submit Filter Button                                             │
│    - Icon-only Reset Button with tooltip                                      │
├───────────────────────────────────────────────────────────────────────────────┤
│ 4. KPI Strip (report_kpi_grid.php)                                            │
│    - Equal-dimension metric cards (no cards inside cards)                     │
│    - Standard typography, badges, and local icons                             │
├───────────────────────────────────────────────────────────────────────────────┤
│ 5. Primary Content Shell & Table (report_content_shell.php)                   │
│    - Responsive table container                                               │
│    - Grouping / subtotals bars (e.g. operator, academic year)                 │
│    - Standard empty state (report_empty_state.php)                            │
├───────────────────────────────────────────────────────────────────────────────┤
│ 6. Audit & Source Disclosure (report_disclosure.php)                          │
│    - Calculation basis & FoxPro parity rules                                  │
│    - Warnings & policy configuration notices                                  │
└───────────────────────────────────────────────────────────────────────────────┘
```

---

## 3. Reusable Presentation Components (`views/fee_reports/components/`)

1. **`report_context.php`**: Compact context strip rendering date basis badge, active academic session, and legacy lineage note.
2. **`report_filter_shell.php`**: Form wrapper providing standardized padding, border, and button container for report filters.
3. **`report_kpi_grid.php`**: Standardized KPI cards grid with consistent dimensions, colors, and typography.
4. **`report_content_shell.php`**: Standardized white card wrapper for primary data tables, retaining responsive horizontal scrolling inside the container.
5. **`report_empty_state.php`**: Standardized zero-records empty state with local icon, title, description, and action button.
6. **`report_disclosure.php`**: Subdued bottom audit footer outlining calculation sources, FoxPro parity rules, and policy disclaimers.

---

## 4. Phase 1 Pilot Scope: Daily Cash Collection Register

- **View Partial**: `student_management/views/fee_reports/daily_cash_tab.php`
- **Controller & Routing**: `student_management/fee_reports.php` -> `daily-cash`
- **Actions in Header**: Print Register (`print_fee_report.php?type=daily_cash`) and Export CSV (`fee_reports.php?action=export_daily_cash_csv`)
- **Preserved IDs & Selectors**:
  - Filter Form ID: `#dailyCashFilterForm`
  - Table ID: `#dailyCashTable`
  - Print Button ID: `#printDailyCashBtn`
  - CSV Export Button ID: `#exportDailyCashBtn`
  - Reset Button ID: `#dailyCashResetBtn`
  - Field names: `daily_date`, `daily_technology_id`, `daily_academic_year`, `daily_shift`, `payment_method`, `cashier_id`, `search`
- **No calculations, SQL queries, or data transformations are altered.**

---

## 5. Progress & Controlled Migration Batch Tracking

| Status | Reports | Count |
| :--- | :--- | ---: |
| **Completed** | Daily Cash Collection Register; Payment Register; Challan Register; Defaulters Report; Student Installment Balances | 5 |
| **Remaining** | Fee Head Summary; Other Fee Register; Concessions & Freeship; Admit Card Exam Clearance; Finance Overview; Bank Reconciliation Retirement Notice; Student Ledger Audit Bridge | 7 |
| **Total** | Complete Fee Reports module | 12 |

Current progress: **5 of 12 reports complete (41.7%)**. There are **3 controlled batches remaining**, beginning with Batch C.

### Controlled Migration Batches

| Order | Batch | Reports | Status | Primary Risk / Notes |
| :--- | :--- | :--- | :--- | :--- |
| 1 | Phase 1 Pilot | Daily Cash Collection Register | Completed and remediated | Established and validated shared report components and mobile empty-state behavior. |
| 2 | Batch A: Payment and Challan Core | Payment Register; Challan Register | Completed and remediated | Preserved payment-period semantics, export-preview parameters, FoxPro challan numbering, CSV schema, and A4 printing. |
| 3 | Batch B: Student Balances and Arrears | Defaulters Report; Student Installment Balances | Completed and accepted (`8bee718 Standardize fee reports batch B UI`) | Preserved invoice-generated installment schedules, FoxPro 14-slot/year mappings, retained credits, aging, outstanding balances, Shepherd tour step 52.09, and mobile containment. |
| 4 | Batch C: Fee Heads and Auxiliary Charges | Fee Head Summary; Other Fee Register | Planned / Not started | Preserve item-level allocation authority, billing classifications, board/SBTE charges, and legacy fallback disclosures. |
| 5 | Batch D: Welfare and Clearance | Concessions & Freeship; Admit Card Exam Clearance | Planned / Not started | Preserve concession precedence/tiering and fail-closed examination clearance policies. |
| 6 | Batch E: Overview and Specialist Views | Finance Overview; Bank Reconciliation Retirement Notice; Student Ledger Audit Bridge | Planned / Not started | Preserve cross-module rollups, retired-feature honesty, and the accounting-domain boundary with Daybook. |

### Mandatory Review Gate Rule
Each batch must stop for independent review before the next batch begins. Batches C–E remain strictly planned and not started until approved.
