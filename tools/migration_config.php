<?php
/**
 * ScholarAIMS - FoxPro to ScholarAIMS Master Migration Mapping Configuration
 * 
 * Defines explicit mappings for sessions, technologies, departments, shifts,
 * classes, admission types, fee heads, and lateral entry installment rules.
 * 
 * This file replaces hardcoded guesses throughout the migration pipeline.
 */

return [
    /**
     * Target Multi-Tenant Institution Scope
     */
    'target_institution_id' => 1,

    /**
     * Source FoxPro Directory
     */
    'source_directory' => 'C:\\Users\\hp\\Desktop\\jinnah',

    /**
     * Academic Sessions Mapping
     * 
     * In FoxPro, admissions and fees reference calendar admission years:
     * 2017, 2018, 2019, 2020, 2021, 2022, 2023, 2024, 2025, 2026.
     * 
     * Source data proof:
     * - FoxPro 2025 has TERM = "2025 - 2026" -> ScholarAIMS "2025-2026" (ID 1, is_active = 1)
     * - FoxPro 2026 has TERM = "2026 - 2027" -> ScholarAIMS "2026-2027" (ID 3, is_active = 0)
     * - Historical sessions 2017-2024 must be created as is_active = 0.
     * 
     * Direct 2nd Year tags ('2019 II', '2020 II', '2021-II', '2022-II', '2023-II', '2024-II', '2025-II')
     * map to the base academic session with admission_type = 'direct_2nd_year'.
     */
    'sessions' => [
        '2017' => [
            'canonical_name' => '2017-2018',
            'session_code'   => 'SESS-2017-18',
            'start_date'     => '2017-07-01',
            'end_date'       => '2018-06-30',
            'is_active'      => 0,
            'description'    => 'Historical Academic Session 2017-2018'
        ],
        '2018' => [
            'canonical_name' => '2018-2019',
            'session_code'   => 'SESS-2018-19',
            'start_date'     => '2018-07-01',
            'end_date'       => '2019-06-30',
            'is_active'      => 0,
            'description'    => 'Historical Academic Session 2018-2019'
        ],
        '2019' => [
            'canonical_name' => '2019-2020',
            'session_code'   => 'SESS-2019-20',
            'start_date'     => '2019-07-01',
            'end_date'       => '2020-06-30',
            'is_active'      => 0,
            'description'    => 'Historical Academic Session 2019-2020'
        ],
        '2020' => [
            'canonical_name' => '2020-2021',
            'session_code'   => 'SESS-2020-21',
            'start_date'     => '2020-07-01',
            'end_date'       => '2021-06-30',
            'is_active'      => 0,
            'description'    => 'Historical Academic Session 2020-2021'
        ],
        '2021' => [
            'canonical_name' => '2021-2022',
            'session_code'   => 'SESS-2021-22',
            'start_date'     => '2021-07-01',
            'end_date'       => '2022-06-30',
            'is_active'      => 0,
            'description'    => 'Historical Academic Session 2021-2022'
        ],
        '2022' => [
            'canonical_name' => '2022-2023',
            'session_code'   => 'SESS-2022-23',
            'start_date'     => '2022-07-01',
            'end_date'       => '2023-06-30',
            'is_active'      => 0,
            'description'    => 'Historical Academic Session 2022-2023'
        ],
        '2023' => [
            'canonical_name' => '2023-2024',
            'session_code'   => 'SESS-2023-24',
            'start_date'     => '2023-07-01',
            'end_date'       => '2024-06-30',
            'is_active'      => 0,
            'description'    => 'Historical Academic Session 2023-2024'
        ],
        '2024' => [
            'canonical_name' => '2024-2025',
            'session_code'   => 'SESS-2024-25',
            'start_date'     => '2024-07-01',
            'end_date'       => '2025-06-30',
            'is_active'      => 0,
            'description'    => 'Historical Academic Session 2024-2025'
        ],
        '2025' => [
            'canonical_name' => '2025-2026',
            'session_code'   => 'SESS-2025-26',
            'start_date'     => '2025-07-01',
            'end_date'       => '2026-06-30',
            'is_active'      => 1, // Currently active session in ScholarAIMS (ID 1)
            'description'    => 'Active Academic Session 2025-2026'
        ],
        '2026' => [
            'canonical_name' => '2026-2027',
            'session_code'   => 'SESS-2026-27',
            'start_date'     => '2026-07-01',
            'end_date'       => '2027-06-30',
            'is_active'      => 0, // Upcoming session in ScholarAIMS (ID 3)
            'description'    => 'Upcoming Academic Session 2026-2027'
        ]
    ],

    /**
     * Lateral Entry Session Alias Resolution
     * Maps FoxPro lateral entry session strings to base academic session
     */
    'lateral_session_aliases' => [
        '2019 II'  => '2019',
        '2020 II'  => '2020',
        '2021-II'  => '2021',
        '2021 II'  => '2021',
        '2022-II'  => '2022',
        '2022 II'  => '2022',
        '2023-II'  => '2023',
        '2023 II'  => '2023',
        '2024-II'  => '2024',
        '2024 II'  => '2024',
        '2025-II'  => '2025',
        '2025 II'  => '2025'
    ],

    /**
     * Technology Mapping
     * Maps legacy FoxPro TECH name and SYMBOL to ScholarAIMS technology name & code
     */
    'technologies' => [
        'Mechanical' => [
            'canonical_name' => 'Mechanical',
            'code'           => 'MEC',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 300
        ],
        'Electrical' => [
            'canonical_name' => 'Electrical',
            'code'           => 'ELT',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 250
        ],
        'Civil' => [
            'canonical_name' => 'Civil',
            'code'           => 'CVL',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 150
        ],
        'Electronics' => [
            'canonical_name' => 'Electronics',
            'code'           => 'ET',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 250
        ],
        'Telecom' => [
            'canonical_name' => 'Telecom',
            'code'           => 'TEL',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 250
        ],
        'R A C T' => [
            'canonical_name' => 'R.A.C.T',
            'code'           => 'RAC',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 250
        ],
        'C I T' => [
            'canonical_name' => 'C.I.T',
            'code'           => 'CIT',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 200
        ],
        'Software' => [
            'canonical_name' => 'Software',
            'code'           => 'SWT',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 200
        ],
        'Bio Medical' => [
            'canonical_name' => 'Bio Medical',
            'code'           => 'BM',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 50
        ],
        'Chemical' => [
            'canonical_name' => 'Chemical',
            'code'           => 'CH',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 50
        ],
        'Artificial Inte' => [
            'canonical_name' => 'Artificial Intelligence',
            'code'           => 'AI',
            'dept_name'      => 'D.A.E',
            'seat_capacity'  => 100
        ]
    ],

    /**
     * Department Mapping
     * All DAE engineering disciplines belong to the primary D.A.E department
     */
    'departments' => [
        'D.A.E' => [
            'name'        => 'D.A.E',
            'description' => 'Diploma of Associate Engineering'
        ]
    ],

    /**
     * Shifts Mapping
     */
    'shifts' => [
        'Morning' => 'Morning',
        'Evening' => 'Evening',
        'Both'    => 'Morning'
    ],

    /**
     * Academic Classes Mapping
     */
    'classes' => [
        'First Year'  => [
            'class_name'       => '1st Year',
            'academic_year_no' => 1,
            'sequence_no'      => 1
        ],
        'Second Year' => [
            'class_name'       => '2nd Year',
            'academic_year_no' => 2,
            'sequence_no'      => 2
        ],
        'Third Year'  => [
            'class_name'       => '3rd Year',
            'academic_year_no' => 3,
            'sequence_no'      => 3
        ]
    ],

    /**
     * Admission Type Rules & Direct 2nd Year Handling
     */
    'admission_types' => [
        'regular' => [
            'label'                 => 'Regular Admission',
            'initial_class'         => '1st Year',
            'initial_year_no'       => 1,
            'installments_start_at' => 1
        ],
        'direct_2nd_year' => [
            'label'                 => 'Direct 2nd Year (Lateral)',
            'initial_class'         => '2nd Year',
            'initial_year_no'       => 2,
            'installments_start_at' => 4, // Bypasses Year 1 (Installments 1, 2, 3, 10, 13, 14 per foxpro.md)
            'skip_installments'     => [1, 2, 3, 10, 13, 14] // NEVER create as overdue arrears!
        ]
    ],

    /**
     * Fee Heads Mapping
     * Maps FoxPro installment numbers and other_fee.dbf descriptions to canonical fee heads
     */
    'fee_heads' => [
        // 14 DAE Tuition & Academic Installments
        'TUITION_INST_1'  => ['title' => '1st Year - Admission & Tuition', 'category' => 'tuition_academic', 'code' => 'TUT-Y1-INS1'],
        'TUITION_INST_2'  => ['title' => '1st Year - 2nd Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y1-INS2'],
        'TUITION_INST_3'  => ['title' => '1st Year - 3rd Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y1-INS3'],
        'TUITION_INST_4'  => ['title' => '2nd Year - 1st Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y2-INS1'],
        'TUITION_INST_5'  => ['title' => '2nd Year - 2nd Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y2-INS2'],
        'TUITION_INST_6'  => ['title' => '2nd Year - 3rd Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y2-INS3'],
        'TUITION_INST_7'  => ['title' => '3rd Year - 1st Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y3-INS1'],
        'TUITION_INST_8'  => ['title' => '3rd Year - 2nd Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y3-INS2'],
        'TUITION_INST_9'  => ['title' => '3rd Year - 3rd Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y3-INS3'],
        'TUITION_INST_10' => ['title' => '1st Year - 4th Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y1-INS4'],
        'TUITION_INST_11' => ['title' => '2nd Year - 4th Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y2-INS4'],
        'TUITION_INST_12' => ['title' => '3rd Year - 4th Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y3-INS4'],
        'TUITION_INST_13' => ['title' => '1st Year - 5th Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y1-INS5'],
        'TUITION_INST_14' => ['title' => '1st Year - 6th Installment', 'category' => 'tuition_academic', 'code' => 'TUT-Y1-INS6'],

        // Ancillary & Other Fees (other_fee.dbf / other_name.DBF)
        'Bonafide'                         => ['title' => 'Bonafide Certificate Fee', 'category' => 'other_auxiliary', 'code' => 'BONAFIDE'],
        'Identity Card J P I'              => ['title' => 'JPI Student ID Card Fee', 'category' => 'other_auxiliary', 'code' => 'ID-CARD-JPI'],
        'Identity Card S B T E'            => ['title' => 'SBTE Registration Card Fee', 'category' => 'sbte_board', 'code' => 'ID-CARD-SBTE'],
        'Project'                          => ['title' => 'Final Year Project Fee', 'category' => 'tuition_academic', 'code' => 'PROJECT'],
        'Study Visit'                      => ['title' => 'Industrial Study Visit Fee', 'category' => 'other_auxiliary', 'code' => 'STUDY-VISIT'],
        'Uniform'                          => ['title' => 'College Uniform Fee', 'category' => 'other_auxiliary', 'code' => 'UNIFORM'],
        'Convocation Fee'                  => ['title' => 'Convocation & Degree Fee', 'category' => 'other_auxiliary', 'code' => 'CONVOCATION'],
        'Gown Rent'                        => ['title' => 'Convocation Gown Rent', 'category' => 'other_auxiliary', 'code' => 'GOWN-RENT'],
        'Sbte Examination Form Fee'        => ['title' => 'SBTE Board Exam Form Fee', 'category' => 'sbte_board', 'code' => 'SBTE-EXAM-FORM'],
        'Repeater Examination Form Fee'    => ['title' => 'Repeater Examination Form Fee', 'category' => 'sbte_board', 'code' => 'SBTE-REP-EXAM'],
        'Repeater Fee'                     => ['title' => 'Board Subject Repeater Fee', 'category' => 'sbte_board', 'code' => 'SBTE-REPEATER'],
        'Diploma Processing Fee'           => ['title' => 'SBTE Diploma Processing Fee', 'category' => 'sbte_board', 'code' => 'SBTE-DIPLOMA'],
        'Registration Fee'                 => ['title' => 'SBTE Board Registration Fee', 'category' => 'sbte_board', 'code' => 'SBTE-REG'],
        'Late Fee'                         => ['title' => 'Late Payment Surcharge', 'category' => 'other_auxiliary', 'code' => 'LATE-FEE'],
        'Hope Certificate'                 => ['title' => 'Hope Certificate Fee', 'category' => 'other_auxiliary', 'code' => 'HOPE-CERT'],
        'Recommendation Letter'            => ['title' => 'Recommendation Letter Fee', 'category' => 'other_auxiliary', 'code' => 'REC-LETTER'],
        'Provisional Certificate'          => ['title' => 'Provisional Certificate Fee', 'category' => 'other_auxiliary', 'code' => 'PROV-CERT'],
        'Urgent Provisional Certificate'   => ['title' => 'Urgent Provisional Certificate Fee', 'category' => 'other_auxiliary', 'code' => 'URG-PROV-CERT'],
        'Admit Card Copy'                  => ['title' => 'Duplicate Admit Card Fee', 'category' => 'sbte_board', 'code' => 'DUP-ADMIT-CARD'],
        'Duplicate Marksheet'              => ['title' => 'Duplicate Marksheet Fee', 'category' => 'sbte_board', 'code' => 'DUP-MARKSHEET'],
        'Change Of Program'                => ['title' => 'Technology Change Fee', 'category' => 'other_auxiliary', 'code' => 'CHG-PROGRAM'],
        'Change Of Shift'                  => ['title' => 'Shift Change Fee', 'category' => 'other_auxiliary', 'code' => 'CHG-SHIFT'],
        'Verification Of Documents'        => ['title' => 'Document Verification Fee', 'category' => 'other_auxiliary', 'code' => 'VERIF-DOCS'],
        'Chinese Language Fee'             => ['title' => 'Chinese Language Course Fee', 'category' => 'tuition_academic', 'code' => 'CHINESE-LANG'],
        'Duplicate Provisional Certificate'=> ['title' => 'Duplicate Provisional Certificate Fee', 'category' => 'other_auxiliary', 'code' => 'DUP-PROV-CERT'],
        'Duplicate ID Card JPI'            => ['title' => 'Duplicate JPI ID Card Fee', 'category' => 'other_auxiliary', 'code' => 'DUP-ID-JPI'],
        'Duplicate SBTE ID Card'           => ['title' => 'Duplicate SBTE ID Card Fee', 'category' => 'sbte_board', 'code' => 'DUP-ID-SBTE'],
        'Cot Before S B T E Reg'           => ['title' => 'Change of Technology Before SBTE Registration', 'category' => 'other_auxiliary', 'code' => 'COT-BEFORE-SBTE'],
        'S B T E Reg Card Copy'            => ['title' => 'Duplicate SBTE Registration Card Fee', 'category' => 'sbte_board', 'code' => 'SBTE-REG-CARD-COPY'],
        'Chl Admission Fee'                => ['title' => 'Challan Admission Fee', 'category' => 'tuition_academic', 'code' => 'CHL-ADM-FEE'],
        'Practical Security'               => ['title' => 'Laboratory Practical Security Deposit', 'category' => 'tuition_academic', 'code' => 'LAB-PRACTICAL-SEC'],
        'Marksheet'                        => ['title' => 'SBTE Official Marksheet Fee', 'category' => 'sbte_board', 'code' => 'SBTE-MARKSHEET'],
        'Internship Letter'                => ['title' => 'Internship Letter Fee', 'category' => 'other_auxiliary', 'code' => 'INTERNSHIP-LETTER'],
        'Other Certificate'                => ['title' => 'Miscellaneous Certificate Fee', 'category' => 'other_auxiliary', 'code' => 'OTHER-CERT'],
        'Appearance Certificate'           => ['title' => 'Appearance Certificate Fee', 'category' => 'other_auxiliary', 'code' => 'APPEARANCE-CERT'],
        'Duplicate Registration Form'      => ['title' => 'Duplicate Registration Form Fee', 'category' => 'sbte_board', 'code' => 'DUP-REG-FORM'],
        'Theory Scrutiny'                  => ['title' => 'Board Exam Theory Paper Scrutiny Fee', 'category' => 'sbte_board', 'code' => 'THEORY-SCRUTINY'],
        'Practical Scrutiny'               => ['title' => 'Board Exam Practical Scrutiny Fee', 'category' => 'sbte_board', 'code' => 'PRACTICAL-SCRUTINY'],
        'Registration Exemption Form Fee'  => ['title' => 'Registration Exemption Form Fee', 'category' => 'sbte_board', 'code' => 'REG-EXEMPT-FORM'],
        'Exemption Fee'                    => ['title' => 'Academic Concession / Exemption Fee', 'category' => 'tuition_academic', 'code' => 'EXEMPTION-FEE'],
        'English Proficiency Certificate'  => ['title' => 'English Proficiency Certificate Fee', 'category' => 'other_auxiliary', 'code' => 'ENG-PROF-CERT'],
        'Prospectus Fee'                   => ['title' => 'Prospectus & Application Fee', 'category' => 'other_auxiliary', 'code' => 'PROSPECTUS-FEE'],
        'Old Record'                       => ['title' => 'Historical Unclassified Fee Record', 'category' => 'other_auxiliary', 'code' => 'OLD-RECORD-FEE'],
        'Online Fee'                       => ['title' => 'Online Admission Processing Fee', 'category' => 'other_auxiliary', 'code' => 'ONLINE-FEE'],
        'Z P I Fee'                        => ['title' => 'ZPI Administrative Fee', 'category' => 'other_auxiliary', 'code' => 'ZPI-FEE'],
        'Auto Cad Fee'                     => ['title' => 'AutoCAD Vocational Course Fee', 'category' => 'tuition_academic', 'code' => 'AUTOCAD-FEE'],
        'Office Automation Fee'            => ['title' => 'Office Automation Course Fee', 'category' => 'tuition_academic', 'code' => 'OFFICE-AUTO-FEE'],
        'Industrial Automation'            => ['title' => 'Industrial Automation Course Fee', 'category' => 'tuition_academic', 'code' => 'IND-AUTO-FEE'],
        'Digital Marketing'                => ['title' => 'Digital Marketing Course Fee', 'category' => 'tuition_academic', 'code' => 'DIG-MKT-FEE'],
        'Advance Welding'                  => ['title' => 'Advance Welding Course Fee', 'category' => 'tuition_academic', 'code' => 'ADV-WELD-FEE'],
        'General Fee'                      => ['title' => 'General Auxiliary Fee', 'category' => 'other_auxiliary', 'code' => 'GEN-AUX-FEE']
    ],

    /**
     * Fee Head Aliases Mapping
     * Resolves typographical variants and shorthand in legacy records without creating duplicate heads
     */
    'fee_head_aliases' => [
        'chineese language fee'            => 'Chinese Language Fee',
        'chineese language fee i i'        => 'Chinese Language Fee',
        'urgent provisional certif'        => 'Urgent Provisional Certificate',
        'english proficiency certi'        => 'English Proficiency Certificate',
        'admin card copy'                  => 'Admit Card Copy',
        'change of programme'              => 'Change Of Program',
        'duplicate pc'                     => 'Duplicate Provisional Certificate',
        'duplicate p c'                    => 'Duplicate Provisional Certificate',
        'duplicate id card'                => 'Duplicate ID Card JPI',
        'duplicate i d card'               => 'Duplicate ID Card JPI',
        'duplicate i d card j p i'         => 'Duplicate ID Card JPI',
        'duplicate id card s b t e'        => 'Duplicate SBTE ID Card',
        'chl admission form'               => 'Chl Admission Fee',
        'chl s b t e reg fee'              => 'Registration Fee',
        '1st year tuition fee'             => 'TUITION_INST_1'
    ],

    /**
     * Tables Explicitly Excluded from Import
     */
    'excluded_tables' => [
        'passwords' => [
            'password.DBF', 'password1.DBF', 'id_password.dbf', 'LOGIN_1.DBF'
        ],
        'operator_clones' => [
            'Ameer100.dbf', 'Ameer12.dbf', 'Ameer200.dbf', 'Ameer_1 .dbf', 'Ameer_11.dbf', 'Ameer_2.dbf', 'salary3ameer.DBF'
        ],
        'backup_duplicates' => [
            'employee - Copy.dbf', 'employee - Copy (2).dbf', 'employee1.dbf', 'employee2.dbf',
            'employee50.dbf', 'employee1000.dbf', 'salary1.DBF', 'salary2.DBF', 'salary2 - Copy.DBF',
            'salary_sep.DBF', 'annual - Copy.DBF', 'fee_calc - Copy.dbf', 'tax_leaves1.DBF', 'leave - Copy.dbf'
        ],
        'raw_print_dumps' => [
            '2019_Mor.dbf', '2020_Mor.dbf', '2020_Eve.dbf', 'nov_mor.dbf', 'nov_eve.dbf', 'salary3.DBF'
        ],
        'raw_challan_archives' => [
            'VOUCHER100.dbf', 'VOUCHER101.dbf', 'VOUCHER102.dbf'
        ]
    ]
];
