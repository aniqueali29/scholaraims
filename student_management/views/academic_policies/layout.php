<link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
<link rel="stylesheet" href="assets/css/academic_policies.css?v=<?= getAssetVersion() . '_' . filemtime(__DIR__ . '/../../assets/css/academic_policies.css') ?>">
<section class="sa-module-page ap" id="academic-policies"
    data-institution="<?= (int)($institution['id'] ?? 0) ?>"
    data-session="<?= (int)($institution['active_session_id'] ?? 0) ?>"
    data-session-name="<?= htmlspecialchars((string)($institution['active_session'] ?? ''), ENT_QUOTES) ?>"
    data-workspace="<?= htmlspecialchars($workspace ?? 'policies', ENT_QUOTES) ?>"
    <?php if (($workspace ?? '') === 'overview'): ?>
    data-pages="<?= htmlspecialchars(json_encode($workflows, JSON_THROW_ON_ERROR), ENT_QUOTES) ?>"
    data-calendar-requirements="<?= htmlspecialchars(json_encode($calendarRequirements ?? [], JSON_THROW_ON_ERROR), ENT_QUOTES) ?>"
    <?php endif; ?>
    data-actor="<?= $actor ?>" data-edit="<?= (int)($canEdit && $canScore) ?>" data-review="<?= (int)$canReview ?>"
    data-assign="<?= (int)($canAssign ?? false) ?>"
    data-impact="<?= (int)($canImpact ?? false) ?>"
    data-activate="<?= (int)($canActivate ?? false) ?>"
    data-register="<?= (int)($canRegisterPaper ?? false) ?>" data-freeze="<?= (int)($canFreezePaper ?? false) ?>"
    data-assess="<?= (int)($canAssess ?? false) ?>"
    data-publish="<?= (int)($canPublish ?? false) ?>"
    data-convert="<?= (int)($canConvert ?? false) ?>"
    data-legacy-read="<?= (int)($canReadLegacy ?? false) ?>"
    data-progress="<?= (int)($canProgress ?? false) ?>"
    data-enrollment-approve="<?= (int)($canProgress && checkPermission('exam_enrollment_approve')) ?>"
    data-gazette="<?= (int)($canGazette ?? false) ?>" data-export="<?= (int)($canExportGazette ?? false) ?>"
    data-amend="<?= (int)($canAmend ?? false) ?>" data-hold="<?= (int)($canHold ?? false) ?>"
    data-exception="<?= (int)($canException ?? false) ?>"
    data-permit="<?= (int)($canPermit ?? false) ?>"
    data-mark="<?= (int)($canMark ?? false) ?>" data-verify="<?= (int)($canVerify ?? false) ?>"
    data-today="<?= date('Y-m-d') ?>"
    data-teaching="<?= (int)($canTeach ?? false) ?>" data-teacher-only="<?= (int)($teacherOnly ?? false) ?>"
    data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>"
    data-templates="<?= htmlspecialchars(json_encode($templates,JSON_THROW_ON_ERROR),ENT_QUOTES) ?>">
    <?php renderPageHeader([
        'title'=>$workflow['label'] ?? 'Academic Policies', 'icon'=>['impact'=>'fas fa-chart-column','pilots'=>'fas fa-flask','legacy'=>'fas fa-clock-rotate-left'][$workspace ?? ''] ?? 'fas fa-sliders',
        'subtitle'=>$workflow['description'] ?? 'Examination rules, policy assignments and paper rosters',
        'actions'=>'<div id="ap-tools"></div>'
    ]); ?>
    <?php if (!$canScore && !$teacherOnly): ?><p class="alert alert-warning">Editing requires 64-bit PHP with BCMath.</p><?php endif; ?>
    <div class="ap-error" role="alert" hidden></div>
    <div class="ap-status" role="status"></div>
    <div class="ap-body">
        <div class="sa-policy-loader" role="status" aria-label="Loading examination workspace">
            <div class="sap-panel"><span class="sa-page-loader-block sap-heading"></span>
                <span class="sa-page-loader-block sap-detail"></span></div>
        </div>
    </div>
</section>
<script src="assets/js/academic_policies.js?v=<?= getAssetVersion() . '_' . filemtime(__DIR__ . '/../../assets/js/academic_policies.js') ?>"></script>
<?php require __DIR__.'/../layout/exam_field_help.php'; ?>
