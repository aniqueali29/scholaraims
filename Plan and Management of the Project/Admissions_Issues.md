# ScholarAIMS Admissions and Fee Workflow Issues

**Snapshot date:** 09 October 2026
**Status:** Active issue register
**Scope:** Student admission, admission intake, Edit Student, fee-package assignment, concessions, invoices, payment collection, payment arrangements, scheduled/bulk challans, and admission-payment confirmation.

| Register state | Count |
| :--- | ---: |
| Total numbered issues | **48** |
| Resolved and verified | **48** |
| Active / reopened | **0** |

The original 17-item active set was reconciled against the live application code on 09 October 2026. Three were regressions in previously recorded controls (`ADM-013`, `ADM-032`, and `ADM-034`); fourteen were newly numbered findings (`ADM-035` through `ADM-048`). Resolution counts are updated only after the implementation and targeted verification pass.

## Deliberate Scope Exclusion

**Online Admissions is excluded from this register by product-owner decision.** Its known or potential issues are intentionally deferred and are neither listed nor treated as resolved here. This exclusion applies only to the Online Admissions workflow; shared services remain in scope when they affect the regular admissions and finance workflows.

## Severity Definitions

| Severity | Meaning |
| :--- | :--- |
| **Critical** | Can produce an incorrect financial balance, duplicate charge, cross-session posting, unauthorized financial action, or unrecoverable workflow inconsistency. |
| **High** | Can block or misroute a valid admission/payment process, silently change financial intent, or expose sensitive finance data. |
| **Medium** | Produces misleading behavior, incomplete validation, reporting inconsistency, or an operational failure with a workaround. |

## Critical Issues

### ADM-001 — Approved concessions do not update the assigned contract

- **Status:** Resolved and verified on 09 Oct 2026. Approval now atomically updates eligible invoices and the exact active, session/admission-bound assignment snapshot. Tuition concessions change only tuition contracts; complete exemption settles both admission and tuition contracts. Audit and admission-gate reconciliation remain inside the same transaction. The full concession workflow proves a Half concession changes a Rs. 40,000 contract to Rs. 20,000 net.
- **Area:** Concession approval, fee-package contracts, future billing
- **Observed behavior:** Approval discounts eligible invoices, but the related `student_fee_plan_assignments.contract_discount_amount` and `contract_net_amount` are not updated.
- **Risk:** The invoice and the student's contractual package balance disagree. A later scheduled billing run can charge an amount that was already waived.
- **Primary references:** `includes/FeeExemptionService.php`, `includes/FeeInvoiceService.php`, `includes/StudentFeePlanService.php`
- **Required correction:** Make concession approval one atomic operation that updates the approved concession, contract snapshot, eligible open invoices, and audit trail. Future billing must use the resulting contract net amount.

### ADM-002 — Exempted invoices can be billed again

- **Status:** Resolved and verified on 09 Oct 2026. Complete exemption now writes the assignment's full gross amount as contract discount and sets contract net to zero in the same transaction that marks eligible invoices exempted. Future scheduled billing therefore sees no remaining billable contract amount. The concession workflow verifies a Rs. 60,000 contract becomes Rs. 60,000 discounted and Rs. 0 net without recording a fake payment.
- **Area:** Full exemption, package balance calculation
- **Observed behavior:** Exempted invoices are excluded from billed totals while the package contract can remain fully payable.
- **Risk:** The scheduler sees the waived amount as unbilled and recreates it.
- **Required correction:** Represent exemption in the contract ledger or include exempted value as settled/waived when calculating the remaining billable contract balance.

### ADM-003 — Edit Student can silently erase valid concession types

- **Status:** Resolved and verified on 09 Oct 2026. Edit Student now renders the exact stored admission concession in a read-only field and no longer submits it as profile data. The service preserves backward compatibility for clients posting the unchanged value, rejects any changed value, and never normalizes an unsupported legacy/custom value to `None`.
- **Area:** Edit Student modal
- **Observed behavior:** The UI supports only `None`, `Half`, `Quarter`, and `Full`, while stored data can contain `Exempted`, `Re-Adm`, custom, or legacy values. An unsupported stored value can become empty and then be normalized to `None` on save.
- **Risk:** Opening and saving an unrelated student edit can destroy a valid concession classification.
- **Primary references:** `student_management/views/modals/student_form_modal.php`, `assets/js/students.js`, `includes/StudentService.php`
- **Required correction:** Preserve the stored value, render every supported policy dynamically, and reject unknown changes instead of silently replacing them.

### ADM-004 — Edit Student bypasses the concession approval workflow

- **Status:** Resolved and verified on 09 Oct 2026. The profile service no longer contains a direct `student_admissions.concession_type` update. Any attempted change is rejected with instructions to use the concession request/approval workflow, which remains responsible for the contract, waiver, invoice, and audit updates.
- **Area:** Authorization and concession accounting
- **Observed behavior:** Edit Student can write a concession directly to the admission record without creating/approving a concession request and without synchronizing the contract and invoices.
- **Risk:** An operator can create an unapproved discount label whose financial records remain unchanged.
- **Required correction:** Treat the edit field as a request or route it through the same centralized approval service. Do not directly mutate an approved financial policy from the profile endpoint.

### ADM-005 — Package pricing can use the old concession during an edit

- **Status:** Resolved and verified on 09 Oct 2026. Edit Student no longer prices packages from the admission concession label. Existing rows display their immutable contract gross/discount/net snapshot; newly selected package policies are calculated from configured package policy data. Invoice-backed discount-policy changes remain rejected by `StudentFeePlanService` and require a controlled finance workflow.
- **Area:** Edit Student save order
- **Observed behavior:** Package assignments can be priced before the newly selected concession is saved, so pricing resolves the previous concession value.
- **Risk:** The UI shows one policy while the contract snapshot uses another.
- **Required correction:** Validate the complete request first and apply concession plus package changes through one transaction in a deterministic order.

### ADM-006 — Invoice creation can post into the active session instead of the student's session

- **Status (2026-10-09): Resolved and verified.** Single invoice creation now derives session ownership from the tenant-scoped target student; assignment-based charges override it only with the tenant/student/plan-matched assignment session. Voucher numbering, duplicate checks, and inserts use that resolved session. The finance payment regression deliberately runs under a different operator session and verifies the invoice remains in the student's session.

- **Area:** Single invoice creation
- **Observed behavior:** The service can load the target student's/session's context but insert the invoice using the operator's active session ID.
- **Risk:** Correct student, wrong academic session, incorrect reports and balances.
- **Primary reference:** `includes/FeeInvoiceService.php`
- **Required correction:** Use the validated target admission/session ID throughout the transaction and fail closed on a mismatch.

### ADM-007 — Payment collection can post into the active session instead of the invoice session

- **Status (2026-10-09): Resolved and verified.** Single and bulk payment capture now derive `fee_payments.session_id` from the locked invoice, reject invoices with missing session identity, scope provisional-seat checks and transfer completion to that invoice session, and reject cancelled/exempted invoices. Regression coverage verifies both captured payments remain in the invoice session while the operator uses another active session.

- **Area:** Fee collection
- **Observed behavior:** A payment may be inserted with the active UI session rather than the immutable session of its invoice/admission.
- **Risk:** Payment and invoice can appear in different sessions even though they belong to one transaction.
- **Primary reference:** `includes/FeePaymentService.php`
- **Required correction:** Derive session and institution from the locked invoice record, not from UI state.

### ADM-008 — Fee-package assignments are not safely session-scoped

- **Status (2026-10-09): Resolved and verified.** Active fee contracts now carry both `session_id` and `admission_id`; reads, duplicate checks, replacement, invoice-history checks, uniqueness, and the foreign key are scoped to that ownership. Migrations `m194`/`m195` linked all 18,358 active live contracts after an encrypted backup, with zero unbound and zero mismatched rows. A focused isolated-database regression proves assignment reads select the student's current admission rather than the operator's active session.

- **Area:** Student package lookup and replacement
- **Observed behavior:** Active assignments can be fetched or replaced across multiple academic sessions. Existing invoice-history checks are also insufficiently session-specific, and the active uniqueness rule does not reliably separate sessions.
- **Risk:** Editing the current admission can replace an old-session package or combine historical and current contracts.
- **Primary references:** `includes/StudentFeePlanService.php`, fee-plan assignment schema/migrations
- **Required correction:** Bind every assignment to a specific admission and academic session; include that identity in queries, uniqueness rules, replacement logic, and history checks.

### ADM-009 — Admission payment gate can use old-session packages and invoices

- **Status (2026-10-09): Resolved and verified.** The payment gate now accepts only contracts linked to the student's current session and a matching non-cancelled admission. Admission lifecycle transitions also select the exact student session. The isolated regression proves fully paid older-session invoices cannot unlock a current admission and that current-session payments do.

- **Area:** Admission confirmation
- **Observed behavior:** The payment gate searches active package assignments without consistently binding them to the admission being confirmed.
- **Risk:** An old paid invoice can unlock a new admission, or an old unpaid invoice can block it.
- **Primary reference:** `includes/AdmissionPaymentGateService.php`
- **Required correction:** Evaluate only the selected admission's session-bound contract and its linked invoices/payments.

### ADM-010 — Cancelled or exempted invoices can receive financial mutations

- **Status (2026-10-09): Resolved and verified.** `InvoiceStatusPolicy` now provides one explicit allowlist for payment, bulk payment, reversal, discount, split, reschedule, delete, and late-fee mutations. Every affected service locks the invoice before checking the policy, and late-fee SQL selects only unpaid/partial/overdue rows. Regression coverage proves cancelled and exempted invoices reject payment and discount, while cancelled invoices also reject bulk payment, splitting, and deletion.

- **Area:** Record payment, bulk mark paid, discounts, invoice splitting
- **Observed behavior:** Some operations exclude only `paid` invoices or check only a small subset of statuses. Cancelled/exempted invoices can remain eligible for payment, discount, or split actions.
- **Risk:** Voided liabilities can be revived or financially altered.
- **Primary references:** `includes/FeePaymentService.php`, `includes/FeeInvoiceService.php`
- **Required correction:** Centralize an explicit status-transition matrix and lock the invoice before every mutation.

### ADM-011 — Financial writes can fail silently

- **Status (2026-10-09): Resolved and verified for the admission/finance write paths in scope.** Provisional creation, waitlisting and expiry; fee-contract assignment and schedule advancement; invoice creation, bulk generation, deletion, discount, split, rescheduling and late fees; payment capture/reversal/bulk payment; and concession decisions now verify required executions and expected row counts before committing. A forced database trigger regression proves a failed payment-row insert rolls back the earlier invoice balance update. Finance payment, provisional admission (94/94), and concession workflow suites pass.

- **Area:** Admissions, invoice, concession, assignment, and payment writes
- **Observed behavior:** Several write paths do not consistently verify statement execution and affected rows while MySQLi exception reporting is disabled.
- **Risk:** A transaction can commit partially and the UI can report success even though a required write failed.
- **Primary references:** `connection/db_config.php` and the admission/finance services
- **Required correction:** Make database failures throw, check expected affected-row counts, roll back on every required-write failure, and return a clear error.

### ADM-012 — Admission confirmation can split student and admission lifecycle states

- **Status (2026-10-09): Resolved and verified.** Payment-gated transitions now lock the exact session-bound admission before changing the student, fail closed when its lifecycle state does not match, and verify one affected row for both student and admission updates. An isolated regression proves a mismatched admission leaves the student unchanged and a valid transition advances both records together; the 94-case provisional-admission suite also passes.

- **Area:** Payment-gated lifecycle transition
- **Observed behavior:** Student status can be updated before the corresponding admission update is verified.
- **Risk:** A student may appear active/confirmed while the admission remains pending, or the reverse.
- **Required correction:** Lock both records and update them atomically with verified affected-row counts.

### ADM-013 — Finance authorization is too broad

- **Status (2026-10-09): Resolved and re-verified.** Edit Student now separates financial read access from `fee_plan_configure`. Finance viewers receive a read-only contract display; add/remove/change controls and submitted contract fields are available only to authorized fee-plan configurators. Forged package fields are rejected by `StudentService` instead of being silently discarded.
- **Regression evidence:** `student_management/students.php:229` calls `StudentService::updateStudent(..., $can_view_student_finance)`. `includes/StudentService.php:949`, `1106-1110`, and `1317-1327` treat that final boolean as permission to submit and synchronize fee assignments.
- **Required correction:** Introduce/use the explicit `fee_plan_configure` capability for every package-contract mutation. Keep finance viewing, ledger viewing, and contract editing independent. The controller must pass both read and write capabilities separately; the service must reject (not silently discard) financial fields when write permission is absent.
- **Required verification:** Endpoint tests must prove that a role with finance-view permission can load the read-only ledger but cannot add, remove, replace, or reschedule a package, including through a forged POST. A role with `fee_plan_configure` must still be tenant- and student-scope checked.
- **Implemented correction:** `student_management/students.php` resolves and passes `$can_edit_student_financial_contract` independently from `$can_view_student_finance`; the Edit Student modal disables all contract fields and removes mutation controls for read-only viewers; `StudentService::updateStudent()` rejects posted `fee_plan_id`/`fee_plan_assignments` without configuration authority.
- **Verification evidence:** PHP and JavaScript syntax checks pass. `tests/test_student_fee_contract_authorization.php` and the database-backed `tests/test_student_update_technology_scope.php` both pass, including a forged financial mutation with read-only authority and a no-write assertion on the student record. `tests/test_permission_access_matrix.php` also passes after replacing its stale hard-coded permission total with catalogue/service parity and current granular finance-role assertions.

- **Area:** RBAC
- **Observed behavior:** A broad invoice-management permission covers materially different actions such as creating, paying, voiding, deleting, discounting, splitting, scheduled issuance, notifications, and exports. Fee configuration and concession-policy actions also rely on overly broad finance access in places.
- **Risk:** Staff can perform high-impact actions beyond their actual job responsibility.
- **Required correction:** Introduce and enforce distinct server-side permissions for viewing, issuing, collecting, reversing, discounting, configuring plans, approving concessions, notifying, and exporting.

### ADM-014 — Restricted staff can update a student outside their permitted technology

- **Status:** Resolved and verified on 09 Oct 2026. Restricted updates now authorize the target student's current technology before accepting any requested placement, fail closed when the operator has no assigned program, reject moves outside the complete permitted technology set, and pass the full operator scope from the controller. The isolated database regression test confirms rejected updates leave the student unchanged.

- **Area:** Student edit authorization
- **Observed behavior:** The update lookup is tenant-scoped but not always target-technology-scoped. In some flows, the service substitutes an allowed technology rather than proving that the target student belongs to it.
- **Risk:** A restricted operator may change another department's student and silently move the record.
- **Primary reference:** `includes/StudentService.php`
- **Required correction:** Authorize against the student's current immutable scope before accepting any requested new placement.

### ADM-015 — Accounting daybook posting is not atomic with payment capture

- **Status:** Resolved and verified on 09 Oct 2026. Individual and bulk fee collection now post configured Daybook vouchers inside the owning payment transaction; a posting failure rolls back invoice totals, payment rows, and accounting rows together. Missing Chart-of-Accounts setup remains an explicit reported skip. Controlled database-trigger regressions pass for both individual and bulk collection, and payment reversal remains atomic.

- **Area:** Fee collection and bulk mark-paid
- **Observed behavior:** Payment data can commit before accounting/daybook posting finishes; later posting failures are logged but do not reverse the committed payment.
- **Risk:** The fee ledger and general accounting ledger disagree.
- **Primary reference:** `includes/FeePaymentService.php`
- **Required correction:** Use one transaction where possible, or a durable transactional outbox with reconciliation status when accounting is a separate subsystem.

## High-Priority Issues

### ADM-016 — A paid non-tuition invoice can block a valid tuition concession

- **Status:** Resolved on 09 Oct 2026.
- **Area:** Concession eligibility and preview
- **Observed behavior:** The approval path can reject a request when any session invoice has payment activity, even when the paid invoice is unrelated to the tuition item being discounted. Preview and approval can therefore disagree.
- **Risk:** Valid concessions cannot be approved after admission charges are paid.
- **Required correction:** Evaluate payment activity only on the exact invoice items targeted by the concession, and use the same eligibility function for preview and approval.
- **Implemented correction:** `FeeExemptionService` now uses one shared eligibility function in preview and approval. Tuition-only concessions ignore separate non-tuition invoices, while payment or late-fee activity on a targeted tuition invoice still fails closed. The approval transaction updates only eligible targeted invoices.
- **Verification:** `tests/test_fee_exemption_workflow.php` passes in the live ScholarAIMS environment, including a paid admission invoice plus an unpaid tuition invoice, preview/approval parity, unchanged admission accounting, tuition-only discount application, and the existing paid-target-invoice rejection guard.

### ADM-017 — Only one concession request can ever exist per student/session

- **Status:** Resolved on 09 Oct 2026.
- **Area:** Concession request lifecycle
- **Observed behavior:** A uniqueness rule prevents a corrected or replacement request after rejection/cancellation.
- **Risk:** Staff cannot repair an incorrect request without manual database intervention.
- **Required correction:** Enforce one active/pending request, while retaining immutable historical requests.
- **Implemented correction:** Migration `m196_fee_exemption_active_request_uniqueness.php` replaces the permanent student/session unique key with a generated active-request key that is unique only while status is `pending`. Rejected and approved rows remain immutable history, while a corrected request can be submitted afterward. Fresh-install schema now uses the same rule.
- **Verification:** The live migration completed successfully. `tests/test_fee_exemption_workflow.php` passes, including replacement after rejection, simultaneous-pending rejection, and preservation of both rejected and pending history rows.

### ADM-018 — “Full” concession percentage consistency

- **Status:** Revised on 13 Oct 2026.
- **Area:** Concession terminology and calculation
- **Observed behavior:** The `Full` label was interpreted inconsistently as either a 75% tuition concession or a 100% waiver.
- **Risk:** A financially material mismatch between management intent, operator expectation, and charged amount.
- **Required correction:** Apply the management-defined `Full` concession as a 75% tuition discount in every runtime path while retaining `Exempted` as the distinct 100% admission-and-tuition waiver.
- **Implemented correction:** `Full` consistently applies a 75% tuition discount in contract pricing, individual invoice generation, bulk generation, approval preview/application, reporting, and both admission UIs. `Exempted` remains the separate 100% waiver of both admission and tuition.
- **Verification:** PHP/JavaScript syntax checks and `tests/test_full_freeship_contract.php` verify the shared 75% runtime behavior.

### ADM-019 — Fee-plan concession policies can apply globally without student approval

- **Status:** Resolved on 09 Oct 2026.
- **Area:** Fee Management and per-student concessions
- **Observed behavior:** An active plan-level concession policy can be applied automatically before the student's approved concession is resolved. Policy edits do not necessarily reprice existing contract snapshots.
- **Risk:** Students on the same plan can receive unintended discounts or retain inconsistent contract values.
- **Required correction:** Separate plan pricing rules from individually approved concessions and record the exact policy/version used in each contract snapshot.
- **Implemented correction:** A policy configured for a fee package is now only an available choice; `FeeInvoiceService::resolvePlanDiscount()` never applies it globally. The selected policy ID and immutable calculation snapshot are stored on the student's fee assignment, and invoices consume that contract snapshot. Later Fee Management edits affect future selections rather than silently repricing issued student contracts.
- **Verification:** `tests/test_full_freeship_contract.php` verifies that plan-level resolution returns no automatic discount. `tests/test_provisional_admission_service.php` verifies explicit policy binding, preservation of the immutable policy snapshot after catalogue archival, and rejection of stacked approval/payment discounts.

### ADM-020 — Provisional admission overwrites selected due dates

- **Status:** Resolved on 09 Oct 2026.
- **Area:** Reserve Seat & Generate Fee Challans
- **Observed behavior:** Selected package start/first-due dates can be overwritten with the provisional seat-reservation expiry.
- **Risk:** The contract is created with a due date different from the one shown/selected by staff.
- **Primary reference:** `includes/ProvisionalAdmissionService.php`
- **Required correction:** Keep seat-hold expiry and financial due dates as separate fields.
- **Implemented correction:** The provisional workflow now preserves every selected package `first_due_date`/`start_date`. The seat-reservation expiry is used only as a fallback when no financial date was supplied and remains stored independently on the admission.
- **Verification:** The live provisional admission suite passes 97/97, including explicit assertions that both initial challans retain the selected billing date while the 48-hour seat expiry remains different.

### ADM-021 — Provisional admission UI offers billing modes the backend rejects

- **Status:** Resolved on 09 Oct 2026.
- **Area:** Reserve Seat modal
- **Observed behavior:** The interface can offer one-time or deferred tuition, while required-package validation accepts only installment tuition in the affected path.
- **Risk:** A seemingly valid selection fails at submission or is silently transformed.
- **Required correction:** Load allowed billing modes from one shared rule source used by both the UI and service validation.
- **Implemented correction:** Required tuition-package validation now accepts the same three modes exposed by the modal and supported by the arrangement service: `one_time`, `installments`, and `deferred`; unsupported modes still fail closed.
- **Verification:** The live provisional admission suite passes 97/97 with explicit acceptance checks for pay-at-once and deferred tuition plus rejection of an unsupported mode.

### ADM-022 — Unknown provisional POST actions can fall through to admission creation

- **Status:** Resolved and verified on 09 Oct 2026. The controller now accepts only `create_provisional` and `join_waitlist`; every unknown POST action returns HTTP 400 without creating an admission. The provisional admission regression suite passes 95/95, including the fail-closed routing check.

- **Area:** Provisional admission controller routing
- **Observed behavior:** An unrecognized action may reach the default create-admission path.
- **Risk:** Malformed or unintended requests can trigger a high-impact operation.
- **Primary reference:** `provisional_admission.php`
- **Required correction:** Use an explicit action allowlist and return `400/404` for unknown actions.

### ADM-023 — Scheduled challan preview is not a safe issuance contract

- **Status:** Resolved on 09 Oct 2026.
- **Area:** Bulk Scheduled Challans
- **Observed behavior:** Preview rows are recomputed during issuance without a stable preview fingerprint. Changed/stale rows can be silently skipped while the operation still appears successful.
- **Risk:** Staff believe all previewed students were billed when some were not.
- **Required correction:** Issue from a signed/stored preview token or compare a deterministic fingerprint and return per-student created/skipped/error results.
- **Implemented correction:** Preview now returns a deterministic SHA-256 fingerprint over every candidate assignment, student, installment number, due date, amount, and billing period. Issuance requires the exact fingerprint, rejects missing/stale previews, rolls back if a candidate changes while rows are being locked, and returns one explicit `created` result per student. The `FeeService` façade now exposes the assignment-charge, package-balance preview/issue, and scheduled preview/issue methods used by the controller, so none of these routes can fall through to an undefined service method.
- **Verification:** PHP/JavaScript syntax checks pass. The database-backed `tests/test_student_multiple_fee_plans.php` verifies exact preview-fingerprint enforcement, rejection of missing and stale fingerprints, one-result issuance, transaction/audit execution, and same-period retry idempotency. `tests/test_fee_invoice_service_extraction.php` passes **345/345**, including exact façade signature parity and successful fixed-charge bulk insertion.

### ADM-024 — Scheduled challan preview has a silent result limit

- **Status:** Resolved on 09 Oct 2026.
- **Area:** Bulk Scheduled Challans
- **Observed behavior:** The candidate query is capped (observed at 2,000) without a clear truncation warning.
- **Risk:** A large institution can omit eligible students from a bulk run.
- **Required correction:** Paginate/stream the full eligible population or display and enforce an explicit batch boundary.
- **Implemented correction:** The hidden `LIMIT 2000` was removed from the scheduled candidate query. Preview fingerprints and issuance now cover the complete filtered eligible population; the UI may visually collapse rows after 250 but clearly states that remaining rows are included in the same run.
- **Verification:** `tests/test_student_multiple_fee_plans.php` asserts that the invoice service contains no silent `LIMIT 2000` candidate cap and passes. The cap was removed from both scheduled-installment and package-balance previews.

### ADM-025 — Student package-contract details can be exposed without finance permission

- **Status:** Resolved and verified on 09 Oct 2026. The package-contract JSON endpoint, embedded fee-plan catalog, edit controls, and server-side contract mutation now share an explicit finance capability and fail closed for non-finance users. Admission remarks remain independently available to authorized admissions staff.
- **Area:** Student modal/API authorization
- **Observed behavior:** A user with general student access can call the fee-plan fetch action and receive contract values without a dedicated finance permission.
- **Risk:** Sensitive pricing, discount, and balance information is disclosed to staff without a financial business need.
- **Primary references:** `students.php`, `includes/StudentFeePlanService.php`
- **Required correction:** Require a finance-specific read permission and return only fields needed by the authorized UI.

### ADM-026 — Resent invoice email can show the original total instead of the remaining balance

- **Status:** Resolved and verified on 09 Oct 2026. Resend now demands the authoritative `total_amount - paid_amount` balance, while the centralized fee-invoice template separately displays original amount, paid to date, and balance due. Focused rendering checks and the email transport-security suite pass.
- **Area:** Invoice notification
- **Observed behavior:** A resend for a partially paid invoice can use `total_amount` rather than the outstanding amount.
- **Risk:** The student receives an incorrect payment demand.
- **Primary reference:** `includes/FeeInvoiceService.php`
- **Required correction:** Use the authoritative remaining balance and clearly show original amount, paid amount, and balance.

### ADM-027 — Payment-gate package classification depends on names/heuristics

- **Status:** Resolved and verified on 09 Oct 2026. Fee Management's constrained `fee_plans.plan_type` remains the editable plan-level purpose, while each student contract now snapshots an immutable `financial_purpose` (`admission`, `tuition`, or `other`). Migration `m197_fee_assignment_financial_purpose.php` backfilled existing contracts from exact plan types only; the admission gate now reads only that assignment snapshot and never package-name text. The live database backfill classified 9,190 admission and 9,190 tuition assignments with no unmatched active contract purpose. The focused purpose-contract check and full payment-arrangement billing integration suite pass.
- **Area:** Admission payment gate
- **Observed behavior:** Admission and tuition obligations can be inferred from plan type or text in a plan name.
- **Risk:** Renamed or custom fee plans can bypass or incorrectly trigger admission confirmation rules.
- **Required correction:** Store an explicit immutable financial purpose/code on every fee plan and assignment.

### ADM-028 — One-time/annual tuition can require every invoice instead of the intended first obligation

- **Status:** Resolved and verified on 09 Oct 2026. Admission eligibility now evaluates one exact tuition obligation per assignment: installment 1 for installment/deferred contracts, and the earliest issued invoice for one-time/annual contracts. Later annual or auxiliary invoices remain in the financial balance but cannot retroactively block admission confirmation. The focused first-obligation check and full payment-arrangement billing integration suite pass.
- **Area:** Admission payment gate
- **Observed behavior:** First-installment filtering is applied to installment/deferred modes, while one-time/annual plans can be evaluated as all linked invoices.
- **Risk:** Admission confirmation remains blocked after the intended admission-stage payment is satisfied.
- **Required correction:** Configure the exact confirmation requirement per package (fixed amount, percentage, named charge, or installment number).

### ADM-029 — Pricing a pending admission can ignore its intended concession

- **Status:** Resolved and verified on 09 Oct 2026. Contract pricing now resolves saved concessions across `pending_payment`, `pending_confirmation`, and `active` admissions. Explicit Fee Management discount policies continue to be passed into contract creation. Approval-based concessions remain unapplied while pending, but approval now atomically updates both eligible invoices and the active assignment's gross/discount/net contract snapshot, so future scheduled billing uses the approved net balance. The focused pending-admission contract check and full fee-exemption workflow pass, including a Half concession changing a Rs. 40,000 tuition contract to Rs. 20,000 net.
- **Area:** Initial package assignment
- **Observed behavior:** Concession resolution depends on an active admission in relevant paths, while a new/provisional admission is still pending.
- **Risk:** The initial contract or first challan is priced at full fee despite an intended concession.
- **Required correction:** Pass the validated pricing policy explicitly into contract creation; do not infer it from lifecycle status.

## Medium-Priority Issues

### ADM-030 — Fee controls can be visible even when the user cannot apply them

- **Status:** Resolved for the audited student and intake flows on 09 Oct 2026. Student package controls use the same finance capability as the read/write endpoints; intake controls remain available only where the server accepts admission creation. Unauthorized financial fields are discarded server-side rather than mutating a contract.
- **Area:** Student and intake modal UX/RBAC
- **Observed behavior:** Package/concession controls can be rendered for users whose updates are later ignored or rejected by the server.
- **Risk:** Staff believe financial changes were saved when they were not.
- **Required correction:** Hide or make the section read-only based on the same server capability used by the endpoint, and report ignored fields as errors.

### ADM-031 — Required-field and capacity validation are not consistently shared

- **Status:** Resolved and verified on 09 Oct 2026. Create Student, provisional admission, and placement-changing Edit Student requests now use one tenant-scoped placement validator for session, program, class, section, shift, admission type, and direct-second-year rules. The same service delegates the transaction-locked capacity check, returns structured field errors, rejects invalid posted sessions instead of silently falling back, and excludes the current student during edit capacity checks.
- **Area:** Admission forms and seat placement
- **Observed behavior:** Client-side required/capacity behavior can differ from service validation across admission entry points.
- **Risk:** A form appears valid in one modal but fails or behaves differently in another.
- **Required correction:** Centralize admission validation and capacity enforcement in the service, expose structured validation results, and mirror those rules in every modal.

### ADM-032 — Fee-package edits do not clearly distinguish future billing from historical invoices

- **Status:** Resolved and verified on 09 Oct 2026. Edit Student now waits for the authoritative assignment request, never reconstructs a contract from `students.fee_plan_id`, ignores stale responses from a previously opened student, and changes to a profile-only fail-closed state after HTTP, JSON, or unexpected-empty failures.
- **Area:** Edit Student and invoice adjustment
- **Observed behavior:** The interface permits package changes around students with issued invoices, but the contract/invoice impact is not consistently explained or reconciled.
- **Risk:** Staff expect historical invoices to change, or unintentionally create a second financial obligation.
- **Required correction:** Provide explicit actions: change future schedule, replace unbilled contract, or create an audited adjustment. Never rewrite paid history.
- **Implemented correction:** Edit Student now states that package changes affect future billing only. Contracts without invoice history can be replaced normally; once any invoice exists, package add/remove/replacement and discount-policy replacement fail closed. Only the existing assignment's next installment/deferred terms can change, an arrangement note is mandatory, contract amounts and assignment identity remain immutable, and already issued invoices/payments are untouched. The error directs staff to the controlled finance-adjustment workflow when a historical obligation must be corrected.
- **Verification:** The database-backed `tests/test_provisional_admission_service.php` verifies that an authorized future schedule edit changes only the next billable due date, preserves the immutable first due date and selected discount policy, requires arrangement terms, and rejects overlap with an already issued billing period. `tests/test_student_fee_contract_authorization.php` verifies the fail-closed financial mutation guards.
- **Regression evidence:** `student_management/assets/js/students.js:1252-1284` clears the package container, then uses `defaultPlanId` after an empty response or network failure. That fallback has no assignment ID, immutable pricing snapshot, discount policy, next installment number, next due date, or arrangement state. The Update button is not held disabled while the fetch is pending.
- **Required correction:** Financial editing must fail closed. Disable submission until the authoritative contract request completes; never construct an editable financial contract from `students.fee_plan_id`. Post an explicit financial-change intent plus assignment/version identity only after a successful fetch. A profile-only save must omit financial fields and preserve the server contract unchanged.
- **Required verification:** Browser and service tests must cover failed JSON, HTTP 403/500, empty-but-unexpected results, and submission before fetch completion. In every case, personal details may be saved only through a profile-only path and the fee assignments/invoices must remain byte-for-byte unchanged.
- **Implemented correction:** The client disables submission and all financial mutation controls while the contract loads. A valid authoritative array enables financial editing according to permission. A failed/invalid response clears and disables all named finance fields, displays an explicit preservation warning, and permits only non-financial profile submission. A missing authoritative assignment while a legacy primary plan exists is treated as an error rather than synthesized locally.
- **Verification evidence:** `node --check student_management/assets/js/students.js` passes. `tests/test_student_fee_contract_authorization.php` verifies removal of the legacy fallback plus loading/failure guards. `tests/test_student_update_technology_scope.php` confirms profile-side financial authorization remains fail-closed. The updated database-backed `tests/test_student_multiple_fee_plans.php` also passes under gradual issuance rules.

### ADM-033 — Plan-level concession policies are applied to every student on the package

- **Status (2026-10-09): Resolved and verified.** Active catalogue policies no longer auto-discount package invoices. Create Student, Edit Student, and provisional admission now submit an explicit policy on the session-bound package assignment; the selected terms are snapshotted with the contract.

- **Area:** Fee Management policies and package contract pricing
- **Observed behavior:** Contract pricing automatically loads the single active concession policy for a fee plan. The assignment does not select a policy, so enabling a 5%, 10%, or 15% policy on a shared tuition package would discount every student assigned to that package.
- **Risk:** A policy intended for one eligible student can silently reduce the liabilities of an entire cohort.
- **Primary references:** `includes/FeeConcessionService.php`, `includes/StudentFeePlanService.php`, `fee_concession_policies`
- **Required correction:** Treat policies as reusable choices and store the explicitly selected policy plus an immutable pricing snapshot on the student's session-bound assignment. No policy may apply merely because it is active for a package.

### ADM-034 — The concession-policy model cannot represent multiple selectable rates or discount scope

- **Status (2026-10-09): Resolved and verified.** The checked-in schema and idempotent `m192_concession_policy_catalogue.php` migration now reproduce the live multi-policy catalogue: independent policy identity, package/tuition scope, lump-sum eligibility, academic year, session, and effective dates. The service creates and updates by policy ID, rejects only duplicate names on the same package, and snapshots remain untouched. Fee Management exposes every eligibility field and can configure scholarship packages rather than filtering them out.

- **Area:** Fee Management and admission pricing
- **Observed behavior:** The database permits only one concession policy per institution/package and records only fixed/percent value and a reason. It cannot express multiple selectable 5%, 10%, and 15% policies, tuition-only scope, first-year applicability, lump-sum eligibility, or effective session/date rules.
- **Risk:** Implementing the requested discounts through the current model would either overwrite another policy or apply the percentage to the wrong amount.
- **Required correction:** Make policy identity independent from package identity, add explicit scope/eligibility/effective-period fields, and preserve the selected policy/rate/scope/amount as a contract and invoice snapshot.
- **Regression evidence:** `includes/FeeConcessionService.php:144-150` rejects a second policy for a plan, `203-209` uses an upsert keyed by plan, and `378-385` returns only one active policy with `LIMIT 1`. `includes/migrations/list/m067_fee_concession_policies.php:19` creates `UNIQUE (institution_id, fee_plan_id)`.
- **Required correction guide:** Add one forward, idempotent migration that drops the plan-only unique key and creates policy/session/effective-period indexes and foreign keys. Update create/edit/delete/read APIs to operate by policy ID and return all eligible policies. Do not mutate existing assignment/invoice snapshots when a catalogue policy changes. The release/fresh-install path must run the same migration rather than depending on a manually altered local database.
- **Required verification:** Run migration tests from both the old one-policy schema and a clean install; create concurrent 5%, 10%, and 15% tuition policies for one plan/session; assign each to different students; edit/archive one policy; prove existing contracts and invoices retain their original snapshots.
- **Verification evidence:** The migration runner applied `m192_concession_policy_catalogue` to the live database and a direct schema check confirmed all six scope columns plus the independent policy identity index. PHP/JavaScript lint passes. `tests/test_fee_concession_service_extraction.php` passes **202/202**, including creation of a second policy on the same package, persistence of tuition/lump-sum/year/effective-period scope, tenant isolation, independent removal, and façade parity. `tests/test_plan_short_code_and_deduplication.php` passes **19/19**, proving two selectable policies remain attached to one deduplicated scholarship package option.

## Newly Verified Active Issues (09 October 2026)

### ADM-035 — Edit Student performs active placement changes outside the lifecycle workflow

- **Status:** Resolved and verified on 09 Oct 2026. Generic Edit Student now compares every posted session, technology, class, section, shift, and roll value with the authoritative active admission and rejects any change before a transaction begins, directing staff to Admission Lifecycle. Profile-only edits remain available. Pending provisional placement correction remains supported before final confirmation. The modal visibly locks lifecycle-owned fields for active admissions and submits immutable shadow values so ordinary profile saves remain valid.
- **Area:** Edit Student, placement, capacity, roll-number ownership
- **Code evidence:** `includes/StudentService.php:1112-1140` validates a changed placement, then `1286-1296` directly overwrites the student master. Roll regeneration/history at `1066-1074` and `1351-1370` is limited to provisional `pending_confirmation` records. Active students can therefore change session/program/class/section/shift without the transfer/promotion/readmission lifecycle semantics that own capacity release, new capacity reservation, roll allocation, and history.
- **Risk:** The old seat/roll can remain logically occupied, the active admission can be rewritten rather than historically closed, and invoices/contracts can remain attached to the wrong admission identity.
- **Required correction guide:** Remove active placement mutation from generic profile editing. Route transfer, promotion, class/section movement, and readmission through one `AdmissionPlacementChangeService` that locks the student, current admission, destination capacity, roll sequence, and affected fee contract. It must close or supersede the source admission according to the selected lifecycle action, create/update the destination admission, allocate/release capacity, generate roll history, and write one audit event in a single transaction. Generic Edit Student may retain personal/contact edits only.
- **Required verification:** Test active, pending-payment, and pending-confirmation records separately; same-section edit, section change, technology transfer, session promotion, direct-second-year entry, full destination capacity, duplicate roll, and forced-write rollback. Assert one current admission, correct seat counts, immutable history, and correct session-bound contracts after every result.
- **Verification evidence:** `tests/test_active_student_placement_guard.php` passes against an isolated active admission: a profile-only edit succeeds; forged session, technology, class/section, shift, and roll changes all fail closed; and the student master remains unchanged. It also checks the lifecycle notice and locked-field/shadow-value UI contract. `tests/test_student_update_technology_scope.php` passes, and the full provisional admission suite remains green at **113/113**, proving pending detail completion and pre-confirmation behavior were preserved. Existing lifecycle transfer/promotion/readmission suites continue to own and verify the destination-capacity, roll-history, and session-contract semantics rather than duplicating them in Edit Student.

### ADM-036 — Invalid provisional concession input silently becomes `None`

- **Status:** Resolved and verified on 09 Oct 2026. Unsupported concession values are now rejected explicitly instead of being converted to `None`; the failed request leaves the paid admission-form voucher reusable and creates no admission.
- **Area:** Reserve Seat & Generate Fee Challans
- **Code evidence:** `includes/ProvisionalAdmissionService.php:34-50` accepts a posted concession string but changes every unsupported value to `None` instead of rejecting the request.
- **Risk:** A stale UI, typo, forged request, or newly configured policy can create a full-fee admission while staff believe a concession was requested.
- **Required correction guide:** Replace normalization-to-`None` with strict validation. Resolve a submitted concession/policy by tenant-scoped identifier through the same policy catalogue used by the modal; accept an explicit no-concession value only when it was actually posted. Return a structured field error for unknown, inactive, wrong-session, or ineligible policy values. Preserve the selected policy ID and immutable snapshot on the admission/assignment.
- **Required verification:** Test valid no-concession, QF/HF/FF, expired/inactive policy, cross-tenant policy, missing field, and forged string. Every invalid case must roll back the student, admission, packages, invoices, seat reservation, and concession request.
- **Implemented correction:** `ProvisionalAdmissionService::createAdmission()` now fails closed with `Select a valid concession policy.` whenever the posted concession value is outside the supported catalogue. It no longer silently substitutes a full-fee policy.
- **Verification evidence:** `tests/test_provisional_admission_service.php` creates and pays a dedicated form voucher, submits a forged concession value, and verifies the request is rejected, no admission is created, and the voucher remains in `form_paid` state. The full suite passes **101/101**.

### ADM-037 — Scholarship/monthly packages are excluded by hard-coded plan-type rules

- **Status:** Resolved and verified on 09 Oct 2026. All admission and finance catalogue exclusions for `scholarship` packages were removed. `StudentFeePlanService::getEligiblePlansForAdmissionContext()` is now the canonical tenant/session/department/technology/class catalogue used by provisional admission, Edit Student, and the server assignment allowlist; the retired direct Create Student route redirects to this provisional workflow. Fee Management exposes all configured plan types, including scholarship/monthly plans. Program-specific packages supersede generic packages only within the same financial plan type, so a tuition override cannot hide an admission package. Active QF/HF/FF policies are returned with the eligible package under the same session/year/effective-date rules.
- **Area:** QF/HF/FF packages, admission package catalogue, concession administration
- **Code evidence:** `includes/StudentService.php:3846-3867` excludes every `plan_type = 'scholarship'` package from student assignment. `includes/FeeConcessionService.php:122-129` also rejects scholarship plans for policy management. The database/tests already recognize `monthly` and `scholarship` plan types, so business eligibility is being inferred from a legacy type exclusion rather than explicit financial purpose and policy scope.
- **Risk:** Valid quarter-, half-, or full-freeship packages can disappear from the admission/edit flows or be impossible to configure consistently; staff may substitute the wrong regular plan and create an incorrect liability.
- **Required correction guide:** Stop using plan-name/type exclusions as entitlement rules. Use explicit, constrained fields such as `financial_purpose`, `assignment_role`, `discount_scope`, and `allowed_billing_modes`; map existing QF/HF/FF/monthly records in a reviewed migration. One shared eligibility query must feed Create Student, provisional admission, Edit Student, and Fee Management.
- **Required verification:** For each plan type and QF/HF/FF policy, test catalogue visibility, server acceptance, contract pricing, first invoice, scheduled billing, admission gate, and reporting. Include cross-session and cross-program rejection and a fresh-install schema test.
- **Verification evidence:** `tests/test_fee_plan_eligibility_catalogue.php` passes against an isolated tenant and proves admission, technology tuition, monthly, and scholarship visibility; QF/HF/FF policy visibility; technology override precedence; inactive, cross-session, and cross-program exclusion; identical server acceptance/rejection; and fresh-install schema support. `tests/test_provisional_admission_service.php` passes **113/113**, `tests/test_student_fee_contract_authorization.php` passes, and `tests/test_student_multiple_fee_plans.php` passes **50/50** through initial and scheduled billing.

### ADM-038 — Edit Student exposes packages outside the selected session/program/class

- **Status:** Resolved and verified on 09 Oct 2026. Edit Student no longer embeds or renders the institution-wide plan catalogue. Its authorized AJAX request now returns the current assignment contract plus a catalogue constrained by the authoritative admission's tenant, session, department, technology, and class. Technology-specific plans supersede generic plans of the same configured type, matching server validation. Existing contract plans remain visible as current-only options if later archived or re-scoped, but cannot be selected for a new row. Discount policies are also filtered by admission session and academic year.
- **Area:** Package selector and server-side assignment validation
- **Code evidence:** `includes/StudentService.php:3849-3867` loads every active non-scholarship plan for the institution; the query returns session, department, technology, and class metadata but does not filter it. `student_management/views/students/modals/edit_student_modal.php:402` publishes the entire result to JavaScript, and `student_management/assets/js/students.js:1084-1097` renders all entries.
- **Risk:** Staff can select a package from another session, department, technology, or class. Even when the service later rejects it, the modal is misleading; any validation gap creates a cross-program financial contract.
- **Required correction guide:** Add a single server-side `getEligiblePlansForAdmission(admission_id)` catalogue that scopes institution, admission session, technology/department, academic class/year, activity/effective dates, and purpose. Fetch it only after the target admission is authorized. Keep `validateAssignments()` authoritative and return field-specific rejection rather than silently substituting a plan.
- **Required verification:** Matrix-test 2024–25, 2025–26, and 2026–27; shared/global plans; department plans; technology plans; class/year plans; inactive plans; and a forged out-of-scope plan ID. The UI list and server allowlist must be identical.
- **Verification evidence:** PHP and JavaScript syntax checks pass. `tests/test_student_fee_contract_authorization.php` verifies the modal starts with an empty catalogue, the endpoint uses the scoped service, all four academic scope predicates are present, and the client no longer reads `window.allFeePlansData`; it passes. `tests/test_student_update_technology_scope.php` continues to pass its direct restricted-program access test. A read-only live database check against a student with two active assignments confirmed both current assignments were preserved while only six eligible/current packages were returned, with no session, department, technology, or class leakage.

### ADM-039 — Legacy tests still require eager creation of all eight installments

- **Status:** Resolved and verified on 09 Oct 2026. The database-backed suite now requires only the currently due tuition installment at admission, advances the assignment schedule through one audited monthly run, proves same-month retry idempotency, and verifies only installments 1 and 2 exist with the expected conserved subtotal. It also verifies invoice-backed contracts cannot be silently replaced and that only current challans enter the bundled-notification path.
- **Area:** Automated regression suite
- **Code evidence:** `tests/test_student_multiple_fee_plans.php:11`, `255-270`, and `499-504` explicitly require eight installment invoices (nine invoices including admission). The current product rule is gradual monthly issuance from one assignment contract, so these assertions validate behavior that the application is being changed to prevent.
- **Risk:** A regression can pass because the test expects the defect, while a correct gradual-billing implementation appears broken. Static string assertions elsewhere cannot prove transaction, authorization, or ledger behavior.
- **Required correction guide:** Replace the eager-eight expectations with database-backed lifecycle tests: assignment creation issues only the amount due now; each scheduled run issues one idempotent next obligation; reruns do not duplicate; final installment caps to remaining contract balance; historical payments and invoice snapshots are unchanged. Keep legacy-import display tests separate from active billing tests.
- **Required verification:** Run the updated suite against isolated databases for one-time, installments, deferred promise, concessions, payment discount, partial payment, schedule edit, concurrent scheduler runs, and final rounding. Prohibit tests that pass only by searching source text for an implementation string.
- **Verification evidence:** `tests/test_student_multiple_fee_plans.php` passes **53/53** against isolated tenant fixtures. Its scheduled issuance uses a real tenant-bound admin actor, enforces the preview fingerprint, rejects a stale retry, and exercises the audit event and financial transaction together. `tests/test_provisional_admission_service.php` separately covers deferred promises, payment discounts, schedule changes, immutable contract terms, and invalid overlap rejection.

### ADM-040 — Opening the Students page can expire admissions and cancel financial records

- **Status:** Resolved and verified on 09 Oct 2026. Read-only Students and Admission Intake page loads no longer call the expiry service. Expiry now runs only from explicit admission creation or the dedicated, globally locked CLI worker included in the worker installer on a five-minute schedule. The existing isolated provisional-admission suite passes 97/97 after the change.
- **Area:** Admission Students page, reservation expiry
- **Code evidence:** `student_management/students.php:111-115` calls `ProvisionalAdmissionService::expireStaleReservations()` during ordinary page setup, before the AJAX/POST routing at `120`. `includes/ProvisionalAdmissionService.php:414-561` performs multi-table financial/admission mutations and audit writes.
- **Risk:** A GET/page refresh, read-only AJAX fetch, crawler, or unauthorized-but-page-capable request can expire seats and mutate invoices, assignments, admissions, students, and vouchers. Read activity is not a reliable scheduler and can cause timing-dependent accounting changes.
- **Required correction guide:** Remove expiry from the page controller. Run it through a dedicated CLI/scheduled worker (or an explicitly authorized, CSRF-protected admin POST for manual execution) with an institution-scoped advisory lock, idempotent selection, per-record transaction, durable run/result log, and manual-review reporting for any payment activity.
- **Required verification:** Assert that GET and every `action_fetch` request produces zero database writes. Worker tests must cover unpaid expiry, partial/paid/manual-review preservation, concurrent workers, rerun idempotency, failure rollback, and exact audit/run summaries.
- **Implemented correction:** Removed the implicit calls from `student_management/students.php` and `student_management/admission_form_vouchers.php`; added `tools/run_provisional_expiry_worker.php` with a MySQL advisory lock and per-institution processing; registered it in `tools/install_queue_workers.sh`; and changed the history description so it no longer falsely claims a page access caused the expiry.
- **Verification evidence:** PHP lint passed for both controllers, `includes/ProvisionalAdmissionService.php`, and the new worker. No page controller contains `expireStaleReservations()`. `tests/test_provisional_admission_service.php` passed all 97 checks, including paid/manual-review preservation, unpaid expiry, synchronized lifecycle state, invoice cancellation, assignment expiry, capacity release, and reporting.

### ADM-041 — Edit Student drops the selected payment-discount policy

- **Status:** Resolved and verified on 09 Oct 2026. Edit Student now carries the assignment-bound policy ID and displays its immutable snapshot; profile-only/fetch-failure saves omit finance entirely. An already-bound policy remains valid for that contract after catalogue archival but cannot be newly selected.
- **Area:** Existing discounted fee contracts
- **Code evidence:** `includes/StudentFeePlanService.php:824-876` returns `discount_policy_id`, and `930-934` treats a changed/missing ID as a forbidden policy replacement when invoice history exists. `student_management/assets/js/students.js:1040-1061` and `1072-1164` neither render nor post `discount_policy_id` or its immutable snapshot.
- **Risk:** Saving unrelated details can reject invoice-backed students; for no-history assignments, the reconstructed contract can lose the selected 5%, 10%, or 15% policy and revert toward full fee.
- **Required correction guide:** Render the applied policy as an immutable label and post a hidden assignment-bound policy ID/version only when the authoritative contract loaded successfully. On ordinary profile edits, the service must preserve omitted immutable financial fields rather than interpret omission as removal. Policy changes require `fee_plan_configure`, explicit intent, recalculation preview, reason, audit, and the existing invoice-history rules.
- **Required verification:** Test profile-only edits and approved financial edits for 5%, 10%, and 15% contracts, both before and after invoice issuance. Assert assignment snapshot, invoice discount, gross/net balance, and policy identity remain unchanged unless the controlled workflow succeeds.
- **Implemented correction:** The authoritative assignment response now renders a hidden `discount_policy_id` beside a read-only snapshot label and reindexes it with its package row. `StudentFeePlanService` loads existing contract policies before validation and allows an inactive policy only when that exact tenant-owned policy is already bound to the assignment. New selections still require an active policy; invoice-history replacement remains prohibited.
- **Verification evidence:** PHP and JavaScript syntax checks pass. `tests/test_student_fee_contract_authorization.php` verifies the client/server preservation controls. `tests/test_provisional_admission_service.php` binds a 10% policy to an invoice-backed contract, archives the catalogue policy, performs the cross-session profile/contract round trip, and proves the same policy ID remains attached. The full suite passes **109/109**.

### ADM-042 — Payment can race with a pending concession decision

- **Status:** Resolved and verified on 09 Oct 2026. Payment collection, bulk collection, concession request creation, and concession decisions now serialize on the same admission scope before locking pending requests and invoices.
- **Area:** Fee collection and concession approval
- **Code evidence:** `includes/FeePaymentService.php:40-149` locks and pays the invoice but does not check for a pending concession request on the invoice's student/session/admission. Later, `includes/FeeExemptionService.php:1051-1055` rejects approval when a targeted invoice has payment activity.
- **Risk:** A cashier can accept payment while an approver is reviewing the concession; the payment commits and the concession subsequently fails, creating a customer dispute and inconsistent staff expectations.
- **Required correction guide:** Add one shared financial-obligation gate inside the payment transaction. After locking the invoice, lock/check the matching admission and pending concession request. Either block collection until the request is decided, or require an authorized explicit withdrawal/rejection before payment. Concession approval must lock the same records in the same order to prevent a race/deadlock cycle.
- **Required verification:** Run two-connection concurrency tests for payment-first and approval-first interleavings, plus bulk payment. Exactly one valid outcome may commit; the loser must receive a clear domain error with no partial invoice/item/daybook/outbox writes.
- **Implemented correction:** `FeePaymentService` now pre-resolves the tenant-owned invoice scope, locks all matching admissions, locks/checks pending concessions, and only then locks and pays the invoice. `FeeInvoiceService::bulkMarkPaid()` applies that same guard in deterministic student/session order. `FeeExemptionService::request()` locks the admission and targeted invoices and rejects relevant payment activity before inserting a request; its decision path now locks admission, request, then invoices in the same order. Tuition-only concessions still permit a separately paid admission invoice.
- **Verification evidence:** PHP syntax checks pass. `tests/test_fee_exemption_workflow.php` verifies single and bulk payment rejection, unchanged invoice/payment state, request rejection after targeted payment activity, tuition-only behavior, successful approval, and a second-connection payment timing out behind the admission decision lock with zero writes. The complete workflow passes. `tests/test_finance_payment_flow.php` also passes, including atomic forced-payment failure and terminal-status protections.

### ADM-043 — Payment discount and approval-based concession can be stacked unintentionally

- **Status:** Resolved and verified on 09 Oct 2026. Approval-based concessions and payment-discount policies are now mutually exclusive in the provisional modal and at every server authority boundary.
- **Area:** Provisional admission pricing and concession approval
- **Code evidence:** `student_management/assets/js/provisional_admission.js:206-319` independently calculates the admission concession while package payment-discount policies remain selectable. `includes/StudentFeePlanService.php:524-554` snapshots a payment-discount policy, while `includes/FeeExemptionService.php:1081-1097` later overwrites contract discount/net from the approval rate without reconciling the earlier policy identity/snapshot.
- **Risk:** The UI can promise one net amount, the assignment can retain a different discount-policy identity, and approval can replace or double-interpret the financial benefit.
- **Required correction guide:** Define and encode one business rule. The safe default is mutual exclusivity: selecting an approval-based concession disables/removes payment discount and vice versa, and the server rejects forged combinations before any write. If management later permits stacking, add explicit ordered components and a calculation ledger; never overload one `contract_discount_amount` with two unexplained authorities.
- **Required verification:** Test every concession against no discount and 5/10/15% policies through both UI and forged POST. Verify preview, assignment snapshot, invoice items/header, admission gate, reports, and approval all produce the same net amount and authority trail.
- **Implemented correction:** The provisional modal now clears and disables the tuition payment-discount selector whenever an approval concession is selected, and selecting a payment discount resets the concession to `None`. `ProvisionalAdmissionService` rejects forged combinations before opening a transaction or touching the paid voucher. `FeeExemptionService` locks and rejects targeted contracts carrying a payment-discount policy both when a request is opened and again when approval is committed, preventing a policy from being attached during the approval window.
- **Verification evidence:** PHP syntax checks pass. `tests/test_provisional_admission_service.php` passes **113/113**, including forged stacked POST rejection, reusable voucher state, and modal mutual-exclusion controls. `tests/test_fee_exemption_workflow.php` passes completely, including request-time rejection, approval-time recheck, and transaction rollback leaving the concession pending and financial records unchanged.

### ADM-044 — The admission update inside Edit Student can fail silently or hit the wrong admission

- **Status:** Resolved and verified on 09 Oct 2026. Edit Student now resolves the exact current admission, rejects a posted historical/foreign admission ID, locks the target row inside the transaction, updates by `(id, institution_id, student_id)`, and treats prepare/execute/target-loss failures as transaction failures.
- **Area:** Student/admission atomic update
- **Code evidence:** `includes/StudentService.php:1337-1349` prepares and executes the `student_admissions` update only if preparation succeeds, does not check `execute()` or affected rows, and targets the latest status-matching row by student rather than the verified posted admission ID.
- **Risk:** The student master can commit with new placement/form/remarks while the admission remains stale, or a different current-looking admission can be updated.
- **Required correction guide:** Resolve and lock the exact tenant/student/admission record before mutation. Make prepare/execute failures fatal, bind `WHERE id = ? AND institution_id = ? AND student_id = ?`, and treat zero affected rows using an explicit unchanged-row comparison rather than silent success. Keep student, admission, roll history, contract changes, and audit in one transaction.
- **Required verification:** Inject prepare/execute failures; test wrong/historical admission ID, two admissions, unchanged values, and concurrent lifecycle transition. No partial student/admission/contract state may commit.
- **Implemented correction:** `StudentService::updateStudent()` now checks current-admission lookup failures, carries one verified admission ID into the transaction, locks that record before student mutation, removes the “latest matching row” update, verifies execution/target presence, and uses the same locked admission ID for roll history.
- **Verification evidence:** PHP syntax checks pass. `tests/test_provisional_admission_service.php` now includes a forged non-current admission ID and a database trigger that forces the exact admission update to fail; the service rejects the former and rolls the student update back for the latter. The full suite passes **99/99**. `tests/test_student_update_technology_scope.php` also remains green.

### ADM-045 — Historical-session fee edits are executed with the operator's active session

- **Status:** Resolved and verified on 09 Oct 2026. Edit Student now carries the selected student's verified session and exact current admission ID into the fee-contract mutation; the operator's active session is no longer used as contract ownership.
- **Area:** Edit Student across academic sessions
- **Code evidence:** `includes/StudentService.php:1159-1170` constructs and validates `StudentFeePlanService` using the selected student's `$studentSessionId`, but `1317-1323` calls `updateStudentAssignments()` with `$this->activeSessionId`. Contract admission resolution is session-bound, so the same request can validate against one session and mutate/lookup another.
- **Risk:** An older-session student's package edit can fail unpredictably or target the wrong admission/assignment context, especially when staff are operating in the current session.
- **Required correction guide:** Carry one immutable, verified `(institution_id, student_id, admission_id, session_id)` context object from authorization through validation and mutation. Pass `$studentSessionId` and the locked admission ID to the fee service; never re-read operator session state inside the contract transaction. Reconcile students that lack a matching non-cancelled admission before enabling historical edits.
- **Required verification:** Test operators in 2026–27 editing authorized students/admissions in 2024–25, 2025–26, and 2026–27; include multiple admissions, missing admission link, cancelled admission, and forged session/admission IDs. Only the selected admission's contract may change.
- **Implemented correction:** `StudentService::updateStudent()` now passes `$studentSessionId` and `$targetAdmissionId` to `StudentFeePlanService::updateStudentAssignments()`. The fee service verifies the exact tenant/student/session/admission tuple instead of resolving whichever admission happens to look current in the operator session.
- **Verification evidence:** PHP syntax checks pass. `tests/test_provisional_admission_service.php` creates a second operator session, runs the fee-contract update against the student's original session and exact admission, verifies success, and confirms no assignment is created in the operator session. The complete suite passes **104/104**.

### ADM-046 — Student financial AJAX endpoints do not enforce target-student program scope

- **Status:** Resolved and verified on 09 Oct 2026. Student-specific AJAX reads now require CSRF and a tenant/current-admission/program authorization check before using a supplied student ID.
- **Area:** `student_fee_plans`, fee ledger, and email availability AJAX
- **Code evidence:** `student_management/students.php:135-160` checks feature permissions but passes any posted student ID to the service. `includes/StudentService.php:1747-1750` fetches assignments by tenant/student only and receives no allowed-technology scope. The email availability action also accepts an arbitrary student ID as the duplicate-check exclusion.
- **Risk:** A restricted staff member who knows another student ID can inspect finance data outside their assigned technology or manipulate email-availability results.
- **Required correction guide:** Centralize `assertStudentAccess(student_id, allowed_technology_ids, operation)` and call it before every student-specific endpoint. Apply tenant, current admission, technology/department, and operation permission together. The email endpoint must return a generic availability result and may exclude the current student only after proving access to that student. Enforce CSRF on authenticated POST fetches.
- **Required verification:** Test teacher/HOD access within and outside assigned technologies, multiple allowed technologies, guessed IDs, cross-tenant IDs, historical admissions, and direct service calls. Responses must not reveal whether an unauthorized student or contact value exists.
- **Implemented correction:** `StudentService::assertStudentAccess()` resolves the tenant-owned student against the current active/pending admission technology and fails closed for restricted users with no matching assigned program. Fee-plan retrieval enforces the guard inside the service; ledger and email AJAX routes enforce it before their service calls. Email duplicate responses are generic, and every `action_fetch` request now requires CSRF; the previously missing email and roll-preview tokens are posted by the UI.
- **Verification evidence:** PHP syntax checks pass. `tests/test_student_update_technology_scope.php` passes with allowed, denied, missing-scope, and direct fee-plan service cases, plus controller/JavaScript CSRF and endpoint-guard assertions. Existing unrestricted service signatures remain backward compatible.

### ADM-047 — Edit Student does not reuse create-time identity validation

- **Status:** Resolved and verified on 09 Oct 2026. Create, Edit Student, provisional detail completion, and CSV import now use one canonical identity validator for nonempty identity/contact values; admission readiness remains the authoritative requirement gate for progressively completed provisional profiles.
- **Area:** CNIC/B-Form, father CNIC, date of birth, required identity fields
- **Code evidence:** `includes/StudentService.php:964-1005` normalizes update input but validates only roll, name, lengths, and gender. The stricter create path validates CNIC/father CNIC/date-of-birth, while the Edit Student modal visually marks identity fields as required without making server validation equivalent. Admission readiness checks primarily test presence, not canonical validity.
- **Risk:** An edit can save malformed CNICs, impossible/future dates, or other nonempty invalid identity values that later break exports, duplicate detection, portal identity, and admission confirmation.
- **Required correction guide:** Extract one canonical identity validator used by create, update, provisional-completion, CSV/import, and readiness. Normalize before uniqueness checks; validate CNIC/B-Form structure, father CNIC, DOB format/range, required contact fields, and field lengths server-side. Return structured per-field errors; HTML `required` is only a usability mirror.
- **Required verification:** Cover malformed/short CNIC, duplicate canonical CNIC, future/invalid DOB, missing required value, Unicode/control characters, optional legacy exceptions, and unchanged historical records. Failed edits must not write any student/admission data.
- **Implemented correction:** `StudentService::validateIdentityFields()` now canonicalizes student/father CNICs and phone numbers, validates 13-digit identity values, realistic DOB, guardian text, and contact lengths, and performs tenant-scoped duplicate CNIC detection on canonical digits. Add, Edit Student/provisional completion, and CSV import call the same validator and receive structured field errors. Empty legacy/provisional values remain editable until completion; the existing admission-readiness gate still blocks confirmation until required fields are present.
- **Verification evidence:** PHP syntax checks pass. `tests/test_student_update_technology_scope.php` passes malformed CNIC, future DOB, malformed phone, canonical duplicate CNIC, access-scope, and no-write checks. `tests/test_student_create_route_and_service.php` passes **115/115**, covering create, provisional readiness/confirmation, academic edit preservation, and CSV import. `tests/test_provisional_admission_service.php` remains green at **113/113** after the shared update path change.

### ADM-048 — Edit Student confuses immutable first due date with the next billable due date

- **Status:** Resolved and verified on 09 Oct 2026. Existing schedules now display and submit `next_due_date` separately while retaining `first_due_date` as immutable contract history. The service rejects a next date that is not later than every already issued charge.
- **Area:** Installment/deferred schedule editing
- **Code evidence:** `student_management/assets/js/students.js:1082` loads `first_due_date` (or start date) and `1145-1149` labels/posts it as “First Due Date.” For a contract with invoice history, `includes/StudentFeePlanService.php:981-1005` uses that posted `first_due_date` as `$nextDue`, even though the assignment already stores a separate `next_due_date` returned at `1028-1037`.
- **Risk:** Editing future terms after one or more charges can reset the next billing date to the original/past first due date, making the scheduler issue an immediate or incorrectly dated challan.
- **Required correction guide:** Keep `start_date`/`first_due_date` immutable contract history. Expose a separate `next_due_date` control only for authorized future-schedule changes, prefilled from the assignment's current next due date. Validate it against the last issued billing period/due date and current contract state; record old/new value and reason in an arrangement audit log.
- **Required verification:** Test zero-history, one-issued, several-issued, overdue, fully billed, deferred, and rescheduled contracts. A schedule edit must never alter the original first due date or create a duplicate billing period, and concurrent scheduler/edit attempts must be serialized.
- **Implemented correction:** Assignment normalization/validation and canonical comparison now carry `next_due_date` explicitly. The Edit Student row labels an issued schedule as “Next Due Date,” posts its original first date in an immutable hidden field, and posts the editable date under `next_due_date`. Invoice-backed updates use only that next date and compare it against the maximum direct or item-linked issued due date before changing the schedule.
- **Verification evidence:** PHP and JavaScript syntax checks pass. `tests/test_provisional_admission_service.php` verifies a future reschedule succeeds, the stored first due date remains unchanged, only the next due date changes, and an overlapping issued date is rejected. The full suite passes **108/108**.

### ADM-049 — Admission defaults use the server timezone instead of the institution timezone

- **Status:** Resolved and verified on 12 Oct 2026.
- **Area:** Student creation/import and first fee due date defaults
- **Risk:** Near midnight, an institution in Asia/Karachi can receive the previous or next calendar date when PHP runs in another server timezone. That can shift enrollment dates, first due dates, billing eligibility, and reports.
- **Implemented correction:** `StudentService` and `StudentFeePlanService` now derive default business dates from their institution timezone objects. Admission tests use an explicit Asia/Karachi business date rather than the process timezone.
- **Verification evidence:** Student creation, provisional admission, multiple fee-plan, roll-number/lateral-entry, reporting, and lifecycle suites pass with explicit institution-timezone fixtures.

### ADM-050 — Canonical audit validation blocks valid admission lifecycle transitions

- **Status:** Resolved and verified on 12 Oct 2026.
- **Area:** Freeze, resume, cancel, reinstate, dropout, rejoin, readmit, and complete
- **Risk:** The lifecycle service emitted unregistered action codes and the unregistered target type `student_admission`. The fail-closed audit service therefore rejected the audit write and rolled back otherwise valid lifecycle operations.
- **Implemented correction:** Lifecycle events now use the registered `admission` target and canonical action codes. `ADMISSION_READMITTED` and `ADMISSION_COMPLETED` were added to the audit registry with admin/staff actor controls and critical retention.
- **Verification evidence:** The isolated lifecycle matrix passes **14/14 transitions**, **10/10 regression checks**, **30/30 RBAC/security checks**, and **22/22 tenant-isolation checks**. Capacity and roll-number/lateral-entry suites also pass.

### ADM-051 — Secure admission email retries corrupt a valid skipped result into a failure

- **Status:** Resolved and verified on 12 Oct 2026.
- **Area:** Admission confirmation/setup email retry
- **Risk:** When secure mail is intentionally disabled, staging correctly returns `skipped`, but the sync dispatcher queried a nonexistent queue row and replaced that result with `failed`. Operators received a false delivery error and retry behavior became misleading.
- **Implemented correction:** `MailService::dispatchStagedResult()` now dispatches only a genuinely queued result and preserves terminal staged results such as skipped, simulated, suppressed, and failed.
- **Verification evidence:** PHP lint passes and `tests/test_admission_email_delivery.php` passes, including disabled secure retry, token preservation, no phantom queue row, queue isolation, and retry lifecycle behavior.

### ADM-052 — Unpaid lifecycle transfers reserve destination rolls indefinitely

- **Status:** Resolved and verified on 18 Oct 2026.
- **Area:** Shift/COT transfer vouchers and destination-roll reservation lifecycle
- **Risk:** An unpaid or overdue transfer remains `pending_payment`, so its destination roll stays reserved forever unless staff manually cancels the request.
- **Implemented correction:** Finance Due Periods now includes an institution-scoped transfer reservation expiry (0–365 overdue days; `0` disables it). The existing admission maintenance worker automatically cancels only fully unpaid shift/COT vouchers after the threshold, preserves the cancelled voucher and audit/history records, and releases the destination roll. Partial payments are never auto-cancelled.
- **Verification evidence:** The finance due-date suite verifies persistence, validation, UI ownership, and worker wiring. The lifecycle transfer suite verifies threshold enforcement, automatic cancellation, record preservation, and destination-roll reuse.

## Existing Data Integrity Findings

A read-only reconciliation audit was run against the configured local ScholarAIMS installation. No database records were modified.

| Finding | Result |
| :--- | :--- |
| Total invoices inspected | **64,482** |
| Standalone invoices containing fee-package line items | **300 invoices**, totaling **Rs. 8,815,850** |
| Invoice discount vs. item discount mismatches | **54 invoices**, totaling **Rs. 954,800** |
| Active package assignment vs. invoice composition mismatches | **8 assignments**, totaling **Rs. 159,800** |
| Header paid total vs. captured payment reconciliation | Passed |

### FoxPro Admission Discount Evidence (2024–2026)

A second read-only audit inspected `addmition.dbf` for explicit percentage discounts in admission remarks and matched them to ScholarAIMS by roll number plus student/father identity.

| Finding | Result |
| :--- | :--- |
| Explicit percentage-discount source records | **26** |
| Source cohort/rate | **All 26 are 2026 admissions at 10%** |
| Matched ScholarAIMS students | **22**, with **0 identity mismatches** |
| Source students not yet present in ScholarAIMS | **4** |
| Correct assignment gross/discount/net snapshot | **20 of 22 matched students** |
| Incorrect full-fee contract producing a false balance | **2 students:** Muhammad Ahmed (`26-CIT-32`) and Marij Kashif (`26-SWT-53`) |
| Explicit qualifying discount remarks in 2024 or 2025 | **0 found under the same evidence rule** |

The source evidence shows that this 10% concession is calculated against tuition, not the whole package: a regular Rs. 60,000 package becomes Rs. 56,000 (Rs. 4,000 off Rs. 40,000 tuition), while a Rs. 68,000 AI package becomes Rs. 63,200 (Rs. 4,800 off Rs. 48,000 tuition). Older sessions must therefore use their own session package composition and may not inherit current-session amounts or discounts without evidence.

### Reconciliation execution (2026-10-09)

- A full SQL backup was taken before mutation: `pre_discount_reconciliation_20261009_021401.sql`.
- The backup-gated tool `tools/reconcile_foxpro_lump_sum_discounts.php` matched **22** students and normalized **24** invoices with **0 blockers**.
- The tool attached a session-specific 10% policy and immutable source snapshot to each verified first-year tuition assignment, normalized invoice/item gross and discount evidence, and corrected the two false Rs. 4,000 balances.
- The verified three-year prepayment for `26-MT-25` was represented as 10% discounts on its three paid annual invoices.
- **No captured payment row or captured amount was changed.** A second dry-run reproduced the same preview hash and passed all payment invariants.
- **4 source records remain skipped** because no matching ScholarAIMS student exists: `26-CT-24`, `26-ET-75`, `26-CT-25`, and `26-ET-77`.
- Session-aware 5%, 10%, and 15% policy choices were created for active tuition plans in 2024–25, 2025–26, and 2026–27. No older student contract was changed because the strict FoxPro evidence rule found no lump-sum percentage remark in 2024 or 2025. Their separate scholarship/concession remarks remain untouched.

## Required Remediation Order

1. Freeze unsafe status transitions and cross-session writes (`ADM-006` through `ADM-015`).
2. Establish one session-bound student financial contract and ledger model.
3. Centralize concession calculation/approval and repair exemption handling (`ADM-001` through `ADM-005`, `ADM-016` through `ADM-019`).
4. Make provisional admission and Edit Student call the same package-assignment service.
5. Harden scheduled/bulk issuance with deterministic preview, complete result reporting, and idempotency.
6. Reconcile the existing data findings with dry-run scripts, backups, per-record evidence, and reversible migrations.
7. Add regression tests before enabling repaired flows in production.

## Minimum Verification Matrix

- Same student with admissions in two sessions; edits and payments must affect only the selected admission.
- Admission package plus tuition package with one-time, monthly installment, and promised-balance arrangements.
- Paid admission invoice followed by tuition concession approval.
- Full, half, quarter, exempted, re-admission, and configurable custom concession policies.
- Cancelled, exempted, paid, partial, overdue, and draft invoice mutation attempts.
- Restricted technology/department staff attempting to view or edit another scope.
- Scheduled preview changed between preview and issue, more than 2,000 eligible students, and repeated issue requests.
- Payment success combined with forced accounting/daybook failure.
- Package edit after unpaid invoice, partial payment, full payment, waiver, and reversal.
- Every endpoint tested for tenant isolation, CSRF, permission separation, idempotency, transaction rollback, and audit logging.

## Completion Rule

An item is resolved only when its service logic, endpoint authorization, database constraints/migration, user interface, audit trail, and proportional automated tests all agree. Hiding a control or changing a label alone does not resolve a financial workflow defect.
