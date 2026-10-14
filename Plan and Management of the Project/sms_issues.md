# ScholarAIMS SMS and WhatsApp: Issue Register and Mandatory Delivery Standard

> **SYSTEM INSTRUCTION - MANDATORY FOR ALL FUTURE MESSAGING WORK**
>
> Before adding or changing an SMS/WhatsApp sender, template, notification,
> queue producer, worker, scheduled task, gateway, callback, report, or database
> field, read this document and trace the complete delivery lifecycle. All
> application SMS and WhatsApp messages must enter through the centralized
> messaging service. Feature code must not write `sms_queue`, call Twilio,
> call SMS Gate App, or trigger queue processing directly. A feature is not
> complete when a provider accepts a message; its final delivered/failed state,
> tenant scope, retry behavior, consent, audit trail, and tests are required.

---

## 1. Purpose and Audit Boundary

This is the canonical issue register and engineering standard for ScholarAIMS
SMS and WhatsApp delivery. It applies to:

- Twilio SMS and Twilio WhatsApp.
- SMS Gate App Cloud and Local gateways.
- Attendance, absence, fee, announcement, custom, and future message flows.
- Queue producers, workers, browser triggers, CLI/cron, provider callbacks,
  reports, dashboards, settings, credentials, retries, and retention.
- Customer portal installations only. The independent `license_server/` is not
  part of this messaging queue.

The audit was performed against the active development working tree on
2026-10-03. The tree contains uncommitted work and must not be described as a
clean release or as HEAD. No live credential belongs in this document.

### Status vocabulary

| Status | Meaning |
| :--- | :--- |
| `OPEN` | Confirmed defect requiring implementation. |
| `IN_PROGRESS` | Remediation has started but is not fully verified. |
| `VERIFY` | Implemented locally; broader or production proof remains. |
| `RESOLVED` | Implemented and verified by named tests. |
| `BLOCKED` | Requires an external provider or deployment action. |

### Severity vocabulary

| Severity | Meaning |
| :--- | :--- |
| `P0` | Duplicate/lost messages, false delivery, credential or tenant risk. |
| `P1` | Major reliability, authorization, policy, or cost-control defect. |
| `P2` | Reporting, observability, validation, or operational weakness. |
| `P3` | Maintainability or lower-impact inconsistency. |

---

## 2. Executive Root-Cause Summary

The original implementation was a database list plus a browser/CLI batch sender,
not a durable transactional outbox. It has now been replaced by a centralized,
tenant-safe transactional outbox with atomic claims, leases, stable idempotency,
bounded retries, provider reconciliation, consent/suppression, cost controls,
redaction/retention, and an autonomous worker with a real heartbeat. The original
failure modes were:

1. Two workers may select and send the same pending row.
2. A provider-accepted message is immediately labeled `sent`, even if it later
   bounces or is never delivered.
3. A crash after provider acceptance but before the database update can resend
   the same message.
4. Delivery depends partly on a logged-in browser; the CLI runner processes only
   one explicitly supplied institution and no all-tenant scheduler is packaged.

Queue policy is centralized through `MessagingQueueService`; production feature
code no longer writes or deletes queue evidence directly, custom compose only
enqueues, and email is rejected from this transport. SMS Gate App uses the official
public cloud at `https://api.sms-gate.app`; private-LAN mode is an explicit,
off-by-default compatibility option and is not used by the normal cloud flow.

Historical rows marked `sent` still prove only that an old API call returned
success, not final delivery. Migration `m136` labels these rows as legacy and
adds lifecycle indexes; they must not be presented as newly verified delivery.

> **Historical-field note:** Within each issue below, **Current behavior** and
> **Root cause** preserve the condition found during the audit. The heading status
> and Section 4.7 record the remediated state and current verification evidence.

---

## 3. Required Target Flow

Every SMS or WhatsApp message must follow this path:

```text
Business transaction
  -> Central MessagingService policy and validation
  -> Queue row written in the same DB transaction (transactional outbox)
  -> Commit
  -> Scheduled all-tenant worker
  -> Atomic claim with worker token and expiring lease
  -> Gateway adapter (Twilio or SMS Gate App)
  -> provider_accepted + provider message ID
  -> Signed provider callback/poll reconciliation
  -> delivered | failed | retry | dead_letter | uncertain | canceled
  -> Redacted audit/reporting and bounded retention
```

Required boundaries:

- Controllers authenticate, authorize, validate CSRF, and delegate.
- Business services call one centralized enqueue API; they never insert queue rows.
- The central service enforces tenant, module, event toggle, mode, consent,
  recipient ownership, phone normalization, length/cost limits, idempotency, and
  transaction participation.
- Provider adapters only translate normalized requests and responses. They never
  update business data or decide retry policy.
- Workers claim jobs atomically and remain safe under overlap, timeout, and crash.
- Reports distinguish queued, processing, provider accepted, delivered, failed,
  retry, uncertain, dead-letter, and canceled states.

---

## 4. Confirmed Issue Register

### 4.1 Queue correctness and delivery lifecycle

#### SMS-001 - Pending rows are selected without an atomic claim (`P0`, `RESOLVED`)

- **File / function:** `includes/SmsService.php` - `processSmsQueue()`.
- **Current behavior:** Workers `SELECT` the same pending rows and send before any
  ownership update.
- **Root cause:** No processing state, worker token, lease, or compare-and-set claim.
- **Required fix:** Atomically claim due rows per tenant with a unique worker token,
  process only claimed rows, and recover expired leases.
- **Progress (2026-10-03):** Migration `m136_sms_delivery_lifecycle` and
  `SmsService::processSmsQueue()` now use tokenized atomic claims, two-minute leases,
  tenant-scoped compare-and-set transitions, expired-lease recovery, and an indexed
  due-work query. Overlap and both pre/post-dispatch crash paths are regression-tested.

#### SMS-002 - Provider acceptance is falsely recorded as sent (`P0`, `RESOLVED`)

- **Files:** `includes/SmsService.php`, `includes/sms_helper.php`.
- **Current behavior:** HTTP/API success becomes `status='sent'` immediately.
- **Root cause:** Queue state conflates provider acceptance with final delivery.
- **Required fix:** Store `provider_accepted`, provider message ID, and timestamps;
  reach `delivered` only through an authenticated callback or reconciliation.
- **Progress (2026-10-03):** New worker deliveries now enter `provider_accepted`,
  preserving provider/message IDs and acceptance time. The autonomous worker polls
  SMS Gate Cloud and Twilio for idempotent final-state reconciliation.

#### SMS-003 - Crash after provider acceptance can duplicate a message (`P0`, `RESOLVED`)

- **File / function:** `SmsService::processSmsQueue()`.
- **Current behavior:** Provider call occurs before a durable accepted-state update.
- **Root cause:** No idempotency key or uncertain-state recovery protocol.
- **Required fix:** Give each logical message a stable idempotency key; persist
  attempt/claim state; mark ambiguous crashes `uncertain` and reconcile rather
  than automatically resend.
- **Progress (2026-10-03):** Queue rows now support UUID/idempotency, claims,
  delivery-start time, and `uncertain`; expired claims after delivery starts are
  quarantined instead of resent and reconciled instead of blind-resending.

#### SMS-004 - Failed messages have no automatic bounded retry (`P1`, `RESOLVED`)

- **Files:** `SmsService::processSmsQueue()`, `retryFailedMessages()`.
- **Current behavior:** First failure becomes terminal until a user manually retries.
- **Root cause:** No retry classification, next-attempt time, exponential backoff,
  maximum attempts, or dead-letter state.
- **Required fix:** Classify transient/permanent errors, schedule bounded jittered
  retries, and dead-letter exhausted/permanent failures.
- **Progress (2026-10-03):** Provider adapters now classify retryability and the
  worker applies bounded exponential retry through five attempts, then dead-letters.
  Provider HTTP/auth/rate-limit/server/malformed/ambiguous classes are covered.

#### SMS-005 - Manual retry destroys attempt history (`P1`, `RESOLVED`)

- **File / function:** `SmsService::retryFailedMessages()`.
- **Current behavior:** Retry sets `attempts=0`.
- **Root cause:** Attempts are treated as UI state instead of immutable operations.
- **Required fix:** Preserve cumulative attempts and append attempt events.

#### SMS-006 - Cancellation is encoded as a failed string (`P2`, `RESOLVED`)

- **File / function:** `SmsService::cancelPendingMessages()`.
- **Current behavior:** A canceled job becomes `failed` with an error prefix.
- **Root cause:** Queue enum has no `canceled` state.
- **Required fix:** Add typed canceled state and cancellation actor/time/reason.

#### SMS-007 - Provider message IDs are discarded (`P1`, `RESOLVED`)

- **Files:** `includes/sms_helper.php`, `includes/SmsService.php`.
- **Current behavior:** Gateway responses are reduced to sent/failed.
- **Root cause:** Queue schema has no provider identity fields.
- **Required fix:** Persist gateway, provider message ID, safe response code, and
  provider timestamps for callback matching and support investigation.
- **Progress (2026-10-03):** Twilio and SMS Gate adapters return provider IDs and
  the worker persists gateway, provider ID, and acceptance time.

#### SMS-008 - No scheduling, priority, quiet hours, or daily quota (`P1`, `RESOLVED`)

- **File:** `sms_queue` schema and worker query.
- **Current behavior:** All pending rows are immediately eligible and ordered only
  by creation time.
- **Root cause:** Missing policy fields and centralized dispatch rules.
- **Required fix:** Add `scheduled_at`/`next_attempt_at`, bounded priority, tenant
  timezone quiet hours, and per-tenant/provider quotas.
- **Capacity verification (2026-10-12):** Attendance check-in, check-out, finance,
  announcements, and all other SMS sources share one tenant quota. The safe default
  is 10,000 segments/day (still administrator-configurable), replacing the legacy
  500-segment default that could not cover normal attendance volume.

#### SMS-009 - Worker query lacks the required composite index (`P2`, `RESOLVED`)

- **Evidence:** Live indexes are `status`, `institution_id`, and `(status, source)`.
- **Root cause:** No index matching tenant, due state, schedule, and stable ordering.
- **Required fix:** Add a composite claim index such as
  `(institution_id, status, next_attempt_at, scheduled_at, id)`.
- **Verification (2026-10-03):** `m136_sms_delivery_lifecycle` and fresh-install
  schema add `idx_sms_queue_claim_due`; the isolated migration test passes twice.

#### SMS-010 - Database errors are frequently ignored (`P0`, `RESOLVED`)

- **File / function:** `SmsService::processSmsQueue()` and direct producers.
- **Current behavior:** Several prepare/execute/update failures do not fail the
  operation; a provider-accepted row can remain pending.
- **Root cause:** Return values and affected-row preconditions are not enforced.
- **Required fix:** Fail closed, log redacted diagnostics, require expected state
  transitions, and mark post-provider ambiguity as `uncertain`.

#### SMS-011 - Batch result reports success when every message fails (`P1`, `RESOLVED`)

- **File / function:** `SmsService::processSmsQueue()` return value.
- **Current behavior:** `success=true` is returned after a processed batch even if
  `processed=0` and every provider call failed.
- **Root cause:** Request execution success is confused with delivery outcome.
- **Required fix:** Return typed batch results with claimed/accepted/retry/failed
  counts and an honest aggregate outcome.
- **Progress (2026-10-03):** Batch success is now false when any claimed delivery
  fails; accepted, retry, failed, dead-letter, and uncertain counts remain explicit.

### 4.2 Policy bypasses and lost-message paths

#### SMS-012 - Worker sends while global messaging is disabled (`P0`, `RESOLVED`)

- **File / function:** `SmsService::processSmsQueue()`.
- **Current behavior:** Existing pending rows are dispatched without enforcing
  `enable_sms`; browser behavior depends separately on `auto_send_sms`.
- **Root cause:** System messaging policy is not checked centrally at claim time.
- **Required fix:** Fail closed before claim and expose a typed `blocked` reason.
- **Verification (2026-10-03):** Worker fails closed before claiming when
  `enable_sms` is false; existing worker regressions and the new policy test pass.

#### SMS-013 - Attendance event toggles are not enforced (`P1`, `RESOLVED`)

- **File:** `includes/AttendanceService.php`.
- **Current behavior:** Check-in/check-out/absence producers do not consistently
  enforce global and per-event SMS toggles before queueing.
- **Root cause:** Direct queue writes and duplicated policy.
- **Required fix:** Route through central enqueue with an event/template key that
  enforces `enable_sms`, event toggle, and active channel.
- **Progress (2026-10-03):** Attendance now uses `MessagingQueueService` with typed
  check-in/check-out/absence events, stable business identity, transaction coupling,
  and cancellation evidence. Attendance lifecycle verification passes.

#### SMS-014 - Disabled announcement template can still send (`P1`, `RESOLVED`)

- **File:** `includes/AnnouncementService.php`.
- **Current behavior:** A disabled/empty template may fall back to default content.
- **Root cause:** Template fallback and feature enablement are conflated.
- **Required fix:** Enforce `enable_sms_announcement` before rendering any fallback.
- **Verification (2026-10-03):** Announcement broadcast now exits before recipient
  enumeration when global or announcement messaging is disabled; central policy
  independently enforces the event toggle.

#### SMS-015 - Business update and queue insert are not one transaction (`P0`, `RESOLVED`)

- **Files:** attendance, fees, announcements, and other queue producers.
- **Current behavior:** Business state may commit while queue insertion fails.
- **Root cause:** Queue writes are separate best-effort operations.
- **Required fix:** Central enqueue must participate in the caller transaction;
  rollback when a required notification cannot be recorded.

#### SMS-016 - Feature code writes `sms_queue` directly (`P1`, `RESOLVED`)

- **Files:** `AttendanceService.php`, `AnnouncementService.php`,
  `FeeInvoiceService.php`, `SmsService::sendCustomMessage()`, and legacy callers.
- **Current behavior:** Producers choose fields/status/mode themselves.
- **Root cause:** No mandatory centralized enqueue contract.
- **Required fix:** Replace all direct inserts with one policy-aware API and add a
  static audit test that forbids writes outside the messaging domain service.
- **Verification (2026-10-03):** Attendance, fee invoice, announcement, custom
  messaging, and the legacy `enqueueSMS()` wrapper delegate to
  `MessagingQueueService`. `tests/test_sms_worker_operations.php` scans production
  PHP and rejects direct queue inserts outside that service.

#### SMS-017 - Email records are inserted into the SMS queue (`P1`, `RESOLVED`)

- **File / function:** `SmsService::sendCustomMessage()`.
- **Current behavior:** Custom email delivery is duplicated into `sms_queue` with
  `messaging_mode='email'`; the live database contains such a failed row.
- **Root cause:** A communication timeline was implemented by mixing transports.
- **Required fix:** Remove email from `sms_queue`; build unified reporting as a
  read model over canonical mail and messaging delivery records.
- **Progress (2026-10-03):** Custom email no longer inserts an SMS queue log, the
  worker excludes email rows, central enqueue rejects email, and reports read each
  channel from its canonical delivery records.

#### SMS-018 - Custom compose triggers immediate processing (`P1`, `RESOLVED`)

- **File:** `student_management/assets/js/app_messenger.js`.
- **Current behavior:** After queueing, the browser calls the SMS worker regardless
  of the tenant's automatic-send policy.
- **Root cause:** UI owns delivery orchestration.
- **Required fix:** UI only enqueues; the scheduled worker owns dispatch.
- **Verification (2026-10-03):** `app_messenger.js` no longer invokes the queue
  worker after a successful enqueue; JavaScript syntax check passes.

#### SMS-019 - Test Message mutates a real queue row (`P0`, `RESOLVED`)

- **File / function:** `SmsService::runLiveTest()`.
- **Current behavior:** The test path uses the newest queue item and can send its
  real recipient/content or alter its state.
- **Root cause:** Diagnostics reuse production work instead of an isolated payload.
- **Required fix:** Require an explicit test recipient/message, create an isolated
  test record, and never select or mutate business queue rows.
- **Verification (2026-10-03):** `runLiveTest()` now requires an explicit recipient,
  uses fixed diagnostic content, never queries/mutates queue rows, honors global
  enablement, and reports provider acceptance honestly.

#### SMS-020 - Announcement bulk queue reports partial work as success (`P1`, `RESOLVED`)

- **File:** `includes/AnnouncementService.php`.
- **Current behavior:** Insert results are not consistently checked; no transaction
  protects a bulk batch.
- **Root cause:** Best-effort per-recipient inserts without a bulk result model.
- **Required fix:** Validate/dedupe first, transactionally enqueue, and report exact
  inserted/skipped/failed counts.

#### SMS-021 - Bulk recipients are not deduplicated (`P1`, `RESOLVED`)

- **File:** `includes/AnnouncementService.php`.
- **Current behavior:** Shared/duplicate phone numbers can receive repeated messages.
- **Root cause:** No normalized-recipient uniqueness or idempotency key.
- **Required fix:** Dedupe normalized recipients per logical campaign and enforce a
  database idempotency constraint.
- **Progress (2026-10-03):** Announcement recipients use a normalized
  tenant/channel/recipient/business idempotency key backed by a unique database key.
  Bulk enqueue is transactional and reports inserted/skipped/failed outcomes.

### 4.3 Worker operation and observability

#### SMS-022 - Browser activity is part of queue execution (`P1`, `RESOLVED`)

- **Files:** `app_sms_worker.js`, `app_footer.php`, `app_messenger.js`.
- **Current behavior:** A logged-in page periodically invokes the worker.
- **Root cause:** No packaged, installation-managed all-tenant scheduler.
- **Required fix:** Use browser refresh only for status. Install a CLI scheduler
  during GUI setup and verify it through a real worker heartbeat.
- **Verification (2026-10-03):** The footer and monitoring page no longer load or
  invoke a browser worker, the obsolete asset was removed, the web endpoint is
  fail-closed, and `tests/test_sms_worker_operations.php` enforces this boundary.

#### SMS-023 - CLI worker requires one explicit institution (`P1`, `RESOLVED`)

- **File:** `student_management/sms_worker.php`.
- **Current behavior:** CLI exits unless `--institution=<id>` is supplied.
- **Root cause:** No safe tenant enumeration/round-robin worker command.
- **Required fix:** Add an all-approved-tenant scheduler with bounded fair batches,
  singleton protection, and per-tenant isolation.
- **Verification (2026-10-03):** `tools/run_sms_queue_worker.php` enumerates due
  approved tenants oldest-first, bounds each tenant batch, and uses a MySQL
  singleton lock. The worker ran against an empty queue without sending messages.

#### SMS-024 - No worker heartbeat (`P1`, `RESOLVED`)

- **File:** `includes/DashboardService.php`.
- **Current behavior:** Worker health is inferred from `MAX(processed_at)`.
- **Root cause:** Queue records are used as a process-health signal.
- **Required fix:** Persist heartbeat, runner identity/version, started/finished time,
  last error, and lease. An idle healthy worker must remain healthy.
- **Verification (2026-10-03):** `sms_worker_heartbeats` and `SmsService` record
  running/idle/error lifecycle, timestamps, safe errors, and processed totals.
  Policy tests verify lock exclusion plus running and idle heartbeat health.

#### SMS-025 - Dashboard health is misleading (`P2`, `RESOLVED`)

- **File / function:** `DashboardService::getLiveDashboardUpdates()`.
- **Current behavior:** Recent manual processing looks healthy; an idle scheduled
  worker looks inactive; `sent` means provider acceptance at best.
- **Root cause:** Inferred heartbeat and false delivery semantics.
- **Required fix:** Read worker heartbeat and typed delivery states.
- **Verification (2026-10-03):** `DashboardService` reads `workerHealth()` and
  counts pending/retry/processing, terminal failures, and only final delivered
  rows separately instead of inferring health from queue activity.

#### SMS-026 - Browser and CLI apply different rate behavior (`P1`, `RESOLVED`)

- **Files:** `app_sms_worker.js`, `sms_worker.php`, `SmsService.php`.
- **Current behavior:** `sms_batch_delay` controls browser calls, not provider pacing
  inside the CLI worker.
- **Root cause:** Rate policy lives in UI JavaScript.
- **Required fix:** Enforce gateway/tenant rate limits server-side for every runner.

#### SMS-027 - Kiosk calls a nonexistent worker action (`P1`, `RESOLVED`)

- **Files:** `assets/js/kiosk.js`, `sms_worker.php`.
- **Current behavior:** Kiosk posts `process_queue`; the worker accepts
  `process_sms_queue`.
- **Root cause:** Drift between frontend and endpoint contract.
- **Required fix:** Remove browser dispatch during scheduler migration; until then,
  use one named API constant and a regression test.
- **Verification (2026-10-03):** Kiosk dispatch controls and JavaScript calls were
  removed; JavaScript syntax and worker-operations tests pass.

#### SMS-028 - Broad attendance permission can drain all message sources (`P1`, `RESOLVED`)

- **Files:** `views/layout/app_footer.php`, `sms_worker.php`.
- **Current behavior:** A user with attendance permission can trigger the central
  worker without a source restriction.
- **Root cause:** Queue administration and attendance operation share authorization.
- **Required fix:** Only the scheduler processes queues. Manual queue operations
  require dedicated `sms_monitoring` administration permission.
- **Verification (2026-10-03):** Web processing is disabled and monitoring access
  requires `sms_monitoring`; attendance permission cannot drain the queue.

#### SMS-029 - No queue retention policy (`P2`, `RESOLVED`)

- **Current behavior:** Phone numbers, full message bodies, and errors are retained
  indefinitely; manual cleanup can destroy audit history.
- **Root cause:** No event archive/redaction or scheduled retention.
- **Required fix:** Define retention by state, retain minimal audit metadata, redact
  sensitive content after the policy window, and test cleanup.

### 4.4 Gateway and security defects

#### SMS-030 - SMS Gate endpoint is administrator-controlled SSRF input (`P0`, `RESOLVED`)

- **Files:** messaging settings and `includes/sms_helper.php`.
- **Current behavior:** Stored host/IP values are used for outbound server requests.
- **Root cause:** No destination policy or resolved-address validation.
- **Required fix:** Cloud endpoint must be allowlisted HTTPS. Local mode must require
  an explicitly enabled private-network policy, reject loopback/link-local/metadata
  destinations, validate DNS resolution, and prevent redirect escapes.

#### SMS-031 - Local SMS Gate permits cleartext credentials (`P0`, `RESOLVED`)

- **File:** `includes/sms_helper.php`.
- **Current behavior:** Local requests can use HTTP Basic authentication.
- **Root cause:** TLS is not required or pinned for credential-bearing transport.
- **Required fix:** Require HTTPS with certificate verification, or a separately
  documented trusted-LAN design using a scoped device token and no reusable password.

#### SMS-032 - Raw provider errors are stored/displayed (`P1`, `RESOLVED`)

- **File:** `includes/sms_helper.php` and queue error paths.
- **Current behavior:** SMS Gate raw response text can become `error_message`.
- **Root cause:** No provider error normalization/redaction boundary.
- **Required fix:** Map to safe internal codes, cap lengths, redact secrets/URLs,
  and keep detailed diagnostics only in protected structured logs.
- **Progress (2026-10-03):** Raw SMS Gate bodies are no longer embedded in queue
  errors; safe bounded messages/codes are stored and static/runtime redaction tests pass.

#### SMS-033 - cURL and JSON failures are incompletely handled (`P1`, `RESOLVED`)

- **File:** `includes/sms_helper.php`.
- **Current behavior:** Initialization, JSON encoding/decoding, response schema, and
  some transport failures are not represented consistently.
- **Root cause:** Provider helpers return loose arrays without a typed contract.
- **Required fix:** Introduce adapters returning a typed result with category,
  retryability, provider ID, safe code, and safe message.
- **Progress (2026-10-03):** Existing helpers now return typed acceptance/failure,
  safe code, retryability, and provider ID; cURL init and JSON encoding are handled.
  Provider transport remains confined to the messaging adapter boundary.

#### SMS-034 - Gateway entitlement loss silently stalls work (`P1`, `RESOLVED`)

- **Files:** `AddonLicenseService.php`, `SmsService::processSmsQueue()`.
- **Current behavior:** SMS Gate processing stops when entitlement cannot be verified,
  while queued rows remain generic pending.
- **Root cause:** Licensing availability is not modeled as a queue block state.
- **Required fix:** Preserve last valid entitlement/grace policy and mark affected
  work `blocked` with an operational reason; do not misreport worker success.

#### SMS-035 - Add-on entitlement cache is installation-global (`P1`, `RESOLVED`)

- **File:** `includes/AddonLicenseService.php`.
- **Current behavior:** One cache file represents one institution on a multi-tenant
  installation.
- **Root cause:** Cache identity does not include tenant.
- **Required fix:** Store separately keyed, encrypted, tenant-scoped entitlements
  with expiry and integrity checks.

#### SMS-036 - Credential access uses broad settings permission (`P1`, `RESOLVED`)

- **Files:** institution profile controller/service and SMS settings modal.
- **Current behavior:** Gateway configuration/test operations are tied to broad
  institution-profile access.
- **Root cause:** No separate transport-secret capability.
- **Required fix:** Restrict gateway credentials and live tests to installation
  owner/super-admin capability; tenant admins manage only templates/policy where
  appropriate. Never redisplay saved secrets.

#### SMS-037 - Settings backend trusts browser number constraints (`P1`, `RESOLVED`)

- **File:** `InstitutionService::updateSmsSettings()`.
- **Current behavior:** Batch size/delay constraints mainly exist as HTML attributes.
- **Root cause:** Missing server-side range validation.
- **Required fix:** Validate and clamp supported integer ranges server-side.

### 4.5 Recipient safety, consent, and cost controls

#### SMS-038 - Phone normalization is inconsistent (`P0`, `RESOLVED`)

- **Files:** `AttendanceService.php`, `SmsService.php`, `sms_helper.php`, producers.
- **Current behavior:** Different paths store/send local, country-code, and E.164
  forms; Twilio conversion can turn `0300...` into invalid `+300...`.
- **Root cause:** No centralized country-aware phone value object.
- **Required fix:** Normalize once to validated E.164 using institution country,
  retain a masked display form, and reject ambiguity.
- **Progress (2026-10-03):** All migrated producers normalize through
  `MessagingQueueService`; the tenant calling-code policy covers local,
  international, invalid, and non-Pakistani tenant forms in tests.

#### SMS-039 - Custom mode is not allowlisted server-side (`P1`, `RESOLVED`)

- **File / function:** `SmsService::sendCustomMessage()`.
- **Current behavior:** Posted `mode` is trusted.
- **Root cause:** UI options are treated as security validation.
- **Required fix:** Allowlist `sms` and `whatsapp`; route email to the email service
  before this method and reject unknown values.
- **Verification (2026-10-03):** Custom controller path allowlists known modes;
  central messaging queue accepts only SMS/WhatsApp, and email remains on MailService.

#### SMS-040 - Custom recipient validation is too weak (`P1`, `RESOLVED`)

- **File / function:** `SmsService::sendCustomMessage()`.
- **Current behavior:** Characters are stripped but E.164 length/validity is not
  enforced; a foreign `student_id` may still be stored if lookup fails.
- **Root cause:** Partial sanitation instead of validation and ownership enforcement.
- **Required fix:** Validate normalized recipient and require any student ID to
  resolve within the current tenant before enqueue.
- **Verification (2026-10-03):** Central policy validates E.164-length recipients
  and fails closed for unknown/cross-tenant student IDs; focused policy test passes.

#### SMS-041 - Message length/cost is unbounded (`P1`, `RESOLVED`)

- **Files:** custom compose, templates, announcements, queue service.
- **Current behavior:** Very large messages can create many billable SMS segments.
- **Root cause:** Character counter is informational only.
- **Required fix:** Enforce server-side channel limits, calculate GSM-7/UCS-2
  segments, show cost/segment count, and cap per-message/per-campaign segments.
- **Progress (2026-10-03):** Central enqueue enforces a 1600-character server cap.
  GSM-7/UCS-2 segmentation, per-message segment caps, and daily tenant quotas are
  enforced and regression-tested.

#### SMS-042 - No recipient consent or opt-out model (`P0`, `RESOLVED`)

- **Current behavior:** Feature toggles exist, but no recipient/channel consent,
  STOP/suppression, legal basis, or emergency exception model was found.
- **Root cause:** Configuration opt-out was mistaken for recipient consent.
- **Required fix:** Add tenant-scoped consent/suppression records, enforce them at
  enqueue and send time, and audit actor/source/change history.

#### SMS-043 - No idempotency for business events (`P0`, `RESOLVED`)

- **Current behavior:** Repeated requests or retries can enqueue the same logical
  attendance, invoice, or announcement message multiple times.
- **Root cause:** Queue has no business type/ID/template version/idempotency key.
- **Required fix:** Generate a stable per-event recipient/channel key and enforce a
  tenant-scoped unique constraint.
- **Progress (2026-10-03):** Central enqueue generates stable SHA-256 idempotency
  keys and `m136` enforces tenant uniqueness. Attendance, invoice, and announcement
  producers supply business identity; focused duplicate test passes.

### 4.6 Reporting and data-model defects

#### SMS-044 - SMS report silently ignores its email filter (`P2`, `RESOLVED`)

- **Files:** `student_management/sms_report.php`, `SmsService::getSmsReportData()`.
- **Current behavior:** Controller passes an eighth email argument to a seven-argument
  method; email is not filtered.
- **Root cause:** Cross-channel reporting was added without updating the contract.
- **Required fix:** Remove email from this SMS report and build a separate unified
  read model if a combined timeline is required.

#### SMS-045 - Report phone matching misses equivalent formats (`P2`, `RESOLVED`)

- **File / function:** `SmsService::getSmsReportData()`.
- **Current behavior:** Exact string matching cannot join local and E.164 variants.
- **Root cause:** Noncanonical phone storage.
- **Required fix:** Store/query canonical E.164 and migrate valid historical values.

#### SMS-046 - Attendance log receives non-attendance messages (`P1`, `RESOLVED`)

- **File / function:** `SmsService::processSmsQueue()`.
- **Current behavior:** Every successful queue item is inserted into
  `global_attendance_sms_logs`.
- **Root cause:** A channel delivery log was attached to an attendance table.
- **Required fix:** Use canonical delivery events; attendance reporting references
  event/business IDs instead of duplicating transport results.

#### SMS-047 - Attendance log enum rejects inferred values (`P1`, `RESOLVED`)

- **Files:** `install/schema.sql`, `SmsService::processSmsQueue()`.
- **Current behavior:** Schema allows checkin/checkout/absence, while worker writes
  `attendance` or `notification` inferred from message text.
- **Root cause:** Reporting semantics are guessed from rendered content.
- **Required fix:** Stop text inference, persist typed source/event keys, and retire
  the invalid duplicate insert.

#### SMS-048 - Queue source values are not governed (`P2`, `RESOLVED`)

- **Current behavior:** Arbitrary source filters are accepted and several producers
  fall back to `general`.
- **Root cause:** Source is a free string, not a controlled business type.
- **Required fix:** Use a validated source registry and explicit business identifiers.

#### SMS-049 - Queue has no demonstrated foreign keys (`P1`, `RESOLVED`)

- **Evidence:** Canonical schema defines IDs but no queue foreign keys were found.
- **Root cause:** Queue was treated as a disposable log.
- **Required fix:** Enforce institution ownership; use a nullable, tenant-validated
  recipient reference with deliberate deletion behavior.
- **Verification (2026-10-03):** `m136` refuses orphaned ownership, adds the queue
  institution foreign key, and central enqueue validates student tenant ownership.

#### SMS-050 - Settings reads load all encrypted secrets (`P2`, `RESOLVED`)

- **Files:** `SmsService::getInstitutionSettings()` and profile service queries.
- **Current behavior:** `SELECT *` hydrates credentials even when only policy fields
  are needed.
- **Root cause:** Settings and transport secrets share one broad record/read model.
- **Required fix:** Select minimum fields; decrypt only inside a provider adapter at
  dispatch time; expose only configured/not-configured flags to views.

#### SMS-051 - WhatsApp lacks its own compliant lifecycle (`P1`, `RESOLVED`)

- **Files:** Twilio helper and shared queue.
- **Current behavior:** WhatsApp is a body prefix and the same false-sent state; no
  template/content SID policy or delivery callbacks are modeled.
- **Root cause:** WhatsApp is treated as SMS formatting.
- **Required fix:** Keep the shared outbox but use a WhatsApp adapter with approved
  template/content identifiers, session-window rules, and callback states.

#### SMS-052 - Existing isolation test does not test SMS (`P1`, `RESOLVED`)

- **File:** `tests/test_messaging_queue_isolation.php`.
- **Current behavior:** The named messaging isolation test exercises email only.
- **Root cause:** Test name and coverage diverged.
- **Required fix:** Add real two-tenant SMS claim/process/retry/report tests.

#### SMS-053 - Unreadable encrypted credentials are reported as configured (`P1`, `RESOLVED`)

- **Files:** `includes/SmsService.php`, institution messaging settings UI.
- **Current behavior:** A non-empty encrypted password is labeled protected even when
  it cannot be authenticated/decrypted with the current application key; live tests
  then return the generic configuration-incomplete error.
- **Root cause:** Credential readiness checked ciphertext presence instead of safe
  decryptability. This can happen after an `APP_KEY` change or ciphertext corruption.
- **Required fix:** Check decryptability inside the messaging service without exposing
  plaintext, show an actionable re-entry state, and fail live tests with a safe code.
- **Verification (2026-10-03):** Credential health now distinguishes missing,
  decryptable, and unreadable secrets; the UI shows `Re-enter password`, live tests
  return `SMSGATE_SECRET_UNREADABLE`, and gateway security regression tests pass.

### 4.7 Final Resolution Evidence (2026-10-03)

The following evidence is authoritative for the resolved statuses above. Tests were
executed against the active development tree; no result is inferred from source-only
inspection unless explicitly described as a static boundary test.

| ID | Implemented result and verification |
| :--- | :--- |
| SMS-001 | Tokenized compare-and-set claims, leases, and singleton ownership; overlap and lease recovery pass in `test_messaging_queue_policy.php`. |
| SMS-002 | Dispatch records `provider_accepted`; only provider reconciliation records `delivered`; state mappings pass in `test_sms_provider_reconciliation.php`. |
| SMS-003 | Stable outbox UUID/idempotency plus pre-dispatch retry and post-dispatch `uncertain` quarantine pass in `test_messaging_queue_policy.php`. |
| SMS-004 | Retryability classification, bounded backoff, five-attempt exhaustion, and dead-letter handling pass gateway/lifecycle tests. |
| SMS-005 | Manual retry preserves cumulative attempts and appends evidence; `test_sms_queue_admin_lifecycle.php` passes. |
| SMS-006 | Cancellation is a typed terminal state with actor/time/reason and event evidence; admin and attendance lifecycle tests pass. |
| SMS-007 | Gateway, provider message ID, safe code, and provider timestamps are persisted and reconciliation-tested. |
| SMS-008 | Tenant timezone, quiet hours, due scheduling, bounded priority, segment quotas, and daily quotas pass dispatch/consent policy tests. |
| SMS-009 | Fresh and upgraded schemas contain the claim and priority due indexes; lifecycle and fresh-install tests pass. |
| SMS-010 | Checked state transitions fail closed; ambiguous post-provider failures remain `uncertain`; crash-path tests pass. |
| SMS-011 | Worker results expose claimed/accepted/retry/failed/dead-letter/uncertain counts and do not report failed batches as delivery success. |
| SMS-012 | Global messaging enablement is rechecked before claim/dispatch; disabled-policy tests pass. |
| SMS-013 | Attendance check-in, check-out, and absence use typed central events and enforce event toggles; attendance and policy tests pass. |
| SMS-014 | Disabled announcement messaging exits before rendering or recipient enumeration; announcement boundary tests pass. |
| SMS-015 | Required business operations and outbox writes share caller transactions; enqueue failures roll back instead of becoming best effort. |
| SMS-016 | All production inserts route through `MessagingQueueService`; the static worker-operations audit rejects direct inserts. |
| SMS-017 | Email is rejected from this outbox, legacy mixed rows are conservatively handled, and the isolation test proves channel separation. |
| SMS-018 | Browser compose only enqueues; no browser workflow invokes dispatch; JS syntax and static worker tests pass. |
| SMS-019 | Live test requires an explicit recipient and isolated diagnostic body, never reads/mutates business rows, and returns only safe metadata. |
| SMS-020 | Announcement recipients are validated/deduplicated before transactional enqueue and exact inserted/skipped/failed outcomes are returned. |
| SMS-021 | Normalized recipient plus business idempotency prevents duplicate campaign recipients; queue-policy and announcement tests pass. |
| SMS-022 | Browser worker code is removed and the web processing endpoint is fail-closed; worker-operations audit passes. |
| SMS-023 | `tools/run_sms_queue_worker.php` enumerates due approved tenants fairly with bounded per-tenant batches and singleton ownership. |
| SMS-024 | `sms_worker_heartbeats` records running/idle/error lifecycle and processed totals; live and test heartbeat checks pass. |
| SMS-025 | Dashboards and settings read centralized queue/worker health, distinguish final delivery, and alert on stale backlog. |
| SMS-026 | Pacing is enforced server-side from bounded tenant batch settings for every runner; gateway security test passes. |
| SMS-027 | Kiosk/browser dispatch calls were removed; queue execution belongs only to the scheduler. |
| SMS-028 | Web dispatch is disabled and administrative lifecycle operations require `sms_monitoring`; attendance cannot drain the queue. |
| SMS-029 | Scheduled retention redacts recipient/body/error content while preserving minimal event evidence; lifecycle test passes. |
| SMS-030 | SMS Gate Cloud is fixed to `https://api.sms-gate.app`; redirects and unsafe custom destinations fail closed; SSRF cases pass. |
| SMS-031 | Cloud uses HTTPS verification; local HTTP requires explicit trusted private-LAN opt-in and rejects loopback/link-local/public targets. |
| SMS-032 | Provider bodies/exceptions are normalized to bounded safe codes/messages and are absent from live-test/API results; security test passes. |
| SMS-033 | Provider adapters handle cURL init, encoding, malformed schema, HTTP classes, retryability, IDs, and ambiguous transport failures. |
| SMS-034 | Entitlement loss moves affected work to typed `blocked` state with a safe operational reason instead of silently stalling. |
| SMS-035 | Add-on entitlement cache is tenant-keyed, encrypted, integrity-protected, and expiry-aware. |
| SMS-036 | Gateway secrets/live tests require installation-owner or super-admin authority; saved credentials are never redisplayed. |
| SMS-037 | Batch size, delay, trusted-LAN option, quotas, country code, timezone, and quiet-hour values are validated server-side. |
| SMS-038 | All producers use centralized country-aware E.164 normalization; local/international/invalid/cross-tenant cases pass. |
| SMS-039 | Only `sms` and `whatsapp` are accepted server-side; unknown modes and email fail closed. |
| SMS-040 | Custom recipients require valid E.164 and any person/student reference must belong to the active tenant. |
| SMS-041 | GSM-7/UCS-2 segments, per-message caps, 1600-character ceiling, and daily tenant quota are server-enforced and tested. |
| SMS-042 | Tenant-scoped consent and suppression records are enforced at enqueue and again at dispatch, with auditable changes. |
| SMS-043 | Stable per-event idempotency is database-enforced for attendance, fee, announcement, and custom compose retries. |
| SMS-044 | The ignored email filter was removed from the SMS report contract; email remains in its canonical email reporting path. |
| SMS-045 | Queue/report recipient identity uses canonical E.164, so equivalent local and international forms resolve consistently. |
| SMS-046 | Transport outcomes are stored in canonical delivery events; non-attendance work is no longer copied to attendance logs. |
| SMS-047 | Message-text inference was removed; typed source/event keys replace invalid attendance enum guesses. |
| SMS-048 | Central enqueue validates the source/event registry and requires explicit business identity for production producers. |
| SMS-049 | Institution ownership has a foreign key and recipient references are tenant-validated with deliberate cancellation on deletion. |
| SMS-050 | Policy reads select only required fields; provider secrets are decrypted only at adapter dispatch and views receive configured flags. |
| SMS-051 | WhatsApp uses the shared durable lifecycle but requires an approved Twilio Content SID; free-form delivery fails closed and tests pass. |
| SMS-052 | Two-tenant SMS queue isolation now covers enqueue, claim, lifecycle administration, and reporting boundaries. |
| SMS-053 | Credential health checks decryptability without exposing plaintext; stale-key/corrupt ciphertext shows an actionable re-entry state and is regression-tested. |
| SMS-054 | SMS Monitor now shares Email Center's monitoring layout, exposes status/page-size/refresh controls, and removes bulk selection plus row deletion so delivery history stays immutable. |

---

## 5. Required Data Model

The canonical outbox must support at least:

- Tenant: `institution_id` (mandatory).
- Identity: opaque `message_uuid` and unique `idempotency_key`.
- Channel: `sms` or `whatsapp`; never `email`.
- Business context: `source`, `business_type`, `business_id`, `template_key`,
  `template_version`.
- Recipient: normalized E.164 phone, optional tenant-validated student/person ID.
- Lifecycle: `pending`, `processing`, `provider_accepted`, `delivered`, `retry`,
  `failed`, `dead_letter`, `uncertain`, `blocked`, `canceled`.
- Timing: created, scheduled, next attempt, claimed, lease expiry, accepted,
  delivered, failed, canceled, and updated timestamps.
- Provider: adapter/gateway, provider message ID, safe provider code.
- Attempts: cumulative attempt count and append-only attempt/event records.
- Claiming: worker token and lease expiry.
- Audit: creator, cancellation actor/reason, redacted error code/message.

The migration must preserve existing rows. Historical `sent` rows must not be
silently relabeled delivered; migrate them to `provider_accepted` or a clearly
documented legacy status.

---

## 6. Mandatory Security and Provider Rules

1. Credentials are encrypted with `APP_KEY`, never redisplayed, never returned by
   APIs, never included in HTML, and never logged in raw or encoded form.
2. Gateway changes and live tests require a dedicated high-privilege capability.
3. Every read/write/claim/callback lookup is tenant-scoped or resolves tenant from
   an unguessable provider mapping and then scopes the update.
4. Provider final state must come from either an authenticated callback or an
   authenticated polling reconciler. Both paths require strict state allowlists,
   replay/duplicate protection, and idempotent monotonic transitions.
5. The standard SMS Gate App integration is its official public cloud endpoint,
   `https://api.sms-gate.app`, authenticated with the app-issued username/password.
   Custom/local destinations follow explicit SSRF and TLS policy and remain disabled
   unless a super-admin deliberately enables trusted private-LAN compatibility.
6. Logs and UI expose safe error codes, masked recipients, and bounded text only.
7. Recipients are normalized and validated server-side. Consent/suppression is
   checked both at enqueue and before provider dispatch.
8. No browser page owns worker execution. GUI installation must configure or clearly
   verify the platform scheduler without requiring the customer to edit `.env`.

---

## 7. Mandatory Test Matrix

No SMS/WhatsApp change is complete without proportionate tests. Queue or provider
changes require all relevant cases below:

1. Two workers cannot claim/send the same row.
2. Expired lease recovery does not duplicate provider-accepted work.
3. Crash before provider call retries safely; crash after acceptance becomes
   uncertain and does not blind-resend.
4. Global disabled, channel disabled, event disabled, consent denied, entitlement
   blocked, and quiet-hour policies all fail closed.
5. Two tenants cannot read, claim, retry, cancel, report, or configure each other's
   records or credentials.
6. Attendance, fee, announcement, and custom events each create exactly one row per
   logical recipient/event under duplicate HTTP submission.
7. Twilio and SMS Gate adapters classify accepted, transient, permanent, timeout,
   malformed response, and authentication failures correctly.
8. Provider callback or polling reconciliation verifies authentication, unknown ID,
   out-of-order/unknown state, delivered, failed, canceled, and duplicate-event behavior.
9. Phone normalization covers Pakistani local/international forms, invalid values,
   and configured institution countries.
10. SMS segment calculation and caps cover GSM-7, Unicode, and long content.
11. Secrets and raw provider responses never appear in logs, queue UI, API responses,
   HTML, or test artifacts.
12. GUI installer/scheduler heartbeat works while no user is logged in.
13. Idle worker stays healthy; stalled worker and backlog age trigger truthful alerts.
14. Historical migration preserves rows without claiming legacy sent means delivered.
15. Static audit proves no direct queue inserts or provider calls exist outside the
   centralized messaging service/adapters.
16. Email never enters the SMS/WhatsApp outbox.

---

## 8. Remediation Plan

### Phase A - Stop duplicate, ghost, and false-success behavior (`P0`)

- Add lifecycle migration and matching fresh-install schema.
- Centralize enqueue policy and replace direct writes.
- Implement atomic claims, leases, idempotency, bounded retry, uncertain state,
  provider IDs, and honest results.
- Isolate live tests and enforce global/event toggles.

### Phase B - Make delivery autonomous and observable (`P1`)

- Add all-tenant scheduled worker, singleton/fairness controls, and heartbeat.
- Remove browser-triggered dispatch and fix dashboard health.
- Add Twilio status callback and SMS Gate reconciliation where supported.
- Add delivery event/attempt history and operational backlog alerts.

### Phase C - Harden security, recipients, and cost (`P1`)

- Add consent/suppression, E.164 normalization, segment limits, quotas, and quiet hours.
- Apply dedicated RBAC and safe credential lifecycle.
- Enforce SSRF/TLS policy for SMS Gate endpoints.

### Phase D - Correct reporting and retention (`P2`)

- Remove email from SMS queue and create a unified communication read model if needed.
- Retire invalid attendance delivery duplication.
- Migrate historical phone/status data conservatively.
- Add retention/redaction jobs and truthful channel reports.

---

## 9. Current Verification Baseline

Executed after remediation on 2026-10-03:

- **17 focused messaging suites passed:** dispatch policy, consent migration,
  consent/cost policy, queue policy, two-tenant isolation, gateway security,
  lifecycle migration, provider reconciliation, worker operations, admin lifecycle,
  fee queueing, staff communication settings, payroll/messaging hardening,
  attendance lifecycle, announcement tenant boundary, WhatsApp template policy,
  and isolated fresh-install schema.
- **Autonomous operation verified:** the packaged Windows scheduler task was installed,
  launched without a browser session, acquired singleton ownership, and produced a
  healthy running/idle heartbeat. The GUI reads this heartbeat and stale backlog age.
- **Schema verified twice:** upgrade migrations are idempotent and the canonical
  installer creates every queue, event, heartbeat, consent, suppression, quota,
  lifecycle, priority, and index field in a clean isolated database.
- **Static boundaries passed:** no production direct queue insert, direct queue
  deletion, browser dispatcher, or provider HTTP endpoint exists outside the approved
  messaging service/adapter boundary.
- **Broader audits passed:** PHP/JavaScript syntax, route security, modernization,
  backup/restore integrity, and production readiness completed with zero failures;
  production readiness reported 14 passes, 0 warnings, and 0 failures.

Production deployment must still install the packaged scheduler appropriate to the
host (Windows task or Linux cron/system service). This is an operational deployment
step, not an application defect; the GUI now makes missing/stale scheduling visible.

---

## 10. Definition of Done

The messaging goal is complete only when:

- All queue producers use the centralized API.
- Atomic claim, lease recovery, idempotency, retry/dead-letter, uncertain state,
  provider IDs, and final delivery updates are implemented.
- A scheduled all-tenant worker runs without browser activity and has a real heartbeat.
- Global/channel/event/consent/entitlement policies are enforced at enqueue and send.
- Twilio and SMS Gate adapters meet the security contract.
- Email is removed from the messaging outbox and reports use truthful states.
- The mandatory test matrix passes, fresh installation includes the schema, release
  packaging includes scheduler/runtime requirements, and this register is updated
  with evidence for every resolved item.

**Status: COMPLETE on the active development tree (2026-10-03).** All conditions
above are implemented and locally verified. Live carrier delivery remains dependent
on valid customer provider credentials, balance, sender registration, handset/network
availability, and deployment of the packaged scheduler.
