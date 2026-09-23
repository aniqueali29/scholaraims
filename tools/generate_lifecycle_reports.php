<?php
/**
 * FoxPro Student Admission Lifecycle Reverse-Engineering Generator
 * Generates both JSON and HTML reports in tools/reports/
 */

$jsonReportPath = 'c:/xampp/htdocs/scholaraims/tools/reports/foxpro_admission_lifecycle_analysis.json';
$htmlReportPath = 'c:/xampp/htdocs/scholaraims/tools/reports/foxpro_admission_lifecycle_analysis.html';

// 1. Data compilation
$reportData = [
    "meta" => [
        "title" => "ScholarAIMS — Legacy FoxPro Student Admission Lifecycle Reverse-Engineering & Gap Analysis",
        "generated_at" => date('Y-m-d H:i:s'),
        "source_foxpro_path" => "C:\\Users\\hp\\Desktop\\jinnah",
        "target_scholaraims_path" => "c:\\xampp\\htdocs\\scholaraims",
        "baseline_version" => "v4.2.0 (HEAD at v4.4.0-rc1)",
        "lead_investigator" => "Antigravity Agentic AI (Google DeepMind)",
        "verdict" => "LIFECYCLE DEVELOPMENT MANDATORY BEFORE PRODUCTION MIGRATION"
    ],
    "executive_summary" => [
        "core_verdict" => "ScholarAIMS is CURRENTLY NOT CAPABLE of preserving the full FoxPro admission lifecycle. The current ScholarAIMS schema flattens admission data directly onto the students table, lacks the student_admissions entity, lacks a student_admission_status_history audit engine, and restricts status to a 5-item ENUM that cannot represent cancellation, freeze, transfer, or re-admission. Migrating data now would cause irreversible data loss of 352 cancelled records, 79 re-admissions, 254 technology transfers, 64 direct-to-regular transitions, and all associated refund/audit records.",
        "foxpro_core_architecture" => "In FoxPro, student admission is fundamentally multi-lifecycle, slot-oriented, and transaction-preserving. When an admission is cancelled, payments and history are permanently retained, future targets are zeroed, and refunds are logged in dedicated columns. When a student is re-admitted, a NEW record is created in the new session, while old payments are moved forward into the new record and the old record is de-activated. Technology and shift changes dynamically reallocate roll numbers while carrying forward balances. Vacated slots are tracked via blank name records.",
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
    "foxpro_system_inventory" => [
        "scx_sct_forms" => 415,
        "frx_frt_reports" => 328,
        "dbf_tables" => 81,
        "prg_programs" => 50,
        "vcx_vct_classes" => 93,
        "mnx_mnt_menus" => 19,
        "key_forms_investigated" => [
            "addmition.scx" => "Main student admission and status management form (136 controls, 55 event procedures)",
            "addmition_admin.scx" => "Administrator level admission editing and security unlock form",
            "st_canc.scx" => "Student cancellation and fee balance report generation form",
            "adm.scx" => "Comprehensive admission, fee summary, and refund browser form",
            "creat_old_roll_no.scx" => "Batch roll number regenerator and technology prefix mapper",
            "direct2ndyear.scx" => "Lateral entry / Direct 2nd Year admission and registration form",
            "student_attend_depart.scx" => "Departmental attendance roster generator and Excel exporter",
            "exam_1st_form.scx / exam_3rd_print.scx" => "Board examination registration and fee clearance forms"
        ]
    ],
    "discovered_lifecycle_states" => [
        [
            "state_name" => "Active Regular",
            "foxpro_representation" => "CHECK = .T. AND DELETE = .F. AND EMPTY(DEL_DATE) AND !EMPTY(NAME)",
            "source_form_table" => "addmition.dbf / addmition.scx",
            "enrolled" => true,
            "roll_active" => true,
            "fees_continue" => true,
            "attendance_continues" => true,
            "exams_available" => true,
            "reversibility" => "N/A (Current Active State)",
            "description" => "Standard enrolled student. Receives all scheduled fee installments, appears on daily attendance sheets, eligible for SBTE board examinations."
        ],
        [
            "state_name" => "Admission Cancelled",
            "foxpro_representation" => "DELETE = .T. AND DEL_DATE IS NOT NULL",
            "source_form_table" => "addmition.dbf (chkDelete checkbox, txtDel_daate)",
            "enrolled" => false,
            "roll_active" => false,
            "fees_continue" => false,
            "attendance_continues" => false,
            "exams_available" => false,
            "reversibility" => "RESTRICTED (Administrator role ONLY in Command15::Click)",
            "description" => "Student admission cancelled upon student request, disciplinary action, matric ineligibility, or armed forces recruitment. Record is permanently retained; past payments are kept; future targets are zeroed; refunds are logged in RET_AMOUN1..3. Excluded immediately from attendance and exam queries."
        ],
        [
            "state_name" => "Inactive / Stopped / Frozen",
            "foxpro_representation" => "CHECK = .F. AND DELETE = .F.",
            "source_form_table" => "addmition.dbf (chkCheck checkbox, labeled 'Active')",
            "enrolled" => false,
            "roll_active" => false,
            "fees_continue" => false,
            "attendance_continues" => false,
            "exams_available" => false,
            "reversibility" => "YES (Toggle CHECK = .T. by authorized staff)",
            "description" => "Student stopped attending, suspended, or put admission on hold without formal cancellation. All existing paid transactions remain locked. Can be resumed in the same session or re-admitted in a later session."
        ],
        [
            "state_name" => "Re-Admitted (New Session Entry)",
            "foxpro_representation" => "CONCESSION = 'Re-Adm' in new record; old record has AmountA1..3 = 0 and REM note",
            "source_form_table" => "addmition.dbf (Combo6 Concession, REM narrative linkage)",
            "enrolled" => true,
            "roll_active" => true,
            "fees_continue" => true,
            "attendance_continues" => true,
            "exams_available" => true,
            "reversibility" => "IRREVERSIBLE (Treated as an independent academic record)",
            "description" => "Student who dropped out or froze returning in a subsequent academic year. Assigned a brand-new roll number in the new batch. Past payments are carried forward into installment slots, and the old historical row is deactivated."
        ],
        [
            "state_name" => "Transferred: Technology Change (COT)",
            "foxpro_representation" => "Combo1 technology change -> Roll regenerated; REM contains 'COT' or 'Change of Tech'",
            "source_form_table" => "addmition.scx (Combo1::Valid)",
            "enrolled" => true,
            "roll_active" => true,
            "fees_continue" => true,
            "attendance_continues" => true,
            "exams_available" => true,
            "reversibility" => "RESTRICTED (Requires administrator approval and seat availability in old tech)",
            "description" => "Student changed discipline (e.g. Mechanical to Software). System prompts for roll regeneration, moves student sequence to MAX(st_no)+1 of target department, and retains paid installments."
        ],
        [
            "state_name" => "Transferred: Shift Change",
            "foxpro_representation" => "Combo5 shift change -> Shift letter M<->E; REM contains 'Change of Shift'",
            "source_form_table" => "addmition.scx (Combo5::Valid)",
            "enrolled" => true,
            "roll_active" => true,
            "fees_continue" => true,
            "attendance_continues" => true,
            "exams_available" => true,
            "reversibility" => "RESTRICTED (Requires administrator approval and seat quota)",
            "description" => "Student transferred between Morning and Evening shifts. Prefix changes (e.g. MT -> EMT). Financial credits remain intact."
        ],
        [
            "state_name" => "Transferred: Direct 2nd Year to Regular (COP)",
            "foxpro_representation" => "COR_NO changes D -> R; REM contains 'COP: Direct to Regular'",
            "source_form_table" => "addmition.scx / direct2ndyear.scx",
            "enrolled" => true,
            "roll_active" => true,
            "fees_continue" => true,
            "attendance_continues" => true,
            "exams_available" => true,
            "reversibility" => "NO (Permanent program change)",
            "description" => "Lateral entry student transferring into regular 3-year track (often due to SBTE qualification rules, such as General Science intermediate background). New regular roll assigned, direct slot vacated."
        ],
        [
            "state_name" => "Vacated / Blank Roll Slot",
            "foxpro_representation" => "EMPTY(NAME) OR EMPTY(F_NAME)",
            "source_form_table" => "addmition.dbf / blank_name.frx / Command3 in addmition.scx",
            "enrolled" => false,
            "roll_active" => false,
            "fees_continue" => false,
            "attendance_continues" => false,
            "exams_available" => false,
            "reversibility" => "YES (Slot can be re-allocated to a new applicant)",
            "description" => "A roll number slot preserved in the sequential numbering series where the original student was moved, cancelled, or registered by mistake. Tracked via the dedicated <BLANK ROLL NOS. feature."
        ],
        [
            "state_name" => "Completed / Pass-Out",
            "foxpro_representation" => "CLASS = 'Third Year' AND x_f_r_f_b3 = .T. AND all 3-year fees cleared",
            "source_form_table" => "addmition.dbf / exam_3rd_print.scx / other_fee.dbf",
            "enrolled" => false,
            "roll_active" => false,
            "fees_continue" => false,
            "attendance_continues" => false,
            "exams_available" => true,
            "reversibility" => "PERMANENT",
            "description" => "Student completed all 3 academic years, submitted convocation fee in other_fee.dbf, and cleared final SBTE examination."
        ]
    ],
    "reversibility_matrix" => [
        [
            "action" => "Freeze Admission",
            "can_reverse" => "YES",
            "how_reversed" => "Toggle CHECK back to .T. in admission form",
            "restrictions" => "Only within same academic year. If returning in a later session, requires Re-Admission.",
            "financial_consequence" => "Unpaid future installments remain paused; existing payments stay locked.",
            "academic_consequence" => "Excluded from attendance rosters and SBTE examination forms while frozen.",
            "new_roll_required" => "NO",
            "new_admission_required" => "NO",
            "admin_approval_required" => "YES"
        ],
        [
            "action" => "Resume Admission",
            "can_reverse" => "YES (Can freeze again)",
            "how_reversed" => "Toggle CHECK to .F. if student fails to attend",
            "restrictions" => "Session must still be actively in session.",
            "financial_consequence" => "Installments reactivated; dues become payable.",
            "academic_consequence" => "Restored to attendance rosters and examination registration lists.",
            "new_roll_required" => "NO",
            "new_admission_required" => "NO",
            "admin_approval_required" => "NO (Routine resumption)"
        ],
        [
            "action" => "Cancel Admission",
            "can_reverse" => "RESTRICTED",
            "how_reversed" => "Only user with role 'administrator' can uncheck chkDelete in Command15::Click",
            "restrictions" => "General operators CANNOT reverse cancellation. If refund was issued, refund must be repaid.",
            "financial_consequence" => "Future targets zeroed. Refund issued via RET_AMOUN1..3 and cheque recorded.",
            "academic_consequence" => "Immediately excluded from attendance and Board registration.",
            "new_roll_required" => "NO (If reinstated into same slot before slot re-allocation)",
            "new_admission_required" => "NO (Reinstatement) or YES (If slot reallocated)",
            "admin_approval_required" => "YES (Mandatory Administrator Role)"
        ],
        [
            "action" => "Re-Admission",
            "can_reverse" => "NO",
            "how_reversed" => "Cannot be 'undone'; student has entered a new session",
            "restrictions" => "Must be within SBTE allowable gap (typically within 3 years).",
            "financial_consequence" => "Old payments credited towards new enrollment; fee concession set to 'Re-Adm'.",
            "academic_consequence" => "Resumes 1st Year (or repeating year) under the new academic session curriculum.",
            "new_roll_required" => "YES (New roll generated in new session)",
            "new_admission_required" => "YES (Complete new enrollment row)",
            "admin_approval_required" => "YES (Principal / Director Finance approval)"
        ],
        [
            "action" => "Technology Transfer (COT)",
            "can_reverse" => "RESTRICTED",
            "how_reversed" => "Another COT back to original department",
            "restrictions" => "Target department must have an available seat quota; SBTE board cutoff dates apply.",
            "financial_consequence" => "Fee targets adjust to target department structure; previous payments carry forward.",
            "academic_consequence" => "Transferred to new department timetable, attendance sheets, and practical labs.",
            "new_roll_required" => "YES (New departmental roll number generated)",
            "new_admission_required" => "NO (Row updated in-place)",
            "admin_approval_required" => "YES (Vice Principal / Principal Approval)"
        ],
        [
            "action" => "Shift Transfer",
            "can_reverse" => "YES",
            "how_reversed" => "Reverse shift change via Combo5 in addmition.scx",
            "restrictions" => "Available seat in target shift; fee difference if applicable.",
            "financial_consequence" => "Existing payment credits maintained.",
            "academic_consequence" => "Class timing switches between Morning (8:00 AM) and Evening (1:30 PM).",
            "new_roll_required" => "YES (Prefix changes MT <-> EMT)",
            "new_admission_required" => "NO (Row updated in-place)",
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
            "new_admission_required" => "YES/NO (Direct slot vacated, regular row allotted)",
            "admin_approval_required" => "YES (SBTE eligibility compliance requirement)"
        ],
        [
            "action" => "Dropout / Left Institute",
            "can_reverse" => "NO (Requires Re-Admission to return)",
            "how_reversed" => "Through formal Re-Admission protocol",
            "restrictions" => "Returning after session ends requires fresh enrollment in current session.",
            "financial_consequence" => "Arrears recorded; future vouchers halted.",
            "academic_consequence" => "Attendance terminated; SBTE examination withheld.",
            "new_roll_required" => "YES (Upon return)",
            "new_admission_required" => "YES (Upon return)",
            "admin_approval_required" => "YES"
        ]
    ],
    "financial_consequences" => [
        "paid_fees" => "NEVER deleted or purged in any lifecycle action. Even when admission is deleted (DELETE=.T.), V_NO1..14, AMOUNT1..14, and DATE1..14 remain intact on the DBF row.",
        "future_installments" => "Upon cancellation or dropout, future year targets (AMOUNTA2, AMOUNTA3) are manually zeroed out by administration to prevent false outstanding arrears.",
        "refunds" => "Recorded in RET_AMOUN1, RET_DATE1, RET_CHAL1 (cheque number). The amount is stored as negative in some records (e.g. -3000) or positive in others, representing outbound disbursements from the institution accounts.",
        "transferred_payments" => "In COT and Shift changes, payments stay on the student row. In Re-admissions, the legacy operator physically typed previous payment receipts into the new record's Inst 1 slot and cleared them from the old row.",
        "concessions" => "Concession field values ('None', 'Half', 'Quarter', 'Full', 'Re-Adm') directly set fee targets in Combo6::Valid from fee.dbf lookup rates.",
        "sibling_discounts" => "Over 300 remarks explicitly record 'HF' (Half Fee) based on 'Brother at [Roll No]', approved by Principal/Management."
    ],
    "historical_examples" => [
        [
            "category" => "Re-Admission Across Sessions",
            "student" => "TALHA AHMAD",
            "father" => "MUHAMMAD GHAFOOR",
            "cnic" => "42301-*******-1",
            "old_roll" => "19-DAE-CIT-M-R-105 (Rec #748)",
            "new_roll" => "20-DAE-CIT-M-R-78 (Rec #4426)",
            "old_session" => "2019",
            "new_session" => "2020",
            "technology" => "C I T",
            "financial_treatment" => "2019 Inst 1 payment of Rs. 19,950 (Voucher 3001, 2019-09-26) transferred to 2020 enrollment. 2020 Re-admission payment of Rs. 8,888 recorded on 2020-11-16 (Voucher 0012073). Total 7 installments completed.",
            "remarks" => "Old Rec: '1. Move to 20-DAE-CIT-M-R-78 Re Adm'. New Rec: '1. Came from 19-DAE-CIT-M-R-105 Re Adm'."
        ],
        [
            "category" => "Re-Admission After 3-Year Gap",
            "student" => "ALISHAN",
            "father" => "SHAHID KHAN",
            "cnic" => "Masked",
            "old_roll" => "19-DAE-RAC-M-R-9 (Rec #578)",
            "new_roll" => "22-DAE-RAC-M-R-49 (Rec #6751)",
            "old_session" => "2019",
            "new_session" => "2022",
            "technology" => "R A C T",
            "financial_treatment" => "Original 2019 payment of Rs. 19,950 (Voucher 3008, 2019-09-19) credited in 2022. Resumed with Rs. 9,678 payment on 2023-08-07.",
            "remarks" => "Old Rec: Name cleared, CHECK=F, 'Re-admission New Roll No 22-DAE-RAC-M-R-49'. New Rec: 'Readmission Come From 19-dae-rac-m-r-9 To 22-DAE-RAC-M-R-49'."
        ],
        [
            "category" => "Cancellation with Full Refund",
            "student" => "MUHAMMAD MAAZ",
            "father" => "MUHAMMAD HANIF",
            "cnic" => "Masked",
            "old_roll" => "23-DAE-ELT-E-R-29 (Rec #7408)",
            "new_roll" => "N/A",
            "old_session" => "2023",
            "new_session" => "N/A",
            "technology" => "Electrical (Evening)",
            "financial_treatment" => "Fee refund of Rs. 30,000 disbursed via Cheque #50791049 on 2024-07-03. Recorded in RET_AMOUN1 = 30000, RET_CHAL1 = 000736, RET_DATE1 = 20240703.",
            "remarks" => "Admission Cancell and Fee Refund of Rs.30,000/= due to Matric in Genral Group Ref .Cheq# 50791049 Dated 03-07-2024. DELETE = .T., DEL_DATE = 20240703."
        ],
        [
            "category" => "Cancellation with Policy 50% Refund",
            "student" => "MUHAMMAD ZAEEM NOOR",
            "father" => "NOOR MUHAMMAD",
            "cnic" => "Masked",
            "old_roll" => "25-DAE-MEC-M-R-78 (Rec #8654)",
            "new_roll" => "N/A",
            "old_session" => "2025",
            "new_session" => "N/A",
            "technology" => "Mechanical (Morning)",
            "financial_treatment" => "Refund of Rs. 3,000 (50% tuition within 15 days) issued via Cheque #70167553 on 2025-12-24. RET_AMOUN1 = -3000.",
            "remarks" => "ADMISSION CANCELLED AS PER STUDENT REQUEST & FEE REFUND AS PER REFUND POLICY 50% OF TUITION FEE WITHIN 15 DAYS AMOUNT =3000/- CHEQUE # 70167553 DATED 24-12-2025."
        ],
        [
            "category" => "Technology Transfer (COT) & Slot Reallocation",
            "student" => "MUSHARRAF HUSSAIN -> ABDUL HADI",
            "father" => "TAJAMMUL HUSSAIN / MUHAMMAD NADEEM",
            "cnic" => "Masked",
            "old_roll" => "23-DAE-RAC-M-R-14 (Original)",
            "new_roll" => "23-DAE-CIT-M-R-29 (Target)",
            "old_session" => "2023",
            "new_session" => "2023",
            "technology" => "RACT -> CIT",
            "financial_treatment" => "Musharraf's Rs. 30,000 transferred to CIT. His vacated RACT slot (23-RAC-14, Rec #6864) was assigned to ABDUL HADI who paid fresh Rs. 30,000.",
            "remarks" => "Rec #6864 (Abdul Hadi): 'COT: MUSHARRAF HUSSAIN GONE TO CIT 23-CIT-29'. Rec #6944 (Musharraf): 'CAME FROM RACT TO CIT 23-RAC-14. Admission Cancel: as requested from Student Approved By V.P'."
        ],
        [
            "category" => "Shift Transfer (Evening -> Morning Chain)",
            "student" => "FAIZAN -> AMIR ALI",
            "father" => "Masked",
            "cnic" => "Masked",
            "old_roll" => "20-DAE-MEC-E-R-11 (Evening)",
            "new_roll" => "20-DAE-MEC-M-R-24 (Morning)",
            "old_session" => "2020",
            "new_session" => "2020",
            "technology" => "Mechanical",
            "financial_treatment" => "Faizan moved from Evening to Morning into slot vacated by Muhammad Ashar (who moved to Civil). Amir Ali admitted as new student into Faizan's vacated Evening slot.",
            "remarks" => "Rec #4068: '1. Faizan Moved to 20-DAE-MEC-M-R-24 Change of Shift. Amir ali New admission'. Rec #3829: '1. Muhammad Ashar moved to 20-DAE-Cvl-M-R-45 Change of Tech. 2. Faizan Came from 20-DAE-MEC-E-R-11 Change of Shift'."
        ],
        [
            "category" => "Direct 2nd Year to Regular (COP)",
            "student" => "SYED MUHAMMAD SUBHAN",
            "father" => "Masked",
            "cnic" => "Masked",
            "old_roll" => "22-DAE-RAC-M-D-1 (Direct 2nd Year, Rec #6133)",
            "new_roll" => "22-DAE-RAC-M-R-50 (Regular 1st Year, Rec #6783)",
            "old_session" => "2022",
            "new_session" => "2022",
            "technology" => "R A C T",
            "financial_treatment" => "Initial Rs. 24,000 payment carried forward. Direct slot vacated (name cleared in Rec 6133). Regular slot 50 assigned.",
            "remarks" => "Rec #6133: 'COP: DIRECT TO REGULAR 22-RACT-II-01 TO 22-RACT-50 SYED MUHAMMAD SUBHAN'."
        ]
    ],
    "gap_analysis" => [
        [
            "area" => "Data Model: Student vs Admission Separation",
            "foxpro_capability" => "Supports multiple admissions across sessions/batches for the same human (e.g. 2019 enrollment and 2020 re-admission exist as separate rows).",
            "scholaraims_status" => "FAILED (CRITICAL GAP)",
            "missing_components" => "student_admissions table DOES NOT EXIST. Roll number, session, class, shift, and status are hardcoded as columns on the students table. A student cannot have multiple enrollments.",
            "impact" => "Importing FoxPro re-admissions will either overwrite previous records or create duplicate human student profiles."
        ],
        [
            "area" => "Admission Status Enum & Representation",
            "foxpro_capability" => "Supports Active (CHECK=.T.), Cancelled (DELETE=.T.), Inactive/Stopped (CHECK=.F.), Re-Admitted, Blank/Vacated, Transferred.",
            "scholaraims_status" => "FAILED (CRITICAL GAP)",
            "missing_components" => "students.status is ENUM('active','pending_payment','inactive','suspended','graduated'). No 'cancelled', 'frozen', 'transferred', 're_admitted', or 'dropped_out'.",
            "impact" => "Attempting to insert cancelled or transferred students fails database constraint or silently loses status semantics."
        ],
        [
            "area" => "Lifecycle Audit History",
            "foxpro_capability" => "Tracks edit user (name_e), edit date (date_e), edit time (time_e), deletion date (del_date), and remarks (REM).",
            "scholaraims_status" => "FAILED (CRITICAL GAP)",
            "missing_components" => "student_admission_status_history table DOES NOT EXIST. No status transition log, effective date, previous state, or reason tracking.",
            "impact" => "All audit trail of how, when, and why a student changed status is destroyed."
        ],
        [
            "area" => "Fee Refund & Adjustment Tracking",
            "foxpro_capability" => "Tracks refund amount (ret_amoun1..3), refund date (ret_date1..3), cheque number (ret_chal1..3), and operator notes.",
            "scholaraims_status" => "FAILED (HIGH GAP)",
            "missing_components" => "No refund fields on fee_invoices or fee_payments. Payments only have status enum('captured','voided'). Voiding does not record cheque refund.",
            "impact" => "Rs. 100,000+ in historical refunds issued upon cancellation cannot be represented."
        ],
        [
            "area" => "Roll Number Re-allocation & Vacancy Tracking",
            "foxpro_capability" => "Command3 (<BLANK ROLL NOS.) and blank_name.frx track vacated slots (EMPTY(name)). Vacated slots can be assigned to new applicants.",
            "scholaraims_status" => "PARTIAL GAP",
            "missing_components" => "ScholarAIMS RollNumberService enforces strict sequence and uniqueness without recognizing vacated slot reallocation.",
            "impact" => "Sequencing gaps in legacy data cause roll generator collisions or reject historic vacated slot reassignments."
        ],
        [
            "area" => "Attendance & Examination Gating",
            "foxpro_capability" => "student_attend_depart.scx and exam_3rd_print.scx explicitly filter: WHERE !EMPTY(name) AND delete # .T.",
            "scholaraims_status" => "PARTIAL GAP",
            "missing_components" => "AttendanceService and FeeInvoiceService query WHERE status = 'active'. Since cancelled is not an enum, they would break if status is non-active.",
            "impact" => "Rosters will erroneously include cancelled students if mapped to 'active', or fail if mapped to non-existent status."
        ]
    ],
    "proposed_architecture" => [
        "entity_relationship_design" => "ScholarAIMS must introduce a strict 2-tier model: (1) 'students' represents the permanent physical person/profile (CNIC, Name, Father Name, Contact, DOB). (2) 'student_admissions' represents an academic admission instance (institution_id, student_id, roll_number, session_id, technology_id, shift, entry_year, admission_type, status, cancellation_date, refund details).",
        "new_tables" => [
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
                "refund_amount DECIMAL(10,2) DEFAULT 0.00",
                "refund_date DATE NULL",
                "refund_cheque_no VARCHAR(50) NULL",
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
                "refund_amount DECIMAL(10,2) DEFAULT 0.00",
                "refund_reference VARCHAR(100) NULL",
                "fee_treatment_notes TEXT NULL",
                "changed_by_user_id INT NULL",
                "created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP"
            ]
        ],
        "state_machine" => [
            "active -> frozen" => "Via Freeze Admission dialog. Halts future billing and attendance.",
            "frozen -> active" => "Via Resume Admission dialog. Re-enables attendance and fee generation.",
            "active -> cancelled" => "Via Cancel Admission dialog. Records cancellation date, reason, optional refund cheque.",
            "cancelled -> active" => "RESTRICTED. Only Administrator role via explicit Audit Reinstatement.",
            "active/frozen/dropped -> re_admitted" => "Creates new admission row in target session, links old admission via transferred_to_admission_id, sets status of old admission to re_admitted.",
            "active -> transferred" => "Creates new admission row with new department/shift or updates existing row, creating a status history log."
        ]
    ],
    "migration_impact_and_reconstruction" => [
        "records_requiring_lifecycle_events" => [
            "cancelled_records" => "352 records where DELETE = .T. will be migrated as status = 'cancelled', populating cancellation_date from DEL_DATE, extracting refund cheque numbers into refund_cheque_no, and creating an initial status_history event 'cancel'.",
            "inactive_stopped_records" => "160 records where CHECK = .F. will be migrated as status = 'frozen' or 'dropped_out'.",
            "re_admitted_students" => "79 records identified through 'Re-Adm' concession and remarks links will be matched to their original enrollments, linking student_id across both rows and creating a 're_admit' lifecycle history event.",
            "cot_technology_transfers" => "254 records with COT notes will have old_roll_number preserved and a 'transfer_tech' history event generated.",
            "direct_to_regular_cop" => "64 records with Direct->Regular transitions will have both the vacated Direct slot and active Regular admission linked with a 'transfer_program' history event."
        ]
    ],
    "implementation_roadmap" => [
        "Phase 1: Database Migration & Schema Creation" => "Deploy migrations creating student_admissions, student_admission_status_history, and update students table with tenant foreign keys.",
        "Phase 2: Domain Service Layer Implementation" => "Create StudentAdmissionService.php and AdmissionLifecycleService.php with strict validation, role checks, and event dispatching.",
        "Phase 3: Integration with Fee & Attendance Engines" => "Update AttendanceService.php and FeeInvoiceService.php to query student_admissions with status = 'active' and support fee carries.",
        "Phase 4: Administrative UI & Workflows" => "Implement modal dialogs in student_management views: Change Status (Freeze, Resume, Cancel, Re-admit, Transfer, Refund).",
        "Phase 5: Migration Rehearsal with Full Lifecycle" => "Execute rehearsal in sandbox importing all 9,283 records with full reconstruction of historical lifecycle events."
    ],
    "final_verdict" => [
        "ready_for_production_migration" => false,
        "reason" => "ScholarAIMS cannot currently preserve the FoxPro admission lifecycle. Proceeding with migration now would irrevocably destroy historical cancellation records, refund audits, and re-admission links. Lifecycle data architecture MUST be implemented before final production import."
    ]
];

// Write JSON report
file_put_contents($jsonReportPath, json_encode($reportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "Generated JSON report: $jsonReportPath (" . filesize($jsonReportPath) . " bytes)\n";

// 2. Generate Rich HTML report
ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ScholarAIMS — FoxPro Student Admission Lifecycle Reverse-Engineering</title>
    <style>
        :root {
            --primary: #1e3a8a;
            --primary-light: #3b82f6;
            --primary-dark: #0f172a;
            --success: #059669;
            --warning: #d97706;
            --danger: #dc2626;
            --info: #0284c7;
            --bg: #0f172a;
            --card-bg: #1e293b;
            --card-border: #334155;
            --text: #f8fafc;
            --text-muted: #94a3b8;
            --font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-family);
            background-color: #0b0f19;
            color: var(--text);
            line-height: 1.6;
            padding: 2rem 1rem;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
        }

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
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #ef4444, #f59e0b, #10b981, #3b82f6);
        }

        .badge {
            display: inline-block;
            padding: 0.35rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 1rem;
        }

        .badge-danger { background: rgba(220, 38, 38, 0.2); color: #f87171; border: 1px solid #dc2626; }
        .badge-warning { background: rgba(217, 119, 6, 0.2); color: #fbbf24; border: 1px solid #d97706; }
        .badge-success { background: rgba(5, 150, 105, 0.2); color: #34d399; border: 1px solid #059669; }
        .badge-info { background: rgba(2, 132, 199, 0.2); color: #38bdf8; border: 1px solid #0284c7; }

        h1 { font-size: 2.25rem; font-weight: 800; color: #ffffff; margin-bottom: 0.75rem; }
        h2 { font-size: 1.5rem; font-weight: 700; color: #e2e8f0; margin-top: 2rem; margin-bottom: 1.25rem; border-bottom: 1px solid var(--card-border); padding-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem; }
        h3 { font-size: 1.2rem; font-weight: 600; color: #cbd5e1; margin-top: 1rem; margin-bottom: 0.5rem; }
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

        .grid-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1.5rem 0;
        }

        .stat-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 10px;
            padding: 1.25rem;
            text-align: center;
        }
        .stat-val { font-size: 2rem; font-weight: 800; color: #38bdf8; margin-bottom: 0.25rem; }
        .stat-label { font-size: 0.85rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; }

        .card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.2);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin: 1rem 0 1.5rem 0;
            font-size: 0.95rem;
        }

        th, td {
            padding: 0.85rem 1rem;
            text-align: left;
            border-bottom: 1px solid var(--card-border);
        }

        th {
            background: rgba(15, 23, 42, 0.8);
            color: #94a3b8;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.05em;
        }

        tr:hover td {
            background: rgba(255, 255, 255, 0.02);
        }

        code {
            background: rgba(0, 0, 0, 0.3);
            padding: 0.2rem 0.4rem;
            border-radius: 4px;
            font-family: 'Consolas', monospace;
            font-size: 0.85em;
            color: #38bdf8;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        pre {
            background: #020617;
            padding: 1rem;
            border-radius: 8px;
            border: 1px solid #1e293b;
            overflow-x: auto;
            color: #e2e8f0;
            font-family: 'Consolas', monospace;
            font-size: 0.9rem;
            margin: 1rem 0;
        }

        .flow-diagram {
            background: #090d16;
            border: 1px solid #1e293b;
            border-radius: 10px;
            padding: 1.5rem;
            margin: 1.5rem 0;
            font-family: 'Consolas', monospace;
            color: #a5f3fc;
            white-space: pre;
            overflow-x: auto;
        }

        .status-pill {
            display: inline-block;
            padding: 0.2rem 0.6rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .pill-active { background: #064e3b; color: #6ee7b7; }
        .pill-cancel { background: #7f1d1d; color: #fca5a5; }
        .pill-readm { background: #312e81; color: #c7d2fe; }
        .pill-transfer { background: #701a75; color: #f5d0fe; }
        .pill-frozen { background: #0c4a6e; color: #7dd3fc; }

        .timeline {
            position: relative;
            padding-left: 2rem;
            margin: 1.5rem 0;
        }
        .timeline::before {
            content: '';
            position: absolute;
            left: 7px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--card-border);
        }
        .timeline-item {
            position: relative;
            margin-bottom: 1.5rem;
        }
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -2rem;
            top: 5px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #3b82f6;
            border: 3px solid #0f172a;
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
        <div class="badge badge-danger">MANDATORY PRE-MIGRATION INVESTIGATION</div>
        <h1>FoxPro Student Admission Lifecycle Reverse-Engineering</h1>
        <p>Comprehensive forensic audit of legacy FoxPro ERP (Jinnah Polytechnic Institute) vs ScholarAIMS v4.4-rc1 architecture.</p>
        <div style="font-size: 0.85rem; color: #94a3b8; margin-top: 0.5rem;">
            <span>Source: <code><?= htmlspecialchars($reportData['meta']['source_foxpro_path']) ?></code></span> &bull; 
            <span>Date: <?= $reportData['meta']['generated_at'] ?></span> &bull; 
            <span>Inspector: <?= $reportData['meta']['lead_investigator'] ?></span>
        </div>
    </header>

    <div class="lead-alert">
        <h3>CRITICAL ARCHITECTURAL VERDICT</h3>
        <p><?= htmlspecialchars($reportData['executive_summary']['core_verdict']) ?></p>
    </div>

    <div class="grid-stats">
        <div class="stat-card">
            <div class="stat-val"><?= number_format($reportData['executive_summary']['legacy_statistics']['total_records_analyzed']) ?></div>
            <div class="stat-label">Total DBF Records</div>
        </div>
        <div class="stat-card">
            <div class="stat-val text-danger"><?= number_format($reportData['executive_summary']['legacy_statistics']['cancelled_admissions']) ?></div>
            <div class="stat-label">Cancelled Admissions</div>
        </div>
        <div class="stat-card">
            <div class="stat-val text-info"><?= number_format($reportData['executive_summary']['legacy_statistics']['re_admissions_detected']) ?></div>
            <div class="stat-label">Re-Admissions</div>
        </div>
        <div class="stat-card">
            <div class="stat-val text-warning"><?= number_format($reportData['executive_summary']['legacy_statistics']['technology_transfers_cot']) ?></div>
            <div class="stat-label">Tech Transfers (COT)</div>
        </div>
        <div class="stat-card">
            <div class="stat-val"><?= number_format($reportData['executive_summary']['legacy_statistics']['direct_to_regular_cop']) ?></div>
            <div class="stat-label">Direct &rarr; Regular (COP)</div>
        </div>
        <div class="stat-card">
            <div class="stat-val text-success"><?= number_format($reportData['executive_summary']['legacy_statistics']['refund_transactions_tracked']) ?></div>
            <div class="stat-label">Refund Disbursals</div>
        </div>
    </div>

    <h2>1. Discovered FoxPro Lifecycle States</h2>
    <p>Forensic inspection of <code>addmition.dbf</code>, <code>addmition.scx</code>, and related reports reveals 9 distinct lifecycle states:</p>
    
    <div class="card">
        <table>
            <thead>
                <tr>
                    <th>State Name</th>
                    <th>FoxPro DBF Representation</th>
                    <th>Enrolled</th>
                    <th>Roll Active</th>
                    <th>Fees Continue</th>
                    <th>Attendance</th>
                    <th>Exams</th>
                    <th>Reversibility</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reportData['discovered_lifecycle_states'] as $st): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($st['state_name']) ?></strong></td>
                    <td><code><?= htmlspecialchars($st['foxpro_representation']) ?></code></td>
                    <td><?= $st['enrolled'] ? '<span class="text-success">&check; Yes</span>' : '<span class="text-danger">&cross; No</span>' ?></td>
                    <td><?= $st['roll_active'] ? '<span class="text-success">&check; Yes</span>' : '<span class="text-danger">&cross; No</span>' ?></td>
                    <td><?= $st['fees_continue'] ? '<span class="text-success">&check; Yes</span>' : '<span class="text-danger">&cross; No</span>' ?></td>
                    <td><?= $st['attendance_continues'] ? '<span class="text-success">&check; Yes</span>' : '<span class="text-danger">&cross; No</span>' ?></td>
                    <td><?= $st['exams_available'] ? '<span class="text-success">&check; Yes</span>' : '<span class="text-danger">&cross; No</span>' ?></td>
                    <td><?= htmlspecialchars($st['reversibility']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h2>2. Reverse-Engineering: Admission Freeze & Resume Flow</h2>
    <div class="card">
        <p>In legacy FoxPro, admission freeze was triggered via <strong><code>chkCheck</code></strong> (checkbox labeled <em>Active</em>) in <code>addmition.scx</code>.</p>
        <div class="flow-diagram">
[ACTIVE STUDENT] (CHECK = .T.)
       │
       ▼ (Student requests temporary freeze / stops attending)
[OPERATOR ACTION]
  1. Unchecks 'Active' (CHECK = .F.)
  2. Enters reason in REM (e.g., "Frozen due to medical", "Stopt")
  3. Form displays inactive state; student excluded from daily queries
       │
       ├── Attendance Sheet (student_attend_depart.scx)  ──> EXCLUDED
       ├── SBTE Exam Form (exam_3rd_print.scx)           ──> EXCLUDED
       └── Fee Targets (amounta1..3)                      ──> LOCKED (Dues not deleted)
       │
       ▼ (Student returns in same session)
[RESUME ACTION]
  1. Operator toggles CHECK = .T.
  2. Student immediately restored to active rosters and billing
        </div>
        <p><strong>Note on Cross-Session Freezes:</strong> If a student froze and did not return within the same academic year, FoxPro handled their return not through in-place unfreezing, but through a formal <strong>Re-Admission</strong> in the new academic batch.</p>
    </div>

    <h2>3. Reverse-Engineering: Admission Cancellation & Refunds</h2>
    <div class="card">
        <p>Cancellation is formally modeled in FoxPro with dedicated columns, security gates, and refund tracking:</p>
        <div class="flow-diagram">
[CANCELLATION WORKFLOW]
  1. chkDelete checked (.T.) -> Prompts for mandatory cancellation date (DEL_DATE).
  2. Form displays red banner: "ADMISSION CANCELLED" (Label65).
  3. Security Gate (Command15::Click): 
     IF cc.delete = .T. AND n # "administrator" -> EDITING DISABLED!
  4. Future Fee Targets: amounta2, amounta3 manually zeroed to prevent false arrears.
  5. Past Payments: AMOUNT1..14, V_NO1..14, DATE1..14 PERMANENTLY PRESERVED!
  6. Refund Policy Execution:
     - 50% tuition refund if within 15 days (e.g. Rec #8654)
     - Recorded in RET_AMOUN1 (negative amount), RET_DATE1, RET_CHAL1 (Cheque #).
  7. Reports (st_canc.scx / student1b.frx) query: WHERE delete = .T.
        </div>
    </div>

    <h2>4. Reverse-Engineering: Re-Admission Flow</h2>
    <div class="card">
        <p>Forensic examination of student pairs (e.g., Talha Ahmad, Shameer, Alishan) reveals the exact FoxPro mechanism:</p>
        <div class="flow-diagram">
[PREVIOUS SESSION] (e.g., Session 2019, Roll: 19-CIT-105)
  - Targets zeroed (AmountA1..3 = 0)
  - Remarks: "1. Move to 20-DAE-CIT-M-R-78 Re Adm"
  - Historical payments moved forward; old seat vacated
                 │
                 ▼
[NEW ACADEMIC SESSION] (e.g., Session 2020, Roll: 20-CIT-78)
  - NEW record created in addmition.dbf
  - Concession set to: "Re-Adm"
  - Inst 1: Rs. 19,950 (Voucher 3001, Date: 2019-09-26) -> PREVIOUS PAYMENT CARRIED FORWARD!
  - Inst 2: Rs. 8,888 (Voucher 0012073, Date: 2020-11-16) -> CURRENT SESSION RE-ADMISSION FEE!
  - Remarks: "1. Came from 19-DAE-CIT-M-R-105 Re Adm"
        </div>
    </div>

    <h2>5. Reverse-Engineering: Transfers (COT, Shift, Direct &rarr; Regular)</h2>
    <div class="card">
        <h3>A. Change of Technology (COT)</h3>
        <p>In <code>addmition.scx</code> (Combo1::Valid), selecting a new technology prompts: <em>"Do You Want to Generate New Roll No."</em> If confirmed:</p>
        <pre><code>SELECT * FROM depart WHERE dep = this.value INTO CURSOR ll
REPLACE addmition.symbol WITH ll.symble
CALCULATE MAX(st_no) FOR tech = this.value ... TO b
repl st_no with b + 1
REPLACE addmition.roll_no WITH (substr(year_adm,3,2) + "-DAE-" + symbol + "-" + letter + "-" + cor_no + "-" + STR(st_no))
REPLACE addmition.old_roll_n WITH (substr(year_adm,3,2) + "-" + tech_prefix + "-" + STR(st_no))</code></pre>
        <p>All payments made in the old technology remain on the record. The vacated slot in the former department was frequently re-allotted to a new applicant (e.g. Musharraf Hussain moved to CIT &rarr; Abdul Hadi allotted his vacated 23-RAC-14 slot).</p>

        <h3>B. Direct 2nd Year to Regular (COP)</h3>
        <p>Lateral entry students ineligible for Direct (e.g. general science background instead of pre-engineering) were moved to Regular 1st Year. Their Direct slot was vacated (name blanked), and a new Regular roll number was assigned (e.g. Syed Muhammad Subhan <code>22-RACT-II-01</code> &rarr; <code>22-RACT-50</code>).</p>
    </div>

    <h2>6. Complete Reversibility Matrix</h2>
    <div class="card">
        <table>
            <thead>
                <tr>
                    <th>Action</th>
                    <th>Can Reverse?</th>
                    <th>How Reversed</th>
                    <th>Financial Consequence</th>
                    <th>New Roll?</th>
                    <th>New Row?</th>
                    <th>Admin Approval?</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reportData['reversibility_matrix'] as $rm): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($rm['action']) ?></strong></td>
                    <td><?= $rm['can_reverse'] === 'YES' ? '<span class="text-success">YES</span>' : ($rm['can_reverse'] === 'NO' ? '<span class="text-danger">NO</span>' : '<span class="text-warning">' . htmlspecialchars($rm['can_reverse']) . '</span>') ?></td>
                    <td><?= htmlspecialchars($rm['how_reversed']) ?></td>
                    <td><?= htmlspecialchars($rm['financial_consequence']) ?></td>
                    <td><?= $rm['new_roll_required'] === 'YES' ? 'Yes' : 'No' ?></td>
                    <td><?= $rm['new_admission_required'] === 'YES' ? 'Yes' : 'No' ?></td>
                    <td><?= $rm['admin_approval_required'] === 'YES' ? '<span class="text-danger">Required</span>' : 'Standard' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h2>7. Real Historical Case Studies from DBF</h2>
    <div class="card">
        <?php foreach ($reportData['historical_examples'] as $idx => $ex): ?>
        <div style="background: rgba(15, 23, 42, 0.6); border: 1px solid var(--card-border); border-radius: 8px; padding: 1.25rem; margin-bottom: 1rem;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                <span class="status-pill pill-transfer"><?= htmlspecialchars($ex['category']) ?></span>
                <span style="font-size: 0.85rem; color: #94a3b8;"><?= htmlspecialchars($ex['technology']) ?> &bull; Session <?= htmlspecialchars($ex['old_session']) ?></span>
            </div>
            <div style="font-size: 1.1rem; font-weight: 700; color: #f8fafc; margin-bottom: 0.25rem;">
                <?= htmlspecialchars($ex['student']) ?> <span style="font-weight: 400; font-size: 0.9rem; color: #94a3b8;">s/o <?= htmlspecialchars($ex['father']) ?> (CNIC: <?= htmlspecialchars($ex['cnic']) ?>)</span>
            </div>
            <p style="margin-bottom: 0.5rem;"><strong>Roll Transition:</strong> <code><?= htmlspecialchars($ex['old_roll']) ?></code> &rarr; <code><?= htmlspecialchars($ex['new_roll']) ?></code></p>
            <p style="margin-bottom: 0.5rem;"><strong>Financial Treatment:</strong> <?= htmlspecialchars($ex['financial_consequence'] ?? $ex['financial_treatment']) ?></p>
            <div style="background: #020617; padding: 0.75rem; border-radius: 6px; font-family: monospace; font-size: 0.85rem; color: #e2e8f0;">
                <?= nl2br(htmlspecialchars($ex['remarks'])) ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <h2>8. ScholarAIMS Gap Analysis</h2>
    <div class="card">
        <table>
            <thead>
                <tr>
                    <th>Domain Area</th>
                    <th>Legacy FoxPro Capability</th>
                    <th>ScholarAIMS v4.4 Status</th>
                    <th>Missing Components</th>
                    <th>Risk Impact</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reportData['gap_analysis'] as $gap): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($gap['area']) ?></strong></td>
                    <td><?= htmlspecialchars($gap['foxpro_capability']) ?></td>
                    <td><span class="badge badge-danger"><?= htmlspecialchars($gap['scholaraims_status']) ?></span></td>
                    <td><?= htmlspecialchars($gap['missing_components']) ?></td>
                    <td class="text-danger"><?= htmlspecialchars($gap['impact']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h2>9. Proposed ScholarAIMS Architecture & Data Model</h2>
    <div class="card">
        <p>To support the complete admission lifecycle without destroying historical evidence, ScholarAIMS must implement a 2-tier relational structure separating <strong>Person Profile</strong> from <strong>Academic Admission</strong>:</p>
        
        <h3>New Table: <code>student_admissions</code></h3>
        <pre><code>CREATE TABLE `student_admissions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `roll_number` VARCHAR(50) NOT NULL,
  `old_roll_number` VARCHAR(50) NULL,
  `session_id` INT NOT NULL,
  `department_id` INT NOT NULL,
  `technology_id` INT NULL,
  `class_name` VARCHAR(50) NOT NULL,
  `admission_type` ENUM('regular','direct_2nd_year','repeater') DEFAULT 'regular',
  `shift` ENUM('Morning','Evening','Weekend') DEFAULT 'Morning',
  `status` ENUM('active','frozen','cancelled','transferred','dropped_out','re_admitted','completed') DEFAULT 'active',
  `admission_date` DATE NOT NULL,
  `concession_type` VARCHAR(50) DEFAULT 'None',
  `freeze_date` DATE NULL,
  `expected_resume_date` DATE NULL,
  `cancellation_date` DATE NULL,
  `cancellation_reason` TEXT NULL,
  `refund_amount` DECIMAL(10,2) DEFAULT 0.00,
  `refund_date` DATE NULL,
  `refund_cheque_no` VARCHAR(50) NULL,
  `transferred_to_admission_id` INT NULL,
  `transferred_from_admission_id` INT NULL,
  `is_vacated_slot` TINYINT(1) DEFAULT 0,
  `remarks` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_inst_roll (`institution_id`, `roll_number`),
  INDEX idx_student (`student_id`),
  INDEX idx_status (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;</code></pre>

        <h3>New Table: <code>student_admission_status_history</code></h3>
        <pre><code>CREATE TABLE `student_admission_status_history` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `admission_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `status_before` VARCHAR(50) NOT NULL,
  `status_after` VARCHAR(50) NOT NULL,
  `action_type` ENUM('freeze','resume','cancel','re_admit','transfer_tech','transfer_shift','transfer_program','dropout','reinstate','complete') NOT NULL,
  `effective_date` DATE NOT NULL,
  `reason` VARCHAR(255) NULL,
  `remarks` TEXT NULL,
  `old_roll_number` VARCHAR(50) NULL,
  `new_roll_number` VARCHAR(50) NULL,
  `old_session_id` INT NULL,
  `new_session_id` INT NULL,
  `old_technology_id` INT NULL,
  `new_technology_id` INT NULL,
  `old_shift` VARCHAR(20) NULL,
  `new_shift` VARCHAR(20) NULL,
  `refund_amount` DECIMAL(10,2) DEFAULT 0.00,
  `refund_reference` VARCHAR(100) NULL,
  `fee_treatment_notes` TEXT NULL,
  `changed_by_user_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_admission (`admission_id`),
  INDEX idx_student (`student_id`),
  INDEX idx_action (`action_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;</code></pre>
    </div>

    <h2>10. Recommended Implementation Roadmap</h2>
    <div class="card">
        <div class="timeline">
            <div class="timeline-item">
                <div style="font-weight: 700; color: #38bdf8;">Phase 1: Database Migration & Entity Creation</div>
                <p>Add <code>student_admissions</code> and <code>student_admission_status_history</code> tables to ScholarAIMS database migrations.</p>
            </div>
            <div class="timeline-item">
                <div style="font-weight: 700; color: #38bdf8;">Phase 2: Domain Services Implementation</div>
                <p>Develop <code>StudentAdmissionService.php</code> and <code>AdmissionLifecycleService.php</code> implementing valid state transitions and audit logging.</p>
            </div>
            <div class="timeline-item">
                <div style="font-weight: 700; color: #38bdf8;">Phase 3: Fee & Attendance Engine Integration</div>
                <p>Refactor <code>AttendanceService.php</code>, <code>FeeInvoiceService.php</code>, and <code>ExamResultService.php</code> to query active admissions.</p>
            </div>
            <div class="timeline-item">
                <div style="font-weight: 700; color: #38bdf8;">Phase 4: Admin UI & Dialog Workflows</div>
                <p>Implement interactive modal dialogs for Freeze, Resume, Cancel (with refund), Re-admit, Transfer Tech, and Transfer Shift in ScholarAIMS UI.</p>
            </div>
            <div class="timeline-item">
                <div style="font-weight: 700; color: #38bdf8;">Phase 5: Rehearsal Migration with Historical Event Reconstruction</div>
                <p>Execute sandbox rehearsal importing 9,201 records while creating historical lifecycle events for all 352 cancellations, 79 re-admissions, 254 COTs, and 64 COPs.</p>
            </div>
        </div>
    </div>

</div>
</body>
</html>
<?php
$htmlContent = ob_get_clean();
file_put_contents($htmlReportPath, $htmlContent);
echo "Generated HTML report: $htmlReportPath (" . filesize($htmlReportPath) . " bytes)\n";
