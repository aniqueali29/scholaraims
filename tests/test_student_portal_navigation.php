<?php

$script = file_get_contents(__DIR__ . '/../student_management/assets/js/student_portal_shell.js');
$overview = file_get_contents(__DIR__ . '/../student_management/student_overview.php');
$quickStats = file_get_contents(__DIR__ . '/../student_management/views/student_overview/quick_stats.php');
$fees = file_get_contents(__DIR__ . '/../student_management/views/student_portal/student_fees_layout.php');
$publicVoucher = file_get_contents(__DIR__ . '/../student_management/views/public_fee_voucher/layout.php');
$profile = file_get_contents(__DIR__ . '/../student_management/views/student_profile/profile_form_layout.php');
$profileScript = file_get_contents(__DIR__ . '/../student_management/assets/js/student_profile.js');
$quizList = file_get_contents(__DIR__ . '/../student_management/views/student_quizzes/available_table.php');
$quizRoom = file_get_contents(__DIR__ . '/../student_management/take_quiz.php');
$examRoomView = file_get_contents(__DIR__ . '/../student_management/views/quizzes/exam_room.php');
$quizScript = file_get_contents(__DIR__ . '/../student_management/assets/js/quiz.js');
$appUrls = file_get_contents(__DIR__ . '/../student_management/assets/js/app_urls.js');
$forcePasswordModal = file_get_contents(__DIR__ . '/../student_management/views/student_portal/force_password_change_modal.php');
$portalLayout = file_get_contents(__DIR__ . '/../student_management/views/student_portal/student_portal_layout.php');
$htaccess = file_get_contents(__DIR__ . '/../.htaccess');
if (!is_string($script)
    || !str_contains($script, "const HASH_ALIASES = { timetables: 'timetable' }")
    || !str_contains($script, 'hashName = HASH_ALIASES[hashName] || hashName;')
    || !str_contains($script, 'cleanHash = HASH_ALIASES[cleanHash] || cleanHash;')
    || !str_contains($script, 'This portal page is unavailable.')
    || !str_contains($script, "e.target.closest('[data-password-toggle]')")
    || !str_contains($script, 'e.preventDefault();')
    || !str_contains($script, "passwordInput.type = showPassword ? 'text' : 'password';")
    || !is_string($forcePasswordModal)
    || substr_count($forcePasswordModal, 'data-password-toggle=') !== 2
    || !str_contains($forcePasswordModal, 'data-password-toggle="forceNewPassword"')
    || !str_contains($forcePasswordModal, 'data-password-toggle="forceConfirmPassword"')
    || !is_string($portalLayout)
    || !str_contains($portalLayout, "filemtime(\$studentPortalShellFile)")
    || !is_string($overview)
    || !str_contains($overview, "fee_summary_card.php")
    || !str_contains($overview, "student_quick_actions.php")
    || !is_string($quickStats)
    || !str_contains($quickStats, "'quizzes', 'student_quizzes.php'")
    || !str_contains($quickStats, "'Available Quizzes'")
    || !is_string($fees)
    || !str_contains($fees, 'Contract Total')
    || !str_contains($fees, 'aria-label="Breadcrumb"')
    || strpos($fees, 'Payment Information') > strpos($fees, 'student-fee-summary')
    || str_contains($fees, 'Print Current Voucher')
    || !str_contains($fees, 'Paid — history only')
    || !is_string($publicVoucher)
    || !str_contains($publicVoucher, "'Paid — history only'")
    || !str_contains($publicVoucher, '<dt>Payable now</dt>')
    || !str_contains($publicVoucher, "\$hasPayable = (float)")
    || !str_contains($publicVoucher, "'Balance due'")
    || str_contains($publicVoucher, "\$status === 'paid' ? 0.0")
    || !is_string($profile)
    || !str_contains($profile, 'id="studentProfileEmail"')
    || !str_contains($profile, 'id="studentEmailRequestOtp"')
    || !str_contains($profile, 'id="studentEmailVerifyOtp"')
    || !str_contains($profile, 'student_profile.js?v=')
    || !is_string($profileScript)
    || !str_contains($profileScript, 'studentProfileEmailHandlersBound')
    || str_contains($profileScript, 'if (window.studentProfileHandlersBound) return;')
    || !is_string($quizList)
    || substr_count($quizList, "getAppBaseUrl() . 'take-quiz?token='") !== 1
    || !str_contains($quizList, "getAppBaseUrl() . 'take-quiz'")
    || !str_contains($quizList, 'name="action" value="start_quiz"')
    || !str_contains($quizList, 'name="csrf_token"')
    || !is_string($quizRoom)
    || substr_count($quizRoom, "getAppBaseUrl() . 'portal#quizzes'") < 2
    || !str_contains($quizRoom, "getAppBaseUrl() . 'student_management/assets/'")
    || !str_contains($quizRoom, 'data-quiz-endpoint=')
    || !str_contains($quizRoom, 'vendors/jquery/jquery.min.js')
    || !str_contains($quizRoom, "require __DIR__ . '/../includes/toast_notifications.php'")
    || !str_contains($quizRoom, 'data-quiz-return-url=')
    || strpos($quizRoom, "if (\$_SERVER['REQUEST_METHOD'] === 'POST'") > strpos($quizRoom, "\$token = \$_GET['token']")
    || !str_contains($quizRoom, 'Unsupported quiz action.')
    || !str_contains($quizRoom, 'exam-room-page')
    || !is_string($examRoomView)
    || !str_contains($examRoomView, 'examFullscreenGate')
    || !str_contains($examRoomView, 'role="radiogroup"')
    || !is_string($quizScript)
    || !str_contains($quizScript, 'function postExamAction')
    || substr_count($quizScript, 'postExamAction(examEndpoint') !== 3
    || !str_contains($quizScript, 'document.documentElement.requestFullscreen()')
    || !str_contains($quizScript, 'selectionVersions.get(qSlide) !== requestVersion')
    || !str_contains($quizScript, 'violationEpisodeActive')
    || !str_contains($quizScript, 'scheduleViolationRecovery()')
    || str_contains($quizScript, 'isTabSwitching')
    || str_contains($quizScript, "fetch('take_quiz.php'")
    || !str_contains($quizScript, 'document.body.dataset.quizReturnUrl')
    || !is_string($appUrls)
    || !str_contains($appUrls, 'resolved.pathname.startsWith(prefix)')
    || !is_string($htaccess)
    || !str_contains($htaccess, 'RewriteRule ^student_portal\\.php$ student_management/student_portal.php [QSA,L]')
    || !str_contains($htaccess, 'RewriteRule ^take-quiz/?$ student_management/take_quiz.php [QSA,L]')) {
    fwrite(STDERR, "FAIL: Student portal navigation or fee self-service entry points are missing.\n");
    exit(1);
}

echo "Student portal navigation checks passed.\n";
