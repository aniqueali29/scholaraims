# FoxPro to ScholarAIMS Migration & Logic Extraction Guide

> **Purpose:**  
> This guide outlines the blueprint, methodology, and tools for extracting legacy business rules, formulas, schemas, and data from the college's existing FoxPro ERP and rebuilding them cleanly within ScholarAIMS.

---

## 1. Overview & Context

The college/institute currently operates an internal desktop ERP built in Microsoft Visual FoxPro (VFP 2.x - 9.0). This system encapsulates years of institution-specific business logic:
* Student fee structures, late fine rules, and installment schedules.
* Bank challan generation, bank scrolls, and payment reconciliation.
* Staff payroll, gross salary calculations, allowances, and deductions.
* Statutory deductions including **EOBI** (Employees' Old-Age Benefits Institution) contributions.
* Chart of accounts, cash/bank receipt vouchers (CRV/BRV), and general ledgers.

Rather than copying the confusing, outdated UX of FoxPro, the goal is to **deconstruct the business logic and formulas**, verify them with management, and implement them into **ScholarAIMS's modern PHP Service Layer**.

---

## 2. FoxPro File Architecture & Where Logic Resides

When you pull files from the legacy server, understand what each file format contains:

| File Extension | Content Type | Role in Migration |
| :--- | :--- | :--- |
| **`.PRG`** | **Program / Procedure Code** | **Highest Priority.** Contains pure procedural business calculations (EOBI formulas, fee compounding, voucher debit/credit posting routines). |
| **`.SCX` / `.SCT`** | **Screen / Form Files** | Contains UI definitions and form event logic (`Valid`, `Click`, `InteractiveChange`, `LostFocus`). `.sct` holds memo code. |
| **`.DBF`** | **Database Tables** | Holds raw records and field schemas (Field Name, Type, Length, Decimals). |
| **`.FPT`** | **Memo Storage** | Binary/text memo storage attached to `.dbf` files (e.g., student remarks, long descriptions). |
| **`.CDX` / `.IDX`** | **Indexes** | Compound/individual indexes. Not needed for import (indexes are rebuilt via MySQL schemas). |
| **`.FRX` / `.FRT`** | **Reports** | Report designs. Useful for checking summary calculations, totals, and invoice layouts. |
| **`.PJX` / `.PJT`** | **Project Manager** | The main project file. Lists all `.prg`, `.scx`, and `.dbf` files included in the legacy build. |
| **`.FXP`** | **Compiled Bytecode** | Compiled output of `.prg`. Can be safely ignored if source `.prg` is present. |

---

## 3. What to Extract from the Legacy Server

Do **not** copy the entire server drive. Focus strictly on:

### ✅ Files to Copy:
1. All `.PRG` files (contains all core formulas and scripts).
2. All `.SCX` and `.SCT` files (form code and workflows).
3. The `.PJX` / `.PJT` file (gives the project map and entry point).
4. Master `.DBF` files with their `.FPT` companions (e.g., Students, Employees, Accounts, Fee Heads).
5. Any `.H` or `.INC` header/constant definition files.

### ❌ Files to Ignore:
* `.FXP`, `.APP`, `.EXE` (compiled binaries).
* `.TMP`, `.BAK`, `*.$*` (temporary files and backups).
* `.CDX`, `.IDX` (can be regenerated or replaced by MySQL indexes).

---

## 4. Phase-by-Phase Execution Plan

```
[Phase 1: File Gathering]
         ↓
[Phase 2: Logic Extraction (FoxPro → Plain English/Urdu)]
         ↓
[Phase 3: Verification with College Administration]
         ↓
[Phase 4: ScholarAIMS Clean Implementation (Service Layer)]
         ↓
[Phase 5: Data Migration & Opening Balances (ETL)]
```

### Phase 1: Module-by-Module Selection
Tackle the system one bounded domain at a time:
1. **Module A:** Fees, Fines & Bank Vouchers.
2. **Module B:** Staff Payroll & EOBI Deductions.
3. **Module C:** Student Registration & Class Promotion.
4. **Module D:** General Accounting & Financial Ledgers.

### Phase 2: Logic Extraction & Translation
Feed or inspect the relevant `.prg` and `.sct` files. Antigravity will extract:
* **Inputs:** What fields trigger the calculation?
* **Formulas:** Exact arithmetic (percentages, slabs, minimum wage caps).
* **Conditions:** Grace periods, waivers, role exemptions.

**Common FoxPro Code Patterns to Recognize:**
* `SCAN ... ENDSCAN`: Iterating through rows (equivalent to `foreach ($rows as $row)`).
* `SEEK <value>`: Indexed lookup (equivalent to `SELECT ... WHERE key = ?`).
* `REPLACE field WITH value`: Updating a column.
* `SELECT ... INTO CURSOR`: Temporary in-memory table.
* `IIF(condition, true_val, false_val)`: Ternary operator.

### Phase 3: College Policy Verification
Legacy code often contains outdated values (e.g., old minimum wage numbers from 2018 or outdated tax slabs). Before coding into PHP:
1. Present the extracted formula to the user/college accountant:
   > *"FoxPro was calculating EOBI as 5% employer contribution capped at Rs. X. Does the college use the updated current year statutory cap?"*
2. Confirm the desired modern behavior.

### Phase 4: ScholarAIMS Implementation
Implement within ScholarAIMS's strict architectural standard:
* **Service Layer (`includes/*Service.php`):** Clean, isolated business logic.
* **Prepared SQL Statements:** Zero SQL injection risks.
* **Tenant Isolation:** Every query explicitly filtered by `institution_id`.
* **CSRF & Modern UI:** Modern responsive web forms with `showToast()` and `smartConfirm()`.

### Phase 5: Historical Data Migration (ETL)
* Use Python (`dbfread`) or modern DBF-to-CSV tools to extract clean tables.
* Handle encoding: Legacy FoxPro often uses **OEM Codepage 437 or Windows-1252**. Convert to **UTF-8**.
* Filter deleted records (FoxPro soft-deletes records with a delete byte; only import records where `DELETED() == .F.`).
* Insert into ScholarAIMS database with the target `institution_id`.

---

## 5. Domain Breakdown & Calculation Reference

### 5.1 Fee Management & Bank Challans
* **Challan Structure:** Fee heads (Tuition, Admission, Lab, Library, Exam, Sports).
* **Late Fee Rules:**
  * Fixed fine after due date (e.g., Rs. 500 flat after 10th of the month), or
  * Progressive fine (e.g., Rs. 50/day up to a maximum cap).
* **Bank Reconciliation:** Match bank statement/scroll against student enrollment numbers and marks challans as `PAID`.

### 5.2 Payroll & Statutory Deductions (Pakistan)
* **Gross Salary Calculation:**
  $$\text{Gross} = \text{Basic Pay} + \text{House Rent} + \text{Medical} + \text{Conveyance} + \text{Special Allowances}$$
* **EOBI (Employees' Old-Age Benefits Institution):**
  * **Employee Share:** Typically 1% of the notified minimum wage.
  * **Employer Share:** Typically 5% of the notified minimum wage.
  * In FoxPro, check if the formula uses actual basic salary or the government statutory minimum wage ceiling.
* **Income Tax:** Annual tax slab calculation broken down into monthly deductions.
* **Provident Fund (if applicable):** Percentage of basic pay matched by employer.

---

## 6. Helpful Python Extraction Scripts

When working with `.dbf` or extracting code from `.scx`/`.sct` forms without installing Visual FoxPro:

### Inspecting DBF Schema & Records (Python `dbfread`)
```python
# pip install dbfread
from dbfread import DBF

table = DBF('STUDENTS.DBF', load=True, encoding='cp1252')

print("Field Names & Types:")
for field in table.fields:
    print(f"- {field.name}: {field.type} (length {field.length})")

print(f"\nTotal Records: {len(table)}")
for record in list(table)[:3]: # preview first 3 records
    print(record)
```

### Extracting Code Embedded Inside FoxPro Forms (`.sct` / `.scx`)
FoxPro `.scx` files are actually `.dbf` files internally, and `.sct` is the memo file storing event code:
```python
from dbfread import DBF

# Open SCX as a table
form_table = DBF('fee_voucher.scx', load=True, encoding='cp1252')

for record in form_table:
    # Methods field contains embedded FoxPro procedure code
    methods = record.get('METHODS')
    obj_name = record.get('OBJNAME')
    if methods and methods.strip():
        print(f"--- Object: {obj_name} ---")
        print(methods)
        print("=" * 40)
```

---

## 7. Next Steps Checklist for the Developer

- [ ] Obtain read-only archive of legacy `.prg` files and relevant `.dbf` master schemas from the private server.
- [ ] Select the first target module (Recommended: **Fee Challans & Bank Vouchers** OR **Staff Payroll & EOBI**).
- [ ] Share the specific `.prg` file in the conversation.
- [ ] Review extracted rules and verify with college management.
- [ ] Build the corresponding ScholarAIMS Service, View partials, and test specs.
