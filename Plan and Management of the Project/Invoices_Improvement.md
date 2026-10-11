# ScholarAIMS Invoice Improvement Plan

**Status:** Active implementation plan
**Created:** 10 Oct 2026
**Scope:** Assigned fee packages, installment arrangements, promised balances, bulk challan issuance, invoice actions, settlement, migration, audit, and verification.
**Excluded:** Online Admissions and unrelated finance modules.

## 1. Objective

Build an institution-configurable billing workflow that:

1. stores a student's payment arrangement against the assigned fee-package contract;
2. creates only the challan currently due, instead of creating every future installment at admission time;
3. supports monthly installment students and individually promised lump-sum balances;
4. lets Accounts issue due challans safely in bulk;
5. closes the billing cycle with a configurable final-settlement month;
6. never duplicates an existing payable, payment, discount, or outstanding balance; and
7. remains reusable for different institutions, sessions, fee structures, and policies.

This is an improvement of the existing incremental billing architecture. It is not a second invoice system.

## 2. Confirmed Business Rules

### 2.1 Package and payment are separate concepts

- Fee Management remains the source of package prices and eligible concessions.
- The assignment stores the student's contractual gross amount, discount, and net amount.
- Payments settle issued obligations; they do not define the package price.
- A partial payment must not automatically be labelled an installment.
- An installment exists only when an authorized payment arrangement says it exists.

### 2.2 Monthly installment arrangement

Example for a Rs. 60,000 first-year package:

- Admission component: Rs. 20,000.
- Tuition component: Rs. 40,000.
- Amount paid at admission: Rs. 25,000.
- First tuition installment already settled: Rs. 5,000.
- Unbilled tuition contract balance: Rs. 35,000.
- Recurring amount: Rs. 5,000.
- Next installment number and next due date are stored on the assignment.
- The next challan is generated only when its billing month becomes due.

For a Rs. 68,000 package, the common pattern may be Rs. 20,000 admission plus a Rs. 6,000 first tuition installment, leaving Rs. 42,000. This pattern is evidence, not permission to classify every Rs. 26,000 payment automatically.

### 2.3 Promised balance arrangement

A student who makes a large partial payment without choosing monthly installments is stored as `deferred`:

- the package contract retains the correct remaining amount;
- Accounts records the promised payment date and a mandatory note;
- the student is excluded from the monthly installment run;
- a challan becomes eligible on the promised month/date, or during final settlement if still outstanding.

### 2.4 Final settlement

- The institution chooses a billing start month and final-settlement month in Finance Settings.
- The expected default cycle is July through April, but it must not be hardcoded.
- Normal installments are issued month by month.
- In the final-settlement month, the system presents the student's complete remaining liability.
- Previously issued unpaid challans must not be charged again.
- The safe design is a consolidated settlement challan/statement referencing:
  - existing open invoices; and
  - any contract amount not yet invoiced.
- Payments continue to allocate to the underlying obligations, oldest first under the existing payment-allocation rules.

## 3. Existing Code Architecture to Reuse

### 3.1 Contract storage

`student_fee_plan_assignments` already contains the core arrangement state introduced by migrations `m188` and `m190`:

- `billing_mode`
- `installment_count`
- `first_installment_amount`
- `recurring_amount`
- `interval_months`
- `promise_due_date`
- `arrangement_notes`
- `contract_gross_amount`
- `contract_discount_amount`
- `contract_net_amount`
- `next_installment_no`
- `next_due_date`

The plan must extend this contract state only where necessary. It must not create hidden future invoice rows.

### 3.2 Incremental invoices

`fee_invoices` already supports:

- `fee_assignment_id`
- `billing_period_key`
- `charge_scope`
- issuance metadata and billing-run identity
- the tenant-scoped uniqueness constraint on `(institution_id, fee_assignment_id, billing_period_key)`

This unique business key is the primary duplicate-issuance guard and must remain authoritative.

### 3.3 Service layer

Reuse and extend:

- `FeeInvoiceService::getScheduledBillingRunPreview()`
- `FeeInvoiceService::issueScheduledBillingRun()`
- assigned-package invoice creation and payment allocation in `FeeInvoiceService`
- arrangement validation and editing in `StudentFeePlanService`
- legacy reconstruction in `FeeArrangementReconciliationService`
- institution settings in `FeeSettingsService`

Controllers must remain thin. All calculations, eligibility, locking, issuance, and reconciliation remain in services.

### 3.4 Existing UI

Reuse and extend:

- Bulk Scheduled Challans modal in `student_management/views/fees/invoices_modals.php`
- invoice interactions in `student_management/assets/js/fee_invoices.js`
- invoice table/action menu in `student_management/views/fees/invoices_table.php`
- student fee arrangement controls in the Edit Student modal
- provisional admission fee-plan controls
- Finance Settings rather than hardcoded dates or amounts

## 4. Verified Current Data Position

Read-only inspection of institution 1, session 3 found:

| Finding | Count |
|---|---:|
| Active students / tuition contracts | 367 |
| Proper `installments` assignments | 0 |
| `deferred` assignments | 233 |
| Deferred assignments missing `next_due_date` | 233 |
| `annual` assignments | 75 |
| `one_time` assignments | 59 |
| Legacy installment detail rows | 0 |
| Students with aggregate Rs. 25,000 or Rs. 26,000 paid | 248 |

The reconciliation dry run reported:

- 34 safe reconciliation candidates;
- 333 already reconciled records;
- no changes applied;
- preview hash `386ac6344f70f6c6afb25980afda935f6a521310bc9c4681c199c564e4a4b19b`.

These figures are a dated planning snapshot, not a permanent migration input. Counts and hashes must be regenerated immediately before any write.

## 5. Required Configuration

Add institution-scoped billing-cycle settings through an idempotent migration, `install/schema.sql`, `FeeSettingsService`, and the Finance Settings UI:

| Setting | Purpose | Validation |
|---|---|---|
| Billing cycle start month | First normal billing month | Integer 1-12 |
| Final-settlement month | Month when all remaining liability is presented | Integer 1-12 |
| Default challan due days | Due-date offset from issue date | Controlled range, recommended 1-60 |
| Final settlement enabled | Enables closing-month behavior | Boolean |
| Catch-up policy | Determines treatment of missed billing months | Explicit enum, no free text |

Recommended defaults are July, April, 15 days, enabled, and `one_current_charge`. Defaults must be editable per institution and read by services at runtime.

Do not place payment amounts in global settings. Rs. 5,000/Rs. 6,000 comes from each assigned package arrangement so different sessions and programs remain valid.

## 6. Billing Modes and Eligibility

### 6.1 Monthly installments

Eligible when all are true:

- assignment is active and tenant/session scoped;
- `billing_mode = installments`;
- a positive recurring amount exists;
- `next_due_date` is set;
- contract outstanding amount is positive;
- no invoice already exists for the assignment and billing period;
- the selected month is within the configured cycle, unless an authorized catch-up or settlement run is used.

Amount is the lesser of the configured recurring amount and the remaining unbilled contract amount.

### 6.2 Promised balance

Eligible when all are true:

- `billing_mode = deferred`;
- `promise_due_date`/`next_due_date` falls in the selected run;
- arrangement note exists;
- positive unbilled contract amount remains; and
- no matching billing-period invoice exists.

### 6.3 Final settlement

Eligible when all are true:

- final settlement is enabled;
- requested billing month equals the configured closing month;
- the contract has an open amount after payments, discounts, voids, exemptions, and already-issued invoices are reconciled.

The result must distinguish `already invoiced and unpaid` from `not yet invoiced`. Only the latter may create a new financial charge.

### 6.4 Ineligible records

The preview must skip and explain records with:

- legacy contracts lacking trusted snapshots;
- missing or invalid recurring amount/date;
- pending concession approval affecting the contract price;
- inactive/cancelled assignment or admission;
- zero/credit balance;
- conflicting existing billing-period key;
- inconsistent invoice/payment totals; or
- missing tenant/session ownership.

No skipped record may be silently issued.

## 7. Bulk Scheduled Challans Workflow

Replace the single implicit run with an explicit run type:

1. **Monthly Installments** — only due installment arrangements.
2. **Promised Balances** — only due deferred arrangements.
3. **Final Settlement** — closing-month consolidated settlement.

The modal must provide:

- billing month;
- target class, program group/program, and existing permitted filters;
- run type;
- due-date calculation based on Finance Settings, with an authorized override if required;
- notification choices using the centralized communication system;
- preview totals and skipped reasons;
- student-level rows showing arrangement, installment number, due amount, existing open amount, unbilled amount, and status.

Issuance must require the exact server-generated preview hash. If any contract changes between preview and issue, the service rejects the stale preview and requires another preview.

## 8. Invoice Three-Dot Action Menu

Arrangement actions belong on the student/package summary row. Invoice-specific actions stay on the individual invoice row.

### 8.1 Student/package summary actions

- **View Payment Arrangement** — read-only contract, payment, next due, and settlement summary.
- **Edit Future Arrangement** — changes only future terms; permission-controlled; mandatory reason; audited.
- **Reschedule Next Payment** — changes `next_due_date`/promise date after validation against already-issued history.
- **Generate Next Challan** — previews then issues only the currently eligible charge.
- **Final Settlement** — visible only when eligible and authorized; opens the consolidated settlement preview.
- **Arrangement History** — immutable audit timeline of old/new values and actor.

### 8.2 Individual invoice actions

- Keep print, collect/payment, ledger, resend, and valid lifecycle actions.
- Hide or reject `Split Installments` for assigned-package invoices; the service already rejects this because arrangement editing is the correct workflow.
- `Apply Discount` must follow contract/concession rules for package invoices and must not cause the assignment and invoice to disagree.
- Paid, void, cancelled, exempted, and reversed records remain immutable except through their existing controlled lifecycle operations.
- Delete remains unavailable for assigned-package invoices and any invoice with payment history.

### 8.3 Permissions

Server-side permissions must separately govern:

- viewing arrangements;
- editing/rescheduling arrangements;
- issuing one challan;
- issuing a bulk run;
- issuing final settlement;
- viewing arrangement audit history.

Hiding a menu item is not authorization. Every endpoint must enforce the permission, tenant, CSRF, and state checks itself.

## 9. Endpoint and Service Plan

Use the current invoice controller route pattern and thin actions. Required capabilities:

| Capability | Service responsibility |
|---|---|
| Arrangement detail | Tenant-scoped contract, issued, paid, open, unbilled, and next-due projection |
| Arrangement history | Tenant-scoped audit retrieval with authorized actor-safe output |
| Edit/reschedule | Transaction, row lock, validation, mandatory reason, audit |
| Single next-challan preview | Same eligibility/calculation engine as bulk preview |
| Single next-challan issue | Same issuance engine and uniqueness key as bulk issue |
| Bulk preview | Deterministic candidates, totals, skips, preview hash |
| Bulk issue | Re-lock, revalidate, issue atomically, advance only successful arrangements |
| Final settlement preview | Separate open-invoice and unbilled components without duplication |
| Final settlement issue | Create only unbilled charge; produce consolidated printable payable view |

Single and bulk issuance must call the same shared service calculation. Duplicating amount logic in JavaScript, controllers, or separate endpoints is prohibited.

## 10. Concurrency, Idempotency, and Accounting Safety

Every issue operation must:

1. verify authenticated institution and explicit permission;
2. verify CSRF for mutations;
3. start a database transaction;
4. lock the fee assignment and relevant invoice/payment rows;
5. recalculate the contract outstanding amount inside the lock;
6. verify the preview/run identity where applicable;
7. insert with the unique assignment/period identity;
8. advance the arrangement only after successful invoice creation;
9. record an audit event using the real actor category; and
10. commit before queueing notifications through the centralized outbox.

Duplicate-key or stale-preview conflicts must return a safe `already issued/refresh preview` response, never create a second charge.

Money calculations remain decimal and rounded to two places at defined boundaries. Browser-provided totals are display-only and never trusted.

## 11. Existing-Student Classification and Migration

### 11.1 Do not infer arrangements from payment amount alone

Rs. 25,000/Rs. 26,000 can indicate admission plus first installment, but can also represent a custom payment, concession, legacy correction, or incomplete import. Classification requires the complete evidence set:

- session-specific package and fee components;
- captured payments and allocations;
- contract gross/discount/net snapshots;
- FoxPro installment evidence, if available;
- imported remarks;
- concession/discount approvals;
- issued invoice history; and
- Accounts approval for ambiguous records.

### 11.2 Safe migration workflow

1. Regenerate a read-only reconciliation and integrity report.
2. Back up all affected tables and record hashes/counts.
3. Apply the 34 safe candidates only after their current preview is unchanged.
4. Produce a classification proposal for remaining students: `installments`, `deferred`, `one_time`, or `manual_review`.
5. Let Accounts approve or correct proposals in a controlled review screen/import.
6. Apply approved arrangements transactionally with actor, reason, before/after state, source evidence, and batch identity.
7. Do not rewrite paid invoices, payment receipts, voucher identities, or historical due dates.
8. Run the integrity audit and compare financial totals before and after. Contract metadata may change; historical cash must not.

The initial scope must cover all requested sessions using their own fee structures, including 2024-2025, 2025-2026, and 2026-2027. Never apply the current session's price to a historical session.

## 12. Admission and Student Editing Integration

### 12.1 Provisional admission

- Package choices and amounts come from Fee Management.
- Billing choices support pay-at-once, installments, and promised balance.
- Installments collect first amount, recurring amount, interval, first/next due date, and count/end rule.
- Promised balance collects amount due now, promise date, and mandatory note.
- Payment discount/concession must update the contract snapshot through the existing approved policy flow.
- Admission creates the package assignment and only the amount due now; it must not pre-create all future installments.

### 12.2 Edit Student

- Display immutable original first due date separately from editable next due date.
- Editing package price follows Fee Management/concession policy; editing the arrangement changes only future billing.
- Existing invoices and payments remain unchanged.
- Any future-term change requires a reason and audit entry.
- Service validation must prevent the next due date from preceding already-issued package history.

## 13. Notifications

Notifications are optional effects after successful issuance. Before changing notification behavior, implementation must follow:

- `email_issues.md`
- `sms_issues.md`
- `communication_issues.md`

Requirements include centralized outboxes, tenant/event settings, consent/suppression, idempotency, immutable dispatch identity, and correct queued/accepted/delivered states. A notification failure must not duplicate or roll back a correctly committed invoice.

## 14. Reporting and Print

- Invoice list and ledger continue to show the legally issued records.
- Arrangement status is a projection and must be labelled separately from invoice status.
- The consolidated final-settlement printable must fit the existing challan rules and show each referenced open obligation plus any new unbilled charge.
- Reports must distinguish contract total, discount, paid, already invoiced open, unbilled, and total outstanding.
- Export filters and totals must match the on-screen server query and selected session.

## 15. Implementation Phases

### Phase 1 — Settings and schema

- Add billing-cycle configuration migration and canonical schema fields.
- Extend `FeeSettingsService` validation, persistence, and audit diff.
- Add Finance Settings controls.
- Add service-focused tests for defaults, validation, tenant scope, and audit failure rollback.

### Phase 2 — Shared billing projection

- Extract/reuse one service calculation for contract paid, invoiced-open, unbilled, next eligible amount, and settlement amount.
- Make both single and bulk previews consume it.
- Add skip reason codes suitable for UI and reports.

### Phase 3 — Bulk modes

- Add monthly-installment, promised-balance, and final-settlement run modes.
- Preserve preview hash, run identity, transactions, row locks, and unique period keys.
- Add explicit catch-up behavior from settings.

### Phase 4 — Arrangement actions

- Add summary-row action menu items and modals.
- Route edits, rescheduling, single issuance, settlement, and history through services.
- Keep individual invoice lifecycle rules unchanged.

### Phase 5 — Admission and student-edit alignment

- Ensure both modals create/edit the same canonical assignment structure.
- Remove any path that pre-creates every future installment.
- Verify concessions and discounts update contract totals without fake payments.

### Phase 6 — Existing-data migration

- Refresh reconciliation evidence and backups.
- Apply only deterministic candidates first.
- Review ambiguous arrangements with Accounts.
- Apply approved batches with hashes and audit evidence.

### Phase 7 — Final settlement and reports

- Build consolidated settlement preview/print.
- Create only the unbilled component.
- Verify ledger, list, export, and payment allocation behavior.

### Phase 8 — Release verification

- Run targeted PHP/service tests after each phase.
- Run invoice, payment, admission, concession, authorization, SPA, and pagination regressions.
- Run read-only live integrity audits before and after any approved migration.
- Run upgrade migration and fresh-install schema verification.
- Run the major-milestone audits and focused Playwright flows before baseline readiness.

## 16. Required Test Matrix

At minimum, cover:

- Rs. 60,000 / Rs. 5,000 recurring arrangement;
- Rs. 68,000 / Rs. 6,000 recurring arrangement;
- final installment smaller than recurring amount;
- deferred promise due and not-yet-due;
- skipped month under each supported catch-up policy;
- April/final-month settlement with old unpaid invoices plus unbilled balance;
- no duplicate charge on repeat click, refresh, two tabs, or concurrent requests;
- partial payment, overpayment/credit, discount, concession approval, exemption, void, and reversal;
- historical sessions with different package prices;
- cross-tenant and cross-session rejection;
- stale preview rejection;
- unauthorized menu/endpoint access;
- CSRF rejection;
- audit-write failure rollback;
- notification failure after invoice commit;
- export/print/list/ledger total agreement;
- SPA modal reinitialization without duplicate handlers; and
- existing invoice pagination regression.

## 17. Acceptance Criteria

The improvement is complete only when:

1. no admission/edit workflow creates all future installment invoices;
2. Accounts can preview and issue only currently due monthly installments in bulk;
3. promised balances remain separate and issue only when due;
4. the configured final month shows all remaining liability without duplicating an existing invoice;
5. single and bulk issuance use identical server-side calculations;
6. every financial write is tenant-scoped, authorized, CSRF-protected, transactional, idempotent, and audited;
7. all amounts come from Fee Management and contract assignments, not hardcoded institution values;
8. migration preserves historical invoices, payments, vouchers, discounts, and cash totals;
9. targeted and required milestone tests pass with explicit counts; and
10. live integrity audit reports no new financial mismatch.

## 18. Delivery Guardrails

- No direct live-data conversion without a fresh dry run, backup, hash, exact candidate count, and Accounts approval.
- No hardcoded July, April, Rs. 5,000, Rs. 6,000, or institution-specific policy in business logic.
- No new parallel invoice table or duplicate billing service.
- No rewriting paid financial history to make the new projection look correct.
- No final-settlement invoice that repeats already-issued unpaid amounts.
- No client-side authority over totals, eligibility, status, or discount.
- No release claim until upgrade and fresh-install paths are both verified.

## 19. Immediate Next Work

1. Investigate the `58` remaining concession contracts that do not uniquely match `fee.dbf`; do not infer a catalogue price or discount.
2. Keep the `12` refund/cancellation histories and `574` ambiguous/open/mismatched rows read-only until Accounts supplies independently verifiable classifications.
3. Before release, repeat the major-milestone verification matrix after every approved historical conversion.

## 20. Implementation Status and Evidence

### Completed — Phase 1

- Migration `m198_invoice_billing_cycle_settings.php` and `install/schema.sql` now define tenant-level start month, closing month, default due period, final-settlement toggle, and catch-up policy.
- `FeeSettingsService` validates, persists, tenant-scopes, and audits those settings.
- Finance Settings exposes the fields without hardcoded institution amounts.
- Migration ran successfully in the live development database.
- Verification: `test_fee_settings_audit.php` passed; `test_finance_settings_consolidation.php` passed 100/100.

### Completed — Phase 2

- `FeeInvoiceService::projectAssignmentCharge()` is the shared server-side projection used by single and bulk assigned-package billing.
- It reports explicit skip reasons and refuses missing contract snapshots, missing recurring amounts, overbilling, exhausted schedules, and incomplete final installments.
- Verification: `test_invoice_billing_projection.php` passed 13/13; `test_fee_invoice_service_extraction.php` passed 360/360.

### Completed — Phase 3 core workflow

- Scheduled billing now has explicit `monthly_installments`, `promised_balances`, and `final_settlement` run types.
- The selected month is validated against tenant Finance Settings.
- Catch-up behavior follows `one_current_charge` or `all_due_charges`.
- Final settlement is restricted to the configured closing month and creates only the contract's unbilled component; already-issued open invoices remain separate legal records.
- Preview fingerprinting, tenant scope, transaction, row locking, unique billing-period keys, audit logging, and centralized notification outboxes remain in force.
- Auto-split installment contracts now persist their calculated first and recurring amounts, fixing the hidden condition where admission issued installment 1 but later bulk runs lacked an authoritative recurring amount.
- Verification: `test_student_multiple_fee_plans.php` passed 89/89, including run-type isolation, stale-preview protection, retry idempotency, real row-lock contention, audit-failure rollback, both catch-up policies, promised-balance timing/note enforcement, notification failure after commit, closing-month unbilled calculation, non-duplicating final settlement, and the authenticated print-run reference.

### Completed — Phase 4

- Authorized invoice actions now expose payment-arrangement details, next-challan generation, final settlement, issued-challan rescheduling, and future-arrangement editing.
- Future edits are tenant-scoped and transactional, require a reason, validate dates and installment terms, preserve the contract snapshot, issued invoices, and payments, and write auditable history.
- The edit modal displays permission-controlled arrangement history and does not expose financial mutation to view-only roles.
- Verification is included in the 89/89 multiple-fee-plan suite, including cross-tenant rejection and historical-total immutability.

### Completed — Phase 5

- Provisional admission, admission confirmation, and student editing use assigned Fee Management packages and create only the amount currently due; future installments remain contract terms rather than pre-created invoices.
- Pay-at-once, installment, and deferred arrangements remain distinct. Concession and payment-discount snapshots remain immutable once invoiced.
- A legacy admission-concession reason is now retained in the assignment snapshot instead of being replaced by a generic label.
- The provisional-admission controller no longer performs program/class database reads. Its eligible-package endpoint delegates the institution-scoped placement lookup to `StudentFeePlanService`, preserving the controller → service boundary without changing package or concession calculations.
- Verification: `test_provisional_admission_service.php` passed 114/114; `test_student_concession_edit_guard.php` passed; `test_fee_concession_and_discount_fixes.php` passed 46/46.

### Phase 6 — deterministic conversion executed; manual-review records preserved

- A fresh full SQL backup was created before any write at `backups/scholaraims_prod_backup_20261010_162153.sql`: `114,523,656` bytes, SHA-256 `2553b6e69fd608692975e3808da82a400e499e61d640eafd8810b07e61d40990`.
- Each session dry run was repeated twice immediately after the backup. Counts and hashes matched exactly on both passes.
- Session `2024-2025` (`10962`) had no safe candidates. Its `790` manual-review records were not changed; preview hash `4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945`.
- Session `2025-2026` (`1`) transactionally reconciled `662` deterministic candidates and retired `27` superseded zero-payment placeholders. Pre-write hash `ec56c66e66030f81e865e1edeaec4adfbafbca549dfaa3bedc8410f9f25ce8f9`; manifest `storage/backups/fee_arrangement_reconciliation_1_1_20261010_132255.json`.
- Session `2026-2027` (`3`) transactionally reconciled `34` deterministic candidates. Its earlier `333` reconciled records were preserved. Pre-write hash `386ac6344f70f6c6afb25980afda935f6a521310bc9c4681c199c564e4a4b19b`; manifest `storage/backups/fee_arrangement_reconciliation_1_3_20261010_132301.json`.
- Post-write previews report `0` safe candidates, with reconciled counts `662` for session `1` and `367` for session `3`. The first-pass service deliberately left `1,504` session-1 and `790` session-10962 records untouched because current MySQL invoice evidence alone was insufficient.
- Controlled Accounts review packages were exported without database writes. Session `10962`: `storage/backups/fee_arrangement_manual_review_1_10962_20261010_133522.csv`, `790` rows, SHA-256 `6f70a15869d1542cb930c4143f671cc105fc34bcab98d9e06c2edc8f7d6e608a`. Session `1`: `storage/backups/fee_arrangement_manual_review_1_1_20261010_133522.csv`, `1,504` rows, SHA-256 `55df2f990611eae9770f99d5181edc85ce126da31c780fd11c98a192bc4cfa86`. Each CSV has a paired JSON manifest containing the source preview hash, allowed decisions, and the fail-closed review rule.
- The review population is categorized from current evidence: `1,716` missing recognizable package-invoice evidence, `517` cross-academic-year invoice cases, `38` tuition-obligation conflicts, `21` missing current-year matches, and `2` package-total conflicts.
- Review exports include category-specific evidence guidance plus blank decision, approved-contract, schedule, approval-reference, and reviewer-note fields. They are evidence packages, not executable instructions: blank, malformed, incomplete, or unapproved decisions cannot alter financial records.
- `tools/validate_fee_arrangement_manual_review.php` provides the read-only approval gate. It re-runs the live reconciliation preview and rejects a CSV when the source hash/count changed, a student is missing/duplicated, identity or reason differs, a decision is unsupported, approval evidence is absent, or required amount/schedule fields are invalid. It has no apply mode.
- The untouched session-1 export was passed through the validator and correctly failed all `1,504` blank decisions while reporting `No records were changed.` This proves an unreviewed package cannot be mistaken for approval.
- The first post-write audit correctly detected that the legacy header concessions had been dropped while splitting generic rows into assignment-linked lines. The reconciliation service now preserves the invoice gross, concession, net, and paid allocation. A gated repair restored all `143` affected item allocations without changing headers, payments, statuses, or vouchers; repair snapshot `backups/invoice_discount_allocations_20261010_132836.json`, SHA-256 `9a787a2221fe4693e1aa69828b6d47e5a8464dac36d7431f69a8f970b63c8b6b`.
- Final invoice integrity is `19/19` passed with `0` warnings and `0` failures. Captured cash remained exactly `Rs. 444,633,857.00`. Invoice/open totals decreased by exactly `Rs. 461,000.00`, solely from the `27` verified zero-payment placeholders retired above.

### Completed — Phase 7

- Scheduled-billing preview now separates existing open invoices, unbilled contract liability, the new challan amount, and consolidated account outstanding.
- Final settlement issues only the unbilled contract component. It does not recreate or increase existing unpaid invoices.
- The student ledger reconciles issued, paid, open, and unbilled values after settlement.
- A POST-only, CSRF-protected, `fee_invoice_view`-authorized final-settlement statement now opens after an issued settlement run. It lists every existing open challan and the new settlement challan separately, reconciles the three totals, remains reprintable after payment, and never rewrites or merges invoice records.
- The statement service rejects malformed keys, cross-tenant access, and non-settlement billing runs. Verification: `test_fee_print_service_extraction.php` passed 197/197, including exact reconciliation, immutable historical money, paid-statement reprint, and fail-closed boundaries.

### Phase 8 — deterministic conversion verification complete

- Passed: invoice authorization, invoice integrity audit, invoice creation boundary, fee-payment extraction (164/164), provisional schema parity (5/5), invoice billing schema parity (3/3), provisional admission (114/114), concession/discount (46/46), full concession/exemption workflow, and multiple fee plans (89/89).
- Finance reporting fixtures were aligned with the enforced academic-class catalogue and refreshed RBAC model. `test_fee_report_totals.php` passes and `test_fee_reports_legacy_parity.php` passes 15/15.
- Syntax checks passed for the touched PHP and JavaScript files, and `git diff --check` reported no whitespace errors.
- The read-only production-schema compatibility audit passes 10/10 using live counts rather than obsolete hardcoded record totals.
- `tools/audit_modernization.php` passed at 100%, including a full backup/restore drill with all 174 restored table counts matching the source.
- `tools/audit_production_readiness.php` passed 15/15 with zero warnings and zero failures; direct database access outside services is now zero and runtime invoice creation remains centralized in `FeeInvoiceService`.
- Post-conversion verification: `test_fee_arrangement_reconciliation.php` passed 7/7, `test_student_multiple_fee_plans.php` passed 89/89, `test_fee_invoice_service_extraction.php` passed 360/360, and `test_fee_print_service_extraction.php` passed 197/197.
- The final read-only invoice integrity audit passed 19/19 with zero warnings/failures, and the discount-allocation repair dry run reports zero remaining candidates.
- `playwright/specs/21_fee_invoices_responsive.spec.js` passed 14/14 against the live application, covering 320–1440px layouts, current modal actions, empty results, page-size preservation, page navigation/loading/error states, PDF/CSV preview submission, protected row actions, and repeated SPA initialization without duplicate handlers.
- A second, read-only FoxPro evidence pass resolves part of that preserved population without inferring from payment amount alone. The source is `addmition.dbf`, SHA-256 `bfb039593d9cf80c4e5cc896ddfb3dcfa9f7bc8c5b37d1e4e17172bf63a2ba5b`.
- Session `10962`: `586` non-refunded closed contracts are proven (`509` installment histories and `77` one-time histories), `10` closed records contain refunds, `185` contract rows remain unclassified, `1` open installment remark remains non-closed, and `8` rows fail identity/import matching. Corrected evidence hash: `5fdd80c26bfc84de2ca7a7fde9b840556f74c17f5daa730eb7b435dbbfba90fd`.
- Session `1`: `1,122` non-refunded closed contracts are proven (`229` installment histories and `893` one-time histories), `2` closed records contain refunds, `361` contract rows remain unclassified, and `19` rows fail identity/import matching. Corrected evidence hash: `dbf85a69c11ec27423cfe2449e83cba883668250fb7fc06b727c128f080d29cf`.
- Total: `1,708` non-refunded closed contracts are evidence-proven. Of these, `1,548` carry no source concession and were eligible for deterministic contract snapshots. Another `160` require a separately proven gross fee and concession mapping. The `12` refund/cancellation histories and `574` still-ambiguous records stay fail-closed and unchanged.
- `tools/audit_foxpro_fee_arrangement_evidence.php` produces the deterministic evidence CSV/manifest. `tests/test_foxpro_fee_arrangement_evidence.php` passes `17/17` and covers year-slot mapping, paid-history matching, one-time/installment classification, concession separation, refund isolation, and mismatch rejection.
- FoxPro year and installment evidence was imported into audit-only tables through `tools/sync_foxpro_fee_evidence_snapshots.php`. The gated preview contained `27,654` annual rows and `129,052` installment rows (`156,706` total), hash `5126feced0272578cb4f789a03bcc26aee8b7d7090585ed320859ea36d8ee9c2`.
- The audit-only import used the verified SQL backup above, was transactionally committed only after count/hash revalidation, and did not alter invoices, payments, assignments, vouchers, or ledgers. Captured cash remained exactly `Rs. 444,633,857.00`, and the invoice integrity audit remained `19/19` with zero warnings and zero failures.
- The refund classifier was corrected before conversion: negative FoxPro refund amounts are now classified as `verified_closed_with_refund`, never as ordinary closed contracts. Its focused suite passes `17/17`.
- A new gated converter, `tools/reconcile_foxpro_closed_fee_contracts.php`, updated immutable tuition contract snapshots and linked only exact historical invoice items. It did not rewrite paid invoice headers, payment rows, voucher numbers, payment dates, or historical due dates. For academic years 2 and 3 it retired the erroneous active admission assignment instead of inventing a new admission obligation. Generic current-session package prices were not used as historical contract values.
- A fresh SQL backup was created immediately before conversion at `backups/scholaraims_prod_backup_20261010_141000.sql`: `141,604,524` bytes, SHA-256 `28778d1950dab4949b4fdf09b6979f770d07805b9024a7a3c04dec948d4a8697`.
- Session `10962`: two identical dry runs produced `564` candidates, zero review failures, contract total `Rs. 11,389,305.00`, preview hash `d774e2a19538323cbd742efb96f7b682787cdc1d174313bb8edbd082aeb856ac`; the gated transaction committed all `564`.
- Session `1`: two identical dry runs produced `984` candidates, zero review failures, contract total `Rs. 23,691,550.00`, preview hash `8217c2f2c54e63fa3ddde9bfd286f8ed3629f63068d4cc29871eaa59385e1720`; the gated transaction committed all `984`.
- One session-1 candidate contained a verified zero-payment `Rs. 10,500.00` outstanding-balance placeholder followed by the real paid installment for the same liability. The converter cancelled only that superseded placeholder under a zero-payment/captured-payment guard. This reduced invoice and open totals by exactly `Rs. 10,500.00`; it did not alter cash.
- Post-write idempotency previews report zero candidates, `564` and `984` already reconciled, and zero manual-review failures. Captured cash remains exactly `Rs. 444,633,857.00`; final invoice integrity remains `19/19` with zero warnings and zero failures.
- `tools/audit_foxpro_concession_contracts.php` then matched the `160` concession-bearing closed contracts against both `addmition.dbf` and the year/technology/course-specific gross and concession rates in `fee.dbf`. It uniquely proved `102` contracts and left `58` unmatched records unchanged rather than substituting current Fee Management prices.
- A fresh full SQL backup was created immediately before concession conversion at `backups/scholaraims_prod_backup_20261010_173146.sql`: `141,956,891` bytes, SHA-256 `2e88508be910d086eda309da5e9ef516b85a20d31cd86383abebe87ae9d422b4`.
- Session `10962`: repeated post-backup dry runs produced `4` candidates, zero review failures, gross `Rs. 79,790.00`, concession `Rs. 35,995.00`, net/captured `Rs. 43,795.00`, preview hash `cb0372e5618c6c3032e89284a48ce79849f80312e5a689adb229c5da3e73dfdd`; all `4` committed transactionally.
- Session `1`: repeated post-backup dry runs produced `98` candidates, zero review failures, gross `Rs. 2,432,250.00`, concession `Rs. 1,185,600.00`, net/captured `Rs. 1,246,650.00`, preview hash `d476d7fae2d439203866e0942842aabc318c7bbd27a4c6e4273935799111f64d`; all `98` committed transactionally.
- `tools/reconcile_foxpro_concession_contracts.php` preserved invoice net totals, captured payments, vouchers, statuses, and dates. It restored the source-proven gross/concession presentation to invoice headers and line items, linked those items to immutable tuition snapshots, and retired the irrelevant Year 2/3 admission assignments. Three stale Rs. 20,000 catalogue discounts were corrected to the source-proven Rs. 15,000 while their Rs. 32,000 net/captured amounts remained unchanged.
- Post-write idempotency reports zero candidates, `4` and `98` already reconciled, and zero review failures. Two critical audit events were recorded. Invoice total remains `Rs. 507,329,701.00`; captured cash remains `Rs. 444,633,857.00`; open balance remains `Rs. 62,695,844.00`; invoice integrity remains `19/19` with zero warnings and zero failures.
- Post-conversion verification passed: FoxPro evidence `17/17`, billing projection `13/13`, arrangement reconciliation `7/7`, concession/discount `46/46`, invoice service extraction `360/360`, production-schema compatibility `10/10`, billing schema parity `3/3`, production readiness `15/15`, modernization/backup-restore at `100%`, and invoice browser regression `14/14`.

### Required matrix evidence

- Rs. 60,000/Rs. 5,000, Rs. 68,000/Rs. 6,000, and a smaller final installment: `test_invoice_billing_projection.php` 13/13.
- Due/not-due promised balances, required arrangement notes, both catch-up policies, stale previews, retry/refresh idempotency, row-lock contention, audit rollback, notification failure after commit, cross-tenant rejection, and final settlement without duplicate open debt: `test_student_multiple_fee_plans.php` 89/89.
- Partial/full payments, overpayment rejection, item allocation, void/reversal, accounting rollback, and ledger reconciliation: `test_fee_payment_service_extraction.php` 164/164 and `test_finance_reconciliation_and_lifecycle.php` all 13 cases.
- Discounts, approved concessions, exemptions without fake payments, concurrent decision protection, and immutable contract snapshots: `test_fee_concession_and_discount_fixes.php` 46/46, `test_student_concession_edit_guard.php`, and `test_fee_exemption_workflow.php`.
- Authorization and CSRF: `test_finance_granular_permissions.php` and `tools/audit_route_security.php`, including the POST-only final-settlement print route.
- Export, print, list, ledger, and report reconciliation: `test_fee_invoice_service_extraction.php` 360/360, `test_fee_print_service_extraction.php` 197/197, `test_fee_report_totals.php`, and `test_fee_reports_legacy_parity.php` 15/15.
- Upgrade/fresh-install parity: `test_invoice_billing_schema_parity.php` 3/3; live read compatibility: `test_production_schema_compatibility.php` 10/10; modernization audit 100%; production-readiness audit 15/15.
- Invoice pagination and SPA behavior: `playwright/specs/21_fee_invoices_responsive.spec.js` 14/14.
- Historical sessions and distinct package prices are covered by the executed manifests and post-write previews above. The remaining `644` records (`58` unmatched concession contracts, `12` refund/cancellation histories, and `574` unresolved rows) remain deliberately gated by source-policy proof or Accounts classification.

### Latest current-session post-conversion state

- Institution `1`, session `3`.
- Safe candidates: `0`; already reconciled: `367`; manual review: `0`.
- The `34` deterministic candidates were applied only after the fresh backup and two identical preview runs described above.
- The final preview hash is the canonical empty-candidate hash `4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945`.

## 2026-2027 FoxPro Incremental Contract Reconciliation (10 October 2026)

The imported first-year package invoices were corrected only where the live
ScholarAIMS identity, FoxPro record, annual ceiling, voucher, captured payment,
admission split, concession state, and session/technology fee catalogue agreed.

- Scope: institution 1, session 3 (`2026-2027`) only.
- Applied: 71 contracts: 56 monthly-installment and 15 deferred/final-settlement.
- Captured cash preserved: Rs. 444,633,857 before and after.
- Converted from prematurely billed balance to unbilled contract balance:
  Rs. 2,055,500.
- Existing paid invoices, payment dates, voucher references, and captured
  payment rows were preserved; the imported initial invoice was reduced to the
  amount actually issued and paid.
- First and next installment dates come from the verified FoxPro due/payment
  date per student. Future monthly challans advance from that date. The shared
  billing engine issues only one current charge by default and the configurable
  April final-settlement run closes any remaining contract balance.
- Future FoxPro refreshes are fail-closed: if a reconciled student gains paid
  second/third slots that are not yet represented in ScholarAIMS, the dry run
  reports the record for the controlled delta-payment workflow rather than
  silently advancing or duplicating the arrangement.

Execution evidence:

- Backup: `backups/scholaraims_prod_backup_20261010_175826.sql`
- Backup SHA-256:
  `7e73d5defce6b7eb3ac62a1e685024ccca91976b0f3f635b52c6d5522c591f61`
- Pre-write preview hash:
  `66df0182f0c964208f238d7be29e4664ed1abf8c62473a08f416cc55e6991b7c`
- Manifest:
  `storage/backups/foxpro_2026_incremental_contracts_20261010_145937.json`
- Post-write rerun: zero candidates (idempotent).
- Post-write invoice integrity: 19 passed, zero warnings, zero failures.
- November preview: 56 monthly challans totaling Rs. 284,000.
- April preview and intentional advance print runs use an April due date rather
  than incorrectly inheriting the current date.

## 2026-2027 Lump-sum Invoice Cleanup (11 October 2026)

Twelve annual/one-time arrangements with an outstanding tuition contract were
reviewed against their captured payments and invoice-line allocations. The
cleanup was deliberately limited to records whose admission and tuition split
could be proven without changing a voucher or inventing a payment.

- Ten imported package invoices were normalized to the amount actually paid,
  now reconcile as `paid`, and retain their original captured payments and
  vouchers. Their unpaid tuition remains unbilled on the immutable contract for
  the configured April final-settlement run.
- `26-ET-71` was subsequently classified by the existing FoxPro evidence
  reconciler as a Rs. 5,000 monthly installment arrangement. Its invoice and
  payment were not changed by that classification.
- `26-AI-24` was not changed because its Rs. 16,000 captured payment does not
  fully cover the Rs. 20,000 admission obligation. Marking it paid would hide
  admission debt.
- `26-SWT-48` was not changed because it has no captured payment. Marking it
  paid would create false financial history.
- The cleanup is repeatable and fail-closed through
  `tools/reconcile_2026_lump_sum_invoice_cleanup.php`; its post-write dry run
  reports zero remaining safe candidates and the same two manual-review rows.
- Pre-write backup:
  `backups/scholaraims_before_lumpsum_cleanup_20261011_190347.sql`,
  142,680,064 bytes, SHA-256
  `440060e0d7b7deb91485a306b88f66842ef1eaad546009fbfb2977848e74535a`.
- Cleanup preview hash:
  `7b84024174688ad1d9c172716318c3f2024d3699b2d9cd31bb875fa804cc76c9`;
  committed snapshot:
  `storage/backups/lump_sum_invoice_cleanup_20261011_160459.json`.
- The follow-up `26-ET-71` classification used a second backup:
  `backups/scholaraims_after_lumpsum_before_et71_20261011_190655.sql`,
  142,681,822 bytes, SHA-256
  `ebe07b3483ff5d1a377bfb7e91159f195bcbe488dc40a1670039008ae0bb9fc4`;
  preview hash
  `fa4aeede9e11774b2536dc86aa026d6f997ce334c14639ea0330c93c1fa325be`.
- Captured cash remained exactly Rs. 444,633,857.00 throughout. The final
  read-only invoice integrity audit passed 19/19 with zero warnings and zero
  failures; multiple-fee-plan tests passed 93/93; incremental reconciliation
  passed 11/11 and now reports zero candidates.
- Normal invoice browsing now excludes cancelled audit-history rows from
  student counts, voucher counts, grouping, and printing. The explicit
  `Cancelled` filter remains available and returns all 233 session-3
  placeholders. No financial history was deleted. The focused invoice service
  suite passes 390/390; a live check for `26-ET-57` returns one active child and
  the label `1 invoice`.

## Controlled Promise-Date Assignment (11 October 2026)

The promised-balance billing run now includes an explicit setup step for
deferred contracts that do not yet have a promise date.

- Finance users with schedule-adjustment permission can load tenant/session-
  scoped deferred candidates, select individual students, choose one future
  promise/due date, add a mandatory reason, and assign the date before running
  the normal challan preview.
- Only active students with a positive unbilled contract balance are eligible.
  Any arrangement with an existing open challan is excluded to prevent
  duplicate debt.
- Existing promise dates are protected unless `Override existing promise
  dates` is explicitly enabled.
- Assignment is transactional, CSRF/RBAC protected, tenant scoped, capped at
  500 selected contracts, and fail-closed on stale or cross-tenant records.
- The date change writes the registered critical audit event
  `STUDENT_FEE_PROMISE_DATES_ASSIGNED`. It does not alter package value,
  captured payments, discounts, or existing invoices.
- After assignment, the selected date's billing month is loaded automatically
  into the existing Preview -> Export Preview -> Issue workflow.
- Live read-only verification found 71 currently eligible deferred contracts
  in institution 1/session 3 and zero exclusions for existing open challans.
  No live promise dates were assigned during implementation.
