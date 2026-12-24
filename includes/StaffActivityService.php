<?php
declare(strict_types=1);
require_once __DIR__ . '/FeeExemptionService.php';
require_once __DIR__ . '/ExaminationNavigation.php';

/** Read-only projection. No queue processing or outbound messages. */
final class StaffActivityService
{
    public static function feed(mysqli $conn, array $institution): array
    {
        $tenant = (int)($institution['id'] ?? 0);
        $actor = (int)($_SESSION['user_id'] ?? 0);
        $session = (int)($institution['active_session_id'] ?? 0);
        if ($tenant < 1 || $tenant !== (int)($_SESSION['institution_id'] ?? 0)
            || $actor < 1 || !empty($_SESSION['impersonation'])
            || ($_SESSION['role'] ?? 'student') === 'student') {
            throw new DomainException('Staff access required.');
        }

        $alerts = $tasks = [];
        if (checkPermission('approve_fee_exemption')) {
            $service = new FeeExemptionService($conn, $tenant, $session ?: null);
            $manage = checkPermission('staff_management');
            foreach ($manage ? ['pending', 'assignment_required'] : ['pending'] as $tab) {
                foreach ($service->getMyApprovals($actor, ['tab' => $tab], $manage) as $row) {
                    $id = (int)$row['id'];
                    $alerts[] = [
                        'key' => $tab . '-' . $id . '-' . ($row['assigned_at'] ?? ''),
                        'title' => "Fee concession #$id",
                        'detail' => $tab === 'pending' ? 'Awaiting your review' : 'Assign an approver',
                        'module' => 'my_approvals.php?tab=' . $tab,
                    ];
                }
            }
        }

        if (isModuleEnabled('announcements', $institution) && checkPermission('announcements')) {
            $stmt = $conn->prepare("SELECT id, title, updated_at FROM announcements
                WHERE institution_id = ? AND (session_id IS NULL OR session_id = ?)
                AND audience IN ('all','teachers') AND (target_class IS NULL OR target_class IN ('all',''))
                ORDER BY updated_at DESC, id DESC LIMIT 20");
            $stmt->bind_param('ii', $tenant, $session);
            $stmt->execute();
            foreach ($stmt->get_result() as $row) {
                $alerts[] = [
                    'key' => 'notice-' . $row['id'] . '-' . $row['updated_at'],
                    'title' => $row['title'] ?: 'Announcement',
                    'detail' => 'Notice board · ' . $row['updated_at'],
                    'module' => 'announcements.php',
                ];
            }
            $stmt->close();
            if (checkPermission('announcement_write')) {
                $stmt = $conn->prepare("SELECT j.id, j.status, j.queued_count FROM announcement_broadcast_jobs j
                    JOIN announcements a ON a.id=j.announcement_id AND a.institution_id=j.institution_id
                    WHERE j.institution_id=? AND (a.session_id IS NULL OR a.session_id=?)
                    ORDER BY j.status IN ('pending','processing') DESC, j.id DESC LIMIT 20");
                $stmt->bind_param('ii', $tenant, $session);
                $stmt->execute();
                foreach ($stmt->get_result() as $row) {
                    $tasks[] = ['title' => 'Announcement broadcast #' . $row['id'],
                        'status' => $row['status'], 'detail' => $row['queued_count'] . ' queued',
                        'module' => 'announcements.php'];
                }
                $stmt->close();
            }
        }

        if (isset(ExaminationNavigation::pages()['impact'])) {
            $stmt = $conn->prepare("SELECT id, state, processed FROM exam_impact_jobs
                WHERE institution_id=? AND actor_id=? ORDER BY id DESC LIMIT 20");
            $stmt->bind_param('ii', $tenant, $actor);
            $stmt->execute();
            foreach ($stmt->get_result() as $row) {
                $tasks[] = ['title' => 'Exam impact analysis #' . $row['id'],
                    'status' => $row['state'], 'detail' => $row['processed'] . ' processed',
                    'module' => 'academic_policies.php?workspace=impact'];
            }
            $stmt->close();
        }
        return compact('alerts', 'tasks');
    }

    public static function workspaceFeed(mysqli $conn, array $institution, StaffWorkspaceService $workspace): array
    {
        $feed = self::feed($conn,$institution);
        $feed['preferences'] = $workspace->preferences();
        $feed['tasks'] = $workspace->taskCenter($feed['tasks']);
        $topics = $feed['preferences']['alertTopics']['value'] ?? ['notice','approvals'];
        $feed['alerts'] = array_values(array_filter($feed['alerts'], static fn($item) =>
            in_array(str_starts_with($item['key'],'notice-') ? 'notice' : 'approvals',$topics,true)));
        if (in_array('library',$topics,true) && isModuleEnabled('library',$institution)
            && (checkPermission('staff_library') || checkPermission('library'))) {
            $tenant = (int)$institution['id'];
            $actor = (int)$_SESSION['user_id'];
            $today = new DateTimeImmutable('today', new DateTimeZone(($institution['timezone'] ?? '') ?: 'Asia/Karachi'));
            $date = $today->format('Y-m-d');
            $tomorrow = $today->modify('+1 day')->format('Y-m-d');
            $stmt = $conn->prepare("SELECT id,due_date FROM library_transactions
                WHERE institution_id=? AND staff_id=? AND borrower_type='staff'
                AND status IN ('issued','overdue') AND return_date IS NULL AND due_date<=?
                ORDER BY due_date,id LIMIT 20");
            $stmt->bind_param('iis',$tenant,$actor,$tomorrow);
            $stmt->execute();
            foreach ($stmt->get_result() as $loan) {
                $due = $loan['due_date'];
                $state = $due<$date ? 'overdue' : ($due===$date ? 'due today' : 'due tomorrow');
                $feed['alerts'][] = [
                    'key'=>'library-'.$loan['id'].'-'.$due.'-'.($due<=>$date),
                    'title'=>'Library loan '.$state,
                    'detail'=>'Loan #'.$loan['id'].' · Due '.$due,
                    'module'=>'staff_library.php'
                ];
            }
            $stmt->close();
        }
        foreach ($feed['tasks'] as $task) {
            if (empty($task['report_id']) || !in_array($task['status'],$topics,true)) continue;
            $feed['alerts'][] = [
                'key'=>'report-'.$task['report_id'].'-',
                'title'=>($task['status']==='failed' ? 'Report failed · ' : 'Report ready · ').$task['title'],
                'detail'=>$task['summary'],
                'module'=>$task['module']
            ];
        }
        return $feed;
    }
}
