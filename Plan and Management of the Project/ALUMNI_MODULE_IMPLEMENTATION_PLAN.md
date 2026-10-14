# ScholarAIMS Alumni Directory — Implementation Plan

**Status:** Core v1 implemented on 2026-10-08; legacy records without explicit completion evidence remain visibly flagged for review
**Prepared:** 2026-10-08
**Scope:** Alumni lifecycle consistency, read-only alumni directory, profile/history access, and directory export
**Delivery size:** Medium feature with a lifecycle data-integrity prerequisite

## 1. Decision

Build a dedicated **Alumni Directory** page, but do not create a second person registry or copy student records into an `alumni` table.

The existing `students` record remains the canonical person profile. Alumni membership is a historical fact derived from an official admission-completion event. The page will reuse the Student Directory's visual patterns, search behavior, profile/dossier actions, program restrictions, pagination, and export infrastructure while presenting alumni-specific fields and filters.

This distinction is required because:

- a regular student may complete First, Second, and Third Year;
- a direct-entry student may legitimately complete only Second and Third Year;
- a transfer student may have only part of the academic history inside ScholarAIMS;
- a re-admitted student may have multiple admission periods;
- a graduate who is later re-admitted remains an alumnus even while their current `students.status` is `active`.

Therefore, the Alumni Directory must not be implemented as only `students.php?status=graduated`.

## 2. Existing foundation to reuse

ScholarAIMS already contains most of the required lifecycle foundation:

- `students.status` supports `graduated` as a compatibility/current-state value.
- `student_admissions.status = 'completed'` represents an officially completed admission.
- `student_admission_status_history` records `action_type = 'complete'`, an effective completion date, remarks, and the actor.
- `student_promotion_history` supports `action_type = 'graduate'` and `readmit`.
- `AdmissionLifecycleService::completeAdmission()` completes an admission and synchronizes the student compatibility status.
- `PromotionService::applyPromotion()` supports bulk graduate and readmit operations.
- `StudentService`, the Students views, `students.js`, and `PreviewService` already provide reusable directory, filtering, pagination, profile, dossier, and export patterns.
- technology/program restrictions already fail closed for restricted roles.

## 3. Mandatory prerequisite: unify graduation writes

### Current inconsistency

There are presently two graduation paths:

1. Admission Lifecycle changes `student_admissions.status` to `completed`, writes `student_admission_status_history`, and synchronizes `students.status` to `graduated`.
2. Promotion Management changes only `students.status` to `graduated` and writes `student_promotion_history`.

An authoritative Alumni Directory cannot safely depend on either path until both produce the same canonical completion record.

### Required correction

- Make `AdmissionLifecycleService` the single owner of admission completion.
- Add a reusable bulk-completion method so single and bulk graduation use the same transaction rules.
- Route Promotion Management's `graduate` action through that canonical method.
- In the same transaction:
  - lock the tenant-scoped student and active admission;
  - require a valid completion date;
  - change the selected/latest active admission to `completed`;
  - write the `student_admission_status_history` completion event;
  - synchronize `students.status` for compatibility;
  - preserve the existing `student_promotion_history` graduate projection if Promotion History still consumes it;
  - write the normal audit event with actor and safe remarks.
- Repeated completion requests must be idempotent and must not create duplicate history.
- Graduation must fail closed when the student/admission belongs to another institution or an unauthorized program.

The completion action remains an explicit authorized staff decision. Examination results may be displayed as a readiness warning, but v1 must not automatically declare a student graduated solely from per-subject marks because the current examination schema does not establish a complete, published program-award decision.

## 4. Alumni membership and data rules

### Canonical membership

A student is an alumnus when at least one tenant-scoped `student_admissions` row has an official `completed` transition supported by completion history.

Current status is displayed separately:

| Completion history | Current admission | Alumni directory result |
| :--- | :--- | :--- |
| Completed | None | Alumni |
| Completed | Later active re-admission | Alumni + Current Student |
| Completed | Later inactive/dropout/cancelled admission | Alumni + Former/Re-admitted History |
| No completion | Active/inactive/suspended | Not alumni |
| Legacy `students.status = graduated` without completion evidence | Data-quality exception pending reconciliation |

### Graduation details

For each alumnus, derive:

- completion date and graduation year from the canonical completion history event;
- final admission, class, section, academic session, department, technology/program, shift, and final roll number from the completed admission;
- original entry route from the earliest reliable admission (`regular`, `direct_2nd_year`, `transfer`, or `readmission`);
- classes/years attended from the student's tenant-scoped admission timeline and promotion history;
- current relationship from the latest admission after the completion event;
- contact and identity fields from the existing `students` profile.

Do not require a First Year record for direct-entry students. Do not synthesize a missing year. Display attended years/classes exactly as supported by stored history, for example `2nd Year → 3rd Year`.

### Multiple completions

If a person completes more than one program/admission lifecycle, v1 will show one directory row per completed award/admission, not one row per person. This prevents a later qualification from overwriting an earlier one. The row links back to the same canonical student profile.

## 5. Legacy reconciliation

Before enabling the page for production, add an idempotent reconciliation step that reports these cohorts:

- completed admission with no completion-history event;
- `students.status = 'graduated'` with no completed admission;
- `student_promotion_history.action_type = 'graduate'` with no completed admission;
- completed admission followed by a valid active re-admission;
- contradictory or cross-tenant history.

Repair only when the completion date and target admission can be proven:

1. prefer an existing completion-history effective date;
2. otherwise use the matching promotion-history date;
3. never invent a graduation date from the current date;
4. quarantine/report ambiguous rows for administrator review rather than guessing.

The upgrade migration must be deterministic and idempotent. If ambiguous production data requires human decisions, ship a dry-run audit/repair tool instead of silently rewriting it. Update `install/schema.sql` for any added indexes so fresh installs and upgrades remain equivalent.

Recommended indexes, subject to `EXPLAIN` verification:

- `student_admission_status_history (institution_id, action_type, effective_date, student_id)`;
- `student_admissions (institution_id, status, technology_id, academic_session_id, student_id)`.

No new alumni table is planned for v1.

## 6. Alumni Directory page

### Route and navigation

- Add a thin `student_management/alumni.php` controller.
- Add **Alumni Directory** under the Academic sidebar, next to Students.
- Support direct loading and SPA loading through the existing router conventions.
- Use the existing Students module entitlement and `students` view permission for v1; completion and readmission continue to require their existing action permissions.

### Header and KPIs

Show compact, filter-aware cards:

- total completed awards/alumni records;
- graduates in the selected graduation year;
- direct-entry graduates;
- alumni currently re-admitted/active.

KPI values and rows must come from the same filtered query definition so counts reconcile.

### Filters

- name, current roll, old roll, or username search;
- graduation year/date range;
- program/technology;
- department;
- final class/year;
- academic session;
- entry route;
- shift;
- gender;
- current relationship (`alumni only`, `currently re-admitted`, `all`);
- data-quality state (`verified`, `needs review`) for migration review users.

All filters remain tenant-scoped and preserve restricted-role program assignments.

### Directory columns/cards

- photo and student name;
- final and previous roll numbers;
- final program/technology and department;
- admission route;
- attended classes/years;
- completion date and graduation year;
- phone/email, subject to the same visibility rules as the Student Directory;
- current relationship badge;
- data-quality badge when completion evidence is incomplete.

### Row actions

- View Student Profile;
- View/print Student Dossier;
- View Academic/Admission Lifecycle History when permitted;
- Re-admit through the existing lifecycle flow when permitted;
- CSV/PDF directory preview/export.

The Alumni page is read-only by default. It must not expose student deletion, bulk credential reset, bulk suspension, or unrelated admission-queue actions.

## 7. Service and controller design

### `AlumniService`

Create one focused read service for:

- paginated alumni rows;
- filter options;
- filter-aware KPIs;
- export data using the exact same query/filter contract;
- legacy/data-quality counts.

All SQL belongs in the service and must:

- require a positive `institution_id`;
- use prepared statements;
- join student/admission/history records using both record ID and `institution_id` where applicable;
- apply technology restrictions before counting or returning data;
- return only fields required by the view;
- avoid N+1 queries by aggregating attended classes and lifecycle facts in set-based queries.

### Controller

`alumni.php` will only:

- require login and reject student-role access;
- check module/permission access;
- resolve institution, user, active session, and technology scope;
- normalize request filters;
- call `AlumniService`;
- load the view or return the approved AJAX response.

### Shared UI reuse

Reuse the Student Directory's existing app-shell patterns, profile/dossier URLs, pagination conventions, empty states, local icons/fonts, toasts, and preview infrastructure. Extract a small shared partial only where both pages genuinely use the same markup; do not force the current student card—whose controls are admission-specific—into the Alumni page.

## 8. Permissions, security, and privacy

- Viewing Alumni requires the existing `students` permission in v1.
- Completing graduation requires `admission_lifecycle` or the existing authorized promotion-management path, with the server enforcing the action permission.
- Re-admission requires the existing `readmit_student`/authorized lifecycle permission.
- Every state-changing request requires CSRF validation.
- HOD/teacher/staff/coordinator program restrictions apply to directory rows, KPIs, exports, history, and lookup options.
- Direct URL access, AJAX access, and exports must enforce the same authorization; hiding a button is not authorization.
- Escape all names, remarks, classes, and database-backed labels in HTML.
- Do not expose additional phone/email data beyond what the Students module already authorizes.
- Audit completion, reconciliation, and readmission actions. Viewing the directory remains read-only.
- Do not add email, SMS, WhatsApp, bulk messaging, employment tracking, donations, or public alumni profiles in v1. Any future communication feature must separately follow the mandatory communication and channel-specific standards.

## 9. Export and reporting

Extend `PreviewService` with an `alumni_directory` source and enforce the same Students permission and tenant/program filters as the screen.

CSV/PDF output should include:

- student name;
- final/old roll number;
- program and department;
- entry route;
- attended classes/years;
- completion date/year;
- current relationship;
- phone/email only when authorized.

Screen totals, exported rows, and export totals must reconcile for identical filters.

## 10. Expected file impact

### New files

- `includes/AlumniService.php`
- `student_management/alumni.php`
- `student_management/views/alumni/alumni_layout.php`
- `student_management/views/alumni/filters.php`
- `student_management/views/alumni/directory.php`
- `student_management/assets/js/alumni.js`
- `student_management/assets/css/alumni.css` only for alumni-specific styling that shared styles do not cover
- focused PHP service/lifecycle tests
- one Playwright alumni workflow spec
- next available idempotent migration only if indexes or deterministic reconciliation are required

### Existing files likely modified

- `includes/AdmissionLifecycleService.php`
- `includes/PromotionService.php`
- `includes/PreviewService.php`
- `student_management/preview.php`
- `student_management/promotion_management.php` and its JS/view only as needed for completion date and canonical routing
- `student_management/views/layout/sidebar.php`
- `includes/GlobalSearchService.php`
- `install/schema.sql` if schema/index changes are made
- route/security audit fixtures and relevant existing lifecycle tests

Exact files must be confirmed again immediately before implementation because the working tree is actively changing.

## 11. Delivery phases

### Phase 0 — Data and query audit

- Run read-only counts for the four reconciliation cohorts.
- Verify the available completion dates and active/re-admitted cases.
- Run `EXPLAIN` on the proposed directory and KPI queries.
- Record ambiguous legacy cases without changing them.

**Exit:** alumni population and data-quality exceptions are quantified per tenant without exposing cross-tenant data.

### Phase 1 — Canonical graduation lifecycle

- Centralize single/bulk completion in `AdmissionLifecycleService`.
- Make Promotion Management delegate graduation to it.
- Preserve idempotency, audit history, and the current promotion-history UI.
- Add explicit completion date and safe remarks to bulk graduation.

**Exit:** every new graduation produces one completed admission, one canonical completion event, compatible student status, and one auditable actor trail.

### Phase 2 — Reconciliation and indexes

- Add verified, idempotent reconciliation for provable rows.
- Report/quarantine ambiguous rows.
- Add only indexes proven necessary by query plans.
- update fresh-install schema and upgrade migration parity.

**Exit:** the verified alumni cohort is consistent, ambiguous records remain visible for review, and no dates are fabricated.

### Phase 3 — Alumni service and page

- Implement tenant/program-scoped alumni queries, KPIs, filters, and pagination.
- Add the dedicated page and sidebar/search navigation.
- Reuse profile, dossier, history, and readmission flows.
- Ensure SPA listener deduplication and responsive layout.

**Exit:** all required regular, direct-entry, transfer, and re-admitted graduate cases appear correctly.

### Phase 4 — Export and polish

- Add CSV/PDF preview through `PreviewService`.
- Reconcile export rows and totals with the screen.
- Complete empty/loading/error states, accessibility labels, and mobile containment.

**Exit:** screen and export results match for every supported filter.

### Phase 5 — Verification and rollout

- Run focused PHP tests, route-security probes, SPA navigation, authorization, and the alumni Playwright workflow.
- Run migration twice to prove idempotency and verify a fresh schema install.
- Review data-quality report before enabling the sidebar entry in production.

**Exit:** all acceptance criteria pass, temporary test data is removed, and ambiguous production data has an owner/resolution record.

## 12. Required test matrix

### Lifecycle and data integrity

- regular student completing a three-year path;
- direct-entry student completing Second and Third Year without a First Year record;
- transfer student with partial local academic history;
- re-admission before completion;
- alumnus re-admitted after completion remains in Alumni Directory and is currently active;
- more than one completed program creates more than one award row;
- duplicate completion request is a no-op;
- missing/invalid completion date is rejected;
- inactive, frozen, cancelled, or foreign-tenant admission cannot be completed through a crafted request;
- bulk completion is atomic or returns an explicit per-record result according to the selected transaction contract;
- ambiguous legacy evidence is reported and not silently repaired.

### Authorization and isolation

- unauthenticated access denied;
- student-role access denied;
- missing Students permission denied for page, AJAX, and export;
- missing completion permission denied server-side;
- missing CSRF denied for completion/readmission;
- restricted staff see only assigned technologies in rows, KPIs, filters, history, and exports;
- foreign-tenant IDs and history never appear.

### UI and SPA

- sidebar and global-search navigation;
- direct page load and SPA navigation/back-forward;
- repeated navigation does not duplicate event listeners or requests;
- filters, pagination, clear filters, and search work together;
- regular/direct-entry/readmitted badges and attended-year labels are correct;
- desktop and mobile layouts have no unintended horizontal page overflow;
- no native browser dialogs;
- empty, loading, error, and data-quality states render safely.

### Export

- screen and CSV/PDF totals match;
- applied filters are preserved;
- program restrictions and tenant scope match the screen;
- unauthorized contact fields are absent;
- spreadsheet-leading characters are neutralized where required by the existing CSV safety convention.

### Minimum commands during implementation

- PHP syntax checks for every changed PHP file;
- focused alumni/lifecycle service tests;
- existing `tests/test_admission_lifecycle_capacity.php`;
- existing promotion-management tests;
- route-security audit;
- SPA navigation and authorization Playwright specs;
- new alumni Playwright spec;
- migration idempotency and fresh-install schema verification.

Run the broader modernization and production-readiness audits before baselining the completed feature.

## 13. Acceptance criteria

The feature is complete only when:

1. Alumni membership comes from an official historical completion, not merely the student's current status.
2. Direct-entry graduates appear without requiring a First Year record.
3. Re-admitted graduates remain alumni while their current active relationship is shown separately.
4. Regular, transfer, and multiple-admission histories are preserved without copying student profiles.
5. Promotion Management and Admission Lifecycle produce the same canonical completion state.
6. Every row, count, filter option, and export is institution- and program-scoped.
7. Completion and readmission actions enforce server-side permission and CSRF checks.
8. Screen and export totals reconcile.
9. Legacy inconsistencies are repaired only with evidence; ambiguous cases are reported.
10. Upgrade and fresh-install schemas are equivalent, focused tests pass, and temporary data is removed.

## 14. Explicitly deferred

The following are not required for the Alumni Directory v1 and should be added only under a separate approved scope:

- alumni employment/company records;
- alumni portal login;
- events, chapters, donations, mentorship, or job boards;
- bulk email/SMS/WhatsApp campaigns;
- public alumni search or public profiles;
- automatic graduation based solely on marks;
- a separate alumni ID numbering system;
- a duplicated `alumni` person table.
