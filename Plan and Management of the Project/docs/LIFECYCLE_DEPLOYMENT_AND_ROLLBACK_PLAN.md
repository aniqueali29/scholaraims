# ScholarAIMS — Student Admission Lifecycle Deployment & Rollback Plan

## 1. Executive Summary

This document establishes the production deployment protocol, backwards-compatibility architecture, and emergency rollback procedures for the **Student Admission Lifecycle Architecture** in ScholarAIMS.

The architecture was developed against an isolated sandbox database (`scholaraims_lifecycle_test`) without touching the live production database (`scholaraims`). All core service files contain automatic backwards-compatible fallback mechanisms (`LifecycleFeature::isAvailable($conn)`) ensuring zero production disruption prior to or during deployment.

---

## 2. Safety Baseline & Backwards-Compatibility Guarantees

### 2.1 Dynamic Schema Detection (`LifecycleFeature`)
- Core queries in [StudentService.php](file:///c:/xampp/htdocs/scholaraims/includes/StudentService.php), [AttendanceService.php](file:///c:/xampp/htdocs/scholaraims/includes/AttendanceService.php), [FeeInvoiceService.php](file:///c:/xampp/htdocs/scholaraims/includes/FeeInvoiceService.php), and [ExamResultService.php](file:///c:/xampp/htdocs/scholaraims/includes/ExamResultService.php) dynamically check:
  ```php
  if (LifecycleFeature::isAvailable($this->conn)) {
      // Modern lifecycle query using student_admissions
  } else {
      // Verified legacy query against students table directly
  }
  ```
- **Live Verification**: [test_production_schema_compatibility.php](file:///c:/xampp/htdocs/scholaraims/tests/test_production_schema_compatibility.php) confirms 10/10 tests pass on the unmigrated production database `scholaraims` with zero runtime errors or warnings.

### 2.2 Immutability & Audit Integrity
- **Foreign Key Delete Policy**: All lifecycle child tables (`student_admission_status_history`, `student_admission_roll_history`, `student_admission_refunds`) and parent links enforce `ON DELETE RESTRICT`.
- **Soft-Delete Guard**: `StudentService::deleteStudent()` and `StudentService::bulkDelete()` explicitly block physical deletion of any student having historical admission or lifecycle records.

### 2.3 Strict Multi-Tenancy Scoping
- All lifecycle services (`StudentAdmissionService`, `AdmissionLifecycleService`, `AdmissionTransferService`, `AdmissionRefundService`) enforce fail-closed `institution_id = ?` scoping on all reads, updates, state transitions, and linked financial records. Verified by [test_lifecycle_multitenancy.php](file:///c:/xampp/htdocs/scholaraims/tests/test_lifecycle_multitenancy.php) (22/22 checks passed).

---

## 3. Production Pre-Deployment Verification Checklist

Before deploying the lifecycle schema to `scholaraims`:
1. **Fresh Database Backup**:
   Run full production backup:
   ```bash
   php tools/create_backup.php
   ```
   Verify that a `.sql` file exists in `backups/` and passes integrity check via [verify_backup_integrity.php](file:///c:/xampp/htdocs/scholaraims/tools/verify_backup_integrity.php).
2. **Sandbox Regression Suites**:
   Confirm passing status on all 4 automated test suites:
   ```bash
   php tests/test_production_schema_compatibility.php  # 10/10 PASS
   php tests/test_admission_lifecycle_suite.php         # 14/14 PASS
   php tests/test_admission_lifecycle_regression.php    # 10/10 PASS
   php tests/test_lifecycle_multitenancy.php            # 22/22 PASS
   php tests/test_lifecycle_rbac_security.php           # 20/20 PASS
   ```
3. **Dry-Run Deployment**:
   Execute the deployment tool in read-only mode:
   ```bash
   php tools/deploy_lifecycle_schema.php
   ```

---

## 4. Production Schema Deployment Procedure

Once approved, execute the standalone deployment tool with the explicit `--execute-production` flag:

```bash
php tools/deploy_lifecycle_schema.php --execute-production
```

### What this tool does:
1. **Verifies database target**: Aborts if connected database is not `scholaraims`.
2. **Verifies recent backup**: Aborts if no verified `.sql` backup file is found.
3. **Creates 4 lifecycle tables** (`student_admissions`, `student_admission_status_history`, `student_admission_roll_history`, `student_admission_refunds`) using `CREATE TABLE IF NOT EXISTS` with `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci`.
4. **Enforces idempotency keys**: Adds `uq_inst_legacy`, `uq_refund_legacy`, and `idx_inst_session_roll`.
5. **Executes atomic backfill**: Iterates over all existing students in `students` (740 records across all institutions, 615 in Inst 1) and generates baseline `student_admissions`, `student_admission_status_history`, and `student_admission_roll_history` entries in a single ACID transaction.
6. **Zero FoxPro Migration**: Does NOT import any legacy FoxPro data.

---

## 5. Multi-Tiered Rollback Plan

If an unexpected issue arises post-deployment, choose the appropriate rollback tier:

### Tier 1: Zero-Downtime Code / Feature Flag Deactivation
If the application shows unintended behavior but the database is healthy:
1. In [includes/LifecycleFeature.php](file:///c:/xampp/htdocs/scholaraims/includes/LifecycleFeature.php), override `isAvailable()` to return `false`:
   ```php
   public static function isAvailable(mysqli $conn): bool {
       return false; // Force legacy fallback
   }
   ```
2. **Result**: The entire application immediately falls back to legacy queries against `students` without requiring database changes or server restarts.

### Tier 2: Database Schema Reversion (Dropping Lifecycle Tables)
If lifecycle tables must be removed:
1. Run MySQL rollback script:
   ```sql
   SET FOREIGN_KEY_CHECKS = 0;
   DROP TABLE IF EXISTS `student_admission_refunds`;
   DROP TABLE IF EXISTS `student_admission_roll_history`;
   DROP TABLE IF EXISTS `student_admission_status_history`;
   DROP TABLE IF EXISTS `student_admissions`;
   SET FOREIGN_KEY_CHECKS = 1;
   ```
2. `LifecycleFeature::isAvailable()` will automatically detect table absence on the next request and revert to legacy queries.

### Tier 3: Complete Database Disaster Recovery Restore
If data corruption occurred in `students` or fee tables:
1. Locate the pre-deployment backup:
   `backups/prod_for_lifecycle_test_*.sql` (or latest backup created before deployment).
2. Restore via MySQL CLI:
   ```bash
   mysql -u root scholaraims < backups/PRE_DEPLOYMENT_BACKUP.sql
   ```
3. Verify table counts and row counts:
   - `students`: 740 rows (615 Inst 1)
   - `student_admissions`: 0 rows

---

## 6. Git Codebase Rollback

To revert uncommitted working-tree application changes to the released `v4.3.0` baseline:
```bash
git checkout HEAD -- includes/AttendanceService.php includes/FeeInvoiceService.php includes/ExamResultService.php includes/StudentService.php includes/app_context.php student_management/views/students/
```

To retain changes in git history while stashing:
```bash
git stash push -m "admission_lifecycle_working_tree_save"
```
