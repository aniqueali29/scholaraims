# ScholarAIMS Timetable Issue Register

Last updated: 2026-10-04

## Scope and invariant

This register covers timetable filters, slot CRUD, copy/duplicate/drag operations,
teacher and room collision handling, printing, heatmaps, and student-portal reads.

The governing invariant is strict: every timetable belongs to exactly one institution,
academic session, technology/program, class, and (when applicable) section. A slot,
subject, teacher, and student timetable must never cross those boundaries implicitly.

Status values: `Open`, `In progress`, `Resolved`, `Data repair required`.

This audit currently records 77 distinct timetable findings. Findings remain listed after
resolution so the register also documents the enforced behavior and its regression target.

## Critical and high-priority findings

### TT-001 - Replace-copy can delete the target before proving that anything can be copied
- Severity: Critical
- Status: Resolved
- Evidence: `includes/TimetableService.php` (`copyTimetable`)
- Risk: A replace operation can erase a valid target timetable and commit zero useful rows.
- Fix: Build and validate the complete copy plan first. Delete and insert only inside one
  transaction after at least one valid target row is guaranteed. Roll back on any failure.

### TT-002 - Subject technology can differ from slot technology
- Severity: Critical
- Status: Data repair required (new writes blocked)
- Evidence: `saveSlot` validates subject access but not exact equality with the selected
  technology. The live audit found seven mismatched rows.
- Risk: Subjects from one program appear in another program timetable.
- Fix: Require a positive technology and exact `subject.technology_id === slot.technology_id`
  for academic slots. Repair existing mismatches before adding database constraints.

### TT-003 - Technology is not mandatory server-side
- Severity: Critical
- Status: Resolved for new writes; legacy backfill pending
- Evidence: `saveSlot` converts zero to `NULL`; multiple readers treat `NULL` and zero as
  shared across all technologies.
- Risk: A single slot leaks into every program timetable.
- Fix: Require a valid tenant-owned technology for every new slot, including breaks.
  Remove wildcard reads after legacy data is backfilled.

### TT-004 - Copy collision checks miss teacher and room conflicts across technologies
- Severity: High
- Status: Resolved
- Risk: The same teacher or room can be booked simultaneously when copying timetables.
- Fix: Run the same institution/session/day/time teacher and room checks used by normal
  slot saves for every planned copy row before mutation.

### TT-005 - Drag-and-drop updates are race-prone
- Severity: High
- Status: Resolved
- Risk: Concurrent moves can both pass conflict checks and produce overlaps.
- Fix: Use the same deterministic timetable mutex and transaction used by slot saves, then
  re-read and re-check conflicts after acquiring the lock.

### TT-006 - Duplicate creates an invalid `00:00-00:00` database row
- Severity: High
- Status: Resolved
- Evidence: `duplicateSlot` deliberately inserts equal zero times; the lifecycle test
  currently asserts this broken behavior.
- Fix: Duplicate into the editor client-side without persistence, or require valid target
  day/time before inserting. Replace the test with an invalid-time rejection assertion.

### TT-007 - Existing timetable data contains invalid time ranges
- Severity: High
- Status: Data repair required
- Evidence: Live audit found two rows where `end_time <= start_time`.
- Fix: Back up, repair or remove invalid rows, then add application validation and a database
  `CHECK (end_time > start_time)` where supported.

### TT-008 - Class and section validation ignores technology and session
- Severity: High
- Status: Resolved
- Risk: Stale students or subjects from another program/session can authorize a slot.
- Fix: Validate against the active class master plus technology/session-scoped section data.

### TT-009 - Copy remaps subjects by non-unique name
- Severity: High
- Status: Resolved by rejecting ambiguous target names; stable-code mapping remains recommended
- Risk: A subject can be silently mapped to the wrong target record when names repeat.
- Fix: Map by a stable subject identity/code and exact target technology/class/section;
  reject ambiguous or missing mappings.

### TT-010 - Shared `NULL`/zero technology rules contradict separate timetables
- Severity: Critical
- Status: Resolved for technology-enabled institutions
- Risk: Admin, teacher, print, heatmap, and student views can merge program schedules.
- Fix: Backfill legacy rows and change all timetable reads to exact positive technology IDs.

### TT-011 - Lock failure leaves an open transaction
- Severity: Critical
- Status: Resolved
- Evidence: `saveSlot` starts a transaction before `GET_LOCK` and returns without rollback
  when the lock is unavailable.
- Fix: Roll back before returning and add a regression test for the lock-failure path.

### TT-012 - Teacher validation is not bound to the selected technology
- Severity: High
- Status: Resolved
- Risk: A teacher assigned only to Technology A can be scheduled in Technology B by a user
  who manages both programs.
- Fix: Pass the selected technology into teacher validation and require an exact
  tenant-owned `user_technologies` assignment.

### TT-013 - Availability heatmap ignores the selected technology
- Severity: High
- Status: Resolved
- Fix: Accept and validate the selected technology in `getAvailabilityHeatmap`, filter
  slots exactly, and limit staff rows to teachers assigned to that technology.

### TT-014 - Teacher-view printing drops the technology filter
- Severity: High
- Status: Resolved
- Fix: Include technology for teacher print requests and enforce it again server-side.

### TT-015 - Switching views drops all active filters
- Severity: High
- Status: Resolved
- Fix: Preserve technology, class, section, teacher, and day when changing views.

### TT-016 - One permission grants both read and destructive management
- Severity: High
- Status: Resolved
- Risk: Any user allowed to view timetables can save, copy, move, duplicate, or delete.
- Fix: Introduce explicit `timetable_manage` authorization while retaining read-only
  `timetable`; enforce it in controllers and service entry points.

### TT-017 - Timetable table lacks core integrity constraints
- Severity: High
- Status: In progress
- Risk: Orphan technology/staff/session IDs, invalid ranges, duplicates, and races remain
  possible outside the UI.
- Fix: Clean existing data, add tenant-compatible foreign keys and composite indexes, and
  add constraints that the supported MySQL version can enforce safely.
- Progress: migration `m155` normalizes the legacy unassigned-teacher sentinel and adds
  session, technology, and staff foreign keys after refusing orphaned data. Fresh installs
  also receive weekday, time-range, positive-ID, and break-shape checks. Live time-range
  checks remain pending until TT-007 is repaired. Migration `m157` adds insert/update guards
  for tenant-scoped sessions, technologies, staff, subject scope, weekday/time validity, and
  break shape without rewriting ambiguous legacy rows. Migration `m159` makes the break flag
  non-null and restricts direct writes to a real class, boolean break state, and valid color.
  Migration `m160` changes scheduled-subject deletion from cascade to restrict. Migration
  `m161` audits and rejects direct class, teacher, and room overlap writes; the application
  mutex remains the serialization boundary for concurrent scheduling requests.

### TT-018 - Staff joins in class and teacher reads are not tenant-scoped
- Severity: High
- Status: Resolved
- Fix: Join users on both ID and `institution_id` in every timetable query.

### TT-019 - Dashboard accepts an arbitrary technology ID for administrators
- Severity: Medium
- Status: Resolved
- Risk: Forged URLs produce misleading blank or shared views rather than failing closed.
- Fix: Resolve the selected ID only from tenant-owned filter options; reject or normalize
  anything else.

### TT-020 - Browser class matching uses substring comparisons
- Severity: Medium
- Status: Resolved
- Risk: Similar class names such as `1st` and `1st Year` expose incorrect subject options.
- Fix: Store exact class metadata on options/optgroups and compare exact normalized values.

### TT-021 - Color values are not validated server-side
- Severity: Medium
- Status: Resolved
- Risk: A crafted value can inject extra inline CSS declarations and damage timetable UI.
- Fix: Allow only an empty value or a strict six-digit hex color from the supported palette.

### TT-022 - Conflict preview is weaker than the final save path
- Severity: Medium
- Status: Resolved
- Risk: The UI can report no conflict for data that save rejects or corrupt data accepts.
- Fix: Use one shared normalization/validation function for preview and persistence.

## Additional deep-audit findings

### TT-023 - Restricted roles are implicitly authorized for technology zero/NULL
- Severity: Critical
- Status: Resolved
- Evidence: `hasProgramScope` checks only IDs greater than zero.
- Fix: Fail closed for non-positive technology IDs whenever the institution has programs.

### TT-024 - Sectionless slots are treated as members of every section
- Severity: High
- Status: Resolved
- Evidence: class reads and copy source queries use `section = ? OR section IS NULL OR ''`.
- Risk: Editing/copying Section A can include a common slot and duplicate it into Section B.
- Fix: Define common-slot behavior explicitly. For strict section timetables use exact
  section matching; if common slots remain, model and copy them separately once.

### TT-025 - Student portal accepts session-zero and shared-technology rows
- Severity: Critical
- Status: Resolved
- Evidence: `getStudentPortalTimetable` accepts `session_id = 0` and technology NULL/zero.
- Risk: Students can see legacy or another program's timetable.
- Fix: Resolve the student's active admission and query exact institution/session/
  technology/class/section boundaries.

### TT-026 - Subject creation bypasses centralized timetable validation
- Severity: Critical
- Status: Resolved
- Evidence: subject creation inserts timetable rows directly instead of calling the slot
  save policy.
- Risk: It bypasses locking, exact ownership, canonical conflict behavior, and audit rules.
- Fix: Route automatic scheduling through one internal validated slot-creation method or
  remove automatic slot insertion from subject creation.

### TT-027 - Copy reads its source before acquiring the timetable lock
- Severity: High
- Status: Resolved
- Risk: The source can change between planning and insertion, creating an inconsistent copy.
- Fix: Acquire deterministic source and target locks in sorted order, then read and write in
  the same transaction.

### TT-028 - Repeat-day save commits a partial schedule as success
- Severity: High
- Status: Resolved
- Risk: Users can believe a weekly schedule was created although some days were skipped.
- Fix: Make the operation atomic by default, returning structured conflicts before insert;
  allow partial mode only through an explicit UI choice.

### TT-029 - Technology audit lookup is not tenant-scoped
- Severity: Medium
- Status: Resolved
- Risk: Corrupt references can leak a foreign technology name into audit logs.
- Fix: Filter technology lookup by institution/department ownership.

### TT-030 - Break expansion marks every teacher unavailable
- Severity: High
- Status: Resolved
- Risk: An unassigned break is cloned onto every staff row, potentially across programs.
- Fix: Scope breaks to one technology/class/section and render a separate program-level
  break band instead of manufacturing teacher assignments.

### TT-031 - View mode and availability day are not allowlisted centrally
- Severity: Medium
- Status: Resolved
- Risk: Forged values create inconsistent empty states and divergent UI behavior.
- Fix: Normalize view mode to `class|teacher|availability` and day to the seven valid names.

### TT-032 - Internal database errors are returned to the browser
- Severity: High
- Status: Resolved
- Evidence: save and duplicate responses concatenate exception or statement errors.
- Risk: Schema details and operational information can leak to authorized low-privilege users.
- Fix: Log detailed errors server-side with a correlation ID and return a generic message.

### TT-033 - Configured sections are global rather than technology-aware
- Severity: High
- Status: Resolved at timetable runtime; the global setup table remains a legacy administration model
- Evidence: `academic_class_sections` has no technology relationship and all active sections
  are appended to every technology's filter.
- Fix: Add a technology/session-aware class-section association or derive sections from the
  active admission roster and scoped subjects.

### TT-034 - Main overlap indexes omit session, technology, and section
- Severity: High
- Status: Resolved
- Risk: Conflict checks become increasingly expensive and lock broad ranges as data grows.
- Fix: Add query-aligned composite indexes after measuring the exact predicates, including
  institution, session, technology, class/teacher/room, day, section, and times.

### TT-035 - Print technology join is not tenant-scoped
- Severity: Medium
- Status: Resolved
- Risk: Corrupt references can display another tenant's technology name.
- Fix: Join technology through its tenant-owned department and validate the selected ID.

### TT-036 - Current tests preserve invalid duplicate behavior
- Severity: High
- Status: Resolved
- Evidence: the lifecycle test expects `00:00-00:00` after duplication.
- Fix: Replace that assertion with rejection/no-persistence behavior and add exact
  technology, lock rollback, student isolation, print-filter, and cross-tenant join tests.

### TT-037 - Class-scoped mutexes do not protect institution-wide teacher and room conflicts
- Severity: Critical
- Status: Resolved
- Evidence: save, drag, and copy previously used different class/target lock names while
  teacher and room conflicts span every class and technology.
- Risk: Concurrent requests for two classes can double-book the same teacher or room.
- Fix: Use one deterministic institution timetable mutation lock across save, drag, and
  copy. Copy must lock source rows before planning. Add a two-connection race regression.

### TT-038 - Copy accepts an arbitrary target class or section
- Severity: High
- Status: Resolved
- Evidence: `copyTimetable` validates sessions and source rows but not target class/section
  membership before inserting.
- Risk: Forged requests create schedules for nonexistent academic scopes.
- Fix: Resolve the target against tenant/session/technology-scoped active class and section
  data before any delete or insert.

### TT-039 - Copy can retain a teacher outside the target technology
- Severity: Critical
- Status: Resolved
- Evidence: copied staff IDs receive collision checks but no exact target-program assignment
  validation.
- Risk: A teacher from Technology A is silently assigned to Technology B.
- Fix: Validate every non-null copied teacher with the target technology before mutation;
  reject the copy or explicitly clear the teacher with a visible warning.

### TT-040 - Copy subject mapping ignores target section
- Severity: High
- Status: Resolved
- Evidence: target subjects are selected by institution, class, and technology only.
- Risk: a Section B subject can be mapped into a Section A timetable when its name is unique.
- Fix: Include exact target section in subject identity, and use stable subject codes/IDs
  rather than display names when cross-scope mapping is required.

### TT-041 - Replace-copy can commit a partial timetable after deleting the target
- Severity: Critical
- Status: Resolved
- Evidence: teacher, room, and invalid-time rows are skipped during copy; any positive copied
  count still commits after target deletion.
- Risk: a complete target timetable is replaced with an incomplete schedule.
- Fix: Preflight every source row. In replace mode, roll back on any skipped or unmappable row
  and preserve the original target unchanged.

### TT-042 - Missing active session can merge or create historical timetable data
- Severity: Critical
- Status: Resolved
- Evidence: many runtime queries use `(session_id = ? OR ? = -1)` and subjects construct the
  service with `-1` when no session is active.
- Risk: the timetable page can merge multiple sessions; mutations can target or insert an
  invalid session rather than failing closed.
- Fix: Runtime timetable CRUD/read methods must require a positive active session and use
  exact session equality. Historical print/copy must use separately validated explicit IDs.

### TT-043 - Existing source technology mismatches can be propagated by copy
- Severity: Critical
- Status: Resolved
- Evidence: copy checks whether a user may access both technology IDs but does not require
  `slot.technology_id === subject.technology_id === selected source technology`.
- Risk: already-corrupt rows spread into otherwise clean target schedules.
- Fix: Reject any source row whose slot, subject, or requested source technology differs;
  repair source data before retrying.

### TT-044 - Slot edits authorize before locking and can report a deleted row as saved
- Severity: High
- Status: Resolved
- Evidence: edit lookup occurred before `GET_LOCK`; the later update checked only ID and
  institution and treated successful execution as a saved row.
- Risk: a concurrent delete can make an edit silently disappear while the UI reports success.
- Fix: after acquiring the mutation lock, re-read the exact institution/session row with
  `FOR UPDATE`, fail if missing, and include exact session ownership in the update predicate.

### TT-045 - Blank-section copy treats every target section as one scope
- Severity: Critical
- Status: Resolved
- Evidence: an omitted target section previously removed the section predicate from source,
  validation, collision, subject mapping, and replace-delete queries.
- Risk: a crafted replace-copy request could merge source sections and delete every section
  of the target class and technology.
- Fix: Normalize blank section to the explicit sectionless identity and require exact
  `COALESCE(section, '')` equality through every copy stage.

### TT-046 - Student portal timetable trusts stale student master placement
- Severity: Critical
- Status: Resolved
- Evidence: the portal derived class, section, and technology directly from `students`,
  although promotion and transfer history is authoritative in `student_admissions`.
- Risk: after a transfer or promotion, a student can receive the old program timetable.
- Fix: Require exactly one tenant/session-scoped active admission joined to an active student;
  fail closed for missing, ambiguous, sectionless, or technology-less placement.

### TT-047 - Slot deletion bypasses the institution timetable mutation lock
- Severity: Critical
- Status: Resolved
- Risk: delete can remove a source row while save, drag, or copy holds the scheduling lock,
  invalidating the operation's conflict and copy plan.
- Fix: acquire the shared institution mutex, lock the exact session row with `FOR UPDATE`,
  authorize, delete exactly one row, and commit atomically.

### TT-048 - Section rename silently commits failed table updates
- Severity: Critical
- Status: Resolved
- Evidence: failed prepares and executes were ignored inside the rename transaction.
- Risk: one subsystem can retain the old section while another commits the new section.
- Fix: fail and roll back on every prepare/execute error, hide database details from the
  browser, and hold the timetable mutation lock during the rename.

### TT-049 - Class and section rename omit active admission placement
- Severity: Critical
- Status: Resolved
- Risk: timetable rows are renamed while `student_admissions` retains the old placement,
  making the correct student portal timetable disappear after a rename.
- Fix: update `student_admissions` in the same locked transaction and verify the portal still
  resolves the renamed class and section.

### TT-050 - Copy without a source technology merges every program
- Severity: Critical
- Status: Resolved
- Risk: omitting `from_technology_id` reads every source program and can remap those subjects
  into one target technology.
- Fix: require exact positive source and target technologies whenever the institution has a
  technology model; preserve zero only for installations that genuinely have no programs.

### TT-051 - Program readers aggregate technologies when selection is omitted
- Severity: Critical
- Status: Resolved
- Evidence: class, teacher, heatmap, and section readers treated technology zero as all
  programs available to the caller.
- Risk: a forged or stale URL merges otherwise independent technology timetables.
- Fix: technology-enabled institutions fail closed unless one exact technology is selected;
  restricted scope also requires at least one positive authorized technology argument.

### TT-052 - Renaming into an existing section key falsely reports success
- Severity: Critical
- Status: Resolved
- Evidence: updating `academic_class_sections` directly can violate its unique
  institution/class/section key; the old implementation ignored that failure.
- Risk: configuration stays on the old section while academic records move to the new one.
- Fix: merge/reactivate target configuration rows with an upsert, retire source rows, and
  roll back the full rename if any later table update fails.

### TT-053 - Portal admission lookup lacks a composite scope index
- Severity: Medium
- Status: Resolved
- Risk: login-time timetable reads scan every admission for a student as lifecycle history
  grows, despite filtering by tenant, student, session, and status.
- Fix: add a query-aligned composite index ending in ID for deterministic ambiguity checks.

### TT-054 - Conflict preview and final save apply different ownership rules
- Severity: High
- Status: Resolved
- Evidence: preview checked subject technology but not its class, section, or whether the
  target class/section existed in the selected program.
- Risk: the UI reports a clean slot and the authoritative save rejects it later.
- Fix: run exact class, section, subject, teacher, technology, day, and time validation in
  preview before collision queries.

### TT-055 - Permissive PHP date parsing accepts non-clock timetable input
- Severity: High
- Status: Resolved
- Evidence: `strtotime()` was used directly on request values.
- Risk: relative date text or malformed values can pass application validation and reach a
  MySQL `TIME` column with environment-dependent conversion behavior.
- Fix: accept only strict `HH:MM` or `HH:MM:SS` 24-hour values and compare integer seconds.

### TT-056 - Section-specific subjects can be scheduled in another section
- Severity: High
- Status: Resolved
- Evidence: save validated subject class and technology but ignored a non-empty subject
  section.
- Risk: a subject configured for Section A can appear in Section B when both sections exist.
- Fix: allow a subject in another section only when the subject itself is explicitly
  section-neutral; enforce the same rule in preview and save.

### TT-057 - Section choices trust stale student-master placement
- Severity: High
- Status: Resolved
- Evidence: section discovery read `students.class_name/section` directly even after the
  admission lifecycle became authoritative.
- Risk: promotions or transfers leak old sections into the active timetable dropdown.
- Fix: derive sections from active admissions for the selected session and technology;
  use student-master rows only when that student has no admission for the session.

### TT-058 - Class dropdown is assembled before applying technology scope
- Severity: High
- Status: Resolved
- Evidence: dashboard and print received the institution-wide class list, then applied the
  technology only to timetable rows.
- Risk: a class belonging only to another program can become the default and show a false
  empty timetable.
- Fix: rebuild the class choices from active admissions and subjects for the selected
  session/technology before validating or defaulting the selected class.

### TT-059 - A currently scheduled subject can be archived
- Severity: High
- Status: Resolved
- Evidence: subject archive changed only `is_archived`; active timetable dependencies were
  not checked.
- Risk: the current grid retains a subject that disappears from scheduling controls, making
  correction and replacement confusing.
- Fix: block archive while the subject has slots in the active session; historical-session
  slots remain preserved.

### TT-060 - Class and section removal checks stale student-master rows
- Severity: High
- Status: Resolved
- Evidence: removal guards counted only `students.class_name/section`.
- Risk: a configured class or section can be removed despite active admissions, or an old
  master placement can incorrectly block removal.
- Fix: count active admissions first and include only legacy students without an active
  admission record.

### TT-061 - Class identity is still stored as mutable free text
- Severity: High
- Status: Open
- Evidence: timetable, subject, student, and admission records carry class labels such as
  `1st` and `1st Year` instead of one enforced class foreign key.
- Risk: spelling variants split one academic year into multiple dropdown choices and can
  strand schedules after partial renames.
- Fix: backfill canonical `academic_class_id` references, reject ambiguous mappings, then
  retain class text only as a display snapshot during a compatibility period.

### TT-062 - Timetable action permission is treated as a disabled feature module
- Severity: Critical
- Status: Resolved
- Evidence: `checkPermission('timetable_manage')` passed through institution module
  enablement, where only the parent `timetable` module exists; the rejection occurred before
  the super-admin/owner bypass.
- Risk: every create, copy, print, edit, drag, duplicate, and delete control disappears even
  for root administrators after separating read and manage permissions.
- Fix: classify `timetable_manage` as a core action permission so module enablement remains
  governed by `timetable` and role authorization governs the action independently.

### TT-063 - Timetable session column defaults to an invalid sentinel
- Severity: High
- Status: Resolved
- Evidence: `timetables.session_id` defaulted to `0`, and a regression fixture inserted rows
  with that value before repairing them afterward.
- Risk: any direct writer that omits the session can create an unowned timetable or fail only
  after foreign keys are introduced.
- Fix: migration `m156` rejects existing invalid rows and changes the column to an explicit
  non-null session with no default. Timetable fixtures now create the session first.

### TT-064 - Homework and Online Classes trust an unmaintained timetable department field
- Severity: High
- Status: Resolved
- Evidence: both services selected `timetables.department_id`, while canonical timetable
  save and copy operations do not populate that denormalized column.
- Risk: class/section choices sourced from a timetable carry a missing or stale department,
  causing wrong program targeting in homework and live-class workflows.
- Fix: derive the department through `timetables.technology_id -> technologies.dept_id` and
  tenant-scope the department join. Regression coverage verifies both consumers.

### TT-065 - Student dashboard bypasses the hardened portal timetable scope
- Severity: Critical
- Status: Resolved
- Evidence: `StudentPortalService::getStudentOverviewData` queried timetable rows without a
  session predicate and accepted blank section, department, or technology as universal.
- Risk: a student dashboard can show schedules from a historical session, another program,
  or another section even though the dedicated timetable page is correctly scoped.
- Fix: remove the duplicate permissive query and reuse
  `TimetableService::getStudentPortalTimetable`, which requires one exact active admission
  and exact session, technology, class, and section identity.

### TT-066 - Attendance subject fallback crosses technology boundaries
- Severity: Critical
- Status: Resolved
- Evidence: `AttendanceService::getSubjectsForClass` accepted timetable or subject rows with
  zero/NULL technology and, when no scoped result existed, returned every subject in the
  institution/class.
- Risk: an operator can record attendance against a subject belonging to another program.
- Fix: require exact subject technology, retain only explicit section-neutral subjects, scope
  day-based choices through an exact session/technology/section timetable `EXISTS`, and
  remove the unscoped fallback.

### TT-067 - Attendance timetable suggestion ignores the selected technology
- Severity: Critical
- Status: Resolved
- Evidence: the browser posted `technology_id`, but `attendance_ajax.php` discarded it and
  all three suggestion queries omitted both session and technology.
- Risk: "running now", "next", or "previous" can suggest another program or historical
  session's subject, leading to attendance corruption.
- Fix: forward and require technology, then match exact institution, session, technology,
  class, section, day, and time in every suggestion state.

### TT-068 - Teacher dashboard quiz access trusts historical timetable assignments
- Severity: High
- Status: Resolved
- Evidence: teacher quiz list and active-count subqueries matched timetable technology or
  subject by teacher/institution but omitted the selected academic session.
- Risk: a teacher assigned to a program in an old session can see current-session quiz
  activity for that program after the assignment has ended.
- Fix: fail closed without an active session and require the exact session in both timetable
  authorization subqueries.

### TT-069 - Department roster combines timetable workload across all sessions
- Severity: Medium
- Status: Resolved
- Evidence: `DepartmentService::getDepartmentStaffRoster` counted every timetable row for a
  teacher, regardless of the selected academic session.
- Risk: weekly teaching load grows after every session and misrepresents current staffing.
- Fix: accept an explicit session scope and pass the institution's active session from both
  department controller paths. A negative session remains an intentional all-history mode.

### TT-070 - Creating the first section rewrites student placement globally
- Severity: Critical
- Status: Resolved
- Evidence: `TimetableService::createClassSection` updated every active unsectioned student
  with the same free-text class name, without session or technology scope.
- Risk: creating a timetable filter option silently moves students from multiple sessions
  and technologies, while authoritative `student_admissions` placement remains unchanged.
- Fix: class/section configuration now changes only the configuration tables. Student
  placement must be performed explicitly through the admission or transfer lifecycle.

### TT-071 - Timetable copy cannot map an explicitly section-neutral target subject
- Severity: High
- Status: Resolved
- Evidence: normal slot validation permits a blank subject section as intentionally common,
  but copy mapping previously required the subject section to equal the target section.
- Risk: a valid timetable can be created manually but cannot be copied to the same academic
  scope, producing inconsistent behavior and failed rollout between classes.
- Fix: copy mapping accepts exact-section or explicitly section-neutral target subjects and
  still rejects duplicate-name ambiguity rather than guessing a subject identity.

### TT-072 - Scope probes contradict section-neutral subject policy
- Severity: High
- Status: Resolved
- Evidence: conflict preview and save allow a blank subject section to serve any section,
  while `timetableScopeExists` and copy target validation previously required exact section
  text before recognizing that same subject as valid configuration.
- Risk: a valid neutral subject is visible in controls but cannot create or receive a slot
  unless an unrelated student row happens to establish the section first.
- Fix: subject-backed scope checks now accept exact-section or explicitly neutral subjects;
  student and admission placement checks remain exact. Regression coverage proves copy to a
  neutral-only target without relying on a student fixture.

### TT-073 - Teacher filters are selected before applying technology scope
- Severity: High
- Status: Resolved
- Evidence: interactive and print teacher views defaulted to the first institution-wide
  teacher and only afterward applied the requested technology to timetable rows.
- Risk: switching programs can leave an ineligible teacher selected, producing a false empty
  timetable or a confusing teacher dropdown containing staff from other programs.
- Fix: resolve the technology first, rebuild teacher options from exact program membership,
  then default or validate the selected teacher. Interactive and print regression assertions
  verify that Technology B exposes and selects only its eligible teacher.

### TT-074 - Non-boolean break flags bypass timetable row semantics
- Severity: High
- Status: Resolved
- Evidence: `is_break` was nullable and neither the live trigger nor fresh schema explicitly
  rejected values outside `0|1`; SQL `CHECK` expressions can also accept an unknown result.
- Risk: one reader can treat `2` as a break while another `is_break = 0` predicate treats it
  as neither a lesson nor a break, corrupting conflicts, workload, and display behavior.
- Fix: migration `m159` audits existing rows, makes `is_break` non-null, rebuilds write guards
  to require `0|1`, and also rejects blank classes and malformed colors. The fresh schema
  carries the same non-null and boolean-shape rule; a live rejection probe passed.

### TT-075 - Deleting a subject silently cascades into timetable deletion
- Severity: Critical
- Status: Resolved
- Evidence: the timetable subject foreign key used `ON DELETE CASCADE`, despite the service
  layer explicitly checking or removing timetable dependencies before subject deletion.
- Risk: any direct, maintenance, or future subject delete can erase scheduled lessons without
  timetable authorization, the mutation lock, user confirmation, or an audit entry.
- Fix: migration `m160` replaces the cascade with `ON DELETE RESTRICT`; fresh installs use
  the same rule. Explicit force deletion still removes timetable rows first in its audited
  transaction, while a direct scheduled-subject delete is now regression-tested as rejected.

### TT-076 - Database write guards permit direct scheduling overlaps
- Severity: Critical
- Status: Resolved
- Evidence: the service checks class, teacher, and room collisions, but the database trigger
  previously enforced only ownership and row shape, allowing a direct writer to overlap a
  valid slot.
- Risk: imports, maintenance scripts, or a future endpoint that bypasses the service can
  double-book a class, teacher, or room and poison every downstream timetable view.
- Fix: migration `m161` refuses installation when existing overlaps are present, then adds
  class/program/section, teacher, and room overlap checks to both insert and update guards.
  The institution timetable mutex still serializes application concurrency; a direct overlap
  rejection is covered by regression testing.

### TT-077 - Technology filters hide globally configured classes and sections
- Severity: High
- Status: Resolved
- Evidence: `getClassesForTechnology` replaced the global class list with classes inferred
  from technology-linked students and subjects, while `getSectionsForClass` deliberately
  skipped `academic_class_sections` whenever a technology was selected.
- Risk: valid empty year/section scopes cannot be selected or scheduled for a technology;
  administrators see only the year and section already carrying roster or subject data.
- Fix: merge active global classes into every authorized technology selector and merge the
  selected class's active global sections into its section selector. Actual timetable rows,
  subjects, teachers, and student data remain exact-technology scoped. Scope validation now
  accepts those configured sections for new slots, with ownership regression coverage.

## Existing data observations

- Seven live rows (`81, 83, 85, 87, 89, 91, 93`) in session 1 assign the C.I.T
  `App. Mathematics` subject to Electrical Section B slots. No equivalent Electrical subject
  currently exists, so safe repair requires an academic choice: create/map the intended
  Electrical subject or remove those slots.
- Two live rows have invalid time ranges: row `14` stores `11:30-01:00`, and row `24`
  stores `22:30-11:00`. Their intended AM/PM values cannot be proven from the database and
  must be confirmed before update or deletion.
- No current teacher-technology mismatch was found; new writes now reject one.
- No current exact duplicate or overlap pair was found, but database constraints do not
  prevent either.

## Repair order

1. Centralize and enforce exact slot scope and validation.
2. Fix transaction cleanup, tenant-scoped joins, heatmap/print/filter propagation.
3. Repair invalid and cross-technology data with a reviewed migration/tool.
4. Make copy, repeat, drag, and duplicate operations atomic and policy-driven.
5. Separate read/manage permissions and close student-portal leakage.
6. Add database constraints/indexes only after data cleanup.
7. Run PHP syntax checks, focused service tests, RBAC tests, student portal tests, and
   timetable Playwright coverage.

## Implementation status

- Resolved in code: 73 of 77 findings.
- Data decision required: TT-002 and TT-007. New invalid writes are blocked, but the seven
  cross-technology rows and two invalid-time rows listed above cannot be corrected without
  choosing their intended subject/time values.
- Schema work pending: TT-017 now has query-aligned indexes and reference foreign keys.
  Enforcing the live time-range check must follow TT-007 so deployment does not reject the
  two ambiguous legacy rows; fresh installations already receive the complete checks.
- Architectural migration pending: TT-061 requires a coordinated class-ID backfill across
  timetable, subjects, students, admissions, attendance, and related modules; it is not a
  timetable-only patch.

## Verification completed

- PHP syntax checks passed for the timetable service/controller, authorization context,
  permission test, and timetable E2E fixture scripts.
- JavaScript syntax validation passed for `student_management/assets/js/timetables.js`.
- Timetable lifecycle/conflict suite passed all 9 cases.
- Ownership, staff/technology scoping, student-portal scope, and permission matrix suites
  passed with zero retained test fixtures.
- Browser coverage passed all 6 Chromium timetable workflows, including repeat scheduling,
  teacher assignment, conflict preview, add/edit, grid rendering, and print behavior.
- Route-security audit passed for anonymous access and missing-CSRF rejection.
- Migrations `m155` through `m161` are recorded in the live schema ledger; both timetable
  insert/update guards are installed, and an immediate rerun reported the modular migration
  pipeline fully up to date.
- A clean temporary database imported `install/schema.sql` successfully with 6 timetable
  checks, 5 foreign keys, and an explicit non-null/no-default session reference; the
  temporary database was removed after verification.
- Academic operations passed all 10 lifecycle cases; Attendance passed all 8 lifecycle
  cases plus batch checks; Department workload passed all 6 aggregate cases; Homework,
  Online Class, subject-archive, and dashboard isolation/access suites also passed.
- A final isolated database imported the canonical schema, applied every modular migration,
  installed both timetable write guards, enforced a required session with no default, and
  was removed after verification. Timetable copy now has regression coverage for a
  section-neutral target subject, and class configuration tests prove student placement is
  not rewritten as a side effect.
- The two timetable Playwright specifications passed all 6 Chromium workflows after the
  stricter guards were installed. The guarded residue executor then verified the 100.37 MB
  pre-cleanup backup and removed 184 explicit E2E/dev records, including the temporary test
  tenant and restored E2E accounts.
