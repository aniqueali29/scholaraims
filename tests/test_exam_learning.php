<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/ExamLearning.php';
$events=[['event'=>1,'points'=>'1','maximum'=>'3'],['event'=>2,'points'=>'6','maximum'=>'7']];
foreach ([['Simple Average','59.5238'],['Marks-Weighted Average','70.0000']] as [$method,$expected]) {
    foreach ([$events,array_reverse($events)] as $batch) {
        if (ExamLearning::mark($batch,$method,100)!==$expected) throw new RuntimeException($method);
    }
}
foreach ([[],[$events[0],$events[0]],[['event'=>1,'points'=>2,'maximum'=>1]]] as $invalid) {
    try {
        ExamLearning::mark($invalid,'Simple Average',20);
        throw new RuntimeException('Accepted invalid assessment');
    } catch (InvalidArgumentException|DomainException) {}
}
echo "Learning category weighting, precision, order and invalid events passed\n";
