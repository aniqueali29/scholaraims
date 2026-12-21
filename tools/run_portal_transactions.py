"""Run from the ScholarAIMS root on XAMPP with Python 3.10+. Standard library only."""
import argparse, collections, contextlib, csv, http.client, http.cookies
import io, json, os, re, secrets, socket, subprocess, tempfile, time, urllib.parse, zipfile
from pathlib import Path

root = Path(__file__).resolve().parents[1]
if root != Path('C:/xampp/htdocs/scholaraims'):
    raise RuntimeError('Run only in the ScholarAIMS development folder')
os.chdir(root)
out = root / 'Plan and Management of the Project/Permission Audit'
source = out / 'PortalTransactions.csv'
mysql = Path('C:/xampp/mysql/bin')
php = 'C:/xampp/php/php.exe'
args = argparse.ArgumentParser()
args.add_argument('--fresh', action='store_true', help='Repeat even previously successful checks')
args.add_argument('--plan', action='store_true', help='Print scope without opening any connections')
args.add_argument('--remaining',action='store_true',help='Run the extended inventory separately')
args.add_argument('--authorized',action='store_true',help='Check the 202 full-staff cases and 78 PHP references')
args.add_argument('--otp',action='store_true',help='Test three OTP-protected transactions with a local mailbox')
opts = args.parse_args()
if opts.otp:
    if opts.authorized or opts.remaining or opts.fresh:
        args.error('Use --otp alone or with --plan')
    opts.authorized=True
if opts.authorized and (opts.remaining or opts.fresh):
    args.error('Use --authorized by itself or with --plan')
if opts.remaining:
    import portal_transaction_cases as extra
    import sys
with source.open(encoding='utf-8-sig') as f:
    pending = [(p,a) for p,a,_,_,state,*rest in list(csv.reader(f))[1:] if state in ('Open','Attempt only')]
if len(set(pending)) != len(pending) or not pending:
    raise RuntimeError('Invalid inventory')

def check(condition, message):
    if not condition:
        raise RuntimeError(message)

def port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        return sock.getsockname()[1]

def run(cmd, **kw):
    result = subprocess.run(cmd, capture_output=True, timeout=180, **kw)
    if result.returncode:
        err = (result.stderr or result.stdout)[-650:].decode(errors='replace').replace(password,'[hidden]')
        raise RuntimeError(Path(cmd[0]).name+' failed '+err)
    return result.stdout.decode(errors='replace').strip()

def sql(statement):
    if statement in ('SELECT @@datadir', 'SELECT DATABASE()'):
        for attempt in range(3):
            value=run(client+['-e',statement])
            if value:
                return value
            time.sleep(.25)
        raise RuntimeError('Isolated database identity unavailable')
    return run(client+['-e',statement])

@contextlib.contextmanager
def process(cmd,log):
    with log.open('ab') as stream:
        proc = subprocess.Popen(cmd, stdout=stream, stderr=stream)
        try:
            yield proc
        finally:
            if proc.poll() is None:
                proc.terminate()
                proc.wait(timeout=15)

def verify_database():
    check(Path(sql('SELECT @@datadir')).resolve()==tmp.resolve(), 'Unexpected database server')
    check(sql('SELECT DATABASE()').lower()==db.lower(),'Unexpected database')

@contextlib.contextmanager
def sandbox():
    global tmp,client,webport,password,marker,db,guarded
    with tempfile.TemporaryDirectory(prefix='DEV_TEST_portal_') as dirname:
        tmp = Path(dirname)
        check(not tmp.is_relative_to(root), 'Use a private temporary folder outside web root')
        dbport,webport = port(),port()
        marker = secrets.token_hex(16)
        db = 'DEV_TEST_exam_'+marker[:10]
        password = secrets.token_hex(24)
        user = 'DEV_TEST_'+marker[:10]
        print('Preparing ephemeral MariaDB',db,'on loopback',dbport,flush=True)
        run([mysql/'mysql_install_db.exe','--datadir='+dirname])
        client=[mysql/'mysql.exe','--no-defaults','--protocol=tcp','-h127.0.0.1','-P'+str(dbport),'-uroot','-NB','--raw']
        with process([mysql/'mysqld.exe','--no-defaults','--basedir=C:/xampp/mysql','--datadir='+dirname,
                      '--bind-address=127.0.0.1','--port='+str(dbport),'--skip-name-resolve','--event-scheduler=OFF','--innodb-flush-log-at-trx-commit=2',
                      '--secure-file-priv='+dirname,'--console'],tmp/'mysql.log') as server:
            for i in range(100):
                check(server.poll() is None,'Could not start isolated MariaDB')
                try:
                    actual=sql('SELECT @@datadir')
                    break
                except RuntimeError:
                    time.sleep(.2)
            else:
                raise RuntimeError('Database startup timed out')
            check(Path(actual).resolve()==tmp.resolve(),'Unexpected datadir')
            try:
                sql("REPAIR TABLE mysql.db; FLUSH PRIVILEGES; CREATE DATABASE "+db+" CHARACTER SET utf8mb4; CREATE USER '"+user+"'@'127.0.0.1' IDENTIFIED BY '"+password+"'; GRANT ALL ON "+db+".* TO '"+user+"'@'127.0.0.1'")
                client.append(db)
                verify_database()
                if opts.authorized:
                    for scratch in ('scholaraims_collection_reconciliation_test','scholaraims_emergency_receipt_test'):
                        sql("GRANT ALL ON "+'`'+scratch.replace('_',r'\_')+'`'+".* TO '"+user+"'@'127.0.0.1'")
                settings=dict(DB_NAME=db,DB_USER=user,DB_PASS=password,DB_PORT=str(dbport),DB_HOST='127.0.0.1',
                              APP_URL='http://localhost:'+str(webport)+'/scholaraims',
                              LICENSE_VERIFY_URL='http://127.0.0.1:35892/api/verify-license.php')
                (tmp/'settings.json').write_text(json.dumps(settings))
                (tmp/'guard.php').write_text(GUARD)
                (tmp/'seed.php').write_text(SEED)
                (tmp/'router.php').write_text(ROUTER.replace('MARKER',marker))
                cli=[php,'-d','session.save_path='+dirname,'-d','error_log='+dirname+'/php.log','-d','display_errors=0',
                     '-d','mysqli.default_port='+str(dbport),'-d','allow_url_fopen=0',
                     '-d','disable_functions=mail,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,exec,shell_exec,proc_open,system,passthru']
                guarded=cli+['-d','auto_prepend_file='+dirname+'/guard.php']
                with open('install/schema.sql','rb') as schema:
                    run(client[:-1]+['-u'+user,db],stdin=schema,env=dict(os.environ,MYSQL_PWD=password))
                migration=run(guarded+['tools/run_database_migrations.php'])
                check('active target database: '+db.lower() in migration.lower() and ('up to date' in migration or 'Successfully applied' in migration),'Migration failed '+migration[-300:])
                check(run(guarded+['-d','display_errors=stderr',tmp/'seed.php'])=='ready','Fixture setup failed')
                auth=run(guarded+['tests/test_authentication_events.php'])
                check('Authentication event tests completed.' in auth,'Authentication suite did not complete')
                print('Authentication event suite passed',flush=True)
                if opts.authorized and Path('C:/xampp/php/ext/php_opcache.dll').exists():
                    cli+=['-d','zend_extension=php_opcache.dll','-d','opcache.enable_cli=1']
                with process(cli+['-S','127.0.0.1:'+str(webport),tmp/'router.php'],tmp/'http.log') as web:
                    for i in range(80):
                        check(web.poll() is None,'PHP startup failed')
                        try:
                            with socket.create_connection(('127.0.0.1',webport),timeout=1):
                                break
                        except OSError:
                            time.sleep(.1)
                    yield
            finally:
                if server.poll() is None:
                    if Path(sql('SELECT @@datadir')).resolve()==tmp.resolve():
                        run([mysql/'mysqladmin.exe',*client[1:5],'-uroot','shutdown'])
                        server.wait(timeout=15)

GUARD = r"""<?php
foreach(json_decode(file_get_contents(__DIR__.'/settings.json'),true) as $k=>$v){
    $_SERVER[$k]=$_ENV[$k]=$v;putenv("$k=$v");
}
$probe=new mysqli('127.0.0.1',$_ENV['DB_USER'],$_ENV['DB_PASS'],$_ENV['DB_NAME'],(int)$_ENV['DB_PORT']);
if(strcasecmp(realpath($probe->query("select @@datadir")->fetch_row()[0]),__DIR__)) exit(1);
$probe->close();unset($probe);
"""
SEED = r"""<?php
require 'includes/RolePermissionCatalog.php';
$c=new mysqli('127.0.0.1',$_ENV['DB_USER'],$_ENV['DB_PASS'],$_ENV['DB_NAME'],(int)$_ENV['DB_PORT']);
$c->query("INSERT INTO institutions(institution_name,email,approval_status) VALUES ('DEV_TEST_one','one@example.invalid','approved'),('DEV_TEST_two','two@example.invalid','approved')");
$hash=password_hash($_ENV['DB_PASS'],PASSWORD_DEFAULT);
foreach(json_decode('{"full":"*","none":"","read":"academic_policy_view","review":"academic_policy_view,academic_policy_approve","author":"academic_policy_view,academic_policy_edit","poster":"bank_reconciliation_view,bank_reconciliation_post,fee_payment_collect","checker":"bank_reconciliation_view,bank_reconciliation_approve","upload":"bank_reconciliation_view,bank_reconciliation_upload","reverse":"bank_reconciliation_view,bank_reverse,fee_payment_reverse","other":"*","inherited":null}',true) as $label=>$permissions){
if($permissions==='*')$permissions=implode(',',array_diff(array_keys(RolePermissionCatalog::MODULES),array_keys(RolePermissionCatalog::LEGACY_ALIASES)));
$inst=$label==='other'?2:1;
$name='DEV_TEST_'.$label;$email=$name.'@example.invalid';
$q=$c->prepare("INSERT INTO users(institution_id,name,username,email,password,role,permissions,is_verified) VALUES(?,?,?,?,?,'staff',?,1)");
$q->bind_param('isssss',$inst,$name,$name,$email,$hash,$permissions);$q->execute();}

$c->query("INSERT INTO academic_sessions(institution_id,name,session_name,start_date,end_date,is_active) VALUES(1,'DEV_TEST_A','DEV_TEST_A','2025-01-01','2030-12-31',1)");
$c->query("INSERT INTO academic_sessions(institution_id,name,session_name,start_date,end_date,is_active) VALUES(2,'DEV_TEST_B','DEV_TEST_B','2025-01-01','2030-12-31',1)");
$c->query("UPDATE institutions SET active_session_id=1 WHERE id=1");
$c->query("INSERT INTO departments(institution_id,name) VALUES (1,'DEV_TEST_main'),(1,'DEV_TEST_spare')");
$c->query("INSERT INTO technologies(dept_id,name) VALUES (1,'DEV_TEST_CIT'),(2,'DEV_TEST_spare')");
$c->query("INSERT INTO academic_classes(institution_id,class_name,academic_year_no,sequence_no,is_active) VALUES (1,'DEV_TEST_Year1',1,1,1)");
$c->query("INSERT INTO subjects(institution_id,technology_id,subject_name,class_name,academic_class_id) VALUES(1,1,'DEV_TEST_Math','DEV_TEST_Year1',1)");
$c->query("INSERT INTO user_technologies(user_id,technology_id) VALUES (1,1)");
$c->query("UPDATE subjects SET teacher_id=1,section='A' WHERE institution_id=1 AND id=1");
$c->query("INSERT INTO academic_class_sections(institution_id,class_name,section,is_active) VALUES (1,'DEV_TEST_Year1','A',1)");
$c->query("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,section,technology_id) VALUES (1,1,'DEV_TEST_S1','DEV_TEST Student','DEV_TEST_Year1','A',1)");
$c->query("INSERT INTO student_admissions(institution_id,student_id,roll_number,academic_session_id,department_id,technology_id,academic_class_id,class_name,section,admission_date,legacy_import_key) VALUES (1,1,'DEV_TEST_S1',1,1,1,1,'DEV_TEST_Year1','A','2025-01-01','DEV_TEST_S1')");
$c->query("INSERT INTO timetables(institution_id,session_id,class_name,department_id,section,technology_id,subject_id,staff_id,day_of_week,start_time,end_time) VALUES (1,1,'DEV_TEST_Year1',1,'A',1,1,1,'Monday','08:00','08:45')");
$c->query("INSERT INTO students(institution_id,session_id,roll_no,name,class_name,section,technology_id) VALUES (1,1,'DEV_TEST_S2','DEV_TEST Second','DEV_TEST_Year1','A',1)");
require_once 'includes/ExamPolicyService.php';
require_once 'includes/ExamPolicyReadinessService.php';
file_put_contents(__DIR__.'/policy.json',json_encode(ExamPolicyReadinessService::scoringDraft(ExamPolicyService::getPresets()['sessional_board_20_80'])));
echo 'ready';
"""
ROUTER = r"""<?php
if($_SERVER['HTTP_HOST']!=='localhost'||($_SERVER['HTTP_X_AUDIT']??'')!=='MARKER'){http_response_code(403);exit;}
require __DIR__.'/guard.php';
header('X-Fixture: MARKER');
if (is_file(__DIR__.'/mailbox.php')) require __DIR__.'/mailbox.php';
$p=substr(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),strlen('/scholaraims/'));
if($p==='fixture-notice'){
    chdir('student_management');
    require '../includes/bootstrap.php';
    $keys=['admission_collect_fees_notice','admission_form_voucher_notice','fee_structure_notice','fee_concession_case_flash'];
    $n=[];
    foreach($keys as $key){if(isset($_SESSION[$key])){$n[$key]=$_SESSION[$key];unset($_SESSION[$key]);}}
    echo json_encode($n);exit;
}
if($p==='fixture-error'){
    chdir('student_management');
    require '../includes/bootstrap.php';
    echo json_encode($_SESSION['error_message']??'');exit;
}
if($p==='fixture'){
    chdir('student_management');
    require '../includes/bootstrap.php';
    echo json_encode([$_SESSION['role']??'',$_SESSION['user_id']??0,$_SESSION['csrf_token']??'']);exit;
}
if($p=='login')$p='auth/login.php';
if(!preg_match('~^(auth|student_management|api)/[a-zA-Z0-9_/-]+\.php$~D',$p)||!is_file($p)){http_response_code(404);exit;}
$f=realpath($p);$_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME']='/scholaraims/'.$p;$_SERVER['SCRIPT_FILENAME']=$f;
chdir(dirname($f));require $f;
"""

if opts.authorized:
    import sys
    import portal_authorized as authorized
    SEED=SEED.replace("echo 'ready';",authorized.SEED+"echo 'ready';")
if opts.remaining:
    SEED=SEED.replace("echo 'ready';",extra.SEED+"echo 'ready';")

class Staff:
    def __init__(self,label,uid,expected_role='staff',login_password=None):
        self.jar=http.cookies.SimpleCookie()
        self.label=label
        self.token=''
        page=self.request('login')[2].decode(errors='replace')
        token=re.search('name="csrf_token" value="([^"]+)',page)
        check(token,'No login form')
        a,op,c=re.search(r'(\d) ([+-]) (\d) =',self.request('auth/captcha_gen.php')[2].decode()).groups()
        self.request('login',dict(csrf_token=token[1],email='DEV_TEST_'+label+'@example.invalid',password=login_password or password,
                                  captcha=int(a)+(1 if op=='+' else -1)*int(c)))
        status,headers,data=self.request('fixture')
        check(data.startswith(b'['), 'Staff session unavailable. Check local license and sign-in. HTTP '+str(status))
        role,actor,self.token=json.loads(data)
        check(role==expected_role and int(actor)==uid and self.token,'Staff sign in failed '+label)
        print('Signed in DEV_TEST_'+label,flush=True)

    def request(self,path,data=None,upload=None):
        headers={'X-CSRF-Token':self.token,'Host':'localhost','X-Audit':marker,'Origin':'http://localhost:'+str(webport),
                 'Cookie':self.jar.output(header='',sep='; ').strip()}
        if 'ajax' in path or path.startswith('student_management/'):
            headers['X-Requested-With']='XMLHttpRequest'
        body=None
        if path.endswith('attendance_kiosk_api.php'):
            headers['X-Kiosk-Token']=ctx['kiosk']
            headers.pop('Cookie')
            headers.pop('X-CSRF-Token')
        if upload is not None:
            field,content=upload
            boundary=secrets.token_hex(18)
            headers['Content-Type']='multipart/form-data; boundary='+boundary
            parts=[f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'
                   for key,value in {'csrf_token':self.token,**data}.items()]
            name,mime=('DEV_TEST.png','image/png') if field=='student_image' else ('DEV_TEST.csv','text/csv')
            parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"; filename="{name}"\r\nContent-Type: {mime}\r\n\r\n')
            body=''.join(parts).encode()+(content if isinstance(content,bytes) else content.encode())+f'\r\n--{boundary}--\r\n'.encode()
        elif data is not None and path.endswith(('academic_policies_ajax.php','attendance_kiosk_api.php')):
            headers['X-CSRF-Token']=self.token
            headers['Content-Type']='application/json'
            body=json.dumps(data)
        elif data is not None:
            headers['Content-Type']='application/x-www-form-urlencoded'
            body=urllib.parse.urlencode({'csrf_token':self.token,**data})
        conn=http.client.HTTPConnection('127.0.0.1',webport,timeout=30)
        try:
            conn.request('GET' if body is None else 'POST','/scholaraims/'+path,body,headers)
            response=conn.getresponse()
            check(response.getheader('X-Fixture')==marker,'Unknown HTTP listener')
            for k,v in response.getheaders():
                if k.lower()=='set-cookie' and 'X-Kiosk-Token' not in headers:
                    self.jar.load(v)
            return response.status,response.headers,response.read()
        finally:
            conn.close()


def cases():
    for p,a in pending:
        if p in ['student_management/'+s+'.php' for s in ['fee_reports','payroll','expense_management','dashboard_home','library_books','create_quiz']] and a.startswith(('export','download_')):
            yield (p,a),'download'
    for module,actions in {
        'student_create':'check_admission_form_voucher import_csv check_program_capacity preview_roll_number',
        'manage_classes':'rename_class create_class_section remove_class_setup remove_class_section_setup rename_section',
        'session_manager_ajax':'activate_session create_session delete_session send_delete_otp',
        'subjects':'delete_subject add_catalog_subject',
        'timetables':'duplicate_slot',
    }.items():
        for a in actions.split():
            yield ('student_management/'+module+'.php',a),'restricted'
    for module,a in [('global_attendance','register_offline_device'),('attendance_kiosk_api','bootstrap'),
                     ('attendance_kiosk_api','roster'),('attendance_kiosk_api','sync'),('global_attendance','sync_offline_scans'),('global_attendance','revoke_offline_device'),
                     ('settings/save_role_ajax','get_role'),('attendance_ajax','get_session_stats')]:
        yield ('student_management/'+module+'.php',a),'read'
    for module,actions in {
        'students':'preview_roll_number student_email_availability student_fee_plans student_fee_ledger student_payment_lifecycle student_editor_data student_delete_preview sbte_registration_data',
        'roll_number_settings':'preview',
        'homework':'preview_homework_audience',
        'online_classes':'preview_online_class_audience',
        'create_quiz':'preview_quiz_audience',
        'qr_generator':'count_db_students fetch_db_students',
        'id_card_builder':'count_students load_students',
        'student_credential_settings':'preview_pattern slip_roster search_students count_batch',
        'payroll_ajax':'calculate_breakdown calculate_tax_preview search_historical_payroll',
        'performance_ajax':'preview_risk_impact',
        'global_attendance':'fetch_stats fetch_logs list_offline_devices offline_roster search_students preview_bulk_checkout',
        'student_exit_authorizations':'search_students',
        'attendance_ajax':'get_active_qr_session search_student',
        'library_transactions':'search_issue_options',
        'daybook':'fetch_daybook_summary',
        'student_locations':'data',
        'manage_classes':'section_management_scope section_management_students',
        'promotion_management':'get_sections',
    }.items():
        for a in actions.split():
            key=('student_management/'+module+'.php',a)
            if key in pending:
                yield key,'read'
    for module,actions in {
        'registration_builder':'toggle_session toggle_global_registration save_payment_settings reset_to_default',
        'academic_policies_ajax':'version assignments check_assignment resolve_assignment withdraw_assignment queue_impact impact_job cancel_impact advance_impact dashboard conversion_inventory entry_items setup_coverage pilots papers teaching_papers',
        'departments':'archive_technology restore_technology delete_technology archive_department restore_department delete_department',
        'library_books':'bulk_category bulk_rack bulk_stock_adjust bulk_delete_books',
        'staff_profile':'export_csv','settings/staff_profile':'export_csv'
    }.items():
        for a in actions.split():
            key=('student_management/'+module+'.php',a)
            if key in pending:
                yield key,module

def call(w,path,action,**kw):
    status,headers,body=w.request(path,dict(action=action,ajax=1,**kw))
    try:
        obj=json.loads(body)
    except ValueError:
        raise RuntimeError('Expected JSON, HTTP '+str(status))
    check(status==200 and (obj.get('success') is True or obj.get('status')=='success'),
          'HTTP '+str(status)+' '+str(obj.get('message','unexpected result'))[:110])
    return obj.get('data',obj)

def policy_setup():
    path='student_management/academic_policies_ajax.php'
    policy=json.loads((tmp/'policy.json').read_text())
    draft=call(full,path,'draft',code='DEV_TEST_SCORING',expected=0,policy=policy)
    submitted=call(full,path,'submit',id=draft['id'],digest=draft['digest'],examples=[dict(sessional=35,board=35)])
    review=dict(action='review',id=draft['id'],digest=submitted['review_digest'],decision='approved',reason='DEV_TEST independent review')
    check(full.request(path,review)[0]==409,'Author review was not refused')
    check(limited.request(path,review)[0]==403,'Missing grant was not refused')
    call(peer,path,**review)
    check(peer.request(path,review)[0]==409,'Repeat approval was not refused')
    check(sql("SELECT state FROM academic_policy_versions WHERE institution_id=1 AND id="+str(int(draft['id'])))=='approved','Approval did not persist')
    print('Author refused, restricted staff refused, peer approved, replay refused',flush=True)
    ctx['version']=draft['id']

def execute(p,a,group):
    if group=='download' or group.endswith('staff_profile'):
        if group=='download':
            url=p+'?'+urllib.parse.urlencode(dict(action=a,view='finance',session_id=1,staff_id=2,year=2026,run_id=1,letter_id=1))
            fields=None
        else:
            listing=full.request('student_management/settings/staff_management.php?ajax=1')[2].decode(errors='replace')
            token=re.search('data-id="3" data-profile-token="([^"]+)"',listing)[1]
            url=p+'?id=3&profile_token='+urllib.parse.quote(token)
            fields=dict(action=a,user_id=3,profile_token=token)
        for who in [limited,full]:
            status,h,b=who.request(url,fields)
            download='attachment' in h.get('Content-Disposition','').lower()
            if who==limited:
                check(not download and status in [401,403,302,303],'Check restricted response HTTP '+str(status))
                continue
            check(status==200 and download,'No attachment HTTP '+str(status))
            if a.endswith('xlsx'):
                with zipfile.ZipFile(io.BytesIO(b)) as z:
                    check(z.testzip() is None and 'xl/workbook.xml' in z.namelist(),'Invalid workbook')
            else:
                check(b'<html' not in b.lower() and b'Fatal error' not in b and b'PHP Error' not in b and
                      any(len(row)>1 for row in csv.reader(io.StringIO(b.decode('utf-8-sig')))),'Invalid CSV')
        return 'Restricted response refused and attachment parsed'
    if group=='registration_builder':
        if a=='toggle_session':
            status,h,b=full.request(p,dict(action=a,session_id=2,status=1,ajax=1))
            check(json.loads(b).get('success') is False and sql("SELECT COUNT(*) FROM reg_session_configs WHERE session_id=2")=='0','Foreign session check failed')
            for flag in [1,0]:
                call(full,p,a,session_id=1,status=flag)
                check(sql('SELECT is_registration_open FROM reg_session_configs WHERE session_id=1')==str(flag),'Wrong session flag')
        elif a=='toggle_global_registration':
            for flag in [1,0]:
                call(full,p,a,status=flag)
                check(sql('SELECT is_registration_active FROM institutions WHERE id=1')==str(flag),'Wrong global status')
        elif a=='save_payment_settings':
            call(full,p,a,registration_fee=315,bank_details='DEV_TEST',enable_registration_payment=1)
            check(float(sql('SELECT registration_fee FROM institutions WHERE id=1'))==315,'Fee mismatch')
        else:
            call(full,p,a)
            check(int(sql('SELECT COUNT(*) FROM reg_form_steps WHERE inst_id=1'))>0,'No default steps')
        return 'Registration readback verified'
    if group=='restricted':
        status,h,b=full.request(p,dict(action=a,session_id=1,ajax=1,id=1,subject_id=1,name='DEV_TEST denied',class_name='DEV_TEST_Year1',section='A'))
        obj=json.loads(b)
        message=str(obj.get('message','')).lower()
        expected={
            'student_create':(409,'direct student creation is disabled'),
            'manage_classes':(403,'global class setup'),
            'session_manager_ajax':(401 if a in ('delete_session','send_delete_otp') else 403,'unauthorized'),
            'subjects':(200,'only administrators' if a=='add_catalog_subject' else 'use archive'),
            'timetables':(200,'use copy slot')
        }[Path(p).stem]
        check(status==expected[0] and expected[1] in message,'Unexpected rejection '+str(status)+' '+message[:60])
        return 'Expected restriction confirmed, HTTP '+str(status)
    if p.endswith('/students.php'):
        status,h,b=full.request(p+('?context=examination' if a=='sbte_registration_data' else '?context=admission'),dict(action_fetch=a,student_id=1,technology_id=1,
                         class_name='DEV_TEST_Year1',section='A',session_id=1,email='DEV_TEST_free@example.invalid'))
        data=json.loads(b)
        check(status==200 and (data.get('status')=='success' or data.get('available') is True or data.get('success') is True),
              'Student read HTTP '+str(status)+' '+str(data.get('message',''))[:75])
        return 'Student lookup returned success'
    if group=='read':
        if a=='get_role':
            call(full,p,'add_role',role_name='DEV_TEST assistant',role_slug='dev_test_assistant')
            rid=sql("SELECT id FROM roles WHERE institution_id=1 AND role_slug='dev_test_assistant'")
            status,h,b=full.request(p+'?action=get_role&id='+rid)
            check(status==200 and b'DEV_TEST assistant' in b,'Role lookup HTTP '+str(status))
            return 'Rendered the created role'
        if a=='register_offline_device':
            call(full,p,'save_settings',enable_scanning=1,checkin_start='00:00:00',checkin_end='23:59:57',
                 late_starts_at='00:00:01',checkout_start='23:59:58',checkout_end='23:59:59',
                 working_days='Mon,Tue,Wed,Thu,Fri,Sat,Sun')
            device=call(full,p,a,device_name='DEV_TEST Desk')
            ctx.update(kiosk=device['setup_key'],device=device['device_id'])
            return 'Setup key issued'
        if a in ('bootstrap','roster'):
            value=call(full,p,a)
            if a=='bootstrap':
                check(value['device_id']==ctx['device'],'Unexpected device')
                ctx['kiosk']=value['device_token']
            return 'Paired device API, no staff cookie'
        if a in ('sync','sync_offline_scans'):
            now=time.strftime('%Y-%m-%d %H:%M:%S',time.gmtime(time.time()+18000))
            event=dict(event_id=secrets.token_hex(16),roll_no='DEV_TEST_S1' if a=='sync' else 'DEV_TEST_S2',captured_at=now)
            fields=dict(events=[event],device_now=now) if a=='sync' else dict(events=json.dumps([event]))
            result=call(full,p,a,**fields)['results'][0]
            check(result.get('success') and result.get('offline_sync'),'Offline scan failed '+str(result.get('message',''))[:80])
            call(full,p,a,**fields)
            check(sql("SELECT COUNT(*) FROM attendance_kiosk_events WHERE institution_id=1 AND event_uuid='"+event['event_id']+"'")=='1','Unexpected event count')
            return 'Offline event recorded once after replay'
        if a=='revoke_offline_device':
            call(full,p,a,device_id=ctx['device'])
            check(full.request('student_management/attendance_kiosk_api.php',dict(action='roster'))[0]==401,'Device still active')
            return 'Revoked and refused on reuse'
        if a in ('get_active_qr_session','get_session_stats'):
            if 'qr' not in ctx:
                created=call(full,p,'create_session',section='A',class_name='DEV_TEST_Year1',subject_id=1,technology_id=1,lecture_start='09:00',schedule_shift='Morning',timetable_override=1,override_reason='DEV_TEST supervised attendance')
                ctx['qr']=created['token']
            call(full,p,a,token=ctx['qr'])
            return 'QR session query succeeded'
        if a in ('data','fetch_stats','fetch_logs'):
            status,h,b=full.request(p+'?action='+a)
            key={'data':'locations','fetch_stats':'present','fetch_logs':'pagination'}[a]
            check(status==200 and key in json.loads(b),'Missing '+key)
            return 'Validated GET payload'
        if a=='search_students' and 'global_attendance' in p:
            status,h,b=full.request(p,dict(action=a,query='DEV_TEST unseen'))
            check(status==200 and b'No students found' in b,'Unexpected search HTML')
            return 'Expected empty roster response'
        value=call(full,p,a,session_id=1,sess_id=1,technology_id=0 if a=='preview_risk_impact' else 1,
                   class_name='DEV_TEST_Year1',class_id=1,technology_ids='[1]',dept_tech='1_1',department_id=1,email='DEV_TEST_unused@example.invalid',query='DEV_TEST',date='2026-01-01',dept_id=1,tech_id=1,search='DEV_TEST',q='DEV_TEST',year=2026,month='December',staff_id=2)
        if a=='preview_risk_impact':
            check(value['total_students']>0 and value['difference']==value['proposed_risk_count']-value['current_risk_count'],'Risk totals inconsistent')
        check(isinstance(value,(dict,list)),'Unexpected payload')
        return 'Structured success response'
    if group=='departments':
        tech=a.endswith('technology')
        table='technologies t JOIN departments d ON t.dept_id=d.id' if tech else 'departments d'
        query='SELECT IF('+('t' if tech else 'd')+".archived_at IS NULL,'active','archived') FROM "+table+" WHERE d.institution_id=1 AND d.name='DEV_TEST_spare'"
        before=sql(query)
        status,h,b=full.request(p,dict(action=a,ajax=1,dept_id=2,tech_id=2))
        expected={'archive':'archived','restore':'active','delete':''}[a.split('_')[0]]
        check(status in (200,302) and before and before!=expected and sql(query)==expected,'Department state mismatch HTTP '+str(status))
        return 'Tenant record read back'
    if group=='library_books':
        call(full,p,a,ids='1',category='DEV_TEST History',rack='DEV_TEST A',mode='add',amount=2,reason='DEV_TEST received')
        column,value={'bulk_category':('category','DEV_TEST History'),'bulk_rack':('location_rack','DEV_TEST A'),
                      'bulk_stock_adjust':('total_qty','4'),'bulk_delete_books':('id','')}[a]
        check(sql('SELECT '+column+' FROM library_books WHERE institution_id=1 AND id=1')==value,'Inventory readback mismatch')
        return 'Stock record checked'
    if group=='academic_policies_ajax':
        scope=dict(technology_id=1,session_id=1,subject_id=1,starts_on='2026-01-01')
        v=ctx.get('version',0)
        if a=='version':
            check(call(full,p,a,id=v)['version']['state']=='approved','Wrong state')
            return 'Approved version returned'
        if a in ['resolve_assignment','withdraw_assignment']:
            if 'assignment' not in ctx:
                ctx['assignment']=call(full,p,'plan_assignment',id=v,scope=scope)['id']
            if a=='resolve_assignment':
                check(int(call(full,p,a,scope=scope)['id'])==int(ctx['assignment']),'Assignment mismatch')
            else:
                call(full,p,a,id=ctx['assignment'])
                check(call(full,p,'resolve_assignment',scope=scope) is None,'Assignment still active')
            return 'Checked effective assignment'
        if a in ['cancel_impact','advance_impact','queue_impact','impact_job']:
            if a=='queue_impact' or not call(full,p,'impact_job') or a=='advance_impact':
                call(full,p,'queue_impact',id=v,scope=scope)
            job=call(full,p,'impact_job')
            check(job and job['id'],'Missing job')
            if a in ['cancel_impact','advance_impact']:
                call(full,p,a,id=job['id'],revision=job['revision'])
                after=call(full,p,'impact_job')
                check(after['state']=='cancelled' if a=='cancel_impact' else after!=job,'Job state unchanged')
            return 'Checked impact job'
        value=call(full,p,a,id=v,scope=scope)
        check(isinstance(value,(dict,list)),'Missing data')
        return 'Successful structured response'
    raise RuntimeError('Unknown group')

def note(p,a):
    if p.startswith('includes/'):
        return 'Internal code or status literal. Trace through its calling workflow.'
    if p.startswith('install/'):
        return 'Installer context'
    if Path(p).stem in ['student_portal','student_notifications','student_homework','student_library','student_profile','take_quiz','student_attendance_ajax']:
        return 'Requires student flow'
    if 'otp' in a or 'gdrive' in a or a.startswith(('test_','send_','process_','sync_license')):
        return 'External service or dedicated fixture needed'
    return 'Workflow fixture and outcome assertion needed'

target=out/'LocalTransactionRun.csv'
columns=['Controller','Token','Outcome','Evidence','Run']
def save():
    scratch=target.with_suffix('.csv.tmp')
    with scratch.open('w',encoding='utf-8-sig',newline='') as f:
        w=csv.writer(f,lineterminator='\n')
        w.writerow(columns)
        for key in pending:
            w.writerow([*key,*results.get(key,('Uncovered',note(*key),''))])
    for attempt in range(30):
        try:
            scratch.replace(target)
            return
        except PermissionError:
            time.sleep(.2)
    raise RuntimeError('Close LocalTransactionRun.csv before resuming')

def main():
    if opts.otp:
        import portal_otp
        portal_otp.start(sys.modules[__name__])
        return
    planned=dict(cases())
    check(set(planned)<=set(pending),'Check inventory alignment')
    print(len(pending),'inventory entries,',len(planned),'executable checks')
    if opts.authorized:
        authorized.start(sys.modules[__name__],set(pending)-set(planned))
        return
    if opts.remaining:
        inventory=[key for key in pending if key not in planned]
        print(len(inventory),'extended inventory entries')
        if opts.plan:
            return
        run_more(inventory)
        return
    if opts.plan:
        return
    if target.exists() and not opts.fresh:
        with target.open(encoding='utf-8-sig') as f:
            for p,a,state,msg,prev in list(csv.reader(f))[1:]:
                if state in ('Passed','Restricted') and (p,a) in planned:
                    results[p,a]=state,msg,prev
    remaining=set(planned)-set(results)
    if not remaining:
        print('All implemented checks have saved results. Use --fresh to repeat.')
        return
    save()
    global full,limited,peer
    with sandbox():
        full=Staff('full',1)
        limited=Staff('none',2)
        peer=Staff('review',4)
        call(full,'student_management/library_books.php','add_book',title='DEV_TEST Lib',author='DEV_TEST Author',quantity=2)
        policy_setup()
        payroll='student_management/payroll_ajax.php'
        call(full,payroll,'configure_staff_salary',staff_id=2,gross_salary=40000,employee_code='DEV_TEST_E1',disbursement_mode='bank')
        call(full,payroll,'generate_payroll',month='December',year=2026)
        call(full,payroll,'save_bank_letter',payroll_run_id=1,letter_no='DEV_TEST_01',bank_name='DEV_TEST Bank')
        rerun={p for p,a in remaining if planned[p,a] not in ('download','restricted')}
        if 'student_management/attendance_kiosk_api.php' in rerun or 'student_management/global_attendance.php' in rerun:
            rerun.update(['student_management/attendance_kiosk_api.php','student_management/global_attendance.php'])
        for i,((p,a),group) in enumerate(planned.items(),1):
            # Rebuild dependent state in a fresh sandbox, even after resuming.
            if (p,a) not in remaining and (p not in rerun or group in ('download','restricted')):
                continue
            try:
                state,msg=('Restricted' if group=='restricted' else 'Passed'),execute(p,a,group)
            except (RuntimeError,ValueError,KeyError,IndexError,TypeError,zipfile.BadZipFile) as exc:
                state,msg='Review',str(exc).replace(password,'[hidden]')[:140]
            results[p,a]=state,msg,db
            print(i,state,p,a,msg,flush=True)
            save()
        for w in [full,limited,peer]:
            w.request('auth/logout.php')
    print(collections.Counter(r[0] for r in results.values()),target)
    if any(r[0]=='Review' for r in results.values()):
        raise SystemExit(1)

def run_more(inventory):
    global full,limited,peer
    with sandbox():
        full=Staff('full',1)
        limited=Staff('none',2)
        peer=Staff('review',4)
        call(full,'student_management/library_books.php','add_book',title='DEV_TEST Lib',author='DEV_TEST Author',quantity=2)
        policy_setup()
        extra.run_extended(sys.modules[__name__],inventory)
        for actor in full,limited,peer:
            actor.request('auth/logout.php')

ctx={}
results={}
if __name__=='__main__':
    main()
