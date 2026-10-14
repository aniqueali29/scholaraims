# Installer, Backup & Database Setup Issues

Audit date: 2026-10-13
Scope: fresh installation, hosted-database setup, encrypted backup creation, restore, scheduling, migrations, and verification tooling.

## Status legend

- `ACTIVE` — verified issue awaiting repair.
- `IN PROGRESS` — repair is being implemented and tested.
- `RESOLVED` — repair and targeted verification completed.

## Verified issue register

| ID | Priority | Status | Issue | Required outcome |
|---|---:|---|---|---|
| INS-001 | P0 | RESOLVED | Fresh installation ran migration `m173` before initializing `APP_KEY`, so a genuinely clean deployment failed. | The installation key is initialized before migrations and retained across a safe activation retry. |
| INS-002 | P0 | RESOLVED | PHP SQL-restore fallback could report success after a failed statement. | CLI and streaming PHP imports fail closed; foreign-key state and temporary validation databases are cleaned. |
| INS-003 | P1 | RESOLVED | Backup creation could package an archive after database dump, gzip, manifest, or ZIP failure. | Every stage now requires a successful, non-empty artifact before encryption and completion. |
| INS-004 | P1 | RESOLVED | Live restore lacked maintenance mode, serialization, staging validation, and automatic rollback. | Restores now have an independent lock, quiesce browser writes before the recovery snapshot, validate in an isolated database, and automatically restore the encrypted recovery point after destructive failure. |
| INS-005 | P1 | RESOLVED | Fresh setup could merge schema into a non-empty target database. | Host-created empty databases are supported; non-empty databases are rejected and failed installer-owned residue is cleared safely. |
| INS-006 | P1 | RESOLVED | License activation occurred before installation safely finalized local state. | Local state is staged first, remote activation is the last external mutation, and a protected pending key provides same-instance retry semantics. |
| INS-007 | P1 | RESOLVED | Backup dashboard could report protection active from a manual success while scheduled jobs failed. | Scheduled, local, and cloud health are evaluated independently and degraded status is displayed accurately. |
| INS-008 | P1 | RESOLVED | Backup compression, encryption, decryption, and PHP SQL fallback loaded entire archives/dumps into memory. | Backup crypto, compression, decompression, and native import/dump paths now stream bounded chunks. |
| INS-009 | P2 | RESOLVED | Stored SHA-256 described the plaintext ZIP rather than the downloadable archive. | The stored checksum now hashes the final encrypted `.slbackup`. |
| INS-010 | P2 | RESOLVED | Concurrent backups could select the same second-resolution filename. | Archive names include the unique job suffix and backup/restore operations are serialized. |
| INS-011 | P2 | RESOLVED | A failed daily job retained its lock and blocked retry for the day. | Failed and stale daily attempts can be reclaimed without permitting concurrent runs. |
| INS-012 | P2 | RESOLVED | Restore drill left plaintext SQL dumps and its temporary database behind. | The drill uses a unique database and unconditional database/file cleanup. |
| INS-013 | P2 | RESOLVED | Installer preflight omitted required extensions, upload limits, exact path writability, database emptiness, and database privileges. | Preflight now checks ZIP/zlib, effective upload capacity, paths, emptiness, and required DDL/trigger privileges before mutation. |
| INS-014 | P2 | RESOLVED | Migration runner ignored failure to record an applied migration. | Migration version recording now fails the pipeline when prepare or execute fails. |
| INS-015 | P2 | RESOLVED | Installer database-test endpoint lacked CSRF/rate boundaries and host validation. | Installer-scoped CSRF, throttling, and hostname/IPv4/port validation are enforced. |
| INS-016 | P2 | RESOLVED | Installer loaded Google Fonts despite the local-assets policy. | Setup uses the vendored Manrope font and works without a remote font request. |

## Audit evidence

- Current database: 152 tables, 22 triggers, approximately 345 MB.
- Backup jobs: 17 total, 1 completed manual job, 16 failed jobs, and 0 completed scheduled daily jobs.
- Latest encrypted archive passed SA_ENC_V1, HMAC, manifest, SQL-entry, uploads, license-cache, and safe-path checks.
- Stored checksum did not match the final `.slbackup` file hash.
- Clean isolated schema migration failed at `m173` without an early `APP_KEY`; the same pipeline passed all 202 migrations when the key was initialized first.
- Hosted empty-database restore compatibility test passed 6/6 checks.
- Root `backups/` currently contains 22 plaintext SQL dumps totaling approximately 2.53 GB.

## Repair order

1. INS-001, INS-002, INS-003, INS-005, INS-014.
2. INS-004, INS-006, INS-007, INS-009, INS-010, INS-011.
3. INS-008, INS-012, INS-013, INS-015, INS-016.

No issue may be marked resolved without an executed targeted check. Production financial/student data must never be used as disposable test data.

## Repair verification

Completed on 2026-10-13 without modifying production student or financial records.

- Installer hosted-database compatibility: 6/6 checks passed.
- Installer/backup reliability contract: 21/21 checks passed.
- Streaming encrypted archive round trip: 3/3 checks passed.
- Native dump fidelity: 5/5 checks passed, including views and triggers.
- Fail-closed SQL import and isolated validation: 4/4 checks passed.
- Isolated backup job, final checksum, unique naming, and failed-daily retry: 5/5 checks passed.
- Fresh schema migration with early `APP_KEY`: all migrations applied; schema reported current and contained application tables.
- Automatic encrypted rollback: pre-restore database state was recovered successfully.
- Modernization, production-readiness, and route-security audits returned exit code 0.
- The rebuilt production ZIP extracted into an isolated directory; fresh schema installation and packaged migrations passed. Its broader application smoke phase passed 54 checks and reported 3 unrelated finance/RBAC fixture assertions, which are not being hidden or counted as installer regressions.

The generated production ZIP is a local validation artifact only. No deployment or push is implied by this report.
