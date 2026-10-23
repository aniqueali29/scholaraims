# Finance Invoice and Report Bug Audit — 2026-10-22

## Purpose and environment boundary

This is a source-code and local-test audit of ScholarAIMS invoice and finance-report behavior. The local database is currently a temporary testing database. Its records are **not** treated as evidence about the separate production database. No production data was accessed or changed.

This document records confirmed defects and patch acceptance criteria. It does not apply fixes. Production-data validation, where required, must later be performed read-only against a backup or sanitized copy and must remain tenant-scoped.

## Executive risk summary

- **Critical calculation risk:** the canonical invoice `total_amount` is stored net of discount, but Student Fee Position and Excel exports subtract the discount a second time.
- **Reconciliation risk:** the normal payment workflow does not capture a transaction reference, while the bank-reconciliation workbook depends on it.
- **Completeness risk:** contract-only students can disappear, detailed registers silently truncate, and date filters can select a student cohort but then export out-of-period invoices and receipts.
- **Control risk:** report exports use broad legacy permissions and record a successful audit event before workbook preparation succeeds.

## Confirmed product defects

### FIN-AUD-001 — Discount is subtracted twice in Student Fee Position and receivables workbooks

**Priority:** P0 — financial misstatement

**Evidence**

- Invoice creation calculates gross and discount, but writes the already-discounted `$amount` into `fee_invoices.total_amount`: `includes/FeeInvoiceService.php:452-468`, `includes/FeeInvoiceService.php:525-526`.
- Student Fee Position labels `SUM(fi.total_amount)` as gross, calculates net as `total_amount - discount_amount`, and calculates outstanding after subtracting discount again: `includes/FeeReportService.php:3155-3164`.
- Loaded invoice balance repeats the subtraction: `includes/FeeReportService.php:3316-3320`.
- The annual rollup repeats it for invoices and standalone charges: `includes/FeeReportService.php:3383-3406`.
- Receivables Master repeats the same gross/net/balance calculation: `includes/StudentFeePositionXlsxExportService.php:281-315`.
- Outstanding Aging repeats it: `includes/StudentFeePositionXlsxExportService.php:473-476`.

**Impact:** discounted invoices can show understated net receivables, understated balances, and false cleared/paid positions.

**Patch acceptance:** define and enforce `total_amount` as net; derive gross as `total_amount + discount_amount`; derive balance as `total_amount - paid_amount`; add tests for discounted unpaid, partial, paid, fully waived, package, and standalone invoices.

### FIN-AUD-002 — Payment Report subtracts invoice discounts twice

**Priority:** P1 — incorrect KPI

**Evidence:** billed total sums `fee_invoices.total_amount`, discount is summed separately, and collection rate then uses `total_billed - total_discount`: `includes/FeeReportService.php:466-513`, `includes/FeeReportService.php:543-555`.

**Impact:** net billed is understated and collection rate can be overstated or exceed 100%, while outstanding uses a different formula.

**Patch acceptance:** use `SUM(total_amount)` as net billed, derive gross separately, and calculate every KPI from the same canonical basis.

### FIN-AUD-003 — Students with an active fee contract but no invoice are omitted

**Priority:** P1 — incomplete receivables master

**Evidence:** the Student Fee Position cohort starts from `fee_invoices`, then loads contracts only for students already found: `includes/FeeReportService.php:3155-3177`, `includes/FeeReportService.php:3243-3276`.

**Impact:** a student with an active annual fee assignment and future installments but no generated invoice does not appear in the master receivables report.

**Patch acceptance:** build the cohort from active fee assignments union eligible invoices; show contract-only students with their complete schedule and future receivable.

### FIN-AUD-004 — Installment payment status is fabricated by spreading all payments chronologically

**Priority:** P1 — incorrect installment history

**Evidence:** the report initializes one student-wide `$unallocatedPaid` amount and consumes it sequentially across schedule rows, despite already finding a matched invoice: `includes/FeeReportService.php:3471-3500`.

**Impact:** payment for a standalone charge or a specific later invoice can make unrelated earlier installments appear paid.

**Patch acceptance:** allocate captured amounts from the matched invoice/receipt relationship; never spread the entire account payment total across unrelated schedule lines.

### FIN-AUD-005 — Detail exports do not consistently honor the selected date basis

**Priority:** P1 — out-of-period rows in financial exports

**Evidence:** the cohort query applies issue/due/received filters at `includes/FeeReportService.php:3207-3229`, but the later invoice query reloads every non-terminal invoice for selected students without those dates, and the receipt query reloads every captured receipt for those invoices: `includes/FeeReportService.php:3278-3339`. Collections export receives this generic report unchanged: `student_management/fee_reports.php:425-439`.

**Impact:** a date-filtered workbook can include invoices or receipts outside the selected period; this is unsafe for bank-period reconciliation.

**Patch acceptance:** Collections must filter actual `payment_date`; invoice detail must honor the selected basis, or the UI and workbook must explicitly label the output as a cohort report rather than a period-detail report.

### FIN-AUD-006 — Normal payment capture does not persist a bank/system transaction reference

**Priority:** P1 — bank reconciliation blocker

**Evidence:** the payment modal has amount, date, method, and notes but no reference field: `student_management/views/fees/invoices_modals.php:203-243`. `FeePaymentService::recordPayment()` has no reference argument and its insert omits `transaction_ref`: `includes/FeePaymentService.php:101`, `includes/FeePaymentService.php:383-398`.

**Impact:** bank transfer, cheque, card, and online receipts normally have a blank system reference, so reliable matching is impossible.

**Patch acceptance:** add a method-aware reference field; require it for non-cash methods; persist and display it; enforce a documented uniqueness/idempotency rule where appropriate.

### FIN-AUD-007 — Cancelled/exempted invoice treatment is inconsistent across reports

**Priority:** P1 — totals and counts do not reconcile

**Evidence:** Payment Report billed, discount, and fee-head queries have no terminal-status exclusion: `includes/FeeReportService.php:466-505`, `includes/FeeReportService.php:595-620`. Challan Register accepts only paid/partial/unpaid/overdue as explicit filters, but `all` applies no status predicate and calculates open as total minus paid: `includes/FeeReportService.php:1151-1176`, `includes/FeeReportService.php:1224-1232`, `includes/FeeReportService.php:1315-1325`. Student Fee Position cohort excludes `cancelled` and non-enum `voided`, while detail excludes `cancelled` and `exempted`: `includes/FeeReportService.php:3176-3177`, `includes/FeeReportService.php:3295-3297`.

**Impact:** cancelled or exempted records may count as billed/open in one report and disappear from another.

**Patch acceptance:** document one terminal-status policy and apply it to cohorts, details, counts, values, and exports.

### FIN-AUD-008 — Payment-method breakdown can disagree with total collections

**Priority:** P1 — unreconciled dashboard totals

**Evidence:** collection total and payment detail resolve session using `COALESCE(p.session_id, i.session_id, s.session_id)`: `includes/FeeReportService.php:438-463`, `includes/FeeReportService.php:864-905`. Method breakdown filters only `fee_payments.session_id`: `includes/FeeReportService.php:557-593`.

**Impact:** legacy payments with a null payment session but valid invoice/student session appear in total collections and disappear from the method breakdown.

**Patch acceptance:** use the same scoped session-resolution expression for all collection aggregations.

### FIN-AUD-009 — SQL failures can be presented as legitimate zero-valued finance reports

**Priority:** P1 — fail-open reporting

**Evidence:** Payment Report initializes every value to zero, then repeatedly uses `if ($stmt)` without throwing on prepare or execute failure: examples at `includes/FeeReportService.php:367-435`, `includes/FeeReportService.php:455-464`, `includes/FeeReportService.php:480-513`, `includes/FeeReportService.php:530-541`, `includes/FeeReportService.php:576-593`.

**Impact:** schema drift or SQL errors can look like a valid report containing no money rather than an operational failure.

**Patch acceptance:** fail closed; log a redacted diagnostic and show report unavailable. Never substitute zero financial activity for a failed query.

### FIN-AUD-010 — Defaulter detail silently truncates after 500 invoices

**Priority:** P2 — incomplete operational list

**Evidence:** the defaulter query ends with an unconditional `LIMIT 500` and returns no matching count or truncation warning: `includes/FeeReportService.php:908-950`.

**Impact:** at a 2,000-student institution, finance staff can unknowingly miss debtors.

**Patch acceptance:** paginate the UI, stream complete exports, and show matching count plus explicit truncation state.

### FIN-AUD-011 — Challan CSV silently truncates after 10,000 rows

**Priority:** P2 — incomplete export

**Evidence:** Challan Register caps limits at 10,000 and exposes `is_truncated`, but the CSV export forces 10,000 and continues without warning: `includes/FeeReportService.php:1161`, `includes/FeeReportService.php:1325`, `includes/FeeReportService.php:1340-1355`.

**Impact:** 2,000 students with multiple installments can exceed the limit, producing a plausible but incomplete CSV.

**Patch acceptance:** stream every filtered row or stop with a clear instruction to narrow filters; never silently emit a partial financial export.

### FIN-AUD-012 — Export audit records success before the file is successfully prepared

**Priority:** P1 — false audit history

**Evidence:** each export action calls `$auditFeeExport()` first, while the helper always records `outcome = success`: `student_management/fee_reports.php:218-230`, with examples at `student_management/fee_reports.php:379-399`, `student_management/fee_reports.php:402-439`.

**Impact:** workbook preparation/download failures are still recorded as successful exports.

**Patch acceptance:** prepare to a temporary file, record success only after preparation completes, record a failure outcome on exceptions, then stream the file.

### FIN-AUD-013 — Report exports use broad legacy authorization

**Priority:** P1 — excessive data access

**Evidence:** access to the page and every action is granted by any one of `fee_reports`, `finance`, or `fee_invoices`, with no export-specific authorization: `student_management/fee_reports.php:112-120`. Invoice CSV elsewhere uses `fee_invoice_export`: `student_management/fees.php:149-185`.

**Impact:** a user permitted to view invoices can potentially export full receivables, collection, and bank-matching datasets.

**Patch acceptance:** separate report-view and report-export permissions, enforce them server-side for each action, and add a 403 regression test for a view-only role.

### FIN-AUD-014 — Aging uses the server/process timezone instead of the institution timezone

**Priority:** P2 — boundary-date classification error

**Evidence:** Student Fee Position uses `date('Y-m-d')`: `includes/FeeReportService.php:3482`; receivables and aging workbooks use `new DateTimeImmutable('today')`: `includes/StudentFeePositionXlsxExportService.php:249`, `includes/StudentFeePositionXlsxExportService.php:465`.

**Impact:** around midnight, overdue status and aging buckets can be one day wrong for institutions outside the process timezone.

**Patch acceptance:** pass the institution timezone through the service/export boundary and use it for every today/date comparison.

### FIN-AUD-015 — Bank reconciliation workbook is a non-persistent manual working paper

**Priority:** P2 — control limitation

**Evidence:** automated bank-scroll reconciliation is explicitly retired: `includes/FeeReportService.php:400-415`. The workbook supplies bank reference/value date/match/variance fields for manual editing, but there is no controlled import or persisted match lifecycle.

**Impact:** reconciliation decisions are lost on re-export and cannot become an authoritative audit trail.

**Patch acceptance:** immediately label the export as a manual working paper; later implement a permission-controlled, tenant-scoped persistent matching/import workflow if required by finance policy.

## Test-suite defects and coverage gaps

These are not production-behavior findings, but they can hide real regressions.

1. **Expired hardcoded dates:** `tests/test_finance_reconciliation_and_lifecycle.php:545` and `tests/test_fee_concession_and_discount_fixes.php:160,183` now use dates in the past relative to 2026-10-22, so valid due-date enforcement rejects setup. Use dates derived from the institution timezone.
2. **Invalid bank-reconciliation fixture:** `tests/test_bank_reconciliation_report.php:90-98` inserts free-text `Class 10`, which is rejected by the current canonical class constraint. The test does not verify `execute()` before using insert id zero. Create canonical class/section data and fail immediately on fixture SQL errors.
3. **Missing discount invariant:** the Student Fee Position/XLSX tests do not assert the canonical modern case `gross = total_amount + discount_amount`, `net = total_amount`, and `balance = total_amount - paid_amount`.
4. **Required new cases:** contract-only student, mixed package plus standalone charge, payment to a later installment, received-date boundary, cancelled/exempted consistency, null legacy payment session, >500 debtors, >10,000 challans, failed workbook audit outcome, view-only export denial, and timezone midnight boundary.

## Verification performed

The following targeted suites passed on the local testing database:

- `tests/test_invoice_creation_boundary.php`
- `tests/test_invoice_integrity_audit.php`
- `tests/test_invoice_billing_projection.php`
- `tests/test_finance_payment_flow.php`
- `tests/test_fee_report_totals.php`
- `tests/test_student_fee_position_reports.php`
- `tests/test_student_fee_position_xlsx.php`
- `tests/test_fee_installment_advance_payment.php`
- `tests/test_invoice_preview_grouping.php`
- `tests/test_fee_heads_report.php`

Three suites failed because of the test-fixture defects documented above, not because their intended assertions disproved the product behavior:

- `tests/test_finance_reconciliation_and_lifecycle.php`
- `tests/test_fee_concession_and_discount_fixes.php`
- `tests/test_bank_reconciliation_report.php`

## Existing data issue that must remain separate

`AA-026` in `Plan and Management of the Project/issue.md` records ambiguous legacy fee histories. Those histories require documentary reconciliation. Formula fixes must not mutate historical production payments or guess missing allocations.

## Recommended patch order

1. Lock the gross/net/balance invariant and patch FIN-AUD-001/002 with regression tests.
2. Correct cohort, date, allocation, and terminal-status behavior (003/004/005/007/008).
3. Capture transaction references and harden reconciliation (006/015).
4. Make reports fail closed and exports complete/auditable/authorized (009-013).
5. Apply timezone consistency and repair the test suite (014 and test defects).

