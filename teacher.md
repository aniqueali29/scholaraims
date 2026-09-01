# Subject Teacher Assignment Plan

## Goal

Assign one default teacher to each subject scope. Existing timetable slots may retain or override their own teacher, so this feature does not silently change published schedules.

## Phase 1 — Data model

- [x] Add nullable `teacher_id` to `subjects` through an idempotent migration.
- [x] Add an `(institution_id, teacher_id)` index for subject assignment lookups.
- [x] Update `install/schema.sql` for fresh installations.

## Phase 2 — Service layer

- [x] Reuse active institution users in roles `teacher`, `staff`, `hod`, and `coordinator` as eligible teachers.
- [x] Validate that an assigned teacher belongs to the current institution and is not blocked.
- [x] Extend subject create/update operations to save the default teacher.
- [x] Include the assigned teacher in tenant-scoped subject list queries and audit logs.

## Phase 3 — Subject UI

- [x] Add an optional Assigned Teacher selector to create and edit forms.
- [x] Display the assigned teacher on subject cards.
- [x] Permit clearing an assignment.

## Phase 4 — Timetable integration

- [x] Keep existing timetable `staff_id` values unchanged.
- [x] Use the subject default teacher only when creating a future timetable slot with no explicit teacher selected.
- [x] Keep timetable conflict checks authoritative for actual teaching slots.

## Phase 5 — Access and verification

- [x] Keep assignment management behind the existing `subjects` permission with teacher read-only enforcement.
- [x] Ensure teachers have read-only access to their assigned subjects through role and technology rules.
- [x] Verify SPA event reinitialization with a delegated-event binding guard.
- [x] Verify migration idempotency and cross-tenant update rejection at runtime.

## Decisions

- One default teacher per subject is the initial scope.
- The assignment is optional.
- No new staff table, login flow, or dependency is needed; the existing `users` table is authoritative.
