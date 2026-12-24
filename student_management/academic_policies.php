<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/bootstrap.php';
requireLogin($_SERVER['REQUEST_URI'] ?? null, true);
$institution = requireInstitutionApproval($conn);
// Grading staff can work here without access to confidential policy or exam data.
if (($_GET['workspace'] ?? '') === 'assessments') {
    if (!$institution || !empty($_SESSION['impersonation']) || !checkPermission('grading')) {
        http_response_code(403);
        exit('Internal assessment access is required.');
    }
    require __DIR__.'/grading_setup.php';
    return;
}
$canTeach=checkPermission('exam_marks_enter');
$teacherOnly=!checkPermission('academic_policy_view');
if (!$institution || ($teacherOnly && !$canTeach) || !empty($_SESSION['impersonation'])) {
    http_response_code(403);
    exit('Academic policy access is required.');
}
require_once __DIR__.'/../includes/ExamPolicyReadinessService.php';
require_once __DIR__.'/../includes/ExamPolicyService.php';
require_once __DIR__.'/views/layout/page_header.php';

require_once __DIR__.'/../includes/ExaminationNavigation.php';
$workflows = ExaminationNavigation::pages();
$workspace = $_GET['workspace'] ?? ($teacherOnly ? 'teaching' : 'policies');
if (!is_string($workspace) || !isset($workflows[$workspace])) {
    http_response_code(403);
    exit('This examination workspace is unavailable.');
}
$workflow = $workflows[$workspace];
$calendarRequirements = $workspace === 'overview' && !isset($workflows['calendar'])
    ? ExaminationNavigation::calendarRequirements() : [];
$canEdit = !$teacherOnly && checkPermission('academic_policy_edit');
$canReview = checkPermission('academic_policy_approve');
$canAssign = checkPermission('academic_policy_assign') && hasInstitutionWideExamScope();
$templates = [];
$canScore = extension_loaded('bcmath') && PHP_INT_SIZE>=8;
$canImpact = $canAssign && $canScore && checkPermission('exam_results');
$canConvert = $canImpact && $canEdit && checkPermission('exam_policy_convert');
$canReadLegacy = $canConvert && checkPermission('exam_audit_view');
$canActivate = $canImpact && checkPermission('academic_policy_activate');
$canRegisterPaper = $canImpact && checkPermission('exam_cycle_manage');
$canFreezePaper = $canImpact && checkPermission('exam_roster_review');
$canAssess = ($canRegisterPaper || $canFreezePaper) && checkPermission('exam_eligibility');
$canException = $canAssess && checkPermission('exam_exception_approve');
$canMark = ($canRegisterPaper || $canFreezePaper) && checkPermission('exam_marks_enter');
$canVerify = ($canRegisterPaper || $canFreezePaper) && checkPermission('exam_marks_verify');
$canPermit = ($canRegisterPaper || $canFreezePaper) && checkPermission('exam_permit_issue');
$canPublish = ($canRegisterPaper || $canFreezePaper) && checkPermission('exam_publish');
$canGazette = ($canRegisterPaper || $canFreezePaper) && checkPermission('exam_audit_view');
$canExportGazette = $canGazette && checkPermission('exam_export');
$canProgress = $canGazette && checkPermission('promotion_management');
$canAmend = $canMark && checkPermission('exam_amend');
$canHold = $canMark && checkPermission('exam_hold_manage');
if ($canEdit && $canScore) {
    foreach (ExamPolicyService::getPresets() as $preset) {
        $templates[] = ['name'=>$preset['name'], 'policy'=>ExamPolicyReadinessService::scoringDraft($preset)];
    }
}
$csrf = generateCSRFToken();
$actor = (int)$_SESSION['user_id'];
require __DIR__.'/views/academic_policies/layout.php';
