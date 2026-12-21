"""Signed HTTP OTP regression scenarios. Requires run_portal_transactions.sandbox()."""
import json
import re
import secrets
from pathlib import Path
import portal_delivery as delivery
import portal_authorized as audit

# Only installed in the private, authenticated loopback router. Move the stored
# deadline to the test boundary without changing the system clock or the hash.
CLOCK = r"""<?php
if (PHP_SAPI!=='cli-server') exit(1);
chdir('student_management');
require '../includes/bootstrap.php';
$key='SESSION_KEY';
if ((int)$_SESSION['user_id']!==1) exit;
if ('MODE'==='expire' && isset($_SESSION[$key])) {
    $_SESSION[$key]['expires']=time();
}
if ('MODE'==='advance' && $key==='student_permanent_delete_otp') {
    $_SESSION[$key.'_last_sent']=time()-301;
}
echo json_encode(isset($_SESSION[$key]));
exit;
"""

def run_case(s,actor,issue,sid):
    key=delivery.OTP[issue]
    hook=s.tmp/'mailbox.php'
    def send(path,form):
        status,headers,body=actor.request('student_management/'+path,dict(ajax=1,**form))
        s.check(status==200,'Unexpected HTTP '+str(status))
        data=json.loads(body)
        return data,headers

    def state(mode='check'):
        hook.write_text(CLOCK.replace('SESSION_KEY',key).replace('MODE',mode))
        try:
            return json.loads(actor.request('fixture')[2])
        finally:
            hook.unlink(missing_ok=True)

    def issue_code():
        hook.write_text(delivery.SMTP.replace('SESSION_KEY',key).replace('<?php',"<?php define('AUDIT_OTP_FLOW',true);",1))
        try:
            result,h=send(path,request)
        finally:
            hook.unlink(missing_ok=True)
        s.check(success(result),'OTP request failed')
        code=h.get('X-Fixture-Code','')
        s.check(re.fullmatch('[0-9]{6}',code) and 290<=int(h.get('X-Fixture-TTL','0'))<=300,'Missing local code or invalid lifetime')
        s.check(code not in json.dumps(result),'OTP leaked in response body')
        return code

    def success(data):
        return data.get('status')=='success' or data.get('success') is True

    def attempt(code):
        data,_=send(path,{**form,field:code})
        return data

    def refuse(code,expected):
        before=s.sql(query)
        data=attempt(code)
        s.check(not success(data) and expected in data.get('message','').lower(),'Expected '+expected+' refusal')
        s.check(s.sql(query)==before,'Refusal changed business records')

    if issue=='request_transfer_fee_override_otp':
        path='student_lifecycle_ajax.php'
        request=dict(action=issue,admission_id=1,transfer_type='shift')
        field='fee_override_otp'
        form=dict(action='transfer_shift',admission_id=1,new_shift='Evening',new_roll_number='26-CIT-09',
                  reason='DEV_TEST transfer OTP',transfer_fee=317,due_date=s.sql('SELECT CURDATE()+INTERVAL 10 DAY'))
        query="SELECT COUNT(*), (SELECT COUNT(*) FROM fee_invoices WHERE institution_id=1) FROM student_transfer_requests WHERE institution_id=1 AND admission_id=1"
    elif issue=='request_payment_override_otp':
        path='fees.php'
        request=dict(action=issue,invoice_id=2)
        field='payment_override_otp'
        form=dict(action='record_payment',invoice_id=2,amount=1300,method='cash',
                  payment_notes='DEV_TEST override',payment_request_key=secrets.token_hex(16))
        query="SELECT COUNT(*),COALESCE(SUM(amount),0), (SELECT SUM(paid_amount) FROM fee_invoices WHERE institution_id=1) FROM fee_payments WHERE institution_id=1"
    else:
        path='students.php?ajax=1'
        request=dict(action_fetch=issue,student_id=sid)
        field='otp'
        form=dict(action_fetch='student_delete_execute',student_id=sid,password=s.password,
                  typed_roll='DEV_TEST_OTP',reason='DEV_TEST disposable OTP student')
        query=f"SELECT COUNT(*) FROM students WHERE institution_id=1 AND id={sid}"
        s.check(s.sql(query)=='1','Missing disposable student')

    code=issue_code()
    wrong='100001' if code=='100000' else '100000'
    for _ in range(3):
        refuse(wrong,'invalid verification code')
    refuse(code,'too many invalid')
    s.check(not state('advance'),'Locked code still present')

    code=issue_code()
    s.check(state('expire'),'Code missing before expiry')
    refuse(code,'fresh verification code')
    s.check(not state('advance'),'Expired code still present')

    if field=='otp':
        previous=issue_code()
        s.check(state('advance'),'Missing code before resend')
        hook.write_text(delivery.SMTP.replace('SESSION_KEY',key).replace('<?php',"<?php define('AUDIT_REJECT_MAIL',true);",1))
        try:
            rejected,_=send(path,request)
        finally:
            hook.unlink(missing_ok=True)
        s.check(not success(rejected) and 'Unable to deliver' in rejected.get('message',''),'Expected failed resend')
        s.check(not state('advance'),'Failed resend retained previous OTP')
        refuse(previous,'fresh verification code')

    code=issue_code()
    refuse('000000','invalid verification code')
    if field=='otp':
        form['password']='DEV_TEST_wrong'
        refuse(code,'password is incorrect')
        form['password']=s.password
        form['typed_roll']='DEV_TEST_INCORRECT'
        refuse(code,'type the exact roll number')
        form['typed_roll']='DEV_TEST_OTP'
    result=attempt(code)
    if not success(result):
        reason=str(result.get('message','Action failed')).replace(code,'[redacted]').replace(s.password,'[redacted]')
        raise RuntimeError('Valid code refused '+reason[:110])
    s.check(not state(),'Code retained after commit')
    if field=='fee_override_otp':
        rid=int(result['request_id'])
        s.check(s.sql(f"""SELECT COUNT(*) FROM student_transfer_requests r JOIN fee_invoices i
            ON i.institution_id=r.institution_id AND i.id=r.invoice_id
            WHERE r.institution_id=1 AND r.id={rid} AND r.admission_id=1 AND r.status='pending_payment'
            AND r.new_shift='Evening' AND i.total_amount=317""")=='1','Transfer voucher mismatch')
        # Remove the pending-request blocker so replay reaches OTP validation.
        cancel,_=send(path,dict(action='cancel_pending_transfer',request_id=rid,reason='DEV_TEST replay verification'))
        s.check(success(cancel),'Could not cancel pending transfer')
        evidence='Pending shift transfer and 317 voucher verified, cancelled before replay'
    elif field=='payment_override_otp':
        s.check(s.sql(f"""SELECT COUNT(*) FROM fee_payments WHERE institution_id=1 AND student_id=1
            AND SUBSTRING_INDEX(request_key,'#',1)='{form['payment_request_key']}'
            AND status='captured' AND recorded_by=1 AND payment_method='cash'
            HAVING SUM(amount)=1300 AND SUM(IF(invoice_id=2,amount,0))=1200 AND COUNT(DISTINCT invoice_id)>=2"""),
            'Cross-invoice payment mismatch')
        form['payment_request_key']=secrets.token_hex(16)
        evidence='1300 cash captured across invoices, 1200 on original, replay with fresh request key'
    else:
        s.check(s.sql(query)=='0','Student still present')
        archives=list(Path('storage/student_deletion_archives').glob(f'student_{sid}_*.sec'))
        s.check(len(archives)==1 and archives[0].stat().st_size>0,'Missing encrypted snapshot')
        evidence='Disposable student removed with password and roll confirmation, snapshot created'
    refuse(code,'fresh verification code')
    return evidence

def start(s):
    print('OTP workflows: incorrect attempts, lockout, expiry, retry, commit and replay')
    if s.opts.plan:
        return
    with s.sandbox():
        s.verify_database()
        actor=s.Staff('full',1)
        sid=100000000+secrets.randbelow(800000000)
        folder=Path('storage/student_deletion_archives')
        pattern=f'student_{sid}_*.sec'
        s.check(not list(folder.glob(pattern)),'Unexpected archive collision')
        s.sql(f"""INSERT INTO students(id,institution_id,session_id,roll_no,name,class_name,section,technology_id)
            VALUES({sid},1,1,'DEV_TEST_OTP','DEV_TEST OTP','DEV_TEST_Year1','A',1)""")
        rows=[]
        try:
            for issue in delivery.OTP:
                try:
                    evidence=run_case(s,actor,issue,sid)
                    outcome='Passed'
                except (RuntimeError,KeyError,ValueError,TypeError) as exc:
                    outcome='Review'
                    evidence=str(exc).replace(s.password,'[redacted]')[:145]
                print(issue,outcome,evidence,flush=True)
                rows.append((issue,outcome,evidence))
        finally:
            for item in folder.glob(pattern):
                if re.fullmatch(fr'student_{sid}_\d{{8}}_\d{{6}}_[0-9a-f]{{8}}\.sec',item.name) and not item.is_symlink():
                    item.unlink()
            actor.request('auth/logout.php')
        audit.write(s,'OtpWorkflows',['Request','Outcome','Evidence'],rows)
        if any(row[1]!='Passed' for row in rows):
            raise SystemExit(1)
