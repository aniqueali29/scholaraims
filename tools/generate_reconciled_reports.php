<?php
/**
 * FoxPro Student Admission Lifecycle Reverse-Engineering & Architecture Reconciliation
 * Generates reconciled JSON and HTML reports in tools/reports/
 */

$jsonReportPath = 'c:/xampp/htdocs/scholaraims/tools/reports/foxpro_admission_lifecycle_analysis.json';
$htmlReportPath = 'c:/xampp/htdocs/scholaraims/tools/reports/foxpro_admission_lifecycle_analysis.html';

$reportData = [
    "meta" => [
        "title" => "ScholarAIMS — Reconciled FoxPro Student Admission Lifecycle & Architectural Blueprint",
        "generated_at" => date('Y-m-d H:i:s'),
        "source_foxpro_path" => "C:\\Users\\hp\\Desktop\\jinnah",
        "target_scholaraims_path" => "c:\\xampp\\htdocs\\scholaraims",
        "baseline_version" => "v4.2.0 (HEAD at v4.4.0-rc1)",
        "lead_investigator" => "Antigravity Agentic AI (Google DeepMind)",
        "verdict" => "LIFECYCLE ARCHITECTURE DEVELOPMENT MANDATORY BEFORE PRODUCTION MIGRATION"
    ],
    "reconciliation_resolution" => [
        "student_admissions_contradiction" => [
            "previous_report" => "student_admissions = 610 rows in backup/restore test",
            "forensic_truth" => "No MySQL table named 'student_admissions' exists in ScholarAIMS. In tools/test_backup_restore.php (lines 121-133), the count 610 was generated via: SELECT COUNT(*) FROM students WHERE admission_form_no != '' OR enrollment_date IS NOT NULL. It was a computed audit metric on the students table, labeled 'Student Admissions', not an independent relational table.",
            "current_production_state" => "ScholarAIMS flattens all academic admission data directly onto the 'students' table (roll_no, class_name, department_id, admission_type, shift, status). A student_management/student_admissions.php web page exists, but it queries 'reg_submissions' (online applicants), not an enrolled admissions table."
        ],
        "check_false_classification" => [
            "total_inactive_records" => 160,
            "confirmed_temporary_freeze" => 0,
            "confirmed_re_admission_source" => 14,
            "confirmed_transferred_or_vacated" => 80,
            "confirmed_cancelled" => 0,
            "confirmed_dropout_left" => 1,
            "administratively_inactive_blank" => 60,
            "administratively_inactive_named" => 4,
            "unknown_inactive" => 1,
            "crucial_finding" => "CHECK = .F. MUST NOT be labeled as 'Freeze'. FoxPro had zero records with a formal freeze string. CHECK = .F. was almost exclusively used when a record slot was vacated due to transfer, re-admission source, or slot reservation. The proposed modern Freeze workflow is a ScholarAIMS Enterprise Enhancement based on legacy operational needs, not a native FoxPro feature."
        ],
        "attendance_behavior_proven" => [
            "query_evidence" => "In student_attend_depart.scx (lines 80-84): SELECT sno,name,f_name,tech,shift,roll_no,old_roll_n... FROM addmition WHERE tech==ALLTRIM(thisform.text1.value) AND year_adm==ALLTRIM(thisform.combo3.value) AND shift==ALLTRIM(thisform.combo2.value) AND !EMPTY(name) AND delete # .T.",
            "cancelled_students" => "Strictly excluded via AND delete # .T.",
            "blank_vacated_students" => "Strictly excluded via AND !EMPTY(name)",
            "check_false_students" => "CHECK was NOT tested in the FoxPro attendance query. However, 140 of the 160 CHECK=.F. records had EMPTY(name) or were transferred, so were excluded via !EMPTY(name). The 4 named CHECK=.F. records technically remained in rosters because FoxPro operators did not filter on CHECK.",
            "transferred_students" => "Old department row was either blanked (excluded) or moved; student appears on target department roster via tech filter."
        ],
        "freeze_resume_correction" => [
            "correction" => "Corrected inverted matrix. In FoxPro: CHECK = .T. was Active, CHECK = .F. was Inactive. FoxPro provided only a raw Active/Inactive checkbox, without a structured Freeze date, expected resume date, or automated fee pause.",
            "classification" => "ScholarAIMS Modern Enhancement (Formal Freeze/Resume engine with freeze_date, expected_resume_date, and billing pause)."
        ],
        "cancellation_vs_readmission" => [
            "foxpro_technical_capability" => "In addmition.scx, an administrator could uncheck chkDelete in Command15::Click.",
            "foxpro_observed_practice" => "In 99.86% of cases (352 of 357), cancellation was permanent. Exactly 5 records had DEL_DATE populated with DELETE=.F., representing rare administrative correction of students transferred across shifts/departments.",
            "scholaraims_rule" => "Cancellation is an irreversible, permanent lifecycle event. No simple 'Undo Cancel' button. Re-entering requires the Re-Admission workflow (creating a new admission record and linking to the previous cancelled admission). Super-administrator reinstatement permitted only for same-day operational error with mandatory audit justification."
        ],
        "refund_architecture" => [
            "limitation" => "FoxPro contains RET_AMOUN1..3, RET_DATE1..3, RET_CHAL1..3, allowing up to 3 distinct refund disbursements per admission. Single refund fields in student_admissions are inadequate.",
            "solution" => "Propose dedicated normalized table: student_admission_refunds with full support for multiple refunds, cheque references, invoice/payment linkages, and approval tracking."
        ],
        "person_vs_admission_vs_transfer" => [
            "same_admission_plus_history_event" => [
                "Technology Transfer (COT) within same session",
                "Shift Transfer (Morning <-> Evening) within same session",
                "Roll Number Correction / Slot Swap",
                "Admission Cancellation",
                "Administrative Dropout / Inactive",
                "Rejoin within same academic enrollment",
                "Freeze / Resume (ScholarAIMS Enhancement)"
            ],
            "new_admission_record_linked_to_previous" => [
                "Re-Admission into another academic session (batch)",
                "Direct 2nd Year -> Regular 1st Year (COP: Curriculum & board intake category shift)",
                "Post-cancellation re-entry in a subsequent batch"
            ]
        ]
    ],
    "executive_summary" => [
        "core_verdict" => "ScholarAIMS is CURRENTLY NOT CAPABLE of preserving the full FoxPro admission lifecycle. The current ScholarAIMS schema flattens admission data directly onto the students table, lacks the student_admissions entity, lacks a student_admission_status_history audit engine, lacks a student_admission_refunds table, and restricts status to a 5-item ENUM that cannot represent cancellation, freeze, transfer, or re-admission. Migrating data now would cause irreversible data loss of 352 cancelled records, 79 re-admissions, 254 technology transfers, 64 direct-to-regular transitions, and all associated refund/audit records.",
        "legacy_statistics" => [
            "total_records_analyzed" => 9283,
            "active_students" => 8771,
            "cancelled_admissions" => 352,
            "inactive_stopped" => 160,
            "re_admissions_detected" => 79,
            "technology_transfers_cot" => 254,
            "shift_transfers" => 59,
            "direct_to_regular_cop" => 64,
            "roll_changes_corrections" => 331,
            "refund_transactions_tracked" => 15,
            "blank_vacated_rolls" => 83
        ]
    ],
    "reversibility_matrix_reconciled" => [
        [
            "action" => "Freeze Admission (ScholarAIMS Enhancement)",
            "can_reverse" => "YES",
            "how_reversed" => "Resume Admission dialog sets status back to 'active'",
            "restrictions" => "Current academic session only; student must resume before session ends.",
            "financial_consequence" => "Unpaid future installments paused; existing payments stay locked.",
            "academic_consequence" => "Excluded from active attendance rosters and examination clearance.",
            "new_roll_required" => "NO",
            "new_admission_required" => "NO (Same admission)",
            "admin_approval_required" => "YES"
        ],
        [
            "action" => "Resume Admission (ScholarAIMS Enhancement)",
            "can_reverse" => "YES (Can freeze again)",
            "how_reversed" => "Freeze Admission dialog",
            "restrictions" => "Session must still be actively running.",
            "financial_consequence" => "Billing reactivated; dues become payable.",
            "academic_consequence" => "Restored to attendance rosters and examination registration lists.",
            "new_roll_required" => "NO",
            "new_admission_required" => "NO (Same admission)",
            "admin_approval_required" => "NO (Routine resumption)"
        ],
        [
            "action" => "Cancel Admission",
            "can_reverse" => "RESTRICTED (Audit Reinstatement Only)",
            "how_reversed" => "Super-Administrator Reinstatement dialog with mandatory audit justification",
            "restrictions" => "General operators CANNOT reverse cancellation. If refund was issued, refund must be recovered.",
            "financial_consequence" => "Future targets zeroed. Refund issued via student_admission_refunds with cheque reference.",
            "academic_consequence" => "Immediately excluded from attendance and Board registration.",
            "new_roll_required" => "NO (If reinstated into same slot before re-allocation)",
            "new_admission_required" => "NO (Reinstatement) or YES (If returning in later batch)",
            "admin_approval_required" => "MANDATORY (Super Admin Role)"
        ],
        [
            "action" => "Re-Admission Across Sessions",
            "can_reverse" => "NO",
            "how_reversed" => "Permanent new session entry; cannot be 'undone'",
            "restrictions" => "Must be within SBTE allowable gap (typically within 3 years).",
            "financial_consequence" => "Prior payments credited towards new enrollment; fee concession set to 'Re-Adm'.",
            "academic_consequence" => "Resumes 1st Year (or repeating year) under the new academic session curriculum.",
            "new_roll_required" => "YES (New roll generated in new session)",
            "new_admission_required" => "YES (Separate student_admissions row linked to prior)",
            "admin_approval_required" => "MANDATORY (Principal / Director Finance)"
        ],
        [
            "action" => "Technology Transfer (COT)",
            "can_reverse" => "RESTRICTED",
            "how_reversed" => "Secondary COT back to original department",
            "restrictions" => "Target department must have an available seat quota; SBTE board cutoff dates apply.",
            "financial_consequence" => "Fee targets adjust to target department structure; previous payments carry forward.",
            "academic_consequence" => "Transferred to new department timetable, attendance sheets, and practical labs.",
            "new_roll_required" => "YES (New departmental roll number generated)",
            "new_admission_required" => "NO (Same admission + history event)",
            "admin_approval_required" => "MANDATORY (Vice Principal / Principal Approval)"
        ],
        [
            "action" => "Shift Transfer",
            "can_reverse" => "YES",
            "how_reversed" => "Secondary shift change via Shift Transfer dialog",
            "restrictions" => "Available seat in target shift; fee difference if applicable.",
            "financial_consequence" => "Existing payment credits maintained.",
            "academic_consequence" => "Class timing switches between Morning and Evening.",
            "new_roll_required" => "YES (Prefix changes MT <-> EMT)",
            "new_admission_required" => "NO (Same admission + history event)",
            "admin_approval_required" => "YES"
        ],
        [
            "action" => "Direct 2nd Year to Regular (COP)",
            "can_reverse" => "NO",
            "how_reversed" => "Permanent academic decision based on board eligibility",
            "restrictions" => "Student forfeits direct 2nd year acceleration and attends full 3-year DAE.",
            "financial_consequence" => "Fee plan converts from 2-year lateral schedule to 3-year regular schedule.",
            "academic_consequence" => "Enrolled in 1st Year curriculum rather than 2nd Year lateral entry.",
            "new_roll_required" => "YES (Regular roll allotted, '-II-' removed)",
            "new_admission_required" => "YES (New regular admission row linked to vacated direct row)",
            "admin_approval_required" => "MANDATORY (SBTE eligibility compliance requirement)"
        ],
        [
            "action" => "Dropout / Left Institute",
            "can_reverse" => "NO (Requires Re-Admission to return)",
            "how_reversed" => "Through formal Re-Admission protocol in active batch",
            "restrictions" => "Returning after session ends requires fresh enrollment in current session.",
            "financial_consequence" => "Arrears recorded; future vouchers halted.",
            "academic_consequence" => "Attendance terminated; SBTE examination withheld.",
            "new_roll_required" => "YES (Upon return in later batch)",
            "new_admission_required" => "YES (Upon return in later batch)",
            "admin_approval_required" => "YES"
        ]
    ],
    "proposed_schema" => [
        "student_admissions" => [
            "id INT AUTO_INCREMENT PRIMARY KEY",
            "institution_id INT NOT NULL",
            "student_id INT NOT NULL (FK -> students.id)",
            "roll_number VARCHAR(50) NOT NULL",
            "old_roll_number VARCHAR(50) NULL",
            "session_id INT NOT NULL (FK -> academic_sessions.id)",
            "department_id INT NOT NULL",
            "technology_id INT NULL",
            "class_name VARCHAR(50) NOT NULL",
            "admission_type ENUM('regular','direct_2nd_year','repeater') DEFAULT 'regular'",
            "shift ENUM('Morning','Evening','Weekend') DEFAULT 'Morning'",
            "status ENUM('active','frozen','cancelled','transferred','dropped_out','re_admitted','completed') DEFAULT 'active'",
            "admission_date DATE NOT NULL",
            "concession_type VARCHAR(50) DEFAULT 'None'",
            "freeze_date DATE NULL",
            "expected_resume_date DATE NULL",
            "cancellation_date DATE NULL",
            "cancellation_reason TEXT NULL",
            "transferred_to_admission_id INT NULL",
            "transferred_from_admission_id INT NULL",
            "is_vacated_slot TINYINT(1) DEFAULT 0",
            "remarks TEXT NULL",
            "created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP",
            "updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
        ],
        "student_admission_status_history" => [
            "id INT AUTO_INCREMENT PRIMARY KEY",
            "institution_id INT NOT NULL",
            "admission_id INT NOT NULL (FK -> student_admissions.id)",
            "student_id INT NOT NULL (FK -> students.id)",
            "status_before VARCHAR(50) NOT NULL",
            "status_after VARCHAR(50) NOT NULL",
            "action_type ENUM('freeze','resume','cancel','re_admit','transfer_tech','transfer_shift','transfer_program','dropout','reinstate','complete') NOT NULL",
            "effective_date DATE NOT NULL",
            "reason VARCHAR(255) NULL",
            "remarks TEXT NULL",
            "old_roll_number VARCHAR(50) NULL",
            "new_roll_number VARCHAR(50) NULL",
            "old_session_id INT NULL",
            "new_session_id INT NULL",
            "old_technology_id INT NULL",
            "new_technology_id INT NULL",
            "old_shift VARCHAR(20) NULL",
            "new_shift VARCHAR(20) NULL",
            "changed_by_user_id INT NULL",
            "created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP"
        ],
        "student_admission_refunds" => [
            "id INT AUTO_INCREMENT PRIMARY KEY",
            "institution_id INT NOT NULL",
            "student_id INT NOT NULL (FK -> students.id)",
            "admission_id INT NOT NULL (FK -> student_admissions.id)",
            "payment_id INT NULL (FK -> fee_payments.id)",
            "invoice_id INT NULL (FK -> fee_invoices.id)",
            "amount DECIMAL(10,2) NOT NULL",
            "refund_date DATE NOT NULL",
            "refund_method ENUM('cheque','cash','bank_transfer') DEFAULT 'cheque'",
            "reference_no VARCHAR(100) NULL (Cheque # or Bank Ref)",
            "reason TEXT NULL",
            "legacy_source VARCHAR(50) NULL (e.g., RET_AMOUN1)",
            "legacy_record_no INT NULL",
            "approved_by_user_id INT NULL",
            "created_by_user_id INT NULL",
            "created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP",
            "updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
        ]
    ]
];

// Write JSON
file_put_contents($jsonReportPath, json_encode($reportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "Saved reconciled JSON report: $jsonReportPath (" . filesize($jsonReportPath) . " bytes)\n";

// Write HTML
ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ScholarAIMS — Reconciled Admission Lifecycle & Architectural Blueprint</title>
    <style>
        :root {
            --primary: #1e3a8a;
            --primary-light: #3b82f6;
            --success: #059669;
            --warning: #d97706;
            --danger: #dc2626;
            --info: #0284c7;
            --bg: #0b0f19;
            --card-bg: #1e293b;
            --card-border: #334155;
            --text: #f8fafc;
            --text-muted: #94a3b8;
            --font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: var(--font-family); background-color: var(--bg); color: var(--text); line-height: 1.6; padding: 2rem 1rem; }
        .container { max-width: 1400px; margin: 0 auto; }

        header {
            background: linear-gradient(135deg, #1e1b4b 0%, #0f172a 100%);
            border: 1px solid #3730a3;
            border-radius: 12px;
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5);
            position: relative;
            overflow: hidden;
        }

        header::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; height: 4px;
            background: linear-gradient(90deg, #ef4444, #f59e0b, #10b981, #3b82f6);
        }

        .badge {
            display: inline-block; padding: 0.35rem 0.75rem; border-radius: 9999px;
            font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 1rem;
        }
        .badge-danger { background: rgba(220, 38, 38, 0.2); color: #f87171; border: 1px solid #dc2626; }
        .badge-warning { background: rgba(217, 119, 6, 0.2); color: #fbbf24; border: 1px solid #d97706; }
        .badge-success { background: rgba(5, 150, 105, 0.2); color: #34d399; border: 1px solid #059669; }
        .badge-info { background: rgba(2, 132, 199, 0.2); color: #38bdf8; border: 1px solid #0284c7; }

        h1 { font-size: 2.25rem; font-weight: 800; color: #ffffff; margin-bottom: 0.75rem; }
        h2 { font-size: 1.45rem; font-weight: 700; color: #e2e8f0; margin-top: 2rem; margin-bottom: 1.25rem; border-bottom: 1px solid var(--card-border); padding-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem; }
        h3 { font-size: 1.15rem; font-weight: 600; color: #cbd5e1; margin-top: 1rem; margin-bottom: 0.5rem; }
        p { color: var(--text-muted); margin-bottom: 1rem; }

        .lead-alert {
            background: rgba(220, 38, 38, 0.15);
            border: 2px solid #ef4444;
            border-radius: 10px;
            padding: 1.5rem;
            margin: 1.5rem 0;
        }
        .lead-alert h3 { color: #fca5a5; font-size: 1.25rem; margin-top: 0; }
        .lead-alert p { color: #fecaca; margin-bottom: 0; font-size: 1.05rem; }

        .card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.2);
        }

        table { width: 100%; border-collapse: collapse; margin: 1rem 0 1.5rem 0; font-size: 0.95rem; }
        th, td { padding: 0.85rem 1rem; text-align: left; border-bottom: 1px solid var(--card-border); }
        th { background: rgba(15, 23, 42, 0.8); color: #94a3b8; font-weight: 600; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.05em; }
        tr:hover td { background: rgba(255, 255, 255, 0.02); }

        code {
            background: rgba(0, 0, 0, 0.3); padding: 0.2rem 0.4rem; border-radius: 4px;
            font-family: 'Consolas', monospace; font-size: 0.85em; color: #38bdf8; border: 1px solid rgba(255, 255, 255, 0.1);
        }
        pre {
            background: #020617; padding: 1rem; border-radius: 8px; border: 1px solid #1e293b;
            overflow-x: auto; color: #e2e8f0; font-family: 'Consolas', monospace; font-size: 0.9rem; margin: 1rem 0;
        }

        .flow-box {
            background: #090d16; border: 1px solid #1e293b; border-radius: 10px;
            padding: 1.25rem; margin: 1rem 0; font-family: 'Consolas', monospace; color: #a5f3fc; white-space: pre; overflow-x: auto;
        }

        .text-success { color: #34d399; }
        .text-danger { color: #f87171; }
        .text-warning { color: #fbbf24; }
        .text-info { color: #38bdf8; }
    </style>
</head>
<body>
<div class="container">

    <header>
        <div class="badge badge-warning">RECONCILED ARCHITECTURAL BLUEPRINT</div>
        <h1>ScholarAIMS — Reconciled Admission Lifecycle Architecture</h1>
        <p>Resolution of schema contradictions, CHECK=.F. classification, attendance logic proof, and normalized refund data model.</p>
        <div style="font-size: 0.85rem; color: #94a3b8; margin-top: 0.5rem;">
            <span>Source: <code><?= htmlspecialchars($reportData['meta']['source_foxpro_path']) ?></code></span> &bull; 
            <span>Date: <?= $reportData['meta']['generated_at'] ?></span> &bull; 
            <span>Status: <strong>No Live DB Changes / Pre-Implementation Alignment</strong></span>
        </div>
    </header>

    <div class="lead-alert">
        <h3>ARCHITECTURAL VERDICT CONFIRMED</h3>
        <p><?= htmlspecialchars($reportData['executive_summary']['core_verdict']) ?></p>
    </div>

    <h2>1. Resolution of the "student_admissions" Contradiction</h2>
    <div class="card">
        <h3>The Contradiction Explained:</h3>
        <p>An earlier production backup/restore drill reported <code>student_admissions = 610 rows</code>. However, forensic inspection of <code>tools/test_backup_restore.php</code> reveals line 121:</p>
        <pre><code>// tools/test_backup_restore.php (lines 121-133)
$resPAdm = $conn->query("SELECT COUNT(*) FROM `$prodDb`.`students` WHERE admission_form_no != '' OR enrollment_date IS NOT NULL");
$cntPAdm = (int)$resPAdm->fetch_row()[0]; // Evaluates to exactly 610!
$countsReport['student_admissions'] = [ 'production' => $cntPAdm, 'restored' => $cntRAdm ];</code></pre>
        <p><strong>Conclusion:</strong> There is <strong>NO</strong> MySQL table named <code>student_admissions</code> in ScholarAIMS. The count of 610 was a <em>computed audit metric</em> checking how many rows in the <code>students</code> table had an admission form number or enrollment date.</p>
        <p>ScholarAIMS currently flattens all academic admission data (<code>roll_no</code>, <code>class_name</code>, <code>department_id</code>, <code>admission_type</code>, <code>shift</code>, <code>status</code>) directly onto the physical person record (<code>students</code>). A web controller <code>student_management/student_admissions.php</code> exists, but it reviews online applicant submissions (<code>reg_submissions</code>), not enrolled admissions.</p>
    </div>

    <h2>2. Forensic Classification of all 160 CHECK != 'T' Records</h2>
    <div class="card">
        <p>FoxPro did <strong>NOT</strong> have a formal freeze status string. Automatic labeling of <code>CHECK = .F.</code> as "Frozen" is incorrect. Here is the rigorous forensic breakdown of all 160 non-active records in <code>addmition.dbf</code>:</p>
        <table>
            <thead>
                <tr>
                    <th>Classified Category</th>
                    <th>Count</th>
                    <th>Forensic DBF Evidence</th>
                    <th>Observed Operational Meaning</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>Confirmed Re-Admission Source</strong></td>
                    <td>14</td>
                    <td>REM notes: <code>Moved to [new roll] Re Adm</code>, targets zeroed</td>
                    <td>Old session row vacated when student re-admitted in a later session.</td>
                </tr>
                <tr>
                    <td><strong>Confirmed Transferred / Vacated</strong></td>
                    <td>80</td>
                    <td>REM notes: <code>COT</code>, <code>COP</code>, <code>Change of Shift</code></td>
                    <td>Student transferred to another department/shift; slot vacated or test draft.</td>
                </tr>
                <tr>
                    <td><strong>Administratively Inactive (Blank)</strong></td>
                    <td>60</td>
                    <td><code>EMPTY(NAME) AND EMPTY(F_NAME)</code></td>
                    <td>Un-allotted slot or permanently withdrawn applicant with cleared name.</td>
                </tr>
                <tr>
                    <td><strong>Administratively Inactive (Named)</strong></td>
                    <td>4</td>
                    <td>Name populated, no cancel flag (e.g. <code>ABCD</code>, <code>ZEESHAN AHMED</code>)</td>
                    <td>Only 4 named records in the entire 9,283 database had CHECK=F.</td>
                </tr>
                <tr>
                    <td><strong>Confirmed Dropout / Left</strong></td>
                    <td>1</td>
                    <td>REM notes: <code>belongs to RACT... roll left blank</code></td>
                    <td>Roll number correction / vacated slot.</td>
                </tr>
                <tr>
                    <td><strong>Confirmed Temporary Freeze</strong></td>
                    <td><strong>0</strong></td>
                    <td>Zero records contain freeze narrative or freeze date</td>
                    <td><strong>FoxPro had NO formal freeze feature.</strong></td>
                </tr>
                <tr>
                    <td><strong>Unknown Inactive</strong></td>
                    <td>1</td>
                    <td>Rec #3727 (Empty name, legacy draft)</td>
                    <td>Corrupted or incomplete draft row.</td>
                </tr>
            </tbody>
        </table>
        <p><strong>Takeaway:</strong> <code>CHECK = .F.</code> in FoxPro was an administrative deactivation/slot vacancy flag, not a freeze workflow. The proposed ScholarAIMS "Admission Freeze" workflow is a <strong>ScholarAIMS Enterprise Modernization Feature</strong>, not a legacy feature.</p>
    </div>

    <h2>3. Code Proof: Exact Attendance Roster Behavior</h2>
    <div class="card">
        <p>In <code>student_attend_depart.scx</code> (lines 80-84), the query that generates departmental attendance sheets and Excel exports is:</p>
        <pre><code>SELECT sno,name,f_name,tech,shift,roll_no,old_roll_n,INT(VAL(substr(roll_no,16))) as d,year_adm,contact,course 
FROM addmition 
WHERE tech==ALLTRIM(thisform.text1.value) 
  AND year_adm==ALLTRIM(thisform.combo3.value) 
  AND shift==ALLTRIM(thisform.combo2.value) 
  AND !EMPTY(name) 
  AND delete # .T. 
ORDER BY d INTO CURSOR tk</code></pre>
        <h3>Roster Gating Rules:</h3>
        <ul style="margin-left: 1.5rem; color: var(--text-muted);">
            <li><strong>Cancelled Students (<code>delete = .T.</code>):</strong> Strictly excluded via <code>AND delete # .T.</code>.</li>
            <li><strong>Blank / Vacated Slots (<code>EMPTY(name)</code>):</strong> Strictly excluded via <code>AND !EMPTY(name)</code>.</li>
            <li><strong>Transferred Students:</strong> Old slot (if vacated/blanked) excluded by <code>!EMPTY(name)</code>. Active record in new department included via target <code>tech</code>.</li>
            <li><strong><code>CHECK = .F.</code> Students:</strong> <code>CHECK</code> is <strong>NOT</strong> tested in the attendance query! However, 154 of the 160 <code>CHECK=.F.</code> records had blank names or were re-admission sources, so were excluded via <code>!EMPTY(name)</code>. The 4 named <code>CHECK=.F.</code> records were technically included in attendance rosters because FoxPro operators did not filter on <code>CHECK</code>.</li>
        </ul>
    </div>

    <h2>4. Cancellation vs Re-Admission: Business Practice vs Technical Permission</h2>
    <div class="card">
        <h3>Forensic Verification:</h3>
        <p>In <code>addmition.scx</code>, an administrator technically possessed the UI ability to uncheck <code>chkDelete</code>. However, an exhaustive query of all 9,283 records in <code>addmition.dbf</code> reveals:</p>
        <ul style="margin-left: 1.5rem; color: var(--text-muted); margin-bottom: 1rem;">
            <li><strong>352 records</strong> currently have <code>DELETE = .T.</code> and are permanently cancelled.</li>
            <li>Only <strong>5 records</strong> in the entire database history have <code>DEL_DATE</code> populated with <code>DELETE = .F.</code> (e.g. Rec #7707 Moiz COT to CIT, Rec #8728 Amanullah shift change). In all 5 cases, the un-cancelling occurred because the student transferred departments or shifts, not a casual undo.</li>
        </ul>
        <h3>ScholarAIMS Architectural Recommendation:</h3>
        <p><strong>Cancellation must be an IRREVERSIBLE, permanent lifecycle event.</strong></p>
        <p>There should be <strong>NO</strong> simple "Undo Cancel" button in the standard user interface. If a cancelled student returns, they must be processed through the <strong>Re-Admission workflow</strong> (which creates a new admission record and establishes a parent-child link to the cancelled record). For rare same-day operator errors, only a Super-Administrator with a mandatory audit log entry may execute an "Administrative Reinstatement".</p>
    </div>

    <h2>5. Normalized Multiple-Refund Architecture</h2>
    <div class="card">
        <p>FoxPro supports <code>RET_AMOUN1..3</code>, <code>RET_DATE1..3</code>, and <code>RET_CHAL1..3</code>, enabling up to 3 separate refund events per admission. Storing a single refund column in <code>student_admissions</code> is inadequate.</p>
        <p>ScholarAIMS currently has <strong>zero refund tables</strong>. We propose the normalized table <strong><code>student_admission_refunds</code></strong>:</p>
        <pre><code>CREATE TABLE `student_admission_refunds` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `admission_id` INT NOT NULL,
  `payment_id` INT NULL,
  `invoice_id` INT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `refund_date` DATE NOT NULL,
  `refund_method` ENUM('cheque','cash','bank_transfer') DEFAULT 'cheque',
  `reference_no` VARCHAR(100) NULL COMMENT 'Cheque # or Bank Ref',
  `reason` TEXT NULL,
  `legacy_source` VARCHAR(50) NULL COMMENT 'e.g. RET_AMOUN1',
  `legacy_record_no` INT NULL,
  `approved_by_user_id` INT NULL,
  `created_by_user_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_admission (`admission_id`),
  INDEX idx_student (`student_id`),
  INDEX idx_refund_date (`refund_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;</code></pre>
    </div>

    <h2>6. Relational Model: Person vs Admission vs Lifecycle Events</h2>
    <div class="card">
        <p>To avoid creating unnecessary duplicate admissions while preserving academic integrity, operations are partitioned into two distinct categories:</p>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-top: 1rem;">
            <div style="background: #020617; border: 1px solid var(--card-border); border-radius: 8px; padding: 1.25rem;">
                <h3 style="color: #38bdf8; margin-top: 0;">A. Same Admission + History Event</h3>
                <p style="font-size: 0.9rem;">Updates existing <code>student_admissions</code> row and inserts an audit log into <code>student_admission_status_history</code>:</p>
                <ul style="font-size: 0.85rem; color: #cbd5e1; margin-left: 1.25rem;">
                    <li><strong>Technology Transfer (COT):</strong> Updates <code>technology_id</code> and <code>roll_number</code> in-place; stores old roll in <code>old_roll_number</code>.</li>
                    <li><strong>Shift Transfer:</strong> Updates <code>shift</code> (Morning &harr; Evening) and roll prefix.</li>
                    <li><strong>Roll Number Correction:</strong> Typo or slot swap fix; logs previous roll.</li>
                    <li><strong>Admission Cancellation:</strong> Status becomes <code>cancelled</code>; logs <code>cancellation_date</code> and issues refund via <code>student_admission_refunds</code>.</li>
                    <li><strong>Dropout / Inactive:</strong> Status becomes <code>dropped_out</code>.</li>
                    <li><strong>Rejoin within Same Enrollment:</strong> Restores status to <code>active</code>.</li>
                    <li><strong>Freeze / Resume:</strong> Sets status <code>frozen</code> &harr; <code>active</code>.</li>
                </ul>
            </div>

            <div style="background: #020617; border: 1px solid var(--card-border); border-radius: 8px; padding: 1.25rem;">
                <h3 style="color: #a855f7; margin-top: 0;">B. New Admission Record (Linked)</h3>
                <p style="font-size: 0.9rem;">Creates a brand-new row in <code>student_admissions</code> linked to the prior row via <code>transferred_from_admission_id</code>:</p>
                <ul style="font-size: 0.85rem; color: #cbd5e1; margin-left: 1.25rem;">
                    <li><strong>Re-Admission Across Sessions:</strong> Student re-enters in a later academic session batch. Prior admission marked <code>re_admitted</code>; new admission created in current session.</li>
                    <li><strong>Direct 2nd Year &rarr; Regular 1st Year (COP):</strong> Curriculum and board intake category shift. Direct 2nd Year 2-year intake row is vacated; new 3-year Regular intake row is created.</li>
                    <li><strong>Post-Cancellation Re-Entry:</strong> Student who cancelled in a prior year reapplies in a subsequent batch.</li>
                </ul>
            </div>
        </div>
    </div>

    <h2>7. Reconciled Reversibility Matrix</h2>
    <div class="card">
        <table>
            <thead>
                <tr>
                    <th>Action</th>
                    <th>Can Reverse?</th>
                    <th>How Reversed</th>
                    <th>Model Impact</th>
                    <th>New Roll?</th>
                    <th>Admin Approval?</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reportData['reversibility_matrix_reconciled'] as $rm): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($rm['action']) ?></strong></td>
                    <td><?= $rm['can_reverse'] === 'YES' ? '<span class="text-success">YES</span>' : ($rm['can_reverse'] === 'NO' ? '<span class="text-danger">NO</span>' : '<span class="text-warning">' . htmlspecialchars($rm['can_reverse']) . '</span>') ?></td>
                    <td><?= htmlspecialchars($rm['how_reversed']) ?></td>
                    <td><code><?= htmlspecialchars($rm['new_admission_required']) ?></code></td>
                    <td><?= $rm['new_roll_required'] === 'YES' ? 'Yes' : 'No' ?></td>
                    <td><?= $rm['admin_approval_required'] === 'MANDATORY' ? '<span class="text-danger">Mandatory</span>' : ($rm['admin_approval_required'] === 'YES' ? '<span class="text-warning">Yes</span>' : 'Standard') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</div>
</body>
</html>
<?php
$htmlContent = ob_get_clean();
file_put_contents($htmlReportPath, $htmlContent);
echo "Saved reconciled HTML report: $htmlReportPath (" . filesize($htmlReportPath) . " bytes)\n";
