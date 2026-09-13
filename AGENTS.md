# ScholarAIMS — Agent & Developer Instruction Guide

> **MANDATORY FIRST STEP FOR AI AGENTS & DEVELOPERS:**
> Before making architectural, security, database, licensing, or major feature changes, read the relevant project documentation referenced below.

---

## 1. Documentation Index & Hierarchy

| Document | Purpose & Scope |
| :--- | :--- |
| **[AGENTS.md](file:///c:/xampp/htdocs/scholaraims/AGENTS.md)** | **Mandatory entry point**: Core development rules, constraints, and baseline standards. |
| **[docs/PROJECT_CONTEXT.md](file:///c:/xampp/htdocs/scholaraims/docs/PROJECT_CONTEXT.md)** | **Architecture & System Model**: Product status, tenant isolation, services, licensing, and security baseline. |
| **[docs/DEVELOPMENT_WORKFLOW.md](file:///c:/xampp/htdocs/scholaraims/docs/DEVELOPMENT_WORKFLOW.md)** | **Implementation Standard**: Step-by-step feature protocol, migrations, testing tiers, and reporting format. |
| **[issue.md](file:///c:/xampp/htdocs/scholaraims/issue.md)** | **Actionable Issue Tracker**: Current active bug/enhancement backlog (resolved items remain historical). |
| **[security.md](file:///c:/xampp/htdocs/scholaraims/security.md)** | **Security Reference**: Detailed threat model, cryptographic standards, upload validation, and audit history. |
| **[optimized.md](file:///c:/xampp/htdocs/scholaraims/optimized.md)** | **Modular Architecture Reference**: Domain service layer breakdown, database indexing, and query optimizations. |
| **[RELEASE_CHECKLIST.md](file:///c:/xampp/htdocs/scholaraims/RELEASE_CHECKLIST.md)** | **Release Protocol**: Production packaging checklist, exclusion boundaries, and deployment verification drills. |
| **[foxpro.md](file:///c:/xampp/htdocs/scholaraims/foxpro.md)** | **Legacy Migration Guide**: FoxPro ERP business logic extraction, formula decoding, and data migration blueprint. |

---

## 2. Core Project Rules

### 1. Active Development Status & Verified Baseline
- **Status**: ScholarAIMS is an **actively developed product**, not a finished or frozen codebase.
- **Released Baseline**: **`v4.2.0` at commit `aad3505`**.
- Passing E2E test suites, modernization audits, and fresh-install tests confirm baseline stability; they do **not** mean the project is complete.
- **Current Release Candidate**: `v4.4.0-rc1` (`SA_VERSION = '4.4.0-rc1'`). Uncommitted working-tree changes must never be described as part of HEAD or as a "clean" repository when untracked/modified files exist.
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

### 6. Proportional Testing Strategy
- **Small isolated edits**: PHP/JS syntax check + targeted unit/E2E spec.
- **Medium features**: Feature tests + RBAC permission checks + SPA navigation regression specs.
- **Major milestones / releases**: Full test suite (`tools/audit_modernization.php`, `tools/audit_production_readiness.php`, `tools/audit_route_security.php`, Playwright browser E2E, and fresh customer installation verification).
- **Test Data**: Use explicit prefixes (`DEV_TEST_`, `E2E_TEST_`, `RELEASE_TEST_`) and clean up all test records during teardown. Never claim a test passed without executing it.

### 7. Stable Baseline Rule
- When asked to build a new feature, do **not** restart modernization, refactor unrelated modules, or declare the project finished.
- Implement the requested feature cleanly on top of the verified baseline, run proportional tests, and update the baseline safely.
