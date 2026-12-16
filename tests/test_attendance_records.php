<?php
// Connection-local fixture tables disappear on disconnect. No actual register is modified.
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../connection/db_config.php';
require_once __DIR__.'/../includes/AttendanceService.php';
require_once __DIR__.'/../includes/PreviewService.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
function verifyRegister($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}

foreach(['student_admissions','students','global_attendance','attendance','subjects','users','technologies','departments'] as $table){
$conn->query("CREATE TEMPORARY TABLE $table AS SELECT * FROM $table orig WHERE 0");
}
$conn->query("SET SESSION sql_mode=''");
$svc=new AttendanceService($conn,1,1);
$today=date('Y-m-d');
for($i=1;$i<=4;$i++){
$t=$i<3?1:2;
$conn->query("INSERT INTO students(id,institution_id,session_id,technology_id,class_name,section,status,name,roll_no) VALUES ($i,1,1,$t,'First','A','active','DEV_TEST_$i','$i')");
$conn->query("INSERT INTO global_attendance(institution_id,session_id,student_id,technology_id,class_name,section,att_date,eligible_count,status) VALUES(1,1,$i,$t,'First','A','$today',2,'present')");
}
$filters=['start_date'=>$today,'end_date'=>$today];

$stats=$svc->getGlobalAttendanceHistory($filters);
verifyRegister(count($stats['history'])===2 && $stats['stats']['avg_attendance']==100,'Programs merged');
verifyRegister($svc->getGlobalAttendanceHistory($filters+['student_id'=>1])['stats']['avg_attendance']==100,'Individual denominator');
verifyRegister(count($svc->getGlobalAttendanceDetails($today,'First','A',1)['students'])===2,'Daily roster leaked');

for($d=1;$d<=60;$d++) {
$conn->query("INSERT INTO global_attendance(institution_id,session_id,student_id,technology_id,class_name,section,att_date,eligible_count,status) VALUES(1,1,1,1,'First','A',DATE_SUB('$today',INTERVAL $d DAY),2,'present')");
}
$range=['start_date'=>date('Y-m-d',strtotime('-60 days')),'end_date'=>$today];

$_SESSION=['role'=>'super_admin','user_id'=>1];
$preview=new PreviewService($conn,1,1);
$report=$preview->resolvePreviewData('global_attendance','csv',$range,'DEV_TEST_Fixture');
verifyRegister($report['total_records']===62,'Export truncated');
$y=date('Y-m-d',strtotime('-1 day'));
foreach([1,2] as $sid){
$conn->query("INSERT INTO attendance(institution_id,session_id,student_id,technology_id,class_name,section,date,eligible_count,status,subject_id,lecture_start) VALUES(1,$sid,$sid,1,'First','A','$y',2,'present',7,'09:00')");
}

$day=['start_date'=>$y,'end_date'=>$y];
$report=$preview->resolvePreviewData('attendance_records','csv',$day+['session_id'=>2],'DEV_TEST_Fixture');
verifyRegister(count($report['rows'])===1 && $report['rows'][0]['student_name']==='DEV_TEST_1','Subject session mismatch');
verifyRegister($svc->getAttendanceExportData($day+['search'=>'No match'])['rows']===[],'Search ignored');
$details=$svc->getAttendanceSessionDetails($y,'First','A',7,'09:00',1);
verifyRegister($details['summary']['attendance_rate']==50 && count($details['students'])===1,'Historical denominator');
$conn->query("INSERT INTO attendance(institution_id,session_id,student_id,technology_id,class_name,section,date,eligible_count,status,subject_id,lecture_start) VALUES(1,1,1,1,'First','A','$y',2,'excused',7,'10:00')");
$hist=$svc->getAttendanceHistory($day);
verifyRegister(count($hist['history'])===2 && $hist['stats']['at_risk']===0,'Excused counted or lectures merged');
$conn->query("UPDATE global_attendance SET status='leave' WHERE student_id=1 AND att_date='$today'");
$hist=$svc->getGlobalAttendanceHistory($filters+['status'=>'leave']);
verifyRegister(count($hist['history'])===1 && $hist['history'][0]['present']==1 && $hist['history'][0]['leave_count']==1 && $hist['stats']['at_risk']===0,'Leave changed risk or hid other marks');
$conn->query("UPDATE global_attendance SET status='absent' WHERE student_id=1 AND att_date='$today'");
verifyRegister($svc->getGlobalAttendanceHistory($filters)['stats']['at_risk']===1,'Absence ignored');
$fourDays=['start_date'=>date('Y-m-d',strtotime('-3 days')),'end_date'=>$today];
verifyRegister($svc->getGlobalAttendanceHistory($fourDays)['stats']['at_risk']===0,'Exactly 75% is not at risk');
$conn->query("UPDATE global_attendance SET eligible_count=NULL WHERE technology_id=1 AND att_date='$today'");
$unknown=$svc->getGlobalAttendanceHistory($filters+['technology_id'=>1]);
verifyRegister($unknown['history'][0]['rate']===null && $unknown['stats']['avg_attendance']===null,'Unknown enrollment was fabricated');
echo "Attendance records PASS".PHP_EOL;
