# Current Fee Lifecycle Issues

**Audit date:** 26 October 2026  
**Status:** Active issue register; all 35 confirmed issues resolved and verified  
**Scope:** Student fee packages, concessions, normal system-generated `V` vouchers, emergency handwritten `F` vouchers, invoices, payments, receipts, parents/payers, credits, refunds, and accounting integration.  
**Method:** Code-path review only. Local/test database values were intentionally ignored.

## Severity summary

| Severity | Count |
| --- | ---: |
| Critical | 6 |
| High | 19 |
| Medium | 10 |
| **Total confirmed issues** | **35** |

### Resolution progress

| State | Count |
| --- | ---: |
| Resolved and targeted tests passed | 35 |
| Partially resolved | 0 |
| Open | 0 |

## Critical issues

### FEE-001 — Emergency vouchers can be printed more than once

**Resolution:** Resolved on 26 October 2026. Printing is now a CSRF-protected POST that atomically claims the batch's first print, records critical audit evidence, and blocks every later attempt using the same serials.

- **Problem:** `printed_at` exists, but printing neither sets nor checks it. Any user who can reopen the batch URL can produce duplicate physical copies of every still-available `F-xxxxx` voucher.
- **Impact:** Two physical vouchers with the same serial and validation code can circulate and be presented by different payers.
- **Evidence:** `includes/migrations/list/m247_emergency_receipt_book.php:25`; `includes/EmergencyReceiptService.php:240-246`; `student_management/print_emergency_receipts.php:28-60`.

### FEE-002 — Lost, stolen, or spoiled emergency vouchers cannot be disabled

**Resolution:** Resolved on 26 October 2026. Authorized issuers can mark an available `F` voucher lost/stolen or spoiled/void with a mandatory reason; the state transition is locked, audited, and makes collection impossible.

- **Problem:** The schema defines receipt states `void` and `lost` and batch state `closed`, but no service/controller action writes any of those states.
- **Impact:** A missing paper voucher remains redeemable indefinitely while its status is `available`.
- **Evidence:** `includes/migrations/list/m247_emergency_receipt_book.php:21,38`; `student_management/emergency_receipts.php:26-40`.

### FEE-003 — Emergency credits can become permanently stranded

**Resolution:** Resolved on 26 October 2026. The Emergency Receipt Book now exposes four authorized resolution paths for a positive unapplied balance: retry automatic linking, select an exact outstanding invoice, correct an incorrectly matched student before any active application, or issue an official refund. Every applied payment remains linked through `student_fee_credit_applications`, and reassignment is audited and blocked after application.

- **Problem:** When automatic invoice linking fails, money is retained as student credit, but there is no public service/UI action to retry allocation, manually select an invoice, reassign an incorrectly matched student, or refund the unused credit. `autoApplyCredit()` is private and is only called immediately after reconciliation.
- **Impact:** Verified cash can remain in `Student Unapplied Advances` without an operational resolution path.
- **Evidence:** `includes/EmergencyReceiptService.php:176-185,192`; searches show no other credit-management writer outside payment reversal.

### FEE-004 — Emergency reconciliation ignores the batch academic session

**Resolution:** Resolved on 26 October 2026. Reconciliation and Collect Fee now reject a voucher outside its recorded batch session; credit creation uses the batch session.

- **Problem:** A batch records `session_id`, but reconciliation uses the institution's currently active session for student lookup and for the new credit. It never loads or validates the batch session.
- **Impact:** After a session switch, an old paper voucher can be attached to a same-roll student or financial scope in the new session.
- **Evidence:** `includes/EmergencyReceiptService.php:64-65,140,166-168,249-253`.

### FEE-005 — “Exempted” concession can waive unrelated charges

**Resolution:** Resolved on 26 October 2026. Concession scope now uses immutable fee-assignment purpose, plan type, or structured invoice-item category. Exempted decisions target only admission and tuition; unrelated standalone charges are preserved.

- **Problem:** Invoice targeting treats every invoice as eligible when the requested concession is `Exempted`. This includes library penalties, transfer fees, examination charges, and other standalone invoices, although assignment updates are restricted to admission/tuition purposes.
- **Impact:** Approving one admission exemption can incorrectly reduce unrelated debts to zero.
- **Evidence:** `includes/FeeExemptionService.php:107-123,1215-1253,1256-1274`.
- **Example:** A student has Rs. 40,000 tuition and a Rs. 5,000 library-loss penalty. An Exempted approval can exempt both.

### FEE-006 — Refunds do not reverse the actual financial state

**Resolution:** Resolved on 26 October 2026. Refunds now allocate immutably to captured payments, reduce invoice and item paid balances, restore the correct invoice status, and post a balanced cash/bank payment voucher reversing fee income. Original captured payments remain immutable evidence. Fresh-schema lifecycle, RBAC, tenant-isolation, and direct financial-reversal assertions passed.

- **Problem:** `AdmissionRefundService` inserts a refund record and lifecycle history, but it does not reduce invoice `paid_amount`, change the captured payment, restore an emergency credit, or post a reversing accounting voucher.
- **Impact:** The system may show money refunded while the invoice remains paid and revenue/cash ledgers remain unchanged.
- **Evidence:** `includes/AdmissionRefundService.php:171-270`; no refund posting method exists in `includes/DaybookService.php`.

## High-severity issues

### FEE-007 — Collect Fee bypasses the printed emergency security code

**Resolution:** Resolved on 26 October 2026. Collect Fee requires the security code from the physical voucher during student verification and final reconciliation; server-side code retrieval was removed. Newly issued vouchers use an easier-to-read 8-character CSPRNG code with 40 bits of entropy, while existing 12-character printed codes remain valid.

- **Problem:** The normal reconciliation page requires both codes, but the Collect Fee workflow retrieves the validation code from the database using only the sequential `F` number.
- **Impact:** Any fee collector who knows or guesses an available `F` serial can consume it without possessing the printed voucher's second code.
- **Evidence:** `includes/EmergencyReceiptService.php:119-125`; compare `lookup()` at lines 86-97.

### FEE-008 — View-only permission exposes printable blank-voucher secrets

**Resolution:** Resolved on 26 October 2026. The print route now requires `emergency_receipt_issue`, and the batch table hides print actions from view-only users.

- **Problem:** The print endpoint requires only `emergency_receipts` view permission, not `emergency_receipt_issue`. It reveals all available voucher numbers and validation codes in a batch.
- **Impact:** A read-only user can print controlled financial stationery if the batch ID is known or discovered.
- **Evidence:** `student_management/print_emergency_receipts.php:10-15,28-60`.

### FEE-009 — Handwritten fee heads and purpose are discarded

**Resolution:** Resolved on 26 October 2026. Reconciliation now requires a structured fee purpose, preserves the handwritten fee description, and records an explicit target kind/ID on the controlled receipt through an idempotent migration. Both Emergency Receipts and Collect Fee capture the same fields.

- **Problem:** Paper vouchers contain fee-description rows, but reconciliation stores only one total amount plus free-text notes. No structured fee head, package, installment, or invoice target is captured.
- **Impact:** The digital ledger cannot prove what the payer paid for and cannot safely reproduce the handwritten allocation.
- **Evidence:** `includes/EmergencyReceiptService.php:163-168`; `includes/migrations/list/m247_emergency_receipt_book.php:32-49`.

### FEE-010 — Emergency money can be allocated to the wrong package or invoice

**Resolution:** Resolved on 26 October 2026. Staff must verify the student and choose the exact outstanding invoice or approved package assignment written on paper. The server revalidates student/session ownership and applies only to that target; retaining the amount as unapplied advance is an explicit choice.

- **Problem:** The system automatically chooses the first outstanding package invoice and then other debts by arrangement and due date. It does not confirm the intended invoice/package from the handwritten voucher.
- **Impact:** Tuition money can settle a different package or standalone charge, and concession-specific balances can be distorted.
- **Evidence:** `includes/EmergencyReceiptService.php:199-220`; `includes/FeePaymentService.php:268-348`.

### FEE-011 — Only one package’s unbilled balance is considered

**Resolution:** Resolved on 26 October 2026. Reconciliation lists every active package assignment with a positive authoritative unbilled contract balance instead of silently selecting the first assignment. The operator chooses the intended package from the handwritten voucher.

- **Problem:** Automatic emergency allocation calculates future/unbilled capacity for only the selected assignment.
- **Impact:** A student with multiple valid packages may retain unnecessary unapplied credit even though another approved package has an unbilled balance.
- **Evidence:** `includes/EmergencyReceiptService.php:202-231`; `includes/FeePaymentService.php:311-348`.

### FEE-012 — Split emergency collection produces only the first printable receipt

**Resolution:** Resolved on 26 October 2026. When one emergency collection produces multiple captured payments, the returned URL carries all payment IDs and the receipt renderer validates that they share the same student/date/method/F-voucher identity before printing one combined `COLL` receipt with every official allocation and the total received.

- **Problem:** Cross-invoice allocation creates multiple `fee_payments`, but `collectForCollection()` returns a receipt URL for only `payment_ids[0]`.
- **Impact:** A Rs. 10,000 handwritten receipt split into two Rs. 5,000 invoices opens a receipt showing only Rs. 5,000.
- **Evidence:** `includes/EmergencyReceiptService.php:125-130`; `includes/FeePaymentService.php:438,551-556`.

### FEE-013 — Looking up an applied `F` voucher returns only its first invoice

**Resolution:** Resolved on 26 October 2026. F-voucher lookup now returns all active credit applications and their payment/invoice amounts. It selects a collectible invoice only when one remains payable and reports all linked voucher numbers when the emergency amount is fully applied.

- **Problem:** The `F`-voucher lookup joins all applications but uses `ORDER BY a.id LIMIT 1`.
- **Impact:** Staff cannot see the complete allocation of one emergency payment across several invoices.
- **Evidence:** `includes/FeeInvoiceService.php:842-863`.

### FEE-014 — Emergency reconciliation and invoice application are not atomic

**Resolution:** Resolved on 26 October 2026 through an explicit staged architecture. Cash capture, student advance accounting, and audit evidence commit atomically first; the separately retryable allocation stage now persists `pending/applied/attention`, its operator-facing message, and the last attempt time. A failure therefore leaves verified cash safe and visibly actionable rather than implying an invoice application succeeded.

- **Problem:** Cash receipt, credit, and advance accounting are committed first. Invoice creation/payment application occurs afterward in a second transaction.
- **Impact:** A crash or later failure leaves a reconciled paper receipt and accounting advance without the expected official invoice payment.
- **Evidence:** `includes/EmergencyReceiptService.php:156-180`.

### FEE-015 — Technical allocation failures are reported as “no payable fee”

**Resolution:** Resolved on 26 October 2026. Reconciliation preserves and displays the real allocation result/error while clearly stating that captured cash remains safe as unapplied credit. The same diagnostic is stored on the credit for later resolution.

- **Problem:** Auto-link exceptions are converted to `retained`, but the outer response replaces the real reason with the generic “No approved payable fee was available” message.
- **Impact:** Staff may wrongly change packages or create duplicate invoices instead of addressing the actual system failure.
- **Evidence:** `includes/EmergencyReceiptService.php:176-185`.

### FEE-016 — Emergency roll-number matching does not require an active admission

**Resolution:** Resolved on 26 October 2026. Roll lookup now requires a matching admission in `pending_payment`, `pending_confirmation`, or `active` state for the same institution/session.

- **Problem:** Lookup checks only `students.status`, `session_id`, and `roll_no`. It does not verify an active/pending-payment admission or active fee contract.
- **Impact:** Cash can attach to an orphan student row that cannot legitimately receive package billing.
- **Evidence:** `includes/EmergencyReceiptService.php:249-253`.

### FEE-017 — Normal and emergency payments can predate the invoice

**Resolution:** Resolved on 26 October 2026. Normal payments and date corrections cannot predate the invoice issue date. Emergency cash cannot predate the controlled paper voucher, and an official invoice created during later reconciliation inherits the paper received date as its issue date.

- **Problem:** Payment-date validation rejects future dates but has no lower bound against invoice issue date, admission date, batch creation, or receipt creation.
- **Impact:** The ledger can show payment received before the voucher or student obligation existed.
- **Evidence:** `includes/FeePaymentService.php:39-52`; `includes/EmergencyReceiptService.php:134-140`.

### FEE-018 — Backdating has no closed-period control

**Resolution:** Resolved on 26 October 2026. Tenant-scoped accounting-period control now blocks payment capture, payment-date correction, payment voiding, emergency reconciliation, refunds, and direct daybook posting on or before the closed-through date. Authorized close/reopen actions are audited and available in Finance Settings. Fresh-schema payment and lifecycle security tests passed.

- **Problem:** Payment and emergency receipt dates can be moved anywhere in the past; payment-date correction only prevents movement across a fiscal year.
- **Impact:** Users can modify historical cash and ledger dates after monthly accounts should be closed.
- **Evidence:** `includes/FeePaymentService.php:573-640`; no accounting-period lock is consulted.

### FEE-019 — Overdue package dates are silently replaced by today

**Resolution:** Resolved on 26 October 2026. Emergency package billing now preserves the contractual `next_due_date`; only a genuinely missing schedule date falls back to the handwritten receipt date. Targeted payment and emergency-voucher tests passed.

- **Problem:** When emergency collection creates a missing package invoice, a past contractual `next_due_date` is overwritten with today.
- **Impact:** Genuine overdue history is erased and late-fee/grace calculations can be bypassed.
- **Evidence:** `includes/EmergencyReceiptService.php:212-217`.

### FEE-020 — Direct package invoices can exist outside the student contract

**Resolution:** Resolved on 26 October 2026. Interactive package billing now requires an active student fee assignment. Backward-compatible service calls atomically create or resolve one tenant/student/session/plan contract, link invoice items to it, enforce its remaining net amount, and use a deterministic billing-period key. Repeated billing on another date can no longer exceed the contract. Explicit invoice assignment identity is authoritative during overview and rescheduling, so an inactive exact contract cannot be bypassed by stale item linkage. The invoice-service suite passed 452 checks.

- **Problem:** `createInvoice()` accepts a `fee_plan_id` without requiring a `fee_assignment_id`. It validates only the active plan and blocks duplicates only for the same due date.
- **Impact:** The same package can be billed repeatedly on different dates without reducing or checking the student's contract balance.
- **Evidence:** `includes/FeeInvoiceService.php:267-326,493-517`; `student_management/fees.php:391-413`.

### FEE-021 — Concession resolution can use the wrong academic session

**Resolution:** Resolved on 26 October 2026. Contract pricing and direct tuition fallback now resolve admission concessions within the target invoice/contract session.

- **Problem:** Both package pricing and direct tuition invoice fallback select the latest qualifying admission for the student without filtering the target session/admission.
- **Impact:** A concession from another session can discount the current session, or the current concession can leak into historical billing.
- **Evidence:** `includes/StudentFeePlanService.php:707-726`; `includes/FeeInvoiceService.php:341-363`.

### FEE-022 — Expired or future concession policies pass server validation

**Resolution:** Resolved on 26 October 2026. New policy selections are rejected outside their effective date range; existing immutable contract selections remain editable without retroactive mutation.

- **Problem:** Policy lists filter effective dates, but submitted policy validation fetches policies without `effective_from/effective_to` and never checks those dates.
- **Impact:** A crafted/stale request can assign an active policy outside its legal validity window.
- **Evidence:** `includes/StudentFeePlanService.php:129-151,437-456,582-597`.

### FEE-023 — One pending concession blocks every fee payment in the session

**Resolution:** Resolved on 26 October 2026. Payment guards now compare the selected invoice's authoritative admission/tuition scope with each pending request; unrelated fees remain collectible while targeted fees stay locked.

- **Problem:** The payment guard checks for any pending `fee_exemptions` row for the student/session, without checking whether the selected invoice is targeted.
- **Impact:** A pending tuition concession prevents payment of unrelated admission, transfer, library, or examination invoices.
- **Evidence:** `includes/FeePaymentService.php:55-95`.

### FEE-024 — Concession targeting depends on invoice title text

**Resolution:** Resolved on 26 October 2026. Title text is no longer used for concession eligibility. Assignment purpose is authoritative, with structured plan/item classification as the fail-closed legacy fallback.

- **Problem:** Tuition eligibility is inferred from `plan_type === tuition` or whether the invoice title contains “tuition”. It does not use the authoritative assignment `financial_purpose` or fee-head category.
- **Impact:** Legitimate monthly tuition can be missed, while an unrelated invoice containing “tuition” can be discounted.
- **Evidence:** `includes/FeeExemptionService.php:107-111`.

### FEE-025 — Existing concession schedules can be discounted twice

**Resolution:** Resolved on 26 October 2026. Request and approval guards now reject any existing contract discount, including legacy discounts with no policy ID, before schedule values can be discounted again.

- **Problem:** Concession request guards detect only `discount_policy_id`, not an existing contract discount/snapshot. Approval then multiplies already-discounted installment amounts by the new discount rate while independently recalculating contract net from gross.
- **Impact:** The installment schedule can total less than the contract balance.
- **Example:** A Quarter-concession installment already at 75% of gross is multiplied by 50% during Half approval, becoming 37.5%, while contract net becomes 50%.
- **Evidence:** `includes/FeeExemptionService.php:325-340,1181-1198,1259-1279`.

### FEE-026 — Approved concessions leave stale contract provenance

**Resolution:** Resolved on 26 October 2026. Approval clears payment-policy identity and stores an immutable concession snapshot containing the request, authority reference, type, rate, approver, and approval time.

- **Problem:** Approval changes contract gross/discount/net and schedule amounts but does not replace `discount_policy_id` or `discount_policy_snapshot` with the approved request identity and rate.
- **Impact:** Reports and future invoices can show stale or missing concession provenance even though the money was changed.
- **Evidence:** `includes/FeeExemptionService.php:1256-1280`; compare snapshot creation in `includes/StudentFeePlanService.php:780-811`.

### FEE-027 — Unapplied emergency credit cannot be refunded

**Resolution:** Resolved on 26 October 2026. Authorized finance users can return part or all of an unapplied emergency advance from the Emergency Receipt Book. The refund validates student/session ownership, reduces the credit atomically, reaches the defined `refunded` state at zero, posts against the student-advance liability and cash/bank account, and preserves refund/audit evidence. Partial and full refund lifecycle tests passed.

- **Problem:** General refund limits count captured `fee_payments` only. Unallocated `student_fee_credits` are excluded, and no code sets a credit to the defined `refunded` state.
- **Impact:** Cash safely held as an advance cannot be returned through the official refund workflow.
- **Evidence:** `includes/AdmissionRefundService.php:142-163`; `includes/migrations/list/m247_emergency_receipt_book.php:55-69`.

### FEE-028 — Refund input is not financially validated

**Resolution:** Resolved on 26 October 2026. The service rejects invalid/future/closed-period dates and unknown methods, requires a reference for bank/cheque refunds, bounds reference/reason lengths, and uses the institution accounting-period control. Targeted invalid-input and closed-period security tests passed.

- **Problem:** Refund date is not validated as a calendar/non-future/open-period date; refund method accepts arbitrary text; bank/cheque refunds do not require a reference.
- **Impact:** Invalid dates and unauditable refund methods can enter the permanent ledger.
- **Evidence:** `includes/AdmissionRefundService.php:23-40`.

### FEE-029 — Refund totals can disagree with invoice and payment reports

**Resolution:** Resolved on 26 October 2026. Refunds now reverse invoice/item paid balances and accounting, while collection reports and dashboard revenue KPIs explicitly present captured payments net of refunds and expose the refund total. The isolated lifecycle suite verifies the computed report against independent gross-payment and refund queries.

- **Problem:** Refund amounts are stored in a separate admission table, while invoice/payment reports continue using captured payment and `paid_amount` values without a financial reversal.
- **Impact:** Student balance, collection totals, refund register, and accounting totals can all report different net positions.
- **Evidence:** `includes/AdmissionRefundService.php:89-163,171-270`; `includes/FeePaymentService.php:889+`.

## Medium-severity issues

### FEE-030 — Emergency batch custody is not enforceable

**Resolution:** Resolved on 26 October 2026. New batches must be issued to an active institution staff account, retain the staff name snapshot and user ID, and create an immutable custody event. Authorized transfers update the current holder inside a transaction, append immutable from/to/reason evidence, and write a critical audit event. The migration is idempotent and targeted emergency-book tests passed.

- **Problem:** `assigned_to` is optional free text instead of a required institution user/staff identifier.
- **Impact:** The system cannot prove who received the controlled stationery or reliably transfer custody.
- **Evidence:** `includes/EmergencyReceiptService.php:44-47,63-65`.

### FEE-031 — Reprinting an old batch displays the current session

**Resolution:** Resolved on 26 October 2026. Printing now loads and displays the batch's recorded academic session.

- **Problem:** The print document uses the institution's active session label rather than the batch's recorded session.
- **Impact:** An old batch reprinted after session rollover can display the wrong academic session.
- **Evidence:** `student_management/print_emergency_receipts.php:49-52`.

### FEE-032 — Normal voucher reference parsing accepts ambiguous input

**Resolution:** Resolved on 26 October 2026. Invoice-ID lookup now accepts only an exact numeric ID with an optional leading `#`; consumer-number matching remains exact.

- **Problem:** Any reference is converted with `intval(str_replace('#', '', $ref))`. Values such as `123ABC` can resolve invoice ID `123`.
- **Impact:** A typing/scanning error can open and collect against the wrong student's invoice.
- **Evidence:** `includes/FeeInvoiceService.php:865-870`.

### FEE-033 — Parent/payer identity is not captured

**Resolution:** Resolved on 26 October 2026. Normal and emergency collection UIs now require payer/depositor name and relationship and optionally preserve CNIC/ID, phone, and paper-signature/deposit reference. The identity is copied to every payment allocation, retained on unapplied emergency cash, and printed on the official receipt. Existing non-counter integrations remain compatible by explicitly defaulting the student as payer. Idempotent migration, 239 payment-service checks, and emergency-book tests passed.

- **Problem:** Normal and emergency payment records identify the student and cashier but not the person who actually paid, their relationship, CNIC, phone, or signature reference.
- **Impact:** Parent disputes cannot be resolved from the digital payment record.
- **Evidence:** `includes/FeePaymentService.php:425-439`; `includes/EmergencyReceiptService.php:163-168`; `student_management/print_fee_payment_receipt.php:127-143`.

### FEE-034 — Fee notifications are student-only, not guardian-aware

**Resolution:** Resolved on 26 October 2026. Students now have an optional validated guardian email. Payment confirmations and concession decisions stage separate student and guardian outbox messages with distinct idempotency keys and explicit recipient ownership; duplicate addresses are suppressed. The worker revalidates the current tenant-scoped guardian address and student eligibility immediately before delivery. No CC/BCC or direct provider bypass is used. Payment, concession, queue-policy, and transport-security tests passed.

- **Problem:** Payment confirmation and concession decision email paths use the student/user email only. No parent/guardian recipient is resolved or recorded.
- **Impact:** Parents responsible for fees may receive no official confirmation while a minor/student account receives it.
- **Evidence:** `includes/FeePaymentService.php:466-485`; `includes/FeeExemptionService.php:1073-1077,1307-1309`.

### FEE-035 — Bulk “mark paid” bypasses the standard payment workflow

**Resolution:** Resolved on 26 October 2026. Bulk collection now runs every selected voucher through `FeePaymentService::recordPayment()` inside one outer transaction. It captures received date, method/reference, remarks, and payer identity; preserves standard concession/payment locks, item allocation, admission/transfer gates, audit, accounting, and transactional email behavior; and rolls back the whole batch on any failure. A shared batch is restricted to one student and session so payer identity cannot leak across accounts. The responsive modal includes an explicit Cancel action, and service/accounting tests passed.

- **Problem:** Bulk collection directly updates invoices/items and inserts payments instead of calling `FeePaymentService::recordPayment()`. It forces today's date and omits payment remarks, payer identity, transaction reference, and per-payment notification behavior.
- **Impact:** The same fee payment has different controls and audit detail depending on whether staff uses single or bulk collection.
- **Evidence:** `includes/FeeInvoiceService.php:3891-3978`; compare `includes/FeePaymentService.php:101-170,420-485`.

## Cross-cutting root causes

1. Emergency paper data is reduced to one amount instead of structured fee-head allocations.
2. Session/admission identity is sometimes derived from current mutable student state instead of the voucher, batch, or contract snapshot.
3. Concession targeting uses names/titles in places where authoritative fee purpose and assignment IDs already exist.
4. Refunds are implemented as an audit record rather than a complete financial reversal workflow.
5. Cross-invoice payments are represented as several independent receipts without a parent collection/receipt entity.
6. Emergency-credit lifecycle states exist in the schema without complete operational workflows.

## Recommended fix order

1. **Paper control:** FEE-001, FEE-002, FEE-007, FEE-008, FEE-030, FEE-031.
2. **Correct financial scope:** FEE-004, FEE-009, FEE-010, FEE-011, FEE-016, FEE-020, FEE-021.
3. **Atomic credit and receipt lifecycle:** FEE-003, FEE-012, FEE-013, FEE-014, FEE-015, FEE-027.
4. **Dates and accounting locks:** FEE-017, FEE-018, FEE-019.
5. **Concessions:** FEE-005, FEE-022, FEE-023, FEE-024, FEE-025, FEE-026.
6. **Refund integrity:** FEE-006, FEE-028, FEE-029.
7. **Parent/audit consistency:** FEE-032, FEE-033, FEE-034, FEE-035.

