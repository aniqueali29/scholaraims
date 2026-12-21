<?php
// Use the payroll run snapshot for both individual and batch printing.
$payments = [
    'Basic Salary' => $pay['basic_salary'] ?? 0,
    'House Rent Allowance' => $pay['house_rent'] ?? 0,
    'Medical Allowance' => $pay['medical_allowance'] ?? 0,
    'Conveyance Allowance' => $pay['conveyance_allowance'] ?? 0,
    'Utility Allowance' => $pay['utility_allowance'] ?? 0,
    'Evening Allowance' => $pay['evening_allowance'] ?? 0,
    'Special Allowance' => $pay['special_allowance'] ?? 0,
    'Arrears / Period Load' => (float)($pay['arrears'] ?? 0) + (float)($pay['period_load'] ?? 0),
    'Bonus' => $pay['bonus'] ?? 0,
];
$recoveries = [
    'EOBI' => $pay['eobi_employee'] ?? 0,
    'SESSI' => $pay['sessi_amount'] ?? 0,
    'Loan / Advances' => $pay['loan_deduction'] ?? 0,
    'Income Tax' => $pay['income_tax'] ?? 0,
    'Excess Leave' => $pay['excess_leave_deduction'] ?? 0,
    'Provident Fund' => $pay['provident_fund'] ?? 0,
    'Other Deduction' => $pay['other_deductions'] ?? 0,
];
