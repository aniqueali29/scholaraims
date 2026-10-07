# ScholarAIMS Admission Reporting Master Plan

> Status: Completed - all seven delivery phases and acceptance checks passed
> Created: 2026-09-30
> Scope: Form vouchers, confirmed admissions, city reporting, workflow reporting, exports, and verification
> Existing baseline: `Admission Reports.md` documents the completed Form Funnel and Admissions Comparison work (AR-G1 through AR-G6)

## 1. Goal

Deliver one clear Admission Reports workspace that answers three different questions without mixing their numbers:

1. **Form Vouchers:** How many forms were issued, sold, unpaid, converted, or cancelled, and how much form-fee revenue was collected?
2. **Confirmed Admissions:** How many unique students were actually admitted in a session, where did they come from, and how do two sessions compare?
3. **Admission Workflow:** How many applicants are waiting for payment, missing details, ready for confirmation, or already confirmed, and which records need action?

The reports must be tenant-safe, auditable, easy to understand, exportable, and consistent with the operational Admission Intake and Students pages.

## 2. Final Navigation

Use three top-level tabs on the existing Admission Reports page:

```text
[ Form Vouchers ] [ Confirmed Admissions ] [ Admission Workflow ]
```

Inside **Confirmed Admissions**, use two report modes:

```text
[ Single Session ] [ Compare Sessions ]
```

Both modes use a **Breakdown** selector:

```text
[ Technology & Shift ] [ Domicile City ]
```

City is a reporting dimension, not a separate top-level page. This keeps one authoritative admissions definition and avoids duplicated filters, exports, and calculations.

## 3. Authoritative Definitions

### 3.1 Form voucher metrics

- Use `admission_form_vouchers` through `AdmissionReportsService`.
- Keep issue-date and payment-date bases visibly labelled.
- A sold form is not an admission.
- A converted form must link to the same tenant, student, and academic session.

### 3.2 Confirmed admission metrics

- Use one canonical `student_admissions` row per student and academic session.
- Confirmed statuses are `active`, `frozen`, and `completed`.
- Exclude provisional, pending, cancelled, rejected, expired, dropped, transferred-away, superseded, hierarchy-backfill, and quarantined records unless an explicitly labelled scope says otherwise.
- Use `student_admissions.admission_date` as the admission event date.
- Preserve the existing same-point and full-session cutoff rules in `AdmissionsComparisonService`.
- Screen, CSV, and print/PDF must consume the same service result and must not independently recalculate totals.

### 3.3 City metrics

- The canonical city source is `students.domicile_district`.
- `domicile_province` and `domicile_town` may be filters or drill-down context later; they are not substitutes for the city value.
- Never infer city from place of birth or free-text residential/permanent addresses.
- Blank values must appear as **Not Recorded**, never disappear from the total.
- Every city report must show **City Data Coverage**:

```text
students with domicile city / all qualifying students * 100
```

- Low coverage is a data-quality warning, not a reason to invent or silently backfill a city.

### 3.4 Workflow metrics

Use the same lifecycle and readiness rules as the Students admission context:

| Stage | Definition | Primary admin action |
| --- | --- | --- |
| Awaiting Payment | Canonical admission status is `pending_payment` | Collect required initial fees before the hold expires |
| Details Missing | Status is `pending_confirmation` and the existing admission readiness check is incomplete | Complete personal, placement, academic, or document details |
| Ready to Confirm | Status is `pending_confirmation` and the existing readiness check is complete | Perform final admission confirmation |
| Confirmed | Canonical status is `active`, `frozen`, or `completed` | Outcome/reference stage; no pending action |

Do not duplicate the readiness formula in a report service. Extract or expose the existing `StudentService` readiness rule through one reusable service-level boundary if necessary.

### 3.5 Workflow time metrics

- The first release may show current stage age only when a reliable stage-entry timestamp exists.
- Historical movement, average time per stage, and trends require complete `student_admission_status_history` coverage.
- If history is incomplete, label historical duration metrics unavailable instead of estimating from `updated_at`.

## 4. Report Designs

### 4.1 Form Vouchers

Keep the current report and its existing filters, KPIs, actionable records, CSV, and print/PDF output. Rename the visible tab from **Form Funnel** to **Form Vouchers** while retaining the explanation that it is voucher activity, not institutional admission totals.

### 4.2 Confirmed Admissions: Single Session

Filters:

- Academic session
- As-of date or full-session mode
- Technology/program
- Shift
- Admission type
- Breakdown: Technology & Shift or Domicile City

Summary:

- Confirmed admissions
- Direct second-year admissions
- Current cutoff date
- City data coverage when city breakdown is selected

Technology & Shift table:

```text
Technology | Shift | Confirmed Admissions | Share
```

City table:

```text
Domicile City | Confirmed Admissions | Share
```

The table must include **Not Recorded** and reconcile exactly to the headline total.

### 4.3 Confirmed Admissions: Compare Sessions

Keep the current comparison controls and calculation rules. Add the Breakdown selector.

Technology & Shift table:

```text
Technology | Shift | Previous | Current | Change | Change % | Current Share
```

City table:

```text
Domicile City | Previous | Current | Change | Change % | Current Share
```

City comparison must use a union of cities from both cohorts, include zero-value rows, and show data coverage separately for both sessions. A zero previous count produces `N/A` percentage change, not a divide-by-zero value.

### 4.4 Admission Workflow

Filters:

- Academic session
- Stage
- Technology/program
- Shift
- Admission type
- Hold state: active, expiring, expired
- Search by provisional reference, roll number, student name, phone, or email

Summary strip:

```text
Awaiting Payment | Details Missing | Ready to Confirm | Confirmed
```

Operational indicators:

- Outstanding required amount
- Active, expiring, and expired seat holds
- Oldest actionable case where a reliable timestamp exists
- City/profile completeness may be shown as data quality, not as a lifecycle stage

Action table:

```text
Reference | Candidate | Program / Shift | Current Stage | Missing / Payment State | Hold Deadline | Next Action
```

Each stage count must link to the same filtered Students or Admission Intake records that produce the count. The report is read-only; state changes remain in their existing operational modules.

## 5. Architecture

Maintain the required flow:

```text
student_management/admission_reports.php
    -> domain report services in includes/
    -> student_management/views/admission_reports/*.php
```

Planned ownership:

- `AdmissionReportsService`: existing voucher/funnel calculations only.
- `AdmissionsComparisonService`: canonical confirmed-admission cohort selection, single-session and comparison aggregation, including selectable breakdown dimensions.
- `AdmissionWorkflowReportService`: workflow snapshot aggregation and actionable rows, reusing canonical lifecycle/readiness logic.
- `PreviewService`: formatting/delegation for CSV and print/PDF only; no business calculations.
- `admission_reports.php`: permission checks, allow-listed view/mode input, service orchestration, and view loading only.

Prefer extending `AdmissionsComparisonService` over creating a second confirmed-admission query implementation. Add no database table or dependency unless an executed query plan or missing audit fact proves it is required.

## 6. Security And Data Rules

- Scope every query by `institution_id`; fail closed on missing or foreign session, technology, student, or admission identifiers.
- Use prepared statements for every filter.
- Preserve current admission-report permission checks and verify accountant/read-only behavior explicitly.
- Reports are GET/read-only; any future state-changing action requires authenticated POST and CSRF validation.
- Escape all rendered values and protect CSV cells against spreadsheet formula injection.
- Keep all assets local and CSP-compatible.
- Do not expose another tenant's city labels, counts, workflow records, or export data.

## 7. Delivery Phases

### Phase 0 - Definitions And Baseline

- [x] Separate voucher, confirmed-admission, and workflow meanings.
- [x] Choose domicile district/city as the city source.
- [x] Choose one page with three top-level tabs.
- [x] Preserve the completed AR-G1 through AR-G6 baseline.
- [x] Record current focused test results before changing calculations.

Exit: metric definitions are represented in tests and no existing report total changes accidentally.

### Phase 1 - Shared Confirmed-Admission Dataset

- [x] Refactor the smallest reusable canonical cohort boundary inside `AdmissionsComparisonService`.
- [x] Add single-session mode without duplicating the canonical query.
- [x] Add allow-listed breakdown values: `technology_shift` and `city`.
- [x] Return coverage metadata and **Not Recorded** for city rows.
- [x] Keep current 713/308 historical technology-shift parity unchanged.

Exit: service tests prove single-session totals, city totals, city coverage, zero rows, duplicate canonical resolution, date cutoffs, and tenant isolation.

### Phase 2 - Confirmed Admissions UI

- [x] Rename Form Funnel tab to Form Vouchers.
- [x] Replace Admissions Comparison with Confirmed Admissions.
- [x] Add Single Session / Compare Sessions segmented mode control.
- [x] Add Technology & Shift / Domicile City breakdown control.
- [x] Render clear totals, cutoff context, coverage warnings, empty states, and responsive tables.
- [x] Keep filters SPA-safe and event binding idempotent.

Exit: desktop and mobile browser tests show no page-level horizontal overflow and no ambiguity between forms and actual admissions.

### Phase 3 - Confirmed Admissions Exports

- [x] Extend preview resolution using the exact service result.
- [x] Add single-session CSV and one-page A4 print/PDF where practical.
- [x] Add city single-session and comparison exports.
- [x] Include selected filters, cutoff dates, count basis, coverage, totals, and **Not Recorded** rows.

Exit: screen, CSV, and print totals reconcile exactly for every mode and breakdown.

### Phase 4 - Shared Workflow Classification

- [x] Identify the current reusable readiness boundary in `StudentService`.
- [x] Extract only the minimum shared classifier needed by Students and reports.
- [x] Build `AdmissionWorkflowReportService` with canonical stage counts and actionable rows.
- [x] Calculate outstanding required fees from authoritative invoice/payment data, not voucher form fees.
- [x] Classify active, expiring, and expired holds using institution timezone.
- [x] Audit status-history coverage before enabling duration KPIs.

Exit: every workflow count reconciles with the matching Students page filter and provisional-admission records.

### Phase 5 - Admission Workflow UI And Export

- [x] Add Admission Workflow tab and filter panel.
- [x] Add four-stage summary and operational indicators.
- [x] Add actionable table with links to existing workflows.
- [x] Add CSV/print export from the workflow service result.
- [x] Clearly mark unavailable duration metrics when history is insufficient.

Exit: an administrator can identify the next action for every pending admission without interpreting raw status codes.

### Phase 6 - Data Quality And Historical Readiness

- [x] Show city coverage on every city report.
- [x] Audit whether domicile city can safely become a final-confirmation requirement; retain the current optional rule because historical coverage is insufficient.
- [x] Produce a read-only historical city backfill audit.
- [x] Allow only reviewed structured sources as manual review clues; never parse free-text addresses or auto-promote residential/town values.
- [x] Track unresolved records as **Not Recorded**.

Exit: city reports disclose their completeness and no guessed location data is written.

### Phase 7 - Verification And Release Gate

- [x] Run PHP and JavaScript syntax checks for touched files.
- [x] Run focused service tests for vouchers, confirmed admissions, workflow, exports, tenant isolation, and strict validation.
- [x] Run admission report UI contracts and Playwright workflows.
- [x] Run SPA navigation, RBAC, route-security, modernization, and production-readiness audits.
- [x] Use prefixed temporary records and remove all test data during teardown.
- [x] Update this plan with exact passed, failed, and skipped counts.

Exit: all new totals reconcile, security checks pass, temporary data is removed, and remaining limitations are recorded.

## 8. Acceptance Criteria

1. The page visibly separates forms, confirmed students, and pending workflow.
2. Single-session and comparison totals use one canonical confirmed-admission definition.
3. Existing reviewed historical parity remains 713 versus 308 for the approved sessions/cutoffs.
4. Technology/shift and city rows each reconcile to their displayed total.
5. City reports include **Not Recorded** and coverage percentages.
6. Workflow counts reconcile with the operational Students admission filters.
7. Outstanding amounts come from admission/tuition fee obligations, not the admission-form sale.
8. Screen, CSV, and print/PDF results match exactly.
9. Foreign-tenant identifiers and data are rejected or invisible.
10. The page remains responsive, readable, and free from unintended horizontal scrolling.
11. No existing admission, payment, confirmation, or email workflow is changed by a read-only report.

## 9. Explicit Non-Goals

- Do not merge voucher revenue with tuition/admission fee revenue.
- Do not infer domicile city from place of birth or address text.
- Do not create a separate City Reports module.
- Do not write report queries in controllers or views.
- Do not add charts merely for decoration; tables and KPIs ship first.
- Do not add historical duration claims without trustworthy status-history evidence.
- Do not mutate customer data while building or testing report calculations.

## 10. Immediate Next Work

The reporting expansion is complete. Future work is operational data improvement: collect reviewed domicile districts and complete admission status history so city coverage and duration analytics become more useful without changing the report definitions.

## 11. Execution Log

### 2026-09-30 - Goal Started And Phase 0 Completed

- Created the whole-project Codex Goal for this plan.
- Confirmed that the existing Form Voucher and Admissions Comparison implementation is the baseline to extend.
- Admission report service: 26 passed, 0 failed.
- Admissions comparison service: 39 passed, 0 failed.
- Admissions comparison UI/export contract: 26 passed, 0 failed.
- PHP syntax: 3 passed, 0 failed for the report controller and both current report services.
- Phase 1 is the next active milestone: shared single-session and city aggregation in the canonical comparison service.

### 2026-09-30 - Phase 1 Completed

- Extended the existing canonical admissions service instead of creating a parallel counting service.
- Added allow-listed Technology & Shift and Domicile City breakdowns.
- Added single-session reporting that reuses the same canonical ranking and aggregation query.
- Added explicit **Not Recorded** city rows and separate previous/current city coverage metadata.
- Admissions comparison service: 52 passed, 0 failed.
- Historical FoxPro parity: 32 passed, 0 failed, including exact 713/308 totals and all 22 reviewed technology/shift rows.
- PHP syntax: 2 passed, 0 failed for the modified service and focused test.
- Phase 2 is next: expose Single Session / Compare Sessions and Technology & Shift / Domicile City controls in the Confirmed Admissions UI.

### 2026-09-30 - Phase 2 Completed

- Renamed the report tabs to Form Vouchers and Confirmed Admissions without changing the established route.
- Added Single Session / Compare Sessions mode controls and Technology & Shift / Domicile City breakdown controls.
- Added city coverage disclosure, **Not Recorded** explanation, dynamic canonical totals, zero-result feedback, and responsive tables.
- Kept comparison CSV and print actions available while intentionally withholding unsupported single-session/city exports until Phase 3.
- Confirmed admissions UI contract: 30 passed, 0 failed.
- Browser reporting workflow: 5 passed, 0 failed, including mobile single-session city coverage and row-to-total reconciliation.
- Canonical comparison service remained green: 52 passed, 0 failed.
- PHP syntax: 3 passed, 0 failed for the controller and report views.
- Phase 3 is next: service-driven single-session and city CSV/print exports.

### 2026-09-30 - Phase 3 Completed

- Extended the existing authorized `admissions_comparison` preview source for single-session and city report formats.
- Added service-driven CSV and A4 print/PDF output for single-session Technology & Shift, single-session Domicile City, and city session comparison.
- Export context includes session/cutoff, status scope, breakdown, canonical count basis, city coverage, totals, and **Not Recorded** rows where present.
- Existing Technology & Shift comparison formatting remained intact and retained exact 713/308 historical parity.
- Confirmed admissions service/export checks: 57 passed, 0 failed.
- Historical screen/CSV/print parity: 32 passed, 0 failed.
- Admission preview permission checks: 14 passed, 0 failed.
- Confirmed admissions UI contract: 30 passed, 0 failed.
- Browser workflow: 5 passed, 0 failed, including authenticated city CSV preview and one-page A4 print generation.
- PHP syntax: 3 passed, 0 failed for the modified preview service, report view, and focused test.
- Phase 4 is next: shared workflow classification and `AdmissionWorkflowReportService`.

### 2026-09-30 - Phase 4 Completed

- Exposed the existing `StudentService` admission readiness evaluator as a reusable read-only boundary without changing its rules.
- Added `AdmissionWorkflowReportService` with tenant/session/technology scoping and one canonical lifecycle admission per student.
- Implemented Awaiting Payment, Details Missing, Ready to Confirm, and Confirmed classification matching the operational Students queues.
- Batch-loaded authoritative payment eligibility and calculated outstanding required admission/first-tuition amounts from the same invoice set used by confirmation.
- Added active, expiring, expired, and no-hold classification using institution timezone.
- Added stage-history coverage metadata; duration availability remains false unless every included row has a matching status-history timestamp.
- Admission workflow report: 25 passed, 0 failed, including exact reconciliation with all four Students queue counts and required-invoice amounts.
- Provisional admission regression suite: 78 passed, 0 failed.
- PHP syntax: 3 passed, 0 failed for the shared readiness service, workflow report service, and focused test.
- Phase 5 is next: Admission Workflow UI, actionable links, and service-driven CSV/print export.

### 2026-09-30 - Phase 5 Completed

- Added the Admission Workflow tab with session, stage, technology, shift, admission type, hold state, and record-search filters.
- Added four reconciled lifecycle summaries, required-fee and seat-hold indicators, and explicit history-coverage disclosure.
- Added an actionable table whose row actions open the exact reference in the existing Students admission queue; report stage cards preserve the report's complete filter cohort.
- Added authorized CSV and print/PDF previews using the exact `AdmissionWorkflowReportService` result, with no recalculation in the preview layer.
- Workflow service/export checks: 33 passed, 0 failed.
- Workflow UI contracts: 14 passed, 0 failed.
- Admission preview permission checks: 14 passed, 0 failed.
- Existing confirmed-admissions UI contracts: 30 passed, 0 failed.
- Browser reporting workflow: 6 passed, 0 failed, including mobile containment and authenticated workflow CSV/PDF previews.
- PHP syntax: 6 passed, 0 failed for the workflow controller, partial, preview endpoint/service, and focused UI test.
- Phase 6 is next: city data-quality and historical backfill-readiness audit without mutating student records.

### 2026-09-30 - Phase 6 Completed

- Added `AdmissionsComparisonService::auditCityCoverage()` on top of the canonical confirmed-admission cohort used by screen and export reports.
- Added the read-only CLI audit `tools/audit_admission_city_coverage.php`; it has no execute mode and reports zero write operations.
- The audit lists unresolved admissions once, keeps them as **Not Recorded**, and exposes `domicile_town` or `residential_city` only as manual-review clues when those structured columns exist.
- Added compatibility detection for optional residential columns so older upgraded databases can be audited without schema mutation.
- Canonical comparison and city-audit suite: 63 passed, 0 failed, including exact audit/report reconciliation, foreign-tenant rejection, structured-clue handling, and proof that no city values are promoted.
- Live institution audit: 9,622 unresolved confirmed admissions; current 2026-2027 coverage is 1 of 308 (0.32%); reviewed historical sessions are effectively 0% covered; no unresolved record has an approved structured clue.
- Decision: domicile remains optional during final confirmation. Making it mandatory now would strand almost every historical/current record and was not approved by the data audit.
- No historical city backfill was executed, and no free-text address parsing was introduced.
- Phase 7 is next: proportional release verification, security/RBAC/SPA audits, and final requirement-by-requirement completion review.

### 2026-09-30 - Phase 7 And Goal Completed

- Syntax: 19 PHP files and 1 JavaScript file passed; 0 failed.
- Focused admissions verification: 10 scripts passed, 0 failed. The nine counted suites produced 309 passed assertions, 0 failed; the endpoint security guard also passed.
- Browser verification: 29 passed, 0 failed, 0 skipped. This comprises 6 admission-report scenarios plus 23 SPA-navigation and authorization scenarios.
- Route security: 80 passed probes, 0 failed, 0 skipped for anonymous and missing-CSRF requests.
- Modernization: 118 PHP and 18 JavaScript files passed syntax checks; UI/CSS audit passed 7 checks with 0 warnings and 0 failures; backup integrity passed; the restore drill reproduced all 150 tables and checked row counts exactly.
- Production readiness: 11 passed, 0 warnings, 0 failed.
- Historical parity remained exactly 713 previous admissions versus 308 current admissions, including all reviewed technology/shift rows.
- Test residue: 0 matching `DEV_TEST_` institutions, sessions, students, or admissions remained after teardown.
- Diff hygiene: `git diff --check` reported no whitespace errors; only existing line-ending conversion notices were emitted.
- Workflow print now uses compact A4 landscape columns and truthfully identifies itself as a multi-page operational report; the comparison print remains a verified one-page A4 report.

## 12. Final Acceptance Audit

| # | Requirement | Evidence | Result |
| --- | --- | --- | --- |
| 1 | Separate forms, confirmed students, and workflow | Three report tabs and browser navigation checks | Passed |
| 2 | One canonical confirmed-admission definition | Shared canonical cohort powers single-session and comparison modes | Passed |
| 3 | Preserve 713/308 historical parity | Historical parity suite: 32 passed | Passed |
| 4 | Technology/shift and city rows reconcile | Canonical service suite: 63 passed | Passed |
| 5 | Show Not Recorded and city coverage | Service, UI, export, and browser checks | Passed |
| 6 | Workflow counts match Students queues | Workflow service suite: 35 passed | Passed |
| 7 | Outstanding amounts use required fee obligations | Authoritative invoice reconciliation checks | Passed |
| 8 | Screen, CSV, and print results match | Service/export assertions and browser previews | Passed |
| 9 | Reject foreign-tenant data | Service tenant-isolation and permission checks | Passed |
| 10 | Responsive and no unintended page overflow | Desktop/mobile Playwright checks | Passed |
| 11 | Reporting remains read-only | No report mutations; route and production audits passed | Passed |

## 13. Recorded Limitations

- City reporting is mathematically complete but source-data coverage is poor: the current 2026-2027 session has 1 of 308 confirmed admissions recorded (0.32%), and reviewed historical sessions are effectively 0%. Missing values therefore remain visibly grouped as **Not Recorded**; no address guessing or automatic backfill is permitted.
- Stage-duration analytics remain unavailable wherever admission status history is incomplete. Current-stage counts and actions are authoritative; historical time-in-stage values are intentionally not estimated from unrelated timestamps.
