<?php

require_once __DIR__ . '/audit_helpers.php';

class SbteRegistrationService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    private function optionalText(mixed $value, string $label): ?string {
        $value = trim((string)$value);
        if ($value === '') return null;
        if (mb_strlen($value) > 100) {
            throw new DomainException("{$label} cannot exceed 100 characters.");
        }
        return $value;
    }

    private function optionalDate(mixed $value, string $label): ?string {
        $value = trim((string)$value);
        if ($value === '') return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
            throw new DomainException("{$label} must be a valid date.");
        }
        return $value;
    }

    public function get(int $studentId, int $sessionId): array {
        if ($studentId <= 0 || $sessionId <= 0) {
            return ['status' => 'error', 'message' => 'Select a valid student and academic session.'];
        }

        $stmt = $this->conn->prepare("SELECT s.id, s.name, s.father_name, s.cnic,
                   COALESCE(NULLIF(sa.roll_number, ''), s.roll_no) AS roll_no,
                   COALESCE(NULLIF(sa.class_name, ''), s.class_name) AS class_name,
                   COALESCE(NULLIF(sa.section, ''), s.section) AS section,
                   COALESCE(NULLIF(sa.shift, ''), s.shift) AS shift,
                   t.name AS technology_name, sess.session_name,
                   r.registration_form_number, r.form_issue_date, r.total_fees,
                   r.received_date, r.challan_number, r.sbte_forward_date, r.updated_at
            FROM students s
            JOIN academic_sessions sess ON sess.id = ? AND sess.institution_id = s.institution_id
            LEFT JOIN student_admissions sa ON sa.student_id = s.id
                AND sa.institution_id = s.institution_id AND sa.academic_session_id = sess.id
            LEFT JOIN technologies t ON t.id = COALESCE(sa.technology_id, s.technology_id)
                AND EXISTS (SELECT 1 FROM departments d WHERE d.id = t.dept_id AND d.institution_id = s.institution_id)
            LEFT JOIN student_sbte_registrations r ON r.student_id = s.id
                AND r.institution_id = s.institution_id AND r.academic_session_id = sess.id
            WHERE s.id = ? AND s.institution_id = ?
              AND (s.session_id = sess.id OR sa.id IS NOT NULL)
            ORDER BY sa.id DESC
            LIMIT 1");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to load the SBTE registration record.'];
        }
        $stmt->bind_param('iii', $sessionId, $studentId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return ['status' => 'error', 'message' => 'Student was not found in this academic session.'];
        }

        $registration = [];
        foreach (['registration_form_number', 'form_issue_date', 'total_fees', 'received_date', 'challan_number', 'sbte_forward_date', 'updated_at'] as $field) {
            $registration[$field] = $row[$field] ?? null;
            unset($row[$field]);
        }
        return ['status' => 'success', 'student' => $row, 'registration' => $registration];
    }

    public function save(int $studentId, int $sessionId, array $data, int $userId, string $userEmail): array {
        $current = $this->get($studentId, $sessionId);
        if (($current['status'] ?? '') !== 'success') return $current;

        try {
            $registrationNumber = $this->optionalText($data['registration_form_number'] ?? null, 'Registration form number');
            $formIssueDate = $this->optionalDate($data['form_issue_date'] ?? null, 'Form issue date');
            $receivedDate = $this->optionalDate($data['received_date'] ?? null, 'Received date');
            $challanNumber = $this->optionalText($data['challan_number'] ?? null, 'Challan number');
            $forwardDate = $this->optionalDate($data['sbte_forward_date'] ?? null, 'SBTE forward date');
            $feesInput = trim((string)($data['total_fees'] ?? ''));
            if ($feesInput !== '' && (!is_numeric($feesInput) || (float)$feesInput < 0 || (float)$feesInput > 10000000)) {
                throw new DomainException('Total fees must be between 0 and 10,000,000.');
            }
            $totalFees = $feesInput === '' ? null : number_format((float)$feesInput, 2, '.', '');
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }

        $stmt = $this->conn->prepare("INSERT INTO student_sbte_registrations
            (institution_id, student_id, academic_session_id, registration_form_number, form_issue_date,
             total_fees, received_date, challan_number, sbte_forward_date, created_by, updated_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE registration_form_number = VALUES(registration_form_number),
                form_issue_date = VALUES(form_issue_date), total_fees = VALUES(total_fees),
                received_date = VALUES(received_date), challan_number = VALUES(challan_number),
                sbte_forward_date = VALUES(sbte_forward_date), updated_by = VALUES(updated_by)");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to save the SBTE registration record.'];
        }
        $stmt->bind_param(
            'iiissssssii',
            $this->institutionId,
            $studentId,
            $sessionId,
            $registrationNumber,
            $formIssueDate,
            $totalFees,
            $receivedDate,
            $challanNumber,
            $forwardDate,
            $userId,
            $userId
        );
        if (!$stmt->execute()) {
            $stmt->close();
            return ['status' => 'error', 'message' => 'Unable to save the SBTE registration record.'];
        }
        $stmt->close();

        $filled = count(array_filter([$registrationNumber, $formIssueDate, $totalFees, $receivedDate, $challanNumber, $forwardDate], static fn($value) => $value !== null));
        logAdminAction($this->conn, $this->institutionId, $userEmail, 'SBTE_REGISTRATION_UPDATE', "Updated SBTE registration for student ID {$studentId}, session ID {$sessionId} ({$filled}/6 fields recorded).");

        $saved = $this->get($studentId, $sessionId);
        $saved['message'] = 'SBTE registration saved.';
        return $saved;
    }
}
