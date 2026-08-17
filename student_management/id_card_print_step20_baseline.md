# Step 20 — ID Card Print Template Extraction Baseline Inventory

## 1. Overview & Baseline Metrics
* **Target File:** [`student_management/id_card_print.php`](file:///c:/xampp/htdocs/scholaraims/student_management/id_card_print.php)
* **Baseline Line Count:** **646 lines** (26,794 bytes)
* **Caller / Trigger:** `id_card_builder.php` / `id_card_builder.js` via batch print POST submission (`$_POST['ids']` or `$_GET['sample']=1`).
* **Output Format:** Standalone printable document rendering CR-80 student badges (Front and Back side-by-side bundles for A4 batch printing).

---

## 2. Complete Physical Print Dimensions & Geometry Inventory

| Element | Screen Dimension | Print Dimension (`@media print`) | Units / CSS Rule | Notes |
| :--- | :--- | :--- | :--- | :--- |
| **`@page`** | N/A | `size: A4 portrait; margin: 5mm;` | `mm` | 5mm printable margin on standard A4 |
| **Card Shell (`.id-card`, `.id-card-back`)** | `width: 480px; height: 320px;` | `width: 480px !important; height: 320px !important; transform: scale(0.68);` | `px` / `scale(0.68)` | Scaled down to ~326.4px × 217.6px (≈ 86mm × 57mm CR-80) |
| **Print Margin Offsets** | N/A | `margin-right: -153.6px; margin-bottom: -102.4px;` | `calc(W*0.68 - W)` | Counteracts CSS transform bounding box |
| **Card Bundle (`.card-bundle`)** | `gap: 32px;` | `display: flex; gap: 1mm; margin-bottom: 2mm;` | `mm` | Places Front & Back side-by-side |
| **Border Radius** | `18px` | `14px !important` | `px` | Smooth rounded PVC badge corners |
| **Header Band (`.card-head`)** | `height: 82px; padding: 0 20px; gap: 16px;` | `82px` (scaled) | `px` | Top dark band with logo & institution name |
| **Logo Box (`.head-logo`)** | `width: 60px; height: 60px; border-radius: 12px;` | `60px` | `px` | Container for institution emblem |
| **Photo Frame (`.photo-frame`)** | `width: 96px; height: 116px; border-radius: 10px; border: 3px solid;` | `96px × 116px` | `px` | Student portrait container |
| **Active Chip (`.active-chip`)** | `padding: 4px 14px; border-radius: 20px; font-size: .46rem;` | Rem / px | `px` | Student active status badge |
| **QR Code Container (`.qr-wrap`)** | `width: 100px; height: 100px; border-radius: 12px; padding: 5px;` | `100px × 100px` | `px` | Barcode / QR scanner target |
| **Signature Area (`.sig-inner`)** | `height: var(--sig-h, 30px);` | Configurable | `px` | Authorized official signature |
| **Front Footer (`.card-foot`)** | `height: 25px; padding: 0 20px;` | `25px` | `px` | Bottom address bar |
| **Back Card Padding (`.id-card-back`)**| `padding: 24px;` | `24px` | `px` | Inner margin for instructions |
| **Back Footer (`.back-foot`)** | `height: 30px; margin: auto -24px -24px -24px; padding: 0 24px;` | `30px` | `px` | Bottom footer band on back side |

---

## 3. Variable & Configuration Contract Inventory

| Config Variable | Source Field in `id_card_configs` | Default Value | Purpose |
| :--- | :--- | :--- | :--- |
| `$hdr_bg` | `header_bg_color` | `#1a2e6e` | Header and primary banner background color |
| `$hdr_txt` | `header_text_color` | `#ffffff` | Header text and institution name color |
| `$acc` | `accent_color` | `#1a2e6e` | Field label and accent highlighting |
| `$card_bg` | `card_bg_color` | `#f0f4f8` | Front card body background |
| `$ftr_bg` | `footer_bg_color` | `$hdr_bg` | Front footer background |
| `$ftr_txt` | `footer_text_color` | `$hdr_txt` | Front footer text color |
| `$b_show` | `show_border` | `false` | Card outer border visibility |
| `$b_color` | `border_color` | `#000000` | Card outer border color |
| `$sig_h` | `signature_height` | `30` | Official signature image height |
| `$l_bg` | `logo_bg_color` | `#ffffff` | Logo container background color |
| `$l_bg_s` | `show_logo_bg` | `true` | Logo background wrapper switch |
| `$b_terms` | `back_terms` | `''` | Terms, conditions, and cardholder instructions |
| `$b_footer` | `back_footer_text` | `'Scannable Security Card'` | Back footer security note |
| `$show_b_blood` | `show_back_blood` | `true` | Blood group display switch |
| `$show_b_sess` | `show_back_session` | `true` | Academic session display switch |
| `$show_b_dates` | `show_back_dates` | `true` | Issue and expiry dates display switch |
| `$show_b_addr` | `show_back_address` | `true` | Student residential address switch |
| `$show_b_phone` | `show_back_phone` | `true` | Guardian emergency contact switch |
| `$show_b_fees` | `show_back_fees` | `false` | Real-time fee voucher payment status switch |
| `$exp_m` | `expiry_months` | `24` | Card validity period in months |
| `$b_ftr_bg` | `back_footer_bg_color` | `$hdr_bg` | Back footer background |
| `$b_ftr_tx` | `back_footer_text_color` | `$hdr_txt` | Back footer text color |
| `$logo_b64` | Institution logo | Base64 PNG/JPG | Embedded logo to avoid print cross-origin fetch failures |
| `$sig_b64` | `signature_path` | Base64 PNG | Embedded signature |

---

## 4. DOM & Interactive JavaScript Contracts

### Critical DOM Identifiers & Selectors
* **Print Button:** `#btnPrintIdCards` (triggers `window.print()`)
* **Toolbar:** `.toolbar`, `.tbar-l`, `.btn-print`
* **Card Wrappers:** `.canvas`, `.id-grid`, `.card-bundle`, `.id-card`, `.id-card-back`
* **Front Elements:** `.card-head`, `.head-logo`, `.head-inst`, `.head-sub`, `.card-body`, `.watermark`, `.col-photo`, `.photo-frame`, `.active-chip`, `.col-info`, `.info-name`, `.info-row`, `.info-lbl`, `.info-val`, `.col-right`, `.qr-wrap`, `.js-qr-img`, `.sig-area`, `.sig-inner`, `.sig-img`, `.sig-line`, `.sig-auth-label`, `.card-foot`, `.foot-address`
* **Back Elements:** `.back-hdr`, `.back-terms`, `.back-info-box`, `.back-info-row`, `.back-info-lbl`, `.back-address-row`, `.fee-status-row`, `.fee-status-label`, `.fee-payable-note`, `.f-badge`, `.f-paid`, `.f-partial`, `.f-unpaid`, `.back-flex`, `.back-contact-wrap`, `.back-blood-lbl`, `.back-phone-val`, `.back-foot`, `.back-foot-text`, `.back-watermark`

### Client Event Listeners
* Image load listener on `window.load` to hide missing images and show fallbacks.
* Image error listener for `.js-qr-img`.
* Click listener on `#btnPrintIdCards` dispatching `window.print()`.

---

## 5. Security & Gatekeeping Contracts
* **Authentication:** `!isset($_SESSION['user_id'])` ➔ Redirect to Login URL.
* **RBAC Permission:** `!checkPermission('id_card_builder')` ➔ HTTP 403 Access Denied.
* **Tenant Isolation:** `requireInstitutionApproval($conn)` + `institution_id = ?` scoping on configuration and student lookups.
* **CSRF Validation:** Enforced on non-sample POST requests via `hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])`.
* **CSP Compliance:** Inline stylesheets and scripts authorized via `nonce="<?= CSP_NONCE ?>"`.

---

## 6. Proposed Step 20 Extraction Architecture

```
student_management/
├── assets/css/
│   └── id_card_print.css            (High-precision screen & @media print stylesheet)
├── views/students/id_card/
│   ├── print_toolbar.php            (Top sticky preview & print action toolbar)
│   ├── card_front.php               (CR-80 Front Badge component)
│   ├── card_back.php                (CR-80 Back Badge component with fee resolution)
│   └── print_scripts.php            (Image error handlers & window.print() trigger)
└── id_card_print.php                (Refactored thin controller orchestrating layout & printing)
```
