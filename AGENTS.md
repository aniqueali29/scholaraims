# ScholarAIMS — Agent & Developer Instruction Guide

> **MANDATORY FIRST STEP FOR AI AGENTS & DEVELOPERS:**
> Before making architectural, security, database, licensing, or major feature changes, inspect `Plan and Management of the Project/` and read the relevant project documentation referenced below.
>
> **Documentation location:** All new project-authored Markdown files must be created inside `Plan and Management of the Project/`. Keep only this root `AGENTS.md` bootstrap and third-party documentation beside vendored dependencies outside that folder.

---

## 1. Documentation Index & Hierarchy

| Document | Purpose & Scope |
| :--- | :--- |
| **[AGENTS.md](file:///c:/xampp/htdocs/scholaraims/AGENTS.md)** | **Mandatory entry point**: Core development rules, constraints, and baseline standards. |
| **[docs/PROJECT_CONTEXT.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/docs/PROJECT_CONTEXT.md)** | **Architecture & System Model**: Product status, tenant isolation, services, licensing, and security baseline. |
| **[docs/DEVELOPMENT_WORKFLOW.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/docs/DEVELOPMENT_WORKFLOW.md)** | **Implementation Standard**: Step-by-step feature protocol, migrations, testing tiers, and reporting format. |
| **[email_issues.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/email_issues.md)** | **Mandatory Email Standard**: Active email issue register, centralized delivery flow, prohibited bypasses, and required tests for every email-related change. |
| **[sms_issues.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/sms_issues.md)** | **Mandatory SMS/WhatsApp Standard**: Active messaging issue register, centralized outbox flow, gateway security, delivery lifecycle, and required tests. |
| **[communication_issues.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/communication_issues.md)** | **Mandatory Unified Communication Standard**: Cross-channel authorization, privacy, lifecycle, queue, provider, monitoring, and deployment issue register with remediation guidance. |
| **[logs.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/logs.md)** | **Mandatory Audit & Authentication Logging Standard**: Active issue register, actor classification, DPA controls, target event schema, Audit Logs UI specification, rollout plan, and required verification matrix. |
| **[issue.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/issue.md)** | **Actionable Issue Tracker**: Current active bug/enhancement backlog (resolved items remain historical). |
| **[security.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/security.md)** | **Security Reference**: Detailed threat model, cryptographic standards, upload validation, and audit history. |
| **[RELEASE_CHECKLIST.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/RELEASE_CHECKLIST.md)** | **Release Protocol**: Production packaging checklist, exclusion boundaries, and deployment verification drills. |
| **[foxpro.md](file:///c:/xampp/htdocs/scholaraims/Plan%20and%20Management%20of%20the%20Project/foxpro.md)** | **Legacy Migration Guide**: FoxPro ERP business logic extraction, formula decoding, and data migration blueprint. |

---

## 2. Core Project Rules

### 1. Active Development Status & Verified Baseline
- **Status**: ScholarAIMS is an **actively developed product**, not a finished or frozen codebase.
- **Released Baseline**: **`v4.2.0` at commit `aad3505`**.
- Passing E2E test suites, modernization audits, and fresh-install tests confirm baseline stability; they do **not** mean the project is complete.
- **Current Release Candidate**: `v4.4.0-rc4` (`SA_VERSION = '4.4.0-rc4'`). Uncommitted working-tree changes must never be described as part of HEAD or as a "clean" repository when untracked/modified files exist.
- **Released Baseline Candidate**: **`v4.3.0`**.
- **Immutable Release Packaging Rule**: Once a version has been released, changed source code must never be packaged under that same released version number. Packaging tools (`tools/build_release_package.php`) output development builds as `scholaraims-v{version}.zip` (e.g. `scholaraims-v4.3.0-dev.zip`) and prevent accidental overwrite of immutable historical production packages.

### 2. Architectural Standard
- **Pattern**: Strict `Controller → Service Layer → View Partials` structure.
- Keep controllers thin and orchestrational. All business logic, queries, and data validation belong in domain services (`includes/*Service.php`).
- Views (`student_management/views/` and auth layouts) focus purely on presentation and utilize shared components.
- **Reuse Before Creating**: Always search existing services, helpers, and components before introducing new abstractions or database tables.

### 3. Non-Negotiable Security Baseline
- **Local Assets Only**: 0 external CDN dependencies (`cdnjs`, Google Fonts, etc.). All assets are vendored locally.
- **Modern UI Feedback**: Zero native browser dialogs (`alert()`, `confirm()`, `prompt()`). Use custom toast notifications (`showToast()`) and modal confirmation (`smartConfirm()`).
- **Strict Isolation & Scoping**: Every database read/write must be strictly tenant-scoped by `institution_id` (fail-closed).
- **Hardened Execution**: Prepared SQL statements everywhere, CSRF verification on all state-changing endpoints, strict CSP compatibility, centralized upload mime/extension validation, and PHP execution blocked in storage/upload directories.

### 4. Licensing Architecture
- **Controller Separation**: `license_server/` is an **independent, central licensing controller** hosted at `https://scholaraims.pro/`. It is strictly excluded from customer release packages.
- **Production Authority**: Client installations resolve licensing verification directly to:
  `https://scholaraims.pro/api/verify-license.php`
- **Zero Hostname Detection**: The customer portal hostname (`localhost`, `127.0.0.1`, LAN IP, domain) **never** selects or switches the licensing authority.
- **Development Override**: Local testbeds verify against a local licensing controller *only* via explicit environment override:
  ```env
  LICENSE_VERIFY_URL=http://localhost/scholaraims/license_server/api/verify-license.php
  ```
- **Single Authority & Outages**: There is exactly one authoritative licensing endpoint per installation. Network or server outages rely on local encrypted license caching/grace logic; they never fall back to alternate or hidden endpoints.

### 5. Environment Model
```text
Development (c:\xampp\htdocs\scholaraims)
    ↓
Testing / Staging (Isolated DBs & environments e.g., scholaraims_release_test)
    ↓
Production Package (dist/scholaraims-v{VERSION}-production.zip)
```
- Development contains local tooling, tests, and debugging helpers.
- Production ZIPs generated via `tools/build_release_package.php` represent clean customer distribution snapshots and must exclude all test/dev artifacts.

### 5A. Mandatory Live-Folder Development Rule
- Perform all ScholarAIMS inspection, editing, testing, and packaging directly in `C:\xampp\htdocs\scholaraims`.
- Do not create, use, or synchronize Codex/Git worktrees for this project, including paths under `C:\Users\hp\.codex\worktrees\`.
- If an agent starts with a worktree as its current directory, it must switch to `C:\xampp\htdocs\scholaraims` before reading or changing project files.

### 6. Proportional Testing Strategy
- **Small isolated edits**: PHP/JS syntax check + targeted unit/E2E spec.
- **Medium features**: Feature tests + RBAC permission checks + SPA navigation regression specs.
- **Major milestones / releases**: Full test suite (`tools/audit_modernization.php`, `tools/audit_production_readiness.php`, `tools/audit_route_security.php`, Playwright browser E2E, and fresh customer installation verification).
- **Test Data**: Use explicit prefixes (`DEV_TEST_`, `E2E_TEST_`, `RELEASE_TEST_`) and clean up all test records during teardown. Never claim a test passed without executing it.
- **Playwright Layout**: Keep all Playwright code and generated artifacts under root `playwright/`: specs in `playwright/specs/`, helpers in `playwright/helpers/`, screenshots in `playwright/screenshots/`, results in `playwright/test-results/`, and the HTML report in `playwright/report/`. Run Playwright commands from `playwright/`. Do not create Playwright folders under `tests/` or at repository root.

### 7. Stable Baseline Rule
- When asked to build a new feature, do **not** restart modernization, refactor unrelated modules, or declare the project finished.
- Implement the requested feature cleanly on top of the verified baseline, run proportional tests, and update the baseline safely.

### 8. Mandatory Email Delivery Standard
- Before adding or changing an email service, sender, template, notification, queue,
  worker, scheduled task, or provider integration, read and follow `Plan and Management of the Project/email_issues.md`.
- All application email must use the centralized delivery policy and respect System
  Email Mode. Feature code must not call SMTP/provider transports or queue storage directly.
- GUI-installed portals store installation email transport settings in protected global
  settings, editable only by the installer-created `super_admin`; credentials must be
  encrypted with `APP_KEY` and never redisplayed or logged. `MAIL_CONFIG_LOCKED=true`
  reserves transport configuration for managed deployment environments.
- Email work is incomplete until tenant scope, transactional outbox behavior, delivery
  states, secret redaction, worker operation, retry policy, and the mandatory email test
  matrix are verified.

### 9. Mandatory SMS and WhatsApp Delivery Standard
- Before adding or changing an SMS/WhatsApp sender, template, queue producer, worker,
  scheduled task, gateway, callback, report, or messaging setting, read and follow
  `Plan and Management of the Project/sms_issues.md`.
- All SMS and WhatsApp messages must use the centralized messaging policy and durable
  outbox. Feature code must not write `sms_queue`, call Twilio/SMS Gate directly, or
  trigger queue processing from browser workflows.
- Messaging work is incomplete until tenant scope, event toggles, consent/suppression,
  E.164 normalization, idempotency, atomic claims, retry/dead-letter behavior, provider
  acceptance versus final delivery, secret redaction, autonomous worker operation,
  retention, and the mandatory messaging test matrix are verified.

### 10. Mandatory Unified Communication Standard
- Before changing any cross-channel composer, recipient search, notification, monitor,
  provider callback, queue worker, scheduler, or shared communication UI, read and follow
  `Plan and Management of the Project/communication_issues.md` together with the relevant channel-specific register.
- Monitoring permissions are read-only. Sending, retrying, canceling, redacting,
  configuring credentials, and running live provider tests require separate explicit
  permissions enforced by the server.
- Contact data is returned only to roles with an explicit business need. Shared search
  endpoints must not expose phone or email fields merely because a role can find a student.
- Provider acceptance is never reported as final delivery. Cross-channel status names,
  health indicators, retries, and reports must preserve the full delivery lifecycle.
- Communication work is incomplete until authorization, tenant scope, CSRF, throttling,
  idempotency, immutable dispatch identity, autonomous workers, provider reconciliation,
  secret redaction, and proportional regression tests are verified.
