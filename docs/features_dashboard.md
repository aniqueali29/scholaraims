# ScholarAIMS — Role-Based Dashboard Architecture & Feature Specification

> **Document Status**: `ACTIVE ARCHITECTURAL SPECIFICATION & VERIFIED BASELINE`
> **Target Baseline**: `v4.3.0` (Released Baseline: `v4.2.0` at `aad3505`)
> **Implementation Status**: `COMPLETED & VERIFIED` (Phases 1-5: Executive, Faculty, Finance, Admissions, and Student Portal Dashboards implemented and 100% E2E verified)
> **Scope**: Customer ScholarAIMS ERP Only (`license_server/` platform controller is strictly separate)

---

## 1. Architectural Boundary & Platform Scope

### 1.1 Customer ERP vs Central Licensing Controller
ScholarAIMS maintains a strict separation of concerns between customer installations and the central licensing authority:

```text
Customer ScholarAIMS Installation (student_management/dashboard_home.php)
├── 1. Institution Executive / Admin Dashboard
├── 2. Teacher / Faculty Dashboard
├── 3. Finance & Accounts Dashboard
├── 4. Academic Operations / Department Dashboard
├── 5. Library Dashboard
├── 6. Admissions & Enrollment Dashboard
├── 7. Attendance & Gate Kiosk Dashboard
└── 8. Student Portal Dashboard

Separate Central Controller (license_server/ — Hosted at scholaraims.pro)
└── Platform / Multi-Institution Licensing Administration
    ├── Global Tenant / Instance Directory
    ├── Multi-Institution License Key Provisioning
    ├── Global Platform Population & Growth Analytics
    ├── Cross-Tenant Security & Failed Auth Incident Telemetry
    └── Global Server Quota & Storage Health Monitoring
```

> [!IMPORTANT]
> **Boundary Rule**: Platform-level multi-tenant administration, license issuing, and cross-institution telemetry belong exclusively to `license_server/`. Customer ScholarAIMS dashboards only reflect intra-institution data within the tenant's own database scope (`institution_id = ?`).

---

## 2. Identity, Role, & Capability Model Audit

An audit of the ScholarAIMS backend (`users`, `roles`, `departments`, `technologies`, `students`) reveals how identities and capabilities map in reality:

```mermaid
graph TD
    User([Authenticated User]) --> AuthSession[Session State: user_id, institution_id, role]
    AuthSession --> PermCheck[Module Permissions checkPermission & RoleService]
    AuthSession --> AcademicAssign[Academic Context: hod_id, coordinator_id, technology_id]
    AuthSession --> StaffDesignation[Staff Designation Title: users.designation]

    PermCheck --> CapEngine{Capability Resolution Engine}
    AcademicAssign --> CapEngine
    StaffDesignation --> CapEngine

    CapEngine --> DashAdmin[Executive Admin Dashboard]
    CapEngine --> DashFaculty[Faculty & Classroom Dashboard]
    CapEngine --> DashFinance[Finance & Accounts Dashboard]
    CapEngine --> DashDept[Academic Operations Dashboard]
    CapEngine --> DashLib[Library Operations Dashboard]
    CapEngine --> DashAdm[Admissions Pipeline Dashboard]
    CapEngine --> DashKiosk[Attendance Kiosk Dashboard]
```

### 2.1 Canonical Roles in Database (`users.role` Enum)
The database `users` table defines the following canonical role enum values:
- `admin`, `institution_admin`, `principal` → Full institutional authority.
- `teacher` → Classroom instruction, grading, and attendance.
- `accountant` → Invoicing, fees, and payments.
- `staff` → General institutional support.
- `hod` → Head of academic department.
- `coordinator` → Academic technology/program coordinator.
- `operator` → Data entry and registration records.
- `student` → Student portal access (`$_SESSION['student_id']`).

### 2.2 System Roles Seeded in `roles` Table (`RoleService.php`)
`RoleService::getSystemRolesMap()` seeds 8 predefined institutional roles with modular permission sets:
1. **Admin** (`role_slug: admin`): Permissions: `all`.
2. **Principal** (`role_slug: principal`): Permissions: `all`.
3. **Teacher** (`role_slug: teacher`): Permissions: `students,attendance,homework,performance,online_classes,quizzes`.
4. **Staff** (`role_slug: staff`): Permissions: `students,attendance`.
5. **HOD** (`role_slug: hod`): Permissions: `students,attendance,manage_classes,subjects`.
6. **Coordinator** (`role_slug: coordinator`): Permissions: `students,attendance,timetable,subjects`.
7. **Accountant** (`role_slug: accountant`): Permissions: `finance,fee_invoices,audit_logs`.
8. **Operator** (`role_slug: operator`): Permissions: `students,attendance,registration_records`.

### 2.3 Staff Designations vs Database Roles
In ScholarAIMS, job titles like **"Librarian"**, **"Senior Lecturer"**, **"Cashier"**, **"Registrar"**, or **"Gate Supervisor"** are stored in the freeform field `users.designation`. They are **not** separate database role enums.
- A **Librarian** is a `staff` user with `library` permission.
- An **Admissions Officer** is a `staff` or `operator` user with `registration_records` and `registration_form` permissions.
- A **Gate Operator** is a `staff` user operating the `attendance` kiosk terminal.

### 2.4 Parent Authentication Audit
- **Audit Finding**: ScholarAIMS currently has **NO authenticated parent accounts** or parent login table in the database.
- The `students` table stores guardian contact details (`father_name`, `parent_phone`) for SMS notification dispatches only.
- Therefore, the customer portal dashboard is strictly a **Student Portal Dashboard**. Parent login is classified as a future roadmap feature requiring a dedicated parent auth model.

---

## 3. Capability-Driven Dashboard Resolution Engine

Dashboards must be resolved by **capabilities and permissions**, not brittle string matches against job titles:

```php
// Conceptual Capability Resolution in DashboardService
public static function resolveDashboardView(array $user, array $institution): string {
    if ($user['role'] === 'student') {
        return 'student_portal';
    }

    $perms = $user['permissions'] ?? '';
    $isAdmin = in_array($user['role'], ['admin', 'institution_admin', 'principal']) || $perms === 'all';

    if ($isAdmin) {
        return 'institution_admin';
    }

    // Capability priority resolution for staff
    if (checkPermission('finance') || checkPermission('fee_invoices')) {
        return 'finance';
    }
    if (checkPermission('library')) {
        return 'library';
    }
    if (checkPermission('registration_records') || checkPermission('registration_form')) {
        return 'admissions';
    }
    if (checkPermission('homework') || checkPermission('quizzes') || $user['role'] === 'teacher') {
        return 'faculty';
    }
    if ($user['role'] === 'hod' || !empty($user['department_id'])) {
        return 'department_operations';
    }
    if (checkPermission('attendance')) {
        return 'attendance_kiosk';
    }

    return 'institution_admin'; // Fallback to general shell
}
```

---

## 4. Final Customer Dashboard Categories

---

### Category 1: Institution Executive / Admin Dashboard

> **Primary Users**: Institution Admin, Principal, Directors, Managing Committee
> **Eligibility**: `role in ['admin', 'institution_admin', 'principal']` OR `permissions === 'all'`

#### Available KPIs (`AVAILABLE NOW` / `REQUIRES DATA MAPPING`)
- **Total Enrolled Students**: Active student headcount (`StudentService::getStudentCount()`) [`AVAILABLE NOW`].
- **Active Faculty & Staff**: Total institutional staff count (`StaffService::getStaffCount()`) [`AVAILABLE NOW`].
- **Today's School Attendance**: Combined daily rate from gate scans and subject attendance [`AVAILABLE NOW`].
- **Monthly Fee Recovery**: Fees collected in current calendar month vs outstanding balance [`AVAILABLE NOW`].
- **Active Academic Session**: Current operational academic session name & date range [`AVAILABLE NOW`].
- **SMS Gateway Balance & Delivery**: Total messages queued/sent today, worker heartbeat [`AVAILABLE NOW`].

#### Available Quick Actions & Widgets
- **7-Day Attendance Trend Chart**: Daily attendance percentage over the last week [`AVAILABLE NOW`].
- **Fee Collection Summary**: Bar chart of Monthly Billed vs Collected vs Unpaid [`AVAILABLE NOW`].
- **Live Institutional Activity Pulse**: Real-time event stream of recent check-ins, fee receipts, quiz submissions [`AVAILABLE NOW`].
- **1-Click Navigation Bar**: Instant links to Students Directory, Fee Collection, Attendance Log, Staff Roster, System Settings.

#### Future / Optional Widgets
- **Monthly Revenue Budget Targets** [`NEW BACKEND FEATURE REQUIRED` — Requires institutional budget allocation schema].
- **Department Performance Leaderboard** [`REQUIRES DATA MAPPING` — Requires cross-department aggregate score computation].

---

### Category 2: Teacher / Faculty Dashboard

> **Primary Users**: Lecturers, Subject Teachers, Instructors
> **Eligibility**: `role === 'teacher'` OR `checkPermission('homework')` OR `checkPermission('quizzes')`

#### Available KPIs (`AVAILABLE NOW` / `REQUIRES DATA MAPPING`)
- **Assigned Classes / Periods Today**: Scheduled lectures for the teacher from `timetables` [`AVAILABLE NOW` — `DashboardService::getTeacherTodaySchedule()`].
- **Pending Homework to Review**: Submissions awaiting grading (`homework_submissions.status = 'submitted'`) [`AVAILABLE NOW`].
- **Active Quizzes**: Running quizzes for assigned subjects [`AVAILABLE NOW`].
- **Class Average Attendance**: Weekly attendance average in assigned subjects [`AVAILABLE NOW` — `DashboardService::getTeacherAttendanceSummary()`].

#### Available Quick Actions & Widgets
- **Today's Class Schedule Timeline**: Chronological period schedule with **1-Click "Mark Attendance"** and **"Launch Online Class"** [`AVAILABLE NOW` — `DashboardService::getTeacherTodaySchedule()`].
- **Homework Review Drawer**: Direct list of unreviewed submissions with document download [`AVAILABLE NOW`].
- **Active Quiz Score Feed**: Live attempts and average scores for current quizzes [`AVAILABLE NOW`].
- **Direct Class Notice Composer**: Post announcements to assigned classes [`AVAILABLE NOW`].

#### Future / Optional Widgets
- **Syllabus Pacing & Completion %** [`NEW BACKEND FEATURE REQUIRED` — No curriculum tracking table exists].
- **Student Performance Radar / Attrition Watchlist** [`REQUIRES DATA MAPPING`].

---

### Category 3: Finance & Accounts Dashboard

> **Primary Users**: Accountants, Cashiers, Finance Officers
> **Eligibility**: `checkPermission('finance')` OR `checkPermission('fee_invoices')`

#### Available KPIs (`AVAILABLE NOW` / `REQUIRES DATA MAPPING`)
- **Today's Fee Collections**: Sum of `fee_payments.amount` captured today [`AVAILABLE NOW`].
- **Month-to-Date Collections**: Total captured fees in current month [`AVAILABLE NOW`].
- **Total Outstanding Receivables**: Sum of unpaid balances across active invoices [`AVAILABLE NOW`].
- **Overdue Defaulters Count**: Invoices past due date > 15 days [`AVAILABLE NOW`].

#### Available Quick Actions & Widgets
- **Defaulters Action Table**: Overdue accounts list with **1-Click "Send Fee Reminder SMS"** [`AVAILABLE NOW`].
- **Payment Method Distribution**: Breakdown by Cash, Bank Deposit, Online Gateway [`REQUIRES DATA MAPPING`].
- **Batch Fee Challan Dispatcher**: 1-click batch invoice generation and printable challan link [`AVAILABLE NOW`].
- **Recent Fee Transactions Feed**: Live stream of captured fee payments [`AVAILABLE NOW`].

#### Future / Optional Widgets
- **Budget Burn & Expense Target Variance** [`REQUIRES DATA MAPPING` — `expenses` table exists].
- **Monthly Faculty Payroll Disbursement Status** [`AVAILABLE NOW` — `staff_payroll` table exists].

---

### Category 4: Academic Operations / Department Dashboard

> **Primary Users**: Heads of Department (HOD), Academic Coordinators
> **Eligibility**: `users.id == departments.hod_id` OR `users.id == technologies.coordinator_id` OR `role in ['hod', 'coordinator']`

#### Available KPIs (`AVAILABLE NOW` / `REQUIRES DATA MAPPING`)
- **Department Faculty Headcount**: Total teachers assigned to department/technology [`REQUIRES DATA MAPPING`].
- **Department Student Enrollment**: Total students in department classes [`AVAILABLE NOW`].
- **Department Attendance Average**: Daily/weekly attendance across department sections [`REQUIRES DATA MAPPING`].
- **Active Subject Count**: Total curriculum subjects configured for department [`AVAILABLE NOW`].

#### Available Quick Actions & Widgets
- **Department Class Pacing Overview**: Section-by-section lecture schedule [`REQUIRES DATA MAPPING`].
- **Cross-Section Exam / Quiz Score Distribution**: Comparative score overview [`REQUIRES DATA MAPPING`].
- **Department Staff Roster**: Contact details and assigned workloads [`AVAILABLE NOW`].

#### Future / Optional Widgets
- **Faculty Substitution Planner** [`NEW BACKEND FEATURE REQUIRED` — No substitution schema exists].
- **Student Promotion Pipeline** [`AVAILABLE NOW` — Implemented via `m037` and `StudentService::getPromotionHistory()`].

---

### Category 5: Library Dashboard

> **Primary Users**: Librarians, Library Assistants
> **Eligibility**: `checkPermission('library')` OR `designation LIKE '%Librarian%'`

#### Available KPIs (`AVAILABLE NOW` / `REQUIRES DATA MAPPING`)
- **Total Book Titles & Available Copies**: Sum of `total_qty` and `available_qty` from `library_books` [`AVAILABLE NOW`].
- **Active Issued Loans**: Current checked-out loans (`library_transactions.status = 'issued'`) [`AVAILABLE NOW`].
- **Overdue Book Loans**: Loans past due date [`AVAILABLE NOW`].
- **Library Fines Collected / Accrued**: Total fines from `library_transactions.fine_amount` [`AVAILABLE NOW`].

#### Available Quick Actions & Widgets
- **Rapid ISBN / Barcode Issue & Return Kiosk**: Instant issue/return input [`AVAILABLE NOW`].
- **Overdue Loans Watchlist**: Table of overdue borrowers with **1-Click "Send Overdue SMS"** [`AVAILABLE NOW`].
- **Active Book Reservations Queue**: Books on hold in `library_reservations` [`AVAILABLE NOW` — Implemented via `m030` and `LibraryService::getReservationsList()`].

#### Future / Optional Widgets
- **Reader Engagement Leaderboard** [`REQUIRES DATA MAPPING`].
- **Book Purchase Request Queue** [`FUTURE / OPTIONAL`].

---

### Category 6: Admissions & Registration Dashboard

> **Primary Users**: Admissions Officers, Registrars, Front Desk Clerks
> **Eligibility**: `checkPermission('registration_records')` OR `checkPermission('registration_form')`

#### Available KPIs (`AVAILABLE NOW` / `REQUIRES DATA MAPPING`)
- **Total Applications Received**: Count of `reg_submissions` in active registration session [`AVAILABLE NOW`].
- **Pending Verification**: Applications in `submitted` status [`AVAILABLE NOW`].
- **Approved / Admitted**: Applicants approved for enrollment [`AVAILABLE NOW`].
- **Admit Cards Generated**: Total entrance test admit cards issued [`AVAILABLE NOW`].

#### Available Quick Actions & Widgets
- **Admissions Pipeline Funnel**: `Submitted` → `Verified` → `Fee Paid` → `Enrolled` [`AVAILABLE NOW` — Implemented via `DashboardService::getAdmissionsPipelineFunnel()`].
- **Quick Applicant Verification Drawer**: Review uploaded documents (CNIC, marksheet, photo) with 1-click Approve/Reject [`AVAILABLE NOW`].
- **Batch Admit Card Print Queue**: 1-click batch printable PDF admit cards [`AVAILABLE NOW`].
- **Program Seat Capacity & Quota Tracking**: Department/technology seat capacity and live quota tracker [`AVAILABLE NOW` — Implemented via `m036`, `AdmissionsService::getProgramQuotas()`, and `views/admissions/quota_widget.php`].

---

### Category 7: Attendance & Gate Kiosk Dashboard

> **Primary Users**: Gate Operators, Attendance In-charge
> **Eligibility**: `checkPermission('attendance')` (Kiosk view mode)

#### Available KPIs (`AVAILABLE NOW` / `REQUIRES DATA MAPPING`)
- **Total Gate Check-ins Today**: Count from `global_attendance` today [`AVAILABLE NOW`].
- **Late Arrivals**: Students checked in past standard morning time [`AVAILABLE NOW`].
- **Unchecked Expected Students**: Active students not yet scanned today [`AVAILABLE NOW`].
- **Kiosk Hardware / Camera Status**: Active status of scanner listener [`AVAILABLE NOW`].

#### Available Quick Actions & Widgets
- **High-Throughput QR Camera & Barcode Scanner Viewport**: Real-time scanner canvas [`AVAILABLE NOW`].
- **Instant Scanned Profile Popover**: Large student photo, roll number, class, status banner [`AVAILABLE NOW`].
- **Recent Gate Scans Stream**: Reverse-chronological table of last 20 check-ins [`AVAILABLE NOW`].

---

### Category 8: Student Portal Dashboard

> **Primary Users**: Enrolled Students
> **Eligibility**: Session role `$_SESSION['role'] === 'student'` AND `!empty($_SESSION['student_id'])`

#### Available KPIs (`AVAILABLE NOW` / `REQUIRES DATA MAPPING`)
- **Personal Attendance Percentage**: Student attendance rate with warning if < 75% [`AVAILABLE NOW`].
- **Pending Homework Assignments**: Assignments due with countdown [`AVAILABLE NOW`].
- **Upcoming Quizzes**: Quizzes scheduled for student's class [`AVAILABLE NOW`].
- **Fee Status**: Current invoice status (`Paid` / `Unpaid`) [`AVAILABLE NOW`].

#### Available Quick Actions & Widgets
- **Today's Class Timetable**: Current and upcoming periods for today [`REQUIRES DATA MAPPING`].
- **Homework Submission Dropzone**: Direct file upload to active homework [`AVAILABLE NOW`].
- **1-Click Download Fee Challan / Admit Card**: Direct PDF export [`AVAILABLE NOW`].

---

## 5. Feature Implementation Readiness Matrix

| Feature / Metric Candidate | Target Role | Implementation Readiness | Backend Source / Dependency |
| :--- | :--- | :--- | :--- |
| **Total Active Students** | Admin | `AVAILABLE NOW` | `StudentService::getStudentCount()` (`students`) |
| **Total Active Staff** | Admin | `AVAILABLE NOW` | `StaffService::getStaffCount()` (`users`) |
| **Today's Composite Attendance** | Admin | `AVAILABLE NOW` | `AttendanceService` (`global_attendance` + `attendance`) |
| **Monthly Fee Collections** | Admin, Finance | `AVAILABLE NOW` | `FeeService` (`fee_payments`) |
| **Outstanding Receivables** | Admin, Finance | `AVAILABLE NOW` | `FeeService` (`fee_invoices`) |
| **7-Day Attendance Trend Chart** | Admin | `AVAILABLE NOW` | `DashboardService::getDashboardMetrics()` |
| **Fee Collection Summary Chart** | Admin, Finance | `AVAILABLE NOW` | `DashboardService::getDashboardMetrics()` |
| **SMS Queue Health & Heartbeat** | Admin | `AVAILABLE NOW` | `sms_queue` table |
| **Pending Homework Review Queue** | Teacher | `AVAILABLE NOW` | `homework_submissions` table |
| **Active Quizzes & Live Attempts** | Teacher | `AVAILABLE NOW` | `quizzes`, `quiz_attempts` |
| **Overdue Fee Defaulters List** | Finance | `AVAILABLE NOW` | `fee_invoices` join `students` |
| **Library Book Inventory & Loans** | Librarian | `AVAILABLE NOW` | `library_books`, `library_transactions` |
| **Rapid Barcode Issue/Return** | Librarian | `AVAILABLE NOW` | `LibraryService` methods |
| **Admissions Applicant Queue** | Admissions | `AVAILABLE NOW` | `reg_submissions`, `reg_submission_data` |
| **Gate QR Scanner Viewport** | Kiosk | `AVAILABLE NOW` | `global_attendance.php` kiosk JS |
| **Student Attendance & Streak** | Student | `AVAILABLE NOW` | `AttendanceService::getStudentAttendanceHistory()` |
| **Student Homework Dropzone** | Student | `AVAILABLE NOW` | `homework_submissions` upload endpoint |
| **Payment Method Distribution** | Finance | `REQUIRES DATA MAPPING` | Group `fee_payments.payment_method` |
| **Today's Teacher Period Schedule** | Teacher | `AVAILABLE NOW` | Implemented via `DashboardService::getTeacherTodaySchedule()` |
| **Department Staff Roster** | HOD | `REQUIRES DATA MAPPING` | Query `users` by `department_id` |
| **Admissions Funnel Pipeline** | Admissions | `AVAILABLE NOW` | Implemented via `DashboardService::getAdmissionsPipelineFunnel()` |
| **Student Promotion Pipeline** | HOD, Admin | `AVAILABLE NOW` | Implemented via `m037` and `StudentService::getPromotionHistory()` |
| **Book Reservations Queue** | Librarian | `AVAILABLE NOW` | Implemented via `m030` and `LibraryService::getReservationsList()` |
| **Monthly Revenue Budget Targets** | Admin, Finance | `NEW BACKEND FEATURE REQUIRED` | No budget allocation table exists |
| **Syllabus Completion % & Pacing** | Teacher, HOD | `NEW BACKEND FEATURE REQUIRED` | No curriculum/syllabus tracking table exists |
| **Faculty Substitution Planner** | HOD | `NEW BACKEND FEATURE REQUIRED` | No substitution scheduling table exists |
| **Department / Class Seat Quotas** | Admissions | `AVAILABLE NOW` | Implemented via `m036` and `AdmissionsService::getProgramQuotas()` |
| **Parent Authenticated Portal** | Parent | `NEW BACKEND FEATURE REQUIRED` | No parent user authentication model exists |
| **Cross-Tenant Licensing Telemetry** | Platform Admin | `FUTURE / OPTIONAL` | Belongs exclusively to `license_server/` |

---

## 6. Phase 1: Institution Admin Dashboard MVP Specification

Phase 1 focuses entirely on delivering a high-impact, 100% verified **Institution Executive / Admin Dashboard** using existing backend capabilities:

### MVP Metric Cards (Top Row)
1. **Total Students**: Active student count with link to Student Directory.
2. **Total Faculty & Staff**: Active staff count with link to Staff Management.
3. **Today's Attendance Rate**: School-wide daily percentage (`global_attendance` + `attendance`).
4. **Month's Fee Recovery**: Amount collected in current month vs outstanding deficit.
5. **Active Academic Session**: Current active session badge.

### MVP Main Visualizations & Widgets
1. **7-Day Attendance Trend Area Chart**: Daily percentage over the past 7 days.
2. **Monthly Fee Collection Breakdown**: Visual bar comparing Billed vs Collected vs Unpaid.
3. **Live Operational Activity Pulse**: Real-time reverse-chronological event stream (latest 10 entries across attendance scans, fee payments, and admissions).
4. **Executive Quick Action Bar**: 1-click modal for Emergency SMS Alert, and direct navigation cards to core modules.

---

## 7. Phased Implementation Roadmap

```text
Phase 1: Institution Admin / Principal Dashboard (Broadest operational impact; reuses 100% available data)
   ↓
Phase 2: Teacher / Faculty Dashboard (Core academic workflow: today's schedule, homework queue, quizzes)
   ↓
Phase 3: Finance & Accounts Dashboard (Fee recovery, payment method breakdown, defaulter actions)
   ↓
Phase 4: Admissions & Registration Dashboard (Application queue, document preview drawer, admit card batch)
   ↓
Phase 5: Library Dashboard (Catalog circulation, barcode scanner kiosk, overdue reminders)
   ↓
Phase 6: Academic Operations / HOD Dashboard (Department workload, cross-section score distribution)
   ↓
Phase 7: Attendance & Gate Kiosk Dashboard (High-speed QR scanner terminal, student verification popover)
   ↓
Phase 8: Student Portal Dashboard (Student progress, homework dropzone, fees, admit card download)
```

### Rationale for Phasing
- **Phase 1 (Admin)** establishes the shared reusable widget design system (`kpi_card.php`, `activity_pulse.php`, `chart_tokens.css`).
- **Phases 2 & 3 (Faculty & Finance)** address the two highest-frequency daily operational staff workflows.
- **Phases 4 to 7** build specialized department tooling using the established component library.
- **Phase 8 (Student Portal)** leverages the service layer endpoints for student-facing views.

---

## 8. Real-Time Telemetry & Refresh Policy

To prevent unnecessary database strain while maintaining lively UI feedback, metrics are classified into three distinct refresh tiers:

| Refresh Tier | Refresh Trigger | Metric Examples |
| :--- | :--- | :--- |
| **Tier 1: Static / Page Load** | Initial page load or manual refresh | Total Student Count, Staff Headcount, Active Session Name, Library Catalog Volume |
| **Tier 2: Refresh on Module Action** | On navigating to dashboard or post-mutation | Month-to-Date Revenue, Outstanding Invoices Balance, Total Pending Admissions |
| **Tier 3: Near Real-Time (30–60s Polling)** | Lightweight JSON poller (`api/dashboard_live_updates.php`) | Live Gate Scans Today, SMS Queue Worker Health, Recent Operational Activity Pulse |

> [!TIP]
> **Performance Guarantee**: The dashboard poller only executes lightweight aggregate index queries (`SELECT COUNT(*)`, `SELECT MAX(ts)`) and avoids full table scans or Cartesian joins.

---

## 9. Proposed Service Layer Architecture

Extend `includes/DashboardService.php` with clean, modular, tenant-isolated query methods:

```php
class DashboardService {
    // 1. Executive / Admin Metrics
    public static function getExecutiveMetrics(mysqli $conn, int $institutionId, int $sessionId): array;

    // 2. Academic / Faculty Metrics
    public static function getFacultyMetrics(mysqli $conn, int $institutionId, int $userId): array;

    // 3. Financial Metrics
    public static function getFinanceMetrics(mysqli $conn, int $institutionId, int $sessionId): array;

    // 4. Admissions Metrics
    public static function getAdmissionsMetrics(mysqli $conn, int $institutionId): array;

    // 5. Library Metrics
    public static function getLibraryMetrics(mysqli $conn, int $institutionId): array;

    // 6. Real-Time Activity Pulse
    public static function getActivityPulse(mysqli $conn, int $institutionId, int $limit = 10): array;
}
```

---

## 10. Proposed Reusable View Architecture

Decompose `student_management/views/dashboard/` into shared widgets and role layouts:

```text
student_management/views/dashboard/
├── dashboard_home_layout.php     # Main orchestrator controller
├── header.php                    # Canonical page header & role greeting
├── components/                   # Reusable shared widget partials
│   ├── kpi_card.php              # Standardized metric card token
│   ├── activity_pulse.php        # Live event timeline
│   ├── quick_actions.php         # 1-click action triggers
│   ├── attendance_chart.php      # 7-day attendance trend
│   └── finance_chart.php         # Billed vs Collected bar chart
└── dashboards/                   # Capability-specific dashboard views
    ├── institution_admin.php     # Phase 1 Target: Executive Dashboard
    ├── faculty.php               # Phase 2 Target: Teacher Dashboard
    ├── finance.php               # Phase 3 Target: Finance Dashboard
    ├── admissions.php            # Phase 4 Target: Admissions Dashboard
    ├── library.php               # Phase 5 Target: Library Dashboard
    ├── department_ops.php        # Phase 6 Target: HOD Dashboard
    ├── attendance_kiosk.php      # Phase 7 Target: Gate Kiosk Dashboard
    └── student_portal.php        # Phase 8 Target: Student Dashboard
```
