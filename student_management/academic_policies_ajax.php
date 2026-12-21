<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../includes/AcademicPolicyService.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
requireLogin($_SERVER['REQUEST_URI'] ?? null,true,['success'=>false,'message'=>'Please sign in again.']);
$institution = requireInstitutionApproval($conn);
if (!$institution || !empty($_SESSION['impersonation'])
    || $_SERVER['REQUEST_METHOD'] !== 'POST' || !validateCSRFToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    http_response_code(403);
    exit(json_encode(['message'=>'Access denied. Check permissions or refresh your session.']));
}
try {
    $payload = file_get_contents('php://input',false,null,0,262145);
    if (strlen($payload)>262144) throw new InvalidArgumentException('Policy request exceeds 256 KiB.');
    $data = json_decode($payload,true,16,JSON_THROW_ON_ERROR);
    $action = $data['action'] ?? '';
    if (!in_array($action,['teaching_papers','teacher_sheet','teacher_marks'],true) && !checkPermission('academic_policy_view')) {
        http_response_code(403);
        exit(json_encode(['message'=>'Policy access denied.']));
    }
    $permission = match ($action) {
        'teaching_papers','teacher_sheet','teacher_marks' => 'exam_marks_enter',
        'schedule_options','save_schedule','cancel_schedule','marking_window','change_window' => 'exam_cycle_manage',
        'dashboard','version','entry_items' => 'academic_policy_view',
        'impact','impact_job','queue_impact','advance_impact','cancel_impact','pilots','request_pilot','run_pilot' => 'exam_results',
        'setup_coverage','decide_pilot' => 'academic_policy_activate',
        'papers','paper' => ($data['review'] ?? false) ? 'exam_roster_review' : 'exam_cycle_manage',
        'roster_options' => 'exam_cycle_manage',
        'change_roster' => ($data['decision'] ?? '')==='pending'?'exam_cycle_manage':'exam_roster_review',
        'preview_paper','submit_paper' => 'exam_cycle_manage',
        'review_paper' => 'exam_roster_review',
        'entry_health','exceptions','change_exception','preview_entry','record_entry' => 'exam_eligibility',
        'permit_register','control_permits','change_permits' => 'exam_permit_issue',
        'publication','publish','resolve_release' => 'exam_publish',
        'gazette','legacy_results' => 'exam_audit_view',
        'conversion_inventory','preview_conversion','convert_legacy' => 'exam_policy_convert',
        'progression','enrollment_reviews','enrollment_decide' => 'promotion_management',
        'export_gazette' => 'exam_export',
        'activate_cycle' => 'academic_policy_activate',
        'mark_history','mark_sheet' => ($data['verify'] ?? false) ? 'exam_marks_verify' : 'exam_marks_enter',
        'write_marks' => in_array($data['decision'] ?? '',['verified','returned'],true) ? 'exam_marks_verify' : 'exam_marks_enter',
        'draft','simulate','submit' => 'academic_policy_edit',
        'review' => 'academic_policy_approve',
        'assignments','check_assignment','plan_assignment','withdraw_assignment','resolve_assignment' => 'academic_policy_assign',
        default => throw new InvalidArgumentException('Unsupported policy action.'),
    };
    if (!checkPermission($permission)) {
        http_response_code(403);
        exit(json_encode(['message'=>'Policy permission required.']));
    }
    $service = new AcademicPolicyService($conn,(int)$institution['id'],(int)$_SESSION['user_id']);
    $id = $data['id'] ?? 0;
    $result = match ($action) {
        'schedule_options' => $service->scheduleOptions($id),
        'save_schedule','cancel_schedule' => $service->changeSchedule($id,$data['expected'] ?? -1,
            $action==='cancel_schedule' ? null : ($data['slot'] ?? []),(int)($institution['active_session_id'] ?? 0)),
        'entry_health' => $service->entryHealth($id,checkPermission('exam_permit_issue')),
        'teaching_papers' => $service->teachingPapers(),
        'teacher_sheet' => $service->teacherSheet($id,$data['window'] ?? 0),
        'teacher_marks' => $service->teacherMarks($id,$data['window'] ?? 0,$data['decision'] ?? '',$data['entries'] ?? []),
        'marking_window' => $service->markingWindow($id),
        'change_window' => $service->changeMarkingWindow($id,$data['expected'] ?? -1,$data['teacher'] ?? -1,
            $data['start'] ?? '',$data['end'] ?? ''),
        'dashboard' => $service->dashboard(),
        'setup_coverage' => $service->setupCoverage(),
        'conversion_inventory' => $service->conversionInventory(),
        'legacy_results' => $service->legacyResults($id,$data['page'] ?? 1,$data['digest'] ?? ''),
        'preview_conversion' => $service->previewConversion($id,$data['input'] ?? []),
        'convert_legacy' => $service->convertLegacy($id,$data['input'] ?? [],$data['manifest'] ?? ''),
        'entry_items' => $service->entryItems(),
        'papers' => $service->papers($data['review'] ?? false),
        'paper' => $service->paper($id,$data['review'] ?? false),
        'roster_options' => $service->rosterOptions($id),
        'change_roster' => $service->changeRoster($id,$data['admission'] ?? 0,$data['request'] ?? 0,
            $data['decision'] ?? '',$data['digest'] ?? '',$data['reason'] ?? ''),
        'preview_paper' => $service->previewPaper($data['scope'] ?? []),
        'submit_paper' => $service->submitPaper($data['scope'] ?? [],$data['digest'] ?? '',$data['admissions'] ?? []),
        'review_paper' => $service->reviewPaper($id,$data['digest'] ?? '',$data['decision'] ?? '',$data['reason'] ?? ''),
        'preview_entry' => $service->previewEntry($id),
        'exceptions' => $service->exceptions($id,$data['candidate_id'] ?? 0),
        'change_exception' => $service->changeException($id,$data['candidate_id'] ?? 0,$data['key'] ?? '',$data['decision'] ?? '',$data['input'] ?? []),
        'permit_register' => $service->permitRegister($id),
        'publication' => $service->publicationPanel($id),
        'progression' => $service->progression($id),
        'enrollment_reviews' => $service->enrollmentReviews($id),
        'enrollment_decide' => $service->decideEnrollment($id,(int)($data['version'] ?? -1),
            (string)($data['decision'] ?? ''),(string)($data['reason'] ?? ''), (string)($data['evidence'] ?? '')),
        'gazette','export_gazette' => $service->gazette($id,$data['publication'] ?? 0,$data['paper'] ?? 0,$data['page'] ?? 1,$action==='export_gazette'),
        'resolve_release' => $service->resolveReleaseReview($id,$data['review_id'] ?? 0,$data['reason'] ?? ''),
        'activate_cycle' => $service->activateCycle($id,$data['revision'] ?? -1,$data['digest'] ?? '',$data['state'] ?? '',$data['reason'] ?? '',$data['date'] ?? ''),
        'publish' => $service->publish($id,$data['state'] ?? '',$data['revision'] ?? -1,$data['digest'] ?? '',$data['reason'] ?? '',$data['holds'] ?? -1),
        'control_permits' => $service->controlPermits($id,$data['revision'] ?? -1,$data['digest'] ?? '',$data['state'] ?? '',$data['reason'] ?? ''),
        'change_permits' => $service->changePermits($id,$data['revision'] ?? -1,$data['operation'] ?? '',$data['rows'] ?? [],$data['reason'] ?? '',$data['key'] ?? ''),
        'mark_sheet' => $service->markSheet($id,$data['verify'] ?? false),
        'mark_history' => $service->markHistory($id,$data['candidate_id'] ?? 0,$data['verify'] ?? false),
        'write_marks' => $service->writeMarks($id,$data['decision'] ?? '',$data['entries'] ?? []),
        'record_entry' => $service->recordEntry($id,$data['digest'] ?? ''),
        'impact_job' => $service->impactJob(),
        'queue_impact' => $service->queueImpact($id,$data['scope'] ?? []),
        'advance_impact' => $service->advanceImpact($id,$data['revision'] ?? -1),
        'cancel_impact' => $service->cancelImpact($id,$data['revision'] ?? -1),
        'impact' => $service->impact($id,$data['scope'] ?? [],$data['view'] ?? []),
        'pilots' => $service->pilots(),
        'request_pilot' => $service->requestPilot($data['scope'] ?? [],$data['digest'] ?? ''),
        'run_pilot' => $service->runPilot($id,$data['view'] ?? []),
        'decide_pilot' => $service->decidePilot($id,$data['digest'] ?? '',$data['decision'] ?? '',$data['reason'] ?? ''),
        'assignments' => $service->assignments(),
        'check_assignment' => $service->previewAssignment($id,$data['scope'] ?? []),
        'plan_assignment' => $service->planAssignment($id,$data['scope'] ?? []),
        'withdraw_assignment' => $service->withdrawAssignment($id),
        'resolve_assignment' => $service->resolveAssignment($data['scope'] ?? []),
        'version' => (static function () use ($service,$id) {
            $row = $service->version($id);
            return ['version'=>$row,'history'=>$service->history($row['code'])];
        })(),
        'draft' => $service->draft($data['code'] ?? '',$data['expected'] ?? -1,$data['policy'] ?? []),
        'simulate' => $service->simulate($data['policy'] ?? [],$data['examples'] ?? []),
        'submit' => $service->submit($id,$data['digest'] ?? '',$data['examples'] ?? []),
        'review' => $service->review($id,$data['digest'] ?? '',$data['decision'] ?? '',$data['reason'] ?? ''),
    };
    echo json_encode(['success'=>true,'data'=>$result],JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException | DomainException $e) {
    http_response_code($e instanceof DomainException ? 409 : 422);
    echo json_encode(['message'=>$e->getMessage()]);
} catch (JsonException | TypeError $e) {
    http_response_code(422);
    echo json_encode(['message'=>'Invalid policy data. Check the fields and retry.']);
} catch (Throwable $e) {
    error_log('Academic policy request failed: '.get_class($e).' code '.$e->getCode());
    http_response_code(500);
    echo json_encode(['message'=>'Could not complete the request. Refresh to check the latest version before retrying.']);
}
