# Fee Reports Legacy Parity Issues

This document records why the current standalone `fee_reports.php` page does not yet match the individual legacy/FoxPro reporting logic. The goal is not to make the page prettier; the goal is to make every finance report answer the same operational question that the legacy system answered, while keeping ScholarAIMS configurable for every institution.

Important boundary: FoxPro is a reference implementation, not a product template. JPI-specific values such as bank name, board name, challan layout, installment count, fee heads, concession labels, and clearance rules must become institution configuration. They must not be hardcoded into ScholarAIMS reporting.

## Current Problem

The current ScholarAIMS page is a combined analytics dashboard:

- `student_management/fee_reports.php`
- `student_management/views/fees/fee_reports_layout.php`
- `student_management/views/fee_reports/*`
- `includes/FeeService.php::getPaymentReport()`

It combines collections, defaulters, bank reconciliation, fee heads, ledger reports, and finance rollup into one generic reporting surface.

FoxPro did not work like this. FoxPro used separate operational reports/forms for separate jobs: challan printing, daily cash collection, student balance, defaulter clearance, bank scroll, fee head catalog, and daybook/cashbook. Each report had its own filters, formulas, and print layout.

## Legacy Sources That Matter

Primary fee/reporting sources from the current FoxPro extraction:

- `addmition.dbf`: student master plus institution-specific installment fields.
- `fee.dbf`: standard fee structures, concession fee totals, yearly fee ceilings.
- `other_fee.dbf`, `other_fee_ii.dbf`: project, study visit, convocation, repeat/board fees.
- `voucher_mas.dbf`: challan master.
- `voucher_det.dbf`: challan line items.
- `VOUCHER102.dbf`: historical challan/payment archive.
- `fee_rec1.scx`: cash counter collection and student balance logic.
- `voucher.scx`, `voucher1.frx`: challan number generation and bank challan print format.
- `exemption.scx`: concession/freeship fee calculations.
- `exam_3rd_conv_print.scx`: exam/admit-card defaulter report.
- `cash_rec.scx`, `bank_rec.scx`, `vouch.dbf`: cashbook, bankbook, voucher/daybook reports.

These names describe the legacy source files. They do not mean the modern product should expose JPI-only report labels.

## Product Rule

Build a configurable reporting engine, not a JPI clone.

Institution-level configuration should control:

- fee cycle/installment structure
- academic board label
- bank/challan format
- challan copy count and line padding
- fee head catalog
- concession/freeship labels
- exam clearance fee requirements
- cashier/payment counter labels
- export templates and report titles

JPI can be seeded as one institution profile. New institutions must be able to use the same report engine with their own board, banks, fee heads, installment model, and print formats.

## Major Gaps

### 1. One Generic Page Is Replacing Many FoxPro Reports

Current behavior:

- One `fee_reports.php` page renders many tabs.
- All tabs share the same high-level date preset filter.
- The page behaves like a dashboard, not like separate report modules.

FoxPro behavior:

- Reports were purpose-specific.
- A cashier report, challan report, bank scroll report, defaulter report, and exam clearance report were different outputs.
- Each report used different source fields and filters.

Issue:

The current page can look modern but still be logically wrong because it merges report meanings.

Required direction:

Split report logic by report type at service level. Keep one UI page if desired, but each tab must call a dedicated report method with legacy-compatible formulas driven by institution configuration.

Suggested service methods:

- `getDailyCashCollectionReport()`
- `getChallanRegisterReport()`
- `getStudentInstallmentBalanceReport()`
- `getDefaulterClearanceReport()`
- `getOtherFeeReport()`
- `getBankScrollReport()`
- `getCashBookReport()`
- `getBankBookReport()`

### 2. Reporting Filters Do Not Match FoxPro Operational Filters

Current behavior:

- Filters are `this_week`, `this_month`, `this_year`, and `custom`.
- Active academic session is applied globally.

FoxPro behavior:

- Reports commonly filter by:
  - admission year (`year_adm`)
  - technology/department (`tech`)
  - shift
  - class/year
  - installment number
  - challan number
  - cashier/operator
  - voucher date
  - bank/scroll date
  - paid/unpaid installment flag

Issue:

A date-only dashboard cannot reproduce FoxPro's individual reports.

Required direction:

Each report needs its own filter contract. Do not force all finance reports through the same date presets.

### 3. Outstanding Balance Formula Is Not Legacy Equivalent

Current behavior:

`FeeService::getPaymentReport()` calculates outstanding from `fee_invoices`:

```sql
SUM(GREATEST(0, total_amount - paid_amount))
WHERE status IN ('unpaid', 'partial', 'overdue')
```

FoxPro behavior:

In the current FoxPro source, student balance is calculated from a 14-installment model:

- Year 1: installments `1, 2, 3, 10, 13, 14`
- Year 2: installments `4, 5, 6, 11`
- Year 3: installments `7, 8, 9, 12`

Plus retained amounts:

- `ret_amoun1`
- `ret_amoun2`
- `ret_amoun3`

Issue:

Invoice open balance is not the same as legacy cumulative student fee balance. FoxPro reports reason about installment/year balances, not only invoice rows.

Required direction:

Add an institution-configurable installment balance report that computes:

- year 1 balance
- year 2 balance
- year 3 balance
- total net balance
- repeat/deficiency fee balance
- other fee balances

For JPI, the configured cycle would be the 14-installment FoxPro model. For another institution, this might be monthly, term-wise, semester-wise, annual, or custom.

### 4. Collections Report Missing Cashier Audit Fields

Current behavior:

The collection table shows date, receipt, student, class, session, invoice title, method, amount.

FoxPro behavior:

`fee_rec1.scx` stamps operational audit fields:

- paid flag: `am{i}`
- payment date: `da{i}`
- payment time: `tm{i}`
- cashier/operator: `nam{i}`

Issue:

The report is useful for analytics but incomplete for cashier accountability.

Required direction:

Collection reports should include:

- cashier/operator
- payment time
- challan/voucher number
- installment number
- reversal/void status
- payment counter/method
- receipt print reference

### 5. Payment Allocation Does Not Show Legacy Allocation Behavior

Current behavior:

Reports show the captured payment amount linked to an invoice.

FoxPro behavior:

Cash counter collection clears balances in an operational order:

- oldest unpaid arrears
- current installment
- fines/other balances

Issue:

The report does not explain which installment or arrear was cleared by the payment.

Required direction:

Report from payment allocation/item tables where possible, not only `fee_payments.amount`.

### 6. Challan Register Is Missing As A First-Class Report

Current behavior:

Challan data appears indirectly through invoice/consumer number fields.

FoxPro behavior:

`voucher_mas.dbf` and `voucher_det.dbf` form a separate challan register in the FoxPro source:

- challan number format: `YEAR(DATE()) + " - " + PADL(cno, 6, "0")`
- master header stores student, roll number, technology, class, term, issue date
- details store fee heads and amounts
- print layout uses a configured copy count and line-item padding

Issue:

Invoice reporting is not the same thing as challan register reporting.

Required direction:

Create a dedicated challan register report with:

- challan no
- issue date
- student/roll/class/technology/shift
- installment/term
- fee heads
- total
- paid/unpaid status
- print/export action

The challan number formula, bank name, copy labels, and line padding must come from institution settings.

### 7. Fee Head Breakdown Is Approximate For Legacy Data

Current behavior:

The fee-head tab uses `fee_invoice_items` when available, otherwise falls back to invoice title classification.

FoxPro behavior:

Fee heads come from fixed fee structure fields and DBFs:

- `fee.dbf`
- `other_name.DBF`
- `voucher_other_name.DBF`
- `voucher_det.dbf`

Issue:

Title-based classification can misclassify legacy fees. FoxPro reports depend on exact fee heads, not guessed invoice titles.

Required direction:

Legacy-compatible reports must prefer itemized fee head rows. If rows are not itemized, mark the report as incomplete instead of silently guessing.

### 8. Concession/Freeship Reporting Is Not Equivalent

Current behavior:

The reports summarize `discount_amount` from invoices.

FoxPro behavior:

Concessions are different fee structures:

- `None`
- `Half`
- `Full`
- `Re_Adm`

These modify yearly payable totals before installments are generated.

Issue:

Reporting invoice discounts does not fully explain FoxPro concessions because FoxPro stores payable plan totals after concession logic.

Required direction:

Add concession/freeship reporting by fee plan/short code, using configurable labels:

- full fee
- half freeship
- full freeship
- quarter freeship
- staff ward
- sibling
- re-admission

### 9. Defaulter Report Does Not Match Exam Clearance Logic

Current behavior:

Defaulters are invoices with open balances, sorted by balance and overdue days, limited to 500 rows.

FoxPro behavior:

Exam/admit-card defaulter reporting checks:

- cumulative configured installment balance
- convocation fee
- project fee
- study visit fee
- repeat/board dues

Issue:

An invoice defaulter list is not enough for board/exam clearance.

Required direction:

Create a separate `Exam Clearance Defaulters` report. It should not be mixed with ordinary invoice aging. The required clearance heads must come from institution/board configuration, not hardcoded JPI/SBTE assumptions.

### 10. Bank Scroll Report Is Currently Not FoxPro-Ready

Current behavior:

The payment report returns an empty bank reconciliation structure because bank scroll reporting is temporarily retired.

FoxPro behavior:

Bank desk reports reconcile challan payments and bank scroll/deposit records as a separate operational flow.

Issue:

The UI still exposes bank reconciliation style reporting, but the service intentionally returns no data in this report context.

Required direction:

Either:

- remove bank reconciliation from `fee_reports.php` for now, or
- restore it as a dedicated bank scroll report backed by active bank scroll tables and tests.

Do not leave a visible report tab that always shows empty data while claiming legacy parity.

### 11. Daybook/Ledger Reports Are Mixed Into Fee Reports

Current behavior:

`fee_reports.php` pulls trial balance, cash book, bank book, voucher summary, fee reconciliation, and receivable aging.

FoxPro behavior:

Daybook/cashbook/bankbook are accounting reports, not ordinary fee collection reports.

Issue:

This makes the page overloaded and causes unclear ownership between Fee Reports and Accounting Daybook.

Required direction:

Keep accounting reports under Daybook/Accounting, then link to them from Fee Reports only when needed.

### 12. Export/Print Output Does Not Match Individual FoxPro FRX Reports

Current behavior:

Export uses generic preview/export routes.

FoxPro behavior:

FRX reports were print-first operational documents with fixed layouts.

Examples:

- challan 4-copy layout
- cash collection register
- defaulter list
- bank deposit/scroll report
- salary/statutory reports

Issue:

Generic export is not enough when an institution expects exact operational formats.

Required direction:

Each report type needs its own export template and filename. Templates should be selected from institution configuration where formatting differs by school, bank, or board.

## Recommended Rebuild Order

1. Freeze the current `fee_reports.php` page as an analytics overview only.
2. Add separate report methods in `FeeService` for legacy-compatible report types.
3. Start with the most operational reports:
   - Daily Cash Collection Register
   - Student Installment Balance / Defaulter Register
   - Challan Register
   - Other Fee / Board Fee Register
4. Move bank scroll reporting out of the generic page until its backend is active again.
5. Keep Daybook reports owned by `DaybookService` and the Accounting Daybook module.
6. Add one parity test per report formula before UI polish.
7. Seed JPI/FoxPro settings as one profile only after the generic configuration path exists.

## Acceptance Checklist

A legacy-parity report is complete only when:

- It uses the same source business concept as the legacy report, not just a similar modern table.
- It supports the same operational filters.
- It shows cashier/operator audit fields where the legacy report did.
- It handles institution-configured installment/year mapping.
- It separates tuition, other fee, board/repeat fee, and retained amounts.
- It does not guess fee heads from invoice titles when itemized data is required.
- It exports in a report-specific layout.
- It is tenant-scoped by `institution_id`.
- It has a targeted automated test for the core formula.
- It has no hardcoded JPI-only names, amounts, banks, board labels, or fee heads.

## Bottom Line

The current standalone report page is acceptable as a modern finance overview, but it should not be treated as legacy reporting parity. ScholarAIMS needs separate report logic per legacy report type, backed by institution configuration. JPI/FoxPro should be one seeded configuration profile, not the hardcoded default for every customer.
