<?php

final class ExecutiveOverviewService
{
    public static function load(mysqli $db, int $institutionId, int $session, bool $finance): array
    {
        if ($institutionId <= 0) {
            throw new InvalidArgumentException('Institution required');
        }
        // One latest gate record per enrolled student, irrespective of subject periods.
        $stmt = $db->prepare("SELECT COALESCE(t.name, 'Unassigned') AS program,
                g.status AS mark, COUNT(*) AS students
            FROM students s
            LEFT JOIN technologies t ON t.id = s.technology_id AND EXISTS (
                SELECT 1 FROM departments d WHERE d.id = t.dept_id AND d.institution_id = s.institution_id
            )
            LEFT JOIN (
                SELECT student_id, session_id, MAX(id) AS last_id
                FROM global_attendance
                WHERE institution_id = ? AND att_date = ? AND (? = -1 OR session_id = ?)
                GROUP BY student_id, session_id
            ) latest ON latest.student_id = s.id AND latest.session_id = s.session_id
            LEFT JOIN global_attendance g ON g.id = latest.last_id AND g.institution_id = s.institution_id
            WHERE s.institution_id = ? AND s.status = 'active' AND (? = -1 OR s.session_id = ?)
            GROUP BY program, g.status ORDER BY program");
        $today = date('Y-m-d');
        $stmt->bind_param('isiiiii', $institutionId, $today, $session, $session, $institutionId, $session, $session);
        $stmt->execute();
        $marks = array_fill_keys(['present', 'late', 'absent', 'leave', 'unmarked'], 0);
        $programs = [];
        foreach ($stmt->get_result() as $row) {
            $key = strtolower($row['mark'] ?? '');
            $marks[isset($marks[$key]) ? $key : 'unmarked'] += (int)$row['students'];
            $name = $row['program'];
            $programs[$name] = ($programs[$name] ?? 0) + (int)$row['students'];
        }
        arsort($programs);
        $months = $finance ? self::collections($db, $institutionId) : [];
        return compact('marks', 'programs', 'months');
    }

    private static function collections(mysqli $db, int $institutionId): array
    {
        $first = new DateTimeImmutable('first day of this month');
        $months = [];
        for ($n = 11; $n >= 0; $n--) {
            $months[$first->modify("-$n months")->format('Y-m')] = [0, 0];
        }
        $start = array_key_first($months) . '-01';
        $end = $first->modify('+1 month')->format('Y-m-d');
        $stmt = $db->prepare("SELECT DATE_FORMAT(payment_date, '%Y-%m') AS period, SUM(amount) AS amount, 0 AS refund
            FROM fee_payments WHERE institution_id = ? AND (status = 'captured' OR status IS NULL)
            AND payment_date >= ? AND payment_date < ? GROUP BY period
            UNION ALL
            SELECT DATE_FORMAT(refund_date, '%Y-%m') AS period, SUM(amount), 1
            FROM student_admission_refunds WHERE institution_id = ? AND refund_date >= ? AND refund_date < ?
            GROUP BY period");
        $stmt->bind_param('ississ', $institutionId, $start, $end, $institutionId, $start, $end);
        $stmt->execute();
        foreach ($stmt->get_result() as $row) {
            $months[$row['period']][(int)$row['refund']] = (float)$row['amount'];
        }
        return $months;
    }
}
