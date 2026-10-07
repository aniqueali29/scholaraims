# ScholarAIMS Feature History — Subjects & Teacher Assignment (v4.3.0)

> **Document Status**: `CONSOLIDATED HISTORICAL RECORD`
> **Release Target**: `v4.3.0` (Resolved & Verified)
> **Consolidation Date**: September 3, 2026
> **Sources**: `subject.md`, `teacher.md`, `subject_batch.md`

---

## 1. Subject Management & Operational Metadata

### Phase 1 — Subject Identity and Safer Creation
- [x] Confirmed existing tenant-scoped duplicate protection for subject, class, section, and technology.
- [x] Added optional subject codes to create, validation, storage, and subject cards.
- [x] Enforced tenant-scoped code uniqueness through idempotent migration `m024_subject_code_uniqueness.php` and `install/schema.sql`.
- [x] Verified PHP syntax and duplicate-code rejection handling.

### Phase 2 — Operational Subject Metadata
- [x] Added theory/practical type, credit hours, and weekly periods through idempotent migration `m025_subject_operational_metadata.php` and `install/schema.sql`.
- [x] Added edit support and exposed operational metadata in subject cards.

### Phase 3 — Lifecycle and Timetable Safety
- [x] Added archive/restore via `m026_subject_archiving.php`, retaining historical attendance, grades, and timetable relationships.
- [x] Replaced destructive delete with safe archiving; permanent removal permitted only when no records depend on the subject.
- [x] Show timetable and exam usage counts before lifecycle actions.

---

## 2. Default Teacher Assignment Engine

### Data Model & Service Layer
- [x] Added nullable `teacher_id` to `subjects` through migration `m027_subject_teacher_assignment.php`.
- [x] Added composite index `(institution_id, teacher_id)` for assignment lookups.
- [x] Validated that assigned teachers belong to the current institution and are not blocked.
- [x] Extended subject create/update operations to persist default teacher.
- [x] Included assigned teacher in tenant-scoped subject list queries and audit logs.

### UI & Timetable Integration
- [x] Added Assigned Teacher selector in create and edit modals.
- [x] Displayed assigned teacher badge on subject cards with clear-assignment action.
- [x] Preselected subject default teacher in the new timetable-slot form when no explicit teacher is selected.
- [x] Kept timetable conflict engine authoritative for actual teaching slots.

---

## 3. Productivity, Scoping & Boundary Hardening

- [x] **Subject Cloning**: Clones subject scopes (class, section, technology) safely without copying timetable entries.
- [x] **CSV Import/Export**: Tenant-scoped CSV export and two-step import with row-by-row error reporting.
- [x] **Historical Archive Isolation**:
  - Excluded archived subjects from active academic selectors, online class scheduling, enrollment class options, and active subject KPIs.
  - Preserved historical joins for student reports, transcripts, and attendance history.
- [x] **Fail-Closed Restricted Program Scoping**:
  - Restricted users (teachers, coordinators, HODs) with no assigned programs fail closed on subject reads and mutations.
  - Cross-program subject create, edit, archive, restore, and clone requests strictly rejected.
  - Timetable slot creation, updates, deletes, and copy operations bounded by assigned program scope.

---

## 4. Key Architectural Decisions Recorded

1. **Optional Unique Subject Codes**: Codes are optional but strictly unique per institution when supplied.
2. **Archiving Over Deletion**: Soft archiving is preferred; permanent deletion is blocked whenever dependent grades, attendance, or timetable records exist.
3. **Non-Mutating Existing Slots**: Assigning a default teacher to a subject does not mutate published timetable entries.
4. **Zero New External Dependencies**: Built entirely on native PHP, MySQL prepared statements, SPA modular routing, and ScholarAIMS design tokens.
