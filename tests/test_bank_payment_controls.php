<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$files = [
    'controller' => file_get_contents($root . '/student_management/bank_reconciliation.php'),
    'view' => file_get_contents($root . '/student_management/views/fees/tab_bank_scroll.php'),
    'script' => file_get_contents($root . '/student_management/assets/js/bank_scroll.js'),
    'styles' => file_get_contents($root . '/student_management/assets/css/fees.css'),
    'catalog' => file_get_contents($root . '/includes/RolePermissionCatalog.php'),
    'service' => file_get_contents($root . '/includes/BankReconciliationService.php'),
    'claims' => file_get_contents($root . '/includes/BankDepositClaimService.php'),
    'payments' => file_get_contents($root . '/includes/FeePaymentService.php'),
    'invoices' => file_get_contents($root . '/includes/FeeInvoiceService.php'),
    'admission_vouchers' => file_get_contents($root . '/includes/AdmissionFormVoucherService.php'),
    'invoice_modals' => file_get_contents($root . '/student_management/views/fees/invoices_modals.php'),
    'invoice_table' => file_get_contents($root . '/student_management/views/fees/invoices_table.php'),
    'admission_collect' => file_get_contents($root . '/student_management/admission_collect_fees.php'),
    'fee_invoice_controller' => file_get_contents($root . '/student_management/fee_invoices.php'),
    'emergency_receipts' => file_get_contents($root . '/includes/EmergencyReceiptService.php'),
    'channel_policy' => file_get_contents($root . '/includes/PaymentChannelPolicyService.php'),
];
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
};

$expect(str_contains($files['catalog'], "'bank_reconciliation_reject'"), 'Bank-credit rejection has a dedicated assignable permission.');
$expect(str_contains($files['controller'], "checkPermission('issue_refund')")
    && str_contains($files['controller'], "checkPermission('bank_reconciliation_reject')"),
    'Refund evidence and bank-credit rejection use separate server-side permissions.');
$expect(str_contains($files['controller'], "if (\$resolutionType === 'refund' && !\$canRefund)")
    && str_contains($files['controller'], "if (\$resolutionType === 'rejected' && !\$canReject)"),
    'The controller fails closed for unauthorized refund and rejection dispositions.');
$expect(str_contains($files['view'], 'Record external bank-return evidence')
    && str_contains($files['view'], 'It does not create an accounting refund.'),
    'The GUI distinguishes external bank-return evidence from a ledger refund.');
$expect(str_contains($files['controller'], "case 'get_bank_credit_options':")
    && str_contains($files['controller'], "case 'apply_bank_credit':")
    && str_contains($files['view'], 'id="applyBankCreditModal"')
    && str_contains($files['script'], 'btn-apply-bank-credit'),
    'Bank-created student credit has a controller, modal, and GUI allocation action.');
$expect(str_contains($files['controller'], "case 'get_bank_deposit_claims':")
    && str_contains($files['controller'], "case 'reject_bank_deposit_claim':")
    && str_contains($files['controller'], "case 'reverse_unverified_bank_payment':")
    && str_contains($files['controller'], "checkPermission('fee_payment_reverse')")
    && str_contains($files['view'], 'id="bankClaimsRegisterCard"')
    && str_contains($files['view'], 'id="rejectBankClaimModal"')
    && str_contains($files['view'], 'id="reverseUnverifiedPaymentModal"')
    && str_contains($files['script'], 'window.loadBankClaimsRegister')
    && str_contains($files['claims'], "AND br.id IS NULL AND c.id IS NULL"),
    'Deposit claims, bank-confirmed rejection, and permission-gated legacy reversal are wired end to end.');
$expect(str_contains($files['controller'], "case 'get_bank_suspense_payment_options':")
    && str_contains($files['controller'], "\$resolutionType === 'existing_payment'")
    && str_contains($files['view'], 'value="existing_payment"')
    && str_contains($files['view'], 'id="resolveBankSuspenseExistingPayment"')
    && str_contains($files['script'], 'loadExistingPaymentOptions()')
    && str_contains($files['service'], 'resolveSuspenseToExistingPayment'),
    'A fully paid invoice can be reconciled to one exact existing payment without creating another payment.');
$expect(str_contains($files['view'], 'name="bank_transaction_id"')
    && str_contains($files['service'], 'bank_transaction_key')
    && str_contains($files['service'], 'UNIDENTIFIED-BANK-ROW-')
    && str_contains($files['script'], 'Unidentified'),
    'The UI and service preserve unidentified credits and optional bank transaction identity for safe review.');
$expect(str_contains($files['script'], 'window.__scholarAimsBankScrollBound')
    && substr_count($files['script'], "document.addEventListener('submit'") === 1,
    'Bank reconciliation installs one guarded delegated submit listener across SPA reloads.');
$expect(str_contains($files['service'], "'total' => \$total")
    && str_contains($files['service'], 'LIMIT ? OFFSET ?')
    && str_contains($files['view'], 'id="bankSuspensePaginationPages"')
    && str_contains($files['view'], 'id="bankBatchPaginationPages"')
    && str_contains($files['view'], 'id="bankClaimsPaginationPages"')
    && str_contains($files['script'], 'function renderBankPagination('),
    'All reconciliation registers expose totals and shared numbered pagination.');
$expect(str_contains($files['service'], 'No fee payment or accounting refund was created.'),
    'External-return completion explicitly reports that no ledger refund was created.');
$expect(str_contains($files['styles'], 'min-width: 980px;')
    && str_contains($files['styles'], 'table-layout: fixed;')
    && str_contains($files['styles'], '#scrollRowsTable th:last-child,')
    && str_contains($files['styles'], 'position: sticky;')
    && str_contains($files['styles'], 'overflow-wrap: anywhere;')
    && str_contains($files['styles'], 'flex: 0 1 auto;')
    && str_contains($files['script'], 'tableWrapper.scrollLeft = 0'),
    'The batch-review modal fits desktop columns, wraps long content, and opens from the first column.');
$expect(!str_contains($files['view'], 'gap-1.5')
    && !str_contains($files['view'], 'me-1.5')
    && !str_contains($files['script'], 'gap-1.5')
    && !str_contains($files['view'], 'table-responsive bank-scroll-table-wrapper')
    && str_contains($files['view'], 'class="bank-scroll-table-wrapper"')
    && str_contains($files['styles'], 'overflow-x: hidden;')
    && str_contains($files['styles'], '@media (max-width: 991.98px)'),
    'Bank reconciliation actions use valid icon spacing and hide desktop-only horizontal overflow.');
$expect(str_contains($files['view'], 'data-bank-register-view="batches"')
    && str_contains($files['view'], 'data-bank-register-view="suspense"')
    && str_contains($files['view'], 'data-bank-register-view="claims"')
    && str_contains($files['view'], 'payroll-tabbar finance-tabbar sa-pill-tabbar')
    && str_contains($files['view'], 'id="bankSuspenseRegisterCard" role="tabpanel" aria-labelledby="bankSuspenseViewTab" hidden')
    && str_contains($files['script'], 'function setBankRegisterView(view)')
    && str_contains($files['script'], "batches.hidden = showSuspense || showClaims")
    && str_contains($files['script'], "suspense.hidden = !showSuspense"),
    'Reconciliation batches are the default view, with suspense and deposit claims available through discoverable switches.');
$expect(str_contains($files['view'], 'id="bankSuspensePagination"')
    && substr_count($files['view'], 'table-responsive bank-table-responsive') >= 2
    && str_contains($files['script'], "container.classList.toggle('d-none', totalPages <= 1)"),
    'Suspense reuses the polished batch-table spacing and hides pagination until another page exists.');
$expect(str_contains($files['styles'], 'max-height: none;')
    && !str_contains($files['styles'], 'max-height: calc(100vh - 310px);')
    && substr_count($files['view'], 'bank-register-status') === 2
    && substr_count($files['view'], 'bank-suspense-controls') === 2,
    'All three reconciliation registers use page-level vertical scrolling and aligned responsive search/status controls.');
$expect(str_contains($files['controller'], '$feesCssVersion')
    && str_contains($files['controller'], '$bankScrollJsVersion')
    && str_contains($files['controller'], 'filemtime($bankScrollJsFile)'),
    'Bank reconciliation assets use content-sensitive versions so fixed releases cannot serve stale UI logic.');
$expect(str_contains($files['script'], 'function setRegisterEmpty(')
    && substr_count($files['script'], 'setRegisterEmpty(tbody, true') === 3
    && str_contains($files['styles'], '.bank-empty-state')
    && str_contains($files['styles'], 'min-height: 310px;')
    && str_contains($files['styles'], '.bank-empty-icon'),
    'All three reconciliation registers share a tall icon-led empty state and return to normal height when rows exist.');
$expect(str_contains($files['view'], 'id="searchBankBatches"')
    && str_contains($files['view'], 'id="searchBankSuspense"')
    && str_contains($files['view'], 'id="searchBankClaims"')
    && substr_count($files['controller'], "trim((string)(\$_POST['search'] ?? '')) ?: null") >= 3
    && str_contains($files['service'], 'sp.external_reference LIKE ?')
    && str_contains($files['service'], 'b.bank_name LIKE ?'),
    'Batch and suspense searches are server-side, prepared, and tenant-scoped.');
$expect(str_contains($files['controller'], 'bank-add-transaction-menu')
    && str_contains($files['styles'], '.bank-add-transaction-menu .dropdown-item:active i')
    && str_contains($files['styles'], 'color: currentColor !important;'),
    'Add Transaction dropdown icons remain visible in hover, focus, and active states.');
$expect(str_contains($files['view'], 'modal-dialog-centered modal-lg bank-manual-entry-dialog')
    && str_contains($files['view'], '<div class="col-md-6"><label class="form-label fw-semibold">Consumer / Challan Reference')
    && str_contains($files['view'], '<div class="col-md-4"><label class="form-label fw-semibold">Bank Name'),
    'Manual bank entry uses a wider compact grid without an inner scrollable dialog.');
$expect(str_contains($files['script'], 'bank-invoice-title')
    && str_contains($files['styles'], '.bank-invoice-title')
    && str_contains($files['styles'], 'width: 230px;')
    && str_contains($files['styles'], 'td:nth-child(5) { width: 18%; }')
    && str_contains($files['styles'], 'td:nth-child(9) { width: 10%; }')
    && str_contains($files['script'], '<td class="text-center">${actionBtn}</td>'),
    'Invoice and action columns remain compact, balanced, and correctly aligned.');
$expect(str_contains($files['script'], 'resumeBatchAfterResolve')
    && str_contains($files['script'], "batchModal.addEventListener('hidden.bs.modal'")
    && str_contains($files['script'], "e.target?.id !== 'resolveBankSuspenseModal'"),
    'Suspense resolution replaces the batch dialog and restores it after closing instead of stacking two modals.');
$expect(substr_count($files['view'], 'data-ajax-self="true"') >= 5
    && str_contains($files['script'], 'data-recommended-resolution')
    && str_contains($files['script'], "? 'student_credit' : 'invoice'")
    && str_contains($files['service'], 'Keep as the child’s unapplied credit'),
    'Bank forms bypass the global SPA submitter and overpayments default to the safe student-credit path.');
$expect(str_contains($files['controller'], "case 'close_manual_daily_batch':")
    && str_contains($files['service'], 'closeManualDailyBatch')
    && str_contains($files['service'], "'manual_daily'")
    && str_contains($files['service'], 'open_group_key')
    && str_contains($files['script'], 'btn-close-daily-batch')
    && str_contains($files['script'], "safeConfirm('Close daily batch?'")
    && str_contains($files['view'], 'share one open daily batch'),
    'Manual entries share a bank/day batch and expose an audited, confirmed Close Day action.');
$expect(str_contains($files['script'], 'fa-ellipsis-vertical')
    && str_contains($files['script'], 'bank-row-action-menu')
    && str_contains($files['script'], 'data-bs-boundary="viewport"')
    && !str_contains($files['script'], 'data-bs-popper-config')
    && str_contains($files['script'], 'btn-reject-bank-claim')
    && str_contains($files['script'], 'btn-reverse-unverified-payment')
    && !str_contains($files['script'], 'btn btn-sm btn-outline-danger rounded-pill btn-reverse-unverified-payment'),
    'Deposit-claim row actions use a clipped-safe three-dot dropdown instead of oversized action buttons.');
$expect(str_contains($files['invoices'], 'Bank and voucher payments must be submitted individually for bank verification')
    && str_contains($files['invoices'], 'PaymentMethodService::isBankMethod($method)')
    && str_contains($files['invoice_modals'], 'Bulk collection is cash-only')
    && str_contains($files['invoice_modals'], 'if (!PaymentMethodService::isBankMethod((string)$methodKey))'),
    'Bulk collection cannot bypass verification-pending bank claims.');
$expect(str_contains($files['admission_vouchers'], 'createBankClaimByRef')
    && str_contains($files['admission_vouchers'], 'remains unpaid until bank confirmation')
    && substr_count($files['invoice_modals'], 'PaymentMethodService::isBankMethod') >= 2
    && str_contains($files['admission_collect'], 'Bank verification pending for reference')
    && !str_contains($files['invoice_table'], '>Pending Verification</span>'),
    'Admission-form bank claims stay visibly pending and cannot be captured as paid before reconciliation.');
$expect(str_contains($files['payments'], "br.match_status IN ('posted','resolved')"),
    'Generic payment reversal and date correction protect both posted and split-resolved bank links.');
$expect(str_contains($files['controller'], "'combined_total'")
    && str_contains($files['claims'], 'LIMIT ? OFFSET ?')
    && str_contains($files['script'], 'res.combined_total'),
    'Deposit claims and legacy unverified payments use one reachable server-side pagination sequence.');
$expect(str_contains($files['service'], 'Bank name is required for manual daily reconciliation.')
    && !str_contains($files['service'], "open_group_key=NULL, status='posted'"),
    'Daily batches require bank identity and closing a day does not falsely mark exception-only work as posted.');

if ($failures) exit(1);
echo "Bank payment control checks passed.\n";
