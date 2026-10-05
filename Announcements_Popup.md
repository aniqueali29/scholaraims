# ScholarAIMS Announcement Login Popup Plan

## Implementation Status

Implemented and locally verified on 2026-10-03. Migrations `m151` and `m152` are applied
to the local database and included in the fresh installer schema. Focused service, endpoint, Email,
SMS, fresh-schema, desktop browser, mobile browser, staff-shell, and student-shell checks
pass. Production installations must run the normal database migration command during
upgrade before enabling this channel.

## 1. Objective

Add an optional **In-Portal Login Popup** delivery channel for announcements.
Eligible active students and staff see an unread announcement after entering their
portal. The acknowledgement action remains disabled for a short mandatory viewing
period, then the user can select **I Understand**.

This is an independent portal delivery channel. It must not replace, block, duplicate,
or change the delivery rules of Email, SMS, or WhatsApp.

## 2. User Experience

- The announcement composer contains an independent `In-Portal Login Popup` switch.
- Email may be selected independently.
- SMS and WhatsApp remain mutually exclusive phone channels.
- Popup delivery can be combined with Email and either SMS or WhatsApp.
- The default mandatory viewing period is **5 seconds**.
- The popup has a visible progress bar and countdown.
- The close icon, Escape key, and backdrop click cannot dismiss it early.
- When the timer finishes, an **I Understand** button becomes enabled.
- Acknowledgement is recorded by the server, not trusted from browser storage.
- The next pending popup appears after acknowledgement. Announcements are never stacked.
- Each popup is shown once per fresh authenticated login session after acknowledgement.
- Refreshing the page or switching SPA modules does not create another presentation.
- Logging out and signing in again creates a new delivery opportunity while the announcement remains active.
- The popup body owns its scrollbar on small screens; the page behind it stays fixed.
- Keyboard focus remains inside the modal and returns safely after dismissal.
- Reduced-motion users receive the same countdown without unnecessary animation.

## 3. Eligibility Rules

Every query must fail closed and enforce all of these rules:

- The announcement belongs to the logged-in account's `institution_id`.
- The announcement is marked for popup delivery.
- The announcement belongs to the current academic session, or is explicitly all-time.
- `all` targets active students and active staff.
- `students` targets active students only and respects class targeting.
- `teachers` targets active, unblocked staff accounts only.
- Student eligibility uses the canonical student/account relationship and current class.
- Deleted announcements immediately stop appearing.
- Already acknowledged announcements do not appear again during the same login session.
- Ineligible, inactive, blocked, left, suspended, or cross-tenant accounts never receive it.

## 4. Data Model

### Announcements

Add:

- `show_login_popup TINYINT(1) NOT NULL DEFAULT 0`
- `popup_delay_seconds TINYINT UNSIGNED NOT NULL DEFAULT 5`

The server accepts only a bounded delay of 5 to 10 seconds. The first release keeps the
composer fixed at 5 seconds; the stored value allows a controlled future setting without
a schema rewrite.

### Acknowledgements

Create `announcement_popup_acknowledgements`:

- `id`
- `institution_id`
- `announcement_id`
- `user_id`
- `login_session_hash` (one-way hash of a server-generated per-login token)
- `student_id` nullable snapshot
- `first_presented_at`
- `acknowledged_at`
- `viewed_seconds`
- `created_at`, `updated_at`
- unique `(institution_id, announcement_id, user_id, login_session_hash)`
- tenant/account and announcement indexes

The acknowledgement table stores no raw session token, message copy, or contact details.
Announcement content remains canonical in `announcements`.

## 5. API and Service Boundary

Add a focused `AnnouncementPopupService`:

- `next(...)` returns at most one eligible unacknowledged announcement and records the
  first server presentation time idempotently.
- `acknowledge(...)` locks the acknowledgement row and rejects requests made before the
  mandatory server-side interval has elapsed.

Add a thin authenticated endpoint:

- `GET` fetches the next eligible popup.
- `POST` acknowledges one popup.
- POST requires CSRF.
- Both operations require a valid logged-in tenant and account.
- Responses contain only safe announcement fields.
- Requests are rate limited per institution and user.

The browser timer is presentation only. The server clock is authoritative.

## 6. Delivery Lifecycle

```text
Admin creates announcement
  -> announcement row and selected channel intents commit atomically
  -> Email uses MailService and System Email Mode
  -> SMS/WhatsApp use MessagingQueueService and durable outbox
  -> popup remains queryable from the canonical announcement row
  -> eligible account enters its portal shell
  -> client requests one pending popup
  -> server records first_presented_at
  -> five-second client countdown
  -> client submits acknowledgement with CSRF
  -> server verifies elapsed time and account eligibility
  -> acknowledged_at is stored
  -> client requests the next pending popup
```

Popup acknowledgement means only **displayed and acknowledged in the portal**. It must
never be reported as Email, SMS, or WhatsApp delivery.

## 7. Security and Reliability Requirements

- Tenant scope on every read, insert, update, and delete.
- Prepared SQL only.
- CSRF on acknowledgement.
- No account ID, institution ID, delay, or acknowledgement time accepted from the client.
- Server validates current audience, class, session, account status, and announcement state.
- Unique database key makes repeated clicks and retries idempotent.
- Server time prevents bypass by editing JavaScript, browser clocks, or request payloads.
- No popup content is stored in localStorage or sessionStorage.
- Safe HTML rendering: title, message, category, and attachment link are escaped.
- Attachments continue through the existing authorized attachment endpoint.
- Endpoint errors do not block portal use forever; they fail quietly and retry on the next
  full portal entry.
- Forced password-change and security dialogs take priority over announcements.
- Deleting an announcement removes its pending popup eligibility; acknowledgement history
  may cascade/delete with the announcement because it is not delivery evidence for an
  external provider.

## 8. Benefits

- Important notices become visible without depending on an external provider.
- Institutions can combine low-cost portal delivery with Email or phone delivery.
- Per-account acknowledgement provides stronger evidence than a page view.
- Audience, class, session, and tenant targeting remain consistent with the notice board.
- One-at-a-time display avoids popup overload.
- Server-enforced timing discourages instant dismissal without trapping users permanently.
- The channel works for GUI-installed portals without extra provider credentials.
- External delivery failures do not prevent in-portal communication.
- The design scales with acknowledgements instead of pre-generating one row per recipient.

## 9. Known Limits

- Acknowledgement proves the popup remained open for the required interval; it cannot prove
  that a person understood or read every word.
- Offline users see the popup only after their next portal visit.
- Browser automation or accessibility tools can acknowledge after the required interval;
  this is expected and does not weaken account-level audit integrity.

## 10. Implementation Phases

1. Add idempotent migration and fresh-install schema.
2. Extend announcement validation and composer switch.
3. Add the tenant-safe popup service and endpoint.
4. Add one shared modal/client controller to staff and student portal shells.
5. Make forced password/security flows higher priority.
6. Add deletion and retention behavior.
7. Run focused database, service, endpoint, UI, and cross-channel regression tests.

## 11. Mandatory Test Matrix

- Popup off creates no popup eligibility.
- Popup on works with no external channel selected.
- Popup combines with Email plus SMS or Email plus WhatsApp.
- SMS and WhatsApp cannot both be selected.
- System Email Mode remains authoritative.
- Messaging event toggles and gateway policy remain authoritative.
- Student, staff, all-audience, class, session, and all-time targeting.
- Inactive/blocked/left/suspended and cross-tenant accounts are rejected.
- Acknowledgement before five seconds is rejected by server time.
- Valid acknowledgement is idempotent and survives refresh/new login.
- Deleted announcements disappear immediately.
- Multiple pending popups appear one at a time in deterministic order.
- Missing/invalid CSRF and unauthenticated requests fail closed.
- Long content remains inside the viewport on desktop and mobile.
- Escape/backdrop/close cannot bypass the mandatory interval.
- Forced password-change modal appears before announcements.
- Fresh installation and upgrade migration both contain the required schema.
- Existing Email, SMS, WhatsApp, announcement, permission, and endpoint security suites pass.

## 12. Completion Criteria

The feature is complete only when the schema, composer, service, endpoint, both portal
shells, server-enforced acknowledgement, accessibility behavior, and test matrix pass.
Production deployment must run the migration before administrators can select the channel.
