<?php
/**
 * m016_backfill_library_lost_penalty_invoices.php
 * Creates receivable invoices for existing student library lost-book penalties.
 */
return function($conn) {
    $sql = "
        SELECT t.id, t.institution_id, t.student_id, t.lost_penalty_fee, t.updated_at,
               b.title AS book_title, COALESCE(s.session_id, 0) AS session_id
        FROM library_transactions t
        JOIN library_books b ON b.id = t.book_id AND b.institution_id = t.institution_id
        LEFT JOIN students s ON s.id = t.student_id AND s.institution_id = t.institution_id
        WHERE t.status = 'lost'
          AND t.borrower_type = 'student'
          AND t.student_id IS NOT NULL
          AND t.lost_penalty_fee > 0
          AND NOT EXISTS (
              SELECT 1
              FROM fee_invoices fi
              WHERE fi.institution_id = t.institution_id
                AND fi.student_id = t.student_id
                AND fi.title LIKE CONCAT('Library Lost Book Penalty #', t.id, ' - %')
          )
        ORDER BY t.id ASC
    ";

    $res = $conn->query($sql);
    if (!$res) {
        error_log('[MIGRATION_ERROR] Failed to fetch lost library penalties: ' . $conn->error);
        return false;
    }

    $stmt = $conn->prepare("
        INSERT INTO fee_invoices
            (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, status, paid_amount, consumer_number, token, email_sent)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, 0)
    ");
    if (!$stmt) {
        error_log('[MIGRATION_ERROR] Failed to prepare lost penalty invoice insert: ' . $conn->error);
        return false;
    }

    while ($row = $res->fetch_assoc()) {
        $instId = (int)$row['institution_id'];
        $sessionId = (int)$row['session_id'];
        $studentId = (int)$row['student_id'];
        $feePlanId = null;
        $title = substr('Library Lost Book Penalty #' . (int)$row['id'] . ' - ' . ($row['book_title'] ?? 'Book'), 0, 255);
        $dueDate = date('Y-m-d', strtotime($row['updated_at'] ?? 'now'));
        $amount = (float)$row['lost_penalty_fee'];
        $consumerNumber = date('ym') . str_pad((string)$studentId, 6, '0', STR_PAD_LEFT) . bin2hex(random_bytes(3));
        $token = bin2hex(random_bytes(32));

        $stmt->bind_param("iiiissdss", $instId, $sessionId, $studentId, $feePlanId, $title, $dueDate, $amount, $consumerNumber, $token);
        if (!$stmt->execute()) {
            error_log('[MIGRATION_ERROR] Failed to create lost penalty invoice for library transaction #' . (int)$row['id'] . ': ' . $stmt->error);
            $stmt->close();
            return false;
        }
    }

    $stmt->close();
    return true;
};
