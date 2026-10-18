# ScholarAIMS Active Session Control and Automatic Security Alerts

> **Status:** IMPLEMENTED; DEPLOYMENT ACCEPTANCE ACTIVE  
> **Created:** 2026-10-17  
> **Scope:** Active login sessions, session revocation, security-alert detection, and Super Admin notification.  
> **Out of scope:** Changing authentication providers, adding SSO, replacing PHP sessions, exact GPS tracking, or redesigning the full Audit Logs module.

## 1. Objective

Add two tenant-safe security capabilities without replacing ScholarAIMS' existing authentication, audit, RBAC, impersonation, or centralized email systems:

1. **Active Session Control** — show every active ScholarAIMS login for the institution, including the account, role, device/browser summary, IP address, approximate location, login time, and last activity. An authorized Super Admin can revoke one session or revoke all sessions for an account.
2. **Automatic Security Alerts** — create durable in-application alerts and queue email notifications for repeated failed logins, new devices, unusual network/location changes, mass exports, and permission changes.

The feature must be useful even when email delivery or IP geolocation is unavailable. The database record is the security truth; email is a notification channel, not the alert itself.

## 2. Current-System Scan

### 2.1 Existing controls to reuse

| Current component | Verified responsibility | Planned reuse |
| :--- | :--- | :--- |
| `includes/AuthService.php` | Password/username/email/roll-number authentication, account-state checks, permissions, and 2FA handoff | Keep authentication policy here; register a live session only after every login check succeeds |
| `auth/login.php` | Establishes the authenticated PHP session and regenerates the session ID | Call the shared successful-login finalizer after regeneration |
| `auth/verify_2fa.php` | Finalizes 2FA authentication and logs success | Use the same successful-login finalizer as password-only login |
| `includes/session_config.php` | Secure cookie settings, inactivity timeout, periodic PHP session-ID regeneration | Preserve it; do not use PHP session IDs as stable database identities |
| `includes/security.php` | `requireLogin()`, trusted-proxy-aware `getUserIP()`, CSRF helpers | Enforce live-session validity from the canonical authenticated guard |
| `includes/AuthenticationEventService.php` | Append-only, tenant-aware, tamper-evident authentication events; hashed session correlation; throttling evidence | Keep as historical evidence and add session-revocation/new-device event types |
| `includes/AuditEventService.php` and `AuditActionRegistry.php` | Tenant-scoped business/security audit events, including exports and permission changes | Use registered action codes as security-alert signals |
| `student_management/audit_logs.php` | Granular authorization and display of authentication/audit history | Link to related evidence; do not turn the read-only audit page into the mutation controller |
| `includes/UserImpersonationService.php` | Super Admin “Login as User” with exact target permissions and actor-aware audit metadata | Preserve the real session owner while separately tracking the effective viewed account |
| `includes/Mail/MailService.php` and email queue | Central policy, templates, queue/outbox, worker, retry, suppression, and lifecycle status | All security-alert email must pass through this boundary |
| `includes/RolePermissionCatalog.php` / `checkPermission()` | Canonical permissions and runtime refresh | Add separate view and revoke permissions; grant them only to Super Admin by default |
| `includes/migrations/list/` and `install/schema.sql` | Idempotent upgrades and canonical fresh-install schema | Add the new schema to both paths |

### 2.2 Confirmed gaps

- There is no authoritative live login-session registry. `authentication_events` is immutable history and cannot safely represent mutable active/revoked state.
- Current PHP sessions are file-backed and a remote browser cookie cannot be deleted by the server. Revocation must therefore be enforced on the revoked browser's next request.
- Password-only login records success before a stable live-session record exists. Password-only and 2FA login need one shared finalization path.
- `session_config.php` periodically regenerates PHP session IDs. A database row keyed directly to `session_id()` would become stale.
- Failed login attempts are already recorded, but no durable alert/cooldown record or Super Admin email policy exists.
- No local GeoIP resolver is currently present. Exact physical location cannot be derived reliably from an IP address.
- “Login as User” changes the effective user and regenerates the PHP session ID. A live session must remain owned by the Super Admin and must not become a login belonging to the impersonated account.

## 3. Product Behavior

### 3.1 Security Center

Create one **Security Center** page under **Settings**, initially visible only to the institution `super_admin`.

It contains two responsive tabs:

#### Active Sessions

- Account name
- Email/username or student roll identity as applicable
- Role
- Device type, browser, and operating-system summary
- IP address
- Approximate city/region/country when locally available
- Login time
- Last activity
- Current-session marker
- Impersonation marker such as “Viewing as Admissions Officer” without changing ownership
- Actions: **Revoke session** and **Log out all devices**

Revoked, expired, and logged-out sessions are not deleted immediately. They remain available as bounded historical security evidence until cleanup.

#### Security Alerts

- Severity, alert type, account, IP/device, approximate location, occurrence count, first/last detection time, and notification state
- Status: `open`, `acknowledged`, or `resolved`
- Link to the corresponding Audit Logs/Login History filters
- No raw passwords, OTPs, PHP session IDs, device tokens, or full request bodies

Failed login attempts appear in Security Alerts and Audit Login History, never in the Active Sessions list.

### 3.2 Session revocation semantics

- **Revoke one:** marks one login record revoked and records who revoked it and why.
- **Log out all devices:** revokes every active ScholarAIMS login owned by the selected account within the current institution.
- The current Super Admin session is excluded by default when revoking another account. Revoking the current session requires a separate explicit confirmation.
- The affected browser receives a `401`/redirect and local session cleanup on its next authenticated request.
- “Everywhere” means ScholarAIMS sessions only; it does not control Gmail, Microsoft, or other provider sessions.
- Revocation must remain effective even if the affected PHP session file still exists.

### 3.3 Impersonation behavior

Each live session has two identities:

- **Owner identity:** the account that authenticated with a password/2FA. Revocation is based on this identity.
- **Effective identity:** the account currently being viewed through Super Admin impersonation.

Starting or stopping impersonation updates the effective identity on the next activity heartbeat but does not create a new login, transfer ownership, or bypass the target account's permissions.

## 4. Data Model

### 4.1 `active_login_sessions`

Mutable operational registry, always tenant-scoped.

| Field | Purpose |
| :--- | :--- |
| `id` | Unsigned bigint primary key |
| `institution_id` | Required tenant scope |
| `owner_user_id` | Account that actually authenticated |
| `owner_student_id` | Optional linked student identity |
| `effective_user_id` / `effective_student_id` | Current impersonated/effective account, if any |
| `session_key_hash` | HMAC of a random per-login key; never store the raw key or PHP session ID |
| `device_key_hash` | HMAC of a random, HttpOnly long-lived device token |
| `role_snapshot` | Owner role at login time |
| `ip_address` | Trusted-proxy-resolved address |
| `user_agent` | Bounded raw user-agent string |
| `device_label` | Safe parsed browser/OS/device summary |
| `location_*` | Optional approximate country/region/city/latitude/longitude/source |
| `authenticated_at` | Successful authentication time in UTC |
| `last_seen_at` | Throttled activity heartbeat in UTC |
| `ended_at` / `end_reason` | Logout, timeout, revoked, account disabled, or expired |
| `revoked_at` / `revoked_by_user_id` | Revocation evidence |
| `created_at` / `updated_at` | Operational timestamps |

Required indexes:

- Unique `session_key_hash`
- `(institution_id, owner_user_id, ended_at, last_seen_at)`
- `(institution_id, last_seen_at)`
- `(institution_id, device_key_hash, owner_user_id)`

The random session key lives only inside the server-side PHP session. It survives normal `session_regenerate_id()` calls, including impersonation, while its HMAC is stored in MySQL.

### 4.2 `security_alerts`

Durable detection and notification state.

| Field | Purpose |
| :--- | :--- |
| `id`, `institution_id` | Tenant-scoped identity |
| `alert_type` | `repeated_login_failure`, `new_device`, `new_network`, `mass_export`, or `permission_change` |
| `severity` | `notice`, `warning`, or `critical` |
| `subject_user_id` / `subject_student_id` | Resolved affected account when known |
| `identifier_masked` | Safe attempted-identifier display |
| `ip_address`, `device_label`, `location_*` | Bounded context |
| `occurrence_count` | Aggregated detections within the rule window |
| `first_detected_at`, `last_detected_at` | UTC detection window |
| `dedupe_key` | HMAC-derived unique incident/cooldown key |
| `status` | `open`, `acknowledged`, or `resolved` |
| `email_state`, `email_message_id`, `email_queued_at` | Central email lifecycle reference, not a false “delivered” flag |
| `evidence_type`, `evidence_id` | Link to an authentication or audit event |
| `created_at`, `updated_at` | Operational timestamps |

### 4.3 `security_alert_deliveries`

One tenant-scoped row per alert recipient preserves truthful email lifecycle state when an institution has multiple verified Super Admins. Only an HMAC of the recipient address is stored here; the centralized email subsystem remains the source of recipient and provider-delivery details.

| Field | Purpose |
| :--- | :--- |
| `institution_id`, `security_alert_id` | Tenant and parent-alert scope |
| `recipient_hash` | Non-reversible HMAC identity for per-recipient idempotency |
| `email_message_id` | Correlation to centralized email queue/logs |
| `delivery_state`, `queued_at` | Per-recipient lifecycle state and enqueue time |

No separate alert-rule editor is included in the first release. Conservative constants are easier to validate and avoid an unnecessary security-settings surface. Configuration can be added later only if operations demonstrate a real need.

## 5. Service and Request Architecture

### 5.1 `AuthSessionService`

Responsibilities:

- Register a session after final password-only or 2FA success.
- Lazily register already-authenticated sessions after deployment so existing users are not unexpectedly logged out.
- Validate tenant, owner account, account status, and revocation on every canonical `requireLogin()` path.
- Update `last_seen_at`, IP, device summary, location, and effective impersonation identity at most once per 60 seconds.
- Mark logout, timeout, and revocation without deleting evidence.
- Revoke one session or all account sessions using prepared, institution-scoped statements.
- Emit canonical authentication and audit events for all revocations and enforcement outcomes.
- Clean stale ended sessions according to retention policy.

Failure policy:

- Missing migration/schema: fail closed for new authentication, but deployment migration checks must prevent this state.
- Temporary heartbeat write failure: retain the authenticated request and report operational health; heartbeat freshness is not an authorization grant.
- Validation/revocation lookup failure: fail closed for sensitive session-control actions and return a generic error with server-side detail logging.

### 5.2 Shared login finalizer

Introduce one small finalization method used by both `auth/login.php` and `auth/verify_2fa.php`:

1. Copy the already-validated login payload into `$_SESSION`.
2. Regenerate the PHP session ID.
3. Generate the random live-session key and signed/opaque device token when absent.
4. Insert `active_login_sessions`.
5. Record exactly one `login_success` authentication event correlated to the live session.
6. Redirect to the correct portal.

`AuthService::attemptLogin()` continues validating credentials and returns the payload, but it must not claim final login success before this finalizer establishes the live session.

### 5.3 `SecurityAlertService`

Responsibilities:

- Consume successful canonical authentication/audit events, not raw controller input.
- Aggregate rule windows using indexed tenant-scoped queries.
- Create or increment an alert with a deterministic HMAC dedupe key.
- Never delay or change the public login response.
- Never reveal whether an unknown identifier exists.
- Dispatch pending alert email through `EmailService::sendTemplateResult()` and the existing durable queue/worker.
- Preserve alerts in the UI even when email is disabled, suppressed, queued, failed, accepted, uncertain, or delivered.

The existing email worker will dispatch pending alert notifications before normal queue processing, avoiding a second scheduler and retaining current worker health/retry behavior.

## 6. Detection Rules for the First Release

| Rule | Initial logic | Alert behavior |
| :--- | :--- | :--- |
| Repeated failed login | 5 failed password/2FA attempts for the same resolved account and IP within 10 minutes, or 10 failures from one IP across accounts within 10 minutes | One warning per dedupe window; increment count rather than sending every failure |
| New device | Successful login with a device-token hash not previously seen for that account within retained history | Notice after successful login only |
| New/unusual network | Successful login from a new country or materially new network when reliable local GeoIP data exists; otherwise label only as “new IP” | Warning; never claim exact physical location |
| Mass export | A single high-volume export when row count is recorded, or 3 registered sensitive export actions by one actor within 10 minutes | Warning/critical based on export type and volume |
| Permission change | Registered `USER_ROLE_CHANGED`, `ROLE_PERM_UPDATE`, `STAFF_PERMISSIONS_UPDATED`, role creation/deletion, or equivalent action | Immediate warning containing actor and affected account/role |

Unknown identifiers remain in restricted `platform_unresolved` authentication history. They are not assigned to or emailed to an arbitrary tenant. Known-account failures may notify only the matching institution's Super Admin.

## 7. Email and Recipient Policy

- Template key: `security_alert`.
- Recipient: active, verified `super_admin` accounts in the same `institution_id` only.
- Route through the centralized `MailService`; direct SMTP, `mail()`, and controller-owned queue writes are prohibited.
- Respect System Email Mode, suppression, queue states, retry policy, secret redaction, and worker lifecycle.
- Email contains: alert type, masked account identity, event time, IP, device summary, approximate location, occurrence count, and a trusted `APP_URL` link to Security Center.
- Email never contains passwords, password hashes, OTPs, raw session/device keys, full PHP session IDs, or authentication request bodies.
- Delivery status must say queued/accepted/delivered/failed/uncertain accurately; provider acceptance is not delivery.
- A cooldown prevents email storms while the in-application occurrence count continues increasing.

## 8. IP Location and Privacy Rules

- Use `getUserIP()` so forwarded headers are honored only from configured trusted proxies.
- Do not call a public GeoIP API during login or send user IPs to an unapproved third party.
- Preferred production option: a locally installed GeoIP database with a small adapter and cached lookup.
- If no approved local database exists, store/display the IP and show `Location unavailable`.
- When the local database becomes available later, Security Center may resolve a missing location from the record's saved IP for display only. This fallback must not rewrite historical evidence.
- Map links/markers are optional and appear only when approximate coordinates are available. They must be labelled **Approximate**.
- Browser GPS is not requested on the login page.
- VPN, mobile carrier, proxy, campus NAT, and CGNAT locations can be inaccurate and must never be represented as proof of a person's physical location.
- Treat IP, user-agent, device, and location as sensitive operational personal data. Routine exports mask identifiers and require explicit audit-export authorization.

## 9. Authorization and Audit

Add granular permissions:

- `security_sessions_view`
- `security_sessions_revoke`
- `security_alerts_view`
- `security_alerts_manage`

Default assignment: `super_admin` only. Generic Audit Logs access does not grant session revocation or alert management.

All state-changing endpoints are POST-only, CSRF-protected, rate-limited, tenant-scoped, and audited. Required action codes include:

- `LOGIN_SESSION_REVOKED`
- `ACCOUNT_SESSIONS_REVOKED`
- `SECURITY_ALERT_ACKNOWLEDGED`
- `SECURITY_ALERT_RESOLVED`

The application must never permit cross-tenant lookup or mutation by session ID, user ID, alert ID, IP, or email.

## 10. Planned Files and Integration Points

### New files

- `includes/AuthSessionService.php`
- `includes/SecurityAlertService.php`
- `includes/migrations/list/m220_active_login_security.php`
- `student_management/security_center.php`
- `student_management/security_center_ajax.php`
- `student_management/views/security_center/security_center_layout.php`
- `student_management/views/security_center/active_sessions.php`
- `student_management/views/security_center/security_alerts.php`
- `student_management/assets/js/security_center.js`
- `student_management/assets/css/security_center.css`
- `includes/Mail/templates/security_alert.php`
- Targeted PHP and Playwright tests under the existing test locations

### Existing files expected to change

- `install/schema.sql`
- `includes/AuthService.php`
- `auth/login.php`
- `auth/verify_2fa.php`
- `auth/logout.php`
- `includes/security.php`
- `includes/AuthenticationEventService.php`
- `includes/AuditEventService.php`
- `includes/AuditActionRegistry.php`
- `includes/RolePermissionCatalog.php`
- `config/rbac_hierarchy.json`
- `includes/url_helpers.php`
- `student_management/views/layout/sidebar.php`
- Existing email worker entry point and production packaging/audit manifests if required

This list is a forecast. Implementation must reuse an existing file or remove a proposed file when the scan at that phase shows a smaller correct integration point.

## 11. Implementation Phases

### Phase 1 — Schema and session lifecycle

- [x] Add idempotent migration and canonical fresh-install schema.
- [x] Implement `AuthSessionService` with hashed identifiers and strict tenant scope.
- [x] Add the shared successful-login finalizer for password and 2FA paths.
- [x] Add lazy registration for existing authenticated sessions.
- [x] Enforce revoked sessions through `requireLogin()`.
- [x] Close records on normal logout and inactivity timeout.
- [x] Preserve owner/effective identity through impersonation.
- [x] Add authentication/audit action codes and service tests.

### Phase 2 — Security Center and revocation

- [x] Add permissions and Super Admin-only default navigation.
- [x] Build responsive active-session table/card fallback and accessible confirmation modal.
- [x] Add CSRF-protected, rate-limited revoke-one and revoke-all actions.
- [x] Ensure current-session and impersonation behavior is explicit.
- [x] Add SPA navigation and authorization regression tests.

### Phase 3 — Durable alerts and email

- [x] Add `security_alerts` persistence, dedupe, cooldown, and status transitions.
- [x] Add failed-login and new-device/network detectors.
- [x] Add mass-export and permission-change detectors using registered audit action codes.
- [x] Add the centralized email template and worker dispatch.
- [x] Add Security Alerts UI with evidence links and truthful email states.
- [x] Add local/optional GeoIP adapter with safe unavailable state.

### Phase 4 — Verification and release readiness

- [x] Run migrations against an isolated copy of the development upgrade path.
- [x] Verify the fresh-install schema in an isolated database.
- [x] Run PHP/JavaScript syntax checks.
- [x] Run targeted authentication, session-revocation, alert, email-policy, tenant, CSRF, RBAC, SPA, responsive, and impersonation tests.
- [x] Run focused route-security guards and modernization checks; record environment-owned failures separately.
- [x] Run the relevant Playwright suite across desktop, tablet, and mobile widths.
- [ ] Verify scheduler/worker operation and one production-owned email round trip before calling email alerts production-ready.

## 12. Mandatory Test Matrix

### Session lifecycle

- Password-only and 2FA login each create one active session and one truthful success event.
- PHP session-ID regeneration does not orphan the active record.
- Existing sessions are safely registered after deployment.
- Normal logout, inactivity timeout, account suspension, one-session revoke, and all-device revoke work.
- A revoked session is denied on the next HTML and AJAX request.
- Concurrent sessions on multiple browsers remain independent.
- Impersonation keeps the Super Admin as owner and target user as effective identity.

### Tenant and permission boundaries

- Every list/count/revoke/alert query requires the current `institution_id`.
- Cross-tenant session, alert, user, email, and request identifiers return no data.
- View-only permission cannot revoke or resolve.
- Audit Logs permission alone cannot manage sessions.
- Student/staff/admin accounts have no access by default.

### Alert correctness

- Threshold is not reached early and creates one deduplicated alert when reached.
- Repeated events increment the incident without email flooding.
- Unknown identifiers remain restricted and do not notify an arbitrary tenant.
- New-device detection occurs only after successful authentication.
- Export/permission actions map only from registered canonical action codes.
- No secret or raw session/device token appears in database alerts, UI, logs, exports, or email.

### Email and operations

- Disabled, queue, and sync modes preserve truthful alert/email states.
- Queue retry, suppression, permanent failure, uncertain provider state, and worker restart are handled.
- Security alert creation survives temporary email failure.
- Recipient selection is active verified tenant Super Admin only.
- Retention cleanup does not remove open incidents or legal-hold evidence.

### UI and performance

- Desktop/tablet/mobile layouts remain usable without horizontal overlap.
- Keyboard focus, confirmations, empty/error/loading states, and screen-reader labels pass.
- Heartbeats are throttled and indexed; normal page loads do not write on every request.
- Large session/event histories use indexed pagination, not unbounded browser filtering.

## 13. Implementation Progress (2026-10-18)

- Session registration, validation, heartbeat, logout, inactivity expiry, impersonation identity tracking, tenant-scoped revocation, and audit/authentication evidence are implemented.
- The responsive Security Center, granular permissions, SPA route, server-enforced actions, alert triage, local-only optional GeoIP, and centralized durable alert email integration are implemented.
- The official MaxMind reader is packaged locally, and the production workflow verifies the private GeoLite2 City database before setting `GEOIP_DB_PATH`; no IP is sent to an external lookup service.
- PHP and JavaScript syntax, focused Security Center checks, database-backed session/alert isolation and revocation, authentication events, audit retention, RBAC hierarchy, impersonation, email transport security, endpoint security guards, SPA URL handling, and invalid-route fallback pass.
- Fresh-install import, m220 upgrade behavior, and the m221 delivery-state bridge pass on an isolated MariaDB 10.4 instance. The m221 migration also passes a second idempotent run with both foreign keys and all nine columns intact. No destructive repair was attempted against the damaged default local MariaDB data directory.
- The expanded runtime suite passes password/2FA finalization, lazy deployment registration, blocked-account denial, normal logout, inactivity expiry, independent browser sessions, revoke-one, revoke-all-except-current, cross-tenant denial, unknown-identifier fail-closed behavior, all five alert rules, multi-recipient delivery state, and retention boundaries.
- The Security Center Playwright scenario passes at desktop, tablet, and mobile widths. It verifies independent browser contexts, live revocation, accessible tabs, no document-level horizontal overflow, and denial of the revoked browser on its next request.
- The modernization audit passes PHP/JavaScript syntax, UI/CSS consistency, and encrypted-backup integrity. Its restore drill cannot parse the isolated test host value `127.0.0.1:33117`; that existing audit-tool limitation is not treated as a feature failure.
- The modernization audit subsequently passed at 100% against an isolated standard-port database, including a 150-table backup/restore comparison. The `v4.4.0-rc11` production package contains all required session, alert, migration, worker, and Security Center files and contains no forbidden development or secret paths.
- Production-readiness previously passed 13 checks and identified two deployment-owned failures: no current email-worker heartbeat and an enabled Brevo provider without a compliant webhook token. A later rerun was bounded and stopped after the audit exceeded its execution window; no new failure was inferred from that incomplete run.
- The remaining acceptance gate is operational: configure/verify the production queue worker and Brevo webhook secret, then complete one production-owned email round trip. In-application alerts remain durable and usable while email is unavailable.
- On 2026-10-18, the local database service was restored and the focused static and database-backed Security Center suites passed in full. Authentication-event and email-transport security tests also passed, and the local production-readiness audit reported `15 PASSED | 0 WARNINGS | 0 FAILED`.
- The runtime test was hardened for populated databases: it now creates dedicated tenants, measures session totals from a baseline, verifies only its own session and recipient fixtures, and dispatches only that tenant's pending alerts. This prevents a test run from processing unrelated tenant alerts. Interrupted-run artifacts addressed only to `@example.invalid` were removed and a follow-up audit confirmed zero remaining test institutions, users, alerts, email logs, or queued messages.
- A live SMTP diagnostic was accepted by Brevo and received by the institution mailbox with SPF, DKIM, and DMARC passing. Its Email Center record remained at `PROVIDER_ACCEPTED`; investigation identified EMAIL-106: Brevo reuses the callback `id` as a webhook identifier, while the application had treated it as a unique event identifier. The local fix derives a stable per-event fingerprint, preserves replay protection, and passes the focused provider-event and email-transport suites. Production must deploy this fix and complete one fresh callback round trip before the email acceptance gate is closed.
- A fresh diagnostic after deploying EMAIL-106 still remained at `PROVIDER_ACCEPTED`. EMAIL-107 identified the next production boundary: the callback endpoint accepted bearer authentication only from `HTTP_AUTHORIZATION`, while CGI/FastCGI can expose it as `REDIRECT_HTTP_AUTHORIZATION` or through the request-header API. The endpoint and Apache/LiteSpeed rule now preserve and resolve all three paths without weakening token validation. A fresh production callback remains required after deployment.
- A new diagnostic created after EMAIL-107 was deployed still remained at `PROVIDER_ACCEPTED`, isolating the failure to edge handling of the callback credential. EMAIL-108 registers Brevo's supported `X-ScholarAIMS-Webhook-Token` custom header alongside bearer auth and accepts either through the same constant-time secret comparison. Production must deploy the change, reconnect Brevo once so the remote webhook receives the custom header, and send one fresh diagnostic; previously discarded callbacks are not replayed.

## 14. Retention and Cleanup

Initial policy, subject to legal review:

- Active records: retained while active.
- Logged-out/expired/revoked operational session rows: 180 days.
- Security alerts: 12–18 months, aligned with authentication-event policy.
- Approximate location enrichment: no longer than the parent session/alert record.
- Open incidents and legal-hold evidence are excluded from automatic deletion.

Cleanup is bounded, tenant-safe, auditable, and must not delete canonical authentication/audit history outside its existing retention service.

## 15. Known Restrictions and Conflict Decisions

1. **Exact map location is impossible from IP alone.** Only approximate location will be shown.
2. **Remote cookies cannot be erased.** Revocation is enforced server-side on the next request.
3. **Unknown attempts may not resolve to a tenant.** They remain in restricted platform telemetry rather than being exposed to a customer institution.
4. **Mobile/VPN IP changes cause false positives.** Rules use conservative severity and cooldowns.
5. **Current “academic session” code is unrelated.** New classes/tables use “login session” naming to avoid conflict with `academic_sessions` and the existing Session Manager.
6. **Impersonation is not a second login.** Owner and effective identities remain separate.
7. **Email is not the source of truth.** A failed or disabled mail channel cannot erase the in-application alert.

No architectural blocker prevents implementation. The main production dependencies are running the database migration, keeping the existing email worker healthy, configuring trusted proxies correctly, and optionally installing an approved local GeoIP database.

## 16. Completion Gate

This goal is complete only when:

- Active sessions are accurately registered, updated, expired, and revoked.
- Revoke-one and revoke-all are enforced on the next request across portals and AJAX routes.
- Owner/effective identity remains correct during Super Admin impersonation.
- All five alert classes are durable, deduplicated, visible, and tenant-safe.
- Security email uses the centralized delivery lifecycle with truthful states.
- Approximate location is clearly labelled and degrades safely when unavailable.
- Every state change is CSRF-protected, permission-controlled, rate-limited, and audited.
- Upgrade and fresh-install schemas match.
- The mandatory targeted tests and release audits pass with recorded evidence.

## 17. Requirement-by-Requirement Completion Audit (2026-10-17)

| Requirement | Verification evidence | Result |
| :--- | :--- | :--- |
| Register and maintain independent login sessions | Database-backed runtime tests cover password login, 2FA, lazy registration, heartbeat, logout, inactivity expiry, and multiple browser sessions | Proven |
| Revoke one session or all other sessions | Runtime and Playwright tests verify server-side revocation, current-session protection, and denial on the revoked browser's next request | Proven |
| Preserve exact permissions while impersonating | Owner/effective identity tests verify that the Super Admin remains the session owner while the target account keeps its own restrictions | Proven |
| Enforce tenant and account boundaries | Cross-tenant, blocked-account, inactive-staff, unknown-identifier, permission, CSRF, and endpoint-guard tests pass fail-closed | Proven |
| Record five durable alert classes | Repeated login failures, new device, new network/IP, mass export, and permission-change rules pass runtime tests with dedupe and occurrence counts | Proven |
| Notify every eligible Super Admin safely | Runtime tests verify separate per-recipient delivery records, verified active recipients only, recipient HMAC storage, and centralized mail dispatch | Proven in application |
| Preserve truthful email state when delivery is unavailable | Disabled/queued/failure behavior is retained in durable alerts and delivery rows; email is not treated as the source of truth | Proven in application |
| Show approximate location safely | Optional local GeoIP resolution is labelled approximate and degrades to unavailable without network lookup | Proven |
| Provide a responsive and accessible Security Center | Playwright passes desktop, tablet, and mobile layouts, accessible tabs/confirmations, no document overflow, and live revocation | Proven |
| Keep upgrade and fresh-install schemas aligned | Fresh schema import passes; migrations m220 and m221 pass isolated upgrade and repeated idempotency checks with expected constraints | Proven |
| Preserve audit, retention, and release safeguards | Authentication/audit/retention/RBAC tests pass; modernization audit passes 100%, including a 150-table backup/restore comparison | Proven |
| Publish the implementation to production | Commit `7d21e3db` was pushed to `4.3.0-dev`; GitHub Actions run [#53](https://github.com/aniqueali29/scholaraims/actions/runs/39031267061) completed successfully and published `v4.4.0-rc11` to production commit `e3b03e93` | Proven |
| Keep the production queue worker continuously healthy | Production-readiness reports no worker heartbeat within the required 120-second window | Pending deployment operation |
| Authenticate Brevo callbacks and complete one real email round trip | A live diagnostic reached the institution mailbox with SPF, DKIM, and DMARC passing, proving SMTP delivery. EMAIL-106 explains why its `delivered` callback was discarded after `request`; the corrected callback identity passes locally and awaits deployment plus one fresh live round trip | Pending corrected-callback deployment |

### Deployment acceptance decision

The application code, schema, authorization, UI, automated tests, production package, and deployment are complete and proven. The 2026-10-18 local audit confirms that a healthy worker heartbeat and compliant webhook secret satisfy the automated readiness checks, but this is local evidence only. Email alerts must not be called production-ready until both pending deployment operations pass on the live installation. The live Security Center route was reachable and preserved its redirect target, but the available browser session was unauthenticated and CAPTCHA-protected. The Hostinger management connector is installed locally but is not exposed as a callable tool in this running session, so production worker/secret changes were not attempted through an unsafe shell, CAPTCHA bypass, or undocumented API workaround.

