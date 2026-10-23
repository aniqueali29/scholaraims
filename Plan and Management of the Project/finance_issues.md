# Finance Issues Register

**Audit date:** 2026-10-23

**Scope:** Invoice functionality, fee reporting, financial exports, receivables, collections, and reconciliation controls
**Status:** Remediation implemented and targeted verification completed on 2026-10-23

## Implementation status

| Issue | Status | Implemented control |
| :--- | :--- | :--- |
| FIN-001 | **RESOLVED** | Canonical invariant is now `gross = net + discount`, `net = total_amount`, and `balance = net - paid` in reports and workbooks. |
| FIN-002 | **RESOLVED** | Payment KPIs use canonical net billed values without subtracting discounts twice. |
| FIN-003 | **RESOLVED** | Active contract-only students are included in the receivables population. |
| FIN-004 | **RESOLVED** | Schedule payment status uses matched invoice allocation rather than spreading account-wide payments. |
| FIN-005 | **RESOLVED** | Invoice and receipt detail datasets apply the selected issue, due, or received date basis. |
| FIN-006 | **RESOLVED** | Non-cash payments require and persist a tenant-scoped transaction reference; duplicates are rejected. Bulk bank marking is blocked in favor of the referenced payment form. |
| FIN-007 | **RESOLVED** | Cancelled and exempted invoices are excluded consistently from active financial totals. |
| FIN-008 | **RESOLVED** | Collection totals and method breakdowns use the same resolved session scope. |
| FIN-009 | **RESOLVED** | Core finance report query failures now fail closed instead of returning plausible zero reports. |
| FIN-010 | **RESOLVED** | The silent 500-row defaulter cutoff was removed. |
| FIN-011 | **RESOLVED** | Challan CSV exports the complete filtered result instead of silently stopping at 10,000 rows. |
| FIN-012 | **RESOLVED** | CSV and XLSX exports record success only after preparation; preparation failures record a failure outcome. |
| FIN-013 | **RESOLVED** | Finance exports require the dedicated `fee_report_export` permission and export controls are hidden from view-only users. |
| FIN-014 | **RESOLVED** | Aging and business-date comparisons use the institution timezone. |
| FIN-015 | **RESOLVED** | Catch-up billing advances from the scheduled billing month, not a shifted printable due date. |
| FIN-016 | **RESOLVED** | Ledger discounts combine contract discounts with eligible standalone-invoice discounts. |
| FIN-017 | **RESOLVED** | Contract totals require assignment, assignment-item, installment-group, or verified legacy-package evidence; `fee_plan_id` alone is insufficient. |
| FIN-018 | **RESOLVED** | Percentage late fees use the remaining unpaid principal. |
| FIN-019 | **RESOLVED** | Weighted splits use non-negative integer-cent largest-remainder allocation with exact sum preservation. |
| FIN-020 | **RESOLVED** | Critical payment and invoice audit evidence is checked inside the financial transaction; failure rolls back the mutation. |
| FIN-021 | **RESOLVED** | Invoice CSV explicitly exports gross, discount, net, paid, and balance columns. |
| FIN-CTL-001 | **OPEN — POLICY DECISION** | Daybook-missing behavior was not changed without management approval. |
| FIN-CTL-002 | **PARTIALLY MITIGATED — POLICY DECISION** | The workbook is labelled **Manual Bank Reconciliation Working Paper**. A persisted maker-checker reconciliation workflow remains a separately authorized feature. |

## Environment and evidence boundary

This register is based on source-code inspection and targeted tests against the local ScholarAIMS development environment. The local database is a temporary testing database. It is not the production database, and its records are not evidence of production balances or production data quality.

All findings below are either:

- **Confirmed product defects:** source logic or a repeatable local test demonstrates incorrect behavior.
- **Control gaps:** current behavior is intentional or technically permitted, but it weakens financial control and needs a policy decision.
- **Test-suite defects:** the test itself is stale or incorrect and can hide real regressions.

No production data was accessed or changed. Any later production validation must be read-only, tenant-scoped, and performed against an approved backup or sanitized copy.

## Priority definitions

- **P0:** Can materially misstate money or balances; patch first.
- **P1:** Can produce incomplete, incorrect, unreconciled, unauthorized, or unauditable financial output.
- **P2:** Operational completeness, boundary, or usability defect with financial-control impact.

## Confirmed product defects

### FIN-001 — Discount is subtracted twice in Student Fee Position and receivables workbooks

**Priority:** P0 — financial misstatement

**Evidence:** Invoice creation stores `fee_invoices.total_amount` after discount (`includes/FeeInvoiceService.php:452-468`, `525-526`). Student Fee Position treats that value as gross and subtracts `discount_amount` again (`includes/FeeReportService.php:3155-3164`, `3316-3320`, `3383-3406`). Receivables Master and Aging repeat the same calculation (`includes/StudentFeePositionXlsxExportService.php:281-315`, `473-476`).

**Impact:** Discounted invoices can show understated receivables, incorrect outstanding balances, and false paid/cleared positions.

**Required correction:** Enforce `gross = total_amount + discount_amount`, `net = total_amount`, and `balance = total_amount - paid_amount` everywhere. Add discounted unpaid, partial, paid, waived, package, and standalone regression cases.

### FIN-002 — Payment Report subtracts discounts twice

**Priority:** P1 — incorrect KPI

**Evidence:** The report sums the already-net invoice `total_amount`, sums discount separately, and calculates collection rate from `total_billed - total_discount` (`includes/FeeReportService.php:466-513`, `543-555`).

**Impact:** Net billed can be understated and the collection percentage can be inflated or exceed 100%.

**Required correction:** Calculate KPIs from the canonical net amount and derive gross separately.

### FIN-003 — Contract-only students are omitted from the receivables population

**Priority:** P1 — incomplete master report

**Evidence:** Student Fee Position starts its student cohort from `fee_invoices`, then loads fee contracts only for students already found (`includes/FeeReportService.php:3155-3177`, `3243-3276`).

**Impact:** A student with an active annual fee assignment and future installments, but no generated invoice, is absent from the receivables report.

**Required correction:** Build the population from eligible active assignments union eligible invoices.

### FIN-004 — Installment status is fabricated by spreading account-wide payments chronologically

**Priority:** P1 — incorrect installment history

**Evidence:** The report creates one student-wide `unallocatedPaid` amount and consumes it across schedule rows even where invoice matching information exists (`includes/FeeReportService.php:3471-3500`).

**Impact:** A standalone payment or payment for a later invoice can make unrelated earlier installments appear paid.

**Required correction:** Derive paid status only from invoice-item/payment allocation relationships. Do not distribute the student's total payments over unrelated schedules.

### FIN-005 — Detail exports do not consistently honor the selected date basis

**Priority:** P1 — period contamination

**Evidence:** The initial cohort applies issue/due/received filters (`includes/FeeReportService.php:3207-3229`), but later queries reload all non-terminal invoices and captured receipts for those students (`3278-3339`). Collections export uses the resulting generic report (`student_management/fee_reports.php:425-439`).

**Impact:** A period workbook can contain invoices or receipts outside that period, making bank-period reconciliation unreliable.

**Required correction:** Filter each detail dataset by its actual date basis. If an export intentionally represents a filtered cohort with lifetime detail, label that behavior explicitly in the UI and workbook.

### FIN-006 — Payment capture does not persist a bank or provider transaction reference

**Priority:** P1 — reconciliation blocker

**Evidence:** The payment modal has no reference field (`student_management/views/fees/invoices_modals.php:203-243`). `FeePaymentService::recordPayment()` and its insert omit `transaction_ref` (`includes/FeePaymentService.php:101`, `383-398`). Bulk mark-paid also creates payment rows without a transaction reference (`includes/FeeInvoiceService.php:3902-3929`). The schema has a transaction-reference field and uniqueness support, but normal workflows do not use it (`install/schema.sql:1049`, `3916`).

**Impact:** Bank transfer, cheque, card, and online receipts normally cannot be reliably matched or de-duplicated.

**Required correction:** Capture a method-aware reference, require it for non-cash methods, persist it, expose it in receipt/report detail, and define its tenant-scoped idempotency rule.

### FIN-007 — Cancelled and exempted invoices are treated inconsistently

**Priority:** P1 — reports do not reconcile

**Evidence:** Payment Report billed, discount, and fee-head queries do not consistently exclude terminal records (`includes/FeeReportService.php:466-505`, `595-620`). Challan `all` applies no terminal predicate (`1151-1176`, `1224-1232`, `1315-1325`). Student Fee Position uses different terminal exclusions between cohort and detail (`3176-3177`, `3295-3297`).

**Impact:** The same cancelled or exempted invoice can count as billed/open in one report and disappear from another.

**Required correction:** Define one terminal-status accounting policy and reuse it in every count, total, detail query, and export.

### FIN-008 — Payment-method totals can disagree with total collections

**Priority:** P1 — reconciliation mismatch

**Evidence:** Collection total and payment detail resolve session with `COALESCE(payment.session_id, invoice.session_id, student.session_id)` (`includes/FeeReportService.php:438-463`, `864-905`), while method breakdown filters only `fee_payments.session_id` (`557-593`).

**Impact:** Legacy payments with a null payment session may appear in total collections but disappear from the method breakdown.

**Required correction:** Use one shared scoped session-resolution expression for all collection queries.

### FIN-009 — SQL failures can be displayed as legitimate zero-valued reports

**Priority:** P1 — fail-open financial reporting

**Evidence:** Payment Report initializes financial values to zero and repeatedly continues only when a statement prepares, without throwing on prepare/execute failure (`includes/FeeReportService.php:367-435`, `455-464`, `480-513`, `530-541`, `576-593`).

**Impact:** Schema drift or a SQL error can look like a genuine report with no activity.

**Required correction:** Fail closed, log a redacted diagnostic, and show “report unavailable.” Never substitute zeros for a failed finance query.

### FIN-010 — Defaulter detail silently stops at 500 invoices

**Priority:** P2 — incomplete operational list

**Evidence:** The defaulter query has an unconditional `LIMIT 500` with no total count or truncation warning (`includes/FeeReportService.php:908-950`).

**Impact:** Finance staff can unknowingly miss debtors in a large institution.

**Required correction:** Paginate the UI, export the full filtered result, and always expose the matching total and truncation state.

### FIN-011 — Challan CSV silently stops at 10,000 rows

**Priority:** P2 — incomplete export

**Evidence:** The register caps output at 10,000 and exposes `is_truncated`, but CSV export forces that limit and does not stop or warn (`includes/FeeReportService.php:1161`, `1325`, `1340-1355`).

**Impact:** A plausible-looking export can omit later rows.

**Required correction:** Stream all filtered rows or reject the export with a clear instruction to narrow the filters.

### FIN-012 — Export audit records success before workbook preparation succeeds

**Priority:** P1 — false audit evidence

**Evidence:** Report actions call the audit helper first; the helper writes `outcome = success` before preparation (`student_management/fee_reports.php:218-230`, `379-399`, `402-439`).

**Impact:** Failed workbook generation can still be recorded as a successful financial export.

**Required correction:** Prepare the artifact first, log success only after preparation, and log a distinct failure outcome on exceptions.

### FIN-013 — Finance report exports use broad legacy authorization

**Priority:** P1 — excessive access

**Evidence:** Any of `fee_reports`, `finance`, or `fee_invoices` grants the page and its actions, without export-specific enforcement (`student_management/fee_reports.php:112-120`). Invoice CSV elsewhere correctly uses `fee_invoice_export` (`student_management/fees.php:149-185`).

**Impact:** A user who may only need invoice viewing can potentially export institution-wide receivables and collection data.

**Required correction:** Separate report-view and report-export permissions per action and add view-only 403 regression coverage.

### FIN-014 — Aging uses the server timezone instead of the institution timezone

**Priority:** P2 — boundary-date error

**Evidence:** Student Fee Position uses `date('Y-m-d')` (`includes/FeeReportService.php:3482`); receivables and aging workbooks use process-timezone `today` (`includes/StudentFeePositionXlsxExportService.php:249`, `465`).

**Impact:** Around midnight, days overdue and aging buckets can be wrong by one day.

**Required correction:** Pass the institution timezone through the report/export boundary and use it for all business-date comparisons.

### FIN-015 — Overdue catch-up issuance can skip an additional billing month

**Priority:** P1 — incorrect installment schedule

**Evidence:** Preview moves the printable invoice due date to at least business-date plus configured due days (`includes/FeeInvoiceService.php:2569-2573`, `2795-2799`). After issuance, schedule advancement uses that shifted invoice due date as its cadence base (`2993-3011`). Under the one-current-charge policy, when the shifted due date is already in the next month, adding the interval advances `next_due_date` one month too far. `tests/test_student_multiple_fee_plans.php` reproduces the failure.

**Impact:** The next installment can be delayed/skipped after an overdue catch-up run.

**Required correction:** Advance schedule cadence from the selected billing month or prior schedule date, not from the printable invoice due date.

### FIN-016 — Student ledger drops standalone invoice discounts when a fee contract exists

**Priority:** P1 — ledger summary misstatement

**Evidence:** The ledger initially totals discounts from all non-terminal invoices (`includes/FeePaymentService.php:830-870`). If any active contract exists, it replaces `total_discount` with only `contract_discount` (`900-908`), discarding discounts on standalone charges.

**Impact:** The ledger's discount total is understated for students who have both a package contract and discounted other charges.

**Required correction:** Report contract discount plus eligible standalone-invoice discount without double counting package discounts.

### FIN-017 — Standalone plan-based invoices can contaminate contract payment status

**Priority:** P1 — incorrect account position

**Evidence:** Manual invoice creation accepts a `fee_plan_id` without requiring a fee-assignment link (`includes/FeeInvoiceService.php:206-323`). Contract-status aggregation treats any invoice with `fee_plan_id IS NOT NULL` as a package payment (`1162-1178`), even when it is not linked to the student's active assignment.

**Impact:** Paying a manually created standalone plan invoice can reduce the apparent balance of an unrelated active fee contract and misclassify the student as cleared.

**Required correction:** Count contract payments only through a verified assignment or assignment-linked invoice items. `fee_plan_id` alone is not proof of contract allocation.

### FIN-018 — Percentage late fees are calculated on the original net invoice, not the unpaid balance

**Priority:** P1 — overcharge risk

**Evidence:** Late-fee scan identifies outstanding value as `total_amount - paid_amount` (`includes/FeeInvoiceService.php:5049-5056`), but application loads `total_amount` and computes the percentage from that full amount (`5095-5103`, `5125-5128`).

**Impact:** A partially paid invoice can be penalized on money already received.

**Required correction:** Calculate percentage penalties from the remaining eligible outstanding principal, with explicit tests for partial payments and repeated runs.

### FIN-019 — Weighted invoice split can produce a negative final allocation

**Priority:** P1 — invalid invoice values

**Evidence:** `splitMoneyByWeights()` rounds every part except the last, subtracts each rounded part, and assigns the remaining cents to the last part (`includes/FeeInvoiceService.php:4446-4461`). The helper is used to divide item amounts and discounts during invoice splitting (`4561-4570`). Reproduction: splitting 7 cents across 14 equal weights produces thirteen 1-cent parts and a final `-6`-cent part while still summing to 7 cents.

**Impact:** A valid split request can create a negative line allocation or negative discount.

**Required correction:** Allocate integer cents with a largest-remainder or equivalent non-negative algorithm; every part must be non-negative and the exact sum must be preserved.

### FIN-020 — Critical invoice/payment audit logging is unchecked or occurs after commit

**Priority:** P1 — missing financial audit evidence

**Evidence:** Invoice delete, bulk delete, bulk mark-paid, discount, split, reschedule, and late-fee operations call audit logging without checking success, several only after commit (`includes/FeeInvoiceService.php:3764-3765`, `3842-3843`, `3981-3982`, `4424-4425`, `4672-4675`, `5008-5016`, `5145-5146`). Payment recording and void also ignore audit return values (`includes/FeePaymentService.php:413`, `711`). Payment-date correction correctly treats failed audit evidence as a transaction failure (`579-583`), showing the stronger expected pattern.

**Impact:** A financial mutation can succeed even when its required audit record is missing; after-commit logging cannot roll back the change.

**Required correction:** Define which audit events are mandatory, write and verify them inside the same transaction where possible, and fail the mutation when mandatory evidence cannot be recorded.

### FIN-021 — Invoice CSV hides the gross/discount/net relationship

**Priority:** P2 — ambiguous export

**Evidence:** Invoice CSV exports “Total Amount,” paid, and balance but omits gross amount and discount (`includes/FeeInvoiceService.php:5173-5200`). The stored `total_amount` is the net amount, so the label is ambiguous.

**Impact:** Finance staff cannot reconcile concessions from the invoice export or distinguish gross billed from net receivable.

**Required correction:** Export clearly named `Gross Amount`, `Discount`, `Net Amount`, `Paid Amount`, and `Balance`, using the canonical calculation invariant.

## Finance control gaps requiring a policy decision

These are not labelled as coding defects until management confirms the required policy.

### FIN-CTL-001 — Payments can commit when Daybook setup is missing

`FeePaymentService` accepts `setup_missing` as a non-fatal accounting result and commits the receipt (`includes/FeePaymentService.php:436-466`). This permits a sub-ledger receipt without a matching general-ledger voucher. Decide whether production should fail closed, route to a controlled suspense queue, or allow the receipt with a mandatory exception dashboard and later posting workflow.

### FIN-CTL-002 — Bank reconciliation is a disposable manual workbook

Automated bank reconciliation is retired (`includes/FeeReportService.php:400-415`). Matching fields entered in Excel are not persisted, approved, or auditable in ScholarAIMS. The immediate action is to label the file “Manual Working Paper.” A later controlled import/matching workflow needs separate authorization, tenant scope, maker-checker approval, and an immutable match history.

## Test-suite defects and coverage gaps

These items do not by themselves prove production behavior, but they reduce confidence in future fixes.

1. **RESOLVED — expired hardcoded dates:** affected invoice dates are now derived from the current test date.
2. **RESOLVED — invalid bank fixture:** the fixture creates and uses a canonical active academic class and checks insertion failure immediately.
3. **RESOLVED — promised-month arithmetic:** the date is normalized to the first day of the month before subtracting one month.
4. **RESOLVED — brittle method counts:** invoice extraction tests verify required methods and signatures instead of unrelated total method counts.
5. **OPEN — stale package comparison:** `tests/test_fee_split_release_package.php` must only be run against a newly built disposable package from the intended source state.
6. **RESOLVED — calculation invariants:** focused tests enforce canonical balances, exact cent preservation, and non-negative weighted splits.
7. **PARTIAL — extended scale/boundary coverage:** the repaired suites cover the material calculation, allocation, session, terminal-status, reference, audit, and timezone paths. Dedicated high-volume tests above 500 debtors and 10,000 challans remain useful release-level coverage.

## Targeted verification completed on the local test database

The following remediation verification was executed after the fixes. These results apply only to the disposable local development fixtures and do not assert anything about production data.

- `tests/test_fee_payment_service_extraction.php` — **233 passed, 0 failed**
- `tests/test_fee_invoice_service_extraction.php` — **457 passed, 0 failed**
- `tests/test_fee_report_service_extraction.php` — **550 passed, 0 failed**
- `tests/test_student_multiple_fee_plans.php` — **107 passed, 0 failed**
- `tests/test_fee_concession_and_discount_fixes.php` — **46 passed, 0 failed**
- `tests/test_bank_reconciliation_report.php` — **4 passed, 0 failed**
- `tests/test_finance_reconciliation_and_lifecycle.php` — **all 13 cases passed**
- `tests/test_student_fee_position_reports.php` — passed
- `tests/test_student_fee_position_xlsx.php` — passed
- `tests/test_finance_payment_flow.php` — passed
- `tests/test_audit_action_registry.php` — passed
- `tests/test_automated_accounting_hooks.php` — **55 passed, 0 failed**
- `tests/test_fee_phase_2_10_compatibility_boundary.php` — **233 passed, 0 failed**
- `tests/test_fee_root_orchestrator_consolidation.php` — **719 passed, 0 failed**

The previously classified failures in the multiple-plan, invoice extraction, concession, lifecycle, and bank-reconciliation suites are resolved and the suites now pass. The release-package comparison remains intentionally unrun until a disposable package is rebuilt from the intended source state.

## Existing historical-data issue kept separate

`AA-026` in `Plan and Management of the Project/issue.md` concerns ambiguous legacy fee histories. Those cases require documentary reconciliation. Formula or report fixes must not rewrite production payments or guess missing historical allocations.

## Remaining decisions

1. Finance management must decide the production policy for payments when Daybook setup is missing (FIN-CTL-001).
2. A persisted bank matching/import workflow with maker-checker approval remains a separate authorized feature (FIN-CTL-002).
3. High-volume and browser/RBAC checks should be included in the next release-level verification run; they were not expanded into this focused repair pass.

## Definition of completion for the later fixing phase

A finding is not closed merely because the visible spreadsheet looks correct. Closure requires source correction, tenant-scoped behavior, permission checks where applicable, a regression test that failed before the patch and passes after it, reconciliation of UI and export totals, and no mutation of unverified production history.
