# ScholarAIMS Admissions Remediation Plan

**Created:** 09 October 2026
**Source register:** `Admissions_Issues.md`
**Scope:** Regular Admissions, Admission Intake, Edit Student, fee-package contracts, concessions, invoices, collections, payment arrangements, scheduled/bulk challans, and payment-gated confirmation.
**Excluded by product-owner decision:** Online Admissions. Shared services remain in scope when regular Admissions or Finance uses them.

## 1. Objective

Resolve the active admissions and finance defects without rewriting paid history, losing captured payments, mixing academic sessions, or weakening tenant/RBAC boundaries.

The target model is:

```text
Student
  -> Admission (institution + academic session + placement)
      -> Session-bound fee contract/assignment
          -> Immutable pricing/concession snapshot
          -> Payment arrangement (one-time, instalment, promised balance)
          -> Issued invoices/challans
              -> Captured payments
              -> Accounting/daybook entry or durable reconciliation state
```

Fee Management remains the configurable source of package prices and policies. Existing invoices and captured payments remain historical records; future billing is driven by the session-bound contract and arrangement.

## 2. Current Baseline

- `ADM-033` and `ADM-034` are resolved and must receive regression coverage.
- `ADM-001` through `ADM-032` remain open until their complete acceptance gates pass.
- Existing FoxPro discount reconciliation repaired verified 2026 lump-sum cases without changing captured payment rows.
- The database contains material invoice/assignment mismatches recorded in `Admissions_Issues.md`; no bulk repair may run without a fresh backup, dry-run report, deterministic evidence, and rollback path.
- Passing a UI test alone does not resolve a financial issue.

## 3. Non-Negotiable Safety Rules

1. Every read and write is scoped by `institution_id` and the target admission's immutable academic session.
2. Session identity comes from the locked admission/invoice/contract record, never from the operator's active-session selector.
3. Paid history is never rewritten. Corrections use reversals, waivers, or audited adjustments.
4. Required multi-record writes use one database transaction and verify affected rows.
5. Invoice mutations use one shared status-transition policy after locking the invoice.
6. Every state-changing endpoint requires authentication, CSRF validation, and a purpose-specific permission.
7. Preview and execution use the same calculation code and an idempotency/fingerprint contract.
8. Migrations are idempotent and update both the upgrade path and `install/schema.sql`.
9. Test records use approved prefixes and are removed during teardown.
10. Online Admissions code is not changed under this plan unless a shared-service correction is required for regular Admissions; such impact must be regression-tested but not expanded into Online Admissions feature work.

## 4. Delivery Strategy

Work is divided into small gates. A later phase must not begin until the preceding financial invariants pass. Each phase ends with code, migration/schema alignment where needed, targeted tests, and a register update.

### Phase 0 — Freeze, inventory, and reproducible baseline

**Purpose:** Establish evidence before changing financial behavior.

**Tasks**

- Create a full SQL backup and record its path/checksum.
- Run read-only reconciliation for invoices, invoice items, payments, contract assignments, concessions, and daybook entries.
- Inventory every regular-admission write endpoint and map it to its controller, service method, permission, CSRF guard, transaction boundary, and audit event.
- Capture fixtures for: one-time tuition, monthly instalment, promised balance, concession, exemption, partial payment, cancelled invoice, two-session student, and restricted staff.
- Record current test results; do not describe pre-existing failures as introduced by later phases.

**Deliverables**

- Backup and read-only reconciliation report.
- Endpoint/permission matrix.
- Reusable financial invariant test fixture.

**Exit gate**

- No mutation has occurred.
- Payment totals reconcile to captured payment rows.
- Every in-scope state-changing route has an identified owner service.

### Phase 1 — Session, transaction, and lifecycle safety

**Issues:** `ADM-006`, `ADM-007`, `ADM-008`, `ADM-009`, `ADM-010`, `ADM-011`, `ADM-012`, `ADM-014`, `ADM-015`, `ADM-022`

**Tasks**

- Bind each fee-plan assignment to one admission and academic session; add/repair uniqueness and lookup indexes.
- Derive invoice and payment session IDs from locked target records.
- Make admission confirmation lock and update both student and admission states atomically.
- Add one shared invoice mutation/status-transition guard for payment, bulk mark-paid, discount, split, cancel, exempt, reverse, and delete operations.
- Make required database writes throw or fail explicitly; verify expected affected rows before commit.
- Authorize Edit Student against the student's current technology/department before accepting a placement change.
- Make payment capture and accounting/daybook posting atomic where they share the database. If they cannot share a transaction, write a durable outbox/reconciliation record in the payment transaction.
- Replace provisional admission action fall-through with an explicit action allowlist and safe `400/404` responses.

**Primary code surfaces**

- `includes/FeeInvoiceService.php`
- `includes/FeePaymentService.php`
- `includes/StudentFeePlanService.php`
- `includes/AdmissionPaymentGateService.php`
- `includes/StudentService.php`
- `includes/ProvisionalAdmissionService.php`
- `student_management/provisional_admission.php`
- database migrations and `install/schema.sql`

**Exit gate**

- Cross-session invoice/payment attempts fail closed.
- Cancelled/exempted invoices reject prohibited mutations.
- Forced required-write/daybook failures roll back or enter an explicit reconciliation state.
- Confirmation cannot leave student and admission states split.

### Phase 2 — One contract and one concession authority

**Issues:** `ADM-001`, `ADM-002`, `ADM-003`, `ADM-004`, `ADM-005`, `ADM-016`, `ADM-017`, `ADM-018`, `ADM-019`, `ADM-027`, `ADM-028`, `ADM-029`, `ADM-032`; regression coverage for `ADM-033`, `ADM-034`

**Tasks**

- Make the admission/session-bound assignment the authoritative financial contract.
- Store explicit package purpose codes (for example admission, tuition, transport, examination) instead of classifying plans by names.
- Store the exact confirmation requirement on the contract/package: fixed amount, percentage, named charge, or instalment number.
- Route concession request, preview, approval, rejection, replacement, and cancellation through one service.
- On approval, atomically update the request, immutable policy snapshot, contract gross/discount/net totals, eligible open invoices, waiver ledger, and audit event.
- Count waived/exempted value as settled against the contract so scheduled billing cannot recreate it.
- Permit one active/pending concession request while retaining immutable rejected/cancelled history.
- Remove label-to-percentage inference. “Full” must mean the explicit configured policy value; legacy 75% behavior must be migrated or named accurately.
- Preserve unsupported legacy/custom concession values during unrelated edits and render policies from data.
- Prevent Edit Student from directly changing an approved financial concession. It may create a request or invoke the same authorized approval service.
- Validate the complete Edit Student request before applying package and concession changes in one deterministic transaction.
- Separate catalogue pricing rules from student-approved concessions. Existing contract snapshots do not silently reprice when Fee Management changes.
- Define package edit actions explicitly: update future schedule, replace an entirely unbilled contract, or create an audited adjustment. Paid history remains immutable.

**Exit gate**

- Contract net balance equals gross minus approved discounts/waivers and reconciles to issued, paid, and unbilled amounts.
- Approval preview and execution return the same calculation for unchanged data.
- A paid admission charge does not block an eligible tuition concession.
- Saving an unrelated student edit cannot remove or silently replace a concession.
- Re-running the same approved action is idempotent.

### Phase 3 — Shared admission/package UI and validation

**Issues:** `ADM-020`, `ADM-021`, `ADM-025`, `ADM-030`, `ADM-031`, plus the UI portion of `ADM-032`

**Tasks**

- Use the same package-assignment and pricing service for Create Student, Edit Student, and Reserve Seat.
- Keep seat-hold expiry separate from admission-package and tuition due dates.
- Load allowed billing modes and policy choices from the same server rules used at submission.
- Centralize required-field, placement, capacity, session, package, and billing validation in services; return structured field errors to every modal.
- Require finance-read permission before returning contract price, discount, schedule, or balance data.
- Render financial controls only when the endpoint grants the matching capability; otherwise show a read-only summary or hide the section.
- Show a mandatory impact choice before changing a package with invoice history.
- Ensure SPA modal initialization is idempotent and does not duplicate listeners or submissions.

**Exit gate**

- All three regular admission entry points produce the same contract for identical inputs.
- UI choices accepted by the browser are accepted by the backend; invalid combinations show field-level errors.
- A non-finance user cannot fetch contract details directly or through the modal.
- Selected due dates survive submission unchanged.

### Phase 4 — Deterministic scheduled and bulk challans

**Issues:** `ADM-023`, `ADM-024`

**Tasks**

- Generate scheduled candidates only from due contract arrangements: the current instalment or promised balance, never all future instalments.
- Return complete per-student preview rows with amount, due date, arrangement source, remaining contract balance, and exclusion reason.
- Bind issuance to a deterministic preview fingerprint/token containing institution, session, filters, due month, contract version, student/admission IDs, amounts, and expirations.
- On issue, return created, already-created, changed, skipped, and error results per student.
- Add an idempotency key/unique billing-run identity so retries cannot duplicate invoices.
- Replace the silent 2,000-row cap with explicit pagination/batches and totals. Never imply that a partial preview is complete.
- Keep notification selection separate from invoice creation; queue notifications only for newly created challans through centralized communication services.

**Exit gate**

- A repeated issue request creates no duplicates.
- A changed contract between preview and issue is reported, not silently skipped or billed from stale data.
- A population larger than 2,000 is processed through explicit complete batches.
- Totals of created/skipped/error rows equal the preview population.

### Phase 5 — Notification correctness

**Issue:** `ADM-026`

Before implementation, re-read `email_issues.md` and `communication_issues.md`.

**Tasks**

- Build resend content from the authoritative remaining balance.
- Display original total, paid amount, adjustments/waivers, and remaining balance separately.
- Queue through the centralized transactional outbox with immutable invoice/recipient identity and idempotency.
- Do not mark provider acceptance as delivery.

**Exit gate**

- Partially paid invoice resend requests exactly the remaining balance.
- Suppressed/missing contacts are skipped and reported without blocking invoice issuance.
- Queue and delivery lifecycle tests pass.

### Phase 6 — Least-privilege finance permissions

**Issues:** `ADM-013`, `ADM-025`, `ADM-030`, and the authorization portion of `ADM-014`

**Tasks**

- Introduce purpose-specific permissions for finance view, contract view, issue, collect, reverse, discount, split/adjust, configure plans, approve concessions, notify, and export.
- Enforce permissions in controllers/services, not only in the UI.
- Map default roles explicitly and provide an idempotent migration for existing installations.
- Log allowed and denied high-impact actions without exposing sensitive values.

**Exit gate**

- A role-permission matrix test proves each action is independently enforced.
- Hidden controls cannot be invoked by direct requests.
- Technology/department restrictions and institution scope remain fail-closed.

### Phase 7 — Evidence-based data reconciliation

**Purpose:** Repair historical inconsistencies only after the corrected runtime rules are active.

**Tasks**

- Re-run invoice/item/assignment/concession/session reconciliation in dry-run mode.
- Classify each difference as display-only, derivable repair, evidence-required repair, or manual review.
- Produce a row-level preview with old values, proposed values, evidence source, and invariant checks.
- Take a fresh verified backup immediately before mutation.
- Execute in bounded batches with an immutable run ID and audit trail.
- Never infer discounts from payment amount alone; require policy/remark/source evidence.
- Never modify captured payment rows to make totals fit.
- Re-run the audit and payment invariants after every batch; retain a reversible correction ledger.

**Exit gate**

- No unexplained contract/invoice/item mismatch remains.
- Header paid totals equal captured payments.
- Every changed row has evidence and a run ID.
- Manual-review rows remain unchanged and are exported for management decision.

### Phase 8 — Full regression and release gate

**Tasks**

- Run targeted PHP/service tests after every phase.
- Run route-security, authorization, tenant isolation, and SPA modal regressions.
- Run the minimum verification matrix from `Admissions_Issues.md`.
- Run modernization and production-readiness audits.
- Run the relevant Playwright admissions/finance suites from `playwright/`.
- Verify both upgrade migrations and a fresh installation.
- Update each `ADM-*` item with evidence; do not mark an item resolved from a label/UI-only change.

**Release gate**

- Zero critical or high in-scope issue remains open.
- No unresolved financial invariant, tenant-scope, session-scope, RBAC, or rollback failure exists.
- All executed commands and exact pass/fail/skip counts are recorded.
- Temporary test data is removed.
- A development build uses a new version and does not overwrite an immutable release package.

## 5. Required Endpoint and Service Inventory

Phase 0 must confirm, at minimum, all callers of these service areas before editing shared logic:

| Workflow | Controllers/UI | Service authority |
| :--- | :--- | :--- |
| Create/Edit Student | Students controllers and create/edit modals | `StudentService`, `StudentFeePlanService` |
| Admission Intake / Reserve Seat | Admission form voucher and provisional admission endpoints/modal | `AdmissionFormVoucherService`, `ProvisionalAdmissionService` |
| Admission confirmation | Lifecycle/payment-gate actions | `AdmissionPaymentGateService` |
| Concessions/exemptions | Approval screens and Edit Student finance fields | `FeeConcessionService`, `FeeExemptionService` |
| Invoice issue/adjust/split/status | Invoice controllers, single-create and bulk actions | `FeeInvoiceService` |
| Collections | Collect Fee and bulk payment actions | `FeePaymentService` |
| Scheduled challans | Preview/issue modal and print flow | Arrangement/billing-run services plus `FeeInvoiceService` |
| Notifications | Invoice send/resend and bulk notification | Centralized mail/communication outbox |
| Accounting | Payment/daybook integration | Payment service plus accounting service/outbox |

The inventory must use repository search to include every caller; this table is a starting boundary, not proof of completeness.

## 6. Core Financial Invariants

Every phase must preserve these equations per institution, admission, session, and contract:

```text
contract_net = contract_gross - approved_discount - approved_waiver
invoice_balance = invoice_total - captured_payments - valid_adjustments
contract_remaining_to_issue = contract_net - valid_issued_contract_amount
student_contract_balance = contract_net - captured_contract_payments - approved_waivers
```

Additional invariants:

- `captured payments >= 0` and never exceed the payable liability without an explicit credit/refund workflow.
- Cancelled/void invoices do not contribute to payable balance.
- Exempted/waived amounts reduce contract liability and are not regenerated.
- An invoice, its payment, its admission, and its contract share institution and academic session.
- Every invoice item linked to a package contract references the exact assignment it consumes.
- Future Fee Management edits do not mutate existing contract or invoice snapshots.

## 7. Mandatory Test Matrix

1. Same student in two academic sessions: edit, invoice, payment, concession, and confirmation affect only the selected admission.
2. Admission plus tuition packages under one-time, monthly instalment, and promised-balance arrangements.
3. Full, half, quarter, exempted, re-admission, 5%, 10%, 15%, and custom/legacy concessions.
4. Paid admission invoice followed by eligible tuition concession.
5. Draft, unpaid, partial, paid, overdue, cancelled/void, exempted, reversed, and adjusted invoices against every mutation action.
6. Edit package after no invoice, unpaid invoice, partial payment, full payment, waiver, and reversal.
7. Restricted technology staff, finance viewer, collector, concession approver, plan manager, and super admin permission boundaries.
8. Scheduled preview changed before issue, repeated issue, mixed valid/invalid rows, and more than 2,000 eligible students.
9. Forced database failure at each required write and forced accounting/daybook failure.
10. Direct endpoint requests without authentication, CSRF, permission, institution, or valid session scope.
11. SPA navigation repeatedly opens/closes/submits every affected modal without duplicate listeners or requests.
12. Upgrade migration plus fresh-install schema parity.

## 8. Issue-to-Phase Traceability

| Phase | Issue IDs |
| :--- | :--- |
| 1 | ADM-006, ADM-007, ADM-008, ADM-009, ADM-010, ADM-011, ADM-012, ADM-014, ADM-015, ADM-022 |
| 2 | ADM-001, ADM-002, ADM-003, ADM-004, ADM-005, ADM-016, ADM-017, ADM-018, ADM-019, ADM-027, ADM-028, ADM-029, ADM-032, plus ADM-033/034 regression |
| 3 | ADM-020, ADM-021, ADM-025, ADM-030, ADM-031, ADM-032 |
| 4 | ADM-023, ADM-024 |
| 5 | ADM-026 |
| 6 | ADM-013, ADM-014, ADM-025, ADM-030 |
| 7 | Existing data-integrity findings and any repair evidence produced by Phases 1–6 |

All open `ADM-001` through `ADM-032` issues are assigned. Shared issues appear in each phase where separate service and UI/RBAC work is required.

## 9. Definition of Done for Each Issue

An issue may be marked resolved only when all applicable items are complete:

- Root cause fixed in the shared service, not patched in one caller only.
- Every caller/endpoint uses the corrected service path.
- Tenant, admission, and session scope is explicit and fail-closed.
- Purpose-specific permission and CSRF checks pass.
- Transaction, lock, affected-row, idempotency, and audit behavior is verified.
- Migration and fresh-install schema agree when the database changes.
- UI accurately represents allowed behavior and reports rejected/ignored fields.
- Targeted automated regression exists and has been executed.
- Historical data impact is audited; any mutation is backup-gated and reversible.
- `Admissions_Issues.md` records the resolution date and concrete verification evidence.

## 10. Immediate Next Work Package

Start with Phase 0, then implement the smallest Phase 1 vertical slice:

1. Inventory all single-invoice and payment-collection callers.
2. Lock the target admission/invoice and derive institution/session from it.
3. Add cross-session rejection tests.
4. Apply the same invariant to bulk payment and admission confirmation.
5. Stop and reconcile before touching concession calculations or historical data.

This order prevents new incorrect records while the remaining contract and concession repairs are developed.
