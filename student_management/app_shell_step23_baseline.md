# Step 23 — App Shell CSS Extraction Baseline

## Discovery: CSS Extraction Pre-Completed

**Date:** 2026-08-17
**Status:** app_shell.css was created as part of the architectural modernization commit (ed5547f).
The CSS extraction was already complete prior to executing the Step 23 prompt.
This baseline documents the final extracted state for certification purposes.

---

## index.php Analysis

- **Total Lines:** 174 (of which ~130 are PHP controller logic, ~44 are HTML structure)
- **Inline style blocks:** 0 (zero)
- **Layout structure:** index.php → includes views/layout/app_head.php, views/layout/sidebar.php, views/layout/navbar.php, views/layout/app_footer.php

---

## CSS Extraction Scope

### Source: assets/css/app_shell.css

| Metric | Value |
|---|---|
| Lines | 1,026 |
| File Size | 20,474 bytes |
| CSS Sections | 10 named sections |
| Selectors (approx) | 140 |
| Media Queries | 8 |
| Keyframe Animations | 3 |
| CSS Variables | 0 |
| !important Rules | 146 |
| Z-Index Rules | 7 |

### CSS Sections (Named)
1. International Phone Input (intl-tel-input) Overrides
2. Reset and Typography Unification
3. App Shell Layout and Structural Framework
4. Loaders and Progress Indicators
5. Universal Search Box Enhancements
6. Header Navbar Controls
7. Profile Dropdown and User Avatar
8. Sidebar Navigation and Branding
9. SaaS Form Controls and Modals
10. Global Command Palette Modal

### Keyframe Animations
- @keyframes progress-pulse (top loader pulse)
- @keyframes dropdownFadeIn (profile dropdown entry)
- @keyframes searchModalIn (command palette entry)

### Media Breakpoints
- @media (-webkit-min-device-pixel-ratio: 2) / (min-resolution: 192dpi) — HiDPI flag images
- @media (max-width: 1199px) — tablet/mobile sidebar collapse (x3)
- @media (max-width: 1199px) and (min-width: 769px) — tablet-only (x2)
- @media (max-width: 768px) — mobile (x2)

### Z-Index Hierarchy
| Value | Usage |
|---|---|
| 20 | search clear button |
| 100 | SMS suggestions dropdown |
| 999 | .app-header navbar |
| 1060 | .premium-profile-dropdown, sidebar show-state |
| 9999 | .top-loader, .search-modal-overlay |

### !important Usage
- 146 occurrences — primarily needed to override flexy theme defaults for sidebar/navbar dimensions and font unification.

---

## Link Integration (app_head.php)

`html
<!-- Line 87 of views/layout/app_head.php -->
<link rel='stylesheet' href='assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>'>
`

Asset loading order (correct, final position in load sequence):
1. intlTelInput CSS (CDN)
2. Plus Jakarta Sans font (Google Fonts)
3. flexy/css/styles.min.css (base theme)
4. Tabler Icons (CDN)
5. Font Awesome (CDN)
6. Module-specific CSS (students.css, admissions.css, etc.)
7. **app_shell.css** (override layer — correctly last)

---

## CSS Integrity Verification

- PHP remnants in CSS: **None**
- style wrapper remaining: **None**
- Balanced braces: **YES** (159 open, 159 close)
- index.php inline style blocks: **0**

---

## DOM Contracts Preserved

| Contract | Status |
|---|---|
| #module-content | Intact in index.php |
| #top-loader | Intact in index.php |
| .page-wrapper | Intact in index.php |
| #main-wrapper | Intact in index.php |
| views/layout/sidebar.php | Included, not modified |
| views/layout/navbar.php | Included, not modified |

---

## JavaScript Contracts Preserved

| Contract | Status |
|---|---|
| window.currentCsrfToken | Intact in app_footer.php |
| window.loadModule | Intact in app_router.js |
| window.updateCsrfState | Intact in app_router.js |
| app_router.js linked | YES (app_footer.php) |
| app_navigation.js linked | YES (app_footer.php) |
| app_sms_worker.js linked | YES (app_footer.php) |
| app_command_palette.js linked | YES (app_footer.php) |
| app_messenger.js linked | YES (app_footer.php) |

---

## CSP Contract

- CSP nonce applied to all inline scripts in app_footer.php: YES
- External stylesheet (app_shell.css) served without nonce: **Correct** — external stylesheets are covered by CSP style-src 'self' directive, not by nonce.
- No unsafe-inline or unsafe-eval introduced.

