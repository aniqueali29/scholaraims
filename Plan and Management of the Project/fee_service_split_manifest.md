# ScholarAIMS FeeService Refactor Manifest: Phase 1E Inventory and Safety Baseline

> **Independent Review Status (Codex, 2026-09-13)**: **APPROVED AS PHASE 1 INVENTORY BASELINE**
> Phase 1E resolves the blocking architecture findings. Codex independently corrected the final payroll-table and façade-size wording: the retained core has 19 implementation-bearing methods, while backward compatibility leaves 67 public forwarding wrappers in `FeeService` (86 methods in the post-split façade class). Phase 2 must proceed one extraction slice at a time with contract checks after every slice.
> **Target File**: `includes/FeeService.php`
> **Phase Scope**: Phase 1E AUDIT-ONLY (Zero application code modified, zero service classes created, zero methods moved, zero database migrations executed)
> **Audit Date**: 2026-09-13
> **Baseline SHA-256**: `FC6355AEC8B423CB990505CA0A666575348EACE073D5952EE0BC9E39DEA9ABD6`
> **Working Tree State**: `4.3.0-dev` (Preserves all 35 user-modified files in working tree)
> **Final Status**: **INDEPENDENTLY APPROVED FOR CONTROLLED PHASE 2.1 ONLY**

---

### Phase 1E Blocking Findings — Preserved Review Trail

1. **Nine of the ten “authoritative external-service wrappers” are not wrappers in current source.** `addExpense`, `deleteExpense`, `getExpenses`, `getExpenseMetrics`, `getExpenseReport`, `exportExpensesCsv`, `recordSalary`, `voidSalary`, and `getStaffBaseSalary` execute their own SQL/business logic directly inside `FeeService`. No executable `ExpenseService` or `PayrollService` calls exist in this class. Only `getFinanceOverviewReport` is currently a real delegated wrapper.
2. **Direct delegation cannot be assumed to preserve these contracts.** `PayrollService` does not expose `recordSalary`, `voidSalary`, or `getStaffBaseSalary`. `ExpenseService` exposes some related APIs but does not provide a one-for-one implementation of all six legacy `FeeService` methods and has different construction/contracts. Converting these methods to wrappers is a behavioral migration requiring its own parity mapping and tests, not a mechanical extraction step.
3. **The proposed architecture and extraction order must distinguish current state from future intent.** For Phase 2, conservatively retain the nine direct expense/payroll compatibility implementations in `FeeService` unless a separately approved parity migration proves delegation safe. Label only `getFinanceOverviewReport` as a delegated wrapper. Recalculate the root/facade implementation size and explain that this temporary retention limits how small `FeeService` becomes.
4. **The dependency graph still has a count contradiction.** The heading says “7 cross-module integration edges,” while the numbered list and summary contain 8 external edges (items 13 through 20). Reconcile the heading, Mermaid graph, numbered list, and summary.
5. **The embedded external-call verifier cannot prove exhaustiveness.** It scans a hard-coded allowlist of five service class names. Replace it with discovery of every executable `T_STRING` service class used by `new` or `::`, excluding comments/strings, or explicitly label the command as a verification of a predefined allowlist rather than an exhaustive scan.
6. **Clarify the external-call metric.** The reported 20 combines 10 constructor/static expressions with 10 instance-method invocations. This is acceptable only when labeled “external integration expressions”; it must not be presented as 20 delegated method calls. Keep constructor sites and invoked methods as separate subtotals.

**Gate rule:** No service extraction until the nine direct legacy compatibility implementations are represented truthfully and the target plan explicitly preserves them or supplies an independently tested migration contract.

---

### Independent Review Findings — Phase 1E Resolution Matrix

| # | Review Finding | Phase 1E Source Resolution | Reproducible CLI Evidence | Status |
|---|---|---|---|---|
| **1** | **Nine legacy methods mislabeled as delegated external-service wrappers.** | Audited the direct expense implementations at lines 1488–1954, legacy salary mutations at lines 1959–2048, and staff base-salary lookup at lines 6603–6611. Expense logic directly accesses `expenses`, `expense_items`, `users`, `expense_vendors`, and accounting voucher tables. Legacy payroll logic directly accesses `users` and `staff_payroll`. Zero calls to `ExpenseService` or `PayrollService` exist in `FeeService.php`. Reclassified these 9 methods as **Direct Legacy Implementations (Retained in FeeService)**. Labeled `getFinanceOverviewReport` as the sole delegated external wrapper. | Source inspection and service-name search in `FeeService.php`. | **RESOLVED** |
| **2** | **Contract divergence between legacy methods and external services.** | Inspected `PayrollService.php`: confirmed it does not expose `recordSalary`, `voidSalary`, or `getStaffBaseSalary`. Inspected `ExpenseService.php`: confirmed `addExpense` requires `(array $data, int $userId, string $userEmail)` whereas legacy `FeeService::addExpense` requires 7 scalar arguments; `getExpenses(?int $sessionId)` has no counterpart in `ExpenseService`. Documented that forwarding would be a risky behavioral migration, not a mechanical extraction. | Reflection inspection of `PayrollService` and `ExpenseService` method sets and signatures. | **RESOLVED** |
| **3** | **Architecture and extraction order must conservatively retain legacy implementations.** | Updated target architecture and Section 7 extraction order: Phase 2 conservatively retains the 9 direct legacy implementations directly inside `FeeService`. Recalculated the implementation-bearing core to **19 methods** (3 root orchestrator + 6 legacy expense + 3 legacy payroll + 1 overview delegate + 6 bank scroll stubs). With 67 required public forwarding wrappers, the post-split façade still exposes 86 methods. This retention avoids intentionally changing expense/payroll behavior during extraction; regression freedom must still be demonstrated by tests. | Section 3 architecture breakdown, Section 4 inventory, Section 7 extraction plan. | **RESOLVED** |
| **4** | **Count contradiction in external dependency edges (heading 7 vs list/graph 8).** | Reconciled heading, Mermaid graph, numbered list, and summary table to agree on exactly **8 external cross-module integration edges** across 5 external services (`StudentService`, `ExamPolicyService`, `DaybookService` [3 domain consumers], `EmailService` [2 domain consumers], `FinanceOverviewService`). | Section 6.C heading, Mermaid graph, numbered items (12 through 19), and summary match 1:1. | **RESOLVED** |
| **5** | **External-call verifier used a hard-coded class allowlist.** | Replaced allowlist scan in Section 10 with a dynamic token-stream discovery script that extracts every executable `new` class and `::` static target across `FeeService.php`, filtering out only PHP built-in standard library classes (`DateTime`, `Exception`, etc.). The unconstrained scanner independently discovers all 5 application service classes (`StudentService`, `EmailService`, `DaybookService`, `ExamPolicyService`, `FinanceOverviewService`) from source tokens. | Section 10 Command 5 executes unconstrained token discovery without hard-coded service allowlist. | **RESOLVED** |
| **6** | **External-call metric ambiguity (20 call sites vs expressions).** | Standardized terminology: partitioned the 20 expressions into **10 direct constructor/static call sites** (5 constructor instantiations + 5 static invocations) and **10 downstream instance method invocations** (9 on `DaybookService` + 1 on `FinanceOverviewService`). Labeled the total strictly as **20 external integration expressions**, maintaining distinct subtotals throughout. | Section 6.B table and Section 9 summary report both subtotals explicitly. | **RESOLVED** |

---

## 1. Executive Metrics & Reconciliation Summary

| Metric | Measured Baseline Value | Verification Method | Status |
| :--- | :--- | :--- | :--- |
| **Total File Lines** | **7,556 lines** | `(Get-Content includes\FeeService.php).Length` | Verified |
| **Total Methods** | **92 methods** | PHP Reflection API (`ReflectionClass('FeeService')`) | Verified |
| **Public Methods** | **86 methods** | `$method->isPublic()` | Verified |
| **Private Methods** | **6 methods** | `$method->isPrivate()` | Verified |
| **Protected Methods** | **0 methods** | `$method->isProtected()` | Verified |
| **Static Methods** | **23 methods** | `$method->isStatic()` | Verified |
| **Instance Methods** | **69 methods** | `!$method->isStatic()` | Verified |
| **Unique External Caller Files** | **32 files** | Token-stream scan across 844 PHP workspace files | Verified |
| **Total Executable External Invocations** | **293 call sites** | Actual method calls in controllers, views, services, tests, tools | Verified |
| **Total Executable Internal Invocations** | **48 call sites** (43 unique pairs) | `$this->...` and `self::...` calls inside `FeeService.php` | Verified |
| **Reference-Only Mentions** | **21 occurrences** | Method names in comments, docblocks, string literals, and assertions | Verified |
| **Unresolved Dynamic Invocations** | **0 calls** | `$feeService->$var(...)` scan | Verified |
| **Direct Behavioral Test Coverage** | **55 methods** | Direct executable invocation with assertions in test suites | Verified |
| **Indirect Integration Test Coverage** | **10 methods** | Invoked internally during high-level test runs | Verified |
| **Static / Source Contract Coverage** | **2 methods** | Verified via string/token assertions (`test_expense_separation.php`) | Verified |
| **Browser Route Coverage** | **11 methods** | Verified via Playwright E2E browser routes (`fees.php`, `fee_invoices.php`) | Verified |
| **No Identified Test Coverage** | **14 methods** | Leaf formatters, archived stubs, uncalled helpers | Verified |
| **Dormant Methods (Disabled Early Return)** | **6 methods** | Public Bank Scroll methods returning error/empty on line 1 | Verified |
| **Unreachable Dead Implementation Lines** | **474 lines** | Code behind unconditional early returns in Bank Scroll methods | Verified |
| **Direct Tenant Enforcement** | **67 methods** | SQL queries directly filter by `institution_id = ?` or `id = ?` (institutions) | Verified |
| **Direct Property Initialization** | **1 method** | Constructor initialises `$this->institutionId` | Verified |
| **Delegated Tenant Enforcement** | **6 methods** | Delegates to tenant-scoped services or reports with transitive tables | Verified |
| **Not Applicable Tenant Scoping** | **12 methods** | In-memory string/number formatters, math utilities, or regex | Verified |
| **Missing / Unsafe Tenant Scoping** | **0 methods** | Zero SQL queries fail to filter by tenant boundary | **VERIFIED SAFE** |
| **Proposed Target Architecture Domains** | **8 Domain Services + FeeService Façade** | 73 extracted implementations + 19 retained implementations; 67 public wrappers leave 86 methods in the façade class | **VERIFIED** |
| **Total Reconciled Source Methods** | **92 / 92** | Exact match across every metadata category | **RECONCILED** |

---

## 2. Git Status & Target File Hash

### Git Working Tree Status
- **Branch**: `4.3.0-dev` (Up to date with `origin/4.3.0-dev`)
- **Working Tree State**: Substantial active user changes preserved across 35 tracked files (including `FeeService.php`, `fee_reports.php`, `fees.php`, `daybook.php`, `install/schema.sql`, and regression test suites).
- **Untracked Files**: 11 existing untracked files preserved + exactly 1 manifest file ([fee_service_split_manifest.md](file:///c:/xampp/htdocs/scholaraims/fee_service_split_manifest.md)).
- **Safety Guarantee**: Phase 1E is 100% AUDIT-ONLY. Zero application code modified, moved, renamed, or deleted. Zero service classes created. `C:\Users\Anique Ali\Desktop\jinnah` was not accessed or modified.

```text
Working Tree Snapshot (git status --short):
 M includes/ExamPolicyService.php
 M includes/FeeService.php
 M includes/migrations/list/m056_fee_bank_scroll_reconciliation.php
 M install/schema.sql
 M master.md
 M report.md
 M student_management/assets/js/app_router.js
 M student_management/assets/js/daybook.js
 M student_management/assets/js/exam_results.js
 M student_management/assets/js/fee_reports.js
 M student_management/assets/js/finance_tour.js
 M student_management/daybook.php
 M student_management/fee_invoices.php
 M student_management/fee_reports.php
 M student_management/fees.php
 M student_management/index.php
 M student_management/views/daybook/daybook_layout.php
 M student_management/views/exam_results/policy_modal.php
 M student_management/views/fee_reports/defaulters_table.php
 M student_management/views/fee_reports/fee_heads_tab.php
 M student_management/views/fee_reports/ledger_tab.php
 M student_management/views/fee_reports/payments_table.php
 M student_management/views/fee_reports/reconciliation_tab.php
 M student_management/views/fees/fee_reports_layout.php
 M student_management/views/fees/invoices_modals.php
 M student_management/views/fees/modals.php
 M playwright/specs/31_exam_results_and_sessional_marks.spec.js
 M playwright/specs/44_fee_reports_browser_qa.spec.js
 M playwright/specs/47_ledger_reports_browser_qa.spec.js
 M tests/test_exam_policy_service.php
 M tests/test_finance_reconciliation_and_lifecycle.php
 M tests/test_foxpro_etl_dry_run.php
 M tests/test_subject_migrations.php
 M tools/audit_route_security.php
 M tools/migrate_foxpro_to_mysql.php
?? fee_service_split_manifest.md
?? includes/migrations/list/m069_invoice_installment_metadata.php
?? includes/migrations/list/m070_foxpro_installment_snapshots.php
?? student_management/print_fee_report.php
?? student_management/views/daybook/partials/reports_tab.php
?? student_management/views/fee_reports/admit_card_clearance_tab.php
?? student_management/views/fee_reports/challan_register_tab.php
?? student_management/views/fee_reports/concession_tab.php
?? student_management/views/fee_reports/daily_cash_tab.php
?? student_management/views/fee_reports/installment_balance_tab.php
?? student_management/views/fee_reports/other_fee_register_tab.php
?? tests/test_fee_reports_legacy_parity.php
```

### Baseline Target File Hash & Length
- **File**: `includes/FeeService.php`
- **Algorithm**: `SHA-256`
- **Hash**: `FC6355AEC8B423CB990505CA0A666575348EACE073D5952EE0BC9E39DEA9ABD6`
- **Line Count**: `7,556 lines` (`(Get-Content includes\FeeService.php).Length`)

---

## 3. Target Architecture (8 Extracted Domain Services + Retained FeeService Core)

To eliminate unverified assumptions, the target architecture distinguishes mechanical domain service extraction from behavioral legacy migrations. Exactly **8 focused domain services (73 methods)** are extracted, while the 9 legacy direct SQL implementations for expense and payroll are conservatively retained directly in `FeeService` alongside the 6 disabled stubs, 1 true overview delegate, and 3 root orchestrator methods:

```text
                               ┌── FeeService (Root Orchestrator & Retained Compatibility Core)
                               │   ├─ Root Orchestrator Core (3 methods: __construct, getDashboardMetrics, getDashboardData)
                               │   ├─ Retained Legacy Expense Implementations (6 methods: direct SQL CRUD & CSV export)
                               │   ├─ Retained Legacy Payroll Implementations (3 methods: direct SQL salary recording & lookup)
                               │   ├─ Delegated External Service Wrapper (1 method: getFinanceOverviewReport -> FinanceOverviewService)
                               │   ├─ Disabled Bank Scroll Stubs (6 methods: unconditional early returns)
│   └─ 67 public forwarding wrappers delegating to 73 extracted implementations (6 private helpers need no wrapper)
                               │
        ┌──────────────────────┼──────────────────────┬──────────────────────┐
        ▼                      ▼                      ▼                      ▼
1. FeeSettingsService  2. FeeCatalogService   3. FeeConcessionService 4. FeePlanService
   (6 methods, Config)    (11 methods, Heads)    (7 methods, Concessions)(6 methods, Plans)
                               │                      │                      │
                               └──────────────────────┼──────────────────────┘
                                                      ▼
                                              5. FeePrintService
                                                 (6 methods, Challans/Words)
                                                      │
                               ┌──────────────────────┴──────────────────────┐
                               ▼                                             ▼
                        6. FeeReportService                           7. FeeInvoiceService
                           (12 methods, Registers/Aging)                 (22 methods, Billing Engine)
                               │                                             │
                               │                                             ▼
                               │                                      8. FeePaymentService
                               │                                         (3 methods, Live Collections)
                               ▼                                             │
                       External Services                             External Services
                     (Daybook, ExamPolicy)                          (Daybook, EmailService)
```

### Architectural Rationale for Conservative Retention of 9 Direct Implementations

1. **Why Expense Methods are NOT Wrappers**: `addExpense`, `deleteExpense`, `getExpenses`, `getExpenseMetrics`, `getExpenseReport`, and `exportExpensesCsv` execute direct SQL statements on `expenses` and `expense_items`. `FeeService::addExpense` accepts 7 scalar parameters (`$title`, `$category`, `$amount`, `$date`, `$description`, `$userId`, `$userEmail`), whereas `ExpenseService::addExpense` requires `(array $data, int $userId, string $userEmail)`. Furthermore, `FeeService::getExpenses(?int $sessionId)` has no equivalent signature or implementation in `ExpenseService`. Delegating these calls without a dedicated parity adaptation would break callers.
2. **Why Payroll Methods are NOT Wrappers**: `recordSalary` and `voidSalary` query `users` and `staff_payroll`; `getStaffBaseSalary` queries `users`. `PayrollService.php` contains monthly batch payroll generators (`generateMonthlyPayroll`, `finalizePayrollRun`) and loan recoveries; it does **not** expose `recordSalary`, `voidSalary`, or `getStaffBaseSalary`. Delegating them is impossible without altering business logic.
3. **Implementation-Bearing Core of `FeeService`**: Conservatively retaining these 9 direct methods leaves **19 implementation-bearing methods** in `FeeService`:
   - 3 Root Orchestrator methods (`__construct`, `getDashboardMetrics`, `getDashboardData`)
   - 6 Retained Legacy Expense implementations
   - 3 Retained Legacy Payroll implementations
   - 1 Delegated External Wrapper (`getFinanceOverviewReport`)
   - 6 Disabled Bank Scroll Compatibility stubs
   Backward compatibility additionally requires **67 public forwarding wrappers** for the 73 extracted implementations; the other 6 extracted methods are private helpers and need no façade wrapper. The post-split `FeeService` class therefore contains **86 methods**, although only 19 retain substantive implementation logic.
   This design preserves the required public API shape and avoids intentional expense/payroll behavior changes during Phase 2. Backward compatibility and regression freedom must be verified after every extraction slice; a separate future parity migration is required before expense/payroll logic can be retired from `FeeService`.

### Method Allocation Breakdown across Proposed Target
1. **`FeeSettingsService` (6 methods)**: `decryptApiKey`, `getFinanceSettings`, `getInstitutionFinanceSettings`, `saveFinanceSettings`, `saveVoucherBankSettings`, `saveChallanPrintSettings`.
2. **`FeeCatalogService` (11 methods)**: `classifyFeeCategory`, `getCategoryLabel`, `getCategoryMeta`, `getFeeHeads`, `saveFeeHead`, `ensureDefaultFeeHeads`, `getFeeStructures`, `saveStructure`, `updateStructure`, `deleteStructure`, `toggleStructure`.
3. **`FeeConcessionService` (7 methods)**: `getConcessionPolicies`, `saveConcessionPolicy`, `toggleConcessionPolicy`, `deleteConcessionPolicy`, `getActiveConcessionPolicyForPlan`, `calculateConcessionAmount`, `allocateInvoiceDiscountToItems`.
4. **`FeePlanService` (6 methods)**: `getFeePlans`, `getPlanDetails`, `savePlan`, `deletePlan`, `clonePlan`, `getFeePlanDetails`.
5. **`FeePrintService` (6 methods)**: `formatChallanSerial`, `getPrintChallanData`, `parseChallanCopies`, `numberToWords`, `convertSubNumberToWords`, `getBulkVoucherData`.
6. **`FeeReportService` (12 methods)**: `getPaymentReport`, `getReceivableAgingReport`, `getChallanRegisterReport`, `exportChallanRegisterCsv`, `getStudentInstallmentBalanceReport`, `exportStudentInstallmentBalanceCsv`, `getOtherFeeReport`, `exportOtherFeeCsv`, `getDailyCashCollectionReport`, `exportDailyCashCollectionCsv`, `getConcessionReport`, `exportConcessionCsv`.
7. **`FeeInvoiceService` (22 methods)**: `getNextChallanSequenceNo`, `createInvoice`, `findInvoiceByRef`, `getInvoicesOverview`, `getBulkStudentCount`, `bulkGenerateInvoices`, `deleteInvoice`, `bulkDeleteInvoices`, `bulkMarkPaid`, `bulkGetTokens`, `resendInvoiceEmail`, `resendInvoiceSMS`, `normalizePhone`, `applyDiscount`, `splitMoney`, `splitInvoice`, `scanLateFees`, `applyLateFees`, `exportInvoicesCsv`, `getInvoicesForExport`, `getStudentPortalInvoices`, `searchStudents`.
8. **`FeePaymentService` (3 methods)**: `recordPayment`, `voidPayment`, `getStudentLedger`.
9. **`FeeService (Retained Legacy Expense)` (6 methods)**: `addExpense`, `deleteExpense`, `getExpenses`, `getExpenseMetrics`, `getExpenseReport`, `exportExpensesCsv`.
10. **`FeeService (Retained Legacy Payroll)` (3 methods)**: `recordSalary`, `voidSalary`, `getStaffBaseSalary`.
11. **`FinanceOverviewService (Delegated Wrapper)` (1 method)**: `getFinanceOverviewReport`.
12. **`FeeService (Disabled Bank Scroll Compatibility)` (6 methods)**: `uploadBankScroll`, `getBankScrollBatches`, `getBankScrollBatchDetails`, `getBankScrollBatchRows`, `postBankScrollRows`, `exportBankScrollExceptions`.
13. **`FeeService (Root Orchestrator)` (3 methods)**: `__construct`, `getDashboardMetrics`, `getDashboardData`.

### Exact Method Count Reconciliation Equation
$$\begin{aligned}
\text{Total Methods} &= \text{Settings}(6) + \text{Catalog}(11) + \text{Concession}(7) + \text{Plan}(6) + \text{Print}(6) \\
&\quad + \text{Report}(12) + \text{Invoice}(22) + \text{Payment}(3) \\
&\quad + \text{RetainedExpense}(6) + \text{RetainedPayroll}(3) + \text{OverviewWrapper}(1) \\
&\quad + \text{DisabledBankScroll}(6) + \text{RootOrchestrator}(3) \\
&= 73 \text{ (8 Extracted Domain Services)} + 19 \text{ (FeeService Retained Core)} \\
&= \mathbf{92\text{ methods}} \quad (\Delta = 0).
\end{aligned}$$

---

## 4. Reconciled Method Inventory Table (1 to 92)

| # | Method Name | Exact Source Declaration | Normalized Reflection Signature | Proposed Domain | Risk Level | Tenant Enforcement | Dormant / Early Return | Test Coverage Tier | Exec Calls (Ext / Int) | Ref Mentions |
|---|---|---|---|---|---|---|---|---|---|---|
| 1 | `__construct` | `public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null)` | `public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null)` | `FeeService (Root Orchestrator)` | **Low** | direct_property_initialization | No | Direct behavioral invocation | 26 / 0 | 0 |
| 2 | `decryptApiKey` | `public function decryptApiKey(?string $encrypted): string` | `public function decryptApiKey(?string $encrypted): string` | `FeeSettingsService` | **Low** | not_applicable | No | No identified coverage | 0 / 0 | 0 |
| 3 | `getDashboardMetrics` | `public function getDashboardMetrics(): array` | `public function getDashboardMetrics(): array` | `FeeService (Root Orchestrator)` | **High** | direct | No | Direct behavioral invocation | 3 / 1 | 3 |
| 4 | `classifyFeeCategory` | `public static function classifyFeeCategory(string $title): string` | `public static function classifyFeeCategory(string $title): string` | `FeeCatalogService` | **Low** | not_applicable | No | Indirect integration execution | 0 / 9 | 0 |
| 5 | `getCategoryLabel` | `public static function getCategoryLabel(string $categoryType, ?string $boardLabel = null): string` | `public static function getCategoryLabel(string $categoryType, ?string $boardLabel = null): string` | `FeeCatalogService` | **Low** | not_applicable | No | Direct behavioral invocation | 15 / 2 | 0 |
| 6 | `getCategoryMeta` | `public static function getCategoryMeta(string $categoryType, ?string $boardLabel = null): array` | `public static function getCategoryMeta(string $categoryType, ?string $boardLabel = null): array` | `FeeCatalogService` | **Low** | not_applicable | No | Direct behavioral invocation | 2 / 1 | 0 |
| 7 | `getFeeHeads` | `public function getFeeHeads(?string $category = null, bool $activeOnly = true): array` | `public function getFeeHeads(?string $category = null, bool $activeOnly = true): array` | `FeeCatalogService` | **Low** | direct | No | Direct behavioral invocation | 3 / 1 | 0 |
| 8 | `saveFeeHead` | `public function saveFeeHead(string $title, ?string $category = null, float $defaultAmount = 0.0, ?string $code = null, ?string $description = null): array` | `public function saveFeeHead(string $title, ?string $category = null, float $defaultAmount = 0.0, ?string $code = null, ?string $description = null): array` | `FeeCatalogService` | **Medium** | direct | No | Direct behavioral invocation | 1 / 0 | 0 |
| 9 | `ensureDefaultFeeHeads` | `public function ensureDefaultFeeHeads(): void` | `public function ensureDefaultFeeHeads(): void` | `FeeCatalogService` | **Medium** | direct | No | Direct behavioral invocation | 1 / 0 | 0 |
| 10 | `getConcessionPolicies` | `public function getConcessionPolicies(bool $activeOnly = false): array` | `public function getConcessionPolicies(bool $activeOnly = false): array` | `FeeConcessionService` | **Low** | direct | No | Direct behavioral invocation | 1 / 0 | 0 |
| 11 | `saveConcessionPolicy` | `public function saveConcessionPolicy(int $feePlanId, string $name, string $discountType, float $discountValue, string $reason, bool $isActive = true, ?int $policyId = null): array` | `public function saveConcessionPolicy(int $feePlanId, string $name, string $discountType, float $discountValue, string $reason, bool $isActive = true, ?int $policyId = null): array` | `FeeConcessionService` | **Medium** | direct | No | Direct behavioral invocation | 2 / 0 | 0 |
| 12 | `toggleConcessionPolicy` | `public function toggleConcessionPolicy(int $policyId): array` | `public function toggleConcessionPolicy(int $policyId): array` | `FeeConcessionService` | **Low** | direct | No | No identified coverage | 0 / 0 | 0 |
| 13 | `deleteConcessionPolicy` | `public function deleteConcessionPolicy(int $policyId): array` | `public function deleteConcessionPolicy(int $policyId): array` | `FeeConcessionService` | **Low** | direct | No | No identified coverage | 0 / 0 | 0 |
| 14 | `getFeeStructures` | `public function getFeeStructures(): array` | `public function getFeeStructures(): array` | `FeeCatalogService` | **Low** | direct | No | Indirect integration execution | 0 / 1 | 0 |
| 15 | `saveStructure` | `public function saveStructure(string $title, float $amount, string $frequency, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array` | `public function saveStructure(string $title, float $amount, string $frequency, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array` | `FeeCatalogService` | **Medium** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 16 | `updateStructure` | `public function updateStructure(int $id, string $title, float $amount, string $frequency, string $category, string $description, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array` | `public function updateStructure(int $id, string $title, float $amount, string $frequency, string $category, string $description, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array` | `FeeCatalogService` | **Medium** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 17 | `deleteStructure` | `public function deleteStructure(int $id, string $userEmail): array` | `public function deleteStructure(int $id, string $userEmail): array` | `FeeCatalogService` | **Medium** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 18 | `toggleStructure` | `public function toggleStructure(int $id): array` | `public function toggleStructure(int $id): array` | `FeeCatalogService` | **Medium** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 19 | `getFeePlans` | `public function getFeePlans(): array` | `public function getFeePlans(): array` | `FeePlanService` | **Low** | direct | No | Indirect integration execution | 0 / 1 | 0 |
| 20 | `getPlanDetails` | `public function getPlanDetails(int $id): array` | `public function getPlanDetails(int $id): array` | `FeePlanService` | **Medium** | direct | No | Direct behavioral invocation | 2 / 0 | 0 |
| 21 | `getNextChallanSequenceNo` | `public function getNextChallanSequenceNo(?int $sessionId = null): ?int` | `public function getNextChallanSequenceNo(?int $sessionId = null): ?int` | `FeeInvoiceService` | **High** | direct | No | Indirect integration execution | 0 / 3 | 0 |
| 22 | `savePlan` | `public function savePlan(int $planId, string $name, string $planType, string $description, ?string $appliesClass, ?int $deptId, ?int $techId, ?int $planSessionId, array $itemLabels, array $itemAmounts, ...$extraArgs): array` | `public function savePlan(int $planId, string $name, string $planType, string $description, ?string $appliesClass, ?int $deptId, ?int $techId, ?int $planSessionId, array $itemLabels, array $itemAmounts, ...$extraArgs): array` | `FeePlanService` | **Critical** | direct | No | Direct behavioral invocation | 4 / 0 | 0 |
| 23 | `deletePlan` | `public function deletePlan(int $id, string $userEmail): array` | `public function deletePlan(int $id, string $userEmail): array` | `FeePlanService` | **High** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 24 | `clonePlan` | `public function clonePlan(int $sourceId, int $targetSessionId, string $newName, string $userEmail): array` | `public function clonePlan(int $sourceId, int $targetSessionId, string $newName, string $userEmail): array` | `FeePlanService` | **High** | direct | No | Direct behavioral invocation | 2 / 0 | 0 |
| 25 | `createInvoice` | `public function createInvoice(int $studentId, string $title, float $amount, string $dueDate, ?int $feePlanId, int $userId, string $userEmail, array $institution, ?array $smsSettings = null): array` | `public function createInvoice(int $studentId, string $title, float $amount, string $dueDate, ?int $feePlanId, int $userId, string $userEmail, array $institution, ?array $smsSettings = null): array` | `FeeInvoiceService` | **Critical** | direct | No | Direct behavioral invocation | 16 / 0 | 0 |
| 26 | `getActiveConcessionPolicyForPlan` | `private function getActiveConcessionPolicyForPlan(int $feePlanId): ?array` | `private function getActiveConcessionPolicyForPlan(int $feePlanId): ?array` | `FeeConcessionService` | **Low** | direct | No | Indirect integration execution | 0 / 2 | 0 |
| 27 | `calculateConcessionAmount` | `private function calculateConcessionAmount(float $grossAmount, array $policy): float` | `private function calculateConcessionAmount(float $grossAmount, array $policy): float` | `FeeConcessionService` | **Low** | not_applicable | No | Indirect integration execution | 0 / 2 | 0 |
| 28 | `allocateInvoiceDiscountToItems` | `private function allocateInvoiceDiscountToItems(int $invoiceId, float $discountAmount): void` | `private function allocateInvoiceDiscountToItems(int $invoiceId, float $discountAmount): void` | `FeeConcessionService` | **Low** | direct | No | Indirect integration execution | 0 / 3 | 0 |
| 29 | `recordPayment` | `public function recordPayment(int $invoiceId, float $amount, string $method, int $userId, string $userEmail, array $institution, ?string $paymentDate = null): array` | `public function recordPayment(int $invoiceId, float $amount, string $method, int $userId, string $userEmail, array $institution, ?string $paymentDate = null): array` | `FeePaymentService` | **Critical** | direct | No | Direct behavioral invocation | 18 / 1 | 2 |
| 30 | `voidPayment` | `public function voidPayment(int $paymentId, string $userEmail): array` | `public function voidPayment(int $paymentId, string $userEmail): array` | `FeePaymentService` | **Critical** | direct | No | Direct behavioral invocation | 8 / 0 | 0 |
| 31 | `getStudentLedger` | `public function getStudentLedger(int $studentId): array` | `public function getStudentLedger(int $studentId): array` | `FeePaymentService` | **Low** | direct | No | No identified coverage | 1 / 0 | 0 |
| 32 | `addExpense` | `public function addExpense(string $title, string $category, float $amount, string $date, string $description, int $userId, string $userEmail): array` | `public function addExpense(string $title, string $category, float $amount, string $date, string $description, int $userId, string $userEmail): array` | `FeeService (Retained Legacy Expense)` | **Medium** | direct | No | No identified coverage | 0 / 0 | 0 |
| 33 | `deleteExpense` | `public function deleteExpense(int $id, string $userEmail): array` | `public function deleteExpense(int $id, string $userEmail): array` | `FeeService (Retained Legacy Expense)` | **Medium** | direct | No | No identified coverage | 0 / 0 | 0 |
| 34 | `getExpenses` | `public function getExpenses(?int $sessionId = null): array` | `public function getExpenses(?int $sessionId = null): array` | `FeeService (Retained Legacy Expense)` | **Low** | direct | No | Static/source-contract assertion | 0 / 1 | 1 |
| 35 | `getExpenseMetrics` | `public function getExpenseMetrics(?int $sessionId = null): array` | `public function getExpenseMetrics(?int $sessionId = null): array` | `FeeService (Retained Legacy Expense)` | **Low** | direct | No | Static/source-contract assertion | 0 / 0 | 1 |
| 36 | `getExpenseReport` | `public function getExpenseReport(string $filterPreset = &#039;this_month&#039;, string $customStart = &#039;&#039;, string $customEnd = &#039;&#039;, ?string $categoryFilter = null): array` | `public function getExpenseReport(string $filterPreset = &#039;this_month&#039;, string $customStart = &#039;&#039;, string $customEnd = &#039;&#039;, ?string $categoryFilter = null): array` | `FeeService (Retained Legacy Expense)` | **Medium** | direct | No | Direct behavioral invocation | 4 / 1 | 2 |
| 37 | `exportExpensesCsv` | `public function exportExpensesCsv(array $filters = [], string $institutionName = &#039;&#039;): void` | `public function exportExpensesCsv(array $filters = [], string $institutionName = &#039;&#039;): void` | `FeeService (Retained Legacy Expense)` | **Medium** | not_applicable | No | No identified coverage | 1 / 0 | 0 |
| 38 | `recordSalary` | `public function recordSalary(int $staffUserId, int $month, int $year, float $netSalary, string $remarks, int $adminUserId, string $userEmail): array` | `public function recordSalary(int $staffUserId, int $month, int $year, float $netSalary, string $remarks, int $adminUserId, string $userEmail): array` | `FeeService (Retained Legacy Payroll)` | **Medium** | direct | No | Direct behavioral invocation | 8 / 0 | 0 |
| 39 | `voidSalary` | `public function voidSalary(int $id, string $userEmail): array` | `public function voidSalary(int $id, string $userEmail): array` | `FeeService (Retained Legacy Payroll)` | **Medium** | direct | No | Direct behavioral invocation | 3 / 0 | 0 |
| 40 | `searchStudents` | `public function searchStudents(string $query): array` | `public function searchStudents(string $query): array` | `FeeInvoiceService` | **Medium** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 41 | `findInvoiceByRef` | `public function findInvoiceByRef(string $ref): array` | `public function findInvoiceByRef(string $ref): array` | `FeeInvoiceService` | **Medium** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 42 | `getDashboardData` | `public function getDashboardData(?string $f_sess = null, ?string $activeTab = null): array` | `public function getDashboardData(?string $f_sess = null, ?string $activeTab = null): array` | `FeeService (Root Orchestrator)` | **High** | direct | No | Direct behavioral invocation | 2 / 0 | 3 |
| 43 | `getPaymentReport` | `public static function getPaymentReport($connOrInst, $instOrStart = &#039;&#039;, $sessionOrEnd = &#039;&#039;, string $filter_preset = &#039;this_month&#039;, string $custom_start = &#039;&#039;, string $custom_end = &#039;&#039;, ?DateTimeZone $inst_tz = null, ?string $boardLabel = null): array` | `public static function getPaymentReport($connOrInst, $instOrStart = &#039;&#039;, $sessionOrEnd = &#039;&#039;, string $filter_preset = &#039;this_month&#039;, string $custom_start = &#039;&#039;, string $custom_end = &#039;&#039;, ?DateTimeZone $inst_tz = null, ?string $boardLabel = null): array` | `FeeReportService` | **High** | direct | No | Direct behavioral invocation | 19 / 0 | 4 |
| 44 | `getReceivableAgingReport` | `public static function getReceivableAgingReport(mysqli $conn, int $institutionId, ?int $activeSessionId = null): array` | `public static function getReceivableAgingReport(mysqli $conn, int $institutionId, ?int $activeSessionId = null): array` | `FeeReportService` | **Medium** | direct | No | Direct behavioral invocation | 2 / 1 | 0 |
| 45 | `formatChallanSerial` | `private static function formatChallanSerial(array $row, string $pattern): string` | `private static function formatChallanSerial(array $row, string $pattern): string` | `FeePrintService` | **Low** | not_applicable | No | Indirect integration execution | 0 / 3 | 0 |
| 46 | `getChallanRegisterReport` | `public static function getChallanRegisterReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `public static function getChallanRegisterReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `FeeReportService` | **High** | direct | No | Direct behavioral invocation | 9 / 1 | 0 |
| 47 | `exportChallanRegisterCsv` | `public static function exportChallanRegisterCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): void` | `public static function exportChallanRegisterCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): void` | `FeeReportService` | **Medium** | delegated | No | No identified coverage | 1 / 0 | 0 |
| 48 | `getStudentInstallmentBalanceReport` | `public static function getStudentInstallmentBalanceReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `public static function getStudentInstallmentBalanceReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `FeeReportService` | **High** | direct | No | Direct behavioral invocation | 7 / 1 | 0 |
| 49 | `exportStudentInstallmentBalanceCsv` | `public static function exportStudentInstallmentBalanceCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): void` | `public static function exportStudentInstallmentBalanceCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): void` | `FeeReportService` | **Medium** | delegated | No | No identified coverage | 1 / 0 | 0 |
| 50 | `getOtherFeeReport` | `public static function getOtherFeeReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `public static function getOtherFeeReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `FeeReportService` | **High** | direct | No | Direct behavioral invocation | 6 / 1 | 0 |
| 51 | `exportOtherFeeCsv` | `public static function exportOtherFeeCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): void` | `public static function exportOtherFeeCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): void` | `FeeReportService` | **Medium** | delegated | No | No identified coverage | 1 / 0 | 0 |
| 52 | `getDailyCashCollectionReport` | `public static function getDailyCashCollectionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `public static function getDailyCashCollectionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `FeeReportService` | **High** | direct | No | Direct behavioral invocation | 11 / 1 | 0 |
| 53 | `exportDailyCashCollectionCsv` | `public static function exportDailyCashCollectionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;, string $institutionName = &#039;&#039;): void` | `public static function exportDailyCashCollectionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;, string $institutionName = &#039;&#039;): void` | `FeeReportService` | **Medium** | delegated | No | No identified coverage | 1 / 0 | 0 |
| 54 | `getConcessionReport` | `public static function getConcessionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `public static function getConcessionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;): array` | `FeeReportService` | **High** | direct | No | Direct behavioral invocation | 9 / 1 | 0 |
| 55 | `exportConcessionCsv` | `public static function exportConcessionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;, string $institutionName = &#039;Institution&#039;): void` | `public static function exportConcessionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = &#039;Asia/Karachi&#039;, string $institutionName = &#039;Institution&#039;): void` | `FeeReportService` | **Medium** | delegated | No | No identified coverage | 1 / 0 | 0 |
| 56 | `getPrintChallanData` | `public function getPrintChallanData(string $token, ?int $studentId, bool $isStudentRole, array $institution = []): ?array` | `public function getPrintChallanData(string $token, ?int $studentId, bool $isStudentRole, array $institution = []): ?array` | `FeePrintService` | **Medium** | direct | No | Direct behavioral invocation | 7 / 0 | 0 |
| 57 | `parseChallanCopies` | `public static function parseChallanCopies(?string $raw): array` | `public static function parseChallanCopies(?string $raw): array` | `FeePrintService` | **Low** | not_applicable | No | Direct behavioral invocation | 2 / 1 | 0 |
| 58 | `numberToWords` | `public static function numberToWords(float $number, string $currencyName = &#039;PKR&#039;): string` | `public static function numberToWords(float $number, string $currencyName = &#039;PKR&#039;): string` | `FeePrintService` | **Low** | not_applicable | No | Direct behavioral invocation | 3 / 2 | 1 |
| 59 | `convertSubNumberToWords` | `private static function convertSubNumberToWords(int $number, array $dictionary): string` | `private static function convertSubNumberToWords(int $number, array $dictionary): string` | `FeePrintService` | **Low** | not_applicable | No | Indirect integration execution | 0 / 5 | 0 |
| 60 | `getInvoicesOverview` | `public function getInvoicesOverview(array $filters = [], int $page = 1, int $limit = 25): array` | `public function getInvoicesOverview(array $filters = [], int $page = 1, int $limit = 25): array` | `FeeInvoiceService` | **Medium** | direct | No | Direct behavioral invocation | 2 / 0 | 0 |
| 61 | `getBulkStudentCount` | `public function getBulkStudentCount(string $targetClass, ?int $deptId, ?int $techId): int` | `public function getBulkStudentCount(string $targetClass, ?int $deptId, ?int $techId): int` | `FeeInvoiceService` | **Low** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 62 | `getFeePlanDetails` | `public function getFeePlanDetails(int $planId): array` | `public function getFeePlanDetails(int $planId): array` | `FeePlanService` | **Medium** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 63 | `bulkGenerateInvoices` | `public function bulkGenerateInvoices(string $billingMode, ?int $feePlanId, ?int $structureId, float $customAmount, string $targetClass, ?int $deptId, ?int $techId, string $dueDate, int $userId, string $userEmail, array $institution, ?array $smsSettings): array` | `public function bulkGenerateInvoices(string $billingMode, ?int $feePlanId, ?int $structureId, float $customAmount, string $targetClass, ?int $deptId, ?int $techId, string $dueDate, int $userId, string $userEmail, array $institution, ?array $smsSettings): array` | `FeeInvoiceService` | **Critical** | direct | No | Direct behavioral invocation | 4 / 0 | 0 |
| 64 | `deleteInvoice` | `public function deleteInvoice(int $id, int $userId, string $userEmail): array` | `public function deleteInvoice(int $id, int $userId, string $userEmail): array` | `FeeInvoiceService` | **High** | direct | No | Direct behavioral invocation | 3 / 0 | 0 |
| 65 | `bulkDeleteInvoices` | `public function bulkDeleteInvoices(array $ids, int $userId, string $userEmail): array` | `public function bulkDeleteInvoices(array $ids, int $userId, string $userEmail): array` | `FeeInvoiceService` | **High** | direct | No | Direct behavioral invocation | 2 / 0 | 0 |
| 66 | `bulkMarkPaid` | `public function bulkMarkPaid(array $ids, int $userId, string $userEmail, array $institution): array` | `public function bulkMarkPaid(array $ids, int $userId, string $userEmail, array $institution): array` | `FeeInvoiceService` | **Critical** | direct | No | Direct behavioral invocation | 3 / 0 | 1 |
| 67 | `bulkGetTokens` | `public function bulkGetTokens(array $ids): array` | `public function bulkGetTokens(array $ids): array` | `FeeInvoiceService` | **Low** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 68 | `resendInvoiceEmail` | `public function resendInvoiceEmail(int $id, array $institution): array` | `public function resendInvoiceEmail(int $id, array $institution): array` | `FeeInvoiceService` | **Medium** | direct | No | No identified coverage | 1 / 0 | 0 |
| 69 | `resendInvoiceSMS` | `public function resendInvoiceSMS(int $id, array $institution, ?array $smsSettings): array` | `public function resendInvoiceSMS(int $id, array $institution, ?array $smsSettings): array` | `FeeInvoiceService` | **Medium** | direct | No | Direct behavioral invocation | 5 / 0 | 0 |
| 70 | `normalizePhone` | `public function normalizePhone(string $phone): string` | `public function normalizePhone(string $phone): string` | `FeeInvoiceService` | **Low** | not_applicable | No | Direct behavioral invocation | 7 / 1 | 0 |
| 71 | `applyDiscount` | `public function applyDiscount(int $id, float $amount, string $reason, string $userEmail): array` | `public function applyDiscount(int $id, float $amount, string $reason, string $userEmail): array` | `FeeInvoiceService` | **High** | direct | No | Direct behavioral invocation | 3 / 0 | 0 |
| 72 | `splitMoney` | `private static function splitMoney(float $amount, int $parts): array` | `private static function splitMoney(float $amount, int $parts): array` | `FeeInvoiceService` | **Low** | not_applicable | No | Indirect integration execution | 0 / 2 | 0 |
| 73 | `splitInvoice` | `public function splitInvoice(int $id, int $parts, array $dueDates, string $userEmail): array` | `public function splitInvoice(int $id, int $parts, array $dueDates, string $userEmail): array` | `FeeInvoiceService` | **Critical** | direct | No | Direct behavioral invocation | 3 / 0 | 1 |
| 74 | `scanLateFees` | `public function scanLateFees(): array` | `public function scanLateFees(): array` | `FeeInvoiceService` | **Low** | direct | No | Direct behavioral invocation | 2 / 0 | 0 |
| 75 | `applyLateFees` | `public function applyLateFees(int $userId, string $userEmail, ?array $smsSettings): array` | `public function applyLateFees(int $userId, string $userEmail, ?array $smsSettings): array` | `FeeInvoiceService` | **Critical** | direct | No | Direct behavioral invocation | 3 / 0 | 0 |
| 76 | `exportInvoicesCsv` | `public function exportInvoicesCsv(array $filters): void` | `public function exportInvoicesCsv(array $filters): void` | `FeeInvoiceService` | **Medium** | direct | No | Browser route coverage | 1 / 0 | 0 |
| 77 | `getInvoicesForExport` | `public function getInvoicesForExport(array $filters, int $limit = 2000): array` | `public function getInvoicesForExport(array $filters, int $limit = 2000): array` | `FeeInvoiceService` | **Low** | direct | No | Direct behavioral invocation | 4 / 0 | 0 |
| 78 | `getStaffBaseSalary` | `public function getStaffBaseSalary(int $userId): array` | `public function getStaffBaseSalary(int $userId): array` | `FeeService (Retained Legacy Payroll)` | **Low** | direct | No | Direct behavioral invocation | 2 / 0 | 0 |
| 79 | `getFinanceSettings` | `public function getFinanceSettings(): array` | `public function getFinanceSettings(): array` | `FeeSettingsService` | **Low** | direct | No | Direct behavioral invocation | 5 / 0 | 0 |
| 80 | `getInstitutionFinanceSettings` | `public function getInstitutionFinanceSettings(): array` | `public function getInstitutionFinanceSettings(): array` | `FeeSettingsService` | **Low** | direct | No | No identified coverage | 1 / 0 | 0 |
| 81 | `saveFinanceSettings` | `public function saveFinanceSettings(array $params, array $files = []): array` | `public function saveFinanceSettings(array $params, array $files = []): array` | `FeeSettingsService` | **High** | direct | No | Direct behavioral invocation | 5 / 0 | 2 |
| 82 | `saveVoucherBankSettings` | `public function saveVoucherBankSettings(array $params, array $files = []): array` | `public function saveVoucherBankSettings(array $params, array $files = []): array` | `FeeSettingsService` | **High** | direct | No | Direct behavioral invocation | 3 / 0 | 0 |
| 83 | `saveChallanPrintSettings` | `public function saveChallanPrintSettings(array $params): array` | `public function saveChallanPrintSettings(array $params): array` | `FeeSettingsService` | **High** | direct | No | Direct behavioral invocation | 3 / 0 | 0 |
| 84 | `getBulkVoucherData` | `public static function getBulkVoucherData(mysqli $conn, int $instId, array $tokens, array $institution, ?int $studentId = null, bool $isStudentRole = false): array` | `public static function getBulkVoucherData(mysqli $conn, int $instId, array $tokens, array $institution, ?int $studentId = null, bool $isStudentRole = false): array` | `FeePrintService` | **Medium** | direct | No | Direct behavioral invocation | 4 / 0 | 0 |
| 85 | `getStudentPortalInvoices` | `public static function getStudentPortalInvoices(mysqli $conn, int $student_id, int $institution_id): array` | `public static function getStudentPortalInvoices(mysqli $conn, int $student_id, int $institution_id): array` | `FeeInvoiceService` | **Low** | direct | No | Direct behavioral invocation | 3 / 0 | 0 |
| 86 | `uploadBankScroll` | `public function uploadBankScroll(array $file, int $uploadedBy, ?string $bankName = null, ?string $statementDate = null): array` | `public function uploadBankScroll(array $file, int $uploadedBy, ?string $bankName = null, ?string $statementDate = null): array` | `FeeService (Disabled Bank Scroll Compatibility)` | **Low** | dormant_early_return | Yes (Early Return) | Direct behavioral invocation | 2 / 0 | 0 |
| 87 | `getBankScrollBatches` | `public function getBankScrollBatches(int $limit = 20, int $offset = 0): array` | `public function getBankScrollBatches(int $limit = 20, int $offset = 0): array` | `FeeService (Disabled Bank Scroll Compatibility)` | **Low** | dormant_early_return | Yes (Early Return) | Direct behavioral invocation | 2 / 0 | 0 |
| 88 | `getBankScrollBatchDetails` | `public function getBankScrollBatchDetails(int $batchId): ?array` | `public function getBankScrollBatchDetails(int $batchId): ?array` | `FeeService (Disabled Bank Scroll Compatibility)` | **Low** | dormant_early_return | Yes (Early Return) | Direct behavioral invocation | 1 / 2 | 0 |
| 89 | `getBankScrollBatchRows` | `public function getBankScrollBatchRows(int $batchId, ?string $statusFilter = null): array` | `public function getBankScrollBatchRows(int $batchId, ?string $statusFilter = null): array` | `FeeService (Disabled Bank Scroll Compatibility)` | **Low** | dormant_early_return | Yes (Early Return) | Direct behavioral invocation | 1 / 0 | 0 |
| 90 | `postBankScrollRows` | `public function postBankScrollRows(int $batchId, array $rowIds = [], int $userId = 0, string $userEmail = &#039;&#039;, array $institution = []): array` | `public function postBankScrollRows(int $batchId, array $rowIds = [], int $userId = 0, string $userEmail = &#039;&#039;, array $institution = []): array` | `FeeService (Disabled Bank Scroll Compatibility)` | **Low** | dormant_early_return | Yes (Early Return) | Direct behavioral invocation | 2 / 0 | 0 |
| 91 | `exportBankScrollExceptions` | `public function exportBankScrollExceptions(int $batchId): ?string` | `public function exportBankScrollExceptions(int $batchId): ?string` | `FeeService (Disabled Bank Scroll Compatibility)` | **Low** | dormant_early_return | Yes (Early Return) | Direct behavioral invocation | 2 / 0 | 0 |
| 92 | `getFinanceOverviewReport` | `public static function getFinanceOverviewReport(mysqli $conn, int $institutionId, array $filters = []): array` | `public static function getFinanceOverviewReport(mysqli $conn, int $institutionId, array $filters = []): array` | `FinanceOverviewService (Delegated Wrapper)` | **Low** | delegated | No | Direct behavioral invocation | 1 / 0 | 0 |

---

## 5. Detailed Technical Analysis per Method (1 to 92)

### 1. `__construct`

- **1. Exact Method Name**: `__construct`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null)  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null)  ```
  *(Has declared return type: No (None in source))*
- **5. Code Location**: Lines `21` to `26` (6 lines)
- **6. Proposed Destination Domain**: `FeeService (Root Orchestrator)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct_property_initialization`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **26**
    - [`includes/PreviewService.php:91`](file:///c:/xampp/htdocs/scholaraims/includes/PreviewService.php#L91) (`constructor`): `$feeService = new FeeService($this-&gt;conn, $this-&gt;institutionId);`
    - [`student_management/expense_management.php:38`](file:///c:/xampp/htdocs/scholaraims/student_management/expense_management.php#L38) (`constructor`): `$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);`
    - [`student_management/fees.php:31`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L31) (`constructor`): `$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);`
    - [`student_management/fee_invoices.php:47`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_invoices.php#L47) (`constructor`): `$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);`
    - [`student_management/finance_settings.php:63`](file:///c:/xampp/htdocs/scholaraims/student_management/finance_settings.php#L63) (`constructor`): `$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);`
    - [`student_management/print_challan.php:55`](file:///c:/xampp/htdocs/scholaraims/student_management/print_challan.php#L55) (`constructor`): `$feeService = new FeeService($conn, $institution_id, $active_session_id, $instTz);`
    - [`tests/test_automated_accounting_hooks.php:60`](file:///c:/xampp/htdocs/scholaraims/tests/test_automated_accounting_hooks.php#L60) (`constructor`): `$feeServiceA = new FeeService($conn, $instIdA);`
    - [`tests/test_bank_reconciliation_report.php:167`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L167) (`constructor`): `$feeServiceT1 = new FeeService($conn, $t1Id);`
    - [`tests/test_expense_reports.php:129`](file:///c:/xampp/htdocs/scholaraims/tests/test_expense_reports.php#L129) (`constructor`): `$serviceA = new FeeService($conn, $testInstId, 1, new DateTimeZone(&#039;Asia/Karachi&#039;));`
    - [`tests/test_expense_reports.php:130`](file:///c:/xampp/htdocs/scholaraims/tests/test_expense_reports.php#L130) (`constructor`): `$serviceB = new FeeService($conn, $otherInstId, 1, new DateTimeZone(&#039;Asia/Karachi&#039;));`
    - [`tests/test_fee_department_programs.php:41`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_department_programs.php#L41) (`constructor`): `$dashboard = (new FeeService($conn, $institutionId))-&gt;getDashboardData();`
    - [`tests/test_fee_heads_report.php:278`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L278) (`constructor`): `$feeService1 = new FeeService($conn, $t1Id, $s1Id);`
    - [`tests/test_fee_heads_report.php:376`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L376) (`constructor`): `$feeService2 = new FeeService($conn, $t2Id, $s2Id);`
    - [`tests/test_fee_salary_route_retirement.php:140`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_salary_route_retirement.php#L140) (`constructor`): `$feeService = new FeeService($conn, $tenantId);`
    - [`tests/test_fee_sms_queueing.php:43`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L43) (`constructor`): `$feeService = new FeeService($conn, $testInstitutionId, $testSessionId, $tz);`
    - [`tests/test_finance_payment_flow.php:43`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_payment_flow.php#L43) (`constructor`): `$service = new FeeService($conn, $institutionId, $sessionId);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:114`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L114) (`constructor`): `$feeServiceA = new FeeService($conn, $tenantA, $sessionA);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:115`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L115) (`constructor`): `$feeServiceB = new FeeService($conn, $tenantB, $sessionB);`
    - [`tests/test_finance_settings_consolidation.php:109`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L109) (`constructor`): `$feeServiceA = new FeeService($conn, $instIdA, null, $tz);`
    - [`tests/test_finance_settings_consolidation.php:110`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L110) (`constructor`): `$feeServiceB = new FeeService($conn, $instIdB, null, $tz);`
    - [`tests/test_foxpro_concession_import.php:41`](file:///c:/xampp/htdocs/scholaraims/tests/test_foxpro_concession_import.php#L41) (`constructor`): `$feeService = new FeeService($conn, 1);`
    - [`tests/test_portals_and_printables_hardening.php:251`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L251) (`constructor`): `$feeServiceA = new FeeService($conn, $tenantA, $sessA);`
    - [`tests/test_portals_and_printables_hardening.php:252`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L252) (`constructor`): `$feeServiceB = new FeeService($conn, $tenantB, $sessB);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:89`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L89) (`constructor`): `$feeServiceA = new FeeService($conn, $tenantA, -1);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:90`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L90) (`constructor`): `$feeServiceB = new FeeService($conn, $tenantB, -1);`
    - [`tools/import_foxpro_concessions.php:153`](file:///c:/xampp/htdocs/scholaraims/tools/import_foxpro_concessions.php#L153) (`constructor`): `$feeService = new FeeService($conn, $institutionId);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_automated_accounting_hooks.php:60
    - tests/test_bank_reconciliation_report.php:167
    - tests/test_expense_reports.php:129
    - tests/test_expense_reports.php:130
    - tests/test_fee_department_programs.php:41
    - tests/test_fee_heads_report.php:278
    - tests/test_fee_heads_report.php:376
    - tests/test_fee_salary_route_retirement.php:140
    - tests/test_fee_sms_queueing.php:43
    - tests/test_finance_payment_flow.php:43
    - tests/test_finance_reconciliation_and_lifecycle.php:114
    - tests/test_finance_reconciliation_and_lifecycle.php:115
    - tests/test_finance_settings_consolidation.php:109
    - tests/test_finance_settings_consolidation.php:110
    - tests/test_foxpro_concession_import.php:41
    - tests/test_portals_and_printables_hardening.php:251
    - tests/test_portals_and_printables_hardening.php:252
    - tests/test_staff_payroll_and_messaging_hardening.php:89
    - tests/test_staff_payroll_and_messaging_hardening.php:90

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 2. `decryptApiKey`

- **1. Exact Method Name**: `decryptApiKey`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function decryptApiKey(?string $encrypted): string  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function decryptApiKey(?string $encrypted): string  ```
  *(Has declared return type: Yes (`string`))*
- **5. Code Location**: Lines `31` to `51` (21 lines)
- **6. Proposed Destination Domain**: `FeeSettingsService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 3. `getDashboardMetrics`

- **1. Exact Method Name**: `getDashboardMetrics`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getDashboardMetrics(): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getDashboardMetrics(): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `56` to `119` (64 lines)
- **6. Proposed Destination Domain**: `FeeService (Root Orchestrator)`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `expenses`
  - `staff_payroll_items`
  - `staff_payroll_runs`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `getDashboardData()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`tests/test_fee_salary_route_retirement.php:172`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_salary_route_retirement.php#L172) (`instance`): `$metrics = $feeService-&gt;getDashboardMetrics();`
    - [`tests/test_fee_salary_route_retirement.php:198`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_salary_route_retirement.php#L198) (`instance`): `$metricsTenantA = $feeService-&gt;getDashboardMetrics();`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:571`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L571) (`instance`): `$metrics = $feeServiceA-&gt;getDashboardMetrics();`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:2102`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L2102) (`internal_instance`): `$stats = $this-&gt;getDashboardMetrics();`
- **14. Reference-Only Mentions (Non-Executable)**: **3**
  - [`tests/test_fee_salary_route_retirement.php:36`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_salary_route_retirement.php#L36) (`comment`): `// 2. Static Guards on FeeService::getDashboardData() and getDashboardMetrics()`
  - [`tests/test_fee_salary_route_retirement.php:51`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_salary_route_retirement.php#L51) (`comment`): `// Ensure getDashboardMetrics does not query legacy staff_payroll table`
  - [`tests/test_fee_salary_route_retirement.php:137`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_salary_route_retirement.php#L137) (`comment`): `// 4. Functional Verification: FeeService::getDashboardMetrics() reads authoritative modern payroll only`
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_salary_route_retirement.php:172
    - tests/test_fee_salary_route_retirement.php:198
    - tests/test_finance_reconciliation_and_lifecycle.php:571

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 4. `classifyFeeCategory`

- **1. Exact Method Name**: `classifyFeeCategory`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function classifyFeeCategory(string $title): string  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function classifyFeeCategory(string $title): string  ```
  *(Has declared return type: Yes (`string`))*
- **5. Code Location**: Lines `125` to `134` (10 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `saveFeeHead()`, `createInvoice()`, `getPaymentReport()`, `getOtherFeeReport()`, `bulkGenerateInvoices()`, `splitInvoice()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **9**
    - [`includes/FeeService.php:236`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L236) (`internal_static`): `$category = self::classifyFeeCategory($title);`
    - [`includes/FeeService.php:1102`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L1102) (`internal_static`): `$itemCategory = !empty($pItem[&#039;head_category&#039;]) ? $pItem[&#039;head_category&#039;] : self::classifyFeeCategory($pItem[&#039;label&#039;]);`
    - [`includes/FeeService.php:1110`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L1110) (`internal_static`): `$itemCategory = self::classifyFeeCategory($title);`
    - [`includes/FeeService.php:2682`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L2682) (`internal_static`): `$catType = !empty($itm[&#039;category_type&#039;]) ? $itm[&#039;category_type&#039;] : self::classifyFeeCategory($headTitle);`
    - [`includes/FeeService.php:2708`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L2708) (`internal_static`): `$catType = self::classifyFeeCategory($headTitle);`
    - [`includes/FeeService.php:3901`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L3901) (`internal_static`): `$legacyCategory = self::classifyFeeCategory((string)$header[&#039;invoice_title&#039;]);`
    - [`includes/FeeService.php:5700`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5700) (`internal_static`): `$itemCat = !empty($pItem[&#039;head_category&#039;]) ? $pItem[&#039;head_category&#039;] : self::classifyFeeCategory($pItem[&#039;label&#039;]);`
    - [`includes/FeeService.php:5708`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5708) (`internal_static`): `$itemCat = self::classifyFeeCategory($invTitle);`
    - [`includes/FeeService.php:6211`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L6211) (`internal_static`): `&#039;category_type&#039; =&gt; self::classifyFeeCategory($inv[&#039;title&#039;]),`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 5. `getCategoryLabel`

- **1. Exact Method Name**: `getCategoryLabel`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getCategoryLabel(string $categoryType, ?string $boardLabel = null): string  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getCategoryLabel(string $categoryType, ?string $boardLabel = null): string  ```
  *(Has declared return type: Yes (`string`))*
- **5. Code Location**: Lines `147` to `166` (20 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `getCategoryMeta()`, `exportOtherFeeCsv()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **15**
    - [`student_management/views/fee_reports/fee_heads_tab.php:199`](file:///c:/xampp/htdocs/scholaraims/student_management/views/fee_reports/fee_heads_tab.php#L199) (`static`): `&lt;i class=&quot;fas fa-graduation-cap text-primary me-1&quot;&gt;&lt;/i&gt; &lt;?= htmlspecialchars(FeeService::getCategoryLabel(&#039;tuition_academic&#039;), ENT_QUOTES, &#039;UTF-8&#039;) ?&gt;`
    - [`student_management/views/fee_reports/fee_heads_tab.php:202`](file:///c:/xampp/htdocs/scholaraims/student_management/views/fee_reports/fee_heads_tab.php#L202) (`static`): `&lt;i class=&quot;fas fa-puzzle-piece text-warning me-1&quot;&gt;&lt;/i&gt; &lt;?= htmlspecialchars(FeeService::getCategoryLabel(&#039;other_auxiliary&#039;), ENT_QUOTES, &#039;UTF-8&#039;) ?&gt;`
    - [`student_management/views/fee_reports/fee_heads_tab.php:205`](file:///c:/xampp/htdocs/scholaraims/student_management/views/fee_reports/fee_heads_tab.php#L205) (`static`): `&lt;i class=&quot;fas fa-user-graduate text-info me-1&quot;&gt;&lt;/i&gt; &lt;?= htmlspecialchars(FeeService::getCategoryLabel(&#039;sbte_board&#039;, $boardLabel), ENT_QUOTES, &#039;UTF-8&#039;) ?&gt;`
    - [`student_management/views/fee_reports/fee_heads_tab.php:282`](file:///c:/xampp/htdocs/scholaraims/student_management/views/fee_reports/fee_heads_tab.php#L282) (`static`): `&lt;?= htmlspecialchars($it[&#039;category_label&#039;] ?? FeeService::getCategoryLabel($it[&#039;category_type&#039;] ?? &#039;&#039;, $boardLabel), ENT_QUOTES, &#039;UTF-8&#039;) ?&gt;`
    - [`student_management/views/fee_reports/other_fee_register_tab.php:26`](file:///c:/xampp/htdocs/scholaraims/student_management/views/fee_reports/other_fee_register_tab.php#L26) (`static`): `&lt;p class=&quot;mb-0 text-muted font-size-13&quot;&gt;Auxiliary and &lt;?= htmlspecialchars(FeeService::getCategoryLabel(&#039;sbte_board&#039;, $board_label ?? null), ENT_QUOTES, &#039;UTF-8&#039;) ?&gt; charges&lt;/p&gt;`
    - [`student_management/views/fee_reports/other_fee_register_tab.php:51`](file:///c:/xampp/htdocs/scholaraims/student_management/views/fee_reports/other_fee_register_tab.php#L51) (`static`): `&lt;?php foreach ([&#039;all&#039; =&gt; &#039;All other fees&#039;, &#039;other_auxiliary&#039; =&gt; &#039;Other &amp; Auxiliary&#039;, &#039;sbte_board&#039; =&gt; FeeService::getCategoryLabel(&#039;sbte_board&#039;, $board_label ?? null)] as $value =&gt; $label): ?&gt;`
    - [`student_management/views/fee_reports/other_fee_register_tab.php:128`](file:///c:/xampp/htdocs/scholaraims/student_management/views/fee_reports/other_fee_register_tab.php#L128) (`static`): `&lt;td&gt;&lt;span class=&quot;badge bg-&lt;?= $row[&#039;category_type&#039;] === &#039;sbte_board&#039; ? &#039;info&#039; : &#039;warning&#039; ?&gt;-subtle text-dark border&quot;&gt;&lt;?= htmlspecialchars(FeeService::getCategoryLabel($row[&#039;category_type&#039;], $board_label ?? null), ENT_QUOTES, &#039;UTF-8&#039;) ?&gt;&lt;/span&gt;&lt;/td&gt;`
    - [`tests/test_fee_heads_report.php:251`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L251) (`static`): `fee_heads_test_assert(FeeService::getCategoryLabel(&#039;sbte_board&#039;, &#039;SBTE&#039;) === &#039;SBTE &amp; Exam Fees&#039;, &quot;Configured board label mismatch&quot;);`
    - [`tests/test_fee_heads_report.php:252`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L252) (`static`): `fee_heads_test_assert(FeeService::getCategoryLabel(&#039;sbte_board&#039;, &#039;Board&#039;) === &#039;Board &amp; Exam Fees&#039;, &quot;Default &#039;Board&#039; fallback mismatch&quot;);`
    - [`tests/test_fee_heads_report.php:253`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L253) (`static`): `fee_heads_test_assert(FeeService::getCategoryLabel(&#039;sbte_board&#039;, null) === &#039;Board &amp; Exam Fees&#039;, &quot;Null board fallback mismatch&quot;);`
    - [`tests/test_fee_heads_report.php:254`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L254) (`static`): `fee_heads_test_assert(FeeService::getCategoryLabel(&#039;sbte_board&#039;, &#039;&#039;) === &#039;Board &amp; Exam Fees&#039;, &quot;Empty board fallback mismatch&quot;);`
    - [`tests/test_fee_heads_report.php:255`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L255) (`static`): `fee_heads_test_assert(FeeService::getCategoryLabel(&#039;sbte_board&#039;, &#039;Federal Board&#039;) === &#039;Federal Board &amp; Exam Fees&#039;, &quot;Custom board label mismatch&quot;);`
    - [`tests/test_fee_heads_report.php:256`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L256) (`static`): `fee_heads_test_assert(FeeService::getCategoryLabel(&#039;sbte_board&#039;, &#039;Board &amp; Exam Fees&#039;) === &#039;Board &amp; Exam Fees&#039;, &quot;Already suffixed board label mismatch&quot;);`
    - [`tests/test_fee_heads_report.php:257`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L257) (`static`): `fee_heads_test_assert(FeeService::getCategoryLabel(&#039;other_auxiliary&#039;) === &#039;Other &amp; Auxiliary Fees&#039;, &quot;Other/Auxiliary label mismatch&quot;);`
    - [`tests/test_fee_heads_report.php:258`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L258) (`static`): `fee_heads_test_assert(FeeService::getCategoryLabel(&#039;tuition_academic&#039;) === &#039;Tuition &amp; Academic&#039;, &quot;Tuition/Academic label mismatch&quot;);`
  - *Internal Executable Call Sites*: **2**
    - [`includes/FeeService.php:176`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L176) (`internal_static`): `$label = self::getCategoryLabel($categoryType, $boardLabel);`
    - [`includes/FeeService.php:4008`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L4008) (`internal_static`): `fputcsv($out, [$row[&#039;invoice_id&#039;], $safe($row[&#039;consumer_number&#039;] ?? &#039;&#039;), $row[&#039;issue_date&#039;], $row[&#039;due_date&#039;], $safe($row[&#039;student_name&#039;]), $safe($row[&#039;roll_no&#039;]), $safe($row[&#039;class_name&#039;] ?? &#039;&#039;), $safe($row[&#039;program_name&#039;] ?? &#039;&#039;), $safe($row[&#039;shift&#039;] ?? &#039;&#039;), self::getCategoryLabel($row[&#039;category_type&#039;]), $safe($row[&#039;fee_head_title&#039;]), $sourceLabel, number_format($row[&#039;gross_amount&#039;], 2, &#039;.&#039;, &#039;&#039;), number_format($row[&#039;discount_amount&#039;], 2, &#039;.&#039;, &#039;&#039;), number_format($row[&#039;paid_amount&#039;], 2, &#039;.&#039;, &#039;&#039;), number_format($row[&#039;balance&#039;], 2, &#039;.&#039;, &#039;&#039;), strtoupper($row[&#039;balance_status&#039;]), $safe($row[&#039;session_name&#039;] ?? &#039;&#039;)]);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_heads_report.php:251
    - tests/test_fee_heads_report.php:252
    - tests/test_fee_heads_report.php:253
    - tests/test_fee_heads_report.php:254
    - tests/test_fee_heads_report.php:255
    - tests/test_fee_heads_report.php:256
    - tests/test_fee_heads_report.php:257
    - tests/test_fee_heads_report.php:258

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 6. `getCategoryMeta`

- **1. Exact Method Name**: `getCategoryMeta`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getCategoryMeta(string $categoryType, ?string $boardLabel = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getCategoryMeta(string $categoryType, ?string $boardLabel = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `175` to `198` (24 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getCategoryLabel()`  - *Called by*: `getPaymentReport()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`tests/test_fee_heads_report.php:259`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L259) (`static`): `$metaCustom = FeeService::getCategoryMeta(&#039;sbte_board&#039;, &#039;KPK Board&#039;);`
    - [`tests/test_fee_heads_report.php:261`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L261) (`static`): `$metaDefault = FeeService::getCategoryMeta(&#039;sbte_board&#039;);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:2782`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L2782) (`internal_static`): `$meta = self::getCategoryMeta($catType, $resolvedBoardLabel);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_heads_report.php:259
    - tests/test_fee_heads_report.php:261

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 7. `getFeeHeads`

- **1. Exact Method Name**: `getFeeHeads`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getFeeHeads(?string $category = null, bool $activeOnly = true): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getFeeHeads(?string $category = null, bool $activeOnly = true): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `203` to `225` (23 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_heads`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `getPlanDetails()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`student_management/fees.php:375`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L375) (`instance`): `$fee_heads           = $feeService-&gt;getFeeHeads(null, true);`
    - [`student_management/fees.php:422`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L422) (`instance`): `window.AVAILABLE_FEE_HEADS = &lt;?= json_encode($feeService-&gt;getFeeHeads(null, true)) ?&gt;;`
    - [`tests/test_fee_heads_report.php:282`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L282) (`instance`): `$catalogHeads = $feeService1-&gt;getFeeHeads();`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:708`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L708) (`internal_instance`): `&#039;fee_heads&#039; =&gt; $this-&gt;getFeeHeads(null, true)`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_heads_report.php:282

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 8. `saveFeeHead`

- **1. Exact Method Name**: `saveFeeHead`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function saveFeeHead(string $title, ?string $category = null, float $defaultAmount = 0.0, ?string $code = null, ?string $description = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function saveFeeHead(string $title, ?string $category = null, float $defaultAmount = 0.0, ?string $code = null, ?string $description = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `230` to `283` (54 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_heads`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `classifyFeeCategory()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`tests/test_finance_reconciliation_and_lifecycle.php:155`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L155) (`instance`): `$tuitionHeadRes = $feeServiceA-&gt;saveFeeHead(&#039;Tuition Fee&#039;, &#039;tuition_academic&#039;, 500.00, &#039;TUITION_&#039; . $suffix, &#039;DEV_TEST linked tuition head&#039;);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:155

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 9. `ensureDefaultFeeHeads`

- **1. Exact Method Name**: `ensureDefaultFeeHeads`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function ensureDefaultFeeHeads(): void  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function ensureDefaultFeeHeads(): void  ```
  *(Has declared return type: Yes (`void`))*
- **5. Code Location**: Lines `288` to `319` (32 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_heads`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`tests/test_fee_heads_report.php:279`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L279) (`instance`): `$feeService1-&gt;ensureDefaultFeeHeads();`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_heads_report.php:279

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 10. `getConcessionPolicies`

- **1. Exact Method Name**: `getConcessionPolicies`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getConcessionPolicies(bool $activeOnly = false): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getConcessionPolicies(bool $activeOnly = false): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `321` to `338` (18 lines)
- **6. Proposed Destination Domain**: `FeeConcessionService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_plans`
  - `fee_concession_policies`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`tests/test_foxpro_concession_import.php:42`](file:///c:/xampp/htdocs/scholaraims/tests/test_foxpro_concession_import.php#L42) (`instance`): `$policies = $feeService-&gt;getConcessionPolicies();`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_foxpro_concession_import.php:42

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 11. `saveConcessionPolicy`

- **1. Exact Method Name**: `saveConcessionPolicy`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function saveConcessionPolicy(int $feePlanId, string $name, string $discountType, float $discountValue, string $reason, bool $isActive = true, ?int $policyId = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function saveConcessionPolicy(int $feePlanId, string $name, string $discountType, float $discountValue, string $reason, bool $isActive = true, ?int $policyId = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `340` to `409` (70 lines)
- **6. Proposed Destination Domain**: `FeeConcessionService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_plans`
  - `fee_concession_policies`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`tests/test_finance_reconciliation_and_lifecycle.php:837`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L837) (`instance`): `$policyRes = $feeServiceA-&gt;saveConcessionPolicy($policyPlanId, &#039;Sibling Policy&#039;, &#039;percent&#039;, 10.00, &#039;Sibling Concession&#039;, true);`
    - [`tools/import_foxpro_concessions.php:377`](file:///c:/xampp/htdocs/scholaraims/tools/import_foxpro_concessions.php#L377) (`instance`): `$res = $feeService-&gt;saveConcessionPolicy(`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:837

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 12. `toggleConcessionPolicy`

- **1. Exact Method Name**: `toggleConcessionPolicy`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function toggleConcessionPolicy(int $policyId): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function toggleConcessionPolicy(int $policyId): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `411` to `437` (27 lines)
- **6. Proposed Destination Domain**: `FeeConcessionService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_concession_policies`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 13. `deleteConcessionPolicy`

- **1. Exact Method Name**: `deleteConcessionPolicy`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function deleteConcessionPolicy(int $policyId): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function deleteConcessionPolicy(int $policyId): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `439` to `456` (18 lines)
- **6. Proposed Destination Domain**: `FeeConcessionService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_concession_policies`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 14. `getFeeStructures`

- **1. Exact Method Name**: `getFeeStructures`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getFeeStructures(): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getFeeStructures(): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `461` to `477` (17 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_structures`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `getDashboardData()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:2100`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L2100) (`internal_instance`): `$structures = $this-&gt;getFeeStructures();`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 15. `saveStructure`

- **1. Exact Method Name**: `saveStructure`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function saveStructure(string $title, float $amount, string $frequency, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function saveStructure(string $title, float $amount, string $frequency, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `482` to `518` (37 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_structures`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:115`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L115) (`instance`): `$response = $feeService-&gt;saveStructure(`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 16. `updateStructure`

- **1. Exact Method Name**: `updateStructure`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function updateStructure(int $id, string $title, float $amount, string $frequency, string $category, string $description, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function updateStructure(int $id, string $title, float $amount, string $frequency, string $category, string $description, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `523` to `554` (32 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_structures`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:130`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L130) (`instance`): `$response = $feeService-&gt;updateStructure(`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 17. `deleteStructure`

- **1. Exact Method Name**: `deleteStructure`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function deleteStructure(int $id, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function deleteStructure(int $id, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `559` to `575` (17 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_structures`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:145`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L145) (`instance`): `$response = $feeService-&gt;deleteStructure(intval($_POST[&#039;id&#039;] ?? 0), $userEmail);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 18. `toggleStructure`

- **1. Exact Method Name**: `toggleStructure`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function toggleStructure(int $id): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function toggleStructure(int $id): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `580` to `586` (7 lines)
- **6. Proposed Destination Domain**: `FeeCatalogService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_structures`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:149`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L149) (`instance`): `$response = $feeService-&gt;toggleStructure(intval($_POST[&#039;id&#039;] ?? 0));`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 19. `getFeePlans`

- **1. Exact Method Name**: `getFeePlans`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getFeePlans(): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getFeePlans(): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `591` to `673` (83 lines)
- **6. Proposed Destination Domain**: `FeePlanService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_plans`
  - `fee_plan_items`
  - `fee_invoices`
  - `fee_concession_policies`
  - `fee_heads`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `getDashboardData()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:2101`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L2101) (`internal_instance`): `$fee_plans = $this-&gt;getFeePlans();`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 20. `getPlanDetails`

- **1. Exact Method Name**: `getPlanDetails`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getPlanDetails(int $id): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getPlanDetails(int $id): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `678` to `710` (33 lines)
- **6. Proposed Destination Domain**: `FeePlanService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_plans`
  - `fee_plan_items`
  - `fee_heads`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getFeeHeads()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`student_management/fees.php:180`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L180) (`instance`): `$response = $feeService-&gt;getPlanDetails(intval($_POST[&#039;id&#039;] ?? 0));`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:184`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L184) (`instance`): `$planDetailsA = $feeServiceA-&gt;getPlanDetails($planA);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:184

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 21. `getNextChallanSequenceNo`

- **1. Exact Method Name**: `getNextChallanSequenceNo`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getNextChallanSequenceNo(?int $sessionId = null): ?int  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getNextChallanSequenceNo(?int $sessionId = null): ?int  ```
  *(Has declared return type: Yes (`?int`))*
- **5. Code Location**: Lines `715` to `755` (41 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: Concurrency-sensitive atomic challan sequence generation. Subject to race conditions under concurrent admissions or bulk billing.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `institutions`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `createInvoice()`, `bulkGenerateInvoices()`, `splitInvoice()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **3**
    - [`includes/FeeService.php:1054`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L1054) (`internal_instance`): `$challan_seq = $this-&gt;getNextChallanSequenceNo($this-&gt;activeSessionId);`
    - [`includes/FeeService.php:5766`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5766) (`internal_instance`): `$challan_seq = $this-&gt;getNextChallanSequenceNo($row[&#039;session_id&#039;] ?? $this-&gt;activeSessionId);`
    - [`includes/FeeService.php:6264`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L6264) (`internal_instance`): `$p_challan_seq = $this-&gt;getNextChallanSequenceNo($inv[&#039;session_id&#039;] ?? $this-&gt;activeSessionId);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 22. `savePlan`

- **1. Exact Method Name**: `savePlan`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function savePlan(int $planId, string $name, string $planType, string $description, ?string $appliesClass, ?int $deptId, ?int $techId, ?int $planSessionId, array $itemLabels, array $itemAmounts, ...$extraArgs): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function savePlan(int $planId, string $name, string $planType, string $description, ?string $appliesClass, ?int $deptId, ?int $techId, ?int $planSessionId, array $itemLabels, array $itemAmounts, ...$extraArgs): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `760` to `913` (154 lines)
- **6. Proposed Destination Domain**: `FeePlanService`
- **7. Risk Level**: **Critical**
  - *Risk Rationale*: Atomic financial record generation; integer-cent split distribution; concession policy auto-application; multi-table transactions.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_plans`
  - `fee_plan_items`
  - `fee_heads`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **4**
    - [`student_management/fees.php:157`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L157) (`instance`): `$response = $feeService-&gt;savePlan(`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:164`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L164) (`instance`): `$createPlanA = $feeServiceA-&gt;savePlan(`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:196`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L196) (`instance`): `$createPlanB = $feeServiceB-&gt;savePlan(`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:816`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L816) (`instance`): `$policyPlanRes = $feeServiceA-&gt;savePlan(`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:164
    - tests/test_finance_reconciliation_and_lifecycle.php:196
    - tests/test_finance_reconciliation_and_lifecycle.php:816

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 23. `deletePlan`

- **1. Exact Method Name**: `deletePlan`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function deletePlan(int $id, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function deletePlan(int $id, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `918` to `934` (17 lines)
- **6. Proposed Destination Domain**: `FeePlanService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_plans`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:184`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L184) (`instance`): `$response = $feeService-&gt;deletePlan(intval($_POST[&#039;id&#039;] ?? 0), $userEmail);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 24. `clonePlan`

- **1. Exact Method Name**: `clonePlan`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function clonePlan(int $sourceId, int $targetSessionId, string $newName, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function clonePlan(int $sourceId, int $targetSessionId, string $newName, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `939` to `979` (41 lines)
- **6. Proposed Destination Domain**: `FeePlanService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_plans`
  - `fee_plan_items`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`student_management/fees.php:188`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L188) (`instance`): `$response = $feeService-&gt;clonePlan(`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:187`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L187) (`instance`): `$cloneRes = $feeServiceA-&gt;clonePlan($planA, $sessionA, &quot;Clone Plan A {$suffix}&quot;, $uEmailA);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:187

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 25. `createInvoice`

- **1. Exact Method Name**: `createInvoice`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function createInvoice(int $studentId, string $title, float $amount, string $dueDate, ?int $feePlanId, int $userId, string $userEmail, array $institution, ?array $smsSettings = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function createInvoice(int $studentId, string $title, float $amount, string $dueDate, ?int $feePlanId, int $userId, string $userEmail, array $institution, ?array $smsSettings = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `984` to `1154` (171 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Critical**
  - *Risk Rationale*: Atomic financial record generation; integer-cent split distribution; concession policy auto-application; multi-table transactions.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_plans`
  - `fee_plan_items`
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_heads`
  - `students`
  - `users`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `classifyFeeCategory()`, `getNextChallanSequenceNo()`, `getActiveConcessionPolicyForPlan()`, `calculateConcessionAmount()`, `allocateInvoiceDiscountToItems()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **16**
    - [`student_management/fees.php:210`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L210) (`instance`): `$response = $feeService-&gt;createInvoice(`
    - [`tests/test_fee_heads_report.php:307`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L307) (`instance`): `$invCreated = $feeService1-&gt;createInvoice($stud1Id, &#039;&#039;, 0, &#039;2026-10-15&#039;, $testPlanId, 1, $adminEmail, [&#039;name&#039; =&gt; &#039;Tenant 1&#039;]);`
    - [`tests/test_fee_heads_report.php:388`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L388) (`instance`): `$t2InvCreated = $feeService2-&gt;createInvoice($stud2Id, &#039;&#039;, 0, &#039;2026-10-20&#039;, $t2PlanId, 1, &#039;admin@tenant2.invalid&#039;, [&#039;name&#039; =&gt; &#039;Tenant 2&#039;]);`
    - [`tests/test_finance_payment_flow.php:44`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_payment_flow.php#L44) (`instance`): `$invoice = $service-&gt;createInvoice($studentId, &#039;E2E_TEST Tuition &#039; . $suffix, 100.00, &#039;2026-12-31&#039;, null, 0, &#039;E2E_TEST_automation@example.invalid&#039;, [&#039;institution_name&#039; =&gt; $institutionName], null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:234`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L234) (`instance`): `$foreignInv = $feeServiceA-&gt;createInvoice($studentA1, &#039;Tuition&#039;, 0, $today, $planB, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA], null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:244`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L244) (`instance`): `$inv1Res = $feeServiceA-&gt;createInvoice($studentA1, &#039;&#039;, 0, $normalDueDate, $planA, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA], null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:258`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L258) (`instance`): `$inv2Res = $feeServiceA-&gt;createInvoice($studentA2, &#039;Custom Term Fee&#039;, 1000.00, $normalDueDate, null, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA], null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:261`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L261) (`instance`): `$directInvRes = $feeServiceA-&gt;createInvoice($studentA2, &#039;&#039;, 0, date(&#039;Y-m-d&#039;, strtotime(&#039;+12 days&#039;)), $planA, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA], null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:315`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L315) (`instance`): `$tenantBInvoice = $feeServiceB-&gt;createInvoice($studentB1, &#039;&#039;, 0, date(&#039;Y-m-d&#039;, strtotime(&#039;+14 days&#039;)), $planB, $adminUserB, $uEmailB, [&#039;institution_name&#039; =&gt; $nameB], null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:415`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L415) (`instance`): `$pctInvRes = $feeServiceA-&gt;createInvoice($studentA2, &#039;Percentage Test Fee&#039;, 100.00, $pastDate, null, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA], null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:493`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L493) (`instance`): `$decimalInv = $feeServiceA-&gt;createInvoice($studentA2, &#039;Decimal Precision Invoice&#039;, 100.01, &#039;2026-10-15&#039;, null, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA], null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:615`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L615) (`instance`): `$invA1Res = $feeServiceA-&gt;createInvoice($studentA1, &#039;Retirement Test Invoice&#039;, 500.00, $normalDueDate, null, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:695`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L695) (`instance`): `$itemInvRes = $feeServiceA-&gt;createInvoice(`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:783`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L783) (`instance`): `$manualInvRes = $feeServiceA-&gt;createInvoice(`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:840`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L840) (`instance`): `$policyInvRes = $feeServiceA-&gt;createInvoice(`
    - [`tests/test_foxpro_concession_import.php:74`](file:///c:/xampp/htdocs/scholaraims/tests/test_foxpro_concession_import.php#L74) (`instance`): `$invRes = $feeService-&gt;createInvoice(`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_heads_report.php:307
    - tests/test_fee_heads_report.php:388
    - tests/test_finance_payment_flow.php:44
    - tests/test_finance_reconciliation_and_lifecycle.php:234
    - tests/test_finance_reconciliation_and_lifecycle.php:244
    - tests/test_finance_reconciliation_and_lifecycle.php:258
    - tests/test_finance_reconciliation_and_lifecycle.php:261
    - tests/test_finance_reconciliation_and_lifecycle.php:315
    - tests/test_finance_reconciliation_and_lifecycle.php:415
    - tests/test_finance_reconciliation_and_lifecycle.php:493
    - tests/test_finance_reconciliation_and_lifecycle.php:615
    - tests/test_finance_reconciliation_and_lifecycle.php:695
    - tests/test_finance_reconciliation_and_lifecycle.php:783
    - tests/test_finance_reconciliation_and_lifecycle.php:840
    - tests/test_foxpro_concession_import.php:74

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 26. `getActiveConcessionPolicyForPlan`

- **1. Exact Method Name**: `getActiveConcessionPolicyForPlan`
- **2. Visibility & Modifiers**: `private instance`
- **3. Exact Source Signature**:
  ```php
  private function getActiveConcessionPolicyForPlan(int $feePlanId): ?array  ```
- **4. Reflection Normalized Signature**:
  ```php
  private function getActiveConcessionPolicyForPlan(int $feePlanId): ?array  ```
  *(Has declared return type: Yes (`?array`))*
- **5. Code Location**: Lines `1156` to `1164` (9 lines)
- **6. Proposed Destination Domain**: `FeeConcessionService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_concession_policies`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `createInvoice()`, `bulkGenerateInvoices()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **2**
    - [`includes/FeeService.php:1030`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L1030) (`internal_instance`): `$policy = $this-&gt;getActiveConcessionPolicyForPlan($feePlanId);`
    - [`includes/FeeService.php:5751`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5751) (`internal_instance`): `$policy = $this-&gt;getActiveConcessionPolicyForPlan($rowPlanId);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Not Required (Private internal helper)
---
### 27. `calculateConcessionAmount`

- **1. Exact Method Name**: `calculateConcessionAmount`
- **2. Visibility & Modifiers**: `private instance`
- **3. Exact Source Signature**:
  ```php
  private function calculateConcessionAmount(float $grossAmount, array $policy): float  ```
- **4. Reflection Normalized Signature**:
  ```php
  private function calculateConcessionAmount(float $grossAmount, array $policy): float  ```
  *(Has declared return type: Yes (`float`))*
- **5. Code Location**: Lines `1166` to `1173` (8 lines)
- **6. Proposed Destination Domain**: `FeeConcessionService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `createInvoice()`, `bulkGenerateInvoices()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **2**
    - [`includes/FeeService.php:1032`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L1032) (`internal_instance`): `$discountAmount = $this-&gt;calculateConcessionAmount($grossAmount, $policy);`
    - [`includes/FeeService.php:5753`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5753) (`internal_instance`): `$discountAmount = $this-&gt;calculateConcessionAmount($grossAmount, $policy);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Not Required (Private internal helper)
---
### 28. `allocateInvoiceDiscountToItems`

- **1. Exact Method Name**: `allocateInvoiceDiscountToItems`
- **2. Visibility & Modifiers**: `private instance`
- **3. Exact Source Signature**:
  ```php
  private function allocateInvoiceDiscountToItems(int $invoiceId, float $discountAmount): void  ```
- **4. Reflection Normalized Signature**:
  ```php
  private function allocateInvoiceDiscountToItems(int $invoiceId, float $discountAmount): void  ```
  *(Has declared return type: Yes (`void`))*
- **5. Code Location**: Lines `1175` to `1201` (27 lines)
- **6. Proposed Destination Domain**: `FeeConcessionService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoice_items`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `createInvoice()`, `bulkGenerateInvoices()`, `applyDiscount()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **3**
    - [`includes/FeeService.php:1118`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L1118) (`internal_instance`): `$this-&gt;allocateInvoiceDiscountToItems($new_invoice_id, $discountAmount);`
    - [`includes/FeeService.php:5720`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5720) (`internal_instance`): `$this-&gt;allocateInvoiceDiscountToItems((int)$inv[&#039;id&#039;], $discountTotal);`
    - [`includes/FeeService.php:6145`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L6145) (`internal_instance`): `$this-&gt;allocateInvoiceDiscountToItems($id, $amount);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Not Required (Private internal helper)
---
### 29. `recordPayment`

- **1. Exact Method Name**: `recordPayment`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function recordPayment(int $invoiceId, float $amount, string $method, int $userId, string $userEmail, array $institution, ?string $paymentDate = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function recordPayment(int $invoiceId, float $amount, string $method, int $userId, string $userEmail, array $institution, ?string $paymentDate = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `1206` to `1326` (121 lines)
- **6. Proposed Destination Domain**: `FeePaymentService`
- **7. Risk Level**: **Critical**
  - *Risk Rationale*: Direct financial money mutator; item-level waterfall allocation across fee_invoice_items; atomic Daybook CRV/BRV auto-posting; strict rollback guards.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_payments`
  - `students`
  - `users`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `postBankScrollRows()`  - *Note on Invoice Dependency*: Performs direct SQL balance updates and waterfall allocation across `fee_invoices` and `fee_invoice_items` within its own database transaction. Does **not** invoke `FeeInvoiceService` methods.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **18**
    - [`student_management/fees.php:224`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L224) (`instance`): `$response = $feeService-&gt;recordPayment(`
    - [`tests/test_automated_accounting_hooks.php:85`](file:///c:/xampp/htdocs/scholaraims/tests/test_automated_accounting_hooks.php#L85) (`instance`): `$payResult1 = $feeServiceA-&gt;recordPayment($invoiceIdA, 5000.00, &#039;cash&#039;, 1, &#039;admin@example.invalid&#039;, $institutionAData);`
    - [`tests/test_automated_accounting_hooks.php:178`](file:///c:/xampp/htdocs/scholaraims/tests/test_automated_accounting_hooks.php#L178) (`instance`): `$payResult2 = $feeServiceA-&gt;recordPayment($invoiceIdA, 8000.00, &#039;bank_transfer&#039;, 1, &#039;admin@example.invalid&#039;, $institutionAData);`
    - [`tests/test_finance_payment_flow.php:49`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_payment_flow.php#L49) (`instance`): `$firstPayment = $service-&gt;recordPayment($invoiceId, 40.00, &#039;cash&#039;, 0, &#039;E2E_TEST_automation@example.invalid&#039;, [&#039;institution_name&#039; =&gt; $institutionName]);`
    - [`tests/test_finance_payment_flow.php:51`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_payment_flow.php#L51) (`instance`): `$secondPayment = $service-&gt;recordPayment($invoiceId, 60.00, &#039;bank_transfer&#039;, 0, &#039;E2E_TEST_automation@example.invalid&#039;, [&#039;institution_name&#039; =&gt; $institutionName]);`
    - [`tests/test_finance_payment_flow.php:61`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_payment_flow.php#L61) (`instance`): `$overpayment = $service-&gt;recordPayment($invoiceId, 1.00, &#039;cash&#039;, 0, &#039;E2E_TEST_automation@example.invalid&#039;, [&#039;institution_name&#039; =&gt; $institutionName]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:438`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L438) (`instance`): `$pay1 = $feeServiceA-&gt;recordPayment($inv1Id, 200.00, &#039;cash&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:453`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L453) (`instance`): `$pay2 = $feeServiceA-&gt;recordPayment($inv1Id, 400.00, &#039;bank_transfer&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:465`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L465) (`instance`): `$overpay = $feeServiceA-&gt;recordPayment($inv1Id, 1.00, &#039;cash&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:496`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L496) (`instance`): `$decimalPay1 = $feeServiceA-&gt;recordPayment($decimalInvId, 33.34, &#039;cash&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:497`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L497) (`instance`): `$decimalPay2 = $feeServiceA-&gt;recordPayment($decimalInvId, 66.67, &#039;cash&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:587`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L587) (`instance`): `$crossPay = $feeServiceB-&gt;recordPayment($inv1Id, 50.00, &#039;cash&#039;, $adminUserB, $uEmailB, [&#039;institution_name&#039; =&gt; $nameB]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:671`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L671) (`instance`): `$payRes = $feeServiceA-&gt;recordPayment($invA1Id, 500.00, &#039;bank_transfer&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:719`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L719) (`instance`): `$partialRes = $feeServiceA-&gt;recordPayment($itemInvId, $firstItemAmt, &#039;cash&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:739`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L739) (`instance`): `$fullRes = $feeServiceA-&gt;recordPayment($itemInvId, $remaining, &#039;bank_transfer&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:753`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L753) (`instance`): `$overpayItem = $feeServiceA-&gt;recordPayment($itemInvId, 1.00, &#039;cash&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:796`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L796) (`instance`): `$manualPayRes = $feeServiceA-&gt;recordPayment($manualInvId, 100.00, &#039;cash&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:863`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L863) (`instance`): `$policyPayRes = $feeServiceA-&gt;recordPayment($policyInvId, 900.00, &#039;cash&#039;, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:7444`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L7444) (`internal_instance`): `$payRes = $this-&gt;recordPayment($invoiceId, $amount, &#039;bank_transfer&#039;, $userId, $userEmail, $institution, $paidDate);`
- **14. Reference-Only Mentions (Non-Executable)**: **2**
  - [`includes/FeeService.php:2647`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L2647) (`comment`): `// Check if stored item-level allocations exist (recorded via modern recordPayment)`
  - [`includes/FeeService.php:7383`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L7383) (`comment`): `/**`
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_automated_accounting_hooks.php:85
    - tests/test_automated_accounting_hooks.php:178
    - tests/test_finance_payment_flow.php:49
    - tests/test_finance_payment_flow.php:51
    - tests/test_finance_payment_flow.php:61
    - tests/test_finance_reconciliation_and_lifecycle.php:438
    - tests/test_finance_reconciliation_and_lifecycle.php:453
    - tests/test_finance_reconciliation_and_lifecycle.php:465
    - tests/test_finance_reconciliation_and_lifecycle.php:496
    - tests/test_finance_reconciliation_and_lifecycle.php:497
    - tests/test_finance_reconciliation_and_lifecycle.php:587
    - tests/test_finance_reconciliation_and_lifecycle.php:671
    - tests/test_finance_reconciliation_and_lifecycle.php:719
    - tests/test_finance_reconciliation_and_lifecycle.php:739
    - tests/test_finance_reconciliation_and_lifecycle.php:753
    - tests/test_finance_reconciliation_and_lifecycle.php:796
    - tests/test_finance_reconciliation_and_lifecycle.php:863

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 30. `voidPayment`

- **1. Exact Method Name**: `voidPayment`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function voidPayment(int $paymentId, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function voidPayment(int $paymentId, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `1331` to `1426` (96 lines)
- **6. Proposed Destination Domain**: `FeePaymentService`
- **7. Risk Level**: **Critical**
  - *Risk Rationale*: Direct financial money mutator; item-level waterfall allocation across fee_invoice_items; atomic Daybook CRV/BRV auto-posting; strict rollback guards.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_payments`
  - `students`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)  - *Note on Invoice Dependency*: Performs direct SQL balance updates and waterfall allocation across `fee_invoices` and `fee_invoice_items` within its own database transaction. Does **not** invoke `FeeInvoiceService` methods.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **8**
    - [`student_management/fees.php:235`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L235) (`instance`): `$response = $feeService-&gt;voidPayment(intval($_POST[&#039;payment_id&#039;] ?? 0), $userEmail);`
    - [`tests/test_automated_accounting_hooks.php:304`](file:///c:/xampp/htdocs/scholaraims/tests/test_automated_accounting_hooks.php#L304) (`instance`): `$voidRes = $feeServiceA-&gt;voidPayment($cashPayIdA, &#039;admin@example.invalid&#039;);`
    - [`tests/test_finance_payment_flow.php:71`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_payment_flow.php#L71) (`instance`): `$voidSecond = $service-&gt;voidPayment((int)$paymentRows[1][&#039;id&#039;], &#039;E2E_TEST_automation@example.invalid&#039;);`
    - [`tests/test_finance_payment_flow.php:73`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_payment_flow.php#L73) (`instance`): `$voidFirst = $service-&gt;voidPayment((int)$paymentRows[0][&#039;id&#039;], &#039;E2E_TEST_automation@example.invalid&#039;);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:476`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L476) (`instance`): `$voidRes = $feeServiceA-&gt;voidPayment((int)$lastPay[&#039;id&#039;], $uEmailA);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:487`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L487) (`instance`): `$voidAgain = $feeServiceA-&gt;voidPayment((int)$lastPay[&#039;id&#039;], $uEmailA);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:591`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L591) (`instance`): `$crossVoid = $feeServiceB-&gt;voidPayment((int)$bulkPayments[0][&#039;id&#039;], $uEmailB);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:765`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L765) (`instance`): `$voidItemRes = $feeServiceA-&gt;voidPayment((int)$lastItemPay[&#039;id&#039;], $uEmailA);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_automated_accounting_hooks.php:304
    - tests/test_finance_payment_flow.php:71
    - tests/test_finance_payment_flow.php:73
    - tests/test_finance_reconciliation_and_lifecycle.php:476
    - tests/test_finance_reconciliation_and_lifecycle.php:487
    - tests/test_finance_reconciliation_and_lifecycle.php:591
    - tests/test_finance_reconciliation_and_lifecycle.php:765

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 31. `getStudentLedger`

- **1. Exact Method Name**: `getStudentLedger`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getStudentLedger(int $studentId): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getStudentLedger(int $studentId): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `1431` to `1483` (53 lines)
- **6. Proposed Destination Domain**: `FeePaymentService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_payments`
  - `students`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:250`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L250) (`instance`): `$response = $feeService-&gt;getStudentLedger(intval($_POST[&#039;student_id&#039;] ?? 0));`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 32. `addExpense`

- **1. Exact Method Name**: `addExpense`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function addExpense(string $title, string $category, float $amount, string $date, string $description, int $userId, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function addExpense(string $title, string $category, float $amount, string $date, string $description, int $userId, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `1488` to `1508` (21 lines)
- **6. Proposed Destination Domain**: `FeeService (Retained Legacy Expense)`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `expenses`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)  - *Note on Implementation*: Direct SQL query/mutation implementation inside `FeeService`. Does **not** invoke `ExpenseService`. Conservatively retained in `FeeService` to preserve contracts.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 33. `deleteExpense`

- **1. Exact Method Name**: `deleteExpense`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function deleteExpense(int $id, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function deleteExpense(int $id, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `1513` to `1548` (36 lines)
- **6. Proposed Destination Domain**: `FeeService (Retained Legacy Expense)`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `expenses`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)  - *Note on Implementation*: Direct SQL query/mutation implementation inside `FeeService`. Does **not** invoke `ExpenseService`. Conservatively retained in `FeeService` to preserve contracts.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 34. `getExpenses`

- **1. Exact Method Name**: `getExpenses`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getExpenses(?int $sessionId = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getExpenses(?int $sessionId = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `1553` to `1568` (16 lines)
- **6. Proposed Destination Domain**: `FeeService (Retained Legacy Expense)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `expenses`
  - `users`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `getDashboardData()`  - *Note on Implementation*: Direct SQL query/mutation implementation inside `FeeService`. Does **not** invoke `ExpenseService`. Conservatively retained in `FeeService` to preserve contracts.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:2159`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L2159) (`internal_instance`): `$expenses = $this-&gt;getExpenses();`
- **14. Reference-Only Mentions (Non-Executable)**: **1**
  - [`tests/test_expense_separation.php:47`](file:///c:/xampp/htdocs/scholaraims/tests/test_expense_separation.php#L47) (`string_literal`): `exp_assert(str_contains($expCode, &quot;getExpenses&quot;) || str_contains($expCode, &quot;getExpenseReport&quot;), &quot;expense_management.php calls FeeService getExpenses or getExpenseReport&quot;);`
- **15. Test Coverage Classification**:
  - *Category*: **Static/source-contract assertion**
  - *Evidence*:
    - tests/test_expense_separation.php:83-84 (Source string/token assertions)

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 35. `getExpenseMetrics`

- **1. Exact Method Name**: `getExpenseMetrics`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getExpenseMetrics(?int $sessionId = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getExpenseMetrics(?int $sessionId = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `1573` to `1611` (39 lines)
- **6. Proposed Destination Domain**: `FeeService (Retained Legacy Expense)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `expenses`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)  - *Note on Implementation*: Direct SQL query/mutation implementation inside `FeeService`. Does **not** invoke `ExpenseService`. Conservatively retained in `FeeService` to preserve contracts.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **1**
  - [`tests/test_expense_separation.php:48`](file:///c:/xampp/htdocs/scholaraims/tests/test_expense_separation.php#L48) (`string_literal`): `exp_assert(str_contains($expCode, &quot;getExpenseMetrics&quot;) || str_contains($expCode, &quot;getExpenseReport&quot;), &quot;expense_management.php calls FeeService getExpenseMetrics or getExpenseReport&quot;);`
- **15. Test Coverage Classification**:
  - *Category*: **Static/source-contract assertion**
  - *Evidence*:
    - tests/test_expense_separation.php:83-84 (Source string/token assertions)

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 36. `getExpenseReport`

- **1. Exact Method Name**: `getExpenseReport`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getExpenseReport(string $filterPreset = 'this_month', string $customStart = '', string $customEnd = '', ?string $categoryFilter = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getExpenseReport(string $filterPreset = 'this_month', string $customStart = '', string $customEnd = '', ?string $categoryFilter = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `1616` to `1892` (277 lines)
- **6. Proposed Destination Domain**: `FeeService (Retained Legacy Expense)`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `expenses`
  - `users`
  - `accounting_vouchers`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `exportExpensesCsv()`  - *Note on Implementation*: Direct SQL query/mutation implementation inside `FeeService`. Does **not** invoke `ExpenseService`. Conservatively retained in `FeeService` to preserve contracts.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **4**
    - [`student_management/expense_management.php:175`](file:///c:/xampp/htdocs/scholaraims/student_management/expense_management.php#L175) (`instance`): `$report = $feeService-&gt;getExpenseReport($filter_preset, $custom_start, $custom_end, $category_filter);`
    - [`tests/test_expense_reports.php:134`](file:///c:/xampp/htdocs/scholaraims/tests/test_expense_reports.php#L134) (`instance`): `$repThisMonth = $serviceA-&gt;getExpenseReport(&#039;this_month&#039;);`
    - [`tests/test_expense_reports.php:152`](file:///c:/xampp/htdocs/scholaraims/tests/test_expense_reports.php#L152) (`instance`): `$repCat = $serviceA-&gt;getExpenseReport(&#039;this_month&#039;, &#039;&#039;, &#039;&#039;, &#039;Utilities&#039;);`
    - [`tests/test_expense_reports.php:159`](file:///c:/xampp/htdocs/scholaraims/tests/test_expense_reports.php#L159) (`instance`): `$repAll = $serviceA-&gt;getExpenseReport(&#039;all&#039;);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:1903`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L1903) (`internal_instance`): `$report = $this-&gt;getExpenseReport($preset, $customStart, $customEnd, $category);`
- **14. Reference-Only Mentions (Non-Executable)**: **2**
  - [`tests/test_expense_separation.php:47`](file:///c:/xampp/htdocs/scholaraims/tests/test_expense_separation.php#L47) (`string_literal`): `exp_assert(str_contains($expCode, &quot;getExpenses&quot;) || str_contains($expCode, &quot;getExpenseReport&quot;), &quot;expense_management.php calls FeeService getExpenses or getExpenseReport&quot;);`
  - [`tests/test_expense_separation.php:48`](file:///c:/xampp/htdocs/scholaraims/tests/test_expense_separation.php#L48) (`string_literal`): `exp_assert(str_contains($expCode, &quot;getExpenseMetrics&quot;) || str_contains($expCode, &quot;getExpenseReport&quot;), &quot;expense_management.php calls FeeService getExpenseMetrics or getExpenseReport&quot;);`
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_expense_reports.php:134
    - tests/test_expense_reports.php:152
    - tests/test_expense_reports.php:159

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 37. `exportExpensesCsv`

- **1. Exact Method Name**: `exportExpensesCsv`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function exportExpensesCsv(array $filters = [], string $institutionName = ''): void  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function exportExpensesCsv(array $filters = [], string $institutionName = ''): void  ```
  *(Has declared return type: Yes (`void`))*
- **5. Code Location**: Lines `1897` to `1954` (58 lines)
- **6. Proposed Destination Domain**: `FeeService (Retained Legacy Expense)`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getExpenseReport()`  - *Called by*: None (Entry point)  - *Note on Implementation*: Direct SQL query/mutation implementation inside `FeeService`. Does **not** invoke `ExpenseService`. Conservatively retained in `FeeService` to preserve contracts.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/expense_management.php:165`](file:///c:/xampp/htdocs/scholaraims/student_management/expense_management.php#L165) (`instance`): `$feeService-&gt;exportExpensesCsv([`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 38. `recordSalary`

- **1. Exact Method Name**: `recordSalary`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function recordSalary(int $staffUserId, int $month, int $year, float $netSalary, string $remarks, int $adminUserId, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function recordSalary(int $staffUserId, int $month, int $year, float $netSalary, string $remarks, int $adminUserId, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `1959` to `2016` (58 lines)
- **6. Proposed Destination Domain**: `FeeService (Retained Legacy Payroll)`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `users`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)  - *Note on Implementation*: Direct SQL query/mutation implementation on `users` and `staff_payroll` inside `FeeService`. Does **not** invoke `PayrollService`. Conservatively retained in `FeeService`.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **8**
    - [`tests/test_staff_payroll_and_messaging_hardening.php:108`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L108) (`instance`): `$crossRec = $feeServiceA-&gt;recordSalary($staffB1, 9, 2026, 60000.00, &#039;Cross tenant attempt&#039;, 1, $emailA);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:116`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L116) (`instance`): `$badMonth = $feeServiceA-&gt;recordSalary($staffA1, 13, 2026, 75000.00, &#039;Bad month&#039;, 1, $emailA);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:119`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L119) (`instance`): `$badYear = $feeServiceA-&gt;recordSalary($staffA1, 9, 1990, 75000.00, &#039;Bad year&#039;, 1, $emailA);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:122`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L122) (`instance`): `$badAmount = $feeServiceA-&gt;recordSalary($staffA1, 9, 2026, -500.00, &#039;Negative amount&#039;, 1, $emailA);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:129`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L129) (`instance`): `$rec1 = $feeServiceA-&gt;recordSalary($staffA1, 8, 2026, 75000.00, &#039;August salary&#039;, 1, $emailA);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:132`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L132) (`instance`): `$recDup = $feeServiceA-&gt;recordSalary($staffA1, 8, 2026, 75000.00, &#039;August duplicate attempt&#039;, 1, $emailA);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:141`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L141) (`instance`): `$recDed = $feeServiceA-&gt;recordSalary($staffA1, 9, 2026, 70000.00, &#039;5000 absent deduction&#039;, 1, $emailA);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:161`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L161) (`instance`): `$recAll = $feeServiceA-&gt;recordSalary($staffA2, 9, 2026, 56000.00, &#039;6000 performance bonus&#039;, 1, $emailA);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_staff_payroll_and_messaging_hardening.php:108
    - tests/test_staff_payroll_and_messaging_hardening.php:116
    - tests/test_staff_payroll_and_messaging_hardening.php:119
    - tests/test_staff_payroll_and_messaging_hardening.php:122
    - tests/test_staff_payroll_and_messaging_hardening.php:129
    - tests/test_staff_payroll_and_messaging_hardening.php:132
    - tests/test_staff_payroll_and_messaging_hardening.php:141
    - tests/test_staff_payroll_and_messaging_hardening.php:161

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 39. `voidSalary`

- **1. Exact Method Name**: `voidSalary`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function voidSalary(int $id, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function voidSalary(int $id, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `2021` to `2047` (27 lines)
- **6. Proposed Destination Domain**: `FeeService (Retained Legacy Payroll)`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `users`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)  - *Note on Implementation*: Direct SQL mutation/read implementation on `staff_payroll` joined to `users` inside `FeeService`. Does **not** invoke `PayrollService`. Conservatively retained in `FeeService`.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`tests/test_staff_payroll_and_messaging_hardening.php:213`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L213) (`instance`): `$crossVoid = $feeServiceB-&gt;voidSalary($payRecordId1, $emailB);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:228`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L228) (`instance`): `$ownVoid = $feeServiceA-&gt;voidSalary($payRecordId1, $emailA);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:239`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L239) (`instance`): `$reVoid = $feeServiceA-&gt;voidSalary($payRecordId1, $emailA);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_staff_payroll_and_messaging_hardening.php:213
    - tests/test_staff_payroll_and_messaging_hardening.php:228
    - tests/test_staff_payroll_and_messaging_hardening.php:239

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 40. `searchStudents`

- **1. Exact Method Name**: `searchStudents`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function searchStudents(string $query): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function searchStudents(string $query): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `2052` to `2071` (20 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `students`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:245`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L245) (`instance`): `&#039;students&#039; =&gt; $feeService-&gt;searchStudents(trim($_POST[&#039;q&#039;] ?? &#039;&#039;)),`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 41. `findInvoiceByRef`

- **1. Exact Method Name**: `findInvoiceByRef`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function findInvoiceByRef(string $ref): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function findInvoiceByRef(string $ref): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `2076` to `2094` (19 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `students`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:239`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L239) (`instance`): `$response = $feeService-&gt;findInvoiceByRef(trim($_POST[&#039;ref&#039;] ?? &#039;&#039;));`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 42. `getDashboardData`

- **1. Exact Method Name**: `getDashboardData`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getDashboardData(?string $f_sess = null, ?string $activeTab = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getDashboardData(?string $f_sess = null, ?string $activeTab = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `2099` to `2286` (188 lines)
- **6. Proposed Destination Domain**: `FeeService (Root Orchestrator)`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `expenses`
  - `students`
  - `users`
  - `staff_payroll_items`
  - `staff_payroll_runs`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getDashboardMetrics()`, `getFeeStructures()`, `getFeePlans()`, `getExpenses()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`student_management/fees.php:366`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L366) (`instance`): `$dashboardData = $feeService-&gt;getDashboardData($f_sess, $active_tab);`
    - [`tests/test_fee_department_programs.php:41`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_department_programs.php#L41) (`chained_new`): `$dashboard = (new FeeService($conn, $institutionId))-&gt;getDashboardData();`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **3**
  - [`tests/test_fee_salary_route_retirement.php:2`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_salary_route_retirement.php#L2) (`comment`): `/**`
  - [`tests/test_fee_salary_route_retirement.php:36`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_salary_route_retirement.php#L36) (`comment`): `// 2. Static Guards on FeeService::getDashboardData() and getDashboardMetrics()`
  - [`tests/test_fee_salary_route_retirement.php:41`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_salary_route_retirement.php#L41) (`comment`): `// Ensure getDashboardData does not query staff_payroll`
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_department_programs.php:41

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 43. `getPaymentReport`

- **1. Exact Method Name**: `getPaymentReport`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getPaymentReport($connOrInst, $instOrStart = '', $sessionOrEnd = '', string $filter_preset = 'this_month', string $custom_start = '', string $custom_end = '', ?DateTimeZone $inst_tz = null, ?string $boardLabel = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getPaymentReport($connOrInst, $instOrStart = '', $sessionOrEnd = '', string $filter_preset = 'this_month', string $custom_start = '', string $custom_end = '', ?DateTimeZone $inst_tz = null, ?string $boardLabel = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `2301` to `2977` (677 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_payments`
  - `students`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `classifyFeeCategory()`, `getCategoryMeta()`, `getReceivableAgingReport()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **19**
    - [`includes/PreviewService.php:160`](file:///c:/xampp/htdocs/scholaraims/includes/PreviewService.php#L160) (`static`): `$report = FeeService::getPaymentReport(`
    - [`includes/PreviewService.php:218`](file:///c:/xampp/htdocs/scholaraims/includes/PreviewService.php#L218) (`static`): `$report = FeeService::getPaymentReport(`
    - [`student_management/fee_reports.php:178`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L178) (`static`): `$report = FeeService::getPaymentReport($conn, $institution_id, $active_session_id, $filter_preset, $custom_start, $custom_end, $inst_tz, $board_label);`
    - [`tests/test_automated_accounting_hooks.php:367`](file:///c:/xampp/htdocs/scholaraims/tests/test_automated_accounting_hooks.php#L367) (`static`): `$feeReportA = FeeService::getPaymentReport($conn, $instIdA, null, &#039;today&#039;);`
    - [`tests/test_bank_reconciliation_report.php:138`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L138) (`static`): `$reportT1 = FeeService::getPaymentReport($conn, $t1Id, $s1Id, &#039;custom&#039;, &#039;2026-09-01&#039;, &#039;2026-09-30&#039;);`
    - [`tests/test_bank_reconciliation_report.php:160`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L160) (`static`): `$reportT2 = FeeService::getPaymentReport($conn, $t2Id, $s2Id, &#039;custom&#039;, &#039;2026-09-01&#039;, &#039;2026-09-30&#039;);`
    - [`tests/test_fee_heads_report.php:157`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L157) (`static`): `$report = FeeService::getPaymentReport($conn, $t1Id, $s1Id, &#039;custom&#039;, &#039;2026-09-01&#039;, &#039;2026-09-30&#039;);`
    - [`tests/test_fee_heads_report.php:328`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L328) (`static`): `$octReport = FeeService::getPaymentReport($conn, $t1Id, $s1Id, &#039;custom&#039;, &#039;2026-10-01&#039;, &#039;2026-10-31&#039;);`
    - [`tests/test_fee_heads_report.php:356`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L356) (`static`): `$mixedReport = FeeService::getPaymentReport($conn, $t1Id, $s1Id, &#039;custom&#039;, &#039;2026-10-01&#039;, &#039;2026-10-31&#039;);`
    - [`tests/test_fee_heads_report.php:394`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L394) (`static`): `$checkT1Report = FeeService::getPaymentReport($conn, $t1Id, $s1Id, &#039;custom&#039;, &#039;2026-10-01&#039;, &#039;2026-10-31&#039;);`
    - [`tests/test_fee_reports_legacy_parity.php:124`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L124) (`static`): `$reportT1 = FeeService::getPaymentReport($conn, $t1Id, $s1Id, &#039;custom&#039;, &#039;2026-09-01&#039;, &#039;2026-09-30&#039;);`
    - [`tests/test_fee_reports_legacy_parity.php:189`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L189) (`static`): `$repRollup = FeeService::getPaymentReport($conn, $t1Id, $s1Id, &#039;custom&#039;, &#039;2026-09-01&#039;, &#039;2026-09-30&#039;);`
    - [`tests/test_fee_reports_legacy_parity.php:1277`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1277) (`static`): `$paymentReport = FeeService::getPaymentReport($conn, $t1Id, $s1Id, &#039;custom&#039;, $today, $today);`
    - [`tests/test_fee_reports_phase1.php:200`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_phase1.php#L200) (`static`): `$reportToday = FeeService::getPaymentReport($conn, $inst1, $sess1, &#039;custom&#039;, $today, $today, new DateTimeZone(&#039;UTC&#039;));`
    - [`tests/test_fee_report_totals.php:85`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_report_totals.php#L85) (`static`): `$report = FeeService::getPaymentReport($conn, $institutionIds[0], $sessionIds[0], &#039;custom&#039;, $today, $today, new DateTimeZone(&#039;UTC&#039;));`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:341`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L341) (`static`): `$discountReport = FeeService::getPaymentReport($conn, $tenantA, $sessionA, &#039;custom&#039;, date(&#039;Y-01-01&#039;), date(&#039;Y-12-31&#039;), new DateTimeZone(&#039;UTC&#039;));`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:566`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L566) (`static`): `$report = FeeService::getPaymentReport($conn, $tenantA, $sessionA, &#039;custom&#039;, date(&#039;Y-01-01&#039;), date(&#039;Y-12-31&#039;), new DateTimeZone(&#039;UTC&#039;));`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:603`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L603) (`static`): `$reportB = FeeService::getPaymentReport($conn, $tenantB, $sessionB, &#039;custom&#039;, date(&#039;Y-01-01&#039;), date(&#039;Y-12-31&#039;), new DateTimeZone(&#039;UTC&#039;));`
    - [`tests/test_ledger_reports.php:388`](file:///c:/xampp/htdocs/scholaraims/tests/test_ledger_reports.php#L388) (`static`): `$reportHub = FeeService::getPaymentReport($conn, $tenantA, null, &#039;custom&#039;, $day1, $day2);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **4**
  - [`tests/test_bank_reconciliation_report.php:2`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L2) (`comment`): `/**`
  - [`tests/test_bank_reconciliation_report.php:136`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L136) (`comment`): `// Test 1: getPaymentReport returns safe default empty bank_reconciliation structure without error`
  - [`tests/test_fee_reports_legacy_parity.php:188`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L188) (`comment`): `// Run getPaymentReport`
  - [`tests/test_fee_reports_legacy_parity.php:1276`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1276) (`comment`): `// 3. Backward Compatibility Contract: FeeService::getPaymentReport ledger_analytics`
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_automated_accounting_hooks.php:367
    - tests/test_bank_reconciliation_report.php:138
    - tests/test_bank_reconciliation_report.php:160
    - tests/test_fee_heads_report.php:157
    - tests/test_fee_heads_report.php:328
    - tests/test_fee_heads_report.php:356
    - tests/test_fee_heads_report.php:394
    - tests/test_fee_reports_legacy_parity.php:124
    - tests/test_fee_reports_legacy_parity.php:189
    - tests/test_fee_reports_legacy_parity.php:1277
    - tests/test_fee_reports_phase1.php:200
    - tests/test_fee_report_totals.php:85
    - tests/test_finance_reconciliation_and_lifecycle.php:341
    - tests/test_finance_reconciliation_and_lifecycle.php:566
    - tests/test_finance_reconciliation_and_lifecycle.php:603
    - tests/test_ledger_reports.php:388

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 44. `getReceivableAgingReport`

- **1. Exact Method Name**: `getReceivableAgingReport`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getReceivableAgingReport(mysqli $conn, int $institutionId, ?int $activeSessionId = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getReceivableAgingReport(mysqli $conn, int $institutionId, ?int $activeSessionId = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `2989` to `3133` (145 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `students`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `getPaymentReport()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`includes/PreviewService.php:654`](file:///c:/xampp/htdocs/scholaraims/includes/PreviewService.php#L654) (`static`): `$aging = FeeService::getReceivableAgingReport($this-&gt;conn, $this-&gt;institutionId, $sessionId);`
    - [`tests/test_ledger_reports.php:375`](file:///c:/xampp/htdocs/scholaraims/tests/test_ledger_reports.php#L375) (`static`): `$agingRep = FeeService::getReceivableAgingReport($conn, $tenantA);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:2965`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L2965) (`internal_static`): `$receivableAging = self::getReceivableAgingReport($conn, $institutionId, $active_session_id);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_ledger_reports.php:375

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 45. `formatChallanSerial`

- **1. Exact Method Name**: `formatChallanSerial`
- **2. Visibility & Modifiers**: `private static`
- **3. Exact Source Signature**:
  ```php
  private static function formatChallanSerial(array $row, string $pattern): string  ```
- **4. Reflection Normalized Signature**:
  ```php
  private static function formatChallanSerial(array $row, string $pattern): string  ```
  *(Has declared return type: Yes (`string`))*
- **5. Code Location**: Lines `3135` to `3150` (16 lines)
- **6. Proposed Destination Domain**: `FeePrintService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `getChallanRegisterReport()`, `getDailyCashCollectionReport()`, `getPrintChallanData()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **3**
    - [`includes/FeeService.php:3285`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L3285) (`internal_static`): `$row[&#039;challan_number&#039;] = self::formatChallanSerial($row, trim((string)($row[&#039;challan_serial_pattern&#039;] ?? &#039;&#039;)));`
    - [`includes/FeeService.php:4230`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L4230) (`internal_static`): `$r[&#039;challan_number&#039;] = self::formatChallanSerial($r, trim((string)($r[&#039;challan_serial_pattern&#039;] ?? &#039;&#039;)));`
    - [`includes/FeeService.php:5109`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5109) (`internal_static`): `$data[&#039;voucher_no&#039;] = self::formatChallanSerial($data, trim((string)($data[&#039;challan_serial_pattern&#039;] ?? &#039;&#039;)));`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Not Required (Private internal helper)
---
### 46. `getChallanRegisterReport`

- **1. Exact Method Name**: `getChallanRegisterReport`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getChallanRegisterReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getChallanRegisterReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `3155` to `3357` (203 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_payments`
  - `students`
  - `institutions`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `formatChallanSerial()`  - *Called by*: `exportChallanRegisterCsv()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **9**
    - [`student_management/fee_reports.php:200`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L200) (`static`): `$challan_register = FeeService::getChallanRegisterReport(`
    - [`student_management/print_fee_report.php:122`](file:///c:/xampp/htdocs/scholaraims/student_management/print_fee_report.php#L122) (`static`): `$reportData = FeeService::getChallanRegisterReport($conn, $institution_id, $active_session_id ? (int)$active_session_id : null, $filters, $inst_tz);`
    - [`tests/test_fee_reports_legacy_parity.php:410`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L410) (`static`): `$challansT1 = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [`
    - [`tests/test_fee_reports_legacy_parity.php:426`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L426) (`static`): `$paidChallans = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [`
    - [`tests/test_fee_reports_legacy_parity.php:431`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L431) (`static`): `$searchedChallans = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [`
    - [`tests/test_fee_reports_legacy_parity.php:436`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L436) (`static`): `$challansT2 = FeeService::getChallanRegisterReport($conn, $t2Id, $s2Id, [`
    - [`tests/test_fee_reports_legacy_parity.php:854`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L854) (`static`): `$challansTech1 = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [&#039;start_date&#039; =&gt; $today, &#039;end_date&#039; =&gt; $today, &#039;technology_id&#039; =&gt; $tech1Id]);`
    - [`tests/test_fee_reports_legacy_parity.php:857`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L857) (`static`): `$challansEve = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [&#039;start_date&#039; =&gt; $today, &#039;end_date&#039; =&gt; $today, &#039;shift&#039; =&gt; &#039;Evening&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:860`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L860) (`static`): `$challansYr2 = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [&#039;start_date&#039; =&gt; $today, &#039;end_date&#039; =&gt; $today, &#039;academic_year&#039; =&gt; &#039;2&#039;]);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:3361`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L3361) (`internal_static`): `$report = self::getChallanRegisterReport($conn, $institutionId, $sessionId, $filters, $instTz);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_reports_legacy_parity.php:410
    - tests/test_fee_reports_legacy_parity.php:426
    - tests/test_fee_reports_legacy_parity.php:431
    - tests/test_fee_reports_legacy_parity.php:436
    - tests/test_fee_reports_legacy_parity.php:854
    - tests/test_fee_reports_legacy_parity.php:857
    - tests/test_fee_reports_legacy_parity.php:860

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 47. `exportChallanRegisterCsv`

- **1. Exact Method Name**: `exportChallanRegisterCsv`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function exportChallanRegisterCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): void  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function exportChallanRegisterCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): void  ```
  *(Has declared return type: Yes (`void`))*
- **5. Code Location**: Lines `3359` to `3390` (32 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `delegated`
  - *Transitive Table Dependencies (Source Verified)*: fee_invoices, students, classes- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getChallanRegisterReport()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fee_reports.php:121`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L121) (`static`): `FeeService::exportChallanRegisterCsv(`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 48. `getStudentInstallmentBalanceReport`

- **1. Exact Method Name**: `getStudentInstallmentBalanceReport`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getStudentInstallmentBalanceReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getStudentInstallmentBalanceReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `3395` to `3761` (367 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_plans`
  - `fee_plan_items`
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_legacy_year_balances`
  - `students`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `exportStudentInstallmentBalanceCsv()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **7**
    - [`student_management/fee_reports.php:211`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L211) (`static`): `$installment_balance_report = FeeService::getStudentInstallmentBalanceReport(`
    - [`tests/test_fee_reports_legacy_parity.php:497`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L497) (`static`): `$installmentsT1 = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id);`
    - [`tests/test_fee_reports_legacy_parity.php:509`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L509) (`static`): `$yearTwo = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id, [&#039;academic_year&#039; =&gt; &#039;2&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:514`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L514) (`static`): `$partialOnly = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id, [&#039;balance_status&#039; =&gt; &#039;partial&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:516`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L516) (`static`): `$wrongShift = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id, [&#039;shift&#039; =&gt; &#039;Evening&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:519`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L519) (`static`): `$installmentsT2 = FeeService::getStudentInstallmentBalanceReport($conn, $t2Id, $s2Id);`
    - [`tests/test_fee_reports_legacy_parity.php:532`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L532) (`static`): `$splitRows = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id, [&#039;installment_no&#039; =&gt; &#039;1&#039;]);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:3765`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L3765) (`internal_static`): `$report = self::getStudentInstallmentBalanceReport($conn, $institutionId, $sessionId, $filters, $instTz);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_reports_legacy_parity.php:497
    - tests/test_fee_reports_legacy_parity.php:509
    - tests/test_fee_reports_legacy_parity.php:514
    - tests/test_fee_reports_legacy_parity.php:516
    - tests/test_fee_reports_legacy_parity.php:519
    - tests/test_fee_reports_legacy_parity.php:532

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 49. `exportStudentInstallmentBalanceCsv`

- **1. Exact Method Name**: `exportStudentInstallmentBalanceCsv`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function exportStudentInstallmentBalanceCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): void  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function exportStudentInstallmentBalanceCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): void  ```
  *(Has declared return type: Yes (`void`))*
- **5. Code Location**: Lines `3763` to `3805` (43 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `delegated`
  - *Transitive Table Dependencies (Source Verified)*: students, classes, fee_invoices, fee_invoice_items, fee_payments- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getStudentInstallmentBalanceReport()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fee_reports.php:132`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L132) (`static`): `FeeService::exportStudentInstallmentBalanceCsv(`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 50. `getOtherFeeReport`

- **1. Exact Method Name**: `getOtherFeeReport`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getOtherFeeReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getOtherFeeReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `3810` to `3985` (176 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `students`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `classifyFeeCategory()`  - *Called by*: `exportOtherFeeCsv()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **6**
    - [`student_management/fee_reports.php:231`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L231) (`static`): `$other_fee_report = FeeService::getOtherFeeReport(`
    - [`tests/test_fee_reports_legacy_parity.php:617`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L617) (`static`): `$otherFees = FeeService::getOtherFeeReport($conn, $t1Id, $s1Id, [`
    - [`tests/test_fee_reports_legacy_parity.php:629`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L629) (`static`): `$boardOnly = FeeService::getOtherFeeReport($conn, $t1Id, $s1Id, [&#039;start_date&#039; =&gt; &#039;2026-09-01&#039;, &#039;end_date&#039; =&gt; &#039;2026-09-30&#039;, &#039;category&#039; =&gt; &#039;sbte_board&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:631`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L631) (`static`): `$tenant2OtherFees = FeeService::getOtherFeeReport($conn, $t2Id, $s2Id, [&#039;start_date&#039; =&gt; &#039;2026-09-01&#039;, &#039;end_date&#039; =&gt; &#039;2026-09-30&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:864`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L864) (`static`): `$otherYr1 = FeeService::getOtherFeeReport($conn, $t1Id, $s1Id, [&#039;start_date&#039; =&gt; $today, &#039;end_date&#039; =&gt; $today, &#039;academic_year&#039; =&gt; &#039;1&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:869`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L869) (`static`): `$otherYr2 = FeeService::getOtherFeeReport($conn, $t1Id, $s1Id, [&#039;start_date&#039; =&gt; $today, &#039;end_date&#039; =&gt; $today, &#039;academic_year&#039; =&gt; &#039;2&#039;]);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:3989`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L3989) (`internal_static`): `$report = self::getOtherFeeReport($conn, $institutionId, $sessionId, $filters, $instTz);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_reports_legacy_parity.php:617
    - tests/test_fee_reports_legacy_parity.php:629
    - tests/test_fee_reports_legacy_parity.php:631
    - tests/test_fee_reports_legacy_parity.php:864
    - tests/test_fee_reports_legacy_parity.php:869

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 51. `exportOtherFeeCsv`

- **1. Exact Method Name**: `exportOtherFeeCsv`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function exportOtherFeeCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): void  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function exportOtherFeeCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): void  ```
  *(Has declared return type: Yes (`void`))*
- **5. Code Location**: Lines `3987` to `4014` (28 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `delegated`
  - *Transitive Table Dependencies (Source Verified)*: fee_invoices, fee_invoice_items, students, classes, sections- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getCategoryLabel()`, `getOtherFeeReport()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fee_reports.php:152`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L152) (`static`): `FeeService::exportOtherFeeCsv(`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 52. `getDailyCashCollectionReport`

- **1. Exact Method Name**: `getDailyCashCollectionReport`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getDailyCashCollectionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getDailyCashCollectionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `4032` to `4326` (295 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_payments`
  - `students`
  - `institutions`
  - `users`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `formatChallanSerial()`  - *Called by*: `exportDailyCashCollectionCsv()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **11**
    - [`student_management/fee_reports.php:195`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L195) (`static`): `$daily_cash_report = FeeService::getDailyCashCollectionReport($conn, (int)$institution_id, $active_session_id ? (int)$active_session_id : null, $daily_filters, $institution[&#039;timezone&#039;] ?? &#039;Asia/Karachi&#039;);`
    - [`student_management/print_fee_report.php:79`](file:///c:/xampp/htdocs/scholaraims/student_management/print_fee_report.php#L79) (`static`): `$reportData = FeeService::getDailyCashCollectionReport($conn, $institution_id, $active_session_id ? (int)$active_session_id : null, $filters, $inst_tz);`
    - [`tests/test_fee_reports_legacy_parity.php:296`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L296) (`static`): `$dailyT1 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, [&#039;date&#039; =&gt; $today]);`
    - [`tests/test_fee_reports_legacy_parity.php:312`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L312) (`static`): `$dailyCashOnly = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, [&#039;date&#039; =&gt; $today, &#039;payment_method&#039; =&gt; &#039;cash&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:317`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L317) (`static`): `$dailyT2 = FeeService::getDailyCashCollectionReport($conn, $t2Id, $s2Id, [&#039;date&#039; =&gt; $today]);`
    - [`tests/test_fee_reports_legacy_parity.php:809`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L809) (`static`): `$dailyTech1 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, [&#039;date&#039; =&gt; $today, &#039;technology_id&#039; =&gt; $tech1Id]);`
    - [`tests/test_fee_reports_legacy_parity.php:817`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L817) (`static`): `$dailyEvening = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, [&#039;date&#039; =&gt; $today, &#039;shift&#039; =&gt; &#039;Evening&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:823`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L823) (`static`): `$dailyYear1 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, [&#039;date&#039; =&gt; $today, &#039;academic_year&#039; =&gt; &#039;1&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:827`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L827) (`static`): `$dailyYear2 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, [&#039;date&#039; =&gt; $today, &#039;academic_year&#039; =&gt; &#039;2&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:831`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L831) (`static`): `$dailyYear3 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, [&#039;date&#039; =&gt; $today, &#039;academic_year&#039; =&gt; &#039;3&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:836`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L836) (`static`): `$dailyAll = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, [&#039;date&#039; =&gt; $today]);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:4332`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L4332) (`internal_static`): `$report = self::getDailyCashCollectionReport($conn, $institutionId, $sessionId, $filters, $instTz);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_reports_legacy_parity.php:296
    - tests/test_fee_reports_legacy_parity.php:312
    - tests/test_fee_reports_legacy_parity.php:317
    - tests/test_fee_reports_legacy_parity.php:809
    - tests/test_fee_reports_legacy_parity.php:817
    - tests/test_fee_reports_legacy_parity.php:823
    - tests/test_fee_reports_legacy_parity.php:827
    - tests/test_fee_reports_legacy_parity.php:831
    - tests/test_fee_reports_legacy_parity.php:836

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 53. `exportDailyCashCollectionCsv`

- **1. Exact Method Name**: `exportDailyCashCollectionCsv`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function exportDailyCashCollectionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = ''): void  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function exportDailyCashCollectionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = ''): void  ```
  *(Has declared return type: Yes (`void`))*
- **5. Code Location**: Lines `4331` to `4393` (63 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `delegated`
  - *Transitive Table Dependencies (Source Verified)*: fee_payments, fee_invoices, students, classes, sections, users- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `institutions`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getDailyCashCollectionReport()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fee_reports.php:116`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L116) (`static`): `FeeService::exportDailyCashCollectionCsv($conn, (int)$institution_id, $active_session_id ? (int)$active_session_id : null, $daily_filters, $institution[&#039;timezone&#039;] ?? &#039;Asia/Karachi&#039;, $institution[&#039;institution_name&#039;] ?? &#039;&#039;);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 54. `getConcessionReport`

- **1. Exact Method Name**: `getConcessionReport`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getConcessionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getConcessionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `4415` to `4884` (470 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_concession_policies`
  - `fee_legacy_year_balances`
  - `students`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `exportConcessionCsv()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **9**
    - [`student_management/fee_reports.php:242`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L242) (`static`): `$concession_report = FeeService::getConcessionReport(`
    - [`tests/test_fee_reports_legacy_parity.php:1139`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1139) (`static`): `$cReportT1 = FeeService::getConcessionReport($conn, $t1Id, $s1Id);`
    - [`tests/test_fee_reports_legacy_parity.php:1169`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1169) (`static`): `$cFullOnly = FeeService::getConcessionReport($conn, $t1Id, $s1Id, [&#039;concession_category&#039; =&gt; &#039;full&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:1172`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1172) (`static`): `$cFullLimited = FeeService::getConcessionReport($conn, $t1Id, $s1Id, [&#039;concession_category&#039; =&gt; &#039;full&#039;, &#039;limit&#039; =&gt; 1]);`
    - [`tests/test_fee_reports_legacy_parity.php:1175`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1175) (`static`): `$cYr2Only = FeeService::getConcessionReport($conn, $t1Id, $s1Id, [&#039;academic_year&#039; =&gt; &#039;2&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:1178`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1178) (`static`): `$cTech2Only = FeeService::getConcessionReport($conn, $t1Id, $s1Id, [&#039;technology_id&#039; =&gt; $tech2Id]);`
    - [`tests/test_fee_reports_legacy_parity.php:1181`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1181) (`static`): `$cEveOnly = FeeService::getConcessionReport($conn, $t1Id, $s1Id, [&#039;shift&#039; =&gt; &#039;Evening&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:1184`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1184) (`static`): `$cSearchSibling = FeeService::getConcessionReport($conn, $t1Id, $s1Id, [&#039;search&#039; =&gt; &#039;Sibling&#039;]);`
    - [`tests/test_fee_reports_legacy_parity.php:1188`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L1188) (`static`): `$cReportT2 = FeeService::getConcessionReport($conn, $t2Id, $s2Id);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:4892`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L4892) (`internal_static`): `$report = self::getConcessionReport($conn, $institutionId, $sessionId, $filters, $instTz);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_reports_legacy_parity.php:1139
    - tests/test_fee_reports_legacy_parity.php:1169
    - tests/test_fee_reports_legacy_parity.php:1172
    - tests/test_fee_reports_legacy_parity.php:1175
    - tests/test_fee_reports_legacy_parity.php:1178
    - tests/test_fee_reports_legacy_parity.php:1181
    - tests/test_fee_reports_legacy_parity.php:1184
    - tests/test_fee_reports_legacy_parity.php:1188

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 55. `exportConcessionCsv`

- **1. Exact Method Name**: `exportConcessionCsv`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function exportConcessionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = 'Institution'): void  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function exportConcessionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = 'Institution'): void  ```
  *(Has declared return type: Yes (`void`))*
- **5. Code Location**: Lines `4890` to `5003` (114 lines)
- **6. Proposed Destination Domain**: `FeeReportService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `delegated`
  - *Transitive Table Dependencies (Source Verified)*: students, classes, sections, fee_plans, concession_policies, fee_invoices, fee_invoice_items- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getConcessionReport()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fee_reports.php:163`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_reports.php#L163) (`static`): `FeeService::exportConcessionCsv(`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 56. `getPrintChallanData`

- **1. Exact Method Name**: `getPrintChallanData`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getPrintChallanData(string $token, ?int $studentId, bool $isStudentRole, array $institution = []): ?array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getPrintChallanData(string $token, ?int $studentId, bool $isStudentRole, array $institution = []): ?array  ```
  *(Has declared return type: Yes (`?array`))*
- **5. Code Location**: Lines `5008` to `5137` (130 lines)
- **6. Proposed Destination Domain**: `FeePrintService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `students`
  - `institutions`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `formatChallanSerial()`, `parseChallanCopies()`, `numberToWords()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **7**
    - [`student_management/print_challan.php:61`](file:///c:/xampp/htdocs/scholaraims/student_management/print_challan.php#L61) (`instance`): `$challanData = $feeService-&gt;getPrintChallanData($token, $student_id, $isStudentRole, $institution);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:321`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L321) (`instance`): `$tenantBPrint = $feeServiceB-&gt;getPrintChallanData($tenantBToken, $studentB1, true, [&#039;id&#039; =&gt; $tenantB]);`
    - [`tests/test_portals_and_printables_hardening.php:254`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L254) (`instance`): `$challanA = $feeServiceA-&gt;getPrintChallanData($tokenA, $studentA, true, [&#039;id&#039; =&gt; $tenantA]);`
    - [`tests/test_portals_and_printables_hardening.php:261`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L261) (`instance`): `$ownChallanB = $feeServiceB-&gt;getPrintChallanData($tokenB, $studentB, true, [&#039;id&#039; =&gt; $tenantB]);`
    - [`tests/test_portals_and_printables_hardening.php:268`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L268) (`instance`): `$crossChallan1 = $feeServiceB-&gt;getPrintChallanData($tokenA, $studentB, true, [&#039;id&#039; =&gt; $tenantB]);`
    - [`tests/test_portals_and_printables_hardening.php:272`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L272) (`instance`): `$crossChallan2 = $feeServiceA-&gt;getPrintChallanData($tokenB, $studentA, true, [&#039;id&#039; =&gt; $tenantA]);`
    - [`tests/test_portals_and_printables_hardening.php:276`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L276) (`instance`): `$crossChallan3 = $feeServiceB-&gt;getPrintChallanData($tokenA, $studentA, true, [&#039;id&#039; =&gt; $tenantB]);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:321
    - tests/test_portals_and_printables_hardening.php:254
    - tests/test_portals_and_printables_hardening.php:261
    - tests/test_portals_and_printables_hardening.php:268
    - tests/test_portals_and_printables_hardening.php:272
    - tests/test_portals_and_printables_hardening.php:276

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 57. `parseChallanCopies`

- **1. Exact Method Name**: `parseChallanCopies`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function parseChallanCopies(?string $raw): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function parseChallanCopies(?string $raw): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `5142` to `5148` (7 lines)
- **6. Proposed Destination Domain**: `FeePrintService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `getPrintChallanData()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`student_management/print_bulk_challans.php:51`](file:///c:/xampp/htdocs/scholaraims/student_management/print_bulk_challans.php#L51) (`static`): `$copies = FeeService::parseChallanCopies($invoices[0][&#039;challan_copy_labels&#039;] ?? null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:509`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L509) (`static`): `fin_test_assert(FeeService::parseChallanCopies(&quot;Bank Copy\nCampus Copy&quot;) === [&#039;Bank Copy&#039;, &#039;Campus Copy&#039;], &quot;Challan copy parser did not parse configured copy labels.&quot;);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:5113`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5113) (`internal_static`): `$copies = self::parseChallanCopies($data[&#039;challan_copy_labels&#039;] ?? &#039;&#039;);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:509

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 58. `numberToWords`

- **1. Exact Method Name**: `numberToWords`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function numberToWords(float $number, string $currencyName = 'PKR'): string  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function numberToWords(float $number, string $currencyName = 'PKR'): string  ```
  *(Has declared return type: Yes (`string`))*
- **5. Code Location**: Lines `5153` to `5182` (30 lines)
- **6. Proposed Destination Domain**: `FeePrintService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `convertSubNumberToWords()`  - *Called by*: `getPrintChallanData()`, `getBulkVoucherData()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`includes/StaffService.php:907`](file:///c:/xampp/htdocs/scholaraims/includes/StaffService.php#L907) (`static`): `$pay[&#039;net_salary_in_words&#039;] = FeeService::numberToWords((float)($pay[&#039;net_salary&#039;] ?? 0), &#039;Rupees&#039;);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:511`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L511) (`static`): `fin_test_assert(FeeService::numberToWords(100.25) === &#039;PKR One Hundred and Twenty-Five Paisa Only&#039;, &quot;Amount words did not include paisa for decimal values.&quot;);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:512`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L512) (`static`): `fin_test_assert(FeeService::numberToWords(100.00) === &#039;PKR One Hundred Only&#039;, &quot;Whole amount wording changed unexpectedly.&quot;);`
  - *Internal Executable Call Sites*: **2**
    - [`includes/FeeService.php:5112`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5112) (`internal_static`): `$amount_in_words = self::numberToWords((float)$data[&#039;total_amount&#039;], $currency_name);`
    - [`includes/FeeService.php:6979`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L6979) (`internal_static`): `$data[&#039;amount_in_words&#039;] = self::numberToWords($data[&#039;total_amount&#039;]);`
- **14. Reference-Only Mentions (Non-Executable)**: **1**
  - [`registration-portal/print_challan.php:85`](file:///c:/xampp/htdocs/scholaraims/registration-portal/print_challan.php#L85) (`string_literal`): `if (!function_exists(&#039;numberToWords&#039;)) {`
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:511
    - tests/test_finance_reconciliation_and_lifecycle.php:512

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 59. `convertSubNumberToWords`

- **1. Exact Method Name**: `convertSubNumberToWords`
- **2. Visibility & Modifiers**: `private static`
- **3. Exact Source Signature**:
  ```php
  private static function convertSubNumberToWords(int $number, array $dictionary): string  ```
- **4. Reflection Normalized Signature**:
  ```php
  private static function convertSubNumberToWords(int $number, array $dictionary): string  ```
  *(Has declared return type: Yes (`string`))*
- **5. Code Location**: Lines `5184` to `5216` (33 lines)
- **6. Proposed Destination Domain**: `FeePrintService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `numberToWords()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **5**
    - [`includes/FeeService.php:5172`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5172) (`internal_static`): `$words = $integerPart &gt; 0 ? self::convertSubNumberToWords($integerPart, $dictionary) : &#039;&#039;;`
    - [`includes/FeeService.php:5174`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5174) (`internal_static`): `$paisaWords = self::convertSubNumberToWords($fractionalPart, $dictionary);`
    - [`includes/FeeService.php:5203`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5203) (`internal_static`): `if ($remainder) $str .= $conjunction . self::convertSubNumberToWords($remainder, $dictionary);`
    - [`includes/FeeService.php:5211`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5211) (`internal_static`): `$str = self::convertSubNumberToWords($numBaseUnits, $dictionary) . &#039; &#039; . $unitName;`
    - [`includes/FeeService.php:5213`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L5213) (`internal_static`): `$str .= ($remainder &lt; 100 ? $conjunction : $separator) . self::convertSubNumberToWords($remainder, $dictionary);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Not Required (Private internal helper)
---
### 60. `getInvoicesOverview`

- **1. Exact Method Name**: `getInvoicesOverview`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getInvoicesOverview(array $filters = [], int $page = 1, int $limit = 25): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getInvoicesOverview(array $filters = [], int $page = 1, int $limit = 25): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `5222` to `5415` (194 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_structures`
  - `fee_plans`
  - `fee_invoices`
  - `students`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`student_management/fee_invoices.php:78`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_invoices.php#L78) (`instance`): `$overview = $feeService-&gt;getInvoicesOverview($_GET, $page, $limit);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:583`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L583) (`instance`): `$bInvOverview = $feeServiceB-&gt;getInvoicesOverview([&#039;view_id&#039; =&gt; $inv1Id]);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:583

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 61. `getBulkStudentCount`

- **1. Exact Method Name**: `getBulkStudentCount`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getBulkStudentCount(string $targetClass, ?int $deptId, ?int $techId): int  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getBulkStudentCount(string $targetClass, ?int $deptId, ?int $techId): int  ```
  *(Has declared return type: Yes (`int`))*
- **5. Code Location**: Lines `5417` to `5448` (32 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `students`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:257`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L257) (`instance`): `$count = $feeService-&gt;getBulkStudentCount($_POST[&#039;target_class&#039;] ?? &#039;All&#039;, $dept_id, $tech_id);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 62. `getFeePlanDetails`

- **1. Exact Method Name**: `getFeePlanDetails`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getFeePlanDetails(int $planId): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getFeePlanDetails(int $planId): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `5450` to `5470` (21 lines)
- **6. Proposed Destination Domain**: `FeePlanService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_plans`
  - `fee_plan_items`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:263`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L263) (`instance`): `$response = $feeService-&gt;getFeePlanDetails(intval($_POST[&#039;plan_id&#039;] ?? 0));`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 63. `bulkGenerateInvoices`

- **1. Exact Method Name**: `bulkGenerateInvoices`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function bulkGenerateInvoices(string $billingMode, ?int $feePlanId, ?int $structureId, float $customAmount, string $targetClass, ?int $deptId, ?int $techId, string $dueDate, int $userId, string $userEmail, array $institution, ?array $smsSettings): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function bulkGenerateInvoices(string $billingMode, ?int $feePlanId, ?int $structureId, float $customAmount, string $targetClass, ?int $deptId, ?int $techId, string $dueDate, int $userId, string $userEmail, array $institution, ?array $smsSettings): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `5472` to `5803` (332 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Critical**
  - *Risk Rationale*: Atomic financial record generation; integer-cent split distribution; concession policy auto-application; multi-table transactions.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_structures`
  - `fee_plans`
  - `fee_plan_items`
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_heads`
  - `students`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `classifyFeeCategory()`, `getNextChallanSequenceNo()`, `getActiveConcessionPolicyForPlan()`, `calculateConcessionAmount()`, `allocateInvoiceDiscountToItems()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **4**
    - [`student_management/fees.php:270`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L270) (`instance`): `$response = $feeService-&gt;bulkGenerateInvoices(`
    - [`tests/test_fee_heads_report.php:407`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_heads_report.php#L407) (`instance`): `$bulkResult = $feeService1-&gt;bulkGenerateInvoices(&#039;plan&#039;, $testPlanId, null, 0, &#039;DAE Electrical 2nd Year&#039;, null, null, $bulkFuture, 1, $adminEmail, [&#039;institution_name&#039; =&gt; &#039;Tenant 1&#039;], null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:286`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L286) (`instance`): `$bulkRes = $feeServiceA-&gt;bulkGenerateInvoices(`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:868`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L868) (`instance`): `$policyBulkRes = $feeServiceA-&gt;bulkGenerateInvoices(&#039;plan&#039;, $policyPlanId, null, 0.00, &#039;Grade 10&#039;, null, null, $policyBulkDate, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA], null);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_heads_report.php:407
    - tests/test_finance_reconciliation_and_lifecycle.php:286
    - tests/test_finance_reconciliation_and_lifecycle.php:868

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 64. `deleteInvoice`

- **1. Exact Method Name**: `deleteInvoice`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function deleteInvoice(int $id, int $userId, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function deleteInvoice(int $id, int $userId, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `5805` to `5856` (52 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_payments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`student_management/fees.php:287`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L287) (`instance`): `$response = $feeService-&gt;deleteInvoice(intval($_POST[&#039;id&#039;] ?? 0), $userId, $userEmail);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:490`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L490) (`instance`): `$deleteVoidedHistory = $feeServiceA-&gt;deleteInvoice($inv1Id, $adminUserA, $uEmailA);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:599`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L599) (`instance`): `$crossDel = $feeServiceB-&gt;deleteInvoice($inv1Id, $adminUserB, $uEmailB);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:490
    - tests/test_finance_reconciliation_and_lifecycle.php:599

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 65. `bulkDeleteInvoices`

- **1. Exact Method Name**: `bulkDeleteInvoices`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function bulkDeleteInvoices(array $ids, int $userId, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function bulkDeleteInvoices(array $ids, int $userId, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `5858` to `5910` (53 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `fee_payments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`student_management/fees.php:291`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L291) (`instance`): `$response = $feeService-&gt;bulkDeleteInvoices($_POST[&#039;ids&#039;] ?? [], $userId, $userEmail);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:531`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L531) (`instance`): `$bulkDeleteWithHistory = $feeServiceA-&gt;bulkDeleteInvoices([$inv1Id], $adminUserA, $uEmailA);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:531

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 66. `bulkMarkPaid`

- **1. Exact Method Name**: `bulkMarkPaid`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function bulkMarkPaid(array $ids, int $userId, string $userEmail, array $institution): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function bulkMarkPaid(array $ids, int $userId, string $userEmail, array $institution): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `5912` to `5978` (67 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Critical**
  - *Risk Rationale*: Direct financial money mutator; item-level waterfall allocation across fee_invoice_items; atomic Daybook CRV/BRV auto-posting; strict rollback guards.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_payments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`student_management/fees.php:295`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L295) (`instance`): `$response = $feeService-&gt;bulkMarkPaid($_POST[&#039;ids&#039;] ?? [], $userId, $userEmail, $institution);`
    - [`tests/test_automated_accounting_hooks.php:336`](file:///c:/xampp/htdocs/scholaraims/tests/test_automated_accounting_hooks.php#L336) (`instance`): `$bulkPayRes = $feeServiceA-&gt;bulkMarkPaid([$bulkInvIdA], 1, &#039;admin@example.invalid&#039;, $institutionAData);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:528`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L528) (`instance`): `$bulkMarkRes = $feeServiceA-&gt;bulkMarkPaid($unpaidList, $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **1**
  - [`tests/test_finance_reconciliation_and_lifecycle.php:534`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L534) (`comment`): `// Check fee_payments created by bulkMarkPaid`
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_automated_accounting_hooks.php:336
    - tests/test_finance_reconciliation_and_lifecycle.php:528

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 67. `bulkGetTokens`

- **1. Exact Method Name**: `bulkGetTokens`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function bulkGetTokens(array $ids): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function bulkGetTokens(array $ids): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `5980` to `6001` (22 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:299`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L299) (`instance`): `$response = $feeService-&gt;bulkGetTokens($_POST[&#039;ids&#039;] ?? []);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 68. `resendInvoiceEmail`

- **1. Exact Method Name**: `resendInvoiceEmail`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function resendInvoiceEmail(int $id, array $institution): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function resendInvoiceEmail(int $id, array $institution): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6003` to `6034` (32 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `students`
  - `users`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:303`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L303) (`instance`): `$response = $feeService-&gt;resendInvoiceEmail(intval($_POST[&#039;id&#039;] ?? 0), $institution);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 69. `resendInvoiceSMS`

- **1. Exact Method Name**: `resendInvoiceSMS`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function resendInvoiceSMS(int $id, array $institution, ?array $smsSettings): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function resendInvoiceSMS(int $id, array $institution, ?array $smsSettings): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6036` to `6096` (61 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `students`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `normalizePhone()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **5**
    - [`student_management/fees.php:307`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L307) (`instance`): `$response = $feeService-&gt;resendInvoiceSMS(intval($_POST[&#039;id&#039;] ?? 0), $institution, $sms_settings);`
    - [`tests/test_fee_sms_queueing.php:96`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L96) (`instance`): `$resOptOut = $feeService-&gt;resendInvoiceSMS($validInvoiceId, [&#039;institution_name&#039; =&gt; &#039;DEV_TEST_Inst&#039;], $disabledFeeSettings);`
    - [`tests/test_fee_sms_queueing.php:106`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L106) (`instance`): `$resGlobal = $feeService-&gt;resendInvoiceSMS($validInvoiceId, [&#039;institution_name&#039; =&gt; &#039;DEV_TEST_Inst&#039;], $disabledGlobalSettings);`
    - [`tests/test_fee_sms_queueing.php:116`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L116) (`instance`): `$resInvalidPhone = $feeService-&gt;resendInvoiceSMS($invalidInvoiceId, [&#039;institution_name&#039; =&gt; &#039;DEV_TEST_Inst&#039;], $enabledSettings);`
    - [`tests/test_fee_sms_queueing.php:121`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L121) (`instance`): `$resSuccess = $feeService-&gt;resendInvoiceSMS($validInvoiceId, [&#039;institution_name&#039; =&gt; &#039;DEV_TEST_Inst&#039;], $enabledSettings);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_sms_queueing.php:96
    - tests/test_fee_sms_queueing.php:106
    - tests/test_fee_sms_queueing.php:116
    - tests/test_fee_sms_queueing.php:121

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 70. `normalizePhone`

- **1. Exact Method Name**: `normalizePhone`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function normalizePhone(string $phone): string  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function normalizePhone(string $phone): string  ```
  *(Has declared return type: Yes (`string`))*
- **5. Code Location**: Lines `6098` to `6116` (19 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `resendInvoiceSMS()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **7**
    - [`tests/test_fee_sms_queueing.php:47`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L47) (`instance`): `test_assert($feeService-&gt;normalizePhone(&#039;+abc&#039;) === &#039;&#039;, &quot;normalizePhone(&#039;+abc&#039;) returns empty string&quot;);`
    - [`tests/test_fee_sms_queueing.php:48`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L48) (`instance`): `test_assert($feeService-&gt;normalizePhone(&#039;abc&#039;) === &#039;&#039;, &quot;normalizePhone(&#039;abc&#039;) returns empty string&quot;);`
    - [`tests/test_fee_sms_queueing.php:49`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L49) (`instance`): `test_assert($feeService-&gt;normalizePhone(&#039;+&#039;) === &#039;&#039;, &quot;normalizePhone(&#039;+&#039;) returns empty string&quot;);`
    - [`tests/test_fee_sms_queueing.php:50`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L50) (`instance`): `test_assert($feeService-&gt;normalizePhone(&#039;123&#039;) === &#039;&#039;, &quot;normalizePhone(&#039;123&#039;) with &lt; 7 digits returns empty string&quot;);`
    - [`tests/test_fee_sms_queueing.php:51`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L51) (`instance`): `test_assert($feeService-&gt;normalizePhone(&#039;03162439395&#039;) === &#039;+923162439395&#039;, &quot;normalizePhone(&#039;03162439395&#039;) converts to &#039;+923162439395&#039;&quot;);`
    - [`tests/test_fee_sms_queueing.php:52`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L52) (`instance`): `test_assert($feeService-&gt;normalizePhone(&#039;316 2439395&#039;) === &#039;+923162439395&#039;, &quot;normalizePhone(&#039;316 2439395&#039;) converts to &#039;+923162439395&#039;&quot;);`
    - [`tests/test_fee_sms_queueing.php:53`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_sms_queueing.php#L53) (`instance`): `test_assert($feeService-&gt;normalizePhone(&#039;+18596817023&#039;) === &#039;+18596817023&#039;, &quot;normalizePhone(&#039;+18596817023&#039;) preserves international E.164&quot;);`
  - *Internal Executable Call Sites*: **1**
    - [`includes/FeeService.php:6051`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L6051) (`internal_instance`): `$target_contact = $this-&gt;normalizePhone((string)$raw_phone);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_fee_sms_queueing.php:47
    - tests/test_fee_sms_queueing.php:48
    - tests/test_fee_sms_queueing.php:49
    - tests/test_fee_sms_queueing.php:50
    - tests/test_fee_sms_queueing.php:51
    - tests/test_fee_sms_queueing.php:52
    - tests/test_fee_sms_queueing.php:53

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 71. `applyDiscount`

- **1. Exact Method Name**: `applyDiscount`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function applyDiscount(int $id, float $amount, string $reason, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function applyDiscount(int $id, float $amount, string $reason, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6118` to `6154` (37 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_invoices`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `allocateInvoiceDiscountToItems()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`student_management/fees.php:311`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L311) (`instance`): `$response = $feeService-&gt;applyDiscount(`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:330`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L330) (`instance`): `$discRes = $feeServiceA-&gt;applyDiscount($inv1Id, 50.00, &#039;Sibling Concession&#039;, $uEmailA);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:595`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L595) (`instance`): `$crossDisc = $feeServiceB-&gt;applyDiscount($inv1Id, 10.00, &#039;Test&#039;, $uEmailB);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:330
    - tests/test_finance_reconciliation_and_lifecycle.php:595

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 72. `splitMoney`

- **1. Exact Method Name**: `splitMoney`
- **2. Visibility & Modifiers**: `private static`
- **3. Exact Source Signature**:
  ```php
  private static function splitMoney(float $amount, int $parts): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  private static function splitMoney(float $amount, int $parts): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6156` to `6163` (8 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `not_applicable`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `splitInvoice()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **0**
  - *Internal Executable Call Sites*: **2**
    - [`includes/FeeService.php:6224`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L6224) (`internal_static`): `$amountParts = self::splitMoney((float)$sourceItem[&#039;amount&#039;], $parts);`
    - [`includes/FeeService.php:6225`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L6225) (`internal_static`): `$discountParts = self::splitMoney((float)$sourceItem[&#039;discount_amount&#039;], $parts);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Indirect integration execution**
  - *Evidence*:
    - Executed internally during integration tests (e.g. getDashboardData, createInvoice, numberToWords)

- **16. Compatibility Wrapper Requirement**: Not Required (Private internal helper)
---
### 73. `splitInvoice`

- **1. Exact Method Name**: `splitInvoice`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function splitInvoice(int $id, int $parts, array $dueDates, string $userEmail): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function splitInvoice(int $id, int $parts, array $dueDates, string $userEmail): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6165` to `6313` (149 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Critical**
  - *Risk Rationale*: Atomic financial record generation; integer-cent split distribution; concession policy auto-application; multi-table transactions.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_plan_items`
  - `fee_invoices`
  - `fee_invoice_items`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `classifyFeeCategory()`, `getNextChallanSequenceNo()`, `splitMoney()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`student_management/fees.php:320`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L320) (`instance`): `$response = $feeService-&gt;splitInvoice(`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:353`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L353) (`instance`): `$invalidSplit = $feeServiceA-&gt;splitInvoice($inv2Id, 3, [$normalDueDate, &#039;not-a-date&#039;], $uEmailA);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:356`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L356) (`instance`): `$splitRes = $feeServiceA-&gt;splitInvoice($inv2Id, 2, [$normalDueDate, date(&#039;Y-m-d&#039;, strtotime(&#039;+20 days&#039;))], $uEmailA);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **1**
  - [`tests/test_fee_reports_legacy_parity.php:525`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_reports_legacy_parity.php#L525) (`comment`): `// splitInvoice() retains the original item rows; split-title detection must use the invoice header to avoid overstating that part.`
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:353
    - tests/test_finance_reconciliation_and_lifecycle.php:356

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 74. `scanLateFees`

- **1. Exact Method Name**: `scanLateFees`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function scanLateFees(): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function scanLateFees(): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6315` to `6344` (30 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`student_management/fees.php:329`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L329) (`instance`): `$response = $feeService-&gt;scanLateFees();`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:396`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L396) (`instance`): `$scanRes = $feeServiceA-&gt;scanLateFees();`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:396

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 75. `applyLateFees`

- **1. Exact Method Name**: `applyLateFees`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function applyLateFees(int $userId, string $userEmail, ?array $smsSettings): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function applyLateFees(int $userId, string $userEmail, ?array $smsSettings): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6346` to `6401` (56 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Critical**
  - *Risk Rationale*: Atomic financial record generation; integer-cent split distribution; concession policy auto-application; multi-table transactions.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_invoices`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`student_management/fees.php:333`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L333) (`instance`): `$response = $feeService-&gt;applyLateFees($userId, $userEmail, $sms_settings);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:400`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L400) (`instance`): `$applyRes = $feeServiceA-&gt;applyLateFees($adminUserA, $uEmailA, null);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:420`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L420) (`instance`): `$applyPctRes = $feeServiceA-&gt;applyLateFees($adminUserA, $uEmailA, null);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:400
    - tests/test_finance_reconciliation_and_lifecycle.php:420

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 76. `exportInvoicesCsv`

- **1. Exact Method Name**: `exportInvoicesCsv`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function exportInvoicesCsv(array $filters): void  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function exportInvoicesCsv(array $filters): void  ```
  *(Has declared return type: Yes (`void`))*
- **5. Code Location**: Lines `6403` to `6513` (111 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `students`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/fees.php:337`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L337) (`instance`): `$feeService-&gt;exportInvoicesCsv($_POST);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Browser route coverage**
  - *Evidence*:
    - Tested via Playwright E2E browser specs routing through fees.php & fee_invoices.php

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 77. `getInvoicesForExport`

- **1. Exact Method Name**: `getInvoicesForExport`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getInvoicesForExport(array $filters, int $limit = 2000): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getInvoicesForExport(array $filters, int $limit = 2000): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6518` to `6598` (81 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `students`
  - `departments`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **4**
    - [`includes/PreviewService.php:92`](file:///c:/xampp/htdocs/scholaraims/includes/PreviewService.php#L92) (`instance`): `$invoices = $feeService-&gt;getInvoicesForExport($params, 2000);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:503`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L503) (`instance`): `$allExportRows = $feeServiceA-&gt;getInvoicesForExport([&#039;f_status&#039; =&gt; &#039;all&#039;], 2000);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:504`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L504) (`instance`): `$invalidStatusExportRows = $feeServiceA-&gt;getInvoicesForExport([&#039;f_status&#039; =&gt; &#039;not-a-status&#039;], 2000);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:505`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L505) (`instance`): `$installmentExportRows = $feeServiceA-&gt;getInvoicesForExport([&#039;f_status&#039; =&gt; &#039;installments&#039;], 2000);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:503
    - tests/test_finance_reconciliation_and_lifecycle.php:504
    - tests/test_finance_reconciliation_and_lifecycle.php:505

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 78. `getStaffBaseSalary`

- **1. Exact Method Name**: `getStaffBaseSalary`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getStaffBaseSalary(int $userId): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getStaffBaseSalary(int $userId): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6603` to `6610` (8 lines)
- **6. Proposed Destination Domain**: `FeeService (Retained Legacy Payroll)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `users`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)  - *Note on Implementation*: Direct tenant-scoped base-salary lookup on `users` inside `FeeService`. Does **not** invoke `PayrollService`. Conservatively retained in `FeeService`.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`tests/test_staff_payroll_and_messaging_hardening.php:96`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L96) (`instance`): `$salA1 = $feeServiceA-&gt;getStaffBaseSalary($staffA1);`
    - [`tests/test_staff_payroll_and_messaging_hardening.php:101`](file:///c:/xampp/htdocs/scholaraims/tests/test_staff_payroll_and_messaging_hardening.php#L101) (`instance`): `$foreignSal = $feeServiceA-&gt;getStaffBaseSalary($staffB1);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_staff_payroll_and_messaging_hardening.php:96
    - tests/test_staff_payroll_and_messaging_hardening.php:101

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 79. `getFinanceSettings`

- **1. Exact Method Name**: `getFinanceSettings`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getFinanceSettings(): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getFinanceSettings(): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6615` to `6626` (12 lines)
- **6. Proposed Destination Domain**: `FeeSettingsService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **5**
    - [`student_management/fees.php:34`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L34) (`instance`): `$sms_settings = $feeService-&gt;getFinanceSettings();`
    - [`student_management/fee_invoices.php:48`](file:///c:/xampp/htdocs/scholaraims/student_management/fee_invoices.php#L48) (`instance`): `$sms_settings = $feeService-&gt;getFinanceSettings();`
    - [`student_management/finance_settings.php:255`](file:///c:/xampp/htdocs/scholaraims/student_management/finance_settings.php#L255) (`instance`): `$sms_settings     = $feeService-&gt;getFinanceSettings();`
    - [`tests/test_finance_settings_consolidation.php:133`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L133) (`instance`): `$settingsA = $feeServiceA-&gt;getFinanceSettings();`
    - [`tests/test_finance_settings_consolidation.php:347`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L347) (`instance`): `$gasAfterVoucher = $feeServiceA-&gt;getFinanceSettings();`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_settings_consolidation.php:133
    - tests/test_finance_settings_consolidation.php:347

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 80. `getInstitutionFinanceSettings`

- **1. Exact Method Name**: `getInstitutionFinanceSettings`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getInstitutionFinanceSettings(): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getInstitutionFinanceSettings(): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6628` to `6636` (9 lines)
- **6. Proposed Destination Domain**: `FeeSettingsService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
  - *Tenant Scoping Detail*: Direct tenant scoping via `WHERE id = ?` on `institutions` using `$this->institutionId`.
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `institutions`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`student_management/finance_settings.php:250`](file:///c:/xampp/htdocs/scholaraims/student_management/finance_settings.php#L250) (`instance`): `$freshInst = $feeService-&gt;getInstitutionFinanceSettings();`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **No identified coverage**
  - *Evidence*:
    - No direct behavioral unit test in repository.

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 81. `saveFinanceSettings`

- **1. Exact Method Name**: `saveFinanceSettings`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function saveFinanceSettings(array $params, array $files = []): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function saveFinanceSettings(array $params, array $files = []): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6642` to `6759` (118 lines)
- **6. Proposed Destination Domain**: `FeeSettingsService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `institutions`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **5**
    - [`student_management/fees.php:342`](file:///c:/xampp/htdocs/scholaraims/student_management/fees.php#L342) (`instance`): `$response = $feeService-&gt;saveFinanceSettings($_POST);`
    - [`student_management/finance_settings.php:122`](file:///c:/xampp/htdocs/scholaraims/student_management/finance_settings.php#L122) (`instance`): `$response = $feeService-&gt;saveFinanceSettings($_POST, $_FILES);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:122`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L122) (`instance`): `$settingsRes = $feeServiceA-&gt;saveFinanceSettings([`
    - [`tests/test_finance_settings_consolidation.php:118`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L118) (`instance`): `$saveA = $feeServiceA-&gt;saveFinanceSettings([`
    - [`tests/test_finance_settings_consolidation.php:436`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L436) (`instance`): `$legacySave = $feeServiceA-&gt;saveFinanceSettings([`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **2**
  - [`tests/test_finance_settings_consolidation.php:2`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L2) (`comment`): `/**`
  - [`tests/test_finance_settings_consolidation.php:435`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L435) (`comment`): `// Action 6: Hydration verification for legacy all-in-one saveFinanceSettings`
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_reconciliation_and_lifecycle.php:122
    - tests/test_finance_settings_consolidation.php:118
    - tests/test_finance_settings_consolidation.php:436

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 82. `saveVoucherBankSettings`

- **1. Exact Method Name**: `saveVoucherBankSettings`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function saveVoucherBankSettings(array $params, array $files = []): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function saveVoucherBankSettings(array $params, array $files = []): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6765` to `6811` (47 lines)
- **6. Proposed Destination Domain**: `FeeSettingsService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
  - *Tenant Scoping Detail*: Direct tenant scoping via `WHERE id = ?` on `institutions` and `WHERE institution_id = ?` on `global_attendance_settings`.
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `institutions`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`student_management/finance_settings.php:111`](file:///c:/xampp/htdocs/scholaraims/student_management/finance_settings.php#L111) (`instance`): `$response = $feeService-&gt;saveVoucherBankSettings($_POST, $_FILES);`
    - [`tests/test_finance_settings_consolidation.php:322`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L322) (`instance`): `$feeServiceA-&gt;saveVoucherBankSettings([`
    - [`tests/test_finance_settings_consolidation.php:329`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L329) (`instance`): `$resVoucherSave = $feeServiceA-&gt;saveVoucherBankSettings([`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_settings_consolidation.php:322
    - tests/test_finance_settings_consolidation.php:329

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 83. `saveChallanPrintSettings`

- **1. Exact Method Name**: `saveChallanPrintSettings`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function saveChallanPrintSettings(array $params): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function saveChallanPrintSettings(array $params): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6817` to `6869` (53 lines)
- **6. Proposed Destination Domain**: `FeeSettingsService`
- **7. Risk Level**: **High**
  - *Risk Rationale*: High-complexity aggregation reporting hub with legacy parity formulas or high-impact configuration mutation.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `institutions`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`student_management/finance_settings.php:116`](file:///c:/xampp/htdocs/scholaraims/student_management/finance_settings.php#L116) (`instance`): `$response = $feeService-&gt;saveChallanPrintSettings($_POST);`
    - [`tests/test_finance_settings_consolidation.php:310`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L310) (`instance`): `$feeServiceA-&gt;saveChallanPrintSettings([`
    - [`tests/test_finance_settings_consolidation.php:352`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_settings_consolidation.php#L352) (`instance`): `$resChallanSave = $feeServiceA-&gt;saveChallanPrintSettings([`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_settings_consolidation.php:310
    - tests/test_finance_settings_consolidation.php:352

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 84. `getBulkVoucherData`

- **1. Exact Method Name**: `getBulkVoucherData`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getBulkVoucherData(mysqli $conn, int $instId, array $tokens, array $institution, ?int $studentId = null, bool $isStudentRole = false): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getBulkVoucherData(mysqli $conn, int $instId, array $tokens, array $institution, ?int $studentId = null, bool $isStudentRole = false): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `6874` to `6997` (124 lines)
- **6. Proposed Destination Domain**: `FeePrintService`
- **7. Risk Level**: **Medium**
  - *Risk Rationale*: Standard CRUD mutation, CSV streaming, layout assembly, or external delegated wrapper.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_invoice_items`
  - `students`
  - `institutions`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `numberToWords()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **4**
    - [`student_management/print_bulk_challans.php:47`](file:///c:/xampp/htdocs/scholaraims/student_management/print_bulk_challans.php#L47) (`static`): `$invoices = FeeService::getBulkVoucherData($conn, $institution_id, $tokens, $institution, $student_id, $isStudentRole);`
    - [`tests/test_portals_and_printables_hardening.php:279`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L279) (`static`): `$bulkOwn = FeeService::getBulkVoucherData($conn, $tenantA, [$tokenA], [&#039;id&#039; =&gt; $tenantA], $studentA, true);`
    - [`tests/test_portals_and_printables_hardening.php:283`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L283) (`static`): `$bulkCrossStudent = FeeService::getBulkVoucherData($conn, $tenantA, [$tokenA], [&#039;id&#039; =&gt; $tenantA], $studentB, true);`
    - [`tests/test_portals_and_printables_hardening.php:286`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L286) (`static`): `$bulkAdmin = FeeService::getBulkVoucherData($conn, $tenantA, [$tokenA], [&#039;id&#039; =&gt; $tenantA], null, false);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_portals_and_printables_hardening.php:279
    - tests/test_portals_and_printables_hardening.php:283
    - tests/test_portals_and_printables_hardening.php:286

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 85. `getStudentPortalInvoices`

- **1. Exact Method Name**: `getStudentPortalInvoices`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getStudentPortalInvoices(mysqli $conn, int $student_id, int $institution_id): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getStudentPortalInvoices(mysqli $conn, int $student_id, int $institution_id): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `7002` to `7033` (32 lines)
- **6. Proposed Destination Domain**: `FeeInvoiceService`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `direct`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `students`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **3**
    - [`student_management/student_fees_view.php:36`](file:///c:/xampp/htdocs/scholaraims/student_management/student_fees_view.php#L36) (`static`): `$feeData = FeeService::getStudentPortalInvoices($conn, $student_id, $institution_id);`
    - [`tests/test_portals_and_printables_hardening.php:237`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L237) (`static`): `$portalFeeA = FeeService::getStudentPortalInvoices($conn, $studentA, $tenantA);`
    - [`tests/test_portals_and_printables_hardening.php:243`](file:///c:/xampp/htdocs/scholaraims/tests/test_portals_and_printables_hardening.php#L243) (`static`): `$crossFee = FeeService::getStudentPortalInvoices($conn, $studentB, $tenantA);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_portals_and_printables_hardening.php:237
    - tests/test_portals_and_printables_hardening.php:243

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 86. `uploadBankScroll`

- **1. Exact Method Name**: `uploadBankScroll`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function uploadBankScroll(array $file, int $uploadedBy, ?string $bankName = null, ?string $statementDate = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function uploadBankScroll(array $file, int $uploadedBy, ?string $bankName = null, ?string $statementDate = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `7039` to `7297` (259 lines)
- **6. Proposed Destination Domain**: `FeeService (Disabled Bank Scroll Compatibility)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `dormant_early_return`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **DORMANT / DISABLED VIA UNCONDITIONAL EARLY RETURN**
  - *Early Return Code*: `return [&#039;status&#039; =&gt; &#039;error&#039;, &#039;message&#039; =&gt; &#039;Bank reconciliation is temporarily disabled.&#039;];`
  - *Unreachable Legacy Lines*: 258 lines (Lines 7040–7297 cannot execute at runtime)
  - *Recommendation*: Retain disabled response as backward-compatibility method in `FeeService`; archive or delete unreachable body in a separate reviewed migration.
- **10. Transaction Participation**: Yes (`begin_transaction`, `commit`, `rollback`)- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_bank_scroll_batches`
  - `fee_bank_scroll_rows`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`tests/test_bank_reconciliation_report.php:176`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L176) (`instance`): `$uploadRes = $feeServiceT1-&gt;uploadBankScroll($dummyFile, 1);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:652`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L652) (`instance`): `$uploadRes = $feeServiceA-&gt;uploadBankScroll($dummyFile, $adminUserA, &#039;Test Bank Alfalah&#039;, &#039;2026-09-01&#039;);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_bank_reconciliation_report.php:176
    - tests/test_finance_reconciliation_and_lifecycle.php:652

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 87. `getBankScrollBatches`

- **1. Exact Method Name**: `getBankScrollBatches`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getBankScrollBatches(int $limit = 20, int $offset = 0): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getBankScrollBatches(int $limit = 20, int $offset = 0): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `7302` to `7330` (29 lines)
- **6. Proposed Destination Domain**: `FeeService (Disabled Bank Scroll Compatibility)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `dormant_early_return`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **DORMANT / DISABLED VIA UNCONDITIONAL EARLY RETURN**
  - *Early Return Code*: `return [&#039;total&#039; =&gt; 0, &#039;limit&#039; =&gt; $limit, &#039;offset&#039; =&gt; $offset, &#039;batches&#039; =&gt; []];`
  - *Unreachable Legacy Lines*: 28 lines (Lines 7303–7330 cannot execute at runtime)
  - *Recommendation*: Retain disabled response as backward-compatibility method in `FeeService`; archive or delete unreachable body in a separate reviewed migration.
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_bank_scroll_batches`
  - `users`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`tests/test_bank_reconciliation_report.php:180`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L180) (`instance`): `$batchesRes = $feeServiceT1-&gt;getBankScrollBatches();`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:664`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L664) (`instance`): `$batchesRes = $feeServiceA-&gt;getBankScrollBatches();`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_bank_reconciliation_report.php:180
    - tests/test_finance_reconciliation_and_lifecycle.php:664

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 88. `getBankScrollBatchDetails`

- **1. Exact Method Name**: `getBankScrollBatchDetails`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getBankScrollBatchDetails(int $batchId): ?array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getBankScrollBatchDetails(int $batchId): ?array  ```
  *(Has declared return type: Yes (`?array`))*
- **5. Code Location**: Lines `7335` to `7347` (13 lines)
- **6. Proposed Destination Domain**: `FeeService (Disabled Bank Scroll Compatibility)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `dormant_early_return`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **DORMANT / DISABLED VIA UNCONDITIONAL EARLY RETURN**
  - *Early Return Code*: `return null;`
  - *Unreachable Legacy Lines*: 12 lines (Lines 7336–7347 cannot execute at runtime)
  - *Recommendation*: Retain disabled response as backward-compatibility method in `FeeService`; archive or delete unreachable body in a separate reviewed migration.
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_bank_scroll_batches`
  - `users`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: `postBankScrollRows()`, `exportBankScrollExceptions()`- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`tests/test_bank_reconciliation_report.php:184`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L184) (`instance`): `$batchDetails = $feeServiceT1-&gt;getBankScrollBatchDetails(999);`
  - *Internal Executable Call Sites*: **2**
    - [`includes/FeeService.php:7390`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L7390) (`internal_instance`): `$batch = $this-&gt;getBankScrollBatchDetails($batchId);`
    - [`includes/FeeService.php:7505`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php#L7505) (`internal_instance`): `$batch = $this-&gt;getBankScrollBatchDetails($batchId);`
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_bank_reconciliation_report.php:184

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 89. `getBankScrollBatchRows`

- **1. Exact Method Name**: `getBankScrollBatchRows`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function getBankScrollBatchRows(int $batchId, ?string $statusFilter = null): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function getBankScrollBatchRows(int $batchId, ?string $statusFilter = null): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `7352` to `7381` (30 lines)
- **6. Proposed Destination Domain**: `FeeService (Disabled Bank Scroll Compatibility)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `dormant_early_return`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **DORMANT / DISABLED VIA UNCONDITIONAL EARLY RETURN**
  - *Early Return Code*: `return [];`
  - *Unreachable Legacy Lines*: 29 lines (Lines 7353–7381 cannot execute at runtime)
  - *Recommendation*: Retain disabled response as backward-compatibility method in `FeeService`; archive or delete unreachable body in a separate reviewed migration.
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_invoices`
  - `fee_bank_scroll_rows`
  - `students`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`tests/test_bank_reconciliation_report.php:187`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L187) (`instance`): `$batchRows = $feeServiceT1-&gt;getBankScrollBatchRows(999);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_bank_reconciliation_report.php:187

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 90. `postBankScrollRows`

- **1. Exact Method Name**: `postBankScrollRows`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function postBankScrollRows(int $batchId, array $rowIds = [], int $userId = 0, string $userEmail = '', array $institution = []): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function postBankScrollRows(int $batchId, array $rowIds = [], int $userId = 0, string $userEmail = '', array $institution = []): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `7388` to `7498` (111 lines)
- **6. Proposed Destination Domain**: `FeeService (Disabled Bank Scroll Compatibility)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `dormant_early_return`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **DORMANT / DISABLED VIA UNCONDITIONAL EARLY RETURN**
  - *Early Return Code*: `return [&#039;status&#039; =&gt; &#039;error&#039;, &#039;message&#039; =&gt; &#039;Bank reconciliation is temporarily disabled.&#039;];`
  - *Unreachable Legacy Lines*: 110 lines (Lines 7389–7498 cannot execute at runtime)
  - *Recommendation*: Retain disabled response as backward-compatibility method in `FeeService`; archive or delete unreachable body in a separate reviewed migration.
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_bank_scroll_batches`
  - `fee_bank_scroll_rows`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `recordPayment()`, `getBankScrollBatchDetails()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`tests/test_bank_reconciliation_report.php:190`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L190) (`instance`): `$postRes = $feeServiceT1-&gt;postBankScrollRows(999, [1, 2]);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:658`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L658) (`instance`): `$postRes = $feeServiceA-&gt;postBankScrollRows(1, [1], $adminUserA, $uEmailA, [&#039;institution_name&#039; =&gt; $nameA]);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_bank_reconciliation_report.php:190
    - tests/test_finance_reconciliation_and_lifecycle.php:658

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 91. `exportBankScrollExceptions`

- **1. Exact Method Name**: `exportBankScrollExceptions`
- **2. Visibility & Modifiers**: `public instance`
- **3. Exact Source Signature**:
  ```php
  public function exportBankScrollExceptions(int $batchId): ?string  ```
- **4. Reflection Normalized Signature**:
  ```php
  public function exportBankScrollExceptions(int $batchId): ?string  ```
  *(Has declared return type: Yes (`?string`))*
- **5. Code Location**: Lines `7503` to `7546` (44 lines)
- **6. Proposed Destination Domain**: `FeeService (Disabled Bank Scroll Compatibility)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `dormant_early_return`
- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **DORMANT / DISABLED VIA UNCONDITIONAL EARLY RETURN**
  - *Early Return Code*: `return null;`
  - *Unreachable Legacy Lines*: 43 lines (Lines 7504–7546 cannot execute at runtime)
  - *Recommendation*: Retain disabled response as backward-compatibility method in `FeeService`; archive or delete unreachable body in a separate reviewed migration.
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - `fee_bank_scroll_rows`
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: `getBankScrollBatchDetails()`  - *Called by*: None (Entry point)- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **2**
    - [`tests/test_bank_reconciliation_report.php:194`](file:///c:/xampp/htdocs/scholaraims/tests/test_bank_reconciliation_report.php#L194) (`instance`): `$exportRes = $feeServiceT1-&gt;exportBankScrollExceptions(999);`
    - [`tests/test_finance_reconciliation_and_lifecycle.php:666`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_reconciliation_and_lifecycle.php#L666) (`instance`): `$excCsv = $feeServiceA-&gt;exportBankScrollExceptions(1);`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_bank_reconciliation_report.php:194
    - tests/test_finance_reconciliation_and_lifecycle.php:666

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---
### 92. `getFinanceOverviewReport`

- **1. Exact Method Name**: `getFinanceOverviewReport`
- **2. Visibility & Modifiers**: `public static`
- **3. Exact Source Signature**:
  ```php
  public static function getFinanceOverviewReport(mysqli $conn, int $institutionId, array $filters = []): array  ```
- **4. Reflection Normalized Signature**:
  ```php
  public static function getFinanceOverviewReport(mysqli $conn, int $institutionId, array $filters = []): array  ```
  *(Has declared return type: Yes (`array`))*
- **5. Code Location**: Lines `7551` to `7555` (5 lines)
- **6. Proposed Destination Domain**: `FinanceOverviewService (Delegated Wrapper)`
- **7. Risk Level**: **Low**
  - *Risk Rationale*: Pure in-memory formatter, math utility, disabled early-return stub, or simple lookup.- **8. Tenant Enforcement**:
  - *Classification*: `delegated`
  - *Transitive Table Dependencies (Source Verified)*: accounting_ledger_entries, accounting_voucher_types, accounting_vouchers, expenses, fee_invoices, fee_payments, staff_payroll_items, staff_payroll_runs- **9. Dormant Code & Early Return Analysis**:
  - *Status*: **Active Functional Code** (Reachable; zero unconditional early returns)
- **10. Transaction Participation**: No- **11. Database Tables Read / Written**:
  - None (In-memory calculation or format utility)
- **12. Internal Invocations (Dependency Map)**:
  - *Calls internally*: None (Leaf)  - *Called by*: None (Entry point)  - *Note on Implementation*: Delegated wrapper invoking `FinanceOverviewService::getFinanceOverviewReport()`.
- **13. Executable Caller Invocations**:
  - *External Executable Call Sites*: **1**
    - [`tests/test_finance_overview_report.php:337`](file:///c:/xampp/htdocs/scholaraims/tests/test_finance_overview_report.php#L337) (`static`): `$reportViaFeeService = FeeService::getFinanceOverviewReport($conn, $instA, [`
  - *Internal Executable Call Sites*: **0**
- **14. Reference-Only Mentions (Non-Executable)**: **0**
  - None
- **15. Test Coverage Classification**:
  - *Category*: **Direct behavioral invocation**
  - *Evidence*:
    - tests/test_finance_overview_report.php:337

- **16. Compatibility Wrapper Requirement**: Mandatory (Must remain in `FeeService` to preserve public contract)
---

## 6. Mechanical Dependency Graph & Call Edge Breakdown

To guarantee complete architectural fidelity, method invocations are strictly separated into three categories:
1. **Current Internal Method Invocations in `FeeService.php`** (distinguishing intra-domain calls from cross-domain calls).
2. **Delegated External Service Invocations** (`DaybookService`, `EmailService`, `ExamPolicyService`, `StudentService`, `FinanceOverviewService`).
3. **Proposed Post-Extraction Inter-Service Dependencies** (represented identically in Mermaid and the numbered edge list).

### A. Current Internal Method Invocations in `FeeService.php`

Through PHP token-stream analysis, exactly **48 internal call sites** (representing **43 unique method-to-method invocation pairs**) were identified across `includes/FeeService.php`:
- **Intra-Domain Call Sites**: **24 call sites** (22 unique method-to-method edges). These occur strictly within the same proposed service boundary and do NOT form cross-service dependencies.
- **Cross-Domain Call Sites**: **24 call sites** (20 active unique method-to-method edges + 1 dormant edge in dead code).

#### 1. Intra-Domain Calls (24 call sites, 22 unique pairs — Within Same Proposed Domain)

| # | Caller Method | Callee Method | Domain | Line | Context / Rationale |
|---|---|---|---|---|---|
| 1 | `getCategoryMeta()` | `getCategoryLabel()` | `FeeCatalogService` | 176 | Resolves category human label for meta array |
| 2 | `saveFeeHead()` | `classifyFeeCategory()` | `FeeCatalogService` | 236 | Auto-classifies category if null or unrecognized |
| 3 | `createInvoice()` | `getNextChallanSequenceNo()` | `FeeInvoiceService` | 1054 | Allocates next sequential challan sequence number |
| 4 | `exportExpensesCsv()` | `getExpenseReport()` | `FeeService (Retained Legacy Expense)` | 1903 | Streams expense report data as CSV rows |
| 5 | `getDashboardData()` | `getDashboardMetrics()` | `FeeService (Root)` | 2102 | Aggregates high-level metrics into dashboard payload |
| 6 | `getPaymentReport()` | `getReceivableAgingReport()` | `FeeReportService` | 2965 | Reconciles collections against aging receivables |
| 7 | `exportChallanRegisterCsv()` | `getChallanRegisterReport()` | `FeeReportService` | 3361 | Streams challan register dataset to CSV |
| 8 | `exportStudentInstallmentBalanceCsv()` | `getStudentInstallmentBalanceReport()` | `FeeReportService` | 3765 | Streams installment balances dataset to CSV |
| 9 | `exportOtherFeeCsv()` | `getOtherFeeReport()` | `FeeReportService` | 3989 | Streams other fee register dataset to CSV |
| 10 | `exportDailyCashCollectionCsv()` | `getDailyCashCollectionReport()` | `FeeReportService` | 4332 | Streams daily cash collection dataset to CSV |
| 11 | `exportConcessionCsv()` | `getConcessionReport()` | `FeeReportService` | 4892 | Streams student concession dataset to CSV |
| 12 | `getPrintChallanData()` | `formatChallanSerial()` | `FeePrintService` | 5109 | Formats Bank Alfalah challan serial number |
| 13 | `getPrintChallanData()` | `numberToWords()` | `FeePrintService` | 5112 | Converts net payable amount to English words |
| 14 | `getPrintChallanData()` | `parseChallanCopies()` | `FeePrintService` | 5113 | Parses challan copy layout configuration |
| 15 | `numberToWords()` | `convertSubNumberToWords()` | `FeePrintService` | 5172 | Formats integer portion to English words |
| 16 | `numberToWords()` | `convertSubNumberToWords()` | `FeePrintService` | 5174 | Formats decimal/cents portion to English words |
| 17 | `bulkGenerateInvoices()` | `getNextChallanSequenceNo()` | `FeeInvoiceService` | 5766 | Allocates sequence number per generated invoice |
| 18 | `resendInvoiceSMS()` | `normalizePhone()` | `FeeInvoiceService` | 6051 | Normalizes Pakistani MSISDN phone format |
| 19 | `splitInvoice()` | `splitMoney()` | `FeeInvoiceService` | 6224 | Splits base invoice amount across installments |
| 20 | `splitInvoice()` | `splitMoney()` | `FeeInvoiceService` | 6225 | Splits discount amount across installments |
| 21 | `splitInvoice()` | `getNextChallanSequenceNo()` | `FeeInvoiceService` | 6264 | Allocates sequence number for new child installment |
| 22 | `getBulkVoucherData()` | `numberToWords()` | `FeePrintService` | 6979 | Converts voucher amount to English words |
| 23 | `postBankScrollRows()` | `getBankScrollBatchDetails()` | `FeeService (Disabled Bank Scroll)` | 7390 | Unreachable call behind unconditional early return |
| 24 | `exportBankScrollExceptions()` | `getBankScrollBatchDetails()` | `FeeService (Disabled Bank Scroll)` | 7505 | Unreachable call behind unconditional early return |

> **Note on `FeePrintService`**: The invocation `getPrintChallanData()` $\to$ `formatChallanSerial()` (line 5109) is an **intra-domain call** within `FeePrintService`. It does NOT cross domain boundaries and is excluded from cross-domain dependency counts.

#### 2. Cross-Domain Calls (24 call sites, 20 active unique pairs + 1 dormant)

| # | Caller Method (Domain) | Callee Method (Domain) | Line | Call Site Detail |
|---|---|---|---|---|
| 1 | `FeePlanService::getPlanDetails()` | `FeeCatalogService::getFeeHeads()` | 708 | Resolves fee heads configured for fee plan items |
| 2 | `FeeInvoiceService::createInvoice()` | `FeeConcessionService::getActiveConcessionPolicyForPlan()` | 1030 | Checks active concession policy for plan |
| 3 | `FeeInvoiceService::createInvoice()` | `FeeConcessionService::calculateConcessionAmount()` | 1032 | Calculates concession discount amount |
| 4 | `FeeInvoiceService::createInvoice()` | `FeeCatalogService::classifyFeeCategory()` | 1102 | Classifies item category for line item (1st site) |
| 5 | `FeeInvoiceService::createInvoice()` | `FeeCatalogService::classifyFeeCategory()` | 1110 | Classifies item category for line item (2nd site) |
| 6 | `FeeInvoiceService::createInvoice()` | `FeeConcessionService::allocateInvoiceDiscountToItems()` | 1118 | Distributes discount across invoice items |
| 7 | `FeeService (Root)::getDashboardData()` | `FeeCatalogService::getFeeStructures()` | 2100 | Assembles fee structures for dashboard |
| 8 | `FeeService (Root)::getDashboardData()` | `FeePlanService::getFeePlans()` | 2101 | Assembles active fee plans for dashboard |
| 9 | `FeeService (Root)::getDashboardData()` | `FeeService (Retained Expense)::getExpenses()` | 2159 | Assembles recent expenses for dashboard |
| 10 | `FeeReportService::getPaymentReport()` | `FeeCatalogService::classifyFeeCategory()` | 2682 | Classifies fee category for payment lines (1st site) |
| 11 | `FeeReportService::getPaymentReport()` | `FeeCatalogService::classifyFeeCategory()` | 2708 | Classifies fee category for payment lines (2nd site) |
| 12 | `FeeReportService::getPaymentReport()` | `FeeCatalogService::getCategoryMeta()` | 2782 | Resolves category metadata for payment summary |
| 13 | `FeeReportService::getChallanRegisterReport()` | `FeePrintService::formatChallanSerial()` | 3285 | Formats challan serial number for register display |
| 14 | `FeeReportService::getOtherFeeReport()` | `FeeCatalogService::classifyFeeCategory()` | 3901 | Filters auxiliary fee items |
| 15 | `FeeReportService::exportOtherFeeCsv()` | `FeeCatalogService::getCategoryLabel()` | 4008 | Resolves category label for CSV header |
| 16 | `FeeReportService::getDailyCashCollectionReport()` | `FeePrintService::formatChallanSerial()` | 4230 | Formats challan serial number for daily cash grid |
| 17 | `FeeInvoiceService::bulkGenerateInvoices()` | `FeeCatalogService::classifyFeeCategory()` | 5700 | Classifies item category for bulk lines (1st site) |
| 18 | `FeeInvoiceService::bulkGenerateInvoices()` | `FeeCatalogService::classifyFeeCategory()` | 5708 | Classifies item category for bulk lines (2nd site) |
| 19 | `FeeInvoiceService::bulkGenerateInvoices()` | `FeeConcessionService::allocateInvoiceDiscountToItems()` | 5720 | Distributes discount across bulk invoice items |
| 20 | `FeeInvoiceService::bulkGenerateInvoices()` | `FeeConcessionService::getActiveConcessionPolicyForPlan()` | 5751 | Checks concession policy during bulk billing |
| 21 | `FeeInvoiceService::bulkGenerateInvoices()` | `FeeConcessionService::calculateConcessionAmount()` | 5753 | Computes concession discount during bulk billing |
| 22 | `FeeInvoiceService::applyDiscount()` | `FeeConcessionService::allocateInvoiceDiscountToItems()` | 6145 | Distributes adjusted discount across items |
| 23 | `FeeInvoiceService::splitInvoice()` | `FeeCatalogService::classifyFeeCategory()` | 6211 | Classifies category for child invoice items |
| 24 | `FeeService (Disabled Bank Scroll)::postBankScrollRows()` | `FeePaymentService::recordPayment()` | 7444 | Unreachable call behind unconditional early return |

---

### B. Delegated External Service Invocations

`FeeService.php` directly invokes external services through **20 external integration expressions across 5 external services** (partitioned into **10 direct constructor/static call sites** and **10 downstream instance method invocations**):

| # | External Service | Expression Type | Target Invoked | Caller Method | Domain | Line | Integration Scope & Purpose |
|---|---|---|---|---|---|---|---|
| 1 | `StudentService` | Static Call | `derivePlanShortCode()` | `savePlan()` | `FeePlanService` | 801 | Generates plan short code if null and class/method exists |
| 2 | `EmailService` | Static Call | `sendFeeInvoice()` | `createInvoice()` | `FeeInvoiceService` | 1140 | Dispatches fee invoice email notification to student |
| 3 | `DaybookService` | Constructor | `__construct()` | `recordPayment()` | `FeePaymentService` | 1294 | Instantiates Daybook accounting service with institution scope |
| 4 | `DaybookService` | Instance Call | `postFeeCollectionVoucher()` | `recordPayment()` | `FeePaymentService` | 1295 | Automated CRV/BRV voucher posting on fee collection |
| 5 | `EmailService` | Static Call | `sendPaymentConfirmation()` | `recordPayment()` | `FeePaymentService` | 1303 | Dispatches payment receipt confirmation email |
| 6 | `DaybookService` | Constructor | `__construct()` | `voidPayment()` | `FeePaymentService` | 1411 | Instantiates Daybook accounting service with institution scope |
| 7 | `DaybookService` | Instance Call | `voidFeePaymentVoucher()` | `voidPayment()` | `FeePaymentService` | 1412 | Automated voucher voiding / reversal on fee payment cancellation |
| 8 | `ExamPolicyService` | Static Call | `resolveBoardLabel()` | `getPaymentReport()` | `FeeReportService` | 2318 | Resolves institution-configured board label for fee report taxonomy |
| 9 | `DaybookService` | Constructor | `__construct()` | `getPaymentReport()` | `FeeReportService` | 2957 | Instantiates Daybook accounting service with institution scope |
| 10 | `DaybookService` | Instance Call | `ensureDefaultVoucherTypes()` | `getPaymentReport()` | `FeeReportService` | 2958 | Ensures default CRV/CPV/BRV/BPV/JV voucher types exist |
| 11 | `DaybookService` | Instance Call | `getTrialBalance()` | `getPaymentReport()` | `FeeReportService` | 2960 | Fetches trial balance ledger analytics for date range |
| 12 | `DaybookService` | Instance Call | `getCashBook()` | `getPaymentReport()` | `FeeReportService` | 2961 | Fetches cash book ledger analytics for date range |
| 13 | `DaybookService` | Instance Call | `getBankBook()` | `getPaymentReport()` | `FeeReportService` | 2962 | Fetches bank book ledger analytics for date range |
| 14 | `DaybookService` | Instance Call | `getVoucherSummary()` | `getPaymentReport()` | `FeeReportService` | 2963 | Fetches voucher type distribution summary for date range |
| 15 | `DaybookService` | Instance Call | `getFeeCollectionReconciliation()` | `getPaymentReport()` | `FeeReportService` | 2964 | Reconciles fee payments against posted daybook vouchers |
| 16 | `DaybookService` | Constructor | `__construct()` | `bulkMarkPaid()` | `FeeInvoiceService` | 5964 | Instantiates Daybook accounting service with institution scope |
| 17 | `DaybookService` | Instance Call | `postFeeCollectionVoucher()` | `bulkMarkPaid()` | `FeeInvoiceService` | 5966 | Automated CRV voucher posting for bulk cash recorded invoices |
| 18 | `EmailService` | Static Call | `sendFeeInvoice()` | `resendInvoiceEmail()` | `FeeInvoiceService` | 6018 | Resends invoice notification email with roll number and title |
| 19 | `FinanceOverviewService` | Constructor | `__construct()` | `getFinanceOverviewReport()` | `FinanceOverviewService (Wrapper)` | 7553 | Instantiates cross-module finance rollup service |
| 20 | `FinanceOverviewService` | Instance Call | `getFinanceOverviewReport()` | `getFinanceOverviewReport()` | `FinanceOverviewService (Wrapper)` | 7554 | Aggregates multi-module finance overview across 8 tables |

#### Subtotal Summary of External Integration Expressions
- **Direct Constructor Instantiations**: **5 sites** (`DaybookService` $\times 4$, `FinanceOverviewService` $\times 1$)
- **Direct Static Invocations**: **5 sites** (`EmailService` $\times 3$, `ExamPolicyService` $\times 1$, `StudentService` $\times 1$)
- **Downstream Instance Method Invocations**: **10 invocations** (`DaybookService` $\times 9$, `FinanceOverviewService` $\times 1$)
- **Total External Integration Expressions**: **20 expressions** across 5 external services.

> **Critical Decoupling: `FeePaymentService` does NOT depend on `FeeInvoiceService`**:
> Inspection of `recordPayment()` (lines 1206–1326) and `voidPayment()` (lines 1331–1426) confirms:
> - Payment collection queries `fee_invoices` directly (`FOR UPDATE`) and updates `paid_amount` and `status`.
> - Item-level waterfall allocation queries `fee_invoice_items` directly (`FOR UPDATE`) and updates item `paid_amount`.
> - All mutations occur within `$this->conn->begin_transaction()`.
> - Zero calls to `FeeInvoiceService` exist in the current source.
> - No `FeePaymentService -> FeeInvoiceService` dependency is created in the refactored architecture.

---

### C. Proposed Post-Extraction Inter-Service Dependencies & Extraction DAG

The proposed inter-service dependency graph below is **strictly identical** to the numbered list of post-extraction cross-domain edges. It models both internal inter-service edges (12 edges across 20 method contracts) and external cross-module dependencies (8 external edges across 20 integration expressions):

```mermaid
graph TD
    subgraph External_Services["External Core Services"]
        StudentService["StudentService"]
        ExamPolicyService["ExamPolicyService"]
        DaybookService["DaybookService"]
        EmailService["EmailService"]
        FinanceOverviewService["FinanceOverviewService"]
    end

    subgraph Domain_Services["Extracted Domain Services"]
        FeeSettingsService["FeeSettingsService (6)"]
        FeeCatalogService["FeeCatalogService (11)"]
        FeeConcessionService["FeeConcessionService (7)"]
        FeePlanService["FeePlanService (6)"]
        FeePrintService["FeePrintService (6)"]
        FeeReportService["FeeReportService (12)"]
        FeeInvoiceService["FeeInvoiceService (22)"]
        FeePaymentService["FeePaymentService (3)"]
    end

    subgraph Root_Facade["Root Orchestrator & Retained FeeService Core"]
        FeeService_Root["FeeService Façade (19 implementations + 67 public wrappers = 86 methods)"]
    end

    %% Internal Inter-Domain Dependencies (12 edges)
    FeePlanService -->|getFeeHeads| FeeCatalogService
    FeeReportService -->|formatChallanSerial| FeePrintService
    FeeReportService -->|classifyFeeCategory| FeeCatalogService
    FeeReportService -->|getCategoryMeta| FeeCatalogService
    FeeReportService -->|getCategoryLabel| FeeCatalogService
    FeeInvoiceService -->|classifyFeeCategory| FeeCatalogService
    FeeInvoiceService -->|getActiveConcessionPolicyForPlan| FeeConcessionService
    FeeInvoiceService -->|calculateConcessionAmount| FeeConcessionService
    FeeInvoiceService -->|allocateInvoiceDiscountToItems| FeeConcessionService
    FeeService_Root -->|getFeeStructures| FeeCatalogService
    FeeService_Root -->|getFeePlans| FeePlanService
    FeeService_Root -->|getExpenses| FeeService_Root

    %% External Service Dependencies (8 edges)
    FeePlanService -.->|derivePlanShortCode| StudentService
    FeeReportService -.->|resolveBoardLabel| ExamPolicyService
    FeeReportService -.->|GL Ledger Analytics| DaybookService
    FeeInvoiceService -.->|sendFeeInvoice| EmailService
    FeeInvoiceService -.->|postFeeCollectionVoucher| DaybookService
    FeePaymentService -.->|post/void vouchers| DaybookService
    FeePaymentService -.->|sendPaymentConfirmation| EmailService
    FeeService_Root -.->|getFinanceOverviewReport| FinanceOverviewService
```

#### Numbered Edge Listing (Matches Mermaid 1:1)

##### 1. Internal Domain Inter-Service Contracts (12 edges across 20 method contracts)
1. `FeeInvoiceService` $\to$ `FeeCatalogService` (`classifyFeeCategory`) — Invoked by `createInvoice`, `bulkGenerateInvoices`, and `splitInvoice`.
2. `FeeInvoiceService` $\to$ `FeeConcessionService` (`getActiveConcessionPolicyForPlan`) — Invoked by `createInvoice` and `bulkGenerateInvoices`.
3. `FeeInvoiceService` $\to$ `FeeConcessionService` (`calculateConcessionAmount`) — Invoked by `createInvoice` and `bulkGenerateInvoices`.
4. `FeeInvoiceService` $\to$ `FeeConcessionService` (`allocateInvoiceDiscountToItems`) — Invoked by `createInvoice`, `bulkGenerateInvoices`, and `applyDiscount`.
5. `FeePlanService` $\to$ `FeeCatalogService` (`getFeeHeads`) — Invoked by `getPlanDetails`.
6. `FeeReportService` $\to$ `FeePrintService` (`formatChallanSerial`) — Invoked by `getChallanRegisterReport` and `getDailyCashCollectionReport`.
7. `FeeReportService` $\to$ `FeeCatalogService` (`classifyFeeCategory`) — Invoked by `getPaymentReport` and `getOtherFeeReport`.
8. `FeeReportService` $\to$ `FeeCatalogService` (`getCategoryMeta`) — Invoked by `getPaymentReport`.
9. `FeeReportService` $\to$ `FeeCatalogService` (`getCategoryLabel`) — Invoked by `exportOtherFeeCsv`.
10. `FeeService (Root)` $\to$ `FeeCatalogService` (`getFeeStructures`) — Invoked by `getDashboardData`.
11. `FeeService (Root)` $\to$ `FeePlanService` (`getFeePlans`) — Invoked by `getDashboardData`.
12. `FeeService (Root)` $\to$ `FeeService (Retained Legacy Expense)` (`getExpenses`) — Invoked by `getDashboardData`.

##### 2. External Service Dependencies (8 cross-module integration edges across 20 integration expressions)
13. `FeePlanService` $\to$ `StudentService` (`derivePlanShortCode`) — Conditionally called in `savePlan` (line 801).
14. `FeeReportService` $\to$ `ExamPolicyService` (`resolveBoardLabel`) — Called in `getPaymentReport` (line 2318).
15. `FeeReportService` $\to$ `DaybookService` (GL Analytics: `getTrialBalance`, `getCashBook`, `getBankBook`, `getVoucherSummary`, `getFeeCollectionReconciliation`, `ensureDefaultVoucherTypes`) — Called in `getPaymentReport` (lines 2957–2964).
16. `FeeInvoiceService` $\to$ `EmailService` (`sendFeeInvoice`) — Called in `createInvoice` (line 1140) and `resendInvoiceEmail` (line 6018).
17. `FeeInvoiceService` $\to$ `DaybookService` (`postFeeCollectionVoucher`) — Called in `bulkMarkPaid` (line 5966).
18. `FeePaymentService` $\to$ `DaybookService` (`postFeeCollectionVoucher`, `voidFeePaymentVoucher`) — Called in `recordPayment` (line 1295) and `voidPayment` (line 1412).
19. `FeePaymentService` $\to$ `EmailService` (`sendPaymentConfirmation`) — Called in `recordPayment` (line 1303).
20. `FeeService (Root)` $\to$ `FinanceOverviewService` (`getFinanceOverviewReport`) — Called in `getFinanceOverviewReport` (line 7554).

### Summary of Edge Totals
| Edge Category | Measured Count | Description |
|---|---|---|
| **A. Current Internal Invocations** | **48 call sites** (43 unique pairs) | 24 intra-domain call sites (22 unique pairs) + 24 cross-domain call sites (20 active unique pairs + 1 dormant) |
| **B. Delegated External Invocations** | **20 integration expressions** (5 external services) | 10 direct constructor/static call sites + 10 downstream instance method invocations across `DaybookService` (13 expressions), `EmailService` (3 expressions), `FinanceOverviewService` (2 expressions), `ExamPolicyService` (1 expression), `StudentService` (1 expression) |
| **C. Proposed Post-Extraction Dependencies** | **12 inter-domain edges + 8 external edges** | Exactly 20 post-extraction dependency edges matching Mermaid diagram and numbered edge list 1:1; 0 circular dependencies |

---

## 7. Revised Dependency-Safe Extraction Order

To guarantee that **no consumer is ever extracted before its dependencies are extracted and frozen**, the refactor strictly follows this 11-step topological sequence:

```text
Phase 2.1: FeeSettingsService (6 methods)
  ├─ Internal Dependencies: 0 internal dependencies. Completely isolated CRUD on institutions/global_attendance_settings.
  ├─ External Dependencies: 0 external service dependencies.
  └─ Methods: decryptApiKey, getFinanceSettings, getInstitutionFinanceSettings, saveFinanceSettings,
              saveVoucherBankSettings, saveChallanPrintSettings.

Phase 2.2: FeeCatalogService (11 methods)
  ├─ Internal Dependencies: 0 internal cross-domain dependencies. Provides classifyFeeCategory, getCategoryLabel,
  │  getCategoryMeta, getFeeHeads, saveFeeHead, ensureDefaultFeeHeads, getFeeStructures, saveStructure,
  │  updateStructure, deleteStructure, toggleStructure.
  ├─ External Dependencies: 0 external service dependencies.
  └─ Methods: classifyFeeCategory, getCategoryLabel, getCategoryMeta, getFeeHeads, saveFeeHead,
              ensureDefaultFeeHeads, getFeeStructures, saveStructure, updateStructure, deleteStructure, toggleStructure.

Phase 2.3: FeeConcessionService (7 methods)
  ├─ Internal Dependencies: 0 internal cross-domain dependencies. Provides concession policies and discount-to-items distribution.
  ├─ External Dependencies: 0 external service dependencies.
  └─ Methods: getConcessionPolicies, saveConcessionPolicy, toggleConcessionPolicy, deleteConcessionPolicy,
              getActiveConcessionPolicyForPlan, calculateConcessionAmount, allocateInvoiceDiscountToItems.

Phase 2.4: FeePlanService (6 methods)
  ├─ Internal Dependencies: Consumes FeeCatalogService::getFeeHeads(). Extract after FeeCatalogService is stable.
  ├─ External Dependencies: Conditionally consumes StudentService::derivePlanShortCode().
  └─ Methods: getFeePlans, getPlanDetails, savePlan, deletePlan, clonePlan, getFeePlanDetails.

Phase 2.5: FeePrintService (6 methods)
  ├─ Internal Dependencies: All formatting helpers (formatChallanSerial, numberToWords, parseChallanCopies, convertSubNumberToWords)
  │  are internal to FeePrintService. Provides formatChallanSerial to reports.
  ├─ External Dependencies: 0 external service dependencies.
  └─ Methods: formatChallanSerial, getPrintChallanData, parseChallanCopies, numberToWords,
              convertSubNumberToWords, getBulkVoucherData.

Phase 2.6: FeeReportService (12 methods)
  ├─ Internal Dependencies: Consumes FeeCatalogService (categories) and FeePrintService::formatChallanSerial().
  │  Extract after FeeCatalogService and FeePrintService are stable.
  ├─ External Dependencies: Consumes ExamPolicyService::resolveBoardLabel() and DaybookService (GL ledger analytics:
  │  getTrialBalance, getCashBook, getBankBook, getVoucherSummary, getFeeCollectionReconciliation, ensureDefaultVoucherTypes).
  └─ Methods: getPaymentReport, getReceivableAgingReport, getChallanRegisterReport, exportChallanRegisterCsv,
              getStudentInstallmentBalanceReport, exportStudentInstallmentBalanceCsv, getOtherFeeReport,
              exportOtherFeeCsv, getDailyCashCollectionReport, exportDailyCashCollectionCsv,
              getConcessionReport, exportConcessionCsv.

Phase 2.7: FeeInvoiceService (22 methods)
  ├─ Internal Dependencies: Consumes FeeCatalogService (categories) and FeeConcessionService (policies/discounts).
  │  Extract after FeeCatalogService and FeeConcessionService are stable.
  ├─ External Dependencies: Consumes EmailService::sendFeeInvoice() and DaybookService::postFeeCollectionVoucher() (in bulkMarkPaid).
  └─ Methods: getNextChallanSequenceNo, createInvoice, findInvoiceByRef, getInvoicesOverview,
              getBulkStudentCount, bulkGenerateInvoices, deleteInvoice, bulkDeleteInvoices,
              bulkMarkPaid, bulkGetTokens, resendInvoiceEmail, resendInvoiceSMS, normalizePhone,
              applyDiscount, splitMoney, splitInvoice, scanLateFees, applyLateFees,
              exportInvoicesCsv, getInvoicesForExport, getStudentPortalInvoices, searchStudents.

Phase 2.8: FeePaymentService (3 methods)
  ├─ Internal Dependencies: Performs direct SQL balance updates on fee_invoices and fee_invoice_items within atomic transaction.
  │  Does NOT consume FeeInvoiceService.
  ├─ External Dependencies: Consumes DaybookService (postFeeCollectionVoucher, voidFeePaymentVoucher) and EmailService (sendPaymentConfirmation).
  └─ Methods: recordPayment, voidPayment, getStudentLedger.

Phase 2.9: Retained Direct Legacy Expense and Payroll Implementations in FeeService (9 methods)
  ├─ Rationale: addExpense, deleteExpense, getExpenses, getExpenseMetrics, getExpenseReport, exportExpensesCsv (6),
  │  and recordSalary, voidSalary, getStaffBaseSalary (3) are direct SQL implementations that do not call external services.
  │  They have incompatible contracts with ExpenseService and PayrollService. Conservatively retained in FeeService core.
  └─ Methods: addExpense, deleteExpense, getExpenses, getExpenseMetrics, getExpenseReport, exportExpensesCsv,
              recordSalary, voidSalary, getStaffBaseSalary.

Phase 2.10: Delegated External Overview Wrapper & Disabled Bank Scroll Stubs in FeeService (7 methods)
  ├─ External Delegate: getFinanceOverviewReport (1 method) forwards to FinanceOverviewService.
  ├─ Disabled Stubs: uploadBankScroll, getBankScrollBatches, getBankScrollBatchDetails, getBankScrollBatchRows,
  │  postBankScrollRows, exportBankScrollExceptions (6 methods) remain as unconditional early-return stubs in FeeService.
  └─ Methods: getFinanceOverviewReport, uploadBankScroll, getBankScrollBatches, getBankScrollBatchDetails,
              getBankScrollBatchRows, postBankScrollRows, exportBankScrollExceptions.

Phase 2.11: FeeService Root Orchestrator Core & Façade Consolidation (3 methods + Forwarding Wrappers)
  ├─ Internal Core: __construct, getDashboardMetrics, getDashboardData.
  │  Consumes FeeCatalogService, FeePlanService, and FeeService retained expense methods.
  ├─ Retained Core Total: FeeService retains 19 implementation-bearing methods (3 core + 6 expense + 3 payroll + 1 overview wrapper + 6 stubs).
  └─ Public Façade: Adds 67 backward-compatible public wrappers for the 73 extracted implementations (6 are private helpers), leaving 86 methods in FeeService while substantially reducing its implementation size.
```

---

## 8. Real Baseline Test Execution Evidence

All 14 baseline test suites were executed on the active development baseline prior to refactoring. Every test completed with exit code `0` and 0 failures:

| Command Executed | Execution Timestamp | Exit Code | Verified Pass / Fail Counts | Test Scope / Verification Result |
| :--- | :--- | :--- | :--- | :--- |
| `php -l includes/FeeService.php` | 2026-09-13 01:49:50 | `0` | 0 Syntax Errors | PHP syntax check |
| `php tests/test_fee_reports_legacy_parity.php` | 2026-09-13 01:55:21 | `0` | **15 Passed, 0 Failed** | Legacy FoxPro report parity, installment balances, Daily Cash, Challan Register, Concession tab |
| `php tests/test_fee_heads_report.php` | 2026-09-13 01:55:25 | `0` | **16 Passed, 0 Failed** | Fee head classification, line itemization, multi-tenant isolation |
| `php tests/test_finance_reconciliation_and_lifecycle.php` | 2026-09-13 01:55:31 | `0` | **13 Cases Passed, 0 Failed** | Fee plans, invoices, bulk mark paid, voids, waterfall allocation, Daybook hooks |
| `php tests/test_fee_salary_route_retirement.php` | 2026-09-13 01:55:38 | `0` | **4 Checks Passed, 0 Failed** | Salary route rejection in fees.php, dashboard queries |
| `php tests/test_fee_sms_queueing.php` | 2026-09-13 01:55:42 | `0` | **6 Steps Passed, 0 Failed** | normalizePhone, fee SMS opt-out, queue persistence |
| `php tests/test_bank_reconciliation_report.php` | 2026-09-13 01:55:46 | `0` | **4 Passed, 0 Failed** | Bank Scroll retirement, safe empty payment report |
| `php tests/test_finance_settings_consolidation.php` | 2026-09-13 01:55:50 | `0` | **94 Passed, 0 Failed** | Finance settings persistence, voucher/bank settings, cross-section non-wiping |
| `php tests/test_expense_reports.php` | 2026-09-13 01:55:54 | `0` | **43 Passed, 0 Failed** | FeeService expense report, CSV streaming, multi-tenant boundaries |
| `php tests/test_expense_separation.php` | 2026-09-13 01:55:55 | `0` | **12 Checks Passed, 0 Failed** | Source token assertions on FeeService getExpenses / getExpenseMetrics |
| `php tests/test_automated_accounting_hooks.php` | 2026-09-13 01:56:03 | `0` | **55 Passed, 0 Failed** | Fee payment CRV/BRV auto-posting, voiding, Daybook reconciliation |
| `php tests/test_ledger_reports.php` | 2026-09-13 01:56:03 | `0` | **9 Blocks Passed, 0 Failed** | Trial balance, cash book, bank book, receivable aging |
| `php tests/test_portals_and_printables_hardening.php` | 2026-09-13 01:56:07 | `0` | **10 Cases Passed, 0 Failed** | Student portal invoices, challan printable double-layer scoping |
| `php tests/test_staff_payroll_and_messaging_hardening.php` | 2026-09-13 01:56:08 | `0` | **13 Cases Passed, 0 Failed** | Staff base salary lookup, tenant boundary enforcement |

### Unexecuted Verification Suites (Documented Intentionally for Audit-Only Phase)
- `php tools/audit_route_security.php`: Unexecuted in Phase 1E (Prior execution verified in release baseline).
- `php tools/audit_production_readiness.php`: Unexecuted in Phase 1E (Prior execution verified in release baseline).
- `php tools/audit_modernization.php`: Unexecuted in Phase 1E (Prior execution verified in release baseline).
- Real-Browser Playwright E2E Suite (`npx playwright test`): Unexecuted in Phase 1E (Phase 1 is strictly AUDIT-ONLY).

---

## 9. Reconciled Totals Matrix

Every metadata dimension reconciles exactly with zero discrepancy:

| Reconciliation Dimension | Category Breakdown | Category Count | Reconciled Total |
| :--- | :--- | :--- | :--- |
| **Total Methods** | Public (86) + Private (6) + Protected (0) | 86 + 6 + 0 | **92** |
| **Method Types** | Static (23) + Instance (69) | 23 + 69 | **92** |
| **Domain Allocation** | Settings (6) + Catalog (11) + Concession (7) + Plan (6) + Print (6) + Report (12) + Invoice (22) + Payment (3) + Retained Legacy Expense (6) + Retained Legacy Payroll (3) + Overview Wrapper (1) + Disabled Bank Scroll (6) + Root Orchestrator (3) | 6 + 11 + 7 + 6 + 6 + 12 + 22 + 3 + 6 + 3 + 1 + 6 + 3 | **92** |
| **Implementation Ownership** | 8 Extracted Domain Services (73 implementations) + FeeService Retained Core (19 implementations) | 73 + 19 | **92 implementations**; façade exposes 86 methods after 67 public wrappers are retained |
| **Risk Profile** | Critical (8) + High (17) + Medium (29) + Low (38) | 8 + 17 + 29 + 38 | **92** |
| **Tenant Scoping** | Direct (67) + Constructor Setup (1) + Delegated (6) + Dormant Early Return (6) + Not Applicable (12) + Missing/Unsafe (0) | 67 + 1 + 6 + 6 + 12 + 0 | **92** |
| **Test Coverage Tiers** | Direct Behavioral (55) + Indirect Integration (10) + Static Contract (2) + Browser Route (11) + No Identified (14) | 55 + 10 + 2 + 11 + 14 | **92** |
| **Dormant Status** | Disabled Early Returns (6) + Active Functional (86) | 6 + 86 | **92** |
| **Call Site Invocations** | External Executable (293) + Internal Executable (48) + Reference-Only (21) + Unresolved Dynamic (0) | 293 + 48 + 21 + 0 | **362 total sites** (293 ext exec) |
| **External Integration Expressions** | Constructor Instantiations (5) + Static Calls (5) + Downstream Instance Calls (10) | 5 + 5 + 10 | **20 expressions** (across 5 services) |
| **Reconciliation Delta** | Verified across all dimensions | $\Delta = 0$ | **EXACT RECONCILIATION** |

---

## 10. Deterministic CLI Verification Commands & Reproduction Output

To enable independent verification without reliance on transient scratch scripts, the following self-contained commands can be executed directly in PowerShell from the repository root:

### 1. Verify Method Total, Visibility, and Modifiers (92 Methods)
```powershell
C:\xampp\php\php.exe -r "require 'includes/FeeService.php'; `$rc=new ReflectionClass('FeeService'); `$m=`$rc->getMethods(); `$pub=0;`$priv=0;`$stat=0; foreach(`$m as `$x){if(`$x->isPublic())`$pub++;if(`$x->isPrivate())`$priv++;if(`$x->isStatic())`$stat++;} echo 'Total: '.count(`$m).', Public: '.`$pub.', Private: '.`$priv.', Static: '.`$stat.', Instance: '.(count(`$m)-`$stat);"
```
**Terminal Output**:
```text
Total: 92, Public: 86, Private: 6, Static: 23, Instance: 69
```

### 2. Verify File Hash & Exact Line Count (7,556 Lines)
```powershell
powershell -Command "(Get-Content includes\FeeService.php).Length; (Get-FileHash -Algorithm SHA256 includes\FeeService.php).Hash"
```
**Terminal Output**:
```text
7556
FC6355AEC8B423CB990505CA0A666575348EACE073D5952EE0BC9E39DEA9ABD6
```

### 3. Self-Validating Contract Check for Domain Group Allocations (Fails Non-Zero on Error)
```powershell
C:\xampp\php\php.exe -r "require 'includes/FeeService.php'; `$rc=new ReflectionClass('FeeService'); `$methods=array_map(fn(`$m)=>`$m->getName(),`$rc->getMethods()); `$g=['Settings'=>['decryptApiKey','getFinanceSettings','getInstitutionFinanceSettings','saveFinanceSettings','saveVoucherBankSettings','saveChallanPrintSettings'],'Catalog'=>['classifyFeeCategory','getCategoryLabel','getCategoryMeta','getFeeHeads','saveFeeHead','ensureDefaultFeeHeads','getFeeStructures','saveStructure','updateStructure','deleteStructure','toggleStructure'],'Concession'=>['getConcessionPolicies','saveConcessionPolicy','toggleConcessionPolicy','deleteConcessionPolicy','getActiveConcessionPolicyForPlan','calculateConcessionAmount','allocateInvoiceDiscountToItems'],'Plan'=>['getFeePlans','getPlanDetails','savePlan','deletePlan','clonePlan','getFeePlanDetails'],'Print'=>['formatChallanSerial','getPrintChallanData','parseChallanCopies','numberToWords','convertSubNumberToWords','getBulkVoucherData'],'Report'=>['getPaymentReport','getReceivableAgingReport','getChallanRegisterReport','exportChallanRegisterCsv','getStudentInstallmentBalanceReport','exportStudentInstallmentBalanceCsv','getOtherFeeReport','exportOtherFeeCsv','getDailyCashCollectionReport','exportDailyCashCollectionCsv','getConcessionReport','exportConcessionCsv'],'Invoice'=>['getNextChallanSequenceNo','createInvoice','findInvoiceByRef','getInvoicesOverview','getBulkStudentCount','bulkGenerateInvoices','deleteInvoice','bulkDeleteInvoices','bulkMarkPaid','bulkGetTokens','resendInvoiceEmail','resendInvoiceSMS','normalizePhone','applyDiscount','splitMoney','splitInvoice','scanLateFees','applyLateFees','exportInvoicesCsv','getInvoicesForExport','getStudentPortalInvoices','searchStudents'],'Payment'=>['recordPayment','voidPayment','getStudentLedger'],'RetainedLegacyExpense'=>['addExpense','deleteExpense','getExpenses','getExpenseMetrics','getExpenseReport','exportExpensesCsv'],'RetainedLegacyPayroll'=>['recordSalary','voidSalary','getStaffBaseSalary'],'OverviewWrapper'=>['getFinanceOverviewReport'],'DisabledBankScroll'=>['uploadBankScroll','getBankScrollBatches','getBankScrollBatchDetails','getBankScrollBatchRows','postBankScrollRows','exportBankScrollExceptions'],'RootOrchestrator'=>['__construct','getDashboardMetrics','getDashboardData']]; `$assigned=[]; `$duplicates=[]; foreach(`$g as `$domain=>`$list){echo sprintf('%-23s: %2d\n',`$domain,count(`$list)); foreach(`$list as `$m){if(isset(`$assigned[`$m]))`$duplicates[]=`$m; `$assigned[`$m]=`$domain;}} `$assignedNames=array_keys(`$assigned); `$unassigned=array_diff(`$methods,`$assignedNames); `$unknown=array_diff(`$assignedNames,`$methods); if(!empty(`$duplicates)){fwrite(STDERR,'FAIL: Duplicate assignments: '.implode(', ',`$duplicates).PHP_EOL);exit(1);} if(!empty(`$unassigned)){fwrite(STDERR,'FAIL: Unassigned methods: '.implode(', ',`$unassigned).PHP_EOL);exit(1);} if(!empty(`$unknown)){fwrite(STDERR,'FAIL: Unknown methods: '.implode(', ',`$unknown).PHP_EOL);exit(1);} echo 'TOTAL ASSIGNED         : '.count(`$assignedNames).' / '.count(`$methods).' (0 Delta, 0 Duplicates, 0 Unassigned, 0 Unknown)'.PHP_EOL; exit(0);"
```
**Terminal Output**:
```text
Settings               :  6
Catalog                : 11
Concession             :  7
Plan                   :  6
Print                  :  6
Report                 : 12
Invoice                : 22
Payment                :  3
RetainedLegacyExpense  :  6
RetainedLegacyPayroll  :  3
OverviewWrapper        :  1
DisabledBankScroll     :  6
RootOrchestrator       :  3
TOTAL ASSIGNED         : 92 / 92 (0 Delta, 0 Duplicates, 0 Unassigned, 0 Unknown)
```

### 4. Verify Exhaustive Transitive Tables in `FinanceOverviewService.php` (8 Tables)
```powershell
C:\xampp\php\php.exe -r "`$c=file_get_contents('includes/FinanceOverviewService.php'); `$tokens=token_get_all(`$c); `$sql=''; foreach(`$tokens as `$t){if(is_array(`$t)&&(`$t[0]===T_CONSTANT_ENCAPSED_STRING||`$t[0]===T_ENCAPSED_AND_WHITESPACE))`$sql.=' '.`$t[1];} preg_match_all('/\b(?:FROM|JOIN)\s+([a-zA-Z0-9_]+)/i',`$sql,`$m); `$tables=array_unique(`$m[1]); sort(`$tables); echo implode(', ', `$tables);"
```
**Terminal Output**:
```text
accounting_ledger_entries, accounting_voucher_types, accounting_vouchers, expenses, fee_invoices, fee_payments, staff_payroll_items, staff_payroll_runs
```

### 5. Dynamic Discovery of All External Classes Used via `new` or `::` (No Hard-Coded Class Allowlist)
```powershell
C:\xampp\php\php.exe -r "`$tokens=token_get_all(file_get_contents('includes/FeeService.php')); `$builtin=['self','static','parent','DateTime','DateTimeImmutable','DateTimeZone','Exception','RuntimeException','mysqli']; `$calls=[]; `$cnt=count(`$tokens); for(`$i=0;`$i<`$cnt;`$i++){`$t=`$tokens[`$i]; if(is_array(`$t)&&`$t[0]===T_STRING&&!in_array(`$t[1],`$builtin)){`$k=`$i+1; while(`$k<`$cnt&&is_array(`$tokens[`$k])&&`$tokens[`$k][0]===T_WHITESPACE)`$k++; if(`$k<`$cnt&&is_array(`$tokens[`$k])&&`$tokens[`$k][0]===T_DOUBLE_COLON){`$m=`$k+1; while(`$m<`$cnt&&is_array(`$tokens[`$m])&&`$tokens[`$m][0]===T_WHITESPACE)`$m++; if(`$m<`$cnt&&is_array(`$tokens[`$m])&&`$tokens[`$m][0]===T_STRING){`$calls[]=sprintf('Line %4d: %s::%s',`$t[2],`$t[1],`$tokens[`$m][1]);}}} if(is_array(`$t)&&`$t[0]===T_NEW){`$k=`$i+1; while(`$k<`$cnt&&is_array(`$tokens[`$k])&&`$tokens[`$k][0]===T_WHITESPACE)`$k++; if(`$k<`$cnt&&is_array(`$tokens[`$k])&&`$tokens[`$k][0]===T_STRING&&!in_array(`$tokens[`$k][1],`$builtin)){`$calls[]=sprintf('Line %4d: new %s',`$t[2],`$tokens[`$k][1]);}}} echo 'Dynamically discovered '.count(`$calls).' external service integration call sites/instantiations:'.PHP_EOL; foreach(`$calls as `$call){echo ' - '.`$call.PHP_EOL;}"
```
**Terminal Output**:
```text
Dynamically discovered 10 external service integration call sites/instantiations:
 - Line  801: StudentService::derivePlanShortCode
 - Line 1140: EmailService::sendFeeInvoice
 - Line 1294: new DaybookService
 - Line 1303: EmailService::sendPaymentConfirmation
 - Line 1411: new DaybookService
 - Line 2318: ExamPolicyService::resolveBoardLabel
 - Line 2957: new DaybookService
 - Line 5964: new DaybookService
 - Line 6018: EmailService::sendFeeInvoice
 - Line 7553: new FinanceOverviewService
```
*(Plus 10 downstream instance method invocations on `$daybookService` and `$financeOverviewService` objects: lines 1295, 1412, 2958, 2960, 2961, 2962, 2963, 2964, 5966, 7554 = exactly 20 total external service integration expressions).*

---

## 11. Independent Phase 1 Approval

```text
================================================================================
VERDICT: APPROVED AS INVENTORY BASELINE FOR CONTROLLED PHASE 2.1 ONLY.
================================================================================
All 6 Phase 1E Blocking Findings have been systematically resolved:
1. 9 direct legacy implementations (6 expense + 3 payroll) are recognized as full direct
   SQL methods inside FeeService.php rather than mislabeled as external delegated wrappers.
   FinanceOverviewService::getFinanceOverviewReport is verified as the sole external wrapper.
2. Contract divergences between legacy methods and ExpenseService/PayrollService are
   formally documented; direct delegation is confirmed unsafe without dedicated parity mapping.
3. Architecture conservatively retains 19 implementation-bearing methods in FeeService
   alongside 67 backward-compatible public wrappers (86 façade methods total), while
   73 implementations move to the 8 domain services, including 6 private helpers.
4. Dependency graph count contradiction resolved: heading, Mermaid diagram, numbered edge
   list, and summary table agree on exactly 8 external cross-module integration edges.
5. Dynamic unconstrained token-stream discovery scanner replaces hard-coded class allowlist.
6. External call metric standardized: partitioned into 10 direct constructor/static call
   sites and 10 instance method invocations (20 total external integration expressions).
Baseline FeeService.php SHA-256 remains FC6355AEC8B423CB990505CA0A666575348EACE073D5952EE0BC9E39DEA9ABD6.
Exact line count verified: 7,556 lines.
Independent contract check: 92 source methods, 92 assigned, 0 duplicate, 0 unassigned,
0 unknown. Phase 2 approval is limited to one extraction slice followed by verification.
Zero application code modified, zero service classes created, zero methods moved.
================================================================================
```

---

## 12. Phase 2.1 Execution Results: FeeSettingsService Extraction

**Execution Date**: 2026-09-13
**Status**: **COMPLETED, INDEPENDENTLY REVIEWED, AND VERIFIED**
**Extracted Service**: [`includes/FeeSettingsService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeeSettingsService.php)
**Dedicated Test Suite**: [`tests/test_fee_settings_service_extraction.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_settings_service_extraction.php)

### 1. Extracted Implementations (6 Methods)
The following 6 methods were extracted with 100% fidelity from `FeeService` into `FeeSettingsService`:
1. `decryptApiKey(?string $encrypted): string`
2. `getFinanceSettings(): array`
3. `getInstitutionFinanceSettings(): array`
4. `saveFinanceSettings(array $params, array $files = []): array`
5. `saveVoucherBankSettings(array $params, array $files = []): array`
6. `saveChallanPrintSettings(array $params): array`

All 6 methods remain in `FeeService` as one-line delegation wrappers preserving exact public signatures, parameter names, types, defaults, return types, and transaction/tenant boundaries.

### 2. Cache Ownership Migration
- Ownership of `$financeSettingsCache` migrated from `FeeService` to `FeeSettingsService`.
- Removed from `FeeService` after proving 0 other methods referenced it.
- Confirmed static and strictly institution-keyed across multiple service instances.

### 3. File Metrics & Method Counts
- **FeeService Line Count**:
  - Before: `7,556 lines` (7,557 with final newline)
  - After: `7,319 lines` ($\Delta = -237$ lines extracted)
- **FeeSettingsService Line Count**: `307 lines`
- **FeeService Method Count**:
  - Before: `92 methods`
  - After: `92 methods` ($\Delta = 0$; all 6 methods retained as pure forwarding wrappers)
- **FeeService Properties**:
  - Before: 4 properties + 1 static cache
  - After: 5 properties (`mysqli $conn`, `int $institutionId`, `?int $activeSessionId`, `DateTimeZone $instTz`, `FeeSettingsService $settingsService`); 0 static cache

### 4. Verification Suite Results
| Test Suite | Command | Exit Code | Pass / Fail Totals | Status |
|:---|:---|:---:|:---:|:---:|
| Syntax Check (Extracted Service) | `php -l includes/FeeSettingsService.php` | `0` | 0 Syntax Errors | **PASS** |
| Syntax Check (Façade Core) | `php -l includes/FeeService.php` | `0` | 0 Syntax Errors | **PASS** |
| Syntax Check (Extraction Test) | `php -l tests/test_fee_settings_service_extraction.php` | `0` | 0 Syntax Errors | **PASS** |
| Phase 2.1 Extraction Test Suite | `php tests/test_fee_settings_service_extraction.php` | `0` | **120 Passed, 0 Failed** | **PASS** |
| Finance Settings Consolidation Suite | `php tests/test_finance_settings_consolidation.php` | `0` | **94 Passed, 0 Failed** | **PASS** |
| Finance Reconciliation & Lifecycle Suite | `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **13 Cases Passed, 0 Failed** | **PASS** |

### 5. Independent Review Corrections
- Removed an unnecessary file-level `security.php` include; the original methods retain their branch-local includes, preserving the prior loading behavior.
- Restored the original `FeeService::decryptApiKey` exception log identifier so operational log matching remains backward compatible.
- Made the extraction test's property check require the five Phase 2.1 properties without asserting that no later domain-service properties may be added.
- Re-ran all syntax and targeted behavioral suites after these corrections. No remaining Phase 2.1 findings were identified.

```text
================================================================================
VERDICT: PHASE 2.1 APPROVED. PHASE 2.2 MAY BEGIN UNDER THE SAME CONTROLLED REVIEW PROCESS.
================================================================================
```

---

## 13. Phase 2.2 Execution Results: FeeCatalogService Extraction

**Execution Date**: 2026-09-13
**Status**: **COMPLETED, INDEPENDENTLY REVIEWED, AND VERIFIED**
**Extracted Service**: [`includes/FeeCatalogService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeeCatalogService.php)
**Dedicated Test Suite**: [`tests/test_fee_catalog_service_extraction.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_catalog_service_extraction.php)

### 1. Extracted Implementations (11 Methods)
The following 11 methods were extracted from `FeeService` into `FeeCatalogService`; signatures and established successful-path behavior remain compatible, with the fail-closed correction documented below:
1. `public static function classifyFeeCategory(string $title): string`
2. `public static function getCategoryLabel(string $categoryType, ?string $boardLabel = null): string`
3. `public static function getCategoryMeta(string $categoryType, ?string $boardLabel = null): array`
4. `public function getFeeHeads(?string $category = null, bool $activeOnly = true): array`
5. `public function saveFeeHead(string $title, ?string $category = null, float $defaultAmount = 0.0, ?string $code = null, ?string $description = null): array`
6. `public function ensureDefaultFeeHeads(): void`
7. `public function getFeeStructures(): array`
8. `public function saveStructure(string $title, float $amount, string $frequency, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array`
9. `public function updateStructure(int $id, string $title, float $amount, string $frequency, string $category, string $description, ?string $className, ?int $deptId, ?int $techId, string $userEmail): array`
10. `public function deleteStructure(int $id, string $userEmail): array`
11. `public function toggleStructure(int $id): array`

All 11 methods remain in `FeeService` as pure one-line compatibility wrappers (3 static methods delegating statically to `FeeCatalogService`, 8 instance methods delegating to `$this->catalogService`). Exact parameter names, types, defaults, return types, and tenant scoping are fully preserved.

### 2. Architecture & Intra-Domain Resolution
- `FeeCatalogService` constructor requires `(mysqli $conn, int $institutionId)`.
- Internal calls between extracted methods (`saveFeeHead` calling `self::classifyFeeCategory($title)`, `getCategoryMeta` calling `self::getCategoryLabel($categoryType, $boardLabel)`) resolve locally within `FeeCatalogService` without circular calls back to `FeeService`.
- No new external dependencies or migrations were introduced. `audit_helpers.php` is the extracted service's explicit dependency for `logAdminAction`.

### 3. File Metrics & Method Counts
- **FeeService Line Count**:
  - Before: `7,319 lines`
  - After: `7,082 lines` ($\Delta = -237$ lines)
- **FeeCatalogService Line Count**: `365 lines`
- **FeeService Method Count**:
  - Before: `92 methods`
  - After: `92 methods` ($\Delta = 0$; all 11 methods retained as pure forwarding wrappers)
- **FeeService Properties**:
  - Retains Phase 2.1 property: `private FeeSettingsService $settingsService`
  - Adds Phase 2.2 property: `private FeeCatalogService $catalogService` (initialized in constructor)
- **Files Changed**:
  - Created: `includes/FeeCatalogService.php` (365 lines)
  - Created: `tests/test_fee_catalog_service_extraction.php` (357 lines)
  - Modified: `includes/FeeService.php` (7,082 lines)
  - Modified: `fee_service_split_manifest.md` (Appended Section 13)

### 4. Verification Suite Results
| Test Suite | Command | Exit Code | Pass / Fail Totals | Status |
|:---|:---|:---:|:---:|:---:|
| Syntax Check (Extracted Service) | `php -l includes/FeeCatalogService.php` | `0` | 0 Syntax Errors | **PASS** |
| Syntax Check (Façade Core) | `php -l includes/FeeService.php` | `0` | 0 Syntax Errors | **PASS** |
| Syntax Check (Extraction Test) | `php -l tests/test_fee_catalog_service_extraction.php` | `0` | 0 Syntax Errors | **PASS** |
| Phase 2.2 Extraction Test Suite | `php tests/test_fee_catalog_service_extraction.php` | `0` | **289 Passed, 0 Failed** | **PASS** |
| Fee Heads Report & Catalog Sync Suite | `php tests/test_fee_heads_report.php` | `0` | **16 Passed, 0 Failed** | **PASS** |
| Plan Short Code & Deduplication Suite | `php tests/test_plan_short_code_and_deduplication.php` | `0` | **17 Passed, 0 Failed** | **PASS** |
| Finance Reconciliation & Lifecycle Suite | `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **13 Cases Passed, 0 Failed** | **PASS** |
| Phase 2.1 Extraction Test Suite (Regression) | `php tests/test_fee_settings_service_extraction.php` | `0` | **120 Passed, 0 Failed** | **PASS** |
| Fee Salary Route Retirement Suite | `php tests/test_fee_salary_route_retirement.php` | `0` | **5 Passed, 0 Failed** | **PASS** |

### 5. Deviations or Unresolved Concerns
- **Zero deviations**: All 11 method signatures, parameter names, types, and defaults match Reflection 1:1.
- **Zero business logic changes**: SQL queries, bindings, transactions, audit logs, and multi-tenant scoping logic moved intact.
- **Independent review correction**: Removed an ineffective no-op direct-execution guard from `FeeCatalogService`.
- **Fail-closed correction**: Foreign-tenant or missing structure IDs now return an error for update, delete, and toggle operations. They no longer report false success or create misleading update/delete audit entries when no tenant-owned row exists.
- **Test correction**: Tenant-isolation coverage now verifies error responses and absence of misleading foreign-tenant audit entries, in addition to verifying that data remains unchanged.
- **Fixture correction**: Replaced the nonexistent `audit_logs` teardown target with the actual `admin_logs` table and removed 16 orphaned `DEV_TEST_Cat_*` audit rows left by earlier runs.
- **No unresolved Phase 2.2 concerns**: All 11 compatibility wrappers contain zero SQL or business logic. All listed suites pass with 0 failures.

```text
================================================================================
STATUS: PHASE 2.2 APPROVED. PHASE 2.3 MAY BEGIN UNDER THE SAME CONTROLLED REVIEW PROCESS.
================================================================================
```

---

## 14. Phase 2.3 Execution Results: FeeConcessionService Extraction

**Execution Date**: 2026-09-13
**Status**: **COMPLETED, INDEPENDENTLY REVIEWED, AND VERIFIED**
**Extracted Service**: [`includes/FeeConcessionService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeeConcessionService.php)
**Dedicated Test Suite**: [`tests/test_fee_concession_service_extraction.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_concession_service_extraction.php)

### 1. Extracted Implementations (7 Methods)
The following 7 methods were extracted from `FeeService` into `FeeConcessionService`; signatures and established behavior remain compatible, with the monetary boundary correction documented below:
1. `public function getConcessionPolicies(bool $activeOnly = false): array`
2. `public function saveConcessionPolicy(int $feePlanId, string $name, string $discountType, float $discountValue, string $reason, bool $isActive = true, ?int $policyId = null): array`
3. `public function toggleConcessionPolicy(int $policyId): array`
4. `public function deleteConcessionPolicy(int $policyId): array`
5. `public function getActiveConcessionPolicyForPlan(int $feePlanId): ?array`
6. `public function calculateConcessionAmount(float $grossAmount, array $policy): float`
7. `public function allocateInvoiceDiscountToItems(int $invoiceId, float $discountAmount): void`

### 2. Public / Private Wrapper Strategy
- **4 Public Facade Methods**: `getConcessionPolicies`, `saveConcessionPolicy`, `toggleConcessionPolicy`, and `deleteConcessionPolicy` remain `public` compatibility wrappers on `FeeService`.
- **3 Private Helper Methods**: `getActiveConcessionPolicyForPlan`, `calculateConcessionAmount`, and `allocateInvoiceDiscountToItems` remain `private` delegation wrappers on `FeeService` because unextracted invoice methods (`createInvoice()`, `generateBulkInvoices()`, `applyConcession()`) invoke them internally.
- On `FeeConcessionService`, all 7 methods are `public` instance methods to allow facade delegation.
- `FeeService` wrappers contain zero SQL, calculations, loops, transactions, or business rules.
- Method count on `FeeService` remains strictly **92 methods**.

### 3. File Metrics & Method Counts
- **FeeService Line Count**:
  - Before Phase 2.3: `7,082 lines`
  - After Phase 2.3: `6,929 lines` ($\Delta = -153$ lines)
- **FeeConcessionService Line Count**: `256 lines`
- **Test File Line Count**: `501 lines` (`tests/test_fee_concession_service_extraction.php`)
- **FeeService Method Count**:
  - Before: `92 methods`
  - After: `92 methods` ($\Delta = 0$)
- **FeeService Properties**:
  - Retains Phase 2.1 property: `private FeeSettingsService $settingsService`
  - Retains Phase 2.2 property: `private FeeCatalogService $catalogService`
  - Adds Phase 2.3 property: `private FeeConcessionService $concessionService` (initialized in constructor)
- **Files Changed**:
  - Created: `includes/FeeConcessionService.php` (256 lines)
  - Created: `tests/test_fee_concession_service_extraction.php` (501 lines)
  - Modified: `includes/FeeService.php` (6,929 lines)
  - Modified: `tests/test_foxpro_concession_import.php` (portable live-source resolution and honest optional-fixture reporting)
  - Modified: `fee_service_split_manifest.md` (Appended Section 14)

### 4. Verification Suite Results
| Test Suite | Command | Exit Code | Pass / Fail Totals | Status |
|:---|:---|:---:|:---:|:---:|
| Syntax Check (Extracted Service) | `php -l includes/FeeConcessionService.php` | `0` | 0 Syntax Errors | **PASS** |
| Syntax Check (Façade Core) | `php -l includes/FeeService.php` | `0` | 0 Syntax Errors | **PASS** |
| Syntax Check (Extraction Test) | `php -l tests/test_fee_concession_service_extraction.php` | `0` | 0 Syntax Errors | **PASS** |
| Phase 2.3 Extraction Test Suite | `php tests/test_fee_concession_service_extraction.php` | `0` | **193 Passed, 0 Failed** | **PASS** |
| Finance Reconciliation & Lifecycle Suite | `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **13 Cases Passed, 0 Failed** | **PASS** |
| Fee Reports Legacy Parity Suite | `php tests/test_fee_reports_legacy_parity.php` | `0` | **15 Passed, 0 Failed** | **PASS** |
| Plan Short Code & Deduplication Suite | `php tests/test_plan_short_code_and_deduplication.php` | `0` | **17 Passed, 0 Failed** | **PASS** |
| Fee Heads Report & Catalog Sync Suite | `php tests/test_fee_heads_report.php` | `0` | **16 Passed, 0 Failed** | **PASS** |
| Phase 2.1 Extraction Test Suite (Regression) | `php tests/test_fee_settings_service_extraction.php` | `0` | **120 Passed, 0 Failed** | **PASS** |
| Phase 2.2 Extraction Test Suite (Regression) | `php tests/test_fee_catalog_service_extraction.php` | `0` | **289 Passed, 0 Failed** | **PASS** |
| FoxPro Concession Import Suite | `php tests/test_foxpro_concession_import.php` | `0` | **3 Passed, 0 Failed, 11 Skipped** (optional institution-1 import fixture absent) | **PASS WITH EXPLICIT SKIPS** |

### 5. Deviations, Inherited Defects & Unresolved Concerns
- **Signature compatibility**: All 7 method names, parameter names, types, defaults, return types, and FeeService wrapper visibilities match the approved inventory.
- **Independent monetary correction**: `calculateConcessionAmount()` now clamps its result to at least `0.0`, preventing a negative discount when a positive gross value is below one cent. A permanent regression assertion covers this boundary.
- **FoxPro source correction**: The test now resolves `FOXPRO_SOURCE_DIR` or the current Windows user's `Desktop\jinnah` directory. The real source at `C:\Users\Anique Ali\Desktop\jinnah` completed its dry run and detected the expected concession tiers.
- **Optional fixture honesty**: Institution-1 imported-policy and invoice assertions are explicitly skipped when that optional execute-mode fixture is absent. No import was executed against institution 1. Isolated Phase 2.3 and lifecycle suites cover policy persistence and invoice concession behavior.
- **No unresolved Phase 2.3 extraction concerns**: All 7 compatibility wrappers contain zero SQL, calculations, or business logic. All extraction and core regression suites pass with 0 failures.

```text
================================================================================
STATUS: PHASE 2.3 APPROVED. PHASE 2.4 MAY BEGIN UNDER THE SAME CONTROLLED REVIEW PROCESS.
================================================================================
```

---

## 15. Phase 2.4 Execution Results: FeePlanService Extraction

**Execution Date**: 2026-09-13
**Status**: **COMPLETED, INDEPENDENTLY REVIEWED, AND VERIFIED**
**Extracted Service**: [`includes/FeePlanService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeePlanService.php)
**Dedicated Test Suite**: [`tests/test_fee_plan_service_extraction.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_plan_service_extraction.php)

### 1. Extracted Implementations (6 Methods)
The following 6 methods were extracted from `FeeService` into `FeePlanService`; signatures, parameters, variadic conventions, and established successful-path behavior remain 100% compatible:
1. `public function getFeePlans(): array`
2. `public function getPlanDetails(int $id): array`
3. `public function savePlan(int $planId, string $name, string $planType, string $description, ?string $appliesClass, ?int $deptId, ?int $techId, ?int $planSessionId, array $itemLabels, array $itemAmounts, ...$extraArgs): array`
4. `public function deletePlan(int $id, string $userEmail): array`
5. `public function clonePlan(int $sourceId, int $targetSessionId, string $newName, string $userEmail): array`
6. `public function getFeePlanDetails(int $planId): array`

All 6 methods remain in `FeeService` as pure compatibility wrappers delegating to `$this->planService`. Exact parameter names, types, order, defaults, return types, and variadic argument handling are strictly preserved.

### 2. Architecture & Service Dependency Injection
- `FeePlanService` constructor requires:
  ```php
  public function __construct(
      mysqli $conn,
      int $institutionId,
      FeeCatalogService $catalogService
  )
  ```
- **Dependency Injection**: `FeePlanService` receives the existing `$this->catalogService` instance passed directly from `FeeService::__construct`.
- **Intra-Domain Catalog Queries**: Internal catalog lookups inside `FeePlanService` (in `getPlanDetails` and `getFeePlanDetails`) execute locally via `$this->catalogService->getFeeHeads()`, avoiding circular calls back to `FeeService`.
- **Short-Code Derivation**: `StudentService::derivePlanShortCode` integration is kept optional via `class_exists('StudentService') && method_exists('StudentService', 'derivePlanShortCode')` with no eager `StudentService` include introduced.
- **Short-Code Precedence**: An explicit `short_code` passed in `$extraArgs[7]` under the modern convention maintains strict precedence over derived short codes.
- **Transaction Boundaries**: `savePlan` and `clonePlan` maintain strict transactional boundaries (`begin_transaction`, `commit`, `rollback`) ensuring failed operations leave no partial plans or orphaned items.
- **Plan Item Attributes**: Full preservation of `installment_no`, `academic_year_no`, `skip_for_direct_entry`, `notes`, `is_mandatory`, `fee_head_id`, item ordering, and total amount rollups.

### 3. savePlan Variadic Compatibility Contract
`savePlan` fully supports both modern and legacy calling conventions:
- **Modern Convention** (when `count($extraArgs) >= 6`):
  - `$extraArgs[0]`: `array $installmentNos = []`
  - `$extraArgs[1]`: `array $academicYearNos = []`
  - `$extraArgs[2]`: `array $skipForDirectEntry = []`
  - `$extraArgs[3]`: `array $itemNotes = []`
  - `$extraArgs[4]`: `array $isMandatory = []`
  - `$extraArgs[5]`: `string $userEmail = ''`
  - `$extraArgs[6]`: `array $feeHeadIds = []`
  - `$extraArgs[7]`: `?string $shortCode = null`
- **Legacy Convention** (when `count($extraArgs) < 6`):
  - `$extraArgs[0]`: `array $itemNotes = []`
  - `$extraArgs[1]`: `array $itemMandatory = []`
  - `$extraArgs[2]`: `string $userEmail = ''`
  - Installment, academic-year, direct-entry, fee-head, and explicit short-code values remain at their initialized defaults.

### 4. File Metrics & Method Counts
- **FeeService Line Count**:
  - Before Phase 2.4: `6,929 lines`
  - After Phase 2.4: `6,625 lines` ($\Delta = -304$ lines)
- **FeePlanService Line Count**: `497 lines`
- **Test File Line Count**: `625 lines` (`tests/test_fee_plan_service_extraction.php`)
- **FeeService Method Count**:
  - Before: `92 declared methods`
  - After: `92 declared methods` (`86 public`, `6 non-public`; $\Delta = 0$; all 6 methods retained as pure forwarding wrappers)
- **FeeService Properties**:
  - Retains Phase 2.1 property: `private FeeSettingsService $settingsService`
  - Retains Phase 2.2 property: `private FeeCatalogService $catalogService`
  - Retains Phase 2.3 property: `private FeeConcessionService $concessionService`
  - Adds Phase 2.4 property: `private FeePlanService $planService` (initialized in constructor)
- **Files Changed**:
  - Created: `includes/FeePlanService.php` (497 lines)
  - Created: `tests/test_fee_plan_service_extraction.php` (625 lines)
  - Modified: `includes/FeeService.php` (6,625 lines)
  - Modified: `fee_service_split_manifest.md` (Appended Section 15)

### 5. Verification Suite Results
| Test Suite | Command | Exit Code | Pass / Fail Totals | Status |
|:---|:---|:---:|:---:|:---:|
| Syntax Check (Extracted Service) | `php -l includes/FeePlanService.php` | `0` | 0 Syntax Errors | **PASS** |
| Syntax Check (Façade Core) | `php -l includes/FeeService.php` | `0` | 0 Syntax Errors | **PASS** |
| Syntax Check (Extraction Test) | `php -l tests/test_fee_plan_service_extraction.php` | `0` | 0 Syntax Errors | **PASS** |
| Phase 2.4 Extraction Test Suite | `php tests/test_fee_plan_service_extraction.php` | `0` | **216 Passed, 0 Failed** | **PASS** |
| Plan Short Code & Deduplication Suite | `php tests/test_plan_short_code_and_deduplication.php` | `0` | **17 Passed, 0 Failed** | **PASS** |
| Finance Reconciliation & Lifecycle Suite | `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **13 Cases Passed, 0 Failed** | **PASS** |
| Fee Heads Report & Catalog Sync Suite | `php tests/test_fee_heads_report.php` | `0` | **16 Passed, 0 Failed** | **PASS** |
| Fee Reports Legacy Parity Suite | `php tests/test_fee_reports_legacy_parity.php` | `0` | **15 Passed, 0 Failed** | **PASS** |
| Fee Department Programs Suite | `php tests/test_fee_department_programs.php` | `0` | **1 Passed, 0 Failed** | **PASS** |
| Fee Report Totals Suite | `php tests/test_fee_report_totals.php` | `0` | **1 Passed, 0 Failed** | **PASS** |
| Phase 2.1 Extraction Test Suite (Regression) | `php tests/test_fee_settings_service_extraction.php` | `0` | **120 Passed, 0 Failed** | **PASS** |
| Phase 2.2 Extraction Test Suite (Regression) | `php tests/test_fee_catalog_service_extraction.php` | `0` | **289 Passed, 0 Failed** | **PASS** |
| Phase 2.3 Extraction Test Suite (Regression) | `php tests/test_fee_concession_service_extraction.php` | `0` | **193 Passed, 0 Failed** | **PASS** |
| FoxPro Concession Import Suite | `php tests/test_foxpro_concession_import.php` | `0` | **3 Passed, 0 Failed, 11 Skipped** (optional fixture absent) | **PASS WITH EXPLICIT SKIPS** |

### 6. Independent Review Corrections & Security Result
Independent review found three real fail-closed defects and one inaccurate manifest contract. They were corrected before approval:
1. **`deletePlan` false success and misleading audit fixed**: The service now rejects nonexistent or foreign plan IDs, requires exactly one affected row, and writes no success audit entry when nothing was deleted.
2. **`clonePlan` target-session isolation fixed**: The target academic session must belong to the active institution before the clone is inserted.
3. **`savePlan` associated-entity isolation fixed**: Supplied academic session, department, and technology IDs are validated against the active institution. A supplied technology must also belong to the supplied department.
4. **Variadic contract documentation fixed**: The modern convention uses index 5 for user email, index 6 for fee-head IDs, and index 7 for explicit short code. The legacy convention uses indices 0-2 for notes, mandatory flags, and user email.

The dedicated extraction suite now asserts these rejection paths directly instead of recording active defects as acceptable test outcomes. No unresolved Phase 2.4 extraction or tenant-isolation concern remains in the reviewed scope.

```text
================================================================================
STATUS: PHASE 2.4 APPROVED. PHASE 2.5 MAY BEGIN UNDER THE SAME CONTROLLED REVIEW PROCESS.
================================================================================
```

---

## 16. Phase 2.5 Execution Results: FeePrintService Extraction

**Execution Date**: 2026-09-13
**Status**: **COMPLETED, INDEPENDENTLY REVIEWED, AND VERIFIED**
**Extracted Service**: [`includes/FeePrintService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeePrintService.php)
**Dedicated Test Suite**: [`tests/test_fee_print_service_extraction.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_print_service_extraction.php)

### 1. Extracted Implementations & Signatures (6 Methods)

The following six method implementations were extracted from `includes/FeeService.php` into `includes/FeePrintService.php`:

1. `public static function formatChallanSerial(array $row, string $pattern): string`
2. `public function getPrintChallanData(string $token, ?int $studentId, bool $isStudentRole, array $institution = []): ?array`
3. `public static function parseChallanCopies(?string $raw): array`
4. `public static function numberToWords(float $number, string $currencyName = 'PKR'): string`
5. `private static function convertSubNumberToWords(int $number, array $dictionary): string`
6. `public static function getBulkVoucherData(mysqli $conn, int $instId, array $tokens, array $institution, ?int $studentId = null, bool $isStudentRole = false): array`

All public façade methods in `FeeService` preserve exact signatures, argument names, types, defaults, static/instance status, and return types, delegating as pure wrappers with zero SQL, formatting, or business logic:
- `FeeService::formatChallanSerial` (private static wrapper delegating to `FeePrintService::formatChallanSerial`)
- `FeeService::getPrintChallanData` (public instance wrapper delegating to `$this->printService->getPrintChallanData`)
- `FeeService::parseChallanCopies` (public static wrapper delegating to `FeePrintService::parseChallanCopies`)
- `FeeService::numberToWords` (public static wrapper delegating to `FeePrintService::numberToWords`)
- `FeeService::convertSubNumberToWords` is removed because it is a private implementation detail now owned solely by `FeePrintService`.
- `FeeService::getBulkVoucherData` (public static wrapper delegating to `FeePrintService::getBulkVoucherData`)

### 2. Dependency & Visibility Decisions

1. **Manifest Contradiction Resolution (`formatChallanSerial`)**:
   - The original manifest proposed `formatChallanSerial()` as private in `FeePrintService`, but Phase 2.6 requires `FeeReportService` (`getChallanRegisterReport`, `getDailyCashCollectionReport`) to consume it.
   - **Resolution**: `FeePrintService::formatChallanSerial()` is declared `public static` so `FeeReportService` can reuse it directly without reflection or back-delegation.
   - `FeeService::formatChallanSerial()` is retained as `private static` compatibility wrapper so internal `FeeService` methods still resolve cleanly.
2. **Sub-Number Word Converter (`convertSubNumberToWords`)**:
   - `FeePrintService::convertSubNumberToWords()` remains `private static` inside `FeePrintService` as an internal implementation detail of `numberToWords()`.
   - Independent review removed the duplicated implementation from `FeeService`. Earlier extraction tests now protect the stable 86-method public API instead of freezing movable private helpers.
3. **Public API Invariance**:
   - Total public methods on `FeeService` remains strictly **86**.
   - Private helpers on `FeeService` now total **5** (`getActiveConcessionPolicyForPlan`, `calculateConcessionAmount`, `allocateInvoiceDiscountToItems`, `formatChallanSerial`, `splitMoney`).

### 3. File Metrics & Method Counts

- **FeeService Line Count**:
  - Before Phase 2.5: `6,625 lines`
  - After Phase 2.5 independent review: `6,301 lines` ($\Delta = -324$ lines)
- **FeePrintService Line Count**: `448 lines`
- **Test File Line Count**: `482 lines` (`tests/test_fee_print_service_extraction.php`)
- **FeeService Method Count**:
  - Declared methods: `91` (`86 public`, `5 private`; $\Delta = -1$ private helper, public API unchanged)
- **FeePrintService Method Count**:
  - Total methods: `7` (`6 public`: `__construct`, `formatChallanSerial`, `parseChallanCopies`, `numberToWords`, `getPrintChallanData`, `getBulkVoucherData`; `1 private`: `convertSubNumberToWords`)
- **FeeService Property Additions**:
  - Retains Phase 2.1 property: `private FeeSettingsService $settingsService`
  - Retains Phase 2.2 property: `private FeeCatalogService $catalogService`
  - Retains Phase 2.3 property: `private FeeConcessionService $concessionService`
  - Retains Phase 2.4 property: `private FeePlanService $planService`
  - Adds Phase 2.5 property: `private FeePrintService $printService` (initialized in constructor)
- **Files Changed**:
  - Created: `includes/FeePrintService.php` (448 lines)
  - Created: `tests/test_fee_print_service_extraction.php` (482 lines)
  - Modified: `includes/FeeService.php` (6,301 lines)
  - Modified: `tests/test_endpoint_security_guards.php` (followed query static check into `FeePrintService.php`)
  - Modified: Phase 2.1-2.4 extraction tests (public API count replaces obsolete total/private method count)
  - Modified: `fee_service_split_manifest.md` (appended Section 16)

### 4. Executed Verification Commands & Truthful Results

| Verification Command | Exit Code | Totals / Output | Status |
|:---|:---:|:---|:---:|
| `php -l includes/FeePrintService.php` | `0` | No syntax errors detected | **PASS** |
| `php -l includes/FeeService.php` | `0` | No syntax errors detected | **PASS** |
| `php -l tests/test_fee_print_service_extraction.php` | `0` | No syntax errors detected | **PASS** |
| `php tests/test_fee_print_service_extraction.php` | `0` | **174 Passed, 0 Failed** | **PASS** |
| `php tests/test_portals_and_printables_hardening.php` | `0` | All 10 functional portal and printable assertions verified | **PASS** |
| `php tests/test_endpoint_security_guards.php` | `0` | Endpoint security guard checks passed | **PASS** |
| `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **13 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_reports_legacy_parity.php` | `0` | **15 Passed, 0 Failed** | **PASS** |
| `php tests/test_plan_short_code_and_deduplication.php` | `0` | **17 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_settings_service_extraction.php` | `0` | **120 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_catalog_service_extraction.php` | `0` | **289 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_concession_service_extraction.php` | `0` | **193 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_plan_service_extraction.php` | `0` | **216 Passed, 0 Failed** | **PASS** |
| `php tests/test_staff_payroll_and_messaging_hardening.php` | `0` | All 13 functional cases passed | **PASS** |
| `git diff --check` | `0` | No whitespace errors; informational LF-to-CRLF warnings only | **PASS** |

### 5. FoxPro Comparison & Parity Evidence

Inspected read-only FoxPro files in `C:\Users\Anique Ali\Desktop\jinnah`:
- **`ntoword.PRG`**:
  - FoxPro implementation converts numeric amounts into words with scale support (`HUNDRED`, `THOUSAND`, `MILLION`).
  - Implements fractional paisa handling: `IF VAL(D)>0 ... psa=' AND PAISA ' + out`.
  - Concludes with terminal suffix: `RVALUE = output + psa + ' ONLY'`.
  - Confirms semantic parity with `FeePrintService::numberToWords()` for integer words, decimal paisa words, and the terminal `Only` suffix. The modern method intentionally adds a configurable currency prefix and title-case punctuation; for example, `1250.50` becomes `PKR One Thousand, Two Hundred and Fifty and Fifty Paisa Only`.
- **`voucher.FRT` / `voucher.frx`**:
  - Report layout definitions establish multi-copy challan prints with distinct copy headers: `For Student`, `For Bank`.
  - Contains institutional bank particulars: `Habib Bank ST-1`, `Collection Account No.`, `Sign of Bank Officer`.
  - Contains student voucher particulars: `Voucher No.`, `Date:`, `Class Roll No.`, `FEE PARTICULARS`, `AMOUNT`, `Total:`.
  - Confirms legacy student and bank copy concepts and itemized voucher fields. The modern parser supports configurable labels and defaults to Bank, Office, Student/Cust File, and Student/Customer copies; this is broader modern behavior, not an exact legacy copy-count claim.
- **`fee_rec.FRT` / `fee_rec.frx`**:
  - Records student installment voucher receipts (`First Year Fee`, `Second Year Fee`, `amount1`-`amount4`, `date1`-`date4`).
  - Confirms installment invoice printable itemization compatibility.

### 6. Security Review & Boundary Hardening

Print methods function as critical authorization and data disclosure boundaries:
1. **Multi-Tenant Isolation**:
   - Single challan lookup (`getPrintChallanData`) strictly enforces `AND i.institution_id = ?` using the authenticated service instance ID `$this->institutionId`.
   - Explicit institutional array `$institution['id']` is cross-verified against service instance scope to prevent cross-tenant parameter spoofing.
2. **Student IDOR Protection**:
   - When `$isStudentRole` is `true`, single challan lookup enforces `AND i.student_id = ?`. If `$studentId` is `null` or mismatched, the query immediately fails closed and returns `null`.
3. **Bulk Printing Fail-Closed Integrity**:
   - `getBulkVoucherData` validates tokens with regex `^[a-f0-9]{32,64}$`.
   - If any token in the batch is foreign or invalid, or if the resulting record count does not match the deduplicated input count, the entire bulk request fails closed and returns an empty array, preventing partial cross-tenant or cross-student data leaks.
4. **Just-in-Time Late Fee Calculation**:
   - Evaluates institution timezone and grace period at print time.
   - If overdue with an outstanding balance, updates `fee_invoices` in place. Both the in-memory gate and atomic SQL update reject fully paid invoices.

### 7. Corrections Made

1. **Static Query Check Migration in `tests/test_endpoint_security_guards.php`**:
   - The test verified `FeeService.php` contained `$sql .= " AND i.student_id = ?";` for bulk voucher queries.
   - Updated the check to inspect `includes/FeePrintService.php` where the implementation now lives, ensuring ongoing CI verification of the security guard.
2. **Preservation of Method Inventory Contract**:
   - Removed the unused duplicate `FeeService::convertSubNumberToWords` implementation. Phase 2.1-2.4 tests now assert the stable 86-method public façade contract rather than an obsolete private implementation count.
3. **Paid-Invoice Late-Fee Guard**:
   - Single and bulk print paths previously could add a late fee to an overdue invoice that was already fully paid. Both paths now load payment state, reject paid or zero-balance rows, and repeat the guard in the SQL update for concurrency safety.
   - Permanent regression assertions exercise both print paths and verify that total, title, and late-fee fields remain unchanged.

### 8. Unresolved Concerns

None in the reviewed Phase 2.5 scope. All listed verification suites pass with zero failures, and the 86-method public façade remains unchanged.

```text
================================================================================
STATUS: PHASE 2.5 APPROVED. PHASE 2.6 MAY BEGIN UNDER THE SAME CONTROLLED REVIEW PROCESS.
================================================================================
```

---

## Section 17: Phase 2.6 Execution Results & Verification (FeeReportService Extraction)

### 1. Scope & Extracted Method Inventory

Phase 2.6 extracts the entire financial and fee reporting subsystem from `includes/FeeService.php` into `includes/FeeReportService.php`. Exactly 12 public static methods were extracted, leaving pure static delegation wrappers in `FeeService`:

1. `public static function getPaymentReport($connOrInst, $instOrStart = '', $sessionOrEnd = '', string $filter_preset = 'this_month', string $custom_start = '', string $custom_end = '', ?DateTimeZone $inst_tz = null, ?string $boardLabel = null): array`
2. `public static function getReceivableAgingReport(mysqli $conn, int $institutionId, ?int $activeSessionId = null): array`
3. `public static function getChallanRegisterReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array`
4. `public static function exportChallanRegisterCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): void`
5. `public static function getStudentInstallmentBalanceReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array`
6. `exportStudentInstallmentBalanceCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): void`
7. `public static function getOtherFeeReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array`
8. `public static function exportOtherFeeCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): void`
9. `public static function getDailyCashCollectionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array`
10. `public static function exportDailyCashCollectionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = ''): void`
11. `public static function getConcessionReport(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi'): array`
12. `public static function exportConcessionCsv(mysqli $conn, int $institutionId, ?int $sessionId = null, array $filters = [], string $instTz = 'Asia/Karachi', string $institutionName = 'Institution'): void`

### 2. Architectural Decisions & Dependency Management

1. **Pure Delegation & Façade Invariant**:
   - All 12 methods in `FeeService` are one-line static delegates forwarding arguments directly to `FeeReportService::*`.
   - Verified wrapper purity: 0 direct SQL statements, 0 loops, and 0 transaction statements inside `FeeService` report wrappers.
   - Total public methods on `FeeService` remains strictly **86** (invariant preserved).
2. **No FeeReportService Instance Property**:
   - `FeeReportService` methods are entirely `public static`. No unnecessary instance property was added to `FeeService`.
3. **Direct Domain Service Interoperability**:
   - `FeeReportService` invokes `FeeCatalogService::classifyFeeCategory()`, `FeeCatalogService::getCategoryMeta()`, and `FeeCatalogService::getCategoryLabel()` directly.
   - `FeeReportService` invokes `FeePrintService::formatChallanSerial()` directly for challan serial formatting.
   - Integrations with `ExamPolicyService` and `DaybookService` remain direct and fail-closed.
4. **Pruning Dead Private Helper `formatChallanSerial`**:
   - During Phase 2.5, `FeeService::formatChallanSerial` was retained as a temporary private helper for the reports still in `FeeService`.
   - With all 12 report methods now moved to `FeeReportService` (which calls `FeePrintService::formatChallanSerial` directly), `FeeService::formatChallanSerial` had zero callers left and was cleanly pruned.
   - `tests/test_fee_print_service_extraction.php` was updated to assert that `FeePrintService::formatChallanSerial` is the public static implementation and `FeeService` does not retain dead private logic.
5. **Zero Circular Dependencies**:
   - Internal report/export invocations (`self::getReceivableAgingReport()`, `self::getChallanRegisterReport()`, `self::getStudentInstallmentBalanceReport()`, `self::getOtherFeeReport()`, `self::getDailyCashCollectionReport()`, `self::getConcessionReport()`) remain internal to `FeeReportService`, avoiding circular hops through `FeeService`.
6. **Dual Calling Convention Preservation**:
   - `FeeReportService::getPaymentReport` preserves both the modern `(mysqli $conn, int $institutionId, ?int $sessionId, ...)` convention and the legacy `($institutionId, $startDate, $endDate, ...)` global-`$conn` convention.
7. **Retired Bank Reconciliation Contract**:
   - Preserves safe empty bank reconciliation structures without querying dormant scroll tables.

### 3. File Metrics & Method Counts

- **FeeService Line Count**:
  - Before Phase 2.6: `6,301 lines`
  - After Phase 2.6: `3,685 lines` ($\Delta = -2,616$ lines, a 41.5% reduction)
- **FeeReportService Line Count**: `2,718 lines` (139,036 bytes)
- **Test File Line Count**: `867 lines` (`tests/test_fee_report_service_extraction.php`, 52,911 bytes)
- **FeeService Method Count**:
  - Public methods: **86** (strictly invariant)
  - Total methods: **90** (86 public + 4 private helpers: `getActiveConcessionPolicyForPlan`, `calculateConcessionAmount`, `allocateInvoiceDiscountToItems`, `splitMoney`)
- **FeeReportService Method Count**:
  - Total methods: **12** (`12 public static`, `0 private`)
- **Files Modified / Created**:
  - Created: `includes/FeeReportService.php` (2,718 lines)
  - Created: `tests/test_fee_report_service_extraction.php` (867 lines)
  - Modified: `includes/FeeService.php` (3,685 lines)
  - Modified: `tests/test_fee_print_service_extraction.php` (updated formatChallanSerial assertion for Phase 2.6)
  - Modified: `fee_service_split_manifest.md` (appended Section 17)

### 4. Executed Verification Commands & Truthful Results

| Verification Command | Exit Code | Totals / Output | Status |
|:---|:---:|:---|:---:|
| `php -l includes/FeeReportService.php` | `0` | No syntax errors detected | **PASS** |
| `php -l includes/FeeService.php` | `0` | No syntax errors detected | **PASS** |
| `php -l tests/test_fee_report_service_extraction.php` | `0` | No syntax errors detected | **PASS** |
| `php tests/test_fee_report_service_extraction.php` | `0` | **518 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_reports_legacy_parity.php` | `0` | **15 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_reports_phase1.php` | `0` | **14 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_heads_report.php` | `0` | **16 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_report_totals.php` | `0` | Fee report total checks passed | **PASS** |
| `php tests/test_ledger_reports.php` | `0` | **9 Passed, 0 Failed** (All Phase 5 GL tests passed) | **PASS** |
| `php tests/test_bank_reconciliation_report.php` | `0` | **4 Passed, 0 Failed** | **PASS** |
| `php tests/test_automated_accounting_hooks.php` | `0` | **55 Passed, 0 Failed** | **PASS** |
| `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **13 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_plan_short_code_and_deduplication.php` | `0` | **17 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_settings_service_extraction.php` | `0` | **120 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_catalog_service_extraction.php` | `0` | **289 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_concession_service_extraction.php` | `0` | **193 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_plan_service_extraction.php` | `0` | **216 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_print_service_extraction.php` | `0` | **173 Passed, 0 Failed** | **PASS** |
| `php tools/audit_route_security.php` | `0` | All checked routes blocked for anonymous/missing-CSRF | **PASS** |
| `cmd.exe /c npx playwright test specs/44_fee_reports_browser_qa.spec.js` | `0` | **13 Passed, 0 Failed** (Browser QA Suite) | **PASS** |
| `git diff --check` | `0` | No whitespace errors; informational LF-to-CRLF warnings only | **PASS** |
| `git status --short` | `0` | Preserved dirty worktree; zero unrelated changes modified | **PASS** |

### 5. FoxPro Comparison & Parity Evidence

Inspected read-only FoxPro files in `C:\Users\Anique Ali\Desktop\jinnah`:
- **`fee_daily.frx`, `fee_daily.FRT`, `fee_daily_yearwise.frx`, and `fee_daily_yearwise.FRT`**:
  - Embedded report expressions directly evidence `roll_no`, `name`, `tech`, `year`/`year_adm`, `shift`, `v_no`, `date`, and `amount`.
  - Parity proven: `FeeReportService::getDailyCashCollectionReport` preserves those core collection dimensions and year-wise grouping. Its CSV is a modern superset, not an identical legacy column layout.
  - Intentional modern differences: ScholarAIMS incorporates multi-tenant `institution_id`, user/cashier audit tracking, dynamic institutional currency tokens (`INST_CURRENCY_CODE`), and multiple payment methods (`cash`, `bank_transfer`), whereas FoxPro was bound to a single local cash drawer.
- **`fee_daily_tech.scx` & `fee_daily_tech.SCT`**:
  - The embedded FoxPro cursor construction reads all 14 `DATE*`, `V_NO*`, `AMOUNT*`, and `AM*` installment slots and carries `year_adm`, student, technology, and shift fields into its daily-fee cursor.
  - Parity proven: modern daily and installment reports retain equivalent dimensions and support tenant-scoped technology, shift, year, and date filters.
- **`voucher1.frx`, `voucher1.FRT`, `voucher_mas.dbf`, and `voucher_det.dbf`**:
  - Read-only DBF header parsing proves voucher master fields including `VNO`, `ROLL_NO`, `NAME`, `F_NAME`, `TECH`, `YEAR_ADM`, `CONCESSION`, `AMOUNTA1`-`AMOUNTA3`, `DATE1`, `V_NO1`, and `AMOUNT1`; detail rows expose `DESC` and `AMOUNT`.
  - Parity proven: `getChallanRegisterReport` preserves voucher identity, student/program context, dates, totals, concession values, and itemized fee-head descriptions.
  - Intentional modern differences: Configurable challan serial patterns (`FeePrintService::formatChallanSerial`), online 1Link consumer numbers (`consumer_number`), secure hex tokens (`token`), and late-fee calculations.
- **`addmition.dbf`**:
  - Read-only DBF header parsing proves 14 installment tracking slots (`AM1` through `AM14`) with corresponding dates, voucher numbers, amounts, operator/date/time audit fields, plus `RET_AMOUN1`-`RET_AMOUN3` retained amounts. No `CEILING1`-`CEILING3` fields exist in this source DBF.
  - Parity proven: `getStudentInstallmentBalanceReport` tracks installment numbers 1..14 across academic years 1..3, preserving historical FoxPro snapshots (`fee_legacy_year_balances`, `fee_legacy_installments`) strictly outside live invoice totals to prevent double-counting collections.
- **`exemption.scx`, `exemption.SCT`, `exemption1.frx`, `exemption1.FRT`, `fee.FRT`, `fee.SCT`, and `dit.SCT`**:
  - The exemption screen/report proves student, technology, year, shift, challan, date, and exemption-amount tracking. `fee.FRT`, `fee.SCT`, and `dit.SCT` directly name Full, Half, and Quarter Freeship categories.
  - Parity proven: `getConcessionReport` preserves those three legacy tiers and auditable student/challan/amount dimensions.
  - Intentional modern differences: Re-admission, sibling, staff-child, and custom tiers are modern configurable extensions not proven as FoxPro categories in the inspected source. ScholarAIMS also provides stored item-level discount authority with proportional fallback.
- **Not Provable**:
  - Low-level dot-matrix printer escape sequences (`???` ESC/P commands) cannot be mapped directly to modern web A4 layouts and RFC-4180 CSV exports.

### 6. Security Review & Accounting Integrity

1. **Fail-Closed Multi-Tenant Scoping**:
   - Every report query, subquery, join, and aggregate strictly enforces `institution_id = ?`.
   - Technology, department, student, and session filters are validated against institutional ownership.
2. **Prepared Statements & Sanitized Inputs**:
   - All filters are bound via prepared statement parameters with typed bind signatures.
   - Search strings are length-limited where applicable and escape `%` and `_` wildcards before LIKE matching. Zero user-controlled SQL interpolation.
3. **CSV Formula Injection Defense**:
   - All 5 CSV streaming exports (`exportChallanRegisterCsv`, `exportStudentInstallmentBalanceCsv`, `exportOtherFeeCsv`, `exportDailyCashCollectionCsv`, `exportConcessionCsv`) implement sanitize closures prefixing values starting with `=`, `+`, `-`, `@`, `\t`, or `\r` with a single quote (`'`).
   - Verified via isolated child PHP processes with malicious payloads.
4. **Historical Isolation vs. Live Totals**:
   - FoxPro legacy balance snapshots (`fee_legacy_year_balances`, `fee_legacy_installments`) are reported in separate historical sections and never aggregated into live collection/receivable totals, avoiding double counting.
5. **Dormant Scroll Tables**:
   - Retired bank scroll reconciliation returns safe default structures with retirement disclosures without querying dormant database tables.

### 7. Corrections & Refinements Made

1. **Assertion Pruning for `FeeService::formatChallanSerial`**:
   - `tests/test_fee_print_service_extraction.php` had retained an assertion checking `FeeService::formatChallanSerial`.
   - Updated the assertion to verify that `FeePrintService::formatChallanSerial` is public static and `FeeService` removed the dead private helper now that all report callers have been extracted to `FeeReportService`.
2. **Dedicated Phase 2.6 Extraction Test Suite**:
   - Created and independently strengthened `tests/test_fee_report_service_extraction.php` (518 assertions) covering reflection signature parity, façade purity, multi-tenant database operations, exact CSV schemas/row values/summaries, UTF-8 output, source-level HTTP header declarations, formula injection prevention, empty datasets, tenant isolation, and clean teardown.
3. **Daily Cash CSV Formula Injection Fix**:
   - Independent review found that `exportDailyCashCollectionCsv()` streamed user-controlled student, roll, transaction, and cashier fields without the sanitizer used by the other exports.
   - Added the same leading-character defense for `=`, `+`, `-`, `@`, tab, and carriage return and proved the malicious student-name path in a child process.
4. **Literal Search Contract Restored**:
   - Daily-cash and concession report searches used prepared parameters but did not escape SQL wildcard characters.
   - Both now length-limit search input and treat `%` and `_` literally, with focused database assertions.
5. **Diagnostic Ownership**:
   - Corrected the concession query preparation log prefix from `FeeService` to `FeeReportService`.
6. **FoxPro Evidence Corrections**:
   - Removed the nonexistent `voucher2.frx` reference, nonexistent `CEILING1`-`CEILING3` fields, and unsupported claims that re-admission, sibling, and staff-child tiers were directly proven by the inspected legacy source.

### 8. Unresolved Concerns

None. Independent review found and fixed the daily CSV injection gap and two literal-search inconsistencies. All 12 methods now operate cleanly on `FeeReportService`, the 86-method public API on `FeeService` remains strictly invariant, all required suites pass with 0 failures, and the dirty working tree remains uncommitted.

```text
================================================================================
STATUS: PHASE 2.6 APPROVED. PHASE 2.7 MAY BEGIN UNDER THE SAME CONTROLLED REVIEW PROCESS.
================================================================================
```

---

## 18. Phase 2.7 Execution Summary: Extraction of FeeInvoiceService

### 1. Architectural Design & Boundaries

In accordance with Section 17 and the approved Phase 2.7 implementation specification, the invoice generation, management, installment, discount, late fee, and export domain has been extracted from `includes/FeeService.php` into the standalone service `includes/FeeInvoiceService.php`.

- **Destination Service**: [`includes/FeeInvoiceService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeeInvoiceService.php)
- **Method Allocation**: Exactly **22 domain methods**, plus the constructor:
  - **20 Public Instance Methods**:
    1. `getNextChallanSequenceNo(?int $sessionId = null): ?int`
    2. `createInvoice(int $studentId, string $title, float $amount, string $dueDate, ?int $feePlanId, int $userId, string $userEmail, array $institution, ?array $smsSettings = null): array`
    3. `findInvoiceByRef(string $ref): array`
    4. `getInvoicesOverview(array $filters = [], int $page = 1, int $limit = 25): array`
    5. `getBulkStudentCount(string $targetClass, ?int $deptId, ?int $techId): int`
    6. `bulkGenerateInvoices(string $billingMode, ?int $feePlanId, ?int $structureId, float $customAmount, string $targetClass, ?int $deptId, ?int $techId, string $dueDate, int $userId, string $userEmail, array $institution, ?array $smsSettings): array`
    7. `deleteInvoice(int $id, int $userId, string $userEmail): array`
    8. `bulkDeleteInvoices(array $ids, int $userId, string $userEmail): array`
    9. `bulkMarkPaid(array $ids, int $userId, string $userEmail, array $institution): array`
    10. `bulkGetTokens(array $ids): array`
    11. `resendInvoiceEmail(int $id, array $institution): array`
    12. `resendInvoiceSMS(int $id, array $institution, ?array $smsSettings): array`
    13. `normalizePhone(string $phone): string`
    14. `applyDiscount(int $id, float $amount, string $reason, string $userEmail): array`
    15. `splitInvoice(int $id, int $parts, array $dueDates, string $userEmail): array`
    16. `scanLateFees(): array`
    17. `applyLateFees(int $userId, string $userEmail, ?array $smsSettings): array`
    18. `exportInvoicesCsv(array $filters): void`
    19. `getInvoicesForExport(array $filters, int $limit = 2000): array`
    20. `searchStudents(string $query): array`
  - **1 Public Static Method**:
    21. `getStudentPortalInvoices(mysqli $conn, int $student_id, int $institution_id): array`
  - **1 Private Static Helper**:
    22. `splitMoney(float $amount, int $parts): array` (moved directly from `FeeService`)

- **Façade & Invariant State in `FeeService`**:
  - `FeeService` delegates all 21 public signatures directly to `$this->invoiceService` (or `FeeInvoiceService::getStudentPortalInvoices`).
  - **Strict Public API Invariant Preserved**: `FeeService` public method count remains strictly **86**.
  - **Total Method Count on `FeeService`**: Strictly **89** (86 public methods + 3 retained private concession calculation helpers: `getActiveConcessionPolicyForPlan`, `calculateConcessionAmount`, `allocateInvoiceDiscountToItems`).
  - `FeeService::splitMoney` was removed as it was private and is now properly encapsulated inside `FeeInvoiceService`.
  - Zero circular calls: `FeeInvoiceService` holds no reference to `FeeService`; it receives optional `FeeCatalogService` and `FeeConcessionService` instances via constructor injection.

### 2. FoxPro Comparison & Voucher Logic Parity

Inspected read-only FoxPro legacy artifacts in `C:\Users\Anique Ali\Desktop\jinnah`:
- **`voucher_mas.dbf` (91 records)**:
  - Read-only header parsing confirms `SNO`, `VNO`, `CNO`, `YEAR`, `SHIFT`, `ROLL_NO`, `NAME`, `F_NAME`, `TERM`, `CLASS`, `TECH`, `YEAR_ADM`, `CONCESSION`, `AMOUNTA1..3`, `DATE1`, `V_NO1`, `AMOUNT1`, `POST_BY`, `POST_DATE`, `POST_TIME`, `FORM_NO`, and `CONTACT` among its fields.
  - Modern coverage is conceptual rather than one-to-one: invoices retain tenant/session/student/plan linkage, title, due date, totals, concession values, consumer number, challan sequence, token, and timestamps; student/program/contact dimensions are loaded through tenant-scoped joins. The invoice schema does not contain `challan_no`, `issue_date`, or `created_by` columns.
  - Intentional modern differences: Configurable challan serial patterns (`formatChallanSerial`), online 1Link consumer numbers (`consumer_number`), secure 32-hex verification tokens (`token`), and automated late-fee policy calculations.
- **`voucher_det.dbf` (91 records)**:
  - Header fields: `SNO`, `NO`, `DESC`, `FORM_ADM_N`, `AMOUNT`.
  - Parity proven: Itemized breakdown in `fee_invoice_items` preserves fee head descriptions (`DESC` -> `fee_head_title`) and monetary amount rows (`AMOUNT` -> `amount`).
- **`addmition.dbf` (9212 records)**:
  - Read-only header parsing confirms the full `DATE1..14`, `V_NO1..14`, `AMOUNT1..14`, and `AM1..14` installment families, plus separate `I_DATE_1..3` / `I_AMOUNT_1..3` groups, concession fields, retained amounts, and operator/date/time fields.
  - `FeeInvoiceService::splitInvoice` supports the modern UI range of 2..14 installments, preserves the original invoice ID as Part 1 (`installment_no = 1`), and creates parts 2..N with `installment_group_id = original_invoice_id`. Integer-cent math distributes whole cents without rounding drift. Historical FoxPro snapshots remain audit-only and are not rewritten by this live invoice operation.
- **`voucher1.frx` & `fee.FRT`**:
  - Legacy voucher layouts group tuition fees, auxiliary charges, and concession reductions. Modern invoice overview and export routines retain equivalent dimensions and item allocations.

### 3. Security Review & Accounting Integrity

1. **Multi-Tenant Isolation**:
   - Every instance method that accesses tenant data scopes its primary reads and writes by `institution_id`; pure format/normalization methods do not access the database.
   - Tenant-scoped parameter binding prevents cross-institution invoice modification, deletion, or discovery.
2. **Prepared Statements**:
   - 100% of dynamic SQL queries execute via prepared statements with explicit parameter type binding.
   - Search strings are capped at 100 bytes and escape SQL LIKE `%` and `_` wildcards; export row limits are clamped.
3. **CSV Formula Injection Defense**:
   - `exportInvoicesCsv()` prefixes all values starting with `=`, `+`, `-`, `@`, `\t`, or `\r` with a single quote (`'`).
   - Verified via child-process execution with malicious formula injection payloads (`'=cmd|' /C calc'!A0`).
4. **Financial Arithmetic Integrity**:
   - `splitMoney()` uses integer cents (`round($amount * 100)`) with whole-penny remainder distribution.
   - `applyDiscount()` validates that invoices have not already been discounted (`discount_amount > 0`) before allocating item-level discounts.
   - `applyLateFees()` is idempotent through `late_fee_applied` and excludes fully paid rows even when their status field is stale.
   - `splitInvoice()` rejects both paid header state and recorded payment history before creating installment children.
   - `bulkMarkPaid()` closes item-level paid balances as well as the invoice header.

### 4. Verification & Regression Test Results

| Test Command | Exit Code | Result Summary | Status |
| :--- | :---: | :--- | :---: |
| `php tests/test_fee_invoice_service_extraction.php` | `0` | **204 Passed, 0 Failed** (strengthened dedicated Phase 2.7 suite) | **PASS** |
| `php tests/test_fee_settings_service_extraction.php` | `0` | **120 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_catalog_service_extraction.php` | `0` | **289 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_concession_service_extraction.php` | `0` | **193 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_plan_service_extraction.php` | `0` | **216 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_print_service_extraction.php` | `0` | **173 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_report_service_extraction.php` | `0` | **518 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_reports_legacy_parity.php` | `0` | **15 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_reports_phase1.php` | `0` | **14 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_heads_report.php` | `0` | **16 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_salary_route_retirement.php` | `0` | Salary route retirement assertions passed | **PASS** |
| `php tests/test_fee_sms_queueing.php` | `0` | SMS queueing assertions passed | **PASS** |
| `php tests/test_fee_department_programs.php` | `0` | Department programs assertions passed | **PASS** |
| `php tests/test_endpoint_security_guards.php` | `0` | Endpoint security guards passed | **PASS** |
| `npx.cmd playwright test specs/21_fee_invoices_responsive.spec.js` | `0` | **13 Passed, 0 Failed** | **PASS** |
| `npx.cmd playwright test specs/44_fee_reports_browser_qa.spec.js` | `0` | **13 Passed, 0 Failed** | **PASS** |
| `npx.cmd playwright test specs/49_finance_dashboard_and_fee_management.spec.js` | `0` | **6 Passed, 0 Failed** | **PASS** |
| `git diff --check` | `0` | No whitespace errors | **PASS** |
| `git status --short` | `0` | Preserved dirty worktree; zero unrelated files committed | **PASS** |

### 5. Independent Review Corrections

1. Scoped the create-invoice student/user email join by institution.
2. Added invalid billing-mode rejection, literal length-capped searches, status validation, and export limit clamps.
3. Preserved gross line-item values when a concession applies to a plan with no item rows.
4. Added payment-history protection to installment splitting, a fully-paid late-fee guard, and item-level closure for bulk mark-paid.
5. Replaced an unsafe broad test teardown with cleanup restricted to dynamically created tenant IDs.
6. Strengthened the extraction suite to compare exact reflection contracts and execute previously skipped bulk generation, bulk deletion, resend fail-closed, installment, late-fee, and export boundaries.
7. Updated the endpoint security guard to inspect the extracted destination query and its `FeeService` facade delegation.
8. Corrected inaccurate method signatures and FoxPro field/parity claims in this section.
9. Fixed stale SPA modal selection and export-menu lifecycle defects found by the invoice browser suite.

### 6. Codex Review Result

All Phase 2.7 extraction criteria are fulfilled:
- `includes/FeeInvoiceService.php` contains exactly 22 domain methods (21 public, 1 private static `splitMoney`) plus its constructor.
- `FeeService` façade maintains the strict 86 public method invariant and 89 total method count.
- The dedicated suite and the independently rerun finance lifecycle, accounting hook, report extraction, print extraction, endpoint security, and 13-test invoice browser suites pass with 0 failures.
- Dirty working tree remains completely uncommitted.

```text
================================================================================
STATUS: PHASE 2.7 APPROVED AFTER INDEPENDENT CODEX REVIEW.
================================================================================
```

---

## 19. Phase 2.8 Execution Summary: Extraction of FeePaymentService

### 1. Architectural Design & Boundaries

In accordance with Section 7 (Phase 2.8) and the approved extraction specification, student fee payment recording, voiding, waterfall allocation, and ledger management logic has been extracted from `includes/FeeService.php` into the standalone service `includes/FeePaymentService.php`.

- **Destination Service**: [`includes/FeePaymentService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeePaymentService.php) (313 lines).
- **Method Allocation**: Exactly **3 domain methods**, plus the constructor:
  - **3 Public Instance Methods**:
    1. `recordPayment(int $invoiceId, float $amount, string $method, int $userId, string $userEmail, array $institution, ?string $paymentDate = null): array`
    2. `voidPayment(int $paymentId, string $userEmail): array`
    3. `getStudentLedger(int $studentId): array`

- **Façade & Invariant State in `FeeService`**:
  - `FeeService` delegates all 3 public methods directly to `$this->paymentService->...`.
  - **Strict Public API Invariant Preserved**: `FeeService` public method count remains strictly **86**.
  - **Total Method Count on `FeeService`**: Strictly **89** (86 public methods + 3 retained private concession calculation helpers: `getActiveConcessionPolicyForPlan`, `calculateConcessionAmount`, `allocateInvoiceDiscountToItems`).
  - **Strict Decoupling Invariant Preserved**: `FeePaymentService` does **not** consume or depend on `FeeInvoiceService`. It performs direct, row-locked transactional updates on `fee_invoices` and `fee_invoice_items`.
  - `FeeService` retains the property `private FeePaymentService $paymentService;` initialized in `FeeService::__construct()`.
  - Current line count of `includes/FeeService.php`: **1918 lines** (reduced from 2185 lines in Phase 2.7 baseline).

### 2. Security Review & Accounting Integrity

1. **Multi-Tenant Isolation**:
   - Every invoice, payment, item, and student database operation is strictly scoped by `institution_id` (fail-closed).
   - Joins on `users` (`u.institution_id = i.institution_id`) and `fee_invoices` (`i.institution_id = p.institution_id`) are explicitly scoped to prevent cross-tenant lookup or data leakage.
   - Cross-tenant payment recording, payment voiding, and student ledger retrieval are rejected with fail-closed errors (`Invoice not found or access denied`, `Payment not found or access denied.`, `Student not found`).
2. **Concurrency & Locking**:
   - Invoice selection during payment recording utilizes `FOR UPDATE` to protect against race conditions and concurrent overpayment.
   - Payment, invoice, and item selections during void operations utilize `FOR UPDATE` to guarantee atomic state restoration.
3. **Transactional Boundaries & Rollback**:
   - Both `recordPayment` and `voidPayment` execute inside `begin_transaction()` ... `commit()` with comprehensive exception handling and `rollback()`.
   - On error or overpayment, rollback ensures 0 partial payments, 0 corrupted balances, 0 item allocations, and 0 orphan accounting vouchers.
   - **Atomic Daybook Reversal Guarantee**: In `voidPayment`, any failure during Daybook voucher reversal (`success === false` or thrown `Throwable`) propagates directly to the transaction's outer `catch` block, rolling back all fee payment and invoice balance updates. If Daybook reversal fails, the payment remains `captured`, invoice remains `paid`/`partial`, and accounting vouchers are not left in an inconsistent state. (Successful no-voucher scenarios where `action === 'none'` continue to succeed cleanly).
4. **Waterfall & Reverse Waterfall Allocation**:
   - Payments waterfall-allocate across `fee_invoice_items` in `sort_order ASC, id ASC` order.
   - Voids reverse allocations across `fee_invoice_items` in `sort_order DESC, id DESC` order, restoring item-level paid balances exactly.
   - Invoices without item rows (legacy/manual invoices) are handled gracefully without errors.
5. **Automated Double-Entry Daybook Hooks**:
   - Integrates with `DaybookService` outside the invoice lock: cash payments post CRV vouchers, bank transfers post BRV vouchers.
   - Voids reverse/cancel the associated accounting voucher (`status = 'void'`).
   - Missing Chart of Accounts / system mappings fail gracefully with informative notifications (`setup_missing = true`) without rolling back valid fee payments.
6. **Resilient Notification Dispatch**:
   - Payment confirmation emails are triggered after transaction commit (`EmailService::sendPaymentConfirmation`).
   - Network or mail server failures are caught and logged without affecting database payment records.

### 3. Verification & Regression Test Results

| Test Command | Exit Code | Result Summary | Status |
| :--- | :---: | :--- | :---: |
| `php -l includes/FeePaymentService.php` | `0` | No syntax errors detected | **PASS** |
| `php -l includes/FeeService.php` | `0` | No syntax errors detected | **PASS** |
| `php -l tests/test_fee_payment_service_extraction.php` | `0` | No syntax errors detected | **PASS** |
| `php tests/test_fee_payment_service_extraction.php` | `0` | **150 Passed, 0 Failed** (dedicated Phase 2.8 extraction suite) | **PASS** |
| `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **All 13 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_automated_accounting_hooks.php` | `0` | **55 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_invoice_service_extraction.php` | `0` | **204 Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_report_service_extraction.php` | `0` | **518 Passed, 0 Failed** | **PASS** |
| `php tools/audit_route_security.php` | `0` | All checked routes blocked for anonymous/missing-CSRF requests | **PASS** |
| `git diff --check` | `0` | No whitespace errors | **PASS** |
| `git status --short` | `0` | Preserved dirty working tree; zero unrelated files committed | **PASS** |

### 4. Review Findings & Resolutions

1. **[P1 Resolution] Voucher Reversal Error Propagation**:
   - **Finding**: In `FeePaymentService::voidPayment`, calls to `DaybookService::voidFeePaymentVoucher()` previously swallowed errors inside an internal try/catch before `$this->conn->commit()`.
   - **Resolution**: Removed the swallow-catch block. The method now checks `$daybookRes['success']` and throws an `Exception` if false, and allows any `Throwable` from the Daybook service to propagate directly to the transaction's outer catch block (`$this->conn->rollback()`). Safe no-voucher cases (`action === 'none'`) are explicitly preserved and do not fail.
2. **[P2 Resolution] Dedicated Test for Failed-Void Atomic Rollback**:
   - **Finding**: The test suite lacked an assertion verifying that Daybook vouchers transition to `status = 'void'` on successful void, and did not test the claimed rollback guarantee when Daybook reversal fails.
   - **Resolution**: Added explicit assertions in Section 5.7 verifying Daybook vouchers transition to `status = 'void'` with `[VOIDED]` audit trail notes. Added Section 5.8 simulating Daybook voucher reversal failure with a uniquely named SQL trigger scoped to the test voucher, verifying full atomic rollback of payments (`captured`), invoices (`paid`), items, and vouchers (`posted`), followed by recovery verification after trigger removal. The trigger is also removed from the test's `finally` block if execution aborts.

### 5. Review Status

Independent Codex review confirmed the extraction boundary, public API and signature parity, active-session propagation, tenant-scoped joins, Daybook failure propagation, successful voucher reversal, and full failed-void rollback. The dedicated suite was rerun after hardening and passed **150 assertions with 0 failures**; the automated accounting hook suite passed **55 assertions with 0 failures**. No Phase 2.8 test triggers remained in the database after teardown.

```text
================================================================================
STATUS: PHASE 2.8 APPROVED AFTER INDEPENDENT CODEX REVIEW.
================================================================================
```

---

## 20. Phase 2.9 Execution Summary: Verification & Hardening of Retained Legacy Boundary

### 1. Architectural Rationale for Retention (Verified Against Active Source)

In accordance with Phase 2.9 specifications, exactly **9 legacy methods** remain directly implemented in [`includes/FeeService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php):
- **Expense (6)**: `addExpense`, `deleteExpense`, `getExpenses`, `getExpenseMetrics`, `getExpenseReport`, `exportExpensesCsv`
- **Payroll (3)**: `recordSalary`, `voidSalary`, `getStaffBaseSalary`

Source-level comparison confirms these methods cannot be extracted into a separate service or delegated to `ExpenseService` or `PayrollService` without breaking architectural invariants, controller contracts, or regression test suites:

| Dimension | Retained `FeeService` Implementation | Modern `ExpenseService` / `PayrollService` | Incompatibility Root Cause |
| :--- | :--- | :--- | :--- |
| **Signatures** | Scalar arguments: `addExpense(string $title, string $category, float $amount, string $date, string $description, int $userId, string $userEmail)` | Associative payload: `createExpense(array $data, int $userId, string $userEmail)` | Incompatible parameter types and calling conventions |
| **Tables Read / Written** | Direct single-table operations on `expenses`, `expense_items`, and legacy `staff_payroll` | Advanced relational tables: `expense_vendors`, `payroll_runs`, `payroll_run_items`, `payroll_settings` | Distinct database schemas and relational entities |
| **Status Vocabulary** | Direct binary status: `status = 'paid'` or `status = 'voided'` | Multi-tier state machines: `draft` $\to$ `submitted` $\to$ `approved` $\to$ `paid` / `rejected` | State transitions and validation gates differ fundamentally |
| **Accounting Integration** | Zero Daybook hooks; purely operational tracking | Automated double-entry vouchers (`CPV` for cash, `BPV` for bank disbursements) | Delegating would post unintended accounting vouchers for legacy entries |
| **Calculation Engine** | `recordSalary` calculates simple allowances/deductions relative to `users.base_salary` | `PayrollService` implements statutory 63/17/10/5/5 gross decomposition, EOBI 1%/5%, SESSI, tax withholding | Fundamental divergence in payroll calculation logic |
| **Return Structures** | `getExpenseReport` returns 6-part array (`metrics`, `category_breakdown`, `monthly_trend`, `top_expenses`, `expenses`, `categories`) | `getExpenses` returns paginated structure (`items`, `total`) | Controllers (`expense_management.php`) depend on exact legacy array keys |

### 2. Caller and Route Audit Classification

Every caller across the codebase was audited and classified:

| Method Name | Classification | Calling Location | Notes |
| :--- | :--- | :--- | :--- |
| `addExpense` | Compatibility / Programmatic | Direct service callers & `tests/test_fee_legacy_retention_boundary.php` | Operational expense insertion without approval workflow |
| `deleteExpense` | Active Controller / UI | `student_management/assets/js/fees.js:582` via `expense_management.php` | Quick-delete action for operational expense entries |
| `getExpenses` | Internal / Overview | `FeeService::getDashboardData()` (line 984), `tests/test_expense_separation.php` | Supplies expense list to finance dashboard overview |
| `getExpenseMetrics` | Compatibility / Overview | Programmatic callers & `tests/test_expense_separation.php` | Summary metrics for active session |
| `getExpenseReport` | Active Controller / UI | `student_management/expense_management.php:175`, `tests/test_expense_reports.php` | Primary data provider for Expense Management module |
| `exportExpensesCsv` | Active Controller / UI | `student_management/expense_management.php:165`, `FeeService:761` | Direct CSV streaming with formula injection protection |
| `recordSalary` | Compatibility / Legacy | `tests/test_staff_payroll_and_messaging_hardening.php` | Direct staff salary recording on legacy `staff_payroll` |
| `voidSalary` | Compatibility / Legacy | `tests/test_staff_payroll_and_messaging_hardening.php` | Reverses legacy salary record (`status = 'voided'`) |
| `getStaffBaseSalary` | Compatibility / Legacy | `tests/test_staff_payroll_and_messaging_hardening.php` | Direct base salary lookup from `users` table |
| **Retired Routes** | **Retired / Inaccessible** | `student_management/fees.php` (`record_salary`, `void_salary`, `get_staff_base_salary`) | POST requests strictly rejected with `Invalid action` |

### 3. Security Audit & Narrow Hardening Fixes

A comprehensive audit of all queries and `JOIN` clauses in the 9 retained methods was conducted. Four concrete cross-tenant `JOIN` data exposure defects were identified and corrected:

1. **`FeeService::getExpenses` (Line 414)**:
   - **Before**: `LEFT JOIN users u ON e.added_by = u.id`
   - **After**: `LEFT JOIN users u ON e.added_by = u.id AND u.institution_id = e.institution_id`
   - **Fix**: Prevents cross-tenant leakage of user names if an expense's `added_by` ID references a foreign user.
2. **`FeeService::getExpenseReport` Top Expenses (Line 666)**:
   - **Before**: `LEFT JOIN users u ON e.added_by = u.id`
   - **After**: `LEFT JOIN users u ON e.added_by = u.id AND u.institution_id = e.institution_id`
   - **Fix**: Restricts top expense creator names strictly to the owning institution.
3. **`FeeService::getExpenseReport` Filtered Expenses (Lines 692–695)**:
   - **Before**: Unscoped `LEFT JOIN` on `users`, `expense_vendors`, `accounting_vouchers`, and `accounting_voucher_types`.
   - **After**:
     ```sql
     LEFT JOIN users u ON e.added_by = u.id AND u.institution_id = e.institution_id
     LEFT JOIN expense_vendors v ON e.vendor_id = v.id AND v.institution_id = e.institution_id
     LEFT JOIN accounting_vouchers av ON e.voucher_id = av.id AND av.institution_id = e.institution_id
     LEFT JOIN accounting_voucher_types vt ON av.voucher_type_id = vt.id AND vt.institution_id = e.institution_id
     ```
   - **Fix**: Ensures vendor names, voucher numbers, and voucher types from foreign institutions can never be joined or disclosed in expense reports.
4. **`FeeService::voidSalary` Staff Name Lookup (Line 890)**:
   - **Before**: `JOIN users u ON p.user_id = u.id`
   - **After**: `JOIN users u ON p.user_id = u.id AND u.institution_id = p.institution_id`
   - **Fix**: Prevents cross-tenant staff name disclosure in `admin_logs` during payroll voiding.

### 4. Verification & Regression Test Results

All test suites were executed against the live database with zero failures:

| Test Command | Exit Code | Result Summary | Status |
| :--- | :---: | :--- | :---: |
| `php -l includes/FeeService.php` | `0` | No syntax errors detected | **PASS** |
| `php -l tests/test_fee_legacy_retention_boundary.php` | `0` | No syntax errors detected | **PASS** |
| `php tests/test_fee_legacy_retention_boundary.php` | `0` | **210 Passed, 0 Failed** (dedicated Phase 2.9 boundary suite) | **PASS** |
| `php tests/test_fee_salary_route_retirement.php` | `0` | **4 Passed, 0 Failed** (retired salary routes confirmed inaccessible) | **PASS** |
| `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **All 13 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_fee_payment_service_extraction.php` | `0` | **150 Passed, 0 Failed** | **PASS** |
| `php tests/test_endpoint_security_guards.php` | `0` | Endpoint security guard checks passed | **PASS** |
| `php tools/audit_route_security.php` | `0` | All checked routes blocked for anonymous/missing-CSRF requests | **PASS** |
| `php tests/test_expense_reports.php` | `0` | **43 Passed, 0 Failed** | **PASS** |
| `php tests/test_expense_separation.php` | `0` | **12 Passed, 0 Failed** | **PASS** |
| `php tests/test_staff_payroll_and_messaging_hardening.php` | `0` | **13 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_advanced_expense_management.php` | `0` | **26 Passed, 0 Failed** | **PASS** |
| `git diff --check` | `0` | No whitespace errors | **PASS** |
| `git status --short` | `0` | Preserved dirty working tree; zero unrelated files committed | **PASS** |

### 5. Invariant Counts

- **`FeeService` Public Methods**: Strictly **86** (0 changes to public API).
- **`FeeService` Total Methods**: Strictly **89** (86 public + 3 private concession helpers).
- **`FeeService` Line Count**: **1918 lines**.

### 6. Independent Review

Independent Codex review confirmed that all nine legacy methods remain directly implemented, the four tenant-join corrections match the active schema, retired salary actions remain inaccessible, and the existing expense and payroll contracts remain intact. The dedicated test was additionally hardened to use a unique CSV helper file with `finally` cleanup, use a clock-independent out-of-range report period, and attach a real foreign-tenant voucher type so the voucher-type isolation assertion exercises the production join predicate. The updated suite passed **210 assertions with 0 failures**, and no Phase 2.9 institutions, voucher types, or scratch helper files remained after teardown.

```text
================================================================================
STATUS: PHASE 2.9 APPROVED AFTER INDEPENDENT CODEX REVIEW.
================================================================================
```

---

## 21. Phase 2.10 Execution Summary: Finance Overview Delegate Consolidation & Disabled Bank Scroll Compatibility Boundary

### 1. Architectural Scope & Target Methods

In accordance with Phase 2.10 specifications, exactly **7 target methods** were consolidated and verified in [`includes/FeeService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php):

1. **`getFinanceOverviewReport(mysqli $conn, int $institutionId, array $filters = []): array`**:
   - Consolidated as a clean static delegate:
     ```php
     public static function getFinanceOverviewReport(mysqli $conn, int $institutionId, array $filters = []): array
     {
         $overviewService = new FinanceOverviewService($conn, $institutionId);
         return $overviewService->getFinanceOverviewReport($filters);
     }
     ```
   - Correctly accommodates the instance calling convention of [`includes/FinanceOverviewService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FinanceOverviewService.php) (`__construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $institutionTz = null)`).
   - Validated against direct `FinanceOverviewService` execution with 100% data and structure parity across date filters, session scopes, and KPI aggregates (`total_fee_collected`, `total_pending_receivables`, `net_operating_cashflow`).

2. **6 Disabled Bank Scroll Compatibility Stubs**:
   - Formally stubbed with zero-cost, fail-safe returns:
     - `uploadBankScroll(array $file, int $uploadedBy, ?string $bankName = null, ?string $statementDate = null): array`
       $\to$ `['status' => 'error', 'message' => 'Bank reconciliation is temporarily disabled.']`
     - `getBankScrollBatches(int $limit = 20, int $offset = 0): array`
       $\to$ `['total' => 0, 'limit' => $limit, 'offset' => $offset, 'batches' => []]`
     - `getBankScrollBatchDetails(int $batchId): ?array`
       $\to$ `null`
     - `getBankScrollBatchRows(int $batchId, ?string $statusFilter = null): array`
       $\to$ `[]`
     - `postBankScrollRows(int $batchId, array $rowIds = [], int $userId = 0, string $userEmail = '', array $institution = []): array`
       $\to$ `['status' => 'error', 'message' => 'Bank reconciliation is temporarily disabled.']`
     - `exportBankScrollExceptions(int $batchId): ?string`
       $\to$ `null`

### 2. Dead Code Pruning & Dormant Schema Cleanliness

- **Elimination of Unreachable Dead Code**: Approximately **424 lines** of unreachable procedural code residing behind early return statements in the 6 Bank Scroll methods were cleanly removed.
- **Zero Database Execution**: The 6 Bank Scroll stubs contain strictly **0 SQL queries**, **0 database prepared statements**, and **0 table mutations**.
- **Complete Elimination of Dormant Table References**: In `FeeService.php`, references to dormant tables `fee_bank_scroll_batches` and `fee_bank_scroll_rows` have been reduced to **exactly 0**.
- **Base Schema Cleanliness**: Verified that `fee_bank_scroll_batches` and `fee_bank_scroll_rows` remain absent from base installation definitions (`db_delta.php` and `tools/reinit_schema.php`). No destructive `DROP TABLE` migrations are introduced, preserving non-destructive upgrade safety.
- **Zero Daybook Interference**: Bank Scroll stubs execute without invoking `DaybookService` or generating accounting entries.

### 3. Preservation of Architectural Invariants

- **Public API Contract**: `FeeService` public method count remains strictly **86** (0 breaking changes to external consumers).
- **Total Method Count**: `FeeService` total method count remains strictly **89** (86 public methods + 3 private concession helpers: `allocateInvoiceDiscountToItems`, `calculateConcessionAmount`, `getActiveConcessionPolicyForPlan`).
- **Source Line Count**: `FeeService.php` line count reduced from **1918 lines** to **1494 lines** (net reduction of 424 dead code lines).
- **Signature & Parameter Invariants**: Audited and confirmed exact parameter signatures and default values across Section 1 (`FeeSettingsService`) and Section 2 (`FeeCatalogService`) wrappers.

### 4. Dedicated Verification Suite

A comprehensive, 20-category verification suite was authored in [`tests/test_fee_phase_2_10_compatibility_boundary.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_phase_2_10_compatibility_boundary.php):

1. **Reflection Signatures**: All 7 target method signatures match declared parameter types, nullability, and return types.
2. **AST & Source Analysis**: The 6 Bank Scroll methods contain zero SQL keywords (`SELECT`, `INSERT`, `UPDATE`, `DELETE`) or `mysqli` calls.
3. **Table Reference Elimination**: Zero occurrences of `fee_bank_scroll_batches` or `fee_bank_scroll_rows` in `FeeService.php`.
4. **Exact Disabled Payloads**: All 6 stubs return their exact specified empty/error structures.
5. **Finance Overview Parity**: Static delegate output matches `FinanceOverviewService` output identically.
6. **Multi-Tenant Isolation**: Verified strict tenant filtering in Finance Overview reports; tenant A cannot see tenant B financial aggregates.
7. **Base Schema Verification**: Confirmed dormant bank scroll tables are not created by `install/schema.sql`.
8. **Non-Destructive Migration**: Confirmed `m056_fee_bank_scroll_reconciliation.php` contains no destructive `DROP TABLE` statement and executes as a no-op successfully.
9. **Controller Rejection**: `student_management/fee_invoices.php` and `student_management/fees.php` reject legacy bank scroll actions.
10. **Security Guards**: Anonymous and non-CSRF requests are rejected with HTTP 302/401/403.
11. **UI Hygiene**: Verified zero active bank scroll navigation links or tour elements in fee views.
12. **Operational Payment Workflow**: End-to-end bank transfer payment recording correctly creates and links BRV accounting vouchers.
13. **Operational Installment Workflow**: Invoice creation with installment splitting correctly generates multiple installment rows with accurate due dates.
14. **Method Invariants**: Reflection asserts exactly 86 public methods and 89 total methods on `FeeService`.
15. **Retained Legacy Boundary**: All 9 Phase 2.9 expense/payroll methods and both Phase 2.11 root dashboard methods remain directly implemented.
16. **Subprocess Execution**: Authenticated child PHP processes verify the exact `fee_invoices.php` response and the compound `fees.php?tab=bank_scroll` POST dispatcher response.
17. **Daybook Non-Interference**: Invoking bank scroll stubs produces zero accounting vouchers.
18. **Null-Argument Resilience**: Null and default arguments are handled safely without notices or fatal errors.
19. **Private Concession Helpers**: All 3 private helper methods remain intact on `FeeService`.
20. **Teardown Hygiene**: Tracked test tenants, students, invoices, payments, expenses, and vouchers are removed in `finally` cleanup.

### 5. Verification & Regression Test Results

| Test Suite / Command | Exit Code | Assertions / Summary | Status |
| :--- | :---: | :--- | :---: |
| `php -l includes/FeeService.php` | `0` | No syntax errors detected | **PASS** |
| `php -l tests/test_fee_phase_2_10_compatibility_boundary.php` | `0` | No syntax errors detected | **PASS** |
| `php tests/test_fee_phase_2_10_compatibility_boundary.php` | `0` | **231 Passed, 0 Failed** (dedicated Phase 2.10 suite) | **PASS** |
| `php tests/test_fee_legacy_retention_boundary.php` | `0` | **210 Passed, 0 Failed** (Phase 2.9 boundary suite) | **PASS** |
| `php tests/test_fee_catalog_service_extraction.php` | `0` | **289 Passed, 0 Failed** (Phase 2.2 extraction suite) | **PASS** |
| `php tests/test_fee_settings_service_extraction.php` | `0` | **120 Passed, 0 Failed** (Phase 2.1 extraction suite) | **PASS** |
| `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **All 13 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_finance_overview_report.php` | `0` | **All 6 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_bank_reconciliation_report.php` | `0` | **All 4 Cases Passed, 0 Failed** | **PASS** |
| `php tools/audit_route_security.php` | `0` | All checked routes blocked for anonymous/missing-CSRF requests | **PASS** |
| `php tools/audit_modernization.php` | `0` | 100% Modernization Pass Rate (Syntax, UI/CSS, Backup & Restore) | **PASS** |
| `npx playwright test (28 tests)` | `0` | Real browser responsive & finance regression specs passed | **PASS** |
| `git diff --check` | `0` | No whitespace errors | **PASS** |

### 6. Independent Review Corrections

Independent Codex review found and corrected two compatibility-test defects before approval:

1. The disabled Bank Scroll stubs had drifted from their established response contracts. The exact temporary-retirement message was restored, batch pagination keys were restored, and uncontracted posting counters were removed.
2. The controller subprocess test silently passed when no child output was produced and did not execute the compound `fees.php?tab=bank_scroll` POST path. It now uses argument-safe `proc_open`, captures exit code/stdout/stderr, asserts exact JSON, and covers both controllers.

The corrected Phase 2.10 suite passed **231 assertions with 0 failures**. The surrounding finance, payment, legacy-retention, endpoint-security, route-security, modernization, and 28-test Playwright browser suites also passed.

```text
================================================================================
STATUS: PHASE 2.10 APPROVED AFTER INDEPENDENT CODEX REVIEW.
================================================================================
```

---

## 22. Phase 2.11 Execution Summary: FeeService Root Orchestrator and Facade Consolidation

### 1. Architectural Scope & Exact Files Changed

Phase 2.11 finalizes `FeeService` as the thin root orchestrator and backward-compatible facade for the ScholarAIMS finance domain while preserving 100% of public API contracts, tenant boundaries, financial workflows, FoxPro-derived business rules, and disabled Bank Scroll responses:

- **[`includes/FeeService.php`](file:///c:/xampp/htdocs/scholaraims/includes/FeeService.php)**:
  - Maintained at exactly **1,494 lines**.
  - Maintains strictly **86 public methods** and **89 total methods**.
  - Retains exactly **3 private concession calculation helpers** (`allocateInvoiceDiscountToItems`, `calculateConcessionAmount`, `getActiveConcessionPolicyForPlan`).
  - Retains exactly **0 protected methods**.
- **[`tests/test_fee_root_orchestrator_consolidation.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_root_orchestrator_consolidation.php)**:
  - Dedicated, rigorous 892-line verification suite covering constructor wiring, property typing, method counts, AST wrapper purity, exact signatures and forwarding, multi-tenant dashboard isolation, installment aggregations, bank transfer/BRV hooks, and fail-closed child-process execution.
- **[`fee_service_split_manifest.md`](file:///c:/xampp/htdocs/scholaraims/fee_service_split_manifest.md)**:
  - Updated with Section 22 recording Phase 2.11 execution results, wrapper inventory, and verification status.

### 2. Constructor & Dependency Wiring Verification

`FeeService::__construct` strictly preserves its public signature:
```php
public function __construct(
    mysqli $conn,
    int $institutionId,
    ?int $activeSessionId = null,
    ?DateTimeZone $instTz = null
)
```

- **Typed Private Properties & Initialization**:
  - `private FeeSettingsService $settingsService;` $\to$ initialized with `($this->conn, $this->institutionId)`.
  - `private FeeCatalogService $catalogService;` $\to$ initialized with `($this->conn, $this->institutionId)`.
  - `private FeeConcessionService $concessionService;` $\to$ initialized with `($this->conn, $this->institutionId)`.
  - `private FeePlanService $planService;` $\to$ initialized with `($this->conn, $this->institutionId, $this->catalogService)`.
  - `private FeePrintService $printService;` $\to$ initialized with `($this->conn, $this->institutionId, $this->instTz)`.
  - `private FeeInvoiceService $invoiceService;` $\to$ initialized with `($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz, $this->catalogService, $this->concessionService)`.
  - `private FeePaymentService $paymentService;` $\to$ initialized with `($this->conn, $this->institutionId, $this->activeSessionId)`.
- **Shared Dependency Propagation**: Confirmed via reflection that `$catalogService` and `$concessionService` instances are cleanly injected into dependent domain services (`FeePlanService`, `FeeInvoiceService`) with zero redundant instantiation.
- **Static Service Usage**: `FeeReportService` is a pure static reporting engine; its 12 methods are cleanly invoked via static delegation (`FeeReportService::...`).
- **Isolation Guarantee**: Zero cross-tenant fallback; all services receive verified `$this->conn` and `$this->institutionId`.

### 3. Wrapper Inventory & Verified Counts (Total: 86 Public Methods)

Every public method on `FeeService` was audited against its destination service and legacy contract:

| Category | Method Count | Methods Included | Implementation Type |
| :--- | :---: | :--- | :--- |
| **Root Orchestrator** | **3** | `__construct`, `getDashboardMetrics`, `getDashboardData` | Direct root implementation (Prepared SQL, zero delegation) |
| **Retained Legacy Expense** | **6** | `addExpense`, `deleteExpense`, `getExpenses`, `getExpenseMetrics`, `getExpenseReport`, `exportExpensesCsv` | Direct legacy implementation (Zero delegation to `ExpenseService`) |
| **Retained Legacy Payroll** | **3** | `recordSalary`, `voidSalary`, `getStaffBaseSalary` | Direct legacy implementation (Zero delegation to `PayrollService`) |
| **Disabled Bank Scroll Stubs** | **6** | `uploadBankScroll`, `getBankScrollBatches`, `getBankScrollBatchDetails`, `getBankScrollBatchRows`, `postBankScrollRows`, `exportBankScrollExceptions` | Disabled compatibility contracts (Zero SQL, zero Daybook calls) |
| **Finance Overview Delegate** | **1** | `getFinanceOverviewReport` | Static delegate to `FinanceOverviewService` |
| **Settings Facade Wrappers** | **6** | `decryptApiKey`, `getFinanceSettings`, `getInstitutionFinanceSettings`, `saveFinanceSettings`, `saveVoucherBankSettings`, `saveChallanPrintSettings` | Pure facade delegation to `$this->settingsService` |
| **Catalog Facade Wrappers** | **11** | `classifyFeeCategory` (static), `getCategoryLabel` (static), `getCategoryMeta` (static), `getFeeHeads`, `saveFeeHead`, `ensureDefaultFeeHeads`, `getFeeStructures`, `saveStructure`, `updateStructure`, `deleteStructure`, `toggleStructure` | Pure facade delegation to `FeeCatalogService` |
| **Concession Facade Wrappers** | **4** | `getConcessionPolicies`, `saveConcessionPolicy`, `toggleConcessionPolicy`, `deleteConcessionPolicy` | Pure facade delegation to `$this->concessionService` |
| **Plan Facade Wrappers** | **6** | `getFeePlans`, `getPlanDetails`, `savePlan`, `deletePlan`, `clonePlan`, `getFeePlanDetails` | Pure facade delegation to `$this->planService` |
| **Print Facade Wrappers** | **5** | `getPrintChallanData`, `parseChallanCopies` (static), `numberToWords` (static), `getBulkVoucherData` (static), `getNextChallanSequenceNo` | Pure facade delegation to `FeePrintService` / `FeeInvoiceService` |
| **Report Facade Wrappers** | **12** | `getPaymentReport`, `getReceivableAgingReport`, `getChallanRegisterReport`, `exportChallanRegisterCsv`, `getStudentInstallmentBalanceReport`, `exportStudentInstallmentBalanceCsv`, `getOtherFeeReport`, `exportOtherFeeCsv`, `getDailyCashCollectionReport`, `exportDailyCashCollectionCsv`, `getConcessionReport`, `exportConcessionCsv` (all static) | Pure facade delegation to `FeeReportService` |
| **Invoice Facade Wrappers** | **20** | `createInvoice`, `findInvoiceByRef`, `getInvoicesOverview`, `getBulkStudentCount`, `bulkGenerateInvoices`, `deleteInvoice`, `bulkDeleteInvoices`, `bulkMarkPaid`, `bulkGetTokens`, `resendInvoiceEmail`, `resendInvoiceSMS`, `normalizePhone`, `applyDiscount`, `splitInvoice`, `scanLateFees`, `applyLateFees`, `exportInvoicesCsv`, `getInvoicesForExport`, `getStudentPortalInvoices` (static), `searchStudents` | Pure facade delegation to `$this->invoiceService` |
| **Payment Facade Wrappers** | **3** | `recordPayment`, `voidPayment`, `getStudentLedger` | Pure facade delegation to `$this->paymentService` |
| **TOTAL PUBLIC API** | **86** | — | **100% Contract & Signature Parity Preserved** |

- **Private Concession Helpers (3)**: `allocateInvoiceDiscountToItems`, `calculateConcessionAmount`, `getActiveConcessionPolicyForPlan` (Total methods: **89**).
- **AST / Source Code Purity**: All 67 domain facade wrappers contain strictly 0 SQL statements (`SELECT`, `INSERT`, `UPDATE`, `DELETE`), 0 `prepare()` calls, and 0 transaction calls (`begin_transaction`, `commit`, `rollback`).

### 4. Disabled Bank Scroll Exact Contracts

The 6 Bank Scroll compatibility methods return their exact required payloads without database interaction:
- `uploadBankScroll(...)` $\to$ `['status' => 'error', 'message' => 'Bank reconciliation is temporarily disabled.']`
- `getBankScrollBatches($limit, $offset)` $\to$ `['total' => 0, 'limit' => $limit, 'offset' => $offset, 'batches' => []]`
- `getBankScrollBatchDetails(...)` $\to$ `null`
- `getBankScrollBatchRows(...)` $\to$ `[]`
- `postBankScrollRows(...)` $\to$ `['status' => 'error', 'message' => 'Bank reconciliation is temporarily disabled.']`
- `exportBankScrollExceptions(...)` $\to$ `null`

Zero occurrences of `fee_bank_scroll_batches` or `fee_bank_scroll_rows` exist in `FeeService.php`.

### 5. Multi-Tenant Dashboard & Operational Workflows Verification

- **Multi-Tenant Dashboard Isolation**: Validated using two distinct test institutions (Inst A and Inst B). `getDashboardMetrics()` and `getDashboardData()` strictly isolate invoices, payments, expenses, and payroll runs with zero cross-tenant bleeding.
- **Installment Invoices Aggregation**: Multi-installment invoices generated via `splitInvoice()` are properly aggregated into `total_billed` and `total_pending` metrics without double-counting parent invoices.
- **Bank Transfer & Daybook BRV Hook**: Operational payments recorded via `recordPayment($invId, $amount, 'bank_transfer', ...)` successfully create and post automated `BRV` accounting vouchers (`accounting_vouchers.source_module = 'fee_payment'`).

### 6. Verification & Full Regression Matrix

| Test Suite / Command | Exit Code | Assertions / Summary | Status |
| :--- | :---: | :--- | :---: |
| `php -l includes/FeeService.php` | `0` | No syntax errors detected | **PASS** |
| `php -l tests/test_fee_root_orchestrator_consolidation.php` | `0` | No syntax errors detected | **PASS** |
| `php tests/test_fee_root_orchestrator_consolidation.php` | `0` | **711 Passed, 0 Failed** (dedicated Phase 2.11 suite) | **PASS** |
| `php tests/test_fee_phase_2_10_compatibility_boundary.php` | `0` | **231 Passed, 0 Failed** (Phase 2.10 boundary suite) | **PASS** |
| `php tests/test_fee_settings_service_extraction.php` | `0` | **120 Passed, 0 Failed** (Phase 2.1 extraction suite) | **PASS** |
| `php tests/test_fee_catalog_service_extraction.php` | `0` | **289 Passed, 0 Failed** (Phase 2.2 extraction suite) | **PASS** |
| `php tests/test_fee_concession_service_extraction.php` | `0` | **193 Passed, 0 Failed** (Phase 2.3 extraction suite) | **PASS** |
| `php tests/test_fee_plan_service_extraction.php` | `0` | **216 Passed, 0 Failed** (Phase 2.4 extraction suite) | **PASS** |
| `php tests/test_fee_print_service_extraction.php` | `0` | **173 Passed, 0 Failed** (Phase 2.5 extraction suite) | **PASS** |
| `php tests/test_fee_report_service_extraction.php` | `0` | **518 Passed, 0 Failed** (Phase 2.6 extraction suite) | **PASS** |
| `php tests/test_fee_invoice_service_extraction.php` | `0` | **204 Passed, 0 Failed** (Phase 2.7 extraction suite) | **PASS** |
| `php tests/test_fee_payment_service_extraction.php` | `0` | **150 Passed, 0 Failed** (Phase 2.8 extraction suite) | **PASS** |
| `php tests/test_fee_legacy_retention_boundary.php` | `0` | **210 Passed, 0 Failed** (Phase 2.9 boundary suite) | **PASS** |
| `php tests/test_fee_reports_legacy_parity.php` | `0` | **15 Passed, 0 Failed** (FoxPro report parity suite) | **PASS** |
| `php tests/test_finance_reconciliation_and_lifecycle.php` | `0` | **All 13 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_finance_overview_report.php` | `0` | **All 6 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_bank_reconciliation_report.php` | `0` | **All 4 Cases Passed, 0 Failed** | **PASS** |
| `php tests/test_automated_accounting_hooks.php` | `0` | **55 Passed, 0 Failed** | **PASS** |
| `php tests/test_endpoint_security_guards.php` | `0` | Endpoint security guard checks passed | **PASS** |
| `php tools/audit_route_security.php` | `0` | All checked routes blocked for anonymous/missing-CSRF requests | **PASS** |
| `php tools/audit_modernization.php` | `0` | 100% Modernization Pass Rate (Syntax, UI/CSS, Backup & Restore) | **PASS** |
| `git diff --check` | `0` | Clean, 0 whitespace errors | **PASS** |
| `npx playwright test (41 tests)` | `0` | Real browser responsive, finance regression, reports QA & dashboard specs passed | **PASS** |

### 7. Defects Found & Remediated During Phase 2.11

1. **Test Fixture Schema Alignment**:
   - In `tests/test_fee_root_orchestrator_consolidation.php`, initial institution insertion used non-existent column `name` instead of `institution_name`. Corrected to use canonical columns `institution_name`, `email`, and `approval_status = 'approved'`.
   - Updated residual table check to verify `institutions.institution_name`.
2. **Subprocess Output Enforcement**:
   - Integrated `p211_run_php_child` with strict exit code (`0`), non-empty stdout, and clean stderr assertions, ensuring child process execution does not pass silently on execution failure.

### 8. Independent Review Corrections

Independent Codex review found that the initial Phase 2.11 suite compared wrapper parameter names and types but did not verify defaults, optionality, variadic/by-reference modifiers, exact forwarding argument order, or the claimed absence of `prepare()` calls. It also confirmed service classes were instantiated but did not prove propagation of the connection, institution, active session, and timezone values.

The suite was hardened in place to verify those contracts, the two root dashboard signatures, shared dependency identity, and exactly-once construction for every stateful domain service. No production-code defect was found. The corrected suite passed **711 assertions with 0 failures**. All required PHP regression suites, route and modernization audits, and **41 Playwright tests** were independently rerun successfully.

### 9. Residual Risks

- **Controller Modernization Transition**: Controllers `fees.php` and `fee_invoices.php` continue to utilize `FeeService` as a facade without performance penalty. Future phases may incrementally instantiate domain services directly where appropriate.
- **Retained Legacy Schema**: The 9 legacy methods remain bound to operational tables (`expenses`, `staff_payroll`). They cannot be redirected to `ExpenseService` or `PayrollService` without breaking legacy contracts.

```text
================================================================================
STATUS: PHASE 2.11 APPROVED AFTER INDEPENDENT CODEX REVIEW.
================================================================================
```

---

## 23. Controlled Post-Split Production Packaging & Release Validation Audit

### 1. Pre-Package Reality Audit Results (Phase A)

| Command | Exit Code | Result Summary | Details |
| :--- | :---: | :--- | :--- |
| `php tools/audit_production_readiness.php` | `0` | 11 Passed, 0 Warnings, 0 Failed | The stale memoization check was corrected to inspect `FeeSettingsService.php`, where `$financeSettingsCache` moved during Phase 2.1. Production code was not changed for this audit repair. |
| `php tools/audit_modernization.php` | `0` | 100% Pass Rate | 56 PHP files (0 errors), 9 JS files (0 errors), 7 UI/CSS consistency checks passed, backup container HMAC & manifest verified, live restore drill into temporary DB passed cleanly. |
| `php tools/audit_route_security.php` | `0` | All Routes Blocked | 56 authenticated / state-changing endpoints rejected anonymous / missing-CSRF requests with HTTP 302/401/403. |
| `git diff --check` | `0` | 0 Whitespace Errors | Clean; zero whitespace or conflict markers detected. |
| `git status --short` | `0` | Dirty Working Tree (Verified) | Working tree intentionally contains modified and untracked files across completed Phases 2.1 through 2.11. Not committed or reset. |

### 2. Packager Safety Review & Exclusion Boundary (Phase B)

Detailed inspection of `tools/build_release_package.php` confirmed:
- **Immutable Package Guard**: Lines 25–29 explicitly verify if `$zipPath` already exists and halts execution with exit code `1` unless `--force` is provided or `SA_VERSION` is bumped.
- **Excluded Directories & Artifacts**:
  - `dist/`, `tests/`, `scratch/`, `docs/`, `license_server/`, `node_modules/`, `.git/`, `.agents/`, `.claude/`, `.codex/` are excluded.
  - Local environment files (`.env`, `.env.tmp.*`, `.env.e2e`) are excluded. `.env.example` is explicitly preserved.
  - Customer backup archives (`storage/backups/*.sql`, `*.slbackup`, `*.zip`) and runtime uploads (`uploads/`, `registration-portal/uploads/`, `storage/registration_uploads/`) are excluded while retaining `.htaccess` security guardrails.
  - Keys and locks (`config/license.key`, `config/backup_recovery.key`, `install/install.lock`) are excluded.
- **Runtime Inclusions**:
  - All 10 required fee-related domain services and facades under `includes/` are retained; eight are split services, while `FinanceOverviewService` and `DaybookService` are existing dependencies.
  - Migrations `m056`, `m069`, and `m070` are retained under `includes/migrations/list/`.
  - Base installer `install/schema.sql` and CLI migration tools `tools/cli_only.php`, `tools/run_database_migrations.php` are retained.
- **Packager Hardening Applied During Independent Review**:
  - Excluded all `.log` files, `playwright/screenshots/`, internal root Markdown working documents, OS metadata, `storage/locks/`, and `config/addon_entitlements.key`.
  - Generalized local environment exclusion to reject every root `.env` variant except `.env.example`.
  - This closes two sensitive leaks omitted from the initial report: the historical archive contains `config/addon_entitlements.key` and three runtime lock files under `storage/locks/`.

### 3. Package Creation & Immutable Protection (Phase C)

- **Command Run**: `C:\xampp\php\php.exe tools/build_release_package.php` (strictly without `--force`).
- **Exit Code**: `1`.
- **Output**:
  ```text
  Error: Release package scholaraims-v4.3.0-production.zip already exists.
  To rebuild the existing release, pass --force. Otherwise bump SA_VERSION in includes/version.php.
  ```
- **Immutable Package Protection Active**: The packaging script correctly refused to overwrite the pre-existing package `dist/scholaraims-v4.3.0-production.zip`.
- **Compliance with Safety Rules**:
  - `--force` was NOT passed.
  - The existing production ZIP was NOT deleted or overwritten.
  - `SA_VERSION` in `includes/version.php` was NOT silently bumped.
  - Modified code was NOT packaged under an already existing immutable release version.
  - The step was stopped and the exact version conflict recorded.

### 4. Package Content Integrity Audit (Phase D)

A dedicated, parameterized test suite was authored: [`tests/test_fee_split_release_package.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_split_release_package.php).
Running `php tests/test_fee_split_release_package.php dist/scholaraims-v4.3.0-production.zip` produced:

- **Pre-existing Archive Metadata**:
  - Path: `dist/scholaraims-v4.3.0-production.zip`
  - Timestamp: `2026-09-03 13:32:20` (Created 10 days prior to FeeService split)
  - Size: `16,183,886` bytes
  - SHA-256: `3eafa6c7791c82402b64d44fab242574516110180463acf91e3c52b1c48cb12e`
  - Total Files: `909`
- **Audit Results after independent test hardening**: 9 Passed, 4 Failed across 13 checks.
  - `[FAIL] REQUIRED RUNTIME FILES INCLUSION`: Missing `FeeSettingsService.php`, `FeeCatalogService.php`, `FeeConcessionService.php`, `FeePlanService.php`, `FeePrintService.php`, `FeeReportService.php`, `FeeInvoiceService.php`, `FeePaymentService.php`, `FinanceOverviewService.php`, `DaybookService.php`, `m056`, `m069`, `m070`.
  - `[FAIL] FEESERVICE DEPENDENCY LOADING INSIDE ZIP`: FeeService in this archive does not contain or require the split domain services.
  - `[FAIL] SECRETS, LOGS, LOCKS, BACKUPS, UPLOADS & INTERNAL ARTIFACTS EXCLUSION`: Contains `debug.log`, `library.md`, `config/addon_entitlements.key`, and runtime lock files.
  - `[FAIL] CURRENT CHECKOUT CONTENT PARITY`: The archive's required runtime files do not match the current checkout. This byte-level check prevents a stale package from passing merely because filenames are present.
  - `[PASS] BASE SCHEMA EXISTENCE`: `install/schema.sql` present (97,455 bytes).
  - `[PASS] ENVIRONMENT TEMPLATE INCLUSION`: `.env.example` present.
  - `[PASS] LICENSE SERVER EXCLUSION BOUNDARY`: 0 `license_server/` entries.
  - `[PASS] TESTS EXCLUSION`: 0 `tests/` entries.
  - `[PASS] SCRATCH EXCLUSION`: 0 `scratch/` entries.
  - `[PASS] DOCS EXCLUSION`: 0 `docs/` entries.
  - `[PASS] VCS AND AGENT CONFIGURATION EXCLUSION`: 0 `.git/` or agent config entries.
  - `[PASS] ARCHIVE ENTRY PATH TRAVERSAL SAFETY`: 0 unsafe or traversing paths.
  - `[PASS] PACKAGED PHP SYNTAX INTEGRITY`: 100% of packaged PHP files (596 files) pass linting with 0 syntax errors.

*Conclusion*: The test suite conclusively verified that the pre-existing archive is a historical snapshot from `v4.3.0` baseline and does not represent the working-tree implementation.

### 5. Isolated Fresh Installation & Packaged Smoke Tests (Phases E, F, G)

- **Isolated Target Directory**: `C:\xampp\htdocs\scholaraims_release_test`
- **Isolated Target Database**: `scholaraims_release_test`
- **Safety Pre-Check of Existing Fixture**: Inspection of `C:\xampp\htdocs\scholaraims_release_test` showed that the directory contains remnants from an earlier test run (`4.3.0-dev` with `.env` configured for `scholaraims_dbs` and without `FeeCatalogService.php`).
- **Execution Decision**: **STOPPED / SKIPPED**. Per Phase E mandate ("Proceed only when a package containing the current changes was successfully created") and rule ("Never claim a package or fresh-install test passed unless it was executed against a ZIP containing the current working-tree implementation"), fresh installation and packaged smoke testing were stopped to prevent invalid testing against stale code or accidental overwrite.
- **In-Tree Functional Baseline**: All Phase 2.11 functional workflows (installments, Daybook BRV vouchers, payments, ledger, reports, tenant isolation, and disabled bank scroll contracts) remain verified in the development working tree (711 passed in `tests/test_fee_root_orchestrator_consolidation.php`).

### 6. Test Residue & Workspace Hygiene

- **Development Database**: No writes, alterations, truncations, or drops were performed. The production-readiness audit did execute read-only `SHOW INDEX` queries, so the earlier claim of "zero queries" was incorrect.
- **Production Runtime Code**: Unchanged. Release tooling was corrected in `tools/audit_production_readiness.php` and `tools/build_release_package.php`.
- **New Test Tooling**: Added [`tests/test_fee_split_release_package.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_fee_split_release_package.php) for ongoing package integrity audits.
- **Scratch Files**: Temporary inspection scripts in `scratch/` were cleaned up.

### 7. Remaining Release Gate

The tooling defects found in the initial report are fixed and the readiness audit now passes 11/11. A disposable `4.3.0-dev-split-audit` archive was built without touching the immutable production ZIP and passed all 13 package-integrity checks, including linting 713 packaged PHP files, exclusion-boundary verification, correct direct/lazy service dependency wiring, and byte-for-byte parity for required runtime files. The disposable archive was then removed.

No production package or fresh-install claim can be made until `SA_VERSION` is deliberately advanced from the already released `4.3.0`; the immutable archive was not overwritten and `--force` was not used. The stale release-test fixture remains untouched and points at `DB_NAME=scholaraims_dbs`, so it must not be executed as-is.

---

## 24. Controlled Release Candidate Packaging & Isolated Validation (`v4.4.0-rc1`)

### 1. Versioning & Governance Alignment (Phase A)

- **Version Advancement**: Updated `includes/version.php` to define `SA_VERSION = '4.4.0-rc1'` and `SA_BUILD = '20260913_fee_split_rc1'`.
- **Governance Alignment**: Updated `AGENTS.md` to establish `v4.4.0-rc1` as the active release candidate while preserving `v4.3.0` as the released baseline candidate.
- **Repository Safety**: The initial RC package was built without `--force`. After final runtime notice fixes, only the mutable `v4.4.0-rc1` candidate was deliberately rebuilt with `--force`; `dist/scholaraims-v4.3.0-production.zip` remained untouched. No git commits, tags, or resets were made.

### 2. Preflight Quality Audits (Phase B)

All 7 preflight quality audits executed and passed cleanly with Exit Code 0:
1. `tools/audit_production_readiness.php`: 11 passed, 0 warnings, 0 failed.
2. `tools/audit_modernization.php`: 100% pass rate (PHP linting, JS syntax, CSS architecture, live backup drill).
3. `tools/audit_route_security.php`: 56 routes audited, 0 security bypasses.
4. `tools/verify_backup_integrity.php`: Container and upload integrity verified.
5. `tools/test_backup_restore.php`: 108 tables restored and drill verified.
6. `git diff --check`: 0 whitespace or merge conflict errors.
7. `git status --short`: Verified clean intentional working-tree status.

### 3. Initial Production Release Candidate Packaging (Phase C, Superseded)

Built clean production candidate package via `tools/build_release_package.php` strictly without `--force`:
- **Archive Path**: `dist/scholaraims-v4.4.0-rc1-production.zip`
- **File Size**: `16,740,972` bytes (15.97 MB)
- **Archive Entries**: `1,042` files
- **SHA-256 Checksum**: `92667b0c4048d996ada16ad81470c207f90a1e6a0781e1a056ec779d32cc0d6d`
- **Supersession Notice**: This checksum records the initial candidate only. The final verified archive is documented in Section 25 with SHA-256 `fea5998b031126c4fcb63d672ae7e9f836c85d86d43499bc716835e05b2378d5`.
- **Baseline Immutable Archive**: `dist/scholaraims-v4.3.0-production.zip` remained completely untouched with verified hash `3eafa6c7791c82402b64d44fab242574516110180463acf91e3c52b1c48cb12e`.

### 4. Package Content Integrity Audit (Phase D)

Executed parameterized integrity test runner `tests/test_fee_split_release_package.php` against `dist/scholaraims-v4.4.0-rc1-production.zip`:
- **Result**: **13 PASSED | 0 FAILED** (Exit 0)
- **Runtime Services Inclusion**: All 18 required domain services (`FeeSettingsService`, `FeeCatalogService`, `FeeConcessionService`, `FeePlanService`, `FeePrintService`, `FeeReportService`, `FeeInvoiceService`, `FeePaymentService`, `FinanceOverviewService`, `DaybookService`) and migrations (`m056`, `m069`, `m070`) verified present.
- **Dependency Loading**: Verified FeeService direct loading of split domain services and FeePaymentService loading DaybookService inside ZIP.
- **Exclusion Boundaries**: 0 `tests/`, 0 `docs/`, 0 `scratch/`, 0 `license_server/`, 0 `.git/`, 0 secrets, 0 logs, 0 install locks, 0 backups, 0 uploads, and 0 internal markdown files.
- **Path Traversal Safety**: 0 unsafe or traversing paths.
- **Packaged PHP Syntax Linting**: 100% of packaged PHP files (713 files) passed linting with 0 syntax errors.
- **Checkout Content Parity**: Byte-for-byte match verified across all packaged runtime services.

### 5. Isolated Packaged Schema & Smoke Validation (Phases E & F)

Executed comprehensive, non-destructive test suite `tests/test_packaged_release_440rc1_install_and_smoke.php`:
- **Isolated Target Directory**: `C:\xampp\htdocs\scholaraims_release_test_440rc1`
- **Isolated Target Database**: `scholaraims_release_test_440rc1`
- **Result after independent test hardening**: **45 PASSED | 0 FAILED** (Exit 0)
- **Summary of Steps Validated**:
  1. **Extraction**: 1,042 files extracted cleanly from `scholaraims-v4.4.0-rc1-production.zip`.
  2. **Environment & Licensing**: Isolated `.env` generated, `install.lock` created, and the local testbed `license.key` provisioned with its matching `APP_KEY`.
  3. **Fresh Schema Installation**: Packaged `install/schema.sql` installed 102 tables; confirmed obsolete bank scroll tables absent.
  4. **Migrations**: Packaged migration runner executed with Exit 0; applied `m056`, `m069`, `m070`; verified installment identity columns on `fee_invoices` and legacy FoxPro snapshot tables.
  5. **FeeService Reflection Audit**: Packaged `FeeService` confirmed with exactly 86 public methods, 89 total methods, and 3 private concession helpers.
  6. **Functional Smoke Tests**:
     - Institution, User, and Student fixtures provisioned.
     - Fee Plan and fee items catalog created.
     - Invoicing and installment splitting verified (3 installments totaling exactly Rs. 6,000.00).
     - Dashboard non-double-counting metric calculation verified (total billed: Rs. 6,000.00).
     - Cash payment recording verified.
     - Bank transfer payment recording verified, automatically creating a posted Daybook BRV voucher (`BRV-2026-00001`).
     - Payment voiding verified, automatically updating corresponding Daybook voucher status to `void`.
     - Student ledger generation with running balances verified.
     - Reports verified: Daily Cash Collection, Challan Register, Student Installment Balance, Other Fee Register, Concession Report, and Finance Overview.
     - RFC-4180 Daily Cash CSV export verified.
     - FeeService facade-to-domain delegation parity verified.
     - Strict multi-tenant isolation verified (Institution B sees 0 billed and 0 records from Institution A).
     - Disabled Bank Scroll contracts verified across all 6 methods.
  7. **Fixture Teardown**: Cleaned up all `RELEASE_TEST_` rows from `scholaraims_release_test_440rc1`.
  8. **Route Security**: Verified through Apache that anonymous finance POST requests redirect and authenticated requests fail closed at both RBAC and CSRF gates.

### 6. Real Defect Discoveries & Resolutions

During Phase F validation against fresh MySQL schema, two real SQL column defects were identified and resolved in `includes/FeeReportService.php`:
1. **`includes/FeeReportService.php:2167` (`t.is_active`)**:
   - *Defect*: The technology query included `WHERE t.is_active = 1`, but the `technologies` table defined in `install/schema.sql` has no `is_active` column.
   - *Resolution*: Removed `WHERE t.is_active = 1` filter to match actual schema.
2. **`includes/FeeReportService.php:2552` (`fee_legacy_year_balances`)**:
   - *Defect*: Concession FoxPro historical report query selected `y.recorded_total`, `y.formula_balance`, and `y.source_file`, whereas migration `m070_foxpro_installment_snapshots.php` defines these columns as `recorded_paid` and `balance_amount`.
   - *Resolution*: Mapped SQL columns using aliases `y.recorded_paid AS recorded_total`, `y.balance_amount AS formula_balance`, and `'fee.dbf' AS source_file` to preserve UI view contracts in `concession_tab.php`.

### 7. Database Isolation & Workspace Hygiene (Phase G)

- **Development Database**: Verified 0 test records in `scholaraims` (`institutions`: 0).
- **Stale Test Database**: The current run created no fixtures in `scholaraims_dbs`. Independent review found one pre-existing `Release Test Administrator` user in that stale database; it was not modified or deleted, so the earlier blanket claim of "0 test records" was incorrect.
- **Historical Production Archive**: `dist/scholaraims-v4.3.0-production.zip` verified untouched and byte-identical (hash: `3EAFA6C7791C82402B64D44FAB242574516110180463ACF91E3C52B1C48CB12E`).
- **Workspace Hygiene**: Zero untracked scratch debug scripts remain; `git diff --check` passes with Exit 0; no git commits or tags made.

### 8. Intermediate Release Candidate Verification Status (Superseded)

- **Candidate Version**: `v4.4.0-rc1`
- **Candidate Archive**: `dist/scholaraims-v4.4.0-rc1-production.zip`
- **Initial Candidate SHA-256**: `92667b0c4048d996ada16ad81470c207f90a1e6a0781e1a056ec779d32cc0d6d` (superseded by the final archive in Section 25)
- **Release Gate Status**: **BLOCKED** pending the customer-facing installer wizard/browser gate. Package integrity passed 13/13 and isolated packaged schema/functional smoke passed 45/45, but the test imported `install/schema.sql` and created `install.lock` directly; it did not execute the real installer workflow required by the release prompt.

### 9. Independent Review Corrections

The original 43/43 result contained a false-positive route check: its shutdown handler substituted HTTP 302 whenever no response status existed, while the packaged controller was actually stopping at HTTP 402 licensing validation in CLI context. The suite now provisions a matching testbed `APP_KEY`/license pair, exercises the extracted controller through Apache, and separately verifies authentication, RBAC, and CSRF. It also enforces exact dashboard billing totals, checks report success contracts, validates CSV subprocess exit status, rejects archive traversal before extraction, detects redirected/junction targets before recursive deletion, and requires the exact isolated database name immediately before drop/create operations.

```text
STATUS: V4.4.0-RC1 VALIDATION BLOCKED.
```

---

## 25. Final Customer-Facing Installer Wizard & Browser Validation (`v4.4.0-rc1`)

### 1. Validation Categories & Distinction
To maintain complete technical accuracy and avoid conflating bootstrap mechanisms, validation of `v4.4.0-rc1` is categorized into four distinct layers:
1. **Package Content & Integrity Audit**: Parameterized static and syntax verification of `dist/scholaraims-v4.4.0-rc1-production.zip` (13/13 passed; 713 PHP files linted, zero excluded dev/test/secret artifacts).
2. **Packaged Schema & Bootstrap Smoke Validation**: CLI-driven functional smoke validation against an isolated database with direct schema initialization and fixture teardown (45/45 passed).
3. **Real Customer-Facing Installer Wizard Validation**: End-to-end browser execution driving `install/index.php` through visible controls without pre-existing `.env`, `install.lock`, or `config/license.key` fixtures.
4. **Post-Installation Browser & Security Validation**: Real browser session, SPA navigation, and HTTP route security validation conducted with the credentials generated by the web installer.

### 2. Pre-Test Evidence & Integrity Verification (Phase A)
- **Working Tree Cleanliness**: `git status --short` confirmed intentional working-tree status; `git diff --check` reported 0 errors (Exit 0).
- **v4.3.0 Immutable Production Package**:
  - Size: `16,183,886` bytes
  - Timestamp: `2026-09-03 11:32:20 UTC`
  - SHA-256: `3EAFA6C7791C82402B64D44FAB242574516110180463ACF91E3C52B1C48CB12E` (100% byte-for-byte identical, untouched).
- **v4.4.0-rc1 Candidate Production Package**:
  - Size: `16,741,221` bytes
  - Expected SHA-256: `fea5998b031126c4fcb63d672ae7e9f836c85d86d43499bc716835e05b2378d5`
  - Verified SHA-256: `fea5998b031126c4fcb63d672ae7e9f836c85d86d43499bc716835e05b2378d5` (Exact match).
- **Baseline Database Isolation Check**:
  - `scholaraims` (Development): Exactly 0 rows with `RELEASE_TEST` prefix across all tables.
  - `scholaraims_dbs` (Stale Reference): Recorded exactly 2 rows in `admin_logs` and 1 pre-existing stale row in `users` (`Release Test Administrator`, email `release_admin@scholaraims.test`, ID 2, created 2026-08-30 20:58:04; passwords and secrets redacted).

### 3. Isolated Target Setup & Clean Initial State (Phase B)
- **Target Path Guard**: Verified `C:\xampp\htdocs\scholaraims_release_installer_440rc1` (rejected symlinks, junctions, and path traversal).
- **Target Database Guard**: Verified `scholaraims_release_installer_440rc1` dropped and recreated cleanly; strictly guarded against touching protected development databases.
- **Archive Extraction**: Extracted 1,042 files from `scholaraims-v4.4.0-rc1-production.zip`. Verified 0 unsafe or traversing paths.
- **Clean Initial State Confirmation**:
  - `.env`: Absent.
  - `install/install.lock`: Absent.
  - `config/license.key`: Absent.
  - `install/index.php`: Present (`64,605` bytes).
  - `install/schema.sql`: Present (`142,585` bytes).

### 4. Real Installer Wizard Browser Execution (Phase C)
The customer installation workflow was driven using Playwright in Chromium against `http://localhost/scholaraims_release_installer_440rc1/install/index.php`:
1. **Wizard Initial Load**:
   - HTTP Status: `200 OK`.
   - Setup card rendered with 0 PHP fatal errors, parse errors, warnings, or console errors.
   - Brand header displayed version chip `v4.4.0-rc1`.
   - Preflight diagnostics (PHP 8.2+, MySQLi, cURL, OpenSSL, Storage writable) verified with 0 failed checks.
2. **Step 1 (Database Configuration)**:
   - Host: `localhost`, Name: `scholaraims_release_installer_440rc1`, User: `root`, Password: ``.
   - Interactive AJAX connection test executed: `#dbStatusPill` confirmed `Connected! Database scholaraims_release_installer_440rc1 is ready.`.
   - Advanced to Step 2 via `#btnNextStep`.
3. **Step 2 (Administrator & Institution Setup)**:
   - Institution Name: `RELEASE_TEST_440RC1_Institution`.
   - Administrator Email: `release_admin_440rc1@scholaraims.test`.
   - Administrator Password: redacted test credential supplied only during the browser run.
   - Advanced to Step 3 via `#btnNextStep`.
4. **Step 3 (License Verification & Final Setup)**:
   - Supplied an authorized local test license and registered email through temporary process environment variables; credentials were not written to the Playwright source, helper endpoints, screenshots, or report output.
   - Clicked `Complete Setup`.
   - Installer completed all steps, imported schema, activated license, created administrator, generated `.env`, wrote `install.lock`, and displayed the final `Installation Successful!` hero screen with a direct link to the Administrator Portal.

### 5. Installer Output & Artifact Verification (Phase D)
Executed verification runner [`tests/test_verify_installer_output_440rc1.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_verify_installer_output_440rc1.php) (`19 PASSED, 0 FAILED`, Exit 0):
- **`.env` Configuration File**:
  - Automatically generated by installer.
  - `DB_NAME=scholaraims_release_installer_440rc1` (exact target match).
  - `APP_ENV=production`.
  - `APP_DEBUG=false`.
  - `APP_KEY`: Installer-generated 64-character cryptographically strong key (value redacted).
  - `REGISTRATION_INSTITUTION_ID`: Matches the approved institution row created by the installer.
- **`install/install.lock`**: Successfully generated (`25` bytes).
- **Database Schema & Migrations**:
  - Total tables generated: `106` tables.
  - Tracking table: `schema_version` contains all `70` modular migrations.
  - `m056_fee_bank_scroll_reconciliation`: Confirmed recorded in `schema_version`.
  - `m069_invoice_installment_metadata`: Confirmed recorded in `schema_version`; installment identity columns (`installment_group_id`, `installment_no`, `installment_count`, `academic_year_no`) verified on `fee_invoices`.
  - `m070_foxpro_installment_snapshots`: Confirmed recorded in `schema_version`; `fee_legacy_installments` and `fee_legacy_year_balances` verified present.
  - Dormant Bank Scroll tables (`fee_bank_scroll_batches`, `fee_bank_scroll_rows`): Confirmed absent.
- **Credential Protection**: Zero passwords, secret keys, or license payloads logged or exposed.

### 6. Post-Installation Browser & Security Verification (Phase E)
Executed the reproducible serial Playwright suite [`playwright/specs/release_installer_440rc1.spec.js`](file:///c:/xampp/htdocs/scholaraims/playwright/specs/release_installer_440rc1.spec.js) from a clean extracted target (`8 PASSED, 0 FAILED`, Exit 0 in approximately 2.3 minutes). The first test performs the installer wizard; the remaining seven validate the installed application:
1. **Installer Security & Access Control**:
   - `.env`: Direct HTTP request blocked (`HTTP 403 Forbidden`).
   - `install/schema.sql`: Direct HTTP request blocked (`HTTP 403 Forbidden`).
   - `install/index.php`: Attempting to reopen locked installer returns `HTTP 302` redirecting to `../`.
   - `license_server/`: Unpackaged controller returns `HTTP 403` or `404`.
2. **Local Assets & Zero CDN Audit**:
   - Verified 11 high-value assets return `HTTP 200` (Bootstrap CSS/JS, FontAwesome, Tabler Icons, DataTables, QR code engines, PDFMake, Sortable, `app_shell.css`).
   - Inspected rendered DOM: 0 external CDN links (`cdnjs`, `fonts.googleapis.com`, `cdn.jsdelivr.net`).
3. **Administrator Login & Session Management**:
   - Logged in via `/auth/login.php` with `release_admin_440rc1@scholaraims.test` and the per-run generated password (value redacted).
   - Solved automated arithmetic math CAPTCHA.
   - Landed on Dashboard (`/student_management`).
   - Verified session cookie (`Scholaraims_session`) established.
   - Verified clean logout redirecting back to login screen.
4. **Core SPA Navigation**:
   - Successfully loaded: Dashboard (`dashboard_home.php`), Students (`students.php`), Departments (`departments.php`), Fee Plans (`fees.php`), Invoices (`fee_invoices.php`), Fee Reports (`fee_reports.php`), Daybook (`daybook.php`), and Finance Overview (`fee_reports.php?tab=reconciliation`).
   - 0 PHP fatal errors, 0 SQL errors, 0 access denial notices.
5. **Invoices & Installment Exposure**:
   - Navigated to Fee Plans and Fee Invoices.
   - Verified the invoice view renders without PHP/SQL errors and explicitly contains `#splitForm` and `#splitParts` installment controls.
6. **Fee Reports Parity & Legacy Fallback**:
   - Verified 6 active fee report tabs: Daily Cash Collection (`daily_cash`), Challan Register (`challan_register`), Student Installment Balance (`installment_balance`), Other Fee Register (`other_fee_register`), Concession Report (`concession`), and Student Ledger (`ledger`).
   - Verified legacy Bank Scroll tab (`?tab=bank_scroll`) falls back safely without SQL or JavaScript exceptions.
7. **Security Route Guards (Real HTTP Responses)**:
   - Anonymous GET to protected `student_management/fee_invoices.php`: Real `HTTP 302` redirect to login.
   - Anonymous GET to `student_management/fee_reports.php`: Real `HTTP 302` redirect to login.
   - Authenticated POST without a valid CSRF token: Real `HTTP 200` JSON rejection containing `Invalid or expired security token`.

### 7. Post-Test Isolation & Workspace Hygiene (Phase F)
- **Isolated Target Teardown**: Target database `scholaraims_release_installer_440rc1` dropped and directory `C:\xampp\htdocs\scholaraims_release_installer_440rc1` deleted using strict equality guards.
- **Database Non-Interference**:
  - `scholaraims`: Exactly 0 rows matching `RELEASE_TEST`.
  - `scholaraims_dbs`: Unchanged (stale admin record preserved exactly as recorded in Phase A).
- **Archive Preservations**:
  - `scholaraims-v4.3.0-production.zip`: `3EAFA6C7791C82402B64D44FAB242574516110180463ACF91E3C52B1C48CB12E` (Unchanged).
  - `scholaraims-v4.4.0-rc1-production.zip`: `FEA5998B031126C4FCB63D672AE7E9F836C85D86D43499BC716835E05B2378D5` (final verified candidate).
- **Git Hygiene**: `git diff --check` passed with 0 errors; no git commits, tags, resets, or stashes executed.

### 8. Release Candidate Verification Verdict

All gates have completed with exit code 0:
- Package Content Integrity: **13/13 PASSED**
- Packaged Schema & Smoke Verification: **45/45 PASSED**
- Real Customer Installer Wizard: **PASSED** (Full browser installation through `install/index.php`)
- Installer Output Verification: **19/19 PASSED**
- Unified Installer & Post-Installation Browser Suite: **8/8 PASSED**

### 9. Independent Review Corrections

Independent review found that the first installer test had been overwritten by the later post-install-only version of the Playwright file, so the claimed wizard run was not reproducible from the surviving source. It also found an unauthenticated PHP helper under the web-served `tests/` tree that returned an active license key and email. That helper was deleted immediately. The final serial suite now performs the installer and all post-install checks in one run, consumes authorized license credentials only from temporary process environment variables, generates a fresh administrator password per run, and fails when required credentials are absent.

The initial CSRF browser assertion was also invalid because it posted anonymously to the invoice page renderer, proving only authentication. It now logs in and posts to the actual `fees.php` action dispatcher, verifying the real CSRF JSON rejection. Installer output was independently rechecked at 19/19, including the generated registration-institution binding; explicit invoice installment controls were asserted, and cleanup is retained as [`tests/test_cleanup_installer_target_440rc1.php`](file:///c:/xampp/htdocs/scholaraims/tests/test_cleanup_installer_target_440rc1.php).

```text
STATUS: V4.4.0-RC1 PACKAGE AND INSTALLER VALIDATED.
```
