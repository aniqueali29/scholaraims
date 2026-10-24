# Attendance Module Issue Register

Status: active remediation register
Scope: subject attendance, gate scanning, QR attendance, reports/exports, automation, notifications, and student exit authorizations.

## Remediation Progress (2026-10-24)

- Resolved: 50 of 50
- Open: none
- Production data was not modified during this remediation pass.

## Priority 0 — Critical

### ATT-001 — Records permission can mutate attendance
**Status:** Resolved 2026-10-24
`attendance_ajax.php` admits `attendance_records` users to the complete action switch, including marking, bulk absence, and QR-session mutations.
**Repair:** Split every action into explicit read/write permission maps; require `attendance` for mutations and `attendance_records` only for reads. Add negative permission tests.
**Resolution:** The shared dispatcher now rejects every attendance mutation unless the actor has the full `attendance` permission while preserving records-only read actions.

### ATT-002 — Scan-record viewers can delete attendance
**Status:** Resolved 2026-10-24
`global_attendance.php` authorizes `delete_log` with the read-only scan-record permission.
**Repair:** Require a dedicated manage/delete permission or the existing full `attendance` permission. Hide the delete control under the same server-enforced capability.
**Resolution:** Deletion now requires the existing attendance configuration capability, and the delete control is omitted for read-only viewers.

### ATT-003 — Automated absences cross academic sessions
**Status:** Resolved 2026-10-24
The automated absentee query processes all active students in the institution.
**Repair:** Scope recipient selection and absence insertion by active `session_id`; use the effective lifecycle enrollment where available.
**Resolution:** Automation now fails closed without an active session and scopes both recipient selection and absence insertion to that session.

### ATT-004 — Instant Parent SMS switch is ignored
**Status:** Resolved 2026-10-24
`auto_send_sms` is stored and displayed but not checked before notification enqueue.
**Repair:** Require master messaging enablement, `auto_send_sms`, and the event-specific toggle before automatic check-in, checkout, or absence messages.
**Resolution:** The centralized attendance queue guard now requires all three switches before enqueueing.

### ATT-005 — Send Absence Alerts does not send alerts
**Status:** Resolved 2026-10-24
The UI action only inserts absent records.
**Repair:** Collect newly absent students and enqueue absence notifications in the same transaction; report marked, queued, and skipped counts separately.
**Resolution:** The action now marks each eligible student and stages the corresponding alert atomically, returning separate marked, queued, and skipped totals.

### ATT-006 — Subject history merges different subjects
**Status:** Resolved 2026-10-24
History groups by date/class/section but not `subject_id`.
**Repair:** Include subject identity in grouping and drill-down keys so each class period has an independent denominator and percentage.
**Resolution:** History rows and session totals now group by subject as well as date, class, and section.

### ATT-007 — Cross-tenant student header leak in export
**Status:** Resolved 2026-10-24
The selected-student export header query filters by student ID only.
**Repair:** Add `institution_id` and effective session scope; return no header if the student is outside scope. Add a hostile-ID tenant test.
**Resolution:** The header lookup now requires matching institution and, when selected, academic session; export joins are tenant-bound too.

## Priority 1 — High

### ATT-008 — CSV header and data column counts differ
**Status:** Verified resolved 2026-10-24
Ten headers are emitted but only six row values are written.
**Repair:** Emit all ten fields in the declared order and test parsed column counts and values.
**Resolution:** Current exporter emits all ten sanitized values in the declared order; a focused guard now checks the mapping.

### ATT-009 — PDF export is unaudited
**Status:** Resolved 2026-10-24
Only CSV export records an audit event.
**Repair:** Audit both CSV and printable/PDF flows with format, filters, row count, and actor.
**Resolution:** A shared pre-export audit now covers CSV and PDF and records the format and active filters.

### ATT-010 — Export continues when audit recording fails
**Status:** Resolved 2026-10-24
The audit-service result is ignored.
**Repair:** Fail closed for sensitive exports or stage the audit atomically before streaming begins.
**Resolution:** Export generation now returns HTTP 500 before producing content when the audit record cannot be persisted.

### ATT-011 — Historical percentages use the current roster
**Status:** Resolved 2026-10-24
Past attendance denominators change after transfers, dropouts, or admissions.
**Repair:** Calculate against attendance-time enrollment snapshots or persist eligible strength per attendance session.
**Resolution:** New subject, QR, automated, bulk, and gate attendance records persist the eligible cohort size at marking time; history uses that snapshot, with a legacy fallback only for pre-migration rows.

### ATT-012 — Historical COT records are reclassified
**Status:** Resolved 2026-10-24
Filters and labels use current student technology/class fields.
**Repair:** Read the class, section, session, and technology snapshot stored on the attendance record/session.
**Resolution:** Attendance and gate records now preserve class, section, technology, and session context, while history filters and labels read those stored snapshots instead of the student's current enrollment.

### ATT-013 — Multiple active admissions duplicate attendance rows
**Status:** Resolved 2026-10-24
Lifecycle joins do not select one deterministic admission.
**Repair:** Join a single effective active admission using a deterministic latest/approved rule and add a data-integrity check for duplicate active admissions.
**Resolution:** Lifecycle roster and statistics queries now select exactly the latest active tenant-scoped admission; fallback admission-existence checks are tenant-scoped too.

### ATT-014 — Batch validation and stored class source disagree
**Status:** Resolved 2026-10-24
Eligibility uses lifecycle enrollment while INSERT uses canonical student class/section.
**Repair:** Resolve one cohort snapshot and write those resolved values.
**Resolution:** Batch rows now store the already validated subject cohort class and section instead of rereading canonical student fields.

### ATT-015 — Batch can report records saved when zero rows changed
**Status:** Resolved 2026-10-24
The insert counter increments after execute without validating affected rows.
**Repair:** Verify affected rows or select the resulting unique record before incrementing; roll back on mismatch.
**Resolution:** The saved counter increments only when MySQL reports an inserted or changed row.

### ATT-016 — Kiosk uses stale canonical COT identity
**Status:** Resolved 2026-10-24
Gate lookup uses canonical roll, session, class, and technology only.
**Repair:** Resolve effective enrollment/roll through the lifecycle service and store the effective snapshot.
**Resolution:** Gate scans now resolve the latest active admission and use its effective roll, session, department, technology, class, and section when finding and recording the student.

### ATT-017 — Repeated scans overwrite checkout time
**Status:** Resolved 2026-10-24
An already checked-out student can receive a new checkout time after debounce.
**Repair:** Return an idempotent “already checked out” response; require an explicit correction permission/workflow to change it.
**Resolution:** Both checkout paths now return the original checkout time without updating it.

### ATT-018 — Future global attendance can be created
**Status:** Resolved 2026-10-24
The gate controller accepts any valid date and treats non-today dates as historical.
**Repair:** Reject future dates in the controller and service; restrict past corrections to explicit permission and audit.
**Resolution:** The service trust boundary now rejects malformed and future scan dates; existing past-attendance permission enforcement remains in place.

### ATT-019 — Bulk absence accepts invalid/future dates and holidays
**Status:** Resolved 2026-10-24
Manual bulk absence lacks strict date and holiday validation.
**Repair:** Validate `Y-m-d`, reject future dates, and require an explicit override for holidays/non-working days.
**Resolution:** Bulk absence now rejects malformed/future dates, holidays, non-working days, and missing active-session context.

### ATT-020 — Bulk absence is not atomic or failure-aware
**Status:** Resolved 2026-10-24
Insertion, notification state, last-run state, and audit are separate; execute failure can still produce a success response.
**Repair:** Wrap all business changes and outbox inserts in one transaction, verify every statement, then record audit atomically.
**Resolution:** Per-student insertion, notification outbox entries, run state, and audit now commit or roll back together.

### ATT-021 — Global history omits leave count
**Status:** Resolved 2026-10-24
Code reads `leave` although the aggregate SELECT does not return it.
**Repair:** Aggregate leave explicitly and include it consistently in marked, unmarked, and attendance-rate rules.
**Resolution:** Global history and totals now aggregate leave explicitly.

### ATT-022 — Leave semantics differ across screens
**Status:** Resolved 2026-10-24
The live dashboard treats leave as present while reports do not.
**Repair:** Define one policy for turnout, presence, and excused absence and reuse a shared calculation helper.
**Resolution:** Leave is now consistently treated as a marked authorized absence, not physical presence or turnout.

### ATT-023 — Global at-risk formula checks an unsupported status
**Status:** Resolved 2026-10-24
The global table uses `leave`, but risk logic checks `excused`.
**Repair:** Use the shared global status policy and test all enum values.
**Resolution:** Global risk calculation now uses only the supported attended statuses `present` and `late`.

### ATT-024 — Direct QR attendance mutates on GET
**Status:** Resolved 2026-10-24
Opening the QR URL immediately changes attendance.
**Repair:** Render a confirmation/scan page on GET and perform the mutation via CSRF-protected POST.
**Resolution:** GET now renders a confirmation page; only its CSRF-protected POST records attendance.

### ATT-025 — Direct QR bypasses the portal scan-module switch
**Status:** Resolved 2026-10-24
The direct route does not call `requireStudentPortalModuleEnabled('scan')`.
**Repair:** Enforce the same module policy on every QR entry point.
**Resolution:** The direct route now enforces the same student scan-module policy as Smart QR.

### ATT-026 — Direct and Smart QR disagree on absent records
**Status:** Resolved 2026-10-24
One route leaves absent unchanged; the other converts it to present.
**Repair:** Centralize QR marking in one transactional service with a documented absent-correction rule.
**Resolution:** Both entry points now use `markQRAttendance`; an existing record is idempotent and absence correction remains an explicit staff workflow.

### ATT-027 — Smart QR has a race condition
**Status:** Resolved 2026-10-24
Check/update/insert is not transactional or locked.
**Repair:** Use a transaction plus row/advisory lock and treat duplicate-key collisions as idempotent results.
**Resolution:** Smart QR now delegates to the transactional shared marker, whose existing-row lookup is locked before mutation.

### ATT-028 — QR rate limiting blocks shared campus networks
**Status:** Resolved 2026-10-24
The direct route allows only five scans per IP per minute.
**Repair:** Rate-limit by authenticated student and QR session, with a secondary IP abuse ceiling.
**Resolution:** The primary limiter now keys on institution, authenticated student, and QR session instead of shared campus IP.

### ATT-029 — Old QR sessions remain usable
**Status:** Resolved 2026-10-24
Creating a new session does not expire previous sessions for the same owner/scope.
**Repair:** Expire prior active sessions transactionally before inserting the new session.
**Resolution:** QR creation now expires the owner's earlier live sessions and inserts the replacement in one transaction.

### ATT-030 — QR sessions ignore timetable windows
**Status:** Resolved 2026-10-24
Sessions can be generated and used outside scheduled class periods.
**Repair:** Validate timetable/current time at creation and marking, with an audited override permission.
**Resolution:** QR creation now requires an active matching timetable period, expires no later than that period, and rechecks the stored window at marking. A dedicated permission, explicit reason, and audit event govern exceptional overrides.

### ATT-031 — QR recent list omits late students
**Status:** Resolved 2026-10-24
Statistics include late students but the recent list filters to present only.
**Repair:** Include both present and late, retaining their status label.
**Resolution:** The live list now includes present and late scans and returns the status so late arrivals are visibly labelled.

### ATT-032 — Absence automation depends on page visits
**Status:** Resolved 2026-10-24
The “worker” executes only during a qualifying browser GET.
**Repair:** Add a CLI/scheduled worker with tenant-safe claiming and idempotency; the UI should only display worker status.
**Resolution:** A CLI-only, globally locked worker now processes every approved tenant and is installed by the production queue scheduler.

### ATT-033 — force_cron mutates through GET
**Status:** Resolved 2026-10-24
`force_cron=1` performs attendance writes without CSRF.
**Repair:** Remove the GET trigger; expose an authorized CSRF-protected POST or CLI command.
**Resolution:** Browser GET no longer triggers or forces absentee writes; scheduled automation is CLI-only.

## Priority 2 — Medium

### ATT-034 — Manual AJAX mutations lack consistent audits
**Status:** Resolved 2026-10-24
Individual, bulk, and QR actions are not uniformly recorded.
**Repair:** Emit canonical attendance audit events inside the mutation transaction.
**Resolution:** Individual, multi-roll, remaining-absent, QR-session create/stop, and student QR marking now emit registered audit events inside their mutation transactions.

### ATT-035 — Attendance audits are written after commit
**Status:** Resolved 2026-10-24
Batch, settings, deletion, bulk absence, and exit create/revoke can succeed without their audit.
**Repair:** Record critical audit events before the same transaction commits and fail closed if audit persistence fails.
**Resolution:** Subject batches (including individual/multi/remaining flows), settings, deletion, bulk absence, and exit create/revoke now persist their required audit before committing and roll back on audit failure.

### ATT-036 — Exit student search lacks create permission
**Status:** Resolved 2026-10-24
Any exit-page permission can call student search.
**Repair:** Require create permission for search and return only fields needed by the form.
**Resolution:** Student search now returns HTTP 403 unless the actor can create exit authorizations.

### ATT-037 — Create/revoke-only exit roles can view full history
**Status:** Resolved 2026-10-24
GET rendering loads history without requiring view permission.
**Repair:** Separate form-only and history-only payloads and enforce permissions server-side.
**Resolution:** History and statistics are loaded only for actors with the view permission.

### ATT-038 — Exit authorization duplicate race
**Status:** Verified resolved 2026-10-24
Concurrent identical requests can pass duplicate detection.
**Repair:** Add a stable idempotency key/unique constraint and handle duplicates as success.
**Resolution:** Creation locks the tenant-scoped student row before duplicate detection and insertion, serializing concurrent requests for that student; duplicates return the existing authorization as success.

### ATT-039 — Recurring passes allow only one use per day
**Status:** Resolved 2026-10-24
The schema uniquely constrains authorization/date.
**Repair:** If multiple daily exits are valid, use a request/sequence identity instead; otherwise document the rule in UI and tests.
**Resolution:** Recurring authorizations may now record multiple distinct exit moments on the same valid day, while duplicate use at the exact same timestamp remains blocked and one-time passes remain single use.

### ATT-040 — Exit history silently stops at 100
**Status:** Resolved 2026-10-24
Older authorizations are hidden without pagination.
**Repair:** Add server-side pagination and a visible total count.
**Resolution:** Exit history now uses tenant-scoped server pagination, deterministic ordering, total count, page position, and previous/next navigation.

### ATT-041 — Exit create can expose database errors
**Status:** Resolved 2026-10-24
Raw exception messages can be returned to the client.
**Repair:** Log internal details securely and return a generic user message with a trace/reference ID.
**Resolution:** Internal errors are server-logged and clients receive a generic retry message.

### ATT-042 — Invalid status becomes present
**Status:** Resolved 2026-10-24
Unknown status input is silently normalized to `present`.
**Repair:** Reject values outside the allowed enum before starting the transaction.
**Resolution:** Batch and individual marking now reject the whole request before any transaction when a status is invalid.

### ATT-043 — Multi-roll marking is not atomic
**Status:** Resolved 2026-10-24
Each student is committed separately and the operation can partially succeed.
**Repair:** Validate the full cohort, then upsert all rows within one transaction and return explicit failures.
**Resolution:** Invalid or ambiguous rolls now abort before writes; valid students are passed to the existing cohort-validating batch transaction in one call.

### ATT-044 — Unmarked count and search ignore lifecycle identity
**Status:** Resolved 2026-10-24
Canonical student fields can disagree with the effective admission.
**Repair:** Reuse the same effective-cohort resolver used for marking and reporting.
**Resolution:** Unmarked counts now reuse the cohort resolver, while search selects one latest active admission and filters by its effective roll, session, class, section, and technology.

### ATT-045 — Student summary mixes academic sessions
**Status:** Resolved 2026-10-24
Daily and subject histories do not filter the active/requested session.
**Repair:** Require session scope in summary, count, and history queries; show an explicit “all sessions” option only when authorized.
**Resolution:** Daily and subject statistics, history, and pagination counts now require the service's active session and fail closed when none exists.

### ATT-046 — History silently truncates at 500 groups
**Status:** Resolved 2026-10-24
No pagination or truncation warning is returned.
**Repair:** Add paginated queries with total counts and stable ordering.
**Resolution:** Subject and gate history endpoints now use bounded server-side pages (25/50/100), return total/page metadata, and use stable ordering; both record screens request pages rather than silently stopping at 500 groups.

### ATT-047 — Weekday time windows lack logical validation
**Status:** Resolved 2026-10-24
Formatting is checked, but checkout-before-check-in and unsafe overlaps are accepted.
**Repair:** Validate ordering and overlap rules server-side and show field-specific errors.
**Resolution:** Weekday overrides now require ordered check-in/late and checkout windows; intentional check-in/checkout overlap remains supported.

### ATT-048 — Some joins do not enforce institution equality
**Status:** Resolved 2026-10-24
Several joins rely only on globally unique IDs.
**Repair:** Add institution equality to every tenant-owned join and cover forged cross-tenant IDs in tests.
**Resolution:** Attendance-to-student and technology-to-department joins now require matching institution IDs across count, history, risk, export, detail, and deletion paths.

### ATT-049 — Global attendance lacks referential constraints
**Status:** Resolved 2026-10-24
Orphaned student/session records can remain.
**Repair:** Audit existing orphans, clean them safely, then add appropriate foreign keys/indexes or documented archival constraints.
**Resolution:** Fresh installs include restrictive institution/student/session foreign keys. Upgrade migration m240 first audits missing and cross-tenant ownership and refuses to alter or delete data until operators reconcile every bad row.

### ATT-050 — Historical notification date and idempotency are wrong
**Status:** Resolved 2026-10-24
SMS message text and business IDs use the current date rather than the attendance target date.
**Repair:** Pass the attendance date into notification composition and idempotency generation; never notify historical corrections unless explicitly requested.
**Resolution:** Notification composition and business IDs use the event date, while historical corrections are explicitly skipped.

## Verification Policy

For each repaired item:

1. Add or update a focused regression test, including the negative permission/tenant path.
2. Run PHP/JavaScript syntax checks for touched files.
3. Run only the directly relevant attendance test first.
4. Use browser E2E only for UI behavior that cannot be proven at service/controller level.
5. Never modify live production attendance while verifying a code fix.
