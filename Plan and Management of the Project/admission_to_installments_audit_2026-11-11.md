# Admission-to-installments flow audit — 11 November 2026

## Scope and evidence

Reviewed the live-folder source at commit `24a267b4` on branch `4.3.0-dev`: admission-form voucher creation and collection, paid-form conversion, seat reservation and expiry, fee-contract creation, concession request and approval, invoice issuance, payment and reversal, and monthly/final billing. Traced the HTTP controllers through their services and database writes. The two existing targeted suites were executed: `tests/test_provisional_admission_service.php` (146 passed) and `tests/test_fee_exemption_workflow.php` (passed). Findings below are code-confirmed paths; they were not exercised against live production financial records. This is a focused flow audit, not a claim that every module in the repository is defect-free.

**Intended rule used for this review:** The admission package remains at its configured total (for example Rs. 20,000); an approved first payment can vary. The first admission payment permits confirmation, the admission remainder stays collectible, and tuition installments start in the month after the admission package is fully settled. An approved tuition concession must affect the held tuition contract before any tuition bill or payment is requested.

## Process trace

1. `student_management/admission_form_vouchers.php` → `AdmissionFormVoucherService::create` creates the form voucher; `markPaid` records its collection.
2. `student_management/provisional_admission.php` → `ProvisionalAdmissionService::createFromPaidVoucher` reserves a seat, creates the student/admission and fee assignments, issues the first admission invoice, and optionally requests concession approval.
3. `FeeExemptionService::approve` decides the concession. `FeePaymentService::recordPayment` captures payments and calls `AdmissionPaymentGateService::reconcile` to advance admission and eventually release tuition billing.
4. `student_management/fees.php` exposes manual, one-off, bulk, scheduled, final-settlement, and future-term adjustment endpoints. `FeeInvoiceService` and `StudentFeePlanService` implement those routes.
5. `FeePaymentService::voidPayment` reverses payment and reconciles admission status; `ProvisionalAdmissionService::expireStaleReservations` handles unpaid seat holds.

## Findings, in priority order

### AIF-00 · P1 · Seat expiry can strand a partially paid admission invoice

**Path:** A candidate pays part of the first admission challan (for example Rs. 2,000 of a Rs. 5,000 initial installment) before the seat-hold deadline, but does not finish it before the hold expires.

**Evidence:** The payment gate treats the first admission invoice as paid only when its status is `paid` or `exempted` (`includes/AdmissionPaymentGateService.php:148-170`). Expiry protects only cases where `admission_paid` or `tuition_first_paid` is true (`includes/ProvisionalAdmissionService.php:462-499`). It cancels only zero-paid `unpaid`/`overdue` invoices, then expires *all* assignments, the admission, the student, and the form workflow (`includes/ProvisionalAdmissionService.php:505-559`). A `partial` invoice with captured money is left active but its contract/student are expired. Restoration expects cancelled invoice rows and can fail when only the partial invoice remains (`includes/ProvisionalAdmissionService.php:650-674`).

**Fix:** Treat any captured payment as requiring manual review before automatic seat expiry. Provide a controlled restore/refund route for partially paid reservations, and test the partial-payment boundary at expiry.

### AIF-01 · P1 · Held tuition concession cannot be approved

**Path:** Create a provisional admission with admission installments and a Half/Quarter/Full tuition concession, then have the independent approver approve before admission is fully paid.

**Evidence:** The installment flow creates no first tuition invoice while admission remains outstanding (`includes/StudentFeePlanService.php`, tuition hold in `saveAssignmentsAndGenerateInvoices`; `includes/ProvisionalAdmissionService.php:211-233`). Approval searches existing invoices and requires at least one *targeted* invoice, otherwise throws “No eligible unpaid invoice amount remains” (`includes/FeeExemptionService.php:1508-1519,1547-1587`). A tuition-only request has only an admission invoice, so it cannot reach the subsequent assignment discount update at lines 1593 onward. The pending request also blocks collection, as the exemption suite confirms. This can deadlock this admission path.

**Fix:** Approve against the scoped fee assignment when no tuition invoice exists, update its contract and installment amounts transactionally, and apply discounts to any issued unpaid tuition invoices. Add an integration test for admission installments + tuition concession + independent approval + first payment + eventual tuition release.

### AIF-02 · P1 · Future-term edit can release held tuition early and skip installment 1

**Path:** For an installment admission with admission balance unpaid, use the Finance `update_future_fee_arrangement` action on the held tuition assignment.

**Evidence:** The endpoint requires `fee_invoice_adjust` but has no admission-balance condition (`student_management/fees.php:188,762-774`). `StudentFeePlanService::updateFutureArrangement` accepts a future date and writes it to the assignment (`includes/StudentFeePlanService.php:1427-1498`). Its invoice-backed update computes `lastInstallmentNo = max(1, last_invoice_no)` even when the held tuition assignment has *zero* invoices, then sets `nextNo = lastInstallmentNo + 1` (`includes/StudentFeePlanService.php:1288-1319,1375-1401`). This makes `next_due_date` non-null, which is precisely the billing hold condition checked by scheduled and manual billing (`includes/FeeInvoiceService.php:2525,2960`). Tuition can therefore be billed before admission settlement and start at installment 2.

**Fix:** Reject future-term edits that release a held tuition assignment until the admission contract is settled; preserve `next_installment_no = 1` when no invoice has been issued. Add a targeted regression test on this endpoint.

### AIF-03 · P1 · Final-settlement run ignores a released tuition start date

**Path:** Pay the remaining admission contract in the configured final-settlement month, which unlocks tuition for the *next* month; run final settlement during the current month.

**Evidence:** Reconciliation sets the first tuition due date to the next month (`includes/AdmissionPaymentGateService.php:340-361`). Monthly billing requires `next_due_date <= selected month end`, but the `final_settlement` branch omits that test and only requires a non-null due date (`includes/FeeInvoiceService.php:2958-2975`). It projects the full remaining contract (`includes/FeeInvoiceService.php:3018-3024`), so the newly unlocked tuition can be charged before its promised first month. This depends on a final-settlement run during the gap.

**Fix:** Make the tuition activation date a hard lower bound for all billing run types, or require a separate, explicit authorized override whose preview states that future tuition is being accelerated.

### AIF-04 · P1 · Paid form voucher can lack a posted accounting entry

**Path:** Collect an admission-form fee while Daybook posting fails or throws.

**Evidence:** `AdmissionFormVoucherService::markPaid` changes the voucher to paid, catches Daybook failure, and still commits (`includes/AdmissionFormVoucherService.php:651-715`). It returns success with an “Accounting notice” after the commit. The admission conversion sees the paid voucher, even though the collection may be absent from the accounting ledger. The accounting result is not an invariant of the payment transaction.

**Fix:** Either fail and roll back the collection when Daybook posting fails, or persist a durable reconciliation obligation with a visible exception status and prevent a silent “fully posted” interpretation. Test Daybook failure and recovery.

### AIF-05 · P2 · One-off tuition charges bypass the tuition hold

**Path:** While admission remains unpaid, use `create_invoice` without an assignment, or `bulk_generate` with a tuition-category fee structure.

**Evidence:** Assignment billing blocks held tuition (`includes/FeeInvoiceService.php:2525`), but the one-off path in `student_management/fees.php:396-441` calls `createInvoice` with a fee structure and no assignment. The structure validation accepts an active fee head without checking the student's held tuition contract (`includes/FeeInvoiceService.php:371-393`). Bulk one-off preview selects active students and checks only duplicate title/due date, not the tuition hold (`includes/FeeInvoiceService.php:2076-2182`); `bulkGenerateInvoices` permits fixed-structure issuance (`includes/FeeInvoiceService.php:3451-3506`). Finance staff can thus create a tuition charge outside the intended schedule. If one-off tuition is an intentional exception, its authority and separate accounting treatment are not explicit in this flow.

**Fix:** For tuition-category structures, enforce the same admission settlement gate or require an explicit override with reason and audit trail. Exclude held students from bulk tuition candidates by default.

### AIF-06 · P2 · Form-voucher deadlines use calendar days only

**Path:** Issue a form voucher when the configured due period lands on a Sunday or institute holiday.

**Evidence:** `FeeSettingsService::getDueDateDefaults` adds `small_payment_due_days` as plain calendar days (`includes/FeeSettingsService.php:151-165`); `AdmissionFormVoucherService::create` uses that date (`includes/AdmissionFormVoucherService.php:572-575`). The due-date settings expose a day count but no working-day/holiday rule (`student_management/views/finance_settings/partials/tab_due_date_defaults.php:24-47`). Reissue is available, but only as a manual correction. This matches the reported Sunday/closed-Monday scenario.

**Fix:** Add tenant-configurable counted weekdays and closure dates, derive the due date consistently at issuance, and show the calculation in the preview. Preserve explicit reissue for exceptional cases.

### AIF-07 · P2 · “Management-approved” deposit terms are free text, not approval

**Path:** An operator with `admission_lifecycle` submits a smaller first admission installment and arbitrary note of at least five characters.

**Evidence:** The provisional endpoint takes `admission_first_amount`, installment count, and `admission_arrangement_notes` directly from POST (`student_management/provisional_admission.php:193-221`). The service validates positive amount and note length, but no approver identity, permission, approval record, or approved limit (`includes/StudentFeePlanService.php:517-544`). This is adequate for documenting a decision, but does not enforce the stated “management-approved terms” control.

**Fix:** Define who may authorize a reduced initial collection. Record their approval and the exact amount/terms before the fee gate accepts a smaller deposit. If admission staff are themselves authorized, make that permission explicit and audit the decision as such.

### AIF-08 · P2 · Form-voucher audit writes can fail open

**Path:** Create, collect, cancel, delete, or revert a voucher while `logAdminAction` fails.

**Evidence:** Creation commits before calling the audit writer (`includes/AdmissionFormVoucherService.php:619-620`). Collection and revert call it without checking the result (`:670,974-975`). Cancel and permanent delete do the same after mutation (`:833-855,857-895`). By contrast, reissue checks the audit result before committing (`:811-814`). The delete path also removes an unused voucher before attempting to record the evidence. This conflicts with the project's critical financial audit standard.

**Fix:** Use a transaction for every voucher mutation and require audit success before commit; keep a tombstone rather than hard deleting issued financial identifiers where retention policy requires it. Add audit-writer-failure tests.

## Verification and release gate

- Executed `C:\xampp\php\php.exe tests/test_provisional_admission_service.php`: **146 passed, 0 failed**.
- Executed `C:\xampp\php\php.exe tests/test_fee_exemption_workflow.php`: **passed**.
- The tests above establish the existing isolated flows, but do not disprove the cross-route findings. In particular, no combined regression covers a held tuition concession, a future-term edit during the hold, or final settlement immediately after admission payoff.
- No production payments, admissions, or invoices were modified during this audit. Before a release, add the focused regression cases above and run the repository's route-security and finance lifecycle gates.

## Remediation progress — 11 November 2026

All nine findings have code fixes in the development workspace:

| Finding | Change |
| :--- | :--- |
| AIF-00 | Captured partial invoice payments prevent automatic reservation expiry and appear as manual review in Admission Intake. |
| AIF-01 | Independent approval can discount a held tuition contract before any tuition invoice exists; the case file shows the projected contract discount. |
| AIF-02 | Future-term edits cannot release held tuition before admission settlement. |
| AIF-03 | Final settlement respects the first tuition due month. |
| AIF-04 | Paid form vouchers without a Daybook entry are counted and visibly flagged; authorized finance staff can retry posting after account setup. Other posting failures roll back collection. |
| AIF-05 | One-off tuition invoices and bulk tuition previews enforce the admission hold. |
| AIF-06 | Finance Settings now configure counted weekdays and closure dates for small-payment deadlines. |
| AIF-07 | Admission installment terms require the Fee Invoices Adjust Schedules permission and produce a critical approval audit event. |
| AIF-08 | Form voucher creation, collection, cancellation, deletion, and reversal require audit success before transaction commit. |

Targeted checks: `tests/test_provisional_admission_service.php` (162 passed), `tests/test_fee_exemption_workflow.php`, `tests/test_admission_form_voucher_corrections.php`, `tests/test_finance_due_date_defaults.php`, `tools/audit_route_security.php`, and `tools/audit_modernization.php` passed. The production readiness audit reported one pre-existing direct-query finding in `student_management/fee_paid_advance_concession.php`, outside these changes. Playwright could not pass its login setup because the local security verification expired; the combined admission/concession/payment path still needs a staging browser walkthrough before production deployment.
