<?php
/**
 * ScholarAIMS - Bank Advice Letter Register View Partial
 * Parity: FoxPro bank_letter.dbf, bank_letter.scx, and bank_letter.frx / bank_letter50.frx / bank_letter60.frx
 *
 * Variables expected:
 * @var array $bank_letters
 * @var array $payroll_runs
 * @var int $institution_id
 */

$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$totalLetters = count($bank_letters);
$totalAdvised = 0.0;
$totalStaffAdvised = 0;
foreach ($bank_letters as $bl) {
    $totalAdvised += (float)$bl['total_amount'];
    $totalStaffAdvised += (int)$bl['staff_count'];
}
?>

<div class="card payroll-card p-4 mb-4">
    <!-- Header & Action Toolbar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold mb-1 text-dark d-flex align-items-center">
                <i class="fas fa-file-contract me-2 text-primary"></i>Bank Advice Letters Register
            </h5>
            <p class="text-muted small mb-0">Direct credit salary advice letters with cheque references &amp; staff schedules</p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#generateBankLetterModal">
                <i class="fas fa-plus me-1"></i>Generate Bank Advice Letter
            </button>
        </div>
    </div>

    <!-- Metrics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Total Advice Letters</div>
                <div class="fs-4 fw-bold text-primary mb-1">
                    <?= $totalLetters ?>
                </div>
                <div class="small text-muted"><i class="fas fa-envelope-open-text me-1 text-primary"></i> Issued bank transfer letters</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Total Advised Amount</div>
                <div class="fs-4 fw-bold text-success mb-1">
                    <?= $currency ?> <?= number_format($totalAdvised, 2) ?>
                </div>
                <div class="small text-muted"><i class="fas fa-money-bill-wave me-1 text-success"></i> Disbursed via direct bank credit</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card p-3 border rounded-4 shadow-sm h-100 bg-light">
                <div class="text-uppercase fw-bold text-muted small mb-1">Beneficiary Staff Credits</div>
                <div class="fs-4 fw-bold text-info mb-1">
                    <?= $totalStaffAdvised ?>
                </div>
                <div class="small text-muted"><i class="fas fa-user-check me-1 text-info"></i> Individual salary transfers advised</div>
            </div>
        </div>
    </div>

    <!-- Bank Letters Table -->
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="bankLettersTable">
            <thead class="bg-light">
                <tr>
                    <th class="py-3 px-3">LETTER REF #</th>
                    <th class="py-3 px-3">DATE</th>
                    <th class="py-3 px-3">TARGET BANK &amp; BRANCH</th>
                    <th class="py-3 px-3">CHEQUE / ACCT NO</th>
                    <th class="py-3 px-3 text-center">STAFF</th>
                    <th class="py-3 px-3 text-end">TOTAL AMOUNT</th>
                    <th class="py-3 px-3 text-end">ACTIONS</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($bank_letters)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="fas fa-file-invoice fs-1 d-block mb-3 opacity-25"></i>
                            No bank advice letters issued yet. Click "Generate Bank Advice Letter" to create an official bank advice with attached staff schedule.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($bank_letters as $bl): ?>
                        <tr id="bank-letter-row-<?= (int)$bl['id'] ?>">
                            <td class="px-3">
                                <div class="fw-bold text-dark"><?= htmlspecialchars($bl['letter_no']) ?></div>
                                <div class="small text-muted"><?= htmlspecialchars(($bl['payroll_month'] ?? '') . ' ' . ($bl['payroll_year'] ?? '')) ?></div>
                            </td>
                            <td class="px-3">
                                <?= htmlspecialchars(formatDisplayDate($bl['letter_date'] ?? null), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td class="px-3">
                                <div class="fw-bold"><?= htmlspecialchars($bl['bank_name']) ?></div>
                                <div class="small text-muted"><?= htmlspecialchars($bl['branch_name'] ?: 'Main Branch') ?></div>
                            </td>
                            <td class="px-3">
                                <div><span class="badge bg-light text-dark border">Chq: <?= htmlspecialchars($bl['cheque_no'] ?: 'N/A') ?></span></div>
                                <div class="small text-muted mt-1">A/c: <?= htmlspecialchars($bl['account_no'] ?: 'N/A') ?></div>
                            </td>
                            <td class="px-3 text-center">
                                <span class="badge bg-info-subtle text-info border px-2 py-1"><?= (int)$bl['staff_count'] ?></span>
                            </td>
                            <td class="px-3 text-end fw-bold text-success">
                                <?= $currency ?> <?= number_format((float)$bl['total_amount'], 2) ?>
                            </td>
                            <td class="px-3 text-end">
                                <div class="btn-group btn-group-sm">
                                    <?php if ($canExportPayroll): ?>
                                        <a href="print_bank_letter.php?letter_id=<?= (int)$bl['id'] ?>" target="_blank" class="btn btn-outline-primary" title="Print Letter (bank_letter.frx)">
                                            <i class="fas fa-print"></i>
                                        </a>
                                        <a href="payroll.php?action=export_bank_letter_csv&letter_id=<?= (int)$bl['id'] ?>" class="btn btn-outline-success" title="Export CSV Schedule">
                                            <i class="fas fa-file-csv"></i>
                                        </a>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-outline-danger btn-delete-bank-letter" data-letter-id="<?= (int)$bl['id'] ?>" title="Delete Advice Letter">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Generate Bank Letter -->
<div class="modal fade" id="generateBankLetterModal" tabindex="-1" aria-labelledby="generateBankLetterModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content rounded-4 border-0 shadow" id="generateBankLetterForm">
            <input type="hidden" name="action" value="save_bank_letter">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

            <div class="modal-header border-bottom pb-3">
                <h5 class="modal-title fw-bold" id="generateBankLetterModalLabel">
                    <i class="fas fa-file-contract me-2 text-primary"></i>Generate Bank Advice Letter
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body py-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold small">Link to Payroll Cycle <span class="text-danger">*</span></label>
                        <select name="payroll_run_id" class="form-select rounded-3" required id="blPayrollRunId">
                            <option value="">Select finalized/draft cycle...</option>
                            <?php foreach ($payroll_runs as $pr): ?>
                                <option value="<?= (int)$pr['id'] ?>">
                                    <?= htmlspecialchars($pr['payroll_month'] . ' ' . $pr['payroll_year']) ?> (<?= ucfirst($pr['status']) ?> - Net: <?= number_format($pr['total_net_payable'], 2) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Staff with bank accounts will be automatically attached.</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold small">Letter Reference Number [Optional]</label>
                        <input type="text" class="form-control rounded-3" name="letter_no" placeholder="Auto-generated if blank (e.g. BL-202609-0001)">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Advice Letter Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control rounded-3" name="letter_date" value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Bank Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3" name="bank_name" placeholder="e.g. Habib Bank Limited" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Branch Name / Code</label>
                        <input type="text" class="form-control rounded-3" name="branch_name" placeholder="e.g. Gulshan-e-Iqbal Branch (0123)">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold small">Institution Account Number</label>
                        <input type="text" class="form-control rounded-3" name="account_no" placeholder="e.g. 0123-4567890123">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Cheque Number</label>
                        <input type="text" class="form-control rounded-3" name="cheque_no" placeholder="e.g. 88392102">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Cheque Date</label>
                        <input type="date" class="form-control rounded-3" name="cheque_date" value="<?= date('Y-m-d') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold small">Signatory 1</label>
                        <input type="text" class="form-control rounded-3" name="signatory_1" value="Principal / Authorized Signatory">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold small">Signatory 2</label>
                        <input type="text" class="form-control rounded-3" name="signatory_2" value="Accounts Officer / Bursar">
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-bold small">Special Instructions / Notes</label>
                        <textarea class="form-control rounded-3" name="notes" rows="2" placeholder="Please credit the respective staff accounts as per attached direct credit schedule..."></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-top pt-3">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm" id="btnSubmitBankLetter">
                    <i class="fas fa-check me-1"></i>Generate Letter
                </button>
            </div>
        </form>
    </div>
</div>
