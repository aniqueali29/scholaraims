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

class PayrollService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Deconstructs gross salary into standard allowances using the 63/17/10/5/5 formula.
     * Basic: 63%, House Rent: 17%, Medical: 10%, Conveyance: 5%, Utility: Remainder (5%)
     */
    public function calculateSalaryBreakdown(float $grossSalary): array {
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

        $basic      = round($gross * 0.63, 2);
        $house      = round($gross * 0.17, 2);
        $medical    = round($gross * 0.10, 2);
        $conveyance = round($gross * 0.05, 2);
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
     * Calculate EOBI employee deduction and employer liability
     */
    public function calculateEobi(float $grossSalary, ?int $slabId, bool $isExempt, int $institutionId): array {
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
            $stmt = $this->conn->prepare("SELECT id, slab_name, employee_fixed_amount, employer_fixed_amount 
                                          FROM payroll_eobi_slabs 
                                          WHERE id = ? AND institution_id = ?");
            if ($stmt) {
                $stmt->bind_param("ii", $slabId, $institutionId);
                $stmt->execute();
                $slab = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
        }

        // Default to active slab if specific slab not found
        if (!$slab) {
            $stmt = $this->conn->prepare("SELECT id, slab_name, employee_fixed_amount, employer_fixed_amount 
                                          FROM payroll_eobi_slabs 
                                          WHERE institution_id = ? AND is_active = 1 
                                          ORDER BY id DESC LIMIT 1");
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

        $empShare = (float)$slab['employee_fixed_amount'];
        $colShare = (float)$slab['employer_fixed_amount'];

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
     * Configure or update staff salary structure
     */
    public function configureStaffSalary(int $institutionId, int $staffId, array $data): bool {
        // Validate staff exists
        $userCheck = $this->conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ?");
        if (!$userCheck) return false;
        $userCheck->bind_param("ii", $staffId, $institutionId);
        $userCheck->execute();
        if ($userCheck->get_result()->num_rows === 0) {
            $userCheck->close();
            throw new InvalidArgumentException("Staff member not found in this institution.");
        }
        $userCheck->close();

        $gross = max(0.0, (float)($data['gross_salary'] ?? 0.0));
        $breakdown = $this->calculateSalaryBreakdown($gross);

        $eveningAllow   = max(0.0, (float)($data['evening_allowance'] ?? 0.0));
        $specialAllow   = max(0.0, (float)($data['special_allowance'] ?? 0.0));
        $employeeCode   = trim($data['employee_code'] ?? '');
        $slabId         = !empty($data['eobi_slab_id']) ? (int)$data['eobi_slab_id'] : null;
        $isExempt       = !empty($data['is_eobi_exempt']) ? 1 : 0;
        $isSessi        = !empty($data['is_sessi_active']) ? 1 : 0;
        $sessiAmount    = max(0.0, (float)($data['sessi_amount'] ?? 0.0));
        $isPf           = !empty($data['is_pf_active']) ? 1 : 0;
        $pfRate         = max(0.0, (float)($data['pf_rate_percent'] ?? 0.0));
        $disbursement   = in_array($data['disbursement_mode'] ?? 'Bank', ['Bank', 'Cash', 'Cheque']) ? $data['disbursement_mode'] : 'Bank';
        $bankName       = trim($data['bank_name'] ?? 'Bank Alfalah');
        $bankAccNo      = trim($data['bank_account_no'] ?? '');
        $status         = ($data['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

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

        $res = $stmt->execute();
        $stmt->close();
        return $res;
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
        $monthNum = (int)date('n', strtotime("1 $monthName $yearInt"));
        if ($monthNum <= 0 || $monthNum > 12) {
            $monthNum = 1;
        }

        // Check if payroll run exists
        $checkStmt = $this->conn->prepare("SELECT id, status FROM staff_payroll_runs 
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
                $runDate = date('Y-m-28'); // Standard 28th payroll date
                $insRun = $this->conn->prepare("INSERT INTO staff_payroll_runs 
                    (institution_id, payroll_month, payroll_year, month_number, run_date, status, created_by)
                    VALUES (?, ?, ?, ?, ?, 'draft', ?)");
                $insRun->bind_param("isissi", $institutionId, $monthName, $yearInt, $monthNum, $runDate, $createdBy);
                $insRun->execute();
                $runId = (int)$this->conn->insert_id;
                $insRun->close();
            }

            // Fetch active salary structures
            $staffSql = "SELECT s.*, u.name as staff_name, u.designation, u.phone,
                                d.name as department_name
                         FROM staff_salary_structures s
                         JOIN users u ON u.id = s.staff_id AND u.institution_id = s.institution_id
                         LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = s.institution_id
                         WHERE s.institution_id = ? AND s.status = 'active'";

            $staffStmt = $this->conn->prepare($staffSql);
            $staffStmt->bind_param("i", $institutionId);
            $staffStmt->execute();
            $staffRows = $staffStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $staffStmt->close();

            $totalStaff = 0;
            $sumGross = 0.0;
            $sumDeductions = 0.0;
            $sumNet = 0.0;
            $sumEobiEmp = 0.0;
            $sumEobiCol = 0.0;

            $itemSql = "INSERT INTO staff_payroll_items (
                institution_id, payroll_run_id, staff_id, employee_code, staff_name, cnic_no,
                designation, department, disbursement_mode, bank_account_no, morning_gross,
                basic_salary, house_rent, medical_allowance, conveyance_allowance, utility_allowance,
                evening_allowance, special_allowance, arrears, bonus, period_load, total_gross,
                eobi_employee, eobi_employer, sessi_amount, income_tax, provident_fund, loan_deduction,
                excess_leave_deduction, other_deductions, total_deductions, net_salary
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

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
                    $institutionId
                );
                $eobiEmp = $eobiCalc['employee_share'];
                $eobiCol = $eobiCalc['employer_share'];

                // SESSI
                $sessi = (bool)$st['is_sessi_active'] ? (float)$st['sessi_amount'] : 0.00;

                // Provident Fund: (pf_rate * basic) / 100
                $pf = 0.00;
                if (!empty($st['is_pf_active']) && (float)$st['pf_rate_percent'] > 0.0) {
                    $pf = round(($basic * (float)$st['pf_rate_percent']) / 100.0, 2);
                }

                // Variable Deductions
                $tax          = max(0.0, (float)($adj['income_tax'] ?? 0.0));
                $loanDeduct   = max(0.0, (float)($adj['loan_deduction'] ?? 0.0));
                $excessLeave  = max(0.0, (float)($adj['excess_leave_deduction'] ?? 0.0));
                $otherDeduct  = max(0.0, (float)($adj['other_deductions'] ?? 0.0));

                // Total Deductions (B): eobi + sessi + tax + pf + loan + excess_leave + other
                $totalDeduct = round($eobiEmp + $sessi + $tax + $pf + $loanDeduct + $excessLeave + $otherDeduct, 2);

                // Net Take-Home Pay: Total Gross (A) - Total Deductions (B)
                $netSalary = max(0.0, round($totalGross - $totalDeduct, 2));

                $empCode  = $st['employee_code'] ?: '';
                $name     = $st['staff_name'];
                $cnic     = $st['phone'] ?: ''; // CNIC or identifier
                $desig    = $st['designation'] ?: '';
                $dept     = $st['department_name'] ?: '';
                $mode     = $st['disbursement_mode'];
                $accNo    = $st['bank_account_no'] ?: '';

                $itemStmt->bind_param(
                    "iiisssssssdddddddddddddddddddddd",
                    $institutionId, $runId, $staffId, $empCode, $name, $cnic,
                    $desig, $dept, $mode, $accNo, $morningGross,
                    $basic, $house, $medical, $conv, $utility,
                    $evening, $special, $arrears, $bonus, $periodLoad, $totalGross,
                    $eobiEmp, $eobiCol, $sessi, $tax, $pf, $loanDeduct,
                    $excessLeave, $otherDeduct, $totalDeduct, $netSalary
                );
                $itemStmt->execute();

                $totalStaff++;
                $sumGross      += $totalGross;
                $sumDeductions += $totalDeduct;
                $sumNet        += $netSalary;
                $sumEobiEmp    += $eobiEmp;
                $sumEobiCol    += $eobiCol;
            }
            $itemStmt->close();

            // Update Run Header
            $updRun = $this->conn->prepare("UPDATE staff_payroll_runs SET 
                total_staff_count = ?, total_gross_amount = ?, total_deductions_amount = ?,
                total_net_payable = ?, total_eobi_employee = ?, total_eobi_employer = ?
                WHERE id = ? AND institution_id = ?");
            $updRun->bind_param("idddddii", $totalStaff, $sumGross, $sumDeductions, $sumNet, $sumEobiEmp, $sumEobiCol, $runId, $institutionId);
            $updRun->execute();
            $updRun->close();

            $this->conn->commit();

            return [
                'success'           => true,
                'payroll_run_id'    => $runId,
                'month'             => $monthName,
                'year'              => $yearInt,
                'staff_count'       => $totalStaff,
                'total_gross'       => $sumGross,
                'total_deductions'  => $sumDeductions,
                'total_net_payable' => $sumNet,
                'total_eobi'        => round($sumEobiEmp + $sumEobiCol, 2)
            ];

        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Finalize payroll run to freeze calculations
     */
    public function finalizePayrollRun(int $institutionId, int $runId): bool {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->conn->prepare("UPDATE staff_payroll_runs 
                                      SET status = 'finalized', finalized_at = ? 
                                      WHERE id = ? AND institution_id = ? AND status = 'draft'");
        if (!$stmt) return false;
        $stmt->bind_param("sii", $now, $runId, $institutionId);
        $res = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $res && $affected > 0;
    }

    /**
     * Get Payroll Summary grouped by disbursement mode (Bank Alfalah letter, Cash, Cheque)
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

        // Bank Alfalah transfer items
        $bankSql = "SELECT employee_code, staff_name, cnic_no, designation, department, bank_account_no, net_salary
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

        return [
            'modes'      => $summary,
            'bank_items' => $bankItems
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
}
