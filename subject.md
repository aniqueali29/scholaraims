# Subject Management Improvement Plan

This plan builds on the existing tenant-scoped Subjects module. Each phase is independently deployable and keeps controllers thin, with validation in `TimetableService`.

## Phase 1 — Subject identity and safer creation

- [x] Confirm existing tenant-scoped duplicate protection for subject, class, section, and technology.
- [x] Add optional subject codes to create, validation, storage, and subject cards.
- [x] Enforce tenant-scoped code uniqueness through an idempotent migration and fresh-install schema.
- [x] Verify PHP syntax and duplicate-code handling.

## Phase 2 — Operational subject metadata

- [x] Add theory/practical type, credit hours, and weekly periods through an idempotent migration and fresh-install schema update.
- [x] Add edit support and show this metadata in the subject list.

## Phase 3 — Lifecycle and timetable safety

- [x] Add archive/restore, retaining historical attendance, grades, and timetable relationships.
- [x] Replace destructive delete as the normal action; allow permanent removal only when no records depend on the subject.
- [x] Show timetable/exam usage before lifecycle actions.

## Phase 4 — Teaching ownership and productivity

- [x] Assign a teacher to a subject scope (class, section, technology) with RBAC and institution scoping.
- [x] Add search, filters, and duplicate-safe clone-from-scope workflow.
- [x] Add CSV import/export with tenant-scoped validation and row error reporting.

## Phase 5 — Access and audit review

- [x] Confirm manager/teacher capabilities through existing permissions; teachers are read-only and students remain isolated.
- [x] Audit create, edit, archive, restore, import, clone, and assignment changes.
- [x] Run targeted RBAC, tenant-isolation, and SPA-navigation checks.

## Decisions recorded

- Subject codes are optional and unique within an institution when supplied.
- Archive is preferred over deletion once Phase 3 is available.
- No new dependency is required; the existing PHP, MySQL, SPA, toast, and audit patterns cover this work.
