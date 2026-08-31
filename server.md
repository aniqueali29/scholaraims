# ScholarAIMS License Server Implementation Plan

## Objective

Turn `license_server/` into a small, reliable control plane for portal and add-on licensing. It must manage real license records, real assignments, and real audit history. Do not add decorative dashboards, placeholder pages, charts, robots, or fake institution data.

## Product Boundary

- `license_server/` is the private central licensing controller.
- It is hosted separately at `https://scholaraims.pro/` and is excluded from customer release ZIPs.
- Customer portals contact only the public verification APIs over HTTPS.
- The server never exposes secret configuration, raw database credentials, or administrative screens to unauthenticated users.
- Main portal licenses and paid add-on licenses are separate products, but both use the same portal Instance ID for assignment and support.

## Keep These Screens

### 1. Dashboard

Show only live data:

- Active portal licenses
- Suspended portal licenses
- Active add-on licenses
- Add-on keys awaiting activation
- Recent portal and add-on activations
- Recent administrative actions

Every number must come from the database. If no useful data exists, do not show a card for it.

### 2. Portal Licenses

Manage records in `licenses`.

Required actions:

- Issue portal license
- Search by customer email, license key, domain, or Instance ID
- Suspend and restore
- Delete only unassigned/test records, with confirmation and audit log
- Reset/transfer assignment after an explicit support decision
- Show customer email, key, plan, expiry, domain, public Instance ID, activation date, heartbeat, and status

Rules:

- Suspending a license must make the next portal verification fail.
- Transfer/reset must clear the domain and instance binding and write a detailed audit event.
- Do not silently overwrite an existing assignment.

### 3. Add-on Licenses

Manage records in `addon_licenses`.

Required actions:

- Issue an add-on key only for an email with an active portal license
- Search by customer email, add-on key, domain, or Instance ID
- Suspend and restore
- Revoke/delete only after confirmation and audit log
- Reset/transfer assignment after support approval
- Show key, add-on type, customer email, domain, institution ID, public Instance ID, expiry, activation date, heartbeat, and status

Rules:

- SMS Pro activation must require the same customer email as the portal license.
- A key can bind once to one domain, one public Instance ID, and one institution ID.
- A key assigned elsewhere must return a clear `403` response and must not change any existing assignment.

### 4. Activity Log

Show real `admin_activity_log` entries only.

Required fields:

- Time
- Admin email
- Action
- Target key or record ID
- Short details
- IP address when available

Use pagination and search. Do not create a separate fake analytics page.

### 5. Team & Access

Keep this only if multiple internal staff will use the licensing server.

Required actions:

- Create admin
- Suspend/restore admin
- Reset admin password through a secure workflow
- Prevent an admin from deleting or disabling their own final active account

## Hide Until Real

Remove from the sidebar or mark unavailable without a clickable route:

- Institutions
- Robots/automation pages
- Placeholder dashboards
- Any report with invented data

Do not build an institution management module unless a real multi-tenant licensing requirement appears. Current licensing assignments already show the portal domain, institution ID, customer email, and Instance ID.

## Database Changes

### `licenses`

Add these only if missing:

- `instance_id VARCHAR(20) NULL`
- Index for `instance_id`

Use the public `SAI-XXXX-XXXX` Instance ID shown in the customer portal. Do not store only an opaque client hash if support staff need to identify the installation.

### `addon_licenses`

Current required fields:

- `license_key` unique
- `addon_slug`
- `customer_email`
- `status`
- `expires_at`
- `domain`
- `app_instance_id` storing the public `SAI-...` Instance ID
- `institution_id`
- `activation_date`
- `last_check`
- `created_at`

Create idempotent migration files under `license_server/migrations/`. Update `license_server/schema.sql` for a fresh controller installation.

## API Requirements

### `api/verify-license.php`

- Verify portal license key and registered email.
- Bind or check the portal domain and public Instance ID.
- Return only minimal JSON: status, expiry, plan, and safe error message.
- Rate-limit requests by IP.
- Use prepared statements for every query.

### `api/verify-addon-license.php`

- Accept `addon_slug`, `license_key`, `customer_email`, `domain`, `institution_id`, and public `app_instance_id`.
- Validate the add-on key status and expiry.
- Require exact match with the add-on key's assigned customer email.
- Claim the assignment only when the key is unassigned.
- Reject a different domain, Instance ID, or institution ID with `403`.
- Update heartbeat only for a valid existing assignment.
- Never accept a customer-side signing secret.

## Security Rules

- All administrative pages require an authenticated license-server admin session and CSRF protection on every mutation.
- Administrative pages remain local/private; public access is API-only in production.
- Keep `config.php`, schema files, helpers, and internal includes blocked by Apache/Nginx.
- Do not use browser `alert`, `confirm`, or `prompt`; use the existing UI modal/toast pattern.
- Do not trust customer-provided email, domain, or Instance ID without checking them against the server-side license record.
- Log every issue, suspend, restore, reset/transfer, revoke, and admin-access change.

## Implementation Order

1. Audit existing routes and hide/remove placeholders from the sidebar.
2. Add idempotent schema migrations for portal Instance IDs and any missing add-on indexes.
3. Finish real Portal Licenses actions: issue, search, suspend, restore, transfer/reset, and audit log.
4. Finish real Add-on Licenses actions with the same operational controls.
5. Update both verification APIs to use the public `SAI-...` Instance ID consistently.
6. Build the dashboard from live counts and recent audit entries only.
7. Make Activity Log searchable and paginated.
8. Test all protected routes, API failure cases, assignment collisions, and support transfer flows.

## Acceptance Tests

- An active portal-license customer can receive an SMS Pro key.
- An unlicensed or suspended portal email cannot receive an SMS Pro key.
- Correct add-on key + portal email + Instance ID activates successfully.
- Wrong customer email returns `403`.
- Same key on another Instance ID/domain/institution returns `403`.
- Suspended portal or add-on key fails verification.
- A support reset clears the assignment and allows exactly one new activation.
- Every mutation creates one audit-log entry.
- Anonymous users cannot access administrative pages or state-changing APIs.
- Fresh schema plus migrations creates every required table/index.

## Non-Goals

- No Envato purchase-code automation yet.
- No customer-facing license-server dashboard.
- No fake institutions page.
- No generic plugin marketplace.
- No new billing or subscription system.

## Completion Standard

The server is ready only when every visible page has live data and a real action, all assignment changes are audited, and the full acceptance-test list passes.
