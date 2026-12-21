"""Local positive-path follow-up. Called only by run_portal_transactions.py."""
from collections import Counter
import csv
import json
from pathlib import Path
import re
import subprocess
import time
import base64
from urllib.parse import urlencode

SEED = r"""
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c->query("INSERT INTO academic_sessions(institution_id,name,session_name,start_date,end_date,is_active)
 VALUES(1,'DEV_TEST_next','DEV_TEST_next','2031-01-01','2031-12-31',0)");
$c->query("UPDATE institutions SET challan_sequence_scope='institution',challan_serial_pattern='V-{SEQ_PAD6}' WHERE id=1");
$c->query("INSERT INTO global_attendance_settings(institution_id,scanner_class_name,checkin_start,checkin_end,admission_collect_student_invoices_enabled)
 VALUES(1,'DEV_TEST_Year1','00:00:00','23:59:59',1) ON DUPLICATE KEY UPDATE admission_collect_student_invoices_enabled=1");
$c->query("INSERT INTO reg_submissions(session_id,reference_id,technology_id) VALUES(1,'DEV_TEST_APP',1),(1,'DEV_TEST_APP2',1)");
$c->query("INSERT INTO expenses(institution_id,session_id,title,amount,expense_date,status,added_by) VALUES(1,1,'DEV_TEST expense',500,CURDATE(),'draft',1)");
$c->query("INSERT INTO fee_heads(institution_id,title,head_code) VALUES(1,'DEV_TEST Head','DEV_TEST_HEAD')");
$c->query("INSERT INTO fee_structures(institution_id,fee_head_id,title,amount,frequency,class_name,department_id,technology_id) VALUES(1,LAST_INSERT_ID(),'DEV_TEST fee',500,'one-time','DEV_TEST_Year1',1,1)");
$c->query("INSERT INTO student_fee_credits(institution_id,session_id,student_id,source_type,source_id,original_amount,available_amount,created_by,source_reference)
 VALUES(1,1,1,'bank_suspense',1,100,100,1,'DEVTESTBANK001')");
$c->query("INSERT INTO academic_class_sections(institution_id,class_name,section,is_active) VALUES(1,'DEV_TEST_Year1','B',1)");
$c->query("INSERT INTO email_queue(message_id,institution_id,recipient,subject,template_key,body_html,priority,status,scheduled_at)
 VALUES(UUID(),1,'dev_test@example.invalid','DEV_TEST email','custom_notification','<p>DEV_TEST</p>','normal','pending',DATE_ADD(NOW(),INTERVAL 30 DAY))");
$c->query("INSERT INTO email_queue(message_id,institution_id,recipient,subject,template_key,body_html,priority,status,scheduled_at,last_error)
 VALUES(UUID(),1,'dev_test@example.invalid','DEV_TEST retry','custom_notification','<p>DEV_TEST</p>','normal','failed',NOW(),'Temporary timeout')");
$c->query("INSERT INTO accounting_accounts(institution_id,account_code,account_name,account_type,normal_balance,opening_balance,is_cash_account,is_bank_account)
 VALUES(1,'CASH','DEV_TEST Cash','asset','debit',0,1,0),(1,'BANK','DEV_TEST Bank','asset','debit',0,0,1),(1,'FEEINC','DEV_TEST Income','income','credit',0,0,0)");
$c->query("INSERT INTO fee_plans(institution_id,session_id,name,plan_type,total_amount,is_active) VALUES(1,1,'DEV_TEST Tuition','tuition',10000,1),(1,1,'DEV_TEST Entry','admission',500,1)");
$c->query("INSERT INTO fee_plan_items(plan_id,label,amount,academic_year_no,sort_order) VALUES(1,'Tuition fee',10000,1,1),(2,'Admission fee',500,1,1)");
$c->query("UPDATE global_attendance_settings SET late_fee_enabled=1,late_fee_type='fixed',late_fee_value=25,late_fee_grace_days=0 WHERE institution_id=1");
$c->query("INSERT INTO subject_catalog(institution_id,subject_name,code) VALUES(1,'DEV_TEST English','ENG-100')");
$c->query("INSERT INTO global_attendance(institution_id,session_id,student_id,att_date,checkin_time,status) VALUES (1,1,1,CURDATE(),'00:00:00','present')");
$c->query("INSERT INTO email_queue(message_id,institution_id,recipient,subject,template_key,body_html,priority,status,scheduled_at,last_error)
 VALUES(UUID(),1,'dev_test_log@example.invalid','DEV_TEST log','custom_notification','<p>DEV_TEST</p>','normal','failed',NOW(),'Temporary timeout')");
$c->query("INSERT INTO email_logs(message_id,institution_id,recipient,subject,template_key,status,error_message)
 SELECT message_id,institution_id,recipient,subject,template_key,status,last_error FROM email_queue WHERE institution_id=1 AND subject='DEV_TEST log'");
$c->query("UPDATE students SET email='dev_test_fin@example.invalid',phone='03000000001' WHERE institution_id=1 AND id=1");
$c->query("INSERT INTO emergency_receipt_batches (institution_id,session_id,batch_code,serial_start,serial_end,quantity,assigned_to_user_id,issued_by) VALUES (1,1,'ERB-2026-000001-000010',1,10,10,1,1)");
$c->query("INSERT INTO emergency_receipts (institution_id,batch_id,receipt_code,verification_code) VALUES (1,1,'ER-2026-000001','ABCDEF12'),(1,1,'ER-2026-000002','ABCDEF23'),(1,1,'ER-2026-000003','ABCDEF34'),(1,1,'ER-2026-000004','ABCDEF45')");

$c->query("UPDATE subjects SET teacher_id=1 WHERE institution_id=1 AND id=1");
$c->query("UPDATE users SET permissions=CONCAT(permissions,',fee_invoice_view,academic_policy_assign,exam_results,exam_cycle_manage,exam_roster_review,approve_fee_exemption,staff_management,exam_permit_issue,academic_policy_activate,exam_institution_wide') WHERE institution_id=1 AND id IN (4,6)");
$c->query("UPDATE students SET department_id=1,shift='Morning' WHERE institution_id=1");
$c->query("UPDATE students SET roll_no='26-CIT-02' WHERE institution_id=1 AND id=2");
$c->query("INSERT INTO fee_invoices(institution_id,session_id,student_id,title,due_date,total_amount,consumer_number)
 VALUES(1,1,1,'DEV_TEST bank',DATE_ADD(CURDATE(),INTERVAL 10 DAY),1000,'987654321001'),
 (1,1,1,'DEV_TEST cash',DATE_ADD(CURDATE(),INTERVAL 12 DAY),1200,'987654321002'),
 (1,1,1,'DEV_TEST split',DATE_ADD(CURDATE(),INTERVAL 15 DAY),1500,'987654321003')");
$c->query("UPDATE fee_invoices SET issued_at=CURDATE()-INTERVAL 4 DAY WHERE institution_id=1 AND id=2");
for($i=4;$i<=16;++$i){
    $c->query("INSERT INTO fee_invoices(institution_id,session_id,student_id,title,due_date,total_amount,consumer_number,token)
    VALUES(1,1,1,'DEV_TEST Extra $i',DATE_ADD(CURDATE(),INTERVAL 10 DAY),500,'9876543220$i',REPLACE(UUID(),'-',''))");
}
$c->query("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,section,department_id,technology_id,academic_class_id,shift)
 VALUES(1,1,'26-CIT-03','Test Third','DEV_TEST_Year1','A',1,1,1,'Morning')");
$c->query("INSERT INTO student_admissions(institution_id,student_id,roll_number,academic_session_id,department_id,technology_id,academic_class_id,class_name,section,admission_date,legacy_import_key)
 VALUES(1,3,'26-CIT-03',1,1,1,1,'DEV_TEST_Year1','A','2025-01-01','DEV_TEST_03')");
$c->query("INSERT INTO student_fee_plan_assignments(institution_id,session_id,student_id,fee_plan_id,financial_purpose,billing_mode,installment_count,first_installment_amount,recurring_amount,interval_months,first_due_date,next_installment_no,next_due_date,status,contract_gross_amount,contract_discount_amount,contract_net_amount)
VALUES(1,1,1,1,'tuition','installments',2,5000,5000,1,CURDATE(),1,CURDATE(),'active',10000,0,10000),
(1,1,3,1,'tuition','deferred',1,NULL,NULL,1,NULL,1,NULL,'active',10000,0,10000)");
$c->query("INSERT INTO admission_form_vouchers(institution_id,session_id,technology_id,voucher_no,token,candidate_name,father_name,phone,status,paid_amount,paid_at,workflow_status,issue_date,due_date)
 VALUES(1,1,1,'V-777777',REPLACE(UUID(),'-',''),'DEV_TEST Wait','Test Parent','03000000077','paid',1000,NOW(),'form_paid',CURDATE(),CURDATE()+INTERVAL 5 DAY)");
$c->query("UPDATE student_fee_plan_assignments SET admission_id=IF(student_id=1,1,2) WHERE institution_id=1");
$c->query("INSERT INTO subjects(institution_id,technology_id,subject_name,class_name,academic_class_id,section,teacher_id) VALUES(1,1,'DEV_TEST_Math','DEV_TEST_Year1',1,'B',1)");
$c->query("INSERT INTO exam_policies(institution_id,name,board_label,result_label,pass_percentage,grace_marks_limit,is_default,is_active) VALUES(1,'DEV_TEST legacy','Board','Result',40,0,1,1)");
$c->query("INSERT INTO exam_policy_components(policy_id,institution_id,component_key,label,weight_percentage,max_marks,sort_order) VALUES(1,1,'board','Board',80,100,1),(1,1,'sessional','Sessional',20,100,2)");
$c->query("INSERT INTO examination_results(institution_id,academic_session_id,subject_id,student_id,policy_id,component_marks,status,grade,final_percentage)
 VALUES(1,1,1,1,1,JSON_OBJECT('sessional',65,'board',65),'pass','B',65)");
foreach([4,5,6] as $n){
 $c->query("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,section,technology_id,department_id) VALUES(1,1,'DEV_TEST_S$n','DEV_TEST Fee $n','DEV_TEST_Year1','A',1,1)");
 $con=$n===4?'None':'Half';
 $c->query("INSERT INTO student_admissions(institution_id,student_id,roll_number,academic_session_id,department_id,technology_id,academic_class_id,class_name,section,admission_date,legacy_import_key,concession_type,created_by_user_id)
 VALUES(1,$n,'DEV_TEST_S$n',1,1,1,1,'DEV_TEST_Year1','A','2025-01-01','DEV_TEST_F$n','$con',1)");
 $ad=$c->insert_id;
 $discount=$n===4?0:20000;
 $mode=$n===5?'one_time':'installments';
 $count=$n===5?1:8;
 $c->query("INSERT INTO student_fee_plan_assignments(institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,installment_count,first_installment_amount,second_installment_amount,recurring_amount,contract_gross_amount,contract_discount_amount,contract_net_amount,next_installment_no,status)
 VALUES(1,1,$ad,$n,1,'tuition','$mode',$count,5000,5000,5000,40000,$discount,40000-$discount,3,'active')");
 $assignment=$c->insert_id;
 $paid=$n===5?20000:10000;
 if($n===6)$discount=10000;
 $c->query("INSERT INTO fee_invoices(institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,billing_period_key,charge_scope,title,due_date,total_amount,discount_amount,paid_amount,status,token)
 VALUES(1,1,$n,1,$assignment,'installments:1-2','package','DEV_TEST Paid Tuition',CURDATE(),$paid,$discount,$paid,'paid',REPLACE(UUID(),'-',''))");
 $inv=$c->insert_id;
 $c->query("INSERT INTO fee_invoice_items(institution_id,invoice_id,fee_assignment_id,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order)
 VALUES(1,$inv,$assignment,'DEV_TEST Tuition','tuition_academic',$paid+$discount,$discount,$paid,0)");
 $c->query("INSERT INTO fee_payments(institution_id,session_id,invoice_id,student_id,amount,payment_method,payment_date,recorded_by,status) VALUES(1,1,$inv,$n,$paid,'cash',CURDATE(),1,'captured')");
}
$c->query("INSERT INTO academic_sessions(institution_id,name,session_name,start_date,end_date,is_active) VALUES(1,'DEV_TEST_old','DEV_TEST_old','2023-01-01','2024-12-31',0)");
foreach([7,8,9,10] as $n){
 $year=$n===7?4:1;
 $type=$n===8?'direct_2nd_year':'regular';
 $c->query("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,section,technology_id,department_id,admission_type) VALUES(1,$year,'DEV_TEST_S$n','DEV_TEST Life $n','DEV_TEST_Year1','A',1,1,'$type')");
 $state=match($n){7=>'dropout',8=>'active',9=>'completed',10=>'re_admitted'};
 $session=$n===8?1:4;
 $c->query("INSERT INTO student_admissions(institution_id,student_id,roll_number,academic_session_id,department_id,technology_id,academic_class_id,class_name,section,admission_date,legacy_import_key,admission_type,status)
 VALUES(1,$n,'DEV_TEST_S$n',$session,1,1,1,'DEV_TEST_Year1','A','2024-01-01','DEV_TEST_L$n','$type','$state')");
 $prev=$c->insert_id;
 if($n>=9){
    $c->query("INSERT INTO student_admissions(institution_id,student_id,roll_number,academic_session_id,department_id,technology_id,academic_class_id,class_name,section,admission_date,legacy_import_key,admission_type,status,previous_admission_id)
 VALUES(1,$n,'DEV_TEST_R$n',1,1,1,1,'DEV_TEST_Year1','A','2025-01-01','DEV_TEST_R$n','readmission','active',$prev)");
 }
}
$c->query("INSERT INTO fee_invoices(institution_id,session_id,student_id,title,due_date,total_amount,paid_amount,status) VALUES (1,4,10,'DEV_TEST Admission Fee','2024-05-01',1000,500,'partial'),(1,1,10,'DEV_TEST target',CURDATE(),500,0,'unpaid')");
$source=$c->insert_id;
$c->query("INSERT INTO student_fee_plan_assignments(institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,contract_gross_amount,contract_net_amount,status) VALUES(1,1,11,10,1,'tuition','annual',500,500,'active')");
$c->query("UPDATE fee_invoices SET fee_assignment_id=LAST_INSERT_ID(),fee_plan_id=1 WHERE institution_id=1 AND id=$source+1");
$c->query("INSERT INTO fee_payments(institution_id,session_id,invoice_id,student_id,amount,payment_method,payment_date,recorded_by,status) VALUES(1,4,$source,10,500,'cash','2024-04-01',1,'captured')");
$c->query("INSERT INTO fee_invoice_items(institution_id,invoice_id,fee_head_title,category_type,amount,paid_amount,sort_order) VALUES(1,$source,'DEV_TEST Tuition','tuition_academic',1000,500,0),(1,$source+1,'DEV_TEST Tuition','tuition_academic',500,0,0)");
$c->query("INSERT INTO fee_invoices(institution_id,session_id,student_id,title,due_date,total_amount,paid_amount,status,issued_at)
 VALUES(1,1,1,'DEV_TEST eligibility paid',CURDATE(),100,100,'paid',CURDATE()),(1,1,4,'DEV_TEST eligibility due',CURDATE(),100,0,'unpaid',CURDATE())");
$fee=$c->insert_id;
$c->query("INSERT INTO fee_invoice_items(institution_id,invoice_id,fee_plan_item_id,fee_head_title,amount,paid_amount,updated_at) VALUES (1,$fee,2,'DEV_TEST entry',100,100,CURDATE()),(1,$fee+1,2,'DEV_TEST entry',100,0,CURDATE())");
$c->query("INSERT INTO fee_payments(institution_id,session_id,invoice_id,student_id,amount,payment_method,payment_date,recorded_by,status) VALUES(1,1,$fee,1,100,'cash',CURDATE(),1,'captured')");
$fixture=json_decode(file_get_contents(__DIR__.'/policy.json'),true);
$fixture['eligibility']=['version'=>'entry-v1','attendance_bps'=>null,'waivable'=>['fee-2'],'fees'=>[['item'=>2,'mode'=>'paid']]];
file_put_contents(__DIR__.'/policy.json',json_encode($fixture));
$c->query("UPDATE fee_invoices SET student_id=3 WHERE institution_id=1 AND id=14");
$c->query("INSERT INTO fee_bank_deposit_claims(institution_id,session_id,invoice_id,student_id,claimed_amount,payment_method,deposit_reference,reference_key,claim_date,created_by)
 VALUES(1,1,15,1,500,'bank_transfer','DEVTESTCLAIM','DEVTESTCLAIM',CURDATE(),4)");
$c->query("INSERT INTO admission_form_vouchers(institution_id,session_id,technology_id,voucher_no,token,candidate_name,issue_date,due_date)
 VALUES(1,1,1,'V-777776',REPLACE(UUID(),'-',''),'DEV_TEST Direct',CURDATE(),CURDATE()+INTERVAL 5 DAY)");
$c->query("INSERT INTO admission_form_bank_claims(institution_id,session_id,voucher_id,claimed_amount,payment_method,deposit_reference,reference_key,claim_date,created_by)
 VALUES(1,1,LAST_INSERT_ID(),1000,'bank_transfer','DEVTESTDIRECT','DEVTESTDIRECT',CURDATE(),4)");
"""

# Only pre-reviewed paths may be sent to the local HTTP server.
STAFF={
    'academic_policies_ajax':'cancel_schedule change_exception change_permits change_roster change_window entry_health exceptions legacy_results mark_history marking_window permit_register preview_conversion preview_entry publication roster_options schedule_options teacher_marks teacher_sheet',
    'admission_collect_fees':'collect_admission_form_voucher collect_emergency_voucher collect_invoice confirm_pending_admission_bank_claim_directly find_fee lookup_emergency_voucher_student',
    'admission_form_vouchers':'mark_paid reconcile_recovered_payment recover_deleted_voucher reissue_voucher reset_provisional_admission restore_expired_admission retry_form_accounting',
    'announcements':'add_announcement delete_announcement',
    'attendance':'mark_attendance',
    'attendance_ajax':'get_timetable_suggestion mark_remaining_absent validate_multi_rolls',
    'audit_privacy_action':'export_subject preview_subject redact_subject',
    'bank_reconciliation':'apply_bank_credit export_bank_scroll_exceptions get_bank_credit_options get_bank_suspense_payment_options reject_bank_deposit_claim resolve_bank_suspense reverse_unverified_bank_payment',
    'email_center':'cancel process_queue retry retry_failed retry_log',
    'emergency_receipts':'allocate_credit correct_collection_sources credit_options reassign_credit refund_credit retry_credit',
    'expense_management':'delete_expense',
    'fee_concession_case':'assign_approvers',
    'fee_invoices':'export_bank_scroll_exceptions post_bank_scroll_rows stage_manual_bank_transaction stage_pasted_bank_transactions upload_bank_scroll',
    'fee_reports':'get_finance_follow_up save_finance_follow_up',
    'fees':'adjust_admission_form_payment_date adjust_invoice_issue_date adjust_payment_date amend_collection_sources apply_late_fees assign_promise_dates bulk_delete_invoices bulk_generate bulk_get_tokens bulk_mark_paid bulk_reissue_invoice_vouchers collect_emergency_voucher correct_collection_sources_batch correct_emergency_collection_source correct_payment_collection_source export_bulk_one_off_preview export_invoices export_scheduled_billing_preview find_invoice_by_ref get_collection_amendment_options get_collection_correction_options issue_package_balance_run issue_scheduled_billing_run lookup_emergency_voucher_student preview_bulk_one_off_run preview_package_balance_run preview_scheduled_billing_run reissue_invoice_voucher request_payment_override_otp reschedule_package_invoices resend_invoice_email resend_invoice_sms scan_late_fees search_students split_invoice update_future_fee_arrangement',
    'finance_dashboard':'export_finance_rollup',
    'finance_settings':'import_historic_csv',
    'global_attendance':'bulk_checkout delete_log process_scan send_absence_alerts',
    'id_card_builder':'save_config',
    'institution_profile':'clear_recipient_suppression connect_brevo_webhook save_recipient_policy test_message test_smtp',
    'library_books':'confirm_import_csv validate_import_csv',
    'library_bulk_action':'delete mark_returned',
    'license_status':'sync_license',
    'manage_classes':'assign_student_sections',
    'promotion_management':'launch',
    'provisional_admission':'capacity create_provisional eligible_plans join_waitlist roll_preview',
    'security_center_ajax':'acknowledge_alert resolve_alert revoke_account revoke_session',
    'settings/save_modules':'update_all_modules update_modules update_student_portal_modules',
    'settings/save_staff':'reset_password set_profile_lock',
    'sms_worker':'get_sms_stats process_sms_queue',
    'student_admissions':'add_internal_note assign_reviewer complete_enrollment prepare_enrollment set_archived update_document_status update_status view_details',
    'student_credential_settings':'batch_chunk batch_finalize batch_init batch_reset copy_id_card_status print_slips save_settings single_reset',
    'student_fee_structure':'amend_concession cancel_concession_request remove_settled_concession request_lump_sum_10',
    'student_lifecycle_ajax':'administrative_reinstate cancel_admission cancel_pending_transfer change_roll_number complete_admission correct_history_and_readmit direct_to_regular get_refund_history issue_refund preview_historical_readmission_roll preview_transfer_shift_roll preview_transfer_technology_roll readmit_student request_transfer_fee_override_otp search_roll_history transfer_previous_admission_credit transfer_shift transfer_technology',
    'students':'add_student bulk_delete bulk_reset_export bulk_status_update change_password confirm_admission delete_student import_csv sbte_bulk_forward sbte_correct sbte_queue sbte_registration_save student_delete_execute student_delete_send_otp suspend_account update_student update_student_photo',
    'subjects':'force_delete_subject import_subjects preview_subjects',
    'timetables':'check_conflicts copy_timetable',
}
SERVICES='academic_policy_versions bank_payment_suspense bank_deposit_claims emergency_receipt_book fee_collection_source_reconciliation fee_arrangement_reconciliation library_stock_audit sbte_registration_workflow admission_form_voucher_corrections admission_credit_transfer student_credentials security_center_runtime promotion_management_service fee_reports_phase1 student_lifecycle lifecycle_transfer_vouchers historical_lifecycle_correction finance_reconciliation_and_lifecycle timetable_lifecycle_and_verification fee_installment_advance_payment historical_fee_receipt_entry attendance_lifecycle_and_verification fee_exemption_workflow provisional_admission_service'.split()

def write(s,name,header,rows):
    path=s.out/(name+'.csv')
    tmp=path.with_suffix('.tmp')
    with tmp.open('w',encoding='utf-8-sig',newline='') as f:
        writer=csv.writer(f,lineterminator='\n')
        writer.writerow(header+['Run'])
        for row in rows:
            writer.writerow([*row,s.db])
    # Windows readers can briefly deny replace access to an open CSV.
    for attempt in range(60):
        try:
            tmp.replace(path)
            return
        except PermissionError:
            if attempt==0:
                print('Close',path.name,'to allow the report to update.',flush=True)
            time.sleep(0.5)
    raise RuntimeError(f'Close {path.name}. The latest checkpoint is in {tmp.name}.')

def service_cases(s):
    results=[]
    for name in SERVICES:
        # The PHP guard verifies the temporary server again on each invocation.
        test='tests/test_'+name+'.php'
        try:
            r=subprocess.run(s.guarded+[test],capture_output=True,timeout=300)
        except subprocess.TimeoutExpired:
            results.append((test,'Review','Timed out after 300 seconds'))
            write(s,'AuthorizedSuites',['Suite','Outcome','Last assertion or failure'],results)
            continue
        output=re.sub(r'\x1b\[[0-9;]*m','',r.stdout.decode(errors='replace'))
        if r.returncode:
            lines=(output+'\n'+r.stderr.decode(errors='replace')).splitlines()
            print('Diagnostics',name,[x[:155].replace(s.password,'[hidden]') for x in lines if re.search(r'error|fail|exception',x,re.I)][-4:])
        issues=[line for line in output.splitlines() if re.search(r'\[FAIL\]|\b[1-9]\d* Failed\b|Fatal error',line,re.I)]
        if r.returncode and not issues:
            issues=[line for line in lines if re.search(r'exception:|fatal error|^FAIL:',line,re.I)] or [f'Exit {r.returncode}']
        passed=r.returncode==0 and not issues and re.search(r'\bpass(?:ed)?\b|checks completed',output,re.I)
        state='Passed' if passed else 'Review'
        evidence=issues[0] if issues else ( [line for line in output.splitlines() if line.strip() and '===' not in line] or ['No result'])[-1]
        evidence=evidence.encode('ascii','replace').decode().replace(s.password,'[hidden]')[:170]
        print('Suite',name,state,evidence,flush=True)
        results.append((test,state,evidence))
        write(s,'AuthorizedSuites',['Suite','Outcome','Last assertion or failure'],results)
    return all(row[1]=='Passed' for row in results)

def paper(s,ctx):
    p='student_management/academic_policies_ajax.php'
    scope=dict(session_id=1,technology_id=1,subject_id=1,starts_on='2026-01-01',institution_default=True)
    s.call(s.full,p,'plan_assignment',id=s.ctx['version'],scope=scope)
    day=ctx['today']
    exam=dict(scope,code='DEV_TEST_ANNUAL',sitting='MAIN',term='First',exam_type='final',registration_from=day,
              registration_until=day,reference_day=ctx['due'],evidence_cutoff=day)
    preview=s.call(s.full,p,'preview_paper',scope=exam)
    request=s.call(s.full,p,'submit_paper',scope=exam,digest=preview['digest'],admissions=[1,3])
    decision=dict(id=request['id'],digest=request['digest'],decision='frozen',reason='DEV_TEST roster approval')
    s.check(s.full.request(p,dict(action='review_paper',**decision))[0]==409,'Paper self-review was not blocked')
    s.call(s.peer,p,'review_paper',**decision)
    ctx['approvals'].append(('Exam paper','Passed','Author refused, peer froze roster'))
    ctx['paper']=request['id']
    slot=dict(date=ctx['due'],start='09:00',end='10:00',room='DEV_TEST Hall',capacity=20,staff=4)
    ctx['slot']=s.call(s.full,p,'save_schedule',id=request['id'],expected=0,slot=slot)['slot_id']

def staff(s,page,a,ctx):
    import portal_delivery as delivery
    p='student_management/'+page+'.php'
    actor=s.full
    today,due=ctx['today'],ctx['due']
    reason='DEV_TEST supervised local transaction'
    form=dict(action=a,ajax=1)
    get=False
    upload=None
    if a=='upload_bank_scroll':
        upload=('scroll_file','consumer_number,amount,paid_date,transaction_id\n987654321002,1200,'+today+',DEV_TEST_UPLOAD')
    elif a=='validate_import_csv':
        upload=('csv_file','Title,Author,ISBN,Publisher,Year,Category,Location / Rack,Total Qty,Available Qty,Price,Source,Source Detail\nDEV_TEST Reference,Author,978-0111111111,Press,2024,Physics,Rack P-1,10,10,1500,purchase,Local')
    elif a=='confirm_import_csv':
        form.update(rows_json=json.dumps(ctx.get('books',[])),duplicate_strategy='skip')
    elif a in ('preview_subjects','import_subjects'):
        upload=('subjects_csv','Subject,Class,Program,Code,Teacher ID\nDEV_TEST English,DEV_TEST_Year1,DEV_TEST_CIT,ENG-100,1')
        form.update(review=ctx.get('review',''))
    elif a=='import_historic_csv':
        s.sql("UPDATE students SET parent_email='dev_test_guardian@example.invalid' WHERE institution_id=1 AND id=2")
        mail_count="SELECT COUNT(*) FROM email_queue WHERE institution_id=1"
        queued_before=s.sql(mail_count)
        upload=('csv_file',f'student_id,challan_no,issue_date,due_date,total_amount,paid_amount,payment_date,payment_mode,status\n2,DEV_TEST_001,{today},{due},500,500,{today},cash,paid')
    elif a=='delete_expense':
        form.update(id=1)
    elif page=='institution_profile':
        field='ajax_mail_action' if a in ('connect_brevo_webhook','test_smtp') else 'ajax_sms_action'
        form[field]=form.pop('action')
    elif page=='settings/save_modules':
        form.update(institution_modules='library,subjects,fee_invoices',modules='library,subjects,fee_invoices',student_portal_modules='student_library')
    elif page=='student_fee_structure':
        form.update(student_id=1,reason=reason,approver_user_id=4,external_reference='DEV_TEST',concession_type='Exempted',fee_scope='tuition')
    elif page=='promotion_management':
        form['selected_students[]']=1
    elif page=='email_center':
        form.update(id=2 if a=='retry' else 1)
    elif page=='admission_form_vouchers':
        if a=='reissue_voucher':
            fresh=s.call(actor,p,'create_voucher',candidate_name='Test Replacement',father_name='Test Parent',
                         phone='03000000001',session_id=1,email='dev_test_replace@example.invalid',technology_id=1,due_date=due,response_format='json')
            form['id']=fresh['id']
        form.update(id=form.get('id',ctx.get('voucher',0)),reason=reason,response_format='json',due_date=ctx['later'])
    elif page=='academic_policies_ajax':
        form=dict(action=a,id=ctx.get('paper',1),candidate_id=1)
        if a=='cancel_schedule':
            form['expected']=ctx.get('slot',0)
        if a=='change_window':
            actor=s.peer
            form.update(expected=0,teacher=1,start=ctx['start'],end=ctx['end'])
        if a=='change_roster':
            people=s.call(s.full,p,'roster_options',id=ctx['paper'])
            person=people[0]
            form.update(admission=person['admission_id'],decision='pending',digest=person['digest'],reason=reason)
        if a=='change_permits':
            reg=s.call(s.full,p,'permit_register',id=ctx['paper'])
            permit=dict(id=ctx['paper'],digest=reg['paper_digest'],reason=reason)
            s.call(s.full,p,'control_permits',revision=0,state='pending',**permit)
            s.call(s.peer,p,'control_permits',revision=1,state='active',**permit)
            ctx['approvals'].append(('Permit control','Passed','Requester submitted, peer activated'))
            form.update(revision=2,operation='issue',rows=[{k:next(member for member in reg['members'] if member['candidate_id']==1)[k] for k in ('candidate_id','entry_id','revision')}],reason=reason,key='a'*32)
        if a=='teacher_marks' and ctx.get('entry'):
            form.update(decision='draft',entries=[dict(ctx['entry'],kind='marks',marks={'sessional':65,'board':70})])
        if a.startswith('teacher_'):
            form['window']=1
    elif page=='fee_invoices':
        if a=='post_bank_scroll_rows':
            bank='student_management/bank_reconciliation.php'
            s.call(ctx['checker'],bank,'approve_bank_statement',batch_id=1)
            actor=ctx['poster']
        form.update(batch_id=1,post_all=1,statement_date=today,bank_name='DEV_TEST',reference_no='987654321003',
                    paid_amount=1500,paid_date=today,bank_transaction_id='DEV_TEST_manual',
                    statement_rows='consumer_number,amount,paid_date,transaction_id\n987654321001,1000,'+today+',DEV_TEST_BANK')
    elif page=='bank_reconciliation':
        form.update(batch_id=1,reason=reason,student_credit_id=1,invoice_id=4,amount=50)
    elif page=='fees':
        bulk={'bulk_mark_paid':5,'bulk_delete_invoices':6,'bulk_get_tokens':7,'bulk_reissue_invoice_vouchers':8}
        if 'scheduled_billing' in a:
            key=ctx.get('scheduled','')
        elif 'package_balance' in a:
            key=ctx.get('package','')
        else:
            key=ctx.get('key','')
        form.update(voucher_id=ctx.get('voucher',0),**{'selected_student_ids[]':1})
        form.update(structure_id=1,billing_month=today[:7],payment_id=ctx.get('cash',1),preview_key=key,**{'due_dates[0]':due,'due_dates[1]':ctx['later']})
        form.update(q='DEV_TEST',ref='987654321002',student_id=1,invoice_id=9 if a=='reissue_invoice_voucher' else 3,due_date=due,issue_date=ctx['yesterday'],**{'ids[]':bulk.get(a,7)},
                    payment_date=ctx['yesterday'] if a.startswith('adjust_') else today,reason=reason,method='cash',target_dept_tech='1_1',target_class='DEV_TEST_Year1',
                    custom_amount=500,session_id=1,roll_no='DEV_TEST_S1')
    elif page=='admission_collect_fees':
        form.update(ref=ctx.get('ref','') if a=='collect_admission_form_voucher' else '987654321002',invoice_id=2,amount=1200,payment_request_key='DEV_TEST_1234567890123456',method='cash',payment_date=today,payment_notes=reason)
    elif page=='fee_reports':
        get=a=='get_finance_follow_up'
        form.update(student_id=1,session_id=1,note=reason,status='open',issue_type='other')
    elif page=='provisional_admission':
        get=a in ('capacity','eligible_plans','roll_preview')
        form.update(voucher_ref=ctx.get('ref',''),class_name='DEV_TEST_Year1',section='A',shift='Morning',technology_id=1,admission_type='regular')
    elif page=='finance_dashboard':
        get=True
        form.update(preset='today',start_date=today,end_date=today)
    elif page=='students':
        if a.startswith(('sbte_','student_delete_')):
            form['action_fetch']=form.pop('action')
        p+='?ajax=1'+('&context=examination' if a.startswith('sbte_') else '')
        if a in ('confirm_admission','import_csv'):
            p+='&context=admission'
        if a=='sbte_registration_save':
            current=s.call(actor,p,'sbte_registration_data',action_fetch='sbte_registration_data',student_id=2,session_id=1)
            form.update(revision=current['registration']['revision'],registration_form_number='DEV_TEST_REG',
                        form_issue_date=today,total_fees=4500,received_date=today,challan_number='DEV_TEST_CH',form_returned_date=today)
        if a=='sbte_bulk_forward':
            form.update(forward_date=today,**{'student_ids[]':2})
        form.update(student_id=2,id=2,session_id=1,roll_no='26-CIT-02',name='Test Second',new_password='DEV_TESTa9!'+s.password[:16],reason=reason,status_value='active',**{'selected_students[]':2})
    elif page=='student_lifecycle_ajax':
        get=a=='search_roll_history'
        form.update(transfer_type='shift',transfer_date=today,completion_date=today,remarks=reason,new_roll_number='26-CIT-10' if a=='transfer_technology' else '26-CIT-09',cancellation_reason=reason,cancellation_date=today,justification=reason)
        form.update(query='DEV_TEST',admission_id=2 if a=='complete_admission' else 1,student_id=1,academic_session_id=1,department_id=1,
                    technology_id=1,class_name='DEV_TEST_Year1',section='A',shift='Morning',new_shift='Evening',
                    new_technology_id=2,reason=reason,effective_date=today)
    elif page=='student_credential_settings':
        get=a=='print_slips'
        form.update(student_id=2,chunk_ids=ctx.get('chunk','2'),session_id=1,use_pattern=1,preview=1,job_id=ctx.get('job',0))
    elif page.startswith('attendance'):
        form['attendance[2]']='present'
        form.update(class_name='DEV_TEST_Year1',section='A',technology_id=1,subject_id=1,rolls='26-CIT-02',
                    date=today,lecture_start='08:00',schedule_shift='Morning',attendance_date=today,
                    timetable_override=1,override_reason=reason)
    elif page=='global_attendance':
        form.update(roll_no='26-CIT-02',date=today,log_id=1,time='00:00',reason=reason)
    elif page=='announcements':
        form.update(title='DEV_TEST local',message=reason,content=reason,target='all',audience='all',id=1)
    elif page=='manage_classes':
        form.update(class_name='DEV_TEST_Year1',assignments='[{"student_id":2,"section":"B"}]')
    elif page=='library_bulk_action':
        if a=='mark_returned':
            s.call(s.full,'student_management/library_transactions.php','quick_desk_issue',book_id=1,borrower_type='student',borrower_id=1,due_date=due)
        form.update(ids='1')
    elif page=='settings/save_staff':
        form.update(id=3,reset_mode='direct',confirm_password='DEV_TESTx6!'+s.password[:15],new_password='DEV_TESTx6!'+s.password[:15],user_id=3,staff_id=3,locked=1,profile_lock=1)
    elif page=='audit_privacy_action':
        form.update(subject_type='student',subject_id=2,legal_basis=reason,purpose=reason)
    elif page=='emergency_receipts':
        form.update(admission_id=1,student_credit_id=1,reason=reason,roll_no='26-CIT-03',amount=50,invoice_id=10)
    elif page=='security_center_ajax':
        form.update(user_id=3,alert_id=1)
    elif page=='student_admissions':
        if a=='update_status':
            s.call(s.full,p,'update_status',submission_id=1,id=1,status='under_review')
        form.update(session_id=1,submission_id=1,full_name='Test Applicant',roll_no='26-CIT-04',email='test4@example.invalid',phone='03000000000',department_id=1,id=2 if a=='set_archived' else 1,application_id=1,note=reason,reviewer_id=4,assigned_to_user_id=4,status='approved',document_status='verified',archived=1,technology_id=1,class_name='DEV_TEST_Year1',section='A')
    elif page=='timetables':
        form.update(class_name='DEV_TEST_Year1',section='A',technology_id=1,subject_id=1,day='Tuesday',from_class='DEV_TEST_Year1',to_class='DEV_TEST_Year1',from_section='A',to_section='B',
                    staff_id=1,start_time='08:00',end_time='08:45')
    if a in ('collect_emergency_voucher','lookup_emergency_voucher_student'):
        i=1 if page=='admission_collect_fees' else 2
        receipt='ER-2026-00000'+str(i)
        form.update(receipt_code=receipt,ref=receipt,verification_code='ABCDEF12' if i==1 else 'ABCDEF23',student_reference='DEV_TEST_S1',
                    roll_no='DEV_TEST_S1',amount=500,received_date=today,target_kind='unapplied',fee_purpose='tuition',fee_description=reason)
    if (page=='emergency_receipts' and a!='allocate_credit') or a in ('correct_emergency_collection_source','issue_refund'):
        credit=3 if a in ('correct_emergency_collection_source','reassign_credit','retry_credit') else 2
        form.update(student_credit_id=credit,source_1_reference='ER-2026-00000'+str(credit-1),source_1_amount=300,source_1_date=today,
                    source_2_reference='00671'+str(credit),source_2_amount=200,source_2_date=today,refund_date=today,
                    refund_request_key='DEV_TEST_refund_'+a,amount=50,refund_method='cash',roll_no='26-CIT-03')
    if a in ('correct_collection_sources','correct_emergency_collection_source'):
        i=3 if page=='emergency_receipts' else 4
        code='ER-2026-00000'+str(i)
        s.call(actor,'student_management/fees.php','collect_emergency_voucher',receipt_code=code,verification_code='ABCDEF34' if i==3 else 'ABCDEF45',
               roll_no='DEV_TEST_S1',amount=500,received_date=today,target_kind='invoice',target_id=9+i,fee_purpose='tuition',fee_description=reason)
        form.update(student_credit_id=s.sql("SELECT MAX(id) FROM student_fee_credits WHERE institution_id=1"),source_1_reference=code,source_2_reference='00771'+str(i))
    if a in ('reject_bank_deposit_claim','confirm_pending_admission_bank_claim_directly'):
        form.update(claim_id=1)
    if a=='reverse_unverified_bank_payment':
        s.sql("UPDATE fee_invoices SET paid_amount=500,status='paid' WHERE institution_id=1 AND id=16")
        s.sql("INSERT INTO fee_payments(institution_id,session_id,invoice_id,student_id,amount,payment_method,payment_date,recorded_by) VALUES(1,1,16,1,500,'bank_transfer',CURDATE(),4)")
        form.update(payment_id=s.sql('SELECT id FROM fee_payments WHERE institution_id=1 AND invoice_id=16'))
    if a in ('get_bank_suspense_payment_options','resolve_bank_suspense'):
        if 'suspense' not in ctx:
            s.call(actor,p,'stage_manual_bank_transaction',bank_name='DEV_TEST',reference_no='999991111112',paid_amount=500,paid_date=today,bank_transaction_id='DEV_TEST_SUSPENSE')
            ctx['suspense']=s.sql('SELECT MAX(id) FROM fee_payment_suspense WHERE institution_id=1')
        form.update(suspense_id=ctx['suspense'],target_reference='987654322011',ledger_posting_date=today)
    if a=='revoke_session':
        form.update(session_id=s.sql("SELECT MAX(id) FROM active_login_sessions WHERE institution_id=1 AND owner_user_id=2"))
    if a=='bulk_checkout':
        preview=s.call(actor,p,'preview_bulk_checkout',date=today)
        form.update(fingerprint=preview['fingerprint'])
    if a=='import_csv':
        upload=('csv_file','Roll No,Name,Class,Section,Technology,Department,Gender,Email,Phone\n26-CIT-71,Test Import,DEV_TEST_Year1,A,DEV_TEST_CIT,DEV_TEST_main,Male,dev_test_71@example.invalid,03000000071')
    if a=='update_student_photo':
        upload=('student_image',base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX7sAAAAASUVORK5CYII='))
    if a in ('preview_package_balance_run','issue_package_balance_run'):
        form.update(billing_mode='package_remaining')
    if a=='readmit_student':
        form.update(student_id=7,roll_number='26-CIT-77')
    if a=='direct_to_regular':
        form.update(student_id=8,admission_id=7,new_roll_number='26-CIT-88')
    if a=='correct_history_and_readmit':
        form.update(student_id=9,source_admission_id=8,dropout_date='2024-09-01',**{'successor_admission_ids[]':9})
    if a=='transfer_previous_admission_credit':
        src=int(s.sql("SELECT MIN(id) FROM fee_invoices WHERE institution_id=1 AND student_id=10"))
        form.update(student_id=10,source_invoice_id=src,request_key='DEV_TEST_'+('a'*32),**{'target_invoice_ids[]':src+1,'allocation_amounts[]':500})
    if a=='sbte_correct':
        current=s.call(actor,p,'sbte_registration_data',action_fetch='sbte_registration_data',student_id=2,session_id=1)
        form.update(decision='request',note=reason,registration_form_number='DEV_TEST_FIXED',form_issue_date=today,form_returned_date=today,sbte_forward_date=today,total_fees=4500,received_date=today,challan_number='DEV_TEST_CH',revision=current['registration']['revision'])
    if a=='change_exception':
        details=s.call(actor,p,'exceptions',id=ctx['paper'],candidate_id=2)
        form.update(candidate_id=2,key='fee-2',decision='request',input=dict(digest=details['digest'],expected=0,entry_id=details['entry_id'],reason=reason,reference='DEV_TEST evidence',expires_on=details['today']))
    if a=='copy_timetable':
        form.update(to_section='A',to_session_id=3)
    if a=='confirm_admission':
        sid=int(s.sql("SELECT student_id FROM admission_form_vouchers WHERE institution_id=1 AND id="+str(int(ctx['voucher']))))
        form.update(student_id=sid)
        s.sql(f"""UPDATE students SET student_image='DEV_TEST_photo.jpg',father_cnic='42101-1234567-1',gender='Male',dob='2008-01-02',
            cnic='42101-7654321-2',parent_phone='03007654321',place_of_birth='Karachi',address='DEV_TEST Address',
            permanent_address='DEV_TEST Address',nationality='Pakistani',previous_academic_record_status='complete',
            ssc_exam_passed='Matric',ssc_board='DEV_TEST Board',ssc_roll_no='DEV123',ssc_passing_year='2025',
            ssc_marks_obtained='800',ssc_total_marks='1100',ssc_grade='72.73',ssc_letter_grade='B',
            docs_marks_sheet=1,docs_photographs=1,docs_cnic_bform=1 WHERE institution_id=1 AND id={sid}""")
        rows=s.sql(f"SELECT id,total_amount,consumer_number FROM fee_invoices WHERE institution_id=1 AND student_id={sid} AND status='unpaid' ORDER BY id")
        for row in rows.splitlines():
            invoice,amount,ref=row.split('\t')
            response=actor.request('student_management/admission_collect_fees.php',dict(action='collect_invoice',invoice_id=invoice,amount=amount,ref=ref,method='cash',payment_date=today,payment_request_key='DEV_TEST_confirmation_'+invoice))
            notices=json.loads(actor.request('fixture-notice')[2])
            s.check(s.sql(f"SELECT status FROM fee_invoices WHERE institution_id=1 AND id={int(invoice)}")=='paid','Provisional collection '+str(notices)[:105])
    if a=='preview_conversion':
        form.update(id=1,input=dict(session_id=1,technology_id=1))
    if a=='legacy_results':
        form.update(id=1)
    if page=='student_fee_structure':
        target,concession={'request_lump_sum_10':(4,'LumpSum10'),'remove_settled_concession':(5,'None')}.get(a,(6,'Quarter'))
        form.update(student_id=target,concession_type=concession,external_reference='DEV_TEST_'+a)
        if a=='cancel_concession_request':
            form.update(request_id=s.sql("SELECT MAX(id) FROM fee_exemptions WHERE institution_id=1 AND student_id=6"))
    if a=='assign_approvers':
        actor=s.peer
        form.update(exemption_id=s.sql("SELECT MAX(id) FROM fee_exemptions WHERE institution_id=1 AND student_id=6"),**{'approver_user_ids[]':6})
    if a=='join_waitlist':
        s.sql("UPDATE technologies SET seat_capacity=1 WHERE id=1 AND dept_id=1 AND EXISTS(SELECT 1 FROM departments WHERE institution_id=1 AND id=1)")
        form.update(voucher_ref='V-777777')
    if a=='create_provisional':
        form.update(enrollment_date=today,admission_plan_id=2,tuition_plan_id=1,tuition_billing_mode='installments',installment_count=2,first_due_date=due,admission_due_date=due)
    if a in ('issue_scheduled_billing_run','export_scheduled_billing_preview'):
        form['selected_assignment_ids[]']=1
    if a=='assign_promise_dates':
        form.update(promise_due_date=due,**{'assignment_ids[]':2})
    if a=='update_future_fee_arrangement':
        form.update(student_id=3,assignment_id=2,billing_mode='installments',installment_count=2,recurring_amount=5000,next_due_date=due,arrangement_notes=reason)
    if a=='reschedule_package_invoices':
        ids=s.sql("SELECT id FROM fee_invoices WHERE institution_id=1 AND student_id=1 AND fee_assignment_id=1 AND status='unpaid' ORDER BY due_date,id").splitlines()
        form.pop('due_dates[0]')
        form.pop('due_dates[1]')
        for i,num in enumerate(ids):
            form[f'invoice_ids[{i}]']=num
            form[f'due_dates[{i}]']=s.sql(f'SELECT CURDATE()+INTERVAL {55+i*10} DAY')
    if a=='cancel_pending_transfer':
        form.update(request_id=s.sql("SELECT MAX(id) FROM student_transfer_requests WHERE institution_id=1"))
    if a.startswith('resend_invoice_'):
        form.update(id=4)
    if a=='correct_payment_collection_source':
        form.update(voucher_no='008701',amount=1200,received_date=today)
    if a in ('amend_collection_sources','get_collection_amendment_options'):
        form.update(reconciliation_id=1,sources=json.dumps([dict(source_kind='local_voucher',reference_no='008702',amount=1200,received_date=today)]))
    if a=='correct_collection_sources_batch':
        payment=s.sql("SELECT id FROM fee_payments WHERE institution_id=1 AND invoice_id=5 AND status='captured' LIMIT 1")
        form.update(corrections=json.dumps([dict(kind='local',payment_id=payment,voucher_no='008703',amount=500,received_date=today)]))
    if a in delivery.OTP or a==delivery.SMS:
        code,h,b=delivery.request(s,actor,p,form,a)
    elif get:
        code,h,b=actor.request(p+'?'+urlencode(form))
    else:
        code,h,b=actor.request(p,form,upload)
    if a=='join_waitlist':
        s.sql("UPDATE technologies SET seat_capacity=0 WHERE id=1 AND dept_id=1 AND EXISTS(SELECT 1 FROM departments WHERE institution_id=1 AND id=1)")
    if page=='provisional_admission' and code==200 and not get:
        match=re.search(rb'role="alert">\s*([^<]+)',b)
        if match:
            return 'Review',match[1].decode(errors='replace').strip()[:145]
    if a=='find_fee' and code==302 and 'ref=987654321002' in h.get('Location',''):
        return 'Rendered','Invoice reference preserved on lookup redirect'
    if code in (302,303) and page in ('admission_collect_fees','admission_form_vouchers','student_fee_structure','provisional_admission','fee_concession_case'):
        notices=json.loads(actor.request('fixture-notice')[2])
        if notices:
            n=next(iter(notices.values()))
            if isinstance(n,list):
                n={'status':n[0],'message':n[1]}
            code,b=200,json.dumps(n).encode()
    if page=='announcements' and code==200:
        count=s.sql("SELECT COUNT(*) FROM announcements WHERE institution_id=1 AND title='DEV_TEST local'")
        if a=='add_announcement' and count=='1':
            ctx['announcement']=True
            return 'Saved','Announcement found'
        if a=='delete_announcement' and count=='0' and ctx.get('announcement'):
            return 'Saved','Announcement removed'
    if a=='print_slips' and code==200 and b'Student Credential Slips' in b:
        return 'Rendered','Credential slip page loaded'
    if code==200 and 'attachment' in h.get('Content-Disposition','') and len(b)>20 and b'<html' not in b.lower():
        return 'Download','Attachment received'
    try:
        data=json.loads(b)
    except ValueError:
        data={}
    if not isinstance(data,dict):
        data={}
    if code==200 and (data.get('status')=='success' or data.get('success') is True):
        if a in delivery.OTP:
            receipt=s.tmp/'receipt'
            s.check(receipt.exists() and receipt.read_text()==delivery.OTP[a],'Local OTP receipt mismatch')
            return 'Fixture','Local SMTP recipient and OTP matched the active staff session'
        if a==delivery.SMS:
            return 'Fixture','Local SMS worker verified recipient, invoice, balance and single provider acceptance'
        if a=='sbte_bulk_forward' and data.get('sent_count')!=1:
            return 'Review','Expected exactly one board dispatch'
        if a=='import_csv' and s.sql("SELECT COUNT(*) FROM students WHERE institution_id=1 AND roll_no='26-CIT-71'")!='1':
            return 'Review',data.get('message','Student import missing')
        if a=='update_student_photo':
            filename=s.sql("SELECT student_image FROM students WHERE institution_id=1 AND id=2")
            s.check(re.fullmatch(r'student_\d{8}_\d{6}_[a-f0-9]{12}\.png',filename),'Unexpected image filename')
            image=Path('uploads/student_images')/filename
            s.check(image.read_bytes()==upload[1],'Uploaded image mismatch')
            image.unlink()
        if a=='import_historic_csv':
            def count():
                return s.sql("SELECT COUNT(*) FROM fee_invoices i JOIN fee_payments p ON p.invoice_id=i.id AND p.institution_id=i.institution_id WHERE i.institution_id=1 AND i.consumer_number='DEV_TEST_001' AND i.status='paid' AND p.status='captured' AND p.amount=500")
            s.check(data.get('created')==1 and count()=='1','Imported payment missing')
            again=json.loads(actor.request(p,form,upload)[2])
            s.check(again.get('skipped')==1 and count()=='1','Duplicate receipt on replay')
            bad=upload[1].replace('DEV_TEST_001','DEV_TEST_002')+'\n'+upload[1].splitlines()[1].replace('2,DEV_TEST_001','999999,DEV_TEST_003')
            rejected=json.loads(actor.request(p,form,(upload[0],bad))[2])
            s.check(rejected.get('status')=='error' and s.sql("SELECT COUNT(*) FROM fee_invoices WHERE institution_id=1 AND consumer_number='DEV_TEST_002'")=='0','Batch rollback failed')
            s.check(s.sql(mail_count)==queued_before,'Historic import queued new email')
            return 'Saved','Payment verified, replay skipped, invalid batch rolled back, no new email queued'
        if a=='preview_entry':
            s.call(s.full,p,'record_entry',id=ctx['paper'],digest=data['data']['digest'])
        if a=='teacher_sheet' and data['data']['members']:
            m=next(member for member in data['data']['members'] if member['candidate_id']==1)
            ctx['entry']={k:m[k] for k in ('candidate_id','entry_id','revision','digest')}
        if a=='preview_subjects':
            ctx['review']=data.get('review','')
        if a=='validate_import_csv':
            ctx['books']=data.get('rows',data.get('valid_rows',data.get('data',[])))
        previews={'preview_bulk_one_off_run':'key','preview_package_balance_run':'package','preview_scheduled_billing_run':'scheduled'}
        if a in previews:
            ctx[previews[a]]=data.get('preview_key') or (data.get('data') or {}).get('preview_key','')
        if a=='collect_invoice':
            ctx['cash']=int(data.get('payment_id') or 1)
        if a=='batch_init':
            ctx['job']=data.get('job_id',0)
            ctx['chunk']=','.join(map(str,data.get('student_ids',[])))
        if a=='post_bank_scroll_rows':
            s.check(float(s.sql('SELECT paid_amount FROM fee_invoices WHERE institution_id=1 AND id=1'))==1000,'Payment missing')
            ctx['approvals'].append(('Bank statement','Passed','Full uploaded, checker approved, poster posted, payment checked'))
        return 'Accepted','Signed staff success response'
    msg=str(data.get('message') or data.get('error') or '')
    if not msg:
        msg=' '.join(re.sub('<[^>]*>',' ',b.decode(errors='replace')).split())[:100]
    if a=='get_refund_history' and code==400 and data.get('error')=='UNKNOWN_ACTION':
        return 'Retired','Unknown action confirmed'
    if page=='students' and 'disabled' in msg.lower() and a in ('add_student','bulk_delete','delete_student','import_csv'):
        return 'Retired',msg
    expected={'bulk_status_update':'Bulk status rewriting is disabled','sync_license':'Access Denied',
              'mark_paid':'Please collect admission form fees','force_delete_subject':'Use Archive',
              'set_profile_lock':'Only an Administrator','administrative_reinstate':'Only Super Admin',
              'delete':'Circulation history is immutable','process_sms_queue':'system scheduler',
              'process_queue':'blocks on-demand','student_delete_execute':'fresh verification code'}
    if a=='retry_form_accounting':
        expected[a]='Accounting entry is already posted'
    if page=='admission_form_vouchers' and a in ('restore_expired_admission','reset_provisional_admission','recover_deleted_voucher','reconcile_recovered_payment'):
        expected[a]='Super Admin'
    if page=='institution_profile':
        expected[a]='super-administrator access' if a=='test_smtp' else 'installation-owner access'
    if code in (200,403,409) and a in expected and expected[a] in msg:
        return 'Expected',msg
    if 'Call to undefined method' in msg:
        return 'Defect',msg[:120]
    return 'Review','HTTP '+str(code)+' '+msg[:120]

# Parse the current PHP, including method scope, without executing any portal code.
TOKENS=r"""
$files=json_decode(stream_get_contents(STDIN),true);
$out=[];
foreach($files as $file){
    $name='global'; $level=0; $base=null; $decl=false; $line=1;
    foreach(token_get_all(file_get_contents($file),TOKEN_PARSE) as $t){
        if(!is_array($t)){
            if($t==='{')++$level;
            if($t==='}' && --$level===$base){$name='global';$base=null;}
            if($t==='(')$decl=false;
            continue;
        }
        [$kind,$text,$line]=$t;
        if($kind===T_FUNCTION)$decl=true;
        if($kind===T_STRING){
            if($decl){$name=$text;$base=$level;$decl=false;}
            $out[$file]['symbols'][$text][]=$line;
        }
        if($kind===T_CURLY_OPEN || $kind===T_DOLLAR_OPEN_CURLY_BRACES)++$level;
        if($kind===T_CONSTANT_ENCAPSED_STRING)$out[$file]['strings'][substr($text,1,-1)][]=[$name,$line];
    }
}
echo json_encode($out,JSON_THROW_ON_ERROR);
"""

def trace(s,refs):
    exam='academic_policies_ajax'
    routes={
        'AcademicExamExceptions':('changeException',exam,'changeException'),
        'AcademicExamMarks':('prepareMarkChange saveMarkBatch',exam,'writeMarks'),
        'AcademicExamPermits':('changePermits',exam,'changePermits'),
        'AcademicExamRoster':('changeRoster',exam,'changeRoster'),
        'BackupService':('handleAction','system_backups','handleAction'),
        'FeeExemptionService':('decide','includes/FeeExemptionService','decide'),
        'FeePaymentService':('voidPayment','fees','voidPayment'),
        'HomeworkService':('handleGradingAction','homework_review','handleGradingAction'),
        'InstitutionService':('handleSetupWizardAction','setup_wizard_ajax','handleSetupWizardAction'),
        'SbteDispatchCorrections':('changeDispatch','students','changeDispatch'),
        'SmsService':('executeDebugAction','sms_debug','executeDebugAction'),
        'StudentService':('changeStudentFeePackage','student_fee_structure','changeStudentFeePackage'),
        'app_context':('global','student_credential_settings','@print_slips'),
        'url_helpers':('enforceCleanAppRoute','includes/url_helpers','enforceCleanAppRoute'),
    }
    links={}
    for p,a in sorted(refs):
        stem=Path(p).stem
        if stem=='AcademicExamPublication':
            fn='activateCycle' if a in ('managed','paused','cancelled') else 'publish'
            entry=(fn,exam,fn)
        elif stem=='LibraryService':
            if a in ('ignore','accept_scan'):
                entry=('reconcileAuditDiscrepancies','library_audit','reconcileAuditDiscrepancies')
            else:
                entry=('handleBulkAction','library_bulk_action','handleBulkAction')
        elif p=='install/index.php':
            entry=('global','install/index','@action')
        elif p=='student_management/index.php':
            entry=('global','system_backups','handleAction') if 'gdrive' in a else ('global','finance_dashboard' if a=='export_finance_rollup' else 'student_credential_settings','@'+a)
        else:
            entry=routes[stem]
        scope,caller,symbol=entry
        links[p,a]=(scope,('' if '/' in caller else 'student_management/')+caller+'.php',symbol)
    files={p for p,a in refs}|{c for _,c,_ in links.values()}
    s.check(all(re.fullmatch(r'(?:includes|student_management|install)/\w+\.php',p) for p in files),'Unexpected path')
    parsed=json.loads(s.run([s.php,'-n','-r',TOKENS],input=json.dumps(sorted(files)).encode()))
    for (p,a),(scope,c,symbol) in links.items():
        hits=[(fn,n) for fn,n in parsed[p].get('strings',{}).get(a,[]) if fn in scope.split()]
        other=[n for fn,n in parsed[c]['strings'].get(symbol[1:],[])] if symbol.startswith('@') else parsed[c]['symbols'].get(symbol,[])
        state='Linked' if hits and other else 'Review'
        yield p,a,state,', '.join(f'{fn} L{n}' for fn,n in hits[:3]) or scope,c,symbol,','.join(map(str,other[:3]))
def start(s,inventory):
    with (s.out/'ExtendedTransactionRun.csv').open(encoding='utf-8-sig') as f:
        rows=list(csv.DictReader(f))
    denied={(r['Controller'],r['Action']) for r in rows if r['Outcome']=='Denied'}
    refs={(r['Controller'],r['Action']) for r in rows if r['Outcome']=='Source only'}
    keys=[('student_management/'+page+'.php',a) for page,actions in STAFF.items() for a in actions.split()]
    s.check(len(rows)==317 and {(r['Controller'],r['Action']) for r in rows}==inventory and
            len(keys)==202 and set(keys)==denied and len(refs)==78,'Unexpected inventory')
    print('202 staff cases, 78 reference checks and',len(SERVICES),'supplemental suites')
    links=list(trace(s,refs))
    for row in links:
        if row[2]=='Review':
            print(*row)
    print(Counter(r[2] for r in links))
    if s.opts.plan:
        return
    with s.sandbox():
        write(s,'AuthorizedReferences',['File','Token','Outcome','Scope','Linked file','Symbol','Lines'],links)
        s.full=s.Staff('full',1)
        s.limited=s.Staff('none',2)
        s.peer=s.Staff('review',4)
        s.policy_setup()
        s.call(s.full,'student_management/library_books.php','add_book',title='DEV_TEST Lib',author='DEV_TEST Author',quantity=2)
        ctx=dict(approvals=[('Scoring policy','Passed','Author and unprivileged staff refused, peer approved, replay refused, saved state verified')],today=s.sql('SELECT CURDATE()'),due=s.sql('SELECT DATE_ADD(CURDATE(),INTERVAL 20 DAY)'),
                 checker=s.Staff('checker',7),poster=s.Staff('poster',6))
        ctx.update(start=s.sql("SELECT UTC_TIMESTAMP()-INTERVAL 1 HOUR"),end=s.sql("SELECT UTC_TIMESTAMP()+INTERVAL 3 HOUR"),
                   yesterday=s.sql("SELECT CURDATE()-INTERVAL 1 DAY"),later=s.sql("SELECT CURDATE()+INTERVAL 45 DAY"))
        try:
            paper(s,ctx)
        except (RuntimeError,KeyError) as exc:
            print('Paper fixture',str(exc)[:120],flush=True)
        try:
            v=s.call(s.full,'student_management/admission_form_vouchers.php','create_voucher',
                     candidate_name='Test Applicant',father_name='Test Parent',phone='03000000000',session_id=1,
                     email='dev_test_local@example.invalid',technology_id=1,due_date=ctx['due'],response_format='json')
            ctx.update(voucher=v['id'],ref=v['voucher_no'])
        except (RuntimeError,KeyError) as exc:
            print('Voucher fixture',str(exc)[:120])
        order='stage_pasted_bank_transactions post_bank_scroll_rows preview_entry change_permits change_roster cancel_schedule change_window teacher_sheet teacher_marks mark_history stage_manual_bank_transaction batch_init batch_chunk batch_finalize save_finance_follow_up revoke_session retry_log bulk_checkout delete_log mark_returned bulk_get_tokens find_invoice_by_ref collect_invoice adjust_payment_date correct_payment_collection_source get_collection_amendment_options amend_collection_sources lookup_emergency_voucher_student collect_emergency_voucher credit_options correct_collection_sources correct_emergency_collection_source refund_credit issue_refund reassign_credit retry_credit validate_import_csv preview_subjects collect_admission_form_voucher preview_bulk_one_off_run export_bulk_one_off_preview bulk_generate preview_scheduled_billing_run export_scheduled_billing_preview issue_scheduled_billing_run assign_promise_dates update_future_fee_arrangement preview_package_balance_run issue_package_balance_run reschedule_package_invoices update_document_status update_status prepare_enrollment sbte_registration_save sbte_bulk_forward sbte_correct complete_enrollment amend_concession assign_approvers cancel_concession_request request_lump_sum_10 remove_settled_concession roll_preview create_provisional confirm_admission join_waitlist complete_admission change_roll_number preview_transfer_shift_roll preview_transfer_technology_roll request_transfer_fee_override_otp transfer_shift cancel_pending_transfer transfer_technology'
        early=order.split()
        results=[]
        for p,a in sorted(keys,key=lambda k: early.index(k[1]) if k[1] in early else (200 if k[0].endswith('save_modules.php') else 100)):
            try:
                result,msg=staff(s,p[19:-4],a,ctx)
            except (RuntimeError,ValueError,KeyError,TypeError,IndexError,AttributeError,StopIteration) as exc:
                result,msg='Review',str(exc)
            msg=' '.join(msg.replace(s.password,'[hidden]').split())[:150]
            print(result,p[19:-4],a,msg.encode('ascii','replace').decode(),flush=True)
            results.append((p,a,result,msg))
            write(s,'AuthorizedTransactions',['Controller','Action','Outcome','Evidence'],results)
        write(s,'AuthorizedApprovals',['Workflow','Outcome','Evidence'],ctx['approvals']+[
            (name,'Review','Sequence incomplete, see transaction evidence') for name in ('Exam paper','Permit control','Bank statement')
            if not any(row[0]==name for row in ctx['approvals'])])
        for user in (s.full,s.limited,s.peer,ctx['checker'],ctx['poster']):
            user.request('auth/logout.php')
        print(Counter(row[2] for row in results))
        suites_ok=service_cases(s)
        if not summarize(s.out) or not suites_ok:
            raise SystemExit(1)


def summarize(folder):
    import portal_delivery as delivery
    """Read-only result check. Never load portal code or connect to MariaDB."""
    def read(name):
        with (folder/(name+'.csv')).open(encoding='utf-8-sig',newline='') as f:
            return list(csv.DictReader(f))
    prior=read('ExtendedTransactionRun')
    cases=read('AuthorizedTransactions')
    links=read('AuthorizedReferences')
    approvals=read('AuthorizedApprovals')
    suites=read('AuthorizedSuites')
    runs={r['Run'] for group in (cases,links,approvals,suites) for r in group}
    if len(runs)!=1 or not next(iter(runs)):
        raise ValueError('Different or missing run IDs. Wait for the run to finish.')
    def check(rows,expected,size,key):
        if len(rows)!=size or len(expected)!=size or {key(r) for r in rows}!=expected:
            raise ValueError('Incomplete or changed inventory. Expected '+str(size)+' unique rows.')
    def previous(status):
        return {(r['Controller'],r['Action']) for r in prior if r['Outcome']==status}
    check(cases,previous('Denied'),202,lambda r:(r['Controller'],r['Action']))
    if {r['Action'] for r in cases if r['Outcome']=='Fixture'} != set(delivery.OTP) | {delivery.SMS}:
        print('Missing or unexpected delivery fixture results')
        return False
    check(links,previous('Source only'),78,lambda r:(r['File'],r['Token']))
    check(approvals,{'Exam paper','Permit control','Scoring policy','Bank statement'},4,lambda r:r['Workflow'])
    check(suites,{'tests/test_'+name+'.php' for name in SERVICES},len(SERVICES),lambda r:r['Suite'])
    print('Verified report inventory for',next(iter(runs)))
    for name,rows in [('Staff',cases),('Static references',links),('Approvals',approvals),('Service fixtures',suites)]:
        print(name,dict(Counter(r['Outcome'] for r in rows)))
    issues={}
    for row in cases:
        if row['Outcome'] in ('Review','Defect'):
            issues.setdefault(row['Controller'],[]).append(row['Action'])
    for controller,actions in sorted(issues.items()):
        print(controller,', '.join(actions))
    for entry in suites:
        if entry['Outcome']!='Passed':
            print('Check',entry['Suite'])
    print('Reports in',folder)
    return (all(r['Outcome'] in ('Accepted','Saved','Rendered','Download','Expected','Retired','Fixture') for r in cases)
            and all(r['Outcome']=='Linked' for r in links)
            and all(r['Outcome']=='Passed' for r in approvals+suites))


if __name__=='__main__':
    try:
        ok=summarize(Path(__file__).resolve().parents[1]/'Plan and Management of the Project/Permission Audit')
    except (OSError,KeyError,ValueError) as error:
        raise SystemExit('Cannot verify reports. '+str(error))
    raise SystemExit(0 if ok else 1)
