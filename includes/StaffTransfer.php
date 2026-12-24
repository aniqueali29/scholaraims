<?php
declare(strict_types=1);

/** Per-user task history only. Never retain file names, links, payloads or row data. */
final class StaffTransfer
{
    private const BROWSER_EVENTS = [
        'payroll'=>'Payroll', 'gazette'=>'Exam gazette', 'attendance'=>'Attendance session', 'bank'=>'Bank exceptions',
        'photo'=>'Student photo', 'credentials'=>'Student credentials', 'template'=>'Student template',
        'qr'=>'Student QR codes', 'qr_sample'=>'QR template', 'qr_portal'=>'Admission QR code', 'qr_zip_error'=>'Student QR codes',
        'preview_csv'=>'Report CSV', 'preview_pdf'=>'Report print / PDF', 'report_print'=>'Report print / PDF',
        'quiz_input'=>'Quiz questions', 'qr_input'=>'QR roster', 'qr_error'=>'QR roster', 'quiz_error'=>'Quiz questions',
    ];

    private static function staff(): bool
    {
        return (int)($_SESSION['institution_id'] ?? 0) > 0 && (int)($_SESSION['user_id'] ?? 0) > 0
            && ($_SESSION['role'] ?? 'student') !== 'student' && empty($_SESSION['impersonation']) && empty($_SESSION['is_demo']);
    }

    // Keep only server-produced report metadata. A separate reference per tab
    // avoids mixing reports when staff have several previews open.
    public static function rememberPreview(array $report, string $format): string
    {
        if (!self::staff() || !in_array($format, ['pdf','csv'], true)) return '';
        $id = bin2hex(random_bytes(16));
        $title = preg_replace('/\s+/u', ' ', (string)$report['title']);
        $count = max(0, (int)$report['total_records']);
        $description = strtoupper($format) . ' · ' . number_format($count) . ($count === 1 ? ' record' : ' records');
        if (($report['source'] ?? '') === 'admission_form_vouchers') {
            $range = (string)($report['subtitle'] ?? '');
            if (preg_match('~^(?:All dates|(?:Start|\d{4}-\d{2}-\d{2}) to (?:Today|\d{4}-\d{2}-\d{2}))$~iD', $range)) $description .= ' · ' . $range;
        }
        $_SESSION['staff_previews'][$id] = [
            (int)$_SESSION['institution_id'], (int)$_SESSION['user_id'], 'preview_' . $format,
            mb_substr($title, 0, 100 - mb_strlen($description) - 1) . "\n" . $description
        ];
        $_SESSION['staff_previews'] = array_slice($_SESSION['staff_previews'], -32, null, true);
        return $id;
    }

    public static function browser(mysqli $conn, string $event, string $preview = ''): void
    {
        if (!isset(self::BROWSER_EVENTS[$event]) || !self::staff()) throw new InvalidArgumentException();
        $import = str_ends_with($event, '_input') || in_array($event, ['quiz_error','qr_error'], true);
        $state = $import ? (str_ends_with($event, '_error') ? 'failed' : 'completed')
            : (in_array($event, ['preview_pdf','report_print'], true) ? 'requested' : 'generated');
        $label = self::BROWSER_EVENTS[$event];
        $entry = $_SESSION['staff_previews'][$preview] ?? null;
        if ($entry && $entry[0] === (int)$_SESSION['institution_id'] && $entry[1] === (int)$_SESSION['user_id'] && $entry[2] === $event) {
            $label = $entry[3];
        }
        self::record($conn, $import ? 'import' : 'export', $label, $event === 'qr_zip_error' ? 'failed' : $state);
    }

    private static function record(mysqli $conn, string $direction, string $label, string $state): int
    {
        $tenant = (int)$_SESSION['institution_id'];
        $actor = (int)$_SESSION['user_id'];
        $stmt = $conn->prepare('INSERT INTO staff_transfer_tasks
            (institution_id,user_id,direction,label,state,created_utc,updated_utc) VALUES (?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())');
        $stmt->bind_param('iisss', $tenant, $actor, $direction, $label, $state);
        $stmt->execute();
        return (int)$stmt->insert_id;
    }

    /** Capture actual attachment responses, including direct links and new windows. */
    public static function watchDownloads(mysqli $conn): void
    {
        static $installed = false;
        if ($installed || PHP_SAPI === 'cli' || headers_sent() || !self::staff()) return;
        $installed = true;
        header_register_callback(static function () use ($conn): void {
            if (http_response_code() !== 200 || !self::staff()) return;
            $headers = implode("\n", headers_list());
            if (!preg_match('/^Content-Disposition:\s*attachment;[^\r\n]*\.(csv|xlsx?|zip|pdf)(?:"|;|\s|$)/im', $headers, $match)) return;
            $page = basename($_SERVER['SCRIPT_FILENAME'] ?? '', '.php');
            if ($page === 'index' && isset($_SERVER['SCRIPT_NAME'])) $page = basename($_SERVER['SCRIPT_NAME'], '.php');
            if (in_array($page, ['system_backups','download_backup','download_homework_file'], true)) return;
            $label = ucwords(str_replace('_', ' ', preg_replace('/_ajax$/', '', $page)));
            if (preg_match('/^Content-Disposition:.*template/im', $headers)) $label .= ' template';
            try {
                self::record($conn, 'export', substr($label, 0, 80) . ' · ' . strtoupper($match[1]), 'generated');
            } catch (Throwable $e) {
                error_log('Staff export tracking unavailable');
            }
        });
    }

    public static function run(mysqli $conn, string $label, callable $operation, string $direction = 'import'): array
    {
        if (!self::staff()) return $operation();
        try {
            $id = self::record($conn, $direction, $label, 'running');
        } catch (Throwable $e) {
            error_log('Staff transfer tracking unavailable');
            return $operation();
        }
        $state = 'failed';
        try {
            $result = $operation();
            if (!empty($result['success']) || ($result['status'] ?? '') === 'success') {
                $state = $direction === 'export' ? 'generated' : 'completed';
                if (!empty($result['errors']) || !empty($result['failed']) || !empty($result['skipped'])) $state = 'partial';
                if (isset($result['imported']) && !$result['imported'] && !empty($result['errors'])) $state = 'failed';
            } elseif (in_array($result['status'] ?? '', ['warning','partial'], true)) {
                $state = 'partial';
            }
            return $result;
        } finally {
            try {
                $stmt = $conn->prepare('UPDATE staff_transfer_tasks SET state=?, updated_utc=UTC_TIMESTAMP()
                    WHERE id=? AND institution_id=? AND user_id=?');
                $stmt->bind_param('siii', $state, $id, $_SESSION['institution_id'], $_SESSION['user_id']);
                $stmt->execute();
            } catch (Throwable $e) {
                error_log('Staff transfer completion unavailable');
            }
        }
    }
}
