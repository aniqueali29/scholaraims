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
}
