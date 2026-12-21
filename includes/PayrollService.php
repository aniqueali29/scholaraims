<?php
/**
 * ScholarAIMS - Staff Payroll & Statutory Compliance Service
 *
 * Implements:
 * 1. 63/17/10/5/5 Gross Salary Decomposition (Basic, House, Medical, Conveyance, Utility).
 * 2. EOBI Dual Contribution Engine (1% Employee Share, 5% College/Employer Share).
 * 3. Monthly Payroll Compilation Cycle (Draft, Finalization, Bank/Cash/Cheque Registers).
 * 4. Pay Slip Generation with Number-to-Words formatting (PKR).
 * 5. Monthly & Annual Statutory Returns (eobi.frx & annual_eobi.frx parity).
 *
 * Reverse-engineered from legacy Visual FoxPro ERP specifications (logic_foxpro.md).
 * Strict fail-closed multi-tenant scoping by institution_id.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/DesignationService.php';
require_once __DIR__ . '/StaffService.php';
require_once __DIR__ . '/AuditEventService.php';

class PayrollService {
    private mysqli $conn;
    private ?array $lastAccountingResult = null;
    private array $legacyAliasCache = [];
    private ?mysqli_stmt $legacyArchiveInsertStmt = null;
    private int $actorUserId;

    public function __construct(mysqli $conn, int $actorUserId = 0) {
        $this->conn = $conn;
        $this->actorUserId = max(0, $actorUserId);
    }

    private function recordAudit(
        int $institutionId,
        string $actionCode,
        string $targetType,
        string|int|null $targetId,
        string $summary,
        array $changes = [],
        array $metadata = [],
        ?int $actorUserId = null
    ): bool {
        $actorId = $actorUserId ?? $this->actorUserId;
        $event = [
            'institution_id' => $institutionId,
            'action_code' => $actionCode,
            'module' => 'payroll',
            'target_type' => $targetType,
            'target_id' => $targetId !== null ? (string)$targetId : null,
            'severity' => 'warning',
            'retention_class' => 'critical',
            'summary' => $summary,
            'changes' => $changes,
            'metadata' => $metadata,
        ];
        if ($actorId > 0) {
            $event['actor_user_id'] = $actorId;
        } else {
            $event['system_identity'] = 'payroll-service';
        }
        return (new AuditEventService($this->conn))->record($event);
    }

    public function getLastAccountingResult(): ?array {
        return $this->lastAccountingResult;
    }

    /**
     * Centralized helper returning SQL condition fragment for active staff.
     */
    public static function activeStaffWhereClause(string $prefix = 'u'): string {
        return StaffService::activeStaffWhereClause($prefix);
    }

    /**
     * Deconstructs gross salary into standard allowances using configurable or default 63/17/10/5/5 formula.
     */
    public function calculateSalaryBreakdown(float $grossSalary, ?array $settings = null): array {
        $gross = max(0.0, round($grossSalary, 2));
        if ($gross <= 0.0) {
            return [
                'gross'      => 0.00,
                'basic'      => 0.00,
                'house'      => 0.00,
                'medical'    => 0.00,
                'conveyance' => 0.00,
                'utility'    => 0.00
            ];
        }

        $basicPct      = ($settings && isset($settings['basic_rate_percent'])) ? ((float)$settings['basic_rate_percent'] / 100.0) : 0.63;
        $housePct      = ($settings && isset($settings['house_rate_percent'])) ? ((float)$settings['house_rate_percent'] / 100.0) : 0.17;
        $medicalPct    = ($settings && isset($settings['medical_rate_percent'])) ? ((float)$settings['medical_rate_percent'] / 100.0) : 0.10;
        $conveyancePct = ($settings && isset($settings['conveyance_rate_percent'])) ? ((float)$settings['conveyance_rate_percent'] / 100.0) : 0.05;

        $basic      = round($gross * $basicPct, 2);
        $house      = round($gross * $housePct, 2);
        $medical    = round($gross * $medicalPct, 2);
        $conveyance = round($gross * $conveyancePct, 2);
        $utility    = round($gross - ($basic + $house + $medical + $conveyance), 2);

        return [
            'gross'      => $gross,
            'basic'      => $basic,
            'house'      => $house,
            'medical'    => $medical,
            'conveyance' => $conveyance,
            'utility'    => $utility
        ];
    }

    /**
     * Get institution payroll configuration
     */
    public function getPayrollSettings(int $institutionId): array {
        $defaults = [
            'institution_id'                 => $institutionId,
            'basic_rate_percent'             => 63.00,
            'house_rate_percent'             => 17.00,
            'medical_rate_percent'           => 10.00,
            'conveyance_rate_percent'        => 5.00,
            'default_bank_name'              => null,
            'enable_excess_leave_deduction'  => 1,
            'enable_late_joining_deduction'  => 1,
            'salary_day_divisor'             => 30,
            'paid_leave_allowance_per_month' => 0.00,
            'deduction_basis'                => 'gross_salary',
            'allow_manual_override'          => 1,
            'enable_income_tax_withholding'  => 1,
            'enable_sessi'                   => 1,
            'tax_calculation_basis'          => 'taxable_gross',
            'annualization_mode'             => 'monthly_x12',
            'allow_tax_manual_override'      => 1,
            'tax_effective_from'             => '1970-01-01',
            'tax_effective_to'               => null,
        ];
        $stmt = $this->conn->prepare("SELECT * FROM payroll_settings WHERE institution_id = ? LIMIT 1");
        if (!$stmt) return $defaults;
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return [
                'institution_id'                 => (int)$row['institution_id'],
                'basic_rate_percent'             => (float)$row['basic_rate_percent'],
                'house_rate_percent'             => (float)$row['house_rate_percent'],
                'medical_rate_percent'           => (float)$row['medical_rate_percent'],
                'conveyance_rate_percent'        => (float)$row['conveyance_rate_percent'],
                'default_bank_name'              => $row['default_bank_name'],
                'enable_excess_leave_deduction'  => isset($row['enable_excess_leave_deduction']) ? (int)$row['enable_excess_leave_deduction'] : 1,
                'enable_late_joining_deduction'  => isset($row['enable_late_joining_deduction']) ? (int)$row['enable_late_joining_deduction'] : 1,
                'salary_day_divisor'             => isset($row['salary_day_divisor']) && (int)$row['salary_day_divisor'] > 0 ? (int)$row['salary_day_divisor'] : 30,
                'paid_leave_allowance_per_month' => isset($row['paid_leave_allowance_per_month']) ? (float)$row['paid_leave_allowance_per_month'] : 0.00,
                'deduction_basis'                => in_array($row['deduction_basis'] ?? '', ['gross_salary', 'basic_salary'], true) ? $row['deduction_basis'] : 'gross_salary',
                'allow_manual_override'          => isset($row['allow_manual_override']) ? (int)$row['allow_manual_override'] : 1,
                'enable_income_tax_withholding'  => isset($row['enable_income_tax_withholding']) ? (int)$row['enable_income_tax_withholding'] : 1,
                'enable_sessi'                   => isset($row['enable_sessi']) ? (int)$row['enable_sessi'] : 1,
                'tax_calculation_basis'          => in_array($row['tax_calculation_basis'] ?? '', ['taxable_gross', 'basic_salary'], true) ? $row['tax_calculation_basis'] : 'taxable_gross',
                'annualization_mode'             => ($row['annualization_mode'] ?? '') === 'monthly_x12' ? 'monthly_x12' : 'monthly_x12',
                'allow_tax_manual_override'      => isset($row['allow_tax_manual_override']) ? (int)$row['allow_tax_manual_override'] : 1,
                'tax_effective_from'             => !empty($row['tax_effective_from']) ? $row['tax_effective_from'] : '1970-01-01',
                'tax_effective_to'               => !empty($row['tax_effective_to']) ? $row['tax_effective_to'] : null,
            ];
        }
        return $defaults;
    }

    /**
     * Save or update payroll settings for an institution.
     * Hydrates missing fields from existing records to prevent cross-section setting wipes.
     */
    public function savePayrollSettings(int $institutionId, array $data): bool {
        $existing = $this->getPayrollSettings($institutionId);

        $basic = isset($data['basic_rate_percent']) ? (float)$data['basic_rate_percent'] : (float)($existing['basic_rate_percent'] ?? 63.00);
        $house = isset($data['house_rate_percent']) ? (float)$data['house_rate_percent'] : (float)($existing['house_rate_percent'] ?? 17.00);
        $medical = isset($data['medical_rate_percent']) ? (float)$data['medical_rate_percent'] : (float)($existing['medical_rate_percent'] ?? 10.00);
        $conveyance = isset($data['conveyance_rate_percent']) ? (float)$data['conveyance_rate_percent'] : (float)($existing['conveyance_rate_percent'] ?? 5.00);
        foreach (['Basic' => $basic, 'House' => $house, 'Medical' => $medical, 'Conveyance' => $conveyance] as $label => $rate) {
            if ($rate < 0.0 || $rate > 100.0) {
                throw new InvalidArgumentException("{$label} allowance percentage must be between 0 and 100.");
            }
        }
        if (($basic + $house + $medical + $conveyance) > 100.0) {
            throw new InvalidArgumentException('Payroll allowance percentages cannot exceed 100% in total.');
        }
        $bank = array_key_exists('default_bank_name', $data)
            ? (!empty($data['default_bank_name']) ? trim((string)$data['default_bank_name']) : null)
            : ($existing['default_bank_name'] ?? null);

        $policySubmitted = !empty($data['deduction_policy_submitted']);

        $enableExcessLeave = isset($data['enable_excess_leave_deduction'])
            ? (int)(bool)$data['enable_excess_leave_deduction']
            : ($policySubmitted ? 0 : (int)($existing['enable_excess_leave_deduction'] ?? 1));

        $enableLateJoining = isset($data['enable_late_joining_deduction'])
            ? (int)(bool)$data['enable_late_joining_deduction']
            : ($policySubmitted ? 0 : (int)($existing['enable_late_joining_deduction'] ?? 1));

        $divisor = isset($data['salary_day_divisor'])
            ? (int)$data['salary_day_divisor']
            : (int)($existing['salary_day_divisor'] ?? 30);
        if ($divisor < 1 || $divisor > 365) {
            throw new InvalidArgumentException('Salary day divisor must be between 1 and 365.');
        }

        $paidLeaveAllowance = isset($data['paid_leave_allowance_per_month'])
            ? (float)$data['paid_leave_allowance_per_month']
            : (float)($existing['paid_leave_allowance_per_month'] ?? 0.00);
        if ($paidLeaveAllowance < 0.0) {
            throw new InvalidArgumentException('Paid leave allowance per month cannot be negative.');
        }

        $basisRaw = $data['deduction_basis'] ?? ($existing['deduction_basis'] ?? 'gross_salary');
        $deductionBasis = in_array($basisRaw, ['gross_salary', 'basic_salary'], true) ? $basisRaw : 'gross_salary';

        $allowManual = isset($data['allow_manual_override'])
            ? (int)(bool)$data['allow_manual_override']
            : ($policySubmitted ? 0 : (int)($existing['allow_manual_override'] ?? 1));

        $taxPolicySubmitted = !empty($data['tax_policy_submitted']);

        $enableTaxWithholding = isset($data['enable_income_tax_withholding'])
            ? (int)(bool)$data['enable_income_tax_withholding']
            : ($taxPolicySubmitted ? 0 : (int)($existing['enable_income_tax_withholding'] ?? 1));

        $sessiPolicySubmitted = !empty($data['sessi_policy_submitted']);
        $enableSessi = isset($data['enable_sessi'])
            ? (int)(bool)$data['enable_sessi']
            : ($sessiPolicySubmitted ? 0 : (int)($existing['enable_sessi'] ?? 1));

        $taxBasisRaw = $data['tax_calculation_basis'] ?? ($existing['tax_calculation_basis'] ?? 'taxable_gross');
        $taxBasis = in_array($taxBasisRaw, ['taxable_gross', 'basic_salary'], true) ? $taxBasisRaw : 'taxable_gross';

        $annualModeRaw = $data['annualization_mode'] ?? ($existing['annualization_mode'] ?? 'monthly_x12');
        $annualMode = in_array($annualModeRaw, ['monthly_x12'], true) ? $annualModeRaw : 'monthly_x12';

        $allowTaxManual = isset($data['allow_tax_manual_override'])
            ? (int)(bool)$data['allow_tax_manual_override']
            : ($taxPolicySubmitted ? 0 : (int)($existing['allow_tax_manual_override'] ?? 1));

        $taxEffectiveFrom = !empty($data['tax_effective_from']) ? trim((string)$data['tax_effective_from']) : ($existing['tax_effective_from'] ?? '1970-01-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $taxEffectiveFrom)) {
            throw new InvalidArgumentException('Invalid income tax effective from date.');
        }
        $taxEffectiveTo = !empty($data['tax_effective_to']) ? trim((string)$data['tax_effective_to']) : ($existing['tax_effective_to'] ?? null);
        if ($taxEffectiveTo !== null) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $taxEffectiveTo) || $taxEffectiveTo < $taxEffectiveFrom) {
                throw new InvalidArgumentException('Income tax effective to date must be after effective from date.');
            }
        }

        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("
            INSERT INTO payroll_settings (
                institution_id, basic_rate_percent, house_rate_percent, medical_rate_percent, conveyance_rate_percent, default_bank_name,
                enable_excess_leave_deduction, enable_late_joining_deduction, salary_day_divisor, paid_leave_allowance_per_month, deduction_basis, allow_manual_override,
                enable_income_tax_withholding, enable_sessi, tax_calculation_basis, annualization_mode, allow_tax_manual_override, tax_effective_from, tax_effective_to
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                basic_rate_percent = VALUES(basic_rate_percent),
                house_rate_percent = VALUES(house_rate_percent),
                medical_rate_percent = VALUES(medical_rate_percent),
                conveyance_rate_percent = VALUES(conveyance_rate_percent),
                default_bank_name = VALUES(default_bank_name),
                enable_excess_leave_deduction = VALUES(enable_excess_leave_deduction),
                enable_late_joining_deduction = VALUES(enable_late_joining_deduction),
                salary_day_divisor = VALUES(salary_day_divisor),
                paid_leave_allowance_per_month = VALUES(paid_leave_allowance_per_month),
                deduction_basis = VALUES(deduction_basis),
                allow_manual_override = VALUES(allow_manual_override),
                enable_income_tax_withholding = VALUES(enable_income_tax_withholding),
                enable_sessi = VALUES(enable_sessi),
                tax_calculation_basis = VALUES(tax_calculation_basis),
                annualization_mode = VALUES(annualization_mode),
                allow_tax_manual_override = VALUES(allow_tax_manual_override),
                tax_effective_from = VALUES(tax_effective_from),
                tax_effective_to = VALUES(tax_effective_to)
        ");
        if (!$stmt) {
            $this->conn->rollback();
            return false;
        }
        $stmt->bind_param("iddddsiiidsiiisssss", $institutionId, $basic, $house, $medical, $conveyance, $bank, $enableExcessLeave, $enableLateJoining, $divisor, $paidLeaveAllowance, $deductionBasis, $allowManual, $enableTaxWithholding, $enableSessi, $taxBasis, $annualMode, $allowTaxManual, $taxEffectiveFrom, $taxEffectiveTo);
        $res = $stmt->execute();
        $stmt->close();
        if (!$res || !$this->recordAudit(
            $institutionId,
            'PAYROLL_SETTINGS_UPDATED',
            'payroll_settings',
            $institutionId,
            'Payroll settings updated.',
            [
                'before' => [
                    'basic_rate_percent' => $existing['basic_rate_percent'] ?? null,
                    'house_rate_percent' => $existing['house_rate_percent'] ?? null,
                    'medical_rate_percent' => $existing['medical_rate_percent'] ?? null,
                    'conveyance_rate_percent' => $existing['conveyance_rate_percent'] ?? null,
                    'salary_day_divisor' => $existing['salary_day_divisor'] ?? null,
                    'deduction_basis' => $existing['deduction_basis'] ?? null,
                    'enable_income_tax_withholding' => $existing['enable_income_tax_withholding'] ?? null,
                    'enable_sessi' => $existing['enable_sessi'] ?? null,
                ],
                'after' => [
                    'basic_rate_percent' => $basic,
                    'house_rate_percent' => $house,
                    'medical_rate_percent' => $medical,
                    'conveyance_rate_percent' => $conveyance,
                    'salary_day_divisor' => $divisor,
                    'deduction_basis' => $deductionBasis,
                    'enable_income_tax_withholding' => $enableTaxWithholding,
                    'enable_sessi' => $enableSessi,
                ],
            ],
            ['default_bank_configured' => $bank !== null]
        )) {
            $this->conn->rollback();
            return false;
        }
        $this->conn->commit();
        return true;
    }

    /**
     * Dedicated section-specific save for Salary Allocation & Attendance Deduction Policy.
     * Updates ONLY salary percentages, bank, and leave deduction rules without touching tax or SESSI policies.
     */
    public function savePayrollPolicySettings(int $institutionId, array $data): bool {
        $existing = $this->getPayrollSettings($institutionId);

        $basic = isset($data['basic_rate_percent']) ? (float)$data['basic_rate_percent'] : (float)($existing['basic_rate_percent'] ?? 63.00);
        $house = isset($data['house_rate_percent']) ? (float)$data['house_rate_percent'] : (float)($existing['house_rate_percent'] ?? 17.00);
        $medical = isset($data['medical_rate_percent']) ? (float)$data['medical_rate_percent'] : (float)($existing['medical_rate_percent'] ?? 10.00);
        $conveyance = isset($data['conveyance_rate_percent']) ? (float)$data['conveyance_rate_percent'] : (float)($existing['conveyance_rate_percent'] ?? 5.00);
        foreach (['Basic' => $basic, 'House' => $house, 'Medical' => $medical, 'Conveyance' => $conveyance] as $label => $rate) {
            if ($rate < 0.0 || $rate > 100.0) {
                throw new InvalidArgumentException("{$label} allowance percentage must be between 0 and 100.");
            }
        }
        if (($basic + $house + $medical + $conveyance) > 100.0) {
            throw new InvalidArgumentException('Payroll allowance percentages cannot exceed 100% in total.');
        }
        $bank = array_key_exists('default_bank_name', $data)
            ? (!empty($data['default_bank_name']) ? trim((string)$data['default_bank_name']) : null)
            : ($existing['default_bank_name'] ?? null);

        $policySubmitted = !empty($data['deduction_policy_submitted']);
        $enableExcessLeave = isset($data['enable_excess_leave_deduction'])
            ? (int)(bool)$data['enable_excess_leave_deduction']
            : ($policySubmitted ? 0 : (int)($existing['enable_excess_leave_deduction'] ?? 1));

        $enableLateJoining = isset($data['enable_late_joining_deduction'])
            ? (int)(bool)$data['enable_late_joining_deduction']
            : ($policySubmitted ? 0 : (int)($existing['enable_late_joining_deduction'] ?? 1));

        $divisor = isset($data['salary_day_divisor'])
            ? (int)$data['salary_day_divisor']
            : (int)($existing['salary_day_divisor'] ?? 30);
        if ($divisor < 1 || $divisor > 365) {
            throw new InvalidArgumentException('Salary day divisor must be between 1 and 365.');
        }

        $paidLeaveAllowance = isset($data['paid_leave_allowance_per_month'])
            ? (float)$data['paid_leave_allowance_per_month']
            : (float)($existing['paid_leave_allowance_per_month'] ?? 0.00);
        if ($paidLeaveAllowance < 0.0) {
            throw new InvalidArgumentException('Paid leave allowance per month cannot be negative.');
        }

        $basisRaw = $data['deduction_basis'] ?? ($existing['deduction_basis'] ?? 'gross_salary');
        $deductionBasis = in_array($basisRaw, ['gross_salary', 'basic_salary'], true) ? $basisRaw : 'gross_salary';

        $allowManual = isset($data['allow_manual_override'])
            ? (int)(bool)$data['allow_manual_override']
            : ($policySubmitted ? 0 : (int)($existing['allow_manual_override'] ?? 1));

        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("
            INSERT INTO payroll_settings (
                institution_id, basic_rate_percent, house_rate_percent, medical_rate_percent, conveyance_rate_percent, default_bank_name,
                enable_excess_leave_deduction, enable_late_joining_deduction, salary_day_divisor, paid_leave_allowance_per_month, deduction_basis, allow_manual_override
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                basic_rate_percent = VALUES(basic_rate_percent),
                house_rate_percent = VALUES(house_rate_percent),
                medical_rate_percent = VALUES(medical_rate_percent),
                conveyance_rate_percent = VALUES(conveyance_rate_percent),
                default_bank_name = VALUES(default_bank_name),
                enable_excess_leave_deduction = VALUES(enable_excess_leave_deduction),
                enable_late_joining_deduction = VALUES(enable_late_joining_deduction),
                salary_day_divisor = VALUES(salary_day_divisor),
                paid_leave_allowance_per_month = VALUES(paid_leave_allowance_per_month),
                deduction_basis = VALUES(deduction_basis),
                allow_manual_override = VALUES(allow_manual_override)
        ");
        if (!$stmt) {
            $this->conn->rollback();
            return false;
        }
        $stmt->bind_param("iddddsiiidsi", $institutionId, $basic, $house, $medical, $conveyance, $bank, $enableExcessLeave, $enableLateJoining, $divisor, $paidLeaveAllowance, $deductionBasis, $allowManual);
        $res = $stmt->execute();
        $stmt->close();
        if (!$res || !$this->recordAudit(
            $institutionId,
            'PAYROLL_POLICY_UPDATED',
            'payroll_settings',
            $institutionId,
            'Payroll allocation and deduction policy updated.',
            [
                'before' => [
                    'basic_rate_percent' => $existing['basic_rate_percent'] ?? null,
                    'house_rate_percent' => $existing['house_rate_percent'] ?? null,
                    'medical_rate_percent' => $existing['medical_rate_percent'] ?? null,
                    'conveyance_rate_percent' => $existing['conveyance_rate_percent'] ?? null,
                    'enable_excess_leave_deduction' => $existing['enable_excess_leave_deduction'] ?? null,
                    'enable_late_joining_deduction' => $existing['enable_late_joining_deduction'] ?? null,
                    'salary_day_divisor' => $existing['salary_day_divisor'] ?? null,
                    'deduction_basis' => $existing['deduction_basis'] ?? null,
                    'allow_manual_override' => $existing['allow_manual_override'] ?? null,
                ],
                'after' => [
                    'basic_rate_percent' => $basic,
                    'house_rate_percent' => $house,
                    'medical_rate_percent' => $medical,
                    'conveyance_rate_percent' => $conveyance,
                    'enable_excess_leave_deduction' => $enableExcessLeave,
                    'enable_late_joining_deduction' => $enableLateJoining,
                    'salary_day_divisor' => $divisor,
                    'deduction_basis' => $deductionBasis,
                    'allow_manual_override' => $allowManual,
                ],
            ],
            ['default_bank_configured' => $bank !== null]
        )) {
            $this->conn->rollback();
            return false;
        }
        $this->conn->commit();
        return true;
    }

    /**
     * Dedicated section-specific save for Income Tax & SESSI Statutory Policies.
     * Updates ONLY tax and SESSI rules without touching salary percentages or leave deductions.
     */
    public function saveTaxPolicySettings(int $institutionId, array $data): bool {
        $existing = $this->getPayrollSettings($institutionId);

        $taxPolicySubmitted = !empty($data['tax_policy_submitted']);
        $enableTaxWithholding = isset($data['enable_income_tax_withholding'])
            ? (int)(bool)$data['enable_income_tax_withholding']
            : ($taxPolicySubmitted ? 0 : (int)($existing['enable_income_tax_withholding'] ?? 1));

        $sessiPolicySubmitted = !empty($data['sessi_policy_submitted']);
        $enableSessi = isset($data['enable_sessi'])
            ? (int)(bool)$data['enable_sessi']
            : ($sessiPolicySubmitted ? 0 : (int)($existing['enable_sessi'] ?? 1));

        $taxBasisRaw = $data['tax_calculation_basis'] ?? ($existing['tax_calculation_basis'] ?? 'taxable_gross');
        $taxBasis = in_array($taxBasisRaw, ['taxable_gross', 'basic_salary'], true) ? $taxBasisRaw : 'taxable_gross';

        $annualModeRaw = $data['annualization_mode'] ?? ($existing['annualization_mode'] ?? 'monthly_x12');
        $annualMode = in_array($annualModeRaw, ['monthly_x12'], true) ? $annualModeRaw : 'monthly_x12';

        $allowTaxManual = isset($data['allow_tax_manual_override'])
            ? (int)(bool)$data['allow_tax_manual_override']
            : ($taxPolicySubmitted ? 0 : (int)($existing['allow_tax_manual_override'] ?? 1));

        $taxEffectiveFrom = !empty($data['tax_effective_from']) ? trim((string)$data['tax_effective_from']) : ($existing['tax_effective_from'] ?? '1970-01-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $taxEffectiveFrom)) {
            throw new InvalidArgumentException('Invalid income tax effective from date.');
        }
        $taxEffectiveTo = !empty($data['tax_effective_to']) ? trim((string)$data['tax_effective_to']) : ($existing['tax_effective_to'] ?? null);
        if ($taxEffectiveTo !== null) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $taxEffectiveTo) || $taxEffectiveTo < $taxEffectiveFrom) {
                throw new InvalidArgumentException('Income tax effective to date must be after effective from date.');
            }
        }

        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("
            INSERT INTO payroll_settings (
                institution_id, enable_income_tax_withholding, enable_sessi, tax_calculation_basis, annualization_mode, allow_tax_manual_override, tax_effective_from, tax_effective_to
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                enable_income_tax_withholding = VALUES(enable_income_tax_withholding),
                enable_sessi = VALUES(enable_sessi),
                tax_calculation_basis = VALUES(tax_calculation_basis),
                annualization_mode = VALUES(annualization_mode),
                allow_tax_manual_override = VALUES(allow_tax_manual_override),
                tax_effective_from = VALUES(tax_effective_from),
                tax_effective_to = VALUES(tax_effective_to)
        ");
        if (!$stmt) {
            $this->conn->rollback();
            return false;
        }
        $stmt->bind_param("iiississ", $institutionId, $enableTaxWithholding, $enableSessi, $taxBasis, $annualMode, $allowTaxManual, $taxEffectiveFrom, $taxEffectiveTo);
        $res = $stmt->execute();
        $stmt->close();
        if (!$res || !$this->recordAudit(
            $institutionId,
            'PAYROLL_TAX_POLICY_UPDATED',
            'payroll_settings',
            $institutionId,
            'Payroll tax and SESSI policy updated.',
            [
                'before' => [
                    'enable_income_tax_withholding' => $existing['enable_income_tax_withholding'] ?? null,
                    'enable_sessi' => $existing['enable_sessi'] ?? null,
                    'tax_calculation_basis' => $existing['tax_calculation_basis'] ?? null,
                    'annualization_mode' => $existing['annualization_mode'] ?? null,
                    'allow_tax_manual_override' => $existing['allow_tax_manual_override'] ?? null,
                    'tax_effective_from' => $existing['tax_effective_from'] ?? null,
                    'tax_effective_to' => $existing['tax_effective_to'] ?? null,
                ],
                'after' => [
                    'enable_income_tax_withholding' => $enableTaxWithholding,
                    'enable_sessi' => $enableSessi,
                    'tax_calculation_basis' => $taxBasis,
                    'annualization_mode' => $annualMode,
                    'allow_tax_manual_override' => $allowTaxManual,
                    'tax_effective_from' => $taxEffectiveFrom,
                    'tax_effective_to' => $taxEffectiveTo,
                ],
            ]
        )) {
            $this->conn->rollback();
            return false;
        }
        $this->conn->commit();
        return true;
    }

    /**
     * Get month adjustments for staff (excess leave days, itemized leave quotas, late joining, manual deduction overrides, notes)
     * @return array Keyed by staff_id => adjustment row
     */
    public function getMonthAdjustments(int $institutionId, string $month, int $year): array {
        $stmt = $this->conn->prepare("
            SELECT a.*, u.name as staff_name, u.role, u.joining_date
            FROM staff_payroll_month_adjustments a
            LEFT JOIN users u ON u.id = a.staff_id AND u.institution_id = a.institution_id
            WHERE a.institution_id = ? AND a.payroll_month = ? AND a.payroll_year = ?
        ");
        if (!$stmt) return [];
        $stmt->bind_param("isi", $institutionId, $month, $year);
        $stmt->execute();
        $res = $stmt->get_result();
        $adjustments = [];
        while ($row = $res->fetch_assoc()) {
            $adjustments[(int)$row['staff_id']] = [
                'id'                            => (int)$row['id'],
                'institution_id'                => (int)$row['institution_id'],
                'staff_id'                      => (int)$row['staff_id'],
                'staff_name'                    => $row['staff_name'] ?? '',
                'role'                          => $row['role'] ?? '',
                'joining_date'                  => $row['joining_date'] ?? null,
                'payroll_month'                 => $row['payroll_month'],
                'payroll_year'                  => (int)$row['payroll_year'],
                'excess_leave_days'             => (float)$row['excess_leave_days'],
                'casual_leave_days'             => (float)($row['casual_leave_days'] ?? 0.0),
                'medical_leave_days'            => (float)($row['medical_leave_days'] ?? 0.0),
                'earned_leave_days'             => (float)($row['earned_leave_days'] ?? 0.0),
                'absent_days'                   => (float)($row['absent_days'] ?? 0.0),
                'morning_excess_days'           => (float)($row['morning_excess_days'] ?? 0.0),
                'evening_excess_days'           => (float)($row['evening_excess_days'] ?? 0.0),
                'late_joining_days'             => (float)($row['late_joining_days'] ?? 0.0),
                'late_joining_deduction'        => (float)($row['late_joining_deduction'] ?? 0.0),
                'manual_excess_leave_deduction' => $row['manual_excess_leave_deduction'] !== null ? (float)$row['manual_excess_leave_deduction'] : null,
                'notes'                         => $row['notes'],
                'created_by'                    => $row['created_by'] ? (int)$row['created_by'] : null,
                'created_at'                    => $row['created_at'],
                'updated_at'                    => $row['updated_at'],
            ];
        }
        $stmt->close();
        return $adjustments;
    }

    /**
     * Save or update a staff monthly adjustment (itemized leave days, morning/evening split, late joining, overrides)
     */
    public function saveStaffMonthAdjustment(int $institutionId, array $data, ?int $userId = null): array {
        $staffId = (int)($data['staff_id'] ?? 0);
        $month = trim((string)($data['payroll_month'] ?? ''));
        $year = (int)($data['payroll_year'] ?? 0);
        $casualDays = max(0.0, (float)($data['casual_leave_days'] ?? 0.0));
        $medicalDays = max(0.0, (float)($data['medical_leave_days'] ?? 0.0));
        $earnedDays = max(0.0, (float)($data['earned_leave_days'] ?? 0.0));
        $absentDays = max(0.0, (float)($data['absent_days'] ?? 0.0));
        $morningExcess = max(0.0, (float)($data['morning_excess_days'] ?? 0.0));
        $eveningExcess = max(0.0, (float)($data['evening_excess_days'] ?? 0.0));
        $lateJoiningDays = max(0.0, (float)($data['late_joining_days'] ?? 0.0));
        $lateJoiningDeduct = max(0.0, (float)($data['late_joining_deduction'] ?? 0.0));

        $excessLeaveDays = max(0.0, (float)($data['excess_leave_days'] ?? 0.0));
        if ($excessLeaveDays <= 0.0 && ($morningExcess + $eveningExcess) > 0.0) {
            $excessLeaveDays = $morningExcess + $eveningExcess;
        }

        $manualDeduction = isset($data['manual_excess_leave_deduction']) && $data['manual_excess_leave_deduction'] !== ''
            ? max(0.0, (float)$data['manual_excess_leave_deduction'])
            : null;
        $notes = !empty($data['notes']) ? trim((string)$data['notes']) : null;

        if ($staffId <= 0) {
            throw new InvalidArgumentException('A valid staff member must be selected.');
        }
        if (empty($month) || $year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('A valid payroll month and year are required.');
        }

        // Check if policy allows manual override
        $policy = $this->getPayrollSettings($institutionId);
        if ($manualDeduction !== null && empty($policy['allow_manual_override'])) {
            throw new InvalidArgumentException('Manual deduction overrides are not permitted by current payroll policy.');
        }

        // Verify staff belongs to institution and is active
        $stmtCheck = $this->conn->prepare("SELECT id, staff_status FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'admin', 'owner', 'student') LIMIT 1");
        if (!$stmtCheck) throw new RuntimeException('Database query preparation failed.');
        $stmtCheck->bind_param("ii", $staffId, $institutionId);
        $stmtCheck->execute();
        $staffExists = $stmtCheck->get_result()->fetch_assoc();
        $stmtCheck->close();
        if (!$staffExists) {
            throw new InvalidArgumentException('Selected staff member was not found in this institution.');
        }
        if (($staffExists['staff_status'] ?? 'active') !== 'active') {
            throw new InvalidArgumentException('Cannot record monthly adjustments for inactive or departed staff.');
        }

        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("
            INSERT INTO staff_payroll_month_adjustments
                (institution_id, staff_id, payroll_month, payroll_year, excess_leave_days,
                 casual_leave_days, medical_leave_days, earned_leave_days, absent_days,
                 morning_excess_days, evening_excess_days, late_joining_days, late_joining_deduction,
                 manual_excess_leave_deduction, notes, created_by)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                excess_leave_days = VALUES(excess_leave_days),
                casual_leave_days = VALUES(casual_leave_days),
                medical_leave_days = VALUES(medical_leave_days),
                earned_leave_days = VALUES(earned_leave_days),
                absent_days = VALUES(absent_days),
                morning_excess_days = VALUES(morning_excess_days),
                evening_excess_days = VALUES(evening_excess_days),
                late_joining_days = VALUES(late_joining_days),
                late_joining_deduction = VALUES(late_joining_deduction),
                manual_excess_leave_deduction = VALUES(manual_excess_leave_deduction),
                notes = VALUES(notes),
                created_by = VALUES(created_by)
        ");
        if (!$stmt) {
            $this->conn->rollback();
            throw new RuntimeException('Database query preparation failed: ' . $this->conn->error);
        }
        $stmt->bind_param(
            "iisiddddddddddsi",
            $institutionId, $staffId, $month, $year, $excessLeaveDays,
            $casualDays, $medicalDays, $earnedDays, $absentDays,
            $morningExcess, $eveningExcess, $lateJoiningDays, $lateJoiningDeduct,
            $manualDeduction, $notes, $userId
        );
        $res = $stmt->execute();
        $stmt->close();
        if (!$res || !$this->recordAudit(
            $institutionId,
            'PAYROLL_MONTH_ADJUSTMENT_SAVED',
            'staff_payroll_month_adjustment',
            $staffId . ':' . $year . ':' . $month,
            'Staff payroll month adjustment saved.',
            [],
            ['staff_id' => $staffId, 'month' => $month, 'year' => $year, 'manual_override' => $manualDeduction !== null],
            $userId
        )) {
            $this->conn->rollback();
            throw new RuntimeException('Payroll adjustment was not saved because audit evidence was unavailable.');
        }
        $this->conn->commit();

        return [
            'success'                        => $res,
            'staff_id'                       => $staffId,
            'payroll_month'                  => $month,
            'payroll_year'                   => $year,
            'excess_leave_days'              => $excessLeaveDays,
            'casual_leave_days'              => $casualDays,
            'medical_leave_days'             => $medicalDays,
            'earned_leave_days'              => $earnedDays,
            'absent_days'                    => $absentDays,
            'morning_excess_days'            => $morningExcess,
            'evening_excess_days'            => $eveningExcess,
            'late_joining_days'              => $lateJoiningDays,
            'late_joining_deduction'         => $lateJoiningDeduct,
            'manual_excess_leave_deduction'  => $manualDeduction
        ];
    }

    public function getStaffMonthAdjustments(int $institutionId, string $month, int $year): array {
        return array_values($this->getMonthAdjustments($institutionId, $month, $year));
    }

    public function deleteStaffMonthAdjustment(int $institutionId, int $adjustmentId): bool {
        $this->conn->begin_transaction();
        $lookup = $this->conn->prepare('SELECT staff_id, payroll_month, payroll_year FROM staff_payroll_month_adjustments WHERE id = ? AND institution_id = ? FOR UPDATE');
        if (!$lookup) {
            $this->conn->rollback();
            return false;
        }
        $lookup->bind_param('ii', $adjustmentId, $institutionId);
        $lookup->execute();
        $adjustment = $lookup->get_result()->fetch_assoc();
        $lookup->close();
        if (!$adjustment) {
            $this->conn->rollback();
            return false;
        }
        $stmt = $this->conn->prepare("DELETE FROM staff_payroll_month_adjustments WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            $this->conn->rollback();
            return false;
        }
        $stmt->bind_param("ii", $adjustmentId, $institutionId);
        $ok = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        if (!$ok || $affected < 1 || !$this->recordAudit(
            $institutionId,
            'PAYROLL_MONTH_ADJUSTMENT_DELETED',
            'staff_payroll_month_adjustment',
            $adjustmentId,
            'Staff payroll month adjustment deleted.',
            [],
            ['staff_id' => (int)$adjustment['staff_id'], 'month' => $adjustment['payroll_month'], 'year' => (int)$adjustment['payroll_year']]
        )) {
            $this->conn->rollback();
            return false;
        }
        $this->conn->commit();
        return true;
    }

    /**
     * Save or update an EOBI policy slab
     */
    public function saveEobiSlab(int $institutionId, array $data): bool {
        $id = !empty($data['id']) ? (int)$data['id'] : 0;
        $name = trim((string)($data['slab_name'] ?? 'Custom EOBI Slab'));
        $wage = max(0.0, (float)($data['minimum_wage'] ?? 0.0));
        $basis = in_array(($data['contribution_basis'] ?? ''), ['fixed', 'minimum_wage', 'gross_salary'], true)
                 ? $data['contribution_basis'] : 'fixed';
        $empRate = isset($data['employee_rate_percent']) ? (float)$data['employee_rate_percent'] : 1.00;
        $emprRate = isset($data['employer_rate_percent']) ? (float)$data['employer_rate_percent'] : 5.00;
        $empFixed = isset($data['employee_fixed_amount']) ? (float)$data['employee_fixed_amount'] : 0.00;
        $emprFixed = isset($data['employer_fixed_amount']) ? (float)$data['employer_fixed_amount'] : 0.00;
        $effectiveFrom = !empty($data['effective_from']) ? trim((string)$data['effective_from']) : '1970-01-01';
        $effectiveTo = !empty($data['effective_to']) ? trim((string)$data['effective_to']) : null;
        $isActive = isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1;

        foreach (['employee_rate_percent' => $empRate, 'employer_rate_percent' => $emprRate] as $field => $rate) {
            if ($rate < 0.0 || $rate > 100.0) {
                throw new InvalidArgumentException(str_replace('_', ' ', $field) . ' must be between 0 and 100.');
            }
        }
        if ($empFixed < 0.0 || $emprFixed < 0.0) {
            throw new InvalidArgumentException('EOBI fixed amounts cannot be negative.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveFrom)) {
            throw new InvalidArgumentException('Invalid EOBI effective from date.');
        }
        if ($effectiveTo !== null && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveTo) || $effectiveTo < $effectiveFrom)) {
            throw new InvalidArgumentException('EOBI effective to date must be after the effective from date.');
        }

        $this->conn->begin_transaction();
        if ($id > 0) {
            $stmt = $this->conn->prepare("
                UPDATE payroll_eobi_slabs SET
                    slab_name = ?, minimum_wage = ?, contribution_basis = ?,
                    employee_rate_percent = ?, employer_rate_percent = ?,
                    employee_fixed_amount = ?, employer_fixed_amount = ?,
                    effective_from = ?, effective_to = ?, is_active = ?
                WHERE id = ? AND institution_id = ?
            ");
            if (!$stmt) {
                $this->conn->rollback();
                return false;
            }
            $stmt->bind_param("ssddddsssiii", $name, $wage, $basis, $empRate, $emprRate, $empFixed, $emprFixed, $effectiveFrom, $effectiveTo, $isActive, $id, $institutionId);
        } else {
            $stmt = $this->conn->prepare("
                INSERT INTO payroll_eobi_slabs
                    (institution_id, slab_name, minimum_wage, contribution_basis, employee_rate_percent, employer_rate_percent, employee_fixed_amount, employer_fixed_amount, effective_from, effective_to, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmt) {
                $this->conn->rollback();
                return false;
            }
            $stmt->bind_param("isssddddssi", $institutionId, $name, $wage, $basis, $empRate, $emprRate, $empFixed, $emprFixed, $effectiveFrom, $effectiveTo, $isActive);
        }
        $res = $stmt->execute();
        if ($id <= 0 && $res) $id = (int)$this->conn->insert_id;
        $stmt->close();
        if (!$res || !$this->recordAudit(
            $institutionId,
            !empty($data['id']) ? 'PAYROLL_EOBI_POLICY_UPDATED' : 'PAYROLL_EOBI_POLICY_CREATED',
            'payroll_eobi_policy',
            $id,
            'Payroll EOBI policy saved.',
            [],
            ['policy_name' => $name, 'contribution_basis' => $basis, 'effective_from' => $effectiveFrom, 'effective_to' => $effectiveTo, 'is_active' => (bool)$isActive]
        )) {
            $this->conn->rollback();
            return false;
        }
        $this->conn->commit();
        return true;
    }

    /**
     * Retrieve all EOBI slabs for an institution
     */
    public function getEobiSlabs(int $institutionId, bool $activeOnly = false): array {
        $sql = "SELECT id, slab_name, minimum_wage, employee_rate_percent, employer_rate_percent,
                       employee_fixed_amount, employer_fixed_amount, is_active
                FROM payroll_eobi_slabs
                WHERE institution_id = ?";
        if ($activeOnly) {
            $sql .= " AND is_active = 1";
        }
        $sql .= " ORDER BY minimum_wage ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $slabs = [];
        while ($row = $res->fetch_assoc()) {
            $slabs[] = [
                'id'                    => (int)$row['id'],
                'slab_name'             => $row['slab_name'],
                'minimum_wage'          => (float)$row['minimum_wage'],
                'employee_rate_percent' => (float)$row['employee_rate_percent'],
                'employer_rate_percent' => (float)$row['employer_rate_percent'],
                'employee_fixed_amount' => (float)$row['employee_fixed_amount'],
                'employer_fixed_amount' => (float)$row['employer_fixed_amount'],
                'is_active'             => (bool)$row['is_active']
            ];
        }
        $stmt->close();
        return $slabs;
    }

    /**
     * Save or update an institution SESSI policy
     */
    public function saveSessiPolicy(int $institutionId, array $data): bool {
        $id = !empty($data['id']) ? (int)$data['id'] : 0;
        $name = trim((string)($data['policy_name'] ?? 'Standard SESSI Policy'));
        if ($name === '') {
            throw new InvalidArgumentException('SESSI policy name cannot be empty.');
        }
        $basis = in_array(($data['contribution_basis'] ?? ''), ['fixed', 'gross_salary', 'basic_salary'], true)
                 ? $data['contribution_basis'] : 'fixed';
        $empRate = isset($data['employee_rate_percent']) ? (float)$data['employee_rate_percent'] : 0.00;
        $emprRate = isset($data['employer_rate_percent']) ? (float)$data['employer_rate_percent'] : 0.00;
        $empFixed = isset($data['employee_fixed_amount']) ? (float)$data['employee_fixed_amount'] : 0.00;
        $emprFixed = isset($data['employer_fixed_amount']) ? (float)$data['employer_fixed_amount'] : 0.00;
        $wageCeiling = (isset($data['wage_ceiling']) && $data['wage_ceiling'] !== '' && $data['wage_ceiling'] !== null)
                       ? max(0.0, (float)$data['wage_ceiling']) : null;
        $effectiveFrom = !empty($data['effective_from']) ? trim((string)$data['effective_from']) : '1970-01-01';
        $effectiveTo = !empty($data['effective_to']) ? trim((string)$data['effective_to']) : null;
        $isActive = isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1;

        foreach (['employee_rate_percent' => $empRate, 'employer_rate_percent' => $emprRate] as $field => $rate) {
            if ($rate < 0.0 || $rate > 100.0) {
                throw new InvalidArgumentException(str_replace('_', ' ', $field) . ' must be between 0 and 100.');
            }
        }
        if ($empFixed < 0.0 || $emprFixed < 0.0) {
            throw new InvalidArgumentException('SESSI fixed amounts cannot be negative.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveFrom)) {
            throw new InvalidArgumentException('Invalid SESSI effective from date.');
        }
        if ($effectiveTo !== null && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveTo) || $effectiveTo < $effectiveFrom)) {
            throw new InvalidArgumentException('SESSI effective to date must be after the effective from date.');
        }

        $this->conn->begin_transaction();
        if ($id > 0) {
            $stmt = $this->conn->prepare("
                UPDATE payroll_sessi_policies SET
                    policy_name = ?, contribution_basis = ?,
                    employee_rate_percent = ?, employer_rate_percent = ?,
                    employee_fixed_amount = ?, employer_fixed_amount = ?,
                    wage_ceiling = ?, effective_from = ?, effective_to = ?, is_active = ?
                WHERE id = ? AND institution_id = ?
            ");
            if (!$stmt) {
                $this->conn->rollback();
                return false;
            }
            $stmt->bind_param("ssdddddssiii", $name, $basis, $empRate, $emprRate, $empFixed, $emprFixed, $wageCeiling, $effectiveFrom, $effectiveTo, $isActive, $id, $institutionId);
        } else {
            $stmt = $this->conn->prepare("
                INSERT INTO payroll_sessi_policies
                    (institution_id, policy_name, contribution_basis, employee_rate_percent, employer_rate_percent, employee_fixed_amount, employer_fixed_amount, wage_ceiling, effective_from, effective_to, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmt) {
                $this->conn->rollback();
                return false;
            }
            $stmt->bind_param("issdddddssi", $institutionId, $name, $basis, $empRate, $emprRate, $empFixed, $emprFixed, $wageCeiling, $effectiveFrom, $effectiveTo, $isActive);
        }
        $res = $stmt->execute();
        if ($id <= 0 && $res) $id = (int)$this->conn->insert_id;
        $stmt->close();
        if (!$res || !$this->recordAudit(
            $institutionId,
            !empty($data['id']) ? 'PAYROLL_SESSI_POLICY_UPDATED' : 'PAYROLL_SESSI_POLICY_CREATED',
            'payroll_sessi_policy',
            $id,
            'Payroll SESSI policy saved.',
            [],
            ['policy_name' => $name, 'contribution_basis' => $basis, 'effective_from' => $effectiveFrom, 'effective_to' => $effectiveTo, 'is_active' => (bool)$isActive]
        )) {
            $this->conn->rollback();
            return false;
        }
        $this->conn->commit();
        return true;
    }

    /**
     * Retrieve all SESSI policies for an institution
     */
    public function getSessiPolicies(int $institutionId, bool $activeOnly = false): array {
        $sql = "SELECT id, policy_name, contribution_basis, employee_rate_percent, employer_rate_percent,
                       employee_fixed_amount, employer_fixed_amount, wage_ceiling, effective_from, effective_to, is_active
                FROM payroll_sessi_policies
                WHERE institution_id = ?";
        if ($activeOnly) {
            $sql .= " AND is_active = 1";
        }
        $sql .= " ORDER BY effective_from DESC, id DESC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $policies = [];
        while ($row = $res->fetch_assoc()) {
            $policies[] = [
                'id'                    => (int)$row['id'],
                'policy_name'           => $row['policy_name'],
                'contribution_basis'    => $row['contribution_basis'],
                'employee_rate_percent' => (float)$row['employee_rate_percent'],
                'employer_rate_percent' => (float)$row['employer_rate_percent'],
                'employee_fixed_amount' => (float)$row['employee_fixed_amount'],
                'employer_fixed_amount' => (float)$row['employer_fixed_amount'],
                'wage_ceiling'          => $row['wage_ceiling'] !== null ? (float)$row['wage_ceiling'] : null,
                'effective_from'        => $row['effective_from'],
                'effective_to'          => $row['effective_to'],
                'is_active'             => (bool)$row['is_active']
            ];
        }
        $stmt->close();
        return $policies;
    }

    /**
     * Calculate EOBI employee deduction and employer liability
     */
    public function calculateEobi(float $grossSalary, ?int $slabId, bool $isExempt, int $institutionId, ?string $payrollDate = null): array {
        if ($isExempt || $grossSalary <= 0.0) {
            return [
                'employee_share' => 0.00,
                'employer_share' => 0.00,
                'total_eobi'     => 0.00,
                'is_exempt'      => true,
                'slab_id'        => null,
                'slab_name'      => 'Exempt / Non-EOBI'
            ];
        }

        $slab = null;
        if ($slabId) {
            $stmt = $this->conn->prepare("SELECT * FROM payroll_eobi_slabs WHERE id = ? AND institution_id = ? AND is_active = 1 AND (? IS NULL OR effective_from <= ?) AND (effective_to IS NULL OR ? IS NULL OR effective_to >= ?)");
            if ($stmt) {
                $stmt->bind_param("iissss", $slabId, $institutionId, $payrollDate, $payrollDate, $payrollDate, $payrollDate);
                $stmt->execute();
                $slab = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
        }

        // If specific slab not requested, resolve active policy by effective date
        if (!$slab && !empty($payrollDate)) {
            $stmt = $this->conn->prepare("
                SELECT * FROM payroll_eobi_slabs
                WHERE institution_id = ? AND is_active = 1
                  AND effective_from <= ?
                  AND (effective_to IS NULL OR effective_to >= ?)
                ORDER BY effective_from DESC, id DESC LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("iss", $institutionId, $payrollDate, $payrollDate);
                $stmt->execute();
                $slab = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
        }

        // Default to latest active slab if still not found
        if (!$slab) {
            $stmt = $this->conn->prepare("SELECT * FROM payroll_eobi_slabs WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $institutionId);
                $stmt->execute();
                $slab = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
        }

        if (!$slab) {
            // Fallback default statutory rate
            return [
                'employee_share' => 407.00,
                'employer_share' => 2035.00,
                'total_eobi'     => 2442.00,
                'is_exempt'      => false,
                'slab_id'        => null,
                'slab_name'      => 'Default Statutory (Rs. 40,700)'
            ];
        }

        $basis = $slab['contribution_basis'] ?? 'fixed';
        $empRate = (float)($slab['employee_rate_percent'] ?? 1.00);
        $emprRate = (float)($slab['employer_rate_percent'] ?? 5.00);
        $minWage = (float)($slab['minimum_wage'] ?? 0.0);

        if ($basis === 'gross_salary') {
            $empShare = round($grossSalary * ($empRate / 100.0), 2);
            $colShare = round($grossSalary * ($emprRate / 100.0), 2);
        } elseif ($basis === 'minimum_wage') {
            $empShare = round($minWage * ($empRate / 100.0), 2);
            $colShare = round($minWage * ($emprRate / 100.0), 2);
        } else {
            // Fixed amount or fallback
            $empFixed = (float)($slab['employee_fixed_amount'] ?? 0.0);
            $emprFixed = (float)($slab['employer_fixed_amount'] ?? 0.0);
            if ($empFixed > 0 || $emprFixed > 0) {
                $empShare = $empFixed;
                $colShare = $emprFixed;
            } else {
                $empShare = round($minWage * ($empRate / 100.0), 2);
                $colShare = round($minWage * ($emprRate / 100.0), 2);
            }
        }

        return [
            'employee_share' => $empShare,
            'employer_share' => $colShare,
            'total_eobi'     => round($empShare + $colShare, 2),
            'is_exempt'      => false,
            'slab_id'        => (int)$slab['id'],
            'slab_name'      => $slab['slab_name']
        ];
    }

    /**
     * Calculate SESSI employee deduction and employer liability
     */
    public function calculateSessi(
        float $grossSalary,
        float $basicSalary,
        bool $isStaffActive,
        float $staffOverrideAmount,
        int $institutionId,
        ?string $payrollDate = null
    ): array {
        // Fail closed if staff is not SESSI active
        if (!$isStaffActive) {
            return [
                'employee_share' => 0.00,
                'employer_share' => 0.00,
                'total_sessi'    => 0.00,
                'is_active'      => false,
                'policy_id'      => null,
                'policy_name'    => 'Inactive / Exempt'
            ];
        }

        // Check institution global SESSI policy setting
        $settings = $this->getPayrollSettings($institutionId);
        if (empty($settings['enable_sessi'])) {
            return [
                'employee_share' => 0.00,
                'employer_share' => 0.00,
                'total_sessi'    => 0.00,
                'is_active'      => false,
                'policy_id'      => null,
                'policy_name'    => 'SESSI Disabled Globally'
            ];
        }

        // Resolve active SESSI policy for this institution matching effective date
        $policy = null;
        if (!empty($payrollDate)) {
            $stmt = $this->conn->prepare("
                SELECT * FROM payroll_sessi_policies
                WHERE institution_id = ? AND is_active = 1
                  AND effective_from <= ?
                  AND (effective_to IS NULL OR effective_to >= ?)
                ORDER BY effective_from DESC, id DESC LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("iss", $institutionId, $payrollDate, $payrollDate);
                $stmt->execute();
                $policy = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
        }

        // Fallback to latest active policy if date not provided or no date match
        if (!$policy) {
            $stmt = $this->conn->prepare("
                SELECT * FROM payroll_sessi_policies
                WHERE institution_id = ? AND is_active = 1
                ORDER BY id DESC LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("i", $institutionId);
                $stmt->execute();
                $policy = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
        }

        // If no active policy exists, fail closed to 0.00
        if (!$policy) {
            return [
                'employee_share' => 0.00,
                'employer_share' => 0.00,
                'total_sessi'    => 0.00,
                'is_active'      => true,
                'policy_id'      => null,
                'policy_name'    => 'No Active Policy'
            ];
        }

        $basis = $policy['contribution_basis'] ?? 'fixed';
        $empRate = (float)($policy['employee_rate_percent'] ?? 0.00);
        $emprRate = (float)($policy['employer_rate_percent'] ?? 0.00);
        $empFixed = (float)($policy['employee_fixed_amount'] ?? 0.00);
        $emprFixed = (float)($policy['employer_fixed_amount'] ?? 0.00);
        $wageCeiling = ($policy['wage_ceiling'] !== null && (float)$policy['wage_ceiling'] > 0.0)
                       ? (float)$policy['wage_ceiling'] : null;

        // Staff-level fixed override check
        if ($staffOverrideAmount > 0.0) {
            $empShare = round($staffOverrideAmount, 2);
            $emprShare = $emprFixed;
        } elseif ($basis === 'gross_salary') {
            $eligibleSalary = $grossSalary;
            if ($wageCeiling !== null) {
                $eligibleSalary = min($eligibleSalary, $wageCeiling);
            }
            $empShare = round($eligibleSalary * ($empRate / 100.0), 2);
            $emprShare = round($eligibleSalary * ($emprRate / 100.0), 2);
        } elseif ($basis === 'basic_salary') {
            $eligibleSalary = $basicSalary;
            if ($wageCeiling !== null) {
                $eligibleSalary = min($eligibleSalary, $wageCeiling);
            }
            $empShare = round($eligibleSalary * ($empRate / 100.0), 2);
            $emprShare = round($eligibleSalary * ($emprRate / 100.0), 2);
        } else {
            // Fixed basis
            $empShare = $empFixed;
            $emprShare = $emprFixed;
        }

        return [
            'employee_share' => $empShare,
            'employer_share' => $emprShare,
            'total_sessi'    => round($empShare + $emprShare, 2),
            'is_active'      => true,
            'policy_id'      => (int)$policy['id'],
            'policy_name'    => $policy['policy_name']
        ];
    }

    /**
     * Save or update an income tax slab
     */
    public function saveIncomeTaxSlab(int $institutionId, array $data): bool {
        $id = !empty($data['id']) ? (int)$data['id'] : 0;
        $fiscalYear = trim((string)($data['fiscal_year'] ?? ''));
        if (empty($fiscalYear)) {
            $fiscalYear = date('Y') . '-' . (date('Y') + 1);
        }
        $name = trim((string)($data['slab_name'] ?? 'Tax Slab'));
        if (empty($name)) {
            throw new InvalidArgumentException('Tax slab name cannot be empty.');
        }
        $incomeFrom = max(0.0, (float)($data['annual_income_from'] ?? 0.0));
        $incomeTo = (isset($data['annual_income_to']) && $data['annual_income_to'] !== '' && $data['annual_income_to'] !== null)
            ? max(0.0, (float)$data['annual_income_to'])
            : null;
        if ($incomeTo !== null && $incomeTo > 0.0 && $incomeTo < $incomeFrom) {
            throw new InvalidArgumentException('Annual income upper limit must be greater than or equal to lower limit.');
        }

        $fixedTax = max(0.0, (float)($data['fixed_tax_amount'] ?? 0.0));
        $ratePercent = isset($data['rate_percent']) ? (float)$data['rate_percent'] : 0.00;
        if ($ratePercent < 0.0 || $ratePercent > 100.0) {
            throw new InvalidArgumentException('Tax rate percent must be between 0 and 100.');
        }
        $excessOver = max(0.0, (float)($data['excess_over_amount'] ?? 0.0));
        $effectiveFrom = !empty($data['effective_from']) ? trim((string)$data['effective_from']) : '1970-01-01';
        $effectiveTo = !empty($data['effective_to']) ? trim((string)$data['effective_to']) : null;
        $isActive = isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveFrom)) {
            throw new InvalidArgumentException('Invalid effective from date.');
        }
        if ($effectiveTo !== null && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveTo) || $effectiveTo < $effectiveFrom)) {
            throw new InvalidArgumentException('Effective to date must be after effective from date.');
        }

        $this->conn->begin_transaction();
        if ($id > 0) {
            $stmt = $this->conn->prepare("
                UPDATE payroll_tax_slabs SET
                    fiscal_year = ?, slab_name = ?, annual_income_from = ?, annual_income_to = ?,
                    fixed_tax_amount = ?, rate_percent = ?, excess_over_amount = ?,
                    effective_from = ?, effective_to = ?, is_active = ?
                WHERE id = ? AND institution_id = ?
            ");
            if (!$stmt) {
                $this->conn->rollback();
                return false;
            }
            $stmt->bind_param("ssdddddssiii", $fiscalYear, $name, $incomeFrom, $incomeTo, $fixedTax, $ratePercent, $excessOver, $effectiveFrom, $effectiveTo, $isActive, $id, $institutionId);
        } else {
            $stmt = $this->conn->prepare("
                INSERT INTO payroll_tax_slabs
                    (institution_id, fiscal_year, slab_name, annual_income_from, annual_income_to, fixed_tax_amount, rate_percent, excess_over_amount, effective_from, effective_to, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmt) {
                $this->conn->rollback();
                return false;
            }
            $stmt->bind_param("issdddddssi", $institutionId, $fiscalYear, $name, $incomeFrom, $incomeTo, $fixedTax, $ratePercent, $excessOver, $effectiveFrom, $effectiveTo, $isActive);
        }
        $res = $stmt->execute();
        if ($id <= 0 && $res) $id = (int)$this->conn->insert_id;
        $stmt->close();
        if (!$res || !$this->recordAudit(
            $institutionId,
            !empty($data['id']) ? 'PAYROLL_TAX_SLAB_UPDATED' : 'PAYROLL_TAX_SLAB_CREATED',
            'payroll_tax_slab',
            $id,
            'Payroll income-tax slab saved.',
            [],
            ['fiscal_year' => $fiscalYear, 'slab_name' => $name, 'effective_from' => $effectiveFrom, 'effective_to' => $effectiveTo, 'is_active' => (bool)$isActive]
        )) {
            $this->conn->rollback();
            return false;
        }
        $this->conn->commit();
        return true;
    }

    /**
     * Retrieve all income tax slabs for an institution
     */
    public function getIncomeTaxSlabs(int $institutionId, bool $activeOnly = false, ?string $fiscalYear = null): array {
        $sql = "SELECT * FROM payroll_tax_slabs WHERE institution_id = ?";
        $params = [$institutionId];
        $types = "i";

        if ($activeOnly) {
            $sql .= " AND is_active = 1";
        }
        if (!empty($fiscalYear)) {
            $sql .= " AND fiscal_year = ?";
            $params[] = $fiscalYear;
            $types .= "s";
        }
        $sql .= " ORDER BY annual_income_from ASC, id ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $slabs = [];
        while ($row = $res->fetch_assoc()) {
            $slabs[] = [
                'id'                 => (int)$row['id'],
                'institution_id'     => (int)$row['institution_id'],
                'fiscal_year'        => $row['fiscal_year'],
                'slab_name'          => $row['slab_name'],
                'annual_income_from' => (float)$row['annual_income_from'],
                'annual_income_to'   => $row['annual_income_to'] !== null ? (float)$row['annual_income_to'] : null,
                'fixed_tax_amount'   => (float)$row['fixed_tax_amount'],
                'rate_percent'       => (float)$row['rate_percent'],
                'excess_over_amount' => (float)$row['excess_over_amount'],
                'effective_from'     => $row['effective_from'],
                'effective_to'       => $row['effective_to'],
                'is_active'          => (bool)$row['is_active'],
                'created_at'         => $row['created_at'],
                'updated_at'         => $row['updated_at'],
            ];
        }
        $stmt->close();
        return $slabs;
    }

    /**
     * Calculate income tax withholding from monthly taxable amount
     */
    public function calculateIncomeTax(float $monthlyTaxable, int $institutionId, ?string $payrollDate = null, ?string $fiscalYear = null): array {
        $monthly = max(0.0, round($monthlyTaxable, 2));
        $annualTaxable = round($monthly * 12.0, 2);

        $defaultResult = [
            'annual_taxable' => $annualTaxable,
            'matching_slab'  => null,
            'excess_amount'  => 0.00,
            'annual_tax'     => 0.00,
            'monthly_tax'    => 0.00
        ];

        if ($annualTaxable <= 0.0) {
            return $defaultResult;
        }

        // Query active slab matching annual income range and effective dates
        $sql = "
            SELECT * FROM payroll_tax_slabs
            WHERE institution_id = ?
              AND is_active = 1
              AND (? IS NULL OR effective_from <= ?)
              AND (effective_to IS NULL OR ? IS NULL OR effective_to >= ?)
              AND (? IS NULL OR fiscal_year = ?)
              AND annual_income_from <= ?
              AND (annual_income_to IS NULL OR annual_income_to = 0.00 OR annual_income_to >= ?)
            ORDER BY annual_income_from DESC, id DESC
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return $defaultResult;
        }

        $stmt->bind_param(
            "issssssdd",
            $institutionId,
            $payrollDate, $payrollDate,
            $payrollDate, $payrollDate,
            $fiscalYear, $fiscalYear,
            $annualTaxable,
            $annualTaxable
        );
        $stmt->execute();
        $slab = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // If no date-specific slab found and date was provided, try without date filter
        if (!$slab && !empty($payrollDate)) {
            $sqlFallback = "
                SELECT * FROM payroll_tax_slabs
                WHERE institution_id = ?
                  AND is_active = 1
                  AND (? IS NULL OR fiscal_year = ?)
                  AND annual_income_from <= ?
                  AND (annual_income_to IS NULL OR annual_income_to = 0.00 OR annual_income_to >= ?)
                ORDER BY annual_income_from DESC, id DESC
                LIMIT 1
            ";
            $stmtFallback = $this->conn->prepare($sqlFallback);
            if ($stmtFallback) {
                $stmtFallback->bind_param("issdd", $institutionId, $fiscalYear, $fiscalYear, $annualTaxable, $annualTaxable);
                $stmtFallback->execute();
                $slab = $stmtFallback->get_result()->fetch_assoc();
                $stmtFallback->close();
            }
        }

        if (!$slab) {
            // Fail-closed: 0 tax if no matching slab configured for this institution
            return $defaultResult;
        }

        $fixedTax = max(0.0, (float)$slab['fixed_tax_amount']);
        $excessOver = max(0.0, (float)$slab['excess_over_amount']);
        $ratePercent = max(0.0, (float)$slab['rate_percent']);

        $excess = max(0.0, round($annualTaxable - $excessOver, 2));
        $annualTax = round($fixedTax + ($excess * ($ratePercent / 100.0)), 2);
        $monthlyTax = round($annualTax / 12.0, 2);

        return [
            'annual_taxable' => $annualTaxable,
            'matching_slab'  => [
                'id'                 => (int)$slab['id'],
                'slab_name'          => $slab['slab_name'],
                'fiscal_year'        => $slab['fiscal_year'],
                'annual_income_from' => (float)$slab['annual_income_from'],
                'annual_income_to'   => $slab['annual_income_to'] !== null ? (float)$slab['annual_income_to'] : null,
                'fixed_tax_amount'   => $fixedTax,
                'rate_percent'       => $ratePercent,
                'excess_over_amount' => $excessOver,
            ],
            'excess_amount'  => $excess,
            'annual_tax'     => $annualTax,
            'monthly_tax'    => $monthlyTax
        ];
    }

    /**
     * Configure or update staff salary structure
     */
    public function configureStaffSalary(int $institutionId, int $staffId, array $data): bool {
        // Validate staff exists and is active
        $userCheck = $this->conn->prepare("SELECT id, staff_status FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'admin', 'owner', 'student')");
        if (!$userCheck) return false;
        $userCheck->bind_param("ii", $staffId, $institutionId);
        $userCheck->execute();
        $userRow = $userCheck->get_result()->fetch_assoc();
        $userCheck->close();
        if (!$userRow) {
            throw new InvalidArgumentException("Staff member not found in this institution.");
        }
        $allowInactive = !empty($data['allow_inactive']) || !empty($data['is_import']);
        if (!$allowInactive && ($userRow['staff_status'] ?? 'active') !== 'active') {
            throw new InvalidArgumentException("Cannot configure salary for inactive or departed staff.");
        }

        $gross = max(0.0, (float)($data['gross_salary'] ?? 0.0));
        $breakdown = $this->calculateSalaryBreakdown($gross);
        if (isset($data['basic_salary']) && (float)$data['basic_salary'] > 0) {
            $breakdown['basic'] = (float)$data['basic_salary'];
            if (isset($data['house_rent'])) $breakdown['house'] = (float)$data['house_rent'];
            if (isset($data['medical_allowance'])) $breakdown['medical'] = (float)$data['medical_allowance'];
            if (isset($data['conveyance_allowance'])) $breakdown['conveyance'] = (float)$data['conveyance_allowance'];
            if (isset($data['utility_allowance'])) $breakdown['utility'] = (float)$data['utility_allowance'];
        }

        $eveningAllow   = max(0.0, (float)($data['evening_allowance'] ?? 0.0));
        $specialAllow   = max(0.0, (float)($data['special_allowance'] ?? 0.0));
        $employeeCode   = trim($data['employee_code'] ?? '');
        $slabId         = !empty($data['eobi_slab_id']) ? (int)$data['eobi_slab_id'] : null;
        $isExempt       = !empty($data['is_eobi_exempt']) ? 1 : 0;
        $isSessi        = !empty($data['is_sessi_active']) ? 1 : 0;
        $sessiAmount    = max(0.0, (float)($data['sessi_amount'] ?? 0.0));
        $isPf           = !empty($data['is_pf_active']) ? 1 : 0;
        $pfRate         = max(0.0, (float)($data['pf_rate_percent'] ?? 0.0));
        $rawMode        = $data['disbursement_mode'] ?? 'Bank';
        $disbursement   = in_array($rawMode, ['Bank', 'Cash', 'Cheque'], true) ? $rawMode : 'Bank';
        $bankName       = trim((string)($data['bank_name'] ?? 'Configured Bank'));
        $bankAccNo      = trim((string)($data['bank_account_no'] ?? ''));
        $status         = ($data['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $wasConfigured  = $this->getStaffSalaryStructure($institutionId, $staffId) !== null;

        $sql = "INSERT INTO staff_salary_structures (
            institution_id, staff_id, employee_code, gross_salary, basic_salary, house_rent,
            medical_allowance, conveyance_allowance, utility_allowance, evening_allowance,
            special_allowance, eobi_slab_id, is_eobi_exempt, is_sessi_active, sessi_amount,
            is_pf_active, pf_rate_percent, disbursement_mode, bank_name, bank_account_no, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            employee_code = VALUES(employee_code),
            gross_salary = VALUES(gross_salary),
            basic_salary = VALUES(basic_salary),
            house_rent = VALUES(house_rent),
            medical_allowance = VALUES(medical_allowance),
            conveyance_allowance = VALUES(conveyance_allowance),
            utility_allowance = VALUES(utility_allowance),
            evening_allowance = VALUES(evening_allowance),
            special_allowance = VALUES(special_allowance),
            eobi_slab_id = VALUES(eobi_slab_id),
            is_eobi_exempt = VALUES(is_eobi_exempt),
            is_sessi_active = VALUES(is_sessi_active),
            sessi_amount = VALUES(sessi_amount),
            is_pf_active = VALUES(is_pf_active),
            pf_rate_percent = VALUES(pf_rate_percent),
            disbursement_mode = VALUES(disbursement_mode),
            bank_name = VALUES(bank_name),
            bank_account_no = VALUES(bank_account_no),
            status = VALUES(status)";

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                throw new RuntimeException("Database prepare error: " . $this->conn->error);
            }

            $stmt->bind_param(
                "iisddddddddiiididssss",
                $institutionId,
                $staffId,
                $employeeCode,
                $breakdown['gross'],
                $breakdown['basic'],
                $breakdown['house'],
                $breakdown['medical'],
                $breakdown['conveyance'],
                $breakdown['utility'],
                $eveningAllow,
                $specialAllow,
                $slabId,
                $isExempt,
                $isSessi,
                $sessiAmount,
                $isPf,
                $pfRate,
                $disbursement,
                $bankName,
                $bankAccNo,
                $status
            );

            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException('Salary structure could not be saved: ' . $error);
            }
            $stmt->close();
            if (!$this->recordAudit(
                $institutionId,
                $wasConfigured ? 'SALARY_STRUCTURE_UPDATED' : 'SALARY_STRUCTURE_CREATED',
                'staff_salary_structure',
                $staffId,
                $wasConfigured ? 'Staff salary structure updated.' : 'Staff salary structure created.',
                [],
                [
                    'status' => $status,
                    'disbursement_mode' => $disbursement,
                    'eobi_exempt' => (bool)$isExempt,
                    'sessi_enabled' => (bool)$isSessi,
                    'provident_fund_enabled' => (bool)$isPf,
                    'bank_account_configured' => $bankAccNo !== '',
                ]
            )) {
                throw new RuntimeException('Salary structure was not saved because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Get staff salary structure profile
     */
    public function getStaffSalaryStructure(int $institutionId, int $staffId): ?array {
        $sql = "SELECT s.*, u.name as staff_name, u.email, u.designation as user_designation, u.phone,
                       d.name as department_name, sl.slab_name
                FROM staff_salary_structures s
                JOIN users u ON u.id = s.staff_id AND u.institution_id = s.institution_id
                LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = s.institution_id
                LEFT JOIN payroll_eobi_slabs sl ON sl.id = s.eobi_slab_id AND sl.institution_id = s.institution_id
                WHERE s.institution_id = ? AND s.staff_id = ?";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return null;
        $stmt->bind_param("ii", $institutionId, $staffId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /**
     * Generate monthly payroll run (Replicating for_salarry.scx compilation routine)
     */
    public function generateMonthlyPayroll(int $institutionId, string $month, int $year, int $createdBy, array $adjustments = []): array {
        $monthName = ucfirst(strtolower(trim($month)));
        $yearInt = (int)$year;
        $validMonths = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        if (empty($monthName) || !in_array($monthName, $validMonths, true)) {
            throw new InvalidArgumentException('Invalid payroll month specified.');
        }
        $monthNum = (int)date('n', strtotime("1 $monthName $yearInt"));
        if ($monthNum <= 0 || $monthNum > 12) {
            $monthNum = 1;
        }
        if ($yearInt < 2000 || $yearInt > ((int)date('Y') + 1)) {
            throw new InvalidArgumentException('Payroll year is outside the allowed range.');
        }
        $runDate = sprintf('%04d-%02d-28', $yearInt, $monthNum);

        // Check if payroll run exists
        $checkStmt = $this->conn->prepare("SELECT id, status, run_date FROM staff_payroll_runs
                                            WHERE institution_id = ? AND payroll_month = ? AND payroll_year = ?");
        if (!$checkStmt) {
            throw new RuntimeException("DB error: " . $this->conn->error);
        }
        $checkStmt->bind_param("isi", $institutionId, $monthName, $yearInt);
        $checkStmt->execute();
        $existingRun = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();

        if ($existingRun && $existingRun['status'] === 'finalized') {
            throw new RuntimeException("Payroll for $monthName $yearInt is already finalized and locked.");
        }

        $this->conn->begin_transaction();

        try {
            $runId = 0;
            if ($existingRun) {
                $runId = (int)$existingRun['id'];
                // Clean existing items for recalculation
                $delStmt = $this->conn->prepare("DELETE FROM staff_payroll_items WHERE payroll_run_id = ? AND institution_id = ?");
                $delStmt->bind_param("ii", $runId, $institutionId);
                $delStmt->execute();
                $delStmt->close();
            } else {
                $insRun = $this->conn->prepare("INSERT INTO staff_payroll_runs
                    (institution_id, payroll_month, payroll_year, month_number, run_date, status, created_by)
                    VALUES (?, ?, ?, ?, ?, 'draft', ?)");
                $insRun->bind_param("isissi", $institutionId, $monthName, $yearInt, $monthNum, $runDate, $createdBy);
                $isDuplicate = false;
                try {
                    $executed = $insRun->execute();
                    if ($executed) {
                        $runId = (int)$this->conn->insert_id;
                    } else {
                        if ($insRun->errno === 1062 || $this->conn->errno === 1062) {
                            $isDuplicate = true;
                        } else {
                            $err = $insRun->error ?: $this->conn->error;
                            $insRun->close();
                            throw new RuntimeException("Failed to create payroll run: " . $err);
                        }
                    }
                } catch (mysqli_sql_exception $e) {
                    if ($e->getCode() === 1062 || str_contains($e->getMessage(), 'Duplicate entry')) {
                        $isDuplicate = true;
                    } else {
                        $insRun->close();
                        throw $e;
                    }
                }
                $insRun->close();

                if ($isDuplicate) {
                    $recheck = $this->conn->prepare("SELECT id, status, run_date FROM staff_payroll_runs WHERE institution_id = ? AND payroll_month = ? AND payroll_year = ?");
                    if (!$recheck) {
                        throw new RuntimeException("DB error: " . $this->conn->error);
                    }
                    $recheck->bind_param("isi", $institutionId, $monthName, $yearInt);
                    $recheck->execute();
                    $raceRun = $recheck->get_result()->fetch_assoc();
                    $recheck->close();

                    if ($raceRun) {
                        if ($raceRun['status'] === 'finalized') {
                            throw new RuntimeException("Payroll for $monthName $yearInt is already finalized and locked.");
                        }
                        $runId = (int)$raceRun['id'];
                        // Clean existing items for recalculation
                        $delStmt = $this->conn->prepare("DELETE FROM staff_payroll_items WHERE payroll_run_id = ? AND institution_id = ?");
                        $delStmt->bind_param("ii", $runId, $institutionId);
                        $delStmt->execute();
                        $delStmt->close();
                    } else {
                        throw new RuntimeException("Concurrent payroll creation conflict. Please try again.");
                    }
                }
            }

            // Fetch active salary structures for active staff only
            $activeStaffClause = StaffService::activeStaffWhereClause('u');
            $staffSql = "SELECT s.*, u.name as staff_name, u.designation, u.phone, u.cnic, u.joining_date,
                                d.name as department_name
                         FROM staff_salary_structures s
                         JOIN users u ON u.id = s.staff_id AND u.institution_id = s.institution_id
                         LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = s.institution_id
                         WHERE s.institution_id = ? AND s.status = 'active'
                           AND {$activeStaffClause}";

            $staffStmt = $this->conn->prepare($staffSql);
            $staffStmt->bind_param("i", $institutionId);
            $staffStmt->execute();
            $staffRows = $staffStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $staffStmt->close();

            // Fetch active staff loan accounts for automated payroll recovery calculation (active staff only)
            $activeLoanDeductionsByStaff = [];
            $loanSql = "SELECT l.staff_id, l.monthly_installment, l.balance_amount
                        FROM staff_loan_accounts l
                        JOIN users u ON u.id = l.staff_id AND u.institution_id = l.institution_id
                        WHERE l.institution_id = ? AND l.status = 'active' AND l.balance_amount > 0.005
                          AND {$activeStaffClause}
                        ORDER BY l.id ASC";
            $loanStmt = $this->conn->prepare($loanSql);
            if ($loanStmt) {
                $loanStmt->bind_param("i", $institutionId);
                $loanStmt->execute();
                $loanRes = $loanStmt->get_result();
                while ($loanRow = $loanRes->fetch_assoc()) {
                    $lStaffId = (int)$loanRow['staff_id'];
                    $inst = (float)$loanRow['monthly_installment'];
                    $bal = (float)$loanRow['balance_amount'];
                    $scheduledRecovery = round(min($inst, $bal), 2);
                    if ($scheduledRecovery > 0.0) {
                        $activeLoanDeductionsByStaff[$lStaffId] = round(($activeLoanDeductionsByStaff[$lStaffId] ?? 0.0) + $scheduledRecovery, 2);
                    }
                }
                $loanStmt->close();
            }

            // Deduction Policy & Month Adjustments
            $policy = $this->getPayrollSettings($institutionId);
            $enableExcessLeave   = !empty($policy['enable_excess_leave_deduction']);
            $enableLateJoining   = !empty($policy['enable_late_joining_deduction']);
            $salaryDayDivisor    = max(1, (int)($policy['salary_day_divisor'] ?? 30));
            $paidLeaveAllowance  = max(0.0, (float)($policy['paid_leave_allowance_per_month'] ?? 0.0));
            $deductionBasis      = ($policy['deduction_basis'] ?? 'gross_salary') === 'basic_salary' ? 'basic_salary' : 'gross_salary';
            $allowManualOverride = !empty($policy['allow_manual_override']);
            $enableTaxWithholding = !empty($policy['enable_income_tax_withholding']);
            $taxBasis             = ($policy['tax_calculation_basis'] ?? 'taxable_gross') === 'basic_salary' ? 'basic_salary' : 'taxable_gross';
            $allowTaxManualOverride = !empty($policy['allow_tax_manual_override']);

            $storedMonthAdjustments = $this->getMonthAdjustments($institutionId, $monthName, $yearInt);

            $totalStaff = 0;
            $sumGross = 0.0;
            $sumDeductions = 0.0;
            $sumNet = 0.0;
            $sumEobiEmp = 0.0;
            $sumEobiCol = 0.0;
            $sumSessiEmp = 0.0;
            $sumSessiCol = 0.0;
            $sumPfEmp = 0.0;
            $sumPfCol = 0.0;

            $itemSql = "INSERT INTO staff_payroll_items (
                institution_id, payroll_run_id, staff_id, employee_code, staff_name, cnic_no,
                designation, department, disbursement_mode, bank_account_no, morning_gross,
                basic_salary, house_rent, medical_allowance, conveyance_allowance, utility_allowance,
                evening_allowance, special_allowance, arrears, bonus, period_load, total_gross,
                eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax,
                provident_fund, provident_fund_employer, loan_deduction,
                excess_leave_deduction, late_joining_deduction, other_deductions, total_deductions, net_salary
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $itemStmt = $this->conn->prepare($itemSql);
            if (!$itemStmt) {
                throw new RuntimeException("Item prepare error: " . $this->conn->error);
            }

            foreach ($staffRows as $st) {
                $staffId = (int)$st['staff_id'];
                $adj = $adjustments[$staffId] ?? [];

                $morningGross = (float)$st['gross_salary'];
                $basic        = (float)$st['basic_salary'];
                $house        = (float)$st['house_rent'];
                $medical      = (float)$st['medical_allowance'];
                $conv         = (float)$st['conveyance_allowance'];
                $utility      = (float)$st['utility_allowance'];
                $evening      = (float)$st['evening_allowance'];
                $special      = (float)$st['special_allowance'];

                // Variable additions
                $arrears      = max(0.0, (float)($adj['arrears'] ?? 0.0));
                $bonus        = max(0.0, (float)($adj['bonus'] ?? 0.0));
                $periodLoad   = max(0.0, (float)($adj['period_load'] ?? 0.0));

                // Total Gross Earnings (A): mor + eve + sep + arrears + bonus + period_load
                $totalGross = round($morningGross + $evening + $special + $arrears + $bonus + $periodLoad, 2);

                // EOBI Calculation
                $eobiCalc = $this->calculateEobi(
                    $morningGross,
                    $st['eobi_slab_id'] ? (int)$st['eobi_slab_id'] : null,
                    (bool)$st['is_eobi_exempt'],
                    $institutionId,
                    $runDate
                );
                $eobiEmp = $eobiCalc['employee_share'];
                $eobiCol = $eobiCalc['employer_share'];

                // SESSI Calculation
                $sessiCalc = $this->calculateSessi(
                    $morningGross,
                    $basic,
                    !empty($st['is_sessi_active']),
                    (float)($st['sessi_amount'] ?? 0.0),
                    $institutionId,
                    $runDate
                );
                $sessiEmp = $sessiCalc['employee_share'];
                $sessiCol = $sessiCalc['employer_share'];

                // Provident Fund: (pf_rate * basic) / 100 + employer matching share
                $pf = 0.00;
                $pfEmployer = 0.00;
                if (!empty($st['is_pf_active']) && (float)$st['pf_rate_percent'] > 0.0) {
                    $pf = round(($basic * (float)$st['pf_rate_percent']) / 100.0, 2);
                    $pfEmployer = $pf;
                }

                // Income Tax Withholding calculation
                $hasManualTax = false;
                $manualTaxVal = null;
                if (isset($adj['income_tax']) && $adj['income_tax'] !== '' && $adj['income_tax'] !== null) {
                    $hasManualTax = true;
                    $manualTaxVal = (float)$adj['income_tax'];
                }

                $tax = 0.00;
                if ($hasManualTax) {
                    if (!$allowTaxManualOverride) {
                        throw new InvalidArgumentException("Manual income tax overrides are not permitted by current payroll policy for staff ID {$staffId}.");
                    }
                    if ($manualTaxVal < 0.0) {
                        throw new InvalidArgumentException("Income tax override cannot be negative for staff ID {$staffId}.");
                    }
                    $tax = round($manualTaxVal, 2);
                } elseif ($enableTaxWithholding) {
                    $monthlyTaxable = ($taxBasis === 'basic_salary') ? $basic : $totalGross;
                    $taxCalc = $this->calculateIncomeTax($monthlyTaxable, $institutionId, $runDate);
                    $tax = (float)$taxCalc['monthly_tax'];
                } else {
                    $tax = 0.00;
                }

                $autoLoan     = (float)($activeLoanDeductionsByStaff[$staffId] ?? 0.0);
                $manualLoan   = max(0.0, (float)($adj['loan_deduction'] ?? 0.0));
                $loanDeduct   = round($autoLoan + $manualLoan, 2);
                $otherDeduct  = max(0.0, (float)($adj['other_deductions'] ?? 0.0));

                $monthAdj = $storedMonthAdjustments[$staffId] ?? [];

                // Per-day rate calculation from selected basis
                $basisSalary = ($deductionBasis === 'basic_salary') ? $basic : $morningGross;
                $perDaySalary = $salaryDayDivisor > 0 ? ($basisSalary / (float)$salaryDayDivisor) : 0.0;

                // Excess leave calculation (supporting FoxPro shift-wise split)
                $excessLeaveDays = 0.0;
                if (isset($adj['excess_leave_days'])) {
                    $excessLeaveDays = max(0.0, (float)$adj['excess_leave_days']);
                } elseif (!empty($monthAdj['excess_leave_days'])) {
                    $excessLeaveDays = max(0.0, (float)$monthAdj['excess_leave_days']);
                }

                $morningExcess = (float)($adj['morning_excess_days'] ?? ($monthAdj['morning_excess_days'] ?? 0.0));
                $eveningExcess = (float)($adj['evening_excess_days'] ?? ($monthAdj['evening_excess_days'] ?? 0.0));

                $autoExcessLeaveDeduct = 0.00;
                if ($enableExcessLeave) {
                    if ($morningExcess > 0.0 || $eveningExcess > 0.0) {
                        $mDed = round(($morningGross / (float)$salaryDayDivisor) * $morningExcess, 2);
                        $eDed = round(($evening / (float)$salaryDayDivisor) * $eveningExcess, 2);
                        $autoExcessLeaveDeduct = round($mDed + $eDed, 2);
                    } elseif ($excessLeaveDays > 0.0) {
                        $chargeableDays = max(0.0, round($excessLeaveDays - $paidLeaveAllowance, 2));
                        $autoExcessLeaveDeduct = round($chargeableDays * $perDaySalary, 2);
                    }
                }

                // Late joining calculation
                $lateJoinDays = (float)($adj['late_joining_days'] ?? ($monthAdj['late_joining_days'] ?? 0.0));
                $autoLateJoiningDeduct = 0.00;
                if (isset($adj['late_joining_deduction']) && $adj['late_joining_deduction'] !== '' && $adj['late_joining_deduction'] !== null) {
                    $autoLateJoiningDeduct = max(0.0, (float)$adj['late_joining_deduction']);
                } elseif (!empty($monthAdj['late_joining_deduction']) && (float)$monthAdj['late_joining_deduction'] > 0.0) {
                    $autoLateJoiningDeduct = max(0.0, (float)$monthAdj['late_joining_deduction']);
                } elseif ($lateJoinDays > 0.0) {
                    $autoLateJoiningDeduct = round($lateJoinDays * $perDaySalary, 2);
                } elseif ($enableLateJoining && !empty($st['joining_date'])) {
                    $joiningTs = strtotime($st['joining_date']);
                    if ($joiningTs !== false) {
                        $joinYear = (int)date('Y', $joiningTs);
                        $joinMonth = (int)date('n', $joiningTs);
                        $joinDay = (int)date('j', $joiningTs);

                        if ($joinYear === $yearInt && $joinMonth === $monthNum && $joinDay > 1) {
                            $preJoiningDays = $joinDay - 1;
                            $autoLateJoiningDeduct = round($preJoiningDays * $perDaySalary, 2);
                        }
                    }
                }

                // Manual override evaluation
                $hasManualOverride = false;
                $manualExcessLeave = null;

                if (isset($adj['excess_leave_deduction']) && $adj['excess_leave_deduction'] !== '' && $adj['excess_leave_deduction'] !== null) {
                    $hasManualOverride = true;
                    $manualExcessLeave = max(0.0, (float)$adj['excess_leave_deduction']);
                } elseif (isset($monthAdj['manual_excess_leave_deduction']) && $monthAdj['manual_excess_leave_deduction'] !== null) {
                    $hasManualOverride = true;
                    $manualExcessLeave = max(0.0, (float)$monthAdj['manual_excess_leave_deduction']);
                }

                if ($hasManualOverride) {
                    if (!$allowManualOverride) {
                        throw new InvalidArgumentException("Manual deduction overrides are not permitted by current payroll policy for staff ID {$staffId}.");
                    }
                    $excessLeave = $manualExcessLeave;
                } else {
                    $excessLeave = round($autoExcessLeaveDeduct + $autoLateJoiningDeduct, 2);
                }

                $lateJoiningSaved = $autoLateJoiningDeduct;

                // Total Deductions (B): eobi + sessi + tax + pf + loan + excess_leave + other
                $totalDeduct = round($eobiEmp + $sessiEmp + $tax + $pf + $loanDeduct + $excessLeave + $otherDeduct, 2);

                // Net Take-Home Pay: Total Gross (A) - Total Deductions (B)
                $netSalary = max(0.0, round($totalGross - $totalDeduct, 2));

                $empCode  = $st['employee_code'] ?: '';
                $name     = $st['staff_name'];
                $cnic     = !empty($st['cnic']) ? $st['cnic'] : (!empty($st['cnic_no']) ? $st['cnic_no'] : ($st['phone'] ?? ''));
                $desig    = $st['designation'] ?: '';
                $dept     = $st['department_name'] ?: '';
                $mode     = $st['disbursement_mode'];
                $accNo    = $st['bank_account_no'] ?: '';

                $itemStmt->bind_param(
                    "iiisssssssddddddddddddddddddddddddd",
                    $institutionId, $runId, $staffId, $empCode, $name, $cnic,
                    $desig, $dept, $mode, $accNo, $morningGross,
                    $basic, $house, $medical, $conv, $utility,
                    $evening, $special, $arrears, $bonus, $periodLoad, $totalGross,
                    $eobiEmp, $eobiCol, $sessiEmp, $sessiCol, $tax,
                    $pf, $pfEmployer, $loanDeduct,
                    $excessLeave, $lateJoiningSaved, $otherDeduct, $totalDeduct, $netSalary
                );
                $itemStmt->execute();

                $totalStaff++;
                $sumGross      += $totalGross;
                $sumDeductions += $totalDeduct;
                $sumNet        += $netSalary;
                $sumEobiEmp    += $eobiEmp;
                $sumEobiCol    += $eobiCol;
                $sumSessiEmp   += $sessiEmp;
                $sumSessiCol   += $sessiCol;
                $sumPfEmp      += $pf;
                $sumPfCol      += $pfEmployer;
            }
            $itemStmt->close();

            // Update Run Header
            $updRun = $this->conn->prepare("UPDATE staff_payroll_runs SET
                total_staff_count = ?, total_gross_amount = ?, total_deductions_amount = ?,
                total_net_payable = ?, total_eobi_employee = ?, total_eobi_employer = ?,
                total_sessi_employee = ?, total_sessi_employer = ?,
                total_pf_employee = ?, total_pf_employer = ?
                WHERE id = ? AND institution_id = ?");
            $updRun->bind_param("idddddddddii", $totalStaff, $sumGross, $sumDeductions, $sumNet, $sumEobiEmp, $sumEobiCol, $sumSessiEmp, $sumSessiCol, $sumPfEmp, $sumPfCol, $runId, $institutionId);
            $updRun->execute();
            $updRun->close();

            if (!$this->recordAudit(
                $institutionId,
                $existingRun ? 'PAYROLL_RUN_RECALCULATED' : 'PAYROLL_RUN_CREATED',
                'payroll_run',
                $runId,
                $existingRun ? 'Monthly payroll run recalculated.' : 'Monthly payroll run generated.',
                [],
                [
                    'month' => $monthName,
                    'year' => $yearInt,
                    'staff_count' => $totalStaff,
                ],
                $createdBy
            )) {
                throw new RuntimeException('Payroll run was not generated because audit evidence was unavailable.');
            }
            $this->conn->commit();

            return [
                'success'              => true,
                'payroll_run_id'       => $runId,
                'month'                => $monthName,
                'year'                 => $yearInt,
                'staff_count'          => $totalStaff,
                'total_gross'          => $sumGross,
                'total_deductions'     => $sumDeductions,
                'total_net_payable'    => $sumNet,
                'total_eobi'           => round($sumEobiEmp + $sumEobiCol, 2),
                'total_sessi_employee' => $sumSessiEmp,
                'total_sessi_employer' => $sumSessiCol,
                'total_sessi'          => round($sumSessiEmp + $sumSessiCol, 2),
                'total_pf_employee'    => $sumPfEmp,
                'total_pf_employer'    => $sumPfCol,
                'total_pf'             => round($sumPfEmp + $sumPfCol, 2)
            ];

        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Finalize payroll run to freeze calculations
     * Returns true/false by default, or structured array if $returnDetails is true.
     */
    public function finalizePayrollRun(int $institutionId, int $runId, ?int $userId = null, bool $returnDetails = false): bool|array {
        $this->lastAccountingResult = null;
        $now = date('Y-m-d H:i:s');
        $stmt = $this->conn->prepare("UPDATE staff_payroll_runs
                                      SET status = 'finalized', finalized_at = ?
                                      WHERE id = ? AND institution_id = ? AND status = 'draft'");
        if (!$stmt) {
            if ($returnDetails) {
                return [
                    'success'    => false,
                    'message'    => 'Database error preparing payroll finalization.',
                    'run_id'     => $runId,
                    'accounting' => null
                ];
            }
            return false;
        }
        $stmt->bind_param("sii", $now, $runId, $institutionId);
        $res = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($res && $affected > 0) {
            // Apply automated loan recoveries for active accounts
            $loanResult = $this->applyPayrollLoanRecoveries($institutionId, $runId, $userId);
            if (!empty($loanResult) && empty($loanResult['success'])) {
                $rollback = $this->conn->prepare("UPDATE staff_payroll_runs SET status = 'draft', finalized_at = NULL WHERE id = ? AND institution_id = ? AND status = 'finalized'");
                if ($rollback) {
                    $rollback->bind_param("ii", $runId, $institutionId);
                    $rollback->execute();
                    $rollback->close();
                }
                $this->rollbackPayrollLoanRecoveries($institutionId, $runId);
                if ($returnDetails) {
                    return [
                        'success'    => false,
                        'message'    => 'Payroll could not be finalized because loan recovery processing failed: ' . ($loanResult['message'] ?? 'Unknown loan recovery error.'),
                        'run_id'     => $runId,
                        'accounting' => null
                    ];
                }
                return false;
            }

            $accountingResult = null;
            // Automated Daybook accounting hook: post CPV / BPV vouchers for disbursements
            try {
                require_once __DIR__ . '/DaybookService.php';
                $daybookService = new DaybookService($this->conn, $institutionId, (int)($userId ?? $this->actorUserId));
                $accountingResult = $daybookService->postPayrollDisbursementVouchers($runId, $userId);
            } catch (Throwable $e) {
                error_log("Payroll finalization accounting hook exception: " . $e->getMessage());
                $accountingResult = ['success' => false, 'message' => $e->getMessage()];
            }

            $this->lastAccountingResult = $accountingResult;
            if (is_array($accountingResult) && empty($accountingResult['success']) && empty($accountingResult['setup_missing'])) {
                $rollback = $this->conn->prepare("UPDATE staff_payroll_runs SET status = 'draft', finalized_at = NULL WHERE id = ? AND institution_id = ? AND status = 'finalized'");
                if ($rollback) {
                    $rollback->bind_param("ii", $runId, $institutionId);
                    $rollback->execute();
                    $rollback->close();
                }
                $this->rollbackPayrollLoanRecoveries($institutionId, $runId);
                if ($returnDetails) {
                    return [
                        'success'    => false,
                        'message'    => 'Payroll could not be finalized because accounting vouchers were not posted: ' . ($accountingResult['message'] ?? 'Unknown accounting error.'),
                        'run_id'     => $runId,
                        'accounting' => $accountingResult
                    ];
                }
                return false;
            }

            $notice = '';
            if (!empty($accountingResult['setup_missing'])) {
                $notice = " (Note: Accounting vouchers not posted - " . ($accountingResult['message'] ?? 'setup missing') . ")";
            } elseif (!empty($accountingResult['vouchers'])) {
                $vNos = [];
                foreach ($accountingResult['vouchers'] as $v) {
                    if (!empty($v['voucher_no'])) $vNos[] = $v['voucher_no'];
                }
                if (!empty($vNos)) {
                    $notice = " (Vouchers: " . implode(', ', $vNos) . ")";
                }
            }

            if (!$this->recordAudit(
                $institutionId,
                'PAYROLL_RUN_FINALIZED',
                'payroll_run',
                $runId,
                'Payroll run finalized.',
                ['status' => ['before' => 'draft', 'after' => 'finalized']],
                [
                    'loan_recoveries_count' => (int)($loanResult['recoveries_count'] ?? 0),
                    'accounting_vouchers_posted' => count($accountingResult['vouchers'] ?? []),
                    'accounting_setup_missing' => !empty($accountingResult['setup_missing']),
                ],
                $userId
            )) {
                $rollback = $this->conn->prepare("UPDATE staff_payroll_runs SET status = 'draft', finalized_at = NULL WHERE id = ? AND institution_id = ? AND status = 'finalized'");
                if ($rollback) {
                    $rollback->bind_param("ii", $runId, $institutionId);
                    $rollback->execute();
                    $rollback->close();
                }
                $this->rollbackPayrollLoanRecoveries($institutionId, $runId);
                if ($returnDetails) {
                    return [
                        'success' => false,
                        'message' => 'Payroll could not be finalized because audit evidence was unavailable.',
                        'run_id' => $runId,
                        'accounting' => $accountingResult,
                    ];
                }
                return false;
            }

            if ($returnDetails) {
                return [
                    'success'    => true,
                    'message'    => 'Payroll run finalized successfully.' . $notice,
                    'run_id'     => $runId,
                    'accounting' => $accountingResult
                ];
            }

            return true;
        }

        if ($returnDetails) {
            $checkStmt = $this->conn->prepare("SELECT status FROM staff_payroll_runs WHERE id = ? AND institution_id = ?");
            $statusMsg = 'Payroll run not found or could not be locked.';
            if ($checkStmt) {
                $checkStmt->bind_param("ii", $runId, $institutionId);
                $checkStmt->execute();
                $existing = $checkStmt->get_result()->fetch_assoc();
                $checkStmt->close();
                if ($existing && $existing['status'] === 'finalized') {
                    $statusMsg = 'Payroll run is already finalized.';
                }
            }
            return [
                'success'    => false,
                'message'    => $statusMsg,
                'run_id'     => $runId,
                'accounting' => null
            ];
        }

        return false;
    }

    /**
     * Apply active loan recoveries upon payroll finalization.
     * Inserts immutable audit records into staff_loan_recoveries and updates staff_loan_accounts atomically.
     */
    public function applyPayrollLoanRecoveries(int $institutionId, int $runId, ?int $userId = null): array {
        // 1. Idempotency guard: if recoveries for this run already exist, don't re-apply
        $checkStmt = $this->conn->prepare("SELECT COUNT(*) as cnt FROM staff_loan_recoveries
                                           WHERE institution_id = ? AND payroll_run_id = ? AND recovery_type = 'payroll'");
        if (!$checkStmt) {
            return ['success' => false, 'message' => 'DB error checking existing loan recoveries.'];
        }
        $checkStmt->bind_param("ii", $institutionId, $runId);
        $checkStmt->execute();
        $cnt = (int)($checkStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $checkStmt->close();

        if ($cnt > 0) {
            return ['success' => true, 'message' => 'Loan recoveries already applied for this run.', 'already_applied' => true];
        }

        // 2. Fetch run details (run_date, payroll_month, payroll_year)
        $runStmt = $this->conn->prepare("SELECT run_date, payroll_month, payroll_year FROM staff_payroll_runs WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$runStmt) {
            return ['success' => false, 'message' => 'DB error fetching run details.'];
        }
        $runStmt->bind_param("ii", $runId, $institutionId);
        $runStmt->execute();
        $runData = $runStmt->get_result()->fetch_assoc();
        $runStmt->close();

        if (!$runData) {
            return ['success' => false, 'message' => 'Payroll run not found.'];
        }

        $recoveryDate = !empty($runData['run_date']) ? $runData['run_date'] : date('Y-m-d');
        $runPeriodLabel = trim(($runData['payroll_month'] ?? '') . ' ' . ($runData['payroll_year'] ?? ''));

        // 3. Fetch payroll items that have loan deductions
        $itemsStmt = $this->conn->prepare("SELECT staff_id, loan_deduction FROM staff_payroll_items
                                           WHERE institution_id = ? AND payroll_run_id = ? AND loan_deduction > 0.005");
        if (!$itemsStmt) {
            return ['success' => false, 'message' => 'DB error fetching payroll items.'];
        }
        $itemsStmt->bind_param("ii", $institutionId, $runId);
        $itemsStmt->execute();
        $items = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $itemsStmt->close();

        if (empty($items)) {
            return ['success' => true, 'message' => 'No loan deductions to recover for this payroll run.', 'recoveries_count' => 0];
        }

        try {
            $this->conn->begin_transaction();

            $totalRecovered = 0;
            $recoveryNotes = "Payroll deduction for " . $runPeriodLabel;

            $insRecStmt = $this->conn->prepare("INSERT INTO staff_loan_recoveries
                (institution_id, loan_account_id, staff_id, payroll_run_id, recovery_date, amount, recovery_type, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, 'payroll', ?, ?)");
            if (!$insRecStmt) {
                throw new RuntimeException("DB error preparing loan recovery insert: " . $this->conn->error);
            }

            $updLoanStmt = $this->conn->prepare("UPDATE staff_loan_accounts
                SET recovered_amount = ?, balance_amount = ?, status = ?
                WHERE id = ? AND institution_id = ?");
            if (!$updLoanStmt) {
                $insRecStmt->close();
                throw new RuntimeException("DB error preparing loan update: " . $this->conn->error);
            }

            foreach ($items as $item) {
                $staffId = (int)$item['staff_id'];
                $totalLoanDeduction = (float)$item['loan_deduction'];
                if ($totalLoanDeduction <= 0.005) {
                    continue;
                }

                // Fetch active loan accounts for this staff member with FOR UPDATE lock
                $accStmt = $this->conn->prepare("SELECT id, monthly_installment, principal_amount, recovered_amount, balance_amount
                    FROM staff_loan_accounts
                    WHERE institution_id = ? AND staff_id = ? AND status = 'active' AND balance_amount > 0.005
                    ORDER BY id ASC
                    FOR UPDATE");
                if (!$accStmt) {
                    throw new RuntimeException("DB error locking staff loan accounts: " . $this->conn->error);
                }
                $accStmt->bind_param("ii", $institutionId, $staffId);
                $accStmt->execute();
                $staffLoans = $accStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $accStmt->close();

                if (empty($staffLoans)) {
                    continue;
                }

                $remainingToDistribute = $totalLoanDeduction;

                // Pass 1: Allocate standard installment per active loan, capped at balance & remaining
                foreach ($staffLoans as &$loan) {
                    if ($remainingToDistribute <= 0.005) break;

                    $bal = (float)$loan['balance_amount'];
                    $inst = (float)$loan['monthly_installment'];
                    $target = min($inst, $bal);

                    $alloc = round(min($target, $remainingToDistribute), 2);
                    if ($alloc > 0.005) {
                        $loan['allocated'] = ($loan['allocated'] ?? 0.0) + $alloc;
                        $remainingToDistribute = round($remainingToDistribute - $alloc, 2);
                    }
                }
                unset($loan);

                // Pass 2: If any deduction remains, allocate to remaining balance of active loans
                if ($remainingToDistribute > 0.005) {
                    foreach ($staffLoans as &$loan) {
                        if ($remainingToDistribute <= 0.005) break;

                        $bal = (float)$loan['balance_amount'];
                        $alreadyAlloc = (float)($loan['allocated'] ?? 0.0);
                        $remainingLoanBal = round($bal - $alreadyAlloc, 2);

                        if ($remainingLoanBal > 0.005) {
                            $alloc = round(min($remainingLoanBal, $remainingToDistribute), 2);
                            $loan['allocated'] = $alreadyAlloc + $alloc;
                            $remainingToDistribute = round($remainingToDistribute - $alloc, 2);
                        }
                    }
                    unset($loan);
                }

                // Write recoveries and update accounts for this staff member
                foreach ($staffLoans as $loan) {
                    $alloc = (float)($loan['allocated'] ?? 0.0);
                    if ($alloc <= 0.005) {
                        continue;
                    }

                    $loanId = (int)$loan['id'];
                    $newRecovered = round((float)$loan['recovered_amount'] + $alloc, 2);
                    $newBalance = max(0.0, round((float)$loan['balance_amount'] - $alloc, 2));
                    $newStatus = ($newBalance <= 0.005) ? 'settled' : 'active';

                    // Insert recovery audit record
                    $insRecStmt->bind_param("iiiisdsi", $institutionId, $loanId, $staffId, $runId, $recoveryDate, $alloc, $recoveryNotes, $userId);
                    $insRecStmt->execute();

                    // Update loan account balance & status
                    $updLoanStmt->bind_param("ddsii", $newRecovered, $newBalance, $newStatus, $loanId, $institutionId);
                    $updLoanStmt->execute();

                    $totalRecovered++;
                }
            }

            $insRecStmt->close();
            $updLoanStmt->close();

            $this->conn->commit();
            return ['success' => true, 'message' => "Recorded {$totalRecovered} loan recoveries.", 'recoveries_count' => $totalRecovered];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log("applyPayrollLoanRecoveries exception: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Roll back all payroll loan recoveries for a specific payroll run.
     * Reverts staff_loan_accounts balances and statuses, then removes staff_loan_recoveries rows.
     */
    public function rollbackPayrollLoanRecoveries(int $institutionId, int $runId): bool {
        try {
            $this->conn->begin_transaction();

            // 1. Fetch recovery rows for this run
            $recStmt = $this->conn->prepare("SELECT id, loan_account_id, amount FROM staff_loan_recoveries
                                             WHERE institution_id = ? AND payroll_run_id = ? AND recovery_type = 'payroll'
                                             FOR UPDATE");
            if (!$recStmt) {
                throw new RuntimeException("DB error preparing recovery fetch: " . $this->conn->error);
            }
            $recStmt->bind_param("ii", $institutionId, $runId);
            $recStmt->execute();
            $recoveries = $recStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $recStmt->close();

            if (!empty($recoveries)) {
                $updStmt = $this->conn->prepare("UPDATE staff_loan_accounts
                    SET recovered_amount = ?, balance_amount = ?, status = ?
                    WHERE id = ? AND institution_id = ?");
                if (!$updStmt) {
                    throw new RuntimeException("DB error preparing loan revert: " . $this->conn->error);
                }

                foreach ($recoveries as $rec) {
                    $loanId = (int)$rec['loan_account_id'];
                    $amount = (float)$rec['amount'];

                    $loan = $this->getLoanAccountForUpdate($institutionId, $loanId);
                    if (!$loan) continue;

                    $curRecovered = (float)$loan['recovered_amount'];
                    $curBalance = (float)$loan['balance_amount'];
                    $principal = (float)$loan['principal_amount'];

                    $newRecovered = max(0.0, round($curRecovered - $amount, 2));
                    $newBalance = min($principal, round($curBalance + $amount, 2));
                    // If the loan was settled, restore to active since balance is now > 0
                    $newStatus = ($loan['status'] === 'settled' && $newBalance > 0.005) ? 'active' : $loan['status'];

                    $updStmt->bind_param("ddsii", $newRecovered, $newBalance, $newStatus, $loanId, $institutionId);
                    $updStmt->execute();
                }
                $updStmt->close();

                // Delete recovery records
                $delStmt = $this->conn->prepare("DELETE FROM staff_loan_recoveries
                                                 WHERE institution_id = ? AND payroll_run_id = ? AND recovery_type = 'payroll'");
                if (!$delStmt) {
                    throw new RuntimeException("DB error preparing recovery delete: " . $this->conn->error);
                }
                $delStmt->bind_param("ii", $institutionId, $runId);
                $delStmt->execute();
                $delStmt->close();
            }

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log("rollbackPayrollLoanRecoveries exception: " . $e->getMessage());
            return false;
        }
    }


    /**
     * Get staff loan/advance summary for payroll dashboard.
     */
    public function getStaffLoanSummary(int $institutionId): array {
        $stmt = $this->conn->prepare("SELECT
                COUNT(*) AS total_accounts,
                COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_accounts,
                COALESCE(SUM(principal_amount), 0) AS principal_total,
                COALESCE(SUM(recovered_amount), 0) AS recovered_total,
                COALESCE(SUM(CASE WHEN status IN ('active','paused') THEN balance_amount ELSE 0 END), 0) AS outstanding_total
            FROM staff_loan_accounts
            WHERE institution_id = ?");
        if (!$stmt) {
            return ['total_accounts' => 0, 'active_accounts' => 0, 'principal_total' => 0.0, 'recovered_total' => 0.0, 'outstanding_total' => 0.0];
        }
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        return [
            'total_accounts' => (int)($row['total_accounts'] ?? 0),
            'active_accounts' => (int)($row['active_accounts'] ?? 0),
            'principal_total' => (float)($row['principal_total'] ?? 0),
            'recovered_total' => (float)($row['recovered_total'] ?? 0),
            'outstanding_total' => (float)($row['outstanding_total'] ?? 0),
        ];
    }

    /**
     * List staff loan/advance accounts for an institution.
     */
    public function getStaffLoanAccounts(int $institutionId): array {
        $stmt = $this->conn->prepare("SELECT l.*, u.name AS staff_name, u.designation, u.role AS staff_role,
                                             d.name AS department_name
                                      FROM staff_loan_accounts l
                                      JOIN users u ON u.id = l.staff_id AND u.institution_id = l.institution_id
                                      LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = l.institution_id
                                      WHERE l.institution_id = ?
                                      ORDER BY FIELD(l.status, 'active', 'paused', 'settled', 'cancelled'), l.issued_date DESC, l.id DESC");
        if (!$stmt) return [];
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows ?: [];
    }

    /**
     * Create or update a staff loan/advance account.
     */
    public function saveStaffLoanAccount(int $institutionId, array $data, ?int $userId = null): array {
        $loanId = max(0, (int)($data['loan_id'] ?? 0));
        $staffId = max(0, (int)($data['staff_id'] ?? 0));
        $loanType = ($data['loan_type'] ?? 'loan') === 'advance' ? 'advance' : 'loan';
        $reference = strtoupper(trim((string)($data['reference_no'] ?? '')));
        $principal = round(max(0.0, (float)($data['principal_amount'] ?? 0.0)), 2);
        $installment = round(max(0.0, (float)($data['monthly_installment'] ?? 0.0)), 2);
        $issuedDate = trim((string)($data['issued_date'] ?? date('Y-m-d')));
        $requestedStatus = (string)($data['status'] ?? 'active');
        $status = in_array($requestedStatus, ['active', 'paused', 'settled', 'cancelled'], true) ? $requestedStatus : 'active';
        $notes = trim((string)($data['notes'] ?? ''));

        if ($staffId <= 0) {
            return ['success' => false, 'message' => 'Please select a valid staff member.'];
        }
        if ($reference === '') {
            $reference = 'LN-' . date('Ymd-His');
        }
        if ($principal <= 0) {
            return ['success' => false, 'message' => 'Principal amount must be greater than zero.'];
        }
        if ($installment <= 0) {
            return ['success' => false, 'message' => 'Monthly installment must be greater than zero.'];
        }
        if ($installment > $principal) {
            return ['success' => false, 'message' => 'Monthly installment cannot exceed the principal amount.'];
        }
        $dt = DateTime::createFromFormat('Y-m-d', $issuedDate);
        if (!$dt || $dt->format('Y-m-d') !== $issuedDate) {
            return ['success' => false, 'message' => 'Invalid issued date.'];
        }
        if (!$this->staffBelongsToInstitution($institutionId, $staffId)) {
            return ['success' => false, 'message' => 'Staff member not found or not currently active.'];
        }

        try {
            $this->conn->begin_transaction();

            if ($loanId > 0) {
                $existing = $this->getLoanAccountForUpdate($institutionId, $loanId);
                if (!$existing) {
                    throw new RuntimeException('Loan account not found or access denied.');
                }
                if ((float)$existing['recovered_amount'] > 0.0 && abs((float)$existing['principal_amount'] - $principal) > 0.005) {
                    throw new RuntimeException('Principal amount cannot be changed after recoveries are recorded.');
                }
                $recovered = (float)$existing['recovered_amount'];
                if ($principal < $recovered) {
                    throw new RuntimeException('Principal amount cannot be less than recovered amount.');
                }
                $balance = round($principal - $recovered, 2);
                if ($balance <= 0.0) {
                    $status = 'settled';
                    $balance = 0.0;
                } elseif ($status === 'settled') {
                    throw new RuntimeException('Use recovery posting to settle an outstanding loan.');
                }
                $stmt = $this->conn->prepare("UPDATE staff_loan_accounts
                    SET staff_id = ?, loan_type = ?, reference_no = ?, principal_amount = ?, monthly_installment = ?,
                        balance_amount = ?, issued_date = ?, status = ?, notes = ?
                    WHERE id = ? AND institution_id = ?");
                if (!$stmt) throw new RuntimeException('Unable to prepare loan update.');
                $stmt->bind_param('issdddsssii', $staffId, $loanType, $reference, $principal, $installment, $balance, $issuedDate, $status, $notes, $loanId, $institutionId);
                $stmt->execute();
                $stmt->close();
            } else {
                $balance = $status === 'settled' ? 0.0 : $principal;
                $recovered = $status === 'settled' ? $principal : 0.0;
                $stmt = $this->conn->prepare("INSERT INTO staff_loan_accounts
                    (institution_id, staff_id, loan_type, reference_no, principal_amount, monthly_installment, recovered_amount, balance_amount, issued_date, status, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if (!$stmt) throw new RuntimeException('Unable to prepare loan creation.');
                $stmt->bind_param('iissddddsssi', $institutionId, $staffId, $loanType, $reference, $principal, $installment, $recovered, $balance, $issuedDate, $status, $notes, $userId);
                $stmt->execute();
                $loanId = (int)$this->conn->insert_id;
                $stmt->close();
            }

            if (!$this->recordAudit(
                $institutionId,
                isset($existing) ? 'STAFF_LOAN_UPDATED' : 'STAFF_LOAN_CREATED',
                'staff_loan_account',
                $loanId,
                isset($existing) ? 'Staff loan or advance account updated.' : 'Staff loan or advance account created.',
                [],
                [
                    'staff_id' => $staffId,
                    'loan_type' => $loanType,
                    'status' => $status,
                    'issued_date' => $issuedDate,
                ],
                $userId
            )) {
                throw new RuntimeException('Loan account was not saved because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return ['success' => true, 'message' => 'Staff loan/advance account saved successfully.', 'loan_id' => $loanId];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ((int)$this->conn->errno === 1062 || str_contains($e->getMessage(), 'Duplicate entry')) {
                return ['success' => false, 'message' => 'Reference number already exists for this institution.'];
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Change a loan account state without deleting audit history.
     */
    public function updateStaffLoanStatus(int $institutionId, int $loanId, string $status): array {
        if (!in_array($status, ['active', 'paused', 'settled', 'cancelled'], true)) {
            return ['success' => false, 'message' => 'Invalid loan status.'];
        }
        try {
            $this->conn->begin_transaction();
            $loan = $this->getLoanAccountForUpdate($institutionId, $loanId);
            if (!$loan) {
                throw new RuntimeException('Loan account not found or access denied.');
            }
            if ($status === 'settled' && (float)$loan['balance_amount'] > 0.005) {
                throw new RuntimeException('Outstanding loans must be recovered before settlement.');
            }
            if ($status === 'cancelled' && (float)$loan['recovered_amount'] > 0.005) {
                throw new RuntimeException('Loans with recoveries cannot be cancelled. Pause or settle instead.');
            }
            $stmt = $this->conn->prepare("UPDATE staff_loan_accounts SET status = ? WHERE id = ? AND institution_id = ?");
            if (!$stmt) throw new RuntimeException('Unable to prepare status update.');
            $stmt->bind_param('sii', $status, $loanId, $institutionId);
            $stmt->execute();
            $stmt->close();
            if (!$this->recordAudit(
                $institutionId,
                'STAFF_LOAN_STATUS_UPDATED',
                'staff_loan_account',
                $loanId,
                'Staff loan status updated.',
                ['status' => ['before' => $loan['status'], 'after' => $status]],
                ['staff_id' => (int)$loan['staff_id']]
            )) {
                throw new RuntimeException('Loan status was not updated because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return ['success' => true, 'message' => 'Loan status updated successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Record a manual loan recovery and update outstanding balance atomically.
     */
    public function recordStaffLoanRecovery(int $institutionId, int $loanId, float $amount, string $recoveryDate, ?int $userId = null, string $notes = ''): array {
        $amount = round(max(0.0, $amount), 2);
        $dt = DateTime::createFromFormat('Y-m-d', $recoveryDate);
        if ($amount <= 0.0) {
            return ['success' => false, 'message' => 'Recovery amount must be greater than zero.'];
        }
        if (!$dt || $dt->format('Y-m-d') !== $recoveryDate) {
            return ['success' => false, 'message' => 'Invalid recovery date.'];
        }

        try {
            $this->conn->begin_transaction();
            $loan = $this->getLoanAccountForUpdate($institutionId, $loanId);
            if (!$loan) {
                throw new RuntimeException('Loan account not found or access denied.');
            }
            if (!in_array($loan['status'], ['active', 'paused'], true)) {
                throw new RuntimeException('Recoveries can only be recorded against active or paused loans.');
            }
            $balance = (float)$loan['balance_amount'];
            if ($amount > $balance + 0.005) {
                throw new RuntimeException('Recovery amount cannot exceed outstanding balance.');
            }
            $newRecovered = round((float)$loan['recovered_amount'] + $amount, 2);
            $newBalance = max(0.0, round($balance - $amount, 2));
            $newStatus = $newBalance <= 0.005 ? 'settled' : $loan['status'];

            $stmt = $this->conn->prepare("INSERT INTO staff_loan_recoveries
                (institution_id, loan_account_id, staff_id, recovery_date, amount, recovery_type, notes, created_by)
                VALUES (?, ?, ?, ?, ?, 'manual', ?, ?)");
            if (!$stmt) throw new RuntimeException('Unable to prepare recovery insert.');
            $staffId = (int)$loan['staff_id'];
            $stmt->bind_param('iiisdsi', $institutionId, $loanId, $staffId, $recoveryDate, $amount, $notes, $userId);
            $stmt->execute();
            $stmt->close();

            $upd = $this->conn->prepare("UPDATE staff_loan_accounts
                SET recovered_amount = ?, balance_amount = ?, status = ?
                WHERE id = ? AND institution_id = ?");
            if (!$upd) throw new RuntimeException('Unable to prepare loan balance update.');
            $upd->bind_param('ddsii', $newRecovered, $newBalance, $newStatus, $loanId, $institutionId);
            $upd->execute();
            $upd->close();

            if (!$this->recordAudit(
                $institutionId,
                'STAFF_LOAN_RECOVERY_RECORDED',
                'staff_loan_account',
                $loanId,
                'Manual staff loan recovery recorded.',
                ['status' => ['before' => $loan['status'], 'after' => $newStatus]],
                [
                    'staff_id' => $staffId,
                    'recovery_date' => $recoveryDate,
                ],
                $userId
            )) {
                throw new RuntimeException('Loan recovery was not recorded because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return ['success' => true, 'message' => 'Loan recovery recorded successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function staffBelongsToInstitution(int $institutionId, int $staffId): bool {
        $activeClause = StaffService::activeStaffWhereClause('');
        $stmt = $this->conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'admin', 'owner', 'student') AND {$activeClause} LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('ii', $staffId, $institutionId);
        $stmt->execute();
        $found = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $found;
    }

    private function getLoanAccountForUpdate(int $institutionId, int $loanId): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM staff_loan_accounts WHERE id = ? AND institution_id = ? LIMIT 1 FOR UPDATE");
        if (!$stmt) return null;
        $stmt->bind_param('ii', $loanId, $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /**
     * Get Payroll Summary grouped by disbursement mode (bank transfer, Cash, Cheque)
     */
    public function getPayrollSummaryByMode(int $institutionId, int $runId): array {
        $sql = "SELECT disbursement_mode,
                       COUNT(*) as staff_count,
                       SUM(morning_gross) as total_morning_gross,
                       SUM(total_gross) as total_gross,
                       SUM(total_deductions) as total_deductions,
                       SUM(net_salary) as total_net_salary
                FROM staff_payroll_items
                WHERE institution_id = ? AND payroll_run_id = ?
                GROUP BY disbursement_mode";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param("ii", $institutionId, $runId);
        $stmt->execute();
        $res = $stmt->get_result();
        $summary = [];
        while ($row = $res->fetch_assoc()) {
            $mode = $row['disbursement_mode'];
            $summary[$mode] = [
                'mode'             => $mode,
                'staff_count'      => (int)$row['staff_count'],
                'total_gross'      => (float)$row['total_gross'],
                'total_deductions' => (float)$row['total_deductions'],
                'total_net_salary' => (float)$row['total_net_salary']
            ];
        }
        $stmt->close();

        // Bank transfer items
        $bankSql = "SELECT id, employee_code, staff_name, cnic_no, designation, department, bank_account_no, net_salary
                    FROM staff_payroll_items
                    WHERE institution_id = ? AND payroll_run_id = ? AND disbursement_mode = 'Bank'
                    ORDER BY staff_name ASC";
        $bankStmt = $this->conn->prepare($bankSql);
        $bankItems = [];
        if ($bankStmt) {
            $bankStmt->bind_param("ii", $institutionId, $runId);
            $bankStmt->execute();
            $bankRes = $bankStmt->get_result();
            while ($bRow = $bankRes->fetch_assoc()) {
                $bankItems[] = $bRow;
            }
            $bankStmt->close();
        }

        // Cheque payment items (salary72.frx parity)
        $chequeSql = "SELECT i.id, i.employee_code, i.staff_name, i.cnic_no, i.designation, i.department,
                             i.bank_account_no, i.net_salary,
                             COALESCE(sss.bank_name, ps.default_bank_name, '') as bank_name
                      FROM staff_payroll_items i
                      LEFT JOIN staff_salary_structures sss
                             ON sss.staff_id = i.staff_id AND sss.institution_id = i.institution_id
                      LEFT JOIN payroll_settings ps
                             ON ps.institution_id = i.institution_id
                      WHERE i.institution_id = ? AND i.payroll_run_id = ? AND i.disbursement_mode = 'Cheque'
                      ORDER BY i.staff_name ASC";
        $chequeStmt = $this->conn->prepare($chequeSql);
        $chequeItems = [];
        if ($chequeStmt) {
            $chequeStmt->bind_param("ii", $institutionId, $runId);
            $chequeStmt->execute();
            $chequeRes = $chequeStmt->get_result();
            while ($cRow = $chequeRes->fetch_assoc()) {
                $chequeItems[] = $cRow;
            }
            $chequeStmt->close();
        }

        return [
            'modes'        => $summary,
            'bank_items'   => $bankItems,
            'cheque_items' => $chequeItems
        ];
    }

    /**
     * Generate individual Staff Pay Slip data (salary_slip.frx parity)
     */
    public function getStaffPaySlip(int $institutionId, int $runId, int $staffId): ?array {
        $sql = "SELECT i.*, r.payroll_month, r.payroll_year, r.run_date, r.status as run_status
                FROM staff_payroll_items i
                JOIN staff_payroll_runs r ON r.id = i.payroll_run_id AND r.institution_id = i.institution_id
                WHERE i.institution_id = ? AND i.payroll_run_id = ? AND i.staff_id = ?";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return null;
        $stmt->bind_param("iii", $institutionId, $runId, $staffId);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$item) return null;

        $netSalary = (float)$item['net_salary'];
        $item['net_salary_in_words'] = $this->numberToWords($netSalary);

        return $item;
    }

    /**
     * Get Monthly EOBI Schedule (eobi.frx parity)
     */
    public function getMonthlyEobiSchedule(int $institutionId, int $runId): array {
        $sql = "SELECT employee_code, staff_name, cnic_no, designation, department,
                       eobi_employee, eobi_employer, (eobi_employee + eobi_employer) as total_eobi
                FROM staff_payroll_items
                WHERE institution_id = ? AND payroll_run_id = ? AND (eobi_employee > 0 OR eobi_employer > 0)
                ORDER BY staff_name ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param("ii", $institutionId, $runId);
        $stmt->execute();
        $res = $stmt->get_result();
        $items = [];
        $totEmp = 0.0;
        $totCol = 0.0;
        while ($row = $res->fetch_assoc()) {
            $emp = (float)$row['eobi_employee'];
            $col = (float)$row['eobi_employer'];
            $totEmp += $emp;
            $totCol += $col;
            $items[] = [
                'employee_code'  => $row['employee_code'],
                'staff_name'     => $row['staff_name'],
                'cnic_no'        => $row['cnic_no'],
                'designation'    => $row['designation'],
                'department'     => $row['department'],
                'eobi_employee'  => $emp,
                'eobi_employer'  => $col,
                'total_eobi'     => round($emp + $col, 2)
            ];
        }
        $stmt->close();

        return [
            'schedule_items' => $items,
            'total_employee' => round($totEmp, 2),
            'total_employer' => round($totCol, 2),
            'grand_total'    => round($totEmp + $totCol, 2),
            'staff_count'    => count($items)
        ];
    }

    /**
     * Get Monthly SESSI Schedule (sessi.frx / FoxPro sessi parity)
     */
    public function getMonthlySessiSchedule(int $institutionId, int $runId): array {
        $sql = "SELECT employee_code, staff_name, cnic_no, designation, department,
                       sessi_amount as sessi_employee, sessi_employer,
                       (sessi_amount + sessi_employer) as total_sessi
                FROM staff_payroll_items
                WHERE institution_id = ? AND payroll_run_id = ? AND (sessi_amount > 0 OR sessi_employer > 0)
                ORDER BY staff_name ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param("ii", $institutionId, $runId);
        $stmt->execute();
        $res = $stmt->get_result();
        $items = [];
        $totEmp = 0.0;
        $totCol = 0.0;
        while ($row = $res->fetch_assoc()) {
            $emp = (float)$row['sessi_employee'];
            $col = (float)$row['sessi_employer'];
            $totEmp += $emp;
            $totCol += $col;
            $items[] = [
                'employee_code'  => $row['employee_code'],
                'staff_name'     => $row['staff_name'],
                'cnic_no'        => $row['cnic_no'],
                'designation'    => $row['designation'],
                'department'     => $row['department'],
                'sessi_employee' => $emp,
                'sessi_employer' => $col,
                'total_sessi'    => round($emp + $col, 2)
            ];
        }
        $stmt->close();

        return [
            'schedule_items' => $items,
            'total_employee' => round($totEmp, 2),
            'total_employer' => round($totCol, 2),
            'grand_total'    => round($totEmp + $totCol, 2),
            'staff_count'    => count($items)
        ];
    }

    /**
     * Get Monthly Cheque Payment Register (salary72.frx FoxPro parity)
     */
    public function getMonthlyChequeRegister(int $institutionId, int $runId): array {
        $runStmt = $this->conn->prepare("
            SELECT id, payroll_month, payroll_year, run_date, status
            FROM staff_payroll_runs
            WHERE id = ? AND institution_id = ?
            LIMIT 1
        ");
        $run = null;
        if ($runStmt) {
            $runStmt->bind_param("ii", $runId, $institutionId);
            $runStmt->execute();
            $run = $runStmt->get_result()->fetch_assoc();
            $runStmt->close();
        }

        $sql = "SELECT i.id, i.staff_id, i.employee_code, i.staff_name, i.cnic_no,
                       i.designation, i.department, i.disbursement_mode, i.bank_account_no, i.net_salary,
                       COALESCE(sss.bank_name, ps.default_bank_name, '') as bank_name
                FROM staff_payroll_items i
                LEFT JOIN staff_salary_structures sss
                       ON sss.staff_id = i.staff_id AND sss.institution_id = i.institution_id
                LEFT JOIN payroll_settings ps
                       ON ps.institution_id = i.institution_id
                WHERE i.institution_id = ? AND i.payroll_run_id = ? AND i.disbursement_mode = 'Cheque'
                ORDER BY i.staff_name ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [
                'run'              => $run,
                'register_items'   => [],
                'total_net_salary' => 0.0,
                'staff_count'      => 0
            ];
        }

        $stmt->bind_param("ii", $institutionId, $runId);
        $stmt->execute();
        $res = $stmt->get_result();
        $items = [];
        $totalNet = 0.0;
        $sr = 1;
        while ($row = $res->fetch_assoc()) {
            $net = (float)$row['net_salary'];
            $totalNet += $net;
            $items[] = [
                'sr_no'          => $sr++,
                'id'             => (int)$row['id'],
                'staff_id'       => (int)$row['staff_id'],
                'employee_code'  => $row['employee_code'],
                'staff_name'     => $row['staff_name'],
                'cnic_no'        => $row['cnic_no'],
                'designation'    => $row['designation'],
                'department'     => $row['department'],
                'bank_name'      => $row['bank_name'],
                'cheque_no'      => $row['bank_account_no'] ?: '',
                'net_salary'     => $net,
                'signature_line' => ''
            ];
        }
        $stmt->close();

        return [
            'run'              => $run,
            'register_items'   => $items,
            'total_net_salary' => round($totalNet, 2),
            'staff_count'      => count($items)
        ];
    }

    /**
     * Pure PHP implementation of legacy ntoword.prg (Pakistani currency converter)
     */
    public function numberToWords(float $amount): string {
        $amount = round($amount, 2);
        if ($amount <= 0.0) return "NIL";

        $units = ['', 'ONE', 'TWO', 'THREE', 'FOUR', 'FIVE', 'SIX', 'SEVEN', 'EIGHT', 'NINE'];
        $teens = ['TEN', 'ELEVEN', 'TWELVE', 'THIRTEEN', 'FOURTEEN', 'FIFTEEN', 'SIXTEEN', 'SEVENTEEN', 'EIGHTEEN', 'NINETEEN'];
        $tens  = ['', '', 'TWENTY', 'THIRTY', 'FORTY', 'FIFTY', 'SIXTY', 'SEVENTY', 'EIGHTY', 'NINETY'];

        $intPart  = (int)floor($amount);
        $fraction = (int)round(($amount - $intPart) * 100);

        $convertBelowThousand = function(int $n) use ($units, $teens, $tens, &$convertBelowThousand): string {
            $str = '';
            if ($n >= 100) {
                $str .= $units[(int)floor($n / 100)] . ' HUNDRED ';
                $n %= 100;
            }
            if ($n >= 20) {
                $str .= $tens[(int)floor($n / 10)] . ' ';
                $n %= 10;
            } elseif ($n >= 10) {
                $str .= $teens[$n - 10] . ' ';
                $n = 0;
            }
            if ($n > 0) {
                $str .= $units[$n] . ' ';
            }
            return trim($str);
        };

        $words = '';
        // Billions
        if ($intPart >= 1000000000) {
            $words .= $convertBelowThousand((int)floor($intPart / 1000000000)) . ' BILLION ';
            $intPart %= 1000000000;
        }
        // Millions
        if ($intPart >= 1000000) {
            $words .= $convertBelowThousand((int)floor($intPart / 1000000)) . ' MILLION ';
            $intPart %= 1000000;
        }
        // Thousands
        if ($intPart >= 1000) {
            $words .= $convertBelowThousand((int)floor($intPart / 1000)) . ' THOUSAND ';
            $intPart %= 1000;
        }
        // Remaining Hundreds
        if ($intPart > 0) {
            $words .= $convertBelowThousand($intPart);
        }

        $words = trim($words);
        $result = 'RUPEES ' . ($words ?: 'ZERO');

        if ($fraction > 0) {
            $result .= ' AND PAISA ' . $convertBelowThousand($fraction);
        }

        return $result . ' ONLY';
    }

    /**
     * Get recent payroll runs for institution
     */
    public function getPayrollRuns(int $institutionId, int $limit = 12): array {
        $stmt = $this->conn->prepare("SELECT * FROM staff_payroll_runs WHERE institution_id = ? ORDER BY payroll_year DESC, month_number DESC LIMIT ?");
        if (!$stmt) return [];
        $stmt->bind_param("ii", $institutionId, $limit);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    /**
     * Get configured staff salary structures for institution
     */
    public function getSalaryStructures(int $institutionId, bool $activeOnly = true): array {
        $statusClause = $activeOnly ? (" AND " . StaffService::activeStaffWhereClause('u')) : "";
        $stmt = $this->conn->prepare("SELECT s.*, u.name as staff_name, u.role as staff_role, u.designation as user_designation,
                                             d.name as department_name, sl.slab_name
                                      FROM staff_salary_structures s
                                      JOIN users u ON u.id = s.staff_id AND u.institution_id = s.institution_id
                                      LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = s.institution_id
                                      LEFT JOIN payroll_eobi_slabs sl ON sl.id = s.eobi_slab_id AND sl.institution_id = s.institution_id
                                      WHERE s.institution_id = ?{$statusClause}
                                      ORDER BY u.name ASC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    /**
     * Get active staff users for payroll configuration dropdowns
     */
    public function getEligibleStaffUsers(int $institutionId): array {
        $activeClause = StaffService::activeStaffWhereClause('u');
        $stmt = $this->conn->prepare("SELECT u.id, u.name, u.role, u.designation, d.name as department_name
                                      FROM users u
                                      LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = u.institution_id
                                      WHERE u.institution_id = ? AND u.role NOT IN ('super_admin', 'admin', 'owner', 'student')
                                        AND {$activeClause}
                                      ORDER BY u.name ASC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    /**
     * Get count of active staff users who do not have a salary structure configured yet.
     *
     * @param int $institutionId Tenant institution ID
     * @return int Count of active staff needing salary setup
     */
    public function getActiveStaffMissingSalaryCount(int $institutionId): int {
        $activeClause = StaffService::activeStaffWhereClause('u');
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) as cnt
            FROM users u
            WHERE u.institution_id = ?
              AND u.role NOT IN ('super_admin', 'admin', 'owner', 'student')
              AND {$activeClause}
              AND NOT EXISTS (
                  SELECT 1 FROM staff_salary_structures s
                  WHERE s.staff_id = u.id AND s.institution_id = u.institution_id
              )
        ");
        if (!$stmt) return 0;
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int)($res['cnt'] ?? 0);
    }

    /**
     * Get comprehensive Payroll & Statutory Report data
     *
     * @param int $institutionId Tenant institution ID
     * @param int|null $year Optional year filter (null for all or current)
     * @param int|null $runId Optional single run filter
     * @return array
     */
    public function getPayrollReport(int $institutionId, ?int $year = null, ?int $runId = null): array {
        // 1. Fetch available years for filter
        $yearStmt = $this->conn->prepare("
            SELECT DISTINCT payroll_year
            FROM staff_payroll_runs
            WHERE institution_id = ?
            ORDER BY payroll_year DESC
        ");
        $years = [];
        if ($yearStmt) {
            $yearStmt->bind_param("i", $institutionId);
            $yearStmt->execute();
            $res = $yearStmt->get_result();
            while ($yRow = $res->fetch_assoc()) {
                $years[] = (int)$yRow['payroll_year'];
            }
            $yearStmt->close();
        }
        if (empty($years)) {
            $years = [(int)date('Y')];
        }

        // 2. Fetch available runs for filter dropdown
        $allRunsStmt = $this->conn->prepare("
            SELECT id, payroll_month, payroll_year, status, run_date
            FROM staff_payroll_runs
            WHERE institution_id = ?
            ORDER BY payroll_year DESC, month_number DESC, id DESC
        ");
        $availableRuns = [];
        if ($allRunsStmt) {
            $allRunsStmt->bind_param("i", $institutionId);
            $allRunsStmt->execute();
            $availableRuns = $allRunsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $allRunsStmt->close();
        }

        // 3. Build query for filtered runs
        $whereClauses = ["r.institution_id = ?"];
        $params = [$institutionId];
        $types = "i";

        if ($runId !== null && $runId > 0) {
            $whereClauses[] = "r.id = ?";
            $params[] = $runId;
            $types .= "i";
        } elseif ($year !== null && $year > 0) {
            $whereClauses[] = "r.payroll_year = ?";
            $params[] = $year;
            $types .= "i";
        }

        $whereSql = implode(" AND ", $whereClauses);

        $sql = "
            SELECT r.*,
                   COALESCE((
                       SELECT SUM(i.income_tax)
                       FROM staff_payroll_items i
                       WHERE i.payroll_run_id = r.id AND i.institution_id = r.institution_id
                   ), 0.00) AS total_income_tax
            FROM staff_payroll_runs r
            WHERE {$whereSql}
            ORDER BY r.payroll_year DESC, r.month_number DESC, r.id DESC
        ";

        $stmt = $this->conn->prepare($sql);
        $runs = [];
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $eobiEmp = (float)($row['total_eobi_employee'] ?? 0.0);
                $eobiEmpr = (float)($row['total_eobi_employer'] ?? 0.0);
                $sessiEmp = (float)($row['total_sessi_employee'] ?? 0.0);
                $sessiEmpr = (float)($row['total_sessi_employer'] ?? 0.0);

                $row['total_eobi'] = round($eobiEmp + $eobiEmpr, 2);
                $row['total_sessi'] = round($sessiEmp + $sessiEmpr, 2);
                $row['total_income_tax'] = round((float)($row['total_income_tax'] ?? 0.0), 2);
                $row['total_gross_amount'] = round((float)($row['total_gross_amount'] ?? 0.0), 2);
                $row['total_deductions_amount'] = round((float)($row['total_deductions_amount'] ?? 0.0), 2);
                $row['total_net_payable'] = round((float)($row['total_net_payable'] ?? 0.0), 2);
                $row['total_staff_count'] = (int)($row['total_staff_count'] ?? 0);

                $runs[] = $row;
            }
            $stmt->close();
        }

        // 4. Calculate Aggregate Period KPIs
        $kpis = [
            'total_gross_payroll'   => 0.0,
            'total_net_payable'     => 0.0,
            'total_deductions'      => 0.0,
            'total_eobi'            => 0.0,
            'total_eobi_employee'   => 0.0,
            'total_eobi_employer'   => 0.0,
            'total_sessi'           => 0.0,
            'total_sessi_employee'  => 0.0,
            'total_sessi_employer'  => 0.0,
            'total_income_tax'      => 0.0,
            'total_runs_count'      => count($runs),
            'total_staff_disbursed' => 0,
        ];

        $runIds = [];
        foreach ($runs as $r) {
            $runIds[] = (int)$r['id'];
            $kpis['total_gross_payroll']   += (float)$r['total_gross_amount'];
            $kpis['total_net_payable']     += (float)$r['total_net_payable'];
            $kpis['total_deductions']      += (float)$r['total_deductions_amount'];
            $kpis['total_eobi']            += (float)$r['total_eobi'];
            $kpis['total_eobi_employee']   += (float)$r['total_eobi_employee'];
            $kpis['total_eobi_employer']   += (float)$r['total_eobi_employer'];
            $kpis['total_sessi']           += (float)$r['total_sessi'];
            $kpis['total_sessi_employee']  += (float)$r['total_sessi_employee'];
            $kpis['total_sessi_employer']  += (float)$r['total_sessi_employer'];
            $kpis['total_income_tax']      += (float)$r['total_income_tax'];
            $kpis['total_staff_disbursed'] += (int)$r['total_staff_count'];
        }

        $kpis['total_gross_payroll']  = round($kpis['total_gross_payroll'], 2);
        $kpis['total_net_payable']    = round($kpis['total_net_payable'], 2);
        $kpis['total_deductions']     = round($kpis['total_deductions'], 2);
        $kpis['total_eobi']           = round($kpis['total_eobi'], 2);
        $kpis['total_eobi_employee']  = round($kpis['total_eobi_employee'], 2);
        $kpis['total_eobi_employer']  = round($kpis['total_eobi_employer'], 2);
        $kpis['total_sessi']          = round($kpis['total_sessi'], 2);
        $kpis['total_sessi_employee'] = round($kpis['total_sessi_employee'], 2);
        $kpis['total_sessi_employer'] = round($kpis['total_sessi_employer'], 2);
        $kpis['total_income_tax']     = round($kpis['total_income_tax'], 2);

        // 5. Disbursement Breakdown (Bank, Cash, Cheque)
        $disbursement = [
            'Bank'   => ['mode' => 'Bank',   'staff_count' => 0, 'total_gross' => 0.0, 'total_deductions' => 0.0, 'total_net' => 0.0, 'percentage' => 0.0],
            'Cash'   => ['mode' => 'Cash',   'staff_count' => 0, 'total_gross' => 0.0, 'total_deductions' => 0.0, 'total_net' => 0.0, 'percentage' => 0.0],
            'Cheque' => ['mode' => 'Cheque', 'staff_count' => 0, 'total_gross' => 0.0, 'total_deductions' => 0.0, 'total_net' => 0.0, 'percentage' => 0.0],
        ];

        if (!empty($runIds)) {
            $inPlaceholders = implode(',', array_fill(0, count($runIds), '?'));
            $disbSql = "
                SELECT disbursement_mode,
                       COUNT(*) as staff_count,
                       SUM(total_gross) as total_gross,
                       SUM(total_deductions) as total_deductions,
                       SUM(net_salary) as total_net_salary
                FROM staff_payroll_items
                WHERE institution_id = ? AND payroll_run_id IN ({$inPlaceholders})
                GROUP BY disbursement_mode
            ";
            $disbStmt = $this->conn->prepare($disbSql);
            if ($disbStmt) {
                $bindTypes = 'i' . str_repeat('i', count($runIds));
                $bindVals = array_merge([$institutionId], $runIds);
                $disbStmt->bind_param($bindTypes, ...$bindVals);
                $disbStmt->execute();
                $disbRes = $disbStmt->get_result();
                while ($dRow = $disbRes->fetch_assoc()) {
                    $mode = $dRow['disbursement_mode'];
                    if (isset($disbursement[$mode])) {
                        $disbursement[$mode]['staff_count'] = (int)$dRow['staff_count'];
                        $disbursement[$mode]['total_gross'] = round((float)$dRow['total_gross'], 2);
                        $disbursement[$mode]['total_deductions'] = round((float)$dRow['total_deductions'], 2);
                        $disbursement[$mode]['total_net'] = round((float)$dRow['total_net_salary'], 2);
                    }
                }
                $disbStmt->close();
            }
        }

        // Calculate percentage of net payable
        $totalNetVolume = $kpis['total_net_payable'];
        foreach ($disbursement as $mKey => $mData) {
            if ($totalNetVolume > 0.0) {
                $disbursement[$mKey]['percentage'] = round(($mData['total_net'] / $totalNetVolume) * 100, 1);
            } else {
                $disbursement[$mKey]['percentage'] = 0.0;
            }
        }

        return [
            'years'           => $years,
            'available_runs'  => $availableRuns,
            'selected_year'   => $year,
            'selected_run_id' => $runId,
            'runs'            => $runs,
            'kpis'            => $kpis,
            'disbursement'    => $disbursement,
        ];
    }

    /**
     * Export Payroll & Statutory Report to CSV (Formula-Injection Protected)
     *
     * @param int $institutionId Tenant institution ID
     * @param int|null $year Optional year filter
     * @param int|null $runId Optional run filter
     * @param string $institutionName Institution name for header
     */
    public function exportPayrollReportCsv(int $institutionId, ?int $year = null, ?int $runId = null, string $institutionName = ''): void {
        $report = $this->getPayrollReport($institutionId, $year, $runId);
        $kpis = $report['kpis'];
        $runs = $report['runs'];
        $disbursement = $report['disbursement'];

        if (!$this->recordAudit(
            $institutionId,
            'PAYROLL_REPORT_EXPORTED',
            'payroll_report',
            $runId ?? $year,
            'Payroll report exported.',
            [],
            ['year' => $year, 'payroll_run_id' => $runId, 'run_count' => count($runs)]
        )) {
            throw new RuntimeException('Payroll report export was blocked because audit evidence was unavailable.');
        }

        $filenamePeriod = $year ? (string)$year : ($runId ? ('run_' . $runId) : 'all_cycles');
        $filename = 'payroll_statutory_report_' . $filenamePeriod . '_' . date('Ymd_His') . '.csv';

        if (ob_get_length()) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $out = fopen('php://output', 'w');
        if ($out) {
            // UTF-8 BOM for Microsoft Excel compatibility
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            $csvSanitize = function ($value) {
                $str = (string)($value ?? '');
                if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                    return "'" . $str;
                }
                return $str;
            };

            // Metadata Header
            fputcsv($out, array_map($csvSanitize, [
                'ScholarAIMS Payroll & Statutory Compliance Report',
                $institutionName ?: ('Institution #' . $institutionId),
                'Generated: ' . date('Y-m-d H:i:s')
            ]));
            fputcsv($out, array_map($csvSanitize, [
                'Filter Scope:',
                $year ? ('Year ' . $year) : ($runId ? ('Run ID #' . $runId) : 'All Cycles')
            ]));
            fputcsv($out, []); // Blank line

            // Section 1: KPI Summary
            fputcsv($out, array_map($csvSanitize, ['--- PERIOD KPI SUMMARY ---']));
            fputcsv($out, array_map($csvSanitize, [
                'Metric', 'Amount (PKR)'
            ]));
            fputcsv($out, array_map($csvSanitize, ['Total Gross Payroll', number_format($kpis['total_gross_payroll'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Net Payable', number_format($kpis['total_net_payable'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Deductions', number_format($kpis['total_deductions'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['EOBI Total (Emp + Employer)', number_format($kpis['total_eobi'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['SESSI Total (Emp + Employer)', number_format($kpis['total_sessi'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Income Tax Total', number_format($kpis['total_income_tax'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Payroll Runs', (string)$kpis['total_runs_count']]));
            fputcsv($out, array_map($csvSanitize, ['Total Staff Disbursed', (string)$kpis['total_staff_disbursed']]));
            fputcsv($out, []); // Blank line

            // Section 2: Disbursement Breakdown
            fputcsv($out, array_map($csvSanitize, ['--- DISBURSEMENT BREAKDOWN ---']));
            fputcsv($out, array_map($csvSanitize, [
                'Mode', 'Staff Count', 'Gross Amount', 'Deductions', 'Net Payable', 'Share %'
            ]));
            foreach (['Bank', 'Cash', 'Cheque'] as $m) {
                $d = $disbursement[$m];
                fputcsv($out, array_map($csvSanitize, [
                    $d['mode'],
                    (string)$d['staff_count'],
                    number_format($d['total_gross'], 2, '.', ''),
                    number_format($d['total_deductions'], 2, '.', ''),
                    number_format($d['total_net'], 2, '.', ''),
                    number_format($d['percentage'], 1, '.', '') . '%'
                ]));
            }
            fputcsv($out, []); // Blank line

            // Section 3: Payroll Runs Detail Table
            fputcsv($out, array_map($csvSanitize, ['--- PAYROLL RUNS REGISTER ---']));
            fputcsv($out, array_map($csvSanitize, [
                'Run ID', 'Period Month/Year', 'Run Date', 'Staff Count', 'Gross Payroll',
                'Deductions', 'Net Payable', 'EOBI Total', 'SESSI Total', 'Income Tax', 'Status'
            ]));
            foreach ($runs as $r) {
                fputcsv($out, array_map($csvSanitize, [
                    (string)$r['id'],
                    $r['payroll_month'] . ' ' . $r['payroll_year'],
                    $r['run_date'],
                    (string)$r['total_staff_count'],
                    number_format((float)$r['total_gross_amount'], 2, '.', ''),
                    number_format((float)$r['total_deductions_amount'], 2, '.', ''),
                    number_format((float)$r['total_net_payable'], 2, '.', ''),
                    number_format((float)$r['total_eobi'], 2, '.', ''),
                    number_format((float)$r['total_sessi'], 2, '.', ''),
                    number_format((float)$r['total_income_tax'], 2, '.', ''),
                    strtoupper($r['status'])
                ]));
            }

            fclose($out);
        }
        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }

    /**
     * Get Comprehensive Annual Statutory Report Data (EOBI, SESSI, Income Tax)
     * Parity: annual_eobi.frx, sessi.frx, and statutory compliance returns.
     * Note: Strictly filters for finalized/disbursed runs to avoid inflating legal remittances.
     *
     * @param int $institutionId Tenant institution ID
     * @param int|null $year Optional year filter (defaults to current or latest available)
     * @return array
     */
    public function getAnnualStatutoryReport(int $institutionId, $year = null, string $periodType = 'calendar'): array {
        // 1. Fetch available years for filter
        $yearStmt = $this->conn->prepare("
            SELECT DISTINCT payroll_year
            FROM staff_payroll_runs
            WHERE institution_id = ?
            ORDER BY payroll_year DESC
        ");
        $years = [];
        if ($yearStmt) {
            $yearStmt->bind_param("i", $institutionId);
            $yearStmt->execute();
            $res = $yearStmt->get_result();
            while ($yRow = $res->fetch_assoc()) {
                $years[] = (int)$yRow['payroll_year'];
            }
            $yearStmt->close();
        }
        if (empty($years)) {
            $years = [(int)date('Y')];
        }

        $isFiscal = ($periodType === 'fiscal');

        if ($year === null || (is_numeric($year) && (int)$year <= 0)) {
            if ($isFiscal) {
                // If fiscal, current date: if month >= 7, fiscal start is current year, else current year - 1
                $cMonth = (int)date('n');
                $cYear = (int)date('Y');
                $startYear = ($cMonth >= 7) ? $cYear : ($cYear - 1);
            } else {
                $startYear = $years[0];
            }
        } else {
            $startYear = (int)$year;
        }

        $endYear = $isFiscal ? ($startYear + 1) : $startYear;
        $periodLabel = $isFiscal
            ? sprintf("FY %d-%d (July %d - June %d)", $startYear, $endYear, $startYear, $endYear)
            : sprintf("CY %d (January - December)", $startYear);

        // 2. Fetch draft runs in the selected period (surfaced as warnings, excluded from totals)
        if ($isFiscal) {
            $draftSql = "
                SELECT id, payroll_month, payroll_year, month_number, run_date, total_staff_count, total_gross_amount, status
                FROM staff_payroll_runs
                WHERE institution_id = ? AND ((payroll_year = ? AND month_number >= 7) OR (payroll_year = ? AND month_number <= 6)) AND status = 'draft'
                ORDER BY (CASE WHEN month_number >= 7 THEN month_number - 7 ELSE month_number + 5 END) ASC, id ASC
            ";
            $draftStmt = $this->conn->prepare($draftSql);
            $draftWarnings = [];
            if ($draftStmt) {
                $draftStmt->bind_param("iii", $institutionId, $startYear, $endYear);
                $draftStmt->execute();
                $draftWarnings = $draftStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $draftStmt->close();
            }
        } else {
            $draftStmt = $this->conn->prepare("
                SELECT id, payroll_month, payroll_year, month_number, run_date, total_staff_count, total_gross_amount, status
                FROM staff_payroll_runs
                WHERE institution_id = ? AND payroll_year = ? AND status = 'draft'
                ORDER BY month_number ASC, id ASC
            ");
            $draftWarnings = [];
            if ($draftStmt) {
                $draftStmt->bind_param("ii", $institutionId, $startYear);
                $draftStmt->execute();
                $draftWarnings = $draftStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $draftStmt->close();
            }
        }

        // 3. Fetch finalized/disbursed runs in the selected period
        if ($isFiscal) {
            $finalizedSql = "
                SELECT id, payroll_month, payroll_year, month_number, run_date, total_staff_count,
                       total_gross_amount, total_deductions_amount, total_net_payable,
                       total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
                       status
                FROM staff_payroll_runs
                WHERE institution_id = ? AND ((payroll_year = ? AND month_number >= 7) OR (payroll_year = ? AND month_number <= 6)) AND status IN ('finalized', 'disbursed')
                ORDER BY (CASE WHEN month_number >= 7 THEN month_number - 7 ELSE month_number + 5 END) ASC, id ASC
            ";
            $finalizedStmt = $this->conn->prepare($finalizedSql);
            $finalizedRuns = [];
            $runIds = [];
            if ($finalizedStmt) {
                $finalizedStmt->bind_param("iii", $institutionId, $startYear, $endYear);
                $finalizedStmt->execute();
                $finalizedRuns = $finalizedStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $finalizedStmt->close();
                foreach ($finalizedRuns as $fr) {
                    $runIds[] = (int)$fr['id'];
                }
            }
        } else {
            $finalizedStmt = $this->conn->prepare("
                SELECT id, payroll_month, payroll_year, month_number, run_date, total_staff_count,
                       total_gross_amount, total_deductions_amount, total_net_payable,
                       total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
                       status
                FROM staff_payroll_runs
                WHERE institution_id = ? AND payroll_year = ? AND status IN ('finalized', 'disbursed')
                ORDER BY month_number ASC, id ASC
            ");
            $finalizedRuns = [];
            $runIds = [];
            if ($finalizedStmt) {
                $finalizedStmt->bind_param("ii", $institutionId, $startYear);
                $finalizedStmt->execute();
                $finalizedRuns = $finalizedStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $finalizedStmt->close();
                foreach ($finalizedRuns as $fr) {
                    $runIds[] = (int)$fr['id'];
                }
            }
        }

        // 4. Initialize 12-month progression structure (July-June for fiscal, Jan-Dec for calendar)
        $monthNames = [
            1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
            5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
            9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
        ];
        $shortMonths = [
            1 => 'jan', 2 => 'feb', 3 => 'mar', 4 => 'apr',
            5 => 'may', 6 => 'jun', 7 => 'jul', 8 => 'aug',
            9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dec'
        ];

        if ($isFiscal) {
            $monthSeq = [
                ['month' => 7,  'year' => $startYear],
                ['month' => 8,  'year' => $startYear],
                ['month' => 9,  'year' => $startYear],
                ['month' => 10, 'year' => $startYear],
                ['month' => 11, 'year' => $startYear],
                ['month' => 12, 'year' => $startYear],
                ['month' => 1,  'year' => $endYear],
                ['month' => 2,  'year' => $endYear],
                ['month' => 3,  'year' => $endYear],
                ['month' => 4,  'year' => $endYear],
                ['month' => 5,  'year' => $endYear],
                ['month' => 6,  'year' => $endYear],
            ];
        } else {
            $monthSeq = [];
            for ($m = 1; $m <= 12; $m++) {
                $monthSeq[] = ['month' => $m, 'year' => $startYear];
            }
        }

        $monthlySchedule = [];
        $monthSlotMap = []; // 'YYYY_MM' => index in $monthlySchedule
        foreach ($monthSeq as $idx => $mInfo) {
            $mNum = $mInfo['month'];
            $mYr  = $mInfo['year'];
            $slotKey = sprintf("%04d_%02d", $mYr, $mNum);
            $monthSlotMap[$slotKey] = $idx;
            $monthlySchedule[$idx] = [
                'sequence_index'    => $idx + 1,
                'month_number'      => $mNum,
                'payroll_year'      => $mYr,
                'slot_key'          => $slotKey,
                'payroll_month'     => $monthNames[$mNum],
                'short_code'        => $shortMonths[$mNum],
                'display_label'     => $monthNames[$mNum] . ' ' . $mYr,
                'runs_count'        => 0,
                'staff_count'       => 0,
                'gross_amount'      => 0.0,
                'net_payable'       => 0.0,
                'eobi_employee'     => 0.0,
                'eobi_employer'     => 0.0,
                'total_eobi'        => 0.0,
                'eobi_staff_count'  => 0,
                'sessi_employee'    => 0.0,
                'sessi_employer'    => 0.0,
                'total_sessi'       => 0.0,
                'sessi_staff_count' => 0,
                'income_tax'        => 0.0,
                'tax_staff_count'   => 0,
            ];
        }

        // 5. Fetch all payroll items for finalized runs to build precise staff-level & monthly aggregates
        $staffMap = [];
        if (!empty($runIds)) {
            $inPlaceholders = implode(',', array_fill(0, count($runIds), '?'));
            $itemsSql = "
                SELECT i.*, r.payroll_month, r.month_number, r.payroll_year, r.run_date
                FROM staff_payroll_items i
                INNER JOIN staff_payroll_runs r ON r.id = i.payroll_run_id AND r.institution_id = i.institution_id
                WHERE i.institution_id = ? AND r.id IN ({$inPlaceholders})
                ORDER BY r.payroll_year ASC, r.month_number ASC, i.staff_name ASC
            ";
            $itemsStmt = $this->conn->prepare($itemsSql);
            if ($itemsStmt) {
                $bindTypes = 'i' . str_repeat('i', count($runIds));
                $bindVals = array_merge([$institutionId], $runIds);
                $itemsStmt->bind_param($bindTypes, ...$bindVals);
                $itemsStmt->execute();
                $itemsRes = $itemsStmt->get_result();

                $monthStaffSeen = [];
                while ($item = $itemsRes->fetch_assoc()) {
                    $mNum = (int)$item['month_number'];
                    $mYr  = (int)$item['payroll_year'];
                    $slotKey = sprintf("%04d_%02d", $mYr, $mNum);
                    $staffId = (int)$item['staff_id'];
                    $gross = (float)$item['total_gross'];
                    $net = (float)$item['net_salary'];
                    $basic = (float)$item['basic_salary'];
                    $eobiEmp = (float)$item['eobi_employee'];
                    $eobiEmpr = (float)$item['eobi_employer'];
                    $sessiEmp = (float)($item['sessi_amount'] ?? 0.0);
                    $sessiEmpr = (float)($item['sessi_employer'] ?? 0.0);
                    $tax = (float)($item['income_tax'] ?? 0.0);

                    // Update Monthly Schedule
                    if (isset($monthSlotMap[$slotKey])) {
                        $sIdx = $monthSlotMap[$slotKey];
                        if (!isset($monthStaffSeen[$slotKey][$staffId])) {
                            $monthStaffSeen[$slotKey][$staffId] = true;
                            $monthlySchedule[$sIdx]['staff_count']++;
                        }
                        $monthlySchedule[$sIdx]['gross_amount']   += $gross;
                        $monthlySchedule[$sIdx]['net_payable']    += $net;
                        $monthlySchedule[$sIdx]['eobi_employee']  += $eobiEmp;
                        $monthlySchedule[$sIdx]['eobi_employer']  += $eobiEmpr;
                        $monthlySchedule[$sIdx]['total_eobi']     += ($eobiEmp + $eobiEmpr);
                        if ($eobiEmp > 0 || $eobiEmpr > 0) {
                            $monthlySchedule[$sIdx]['eobi_staff_count']++;
                        }
                        $monthlySchedule[$sIdx]['sessi_employee'] += $sessiEmp;
                        $monthlySchedule[$sIdx]['sessi_employer'] += $sessiEmpr;
                        $monthlySchedule[$sIdx]['total_sessi']    += ($sessiEmp + $sessiEmpr);
                        if ($sessiEmp > 0 || $sessiEmpr > 0) {
                            $monthlySchedule[$sIdx]['sessi_staff_count']++;
                        }
                        $monthlySchedule[$sIdx]['income_tax']     += $tax;
                        if ($tax > 0) {
                            $monthlySchedule[$sIdx]['tax_staff_count']++;
                        }
                    }

                    // Update Staff-Level Aggregates
                    if (!isset($staffMap[$staffId])) {
                        $staffMap[$staffId] = [
                            'staff_id'         => $staffId,
                            'employee_code'    => $item['employee_code'] ?? '',
                            'staff_name'       => $item['staff_name'] ?? '',
                            'cnic_no'          => $item['cnic_no'] ?? '',
                            'designation'      => $item['designation'] ?? '',
                            'department'       => $item['department'] ?? '',
                            'months_count'     => 0,
                            'total_gross'      => 0.0,
                            'basic_salary'     => 0.0,
                            'total_deductions' => 0.0,
                            'net_salary'       => 0.0,
                            'eobi_employee'    => 0.0,
                            'eobi_employer'    => 0.0,
                            'total_eobi'       => 0.0,
                            'eobi_months'      => 0,
                            'sessi_employee'   => 0.0,
                            'sessi_employer'   => 0.0,
                            'total_sessi'      => 0.0,
                            'sessi_months'     => 0,
                            'income_tax'       => 0.0,
                            'tax_months'       => 0,
                            'monthly_breakdown'=> [],
                        ];
                    }

                    $staffMap[$staffId]['months_count']++;
                    $staffMap[$staffId]['total_gross']      += $gross;
                    $staffMap[$staffId]['basic_salary']     += $basic;
                    $staffMap[$staffId]['total_deductions'] += (float)$item['total_deductions'];
                    $staffMap[$staffId]['net_salary']       += $net;
                    $staffMap[$staffId]['eobi_employee']    += $eobiEmp;
                    $staffMap[$staffId]['eobi_employer']    += $eobiEmpr;
                    $staffMap[$staffId]['total_eobi']       += ($eobiEmp + $eobiEmpr);
                    if ($eobiEmp > 0 || $eobiEmpr > 0) {
                        $staffMap[$staffId]['eobi_months']++;
                    }
                    $staffMap[$staffId]['sessi_employee']   += $sessiEmp;
                    $staffMap[$staffId]['sessi_employer']   += $sessiEmpr;
                    $staffMap[$staffId]['total_sessi']      += ($sessiEmp + $sessiEmpr);
                    if ($sessiEmp > 0 || $sessiEmpr > 0) {
                        $staffMap[$staffId]['sessi_months']++;
                    }
                    $staffMap[$staffId]['income_tax']       += $tax;
                    if ($tax > 0) {
                        $staffMap[$staffId]['tax_months']++;
                    }

                    // FoxPro cross-tab matrix per staff member
                    $staffMap[$staffId]['monthly_breakdown'][$slotKey] = [
                        'gross'       => round($gross, 2),
                        'basic'       => round($basic, 2),
                        'eobi_emp'    => round($eobiEmp, 2),
                        'eobi_empr'   => round($eobiEmpr, 2),
                        'sessi_emp'   => round($sessiEmp, 2),
                        'sessi_empr'  => round($sessiEmpr, 2),
                        'income_tax'  => round($tax, 2),
                        'net'         => round($net, 2),
                    ];
                }
                $itemsStmt->close();
            }
        }

        // Count finalized runs per month slot
        foreach ($finalizedRuns as $fr) {
            $mNum = (int)$fr['month_number'];
            $mYr  = (int)$fr['payroll_year'];
            $slotKey = sprintf("%04d_%02d", $mYr, $mNum);
            if (isset($monthSlotMap[$slotKey])) {
                $monthlySchedule[$monthSlotMap[$slotKey]]['runs_count']++;
            }
        }

        // Round monthly numbers
        foreach ($monthlySchedule as $mKey => $mData) {
            $monthlySchedule[$mKey]['gross_amount']   = round($mData['gross_amount'], 2);
            $monthlySchedule[$mKey]['net_payable']    = round($mData['net_payable'], 2);
            $monthlySchedule[$mKey]['eobi_employee']  = round($mData['eobi_employee'], 2);
            $monthlySchedule[$mKey]['eobi_employer']  = round($mData['eobi_employer'], 2);
            $monthlySchedule[$mKey]['total_eobi']     = round($mData['total_eobi'], 2);
            $monthlySchedule[$mKey]['sessi_employee'] = round($mData['sessi_employee'], 2);
            $monthlySchedule[$mKey]['sessi_employer'] = round($mData['sessi_employer'], 2);
            $monthlySchedule[$mKey]['total_sessi']    = round($mData['total_sessi'], 2);
            $monthlySchedule[$mKey]['income_tax']     = round($mData['income_tax'], 2);
        }

        // 6. Calculate Grand Totals across finalized cycles
        $grandTotals = [
            'total_gross_payroll'  => 0.0,
            'total_net_payable'    => 0.0,
            'total_eobi_employee'  => 0.0,
            'total_eobi_employer'  => 0.0,
            'total_eobi'           => 0.0,
            'total_sessi_employee' => 0.0,
            'total_sessi_employer' => 0.0,
            'total_sessi'          => 0.0,
            'total_income_tax'     => 0.0,
            'total_runs_count'     => count($finalizedRuns),
            'unique_staff_count'   => count($staffMap),
            'eobi_staff_count'     => 0,
            'sessi_staff_count'    => 0,
            'tax_staff_count'      => 0,
        ];

        foreach ($staffMap as $sKey => $sVal) {
            $staffMap[$sKey]['total_gross']      = round($sVal['total_gross'], 2);
            $staffMap[$sKey]['basic_salary']     = round($sVal['basic_salary'], 2);
            $staffMap[$sKey]['total_deductions'] = round($sVal['total_deductions'], 2);
            $staffMap[$sKey]['net_salary']       = round($sVal['net_salary'], 2);
            $staffMap[$sKey]['eobi_employee']    = round($sVal['eobi_employee'], 2);
            $staffMap[$sKey]['eobi_employer']    = round($sVal['eobi_employer'], 2);
            $staffMap[$sKey]['total_eobi']       = round($sVal['total_eobi'], 2);
            $staffMap[$sKey]['sessi_employee']   = round($sVal['sessi_employee'], 2);
            $staffMap[$sKey]['sessi_employer']   = round($sVal['sessi_employer'], 2);
            $staffMap[$sKey]['total_sessi']      = round($sVal['total_sessi'], 2);
            $staffMap[$sKey]['income_tax']       = round($sVal['income_tax'], 2);

            $grandTotals['total_gross_payroll']  += $sVal['total_gross'];
            $grandTotals['total_net_payable']    += $sVal['net_salary'];
            $grandTotals['total_eobi_employee']  += $sVal['eobi_employee'];
            $grandTotals['total_eobi_employer']  += $sVal['eobi_employer'];
            $grandTotals['total_eobi']           += $sVal['total_eobi'];
            $grandTotals['total_sessi_employee'] += $sVal['sessi_employee'];
            $grandTotals['total_sessi_employer'] += $sVal['sessi_employer'];
            $grandTotals['total_sessi']          += $sVal['total_sessi'];
            $grandTotals['total_income_tax']     += $sVal['income_tax'];

            if ($sVal['total_eobi'] > 0) {
                $grandTotals['eobi_staff_count']++;
            }
            if ($sVal['total_sessi'] > 0) {
                $grandTotals['sessi_staff_count']++;
            }
            if ($sVal['income_tax'] > 0) {
                $grandTotals['tax_staff_count']++;
            }
        }

        $grandTotals['total_gross_payroll']  = round($grandTotals['total_gross_payroll'], 2);
        $grandTotals['total_net_payable']    = round($grandTotals['total_net_payable'], 2);
        $grandTotals['total_eobi_employee']  = round($grandTotals['total_eobi_employee'], 2);
        $grandTotals['total_eobi_employer']  = round($grandTotals['total_eobi_employer'], 2);
        $grandTotals['total_eobi']           = round($grandTotals['total_eobi'], 2);
        $grandTotals['total_sessi_employee'] = round($grandTotals['total_sessi_employee'], 2);
        $grandTotals['total_sessi_employer'] = round($grandTotals['total_sessi_employer'], 2);
        $grandTotals['total_sessi']          = round($grandTotals['total_sessi'], 2);
        $grandTotals['total_income_tax']     = round($grandTotals['total_income_tax'], 2);

        // Filter staff schedules for dedicated statutory lists
        $staffEobiSchedule = [];
        $staffSessiSchedule = [];
        $staffTaxSchedule = [];
        foreach ($staffMap as $s) {
            if ($s['total_eobi'] > 0) {
                $staffEobiSchedule[] = $s;
            }
            if ($s['total_sessi'] > 0) {
                $staffSessiSchedule[] = $s;
            }
            if ($s['income_tax'] > 0 || $s['total_gross'] > 0) {
                $staffTaxSchedule[] = $s;
            }
        }

        // Sort staff schedules alphabetically
        $sortFn = function ($a, $b) {
            return strcasecmp($a['staff_name'], $b['staff_name']);
        };
        usort($staffEobiSchedule, $sortFn);
        usort($staffSessiSchedule, $sortFn);
        usort($staffTaxSchedule, $sortFn);
        $allStaffSummaries = array_values($staffMap);
        usort($allStaffSummaries, $sortFn);

        return [
            'years'                => $years,
            'selected_year'        => $startYear,
            'fiscal_end_year'      => $endYear,
            'period_type'          => $periodType,
            'period_label'         => $periodLabel,
            'draft_warnings'       => $draftWarnings,
            'finalized_runs_count' => count($finalizedRuns),
            'kpis'                 => $grandTotals,
            'summary'              => $grandTotals,
            'monthly_schedule'     => array_values($monthlySchedule),
            'staff_matrix'         => array_values($monthlySchedule),
            'staff_eobi_schedule'  => $staffEobiSchedule,
            'staff_sessi_schedule' => $staffSessiSchedule,
            'staff_tax_schedule'   => $staffTaxSchedule,
            'all_staff_summaries'  => $allStaffSummaries,
        ];
    }

    /**
     * Get Individual Staff Annual Tax Withholding Certificate Data
     * Parity: FoxPro annual withholding tax certificate under Section 149 of Income Tax Ordinance, 2001.
     * Strictly includes finalized/disbursed items only.
     *
     * @param int $institutionId Tenant institution ID
     * @param int $arg2 Year or Staff ID (auto-detected)
     * @param int $arg3 Staff ID or Year (auto-detected)
     * @param string $periodType 'calendar' or 'fiscal'
     * @return array
     */
    public function getStaffAnnualTaxCertificate(int $institutionId, int $arg2, int $arg3, string $periodType = 'calendar'): array {
        if ($arg2 >= 1970 && $arg2 <= 2100 && ($arg3 < 1970 || $arg3 > 2100)) {
            $year = $arg2;
            $staffId = $arg3;
        } elseif ($arg3 >= 1970 && $arg3 <= 2100 && ($arg2 < 1970 || $arg2 > 2100)) {
            $staffId = $arg2;
            $year = $arg3;
        } else {
            // Check if $arg2 exists as a user in this institution
            $uCheck = $this->conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ?");
            $isArg2User = false;
            if ($uCheck) {
                $uCheck->bind_param("ii", $arg2, $institutionId);
                $uCheck->execute();
                $isArg2User = $uCheck->get_result()->num_rows > 0;
                $uCheck->close();
            }
            if ($isArg2User) {
                $staffId = $arg2;
                $year = $arg3;
            } else {
                $year = $arg2;
                $staffId = $arg3;
            }
        }

        $isFiscal = ($periodType === 'fiscal');
        $endYear = $isFiscal ? ($year + 1) : $year;

        // 1. Fetch Institution Metadata
        $instStmt = $this->conn->prepare("
            SELECT id, institution_name, institution_code, email, phone, address, city, state, country, postal_code, principal_name
            FROM institutions
            WHERE id = ?
        ");
        $instData = [];
        if ($instStmt) {
            $instStmt->bind_param("i", $institutionId);
            $instStmt->execute();
            $instRes = $instStmt->get_result();
            $instData = $instRes->fetch_assoc() ?: [];
            $instStmt->close();
        }

        // 2. Fetch Staff Profile
        $staffStmt = $this->conn->prepare("
            SELECT u.id, u.name, u.email, u.phone, u.role, u.designation, u.cnic, u.joining_date,
                   d.name as department_name, s.employee_code, s.disbursement_mode, s.bank_account_no
            FROM users u
            LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = u.institution_id
            LEFT JOIN staff_salary_structures s ON s.staff_id = u.id AND s.institution_id = u.institution_id
            WHERE u.id = ? AND u.institution_id = ?
        ");
        $staffProfile = [];
        if ($staffStmt) {
            $staffStmt->bind_param("ii", $staffId, $institutionId);
            $staffStmt->execute();
            $staffProfile = $staffStmt->get_result()->fetch_assoc() ?: [];
            $staffStmt->close();
        }

        // 3. Fetch Finalized/Disbursed Payroll Items for this staff member in target period
        if ($isFiscal) {
            $itemsSql = "
                SELECT i.*, r.payroll_month, r.month_number, r.payroll_year, r.run_date, r.status as run_status
                FROM staff_payroll_items i
                INNER JOIN staff_payroll_runs r ON r.id = i.payroll_run_id AND r.institution_id = i.institution_id
                WHERE i.institution_id = ? AND ((r.payroll_year = ? AND r.month_number >= 7) OR (r.payroll_year = ? AND r.month_number <= 6)) AND i.staff_id = ? AND r.status IN ('finalized', 'disbursed')
                ORDER BY (CASE WHEN r.month_number >= 7 THEN r.month_number - 7 ELSE r.month_number + 5 END) ASC, r.id ASC
            ";
            $itemsStmt = $this->conn->prepare($itemsSql);
            $items = [];
            if ($itemsStmt) {
                $itemsStmt->bind_param("iiii", $institutionId, $year, $endYear, $staffId);
                $itemsStmt->execute();
                $items = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $itemsStmt->close();
            }
        } else {
            $itemsSql = "
                SELECT i.*, r.payroll_month, r.month_number, r.payroll_year, r.run_date, r.status as run_status
                FROM staff_payroll_items i
                INNER JOIN staff_payroll_runs r ON r.id = i.payroll_run_id AND r.institution_id = i.institution_id
                WHERE i.institution_id = ? AND r.payroll_year = ? AND i.staff_id = ? AND r.status IN ('finalized', 'disbursed')
                ORDER BY r.month_number ASC, r.id ASC
            ";
            $itemsStmt = $this->conn->prepare($itemsSql);
            $items = [];
            if ($itemsStmt) {
                $itemsStmt->bind_param("iii", $institutionId, $year, $staffId);
                $itemsStmt->execute();
                $items = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $itemsStmt->close();
            }
        }

        // If staff profile wasn't in users, populate from first item if available
        if (empty($staffProfile['name']) && !empty($items)) {
            $first = $items[0];
            $staffProfile = [
                'id'              => $staffId,
                'name'            => $first['staff_name'],
                'employee_code'   => $first['employee_code'],
                'cnic'            => $first['cnic_no'],
                'designation'     => $first['designation'],
                'department_name' => $first['department'],
                'phone'           => '',
                'email'           => '',
                'joining_date'    => '',
            ];
        }

        // 4. Calculate Aggregates
        $totGross = 0.0;
        $totBasic = 0.0;
        $totHouse = 0.0;
        $totMedical = 0.0;
        $totConveyance = 0.0;
        $totOtherAllowances = 0.0;
        $totTax = 0.0;
        $totEobi = 0.0;
        $totSessi = 0.0;
        $totDeductions = 0.0;
        $totNet = 0.0;

        $monthlyRows = [];
        foreach ($items as $it) {
            $gross = (float)$it['total_gross'];
            $basic = (float)$it['basic_salary'];
            $house = (float)($it['house_rent'] ?? 0.0);
            $med = (float)($it['medical_allowance'] ?? 0.0);
            $conv = (float)($it['conveyance_allowance'] ?? 0.0);
            $otherAllow = max(0.0, $gross - ($basic + $house + $med + $conv));
            $tax = (float)($it['income_tax'] ?? 0.0);
            $eobi = (float)($it['eobi_employee'] ?? 0.0);
            $sessi = (float)($it['sessi_amount'] ?? 0.0);
            $ded = (float)$it['total_deductions'];
            $net = (float)$it['net_salary'];

            $totGross += $gross;
            $totBasic += $basic;
            $totHouse += $house;
            $totMedical += $med;
            $totConveyance += $conv;
            $totOtherAllowances += $otherAllow;
            $totTax += $tax;
            $totEobi += $eobi;
            $totSessi += $sessi;
            $totDeductions += $ded;
            $totNet += $net;

            $monthlyRows[] = [
                'month_number'     => (int)$it['month_number'],
                'payroll_month'    => $it['payroll_month'],
                'payroll_year'     => (int)$it['payroll_year'],
                'run_date'         => $it['run_date'],
                'gross_salary'     => round($gross, 2),
                'basic_salary'     => round($basic, 2),
                'house_rent'       => round($house, 2),
                'medical'          => round($med, 2),
                'conveyance'       => round($conv, 2),
                'other_allowances' => round($otherAllow, 2),
                'total_allowances' => round($gross - $basic, 2),
                'income_tax'       => round($tax, 2),
                'eobi_deduction'   => round($eobi, 2),
                'sessi_deduction'  => round($sessi, 2),
                'eobi_employer'    => (float)$it['eobi_employer'],
                'sessi_employer'   => (float)$it['sessi_employer'],
                'total_deductions' => round($ded, 2),
                'net_salary'       => round($net, 2),
                'status'           => $it['run_status'],
            ];
        }

        $totAllowances = max(0.0, $totGross - $totBasic);
        $certSuffix = $isFiscal ? sprintf("FY%d-%d", $year, $endYear) : (string)$year;
        $certificateNo = sprintf("CERT-TAX-%s-%d-%d", $certSuffix, $institutionId, $staffId);

        return [
            'institution'        => $instData,
            'staff'              => $staffProfile,
            'tax_year'           => $year,
            'fiscal_end_year'    => $endYear,
            'period_type'        => $periodType,
            'period_label'       => $isFiscal ? sprintf("%d-%d (Tax Year %d)", $year, $endYear, $endYear) : (string)$year,
            'certificate_number' => $certificateNo,
            'issue_date'         => date('Y-m-d'),
            'law_reference'      => 'Section 149 of the Income Tax Ordinance, 2001',
            'months_count'       => count($items),
            'totals'             => [
                'total_gross'            => round($totGross, 2),
                'total_basic'            => round($totBasic, 2),
                'total_house_rent'       => round($totHouse, 2),
                'total_medical'          => round($totMedical, 2),
                'total_conveyance'       => round($totConveyance, 2),
                'total_other_allowances' => round($totOtherAllowances, 2),
                'total_allowances'       => round($totAllowances, 2),
                'total_taxable_income'   => round($totGross, 2),
                'total_income_tax'       => round($totTax, 2),
                'total_eobi'             => round($totEobi, 2),
                'total_sessi'            => round($totSessi, 2),
                'total_deductions'       => round($totDeductions, 2),
                'total_net_salary'       => round($totNet, 2),
            ],
            'monthly_schedule'   => $monthlyRows,
            'has_records'        => !empty($items),
        ];
    }

    /**
     * Get Individual Staff Annual EOBI Contribution Certificate Data
     */
    public function getStaffAnnualEobiCertificate(int $institutionId, int $arg2, int $arg3, string $periodType = 'calendar'): array {
        $taxCert = $this->getStaffAnnualTaxCertificate($institutionId, $arg2, $arg3, $periodType);
        $taxCert['law_reference'] = 'Employees Old-Age Benefits Act, 1976 (EOBI)';
        $staffId = $taxCert['staff']['id'] ?? ($arg2 > 1900 ? $arg3 : $arg2);
        $year = $taxCert['tax_year'] ?? ($arg2 > 1900 ? $arg2 : $arg3);
        $certSuffix = ($periodType === 'fiscal') ? sprintf("FY%d-%d", $year, $taxCert['fiscal_end_year'] ?? ($year + 1)) : (string)$year;
        $taxCert['certificate_number'] = sprintf("CERT-EOBI-%s-%d-%d", $certSuffix, $institutionId, $staffId);
        return $taxCert;
    }

    /**
     * Get Individual Staff Annual SESSI Contribution Certificate Data
     */
    public function getStaffAnnualSessiCertificate(int $institutionId, int $arg2, int $arg3, string $periodType = 'calendar'): array {
        $taxCert = $this->getStaffAnnualTaxCertificate($institutionId, $arg2, $arg3, $periodType);
        $taxCert['law_reference'] = 'Sindh Employees Social Security Act, 2016 (SESSI)';
        $staffId = $taxCert['staff']['id'] ?? ($arg2 > 1900 ? $arg3 : $arg2);
        $year = $taxCert['tax_year'] ?? ($arg2 > 1900 ? $arg2 : $arg3);
        $certSuffix = ($periodType === 'fiscal') ? sprintf("FY%d-%d", $year, $taxCert['fiscal_end_year'] ?? ($year + 1)) : (string)$year;
        $taxCert['certificate_number'] = sprintf("CERT-SESSI-%s-%d-%d", $certSuffix, $institutionId, $staffId);
        return $taxCert;
    }

    /**
     * Export Annual Statutory Report to CSV (Formula-Injection Protected)
     *
     * @param int $institutionId Tenant institution ID
     * @param int|null $year Optional year filter
     * @param string $type Report sub-type: 'all', 'eobi', 'sessi', 'tax'
     * @param string $institutionName Institution name for header
     * @param string $periodType 'calendar' or 'fiscal'
     */
    public function exportAnnualStatutoryCsv(int $institutionId, ?int $year = null, string $type = 'all', string $institutionName = '', string $periodType = 'calendar'): void {
        $report = $this->getAnnualStatutoryReport($institutionId, $year, $periodType);
        $selectedYear = $report['selected_year'];
        $kpis = $report['kpis'];
        $monthly = $report['monthly_schedule'];
        $draftWarnings = $report['draft_warnings'];

        if (!$this->recordAudit(
            $institutionId,
            'PAYROLL_STATUTORY_REPORT_EXPORTED',
            'payroll_statutory_report',
            $selectedYear,
            'Annual payroll statutory report exported.',
            [],
            ['year' => $selectedYear, 'report_type' => $type, 'period_type' => $periodType]
        )) {
            throw new RuntimeException('Statutory report export was blocked because audit evidence was unavailable.');
        }

        $filename = 'annual_statutory_' . $type . '_' . $selectedYear . '_' . date('Ymd_His') . '.csv';

        if (ob_get_length()) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $out = fopen('php://output', 'w');
        if ($out) {
            // UTF-8 BOM
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            $csvSanitize = function ($value) {
                $str = (string)($value ?? '');
                if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                    return "'" . $str;
                }
                return $str;
            };

            // Header
            fputcsv($out, array_map($csvSanitize, [
                'ScholarAIMS Annual Statutory Returns & Compliance Summary',
                $institutionName ?: ('Institution #' . $institutionId),
                'Calendar / Tax Year: ' . $selectedYear,
                'Generated: ' . date('Y-m-d H:i:s')
            ]));

            if (!empty($draftWarnings)) {
                fputcsv($out, array_map($csvSanitize, [
                    'WARNING: ' . count($draftWarnings) . ' draft payroll cycle(s) exist in ' . $selectedYear . ' and are EXCLUDED from these statutory figures.'
                ]));
            }
            fputcsv($out, []); // Blank line

            // Section 1: KPI Summary
            fputcsv($out, array_map($csvSanitize, ['--- ANNUAL STATUTORY KPI SUMMARY (' . $selectedYear . ') ---']));
            fputcsv($out, array_map($csvSanitize, ['Metric', 'Amount (PKR)']));
            fputcsv($out, array_map($csvSanitize, ['Total Finalized Gross Payroll', number_format($kpis['total_gross_payroll'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Finalized Net Disbursed', number_format($kpis['total_net_payable'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['EOBI Employee Share', number_format($kpis['total_eobi_employee'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['EOBI Employer Share', number_format($kpis['total_eobi_employer'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total EOBI Remittance', number_format($kpis['total_eobi'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['SESSI Employee Share', number_format($kpis['total_sessi_employee'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['SESSI Employer Share', number_format($kpis['total_sessi_employer'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total SESSI Remittance', number_format($kpis['total_sessi'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Income Tax Withheld', number_format($kpis['total_income_tax'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Finalized Payroll Cycles', (string)$kpis['total_runs_count']]));
            fputcsv($out, array_map($csvSanitize, ['Total Staff Covered', (string)$kpis['unique_staff_count']]));
            fputcsv($out, []); // Blank line

            // Section 2: 12-Month Progression Matrix
            fputcsv($out, array_map($csvSanitize, ['--- MONTHLY STATUTORY PROGRESSION (' . $selectedYear . ') ---']));
            fputcsv($out, array_map($csvSanitize, [
                'Month', 'Cycles', 'Staff', 'Gross Payroll', 'Net Disbursed',
                'EOBI Emp', 'EOBI Empr', 'EOBI Total',
                'SESSI Emp', 'SESSI Empr', 'SESSI Total',
                'Income Tax'
            ]));
            foreach ($monthly as $m) {
                fputcsv($out, array_map($csvSanitize, [
                    $m['payroll_month'],
                    (string)$m['runs_count'],
                    (string)$m['staff_count'],
                    number_format($m['gross_amount'], 2, '.', ''),
                    number_format($m['net_payable'], 2, '.', ''),
                    number_format($m['eobi_employee'], 2, '.', ''),
                    number_format($m['eobi_employer'], 2, '.', ''),
                    number_format($m['total_eobi'], 2, '.', ''),
                    number_format($m['sessi_employee'], 2, '.', ''),
                    number_format($m['sessi_employer'], 2, '.', ''),
                    number_format($m['total_sessi'], 2, '.', ''),
                    number_format($m['income_tax'], 2, '.', ''),
                ]));
            }
            fputcsv($out, []); // Blank line

            // Section 3: Staff-Wise Schedules
            if ($type === 'all' || $type === 'eobi') {
                fputcsv($out, array_map($csvSanitize, ['--- STAFF-WISE ANNUAL EOBI CONTRIBUTION RETURN (' . $selectedYear . ') ---']));
                fputcsv($out, array_map($csvSanitize, [
                    'Code', 'Staff Name', 'CNIC No', 'Designation', 'Department',
                    'Months', 'EOBI Employee', 'EOBI Employer', 'Total EOBI'
                ]));
                foreach ($report['staff_eobi_schedule'] as $s) {
                    fputcsv($out, array_map($csvSanitize, [
                        $s['employee_code'],
                        $s['staff_name'],
                        $s['cnic_no'],
                        $s['designation'],
                        $s['department'],
                        (string)$s['eobi_months'],
                        number_format($s['eobi_employee'], 2, '.', ''),
                        number_format($s['eobi_employer'], 2, '.', ''),
                        number_format($s['total_eobi'], 2, '.', ''),
                    ]));
                }
                fputcsv($out, []);
            }

            if ($type === 'all' || $type === 'sessi') {
                fputcsv($out, array_map($csvSanitize, ['--- STAFF-WISE ANNUAL SESSI CONTRIBUTION RETURN (' . $selectedYear . ') ---']));
                fputcsv($out, array_map($csvSanitize, [
                    'Code', 'Staff Name', 'CNIC No', 'Designation', 'Department',
                    'Months', 'SESSI Employee', 'SESSI Employer', 'Total SESSI'
                ]));
                foreach ($report['staff_sessi_schedule'] as $s) {
                    fputcsv($out, array_map($csvSanitize, [
                        $s['employee_code'],
                        $s['staff_name'],
                        $s['cnic_no'],
                        $s['designation'],
                        $s['department'],
                        (string)$s['sessi_months'],
                        number_format($s['sessi_employee'], 2, '.', ''),
                        number_format($s['sessi_employer'], 2, '.', ''),
                        number_format($s['total_sessi'], 2, '.', ''),
                    ]));
                }
                fputcsv($out, []);
            }

            if ($type === 'all' || $type === 'tax') {
                fputcsv($out, array_map($csvSanitize, ['--- STAFF-WISE ANNUAL INCOME TAX WITHHOLDING SCHEDULE (' . $selectedYear . ') ---']));
                fputcsv($out, array_map($csvSanitize, [
                    'Code', 'Staff Name', 'CNIC No', 'Designation', 'Department',
                    'Months Taxed', 'Total Gross', 'Net Disbursed', 'Tax Withheld'
                ]));
                foreach ($report['staff_tax_schedule'] as $s) {
                    fputcsv($out, array_map($csvSanitize, [
                        $s['employee_code'],
                        $s['staff_name'],
                        $s['cnic_no'],
                        $s['designation'],
                        $s['department'],
                        (string)$s['tax_months'],
                        number_format($s['total_gross'], 2, '.', ''),
                        number_format($s['net_salary'], 2, '.', ''),
                        number_format($s['income_tax'], 2, '.', ''),
                    ]));
                }
                fputcsv($out, []);
            }

            fclose($out);
        }
        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }

    /**
     * Export Staff Annual Tax Withholding Certificate to CSV (Formula-Injection Protected)
     *
     * @param int $institutionId Tenant institution ID
     * @param int $year Tax year
     * @param int $staffId Staff user ID
     * @param string $institutionName Institution name
     */
    public function exportStaffTaxCertificateCsv(int $institutionId, int $year, int $staffId, string $institutionName = ''): void {
        $cert = $this->getStaffAnnualTaxCertificate($institutionId, $year, $staffId);
        $staff = $cert['staff'];
        $totals = $cert['totals'];
        $monthly = $cert['monthly_schedule'];

        if (!$this->recordAudit(
            $institutionId,
            'STAFF_TAX_CERTIFICATE_EXPORTED',
            'staff_tax_certificate',
            $staffId,
            'Staff tax certificate exported.',
            [],
            ['staff_id' => $staffId, 'year' => $year, 'month_count' => count($monthly)]
        )) {
            throw new RuntimeException('Tax certificate export was blocked because audit evidence was unavailable.');
        }

        $cleanStaffName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $staff['name'] ?? 'staff');
        $filename = 'tax_certificate_' . $year . '_' . $cleanStaffName . '_' . date('Ymd_His') . '.csv';

        if (ob_get_length()) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $out = fopen('php://output', 'w');
        if ($out) {
            // UTF-8 BOM
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            $csvSanitize = function ($value) {
                $str = (string)($value ?? '');
                if (preg_match('/^[=\+\-\@\t\r]/', $str)) {
                    return "'" . $str;
                }
                return $str;
            };

            // Certificate Header
            fputcsv($out, array_map($csvSanitize, [
                'CERTIFICATE OF COLLECTION / DEDUCTION OF INCOME TAX',
                'Under Section 149 of the Income Tax Ordinance, 2001'
            ]));
            fputcsv($out, array_map($csvSanitize, [
                'Employer / Institution:',
                $institutionName ?: ($cert['institution']['institution_name'] ?? ('Institution #' . $institutionId))
            ]));
            fputcsv($out, array_map($csvSanitize, ['Certificate No:', $cert['certificate_number']]));
            fputcsv($out, array_map($csvSanitize, ['Tax Year:', (string)$year]));
            fputcsv($out, array_map($csvSanitize, ['Date of Issue:', $cert['issue_date']]));
            fputcsv($out, []); // Blank line

            // Employee Particulars
            fputcsv($out, array_map($csvSanitize, ['--- EMPLOYEE PARTICULARS ---']));
            fputcsv($out, array_map($csvSanitize, ['Name of Employee:', $staff['name'] ?? '']));
            fputcsv($out, array_map($csvSanitize, ['Employee Code:', $staff['employee_code'] ?? '']));
            fputcsv($out, array_map($csvSanitize, ['CNIC No:', $staff['cnic'] ?? '']));
            fputcsv($out, array_map($csvSanitize, ['Designation:', $staff['designation'] ?? '']));
            fputcsv($out, array_map($csvSanitize, ['Department:', $staff['department_name'] ?? '']));
            fputcsv($out, []); // Blank line

            // Annual Totals
            fputcsv($out, array_map($csvSanitize, ['--- ANNUAL EARNINGS & TAX DEDUCTION SUMMARY ---']));
            fputcsv($out, array_map($csvSanitize, ['Description', 'Amount (PKR)']));
            fputcsv($out, array_map($csvSanitize, ['Total Gross Emoluments / Salary', number_format($totals['total_gross'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Basic Salary', number_format($totals['total_basic'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Allowances', number_format($totals['total_allowances'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Taxable Income', number_format($totals['total_taxable_income'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Income Tax Deducted & Remitted', number_format($totals['total_income_tax'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Statutory Deductions (EOBI / SESSI)', number_format($totals['total_eobi'] + $totals['total_sessi'], 2, '.', '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Net Salary Disbursed', number_format($totals['total_net_salary'], 2, '.', '')]));
            fputcsv($out, []); // Blank line

            // Monthly Breakdown
            fputcsv($out, array_map($csvSanitize, ['--- MONTH-WISE DEDUCTION SCHEDULE ---']));
            fputcsv($out, array_map($csvSanitize, [
                'Month', 'Run Date', 'Gross Salary', 'Basic Salary', 'Allowances',
                'Total Deductions', 'Income Tax Withheld', 'Net Disbursed'
            ]));
            foreach ($monthly as $row) {
                fputcsv($out, array_map($csvSanitize, [
                    $row['payroll_month'],
                    $row['run_date'],
                    number_format($row['gross_salary'], 2, '.', ''),
                    number_format($row['basic_salary'], 2, '.', ''),
                    number_format($row['total_allowances'], 2, '.', ''),
                    number_format($row['total_deductions'], 2, '.', ''),
                    number_format($row['income_tax'], 2, '.', ''),
                    number_format($row['net_salary'], 2, '.', ''),
                ]));
            }
            fputcsv($out, []); // Blank line

            // Sign-off
            fputcsv($out, array_map($csvSanitize, [
                'Certified that the income tax indicated above has been deducted at source under Section 149 of the Income Tax Ordinance, 2001 and deposited to the government treasury.'
            ]));
            fputcsv($out, array_map($csvSanitize, ['Authorized Signatory / Accounts Officer', 'Principal / Head of Institution']));

            fclose($out);
        }
        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }

// ==========================================
    // 1. BANK LETTERS REGISTER
    // ==========================================

    public function getBankLetters(int $institutionId, ?int $year = null, ?int $month = null): array {
        $sql = "SELECT b.*, r.payroll_month, r.payroll_year, r.month_number, r.status as run_status
                FROM payroll_bank_letters b
                LEFT JOIN staff_payroll_runs r ON r.id = b.payroll_run_id AND r.institution_id = b.institution_id
                WHERE b.institution_id = ?";
        $params = [$institutionId];
        $types = "i";
        if ($year !== null && $year > 0) {
            $sql .= " AND (r.payroll_year = ? OR YEAR(b.letter_date) = ?)";
            $params[] = $year;
            $params[] = $year;
            $types .= "ii";
        }
        if ($month !== null && $month >= 1 && $month <= 12) {
            $sql .= " AND (r.month_number = ? OR MONTH(b.letter_date) = ?)";
            $params[] = $month;
            $params[] = $month;
            $types .= "ii";
        }
        $sql .= " ORDER BY b.letter_date DESC, b.id DESC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res;
    }

    public function generateBankLetter(int $institutionId, array $data, int $userId): array {
        $letterNo = trim($data['letter_no'] ?? '');
        $letterDate = !empty($data['letter_date']) ? $data['letter_date'] : date('Y-m-d');
        $runId = !empty($data['payroll_run_id']) ? (int)$data['payroll_run_id'] : null;
        $bankName = trim($data['bank_name'] ?? '');
        $branchName = trim($data['branch_name'] ?? '');
        $accountNo = trim($data['account_no'] ?? '');
        $chequeNo = trim($data['cheque_no'] ?? '');
        $chequeDate = !empty($data['cheque_date']) ? $data['cheque_date'] : null;
        $sig1 = trim($data['signatory_1'] ?? ($data['signatory_title'] ?? 'Principal / Authorized Signatory'));
        $sig2 = trim($data['signatory_2'] ?? 'Accounts Officer / Bursar');
        $sigTitle = $sig1;
        $scope = in_array($data['scope'] ?? '', ['all', 'special', 'regular'], true) ? $data['scope'] : 'all';
        $status = 'issued';
        $notes = trim($data['notes'] ?? '');

        if (!$runId) {
            throw new InvalidArgumentException('Select a payroll run for the bank letter.');
        }
        $runRowStmt = $this->conn->prepare("SELECT payroll_month, payroll_year FROM staff_payroll_runs WHERE id = ? AND institution_id = ?");
        $runRowStmt->bind_param("ii", $runId, $institutionId);
        $runRowStmt->execute();
        $rRow = $runRowStmt->get_result()->fetch_assoc();
        $runRowStmt->close();
        if (!$rRow) {
            throw new InvalidArgumentException('Select a payroll run from this institution.');
        }
        $pMonth = $rRow['payroll_month'];
        $pYear = (int)$rRow['payroll_year'];

        $calcStmt = $this->conn->prepare("
            SELECT COUNT(*) as staff_cnt, COALESCE(SUM(net_salary), 0) as total_net
            FROM staff_payroll_items
            WHERE institution_id = ? AND payroll_run_id = ? AND (disbursement_mode = 'bank' OR bank_account_no != '')
        ");
        $calcStmt->bind_param("ii", $institutionId, $runId);
        $calcStmt->execute();
        $calc = $calcStmt->get_result()->fetch_assoc();
        $calcStmt->close();
        $staffCount = (int)($calc['staff_cnt'] ?? 0);
        $totalAmount = (float)($calc['total_net'] ?? 0.0);

        if (empty($letterNo)) {
            $seqStmt = $this->conn->prepare("SELECT COUNT(*) as cnt FROM payroll_bank_letters WHERE institution_id = ?");
            $seqStmt->bind_param("i", $institutionId);
            $seqStmt->execute();
            $seq = (int)($seqStmt->get_result()->fetch_assoc()['cnt'] ?? 0) + 1;
            $seqStmt->close();
            $letterNo = sprintf("BL-%s-%04d", date('Ym'), $seq);
        }

        $this->conn->begin_transaction();
        try {
            $insStmt = $this->conn->prepare("
                INSERT INTO payroll_bank_letters
                (institution_id, letter_no, payroll_run_id, payroll_month, payroll_year, bank_name, branch_name, account_no, cheque_no, cheque_date, letter_date, staff_count, total_amount, scope, signatory_title, signatory_1, signatory_2, status, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$insStmt) throw new RuntimeException('Unable to prepare bank letter creation.');
            $insStmt->bind_param("isissssssssidssssssi", $institutionId, $letterNo, $runId, $pMonth, $pYear, $bankName, $branchName, $accountNo, $chequeNo, $chequeDate, $letterDate, $staffCount, $totalAmount, $scope, $sigTitle, $sig1, $sig2, $status, $notes, $userId);
            if (!$insStmt->execute()) {
                $error = $insStmt->error;
                $insStmt->close();
                throw new RuntimeException('Bank letter could not be created: ' . $error);
            }
            $newId = (int)$this->conn->insert_id;
            $insStmt->close();
            if (!$this->recordAudit(
                $institutionId,
                'PAYROLL_BANK_LETTER_CREATED',
                'payroll_bank_letter',
                $newId,
                'Payroll bank letter created.',
                [],
                [
                    'letter_no' => $letterNo,
                    'payroll_run_id' => $runId,
                    'period' => trim($pMonth . ' ' . $pYear),
                    'scope' => $scope,
                    'staff_count' => $staffCount,
                    'bank_account_configured' => $accountNo !== '',
                ],
                $userId
            )) {
                throw new RuntimeException('Bank letter was not created because audit evidence was unavailable.');
            }
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }

        return [
            'success'      => true,
            'letter_id'    => $newId,
            'letter_no'    => $letterNo,
            'total_amount' => $totalAmount,
            'staff_count'  => $staffCount
        ];
    }

    public function getBankLetterPrintData(int $institutionId, int $letterId): array {
        $stmt = $this->conn->prepare("
            SELECT b.*, r.payroll_month, r.payroll_year, r.run_date, r.status as run_status
            FROM payroll_bank_letters b
            LEFT JOIN staff_payroll_runs r ON r.id = b.payroll_run_id AND r.institution_id = b.institution_id
            WHERE b.id = ? AND b.institution_id = ?
        ");
        $stmt->bind_param("ii", $letterId, $institutionId);
        $stmt->execute();
        $letter = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$letter) {
            throw new InvalidArgumentException("Bank advice letter not found.");
        }

        // Fetch institution details
        $instStmt = $this->conn->prepare("SELECT id, institution_name, institution_code, email, phone, address, city, state, postal_code, principal_name FROM institutions WHERE id = ?");
        $instStmt->bind_param("i", $institutionId);
        $instStmt->execute();
        $inst = $instStmt->get_result()->fetch_assoc() ?: [];
        $instStmt->close();

        // Fetch staff items attached to this bank letter / payroll run
        $staffItems = [];
        if (!empty($letter['payroll_run_id'])) {
            $itemStmt = $this->conn->prepare("
                SELECT id, staff_id, employee_code, staff_name, cnic_no, designation, department,
                       disbursement_mode, bank_account_no, net_salary
                FROM staff_payroll_items
                WHERE institution_id = ? AND payroll_run_id = ? AND (disbursement_mode = 'bank' OR bank_account_no != '')
                ORDER BY staff_name ASC
            ");
            $itemStmt->bind_param("ii", $institutionId, $letter['payroll_run_id']);
            $itemStmt->execute();
            $staffItems = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $itemStmt->close();
        }

        return [
            'letter'      => $letter,
            'institution' => $inst,
            'staff_items' => $staffItems,
            'items'       => $staffItems,
        ];
    }

    public function deleteBankLetter(int $institutionId, int $letterId): bool {
        $this->conn->begin_transaction();
        try {
            $lookup = $this->conn->prepare('SELECT letter_no, payroll_run_id FROM payroll_bank_letters WHERE id = ? AND institution_id = ? FOR UPDATE');
            if (!$lookup) throw new RuntimeException('Unable to prepare bank letter lookup.');
            $lookup->bind_param('ii', $letterId, $institutionId);
            $lookup->execute();
            $letter = $lookup->get_result()->fetch_assoc();
            $lookup->close();
            if (!$letter) {
                $this->conn->rollback();
                return false;
            }
            $stmt = $this->conn->prepare("DELETE FROM payroll_bank_letters WHERE id = ? AND institution_id = ?");
            if (!$stmt) throw new RuntimeException('Unable to prepare bank letter deletion.');
            $stmt->bind_param("ii", $letterId, $institutionId);
            $res = $stmt->execute();
            $aff = $stmt->affected_rows;
            $stmt->close();
            if (!$res || $aff < 1 || !$this->recordAudit(
                $institutionId,
                'PAYROLL_BANK_LETTER_DELETED',
                'payroll_bank_letter',
                $letterId,
                'Payroll bank letter deleted.',
                [],
                ['letter_no' => $letter['letter_no'], 'payroll_run_id' => $letter['payroll_run_id']]
            )) {
                throw new RuntimeException('Bank letter deletion could not be audited.');
            }
            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            return false;
        }
    }

    public function exportBankLetterCsv(int $institutionId, int $letterId, string $institutionName = ''): void {
        $data = $this->getBankLetterPrintData($institutionId, $letterId);
        $letter = $data['letter'];
        $staff = $data['staff_items'];

        if (!$this->recordAudit(
            $institutionId,
            'PAYROLL_BANK_LETTER_EXPORTED',
            'payroll_bank_letter',
            $letterId,
            'Payroll bank letter exported.',
            [],
            ['letter_no' => $letter['letter_no'], 'row_count' => count($staff)]
        )) {
            throw new RuntimeException('Bank letter export was blocked because audit evidence was unavailable.');
        }

        $filename = 'bank_letter_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $letter['letter_no']) . '_' . date('Ymd_His') . '.csv';

        if (ob_get_length()) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $out = fopen('php://output', 'w');
        if ($out) {
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            $csvSanitize = function ($value) {
                $str = (string)($value ?? '');
                if (preg_match('/^[=\+\-\@\t\r]/', $str)) return "'" . $str;
                return $str;
            };

            fputcsv($out, array_map($csvSanitize, ['BANK SALARY TRANSFER ADVICE SCHEDULE', $institutionName ?: 'ScholarAIMS']));
            fputcsv($out, array_map($csvSanitize, ['Advice Letter No:', $letter['letter_no'] ?? '', 'Date:', $letter['letter_date'] ?? '']));
            fputcsv($out, array_map($csvSanitize, ['Bank Name:', $letter['bank_name'] ?? '', 'Branch:', $letter['branch_name'] ?? '']));
            fputcsv($out, array_map($csvSanitize, ['Institution Account No:', $letter['account_no'] ?? '', 'Cheque No:', $letter['cheque_no'] ?? '', 'Cheque Date:', $letter['cheque_date'] ?? '']));
            fputcsv($out, array_map($csvSanitize, ['Payroll Cycle:', ($letter['payroll_month'] ?? '') . ' ' . ($letter['payroll_year'] ?? '')]));
            fputcsv($out, array_map($csvSanitize, ['Total Transfer Amount (PKR):', number_format((float)($letter['total_amount'] ?? 0), 2, '.', ''), 'Beneficiary Staff Count:', (string)($letter['staff_count'] ?? 0)]));
            fputcsv($out, []);

            fputcsv($out, array_map($csvSanitize, ['Sr #', 'Employee Code', 'Staff Name', 'CNIC No', 'Designation', 'Department', 'Bank Account No', 'Net Salary Payable (PKR)']));
            $sr = 1;
            foreach ($staff as $st) {
                fputcsv($out, array_map($csvSanitize, [
                    $sr++,
                    $st['employee_code'] ?? '',
                    $st['staff_name'] ?? '',
                    $st['cnic_no'] ?? '',
                    $st['designation'] ?? '',
                    $st['department'] ?? '',
                    $st['bank_account_no'] ?? '',
                    number_format((float)($st['net_salary'] ?? 0), 2, '.', '')
                ]));
            }
            fputcsv($out, []);
            fputcsv($out, array_map($csvSanitize, ['Authorized Signatory 1:', $letter['signatory_1'] ?? $letter['signatory_title'] ?? 'Principal']));
            fputcsv($out, array_map($csvSanitize, ['Authorized Signatory 2:', $letter['signatory_2'] ?? 'Accounts Officer']));
            fclose($out);
        }
        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }

    // ==========================================
    // 2. PROVIDENT FUND WORKFLOW & REPORTS
    // ==========================================

    public function getPfPolicies(int $institutionId): array {
        $stmt = $this->conn->prepare("
            SELECT id, institution_id, policy_name, employee_rate_percent, employer_matching_rate_percent,
                   employer_matching_rate_percent AS employer_rate_percent,
                   calculation_basis, effective_from, effective_from AS effective_date, is_active, notes, created_at, updated_at
            FROM payroll_pf_policies
            WHERE institution_id = ?
            ORDER BY effective_from DESC, id DESC
        ");
        if (!$stmt) return [];
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res;
    }

    public function getActivePfPolicy(int $institutionId): ?array {
        $stmt = $this->conn->prepare("
            SELECT id, institution_id, policy_name, employee_rate_percent, employer_matching_rate_percent,
                   employer_matching_rate_percent AS employer_rate_percent,
                   calculation_basis, effective_from, effective_from AS effective_date, is_active, notes, created_at, updated_at
            FROM payroll_pf_policies
            WHERE institution_id = ? AND is_active = 1
            LIMIT 1
        ");
        if (!$stmt) return null;
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public function savePfPolicy(int $institutionId, array $data): array {
        $id = !empty($data['id']) ? (int)$data['id'] : null;
        $policyName = trim($data['policy_name'] ?? 'Standard PF Dual Matching Policy');
        $empRate = max(0.0, (float)($data['employee_rate_percent'] ?? 10.0));
        $emprRate = max(0.0, (float)($data['employer_rate_percent'] ?? ($data['employer_matching_rate_percent'] ?? 10.0)));
        $calcBasis = in_array($data['calculation_basis'] ?? '', ['basic_salary', 'gross_salary'], true) ? $data['calculation_basis'] : 'basic_salary';
        $effFrom = !empty($data['effective_date']) ? $data['effective_date'] : (!empty($data['effective_from']) ? $data['effective_from'] : date('Y-m-01'));
        $isActive = !empty($data['is_active']) ? 1 : 0;
        $notes = trim($data['notes'] ?? '');

        try {
            $this->conn->begin_transaction();
            if ($isActive) {
                $resetStmt = $this->conn->prepare("UPDATE payroll_pf_policies SET is_active = 0 WHERE institution_id = ?");
                if (!$resetStmt) throw new RuntimeException('Unable to prepare provident-fund policy activation.');
                $resetStmt->bind_param("i", $institutionId);
                $resetStmt->execute();
                $resetStmt->close();
            }

            if ($id) {
                $stmt = $this->conn->prepare("
                    UPDATE payroll_pf_policies
                    SET policy_name = ?, employee_rate_percent = ?, employer_matching_rate_percent = ?,
                        calculation_basis = ?, effective_from = ?, is_active = ?, notes = ?
                    WHERE id = ? AND institution_id = ?
                ");
                if (!$stmt) throw new RuntimeException('Unable to prepare provident-fund policy update.');
                $stmt->bind_param("sddssisii", $policyName, $empRate, $emprRate, $calcBasis, $effFrom, $isActive, $notes, $id, $institutionId);
                $stmt->execute();
                $stmt->close();
                $policyId = $id;
            } else {
                $stmt = $this->conn->prepare("
                    INSERT INTO payroll_pf_policies
                    (institution_id, policy_name, employee_rate_percent, employer_matching_rate_percent, calculation_basis, effective_from, is_active, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if (!$stmt) throw new RuntimeException('Unable to prepare provident-fund policy creation.');
                $stmt->bind_param("isddssis", $institutionId, $policyName, $empRate, $emprRate, $calcBasis, $effFrom, $isActive, $notes);
                $stmt->execute();
                $policyId = (int)$this->conn->insert_id;
                $stmt->close();
            }

            if (!$this->recordAudit(
                $institutionId,
                $id ? 'PAYROLL_PF_POLICY_UPDATED' : 'PAYROLL_PF_POLICY_CREATED',
                'payroll_pf_policy',
                $policyId,
                'Payroll provident-fund policy saved.',
                [],
                ['policy_name' => $policyName, 'calculation_basis' => $calcBasis, 'effective_from' => $effFrom, 'is_active' => (bool)$isActive]
            )) {
                throw new RuntimeException('Provident-fund policy was not saved because audit evidence was unavailable.');
            }
            $this->conn->commit();
            return ['success' => true, 'policy_id' => $policyId];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getMonthlyPfSchedule(int $institutionId, int $payrollRunId): array {
        $runStmt = $this->conn->prepare("SELECT * FROM staff_payroll_runs WHERE id = ? AND institution_id = ?");
        $runStmt->bind_param("ii", $payrollRunId, $institutionId);
        $runStmt->execute();
        $run = $runStmt->get_result()->fetch_assoc();
        $runStmt->close();

        if (!$run) {
            throw new InvalidArgumentException("Payroll cycle not found.");
        }

        $itemsStmt = $this->conn->prepare("
            SELECT id, staff_id, employee_code, staff_name, cnic_no, designation, department,
                   basic_salary, morning_gross, total_gross, provident_fund, provident_fund_employer
            FROM staff_payroll_items
            WHERE institution_id = ? AND payroll_run_id = ? AND (provident_fund > 0.005 OR provident_fund_employer > 0.005)
            ORDER BY staff_name ASC
        ");
        $itemsStmt->bind_param("ii", $institutionId, $payrollRunId);
        $itemsStmt->execute();
        $items = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $itemsStmt->close();

        $totEmp = 0.0;
        $totEmpr = 0.0;
        $rows = [];
        foreach ($items as $it) {
            $emp = (float)$it['provident_fund'];
            $empr = (float)$it['provident_fund_employer'];
            $comb = round($emp + $empr, 2);
            $totEmp += $emp;
            $totEmpr += $empr;

            $rows[] = [
                'staff_id'            => (int)$it['staff_id'],
                'employee_code'       => $it['employee_code'],
                'staff_name'          => $it['staff_name'],
                'cnic_no'             => $it['cnic_no'],
                'designation'         => $it['designation'],
                'department'          => $it['department'],
                'basic_salary'        => (float)$it['basic_salary'],
                'employee_share'      => $emp,
                'employer_share'      => $empr,
                'total_contribution'  => $comb,
            ];
        }

        return [
            'run'                  => $run,
            'items'                => $rows,
            'total_staff'          => count($rows),
            'total_employee_share' => round($totEmp, 2),
            'total_employer_share' => round($totEmpr, 2),
            'grand_total_pf'       => round($totEmp + $totEmpr, 2),
        ];
    }

    public function getAnnualPfSchedule(int $institutionId, int $year, string $periodType = 'fiscal'): array {
        $isFiscal = ($periodType === 'fiscal');
        $endYear = $isFiscal ? ($year + 1) : $year;

        if ($isFiscal) {
            $sql = "
                SELECT i.staff_id, i.employee_code, i.staff_name, i.cnic_no, i.designation, i.department,
                       i.basic_salary, i.provident_fund, i.provident_fund_employer,
                       r.payroll_month, r.month_number, r.payroll_year
                FROM staff_payroll_items i
                INNER JOIN staff_payroll_runs r ON r.id = i.payroll_run_id AND r.institution_id = i.institution_id
                WHERE i.institution_id = ? AND ((r.payroll_year = ? AND r.month_number >= 7) OR (r.payroll_year = ? AND r.month_number <= 6))
                      AND (i.provident_fund > 0.005 OR i.provident_fund_employer > 0.005) AND r.status IN ('finalized', 'disbursed')
                ORDER BY (CASE WHEN r.month_number >= 7 THEN r.month_number - 7 ELSE r.month_number + 5 END) ASC, i.staff_name ASC
            ";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("iii", $institutionId, $year, $endYear);
        } else {
            $sql = "
                SELECT i.staff_id, i.employee_code, i.staff_name, i.cnic_no, i.designation, i.department,
                       i.basic_salary, i.provident_fund, i.provident_fund_employer,
                       r.payroll_month, r.month_number, r.payroll_year
                FROM staff_payroll_items i
                INNER JOIN staff_payroll_runs r ON r.id = i.payroll_run_id AND r.institution_id = i.institution_id
                WHERE i.institution_id = ? AND r.payroll_year = ?
                      AND (i.provident_fund > 0.005 OR i.provident_fund_employer > 0.005) AND r.status IN ('finalized', 'disbursed')
                ORDER BY r.month_number ASC, i.staff_name ASC
            ";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("ii", $institutionId, $year);
        }

        $items = [];
        if ($stmt) {
            $stmt->execute();
            $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        $staffMap = [];
        $totalEmp = 0.0;
        $totalEmpr = 0.0;

        foreach ($items as $it) {
            $sId = (int)$it['staff_id'];
            $emp = (float)$it['provident_fund'];
            $empr = (float)$it['provident_fund_employer'];
            $slotKey = sprintf("%04d_%02d", (int)$it['payroll_year'], (int)$it['month_number']);

            if (!isset($staffMap[$sId])) {
                $staffMap[$sId] = [
                    'staff_id'           => $sId,
                    'employee_code'      => $it['employee_code'],
                    'staff_name'         => $it['staff_name'],
                    'cnic_no'            => $it['cnic_no'],
                    'designation'        => $it['designation'],
                    'department'         => $it['department'],
                    'months_contributed' => 0,
                    'total_employee'     => 0.0,
                    'total_employer'     => 0.0,
                    'total_pf'           => 0.0,
                    'monthly_breakdown'  => [],
                ];
            }

            $staffMap[$sId]['months_contributed']++;
            $staffMap[$sId]['total_employee'] += $emp;
            $staffMap[$sId]['total_employer'] += $empr;
            $staffMap[$sId]['total_pf'] += ($emp + $empr);
            $staffMap[$sId]['monthly_breakdown'][$slotKey] = [
                'employee' => round($emp, 2),
                'employer' => round($empr, 2),
                'total'    => round($emp + $empr, 2),
            ];

            $totalEmp += $emp;
            $totalEmpr += $empr;
        }

        return [
            'year'                 => $year,
            'fiscal_end_year'      => $endYear,
            'period_type'          => $periodType,
            'period_label'         => $isFiscal ? sprintf("FY %d-%d", $year, $endYear) : (string)$year,
            'staff_schedule'       => array_values($staffMap),
            'total_staff'          => count($staffMap),
            'total_employee_share' => round($totalEmp, 2),
            'total_employer_share' => round($totalEmpr, 2),
            'grand_total_pf'       => round($totalEmp + $totalEmpr, 2),
        ];
    }

    public function exportPfScheduleCsv(int $institutionId, int $runId, string $institutionName = ''): void {
        $schedule = $this->getMonthlyPfSchedule($institutionId, $runId);
        $run = $schedule['run'];
        $items = $schedule['items'];

        if (!$this->recordAudit(
            $institutionId,
            'PAYROLL_PF_SCHEDULE_EXPORTED',
            'payroll_run',
            $runId,
            'Payroll provident-fund schedule exported.',
            [],
            ['row_count' => count($items), 'period' => trim(($run['payroll_month'] ?? '') . ' ' . ($run['payroll_year'] ?? ''))]
        )) {
            throw new RuntimeException('Provident-fund schedule export was blocked because audit evidence was unavailable.');
        }

        $filename = 'pf_schedule_' . ($run['payroll_month'] ?? 'month') . '_' . ($run['payroll_year'] ?? date('Y')) . '_' . date('Ymd_His') . '.csv';

        if (ob_get_length()) ob_end_clean();
        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $out = fopen('php://output', 'w');
        if ($out) {
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            $csvSanitize = function ($val) {
                $s = (string)($val ?? '');
                if (preg_match('/^[=\+\-\@\t\r]/', $s)) return "'" . $s;
                return $s;
            };

            fputcsv($out, array_map($csvSanitize, ['PROVIDENT FUND MONTHLY CONTRIBUTION SCHEDULE', $institutionName ?: 'ScholarAIMS']));
            fputcsv($out, array_map($csvSanitize, ['Payroll Cycle:', ($run['payroll_month'] ?? '') . ' ' . ($run['payroll_year'] ?? ''), 'Status:', $run['status']]));
            fputcsv($out, array_map($csvSanitize, ['Total Subscribing Staff:', (string)$schedule['total_staff'], 'Total PF Remittance:', number_format($schedule['grand_total_pf'], 2, '.', '')]));
            fputcsv($out, []);

            fputcsv($out, array_map($csvSanitize, ['Sr #', 'Employee Code', 'Staff Name', 'CNIC No', 'Designation', 'Department', 'Basic Salary (PKR)', 'Employee Share (10%)', 'Employer Share (10%)', 'Total PF (PKR)']));
            $sr = 1;
            foreach ($items as $it) {
                fputcsv($out, array_map($csvSanitize, [
                    $sr++,
                    $it['employee_code'],
                    $it['staff_name'],
                    $it['cnic_no'],
                    $it['designation'],
                    $it['department'],
                    number_format($it['basic_salary'], 2, '.', ''),
                    number_format($it['employee_share'], 2, '.', ''),
                    number_format($it['employer_share'], 2, '.', ''),
                    number_format($it['total_contribution'], 2, '.', '')
                ]));
            }
            fputcsv($out, []);
            fputcsv($out, array_map($csvSanitize, ['TOTALS', '', '', '', '', '', '', number_format($schedule['total_employee_share'], 2, '.', ''), number_format($schedule['total_employer_share'], 2, '.', ''), number_format($schedule['grand_total_pf'], 2, '.', '')]));
            fclose($out);
        }
        if (PHP_SAPI !== 'cli') exit;
    }

    // ==========================================
    // 3. LOAN BALANCES & OPERATIONAL ADVANCES
    // ==========================================

    public function getLoanBalanceReport(int $institutionId, ?string $status = null): array {
        $sql = "
            SELECT l.*, u.name as staff_name, u.cnic as staff_cnic, d.name as department_name, s.employee_code
            FROM staff_loan_accounts l
            LEFT JOIN users u ON u.id = l.staff_id AND u.institution_id = l.institution_id
            LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = l.institution_id
            LEFT JOIN staff_salary_structures s ON s.staff_id = l.staff_id AND s.institution_id = l.institution_id
            WHERE l.institution_id = ?
        ";
        $params = [$institutionId];
        $types = "i";

        if (!empty($status)) {
            $sql .= " AND l.status = ?";
            $params[] = $status;
            $types .= "s";
        }
        $sql .= " ORDER BY u.name ASC, l.id ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $accounts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $totPrincipal = 0.0;
        $totRecovered = 0.0;
        $totBalance = 0.0;
        $totInstallment = 0.0;

        foreach ($accounts as &$a) {
            $a['principal_amount']    = (float)$a['principal_amount'];
            $a['recovered_amount']    = (float)$a['recovered_amount'];
            $a['balance_amount']      = (float)$a['balance_amount'];
            $a['monthly_installment'] = (float)$a['monthly_installment'];

            $totPrincipal   += $a['principal_amount'];
            $totRecovered   += $a['recovered_amount'];
            $totBalance     += $a['balance_amount'];
            $totInstallment += $a['monthly_installment'];
        }
        unset($a);

        return [
            'accounts'          => $accounts,
            'total_accounts'    => count($accounts),
            'total_principal'   => round($totPrincipal, 2),
            'total_recovered'   => round($totRecovered, 2),
            'total_balance'     => round($totBalance, 2),
            'total_installment' => round($totInstallment, 2),
            'summary'           => [
                'total_accounts'    => count($accounts),
                'total_principal'   => round($totPrincipal, 2),
                'total_recovered'   => round($totRecovered, 2),
                'total_outstanding' => round($totBalance, 2),
                'total_balance'     => round($totBalance, 2),
                'total_installment' => round($totInstallment, 2),
            ],
        ];
    }

    public function exportLoanBalanceCsv(int $institutionId, string $institutionName = ''): void {
        $rep = $this->getLoanBalanceReport($institutionId);
        $accounts = $rep['accounts'];

        if (!$this->recordAudit(
            $institutionId,
            'STAFF_LOAN_BALANCES_EXPORTED',
            'staff_loan_report',
            $institutionId,
            'Staff loan balance report exported.',
            [],
            ['row_count' => count($accounts)]
        )) {
            throw new RuntimeException('Loan balance export was blocked because audit evidence was unavailable.');
        }

        $filename = 'staff_loan_balances_' . date('Ymd_His') . '.csv';

        if (ob_get_length()) ob_end_clean();
        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $out = fopen('php://output', 'w');
        if ($out) {
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            $csvSanitize = function ($v) {
                $s = (string)($v ?? '');
                if (preg_match('/^[=\+\-\@\t\r]/', $s)) return "'" . $s;
                return $s;
            };

            fputcsv($out, array_map($csvSanitize, ['STAFF LOANS & ADVANCES OUTSTANDING BALANCE REPORT', $institutionName ?: 'ScholarAIMS']));
            fputcsv($out, array_map($csvSanitize, ['Generated Date:', date('Y-m-d H:i:s'), 'Total Accounts:', (string)$rep['total_accounts']]));
            fputcsv($out, []);

            fputcsv($out, array_map($csvSanitize, ['Ref No', 'Employee Code', 'Staff Name', 'Department', 'Loan Type', 'Issued Date', 'Principal (PKR)', 'Installment (PKR)', 'Recovered (PKR)', 'Balance (PKR)', 'Status']));
            foreach ($accounts as $a) {
                fputcsv($out, array_map($csvSanitize, [
                    $a['reference_no'],
                    $a['employee_code'],
                    $a['staff_name'],
                    $a['department_name'],
                    strtoupper($a['loan_type']),
                    $a['issued_date'],
                    number_format($a['principal_amount'], 2, '.', ''),
                    number_format($a['monthly_installment'], 2, '.', ''),
                    number_format($a['recovered_amount'], 2, '.', ''),
                    number_format($a['balance_amount'], 2, '.', ''),
                    strtoupper($a['status'])
                ]));
            }
            fputcsv($out, []);
            fputcsv($out, array_map($csvSanitize, ['TOTALS', '', '', '', '', '', number_format($rep['total_principal'], 2, '.', ''), number_format($rep['total_installment'], 2, '.', ''), number_format($rep['total_recovered'], 2, '.', ''), number_format($rep['total_balance'], 2, '.', '')]));
            fclose($out);
        }
        if (PHP_SAPI !== 'cli') exit;
    }

    public function getExpenseAdvances(int $institutionId, ?int $staffId = null, ?string $status = null): array {
        $sql = "
            SELECT a.*, u.name as staff_name, u.cnic as staff_cnic, d.name as department_name, s.employee_code
            FROM staff_expense_advances a
            LEFT JOIN users u ON u.id = a.staff_id AND u.institution_id = a.institution_id
            LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = a.institution_id
            LEFT JOIN staff_salary_structures s ON s.staff_id = a.staff_id AND s.institution_id = a.institution_id
            WHERE a.institution_id = ?
        ";
        $params = [$institutionId];
        $types = "i";

        if (!empty($staffId)) {
            $sql .= " AND a.staff_id = ?";
            $params[] = $staffId;
            $types .= "i";
        }
        if (!empty($status)) {
            $sql .= " AND a.status = ?";
            $params[] = $status;
            $types .= "s";
        }
        $sql .= " ORDER BY a.advance_date DESC, a.id DESC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res;
    }

    public function saveExpenseAdvance(int $institutionId, array $data, int $userId): array {
        $staffId = !empty($data['staff_id']) ? (int)$data['staff_id'] : null;
        $advDate = !empty($data['advance_date']) ? $data['advance_date'] : date('Y-m-d');
        $amount = max(0.0, (float)($data['amount'] ?? 0.0));
        $purpose = trim($data['purpose'] ?? 'Official expense advance');
        $notes = trim($data['notes'] ?? '');
        $recipientName = trim($data['recipient_name'] ?? '');
        $recipientType = in_array($data['recipient_type'] ?? '', ['staff', 'outsider'], true) ? $data['recipient_type'] : 'staff';
        $department = trim($data['department'] ?? '');

        if ($staffId) {
            $uStmt = $this->conn->prepare("SELECT name, designation, staff_status FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'admin', 'owner', 'student')");
            $uStmt->bind_param("ii", $staffId, $institutionId);
            $uStmt->execute();
            $uRow = $uStmt->get_result()->fetch_assoc();
            $uStmt->close();
            if (!$uRow) {
                throw new InvalidArgumentException("Selected staff member was not found.");
            }
            if (($uRow['staff_status'] ?? 'active') !== 'active') {
                throw new InvalidArgumentException("Cannot issue expense advance to inactive or departed staff.");
            }
            if (empty($recipientName)) {
                $recipientName = $uRow['name'];
                if (empty($department)) {
                    $department = $uRow['designation'] ?? 'Staff';
                }
            }
        }
        if (empty($recipientName)) {
            $recipientName = 'Staff Member';
        }

        if ($amount <= 0.0) {
            throw new InvalidArgumentException("Valid advance amount is required.");
        }

        $voucherNo = sprintf("ADV-%s-%04d", date('Ym'), (time() % 9000) + 1000);
        $bal = $amount;
        $status = 'open';

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                INSERT INTO staff_expense_advances
                (institution_id, staff_id, recipient_name, recipient_type, department, purpose, advance_amount, advance_date, advance_voucher_no, balance_amount, status, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmt) throw new RuntimeException('Unable to prepare expense advance creation.');
            $stmt->bind_param("iissssdsdsssi", $institutionId, $staffId, $recipientName, $recipientType, $department, $purpose, $amount, $advDate, $voucherNo, $bal, $status, $notes, $userId);
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException('Expense advance could not be created: ' . $error);
            }
            $newId = (int)$this->conn->insert_id;
            $stmt->close();
            if (!$this->recordAudit(
                $institutionId,
                'STAFF_EXPENSE_ADVANCE_CREATED',
                'staff_expense_advance',
                $newId,
                'Staff expense advance created.',
                [],
                [
                    'staff_id' => $staffId,
                    'recipient_type' => $recipientType,
                    'advance_date' => $advDate,
                    'voucher_no' => $voucherNo,
                ],
                $userId
            )) {
                throw new RuntimeException('Expense advance was not created because audit evidence was unavailable.');
            }
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }

        return ['success' => true, 'advance_id' => $newId, 'voucher_no' => $voucherNo];
    }

    public function settleExpenseAdvance(int $institutionId, int $advanceId, float $settleAmount, string $settleType = 'cash', ?int $payrollRunId = null, ?string $receiptNo = null, ?string $notes = null): array {
        $settleAmount = round($settleAmount, 2);
        if (!is_finite($settleAmount) || $settleAmount <= 0 || !in_array($settleType, ['cash', 'expense_claim', 'payroll_deduction'], true)) {
            throw new InvalidArgumentException('Choose a settlement method and enter a positive amount.');
        }
        if (!$this->conn->begin_transaction()) {
            throw new RuntimeException('Unable to start advance settlement.');
        }
        try {
            $stmt = $this->conn->prepare("SELECT * FROM staff_expense_advances WHERE id = ? AND institution_id = ? FOR UPDATE");
            if (!$stmt) {
                throw new RuntimeException('Unable to prepare expense advance lookup.');
            }
            $stmt->bind_param("ii", $advanceId, $institutionId);
            $stmt->execute();
            $adv = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$adv) {
                throw new InvalidArgumentException("Expense advance record not found.");
            }

            $advAmount = (float)$adv['advance_amount'];
            $currExpense = (float)$adv['expense_amount'];
            $currRefund = (float)$adv['refund_amount'];

            $remaining = round($advAmount - $currExpense - $currRefund, 2);
            if ($adv['status'] === 'settled' || $remaining <= 0) {
                throw new InvalidArgumentException('This advance is already settled.');
            }
            if ($settleAmount > $remaining) {
                throw new InvalidArgumentException('Settlement exceeds the outstanding advance balance.');
            }

            $settleDate = date('Y-m-d');
            $voucher = $receiptNo ?: sprintf("SET-%s-%04d", date('Ym'), (time() % 9000) + 1000);

            if ($settleType === 'cash') {
                $newRefund = round($currRefund + $settleAmount, 2);
                $newExpense = $currExpense;
                $newBal = max(0.0, round($advAmount - ($newExpense + $newRefund), 2));
                $newStatus = ($newBal <= 0.0) ? 'settled' : 'adjusted';

                $upd = $this->conn->prepare("
                    UPDATE staff_expense_advances
                    SET refund_amount = ?, refund_date = ?, refund_voucher_no = ?, balance_amount = ?, status = ?
                    WHERE id = ? AND institution_id = ?
                ");
                $upd->bind_param("dssdsii", $newRefund, $settleDate, $voucher, $newBal, $newStatus, $advanceId, $institutionId);

            } else {
                $newExpense = round($currExpense + $settleAmount, 2);
                $newRefund = $currRefund;
                $newBal = max(0.0, round($advAmount - ($newExpense + $newRefund), 2));
                $newStatus = ($newBal <= 0.0) ? 'settled' : 'adjusted';

                $upd = $this->conn->prepare("
                    UPDATE staff_expense_advances
                    SET expense_amount = ?, expense_date = ?, expense_voucher_no = ?, balance_amount = ?, status = ?
                    WHERE id = ? AND institution_id = ?
                ");
                $upd->bind_param("dssdsii", $newExpense, $settleDate, $voucher, $newBal, $newStatus, $advanceId, $institutionId);

            }

            $saved = $upd->execute() && $upd->affected_rows === 1;
            $upd->close();
            if (!$saved) {
                throw new RuntimeException('Unable to save advance settlement.');
            }
            if (!$this->recordAudit(
                $institutionId,
                'STAFF_EXPENSE_ADVANCE_SETTLED',
                'staff_expense_advance',
                $advanceId,
                'Staff expense advance settlement recorded.',
                ['status' => ['before' => $adv['status'], 'after' => $newStatus]],
                [
                    'staff_id' => $adv['staff_id'] !== null ? (int)$adv['staff_id'] : null,
                    'settlement_type' => $settleType,
                    'payroll_run_id' => $payrollRunId,
                    'settlement_date' => $settleDate,
                ]
            )) {
                throw new RuntimeException('Expense advance settlement was not saved because audit evidence was unavailable.');
            }
            if (!$this->conn->commit()) {
                throw new RuntimeException('Unable to commit advance settlement.');
            }
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }

        return [
            'success'           => true,
            'advance_id'        => $advanceId,
            'remaining_balance' => $newBal,
            'status'            => ($newBal <= 0.0) ? 'settled' : 'partial',
            'db_status'         => $newStatus,
        ];
    }

    // ==========================================
    // 4. HISTORICAL SALARY DBF ARCHIVE
    // ==========================================

    public function searchHistoricalPayroll(int $institutionId, array $filters = [], int $page = 1, int $perPage = 50): array {
        $where = ["institution_id = ?"];
        $params = [$institutionId];
        $types = "i";

        if (!empty($filters['year'])) {
            $where[] = "payroll_year = ?";
            $params[] = (int)$filters['year'];
            $types .= "i";
        }
        if (!empty($filters['month'])) {
            $where[] = "payroll_month LIKE ?";
            $params[] = '%' . trim($filters['month']) . '%';
            $types .= "s";
        }
        if (!empty($filters['employee_code'])) {
            $where[] = "employee_code LIKE ?";
            $params[] = '%' . trim($filters['employee_code']) . '%';
            $types .= "s";
        }
        if (!empty($filters['staff_name'])) {
            $where[] = "staff_name LIKE ?";
            $params[] = '%' . trim($filters['staff_name']) . '%';
            $types .= "s";
        }
        if (!empty($filters['department'])) {
            $where[] = "department LIKE ?";
            $params[] = '%' . trim($filters['department']) . '%';
            $types .= "s";
        }
        if (!empty($filters['designation'])) {
            $where[] = "designation LIKE ?";
            $params[] = '%' . trim($filters['designation']) . '%';
            $types .= "s";
        }
        if (!empty($filters['staff_id'])) {
            $where[] = "staff_id = ?";
            $params[] = (int)$filters['staff_id'];
            $types .= "i";
        }

        $whereClause = implode(" AND ", $where);

        // Count total matching
        $cntStmt = $this->conn->prepare("SELECT COUNT(*) as cnt FROM legacy_payroll_archive WHERE {$whereClause}");
        $cntStmt->bind_param($types, ...$params);
        $cntStmt->execute();
        $totalRecords = (int)($cntStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $cntStmt->close();

        $offset = max(0, ($page - 1) * $perPage);
        $sql = "SELECT * FROM legacy_payroll_archive WHERE {$whereClause} ORDER BY payroll_year DESC, month_number DESC, staff_name ASC LIMIT ? OFFSET ?";
        $paramsWithLimit = array_merge($params, [$perPage, $offset]);
        $typesWithLimit = $types . "ii";

        $dataStmt = $this->conn->prepare($sql);
        $dataStmt->bind_param($typesWithLimit, ...$paramsWithLimit);
        $dataStmt->execute();
        $records = $dataStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $dataStmt->close();

        return [
            'records'       => $records,
            'total_records' => $totalRecords,
            'page'          => $page,
            'per_page'      => $perPage,
            'total_pages'   => ceil($totalRecords / max(1, $perPage)),
        ];
    }

    public function getHistoricalPayrollSummary(int $institutionId): array {
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) as total_records,
                   COUNT(DISTINCT payroll_year) as years_count,
                   COUNT(DISTINCT employee_code) as unique_staff_count,
                   COUNT(DISTINCT staff_id) as linked_staff_count,
                   COUNT(CASE WHEN staff_id IS NOT NULL THEN 1 END) as linked_records_count,
                   COALESCE(SUM(total_gross), 0) as total_gross,
                   COALESCE(SUM(net_salary), 0) as total_net,
                   MIN(payroll_year) as earliest_year,
                   MAX(payroll_year) as latest_year
            FROM legacy_payroll_archive
            WHERE institution_id = ?
        ");
        if (!$stmt) return [];
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return $res;
    }

    /**
     * Persist legacy alias mapping for a staff user (multi-SUPCODE renewals and EMP_ID).
     */
    public function recordStaffLegacyAliases(
        int $institutionId,
        int $staffId,
        array $supcodes,
        ?string $primarySupcode = null,
        ?string $empId = null,
        string $source = 'foxpro'
    ): int {
        if ($institutionId <= 0 || $staffId <= 0) {
            return 0;
        }

        $stmt = $this->conn->prepare("
            INSERT INTO payroll_staff_legacy_aliases (
                institution_id, staff_id, legacy_source, legacy_code_type, legacy_code, is_primary
            ) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                staff_id = VALUES(staff_id),
                is_primary = VALUES(is_primary)
        ");
        if (!$stmt) {
            return 0;
        }

        $recorded = 0;
        $cleanPrimarySup = trim((string)$primarySupcode);

        // 1. Persist SUPCODE aliases
        $processedCodes = [];
        foreach ($supcodes as $code) {
            $codeStr = trim((string)$code);
            if ($codeStr === '' || isset($processedCodes[$codeStr])) {
                continue;
            }
            $processedCodes[$codeStr] = true;
            $isPrimary = ($codeStr === $cleanPrimarySup || (empty($cleanPrimarySup) && $recorded === 0)) ? 1 : 0;
            $codeType = 'SUPCODE';

            $stmt->bind_param("iisssi", $institutionId, $staffId, $source, $codeType, $codeStr, $isPrimary);
            if ($stmt->execute()) {
                $recorded++;
            }
        }

        // Ensure primary supcode is recorded if provided and not in supcodes array
        if ($cleanPrimarySup !== '' && !isset($processedCodes[$cleanPrimarySup])) {
            $isPrimary = 1;
            $codeType = 'SUPCODE';
            $stmt->bind_param("iisssi", $institutionId, $staffId, $source, $codeType, $cleanPrimarySup, $isPrimary);
            if ($stmt->execute()) {
                $recorded++;
            }
        }

        // 2. Persist EMP_ID alias
        $cleanEmpId = trim((string)$empId);
        if ($cleanEmpId !== '') {
            $isPrimary = 1;
            $codeType = 'EMP_ID';
            $stmt->bind_param("iisssi", $institutionId, $staffId, $source, $codeType, $cleanEmpId, $isPrimary);
            if ($stmt->execute()) {
                $recorded++;
            }
        }

        $stmt->close();

        // Invalidate alias cache for this tenant
        unset($this->legacyAliasCache[$institutionId]);

        return $recorded;
    }

    /**
     * Retrieve all legacy aliases recorded for a staff user.
     */
    public function getStaffLegacyAliases(int $institutionId, int $staffId): array {
        $stmt = $this->conn->prepare("
            SELECT id, institution_id, staff_id, legacy_source, legacy_code_type, legacy_code, is_primary, created_at
            FROM payroll_staff_legacy_aliases
            WHERE institution_id = ? AND staff_id = ?
            ORDER BY legacy_code_type ASC, is_primary DESC, legacy_code ASC
        ");
        if (!$stmt) return [];
        $stmt->bind_param("ii", $institutionId, $staffId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Resolve a ScholarAIMS staff_id from legacy FoxPro SUPCODE or employee code.
     */
    public function resolveLegacyStaffId(int $institutionId, ?string $supcode = null, ?string $empCode = null, string $source = 'foxpro'): ?int {
        if ($institutionId <= 0) {
            return null;
        }

        $cleanSupcode = trim((string)$supcode);
        $cleanEmpCode = trim((string)$empCode);

        if ($cleanSupcode === '' && $cleanEmpCode === '') {
            return null;
        }

        // Lazy load alias cache for institution
        if (!isset($this->legacyAliasCache[$institutionId])) {
            $this->legacyAliasCache[$institutionId] = [
                'SUPCODE' => [],
                'EMP_ID'  => [],
            ];
            $stmt = $this->conn->prepare("
                SELECT legacy_source, legacy_code_type, legacy_code, staff_id
                FROM payroll_staff_legacy_aliases
                WHERE institution_id = ?
            ");
            if ($stmt) {
                $stmt->bind_param("i", $institutionId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $type = $row['legacy_code_type'];
                    $src = $row['legacy_source'];
                    $code = $row['legacy_code'];
                    $sid = (int)$row['staff_id'];
                    $this->legacyAliasCache[$institutionId][$type][$src][$code] = $sid;
                    $this->legacyAliasCache[$institutionId][$type]['*'][$code] = $sid;
                }
                $stmt->close();
            }
        }

        $cache = $this->legacyAliasCache[$institutionId];

        // 1. Try SUPCODE candidates in aliases
        if ($cleanSupcode !== '') {
            $supCandidates = [$cleanSupcode];
            if (ctype_digit($cleanSupcode)) {
                $supCandidates[] = (string)(int)$cleanSupcode;
                $supCandidates[] = str_pad((string)(int)$cleanSupcode, 3, '0', STR_PAD_LEFT);
                $supCandidates = array_unique($supCandidates);
            }
            foreach ($supCandidates as $sc) {
                if (isset($cache['SUPCODE'][$source][$sc])) {
                    return $cache['SUPCODE'][$source][$sc];
                }
                if (isset($cache['SUPCODE']['*'][$sc])) {
                    return $cache['SUPCODE']['*'][$sc];
                }
            }
        }

        // 2. Try EMP_ID candidates in aliases
        if ($cleanEmpCode !== '') {
            if (isset($cache['EMP_ID'][$source][$cleanEmpCode])) {
                return $cache['EMP_ID'][$source][$cleanEmpCode];
            }
            if (isset($cache['EMP_ID']['*'][$cleanEmpCode])) {
                return $cache['EMP_ID']['*'][$cleanEmpCode];
            }
        }

        // 3. Fallback: match against staff_salary_structures.employee_code
        if ($cleanEmpCode !== '') {
            $stmt = $this->conn->prepare("
                SELECT staff_id FROM staff_salary_structures
                WHERE institution_id = ? AND employee_code = ?
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("is", $institutionId, $cleanEmpCode);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!empty($row['staff_id'])) {
                    $sid = (int)$row['staff_id'];
                    $this->legacyAliasCache[$institutionId]['EMP_ID'][$source][$cleanEmpCode] = $sid;
                    $this->legacyAliasCache[$institutionId]['EMP_ID']['*'][$cleanEmpCode] = $sid;
                    return $sid;
                }
            }
        }

        return null;
    }

    public function importLegacyPayrollRecord(int $institutionId, array $r): bool {
        $sourceTable = (string)($r['source_table'] ?? $r['legacy_source_file'] ?? 'salary3');
        $supcode     = (string)($r['supcode'] ?? $r['legacy_record_id'] ?? '');
        $empCode     = (string)($r['employee_code'] ?? '');

        // Resolve staff_id if not provided
        $staffId = !empty($r['staff_id']) ? (int)$r['staff_id'] : $this->resolveLegacyStaffId($institutionId, $supcode, $empCode, $sourceTable);

        $sql = "INSERT INTO legacy_payroll_archive (
            institution_id, staff_id, source_table, supcode, employee_code, staff_name,
            department, designation, cnic_no, payroll_month, payroll_year,
            month_number, disbursement_mode, bank_account_no, basic_salary,
            house_rent, medical_allowance, conveyance_allowance, utility_allowance,
            morning_gross, evening_allowance, special_allowance, arrears,
            bonus, period_load, total_gross, eobi_employee,
            eobi_employer, sessi_amount, income_tax, provident_fund,
            loan_deduction, excess_leave_deduction, late_joining_deduction,
            other_deductions, total_deductions, net_salary, loan_balance,
            casual_leaves, earned_leaves, medical_leaves, absent_days, is_special
        ) VALUES (
            ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?, ?, ?
        )";

        if (!$this->legacyArchiveInsertStmt) {
            $this->legacyArchiveInsertStmt = $this->conn->prepare($sql);
        }
        $stmt = $this->legacyArchiveInsertStmt;
        if (!$stmt) return false;

        $sourceTable = (string)($r['source_table'] ?? $r['legacy_source_file'] ?? 'salary3');
        $supcode     = (string)($r['supcode'] ?? $r['legacy_record_id'] ?? '');
        $empCode     = (string)($r['employee_code'] ?? '');
        $name        = (string)($r['staff_name'] ?? '');
        $dept        = (string)($r['department'] ?? '');
        $desig       = (string)($r['designation'] ?? '');
        $cnic        = (string)($r['cnic_no'] ?? '');
        $month       = (string)($r['payroll_month'] ?? date('F'));
        $year        = (int)($r['payroll_year'] ?? date('Y'));
        $mNum        = (int)($r['month_number'] ?? date('n'));
        $mode        = (string)($r['disbursement_mode'] ?? 'Bank');
        $accNo       = (string)($r['bank_account_no'] ?? '');
        $basic       = (float)($r['basic_salary'] ?? 0.0);
        $house       = (float)($r['house_rent'] ?? 0.0);
        $med         = (float)($r['medical_allowance'] ?? 0.0);
        $conv        = (float)($r['conveyance_allowance'] ?? 0.0);
        $util        = (float)($r['utility_allowance'] ?? 0.0);
        $mgross      = (float)($r['morning_gross'] ?? $basic);
        $eve         = (float)($r['evening_allowance'] ?? 0.0);
        $spec        = (float)($r['special_allowance'] ?? 0.0);
        $arr         = (float)($r['arrears'] ?? 0.0);
        $bon         = (float)($r['bonus'] ?? 0.0);
        $load        = (float)($r['period_load'] ?? 0.0);
        $oAllow      = (float)($r['other_allowance'] ?? 0.0);
        $tgross      = (float)($r['total_gross'] ?? ($basic + $house + $med + $conv + $util + $eve + $spec + $arr + $bon + $load + $oAllow));
        $eobiEmp     = (float)($r['eobi_employee'] ?? 0.0);
        $eobiEmpr    = (float)($r['eobi_employer'] ?? 0.0);
        $sessi       = (float)($r['sessi_amount'] ?? 0.0);
        $tax         = (float)($r['income_tax'] ?? 0.0);
        $pf          = (float)($r['provident_fund'] ?? 0.0);
        $loan        = (float)($r['loan_deduction'] ?? 0.0);
        $exLeave     = (float)($r['excess_leave_deduction'] ?? 0.0);
        $lateJoin    = (float)($r['late_joining_deduction'] ?? 0.0);
        $oDeduct     = (float)($r['other_deductions'] ?? 0.0);
        $tdeduct     = (float)($r['total_deductions'] ?? ($eobiEmp + $sessi + $tax + $pf + $loan + $exLeave + $lateJoin + $oDeduct));
        $net         = (float)($r['net_salary'] ?? max(0.0, $tgross - $tdeduct));
        $loanBal     = (float)($r['loan_balance'] ?? 0.0);
        $casLeaves   = (float)($r['casual_leaves'] ?? 0.0);
        $earnLeaves  = (float)($r['earned_leaves'] ?? 0.0);
        $medLeaves   = (float)($r['medical_leaves'] ?? 0.0);
        $absentDays  = (float)($r['absent_days'] ?? 0.0);
        $isSpec      = !empty($r['is_special']) ? 1 : 0;

        $stmt->bind_param(
            "iissssssssiissddddddddddddddddddddddddddddi",
            $institutionId, $staffId, $sourceTable, $supcode, $empCode, $name,
            $dept, $desig, $cnic, $month, $year,
            $mNum, $mode, $accNo, $basic,
            $house, $med, $conv, $util,
            $mgross, $eve, $spec, $arr,
            $bon, $load, $tgross, $eobiEmp,
            $eobiEmpr, $sessi, $tax, $pf,
            $loan, $exLeave, $lateJoin,
            $oDeduct, $tdeduct, $net, $loanBal,
            $casLeaves, $earnLeaves, $medLeaves, $absentDays, $isSpec
        );
        return $stmt->execute();
    }

    // ==========================================
    // 5. PRINT PRESENTATION LAYOUT DATA BUILDERS
    // ==========================================

    public function getMonthlyPayrollMasterSheet(int $institutionId, int $runId): array {
        $runStmt = $this->conn->prepare("SELECT * FROM staff_payroll_runs WHERE id = ? AND institution_id = ?");
        $runStmt->bind_param("ii", $runId, $institutionId);
        $runStmt->execute();
        $run = $runStmt->get_result()->fetch_assoc();
        $runStmt->close();

        if (!$run) {
            throw new InvalidArgumentException("Payroll cycle not found.");
        }

        $instStmt = $this->conn->prepare("SELECT id, institution_name, institution_code, email, phone, address, city, state, postal_code, principal_name FROM institutions WHERE id = ?");
        $instStmt->bind_param("i", $institutionId);
        $instStmt->execute();
        $inst = $instStmt->get_result()->fetch_assoc() ?: [];
        $instStmt->close();

        $itemStmt = $this->conn->prepare("
            SELECT * FROM staff_payroll_items
            WHERE institution_id = ? AND payroll_run_id = ?
            ORDER BY department ASC, staff_name ASC
        ");
        $itemStmt->bind_param("ii", $institutionId, $runId);
        $itemStmt->execute();
        $items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $itemStmt->close();

        return [
            'run'         => $run,
            'institution' => $inst,
            'items'       => $items,
            'total_staff' => count($items),
        ];
    }

    public function getCashPaymentSheet(int $institutionId, int $runId): array {
        $master = $this->getMonthlyPayrollMasterSheet($institutionId, $runId);
        $cashItems = array_filter($master['items'], function($it) {
            return strtolower($it['disbursement_mode'] ?? '') === 'cash';
        });
        if (empty($cashItems) && count($master['items']) > 0) {
            // If none explicitly tagged cash, fallback to all non-bank items
            $cashItems = array_filter($master['items'], function($it) {
                return empty($it['bank_account_no']) && strtolower($it['disbursement_mode'] ?? '') !== 'bank';
            });
        }
        $master['items'] = array_values($cashItems);
        $master['total_cash_staff'] = count($master['items']);
        $master['total_cash_amount'] = array_sum(array_column($master['items'], 'net_salary'));
        return $master;
    }

    public function getChequePaymentSheet(int $institutionId, int $runId): array {
        $master = $this->getMonthlyPayrollMasterSheet($institutionId, $runId);
        $chequeItems = array_filter($master['items'], function($it) {
            return strtolower($it['disbursement_mode'] ?? '') === 'cheque';
        });
        $master['items'] = array_values($chequeItems);
        $master['total_cheque_staff'] = count($master['items']);
        $master['total_cheque_amount'] = array_sum(array_column($master['items'], 'net_salary'));
        return $master;
    }

    public function getBankDirectCreditSheet(int $institutionId, int $runId): array {
        $master = $this->getMonthlyPayrollMasterSheet($institutionId, $runId);
        $bankItems = array_filter($master['items'], function($it) {
            return !empty($it['bank_account_no']) || strtolower($it['disbursement_mode'] ?? '') === 'bank';
        });
        $master['items'] = array_values($bankItems);
        $master['total_bank_staff'] = count($master['items']);
        $master['total_bank_amount'] = array_sum(array_column($master['items'], 'net_salary'));
        return $master;
    }

    public function getBatchPaySlips(int $institutionId, int $runId, ?array $staffIds = null): array {
        $master = $this->getMonthlyPayrollMasterSheet($institutionId, $runId);
        if (!empty($staffIds)) {
            $filtered = [];
            $sIdMap = array_flip($staffIds);
            foreach ($master['items'] as $it) {
                if (isset($sIdMap[(int)$it['staff_id']])) {
                    $filtered[] = $it;
                }
            }
            $master['items'] = $filtered;
        }
        $master['slips'] = array_map(function($it) {
            return [
                'item' => $it,
                'adjustment' => null
            ];
        }, $master['items']);
        return $master;
    }

    /**
     * Pure PHP streaming DBF reader
     */
    public function parseDbfFile(string $filePath): array {
        if (!file_exists($filePath)) {
            throw new InvalidArgumentException("DBF file not found: $filePath");
        }
        $h = fopen($filePath, 'rb');
        if (!$h) {
            throw new RuntimeException("Cannot open DBF file: $filePath");
        }
        $headerRaw = fread($h, 32);
        if (strlen($headerRaw) < 32) {
            fclose($h);
            throw new RuntimeException("Invalid DBF header");
        }
        $header = unpack('Cversion/Cy/Cm/Cd/VrecordCount/vheaderLength/vrecordLength', $headerRaw);
        $fields = [];
        $offset = 32;
        while ($offset < $header['headerLength']) {
            $fb = fread($h, 1);
            if ($fb === "\r" || $fb === "\x0D" || $fb === '') break;
            $rest = fread($h, 31);
            if (strlen($rest) < 31) break;
            $fRaw = $fb . $rest;
            $fieldName = rtrim(substr($fRaw, 0, 11), "\0 \x00");
            $fields[] = [
                'name' => strtoupper($fieldName),
                'type' => substr($fRaw, 11, 1),
                'len'  => ord(substr($fRaw, 16, 1)),
                'dec'  => ord(substr($fRaw, 17, 1))
            ];
            $offset += 32;
        }

        fseek($h, $header['headerLength']);
        $records = [];
        for ($i = 0; $i < $header['recordCount']; $i++) {
            $del = fread($h, 1);
            $row = ['_is_deleted' => ($del === '*')];
            foreach ($fields as $f) {
                $row[$f['name']] = trim(fread($h, $f['len']));
            }
            $records[] = $row;
        }
        fclose($h);
        return [
            'header' => $header,
            'fields' => $fields,
            'records' => $records
        ];
    }

    private function normalizeFoxProStaffName(string $name): string {
        $name = trim($name);
        $name = preg_replace('/^(mr\.|mrs\.|ms\.|miss\.|dr\.|engr\.|syed)\s+/i', '', $name);
        return strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$name));
    }

    private function getFoxProStaffMatchKeys(array $row): array {
        $keys = [];
        $cnic = preg_replace('/[^0-9]/', '', (string)(($row['CCNIC_NO'] ?? '') ?: ($row['CNIC_NO'] ?? '')));
        if (strlen($cnic) >= 13) {
            $keys[] = "CNIC:$cnic";
        }

        $empId = trim((string)($row['EMP_ID'] ?? ''));
        if ($empId !== '') {
            $keys[] = "EMP:$empId";
        }

        $supcode = trim((string)($row['SUPCODE'] ?? ''));
        if ($supcode !== '') {
            $keys[] = "SUP:$supcode";
        }

        $name = $this->normalizeFoxProStaffName((string)($row['NAME'] ?? ''));
        if ($name !== '') {
            $keys[] = "NAME:$name";
        }

        return array_values(array_unique($keys));
    }

    private function getFoxProActiveRosterKeys(?string $rosterPath): array {
        if (!$rosterPath || !file_exists($rosterPath)) {
            return [];
        }

        $parsed = $this->parseDbfFile($rosterPath);
        $keys = [];
        foreach ($parsed['records'] as $row) {
            if (!empty($row['_is_deleted'])) {
                continue;
            }
            foreach ($this->getFoxProStaffMatchKeys($row) as $key) {
                $keys[$key] = true;
            }
        }

        return $keys;
    }

    private function foxProRecordInRoster(array $row, array $activeRosterKeys): bool {
        foreach ($this->getFoxProStaffMatchKeys($row) as $key) {
            if (isset($activeRosterKeys[$key])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Audit and analyze FoxPro staff import (dry-run)
     */
    public function analyzeFoxProStaffImport(int $institutionId, string $dbfPath, array $options = []): array {
        $parsed = $this->parseDbfFile($dbfPath);
        $records = $parsed['records'];
        $activeRosterPath = $options['active_roster_path'] ?? null;
        if (!$activeRosterPath) {
            $candidateRosterPath = dirname($dbfPath) . DIRECTORY_SEPARATOR . 'salary2.DBF';
            if (file_exists($candidateRosterPath)) {
                $activeRosterPath = $candidateRosterPath;
            }
        }
        $activeRosterKeys = $this->getFoxProActiveRosterKeys($activeRosterPath);
        $hasActiveRoster = !empty($activeRosterKeys);

        // Load existing staff users
        $stmt = $this->conn->prepare("
            SELECT u.id, u.username, u.email, u.name, u.phone, u.cnic, u.role, u.designation, u.bank_account, u.staff_status, u.blocked,
                   s.employee_code, s.gross_salary, s.basic_salary, s.disbursement_mode
            FROM users u
            LEFT JOIN staff_salary_structures s ON u.id = s.staff_id AND s.institution_id = u.institution_id
            WHERE u.institution_id = ?
              AND u.role NOT IN ('super_admin', 'admin', 'owner', 'student')
        ");
        if (!$stmt) {
            throw new RuntimeException("Database prepare error: " . $this->conn->error);
        }
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $existingUsers = [];
        while ($r = $res->fetch_assoc()) {
            $existingUsers[] = $r;
        }
        $stmt->close();

        // Index existing users
        $byCnic = [];
        $byCode = [];
        $byPhone = [];
        $byName = [];

        foreach ($existingUsers as $u) {
            $c = preg_replace('/[^0-9]/', '', (string)$u['cnic']);
            $cd = trim($u['employee_code'] ?? '');
            $ph = preg_replace('/[^0-9]/', '', (string)$u['phone']);
            $ph10 = strlen($ph) >= 10 ? substr($ph, -10) : '';
            $nm = strtolower(preg_replace('/[^a-z0-9]/i', '', preg_replace('/^(mr\.|mrs\.|ms\.|dr\.|engr\.|syed)\s+/i', '', trim((string)$u['name']))));

            if (strlen($c) >= 13) $byCnic[$c] = $u;
            if ($cd !== '') $byCode[$cd] = $u;
            if ($ph10 !== '') $byPhone[$ph10] = $u;
            if ($nm !== '') $byName[$nm] = $u;
        }

        // 1. Group by CNIC / EMP_ID to detect within-DBF duplicates & contract renewals
        $groups = [];
        $deletedCount = 0;

        foreach ($records as $r) {
            if ($r['_is_deleted']) {
                $deletedCount++;
                continue;
            }
            $cnicClean = preg_replace('/[^0-9]/', '', (string)(($r['CCNIC_NO'] ?? '') ?: ($r['CNIC_NO'] ?? '')));
            $empId = trim($r['EMP_ID'] ?? '');
            $supcode = trim($r['SUPCODE'] ?? '');

            if (strlen($cnicClean) >= 13) {
                $groupKey = "CNIC:$cnicClean";
            } elseif ($empId !== '') {
                $groupKey = "CODE:$empId";
            } else {
                $groupKey = "SUP:$supcode";
            }

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [];
            }
            $groups[$groupKey][] = $r;
        }

        $duplicateGroups = [];
        $matchedStaff = [];
        $newStaff = [];
        $missingCnic = [];
        $missingCode = [];

        foreach ($groups as $key => $groupRecords) {
            // Sort by DATE_J or SUPCODE descending to get newest/latest record as primary
            usort($groupRecords, function($a, $b) {
                $dateA = preg_replace('/[^0-9]/', '', $a['DATE_J'] ?? '');
                $dateB = preg_replace('/[^0-9]/', '', $b['DATE_J'] ?? '');
                if ($dateA !== $dateB) return strcmp($dateB, $dateA);
                return (int)($b['SUPCODE'] ?? 0) <=> (int)($a['SUPCODE'] ?? 0);
            });

            $primary = $groupRecords[0];
            $allSupcodes = array_map(fn($x) => $x['SUPCODE'], $groupRecords);

            if (count($groupRecords) > 1) {
                $duplicateGroups[] = [
                    'key' => $key,
                    'name' => $primary['NAME'],
                    'records_count' => count($groupRecords),
                    'supcodes' => $allSupcodes,
                    'primary_supcode' => $primary['SUPCODE'],
                    'primary_date_j' => $primary['DATE_J']
                ];
            }

            $cnicClean = preg_replace('/[^0-9]/', '', (string)(($primary['CCNIC_NO'] ?? '') ?: ($primary['CNIC_NO'] ?? '')));
            $empId = trim($primary['EMP_ID'] ?? '');
            $phoneClean = preg_replace('/[^0-9]/', '', (string)($primary['MOBILE_1'] ?? ''));
            $phone10 = strlen($phoneClean) >= 10 ? substr($phoneClean, -10) : '';
            $normN = strtolower(preg_replace('/[^a-z0-9]/i', '', preg_replace('/^(mr\.|mrs\.|ms\.|dr\.|engr\.|syed)\s+/i', '', trim((string)$primary['NAME']))));

            if (strlen($cnicClean) < 13) {
                $missingCnic[] = [
                    'supcode' => $primary['SUPCODE'],
                    'name' => $primary['NAME'],
                    'raw_cnic' => ($primary['CCNIC_NO'] ?? '') ?: ($primary['CNIC_NO'] ?? '')
                ];
            }
            if ($empId === '') {
                $missingCode[] = [
                    'supcode' => $primary['SUPCODE'],
                    'name' => $primary['NAME']
                ];
            }

            // 4-Tier Match against existing users
            $matchedUser = null;
            $matchReason = null;

            if (strlen($cnicClean) >= 13 && isset($byCnic[$cnicClean])) {
                $matchedUser = $byCnic[$cnicClean];
                $matchReason = "CNIC ($cnicClean)";
            } elseif ($empId !== '' && isset($byCode[$empId])) {
                $matchedUser = $byCode[$empId];
                $matchReason = "Employee Code ($empId)";
            } elseif ($phone10 !== '' && isset($byPhone[$phone10])) {
                $matchedUser = $byPhone[$phone10];
                $matchReason = "Phone ($phone10)";
            } elseif ($normN !== '' && isset($byName[$normN])) {
                $cand = $byName[$normN];
                $candCnic = preg_replace('/[^0-9]/', '', (string)$cand['cnic']);
                // Only match by name if user has no conflicting CNIC
                if (!$candCnic || !$cnicClean || $candCnic === $cnicClean) {
                    $matchedUser = $cand;
                    $matchReason = "Normalized Name ($normN)";
                }
            }

            $profileData = [
                'supcode' => $primary['SUPCODE'],
                'associated_supcodes' => $allSupcodes,
                'emp_id' => $empId ?: str_pad($primary['SUPCODE'], 3, '0', STR_PAD_LEFT),
                'name' => $primary['NAME'],
                'father_name' => $primary['F_NAME'] ?? '',
                'cnic' => strlen($cnicClean) >= 13 ? (substr($cnicClean, 0, 5) . '-' . substr($cnicClean, 5, 7) . '-' . substr($cnicClean, 12, 1)) : (($primary['CCNIC_NO'] ?? '') ?: ($primary['CNIC_NO'] ?? '')),
                'phone' => $primary['MOBILE_1'] ?? '',
                'designation' => ($cleanedDesig = DesignationService::cleanName((string)(($primary['DESIG'] ?? '') ?: (($primary['DESIGNATIO'] ?? '') ?: 'Staff Member')))) !== '' ? $cleanedDesig : 'Staff Member',
                'department' => $primary['DEPARTMENT'] ?? '',
                'role' => strtoupper($primary['NATURE'] ?? '') === 'T' ? 'teacher' : 'staff',
                'joining_date' => !empty($primary['DATE_J']) && strlen($primary['DATE_J']) === 8 ? (substr($primary['DATE_J'], 0, 4) . '-' . substr($primary['DATE_J'], 4, 2) . '-' . substr($primary['DATE_J'], 6, 2)) : null,
                'dob' => !empty($primary['BIRTH_DATE']) && strlen($primary['BIRTH_DATE']) === 8 ? (substr($primary['BIRTH_DATE'], 0, 4) . '-' . substr($primary['BIRTH_DATE'], 4, 2) . '-' . substr($primary['BIRTH_DATE'], 6, 2)) : null,
                'gross_salary' => (float)($primary['TOTAL_SAL1'] ?? 0),
                'basic_salary' => (float)($primary['BASIC1'] ?? 0),
                'house_rent' => (float)($primary['HOUSE1'] ?? 0),
                'medical_allowance' => (float)($primary['MEDICAL1'] ?? 0),
                'conveyance_allowance' => (float)($primary['CONV1'] ?? 0),
                'utility_allowance' => (float)($primary['UTILITY1'] ?? 0),
                'eobi' => (float)($primary['EOBI'] ?? 0),
                'sessi' => (float)($primary['SESSI'] ?? 0),
                'pf_ok' => ($primary['PF_OK'] ?? '') === 'T',
                'disbursement_mode' => in_array(ucfirst(strtolower($primary['MODE'] ?? '')), ['Bank', 'Cash', 'Cheque'], true) ? ucfirst(strtolower($primary['MODE'])) : 'Bank',
                'bank_account_no' => $primary['ACC_NO'] ?? '',
                'is_left' => $hasActiveRoster
                    ? !$this->foxProRecordInRoster($primary, $activeRosterKeys)
                    : strtoupper(trim((string)($primary['STATUS'] ?? ''))) === 'L',
                'address' => $primary['ADDRESS'] ?? ''
            ];

            if ($matchedUser) {
                $matchedStaff[] = [
                    'match_reason' => $matchReason,
                    'existing_user_id' => (int)$matchedUser['id'],
                    'existing_user_name' => $matchedUser['name'],
                    'existing_user_role' => $matchedUser['role'],
                    'existing_staff_status' => $matchedUser['staff_status'] ?? 'active',
                    'existing_blocked' => (int)($matchedUser['blocked'] ?? 0),
                    'profile' => $profileData
                ];
            } else {
                $newStaff[] = $profileData;
            }
        }

        $totalAliases = 0;
        foreach ($groups as $g) {
            $totalAliases += count($g); // each SUPCODE in group
            if (!empty($g[0]['EMP_ID'])) {
                $totalAliases++; // emp_id
            }
        }

        $leftStaffCount = 0;
        $activeStaffCount = 0;
        foreach ($matchedStaff as $m) {
            if (($m['existing_staff_status'] ?? '') === 'inactive') {
                // Preserved as inactive
            } elseif (!empty($m['profile']['is_left']) || ($m['existing_staff_status'] ?? '') === 'left') {
                $leftStaffCount++;
            } else {
                $activeStaffCount++;
            }
        }
        foreach ($newStaff as $n) {
            if (!empty($n['is_left'])) {
                $leftStaffCount++;
            } else {
                $activeStaffCount++;
            }
        }

        return [
            'total_dbf_records' => count($records),
            'active_records' => count($records) - $deletedCount,
            'deleted_records' => $deletedCount,
            'unique_individuals' => count($groups),
            'duplicate_renewal_groups' => $duplicateGroups,
            'matched_existing_count' => count($matchedStaff),
            'matched_existing' => $matchedStaff,
            'new_staff_count' => count($newStaff),
            'new_staff' => $newStaff,
            'active_staff_count' => $activeStaffCount,
            'left_staff_count' => $leftStaffCount,
            'active_roster_path' => $hasActiveRoster ? $activeRosterPath : null,
            'missing_cnic_count' => count($missingCnic),
            'missing_cnic' => $missingCnic,
            'missing_code_count' => count($missingCode),
            'missing_code' => $missingCode,
            'salary_structures_to_sync' => count($groups),
            'legacy_aliases_to_persist' => $totalAliases
        ];
    }

    /**
     * Execute FoxPro staff import (transactional)
     */
    public function executeFoxProStaffImport(int $institutionId, string $dbfPath, array $options = []): array {
        $analysis = $this->analyzeFoxProStaffImport($institutionId, $dbfPath, $options);
        if (empty($options['execute'])) {
            $analysis['mode'] = 'dry_run';
            $analysis['executed'] = false;
            $analysis['message'] = 'Dry-run analysis completed. Zero records modified in database.';
            return $analysis;
        }

        $manageTx = !empty($options['manage_transaction']) || !isset($options['manage_transaction']);
        if ($manageTx) {
            $this->conn->begin_transaction();
        }
        try {
            $matchedUpdated = 0;
            $newCreated = 0;
            $salaryStructuresSynced = 0;
            $aliasesPersisted = 0;
            $canonicalDesignationMap = [];

            // Resolve default department for this institution (generic & tenant-safe)
            $defaultDeptId = null;
            $specifiedDeptId = (int)($options['department_id'] ?? ($options['default_department_id'] ?? 0));
            if ($specifiedDeptId > 0) {
                $specStmt = $this->conn->prepare("SELECT id FROM departments WHERE id = ? AND institution_id = ? LIMIT 1");
                if ($specStmt) {
                    $specStmt->bind_param("ii", $specifiedDeptId, $institutionId);
                    $specStmt->execute();
                    $sRow = $specStmt->get_result()->fetch_assoc();
                    $specStmt->close();
                    if ($sRow && !empty($sRow['id'])) {
                        $defaultDeptId = (int)$sRow['id'];
                    }
                }
            }

            if (!$defaultDeptId) {
                $deptStmt = $this->conn->prepare("SELECT id FROM departments WHERE institution_id = ? ORDER BY id ASC LIMIT 1");
                if ($deptStmt) {
                    $deptStmt->bind_param("i", $institutionId);
                    $deptStmt->execute();
                    $dRow = $deptStmt->get_result()->fetch_assoc();
                    $deptStmt->close();
                    if ($dRow && !empty($dRow['id'])) {
                        $defaultDeptId = (int)$dRow['id'];
                    }
                }
            }

            // Load technologies lookup for this default department
            $techLookup = []; // normalized name -> tech_id
            if ($defaultDeptId) {
                $tStmt = $this->conn->prepare("SELECT id, name FROM technologies WHERE dept_id = ?");
                if ($tStmt) {
                    $tStmt->bind_param("i", $defaultDeptId);
                    $tStmt->execute();
                    $tRes = $tStmt->get_result();
                    while ($tr = $tRes->fetch_assoc()) {
                        $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $tr['name']));
                        $techLookup[$norm] = (int)$tr['id'];
                    }
                    $tStmt->close();
                }
            }

            // 1. Process matched existing staff
            $updateUserStmt = $this->conn->prepare("
                UPDATE users SET
                    department_id = CASE WHEN (department_id IS NULL OR department_id = 0) THEN ? ELSE department_id END,
                    employment_type = CASE WHEN (employment_type IS NULL OR employment_type = '' OR employment_type NOT IN ('full_time','part_time','contract')) THEN 'full_time' ELSE employment_type END,
                    staff_status = ?,
                    blocked = ?,
                    cnic = CASE WHEN (cnic IS NULL OR cnic = '') THEN ? ELSE cnic END,
                    phone = CASE WHEN (phone IS NULL OR phone = '') THEN ? ELSE phone END,
                    designation = CASE WHEN (designation IS NULL OR designation = '') THEN ? ELSE designation END,
                    bank_account = CASE WHEN (bank_account IS NULL OR bank_account = '') THEN ? ELSE bank_account END,
                    joining_date = CASE WHEN joining_date IS NULL THEN ? ELSE joining_date END,
                    dob = CASE WHEN dob IS NULL THEN ? ELSE dob END,
                    base_salary = CASE WHEN (base_salary IS NULL OR base_salary = 0) THEN ? ELSE base_salary END
                WHERE id = ? AND institution_id = ?
            ");

            foreach ($analysis['matched_existing'] as $matched) {
                $p = $matched['profile'];
                // Register imported designation in master and resolve to canonical if alias exists
                if (!empty($p['designation'])) {
                    $normDesig = DesignationService::getNormalizedKey($p['designation']);
                    if ($normDesig !== '') {
                        if (!isset($canonicalDesignationMap[$normDesig])) {
                            $resolved = DesignationService::findOrCreate($this->conn, $institutionId, $p['designation'], null, 'imported');
                            $canonicalDesignationMap[$normDesig] = (!empty($resolved['success']) && !empty($resolved['name']))
                                ? $resolved['name']
                                : $p['designation'];
                        }
                        $p['designation'] = $canonicalDesignationMap[$normDesig];
                    }
                }

                $userId = (int)$matched['existing_user_id'];
                $existingStatus = $matched['existing_staff_status'] ?? 'active';
                $existingBlocked = (int)($matched['existing_blocked'] ?? 0);

                if ($existingStatus === 'inactive') {
                    // Do not reclassify a manually inactive staff member during FoxPro sync
                    $matchedStaffStatus = 'inactive';
                    $matchedBlocked = $existingBlocked;
                } elseif (!empty($p['is_left'])) {
                    // FoxPro confirms staff departed -> map to left and blocked
                    $matchedStaffStatus = 'left';
                    $matchedBlocked = 1;
                } elseif ($existingStatus === 'left') {
                    // Do not reactivate a departed staff member unless explicitly restored in ScholarAIMS
                    $matchedStaffStatus = 'left';
                    $matchedBlocked = $existingBlocked;
                } else {
                    $matchedStaffStatus = 'active';
                    $matchedBlocked = 0;
                }

                $updateUserStmt->bind_param(
                    "isissssssdii",
                    $defaultDeptId,
                    $matchedStaffStatus,
                    $matchedBlocked,
                    $p['cnic'],
                    $p['phone'],
                    $p['designation'],
                    $p['bank_account_no'],
                    $p['joining_date'],
                    $p['dob'],
                    $p['gross_salary'],
                    $userId,
                    $institutionId
                );
                $updateUserStmt->execute();
                $matchedUpdated++;

                // Sync salary structure
                $this->configureStaffSalary($institutionId, $userId, [
                    'allow_inactive'       => true,
                    'employee_code'        => $p['emp_id'],
                    'gross_salary'         => $p['gross_salary'],
                    'basic_salary'         => $p['basic_salary'],
                    'house_rent'           => $p['house_rent'],
                    'medical_allowance'    => $p['medical_allowance'],
                    'conveyance_allowance' => $p['conveyance_allowance'],
                    'utility_allowance'    => $p['utility_allowance'],
                    'is_eobi_exempt'       => $p['eobi'] <= 0 ? 1 : 0,
                    'is_sessi_active'      => $p['sessi'] > 0 ? 1 : 0,
                    'sessi_amount'         => $p['sessi'],
                    'is_pf_active'         => $p['pf_ok'] ? 1 : 0,
                    'pf_rate_percent'      => $p['pf_ok'] ? 8.33 : 0.00,
                    'disbursement_mode'    => $p['disbursement_mode'],
                    'bank_account_no'      => $p['bank_account_no'],
                    'status'               => ($matchedStaffStatus === 'active') ? 'active' : 'inactive'
                ]);
                $salaryStructuresSynced++;

                // Persist aliases for matched existing staff
                $supcodes = !empty($p['associated_supcodes']) && is_array($p['associated_supcodes'])
                    ? $p['associated_supcodes']
                    : (!empty($p['supcode']) ? [$p['supcode']] : []);
                $aliasesPersisted += $this->recordStaffLegacyAliases(
                    $institutionId,
                    $userId,
                    $supcodes,
                    $p['supcode'] ?? null,
                    $p['emp_id'] ?? null,
                    'foxpro'
                );

                // Map technology for matched staff
                $rawDept = trim($p['department'] ?? '');
                $normDept = strtolower(preg_replace('/[^a-z0-9]/i', '', $rawDept));
                if (!empty($normDept) && isset($techLookup[$normDept])) {
                    $matchedTechId = $techLookup[$normDept];
                    $insTech = $this->conn->prepare("INSERT IGNORE INTO user_technologies (user_id, technology_id) VALUES (?, ?)");
                    if ($insTech) {
                        $insTech->bind_param("ii", $userId, $matchedTechId);
                        $insTech->execute();
                        $insTech->close();
                    }
                }
            }
            $updateUserStmt->close();

            // 2. Process new staff to create
            $insertUserStmt = $this->conn->prepare("
                INSERT INTO users (
                    institution_id, username, email, name, role, phone, cnic,
                    joining_date, dob, designation, address, bank_account,
                    base_salary, department_id, employment_type, staff_status, blocked, password
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $placeholderHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

            // Fetch existing usernames & emails across the DB to prevent collisions
            $existingUsernames = [];
            $uRes = $this->conn->query("SELECT username, email FROM users");
            while ($row = $uRes->fetch_assoc()) {
                if (!empty($row['username'])) $existingUsernames[strtolower($row['username'])] = true;
                if (!empty($row['email'])) $existingUsernames[strtolower($row['email'])] = true;
            }

            foreach ($analysis['new_staff'] as $p) {
                // Register imported designation in master and resolve to canonical if alias exists
                if (!empty($p['designation'])) {
                    $normDesig = DesignationService::getNormalizedKey($p['designation']);
                    if ($normDesig !== '') {
                        if (!isset($canonicalDesignationMap[$normDesig])) {
                            $resolved = DesignationService::findOrCreate($this->conn, $institutionId, $p['designation'], null, 'imported');
                            $canonicalDesignationMap[$normDesig] = (!empty($resolved['success']) && !empty($resolved['name']))
                                ? $resolved['name']
                                : $p['designation'];
                        }
                        $p['designation'] = $canonicalDesignationMap[$normDesig];
                    }
                }
                $baseUname = 'emp_' . strtolower(preg_replace('/[^a-z0-9_]/i', '', $p['emp_id']));
                if ($baseUname === 'emp_') {
                    $baseUname = 'emp_' . $p['supcode'];
                }
                $uname = $baseUname;
                $counter = 1;
                while (isset($existingUsernames[$uname])) {
                    $uname = $baseUname . '_' . $institutionId . '_' . $counter;
                    $counter++;
                }
                $existingUsernames[$uname] = true;

                $baseEmail = 'emp_' . $p['supcode'] . '_' . $institutionId . '@scholaraims.local';
                $email = $baseEmail;
                $eCounter = 1;
                while (isset($existingUsernames[$email])) {
                    $email = 'emp_' . $p['supcode'] . '_' . $institutionId . '_' . $eCounter . '@scholaraims.local';
                    $eCounter++;
                }
                $existingUsernames[$email] = true;

                $staffStatus = !empty($p['is_left']) ? 'left' : 'active';
                $blocked = !empty($p['is_left']) ? 1 : 0;
                $addr = $p['address'] ?? '';
                $empType = 'full_time';

                $insertUserStmt->bind_param(
                    "isssssssssssdissis",
                    $institutionId,
                    $uname,
                    $email,
                    $p['name'],
                    $p['role'],
                    $p['phone'],
                    $p['cnic'],
                    $p['joining_date'],
                    $p['dob'],
                    $p['designation'],
                    $addr,
                    $p['bank_account_no'],
                    $p['gross_salary'],
                    $defaultDeptId,
                    $empType,
                    $staffStatus,
                    $blocked,
                    $placeholderHash
                );
                $insertUserStmt->execute();
                $newUserId = (int)$this->conn->insert_id;
                $newCreated++;

                // Map technology for newly created staff
                $rawDept = trim($p['department'] ?? '');
                $normDept = strtolower(preg_replace('/[^a-z0-9]/i', '', $rawDept));
                if (!empty($normDept) && isset($techLookup[$normDept])) {
                    $matchedTechId = $techLookup[$normDept];
                    $insTech = $this->conn->prepare("INSERT IGNORE INTO user_technologies (user_id, technology_id) VALUES (?, ?)");
                    if ($insTech) {
                        $insTech->bind_param("ii", $newUserId, $matchedTechId);
                        $insTech->execute();
                        $insTech->close();
                    }
                }

                // Sync salary structure
                $this->configureStaffSalary($institutionId, $newUserId, [
                    'allow_inactive'       => true,
                    'employee_code'        => $p['emp_id'],
                    'gross_salary'         => $p['gross_salary'],
                    'basic_salary'         => $p['basic_salary'],
                    'house_rent'           => $p['house_rent'],
                    'medical_allowance'    => $p['medical_allowance'],
                    'conveyance_allowance' => $p['conveyance_allowance'],
                    'utility_allowance'    => $p['utility_allowance'],
                    'is_eobi_exempt'       => $p['eobi'] <= 0 ? 1 : 0,
                    'is_sessi_active'      => $p['sessi'] > 0 ? 1 : 0,
                    'sessi_amount'         => $p['sessi'],
                    'is_pf_active'         => $p['pf_ok'] ? 1 : 0,
                    'pf_rate_percent'      => $p['pf_ok'] ? 8.33 : 0.00,
                    'disbursement_mode'    => $p['disbursement_mode'],
                    'bank_account_no'      => $p['bank_account_no'],
                    'status'               => $p['is_left'] ? 'inactive' : 'active'
                ]);
                $salaryStructuresSynced++;

                // Persist aliases for newly created staff
                $supcodes = !empty($p['associated_supcodes']) && is_array($p['associated_supcodes'])
                    ? $p['associated_supcodes']
                    : (!empty($p['supcode']) ? [$p['supcode']] : []);
                $aliasesPersisted += $this->recordStaffLegacyAliases(
                    $institutionId,
                    $newUserId,
                    $supcodes,
                    $p['supcode'] ?? null,
                    $p['emp_id'] ?? null,
                    'foxpro'
                );
            }
            $insertUserStmt->close();

            if ($manageTx) {
                $this->conn->commit();
            }

            $analysis['mode'] = 'execute';
            $analysis['executed'] = true;
            $analysis['matched_updated_count'] = $matchedUpdated;
            $analysis['new_created_count'] = $newCreated;
            $analysis['salary_structures_synced_count'] = $salaryStructuresSynced;
            $analysis['aliases_persisted_count'] = $aliasesPersisted;
            $analysis['message'] = "Successfully executed import: $newCreated new staff created, $matchedUpdated existing staff updated, $salaryStructuresSynced salary structures configured, $aliasesPersisted legacy aliases persisted.";
            return $analysis;

        } catch (Throwable $e) {
            if ($manageTx) {
                $this->conn->rollback();
            }
            throw $e;
        }
    }
}
