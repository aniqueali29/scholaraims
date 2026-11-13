<?php

require_once __DIR__ . '/audit_helpers.php';

/**
 * Reconciles imported package vouchers into the incremental contract ledger.
 * Dry-run data is deterministic; apply re-runs and hashes the same preview.
 */
class FeeArrangementReconciliationService {
    private mysqli $conn;
    private int $institutionId;
    private int $sessionId;

    public function __construct(mysqli $conn, int $institutionId, int $sessionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->sessionId = $sessionId;
    }

    public function preview(): array {
        $this->assertSchema();
        $students = $this->loadAssignments();
        $invoices = $this->loadPackageInvoices();
        $items = $this->loadInvoiceItems(array_column($invoices, 'id'));
        $byStudent = [];
        foreach ($invoices as $invoice) {
            $invoice['items'] = $items[(int)$invoice['id']] ?? [];
            $byStudent[(int)$invoice['student_id']][] = $invoice;
        }

        $candidates = [];
        $reviews = [];
        $alreadyReconciled = 0;
        foreach ($students as $studentId => $student) {
            $result = $this->buildStudentCandidate($student, $byStudent[$studentId] ?? []);
            if (isset($result['candidate'])) {
                $candidates[] = $result['candidate'];
            } elseif (isset($result['skip'])) {
                $alreadyReconciled++;
            } else {
                $reviews[] = $result['review'];
            }
        }

        usort($candidates, static fn(array $a, array $b): int => strnatcasecmp($a['roll_no'], $b['roll_no']));
        usort($reviews, static fn(array $a, array $b): int => strnatcasecmp($a['roll_no'], $b['roll_no']));
        $fingerprint = array_map(static fn(array $row): array => [
            $row['student_id'], $row['roll_no'], $row['contract_net'],
            array_column($row['retire_invoices'], 'id'),
            array_map(static fn(array $allocation): array => [
                $allocation['invoice_id'], $allocation['assignment_id'],
                $allocation['amount'], $allocation['discount_amount'], $allocation['paid_amount'],
            ], $row['allocations']),
        ], $candidates);

        return [
            'institution_id' => $this->institutionId,
            'session_id' => $this->sessionId,
            'candidate_count' => count($candidates),
            'review_count' => count($reviews),
            'already_reconciled_count' => $alreadyReconciled,
            'retire_invoice_count' => array_sum(array_map(static fn(array $row): int => count($row['retire_invoices']), $candidates)),
            'allocation_count' => array_sum(array_map(static fn(array $row): int => count($row['allocations']), $candidates)),
            'contract_total' => round(array_sum(array_column($candidates, 'contract_net')), 2),
            'paid_total' => round(array_sum(array_column($candidates, 'paid_total')), 2),
            'preview_hash' => hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)),
            'candidates' => $candidates,
            'manual_review' => $reviews,
        ];
    }

    public function apply(string $expectedHash, int $expectedCount, string $actor): array {
        $this->conn->begin_transaction();
        try {
            $preview = $this->preview();
            if (!hash_equals($preview['preview_hash'], trim($expectedHash))
                || $preview['candidate_count'] !== $expectedCount) {
                throw new DomainException('The reconciliation preview changed. Run a fresh dry-run; nothing was written.');
            }

            $updateAssignment = $this->conn->prepare("UPDATE student_fee_plan_assignments
                SET billing_mode = ?, installment_count = ?, first_installment_amount = ?, second_installment_amount = NULL,
                    recurring_amount = ?, interval_months = 1, promise_due_date = ?,
                    arrangement_notes = ?, contract_gross_amount = ?,
                    contract_discount_amount = ?, contract_net_amount = ?,
                    next_installment_no = ?, next_due_date = ?
                WHERE id = ? AND institution_id = ? AND student_id = ? AND status = 'active'");
            $retireInvoice = $this->conn->prepare("UPDATE fee_invoices
                SET status = 'cancelled'
                WHERE id = ? AND institution_id = ? AND paid_amount = 0
                  AND status IN ('unpaid','overdue')
                  AND NOT EXISTS (
                      SELECT 1 FROM fee_payments p
                      WHERE p.institution_id = fee_invoices.institution_id
                        AND p.invoice_id = fee_invoices.id
                        AND p.status = 'captured'
                  )");
            $deleteItems = $this->conn->prepare('DELETE FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ?');
            $insertItem = $this->conn->prepare("INSERT INTO fee_invoice_items
                (institution_id, invoice_id, fee_plan_item_id, fee_assignment_id,
                 fee_head_code, fee_head_title, category_type, amount,
                 discount_amount, paid_amount, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, 'tuition_academic', ?, ?, ?, ?)");
            if (!$updateAssignment || !$retireInvoice || !$deleteItems || !$insertItem) {
                throw new RuntimeException('Unable to prepare the reconciliation writes.');
            }

            foreach ($preview['candidates'] as $candidate) {
                foreach ($candidate['assignments'] as $assignment) {
                    $mode = $assignment['billing_mode'];
                    $count = $assignment['installment_count'];
                    $firstAmount = $assignment['first_installment_amount'];
                    $recurring = $assignment['recurring_amount'];
                    $promiseDue = $assignment['promise_due_date'];
                    $notes = $assignment['arrangement_notes'];
                    $gross = $assignment['contract_gross'];
                    $discount = $assignment['contract_discount'];
                    $net = $assignment['contract_net'];
                    $nextNo = $assignment['next_installment_no'];
                    $nextDue = $assignment['next_due_date'];
                    $assignmentId = $assignment['id'];
                    $studentId = $candidate['student_id'];
                    $updateAssignment->bind_param(
                        'siddssdddisiii',
                        $mode, $count, $firstAmount, $recurring, $promiseDue,
                        $notes, $gross, $discount, $net, $nextNo, $nextDue,
                        $assignmentId, $this->institutionId, $studentId
                    );
                    $updateAssignment->execute();
                    if ($updateAssignment->affected_rows < 0) {
                        throw new RuntimeException("Could not update assignment {$assignmentId}.");
                    }
                }

                foreach ($candidate['retire_invoices'] as $invoice) {
                    $invoiceId = (int)$invoice['id'];
                    $retireInvoice->bind_param('ii', $invoiceId, $this->institutionId);
                    $retireInvoice->execute();
                    if ($retireInvoice->affected_rows !== 1) {
                        throw new RuntimeException("Zero-payment invoice {$invoiceId} is no longer safe to retire.");
                    }
                }

                $allocationsByInvoice = [];
                foreach ($candidate['allocations'] as $allocation) {
                    $allocationsByInvoice[(int)$allocation['invoice_id']][] = $allocation;
                }
                foreach ($allocationsByInvoice as $invoiceId => $allocations) {
                    $deleteItems->bind_param('ii', $this->institutionId, $invoiceId);
                    $deleteItems->execute();
                    foreach ($allocations as $sortIndex => $allocation) {
                        $planItemId = $allocation['fee_plan_item_id'];
                        $assignmentId = $allocation['assignment_id'];
                        $headCode = $allocation['head_code'];
                        $headTitle = $allocation['head_title'];
                        $amount = $allocation['amount'];
                        $discount = $allocation['discount_amount'];
                        $paid = $allocation['paid_amount'];
                        $sort = $sortIndex + 1;
                        $insertItem->bind_param(
                            'iiiissdddi',
                            $this->institutionId, $invoiceId, $planItemId,
                            $assignmentId, $headCode, $headTitle, $amount, $discount, $paid, $sort
                        );
                        $insertItem->execute();
                    }
                }
            }

            $updateAssignment->close();
            $retireInvoice->close();
            $deleteItems->close();
            $insertItem->close();
            $auditWritten = logAdminAction(
                $this->conn,
                $this->institutionId,
                $actor,
                'FEE_ARRANGEMENT_RECONCILIATION',
                "Reconciled {$preview['candidate_count']} student package ledgers for session {$this->sessionId}; retired {$preview['retire_invoice_count']} superseded zero-payment invoices; preview {$preview['preview_hash']}"
            );
            if (!$auditWritten) {
                throw new RuntimeException('Reconciliation audit event could not be recorded. No financial changes were committed.');
            }
            $this->conn->commit();
            return ['status' => 'success'] + $preview;
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function assertSchema(): void {
        foreach ([
            ['student_fee_plan_assignments', 'contract_net_amount'],
            ['fee_invoice_items', 'fee_assignment_id'],
        ] as [$table, $column]) {
            $result = $this->conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
            if (!$result || $result->num_rows === 0) {
                throw new RuntimeException("Required migration is missing: {$table}.{$column}");
            }
        }
    }

    private function loadAssignments(): array {
        $stmt = $this->conn->prepare("SELECT s.id AS student_id, s.roll_no, s.name AS student_name,
                    a.*, fp.name AS plan_name, fp.plan_type, fp.total_amount AS plan_total,
                    (SELECT pi.id FROM fee_plan_items pi WHERE pi.plan_id = fp.id ORDER BY pi.sort_order, pi.id LIMIT 1) AS fee_plan_item_id
                FROM students s
                JOIN student_fee_plan_assignments a
                  ON a.student_id = s.id AND a.institution_id = s.institution_id AND a.status = 'active'
                JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
                WHERE s.institution_id = ? AND s.session_id = ? AND a.session_id <=> ?
                ORDER BY s.id, a.id");
        $stmt->bind_param('iii', $this->institutionId, $this->sessionId, $this->sessionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $students = [];
        foreach ($rows as $row) {
            $id = (int)$row['student_id'];
            $students[$id]['student_id'] = $id;
            $students[$id]['roll_no'] = (string)$row['roll_no'];
            $students[$id]['student_name'] = (string)$row['student_name'];
            $students[$id]['assignments'][] = $row;
        }
        return $students;
    }

    private function loadPackageInvoices(): array {
        $stmt = $this->conn->prepare("SELECT i.*,
                    COALESCE((SELECT SUM(CASE WHEN p.status = 'captured' THEN p.amount ELSE 0 END)
                              FROM fee_payments p WHERE p.institution_id = i.institution_id AND p.invoice_id = i.id), 0) AS captured_total
                FROM fee_invoices i
                WHERE i.institution_id = ? AND i.session_id = ?
                  AND i.fee_assignment_id IS NULL
                  AND (
                      i.title REGEXP '^[0-9]+(st|nd|rd|th) Year - (Admission & Tuition|[0-9]+(st|nd|rd|th) Installment|Outstanding Package Balance|Fee Package)$'
                      OR EXISTS (
                          SELECT 1
                          FROM student_fee_plan_assignments owned
                          JOIN fee_plans owned_plan
                            ON owned_plan.id = owned.fee_plan_id
                           AND owned_plan.institution_id = owned.institution_id
                          WHERE owned.institution_id = i.institution_id
                            AND owned.student_id = i.student_id
                            AND owned.session_id <=> i.session_id
                            AND owned.fee_plan_id = i.fee_plan_id
                            AND owned.status = 'active'
                            AND (
                                i.title = owned_plan.name
                                OR i.title LIKE CONCAT(owned_plan.name, ' (Inst %/%')
                            )
                      )
                  )
                ORDER BY i.student_id, i.due_date, i.id");
        $stmt->bind_param('ii', $this->institutionId, $this->sessionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    private function loadInvoiceItems(array $invoiceIds): array {
        $invoiceIds = array_values(array_unique(array_map('intval', $invoiceIds)));
        if (!$invoiceIds) return [];
        $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
        $stmt = $this->conn->prepare("SELECT * FROM fee_invoice_items
            WHERE institution_id = ? AND invoice_id IN ({$placeholders}) ORDER BY invoice_id, sort_order, id");
        $params = array_merge([$this->institutionId], $invoiceIds);
        $stmt->bind_param('i' . str_repeat('i', count($invoiceIds)), ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $byInvoice = [];
        foreach ($rows as $row) $byInvoice[(int)$row['invoice_id']][] = $row;
        return $byInvoice;
    }

    private function buildStudentCandidate(array $student, array $invoices): array {
        $snapshotCount = count(array_filter(
            $student['assignments'],
            static fn(array $row): bool => $row['contract_net_amount'] !== null
        ));
        if ($snapshotCount === count($student['assignments'])) {
            return ['skip' => true];
        }
        if ($snapshotCount > 0) {
            return ['review' => $this->reviewRow($student, 'Only some active assignments have contract snapshots.')];
        }

        $admission = [];
        $tuition = [];
        foreach ($student['assignments'] as $assignment) {
            $type = strtolower((string)$assignment['plan_type']);
            $name = strtolower((string)$assignment['plan_name']);
            if ($type === 'admission' || str_contains($name, 'admission')) $admission[] = $assignment;
            if (in_array($type, ['tuition', 'regular', 'monthly', 'scholarship'], true)
                || str_contains($name, 'tuition')
                || str_contains($name, 'scholarship')) {
                $tuition[] = $assignment;
            }
        }
        $reason = null;
        if (count($admission) !== 1 || count($tuition) !== 1) {
            $reason = 'Expected exactly one admission and one tuition assignment.';
        } elseif (!$invoices) {
            $reason = 'No recognizable imported package invoices were found.';
        }
        if ($reason !== null) return ['review' => $this->reviewRow($student, $reason)];

        // Active assignments describe the current academic-year contract.
        // Fully paid invoices from later years are valid preserved prepayments,
        // but they must not inflate the current contract or be reallocated to it.
        $assignmentYears = array_values(array_unique(array_filter(array_map(
            static fn(array $row): int => (int)($row['academic_year_no'] ?? 0),
            $student['assignments']
        ))));
        if ($assignmentYears) {
            $currentContractInvoices = [];
            foreach ($invoices as $invoice) {
                $invoiceYear = (int)($invoice['academic_year_no'] ?? 0);
                if ($invoiceYear === 0 || in_array($invoiceYear, $assignmentYears, true)) {
                    $currentContractInvoices[] = $invoice;
                    continue;
                }
                $amount = round((float)$invoice['total_amount'], 2);
                $paid = round((float)$invoice['paid_amount'], 2);
                $captured = round((float)$invoice['captured_total'], 2);
                if ($amount <= 0 || abs($paid - $amount) > 0.009 || abs($captured - $paid) > 0.009
                    || (string)$invoice['status'] !== 'paid') {
                    return ['review' => $this->reviewRow(
                        $student,
                        "Academic-year {$invoiceYear} invoice {$invoice['id']} is outside the active package and is not a fully reconciled prepayment."
                    )];
                }
            }
            $invoices = $currentContractInvoices;
            if (!$invoices) {
                return ['review' => $this->reviewRow($student, 'No current-year package invoice matches the active assignments.')];
            }
        }

        $retire = [];
        $history = [];
        $contractNet = 0.0;
        $syntheticInvoices = [];
        $futureInstallmentIds = [];
        $installmentRows = [];
        foreach ($invoices as $invoice) {
            if (preg_match('/\\(Inst\\s+(\\d+)\\/(\\d+)\\)$/i', (string)$invoice['title'], $match)) {
                $invoice['_series_no'] = (int)$match[1];
                $invoice['_series_count'] = (int)$match[2];
                $installmentRows[] = $invoice;
            }
        }
        usort($installmentRows, static fn(array $a, array $b): int =>
            [$a['_series_no'], $a['due_date'], $a['id']] <=> [$b['_series_no'], $b['due_date'], $b['id']]
        );
        $keptOutstanding = false;
        foreach ($installmentRows as $invoice) {
            $hasFinancialActivity = (float)$invoice['paid_amount'] > 0.009
                || (float)$invoice['captured_total'] > 0.009
                || in_array((string)$invoice['status'], ['paid', 'partial'], true);
            if ($hasFinancialActivity || !in_array((string)$invoice['status'], ['unpaid', 'overdue'], true)) {
                continue;
            }
            if (!$keptOutstanding) {
                $keptOutstanding = true;
                continue;
            }
            $futureInstallmentIds[(int)$invoice['id']] = true;
        }
        foreach ($invoices as $invoice) {
            if (in_array($invoice['status'], ['cancelled', 'exempted'], true)) continue;
            $amount = round((float)$invoice['total_amount'], 2);
            $paid = round((float)$invoice['paid_amount'], 2);
            if ($amount <= 0 || $paid < 0 || $paid > $amount + 0.009) {
                return ['review' => $this->reviewRow($student, "Invoice {$invoice['id']} has invalid totals.")];
            }
            $contractNet += $amount;
            if (isset($futureInstallmentIds[(int)$invoice['id']])) {
                if ($paid > 0.009 || (float)$invoice['captured_total'] > 0.009
                    || !in_array((string)$invoice['status'], ['unpaid', 'overdue'], true)) {
                    return ['review' => $this->reviewRow($student, "Future installment {$invoice['id']} has financial activity and cannot be retired automatically.")];
                }
                $retire[] = ['id' => (int)$invoice['id'], 'amount' => $amount, 'reason' => 'precreated_future_installment'];
                continue;
            }
            $isSynthetic = str_ends_with((string)$invoice['title'], 'Outstanding Package Balance');
            if ($isSynthetic) {
                if (!in_array((string)$invoice['status'], ['unpaid', 'overdue'], true)
                    || $paid > 0.009
                    || (float)$invoice['captured_total'] > 0.009) {
                    return ['review' => $this->reviewRow($student, "Outstanding invoice {$invoice['id']} has financial activity and cannot be retired automatically.")];
                }
                $retire[] = ['id' => (int)$invoice['id'], 'amount' => $amount];
                $syntheticInvoices[] = $invoice;
                continue;
            }
            if (abs((float)$invoice['captured_total'] - $paid) > 0.009 && $paid > 0.009) {
                return ['review' => $this->reviewRow($student, "Invoice {$invoice['id']} payment header does not reconcile with captured payments.")];
            }
            $itemNet = round(array_sum(array_map(static fn(array $item): float => (float)$item['amount'] - (float)$item['discount_amount'], $invoice['items'])), 2);
            $itemPaid = round(array_sum(array_map(static fn(array $item): float => (float)$item['paid_amount'], $invoice['items'])), 2);
            $legacyGenericItem = count($invoice['items']) === 1
                && empty($invoice['items'][0]['fee_assignment_id'])
                && trim((string)$invoice['items'][0]['fee_head_title']) === trim((string)$invoice['title'])
                && abs((float)$invoice['items'][0]['amount'] - $amount) < 0.009
                && abs((float)$invoice['items'][0]['paid_amount'] - $paid) < 0.009;
            if ($invoice['items'] && !$legacyGenericItem
                && (abs($itemNet - $amount) > 0.009 || abs($itemPaid - $paid) > 0.009)) {
                return ['review' => $this->reviewRow($student, "Invoice {$invoice['id']} line items do not reconcile with its header.")];
            }
            $history[] = $invoice;
        }
        if (count($syntheticInvoices) > 1) {
            return ['review' => $this->reviewRow($student, 'Multiple legacy outstanding-balance placeholders require manual review.')];
        }
        if ($syntheticInvoices) {
            // The importer created this zero-payment row as the balance at that
            // point in time. Real installments recorded later reduce that same
            // contract; adding them to the placeholder would inflate it.
            $placeholder = $syntheticInvoices[0];
            $contractNet = round((float)$placeholder['total_amount'], 2);
            foreach ($history as $invoice) {
                $createdBefore = strcmp((string)$invoice['created_at'], (string)$placeholder['created_at']) < 0;
                $createdTogether = (string)$invoice['created_at'] === (string)$placeholder['created_at']
                    && (int)$invoice['id'] < (int)$placeholder['id'];
                if ($createdBefore || $createdTogether) {
                    $contractNet += round((float)$invoice['total_amount'], 2);
                }
            }
        }
        $contractNet = round($contractNet, 2);
        $gross = round((float)$admission[0]['plan_total'] + (float)$tuition[0]['plan_total'], 2);
        if ($contractNet <= 0 || $contractNet > $gross + 0.009) {
            return ['review' => $this->reviewRow($student, 'Imported package total cannot be reconciled to the assigned package total.')];
        }

        $admissionNet = round(min((float)$admission[0]['plan_total'], $contractNet), 2);
        $tuitionNet = round($contractNet - $admissionNet, 2);
        if ($tuitionNet <= 0) return ['review' => $this->reviewRow($student, 'No tuition obligation remains after admission allocation.')];
        $obligations = [
            ['row' => $admission[0], 'remaining' => $admissionNet, 'net' => $admissionNet, 'kind' => 'admission'],
            ['row' => $tuition[0], 'remaining' => $tuitionNet, 'net' => $tuitionNet, 'kind' => 'tuition'],
        ];
        $allocations = [];
        $tuitionInvoiceAmounts = [];
        $tuitionIssued = 0.0;
        $tuitionInvoiceCount = 0;
        foreach ($history as $invoice) {
            $allocationStart = count($allocations);
            $invoiceRemaining = round((float)$invoice['total_amount'], 2);
            $paidRemaining = round((float)$invoice['paid_amount'], 2);
            foreach ($obligations as &$obligation) {
                if ($invoiceRemaining <= 0.009 || $obligation['remaining'] <= 0.009) continue;
                $amount = round(min($invoiceRemaining, $obligation['remaining']), 2);
                $paid = round(min($paidRemaining, $amount), 2);
                $row = $obligation['row'];
                $allocations[] = [
                    'invoice_id' => (int)$invoice['id'],
                    'assignment_id' => (int)$row['id'],
                    'fee_plan_item_id' => $row['fee_plan_item_id'] === null ? null : (int)$row['fee_plan_item_id'],
                    'head_code' => strtoupper($obligation['kind']) . '-LEGACY',
                    'head_title' => (string)$row['plan_name'] . ' (legacy allocation)',
                    'amount' => $amount,
                    'discount_amount' => 0.0,
                    'paid_amount' => $paid,
                ];
                if ($obligation['kind'] === 'tuition') {
                    $tuitionIssued += $amount;
                    $tuitionInvoiceAmounts[(int)$invoice['id']] = ($tuitionInvoiceAmounts[(int)$invoice['id']] ?? 0) + $amount;
                }
                $invoiceRemaining = round($invoiceRemaining - $amount, 2);
                $paidRemaining = round($paidRemaining - $paid, 2);
                $obligation['remaining'] = round($obligation['remaining'] - $amount, 2);
            }
            unset($obligation);
            if ($invoiceRemaining > 0.009 || $paidRemaining > 0.009) {
                return ['review' => $this->reviewRow($student, "Invoice {$invoice['id']} exceeds the reconstructed package obligation.")];
            }
            $headerDiscount = round((float)($invoice['discount_amount'] ?? 0), 2);
            if ($headerDiscount > 0.009) {
                $targetIndex = null;
                for ($index = $allocationStart; $index < count($allocations); $index++) {
                    if ((int)$allocations[$index]['assignment_id'] === (int)$tuition[0]['id']) {
                        $targetIndex = $index;
                        break;
                    }
                }
                if ($targetIndex === null && count($allocations) > $allocationStart) {
                    $targetIndex = count($allocations) - 1;
                }
                if ($targetIndex === null) {
                    return ['review' => $this->reviewRow($student, "Invoice {$invoice['id']} has a concession but no allocatable package line.")];
                }
                $allocations[$targetIndex]['amount'] = round($allocations[$targetIndex]['amount'] + $headerDiscount, 2);
                $allocations[$targetIndex]['discount_amount'] = $headerDiscount;
            }
        }
        $tuitionInvoiceCount = count($tuitionInvoiceAmounts);
        $paidTotal = round(array_sum(array_column($allocations, 'paid_amount')), 2);
        $tuitionUnbilled = round(max(0, $tuitionNet - $tuitionIssued), 2);

        $assignmentRows = [];
        $assignmentRows[] = $this->assignmentSnapshot($admission[0], $admissionNet, $admissionNet, 0, null, null, null, null);
        $mode = strtolower((string)$tuition[0]['billing_mode']);
        $recurring = null;
        $count = null;
        $nextNo = null;
        $nextDue = null;
        $promiseDue = null;
        if ($tuitionUnbilled > 0.009 && $mode === 'installments') {
            $later = [];
            foreach ($history as $invoice) {
                if (preg_match('/(?:Installment|\\(Inst\\s+\\d+\\/\\d+\\))$/i', (string)$invoice['title']) && isset($tuitionInvoiceAmounts[(int)$invoice['id']])) {
                    $later[] = round((float)$tuitionInvoiceAmounts[(int)$invoice['id']], 2);
                }
            }
            if ($later) {
                $frequency = array_count_values(array_map(static fn(float $v): string => number_format($v, 2, '.', ''), $later));
                arsort($frequency);
                $recurring = (float)array_key_first($frequency);
                $count = $tuitionInvoiceCount + (int)ceil($tuitionUnbilled / $recurring);
                $nextNo = $tuitionInvoiceCount + 1;
                $lastDue = end($history)['due_date'] ?? null;
                $nextDue = $lastDue ? (new DateTimeImmutable($lastDue))->modify('+1 month')->format('Y-m-d') : null;
            } else {
                $mode = 'deferred';
            }
        }
        if ($tuitionUnbilled > 0.009 && $mode !== 'installments') {
            $mode = 'deferred';
            $count = 2;
            $nextNo = 2;
            $promiseDue = null;
            $nextDue = null;
        }
        $firstTuition = $tuitionInvoiceAmounts ? (float)reset($tuitionInvoiceAmounts) : 0.0;
        $assignmentRows[] = $this->assignmentSnapshot(
            $tuition[0], $tuitionNet, $firstTuition, $tuitionUnbilled,
            $mode, $count, $recurring, $nextNo, $nextDue, $promiseDue
        );

        $reconciledGross = round(array_sum(array_column($assignmentRows, 'contract_gross')), 2);
        return ['candidate' => [
            'student_id' => (int)$student['student_id'],
            'roll_no' => (string)$student['roll_no'],
            'student_name' => (string)$student['student_name'],
            'contract_gross' => $reconciledGross,
            'contract_net' => $contractNet,
            'paid_total' => $paidTotal,
            'retire_invoices' => $retire,
            'allocations' => $allocations,
            'assignments' => $assignmentRows,
        ]];
    }

    private function assignmentSnapshot(
        array $row, float $net, float $firstAmount, float $unbilled,
        ?string $mode, ?int $count, ?float $recurring, ?int $nextNo,
        ?string $nextDue = null, ?string $promiseDue = null
    ): array {
        $planType = strtolower((string)($row['plan_type'] ?? ''));
        $planName = strtolower((string)($row['plan_name'] ?? ''));
        $isLegacyScholarshipPackage = $planType === 'scholarship' || str_contains($planName, 'scholarship');
        // Legacy scholarship packages already store the reduced payable rate
        // and can span several academic years. Do not report the unused
        // multi-year catalogue total as a new first-year concession.
        $gross = $isLegacyScholarshipPackage ? round($net, 2) : round((float)$row['plan_total'], 2);
        $resolvedMode = $mode ?: strtolower((string)$row['billing_mode']);
        return [
            'id' => (int)$row['id'],
            'billing_mode' => $resolvedMode,
            'installment_count' => $count,
            'first_installment_amount' => $firstAmount > 0 ? round($firstAmount, 2) : null,
            'recurring_amount' => $recurring,
            'promise_due_date' => $promiseDue,
            'arrangement_notes' => 'Reconciled from verified imported invoice/payment history; future terms remain editable.',
            'contract_gross' => $gross,
            'contract_discount' => round(max(0, $gross - $net), 2),
            'contract_net' => round($net, 2),
            'next_installment_no' => $unbilled > 0.009 ? $nextNo : null,
            'next_due_date' => $unbilled > 0.009 ? $nextDue : null,
        ];
    }

    private function reviewRow(array $student, string $reason): array {
        return [
            'student_id' => (int)$student['student_id'],
            'roll_no' => (string)$student['roll_no'],
            'student_name' => (string)$student['student_name'],
            'reason' => $reason,
        ];
    }
}
