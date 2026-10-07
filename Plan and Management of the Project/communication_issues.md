# ScholarAIMS Communication System: Unified Issue Register and Fix Guide

> **Mandatory scope:** Read this document together with `email_issues.md` and
> `sms_issues.md` before changing email, SMS, WhatsApp, notifications, provider
> callbacks, queues, workers, templates, or communication administration.

## 1. Purpose

This register joins the cross-channel defects that are difficult to see when email
and messaging are reviewed separately. It covers controllers, service boundaries,
durable outboxes, workers, provider lifecycle updates, administrative screens,
permissions, credentials, and deployment operations.

The channel-specific registers remain authoritative for detailed historical work.
This file is the release-facing list of unresolved or newly rediscovered risks.

### Status and severity

- `OPEN`: confirmed in current code and not yet fixed.
- `IN PROGRESS`: implementation has started but is not fully verified.
- `RESOLVED`: fixed and covered by proportional tests.
- `P0`: unauthorized sending, cross-tenant exposure, message loss/duplication, or
  false final delivery.
- `P1`: major reliability, queue delay, policy bypass, or operational failure.
- `P2`: reporting, maintainability, scalability, or observability weakness.

## 2. The 16 Confirmed Cross-Channel Issues

### COMM-001 - Monitoring permission can send arbitrary communications (`P0`, `RESOLVED`)

- **Location:** `api/send_custom_sms.php`; `SmsService::sendCustomMessage()`.
- **Current behavior:** either `announcements` or `sms_monitoring` authorizes the
  compose endpoint, while that endpoint can send SMS, WhatsApp, and email.
- **Root cause:** a read/diagnostic permission was reused as a sending permission.
- **Fix guide:** require the existing `announcements` permission for compose/send;
  keep `sms_monitoring` read-only; add endpoint tests for monitor-only users.

### COMM-002 - SMS Monitor permission includes destructive queue administration (`P0`, `RESOLVED`)

- **Location:** `student_management/sms_debug.php`;
  `SmsService::executeDebugAction()`.
- **Current behavior:** a user who can view monitoring can pause delivery, retry all
  failures, cancel pending messages, and redact history by calling hidden actions.
- **Root cause:** UI visibility and backend authority share one broad permission.
- **Fix guide:** keep monitor reads under `sms_monitoring`, require installation-owner
  authority for mutations, retain CSRF, rate-limit bulk actions, and audit every action.

### COMM-003 - Queued channel can be delivered through the wrong gateway (`P0`, `RESOLVED`)

- **Location:** `MessagingQueueService::enqueue()` and
  `SmsService::processSmsQueue()`.
- **Current behavior:** a row stores its channel but dispatch selects the institution's
  current gateway. A settings change between enqueue and delivery can route an old
  WhatsApp/SMS message through a different provider.
- **Root cause:** the outbox does not persist an immutable dispatch-policy snapshot.
- **Fix guide:** store provider, provider account/config version, sender identity, and
  channel on enqueue; dispatch only from that snapshot; cancel/rebuild incompatible rows.
- **Resolution:** migration `m141` adds an encrypted, fingerprinted provider snapshot;
  dispatch fails closed when the snapshot is missing, corrupt, or mismatched.

### COMM-004 - Provider reconciliation uses today's credentials, not send-time identity (`P1`, `RESOLVED`)

- **Location:** `SmsService::reconcileProviderStatuses()`.
- **Current behavior:** accepted rows are queried using the currently selected gateway,
  current mode, and current credentials.
- **Root cause:** provider account identity is not retained per queue row.
- **Fix guide:** persist provider/account/config version with each accepted message and
  resolve archived credentials safely until the message reaches a terminal state.
- **Resolution:** reconciliation now decrypts the immutable row snapshot and uses the
  original endpoint, account, sender, and credential identity.

### COMM-005 - Accepted SMS Gate messages can be polled forever (`P1`, `RESOLVED`)

- **Location:** `SmsService::reconcileProviderStatuses()`.
- **Current behavior:** every accepted nonterminal row becomes eligible again after 30
  seconds with no attempt cap, progressive backoff, or expiry.
- **Root cause:** provider acceptance is treated as an endlessly pollable state.
- **Fix guide:** add reconciliation attempts, `next_reconcile_at`, exponential backoff,
  and a terminal `delivery_unknown` policy after a configurable window.
- **Resolution:** migration `m142` and `SmsService` add bounded attempts, progressive
  backoff, due scheduling, immutable failure events, and a terminal uncertain state.

### COMM-006 - Email queue has no tenant fairness (`P1`, `RESOLVED`)

- **Location:** `MailQueue::claimPending()`.
- **Current behavior:** a global FIFO/priority claim can let one tenant's bulk workload
  consume the worker batch and delay every other institution.
- **Root cause:** queue ordering has no per-tenant round-robin or quota.
- **Fix guide:** claim a bounded number per institution per cycle, then fill spare
  capacity; expose per-tenant oldest-due age and queue depth.
- **Resolution:** eligible rows are ranked per institution and claimed in round-robin
  order while retaining each tenant's schedule/priority order.

### COMM-007 - Every queued email can trigger a worker wake process (`P1`, `RESOLVED`)

- **Location:** `MailService::triggerQueueWorker()` and queue send path.
- **Current behavior:** bulk enqueue operations repeatedly invoke a scheduled task or
  detached PHP process even when a worker is already active.
- **Root cause:** wake-up is coupled to each producer call instead of being coalesced.
- **Fix guide:** use one scheduler as the source of truth or a database wake lease with
  a short debounce; producers should only enqueue and optionally signal once.
- **Resolution:** migration `m145` adds a database-clock wake lease; burst producers now
  coalesce into one scheduler/process signal per debounce window.

### COMM-008 - Brevo complaint/unsubscribe events corrupt delivery truth (`P1`, `RESOLVED`)

- **Location:** `MailProviderEventService::applyLifecycle()`.
- **Current behavior:** `spam` and `unsubscribed` are mapped to `bounced` and trigger
  business-delivery failure even if the email was already delivered.
- **Root cause:** delivery, complaint, and subscription lifecycles share one status.
- **Fix guide:** keep delivery status monotonic; record complaint/suppression as separate
  fields/events; suppress future mail without rewriting historical delivery.
- **Resolution:** migration `m143` separates compliance state from delivery state;
  delivered records stay delivered when complaint or unsubscribe events arrive.

### COMM-009 - Provider-accepted email may never reach a final state (`P1`, `RESOLVED`)

- **Location:** email queue, provider webhook, and Email Center health logic.
- **Current behavior:** generic SMTP and missed/disabled Brevo webhooks leave messages
  `provider_accepted` forever, while backlog health mainly considers pending work.
- **Root cause:** no final-state timeout or explicit tracking capability model.
- **Fix guide:** mark transports as tracked/untracked, age accepted rows, reconcile when
  supported, and display `accepted_unconfirmed` instead of implying final delivery.
- **Resolution:** migration `m146` snapshots tracking capability. Untracked SMTP
  acceptance becomes terminal `sent`; webhook-tracked acceptance receives a 72-hour
  deadline and becomes `uncertain` without a final provider event.

### COMM-010 - Email audit creates duplicate lifecycle rows and stale attempts (`P1`, `RESOLVED`)

- **Location:** `MailQueue::processPending()` and `MailLogger`.
- **Current behavior:** enqueue/processing/completion can insert separate log rows for one
  message; interrupted attempts may remain `processing` after lease recovery.
- **Root cause:** insert-based logging and transition-based logging both own lifecycle state.
- **Fix guide:** enforce one log row per `(institution_id, message_id)`, upsert/transition
  it, and close orphan attempts during lease recovery.
- **Resolution:** migration `m144` consolidates legacy duplicates and enforces one audit
  row per tenant/message. Logging now upserts, lease recovery closes stale attempts, and
  verified reconciliation can finalize attempts recovered as uncertain.

### COMM-011 - Messaging settings save can partially commit (`P1`, `RESOLVED`)

- **Location:** `InstitutionService::updateSmsSettings()`.
- **Current behavior:** gateway settings can save before policy settings fail, leaving a
  configuration that the UI reports as unsuccessful but is partly active.
- **Root cause:** related updates are not one database transaction.
- **Fix guide:** validate first, begin one transaction, update all rows, commit once,
  then clear caches and write the audit entry.
- **Resolution:** gateway, channel, credentials, throttling, consent, quota, country,
  timezone, and quiet-hour policy now persist in one SQL update.

### COMM-012 - Email template and transport save is not atomic (`P1`, `RESOLVED`)

- **Location:** `InstitutionService::updateSmtpSettings()`.
- **Current behavior:** templates commit before transport settings; transport failure
  returns an error after template changes are already durable.
- **Root cause:** nested independent transactions model one UI save as two operations.
- **Fix guide:** validate both sections before writing and use one owning transaction,
  or expose two clearly independent save commands in the UI/API.
- **Resolution:** `updateSmtpSettings()` now owns one transaction across template and
  transport persistence; the template helper no longer commits independently.

### COMM-013 - Custom email lacks request idempotency and endpoint throttling (`P1`, `RESOLVED`)

- **Location:** `SmsService::sendCustomMessage()` email branch and
  `api/send_custom_sms.php`.
- **Current behavior:** SMS/WhatsApp uses a compose idempotency key, but email ignores it;
  repeated clicks/retries can produce duplicate mail and there is no route rate limit.
- **Root cause:** the multi-channel endpoint applies different safety controls per branch.
- **Fix guide:** validate the request key for every channel, pass it into centralized email
  context, enforce an institution/user rate limit, and return the canonical message ID.
- **Resolution:** the endpoint is throttled and every channel forwards the validated request
  key. Synchronous custom email now stages through the existing unique-key outbox, dispatches
  that durable row, and reloads its canonical terminal state; replays reuse the original
  message without another provider submission.

### COMM-014 - Live SMS test bypasses durable communication history (`P1`, `RESOLVED`)

- **Location:** `SmsService::runLiveTest()` and Institution Profile test action.
- **Current behavior:** the test calls the provider directly and returns acceptance but
  creates no durable queue, attempt, or provider-reconciliation record.
- **Root cause:** diagnostics bypass the normal outbox lifecycle.
- **Fix guide:** enqueue a typed diagnostic message with strict rate limits, or write a
  dedicated immutable diagnostic-attempt record with provider identity and outcome.
- **Resolution:** live tests now create a typed `diagnostic` outbox row with an encrypted
  provider snapshot, policy checks, delivery events, and reconciliation identity. The
  installation-owner endpoint permits only three attempts per ten minutes.

### COMM-015 - Linux GUI installs do not provision autonomous workers (`P1`, `RESOLVED`)

- **Location:** worker installation tooling.
- **Current behavior:** checked-in installers target Windows Task Scheduler; Linux/shared
  hosting still requires manual cron knowledge, so queue mode can silently stall.
- **Root cause:** deployment automation does not cover the product's GUI-install model.
- **Fix guide:** add an installer health screen plus generated cron/systemd instructions,
  a signed loopback runner where appropriate, and fail readiness when no heartbeat exists.
- **Resolution:** fresh Linux installs now attempt verified user-crontab registration for
  both autonomous workers through the packaged `install_queue_workers.sh`. Hosts that
  disable `exec` or `crontab` receive an explicit post-install warning instead of a false
  ready state; existing worker-health views expose heartbeat failure after setup.

### COMM-016 - Email Center history is capped and paginated in the browser (`P2`, `RESOLVED`)

- **Location:** `EmailCenterService::activity()` and `email_center.js`.
- **Current behavior:** only the newest 500 records can be loaded; search and paging operate
  on that subset, making older records effectively unreachable.
- **Root cause:** server-side pagination was replaced by a fixed bulk fetch.
- **Fix guide:** implement cursor or offset pagination with server-side status/search
  filters and return `total`, `page`, and `per_page` metadata.
- **Resolution:** the activity API now builds one tenant-scoped, correlated queue/log stream
  and applies search, grouped status filters, `LIMIT`, and `OFFSET` in SQL. The UI requests
  each page and uses returned total/page metadata, so records beyond the old 500-row cap
  remain searchable and reachable.

## 3. New Deep-Scan Findings

### COMM-017 - Email Center mutations accept GET without CSRF or throttling (`P0`, `RESOLVED`)

- **Location:** `student_management/email_center.php`.
- **Current behavior:** `action` may come from GET or POST. The switch invokes processing,
  retry, retry-all, and cancellation regardless of HTTP method, while CSRF and rate limits
  only execute for POST.
- **Root cause:** read and mutation actions share one dispatcher without a method policy.
- **Fix guide:** explicitly classify mutating actions, reject non-POST with HTTP 405, run
  CSRF and throttling before dispatch, and add route-level regression tests.

### COMM-018 - Messenger UI is rendered for every authenticated portal user (`P1`, `RESOLVED`)

- **Location:** shared navbar/footer and compose modal.
- **Current behavior:** the Messenger button, recipient search, and composer are included
  globally even for roles that cannot send.
- **Root cause:** presentation is not conditioned on the sending permission.
- **Fix guide:** render and initialize Messenger only for `announcements` users; keep the
  backend check authoritative; return 403 for all other roles.

### COMM-019 - Custom email reports provider acceptance as “sent” (`P1`, `RESOLVED`)

- **Location:** `SmsService::sendCustomMessage()`.
- **Current behavior:** `provider_accepted` is collapsed into `sent` for the response text.
- **Root cause:** the API response uses a two-state success model for a multi-stage lifecycle.
- **Fix guide:** return `queued`, `provider_accepted`, or `delivered` unchanged and use
  accurate user-facing language.

### COMM-020 - SMS reconciliation chooses Twilio credentials using global mode (`P0`, `RESOLVED`)

- **Location:** `SmsService::reconcileProviderStatuses()`.
- **Current behavior:** it chooses SMS versus WhatsApp credentials from the institution's
  current `messaging_mode`, not the accepted row's `messaging_mode`.
- **Root cause:** the reconciliation SELECT omits channel and account identity.
- **Fix guide:** select and use row-level channel/provider/config snapshot; never infer a
  past delivery identity from mutable global settings.

### COMM-021 - Failed reconciliation can erase useful provider state (`P2`, `RESOLVED`)

- **Location:** `SmsService::reconcileProviderStatuses()`.
- **Current behavior:** each failed poll overwrites `safe_error_code` and advances
  `processed_at`; no separate reconciliation history or last-success timestamp exists.
- **Root cause:** delivery state and poll diagnostics share the same columns.
- **Fix guide:** store reconciliation attempts/events separately and retain the last known
  provider state, error class, attempt count, and next poll time.
- **Resolution:** row-level attempt/last/next/provider-status fields and immutable
  `reconcile_failed` events preserve both provider truth and poll diagnostics.

### COMM-022 - Email webhook setup can orphan remote Brevo webhooks (`P1`, `RESOLVED`)

- **Location:** `InstitutionService::connectBrevoWebhook()`.
- **Current behavior:** the remote webhook is created before all local metadata/token state
  is guaranteed durable; a local failure leaves an active callback unknown to the portal.
- **Root cause:** a remote side effect and local commit have no compensation workflow.
- **Fix guide:** persist a pending setup record first, create remotely, finalize locally,
  and delete/disable the remote webhook if finalization fails.
- **Resolution:** local prepare, write, and commit failures now trigger remote compensation:
  newly created webhooks are deleted, while updates restore the previous callback URL and
  bearer token. Both successful rollback and unresolved cleanup risk are recorded in the
  administrative audit without storing the Brevo API key.

### COMM-023 - Queue operational health ignores accepted-message aging (`P1`, `RESOLVED`)

- **Location:** Email Center backlog health and SMS queue health.
- **Current behavior:** a clear pending queue can be shown as healthy while many provider-
  accepted messages have lacked final confirmation for days.
- **Root cause:** worker health and delivery health are conflated.
- **Fix guide:** report separate producer backlog, worker heartbeat, accepted-unconfirmed
  age, uncertain count, dead letters, and provider callback freshness.
- **Resolution:** email and messaging health now report accepted-unconfirmed count/age
  and delivery-attention state; SMS monitoring no longer calls that condition clear.

### COMM-024 - Communication policy regression test scans unrelated domains (`P2`, `RESOLVED`)

- **Location:** `tests/test_email_queue_policy.php`.
- **Current behavior:** its broad source scan interprets SMS `business_type` values as
  email policy declarations and can fail for valid messaging code.
- **Root cause:** static checks are based on unscoped text patterns.
- **Fix guide:** scan only email service calls or parse their context; add a fixture proving
  SMS business types do not affect email policy validation.
- **Resolution:** the policy scan now excludes `MessagingQueueService::enqueue()` context;
  the focused email queue policy suite passes with SMS announcement types present.

### COMM-025 - SMS Gate still uses legacy Basic authentication (`P1`, `RESOLVED`)

- **Location:** `includes/sms_helper.php`.
- **Current behavior:** cloud requests use long-lived username/password Basic auth.
- **Root cause:** the integration predates the provider's recommended JWT flow.
- **Fix guide:** add JWT authentication with expiry/refresh and keep Basic only as an
  explicitly marked compatibility path during migration.
- **Resolution:** SMS Gate Cloud now mints short-lived, scope-limited JWTs through the
  provider token endpoint and uses Bearer authentication for message send and status
  lookup. Tokens refresh before expiry; Basic authentication remains only for the
  explicitly enabled trusted-LAN device integration. Security and reconciliation tests
  cover endpoint allowlisting, scopes, Bearer use, and immutable LAN-policy snapshots.

### COMM-026 - Global search overexposes student contact data (`P1`, `RESOLVED`)

- **Location:** `GlobalSearchService::search()` and `searchStudents()`.
- **Current behavior:** attendance, performance, finance, and SMS-monitoring roles can use
  student search, and every student result previously included phone and email fields.
- **Root cause:** navigation search and communication-recipient lookup shared one response
  projection without a separate contact-data authorization boundary.
- **Fix guide:** allow student lookup independently from contact lookup; only users with
  `students` or `announcements` authority may search by or receive contact fields. Keep
  monitoring roles limited to message-log results.

### COMM-027 - Provider complaints do not prevent future email (`P0`, `RESOLVED`)

- **Location:** `MailProviderEventService`, `MailService`, and `MailQueue`.
- **Current behavior:** Brevo complaint, unsubscribe, and permanent-recipient failures
  were recorded but did not create a tenant-scoped prohibition on future sends.
- **Root cause:** the portal had no email suppression store or shared pre-send check.
- **Fix guide:** upsert normalized recipients into a tenant-scoped suppression table at
  webhook ingestion; check it in direct and queued delivery paths; allow essential
  account-security mail only for voluntary unsubscribe, never complaints/permanent failure.
- **Resolution:** `MailSuppression` and migration `m143` enforce this policy fail-closed;
  webhook replay, delivery monotonicity, normal suppression, and essential exceptions are tested.

### COMM-028 - Communication History permission is bypassed (`P0`, `RESOLVED`)

- **Location:** `student_management/sms_report.php`; `GlobalSearchService`.
- **Current behavior:** users with `announcements` or `sms_monitoring` can open a
  recipient's message body and contact timeline without `communication_logs`.
- **Root cause:** sender and monitor permissions are treated as substitutes for the
  dedicated history permission.
- **Fix guide:** require `communication_logs` for the page, recipient search, and every
  timeline query. Keep monitoring, composing, and history permissions independent.

### COMM-029 - Student timelines merge people who share a phone (`P0`, `RESOLVED`)

- **Location:** `SmsService::getSmsReportData()`.
- **Current behavior:** selecting a student replaces identity filtering with the current
  guardian phone. Siblings, staff, or reassigned numbers can be shown under that student.
- **Root cause:** mutable contact data is used as identity even when `student_id` exists.
- **Fix guide:** use `student_id` as the primary filter. Include legacy phone-only rows only
  through an explicit, auditable identity-link process; never silently merge them.

### COMM-030 - Communication Logs users cannot search recipients (`P1`, `RESOLVED`)

- **Location:** `GlobalSearchService::search()`.
- **Current behavior:** a user with only `communication_logs` can open the page but global
  search returns no students, staff, or communication records.
- **Root cause:** the permission is absent from all relevant search capability flags.
- **Fix guide:** add a communication-history search capability that returns only the
  minimum identity fields required to open a timeline.

### COMM-031 - Communication History student avatars resolve to HTML (`P1`, `RESOLVED`)

- **Location:** `SmsService::getSmsReportData()` and the student-management `<base>` URL.
- **Current behavior:** an existing authorized image is requested from the nonexistent
  `student_management/api` path; the SPA fallback returns HTML instead of image bytes.
- **Root cause:** a context-sensitive relative URL is returned by the service.
- **Fix guide:** generate the canonical app-root attachment route with `getAppBaseUrl()`.

### COMM-032 - Unified Communication History omits email and announcements (`P1`, `RESOLVED`)

- **Location:** `SmsService::getSmsReportData()` and Communication History views.
- **Current behavior:** the page promises a communication timeline but reads only
  `sms_queue` rows whose mode is SMS or WhatsApp.
- **Root cause:** the old SMS report was renamed without a normalized cross-channel query.
- **Fix guide:** either label it SMS/WhatsApp History or build a normalized timeline from
  messaging, email, notification, and announcement lifecycle records.
- **Resolution:** the report is now explicitly labeled SMS & WhatsApp History; email remains
  in Email Center and announcement lifecycle remains in Announcements.

### COMM-033 - Timeline KPIs count only the newest 200 rows (`P1`, `RESOLVED`)

- **Location:** `student_management/sms_report.php`.
- **Current behavior:** headline totals are calculated by looping over the displayed page.
- **Root cause:** aggregate reporting and paginated presentation share one result array.
- **Fix guide:** calculate status totals in SQL across the full recipient filter and return
  them separately from paginated timeline rows.

### COMM-034 - Older timeline records cannot be opened (`P2`, `RESOLVED`)

- **Location:** `student_management/sms_report.php`; timeline view.
- **Current behavior:** the controller always requests page 1 with 200 rows and tells users
  to contact an administrator instead of providing navigation.
- **Root cause:** service pagination exists but is not wired into the controller or UI.
- **Fix guide:** accept a bounded page parameter and render canonical previous/next links.

### COMM-035 - Timeline status and diagnostic presentation is incorrect (`P1`, `RESOLVED`)

- **Location:** `student_management/sms_report.php`; timeline view.
- **Current behavior:** uncertain delivery is counted as queued, cancellation is counted as
  failure, and only exact `failed` rows show an error. Raw provider errors are displayed.
- **Root cause:** distinct lifecycle states are collapsed into four UI buckets and the
  report reads `error_message` instead of safe diagnostic codes.
- **Fix guide:** preserve queued, accepted, delivered, failed, canceled, blocked, and
  uncertain states; expose only `safe_error_code` plus approved operator text.

### COMM-036 - Announcements bypass the module switch (`P1`, `RESOLVED`)

- **Location:** `student_management/announcements.php`.
- **Current behavior:** a direct URL remains usable when the module is disabled.
- **Root cause:** the controller checks permission but not `isModuleEnabled()`.
- **Fix guide:** require both module availability and the explicit permission, fail closed
  for normal and AJAX requests, and test direct-route access.

### COMM-037 - Announcement audiences are not academic-session scoped (`P0`, `RESOLVED`)

- **Location:** announcements table, `AnnouncementService`, `StudentNotificationService`.
- **Current behavior:** class lists, student notifications, and broadcasts include active
  students from every academic session that reuses the class name.
- **Root cause:** announcements do not persist `session_id`, and callers omit the supported
  notification session filter.
- **Fix guide:** persist the effective session on creation, scope every recipient query by
  it, and explicitly support all-time announcements when intended.

### COMM-038 - Student overview ignores announcement class targeting (`P0`, `RESOLVED`)

- **Location:** `StudentService` student overview announcement query.
- **Current behavior:** a student can receive profile-page announcements intended for a
  different class.
- **Root cause:** this read path checks audience but omits `target_class` and session.
- **Fix guide:** centralize the student-visible announcement query and apply tenant,
  student, class, and session boundaries consistently.

### COMM-039 - Dashboard announcement SQL references a missing column (`P1`, `RESOLVED`)

- **Location:** two announcement queries in `DashboardService`.
- **Current behavior:** dashboards select `content` although the table column is `message`.
- **Root cause:** dashboard code still uses a legacy announcement schema.
- **Fix guide:** select `message` with the projection expected by each view and add dashboard
  query smoke tests.

### COMM-040 - Announcement deletion is non-atomic and falsely called archive (`P1`, `RESOLVED`)

- **Location:** `AnnouncementService::deleteAnnouncement()`.
- **Current behavior:** the attachment is removed before the database delete; notification
  cleanup is separate; the UI says Archive although the record is permanently deleted.
- **Root cause:** filesystem, announcement, and notification deletion have no coordinated
  transaction or real archival model.
- **Fix guide:** delete database state transactionally, commit, then remove the file; use
  truthful Delete wording unless a soft-archive column is implemented.

### COMM-041 - Deleted announcements can still be broadcast (`P1`, `RESOLVED`)

- **Location:** announcement deletion and `sms_queue`.
- **Current behavior:** pending/retry rows created for an announcement survive deletion and
  can still be delivered after the notice disappears.
- **Root cause:** deletion does not cancel queued rows by immutable business identity.
- **Fix guide:** in the same transaction, cancel undelivered rows matching tenant,
  `business_type='announcement'`, and the announcement ID; retain immutable history.

### COMM-042 - Staff announcement audience is a hardcoded incomplete role list (`P1`, `RESOLVED`)

- **Location:** `AnnouncementService::addAnnouncement()`.
- **Current behavior:** valid custom/accounting/admissions staff can be omitted while
  `super_admin` is included as a broadcast recipient.
- **Root cause:** audience membership is encoded as role-name literals.
- **Fix guide:** resolve active institution staff from the central role/staff policy and
  persist recipient identity, excluding platform-only accounts.

### COMM-043 - Announcement search covers only the loaded page (`P2`, `RESOLVED`)

- **Location:** `announcements.js`; `AnnouncementService::getAnnouncementsData()`.
- **Current behavior:** Enter filters only the 25 cards already in the DOM, so matching
  announcements on other pages appear not to exist.
- **Root cause:** search is client-only while the dataset is server-paginated.
- **Fix guide:** accept a bounded `q`, apply it to count and row SQL, reset to page 1, and
  preserve the query in pagination links.

### COMM-044 - Forged announcement classes are accepted (`P1`, `RESOLVED`)

- **Location:** `AnnouncementService::addAnnouncement()`.
- **Current behavior:** POST can store any `target_class`, including another session's or a
  nonexistent class, producing invisible or wrongly routed notices.
- **Root cause:** select options are trusted as server validation.
- **Fix guide:** verify the target against the institution and selected session; require
  `all` when the audience is teachers.

### COMM-045 - Unicode announcement fallback messages can be corrupted (`P2`, `RESOLVED`)

- **Location:** announcement SMS/WhatsApp fallback construction.
- **Current behavior:** `substr()` and `strlen()` can split Urdu and other UTF-8 characters.
- **Root cause:** byte-oriented functions are used for user-visible Unicode text.
- **Fix guide:** use `mb_substr()` and `mb_strlen()` before central segment validation.

### COMM-046 - Announcement listing loads encrypted provider secrets (`P1`, `RESOLVED`)

- **Location:** `AnnouncementService::getAnnouncementsData()`.
- **Current behavior:** every page load performs `SELECT *` on global messaging settings,
  placing gateway credentials in memory although the view needs only mode/toggles/template.
- **Root cause:** configuration is loaded without a least-privilege projection.
- **Fix guide:** select only non-secret fields required by the announcement composer.

### COMM-047 - Announcement database failures look like an empty notice board (`P1`, `RESOLVED`)

- **Location:** `AnnouncementService::getAnnouncementsData()`.
- **Current behavior:** failed prepare/execute operations return empty arrays and the UI
  displays `No Updates Yet`.
- **Root cause:** read errors are silently converted into valid empty state.
- **Fix guide:** throw/log an internal correlation ID and render a safe unavailable state.

### COMM-048 - Announcement fan-out is synchronous and unthrottled (`P1`, `RESOLVED`)

- **Location:** announcements controller and `AnnouncementService::addAnnouncement()`.
- **Current behavior:** one browser request can loop through every recipient, run policy and
  quota queries per person, and enqueue thousands of rows with no route throttle.
- **Root cause:** bulk recipient expansion is performed inside the web transaction.
- **Fix guide:** rate-limit creation, stage one durable broadcast job/audience snapshot,
  expand it in bounded worker batches, and expose progress.
- **Resolution:** migration `m149` adds a durable broadcast job with recipient cursors;
  the existing autonomous messaging worker expands at most 100 recipients per cycle.

### COMM-049 - Staff messages have no immutable recipient identity (`P1`, `RESOLVED`)

- **Location:** `sms_queue`; staff announcement enqueue path; Communication History.
- **Current behavior:** staff rows store only a phone and `student_id` remains null. History
  later guesses a person from the current users table.
- **Root cause:** the outbox has no recipient entity type/user ID snapshot.
- **Fix guide:** persist recipient type and ID, plus a safe display-name snapshot; never
  infer historical ownership from a mutable phone number.

### COMM-050 - Phone-only recipient lookup is nondeterministic (`P1`, `RESOLVED`)

- **Location:** `SmsService::getSmsReportData()`.
- **Current behavior:** duplicate/shared phone matches use unordered `LIMIT 1`, preferring
  any staff record over students and potentially changing identity between requests.
- **Root cause:** phone is treated as a unique person key without enforcing uniqueness.
- **Fix guide:** return an ambiguity chooser or a phone-level label; never assign one person's
  identity unless the outbox stores it.

### COMM-051 - Communication timestamps ignore institution timezone (`P2`, `RESOLVED`)

- **Location:** Communication History timeline view.
- **Current behavior:** timestamps use PHP/server timezone rather than the institution's
  configured messaging timezone.
- **Root cause:** raw database dates are formatted directly in the view.
- **Fix guide:** format through a shared tenant-timezone helper while retaining UTC/storage
  semantics internally.
- **Resolution:** the controller synchronizes and passes the validated institution timezone;
  timeline formatting uses an explicit `DateTimeImmutable` in that timezone.

### COMM-052 - Announcement validation leaks database details and lacks size limits (`P1`, `RESOLVED`)

- **Location:** `AnnouncementService::addAnnouncement()`.
- **Current behavior:** raw SQL errors and caught exception text can reach the browser;
  title and message have no explicit server limits before database/provider work.
- **Root cause:** internal diagnostics and user-facing validation share responses.
- **Fix guide:** enforce Unicode-aware lengths, log private diagnostics with a correlation
  ID, and return stable safe error messages.

### COMM-053 - Stale announcement pages show a false empty state (`P2`, `RESOLVED`)

- **Location:** announcement pagination service/controller.
- **Current behavior:** after deletion or a stale page URL, a page beyond the last page
  displays `No Updates Yet` even when announcements exist on earlier pages.
- **Root cause:** requested page is not clamped after total count changes.
- **Fix guide:** clamp to the last valid page before fetching and after mutations.

### COMM-054 - Recipient search always shows a fake default portrait (`P2`, `RESOLVED`)

- **Location:** `sms_report.js`; global student search projection.
- **Current behavior:** every student suggestion renders `student_default.png` even when an
  authorized student photo exists.
- **Root cause:** search does not return a canonical avatar URL and the client hardcodes a
  placeholder.
- **Fix guide:** return an authorized canonical avatar URL for permitted recipient searches,
  otherwise render initials without making a fake image request.

### COMM-055 - Recipient search collapses distinct staff sharing a phone (`P1`, `RESOLVED`)

- **Location:** `GlobalSearchService::searchSms()`.
- **Current behavior:** queue search groups staff rows only by phone, so the newest person
  hides another staff member who shares or later inherits that number.
- **Root cause:** search grouping did not include immutable `recipient_user_id`.
- **Fix guide:** group by student identity, staff identity, and phone; route identified
  staff directly by user ID and leave legacy phone-only rows unassigned.

### COMM-056 - Global communication search is unbounded and unthrottled (`P1`, `RESOLVED`)

- **Location:** `api/global_search.php`.
- **Current behavior:** authenticated users can issue unlimited long wildcard searches
  across students, staff, invoices, and communication message bodies.
- **Root cause:** the shared search endpoint had neither a server input cap nor durable
  request throttling.
- **Fix guide:** cap Unicode query length, apply a per-tenant/per-user database rate limit,
  and return HTTP 429 without running domain searches when exhausted.

### COMM-057 - Announcement deletion misses claimed messages (`P1`, `RESOLVED`)

- **Location:** `AnnouncementService::deleteAnnouncement()`; SMS worker claim lifecycle.
- **Current behavior:** deletion canceled pending/retry rows but a worker-claimed row that
  had not started provider delivery could still continue.
- **Root cause:** queue cancellation omitted safe `processing` rows even though the worker
  already checks that its claim remains valid immediately before dispatch.
- **Fix guide:** cancel processing rows only while `delivery_started_at IS NULL`; never
  relabel a provider call already in progress as safely canceled.

### COMM-058 - Failed post-mutation refresh hides the real error (`P2`, `RESOLVED`)

- **Location:** `student_management/announcements.php`.
- **Current behavior:** after add/delete succeeds, a failed list reload can retain the
  success toast and render an empty board.
- **Root cause:** refresh error metadata was ignored on both POST branches.
- **Fix guide:** promote refresh failure to the visible safe error state and never render
  infrastructure failure as a valid empty result.

### COMM-059 - Announcement composer escapes the viewport (`P1`, `RESOLVED`)

- **Location:** announcement create modal and `announcements.css`.
- **Current behavior:** the tall centered form can extend beyond the viewport and place
  its scrollbar on the page instead of inside the modal.
- **Root cause:** the dialog had no viewport-bounded height, the form was not a flex
  container, and the body had no owned overflow region.
- **Fix guide:** use a wider responsive dialog, compact vertical spacing, fixed modal
  header/footer, and a body bounded by `100dvh` with internal overflow only when needed.

### COMM-060 - Announcement broadcasts cannot combine Email with a phone channel (`P1`, `RESOLVED`)

- **Location:** announcement composer, `AnnouncementService`, broadcast-job schema, and
  messaging worker.
- **Current behavior:** an announcement can choose only SMS or WhatsApp; Email is absent.
- **Root cause:** the durable broadcast job stores one mandatory phone mode and has no
  independent Email delivery flag.
- **Fix guide:** keep SMS and WhatsApp mutually exclusive, add Email as an independent
  option, persist both choices in one transactional broadcast job, and expand Email only
  through `MailService` so System Email Mode, suppression, idempotency, and audit rules
  remain authoritative.

### COMM-061 - Important announcements have no accountable in-portal delivery (`P1`, `RESOLVED`)

- **Location:** announcement composer, staff/student portal shells, announcement popup
  endpoint, and acknowledgement schema.
- **Current behavior:** notice-board publication and external channels do not guarantee
  that an active account sees an important update after entering the portal.
- **Root cause:** announcements had no independent portal channel, recipient eligibility
  query, presentation timestamp, mandatory viewing interval, or per-account acknowledgement.
- **Fix guide:** add an opt-in portal channel backed by the canonical announcement; select
  recipients at read time using tenant, session, audience, class, and active-account scope;
  record first presentation and acknowledgement idempotently; enforce the minimum interval
  with server time; and keep portal acknowledgement distinct from Email/SMS delivery truth.

## 4. Required Fix Order

1. Close authorization, privacy, and CSRF boundaries: COMM-001, COMM-002, COMM-017,
   COMM-018, COMM-026, COMM-028, COMM-029, COMM-030, COMM-037, COMM-038.
2. Preserve immutable dispatch identity: COMM-003, COMM-004, COMM-020.
3. Correct delivery truth and reconciliation: COMM-005, COMM-008, COMM-009,
   COMM-019, COMM-021, COMM-023, COMM-027.
4. Repair lifecycle durability: COMM-010, COMM-011, COMM-012, COMM-013, COMM-014,
   COMM-022.
5. Improve queue operation and scale: COMM-006, COMM-007, COMM-015, COMM-016,
   COMM-024, COMM-025, COMM-032 through COMM-061.

## 5. Mandatory Rules for Future Communication Features

1. **One policy boundary per channel.** Feature code requests delivery from the central
   email or messaging service; it never calls providers or writes outbox tables directly.
2. **Monitoring is read-only.** Viewing logs never grants send, retry, cancel, redact,
   configuration, or provider-test authority.
3. **Every mutation is POST plus CSRF.** Bulk operations also require throttling and an
   immutable administrative audit record.
4. **Outbox rows are immutable delivery instructions.** Store tenant, channel, provider,
   account/config version, sender, recipient, template/version, business identity,
   consent basis, idempotency key, schedule, and priority at enqueue time.
5. **Acceptance is not delivery.** Preserve queued, processing, provider-accepted,
   delivered, deferred, bounced/failed, canceled, uncertain, and dead-letter semantics.
6. **Business commit and enqueue are atomic.** Use the same database transaction or a
   transactional outbox record that is committed with the business action.
7. **Secrets never leave the credential boundary.** Encrypt at rest, never redisplay,
   redact logs/errors, and rotate through versioned provider configurations.
8. **Workers are autonomous and observable.** Browser traffic never drains queues.
   Heartbeats, queue age, accepted age, retries, dead letters, and callback freshness are
   visible and tested on Windows and Linux deployment paths.
9. **Tenant ownership is fail-closed.** Every read, write, retry, provider event, report,
   and administrative action is scoped by `institution_id`.
10. **Tests prove the negative paths.** Every communication change tests unauthorized
    roles, GET mutation rejection, missing/invalid CSRF, cross-tenant IDs, duplicate
    requests, worker interruption, provider timeout, credential rotation, and cleanup.

## 6. Current Implementation Progress

- Goal started on 2026-10-03.
- First remediation batch completed: COMM-001, COMM-002, COMM-017, COMM-018,
  COMM-019, and COMM-020.
- Second remediation batch completed: COMM-013 applies endpoint throttling and durable
  idempotency to queued and synchronous custom email.
- Third remediation batch completed: COMM-026 separates ordinary student lookup from
  privileged contact-data search and response fields.
- Fourth remediation batch completed: COMM-003 and COMM-004 preserve encrypted send-time
  provider identity; COMM-005 and COMM-021 bound reconciliation and retain diagnostics.
- Fifth remediation batch completed: COMM-023 exposes accepted-message aging separately
  from queue backlog; COMM-024 no longer scans SMS policies as email policies.
- Sixth remediation batch completed: COMM-008 and COMM-027 separate compliance from
  delivery truth and enforce tenant-scoped suppression in direct and queued delivery.
- Seventh remediation batch completed: COMM-010 enforces one audit lifecycle row and
  closes/reconciles stale delivery attempts after worker interruption.
- Eighth remediation batch completed: COMM-011 and COMM-012 make each Messaging or Email
  settings submission one atomic persistence operation.
- Ninth remediation batch completed: COMM-006 applies tenant-fair queue claims and
  COMM-007 coalesces worker wake requests across web processes.
- Tenth remediation batch completed: COMM-009 distinguishes tracked from untracked SMTP
  and bounds provider-confirmation waiting with an explicit uncertain outcome.
- Eleventh remediation batch completed: COMM-014 routes live SMS/WhatsApp diagnostics
  through the durable outbox and applies endpoint throttling.
- Twelfth remediation batch completed: COMM-015 adds automatic verified Linux cron
  provisioning with an explicit blocked-host fallback in the GUI installer.
- Thirteenth remediation batch completed: COMM-016 moves Email Center filtering,
  counting, and pagination to the server with full-history access.
- Fourteenth remediation batch completed: COMM-022 compensates Brevo create/update side
  effects whenever local tracking settings cannot be committed.
- Fifteenth remediation batch completed: COMM-025 replaces SMS Gate Cloud Basic
  authentication with short-lived, scope-limited JWT Bearer authentication.
- All 27 confirmed findings are resolved in the working tree.
- Final consolidated regression passed on 2026-10-03: 13 communication test files,
  relevant PHP and JavaScript syntax checks, and targeted diff validation all passed.
- Production release gates remain: exercise the Linux cron installer on the target host
  and complete one real Brevo plus SMS Gate provider round-trip with production-owned
  credentials. These validate deployment state; they do not leave an open code finding.
- A new Communication History and Announcements audit opened COMM-028 through COMM-054
  on 2026-10-03. Remediation is in progress, beginning with authorization and immutable
  recipient identity.
- Communication History and Announcements remediation resolved COMM-028 through COMM-031,
  COMM-033 through COMM-047, COMM-049, COMM-050, and COMM-052 through COMM-058. Migration
  `m148` now preserves tenant-validated staff recipient identity and a safe name snapshot.
- All COMM-028 through COMM-058 findings are resolved in the working tree.
- COMM-059 and COMM-060 are resolved: the composer is viewport-bound and one durable
  broadcast can now send Email together with exactly one of SMS or WhatsApp.
- COMM-061 is resolved: staff and student portal shells now share a tenant-safe,
  server-timed announcement popup with per-account acknowledgement and no external-channel
  delivery coupling.
