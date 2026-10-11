# ScholarAIMS Invoice Issues and Remediation Guide

**Scope:** Finance > Invoices page, its AJAX/API endpoints, invoice printing, exports, payment actions, admission-form voucher integration, pagination, filtering, notifications, and invoice integrity.

**Review date:** 12 October 2026
**Environment reviewed:** Live development checkout at `C:\xampp\htdocs\scholaraims`
**Status:** All 41 issues are resolved. INV-001–023 preserve the completed 10 October 2026 remediation history; INV-024–041 are the completed 11–12 October 2026 audit and repair queue.

## Implementation Progress

| Issue group | Resolution | Verification evidence |
| --- | --- | --- |
| INV-001, 009, 010, 013, 017 | Session-scoped contracts, voucher filters, historical labels, and separately named package/standalone ledger totals | Dedicated cross-session and ledger-reconciliation assertions pass in the 358-check invoice suite |
| INV-002, 004 | Single/bulk print is read-only and rejects cancelled/exempted invoices atomically | FeePrintService suite: 184 passed, 0 failed |
| INV-003, 011, 012, 018 | Transactional line-item late fees; due-date status derives from balance without read mutation; live stale status repaired | Invoice suite and live integrity audit: 19/19 checks pass |
| INV-005 | Export limits fail explicitly instead of silently truncating | Invoice/export regression suite passes |
| INV-006 | Audit false-positive corrected; 2 single-item and 57 multi-item discount allocations repaired from exact proposals | Post-repair live audit: 0 warnings, 0 failures; backups and hashes recorded below |
| INV-007, 008 | One global page/offset authority and request-completion navigation lock | Playwright pagination test 21.11: 1 passed |
| INV-014, 015 | Mixed invalid bulk-payment/token batches fail closed with zero partial mutation | Dedicated missing and cross-tenant batch assertions pass |
| INV-016 | Central status policy blocks notices for closed invoices | Resend regression suite passes |
| INV-019 | Voucher `%` and `_` search is literal | Dedicated live-service fixture passes |
| INV-020 | Unsafe current-page DOM sorting removed | Invoice UI source/test checks pass |
| INV-021 | Staff print routes require `fee_invoice_view`; student/public paths retain separate ownership/token rules | Endpoint security guards pass |
| INV-022, 023 | Real audit actors used; stale test contracts corrected; invoice/payment/lifecycle suites are green | 358 invoice + 164 payment + 13 lifecycle cases pass without category warnings |
| INV-024 | Invoice preview/export now requires the granular export permission on the server | Finance granular permission checks and endpoint security guards pass |
| INV-025 | Student ledger invoices, payments, contracts, arrangements, and totals share one explicit session scope; All Sessions is opt-in and labelled | Payment service suite session fixtures pass for active, selected archive, and explicit all-session ledgers; PHP/JS syntax checks pass |
| INV-026 | Unexpected invoice failures are logged server-side and return generic rollback-safe messages; explicit domain validation remains user-visible | Fee invoice service suite: 392 passed, 0 failed; source regression rejects raw database exception responses |
| INV-030 | Filtered parent rows now aggregate only returned children; overall package contract state is separate and explicitly labelled | Fee invoice service suite: 395 passed, 0 failed, including cancelled-filter and cross-session contract assertions |
| INV-034 | Cancelled/exempted invoices remain visible as terminal history but contribute zero active debt; ledger badges cover every invoice status | Payment suite terminal-history assertions and PHP/JS syntax checks pass |
| INV-027 | UI PDF/CSV and legacy CSV record a success audit only after authorized dataset preparation, including actor, format, filters, and row count | Granular finance regression verifies preview auditing and the post-prepare legacy callback; invoice suite remains 395/395 |
| INV-028, 029 | PDF retains a 2,000-row ceiling; CSV has an independent 50,000-row limit plus a 50,001st sentinel that is not clipped by the former 10,000-group cap | Export regression verifies independent limits and sentinel propagation; invoice suite remains 395/395 |
| INV-031, 032, 033 | Split/Discount actions use independent granular permissions, admission conversion uses `admission_lifecycle`, and Cancelled form vouchers share one screen/export status mapping | Granular permission and endpoint-security checks pass; database-backed invoice suite: 399 passed, 0 failed |
| INV-035 | Manual invoice email/SMS notices use a five-minute tenant/user/invoice throttle, outbox idempotency, transactional enqueue/audit, and the real actor | Fee SMS queue regression, email/messaging queue policies, SMS worker controls, resend amount, granular permission, endpoint-security, and audit-registry checks pass |
| INV-036, 037, 038 | Split/reschedule schedules are strictly ascending and unique; exact assignment identity governs rescheduling; bulk actions share a 200-record server/UI ceiling | Database-backed invoice suite: 413 passed, 0 failed, including zero-mutation rejection fixtures |
| INV-039 | Payment defaults, void restoration, invoice status derivation, and controller defaults use one institution-local business date | Timezone-boundary payment/void fixtures pass; payment suite: 176 passed, 0 failed |
| INV-040 | Filtering and pagination replace only `#invoice-list-fragment`; the modal/action/asset shell remains mounted once and duplicate full-page CSS links are removed | Source regression passes; Playwright 21.14/21.15 and responsive 1440 check: 3 passed, 0 failed |
| INV-041 | Payment extraction tests assert the explicit required façade, signature, and pure-delegation contracts instead of unrelated `FeeService` method totals | Payment service extraction: 176 passed, 0 failed |

## Severity Summary

| Severity | Resolved | Active |
| --- | ---: | ---: |
| Critical | 6 | 0 |
| High | 14 | 0 |
| Medium | 19 | 0 |
| Low | 2 | 0 |
| **Total** | **41** | **0** |

## Required Implementation Rules

1. Preserve strict `institution_id` isolation on every read and write.
2. Financial GET, preview, export, and print routes must be read-only.
3. Financial mutations require a specific permission, CSRF verification, a transaction, and an audit event.
4. Session filters must bind invoices, fee contracts, student placement metadata, totals, and exports to the same academic session.
5. Bulk operations must be atomic and fail closed when any submitted record is invalid or unauthorized.
6. Invoice headers, line items, captured payments, discounts, late fees, and status must reconcile exactly to the paisa.
7. Reuse the existing service layer; do not add business SQL to controllers or views.

---

## Critical Issues

### INV-001 — Session filter does not isolate fee contracts

**Status:** Resolved — dedicated two-session contract fixture passes.
**Affected code:** `includes/FeeInvoiceService.php`, especially the active `student_fee_plan_assignments` summaries used by `getInvoicesOverview()`.

**Problem:** Invoice rows are session-filtered, but contract totals and package balances are calculated from all active assignments for the student. A previous- or future-session contract can alter the selected session's amount, paid value, balance, and status.

**Remediation guide:**

1. Resolve the requested session once inside `getInvoicesOverview()`.
2. Add the same session predicate to the contract-status query and contract-summary query.
3. Join contracts to invoice/session identity rather than student identity alone.
4. If `All Sessions` is selected, group contract figures by student and session before rolling them up.
5. Apply the same rule in exports and student ledger summaries.

**Acceptance checks:** A student with contracts in two sessions must show only the selected session's package total and balance. Expanded rows, parent totals, status filter, export, and ledger must agree.

### INV-002 — Printing mutates invoice money

**Status:** Resolved — single and bulk print fingerprint checks prove no mutation.
**Affected code:** `includes/FeePrintService.php::getPrintChallanData()` and `getBulkVoucherData()`.

**Problem:** Opening a single or bulk challan can apply a late fee. The GET/print request has no CSRF token, approval boundary, or transactional audit trail.

**Remediation guide:** Remove all UPDATE logic from `FeePrintService`. Apply late fees only through the authorized invoice mutation service or a controlled worker. Printing must read the already-authoritative invoice state.

**Acceptance checks:** Database snapshots before and after single print, bulk print, public-token print, PDF preview, and browser refresh must be identical.

### INV-003 — Late fee is absent from invoice line items

**Status:** Resolved — one idempotent transactional `LATE_FEE` item is created.
**Affected code:** `includes/FeeInvoiceService.php::applyLateFees()` and legacy print-time late-fee code.

**Problem:** The invoice header total is increased without a matching `fee_invoice_items` row. Payment waterfall allocation and fee-head reporting cannot reconcile the added amount.

**Remediation guide:** Apply the late fee transactionally through one service method that inserts or updates a dedicated late-fee line item, recalculates the header from items, records the reason/policy, and writes the audit event. Make the operation idempotent with the existing applied flag or a unique item identity.

**Acceptance checks:** Header total equals the net line-item total; final payment fully allocates across items; voiding the payment restores item balances; repeated late-fee application changes nothing.

### INV-004 — Cancelled/exempted invoices remain printable

**Status:** Resolved — single and mixed bulk terminal-status tests fail closed.
**Affected code:** `includes/FeePrintService.php` single and bulk invoice queries.

**Problem:** Print queries do not exclude terminal invoice statuses. Existing public tokens can print cancelled/exempted liabilities, and the current print-time fee logic can modify them.

**Remediation guide:** Enforce a centralized printable-status policy in `FeePrintService`; reject cancelled and exempted invoices for both authenticated and public-token paths. Bulk print must fail the entire request if any token is terminal or invalid.

**Acceptance checks:** Single and bulk print return a safe not-found/not-printable response for cancelled or exempted invoices and do not leak other token results.

### INV-005 — Invoice exports silently truncate results

**Status:** Resolved — oversize requests now return an explicit limit error.
**Affected code:** `includes/PreviewService.php::resolveInvoicesData()` and `includes/FeeInvoiceService.php::getInvoicesForExport()`.

**Problem:** Preview requests 2,000 records and the service imposes fixed limits. The live database exceeds these limits, so an All Records export can omit financial rows without warning.

**Remediation guide:** Use a streamed/chunked export iterator for CSV and a clearly enforced/reportable PDF maximum. Count the full filtered dataset before export. If a document format has a safe limit, block generation with an explicit message instead of truncating.

**Acceptance checks:** Exported row count equals the filtered count; totals equal database totals; any format limit produces an error rather than a partial file.

### INV-006 — Live invoice classification and composition are inconsistent

**Status:** Resolved — live audit now reports 19 passes, 0 warnings, and 0 failures.
**Original evidence:** The first audit reported 300 false-positive standalone/package classifications, 59 genuine discount-allocation mismatches, and 12 derivative composition warnings. The classification predicate was corrected, then 2 single-item and 57 multi-item records were repaired from exact proposals without changing invoice headers, payments, statuses, balances, or voucher identities.

**Repair evidence:**

- `backups/invoice_line_items_20261009_220731.json` — SHA-256 `b06117e7ed9b05d1a7f56855853b463c8ac8af03554425656325f07c9686ae27`
- `backups/invoice_discount_allocations_20261009_221848.json` — SHA-256 `a1b259c0173eb6476214bd965617072667b13dbfb70c6d3fa2b2835f11555860`

**Remediation guide:**

1. Keep the integrity audit read-only.
2. Produce proposal rows for each mismatch with before/after values and classification reason.
3. Repair only unambiguous records in a transaction, preserving payments and voucher identity.
4. Route ambiguous records to manual review.
5. Re-run the audit and require zero failures before declaring completion.

**Acceptance checks:** Zero standalone/package classification failures, zero header/item discount mismatches, and zero unexplained assignment-composition warnings.

---

## High-Priority Issues

### INV-007 — Pagination has two independent page authorities

**Status:** Resolved — one global offset/page authority, and the initial active-session voucher count now matches subsequent AJAX page requests.
**Affected code:** `includes/FeeInvoiceService.php::getInvoicesOverview()` and `student_management/fee_invoices.php`.

**Problem:** The service clamps against invoice-student pages before the controller adds admission-form vouchers and recalculates combined pages. The requested URL, highlighted page, record range, and returned rows can disagree.

**Remediation guide:** Create one merged pagination calculation in the controller/service boundary: count both datasets first, clamp once, calculate one global offset, then fetch the correct slice from the invoice segment and voucher segment. The service must accept an explicit offset or stop clamping internally for this route.

**Acceptance checks:** First, boundary, final, and out-of-range pages must have matching URL, active button, `Showing X-Y`, and row count for invoice-only, voucher-only, and mixed filters. A first load without `f_sess` must use the visible active session for both invoices and admission-form vouchers, so clicking a page cannot change the total count.

### INV-008 — AJAX navigation can leave URL and table out of sync

**Status:** Resolved — history commits after success and lock follows jqXHR completion.
**Affected code:** `student_management/assets/js/fee_invoices.js::searchInvoices()` and `student_management/assets/js/app_router.js::loadModule()`.

**Problem:** The invoice navigation lock expires after 350 ms instead of request completion. The router pushes history before a successful response. Rapid clicks or request failures can leave a new URL with old table content.

**Remediation guide:** Make `loadModule()` return its jqXHR/Promise. Release the invoice navigation lock in `always/finally`. Commit history after success, or restore the previous URL on failure. Do not silently discard a requested page click.

**Acceptance checks:** Slow-network and rapid-click tests must finish on the last requested page with matching URL and content; failed requests must not retain a false page URL.

### INV-009 — Searching removes the admission-voucher session filter

**Status:** Resolved — search and session filters remain independent.
**Affected code:** `student_management/fee_invoices.php` admission voucher filter construction.

**Problem:** A non-empty search deliberately clears `session_id`, allowing voucher results from other sessions while invoice results remain session-scoped.

**Remediation guide:** Always pass the selected session independently of search text. Use `all`/empty only when the user explicitly selected All Sessions.

**Acceptance checks:** Searching a name or voucher number under one session must never return another session's voucher.

### INV-010 — Department/program filter is omitted for on-screen admission vouchers

**Status:** Resolved — voucher screen/count receives tenant-scoped department/program filters.
**Affected code:** `student_management/fee_invoices.php` and `includes/AdmissionFormVoucherService.php`.

**Problem:** The screen passes only search, status, and session to the voucher service. Export applies technology filtering, so screen and export can disagree.

**Remediation guide:** Parse `filter_dt` once into department/technology identity and pass the supported `technology_id`. Add a tenant-scoped department predicate through the technology join when a department is selected. Share the filter mapper between screen and export.

**Acceptance checks:** Screen count, pagination count, preview, CSV, and PDF must contain the same filtered vouchers.

### INV-011 — Partially paid past-due invoices never become overdue

**Status:** Resolved — due date plus positive balance drives the Overdue filter and display.
**Affected code:** `includes/FeeInvoiceService.php::syncOverdueStatuses()` and overview status/HAVING logic.

**Problem:** `paid_amount > 0` is evaluated before the due date, so a partially paid overdue invoice remains `partial` and is omitted from Overdue.

**Remediation guide:** Separate payment state from delinquency or define overdue as any positive balance after due date. Ensure UI labels and filters can represent `partial overdue` without losing the partial-payment fact.

**Acceptance checks:** A past-due invoice with a positive balance appears in Overdue while retaining its paid and balance amounts.

### INV-012 — Viewing invoices performs database updates

**Status:** Resolved — list, portal, preview/export preparation, and print paths are read-only.
**Affected code:** `includes/FeeInvoiceService.php::getInvoicesOverview()` calling `syncOverdueStatuses()`.

**Problem:** A view-only GET executes a tenant-wide status UPDATE without CSRF or a mutation permission.

**Remediation guide:** Remove synchronization from all read methods. Derive overdue state in the query or update statuses through an authorized worker/command. Keep list, preview, export, and print read-only.

**Acceptance checks:** A database write monitor must show zero writes during page load, pagination, filtering, preview, export preparation, and printing.

### INV-013 — Parent totals do not necessarily reconcile with expanded children

**Status:** Resolved — package contract and standalone totals are separate named sections and reconcile to the parent.
**Affected code:** contract-summary replacement in `FeeInvoiceService::getInvoicesOverview()`.

**Problem:** Parent package totals come from contract summaries while child rows come from filtered invoices. The scopes can differ by session or status.

**Remediation guide:** Define the parent row as an exact aggregation of the returned financial scope. If contract balance is also needed, display it as a separately named value rather than replacing invoice totals.

**Acceptance checks:** For every expanded group, displayed total, paid, and balance equal the sum of its applicable child rows; separately displayed contract balance reconciles to its own source.

### INV-014 — Bulk Mark Paid silently accepts partial batches

**Status:** Resolved — exact tenant-scoped batch validation happens before mutation.
**Affected code:** `includes/FeeInvoiceService.php::bulkMarkPaid()`.

**Problem:** Missing, foreign, terminal, or already-paid IDs are silently ignored while remaining records are processed.

**Remediation guide:** Deduplicate IDs, load all selected rows under tenant scope with row locks, require an exact count match, validate every status, and process the full batch in one transaction or none.

**Acceptance checks:** A batch containing one invalid or protected ID changes zero invoices and returns a safe validation error.

### INV-015 — Bulk token retrieval silently returns subsets

**Status:** Resolved — missing, terminal, and cross-tenant selections return no tokens.
**Affected code:** `includes/FeeInvoiceService.php::bulkGetTokens()`.

**Problem:** Invalid/foreign IDs are omitted rather than rejecting the batch.

**Remediation guide:** Apply the same deduplicate-and-count fail-closed rule already used by bulk print token loading.

**Acceptance checks:** Any mixed or invalid selection returns no tokens.

### INV-016 — Notifications can be resent for closed invoices

**Status:** Resolved — centralized status policy rejects closed invoice notices.
**Affected code:** `FeeInvoiceService::resendInvoiceEmail()`, `resendInvoiceSMS()`, and invoice action rendering.

**Problem:** Paid, cancelled, or exempted invoices can receive an amount-due notice.

**Remediation guide:** Enforce the shared invoice-status policy in the service, not only the UI. Hide resend actions for ineligible rows. Keep notification dispatch through the centralized email/messaging outbox.

**Acceptance checks:** Closed invoices are rejected server-side and expose no resend action; open invoices enqueue exactly one correctly scoped notification.

### INV-017 — Historical invoice rows use current student placement metadata

**Status:** Resolved — invoice session labels bind through `fee_invoices.session_id`.
**Affected code:** student/session/class joins in `FeeInvoiceService::getInvoicesOverview()` and exports.

**Problem:** A historical invoice may display the student's current session/class/program instead of the invoice's academic session and placement.

**Remediation guide:** Prefer immutable invoice/session metadata or a session-bound student placement join. Do not derive historical labels solely from the current `students` row.

**Acceptance checks:** Moving/promoting a student must not change the session, class, or program shown on prior invoices.

---

## Medium Issues

### INV-018 — One live invoice has an incorrect due-date status

**Status:** Resolved — controlled repair completed; live due-date warnings are zero.
**Evidence:** Institution `104811`, invoice `260018`, Rs. 5,000, status `unpaid`, due date `2026-10-09`.
**Repair backup:** `backups/invoice_overdue_statuses_20261009_220545.json` — SHA-256 `0f2250c1693fcfa96192977ea26a542506db1352ae8d811fcbef5380c4809fa7`.

**Remediation guide:** Correct the shared status derivation first, then reconcile this row through the controlled status repair tool. Do not manually patch only this record.

**Acceptance checks:** The record derives the correct delinquency state and the integrity audit reports zero due-date status warnings.

### INV-019 — Admission-voucher wildcard search differs from invoice search

**Status:** Resolved — `%` and `_` are escaped and verified as literal input.
**Affected code:** `AdmissionFormVoucherService::buildListWhere()`.

**Problem:** Invoice search escapes `%` and `_`; voucher search treats them as SQL wildcards.

**Remediation guide:** Reuse one LIKE-escape helper and include `ESCAPE` semantics consistently in both searches.

**Acceptance checks:** `%` and `_` are treated literally for both record types.

### INV-020 — Client-side sorting breaks grouped row structure

**Status:** Resolved — unsafe DOM sorting controls were removed.
**Affected code:** `student_management/assets/js/fee_invoices.js::sortFeeInvoicesTable()`.

**Problem:** Every table row is sorted independently, separating student parents, section headers, invoice children, and totals. It also sorts only the current page.

**Remediation guide:** Remove client row sorting or implement server-side sorting at the parent-record level. Keep each parent's complete row group together.

**Acceptance checks:** Sorting never separates children/totals from their parent and remains consistent across pages.

### INV-021 — Print routes use broad legacy permission bypasses

**Status:** Resolved — staff routes require granular invoice view permission.
**Affected code:** `student_management/print_challan.php` and `print_bulk_challans.php`.

**Problem:** Broad module permissions and hard-coded roles can print invoices without the intended granular invoice permission.

**Remediation guide:** Require the explicit invoice-view/print permission for staff routes. Preserve student ownership checks and signed public-token behaviour separately.

**Acceptance checks:** RBAC matrix tests prove that view-only, print-enabled, unrelated finance, student-owner, and foreign-student cases behave correctly.

### INV-022 — Financial audit events use an invalid actor category

**Status:** Resolved — real tenant users are resolved as actors; payment/voucher tests emit no category mismatch.
**Original evidence:** Earlier targeted payment-flow tests reported category mismatches for `INVOICE_CREATE`, `FEE_PAYMENT_RECORDED`, and `FEE_PAYMENT_VOIDED` with actor category `unknown`. Current runs emit no such mismatch.

**Remediation guide:** Resolve actor identity/category through the central audit helper and register allowed categories for these actions. Never suppress the mismatch warning without correcting the emitted event.

**Acceptance checks:** The payment-flow test emits no audit category mismatch and audit rows identify the correct actor.

### INV-023 — Invoice/payment regression suite is not fully green

**Status:** Resolved — all targeted invoice, print, payment, lifecycle, security, and integrity suites are green.
**Original evidence:** Earlier runs had stale structural assertions and a fail-closed validation-order defect. Those failures were corrected and replaced with current behavioural assertions.

**Remediation guide:** Separate stale structural-count assertions from real behavioural failures, update approved service contracts, and add focused regression cases for pagination, terminal-state notification/print, partial-overdue status, export completeness, and session-bound balances.

**Acceptance checks:** All targeted invoice, payment, reconciliation, security, and integrity tests pass with no warnings or audit-category mismatches.

---

## Active Audit Queue — 11 October 2026

The following findings were reproduced from the live controller, service, view, JavaScript, preview/export, payment, notification, and database paths. They are ordered for fast root-cause repair; none is marked resolved until its acceptance check passes.

### INV-024 — Invoice preview/export uses the wrong permission

**Severity:** High
**Status:** Resolved — invoice preview now requires `fee_invoice_export`; granular permission and endpoint security suites pass.
**Affected code:** `student_management/preview.php`, `views/fees/invoices_toolbar.php`, and `student_management/fees.php`.

**Problem:** The visible export button and legacy AJAX export require `fee_invoice_export`, but `preview.php?source=invoices` authorizes the legacy `fee_invoices` permission. A legacy invoice viewer can call preview directly without export permission, while valid granular permission combinations can be rejected.

**Required fix:** Make every invoice PDF/CSV preview and export route require `fee_invoice_export` server-side. Retain `fee_invoice_view` only for viewing the page.

**Acceptance checks:** Direct POST/GET preview attempts without `fee_invoice_export` return 403; export-enabled users succeed; legacy view permission alone cannot export.

### INV-025 — Student Ledger combines academic sessions

**Severity:** High
**Status:** Resolved — active/selected session is applied to every ledger dataset; All Sessions requires an explicit request and is labelled in the UI.
**Affected code:** `FeePaymentService::getStudentLedger()`, the `get_student_ledger` action, and ledger JavaScript.

**Problem:** The service receives the active session but does not apply it to invoice, assignment, arrangement, or payment queries. A ledger opened from 2026–2027 can silently include other sessions. Live evidence shows 1,992 students with invoices in multiple sessions.

**Required fix:** Pass the selected session explicitly from the page to the endpoint and bind the same tenant/session scope to every ledger query and summary. Support an explicit All Sessions mode rather than silently aggregating.

**Acceptance checks:** Two-session fixtures return only the selected session; history, payments, arrangements, totals, and balance reconcile; All Sessions is explicit and labelled.

### INV-026 — Internal exception and database details leak through JSON

**Severity:** High
**Status:** Resolved — unexpected failures are logged internally and return generic messages; safe `DomainException` validation remains visible.
**Affected code:** `FeeInvoiceService.php` mutation catch blocks and `student_management/fees.php` JSON output.

**Problem:** Creation, bulk generation, deletion, payment, discount, split, reschedule, scan, and late-fee paths return raw `Throwable::getMessage()` text. SQL/schema/constraint details can reach finance users.

**Required fix:** Preserve safe `DomainException` validation messages; log unexpected exceptions server-side with correlation context and return one generic failure message.

**Acceptance checks:** Forced database failures expose no SQL, table, column, constraint, path, or stack detail in the response; server logs retain diagnostic evidence.

### INV-027 — Current invoice export flow has no audit event

**Severity:** Medium
**Status:** Resolved — successful UI PDF/CSV preparation and legacy CSV export each record one post-prepare actor-scoped audit event.
**Affected code:** `views/fees/invoices_modals.php`, `PreviewService::resolveInvoicesData()`, and the legacy `export_invoices` action.

**Problem:** The modal submits directly to `/preview`; `FEE_INVOICES_EXPORTED` is recorded only by the older AJAX CSV route. PDF/CSV exports from the actual UI therefore leave no actor audit trail.

**Required fix:** Record one centralized export event after authorization and successful dataset preparation, including actor, institution, format, filters, and row count. Avoid double logging legacy callers.

**Acceptance checks:** UI PDF and CSV exports each create exactly one tenant-scoped audit row; denied and failed exports create no success event.

### INV-028 — CSV cannot bypass the 2,000-row preview limit

**Severity:** Medium
**Status:** Resolved — PDF remains capped at 2,000 rows while CSV retrieves up to 50,000 rows and fails explicitly on the 50,001st sentinel.
**Affected code:** `PreviewService::resolveInvoicesData()` and invoice export modal submission.

**Problem:** Both PDF and CSV request 2,001 rows and reject counts above 2,000, but the error tells the user to use CSV. The recommended fallback follows the same failing path.

**Required fix:** Keep a clear PDF preview ceiling; use a streamed/chunked CSV path with its own explicit safe limit and full filtered count.

**Acceptance checks:** A dataset above 2,000 is blocked for PDF with a correct message and exports completely through CSV.

### INV-029 — Direct CSV can silently stop at 10,000 student groups

**Severity:** Medium
**Status:** Resolved — export retrieval and overflow detection use a 50,001-row sentinel independently of the normal UI group cap.
**Affected code:** `FeeInvoiceService::exportInvoicesCsv()`, `getInvoicesForExport()`, and `getInvoicesOverview()`.

**Problem:** CSV requests `limit + 1` to detect overflow, but overview clamps export groups to 10,000. The sentinel group is never returned, so oversized exports can be silently incomplete. The live institution already has 9,227 students with invoices.

**Required fix:** Count before export or use keyset/chunked iteration that never shares the UI group limit.

**Acceptance checks:** 10,001+ group fixtures either export every row or fail explicitly before producing a partial file; totals and row count match SQL.

### INV-030 — Status filter and parent row report different financial scopes

**Severity:** Medium
**Status:** Resolved — parent money/status is derived only from returned children; overall contract state is a separately labelled summary.
**Affected code:** `FeeInvoiceService::getInvoicesOverview()` status filtering and grouped-row aggregation.

**Problem:** The selected status limits child invoices, while the parent badge and totals are recalculated from the full active contract. A Cancelled result can display a Partial parent, and Paid/Overdue filters can show unrelated account totals.

**Required fix:** Make the filtered parent an exact aggregation of returned children. If overall account/contract state is useful, show it separately with an explicit label.

**Acceptance checks:** Every status filter returns matching children and parent status/totals; expanded child sums equal the filtered parent; overall account state never replaces filtered values.

### INV-031 — Split Invoice is rendered under discount permission

**Severity:** Medium
**Status:** Resolved — Split is rendered only under `fee_invoice_adjust`; Discount remains independently gated by `fee_invoice_discount`.
**Affected code:** `views/fees/invoices_table.php` and the `split_invoice` endpoint map.

**Problem:** The server correctly requires `fee_invoice_adjust`, but the row menu renders Split inside the `fee_invoice_discount` condition. Adjust-only users cannot see it; discount-only users see it and receive 403.

**Required fix:** Gate Split with `fee_invoice_adjust` and Discount with `fee_invoice_discount`, independently.

**Acceptance checks:** Role matrix proves each action is visible and callable only with its exact permission.

### INV-032 — Admission action permission is never supplied to the invoice table

**Severity:** Medium
**Status:** Resolved — the controller supplies the exact `admission_lifecycle` permission without role-name fallback.
**Affected code:** `student_management/fee_invoices.php` and `views/fees/invoices_table.php`.

**Problem:** The table supports Start Provisional Admission for a paid, unlinked form voucher, but the controller never initializes `$can_manage_admissions`; the partial defaults it to false.

**Required fix:** Resolve the existing admission lifecycle permission in the controller and pass the boolean to the partial without broad role checks.

**Acceptance checks:** Authorized admission users see and can use the action; finance-only users do not.

### INV-033 — Cancelled admission-form vouchers cannot be viewed or exported

**Severity:** Medium
**Status:** Resolved — Cancelled is a first-class admission-voucher status in page count/list/pagination and PDF/CSV export selection.
**Affected code:** admission-voucher inclusion rules in `fee_invoices.php` and `FeeInvoiceService::getInvoicesForExport()`.

**Problem:** Admission vouchers are included only for All, Paid, and Unpaid, despite the voucher service supporting Cancelled. Record Type = Admission Forms plus Status = Cancelled always produces no records.

**Required fix:** Map every supported voucher status consistently across screen count, pagination, preview, PDF, and CSV.

**Acceptance checks:** A cancelled-voucher fixture appears only under the correct filters and is identical across screen and export.

### INV-034 — Ledger totals and badges mishandle terminal statuses

**Severity:** Medium
**Status:** Resolved — terminal invoices stay in history with zero active-debt contribution, and the UI maps all supported statuses explicitly.
**Affected code:** `FeePaymentService::getStudentLedger()` and ledger rendering in `fee_invoices.js`.

**Problem:** Ledger accumulation initially treats cancelled/exempted invoices as active billed debt; terminal standalone rows can remain in totals. The UI labels every status except Paid and Partial as Unpaid, including Overdue, Cancelled, and Exempted.

**Required fix:** Exclude terminal rows from active financial summaries while retaining a clearly labelled history section; render the complete centralized status set.

**Acceptance checks:** Terminal history is visible but contributes zero active debt; every status receives its correct badge; ledger totals reconcile to active invoice math.

### INV-035 — Manual notification resend is unthrottled and actorless

**Severity:** Medium
**Status:** Resolved — both channels use tenant/user/invoice throttling, a five-minute idempotency key, transactional outbox/audit writes, and the authenticated actor identity.
**Affected code:** `resend_invoice_email`, `resend_invoice_sms`, `FeeInvoiceService`, and centralized communication audit/outbox context.

**Problem:** Resend actions are excluded from endpoint rate limiting. Email can be repeatedly dispatched, and neither resend service receives the acting user identity needed for an administrative audit trail.

**Required fix:** Add tenant/user/invoice-aware throttling and idempotency through the existing communication outbox; pass and audit the real actor. Preserve SMS duplicate protection.

**Acceptance checks:** Rapid duplicate requests enqueue at most one notice in the configured window; audit data identifies the actor; different valid invoices remain independently sendable.

### INV-036 — Split and reschedule accept duplicate or reversed due dates

**Severity:** Medium
**Status:** Resolved — split and reschedule normalize once and reject malformed, past, duplicate, or non-ascending dates before opening a transaction.
**Affected code:** `FeeInvoiceService::splitInvoice()` and `reschedulePackageInvoices()`.

**Problem:** Each date is checked individually, but the schedule is not required to be unique and ascending. Installment 2 may precede installment 1, or multiple installments may share one date.

**Required fix:** Normalize dates once and enforce strict chronological order and uniqueness before beginning a transaction.

**Acceptance checks:** Duplicate, descending, malformed, and past dates fail without mutation; a valid ascending schedule succeeds.

### INV-037 — Reschedule validates the plan, not the exact active assignment

**Severity:** Medium
**Status:** Resolved — modern invoices require their exact active assignment; only legacy invoices with no assignment ID use the conservative plan/session fallback.
**Affected code:** active-assignment `EXISTS` predicate in `reschedulePackageInvoices()` and overview reschedule eligibility.

**Problem:** An invoice is accepted when any active assignment exists for the same student/plan/session. It does not require the invoice's own `fee_assignment_id` to be that active assignment. No currently affected live rows were found, but the write-path invariant is incomplete.

**Required fix:** Require `student_fee_plan_assignments.id = fee_invoices.fee_assignment_id`, with matching tenant, student, session, plan, and active status.

**Acceptance checks:** An invoice tied to an inactive/superseded assignment is rejected even when another assignment uses the same plan.

### INV-038 — Bulk invoice actions have no server-side batch-size ceiling

**Severity:** Medium
**Status:** Resolved — delete, mark-paid, and token retrieval reject more than 200 deduplicated IDs before SQL/transaction work, and the UI mirrors the same ceiling.
**Affected code:** `bulkDeleteInvoices()`, `bulkMarkPaid()`, `bulkGetTokens()`, and their controller actions.

**Problem:** The UI page is limited, but direct POST arrays are unbounded. Large arrays generate large SQL `IN` clauses, row locks, accounting work, and long transactions. Request-count throttling does not limit work per request.

**Required fix:** Apply one documented maximum after strict integer deduplication and reject oversized batches before SQL or transaction start.

**Acceptance checks:** Maximum-sized batches work atomically; maximum-plus-one fails immediately with zero database writes.

### INV-039 — Financial dates use inconsistent timezones

**Severity:** Medium
**Status:** Resolved — controller defaults, payment capture, void restoration, invoice status derivation, and exports use the institution-local business date rather than PHP/database server dates.
**Affected code:** payment date defaults in `fees.php`/`FeePaymentService.php` and void status derivation using MySQL `CURRENT_DATE`.

**Problem:** Some dates use PHP server time, some database time, and others the institution timezone. Around midnight, payment date and overdue restoration can differ by one day.

**Required fix:** Derive one institution-local business date and pass/bind it explicitly through every payment, void, invoice, and status mutation.

**Acceptance checks:** PHP, database, and institution timezone mismatch fixtures produce the same institution-local date and status.

### INV-040 — Invoice AJAX refresh ships the complete modal suite and duplicate CSS

**Severity:** Low
**Status:** Resolved — the dedicated AJAX response contains only the replaceable list fragment; the modal/action/script shell loads once, and full-page stylesheets are not duplicated.
**Affected code:** `fee_invoices.php`, `views/fees/invoices_modals.php`, and invoice asset loading.

**Problem:** Every filter/page AJAX response includes the roughly 77 KB, 1,023-line modal partial. Full loads also link `fee_invoices.css` and `fees.css` twice. This adds avoidable parsing/DOM work to the reported laggy modal flow.

**Required fix:** Return only the replaceable table/filter fragment for AJAX navigation; load the modal shell once; remove duplicate stylesheet links. Do not introduce a framework or new dependency.

**Acceptance checks:** Repeated filtering does not duplicate modal IDs, stylesheets, handlers, or backdrops; payload size and interaction latency decrease; responsive modal tests remain green.

### INV-041 — Payment service test contains stale method-count contracts

**Severity:** Low
**Status:** Resolved — stale total-method assertions were replaced by required public-instance façade checks while exact signature and pure-delegation checks remain enforced.
**Affected code:** `tests/test_fee_payment_service_extraction.php`.

**Problem:** Behaviour assertions pass, but two structural assertions expect old `FeeService` method counts, leaving the suite red and capable of masking a real future regression.

**Required fix:** Replace brittle total-method counts with explicit required-method and delegation checks.

**Acceptance checks:** The suite passes with zero failures and still fails when a required payment delegation is removed or misrouted.

## Active Repair Order

1. **Authorization and disclosure:** INV-024 and INV-026.
2. **Financial scope and truth:** INV-025, INV-030, and INV-034.
3. **Export completeness and auditability:** INV-027, INV-028, and INV-029.
4. **Permission and record-type wiring:** INV-031, INV-032, and INV-033.
5. **Mutation safety:** INV-036, INV-037, INV-038, and INV-039.
6. **Communication controls:** INV-035, following `communication_issues.md`, `email_issues.md`, and `sms_issues.md` before implementation.
7. **Lean UI and test cleanup:** INV-040 and INV-041.

### Repair Loop Rule

For each issue: reproduce with one focused failing check, fix the shared root cause in the existing service/permission path, run the focused check, run the affected invoice/payment/security suite, update this tracker with exact evidence, and only then mark it Resolved. Do not combine unrelated refactors, new abstractions, or visual redesigns into these repairs.

## Completed Resolution Order — INV-001–023

1. INV-007 and INV-008: restore reliable pagination/navigation.
2. INV-001, INV-009, INV-010, INV-013, and INV-017: make every view/filter session-consistent.
3. INV-002, INV-003, INV-004, INV-011, and INV-012: make status, print, and late-fee flows financially safe.
4. INV-014, INV-015, INV-016, and INV-021: harden bulk actions, notifications, and permissions.
5. INV-005, INV-019, and INV-020: correct export/search/sorting behaviour.
6. INV-006 and INV-018: reconcile live data only after code invariants are fixed.
7. INV-022 and INV-023: close audit/test gaps and run the final verification matrix.

## Final Verification Matrix

| Verification | Result |
| --- | --- |
| Live invoice integrity audit | 19 passed, 0 warnings, 0 failures; 64,485 invoices; header and captured paid totals both Rs. 444,633,857; open balance Rs. 60,303,844 |
| Invoice service extraction | 413 passed, 0 failed |
| Print service extraction | 197 passed, 0 failed |
| Payment service extraction | 176 passed, 0 failed |
| Finance reconciliation and lifecycle | 13 cases passed |
| Invoice integrity regression | Passed |
| Endpoint security guards | Passed |
| Invoice resend amount regression | Passed |
| Invoice creation boundary | Passed |
| Fee-plan eligibility catalogue | Passed |
| Finance payment flow | Passed; the deliberately forced payment failure produced the expected rollback log |
| Admission-form voucher corrections | Passed without actor-category warnings |
| Invoice communication controls | Fee SMS queue, resend amount, email queue policy, messaging queue policy, SMS worker operations, and audit-action registry passed |
| Invoice AJAX/modal regression | Playwright responsive checks 21.14, 21.15, and 1440 viewport: 3 passed in Chromium |

The verification above was executed against the live development checkout at `C:\xampp\htdocs\scholaraims`. It does not assert that unrelated working-tree changes are clean or released.

## Completion Standard

An issue is resolved only when its code fix, targeted regression test, tenant-isolation check, and relevant live read-only audit all pass. Data repairs require a proposal/dry-run report before mutation and a post-repair reconciliation report afterward.
