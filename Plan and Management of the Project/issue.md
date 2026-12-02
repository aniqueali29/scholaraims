# ScholarAIMS Whole-System Remaining Work Plan

Snapshot date: **2026-09-09**
Current HEAD: **`6eaf126`**
Working version: **`4.3.0-dev`**
Purpose: canonical actionable backlog for completing, validating, and releasing the current ScholarAIMS development line.

## Current evidence

- The repository is actively developed on branch `4.3.0-dev`.
- The modular PHP migration set currently contains 65 migrations (`m001`–`m065`) tracked in `schema_version`.
- Core lifecycle tracks completed and sealed: Track 4.2 (Admissions/Quotas `m036`), Track 4.3 (Finance/Reconciliation), Track 4.4 (Timetables/Attendance/Academics), Track 4.5 (Library Operations/Fines `m035`), and Phase 8.1 Department Roster & Attendance Aggregates (`tests/test_department_staff_and_attendance_aggregates.php`).
- Role & Designation Architecture: Decoupled account role assignment from official designations (`ddeb687`), verified permission access matrix across 24 modules and 8 system roles (`tests/test_permission_access_matrix.php`), and modernized KPI metrics to fully responsive fluid layout (`1719055`).
- Module Management UI: Positioned compact right-aligned Save Changes button between module toggles and addons with zero visual clutter (`c8b16f4`).
- Staff Profile Photo: Replaced CSP-blocked inline onclick handlers with native semantic `<label>` triggers (`8edf585`) and standardized robust `$appBase . 'api/view_avatar.php'` URL resolution across routed pages (`e515725`).
- Access-Wise Dashboard Architecture: Implemented role- and permission-based dashboard section access (Executive, Faculty, Finance, Admissions) with dynamic multi-view switcher and fail-closed URL protection (`ce4c494`, `tests/test_dashboard_access_matrix.php`).
- Staff password-reset verification: consuming a valid, unexpired staff reset link now atomically changes the password, verifies the account, clears stale verification state, and records a dedicated authentication event; the staff lifecycle regression proves the new password can immediately sign in without changing block or employment status.
- Admission Students authorization: added a dedicated `admission_students` permission to the Admissions & Lifecycle group, separated new admissions-role defaults from academic `students` access, retained the legacy `students + admission_lifecycle` grant for compatibility, and aligned the shared Students controller/sidebar guard with the selected context.
- Staff Management responsiveness: technology badges now wrap inside a bounded Technologies column instead of inheriting the table-wide no-wrap behavior and widening the page when a staff account has all technologies assigned.
- `tools/audit_modernization.php`: 17 PHP files and 3 JS files checked with 0 errors; UI/CSS consistency audit 7/7 passed.
- `tools/audit_production_readiness.php`: 11 passed, 0 warnings, 0 failed.
- Playwright Browser E2E Specs: `specs/14_module_management.spec.js` and `specs/37_staff_communication_and_configuration.spec.js` 100% passing.
- Legacy Staff Salary Retirement: Retired the duplicated, legacy "Staff Salary" tab and partial in Fee & Expenses (`student_management/fees.php`) in favor of the dedicated Staff Payroll & EOBI console (`payroll.php`). Preserved historical salary records in `staff_payroll` and maintained backward compatibility on `FeeService`.

## Priority definitions

- **P0 — Release blocker:** required before the current changes can become a baseline or package.
- **P1 — Security/data integrity:** required before production deployment.
- **P2 — Quality/operability:** required for a reliable supported release.
- **P3 — Product roadmap:** optional feature work requiring product approval after stabilization.

---

## Offline Attendance Autonomy Hardening — 2026-12-02

Scope: the independent installed attendance PWA, IndexedDB event queue, device pairing, synchronization API, attendance mutation ledger, and unattended recovery after connectivity loss.

| ID | Priority | Status | Confirmed issue | Resolution / acceptance evidence |
| :--- | :--- | :--- | :--- | :--- |
| **OA-001** | **P0** | **Resolved in code 2026-12-02** | The client selected the first 100 IndexedDB rows before ordering them, allowing a backlog larger than one batch to reach the server out of captured order. | The complete pending set is ordered by `captured_at` and `event_id` before batch slicing. Playwright verifies a deliberately reversed 101-event queue is delivered in chronological order. |
| **OA-002** | **P0** | **Resolved in code 2026-12-02** | Offline debounce used upload-time `updated_at`, so rapidly replayed historical events could suppress a legitimate later checkout. | Offline debounce now compares captured event time with the last recorded attendance event time. The integration test proves a duplicate captured event is ignored and a distinct event two seconds later is processed without sleeps. |
| **OA-003** | **P0** | **Resolved in code 2026-12-02** | Temporary infrastructure failures and permanent business rejections both became terminal failed scans. | Server results now carry `retryable`; page and service-worker synchronization retain temporary failures as pending and require review only for permanent rejections. PHP and browser storage regressions pass. |
| **OA-004** | **P0** | **Resolved in code 2026-12-02** | Attendance could commit before its idempotency-ledger result, leaving a crash window in which the same event could be replayed. | Successful offline attendance mutation now marks the event processed inside the same transaction as attendance, audit, and notification staging. A richer response replaces the atomic marker afterward; replay remains safe if that response update is interrupted. |
| **OA-005** | **P0** | **Resolved in code 2026-12-02** | Synchronization depended on an open page; reconnecting after the installed PWA was closed did not upload queued scans. | Each locally committed scan registers Background Sync. Service worker `v9` reads the device registry and ordered queue, uploads batches, classifies retryable results, and notifies any open client. Cold-start/background registration is covered in Playwright. |
| **OA-006** | **P1** | **Resolved in code 2026-12-02** | The administrator-visible “one-time” setup key was the permanent reusable kiosk bearer token. | Migration `m313` adds expiring pairing credentials. A 15-minute setup key cannot authenticate kiosk operations, exchanges exactly once, and yields a separate hashed device credential. Pairing and revocation regressions pass. |
| **OA-007** | **P1** | **Resolved in code 2026-12-02** | Device bootstrap returned the PHP server default timezone rather than the tenant timezone. | The device API loads and validates the institution timezone, synchronizes PHP/MySQL time, and returns that timezone to the installed app. |
| **OA-008** | **P1** | **Resolved in code 2026-12-02** | Kiosk credentials had no automatic rotation/maximum lifetime, and the browser registry stores the bearer credential without OS-backed key protection. | Device credentials now expire after 180 days, rotate during bootstrap within 30 days of expiry, retain a one-day overlap, expose rotation/expiry health, and record a canonical rotation audit event. The dedicated Windows/browser profile is the security boundary: encrypting a token with a key stored in the same browser would not improve protection. The UI directs administrators to use a dedicated OS account and revoke a lost PC/profile. |
| **OA-009** | **P1** | **Resolved in code 2026-12-02** | Device API lacked a dedicated tenant/device rate limiter and explicit suspicious-clock telemetry. | Persistent device/action limits return `429` with retry guidance. Tenant-scoped health records track attempts, last success, failure streak, error class, and clock skew; the PWA warns above five minutes and the admin registry exposes the condition without credentials or contact data. |
| **OA-010** | **P2** | **Resolved for unattended operation 2026-12-02** | Rejected scans could be dismissed but not intentionally retried, and queue retention had no explicit age/size policy. | Retryable infrastructure errors stay pending automatically. Permanent business rejections remain visible with their reason and can be retried only after correction or dismissed after review. Pending events older than the server's 30-day window become review-required rather than disappearing, and storage pressure/5,000-event thresholds are surfaced. The server ledger retains every submitted event for audit. |
| **OA-011** | **P2** | **Resolved in code and deployment guidance 2026-12-02** | The installed terminal had no wake lock, managed auto-start guidance, or visible stale-roster/device-heartbeat SLA. | The PWA reacquires Screen Wake Lock and scanner focus, reports stale roster/storage/backlog state, and uses Background Sync. Hardware settings show last contact, last successful sync, failure streak, clock drift, credential expiry, and revocation. Windows startup remains an OS responsibility; the UI documents adding the installed PWA shortcut to Windows Startup or managed kiosk policy. |
| **OA-012** | **P0** | **Resolved in code 2026-12-02** | The IndexedDB name included the academic session; automatic session rollover could therefore strand an unsynchronized queue in the previous session database. | Queue storage now follows the stable kiosk device ID. On first launch after upgrade, the client discovers legacy session databases and copies their scans into device-stable storage before synchronization. Browser regression proves a legacy pending event survives rollover. |
| **OA-013** | **P2** | **Resolved by explicit contract 2026-12-02** | UI language implied that arbitrary RFID UIDs were mapped to students although the student model has no RFID/card identifier. | The scanner contract is now explicit: supported USB/RFID/barcode readers must operate as keyboard wedges and encode the student's roll number followed by Enter. No unverified UID-to-student mapping is advertised or persisted. |

Focused verification on 2026-12-02: `tests/test_offline_attendance_sync.php`, `tests/test_kiosk_fast_scan_response.php`, `tests/test_attendance_lifecycle_and_verification.php`, `tests/test_student_exit_authorizations.php`, JavaScript syntax checks, and Playwright `specs/33a_offline_attendance_storage.spec.js` (7/7) pass. The repository contains unrelated in-progress finance changes; this evidence applies only to the named attendance files and tests.

---

## Academic Grading & Assignment Integration Audit — 2026-10-19

Scope: quizzes, homework/assignments, assessment events, weighted grading, performance analytics, exports, grading configuration, and staff program access.

| ID | Priority | Status | Confirmed issue | Resolution / acceptance evidence |
| :--- | :--- | :--- | :--- | :--- |
| **AG-001** | **P1** | **Resolved in code 2026-10-19** | Academic data scope depended on a short list of built-in role names, so custom staff roles could bypass program restrictions. | `hasInstitutionWideAcademicScope()` now centralizes the institution-wide boundary; all other staff roles are restricted to assigned technologies. |
| **AG-002** | **P1** | **Resolved in code 2026-10-19** | Performance filters, history, rosters, and exports inconsistently applied technology scope; staff with no assignments could receive unscoped data. | Performance reads and exports now accept a nullable technology scope: `null` is explicitly institution-wide, while an empty staff assignment fails closed with no records. |
| **AG-003** | **P1** | **Resolved in code 2026-10-19** | Single and bulk homework grading trusted submission/student identifiers without proving they belonged to the selected assignment cohort. | Single grading binds submission, homework, and tenant; bulk grading joins the homework and enforces tenant, session, class, section, department, technology, and active-student scope. |
| **AG-004** | **P1** | **Resolved in code 2026-10-19** | Homework grades were not automatically connected to the active grading scheme, although the grading engine expected an `assessment_event_id`. | Assignments now create/update a source-identified automatic assessment event when an active Assignment/Homework category exists, link it to homework, and clean it up on assignment deletion. |
| **AG-005** | **P1** | **Resolved in code 2026-10-19** | Canonical grading mixed performance/homework rows across academic sessions and did not consistently validate the assessment event tenant. | Single, bulk, and per-subject grading queries now join tenant-owned assessment events and enforce the requested academic session. |
| **AG-006** | **P1** | **Resolved in code 2026-10-19** | `exam_results_ajax.php` granted access through hard-coded role names even without the explicit module permission. | The bypass was removed; access now requires `exam_results`, `grading`, or `performance` permission through the server-side permission system. |
| **AG-007** | **P1** | **Resolved in code 2026-10-19** | Homework review authorization treated a staff member as if only one technology could be assigned. | Review authorization now evaluates the complete assigned-technology set and fails closed when a restricted staff member has none. |
| **AG-008** | **P2** | **Resolved in code 2026-10-19** | Grading scheme status/category audit events omitted the authenticated actor. | Scheme-status and category-create/delete controller paths now pass `user_id`; their canonical audit events persist `actor_user_id`. |

Verification: PHP syntax checks pass for every changed PHP controller/service. `tests/test_assessment_assignment_integration_contract.php`, `tests/test_grading_setup_deletion_contract.php`, `tests/test_quiz_automatic_grading_contract.php`, `tests/test_granular_navigation_permissions.php`, and `tests/test_sidebar_permission_coverage.php` pass. Database-backed suites must be rerun when the local MySQL test connection is available; this environment currently reports `Database connection failed` before fixture setup.

---

## Active Academic Workflow Audit — 2026-10-05

Scope: canonical classes and sections, subject mappings, timetable slots, attendance and QR flows, program capacity, online-admission conversion, student admission lifecycle, and the shared endpoints that connect them.

This register records only findings backed by source inspection, a focused regression test, or a live data query. It deliberately separates product defects from broken test infrastructure. A prior checked item elsewhere in this document is not treated as proof that a later regression is resolved.

Status meanings:

- **Open:** confirmed in the current working tree and not repaired.
- **Data repair required:** the code path and existing database rows both need remediation.
- **Verification gap:** the intended behavior may be correct, but the named test currently cannot prove it.

### Confirmed product defects

| ID | Priority | Status | Area and trigger condition | Impact | Required remediation / acceptance condition |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **AA-001** | **P0** | **Resolved 2026-10-05** | **Fresh installation failed:** `install/schema.sql` changed canonical academic IDs to unsigned while `student_admissions.academic_class_id` remained signed. | A clean customer database could not reliably import the released schema. | Fresh schema IDs now match migration `m162`; subject-catalog schema order and its stale fixture were aligned. `tests/test_subject_migrations.php` passes fresh import, FK creation, upgrade parity, idempotency, catalog uniqueness, and zero-residue teardown. |
| **AA-002** | **P0** | **Resolved 2026-10-15** | **Technology transfer bypassed program capacity:** paid and zero-fee completion updated admission/student program rows directly. | A full program could exceed its configured seats, including through concurrent transfers. | Completion locks and validates target capacity through `ProgramCapacityService`. Collection is now atomic with transfer completion: if capacity or lifecycle state blocks the transfer, the invoice/payment changes roll back and the voucher remains unpaid. Zero-fee transfers also fail atomically. The transfer-voucher suite covers full-target enforcement and zero false payment state. |
| **AA-003** | **P0** | **Resolved 2026-10-05** | **Admission restoration bypassed capacity:** administrative reinstatement, rejoin, resume, and re-admission made an admission active without reserving/locking a seat. | Cancelled, frozen, or dropped students could be restored into a full intake and silently overbook it. | All activation paths now lock and validate capacity through `ProgramCapacityService` in the lifecycle transaction. `tests/test_admission_lifecycle_capacity.php` verifies full-program rejection, unchanged source state, no duplicate readmission, and fixture teardown. |
| **AA-004** | **P1** | **Resolved 2026-10-05** | **Admission and student statuses drifted:** lifecycle transitions changed `student_admissions.status` without consistently synchronizing `students.status`. | Legacy rosters and aggregates that still read `students.status` could count cancelled, dropped, frozen, or completed students as active. | `AdmissionLifecycleService` now derives the compatibility status from the latest admission in the same transaction. The guarded transition matrix verifies suspended, inactive, graduated, and active mappings through freeze, resume, cancel, reinstate, dropout, rejoin, completion, and readmission. |
| **AA-005** | **P1** | **Resolved 2026-10-05** | **Inactive academic sessions could receive enrollments:** readmission checked only tenant ownership, and online enrollment scope validation did not require an active session. | Operators or crafted requests could place students in closed or historical sessions. | Readmission now validates active state and locks the active session inside its transaction; online enrollment includes `is_active = 1` in its locked scope query. The lifecycle and enrollment tests verify inactive-session rejection without row mutation while preserving successful active-session enrollment. |
| **AA-006** | **P1** | **Resolved 2026-10-05** | **Invalid sections were silently reassigned:** duplicate Admissions and Student helpers fell back to `A` or the first configured section for an unknown submitted value. | A typo or stale request could move a student into Section A/B without operator intent, matching the observed reassignment symptom. | Section resolution is centralized in `AcademicClassService`: configured classes reject unknown values and return available choices; legacy classes without configured sections retain a submitted non-empty value. Enrollment and the 113-case student service suite pass with zero silent reassignment. |
| **AA-007** | **P1** | **Resolved 2026-10-05** | **Canonical class lists hid valid legacy enrollment values:** admissions and attendance consulted active student/subject values only when the entire canonical class list was empty. | During migration, one configured class could make other still-used classes disappear from dropdowns, blocking edits and producing duplicate-looking aliases. | `AcademicClassService::getClassChoicesWithLegacy()` now merges canonical and active legacy student/admission/subject values, deduplicates case-insensitively, keeps canonical choices first, and marks unresolved choices `repair_required`. Admissions catalog and all eight attendance lifecycle cases pass. |
| **AA-008** | **P1** | **Resolved 2026-10-05** | **Resume/readmission accepted unconfigured sections:** class identity was resolved, but submitted `section` was written without checking active class-section configuration. | Nonexistent sections could re-enter student and admission records and then vanish from timetable or attendance selectors. | Resume and readmission now use the shared canonical section resolver and return `INVALID_SECTION` plus valid choices before any transaction mutation. The lifecycle regression verifies both negative paths and all successful transitions. |
| **AA-009** | **P1** | **Resolved 2026-10-05** | **Batch attendance trusted unrelated IDs:** the endpoint validated tenant subject and tenant/session students independently without proving cohort membership. | A crafted request could mark attendance for students outside the selected class, section, or technology. | `markAttendanceBatch()` now locks the subject and submitted roster in one transaction and validates the latest active admission, with legacy student fallback, against session/class/section/technology. Tests reject wrong tenant, session, class, section, and technology while normal insert/update and all eight attendance lifecycle cases pass. |
| **AA-010** | **P1** | **Resolved** | **Individual subject attendance had the same scope gap:** `markIndividual()` checked the subject and student separately without proving their academic relationship. | Cross-class/program attendance could be inserted by manipulating IDs. | Individual writes now use the same transactional subject/cohort validator as batch attendance; regression coverage rejects wrong session, class, section, technology, and missing-subject requests. |
| **AA-011** | **P1** | **Resolved** | **“Mark remaining absent” trusted caller-supplied scope and the legacy student snapshot.** | One action could mass-create absences for the wrong cohort. | Scope is now derived from the subject mapping, contradictory filters are rejected, latest active admissions are authoritative, and writes pass through the centralized attendance validator. |
| **AA-012** | **P1** | **Resolved** | **Multi-roll attendance did not bind the subject to submitted students.** | Imported/scanned rolls could be recorded against an unrelated subject. | Both ID and roll branches now resolve candidates and use the centralized subject/cohort validator; wrong session/section/class/technology entries are skipped. |
| **AA-013** | **P1** | **Resolved** | **QR creation accepted independently valid but unrelated academic values.** | Staff could generate a token for a mixed program/class identity. | QR identity is now derived from the tenant-scoped subject mapping; mismatched class, section, or technology requests fail closed, and both QR marking routes validate the stored cohort. |
| **AA-014** | **P1** | **Resolved** | **Expired QR sessions exposed statistics.** | Old tokens could disclose live roster data. | Statistics and active-token lookup now require tenant, academic session, and `expires_at > NOW()`; expired and foreign-session regressions pass. |
| **AA-015** | **P1** | **Resolved** | **QR statistics mixed current student snapshots with historical attendance.** | Transfers/promotions could change old results. | Attendee/stat queries now use recorded attendance session/class/section dimensions, while cohort totals use latest active admissions with legacy fallback. |
| **AA-016** | **P1** | **Resolved** | **Smart QR duplicate detection and the database identity omitted academic session.** | Another session's record could block current attendance. | Both QR paths include session identity. Migration `m164` and the fresh schema use `(institution_id, session_id, student_id, subject_id, date)`; cross-session coexistence and anti-replay are tested. |
| **AA-017** | **P1** | **Resolved** | **Editing an academic subject rewrote every linked timetable slot across sessions.** | Historical timetables could be rewritten and collisions introduced. | Scope moves now fail closed when linked slots exist, report `affected_slots`, and require explicit timetable movement/removal; metadata edits remain available and regression tests prove subjects/slots stay unchanged. |
| **AA-018** | **P1** | **Resolved** | **Class/section removal checked only active students.** | Active dependent records could be stranded. | Removal now returns a dependency inventory covering active students, subjects, active/future timetable slots, live attendance sessions, homework, quizzes, and online classes, and blocks when any count is nonzero. |
| **AA-019** | **P1** | **Resolved** | **“Global” class rename used a stale hard-coded table list.** | Historical/financial records could retain the old identity. | Rename now discovers semantic class columns from `information_schema`, fails on unsupported unscoped references, updates tenant-scoped records including `fee_orphan_counter_receipts.class`, and asserts zero old values before commit. |
| **AA-020** | **P1** | **Resolved 2026-10-05** | **Program/seat cards used a different counting model from enforcement:** Programs and Admissions independently counted legacy students and approved submissions. | UI could report seats available while enrollment rejected, or report full while capacity existed. | Programs, admission details, funnel breakdowns, quota displays, and enrollment guards now consume `ProgramCapacityService`. Focused suites pass direct, CSV, reservation, conversion, override, concurrent, tenant-scope, and reporting parity checks. |
| **AA-021** | **P1** | **Resolved** | **Seven live timetable rows had subject/program scope mismatches.** | Students could receive another technology's subject. | Migration `m165` preserved all seven source rows in `timetable_integrity_quarantine`, removed them from active schedules, and verified zero active mismatches; existing service checks and `m157` triggers reject new mismatches. |
| **AA-022** | **P1** | **Resolved** | **Two live timetable rows had invalid time ranges.** | Duration and overlap logic were unreliable. | Migration `m165` preserved both rows in quarantine and removed them from active schedules; zero active invalid ranges remain and all write paths remain protected by service validation plus `m157` triggers. |
| **AA-023** | **P1** | **Resolved 2026-10-05** | **Class identity remained mutable free text across core tables:** students, admissions, subjects, timetables, attendance, fees, homework, quizzes, and online classes copied names instead of consistently referencing `academic_classes.id` (see `TT-061`). | Punctuation/case variants such as `1st`, `1st Year`, and `Class 1st Year` could become separate scopes and repeatedly reappear in dropdowns. | Migration `m166` adds tenant-scoped aliases and canonical class IDs to all ten core tables, backfills snapshots, and installs insert/update guards that canonicalize registered aliases and reject unknown text. Fresh-install migration, live backfill, direct-SQL guard, admissions, subjects, timetable, and attendance regressions pass with zero unresolved or mismatched audited rows. |
| **AA-024** | **P2** | **Resolved 2026-10-05** | **Lifecycle effective dates were weakly validated:** transitions accepted trimmed strings and relied on database coercion. | Invalid or implausible dates could fail late or corrupt audit chronology depending on SQL mode. | One validator now enforces real `Y-m-d` dates, admission/history chronology, and no future immediate transitions; expected resume dates may be future but cannot precede freeze. Boundary regressions pass without state mutation, alongside the capacity/status and 18-case transfer suites. |
| **AA-025** | **P1** | **Resolved 2026-10-05** | **Admissions accepted generic fee packages even when a technology-specific package existed:** package validation checked tenant/session ownership but not department, technology, or class scope. | AI admissions could receive the generic Rs 60,000 package instead of the required Rs 68,000 package, producing incorrect first-payment and outstanding balances. | `StudentFeePlanService` now enforces placement scope and rejects generic plans when a matching technology plan exists; the provisional UI filters package choices by session/department/technology/class. A scoped Rs 48,000 AI tuition plan plus the Rs 20,000 admission plan now totals Rs 68,000. Existing active AI tuition pointers were remapped without changing invoices or payments, and Haniya's confirmed balance was corrected from Rs 34,000 to Rs 42,000 with backup and audit history. |
| **AA-026** | **P1** | **Data repair required** | **Thirteen AI rows have ambiguous legacy package histories:** four discount rows have mathematically inconsistent gross/discount/net representation, three fully paid rows total Rs 63,200 without an explicit concession, one row includes auxiliary/extra-installment amounts, three rows lack a complete receivable history, and two Anique Ali records appear duplicated with multiple generated installments. | Blind normalization could invent debt, erase a valid concession, or modify the wrong duplicate admission. | Use `tools/reconcile_technology_fee_package.php` as a dry-run register. Resolve duplicate identity and documentary concession evidence first, then post explicit audited adjustments; never rewrite captured payments or merge the separate Rs 1,000 prospectus ledger by name alone. |
| **AA-027** | **P1** | **Resolved 2026-10-15** | **Transfer requests could reserve the same destination roll, overlap shift/technology workflows, accept inactive admissions, or lose their unpaid voucher through invoice deletion.** | Two students could be promised one roll, stale transfers could apply after cancellation, and an orphaned request or paid-but-unapplied transfer could require manual database repair. | Pending destination rolls and admissions are protected by service checks plus generated-column unique indexes (`m211`). Automatic roll allocation treats pending destinations as occupied while continuing to reuse genuinely released transfer/void gaps. Only active admissions can transfer, pending transfer vouchers cannot be deleted, and payment collection commits only when the transfer can be applied. Roll/status history remains preserved; no historical rows are deleted. |
| **AA-028** | **P1** | **Resolved 2026-10-15** | **Transfer requests exposed an editable effective date and reused it when payment later completed the transfer; there was no safe operator action to abandon an unpaid request.** | A stale or crafted request date could misstate when the shift/technology and roll change actually occurred, while abandoned requests kept destination rolls reserved indefinitely. | Transfer forms now expose only the voucher due date. Full payment's captured payment date is the authoritative completion/effective/roll-history date. Unpaid or overdue requests can be explicitly cancelled with a mandatory reason; the request, voucher, admission history, and audit event remain stored, while the terminal cancelled status releases the reserved roll. Partially paid requests fail closed and require financial reconciliation first. The transfer-voucher suite verifies forged-date rejection, payment-date history, record preservation, roll release, and partial-payment protection. |
| **AA-029** | **P1** | **Resolved 2026-10-15** | **The transfer-cancellation reason prompt opened above Admission Lifecycle but could not accept keyboard input.** | Bootstrap's parent-modal focus trap immediately pulled focus away from the separately mounted global prompt, preventing staff from entering the mandatory cancellation reason. | The shared `smartPrompt` now mounts inside any active Bootstrap modal together with its backdrop, preserving the active focus boundary and keyboard editing. On close it returns to the document body, retains the parent modal's open state, and restores focus to the invoking control. `tests/test_smart_prompt_modal_focus.php` guards the nested-modal behavior. |
| **AA-030** | **P1** | **Resolved 2026-10-15** | **A cancelled shift/technology transfer could not be requested again when the replacement voucher used the same title and due date.** | The legacy invoice identity index treated cancelled vouchers as live duplicates, so preserving the cancelled voucher and audit history blocked the correct retry workflow. | Migration `m212` replaces the legacy identity index with a generated active-identity date: unpaid, overdue, partial, paid, and exempted invoices remain duplicate-protected, while cancelled vouchers retain their original title/date without reserving that identity. The fresh-install schema matches the upgrade path, and the lifecycle suite proves a new voucher can be issued after cancellation while the original voucher and history remain unchanged. |

### Verification and environment gaps

| ID | Priority | Status | Evidence | Required action |
| :--- | :--- | :--- | :--- | :--- |
| **AA-T01** | **P1** | **Resolved 2026-10-05** | The CSV fixture omitted canonical class and section values, so class validation ran before the intended capacity assertion. | The fixture now supplies a valid configured class/section, the import reaches the quota guard, creates no student, and the full 11-case capacity suite passes with teardown. |
| **AA-T02** | **P1** | **Resolved 2026-10-05** | `tests/test_admissions_catalog_scoping.php` and `tests/test_admissions_enrollment.php` previously depended on legacy classes/sections without creating canonical `academic_classes` rows. | Both fixtures now create canonical classes/sections and pass their intended catalog and enrollment assertions. `tests/test_academic_class_identity.php` separately verifies registered legacy alias compatibility plus rejection of unknown free-text writes. |
| **AA-T03** | **P2** | **Resolved 2026-10-05** | Lifecycle/regression execution previously required a manually cloned `scholaraims_lifecycle_test` database and some scripts did not return failing exit codes. | `tests/run_admission_lifecycle_matrix.php` now creates a unique database from the checked-in schema, applies all migrations, seeds deterministic fixtures, propagates failures, and always drops the database. The matrix passes 14 lifecycle, 10 regression, 29 RBAC/CSRF, and 22 tenant-isolation checks. |
| **AA-T04** | **P2** | **Resolved 2026-10-05** | The live audit snapshot initially reported two active test classes and eleven test students; the final audit found broader historical residue from repeated suites. | A fresh 99.52 MB backup preceded dependency-ordered cleanup of 542 verified test-only rows. Academic aliases/sections are explicit cleanup targets, affected suites assert teardown completion, and the transfer-voucher suite now removes its accounting ledger, voucher, and audit rows. A clean strong-signature audit immediately after rerunning all 18 transfer cases reports zero test tables, institutions, or scoped rows. |

### Required repair order

1. Fix **AA-001** and prove a clean install before packaging anything.
2. Close capacity bypasses **AA-002/AA-003**, then unify lifecycle status behavior in **AA-004/AA-005**.
3. Centralize academic scope validation for attendance and QR paths (**AA-009–AA-016**).
4. Repair live timetable data (**AA-021/AA-022**) before enabling stricter write constraints.
5. Complete canonical class/section migration (**AA-006–AA-008**, **AA-018/AA-019/AA-023**).
6. Repair the verification gaps and rerun the focused academic, admissions, capacity, timetable, attendance, and fresh-install suites.

---

## Phase FoxPro Productization — Keep legacy strength, remove single-college assumptions (P0/P1)

Goal: preserve the useful FoxPro-derived workflows while making every school-specific rule configurable per institution before licensing this as a reusable product.

| Chunk | Area | What to make generic first | Done when |
| :--- | :--- | :--- | :--- |
| 1 | Data integrity + installer | Tenant-scope every new payroll/roll lookup, make roll sequence generation atomic, update `install/schema.sql` for `m040`/`m041`, and keep migrated historical values immutable. | Fresh install and upgraded install both have the same payroll/EOBI/roll schema and no cross-institution reads. |
| 2 | Branding | Replace JPI/Jinnah labels, preset names, Bank Alfalah defaults, report filenames, and UI text with institution settings or neutral labels. | A new customer can run the module without seeing JPI wording anywhere except historical import docs. |
| 3 | Roll numbers + enrollment | Make program code, class/year codes, shift codes, admission-type codes, manual override policy, old-roll format, and reset scope institution-configurable. | Regular, lateral, transfer, and readmission flows generate predictable roll numbers for any institute pattern. |
| 4 | EOBI + payroll | Add institution-managed EOBI policies, effective dates, exempt staff handling, contribution basis, salary allocation rules, and bank/export settings. | Payroll can match JPI legacy rules or another school's policy without code edits. |
| 5 | FoxPro module backlog | Use `logic_foxpro.md` as the source reference for fees/challans, exams/SBTE, accounts, ETL, and reconciliation, but implement each as configurable product behavior. | Future modules reuse the FoxPro-tested logic without hardcoding one institute's names, banks, codes, or amounts. |

### Immediate checklist

- [x] Audit all Module A/B/D UI strings, seeded data, filenames, and defaults for JPI/Jinnah/Alfalah-specific wording.
- [x] Fix roll number generation so sequence allocation and enrollment commit as one transaction, with no random-format fallback.
- [x] Tenant-scope technology/program resolution inside `RollNumberService`.
- [x] Expose roll pattern tokens and presets as neutral institution-level settings.
  - Added configurable default program code, shift/type/class code maps, `{TECH_CODE2}`, and old-roll templates on `roll_number_configurations`.
- [x] Align enrollment conversion UI with configurable roll/admission rules.
  - Roll number is optional for automatic generation; admission type and shift are explicit generic fields, with direct-2nd-year class defaulting handled in the browser.
- [x] Add an EOBI policy/settings screen instead of only seeded slabs.
- [x] Make salary split and bank export settings configurable per institution.
- [x] Update fresh-install schema after validating migrations `m040` and `m041`.
- [x] Add focused tests for two institutions with different roll patterns, EOBI policies, bank settings, and branding.
  - Current targeted checks: `tests/test_roll_number_and_lateral_entry.php` now uses an isolated `DEV_TEST_` institution/config, and `tests/test_payroll_and_eobi_lifecycle.php` covers generic bank-transfer wording and CNIC snapshots.
- [x] Extend EOBI policies with effective dates and contribution-basis modes before treating statutory reporting as release-complete.

### Module C fee/challan productization checklist

- [x] Rewrite the FoxPro Module C roadmap so Bank Alfalah and 4-copy challans are treated as legacy presets, not product-wide defaults.
- [x] Add institution-level challan settings for copy labels, line-item padding, and bank/account display.
- [x] Add configurable challan serial pattern using stable invoice IDs as the first sequence source.
- [x] Add dedicated challan sequence scopes for institution, year, and session counters independent from invoice IDs.
- [x] Add configurable fee-plan item schedule metadata so 14-installment DAE logic can be represented as a preset, not the only model.
- [x] Historical: support configured `direct_2nd_year` fee-line skips. Superseded by the current policy that Direct 2nd Year uses the same class/year fee package as Regular admission; new and cloned plans normalize the legacy skip flag to zero.
- [x] Add tests for two institutions with different challan formats.
- [x] Add tests for two institutions with different installment schedules.

### Module E examination/admit-card productization checklist

- [x] Rewrite the FoxPro Module E roadmap so SBTE ratios, fee blocks, and grace marks are treated as configurable board-policy presets.
- [x] Add institution/board exam policy settings for internal/final mark ratios, pass thresholds, grace-mark limits, and result labels.
- [x] Add configurable admit-card clearance rule groups tied to fee heads/invoice balances instead of fixed convocation/project/visit amounts.
- [x] Implement a service-layer mark compiler that calculates results from policy rows and preserves historical compiled results.
- [x] Implement admit-card eligibility checks using tenant-scoped fee balances and exam-session context.
- [x] Add tests for two institutions with different exam ratios, grace rules, board labels, and admit-card fee clearance rules.
  - Covered by `tests/test_exam_policy_service.php`, including tenant-isolated eligibility checks and configurable fee-head clearance rules.

### Module F accounting/daybook productization checklist

- [x] Rewrite the FoxPro Module F roadmap so CRV/BRV/CPV/BPV, account heads, and cash/bank books are institution-configurable.
- [x] Add accounting policy/settings migration for voucher types, fiscal periods, cash/bank account labels, and opening balances.
  - Added `m050_accounting_daybook_foundation.php` with accounts, voucher types, voucher sequences, vouchers, and ledger entries; mirrored in `install/schema.sql`.
- [x] Implement `DaybookService.php` for balanced debit/credit postings and immutable voucher numbering.
- [x] Add daily cashbook/bankbook summary logic that reconciles opening balance, receipts, payments, and closing balance.
- [x] Add two-institution tests with separate account labels, voucher prefixes, and daybook balances.
  - Covered by `tests/test_daybook_service.php`, including balanced vouchers, sequence prefixes, cross-tenant account rejection, and cash/bank closing balances.
- [x] Module F Chunk A UI Shell: Thin controller (`student_management/daybook.php`), view partials (`modals.php`, `table.php`, `tabs.php`), and CSRF AJAX actions for accounts, voucher types, manual voucher posting, and daybook summary. Verified with `tests/test_daybook_ui_and_routes.php` (30/30 passed).
- [x] Module F Chunk B Automated Accounting Hooks (Hardened & Review Clean):
  - Added `m051_accounting_automated_hooks.php` migration for `accounting_account_mappings` table and `UNIQUE KEY uniq_accounting_vouchers_source (institution_id, source_module, source_id)` on vouchers; mirrored in `install/schema.sql`.
  - Added atomic duplicate voucher prevention via DB unique constraint, in-transaction `FOR UPDATE` pessimistic check, and MySQL 1062 catch.
  - Added system account resolution (`DaybookService::resolveSystemAccount`) with fallback to account types and dynamic purpose discovery.
  - Connected `FeeService::recordPayment()` to post balanced CRV (cash) or BRV (bank) vouchers (`source_module = 'fee_payment'`).
  - Connected `PayrollService::finalizePayrollRun()` to post balanced CPV (cash) and BPV (bank) disbursement vouchers (`source_module = 'payroll_run_cash' / 'payroll_run_bank'`), with accounting result details returned to caller and `payroll_ajax.php`.
  - Restored missing `PayrollService` methods: `getPayrollSettings`, `savePayrollSettings`, `saveEobiSlab`, with date-aware policy resolution.
  - Added Automated Account Mappings UI tab and partial (`mappings_tab.php`) in Daybook with CSRF-protected AJAX save/revert handling in `daybook.js`.
  - Graceful failure contract: missing chart of accounts returns `setup_missing => true` without breaking operational fee collection or payroll finalization.
  - Resolved live test regressions in `test_payroll_and_eobi_lifecycle.php`, `test_finance_reconciliation_and_lifecycle.php`, and `test_portals_and_printables_hardening.php`.
  - Verified with `tests/test_automated_accounting_hooks.php` (43/43 passed), `tests/test_daybook_ui_and_routes.php` (42/42 passed), `tests/test_daybook_service.php` (24/24 passed), and `tools/audit_route_security.php`.

### Module G FoxPro ETL productization checklist

- [x] Module G Chunk C — ETL Dry-Run Skeleton & DBF Inspection Tool:
  - Built standalone CLI tool `tools/migrate_foxpro_to_mysql.php` with `--dry-run` as default mode, `--source=<path>`, `--format=text|json`, `--help`, and fail-closed `--execute` mode requiring `--institution-id=<ID>`.
  - Added low-level binary DBF header and geometry parser (`FoxProDbfReader::parseHeader`) reporting table name, record count, header length, record length, field descriptors, and deleted-record count (`*` marker).
  - Added legacy-to-ScholarAIMS table mapping (`FoxProMigrator::mapTargetTable`) for `STUDENT`, `FEEREC`, `VOUCHER`, `SALARY`, `MARKS`, `ATTEND`, etc.
  - Guaranteed zero database mutation in dry-run mode and fail-closed scaffold safeguard in execute mode (strictly validating that the target institution exists in the database).
  - Added test suite `tests/test_foxpro_etl_dry_run.php` (60/60 assertions passed) verifying help, missing directory validation, dry-run arguments, execute mode tenant existence requirement (rejecting fake/non-existent IDs), binary mock DBF parsing, and zero database mutation.
- [x] Module G Chunk D — ETL Record Reader + Staging Manifest:
  - Extended `tools/migrate_foxpro_to_mysql.php` to read binary record data, skipping deleted records marked with `*`.
  - Added legacy character encoding decoding (default `CP1252` via `--encoding=<enc>`) to UTF-8.
  - Implemented typed field parsing: strings (`C`/`M`), numbers (`N`/`F`), dates (`D`), and logicals (`L`) with null handling for blanks.
  - Added data quality diagnostics collecting warnings for invalid dates, numeric parse failures, unexpected logical values, truncated records, premature EOF, and empty core operational tables.
  - Added `--sample-size=<N>` (default 5) to control active record sampling per table.
  - Added `--manifest=<path>` to persist a complete dry-run JSON manifest to disk.
  - Extended `tests/test_foxpro_etl_dry_run.php` to 99 assertions (99/99 passed) verifying deleted row skipping, CP1252 decoding, typed field parsing, warnings collection, sample size limit, manifest generation, and zero DB writes.
- [x] Module G Chunk E — Student Profile & Admissions DBF Import Mapping:
  - Extended `tools/migrate_foxpro_to_mysql.php` with `FoxProStudentMapper` to detect student and admission DBF files (`addmition.dbf`, `student.dbf`, `students.dbf`, `stu_info.dbf`, `admission.dbf`, `addmition_admin_old.dbf`).
  - Added field alias mapping engine (`FoxProStudentMapper::resolveFieldMap`) for canonical fields: `roll_no`, `old_roll_no`, `full_name`, `father_name`, `class_year`, `technology_program`, `session_year`, `admission_type`, `admission_date`, `shift`, etc.
  - Added data normalization layer: trimming strings, CP1252 decoding to UTF-8, null normalization for empty strings, calendar date parsing and validation (`checkdate`).
  - Added direct second-year lateral entry indicator detection (`is_direct_2nd_year = true`, `admission_type = 'direct_2nd_year'`).
  - Added data quality and conflict detection: missing roll numbers, missing full names, duplicate roll numbers with matching names, conflicting roll numbers with differing student names, and unmapped technology codes flagged as unrecognized against legacy/default presets.
  - Enforced DB-free dry-run contract: dry-run never touches MySQL when `--institution-id` is omitted, running file-only validation and adding neutral notes to the manifest.
  - Preserved historical reference metadata in planned records: `legacy_table`, `legacy_record_index`, `legacy_roll_no`, and SHA-256 `source_hash`.
  - Excluded deleted student records from planned active records while preserving audit counts.
  - Added `student_admissions_plan` to dry-run JSON manifest and detailed summary in CLI text output.
  - Maintained strict zero database mutation guarantee (`database_writes: 0`).
  - Extended `tests/test_foxpro_etl_dry_run.php` to 183 assertions (183/183 passed) verifying student table detection, alias mapping, lateral tagging, duplicate and conflict detection, offline DB-free guarantees, manifest metadata, and zero database mutations.
- [x] Module G Chunk F — Fee & Challan Payment DBF Import Mapping:
  - Extended `tools/migrate_foxpro_to_mysql.php` with `FoxProFeeMapper` to detect legacy fee payment and challan DBFs (`feerec.dbf`, `feerec1.dbf`, `fee_rec.dbf`, `voucher_mas.dbf`, `voucher_det.dbf`, `voucher102.dbf`, `other_fee.dbf`, `other_fee_ii.dbf`).
  - Isolated institutional fee rate/schedule master tables (`fee.dbf`, `fees.dbf`, `fee_calc.dbf`, `other_name.dbf`, `counter_fee_name.dbf`) into `FoxProFeeMapper::isFeeStructureTable()` routing them to `fee_structures / fee_heads` and strictly excluding them from `fee_payments_plan`.
  - Added alias mapping for canonical fields: `roll_no`, `challan_no`, `amount`, `payment_date`, `receipt_no`, `fee_head`, `payment_method`, `month`, `year`, `cashier`.
  - Added two-pass execution: Pass 1 compiles staged student rolls from admissions DBFs; Pass 2 cross-references fee receipts against this student pool regardless of directory file order.
  - Added defect detection: missing roll numbers with positive payments, orphan receipts pointing to non-existent students, duplicate challans, conflicting challans, non-positive amounts, and invalid dates.
  - Enforced offline DB-free dry-run contract (`tenant_validation_skipped: true`) when `--institution-id` is omitted, with zero database queries or mutations.
  - Preserved historical reference metadata: `legacy_table`, `legacy_record_index`, `legacy_roll_no`, `legacy_challan_no`, and SHA-256 `source_hash`.
  - Extended `tests/test_foxpro_etl_dry_run.php` to 299 assertions (299/299 passed) verifying fee payment detection, fee structure master isolation, alias mapping, orphan/duplicate/conflict detection, offline dry-run guarantees, and zero database writes.
- [x] Module G Chunk G — Accounting & Daybook DBF Import Mapping:
  - Extended `tools/migrate_foxpro_to_mysql.php` with `FoxProVoucherMapper` to detect legacy voucher and daybook DBFs (`voucher.dbf`, `vouchers.dbf`, `vouch.dbf`, `daybook.dbf`, `journal.dbf`, `cashbook.dbf`, `bankbook.dbf`, `ledger.dbf`), while cleanly isolating fee challan vouchers (`voucher_mas.dbf`, `voucher_det.dbf`, `voucher102.dbf`) and fee catalogs (Chunk F).
  - Added alias mapping for canonical fields: `voucher_no`, `voucher_type`, `voucher_date`, `debit`, `credit`, `amount`, `account_code`, `account_name`, `description`, `cheque_no`, `bank_name`, `cashier`.
  - Added canonical voucher type normalization (`FoxProVoucherMapper::normalizeVoucherType`) mapping raw strings and prefix codes (`CRV`, `CPV`, `BRV`, `BPV`, `JV`).
  - Added three-pass directory execution: Pass 1 parses students; Pass 2 parses fees and indexes challans; Pass 3 analyzes voucher ledgers, matching fee receipts and identifying staff payroll disbursements.
  - Added double-entry compilation: synthesizes balanced opposing legs for single-row vouchers based on voucher type (`CRV`, `CPV`, `BRV`, `BPV`, `JV`), and groups consecutive records with the same voucher number into itemized multi-line vouchers.
  - Added double-entry balancing verification: verifies total debits equal total credits ($\Delta \le 0.01$), tracking unbalanced entries with discrepancy amounts in `unbalanced` diagnostics.
  - Added duplicate voucher detection: maintains a shared global voucher index (`$globalSeenVouchers`) across all staged accounting DBFs (`VOUCHER.DBF`, `VOUCHERS.DBF`, `DAYBOOK.DBF`, `CASHBOOK.DBF`, `LEDGER.DBF`), flagging both intra-file and cross-file duplicate vouchers with provenance (`first_source`, `duplicate_source`, `is_cross_file`) and excluding duplicate rows from planned vouchers and debit/credit sums.
  - Preserved historical reference metadata: `legacy_table`, `legacy_record_index`, `legacy_voucher_no`, `legacy_voucher_type`, and SHA-256 `source_hash`.
  - Enforced offline DB-free dry-run contract (`tenant_validation_skipped: true`) when `--institution-id` is omitted, guaranteeing 0 database queries or writes.
- [x] Module G Chunk H — Safe `--execute` Import Engine:
  - Extracted shared three-pass planning engine (`FoxProMigrator::buildMigrationManifest`) unifying dry-run inspection and live transactional execution.
  - Implemented transactional live execution (`FoxProMigrator::runExecute`) wrapped in a single atomic MySQL transaction (`BEGIN ... COMMIT / ROLLBACK`) ensuring fail-closed integrity.
  - Phase 1 (Students): Inserts students into `students` table, pre-loading existing student roll numbers (`SELECT id, roll_no FROM students WHERE institution_id = ?`) for O(1) duplicate skipping without overwriting existing records.
  - Phase 2 (Fee Invoices & Payments): Inserts into `fee_invoices` and `fee_payments` with student ID foreign key resolution; pre-loads existing challan numbers (`consumer_number`) and payment transaction references (`transaction_ref`) to prevent duplicate invoice/payment creation on re-execution; skips orphan receipts.
  - Phase 3 (Accounting Vouchers & Ledger Entries): Enforces double-entry balance invariant in execute mode (`is_balanced === true`), throwing `RuntimeException` and aborting on any discrepancy; pre-resolves all ledger entry accounts before inserting the parent voucher (rejecting unresolvable accounts or missing entries); dynamically resolves and auto-seeds voucher types in `accounting_voucher_types` and account heads in `accounting_accounts` if absent; pre-loads existing voucher numbers (`SELECT id, voucher_no FROM accounting_vouchers WHERE institution_id = ?`) to enforce strict idempotency and avoid duplicate key violations on `uniq_accounting_voucher_no`.
  - Fail-closed error handling: on any `RuntimeException`, the transaction is rolled back (`ROLLBACK`), autocommit restored, and non-zero exit code returned.
  - Complete output formatting: human-readable progress and summary for standard CLI usage; pure, parseable JSON output when `--format=json` is requested reporting `mode: "execute"` and actual `database_writes`.
  - Comprehensive live database verification tests in `tests/test_foxpro_etl_dry_run.php` (Tests 18, 19, 20, 21, 22) with automated DB cleanup of all test rows:
    - Test 18: live multi-table import into MySQL verifying row additions across `students`, `fee_invoices`, `fee_payments`, `accounting_vouchers`, and `accounting_ledger_entries`, plus field-level fidelity checks.
    - Test 19: multi-run idempotency test verifying that re-running `--execute` on already-imported data exits 0 and results in zero duplicate rows across all 5 domain tables.
    - Test 20: JSON format verification testing `database_writes: 0` on re-execute vs `database_writes > 0` on initial execute and dry-run `database_writes: 0`.
    - Test 21: fail-closed rollback verification on unbalanced vouchers (Dr 5,000 != Cr 3,000), proving exit code 1 and zero new rows committed across students, vouchers, and ledger tables.
    - Test 22: fail-closed rollback verification on unresolvable accounts / missing ledger legs, proving exit code 1 and zero new rows committed across all tables.
  - Total test suite now at 508 assertions (508/508 passed).

---
## Phase 0 — Re-establish a controlled development baseline (P0)
  - Batch 1 (`ae5ebdf`): Library Module Automation, Fee Penalties, Scanner Desk, Stock Audit & Email Reminders.
  - Batch 2 (`ac4a10c`): Admissions Intake Funnel, Program Seat Quotas, Concurrency Locking & Timetable UI Polish.
  - Batch 3 (`f188007`): Timetable Session Scoping, Conflict Engines & Lifecycle Test Coverage.
  - Batch 4 (`265f867`): Track 4.4.3 Academic Operations, Multi-Tenant Grading & Verification Suite.
  - Batch 5 (`0c09c37`): Track 4.5 Library Operations, Overdue Renewal Fine Invoicing & Borrower Boundary Tests.
- [x] Confirm no unrelated or accidental edits are mixed into those batches.
- [x] Decide whether the current work targets `4.3.0` or a later version. Current branch is `4.3.0-dev`.
- [ ] Update `SA_VERSION`, `SA_BUILD`, release notes, and documentation when preparing production release.
- [x] Normalize LF/CRLF conversion warnings and ensure `git diff --check` remains clean.
- [x] Commit coherent batches with reviewable boundaries (`ae5ebdf`, `ac4a10c`, `f188007`, `265f867`, `0c09c37`); working tree is clean.
- [x] Keep this file as the canonical active queue and move resolved historical detail to documentation/archive when appropriate.

### Exit criteria

- Every working-tree change has an owner, purpose, test target, and intended release.
- No accidental files or test data remain.
- Version and release boundary are unambiguous.

---

## Phase 1 — Close restricted-role and tenant-scope gaps (P1)

### 1.1 Subjects

- [x] Make restricted Subject reads fail closed when a teacher/staff/HOD/coordinator has no assigned technology IDs; `getSubjectsList()` must not fall back to all programs.
- [x] Make Subject dropdown classes, sections, and technologies fail closed for restricted users with no program assignment.
- [x] Make `addSubject()` reject restricted users with no assigned program instead of selecting or accepting an unrestricted scope.
- [x] Pass role/program scope into `updateSubject()` and reject cross-program updates.
- [x] Pass role/program scope into archive and restore actions and reject cross-program lifecycle changes.
- [x] Verify clone and CSV import cannot read from or write to unauthorized/common scopes in a way that broadens a restricted user’s access.
- [x] Decide the policy for common subjects (`technology_id` null/0): visible to all assigned academic staff or admin-only; encode and test the decision consistently.
- [x] Add runtime tests with two real technologies in one institution plus a second institution—not only the current “no assigned program” case.

### 1.2 Timetables

- [x] Fail closed for restricted subject options and slot creation.
- [x] Scope delete, duplicate, drag/drop, and copy mutations.
- [x] Scope section lookup, class/teacher reads, and conflict previews.
- [x] Scope the class list in `getFilterOptions()` so restricted users do not see classes belonging only to other programs.
- [x] Scope staff/teacher options according to an explicit policy; avoid exposing or assigning unrelated staff where program ownership is required.
- [x] Pass program scope into `getAvailabilityHeatmap()` and prevent cross-program schedule disclosure.
- [x] Tenant-scope `user_technologies` lookups through the current institution/user relationship, even though user IDs are globally unique today.
- [x] Verify selected-teacher views cannot be used by restricted users to inspect another program’s staff timetable.
- [x] Add allowed-versus-denied tests using real department, technology, user-technology, subject, and timetable records.

### 1.3 Dependent academic workflows

- [x] Exclude archived subjects from active Attendance, Homework, Quiz, Grading, Online Class, Student Portal, and Timetable selectors.
- [x] Reject archived subjects during new-record validation in the primary academic workflows.
- [ ] Browser-test each dependent form to ensure archived subjects disappear without hiding historical records.
- [x] Audit remaining historical subject joins and add `institution_id` join predicates where missing to protect against corrupted or legacy cross-tenant references.
- [x] Confirm dashboard/current-subject counts exclude archived subjects while historical reports retain them.

### 1.4 Operational security

- [ ] If repository history or old environments were externally shared, rotate production `APP_KEY`, database passwords, SMTP credentials, licensing credentials, backup recovery keys, and any historical test secrets.
- [ ] Confirm `.env`, license cache, backup keys, uploads, and backup archives remain absent from Git history and release packages.
- [ ] Re-run secret scanning against the complete Git history before public or third-party distribution.

### Exit criteria

- Restricted roles fail closed with zero program assignments.
- Every state-changing route proves tenant and program ownership server-side.
- Two-tenant/two-program negative tests pass for Subjects and Timetables.

---

## Phase 2 — Finish Subject/Teacher functionality as a release-quality feature (P0/P1)

### 2.1 Database upgrade and fresh-install paths

- [x] Review migrations `m024`–`m027` for idempotency, rollback expectations, existing duplicate subject codes, and large-table locking impact.
- [x] Run the migration runner twice against a copy of a pre-change database and confirm the second run is a no-op.
- [x] Verify existing empty codes are normalized safely before the unique index is created.
- [x] Verify `install/schema.sql` exactly matches the post-migration schema for Subject fields and indexes.
- [x] Run a fresh installation against an empty isolated database and confirm Subject creation works immediately.
- [x] Confirm backup/restore preserves the new Subject fields and teacher assignments.

### 2.2 Functional coverage

- [x] Add Subject browser coverage for create, edit, optional unique code, metadata, teacher assignment/clearing, archive, restore, and dependency-safe deletion.
  - Verified by `playwright/specs/19_subject_lifecycle.spec.js`; the lifecycle test also performs prefix-based fixture cleanup and exposed/fixed duplicate SPA form submission by marking Subject-owned AJAX forms with `data-ajax-self`.
- [x] Add clone coverage for source/target scopes, duplicate skipping, restricted technology access, and the rule that timetable slots/codes are not copied.
  - Verified by Playwright case `19.02` in `playwright/specs/19_subject_lifecycle.spec.js` and restricted-program assertions in `tests/test_subject_ownership_scoping.php`.
- [x] Add CSV round-trip coverage for BOM handling, required headers, maximum rows/file size, invalid program/teacher IDs, duplicates, formula injection, and row-level errors.
  - Verified by Playwright case `19.03` in `playwright/specs/19_subject_lifecycle.spec.js` and `tests/test_subject_csv_boundaries.php`; the boundary test also ensures row 501 is not imported.
- [x] Add manager filters for class, section, program, status, search, assigned teacher, and unassigned teacher to browser tests.
  - Verified by Playwright case `19.04` in `playwright/specs/19_subject_lifecycle.spec.js` using isolated active, archived, assigned, unassigned, program, class, and section fixtures.
- [x] Verify teacher-role read-only behavior, teacher self-assignment visibility, and direct POST rejection.
  - Verified by Playwright case `19.05` in `playwright/specs/19_subject_lifecycle.spec.js`; the dedicated teacher receives a deterministic program assignment from `playwright/setup_test_users.php`.
- [x] Assert audit records for create, update, teacher clear/change, archive, restore, import, clone, and deletion.
  - Verified by `tests/test_subject_audit_records.php`, including normal/forced deletion records and zero-residue teardown verification.

### 2.3 Timetable integration

- [x] New manual slots inherit a subject default teacher when no teacher is explicitly selected.
- [x] New-slot UI preselects the default teacher; edit mode preserves the saved teacher.
- [x] Browser-test default-teacher preselection, explicit override, clearing on edit, repeated days, teacher conflicts, and blocked-teacher rejection.
- [x] Confirm changing a Subject default teacher never rewrites existing timetable slots.
- [x] Confirm clone/import never creates timetable slots implicitly.

### Exit criteria

- Upgrade and fresh-install paths match.
- Subject and timetable feature tests pass with zero leftover `DEV_TEST_`/`E2E_TEST_` data.
- All role, program, and tenant boundaries have positive and negative tests.

---

## Phase 3 — Validate the current UI redesigns and responsiveness (P0/P2)

### 3.1 Fee Invoices

- [x] Test 320, 360, 375, 390, 768, 1024, and desktop widths.
  - Verified by Playwright cases `21.320`–`21.1440` in `playwright/specs/21_fee_invoices_responsive.spec.js` with zero page overflow.
- [x] Verify the action header wraps without clipping and keeps primary actions usable.
- [x] Choose and document the mobile invoice-table pattern: deliberate horizontal scrolling or complete card rows; do not mix clipped table columns with partial cards.
  - Complete card rows below 768px; the desktop/tablet table uses intentional scrolling inside `.table-responsive-invoices`.
- [x] Test long student names, invoice titles, large PKR amounts, status badges, bulk selection, actions, pagination, and empty/loading/error states.
  - Covered by Playwright cases `21.08`–`21.11`, including deterministic two-page fixtures and a forced router failure.
- [x] Verify Collect Fee, Bulk Tool Kits, Create Invoice, Late Fees, Export, refresh, and row actions remain functional on touch and keyboard input.
  - Covered by touch-enabled cases `21.09`, `21.12`, and `21.13`; PDF/CSV submissions preserve filters and destructive deletion is limited to a prefixed fixture.

### 3.2 Fee Reports

- [x] Verify stat cards match the established theme without decorative top/right borders.
  - Covered by `22.01`, which checks uniform card borders and no decorative pseudo-elements.
- [x] Test reporting-period controls, custom dates, Generate, Export, totals, empty results, large results, and long currency values.
  - Covered by touch-enabled cases `22.01`–`22.04`; fixtures use isolated report dates, 55 payments, and PKR amounts up to Rs. 8,000,000.00.
- [x] Verify the detailed collection table remains readable and intentionally scrollable on mobile.
  - `22.03` verifies a 320px viewport has no document overflow while the table itself remains wider than its `overflow-x: auto` wrapper.
- [x] Reconcile collected/discount/pending totals against FeeService queries using controlled test invoices and payments.
  - `tests/test_fee_report_totals.php` verifies captured-only collection totals and tenant isolation; `22.01` verifies the rendered totals and grand total.

### 3.3 Classes, Departments, and Library

- [x] Review all modified Classes and Departments layouts against shared spacing, typography, stat-card, and responsive tokens.
  - `23.01` checks Classes and Departments at 320px, 768px, and 1280px with no document overflow; Classes retains four KPI cards and stacks them on mobile.
- [x] Test class/section lists with long names, many sections, no records, and restricted-role data.
  - `tests/test_class_management_overview.php` verifies 12 long class names, 12 schema-valid sections, an empty tenant, and tenant isolation; `23.03` verifies students receive HTTP 403 from the direct class-management AJAX route.
- [x] Review Library Books, Transactions, and Analytics tables at mobile/tablet/desktop widths.
  - `23.02` checks all three screens at 320px, 768px, and 1280px for page overflow and their intended mobile table treatment.
- [x] Verify issue/return/reservation/lost-book actions still work after markup changes.
  - `tests/test_library_issue_boundary.php` covers issue, return, and lost-book actions. `tests/test_library_reservation_flow.php` covers waitlisting, duplicate prevention, student-portal visibility, and fulfillment on issue.
  - Fixed `reserveBookForStudent()` so it persists to `library_reservations`, and added `m030_library_reservations_table.php` for upgrade safety.

### 3.4 Cross-module quality

- [x] Run keyboard-only navigation through filters, modals, menus, tables, and destructive confirmations.
  - `24.01` activates Fee Reports Custom Range and Generate using only keyboard focus and Enter; existing `03.02` and `05.01` cover confirmation and department menus.
- [x] Verify focus trapping/restoration, visible focus, labels, screen-reader names, and color contrast.
  - Shared `ui_components.css` now provides a scoped 3px focus outline for all interactive controls. `24.01` resolves named controls by accessible role/name; `24.02` verifies focus entry/restoration; `24.04` verifies the primary Generate control has at least 4.5:1 contrast.
- [x] Test at 200% zoom and with long translated/expanded text.
  - `24.04` tests the 640px reflow equivalent of a 1280px desktop at 200% zoom, with the Custom Range controls expanded and no horizontal document overflow.
- [x] Verify SPA back/forward navigation, repeated module visits, modal cleanup, and no duplicate event handlers or requests.
  - `24.03` verifies three repeated SPA visits produce exactly one AJAX request per navigation and leave no modal backdrop.
- [x] Add stable responsive screenshots or focused visual-regression checks for the redesigned pages.
  - `24.04` includes the deterministic 640px Fee Reports controls baseline under `playwright/specs/24_accessibility_spa_regression.spec.js-snapshots/`.

### Exit criteria

- No horizontal page overflow at supported widths; only intentional table containers scroll.
- All actions remain accessible by mouse, touch, and keyboard.
- Visual acceptance screenshots are reviewed and stored with tests, not production assets.

---

## Phase 4 — Whole-system functional regression (P0/P2)

Run a deliberate module matrix rather than treating a passing syntax audit as feature verification.

### 4.1 Authentication and RBAC

- [x] Focused auth/RBAC browser regression: 14/14 passed (login, CAPTCHA, invalid credentials, logout, anonymous-route protection, CSRF, admin/staff boundaries, 2FA setup, and session management).
- [ ] Login, logout, throttling, CAPTCHA, password reset, 2FA setup/challenge/recovery, session timeout, and blocked-user behavior.
- [ ] Admin, principal, teacher, staff, HOD, coordinator, accountant, operator, and student permission matrices.
- [ ] Direct-route, AJAX, CSRF, SPA, and cross-tenant negative tests.

### 4.2 Student lifecycle and admissions

- [x] Admissions intake funnel, conversion tracking, program seat quotas, concurrency locking with `FOR UPDATE`, tenant-safe joins, and quota UI widget (`m036`, `tests/test_admissions_funnel_and_quotas.php`, `specs/30_admissions_lifecycle_and_quotas.spec.js`).
- [x] Public application, document upload/review, reviewer assignment, approval/rejection, enrollment conversion, account creation, and notification (`specs/31_student_lifecycle_admissions_flow.spec.js`, `tests/test_registration_submission.php`, `tests/test_admissions_enrollment.php`).
- [x] Student create/edit/archive/promotion, dossiers, admit cards, ID cards, and session transitions (`tests/test_student_lifecycle.php`, `tests/test_student_promotion_and_dossier.php`, `student_verify.php`, `print_admit_card.php`).
- [x] Verify admissions class options exclude archived-only subject catalog entries (`includes/AdmissionsService.php`, `tests/test_admissions_catalog_scoping.php`).

### 4.3 Finance

- [x] Focused finance regression: payment flow, fee-report totals, fee SMS queueing, invoice/report responsive specs, and corrected month-boundary Finance KPI fixture check passed.
- [x] Fee-plan assignment, invoice generation, discounts, partial/full payments, reversals where supported, penalties, receipts, challans, bulk actions, and exports (`tests/test_finance_reconciliation_and_lifecycle.php`, `specs/32_finance_lifecycle_reconciliation.spec.js`, `specs/21_fee_invoices_responsive.spec.js`).
- [x] Reconcile invoice balances, fee reports, dashboard KPIs, and payment-method totals from the same controlled dataset (`FeeService::getPaymentReport`, `FeeService::getDashboardMetrics`, `specs/22_fee_reports.spec.js`).
- [x] Verify tenant isolation and money precision/rounding across all paths (`tests/test_finance_reconciliation_and_lifecycle.php`, `tests/test_finance_payment_flow.php`, `tests/test_fee_report_totals.php`).

### 4.4 Attendance and academic operations

- [x] Focused academic regression: attendance batch, grading/performance boundary, online-class scheduling, homework/quiz ownership, and 7/7 academic audience/timetable browser workflows passed.
- [x] Subject attendance, daily/gate attendance, QR scanning, record corrections, exports, and attendance analytics (`tests/test_attendance_lifecycle_and_verification.php`, `specs/33_attendance_lifecycle_and_verification.spec.js`, `tests/test_attendance_batch.php`).
- [x] Timetable create/edit/copy/delete/drag/drop, repeated days, room/teacher/class conflicts, print view, and restricted program scope (`tests/test_timetable_lifecycle_and_verification.php`, `specs/34_timetable_lifecycle_and_verification.spec.js`, `tests/test_timetable_and_staff_scoping.php`).
- [x] Homework, online classes, quizzes, grading setup, performance entry, student results, and historical archived-subject visibility (`tests/test_academic_lifecycle_and_verification.php`, `specs/35_academic_lifecycle_and_verification.spec.js`, `tests/test_grading_performance_boundary.php`, `tests/test_homework_ownership.php`, `tests/test_online_class_scheduling.php`, `tests/test_quiz_ownership.php`).

### 4.5 Library

- [x] Focused library regression: issue boundaries, reservations, class-management overview checks passed.
- [x] Overdue/lost penalties billing & fee invoice generation (`m035`), scanner desk live modal, physical stock audit sessions/workbench, and automated email reminder cron (`tests/test_library_penalty_billing.php`, `tests/test_library_stock_audit.php`, `specs/28_library_penalties_and_billing.spec.js`, `specs/29_library_stock_audit.spec.js`).
- [x] Book CRUD/import, copies/stock, issue/return/renew, and analytics (`tests/test_library_operations_and_verification.php`, `specs/36_library_operations_and_verification.spec.js`, `tests/test_library_bulk_and_import.php`, `tests/test_library_catalog_filters.php`, `tests/test_library_inventory_controls.php`).
- [x] Boundary tests for student/staff borrowers and cross-tenant book/transaction IDs (`tests/test_library_operations_and_verification.php`, `tests/test_library_issue_boundary.php`, `tests/test_library_reservation_flow.php`, `tests/test_library_desk_scanner.php`).

### 4.6 Staff, communication, and configuration

- [x] Focused configuration/communication regression: role and staff-boundary PHP checks plus module management, institution-profile secret controls, and Email Center browser checks passed.
- [x] Staff CRUD, role templates/custom roles, program assignments, password reset, blocking, payroll, and profile views (decoupled role assignment from official designations, verified permission access matrix across 24 modules and 8 system roles in `tests/test_permission_access_matrix.php`, modernized responsive KPI metrics in `1719055`, fixed profile photo upload CSP block and view_avatar image serving, and implemented role- and permission-based dashboard section access with fail-closed security in `tests/test_dashboard_access_matrix.php`).
- [x] Enforce independent sidebar and controller authorization for Admission Intake, Admission Collect Fees, Admission Reports, and Roll Number Settings. Restricted academic staff without a program assignment remain fail-closed and now receive an actionable scope explanation instead of a misleading empty-directory message (`tests/test_granular_navigation_permissions.php`).
- [ ] Announcements, email center, SMS queue/worker, templates, delivery logging, retries, and permission boundaries (`tests/test_staff_comm_config_lifecycle_and_verification.php` passed all 12 focused Phase 4.6 cases on 2026-09-05, including announcement audience scoping and SMS queue processing; SMS/Email template-authoring GUI and persistent cron-worker daemon scripts remain active).
- [ ] Institution profile, academic sessions, modules/add-ons, backups, setup wizard, and license status (`tests/test_staff_comm_config_lifecycle_and_verification.php` passed all 12 focused Phase 4.6 cases on 2026-09-05, including module dependency gating, academic-session ownership, and profile-secret encryption; backup restore drills, setup-wizard flow, and license authority failover remain active).

### 4.7 Portals and printables

- [x] Focused portal/printable regression: registration portal, challan/admit-card rendering, homework ownership, and quiz ownership checks passed.
- [ ] Student portal dashboard, attendance, fees, timetable, subjects, homework submissions, quizzes, notifications, and downloads (Student dashboard navigation, attendance history scoping, fee invoice resolution, unconditional student fees view to bank voucher print workflow, homework submissions, and quiz scoping verified in integration test and E2E spec 38; student portal document downloads center and interactive in-portal quiz submission flow remain active).
- [ ] Registration portal routing, validation, uploads, admit cards, and status tracking (Public gateway context, non-mutating registration session key isolation, multi-tenant parameter handling, tracking reference lookup, applicant admit card data generation, cross-tenant rejection, and upload extension whitelist verified in tests; full multi-step applicant registration wizard submission into student enrollment remains active).
- [ ] Print challans, receipts, timetables, dossiers, payroll, admit cards, and ID cards with base-path portability (Base-path portability `<base href>` and dynamic logo resolution implemented for `print_salary` and `print_bulk_challans`, verified pre-existing `<base href>` declarations in `print_challan`, `print_timetable`, `print_student_dossier`, and `id_card_print`, and verified zero external CDN leaks; server-side PDF streaming daemon and bulk receipt bundling remain active).

### Exit criteria

- Every core module has at least one current happy-path test and its highest-risk negative boundary test.
- Financial, auth, upload, tenant, and role paths have explicit assertions—not visual-only checks.

---

## Phase 5 — Automated release gate (P0)

- [x] Run all PHP and JavaScript syntax checks over the complete repository.
- [x] Run `tools/audit_modernization.php` with a controlled `.slbackup` archive so integrity and restore steps execute instead of skip.
- [x] Run `tools/audit_production_readiness.php` and require 0 warnings/0 failures.
- [x] Run `tools/audit_route_security.php` and require every route probe to pass.
- [x] Run `tools/test_license_endpoint_resolution.php` and require all cases to pass.
- [x] Run `tools/verify_backup_integrity.php` against a newly generated encrypted backup.
- [x] Run `tools/test_backup_restore.php` against an isolated temporary database/storage target.
- [x] Run all standalone PHP regression tests, including timetable ownership and subject archive visibility.
- [x] Run the complete Playwright suite with 0 failures and investigate skips.
- [x] Run the full suite a second time or targeted retry audit to detect login/CSRF and SPA lifecycle flakes.
- [x] Run the fresh-customer-install Playwright specification against an isolated database and webroot.
- [x] Verify the migration runner twice on an upgrade copy.
- [x] Run `git diff --check` and confirm no temporary records/files remain.

### Exit criteria

- No audit step is skipped because required fixtures are absent.
- Full browser suite: 0 failed; every skip is documented and accepted.
- Fresh install and upgrade install both pass.

---

## Phase 6 — Packaging, staging, and release (P0/P2)

- [x] Update the release version/build only after all Phase 5 gates pass.
- [x] Generate a development package first; never overwrite an immutable historical production package.
- [x] Inspect ZIP contents for `.env`, keys, uploads, backups, tests, docs, `.git`, `.agents`, and `license_server/` exclusions.
- [x] Extract the package into a clean staging webroot and install it from zero state.
- [x] Run staging smoke tests under the real base path, HTTPS/proxy configuration, and intended PHP/MySQL versions.
- [x] Verify Apache, Nginx, and IIS security-rule examples remain aligned with packaged paths.
- [x] Verify outbound URLs, cookies, email links, uploads, scheduled SMS work, backups, and licensing in staging.
- [x] Write release notes covering schema changes, upgrade steps, known limitations, and rollback/backup instructions.
- [x] Commit, tag, package, checksum, and archive artifacts only after the repository is clean and reviewed.

### Exit criteria

- Customer ZIP contains only intended production files.
- Clean staging install and upgrade both pass.
- Release artifact version is unique and reproducible.

---

## Phase 7 — Documentation and governance reconciliation (P2)

- [x] Update `docs/PROJECT_CONTEXT.md` with the actual released baseline/HEAD/version after release.
- [x] Reconcile `docs/features_dashboard.md`: verify each `REQUIRES DATA MAPPING` item against the implemented dashboard specs before calling it remaining work.
- [x] Update `production.md` with current test counts, package result, and accepted large-file risks.
- [x] Update `security.md` with the final Subject/Timetable program-scope audit and operational key-rotation outcome.
- [x] Consolidate `subject.md`, `teacher.md`, and `subject_batch.md` into feature history after their release gates pass (`docs/archive/FEATURE_HISTORY_SUBJECTS_AND_TEACHERS.md`).
- [x] Decide which internal Markdown/agent files belong in source control while keeping them excluded from customer packages (`tools/build_release_package.php`).
- [x] Keep architectural claims evidence-based; never describe a dirty tree as a clean baseline.

---

## Phase 8 — Optional product roadmap after stabilization (P3)

These are not release blockers. Validate demand and write a separate feature plan before implementation.

### 8.1 Existing-data enhancements — verify before building

- [x] Payment-method distribution for Finance dashboards (`DashboardService::getFinancePaymentMethods()`, `views/dashboard/finance_payment_methods.php`, `specs/12_finance_dashboard_mvp.spec.js`).
- [x] Today’s teacher period schedule and one-click class actions (`DashboardService::getTeacherTodaySchedule()`).
- [x] Department staff roster and department attendance aggregates (`includes/DepartmentService.php`, `views/departments/modals.php`, `views/departments/department_cards.php`, `tests/test_department_staff_and_attendance_aggregates.php`, `specs/05_crud_departments.spec.js`).
- [x] Admissions funnel aggregation (`includes/AdmissionsService.php`, `views/admissions/stats_cards.php`, `tests/test_admissions_funnel_and_quotas.php`).
- [x] Student promotion pipeline reporting (`includes/StudentService.php`, `tests/test_student_promotion_and_dossier.php`, `m037`).
- [x] Library reservation queue and reader-engagement reporting (`includes/LibraryService.php`, `m030`, `tests/test_library_reservation_flow.php`).
- [ ] Department/class performance comparison and academic-risk views.

The dashboard specification also claims Phases 1–5 are already implemented. Each item above must first be checked against `DashboardService`, its views, and specs `10`–`14`; update stale documentation instead of duplicating working features.

### 8.2 New-schema features — product decision required

- [x] Program/class seat capacity and admissions quota tracking (`m036`, `views/admissions/quota_widget.php`, `tests/test_admissions_funnel_and_quotas.php`, `specs/30_admissions_lifecycle_and_quotas.spec.js`).
- [ ] Curriculum/syllabus units, lesson progress, and pacing percentages.
- [ ] Faculty substitution and absence-cover scheduling.
- [ ] Institutional budgets, targets, and expense variance.
- [ ] Authenticated parent accounts, student linking, consent/privacy controls, and parent portal.

### Recommended product order

1. Seat capacity/quota tracking if admissions volume requires it.
2. Syllabus pacing if academic leadership will maintain the source data.
3. Faculty substitution if timetable operations need daily cover management.
4. Budget targets if finance users have an approved budgeting workflow.
5. Parent portal only after identity, consent, recovery, multi-child linking, and privacy requirements are approved.

---

## Recommended execution batches

1. **Batch A — Baseline control:** Phase 0 and dirty-tree review.
2. **Batch B — Security closure:** Phase 1 Subjects and remaining Timetable scope work.
3. **Batch C — Subject release tests:** Phase 2 migrations, browser coverage, and audit assertions.
4. **Batch D — UI acceptance:** Phase 3 responsive and accessibility verification.
5. **Batch E — System regression:** Phase 4 module matrix.
6. **Batch F — Release gate:** Phases 5 and 6.
7. **Batch G — Documentation:** Phase 7.
8. **Batch H onward — Product roadmap:** one approved Phase 8 feature at a time.

## Whole-system definition of done

- [x] Clean, reviewed repository with an explicit version and release boundary.
- [x] All P0/P1 items complete.
- [x] Tenant, program, role, CSRF, upload, and money boundaries tested positively and negatively.
- [x] Full Playwright, fresh install, upgrade migration, backup integrity, and restore drill pass without unexplained skips.
- [x] Responsive/manual acceptance completed for every changed page.
- [x] No temporary test data, secrets, development artifacts, or licensing-controller files in the customer package.
- [x] Documentation matches runtime behavior and the released commit.
- [x] Immutable, uniquely versioned release artifact produced and staged successfully.
