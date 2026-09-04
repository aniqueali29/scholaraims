# FoxPro to ScholarAIMS Migration Blueprint & Master Guide Plan

> **Authoritative Technical Specification:**  
> For the reverse-engineered database schemas, mathematical formulas, and business rules extracted from the legacy Visual FoxPro system (`C:\Users\Administrator\Desktop\jinnah\`), refer to **[logic_foxpro.md](file:///c:/xampp/htdocs/scholaraims/logic_foxpro.md)** (3,793 lines, 81 DBFs, 223 SCX forms, 278 FRX reports).

---

## 1. Migration Status Dashboard

| Phase / Module | Domain Scope | Legacy Roots | Status | Deliverables in ScholarAIMS |
| :--- | :--- | :--- | :--- | :--- |
| **Module A** | **Staff Payroll Engine** | `employee.dbf`, `salary.dbf`, `tax_calculator.scx`, `salary60.frx`, `ntoword.prg` | ✅ **Completed** | `PayrollService.php`, `payroll_ajax.php`, `payroll.php`, Migration `m040`, 12/12 test assertions passing. |
| **Module B** | **EOBI & Statutory Deductions** | `employee.dbf`, `sessi_eobi.scx`, `eobi.frx` | ✅ **Completed** | `payroll_eobi_slabs` (5 tiers), dual 1% emp / 5% college split, NBP remittance schedule. |
| **Module D** | **Customizable Roll Numbering & Lateral Admission** | `creat_old_roll_no.scx`, `direct2ndyear.scx`, `addmition.scx`, `addmition.dbf` | ✅ **Completed** | `RollNumberService.php`, Migration `m041`, `roll_number_settings.php`, dynamic token builder, 12/12 tests passing. |
| **Module C** | **Student Fee & Bank Challan Engine** | `voucher.scx`, `fee_rec1.scx`, `exemption.scx`, `voucher1.frx`, `fee.dbf`, `other_fee.dbf` | ⏳ **Next Priority** | 14-installment schedule, Bank Alfalah 4-part challan (`YYYY - 000000`), cash counter waterfall receipting. |
| **Module E** | **SBTE Examination & Sessional Marks** | `result.scx`, `sessional.scx`, `marks.scx`, `exam_3rd_conv_print.scx`, `dit.dbf` | 📅 **Phase 4** | 20/80 sessional-to-board ratio, admit card fee defaulter blocking filter, grace marks engine. |
| **Module F** | **Accounting & Daybook Ledger** | `cash_rec.scx`, `bank_rec.scx`, `vouch.dbf`, `depart.dbf` | 📅 **Phase 5** | Cash Receipt Vouchers (CRV), Bank Vouchers (BRV), Daybook, Chart of Accounts parity. |
| **Module G** | **Automated ETL Pipeline** | 81 DBF tables at `C:\Users\Administrator\Desktop\jinnah\` | 📅 **Phase 6** | Standalone PHP CLI pipeline, CP1252 to UTF-8 decoding, deleted record filtering, tenant isolation insertion. |

---

## 2. Architectural Principles & Constraints

All modules migrated from FoxPro into ScholarAIMS must strictly comply with the engineering standard:

1. **Strict 3-Tier Layering:**  
   `Controller` (`student_management/*.php`) $\to$ `Domain Service Layer` (`includes/*Service.php`) $\to$ `View Partials` (`student_management/views/*`).
   - Business formulas, database transactions, and validation belong exclusively in domain services.
   - Controllers orchestrate authorization, CSRF, and input sanitization.
   - Views focus purely on presentation.
2. **Fail-Closed Tenant Isolation:**  
   Every single database operation must be explicitly scoped by `institution_id` (fail-closed).
3. **Prepared SQL Everywhere:**  
   Zero dynamic string concatenation in queries. Use prepared MySQLi / PDO statements exclusively.
4. **Zero External CDN Dependencies:**  
   100% locally vendored assets (Tabler Icons, FontAwesome 6, Bootstrap). Zero external calls (`cdnjs`, Google Fonts).
5. **Modern UI Dialogs:**  
   Zero native browser dialogs (`alert()`, `confirm()`, `prompt()`). Use custom toast notifications (`showToast()`) and modal confirmations (`smartConfirm()`).
6. **Theme Alignment:**  
   All pages must align with the ScholarAIMS core theme: `#4b49ac` (indigo/purple), `#1e293b` (slate), `#f5f7fa` (canvas background), rounded pills, and card shadows.
7. **Proportional Automated Testing & Zero Regression:**  
   Every new service or module must be accompanied by an automated lifecycle test in `tests/` asserting all mathematical business formulas and edge cases. `tools/audit_modernization.php` must always pass with 100% compliance.

---

## 3. Legacy-to-Modern Schema Mapping Matrix

| Legacy FoxPro DBF | Primary Business Role | ScholarAIMS Modern Target Table(s) | Key Transformation Notes |
| :--- | :--- | :--- | :--- |
| `employee.dbf` | Staff profiles, designations, basic salary | `users`, `staff_salary_structures` | Basic pay decomp into 63/17/10/5/5 formula; EOBI slab mapping. |
| `salary.dbf` | Monthly historical salary disbursements | `staff_payroll_runs`, `staff_payroll_items` | Monthly gross, deductions (EOBI, loan, leave, tax), net pay. |
| `addmition.dbf` | Student master registration (9,212 rows) | `students`, `admissions` | Field mapping: `r_no` $\to$ `roll_no`, `c_name` $\to$ `full_name`, `t_code` $\to$ `technology_id`. |
| `creat_old_roll_no.scx` | Batch-wise roll number generation | `roll_number_configurations`, `roll_number_sequences` | Dynamic template engine (`{YEAR_2}-DAE-{TECH_CODE}-{SEQ}`). |
| `direct2ndyear.scx` | Lateral entry 2nd year students | `students.admission_type = 'direct_2nd_year'`, `roll_no` infix `-II-` | Bypasses 1st year fee installments and marks. |
| `fee.dbf` & `other_fee.dbf` | 14-installment fee schedules & fees | `student_fee_installments`, `fee_structures` | Installments 1-14 scheduled across 3 DAE academic years. |
| `voucher.scx` & `voucher1.frx` | Bank Alfalah 4-part printable challan | `bank_challan_vouchers` | Serial `YEAR(DATE()) - PADL(cno, 6, "0")`, 9-item alignment rule. |
| `fee_rec1.scx` | Cash counter receipt collection | `fee_collections`, `fee_collection_items` | FIFO waterfall arrears allocation, backdate guard (`fix_date`). |
| `exemption.scx` | Concession tiers (Half, Full, Re-Adm) | `student_fee_concessions` | Tuition waiver (50% or 100%), non-recurring fees retained. |
| `result.scx` & `sessional.scx` | SBTE examination marks & grading | `examination_results`, `examination_sessional_marks` | 20% sessional + 80% board written ratio, 5 grace marks. |
| `exam_3rd_conv_print.scx` | Board admit card issuance gatekeeper | `admit_card_clearances` | Defaulter filter: blocks admit cards if 14 installments, convocation, project, or visit fee unpaid. |
| `vouch.dbf` & `cash_rec.scx` | General daybook & cash/bank vouchers | `accounting_vouchers`, `accounting_ledger_entries` | Double-entry ledger (CRV, BRV, CPV, BPV), daily cashbook reconciliation. |

---

## 4. Module Implementation Roadmaps

### ✅ Module A & B: Staff Payroll & EOBI (Completed)
* **Gross Salary Allocation:**  
  $$\text{Basic Pay} = 63\%, \quad \text{House Rent} = 17\%, \quad \text{Medical} = 10\%, \quad \text{Conveyance} = 5\%, \quad \text{Utility} = 5\%$$
* **EOBI Statutory Split:**  
  - Employee Share: $1\%$ deducted on pay slip.  
  - College Share: $5\%$ paid as institutional overhead; never deducted from staff.  
  - 5 Statutory Slabs: Seeded in `payroll_eobi_slabs` (Rs. 130/650 up to Rs. 407/2,035).
* **Deliverables:**  
  - [includes/PayrollService.php](file:///c:/xampp/htdocs/scholaraims/includes/PayrollService.php)  
  - [student_management/payroll.php](file:///c:/xampp/htdocs/scholaraims/student_management/payroll.php) & [views/payroll/payroll_layout.php](file:///c:/xampp/htdocs/scholaraims/student_management/views/payroll/payroll_layout.php)  
  - [tests/test_payroll_and_eobi_lifecycle.php](file:///c:/xampp/htdocs/scholaraims/tests/test_payroll_and_eobi_lifecycle.php) (12/12 passed).

---

### ✅ Module D: Customizable Roll Numbering & Lateral Admission (Completed)
* **Customizable Token Engine:**  
  Institutions configure dynamic patterns using interactive token chips:
  - `{YEAR_2}`, `{YEAR_4}`, `{SESSION}`
  - `{PROGRAM_CODE}`, `{TECH_CODE}`, `{CLASS_CODE}`, `{SECTION}`
  - `{SHIFT_CODE}`, `{TYPE_CODE}`
  - `{SEQ}`, `{SEQ_PAD2}`, `{SEQ_PAD3}`, `{SEQ_PAD4}`
* **1-Click Presets:**  
  - **DAE Polytechnic Standard (Jinnah ZPI):** `{YEAR_2}-DAE-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}` (e.g. `26-DAE-ELT-M-R-45` and legacy `26-ET-45`).  
  - **University Standard:** `{YEAR_4}/{TECH_CODE}/{SHIFT_CODE}/{SEQ_PAD4}` (e.g. `2026/BS/CIT/E/0101`).  
  - **Simple Sequential:** `{YEAR_4}{SEQ_PAD4}`.
* **Direct 2nd Year Lateral Admission:**  
  - Automatically tags student with admission type `direct_2nd_year`, enrolls directly into Year 2, sets type code `D`, and infixes legacy code with `-II-` (`26-MET-II-1`).
* **Atomic Concurrency:**  
  `roll_number_sequences` table guarantees consecutive numbering under concurrent registrations with configurable reset scopes (`tech_shift_session`, `program_session`, `session`, `institution`).
* **Deliverables:**  
  - [includes/RollNumberService.php](file:///c:/xampp/htdocs/scholaraims/includes/RollNumberService.php)  
  - [student_management/roll_number_settings.php](file:///c:/xampp/htdocs/scholaraims/student_management/roll_number_settings.php)  
  - [student_management/views/settings/roll_number_settings_layout.php](file:///c:/xampp/htdocs/scholaraims/student_management/views/settings/roll_number_settings_layout.php)  
  - [student_management/assets/js/roll_number_settings.js](file:///c:/xampp/htdocs/scholaraims/student_management/assets/js/roll_number_settings.js)  
  - [tests/test_roll_number_and_lateral_entry.php](file:///c:/xampp/htdocs/scholaraims/tests/test_roll_number_and_lateral_entry.php) (12/12 passed).

---

### ⏳ Module C: Student Fee & Bank Challan Engine (Next Priority)
* **Reverse-Engineered Specifications from FoxPro:**  
  - Source Forms: `voucher.scx`, `fee_rec1.scx`, `exemption.scx`, `addmition.dbf`, `fee.dbf`, `other_fee.dbf`, `voucher1.frx`.
* **Key Business Algorithms:**
  1. **14-Installment Plan Across 3 DAE Years:**
     - Year 1: Installments 1, 2, 3, 10, 13, 14
     - Year 2: Installments 4, 5, 6, 11
     - Year 3: Installments 7, 8, 9, 12
  2. **Bank Alfalah Challan Generation:**
     - Challan Serial Number: `YEAR(DATE()) - PADL(cno, 6, "0")` (e.g. `2026 - 000412`).
     - 4-Part Printable Challan Slip (Bank Copy, Institute Copy, Accounts Copy, Student Copy).
     - 9-Line Item Alignment Rule (pads blank lines up to 9 rows to preserve physical perforation tear-off).
  3. **Cash Counter Collection & Waterfall Receipting (`fee_rec1.scx`):**
     - Fast cashier entry interface.
     - Waterfall allocation: Clears oldest unpaid arrears first, then current installment, then late fines.
     - Backdating transaction guard: Validates against `fix_date.date`. Blocks non-admin backdated entries.
     - Stamping: Sets installment boolean `am{i} = .T.`, payment date `da{i} = DATE()`, cashier ID `nam{i}`.
  4. **Fee Concessions (`exemption.scx`, `fee.dbf`):**
     - Decomposes fees into Non-recurring (admission, security, lab) and Recurring (tuition).
     - Concession Tiers: `None` (100% full fees), `Half` (50% tuition waiver), `Full` (100% tuition waiver, retains lab/development fees), `Re_Adm` (special discounted readmission tier).
* **Implementation Deliverables:**
  - Migration `m042_student_fee_installments_and_bank_challans.php`
  - Service: `includes/FeeVoucherService.php`
  - UI Console: `student_management/fee_vouchers.php` & `fee_cash_counter.php`
  - Unit Test Suite: `tests/test_fee_vouchers_and_installments.php`

---

### 📅 Module E: SBTE Examination & Defaulter Clearance Engine
* **Reverse-Engineered Specifications:**  
  - Source Forms: `result.scx`, `sessional.scx`, `marks.scx`, `exam_3rd_conv_print.scx`, `dit.dbf`.
* **Key Business Algorithms:**
  1. **Sessional Mark Ratio Distribution:**
     - SBTE standard: 20% internal continuous sessional assessment + 80% board written/practical examination.
     - Alternative technical subjects: 40% practical assessment + 60% theory examination.
  2. **Admit Card Fee Defaulter Blocking Filter (`exam_3rd_conv_print.scx`):**
     - Students are automatically blocked from board examination admit cards if:
       - Any of the 14 tuition installments across Years 1, 2, or 3 remain unpaid ($\text{Total Balance} \neq 0$).
       - Convocation Fee (Rs. 2,000) is unpaid.
       - Final Year Capstone Project Fee (Rs. 1,000) is unpaid.
       - Industrial Study Visit Fee (Rs. 1,000) is unpaid.
  3. **Grace Marks Evaluation:**
     - Automated conditional evaluation of up to 5 grace marks per SBTE board exam regulations.

---

### 📅 Module F: General Accounting & Daybook System
* **Reverse-Engineered Specifications:**  
  - Source Forms: `cash_rec.scx`, `bank_rec.scx`, `vouch.dbf`, `depart.dbf`.
* **Key Business Algorithms:**
  1. **Cash Receipt Vouchers (CRV) & Bank Receipt Vouchers (BRV):**
     - Double-entry debit/credit ledger posting.
     - Cash book and bank book daily balancing.
  2. **Daybook Compilation:**
     - Daily opening balance + total counter collections + bank scroll credits - approved cash disbursements = closing cash-in-hand.

---

### 📅 Module G: Historical Data Migration (ETL Pipeline)
* **Scope:** 81 legacy DBF files located at `C:\Users\Administrator\Desktop\jinnah\`.
* **ETL Pipeline Steps:**
  1. **Binary Header Parsing:** Read DBF field descriptors, widths, and decimals via custom binary reader.
  2. **Encoding Normalization:** Convert legacy OEM Codepage 437 / Windows-1252 strings to clean UTF-8.
  3. **Deleted Record Filter:** Read FoxPro deletion flag byte (`0x2A` = soft-deleted record; only import records where delete byte is `0x20`).
  4. **Tenant Scoping:** Inject target `institution_id` on all imported rows.
  5. **Data Hydration:**
     - `addmition.dbf` (9,212 students) $\to$ `students` & `student_fee_allocations`.
     - `employee.dbf` (290 staff) $\to$ `users` & `staff_salary_structures`.
     - `VOUCHER102.dbf` (42,931 transactions) $\to$ historical fee receipts and ledger vouchers.

---

## 5. Master Migration Checklist

### Milestone 1: Discovery & Extraction
- [x] Extract headers and field types for all DBFs (`scratch/extracted_dbfs.json`).
- [x] Extract method code from forms (`fee_rec1.scx`, `exemption.scx`, `voucher.scx`, `creat_old_roll_no.scx`, `direct2ndyear.scx`).
- [x] Create comprehensive reference documentation in [`logic_foxpro.md`](file:///c:/xampp/htdocs/scholaraims/logic_foxpro.md) (3,793 lines, 81 DBFs).

### Milestone 2: Staff Payroll & EOBI (Module A & B)
- [x] Create migration `m040_staff_payroll_and_eobi.php` (`payroll_eobi_slabs`, `staff_salary_structures`, `staff_payroll_runs`, `staff_payroll_items`).
- [x] Implement `PayrollService.php` (63/17/10/5/5 formula, 5 EOBI slabs, monthly batch run, Bank Alfalah CSV export, PKR number-to-words).
- [x] Build UI console (`payroll.php`, `payroll_layout.php`, `payroll.js`).
- [x] Write lifecycle test `tests/test_payroll_and_eobi_lifecycle.php` (12/12 assertions passed).
- [x] Run `tools/audit_modernization.php` (100% compliance).

### Milestone 3: Roll Numbering & Lateral Admission (Module D)
- [x] Create migration `m041_customizable_roll_numbering_and_lateral_entry.php` (`roll_number_configurations`, `roll_number_sequences`, `students.roll_no VARCHAR(64)`, `old_roll_no`, `admission_type`, `shift`).
- [x] Implement `RollNumberService.php` (dynamic template tokens, presets, atomic concurrency counters, Direct 2nd Year `D` and `-II-` infixing).
- [x] Integrate with `AdmissionsService::completeEnrollment()` for automated roll generation.
- [x] Build settings UI console (`roll_number_settings.php`, `roll_number_settings_layout.php`, `roll_number_settings.js`).
- [x] Fully align UI with ScholarAIMS core theme (`#4b49ac`, Tabler Icons, luxury live simulator hero card).
- [x] Write lifecycle test `tests/test_roll_number_and_lateral_entry.php` (12/12 passed).
- [x] Run `tools/audit_modernization.php` (100% compliance).

### Milestone 4: Student Fee & Bank Challan Engine (Module C) — *Next Action*
- [ ] Create migration `m042_student_fee_installments_and_bank_challans.php`.
- [ ] Implement `FeeVoucherService.php` (14-installment engine, Bank Alfalah 4-part challan, waterfall cashier collection, 9-item alignment).
- [ ] Build UI console (`fee_vouchers.php` & cash collection modal).
- [ ] Build automated test suite (`tests/test_fee_vouchers_and_installments.php`).

### Milestone 5: SBTE Examination & Sessional Marks (Module E)
- [ ] Create examination migrations (`examination_sessional_runs`, `admit_card_clearances`).
- [ ] Implement `SessionalExamService.php` (20/80 mark compilation, defaulter clearance filter, grace marks).
- [ ] Build admit card generation with automated fee balance verification.

### Milestone 6: Historical ETL Importer (Module G)
- [ ] Build standalone CLI tool `tools/migrate_foxpro_to_mysql.php`.
- [ ] Execute test migration on staging database (`scholaraims_release_test`).
- [ ] Verify imported student counts (9,212), staff records (290), and opening ledger balances.
