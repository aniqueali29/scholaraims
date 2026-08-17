# Attendance Subsystem — Step 15 Pre-Extraction Inventory & Roadmap

## Step 1 — Current Architecture Discovery

We audited the 5 remaining attendance-related files across the ScholarAIMS codebase:

| Target File | Lines | Type | Responsibilities & Boundaries |
| :--- | :---: | :---: | :--- |
| [`student_management/mark_attendance_qr.php`](file:///c:/xampp/htdocs/scholaraims/student_management/mark_attendance_qr.php) | 168 | Mixed Controller / View | Standalone student QR token validator, DB-backed rate limiter (`DatabaseRateLimiter`), transaction-safe attendance upsert, inline HTML5 document with success/error card presentation and auto-redirect. |
| [`student_management/student_attendance.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_attendance.php) | 49 | Slim Controller | Student Portal attendance view; already modularized into 4 partials (`views/student_attendance/header_switcher.php`, `stats.php`, `progress.php`, `table.php`). |
| [`student_management/student_attendance_ajax.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_attendance_ajax.php) | 152 | Pure API | JSON endpoint handling `mark_qr_attendance` and `get_history` via AJAX. Zero HTML presentation markup. |
| [`student_management/student_scan.php`](file:///c:/xampp/htdocs/scholaraims/student_management/student_scan.php) | 92 | Mixed Controller / View | In-portal HTML5 camera QR reader container (`#qr-reader`, `#qr-result`) with rate limiting and student verification. |
| [`student_management/attendance_export.php`](file:///c:/xampp/htdocs/scholaraims/student_management/attendance_export.php) | 246 | Pure Stream Exporter | Direct CSV / PDF binary download stream handler. Zero HTML presentation markup. |

---

## Step 2 — Extraction Suitability Ranking

1. **`mark_attendance_qr.php` (HIGH Suitability):**
   - **Rationale:** 168 lines containing a complete inline HTML5 document (`<head>`, `<style>`, success/error cards, CSP nonce scripts) mixed with heavy transaction-based database upsert logic. Extracting the presentation layer into dedicated modular view partials under `views/attendance/qr/` will cleanly decouple the controller logic from presentation.
2. **`student_scan.php` (MEDIUM Suitability):**
   - **Rationale:** 92 lines; contains minimal HTML for the in-portal camera viewfinder. Already concise.
3. **`student_attendance.php` (LOW Suitability / Already Modularized):**
   - **Rationale:** 49 lines; already refactored into thin controller + 4 partials during Phase 1.
4. **`student_attendance_ajax.php` & `attendance_export.php` (NONE / Pure API/Stream):**
   - **Rationale:** Non-presentation backend endpoints (JSON & CSV/PDF binary streams).

---

## Step 3 — JavaScript & DOM Contract Inventory (`mark_attendance_qr.php`)

### A. Critical DOM Elements & Classes
* `.card` (Centered mobile-first modal card container)
* `.success-header`, `.error-header` (Color-coded status hero banners)
* `.icon-box` (FontAwesome status icon wrapper `#check-circle` / `#times-circle`)
* `a[href="student_portal.php"]` (Navigation buttons)

### B. JavaScript Hooks & CSP Contracts
* `<style nonce="<?= CSP_NONCE ?>">` (Inline styles with nonce preservation)
* `<script nonce="<?= CSP_NONCE ?>">` (Auto-redirect timer with nonce preservation)
* `setTimeout(function() { window.location.href = 'student_portal.php'; }, 3000);`

---

## Step 4 — PHP Variable Dependency Inventory

| Variable | Type | Source | Consuming Partials | Purpose |
| :--- | :--- | :--- | :--- | :--- |
| `$success` | `string` | Controller Transaction | `status_card.php` | Displays positive check-in confirmation message |
| `$error` | `string` | Controller Validation / Exception | `status_card.php` | Displays rejection / expired / rate-limit message |
| `CSP_NONCE` | `string` (Constant) | Security Headers | `status_card.php` | CSP compliant script/style execution |

---

## Step 5 — Proposed View Namespace

Recommended modular namespace:
```
student_management/views/attendance/qr/
  ├── status_card.php       (Success / Error hero banner, message body, action buttons)
  └── qr_head.php           (Standalone HTML5 document head, Signika Google font, Bootstrap & FontAwesome styles)
```

---

## Step 6 — Protected Files (Must Remain Untouched)
* `includes/AttendanceService.php`
* `student_management/attendance_ajax.php`
* `student_management/global_attendance.php`
* `student_management/attendance_records.php`
* `student_management/global_attendance_records.php`
* `student_management/attendance_export.php`
* `student_management/student_attendance_ajax.php`
* `student_management/assets/js/attendance.js`
* `student_management/assets/js/kiosk.js`
* `student_management/assets/js/attendance_records.js`
* `student_management/assets/js/global_attendance_records.js`

---

## Step 7 — Risk Assessment

| Target Candidate | Complexity | Business Coupling | Security Sensitivity | Estimated Partials | Lines Remaining | Regression Risk |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **`mark_attendance_qr.php`** | **LOW** | Low (Presentation only) | High (Token & DB Transaction) | 2 | ~110 lines | **LOW** |
| `student_scan.php` | LOW | Low | High (Student Session) | 1 | ~50 lines | LOW |

---

## Step 8 — Recommended Target for Step 15 Execution

### Primary Target: `student_management/mark_attendance_qr.php`
* **Why this target:** It is the remaining hybrid file in the Attendance subsystem with significant inline HTML/CSS markup (50+ lines of presentation) intertwined with transaction and rate-limiting logic.
* **Extracted Partials:**
  1. `views/attendance/qr/qr_head.php` (Head markup, fonts, CSP nonces)
  2. `views/attendance/qr/status_card.php` (Dynamic success/failure feedback card + auto-redirect script)
* **What remains in controller:**
  - Token sanitization & regex validation
  - Student authentication & rate limiting
  - Active session eligibility validation
  - Transaction-safe atomic attendance upsert
  - HTTP 400 bad request header on validation failure
  - View partial orchestration
* **Expected Controller Reduction:** 168 lines ➔ ~115 lines (-32% reduction)

---

## Step 9 — Confirmation

**NO PRODUCTION CODE WAS MODIFIED DURING STEP 15 PRE-EXTRACTION INVENTORY.**
All production files remain 100% untouched and byte-identical to Step 14.
