# Student Lifecycle Issues

## CHATGOAL

**Status:** Complete — code remediation and isolated verification complete; not deployed
**Objective:** Safely remediate and verify the code-confirmed Student Lifecycle logical issues without disturbing the current production deployment, production database, or release process.

## Production-Safety Contract

- This register is documentation only; creating it does not change application behavior.
- Do not modify, seed, clean, or migrate the production database while investigating or fixing these issues.
- Develop in the live project folder, but validate data-changing fixes only against an explicitly isolated test database.
- Implement one root-cause fix at a time with focused regression coverage.
- Keep every database migration additive and backward-compatible. Never execute it automatically during ordinary page requests or deployment.
- Do not deploy from this ChatGoal automatically. Production deployment requires a separate release decision after tests and rollback checks pass.
- Preserve existing production records. Any future data-repair operation must be separately reviewed, dry-run first, tenant-scoped, backed up, and explicitly authorized.

## Code-Confirmed Issues

### LIFECYCLE-001 — Promotion can create multiple active admissions

**Severity:** Critical
**Status:** Code fix verified; not deployed

Promotion updates the student snapshot and creates or reactivates a target-session admission, but it does not close the source admission. An existing cancelled, completed, or otherwise historical target admission can also be overwritten to `active` without a state-transition guard.

**Evidence:**

- `includes/PromotionService.php:722`
- `includes/PromotionService.php:810`
- `includes/PromotionService.php:870`
- `includes/PromotionService.php:910`

**Impact:** Conflicting active enrolments, incorrect capacity, inconsistent fees, and ambiguous current-session ownership.

### LIFECYCLE-002 — Bulk status updates bypass lifecycle rules

**Severity:** Critical
**Status:** Code fix verified; not deployed

The bulk operation directly changes `students.status` and can rewrite every open admission belonging to selected students across multiple sessions. The `graduated` option changes only the student snapshot, leaving admissions inconsistent. It also bypasses per-transition lifecycle history.

**Evidence:**

- `includes/StudentService.php:2156`
- `includes/StudentService.php:2206`
- `includes/StudentService.php:2230`

**Impact:** Historical admissions can be reactivated, graduation can leave an active admission behind, and audit history becomes incomplete.

### LIFECYCLE-003 — Database does not enforce one active admission per student

**Severity:** Critical
**Status:** Code fix verified; production rollout pending

The schema enforces uniqueness for active roll numbers, but it does not enforce one current active admission per institution and student.

**Evidence:**

- `includes/migrations/list/m084_student_admission_lifecycle.php:30`
- `includes/migrations/list/m084_student_admission_lifecycle.php:51`

**Impact:** Application or concurrency defects can persist multiple active admissions without a database-level rejection.

### LIFECYCLE-004 — Re-admission accepts active and same-session students

**Severity:** High
**Status:** Code fix verified; not deployed

Re-admission does not require an eligible terminal state and does not require the target session to differ from the previous admission. The previous admission is selected before the transaction and is not re-read under lock.

**Evidence:**

- `includes/AdmissionLifecycleService.php:806`
- `includes/AdmissionLifecycleService.php:838`
- `includes/AdmissionLifecycleService.php:919`
- `includes/AdmissionLifecycleService.php:928`

**Impact:** An active admission can be replaced or duplicated as a readmission, including within the same session. Concurrent calls can operate on stale state.

### LIFECYCLE-005 — Historical admissions can be reactivated or completed

**Severity:** High
**Status:** Code fix verified; not deployed

Resume, reinstatement, rejoin, and completion validate the selected admission status but do not verify that the admission is the student's current authoritative admission.

**Evidence:**

- `includes/AdmissionLifecycleService.php:232`
- `includes/AdmissionLifecycleService.php:338`
- `includes/AdmissionLifecycleService.php:553`
- `includes/AdmissionLifecycleService.php:724`
- `includes/AdmissionLifecycleService.php:1056`

**Impact:** An older frozen, cancelled, dropped, or active admission can be changed beside a newer admission, producing conflicting lifecycle state.

### LIFECYCLE-006 — Direct-to-Regular lacks source-state and type guards

**Severity:** High
**Status:** Code fix verified; not deployed

The conversion accepts any tenant-owned admission without requiring it to be active, current, or `direct_2nd_year`. Its source row is also read before the transaction.

**Evidence:**

- `includes/AdmissionTransferService.php:2047`
- `includes/AdmissionTransferService.php:2054`
- `includes/AdmissionTransferService.php:2092`
- `includes/AdmissionTransferService.php:2097`

**Impact:** Cancelled, completed, regular, or historical admissions can be converted into a new active regular admission.

### LIFECYCLE-007 — Historical roll correction changes current identity

**Severity:** High
**Status:** Code fix verified; not deployed

Roll correction accepts any admission ID. Updating a historical admission also overwrites the current student roll number and portal username.

**Evidence:**

- `includes/AdmissionTransferService.php:2250`
- `includes/AdmissionTransferService.php:2256`
- `includes/AdmissionTransferService.php:2331`
- `includes/AdmissionTransferService.php:2339`

**Impact:** The active admission, student snapshot, login username, and historical admission can disagree.

### LIFECYCLE-008 — Roll-number allocation is not transaction-safe for all callers

**Severity:** High
**Status:** Code fix verified; not deployed

`generateRollNumber()` uses `SELECT ... FOR UPDATE` but does not start or require an active transaction. Re-admission and Direct-to-Regular call it before beginning their transactions.

**Evidence:**

- `includes/RollNumberService.php:451`
- `includes/RollNumberService.php:495`
- `includes/AdmissionLifecycleService.php:908`
- `includes/AdmissionLifecycleService.php:919`
- `includes/AdmissionTransferService.php:2075`
- `includes/AdmissionTransferService.php:2092`

**Impact:** Concurrent requests can select the same candidate roll, consume sequences for failed operations, or fail unpredictably at later uniqueness checks.

### LIFECYCLE-009 — Refund balance and concurrency validation is unsafe

**Severity:** High
**Status:** Code fix verified; not deployed

An unlinked refund is allowed when total payments equal zero. Payment totals do not filter out voided payments or scope amounts to the selected admission/session. Balance reads occur before the transaction without locking, so concurrent refunds can exceed the available paid amount.

**Evidence:**

- `includes/AdmissionRefundService.php:59`
- `includes/AdmissionRefundService.php:126`
- `includes/AdmissionRefundService.php:138`
- `includes/AdmissionRefundService.php:148`

**Impact:** Unfunded, misattributed, or concurrent over-refunds can be recorded.

### LIFECYCLE-010 — Invoice lifecycle guard fails open

**Severity:** High
**Status:** Code fix verified; not deployed

When no admission exists for the requested session, the contextual lookup falls back to an admission from another session. If no admission exists at all, invoice creation continues without a lifecycle rejection.

**Evidence:**

- `includes/StudentAdmissionService.php:77`
- `includes/StudentAdmissionService.php:101`
- `includes/FeeInvoiceService.php:225`

**Impact:** Fees can be invoiced against the wrong session or against a student without a valid admission lifecycle record.

### LIFECYCLE-011 — Inactive sessions remain writable in multiple workflows

**Severity:** High
**Status:** Code fix verified; not deployed

Promotion, provisional placement, capacity validation, resume, rejoin, and administrative reinstatement generally verify tenant ownership but do not consistently require an active academic session.

**Evidence:**

- `includes/PromotionService.php:573`
- `includes/AdmissionPlacementValidationService.php:36`
- `includes/ProgramCapacityService.php:75`
- `includes/AdmissionLifecycleService.php:338`
- `includes/AdmissionLifecycleService.php:553`
- `includes/AdmissionLifecycleService.php:724`

**Impact:** Closed historical sessions can receive new or reactivated enrolments.

### LIFECYCLE-012 — Promotion permission bypasses dedicated readmission permission

**Severity:** High
**Status:** Code fix verified; not deployed

The Promotion Management endpoint authorizes the page with `promotion_management`, then accepts `action_type=readmit` without requiring `readmit_student`.

**Evidence:**

- `student_management/promotion_management.php:49`
- `student_management/promotion_management.php:155`
- `includes/RolePermissionCatalog.php:108`

**Impact:** A user authorized only for promotion can reactivate/readmit students without the dedicated action permission.

### LIFECYCLE-013 — Institution timezone is not consistently applied

**Severity:** Medium
**Status:** Code fix verified; not deployed

Lifecycle services default to `Asia/Karachi`, and the AJAX controller supplies dates using the PHP server timezone instead of consistently passing the institution timezone.

**Evidence:**

- `includes/AdmissionLifecycleService.php:20`
- `student_management/student_lifecycle_ajax.php:43`
- `student_management/student_lifecycle_ajax.php:203`

**Impact:** Effective dates can be off by one day for institutions outside the server/default timezone.

### LIFECYCLE-014 — New-student academic validation used an undefined update-only flag

**Severity:** Medium
**Status:** Code fix verified; not deployed

New-student creation guarded passing-year and marks validation with `$academicRecordChanged`, but that variable exists only in the update workflow. PHP treated it as false after raising a warning, so invalid non-empty academic values could bypass these numeric checks during creation.

**Evidence:**

- `includes/StudentService.php:645`
- `includes/StudentService.php:653`
- `includes/StudentService.php:662`

**Impact:** Invalid passing years or marks could be accepted on new admission forms, while verification emitted repeated runtime warnings.

## Safe Remediation Order

1. Block new invariant violations in service-layer transitions.
2. Add focused tests for current-admission ownership, state transitions, permissions, session activity, and concurrent refunds/roll allocation.
3. Replace bulk and promotion shortcuts with existing lifecycle service operations.
4. Harden refund and invoice guards inside their transactions.
5. Add a backward-compatible database invariant only after a read-only duplicate audit and an explicitly approved repair plan.
6. Run targeted tests, lifecycle suites, security audits, and isolated fresh-install verification.
7. Prepare a separate release candidate and rollback plan; do not deploy automatically.

## Remediation Progress

| Issue | State | Code remediation |
| :--- | :--- | :--- |
| LIFECYCLE-001 | Implemented and isolated-test verified | Promotion now requires an active target session, locks and closes the source admission, rejects an existing target-session admission, enforces capacity, creates one target admission, and records lifecycle history. |
| LIFECYCLE-002 | Implemented | Unsafe bulk status rewriting is disabled whenever Admission Lifecycle is available; operators must use audited lifecycle actions. |
| LIFECYCLE-003 | Backward-compatible database guard implemented and isolated-test verified | Migration `m246` adds a transactional per-student ownership guard plus insert/update/delete trigger maintenance without rewriting legacy admissions. It adds the unique active-admission index immediately when the preflight is clean; if legacy duplicates exist, it preserves them and safely defers only the unique index until an authorized repair pass. The canonical installer schema includes the invariant for new installations. |
| LIFECYCLE-004 | Implemented and isolated-test verified | Re-admission locks the student and latest admission, rejects open states and same-session targets, and allocates the roll inside the transaction. |
| LIFECYCLE-005 | Implemented and isolated-test verified | Lifecycle mutations now accept only the latest admission row; resume/rejoin/reinstate additionally require an active session. |
| LIFECYCLE-006 | Implemented and isolated-test verified | Direct-to-Regular now requires the latest active `direct_2nd_year` admission and allocates the roll inside the transaction. |
| LIFECYCLE-007 | Implemented and isolated-test verified | Roll correction now requires the latest open admission and locks it before changing the student identity. |
| LIFECYCLE-008 | Implemented for identified unsafe callers | Re-admission and Direct-to-Regular now call committed roll allocation only inside their owning transactions. |
| LIFECYCLE-009 | Implemented and concurrency-test verified | Refunds now serialize on the admission row, accept only captured same-session payments/invoices, verify payment-to-invoice linkage, reject zero-funded general refunds, and prevent two serialized refunds from exceeding the captured payment. |
| LIFECYCLE-010 | Implemented | Session-context admission lookup no longer falls back across sessions, and invoice creation rejects a missing same-session admission. |
| LIFECYCLE-011 | Implemented and isolated-test verified | Promotion, placement, capacity activation, resume, rejoin, and reinstatement now reject inactive sessions. |
| LIFECYCLE-012 | Implemented | Promotion Management now requires `readmit_student` for the readmission action unless the operator has an administrator role. |
| LIFECYCLE-013 | Implemented | The lifecycle controller now passes the institution timezone into `AdmissionLifecycleService`; request defaults already use the synchronized PHP timezone. |
| LIFECYCLE-014 | Implemented and isolated-test verified | New-student academic validation now uses the creation workflow's admission-form-submission flag; the focused promotion/student test passes without the undefined-variable warning. |

No remediation in this table has been deployed to production.

## Verification Record

- Code paths reviewed directly; database fixture values were not used as findings.
- Relevant lifecycle PHP files pass syntax checks using `C:\xampp\php\php.exe -l`.
- Disposable schema-only database verification passed: lifecycle integration 14/14, lifecycle regression 10/10, lifecycle RBAC/security 30/30, tenant isolation 22/22, lifecycle capacity/status checks, and Promotion Management 16/16.
- Focused active-admission invariant verification passed legacy-duplicate preservation, insert/update guards, a real two-process competing-insert race while the unique index was deferred, guard cleanup, and clean-state unique-index installation.
- Focused refund concurrency verification passed: after one serialized refund committed, the competing refund was rejected with `EXCEEDS_PAYMENT_BALANCE`, leaving the refunded total at the funded amount.
- Promotion Management was rerun after correcting the new-student academic validation flag; all 16 checks passed with no `$academicRecordChanged` warning.
- The exact fresh-schema runner `tests/run_admission_lifecycle_matrix.php` passed end to end: an empty disposable database was created with 160 tables, all migrations applied, lifecycle integration passed 14/14, regression passed 10/10, RBAC/security passed 30/30, tenant isolation passed 22/22, and the runner removed its database.
- The former fresh-schema blocker was corrected by moving the `attendance_day_schedules` foreign key into the schema's existing final constraint phase, after `institutions` and its primary key exist.
- Separate release-wide observation: the broad route-security audit passed all checked routes except an unrelated `library_analytics.php` request that timed out after 10 seconds. The broader production-readiness audit produced no progress for more than 90 seconds and was stopped as inconclusive; neither result is represented as a pass or as part of this lifecycle ChatGoal.
- Working-tree source, migration, installer-schema, test, and register files were changed locally. Nothing was deployed, no release artifact was built, and no production database schema or data was read, modified, seeded, cleaned, or migrated.
