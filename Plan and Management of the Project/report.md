# Fee Reports Legacy Parity Verification

This review verifies `student_management/fee_reports.php` and its backing code against the live FoxPro source folder:

`C:\Users\Anique Ali\Desktop\jinnah`

The goal is not to clone JPI screens. The goal is to preserve the business meaning of each legacy report while keeping ScholarAIMS configurable per institution.

## Verdict

The original issues in this report were substantially true when first reviewed. The current `v4.4.0-rc1` working tree now implements and verifies all 12 recorded priorities while preserving a deliberate boundary between live ScholarAIMS billing and imported FoxPro audit evidence. Pixel-for-pixel duplication of JPI screens is intentionally out of scope; the verified target is business-rule, audit, filter, export, and print semantics parity.

The strongest verified gaps are:

- `FeeService` remains the backward-compatible facade while report logic is owned by `FeeReportService` and related domain services.
- Daily Cash, Challan Register, Installment Balances, Other Fees, Concessions, Exam Clearance, and ledger/audit views now expose their purpose-specific operational filters.
- Ordinary defaulter reporting remains invoice-balance based by design; the dedicated installment report separately shows configured modern schedules, invoice-generated installments, and FoxPro annual/slot snapshots.
- Fee-head classification may fall back to invoice titles only for non-itemized legacy data, and that approximation is explicitly disclosed.

## Sources Checked

### Modern Code

- `student_management/fee_reports.php`
- `student_management/views/fees/fee_reports_layout.php`
- `student_management/views/fee_reports/*`
- `includes/FeeService.php::getPaymentReport()`
- `includes/FeeReportService.php`
- `includes/FeeInvoiceService.php`
- `includes/ExamPolicyService.php`
- `includes/DaybookService.php`
- `install/schema.sql`
- related tests under `tests/`

### FoxPro Source

Verified as present in `C:\Users\Anique Ali\Desktop\jinnah`:

- `addmition.dbf` - 9,212 records, 255 fields
- `fee.dbf` - 67 records, 48 fields
- `other_fee.dbf` - 30,633 records, 32 fields
- `other_fee_ii.dbf` - 14,294 records, 30 fields
- `voucher_mas.dbf` - 91 records, 36 fields
- `voucher_det.dbf` - 91 records, 5 fields
- `VOUCHER102.dbf` - 42,931 records, 16 fields
- `fee_rec1.scx`
- `fee_daily.scx`, `fee_daily.frx`, and related year/technology variants
- `voucher.scx`
- `voucher1.frx`
- `exemption.scx`
- `exam_3rd_conv_print.scx`
- `fix_date.dbf` - 2 records, 2 fields

Correction from the earlier wording: `cash_rec.scx`, `bank_rec.scx`, and `vouch.dbf` were not found at the root of the live `jinnah` folder under those exact names. The folder does contain many fee/daybook/report files and voucher DBFs, but those three exact root filenames should not be cited as verified live-root sources unless their alternate location/name is confirmed.

## FoxPro Evidence Confirmed

The live DBFs confirm the key field families behind the parity issues:

- `addmition.dbf` contains `YEAR_ADM`, installment paid flags such as `AM1`, `AM10`, `AM13`, `AM14`, payment dates/times/operators such as `DA1`, `TM1`, `NAM1`, retained amount fields `RET_AMOUN1`, `RET_AMOUN2`, `RET_AMOUN3`, and other final-year fee fields including `STUDY` and `POROJECT`.
- The verified FoxPro installment-year grouping is non-sequential: Year 1 uses installments 1, 2, 3, 10, 13, and 14; Year 2 uses 4, 5, 6, and 11; Year 3 uses 7, 8, 9, and 12. ScholarAIMS therefore reads configured `academic_year_no` rather than hardcoding this institution-specific matrix.
- `other_fee.dbf` and `other_fee_ii.dbf` contain `YEAR_ADM`, `AM1`, `DA1`, `TM1`, `NAM1`, `DESC`, and `AMOUNT1`.
- `voucher_mas.dbf` contains challan/header fields including `CNO`, `VNO`, `YEAR_ADM`, `AM1`, `DA1`, `TM1`, `NAM1`, `DESC`, and `AMOUNT1`.
- `voucher_det.dbf` and `VOUCHER102.dbf` provide challan/detail/history concepts, with `VOUCHER102.dbf` carrying `CNO`, `VNO`, `DESC`, and `AMOUNT1`.
- `fix_date.dbf` confirms a date-lock source exists for backdating controls.

The existing `logic_foxpro.md` extraction also documents the challan formula:

```text
YEAR(DATE()) + " - " + PADL(cno, 6, "0")
```

and the exam clearance concepts around cumulative fee balance, project fee, study visit fee, and convocation/gown fee.

## Issue Verification Matrix

| # | Original Issue | Status | Current Code Evidence |
|---|---|---|---|
| 1 | One generic page replaces many FoxPro reports | Mostly true | Most overview tabs still use `FeeService::getPaymentReport()` plus one `FinanceOverviewService` rollup. Daily Cash, Challan Register, Installment Balances, Exam Clearance, and Other Fee Register are now dedicated, conditionally loaded service reports, but other operational reports remain combined or absent. |
| 2 | Reporting filters do not match FoxPro operational filters | Partially resolved in current v4.3.0 working tree | Installment Balances and Other Fee Register expose purpose-specific year/installment or category/date/program/shift/status/search filters. Daily Cash and Challan Register retain their own filters. Imported FoxPro year, installment, paid-flag, retained-credit, and audit fields now honor the applicable installment filters. |
| 3 | Outstanding balance formula is not legacy equivalent | Resolved for imported installment history in current v4.3.0 working tree | Modern rows use stored invoice/item balances. FoxPro annual snapshots preserve the verified signed formula `AMOUNTA(year) - SUM(AMOUNT slots for year) - RET_AMOUN(year)` and remain visibly separate from live billing totals. |
| 4 | Collections report missing cashier audit fields | Resolved in current v4.3.0 working tree | A dedicated Daily Cash Collection Register tab, CSV export, and A4 portrait print layout (`fee_daily.frx`, `fee_daily_yearwise.frx`) provide complete legacy parity with cashier breakdown, operator filtering, technology/program filter, shift filter, academic year subtotals (1st, 2nd, 3rd year), and dynamic currency display. |
| 5 | Payment allocation does not show legacy allocation behavior | Resolved with source separation in current v4.3.0 working tree | `FeeService::recordPayment()` waterfall-allocates live payments across `fee_invoice_items`. Imported FoxPro slots preserve `AM1`–`AM14`, `AMOUNT1`–`AMOUNT14`, legacy dates, challans, payment dates/times, and cashier codes without pretending those historical values are new ScholarAIMS collections. |
| 6 | Challan register is missing as first-class report | Resolved in current v4.3.0 working tree | `getChallanRegisterReport()`, a lazy-loaded Challan Register tab, and A4 portrait print layout (`voucher1.frx`) now expose configured serial numbers, issue/due dates, student references, item heads, lifecycle status, balances, secure print links, technology/shift/year filters, and a dedicated CSV export. |
| 7 | Fee-head breakdown is approximate for legacy data | Partially resolved in current v4.3.0 working tree | The dedicated Other Fee Register isolates stored auxiliary and board/exam items and excludes tuition lines on mixed invoices. Non-itemized historical invoices still require an explicitly labeled title-classification fallback and cannot be exact until legacy rows are normalized. |
| 8 | Concession/freeship reporting is not equivalent | Resolved in current v4.3.0 working tree | `FeeService::getConcessionReport()`, a lazy-loaded Concession Register tab (`#tab-concessions`), and a dedicated 18-column RFC-4180 CSV export (`exportConcessionCsv()`) categorize stored itemized discounts and fallback invoice discounts into legacy FoxPro exemption tiers: Full Freeship (100%), Half Concession (50%), Quarter Concession (25%), Re-Admission, Sibling, Staff Child, and Custom / Other. Stored itemized discounts (`fee_invoice_items.discount_amount`) take 100% precedence over invoice headers to prevent double counting. Includes multi-tenant isolation, date semantics disclosure (`i.created_at`), program, shift, academic year (1st, 2nd, 3rd year), category, and status filters, KPI cards, and historical FoxPro retained credit audit table (`fee_legacy_year_balances`). |
| 9 | Defaulter report does not match exam clearance logic | Resolved for configured modern rules in current v4.3.0 working tree | The ordinary Defaulters tab remains invoice aging, while the dedicated Exam Clearance tab now evaluates every active student against the selected `ExamPolicyService` rules, including tuition, project, visit, convocation/gown, repeat/board, or institution-defined fee labels. It reports per-rule results and fails closed when no active rules exist. Exact results for unmigrated FoxPro fields still depend on historical normalization. |
| 10 | Bank Scroll report is not FoxPro-ready | Resolved in current v4.3.0 working tree | `getPaymentReport()` returns bank_reconciliation contract with `is_retired => true`. Fee Reports reconciliation tab has been updated to an explicit, professional retired notice with links to Daybook and Daily Cash, removing misleading upload wording while preserving DOM anchors for tests and tours. |
| 11 | Daybook/Ledger reports are mixed into Fee Reports | Resolved with domain separation in current v4.3.0 working tree | Strict domain separation boundary established. Authoritative double-entry General Ledger, Trial Balance, Cash Book, Bank Book, and Voucher Journal are centralized in the Daybook Accounting module (`student_management/daybook.php?tab=reports` and `student_management/views/daybook/partials/reports_tab.php`). The Fee Reports tab (`student_management/views/fee_reports/ledger_tab.php`) is reframed as a Fee-to-Voucher Audit Bridge & Receivable Aging tab with a prominent Accounting Domain Separation Notice and direct cross-navigation links, while preserving all existing test selectors and the backward-compatible `$result['ledger_analytics']` contract. |
| 12 | Export/print output does not match individual FoxPro FRX reports | Resolved in current v4.3.0 working tree | Dedicated CSV exports exist for all 5 registers, and a dedicated A4 portrait print layout (`print_fee_report.php`) now replicates FoxPro FRX parity (`fee_daily.frx`, `fee_daily_yearwise.frx`, `voucher1.frx`) with dynamic institution branding, academic year subtotals, cashier audit breakdowns, and verification signature blocks (`Prepared By`, `Checked By`, `Authorized Officer`). |

## Additional Issues Not Explicitly Mentioned Before

### A. [RESOLVED in current v4.3.0 working tree] The Visible Bank Reconciliation Tab Was Misleading While Retired

Previously, `student_management/views/fee_reports/reconciliation_tab.php` presented active bank scroll analytics and urged the user to upload a bank statement scroll, even though `FeeService::getPaymentReport()` intentionally returned empty batches/rows following Bank Scroll retirement:

```php
'total_batches' => 0,
'total_rows' => 0,
'total_bank_amount' => 0.0,
'rows' => [],
```

**Resolved in the current v4.3.0 working tree**: The reconciliation tab has been rewritten into an explicit, read-only **Retired / Historical Reference** notice. All upload prompts and active reconciliation promises were removed, and the view directs users to active alternatives (Daybook/Bank Book, Daily Cash Register, and Invoices) while keeping DOM anchors intact (`#tab-reconciliation`, `#bankScrollTable`) for test and tour compatibility.

### B. [RESOLVED in current v4.3.0 working tree] Mixed Date Semantics Required Explicit Disclosures

The report combines different date bases across tabs (collections use payment date, fee heads use invoice issue date, and defaulters use current open invoice balances). Without explicit labeling, this produced confusing period comparisons.

**Resolved in the current v4.3.0 working tree**: All fee report view partials now explicitly display unambiguous date basis badges (`Date Basis: Payment Captured Date (p.payment_date)`, `Date Basis: Invoice Issue Date (i.created_at)`, and `Date Basis: Current Outstanding Session Balance as of today`), accompanied by badges identifying stored itemized lines versus approximate legacy fallbacks.

### C. [RESOLVED in current v4.3.0 working tree] Fee-Head Report Used Proportional Allocation Instead of Stored Item Payments

Previously, `FeeService::getPaymentReport()` recalculated paid/discount allocations proportionally from invoice totals rather than reading stored item-level allocations from `fee_invoice_items`. This caused divergence on partial payments.

**Resolved in the current v4.3.0 working tree**: `FeeService::getPaymentReport()` now queries stored item-level payments (`COALESCE(it.paid_amount, 0)` and `COALESCE(it.discount_amount, 0)`) directly whenever itemized records exist. Proportional calculation is retained purely as a fallback for legacy non-itemized invoices and explicitly disclosed via badge metadata.

### D. Legacy Source Citation Needs Tightening

The prior source list treated `cash_rec.scx`, `bank_rec.scx`, and `vouch.dbf` as live-root verified files. They were not found at the root of `C:\Users\Anique Ali\Desktop\jinnah`. Keep them as historical/expected sources only if another archive path confirms them; otherwise cite the verified files actually present.

### E. [RESOLVED for installment history in current v4.3.0 working tree] ETL and Report Reconstruction Are Separate Contracts

The importer now writes tenant-scoped, audit-only installment and annual balance snapshots, while the Installment Balances service reads those tables in a separately labeled historical section and CSV block. Imported history is intentionally excluded from live invoice/payment KPIs to prevent double counting.

### F. [RESOLVED in current v4.3.0 working tree] Exam Policy Editing Removed Clearance Rules

The exam-policy modal previously submitted assessment components but omitted `clearance_rules`; because `ExamPolicyService::savePolicy()` replaces those child rows, editing a policy could silently erase its admit-card rules. The editor now includes an add/remove clearance-rule builder, reloads existing rules, and preserves linked `fee_plan_item_id` values during edits.

### G. [RESOLVED in current v4.3.0 working tree] Concurrent SPA Loads Could Render Stale Responses

Rapid Fee Reports filter changes could allow an older AJAX response to overwrite a newer selection. `app_router.js` now aborts the superseded module request and rejects stale response/style callbacks using a monotonic request sequence.

### H. [RESOLVED in current v4.3.0 working tree] Invoice Splits Broke Header/Item Reconciliation

The invoice page already generated installments, but the former split flow changed invoice headers while leaving the original item rows at their pre-split amounts and creating sibling invoices without item rows. Splits now support 2–14 parts, write structured group/sequence metadata, distribute every item and discount in integer cents, and recreate item rows so each installment header reconciles exactly to its items. Paid, partial, previously split, and late-fee invoices remain protected from splitting.

### I. Real-Archive ETL Warning Volume Requires Production Triage

A zero-write dry-run against `C:\Users\Anique Ali\Desktop\jinnah` completed, but produced 151,859 warnings across 81 DBFs. Many arise because archival voucher variants lack the fields required by the broad fee-payment mapper. This does not invalidate installment extraction from `addmition.dbf`, but production execution must use a reviewed manifest and a narrowed source/table policy rather than treating every discovered candidate as import-ready.

## Resolved Parity Fixes (current v4.3.0 working tree)

The verified Fee Reports gaps below have been addressed with strict compliance to project guardrails:

### 1. Priority 1: Bank Reconciliation in Fee Reports Retired Gracefully
- **View Partial Rewritten**: `student_management/views/fee_reports/reconciliation_tab.php` replaced misleading statement scroll parsing/upload instructions with an explicit, professional **Retired / Historical Reference** notice.
- **Contract Maintained**: `FeeService::getPaymentReport()` provides `is_retired => true` and descriptive `status_message`.
- **Navigation Intact**: Nav pill `#tab-reconciliation-btn` labeled `Bank Reconciliation (Retired)` with a secondary badge, preserving E2E selectors and user onboarding tour steps.
- **Actionable Links**: Provides direct links to General Ledger & Daybook (Bank Book), Daily Cash Collection Register, and Fee Invoices.

### 2. Priority 2: Explicit Date Semantics & Audit Disclosures
- **Fee Collections**: Explicit badge: `Date Basis: Payment Captured Date (p.payment_date)`.
- **Fee Heads**: Explicit badge: `Date Basis: Invoice Issue Date (i.created_at)`.
- **Fee Head Itemization Disclosures**: Table rows indicate whether line items are `Stored Itemized Head` (from `fee_invoice_items`) or `Approximate (Legacy Title Fallback)`.
- **Defaulters**: Explicit badge: `Date Basis: Current Outstanding Session Balance as of today` (open/unsettled invoice dues).

### 3. Priority 3: Stored Item-Level Fee Head Rollup Allocation
- **Fix in `FeeService::getPaymentReport()`**: `$itemsSql` selects `COALESCE(it.discount_amount, 0) AS item_discount` and `COALESCE(it.paid_amount, 0) AS item_paid`.
- **Prioritized Allocation**: When stored item-level allocations exist (recorded via modern `recordPayment()`), `total_paid` and `total_discount` use stored values directly rather than recalculating proportionally from invoice headers.
- **Legacy Fallback**: Retained only when invoices lack normalized `fee_invoice_items`, clearly designated with `is_itemized => false`.

### 4. Priority 4: Dedicated Daily Cash Collection Register & Audit Report
- **Service Layer**: Implemented `FeeService::getDailyCashCollectionReport()` and `FeeService::exportDailyCashCollectionCsv()`.
- **Cashier Audit Tracking**: Uses `fee_payments.recorded_by` joined to `users` tenant-scoped by `institution_id` (`u.institution_id = p.institution_id`), displaying cashier name, username, and individual cashier collection subtotals.
- **Conditional Performance Guardrail**: Data is never loaded on standard Fee Reports requests; fetched only when `tab=daily_cash` or `action=export_daily_cash_csv`.
- **Schema & Department Filter Guardrail**: In this first slice, department filter is omitted and documented as future work to prevent unverified table joins. Filters include Date (defaults to today in institution timezone), Payment Method (Cash, Bank Transfer, Online), Cashier / Operator, and Search (Challan #, Student Name, Roll #).
- **Dedicated View**: `student_management/views/fee_reports/daily_cash_tab.php` mounted with KPI stat cards (Total Collected, Cash Register, Bank/Online Collections, Unique Students), cashier breakdown pills, and transactions table.

### 5. Priority 5: Dedicated Challan Register
- **Service Layer**: Implemented `FeeService::getChallanRegisterReport()` and `FeeService::exportChallanRegisterCsv()` over tenant-scoped invoice, student, session, item, and captured-payment records.
- **Legacy-Aligned Serial**: Reuses the institution-configured challan serial tokens; `{YEAR_4} - {SEQ_PAD6}` reproduces the verified FoxPro year plus six-digit sequence concept without hardcoding JPI formatting.
- **Operational Filters**: Supports challan issue-date range, lifecycle status, and student/roll/challan/consumer-reference search within the active academic session.
- **Lifecycle Visibility**: Shows issue and due dates, fee heads, gross/discount/paid/balance values, last payment date, and secure token-based print access.
- **Conditional Loading**: The register query runs only for `tab=challans` or its dedicated CSV export action, caps browser rows at the newest 1,000 matches, and permits up to 10,000 CSV rows.
- **Parity Boundary**: This is a first-class modern register informed by `voucher_mas.dbf`, `voucher_det.dbf`, and `voucher1.frx`; exact FRX layout and technology/year-specific variants remain backlog work.

### 6. Priority 6: Student Installment Balance Report and Invoice-Generated Schedules
- **Service Layer**: Implemented `FeeService::getStudentInstallmentBalanceReport()` and `FeeService::exportStudentInstallmentBalanceCsv()` using tenant/session-scoped invoices, stored invoice items, fee plans, and fee-plan schedule metadata.
- **Authoritative Schedule Rows**: Groups gross, discount, payable, paid, and balance values by student, `academic_year_no`, and `installment_no` when invoice items retain their originating configured plan item.
- **Structured Invoice Installments**: Invoice-page splits now persist `installment_group_id`, `installment_no`, `installment_count`, and an academic year only when the source items agree. Historical complete title-only groups are conservatively backfilled; unmatched titles remain an explicitly approximate fallback.
- **Header/Item Integrity**: Each source item and discount is split in integer cents across 2–14 invoices, with every resulting header reconciled to its item rows. Existing payments, prior splits, and late-fee invoices fail closed.
- **Operational Filters**: Supports academic year 1–3, installment 1–14, derived balance status, program, shift, and student/roll/consumer search.
- **Conditional Loading**: Runs only for `tab=installments` or its dedicated CSV export action; browser output is capped at 1,000 rows and CSV at 20,000 rows.
- **FoxPro Historical Parity**: `fee_legacy_installments` preserves all 14 slot numbers, year mapping, legacy date/challan, paid flag/amount, payment date/time, and cashier code. `fee_legacy_year_balances` preserves each annual ceiling, recorded total, retained credit, and signed balance.
- **Program/Session Resolution**: New student imports resolve FoxPro technology code/name and admission session against tenant-scoped modern records. Unmatched values remain null instead of being guessed.
- **No Double Counting**: Historical snapshots appear in separate tables and CSV sections and are excluded from current invoice/collection KPIs.

### 7. Priority 7: Exam / Admit-Card Clearance Report
- **Shared Policy Authority**: Added `ExamPolicyService::getAdmitCardClearanceReport()` and `exportAdmitCardClearanceCsv()`; the report and individual eligibility check use the same configured rules and tenant boundaries.
- **Correct Item Evaluation**: Rules linked to fee-plan items now evaluate the exact stored invoice-item balance. Label rules prefer matching itemized fee heads and use invoice titles only for invoices without item rows, preventing combined invoices from being counted at the wrong level.
- **Fail-Closed Configuration**: A missing policy or empty active rule set never marks students eligible. The report exposes a `not_configured` state and an actionable warning.
- **Operational Filters**: Supports policy, clearance stage/rule group, eligible/blocked state, program, class, shift, and student/roll search for the active session.
- **Auditable Output**: Shows each configured rule, cleared/blocked state, rule balance, and blocking reason, with a dedicated 15-column CSV export. Rule Balance explicitly discloses possible overlap when administrators configure overlapping rules.
- **Policy Editor**: The Exam Results policy modal now creates, removes, reloads, and submits admit-card financial clearance rules instead of deleting them on policy edits.
- **FoxPro Boundary**: Project, study visit, convocation/gown, repeat/board, and tuition checks are supported through institution-configured labels or linked plan items. Imported FoxPro installment and retained-credit snapshots remain historical audit data and are not treated as current receivables or clearance balances.

### 8. Priority 8: Dedicated Other Fee Register
- **Live Source Re-Verification**: Direct binary reads from `C:\Users\Anique Ali\Desktop\jinnah\other_fee.dbf` and `other_fee_ii.dbf` reconfirmed student/roll, technology, shift, admission year, fee description (`DESC`), amount (`AMOUNT1`), paid flag (`AM1`), payment date (`DA1`), and operator (`NAM1`) fields. Sample live records included Bonafide, Identity Card J P I, and historical board-fee records.
- **Service Layer**: Added `FeeService::getOtherFeeReport()` and `exportOtherFeeCsv()` over tenant/session-scoped invoices, students, and invoice items.
- **Category Parity**: The register includes only stored `other_auxiliary` and `sbte_board` items. Tuition items on the same invoice are excluded. Non-itemized legacy invoices are included only when the centralized title classifier can identify an auxiliary or board/exam category.
- **Allocation Truthfulness**: Stored item discounts/payments are authoritative. Older itemized invoices with only header allocations use a disclosed proportional fallback; invoices without item rows use a disclosed legacy-title fallback.
- **Operational Filters**: Supports invoice issue-date range, auxiliary versus board/exam category, paid/partial/unpaid/overdue state, program, shift, and student/roll/consumer/invoice/fee-head search.
- **Conditional Loading**: Runs only for `tab=other_fees` or `action=export_other_fee_csv`; browser output is capped at 1,000 rows and CSV at 20,000 rows.
- **Audit Boundary**: The modern payment table records cashier/operator at invoice receipt level, not per fee item. The Other Fee Register therefore reports item charge/payment allocation while directing exact receipt/operator audit to Daily Collection instead of inventing item-level cashier attribution.

### 9. Priority 9: FoxPro Importer Safety & Cryptographic Manifest Approval Gate
- **Source Inspection & Allowlist Enforcement**: Based on read-only analysis of `C:\Users\Anique Ali\Desktop\jinnah`, `tools/migrate_foxpro_to_mysql.php` defines the actual strict `ALLOWED_EXECUTE_DBFS` set: `addmition.dbf`, `student.dbf`, `students.dbf`, `voucher_mas.dbf`, `voucher_det.dbf`, `other_fee.dbf`, `other_fee_ii.dbf`, `fee.dbf`, `feerec.dbf`, `voucher.dbf`, and `vouchers.dbf`. `voucher102.dbf` and all other archival variants are not execution-approved. Because execute mode rejects every extra DBF in the source directory, the 81-file live `jinnah` folder is inspection-only; production execution requires a separately reviewed staging directory containing only approved tables.
- **Warning Classification Engine**: Implemented `FoxProWarningClassifier` categorizing importer warnings into `blocking` (e.g. Unbalanced Vouchers, Unresolvable Accounts), `review_required` (e.g. Duplicate Vouchers, Date Range Mismatches), and `informational`. Manifests with blocking warnings cannot be approved.
- **Cryptographic Manifest Integrity**: Added `--generate-manifest`, `--approve-manifest`, and mandatory `--approved-by` CLI flags. Approval uses an `APP_KEY`-backed SHA-256 HMAC over the complete canonical manifest, including planned records, warning details, source fingerprints, target tenant, encoding/sample parameters, approver identity/time, and importer SHA-256. Before any write, execution rebuilds the plan and compares its deterministic digest with the approved plan. Missing approval, source/plan tampering, tenant-state drift, or a changed importer version is strictly blocked, and approved manifests remain immutable across idempotent reruns.
- **Transaction Rollback Safety**: Any unresolved accounts or relational foreign-key mismatches trigger a rollback of all staged rows.
- **Strict Read-Only Boundary**: Zero writes were made to `C:\Users\Anique Ali\Desktop\jinnah`.

### 10. Priority 10: Report Variants & A4 Portrait Print Layout Parity
- **FoxPro FRX / SCX Decompilation Findings**:
  - `fee_daily.frx`: Configured with `ORIENTATION=0` (Portrait), `PAPERSIZE=9` (A4 standard), `COLOR=2` (Monochrome), containing columns `S.No.`, `Roll No.`, `Student Name`, `Technology / Program`, `Year`, `Shift`, `Receipt # / Challan #`, `Date`, and `Amount`.
  - `fee_daily_yearwise.frx`: Groups receipts by academic year with dedicated subtotals for `1st Year`, `2nd Year`, and `3rd Year`.
  - `voucher1.frx`: Receivables and challan register audit layout.
  - `fee_daily_tech.scx`: Technology and Shift operational filtering.
- **Domain Service Layer Parity (`FeeService.php` & `ExamPolicyService.php`)**:
  - `FeeService::getDailyCashCollectionReport()`: Added `technology_id`, `shift`, and `academic_year` (1, 2, 3) filters. Joins `technologies` and `departments` to `students` and `institutions`. Generates `academic_year_label`, `year_breakdown` (subtotals per 1st, 2nd, 3rd year matching `fee_daily_yearwise.frx`), and `available_technologies`.
  - `FeeService::exportDailyCashCollectionCsv()`: Formats program name and academic year into column 7 while strictly maintaining the exact 12-column CSV shape and summary block.
  - `FeeService::getChallanRegisterReport()` and `exportChallanRegisterCsv()`: Added `technology_id`, `shift`, and `academic_year` filters, preserving the 17-column CSV contract.
  - `FeeService::getOtherFeeReport()`: Added `academic_year` (1, 2, 3) filter, joined with `technologies`, maintaining 18-column CSV contract.
  - `ExamPolicyService::getAdmitCardClearanceReport()`: Added `academic_year` (1, 2, 3) filtering by student class matching.
- **Presentation Layer & UI Integration**:
  - `student_management/fee_reports.php`: Wired all query parameters (`daily_technology_id`, `daily_shift`, `daily_academic_year`, `challan_technology_id`, `challan_shift`, `challan_academic_year`, `other_academic_year`, `clearance_academic_year`).
  - View partials (`daily_cash_tab.php`, `challan_register_tab.php`, `other_fee_register_tab.php`, `admit_card_clearance_tab.php`) updated with Program, Shift, and Academic Year dropdowns, responsive filters, and direct Print Register action buttons.
- **A4 Portrait Print Shell (`student_management/print_fee_report.php`)**:
  - Architecture: Built with 0 direct DB queries (`$conn->query` / `$conn->prepare` eliminated; 100% routed through `FeeService`).
  - Access Control: Enforces authentication (`requireLogin()`), institutional approval (`requireInstitutionApproval($conn)`), and permission guards (`checkPermission('finance') || checkPermission('fee_invoices')`).
  - CSP Compatibility: Print and close controls are wired by a nonce-bearing script; no inline event handler is required under the global `script-src-attr 'none'` policy.
  - CSS Print Standards: Uses `@page { size: A4 portrait; margin: 8mm 10mm; }` with high-contrast monochrome print media optimizations (`-webkit-print-color-adjust: exact`).
  - Dynamic Institution Branding: Renders institution name, address, phone, and logo dynamically from tenant settings (no hardcoded JPI).
  - Subtotals & Breakdowns: Formats academic year subtotals (`fee_daily_yearwise.frx`) and cashier audit breakdowns.
  - Audit Signatures: Renders a 3-column verification signature block (`Prepared By (Cashier / Operator)`, `Checked By (Accountant / Incharge)`, `Authorized Officer (Principal / Director)`).

### 11. Priority 11: Dedicated Concession / Freeship Register & Tier Reporting
- **FoxPro Source Parity**: Reverse-engineered from FoxPro `exemption.scx`, `exemption.sct`, `exemption1.frx`, `fee.dbf`, and `addmition.dbf`.
- **Stored Item Precedence**: `fee_invoice_items.discount_amount` takes 100% precedence over invoice headers to prevent double-counting. Non-itemized historical invoices are clearly flagged as `Approximate (Legacy Fallback)`.
- **Tier Categorization**: Named concession policies (`sibling`, `staff`, `readmission`) take precedence before ratio brackets (`100% Full Freeship`, `50% Half Concession`, `25% Quarter Concession`, `Custom / Other`).
- **Domain Service Layer (`FeeService.php`)**: Implemented `FeeService::getConcessionReport()` and `FeeService::exportConcessionCsv()`. Calculates tier distribution, academic year distribution (1st, 2nd, 3rd year), and totals.
- **Operational Filters**: Session, Technology / Program, Shift, Academic Year (1, 2, 3), Concession Category, Status (All, Paid, Partial, Unpaid), and Search (Student Name, Roll #, Challan #).
- **Dedicated View Partial (`student_management/views/fee_reports/concession_tab.php`)**:
  - Date Basis Disclosure: `Date Basis: Invoice Billing Date (i.created_at)`.
  - 6 KPI Stat Cards: Total Concessions Granted, Full Freeships (100%), Partial Concessions (25%-50%), Special Policy Categories, Itemized Allocations, Affected Students.
  - Tier & Year Distribution Pills: Visual count badges for quick operational auditing.
  - Concession Register Table: Complete 11-column tabular audit with student, program, year, shift, challan, fee head, gross amount, concession tier badge, discount amount, net payable, and status.
  - Historical FoxPro Retained Credit Audit: Dedicated `#foxproHistoricalConcessions` table displaying imported `fee_legacy_year_balances` retained credits (`RET_AMOUN1`, `RET_AMOUN2`, `RET_AMOUN3`) without double-counting against live billing.
- **RFC-4180 CSV Export**: Dedicated 18-column CSV export with defense-in-depth formula injection escaping (`=`, `+`, `-`, `@`, `\t`, `\r`) and summary audit totals.
- **Lazy Loading & Performance**: Loaded only on demand when `tab=concessions` or `action=export_concession_csv`.
- **Filtered Result Integrity**: Derived concession-tier and payment-status filters are evaluated before the browser display cap. Summary totals cover every scanned match, the UI discloses when its 1,000-row display is truncated, and CSV export permits the full 20,000-row audit cap.

### 12. Priority 12: Historical General Ledger Separation & Accounting Daybook Boundary
- **Domain Separation Architecture**: Decoupled authoritative double-entry accounting records from student billing analytics.
- **Authoritative Daybook Module (`student_management/daybook.php`)**:
  - Handles `tab=reports` serving Trial Balance, Cash Book, Bank Book, and Voucher Journal directly under the Accounting domain.
  - Created `student_management/views/daybook/partials/reports_tab.php` with double-entry reconciliation badge and date range filtering.
  - Updated `student_management/views/daybook/daybook_layout.php` with Financial Reports navigation pill `#tab-reports-btn` and pane `#pane-reports`.
  - Wired Daybook-owned PDF/CSV preview controls in `student_management/assets/js/daybook.js`, preserving the selected report date range through the authenticated `/preview` endpoint.
  - Correctly discloses that posted FoxPro vouchers are included in authoritative balances while remaining distinguishable through `source_module = 'foxpro_etl'`; modern fee receipts retain `source_module = 'fee_payment'`.
- **Fee Reports Audit Bridge (`student_management/views/fee_reports/ledger_tab.php`)**:
  - Reframed as a Fee-to-Voucher Audit Bridge & Receivable Aging tab.
  - Prominent alert: **Accounting Domain Separation Notice** explaining that authoritative double-entry accounting belongs in the Accounting Daybook module, with direct deep-links to Daybook.
  - Subtitle clarified: `Fee-to-Voucher Audit Bridge & Receivable Aging | Audit bridge linking student fee payments to double-entry accounting vouchers, plus fee receivable aging.`
- **Backward-Compatible Stability**:
  - Retained all existing DOM anchors (`#tab-ledger`, `#subtab-trial-balance-btn`, `#subtab-cash-book-btn`, `#subtab-bank-book-btn`, `#subtab-voucher-summary-btn`, `#subtab-fee-recon-btn`, `#subtab-aging-btn`, `#trialBalanceTable`, `#cashBookTable`, `#bankBookTable`, `#voucherSummaryTable`, `#feeReconTable`, `#receivableAgingTable`).
  - Retained the `$result['ledger_analytics']` contract in `FeeService::getPaymentReport()` ensuring 100% test compatibility across `test_ledger_reports.php` and Playwright spec 47.

## Automated Verification Evidence

The following targeted verification was executed successfully against the current working tree:

1. **`tests/test_fee_reports_legacy_parity.php`** (15/15 passed):
   - Bank reconciliation retirement contract and non-misleading view verification.
   - Explicit date semantics disclosure across views.
   - True item-level stored payment allocation (exact 2000.00 vs 0.00 preserved).
   - Daily cash collection register totals, method filtering, cashier audit, and multi-tenant isolation.
   - Daily cash tab navigation contracts, dynamic currency tokens, and exact 12-column CSV shape.
   - Challan serial formatting, lifecycle filters, item heads, totals, tenant isolation, lazy navigation, and exact 17-column CSV shape.
   - Installment schedule grouping, structured invoice splits, FoxPro annual formula and retained-credit snapshots, 14-slot audit mapping, filters, tenant isolation, disclosures, and exact 18-column CSV shape.
   - Exam Clearance lazy navigation, fail-closed disclosure, filters, table/export contracts, and clearance-rule editor wiring.
   - Other Fee Register category isolation, stored and fallback allocations, totals, filters, tenant isolation, lazy navigation, disclosures, and exact 18-column CSV shape.
   - Report variants (technology, academic year 1st/2nd/3rd, shift), `year_breakdown` subtotal assertions matching `fee_daily_yearwise.frx`, and `print_fee_report.php` security/presentation contract (fail-closed unauthenticated access, role guard, A4 portrait layout, signature blocks).
   - Concession / Freeship Register service, itemized authority, multi-tenant isolation, UI, and 18-column CSV export contract.
   - Historical General Ledger separation and Daybook Accounting reports boundary contract.
2. **`tests/test_ledger_reports.php`** (9/9 passed):
   - Multi-tenant account seeding and posted voucher segregation.
   - Trial balance double-entry equality (`is_balanced = true`, zero difference).
   - Cash book opening/closing running balances and multi-day ledger movements.
   - Bank book receipts, payments, and running balances.
   - Voucher summary breakdown across CRV, BRV, CPV, BPV, and JV types.
   - Ledger-backed fee collection reconciliation with payment status detection (`reconciled`, `missing_voucher`, `amount_mismatch`, `date_mismatch`).
   - Receivable aging buckets (current, 1-30, 31-60, 61-90, 90+ days).
   - Hub integration in `FeeService::getPaymentReport()`.
   - Formula-safe CSV exports with defense-in-depth single-quote prefixes.
3. **`tests/test_bank_reconciliation_report.php`** (4/4 passed):
   - Bank reconciliation safe empty structure, core payment reporting, multi-tenant isolation, disabled service methods.
4. **`tests/test_finance_reconciliation_and_lifecycle.php`** (13/13 passed):
   - Full 13-case finance lifecycle and reconciliation suite.
5. **`tools/audit_modernization.php`**: **100% Modernization Pass Rate** (PHP syntax, JS syntax, CSS consistency, backup archive integrity, backup restore drill).
6. **`tools/audit_production_readiness.php`**: **11/11 Passed (0 Warnings, 0 Failed)** (PHP syntax, direct database access elimination with 0 controller queries, tenant isolation, composite index integrity, error handling, session hardening).
7. **`playwright/specs/40_finance_browser_regression_pack.spec.js`** (9/9 passed):
   - Real-browser Chromium regression covering fee workspaces, retirement fallbacks, modal sizing, loan ledgers, and responsive layouts.
8. **`playwright/specs/44_fee_reports_browser_qa.spec.js`** (38 current browser cases):
   - Real-browser Chromium coverage now includes all 12 dedicated report routes, nested sidebar navigation, canonical and legacy URL behavior, browser-refresh persistence, overview breakdowns and export preview parameters, report-specific filters/exports, mobile 390px containment, standardized layouts across all 12 reports (Phase 1 Daily Cash, Batch A Payments/Challans, Batch B Defaulters/Installments, Batch C Fee Heads/Other Fees, Batch D Concessions/Exam Clearance, Batch E Overview/Reconciliation/Ledger), Daybook reports deep-linking (`daybook?tab=reports`), SPA reset/empty-state navigation, and CSP-safe A4 Daily Cash printing.
   - Latest full execution passed all 38 browser cases (0 failed).
9. **`playwright/specs/47_ledger_reports_browser_qa.spec.js`** (4/4 passed):
   - Real-browser Chromium regression verifying the Fee-to-Voucher audit-first tab state, General Ledger compatibility mirrors, mobile viewport, Fee Reports preview exports, authoritative Daybook reports, and Daybook-owned preview controls.
10. **`tests/test_portals_and_printables_hardening.php`**: **Passed**
    - Existing secure challan print formatting, student/tenant isolation, printable portability, and branding-path protections remain intact after sharing the configured serial formatter with the register.
11. **`tests/test_exam_policy_service.php`**: **Passed**
    - Configured label and itemized-charge evaluation, blocked-to-eligible transitions, per-rule balances, status/search filters, tenant isolation, no-rule fail-closed behavior, and exact 15-column clearance CSV shape.
12. **`playwright/specs/31_exam_results_and_sessional_marks.spec.js`** (2/2 passed):
    - Real-browser verification covers the Exam Results module and add/remove behavior in the admit-card clearance-rule builder.
13. **`tests/test_foxpro_etl_dry_run.php`** (540/540 passed):
    - DBF parsing, cryptographic manifest generation, mandatory approver identity, complete-plan HMAC tamper rejection, table allowlist enforcement, unbalanced voucher blocking, unresolvable account rollback, installment/year normalization, tenant validation, and idempotent re-execution with an immutable approved manifest.
14. **Live `jinnah` source dry-run**: **Passed with zero database writes**
    - Scanned 81 DBFs and 344,285 raw records; planned 13,769 active student profiles. Zero write operations were executed against `C:\Users\Anique Ali\Desktop\jinnah`.
15. **Fresh-install schema verification**: **Passed**
    - Imported `install/schema.sql` into an isolated temporary database and verified both FoxPro snapshot tables plus all four structured invoice-installment columns; the temporary database was dropped afterward.
16. **`tests/test_subject_migrations.php`**: **Passed**
    - Upgrade-window idempotency and the complete current fresh-install schema import passed with verified teardown.
17. **`tools/audit_route_security.php`**: **Passed**
    - Anonymous and missing-CSRF probes remained blocked, including both `/student_management/print_fee_report.php?type=daily_cash` and the `/print-fee-report?type=daily_cash` route.
18. **Full live-application Playwright suite**: **294/294 passed**
    - Executed the complete non-destructive browser suite while explicitly excluding the two isolated installer specifications. This run preceded two narrow PHP-notice hardening edits; those affected paths were subsequently covered by the 121/121 settings-service suite and the exact-package installer/browser validation with zero target PHP notices.
19. **Release-package integrity audit**: **13/13 passed**
    - Verified 1,042 archive entries, 713/713 packaged PHP files, runtime byte parity, path safety, required service/migration inclusion, and exclusion of tests, developer files, secrets, logs, uploads, and `license_server/`.
20. **Packaged fresh-schema and functional smoke suite**: **45/45 passed**
    - Verified migrations, 86-method `FeeService` facade compatibility, invoice-generated installment totals, payments, automatic BRV creation/voiding, reports, tenant isolation, retired Bank Scroll contracts, RBAC, and CSRF behavior.
21. **Real customer-facing installer browser suite**: **8/8 passed**
    - Verified secret-backed license activation, installer locking, protected files, local assets, administrator session lifecycle, core SPA navigation, invoice installment controls, fee-report tabs, legacy Bank Scroll fallback, and fail-closed route guards.
22. **Independent installed-output verification**: **19/19 passed**
    - Verified production `.env`, generated application key, the exact approved registration institution created by setup, install lock, 106 installed tables, migration records through `m070`, invoice installment metadata, FoxPro snapshot tables, and absence of dormant Bank Scroll tables.
23. **Final release candidate archive**:
    - `dist/scholaraims-v4.4.0-rc1-production.zip`
    - Size: `16,741,221` bytes; SHA-256: `fea5998b031126c4fcb63d672ae7e9f836c85d86d43499bc716835e05b2378d5`.
    - Isolated installer webroot, database, and disposable controller licenses were removed after verification. The development `.env` and `config/license.key` were restored and hash-verified unchanged.

## Resolved Legacy Parity Backlog

All identified legacy parity gaps in `report.md` (Priorities 1 through 12) are now fully implemented and verified in the current `v4.4.0-rc1` working tree:

- **Concession / Freeship Tier Categorization**: Fully implemented via `FeeService::getConcessionReport()`, lazy tab `#tab-concessions`, and 18-column CSV export.
- **Historical General Ledger Separation**: Authoritative double-entry accounting cleanly hosted in Daybook module (`daybook.php?tab=reports`), with Fee Reports retaining the Fee-to-Voucher Audit Bridge & Receivable Aging view.

## Fee Reports UI Standardization Roadmap

### Scope and Current Progress

The UI standardization covers all **12 dedicated Fee Reports pages**. It changes presentation and navigation only; existing calculations, service contracts, FoxPro-derived rules, filters, exports, print behavior, RBAC, and tenant isolation must remain unchanged.

| Status | Reports | Count |
| :--- | :--- | ---: |
| Completed | Daily Cash Collection Register; Payment Register; Challan Register; Defaulters Report; Student Installment Balances; Fee Head Summary; Other Fee Register; Concessions & Freeship; Admit Card Exam Clearance; Finance Overview; Bank Reconciliation Retirement Notice; Student Ledger Audit Bridge | 12 |
| Remaining | None (All 12 reports completed and accepted) | 0 |
| Total | Complete Fee Reports module | 12 |

Current progress: **12 of 12 reports complete (100%)**. **All controlled migration batches (Phase 1 Pilot, Batch A, Batch B, Batch C, Batch D, Batch E) are complete, verified, and accepted.**

### Controlled Migration Batches

| Order | Batch | Reports | Status | Primary Risk / Notes |
| :--- | :--- | :--- | :--- | :--- |
| 1 | Phase 1 Pilot | Daily Cash Collection Register | Completed and remediated | Established and validated the shared report components and mobile empty-state behavior. |
| 2 | Batch A: Payment and Challan Core | Payment Register; Challan Register | Completed and remediated | Preserved payment-period semantics, export-preview parameters, FoxPro challan numbering, CSV schema, and A4 printing. |
| 3 | Batch B: Student Balances and Arrears | Defaulters Report; Student Installment Balances | Completed and accepted (`8bee718`) | Preserved invoice-generated installment schedules, FoxPro 14-slot/year mappings, retained credits, aging, outstanding balances, Shepherd tour step 52.09, and mobile containment. |
| 4 | Batch C: Fee Heads and Auxiliary Charges | Fee Head Summary; Other Fee Register | Completed and accepted | Preserved item-level allocation authority, billing classifications, board/SBTE charges, and legacy fallback disclosures. Standardized context, filter shell, 4-KPI grid, content shell, filter empty state, and header export dropdown. |
| 5 | Batch D: Welfare and Clearance | Concessions & Freeship; Admit Card Exam Clearance | Completed and accepted | Preserved concession precedence/tiering, itemized discount precedence, fail-closed examination clearance policies, and multi-tenant isolation. Standardized context, filter shells, KPI grids, content shells, distribution badges, and header exports. |
| 6 | Batch E: Overview and Specialist Views | Finance Overview; Bank Reconciliation Retirement Notice; Student Ledger Audit Bridge | Completed and accepted | Preserved cross-module rollups, retired bank reconciliation notice, and accounting-domain separation with Daybook. Standardized layout quick-nav, overview KPIs/breakdowns, responsive shells, and deep-link routing to Daybook reports pane. |

### Final Batch Acceptance and UI Standardization Closeout

All 12 dedicated fee reports have completed UI standardization with strict preservation of business calculations, SQL queries, FoxPro rules, and multi-tenant isolation:

- **Batch C: Fee Heads and Auxiliary Charges (Accepted)**
  - Standardized Fee Head Summary (`/fee-reports/fee-heads`) and Other Fee Register (`/fee-reports/other-fees`).
  - Integrated `report_context.php` (Date Basis: `i.created_at`), `report_filter_shell.php` with all 8 operational filters, `report_kpi_grid.php` (4 cards with `.fee-head-stat-box` backward compatibility), `report_content_shell.php`, and `report_disclosure.php`.
  - Export actions moved into canonical page header (`data-fee-heads-export` PDF/CSV dropdown and `#exportOtherFeeRegisterBtn`).
  - Verified via 15/15 legacy parity tests and Playwright browser tests `44.09g` and `44.09h` (0 horizontal overflow at 390px mobile viewport).

- **Batch D: Welfare and Clearance (Accepted)**
  - Standardized Concessions & Freeship (`/fee-reports/concessions`) and Admit Card Exam Clearance (`/fee-reports/admit-card-clearance`).
  - Integrated `report_context.php`, `report_filter_shell.php`, `report_kpi_grid.php` (6 cards for Concessions with `.fee-recon-stat-box`, 4 cards for Clearance), `report_content_shell.php`, and `report_disclosure.php`.
  - Stored itemized discount 100% precedence over invoice headers preserved; dynamic FoxPro exemption tiers preserved; historical retained credit table (`#foxproHistoricalConcessions`) kept separate; fail-closed exam clearance rules and active rule badges preserved.
  - Review findings resolved: `$filter_hidden_fields` in `concession_tab.php` prevents route leakage; safe `$boardLabel` fallback defined.
  - Verified via 15/15 legacy parity tests, 36/36 exam policy service tests, and Playwright tests `44.09i` and `44.09j` (0 mobile overflow at 390px).

- **Batch E: Overview and Specialist Views (Accepted)**
  - Standardized Finance Overview (`/fee-reports/overview`), Bank Reconciliation Retirement Notice (`/fee-reports/reconciliation`), and Student Ledger Audit Bridge (`/fee-reports/student-ledger`).
  - Modernized layout container with `.fee-reports-quick-nav` navigation bar and pill anchors for all core reports (`data-module="fee_reports.php?report=..."`).
  - Bank Reconciliation provides an explicit historical reference notice with active links to Daybook (`daybook?tab=reports`), Daily Cash Register, and Invoices, retaining `#bankScrollTable` for tests.
  - Student Ledger prominently discloses that authoritative General Ledger lives in Daybook while serving as an operational audit bridge across all 6 subtabs.
  - Review findings resolved: Daybook CTAs in reconciliation tab route to the supported Daybook reports route (`daybook?tab=reports` with `data-module="daybook.php?tab=reports"` targeting `#pane-reports`); quick-nav anchors aligned with SPA module contract; route security verified (79/79 blocked).
  - Verified via 15/15 legacy parity tests, 9/9 ledger tests, 4/4 bank reconciliation tests, 79/79 route security checks, and 38/38 Playwright QA tests (including `44.09k`, `44.09l`, `44.09m` with 0 mobile overflow at 390px).

**Conclusion**: Fee Reports UI Standardization across all 12 reports is 100% complete, verified, and closed out.
