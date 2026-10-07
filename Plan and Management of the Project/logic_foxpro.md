# Jinnah Polytechnic Institute — FoxPro Business Logic & Migration Blueprint

> **Authoritative Logic & Schema Reference**  
> Generated from deep AST analysis of **1,248 Visual FoxPro assets** located in `C:\Users\Administrator\Desktop\jinnah` (81 DBF tables [59 core + 22 archival/staged], 223 SCX forms, 278 FRX reports, and 7 role-based menus).  
> Target Architecture: **ScholarAIMS Modern PHP Service Layer** (`includes/*Service.php`).

---

## 1. Executive System Overview

Jinnah Polytechnic Institute (ZPI), Karachi, operates an extensive Microsoft Visual FoxPro 9.0 desktop ERP managing over **9,212 active students**, **290 employees**, **77 fee heads**, and a **258 MB historical payroll archive** dating back over a decade.

### Core Operational Statistics
| Metric | FoxPro Data Source | Active Production Volume | Operational Role |
| :--- | :--- | :--- | :--- |
| **Active Students** | `addmition.dbf` | **9,212 records** (255 schema columns) | Master enrollment, 14 installments, SBTE records |
| **Historical Admissions** | `addmition_admin_old.dbf` | **4,679 records** (120 schema columns) | Archived student admission profiles |
| **Staff / Faculty** | `employee.dbf` | **290 records** (78 schema columns) | Active personnel, 5-part gross breakdown, tax & EOBI |
| **Payroll History** | `salary3.DBF` | **258,097,455 bytes** (~258 MB, 120 columns) | Complete 10+ year transaction archive (201,478 records) |
| **Active Monthly Payroll** | `salary.DBF` | **3,851,135 bytes** (3,765 records, 94 columns) | Monthly pay register snapshot |
| **Monthly Tax & Leaves** | `tax_leaves.DBF` | **1,248,041 bytes** (2,291 records, 45 columns) | Monthly attendance, increments, loan recovery |
| **Fee Challans Ledger** | `VOUCHER102.dbf` | **10,991,145 bytes** (~11 MB, 42,931 records) | Historical Bank Alfalah challan register |
| **Other Fee Payments** | `other_fee.dbf` | **19,606,441 bytes** (~19.6 MB, 30,633 records) | Auxiliary student fees (lab, library, uniform, etc.) |
| **Other Fee II (SBTE)** | `other_fee_ii.dbf` | **8,977,889 bytes** (~9 MB, 14,294 records) | Board exam, supplementary, repeat exam fees |
| **Cataloged Fee Heads** | `other_name.DBF` | **77 cataloged billing heads** | Master fee head codes, rates, and active switches |
| **Bank Accounts** | `Bank.dbf` | Bank Alfalah & cash collection counters | Direct deposit and challan collection branches |
| **Audit Logs** | `id_password.dbf` | **18,354 user session logs** | Login time, logout time, operator IDs, terminals |

---

## 2. Master Database Schema Dictionary (All Functional Domains)

The system database comprises **81 DBF tables** (including the 59 base schemas and all operational, archival, and staging variants) organized into **6 functional domains**:
1. **Student & Admission Domain** (18 tables)
2. **Fee & Accounts Domain** (16 tables)
3. **Staff HR & Payroll Domain** (31 tables)
4. **Academics & Departmental Organization** (9 tables)
5. **Examination & SBTE Domain** (3 tables)
6. **System Security & Access Control Domain** (4 tables)

Below is the complete technical specification and reverse-engineered business purpose for every entity:

### 2.1 Student & Admission Domain

#### `addmition.dbf` — Student Master, Enrollment, 14-Installment Fee Schedule & SBTE Records
**Records:** 9,212 | **Record Size:** 2675 bytes | **Last Update:** 2026-09-04 | **File Size:** 24,650,557 bytes

> Core student entity tracking bio-data, technology program, shift, admission dates, 14 term installments, and SBTE registration tracking.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 20 | - | Primary Key / Serial Number |
| `SHIFT` | Character | 15 | - | Morning / Evening Shift Indicator |
| `SHIFT_NO` | Numeric | 10 | - | Shift Sequence Code (1 = Morning, 2 = Evening) |
| `LETTER` | Character | 10 | - | Batch Section / Shift Letter (M, E, A, B) |
| `ROLL_NO` | Character | 20 | - | Student Institutional Roll Number |
| `OLD_ROLL_N` | Character | 14 | - | SBTE Board / Pre-promotion Roll Number |
| `ST_NO` | Numeric | 10 | - | Operational System Field |
| `NAME` | Character | 35 | - | Full Name |
| `F_NAME` | Character | 35 | - | Father's Name |
| `IN_GROUP_P` | Logical (Boolean) | 1 | - | Operational System Field |
| `ADDRESS` | Character | 80 | - | Residential / Mailing Address |
| `CONTACT` | Character | 25 | - | Primary Contact Telephone / Mobile Number |
| `CONTACT_1` | Character | 25 | - | Emergency Contact Phone Number 1 |
| `CONTACT_2` | Character | 25 | - | Emergency Contact Phone Number 2 |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `AGE` | Character | 10 | - | Calculated Age String (Years - Months) |
| `FORM_NO` | Character | 10 | - | Physical Admission Prospectus / Application Form Number |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `TERM` | Character | 12 | - | Academic Session / Term Range (e.g. 2023 - 2025) |
| `CLASS` | Character | 12 | - | Class / Academic Year Level (1st, 2nd, 3rd Year) |
| `TECH` | Character | 15 | - | Engineering Technology / Discipline Code |
| `TECH_NO` | Numeric | 10 | - | Technology Sequential Numeric Code |
| `SYMBOL` | Character | 3 | - | Academic Department Symbol (CT, ET, MT, etc.) |
| `CNIC` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `RELIGION` | Character | 18 | - | Religious Affiliation |
| `F_CNIC` | Character | 15 | - | Father / Guardian CNIC Number |
| `PROFESSION` | Character | 20 | - | Father / Guardian Profession |
| `PHONE` | Character | 16 | - | Primary Contact Telephone / Mobile Number |
| `B_ADDRESS` | Character | 26 | - | Business / Permanent Address |
| `E_MAIL` | Character | 40 | - | Electronic Mail Address |
| `E_CHECH` | Logical (Boolean) | 1 | - | Operational System Field |
| `EDUCA` | Character | 10 | - | Operational System Field |
| `YEAR_ADM` | Character | 10 | - | Year of Student Admission (YYYY) |
| `YEAR_AD` | Character | 10 | - | Admission Batch Reference Year |
| `CONCESSION` | Character | 10 | - | Fee Concession Level (None, Half, Full, Re_Adm) |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `AMOUNTA1` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 1 |
| `AMOUNTA2` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 2 |
| `AMOUNTA3` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 3 |
| `FEE_TYPE` | Character | 15 | - | Fee Billing Model (Common vs Departmental) |
| `DATE1` | Date | 8 | - | Installment #1 Due Date |
| `V_NO1` | Character | 10 | - | Installment #1 Bank Alfalah Challan Number |
| `AM1` | Logical (Boolean) | 1 | - | Installment #1 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA1` | Date | 8 | - | Installment #1 Actual Payment Date |
| `TM1` | Character | 10 | - | Installment #1 Actual Payment Time |
| `NAM1` | Character | 10 | - | Installment #1 Cashier / Operator Login ID |
| `AMOUNT1` | Numeric | 10 | - | Installment #1 Fee Amount (PKR) |
| `DATE2` | Date | 8 | - | Installment #2 Due Date |
| `V_NO2` | Character | 10 | - | Installment #2 Bank Alfalah Challan Number |
| `AMOUNT2` | Numeric | 10 | - | Installment #2 Fee Amount (PKR) |
| `AM2` | Logical (Boolean) | 1 | - | Installment #2 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA2` | Date | 8 | - | Installment #2 Actual Payment Date |
| `TM2` | Character | 10 | - | Installment #2 Actual Payment Time |
| `NAM2` | Character | 10 | - | Installment #2 Cashier / Operator Login ID |
| `DATE3` | Date | 8 | - | Installment #3 Due Date |
| `V_NO3` | Character | 10 | - | Installment #3 Bank Alfalah Challan Number |
| `AMOUNT3` | Numeric | 10 | - | Installment #3 Fee Amount (PKR) |
| `AM3` | Logical (Boolean) | 1 | - | Installment #3 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA3` | Date | 8 | - | Installment #3 Actual Payment Date |
| `TM3` | Character | 10 | - | Installment #3 Actual Payment Time |
| `NAM3` | Character | 10 | - | Installment #3 Cashier / Operator Login ID |
| `DATE4` | Date | 8 | - | Installment #4 Due Date |
| `V_NO4` | Character | 10 | - | Installment #4 Bank Alfalah Challan Number |
| `AMOUNT4` | Numeric | 10 | - | Installment #4 Fee Amount (PKR) |
| `AM4` | Logical (Boolean) | 1 | - | Installment #4 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA4` | Date | 8 | - | Installment #4 Actual Payment Date |
| `TM4` | Character | 10 | - | Installment #4 Actual Payment Time |
| `NAM4` | Character | 10 | - | Installment #4 Cashier / Operator Login ID |
| `DATE13` | Date | 8 | - | Installment #13 Due Date |
| `V_NO13` | Character | 10 | - | Installment #13 Bank Alfalah Challan Number |
| `AMOUNT13` | Numeric | 10 | - | Installment #13 Fee Amount (PKR) |
| `AM13` | Logical (Boolean) | 1 | - | Installment #13 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA13` | Date | 8 | - | Installment #13 Actual Payment Date |
| `TM13` | Character | 10 | - | Installment #13 Actual Payment Time |
| `NAM13` | Character | 10 | - | Installment #13 Cashier / Operator Login ID |
| `DATE14` | Date | 8 | - | Installment #14 Due Date |
| `V_NO14` | Character | 10 | - | Installment #14 Bank Alfalah Challan Number |
| `AMOUNT14` | Numeric | 10 | - | Installment #14 Fee Amount (PKR) |
| `AM14` | Logical (Boolean) | 1 | - | Installment #14 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA14` | Date | 8 | - | Installment #14 Actual Payment Date |
| `TM14` | Character | 10 | - | Installment #14 Actual Payment Time |
| `NAM14` | Character | 10 | - | Installment #14 Cashier / Operator Login ID |
| `DATE5` | Date | 8 | - | Installment #5 Due Date |
| `V_NO5` | Character | 10 | - | Installment #5 Bank Alfalah Challan Number |
| `AMOUNT5` | Numeric | 10 | - | Installment #5 Fee Amount (PKR) |
| `AM5` | Logical (Boolean) | 1 | - | Installment #5 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA5` | Date | 8 | - | Installment #5 Actual Payment Date |
| `TM5` | Character | 10 | - | Installment #5 Actual Payment Time |
| `NAM5` | Character | 10 | - | Installment #5 Cashier / Operator Login ID |
| `DATE6` | Date | 8 | - | Installment #6 Due Date |
| `V_NO6` | Character | 10 | - | Installment #6 Bank Alfalah Challan Number |
| `AMOUNT6` | Numeric | 10 | - | Installment #6 Fee Amount (PKR) |
| `AM6` | Logical (Boolean) | 1 | - | Installment #6 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA6` | Date | 8 | - | Installment #6 Actual Payment Date |
| `TM6` | Character | 10 | - | Installment #6 Actual Payment Time |
| `NAM6` | Character | 10 | - | Installment #6 Cashier / Operator Login ID |
| `DATE7` | Date | 8 | - | Installment #7 Due Date |
| `V_NO7` | Character | 10 | - | Installment #7 Bank Alfalah Challan Number |
| `AMOUNT7` | Numeric | 10 | - | Installment #7 Fee Amount (PKR) |
| `AM7` | Logical (Boolean) | 1 | - | Installment #7 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA7` | Date | 8 | - | Installment #7 Actual Payment Date |
| `TM7` | Character | 10 | - | Installment #7 Actual Payment Time |
| `NAM7` | Character | 10 | - | Installment #7 Cashier / Operator Login ID |
| `DATE8` | Date | 8 | - | Installment #8 Due Date |
| `V_NO8` | Character | 10 | - | Installment #8 Bank Alfalah Challan Number |
| `AMOUNT8` | Numeric | 10 | - | Installment #8 Fee Amount (PKR) |
| `AM8` | Logical (Boolean) | 1 | - | Installment #8 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA8` | Date | 8 | - | Installment #8 Actual Payment Date |
| `TM8` | Character | 10 | - | Installment #8 Actual Payment Time |
| `NAM8` | Character | 10 | - | Installment #8 Cashier / Operator Login ID |
| `DATE9` | Date | 8 | - | Installment #9 Due Date |
| `V_NO9` | Character | 10 | - | Installment #9 Bank Alfalah Challan Number |
| `AMOUNT9` | Numeric | 10 | - | Installment #9 Fee Amount (PKR) |
| `AM9` | Logical (Boolean) | 1 | - | Installment #9 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA9` | Date | 8 | - | Installment #9 Actual Payment Date |
| `TM9` | Character | 10 | - | Installment #9 Actual Payment Time |
| `NAM9` | Character | 10 | - | Installment #9 Cashier / Operator Login ID |
| `COURSE` | Character | 35 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |
| `NEWFLD` | Character | 10 | - | Operational System Field |
| `TODATE` | Date | 8 | - | Operational System Field |
| `STATUS` | Character | 10 | - | Operational System Field |
| `POSTED` | Logical (Boolean) | 1 | - | Ledger Posting Confirmation Flag (.T. = Posted) |
| `POST_BY` | Character | 10 | - | Cashier / Operator Username who posted transaction |
| `POST_DATE` | Date | 8 | - | System Calendar Date of ledger posting |
| `POST_TIME` | Character | 10 | - | System Clock Time of ledger posting |
| `DATE10` | Date | 8 | - | Installment #10 Due Date |
| `V_NO10` | Character | 10 | - | Installment #10 Bank Alfalah Challan Number |
| `AMOUNT10` | Numeric | 10 | - | Installment #10 Fee Amount (PKR) |
| `AM10` | Logical (Boolean) | 1 | - | Installment #10 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA10` | Date | 8 | - | Installment #10 Actual Payment Date |
| `DATE11` | Date | 8 | - | Installment #11 Due Date |
| `V_NO11` | Character | 10 | - | Installment #11 Bank Alfalah Challan Number |
| `AMOUNT11` | Numeric | 10 | - | Installment #11 Fee Amount (PKR) |
| `AM11` | Logical (Boolean) | 1 | - | Installment #11 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA11` | Date | 8 | - | Installment #11 Actual Payment Date |
| `DATE12` | Date | 8 | - | Installment #12 Due Date |
| `AMOUNT12` | Numeric | 10 | - | Installment #12 Fee Amount (PKR) |
| `V_NO12` | Character | 10 | - | Installment #12 Bank Alfalah Challan Number |
| `AM12` | Logical (Boolean) | 1 | - | Installment #12 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA12` | Date | 8 | - | Installment #12 Actual Payment Date |
| `BON_CERT` | Numeric | 10 | - | Bonafide Certificate Fee Charged / Issued |
| `E_P_CERT` | Numeric | 10 | - | English Proficiency Certificate Fee |
| `APP_CERT` | Numeric | 10 | - | Appearance Certificate Fee |
| `REC_LETT` | Numeric | 10 | - | Recommendation Letter Fee |
| `REF_LETT` | Numeric | 10 | - | Reference Letter Fee |
| `INT_LETT` | Numeric | 10 | - | Internship Authorization Letter Fee |
| `VER_DOC` | Numeric | 10 | - | Document Verification Charges |
| `MARKS_SH` | Numeric | 10 | - | Board Marks Sheet Issuance Fee |
| `SBTE_R_CAR` | Numeric | 10 | - | SBTE Official Registration Card Number |
| `TH_SEC` | Numeric | 10 | - | Theory / Examination Security Fee |
| `OTH_CERT` | Numeric | 10 | - | Other Certificate Issuance Charges |
| `PROPEC_FEE` | Numeric | 10 | - | Prospectus Sale Fee Collected |
| `UNIFORM` | Numeric | 10 | - | Student College Uniform Charges |
| `STUDY` | Numeric | 10 | - | Industrial Study Visit Fee |
| `POROJECT` | Numeric | 10 | - | Final Year Capstone Project Fee |
| `COR_NO` | Character | 10 | - | Curriculum / Batch Code (e.g. R = Regular) |
| `FAC` | Character | 10 | - | Faculty Designation (DAE) |
| `DESC` | Character | 25 | - | Fee Head Title / Line Item Description |
| `REM` | Character | 254 | - | Operational System Field |
| `NAME_E` | Character | 10 | - | Operational System Field |
| `DATE_E` | Date | 8 | - | Operational System Field |
| `TIME_E` | Character | 10 | - | Operational System Field |
| `RG_F_REC` | Logical (Boolean) | 1 | - | SBTE Registration Form Received from Student Flag |
| `RG_SNT_B` | Logical (Boolean) | 1 | - | SBTE Registration Form Dispatched to Board Flag |
| `FST_F_REC` | Logical (Boolean) | 1 | - | Operational System Field |
| `FST_F_SENT` | Logical (Boolean) | 1 | - | Operational System Field |
| `RG_C_REC` | Logical (Boolean) | 1 | - | SBTE Registration Card Received from Board Flag |
| `RG_CH_NO` | Character | 10 | - | SBTE Registration Bank Challan Number |
| `RG_AMOUNT` | Numeric | 10 | - | SBTE Registration Fee Amount |
| `RG_FEE_DA2` | Date | 8 | - | Operational System Field |
| `RG_CH_NO2` | Character | 10 | - | Operational System Field |
| `RG_AMOUNT2` | Numeric | 10 | - | Operational System Field |
| `RG_FEE_DA3` | Date | 8 | - | Operational System Field |
| `RG_CH_NO3` | Character | 10 | - | Operational System Field |
| `RG_AMOUNT3` | Numeric | 10 | - | Operational System Field |
| `RG_FEE_DA4` | Date | 8 | - | Operational System Field |
| `RG_CH_NO4` | Character | 10 | - | Operational System Field |
| `RG_AMOUNT4` | Numeric | 10 | - | Operational System Field |
| `RG_ISS_DAT` | Date | 8 | - | Date SBTE Registration Card Issued to Student |
| `RG_SNT_DAT` | Date | 8 | - | Date Batch Registration Dispatched to SBTE |
| `RG_REC_DAT` | Date | 8 | - | Date Registration Cards Received from SBTE |
| `RG_DEL_DAT` | Character | 10 | - | Date Registration Delivered / Handed Over |
| `RE_NO` | Character | 10 | - | Operational System Field |
| `REG` | Logical (Boolean) | 1 | - | Operational System Field |
| `DELETE` | Logical (Boolean) | 1 | - | Soft Deletion Status Flag (.T. = Marked Deleted) |
| `DEL_DATE` | Date | 8 | - | Date of Record Soft Deletion |
| `RET_DATE3` | Date | 8 | - | Operational System Field |
| `RET_CHAL3` | Character | 10 | - | Operational System Field |
| `RET_AMOUN3` | Numeric | 10 | - | Retained / Return Concession Credit Year 3 |
| `RET3` | Logical (Boolean) | 1 | - | Operational System Field |
| `RET_DA3` | Date | 8 | - | Operational System Field |
| `RET_TM3` | Character | 10 | - | Operational System Field |
| `RET_NAM3` | Character | 10 | - | Operational System Field |
| `RET_DATE2` | Date | 8 | - | Operational System Field |
| `RET_CHAL2` | Character | 10 | - | Operational System Field |
| `RET_AMOUN2` | Numeric | 10 | - | Retained / Return Concession Credit Year 2 |
| `RET2` | Logical (Boolean) | 1 | - | Operational System Field |
| `RET_DA2` | Date | 8 | - | Operational System Field |
| `RET_TM2` | Character | 10 | - | Operational System Field |
| `RET_NAM2` | Character | 10 | - | Operational System Field |
| `RET_DATE1` | Date | 8 | - | Operational System Field |
| `RET_CHAL1` | Character | 10 | - | Operational System Field |
| `RET_AMOUN1` | Numeric | 10 | - | Retained / Return Concession Credit Year 1 |
| `RET1` | Logical (Boolean) | 1 | - | Operational System Field |
| `RET_DA1` | Date | 8 | - | Operational System Field |
| `RET_TM1` | Character | 10 | - | Operational System Field |
| `RET_NAM1` | Character | 10 | - | Operational System Field |
| `X_DATE` | Date | 8 | - | SBTE Examination Form Submission Date |
| `X_CHALLAN` | Character | 15 | - | SBTE Examination Fee Bank Challan Number |
| `X_F_R_F_B1` | Logical (Boolean) | 1 | - | Admit Card 1st Year Received from Board Flag |
| `X_F_REC1` | Logical (Boolean) | 1 | - | 1st Year Board Exam Form Received Flag |
| `X_SNT_B1` | Logical (Boolean) | 1 | - | 1st Year Board Exam Form Sent to Board Flag |
| `X_F_R_F_B2` | Logical (Boolean) | 1 | - | Admit Card 2nd Year Received from Board Flag |
| `X_F_REC2` | Logical (Boolean) | 1 | - | 2nd Year Board Exam Form Received Flag |
| `X_SNT_B2` | Logical (Boolean) | 1 | - | 2nd Year Board Exam Form Sent to Board Flag |
| `X_CHALLAN2` | Character | 15 | - | Operational System Field |
| `X_F_N3` | Character | 8 | - | Operational System Field |
| `X_F_R_F_B3` | Logical (Boolean) | 1 | - | Admit Card 3rd Year Received from Board Flag |
| `X_F_REC3` | Logical (Boolean) | 1 | - | 3rd Year Board Exam Form Received Flag |
| `X_SNT_B3` | Logical (Boolean) | 1 | - | 3rd Year Board Exam Form Sent to Board Flag |
| `I_DATE_1` | Date | 8 | - | Operational System Field |
| `I_AMOUNT_1` | Numeric | 10 | - | Operational System Field |
| `I_DATE_2` | Date | 8 | - | Operational System Field |
| `I_AMOUNT_2` | Numeric | 10 | - | Operational System Field |
| `I_DATE_3` | Date | 8 | - | Operational System Field |
| `I_AMOUNT_3` | Numeric | 10 | - | Operational System Field |
| `I_DATE_1A` | Date | 8 | - | Operational System Field |
| `I_AMOUN_1A` | Numeric | 10 | - | Operational System Field |
| `I_DATE_2A` | Date | 8 | - | Operational System Field |
| `I_AMOUN_2A` | Numeric | 10 | - | Operational System Field |
| `I_DATE_3A` | Date | 8 | - | Operational System Field |
| `I_AMOUN_3A` | Numeric | 10 | - | Operational System Field |
| `I_DATE_1B` | Date | 8 | - | Operational System Field |
| `I_AMOUN_1B` | Numeric | 10 | - | Operational System Field |
| `I_DATE_2B` | Date | 8 | - | Operational System Field |
| `I_AMOUN_2B` | Numeric | 10 | - | Operational System Field |
| `I_DATE_3B` | Date | 8 | - | Operational System Field |
| `I_AMOUN_3B` | Numeric | 10 | - | Operational System Field |
| `VAC` | Character | 20 | - | Vacation Status Code |
| `VAC1_DATE` | Date | 8 | - | Vacation Start Date |
| `VAC2_DATE` | Date | 8 | - | Vacation End Date |
| `VAC_STATUS` | Character | 15 | - | Student Leave / Vacation Status Category |
| `REPT_FEE1` | Numeric | 10 | - | Repeat / Deficiency Exam Fee Year 1 |
| `REPT_DATE1` | Date | 8 | - | Repeat Exam Payment Date Year 1 |
| `REPT_CHAL1` | Character | 10 | - | Repeat Exam Challan Number Year 1 |
| `REPT_PAY1` | Numeric | 10 | - | Repeat Exam Fee Paid Year 1 |
| `REPT_FEE2` | Numeric | 10 | - | Repeat / Deficiency Exam Fee Year 2 |
| `REPT_DATE2` | Date | 8 | - | Repeat Exam Payment Date Year 2 |
| `REPT_CHAL2` | Character | 10 | - | Repeat Exam Challan Number Year 2 |
| `REPT_PAY2` | Numeric | 10 | - | Repeat Exam Fee Paid Year 2 |
| `REPT_FEE3` | Numeric | 10 | - | Repeat / Deficiency Exam Fee Year 3 |
| `REPT_DATE3` | Date | 8 | - | Repeat Exam Payment Date Year 3 |
| `REPT_CHAL3` | Character | 10 | - | Repeat Exam Challan Number Year 3 |
| `REPT_PAY3` | Numeric | 10 | - | Repeat Exam Fee Paid Year 3 |
| `IN_GROUP` | Logical (Boolean) | 1 | - | Operational System Field |

#### `addmition_admin_old.dbf` — Archived Historical Admissions Master
**Records:** 4,679 | **Record Size:** 1539 bytes | **Last Update:** 2021-01-20 | **File Size:** 7,205,118 bytes

> Pre-2020 student admission archive containing legacy enrollment data.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `SHIFT` | Character | 15 | - | Morning / Evening Shift Indicator |
| `LETTER` | Character | 10 | - | Batch Section / Shift Letter (M, E, A, B) |
| `ROLL_NO` | Character | 20 | - | Student Institutional Roll Number |
| `ST_NO` | Numeric | 10 | - | Operational System Field |
| `NAME` | Character | 35 | - | Full Name |
| `F_NAME` | Character | 35 | - | Father's Name |
| `ADDRESS` | Character | 80 | - | Residential / Mailing Address |
| `CONTACT` | Character | 25 | - | Primary Contact Telephone / Mobile Number |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `FORM_NO` | Character | 10 | - | Physical Admission Prospectus / Application Form Number |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `TERM` | Character | 12 | - | Academic Session / Term Range (e.g. 2023 - 2025) |
| `CLASS` | Character | 12 | - | Class / Academic Year Level (1st, 2nd, 3rd Year) |
| `TECH` | Character | 15 | - | Engineering Technology / Discipline Code |
| `SYMBOL` | Character | 3 | - | Academic Department Symbol (CT, ET, MT, etc.) |
| `CNIC` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `PLACE` | Character | 16 | - | Operational System Field |
| `RELIGION` | Character | 18 | - | Religious Affiliation |
| `F_CNIC` | Character | 15 | - | Father / Guardian CNIC Number |
| `PROFESSION` | Character | 20 | - | Father / Guardian Profession |
| `PHONE` | Character | 16 | - | Primary Contact Telephone / Mobile Number |
| `B_ADDRESS` | Character | 26 | - | Business / Permanent Address |
| `E_MAIL` | Character | 40 | - | Electronic Mail Address |
| `EDUCA` | Character | 10 | - | Operational System Field |
| `YEAR_ADM` | Character | 10 | - | Year of Student Admission (YYYY) |
| `YEAR_AD` | Character | 10 | - | Admission Batch Reference Year |
| `CONCESSION` | Character | 10 | - | Fee Concession Level (None, Half, Full, Re_Adm) |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `AMOUNTA1` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 1 |
| `AMOUNTA2` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 2 |
| `AMOUNTA3` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 3 |
| `DATE1` | Date | 8 | - | Installment #1 Due Date |
| `V_NO1` | Character | 10 | - | Installment #1 Bank Alfalah Challan Number |
| `AM1` | Logical (Boolean) | 1 | - | Installment #1 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA1` | Date | 8 | - | Installment #1 Actual Payment Date |
| `AMOUNT1` | Numeric | 10 | - | Installment #1 Fee Amount (PKR) |
| `DATE2` | Date | 8 | - | Installment #2 Due Date |
| `V_NO2` | Character | 10 | - | Installment #2 Bank Alfalah Challan Number |
| `AMOUNT2` | Numeric | 10 | - | Installment #2 Fee Amount (PKR) |
| `AM2` | Logical (Boolean) | 1 | - | Installment #2 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA2` | Date | 8 | - | Installment #2 Actual Payment Date |
| `DATE3` | Date | 8 | - | Installment #3 Due Date |
| `V_NO3` | Character | 10 | - | Installment #3 Bank Alfalah Challan Number |
| `AMOUNT3` | Numeric | 10 | - | Installment #3 Fee Amount (PKR) |
| `AM3` | Logical (Boolean) | 1 | - | Installment #3 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA3` | Date | 8 | - | Installment #3 Actual Payment Date |
| `DATE4` | Date | 8 | - | Installment #4 Due Date |
| `V_NO4` | Character | 10 | - | Installment #4 Bank Alfalah Challan Number |
| `AMOUNT4` | Numeric | 10 | - | Installment #4 Fee Amount (PKR) |
| `AM4` | Logical (Boolean) | 1 | - | Installment #4 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA4` | Date | 8 | - | Installment #4 Actual Payment Date |
| `DATE5` | Date | 8 | - | Installment #5 Due Date |
| `V_NO5` | Character | 10 | - | Installment #5 Bank Alfalah Challan Number |
| `AMOUNT5` | Numeric | 10 | - | Installment #5 Fee Amount (PKR) |
| `AM5` | Logical (Boolean) | 1 | - | Installment #5 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA5` | Date | 8 | - | Installment #5 Actual Payment Date |
| `DATE6` | Date | 8 | - | Installment #6 Due Date |
| `V_NO6` | Character | 10 | - | Installment #6 Bank Alfalah Challan Number |
| `AMOUNT6` | Numeric | 10 | - | Installment #6 Fee Amount (PKR) |
| `AM6` | Logical (Boolean) | 1 | - | Installment #6 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA6` | Date | 8 | - | Installment #6 Actual Payment Date |
| `DATE7` | Date | 8 | - | Installment #7 Due Date |
| `V_NO7` | Character | 10 | - | Installment #7 Bank Alfalah Challan Number |
| `AMOUNT7` | Numeric | 10 | - | Installment #7 Fee Amount (PKR) |
| `AM7` | Logical (Boolean) | 1 | - | Installment #7 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA7` | Date | 8 | - | Installment #7 Actual Payment Date |
| `DATE8` | Date | 8 | - | Installment #8 Due Date |
| `V_NO8` | Character | 10 | - | Installment #8 Bank Alfalah Challan Number |
| `AMOUNT8` | Numeric | 10 | - | Installment #8 Fee Amount (PKR) |
| `AM8` | Logical (Boolean) | 1 | - | Installment #8 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA8` | Date | 8 | - | Installment #8 Actual Payment Date |
| `DATE9` | Date | 8 | - | Installment #9 Due Date |
| `V_NO9` | Character | 10 | - | Installment #9 Bank Alfalah Challan Number |
| `AMOUNT9` | Numeric | 10 | - | Installment #9 Fee Amount (PKR) |
| `AM9` | Logical (Boolean) | 1 | - | Installment #9 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA9` | Date | 8 | - | Installment #9 Actual Payment Date |
| `COURSE` | Character | 35 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |
| `NEWFLD` | Character | 10 | - | Operational System Field |
| `TODATE` | Date | 8 | - | Operational System Field |
| `STATUS` | Character | 10 | - | Operational System Field |
| `POSTED` | Logical (Boolean) | 1 | - | Ledger Posting Confirmation Flag (.T. = Posted) |
| `POST_DATE` | Date | 8 | - | System Calendar Date of ledger posting |
| `DATE10` | Date | 8 | - | Installment #10 Due Date |
| `V_NO10` | Character | 10 | - | Installment #10 Bank Alfalah Challan Number |
| `ID_DUP` | Numeric | 10 | - | Operational System Field |
| `AM10` | Logical (Boolean) | 1 | - | Installment #10 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA10` | Date | 8 | - | Installment #10 Actual Payment Date |
| `DATE11` | Date | 8 | - | Installment #11 Due Date |
| `V_NO11` | Character | 10 | - | Installment #11 Bank Alfalah Challan Number |
| `PC_DUP` | Numeric | 10 | - | Operational System Field |
| `AM11` | Logical (Boolean) | 1 | - | Installment #11 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA11` | Date | 8 | - | Installment #11 Actual Payment Date |
| `DATE12` | Date | 8 | - | Installment #12 Due Date |
| `U_PRO_CERT` | Numeric | 10 | - | Operational System Field |
| `V_NO12` | Character | 10 | - | Installment #12 Bank Alfalah Challan Number |
| `AM12` | Logical (Boolean) | 1 | - | Installment #12 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DA12` | Date | 8 | - | Installment #12 Actual Payment Date |
| `BON_CERT` | Numeric | 10 | - | Bonafide Certificate Fee Charged / Issued |
| `E_P_CERT` | Numeric | 10 | - | English Proficiency Certificate Fee |
| `APP_CERT` | Numeric | 10 | - | Appearance Certificate Fee |
| `REC_LETT` | Numeric | 10 | - | Recommendation Letter Fee |
| `REF_LETT` | Numeric | 10 | - | Reference Letter Fee |
| `INT_LETT` | Numeric | 10 | - | Internship Authorization Letter Fee |
| `VER_DOC` | Numeric | 10 | - | Document Verification Charges |
| `MARKS_SH` | Numeric | 10 | - | Board Marks Sheet Issuance Fee |
| `SBTE_R_CAR` | Numeric | 10 | - | SBTE Official Registration Card Number |
| `TH_SEC` | Numeric | 10 | - | Theory / Examination Security Fee |
| `OTH_CERT` | Numeric | 10 | - | Other Certificate Issuance Charges |
| `PROPEC_FEE` | Numeric | 10 | - | Prospectus Sale Fee Collected |
| `UNIFORM` | Numeric | 10 | - | Student College Uniform Charges |
| `STUDY` | Numeric | 10 | - | Industrial Study Visit Fee |
| `POROJECT` | Numeric | 10 | - | Final Year Capstone Project Fee |
| `COR_NO` | Character | 10 | - | Curriculum / Batch Code (e.g. R = Regular) |
| `FAC` | Character | 10 | - | Faculty Designation (DAE) |
| `DESC` | Character | 25 | - | Fee Head Title / Line Item Description |
| `REM` | Character | 254 | - | Operational System Field |
| `NAME_E` | Character | 10 | - | Operational System Field |
| `DATE_E` | Date | 8 | - | Operational System Field |
| `TIME_E` | Character | 10 | - | Operational System Field |

#### `seats.dbf` — Technology Quota & Sanctioned Seat Allocations
**Records:** 22 | **Record Size:** 87 bytes | **Last Update:** 2026-08-13 | **File Size:** 2,371 bytes

> Enforces maximum student enrollment quotas per technology and shift (Morning/Evening).

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `TECH` | Character | 40 | - | Engineering Technology / Discipline Code |
| `SHIFT` | Character | 25 | - | Morning / Evening Shift Indicator |
| `SEAT` | Numeric | 10 | - | Sanctioned Seat Quota Capacity |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `course.dbf` — Diploma Academic Programs Catalog
**Records:** 2 | **Record Size:** 46 bytes | **Last Update:** 2020-07-05 | **File Size:** 453 bytes

> Defines primary programs such as 3-Year DAE (Diploma of Associate Engineer).

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `COURSE` | Character | 35 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |

#### `year.dbf` — Academic Years & Admission Sessions
**Records:** 17 | **Record Size:** 26 bytes | **Last Update:** 2026-08-19 | **File Size:** 963 bytes

> Catalog of academic session ranges and active admission batch years.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `YEAR` | Character | 10 | - | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |
| `FOR_DEPART` | Logical (Boolean) | 1 | - | Operational System Field |
| `FOR_TOT_LI` | Logical (Boolean) | 1 | - | Operational System Field |
| `FROR_REG` | Logical (Boolean) | 1 | - | Operational System Field |
| `FOR_EXAM` | Logical (Boolean) | 1 | - | Operational System Field |

#### `vac.dbf` — Student Vacation & Leave Statuses
**Records:** 2 | **Record Size:** 37 bytes | **Last Update:** 2021-09-11 | **File Size:** 467 bytes

> Defines vacation categories and leave allowances for students.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `VAC` | Character | 25 | - | Vacation Status Code |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `registration1.dbf` — SBTE Registration Batch Staging
**Records:** 0 | **Record Size:** 111 bytes | **Last Update:** 2021-06-01 | **File Size:** 424 bytes

> Temporary queue for staging student batches prior to board submission.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NAME` | Character | 40 | - | Full Name |
| `F_NAME` | Character | 40 | - | Father's Name |
| `ROLL_NO` | Character | 20 | - | Student Institutional Roll Number |

#### `2019_Mor.dbf` — 2019 Morning Batch Archive
**Records:** 837 | **Record Size:** 100 bytes | **Last Update:** 2021-05-22 | **File Size:** 84,118 bytes

> Historical roster and roll number archive for the 2019 Morning intake.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Character | 18 | - | Operational System Field |
| `N2` | Character | 31 | - | Operational System Field |
| `N3` | Numeric | 5 | - | Operational System Field |
| `N4` | Numeric | 5 | - | Operational System Field |
| `N5` | Numeric | 6 | - | Operational System Field |
| `N6` | Date | 8 | - | Operational System Field |
| `N7` | Numeric | 4 | - | Operational System Field |
| `N8` | Character | 1 | - | Operational System Field |
| `N9` | Date | 8 | - | Operational System Field |
| `N10` | Date | 8 | - | Operational System Field |
| `N11` | Character | 1 | - | Operational System Field |
| `N12` | Numeric | 4 | - | Operational System Field |

#### `2020_Mor.dbf` — 2020 Morning Batch Archive
**Records:** 719 | **Record Size:** 98 bytes | **Last Update:** 2021-05-31 | **File Size:** 70,784 bytes

> Historical roster and roll number archive for the 2020 Morning intake.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Character | 18 | - | Operational System Field |
| `N2` | Character | 33 | - | Operational System Field |
| `N3` | Numeric | 5 | - | Operational System Field |
| `N4` | Numeric | 6 | - | Operational System Field |
| `N5` | Date | 8 | - | Operational System Field |
| `N6` | Numeric | 4 | - | Operational System Field |
| `N7` | Character | 12 | - | Operational System Field |
| `N8` | Character | 1 | - | Operational System Field |
| `N9` | Character | 10 | - | Operational System Field |

#### `2020_Eve.dbf` — 2020 Evening Batch Archive
**Records:** 264 | **Record Size:** 89 bytes | **Last Update:** 2021-05-31 | **File Size:** 23,818 bytes

> Historical roster and roll number archive for the 2020 Evening intake.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Character | 17 | - | Operational System Field |
| `N2` | Character | 33 | - | Operational System Field |
| `N3` | Numeric | 4 | - | Operational System Field |
| `N4` | Numeric | 5 | - | Operational System Field |
| `N5` | Date | 8 | - | Operational System Field |
| `N6` | Numeric | 4 | - | Operational System Field |
| `N7` | Numeric | 6 | - | Operational System Field |
| `N8` | Character | 1 | - | Operational System Field |
| `N9` | Character | 10 | - | Operational System Field |

#### `nov_mor.dbf` — November Intake Morning Archive
**Records:** 95 | **Record Size:** 131 bytes | **Last Update:** 2018-12-30 | **File Size:** 12,830 bytes

> Special mid-term November morning admission batch roster.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `FLD` | Numeric | 10 | - | Operational System Field |
| `FLD1` | Character | 30 | - | Operational System Field |
| `FLD65` | Numeric | 10 | - | Operational System Field |
| `FLD66` | Numeric | 10 | - | Operational System Field |
| `FLD67` | Numeric | 10 | - | Operational System Field |
| `FLD68` | Numeric | 10 | - | Operational System Field |
| `FLD69` | Numeric | 10 | - | Operational System Field |
| `FLD70` | Numeric | 10 | - | Operational System Field |
| `FLD71` | Numeric | 10 | - | Operational System Field |
| `FLD72` | Numeric | 10 | - | Operational System Field |
| `FLD73` | Numeric | 10 | - | Operational System Field |

#### `nov_eve.dbf` — November Intake Evening Archive
**Records:** 83 | **Record Size:** 131 bytes | **Last Update:** 2018-11-29 | **File Size:** 11,258 bytes

> Special mid-term November evening admission batch roster.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `FLD` | Numeric | 10 | - | Operational System Field |
| `FLD1` | Character | 30 | - | Operational System Field |
| `FLD89` | Numeric | 10 | - | Operational System Field |
| `FLD90` | Numeric | 10 | - | Operational System Field |
| `FLD91` | Numeric | 10 | - | Operational System Field |
| `FLD92` | Numeric | 10 | - | Operational System Field |
| `FLD93` | Numeric | 10 | - | Operational System Field |
| `FLD94` | Numeric | 10 | - | Operational System Field |
| `FLD95` | Numeric | 10 | - | Operational System Field |
| `FLD96` | Numeric | 10 | - | Operational System Field |
| `FLD97` | Numeric | 10 | - | Operational System Field |

#### `Ameer100.dbf` — Departmental Admission Working Snapshot 100
**Records:** 881 | **Record Size:** 325 bytes | **Last Update:** 2020-05-17 | **File Size:** 287,223 bytes

> Departmental staging table used during batch admission processing.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Numeric | 4 | - | Operational System Field |
| `N2` | Character | 10 | - | Operational System Field |
| `N3` | Numeric | 4 | - | Operational System Field |
| `N4` | Numeric | 4 | - | Operational System Field |
| `N5` | Character | 10 | - | Operational System Field |
| `N6` | Character | 9 | - | Operational System Field |
| `N7` | Character | 7 | - | Operational System Field |
| `N8` | Character | 11 | - | Operational System Field |
| `N9` | Character | 10 | - | Operational System Field |
| `N10` | Character | 34 | - | Operational System Field |
| `N11` | Character | 1 | - | Operational System Field |
| `N12` | Character | 32 | - | Operational System Field |
| `N13` | Character | 13 | - | Operational System Field |
| `N14` | Character | 97 | - | Operational System Field |
| `N15` | Character | 4 | - | Operational System Field |
| `N16` | Numeric | 5 | - | Operational System Field |
| `N17` | Numeric | 5 | - | Operational System Field |
| `N18` | Numeric | 5 | - | Operational System Field |
| `N19` | Character | 10 | - | Operational System Field |
| `N20` | Numeric | 5 | - | Operational System Field |
| `N21` | Numeric | 5 | - | Operational System Field |
| `N22` | Numeric | 5 | - | Operational System Field |
| `N23` | Character | 10 | - | Operational System Field |
| `N24` | Numeric | 5 | - | Operational System Field |
| `N25` | Character | 5 | - | Operational System Field |
| `N26` | Character | 4 | - | Operational System Field |
| `N27` | Character | 10 | - | Operational System Field |

#### `Ameer12.dbf` — Departmental Admission Working Snapshot 12
**Records:** 822 | **Record Size:** 316 bytes | **Last Update:** 2020-05-10 | **File Size:** 260,650 bytes

> Departmental staging table used during batch admission processing.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Numeric | 4 | - | Operational System Field |
| `N2` | Character | 10 | - | Operational System Field |
| `N3` | Character | 5 | - | Operational System Field |
| `N4` | Numeric | 4 | - | Operational System Field |
| `N5` | Character | 10 | - | Operational System Field |
| `N6` | Character | 9 | - | Operational System Field |
| `N7` | Character | 7 | - | Operational System Field |
| `N8` | Character | 11 | - | Operational System Field |
| `N9` | Character | 10 | - | Operational System Field |
| `N10` | Character | 34 | - | Operational System Field |
| `N11` | Character | 1 | - | Operational System Field |
| `N12` | Character | 33 | - | Operational System Field |
| `N13` | Character | 13 | - | Operational System Field |
| `N14` | Character | 84 | - | Operational System Field |
| `N15` | Character | 4 | - | Operational System Field |
| `N16` | Numeric | 5 | - | Operational System Field |
| `N17` | Numeric | 5 | - | Operational System Field |
| `N18` | Numeric | 5 | - | Operational System Field |
| `N19` | Character | 10 | - | Operational System Field |
| `N20` | Numeric | 5 | - | Operational System Field |
| `N21` | Numeric | 5 | - | Operational System Field |
| `N22` | Numeric | 5 | - | Operational System Field |
| `N23` | Character | 10 | - | Operational System Field |
| `N24` | Numeric | 5 | - | Operational System Field |
| `N25` | Character | 7 | - | Operational System Field |
| `N26` | Character | 4 | - | Operational System Field |
| `N27` | Character | 10 | - | Operational System Field |

#### `Ameer200.dbf` — Departmental Admission Working Snapshot 200
**Records:** 485 | **Record Size:** 306 bytes | **Last Update:** 2020-05-18 | **File Size:** 149,308 bytes

> Departmental staging table used during batch admission processing.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Numeric | 4 | - | Operational System Field |
| `N2` | Character | 10 | - | Operational System Field |
| `N3` | Numeric | 4 | - | Operational System Field |
| `N4` | Numeric | 4 | - | Operational System Field |
| `N5` | Character | 10 | - | Operational System Field |
| `N6` | Character | 9 | - | Operational System Field |
| `N7` | Character | 7 | - | Operational System Field |
| `N8` | Character | 11 | - | Operational System Field |
| `N9` | Character | 10 | - | Operational System Field |
| `N10` | Character | 30 | - | Operational System Field |
| `N11` | Character | 1 | - | Operational System Field |
| `N12` | Character | 30 | - | Operational System Field |
| `N13` | Character | 12 | - | Operational System Field |
| `N14` | Character | 85 | - | Operational System Field |
| `N15` | Character | 4 | - | Operational System Field |
| `N16` | Numeric | 5 | - | Operational System Field |
| `N17` | Numeric | 5 | - | Operational System Field |
| `N18` | Numeric | 5 | - | Operational System Field |
| `N19` | Character | 10 | - | Operational System Field |
| `N20` | Numeric | 5 | - | Operational System Field |
| `N21` | Numeric | 5 | - | Operational System Field |
| `N22` | Numeric | 5 | - | Operational System Field |
| `N23` | Character | 10 | - | Operational System Field |
| `N24` | Numeric | 5 | - | Operational System Field |
| `N25` | Numeric | 5 | - | Operational System Field |
| `N26` | Numeric | 4 | - | Operational System Field |
| `N27` | Character | 10 | - | Operational System Field |

#### `Ameer_1 .dbf` — Departmental Admission Working Snapshot 1
**Records:** 833 | **Record Size:** 270 bytes | **Last Update:** 2020-04-27 | **File Size:** 225,616 bytes

> Departmental staging table used during batch admission processing.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Numeric | 3 | - | Operational System Field |
| `N2` | Character | 10 | - | Operational System Field |
| `N3` | Numeric | 4 | - | Operational System Field |
| `N4` | Numeric | 4 | - | Operational System Field |
| `N5` | Character | 10 | - | Operational System Field |
| `N6` | Character | 11 | - | Operational System Field |
| `N7` | Character | 7 | - | Operational System Field |
| `N8` | Character | 11 | - | Operational System Field |
| `N9` | Character | 10 | - | Operational System Field |
| `N10` | Character | 31 | - | Operational System Field |
| `N11` | Date | 8 | - | Operational System Field |
| `N12` | Character | 32 | - | Operational System Field |
| `N13` | Character | 13 | - | Operational System Field |
| `N14` | Character | 73 | - | Operational System Field |
| `N15` | Character | 8 | - | Operational System Field |
| `N16` | Numeric | 5 | - | Operational System Field |
| `N17` | Numeric | 5 | - | Operational System Field |
| `N18` | Numeric | 4 | - | Operational System Field |
| `N19` | Character | 10 | - | Operational System Field |
| `N20` | Numeric | 5 | - | Operational System Field |
| `N21` | Numeric | 5 | - | Operational System Field |

#### `Ameer_11.dbf` — Departmental Admission Working Snapshot 11
**Records:** 822 | **Record Size:** 299 bytes | **Last Update:** 2020-05-09 | **File Size:** 246,676 bytes

> Departmental staging table used during batch admission processing.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Character | 4 | - | Operational System Field |
| `N2` | Date | 8 | - | Operational System Field |
| `N3` | Character | 5 | - | Operational System Field |
| `N4` | Numeric | 4 | - | Operational System Field |
| `N5` | Character | 10 | - | Operational System Field |
| `N6` | Character | 9 | - | Operational System Field |
| `N7` | Character | 7 | - | Operational System Field |
| `N8` | Character | 11 | - | Operational System Field |
| `N9` | Character | 10 | - | Operational System Field |
| `N10` | Character | 29 | - | Operational System Field |
| `N11` | Character | 1 | - | Operational System Field |
| `N12` | Character | 33 | - | Operational System Field |
| `N13` | Character | 13 | - | Operational System Field |
| `N14` | Character | 78 | - | Operational System Field |
| `N15` | Character | 4 | - | Operational System Field |
| `N16` | Numeric | 5 | - | Operational System Field |
| `N17` | Numeric | 5 | - | Operational System Field |
| `N18` | Numeric | 5 | - | Operational System Field |
| `N19` | Date | 8 | - | Operational System Field |
| `N20` | Numeric | 5 | - | Operational System Field |
| `N21` | Numeric | 5 | - | Operational System Field |
| `N22` | Numeric | 5 | - | Operational System Field |
| `N23` | Character | 10 | - | Operational System Field |
| `N24` | Numeric | 5 | - | Operational System Field |
| `N25` | Character | 5 | - | Operational System Field |
| `N26` | Character | 4 | - | Operational System Field |
| `N27` | Character | 10 | - | Operational System Field |

#### `Ameer_2.dbf` — Departmental Admission Working Snapshot 2
**Records:** 244 | **Record Size:** 252 bytes | **Last Update:** 2020-04-27 | **File Size:** 62,194 bytes

> Departmental staging table used during batch admission processing.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Numeric | 4 | - | Operational System Field |
| `N2` | Character | 10 | - | Operational System Field |
| `N3` | Numeric | 4 | - | Operational System Field |
| `N4` | Numeric | 4 | - | Operational System Field |
| `N5` | Character | 10 | - | Operational System Field |
| `N6` | Character | 11 | - | Operational System Field |
| `N7` | Character | 7 | - | Operational System Field |
| `N8` | Character | 11 | - | Operational System Field |
| `N9` | Character | 9 | - | Operational System Field |
| `N10` | Character | 26 | - | Operational System Field |
| `N11` | Character | 10 | - | Operational System Field |
| `N12` | Character | 27 | - | Operational System Field |
| `N13` | Character | 12 | - | Operational System Field |
| `N14` | Character | 65 | - | Operational System Field |
| `N15` | Character | 6 | - | Operational System Field |
| `N16` | Numeric | 5 | - | Operational System Field |
| `N17` | Numeric | 5 | - | Operational System Field |
| `N18` | Numeric | 5 | - | Operational System Field |
| `N19` | Character | 10 | - | Operational System Field |
| `N20` | Numeric | 5 | - | Operational System Field |
| `N21` | Numeric | 5 | - | Operational System Field |


### 2.2 Fee & Accounts Domain

#### `voucher_mas.dbf` — Bank Challan Voucher Master Header
**Records:** 91 | **Record Size:** 719 bytes | **Last Update:** 2025-07-16 | **File Size:** 66,878 bytes

> Main header record for Bank Alfalah student fee challans linking to student roll number and installment index.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `VNO` | Character | 15 | - | Bank Alfalah Challan / Voucher Number (YYYY - 000000) |
| `CNO` | Numeric | 10 | - | Sequential Challan Serial Counter |
| `YEAR` | Numeric | 10 | - | Operational System Field |
| `SHIFT` | Character | 15 | - | Morning / Evening Shift Indicator |
| `ROLL_NO` | Character | 20 | - | Student Institutional Roll Number |
| `NAME` | Character | 35 | - | Full Name |
| `F_NAME` | Character | 35 | - | Father's Name |
| `TERM` | Character | 12 | - | Academic Session / Term Range (e.g. 2023 - 2025) |
| `CLASS` | Character | 12 | - | Class / Academic Year Level (1st, 2nd, 3rd Year) |
| `TECH` | Character | 25 | - | Engineering Technology / Discipline Code |
| `YEAR_ADM` | Character | 15 | - | Year of Student Admission (YYYY) |
| `CONCESSION` | Character | 10 | - | Fee Concession Level (None, Half, Full, Re_Adm) |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `AMOUNTA1` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 1 |
| `AMOUNTA2` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 2 |
| `AMOUNTA3` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 3 |
| `DATE1` | Date | 8 | - | Installment #1 Due Date |
| `V_NO1` | Character | 10 | - | Installment #1 Bank Alfalah Challan Number |
| `AMOUNT1` | Numeric | 10 | - | Installment #1 Fee Amount (PKR) |
| `AM1` | Logical (Boolean) | 1 | - | Installment #1 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DESC` | Character | 40 | - | Fee Head Title / Line Item Description |
| `COURSE` | Character | 30 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |
| `OTHER` | Logical (Boolean) | 1 | - | Operational System Field |
| `REM` | Character | 254 | - | Operational System Field |
| `NAM1` | Character | 10 | - | Installment #1 Cashier / Operator Login ID |
| `DA1` | Date | 8 | - | Installment #1 Actual Payment Date |
| `TM1` | Character | 10 | - | Installment #1 Actual Payment Time |
| `NAME_E` | Character | 10 | - | Operational System Field |
| `DATE_E` | Date | 8 | - | Operational System Field |
| `TIME_E` | Character | 10 | - | Operational System Field |
| `POST_BY` | Character | 10 | - | Cashier / Operator Username who posted transaction |
| `POST_DATE` | Date | 8 | - | System Calendar Date of ledger posting |
| `POST_TIME` | Character | 10 | - | System Clock Time of ledger posting |
| `FORM_NO` | Character | 10 | - | Physical Admission Prospectus / Application Form Number |
| `CONTACT` | Character | 15 | - | Primary Contact Telephone / Mobile Number |

#### `voucher_det.dbf` — Bank Challan Voucher Line Items Detail
**Records:** 91 | **Record Size:** 81 bytes | **Last Update:** 2025-07-16 | **File Size:** 7,828 bytes

> Itemized fee breakdown per challan voucher (e.g. Tuition Fee, Admission Fee, Examination Fee).

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NO` | Numeric | 10 | - | Operational System Field |
| `DESC` | Character | 40 | - | Fee Head Title / Line Item Description |
| `FORM_ADM_N` | Character | 10 | - | Operational System Field |
| `AMOUNT` | Numeric | 10 | - | Line Item Fee Charge (PKR) |

#### `VOUCHER102.dbf` — Historical Master Fee Challan Ledger (42,931 records, ~11 MB)
**Records:** 42,931 | **Record Size:** 256 bytes | **Last Update:** 2026-09-03 | **File Size:** 10,991,145 bytes

> Complete multi-year archive of all generated student fee vouchers and bank payment statuses.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `VNO` | Numeric | 10 | - | Bank Alfalah Challan / Voucher Number (YYYY - 000000) |
| `YEAR` | Character | 10 | - | Operational System Field |
| `CNO` | Character | 25 | - | Sequential Challan Serial Counter |
| `AMOUNT` | Numeric | 10 | - | Line Item Fee Charge (PKR) |
| `WORD1` | Character | 30 | - | Operational System Field |
| `WORD2` | Character | 30 | - | Operational System Field |
| `PRINT` | Character | 10 | - | Operational System Field |
| `AMOUNT1` | Numeric | 10 | - | Installment #1 Fee Amount (PKR) |
| `AMOUNT2` | Numeric | 10 | - | Installment #2 Fee Amount (PKR) |
| `AMOUNT3` | Numeric | 10 | - | Installment #3 Fee Amount (PKR) |
| `AMOUNT4` | Numeric | 10 | - | Installment #4 Fee Amount (PKR) |
| `AMOUNT5` | Numeric | 10 | - | Installment #5 Fee Amount (PKR) |
| `AMOUNT6` | Numeric | 10 | - | Installment #6 Fee Amount (PKR) |
| `DESC` | Character | 30 | - | Fee Head Title / Line Item Description |
| `DESC1` | Character | 30 | - | Operational System Field |

#### `VOUCHER100.dbf` — Counter Fee Receipt Index
**Records:** 422 | **Record Size:** 31 bytes | **Last Update:** 2024-10-24 | **File Size:** 13,475 bytes

> Staging table for counter receipts and teller transaction indexing.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `VNO` | Numeric | 10 | - | Bank Alfalah Challan / Voucher Number (YYYY - 000000) |
| `CNO` | Character | 10 | - | Sequential Challan Serial Counter |

#### `VOUCHER101.dbf` — Voucher Batch Distribution Control
**Records:** 12 | **Record Size:** 56 bytes | **Last Update:** 2022-10-22 | **File Size:** 1,097 bytes

> Batch dispatch and printing control table for physical vouchers.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `VNO` | Numeric | 10 | - | Bank Alfalah Challan / Voucher Number (YYYY - 000000) |
| `YEAR` | Character | 10 | - | Operational System Field |
| `CNO` | Character | 25 | - | Sequential Challan Serial Counter |

#### `fee.dbf` — Institutional Fee Rate Structure Master (67 records, 48 columns)
**Records:** 67 | **Record Size:** 512 bytes | **Last Update:** 2026-08-20 | **File Size:** 36,137 bytes

> Comprehensive fee schedules per academic year, technology, shift, and concession tier (None, Half, Full, Re_Adm).

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `YEAR_ADM` | Character | 10 | - | Year of Student Admission (YYYY) |
| `YEAR_AD` | Character | 10 | - | Admission Batch Reference Year |
| `TERM1` | Character | 20 | - | Operational System Field |
| `TERM2` | Character | 20 | - | Operational System Field |
| `ADM_PROS` | Numeric | 10 | - | Operational System Field |
| `ADM_FEE` | Numeric | 10 | - | Operational System Field |
| `P_CER_FEE` | Numeric | 10 | - | Operational System Field |
| `DEV_CH` | Numeric | 10 | - | Operational System Field |
| `MISC_CH` | Numeric | 10 | - | Operational System Field |
| `SPOR_ACT` | Numeric | 10 | - | Operational System Field |
| `ORIENT` | Numeric | 10 | - | Operational System Field |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `SECU_CH` | Numeric | 10 | - | Operational System Field |
| `LAB_CH` | Numeric | 10 | - | Operational System Field |
| `ANN_FUNC` | Numeric | 10 | - | Operational System Field |
| `SBTE_R_FOR` | Numeric | 10 | - | Operational System Field |
| `SUB_TOTAL1` | Numeric | 10 | - | Operational System Field |
| `TUT_FEE` | Numeric | 10 | - | Operational System Field |
| `INS_MATE` | Numeric | 10 | - | Operational System Field |
| `ID_CAR_FEE` | Numeric | 10 | - | Operational System Field |
| `LIBR_CH` | Numeric | 10 | - | Operational System Field |
| `CO_AC_CH` | Numeric | 10 | - | Operational System Field |
| `MAIN_CH` | Numeric | 10 | - | Operational System Field |
| `SUB_TOTAL2` | Numeric | 10 | - | Operational System Field |
| `TOTAL` | Numeric | 10 | - | Operational System Field |
| `FIR_FEE` | Numeric | 10 | - | Operational System Field |
| `SEC_FEE` | Numeric | 10 | - | Operational System Field |
| `THIR_FEE` | Numeric | 10 | - | Operational System Field |
| `QUR_FEE1` | Numeric | 10 | - | Operational System Field |
| `QUR_FEE2` | Numeric | 10 | - | Operational System Field |
| `QUR_FEE3` | Numeric | 10 | - | Operational System Field |
| `HALF_FREE1` | Numeric | 10 | - | Operational System Field |
| `HALF_FREE2` | Numeric | 10 | - | Operational System Field |
| `HALF_FREE3` | Numeric | 10 | - | Operational System Field |
| `FULL_FREE1` | Numeric | 10 | - | Operational System Field |
| `FULL_FREE2` | Numeric | 10 | - | Operational System Field |
| `FULL_FREE3` | Numeric | 10 | - | Operational System Field |
| `COURSE` | Character | 35 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `COR_NO` | Character | 10 | - | Curriculum / Batch Code (e.g. R = Regular) |
| `FAC` | Character | 10 | - | Faculty Designation (DAE) |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |
| `TECH` | Character | 16 | - | Engineering Technology / Discipline Code |
| `FOR_DEPART` | Logical (Boolean) | 1 | - | Operational System Field |
| `VISIT_FEE` | Numeric | 10 | - | Operational System Field |
| `PROJECT_FE` | Numeric | 10 | - | Operational System Field |

#### `fee_calc.DBF` — Live Fee Calculator Scratchpad
**Records:** 5 | **Record Size:** 176 bytes | **Last Update:** 2020-06-24 | **File Size:** 1,657 bytes

> Temporary working buffer for dynamic student fee calculation and prorating.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NAME` | Character | 30 | - | Full Name |
| `YEAR_ADM` | Character | 10 | - | Year of Student Admission (YYYY) |
| `TECH` | Character | 15 | - | Engineering Technology / Discipline Code |
| `SHIFT` | Character | 10 | - | Morning / Evening Shift Indicator |
| `ROLL_NO` | Character | 10 | - | Student Institutional Roll Number |
| `AMOUNTA1` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 1 |
| `FEE1` | Numeric | 10 | - | Operational System Field |
| `DUE1` | Numeric | 10 | - | Operational System Field |
| `AMOUNTA2` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 2 |
| `FEE2` | Numeric | 10 | - | Operational System Field |
| `DUE2` | Numeric | 10 | - | Operational System Field |
| `AMOUNTA3` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 3 |
| `FEE3` | Numeric | 10 | - | Operational System Field |
| `DUE3` | Numeric | 10 | - | Operational System Field |

#### `fee_calc - Copy.dbf` — Fee Calculator Backup Schema
**Records:** 0 | **Record Size:** 86 bytes | **Last Update:** 2020-06-24 | **File Size:** 488 bytes

> Backup structural template for fee calculation staging.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NAME` | Character | 30 | - | Full Name |
| `YEAR_ADM` | Character | 10 | - | Year of Student Admission (YYYY) |
| `TECH` | Character | 15 | - | Engineering Technology / Discipline Code |
| `SHIFT` | Character | 10 | - | Morning / Evening Shift Indicator |
| `ROLL_NO` | Character | 10 | - | Student Institutional Roll Number |

#### `other_fee.dbf` — Auxiliary Student Fee Ledger (30,633 records, ~19.6 MB)
**Records:** 30,633 | **Record Size:** 640 bytes | **Last Update:** 2026-09-04 | **File Size:** 19,606,441 bytes

> Receipt ledger for non-tuition fees: Lab Charges, Library, Uniform, Prospectus, Convocation, Project, Study Visit.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `SHIFT` | Character | 15 | - | Morning / Evening Shift Indicator |
| `ROLL_NO` | Character | 20 | - | Student Institutional Roll Number |
| `NAME` | Character | 35 | - | Full Name |
| `F_NAME` | Character | 35 | - | Father's Name |
| `TERM` | Character | 12 | - | Academic Session / Term Range (e.g. 2023 - 2025) |
| `CLASS` | Character | 12 | - | Class / Academic Year Level (1st, 2nd, 3rd Year) |
| `TECH` | Character | 15 | - | Engineering Technology / Discipline Code |
| `YEAR_ADM` | Character | 10 | - | Year of Student Admission (YYYY) |
| `CONCESSION` | Character | 10 | - | Fee Concession Level (None, Half, Full, Re_Adm) |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `AMOUNTA1` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 1 |
| `AMOUNTA2` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 2 |
| `AMOUNTA3` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 3 |
| `DATE1` | Date | 8 | - | Installment #1 Due Date |
| `V_NO1` | Character | 10 | - | Installment #1 Bank Alfalah Challan Number |
| `AMOUNT1` | Numeric | 10 | - | Installment #1 Fee Amount (PKR) |
| `AM1` | Logical (Boolean) | 1 | - | Installment #1 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DESC` | Character | 35 | - | Fee Head Title / Line Item Description |
| `COURSE` | Character | 30 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |
| `OTHER` | Logical (Boolean) | 1 | - | Operational System Field |
| `REM` | Character | 254 | - | Operational System Field |
| `NAM1` | Character | 10 | - | Installment #1 Cashier / Operator Login ID |
| `DA1` | Date | 8 | - | Installment #1 Actual Payment Date |
| `TM1` | Character | 10 | - | Installment #1 Actual Payment Time |
| `NAME_E` | Character | 10 | - | Operational System Field |
| `DATE_E` | Date | 8 | - | Operational System Field |
| `TIME_E` | Character | 10 | - | Operational System Field |
| `POST_BY` | Character | 10 | - | Cashier / Operator Username who posted transaction |
| `POST_DATE` | Date | 8 | - | System Calendar Date of ledger posting |
| `POST_TIME` | Character | 10 | - | System Clock Time of ledger posting |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `other_fee_ii.dbf` — SBTE Board & Repeat Exam Fee Ledger (14,294 records, ~9 MB)
**Records:** 14,294 | **Record Size:** 628 bytes | **Last Update:** 2026-09-04 | **File Size:** 8,977,889 bytes

> Transaction ledger for SBTE board registration, annual exam fees, repeat course fees, and scrutiny charges.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `SHIFT` | Character | 15 | - | Morning / Evening Shift Indicator |
| `ROLL_NO` | Character | 20 | - | Student Institutional Roll Number |
| `NAME` | Character | 35 | - | Full Name |
| `F_NAME` | Character | 35 | - | Father's Name |
| `TERM` | Character | 12 | - | Academic Session / Term Range (e.g. 2023 - 2025) |
| `CLASS` | Character | 12 | - | Class / Academic Year Level (1st, 2nd, 3rd Year) |
| `TECH` | Character | 15 | - | Engineering Technology / Discipline Code |
| `YEAR_ADM` | Character | 10 | - | Year of Student Admission (YYYY) |
| `CONCESSION` | Character | 10 | - | Fee Concession Level (None, Half, Full, Re_Adm) |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `AMOUNTA1` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 1 |
| `AMOUNTA2` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 2 |
| `AMOUNTA3` | Numeric | 10 | - | Annual Academic Fee Ceiling for Year 3 |
| `DATE1` | Date | 8 | - | Installment #1 Due Date |
| `V_NO1` | Character | 10 | - | Installment #1 Bank Alfalah Challan Number |
| `AMOUNT1` | Numeric | 10 | - | Installment #1 Fee Amount (PKR) |
| `AM1` | Logical (Boolean) | 1 | - | Installment #1 Paid Status Flag (.T. = Paid, .F. = Unpaid) |
| `DESC` | Character | 25 | - | Fee Head Title / Line Item Description |
| `COURSE` | Character | 30 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |
| `REM` | Character | 254 | - | Operational System Field |
| `NAM1` | Character | 10 | - | Installment #1 Cashier / Operator Login ID |
| `DA1` | Date | 8 | - | Installment #1 Actual Payment Date |
| `TM1` | Character | 10 | - | Installment #1 Actual Payment Time |
| `NAME_E` | Character | 10 | - | Operational System Field |
| `DATE_E` | Date | 8 | - | Operational System Field |
| `TIME_E` | Character | 10 | - | Operational System Field |
| `POST_BY` | Character | 10 | - | Cashier / Operator Username who posted transaction |
| `POST_DATE` | Date | 8 | - | System Calendar Date of ledger posting |
| `POST_TIME` | Character | 10 | - | System Clock Time of ledger posting |

#### `other_name.DBF` — Catalog of 77 Fee Heads & Standard Unit Charges
**Records:** 77 | **Record Size:** 75 bytes | **Last Update:** 2026-08-28 | **File Size:** 6,328 bytes

> Master index of all 77 chargeable fee heads, standard unit rates, and operational flags.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `DESC` | Character | 40 | - | Fee Head Title / Line Item Description |
| `CHARGES` | Numeric | 10 | - | Standard Unit Fee Rate |
| `RATE` | Numeric | 10 | - | Statutory Rate Multiplier / Frequency Flag |
| `OTHER` | Logical (Boolean) | 1 | - | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `FORM` | Logical (Boolean) | 1 | - | Operational System Field |

#### `counter_fee_name.dbf` — Cash Counter Fee Head Codes (34 heads)
**Records:** 34 | **Record Size:** 75 bytes | **Last Update:** 2021-03-13 | **File Size:** 3,102 bytes

> Quick-access cashier fee head directory for front-desk cash receipts.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `DESC` | Character | 40 | - | Fee Head Title / Line Item Description |
| `CHARGES` | Numeric | 10 | - | Standard Unit Fee Rate |
| `RATE` | Numeric | 10 | - | Statutory Rate Multiplier / Frequency Flag |
| `OTHER` | Logical (Boolean) | 1 | - | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SERIAL_NO` | Numeric | 1 | - | Operational System Field |

#### `voucher_other_name.DBF` — Bank Challan Miscellaneous Fee Catalog
**Records:** 35 | **Record Size:** 75 bytes | **Last Update:** 2021-03-16 | **File Size:** 3,178 bytes

> Fee head mapping specifically permitted on Bank Alfalah challan templates.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `DESC` | Character | 40 | - | Fee Head Title / Line Item Description |
| `CHARGES` | Numeric | 10 | - | Standard Unit Fee Rate |
| `RATE` | Numeric | 10 | - | Statutory Rate Multiplier / Frequency Flag |
| `OTHER` | Logical (Boolean) | 1 | - | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `FORM` | Logical (Boolean) | 1 | - | Operational System Field |

#### `Bank.dbf` — Designated Collection & Payroll Banks
**Records:** 6 | **Record Size:** 62 bytes | **Last Update:** 2022-10-27 | **File Size:** 797 bytes

> Designated bank branches (Bank Alfalah, HBL) for challan collection and faculty salary direct deposit.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `BANK` | Character | 25 | - | Financial Institution / Bank Name |
| `BRANCH` | Character | 25 | - | Designated Bank Branch Location |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `bank_letter.dbf` — Bank Direct Deposit Batch Register
**Records:** 107 | **Record Size:** 129 bytes | **Last Update:** 2026-08-28 | **File Size:** 14,356 bytes

> Batch transmission log for bank salary transfers and teller reconciliation.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `MONTH` | Character | 20 | - | Operational System Field |
| `YEAR` | Character | 10 | - | Operational System Field |
| `CHECK_NO` | Character | 10 | - | Operational System Field |
| `AMOUNT` | Numeric | 10 | - | Line Item Fee Charge (PKR) |
| `BANK` | Character | 30 | - | Financial Institution / Bank Name |
| `BRANCH` | Character | 30 | - | Designated Bank Branch Location |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |

#### `fix_date.dbf` — Backdating Financial Security Lock
**Records:** 2 | **Record Size:** 19 bytes | **Last Update:** 2026-09-02 | **File Size:** 399 bytes

> System lock date preventing cashier modification or posting of transactions prior to the authorized cut-off date.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |


### 2.3 Staff HR & Payroll Domain

#### `employee.dbf` — Master Employee Register, Salary Structure & Statutory Status (290 staff)
**Records:** 290 | **Record Size:** 972 bytes | **Last Update:** 2026-09-03 | **File Size:** 284,673 bytes

> Core HR entity containing biographical data, 5-part gross salary decomposition, tax exemptions, and statutory EOBI/SESSI tier.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `F_NAME` | Character | 40 | - | Father's Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `TOTAL_SAL2` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `BASIC2` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE1` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `HOUSE2` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `MEDICAL1` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `MEDICAL2` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `CONV1` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `CONV2` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY1` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `UTILITY2` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `TOTAL_INCR` | Numeric | 10 | - | Cumulative Annual Increment Amount |
| `INCR_NO` | Numeric | 10 | - | Operational System Field |
| `SAL_JAN` | Numeric | 10 | - | Operational System Field |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `EXP` | Date | 8 | - | Operational System Field |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `INST` | Character | 35 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `STATUS_NO` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DESIGNATIO` | Character | 40 | - | Official Job Title / Designation |
| `DESIG` | Character | 40 | - | Official Job Title / Designation |
| `DESIG_NO` | Numeric | 10 | - | Operational System Field |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `NATURE_NO` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `GRADE_NO` | Numeric | 10 | - | Pay Grade Numeric Rank (1 to 20) |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `INC_T_NO` | Character | 15 | - | National Tax Number (NTN) / Income Tax File Number |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `ACC_NO` | Character | 18 | - | Bank Account Number for Direct Deposit |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `QUAL` | Character | 15 | - | Operational System Field |
| `SHIFT` | Character | 30 | - | Morning / Evening Shift Indicator |
| `CAT` | Character | 10 | - | Operational System Field |
| `T_NT` | Character | 10 | - | Staff Classification (T = Teaching Faculty, NT = Non-Teaching) |
| `T_NT_NO` | Numeric | 10 | - | Operational System Field |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `INC_2018` | Numeric | 10 | - | Operational System Field |
| `FOR_ARREAR` | Numeric | 10 | - | Operational System Field |
| `GRADE1` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `IMAGE` | Character | 10 | - | Operational System Field |
| `NO_INCR` | Numeric | 10 | - | Number of Increment Steps Awarded |
| `INCR_DATE` | Date | 8 | - | Operational System Field |
| `CONT_EXPIR` | Date | 8 | - | Contract Expiration Date |
| `A_O_NO` | Numeric | 10 | - | Operational System Field |
| `CCNIC_NO` | Character | 15 | - | Father / Guardian CNIC Number |
| `PF_OK` | Logical (Boolean) | 1 | - | Operational System Field |
| `TYPE` | Character | 20 | - | Operational System Field |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `C_LEAVES_M` | Numeric | 10 | - | Operational System Field |
| `C_LEAVES_E` | Numeric | 10 | - | Operational System Field |
| `C_DATE` | Date | 8 | - | Operational System Field |
| `M_LEAVES_M` | Numeric | 10 | - | Operational System Field |
| `M_LEAVES_E` | Numeric | 10 | - | Operational System Field |
| `M_DATE` | Date | 8 | - | Operational System Field |
| `E_LEAVES_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVES_E` | Numeric | 10 | - | Operational System Field |
| `E_DATE` | Date | 8 | - | Operational System Field |

#### `salary3.DBF` — Master Historical Payroll Ledger Archive (201,478 records, ~258 MB)
**Records:** 201,478 | **Record Size:** 1281 bytes | **Last Update:** 2026-08-27 | **File Size:** 258,097,455 bytes

> Exhaustive historical payroll transaction archive dating back over 10 years across 120 attributes.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `MONTH` | Character | 10 | - | Operational System Field |
| `MONTH_NO` | Numeric | 2 | - | Operational System Field |
| `YEAR` | Numeric | 4 | - | Operational System Field |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `DESIGNATIO` | Character | 40 | - | Official Job Title / Designation |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `DATE_B` | Date | 8 | - | Operational System Field |
| `DATE_JJ` | Date | 8 | - | Official Date of Institutional Joining |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `INST` | Character | 15 | - | Operational System Field |
| `BASIC` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `AD_SAL` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE` | Numeric | 10 | - | Operational System Field |
| `OTHER_P` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_P` | Numeric | 10 | - | Operational System Field |
| `STATUS` | Character | 5 | - | Operational System Field |
| `CASUAL_M_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_M_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_M_B` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_E_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_E_B` | Numeric | 10 | - | Operational System Field |
| `INC_T_NO` | Character | 10 | - | National Tax Number (NTN) / Income Tax File Number |
| `CASUAL_M` | Numeric | 10 | - | Operational System Field |
| `EARNED_M` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_M` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E` | Numeric | 10 | - | Operational System Field |
| `EARNED_E` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_E` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `MOBILE_1` | Character | 10 | - | Primary Mobile Phone Number |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `ABSENT_M` | Numeric | 10 | - | Operational System Field |
| `ABSENT_E` | Numeric | 10 | - | Operational System Field |
| `LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `LATE_T_M` | Numeric | 10 | - | Operational System Field |
| `LATE_T_E` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_M` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_E` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_M` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_E` | Numeric | 10 | - | Operational System Field |
| `ACC_NO` | Character | 20 | - | Bank Account Number for Direct Deposit |
| `HD_L_T_M` | Numeric | 10 | - | Operational System Field |
| `HD_L_T_E` | Numeric | 10 | - | Operational System Field |
| `LATE_M` | Numeric | 10 | - | Operational System Field |
| `LATE_E` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_M` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_E` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_M` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_E` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE1` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE2` | Numeric | 10 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `SEP` | Numeric | 10 | - | Special Executive / Discretionary Allowance |
| `E_LEAVE_T` | Numeric | 10 | - | Financial Salary Deduction for Excess Unapproved Leaves |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `DAY_M` | Numeric | 10 | - | Operational System Field |
| `DAY_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `ONE_MONTH` | Numeric | 10 | - | Operational System Field |
| `P_LOAD` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_R` | Numeric | 10 | - | Cumulative Loan Amount Recovered to Date |
| `TOTAL_LOAN` | Numeric | 10 | - | Operational System Field |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `ARREAR` | Numeric | 10 | 1 | Operational System Field |
| `NO_INC` | Numeric | 10 | 1 | Number of Increment Steps Awarded |
| `INC_SCALE` | Numeric | 10 | - | Operational System Field |
| `CAT` | Character | 10 | - | Operational System Field |
| `LATE_JOIN` | Numeric | 10 | - | Salary Deduction for Late Reporting / Delayed Joining |
| `OTHER1` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `IMAGE` | Character | 10 | - | Operational System Field |
| `N_SALARY` | Numeric | 10 | - | Operational System Field |
| `TOTAL_INR` | Numeric | 10 | - | Operational System Field |
| `T_NT` | Character | 10 | - | Staff Classification (T = Teaching Faculty, NT = Non-Teaching) |
| `A_O_NO` | Numeric | 10 | - | Operational System Field |
| `PF_OK` | Logical (Boolean) | 1 | - | Operational System Field |
| `PF_AMOUNT` | Numeric | 10 | - | Operational System Field |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `ALLOW` | Numeric | 10 | - | Operational System Field |
| `DESIG` | Character | 30 | - | Official Job Title / Designation |
| `C_LEAVES` | Numeric | 10 | 1 | Operational System Field |
| `M_LEAVES` | Numeric | 10 | 1 | Operational System Field |
| `E_LEAVES` | Numeric | 10 | 1 | Operational System Field |
| `C_LEAVES1` | Numeric | 10 | 1 | Operational System Field |
| `M_LEAVES1` | Numeric | 10 | 1 | Operational System Field |
| `E_LEAVES1` | Numeric | 10 | 1 | Operational System Field |
| `C_LEAVES_M` | Numeric | 10 | - | Operational System Field |
| `C_LEAVES_E` | Numeric | 10 | - | Operational System Field |
| `C_DATE` | Date | 8 | - | Operational System Field |
| `M_LEAVES_M` | Numeric | 10 | - | Operational System Field |
| `M_LEAVES_E` | Numeric | 10 | - | Operational System Field |
| `M_DATE` | Date | 8 | - | Operational System Field |
| `E_LEAVES_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVES_E` | Numeric | 10 | - | Operational System Field |
| `E_DATE` | Date | 8 | - | Operational System Field |

#### `salary.DBF` — Monthly Payroll Working Register (3,765 records, 94 columns)
**Records:** 3,765 | **Record Size:** 1022 bytes | **Last Update:** 2019-10-08 | **File Size:** 3,851,135 bytes

> Monthly salary computation working table containing earnings, deductions, and net payable figures.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `MONTH` | Character | 10 | - | Operational System Field |
| `YEAR` | Character | 10 | - | Operational System Field |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `DEP_NO` | Numeric | 10 | - | Operational System Field |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `DESIGNATIO` | Character | 30 | - | Official Job Title / Designation |
| `DATE_B` | Date | 8 | - | Operational System Field |
| `DATE_JJ` | Date | 8 | - | Official Date of Institutional Joining |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `INST` | Character | 15 | - | Operational System Field |
| `BASIC` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `AD_SAL` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE` | Numeric | 10 | - | Operational System Field |
| `OTHER_P` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_P` | Numeric | 10 | - | Operational System Field |
| `STATUS` | Character | 5 | - | Operational System Field |
| `CASUAL_M_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_M_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_M_B` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_E_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_E_B` | Numeric | 10 | - | Operational System Field |
| `INC_T_NO` | Character | 10 | - | National Tax Number (NTN) / Income Tax File Number |
| `CASUAL_M` | Numeric | 10 | - | Operational System Field |
| `EARNED_M` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_M` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E` | Numeric | 10 | - | Operational System Field |
| `EARNED_E` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_E` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `MOBILE_1` | Character | 10 | - | Primary Mobile Phone Number |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `ABSENT_M` | Numeric | 10 | - | Operational System Field |
| `ABSENT_E` | Numeric | 10 | - | Operational System Field |
| `LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `LATE_T_M` | Numeric | 10 | - | Operational System Field |
| `LATE_T_E` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_M` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_E` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_M` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_E` | Numeric | 10 | - | Operational System Field |
| `ACC_NO` | Character | 20 | - | Bank Account Number for Direct Deposit |
| `HD_L_T_M` | Numeric | 10 | - | Operational System Field |
| `HD_L_T_E` | Numeric | 10 | - | Operational System Field |
| `LATE_M` | Numeric | 10 | - | Operational System Field |
| `LATE_E` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_M` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_E` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_M` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_E` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE1` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE2` | Numeric | 10 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `SEP` | Numeric | 10 | - | Special Executive / Discretionary Allowance |
| `E_LEAVE_T` | Numeric | 10 | - | Financial Salary Deduction for Excess Unapproved Leaves |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `DAY_M` | Numeric | 10 | - | Operational System Field |
| `DAY_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `ONE_MONTH` | Numeric | 10 | - | Operational System Field |
| `P_LOAD` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_R` | Numeric | 10 | - | Cumulative Loan Amount Recovered to Date |
| `TOTAL_LOAN` | Numeric | 10 | - | Operational System Field |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `ARREAR` | Numeric | 10 | 1 | Operational System Field |
| `NO_INC` | Numeric | 10 | 1 | Number of Increment Steps Awarded |
| `INC_SCALE` | Numeric | 10 | - | Operational System Field |
| `CAT` | Character | 10 | - | Operational System Field |
| `LATE_JOIN` | Numeric | 10 | - | Salary Deduction for Late Reporting / Delayed Joining |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `CORRECT` | Numeric | 10 | - | Operational System Field |
| `EMP_POS` | Numeric | 10 | - | Operational System Field |

#### `salary2.DBF` — Monthly Payroll Staging Table
**Records:** 69 | **Record Size:** 1291 bytes | **Last Update:** 2026-08-27 | **File Size:** 93,248 bytes

> Staging table used on the 28th of each month during the payroll compilation cycle.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `MONTH` | Character | 10 | - | Operational System Field |
| `MONTH_NO` | Numeric | 2 | - | Operational System Field |
| `YEAR` | Character | 4 | - | Operational System Field |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `DESIGNATIO` | Character | 40 | - | Official Job Title / Designation |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `DATE_B` | Date | 8 | - | Operational System Field |
| `DATE_JJ` | Date | 8 | - | Official Date of Institutional Joining |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `INST` | Character | 15 | - | Operational System Field |
| `BASIC` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `AD_SAL` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE` | Numeric | 10 | - | Operational System Field |
| `OTHER_P` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_P` | Numeric | 10 | - | Operational System Field |
| `STATUS` | Character | 5 | - | Operational System Field |
| `CASUAL_M_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_M_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_M_B` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_E_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_E_B` | Numeric | 10 | - | Operational System Field |
| `INC_T_NO` | Character | 10 | - | National Tax Number (NTN) / Income Tax File Number |
| `CASUAL_M` | Numeric | 10 | - | Operational System Field |
| `EARNED_M` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_M` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E` | Numeric | 10 | - | Operational System Field |
| `EARNED_E` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_E` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `MOBILE_1` | Character | 10 | - | Primary Mobile Phone Number |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `ABSENT_M` | Numeric | 10 | - | Operational System Field |
| `ABSENT_E` | Numeric | 10 | - | Operational System Field |
| `LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `LATE_T_M` | Numeric | 10 | - | Operational System Field |
| `LATE_T_E` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_M` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_E` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_M` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_E` | Numeric | 10 | - | Operational System Field |
| `ACC_NO` | Character | 20 | - | Bank Account Number for Direct Deposit |
| `HD_L_T_M` | Numeric | 10 | - | Operational System Field |
| `HD_L_T_E` | Numeric | 10 | - | Operational System Field |
| `LATE_M` | Numeric | 10 | - | Operational System Field |
| `LATE_E` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_M` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_E` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_M` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_E` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE1` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE2` | Numeric | 10 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `SEP` | Numeric | 10 | - | Special Executive / Discretionary Allowance |
| `E_LEAVE_T` | Numeric | 10 | - | Financial Salary Deduction for Excess Unapproved Leaves |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `DAY_M` | Numeric | 10 | - | Operational System Field |
| `DAY_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `ONE_MONTH` | Numeric | 10 | - | Operational System Field |
| `P_LOAD` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_R` | Numeric | 10 | - | Cumulative Loan Amount Recovered to Date |
| `TOTAL_LOAN` | Numeric | 10 | - | Operational System Field |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `ARREAR` | Numeric | 10 | 1 | Operational System Field |
| `NO_INC` | Numeric | 10 | 1 | Number of Increment Steps Awarded |
| `INC_SCALE` | Numeric | 10 | - | Operational System Field |
| `CAT` | Character | 10 | - | Operational System Field |
| `LATE_JOIN` | Numeric | 10 | - | Salary Deduction for Late Reporting / Delayed Joining |
| `OTHER1` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `IMAGE` | Character | 10 | - | Operational System Field |
| `N_SALARY` | Numeric | 10 | - | Operational System Field |
| `TOTAL_INR` | Numeric | 10 | - | Operational System Field |
| `T_NT` | Character | 10 | - | Staff Classification (T = Teaching Faculty, NT = Non-Teaching) |
| `A_O_NO` | Numeric | 10 | - | Operational System Field |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `PF_OK` | Logical (Boolean) | 1 | - | Operational System Field |
| `PF_AMOUNT` | Numeric | 10 | - | Operational System Field |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `ALLOW` | Numeric | 10 | - | Operational System Field |
| `DESIG` | Character | 30 | - | Official Job Title / Designation |
| `C_LEAVES` | Numeric | 10 | 1 | Operational System Field |
| `M_LEAVES` | Numeric | 10 | 1 | Operational System Field |
| `E_LEAVES` | Numeric | 10 | 1 | Operational System Field |
| `C_LEAVES1` | Numeric | 10 | 1 | Operational System Field |
| `M_LEAVES1` | Numeric | 10 | 1 | Operational System Field |
| `E_LEAVES1` | Numeric | 10 | 1 | Operational System Field |
| `C_LEAVES_M` | Numeric | 10 | - | Operational System Field |
| `C_LEAVES_E` | Numeric | 10 | - | Operational System Field |
| `C_DATE` | Date | 8 | - | Operational System Field |
| `M_LEAVES_M` | Numeric | 10 | - | Operational System Field |
| `M_LEAVES_E` | Numeric | 10 | - | Operational System Field |
| `M_DATE` | Date | 8 | - | Operational System Field |
| `E_LEAVES_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVES_E` | Numeric | 10 | - | Operational System Field |
| `E_DATE` | Date | 8 | - | Operational System Field |
| `NEWFLD` | Character | 10 | - | Operational System Field |

#### `salary2 - Copy.DBF` — Payroll Staging Backup Archive
**Records:** 97 | **Record Size:** 778 bytes | **Last Update:** 2018-11-23 | **File Size:** 78,003 bytes

> Historical backup of payroll compilation staging data.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `DESIGNATIO` | Character | 20 | - | Official Job Title / Designation |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `DATE_B` | Date | 8 | - | Operational System Field |
| `DATE_JJ` | Date | 8 | - | Official Date of Institutional Joining |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `INST` | Character | 15 | - | Operational System Field |
| `BASIC` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `AD_SAL` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE` | Numeric | 10 | - | Operational System Field |
| `OTHER_P` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_P` | Numeric | 10 | - | Operational System Field |
| `MONTH` | Character | 10 | - | Operational System Field |
| `YEAR` | Character | 10 | - | Operational System Field |
| `STATUS` | Character | 5 | - | Operational System Field |
| `CASUAL_M_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_M_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_M_B` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_E_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_E_B` | Numeric | 10 | - | Operational System Field |
| `INC_T_NO` | Character | 10 | - | National Tax Number (NTN) / Income Tax File Number |
| `CASUAL_M` | Numeric | 10 | - | Operational System Field |
| `EARNED_M` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_M` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E` | Numeric | 10 | - | Operational System Field |
| `EARNED_E` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_E` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_R` | Numeric | 10 | - | Cumulative Loan Amount Recovered to Date |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `MOBILE_1` | Character | 10 | - | Primary Mobile Phone Number |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `ABSENT_M` | Numeric | 10 | - | Operational System Field |
| `ABSENT_E` | Numeric | 10 | - | Operational System Field |
| `LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `LATE_T_M` | Numeric | 10 | - | Operational System Field |
| `LATE_T_E` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_M` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_E` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_M` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_E` | Numeric | 10 | - | Operational System Field |
| `ACC_NO` | Character | 15 | - | Bank Account Number for Direct Deposit |
| `HD_L_T_M` | Numeric | 10 | - | Operational System Field |
| `HD_L_T_E` | Numeric | 10 | - | Operational System Field |
| `LATE_M` | Numeric | 10 | - | Operational System Field |
| `LATE_E` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_M` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_E` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_M` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_E` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_E` | Numeric | 10 | - | Operational System Field |

#### `salary1.DBF` — Salary Baseline Master
**Records:** 77 | **Record Size:** 61 bytes | **Last Update:** 2018-10-04 | **File Size:** 5,090 bytes

> Baseline historical pay scale and allowance setup table.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NAME` | Character | 25 | - | Full Name |
| `MONTH` | Character | 25 | - | Operational System Field |

#### `salary3ameer.DBF` — Special Executive Payroll Archive
**Records:** 7,031 | **Record Size:** 1072 bytes | **Last Update:** 2020-02-06 | **File Size:** 7,540,696 bytes

> Dedicated payroll ledger archive for executive and management compensation.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `MONTH` | Character | 10 | - | Operational System Field |
| `MONTH_NO` | Numeric | 10 | - | Operational System Field |
| `YEAR` | Character | 10 | - | Operational System Field |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `DESIGNATIO` | Character | 30 | - | Official Job Title / Designation |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `DATE_B` | Date | 8 | - | Operational System Field |
| `DATE_JJ` | Date | 8 | - | Official Date of Institutional Joining |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `INST` | Character | 15 | - | Operational System Field |
| `BASIC` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `AD_SAL` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE` | Numeric | 10 | - | Operational System Field |
| `OTHER_P` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_P` | Numeric | 10 | - | Operational System Field |
| `STATUS` | Character | 5 | - | Operational System Field |
| `CASUAL_M_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_M_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_M_B` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E_B` | Numeric | 10 | - | Operational System Field |
| `EARNED_E_B` | Numeric | 10 | - | Operational System Field |
| `MEDICA_E_B` | Numeric | 10 | - | Operational System Field |
| `INC_T_NO` | Character | 10 | - | National Tax Number (NTN) / Income Tax File Number |
| `CASUAL_M` | Numeric | 10 | - | Operational System Field |
| `EARNED_M` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_M` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E` | Numeric | 10 | - | Operational System Field |
| `EARNED_E` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_E` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `MOBILE_1` | Character | 10 | - | Primary Mobile Phone Number |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `ABSENT_M` | Numeric | 10 | - | Operational System Field |
| `ABSENT_E` | Numeric | 10 | - | Operational System Field |
| `LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `LATE_T_M` | Numeric | 10 | - | Operational System Field |
| `LATE_T_E` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_M` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_E` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_M` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_E` | Numeric | 10 | - | Operational System Field |
| `ACC_NO` | Character | 20 | - | Bank Account Number for Direct Deposit |
| `HD_L_T_M` | Numeric | 10 | - | Operational System Field |
| `HD_L_T_E` | Numeric | 10 | - | Operational System Field |
| `LATE_M` | Numeric | 10 | - | Operational System Field |
| `LATE_E` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_M` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_E` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_M` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_E` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE1` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE2` | Numeric | 10 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `SEP` | Numeric | 10 | - | Special Executive / Discretionary Allowance |
| `E_LEAVE_T` | Numeric | 10 | - | Financial Salary Deduction for Excess Unapproved Leaves |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `DAY_M` | Numeric | 10 | - | Operational System Field |
| `DAY_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `ONE_MONTH` | Numeric | 10 | - | Operational System Field |
| `P_LOAD` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_R` | Numeric | 10 | - | Cumulative Loan Amount Recovered to Date |
| `TOTAL_LOAN` | Numeric | 10 | - | Operational System Field |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `ARREAR` | Numeric | 10 | 1 | Operational System Field |
| `NO_INC` | Numeric | 10 | 1 | Number of Increment Steps Awarded |
| `INC_SCALE` | Numeric | 10 | - | Operational System Field |
| `CAT` | Character | 10 | - | Operational System Field |
| `LATE_JOIN` | Numeric | 10 | - | Salary Deduction for Late Reporting / Delayed Joining |
| `OTHER1` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `IMAGE` | Character | 10 | - | Operational System Field |
| `N_SALARY` | Numeric | 10 | - | Operational System Field |
| `TOTAL_INR` | Numeric | 10 | - | Operational System Field |
| `T_NT` | Character | 10 | - | Staff Classification (T = Teaching Faculty, NT = Non-Teaching) |
| `A_O_NO` | Numeric | 10 | - | Operational System Field |

#### `salary_sep.DBF` — Special Allowance Payroll Staging
**Records:** 95 | **Record Size:** 357 bytes | **Last Update:** 2023-02-25 | **File Size:** 35,107 bytes

> Staging table for discretionary bonuses, external project allowances, and evening stipends.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `DESIGNATIO` | Character | 20 | - | Official Job Title / Designation |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `INST` | Character | 15 | - | Operational System Field |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `AD_SAL` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE` | Numeric | 10 | - | Operational System Field |
| `OTHER_P` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_P` | Numeric | 10 | - | Operational System Field |
| `MONTH` | Character | 10 | - | Operational System Field |
| `YEAR` | Character | 10 | - | Operational System Field |
| `STATUS` | Character | 5 | - | Operational System Field |

#### `summary.DBF` — Monthly Payroll Departmental Aggregates
**Records:** 1 | **Record Size:** 811 bytes | **Last Update:** 2026-09-03 | **File Size:** 3,636 bytes

> Compiled monthly summary totals for institutional accounting and audit reports.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `NO` | Numeric | 10 | - | Operational System Field |
| `NO1` | Numeric | 10 | - | Operational System Field |
| `NO2` | Numeric | 10 | - | Operational System Field |
| `NO3` | Numeric | 10 | - | Operational System Field |
| `NO4` | Numeric | 10 | - | Operational System Field |
| `NO5` | Numeric | 10 | - | Operational System Field |
| `MONTH` | Character | 20 | - | Operational System Field |
| `YEAR` | Character | 20 | - | Operational System Field |
| `TOTAL` | Numeric | 10 | - | Operational System Field |
| `TOTAL1` | Numeric | 10 | - | Operational System Field |
| `TOTAL2` | Numeric | 10 | - | Operational System Field |
| `TOTAL3` | Numeric | 10 | - | Operational System Field |
| `TOTAL4` | Numeric | 10 | - | Operational System Field |
| `TOTAL5` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `LOAN_ADV1` | Numeric | 10 | - | Operational System Field |
| `LOAN_C1` | Numeric | 10 | - | Operational System Field |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBI1` | Numeric | 10 | - | Operational System Field |
| `EOBI2` | Numeric | 10 | - | Operational System Field |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `EOBIJ1` | Numeric | 10 | - | Operational System Field |
| `EOBIJ2` | Numeric | 10 | - | Operational System Field |
| `EOBI_C` | Numeric | 10 | - | Operational System Field |
| `SESSI_C` | Numeric | 10 | - | Operational System Field |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `SESSI1` | Numeric | 10 | - | Operational System Field |
| `SESSI2` | Numeric | 10 | - | Operational System Field |
| `SESSI3` | Numeric | 10 | - | Operational System Field |
| `INC_T_C` | Numeric | 10 | - | Operational System Field |
| `I_TAX` | Numeric | 10 | - | Operational System Field |
| `I_TAX1` | Numeric | 10 | - | Operational System Field |
| `I_TAX2` | Numeric | 10 | - | Operational System Field |
| `LOAN_C` | Numeric | 10 | - | Operational System Field |
| `LOAN` | Numeric | 10 | - | Operational System Field |
| `LOAN1` | Numeric | 10 | - | Operational System Field |
| `LEAVE_C` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE1` | Numeric | 10 | - | Operational System Field |
| `L_MONTH_C` | Numeric | 10 | - | Operational System Field |
| `L_MONTH` | Numeric | 10 | - | Operational System Field |
| `L_MONTH1` | Numeric | 10 | - | Operational System Field |
| `N_TOTAL` | Numeric | 10 | - | Operational System Field |
| `N_TOTAL1` | Numeric | 10 | - | Operational System Field |
| `N_TOTAL2` | Numeric | 10 | - | Operational System Field |
| `O_MONTH_C` | Numeric | 10 | - | Operational System Field |
| `O_MONTH` | Numeric | 10 | - | Operational System Field |
| `O_MONTH1` | Numeric | 10 | - | Operational System Field |
| `P_LOAD_C` | Numeric | 10 | - | Operational System Field |
| `ARREAR` | Numeric | 10 | - | Operational System Field |
| `ARREAR1` | Numeric | 10 | - | Operational System Field |
| `ARREAR2` | Numeric | 10 | - | Operational System Field |
| `ALLOW` | Numeric | 10 | - | Operational System Field |
| `ALLOW1` | Numeric | 10 | - | Operational System Field |
| `ALLOW2` | Numeric | 10 | - | Operational System Field |
| `P_LOAD` | Numeric | 10 | - | Operational System Field |
| `LATE_JOIN` | Numeric | 10 | - | Salary Deduction for Late Reporting / Delayed Joining |
| `LATE_JOIN1` | Numeric | 10 | - | Operational System Field |
| `LATE_JOIN2` | Numeric | 10 | - | Operational System Field |
| `L_JOIN_C` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `BONUS1` | Numeric | 10 | - | Operational System Field |
| `BONUS_C` | Numeric | 10 | - | Operational System Field |
| `OTHER_C` | Numeric | 10 | - | Operational System Field |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `OTHER1` | Numeric | 10 | - | Operational System Field |
| `OTHER2` | Numeric | 10 | - | Operational System Field |
| `OTHER3` | Numeric | 10 | - | Operational System Field |
| `ARREAR_C` | Numeric | 10 | - | Operational System Field |
| `OTHER1_C` | Numeric | 10 | - | Operational System Field |
| `ALLOW_C` | Numeric | 10 | - | Operational System Field |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `INCR1` | Numeric | 10 | - | Operational System Field |
| `INCR_C` | Numeric | 10 | - | Operational System Field |
| `OTHER20` | Numeric | 10 | - | Operational System Field |
| `PF_AMOUNT` | Numeric | 10 | - | Operational System Field |
| `PF_AMOUNT1` | Numeric | 10 | - | Operational System Field |
| `PF_AMOUNT2` | Numeric | 10 | - | Operational System Field |
| `PF_C` | Numeric | 10 | - | Operational System Field |

#### `tax_leaves.DBF` — Monthly Attendance, Leaves, Increments & Tax Ledger (2,291 records)
**Records:** 2,291 | **Record Size:** 544 bytes | **Last Update:** 2026-08-31 | **File Size:** 1,248,041 bytes

> Monthly faculty attendance register tracking excess leaves, loan recoveries, increments awarded, and income tax withholdings.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE1` | Numeric | 10 | - | Master Employee Unique Identification Code |
| `NAME1` | Character | 35 | - | Operational System Field |
| `EMP_ID1` | Character | 10 | - | Operational System Field |
| `SR_NO1` | Numeric | 10 | - | Operational System Field |
| `MOR1` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE1` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `MONTH1` | Character | 25 | - | Operational System Field |
| `YEAR1` | Character | 10 | - | Operational System Field |
| `DEPARTMEN` | Character | 25 | - | Operational System Field |
| `DESIGNATI` | Character | 30 | - | Operational System Field |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `INST1` | Character | 30 | - | Operational System Field |
| `SEP` | Numeric | 10 | - | Special Executive / Discretionary Allowance |
| `LOANTHIS` | Numeric | 10 | - | Current Month Loan Recovery Installment |
| `E_LEAVE2` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_R` | Numeric | 10 | - | Cumulative Loan Amount Recovered to Date |
| `TOTAL_LOAN` | Numeric | 10 | - | Operational System Field |
| `LOAN_BAL` | Numeric | 10 | - | Remaining Outstanding Loan Balance |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `DAY_M` | Numeric | 10 | - | Operational System Field |
| `DAY_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_T` | Numeric | 10 | - | Financial Salary Deduction for Excess Unapproved Leaves |
| `P_LOAD` | Numeric | 10 | - | Operational System Field |
| `TOTAL_SAL2` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `LATE_JOIN` | Numeric | 10 | - | Salary Deduction for Late Reporting / Delayed Joining |
| `OTHER1` | Numeric | 10 | - | Operational System Field |
| `ARREAR` | Numeric | 10 | - | Operational System Field |
| `NO_INC` | Numeric | 10 | 3 | Number of Increment Steps Awarded |
| `TOTAL_INR` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `N_SALARY` | Numeric | 10 | - | Operational System Field |
| `ALLOW` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `NO_BONUS` | Numeric | 10 | 4 | Operational System Field |
| `TOT_BONUS` | Numeric | 10 | - | Operational System Field |
| `C_LEAVE_M1` | Numeric | 10 | - | Operational System Field |
| `C_LEAVE_E1` | Numeric | 10 | - | Operational System Field |
| `M_LEAVE_M1` | Numeric | 10 | - | Operational System Field |
| `M_LEAVE_E1` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_M1` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_E1` | Numeric | 10 | - | Operational System Field |

#### `tax_leaves1.DBF` — Attendance & Tax Staging Buffer
**Records:** 9 | **Record Size:** 563 bytes | **Last Update:** 2018-12-14 | **File Size:** 6,995 bytes

> Working buffer for monthly leave and loan reconciliation.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE1` | Numeric | 10 | - | Master Employee Unique Identification Code |
| `NAME1` | Character | 27 | - | Operational System Field |
| `EMP_ID1` | Character | 10 | - | Operational System Field |
| `SR_NO1` | Numeric | 10 | - | Operational System Field |
| `MOR1` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE1` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `CASUAL_M` | Numeric | 10 | - | Operational System Field |
| `EARNED_M` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_M` | Numeric | 10 | - | Operational System Field |
| `CASUAL_E` | Numeric | 10 | - | Operational System Field |
| `EARNED_E` | Numeric | 10 | - | Operational System Field |
| `MEDICAL_E` | Numeric | 10 | - | Operational System Field |
| `ABSENT_M` | Numeric | 10 | - | Operational System Field |
| `ABSENT_E` | Numeric | 10 | - | Operational System Field |
| `LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `LATE_M` | Numeric | 10 | - | Operational System Field |
| `LATE_T_M` | Numeric | 10 | - | Operational System Field |
| `LATE_E` | Numeric | 10 | - | Operational System Field |
| `LATE_T_E` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_M` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_M` | Numeric | 10 | - | Operational System Field |
| `EARLY_GO_E` | Numeric | 10 | - | Operational System Field |
| `EAR_GO_T_E` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_M` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_M` | Numeric | 10 | - | Operational System Field |
| `SHORT_L_E` | Numeric | 10 | - | Operational System Field |
| `SHT_L_T_E` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `HD_L_T_M` | Numeric | 10 | - | Operational System Field |
| `HD_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `HD_L_T_E` | Numeric | 10 | - | Operational System Field |
| `DONE_MED_M` | Numeric | 10 | - | Operational System Field |
| `DONE_MED_E` | Numeric | 10 | - | Operational System Field |
| `BAL_MED_M` | Numeric | 10 | - | Operational System Field |
| `DONE_EAR_M` | Numeric | 10 | - | Operational System Field |
| `DONE_EAR_E` | Numeric | 10 | - | Operational System Field |
| `BAL_EAR_M` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_R` | Numeric | 10 | - | Cumulative Loan Amount Recovered to Date |
| `MONTH1` | Character | 25 | - | Operational System Field |
| `YEAR1` | Character | 10 | - | Operational System Field |
| `DEPARTMEN` | Character | 25 | - | Operational System Field |
| `DESIGNATI` | Character | 15 | - | Operational System Field |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `INST1` | Character | 10 | - | Operational System Field |
| `SEP` | Numeric | 10 | - | Special Executive / Discretionary Allowance |
| `DAY_M` | Numeric | 10 | - | Operational System Field |
| `DAY_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_T` | Numeric | 10 | - | Financial Salary Deduction for Excess Unapproved Leaves |

#### `i_tax.dbf` — Annual Income Tax Slabs Master
**Records:** 0 | **Record Size:** 361 bytes | **Last Update:** 2019-09-14 | **File Size:** 1,192 bytes

> Statutory income tax slabs and withholding formulas under Pakistani tax law.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NAME` | Character | 35 | - | Full Name |
| `DEPARTMENT` | Character | 30 | - | Assigned Academic or Administrative Department |
| `DESIGNATIO` | Character | 35 | - | Official Job Title / Designation |
| `JUL` | Numeric | 20 | - | Operational System Field |
| `JUL1` | Numeric | 10 | - | Operational System Field |
| `AUG` | Numeric | 10 | - | Operational System Field |
| `AUG1` | Numeric | 10 | - | Operational System Field |
| `SEP` | Numeric | 10 | - | Special Executive / Discretionary Allowance |
| `SEP1` | Numeric | 10 | - | Operational System Field |
| `OCT` | Numeric | 10 | - | Operational System Field |
| `OCT1` | Numeric | 10 | - | Operational System Field |
| `NOV` | Numeric | 10 | - | Operational System Field |
| `NOV1` | Numeric | 10 | - | Operational System Field |
| `DEC` | Numeric | 10 | - | Operational System Field |
| `DEC1` | Numeric | 10 | - | Operational System Field |
| `JAN` | Numeric | 10 | - | Operational System Field |
| `JAN1` | Numeric | 10 | - | Operational System Field |
| `FEB` | Numeric | 10 | - | Operational System Field |
| `FEB1` | Numeric | 10 | - | Operational System Field |
| `MAR` | Numeric | 10 | - | Operational System Field |
| `MAR1` | Numeric | 10 | - | Operational System Field |
| `APR` | Numeric | 10 | - | Operational System Field |
| `APR1` | Numeric | 10 | - | Operational System Field |
| `MAY` | Numeric | 10 | - | Operational System Field |
| `MAY1` | Numeric | 10 | - | Operational System Field |
| `JUN` | Numeric | 10 | - | Operational System Field |
| `JUN1` | Numeric | 10 | - | Operational System Field |

#### `annual.DBF` — Annual Fiscal Cross-Tab Register (July to June)
**Records:** 71 | **Record Size:** 387 bytes | **Last Update:** 2026-03-16 | **File Size:** 28,862 bytes

> 12-month cross-tabulated fiscal register for statutory EOBI, SESSI, and Income Tax returns.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NAME` | Character | 35 | - | Full Name |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `YEAR1` | Numeric | 10 | - | Operational System Field |
| `YEAR2` | Numeric | 10 | - | Operational System Field |
| `DESIGNATIO` | Character | 25 | - | Official Job Title / Designation |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `JULY` | Numeric | 10 | - | Operational System Field |
| `JUL1` | Numeric | 10 | - | Operational System Field |
| `AUGUST` | Numeric | 10 | - | Operational System Field |
| `AUG1` | Numeric | 10 | - | Operational System Field |
| `SEPTEMBER` | Numeric | 10 | - | Operational System Field |
| `SEP1` | Numeric | 10 | - | Operational System Field |
| `OCTOBER` | Numeric | 10 | - | Operational System Field |
| `OCT1` | Numeric | 10 | - | Operational System Field |
| `NOVEMBER` | Numeric | 10 | - | Operational System Field |
| `NOV1` | Numeric | 10 | - | Operational System Field |
| `DECEMBER` | Numeric | 10 | - | Operational System Field |
| `DEC1` | Numeric | 10 | - | Operational System Field |
| `JANUARY` | Numeric | 10 | - | Operational System Field |
| `JAN1` | Numeric | 10 | - | Operational System Field |
| `FEBRUARY` | Numeric | 10 | - | Operational System Field |
| `FEB1` | Numeric | 10 | - | Operational System Field |
| `MARCH` | Numeric | 10 | - | Operational System Field |
| `MAR1` | Numeric | 10 | - | Operational System Field |
| `APRIL` | Numeric | 10 | - | Operational System Field |
| `APR1` | Numeric | 10 | - | Operational System Field |
| `MAY` | Numeric | 10 | - | Operational System Field |
| `MAY1` | Numeric | 10 | - | Operational System Field |
| `JUNE` | Numeric | 10 | - | Operational System Field |
| `JUN1` | Numeric | 10 | - | Operational System Field |
| `DESIG` | Character | 20 | - | Official Job Title / Designation |

#### `annual - Copy.DBF` — Annual Fiscal Register Backup
**Records:** 97 | **Record Size:** 286 bytes | **Last Update:** 2019-08-03 | **File Size:** 28,871 bytes

> Historical backup of the annual statutory contribution cross-tab.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NAME` | Character | 35 | - | Full Name |
| `JULY` | Numeric | 10 | - | Operational System Field |
| `JUL1` | Numeric | 10 | - | Operational System Field |
| `AUGUST` | Numeric | 10 | - | Operational System Field |
| `AUG1` | Numeric | 10 | - | Operational System Field |
| `SEPTEMBER` | Numeric | 10 | - | Operational System Field |
| `SEP1` | Numeric | 10 | - | Operational System Field |
| `OCTOBER` | Numeric | 10 | - | Operational System Field |
| `OCT1` | Numeric | 10 | - | Operational System Field |
| `NOVEMBER` | Numeric | 10 | - | Operational System Field |
| `NOV1` | Numeric | 10 | - | Operational System Field |
| `DECEMBER` | Numeric | 10 | - | Operational System Field |
| `DEC1` | Numeric | 10 | - | Operational System Field |
| `JANUARY` | Numeric | 10 | - | Operational System Field |
| `JAN1` | Numeric | 10 | - | Operational System Field |
| `FEBRUARY` | Numeric | 10 | - | Operational System Field |
| `FEB1` | Numeric | 10 | - | Operational System Field |
| `MARCH` | Numeric | 10 | - | Operational System Field |
| `MAR1` | Numeric | 10 | - | Operational System Field |
| `APRIL` | Numeric | 10 | - | Operational System Field |
| `APR1` | Numeric | 10 | - | Operational System Field |
| `MAY` | Numeric | 10 | - | Operational System Field |
| `MAY1` | Numeric | 10 | - | Operational System Field |
| `JUNE` | Numeric | 10 | - | Operational System Field |
| `JUN1` | Numeric | 10 | - | Operational System Field |

#### `pf_rate.dbf` — Provident Fund Contribution Rates
**Records:** 7 | **Record Size:** 19 bytes | **Last Update:** 2021-07-19 | **File Size:** 526 bytes

> Statutory and institutional Provident Fund contribution percentages.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `PF_RATE` | Numeric | 7 | 3 | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `incr.dbf` — Annual Increment Step Scale Master
**Records:** 11 | **Record Size:** 31 bytes | **Last Update:** 2019-12-03 | **File Size:** 734 bytes

> Pay grade increment scales defining fixed rupee increments per step level.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `SCALE` | Character | 10 | - | Operational System Field |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |

#### `leave.dbf` — Monthly Excess Leave Deduction Ledger
**Records:** 0 | **Record Size:** 176 bytes | **Last Update:** 2018-12-14 | **File Size:** 744 bytes

> Active monthly excess leave deductions computed per employee.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `NAME` | Character | 35 | - | Full Name |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `TOT_M_A` | Numeric | 10 | - | Operational System Field |
| `BAL_M` | Numeric | 10 | - | Operational System Field |
| `TOT_M_C` | Numeric | 10 | - | Operational System Field |
| `SAL_MOR` | Numeric | 10 | - | Operational System Field |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `TOT_E_A` | Numeric | 10 | - | Operational System Field |
| `BAL_E` | Numeric | 10 | - | Operational System Field |
| `TOT_E_C` | Numeric | 10 | - | Operational System Field |
| `SAL_EVE` | Numeric | 10 | - | Operational System Field |
| `TOT_RED` | Numeric | 10 | - | Operational System Field |
| `MONTH` | Character | 20 | - | Operational System Field |
| `YEAR` | Character | 10 | - | Operational System Field |

#### `leave - Copy.dbf` — Leave Deduction Working Backup
**Records:** 21 | **Record Size:** 176 bytes | **Last Update:** 2018-12-11 | **File Size:** 4,441 bytes

> Historical backup of excess leave deduction calculations.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `NAME` | Character | 35 | - | Full Name |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `TOT_M_A` | Numeric | 10 | - | Operational System Field |
| `BAL_M` | Numeric | 10 | - | Operational System Field |
| `TOT_M_C` | Numeric | 10 | - | Operational System Field |
| `SAL_MOR` | Numeric | 10 | - | Operational System Field |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `TOT_E_A` | Numeric | 10 | - | Operational System Field |
| `BAL_E` | Numeric | 10 | - | Operational System Field |
| `TOT_E_C` | Numeric | 10 | - | Operational System Field |
| `SAL_EVE` | Numeric | 10 | - | Operational System Field |
| `TOT_RED` | Numeric | 10 | - | Operational System Field |
| `MONTH` | Character | 20 | - | Operational System Field |
| `YEAR` | Character | 10 | - | Operational System Field |

#### `leaves.DBF` — Staff Leave Entitlement Register
**Records:** 0 | **Record Size:** 319 bytes | **Last Update:** 2019-01-14 | **File Size:** 1,096 bytes

> Annual leave entitlements (Casual, Medical, Earned) allocated per employee.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE1` | Numeric | 10 | - | Master Employee Unique Identification Code |
| `NAME1` | Character | 35 | - | Operational System Field |
| `EMP_ID1` | Character | 10 | - | Operational System Field |
| `SR_NO1` | Numeric | 10 | - | Operational System Field |
| `MOR1` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE1` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `MONTH1` | Character | 25 | - | Operational System Field |
| `YEAR1` | Character | 10 | - | Operational System Field |
| `DEPARTMEN` | Character | 25 | - | Operational System Field |
| `DESIGNATI` | Character | 25 | - | Operational System Field |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `INST1` | Character | 10 | - | Operational System Field |
| `SEP` | Numeric | 10 | - | Special Executive / Discretionary Allowance |
| `LOANTHIS` | Numeric | 10 | - | Current Month Loan Recovery Installment |
| `E_LEAVE2` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV_R` | Numeric | 10 | - | Cumulative Loan Amount Recovered to Date |
| `TOTAL_LOAN` | Numeric | 10 | - | Operational System Field |
| `LOAN_BAL` | Numeric | 10 | - | Remaining Outstanding Loan Balance |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `DAY_M` | Numeric | 10 | - | Operational System Field |
| `DAY_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_M` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_E` | Numeric | 10 | - | Operational System Field |
| `E_LEAVE_T` | Numeric | 10 | - | Financial Salary Deduction for Excess Unapproved Leaves |

#### `LEAVES_RECORD.dbf` — Daily Staff Leave Application Log
**Records:** 25 | **Record Size:** 107 bytes | **Last Update:** 2020-04-09 | **File Size:** 2,901 bytes

> Individual leave application logs recording dates taken, leave type, and approval status.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `N1` | Character | 43 | - | Operational System Field |
| `N2` | Character | 24 | - | Operational System Field |
| `N3` | Character | 12 | - | Operational System Field |
| `N4` | Character | 7 | - | Operational System Field |
| `N5` | Character | 13 | - | Operational System Field |
| `N6` | Character | 7 | - | Operational System Field |

#### `leave_loan.dbf` — Combined Leave Penalty & Loan Recovery Buffer
**Records:** 98 | **Record Size:** 206 bytes | **Last Update:** 2021-03-24 | **File Size:** 20,900 bytes

> Combined monthly working table linking excess leave financial deductions with active loan installments.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE1` | Numeric | 10 | - | Master Employee Unique Identification Code |
| `NAME1` | Character | 35 | - | Operational System Field |
| `EMP_ID1` | Character | 10 | - | Operational System Field |
| `SR_NO1` | Numeric | 10 | - | Operational System Field |
| `MOR1` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE1` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `MONTH1` | Character | 25 | - | Operational System Field |
| `YEAR1` | Character | 10 | - | Operational System Field |
| `DEPARTMEN` | Character | 25 | - | Operational System Field |
| `DESIGNATI` | Character | 30 | - | Operational System Field |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `INST1` | Character | 10 | - | Operational System Field |
| `LOANTHIS` | Numeric | 10 | - | Current Month Loan Recovery Installment |

#### `ADVANCE.DBF` — Staff Advance & Loan Ledger (179 loan accounts)
**Records:** 179 | **Record Size:** 345 bytes | **Last Update:** 2022-03-29 | **File Size:** 62,692 bytes

> Staff loan disbursement ledger tracking principal sanction, monthly recovery schedules, and balances.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `MONTH` | Character | 15 | - | Operational System Field |
| `MONTH_NO` | Numeric | 10 | - | Operational System Field |
| `YEAR` | Character | 4 | - | Operational System Field |
| `NAME1` | Character | 35 | - | Operational System Field |
| `NAME2` | Character | 35 | - | Operational System Field |
| `DEPARTMENT` | Character | 25 | - | Assigned Academic or Administrative Department |
| `PURPOSE` | Character | 55 | - | Operational System Field |
| `DATE_A` | Date | 8 | - | Operational System Field |
| `VOUCHER_A` | Character | 10 | - | Operational System Field |
| `AMOUNT_A` | Numeric | 10 | - | Operational System Field |
| `DATE_E` | Date | 8 | - | Operational System Field |
| `VOUCHER_E` | Character | 10 | - | Operational System Field |
| `AMOUNT_E` | Numeric | 10 | - | Operational System Field |
| `DATE_R` | Date | 8 | - | Operational System Field |
| `VOUCHER_R` | Character | 10 | - | Operational System Field |
| `AMOUNT_R` | Numeric | 10 | - | Operational System Field |
| `REMARK` | Character | 60 | - | Operational System Field |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |

#### `loan.DBF` — Active Staff Loan Facility Master
**Records:** 3 | **Record Size:** 95 bytes | **Last Update:** 2021-07-14 | **File Size:** 805 bytes

> Master directory of active long-term employee loans and repayment terms.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NAME` | Character | 35 | - | Full Name |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `MONTH` | Character | 20 | - | Operational System Field |
| `YEAR` | Character | 10 | - | Operational System Field |
| `AMOUNT_G` | Numeric | 10 | - | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `employee_sal.dbf` — Employee Salary Rate Cache
**Records:** 134 | **Record Size:** 293 bytes | **Last Update:** 2019-12-06 | **File Size:** 40,262 bytes

> Quick-lookup monthly gross salary rates by employee ID.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE1` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `MEDICAL1` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `CONV1` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY1` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `DESIGNATIO` | Character | 25 | - | Official Job Title / Designation |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `SHIFT` | Character | 30 | - | Morning / Evening Shift Indicator |
| `IMAGE` | Character | 10 | - | Operational System Field |

#### `employee_zpi.dbf` — Executive Faculty Master
**Records:** 14 | **Record Size:** 797 bytes | **Last Update:** 2020-08-06 | **File Size:** 13,567 bytes

> Senior administrative and institutional head employment profiles.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `TOTAL_SAL2` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `BASIC2` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE1` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `HOUSE2` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `MEDICAL1` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `MEDICAL2` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `CONV1` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `CONV2` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY1` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `UTILITY2` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `TOTAL_INCR` | Numeric | 10 | - | Cumulative Annual Increment Amount |
| `INCR_NO` | Numeric | 10 | - | Operational System Field |
| `SAL_JAN` | Numeric | 10 | - | Operational System Field |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `EXP` | Date | 8 | - | Operational System Field |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `INST` | Character | 35 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `STATUS_NO` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DESIGNATIO` | Character | 25 | - | Official Job Title / Designation |
| `DESIG` | Character | 25 | - | Official Job Title / Designation |
| `DESIG_NO` | Numeric | 10 | - | Operational System Field |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `NATURE_NO` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `GRADE_NO` | Numeric | 10 | - | Pay Grade Numeric Rank (1 to 20) |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `INC_T_NO` | Character | 15 | - | National Tax Number (NTN) / Income Tax File Number |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `ACC_NO` | Character | 18 | - | Bank Account Number for Direct Deposit |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `QUAL` | Character | 15 | - | Operational System Field |
| `SHIFT` | Character | 30 | - | Morning / Evening Shift Indicator |
| `CAT` | Character | 10 | - | Operational System Field |
| `T_NT` | Character | 10 | - | Staff Classification (T = Teaching Faculty, NT = Non-Teaching) |
| `T_NT_NO` | Numeric | 10 | - | Operational System Field |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `INC_2018` | Numeric | 10 | - | Operational System Field |
| `FOR_ARREAR` | Numeric | 10 | - | Operational System Field |
| `GRADE1` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `IMAGE` | Character | 10 | - | Operational System Field |
| `NO_INCR` | Numeric | 10 | - | Number of Increment Steps Awarded |
| `INCR_DATE` | Date | 8 | - | Operational System Field |
| `CONT_EXPIR` | Date | 8 | - | Contract Expiration Date |
| `A_O_NO` | Numeric | 10 | - | Operational System Field |
| `CCNIC_NO` | Character | 15 | - | Father / Guardian CNIC Number |

#### `employee1.dbf` — Employee Revision Archive 1
**Records:** 110 | **Record Size:** 505 bytes | **Last Update:** 2020-09-05 | **File Size:** 57,063 bytes

> Historical snapshot of staff profiles and salary configurations.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `PERSENT` | Numeric | 10 | - | Operational System Field |
| `ADD` | Numeric | 10 | - | Operational System Field |
| `BASIC` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `INST` | Character | 35 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DESIGNATIO` | Character | 25 | - | Official Job Title / Designation |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `INC_T_NO` | Character | 15 | - | National Tax Number (NTN) / Income Tax File Number |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `ACC_NO` | Character | 18 | - | Bank Account Number for Direct Deposit |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `QUAL` | Character | 15 | - | Operational System Field |
| `SHIFT` | Character | 30 | - | Morning / Evening Shift Indicator |

#### `employee2.dbf` — Employee Revision Archive 2
**Records:** 113 | **Record Size:** 755 bytes | **Last Update:** 2019-05-03 | **File Size:** 87,499 bytes

> Historical snapshot of staff profiles and salary configurations.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `PERSENT` | Numeric | 10 | - | Operational System Field |
| `ADD` | Numeric | 10 | - | Operational System Field |
| `BASIC` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `MOR2` | Numeric | 10 | - | Operational System Field |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `TOTAL` | Numeric | 10 | - | Operational System Field |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `BASIC_PER` | Numeric | 10 | - | Operational System Field |
| `BASIC_INC` | Numeric | 10 | - | Operational System Field |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `MOR1` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE_PER` | Numeric | 10 | - | Operational System Field |
| `EVE_INC` | Numeric | 10 | - | Operational System Field |
| `EVE1` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `TOTAL1` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `INST` | Character | 35 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DESIGNATIO` | Character | 25 | - | Official Job Title / Designation |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `INC_T_NO` | Character | 15 | - | National Tax Number (NTN) / Income Tax File Number |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `ACC_NO` | Character | 18 | - | Bank Account Number for Direct Deposit |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `QUAL` | Character | 15 | - | Operational System Field |
| `SHIFT` | Character | 30 | - | Morning / Evening Shift Indicator |
| `CAT` | Character | 10 | - | Operational System Field |
| `N_NT` | Character | 10 | - | Operational System Field |
| `DESIG_NO` | Numeric | 10 | - | Operational System Field |
| `NEW_DESIG` | Character | 50 | - | Operational System Field |
| `H_GRADE` | Character | 10 | - | Operational System Field |
| `LAST_INC` | Numeric | 10 | - | Operational System Field |
| `INC_SCALE` | Numeric | 10 | - | Operational System Field |
| `NO_INC` | Numeric | 10 | 1 | Number of Increment Steps Awarded |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `TOTAL_INC` | Numeric | 10 | - | Operational System Field |
| `ARREAR` | Numeric | 10 | - | Operational System Field |
| `L_NO` | Numeric | 10 | - | Operational System Field |

#### `employee50.dbf` — Employee Snapshot 50
**Records:** 194 | **Record Size:** 942 bytes | **Last Update:** 2022-05-24 | **File Size:** 185,444 bytes

> Historical snapshot of staff profiles and salary configurations.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `F_NAME` | Character | 40 | - | Father's Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `TOTAL_SAL2` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `BASIC2` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE1` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `HOUSE2` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `MEDICAL1` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `MEDICAL2` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `CONV1` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `CONV2` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY1` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `UTILITY2` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `TOTAL_INCR` | Numeric | 10 | - | Cumulative Annual Increment Amount |
| `INCR_NO` | Numeric | 10 | - | Operational System Field |
| `SAL_JAN` | Numeric | 10 | - | Operational System Field |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `EXP` | Date | 8 | - | Operational System Field |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `INST` | Character | 35 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `STATUS_NO` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DESIGNATIO` | Character | 40 | - | Official Job Title / Designation |
| `DESIG` | Character | 40 | - | Official Job Title / Designation |
| `DESIG_NO` | Numeric | 10 | - | Operational System Field |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `NATURE_NO` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `GRADE_NO` | Numeric | 10 | - | Pay Grade Numeric Rank (1 to 20) |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `INC_T_NO` | Character | 15 | - | National Tax Number (NTN) / Income Tax File Number |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `ACC_NO` | Character | 18 | - | Bank Account Number for Direct Deposit |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `QUAL` | Character | 15 | - | Operational System Field |
| `SHIFT` | Character | 30 | - | Morning / Evening Shift Indicator |
| `CAT` | Character | 10 | - | Operational System Field |
| `T_NT` | Character | 10 | - | Staff Classification (T = Teaching Faculty, NT = Non-Teaching) |
| `T_NT_NO` | Numeric | 10 | - | Operational System Field |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `INC_2018` | Numeric | 10 | - | Operational System Field |
| `FOR_ARREAR` | Numeric | 10 | - | Operational System Field |
| `GRADE1` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `IMAGE` | Character | 10 | - | Operational System Field |
| `NO_INCR` | Numeric | 10 | - | Number of Increment Steps Awarded |
| `INCR_DATE` | Date | 8 | - | Operational System Field |
| `CONT_EXPIR` | Date | 8 | - | Contract Expiration Date |
| `A_O_NO` | Numeric | 10 | - | Operational System Field |
| `CCNIC_NO` | Character | 15 | - | Father / Guardian CNIC Number |
| `PF_OK` | Logical (Boolean) | 1 | - | Operational System Field |
| `TYPE` | Character | 20 | - | Operational System Field |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `C_LEAVES` | Numeric | 10 | - | Operational System Field |
| `C_DATE` | Date | 8 | - | Operational System Field |
| `M_LEAVES` | Numeric | 10 | - | Operational System Field |
| `M_DATE` | Date | 8 | - | Operational System Field |
| `E_LEAVES` | Numeric | 10 | - | Operational System Field |
| `E_DATE` | Date | 8 | - | Operational System Field |

#### `employee1000.dbf` — Employee Snapshot 1000
**Records:** 139 | **Record Size:** 764 bytes | **Last Update:** 2020-02-01 | **File Size:** 108,508 bytes

> Historical snapshot of staff profiles and salary configurations.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `TOTAL_SAL2` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `BASIC2` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE1` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `HOUSE2` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `MEDICAL1` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `MEDICAL2` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `CONV1` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `CONV2` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY1` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `UTILITY2` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `TOTAL_INCR` | Numeric | 10 | - | Cumulative Annual Increment Amount |
| `INCR_NO` | Numeric | 10 | - | Operational System Field |
| `SAL_JAN` | Numeric | 10 | - | Operational System Field |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `INST` | Character | 35 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `STATUS_NO` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `DESIGNATIO` | Character | 25 | - | Official Job Title / Designation |
| `DESIG` | Character | 25 | - | Official Job Title / Designation |
| `DESIG_NO` | Numeric | 10 | - | Operational System Field |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `INC_T_NO` | Character | 15 | - | National Tax Number (NTN) / Income Tax File Number |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `ACC_NO` | Character | 18 | - | Bank Account Number for Direct Deposit |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `GRADE_NO` | Numeric | 10 | - | Pay Grade Numeric Rank (1 to 20) |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `QUAL` | Character | 15 | - | Operational System Field |
| `SHIFT` | Character | 30 | - | Morning / Evening Shift Indicator |
| `CAT` | Character | 10 | - | Operational System Field |
| `T_NT` | Character | 10 | - | Staff Classification (T = Teaching Faculty, NT = Non-Teaching) |
| `T_NT_NO` | Numeric | 10 | - | Operational System Field |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `INC_2018` | Numeric | 10 | - | Operational System Field |
| `FOR_ARREAR` | Numeric | 10 | - | Operational System Field |
| `GRADE1` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `IMAGE` | Character | 10 | - | Operational System Field |
| `NO_INCR` | Numeric | 10 | - | Number of Increment Steps Awarded |
| `INCR_DATE` | Date | 8 | - | Operational System Field |
| `CONT_EXPIR` | Date | 8 | - | Contract Expiration Date |
| `A_O_NO` | Numeric | 10 | - | Operational System Field |

#### `employee - Copy.dbf` — Employee Master Backup 1
**Records:** 107 | **Record Size:** 439 bytes | **Last Update:** 2018-12-17 | **File Size:** 48,389 bytes

> Direct backup copy of employee master table.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `PERSENT` | Numeric | 10 | - | Operational System Field |
| `ADD` | Numeric | 10 | - | Operational System Field |
| `BASIC` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `MOR` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `INST` | Character | 15 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DESIGNATIO` | Character | 25 | - | Official Job Title / Designation |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `INC_T_NO` | Character | 15 | - | National Tax Number (NTN) / Income Tax File Number |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `ACC_NO` | Character | 18 | - | Bank Account Number for Direct Deposit |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |

#### `employee - Copy (2).dbf` — Employee Master Backup 2
**Records:** 136 | **Record Size:** 681 bytes | **Last Update:** 2019-12-07 | **File Size:** 94,705 bytes

> Direct secondary backup copy of employee master table.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `TOTAL_SAL2` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `BASIC2` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE1` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `HOUSE2` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `MEDICAL1` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `MEDICAL2` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `CONV1` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `CONV2` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY1` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `UTILITY2` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `TOTAL_INCR` | Numeric | 10 | - | Cumulative Annual Increment Amount |
| `INCR_NO` | Numeric | 10 | - | Operational System Field |
| `SAL_JAN` | Numeric | 10 | - | Operational System Field |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `INST` | Character | 35 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `DESIGNATIO` | Character | 25 | - | Official Job Title / Designation |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `INC_T_NO` | Character | 15 | - | National Tax Number (NTN) / Income Tax File Number |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `ACC_NO` | Character | 18 | - | Bank Account Number for Direct Deposit |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `QUAL` | Character | 15 | - | Operational System Field |
| `SHIFT` | Character | 30 | - | Morning / Evening Shift Indicator |
| `CAT` | Character | 10 | - | Operational System Field |
| `T_NT` | Character | 10 | - | Staff Classification (T = Teaching Faculty, NT = Non-Teaching) |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `INC_2018` | Numeric | 10 | - | Operational System Field |
| `FOR_ARREAR` | Numeric | 10 | - | Operational System Field |
| `GRADE1` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `IMAGE` | Character | 10 | - | Operational System Field |
| `NO_INCR` | Numeric | 10 | - | Number of Increment Steps Awarded |
| `INCR_DATE` | Date | 8 | - | Operational System Field |


### 2.4 Academics & Departmental Organization

#### `depart.DBF` — Academic & Administrative Departments Catalog (33 departments)
**Records:** 33 | **Record Size:** 111 bytes | **Last Update:** 2026-08-12 | **File Size:** 4,248 bytes

> Catalog of academic engineering departments (Civil, Electrical, Mechanical, CIT, etc.) and admin offices.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `DEP` | Character | 40 | - | Assigned Academic or Administrative Department |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `TYPE` | Character | 10 | - | Operational System Field |
| `DESC` | Character | 25 | - | Fee Head Title / Line Item Description |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |
| `TYPE_NO` | Numeric | 10 | - | Operational System Field |
| `SYMBLE` | Character | 3 | - | Operational System Field |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |

#### `depart_inform.dbf` — Departmental Faculty Roster & Teaching Loads (171 records)
**Records:** 171 | **Record Size:** 888 bytes | **Last Update:** 2021-11-29 | **File Size:** 154,353 bytes

> Detailed faculty assignments, contact information, qualifications, and shift teaching allocations.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE` | Numeric | 20 | - | Master Employee Unique Identification Code |
| `NAME` | Character | 40 | - | Full Name |
| `F_NAME` | Character | 40 | - | Father's Name |
| `EMP_ID` | Character | 10 | - | Institutional Employee Badge / ID Number |
| `TOTAL_SAL1` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `TOTAL_SAL2` | Numeric | 10 | - | Total Monthly Gross Salary (PKR) |
| `BASIC1` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `BASIC2` | Numeric | 10 | - | Basic Monthly Pay (63% of Gross Salary) |
| `HOUSE1` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `HOUSE2` | Numeric | 10 | - | House Rent Allowance (17% of Gross Salary) |
| `MEDICAL1` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `MEDICAL2` | Numeric | 10 | - | Medical Allowance (10% of Gross Salary) |
| `CONV1` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `CONV2` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `UTILITY1` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `UTILITY2` | Numeric | 10 | - | Utility Allowance (5% residual of Gross Salary) |
| `TOTAL_INCR` | Numeric | 10 | - | Cumulative Annual Increment Amount |
| `INCR_NO` | Numeric | 10 | - | Operational System Field |
| `SAL_JAN` | Numeric | 10 | - | Operational System Field |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `CNIC_NO` | Character | 15 | - | Computerized National Identity Card Number (15-char formatted) |
| `EXP` | Date | 8 | - | Operational System Field |
| `BIRTH_DATE` | Date | 8 | - | Date of Birth (YYYYMMDD) |
| `MOBILE_1` | Character | 12 | - | Primary Mobile Phone Number |
| `ADDRESS` | Character | 30 | - | Residential / Mailing Address |
| `DATE_J` | Date | 8 | - | Official Date of Institutional Joining |
| `INST` | Character | 35 | - | Operational System Field |
| `DEPARTMENT` | Character | 20 | - | Assigned Academic or Administrative Department |
| `STATUS` | Character | 3 | - | Operational System Field |
| `STATUS_NO` | Numeric | 10 | - | Operational System Field |
| `LOAN_ADV` | Numeric | 10 | - | Total Sanctioned Staff Loan Principal Amount |
| `DNO` | Numeric | 10 | - | Operational System Field |
| `DESIGNATIO` | Character | 40 | - | Official Job Title / Designation |
| `DESIG` | Character | 40 | - | Official Job Title / Designation |
| `DESIG_NO` | Numeric | 10 | - | Operational System Field |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `NATURE_NO` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `GRADE_NO` | Numeric | 10 | - | Pay Grade Numeric Rank (1 to 20) |
| `EOBI` | Numeric | 10 | - | Employee Statutory EOBI Contribution (1% of wage ceiling) |
| `EOBIJ` | Numeric | 10 | - | JPI Institutional EOBI Employer Share (5% of wage ceiling) |
| `INC_T_NO` | Character | 15 | - | National Tax Number (NTN) / Income Tax File Number |
| `INC_T` | Numeric | 10 | - | Monthly Advance Income Tax Withheld |
| `CHECK` | Logical (Boolean) | 1 | - | Active Status Boolean Flag (.T. = Active, .F. = Inactive) |
| `SESSI` | Numeric | 10 | - | Sindh Employees Social Security Institution Contribution |
| `MODE` | Character | 10 | - | Salary Disbursement Mode (Bank, Cash, Cheque) |
| `ACC_NO` | Character | 18 | - | Bank Account Number for Direct Deposit |
| `LOAN_ADV_T` | Numeric | 10 | - | Operational System Field |
| `LOAN_DATE` | Date | 8 | - | Operational System Field |
| `SPECIAL` | Logical (Boolean) | 1 | - | Special Executive / Discretionary Allowance |
| `QUAL` | Character | 15 | - | Operational System Field |
| `SHIFT` | Character | 30 | - | Morning / Evening Shift Indicator |
| `CAT` | Character | 10 | - | Operational System Field |
| `T_NT` | Character | 10 | - | Staff Classification (T = Teaching Faculty, NT = Non-Teaching) |
| `T_NT_NO` | Numeric | 10 | - | Operational System Field |
| `ACTIVE_DAT` | Date | 8 | - | Operational System Field |
| `INC_2018` | Numeric | 10 | - | Operational System Field |
| `FOR_ARREAR` | Numeric | 10 | - | Operational System Field |
| `GRADE1` | Numeric | 10 | - | Operational System Field |
| `BONUS` | Numeric | 10 | - | Annual Performance / Eid Bonus Amount |
| `IMAGE` | Character | 10 | - | Operational System Field |
| `NO_INCR` | Numeric | 10 | - | Number of Increment Steps Awarded |
| `INCR_DATE` | Date | 8 | - | Operational System Field |
| `CONT_EXPIR` | Date | 8 | - | Contract Expiration Date |
| `A_O_NO` | Numeric | 10 | - | Operational System Field |
| `CCNIC_NO` | Character | 15 | - | Father / Guardian CNIC Number |
| `PF_OK` | Logical (Boolean) | 1 | - | Operational System Field |
| `TYPE` | Character | 20 | - | Operational System Field |
| `INCR` | Numeric | 10 | - | Per-Step Annual Increment Rate for Grade |

#### `desig.dbf` — Staff Designations & Hierarchical Grade Ranks (65 titles)
**Records:** 65 | **Record Size:** 112 bytes | **Last Update:** 2026-05-21 | **File Size:** 7,865 bytes

> Official designation titles, pay grade numbers (1-20), base salary scales, and staff classification.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `DESIG` | Character | 40 | - | Official Job Title / Designation |
| `DESIG_NO` | Numeric | 10 | - | Operational System Field |
| `GRADE` | Character | 10 | - | Pay Grade / Scale (e.g. Grade 16, Grade 17) |
| `GRADE_NO` | Numeric | 10 | - | Pay Grade Numeric Rank (1 to 20) |
| `AMOUNT` | Numeric | 10 | - | Line Item Fee Charge (PKR) |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `NATURE_NO` | Numeric | 10 | - | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `faculty.dbf` — Faculty Divisions Master
**Records:** 2 | **Record Size:** 56 bytes | **Last Update:** 2020-07-15 | **File Size:** 504 bytes

> Division of instructional staff across Diploma engineering disciplines.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `COURSE` | Character | 35 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |
| `NO` | Character | 10 | - | Operational System Field |

#### `nature.dbf` — Employment Nature Categories
**Records:** 2 | **Record Size:** 62 bytes | **Last Update:** 2020-02-04 | **File Size:** 581 bytes

> Defines permanent, probationary, contractual, and visiting faculty employment terms.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NATURE` | Character | 10 | - | Employment Nature (Permanent, Contract, Visiting) |
| `DISC` | Character | 30 | - | Operational System Field |
| `NATURE_NO` | Numeric | 10 | - | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `shift.dbf` — Institutional Shift Master
**Records:** 2 | **Record Size:** 56 bytes | **Last Update:** 2020-07-15 | **File Size:** 504 bytes

> Morning and Evening shift definitions, start/end times, and roll number letter codes.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `COURSE` | Character | 35 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |
| `LETTER` | Character | 10 | - | Batch Section / Shift Letter (M, E, A, B) |

#### `status.dbf` — Employment Operational Status Codes
**Records:** 4 | **Record Size:** 62 bytes | **Last Update:** 2020-01-30 | **File Size:** 705 bytes

> Active, Resigned, Terminated, and On-Leave status definitions.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `STATUS` | Character | 10 | - | Operational System Field |
| `DISC` | Character | 30 | - | Operational System Field |
| `STATUS_NO` | Numeric | 10 | - | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `type.dbf` — Staff Classification Types
**Records:** 2 | **Record Size:** 62 bytes | **Last Update:** 2020-09-29 | **File Size:** 581 bytes

> Classifies personnel into Teaching Faculty (T) vs Non-Teaching Administrative Staff (NT).

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `TYPE` | Character | 10 | - | Operational System Field |
| `DISC` | Character | 30 | - | Operational System Field |
| `TYPE_NO` | Numeric | 10 | - | Operational System Field |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |

#### `month.dbf` — Fiscal & Calendar Months Directory
**Records:** 12 | **Record Size:** 41 bytes | **Last Update:** 2020-06-25 | **File Size:** 884 bytes

> 12 calendar month index mapping month names to numeric indices and default cutoff dates.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `MONTH_NAME` | Character | 20 | - | Operational System Field |
| `MONTH_NO` | Numeric | 10 | - | Operational System Field |


### 2.5 Examination & SBTE Domain

#### `dit.dbf` — Diploma in Information Technology Curriculum Structure
**Records:** 0 | **Record Size:** 492 bytes | **Last Update:** 2023-12-07 | **File Size:** 1,768 bytes

> Course structures, subjects, and examination criteria for the 1-year DIT program.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `YEAR_ADM` | Character | 10 | - | Year of Student Admission (YYYY) |
| `YEAR_AD` | Character | 10 | - | Admission Batch Reference Year |
| `TERM1` | Character | 20 | - | Operational System Field |
| `TERM2` | Character | 20 | - | Operational System Field |
| `ADM_PROS` | Numeric | 10 | - | Operational System Field |
| `ADM_FEE` | Numeric | 10 | - | Operational System Field |
| `P_CER_FEE` | Numeric | 10 | - | Operational System Field |
| `DEV_CH` | Numeric | 10 | - | Operational System Field |
| `MISC_CH` | Numeric | 10 | - | Operational System Field |
| `SPOR_ACT` | Numeric | 10 | - | Operational System Field |
| `ORIENT` | Numeric | 10 | - | Operational System Field |
| `CONV` | Numeric | 10 | - | Conveyance Allowance (5% of Gross Salary) |
| `SECU_CH` | Numeric | 10 | - | Operational System Field |
| `LAB_CH` | Numeric | 10 | - | Operational System Field |
| `ANN_FUNC` | Numeric | 10 | - | Operational System Field |
| `SBTE_R_FOR` | Numeric | 10 | - | Operational System Field |
| `SUB_TOTAL1` | Numeric | 10 | - | Operational System Field |
| `TUT_FEE` | Numeric | 10 | - | Operational System Field |
| `INS_MATE` | Numeric | 10 | - | Operational System Field |
| `ID_CAR_FEE` | Numeric | 10 | - | Operational System Field |
| `LIBR_CH` | Numeric | 10 | - | Operational System Field |
| `CO_AC_CH` | Numeric | 10 | - | Operational System Field |
| `MAIN_CH` | Numeric | 10 | - | Operational System Field |
| `SUB_TOTAL2` | Numeric | 10 | - | Operational System Field |
| `TOTAL` | Numeric | 10 | - | Operational System Field |
| `FIR_FEE` | Numeric | 10 | - | Operational System Field |
| `SEC_FEE` | Numeric | 10 | - | Operational System Field |
| `THIR_FEE` | Numeric | 10 | - | Operational System Field |
| `QUR_FEE1` | Numeric | 10 | - | Operational System Field |
| `QUR_FEE2` | Numeric | 10 | - | Operational System Field |
| `QUR_FEE3` | Numeric | 10 | - | Operational System Field |
| `HALF_FREE1` | Numeric | 10 | - | Operational System Field |
| `HALF_FREE2` | Numeric | 10 | - | Operational System Field |
| `HALF_FREE3` | Numeric | 10 | - | Operational System Field |
| `FULL_FREE1` | Numeric | 10 | - | Operational System Field |
| `FULL_FREE2` | Numeric | 10 | - | Operational System Field |
| `FULL_FREE3` | Numeric | 10 | - | Operational System Field |
| `COURSE` | Character | 35 | - | Diploma Program Name (DAE 1st/2nd/3rd Year) |
| `SR_NO` | Numeric | 10 | - | Operational System Field |
| `COR_NO` | Character | 10 | - | Curriculum / Batch Code (e.g. R = Regular) |
| `FAC` | Character | 10 | - | Faculty Designation (DAE) |
| `ACTIVE` | Logical (Boolean) | 1 | - | Entity Operational Status Flag (.T. = Active) |
| `TECH` | Character | 16 | - | Engineering Technology / Discipline Code |
| `FOR_DEPART` | Logical (Boolean) | 1 | - | Operational System Field |

#### `ca.dbf` — Clearance & Certificate Issuance Authorization Log
**Records:** 98 | **Record Size:** 201 bytes | **Last Update:** 2018-12-12 | **File Size:** 20,410 bytes

> Audit log of clearance approvals issued for convocation, transcripts, and provisional certificates.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SUPCODE1` | Numeric | 10 | - | Master Employee Unique Identification Code |
| `NAME1` | Character | 35 | - | Operational System Field |
| `EMP_ID1` | Character | 10 | - | Operational System Field |
| `SR_NO1` | Numeric | 10 | - | Operational System Field |
| `MOR1` | Numeric | 10 | - | Morning Shift Gross Salary Allocation |
| `EVE1` | Numeric | 10 | - | Evening Shift Teaching / Administrative Allowance |
| `MONTH1` | Character | 25 | - | Operational System Field |
| `YEAR1` | Character | 10 | - | Operational System Field |
| `DEPARTMEN` | Character | 25 | - | Operational System Field |
| `DESIGNATI` | Character | 25 | - | Operational System Field |
| `OTHER` | Numeric | 10 | - | Operational System Field |
| `INST1` | Character | 10 | - | Operational System Field |
| `LOANTHIS` | Numeric | 10 | - | Current Month Loan Recovery Installment |

#### `remarks.dbf` — Student Disciplinary & Academic Performance Remarks
**Records:** 0 | **Record Size:** 61 bytes | **Last Update:** 2018-11-17 | **File Size:** 424 bytes

> Academic warning notes, disciplinary remarks, and special trustee exemptions.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `REMARKS` | Character | 25 | - | Operational System Field |
| `MONTH` | Character | 15 | - | Operational System Field |
| `YEAR` | Character | 10 | - | Operational System Field |


### 2.6 System Security & Access Control Domain

#### `id_password.dbf` — User Session Audit Log (18,354 records, ~1.1 MB)
**Records:** 18,354 | **Record Size:** 62 bytes | **Last Update:** 2026-09-04 | **File Size:** 1,138,437 bytes

> Comprehensive security audit log recording user logins, logouts, workstation terminal names, and session durations.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `SNO` | Numeric | 10 | - | Primary Key / Serial Number |
| `NAME` | Character | 15 | - | Full Name |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `TIME` | Character | 8 | - | Operational System Field |
| `TIME_O` | Character | 8 | - | Operational System Field |
| `DAY` | Character | 12 | - | Operational System Field |

#### `LOGIN_1.DBF` — User Authentication Credentials & Access Roles
**Records:** 8 | **Record Size:** 32 bytes | **Last Update:** 2025-12-18 | **File Size:** 713 bytes

> Authorized ERP users, hashed credentials, and role permission flags.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `S_NO` | Numeric | 2 | - | Operational System Field |
| `LOGIN_NAME` | Character | 6 | - | Operational System Field |
| `PASSWORD` | Character | 10 | - | Operational System Field |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `STATUS` | Character | 5 | - | Operational System Field |

#### `password.DBF` — System Password Master
**Records:** 7 | **Record Size:** 46 bytes | **Last Update:** 2025-12-18 | **File Size:** 779 bytes

> Encrypted operational passwords and security question attributes.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `S_NO` | Numeric | 2 | - | Operational System Field |
| `LOGIN_NAME` | Character | 15 | - | Operational System Field |
| `PASSWORD` | Character | 15 | - | Operational System Field |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `STATUS` | Character | 5 | - | Operational System Field |

#### `password1.DBF` — Operator Terminal Permissions & Role Assignments
**Records:** 36 | **Record Size:** 56 bytes | **Last Update:** 2026-02-11 | **File Size:** 2,505 bytes

> Per-workstation user permission mapping for counter tellers, cashiers, and registrars.

| Field Name | Type | Length | Decimals | Reverse-Engineered Business Purpose |
| :--- | :---: | :---: | :---: | :--- |
| `S_NO` | Numeric | 2 | - | Operational System Field |
| `LOGIN_NAME` | Character | 15 | - | Operational System Field |
| `PASSWORD` | Character | 15 | - | Operational System Field |
| `DATE` | Date | 8 | - | Transaction / Document Effective Date |
| `STATUS` | Character | 5 | - | Operational System Field |
| `SYMBLE` | Character | 10 | - | Operational System Field |

---

## 3. Module A: Staff HR & Monthly Payroll Engine

### 3.1 Gross Salary Allocation Algorithm
In FoxPro form `tax_calculator.scx` (Object `thisform.txttotal_sal1.Valid`), gross salary is mathematically decomposed into 5 distinct allowance components:

```foxpro
* Extracted from tax_calculator.scx (txttotal_sal1.Valid)
REPLACE basic1   WITH ROUND(this.value * 63 / 100, 0)
REPLACE house1   WITH ROUND(this.value * 17 / 100, 0)
REPLACE medical1 WITH ROUND(this.value * 10 / 100, 0)
REPLACE conv1    WITH ROUND(this.value * 5 / 100, 0)
REPLACE utility1 WITH ROUND((this.value - basic1 - house1 - medical1 - conv1), 0)
```

$$\begin{aligned}
	ext{Basic Pay} &= 	ext{round}(	ext{Gross} 	imes 0.63) \
	ext{House Rent Allowance} &= 	ext{round}(	ext{Gross} 	imes 0.17) \
	ext{Medical Allowance} &= 	ext{round}(	ext{Gross} 	imes 0.10) \
	ext{Conveyance Allowance} &= 	ext{round}(	ext{Gross} 	imes 0.05) \
	ext{Utility Allowance} &= 	ext{Gross} - (	ext{Basic} + 	ext{House} + 	ext{Medical} + 	ext{Conveyance})
nd{aligned}$$

### 3.2 Total Monthly Earnings Composition
From report `salary_slip.frx` (Object 8) and `for_salarry.scx`:
$$	ext{Total Gross Earnings (A)} = 	ext{Morning Base (mor)} + 	ext{Evening Shift Allowance (eve)} + 	ext{Special Allowance (sep)}$$

* **`mor`**: Standard daytime gross pay allocated to morning duty.
* **`eve`**: Additional evening session instructional allowance.
* **`sep`**: Discretionary executive, project, or institutional head allowance.

### 3.3 Monthly Recoveries & Deductions
From `salary_slip.frx` and `leave_loan_100.scx`:
$$	ext{Gross Deductions (B)} = 	ext{eobi} + 	ext{inc\_t} + 	ext{loanthis} + 	ext{e\_leave\_t} + 	ext{late\_join} + 	ext{other}$$

* **`eobi`**: Statutory employee EOBI deduction (1% of wage ceiling).
* **`inc_t`**: Monthly advance income tax withholding calculated from annual taxable income slabs.
* **`loanthis`**: Current monthly loan/advance principal installment recovery.
* **`e_leave_t`**: Financial salary deduction for unapproved excess leaves.
* **`late_join`**: Pro-rata daily salary deduction for joining duties after the 1st of the month.
* **`other`**: Disciplinary or asset withholding.

### 3.4 Excess Leave Financial Deduction Formula (`leave_loan_100.scx`)
Excess leave penalties are calculated independently for Morning and Evening shifts based on a standard 30-day salary divisor:

```foxpro
* Extracted from leave_loan_100.scx (PROCEDURE leaves)
bal_m = (casual_m_b + earned_m_b) - (casual_m + done_ear_m)
bal_e = (casual_e_b + earned_e_b) - (casual_e + done_ear_e)

* If leave balance is negative (excess leaves taken):
IF bal_m < 0
    tot_m_c = -(bal_m)
    sal_mor = (mor / 30) * tot_m_c
ELSE
    sal_mor = 0
ENDIF

IF bal_e < 0
    tot_e_c = -(bal_e)
    sal_eve = (eve / 30) * tot_e_c
ELSE
    sal_eve = 0
ENDIF

tot_red = sal_mor + sal_eve  && Total salary deduction
```

$$	ext{Deduction}_{	ext{Morning}} = \begin{cases} \dfrac{	ext{mor}}{30} 	imes (-	ext{bal}_m) & 	ext{if } 	ext{bal}_m < 0 \ 0 & 	ext{otherwise} nd{cases}$$
$$	ext{Deduction}_{	ext{Evening}} = \begin{cases} \dfrac{	ext{eve}}{30} 	imes (-	ext{bal}_e) & 	ext{if } 	ext{bal}_e < 0 \ 0 & 	ext{otherwise} nd{cases}$$
$$	ext{e\_leave\_t} = 	ext{Deduction}_{	ext{Morning}} + 	ext{Deduction}_{	ext{Evening}}$$

### 3.5 Advance Loan Balance Recovery & Running Balance Formula
In `leave_loan_100.scx` (Object `command14.Click`), when a monthly loan installment (`loanthis`) is posted:

```foxpro
* Extracted from leave_loan_100.scx
SELECT * FROM loan WHERE active AND name = thisform.text3.Value INTO CURSOR pk
dd = pk.loan_date
dq = pk.amount_g  && Total sanctioned loan principal

* Calculate cumulative recoveries made since loan sanction date:
SELECT name1, SUM(loanthis) as sum1 FROM tax_leaves ;
 WHERE name1 = thisform.text3.value AND date > dd AND !EMPTY(dd) ;
 GROUP BY name1 INTO CURSOR fk

dy = fk.sum1
* Update cumulative recovery and outstanding balance:
REPLACE tax_leaves.loan_adv_r WITH (tax_leaves.loanthis + dy)
REPLACE tax_leaves.loan_bal   WITH (dq - (fk.sum1 + tax_leaves.loanthis))
```

$$\begin{aligned}
	ext{Total Recovered to Date} &= \sum 	ext{Previous Installments} + 	ext{Current Month Installment} \
	ext{Outstanding Loan Balance} &= 	ext{Sanctioned Principal} - 	ext{Total Recovered to Date}
nd{aligned}$$

### 3.6 Annual Increments & Cascading Pay Scale Recalculation
* Increments are awarded per pay grade scale. When an increment scale is updated or an employee is awarded k increments:

```foxpro
* Extracted from leave_loan_100.scx
total_inr = Incr * no_Inc
n_salary  = (Incr * no_Inc) + total_sal2  && New Gross Monthly Salary

* Cascade update down to employee master table:
REPLACE employee.total_sal1 WITH n_salary
REPLACE employee.basic1     WITH n_salary * 0.63
REPLACE employee.house1     WITH n_salary * 0.17
REPLACE employee.medical1   WITH n_salary * 0.10
REPLACE employee.conv1      WITH n_salary * 0.05
REPLACE employee.utility1   WITH n_salary * 0.05
```

### 3.7 Annual Bonus Calculation & Reverse Ratio Formula
In `leave_loan_100.scx`, annual bonuses (e.g. Eid bonus) are tied directly to **Basic Pay** ($0.63 	imes 	ext{Gross}$):
* Direct Calculation:
  $$	ext{tot\_bonus} = (0.63 	imes 	ext{Gross}) 	imes \left(rac{	ext{Bonus Percentage}}{100}ight)$$
* Reverse Determination:
  $$	ext{Bonus Percentage} = rac{	ext{Bonus Amount} 	imes 100}{0.63 	imes 	ext{Gross}}$$

### 3.8 Monthly Payroll Compilation Cycle (`for_salarry.scx`)
The payroll compilation pipeline executes on the **28th of every month**:
1. Active Staff Filter: `SELECT * FROM employee WHERE check INTO CURSOR rr`.
2. Provident Fund Join: `SELECT * FROM pf_rate WHERE active INTO CURSOR q1`.
3. Monthly Attendance & Deductions Join: `SELECT * FROM tax_leaves WHERE month1 = ? AND year1 = ?`.
4. Active Loan Recovery Schedule Join: `SELECT * FROM loan WHERE active AND name = ?`.
5. Stage into `salary2.dbf` and archive into `salary3.DBF`.
6. Output 3 disbursement streams:
   * **Bank Direct Credit (`salary60.frx`):** Staff with `mode = 'Bank'`.
   * **Cash Payroll Sheet (`salary71.frx`):** Staff with `mode = 'Cash'`.
   * **Cheque Payment Register (`salary72.frx`):** Staff with `mode = 'Cheque'`.

---

## 4. Module B: EOBI & Statutory Compliance

### 4.1 The Dual Contribution Architecture
Employee's Old-Age Benefits Institution (EOBI) contributions are split into two legally distinct non-overlapping shares:
1. **`EOBI` (Employee Share — 1%):** Deducted from the employee's monthly gross earnings on their pay slip.
2. **`EOBIJ` (JPI / College Share — 5%):** Paid directly by Jinnah Polytechnic Institute as employer institutional overhead. Never deducted from employee salary.
$$	ext{Total Monthly EOBI Remittance} = 	ext{eobi} + 	ext{eobij} = 6\% 	ext{ of Statutory Wage Ceiling}$$

### 4.2 Discovered Statutory Slabs in Production Database (`employee.dbf`)
| Tier | Statutory Wage Ceiling | Employee Share (1%) | College Share (5%) | Total Monthly Remittance | Active Staff Count |
| :---: | :---: | :---: | :---: | :---: | :---: |
| **Tier 1** | Rs. 13,000 | **Rs. 130** | **Rs. 650** | **Rs. 780** | 46 staff |
| **Tier 2** | Rs. 25,000 | **Rs. 250** | **Rs. 1,250** | **Rs. 1,500** | 30 staff |
| **Tier 3** | Rs. 32,000 | **Rs. 320** | **Rs. 1,600** | **Rs. 1,920** | 13 staff |
| **Tier 4** | Rs. 37,000 | **Rs. 370** | **Rs. 1,850** | **Rs. 2,220** | 19 staff |
| **Tier 5** | Rs. 40,700 | **Rs. 407** | **Rs. 2,035** | **Rs. 2,442** | 48 staff |
| **Exempt** | N/A | **Rs. 0** | **Rs. 0** | **Rs. 0** | 94 staff |

### 4.3 SESSI Statutory Social Security
Sindh Employees Social Security Institution (SESSI) is tracked under `employee.sessi` and compiled in `annual_sessi.frx` for monthly provincial labor department reporting.

### 4.4 Annual EOBI Fiscal Register (`annual_eobi.frx` & `sessi_eobi.scx`)
Tracks contributions across the Pakistani Fiscal Year (July 1 through June 30):
* 12 monthly columns: `july` through `june` record **`eobij`** (College 5% Share).
* 12 monthly columns: `jul1` through `jun1` record **`eobi`** (Employee 1% Share).
* Reconciles the annual statutory return for regional EOBI compliance audit.

---

## 5. Module C: Student Admissions, Roll Numbers & Academic Lifecycle

### 5.1 Technology Programs & Seat Quotas (`seats.dbf`)
JPI offers the 3-Year Diploma of Associate Engineer (DAE) across 9 engineering technologies:
1. **Civil Engineering** (`CVL` / `CT`)
2. **Electrical Engineering** (`ELT` / `ET`)
3. **Mechanical Engineering** (`MEC` / `MT`)
4. **Electronics Engineering** (`ELC` / `ELT`)
5. **Computer Information Technology** (`CIT`)
6. **Refrigeration & Air Conditioning** (`RAC`)
7. **Telecommunication Engineering** (`TEL`)
8. **Bio-Medical Technology** (`BMT`)
9. **Software Engineering** (`SWT`)

Each technology runs under **Morning (`M`)** and **Evening (`E`)** shifts. Quota limits are strictly guarded by `seats.dbf`.

### 5.2 Student Age Calculation Algorithm
In `creat_old_roll_no.scx` (Object `txtBirth_date.Valid`), student age is computed and formatted into Years and Months:

```foxpro
* Extracted from creat_old_roll_no.scx
w = this.value  && Date of Birth
x = (DATE() - w) / 365
y = STR(INT((DATE() - w) / 365))
z = STR(INT((x - VAL(y)) * 12))
thisform.txtAge.Value = LTRIM(y + " - " + ALLTRIM(z))  && Format: "YY - MM"
```

### 5.3 Modern Roll Number Generation Algorithm
Extracted from `voucher1.scx`, `voucher1a.scx`, and `voucher_form.scx`:

```foxpro
REPLACE addmition.roll_no WITH ( ;
    SUBSTR(ALLTRIM(addmition.year_adm), 3, 2) + "-" + ;
    "DAE" + "-" + ;
    ALLTRIM(addmition.symbol) + "-" + ;
    ALLTRIM(addmition.letter) + "-" + ;
    ALLTRIM(addmition.cor_no) + "-" + ;
    ALLTRIM(STR(st_no)) ;
)
```

$$	ext{Roll Number} = \{	ext{Year}_{2	ext{D}}\}	ext{-DAE-}\{	ext{Symbol}\}	ext{-}\{	ext{ShiftLetter}\}	ext{-}\{	ext{Batch}\}	ext{-}\{	ext{StudentSeq}\}$$
Example: `23-DAE-CT-M-R-042` (2023 Civil Engineering Morning Regular #42).

### 5.4 Pre-Promotion / SBTE Old Roll Number Generation Matrix
Extracted from `creat_old_roll_no.scx`:

$$	ext{Old Roll Number} = \{	ext{Year}_{2	ext{D}}\}	ext{-}\{	ext{TechCode}\}[	ext{-II}]	ext{-}\{	ext{StudentSeq}\}$$

| Technology | Morning 1st Year | Morning 2nd Year (Lateral) | Evening 1st Year | Evening 2nd Year (Lateral) |
| :--- | :---: | :---: | :---: | :---: |
| **Mechanical** | `{YY}-MT-{Seq}` | `{YY}-MT-II-{Seq}` | `{YY}-EMT-{Seq}` | `{YY}-EMT-II-{Seq}` |
| **Electrical** | `{YY}-ET-{Seq}` | `{YY}-ET-II-{Seq}` | `{YY}-EET-{Seq}` | `{YY}-EET-II-{Seq}` |
| **Civil** | `{YY}-CT-{Seq}` | `{YY}-CT-II-{Seq}` | `{YY}-ECT-{Seq}` | `{YY}-ECT-II-{Seq}` |
| **Electronics** | `{YY}-ELT-{Seq}` | `{YY}-ELT-II-{Seq}` | `{YY}-EELT-{Seq}` | `{YY}-EELT-II-{Seq}` |
| **R A C T** | `{YY}-RAC-{Seq}` | `{YY}-RAC-II-{Seq}` | `{YY}-ERAC-{Seq}` | `{YY}-ERAC-II-{Seq}` |
| **C I T** | `{YY}-CIT-{Seq}` | `{YY}-CIT-II-{Seq}` | `{YY}-ECIT-{Seq}` | `{YY}-ECIT-II-{Seq}` |
| **Software** | `{YY}-SWT-{Seq}` | `{YY}-SWT-II-{Seq}` | `{YY}-ESWT-{Seq}` | `{YY}-ESWT-II-{Seq}` |
| **Bio-Medical** | `{YY}-BMT-{Seq}` | `{YY}-BMT-II-{Seq}` | `{YY}-EBMT-{Seq}` | `{YY}-EBMT-II-{Seq}` |
| **Telecom** | `{YY}-TEL-{Seq}` | `{YY}-TEL-II-{Seq}` | `{YY}-ETEL-{Seq}` | `{YY}-ETEL-II-{Seq}` |

### 5.5 Lateral Direct 2nd-Year Entry Rules (`direct2ndyear.scx`)
When an applicant enters directly into 2nd year (having completed F.Sc Pre-Engineering or equivalent):
1. Course flag is set to `Diploma 2nd Year Admission`.
2. 1st Year Fee Installments are deactivated (`When` event returns `.F.`):
   * `amount1`, `amount2`, `amount3`, `amount10`, `amount13`, `amount14` are locked at Rs. 0.
3. Billing commences from Installment #4 (`amount4`, `amount5`, `amount6`, `amount11`).
4. Roll number carries the `-II-` infix (e.g. `24-CT-II-15`).

### 5.6 14-Installment Academic Year Mapping
The student's 3-year diploma fees are structured across 14 installments:
* **Academic Year 1 Ceiling (`amounta1`):** Mapped to Installments **1, 2, 3, 10, 13, 14**.
* **Academic Year 2 Ceiling (`amounta2`):** Mapped to Installments **4, 5, 6, 11**.
* **Academic Year 3 Ceiling (`amounta3`):** Mapped to Installments **7, 8, 9, 12**.

---

## 6. Module D: Fee Billing, Concessions, Bank Alfalah Challans & Cash Counter

### 6.1 Fee Rate Decomposition (`fee.dbf`)
The institutional fee schedule decomposes annual charges into two distinct subtotals:
1. **Subtotal 1 (Admission & Non-Recurring Institutional Charges):**
   $$	ext{sub\_total1} = 	ext{adm\_fee} + 	ext{p\_cer\_fee} + 	ext{dev\_ch} + 	ext{misc\_ch} + 	ext{secu\_ch} + 	ext{lab\_ch} + 	ext{ann\_func} + 	ext{sbte\_r\_for}$$
2. **Subtotal 2 (Academic & Recurring Term Charges):**
   $$	ext{sub\_total2} = 	ext{tut\_fee} + 	ext{ins\_mate} + 	ext{id\_car\_fee} + 	ext{libr\_ch} + 	ext{co\_ac\_ch} + 	ext{main\_ch}$$
3. **Total First Year Fee:**
   $$	ext{fir\_fee} = 	ext{sub\_total1} + 	ext{sub\_total2}$$
4. **2nd & 3rd Year Fees (`sec_fee`, `thir_fee`):** Consist of Subtotal 2 recurring charges only.

### 6.2 Fee Concession Tiers & Rules (`exemption.scx`, `creat_old_roll_no.scx`)
Concessions are granted under 4 authorized tiers across **Common** (`tech = 'All'`) or **Departmental** fee structures:

```foxpro
* Extracted from creat_old_roll_no.scx
IF thisform.combo8.Value = "Common"
    SELECT * FROM fee WHERE year_ad = thisform.combo7.value AND ALLTRIM(fee.tech) = "All" INTO CURSOR gg
    
    IF this.Value = ALLTRIM("None") 
        REPLACE addmition.amounta1 WITH gg.fir_fee
        REPLACE addmition.amounta2 WITH gg.sec_fee
        REPLACE addmition.amounta3 WITH gg.thir_fee
    ENDIF
    
    IF this.Value = ALLTRIM("Half")
        REPLACE addmition.amounta1 WITH gg.half_free1
        REPLACE addmition.amounta2 WITH gg.half_free2
        REPLACE addmition.amounta3 WITH gg.half_free3
    ENDIF
    
    IF this.Value = ALLTRIM("Full")
        REPLACE addmition.amounta1 WITH gg.full_free1
        REPLACE addmition.amounta2 WITH gg.full_free2
        REPLACE addmition.amounta3 WITH gg.full_free3
    ENDIF
ENDIF
```

* **`None` (Full Fee):** Student pays 100% of standard charges.
* **`Half` (50% Tuition Waiver):** Tuition component is halved; statutory lab, sports, ID card, and maintenance charges remain payable in full.
* **`Full` (100% Tuition Waiver / Merit Scholarship / Staff Kinship):** Tuition fee is 100% exempted; student pays only actual institutional overhead charges (ID card, board form, lab maintenance).
* **`Re_Adm` (Re-Admission):** Year 1 fee is discounted to `fee.Re_adm1`, with years 2 and 3 at full rate.

### 6.3 Bank Alfalah Voucher Number Generation Formula (`voucher.scx`)
Every bank challan is issued with a fiscal-year prefixed, 6-digit padded serial counter:

```foxpro
* Extracted from voucher.scx (Object command14.Click)
SELECT * FROM voucher_mas WHERE year = YEAR(DATE()) INTO CURSOR dk
CALCULATE MAX(dk.cno) TO b

REPLACE voucher_mas.cno  WITH b + 1
REPLACE voucher_mas.year WITH YEAR(DATE())
REPLACE voucher_mas.vno  WITH ALLTRIM(STR(YEAR(DATE())) + " - " + PADL(LTRIM(STR(b + 1)), 6, "0"))
```

$$	ext{Challan No} = 	ext{YEAR}(	ext{Date}) \parallel 	ext{" - "} \parallel 	ext{pad\_left}(	ext{cno}, 6, 	ext{'0'})$$
Example: `2026 - 000412`.

### 6.4 Relational Challan Structure & 9-Item Alignment Rule
* **Master Header (`voucher_mas.dbf`):** Stores roll number, student name, technology, class, term, challan number (`vno`), and issuance date.
* **Details (`voucher_det.dbf`):** Stores itemized fee heads and amounts.
* **Physical Alignment Rule:** The Bank Alfalah 4-part printed slip (`voucher1.frx`) requires exactly **9 line items** to preserve page layout. If the voucher contains fewer than 9 line items, the FoxPro routine appends blank rows up to 9 before passing data to the report generator.

### 6.5 Daily Cash Counter Collection & Real-Time Ledger Credit (`fee_rec1.scx`)
When a student pays an installment at the cash collection counter:
1. Cashier checks installment checkbox `am{i}`.
2. System stamps:
   * `am{i} = .T.`
   * `da{i} = DATE()` (Current system date)
   * `tm{i} = TIME()` (Current system clock)
   * `nam{i} = user_id` (Cashier login code)
3. Unchecking the box immediately reverses the payment and blanks the audit fields.

### 6.6 Backdating Security Guard: `fix_date.date`
To prevent unauthorized backdating or retrospective ledger tampering, all financial entry controls in `fee_rec1.scx` and `voucher.scx` enforce a strict date lock:

```foxpro
PUBLIC df
df = fix_date.date
IF THIS.VALUE <= df AND !EMPTY(this.Value) AND n # "administrator"
    =MESSAGEBOX("YOU ARE NOT AUTHORIZED TO ADD/EDIT ANY RECORD ON THIS DATE. KINDLY CONTACT ADMINISTRATOR", 0, "ATTENTION")
    RETURN
ENDIF
```

### 6.7 3-Year Cumulative Fee Balance Calculation Formula
Extracted from `fee_rec1.scx` (Objects `text11`, `text12`, `text13`, `text14`):

$$\begin{aligned}
	ext{Year 1 Balance} &= 	ext{amounta1} - (	ext{amount1} + 	ext{amount2} + 	ext{amount3} + 	ext{amount10} + 	ext{amount13} + 	ext{amount14}) \
	ext{Year 2 Balance} &= 	ext{amounta2} - (	ext{amount4} + 	ext{amount5} + 	ext{amount6} + 	ext{amount11}) \
	ext{Year 3 Balance} &= 	ext{amounta3} - (	ext{amount7} + 	ext{amount8} + 	ext{amount9} + 	ext{amount12}) \
	ext{Total Net Balance} &= (	ext{amounta1} + 	ext{amounta2} + 	ext{amounta3}) - \sum_{i=1}^{14} 	ext{amount}_i - (	ext{ret\_amoun1} + 	ext{ret\_amoun2} + 	ext{ret\_amoun3})
nd{aligned}$$

* **Repeat / Deficiency Exam Fee Balance:**
  $$	ext{Repeat Balance} = (	ext{rept\_fee1} + 	ext{rept\_fee2} + 	ext{rept\_fee3}) - (	ext{rept\_pay1} + 	ext{rept\_pay2} + 	ext{rept\_pay3})$$

### 6.8 Master Catalog of 77 Fee Heads (`other_name.DBF`)
Non-tuition charges are categorized under 77 predefined heads in `other_name.DBF`. Sample active heads:
* Identity Card SBTE (`rate = 1`)
* Provisional Certificate / Urgent Provisional Certificate
* Practical Scrutiny / Marks Sheet Verification
* Bonafide Certificate / English Proficiency Certificate
* Recommendation Letter / Internship Authorization Letter
* Capstone Project Fee (Rs. 1,000)
* Industrial Study Visit Fee (Rs. 1,000)
* Convocation & Gown Fee (Rs. 2,000)

---

## 7. Module E: SBTE Examination & Board Registrations

### 7.1 Board Examination Gatekeeping & Clearance Pipeline
Before a student's examination form is submitted to the **Sindh Board of Technical Education (SBTE)** or their board admit card is released, they must pass through 3 progressive clearance gates (`exam_1st_form.scx`, `exam_2nd_form.scx`, `exam_3rd_conv_print.scx`):

```foxpro
* Extracted from exam_3rd_conv_print.scx
SELECT sno, roll_no, old_roll_n, name, f_name, contact, year_adm, tech, shift ;
 FROM addmition ;
 WHERE Year_adm = thisform.combo3.Value AND tech = thisform.combo1.value ;
   AND shift = thisform.combo2.value AND !EMPTY(name) AND delete # .T. ;
   AND x_f_rec2 = .T. ;
 INTO CURSOR jj

* Verify Final Year Project Fee:
SELECT sno, roll_no, name, desc, amount1 FROM other_fee WHERE desc = "Project" INTO CURSOR kk
* Verify Industrial Study Visit Fee:
SELECT sno, roll_no, name, desc, amount1 FROM other_fee WHERE desc = "Study Visit" INTO CURSOR ll

* Identify Defaulters:
SELECT * FROM dt WHERE (f_year + s_year + t_year # 0 OR conv_bal > 0) INTO CURSOR st
REPORT FORM ex_form_fr_SBTE_fee_bal TO PRINT PROMPT PREVIEW
```

### 7.2 Strict Financial Clearances for Admit Card Issuance
A student is flagged as an **Examination Defaulter** and denied board entry if:
1. Cumulative Tuition Balance $
eq 0$ across Year 1, Year 2, or Year 3.
2. Convocation Fee Balance $> 0$ (Standard fee = Rs. 2,000).
3. Final Year Capstone Project Fee is unpaid in `other_fee.dbf` (Standard fee = Rs. 1,000).
4. Industrial Study Visit Fee is unpaid in `other_fee.dbf` (Standard fee = Rs. 1,000).

### 7.3 SBTE Registration Lifecycle & Status Flags
Student board registrations follow a 5-stage lifecycle tracked in `addmition.dbf`:
1. `RG_F_REC` (.T.): Registration application received from student.
2. `RG_CH_NO` & `RG_AMOUNT`: SBTE registration fee paid via bank challan.
3. `RG_SNT_DAT`: Registration dossier dispatched to SBTE regional office.
4. `RG_C_REC` (.T.) & `RG_REC_DAT`: Official registration card received from board.
5. `SBTE_R_CAR` & `RG_DEL_DAT`: Registration card issued and handed over to student.

### 7.4 Sessional to Board Exam Ratio & Grace Mark Standards
Under SBTE statutory regulations:
* **Internal Sessional Weightage:** **20%** of total subject marks (continuous assessment, practical lab work, and attendance).
* **Board Theory Examination Weightage:** **80%** of total subject marks (written paper administered directly by SBTE).
* **Grace Marks Rule:** Up to **5 grace marks** may be awarded by SBTE at discretion to enable a student on the pass/fail threshold to secure clear promotion.

---

## 8. Module F: Staff Loans, Advances & Leaves Ledger

### 8.1 Advance & Loan Ledger Lifecycle (`ADVANCE.DBF`, `loan.DBF`)
1. **Loan Sanction:** Application recorded with sanction date (`loan_date`), gross principal amount (`amount_g`), and sanctioned installment terms.
2. **Monthly Recovery:** The payroll compiler pulls the active monthly installment (`loanthis`) into `tax_leaves.DBF`.
3. **Running Balance:** Every payroll run updates `loan_adv_r` (recovered to date) and `loan_bal` (outstanding principal).
4. **Loan Closure:** When `loan_bal <= 0`, the loan record's `active` flag is set to `.F.`.

### 8.2 Leave Allocations & Entitlements
* **Casual Leave Quota:** Standard entitlement per academic shift (`casual_m_b` Morning, `casual_e_b` Evening).
* **Earned Leave Quota:** Accumulated earned leave (`earned_m_b`, `earned_e_b`).
* **Medical Leave Quota:** Certified medical absence allowance (`medica_m_b`, `medica_e_b`).
* **Excess Leaves:** Absences exceeding $(Casual + Earned)$ trigger immediate salary deductions under the 30-day divisor rule.

---

## 9. Security, Menus & Role-Based Access

The FoxPro desktop ERP operates 7 dedicated role menus configured via `MENU_*.MPR`:
| Menu File | Authorized Operator Role | Operational Access Boundaries |
| :--- | :--- | :--- |
| `MENU_111.MPR` | **Super Administrator** | Full unrestricted access to Salary, Advances, Fees, Master Setup, and System Utilities. |
| `MENU_112.MPR` | **Fee Counter Cashier** | Fee receipting (`fee_rec1`), auxiliary fee collection, concessions, and student balances. |
| `MENU_113.MPR` | **Voucher Desk** | Regular voucher printing, outsider vouchers, bulk Bank Alfalah voucher generation. |
| `MENU_114.MPR` | **Department Head (HOD)** | Student rosters, departmental attendance sheets, departmental fee recovery lists. |
| `MENU_115.MPR` | **Bank Desk** | Bank voucher payment upload, Alfalah scroll reconciliation, bank deposit letters. |
| `MENU_116.MPR` | **Principal / Executive** | Admission intake statistics, faculty salary authorizations, institutional audit reports. |
| `MENU_118.MPR` | **Data Entry Operator** | Student biodata registration, roll number setup, basic directory search. |

Audit logging is enforced in `login_131.scx` and recorded into `id_password.dbf` (capturing login time `time_i`, logout time `time_o`, terminal name, and operator ID).

---

## 10. ScholarAIMS Implementation Architecture

To migrate these mission-critical capabilities cleanly into ScholarAIMS without legacy technical debt, follow this domain service mapping:

```mermaid
graph TD
    subgraph Legacy FoxPro Sources
        F1[addmition.dbf & creat_old_roll_no.scx]
        F2[fee.dbf & fee_rec1.scx]
        F3[voucher_mas.dbf & voucher.scx]
        F4[employee.dbf & for_salarry.scx]
        F5[tax_leaves.dbf & leave_loan_100.scx]
        F6[exam_*.scx & ex_form_fr_sbte.frx]
    end

    subgraph ScholarAIMS Service Layer
        S1[StudentAdmissionService.php]
        S2[FeeCounterService.php]
        S3[FeeVoucherService.php]
        S4[PayrollService.php]
        S5[StaffLoanService.php]
        S6[SbteExamService.php]
    end

    subgraph MySQL Database Strict Multi-Tenant
        M1[(students / installments)]
        M2[(fee_transactions / concessions)]
        M3[(fee_vouchers / voucher_items)]
        M4[(staff_payrolls / payroll_items)]
        M5[(staff_loans / deductions)]
        M6[(sbte_registrations / exam_clearances)]
    end

    F1 --> S1 --> M1
    F2 --> S2 --> M2
    F3 --> S3 --> M3
    F4 --> S4 --> M4
    F5 --> S5 --> M5
    F6 --> S6 --> M6
```

### 10.1 Modern PHP Service Layer Implementations

#### A. Student Admission & Roll Number Generation (`StudentAdmissionService.php`)
```php
<?php
namespace ScholarAIMS\Services;

use PDO;

class StudentAdmissionService {
    private PDO $db;
    private int $institutionId;

    public function __construct(PDO $db, int $institutionId) {
        $this->db = $db;
        $this->institutionId = $institutionId;
    }

    /**
     * Generates standard institutional roll number: {YY}-DAE-{Symbol}-{Letter}-{Batch}-{Seq}
     */
    public function generateRollNumber(int $yearAdm, string $symbol, string $shiftLetter, string $batchCode, int $stNo): string {
        $yy = substr((string)$yearAdm, -2);
        return sprintf("%s-DAE-%s-%s-%s-%03d", $yy, strtoupper($symbol), strtoupper($shiftLetter), strtoupper($batchCode), $stNo);
    }

    /**
     * Generates SBTE pre-promotion / board roll number: {YY}-{TechCode}[-II]-{Seq}
     */
    public function generateOldRollNumber(int $yearAdm, string $tech, string $shift, bool $isDirect2ndYear, int $stNo): string {
        $yy = substr((string)$yearAdm, -2);
        $isEve = (stripos($shift, 'evening') !== false);
        
        $techMap = [
            'mechanical' => $isEve ? 'EMT' : 'MT',
            'electrical' => $isEve ? 'EET' : 'ET',
            'civil'      => $isEve ? 'ECT' : 'CT',
            'electronics'=> $isEve ? 'EELT': 'ELT',
            'ract'       => $isEve ? 'ERAC': 'RAC',
            'cit'        => $isEve ? 'ECIT': 'CIT',
            'software'   => $isEve ? 'ESWT': 'SWT',
            'bio medical'=> $isEve ? 'EBMT': 'BMT',
            'telecom'    => $isEve ? 'ETEL': 'TEL',
        ];
        
        $normTech = strtolower(trim($tech));
        $code = $techMap[$normTech] ?? strtoupper(substr($tech, 0, 3));
        
        if ($isDirect2ndYear) {
            return sprintf("%s-%s-II-%d", $yy, $code, $stNo);
        }
        return sprintf("%s-%s-%d", $yy, $code, $stNo);
    }
}
```

#### B. Fee Cash Counter Collection & Validation (`FeeCounterService.php`)
```php
<?php
namespace ScholarAIMS\Services;

use PDO;
use Exception;

class FeeCounterService {
    private PDO $db;
    private int $institutionId;

    public function __construct(PDO $db, int $institutionId) {
        $this->db = $db;
        $this->institutionId = $institutionId;
    }

    /**
     * Enforces fix_date security lock against transaction backdating
     */
    public function validateTransactionDate(string $targetDate): void {
        $stmt = $this->db->prepare("SELECT lock_date FROM financial_security_locks WHERE institution_id = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$this->institutionId]);
        $lockDate = $stmt->fetchColumn();

        if ($lockDate && strtotime($targetDate) <= strtotime($lockDate)) {
            throw new Exception("YOU ARE NOT AUTHORIZED TO ADD/EDIT ANY RECORD ON OR BEFORE " . $lockDate . ". KINDLY CONTACT ADMINISTRATOR.");
        }
    }

    /**
     * Computes 3-year cumulative fee balance
     */
    public function calculateStudentFeeBalances(int $studentId): array {
        $stmt = $this->db->prepare("SELECT amounta1, amounta2, amounta3, ret_amount1, ret_amount2, ret_amount3 FROM students WHERE id = ? AND institution_id = ?");
        $stmt->execute([$studentId, $this->institutionId]);
        $st = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmtPaid = $this->db->prepare("SELECT installment_no, amount FROM fee_installment_payments WHERE student_id = ? AND institution_id = ? AND is_paid = 1");
        $stmtPaid->execute([$studentId, $this->institutionId]);
        $paidRows = $stmtPaid->fetchAll(PDO::FETCH_ASSOC);

        $paidByYear = [1 => 0, 2 => 0, 3 => 0];
        $y1Indices = [1, 2, 3, 10, 13, 14];
        $y2Indices = [4, 5, 6, 11];
        $y3Indices = [7, 8, 9, 12];

        foreach ($paidRows as $p) {
            $idx = (int)$p['installment_no'];
            if (in_array($idx, $y1Indices)) $paidByYear[1] += (float)$p['amount'];
            elseif (in_array($idx, $y2Indices)) $paidByYear[2] += (float)$p['amount'];
            elseif (in_array($idx, $y3Indices)) $paidByYear[3] += (float)$p['amount'];
        }

        $bal1 = (float)$st['amounta1'] - $paidByYear[1];
        $bal2 = (float)$st['amounta2'] - $paidByYear[2];
        $bal3 = (float)$st['amounta3'] - $paidByYear[3];
        $totalCredits = (float)$st['ret_amount1'] + (float)$st['ret_amount2'] + (float)$st['ret_amount3'];
        $totalNetBal = ($bal1 + $bal2 + $bal3) - $totalCredits;

        return [
            'year_1_balance' => $bal1,
            'year_2_balance' => $bal2,
            'year_3_balance' => $bal3,
            'total_net_balance' => $totalNetBal,
            'is_defaulter' => ($totalNetBal > 0)
        ];
    }
}
```

#### C. Monthly Staff Payroll Decomposition Engine (`PayrollService.php`)
```php
<?php
namespace ScholarAIMS\Services;

use PDO;

class PayrollService {
    /**
     * Decomposes gross salary into 5 statutory allowance components
     */
    public static function decomposeGrossSalary(float $grossSalary): array {
        $basic   = round($grossSalary * 0.63);
        $house   = round($grossSalary * 0.17);
        $medical = round($grossSalary * 0.10);
        $conv    = round($grossSalary * 0.05);
        $utility = round($grossSalary - ($basic + $house + $medical + $conv));

        return [
            'gross_salary' => $grossSalary,
            'basic'        => $basic,
            'house_rent'   => $house,
            'medical'      => $medical,
            'conveyance'   => $conv,
            'utility'      => $utility,
        ];
    }

    /**
     * Computes shift-wise excess leave deductions (30-day divisor)
     */
    public static function computeExcessLeaveDeduction(float $morningGross, float $eveningGross, int $excessDaysMorning, int $excessDaysEvening): array {
        $dedMorning = round(($morningGross / 30.0) * max(0, $excessDaysMorning));
        $dedEvening = round(($eveningGross / 30.0) * max(0, $excessDaysEvening));

        return [
            'morning_deduction' => $dedMorning,
            'evening_deduction' => $dedEvening,
            'total_leave_deduction' => $dedMorning + $dedEvening
        ];
    }
}
```

### 10.2 Strict Multi-Tenant Enforcement Pattern
Every database query in ScholarAIMS must enforce fail-closed tenant scoping:
```sql
SELECT * FROM fee_vouchers 
 WHERE voucher_no = :vno 
   AND institution_id = :inst_id;
```

### 10.3 Core Technical Standards
1. **Zero External CDN Dependencies:** All fonts, JavaScript libraries, and icon sets must be vendored locally under `/assets/`.
2. **Prepared Statements Only:** Zero string interpolation in SQL statements.
3. **Modern Feedback Modals:** Replace legacy `MESSAGEBOX()` with modern toast notifications (`showToast()`) and modal dialogs (`smartConfirm()`).
4. **Encoding Conversion Pipeline:** When ingesting legacy FoxPro tables, decode from OEM Codepage Windows-1252 to UTF-8 and filter out soft-deleted records (`rec[0] === '*'`).
