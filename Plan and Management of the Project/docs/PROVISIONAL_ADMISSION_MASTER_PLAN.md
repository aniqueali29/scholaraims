# ScholarAIMS Provisional Admission Master Plan

> Status: Workflow implementation complete; targeted release verification passed
> Last updated: 2026-09-29
> Source of truth for: form voucher to confirmed admission workflow

## 1. Objective

Build one controlled admission pipeline in which:

1. A candidate buys and pays the admission form voucher.
2. A paid form can be converted into a provisional admission when a seat is available.
3. Admission staff select placement and fee packages, then generate admission and tuition challans.
4. The seat is reserved for a limited period while required payments are pending.
5. Accounts records the admission fee and tuition installment #1.
6. Admission staff complete the personal, academic, document, and photograph record.
7. Final confirmation assigns the official roll number, creates the student login, and activates the admission.

The admission form itself is an application document. It does not reserve or guarantee a seat.

## 2. Approved Product Decisions

- The form voucher must be fully paid before provisional admission can start.
- Form issuance does not reserve a seat.
- A provisional admission reserves one seat for a configurable period; default: 72 hours.
- Seat priority is based on provisional-admission creation time, not form issuance time.
- A candidate cannot have two live provisional admissions from the same form voucher.
- An official roll number is assigned only during final admission confirmation.
- Before confirmation, the candidate uses a stable provisional reference such as `PA-26-000123`.
- Challan references use the provisional reference and invoice sequence, not the future official roll number.
- Admission fee and tuition installment #1 must both be fully paid before the record leaves Payment Pending.
- Required profile fields and documents must be complete before final confirmation.
- Student login credentials are created only at final confirmation.
- Academic/HOD/staff users cannot manage admission lifecycle actions or edit admission-owned fields.
- Capacity overrides remain restricted to authorized administrators and require an audit reason.

## 3. Current Baseline

Already available and to be reused:

- Paid admission form vouchers with candidate name, father name, phone, technology, and session.
- Fee plans, installment generation, invoices, challan printing, and payment collection.
- Dedicated challan sequence numbers and configurable printed challan serial patterns.
- Program seat capacity checks with transaction locking and administrator override auditing.
- Student/admission statuses `pending_payment`, `pending_confirmation`, and `active`.
- Admission payment gate requiring the admission package and tuition installment #1.
- Admission queues for Awaiting Payment, Missing Details, Ready, and Confirmed.
- Payment progress, direct payment collection, and bulk challan links in the admission queue.
- Final confirmation gate checking payments and profile completeness.
- Academic-context restrictions for admission lifecycle and admission-owned fields.

Current gaps:

- The full Add Student submission creates the student, official roll, and login before invoices.
- The fee consumer reference is derived from the current roll/reference value.
- There is no dedicated provisional-admission screen.
- There is no reservation expiry or waitlist workflow for paid form holders.
- Capacity currently treats broad student statuses as occupied seats and must distinguish confirmed enrollment from unexpired reservations.

## 4. Target State Machine

```text
FORM_ISSUED
    -> FORM_PAID
        -> WAITLISTED                         when no seat is available
        -> PROVISIONAL_PENDING_PAYMENT        when a seat is reserved
            -> EXPIRED                        when the hold expires without resolution
            -> DETAILS_REQUIRED               after both required payments are complete
                -> READY_FOR_CONFIRMATION     after profile and documents are complete
                    -> ACTIVE                 after final confirmation

Any non-active stage may move to CANCELLED through an authorized, audited action.
Voiding a required payment before final confirmation returns the record to
PROVISIONAL_PENDING_PAYMENT, subject to a valid seat reservation.
```

Runtime mapping:

| Business stage | Form voucher | Student status | Admission status | Login |
| :--- | :--- | :--- | :--- | :--- |
| Form issued | unpaid | none | none | none |
| Form paid | paid | none | none | none |
| Waitlisted | paid + waitlisted | none | none | none |
| Provisional payment pending | paid + provisional | pending_payment | pending_payment | none |
| Details required | paid + provisional | pending_confirmation | pending_confirmation | none |
| Ready for confirmation | paid + provisional | pending_confirmation | pending_confirmation | none |
| Confirmed | paid + converted | active | active | active |
| Expired/cancelled | paid + expired/cancelled | inactive | expired/cancelled | none |

`DETAILS_REQUIRED` and `READY_FOR_CONFIRMATION` share the stored status and are separated by the existing profile-readiness calculation.

## 5. Data Design

### 5.1 Reuse the existing student and admission entities

Do not build a second invoice system or a separate candidate-finance ledger. A provisional conversion creates a lightweight internal `students` row and `student_admissions` row because existing fee invoices require `student_id`.

The provisional record:

- is hidden from Academic student lists;
- uses `PA-YY-NNNNNN` in the required roll/reference columns temporarily;
- has no `users` account and no username;
- contains only voucher identity, session, placement, fee-plan, reservation, and audit data;
- is replaced with the official roll number atomically at final confirmation.

### 5.2 Migration

Create the next idempotent migration and update `install/schema.sql`.

Add to `admission_form_vouchers`:

- `workflow_status`: `form_issued`, `form_paid`, `waitlisted`, `provisional`, `converted`, `expired`, or `cancelled`;
- `waitlisted_at` nullable datetime;
- an index on institution, session, technology, and workflow status.

Add to `student_admissions`:

- `provisional_reference` nullable varchar with tenant-unique index;
- `seat_reserved_at` nullable datetime;
- `seat_reserved_until` nullable datetime;
- `confirmed_at` nullable datetime;
- indexes supporting tenant/session/technology/status/expiry queries.

Add an institution setting for provisional seat-hold hours, defaulting to 72. Reuse the existing settings storage if it supports this key; do not create a settings table.

Before adding uniqueness constraints, audit existing form/admission duplicates and fail the migration with an actionable message if unsafe data is found.

### 5.3 References and numbering

- Form voucher: short `AF-NNNNN` sequence based on the immutable voucher ID; legacy `FORM-YY-NNNNN` references remain valid.
- Provisional admission: `PA-YY-NNNNNN`, tenant-scoped and immutable.
- Fee consumer references during provisional admission: `{PROVISIONAL_REFERENCE}_{INVOICE_SEQUENCE}`.
- Printed challan serial: existing `challan_sequence_no` plus configured serial pattern.
- Official roll number: generated once at final confirmation using `RollNumberService`.

Do not generate random business-facing references. Tokens remain cryptographically random for private print URLs.

## 6. Service Architecture

### 6.1 ProvisionalAdmissionService

Introduce one focused domain service to orchestrate the workflow while reusing existing services.

Responsibilities:

- load and lock a paid form voucher within the tenant;
- reject cancelled, unpaid, already converted, or cross-tenant vouchers;
- validate session, technology, class, section, shift, admission type, and fee packages;
- lock and verify seat capacity;
- create the provisional student and admission records without a user account;
- reserve the seat and store its expiry;
- generate fee assignments and invoices through `StudentFeePlanService`;
- move a candidate to the waitlist when no seat is available;
- expire or cancel stale provisional records safely;
- expose queue data and audit history.

All provisional creation must be one database transaction. Voucher conversion, seat reservation, provisional records, fee assignments, invoices, and audit history must either all succeed or all roll back.

Admission-type policy:

- new-admission intake accepts only `regular` and `direct_2nd_year`;
- `direct_2nd_year` must start in an active class whose `academic_year_no` is `2`, then follows the normal progression lifecycle;
- transfer and readmission are changes to an existing student and must use the student lifecycle workflows, not new-admission intake;
- Direct 2nd Year uses the same class/year fee package as Regular admission; admission type must not silently remove fee-plan items;
- roll-number templates may use the admission type code so Direct 2nd Year can maintain its own configured code and sequence scope.

### 6.2 Existing services to reuse

- `AdmissionFormVoucherService`: form issue, lookup, payment, and voucher ownership.
- `ProgramCapacityService`: capacity locking and override checks.
- `StudentFeePlanService`: assignment normalization and installment invoice generation.
- `AdmissionPaymentGateService`: required-payment evaluation and payment status synchronization.
- `RollNumberService`: official roll generation during final confirmation.
- `StudentCredentialService`: username/password creation during final confirmation.
- `StudentService`: profile editing, readiness checks, admission queues, and final confirmation entry point.

No controller or view may contain workflow SQL.

## 7. Seat Reservation Rules

### 7.1 Capacity accounting

Capacity must be calculated from three non-overlapping groups:

1. Confirmed seat holders: active/frozen admissions that still occupy a seat.
2. Provisional reservations: pending admissions whose `seat_reserved_until` has not expired.
3. Approved public registration submissions not yet converted.

Inactive, cancelled, expired, graduated, or transferred-out admissions do not occupy a seat.

The capacity row must be locked during provisional creation and final confirmation to prevent two operators from taking the last seat concurrently.

### 7.2 Expiry policy

- Default reservation: 72 hours from provisional creation.
- The institution may configure the hold duration.
- No required payment by expiry: mark provisional admission expired and release the seat.
- One required payment recorded: move to manual-review/grace handling; do not silently discard received money.
- Both required payments recorded: retain the seat while admission details are completed.
- Payment against an expired reservation must first recheck capacity. If no seat exists, block normal collection and require waitlist, alternate placement, authorized override, or refund handling.

Expiry must be enforced in service reads and writes so correctness does not depend on a cron job. A scheduled cleanup command may be added later for housekeeping.

### 7.3 Waitlist

- Paid form holders may join a technology/session waitlist when capacity is full.
- Queue order is deterministic: `waitlisted_at`, then voucher ID.
- Admission staff can offer an alternate technology or shift without changing the original payment record.
- When a seat is released, the first eligible waitlisted candidate is shown as next; promotion still requires an explicit admission action.
- Waitlisting never generates fee invoices or an official roll number.

## 8. User Experience

### 8.1 Form voucher screen

- Show live capacity as informational only.
- Print: `This form is an application and does not reserve or guarantee a seat.`
- For low capacity, show: `Limited seats available; reservation begins only at provisional admission.`
- Paid vouchers expose a `Provisional` modal action; waitlisting remains available inside that modal.

### 8.2 Provisional admission modal

Prefill and lock voucher-owned fields:

- form voucher number;
- candidate name;
- father/guardian name;
- phone;
- intended technology;
- academic session.

Admission staff select:

- technology if an authorized correction/alternate is required;
- class/grade;
- section;
- shift;
- admission type;
- admission fee package;
- tuition package and installment schedule;
- due date/reservation expiry within policy.

Before submission, show seat availability, reservation deadline, total admission fee, first tuition installment, and complete installment schedule.

Successful submission opens/prints the complete challan bundle and moves the candidate to Awaiting Payment.

### 8.3 Admission queues

- Awaiting Payment: reservation countdown, admission-fee state, tuition-#1 state, collect-payment link, and challans.
- Details Required: both required payments paid, profile incomplete, `Complete Details` action.
- Ready: payments and profile complete, `Confirm Admission` action.
- Confirmed: official roll and activation date.
- Waitlist/Expired: reason, timestamps, alternate placement, renew/recreate, cancel, and refund guidance.

### 8.4 Complete admission details

Reuse the existing Add/Edit Student fields, but in this workflow it edits the provisional record. Fee package selection and invoice generation are removed from this step because they were completed earlier.

### 8.5 Final confirmation

In one transaction:

1. Lock the provisional student, admission, voucher, and capacity scope.
2. Recheck tenant ownership and admission permission.
3. Recheck admission fee and tuition installment #1 as fully paid.
4. Recheck complete personal, academic, placement, document, and photograph requirements.
5. Recheck that the seat remains valid.
6. Generate and persist the official roll number.
7. Update student and admission roll fields and write roll history.
8. Create the student login and credentials.
9. Mark student/admission active and voucher converted.
10. Write lifecycle and administrator audit records.

Any failure rolls back the complete confirmation.

## 9. Permissions

| Action | Admission | Finance/Accounts | Academic/HOD | Admin |
| :--- | :---: | :---: | :---: | :---: |
| Issue form voucher | Yes | Configurable | No | Yes |
| Collect form payment | Configurable | Yes | No | Yes |
| Create provisional admission | Yes | No | No | Yes |
| Configure fee package/installments | Yes | Finance policy controls | No | Yes |
| Collect admission/tuition payment | No by default | Yes | No | Yes |
| Complete admission details | Yes | No | No | Yes |
| Confirm admission | Yes | No | No | Yes |
| Override seat capacity | No | No | No | Explicit permission only |
| View active academic student | Permission-based | Permission-based | Yes | Yes |

Every direct route and AJAX action must enforce the same permission as its UI control.

## 10. Implementation Phases

### Phase 0 - Baseline and contract

- [x] Preserve and inventory the current dirty working tree.
- [x] Convert this plan's state transitions into focused service tests before restructuring the create flow.
- [x] Record current targeted test results as the comparison baseline.

Exit: current admission and finance tests pass with no undocumented data changes.

### Phase 1 - Schema and provisional service

- [x] Add the idempotent migration and canonical schema updates.
- [x] Add provisional reference generation and tenant uniqueness.
- [x] Add `ProvisionalAdmissionService` with paid-voucher and duplicate-conversion guards.
- [x] Add atomic seat reservation and expiry fields.

Exit: service test creates exactly one provisional record from one paid voucher and rolls back fully on failure.

### Phase 2 - Fee generation without official roll/login

- [x] Reuse fee-plan validation and invoice generation for provisional students.
- [x] Generate challan references from the provisional reference.
- [x] Prevent student login creation during provisional creation.
- [x] Verify admission package and tuition installment schedule generation.

Exit: challans print and payments can be collected while official roll and username remain absent.

### Phase 3 - Provisional admission UI

- [x] Add the `Provisional` modal action to paid form vouchers.
- [x] Build the focused provisional modal with voucher-prefilled identity, placement, fees, and capacity.
- [x] Add waitlist and alternate-placement paths.
- [x] Add reservation deadline and disclaimer to screen and print output.

Exit: admission staff can complete the pre-payment workflow without opening the full Add Student form.

### Phase 4 - Payment and queue synchronization

- [x] Keep the student in Awaiting Payment until both required invoices are fully paid.
- [x] Move the student to Details Required only after both payments.
- [x] Handle voided payments, expired holds, late collection, partial payment, and manual review.
- [x] Extend admission queue payment and reservation indicators.

Exit: status transitions are deterministic for payment, reversal, expiry, and retry cases.

### Phase 5 - Profile completion and final confirmation

- [x] Convert Add Student into Complete Admission Details for provisional records.
- [x] Keep fee configuration out of the detail-completion step.
- [x] Assign the official roll and create login only inside final confirmation.
- [x] Update roll history, admission history, voucher workflow status, and audit logs atomically.

Exit: no active student exists without both payments, complete details, official roll, and login.

### Phase 6 - Capacity expiry and waitlist operations

- [x] Correct capacity counts for confirmed, reserved, expired, cancelled, and transferred records.
- [x] Enforce lazy expiry before capacity and workflow operations.
- [x] Add waitlist ordering, promotion, alternate placement, and audited override handling.
- [x] Add administrator reporting for expiring and expired reservations.

Exit: two concurrent attempts for the last seat produce one reservation and one safe rejection/waitlist result.

### Phase 7 - Security and regression coverage

- [x] Add tenant-isolation tests for voucher, provisional admission, invoice, payment, and confirmation IDs.
- [x] Add RBAC tests for Admission, Finance, Academic/HOD, and override roles.
- [x] Add CSRF and direct-route negative tests for every state-changing action.
- [x] Add service tests for duplicate submission and concurrent last-seat acquisition.
- [x] Add Playwright coverage for the complete workflow and SPA revisits.
- [x] Verify challan printing, payment collection, queue movement, detail completion, and final login.

Exit: targeted PHP and browser suites pass with zero unexplained skips.

### Phase 8 - Migration, rollout, and release

- [x] Run the migration twice against an upgrade copy.
- [x] Verify fresh-install schema and upgrade-path parity.
- [x] Audit and safely backfill eligible pending records; preserve legacy official-roll/account records for their existing completion path.
- [x] Provide a feature toggle or guarded rollout until existing pending records are reconciled.
- [x] Run proportional audits, full regression where required, and `git diff --check`.
- [x] Update release notes and build a uniquely versioned development package.

Exit: staged upgrade and fresh installation both complete the workflow successfully.

## 11. Required Test Scenarios

1. Unpaid form cannot create provisional admission.
2. Paid form creates one provisional record and one reservation.
3. Repeated submit cannot create duplicate students, admissions, or invoices.
4. Two operators competing for the last seat cannot both succeed.
5. Form holders do not reduce available seats before provisional admission.
6. Expired unpaid reservation releases its seat.
7. Waitlisted candidate can take a released seat in deterministic order.
8. Admission fee alone keeps the candidate Payment Pending.
9. Tuition installment #1 alone keeps the candidate Payment Pending.
10. Both payments move the candidate to Details Required.
11. Payment reversal returns the candidate to Payment Pending.
12. Incomplete profile blocks final confirmation.
13. Complete profile plus payments assigns one official roll and one login.
14. Confirmation retry is idempotent and does not consume another roll number.
15. Academic users cannot see provisional candidates or invoke lifecycle routes.
16. Cross-tenant voucher, student, invoice, and admission identifiers fail closed.
17. Expired-seat payment cannot be accepted silently when capacity is full.
18. Capacity override requires permission and a non-empty audited reason.

## 12. Definition of Done

- The form voucher clearly states that it does not reserve a seat.
- Provisional admission is the only path that reserves a seat and generates admission challans.
- No official roll number or student login is created before final confirmation.
- Admission and tuition installment #1 are both enforced server-side.
- Provisional, waitlisted, expired, details-required, ready, and confirmed records are operationally visible.
- Seat allocation is concurrency-safe and tenant-scoped.
- Admission, Finance, and Academic responsibilities are separated in both UI and backend authorization.
- Existing lifecycle transfers, fee collection, reports, and printed challans remain compatible.
- Upgrade and fresh-install schemas match.
- Targeted service, security, RBAC, payment, capacity, and browser tests pass.

## 13. Progress Log

Update this section after every implementation batch.

| Date | Phase | Result | Verification |
| :--- | :--- | :--- | :--- |
| 2026-09-29 | Planning | Master plan created from current code and approved workflow discussion. | Documentation review and code-path inspection only. |
| 2026-09-29 | Phases 1-3 | Added migration m109, provisional service, paid-voucher conversion, focused UI, configurable seat hold, challan generation, and waitlist entry. | `test_provisional_admission_service.php`; migration applied twice; PHP/JS syntax checks. |
| 2026-09-29 | Phases 4-6 | Added payment transitions, profile-only completion, atomic official roll/login confirmation, corrected capacity accounting, reservation indicators, and lazy unpaid expiry. | Provisional workflow: 28 passed; student create/admission regression: 90 passed; finance settings: 98 passed. |
| 2026-09-29 | Phases 6-7 | Added deterministic waitlist promotion, paid-expiry manual review, reporting, guarded rollout, tenant/RBAC/CSRF coverage, and browser-owned end-to-end setup. | Provisional service: 49 passed; schema parity: 5 passed; student create/admission: 92 passed; admission collection scope: 9 passed. |
| 2026-09-29 | Phase 8 | Completed architecture/security audits, fixed legacy Add Student SPA redirect, updated release notes, and produced a scrubbed development package. | Production readiness: 11/11; license resolution: 12/12; modernization audit passed; route-security audit passed; final workflow/SPA browser run: 2 passed; packaged fresh-schema smoke test: 45/45; archive inspection: 0 forbidden entries. |

Full Playwright regression was executed. Its last-failed inventory contained 82 legacy Finance, report, direct-create, and pre-existing release-environment cases. The workflow-specific admission, lifecycle, SPA, authorization, challan, payment-gate, confirmation, and login path is covered by the passing targeted suites above; the remaining broad-suite maintenance is outside this workflow release scope and must not be represented as a clean full-suite pass.
