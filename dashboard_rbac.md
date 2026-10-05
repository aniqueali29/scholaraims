# Dashboard RBAC Implementation Plan

## Goal

Make dashboard access explicit, fail-closed, and independent from operational module permissions.

An Admissions user must land directly on the Admissions Dashboard and must not see Executive, Faculty, or Finance dashboard choices. The same rule will apply to Finance and Faculty users. Root Super Admins retain cross-dashboard access.

## Current Problems

- Dashboard access is inferred from broad permissions such as `students`, `attendance`, `registration_records`, `finance`, and `fee_invoices`.
- The generic `hod` role is always treated as Faculty, so it cannot safely represent a Head of Admissions.
- Users with several operational permissions can accidentally receive several dashboard views.
- A user with no matching dashboard currently falls back to Executive.
- Dashboard permissions and admission lifecycle permissions are missing from the editable permission catalogs.
- Default permissions are duplicated across `RoleService`, `StaffService`, and `AuthService` and have drifted.

## Explicit Dashboard Permissions

- `dashboard_executive`
- `dashboard_faculty`
- `dashboard_finance`
- `dashboard_admissions`

Operational permissions remain separate and do not unlock dashboards.

## Role Matrix

| Role | Default Dashboard |
| --- | --- |
| Super Admin | All dashboards |
| Principal / Admin | All dashboards |
| Teacher / Academic HOD / Coordinator / General Staff | Faculty |
| Head of Admissions / Admissions Officer / Operator | Admissions |
| Head of Finance / Accountant | Finance |
| Student | Student Portal |
| Custom role without dashboard permission | No dashboard |

The Head of Admissions role slug is `admissions_hod`; the academic HOD remains `hod`.

## Security Rules

1. Sidebar visibility and dashboard routing use the same explicit capability result.
2. A requested unauthorized `view` never loads that dashboard's service or data.
3. Users with one dashboard permission see no dashboard switcher.
4. Users with no dashboard permission receive a clear access-denied dashboard state, never Executive fallback.
5. Operational controllers continue enforcing their own permissions independently.
6. Root roles with `all` retain all dashboards.
7. Every database operation remains scoped by `institution_id`.

## Implementation Phases

- [x] Add dashboard and admission operation permissions to the canonical role/staff catalogs.
- [x] Add `admissions_hod`, `admission_officer`, and `finance_hod` system role defaults.
- [x] Add an idempotent migration for existing system roles and staff dashboard entitlements.
- [x] Replace inferred dashboard access with explicit permission checks.
- [x] Remove Executive fallback for users with no dashboard permission.
- [x] Align sidebar Admissions/Finance dashboard visibility with explicit permissions.
- [x] Keep single-dashboard users on their assigned dashboard with no switcher.
- [x] Add access-matrix, direct-URL, sidebar, and browser regression tests.
- [x] Run syntax, RBAC, SPA, and browser verification.

## Verification Record

- Dashboard access matrix: 36/36 passed.
- Permission catalog, system-role defaults, custom-role isolation, and runtime authorization: passed.
- Role management and role/designation separation: passed.
- Admissions dashboard UI checks: 14/14 passed.
- Admissions Playwright dashboard suite: 10/10 passed.
- Focused Admin sidebar synchronization, Faculty isolation, and Finance isolation browser checks: passed.

## Future Finance Rule

`dashboard_finance` grants only the Finance Dashboard. Finance actions remain controlled separately by permissions such as `finance`, `fee_invoices`, payroll, reports, daybook, and settings. This prevents dashboard access from becoming a substitute for transaction authority.

## Non-Goals

- No permission based on designation text.
- No client-side-only authorization.
- No automatic access based only on department names.
- No change to student portal authentication.
