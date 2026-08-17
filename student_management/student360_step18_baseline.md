# Step 18 — Student 360° Profile Modal Baseline Inventory

## 1. Overview & Baseline Metrics
* **Target File:** [`student_management/admin_view_student_modal.php`](file:///c:/xampp/htdocs/scholaraims/student_management/admin_view_student_modal.php)
* **Baseline Line Count:** **562 lines** (26,055 bytes)
* **Service File:** [`includes/StudentService.php`](file:///c:/xampp/htdocs/scholaraims/includes/StudentService.php)
* **Service Baseline Line Count:** **1,147 lines** (54,201 bytes)
* **Client Caller:** `students.js` via AJAX GET request `admin_view_student_modal.php?student_id={id}`
* **Response Type:** HTML Modal Fragment injected into modal body container `#viewStudentModalBody`.

---

## 2. Baseline SQL Query Inventory

| # | Purpose | Table(s) | Bound Params | Fetched Fields |
| :-: | :--- | :--- | :--- | :--- |
| **1** | Student Profile Details | `students` | `id` (int), `institution_id` (int) | `*` from `students` |
| **2** | Attendance Statistics | `attendance` | `student_id` (int) | `total_days`, `present`, `absent`, `late`, `excused` |
| **3** | Recent Attendance History | `attendance` | `student_id` (int) | `*` (Limit 30, `ORDER BY date DESC`) |
| **4** | Performance Statistics | `performance` | `student_id` (int) | `total_exams`, `avg_percentage`, `max_percentage`, `min_percentage` |
| **5** | Subject-Wise Performance | `performance p` JOIN `subjects s` | `student_id` (int) | `s.subject_name`, `avg_percentage`, `exam_count`, `max_percentage`, `min_percentage` |
| **6** | Recent Exam Results | `performance p` JOIN `subjects s` | `student_id` (int) | `p.*`, `s.subject_name` (Limit 10, `ORDER BY p.exam_date DESC, p.created_at DESC`) |
| **7** | Due / Recent Homework | `homework h` LEFT JOIN `subjects s` | `institution_id` (int), `class_name` (string) | `h.*`, `s.subject_name` (Limit 5, `ORDER BY h.due_date DESC`) |
| **8** | Active Announcements | `announcements` | `institution_id` (int) | `*` (Limit 3, `WHERE audience IN ('all', 'students') ORDER BY created_at DESC`) |

---

## 3. Baseline Calculations & Logic
1. **Attendance Rate:**
   ```php
   $attendance_percentage = $attendance_stats['total_days'] > 0 
       ? round(($attendance_stats['present'] / $attendance_stats['total_days']) * 100, 2) 
       : 0;
   ```
2. **Average Score Color Coding:**
   ```php
   $avg = max(0, min(100, (float)($perf_stats['avg_percentage'] ?? 0)));
   $avgColor = $avg >= 80 ? 'text-theme-primary' : ($avg >= 60 ? 'text-theme-warning' : 'text-theme-danger');
   ```
3. **Subject Progress Bar Styles:**
   Dynamic CSS rules mapping top 3 subjects to `.student-subject-progress-{idx}` width.
4. **Attendance Badge Status Mapping:**
   Maps status (`present`, `absent`, `late`, `excused`) to respective FontAwesome icons and `.badge-{status}` classes.

---

## 4. Baseline DOM & JavaScript Contracts

### Critical DOM Identifiers
* **Canvas IDs for Charts:** `#performanceChart_v2`, `#attendanceChart_v2`
* **Print Action Selector:** `[data-student-modal-action="print"]`
* **CSS Classes:** `.stat-card`, `.glass-panel`, `.glass-header`, `.attendance-badge`, `.student-attendance-progress`, `.student-attendance-progress-bar`, `.student-chart-sm`, `.student-table-row`, `.student-homework-subject`, `.student-ann-date`

### Chart Rendering Hooks
* `mountChart('attendanceChart_v2', config)` — Doughnut chart with Emerald (#10B981), Red (#EF4444), Amber (#F59E0B), Blue (#3B82F6).
* `mountChart('performanceChart_v2', config)` — Bar chart with primary blue rgba(59, 130, 246, 0.8) and max score 100.
* Font styling: `Chart.defaults.font.family = "'Inter', sans-serif"`, `Chart.defaults.color = '#475569'`.

---

## 5. Security & Gatekeeping Contracts
* **Session Authentication:** `!isset($_SESSION['user_id'])` ➔ HTTP 401 response with HTML error message.
* **RBAC Permission:** `!checkPermission('students')` ➔ HTTP 403 response with HTML error message.
* **Institution Approval & Tenant Scoping:** `requireInstitutionApproval($conn)` with strict `institution_id = ?` scoping on student retrieval.
* **Input Validation:** `intval($_GET['student_id']) <= 0` ➔ HTTP warning alert.
* **CSP Nonces:** All inline `<style>` and `<script>` blocks use `nonce="<?= CSP_NONCE ?>"`.

---

## 6. Proposed Step 18 Refactoring Architecture

```mermaid
graph TD
    Client[students.js: viewStudent / AJAX GET] --> Controller[admin_view_student_modal.php<br/>Thin AJAX Controller]
    Controller --> Service[StudentService::getStudent360Profile]
    
    Controller --> V1[views/students/profile_modal/header_summary.php]
    Controller --> V2[views/students/profile_modal/tab_overview.php]
    Controller --> V3[views/students/profile_modal/tab_attendance.php]
    Controller --> V4[views/students/profile_modal/tab_performance.php]
    Controller --> V5[views/students/profile_modal/tab_homework.php]
    Controller --> V6[views/students/profile_modal/tab_fees.php]
```
