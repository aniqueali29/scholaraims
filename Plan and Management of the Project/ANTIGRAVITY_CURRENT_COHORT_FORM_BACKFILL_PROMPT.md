# Antigravity Implementation Prompt — Current-Cohort Historical Admission Forms and Fee Reconciliation

Copy the complete prompt below into Antigravity. Do not shorten it or remove its safety gates.

---

## Role

You are implementing a high-risk historical-data integration in the existing ScholarAIMS repository at:

`C:\xampp\htdocs\scholaraims`

Act as a careful senior migration engineer. This is not a greenfield project, not a demo-data task, and not permission to redesign unrelated modules. Preserve existing user work and the verified ScholarAIMS architecture.

Your work will be independently reviewed. Every assertion must be backed by code, a query, a generated manifest, or an executed test. Never report a test as passed unless you actually ran it.

## Mandatory reading before any implementation

Read these files completely before changing code or data:

1. `AGENTS.md`
2. `Plan and Management of the Project/docs/PROJECT_CONTEXT.md`
3. `Plan and Management of the Project/docs/DEVELOPMENT_WORKFLOW.md`
4. `Plan and Management of the Project/foxpro.md`
5. `Plan and Management of the Project/Admission Reports.md`
6. `Plan and Management of the Project/admission.md`
7. `Plan and Management of the Project/logic_foxpro.md`
8. `Plan and Management of the Project/issue.md`
9. `Plan and Management of the Project/logs.md`
10. The applicable sections of `Plan and Management of the Project/security.md`

Also inspect, rather than blindly replacing, these existing implementations:

- `tools/migrate_foxpro_to_mysql.php`
- `tools/StreamingDbfReader.php`
- `tools/import_foxpro_2026_delta_students.php`
- `tools/execute_foxpro_alldata_migration.php`
- `tools/repair_admission_report_cohorts.php`
- `includes/AdmissionFormVoucherService.php`
- `includes/AdmissionLifecycleService.php`
- `includes/AdmissionsService.php`
- `includes/FeePlanService.php`
- `includes/FeeInvoiceService.php`
- `includes/FeePaymentService.php`
- `student_management/admission_form_vouchers.php`
- Existing admission, lifecycle, fee, migration, and Playwright tests

Before editing, run `git status --short`. The working tree contains substantial existing user work. Do not revert, overwrite, reformat, relocate, or claim ownership of unrelated changes.

## Business objective

Backfill historical admission-form records for existing ScholarAIMS students in these three cohorts:

- 2024–2025: normally the current third-year cohort
- 2025–2026: normally the current second-year cohort
- 2026–2027: normally the current first-year cohort

The user does **not** want approximately 9,200 student profiles imported again. Student profiles already exist. The immediate objective is to make the existing students' historical forms appear correctly in Admission Intake, with accurate session, program, original form identity, and later admission lifecycle.

Fee-plan reconstruction is a related but separate controlled phase. Do not combine form backfill with new financial liabilities unless the financial manifest has been independently reconciled and explicitly approved.

## Non-negotiable prohibitions

Do not:

1. Insert replacement or duplicate student profiles.
2. Match students by name alone.
3. Reuse the special 25-student importer unchanged.
4. Hard-code institution, session, department, class, technology, fee-plan, or user IDs.
5. Assume every historical form cost Rs. 1,000.
6. Assume every historical form was paid in cash.
7. Create form-fee revenue without source evidence or an explicitly approved session-rate mapping.
8. Treat `CHECK = false` as dropout automatically.
9. Treat a blank/vacated FoxPro slot as a real student or dropout.
10. Treat a transferred or re-admitted source row as a dropout.
11. Recreate invoices or payments that already exist.
12. Apply new fee plans to students before proving that this will not duplicate existing liabilities.
13. Change production data during discovery, implementation, or ordinary test runs.
14. add a browser-triggered migration or migration execution endpoint.
15. bypass service-layer, tenant-scope, RBAC, CSRF, audit, or transaction requirements.
16. use native `alert()`, `confirm()`, or `prompt()` dialogs.
17. create new project-authored Markdown outside `Plan and Management of the Project/`.
18. claim that the repository is clean while modified or untracked files exist.

## Source and target

Primary source currently expected:

`C:\Users\hp\Desktop\jinnah\addmition.dbf`

Do not assume this file is unchanged. At the start of every dry run and execution:

- Confirm the path exists.
- Record file size, last-modified time, DBF record count, and SHA-256 hash.
- Record the migration tool SHA-256 hash.
- Include both hashes in the manifest.
- Refuse execution if the approved manifest hashes do not match the current source and tool.

Target institution must be supplied explicitly by CLI argument and validated. Never silently default a live write to institution `1`.

## Previously observed baseline — verify again, do not blindly trust

A prior read-only analysis observed the following. Regenerate these counts from the current DBF and database and explain every difference before proceeding.

| Cohort | Named, non-physical-deleted source forms | Existing matching vouchers | Unique existing-student matches | Review/quarantine |
|---|---:|---:|---:|---:|
| 2024–2025 | 776 | 0 | 776 | 0 |
| 2025–2026 | 743 | 0 | 742 | 1 |
| 2026–2027 | 333 | 25 | 333 | 0 |
| Total | 1,852 | 25 | 1,851 | 1 |

Expected missing form-voucher links if the source and database have not changed:

- 2024–2025: 776
- 2025–2026: 742
- 2026–2027: 308 because 25 already exist
- Total planned new links: 1,826

Additional observed conditions:

- One 2025–2026 source row was quarantined because its admission date was `2202-10-14`.
- There were 38 normalized name differences between source and existing student profiles across the three cohorts.
- Student profiles must not be overwritten because of these differences.
- There were 10 duplicated form-number values within the three cohort datasets.
- There were 54 blank-name/vacated source slots and 5 physically deleted DBF rows; these must not become form records.
- The 2026–2027 cohort already contains the special 25 imported vouchers. They must remain idempotently untouched unless a reviewed correction manifest identifies a specific defect.

## Cohort normalization

Derive the base cohort from `YEAR_ADM`, normalizing direct-second-year suffixes such as `2024-II`, `2024 II`, and equivalent spacing/case variants to base cohort `2024` while preserving the original source value.

Map cohorts through tenant-scoped academic-session lookup by canonical session name, not fixed IDs:

- `2024` -> `2024-2025`
- `2025` -> `2025-2026`
- `2026` -> `2026-2027`

Do not use `students.class_name` as the cohort source of truth. Existing master records have not all been promoted consistently. The original `student_admissions.academic_session_id` and source provenance determine the admission cohort. Direct-second-year entrants require their own year-placement logic.

## Student and admission matching policy

Matching must be deterministic, tenant-scoped, explainable, and fail closed.

Use this order:

1. Exact `(institution_id, legacy_source = 'addmition.dbf', legacy_record_no, academic_session_id)` admission identity.
2. Existing admission's linked `student_id`.
3. Only for unresolved legacy rows, reviewed roll aliases using normalized `OLD_ROLL_N` and `ROLL_NO`, constrained by institution and session.
4. Never use a name-only match.

If multiple student IDs match, quarantine the record. If no student matches, quarantine it; do not create a student. If the FoxPro name differs from the current ScholarAIMS name, use the current ScholarAIMS name for display and store the source name only in provenance/audit output.

## Form record semantics

The form-purchase workflow and the later admission lifecycle are different facts.

For an existing student who was admitted and later cancelled, transferred, completed, or dropped out:

- The historical form may still have been issued/paid/converted.
- The admission lifecycle must show the later state separately.
- Do not mark a form voucher cancelled merely because the student's later admission was cancelled or dropped out.

Before inserting anything, inspect whether `admission_form_vouchers` needs explicit provenance columns. Prefer the smallest safe schema change, but the implementation must support deterministic idempotency and auditability. At minimum, the final design must preserve:

- `legacy_source`
- `legacy_record_no`
- original FoxPro `FORM_NO`
- source cohort/session
- historical/imported indicator
- whether the form-fee amount and payment status are verified or assumed

Use a tenant-scoped unique source identity such as `(institution_id, legacy_source, legacy_record_no)`. Do not rely only on display voucher number.

Because `admission_form_vouchers.voucher_no` is currently unique per institution, create a deterministic collision-safe display identity. Preserve the original form number separately. Never add a random suffix that changes across runs. A valid strategy may namespace by cohort and source record, but confirm the resulting format with existing print/search behavior and tests.

Tokens must be cryptographically random where public tokens are required. Do not log tokens or credentials.

## Historical form-fee evidence

The prior scan found `PROPEC_FEE` blank for all 1,852 target named records. Therefore:

- Search approved legacy tables and documented sources for reliable form-fee evidence.
- Report which source proves amount, payment state, payment date, and payment method.
- If no reliable source exists, do not invent Rs. 1,000, cash, or a paid timestamp.
- Propose a safe representation for historically converted but financially unverified forms.
- Ensure unverified historical forms do not inflate form-fee revenue, daybook totals, payment reports, or collection KPIs.
- Any management-supplied per-session form-rate mapping must be an explicit reviewed input, included in the manifest hash.

Do not weaken accounting accuracy merely to make rows appear in the UI.

## Lifecycle classification rules

FoxPro does not contain one trustworthy dropout flag. Apply evidence-based classification:

### Physical deletion

- A physically deleted DBF row is excluded.
- Record it in the manifest as `physical_deleted`.
- Do not insert a form, student, or lifecycle event.

### Blank/vacated source slot

- A row with blank student name is not a real current candidate form.
- Classify it as `blank_vacated`.
- Do not create a student or form.
- Do not label it as a real-person dropout.

### Business cancellation

- `DELETE = true` normally represents a permanent cancellation.
- Preserve `DEL_DATE`, remarks, refunds, and transfer evidence.
- Update lifecycle only through the existing lifecycle/audit architecture.
- Insert status history and structured audit evidence in the same transaction.
- Do not silently convert cancellation to dropout.

Previously observed target-cohort cancellation evidence:

- 2024–2025: two named source cancellations requiring reconciliation with current ScholarAIMS lifecycle.
- 2025–2026: two named cancellations already represented as cancelled.
- 2026–2027: no source cancellation observed.

Verify again.

### `CHECK = false`

- Do not equate this with freeze or dropout.
- Use remarks, linked successor admissions, roll/technology/shift changes, re-admission evidence, fee movement, and vacated-slot evidence.
- Classify into transfer source, re-admission source, cancellation, explicit dropout, inactive unknown, or conflict.
- If evidence is insufficient, quarantine it.

Previously observed: source record 9330 in cohort 2026 was a named `CHECK = false` row with no explanatory remarks. It must remain `inactive_unclassified` unless new evidence proves its correct state.

### Dropout

Only classify a named student as `dropped_out` when explicit evidence supports dropout/left/withdrawn/discontinued status and no transfer or re-admission successor explains the inactive row.

When a genuine dropout is found:

- Use the existing domain lifecycle operation rather than raw ad-hoc updates where possible.
- Set `student_admissions.status = 'dropped_out'`.
- Synchronize the compatibility `students.status` according to the existing lifecycle rules.
- Add `student_admission_status_history` with effective date, reason, actor classification, and source provenance.
- Produce the required structured audit event.
- Preserve existing payments and do not erase historical form conversion.

### Transfer and re-admission

- Do not count an old transferred/vacated source row as an additional active student.
- Preserve source and destination linkage where available.
- Re-admission across sessions should remain a separate linked admission event.
- Direct-second-year to regular transitions require the established lifecycle model and must not be flattened into a dropout.

## Admission Intake service and UI corrections

Before exposing historical forms, correct historical-session behavior in the Admission Intake query and UI.

The form list must resolve an admission using all of:

- same `institution_id`
- same `student_id`
- same `academic_session_id` as the form voucher
- deterministic canonical-row policy when more than one lifecycle row exists

Do not select an arbitrary latest admission from another session.

Display two separate concepts:

1. Form workflow: issued, paid, waitlisted, provisional, converted, expired, cancelled.
2. Admission lifecycle: active, completed, cancelled, dropped out, transferred, re-admitted, frozen, or quarantined/unknown where applicable.

Add clear filtering or labelling for historical lifecycle states without corrupting the existing current-admission workflow. A converted historical form may belong to an admission that is now completed, cancelled, or dropped out.

Ensure summary cards have explicit definitions. “Converted” means the form produced an admission; it must not be presented as “currently active student.”

All list, summary, export, and search queries must use identical tenant/session semantics.

## Fee reconstruction — separate gated workstream

Do not create or apply new fee plans during the form-backfill transaction.

The source includes per-student annual targets (`AMOUNTA1..3`), concessions, up to 14 installment amounts, paid flags, voucher/challan references, dates, refunds, direct-second-year indicators, technology, and shift.

Previously observed dominant target patterns were:

| Cohort | Annual target triple | Observed rows |
|---|---|---:|
| 2024–2025 | 34,000 / 24,500 / 24,500 | 598 |
| 2024–2025 | 21,600 / 12,100 / 12,100 | 87 |
| 2024–2025 | 0 / 34,750 / 25,250 | 54 |
| 2025–2026 | 44,000 / 30,000 / 30,000 | 548 |
| 2025–2026 | 29,000 / 15,000 / 15,000 | 108 |
| 2025–2026 | 0 / 47,000 / 33,000 | 34 |
| 2026–2027 | 60,000 / 40,000 / 40,000 | 238 |
| 2026–2027 | 40,000 / 40,000 / 40,000 | 38 |
| 2026–2027 | 68,000 / 48,000 / 48,000 | 17 |

These are observations, not automatically approved plan definitions. Recalculate and cross-tab them by:

- cohort/session
- regular versus direct second year
- technology/program
- shift
- concession type
- fee type
- annual target triple
- installment schedule

Existing financial state must be respected. Prior analysis found generic plans named for 2026 already assigned broadly to historical students, plus substantial imported invoices and payments. Therefore:

1. Inventory existing plans, assignments, invoices, items, payments, refunds, daybook entries, and legacy provenance.
2. Detect whether records are already present before proposing any new liability.
3. Produce a fee-plan proposal manifest by cohort and category.
4. Rebind or normalize existing assignments where safe; do not duplicate invoices.
5. Preserve every captured payment, original voucher/challan reference, payment date, and refund.
6. Reconcile source expected targets, source detected payments, ScholarAIMS invoices, ScholarAIMS payments, outstanding balance, and refunds.
7. Separate base plans from concessions; do not create one plan per student when a base-plan-plus-policy model represents the evidence.
8. Handle direct-second-year students without charging first-year amounts.
9. Require explicit approval of the fee-plan manifest before any fee application.

If reconciliation is not exact, stop and report the variance. Never force totals to match by creating balancing entries without documented business approval.

## Required implementation phases and gates

### Phase 0 — Read-only preflight

Produce a read-only report containing:

- source and tool hashes
- source record totals
- target-session resolution
- form candidates by cohort
- existing voucher matches
- exact planned inserts
- duplicates
- missing students
- multiple matches
- name differences
- invalid dates
- physical deletions
- blank/vacated slots
- cancellations
- explicit dropouts
- transfers/re-admissions
- inactive unknown rows
- form-fee evidence status
- current fee-plan/invoice/payment inventory

No writes are allowed in this phase.

### Phase 1 — Code and schema preparation

- Implement the smallest necessary provenance/idempotency schema support.
- Implement a dedicated service-layer historical form backfill workflow.
- Implement the CLI dry-run/manifest generator.
- Correct session-scoped Admission Intake admission resolution.
- Add lifecycle display/filter support.
- Do not execute the live import.

All schema migrations must be deterministic and idempotent through the existing migration framework. Update `install/schema.sql` consistently for fresh installations.

### Phase 2 — Tests and fresh dry run

- Run syntax checks.
- Run focused service and migration tests.
- Run tenant-isolation and RBAC tests.
- Run Admission Intake browser regression tests from `playwright/`.
- Generate a new manifest from the current DBF and current database.
- Provide its SHA-256 checksum and human-readable reconciliation summary.

Do not proceed if counts differ from expectations without explaining the difference.

### Phase 3 — Reviewed execution only

Live execution requires all of:

- explicit `--execute`
- explicit `--institution-id`
- approved manifest path
- exact approved manifest checksum
- matching source DBF hash
- matching migration tool hash
- a verified recent backup
- clean preflight with no unresolved critical conflicts

Execution must use bounded transactions and fail closed. If any row fails, apply the documented atomicity strategy and produce a precise failure report. Do not leave partially linked forms silently.

### Phase 4 — Post-import reconciliation

Verify:

- planned inserts equal actual inserts
- rerun produces zero new inserts
- existing 25 remain unchanged unless explicitly approved
- every inserted form links to exactly one institution/session/student
- no duplicate student profiles were created
- no financial revenue was fabricated
- lifecycle labels match reviewed classifications
- cancelled/dropout students are not shown as currently active
- Admission Intake counts, filters, exports, and detail links agree
- tenant isolation holds
- audit events and provenance are complete

### Phase 5 — Fee-plan proposal and later execution

Treat fee-plan normalization and application as a separate manifest and approval cycle. Do not silently proceed from form import into fee mutation.

## Required tests

At minimum, add automated coverage for:

1. Dry-run performs zero writes.
2. Rerun idempotency.
3. Cross-tenant source/student/form isolation.
4. Exact source-record matching.
5. Missing student quarantine.
6. Multiple-match quarantine.
7. Name mismatch does not overwrite the student profile.
8. Invalid date quarantine.
9. Physical-deleted and blank/vacated exclusion.
10. Duplicate form numbers produce deterministic unique voucher identities.
11. Existing 25 records are not duplicated.
12. Multi-session students resolve the admission in the voucher's session.
13. Form workflow and admission lifecycle display separately.
14. Cancellation remains cancellation.
15. `CHECK = false` is not automatically dropout.
16. Explicit dropout creates lifecycle history and audit evidence.
17. Transfer and re-admission rows are not counted as dropouts.
18. Unverified form fees do not contribute to revenue.
19. No invoice/payment/assignment is created by the form-only import.
20. CSRF/RBAC protection for any UI action introduced.
21. SPA navigation and Admission Intake filters remain functional.
22. Fresh-install schema contains every required migration result.

Run proportional project audits required by `AGENTS.md` and report the exact commands and results.

## Security and audit requirements

- Every query and mutation must be explicitly scoped by `institution_id`.
- Use prepared statements.
- Keep controllers thin; logic belongs in services.
- All state-changing web endpoints require CSRF and explicit permissions.
- Migration execution remains CLI-only.
- Use the central structured audit system for lifecycle or sensitive historical-data changes.
- Never log credentials, tokens, CNIC values, phone numbers, or full sensitive source rows.
- Human-readable manifests should use record numbers and safe identifiers; sensitive manifests must be protected and excluded from production packages.
- Generated development artifacts must respect release-package exclusions.

## Required deliverables

Provide:

1. A concise implementation summary.
2. Exact files changed, with reasons.
3. Database migrations added or changed.
4. The dry-run command.
5. The proposed execution command, but do not execute it without approval.
6. Manifest path and checksum.
7. Cohort-by-cohort counts for insert, existing, quarantine, cancelled, dropout, transfer/re-admission, and excluded slots.
8. Form-fee evidence findings.
9. Fee-plan proposal and reconciliation findings, clearly separated from executed form work.
10. Exact tests and audits run, with pass/fail counts.
11. Any unresolved conflicts requiring human decision.
12. `git status --short` after the work, accurately distinguishing pre-existing changes from your changes.
13. A rollback procedure.

## Mandatory self-review before handoff

Before saying the task is complete, review your own diff and answer all of these explicitly:

- Did I create or modify any student profile unnecessarily?
- Can any source record create two vouchers on rerun?
- Can two institutions collide or see each other's data?
- Can a historical voucher resolve an admission from the wrong session?
- Did I invent a form price, payment method, or payment date?
- Did I convert an inactive transfer/re-admission row into a dropout?
- Did I hide or discard a cancellation, refund, or payment reference?
- Did I accidentally create duplicate invoices or fee assignments?
- Did I preserve the existing 25 imported records?
- Did I account for direct-second-year students?
- Did I overwrite corrected ScholarAIMS names with legacy names?
- Did I handle duplicate form numbers deterministically?
- Does the UI distinguish form workflow from current admission lifecycle?
- Does a second dry run report zero changes after execution?
- Are all claims supported by actual test output?

If any answer is uncertain, do not declare completion. Stop, report the exact uncertainty, and provide the safest next action.

## Final instruction

Start with Phase 0 and Phase 1. Implement and test the safe tooling and UI/query corrections, then produce the fresh reviewed manifest. Do **not** perform live form, lifecycle, invoice, payment, or fee-plan writes until the user explicitly approves the manifest and execution command.

---

## Independent review handoff

After Antigravity finishes, return its complete summary, changed-file list, manifest, test output, and `git diff` for independent review. Do not run the live execution command before that review.
