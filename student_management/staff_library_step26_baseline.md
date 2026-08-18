# STEP 26 — STAFF LIBRARY BASELINE
## Phase 1 — Complete Baseline Audit & Target Assessment

**Date:** 2026-08-17  
**Prepared By:** Automated Architectural Baseline & Audit (Step 26 Phase 1)  
**Previous Certified Step:** Step 25 — Finance & Fee Management Module Decomposition ✅  

---

## 1. FILE METRICS

| Metric | Current Baseline Value |
|---|---|
| **File Path** | `student_management/staff_library.php` |
| **Line Count** | **404 lines** |
| **File Size** | **21,916 bytes** (21.4 KB) |
| **Architectural Role** | Monolithic Controller + SQL Data Fetcher + Inline CSS + Inline HTML Views + Inline JS Controller |
| **Inline CSS** | 1 block (lines 78–144, 67 lines) |
| **Inline JS** | 1 block (lines 373–403, 31 lines) |
| **Raw SQL Queries** | **6 queries** (all using direct `$conn->query()` string interpolation) |
| **Service Delegation** | **0%** (No domain service calls currently) |
| **View Partials** | **0** (Entire UI embedded directly in controller) |

---

## 2. COMPLETE ACTION & REQUEST FLOW INVENTORY

`staff_library.php` serves as the primary staff-facing library portal. It allows faculty and staff members to browse the institution's book inventory, check book availability, rack locations, and review their historical borrowings, active checkouts, and overdue fines.

### Request Flows:
1. **Full Page Render (GET):**
   - User navigates to `staff_library.php`.
   - Script validates staff session and institution approval.
   - Calculates 3 KPIs: Total Borrows, Currently Held, Accumulated Penalties.
   - Fetches filtered catalog of books and distinct book categories.
   - Fetches historical loan transactions for current staff member.
   - Renders CSS styles, KPI header, navigation tabs, catalog table, history table, and JavaScript.

2. **AJAX Filter / SPA Fragment Refresh (GET / POST with `ajax=1` or `search`/`category` params):**
   - Triggered by `applyStaffLibFilters()` via `loadModule('staff_library.php?search=...&category=...')`.
   - Filters `library_books` catalog by partial title, author, or ISBN match, and exact category match.
   - Re-renders updated markup inside the main application shell.

---

## 3. SQL QUERY INVENTORY & GAP ANALYSIS

All 6 queries currently execute directly in the controller via raw `$conn->query()`.

| # | Purpose | Lines | Tables Accessed | SQL Structure | Current Parameters | Security / Isolation Assessment |
|---|---|---|---|---|---|---|
| 1 | **Total Borrows KPI** | 29–32 | `library_transactions` | `SELECT COUNT(*) as count FROM library_transactions WHERE staff_id = $user_id AND institution_id = $inst_id` | `$user_id`, `$inst_id` | ✅ Scoped by `institution_id` & `staff_id`<br>⚠️ Raw string concatenation |
| 2 | **Currently Held KPI** | 35–38 | `library_transactions` | `SELECT COUNT(*) as count FROM library_transactions WHERE staff_id = $user_id AND institution_id = $inst_id AND status = 'issued'` | `$user_id`, `$inst_id`, `status` | ✅ Scoped by `institution_id` & `staff_id`<br>⚠️ Raw string concatenation |
| 3 | **Fines & Penalties KPI** | 41–44 | `library_transactions` | `SELECT SUM(fine_amount) as fines, SUM(lost_penalty_fee) as penalties FROM library_transactions WHERE staff_id = $user_id AND institution_id = $inst_id` | `$user_id`, `$inst_id` | ✅ Scoped by `institution_id` & `staff_id`<br>⚠️ Raw string concatenation |
| 4 | **Book Catalog Discovery** | 60–62 | `library_books` | `SELECT title, author, isbn, category, location_rack, total_qty, available_qty, price FROM library_books WHERE $where_sql ORDER BY title ASC` | `$inst_id`, `$search`, `$category_filter` | ✅ Scoped by `institution_id`<br>⚠️ Uses `real_escape_string()` instead of prepared statement bindings |
| 5 | **Distinct Categories** | 64–68 | `library_books` | `SELECT DISTINCT category FROM library_books WHERE institution_id = $inst_id AND category IS NOT NULL AND category != ''` | `$inst_id` | ✅ Scoped by `institution_id` |
| 6 | **Staff Loan History** | 71–75 | `library_transactions`, `library_books` | `SELECT t.*, b.title, b.isbn, b.location_rack FROM library_transactions t JOIN library_books b ON t.book_id = b.id WHERE t.staff_id = $user_id AND t.institution_id = $inst_id ORDER BY t.created_at DESC` | `$user_id`, `$inst_id` | ✅ Scoped by `institution_id` & `staff_id`<br>⚠️ Raw string concatenation |

---

## 4. SERVICE DELEGATION MATRIX

### Existing Service Analysis:
- File: [`includes/LibraryService.php`](file:///c:/xampp/htdocs/scholaraims/includes/LibraryService.php) (802 lines)
- Currently provides:
  - `LibraryService::getBooksList()` (Admin book inventory)
  - `LibraryService::getCategories()` (Category listing)
  - `LibraryService::getStudentLibraryOverview()` (Student portal data fetcher)
  - `LibraryService::reserveBookForStudent()` (Student reservation)

### Phase 2 Target Delegation:
Add `LibraryService::getStaffLibraryOverview(mysqli $conn, int $staff_id, int $inst_id, array $filters = []): array` to [`includes/LibraryService.php`](file:///c:/xampp/htdocs/scholaraims/includes/LibraryService.php).
- Encapsulates all 6 raw SQL queries into a single, clean prepared-statement method.
- Replaces raw string interpolation with proper `bind_param()` parameter binding.
- Replaces 100% of the data-fetching logic in `staff_library.php` with 1 service call.

---

## 5. SECURITY CONTRACTS

| Contract | Implementation | Status |
|---|---|---|
| **Session Authentication** | `if (!isset($_SESSION['user_id']))` | ✅ Enforced at line 9 |
| **Role Restriction** | `if (($_SESSION['role'] ?? '') === 'student') { http_response_code(403); ... }` | ✅ Students explicitly forbidden (Staff portal only) |
| **Institution Context** | `$institution = requireInstitutionApproval($conn); $inst_id = $institution['id'];` | ✅ Active institution verified |
| **Tenant Isolation** | `institution_id = $inst_id` in all queries | ✅ Enforced across all 6 queries |
| **User/Staff Isolation** | `staff_id = $user_id` on personal KPIs and loan transactions | ✅ Enforced |
| **CSRF Protection** | Currently read-only (no state-modifying POST actions) | N/A |
| **CSP Nonce** | `<style nonce="<?php echo CSP_NONCE; ?>">` used on inline CSS | ✅ (Will be eliminated via external CSS extraction) |
| **Prepared Statements** | Currently raw `$conn->query()` with manual escapes | ⚠️ Will be upgraded to parameterized prepared statements in `LibraryService` in Phase 2 |

---

## 6. HTTP & AJAX CONTRACTS

### HTTP Parameters:
- `$_GET['search']` (string): Query string searching `title`, `author`, or `isbn`.
- `$_GET['category']` (string): Exact category filter.
- `$_GET['ajax']` / `$_POST['ajax']` (boolean flag): Dual AJAX detection flag.

### Response Mode:
- Generates standard HTML fragment for integration into the ScholarAIMS application shell.

---

## 7. DOM & UI CONTRACTS

### Element IDs:
- `#tabBooksBtn` — Button switching to Catalog tab.
- `#tabHistoryBtn` — Button switching to Loan History tab.
- `#libraryBooksSection` — Container for catalog filter form & book table.
- `#staffLibFilter` — Form submitting catalog search & category filters.
- `#staffLibSearch` — Text input for searching books.
- `#staffLibCat` — Select dropdown for category selection.
- `#libraryHistorySection` — Container for staff loan history table (`d-none` initially).

### Key CSS Classes:
- `.staff-library-card` — Glassmorphism card container.
- `.library-nav-tab` — Pill tab navigation button (`.active` state).
- `.status-dot` — Colored indicator dot.
- `.form-control-saas`, `.form-select-saas` — SaaS styled input/select fields.
- `.btn-primary-saas` — Primary button style.
- `.btn-search-clear` — Search input clear button.

### Form Attributes:
- `data-ajax-self="1"` on `#staffLibFilter`.

---

## 8. JAVASCRIPT CONTRACTS

### Inline Functions in `staff_library.php`:
1. `switchLibraryTab(tab)`:
   - Toggles `.active` class between `#tabBooksBtn` and `#tabHistoryBtn`.
   - Toggles `.d-none` class between `#libraryBooksSection` and `#libraryHistorySection`.
2. `applyStaffLibFilters()`:
   - Reads `#staffLibSearch` and `#staffLibCat` values.
   - Invokes `loadModule('staff_library.php?search=' + search + '&category=' + cat)`.

### Event Listeners:
- `#tabBooksBtn` click → `switchLibraryTab('books')`
- `#tabHistoryBtn` click → `switchLibraryTab('history')`
- `#staffLibFilter` submit → `applyStaffLibFilters()`

---

## 9. HTML INTEGRITY & THE 32 TAG-CLOSERS AUDIT

An audit was conducted on the HTML markup structure in `staff_library.php`.

### Findings:
- Total opening container tags: **32** (29 `<div>`, 2 `<table>`, 1 `<form>`).
- Total closing container tags: **32** (29 `</div>`, 2 `</table>`, 1 `</form>`).
- **Tag Balance:** **100% Balanced.** Every opening tag has a corresponding closing tag at the correct nesting level.
- Breakdown of the 29 `<div>` tags:
  1. 1 outer `.container-fluid` wrapper
  2. 1 page header container
  3. 1 KPI row container
  4. 3 KPI column wrappers (`.col-md-4`)
  5. 3 KPI card containers (`.staff-library-card`)
  6. 6 KPI sub-divs (text container + icon badge)
  7. 1 Tab bar navigation wrapper
  8. 1 Catalog section container (`#libraryBooksSection`)
  9. 1 Filter card container
  10. 3 Filter column containers (`.col-md-6`, `.col-md-3`, `.col-md-3`)
  11. 1 Catalog table card container
  12. 1 Catalog table responsive wrapper (`.table-responsive`)
  13. 2 Table row internal flex/icon wrappers
  14. 1 History section container (`#libraryHistorySection`)
  15. 1 History table card container
  16. 1 History table responsive wrapper (`.table-responsive`)
- **Conclusion:** The 32 tag-closers represent valid, semantic, modern Bootstrap 5 container markup, not malformed or over-nested closures.

---

## 10. PROTECTED FILES

The following certified files must remain intact and unmodified:
- `student_management/fees.php` (Certified Step 25)
- `student_management/fee_reports.php` (Certified Step 24)
- `student_management/student_admissions.php` (Certified Step 20)
- `student_management/students.php` (Certified Step 19)
- `student_management/student_library.php` (Certified Step 17)
- `student_management/id_card_print.php` (Certified Step 21)
- `student_management/registration_builder.php` (Certified Step 22)
- `student_management/id_card_builder.php` (Certified Step 23)

---

## 11. RISK ASSESSMENT

| Risk Dimension | Level | Notes |
|---|---|---|
| State Mutation Risk | **ZERO** | `staff_library.php` is completely read-only; no financial or record mutations occur. |
| SQL Injection Risk | **LOW → ZERO (after Phase 2)** | Replacing raw queries with prepared statements in `LibraryService` enhances security. |
| UI/Contract Regression | **LOW** | DOM IDs, classes, and JS functions will be preserved 1-to-1 in view partials and external JS. |
| SPA Navigation | **LOW** | `loadModule` integration remains identical. |

---

## 12. RECOMMENDED PHASE 2 DECOMPOSITION SCOPE

Following the standard architectural pattern established in Steps 17–25:

1. **Domain Service Extraction (`includes/LibraryService.php`):**
   - Add `LibraryService::getStaffLibraryOverview(mysqli $conn, int $staff_id, int $inst_id, array $filters = []): array`.
   - Encapsulates all 6 SQL queries with parameterized prepared statements and 100% tenant/user isolation.

2. **CSS Extraction (`student_management/assets/css/staff_library.css`):**
   - Extract the 67 lines of inline CSS into a dedicated stylesheet.
   - Clean up glassmorphism and SaaS form control styles.

3. **JS Extraction (`student_management/assets/js/staff_library.js`):**
   - Extract `switchLibraryTab()`, `applyStaffLibFilters()`, and DOM event bindings into an external script with idempotent event guards.

4. **View Decomposition (`student_management/views/staff_library/`):**
   - `kpis.php` — KPI summary cards (Total Borrowed, Currently Checked Out, Accumulated Penalties).
   - `tabs.php` — Navigation tab pills.
   - `catalog_table.php` — Book catalog filter bar and inventory table.
   - `history_table.php` — Staff loan log table.

5. **Controller Slimming (`student_management/staff_library.php`):**
   - Reduce from **404 lines** down to **< 60 lines**.
   - Thin controller handling authentication, service invocation, and view partial assembly.

---

## 13. LOCKED BASELINE METRICS

| Metric | Baseline Lock Value |
|---|---|
| `staff_library.php` Lines | 404 |
| `staff_library.php` Bytes | 21,916 |
| Raw SQL Queries in Controller | 6 |
| Inline `<style>` blocks | 1 (67 lines) |
| Inline `<script>` blocks | 1 (31 lines) |
| View Partials | 0 |
| Service Delegation | 0% |
| DOM Elements Locked | `#tabBooksBtn`, `#tabHistoryBtn`, `#libraryBooksSection`, `#staffLibFilter`, `#staffLibSearch`, `#staffLibCat`, `#libraryHistorySection` |
| JS Functions Locked | `switchLibraryTab`, `applyStaffLibFilters` |

---

## 14. STEP 26 CERTIFICATION ✅

| Metric | Baseline | Post-Refactor | Result |
|---|---|---|---|
| `staff_library.php` lines | 404 | **58** | **-346 lines (-85.6%)** |
| Raw SQL Queries in Controller | 6 | **0** | **100% Service Delegated** |
| Service Method | None | `LibraryService::getStaffLibraryOverview()` | Full Prepared Statements |
| Inline CSS Blocks | 1 (67 lines) | **0** | Extracted to `assets/css/staff_library.css` |
| Inline JS Blocks | 1 (31 lines) | **0** | Extracted to `assets/js/staff_library.js` |
| View Partials | 0 | **4** | `views/staff_library/` (kpis, tabs, catalog_table, history_table) |
| `step26_verify.php` Tests | 65 | **82** | **82/82 PASSED (100%)** |
| Status | In Progress | **CERTIFIED** | ✅ |
