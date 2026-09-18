<?php
/**
 * Migration: m083_canonical_staff_designation_cleanup
 *
 * Self-contained migration that normalizes messy legacy FoxPro designations and typos
 * in `users` and `staff_designations` across all institutions to clean canonical titles.
 * Preserves hierarchy and rank prefixes without changing account roles or permissions.
 *
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    // 1. Conservative canonical map for obvious typos and spacing/abbreviation variants
    $safeMap = [
        // Spelling & Typo Corrections (strictly preserving rank and hierarchy)
        'assitant librarian'                   => 'Assistant Librarian',
        'assistant librerian'                  => 'Assistant Librarian',
        'librerian'                            => 'Librarian',
        'gardner'                              => 'Gardener',
        'accountent'                           => 'Accountant',
        'data entry oprator'                   => 'Data Entry Operator',
        'assistant director admin & fimance'   => 'Assistant Director Admin & Finance',
        'assistant director admin and fimance' => 'Assistant Director Admin & Finance',
        'assistant controller reg & exa'       => 'Assistant Controller Reg & Exams',

        // Spacing, Hyphenation & Abbreviation Variants (strictly preserving hierarchy prefixes)
        'store keeper'                         => 'Storekeeper',
        'store-keeper'                         => 'Storekeeper',
        'care taker'                           => 'Caretaker',
        'care-taker'                           => 'Caretaker',
        'night watchman'                       => 'Night Watchman',
        'night watch man'                      => 'Night Watchman',
        'assistant i t officer'                => 'Assistant IT Officer',
        'assistant it officer'                 => 'Assistant IT Officer',
        'i t officer'                          => 'IT Officer',
        'associate h o d'                      => 'Associate Head of Department',
        'associate hod'                        => 'Associate Head of Department',
        'co-ordinator'                         => 'Coordinator',
        'asst. accounts officer'               => 'Assistant Accounts Officer',
        'asst accounts officer'                => 'Assistant Accounts Officer',
        'advisor q e c & e t d p'              => 'Advisor QEC & ETDP',
        'secretary to principal/ h r officer'  => 'Secretary to Principal / HR Officer',
        'secretary to principal/hr officer'    => 'Secretary to Principal / HR Officer',
    ];

    $cleanName = function(string $name): string {
        return trim(preg_replace('/\s+/', ' ', $name));
    };

    $normKey = function(string $name) use ($cleanName): string {
        return strtolower($cleanName($name));
    };

    $inferRole = function(string $name): ?string {
        $n = strtolower(trim($name));
        if (preg_match('/\b(head of department|hod|associate h\s*o\s*d)\b/i', $n)) return 'hod';
        if (preg_match('/\b(principal|vice principal)\b/i', $n)) return 'principal';
        if (preg_match('/\b(admin|administrator|director admin)\b/i', $n)) return 'admin';
        if (preg_match('/\b(coordinator|academic coordinator|exam coordinator|vigilance coordinator)\b/i', $n)) return 'coordinator';
        if (preg_match('/\b(accountant|accounts|cashier|auditor|finance)\b/i', $n)) return 'accountant';
        if (preg_match('/\b(data entry operator|operator)\b/i', $n)) return 'operator';
        if (preg_match('/\b(instructor|lecturer|professor|teacher)\b/i', $n)) return 'teacher';
        return 'staff';
    };

    // 2. Fetch all institutions (fail closed if query fails)
    $instRes = $conn->query("SELECT id FROM institutions");
    if (!$instRes) {
        error_log("Migration m083 Error querying institutions: " . $conn->error);
        return false;
    }

    $institutions = [];
    while ($row = $instRes->fetch_assoc()) {
        $institutions[] = (int)$row['id'];
    }

    if (empty($institutions)) {
        return true;
    }

    // 3. Prepare queries with strict fail-closed checks
    $updUserStmt = $conn->prepare("
        UPDATE users
        SET designation = ?
        WHERE institution_id = ?
          AND (LOWER(TRIM(designation)) = ? OR LOWER(REPLACE(REPLACE(TRIM(designation), '   ', ' '), '  ', ' ')) = ?)
          AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
    ");
    if (!$updUserStmt) {
        error_log("Migration m083 Error preparing updUserStmt: " . $conn->error);
        return false;
    }

    $chkMasterStmt = $conn->prepare("
        SELECT id FROM staff_designations
        WHERE institution_id = ? AND normalized_name = ? AND is_active = 1
    ");
    if (!$chkMasterStmt) {
        error_log("Migration m083 Error preparing chkMasterStmt: " . $conn->error);
        $updUserStmt->close();
        return false;
    }

    $findCanonicalStmt = $conn->prepare("
        SELECT id, is_active FROM staff_designations
        WHERE institution_id = ? AND normalized_name = ?
    ");
    if (!$findCanonicalStmt) {
        error_log("Migration m083 Error preparing findCanonicalStmt: " . $conn->error);
        $updUserStmt->close();
        $chkMasterStmt->close();
        return false;
    }

    $insCanonicalStmt = $conn->prepare("
        INSERT INTO staff_designations (institution_id, name, normalized_name, recommended_role, is_active, source)
        VALUES (?, ?, ?, ?, 1, 'manual')
        ON DUPLICATE KEY UPDATE is_active = 1
    ");
    if (!$insCanonicalStmt) {
        error_log("Migration m083 Error preparing insCanonicalStmt: " . $conn->error);
        $updUserStmt->close();
        $chkMasterStmt->close();
        $findCanonicalStmt->close();
        return false;
    }

    $reactivateCanonicalStmt = $conn->prepare("
        UPDATE staff_designations
        SET is_active = 1
        WHERE id = ? AND is_active = 0
    ");
    if (!$reactivateCanonicalStmt) {
        error_log("Migration m083 Error preparing reactivateCanonicalStmt: " . $conn->error);
        $updUserStmt->close();
        $chkMasterStmt->close();
        $findCanonicalStmt->close();
        $insCanonicalStmt->close();
        return false;
    }

    $deactMasterStmt = $conn->prepare("
        UPDATE staff_designations
        SET is_active = 0
        WHERE institution_id = ?
          AND normalized_name = ?
          AND id != ?
    ");
    if (!$deactMasterStmt) {
        error_log("Migration m083 Error preparing deactMasterStmt: " . $conn->error);
        $updUserStmt->close();
        $chkMasterStmt->close();
        $findCanonicalStmt->close();
        $insCanonicalStmt->close();
        $reactivateCanonicalStmt->close();
        return false;
    }

    $conn->begin_transaction();
    try {
        foreach ($institutions as $instId) {
            foreach ($safeMap as $rawKey => $canonicalTitle) {
                $canonicalNorm = $normKey($canonicalTitle);
                if ($rawKey === $canonicalNorm) {
                    continue;
                }

                // A. Update staff records matching dirty raw title
                $updUserStmt->bind_param("siss", $canonicalTitle, $instId, $rawKey, $rawKey);
                if (!$updUserStmt->execute()) {
                    throw new RuntimeException("Staff update failed: " . $updUserStmt->error);
                }
                $affectedStaff = $updUserStmt->affected_rows;

                // B. Check if active dirty row exists in master (even with 0 staff assigned)
                $chkMasterStmt->bind_param("is", $instId, $rawKey);
                if (!$chkMasterStmt->execute()) {
                    throw new RuntimeException("Master check failed: " . $chkMasterStmt->error);
                }
                $dirtyRow = $chkMasterStmt->get_result()->fetch_assoc();

                // If staff were updated OR active dirty master row exists:
                if ($affectedStaff > 0 || $dirtyRow) {
                    // Ensure canonical designation exists and is active in master
                    $findCanonicalStmt->bind_param("is", $instId, $canonicalNorm);
                    if (!$findCanonicalStmt->execute()) {
                        throw new RuntimeException("Canonical search failed: " . $findCanonicalStmt->error);
                    }
                    $canonRow = $findCanonicalStmt->get_result()->fetch_assoc();

                    $canonicalId = (int)($canonRow['id'] ?? 0);
                    if ($canonicalId === 0) {
                        $cleanedTitle = $cleanName($canonicalTitle);
                        $role = $inferRole($cleanedTitle);
                        $insCanonicalStmt->bind_param("isss", $instId, $cleanedTitle, $canonicalNorm, $role);
                        if (!$insCanonicalStmt->execute()) {
                            throw new RuntimeException("Canonical master insert failed: " . $insCanonicalStmt->error);
                        }
                        $canonicalId = (int)$conn->insert_id;
                    } else {
                        if ((int)($canonRow['is_active'] ?? 1) === 0) {
                            $reactivateCanonicalStmt->bind_param("i", $canonicalId);
                            if (!$reactivateCanonicalStmt->execute()) {
                                throw new RuntimeException("Canonical reactivation failed: " . $reactivateCanonicalStmt->error);
                            }
                        }
                    }

                    // Deactivate obsolete raw duplicate master row
                    if ($dirtyRow && $canonicalId > 0 && (int)$dirtyRow['id'] !== $canonicalId) {
                        $deactMasterStmt->bind_param("isi", $instId, $rawKey, $canonicalId);
                        if (!$deactMasterStmt->execute()) {
                            throw new RuntimeException("Master deactivation failed: " . $deactMasterStmt->error);
                        }
                    }
                }
            }
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log("Migration m083 Transaction failed: " . $e->getMessage());
        $updUserStmt->close();
        $chkMasterStmt->close();
        $findCanonicalStmt->close();
        $insCanonicalStmt->close();
        $reactivateCanonicalStmt->close();
        $deactMasterStmt->close();
        return false;
    }

    $updUserStmt->close();
    $chkMasterStmt->close();
    $findCanonicalStmt->close();
    $insCanonicalStmt->close();
    $reactivateCanonicalStmt->close();
    $deactMasterStmt->close();
    return true;
};
