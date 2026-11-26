# ScholarAIMS Attendance System — Detailed Review

**Review date:** 2026-11-25  
**Review target:** Current live development folder at `C:\xampp\htdocs\scholaraims`  
**Release context:** `v4.4.0-rc4` working tree (including uncommitted attendance changes)  
**Remediation update:** 2026-11-26
**Verdict:** **All 21 confirmed review findings are remediated in the working tree. Focused PHP/JS verification passes; browser attendance specs remain blocked before reaching the module by the shared disabled login-submit fixture.**

## Remediation Progress

| Finding | Status | Verification |
|---|---|---|
| ATT-REV-001 | **Resolved 2026-11-25** | Shared service boundary now denies past subject attendance without `edit_past_attendance`; batch integration and permission-boundary tests pass. |
| ATT-REV-002 | **Resolved 2026-11-25** | QR live-list and multi-roll student values now use the shared HTML escape helper; JavaScript syntax check passes. |
| ATT-REV-003 | **Resolved 2026-11-25** | Current register and KPI joins now include academic-session identity; cross-session integration fixture passes. |
| ATT-REV-004 | **Resolved 2026-11-25** | Historical subject details now use stored attendance identity/snapshots, avoid today's roster for past dates, and pass the class-transfer regression. |
| ATT-REV-005 | **Resolved 2026-11-25** | Historical gate detail filtering and labels now use gate snapshots; transfer and saved-denominator regressions pass. |
| ATT-REV-006 | **Resolved 2026-11-25** | Dashboard, automated absence, and bulk absence share one lifecycle-aware active-admission roster; mismatch and fail-closed past-date checks pass. |
| ATT-REV-007 | **Resolved 2026-11-25** | Worker selects and applies `institutions.timezone`; permission-boundary regression passes. |
| ATT-REV-008 | **Resolved 2026-11-25** | Canonical registry actions and transaction-coupled audits cover gate check-in, checkout, correction, and automated absence. |
| ATT-REV-009 | **Resolved 2026-11-25** | Automatic-absence run-state prepare/execute failures now roll back and fail closed. |
| ATT-REV-010 | **Resolved 2026-11-25** | Subject and gate averages use full-filter aggregate subqueries instead of the current page. |
| ATT-REV-011 | **Resolved 2026-11-25** | Historical gate correction records presence with null event times and an explicit historical response; regression passes. |
| ATT-REV-012 | **Resolved 2026-11-25** | Fresh schema and idempotent `m311` migration use a restrictive student FK; live-schema retention test passes. |
| ATT-REV-013 | **Resolved 2026-11-25** | Global and weekday schedules now share strict weekday, time-format, completeness, and ordering validation. |
| ATT-REV-014 | **Resolved 2026-11-25** | QR live statistics use the session's saved `eligible_count`, with a legacy null fallback. |
| ATT-REV-015 | **Resolved 2026-11-25** | One-time exit authorization update verifies prepare, execution, and exactly one affected row. |
| ATT-REV-016 | **Resolved 2026-11-25** | Export dates are strictly validated and ordered; result sets are capped at 10,000 with controlled HTTP errors. |
| ATT-REV-017 | **Resolved 2026-11-25** | Raw database errors are logged server-side and replaced with safe client messages; transactional QR handling catches `Throwable`. |
| ATT-REV-018 | **Resolved 2026-11-25** | Duplicate controller audit was removed; the transactional service audit is authoritative. |
| ATT-REV-019 | **Resolved 2026-11-25** | Valid unchanged retries return success with changed/unchanged counts and an up-to-date message. |
| ATT-REV-020 | **Resolved 2026-11-25** | Kiosk autofocus delegation has a stable SPA guard and resolves the current input dynamically. |
| ATT-REV-021 | **Resolved 2026-11-26** | Global and weekday saves normalize the legacy reversed `checkin_end`/`late_starts_at` representation before validation; the focused kiosk regression proves the effective timing window is preserved. |

## 1. Executive Summary

This review covered subject attendance, Smart QR, card/barcode gate scanning, daily gate records, historical reports, exports, automatic absence processing, attendance settings, SMS staging, student portal attendance, and student exit authorizations.

The module has good foundations: tenant predicates are present in most core queries, state-changing web routes generally enforce CSRF, QR marking is transactionally audited, kiosk scans are serialized, attendance-time cohort sizes are stored, and the focused batch, permission, kiosk, and exit-authorization tests pass.

The review originally confirmed serious correctness and security defects. The remediation goal has now addressed all 21 findings, including:

1. Users with ordinary attendance-write permission can edit past **subject attendance** without the dedicated `edit_past_attendance` permission.
2. Two attendance UI renderers insert student-controlled database values into `innerHTML` without escaping, creating stored-XSS paths.
3. Current subject registers join attendance without `session_id`, so records from another academic session can be displayed or counted.
4. Historical detail screens reconstruct old rosters from the student's current profile instead of the enrollment and snapshots effective on the attendance date.
5. Automatic absence, manual gate absence, and kiosk KPI paths use canonical student fields rather than effective lifecycle enrollment.
6. Gate check-in/check-out and automatic absence mutations are not fully represented in the canonical audit trail.
7. The attendance worker schedules tenants using an SMS timezone instead of the institution timezone.
8. The comprehensive attendance lifecycle fixture was repaired and all eight cases now pass.

### Finding count

| Severity | Count |
|---|---:|
| Critical | 2 |
| High | 10 |
| Medium | 8 |
| Low | 1 |
| **Total** | **21** |

Severity reflects likely impact, reach, and ease of triggering. Findings are based on direct source evidence; environment-only test blockers are reported separately from product bugs.

## 2. Scope and Method

### Reviewed surfaces

- `includes/AttendanceService.php`
- `includes/StudentExitAuthorizationService.php`
- Subject-attendance controllers, views, and JavaScript
- Global/kiosk attendance controllers, views, and JavaScript
- Attendance record and export endpoints
- Student attendance and QR endpoints
- Attendance automation worker
- Attendance, QR-session, global-attendance, day-schedule, and exit-authorization schema
- Audit action registration and project audit requirements
- Attendance-focused PHP and Playwright tests

### Standards used

- Root `AGENTS.md`
- `docs/PROJECT_CONTEXT.md`
- `docs/DEVELOPMENT_WORKFLOW.md`
- `attendance_issues.md`
- `logs.md`

The existing `attendance_issues.md` register says 50 of 50 earlier issues were resolved on 2026-10-24. Several current findings are regressions in newer or parallel code paths; they do not invalidate every earlier repair.

## 3. Detailed Findings

The evidence and required-repair text below preserves the original review record. The remediation table above is the authoritative current status; line numbers may have shifted after the fixes.

### ATT-REV-001 — Past subject attendance bypasses the dedicated permission

**Severity:** Critical  
**Category:** Authorization / business rule

**Evidence**

- `student_management/attendance.php:24` requires only the general `attendance` permission.
- `student_management/attendance.php:61-79` accepts any valid current or past date and calls `markAttendanceBatch()`.
- `student_management/attendance_ajax.php:53-56` maps subject mutations only to `attendance`.
- `student_management/attendance_ajax.php:61-67`, `115-121`, `168-174`, and `212-218` validate format/future dates but never require `edit_past_attendance` for past dates.
- `includes/AttendanceService.php:719-898`, `2744`, `2920`, and `3016` do not enforce the historical-edit capability.
- The special permission is enforced only for historical kiosk scans at `includes/AttendanceService.php:1110-1113`.

**Impact:** A teacher or staff member allowed to mark today's attendance can also change historical subject attendance through the batch, individual, multi-roll, and remaining-absent flows. This is a server-side RBAC bypass, not a UI-only issue.

**Required repair:** Enforce a single service-layer historical-date policy for every subject and gate mutation. Require `edit_past_attendance` (or super-admin) for dates before today and record an explicit correction reason in the audit metadata. Add negative tests for all four mutation modes.

---

### ATT-REV-002 — Stored XSS paths in attendance result rendering

**Severity:** Critical  
**Category:** Client security

**Evidence**

- `student_management/assets/js/attendance.js:600-622` builds the QR live list with raw `${s.name}`, `${s.roll_no}`, and `${s.check_in_time}` and assigns it to `innerHTML`.
- `student_management/assets/js/attendance.js:763-787` builds multi-roll validation results with raw `${res.name}`, `${res.roll_no}`, and `${res.class_name}` and assigns it to `innerHTML`.
- The nearby single-search renderer correctly calls `escapeHtml()` at `student_management/assets/js/attendance.js:687-688`, demonstrating the inconsistent trust boundary.

**Impact:** A malicious or corrupted student name, roll number, class, or response value can execute script in an attendance operator's authenticated session when the affected list is rendered.

**Required repair:** Build DOM nodes with `textContent`, or escape every dynamic value with the established helper before assigning HTML. Add a browser regression using payloads containing `<img onerror=...>` and quote-breaking text.

---

### ATT-REV-003 — Current subject register can join attendance from another academic session

**Severity:** High  
**Category:** Data isolation / logical correctness

**Evidence**

- The database identity includes session: `install/schema.sql:4030-4036` defines uniqueness on `(institution_id, session_id, student_id, subject_id, date)`.
- `includes/AttendanceService.php:479-484` and `528-533` join attendance by student, date, subject, and institution, but omit `a.session_id`.
- `includes/AttendanceService.php:604-609` and `652-657` repeat the same omission in summary statistics.

**Impact:** If the same student/subject/date exists in two sessions, the active register can display an older session's status, return duplicate rows, and inflate present/absent/late totals. The comprehensive test explicitly creates this valid cross-session identity later in its scenario.

**Required repair:** Add `a.session_id = ?` to every current-register join whenever an active session is selected. Decide and test the legacy behavior for null/zero session rows rather than accepting them implicitly.

---

### ATT-REV-004 — Historical subject details use today's roster instead of date-effective enrollment

**Severity:** High  
**Category:** Lifecycle / historical integrity

**Evidence**

- `includes/AttendanceService.php:1868-1907` obtains eligible students from the current canonical `students` row and current `status`, `class_name`, `section`, `session_id`, and `technology_id`.
- It does not resolve `student_admissions` or enrollment effective on the requested date.
- `includes/AttendanceService.php:1981-1991` labels recorded students missing from today's roster as `Unknown Student`.
- If `subject_id` is zero, `includes/AttendanceService.php:1933-1937` does not filter a subject, while `1980+` preserves multiple subject rows against a single roster denominator.

**Impact:** Transfers, promotions, archived students, class changes, and multiple subjects can make historical detail inaccurate. Former students disappear or become “Unknown,” newly transferred students appear as unmarked on dates before they joined, and totals/rates can exceed the cohort.

**Required repair:** Build details from attendance snapshots plus enrollment effective on the requested date. Require a concrete subject for subject-session details, or group and calculate each subject independently.

---

### ATT-REV-005 — Historical gate details reclassify records using current student fields

**Severity:** High  
**Category:** Lifecycle / historical integrity / regression

**Evidence**

- `includes/AttendanceService.php:2259-2297` constructs eligibility from current `students` rows.
- `includes/AttendanceService.php:2301-2324` filters recorded gate rows using `s.class_name` and `s.section`, even though `global_attendance` stores its own class, section, technology, session, and eligible-count snapshots.
- `attendance_issues.md` ATT-012 says history should read stored snapshots, so this is a regression in the detail path.

**Impact:** A class/section transfer changes how old gate attendance is found and displayed. A valid historical record can disappear from its original cohort or appear under the student's new cohort.

**Required repair:** Filter and label recorded rows exclusively with `ga.class_name`, `ga.section`, `ga.technology_id`, and `ga.session_id`; use lifecycle enrollment effective on the date only to supplement truly unmarked students.

---

### ATT-REV-006 — Gate absence and KPI engines ignore effective lifecycle enrollment

**Severity:** High  
**Category:** Lifecycle / automation

**Evidence**

- Automatic absence recipients and inserts use canonical `students.session_id/status/class/section/technology` at `includes/AttendanceService.php:1023-1043`.
- Manual bulk absence candidates do the same at `includes/AttendanceService.php:3848-3858`.
- Kiosk dashboard totals use the same canonical model at `includes/AttendanceService.php:3932-3947`.
- Other newer attendance paths already resolve `student_admissions`, so the behavior is inconsistent.

**Impact:** After a lifecycle transfer, a student can be marked absent in the wrong session/cohort, omitted from the correct one, or counted incorrectly on the live dashboard. Parent absence messages can therefore be false.

**Required repair:** Centralize a date-effective attendance roster query and reuse it in automatic absence, manual absence, KPI, search, and detail flows. Preserve the resolved snapshot on insertion.

---

### ATT-REV-007 — Attendance automation uses the SMS timezone, not the institution timezone

**Severity:** High  
**Category:** Scheduling / multi-tenant correctness

**Evidence**

- `tools/run_attendance_worker.php:21-30` loads only institution ID and session, then calls `syncTimezone($settings['sms_timezone'] ?? 'Asia/Karachi')` before calculating the date and due time.
- `install/schema.sql:1481` identifies this field as `sms_timezone`, a messaging setting.
- Normal application context synchronizes the institution's own timezone at `includes/app_context.php:355-356`.

**Impact:** An institution whose operational timezone differs from its SMS quiet-hours timezone can run automatic absence on the wrong local date or at the wrong local time. In a multi-tenant loop, each tenant must be evaluated in its own institutional timezone.

**Required repair:** Select `institutions.timezone` in the worker and use that for attendance scheduling. Keep SMS timezone solely for message delivery policy.

---

### ATT-REV-008 — Ordinary gate scans and automatic absences lack canonical audit events

**Severity:** High  
**Category:** Auditability / compliance

**Evidence**

- Gate check-in/check-out mutations occur at `includes/AttendanceService.php:1242-1377` without an audit event.
- The only audit inside this block is for consuming an exit authorization at `includes/AttendanceService.php:1308-1315`.
- Automatic absence insertion at `includes/AttendanceService.php:986-1074` has no attendance audit.
- `includes/AuditActionRegistry.php:2452-2506` registers bulk absence, log deletion, QR session, student QR, and settings actions, but no ordinary gate check-in/check-out or automatic absence action.
- This conflicts with the critical-mutation, fail-closed audit policy documented in `logs.md`.

**Impact:** The system cannot reliably answer who/what created or changed a student's physical-presence record. Automated mass changes are especially difficult to investigate.

**Required repair:** Add canonical, idempotent gate check-in/check-out and automated-absence action codes. Couple audit persistence to the same transaction, while using an appropriate aggregation strategy for mass automation.

---

### ATT-REV-009 — Automatic absence run state can fail open

**Severity:** High  
**Category:** Transaction / automation reliability

**Evidence**

- `includes/AttendanceService.php:1063-1073` updates `last_absence_alert_date` only if statement preparation succeeds.
- If `prepare()` returns false, the code skips the update, commits inserted absences/outbox work, and returns a successful count.

**Impact:** The worker can report success without recording that the run completed. Later runs may repeat processing or notifications, and monitoring sees a misleading success.

**Required repair:** Treat prepare failure as a transaction failure, roll back, and return/throw a controlled error. Test both prepare and execute failure paths.

---

### ATT-REV-010 — Attendance average KPI changes when the user changes pages

**Severity:** High  
**Category:** Reporting logic

**Evidence**

- Subject history calculates denominators from only the paginated `$history` rows at `includes/AttendanceService.php:1741-1792`, then publishes the average at `1827-1829` while other totals query the full filter range.
- Gate history repeats this at `includes/AttendanceService.php:2132-2183` and `2219-2221`.

**Impact:** The same date/filter range can display a different “average attendance” on page 1, page 2, or with a different page size. The KPI is therefore not a filter-wide statistic.

**Required repair:** Compute the numerator and snapshot denominator in a separate aggregate query over the full filtered dataset, not the current page.

---

### ATT-REV-011 — Historical kiosk scan creates an open check-in with a fabricated time

**Severity:** High  
**Category:** Business logic

**Evidence**

- For a past date, `includes/AttendanceService.php:1110-1116` sets both check-in and check-out flags and forces time to `09:00:00`.
- In overlapping-window handling, a student without a record follows `includes/AttendanceService.php:1358-1377`, which inserts only a check-in.

**Impact:** A historical correction creates a record that appears to leave the student still on premises, and invents a time without telling the operator. A second scan is required to create a checkout at the same fabricated time.

**Required repair:** Replace historical “scanning” with an explicit correction operation that asks for event type/time and reason, or clearly defines one atomic full-day attendance state.

---

### ATT-REV-012 — Deleting a student cascades away subject attendance history

**Severity:** High  
**Category:** Schema / record retention

**Evidence**

- `install/schema.sql:5573-5575` defines `attendance.student_id -> students.id ON DELETE CASCADE`.
- Gate attendance uses restrictive deletion at `install/schema.sql:5578-5582`.

**Impact:** A student deletion can silently erase subject-attendance evidence, while gate attendance follows the safer preserve-history policy. This undermines reports, audits, and institutional records.

**Required repair:** Use restrictive deletion plus archival/anonymization, or retain an immutable attendance identity snapshot. Audit existing foreign-key parity in upgrade and fresh-install schemas before changing constraints.

---

### ATT-REV-013 — Global attendance settings accept invalid global schedules

**Severity:** Medium
**Category:** Validation

**Evidence**

- `includes/AttendanceService.php:3609-3623` accepts global time strings and working-day values without strict format, weekday allowlist, or ordering checks.
- Only day-specific overrides receive stricter validation beginning at `includes/AttendanceService.php:3674-3678`.

**Impact:** Crafted requests can save impossible or malformed schedules, silently disabling scans, misclassifying late arrivals, or preventing absence automation. UI constraints do not protect the service boundary.

**Required repair:** Apply one schedule validator to global defaults and overrides: exact `H:i[:s]`, allowed weekday tokens, check-in ordering, checkout ordering, and documented overlap rules.

---

### ATT-REV-014 — QR live statistics discard the session's saved denominator

**Severity:** Medium  
**Category:** Reporting consistency

**Evidence**

- QR session creation persists `eligible_count` (`includes/AttendanceService.php:2567`).
- `getQrSessionStats()` selects only class, section, subject, and technology at `includes/AttendanceService.php:2774-2778`.
- It recalculates total from the current active cohort at `includes/AttendanceService.php:2842-2846`.

**Impact:** Transfers or status changes during a live session change its denominator, so the live remaining count no longer matches the cohort captured when the session began.

**Required repair:** Select and use the saved `attendance_sessions.eligible_count`, with a documented legacy fallback only when it is null.

---

### ATT-REV-015 — One-time exit-pass status update is not verified

**Severity:** Medium  
**Category:** Transaction correctness

**Evidence**

- `includes/StudentExitAuthorizationService.php:292-303` verifies the usage insert.
- `includes/StudentExitAuthorizationService.php:304-309` executes the one-time status update without checking prepare, execute, or affected-row results.

**Impact:** A usage can be committed while the one-time authorization remains active, allowing unintended reuse or inconsistent status reporting.

**Required repair:** Check statement preparation, execution, and exactly one affected row; throw so the caller's outer transaction rolls back both attendance and authorization use.

---

### ATT-REV-016 — Attendance export is unbounded and date input is not service-validated

**Severity:** Medium  
**Category:** Availability / input validation

**Evidence**

- `includes/AttendanceService.php:3215-3217` defaults to 2000–2050 and accepts supplied date strings without strict parsing or range ordering.
- `includes/AttendanceService.php:3261-3287` reads every matching row with no cap, paging, or streaming cursor.

**Impact:** A permitted user can request a very large export and consume excessive PHP memory or database time. Invalid/reversed dates also produce confusing results.

**Required repair:** Validate dates and order server-side, set a defensible maximum range/row cap, and stream CSV in chunks. Provide an asynchronous export path if full-history exports are required.

---

### ATT-REV-017 — Database internals can reach attendance clients

**Severity:** Medium  
**Category:** Error handling / information disclosure

**Evidence**

- `includes/AttendanceService.php:842` returns the raw connection error from batch preparation.
- `includes/AttendanceService.php:2780` and `2814` return raw preparation errors from QR live stats.
- `includes/AttendanceService.php:3480-3483` appends the statement error to the student QR response.
- `includes/AttendanceService.php:3504` catches only `Exception`, not `Throwable`.

**Impact:** Schema/table/driver details can leak to staff or student clients. A PHP `Error`/`TypeError` can bypass rollback handling in the static QR method.

**Required repair:** Log detailed errors server-side with a correlation ID, return generic messages, and catch `Throwable` around transactional QR work.

---

### ATT-REV-018 — Batch attendance emits duplicate audit events

**Severity:** Medium  
**Category:** Audit quality

**Evidence**

- `includes/AttendanceService.php:875-884` writes `ATTENDANCE_MARK` inside the transaction.
- On success, `student_management/attendance.php:81-83` writes `ATTENDANCE_MARK` again after commit and ignores its result.

**Impact:** One user action produces two audit rows with different detail, inflating activity metrics and complicating investigations. The second write also violates the service-owned audit boundary.

**Required repair:** Remove the controller audit and retain the transactional service audit as the single source of truth.

---

### ATT-REV-019 — Idempotent batch resubmission is reported as a failure

**Severity:** Medium  
**Category:** Functional behavior

**Evidence**

- Upsert execution counts only rows with `affected_rows > 0` at `includes/AttendanceService.php:870-874`.
- `includes/AttendanceService.php:893-898` returns `success: false` when all submitted values already match stored values.

**Impact:** Retrying a successful request or pressing Save twice produces “No attendance changes were saved” as a warning/failure even though the requested state is correct. This is confusing and can cause unnecessary repeat actions.

**Required repair:** Distinguish valid no-op from validation/database failure. Return success with `changed: 0` and `unchanged: N` after all requested rows are verified.

---

### ATT-REV-020 — SPA kiosk navigation can accumulate a body click listener

**Severity:** Low  
**Category:** Front-end lifecycle

**Evidence**

- `student_management/assets/js/kiosk.js:26` and `75` guard delegated document listeners.
- `student_management/assets/js/kiosk.js:85` adds a `document.body` click listener on each script/module initialization without an equivalent guard or teardown.

**Impact:** Repeated SPA navigation can register duplicate handlers, increasing memory use and causing repeated click behavior.

**Required repair:** Guard the listener with a stable initialization flag, or use the module's teardown/AbortController lifecycle.

---

### ATT-REV-021 — Legacy timing order blocks every settings save

**Severity:** Medium

**Category:** Validation / backward compatibility

**Evidence**

- The scanner runtime already interprets legacy rows where `late_starts_at` is later than `checkin_end` by treating `checkin_end` as the punctuality threshold and `late_starts_at` as the effective final check-in boundary.
- The strict validator added for ATT-REV-013 rejected that same stored representation before saving global or weekday settings.
- Because the settings form submits the global defaults with every weekday override, an existing legacy row prevented an otherwise valid day-specific update and returned the generic invalid-order toast.

**Impact:** Upgraded installations could not save attendance settings or day-specific timing overrides even though their existing timing values continued to work in the scanner.

**Required repair:** Normalize the legacy pair to the canonical representation before validation and persistence: the later value becomes `checkin_end`, and the earlier value becomes `late_starts_at`. Apply the same normalization to global defaults and weekday overrides, preserving the effective attendance window.

**Resolution:** Implemented and regression-tested on 2026-11-26. Invalid schedules such as a check-in start after both normalized boundaries still fail closed.

## 4. Additional Hardening Observations

These did not receive separate severity counts but should be addressed with nearby repairs:

- `student_management/attendance_ajax.php:69` builds QR URLs from server host variables. Use a configured canonical application URL or strict trusted-host validation.
- `includes/StudentExitAuthorizationService.php:59-72` permits zero-length validity/time windows despite messages saying “after,” and permits `expected_return_at` later than `valid_until`.
- `includes/StudentExitAuthorizationService.php:182-198` silently treats an unknown status filter as “all.” Reject or normalize invalid values.
- `includes/StudentExitAuthorizationService.php:16-22` and `313-322` use canonical student session/status rather than the effective lifecycle enrollment used in newer attendance paths.
- `includes/AttendanceService.php:3911` fails closed only when `logAdminAction()` exists and returns false; if the function is unexpectedly unavailable, bulk absence commits without audit. Match the stronger pattern used by batch/settings/deletion.

## 5. Verification Results

### Syntax checks

**Passed**

- PHP lint on the changed attendance services, controllers, worker, registry, and `m311` migration
- JavaScript syntax checks on `attendance.js` and `kiosk.js`

### Focused PHP suites

| Suite | Result | Notes |
|---|---|---|
| `tests/test_attendance_batch.php` | PASS | Batch save and history snapshot checks passed. |
| `tests/test_attendance_permission_boundaries.php` | PASS | Covers historical permission, session joins, lifecycle roster reuse, auditing, safe errors, export limits, settings validation, and SPA guards. |
| `tests/test_kiosk_fast_scan_response.php` | PASS | Covers historical correction/snapshots, lifecycle roster mismatch, bulk absence identity, past-date fail-closed behavior, legacy timing normalization, settings, and scan performance. |
| `tests/test_student_exit_authorizations.php` | PASS | Exit authorization flow passed its existing checks. |
| `tests/test_attendance_lifecycle_and_verification.php` | PASS | Fixture now creates valid class/section configuration and uses an explicit QR timetable override; all eight lifecycle cases pass. |
| `tests/test_attendance_retention_integrity.php` | PASS | Fresh-install DDL, upgrade migration, and live FK rules preserve subject-attendance history. |

The local development database was also updated by running `m311` directly; its attendance-to-student rule is now `ON DELETE RESTRICT ON UPDATE RESTRICT`. The normal migration runner will safely rerun and record the idempotent migration.

### Focused Playwright suite

`playwright/specs/33_attendance_lifecycle_and_verification.spec.js`: **3 blocked / 3** on the final rerun.

All three cases again timed out in the shared login helper because `#loginSubmit` remained disabled. The attendance screens were never reached, so these are not attendance-module failures. Traces, screenshots, and videos were generated under `playwright/test-results/`. Repairing the shared authentication fixture is outside the confirmed attendance findings and remains a release-verification prerequisite.

## 6. Regression Coverage Status

Focused PHP/static regressions now cover the confirmed findings, including:

1. Past subject attendance denied at the shared service boundary without `edit_past_attendance`.
2. Cross-session same-student/same-subject/same-date register isolation.
3. Transfer/promotion behavior in subject and gate historical details.
4. Lifecycle-aware automatic absence, manual absence, and dashboard totals.
5. Per-tenant worker timezone behavior.
6. Gate check-in/check-out and automatic absence audit action registration/transaction coupling.
7. Escaping of student-controlled values in affected attendance renderers.
8. KPI invariance across page number and page size.
9. Historical correction semantics and presence-state accuracy.
10. Export caps, malformed dates, and reversed dates.
11. Failure of the exit-pass status update after a successful use insert.
12. Idempotent batch retry returning success/no-op.
13. Legacy reversed global and weekday timing fields normalizing without changing the effective check-in and late window.

Still recommended: restore the shared Playwright login fixture, then add browser payload assertions for XSS and UI-level historical-permission denial. The server-side and renderer trust boundaries are already covered by the focused suites.

## 7. Completed Remediation Order

### Release blocker — Phase 1 (completed)

1. Fix ATT-REV-001 and ATT-REV-002.
2. Fix session isolation (ATT-REV-003).
3. Restore lifecycle/snapshot correctness (ATT-REV-004 through ATT-REV-006).
4. Fix worker timezone and audit gaps (ATT-REV-007 through ATT-REV-009).
5. Repair the comprehensive PHP lifecycle suite. The shared Playwright login fixture remains a separate test-infrastructure blocker.

### Data/report correctness — Phase 2 (completed)

1. Correct page-wide KPIs and historical kiosk behavior.
2. Protect subject-attendance retention at schema level.
3. Use QR-session denominators consistently.

### Hardening — Phase 3 (completed for confirmed findings)

1. Centralize schedule/date validation and client-safe errors.
2. Cap/stream exports.
3. Harden exit authorization state changes.
4. Remove duplicate audits and make no-op saves successful.
5. Clean up SPA listener lifecycle and canonical URL handling.

## 8. Final Assessment

All 21 confirmed findings are remediated in the current working tree. Shared trust boundaries now enforce historical authorization, escaping, effective roster resolution, session identity, institution timezone, transaction-coupled audit, snapshot-based reporting, backward-compatible validated schedules, bounded exports, and retention-safe foreign keys.

The focused attendance PHP suites and syntax checks pass. Attendance should not yet receive a final browser-E2E release sign-off because the shared Playwright login helper still cannot submit the login form; that blocker occurs before any attendance page is loaded and is documented separately from the resolved attendance findings.
