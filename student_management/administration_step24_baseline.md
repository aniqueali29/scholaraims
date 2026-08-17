# STEP 24 — ADMINISTRATION / STAFF / INSTITUTION BASELINE
## Phase 1 — Domain Inventory, Architecture Audit & Target Selection

**Date:** 2026-08-17
**Prepared By:** Automated architectural audit (Step 24 execution)
**Certified Previous Steps:** 1–16 (Attendance), 17–22 (Admissions/Students), 23 (App Shell CSS)

---

## 1. DOMAIN INVENTORY

### Administration / Finance / Reports Domain Files

| File | Lines | Size | CSS | JS | Forms | CSRF | Tenant | Role |
|---|---|---|---|---|---|---|---|---|
| fee_reports.php | 502 | 26KB | 1 | 11 | 1 | no | YES | Controller+View+AJAX |
| fees.php | 474 | 20KB | 0 | 3 | 0 | YES | YES | Controller+AJAX (33 actions) |
| global_attendance.php | 413 | 21KB | 0 | 2 | 0 | YES | YES | Controller+AJAX |
| performance_ajax.php | 409 | 16KB | 0 | 0 | 0 | YES | YES | Pure AJAX |
| staff_library.php | 404 | 22KB | 1 | 1 | 1 | no | YES | Controller+View |
| session_manager_ajax.php | 393 | 17KB | 0 | 0 | 0 | YES | YES | Pure AJAX |
| system_backups.php | 382 | 18KB | 0 | 2 | 0 | YES | YES | Controller+AJAX |
| performance_export.php | 375 | 18KB | 1 | 1 | 0 | YES | YES | Export Controller |
| quizzes.php | 350 | 15KB | 0 | 3 | 0 | YES | YES | Controller |
| library_report_export.php | 338 | 15KB | 1 | 1 | 0 | YES | YES | Export Controller |
| print_bulk_challans.php | 298 | 18KB | 1 | 1 | 0 | YES | YES | Print Template |
| homework_review.php | 277 | 13KB | 0 | 5 | 0 | YES | YES | Controller |
| staff_profile.php | 242 | 12KB | 0 | 3 | 0 | YES | YES | Controller |
| institution_profile.php | 161 | 7KB | 0 | 2 | 1 | no | YES | Controller |

### Related Services (includes/)

| Service | Lines | Methods | Relevance |
|---|---|---|---|
| FeeService.php | 2,141 | 41 | Fees, invoices, payments, reports — NOT used by fee_reports.php |
| StaffService.php | 747 | ~20 | Staff management |
| InstitutionService.php | 439 | ~15 | Institution profile, settings |
| StaffProfileService.php | 264 | ~10 | Staff profile self-edit |
| AttendanceService.php | 1,085 | ~30 | Attendance (already certified) |

### Related Assets

| Asset | Size | For Module |
|---|---|---|
| assets/js/fees.js | 61,824B | fees.php |
| assets/js/fee_invoices.js | 59,631B | fee_invoices.php |
| assets/js/staff_management.js | 32,976B | staff management |
| assets/css/institution_profile.css | 18,117B | institution_profile.php |
| assets/css/staff_management.css | 9,350B | staff management |
| assets/css/staff_profile.css | 11,613B | staff_profile.php |

---

## 2. RANKED CANDIDATE FILES

| Rank | File | Lines | Responsibilities | Embedded HTML | DB Logic | Inline JS | Risk | Recommendation |
|---|---|---|---|---|---|---|---|---|
| 1 | fee_reports.php | 502 | Data query + date filtering + table render + DataTables JS + chart-ready layout + export (3 formats) | HIGH (35 div-closers) | YES (4 raw SQL, no FeeService) | HIGH (11 blocks, 150+ lines) | MEDIUM | **PRIMARY TARGET** |
| 2 | fees.php | 474 | 33 AJAX actions + view shell | LOW (thin view) | YES (delegates to FeeService) | LOW | LOW | Good candidate later |
| 3 | staff_library.php | 404 | Library transactions for staff | HIGH | YES (raw SQL, no service) | LOW | MEDIUM | Future candidate |
| 4 | system_backups.php | 382 | Backup CRUD + AJAX | LOW | YES | LOW | HIGH | Later — infra risk |
| 5 | performance_ajax.php | 409 | Pure API endpoint | NONE | YES | NONE | LOW | Pure AJAX, lower value |

---

## 3. SELECTED TARGET

`
student_management/fee_reports.php
`

**Rationale:**
- Largest view-controller monolith with highest HTML density (35 tag-closers, full page structure)
- Contains 4 raw SQL queries that should delegate to FeeService (getDashboardMetrics, getPaymentReport)
- Has FeeService.php available with 41 methods — critical gap that a getDashboardReport() method should fill
- Contains 11 inline JS blocks (150+ lines) that belong in assets/js/fee_reports.js
- Contains 1 inline CSS block (17 lines) that belongs in assets/css/fee_reports.css
- No CSRF token (GET-only reads — correct, but should be documented)
- Dual render mode (SPA AJAX partial vs standalone HTML) already properly gated by isAjax
- Medium risk (read-only data queries, no mutation, clear service path)

---

## 4. ORIGINAL LINE COUNT

| Metric | Value |
|---|---|
| Total lines | 502 |
| PHP controller logic | ~136 lines (L1–L137) |
| HTML document shell | ~15 lines (L139–L153, L498–L502) |
| Inline CSS | ~17 lines (L155–L172) |
| HTML presentation | ~180 lines (L174–L329) |
| Inline JavaScript | ~151 lines (L345–L495) |

---

## 5. RESPONSIBILITY MAP

| Lines | Responsibility | Classification |
|---|---|---|
| 1–11 | Session auth, DB include | E (Security/Helper) |
| 13–29 | Institution approval, permission check | E (Security/Helper) |
| 31–39 | AJAX mode detection, timezone | A (Controller) |
| 41–59 | Date range filter calculation | A (Controller) → should be B (Service) |
| 61–136 | 4 SQL queries: summary + payments list | B (Service — FeeService) |
| 138–153 | HTML document shell (non-AJAX mode) | C (Presentation) |
| 155–172 | Inline CSS | C (Presentation — should be CSS file) |
| 174 | nav.php include | C (Presentation) |
| 176–329 | Full HTML body (header, filter form, stat cards, table) | C (Presentation — view partials) |
| 330–343 | CDN script tags (standalone mode) | C (Presentation) |
| 345–495 | Inline JS: filter logic + DataTables init | D (Client-side — should be JS file) |
| 498–502 | HTML body close | C (Presentation) |

---

## 6. DEPENDENCY MAP

### PHP Dependencies
- ../includes/session_config.php
- ../includes/security_headers.php
- ../connection/db_config.php
- ../includes/app_context.php
- ../includes/database_rate_limiter.php
- ../includes/layout/nav.php (standalone mode only)

### Service Gap
FeeService.php exists with 41 methods but fee_reports.php uses ZERO of them.
Existing relevant method: getDashboardMetrics() — close but focused on current totals.
Missing: a dedicated getPaymentReport(dateRange) method should be added to FeeService.

---

## 7. SECURITY CONTRACTS

| Contract | Current Implementation | Status |
|---|---|---|
| Session check | if (!isset(['user_id'])) redirect | YES |
| Institution approval | requireInstitutionApproval() | YES |
| Role permission check | checkPermission('finance') OR checkPermission('fee_invoices') | YES |
| Institution ID isolation | institution_id = ? in ALL 4 SQL queries | YES |
| CSRF token | NOT PRESENT (GET-only read endpoint — acceptable) | n/a |
| CSP_NONCE | Present on inline style and script blocks | YES |
| HTTP 403 on AJAX denial | json_encode error response on AJAX access denied | YES |
| Rate limiter | database_rate_limiter.php included | YES |

---

## 8. HTTP CONTRACTS

| Parameter | Type | Values | Usage |
|---|---|---|---|
| filter | GET | this_week, this_month (default), this_year, custom | Date range selector |
| start_date | GET | Y-m-d | Custom range start |
| end_date | GET | Y-m-d | Custom range end |
| ajax | GET or POST | any value | Triggers partial/AJAX render mode |

**Response Formats:**
- Normal: Full HTML page (standalone) or HTML fragment (AJAX/SPA)
- AJAX access denial: JSON { status: 'error', message: 'Access Denied.' }
- No JSON data responses (pure HTML render)

---

## 9. DATABASE CONTRACTS

### Tables Accessed
| Table | Operation | Columns Used |
|---|---|---|
| fee_payments | SELECT (aggregate) | id (receipt_id), amount, created_at, payment_method, invoice_id, session_id, institution_id |
| fee_invoices | SELECT (aggregate) | id, discount_amount, total_amount, paid_amount, status, created_at, student_id, title, institution_id |
| students | JOIN | id, name, roll_no, class_name |
| academic_sessions | LEFT JOIN | id, name |

### Queries (4 total)
1. SUM(amount) from fee_payments → 
2. SUM(discount_amount) from fee_invoices → 
3. SUM(pending) from fee_invoices WHERE status IN ('unpaid','partial') → 
4. Detailed payment list JOIN → []

All queries: WHERE institution_id = ? (tenant isolation confirmed)
All queries: date filtered by BETWEEN ? AND ?

---

## 10. DOM CONTRACTS

### IDs (must be preserved exactly)
| ID | Element | Purpose |
|---|---|---|
| #reportFilterForm | form | Filter submission target, data-fee-reports-submit="filter" |
| #filterType | hidden input | Stores current filter value |
| #customDateRange | div | Shown/hidden for custom date range |
| #startDate | date input | Custom range start |
| #endDate | date input | Custom range end |
| #reportsTable | table | DataTables target |

### Key CSS Classes (custom, non-Bootstrap)
- .finance-container — page background wrapper
- .head-header — page title typography
- .stat-card — KPI card container
- .stat-collected, .stat-discount, .stat-pending — individual card variants
- .filter-btn — quick filter button + .active state
- .table-compact — DataTable styling
- .fee-report-search-input — DataTables search override
- .fee-report-title-icon — header icon sizing
- .fee-report-stat-label — card label typography
- .fee-report-stat-icon — card icon sizing

### data-* Attributes
- data-fee-reports-filter="this_week|this_month|this_year|custom" — filter buttons
- data-fee-reports-submit="filter" — form submit delegation

---

## 11. JAVASCRIPT CONTRACTS

### Functions (defined on window.*)
| Function | Purpose |
|---|---|
| window.setFilter(type) | Sets filterType hidden input + toggles customDateRange visibility + auto-submits |
| window.applyReportFilter(e) | Builds URL from current filter values, calls loadModule() or location.href |
| window.initFeeReportsTable() | Initializes DataTables with Excel/PDF/Print export buttons |

### Global State
- window.feeReportsDelegatedEventsBound — deduplication guard for delegated events
- window._dtReportsLoading — lazy-load lock for CDN script injection
- window.loadModule — consumed from app_router.js (SPA navigation contract)

### Event Delegation
- document.click → [data-fee-reports-filter] → setFilter()
- document.submit → [data-fee-reports-submit="filter"] → applyReportFilter()

---

## 12. EXISTING SERVICE ARCHITECTURE

FeeService.php has 41 methods but NONE are used by fee_reports.php.

### Available Report-Adjacent Methods in FeeService
- getDashboardMetrics() — current period totals
- getDashboardData() — summary data
- getInvoicesOverview() — invoice list with filters

### Missing Method (Service Gap)
A getPaymentReport(dateRange, institutionId, activeSessionId) method should be added to FeeService to encapsulate the 4 raw SQL queries currently embedded in fee_reports.php.

Return shape:
`php
[
  'total_collected' => float,
  'total_discount'  => float,
  'total_pending'   => float,
  'payments'        => array[]
]
`

---

## 13. PROPOSED DECOMPOSITION

Phase 4, Step 1 (Step 24):

`
fee_reports.php (502 lines → target: ~60 lines)
├── FeeService::getPaymentReport()          [NEW method in existing service]
│
├── assets/css/fee_reports.css              [NEW — extract inline CSS]
│   └── .finance-container, .stat-card, .filter-btn, .table-compact etc.
│
├── assets/js/fee_reports.js                [NEW — extract inline JS]
│   └── setFilter(), applyReportFilter(), initFeeReportsTable()
│
└── views/fee_reports/                      [NEW partial directory]
    ├── header.php                          [page header + title]
    ├── filter_form.php                     [quick filters + date range inputs]
    ├── stat_cards.php                      [3 KPI cards: collected, discount, pending]
    └── payments_table.php                  [DataTables + tfoot grand total]
`

---

## 14. RISK ASSESSMENT

| Risk Factor | Level | Notes |
|---|---|---|
| DB mutation | NONE | Read-only (SELECT only) |
| CSRF exposure | NONE | No POST mutations |
| JS behavioral regression | MEDIUM | DataTables lazy-load CDN chain is complex |
| SPA AJAX parity | MEDIUM | isAjax dual-render must be preserved exactly |
| CDN dependency ordering | LOW | Separate CDN loads for standalone vs SPA modes |
| Service extraction | LOW | FeeService already exists, adding a method |
| CSS specificity | LOW | Only 17 lines of inline CSS, few selectors |
| DOM contract | LOW | 6 DOM IDs, all stable |

**Overall Risk: MEDIUM-LOW**

---

## 15. PROTECTED FILES

DO NOT MODIFY during Step 24:
- student_management/student_admissions.php
- student_management/students.php
- student_management/assets/js/students.js
- student_management/registration_builder.php
- student_management/id_card_builder.php
- student_management/id_card_print.php
- includes/AdmissionsService.php
- includes/RegistrationService.php
- includes/IdCardService.php
- All attendance subsystem files (certified Steps 1–16)
- student_management/fees.php (separate module)
- student_management/fee_invoices.php (separate module)

---

## 16. VERIFICATION STRATEGY

1. PHP syntax: php -l fee_reports.php (baseline: No syntax errors)
2. HTTP contract: GET fee_reports.php?filter=this_month → HTTP 200, contains #reportsTable
3. DOM contracts: All 6 IDs present in rendered output
4. data-* contracts: data-fee-reports-filter and data-fee-reports-submit present
5. JS contracts: window.setFilter, window.applyReportFilter, window.initFeeReportsTable defined
6. Security contracts: requireInstitutionApproval + checkPermission confirmed in source
7. Institution isolation: All SQL queries have institution_id = ? binding confirmed
8. Service gap: FeeService.php exists and has getDashboardMetrics (foundation for new method)
9. Protected files: All protected files exist and are unmodified

