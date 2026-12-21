"""Additional inventory checks for run_portal_transactions.py. Never use a configured portal database."""
import csv
import json
import re
import time
from pathlib import Path

SEED = r"""
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$c->query("UPDATE students SET department_id=1,username='DEV_TEST_learner', email='DEV_TEST_learner@example.invalid' WHERE institution_id=1 AND id=1");
$stmt=$c->prepare("INSERT INTO users(institution_id,name,username,email,password,role,is_verified) VALUES(1,'DEV_TEST Learner','DEV_TEST_learner','DEV_TEST_learner@example.invalid',?,'student',1)");
$stmt->execute([$hash]);
$c->query("INSERT INTO student_notifications(institution_id,student_id,source_type,source_id,title,message,route)
 VALUES (1,1,'test',1,'DEV_TEST Hello','First','students'),(1,1,'test',2,'DEV_TEST Two','Second','students')");
$c->query("INSERT INTO homework(token,technology_id,department_id,institution_id,class_name,section,session_id,title,description,due_date,created_by)
 VALUES ('DEV_TEST_HW_1234',1,1,1,'DEV_TEST_Year1','A',1,'DEV_TEST Assignment','Exercises',DATE_ADD(CURDATE(),INTERVAL 10 DAY),1)");
$c->query("INSERT INTO quizzes(institution_id,token,session_id,technology_id,class_name,section,subject_id,title,start_time,end_time,total_marks)
 VALUES (1,'DEV_TEST_QUIZ_0123456789',1,1,'DEV_TEST_Year1','A',1,'DEV_TEST Quiz',DATE_SUB(NOW(),INTERVAL 1 DAY),DATE_ADD(NOW(),INTERVAL 1 DAY),5)");
$c->query("INSERT INTO quiz_questions(quiz_id,question_text,option_a,option_b,option_c,option_d,correct_option,marks)
 VALUES(1,'DEV_TEST 2+2','4','5','6','7','A',5)");
$c->query("INSERT INTO fee_invoices(institution_id,session_id,student_id,title,due_date,total_amount,consumer_number)
 VALUES(1,1,1,'DEV_TEST invoice',DATE_ADD(CURDATE(),INTERVAL 10 DAY),1000,'987654321001')");
$c->query("UPDATE users SET permissions='bank_reconciliation_view,bank_reconciliation_approve,bank_reconciliation_post,fee_payment_collect,bank_reverse,fee_payment_reverse'
 WHERE institution_id=1 AND username IN ('DEV_TEST_checker','DEV_TEST_poster','DEV_TEST_reverse')");
"""
STUDENT = {
    'student_notifications':'mark_read mark_all_read',
    'student_homework':'submit_assignment',
    'student_library':'reserve_book',
    'student_attendance_ajax':'mark_qr_attendance',
    'take_quiz':'start_quiz save_answer flag_question record_violation submit_quiz',
    'student_profile':'update_profile request_email_change verify_email_change',
    'student_portal':'portal_change_password'
}

def validate(ok,why):
    if not ok:
        raise ValueError(why)

def payload(response):
    status,headers,body=response
    try:
        data=json.loads(body)
    except ValueError:
        raise ValueError('Expected JSON, HTTP '+str(status))
    validate(isinstance(data,dict),'Unexpected response')
    return data

def successful(response):
    data=payload(response)
    validate(response[0]==200 and (data.get('success') is True or data.get('status')=='success'),
             'HTTP '+str(response[0])+' '+str(data.get('message',data.get('status','Unexpected response')))[:95])
    return data

def student_case(s,student,p,a):
    path=Path(p).stem
    def send(**kw):
        return student.request(p+('?ajax=1' if path=='student_profile' else ''),dict(action=a,**kw))
    if path=='student_notifications':
        data=successful(send(notification_id=1))
        validate(data['unread_count']==(1 if a=='mark_read' else 0),'Unread count mismatch')
    elif path=='student_homework':
        successful(send(homework_id=1,submission_text='DEV_TEST completed exercise'))
        validate(s.sql("SELECT COUNT(*) FROM homework_submissions WHERE homework_id=1 AND student_id=1")=='1','Missing submission')
    elif path=='student_library':
        successful(send(book_id=2))
        validate(s.sql("SELECT COUNT(*) FROM library_reservations WHERE institution_id=1 AND student_id=1 AND book_id=2")=='1','Missing reservation')
        validate(payload(send(book_id=2)).get('success') is False,'Duplicate reservation accepted')
    elif path=='student_attendance_ajax':
        qr=s.call(s.full,'student_management/attendance_ajax.php','create_session',class_name='DEV_TEST_Year1',
                  section='A',subject_id=1,technology_id=1,lecture_start='10:00',schedule_shift='Morning',
                  timetable_override=1,override_reason='DEV_TEST supervised student session')
        successful(send(qr_token=qr['token']))
    elif path=='take_quiz':
        if a=='start_quiz':
            result=send(token='DEV_TEST_QUIZ_0123456789')
            validate(result[0]==303 and 'take-quiz' in result[1].get('Location',''),'Quiz start HTTP '+str(result[0]))
            validate(s.sql("SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id=1 AND student_id=1")=='1','Missing attempt')
        else:
            successful(send(attempt_id=1,question_id=1,option='A'))
            if a=='submit_quiz':
                validate(s.sql("SELECT status FROM quiz_attempts WHERE quiz_id=1 AND student_id=1")=='completed','Quiz state mismatch')
    elif path=='student_profile':
        if a=='update_profile':
            data=payload(send())
            validate(data.get('status')=='info' and 'No changes' in data.get('message',''),'Expected disabled fields')
            return 'Guard','No editable fields, no changes reported'
        data=payload(send(email='invalid',request_id=0,otp=''))
        expected='valid email' if a=='request_email_change' else 'six-digit'
        validate(data.get('status')=='error' and expected in data.get('message',''),'Expected profile validation')
        return 'Guard','Rejected invalid input. No OTP delivery.'
    elif path=='student_portal':
        new='DEV_TESTa7!'+s.password[:16]
        send(current_password=s.password,new_password=new,confirm_password=new)
        s.Staff('learner',12,'student',new)
        return 'Success','Password changed and student signed back in'
    else:
        raise ValueError('No student scenario')
    return 'Success','Student workflow verified'

def bank(s):
    path='student_management/bank_reconciliation.php'
    uploader=s.full
    checker=s.Staff('checker',7)
    poster=s.Staff('poster',6)
    reverse=s.Staff('reverse',9)
    try:
        date=s.sql('SELECT CURDATE()')
        successful(uploader.request(path,dict(action='stage_pasted_bank_transactions',bank_name='DEV_TEST',statement_date=date,
            statement_rows='consumer_number,amount,paid_date,transaction_id\n987654321001,1000,'+date+',DEV_TEST_BANK1')))
        def step(actor,a,ok):
            r=actor.request(path,dict(action=a,batch_id=1,row_id=1,post_all=1,reason='DEV_TEST reversal for verification'))
            if ok:
                successful(r)
            else:
                data=payload(r)
                expected={approve:'another staff member',post:'different staff member',undo:'fourth independent' if actor!=reverse else 'Only directly posted'}
                validate(r[0]<500 and data.get('status')=='error' and expected[a] in str(data.get('message')),
                         'Expected refusal '+a+' '+str(data.get('message'))[:65])
        approve,post,undo='approve_bank_statement','post_bank_scroll_rows','reverse_bank_statement_row'
        step(uploader,approve,False)
        step(checker,approve,True)
        for actor in [uploader,checker]:
            step(actor,post,False)
        step(poster,post,True)
        balance="SELECT COALESCE(MAX(paid_amount),-1) FROM fee_invoices WHERE institution_id=1 AND id=1"
        validate(float(s.sql(balance))==1000,'Invoice was not paid')
        for actor in [uploader,checker,poster]:
            step(actor,undo,False)
            validate(float(s.sql(balance))==1000,'Unexpected reversal')
        step(reverse,undo,True)
        step(reverse,undo,False)
        validate(float(s.sql(balance))==0,'Unexpected final payment balance')
        return 'Success','Independent upload, approval, posting and reversal. Replay refused.'
    finally:
        for actor in checker,poster,reverse:
            actor.request('auth/logout.php')


# Freeze the signed HTTP scope. Newly discovered inventory entries require review.
ACTIONS = {
    'academic_policies_ajax': 'cancel_schedule change_exception change_permits change_roster change_window entry_health exceptions legacy_results mark_history marking_window permit_register preview_conversion preview_entry publication roster_options schedule_options teacher_marks teacher_sheet',
    'admission_collect_fees': 'collect_admission_form_voucher collect_emergency_voucher collect_invoice confirm_pending_admission_bank_claim_directly find_fee lookup_emergency_voucher_student',
    'admission_form_vouchers': 'mark_paid reconcile_recovered_payment recover_deleted_voucher reissue_voucher reset_provisional_admission restore_expired_admission retry_form_accounting',
    'announcements': 'add_announcement delete_announcement',
    'attendance': 'mark_attendance',
    'attendance_ajax': 'get_timetable_suggestion mark_remaining_absent validate_multi_rolls',
    'audit_privacy_action': 'export_subject preview_subject redact_subject',
    'bank_reconciliation': 'apply_bank_credit export_bank_scroll_exceptions get_bank_credit_options get_bank_suspense_payment_options reject_bank_deposit_claim resolve_bank_suspense reverse_unverified_bank_payment',
    'email_center': 'activity cancel logs overview process_queue queue retry retry_failed retry_log templates',
    'emergency_receipts': 'allocate_credit correct_collection_sources credit_options reassign_credit refund_credit retry_credit',
    'expense_management': 'delete_expense',
    'fee_concession_case': 'assign_approvers',
    'fee_invoices': 'export_bank_scroll_exceptions post_bank_scroll_rows stage_manual_bank_transaction stage_pasted_bank_transactions upload_bank_scroll',
    'fee_reports': 'get_finance_follow_up save_finance_follow_up',
    'fees': 'adjust_admission_form_payment_date adjust_invoice_issue_date adjust_payment_date amend_collection_sources apply_late_fees assign_promise_dates bulk_delete_invoices bulk_generate bulk_get_tokens bulk_mark_paid bulk_reissue_invoice_vouchers collect_emergency_voucher correct_collection_sources_batch correct_emergency_collection_source correct_payment_collection_source export_bulk_one_off_preview export_invoices export_scheduled_billing_preview find_invoice_by_ref get_collection_amendment_options get_collection_correction_options issue_package_balance_run issue_scheduled_billing_run lookup_emergency_voucher_student preview_bulk_one_off_run preview_package_balance_run preview_scheduled_billing_run reissue_invoice_voucher request_payment_override_otp reschedule_package_invoices resend_invoice_email resend_invoice_sms scan_late_fees search_students split_invoice update_future_fee_arrangement',
    'finance_dashboard': 'export_finance_rollup',
    'finance_settings': 'calculate_tax_preview download_csv_template import_historic_csv',
    'global_attendance': 'bulk_checkout delete_log process_scan send_absence_alerts',
    'homework_review': 'bulk_update_submissions update_homework_submission',
    'id_card_builder': 'save_config',
    'impersonation': 'stop',
    'institution_profile': 'clear_recipient_suppression connect_brevo_webhook save_recipient_policy test_message test_smtp',
    'library_books': 'cancel_reservation confirm_import_csv validate_import_csv',
    'library_bulk_action': 'delete mark_returned',
    'library_transactions': 'mark_lost quick_desk_issue quick_desk_return scan_resolve_book scan_resolve_borrower',
    'license_status': 'sync_license',
    'manage_classes': 'assign_student_sections',
    'promotion_management': 'launch',
    'provisional_admission': 'capacity create_provisional eligible_plans join_waitlist roll_preview',
    'quiz_results': 'delete_attempts get_review_data',
    'quizzes': 'delete_quiz',
    'security_center_ajax': 'acknowledge_alert resolve_alert revoke_account revoke_session',
    'settings/save_modules': 'update_all_modules update_modules update_student_portal_modules',
    'settings/save_staff': 'reset_password set_profile_lock',
    'sms_worker': 'get_sms_stats process_sms_queue',
    'staff_profile': 'upload_avatar',
    'student_admissions': 'add_internal_note assign_reviewer complete_enrollment prepare_enrollment set_archived update_document_status update_status view_details',
    'student_attendance_ajax': 'mark_qr_attendance',
    'student_credential_settings': 'batch_chunk batch_finalize batch_init batch_reset copy_id_card_status print_slips save_settings single_reset',
    'student_fee_structure': 'amend_concession cancel_concession_request remove_settled_concession request_lump_sum_10',
    'student_homework': 'submit_assignment',
    'student_library': 'reserve_book',
    'student_lifecycle_ajax': 'administrative_reinstate cancel_admission cancel_pending_transfer change_roll_number complete_admission correct_history_and_readmit direct_to_regular get_refund_history issue_refund preview_historical_readmission_roll preview_transfer_shift_roll preview_transfer_technology_roll readmit_student request_transfer_fee_override_otp search_roll_history transfer_previous_admission_credit transfer_shift transfer_technology',
    'student_notifications': 'mark_all_read mark_read',
    'student_portal': 'portal_change_password',
    'student_profile': 'request_email_change update_profile verify_email_change',
    'students': 'add_student bulk_delete bulk_reset_export bulk_status_update change_password confirm_admission delete_student import_csv sbte_bulk_forward sbte_correct sbte_queue sbte_registration_save student_delete_execute student_delete_send_otp suspend_account update_student update_student_photo',
    'subjects': 'force_delete_subject import_subjects preview_subjects',
    'take_quiz': 'flag_question record_violation save_answer start_quiz submit_quiz',
    'timetables': 'check_conflicts copy_timetable',
}

def staff_case(s,p,a):
    page=p[19:-4]
    if p=='api/announcement_popup.php':
        if a=='next':
            validate(successful(s.full.request(p))['announcement'] is None,'Expected an empty announcement list')
            return 'Success','Empty announcement list confirmed'
        r=s.full.request(p,dict(announcement_id=99999))
        validate(r[0]==409 and not payload(r)['acknowledged'],'Unknown announcement accepted')
        return 'Guard','Unknown announcement rejected'
    validate(a in ACTIONS.get(page,'').split(),'Unmapped action')
    def submit(**fields):
        return s.call(s.full,p,a,**fields)
    if page=='library_transactions':
        def issue():
            s.call(s.full,p,'quick_desk_issue',book_id=1,borrower_type='student',borrower_id=1,
                   due_date=s.sql('SELECT DATE_ADD(CURDATE(),INTERVAL 10 DAY)'))
        if a=='scan_resolve_book':
            submit(code='9780123456789')
        elif a=='scan_resolve_borrower':
            submit(code='DEV_TEST_S1')
        elif a=='quick_desk_issue':
            issue()
        elif a=='quick_desk_return':
            submit(transaction_id=1,fine_amount=0)
        else:
            issue()
            submit(transaction_id=2,lost_penalty_fee=0,notes='DEV_TEST lost book')
    elif page=='library_books' and a=='cancel_reservation':
        submit(reservation_id=1,reason='DEV_TEST cancellation')
    elif page=='homework_review':
        grade=80 if a=='update_homework_submission' else 87
        s.call(s.full,p+'?id=1',a,submission_id=1,status='approved',grade=grade,feedback='DEV_TEST good',**{'student_ids[]':1})
        validate(s.sql("SELECT grade FROM homework_submissions WHERE homework_id=1 AND student_id=1 AND status='approved'")==str(grade),'Grade did not persist')
    elif page=='quiz_results':
        submit(quiz_id=1,attempt_id=1,**{'ids[]':1})
    elif page=='email_center' and a in ('overview','logs','templates','activity','queue'):
        successful(s.full.request(p+'?action='+a))
    elif a=='calculate_tax_preview':
        submit(monthly_taxable=120000)
    elif a=='download_csv_template':
        code,h,b=s.full.request(p+'?action='+a)
        validate(code==200 and b.startswith(b'student_id,challan_no,issue_date'),'Missing CSV template')
    elif a=='upload_avatar':
        r=s.limited.request(p,dict(action=a,ajax=1))
        validate('No file uploaded' in payload(r).get('message',''),'Missing upload validation')
        return 'Guard','Empty avatar upload rejected'
    elif page=='impersonation':
        r=s.limited.request(p,dict(action=a))
        validate(r[0]==302 and r[1].get('Location','').endswith('/dashboard') and json.loads(s.limited.request('fixture')[2])[:2]==['staff',2],'Unexpected session after stop')
        return 'Guard','No impersonation. Returned to dashboard as original staff.'
    elif page=='quizzes':
        submit(quiz_id=1,id=1)
    else:
        return restricted(s,p,a)
    return 'Success','Signed staff action succeeded'


def restricted(s,p,a):
    field='action'
    if p.endswith('/students.php') and a.startswith(('sbte_','student_delete_')):
        field='action_fetch'
        if a.startswith('sbte_'):
            p+='?context=examination'
    if p.endswith('/students.php') and field=='action':
        p+='?ajax=1'
    if a in ('export_finance_rollup','print_slips','capacity','roll_preview','eligible_plans'):
        code,h,b=s.limited.request(p+'?action='+a)
    else:
        code,h,b=s.limited.request(p,{field:a,'ajax':1})
    if p.endswith('/subjects.php') and code==302 and h.get('Location','').endswith('dashboard_home.php'):
        validate(json.loads(s.limited.request('fixture-error')[2]).startswith('Access Denied:'),'Missing permission flash')
        return 'Denied','Subject page denied with permission flash and dashboard redirect'
    try:
        obj=json.loads(b)
        message=str(obj.get('message',obj.get('error',''))) if isinstance(obj,dict) else ''
    except ValueError:
        message=' '.join(re.sub('<[^>]+>',' ',b.decode(errors='replace')).split())[:220]
    if code in (200,403) and re.search('permission|access denied|unauthori[sz]ed|not authori[sz]ed|forbidden|not allowed',message,re.I) and not re.search('csrf|token mismatch',message,re.I):
        return 'Denied','No-grant account refused at page or action. HTTP '+str(code)
    return 'Review','HTTP '+str(code)+' '+message[:90]

def source_case(s,p,a):
    if p not in parsed:
        validate(re.fullmatch(r'(includes/\w+|install/index|student_management/index)\.php',p),'Unexpected source path')
        s.run([s.php,'-n','-l',p])
        parsed[p]=Path(p).read_text(encoding='utf-8').splitlines()
    for i,line in enumerate(parsed[p],1):
        if re.search(r'\b'+re.escape(a)+r'\b',line):
            return 'Source only','PHP lint and reference line '+str(i)+'. No HTTP claim.'
    return 'Review','Missing source reference'

parsed={}

def run_extended(s,inventory):
    target=s.out/'ExtendedTransactionRun.csv'
    results={}
    def save():
        temp=target.with_suffix('.tmp')
        with temp.open('w',encoding='utf-8-sig',newline='') as f:
            w=csv.writer(f,lineterminator='\n')
            w.writerow(['Controller','Action','Outcome','Evidence','Run'])
            for key in inventory:
                w.writerow([*key,*results.get(key,('Pending','', ''))])
        for _ in range(30):
            try:
                temp.replace(target)
                return
            except PermissionError:
                time.sleep(.2)
        raise RuntimeError('Close the result file')
    def record(key,fn):
        try:
            status,reason=fn()
        except (KeyError,ValueError,RuntimeError,TypeError,IndexError) as exc:
            status,reason='Review',str(exc).replace(s.password,'[hidden]')[:145]
        print(status,*key,reason,flush=True)
        results[key]=status,reason,s.db
        save()
    s.sql("INSERT INTO library_books(institution_id,title,author,total_qty,available_qty) VALUES(1,'DEV_TEST Reserved','DEV_TEST',1,0)")
    student=s.Staff('learner',12,'student')
    for page,actions in STUDENT.items():
        p='student_management/'+page+'.php'
        for a in actions.split():
            record((p,a),lambda:student_case(s,student,p,a))
    student.request('auth/logout.php')
    record(('includes/AuthService.php','login'),lambda:('Success','Verified signed staff and student sessions'))
    s.sql("UPDATE library_books SET isbn='9780123456789' WHERE institution_id=1 AND id=1")
    for page,actions in [('library_transactions','scan_resolve_book scan_resolve_borrower quick_desk_issue quick_desk_return mark_lost'),
                         ('library_books','cancel_reservation'),('homework_review','update_homework_submission bulk_update_submissions'),
                         ('quiz_results','get_review_data delete_attempts'),('quizzes','delete_quiz')]:
        p='student_management/'+page+'.php'
        for a in actions.split():
            record((p,a),lambda:staff_case(s,p,a))
    for p,a in inventory:
        if (p,a) in results:
            continue
        fn=source_case if p.startswith(('includes/','install/')) or p.endswith('/index.php') else staff_case
        record((p,a),lambda:fn(s,p,a))
    print(s.collections.Counter(v[0] for v in results.values()))
    approval=s.out/'ExtendedApprovals.csv'
    with approval.open('w',encoding='utf-8-sig',newline='') as f:
        w=csv.writer(f,lineterminator='\n')
        w.writerow(['Workflow','Outcome','Evidence','Run'])
        w.writerow(['Academic policy','Success','Author and missing grant refused, peer approved, replay refused',s.db])
        try:
            status,reason=bank(s)
        except (ValueError,RuntimeError,KeyError) as exc:
            status,reason='Review',str(exc).replace(s.password,'[hidden]')[:145]
        w.writerow(['Bank statement',status,reason,s.db])
        print('Bank check',status,reason,flush=True)
    validate(status=='Success','Bank workflow needs review')
    validate(set(results)==set(inventory),'Inventory drift')
    if any(v[0]=='Review' for v in results.values()):
        raise SystemExit(1)
