# STEP 46 — BASELINE AUDIT & CERTIFICATION REPORT
## Subjects Controller (`student_management/subjects.php`)

**Audit Date:** 2026-08-18  
**Auditor:** Antigravity  
**Subsystem:** Timetable & Scheduling Subsystem (Priority 1)  
**Status:** **CERTIFIED ✅ (Step 46 Complete)**

---

### 1. TARGET & SELECTION RATIONALE

[`student_management/subjects.php`](file:///c:/xampp/htdocs/scholaraims/student_management/subjects.php) was audited and selected as the **#1 candidate for Step 46** because:
1. **Primary Academic Subject Configuration Gateway**: At **178 lines (6.6 KB)**, it serves as the administrative controller for creating, listing, filtering, deleting, and force-deleting academic subjects across institution classes and departments.
2. **Zero Raw SQL Invariant**: It already delegates 100% of its data operations and mutations to [`includes/TimetableService.php`](file:///c:/xampp/htdocs/scholaraims/includes/TimetableService.php) (`getSubjectDropdownData`, `addSubject`, `deleteSubject`, `forceDeleteSubject`, `getSubjectsList`), maintaining **0 raw SQL statements** in the controller.
3. **View Shell Decomposition Candidate**: The presentation shell (HTML wrapper, navigation bar, style links, toast scripts, sub-partials `form.php` and `list.php`, and JS script tag) occupied ~55 lines of inline code that was cleanly decoupled into [`student_management/views/subjects/subjects_layout.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/subjects/subjects_layout.php).

---

### 2. BASELINE METRICS

- **File Path:** [`student_management/subjects.php`](file:///c:/xampp/htdocs/scholaraims/student_management/subjects.php)
- **Baseline Lines:** **178 lines**
- **Baseline Bytes:** **6,559 bytes**
- **Direct SQL Queries in Controller:** **0 queries**
- **Primary Service:** [`includes/TimetableService.php`](file:///c:/xampp/htdocs/scholaraims/includes/TimetableService.php)
- **Primary View Layout Partial:** [`student_management/views/subjects/subjects_layout.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/subjects/subjects_layout.php)
- **Included Sub-Partials:**
  - `views/subjects/form.php`
  - `views/subjects/list.php`

---

### 3. CANDIDATE COMPARISON

| Candidate | Lines | Bytes | SQL Queries | Responsibilities & Concerns | Service Coverage | Risk | Priority |
|---|---:|---:|---:|---|---:|---|---|
| [`student_management/subjects.php`](file:///c:/xampp/htdocs/scholaraims/student_management/subjects.php) | **178** | **6.6 KB** | **0** | Subject management controller, active subject listing, form submission | **100% (TimetableService)** | Low | 🥇 **#1 (Selected)** |
| [`student_management/api/export_attachments.php`](file:///c:/xampp/htdocs/scholaraims/student_management/api/export_attachments.php) | 178 | 5.9 KB | 4 | Attachment export API | Low | Low | 🥈 #2 |
| [`student_management/global_attendance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/global_attendance.php) | 175 | 7.8 KB | 0 | Kiosk gate attendance scanner shell | 100% (AttendanceService) | Low | 🥉 #3 |

---

### 4. EXECUTION / ACTION INVENTORY

| Execution Path | HTTP Method | Trigger / Caller | Parameters | Data / Logic Provider | Response Format |
|---|---|---|---|---|---|
| `GET subjects.php` (Non-AJAX) | GET | Direct Browser / Navigation | `class`, `section`, `technology` | `TimetableService::getSubjectsList()` | Full HTML Page Shell |
| `GET subjects.php?ajax=1` | GET | `index.php` shell / SPA loader | `ajax=1`, `class`, `section`, `technology` | `TimetableService::getSubjectsList()` | View Layout Partial (`subjects_layout.php`) |
| `POST subjects.php?action=add_subject` | POST | `assets/js/subjects.js` | `action=add_subject`, `class_name`, `section`, `subject_name`, `tech_id`, `csrf_token` | `TimetableService::addSubject()` | JSON `{ status: string, message: string }` |
| `POST subjects.php?action=delete_subject` | POST | `assets/js/subjects.js` | `action=delete_subject`, `subject_id`, `csrf_token` | `TimetableService::deleteSubject()` | JSON `{ status: string, message: string }` |
| `POST subjects.php?action=force_delete_subject` | POST | `assets/js/subjects.js` | `action=force_delete_subject`, `subject_id`, `csrf_token` | `TimetableService::forceDeleteSubject()` | JSON `{ status: string, message: string }` |

---

### 5. SECURITY & ACCESS CONTROL CONTRACTS

1. **Authentication Gate**: Validates `$_SESSION['user_id']`. Unauthenticated users are redirected to login URL via `getLoginUrl($_SERVER['REQUEST_URI'])`.
2. **Role Gate**: If `$_SESSION['role'] === 'student'`, redirects directly to `student_portal.php`.
3. **Institution Approval Gate**: Enforces `checkInstitutionApproval($conn)`. Unapproved or non-suspended institutions redirect to `institution_register.php`.
4. **Permission Gate**: Enforces `checkPermission('subjects')`. Unprivileged users receive error message and redirect to `../dashboard/dashboard_home.php`.
5. **Session & Tenant Isolation**: Scopes all operations to `$institution_id` and `$active_session_id`.
6. **CSRF Protection**: Generates `$_SESSION['csrf_token']` and verifies POST requests using strict `hash_equals()`.

---

### 6. TIMETABLE SERVICE COVERAGE

[`includes/TimetableService.php`](file:///c:/xampp/htdocs/scholaraims/includes/TimetableService.php) completely encapsulates all subject management methods:
- `getSubjectDropdownData($userId, $userRole)`: Retrieves classes, sections, technologies, and role-based restrictions.
- `addSubject($userId, $userEmail, $postData, $isRestricted, $techIds)`: Validates and inserts a new academic subject.
- `deleteSubject($subjectId, $userEmail)`: Safe delete check preventing deletion of subjects bound to active timetables or marks.
- `forceDeleteSubject($subjectId, $userEmail)`: Forcefully deletes subject and unlinks dependencies.
- `getSubjectsList($filters, $isRestricted, $techIds)`: Retrieves filtered subject roster.

---

### 7. VIEW DECOMPOSITION & DOM INVARIANTS

The presentation shell extracted into [`student_management/views/subjects/subjects_layout.php`](file:///c:/xampp/htdocs/scholaraims/student_management/views/subjects/subjects_layout.php) maintains strict backwards-compatibility:
- HTML Wrapper & Bootstrap 5.3.3 / FontAwesome CDN headers (for non-AJAX requests)
- Navigation inclusion (`../includes/layout/nav.php`)
- Stylesheet links: `assets/css/student_owner_portal.css`, `assets/css/subjects.css`
- Toast message script invocation via `window.showToast`
- Sub-partial inclusions: `form.php` and `list.php`
- JS script import: `assets/js/subjects.js` with CSP nonce

---

### 8. BEFORE / AFTER METRICS

- **Controller (`student_management/subjects.php`):**
  - **Baseline:** 178 lines (6,559 bytes)
  - **Refactored:** 123 lines (4,561 bytes) (**-30.9% reduction**)
  - **Direct SQL:** 0 queries (maintained)
- **Extracted View Layout (`views/subjects/subjects_layout.php`):**
  - **New File:** 56 lines (2,168 bytes)
- **Verification Suite (`step46_verify.php`):**
  - **New File:** 16 test suites, 84 assertions (**100% Green**)
- **Full Regression (Steps 25–46):**
  - **Status:** **PASSING (22/22 suites green)**

---

### 9. CERTIFICATION STATEMENT

Step 46 is fully audited, refactored, verified, and **CERTIFIED ✅**. No breaking changes were introduced, all DOM invariants and security contracts remain intact, and all 22 regression suites (Steps 25–46) pass cleanly.
