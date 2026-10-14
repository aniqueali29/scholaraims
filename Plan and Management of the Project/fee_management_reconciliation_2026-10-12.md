# Management Fee Workbook Reconciliation — 2026-10-12

## Scope

- Authoritative source: `C:\Users\hp\Desktop\fees.xlsx`
- Sheet: `Full 1st Year`
- Source SHA-256: `81df2ba6a3cca5dad90bd76adf42f1b2827b6ff4677a88e38b9f01563c95f6c6`
- ScholarAIMS tenant: Jinnah Polytechnic Institute (`institution_id=1`)
- Academic session: 2026-2027 (`session_id=3`)
- Audit mode: read-only. No workbook or database records were changed.

## Coverage and identity

- Workbook student entries: **368**
- Explicit cancellation entry excluded from active reconciliation: **1** (`26-DAE-MEC-M-R-67`)
- Active workbook students: **367**
- Active ScholarAIMS students: **367**
- Matched active students: **367 / 367**
- Name mismatches: **0**
- Father-name mismatches: **0**
- Workbook arithmetic failures (`fee - paid != due` or scheduled months != due): **0**

## Financial reconciliation

| Measure | Management workbook | ScholarAIMS | Difference (system − management) |
|---|---:|---:|---:|
| First-year package net | Rs. 20,952,800.00 | Rs. 20,972,800.00 | Rs. 20,000.00 |
| First-year payments | Rs. 10,311,550.00 | Rs. 10,203,050.00 | Rs. -108,500.00 |
| First-year amount due | Rs. 10,641,250.00 | Rs. 10,769,750.00 | Rs. 128,500.00 |

The system currently overstates first-year dues by **Rs. 128,500.00**. This consists of **Rs. 20,000.00** in package-total differences plus **Rs. 108,500.00** of management-verified receipts not recorded in the first-year fee ledger.

## Legitimate findings

| Finding | Students | Meaning |
|---|---:|---|
| Package total mismatch | 3 | Active contract net differs from the management-approved first-year fee. |
| Paid total mismatch | 18 | Management workbook contains paid amounts absent from the first-year ScholarAIMS ledger. |
| Due mismatch | 21 | Student outstanding balance differs after applying package and payment findings. |
| Arrangement mismatch | 72 | Management provides a monthly schedule or settled lump sum, but the stored billing mode disagrees. |
| Installment amount mismatch | 3 | Stored recurring amount cannot reproduce the management-approved October–April schedule. |
| Missing receipt | 18 | A management receipt has no corresponding captured first-year fee payment. |
| Payment date mismatch | 72 | Voucher and amount match, but ScholarAIMS stores a different payment date. |
| Concession policy mismatch | 1 | The workbook concession is not represented by the stored tuition policy/discount. |
| Concession category mismatch | 2 | Admission concession category differs from management data. |
| Extra system receipt | 0 | Captured system payment has no management-workbook counterpart. |

- Students with at least one finding: **141 / 367**
- Missing management receipts: **18 students, Rs. 108,500.00 total**
- Payment-date discrepancies: **85 receipt records across 72 students**; the detailed voucher-level differences are in the exception CSV.
- Due students with management-approved October–April allocations: **332**. Of these, **71** are not stored as installment plans.
- Arrangement breakdown: **70** due accounts are stored as `deferred`, **1** due account is stored as `annual`, and **1** settled lump-sum account is incorrectly stored as `deferred`.
- Settled/non-charge students: **35**.

## High-impact package exceptions

| Roll no | Student | Management fee | System net | Management paid | System paid | Management due | System due |
|---|---|---:|---:|---:|---:|---:|---:|
| 26-AI-11 | HANIYA | Rs. 60,000.00 | Rs. 68,000.00 | Rs. 26,000.00 | Rs. 26,000.00 | Rs. 34,000.00 | Rs. 42,000.00 |
| 26-AI-32 | MUHAMMAD ABDUL REHMAN | Rs. 60,000.00 | Rs. 68,000.00 | Rs. 26,000.00 | Rs. 26,000.00 | Rs. 34,000.00 | Rs. 42,000.00 |
| 26-MT-72 | SYED KAHAF HAIDER | Rs. 56,000.00 | Rs. 60,000.00 | Rs. 56,000.00 | Rs. 56,000.00 | Rs. 0.00 | Rs. 4,000.00 |


## Recommended correction order

1. Back up the production database and preserve the workbook checksum above.
2. Correct the **3 package contracts/concession records** first.
3. Post the **18 missing receipts** through the normal payment service using the workbook voucher/date as audit evidence; do not edit invoice headers alone.
4. Rebuild the **72 mismatched arrangements** from the workbook month allocations. Do not bulk-convert without preserving already-captured payments.
5. Correct payment dates only through an audited reconciliation operation because dates affect accounting periods; 72 students are affected.
6. Re-run this reconciliation and require zero fee, paid, and due mismatches before treating the invoice page as financially authoritative.

## Generated detail files

- `fee_management_reconciliation_all_students_2026-10-12.csv` — all 367 active students.
- `fee_management_reconciliation_exceptions_2026-10-12.csv` — only the 141 students with findings.
