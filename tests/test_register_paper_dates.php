<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/AcademicExamCycles.php';
require_once __DIR__.'/../includes/AcademicPolicyAssignments.php';

final class PaperDateChecks
{
    use AcademicExamCycles, AcademicPolicyAssignments;
    public static function run(): void
    {
        $session=['start_date'=>'2026-01-01','end_date'=>'2027-06-30'];
        $today='2026-12-20';
        $cycle=['registration_from'=>$today,'registration_until'=>'2026-12-31',
            'evidence_cutoff'=>'2026-12-31','reference_day'=>'2026-12-31'];
        self::validatePaperDates($cycle,$session,$today,false);
        self::validatePaperDates(array_fill_keys(array_keys($cycle),$today),$session,$today,false);
        self::validatePaperDates(['registration_until'=>$today]+$cycle,$session,'2026-12-21',true);
        foreach ([
            ['registration_from','2025-12-31','opening'],
            ['registration_from','2026-12-21','open on'],
            ['registration_until','2026-12-19','closing'],
            ['evidence_cutoff','2026-12-30','evidence cutoff'],
            ['reference_day','2026-12-30','policy reference'],
            ['reference_day','2027-07-01','policy reference'],
        ] as [$field,$day,$expected]) {
            try {
                self::validatePaperDates([$field=>$day]+$cycle,$session,$today,false);
            } catch (InvalidArgumentException|DomainException $e) {
                if (str_contains($e->getMessage(),$expected)) continue;
                throw $e;
            }
            throw new RuntimeException("Unexpected acceptance of $field $day");
        }
        echo "Register Paper date checks passed.\n";
    }
}
PaperDateChecks::run();
