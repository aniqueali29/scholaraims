"""Transport doubles for the disposable portal sandbox only. No network sockets."""
import json

OTP = {
    'request_transfer_fee_override_otp':'admission_transfer_fee_override_otp',
    'request_payment_override_otp':'fee_payment_amount_override_otp',
    'student_delete_send_otp':'student_permanent_delete_otp',
}
SMS = 'resend_invoice_sms'

SMTP = r"""<?php
if (PHP_SAPI !== 'cli-server' || function_exists('stream_socket_client')) exit(1);
foreach (['MAIL_CONFIG_LOCKED'=>'true','MAIL_MODE'=>'sync','SMTP_ENABLED'=>'true','SMTP_AUTH_SEC'=>'true',
          'MAIL_HOST'=>'smtp.example.invalid','MAIL_PORT'=>'465','MAIL_FROM'=>'audit@example.invalid',
          'MAIL_USER'=>'local-user','MAIL_PASS'=>'local-password'] as $key=>$value) {
    $_SERVER[$key]=$_ENV[$key]=$value;
    putenv("$key=$value");
}
class AuditMailbox {
    public $context;
    public static array $messages=[];
    private string $reply="220 fixture ready\r\n";
    private string $buffer='';
    private string $to='';
    private bool $body=false;
    public function stream_open($path,$mode,$options,&$opened): bool {return true;}
    public function stream_set_option($option,$a,$b): bool {return true;}
    public function stream_eof(): bool {return false;}
    public function stream_read($size): string {
        $part=substr($this->reply,0,$size);
        $this->reply=substr($this->reply,$size);
        return $part;
    }
    public function stream_write($chunk): int {
        $this->buffer.=$chunk;
        if (!str_ends_with($this->buffer,$this->body?"\r\n.\r\n":"\r\n")) return strlen($chunk);
        $cmd=trim($this->buffer);
        $this->buffer='';
        if ($this->body) {
            self::$messages[]=[$this->to,quoted_printable_decode($cmd)];
            $this->body=false;
            $this->reply=defined('AUDIT_REJECT_MAIL') ? "550 fixture rejected\r\n" : "250 queued as DEVTEST001\r\n";
        } elseif (preg_match('/^RCPT TO: <([^>]+)>$/',$cmd,$m)) {
            $this->to=strtolower($m[1]);
            $this->reply="250 OK\r\n";
        } else {
            $this->body=$cmd==='DATA';
            $this->reply=match(true) {
                str_starts_with($cmd,'EHLO ')=>"250-fixture\r\n250 AUTH LOGIN\r\n",
                $cmd==='AUTH LOGIN',$cmd===base64_encode('local-user')=>"334 next\r\n",
                $cmd===base64_encode('local-password')=>"235 OK\r\n",
                str_starts_with($cmd,'MAIL FROM:')=>"250 OK\r\n",
                $this->body=>"354 continue\r\n",
                $cmd==='QUIT'=>"221 bye\r\n",
                default=>"500 unsupported\r\n",
            };
        }
        return strlen($chunk);
    }
}
stream_wrapper_register('auditmail',AuditMailbox::class);
if (!function_exists('stream_socket_client')) {
    function stream_socket_client($address,&$errno,&$error,...$unused) {
        return $address==='ssl://smtp.example.invalid:465' ? fopen('auditmail://local','r+') : false;
    }
}
if (defined('AUDIT_OTP_FLOW')) ob_start();
register_shutdown_function(static function(){
    $key='SESSION_KEY';
    $state=$_SESSION[$key]??[];
    if (count(AuditMailbox::$messages)!==1 || ($state['expires']??0)<=time()
        || (int)$state['actor_user_id']!==1 || (int)$state['institution_id']!==1) return;
    [$to,$mime]=AuditMailbox::$messages[0];
    $expected='dev_test_full@example.invalid';
    if ($key!=='fee_payment_amount_override_otp') {
        $license=LicenseHelper::getLicenseData();
        $expected=strtolower(trim($license['email']??$license['envato_username']??''));
    }
    if (!$expected || $to!==$expected) return;
    preg_match_all('/(?<!\d)\d{6}(?!\d)/',strip_tags($mime),$matches);
    foreach(array_unique($matches[0]) as $code) {
        if(password_verify($code,$state['hash'])) {
            if (defined('AUDIT_OTP_FLOW') && !headers_sent()) {
                header('X-Fixture-Code: '.$code);
                header('X-Fixture-TTL: '.($state['expires']-time()));
            }
            file_put_contents(__DIR__.'/receipt',$key);
            break;
        }
    }
});
"""

WORKER = r"""<?php
if (PHP_SAPI!=='cli' || function_exists('curl_exec') || function_exists('curl_setopt')) exit(1);
require_once 'connection/db_config.php';
require_once 'includes/SmsService.php';
if (strcasecmp(realpath($conn->query('SELECT @@datadir')->fetch_row()[0]),__DIR__)) exit(1);
if ($argv[1]==='prepare') {
    $encrypted=SecurityHelper::encrypt(str_repeat('a',32));
    $stmt=$conn->prepare("UPDATE global_attendance_settings SET enable_sms=1,enable_sms_fees=1,
        messaging_mode='sms',messaging_service='twilio',twilio_sid=CONCAT('AC',REPEAT('1',32)),
        twilio_token=?,twilio_phone='+12025550123',sms_quiet_hours_enabled=0,
        sms_template_fees='DEV_TEST invoice [Invoice #] amount [Amount]' WHERE institution_id=1");
    $stmt->bind_param('s',$encrypted);
    $stmt->execute();
    echo 'ready';
    exit;
}
if (!function_exists('curl_exec')) {
    function curl_setopt($handle,$option,$value) {
        if ($option===CURLOPT_POSTFIELDS) parse_str($value,$GLOBALS['payload']);
        return true;
    }
    function curl_exec($handle) {
        $GLOBALS['calls']++;
        $p=$GLOBALS['payload']??[];
        if (($p['To']??'')!=='+923000000001' || ($p['From']??'')!=='+12025550123'
            || !str_starts_with($p['Body']??'','DEV_TEST invoice #4 amount '.$GLOBALS['amount'])) return false;
        return json_encode(['sid'=>'SM'.str_repeat('2',32)]);
    }
    function curl_getinfo($handle,$key) {return $key===CURLINFO_HTTP_CODE ? 201 : null;}
}
$calls=0;
$amount=number_format((float)$conn->query("SELECT total_amount-paid_amount FROM fee_invoices WHERE institution_id=1 AND id=4")->fetch_row()[0],2);
$settings=SmsService::getInstitutionSettings($conn,1);
SmsService::processSmsQueue($conn,1,$settings,1,'fee');
SmsService::processSmsQueue($conn,1,$settings,1,'fee');
$count=$conn->query("SELECT COUNT(*) FROM sms_queue WHERE institution_id=1 AND status='provider_accepted'
    AND provider_message_id=CONCAT('SM',REPEAT('2',32)) AND business_type='fee_invoice' AND business_id='4'")->fetch_row()[0];
echo ($calls===1 && (int)$count===1)?'accepted':'failed '.$calls;
"""

def request(s,actor,path,form,action):
    receipt=s.tmp/'receipt'
    receipt.unlink(missing_ok=True)
    hook=s.tmp/'mailbox.php'
    if action in OTP:
        hook.write_text(SMTP.replace('SESSION_KEY',OTP[action]))
    else:
        worker=s.tmp/'local_sms.php'
        worker.write_text(WORKER)
        cli=[arg+',curl_setopt,curl_getinfo' if str(arg).startswith('disable_functions=') else arg for arg in s.guarded]
        s.check(s.run(cli+[worker,'prepare'])=='ready','SMS fixture setup failed')
    try:
        response=actor.request(path,form)
        if action==SMS and response[0]==200 and json.loads(response[2]).get('status')=='success':
            s.check(s.sql("SELECT COUNT(*) FROM sms_queue WHERE institution_id=1 AND business_type='fee_invoice' AND business_id='4' AND status='pending'")=='1','Expected one pending SMS')
            result=s.run(cli+[worker,'dispatch'])
            s.check(result=='accepted','SMS dispatch check '+result[:45])
        return response
    finally:
        hook.unlink(missing_ok=True)
        if action==SMS:
            s.sql('UPDATE global_attendance_settings SET enable_sms=0 WHERE institution_id=1')
