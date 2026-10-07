# ScholarAIMS Admission Workflow Audit

Audit date: **2026-09-29**  
Status: **Remediation complete; all AI, AS, and AE findings are resolved**  
Scope: **Admission Intake** and **Admission Students** from form-voucher issue through payment, provisional placement, detail completion, final confirmation, exports, and lifecycle actions.

## Priority definitions

- **P1 - Security or financial/data integrity:** fix before production use.
- **P2 - Workflow correctness or operational reliability:** fix before release candidate approval.
- **P3 - UX, maintainability, or product-policy decision:** fix after the core workflow is safe.

## Admission Intake findings

### AI-01 - Form-voucher collections bypass the accounting ledger (P1) - Resolved 2026-09-29

`AdmissionFormVoucherService::markPaid()` updates only `admission_form_vouchers` and writes an admin audit entry. It creates neither a `fee_payments` row nor a Daybook accounting voucher. Reverting a paid form voucher likewise has no accounting reversal.

Evidence:

- `includes/AdmissionFormVoucherService.php:275-301`
- `includes/AdmissionFormVoucherService.php:404-418`
- `student_management/admission_collect_fees.php:104-107`
- Correct invoice-payment behavior for comparison: `includes/FeePaymentService.php:168-199`

Impact: admission form-fee cash/bank collections can be absent from the cash book, bank book, Daybook, and finance reconciliation.

Resolution: paid form collections now post a balanced CRV/BRV through `DaybookService`, linked idempotently by `source_module = admission_form_voucher` and voucher ID. Reverting an unused paid form voids that exact accounting voucher in the same transaction. Covered by `tests/test_admission_form_voucher_corrections.php`.

### AI-02 - Expired provisional reservations leave generated receivables active (P1) - Resolved 2026-09-29

Reservation expiry changes the admission, student, and intake-voucher workflow statuses but does not cancel unpaid `fee_invoices` or deactivate `student_fee_plan_assignments`.

Evidence:

- `includes/ProvisionalAdmissionService.php:303-409`
- Receivable totals include every unpaid/partial/overdue invoice: `includes/FinanceOverviewService.php:204-219`
- Fee report outstanding totals do the same: `includes/FeeReportService.php:441-454`

Impact: an expired candidate can remain in receivables, overdue reports, and printable challans after the seat has been released.

Resolution: migration `m111_cancelled_fee_invoice_status.php` adds the invoice `cancelled` state. Reservation expiry now cancels every zero-paid unpaid/overdue invoice and marks active fee-plan assignments `expired` inside the same transaction; candidates with required payments remain in manual review. Covered by 54 checks in `tests/test_provisional_admission_service.php` and fresh-install schema parity.

### AI-03 - Fee packages are not scoped to the voucher academic session (P2) - Resolved 2026-09-29

Admission Intake can issue vouchers for any institution session. Provisional admission then loads every active fee plan, and server validation checks only institution ownership and active state, even though fee plans have `session_id`.

Evidence:

- `includes/AdmissionFormVoucherService.php:146-165`
- `student_management/provisional_admission.php:98-117`
- `includes/StudentService.php:3489-3503`
- `includes/StudentFeePlanService.php:90-126`
- Session-bound fee-plan persistence: `includes/FeePlanService.php:349-361`

Impact: a candidate can receive admission or tuition packages belonging to a different academic session.

Resolution: session-neutral plans remain reusable, while session-bound plans are filtered to the voucher session in the modal and revalidated inside the locked conversion transaction. A forged cross-session plan is rejected without consuming the paid voucher. Covered by 56 checks in `tests/test_provisional_admission_service.php`.

### AI-04 - Cancelled form vouchers remain printable as ordinary payable challans (P2) - Resolved 2026-09-29

The public print token remains valid after cancellation. Printable lookup accepts every status, while the print template only adds a stamp for paid vouchers and has no cancelled/void state.

Evidence:

- `includes/AdmissionFormVoucherService.php:531-580`
- `student_management/print_admission_form_voucher.php:14-47`
- `student_management/views/fees/print_challan_template.php:10-25`

Impact: a previously distributed cancelled voucher can still look payable and may be deposited at a bank.

Resolution: printable voucher lookup now excludes cancelled records, making both authenticated and public token requests fail closed. Intake and Collect Fees also hide their print actions for cancelled vouchers. The correction suite verifies that an active token prints before cancellation and cannot resolve afterward.

### AI-05 - Unexpected exception details can be returned to users (P2) - Resolved 2026-09-29

Several provisional-admission and payment paths return raw exception messages. Some raised exceptions append database driver errors.

Evidence:

- `includes/ProvisionalAdmissionService.php:182-203`
- `includes/ProvisionalAdmissionService.php:250-252`
- `includes/FeePaymentService.php:225-227`

Impact: authenticated users can receive internal schema or SQL diagnostics. Controlled domain errors should remain visible; unexpected exceptions should be logged and replaced with a generic message.

Resolution: provisional admission and fee-payment services now return explicit `DomainException` messages for expected workflow rejections, while unexpected failures are logged and replaced by stable generic responses. Accounting-hook exception text is no longer copied into payment responses. Covered by `tests/test_admission_error_xss_guards.php` and the provisional/payment suites.

### AI-06 - Admission-only users see an export action that the endpoint rejects (P3) - Resolved 2026-09-29

The Intake page permits `admission_lifecycle`, but its Export button is unconditional and the preview endpoint requires Finance permissions.

Evidence:

- `student_management/admission_form_vouchers.php:21-29`
- `student_management/admission_form_vouchers.php:167-180`
- `student_management/preview.php:125-128`

Impact: authorized Admission operators receive a 403 from a visible action.

Resolution: the preview endpoint now accepts `admission_lifecycle` for the Admission Intake export source, matching the page's access model while preserving tenant-scoped export resolution. Covered by `tests/test_admission_preview_permissions.php` and the endpoint security guards.

### AI-07 - Capacity display is stale after selecting an alternate program (P3) - Resolved 2026-09-29

Capacity is calculated for the voucher's original technology. The technology selector permits an alternate placement, but the JavaScript refreshes only class sections.

Evidence:

- `student_management/provisional_admission.php:119-127`
- `student_management/views/admissions/provisional_admission_layout.php:68-82`
- `student_management/views/admissions/provisional_admission_layout.php:114-123`
- `student_management/assets/js/provisional_admission.js:12-31`

Impact: operators can see the wrong availability figure. Server locking still prevents overselling, so this is a presentation/operability issue rather than a seat-integrity failure.

Resolution: the provisional modal now requests live capacity whenever Technology changes, updates both the program label and available-seat count, and shows a clear unavailable state on lookup failure. The read endpoint derives the session from the tenant-scoped voucher rather than client input; transaction locking remains authoritative. Covered by 59 checks in `tests/test_provisional_admission_service.php`.

## Admission Students findings

### AS-01 - Admission context is not protected by the admission permission (P1) - Resolved 2026-09-29

`students.php` requires only the broad `students` permission. Supplying `context=admission` exposes pending candidates, admission queues, readiness data, payment progress, and the detail editor even when the user lacks `admission_lifecycle`.

Evidence:

- Broad page gate: `student_management/students.php:23-33`
- Admission context is accepted without a deny branch: `student_management/students.php:72-79`
- Pending students are hidden only in academic context: `includes/StudentService.php:2983-2985`
- Admission detail editing still proceeds with only protected fields removed: `student_management/students.php:141-144`, `includes/StudentService.php:924-973`

Impact: staff who may view ordinary academic students can directly browse and edit personal information for pre-admission candidates.

Resolution: `students.php` now rejects `context=admission` unless the user has `admission_lifecycle` (or an administrator role), including AJAX requests. Admission lifecycle UI and modals use the same capability. Covered by `tests/test_admission_students_rbac.php`.

### AS-02 - Sensitive and destructive student actions lack action-level RBAC (P1) - Resolved 2026-09-29

After the initial `students` permission check, the controller accepts delete, bulk delete, bulk status update, credential reset/export, password change, and suspension without checking their dedicated permissions or an administrator role. Their buttons/modals are also rendered unconditionally.

Evidence:

- Action dispatch: `student_management/students.php:141-184`, `student_management/students.php:217-229`
- Password and suspension menu items: `student_management/views/students/student_table.php:335-345`
- Bulk status/delete toolbar: `student_management/views/students/modals/bulk_floating_toolbar.php:8-17`
- Dedicated credential permission exists: `includes/app_context.php:479-485`, `includes/RoleService.php:43`

Impact: a role with ordinary student-list access can reset credentials, activate/suspend accounts, change statuses, or attempt physical deletion beyond its intended authority.

Resolution: every listed controller action now has an explicit server-side capability check. Password operations require `student_credentials`, performance operations require `performance`, status operations require admission lifecycle authority, and physical deletion is administrator-only. Matching menus, modals, and bulk controls are hidden when unavailable. Covered by `tests/test_admission_students_rbac.php` and the existing admission workflow suite.

### AS-03 - A password reset can change multiple students sharing one email (P1) - Resolved 2026-09-29

`StudentService::changePassword()` resolves accounts by username, roll number, **or email**, then updates every matching student-role account. Shared parent/student emails are realistic, and the query has no deterministic single-account constraint.

Evidence:

- Multi-match lookup: `includes/StudentService.php:2061-2077`
- Multi-row update using the same OR conditions: `includes/StudentService.php:2079-2097`

Impact: resetting one student's password can overwrite passwords for other students with the same email address.

Resolution: the Students-page password action now delegates to `StudentCredentialService::resetStudentPassword()`. That service resolves the portal account only through the student's canonical, tenant-scoped username and updates by the resolved user ID. A regression test proves that a sibling account referenced by the profile email remains unchanged.

### AS-04 - Admission queue exports silently lose admission filters (P1) - Resolved 2026-09-29

The directory export does not submit `context` or `admission_queue`. Although it submits `academic_record`, `PreviewService` also drops that value before calling `getStudentsPaginated()`. Without admission context, pending status filters are normalized back to active.

Evidence:

- Export payload: `student_management/assets/js/students.js:1293-1320`
- Export resolver omits `context`, `admission_queue`, and `academic_record`: `includes/PreviewService.php:1133-1143`
- Pending status normalization outside admission context: `includes/StudentService.php:2920-2929`

Impact: exporting Awaiting Payments, Details Missing, Ready to Confirm, or an academic-record subset can produce a different active-student dataset while appearing successful.

Resolution: the export form now submits `context`, `admission_queue`, and `academic_record`, and `PreviewService` forwards all three filters into `StudentService::getStudentsPaginated()`. The admission workflow suite includes source guards for the complete filter path.

### AS-05 - Editing a historical-session row updates the latest admission (P1) - Resolved 2026-09-29

The session-scoped list displays fields from `sa_scope`, but the edit button is populated from current `students` columns. Saving updates the latest active/pending admission using `ORDER BY id DESC LIMIT 1`, not the admission row represented by the selected historical session.

Evidence:

- Session-scoped admission join: `includes/StudentService.php:2962-2970`
- Historical display aliases: `includes/StudentService.php:3111-3127`
- Edit payload uses current master fields: `student_management/views/students/student_table.php:242-290`
- Save targets latest active/pending admission: `includes/StudentService.php:1075-1087`

Impact: an operator viewing an old session can unintentionally modify the student's current placement and lifecycle record.

Resolution: session-scoped rows are now compared with the current editable lifecycle admission. Historical rows expose a disabled, explicitly read-only action, while the edit form carries the lifecycle admission ID and `StudentService::updateStudent()` rejects any ID that is not the current active/pending admission. The workflow suite verifies both the row marker and server-side rejection.

### AS-06 - Lifecycle modal has stored-XSS rendering paths (P1) - Resolved 2026-09-29

Lifecycle JSON values are inserted into `innerHTML` without escaping in the admission timeline, roll history, and refund history. Reasons and remarks originate from editable lifecycle forms and database records.

Evidence:

- Admission timeline: `student_management/views/students/modals/admission_lifecycle_modal.php:1107-1131`
- Roll history: `student_management/views/students/modals/admission_lifecycle_modal.php:1262-1277`
- Refund history: `student_management/views/students/modals/admission_lifecycle_modal.php:1280-1295`

Impact: crafted stored values can execute script in an Admission or Finance operator's browser.

Resolution: all database-backed values in the admission timeline, status labels, roll history, and refund history are passed through `escapeLifecycleHtml()` before template interpolation. Remarks preserve line breaks only after escaping. Covered by `tests/test_admission_error_xss_guards.php`.

### AS-07 - Queue counts and session-filtered rows use different session identities (P2) - Resolved 2026-09-29

Queue counts filter on `students.session_id`, while the list uses `student_admissions.academic_session_id` whenever lifecycle records are available.

Evidence:

- Queue count session filter: `includes/StudentService.php:2860-2869`
- List session filter: `includes/StudentService.php:2945-2970`

Impact: readmitted, transferred, or historically migrated students can make queue badges disagree with the rows shown after clicking them.

Resolution: queue counts now join `student_admissions` for the selected lifecycle session, use that admission's technology for scoped access, and count distinct students. A cross-session lifecycle regression verifies that the selected-session badge equals the selected-session rows.

### AS-08 - Direct password reset ignores the institution password-length policy (P2) - Resolved 2026-09-29

The Students-page reset accepts any password of four or more characters. The centralized credential service enforces the institution's configured `min_password_length`.

Evidence:

- Students-page rule: `includes/StudentService.php:2037-2040`
- Central policy: `includes/StudentCredentialService.php:40-47`
- Correct centralized validation: `includes/StudentCredentialService.php:559-560`

Impact: this page can create credentials weaker than the institution's configured policy.

Resolution: the direct reset now uses the centralized credential service, which validates the supplied password against `min_password_length`. The credential suite verifies both rejection and the configured minimum in the response.

### AS-09 - Raw service exceptions are exposed by student and lifecycle actions (P2) - Resolved 2026-09-29

Confirmation, update, delete, bulk operations, password operations, and the lifecycle AJAX endpoint return exception messages directly.

Evidence:

- Confirmation: `includes/StudentService.php:1788-1790`
- Update: `includes/StudentService.php:1119-1127`
- Password reset: `includes/StudentService.php:2131-2133`
- Lifecycle endpoint: `student_management/student_lifecycle_ajax.php:427-429`

Impact: unexpected database or internal errors can leak implementation details. Expected domain validation should be separated from unexpected exceptions.

Resolution: student update, deletion, bulk status/deletion, credential reset, final confirmation, suspension, performance save, and lifecycle AJAX now log unexpected exceptions and return generic messages. Expected workflow rejections use `DomainException` and remain actionable. Covered by `tests/test_admission_error_xss_guards.php` plus the admission and credential suites.

### AS-10 - Per-student CSV is visible to users the endpoint may reject (P3) - Resolved 2026-09-29

The action menu always displays Export CSV, but `student_record` preview requires `performance`, while this page itself requires only `students`.

Evidence:

- Visible action: `student_management/views/students/student_table.php:301-309`
- Preview permission mapping: `student_management/preview.php:87-93`

Impact: some valid Student/Admission users receive a 403 from a visible action.

Resolution: `student_record` preview now accepts Students, Performance, or Admission Lifecycle permission (plus administrator roles), matching every page that legitimately exposes this record export. Covered by `tests/test_admission_preview_permissions.php`.

### AS-11 - Admission confirmation does not require a stored profile photograph (P3 / product decision) - Resolved 2026-09-29

The detail workflow prominently supports upload/live capture, but `admissionProfileRequirements()` does not include `student_image`.

Evidence:

- Confirmation readiness requirements: `includes/StudentService.php:1838-1875`
- Confirmation blocks only fields returned by that list: `includes/StudentService.php:1637-1645`

Impact: admission can be finalized with the default avatar even if the institution expects photographs for identity cards and student records. Decide whether this should be mandatory or remain optional.

Resolution: a real stored student photograph is now mandatory for admission readiness and final confirmation, matching the upload/live-capture workflow requested for student records. Empty values and known placeholder filenames remain incomplete in both PHP readiness checks and SQL queue counts. The admission and provisional workflow suites verify the gate and successful confirmation after a photo is supplied.

## Confirmed strengths

- Tenant scoping is consistently present in the reviewed list, update, confirmation, lifecycle, print, and export queries.
- State-changing endpoints use CSRF validation.
- Final confirmation rechecks required payments and profile readiness inside a transaction.
- Final confirmation locks the student, revalidates capacity, allocates the official roll, creates credentials, synchronizes lifecycle state, and writes status/roll history atomically.
- Payment progress is loaded in bulk rather than through a per-row query.
- Pending students cannot be bulk-activated or suspended before payment and final confirmation.
- Lifecycle mutation endpoints have detailed action-specific RBAC and CSRF checks; the RBAC gap is concentrated in `students.php` and its general student actions.

## Completed resolution order

1. **Authorization boundary:** AS-01 and AS-02.
2. **Credential safety:** AS-03 and AS-08.
3. **Stored XSS and exception handling:** AS-06, AS-09, and AI-05.
4. **Financial integrity:** AI-01 and AI-02.
5. **Session/data correctness:** AS-04, AS-05, AS-07, and AI-03.
6. **Cancelled-document controls:** AI-04.
7. **Permission/UI alignment:** AI-06 and AS-10.
8. **Operational UX and policy decisions:** AI-07 and AS-11.

## Verification evidence

Executed successfully after the fixes:

- `tests/test_provisional_admission_service.php` - 59 passed.
- `tests/test_admission_form_voucher_corrections.php` - passed.
- `tests/test_admission_collect_fee_scope.php` - 9 passed.
- `tests/test_provisional_admission_schema_parity.php` - 5 passed.
- `tests/test_student_create_route_and_service.php` - 113 passed.
- `tests/test_student_credentials.php` - 207 passed.
- `tests/test_admission_students_rbac.php` - 15 passed.
- `tests/test_admission_error_xss_guards.php` - 11 passed.
- `tests/test_admission_preview_permissions.php` - passed.
- `tests/test_student_directory_layout.php` - passed.
- `tests/test_student_session_identity.php` - passed.
- `tests/test_student_lifecycle.php` - passed.
- `tests/test_endpoint_security_guards.php` - passed.
- PHP and JavaScript syntax checks passed for the changed Admission Intake and Admission Students paths.

Not executed successfully because of test-environment prerequisites:

- `tests/test_lifecycle_rbac_security.php` and `tests/test_lifecycle_multitenancy.php` require the missing `scholaraims_lifecycle_test` database.
- Admission Playwright specs could not authenticate because `e2e_admin@scholaraims.test` is missing or invalid in the configured E2E environment.

All AI/AS findings above are resolved. The unavailable legacy lifecycle-database and authenticated browser suites remain environment-dependent regression gaps. The admission email audit below was resolved on 2026-09-29.

## Admission Email & Forwarding Audit

Audit date: 2026-09-29. Scope: public registration receipt, application rejection and enrollment approval, admission form vouchers, provisional seat reservation, generated fee challans, payment receipts, final confirmation credentials, queue delivery, retries, tenant scoping, templates, and Email Center visibility.

Status: **Resolved.** AE-01 through AE-12 were implemented and verified on 2026-09-29.

### Current event and endpoint map

| Admission event | Entry point | Recipient source | Template | Current result |
| --- | --- | --- | --- | --- |
| Public form submitted | `api/register.php` -> `RegistrationPortalService::submitRegistrationForm()` | Canonical email resolved from active field metadata or legacy aliases | `registration_received` | Tenant-scoped receipt with the semantic program value and truthful delivery state |
| Online application rejected | `student_admissions.php` -> `AdmissionsService::updateStatus()` | Canonical stored applicant identity | `admission_rejected` | Tenant-scoped rejection notification |
| Online application enrolled | `student_admissions.php` -> `AdmissionsService::completeEnrollment()` | Canonical applicant identity | `admission_approved` | Fresh one-time password setup link after commit |
| Admission form voucher paid | `admission_form_vouchers.php` / `admission_collect_fees.php` | Required voucher candidate email | `payment_confirmation` | Form-fee receipt with structured delivery state |
| Provisional seat reserved and initial challans created | `provisional_admission.php` -> `ProvisionalAdmissionService::createFromPaidVoucher()` | Voucher email copied to provisional student | `provisional_reserved` | Hold expiry plus only the admission and first-tuition challans |
| Fee payment recorded | `admission_collect_fees.php` -> `FeePaymentService::recordPayment()` | Deterministic tenant-scoped student account email, then student email | `payment_confirmation` | Receipt result is reported as sent, queued, simulated, skipped, or failed |
| Final provisional admission confirmed | `students.php` -> `StudentService::confirmAdmission()` | Provisional student email | `admission_confirmed` | Roll number, username, and fresh one-time setup link; no plaintext password response |
| Invoice resent | fee invoice action -> `FeeInvoiceService::resendInvoiceEmail()` | Deterministic tenant-scoped student account email, then student email | `fee_invoice` | Marks `email_sent` only after sent/queued acceptance |
| Failed delivery retried | Email Center -> `EmailCenterService` / `MailQueue` | Tenant-scoped queue/log recipient | Rebuilt template for secure setup mail | Secure retries invalidate old tokens and generate fresh links |

### AE-01 - Dynamic registration email fields are not connected to the email workflow (P1) - Resolved

The public form builder supports arbitrary field names and identifies email fields by `field_type = 'email'`, but submission duplicate checks and confirmation delivery read only `$post['email']`. Rejection lookup also searches only a stored field named exactly `email`. A configured field such as `contact_email` validates and persists correctly but receives no application receipt or rejection notice and bypasses the submission duplicate-email check.

Evidence:

- Dynamic field discovery and type validation: `includes/RegistrationPortalService.php:150-173`, `includes/RegistrationPortalService.php:206-208`
- Hard-coded submission duplicate and recipient lookup: `includes/RegistrationPortalService.php:257-288`, `includes/RegistrationPortalService.php:361-365`
- Hard-coded rejection recipient lookup: `includes/AdmissionsService.php:298-306`
- Existing test uses `contact_email` without asserting any email result: `tests/test_registration_submission.php:47-60`, `tests/test_registration_submission.php:95-102`

Impact: legitimate applicants can receive no lifecycle email, and duplicate applications can pass when the institution renamed its email field.

Recommendation: resolve canonical applicant attributes from active field metadata, not field-name guesses. Add a semantic field role such as `applicant_email`, enforce at most one active primary email field, normalize the address once, and use that resolver for submission, duplicate detection, status updates, enrollment, and tracking.

Resolution: `AdmissionApplicantIdentity` now resolves email, name, and program from field metadata while retaining known legacy aliases. Submission, duplicate detection, tracking, rejection, and enrollment all use the canonical identity. Dynamic `contact_email` and legacy fallback behavior are covered by automated tests.

### AE-02 - Public registration mail loses tenant identity and Email Center visibility (P1) - Resolved

The registration portal stores the resolved tenant in `$_SESSION['registration_institution_id']`, but `MailService::institutionId()` only reads an explicit argument or `$_SESSION['institution_id']`. The admission mail wrappers pass `null`. Public registration therefore renders without tenant template overrides, can fall back to the global sender name, and writes nullable `institution_id` rows that the tenant-scoped Email Center cannot display or retry.

Evidence:

- Registration context: `includes/RegistrationPortalService.php:224-231`
- Mail tenant resolution: `includes/Mail/MailService.php:18-26`
- Admission wrappers pass no institution ID: `includes/Mail/MailService.php:354-399`
- Nullable delivery tables: `includes/migrations/list/m012_email_logs.php:7-19`, `includes/migrations/list/m012_email_logs.php:27-44`
- Email Center requires `institution_id = ?`: `includes/EmailCenterService.php:28-48`, `includes/EmailCenterService.php:51-93`, `includes/EmailCenterService.php:96-138`

Impact: public admission messages can have wrong branding and become operationally invisible to the institution that owns them, violating the fail-closed tenant-scoping standard.

Recommendation: require a positive institution ID for all institutional templates and pass `$resolvedInstId` explicitly through typed admission mail methods. Reject rather than enqueue institutional mail without a tenant. Backfill or quarantine existing null admission rows before making the columns non-null.

Resolution: every admission wrapper now requires an explicit institution ID. Tenant branding and template overrides are resolved from that ID, not an unrelated session tenant, and admission delivery logs are written into the owning institution's Email Center scope.

### AE-03 - Provisional admissions have no candidate email path (P1) - Resolved

Admission form vouchers store name, father name, and phone but no email. The provisional student insert also omits email. Although fee-plan generation returns invoice IDs and an invoice notification dispatcher exists, `createFromPaidVoucher()` commits and returns without dispatching it. The payment service likewise sends a receipt only when a student email is present.

Evidence:

- Voucher schema has no email: `includes/migrations/list/m086_admission_form_vouchers.php:16-24`
- Voucher form collects no email: `student_management/admission_form_vouchers.php:418-429`
- Provisional student insert omits email: `includes/ProvisionalAdmissionService.php:556-574`
- Provisional transaction commits without notification dispatch: `includes/ProvisionalAdmissionService.php:160-168`, `includes/ProvisionalAdmissionService.php:234-248`
- Existing dispatcher exits without a student email: `includes/StudentFeePlanService.php:736-795`
- Payment receipt is conditional on student email: `includes/FeePaymentService.php:201-209`

Impact: the main Admission Intake workflow cannot email the seat-reservation deadline, admission challan, first tuition challan, or early payment receipts to the candidate.

Recommendation: add a required candidate email to the intake voucher, copy it to the provisional student, then dispatch a dedicated `provisional_reserved` message after commit containing the hold expiry and only the two immediately payable challans. Keep later installments out of the first email.

Resolution: migration `m112_admission_email_delivery.php` and the fresh schema add candidate email to form vouchers. Intake validates it, provisional creation copies it to the student, and `provisional_reserved` sends the hold deadline plus only the currently required admission and first-tuition challans. Post-commit mail failures cannot roll back or misreport the completed reservation.

### AE-04 - Final provisional confirmation does not deliver account setup securely (P1) - Resolved

`StudentService::confirmAdmission()` creates the final user account and commits admission state but sends no email. Instead, it returns the generated initial password in the JSON response for display to the operator. The online-admissions path already has the safer pattern: create a single-use 30-minute setup token after commit and email it.

Evidence:

- Account creation and plaintext response: `includes/StudentService.php:1722-1743`, `includes/StudentService.php:1814-1826`
- Existing secure online-enrollment path: `includes/AdmissionsService.php:1249-1271`
- Single-use token behavior: `includes/StaffPasswordTokenService.php:16-46`, `includes/StaffPasswordTokenService.php:49-77`

Impact: provisionally admitted students do not receive their roll number, username, or setup link, while staff must manually communicate a visible password.

Recommendation: after commit, issue a one-time setup token and send an `admission_confirmed` email with roll number, username, and setup link. Stop returning plaintext credentials once delivery/resend UX exists. Generalize the misleadingly named `StaffPasswordTokenService` only if needed; reuse its proven token mechanics first.

Resolution: final provisional confirmation issues a one-time setup token after commit and sends `admission_confirmed` with the roll number and username. The admission response no longer contains the generated plaintext password, and partial admission-detail updates preserve the candidate email required for delivery.

### AE-05 - Registration receipt renders the fee as the program name (P2) - Resolved

`sendRegistrationConfirmation()` expects `$programTitle` and renders it in the template's Program row, but `submitRegistrationForm()` passes `$fee`.

Evidence:

- Incorrect caller argument: `includes/RegistrationPortalService.php:361-365`
- Wrapper contract: `includes/Mail/MailService.php:354-361`
- Program row: `includes/Mail/templates/registration_received.php:6-10`

Impact: applicants can receive messages showing values such as `250` under Program.

Recommendation: resolve the configured semantic program field and pass its display label. If no program applies, omit the row rather than substituting a fee.

Resolution: registration receipts now pass the canonical program value rather than the registration fee. The rendered subject/payload is asserted in the admission mail contract suite.

### AE-06 - Queue claiming is not atomic and can send duplicate admission mail (P1) - Resolved

The worker selects pending/failed rows, then updates each row to `processing` without requiring its previous status and without checking affected rows. Concurrent workers can select the same message and both send it. The temporary file throttle is process-host best effort and does not protect against a manual Email Center run, cron overlap, multiple web heads, or simultaneous PHP workers.

Evidence:

- Read-before-claim query: `includes/Mail/MailQueue.php:38-59`
- Unconditional claim update and unchecked result: `includes/Mail/MailQueue.php:66-80`
- Best-effort process trigger lock: `includes/Mail/MailService.php:248-271`

Impact: applicants can receive duplicate approvals, rejections, challans, or receipts.

Recommendation: atomically claim rows using a transaction plus `FOR UPDATE SKIP LOCKED`, or a unique claim token with a conditional `UPDATE ... WHERE status IN ('pending','failed')` and affected-row verification. Add stale-processing recovery with a lease timestamp.

Resolution: workers use a conditional status transition and require `affected_rows = 1` before sending. A two-connection concurrency test proves a second worker cannot claim the same row. Processing leases older than ten minutes are recovered within the requested tenant scope.

### AE-07 - Retrying approval email can resend an expired setup link (P1) - Resolved

Queue rows store already-rendered HTML. Admission setup tokens expire after 30 minutes. Email Center retry resets the same failed row to pending, so a later successful retry can deliver the original expired URL. Only old `fee_invoice` logs have template-aware reconstruction.

Evidence:

- Rendered body is stored in the queue: `includes/Mail/MailService.php:112-120`
- Setup token TTL: `includes/StaffPasswordTokenService.php:14-46`
- Retry reuses the existing queue body: `includes/EmailCenterService.php:230-240`, `includes/EmailCenterService.php:257-276`
- Only fee invoices can be reconstructed: `includes/EmailCenterService.php:299-303`, `includes/EmailCenterService.php:347-405`

Impact: Email Center can report successful redelivery while the applicant receives an unusable setup link.

Recommendation: store an event/entity reference and re-render sensitive messages at retry time. For `admission_approved` and `admission_confirmed`, invalidate the old token, issue a fresh token, and queue newly rendered content.

Resolution: expiring setup templates are never fallback-queued as reusable rendered HTML. Existing secure queue bodies are canceled and redacted. Email Center retries rebuild the message, invalidate the previous token through `StaffPasswordTokenService`, and issue a fresh setup URL.

### AE-08 - Delivery booleans report disabled/log-only mail as sent (P2) - Resolved

`sendTemplate()` returns `true` when a channel is disabled and in `MAIL_MODE=log`. Callers expose that boolean as `email_sent` or a successful "dispatched" response even though no recipient delivery occurred.

Evidence:

- Disabled and log-only branches return success: `includes/Mail/MailService.php:88-109`
- Enrollment response exposes the boolean as `email_sent`: `includes/AdmissionsService.php:1251-1271`
- Invoice resend reports dispatch on a truthy return: `includes/FeeInvoiceService.php:1701-1717`

Impact: staff receive false confirmation and cannot distinguish sent, queued, simulated, disabled, or failed delivery.

Recommendation: replace the boolean with a structured result: `sent`, `queued`, `skipped`, `simulated`, or `failed`, plus message/log ID. UI language should reflect the actual state.

Resolution: admission and finance mail calls now return structured `status`, `accepted`, and `message` values. Disabled mail is `skipped`, log-only mail is `simulated`, and Email Center stores the same truthful state. Admission and payment UI messages distinguish all five outcomes.

### AE-09 - New fee invoices can be marked emailed before notification exists (P2) - Resolved

The normal invoice insert writes `email_sent = 1` before SMTP or queue dispatch. In the provisional path no dispatch occurs at all, so the database can claim delivery for a message that was never attempted.

Evidence: `includes/FeeInvoiceService.php:323-333`.

Impact: reporting or future automation based on `email_sent` is unreliable.

Recommendation: default to `0`, update delivery state only from a successful queue/sent outcome, and preferably replace the boolean with a delivery status and last-attempt metadata linked to `email_logs`.

Resolution: new invoices default to `email_sent = 0`. Individual and bundled dispatch paths update it only when mail is actually sent or accepted into the queue; skipped and simulated deliveries remain zero.

### AE-10 - Failed high-priority sends may remain queued without prompt processing (P2) - Resolved

Normal queued messages trigger the background worker. Synchronous/high-priority sends that fail enqueue a fallback copy but do not trigger the worker. Admission approval, fee invoice, and payment confirmation are high priority. No in-repository scheduler registration was found; recovery therefore depends on a separately configured worker or manual Email Center action.

Evidence:

- Normal queue triggers worker: `includes/Mail/MailService.php:112-135`
- Failed direct send only enqueues: `includes/Mail/MailService.php:138-180`
- Worker entry point: `tools/run_email_queue_worker.php`

Impact: a transient SMTP failure can leave urgent admission mail pending until an operator notices it.

Recommendation: trigger the worker after fallback enqueue, document a durable scheduler for production, and use exponential backoff with a next-attempt timestamp rather than immediately retrying every failed row.

Resolution: non-expiring direct-send failures enqueue a fallback and trigger the worker. Failed rows receive capped exponential backoff, stale claims recover automatically, and `RELEASE_CHECKLIST.md` documents one-minute cron and Windows Task Scheduler deployment.

### AE-11 - Institution Profile edits a global SMTP transport (P1 / deployment decision) - Resolved

The Institution Profile page requires the general `institution_profile` permission, but its SMTP action writes global `.env` transport and channel flags. The audit log itself labels these settings global, while template overrides are tenant-specific.

Evidence:

- Institution Profile permission and action: `student_management/institution_profile.php:25-27`, `student_management/institution_profile.php:129-134`
- Global `.env` mutation: `includes/InstitutionService.php:469-512`

Impact: in a shared multi-tenant installation, one Super Admin can change or disable delivery for every tenant and can replace the global SMTP credentials/from identity.

Recommendation: if transport is installation-global, restrict it to super administration and label it accordingly; store only per-institution sender identity, reply-to, templates, and channel preferences in the institution UI. If each tenant must own SMTP, move encrypted credentials to an institution-scoped store and resolve them explicitly.

Resolution: installation SMTP transport remains global and is restricted to `super_admin`. Super Admins can edit only their tenant-scoped templates; service-level enforcement ignores attempted global transport fields, the SMTP test endpoint returns 403, and a regression test verifies `.env` remains unchanged.

### AE-12 - Admission tests do not assert mail contracts (P2 test gap) - Resolved

The targeted registration, online enrollment, provisional admission, and queue-isolation suites pass, but they do not assert admission recipients, tenant IDs, rendered program values, delivery states, setup-link freshness, or concurrent queue claiming.

Evidence:

- Executed suites: `tests/test_registration_submission.php`, `tests/test_registration_public_isolation.php`, `tests/test_admissions_enrollment.php`, `tests/test_provisional_admission_service.php`, `tests/test_messaging_queue_isolation.php`
- The only queue-isolation assertions insert queue rows directly; they do not originate an admission event: `tests/test_messaging_queue_isolation.php:30-52`

Recommendation: add a mail transport fake and assert each admission event end to end: exact tenant, recipient, template key, semantic payload, queue status, retry behavior, and absence of duplicate sends under two workers.

Resolution: `tests/test_admission_email_delivery.php` covers canonical recipients, explicit tenant branding, template overrides, truthful disabled/simulated states, atomic two-worker claims, foreign-tenant isolation, stale lease recovery, secure-body redaction, fresh-token retries, and SMTP ownership. Registration, provisional admission, fee package, payment, enrollment, and package smoke suites assert the connected lifecycle contracts.

## Completed implementation order for admission email

1. **Tenant and recipient correctness completed:** AE-01, AE-02, and AE-05.
2. **Admission Intake lifecycle connected:** AE-03 and AE-04, including reservation and confirmation templates.
3. **Delivery reliability hardened:** AE-06, AE-07, AE-08, AE-09, and AE-10.
4. **Transport ownership enforced:** AE-11 keeps installation SMTP under super administration and tenant templates tenant-scoped.
5. **Contracts locked with tests:** AE-12 was implemented alongside each production change.

## Suggested next admission notifications

Keep the first version small and transactional:

Implemented: `registration_received`, `admission_rejected`, `admission_approved`, `provisional_reserved`, `fee_invoice`, `payment_confirmation`, and `admission_confirmed`.

Potential follow-ups, intentionally outside AE-01 through AE-12:

1. `details_required` - one actionable reminder listing incomplete admission sections.
2. `reservation_expired` - notify only when a held seat actually expires.
3. `waitlist_offer` - notify only when a seat becomes available, with an expiring acceptance deadline.

Use the candidate's verified primary email as the default recipient. Add a guardian copy only with an explicit guardian email field and consent/policy decision; do not infer it from unrelated contact fields. Every message should carry `institution_id`, source event/entity ID, template key/version, recipient, delivery state, attempts, provider response ID, and timestamps.

## Admission email verification evidence

Executed on 2026-09-29 with `C:\xampp\php\php.exe`:

- `tests/test_admission_email_delivery.php` - passed; includes two-worker claim competition, secure retry/token renewal, delivery-state truthfulness, tenant branding, and SMTP ownership.
- `tests/test_registration_submission.php` - passed; dynamic email receipt, tracking, availability, and duplicate rejection asserted.
- `tests/test_registration_public_isolation.php` - passed.
- `tests/test_admissions_enrollment.php` - passed.
- `tests/test_admissions_funnel_and_quotas.php` - 13 passed, 0 failed.
- `tests/test_provisional_admission_service.php` - 68 passed, 0 failed.
- `tests/test_student_multiple_fee_plans.php` - 45 passed, 0 failed.
- `tests/test_fee_payment_service_extraction.php` - 150 passed, 0 failed.
- `tests/test_student_credentials.php` - 207 passed, 0 failed.
- `tests/test_messaging_queue_isolation.php` - passed.
- `tests/test_endpoint_security_guards.php` - passed.
- `tests/test_finance_settings_consolidation.php` - 100 passed, 0 failed.
- `tests/test_provisional_admission_schema_parity.php` - 5 passed, 0 failed.
- Development release archive `scholaraims-v4.4.0-rc1-dev-20260929-103630.zip` - isolated fresh install and packaged smoke validation passed 45/45.
- PHP lint passed for all changed admission-mail service/controller files; Node syntax checks passed for `student_admissions.js` and `students.js`.

Browser note: `playwright/specs/67_admission_confirmation_workflow.spec.js` could not start because the configured `e2e_admin@scholaraims.test` fixture is absent. The fixture was not recreated because the database had intentionally been cleaned of fake admissions/test accounts. No browser assertion failed after setup; setup itself was unavailable.

AE-01 through AE-12 are closed. The three suggested next notifications above remain optional enhancements, not unresolved defects in the reviewed workflow.

## Main Login and Forgot Password Workflow

ScholarAIMS provides OTP-based password recovery from the main login page.

### User journey

1. The user selects **Forgot Password?** on the login page.
2. The user enters the email address registered with the account.
3. ScholarAIMS queues a six-digit OTP email.
4. The user enters the OTP on the verification page.
5. After successful verification, the user enters and confirms a new password.
6. ScholarAIMS securely hashes and saves the new password.
7. The reset session is cleared and the user is returned to the login page.
8. A password-changed confirmation email is sent to the account email address.

### Security controls

- The OTP expires after five minutes.
- Five incorrect OTP attempts terminate the reset flow.
- Each email address is limited to three reset requests per 15 minutes.
- Each IP address is limited to ten reset requests per 15 minutes.
- The new password must contain between 8 and 1024 characters.
- Every state-changing form uses CSRF protection.
- The request page returns a generic response for unknown email addresses so that account existence is not disclosed.
- The `users.email` field is unique, ensuring that a reset applies to one login account.
- The new password is hashed before storage and is never included in the confirmation email.

### Email and operational dependency

The reset OTP is delivered through the ScholarAIMS email queue. Real delivery requires working SMTP configuration and an active email queue worker. In development `MAIL_MODE=log` records the message without sending a real email.

### Presentation summary

> ScholarAIMS provides a secure OTP-based password recovery process. The user enters the registered email address, verifies a time-limited OTP, creates a new password, and receives a password-change confirmation email.

Verification: `tests/test_password_reset_security.php` passed on 2026-09-29.
