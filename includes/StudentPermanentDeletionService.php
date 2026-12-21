<?php
declare(strict_types=1);

require_once __DIR__ . '/SecurityHelper.php';
require_once __DIR__ . '/license_helper.php';
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/audit_helpers.php';

/**
 * OTP-protected, tenant-scoped permanent student removal.
 * Operational student data is erased; immutable security/audit evidence is anonymized.
 */
final class StudentPermanentDeletionService
{
    private const OTP_SESSION_KEY = 'student_permanent_delete_otp';
    private const OTP_LAST_SENT_KEY = 'student_permanent_delete_otp_last_sent';

    /** Tables whose evidence must survive, but without a live student reference. */
    private const ANONYMIZE_TABLES = ['authentication_events', 'library_transactions', 'reg_submissions', 'quiz_attempts'];

    /** Known restrictive dependencies, ordered child-first. */
    private const DELETE_FIRST = [
        'student_transfer_requests', 'fee_voucher_reissues', 'fee_payments',
        'fee_exemptions', 'student_admission_refunds', 'student_admission_roll_history',
        'student_admission_status_history', 'student_fee_plan_assignments',
        'student_fee_allocations', 'fee_invoices', 'student_admissions',
    ];

    public function __construct(private mysqli $conn, private int $institutionId)
    {
        if ($institutionId <= 0) {
            throw new InvalidArgumentException('Institution context is required.');
        }
    }

    public function preview(int $studentId): array
    {
        $student = $this->student($studentId);
        if (!$student) {
            return ['status' => 'error', 'message' => 'Student not found in this institution.'];
        }

        $licenseEmail = $this->licenseEmail();
        return [
            'status' => 'success',
            'student' => $this->publicStudent($student),
            'dependencies' => $this->dependencyCounts($studentId),
            'ready_to_delete' => $licenseEmail !== '',
            'blocked_reason' => $licenseEmail === '' ? 'The registered license email is unavailable.' : '',
            'otp_email' => $this->maskEmail($licenseEmail),
        ];
    }

    public function sendOtp(int $studentId, int $actorUserId, string $actorEmail): array
    {
        $preview = $this->preview($studentId);
        if (($preview['status'] ?? '') !== 'success' || empty($preview['ready_to_delete'])) {
            return ['status' => 'error', 'message' => $preview['blocked_reason'] ?? $preview['message'] ?? 'This student cannot be removed.'];
        }

        $lastSent = (int)($_SESSION[self::OTP_LAST_SENT_KEY] ?? 0);
        if (time() - $lastSent < 60) {
            return ['status' => 'error', 'message' => 'Please wait one minute before requesting another code.'];
        }

        // Once a resend starts, the previous code must not survive a delivery failure.
        unset($_SESSION[self::OTP_SESSION_KEY]);
        $licenseEmail = $this->licenseEmail();
        $otp = (string)random_int(100000, 999999);
        $student = $preview['student'];
        $delivery = EmailService::sendTemplateResult($this->institutionId, $licenseEmail, 'student_permanent_delete_otp', [
            'otp' => $otp,
            'student_name' => (string)$student['name'],
            'roll_no' => (string)$student['roll_no'],
            'expires_in' => '5 minutes',
        ], 'AUTH_SEC', 'high');

        $_SESSION[self::OTP_LAST_SENT_KEY] = time();
        if (empty($delivery['accepted'])) {
            logAdminAction($this->conn, $this->institutionId, $actorEmail, 'STUDENT_PERMANENT_DELETE_OTP_FAILED', "OTP delivery failed for student ID {$studentId}.");
            return ['status' => 'error', 'message' => 'Unable to deliver the verification code to the registered license email.'];
        }

        $_SESSION[self::OTP_SESSION_KEY] = [
            'institution_id' => $this->institutionId,
            'actor_user_id' => $actorUserId,
            'student_id' => $studentId,
            'hash' => password_hash($otp, PASSWORD_DEFAULT),
            'expires' => time() + 300,
            'attempts' => 0,
        ];
        logAdminAction($this->conn, $this->institutionId, $actorEmail, 'STUDENT_PERMANENT_DELETE_OTP_SENT', "OTP sent for student ID {$studentId}.");

        return ['status' => 'success', 'message' => 'Verification code sent to ' . $this->maskEmail($licenseEmail) . '.'];
    }

    public function execute(
        int $studentId,
        int $actorUserId,
        string $actorEmail,
        string $password,
        string $otp,
        string $typedRoll,
        string $reason
    ): array {
        $state = $_SESSION[self::OTP_SESSION_KEY] ?? null;
        if (!$this->validOtpState($state, $studentId, $actorUserId)) {
            unset($_SESSION[self::OTP_SESSION_KEY]);
            return ['status' => 'error', 'message' => 'A fresh verification code is required.'];
        }
        if ((int)$state['attempts'] >= 3) {
            unset($_SESSION[self::OTP_SESSION_KEY]);
            return ['status' => 'error', 'message' => 'Too many invalid verification attempts. Request a new code.'];
        }
        if (!preg_match('/^\d{6}$/', trim($otp)) || !password_verify(trim($otp), (string)$state['hash'])) {
            $_SESSION[self::OTP_SESSION_KEY]['attempts'] = (int)$state['attempts'] + 1;
            return ['status' => 'error', 'message' => 'Invalid verification code.'];
        }
        if (!$this->verifyActorPassword($actorUserId, $password)) {
            $_SESSION[self::OTP_SESSION_KEY]['attempts'] = (int)$state['attempts'] + 1;
            return ['status' => 'error', 'message' => 'Your account password is incorrect.'];
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a deletion reason between 10 and 500 characters.'];
        }

        $student = $this->student($studentId);
        if (!$student || !hash_equals(strtoupper(trim((string)$student['roll_no'])), strtoupper(trim($typedRoll)))) {
            return ['status' => 'error', 'message' => 'Type the exact roll number to confirm deletion.'];
        }

        $this->conn->begin_transaction();
        $snapshotPath = '';
        try {
            $locked = $this->student($studentId, true);
            if (!$locked) {
                throw new DomainException('Student no longer exists in this institution.');
            }

            $accountingSources = $this->accountingSourcesForStudent($studentId);
            $snapshotPath = $this->writeEncryptedSnapshot($locked, $actorUserId, $reason, $accountingSources);
            $archiveReference = substr(hash('sha256', basename($snapshotPath)), 0, 16);
            foreach ($accountingSources as $sourceModule => $sourceIds) {
                $this->pseudonymizeAccountingSources($sourceModule, $sourceIds, $archiveReference);
            }
            $formVoucherIds = $accountingSources['admission_form_voucher'];
            $this->deleteRowsByIds('admission_form_voucher_reissues', 'voucher_id', $formVoucherIds);
            $refundIds = $accountingSources['admission_refund'];
            $this->deleteRowsByIds('student_admission_refund_allocations', 'refund_id', $refundIds);

            $tables = array_keys($this->dependencyCounts($studentId));
            foreach (self::ANONYMIZE_TABLES as $table) {
                if (in_array($table, $tables, true)) {
                    $this->anonymizeStudentRows($table, $studentId);
                }
            }
            foreach (array_unique(array_merge(self::DELETE_FIRST, $tables)) as $table) {
                if ($table === 'students' || in_array($table, self::ANONYMIZE_TABLES, true)) continue;
                $this->deleteStudentRows($table, $studentId);
            }

            $delete = $this->conn->prepare('DELETE FROM students WHERE id = ? AND institution_id = ?');
            $delete->bind_param('ii', $studentId, $this->institutionId);
            $delete->execute();
            if ($delete->affected_rows !== 1) throw new RuntimeException('Student record was not deleted.');
            $delete->close();

            $this->deleteLinkedAccountIfUnreferenced((string)($locked['username'] ?? ''));
            $deletedRoll = (string)($locked['roll_no'] ?? '');
            $maskedRoll = strlen($deletedRoll) <= 4
                ? str_repeat('*', strlen($deletedRoll))
                : substr($deletedRoll, 0, 2) . '***' . substr($deletedRoll, -2);
            $auditDetails = json_encode([
                'deleted_student_id' => $studentId,
                'deleted_roll_masked' => $maskedRoll,
                'reason' => $reason,
                'encrypted_snapshot_reference' => $archiveReference,
                'accounting_evidence_retained' => true,
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'STUDENT_PERMANENTLY_DELETED', $auditDetails)) {
                throw new RuntimeException('Canonical deletion audit could not be recorded.');
            }

            $this->conn->commit();
            unset($_SESSION[self::OTP_SESSION_KEY]);
            $this->deletePhotoIfUnreferenced((string)($locked['student_image'] ?? ''));
            return ['status' => 'success', 'message' => "Student {$locked['roll_no']} was permanently removed. An encrypted recovery snapshot was created."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($snapshotPath !== '' && is_file($snapshotPath)) @unlink($snapshotPath);
            error_log('Permanent student deletion failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to permanently remove this student. Nothing was deleted.'];
        }
    }

    private function student(int $studentId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM students WHERE id = ? AND institution_id = ?' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('ii', $studentId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    private function studentTables(): array
    {
        $stmt = $this->conn->prepare("SELECT c.TABLE_NAME FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME WHERE c.TABLE_SCHEMA = DATABASE() AND c.COLUMN_NAME = 'student_id' AND t.TABLE_TYPE = 'BASE TABLE' AND c.TABLE_NAME NOT LIKE '\\\\_backup%' ORDER BY c.TABLE_NAME");
        $stmt->execute();
        $tables = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'TABLE_NAME');
        $stmt->close();
        return array_values(array_filter($tables, static fn($table): bool => (bool)preg_match('/^[a-z0-9_]+$/', (string)$table)));
    }

    private function dependencyCounts(int $studentId): array
    {
        $counts = [];
        foreach ($this->studentTables() as $table) {
            $scoped = $this->tableHasColumn($table, 'institution_id');
            $sql = "SELECT COUNT(*) count FROM `{$table}` WHERE student_id = ?" . ($scoped ? ' AND institution_id = ?' : '');
            $stmt = $this->conn->prepare($sql);
            if ($scoped) $stmt->bind_param('ii', $studentId, $this->institutionId);
            else $stmt->bind_param('i', $studentId);
            $stmt->execute();
            $counts[$table] = (int)($stmt->get_result()->fetch_assoc()['count'] ?? 0);
            $stmt->close();
        }
        return $counts;
    }

    private function relatedIds(string $table, int $studentId): array
    {
        if (!in_array($table, ['fee_payments', 'admission_form_vouchers', 'student_admission_refunds', 'emergency_receipts'], true) || !$this->tableHasColumn($table, 'student_id')) return [];
        $stmt = $this->conn->prepare("SELECT id FROM `{$table}` WHERE institution_id = ? AND student_id = ?");
        $stmt->bind_param('ii', $this->institutionId, $studentId);
        $stmt->execute();
        $ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
        $stmt->close();
        return $ids;
    }

    private function accountingSourcesForStudent(int $studentId): array
    {
        return [
            'fee_payment' => $this->relatedIds('fee_payments', $studentId),
            'admission_form_voucher' => $this->relatedIds('admission_form_vouchers', $studentId),
            'admission_refund' => $this->relatedIds('student_admission_refunds', $studentId),
            'emergency_receipt' => $this->relatedIds('emergency_receipts', $studentId),
        ];
    }

    private function pseudonymizeAccountingSources(string $module, array $sourceIds, string $archiveReference): void
    {
        foreach ($sourceIds as $sourceId) {
            $find = $this->conn->prepare('SELECT id FROM accounting_vouchers WHERE institution_id = ? AND source_module = ? AND source_id = ? FOR UPDATE');
            $find->bind_param('isi', $this->institutionId, $module, $sourceId);
            $find->execute();
            $voucherIds = array_map('intval', array_column($find->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
            $find->close();
            foreach ($voucherIds as $voucherId) {
                $voucherDescription = "Financial evidence retained after identity deletion [archive {$archiveReference}]";
                $voucher = $this->conn->prepare('UPDATE accounting_vouchers SET description = ? WHERE institution_id = ? AND id = ?');
                $voucher->bind_param('sii', $voucherDescription, $this->institutionId, $voucherId);
                if (!$voucher->execute() || $voucher->affected_rows !== 1) {
                    throw new RuntimeException('Unable to pseudonymize retained accounting evidence.');
                }
                $voucher->close();

                $entryDescription = "Retained {$module} accounting entry [archive {$archiveReference}]";
                $entries = $this->conn->prepare('UPDATE accounting_ledger_entries SET description = ? WHERE institution_id = ? AND voucher_id = ?');
                $entries->bind_param('sii', $entryDescription, $this->institutionId, $voucherId);
                if (!$entries->execute()) {
                    throw new RuntimeException('Unable to pseudonymize retained accounting entries.');
                }
                $entries->close();
            }
        }
    }

    private function deleteRowsByIds(string $table, string $column, array $ids): void
    {
        if (!preg_match('/^[a-z0-9_]+$/', $table) || !preg_match('/^[a-z0-9_]+$/', $column)) return;
        foreach ($ids as $id) {
            $stmt = $this->conn->prepare("DELETE FROM `{$table}` WHERE institution_id = ? AND `{$column}` = ?");
            $stmt->bind_param('ii', $this->institutionId, $id);
            $stmt->execute();
            $stmt->close();
        }
    }

    private function tableHasColumn(string $table, string $column): bool
    {
        $stmt = $this->conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    }

    private function deleteStudentRows(string $table, int $studentId): void
    {
        if (!preg_match('/^[a-z0-9_]+$/', $table) || !$this->tableHasColumn($table, 'student_id')) return;
        $scoped = $this->tableHasColumn($table, 'institution_id');
        $stmt = $this->conn->prepare("DELETE FROM `{$table}` WHERE student_id = ?" . ($scoped ? ' AND institution_id = ?' : ''));
        if ($scoped) $stmt->bind_param('ii', $studentId, $this->institutionId);
        else $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $stmt->close();
    }

    private function anonymizeStudentRows(string $table, int $studentId): void
    {
        if (!in_array($table, self::ANONYMIZE_TABLES, true) || !$this->tableHasColumn($table, 'student_id')) return;
        $scoped = $this->tableHasColumn($table, 'institution_id');
        $stmt = $this->conn->prepare("UPDATE `{$table}` SET student_id = NULL WHERE student_id = ?" . ($scoped ? ' AND institution_id = ?' : ''));
        if ($scoped) $stmt->bind_param('ii', $studentId, $this->institutionId);
        else $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $stmt->close();
    }

    private function deleteLinkedAccountIfUnreferenced(string $username): void
    {
        $username = trim($username);
        if ($username === '') return;
        $check = $this->conn->prepare('SELECT COUNT(*) count FROM students WHERE institution_id = ? AND username = ?');
        $check->bind_param('is', $this->institutionId, $username);
        $check->execute();
        $references = (int)($check->get_result()->fetch_assoc()['count'] ?? 0);
        $check->close();
        if ($references > 0) return;
        $delete = $this->conn->prepare("DELETE FROM users WHERE institution_id = ? AND username = ? AND role = 'student'");
        $delete->bind_param('is', $this->institutionId, $username);
        $delete->execute();
        $delete->close();
    }

    private function verifyActorPassword(int $actorUserId, string $password): bool
    {
        $stmt = $this->conn->prepare('SELECT password FROM users WHERE id = ? AND institution_id = ? LIMIT 1');
        $stmt->bind_param('ii', $actorUserId, $this->institutionId);
        $stmt->execute();
        $hash = (string)($stmt->get_result()->fetch_assoc()['password'] ?? '');
        $stmt->close();
        return $hash !== '' && password_verify($password, $hash);
    }

    private function validOtpState(mixed $state, int $studentId, int $actorUserId): bool
    {
        return is_array($state)
            && (int)($state['institution_id'] ?? 0) === $this->institutionId
            && (int)($state['actor_user_id'] ?? 0) === $actorUserId
            && (int)($state['student_id'] ?? 0) === $studentId
            && (int)($state['expires'] ?? 0) > time()
            && !empty($state['hash']);
    }

    private function licenseEmail(): string
    {
        try {
            $data = LicenseHelper::getLicenseData();
            $email = strtolower(trim((string)($data['email'] ?? $data['envato_username'] ?? '')));
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
        } catch (Throwable) {
            return '';
        }
    }

    private function writeEncryptedSnapshot(array $student, int $actorUserId, string $reason, array $accountingSources): string
    {
        $snapshot = [
            'created_at' => date(DATE_ATOM),
            'institution_id' => $this->institutionId,
            'actor_user_id' => $actorUserId,
            'reason' => $reason,
            'tables' => [],
        ];
        $studentId = (int)$student['id'];
        foreach (array_unique(array_merge(['students', 'users'], $this->studentTables())) as $table) {
            if ($table === 'students') {
                $stmt = $this->conn->prepare('SELECT * FROM students WHERE id = ? AND institution_id = ?');
                $stmt->bind_param('ii', $studentId, $this->institutionId);
            } elseif ($table === 'users') {
                $stmt = $this->conn->prepare('SELECT * FROM users WHERE username = ? AND institution_id = ?');
                $username = (string)($student['username'] ?? '');
                $stmt->bind_param('si', $username, $this->institutionId);
            } else {
                $scoped = $this->tableHasColumn($table, 'institution_id');
                $stmt = $this->conn->prepare("SELECT * FROM `{$table}` WHERE student_id = ?" . ($scoped ? ' AND institution_id = ?' : ''));
                if ($scoped) $stmt->bind_param('ii', $studentId, $this->institutionId);
                else $stmt->bind_param('i', $studentId);
            }
            $stmt->execute();
            $snapshot['tables'][$table] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        $snapshot['tables']['accounting_vouchers'] = [];
        $snapshot['tables']['accounting_ledger_entries'] = [];
        $snapshot['tables']['student_admission_refund_allocations'] = [];
        foreach ($accountingSources['admission_refund'] ?? [] as $refundId) {
            $stmt = $this->conn->prepare('SELECT * FROM student_admission_refund_allocations WHERE institution_id = ? AND refund_id = ? ORDER BY id');
            $stmt->bind_param('ii', $this->institutionId, $refundId);
            $stmt->execute();
            array_push($snapshot['tables']['student_admission_refund_allocations'], ...$stmt->get_result()->fetch_all(MYSQLI_ASSOC));
            $stmt->close();
        }
        foreach ($accountingSources as $sourceModule => $sourceIds) {
            foreach ($sourceIds as $sourceId) {
                $stmt = $this->conn->prepare('SELECT * FROM accounting_vouchers WHERE institution_id = ? AND source_module = ? AND source_id = ?');
                $stmt->bind_param('isi', $this->institutionId, $sourceModule, $sourceId);
                $stmt->execute();
                $vouchers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
                foreach ($vouchers as $voucher) {
                    $snapshot['tables']['accounting_vouchers'][] = $voucher;
                    $voucherId = (int)$voucher['id'];
                    $entryStmt = $this->conn->prepare('SELECT * FROM accounting_ledger_entries WHERE institution_id = ? AND voucher_id = ? ORDER BY id');
                    $entryStmt->bind_param('ii', $this->institutionId, $voucherId);
                    $entryStmt->execute();
                    array_push($snapshot['tables']['accounting_ledger_entries'], ...$entryStmt->get_result()->fetch_all(MYSQLI_ASSOC));
                    $entryStmt->close();
                }
            }
        }

        $json = json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $encrypted = SecurityHelper::encrypt($json);
        $directory = dirname(__DIR__) . '/storage/student_deletion_archives';
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create the protected recovery archive directory.');
        }
        $path = $directory . '/' . sprintf('student_%d_%s_%s.sec', $studentId, date('Ymd_His'), bin2hex(random_bytes(4)));
        if (file_put_contents($path, $encrypted, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write the encrypted recovery snapshot.');
        }
        return $path;
    }

    private function deletePhotoIfUnreferenced(string $filename): void
    {
        $basename = basename(trim($filename));
        if (!preg_match('/^student_\d{8}_\d{6}_[a-f0-9]{12}\.[a-z0-9]+$/i', $basename)) return;
        $stmt = $this->conn->prepare('SELECT COUNT(*) count FROM students WHERE institution_id = ? AND student_image = ?');
        $stmt->bind_param('is', $this->institutionId, $basename);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['count'] ?? 0);
        $stmt->close();
        if ($count === 0) {
            $path = dirname(__DIR__) . '/uploads/student_images/' . $basename;
            if (is_file($path)) @unlink($path);
        }
    }

    private function publicStudent(array $student): array
    {
        return [
            'id' => (int)$student['id'],
            'name' => (string)$student['name'],
            'roll_no' => (string)$student['roll_no'],
            'status' => (string)($student['status'] ?? ''),
        ];
    }

    private function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) return '';
        [$local, $domain] = explode('@', $email, 2);
        return substr($local, 0, min(2, strlen($local))) . str_repeat('*', max(3, strlen($local) - 2)) . '@' . $domain;
    }
}
