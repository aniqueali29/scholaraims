# STEP 32 — BASELINE AUDIT REPORT
## Academic Performance Export Engine (`student_management/performance_export.php`)

**Audit Date:** 2026-08-17  
**Auditor:** Antigravity  
**Subsystem:** Academic & LMS Subsystem (Priority 2 / Reporting Subsystem)  
**Status:** **PHASE 1 BASELINE LOCKED ⛔ (Awaiting Approval)**

---

## 1. EXECUTIVE METRICS & FILE COMPOSITION

| Metric | Target File Value | Subsystem Context |
|---|---|---|
| **File Path** | [`student_management/performance_export.php`](file:///c:/xampp/htdocs/scholaraims/student_management/performance_export.php) | Central export engine for academic performance summaries, individual transcripts, and printable gradebooks |
| **Total Lines** | **375 lines** | Monolithic Export Controller + Inline HTML Print Layout |
| **Total Bytes** | **17,948 bytes** | PHP Controller + CSV Streamer + Embedded HTML/CSS/JS |
| **PHP Logic (Direct SQL & Data Processing)** | ~280 lines (74.7%) | Direct multi-table aggregate queries, dynamic WHERE construction, date sanitization, CSV writer |
| **Inline HTML / CSS / JS (Print View)** | ~95 lines (25.3%) | Embedded Print/PDF template with Bootstrap styling and JS window triggers |
| **Direct Raw SQL Queries in Controller** | **4 prepared statements** | Includes complex 8-table aggregate query across `students`, `performance`, `global_attendance`, `fee_invoices`, `homework_submissions`, `homework`, `quiz_attempts`, `quizzes` |
| **Service Layer Coverage** | **0%** (`PerformanceService` exists from Step 29, but not used by export) | Target: 100% data delegation via `includes/PerformanceService.php` |
| **`step32_verify.php` Baseline Tests** | **44 / 44 PASSED (100%)** | Full baseline assertion coverage |

---

## 2. COMPLETE EXPORT FORMATS & ACTION INVENTORY

### Format 1: `csv` (Individual Student Mode — `$student_id > 0`)
- **Method**: `POST`
- **Output**: Streamed CSV file (`individual_report_{student_id}_{date}.csv`).
- **Data Sections**:
  1. Student Demographics (Name, Roll No, Father Name, Gender, DOB, Phone, Address, Class/Section).
  2. Overall Stats (Final Exam Avg, Final Quiz Avg, Final HW Avg, Attendance %, Fee Balance, Weighted Index).
  3. Detailed Exam History Roster (Date, Type, Title, Subject, Marks/Total, Percentage, Grade).
- **Sanitization**: All cell values sanitized via `sanitizeCsvRow()`.

---

### Format 2: `csv` (Class / Filtered Roster Mode — `$student_id = 0`)
- **Method**: `POST`
- **Output**: Streamed CSV file (`unified_performance_{date}.csv`).
- **Data Columns**:
  - `Student Name`, `Roll No`, `Father Name`, `Gender`, `DOB`, `Phone`, `Address`, `Class`, `Section`, `Exam Avg`, `Quiz Avg`, `HW Avg`, `Att. %`, `Fee Balance`, `Weighted Index`.
- **Row Limit**: Capped at 2,001 rows.

---

### Format 3: `pdf` (Printable HTML Gradebook View)
- **Method**: `POST`
- **Output**: Standalone HTML document formatted for browser printing and PDF generation.
- **Components**:
  - Print controls banner (`btnPrintPerfReport` ➔ `window.print()`, `btnClosePerfReport` ➔ `window.close()`).
  - Institutional Header (Institution Name, Date Period, Generation Timestamp).
  - Gradebook Table (Student Details, Class, Exam Avg, Quiz Avg, HW Avg, Weighted Index).
  - Footer Weights Legend (Calculated Weights: Exams 60% | Quizzes 25% | Homework 15%).

---

## 3. COMPLETE RAW SQL QUERY INVENTORY

| # | Query Template | Purpose | Scope & Binding |
|---|---|---|---|
| 1 | `SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?` | Session ID verification & ownership guard | `ii` (`$session_id`, `$institution_id`) |
| 2 | `SELECT id FROM students WHERE id = ? AND institution_id = ?` | Student ID verification & ownership guard | `ii` (`$student_id`, `$institution_id`) |
| 3 | `SELECT s.id, s.roll_no, s.name, s.class_name, s.section, s.father_name, s.gender, s.dob, s.phone, s.address, COUNT(p.id) as exams_taken, COALESCE(AVG(p.percentage), 0) as avg_exam_score, hw_stats.avg_hw_score, quiz_stats.avg_quiz_score, COALESCE(att_stats.att_percentage, 0) as att_percentage, COALESCE(fee_stats.fee_balance, 0) as fee_balance FROM students s LEFT JOIN performance p ... LEFT JOIN (...) att_stats ... LEFT JOIN (...) fee_stats ... LEFT JOIN (...) hw_stats ... LEFT JOIN (...) quiz_stats ... WHERE ... GROUP BY s.id ORDER BY s.class_name, s.roll_no LIMIT 2001` | Multi-table performance aggregation across exams, attendance, fees, homework, and quizzes | Dynamic params (dates, institution, filters) |
| 4 | `SELECT p.*, s.subject_name FROM performance p JOIN subjects s ON p.subject_id = s.id WHERE p.student_id = ? AND p.institution_id = ? ORDER BY p.exam_date DESC` | Detailed exam breakdown for individual student | `ii` (`$student_id`, `$institution_id`) |

---

## 4. SECURITY & ACCESS CONTROL CONTRACTS

1. **Authentication Gate**: Requires valid `$_SESSION['user_id']`. Responds with HTTP 401 if missing.
2. **Permission Gate**: Requires `checkPermission('performance')`. Responds with HTTP 403 if unauthorized.
3. **CSRF Validation**: Requires `hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])`. Responds with HTTP 403 if invalid.
4. **Institution Approval**: Enforces `requireInstitutionApproval($conn)`.
5. **Strict Tenant Isolation**: All queries explicitly bind `institution_id = ?`.
6. **Input Sanitization & Validation**:
   - Date regex: `/^\d{4}-\d{2}-\d{2}$/` and `DateTime::createFromFormat` calendar check.
   - Date ordering: `$start_date <= $end_date`.
   - String truncation: `class_name` (50 chars), `section` (20 chars), `exam_type` (50 chars).
7. **Audit Logging**: Logs `PERFORMANCE_EXPORT` and `PERFORMANCE_GENERATE` events via `logAdminAction()`.

---

## 5. CALCULATION INVARIANTS

1. **Weighted Academic Index**:
   - Proportional weighting formula evaluated via `calculateWeightedScore($exam_avg, $quiz_avg, $hw_avg)`.
   - Base weights: Exams 60%, Quizzes 25%, Homework 15%.
   - Handles partial evaluation when student has no quizzes or homework recorded.
2. **Attendance Percentage**:
   - `(SUM(status = 'present') / COUNT(*)) * 100` from `global_attendance`.
3. **Fee Balance**:
   - `SUM(total_amount - paid_amount)` from `fee_invoices`.

---

## 6. PROTECTED CERTIFIED DEPENDENCIES (STEPS 19–31)

The following certified modules must remain 100% intact and regression-free:
- [`includes/RoleService.php`](file:///c:/xampp/htdocs/scholaraims/includes/RoleService.php) & [`student_management/settings/role_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/role_management.php) (Step 31)
- [`includes/SessionService.php`](file:///c:/xampp/htdocs/scholaraims/includes/SessionService.php) & [`student_management/session_manager_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/session_manager_ajax.php) (Step 30)
- [`includes/PerformanceService.php`](file:///c:/xampp/htdocs/scholaraims/includes/PerformanceService.php) & [`student_management/performance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/performance_ajax.php) (Step 29)
- [`student_management/settings/module_management.php`](file:///c:/xampp/htdocs/scholaraims/student_management/settings/module_management.php) (Step 28)
- [`student_management/attendance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance_ajax.php) (Step 27)
- [`student_management/staff_library.php`](file:///c:/xampp/htdocs/scholaraims/student_management/staff_library.php) (Step 26)
- [`student_management/fees.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php) (Step 25)
- [`student_management/fee_reports.php`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php) (Step 24)
- [`student_management/students.php`](file:///c:/xampp/htdocs/scholaraims/student_management/students.php) (Step 19)

---

## 7. RECOMMENDED PHASE 2 DECOMPOSITION SCOPE

1. **Service Layer Extension** ([`includes/PerformanceService.php`](file:///c:/xampp/htdocs/scholaraims/includes/PerformanceService.php)):
   - `getPerformanceExportData(mysqli $conn, int $institutionId, array $filters): array`: Encapsulates validation, multi-table aggregate query, and exam history retrieval.
   - `streamPerformanceCsv(array $data, ?array $singleStudentDetails = null, ?array $examHistory = null): void`: Handles CSV generation and buffer flushing.
2. **View Extraction**:
   - Create [`student_management/views/performance/export_print_layout.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/performance/export_print_layout.php) for clean standalone printable gradebook HTML.
3. **Controller Slimming**:
   - Reduce [`student_management/performance_export.php`](file:///c:/xampp/htdocs/scholaraims/student_management/performance_export.php) from **375 lines** down to **< 75 lines** (**~80% reduction**).
   - **0 raw SQL queries** remaining in controller.

---

## 8. LOCKED BASELINE METRICS

| Metric | Baseline Lock Value |
|---|---|
| `performance_export.php` Lines | **375** |
| `performance_export.php` Bytes | **17,948** |
| Export Formats Handled | **2** (`csv`, `pdf`) |
| Raw SQL Queries in Controller | **4** (including 8-table aggregate query) |
| Service Layer Calls in Controller | **0** |
| `step32_verify.php` Baseline Tests | **44 / 44 PASSED (100%)** |

---

## 9. STEP 32 CERTIFICATION ✅

| Metric | Baseline | Post-Refactor | Result |
|---|---|---|---|
| `performance_export.php` Lines | 375 | **71** | **-304 lines (-81.1%)** |
| Raw SQL Queries in Controller | 4 | **0** | **100% Service Delegated** |
| Multi-Table Query Encapsulation | Procedural | `PerformanceService::getPerformanceExportData` | 8-table aggregate query encapsulated in Service |
| CSV Streaming Encapsulation | Procedural | `PerformanceService::streamPerformanceCsv` | Headers, buffering, and `sanitizeCsvRow` encapsulated |
| Print / PDF Layout Decomposed | Inline | `views/performance/export_print_layout.php` | Standalone print view partial |
| `step32_verify.php` Tests | 44 | **44** | **44 / 44 PASSED (100%)** |
| Status | In Progress | **CERTIFIED** | ✅ |

