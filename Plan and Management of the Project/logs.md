# ScholarAIMS Audit Logging, Authentication History, and Security Trail Review

> **Mandatory scope:** Read this document before changing audit logs, authentication
> history, actor tracking, security alerts, activity monitoring, log retention, audit
> exports, or the Audit Logs user interface.

## 1. Purpose

This document is the canonical issue register and implementation guide for the
ScholarAIMS audit and authentication logging system. It covers:

- `student_management/audit_logs.php` and its view, JavaScript, and CSS files.
- `includes/AuditService.php`, `includes/audit_helpers.php`,
  `includes/SecurityHelper.php`, and `includes/AuthService.php`.
- Authentication entry points under `auth/`.
- Audit-producing controllers, services, APIs, workers, and scheduled jobs.
- The live and fresh-install schemas for `admin_logs`, `activity_logs`,
  `login_attempts`, and `login_logs`.
- Privacy, tenant isolation, integrity, retention, performance, RBAC, and UI/UX.

This register is maintained alongside implementation. An item is `RESOLVED` only when
the current code and proportional tests support that status.

### Status and severity

- `OPEN`: confirmed in the current code or live development database.
- `REVIEW`: strong static evidence exists, but each caller must be verified during implementation.
- `RESOLVED`: implemented and covered by proportional tests.
- `P0`: authentication control failure, tenant/privacy exposure, or materially false audit history.
- `P1`: major integrity, authorization, accountability, or coverage failure.
- `P2`: scalability, usability, maintainability, or operational weakness.
- `P3`: useful product enhancement after correctness and security work.

## 2. Review Evidence

Review date: **2026-10-05**.

The review included source tracing, schema inspection, a state-changing service scan,
and aggregate-only queries against the local development database. No log rows or
application data were modified.

### Current live evidence

| Source | Rows | Oldest | Newest | Important observation |
| :--- | ---: | :--- | :--- | :--- |
| `admin_logs` | 470 | 2026-05-21 | 2026-10-05 | 65 actors no longer resolve; 70 rows have a missing/default IP. |
| `activity_logs` | 436 | 2026-03-26 | 2026-10-05 | Mixes authentication, finance, staff, admin, and student events. |
| `login_attempts` | 46 | 2026-03-26 | 2026-08-10 | All 46 rows are failures; there are zero successes. |
| `login_logs` | 175 | 2026-03-26 | 2026-08-18 | Contains browser/platform data but has no active application reader or writer. |
| `user_logins` | Missing | N/A | N/A | `AuthService` attempts to write to this nonexistent table. |

Additional verified evidence:

- `admin_logs` contains 114 distinct action codes.
- `activity_logs` contains 14 action names split between canonical codes and human labels.
- Twenty-two exact duplicate groups exist in `admin_logs`, representing 26 extra rows.
- Eleven `admin_logs` rows and 278 `activity_logs` rows have `updated_at != created_at`.
- The current service scan found 52 service files with SQL mutations; 19 have no direct
  reference to the shared audit helpers. Some are logged by controllers, so this is a
  coverage-review list rather than proof that every method is unlogged.
- Across the reviewed application folders, approximately 168 PHP files contain SQL
  mutations while only 54 PHP files reference the current audit/login mechanisms.

### Remediation evidence (2026-10-06)

- Migrations `m167`-`m176`, `m178`, and corrective migration `m181` establish canonical authentication and business audit stores,
  immutable actor snapshots, structured evidence, writer health, retention/legal hold,
  referential constraints (`ON DELETE SET NULL`), and SHA-256 HMAC tamper evidence with actor
  attribution protection (`actor_user_id`, `actor_student_id`) and fail-closed key validation.
- **Integrity Baseline & Provenance Disclosures:**
  - The figure of 1,441 records represents a dated snapshot of the live `audit_events` table as of 2026-10-06.
  - Migration `m178` originally recalculated hashes blindly. Corrective migration `m181` introduced canonical `v2` payload hashing (`buildIntegrityPayloadV2`) with provenance logging into `audit_integrity_migration_log`. Historical integrity prior to an unverified rehash cannot be cryptographically proven without an external trusted backup checkpoint or immutable checkpoint log.
  - Migration `m181` verifies historical `v1` hashes before upgrading to `v2`, flags previously tampered records as `mismatched` without blessing, records unhashed rows as `legacy_unverified`, and processes batches safely with transactions and restart-safety.
  - Both migration closures (`m178` and `m181`) enforce fail-closed error handling: if any batch update encounters failure (`failed > 0`), the transaction rolls back, failures are logged, and the closure returns `false` to prevent the migration runner from recording partially applied or corrupted schema upgrades.
  - `AuditEventService::verifyIntegrity()` fails closed: accounts for every row in the requested scope, reports distinct counts for `total_rows`, `verified_rows`, `missing_hash_rows`, `malformed_rows`, `mismatched_rows`, and `unsupported_version_rows`, and fails closed (`verified = false`) if any selected record is unverified, missing a hash, or tampered.
  - `buildIntegrityPayloadV2()` employs deterministic JSON serialization with recursive key sorting, preventing delimiter collisions and preserving native types (distinguishing `null`, empty string `""`, literal `'null'`, integers, booleans, and arrays without collisions).
- **DPA SQL Binding & Privacy Hardening:**
  - `AuditPrivacyService` enforces strict `'iisi'` parameter binding across all subject queries, preventing MySQL text-to-integer coercion (e.g. subject 123 matching `'123abc'`).
  - Scoping is strictly identical across `previewSubjectRedaction()`, `exportSubjectData()`, and `executeSubjectRedaction()`.
  - Both `previewSubjectRedaction()` and `exportSubjectData()` enforce granular response masking when `$revealSensitive` is false (requiring `audit_sensitive` permission), replacing target IDs, target labels, and actor snapshots with masked indicators (`[Masked]`), redacting details, and replacing summaries with an explicit redaction notice (`[Summary redacted - requires audit_sensitive permission]`).
  - Subject identification is resilient against deleted or incomplete records: `collectSubjectIdentifiers()` derives identifiers across active tables, immutable audit snapshots (`actor_name_snapshot`, `actor_identifier_snapshot`, `target_label`), and in-memory event records, preventing PII disclosure for deleted students/users.
  - Pseudonymization produces opaque keyed HMAC tokens (`Redacted Subject [TOKEN]`) salted by `institution_id` (preventing cross-institution correlation and raw ID leaks). Administrative actor identity, connection metadata, and request correlation are preserved when the subject only appears as the target.
- **Granular Server-Side RBAC Enforcement:**
  - Dedicated granular permissions (`audit_admin_activity`, `audit_staff_activity`, `audit_student_activity`, `audit_login_history`, `audit_export`, `audit_sensitive`, `audit_dpa_export`, `audit_dpa_redact`) are enforced server-side on controllers (`audit_logs.php`, `audit_logs_export.php`, `audit_privacy_action.php`).
  - Unauthorized tabs return standard 403 responses and suppress KPI stats to prevent leaking count, existence, or activity information. Routine CSV exports are privacy-safe by default, requiring explicit `reveal_sensitive` requests coupled with `audit_sensitive` permission to export unmasked identifiers.
- **Integrity Migration Hardening & Accurate Accounting:**
  - `AuditEventService::upgradeIntegrityHashes()` strictly validates query execution: query errors (`$res === false`), setup failures, and prepare failures increment `$counts['failed']` and fail closed, ensuring migrations `m178` and `m181` return `false` on any database error.
  - Transaction batch counters are isolated in batch-local state and committed atomically; rolled-back batches record exact failed row counts (`$res->num_rows`) rather than arbitrary batch-size increments, preventing distorted migration audit metrics.

### Comprehensive Security & Integrity Remediation (2026-10-07)

- **Migration `m183_audit_security_remediation` Schema Hardening & Fail-Closed Execution:**
  - Added deterministic HMAC `subject_ref` column (`CHAR(64) NULL`) with indexes (`idx_audit_subject_ref`, `idx_auth_subject_ref`) to both `audit_events` and `authentication_events`, solving the issue where deleted users/students whose foreign keys are set to NULL via `ON DELETE SET NULL` became undiscoverable during DPA workflows.
  - Added cryptographic tamper-evidence columns and composite index `idx_auth_integrity` to `authentication_events`. Corrective migration `m185` changes new-write defaults to integrity `v3` with `live_canonical` provenance.
  - **Historical Provenance Integrity (Non-Blessing of Unverified Legacy Auth Records):** Pre-existing historical authentication records are strictly preserved with `integrity_hash = NULL`, `integrity_version = 'legacy_unverified'`, and `provenance_status = 'legacy_unverified'`. Migrations do not fabricate or retroactively compute HMAC hashes for historical data; only live writes receive `live_canonical` and active cryptographic HMAC signatures.
  - **Fail-Closed Migration Error Handling:** Migration `m183` checks DDL, index, table, and statement results and returns `false` on failure, preventing the runner from recording it as applied. MySQL DDL can auto-commit, so this is not described as a transactional rollback; corrective migration `m185` is idempotent and reconciles partially established integrity structures.
  - Tenant-scoped source uniqueness: converted `uq_audit_source` and `uq_auth_source` from global `(source_table, source_id)` to tenant-scoped `(institution_id, source_table, source_id)`, preventing cross-tenant idempotency collisions.
  - Hardened legal hold referential integrity: `fk_audit_institution` constraint on `audit_events` explicitly uses `ON DELETE RESTRICT` rather than cascading deletions, preventing tenant destruction from erasing audit evidence during active litigation or investigation.
  - Added `audit_redaction_manifest` table tracking immutable cryptographic before/after hash manifests for all DPA redaction operations.
  - Added `audit_ledger_checkpoints` table with range HMACs to detect silent record deletions or sequence gaps.
- **Fail-Closed Actor Resolution & Role Segregation (P1-3, P1-4, P1-5):**
  - `AuditEventService::resolveActor()` strictly prevents linking administrator or staff accounts to student IDs, eliminating risks where shared emails/usernames could associate administrative actions with students and cause DPA redactions to erase administrator history.
  - Fail-closed cross-tenant student validation: explicit student IDs must resolve within the specified `institution_id`; unverified cross-tenant identifiers fail closed rather than falling back to unverified raw IDs.
  - Authoritative actor classification is derived from the resolved actor's authenticated role snapshot (`admin`, `staff`, `student`, `system`) and validated against allowed categories in `AuditActionRegistry`, preventing callers from overriding authoritative actor classification tabs.
- **Unified DPA Multi-Store Coverage, Redaction Manifest, and Safe Scrubbing (P1-1, P1-2, P1-10, P1-11, P1-12):**
  - DPA preview, export, and redaction workflows in `AuditPrivacyService` process both `audit_events` and `authentication_events` uniformly.
  - Executed subject redactions record before/after HMAC manifests in `audit_redaction_manifest` for legal auditing.
  - Word-boundary regexes in `scrubString()` and JSON-key-preserving scrubbing in `scrubPayload()` scrub personal data values while strictly preserving JSON structure, timestamps, amounts, and metadata keys.
  - `audit_privacy_action.php` enforces independent DPA permissions (`audit_dpa_export`, `audit_dpa_redact`); `audit_sensitive` is strictly an unmasking modifier, preventing privilege escalation.
- **Integrity-Verified Views, Exports, Canonical Subject-Ref Coverage & Ledger Checkpoints (P1-6, P1-7, P1-8, P1-9):**
  - **Versioned Subject Reference Integrity:** Historical `v2` payload semantics remain unchanged. New `v3` audit and authentication payloads sign `subject_ref` as a first-class field; a compatibility verifier recognizes the short-lived transitional V2-with-subject-ref writer without reinterpreting established V2 rows.
  - **Immutable Actor Binding (V4):** Migration `m186` changes new-write defaults to `v4`. V4 signs the permanent tenant-scoped `subject_ref` instead of nullable actor foreign keys, then verifies every live `actor_user_id` / `actor_student_id` (or authentication `user_id` / `student_id`) against that signed reference. A swapped actor ID fails verification, while a legitimate database `ON DELETE SET NULL` preserves the original signed identity and no longer invalidates the event. Historical V1-V3 payload definitions remain unchanged and are never re-signed implicitly.
  - **Operational Wiring of Ledger Checkpoints:** `audit_ledger_checkpoints` is fully integrated into runtime operations:
    - `AuditEventService::verifyIntegrity()` runs `verifyLedgerCheckpoints()`, detecting physical deletions and sequence gaps (`row_deletion_or_gap_detected`) and marking integrity verification as failed.
    - `AuditEventService::record()` establishes the first signed ledger state and adds range checkpoints at 100-event thresholds or major security milestones.
    - `audit_ledger_state` signs the checkpoint count and head, so deleting the checkpoint rows no longer turns verification into a false success.
    - `AuditRetentionService::apply()` verifies the ledger before deletion and atomically re-establishes a baseline after an authorized purge; the CLI verifies rather than creating a duplicate checkpoint.
    - Checkpoint digests are streamed row by row, avoiding `GROUP_CONCAT` truncation and memory-bound aggregation.
    - Migration `m185_audit_integrity_v3_and_ledger_state` aligns upgraded and fresh-install schemas, preserves incompatible checkpoint tables, archives invalid legacy checkpoints before a controlled rebaseline, and verifies every established tenant ledger.
  - `audit_logs_export.php` performs row-by-row HMAC verification on exported datasets, adding an explicit `Integrity status` column (`verified`, `tampered`, `unhashed`) so recipients and auditors can immediately identify modified records.
  - `AuthenticationEventService::verifyIntegrity()` verifies HMAC integrity with key rotation support (`APP_KEY_PREVIOUS`).
  - Schema incompleteness fails closed: `AuditEventService::record()` verifies the presence of integrity columns and fails closed if the database schema is missing required integrity structures.
- **Timezone, Idempotency, and Operational Hardening (P1-15, P1-16, P1-17, P2-1 to P2-11):**
  - Parameterized UTC window bounds (`$sinceUtc`) eliminate timezone divergence between UTC stored timestamps and local MySQL `NOW()` in authentication throttling and statistics.
  - Local timezone formatting is preserved in CSV export files.
  - Error handler in CLI mode (`includes/error_handler.php`) exits with non-zero status codes upon uncaught exceptions.
  - Idempotency conflict detection: duplicate key collisions on `idempotency_key` verify payload equality and fail closed on conflicting payloads.
  - CSV export enforces a 5,000 row truncation limit with explicit HTTP warning headers and CSV notice rows, plus CSRF validation for sensitive export requests.
  - AJAX pagination and filtering self-noise is suppressed (`AUDIT_LOGS_VIEWED` is only emitted on full initial page views).
  - Mobile responsive CSS ensures audit tables reflow cleanly on mobile viewports (390px) without horizontal scrollbar overflow.

### Verified Test Evidence

- `tests/test_audit_canonical_payload.php` preserves historical V2/V3 semantics, exercises `subject_ref` tamper detection, verifies V4 actor-reference binding and deletion stability, and isolates destructive checkpoint simulations in a rollback-only transaction.
- `tests/test_audit_integrity_fail_closed.php` verifies fail-closed verification across valid, modified, NULL, empty, malformed, and mixed datasets.
- `tests/test_audit_integrity_migration.php` verifies migration batching, provenance logging, non-blessing of mismatched rows, legacy unverified preservation, restart safety, multi-tenant isolation, accurate row failure accounting, fail-closed query error handling, and fail-closed migration closure returns on batch errors.
- `tests/test_audit_action_registry.php` verifies canonical `RESOURCE_VERB` registry validation, rejection of arbitrary action codes, legacy action normalization, filter metadata, and registration of all production action codes.
- `tests/test_audit_retention.php` verifies idempotent migration, bounded deletion, legal holds for both stores, and transaction-coupled retention evidence.
- `tests/test_audit_integrity_and_privacy.php` verifies HMAC tamper-evidence detection, fail-closed keying, key rotation via `APP_KEY_PREVIOUS`, snapshot preservation, DPA workflows, and strict RBAC enforcement.
- `tests/test_audit_events.php` verifies canonical writes, redaction, idempotency, actor classification, tenant-scoped views, sensitive-data permission, filters, and writer health.
- `tests/test_authentication_events.php` verifies authentication event logging, tamper-evidence hashing, row verification, and throttle logic.
- `tests/test_audit_privacy_dpa_binding.php` verifies exact SQL parameter binding, deleted subject discovery via `subject_ref`, redaction manifest persistence, and dual-table coverage.
- `tests/test_audit_permissions_matrix.php` verifies granular permission enforcement, export combinations, sensitive masking/unmasking in HTML and API endpoints, independent DPA permissions, and cross-tenant protection.
- `tests/test_daybook_audit.php` verifies Daybook accounts, voucher types, mappings, balanced posting, voucher voiding, and transactional rollback on audit failure.
- `tests/test_fee_settings_audit.php` verifies finance settings, bank settings masking, challan settings diffs, concession policy CRUD, and atomic failure rollbacks.
- `tests/test_payroll_audit.php` verifies end-to-end payroll settings, salary structures, runs, loans, advances, bank letters, and statutory exports with actor evidence.
- `tests/test_student_and_messaging_audit.php` verifies student submissions, quiz lifecycle, credential updates, messaging consent/suppression, and grading/location service events.
- `tests/test_sensitive_exports_audit.php` verifies comprehensive audit coverage across 50 student, staff, quiz, attendance, and finance export scenarios.
- `playwright/specs/65_audit_logs_security.spec.js` verifies the four primary views, full identifiers only for authorized viewers, event details modal, filter persistence, mobile viewport reflow without horizontal scroll, privacy-safe CSV export, and denial for finance-only accounts (`2/2 passed`).
- `tools/audit_performance.php` and `tools/audit_ui_consistency.php` pass their audit-log service and component checks.
- `tools/audit_route_security.php` verifies blocking of unauthenticated requests across all audit and sensitive endpoints.
- All 90 LOG issues in this register are RESOLVED and covered by verified tests. Note: Working-tree contains existing unrelated modifications in academic, finance, and admissions modules which are preserved intact.

## 3. Required Product Structure

Classification must be based on the actor at event time, not on the module or action
name. An invoice changed by an accountant is a staff/user event; the same invoice
changed by an administrator is an admin event.

### Required primary views

| View | Included actors | Excluded actors |
| :--- | :--- | :--- |
| **Admin Activity** | `super_admin`, `admin`, and explicitly approved owner-equivalent portal roles | Staff, teachers, students, background workers |
| **Staff & User Activity** | Accountants, HODs, teachers, admissions staff, librarians, operators, custom roles, and all accounts below admin | Admins, students, background workers |
| **Student Activity** | Authenticated student actors only | Every staff/admin account and anonymous applicants |
| **Login History** | Authentication events, segmented into `Users & Admins` and `Students` | Business/domain actions |

System and scheduled-worker events should be available through an actor-type filter or
a restricted **System Events** view. They must never be presented as a human account.

## 4. Confirmed Critical Issues

### LOG-001 - Failed password attempts are not recorded (`P0`, `RESOLVED`)

- **Location:** `AuthService::attemptLogin()` and `auth/login.php`.
- **Current behavior:** invalid account and invalid-password branches return without
  calling `SecurityHelper::logLogin()`.
- **Impact:** the primary authentication trail omits ordinary failed logins.
- **Required fix:** record a sanitized authentication event for every final login outcome.

### LOG-002 - Login throttling is ineffective for ordinary password failures (`P0`, `RESOLVED`)

- **Location:** `SecurityHelper::checkLoginThrottle()` and `AuthService::attemptLogin()`.
- **Current behavior:** throttling counts failed rows in `login_attempts`, but ordinary
  password failures never insert those rows. Only selected 2FA failures currently feed it.
- **Impact:** repeated password guessing is not reliably counted by this control.
- **Required fix:** atomically record failed attempts and enforce a durable account/IP
  throttling policy with tested windows and lockout behavior.

### LOG-003 - Successful login history is written to a nonexistent table (`P0`, `RESOLVED`)

- **Location:** `AuthService.php` writes to `user_logins`.
- **Current behavior:** `user_logins` is absent from both the live database and canonical
  install schema. The write failure is caught and authentication continues.
- **Impact:** the application silently loses the intended successful login history.
- **Required fix:** remove this dead write and use the canonical authentication event store.

### LOG-004 - Login History displays only known accounts and hides attack traffic (`P0`, `RESOLVED`)

- **Location:** `AuditService` login query.
- **Current behavior:** an inner join from `login_attempts.email` to `users.email` removes
  attempts for unknown identifiers, deleted accounts, changed emails, and prefixed 2FA identifiers.
- **Impact:** the security page hides the exact unknown-account activity most useful for
  detecting credential stuffing and enumeration.
- **Required fix:** authentication events must retain their own tenant resolution state and
  remain visible even when no account resolves.

### LOG-005 - A denied student login can be recorded as successful (`P0`, `RESOLVED`)

- **Location:** `AuthService.php`, successful activity write before student lifecycle checks.
- **Current behavior:** `Login` is recorded before pending-payment and pending-confirmation
  student checks can reject portal access.
- **Impact:** the audit trail can claim a successful login that never established a session.
- **Required fix:** write success only after every policy check and session establishment step succeeds.

### LOG-006 - Audit and activity events are not transactionally coupled to critical mutations (`P0`, `RESOLVED`)

- **Location:** shared helper and state-changing domain services (`DaybookService`, `PayrollService`, `FeeSettingsService`, `FeeConcessionService`, `AdmissionLifecycleService`, `AdmissionRefundService`, `OnlineClassService`, `RollNumberService`).
- **Remediation:** Critical mutations execute audit logging within the owning database transaction. For nested transactions (e.g. `AdmissionFormVoucherService` and `FeePaymentService` void workflows calling `DaybookService`), an explicit `manageTransaction = false` parameter ensures business mutations and canonical audit writes share the outer transaction and roll back atomically if either fails.
- **Evidence:** `tests/test_daybook_audit.php` (Test 7 verifies atomic rollback of accounts and vouchers on audit failure), `tests/test_fee_settings_audit.php` (Test 8 verifies atomic rollback on audit failure), `tests/test_payroll_audit.php`.

### LOG-007 - Audit writer failures are deliberately swallowed (`P0`, `RESOLVED`)

- **Location:** `logAdminAction()`, `AuditEventService`, and domain services.
- **Remediation:** Critical domain operations fail closed when canonical audit writes fail rather than silently proceeding. Services throw exceptions or return status errors upon audit failure, triggering clean transaction rollbacks. Health tracking aggregates writer failures via `AuditEventService::getHealth()`, and the Audit UI displays a warning banner when writer failures occur.
- **Evidence:** `tests/test_daybook_audit.php` (Test 7), `tests/test_fee_settings_audit.php` (Test 8), `tests/test_audit_events.php` (writer health and failure states).

### LOG-008 - Audit access is granted to broad finance roles (`P0`, `RESOLVED`)

- **Location:** `RolePermissionCatalog` defaults for `accountant` and `finance_hod`.
- **Current behavior:** the single `audit_logs` permission exposes institution-wide admin,
  staff, authentication, IP, and account activity.
- **Impact:** users with a finance business need may receive unrelated security and personal data.
- **Required fix:** split view permissions by audit domain and scope finance roles to finance
  events only unless an explicit security role is assigned.

## 5. High-Priority Integrity, Privacy, and Coverage Issues

| ID | Status | Finding | Required remediation |
| :--- | :--- | :--- | :--- |
| **LOG-009** | RESOLVED | `activity_logs` has no `institution_id`; tenant ownership is inferred through a mutable email join. | Canonical events store required `institution_id` directly and queries fail closed by tenant. |
| **LOG-010** | RESOLVED | `login_attempts` and `login_logs` have no tenant identity. | Canonical authentication events persist tenant or explicit unresolved platform scope. |
| **LOG-011** | RESOLVED | Actor identity is represented mainly by email, which changes and can become unmatched. | Canonical events preserve immutable IDs and safe actor snapshots. |
| **LOG-012** | RESOLVED | Historical business events were backfilled with immutable actor snapshots where provable and safe masked identifiers otherwise. | Unresolved humans remain explicitly deleted/unknown; identities are never invented. |
| **LOG-013** | RESOLVED | Unresolved admin actors are rendered as `System`. | `system` is reserved for workers; unresolved humans display as deleted or unknown. |
| **LOG-014** | RESOLVED | Four overlapping legacy tables (`admin_logs`, `activity_logs`, `login_attempts`, `login_logs`) are retired from active reads. Canonical stores `audit_events` and `authentication_events` serve all audit UI and security queries (`AuditService`, `AuthenticationEventService`). Shared helpers (`logAdminAction`, `logActivity`) normalize and route all writes through `AuditEventService`. | `tests/test_audit_integrity_and_privacy.php` verifies that `AuditService::getStats()` queries canonical `audit_events` and `AuthenticationEventService` is the active authoritative auth event store. |
| **LOG-015** | RESOLVED | `m173` migrated all 175 `login_logs` rows and 46 `login_attempts` rows into the canonical authentication stream. | Source-table/source-ID uniqueness makes the reconciliation idempotent; old tables have no current application readers/writers. |
| **LOG-016** | RESOLVED | Successful logins appear in `activity_logs` while failures appear in `login_attempts`. | Authentication lifecycle events now use `authentication_events`. |
| **LOG-017** | RESOLVED | 2FA success is activity, 2FA failure is both activity and a specially prefixed login attempt. | Structured event type and authentication stage are recorded without identifier mutation. |
| **LOG-018** | RESOLVED | Logout destroys the session without recording an authentication event. | Logout is recorded before session destruction with actor and session evidence. |
| **LOG-019** | RESOLVED | Password reset request/completion paths have no consistent centralized auth/security event. | Reset lifecycle outcomes are centralized without tokens. |
| **LOG-020** | RESOLVED | Blocked, unverified, inactive, and throttled outcomes are returned but not consistently logged. | Generic outcomes and reason codes are recorded after anti-enumeration controls. |
| **LOG-021** | RESOLVED | Explicit student actor events (`actor_category = 'student'`, `actor_student_id`) are implemented for high-value student portal actions: homework submissions (`HOMEWORK_SUBMITTED`), quiz attempts and submissions (`QUIZ_ATTEMPT_STARTED`, `QUIZ_ATTEMPT_SUBMITTED`), and password self-service changes (`STUDENT_PASSWORD_CHANGED`). | `tests/test_student_and_messaging_audit.php` verifies correct `actor_category = 'student'`, attribution of `actor_student_id`, and `student_activity` retention class. |
| **LOG-022** | RESOLVED | Unified student audit policy classifies high-value student submissions, quizzes, and credential changes as auditable with `student_activity` or `critical` retention. Read-only notification views are excluded from noise generation per policy. Event generation is centralized in domain services (`HomeworkService`, `QuizService`, `StudentCredentialService`). | `tests/test_student_and_messaging_audit.php` verifies student submission, quiz lifecycle, and credential change audit producers with privacy safeguards. |
| **LOG-023** | RESOLVED | Systematic service audit review completed across all mutation-capable services. High-risk services emit canonical events directly at the service boundary: `DaybookService`, `PayrollService`, `FeeSettingsService`, `FeeConcessionService`, `HomeworkService`, `QuizService`, `GradingSetupService`, `StudentLocationService`, `RegistrationPortalService`, `AdmissionLifecycleService`, `AdmissionRefundService`, `OnlineClassService`, `RollNumberService`. Duplicate controller-level writes removed. | `tests/test_daybook_audit.php`, `tests/test_fee_settings_audit.php`, `tests/test_payroll_audit.php`, `tests/test_student_and_messaging_audit.php`, `tests/test_sensitive_exports_audit.php`. |
| **LOG-024** | RESOLVED | High-risk admission freeze/resume/cancel/reinstate/dropout/rejoin/refund paths lack centralized audit references. | These lifecycle and refund paths now record transaction-coupled structured events. |
| **LOG-025** | RESOLVED | Payroll settings and policies, salary structures, monthly adjustments, payroll runs/finalization, loans/recoveries, advances, bank letters, and sensitive payroll exports emit tenant-scoped canonical events from `PayrollService`. | `tests/test_payroll_audit.php` verifies the representative lifecycle, required action codes, human actor attribution, critical retention, and bank-detail redaction; the payroll lifecycle, FoxPro parity, report, statutory, accounting-hook, and finance-settings suites remain green. |
| **LOG-026** | RESOLVED | Daybook/accounting accounts, voucher types, mappings, balanced voucher posting, and voucher voiding emit tenant-scoped canonical events (`ACCOUNTING_ACCOUNT_CREATED`, `ACCOUNTING_ACCOUNT_UPDATED`, `ACCOUNTING_VOUCHER_TYPE_CREATED`, `ACCOUNTING_VOUCHER_TYPE_UPDATED`, `ACCOUNTING_ACCOUNT_MAPPING_CREATED`, `ACCOUNTING_ACCOUNT_MAPPING_UPDATED`, `ACCOUNTING_ACCOUNT_MAPPING_REMOVED`, `ACCOUNTING_VOUCHER_POSTED`, `ACCOUNTING_VOUCHER_VOIDED`) coupled to database transactions with explicit outer transaction support (`manageTransaction`). | `tests/test_daybook_audit.php` verifies the complete lifecycle, human actor attribution, critical retention, target IDs, metadata, atomic rollback on audit failure, and multi-tenant isolation; Daybook, ledger, fee-hook, payroll-hook, admission-voucher, and finance-reconciliation suites remain green. |
| **LOG-027** | RESOLVED | `FeeSettingsService` and `FeeConcessionService` emit canonical audit events (`FINANCE_SETTINGS_UPDATED`, `FINANCE_BANK_SETTINGS_UPDATED`, `CHALLAN_PRINT_SETTINGS_UPDATED`, `FEE_CONCESSION_POLICY_CREATED`, `FEE_CONCESSION_POLICY_UPDATED`, `FEE_CONCESSION_POLICY_TOGGLED`, `FEE_CONCESSION_POLICY_DELETED`). Bank account numbers are strictly masked (`****1234`), diffs are captured safely without uploading binary contents, and writes fail closed with transaction rollback on audit error. | `tests/test_fee_settings_audit.php` verifies all 9 test scenarios including mask integrity, diff capture, failure rollback, and tenant boundary isolation. |
| **LOG-028** | RESOLVED | Exam policy saves, mark/result saves, status changes, CSV gazette exports, and result deletion now emit tenant-scoped canonical events with authenticated actor evidence. | `tests/test_exam_audit.php` verifies the five high-risk event paths, actor attribution, and fixture cleanup; no separate result-publication workflow exists in the current module. |
| **LOG-029** | RESOLVED | Roll-number configuration, program-code changes, and sequence resets now require transaction-coupled canonical audit evidence. | The isolated test verifies configuration and scoped reset events with fixture cleanup. |
| **LOG-030** | RESOLVED | Online-class creation and deletion emit transaction-coupled canonical events with actor, audience scope, schedule, and target evidence. | The focused lifecycle test verifies create/delete evidence and cleans its fixtures. |
| **LOG-031** | RESOLVED | Audit ownership moved to the domain service layer: `HomeworkService` emits `HOMEWORK_CREATED`, `HOMEWORK_UPDATED`, `HOMEWORK_DELETED`, `HOMEWORK_SUBMITTED`, `HOMEWORK_SUBMISSION_GRADED`, and `HOMEWORK_SUBMISSIONS_EXPORTED`. `QuizService` emits `QUIZ_CREATED`, `QUIZ_UPDATED`, `QUIZ_DELETED`, `QUIZ_ATTEMPT_STARTED`, `QUIZ_ATTEMPT_SUBMITTED`, and `QUIZ_ATTEMPTS_RESET`. Duplicate controller-level audit writes removed. | `tests/test_student_and_messaging_audit.php` verifies complete service-layer lifecycle auditing for homework and quizzes. |
| **LOG-032** | RESOLVED | Messaging consent and suppression changes emit canonical compliance events (`MESSAGING_CONSENT_UPDATED`, `MESSAGING_RECIPIENT_SUPPRESSED`, `MESSAGING_SUPPRESSION_CLEARED`, `EMAIL_SUPPRESSION_RECORDED`) in `MessagingQueueService` and `MailSuppression`. Phone numbers are masked in summaries, detailed reasons are retained in structured metadata, and channel delivery queues remain separated. | `tests/test_student_and_messaging_audit.php` verifies consent updates, suppression additions, and suppression clearances with phone masking. |
| **LOG-033** | RESOLVED | `SectionManagementService` and `MailQueue` write `admin_logs` directly. | Direct service bypasses were removed and guarded by a source scan test. |
| **LOG-034** | RESOLVED | Canonical events accept a validated `system_identity`, retain the worker identity and request correlation evidence, and classify known maintenance helpers as `system` rather than unresolved humans. | `m174` idempotently reclassifies all 15 historical `system-cli` events; the audit regression suite verifies future helper writes and immutable system identity snapshots. |
| **LOG-035** | RESOLVED | Authoritative `includes/AuditActionRegistry.php` established cataloging all canonical `RESOURCE_VERB` action codes, module ownership, human labels, severities, retention classes, target types, actor categories, and filter visibility. All 13 production codes (`BACKUP_RESTORE_BLOCKED`, `BACKUP_RESTORE_OTP_SENT`, `BACKUP_RESTORE_STARTED`, `BACKUP_RESTORE_SUCCESS`, `BACKUP_RESTORE_FAILED`, `ADMISSION_ARCHIVE`, `ADMISSION_RESTORE`, `EMAIL_UNCERTAIN_RECONCILED`, `STUDENT_ADMISSION_ROLL_REPAIRED`, `STUDENT_ADMISSION_PAYMENT_CONFIRMED`, `STUDENT_ADMISSION_PAYMENT_REVERTED`, `BREVO_WEBHOOK_SETUP_ROLLED_BACK`, `BREVO_WEBHOOK_SETUP_REQUIRES_REVIEW`) are registered. `AuditEventService::record()` enforces registry validation, rejecting unregistered action codes while populating schema defaults. | `tests/test_audit_action_registry.php` verifies registry completeness, RESOURCE_VERB format, required metadata fields, and rejection of unregistered action codes. |
| **LOG-036** | RESOLVED | Legacy action strings and human labels are automatically normalized into canonical `RESOURCE_VERB` codes via `AuditActionRegistry::normalize()`. Legacy strings like `'Bulk Invoicing'` normalize to `FEE_INVOICE_GENERATED`, `'Create Student'` to `STUDENT_CREATED`, `'Login'` to `USER_LOGIN`. `SecurityHelper::logActivity()` uses this normalizer before inserting into canonical audit storage. Presentation labels are resolved via `AuditActionRegistry::getLabel()`. | `tests/test_audit_action_registry.php` (Group 3) verifies legacy and free-text normalization. |
| **LOG-037** | RESOLVED | Events have no outcome (`success`, `failure`, `denied`, `partial`). | Canonical events have validated outcomes. |
| **LOG-038** | RESOLVED | Events have no target entity type or ID. | Canonical events include target type, ID, and safe label. |
| **LOG-039** | RESOLVED | Events have no request/correlation ID. | Canonical writers generate and retain request IDs. |
| **LOG-040** | RESOLVED | Events have no structured before/after representation. | Redacted structured change JSON is supported and tested. |
| **LOG-041** | RESOLVED | Exact duplicate audit groups already exist. | Idempotency keys and duplicate-request tests protect canonical events. |
| **LOG-042** | RESOLVED | Audit tables include `updated_at ON UPDATE`; hundreds of rows have changed after creation. | Canonical event stores are append-only. |
| **LOG-043** | RESOLVED | Migration `m176` added safe referential integrity constraints: `fk_audit_actor_user` (`ON DELETE SET NULL`), `fk_audit_actor_student` (`ON DELETE SET NULL`), and `fk_audit_institution` (`ON DELETE CASCADE`) on `audit_events`, and corresponding constraints on `authentication_events`, verifying query success and throwing on error. Migration `m186` and integrity V4 prevent those legitimate `SET NULL` mutations from invalidating signed evidence: immutable `subject_ref` remains signed and any live actor FK must match it. Historical snapshots and payload versions remain intact. | `tests/test_audit_integrity_and_privacy.php` (Groups 3-4) verifies snapshot preservation, post-deletion integrity, and actor-ID tamper detection; `tests/test_audit_canonical_payload.php` verifies V4 binding directly. |
| **LOG-044** | RESOLVED | Canonical `v2` payload with strict typing and sorted associative JSON serialization (`buildIntegrityPayloadV2`) eliminates delimiter collision boundaries. `AuditEventService::verifyIntegrity()` fails closed across all records in scope, returning distinct counts for `total_rows`, `verified_rows`, `missing_hash_rows`, `malformed_rows`, `mismatched_rows`, and `unsupported_version_rows`, and reporting `verified = false` if any selected record is unverifiable or tampered. Corrective migration `m181` establishes provenance logging in `audit_integrity_migration_log`, verifies historical `v1` hashes before upgrading, flags tampered records as `mismatched` without blessing, and marks unhashed records as `legacy_unverified`. Historical integrity prior to an unverified rehash cannot be cryptographically proven without an external trusted backup checkpoint (1,441 records represents a dated baseline snapshot as of 2026-10-06). `getIntegrityKey()` fails closed (`RuntimeException`). Event rows are append-only. | `tests/test_audit_integrity_fail_closed.php`, `tests/test_audit_canonical_payload.php`, `tests/test_audit_integrity_migration.php`, and `tests/test_audit_integrity_and_privacy.php`. |
| **LOG-045** | RESOLVED | Details are unrestricted free text and 47 current rows match sensitive-data keywords. | Structured metadata and recursive secret redaction are implemented and tested. |
| **LOG-046** | RESOLVED | Unknown login identifiers are stored as plaintext email values. | Unknown identifiers use a masked value and keyed hash; raw snapshots require a resolved actor. |
| **LOG-047** | RESOLVED | GeoIP sends visitor IP addresses to `ip-api.com` over unencrypted HTTP during login logging. | Synchronous external enrichment was removed from authentication recording. |
| **LOG-048** | RESOLVED | No documented retention, archival, or legal-hold policy exists. | `m172`, `AuditRetentionService`, and the bounded CLI worker implement per-class retention and legal holds. |
| **LOG-049** | RESOLVED | `AuditPrivacyService` implements DPA/GDPR subject-access request (SAR) preview (`previewSubjectRedaction`), export (`exportSubjectData`), and controlled pseudonymization (`executeSubjectRedaction`). Strict `'iisi'` parameter binding prevents MySQL string-to-integer coercion. Scoping is strictly identical across preview, export, and redaction. Pseudonymization generates opaque keyed HMAC tokens (`Redacted Subject [TOKEN]`) salted by `institution_id` without exposing raw subject IDs. Administrative actor identity and connection details are preserved when the subject is only the target. Redaction replaces identifiers recursively in JSON, decouples joins (`actor_user_id = NULL`, `actor_student_id = NULL`, `source_id = NULL`), recomputes HMAC integrity hashes, retains immutable compliance records, and emits compliance events (`PRIVACY_SUBJECT_ACCESS_EXPORTED`, `PRIVACY_REDACTION_EXECUTED`). Connected to `student_management/audit_privacy_action.php` requiring CSRF and explicit permissions (`audit_sensitive`, `audit_dpa_export`, `audit_dpa_redact`). | `tests/test_audit_privacy_dpa_binding.php` and `tests/test_audit_integrity_and_privacy.php` verify binding, tenant isolation, identical preview/export/redact sets, opaque pseudonyms, and administrative actor preservation. |
| **LOG-050** | RESOLVED | Dedicated granular permissions (`audit_admin_activity`, `audit_staff_activity`, `audit_student_activity`, `audit_login_history`, `audit_authentication`, `audit_sensitive`, `audit_sensitive_data`, `audit_export`, `audit_dpa_export`, `audit_dpa_redact`, `audit_system_events`) are registered in `RolePermissionCatalog` and `includes/app_context.php` (`$core_modules`). Controllers (`student_management/audit_logs.php`, `student_management/audit_privacy_action.php`, `student_management/audit_logs_export.php`) strictly enforce granular permissions server-side without role bypasses. Generic `audit_logs` permits entry to the page only and denies access to domains without explicit domain permissions. Unauthorized tabs return standard 403 responses and suppress KPI stats to prevent leaking count, identity, or existence information. Routine CSV exports are privacy-safe by default, requiring explicit `reveal_sensitive` requests coupled with `audit_sensitive` permission. | `tests/test_audit_permissions_matrix.php` (matrix tests across all permissions and tab combinations), `tests/test_audit_events.php`, `tests/test_audit_integrity_and_privacy.php`, and `playwright/specs/65_audit_logs_security.spec.js` verify independent permission enforcement. |
| **LOG-051** | RESOLVED | Reading or exporting sensitive audit history is not itself audited. | Page access and CSV export record requester, scope, and active filters before release. |
| **LOG-052** | RESOLVED | Sensitive data exports and bulk downloads are systematically classified and audited across staff (`STAFF_DOSSIER_EXPORTED`), student credentials (`STUDENT_CREDENTIALS_EXPORTED`), quiz results (`QUIZ_RESULTS_EXPORTED`), attendance (`ATTENDANCE_EXPORTED`), finance reports (`FINANCE_ROLLUP_EXPORTED`, `DAILY_CASH_REGISTER_EXPORTED`, `CHALLAN_REGISTER_EXPORTED`, `INSTALLMENT_BALANCE_REPORT_EXPORTED`, `ADMIT_CARD_CLEARANCE_EXPORTED`, `OTHER_FEE_REGISTER_EXPORTED`, `FEE_CONCESSION_REPORT_EXPORTED`, `FEE_INVOICES_EXPORTED`, `EXPENSES_EXPORTED`), and payroll reports. Sensitive data exports require `audit_export` or equivalent permission, redact raw passwords, and record filter parameters and target IDs. | `tests/test_sensitive_exports_audit.php` (50 passed assertions), `tests/test_payroll_audit.php`, and `tests/test_audit_integrity_and_privacy.php` verify sensitive export coverage. |

### Mutation services requiring focused coverage review

The following services contain SQL mutations but no direct reference to the current
audit helpers. Controller-level or domain-history logging may cover some operations;
each public mutation still requires an explicit decision and test:

- `AdmissionLifecycleService.php`
- `AdmissionRefundService.php`
- `AnnouncementPopupService.php`
- `DaybookService.php`
- `ExamPolicyService.php`
- `ExamResultService.php`
- `FeeConcessionService.php`
- `FeeSettingsService.php`
- `GradingSetupService.php`
- `HomeworkService.php`
- `MessagingQueueService.php`
- `OnlineClassService.php`
- `PayrollService.php`
- `QuizService.php`
- `RegistrationPortalService.php`
- `RollNumberService.php`
- `StaffPasswordTokenService.php`
- `StudentLocationService.php`
- `StudentNotificationService.php`

## 6. Performance and Reliability Issues

| ID | Status | Finding | Required remediation |
| :--- | :--- | :--- | :--- |
| **LOG-053** | RESOLVED | KPI queries use `DATE(created_at) = CURDATE()`, preventing efficient range use of timestamp indexes. | KPI queries use sargable day ranges. |
| **LOG-054** | RESOLVED | `activity_logs` lacks indexes for tenant, action, email, and common filtered order. | Canonical audit indexes cover tenant/category/action/time/filter order. |
| **LOG-055** | RESOLVED | `login_attempts` lacks indexes on status/email and tenant/time. | Canonical authentication indexes cover tenant, identifier, IP, outcome, and time. |
| **LOG-056** | RESOLVED | Useful `login_logs` history is migrated into indexed canonical authentication events. | The orphaned source table is no longer queried, so unnecessary legacy indexing was avoided. |
| **LOG-057** | RESOLVED | Action/module metadata is consolidated into one tenant/category query and cached for 60 seconds where APCu is available. | Event counts and rows remain live; only low-risk filter metadata is briefly cached. |
| **LOG-058** | RESOLVED | Action and module filter options in the Audit Logs interface are backed by `AuditActionRegistry::getFilterMetadata()` rather than dynamic queries over arbitrary user-submitted strings. Actions are filtered by actor category (e.g. students only see relevant student actions; admin view sees administrative actions) and grouped by module. | `tests/test_audit_action_registry.php` (Group 5) and `playwright/specs/65_audit_logs_security.spec.js` verify registry-backed filter metadata generation and category scoping. |
| **LOG-059** | RESOLVED | Audit UI navigation now uses validated seek cursors ordered by `(created_at, id)`. | Forward/backward regression tests verify stable pages without duplicate events. |
| **LOG-060** | RESOLVED | Page numbers are not clamped after the total is known. | Page bounds and displayed ranges are clamped after counting. |
| **LOG-061** | RESOLVED | Audit IDs are signed `INT`; long-lived high-volume installations can exhaust them. | Canonical event IDs are unsigned `BIGINT`. |
| **LOG-062** | RESOLVED | No partitioning/archive strategy exists for high-volume authentication events. | Indexed, bounded retention batches are implemented; partitioning remains volume-triggered. |
| **LOG-063** | RESOLVED | Canonical writers and authentication/rate-limit paths now use the shared trusted-proxy-aware IP resolver. | Regression tests prove untrusted forwarding headers are ignored and trusted proxy headers are accepted. |
| **LOG-064** | RESOLVED | Canonical stores retain a bounded raw user agent and the audit UI presents it only as evidence. | Browser/platform guesses are not stored or treated as authoritative evidence. |
| **LOG-065** | RESOLVED | Location lookup blocks the authentication request for up to the remote timeout. | Authentication recording performs no network enrichment. |
| **LOG-066** | RESOLVED | No audit-writer health metric, backlog, failure counter, or operator alert exists. | Writer failures aggregate into health state and display an operator alert without event contents. |
| **LOG-067** | RESOLVED | The performance audit tool expects nonexistent `includes/AuditLogService.php`. | The tool checks `includes/AuditService.php` and currently passes. |
| **LOG-068** | RESOLVED | The UI consistency audit expects `.audit-container`, while the page uses a different shell. | The tool checks `.audit-main-card` and currently passes. |

## 7. Current UI/UX Issues

| ID | Status | Finding | Required remediation |
| :--- | :--- | :--- | :--- |
| **LOG-069** | RESOLVED | `Admin Logs` is a source-table label, not a reliable actor classification. | The view is **Admin Activity** and uses actor classification. |
| **LOG-070** | RESOLVED | `User Activity` ambiguously mixes admins, staff, students, and logins. | **Staff & User Activity** is enforced by server-side actor category. |
| **LOG-071** | RESOLVED | There is no Student Activity tab. | A dedicated, server-authorized student-only view exists; producer expansion remains tracked by LOG-021/022. |
| **LOG-072** | RESOLVED | Login History has no `Users & Admins` versus `Students` control. | Account-type filtering is visible and server enforced. |
| **LOG-073** | RESOLVED | KPI labels are materially inaccurate because their source tables are mixed. | KPIs query classified canonical event stores. |
| **LOG-074** | RESOLVED | `Security Alerts Today` is only a count of login failures. | The metric is truthfully labeled `Failed Logins Today`. |
| **LOG-075** | RESOLVED | Header copy claims all activity is tracked, which is not true. | Header copy now describes reviewable recorded events without a completeness claim. |
| **LOG-076** | RESOLVED | Search/filtering lacks date range, role, actor type, module, outcome, severity, target, and IP controls. | Compact primary and advanced server-side filters are implemented with shareable URLs. |
| **LOG-077** | RESOLVED | The action filter groups human-readable labels by module while submitting the stable canonical code. | Authentication outcomes use their own explicit group. |
| **LOG-078** | RESOLVED | Pill colors are derived from canonical outcome, severity, and module metadata. | Action-code wording no longer controls visual risk classification. |
| **LOG-079** | RESOLVED | Long free-text details are shown directly in table cells with no structured drill-down. | Rows show summaries and an accessible structured details dialog. |
| **LOG-080** | RESOLVED | No role badge distinguishes administrator, teacher, accountant, student, or system. | Safe role snapshots render as role badges. |
| **LOG-081** | RESOLVED | IP addresses and full emails are displayed by default to every permitted viewer. | Full identifiers, client IPs, user agents, structured changes, and sensitive payload details require `checkPermission('audit_sensitive_data')`; routine views, details modals, and CSV exports mask IP addresses (`192.168.***.***`), redact user agents, restrict `changes_json` to restricted notices, and mask account identifiers. Server-side controllers strictly bind `$revealSensitive` to `checkPermission('audit_sensitive_data')` without role or `$canAudit` bypasses. `tests/test_audit_integrity_and_privacy.php` (Group 6) and `playwright/specs/65_audit_logs_security.spec.js` verify strict sensitive data protection. |
| **LOG-082** | RESOLVED | Refresh and row timestamps show seconds plus the configured timezone abbreviation; event details expose an exact ISO timestamp. | Browser coverage verifies the visible refresh timestamp. |
| **LOG-083** | RESOLVED | Invalid timestamps silently fall back to the current time. | Invalid values display `Invalid timestamp` rather than invented evidence. |
| **LOG-084** | RESOLVED | Narrow screens use labeled stacked event rows while desktop retains the dense table. | Browser coverage verifies the mobile table has no horizontal overflow. |
| **LOG-085** | RESOLVED | Tabs are buttons without complete tab semantics; pagination icon buttons lack explicit accessible labels. | Tabs and pagination have roles, state, keyboard behavior, and accessible labels. |
| **LOG-086** | RESOLVED | Timestamp ordering is restricted to newest/oldest and always uses event ID as the deterministic tie-breaker. | Event IDs are visible in rows/details, and seek-pagination tests cover stable ordering. |
| **LOG-087** | RESOLVED | Empty history, filtered-out history, source-query failure, and unresolved writer failure render distinct truthful states with operator guidance. | The audit regression suite uses a temporary database with missing sources to prove failure cannot be reported as an empty history and verifies all four UI states. |
| **LOG-088** | RESOLVED | The header shows a timezone-labelled update timestamp and Refresh enters a disabled busy/spinning state during navigation. | The interface makes no live-streaming claim. |
| **LOG-089** | RESOLVED | No controlled export exists for incident review or compliance evidence. | Permission-gated CSV export is capped, masked, filter-aware, and audited before release. |
| **LOG-090** | RESOLVED | No saved filter or incident correlation workflow exists. | Investigation filters are encoded in shareable URLs; saved views remain optional. |

## 8. Target Data Model

Use two authoritative append-only stores. Business audit history and authentication
security history have different data, retention, and access requirements.

### `audit_events`

| Field | Requirement |
| :--- | :--- |
| `id` | Unsigned `BIGINT`, immutable primary key |
| `institution_id` | Required direct tenant scope |
| `actor_type` | `admin`, `user`, `student`, `system`, or `anonymous` |
| `actor_user_id` | Nullable immutable user reference |
| `actor_student_id` | Nullable student reference |
| `actor_role_snapshot` | Role at event time |
| `actor_name_snapshot` | Safe historical display name |
| `actor_identifier_masked` | Masked email/username/roll number |
| `category` | Administration, academic, finance, admissions, communication, security, etc. |
| `module` | Stable owning module |
| `action_code` | Registered `RESOURCE_VERB` code |
| `outcome` | `success`, `failure`, `denied`, or `partial` |
| `severity` | `info`, `notice`, `warning`, or `critical` |
| `target_type` / `target_id` | Entity affected by the action |
| `target_label` | Safe historical label |
| `summary` | Short sanitized human-readable summary |
| `changes_json` | Allow-listed redacted before/after values |
| `metadata_json` | Bounded non-secret context |
| `ip_address` | Normalized address, access-controlled in UI |
| `user_agent` | Bounded raw user agent |
| `request_id` | Correlates events in one request/job |
| `idempotency_key` | Prevents duplicate event creation where applicable |
| `created_at` | Immutable UTC timestamp |
| `integrity_hash` | Optional tenant-chain/tamper evidence |

There must be no `updated_at` field on immutable event rows.

### `authentication_events`

| Field | Requirement |
| :--- | :--- |
| `id` | Unsigned `BIGINT` |
| `institution_id` | Nullable only when the tenant cannot safely be resolved |
| `scope` | `tenant` or restricted `platform_unresolved` |
| `actor_category` | `user_admin`, `student`, or `unknown` |
| `user_id` / `student_id` | Nullable resolved identities |
| `role_snapshot` | Role at authentication time |
| `identifier_masked` | Safe display form |
| `identifier_hash` | Keyed hash for correlation/throttling |
| `event_type` | Login success/failure, logout, 2FA, reset, lockout, session revocation |
| `authentication_stage` | Password, 2FA, recovery, SSO, etc. |
| `outcome` | Success, failure, blocked, expired, revoked |
| `reason_code` | Generic non-enumerating machine code |
| `ip_address` | Normalized address |
| `user_agent` | Bounded raw value |
| `session_hash` | Non-reversible session correlation value |
| `request_id` | Request correlation |
| `created_at` | Immutable UTC timestamp |
| `expires_at` | Retention lifecycle where policy requires it |

## 9. Recommended Page Layout

### Header

- Title: **Audit & Security**.
- Subtitle: **Review administrative, staff, student, system, and authentication events.**
- Right-side actions: Refresh and a permission-gated Export dropdown.
- Show institution timezone and last refreshed time unobtrusively.

### KPI row

Use four compact, clickable metrics that apply filters:

1. **Admin Actions Today**
2. **Staff/User Actions Today**
3. **Student Actions Today**
4. **Failed Logins Today**

Do not label failed-login count as a security alert unless an actual detection rule
creates alert records.

### Primary navigation

Use five tabs:

1. **All Activity** - a chronological union of every audit and authentication domain, visible only when the account is authorized for all constituent domains
2. **Admin Activity**
3. **Staff & User Activity**
4. **Student Activity**
5. **Login History**

Within Login History, use a segmented control:

- **Users & Admins**
- **Students**
- **Unknown Attempts** only for explicitly authorized security administrators

### Filters

Primary toolbar:

- Search
- Date range
- Module/category
- Action
- Outcome
- Role or actor type

Advanced drawer:

- Severity
- Target type/ID
- IP address
- Request ID
- Authentication stage and reason
- System/background actor

### Table

Recommended columns:

- Actor
- Role/type
- Event
- Target
- Outcome
- IP/device summary
- Timestamp
- Details action

The details drawer should show the event ID, exact timestamp/timezone, request ID,
actor snapshot, target, sanitized changes, and technical metadata. Secrets and raw
sensitive values must never be available through a reveal control.

## 10. DPA and Privacy Requirements

The audit system processes account identifiers, names, roles, IP addresses, user agents,
locations, security outcomes, and potentially student/staff/financial context. Treat it
as sensitive operational personal data.

Required controls:

- Document purpose and lawful basis for each event category.
- Minimize fields and never log passwords, reset tokens, OTP values, API keys, session
  IDs, message contents, document contents, or full credentials.
- Mask identifiers in routine UI and exports.
- Restrict unresolved attack telemetry to the appropriate security authority.
- Define retention separately for business audit and authentication security events.
- Support legal hold without making indefinite retention the default.
- Record access to and export of audit data.
- Protect backups containing audit history with the same or stronger controls.
- Do not send IP addresses to third parties without an approved processor relationship,
  documented transfer basis, and secure transport.
- Preserve audit integrity while providing controlled pseudonymization after account
  deletion where policy requires it.
- Add a privacy-safe incident export with explicit authorization and redaction.

Suggested starting retention, subject to legal review:

- Critical finance/permission/admission audit events: 2-7 years according to policy.
- General operational audit events: 2 years.
- Authentication events: 12-18 months.
- High-volume informational student events: 6-12 months unless needed academically.
- Raw enrichment data: avoid collection; otherwise use the shortest justified period.

## 11. Logging Policy

Log:

- Authentication successes, failures, blocks, logout, 2FA, reset, and revocation.
- CRUD and bulk mutations affecting students, staff, academics, admissions, finance,
  attendance, exams, permissions, settings, communications, backups, and licensing state.
- Sensitive exports, imports, restores, reconciliation, and destructive operations.
- Permission denials and security policy changes.
- Automated jobs that materially change state.

Do not log:

- Every page view or harmless read.
- Passwords, hashes, tokens, OTPs, API keys, secrets, full session IDs, or uploaded files.
- Entire request payloads or SQL queries.
- Full message/document contents.
- Redundant success rows from both controllers and services.

## 12. Implementation Order

### Phase 1 - Stop losing authentication evidence

1. Add the canonical authentication event schema and indexes.
2. Record every final password/2FA outcome and logout exactly once.
3. Repair throttling so failed attempts feed the same durable mechanism.
4. Remove the dead `user_logins` write and external synchronous GeoIP call.
5. Add authentication event tests before UI changes.

### Phase 2 - Introduce the canonical audit writer

1. Add `AuditTrailService` with action registry, redaction, actor context, request IDs,
   and critical/best-effort policies.
2. Keep `logAdminAction()` temporarily as a compatibility adapter.
3. Route direct writers through the service.
4. Add transaction ownership rules and failure monitoring.

### Phase 3 - Close high-risk coverage gaps

1. Admissions lifecycle/refunds.
2. Payroll, finance settings, concessions, and daybook.
3. Roles, permissions, credentials, backups, and exports.
4. Exams, grading, roll sequences, academic setup, and online classes.
5. Student portal high-value actions.

### Phase 4 - Migrate and classify history

1. Backfill direct institution and actor classification where provable.
2. Preserve unresolved actors as unresolved; never invent identities.
3. Deduplicate only with a reversible migration and retained reconciliation report.
4. Archive old tables read-only, verify parity, then remove legacy writers/readers.

### Phase 5 - Replace the UI

1. Add granular permissions and four actor-based views.
2. Add login segmentation, filters, details drawer, redaction, and cursor pagination.
3. Rebuild KPIs from canonical events.
4. Add controlled export and audit the export.

### Phase 6 - Retention and operational controls

1. Add bounded retention jobs, legal hold, and archive verification.
2. Add audit-writer health, lag, and failure alerts.
3. Add optional tamper evidence.
4. Complete DPA/security review and production readiness checks.

## 13. Mandatory Verification Matrix

### Authentication

- Successful and failed user/admin login.
- Successful and failed student login by email, username, and roll number.
- Unknown identifier remains visible only in the authorized unresolved stream.
- Blocked, inactive, unverified, pending-payment, and pending-confirmation outcomes.
- 2FA success, failure, lockout, expiry, and replay resistance.
- Logout, password reset, forced password change, and session revocation.
- IP/account throttling works across concurrent attempts.

### Tenant and authorization

- Every tenant query uses direct `institution_id` scope.
- Cross-tenant IDs, emails, request IDs, and event IDs return no data.
- Admin, staff, student, login, system, and export permissions are independently enforced.
- Finance users cannot read unrelated student/security/admin history.
- Deleted/renamed users do not erase or reassign historical identity.

### Event integrity

- Critical domain change and event commit or roll back together.
- Audit failure behavior matches the operation's criticality.
- Duplicate HTTP submissions create one domain change and one canonical event.
- Event rows cannot be updated or deleted by application roles.
- Redaction tests reject secrets and sensitive payload fields.
- Request IDs correlate related events without exposing session IDs.

### UI and performance

- All Activity merges audit and authentication events without bypassing individual domain permissions.
- The four classified views continue to classify actors correctly.
- Login History segmentation and all filters are server-enforced.
- Pagination remains stable while new events arrive.
- Empty/error states are truthful.
- Keyboard, focus, screen-reader tab semantics, and responsive layouts pass.
- Large-volume query plans use intended indexes and avoid full scans.
- Export is bounded, redacted, permission-controlled, and itself audited.

## 14. Completion Gate

Audit logging work is not complete until:

- Authentication history is complete and truthful.
- Throttling consumes the same failed-attempt evidence.
- Admin, staff/user, student, system, and login events are correctly classified.
- Every event is directly tenant-scoped.
- Critical state changes cannot commit without required audit evidence.
- Legacy overlap is removed after verified migration.
- Sensitive data is minimized, masked, retained, and exported under policy.
- Granular RBAC and the mandatory verification matrix pass.
- Fresh install and upgraded install produce the same canonical schema.
- Documentation, migrations, tests, and operational runbooks are updated together.
