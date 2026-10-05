# ScholarAIMS v4.4.0-rc1 Development Notes

## Provisional Admission Workflow

- Added a paid-form-to-admission workflow with a stable `PA-YY-NNNNNN` provisional reference.
- A paid form voucher can now reserve a seat, join a deterministic waitlist, or use an authorized alternate placement.
- Admission and tuition challans are generated before the full student profile is entered.
- Challan consumer references use the provisional reference and invoice sequence; official roll numbers are not consumed early.
- Admission fee and tuition installment 1 are both mandatory before profile completion can proceed to confirmation.
- Final confirmation atomically assigns the official roll number, creates the student portal account, activates admission, and records history.
- Direct Add Student entry is retired and redirects staff to the paid form voucher workflow.

## Capacity And Expiry

- Added configurable provisional seat holds, defaulting to 72 hours.
- Capacity now separates confirmed seats, valid provisional holds, and eligible public registrations.
- Unpaid expired holds release their seats; records with received payments move to manual review instead of expiring silently.
- Late payment rechecks capacity before renewing an expired reservation.
- Added reporting for expiring reservations, expired records, and manual-review cases.

## Access And Finance Controls

- Admission lifecycle and admission-owned fields are available only in Admission context.
- Academic/HOD/staff student views cannot manage lifecycle or admission-form data.
- Finance retains payment collection rights without gaining admission confirmation rights.
- Technology and shift transfer fees use institution fee settings and protected override rules.
- Technology transfer previews and final actions use the selected technology's roll-number configuration.

## Database And Rollout

- Added idempotent migrations `m109_provisional_admission_foundation` and `m110_provisional_admission_rollout`.
- Fresh-install schema and upgrade migrations contain matching provisional fields and indexes.
- Existing pending records with official rolls or accounts are preserved on their legacy completion path.
- Added a guarded rollout setting for controlled activation.

## Verification

- Added service coverage for tenant isolation, duplicate conversion, last-seat concurrency, waitlist ordering, expiry, payment gates, and final confirmation.
- Added browser coverage from paid form voucher through challan printing, payment collection, profile completion, official roll assignment, and student login.
- Production readiness, route security, license resolution, PHP/JS syntax, UI consistency, schema parity, and backup/restore audits pass.

## Admissions Comparison

- Added tenant-scoped actual-admission comparison by academic session, technology, and normalized shift.
- Added equivalent elapsed-time and completed-session/current-intake-to-date modes with explicit cutoff dates.
- Added canonical per-student counting, lifecycle status scopes, zero-value rows, subtotals, totals, changes, percentages, and current share.
- Added screen, CSV, and A4 landscape printable outputs backed by the same comparison service result.
- Reconciled the reviewed 2025-2026 and 2026-2027 snapshot to all 22 FoxPro technology/shift rows and totals of 713 and 308.
- Added migration `m113_admission_report_session_boundaries` for missing reviewed session boundaries.

## Admissions Reports Development-Package Gate

- Built `scholaraims-v4.4.0-rc1-dev-20260930-043338.zip` with 1,191 files and SHA-256 `b7134532b39e4f67ce8703bb046d0f554e95e16a88d41deb8cb20e4ed25237be`.
- Verified comparison runtime files are included while tests, internal reports, repair tooling, `docs/`, and `license_server/` remain excluded.
- A clean isolated install created 123 tables, ran packaged migrations including `m113`, and passed service, tenant-isolation, authenticated route, CSV preview, and anonymous-access checks.
- Packaged-release validation passed 55 checks with 0 failures; teardown removed the isolated database and extracted directory.
- This was a development-package gate only. No production archive was created, published, deployed, tagged, or committed.

Development packages can be created without overwriting immutable release artifacts:

```powershell
C:\xampp\php\php.exe tools/build_release_package.php --dev
```
