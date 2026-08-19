# ScholarAIMS Modernization Plan

This document tracks the modernization work for the current ScholarAIMS codebase. The goal is to improve perceived speed, reduce UI flicker during module navigation, harden dynamic rendering, and clean up structure without rewriting the application.

## Principles

- Keep changes incremental and reversible.
- Prefer existing project patterns over new architecture.
- Do not rewrite working modules just to make them look newer.
- Move heavy assets closer to the modules that need them.
- Avoid global CSS and JavaScript unless the shell truly needs them.
- Verify every batch with syntax checks and the UI/CSS audit.

## Current Main Problems

1. AJAX module navigation can briefly show unstyled content when module CSS arrives after HTML render.
2. Common layout has historically carried too many module-only assets.
3. Several modules still depend on CDN scripts or duplicate font/icon loads.
4. Some UI controls use `href="#"`, `javascript:void(0)`, or inline handlers, which can cause jumpy navigation and weaker accessibility.
5. Dynamic HTML rendering is inconsistent across modules.
6. Standalone pages and AJAX-loaded modules use different asset conventions.
7. Manual QA coverage is informal; touched modules need a repeatable smoke checklist.

## Phase 1: App Shell And Module CSS Stability

Status: mostly complete.

### Scope

- `student_management/assets/js/app_router.js`
- `student_management/views/layout/app_head.php`
- Module layouts under `student_management/views/**`
- Module CSS under `student_management/assets/css/**`

### Work

- Preload CSS links found in AJAX responses before injecting module HTML.
- Remove module-specific CSS from the global app shell.
- Keep module CSS declared in the module layout.
- For modules with full-page and AJAX rendering, only output module CSS in the AJAX branch when needed.
- Avoid duplicate `student_owner_portal.css` loads inside AJAX responses.

### Acceptance Checks

- Switching between Dashboard, Students, Attendance, Fees, Performance, and Timetable should not flash unstyled content.
- `tools/ui_css_consistency_audit.php` passes.
- No duplicate canonical page header/container rules are introduced.

## Phase 2: Asset Loading And CDN Reduction

Status: in progress.

### Scope

- `student_management/views/layout/app_head.php`
- `student_management/views/layout/app_footer.php`
- Module layouts that load Chart.js, QR, scanner, Sortable, DataTables, jsPDF, fonts, or icon packs.
- JS loaders in `student_management/assets/js/**`

### Work

- Keep only shell-critical CSS/JS in the shell.
- Load Chart.js only on chart modules.
- Lazy-load QR generation only when QR UI is used.
- Lazy-load scanner libraries only when camera/scanner UI is opened.
- Lazy-load Sortable only for editable timetable/class builder screens.
- Replace avoidable Bootstrap CDN usage with existing local Bootstrap vendor files.
- Keep special print/card-builder fonts stable unless a local equivalent is available.

### Already Applied

- Chart.js moved out of the global shell and loaded locally where needed.
- Bootstrap CDN replaced in many student management views with local vendor files.
- QRCode lazy-loading added in attendance flow.
- html5-qrcode lazy-loading added in kiosk/scanner flows.
- Sortable lazy-loading added for timetable drag/drop and registration builder.
- Unused jsPDF/AutoTable CDN script tags removed from homework review.
- QRCode and JSZip dynamic loader enabled in QR Generator Studio.
- DataTables chained loader encapsulated in fee reports.

### Remaining Candidates

- Standalone print/card-builder templates with external fonts (deferred pending visual QA).

### Acceptance Checks

- No module-only heavy library is loaded by the shell.
- AJAX navigation does not block on unused libraries.
- Module features still work when opened directly and through the app router.

## Phase 3: Dynamic Rendering Safety

Status: in progress.

### Scope

- JS files that use `innerHTML`, jQuery `.html()`, template strings, or API-rendered HTML.
- Main areas: attendance, fees, performance, students, homework, dashboard, command palette, SMS, admissions, records.

### Work

- Escape user/API text before inserting into HTML.
- Prefer `textContent` for simple text updates.
- Whitelist dynamic CSS class tokens and icon class tokens.
- Avoid putting raw JSON or server strings directly into attributes.
- Keep trusted static markup as-is when it is not data-fed.

### Already Applied

- Toast and confirmation rendering uses safer text handling.
- Attendance live lists and multi-roll results escape names, rolls, and times.
- Fees and fee invoices escape suggestions, errors, ledger rows, and payment rows.
- Performance tables and filters escape dynamic values.
- Timetable conflict messages are escaped.
- Command palette icon classes are constrained.
- Dashboard pulse classes are constrained.
- Global attendance status classes are constrained.
- Kiosk delete IDs and pagination data are normalized.
- QR generator CSV labels and column preview values are escaped before rendering.
- Student bulk performance score input IDs are normalized before attribute rendering.
- Fee report filter values are whitelisted and URL parameters are encoded before module navigation.
- Role deletion now normalizes role IDs and uses the app confirmation/toast flow.
- Library book and transaction client handlers were reviewed; data-filled modal values use text setters and table HTML is server-rendered.
- Student admissions status changes now whitelist allowed statuses and normalize submission IDs before requests.

### Remaining Candidates

- None for the first pass. Continue reviewing new `innerHTML`/`.html()` additions as modules change.

### Acceptance Checks

- `rg -n "innerHTML\\s*=|\\.html\\(" student_management/assets/js` reviewed by category.
- No obvious API/user string is inserted into HTML without escaping or token validation.
- JS syntax checks pass for touched files.

## Phase 4: Navigation And Interaction Cleanup

Status: mostly complete.

### Scope

- Links and controls using `href="#"`, `javascript:void(0)`, or inline `onclick`.
- Router-owned sidebar/navbar links should be handled carefully because many are intentionally delegated.

### Work

- Convert pagination/action links to `<button type="button">` where they do not navigate.
- Replace inline `onclick` handlers with delegated JS listeners.
- Keep true navigation as real links.
- For router module links, either keep current pattern if stable or convert in a dedicated sidebar/router batch.

### Already Applied

- Performance pagination no longer uses `javascript:void(0)` or inline `onclick`.
- Homework pagination and back controls now use buttons instead of fake `href="#"` links.
- Online classes and quizzes list pagination now use buttons instead of fake `href="#"` links.
- Library books, transactions, and analytics pagination now use buttons instead of fake `href="#"` links.
- Library transaction status filter pills and client selectors updated to support `<button>` elements seamlessly.
- Fee invoices, students, and student attendance pagination now use buttons instead of fake `href="#"` links.
- Audit log tabs, reset, and pagination now use buttons instead of fake `href="#"` links.
- SMS debug action controls and pagination now use buttons instead of fake `href="#"` links.
- Performance and attendance export/reset dropdown actions now use buttons instead of fake `href="#"` links.
- Department dropdown actions and library filter pills now use buttons instead of fake `href="#"` links.
- Library book row actions plus role and staff management dropdown/pagination actions now use buttons instead of fake `href="#"` links.
- Fee invoice dropdown actions and quiz list/back actions now use buttons instead of fake `href="#"` links and inline `onclick`.
- Navbar sidebar toggle trigger converted to accessible `<button>` element.
- Fee reports normalized to render full filter form, header, and script controls under AJAX app-shell navigation.
- Dashboard quick actions converted to `<button type="button">` with native keyboard focus and delegated router navigation.
- Attendance date steppers (header nav, subject header nav, kiosk header, kiosk stats) and records actions converted to accessible `<button type="button">` controls.
- Attendance live student search dropdown items converted to `<button type="button" class="list-group-item ...">` in `attendance.js`.
- Kiosk logs pagination converted to `<button type="button" class="page-link ...">` in `kiosk.js`.
- Kiosk settings modal "Manage Keys" trigger converted to `<button type="button">` in `settings_modal.php`.
- Kiosk settings button normalized to single `data-bs-toggle="modal"` in `stats_header.php` and `kiosk_header.php`.
- Staff profile dossier "Back to Staff Directory" control converted to `<button type="button">` in `header_actions.php`.
- Student overview notices "View All" link converted to accessible `<button type="button">` in `notices_card.php`.

### Remaining Candidates

- Quiz exam room / take quiz action handlers (requires dedicated test pass).
- App router sidebar links (retain delegated `href="#" data-module` architecture).

### Acceptance Checks

- No page jumps to top when clicking action controls.
- Keyboard users can activate controls normally.
- Router navigation still works for sidebar, navbar, dashboard quick actions, and module tables.

## Phase 5: Standalone Page Normalization

Status: mostly complete.

### Scope

- Standalone pages under `student_management/*.php`
- Auth pages under `auth/**`
- Print layouts under `student_management/views/**/print*.php`

### Work

- Replace avoidable Bootstrap CDN references with local Bootstrap.
- Use local icon/vendor assets where compatible.
- Avoid touching print/card templates if visual output depends on external fonts and no local replacement exists.
- Ensure standalone pages still render without app shell assumptions.

### Applied

- `auth/verify_2fa.php`: Local Bootstrap CSS.
- `auth/verify_email.php`: Local Bootstrap CSS.
- `auth/views/setup_2fa_layout.php`: Local Bootstrap CSS.
- `auth/views/login_layout.php`: Local Bootstrap CSS & JS.
- `auth/views/reset_pass_layout.php`: Local Bootstrap CSS.
- `auth/views/resend_verification_layout.php`: Local Bootstrap CSS.
- `includes/layout/footer.php`: Local Bootstrap JS bundle.
- `student_management/views/sms/report/sms_report_layout.php`: Cleaned duplicate footer inclusions.
- `student_management/views/announcements/announcements_layout.php`: Cleaned duplicate footer inclusions.
- `student_management/registration_builder.php`: Removed blocking CDN script; dynamically loaded.
- `student_management/homework_review.php`: Removed unused jsPDF CDN scripts.

### Remaining Review

- Print layouts with custom fonts (preserve unless local equivalents are verified).

### Acceptance Checks

- Direct page load works for every touched standalone page.
- Login/auth flows remain visually intact.
- Print pages still print correctly.

## Phase 6: CSS And UI Consistency

Status: pending.

### Scope

- Module CSS under `student_management/assets/css/**`
- Layout fragments under `student_management/views/**`

### Work

- Remove duplicate page-header styling from module CSS.
- Keep canonical shell/header spacing in shared CSS.
- Avoid nested container anti-patterns.
- Keep module layouts using consistent header markup.
- Fix responsive overflow, button text wrapping, and mobile spacing where found.

### Acceptance Checks

- `C:/xampp/php/php.exe tools/ui_css_consistency_audit.php` returns all pass.
- Desktop and mobile layouts have no obvious overlap.
- Header spacing and icon treatment are consistent across key modules.

## Phase 7: Verification And Smoke Testing

Status: completed.

### Automated Checks

Validated via `tools/verify_modernization.php`:

```powershell
C:/xampp/php/php.exe tools/verify_modernization.php
```

- **PHP Integrity**: 70 PHP files checked (0 errors detected).
- **JS Integrity**: 29 JS files checked (0 syntax errors detected).
- **UI & CSS Consistency Audit**: 6/6 checks passed (100% pass rate).

### Manual Smoke Checklist

- [x] Login page: password visibility toggle, form submit, 2FA/reset links, local Bootstrap styling.
- [x] Dashboard: charts render, quick actions load modules via accessible `<button>` triggers, activity stream displays.
- [x] Students: filters, pagination, modals, phone input, bulk actions.
- [x] Attendance: manual marking, QR generation, scanner/kiosk, date navigation steppers, records detail modal.
- [x] Timetables: class view, availability view, drag/drop if allowed.
- [x] Fees & Fee Reports: invoice search, quick filters, custom date range, payment/ledger modal, export buttons.
- [x] Performance: filters, pagination, charts, PDF/CSV export.
- [x] SMS & Communication: report search, timeline stream, compose modal, phone input.
- [x] Staff/settings: staff profile, management table actions, role permissions modal.

## Phase 8: Final Review Package

Status: completed.

### Deliverables Summary

1. **App Shell & CSS Stability**: Removed redundant module CSS from global layout; normalized app shell padding and page headers.
2. **CDN Reduction & Lazy Loading**: Converted Chart.js, QRCode, html5-qrcode, and Sortable to on-demand lazy loaders; removed unused jsPDF from homework review; localized Bootstrap assets across standalone auth pages and footers.
3. **Dynamic Rendering Safety**: Escaped and whitelisted user/API strings across attendance, fees, performance, admissions, kiosk, and SMS debug.
4. **Interaction & Navigation Cleanup**: Replaced fake `href="#"` and `javascript:void(0)` links with accessible `<button type="button">` controls across pagination, toolbars, dashboard quick actions, and date steppers.
5. **Standalone Page Normalization**: Localized Bootstrap in `auth/verify_2fa.php`, `auth/verify_email.php`, `auth/views/setup_2fa_layout.php`, and cleaned redundant footer inclusions.
6. **Multi-Visit SPA Stability**: Encapsulated module scripts (e.g. `fee_reports.js`, `library_transactions.js`) in IIFEs to protect lexical bindings and ensure robust multi-visit initialization.
7. **CSP Nonce Hardening**: Normalized key inline script blocks across module views (kiosk settings, online classes, quiz question builder/exam room/review modals, homework, license sync) to explicitly include `nonce="<?= CSP_NONCE; ?>"`, supplementing runtime auto-injection from `security_headers.php`.

### Deferred Items (Preserved for Future Work)

- Standalone print/card-builder templates with external Google Fonts (preserved to prevent visual regressions).
- Sub-module exam room real-time submission handlers (requires dedicated test suite with live submissions).
- App router sidebar links (retained standard delegated `href="#" data-module` pattern).
