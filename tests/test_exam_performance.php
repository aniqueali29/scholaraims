<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/ExamPerformance.php';
$stats=new ExamPerformance();
foreach (['pass'=>91,'grace'=>50,'fail'=>22,'fail_component'=>60,'absent'=>0,'held'=>100] as $status=>$value) {
    $stats->add(['status'=>$status,'final_percentage'=>$value,'grade'=>$value>=50?'A':'F',
        'failed_minima'=>$status==='fail_component'?['lab']:[]],'DEV_TEST_Program',1,'DEV_TEST_Paper');
}
$data=$stats->report();
$row=$data['groups'][0];
if ($row['scored']!==4 || $row['rate']!==50.0 || $row['median']!==55.0 || $row['mean']!==55.75
    || $row['low']!==22.0 || $row['high']!==91.0 || $row['held']!==1 || $row['absent']!==1
    || $data['grades']!==['A'=>3,'F'=>1] || $data['minima']!==['lab'=>1]) {
    throw new RuntimeException('Invalid performance summary');
}
echo "Exam performance metrics passed.\n";
