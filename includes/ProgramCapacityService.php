<?php
/**
 * ScholarAIMS - Program Seat Capacity & Quota Enforcement Service
 *
 * Central domain service for seat capacity calculation, pessimistic concurrency locking,
 * cross-tenant boundary validation, and audited administrative overrides.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution if constants aren't defined
}

require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/app_context.php';

class ProgramCapacityService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
    }

    /**
     * Retrieve program capacity and real-time occupancy.
     *
     * @param int $technologyId Target program ID.
     * @param int|null $sessionId Target academic session ID (defaults to active session).
     * @param int|null $excludeSubmissionId Submission ID to exclude from reserved applications to avoid double-counting.
     * @param bool $forUpdate If true, applies SELECT ... FOR UPDATE on the technology row.
     * @return array Standardized capacity and occupancy details.
     * @throws DomainException If program or session is invalid or belongs to another institution.
     */
    public function getProgramCapacity(
        int $technologyId,
        ?int $sessionId = null,
        ?int $excludeSubmissionId = null,
        bool $forUpdate = false,
        ?int $excludeStudentId = null
    ): array {
        if ($technologyId <= 0) {
            throw new DomainException('Invalid program specified.');
        }

        // 1. Lock / Fetch Program row strictly scoped to institution
        $lockSql = "SELECT t.id, t.name, t.seat_capacity, d.id AS dept_id, d.name AS dept_name
                    FROM technologies t
                    JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL
                    WHERE t.id = ? AND d.institution_id = ?";
        if ($forUpdate) {
            $lockSql .= " FOR UPDATE";
        }

        $stmt = $this->conn->prepare($lockSql);
        if (!$stmt) {
            throw new RuntimeException("Database error preparing program query: " . $this->conn->error);
        }
        $stmt->bind_param("ii", $technologyId, $this->institutionId);
        if (!$stmt->execute()) {
            $err = $stmt->error ?: $this->conn->error;
            $stmt->close();
            throw new DomainException("Program lock verification error: " . $err);
        }
        $res = $stmt->get_result();
        $techRow = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$techRow) {
            throw new DomainException('Program not found or does not belong to this institution.');
        }

        // 2. Resolve & Validate Academic Session (fail-closed for cross-tenant session)
        $targetSessionId = $sessionId ?: ($this->activeSessionId ?? 0);
        $sessionName = 'Active Session';

        if ($targetSessionId > 0) {
            $sessStmt = $this->conn->prepare("SELECT id, name FROM academic_sessions WHERE id = ? AND institution_id = ?");
            if ($sessStmt) {
                $sessStmt->bind_param("ii", $targetSessionId, $this->institutionId);
                $sessStmt->execute();
                $sessRow = $sessStmt->get_result()->fetch_assoc();
                $sessStmt->close();
                if (!$sessRow) {
                    throw new DomainException('Academic session not found or does not belong to this institution.');
                }
                $sessionName = $sessRow['name'];
            }
        } else {
            // Resolve active session for institution
            $activeStmt = $this->conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? AND is_active = 1 LIMIT 1");
            if ($activeStmt) {
                $activeStmt->bind_param("i", $this->institutionId);
                $activeStmt->execute();
                $activeRow = $activeStmt->get_result()->fetch_assoc();
                $activeStmt->close();
                if ($activeRow) {
                    $targetSessionId = (int)$activeRow['id'];
                    $sessionName = $activeRow['name'];
                }
            }
        }

        // 3. Count confirmed seats and unexpired provisional reservations separately.
        $excludeStudentId = max(0, (int)($excludeStudentId ?? 0));
        $enrStmt = $this->conn->prepare("
            SELECT
                COUNT(DISTINCT CASE WHEN sa.status IN ('active', 'frozen') THEN sa.student_id END) AS confirmed_cnt,
                COUNT(DISTINCT CASE
                    WHEN sa.status = 'pending_confirmation'
                      OR (sa.status = 'pending_payment'
                          AND sa.seat_reserved_until IS NOT NULL
                          AND sa.seat_reserved_until > CURRENT_TIMESTAMP)
                    THEN sa.student_id
                END) AS provisional_cnt
            FROM student_admissions sa
            WHERE sa.technology_id = ?
              AND sa.institution_id = ?
              AND (? <= 0 OR sa.academic_session_id = ?)
              AND (? <= 0 OR sa.student_id <> ?)
        ");
        if (!$enrStmt) {
            throw new RuntimeException("Failed to prepare student count: " . $this->conn->error);
        }
        $enrStmt->bind_param("iiiiii", $technologyId, $this->institutionId, $targetSessionId, $targetSessionId, $excludeStudentId, $excludeStudentId);
        $enrStmt->execute();
        $admissionCounts = $enrStmt->get_result()->fetch_assoc() ?: [];
        $enrolledCount = (int)($admissionCounts['confirmed_cnt'] ?? 0);
        $provisionalCount = (int)($admissionCounts['provisional_cnt'] ?? 0);
        $enrStmt->close();

        // 4. Count Reserved approved, unarchived applications without student_id
        $excludeId = max(0, (int)($excludeSubmissionId ?? 0));
        $resStmt = $this->conn->prepare("
            SELECT COUNT(r.id) AS cnt
            FROM reg_submissions r
            JOIN academic_sessions sess ON r.session_id = sess.id
            WHERE r.technology_id = ?
              AND sess.institution_id = ?
              AND r.status = 'approved'
              AND r.student_id IS NULL
              AND r.archived_at IS NULL
              AND (? <= 0 OR r.session_id = ?)
              AND (? <= 0 OR r.id <> ?)
        ");
        if (!$resStmt) {
            throw new RuntimeException("Failed to prepare application reservation count: " . $this->conn->error);
        }
        $resStmt->bind_param("iiiiii", $technologyId, $this->institutionId, $targetSessionId, $targetSessionId, $excludeId, $excludeId);
        $resStmt->execute();
        $publicReservationCount = (int)($resStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $resStmt->close();

        $capacity = (int)($techRow['seat_capacity'] ?? 0);
        $reservedCount = $provisionalCount + $publicReservationCount;
        $occupancy = $enrolledCount + $reservedCount;
        $isUnlimited = ($capacity === 0);
        $availableSeats = $isUnlimited ? null : max(0, $capacity - $occupancy);
        $isFull = (!$isUnlimited && $occupancy >= $capacity);
        $occupancyPct = (!$isUnlimited && $capacity > 0) ? round(($occupancy / $capacity) * 100, 1) : 0.0;
        $isNearFull = (!$isUnlimited && !$isFull && ($occupancyPct >= 80.0 || $availableSeats <= 5));
        $canRegister = ($isUnlimited || $occupancy < $capacity);

        return [
            'success'          => true,
            'technology_id'    => (int)$techRow['id'],
            'technology_name'  => $techRow['name'],
            'department_id'    => (int)$techRow['dept_id'],
            'department_name'  => $techRow['dept_name'],
            'session_id'       => $targetSessionId,
            'session_name'     => $sessionName,
            'seat_capacity'    => $capacity,
            'enrolled_count'   => $enrolledCount,
            'reserved_count'   => $reservedCount,
            'provisional_count'=> $provisionalCount,
            'public_reservation_count' => $publicReservationCount,
            'occupancy'        => $occupancy,
            'available_seats'  => $availableSeats,
            'is_unlimited'     => $isUnlimited,
            'is_full'          => $isFull,
            'is_near_full'     => $isNearFull,
            'occupancy_pct'    => $occupancyPct,
            'can_register'     => $canRegister
        ];
    }

    /**
     * Evaluate if an operator is an explicitly authorized administrator for quota overrides.
     * Reuses RBAC standard; normal admission staff cannot override.
     */
    public function canUserOverride(?string $userEmail = null): bool {
        // 1. Active Session context
        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['role'])) {
            if ((int)($_SESSION['institution_id'] ?? 0) !== $this->institutionId) {
                return false;
            }
            $role = strtolower(trim((string)$_SESSION['role']));
            if (hasInstitutionWideAcademicScopeForRole($role)) {
                return true;
            }
            $perms = $_SESSION['permissions'] ?? [];
            if (is_array($perms)) {
                if (in_array('all', $perms, true) || in_array('override_seat_capacity', $perms, true)) {
                    return true;
                }
            }
            if (function_exists('checkPermission')) {
                if (checkPermission('override_seat_capacity') || checkPermission('all')) {
                    return true;
                }
            }
            return false;
        }

        // 2. Tenant-scoped user email database resolution for non-session service callers
        if (!empty($userEmail)) {
            $stmt = $this->conn->prepare("SELECT role, permissions FROM users WHERE email = ? AND institution_id = ? AND blocked = 0 LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("si", $userEmail, $this->institutionId);
                $stmt->execute();
                $u = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($u) {
                    $role = strtolower(trim((string)$u['role']));
                    if (hasInstitutionWideAcademicScopeForRole($role)) {
                        return true;
                    }
                    $perms = array_map('trim', explode(',', (string)($u['permissions'] ?? '')));
                    if (in_array('all', $perms, true) || in_array('override_seat_capacity', $perms, true)) {
                        return true;
                    }
                    return false;
                }
            }

        }

        return false;
    }

    /**
     * Atomically assert seat capacity and lock the program row for registration/enrollment.
     *
     * @param int $technologyId Target program ID.
     * @param int|null $sessionId Target academic session ID.
     * @param int|null $excludeSubmissionId Application ID to exclude to avoid double-counting.
     * @param bool $overrideQuota Whether an override was requested.
     * @param string|null $overrideReason Reason text provided for override.
     * @param string $userEmail Operator email address.
     * @return array Capacity info on success.
     * @throws DomainException If capacity reached and no valid authorized override provided.
     */
    public function assertAndLockSeat(
        int $technologyId,
        ?int $sessionId = null,
        ?int $excludeSubmissionId = null,
        bool $overrideQuota = false,
        ?string $overrideReason = null,
        string $userEmail = '',
        ?int $excludeStudentId = null
    ): array {
        // Enforce concurrency locking with FOR UPDATE
        $info = $this->getProgramCapacity($technologyId, $sessionId, $excludeSubmissionId, true, $excludeStudentId);

        $sessionCheck = $this->conn->prepare('SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? AND is_active = 1 FOR UPDATE');
        if (!$sessionCheck) throw new RuntimeException('Unable to validate the active academic session.');
        $resolvedSessionId = (int)$info['session_id'];
        $sessionCheck->bind_param('ii', $resolvedSessionId, $this->institutionId);
        $sessionCheck->execute();
        $sessionActive = (bool)$sessionCheck->get_result()->fetch_assoc();
        $sessionCheck->close();
        if (!$sessionActive) throw new DomainException('The target academic session is inactive or unavailable.');

        // Check if the submission being processed is already an approved, unenrolled application
        $isPreApproved = false;
        if ($excludeSubmissionId !== null && $excludeSubmissionId > 0) {
            $checkSub = $this->conn->prepare("
                SELECT r.id, r.status, r.student_id, r.technology_id, r.session_id
                FROM reg_submissions r
                JOIN academic_sessions sess ON r.session_id = sess.id
                WHERE r.id = ? AND sess.institution_id = ?
            ");
            if ($checkSub) {
                $checkSub->bind_param("ii", $excludeSubmissionId, $this->institutionId);
                $checkSub->execute();
                $subRow = $checkSub->get_result()->fetch_assoc();
                $checkSub->close();
                if (
                    $subRow
                    && $subRow['status'] === 'approved'
                    && empty($subRow['student_id'])
                    && (int)$subRow['technology_id'] === $technologyId
                    && (int)$subRow['session_id'] === (int)$info['session_id']
                ) {
                    $isPreApproved = true;
                }
            }
        }

        // 1. Unlimited capacity allows all
        if ($info['is_unlimited']) {
            return array_merge($info, ['overridden' => false]);
        }

        // 2. Pre-approved application conversion does not add a new occupant;
        // it claims its existing reservation. It only checks if enrolled students alone have filled capacity.
        if ($isPreApproved) {
            if ($info['enrolled_count'] < $info['seat_capacity']) {
                return array_merge($info, ['overridden' => false]);
            }
        } else {
            // 3. New registration or new approval: check total occupancy (enrolled + reserved)
            if ($info['occupancy'] < $info['seat_capacity']) {
                return array_merge($info, ['overridden' => false]);
            }
        }

        // Capacity reached or exceeded
        $techName = $info['technology_name'];
        $cap      = $info['seat_capacity'];
        $occ      = $info['occupancy'];
        $enr      = $info['enrolled_count'];
        $res      = $info['reserved_count'];
        $sessName = $info['session_name'];
        $sessId   = $info['session_id'];

        if (!$overrideQuota) {
            throw new DomainException("Program '{$techName}' has reached its seat capacity ({$cap} seats). Current occupancy: {$occ} (Enrolled: {$enr}, Reserved: {$res}).");
        }

        // Validate administrator override authority (never trust override_quota alone)
        if (!$this->canUserOverride($userEmail)) {
            throw new DomainException("Access Denied: You do not have administrative authority to override program seat capacity.");
        }

        $reason = trim((string)$overrideReason);
        if ($reason === '') {
            throw new DomainException("An override reason is required to admit students beyond seat capacity.");
        }

        // Record required audit log entry containing institution, program, session, capacity, occupancy, operator, and reason
        $auditDetails = "Program seat capacity override authorized for '{$techName}' (ID: {$technologyId}) in session '{$sessName}' (ID: {$sessId}). Seat Capacity: {$cap}, Current Occupancy: {$occ} (Enrolled: {$enr}, Reserved: {$res}), Operator: {$userEmail}, Reason: {$reason}";
        logAdminAction($this->conn, $this->institutionId, $userEmail, 'PROGRAM_CAPACITY_OVERRIDE', $auditDetails);

        return array_merge($info, [
            'overridden'      => true,
            'override_reason' => $reason
        ]);
    }

    /**
     * Program Seat Capacity & Real-Time Admissions Quota Allocation for all programs.
     * Replaces duplicated SQL across modules.
     */
    public function getProgramSeatQuotas(?int $sessionId = null): array {
        $targetSessionId = $sessionId ?: ($this->activeSessionId ?? 0);

        $sql = "SELECT
            t.id as technology_id,
            t.name as technology_name,
            t.seat_capacity,
            d.id as department_id,
            d.name as department_name,
            (
                SELECT COUNT(DISTINCT sa.student_id)
                FROM student_admissions sa
                WHERE sa.technology_id = t.id
                  AND sa.institution_id = d.institution_id
                  AND sa.status IN ('active', 'frozen')
                  AND (? <= 0 OR sa.academic_session_id = ?)
            ) as enrolled_count,
            (
                SELECT COUNT(DISTINCT sa.student_id)
                FROM student_admissions sa
                WHERE sa.technology_id = t.id
                  AND sa.institution_id = d.institution_id
                  AND (
                      sa.status = 'pending_confirmation'
                      OR (sa.status = 'pending_payment' AND sa.seat_reserved_until > CURRENT_TIMESTAMP)
                  )
                  AND (? <= 0 OR sa.academic_session_id = ?)
            ) as provisional_count,
            (
                SELECT COUNT(r.id)
                FROM reg_submissions r
                JOIN academic_sessions sess ON r.session_id = sess.id
                WHERE r.technology_id = t.id
                  AND sess.institution_id = d.institution_id
                  AND r.status = 'approved'
                  AND r.student_id IS NULL
                  AND r.archived_at IS NULL
                  AND (? <= 0 OR r.session_id = ?)
            ) as public_reservation_count
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL
            WHERE d.institution_id = ?
            ORDER BY d.name ASC, t.name ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param("iiiiiii", $targetSessionId, $targetSessionId, $targetSessionId, $targetSessionId, $targetSessionId, $targetSessionId, $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $quotas = [];
        while ($row = $res->fetch_assoc()) {
            $cap = (int)$row['seat_capacity'];
            $enrolled = (int)$row['enrolled_count'];
            $reserved = (int)$row['provisional_count'] + (int)$row['public_reservation_count'];
            $row['reserved_count'] = $reserved;
            $allocated = $enrolled + $reserved;
            $avail = $cap > 0 ? max(0, $cap - $allocated) : null;
            $occPct = $cap > 0 ? round(($allocated / $cap) * 100, 1) : 0.0;
            $isFull = $cap > 0 && $allocated >= $cap;
            $isNearFull = $cap > 0 && !$isFull && ($occPct >= 80.0 || $avail <= 5);

            $row['allocated_seats'] = $allocated;
            $row['available_seats'] = $avail;
            $row['occupancy_pct']   = $occPct;
            $row['is_at_capacity']  = $isFull;
            $row['is_near_capacity'] = $isNearFull;
            $row['is_unlimited']    = ($cap === 0);
            $quotas[] = $row;
        }
        $stmt->close();
        return $quotas;
    }
}
