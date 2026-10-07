# Student Section Management Plan

Last updated: 2026-10-04

## Objective

Add a secure `Manage Student Sections` workflow to the Classes & Sections page so
authorized users can divide the active-session roster of a class into configured
sections without changing a student's technology, class, or historical enrollment.

## Product Rules

1. The workflow starts from a class card, so the class is fixed for the operation.
2. Super Admin and Admin may select any tenant-owned technology.
3. Faculty, HOD, coordinator, teacher, staff, and custom restricted roles may select
   only technologies explicitly assigned to their user account.
4. `All Technologies` means all technologies permitted to the current user, never a
   tenant or authorization bypass.
5. Technology selection filters the student pool only. Section assignment must never
   change a student's technology.
6. Only active students from the institution's active academic session and selected
   class may be returned or updated.
7. Destination sections must be active configured sections for the selected class.
8. `student_admissions` is the active-session source of truth. The matching `students`
   row is synchronized for legacy modules after the admission update succeeds.
9. Every bulk change is atomic and audit logged. Any invalid or stale student aborts
   the complete operation rather than applying a partial result.
10. Historical admissions, attendance, fees, results, and prior-session placement are
    not rewritten.

## User Experience

Add a people-management action to every class card. It opens a responsive three-step
modal contained within the viewport.

### Step 1 - Scope

- Show the fixed class name and active academic session.
- Show permitted technologies as checkboxes.
- Provide `All permitted technologies` for fast selection.
- Display a clear empty state when the user has no assigned technologies.

### Step 2 - Assign

- Load students only after a valid technology selection.
- Show name, roll number, technology, current section, and destination section.
- Provide search, select-all-visible, per-student selection, and a bulk destination
  section control.
- Show live totals for loaded, selected, Section A, Section B, and unassigned students.
- Submit only students whose destination differs from their current section.

### Step 3 - Review

- Group the pending changes by technology and destination section.
- Show the exact number of students being moved.
- Require explicit confirmation before the transaction is submitted.
- Refresh the Classes & Sections module after success so all counters are current.

## Architecture

### Controller

Extend `student_management/manage_classes.php` with three CSRF-protected AJAX actions:

- `section_management_scope`
- `section_management_students`
- `assign_student_sections`

The controller remains thin and delegates all scope resolution, reads, validation, and
writes to `SectionManagementService`.

### Service

Add service methods to:

- resolve tenant-owned technologies allowed for the current user;
- return active configured sections for a class;
- return the canonical active-session roster for selected technologies;
- atomically apply validated student-to-section assignments;
- synchronize the legacy student placement field; and
- write one summarized audit event.

All SQL uses prepared statements and explicit `institution_id` and session boundaries.

### Frontend

Extend the existing classes view, `classes.js`, and `classes.css`. Reuse Bootstrap's
local modal runtime, existing toast behavior, and delegated SPA event pattern. No new
dependency is required.

## Security and Integrity Controls

- Existing `manage_classes` permission is required for every action.
- CSRF is required for scope reads, roster reads, and writes.
- Submitted technology IDs are intersected with server-resolved permission scope.
- Student IDs are re-read under row locks during assignment.
- Class, session, institution, status, and technology are validated for every student.
- Destination sections are validated against active class-section configuration.
- Duplicate student IDs, malformed JSON, empty updates, and oversized batches fail closed.
- A transaction and row locks prevent partial movement and stale concurrent updates.
- Responses expose only the contact-free fields required by this workflow.

## Verification Plan

1. PHP and JavaScript syntax checks.
2. Service regression covering Super Admin multi-technology access.
3. Restricted-role test proving assigned-technology-only visibility and writes.
4. Cross-tenant, cross-session, cross-class, hidden-technology, and invalid-section
   rejection tests.
5. Atomic rollback and legacy-row synchronization checks.
6. Audit-log assertion and test-fixture teardown verification.
7. Existing class-management, timetable ownership, academic lifecycle, SPA navigation,
   and authorization regressions.
8. Responsive browser verification for desktop and mobile modal layouts.

## Benefits

- Fast roster division without editing students one at a time.
- Correct faculty-level visibility and safer delegation.
- Accurate timetable, attendance, and subject grouping from one canonical placement.
- Reduced section imbalance through clear counts and bulk assignment.
- Traceable administrative changes with no historical record corruption.

## Completion Criteria

The feature is complete only when authorized users can load and move eligible students,
unauthorized scopes fail closed, all changes are atomic and audited, counters refresh,
the modal remains usable on mobile, and all targeted regression tests pass with no test
records retained.

## Implementation Status

Completed on 2026-10-04:

- Added the three-step responsive workflow to Classes & Sections.
- Added tenant, session, class, role, and technology-scoped roster reads and writes.
- Added atomic admission/student synchronization with a mandatory audit insert.
- Added explicit handling for unassigned students so opening the modal cannot silently
  assign them to the first section.
- Added focused database and browser regressions.
- Verified PHP/JavaScript syntax, section service behavior, global class/section scope,
  timetable ownership, restricted staff scoping, academic lifecycle compatibility,
  anonymous/CSRF route protection, and desktop/mobile modal containment.
