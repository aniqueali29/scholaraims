# ScholarAIMS Email System: Issue Register and Mandatory Delivery Standard

> **SYSTEM INSTRUCTION - MANDATORY FOR ALL FUTURE EMAIL WORK**
>
> Before adding or changing any email service, sender, template, notification, job,
> listener, queue worker, scheduled task, provider integration, or email-related
> database field, read this document and trace the complete delivery lifecycle.
> All application email must enter through the centralized mail service and obey
> the configured System Email Mode. Code must not call SMTP, `mail()`, queue
> storage, provider APIs, `send()`, `queue()`, `later()`, or equivalent delivery
> methods directly unless the exception is documented here, explicitly approved,
> tenant-scoped, and covered by tests. A feature is incomplete if it only renders
> a template or places a row in a queue; it must implement and test the complete
> path from business transaction to final delivery state.

---

## 1. Purpose and Authority

This is the canonical register for email defects, delivery risks, architectural
rules, and future implementation requirements in ScholarAIMS. It applies to:

- Templated and non-templated messages.
- Authentication, admissions, finance, staff, library, communication, and system mail.
- Immediate, queued, delayed, scheduled, simulated, retry, and bulk delivery.
- Controllers, domain services, helpers, jobs, listeners, cron tasks, queue workers,
  provider webhooks, and legacy/custom senders.
- SMTP and any future transactional email provider or API.
- The independently deployed `license_server/`, including license issuance and
  expiry-reminder email, is covered as a **separate service audit boundary**.
  It is centrally hosted at `https://scholaraims.pro/`, issues licenses to new
  institutions registering the licensed ScholarAIMS software, and is excluded
  from customer release packages. It must not depend on a customer portal's
  tenant context, System Email Mode, queue, database, or runtime configuration.
  License-server findings in this document require remediation inside that
  independent service using its own centralized mail policy and infrastructure.

This document records findings against the development working tree audited on
2026-10-01. That tree contained uncommitted work, so these findings describe the
audited working tree and must not be represented as the released baseline or HEAD.
No SMTP credential, authentication command, reset token, or private recipient data
may be copied into this document.

### Status vocabulary

| Status | Meaning |
| :--- | :--- |
| `OPEN` | Confirmed problem requiring remediation. |
| `PARTIAL` | The immediate defect is contained, but documented follow-up work remains. |
| `VERIFY` | Strong code/runtime evidence exists, but final production verification is required. |
| `BLOCKED` | Remediation depends on infrastructure, provider, or policy work. |
| `RESOLVED` | Fix is implemented and verified by named tests and operational evidence. |

### Severity vocabulary

| Severity | Meaning |
| :--- | :--- |
| `P0` | Credential exposure, false delivery, cross-tenant risk, or critical workflow failure. |
| `P1` | Major delay, lost/duplicate email, security weakness, or mode bypass. |
| `P2` | Incorrect reporting, poor observability, protocol weakness, or operational fragility. |
| `P3` | Maintainability, documentation, or lower-impact consistency problem. |

---

## 2. Executive Root-Cause Summary

The original delay chain combined an unsupervised worker, retries with no reliable
wake-up, System Email Mode bypasses, inconsistent clocks, false-success states,
secure-message cancellation, an unauthorized Brevo egress IP, and a custom SMTP
transport that leaked authentication commands. Those application defects are now
remediated and covered by the focused email test matrix. The portal worker is installed,
singleton, scheduled each minute, heartbeat-monitored, and uses typed queue/provider
states with bounded retry and crash ambiguity handling.

The independently hosted license service now owns a separate encrypted transactional
outbox, Brevo HTTPS adapter, worker, authenticated provider webhook, state display,
safe secret-reissue guard, and retention policy. It does not import customer-portal
email code, credentials, queue data, or System Email Mode.

Remaining work is deployment/provider verification rather than another application
flow rewrite:

1. Rotate the previously exposed customer-portal Brevo key (`EMAIL-001`).
2. Configure the portal webhook token, register the Brevo callback, observe a live
   lifecycle event, and reconcile the two existing `uncertain` payment messages
   (`EMAIL-028`).
3. Deploy license migration 13 and the new worker/webhook/configuration to
   `https://scholaraims.pro/`, rotate its separate provider key, purge old hosted logs,
   and capture a controlled `pending -> provider_accepted -> delivered` proof
   (`EMAIL-049` through `EMAIL-055`).

---

## 3. Confirmed Issue Register

### 3.1 Security, credentials, and tenant isolation

#### EMAIL-001 - SMTP credentials can be written to logs (`P0`, `PARTIAL`)

- **File / function:** `includes/SmtpClient.php` - `sendCommand()` and `send()` authentication flow.
- **Current behavior:** SMTP exceptions include the complete command. During
  `AUTH LOGIN`, those commands contain reversible Base64 credentials.
- **Evidence:** The audit found 49 email log rows and two queue error rows matching
  SMTP authentication-command errors; Apache error history also contained them.
- **Root cause:** Transport commands and secrets share the same exception/log path.
- **Required fix:** Never include authentication commands or secret-bearing payloads
  in exceptions. Redact centrally, rotate the Brevo SMTP key after redaction is
  deployed, and purge or redact historical database and server log values.
- **Verification:** Automated test must prove that username, password, Base64 forms,
  reset tokens, and provider keys never appear in logs or API responses.
- **Remediation progress (2026-10-01):** `SmtpClient` no longer includes commands or
  AUTH payloads in exceptions, and `MailLogger::safeErrorMessage()` redacts legacy
  secret-bearing errors before storage or display. Verified by
  `tests/test_email_transport_security.php`. On 2026-10-02, four remaining historical
  secret-bearing database errors were replaced with a redacted diagnostic; zero matching
  email-log rows, queue errors, or repository log files remain. SMTP-key rotation remains
  an external provider operation and is the only open requirement.

#### EMAIL-002 - SMTP disabled can be reported as successful delivery (`P0`, `RESOLVED`)

- **File / function:** `includes/SmtpClient.php` - `send()`; `includes/Mail/MailQueue.php` - `processPending()`.
- **Current behavior:** Disabled SMTP returns a successful result. The worker can
  mark the queue record `sent` without contacting a provider.
- **Root cause:** Configuration-disabled is treated as transport success.
- **Required fix:** Return a distinct `disabled` or `blocked` result and never
  transition a message to `sent` unless a provider accepts it.
- **Resolution (2026-10-01):** Disabled and log-only delivery now stop before queue
  rows are claimed, and the transport no longer returns false success for disabled
  SMTP. Verified by `tests/test_admission_email_delivery.php` and
  `tests/test_email_transport_security.php`.

#### EMAIL-003 - Global SMTP settings are writable through tenant administration (`P0`, `RESOLVED`)

- **File / function:** `includes/InstitutionService.php` - SMTP settings persistence;
  `student_management/institution_profile.php` - access boundary.
- **Current behavior:** A tenant-scoped portal super administrator can modify
  installation-wide SMTP configuration.
- **Root cause:** Global transport configuration is exposed through a tenant-level role.
- **Required fix:** Separate installation authority from tenant authority. Tenant
  branding/sender policy may be tenant-scoped, but provider credentials and worker
  configuration require a system-level permission.
- **Resolution (revised 2026-10-02):** ScholarAIMS is distributed as one licensed,
  GUI-installed portal per customer. The installer-created `super_admin` is therefore
  the installation owner and may manage installation-wide SMTP through the GUI.
  Ordinary tenant administrators remain denied. Credentials are encrypted with
  `APP_KEY`, never redisplayed, never written to `.env`, and never included in audit
  details. Managed hosts can set `MAIL_CONFIG_LOCKED=true` to enforce environment-only
  configuration. Verified by `tests/test_installation_email_settings.php` and
  `tests/test_admission_email_delivery.php`.

#### EMAIL-004 - `.env` mail updates are not safely persisted (`P0`, `RESOLVED`)

- **File / function:** `includes/InstitutionService.php` - SMTP settings persistence.
- **Current behavior:** Posted values are inserted into `.env` with regex replacement
  without atomic writes, file locking, newline rejection, or robust value quoting.
- **Root cause:** A configuration file is being used as mutable application storage.
- **Required fix:** Validate every value, reject control characters, store secrets
  outside the web root or in a protected secret store, and use an atomic locked update.
- **Resolution (revised 2026-10-02):** The unsafe portal `.env` mutation path remains
  removed. GUI-managed installations store validated settings in `app_settings` and
  encrypt `MAIL_PASS`; environment values remain backward-compatible fallbacks.
  `MAIL_CONFIG_LOCKED=true` makes environment configuration authoritative and read-only.

#### EMAIL-005 - Public authentication email flows are not tenant-scoped (`P1`, `RESOLVED`)

- **File / function:** `includes/AuthService.php` password reset/resend operations;
  `auth/verify_email.php`; mail wrapper methods passing `null` institution IDs.
- **Current behavior:** Some lookups and updates use email/token without an explicit
  `institution_id`, and corresponding logs can be tenantless.
- **Root cause:** Public authentication flows rely on globally unique email addresses
  or session context instead of resolving tenant context explicitly.
- **Required fix:** Resolve the institution before token lookup or account mutation,
  fail closed when ambiguous, and scope every read, write, queue row, and log row.
- **Resolution (2026-10-01):** Password-reset requests now resolve exactly one account,
  bind both user and institution IDs into reset state, and update by user, institution,
  and email. Ambiguous or unknown addresses have no reset target. Verification tokens
  resolve exactly one account and updates include institution ownership. All related
  mail wrappers receive the resolved institution ID. Verified by
  `tests/test_auth_email_tenant_scope.php` and `tests/test_password_reset_security.php`.

#### EMAIL-006 - Sensitive rendered email bodies are retained indefinitely (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php`; queue schema and cleanup policy.
- **Current behavior:** Sent queue rows retain rendered HTML, including staff setup,
  password reset, payment, and other sensitive links.
- **Evidence:** The audit found a sent staff password-reset queue row containing
  sensitive message content and 278 expired unused staff password tokens.
- **Root cause:** No data-minimization or retention lifecycle exists.
- **Required fix:** Store a template key plus non-secret references where possible,
  encrypt unavoidable sensitive payloads, redact after terminal state, expire tokens,
  and implement scheduled retention cleanup.
- **Resolution (2026-10-02):** Successful queued delivery now replaces rendered HTML
  immediately with a redaction marker. Cancellation also redacts immediately; exhausted
  failed bodies are redacted after 30 days. The scheduled singleton worker deletes terminal
  queue records after 90 days, email logs after 365 days, expired secure-link tokens, and
  used tokens after 30 days. Migration `m129` records the last cleanup time and aggregate
  rows affected without preserving message content. Verified by
  `tests/test_email_queue_policy.php` against the live schema.

#### EMAIL-007 - Tenantless queue and log rows become operationally invisible (`P1`, `RESOLVED`)

- **File / function:** Authentication mail wrappers, `includes/Mail/MailLogger.php`,
  queue/log schema.
- **Evidence:** The audit found 450 log rows and one queue row with no institution ID.
- **Root cause:** Nullable tenant ownership and wrappers that pass `null`.
- **Required fix:** Require tenant ownership for tenant mail. Use a separately defined
  system-mail scope only for genuinely installation-level messages.
- **Resolution (2026-10-02):** Authentication, staff credentials/password,
  session-delete OTP, and custom-notification wrappers fail closed without an
  institution ID, and every known caller supplies one. Migrations `m126` and `m127`
  removed unowned historical queue/log rows, made tenant ownership mandatory, and added
  institution foreign keys. The independently hosted license service remains outside
  this customer-portal ownership model. Verified by auth, queue, and isolation tests.

#### EMAIL-008 - Host-derived URLs and SMTP identity are fail-unsafe (`P1`, `RESOLVED`)

- **File / function:** `includes/url_helpers.php`; `includes/SmtpClient.php` EHLO handling.
- **Current behavior:** Missing application configuration can fall back to request
  `HTTP_HOST` for links, and the same request-derived value can influence `EHLO`.
- **Root cause:** Security-sensitive identity and URL generation trust request metadata.
- **Required fix:** Require a validated canonical `APP_URL` and fixed SMTP client hostname.
- **Resolution (2026-10-01):** Absolute links validate the configured application
  origin, require HTTPS outside explicit development/test environments, and fail
  closed when production `APP_URL` is missing. Development fallback uses a fixed
  localhost origin and never reads the request Host header. SMTP EHLO uses the local
  machine hostname. Verified by `tests/test_email_transport_security.php`.

#### EMAIL-009 - Template override HTML has no documented sanitization policy (`P2`, `RESOLVED`)

- **File / function:** `includes/Mail/MailTemplate.php` override rendering.
- **Current behavior:** Configurable intro/note content can include raw markup.
- **Risk:** A compromised or over-privileged settings account can create deceptive mail.
- **Required fix:** Define trusted-admin boundaries and sanitize with an explicit HTML
  allowlist unless unrestricted markup is an approved product requirement.
- **Resolution (2026-10-02):** Tenant-configurable `intro` and `note` overrides are now
  always treated as plain text, including when the code-owned default template uses trusted
  HTML. Subject/button text remain escaped by the layout, and action URLs retain the strict
  origin/scheme policy. Only reviewed templates shipped in source may contain trusted markup.
  Verified by `tests/test_email_transport_security.php`.

### 3.2 System Email Mode bypasses and inconsistent routing

#### EMAIL-010 - High priority silently forces immediate sending (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailService.php` - `sendTemplateResult()`.
- **Current behavior:** In queue mode, only non-high-priority messages are queued.
  High-priority invoices, payment confirmations, admissions, staff credentials, and
  security messages can send synchronously.
- **Root cause:** Priority is overloaded as a delivery-mode override.
- **Required fix:** Delivery mode and business priority must be independent. Any
  immediate-only exception must live in an explicit reviewed policy registry.
- **Resolution (2026-10-01, updated 2026-10-03):** Priority no longer changes delivery
  mode. Queue mode queues ordinary mail at every priority. A named policy registry limits
  immediate delivery to reviewed short-lived verification, session/backup OTP, setup,
  and credential templates. Password-reset OTP follows System Email Mode and uses the
  bounded high-priority queue in queue mode.
  Verified by `tests/test_email_transport_security.php`.

#### EMAIL-011 - `queueTemplate()` ignores System Email Mode (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailService.php` - `queueTemplate()`;
  callers including `includes/StaffService.php`.
- **Current behavior:** The method always queues, including when mode is `sync` or `log`.
- **Required fix:** Remove direct mode selection from callers. Route every request
  through one central delivery-policy decision.
- **Resolution (2026-10-01):** The legacy API delegates directly to
  `sendTemplateResult()` and no longer inserts queue rows itself. Sync-mode failure
  no longer mutates into queued delivery. Verified by
  `tests/test_admission_email_delivery.php` and
  `tests/test_library_reservation_flow.php`.

#### EMAIL-012 - Queue worker ignores current mode and channel policy (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php` - `processPending()`.
- **Current behavior:** Claimed rows can be sent without rechecking System Email Mode,
  global SMTP state, or the relevant channel toggle.
- **Root cause:** Queue rows do not persist enough policy/channel metadata and the
  worker assumes every claimed row is deliverable.
- **Required fix:** Persist channel and policy version, then validate configuration at send time.
- **Resolution (2026-10-01):** The worker now sends only when SMTP is enabled and
  `MAIL_MODE=queue`; disabled, log-only, and sync modes return without claiming rows.
  Email Center propagates a blocked worker run as failure instead of forcing success.
  Verified by `tests/test_email_queue_policy.php` and
  `tests/test_admission_email_delivery.php`. Persisted per-message channel policy remains
  tracked by the broader lifecycle work.

#### EMAIL-013 - Email settings UI describes the wrong behavior (`P2`, `RESOLVED`)

- **File:** `student_management/views/settings/institution_profile/tab_smtp.php`.
- **Current behavior:** UI guidance implies only OTP/security mail remains immediate,
  while several finance, admissions, and staff flows also bypass queue mode.
- **Required fix:** Correct the implementation first, then document the exact policy.
- **Resolution (2026-10-01, updated 2026-10-03):** The UI distinguishes the reviewed
  immediate-only verification, session/backup OTP, account-setup, and credential classes
  from password-reset OTP and ordinary mail, which follow System Email Mode.

#### EMAIL-014 - Diagnostic test email directly bypasses centralized routing (`P2`, `RESOLVED`)

- **File / function:** `includes/EmailCenterService.php` - test-email operation.
- **Current behavior:** Instantiates the SMTP client directly.
- **Required fix:** Keep this only as an explicitly named transport diagnostic with
  separate permission, audit event, secret redaction, and clear UI labeling.
- **Resolution (2026-10-02):** The Email Center now calls the explicitly named
  `MailService::sendTransportDiagnostic()` boundary. The diagnostic remains a deliberate
  direct transport test independent of queue mode, but it is tenant-owned, receives a
  durable message ID, records a sanitized audit lifecycle, and is labeled `SMTP Diagnostic`
  in the UI. Access is protected by the dedicated `email_administration` permission.
  Verified by `tests/test_email_transport_security.php`.

### 3.3 Queue worker, retry, and scheduling defects

#### EMAIL-015 - No durable queue runner is verified (`P1`, `RESOLVED`)

- **File:** `tools/run_email_queue_worker.php`; deployment configuration.
- **Current behavior:** The script processes a bounded batch and exits. The audit
  found no active worker process or Windows scheduled task for it.
- **Root cause:** Queue execution depends on best-effort launches and operator actions.
- **Required fix:** Install a supervised worker or frequent scheduler with heartbeat,
  restart policy, stale-worker detection, and deployment verification.
- **Resolution (2026-10-02):** The packaged runner supports a 45-second polling daemon,
  uses a MySQL singleton lock, records database heartbeats and processed totals, and exposes
  health in Email Center. A packaged PowerShell installer registers the one-minute Windows
  task; Linux cron deployment is documented. The local task completed with exit code `0`,
  released to healthy `idle`, and registered its next run. Singleton contention and heartbeat
  lifecycle are verified by `tests/test_email_queue_policy.php`.

#### EMAIL-016 - Scheduled retries do not wake a worker (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php` retry scheduling.
- **Current behavior:** Attempts are deferred, but no scheduler is guaranteed to run
  when `scheduled_at` becomes due.
- **Required fix:** A durable runner must poll due work independently of page traffic.
- **Resolution (2026-10-02):** The one-minute scheduler launches a daemon that polls every
  five seconds for 45 seconds, independently of web traffic. Database time remains the sole
  due-time authority. Local Task Scheduler recurrence and heartbeat were verified live.

#### EMAIL-017 - Background worker launch is silent and lock handling is fragile (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailService.php` - `triggerQueueWorker()`.
- **Current behavior:** Process-launch errors are suppressed, success is not confirmed,
  and a fixed temporary lock can suppress later starts.
- **Required fix:** Use an atomic lease with owner/expiry, record launch failures,
  expose health, and release/renew the lease deterministically.
- **Resolution (2026-10-02):** The temporary-file gate was removed. Worker ownership now
  uses connection-bound MySQL `GET_LOCK`, competing workers exit cleanly, heartbeat ownership
  is token-bound, launch failures are logged, and release records completion or sanitized
  error state. On Windows, low-latency wake-up now invokes the durable scheduled task instead
  of spawning a second daemon. Email Center exposes stale/error/healthy state. Verified by
  the worker-policy regression and one complete scheduled cycle.

#### EMAIL-018 - Email Center retry does not reliably restart processing (`P1`, `RESOLVED`)

- **File / function:** `includes/EmailCenterService.php` retry operations;
  `student_management/assets/js/email_center.js` one-time auto-processing guard.
- **Current behavior:** Failed rows are reset, but processing may have already run once
  for that page, leaving the retried rows waiting for manual `Send Pending`.
- **Required fix:** Server-side retry must enqueue/dispatch durable processing itself.
- **Remediation progress (2026-10-01):** Manual single, matching, and bulk retries now
  wake the configured queue worker. Durable scheduler verification and health visibility
  remain open under EMAIL-015/017.
- **Resolution (2026-10-02):** Retry actions wake the worker for low latency, while the
  verified recurring scheduler independently guarantees later processing if web-process
  launch is unavailable. Queue health is visible in Email Center.

#### EMAIL-019 - Queue timing uses conflicting clocks (`P1`, `RESOLVED`)

- **File / function:** `connection/db_config.php`, `includes/session_config.php`,
  `includes/Mail/MailQueue.php`, and `includes/Mail/MailLogger.php`.
- **Evidence:** CLI PHP was `Europe/Berlin`, MySQL was forced to `+05:00`, and web PHP
  used `Asia/Karachi`. The audit found 275 sent logs with `sent_at` three hours before
  `created_at`.
- **Required fix:** Store UTC in every layer and convert only for display, or use one
  database clock consistently for all queue and log timestamps.
- **Resolution (2026-10-01):** Retry scheduling now uses database `NOW()` and
  `DATE_ADD()` in the same database clock used for eligibility. PHP wall-clock values
  are no longer written into retry schedules. Historical log timestamp normalization
  remains part of retention/migration work.

#### EMAIL-020 - Priority ordering can starve normal mail (`P2`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php` - pending claim ordering.
- **Current behavior:** Priority sorts ahead of schedule age.
- **Required fix:** Add aging/fairness or separate queues with explicit capacity.
- **Resolution (2026-10-01):** Claims now order by oldest due time first and use
  priority only as a tie-breaker. `tests/test_email_queue_policy.php` proves an older
  normal message is claimed before a newer high-priority message.

#### EMAIL-021 - One SMTP connection is created per queued message (`P2`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php` - `processPending()`.
- **Current behavior:** Each row performs a new connection and authentication handshake.
- **Root cause:** Transport lifetime is scoped to one message.
- **Required fix:** Use a maintained transport with connection reuse and provider-aware throttling.
- **Resolution (2026-10-02):** The worker now creates one authenticated, TLS-verified
  transport per claimed batch and reuses it across successful SMTP transactions. Any
  transport/protocol failure closes the socket before the next row, and normal completion
  sends `QUIT` and closes deterministically. Synchronous sends retain their isolated
  one-message connection. Provider 4xx throttling responses use the bounded retry policy.
  A maintained-library migration remains optional future maintenance, not a correctness
  dependency. Verified by transport-security source/lifecycle checks and queue-policy tests.

#### EMAIL-022 - Failed messages lack transient/permanent classification (`P2`, `RESOLVED`)

- **Current behavior:** Invalid recipients, authentication failures, network timeouts,
  rate limits, and provider policy rejections share the same retry mechanism.
- **Required fix:** Classify SMTP/provider codes, retry only transient failures, and
  move permanent failures to a reviewable dead-letter state.
- **Resolution (2026-10-02):** Shared classification now identifies explicit
  SMTP 4xx and connection/timeout conditions as transient. Only those failures can be
  reclaimed or manually retried; permanent and unknown failures remain reviewable in
  Email Center with retry disabled. The transport preserves sanitized three-digit SMTP
  reply codes on both synchronous and queued failed attempts, and permanent or exhausted
  failures enter the distinct dead-letter lifecycle. Verified by
  `tests/test_email_transport_security.php` and `tests/test_email_queue_policy.php`.

#### EMAIL-023 - Backlog and latency are not operationally controlled (`P1`, `RESOLVED`)

- **Evidence:** Historical queue records included payment confirmation latency near
  112 minutes, fee invoice latency near 93 minutes, and staff credential latency
  near 23 minutes.
- **Required fix:** Define delivery SLOs, backlog thresholds, oldest-message alerts,
  queue depth dashboards, and worker throughput metrics.
- **Resolution (2026-10-02):** Email Center now exposes due depth, processing depth,
  permanent-failure review count, oldest due age, worker heartbeat, and cumulative worker
  throughput. The queue SLO warns at five minutes or 100 due messages. The recurring runner
  polls every five seconds and is independently scheduled each minute. Current runtime
  evidence reports a healthy worker and zero due backlog. Verified by
  `tests/test_email_queue_policy.php` and live scheduler/heartbeat inspection.

### 3.4 Admission and secure-link delivery defects

#### EMAIL-024 - Fresh admission approval email is queued and then canceled (`P0`, `RESOLVED`)

- **File / function:** `includes/Mail/MailService.php` - admission approval wrapper;
  `includes/Mail/MailQueue.php` - `claimPending()`.
- **Current behavior:** Queue mode stores `admission_approved`, but queue claim logic
  cancels all pending/failed secure admission messages without checking their age.
- **Evidence:** The audit found live canceled secure-admission queue rows.
- **Required fix:** Either send expiring secure messages immediately under explicit
  policy or regenerate the token/link at actual queue delivery time.
- **Resolution (2026-10-01):** Admission approval and confirmation templates are in
  the reviewed immediate-only security policy and cannot enter the ordinary queue.
  Legacy stored secure rows remain canceled/redacted. The fresh queue-mode path is
  verified by `tests/test_admission_email_delivery.php`.

#### EMAIL-025 - Rebuild/resend can repeat the admission cancellation loop (`P1`, `RESOLVED`)

- **File / function:** `includes/EmailCenterService.php` secure-message rebuild flow.
- **Current behavior:** Rebuild calls the same sender; queue mode can queue the rebuilt
  message only for the worker to cancel it again.
- **Required fix:** Rebuild must create a fresh valid token and use the approved secure-mail policy.
- **Resolution (2026-10-02):** Email Center no longer creates a setup token or calls
  admission senders directly. Legacy failed admission mail is rebuilt as a typed secure
  delivery intent; the worker creates the hashed 30-minute token only when delivery begins.
  Failed secure-intent queue rows retry their original durable message instead of being
  canceled and duplicated. Verified by `tests/test_admission_email_delivery.php`,
  `tests/test_email_queue_policy.php`, and `tests/test_messaging_queue_isolation.php`.

#### EMAIL-026 - Existing admission tests preserve the wrong cancellation rule (`P1`, `RESOLVED`)

- **File:** `tests/test_admission_email_delivery.php`.
- **Current behavior:** Tests cover atomic claims and blanket secure-message cancellation
  but do not prove end-to-end approval delivery in queue mode.
- **Required fix:** Add an end-to-end test asserting exactly one valid approval message
  reaches its intended terminal state under every supported System Email Mode.
- **Resolution (2026-10-01):** The test now distinguishes legacy stale-row cleanup
  from fresh delivery and proves a fresh approval in queue mode takes the explicit
  immediate path without creating a cancelable queue row. Log, disabled, and sync
  delivery states remain covered in the same suite.

### 3.5 Incorrect business and delivery state semantics

#### EMAIL-027 - Queue acceptance is recorded as email sent (`P1`, `RESOLVED`)

- **Files / functions:** `includes/FeeInvoiceService.php`,
  `includes/StudentFeePlanService.php`, `includes/LibraryService.php`,
  `includes/SmsService.php`, and staff response payloads.
- **Current behavior:** Business records such as `email_sent`, reminder timestamps,
  reservation notification state, and API success can be updated when delivery is
  merely queued.
- **Impact:** Reports are false, retries can be suppressed, and library reservation
  expiry can begin before the patron receives notification.
- **Required fix:** Store separate `requested`, `queued`, `provider_accepted`,
  `delivered`, `failed`, and `bounced` states. Update business outcomes from durable
  delivery events, not queue insertion.
- **Resolution (2026-10-02):** Queue insertion now records only `queued`. The worker
  updates invoice flags, library reminder timestamps, and reservation notification/hold
  state only after provider acceptance; provider callbacks independently advance delivery
  or bounce state. Admission, staff, and payment responses retain the structured delivery
  result and derive their legacy `email_sent` compatibility flag only from
  `provider_accepted` or `delivered`, never queue acceptance. Payment UI copy also
  distinguishes provider acceptance from confirmed delivery. Verified by the queue,
  admission, staff lifecycle, and transport-security suites.

#### EMAIL-028 - `sent` means relay accepted, not recipient delivered (`P2`, `BLOCKED`)

- **Current behavior:** SMTP `250` acceptance is shown as sent/delivered with no later reconciliation.
- **Root cause:** There is no Brevo event webhook for delivered, bounced, blocked,
  deferred, spam complaint, or unsubscribe events.
- **Required fix:** Ingest signed/idempotent provider events and maintain separate
  provider-accepted and delivered states.
- **Remediation progress (2026-10-02):** `api/email_provider_webhook.php` authenticates
  Brevo callbacks with a deployment-owned bearer secret, rejects oversized/invalid payloads,
  derives tenant ownership only from the stored application message UUID and exact recipient,
  and stores an idempotent payload hash rather than raw provider data. Migration `m132` adds
  append-only provider events plus distinct accepted, delivered, deferred, and bounced state.
  Outgoing SMTP messages carry the UUID in Brevo's supported `X-Mailin-custom` field because
  Brevo's webhook `message-id` is its own internal identifier; the RFC Message-ID remains a
  backward-compatible fallback for messages sent before that header was added.
  `tests/test_email_provider_events.php` verifies authentication, replay safety, recipient
  binding, provider IDs, custom-header correlation, legacy fallback, malformed correlation
  rejection, and monotonic/out-of-order transitions. Production closure requires
  observing one controlled delivered event on a hosted installation. Manual `.env` and
  Brevo-dashboard setup is no longer required: the installation owner enters the public
  portal URL and a one-time Brevo API key in the SMTP settings screen, ScholarAIMS creates
  a random bearer secret, registers/updates the authenticated transactional webhook through
  Brevo's API, encrypts the secret with `APP_KEY`, and discards the API key. The GUI installer
  now captures `APP_URL` for fresh installs. The current development installation has no
  public HTTPS callback, so provider-owned proof cannot be completed on localhost.

#### EMAIL-029 - Queue and logs have no durable correlation identity (`P1`, `RESOLVED`)

- **Current behavior:** Immediate failure plus fallback queueing can create failed,
  queued, and sent records for one logical message. Email Center deduplicates using
  recipient, subject, template, status, and minute-level heuristics.
- **Required fix:** Generate one immutable `message_id`/`correlation_id` at request time
  and carry it through outbox, queue, attempts, provider events, and business records.
- **Resolution (2026-10-02):** Every application request now creates an
  immutable message UUID. Queue and audit rows share it, historical rows were
  backfilled, and schema indexes support correlation. Email Center activity and retry
  use that identity instead of recipient/subject/time heuristics; legacy uncorrelated
  records direct the operator to the owning workflow. Provider-event and business-state
  modeling remain separately tracked under EMAIL-027/028/044.

#### EMAIL-030 - SMTP success followed by process failure can cause duplicates (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php` - send then status update.
- **Current behavior:** If the provider accepts mail and the process crashes before
  the database update, stale-lease recovery can send it again.
- **Required fix:** Add idempotency keys/provider message IDs and reconcile uncertain
  outcomes instead of blindly retrying.
- **Resolution (2026-10-02):** Migration `m130` adds `delivery_started_at`. A worker must
  persist this marker with its active claim before any SMTP network I/O. If its lease later
  expires after delivery began, the row moves to a redacted `uncertain` state and is never
  reclaimed or administratively retried; only leases abandoned before delivery began return
  to the transient retry pool. A missing provider response after SMTP DATA raises a typed
  uncertain-outcome exception and follows the same quarantine path. The application UUID is
  also used as the RFC Message-ID. Verified by `tests/test_email_queue_policy.php`.

#### EMAIL-031 - Boolean APIs hide the real delivery state (`P2`, `RESOLVED`)

- **File / function:** `includes/Mail/MailService.php` wrapper methods.
- **Current behavior:** Several callers receive only true/false, where true can mean
  accepted, queued, simulated, or sent.
- **Required fix:** Return a typed result containing message ID, state, mode, channel,
  retryability, provider ID, and safe error code.
- **Resolution (2026-10-02):** The central result now contains `message_id`,
  lifecycle `status`, `accepted`, System Email `mode`, normalized `channel`,
  `retryable`, `provider_message_id`, safe `error_code`, safe message, and audit state.
  Admission, finance, staff, authentication, backup, session, and custom-notification
  business flows consume that result. The messaging fallback maps `queued` to its existing
  `pending` state and only maps provider acceptance/delivery to `sent`. Legacy boolean
  wrappers remain as compatibility shells, but repository scans find no production caller.
  Contract coverage is in `tests/test_email_transport_security.php` and the focused auth,
  session, and messaging suites.

#### EMAIL-032 - Invalid recipients can enter fallback retry queues (`P2`, `RESOLVED`)

- **File / function:** `includes/Mail/MailService.php` exception/fallback handling.
- **Current behavior:** Rendering/validation exceptions can fall into generic queue
  fallback for non-expiring templates.
- **Required fix:** Validate tenant, recipient, template, and policy before rendering
  or queueing. Never retry permanent validation failures.
- **Resolution (2026-10-02):** `MailService::sendTemplateResult()` now validates tenant
  ownership, template key, rendered limits, subject controls, and RFC mailbox syntax before
  selecting queue or sync delivery. `MailQueue::enqueue()` repeats the trust-boundary
  validation. Invalid-recipient failures are classified permanent and neither automatic nor
  administrative retry accepts them. Covered by transport-security and queue-policy tests.

### 3.6 Email Center and administrative defects

#### EMAIL-033 - Queue processing response can force `success=true` (`P1`, `RESOLVED`)

- **File / function:** `includes/EmailCenterService.php` processing response composition.
- **Current behavior:** Array merging can report success even when the queue result contains an error.
- **Required fix:** Preserve the worker result and derive status from explicit outcome fields.
- **Resolution (2026-10-01):** Email Center now derives success from the worker result;
  mode and configuration errors remain failures. Verified by
  `tests/test_email_queue_policy.php`.

#### EMAIL-034 - Opening Email Center can send pending messages (`P2`, `RESOLVED`)

- **File:** `student_management/assets/js/email_center.js`.
- **Current behavior:** Pending processing may start as a page-load side effect.
- **Required fix:** Delivery must be worker-driven. Viewing an administrative page
  must never be required for, or unexpectedly trigger, normal email delivery.
- **Resolution (2026-10-01):** Page-load JavaScript no longer invokes queue processing.
  Sending occurs only through the worker or the explicit Send Pending action.

#### EMAIL-035 - Invoice retry reconstruction can select unrelated invoices (`P1`, `RESOLVED`)

- **File / function:** `includes/EmailCenterService.php` invoice retry reconstruction.
- **Current behavior:** Retry content is reconstructed using recipient and a time window,
  which can combine unrelated invoices or totals.
- **Required fix:** Retry by immutable message and business-object IDs only.
- **Resolution (2026-10-02):** Recipient/time-window invoice reconstruction was removed.
  Current failures retry only the queue row with the exact shared `message_id`; legacy
  invoice logs without a correlated queue row must be resent from the explicitly selected
  invoice workflow. Verified by admission-delivery and queue-isolation tests.

#### EMAIL-036 - Email Center totals mix incompatible sources (`P2`, `RESOLVED`)

- **Current behavior:** Failed totals can come from historical logs while pending totals
  come from queue state. Due failed queue rows can be omitted, and lifecycle records can
  be duplicated or hidden by heuristic deduplication.
- **Required fix:** Build metrics from the canonical message lifecycle and expose each state separately.
- **Resolution (2026-10-02):** Overview metrics now use one canonical lifecycle query:
  queue state owns correlated queued messages, while logs contribute only immediate or
  legacy messages with no queue row. Activity deduplication uses `message_id` and always
  prefers the authoritative queue lifecycle over its enqueue/attempt log. This removes
  heuristic double counting while retaining legacy visibility.

#### EMAIL-037 - Email administration lacks a dedicated least-privilege permission (`P1`, `RESOLVED`)

- **Current behavior:** Email actions are tied to broader profile/staff permissions.
- **Risk:** Users who can edit unrelated settings may test SMTP, process pending mail,
  or retry communications.
- **Required fix:** Add explicit permissions for view, test, retry, process, configure,
  and inspect-sensitive-error operations.
- **Resolution (2026-10-02):** Email Center navigation, search discovery, page access,
  SMTP diagnostics, queue processing, and retries now require the dedicated
  `email_administration` permission. The permission is included in both canonical role
  catalogs and restricted to super-admin assignment for delegated users. Existing
  `all` roles retain access. Verified by `tests/test_email_transport_security.php`.

### 3.7 SMTP transport and standards defects

#### EMAIL-038 - Socket reads can hang indefinitely (`P1`, `RESOLVED`)

- **File / function:** `includes/SmtpClient.php`.
- **Current behavior:** Connect timeout exists, but a server that accepts and stops
  responding can block a request/worker because no read timeout is enforced.
- **Required fix:** Use a maintained SMTP library with read/write timeouts and cancellation.
- **Resolution (2026-10-01):** The SMTP socket now receives an explicit I/O timeout
  immediately after connection. Transport replacement remains tracked separately.

#### EMAIL-039 - Socket cleanup is not exception-safe (`P2`, `RESOLVED`)

- **Current behavior:** Exceptions can bypass normal connection closure.
- **Required fix:** Guarantee cleanup in `finally` or delegate lifecycle to a maintained transport.
- **Resolution (2026-10-01):** Connection cleanup now runs in `finally` for success
  and every exception path.

#### EMAIL-040 - SMTP capabilities and TLS are assumed (`P1`, `RESOLVED`)

- **Current behavior:** Greeting/capability parsing is incomplete; authentication and
  STARTTLS behavior are inferred from configuration instead of negotiated and verified.
- **Required fix:** Validate response classes, parse capabilities, verify TLS peer/SNI,
  and fail closed on downgrade or unsupported authentication.
- **Remediation progress (2026-10-01):** TLS peer/name verification, SNI, greeting
  validation, post-TLS EHLO, and fail-closed TLS negotiation are implemented. Full
  EHLO capability parsing and authentication-mechanism negotiation remain open.
- **Resolution (2026-10-02):** EHLO responses are parsed before transport commands.
  Submission ports fail closed unless `STARTTLS` is advertised, capabilities are parsed
  again after TLS, and authentication proceeds only when `AUTH LOGIN` is advertised.
  Certificate and peer-name verification remain mandatory. Parser and downgrade cases
  are covered by `tests/test_email_transport_security.php`.

#### EMAIL-041 - SMTP DATA lacks full RFC-safe encoding (`P1`, `RESOLVED`)

- **Current behavior:** No reliable dot-stuffing, MIME encoded-word handling, header
  folding, or content-transfer encoding was identified.
- **Impact:** Certain body lines or Unicode subjects/names can be corrupted or rejected.
- **Required fix:** Use a maintained MIME and SMTP implementation.
- **Remediation progress (2026-10-01):** Dot-stuffing, quoted-printable transfer
  encoding, MIME encoded words, and standard MIME headers are implemented. A
  maintained MIME transport and multipart alternative remain open under `EMAIL-068`.
- **Resolution (2026-10-02):** The transport applies MIME encoded-word handling to
  Unicode subject/display-name values, quoted-printable body encoding, CRLF headers,
  standard Date/Message-ID/MIME headers, and SMTP dot-stuffing. Plain-text alternatives
  remain separately tracked under EMAIL-068 rather than blocking DATA safety.

#### EMAIL-042 - Messages lack strong transport traceability (`P2`, `RESOLVED`)

- **Current behavior:** Application/provider message IDs, standard `Date`, reply policy,
  and provider response metadata are incomplete.
- **Required fix:** Generate a stable RFC message ID and persist safe provider IDs and response codes.
- **Remediation progress (2026-10-01):** Outbound messages now include RFC `Date` and
  `Message-ID` headers. Persisting provider message IDs/response codes remains open.
- **Remediation progress (2026-10-02):** The immutable application `message_id` now becomes
  the RFC Message-ID local part for immediate, queued, and diagnostic delivery, preserving
  one correlation identity through application logs and SMTP. Safe provider response IDs
  and status codes still require the lifecycle schema tracked under EMAIL-044.
- **Resolution (2026-10-02):** Migration `m132` and the transport attempt lifecycle now
  persist the immutable application/RFC identity, safe SMTP response code, provider message
  ID, attempt number, and provider event transitions without storing provider payloads.
  Replies follow the explicit authenticated From identity. Verified by
  `tests/test_email_transport_security.php`, `tests/test_email_queue_policy.php`, and
  `tests/test_email_provider_events.php`.

#### EMAIL-043 - SMTP configuration parsing is inconsistent (`P2`, `RESOLVED`)

- **File / function:** `includes/Mail/MailConfig.php`, direct `$_ENV` checks in callers.
- **Current behavior:** Callers differ in casing/default handling, and password
  normalization can alter valid secrets.
- **Required fix:** Read and validate configuration only through `MailConfig`; never
  trim or mutate secrets beyond removing an explicitly documented storage encoding.
- **Resolution (2026-10-02):** Customer-portal delivery, backup OTP, finance state,
  Email Center, and the settings display now read transport state through `MailConfig`.
  SMTP passwords are returned byte-for-byte instead of stripping spaces. The centralized
  validator owns host, TLS port, sender, username, credential, and control-character
  checks. Repository search finds no portal runtime transport interpretation outside
  `MailConfig`. Verified by `tests/test_email_transport_security.php`.

### 3.8 Schema, lifecycle, and testing gaps

#### EMAIL-044 - Queue schema cannot represent the required lifecycle (`P1`, `RESOLVED`)

- **Missing concepts:** Immutable message ID, institution ownership enforcement,
  business-object reference, channel, policy version, expiry, provider ID, attempt
  records, delivered/bounced timestamps, idempotency key, and dead-letter reason.
- **Required fix:** Introduce a transactional outbox/message model and append-only attempt/events table.
- **Remediation progress (2026-10-01):** Migration `m126` adds immutable message IDs,
  mandatory tenant ownership, a tenant foreign key, claim tokens, lease expiry, and
  supporting indexes. Business-object references, policy/channel snapshots, append-only
  attempts/events, provider IDs, idempotency keys, and delivery/bounce states remain open.
- **Remediation progress (2026-10-02):** Migration `m132` adds channel/policy snapshots,
  business and recipient-owner references, tenant-unique idempotency keys, expiry, provider
  identity, accepted/delivered/bounced timestamps, and dead-letter reason fields. It also
  adds append-only delivery-attempt and provider-event tables. The remaining work is to
  populate and enforce business/owner references in every sender, implement an explicit
  dead-letter transition, and make outbox creation atomic with business commits under
  EMAIL-045/065/066.
- **Resolution (2026-10-02):** Enqueue now persists policy, business, owner, expiry,
  idempotency, tenant, and immutable message identity; the worker fails closed on unknown
  policy, records append-only attempts/events, and transitions permanent or exhausted
  failures to explicit `dead_letter`. Current-recipient and current-business validation
  are resolved under EMAIL-065/066. Transactional coupling to the originating business
  commit remains a separate unresolved concern under EMAIL-045.

#### EMAIL-045 - Business commit and email enqueue are not atomic (`P1`, `RESOLVED`)

- **Current behavior:** A business transaction can commit and a later queue insert can fail,
  permanently losing the notification.
- **Required fix:** Write the outbox record inside the same database transaction as the
  business change, then deliver asynchronously after commit.
- **Remediation progress (2026-10-02):** The centralized service can now stage a durable
  queue/outbox row without waking a worker or performing SMTP inside the open transaction,
  then dispatch that exact message after commit according to System Email Mode. Rollback
  visibility is verified from an independent database connection. Standalone invoice
  creation, fee payment confirmation, admission-form payment receipts, provisional-seat
  reservations, admission rejections, and library return/reservation notifications now
  stage atomically with their business writes and dispatch only after commit. Registration
  receipts, password-change notices from staff token consumption, user password-reset
  completion, email-verification welcome notices, and administrator-set staff-password
  notices now follow the same transaction boundary. Staff setup/reset, provisional and
  confirmed-admission credentials, online-admission approval, Email Center secure retries,
  and account-verification resends now use typed secure delivery intents: no usable token
  or rendered private link is stored in the outbox, and a fresh hashed 30-minute token is
  created only when the worker starts delivery. Verification accepts the new hashed,
  expiring, single-use token format while retaining legacy-link compatibility; a failed
  resend preserves the last usable link. Remaining OTP, reminder, and any other
  state-changing sender not yet coupled to its originating transaction must be reviewed
  before this item closes. Verified by
  `tests/test_email_queue_policy.php`, `tests/test_fee_invoice_service_extraction.php`,
  `tests/test_fee_payment_service_extraction.php`,
  `tests/test_admission_form_voucher_corrections.php`,
  `tests/test_provisional_admission_service.php`, `tests/test_admissions_enrollment.php`,
  `tests/test_library_reservation_flow.php`, and
  `tests/test_library_operations_and_verification.php`,
  `tests/test_registration_submission.php`,
  `tests/test_registration_public_isolation.php`,
  `tests/test_auth_email_tenant_scope.php`,
  `tests/test_staff_comm_config_lifecycle_and_verification.php`,
  `tests/test_admission_email_delivery.php`, and
  `tests/test_messaging_queue_isolation.php`.
- **Remediation progress (2026-10-02):** Password-reset, academic-session deletion,
  and backup-restore OTP resends no longer replace the browser's active OTP state until
  the new message is accepted (or an explicitly enabled local debug flow is used).
  Failed resends therefore preserve the last usable code. Password-reset and
  session-delete behavior is verified by `tests/test_auth_email_tenant_scope.php`,
  `tests/test_password_reset_security.php`, and `tests/test_session_ownership.php`.
  The backup endpoint's exit-style JSON branch remains a named runtime-test gap.
- **Resolution (2026-10-02):** Repository-wide sender and transaction-boundary scans find
  no live business workflow that commits its state before attempting to persist the related
  outbox message. Transactional flows stage the exact durable message/intent in the same
  database transaction and dispatch only after commit; manual resend, reminder, diagnostic,
  and OTP requests do not own a separate business commit. The unused deferred invoice-bundle
  method has no runtime caller. Rollback invisibility and representative finance, admission,
  registration, library, authentication, and staff workflows are covered by the named tests
  above. Remaining verification breadth is tracked solely under EMAIL-047.

#### EMAIL-046 - No complete retention and cleanup policy exists (`P2`, `RESOLVED`)

- **Required fix:** Define retention for rendered bodies, logs, attempts, provider events,
  tokens, dead letters, and personally identifiable information. Cleanup must be scheduled,
  tenant-safe, auditable, and covered by tests.
- **Resolution (2026-10-02):** `MailQueue::applyRetention()` is run by the scheduled,
  singleton queue worker. Rendered bodies are redacted on successful delivery or
  cancellation, exhausted failed bodies after 30 days, terminal queue/dead-letter rows are
  deleted after 90 days, recipient-bearing logs after 365 days, expired tokens immediately,
  and used tokens after 30 days. Cleanup affects records only by lifecycle and age, keeps no
  cross-tenant payload copy, and records aggregate execution counters in
  `email_worker_heartbeats`. Append-only delivery attempts and provider events are retained
  for 365 days and deleted by the same scheduled policy. The retention matrix is exercised
  by `tests/test_email_queue_policy.php`.

#### EMAIL-047 - Test coverage misses critical invariants (`P1`, `RESOLVED`)

- **Missing tests:** System mode enforcement for every public sender; disabled SMTP;
  credential redaction; scheduler/worker health; timezone parity; exact retry correlation;
  duplicate prevention; secure-link expiry; tenant isolation; provider webhook idempotency;
  queue retention; permanent versus transient failures; and accepted versus delivered state.
- **Required fix:** Add the mandatory matrix in Section 7 before closing any issue.
- **Remediation progress (2026-10-02):** Focused suites now prove tenant-isolated
  retry/read behavior, fail-closed modes and channels, disabled/log behavior, typed
  lifecycle states, bounded transient retry and permanent dead-letter handling,
  singleton worker ownership, crash-after-submission uncertainty handling, secret
  redaction, secure-link delivery-time generation and single-use expiry, safe action
  URLs, current recipient/business revalidation, webhook idempotency, and retention.
  The queue-policy suite now also proves that queue eligibility follows database time
  when PHP/CLI runs in a different timezone, and that Email Center counts each correlated
  queue/log message once using the queue lifecycle as authority while retaining log-only
  legacy messages. A deterministic transport harness now runs the actual worker claim,
  provider-acceptance, audit, and terminal-state path twice and proves one durable message
  is submitted exactly once. Every non-secret template is exercised in log-only mode,
  secure templates have dedicated intent coverage, and a repository guard rejects future
  production consumption of legacy boolean sender APIs. Production-readiness auditing now
  verifies that worker/scheduler assets are packaged and, in queue mode, fails when the
  database heartbeat is older than 120 seconds. On the current Windows deployment the
  scheduled task is enabled, runs every minute, last returned `0`, and the live heartbeat
  is healthy. The independent license-server matrix is now covered by
  `tests/test_license_email_policy.php`: encrypted outbox staging, idempotency, real
  claim/finish processing, pre-submit retry, post-submit uncertainty quarantine,
  authenticated provider correlation, replay protection, delivery/complaint ordering,
  missed reminder thresholds, and source guards against portal-mail coupling.

#### EMAIL-048 - Brevo rejects the currently observed connection IP (`P1`, `RESOLVED`)

- **Evidence:** Recent SMTP failures reported `525 5.7.1 Unauthorized IP address`, while
  earlier messages were accepted successfully. DNS and TCP access to the configured SMTP
  port were available during audit.
- **Interpretation:** The later public egress IP was not authorized for the account/key in
  use, the egress IP changed, or authorization was applied under a different Brevo account/key.
- **Required fix:** After rotating the leaked key, identify the exact production egress IP,
  authorize it under the Brevo account that owns the new SMTP key, and verify with a controlled
  diagnostic. Dynamic/mobile egress requires a stable NAT/IP or a provider policy that supports it.
- **Resolution evidence (2026-10-02):** The audit history shows the last unauthorized-IP
  rejection at `2026-10-01 22:14:29`, followed by four accepted controlled SMTP diagnostics
  at `22:15:34`, `22:15:36`, `22:15:38`, and `22:16:19`. This proves that the observed Brevo
  authorization blocker was corrected for the configured account and egress path. Ongoing
  worker health remains tracked separately and credential rotation remains under EMAIL-001.

#### EMAIL-082 - Staff CRUD E2E teardown leaves failed email lifecycle rows (`P2`, `RESOLVED`)

- **File / function:** `playwright/setup_staff_comm_config_fixtures.php` - `cleanup()`.
- **Current behavior:** The staff CRUD browser test deletes its temporary staff user but
  leaves the user's secure setup and password-change queue/log records behind. The worker
  later fails those orphaned secure intents, polluting Email Center failures and backlog metrics.
- **Root cause:** Fixture teardown cleaned staff-domain tables but did not clean the email
  lifecycle records produced by the tested staff workflows.
- **Resolution (2026-10-02):** Teardown now removes matching delivery attempts and provider
  events before queue/log rows, then verifies that no matching email lifecycle records remain.
  Existing orphaned `E2E_SCC_` email rows were removed after recipient-prefix verification.

#### EMAIL-083 - One-minute scheduler can interrupt the 55-second worker loop (`P1`, `RESOLVED`)

- **Files / functions:** `tools/run_email_queue_worker.php` - daemon loop;
  `tools/install_email_queue_scheduler.ps1` - one-minute recurrence.
- **Current behavior:** Queue polling was nominally allowed to run for 55 seconds. Processing
  and sleep time could push the process across the next one-minute trigger, where Windows
  terminated it with `0xC000013A`. If termination occurred after `delivery_started_at`, the
  message correctly became `uncertain`, but required manual provider reconciliation.
- **Root cause:** The daemon window had no operational margin below its scheduler cadence.
- **Resolution (2026-10-02):** The daemon window is now 45 seconds, leaving at least 15 seconds
  for normal startup, cleanup, and task completion. Scheduled batches are limited to three,
  SMTP I/O is bounded to ten seconds per operation, and the task ceiling is eight minutes,
  below the ten-minute message lease. Production-readiness auditing rejects a release that
  removes these scheduler safeguards. Two payment-related messages interrupted before this fix
  remain intentionally quarantined as `uncertain`; they must be reconciled against Brevo by
  message ID and must not be blindly resent.

#### EMAIL-084 - Brevo webhook correlation relied on the wrong message identifier (`P1`, `RESOLVED`)

- **Files / functions:** `includes/SmtpClient.php` - `send()`;
  `includes/Mail/MailProviderEventService.php` - `ingestBrevo()`.
- **Current behavior:** Brevo documents webhook `message-id` as its internal message ID, but
  the portal expected it to retain ScholarAIMS' RFC Message-ID. Valid delivery and bounce
  callbacks could therefore be rejected as `invalid` and never update lifecycle state.
- **Root cause:** Application correlation was placed only in a standard header whose value
  the provider does not promise to echo as the webhook's internal identifier.
- **Resolution (2026-10-02):** SMTP sends the application UUID in Brevo's supported
  `X-Mailin-custom` field. Webhook ingestion accepts only the constrained
  `scholaraims_message_id:<uuid>` value, binds it to the exact stored recipient and tenant,
  and retains RFC Message-ID parsing solely for pre-change mail. Focused tests use a distinct
  Brevo internal ID and prove custom correlation, malformed rejection, recipient binding,
  replay safety, lifecycle transitions, and legacy compatibility.

#### EMAIL-085 - Release readiness ignored missing Brevo webhook authentication (`P1`, `RESOLVED`)

- **Files / functions:** `api/email_provider_webhook.php` - authentication boundary;
  `tools/audit_production_readiness.php` - release gates.
- **Current behavior:** An enabled Brevo installation could pass every production-readiness
  check with no `BREVO_WEBHOOK_TOKEN`. Brevo callbacks would then receive `401`, leaving
  accepted messages permanently without delivered/bounced reconciliation.
- **Root cause:** Worker health was release-gated, but provider-event readiness was only a
  checklist instruction. Runtime authentication also accepted arbitrarily weak secrets.
- **Resolution (2026-10-02):** Webhook authentication now fails closed unless the configured
  deployment secret contains at least 32 non-whitespace characters. Production readiness
  adds a dedicated provider-event gate whenever enabled non-log delivery uses Brevo. The
  provider-event suite proves valid, wrong, missing, and weak-token behavior. Registering
  the webhook in Brevo and observing a live callback remain the deployment verification
  tracked by EMAIL-028.

#### EMAIL-086 - Queued provisional-admission email used an impossible business state (`P1`, `RESOLVED`)

- **Files / functions:** `includes/ProvisionalAdmissionService.php` - `create()`;
  `includes/Mail/MailQueue.php` - `validateClaimForDelivery()` and
  `recordBusinessAccepted()`.
- **Current behavior:** Provisional reservation mail was queued as `student_admission`,
  whose worker policy required admission status `provisional`. The actual admission status
  is `pending_payment`, so queue-mode delivery could be canceled before SMTP. Even when a
  synchronous send was accepted, invoice state was updated by feature code rather than the
  shared lifecycle policy; queued acceptance never marked the generated invoices emailed.
- **Root cause:** Voucher workflow status (`provisional`) was confused with the canonical
  student-admission status (`pending_payment`), and business acceptance had two owners.
- **Resolution (2026-10-02):** Reservation mail now uses the explicit
  `provisional_admission` business policy. The worker revalidates the active
  `pending_payment` seat hold, and the centralized provider-acceptance transition marks the
  admission's non-cancelled invoices emailed in both sync and queue modes. The redundant
  feature-level state updater was removed. The queue-policy suite proves active acceptance,
  invoice transition, and rejection after reservation expiry.

#### EMAIL-087 - Typed transactional notices were absent from the worker policy catalog (`P1`, `RESOLVED`)

- **Files / functions:** `includes/Mail/MailQueue.php` - `validateClaimForDelivery()`;
  authentication, staff-password, and registration service outbox callers.
- **Current behavior:** Password-reset completion, direct staff password change, staff
  token completion, welcome-after-verification, and registration confirmation all staged
  durable messages with explicit business types. The fail-closed worker had no policy for
  those types, so it canceled them before SMTP in both queue mode and staged sync mode.
- **Root cause:** New transactional outbox callers were added without extending the central
  delivery-time business-policy catalog or its regression matrix.
- **Resolution (2026-10-02):** The worker now explicitly validates account ownership,
  verified-account state, consumed password-token ownership, and tenant/session-bound
  registration ownership with exact recipient matching. Registration submissions explicitly
  use their own external-recipient policy so an address shared with an existing portal account
  cannot silently select the wrong ownership model. Unsupported types still fail closed.
  The queue-policy suite covers every added type and proves withdrawn registrations are
  canceled rather than sent. Queue insertion now rejects unregistered business types, and
  a repository regression guard compares every production sender literal against the
  authoritative worker policy catalog so future outbox callers cannot repeat this defect.

#### EMAIL-088 - Email test teardown leaves lifecycle residue (`P2`, `RESOLVED`)

- **Files / functions:** `tests/test_email_queue_policy.php` - teardown;
  `tools/execute_test_residue_cleanup.php` - cleanup plan.
- **Current behavior:** The exactly-once worker test removed its queue fixture but retained
  the correlated provider-accepted log and delivery attempt. The general cleanup tool also
  deleted queue/log parents without first deleting attempts and provider events correlated
  only by `message_id`.
- **Root cause:** Test teardown tracked queue row IDs instead of the complete message
  lifecycle, and the cleanup plan did not model correlation-table ordering.
- **Resolution (2026-10-02):** Teardown now removes attempts, provider events, logs, and the
  queue row by the immutable message ID. The authoritative cleanup plan removes child
  lifecycle records before queue/log parents and retains explicit recipient, subject, and
  rendered-body test markers. Existing residue was removed transactionally: 3 queue rows,
  86 log rows, and 9 delivery attempts; no provider events matched. The complete ten-suite
  focused email run passes, a second policy-suite run leaves zero explicit test queue/log
  rows, and database checks show zero orphan delivery attempts or provider events.

### 3.9 Second-pass findings: legacy paths, rendering, and state revalidation

The following findings were added by a deeper full-tree audit after the original
48-item register. They are distinct problems, not restatements of earlier entries.

#### EMAIL-049 - License issuance uses suppressed native `mail()` (`P1`, `BLOCKED`, LICENSE SERVER)

- **File / function:** `license_server/licenses.php` - license generation action.
- **Original audited behavior:** License-key and activation-secret delivery called PHP's native
  `mail()` directly with `@` error suppression. It bypasses the license SMTP adapter,
  portal mail policy, queue, retries, delivery logs, and provider observability.
- **Service boundary:** This finding applies only to the independently hosted central
  license service, not to customer portal System Email Mode.
- **Root cause:** A legacy sender remains embedded in a controller-like page action.
- **Required fix:** Route license email through a dedicated centralized mail service
  within the license server. Do not couple it to a customer installation's `MailService`,
  queue, institution database, or SMTP settings.
- **Remediation (2026-10-02):** Issuance now stages an encrypted message in the
  license-server-owned outbox inside the same transaction as license creation. Its own
  Brevo API adapter and worker have no portal runtime dependency. Source guards confirm
  there is no native `mail()`, portal `SmtpClient`, or portal mail-service import. Hosted
  migration and controlled live delivery remain required.
  An HTTPS probe on 2026-10-02 confirmed the existing hosted verification endpoint responds,
  while `https://scholaraims.pro/api/email-provider-webhook.php` returns HTTP 404. The new
  license email release is therefore not yet deployed and requires hosted-service access.

#### EMAIL-050 - License issuance reports success without checking email delivery (`P0`, `BLOCKED`, LICENSE SERVER)

- **File / function:** `license_server/licenses.php` - license generation action.
- **Original audited behavior:** Once the license row was inserted, the UI reported successful
  generation regardless of whether `mail()` delivered the activation secret. The
  return value is ignored and errors are suppressed.
- **Impact:** A customer can receive neither the secret nor a reliable resend path,
  while the operator sees a successful issuance result.
- **Required fix:** Separate `license_created` from `delivery_requested` and
  `provider_accepted`; retain a secure, audited reissue/resend workflow rather than
  treating an unchecked native-mail call as delivery. These states belong to the
  central license service's own database and operational dashboard.
- **Remediation (2026-10-02):** The UI reports `delivery queued`; the outbox separately
  records pending, processing, provider accepted, delivered, deferred, bounced, blocked,
  complained, failed, dead letter, or uncertain. Operators can replace and reissue an
  activation secret transactionally. The License Manager displays the latest delivery
  state and refuses replacement while an activation email is pending, provider accepted,
  deferred, processing, or uncertain. Production migration, worker, webhook, and controlled
  reissue proof remain required.

#### EMAIL-051 - License SMTP mail inherits the vulnerable custom transport (`P0`, `BLOCKED`, LICENSE SERVER)

- **File / function:** `license_server/mailer.php` - `send_license_email()`.
- **Original audited behavior:** The licensing controller directly instantiated
  `includes/SmtpClient.php`. Authentication-command exceptions are copied into license
  admin activity and server error logs, so the credential leak in `EMAIL-001` also
  reaches the independently deployed central controller.
- **Required fix:** Replace the custom SMTP client inside the independently deployed
  service, redact before all logging, rotate the separate license-server SMTP credential,
  and purge affected controller logs. It must not import or depend on customer portal
  mail infrastructure merely to obtain a transport implementation.
- **Remediation (2026-10-02):** The isolated service now uses a Brevo HTTPS adapter with
  verified TLS and bounded timeouts. It stores only safe provider IDs/errors and does not
  log API keys, activation secrets, message bodies, or full recipients. The hosted service
  still needs its separate API-key rotation and historical-log purge.

#### EMAIL-052 - License reminder cron can permanently miss reminders (`P1`, `BLOCKED`, LICENSE SERVER)

- **File / function:** `license_server/cron/expiry_reminders.php` - `process_license()`.
- **Original audited behavior:** A reminder sent only when the computed days remaining equaled
  exactly 30, 14, or 3. If cron is unavailable on that date, the reminder is never caught up.
- **Required fix:** Track the highest reminder threshold already delivered and send an
  overdue threshold on the next run, within a documented grace window.
- **Remediation (2026-10-02):** Reminder selection chooses the nearest still-due
  30/14/3-day threshold, so missed exact days catch up on the next run. Each expiry and
  threshold has a stable idempotency key. Tests cover 30, 20, 10, 2, and expired days;
  hosted cron verification remains required.

#### EMAIL-053 - Concurrent license reminder runs can send duplicates (`P1`, `BLOCKED`, LICENSE SERVER)

- **File / function:** `license_server/cron/expiry_reminders.php` - check, send, insert sequence.
- **Original audited behavior:** The script checked for a reminder row, sent email, and inserted
  the deduplication row afterward. Two cron processes can both pass the check and send
  before one insert loses the unique-key race. A successful send followed by an insert
  failure also causes the next run to send again.
- **Required fix:** Atomically reserve an outbox/idempotency row before delivery and
  reconcile uncertain provider outcomes.
- **Remediation (2026-10-02):** Cron stages a unique outbox request and never sends.
  The worker atomically claims rows, retries a pre-submit crash, quarantines post-submit
  ambiguity as `uncertain`, and processes replay-safe provider events. Live concurrent
  worker validation on the hosted service remains required.

#### EMAIL-054 - License reminder output leaks license keys and customer addresses (`P1`, `BLOCKED`, LICENSE SERVER)

- **File / function:** `license_server/cron/expiry_reminders.php` - console and admin logging.
- **Original audited behavior:** Cron output and success logs included the complete license key
  and recipient email. Scheduler output is commonly retained in files or monitoring systems.
- **Required fix:** Log only an internal license ID and a masked recipient; never write
  complete license keys, activation secrets, or customer addresses to operational logs.
- **Remediation (2026-10-02):** Cron output now contains only license type/ID, threshold,
  remaining days, and a masked recipient. Worker activity contains only outbox/license IDs;
  provider and activation-secret patterns are centrally redacted. Hosted historical logs
  still require purge verification.

#### EMAIL-055 - License reminder HTML interpolates database values without escaping (`P1`, `BLOCKED`, LICENSE SERVER)

- **File / function:** `license_server/cron/expiry_reminders.php` - `render_email_html()`.
- **Original audited behavior:** Add-on name, license type, license key, days, and expiry values
  are concatenated into HTML without context-aware escaping.
- **Impact:** A stored malicious name/value can alter the email markup or insert deceptive links.
- **Required fix:** Use the centralized template renderer and escape every dynamic value
  according to HTML text, attribute, and URL context.
- **Remediation (2026-10-02):** Reminder HTML now escapes type, key, display name, expiry,
  and day count. The provider boundary validates recipient and size and rejects CR/LF in
  sender, sender name, or subject. Controlled production rendering remains required.

#### EMAIL-089 - License activation secret is exposed in admin flash state (`P1`, `RESOLVED`, LICENSE SERVER)

- **File / function:** `license_server/licenses.php` - license generation action.
- **Original behavior:** The newly generated activation secret was embedded in the browser
  flash message after issuance, adding it to HTML/session exposure despite secure email storage.
- **Resolution (2026-10-02):** The UI now reports only that credentials were queued for secure
  delivery. The raw secret exists only long enough to hash it and stage the encrypted outbox
  payload. A source regression guard rejects reintroduction of the flash exposure.

#### EMAIL-090 - Secret reissue can conflict with an in-flight or uncertain delivery (`P1`, `RESOLVED`, LICENSE SERVER)

- **File / function:** `license_server/licenses.php`; `LicenseMailService::latestState()`.
- **Original behavior:** An operator could replace a secret while its prior message was still
  pending or had an ambiguous provider outcome, causing a late email to contain an invalid secret.
- **Resolution (2026-10-02):** Reissue/reset locks the license and fails closed when the latest
  activation message is pending, processing, provider accepted, deferred, or uncertain. The
  operator must reconcile the existing delivery first; tests cover blocking and terminal states.

#### EMAIL-091 - License email lifecycle metadata has no retention (`P2`, `RESOLVED`, LICENSE SERVER)

- **Files / functions:** `LicenseMailService::applyRetention()`;
  `license_server/cron/process_email_outbox.php`.
- **Original behavior:** Recipient-bearing outbox and provider-event records accumulated forever.
- **Resolution (2026-10-02):** The existing minute worker deletes provider events and terminal
  delivered/bounced/blocked/complained/dead-letter messages after 365 days. Pending, retryable,
  in-flight, provider-accepted, deferred, and uncertain records are retained. Temporary-table
  tests prove terminal cleanup and preservation of unresolved ambiguity.

#### EMAIL-092 - Windows worker wake-up creates a competing console daemon (`P1`, `RESOLVED`)

- **Files / functions:** `MailService::triggerQueueWorker()`;
  `tools/install_email_queue_scheduler.ps1`.
- **Confirmed behavior:** Web-triggered `start /B` workers ran beside the recurring task,
  while the console-hosted scheduled process repeatedly ended with Windows result
  `0xC000013A`; the database heartbeat became stale even though the task remained enabled.
- **Root cause:** Low-latency wake-up bypassed the installed scheduler and launched another
  console process. The scheduled task also used console PHP despite requiring no terminal.
- **Resolution (2026-10-02):** Windows wake-up now calls the existing scheduled task, whose
  singleton policy handles overlap. The installer prefers `php-win.exe` when present. A live
  45-second cycle completed with result `0`, the heartbeat became current, and production
  readiness returned to 12 passes with only webhook configuration outstanding. Source guards
  in `tests/test_email_queue_policy.php` prevent restoration of the competing launcher.

#### EMAIL-093 - Admission-confirmation E2E teardown leaves email lifecycle rows (`P2`, `RESOLVED`)

- **File / function:** `playwright/setup_admission_confirmation_fixture.php` -
  `cleanup_adm_conf()`.
- **Confirmed behavior:** Fixture cleanup removed the student, invoices, and plans but left
  five queue rows, ten logs, and three correlated delivery attempts. A worker could finish
  those records after their business fixtures were deleted.
- **Root cause:** Teardown did not own the generated email lifecycle and did not coordinate
  with the queue worker.
- **Resolution (2026-10-02):** Cleanup acquires the production worker lock, resolves exact
  message IDs from the fixture recipient, removes attempts/events before queue/log parents,
  and then removes the business fixture. Existing residue was removed transactionally. A
  fresh setup/cleanup cycle completed with zero queue and log rows for its recipient.

#### EMAIL-094 - Uncertain messages have no controlled reconciliation path (`P1`, `RESOLVED`)

- **Files / functions:** `MailQueue::reconcileUncertain()`;
  `tools/reconcile_uncertain_email.php`.
- **Original behavior:** Post-submission ambiguity was correctly quarantined, but an operator
  who later verified the outcome in Brevo had no tenant-scoped command to close the queue,
  attempt, audit, and business states together.
- **Resolution (2026-10-02):** A packaged CLI command now accepts only an exact uncertain
  application UUID owned by the specified institution, requires an active institution admin,
  explicit provider evidence, and a provider ID for provider outcomes. Queue, logs, latest
  attempt, business marker, and administrative audit update in one transaction while the
  redacted body remains redacted. Wrong-tenant reconciliation and duplicate/non-uncertain
  transitions fail closed. The two historical payment messages remain quarantined until their
actual Brevo outcome is supplied; the tool does not guess or resend them.

#### EMAIL-095 - Queue-policy test teardown leaves correlated lifecycle logs (`P2`, `RESOLVED`)

- **File / function:** `tests/test_email_queue_policy.php` - final teardown.
- **Confirmed behavior:** A passing policy run left two canceled test email-log rows because
  later status upserts changed which row represented the message after numeric log IDs were
  captured.
- **Root cause:** Teardown used mutable database row IDs instead of the immutable application
  `message_id` used to correlate queue, attempt, provider-event, and log records.
- **Resolution (2026-10-02):** Teardown now resolves message IDs from every created queue row
  and removes correlated child and log records by tenant plus message ID before deleting the
  queue parents. Existing residue was removed, a fresh policy run passed, and the final scan
  found zero test queue rows, test log rows, orphan attempts, or orphan provider events.

#### EMAIL-096 - Fresh installer creates email lifecycle foreign keys before the parent index (`P0`, `RESOLVED`)

- **File / function:** `install/schema.sql` - `email_delivery_attempts` and
  `email_provider_events` table definitions.
- **Confirmed behavior:** A newly built customer package failed during fresh schema import
  with MariaDB error 150 because both tables declared an inline foreign key to
  `institutions.id` before the installer added the parent primary key later in the dump.
- **Root cause:** The lifecycle tables did not follow the dump's established deferred
  foreign-key phase.
- **Resolution (2026-10-02):** Both foreign keys now install in the final constraint phase,
  after parent indexes exist. A rebuilt 1,226-file development archive successfully created
  all 126 tables, ran packaged migrations, included the worker/scheduler/reconciliation
  tools, and excluded the independent license controller. The package smoke test passed all
  email boundary and fresh-install checks; its sole remaining failure is an unrelated
  finance-controller permission assertion.

#### EMAIL-097 - Email activity hides creation-to-processing delay (`P2`, `RESOLVED`)

- **Files / functions:** `EmailCenterService::logs()`, `EmailCenterService::queue()`,
  `student_management/assets/js/email_center.js` - activity normalization and table.
- **Original behavior:** The activity table combined lifecycle timing into one ambiguous
  `Time / Info` value, so an operator could not compare when a message entered the outbox
  with when the worker processed it.
- **Resolution (2026-10-03):** Queue and log records now expose an explicit processed
  timestamp and Email Center renders separate Created and Processed columns. Pending work
  remains visibly unprocessed instead of borrowing its scheduled or creation time.

#### EMAIL-056 - Template links with query parameters are double encoded (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailTemplate.php` - `render()`, `fill()`, and `layout()`.
- **Confirmed reproduction:** A source URL containing `?a=1&b=2` renders as
  `?a=1&amp;amp;b=2` in the HTML anchor.
- **Root cause:** Placeholder substitution HTML-escapes the URL, then the layout escapes it again.
- **Impact:** Verification, password setup, tracking, challan, and other action links
  containing multiple query parameters can receive a literal `amp;` parameter or fail.
- **Required fix:** Substitute raw typed URL data, validate it, and escape exactly once
  at the final attribute-rendering boundary. Add exact href-output tests.
- **Resolution (2026-10-01):** URL placeholders are substituted before final
  attribute escaping. Exact query-string output is verified by
  `tests/test_email_transport_security.php`.

#### EMAIL-057 - Editable button URLs accept unsafe schemes (`P1`, `RESOLVED`)

- **File / function:** `includes/InstitutionService.php` - template override persistence;
  `includes/Mail/MailTemplate.php` - button rendering.
- **Confirmed reproduction:** An override containing `javascript:alert(1)` is rendered
  directly as the anchor `href` (HTML escaping does not make the scheme safe).
- **Required fix:** Allow only approved `https` application URLs and explicitly supported
  placeholders. Reject credentials, protocol-relative URLs, control characters, and
  non-HTTP schemes before persistence and again before rendering.
- **Resolution (2026-10-01):** Rendering now rejects non-HTTP(S), relative,
  credential-bearing, and control-character URLs. The unsafe-scheme regression is
  verified by `tests/test_email_transport_security.php`. Persistence additionally
  accepts only template URL variables or the configured application host (HTTPS in
  production; HTTP is permitted only in explicit local development).

#### EMAIL-058 - Template override writes can fail while settings report success (`P1`, `RESOLVED`)

- **File / function:** `includes/InstitutionService.php` - `saveEmailTemplateOverrides()`
  and `updateSmtpSettings()`.
- **Current behavior:** Missing table/prepare failures and individual execute failures
  are silently ignored because the save method returns `void`. The caller still logs
  an update and returns success.
- **Required fix:** Return a typed result, make the update transactional where applicable,
  roll back/report partial failures, and verify every expected template row.
- **Resolution (2026-10-01):** Override persistence now validates every row, returns
  an explicit result, rolls the complete batch back on invalid content or database
  failure, and reports failure to the controller. Transactional rollback is verified
  by `tests/test_admission_email_delivery.php`.

#### EMAIL-059 - Delivery audit logging fails silently (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailLogger.php` - `log()`.
- **Current behavior:** Missing tables, prepare failures, and insert failures return
  silently. A message can be transmitted without any audit record and the caller cannot know.
- **Required fix:** Make durable lifecycle recording part of the delivery contract.
  Return/throw a safe typed failure, monitor logging health, and never silently discard it.
- **Remediation progress (2026-10-02):** `MailLogger::log()` now returns an explicit
  durable result, rejects missing tenant ownership, uses database time, and emits a safe
  server diagnostic on persistence failure. Structured delivery results include
  `message_id` and `audit_recorded`; provider acceptance with failed audit is exposed as
  `provider_accepted_unlogged`, and queue batches report `audit_failed`. Central health
  monitoring/alerting and removal of remaining boolean compatibility wrappers stay open.
- **Resolution (2026-10-02):** Immediate delivery now requires a durable `processing`
  audit row before SMTP begins and transitions that same tenant/message row to its terminal
  state, preventing duplicate lifecycle counts. Queue rows remain the durable source for
  queued delivery. Migration `m131` records audit-failure time and cumulative count; a
  recent failure makes worker health unhealthy and appears in Email Center. Provider
  acceptance with a failed terminal transition remains explicitly
  `provider_accepted_unlogged`. Verified by `tests/test_email_queue_policy.php`.

#### EMAIL-060 - SMTP password is rendered back into the browser (`P1`, `RESOLVED`)

- **File:** `student_management/views/settings/institution_profile/tab_smtp.php`.
- **Current behavior:** The complete `MAIL_PASS` value is placed in the password input's
  HTML `value`. Masking changes only its visual presentation; users, browser extensions,
  DOM inspection, password managers, and client-side compromise can read it.
- **Required fix:** Never return the stored secret. Render an empty replacement field plus
  a `configured` indicator, and retain the current secret when the field is left empty.
- **Resolution (2026-10-01):** The password input is always empty, displays only a
  configured/not-configured hint, and the existing save behavior retains the current
  secret when no replacement is submitted. Verified by
  `tests/test_email_transport_security.php` and `tests/test_admission_email_delivery.php`.

#### EMAIL-061 - Unknown or missing channel flags fail open (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailConfig.php` - `isEnabled()`.
- **Current behavior:** A missing `SMTP_<CHANNEL>` variable defaults to enabled. A future
  developer can introduce a new or misspelled channel and unintentionally activate real mail.
- **Required fix:** Maintain an allowlisted channel registry and fail closed for unknown
  channels or absent required flags. Test every registered channel.
- **Resolution (2026-10-01):** `MailConfig` now uses an explicit channel allowlist;
  unknown and missing channel flags fail closed. Verified by
  `tests/test_email_transport_security.php`.

#### EMAIL-062 - Invalid or missing System Email Mode defaults to immediate delivery (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailConfig.php` - `mode()`.
- **Current behavior:** Missing, empty, or unrecognized `MAIL_MODE` becomes `sync`.
- **Impact:** A typo or incomplete deployment can send real email immediately when the
  operator expected queue or log-only behavior.
- **Required fix:** Production startup must reject invalid configuration. New/unconfigured
  environments should fail closed or use an explicit safe mode, never silently select sync.
- **Resolution (2026-10-01):** Missing or invalid mode now selects safe log-only
  behavior, never immediate delivery. Verified by `tests/test_email_transport_security.php`.

#### EMAIL-063 - Missing SMTP configuration defaults to an enabled Gmail transport (`P2`, `RESOLVED`)

- **File / function:** `includes/Mail/MailConfig.php` - `isEnabled()` and `smtp()`.
- **Current behavior:** SMTP defaults enabled, host defaults to `smtp.gmail.com`, and port
  defaults to 587 even if the installation has never completed mail setup.
- **Required fix:** Require an explicit configured/enabled state and validate host, port,
  sender, username, credential presence, and supported TLS mode before accepting mail.
- **Remediation progress (2026-10-01):** SMTP now defaults disabled with no implicit
  host or port, and the transport validates host, port, sender, and recipient. Explicit
  startup/configuration validation for missing credentials remains open.
- **Resolution (2026-10-02):** `MailConfig::smtpValidationErrors()` now requires an
  explicit supported TLS port, valid host and sender, username, and credential before
  sync or queue mode accepts a message. Missing/invalid configuration fails before queue
  insertion. Log-only mode remains available without SMTP. Email Center reports the same
  centralized readiness state. Verified by `tests/test_email_transport_security.php`.

#### EMAIL-064 - Issuing a new secure link invalidates the old link before delivery succeeds (`P1`, `RESOLVED`)

- **File / function:** `includes/StaffPasswordTokenService.php` - `issue()`;
  admission/staff resend flows; `includes/AuthService.php` verification-link resend.
- **Current behavior:** Outstanding staff/admission tokens are invalidated before the new
  message is accepted. Account verification similarly stores a replacement token before
  attempting delivery. If delivery fails, the user's previously usable link stops working
  and the replacement is inaccessible.
- **Required fix:** Use a pending token version and activate/revoke atomically only when
  delivery is durably queued, or allow bounded overlapping tokens until provider acceptance.
- **Resolution (2026-10-02):** Staff and admission replacement tokens now overlap only
  while delivery is attempted. Failed delivery discards the undelivered replacement and
  preserves the prior valid link; accepted delivery retires older outstanding tokens.
  Exception paths also discard the replacement. Authentication verification resend already
  rolls its token mutation back when delivery fails. Verified by
  `tests/test_staff_comm_config_lifecycle_and_verification.php` and
  `tests/test_admission_email_delivery.php`.

#### EMAIL-065 - Queued messages are not revalidated against the current recipient (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php` - enqueue and `processPending()`.
- **Current behavior:** The queue stores only a recipient string. Before sending, the worker
  does not verify that the account/student still exists, belongs to the same institution,
  remains eligible, or still owns that address.
- **Impact:** After an address correction, reassignment, deletion, or compromise response,
  delayed private mail can go to an outdated or wrong recipient.
- **Required fix:** Persist tenant and recipient-owner references, re-resolve eligibility
  immediately before send, and cancel safely when ownership changed.
- **Resolution (2026-10-02):** Queue rows persist the resolved user/student owner (or an
  explicit external-recipient policy). Immediately before SMTP, the worker verifies exact
  tenant, owner ID, current normalized address, and account eligibility. Missing,
  ambiguous, blocked, inactive, reassigned, or changed owners are canceled and their body
  is redacted. Verified by `tests/test_email_queue_policy.php`.

#### EMAIL-066 - Queued business content is not revalidated before delivery (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php`; queue schema.
- **Current behavior:** Fully rendered HTML is sent later without checking the source
  invoice, payment, admission, reservation, or account state.
- **Impact:** The system can send an unpaid invoice after cancellation/payment, an admission
  link after withdrawal, or a reservation notice after the hold is no longer available.
- **Required fix:** Store immutable business-event references and a delivery policy. Revalidate
  cancellation/expiry at send time or render from a versioned event snapshot with explicit semantics.
- **Resolution (2026-10-02):** Queue rows carry a versioned business policy and immutable
  business reference. Before SMTP, the worker validates fee invoice/payment, paid form
  voucher, library loan/reservation, provisional admission, expiry, and explicit snapshot
  policies; unknown or changed state fails closed and is canceled/redacted. Business
  success callbacks run only after provider acceptance. Verified by
  `tests/test_email_queue_policy.php` and the owning domain suites.

#### EMAIL-067 - Successful queue completion is not compare-and-set protected (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php` - successful branch of `processPending()`.
- **Current behavior:** Success updates by ID (and sometimes institution) without requiring
  `status='processing'`, checking a lease owner/token, or verifying `affected_rows`. The
  counters and log are marked sent even if persistence fails or another process changed state.
- **Impact:** A stale worker can overwrite a newer state or report success while the row
  remains retryable, increasing duplicate and audit-corruption risk.
- **Required fix:** Use lease-token compare-and-set transitions and treat a zero/failed update
  as an uncertain outcome requiring reconciliation, not success.
- **Resolution (2026-10-01):** Every claim receives a cryptographically random lease
  token. Success and failure transitions require ID, tenant, processing state, and that
  exact token; zero-row updates are not counted as sent. Delivered bodies and lease data
  are cleared. Verified by `tests/test_email_queue_policy.php`.

#### EMAIL-068 - Every application email is HTML-only (`P2`, `RESOLVED`)

- **File / function:** `includes/Mail/MailTemplate.php`; `includes/SmtpClient.php`.
- **Current behavior:** No multipart alternative or generated plain-text body is sent.
- **Impact:** Accessibility, security-focused clients, spam scoring, and clients that disable
  HTML receive degraded or unreadable messages.
- **Required fix:** Generate and test a meaningful `text/plain` alternative for every template.
- **Resolution (2026-10-02):** HTML delivery now emits RFC-safe `multipart/alternative`
  content with both quoted-printable plain-text and HTML parts. Plain text is generated from
  the rendered DOM with readable block breaks and visible action URLs; queued mail derives it
  at delivery from the stored reviewed HTML. Non-HTML diagnostic messages remain single-part
  text. Verified by `tests/test_email_transport_security.php`.

#### EMAIL-069 - Sender configuration can inject SMTP/header control characters (`P0`, `RESOLVED`)

- **File / function:** `includes/InstitutionService.php` SMTP persistence;
  `includes/Mail/MailConfig.php`; `includes/SmtpClient.php` headers and `MAIL FROM`.
- **Current behavior:** Sender email/name, host, and related values are trimmed but not
  rejected for CR/LF or strictly validated before being concatenated into SMTP commands
  and message headers.
- **Impact:** A malicious or corrupted configuration value can add commands/headers,
  change recipients, or make transport behavior ambiguous.
- **Required fix:** Strictly validate host, port, mailbox, and display-name values; reject
  every control character; and use a maintained library that constructs commands/headers safely.
- **Remediation progress (2026-10-01):** The transport now rejects invalid sender and
  recipient mailboxes, invalid hosts/ports, and CR/LF in every constructed header.
  Verified by `tests/test_email_transport_security.php`. Equivalent validation at
  settings persistence and migration to a maintained transport remain open.
- **Resolution (2026-10-02):** Customer tenants no longer persist global SMTP settings;
  deployment configuration is validated centrally before queue or sync acceptance, and
  the final transport independently rejects invalid hosts, ports, mailboxes, and CR/LF in
  recipient, sender, display-name, and subject values. SMTP commands use only those
  validated values. Header-injection regression coverage is in
  `tests/test_email_transport_security.php`.

#### EMAIL-070 - Verification resend reveals account existence (`P1`, `RESOLVED`)

- **File / function:** `includes/AuthService.php` - `resendVerificationLink()`.
- **Current behavior:** The public response distinguishes invalid address, no account,
  already verified account, and successful resend.
- **Impact:** Attackers can enumerate registered and verified email addresses and then
  target those users with phishing or credential attacks.
- **Required fix:** Return one neutral response for all public cases, rate-limit by normalized
  address and IP, and keep the detailed outcome only in a safe tenant/system audit event.
- **Resolution (2026-10-01):** Invalid, missing, verified, throttled, failed, and accepted
  resend attempts now return the same neutral public response. Requests are normalized,
  rate-limited by email and IP, restricted to POST with CSRF validation, and tenant-scoped.
  Failed delivery rolls back the replacement token so the prior usable link survives.
  Verified by `tests/test_auth_email_tenant_scope.php`.

#### EMAIL-071 - Queue insertion performs a metadata query for every message (`P2`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php` - `enqueue()`.
- **Current behavior:** Every enqueue runs `SHOW TABLES LIKE 'email_queue'` before preparing
  the insert. Bulk workflows multiply metadata queries, and restricted production DB users
  can fail the check even when insert access is otherwise intended.
- **Required fix:** Treat schema availability as a startup/migration invariant. Prepare the
  insert directly and report a typed database error if it fails.
- **Resolution (2026-10-01):** Enqueue prepares the insert directly and no longer runs
  `SHOW TABLES` per message. Schema availability remains a migration/deployment invariant.

#### EMAIL-072 - Email Center returns raw secret-bearing transport errors (`P0`, `RESOLVED`)

- **File / function:** `includes/EmailCenterService.php` - `testSettings()`, `logs()`,
  `queue()`, and activity responses.
- **Current behavior:** SMTP exception text and stored `error_message`/`last_error` values
  are returned to the browser. Because the current SMTP client embeds commands in errors,
  authentication values can be exposed through Email Center JSON and UI, not only server logs.
- **Required fix:** Redact at the transport boundary, store only safe error codes/details,
  sanitize historical records, and never return raw provider exceptions to a client.
- **Resolution (2026-10-02):** Transport exceptions and all newly stored errors are
  sanitized, Email Center sanitizes log/queue values before returning them, and the
  remaining four historical database matches were redacted. A fresh audit found zero
  matching email-log rows, queue errors, or repository log files. Credential rotation
  remains separately tracked under EMAIL-001. Verified by
  `tests/test_email_transport_security.php` and the database cleanup audit.

#### EMAIL-073 - Processing leases can expire while the original worker is still active (`P1`, `RESOLVED`)

- **File / function:** `includes/Mail/MailQueue.php` - `claimPending()` and `processPending()`.
- **Current behavior:** A claimed row receives no lease owner and no heartbeat. After ten
  minutes, another worker changes any `processing` row to failed and can reclaim it, even if
  the original worker is still blocked in SMTP and later resumes.
- **Impact:** Two live workers can transmit the same message and race to write conflicting states.
- **Required fix:** Persist a unique lease token and expiry, renew it during work, and require
  that token in every final compare-and-set transition.
- **Resolution (2026-10-01):** Migration `m126` adds claim-token and lease-expiry
  columns. Claims atomically assign a unique token and bounded lease; expiry clears the
  former owner before reclaim; every terminal transition requires the current token.
  SMTP operations have bounded connection/read timeouts below the lease window. A race
  regression proves a stale token cannot complete a reclaimed row.

#### EMAIL-074 - Bulk retry resets exhausted and permanent failures indefinitely (`P1`, `RESOLVED`)

- **File / function:** `includes/EmailCenterService.php` - `retryFailedQueued()` and single retry.
- **Current behavior:** Administrative retry sets `attempts=0` for all selected failed rows,
  including invalid recipients, authentication failures, policy blocks, and other permanent errors.
- **Impact:** Repeated clicks can create an unlimited retry loop, provider load, duplicate mail,
  and account/IP reputation damage.
- **Required fix:** Allow retry only for classified transient failures or an explicit corrected
  configuration version; preserve lifetime attempt history and require audited override reasons.
- **Remediation progress (2026-10-01):** Manual and bulk retry no longer reset attempt
  history and reject rows at the three-attempt ceiling. Failure classification and an
  audited configuration-change override remain open.
- **Remediation progress (2026-10-02):** Shared classification now permits retries only
  for explicit transient SMTP 4xx, timeout, temporary-provider, connection, network,
  socket, and expired-lease failures. Permanent and unknown failures cannot be reclaimed
  automatically or through single/log/bulk retry actions. Exact message correlation and
  the lifetime attempt ceiling are preserved. An audited configuration-change override
  remains open. Verified by queue policy, messaging isolation, and payroll/messaging tests.
- **Resolution (2026-10-02):** Configuration changes deliberately do not mutate or revive
  an exhausted/permanent historical message. Operators must create a new logical delivery
  request through the owning workflow, producing a new message identity and complete audit
  trail. This removes the need for a dangerous attempt-reset override while preserving the
  three-attempt lifetime ceiling. Permanent, unknown, expired, uncertain, and exhausted
  rows remain non-retryable. Verified by `tests/test_email_queue_policy.php`.

#### EMAIL-075 - Orphaned tenant queue rows can still be delivered (`P1`, `RESOLVED`)

- **File / schema:** `email_queue` and `email_logs` definitions; CLI all-tenant worker.
- **Current behavior:** `institution_id` is nullable and has no foreign key. The CLI worker
  processes queue rows without joining the institution or verifying that it remains active.
- **Impact:** Deleted, rejected, or decommissioned institutions can leave private queued mail
  that is transmitted later using the installation's current SMTP account.
- **Required fix:** Enforce tenant ownership, define deletion/cancellation behavior, and have
  the worker fail closed unless the owning institution is active and authorized for delivery.
- **Resolution (2026-10-01):** Enqueue rejects missing/inactive tenant ownership and
  the worker cancels/redacts legacy inactive-owner rows. Migration `m126` removes
  historical orphan queue rows, makes `institution_id` mandatory, and adds an
  `ON DELETE CASCADE` tenant foreign key. Claims and final updates remain tenant-scoped.
  Verified by `tests/test_email_queue_policy.php` and queue-isolation tests.

#### EMAIL-076 - Template and queue payload sizes are not bounded at the service boundary (`P2`, `RESOLVED`)

- **File / function:** `includes/InstitutionService.php` template saving;
  `includes/Mail/MailTemplate.php`; `includes/Mail/MailQueue.php`.
- **Current behavior:** Apart from some browser input attributes, server-side limits for intro,
  note, rendered body, dynamic values, and final message size are absent.
- **Impact:** Oversized submissions can consume database, PHP memory, worker time, SMTP bandwidth,
  and provider quota, while database truncation can silently break messages.
- **Required fix:** Define and enforce byte limits before persistence and after rendering, with
  typed validation errors and tests using multibyte content.
- **Resolution (2026-10-02):** Template overrides retain field-specific server limits;
  the centralized service now validates recipient, subject, template key, and a 1 MiB
  rendered-body ceiling before any delivery path. The queue independently enforces UUID,
  recipient, subject, template-key, priority, and final-body limits so direct misuse fails
  closed. Verified by `tests/test_email_transport_security.php` and
  `tests/test_email_queue_policy.php`.

#### EMAIL-077 - Administrative send/retry endpoints lack operation throttling (`P1`, `RESOLVED`)

- **File / endpoint:** `student_management/email_center.php` queue/test/retry actions;
  `student_management/settings/save_staff.php` queue processing action.
- **Current behavior:** CSRF and broad permissions exist, but no per-user/institution rate limit,
  concurrency guard, or provider-capacity limit protects repeated process, retry, and test requests.
- **Impact:** Double clicks, automation, or a compromised permitted account can launch concurrent
  processing, reset failures repeatedly, and flood the SMTP provider.
- **Required fix:** Add dedicated permissions, idempotency keys, per-action rate limits, and one
  durable worker dispatch rather than processing batches inside administrative requests.
- **Resolution (2026-10-02):** All Email Center actions require the dedicated
  `email_administration` permission. SMTP diagnostics, dispatch, bulk retry, item retry,
  log retry, and cancel operations use fail-closed database rate limits keyed by institution
  and user. `Send Pending` only wakes the singleton background worker; web requests no
  longer process SMTP batches. The legacy Staff Management queue-processing endpoint and
  client kick were removed. CSRF, exact message identity, attempt ceilings, and worker
  locking remain enforced. Verified by email transport and staff communication tests.

#### EMAIL-078 - Nonstandard SMTP ports can transmit AUTH credentials without TLS (`P0`, `RESOLVED`)

- **File / function:** `includes/SmtpClient.php` - `send()`; SMTP settings UI accepts arbitrary ports.
- **Current behavior:** Implicit TLS is enabled only for port 465, and STARTTLS only for ports
  587 or 2525. Any other configured port, including port 25, proceeds to `AUTH LOGIN` over the
  existing plaintext connection.
- **Impact:** SMTP username and password can cross the network as reversible Base64 without encryption.
- **Required fix:** Make verified TLS mandatory before authentication regardless of port, model
  encryption mode explicitly, reject insecure configurations, and replace the custom client.
- **Resolution (2026-10-01):** The transport rejects every unsupported port before
  connecting; supported submission ports require verified STARTTLS and port 465 uses
  verified implicit TLS before AUTH. Port 25 rejection is verified by
  `tests/test_email_transport_security.php`. Transport replacement remains a separate
  maintainability improvement.

#### EMAIL-079 - Failed OTP resend invalidates the previous usable code (`P1`, `RESOLVED`)

- **Files / functions:** `AuthService::requestPasswordResetOTP()`,
  `SessionService::sendDeleteOtp()`, and `BackupService::sendRestoreOtp()`.
- **Current behavior:** Each flow writes the new OTP state before attempting delivery.
  A transport failure then either clears the state or leaves the undelivered replacement
  active, so the previously delivered OTP stops working.
- **Root cause:** Browser-session credential state was treated as generated when it should
  be treated as accepted for delivery.
- **Resolution (2026-10-02):** Candidate OTP state is now promoted to active state only
  after accepted delivery or an explicit local debug simulation. Failed delivery leaves
  the prior OTP untouched. Unknown password-reset accounts no longer receive a usable
  reset state. Password-reset and session-delete behavior is covered by the focused
  authentication and session suites; backup runtime output remains listed under EMAIL-047.

#### EMAIL-080 - Legacy secure sender APIs accept pre-rendered token URLs (`P1`, `RESOLVED`)

- **File / functions:** `MailService::sendVerificationLink()`,
  `sendStaffCredentialsResult()`, `sendStaffPasswordResetResult()`,
  `sendApplicationApproved()`, and `sendAdmissionConfirmed()`.
- **Current behavior:** Although production callers were migrated to secure intents, these
  compatibility APIs still accepted a caller-generated token URL and could render/send it
  through the generic template path.
- **Impact:** Future or legacy feature code could bypass delivery-time token generation and
  reintroduce expired links, secret-bearing queue bodies, and mode-specific behavior.
- **Resolution (2026-10-02):** Compatibility APIs now ignore supplied secret payloads,
  resolve exactly one tenant-owned user, stage the corresponding typed secure intent, and
  dispatch through System Email Mode. The generic template API rejects all secure-intent-only
  template keys. The legacy queued-OTP alias routes through the centralized password-reset
  policy, which now queues a bounded high-priority intent in queue mode. Repository scan finds
  no domain-level direct token issuance or direct secure-template
  call. Verified by email transport, admission delivery, queue policy, authentication, and
  staff communication suites.

#### EMAIL-081 - Windows queue worker does not run while the host is on battery (`P1`, `RESOLVED`)

- **File / function:** `tools/install_email_queue_scheduler.ps1` task settings.
- **Current behavior:** The installer inherits Task Scheduler defaults that prevent the
  worker from starting on battery and stop it when AC power is removed. The task remains
  enabled but enters `Queued`, while its database heartbeat becomes stale and mail waits.
- **Root cause:** Scheduler power conditions were never made explicit for a required
  background delivery service.
- **Resolution (2026-10-02):** The installer now enables start-on-battery and continued
  operation across power changes. Production-readiness auditing enforces both flags and a
  current queue-mode heartbeat. The local task was reinstalled and verified against its
  live database heartbeat.

#### EMAIL-098 - Password-reset OTP bypasses queue mode and exposes script URLs (`P1`, `RESOLVED`)

- **Files / functions:** `includes/Mail/MailService.php`, `includes/AuthService.php`,
  `auth/reset_pass.php`, `auth/verify_reset_otp.php`, `auth/new_password.php`, and `.htaccess`.
- **Current behavior:** Password-reset OTP is forced through request-time SMTP even when the
  installation is configured for queue delivery. Browser navigation also exposes legacy
  `.php` script names throughout the reset flow.
- **Impact:** SMTP latency or provider outages block the public request, queue monitoring does
  not represent reset mail, and implementation details leak into bookmarks and browser history.
- **Resolution (2026-10-03):** Password-reset OTP now follows System Email Mode. Queue mode
  creates a high-priority `AUTH_SEC` outbox row with tenant, user owner, and
  `user_password_reset` business identity; its five-minute expiry is calculated by the database
  clock and checked again by the worker. Clean public routes (`/password-reset`,
  `/password-reset/verify`, and `/password-reset/new-password`) are canonical, while legacy
  links remain compatible and redirect on browser GET requests. Unknown accounts retain a
  neutral response and are not advanced into a usable reset session.
- **Verification:** Covered by `tests/test_password_reset_routes.php`,
  `tests/test_email_queue_policy.php`, `tests/test_auth_email_tenant_scope.php`, and
  `tests/test_email_transport_security.php`.

#### EMAIL-099 - Partially paid invoice resend demands the original total (`P1`, `RESOLVED`)

- **Files / functions:** `FeeInvoiceService::resendInvoiceEmail()`,
  `MailService::sendFeeInvoice()`, and the `fee_invoice` template.
- **Original behavior:** Resending a partially paid invoice passed `total_amount` as the
  amount due, even though SMS and the invoice ledger used the remaining balance.
- **Resolution (2026-10-09):** Resend now uses the authoritative non-negative balance.
  The centralized template shows original invoice amount, paid to date, and balance due
  as separate values. Verified by `tests/test_fee_invoice_resend_amount.php` and
  `tests/test_email_transport_security.php` without sending real email.

#### EMAIL-100 - Fee concession approval assignments do not notify approvers (`P1`, `RESOLVED`)

- **Files / functions:** `FeeExemptionService::request()`,
  `FeeExemptionService::assignApprovers()`, `MailService`, `MailQueue`, and the
  `fee_exemption_approval_request` template.
- **Original behavior:** Creating or reassigning a concession approval saved only the
  in-app assignment. No centralized email intent was created, although the admission UI
  described the action as sending approval to the selected staff.
- **Resolution (2026-10-12):** Initial assignments and newly added/reopened assignees now
  stage a tenant-scoped, idempotent `FINANCE` email in the same transaction as the
  assignment. Queue workers recheck that the request and assignee are still pending before
  delivery. Missing, placeholder, and reserved-domain addresses are skipped explicitly,
  while the UI now accurately describes the control as assignment.
- **Verification:** `tests/test_fee_exemption_workflow.php` passes without external test
  delivery; a rollback-scoped queue test also confirmed worker-time validation for a live
  pending request and assigned approver.

#### EMAIL-101 - Fee concession decisions do not notify the student (`P1`, `RESOLVED`)

- **Files / functions:** `FeeExemptionService::approve()`,
  `FeeExemptionService::reject()`, `MailQueue`, and the `fee_exemption_approved` and
  `fee_exemption_rejected` templates.
- **Original behavior:** Approving or rejecting a concession closed the workflow but did
  not create a student notification, leaving the student unaware of the final decision.
- **Resolution (2026-10-13):** Approval and rejection now stage a tenant-scoped,
  idempotent `FINANCE` decision email in the same transaction as the decision. The queue
  worker revalidates the exact exemption, student owner, tenant, and final status before
  delivery. Missing or invalid student addresses are returned as explicit skipped outcomes.
- **Verification:** `tests/test_fee_exemption_workflow.php`,
  `tests/test_email_queue_policy.php`, and `tests/test_email_transport_security.php` pass
  without external delivery.

#### EMAIL-102 - Post-commit dispatch failure misreports a completed admission (`P1`, `RESOLVED`)

- **Files / functions:** `MailService::dispatchStagedResult()` and provisional admission conversion.
- **Original behavior:** A provisional admission and its transactional email outbox could
  commit successfully, then a worker wake or immediate dispatch exception escaped and made
  the browser report that admission creation failed. Retrying then found the voucher already
  linked, even though the first business transaction had completed.
- **Resolution (2026-10-13):** The centralized staged-dispatch boundary now preserves the
  accepted durable outbox result when post-commit dispatch throws, logs only the safe message
  identity, and leaves delivery to the autonomous worker. Converted-voucher UI now links staff
  directly to the already-created admission instead of showing a generic unavailable warning.
- **Verification:** `tests/test_email_queue_policy.php` and
  `tests/test_provisional_admission_service.php` cover the post-commit boundary and recovery UI.

#### EMAIL-103 - Skipped receipt email is always reported as disabled (`P2`, `RESOLVED`)

- **Files / functions:** `AdmissionFormVoucherService::markPaid()`,
  `FeePaymentService::recordPayment()`, and provisional-admission response messaging.
- **Original behavior:** Every `skipped` result displayed “email delivery is disabled,”
  including vouchers and students with no valid recipient email.
- **Resolution (2026-10-14):** User-facing outcomes now distinguish a missing recipient
  address from a disabled Finance/Admissions email channel while preserving the typed
  centralized delivery result.
- **Verification:** `tests/test_provisional_admission_service.php` covers both disabled
  Finance delivery and a paid voucher with no candidate email (121 checks passed).

#### EMAIL-104 - Payment-confirmation action opens the original challan (`P1`, `RESOLVED`)

- **Files / functions:** `FeePaymentService::recordPayment()`,
  `AdmissionFormVoucherService::markPaid()`, the `payment_confirmation` template, and
  the admission-form printable document.
- **Original behavior:** The “View invoice” action in a payment-received email opened
  the original bank challan, even though the message confirmed a completed payment.
  Admission-form payments also had no professional receipt view because they occur
  before a student invoice and `fee_payments` record exist.
- **Resolution (2026-10-15):** Normal fee-payment emails now link to the exact captured
  payment receipt by payment ID. Admission-form payment emails link to a paid-only,
  token-protected professional receipt while preserving the original challan as a
  separate document. The shared call-to-action is now “View receipt.” No payment,
  invoice, voucher, or audit records are rewritten.
- **Verification:** `tests/test_email_transport_security.php` verifies the rendered
  receipt action and both domain-service URL sources without external delivery.

#### EMAIL-105 - Student portal email changes lack ownership verification (`P1`, `RESOLVED`)

- **Files / functions:** `StudentPortalService`, `student_profile.php`,
  `student_email_change_requests`, `MailService`, and the
  `student_email_change_otp` template.
- **Original behavior:** A student email was read-only in the portal. Allowing a direct
  edit would have enabled an unverified address to replace both the student record and
  login identity without proving inbox ownership or limiting repeated changes.
- **Resolution (2026-10-16):** Students can propose a new address and receive a
  tenant-scoped `AUTH_SEC` OTP through the centralized mail service. The current address
  remains active until the six-digit code succeeds. Codes are password-hashed at rest,
  expire after 10 minutes, permit five attempts, and use request throttles. Successful
  verification atomically synchronizes `users.email` and `students.email`, consumes the
  OTP, records `STUDENT_EMAIL_CHANGED`, and enforces a server-side 24-hour cooldown.
  Failed delivery cancels the candidate request and never changes the active address.
- **Verification:** `tests/test_student_email_change.php`,
  `tests/test_email_transport_security.php`, and the focused student-portal browser
  regression cover tenant isolation, delivery failure, OTP consumption, audit recording,
  cooldown enforcement, rendering, and profile controls without external email delivery.

#### EMAIL-106 - Brevo webhook ID is incorrectly treated as a unique event ID (`P1`, `RESOLVED`)

- **Files / functions:** `MailProviderEventService::ingestBrevo()`,
  `email_provider_events`, and `tests/test_email_provider_events.php`.
- **Original behavior:** Brevo's callback `id` identifies the configured webhook and is
  reused across callbacks. ScholarAIMS stored that value directly in the unique
  `(provider, provider_event_id)` key. Once a `request` or `sent` callback used the key,
  the later `delivered` callback was silently classified as a duplicate. Email Center
  therefore remained at `PROVIDER_ACCEPTED` even when the recipient mailbox had received
  the message.
- **Resolution (2026-10-18):** Provider-event identity is now a deterministic SHA-256
  fingerprint of the webhook ID, application message ID, event type, recipient,
  provider timestamp, provider message ID, and link. Identical retries remain
  idempotent, while different lifecycle callbacks from the same Brevo webhook are
  independently recorded. No schema migration is required because the existing
  100-character event-ID column accepts the 64-character fingerprint.
- **Verification:** The provider-event regression now sends `request`, `delivered`,
  late `sent`, unsubscribe, and complaint callbacks with the same Brevo webhook ID;
  it proves delivery is recorded, exact replays are ignored, and terminal delivery
  cannot regress. The focused provider-event and email-transport security suites pass.

#### EMAIL-107 - FastCGI can hide Brevo's bearer header from the webhook endpoint (`P1`, `RESOLVED`)

- **Files / functions:** `.htaccess`, `api/email_provider_webhook.php`,
  `MailProviderEventService::requestAuthorization()`, and
  `tests/test_email_provider_events.php`.
- **Original behavior:** The callback endpoint authenticated only from
  `$_SERVER['HTTP_AUTHORIZATION']`. Apache/LiteSpeed CGI and FastCGI deployments can
  expose the same incoming header as `REDIRECT_HTTP_AUTHORIZATION` or only through the
  request-header API. Valid Brevo callbacks could therefore receive `401` before their
  delivery event reached the lifecycle service.
- **Resolution (2026-10-18):** The web-server rule now forwards Authorization for the
  webhook endpoint. PHP resolves the direct server variable first, then the redirected
  variable, then a case-insensitive `getallheaders()` fallback. The existing constant-time
  bearer-token comparison remains unchanged and no token is logged or returned.
- **Verification:** The focused provider-event suite verifies all three header sources,
  bearer rejection, same-webhook multi-event handling, exact replay idempotency, and
  terminal lifecycle protection.

#### EMAIL-108 - Edge proxies can still discard the Brevo Authorization header (`P1`, `RESOLVED`)

- **Files / functions:** `InstitutionService::connectBrevoWebhook()`,
  `MailProviderEventService::requestAuthorization()`, and
  `tests/test_email_provider_events.php`.
- **Production evidence:** A new SMTP diagnostic created after EMAIL-107 was deployed
  reached `provider_accepted` but no provider event was recorded and the delivered total
  remained zero. This isolated the remaining failure to the hosted callback boundary.
  Brevo stops retrying most webhook callbacks after a `4xx`, so a proxy-stripped bearer
  header permanently loses that delivery event.
- **Resolution (2026-10-18):** Webhook registration now supplies the same random secret
  through Brevo's supported `X-ScholarAIMS-Webhook-Token` custom header in addition to
  bearer authentication. The callback accepts either header using the existing
  constant-time token comparison. This avoids server-specific Authorization forwarding
  without weakening authentication or logging the secret.
- **Verification:** Provider-event tests cover direct and case-insensitive custom-header
  resolution as well as the existing direct, redirected, and request-header bearer paths.
  The transport-security source guard requires the proxy-safe header on future webhook
  registrations. Production must reconnect the Brevo webhook once and send a new
  diagnostic because previously discarded provider events are not replayed.

#### EMAIL-109 - Email Center hides callback failures and displays mixed clocks (`P1`, `RESOLVED`)

- **Evidence:** A newly accepted SMTP diagnostic displayed `created_at` as `16:27:39`
  but `processed_at` as `11:27:43`, while its final state remained
  `provider_accepted` and the delivered counter stayed at zero. The five-hour
  inversion is the UTC/PKT offset.
- **Root cause:** Worker-created lifecycle `DATETIME` values can be UTC while
  `created_at` is returned in the active MySQL session timezone. Email Center rendered
  both values without detecting the impossible `processed_at < created_at` ordering.
  It also had no durable, privacy-safe evidence that an authenticated Brevo callback
  reached the portal.
- **Resolution (2026-10-18):** Email Center normalizes only impossible backwards
  lifecycle timestamps using the active database UTC offset, leaving already-consistent
  rows untouched. The authenticated webhook boundary now records only an allowlisted
  result and UTC receipt time (never payload, recipient, token, or provider identifiers),
  and Email Center displays that callback health.
- **Verification:** The focused provider-event test covers the health record and the
  mixed-clock regression. Final production closure still requires one live Brevo callback.

#### EMAIL-110 - Brevo callback correlation fails when header casing changes (`P1`, `RESOLVED`)

- **Evidence:** Brevo reported the SMTP diagnostics as delivered and its outbound webhook
  as delivered, while ScholarAIMS kept the same messages at `provider_accepted`. A second
  production test after deploying the initial correction and reconnecting Brevo reproduced
  the same result, confirming a callback race remained.
- **Root cause:** Callback parsing required the exact JSON key `X-Mailin-custom`, even
  though intermediary/provider serialization can change header-key casing. The SMTP
  response parser also missed Brevo's `queued as <id>` response, leaving no stored
  provider identifier for safe fallback correlation. Reconnecting reused the existing
  webhook secret, so a secret exposed during diagnosis was not rotated.
- **Resolution (2026-10-18):** Brevo callback header lookup is case-insensitive. When the
  application UUID is absent, correlation may fall back to one unique stored provider
  message ID only when the callback recipient matches; ambiguous or cross-tenant matches
  fail closed. SMTP now captures Brevo queue IDs, provider IDs are canonicalized, and
  every connector reconnection generates a new webhook secret while retaining rollback
  compensation for persistence failure. If a callback races the local provider-ID write
  and contains no custom header, one final fallback requires an exact recipient, exact
  subject, and exactly one eligible message created within 30 seconds of the provider
  event. Any malformed custom identity, duplicate candidate, or provider-ID ambiguity
  still fails closed.
- **Verification:** `tests/test_email_provider_events.php` covers lowercase custom-header
  input, provider-ID and narrow event-time fallback, recipient mismatch, ambiguity-safe
  resolution, replay idempotency, and lifecycle updates. `tests/test_installation_email_settings.php` guards
  reconnection-time token rotation, while `tests/test_email_transport_security.php`
  guards Brevo queue-ID parsing. Production must deploy this change, reconnect once to
  rotate the exposed secret, then send one new diagnostic for final live confirmation.

#### EMAIL-111 - Direct SMTP webhook delivery updates only the secondary provider status (`P1`, `RESOLVED`)

- **Production evidence:** The diagnostic created at 17:48 remained visibly
  `provider_accepted`, while the deployment health probe confirmed an authenticated,
  correlated provider event was recorded at 17:48:57 PKT. Production contained 12
  provider events in the preceding 24 hours, proving the remaining defect was after
  ingestion rather than URL, authentication, deployment, or correlation.
- **Root cause:** `MailProviderEventService::applyLifecycle()` updated the canonical
  `email_queue.status` for queued mail, but its direct-mail branch updated only
  `email_logs.provider_status`. Email Center deliberately renders and counts
  `email_logs.status`, so direct transport diagnostics could never leave
  `provider_accepted` even after a recorded delivery callback. The regression suite
  asserted only the queued lifecycle and therefore missed the direct-mail path.
- **Resolution (2026-10-18):** Provider callbacks now transition both the canonical log
  status and the secondary provider status with the same terminal-state protections.
  The provider-event regression includes a log-only SMTP diagnostic and proves its
  canonical status, provider status, and delivery timestamp all become `delivered`.
  Migration `m222` repairs existing direct log rows that already have an immutable
  recorded Brevo delivery event, including the production diagnostic used to reproduce
  the defect.

#### EMAIL-112 - Lifecycle transfer fee overrides lacked license-owner verification (`P1`, `RESOLVED`)

- **Requirement:** Shift and technology transfer fees shown in Admission Lifecycle must
  be editable for an individual transfer only after a verification code is delivered to
  the registered portal-license email.
- **Resolution (2026-10-18):** Both lifecycle transfer forms now expose an Edit action
  only when a valid registered license email is available. The action sends a six-digit,
  five-minute OTP through the centralized `AUTH_SEC` email policy. The challenge is
  hashed in the session and bound to institution, signed-in actor, admission, and
  transfer type, with database-backed request throttling and three verification attempts.
  The authoritative transfer service rejects every changed fee—including a zero-fee
  waiver—without the scoped OTP, consumes the challenge only after a successful commit,
  and records the configured and authorized amounts in the immutable transfer audit.
- **Policy:** The expiring template is registered as immediate delivery so queue mode
  cannot deliver a stale five-minute code; disabled/log-only transport cannot unlock the
  editor. No OTP, license email, or full rendered message is written to application logs.
- **Verification:** `tests/test_lifecycle_transfer_vouchers.php` proves missing-OTP
  rejection, OTP-authorized shift and technology amounts, challenge consumption,
  unchanged policy-fee behavior, voucher lifecycle integrity, tenant scope, and audit
  evidence. The centralized email transport security suite and template render check
  also pass.

#### EMAIL-113 - Exceptional fee-payment OTP targeted the license owner instead of the acting staff member (`P2`, `RESOLVED`)

- **Problem:** An account officer collecting more than the selected voucher balance
  had to obtain the verification code from the portal-license email, even though the
  challenge was already bound to the signed-in actor.
- **Resolution (2026-10-22):** The recipient is now resolved from the canonical
  tenant-scoped `users` row for the signed-in non-student/non-parent actor. Blocked or
  departed staff and invalid email addresses fail closed. The controller supplies only
  the authenticated user ID; a session/browser email cannot select the recipient.
- **Policy:** Delivery still uses the centralized immediate `AUTH_SEC` template. Queue
  context records the user recipient owner and an institution/actor/invoice business
  identity. The five-minute hashed, actor-bound, invoice-bound challenge, request
  throttling, attempt limit, and post-commit consumption remain unchanged.
- **Verification:** `tests/test_fee_payment_service_extraction.php` proves the logged-in
  staff recipient selection and cross-tenant failure, while the complete payment suite
  passes 231 checks.

#### EMAIL-114 - Fee lifecycle notifications excluded the responsible guardian (`P1`, `RESOLVED`)

- **Problem:** Payment confirmations and final concession decisions addressed only the
  student account, even when a parent or guardian was responsible for the fee.
- **Resolution (2026-10-26):** Students now retain an optional validated guardian email.
  Payment and concession services create a separate guardian outbox message, suppress an
  address identical to the student's, and preserve separate delivery outcomes.
- **Policy:** Guardian mail uses `recipient_owner_type=student_guardian`, the tenant-scoped
  student ID, and a role-specific idempotency key. Business data and both outbox records
  commit in one transaction; dispatch occurs only after commit. The worker rechecks the
  current guardian address, tenant, student status, and payment/concession business state
  before delivery. No CC/BCC or direct transport call is used.
- **Verification:** `tests/test_fee_payment_service_extraction.php` passed 239 checks,
  `tests/test_fee_exemption_workflow.php` passed end to end, and
  `tests/test_email_queue_policy.php` plus `tests/test_email_transport_security.php`
  passed. No real provider recipient was used.

---

## 4. Current Flow Classification

This classification records the audited behavior, not the desired design.

| Flow | Audited behavior | System mode respected? | Principal issue |
| :--- | :--- | :---: | :--- |
| Authentication verification / OTP / password change | Verification uses secure intent; password-reset OTP uses a bounded high-priority queue in queue mode; session/backup OTP remains immediate; notices use transactional outbox | Yes | Tenant-scoped; failed resend preserves prior usable secret |
| Staff credentials / password reset | Delivery-time secure intent with hashed expiring token | Yes | Tenant-scoped; no token or rendered link is stored in the outbox |
| Fee invoice / payment confirmation | Transactional outbox plus typed business state; separate student and guardian recipients | Yes | Provider acceptance and recipient delivery remain distinct; ownership is revalidated |
| Fee concession approval and decision | Transactional outbox for approver assignments and separate student/guardian decisions | Yes | Pending assignments and final owned recipients are revalidated at delivery |
| Registration received / rejection | Transactional outbox with exact post-commit dispatch | Yes | Typed lifecycle and tenant ownership enforced |
| Admission approved | Delivery-time secure intent | Yes | User and admission eligibility rechecked before delivery |
| Provisional reserved / admission confirmed | Transactional outbox; final credentials use secure intent | Yes | Reservation and account state commit with the outbox intent |
| Library due/overdue/reservation | Central route with current-state revalidation | Yes | Business timestamps change only on provider acceptance |
| Custom notification | Central wrapper requiring tenant ownership | Yes | Legacy boolean wrapper remains for compatibility |
| Email Center test | Centralized deployment diagnostic | Yes | Dedicated permission, throttling, safe errors, and audit identity |
| Retry/rebuild | Exact message correlation; secure legacy mail becomes fresh intent | Yes | Permanent, expired, uncertain, and exhausted rows cannot be retried |
| Central license service: license issuance | Separate encrypted outbox plus license-owned Brevo HTTPS worker | Separate policy | Hosted migration/live lifecycle proof still required |
| Central license service: expiry reminders | Idempotent outbox staging with catch-up thresholds and provider events | Separate policy | Hosted cron/concurrency proof still required |

There is no general user-facing scheduled-email feature. Existing delayed behavior
mainly consists of retry `scheduled_at` timestamps and separately scheduled business
tasks that then invoke the mail system.

### 4.1 Service boundary rule

ScholarAIMS has two distinct email ownership boundaries:

1. **Customer portal installations:** Institution-facing operational mail must use the
   customer portal's centralized `MailService`, tenant scoping, System Email Mode,
   outbox/queue, and customer-node worker.
2. **Central license service:** License issuance, activation-secret delivery, renewal,
   and expiry reminders belong only to the independently hosted service at
   `https://scholaraims.pro/`. It requires its own centralized mail adapter, queue/outbox,
   worker, configuration, audit records, provider events, and operational controls.

No email row, provider credential, worker, retry action, or configuration value may
cross between these services. Shared security standards and test expectations are
acceptable; shared runtime state and customer-portal delivery dependencies are not.

---

## 5. Mandatory Target Architecture

All new and remediated email flows must follow this sequence:

```text
Controller / Job / Domain Event
        |
        v
Domain Service validates tenant, recipient, business object, and authorization
        |
        v
Central MailService creates immutable message_id and resolves explicit policy
        |
        +--> MAIL_MODE=log   -> safe simulated event; no provider delivery
        |
        +--> MAIL_MODE=sync  -> transport attempt with typed result
        |
        +--> MAIL_MODE=queue -> transactional outbox row in same business transaction
                                      |
                                      v
                         supervised worker claims with atomic lease
                                      |
                                      v
                     centralized transport/provider adapter sends
                                      |
                                      v
                     attempt + provider acceptance recorded
                                      |
                                      v
                    signed provider webhook updates delivered,
                    deferred, bounced, blocked, or complained
```

### 5.1 One public entry point

- Domain code calls only the centralized `MailService` contract.
- Controllers remain thin and never render templates, write queue rows, or instantiate transport.
- Templates never send mail or query business data.
- Queue workers call the same policy/transport layer; they do not duplicate delivery rules.
- Direct SMTP/provider use is prohibited outside the transport adapter and the explicitly
  isolated transport-diagnostic action.

For `license_server/`, "centralized `MailService`" means a license-server-owned
equivalent inside that independent deployment. It does not mean importing or calling
the customer portal's mail service.

### 5.2 Explicit policy, never implicit priority

Every mail type must have a registered policy containing:

- Template key and owning domain.
- Required `institution_id` policy.
- Channel toggle.
- Allowed modes (`sync`, `queue`, `log`).
- Business priority, independent of delivery mode.
- Expiry/security classification.
- Retry class and maximum attempts.
- Retention/redaction class.
- Required business-object reference.

No caller may force immediate or queued delivery. Security mail exceptions must be
named and reviewed; using `priority=high` is not an acceptable mode override.

### 5.3 Canonical delivery states

Use exact, non-overlapping meanings:

| State | Meaning |
| :--- | :--- |
| `requested` | Business flow requested a message. |
| `simulated` | Log mode accepted it without real delivery. |
| `queued` | Durable outbox/queue record committed. |
| `processing` | Worker holds a valid lease. |
| `provider_accepted` | SMTP/API provider accepted responsibility. |
| `delivered` | Provider delivery event confirms recipient delivery. |
| `deferred` | Provider indicates a temporary delay. |
| `failed` | A retryable application/transport attempt failed. |
| `dead_letter` | Retry policy is exhausted or failure is permanent. |
| `bounced` | Provider reports a bounce. |
| `blocked` | Provider/policy blocked delivery. |
| `canceled` | An authorized policy canceled the message before provider acceptance. |
| `expired` | Secure or time-sensitive message became invalid before sending. |

Never label `queued` or `provider_accepted` as `sent`/`delivered` in business data or UI.

### 5.4 Transactional outbox and idempotency

- Persist the email request inside the same transaction as its business event.
- Generate one immutable application `message_id` before queueing.
- Require an idempotency key derived from tenant, message type, business object, and event.
- Store every attempt separately; never overwrite the only evidence of prior attempts.
- Protect claims with atomic leases and compare-and-set state transitions.
- Reconcile uncertain provider outcomes before resending.

### 5.5 Tenant and permission rules

- Every tenant email record, query, update, worker claim, retry, template override,
  metric, and provider event must be scoped by `institution_id`.
- System-level mail must use an explicit system scope, never a nullable tenant as shorthand.
- Email Center actions require dedicated permissions and CSRF protection.
- Provider credentials are installation secrets. They may be edited only by the
  installer-created installation owner (`super_admin`) through the protected System
  Email Setup UI, are encrypted at rest, and are never redisplayed. Other tenant roles
  cannot edit or test transport. Managed deployments may set
  `MAIL_CONFIG_LOCKED=true` to disable GUI transport changes completely.

### 5.6 Secure and expiring messages

- Do not store raw reset/setup/approval tokens in rendered queue bodies.
- Prefer single-use token references and render/regenerate the link at send time.
- A worker must check expiry immediately before provider submission.
- Expired mail transitions to `expired`, not silently `canceled` or `sent`.
- Logs and exceptions must never contain tokens, credentials, authorization headers,
  SMTP AUTH values, complete sensitive URLs, or full private message bodies.

### 5.7 Worker and retry requirements

- Production must have a supervised runner independent of web requests.
- Deployments must verify worker health, schedule, queue connection, and heartbeat.
- Retry only transient failures, with bounded exponential backoff and jitter.
- Permanent failures go directly to dead letter with a safe reason code.
- Queue fairness must prevent normal/low priority starvation.
- Alerts must cover oldest queued age, depth, failure rate, dead letters, worker heartbeat,
  provider rejection rate, and delivery latency percentiles.

### 5.8 Provider integration requirements

- Use a maintained MIME/SMTP or provider SDK; do not extend the custom protocol client.
- Enforce TLS peer verification, timeouts, response-code parsing, and safe connection cleanup.
- Persist safe provider message IDs, never credentials or authentication commands.
- Verify provider webhook signatures and process events idempotently.
- Maintain SPF, DKIM, DMARC, sender-domain verification, IP policy, quotas, and rate limits
  as deployment checks rather than assumptions in application code.

### 5.9 Template requirements

- Every template has a stable key, subject, ownership domain, required-data schema,
  plain-text fallback, and HTML output.
- Escape user-controlled values by default. Any trusted HTML field needs a documented allowlist.
- Templates contain no database queries, delivery decisions, or secret logging.
- Preview uses synthetic/redacted data and never queues or sends mail.
- Links use validated canonical application URLs, never request-derived host headers.

---

## 6. Prohibited Patterns

Future code review must reject these patterns outside approved infrastructure adapters:

```text
new SmtpClient(...)
mail(...)
MailQueue::enqueue(...) from domain/controller code
MailQueue::processPending(...) from page-load JavaScript or ordinary controllers
queueTemplate(...) used to override System Email Mode
priority === high used to force immediate delivery
send(), queue(), later(), dispatch() called directly by feature code
email_sent = 1 immediately after queue insertion
catch (...) { queue the same invalid input }
logging SMTP commands, credentials, authorization headers, tokens, or full message bodies
using recipient + subject + timestamp as message identity
using nullable institution_id as a system-mail marker
```

Equivalent calls introduced by future frameworks, providers, or SDKs are also prohibited.

---

## 7. Mandatory Test Matrix for Every Email Change

At minimum, each new or modified email type must prove:

- [x] Correct tenant can request it; another tenant cannot read, send, retry, or inspect it.
- [x] `MAIL_MODE=sync` follows the registered policy.
- [x] `MAIL_MODE=queue` creates one durable message and a worker sends it once.
- [x] `MAIL_MODE=log` performs no network delivery and records a simulated event.
- [x] Disabled SMTP cannot produce `provider_accepted` or `delivered`.
- [x] Channel-disabled behavior is explicit and does not become false success.
- [x] Invalid recipient/template data never enters retry processing.
- [x] Transient provider failure retries with bounded backoff.
- [x] Permanent provider failure becomes dead letter without repeated attempts.
- [x] Worker crash after provider submission does not duplicate delivery.
- [x] Concurrent workers cannot claim the same message.
- [x] Queue timing behaves identically across CLI, web, and database clocks.
- [x] Secrets, tokens, rendered private bodies, and AUTH commands do not appear in logs.
- [x] Raw transport/provider errors never reach browser/API responses.
- [x] Expiring links remain valid at delivery and expire predictably.
- [x] Generated action URLs preserve query parameters and are escaped exactly once.
- [x] Template button URLs reject unsafe schemes and unapproved external hosts.
- [x] Unknown channel names and invalid/missing modes fail closed.
- [x] Security-token resend failure does not invalidate the last usable token prematurely.
- [x] Recipient ownership and business-object validity are rechecked before delayed delivery.
- [x] Business records distinguish queued, provider accepted, delivered, and failed.
- [x] Provider webhook replay is idempotent and tenant-safe.
- [x] Retention cleanup redacts/deletes data without breaking aggregate audit history.
- [x] Email Center metrics exactly match canonical lifecycle records.
- [x] Worker installation and heartbeat are verified in release/staging checks.
- [x] License issuance/reminder flows use the approved transport, typed states, and idempotency.
- [x] SMTP authentication cannot occur until verified TLS is active on every supported port.

Tests must use `DEV_TEST_`, `E2E_TEST_`, or `RELEASE_TEST_` data and clean it up.
No test may send to a real personal recipient or production provider account.

---

## 8. Required Development and Review Procedure

For every future email change, the implementing agent/developer must include this in
the completion report:

1. **Inventory:** Every controller, service, job, template, queue operation, and provider
   path added or changed.
2. **Policy:** Registered message type, mode behavior, priority, expiry, retry, and retention.
3. **Tenant boundary:** How `institution_id` is resolved and enforced at every state transition.
4. **Transaction boundary:** Whether outbox creation commits atomically with the business event.
5. **State semantics:** Exact meaning of every returned status and updated business field.
6. **Secret handling:** Proof that credentials, tokens, and private bodies are redacted.
7. **Operational path:** Worker/scheduler behavior, retry wake-up, metrics, and alerts.
8. **Verification:** Named tests actually executed, their results, and any untested limitation.
9. **Issue register:** Update the relevant `EMAIL-NNN` status here; do not delete historical findings.

A change must not be described as complete merely because template rendering succeeds,
the queue insert succeeds, SMTP accepts a message, or a unit test mocks delivery.

---

## 9. Recommended Remediation Order

1. **Contain credential exposure:** redact transport errors, rotate the SMTP key, and
   purge leaked authentication data.
2. **Stop false success:** correct SMTP-disabled and delivery-state semantics.
3. **Restore critical mail:** fix secure admission delivery and establish a durable worker.
4. **Centralize policy:** eliminate direct mode overrides and enforce one public mail API.
5. **Fix time and retries:** standardize UTC, wake due work, classify provider errors.
6. **Introduce message identity/outbox:** correlation, idempotency, attempt history, and atomicity.
7. **Harden tenants and permissions:** remove nullable tenant shortcuts and global-setting exposure.
8. **Add provider events:** distinguish provider acceptance from actual delivery/bounce.
9. **Apply retention:** redact bodies/tokens and clean expired data.
10. **Close the test matrix and release checks.**

---

## 10. Audit Limitations

- No application code was modified as part of the audit that produced these findings.
- No SMTP authentication or real email send was performed during that audit.
- Provider dashboard state, Brevo account ownership, exact authorized-IP list, SPF,
  DKIM, DMARC, reputation, and recipient-server behavior require external verification.
- Historical database counts are evidence snapshots and can change as the system runs.
- Each issue must be revalidated against the then-current working tree before remediation.
