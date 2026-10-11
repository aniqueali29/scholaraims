<?php

/**
 * Read-only integrity checks for the fee invoice ledger.
 *
 * This service deliberately contains no mutation methods. It is intended for
 * CLI diagnostics before invoice-generation paths are consolidated.
 */
class InvoiceIntegrityAuditService
{
    private mysqli $conn;
    private ?int $institutionId;

    public function __construct(mysqli $conn, ?int $institutionId = null)
    {
        $this->conn = $conn;
        $this->institutionId = ($institutionId !== null && $institutionId > 0)
            ? $institutionId
            : null;
    }

    /**
     * @return array{scope: array<string, mixed>, snapshot: array<string, mixed>, checks: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    public function run(int $sampleLimit = 10): array
    {
        $sampleLimit = max(1, min(100, $sampleLimit));
        $checks = [];

        foreach ($this->definitions() as $definition) {
            $checks[] = $this->runCheck($definition, $sampleLimit);
        }

        $summary = ['pass' => 0, 'warn' => 0, 'fail' => 0];
        foreach ($checks as $check) {
            $summary[$check['result']]++;
        }

        return [
            'scope' => [
                'institution_id' => $this->institutionId,
                'mode' => 'read_only',
                'generated_at' => date(DATE_ATOM),
            ],
            'snapshot' => $this->snapshot(),
            'checks' => $checks,
            'summary' => $summary,
        ];
    }

    /**
     * Builds a read-only payment reconciliation proposal. High-confidence
     * proposals are limited to the verified FoxPro auxiliary collision shape;
     * every other mismatch remains manual review.
     *
     * @return array{scope: array<string, mixed>, rows: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function paymentReconciliationReview(int $limit = 500): array
    {
        $limit = max(1, min(5000, $limit));
        $scope = $this->institutionId === null ? '' : ' AND fi.institution_id = ?';
        $params = $this->institutionId === null ? [] : [$this->institutionId];
        $params[] = $limit;

        $rows = $this->fetchAll(
            "SELECT fi.id AS invoice_id, fi.institution_id, fi.student_id, fi.title,
                    fi.total_amount, fi.paid_amount AS header_paid, fi.status,
                    COALESCE(p.captured, 0) AS captured_paid,
                    COALESCE(p.payment_count, 0) AS payment_count,
                    COALESCE(p.foxpro_aux_count, 0) AS foxpro_aux_count,
                    COALESCE(i.item_count, 0) AS item_count,
                    COALESCE(i.item_amount, 0) AS item_amount,
                    COALESCE(i.item_paid, 0) AS item_paid
             FROM fee_invoices fi
             LEFT JOIN (
                 SELECT institution_id, invoice_id,
                        SUM(CASE WHEN status = 'captured' THEN amount ELSE 0 END) AS captured,
                        SUM(CASE WHEN status = 'captured' THEN 1 ELSE 0 END) AS payment_count,
                        SUM(CASE WHEN status = 'captured' AND transaction_ref LIKE 'OF1-P-%' THEN 1 ELSE 0 END) AS foxpro_aux_count
                 FROM fee_payments
                 GROUP BY institution_id, invoice_id
             ) p ON p.invoice_id = fi.id AND p.institution_id = fi.institution_id
             LEFT JOIN (
                 SELECT institution_id, invoice_id, COUNT(*) AS item_count,
                        SUM(amount) AS item_amount, SUM(paid_amount) AS item_paid
                 FROM fee_invoice_items
                 GROUP BY institution_id, invoice_id
             ) i ON i.invoice_id = fi.id AND i.institution_id = fi.institution_id
             WHERE ABS(fi.paid_amount - COALESCE(p.captured, 0)) > 0.009{$scope}
             ORDER BY fi.institution_id, fi.id
             LIMIT ?",
            $params
        );

        $summary = [
            'mismatched_invoices' => count($rows),
            'high_confidence_proposals' => 0,
            'manual_review' => 0,
            'current_header_paid' => 0.0,
            'captured_payment_total' => 0.0,
            'net_difference' => 0.0,
            'proposed_current_total' => 0.0,
            'proposed_corrected_total' => 0.0,
            'proposed_total_change' => 0.0,
            'proposed_paid_change' => 0.0,
        ];

        foreach ($rows as &$row) {
            $invoiceTotal = (float)$row['total_amount'];
            $headerPaid = (float)$row['header_paid'];
            $capturedPaid = (float)$row['captured_paid'];
            $paymentCount = (int)$row['payment_count'];
            $foxproAuxCount = (int)$row['foxpro_aux_count'];
            $itemCount = (int)$row['item_count'];

            $isVerifiedFoxProCollision = $capturedPaid > $headerPaid
                && $paymentCount >= 2
                && $foxproAuxCount === $paymentCount
                && $itemCount === 1;

            if ($isVerifiedFoxProCollision) {
                $row['classification'] = 'foxpro_auxiliary_invoice_collision';
                $row['confidence'] = 'high';
                $row['proposed_total'] = round($capturedPaid, 2);
                $row['proposed_paid'] = round($capturedPaid, 2);
                $row['proposed_status'] = 'paid';
                $row['proposed_item_amount'] = round($capturedPaid, 2);
                $row['proposed_item_paid'] = round($capturedPaid, 2);
                $row['reason'] = 'Multiple distinct OF1 FoxPro receipts were attached to one same-day auxiliary invoice while its header retained only one receipt amount.';
                $summary['high_confidence_proposals']++;
                $summary['proposed_current_total'] += $invoiceTotal;
                $summary['proposed_corrected_total'] += $capturedPaid;
                $summary['proposed_paid_change'] += $capturedPaid - $headerPaid;
            } else {
                $row['classification'] = $capturedPaid <= 0 && $headerPaid > 0
                    ? 'paid_header_without_captured_payment'
                    : 'unclassified_payment_mismatch';
                $row['confidence'] = 'manual_review';
                $row['proposed_total'] = null;
                $row['proposed_paid'] = null;
                $row['proposed_status'] = null;
                $row['proposed_item_amount'] = null;
                $row['proposed_item_paid'] = null;
                $row['reason'] = 'The stored evidence is insufficient for an automatic correction.';
                $summary['manual_review']++;
            }

            $row['invoice_id'] = (int)$row['invoice_id'];
            $row['institution_id'] = (int)$row['institution_id'];
            $row['student_id'] = (int)$row['student_id'];
            $row['total_amount'] = $invoiceTotal;
            $row['header_paid'] = $headerPaid;
            $row['captured_paid'] = $capturedPaid;
            $row['payment_count'] = $paymentCount;
            $row['foxpro_aux_count'] = $foxproAuxCount;
            $row['item_count'] = $itemCount;
            $row['item_amount'] = (float)$row['item_amount'];
            $row['item_paid'] = (float)$row['item_paid'];

            $summary['current_header_paid'] += $headerPaid;
            $summary['captured_payment_total'] += $capturedPaid;
        }
        unset($row);

        $summary['current_header_paid'] = round($summary['current_header_paid'], 2);
        $summary['captured_payment_total'] = round($summary['captured_payment_total'], 2);
        $summary['net_difference'] = round(
            $summary['captured_payment_total'] - $summary['current_header_paid'],
            2
        );
        $summary['proposed_current_total'] = round($summary['proposed_current_total'], 2);
        $summary['proposed_corrected_total'] = round($summary['proposed_corrected_total'], 2);
        $summary['proposed_total_change'] = round(
            $summary['proposed_corrected_total'] - $summary['proposed_current_total'],
            2
        );
        $summary['proposed_paid_change'] = round($summary['proposed_paid_change'], 2);

        return [
            'scope' => [
                'institution_id' => $this->institutionId,
                'mode' => 'read_only_proposal',
                'generated_at' => date(DATE_ATOM),
            ],
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        $scope = " WHERE fi.status NOT IN ('cancelled', 'exempted')";
        if ($this->institutionId !== null) {
            $scope .= ' AND fi.institution_id = ?';
        }
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS invoice_count,
                    COUNT(DISTINCT fi.student_id) AS student_count,
                    COALESCE(SUM(fi.total_amount), 0) AS invoice_total,
                    COALESCE(SUM(fi.paid_amount), 0) AS header_paid_total,
                    COALESCE(SUM(GREATEST(fi.total_amount - fi.paid_amount, 0)), 0) AS open_balance
             FROM fee_invoices fi{$scope}",
            $this->institutionId === null ? [] : [$this->institutionId]
        );

        $paymentScope = $this->institutionId === null ? '' : ' AND fp.institution_id = ?';
        $payments = $this->fetchOne(
            "SELECT COALESCE(SUM(fp.amount), 0) AS captured_payment_total
             FROM fee_payments fp
             JOIN fee_invoices fi
               ON fi.id = fp.invoice_id
              AND fi.institution_id = fp.institution_id
              AND fi.status NOT IN ('cancelled', 'exempted')
             WHERE fp.status = 'captured'{$paymentScope}",
            $this->institutionId === null ? [] : [$this->institutionId]
        );

        return [
            'invoice_count' => (int)($row['invoice_count'] ?? 0),
            'students_with_invoices' => (int)($row['student_count'] ?? 0),
            'invoice_total' => (float)($row['invoice_total'] ?? 0),
            'header_paid_total' => (float)($row['header_paid_total'] ?? 0),
            'captured_payment_total' => (float)($payments['captured_payment_total'] ?? 0),
            'open_balance' => (float)($row['open_balance'] ?? 0),
        ];
    }

    /**
     * Each base query returns: record_id, institution_id, detail, delta.
     * No query in this list mutates data.
     *
     * @return array<int, array<string, string>>
     */
    private function definitions(): array
    {
        return [
            [
                'code' => 'orphan_invoice_student',
                'label' => 'Invoices linked to a missing or cross-tenant student',
                'severity' => 'fail',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('student_id=', fi.student_id) AS detail, 0 AS delta
                          FROM fee_invoices fi
                          LEFT JOIN students s ON s.id = fi.student_id
                              AND s.institution_id = fi.institution_id
                          WHERE s.id IS NULL",
            ],
            [
                'code' => 'orphan_payment_invoice',
                'label' => 'Payments linked to a missing or cross-tenant invoice',
                'severity' => 'fail',
                'sql' => "SELECT fp.id AS record_id, fp.institution_id,
                                 CONCAT('invoice_id=', fp.invoice_id) AS detail, fp.amount AS delta
                          FROM fee_payments fp
                          LEFT JOIN fee_invoices fi ON fi.id = fp.invoice_id
                              AND fi.institution_id = fp.institution_id
                          WHERE fi.id IS NULL",
            ],
            [
                'code' => 'payment_student_mismatch',
                'label' => 'Payment student differs from invoice student',
                'severity' => 'fail',
                'sql' => "SELECT fp.id AS record_id, fp.institution_id,
                                 CONCAT('invoice_id=', fp.invoice_id, ', payment_student=', COALESCE(fp.student_id, 0), ', invoice_student=', fi.student_id) AS detail,
                                 fp.amount AS delta
                          FROM fee_payments fp
                          JOIN fee_invoices fi ON fi.id = fp.invoice_id
                              AND fi.institution_id = fp.institution_id
                          WHERE fp.student_id IS NOT NULL
                            AND fp.student_id <> fi.student_id",
            ],
            [
                'code' => 'header_payment_mismatch',
                'label' => 'Invoice paid amount differs from captured payments',
                'severity' => 'fail',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('header=', FORMAT(fi.paid_amount, 2), ', captured=', FORMAT(COALESCE(p.captured, 0), 2)) AS detail,
                                 ABS(fi.paid_amount - COALESCE(p.captured, 0)) AS delta
                          FROM fee_invoices fi
                          LEFT JOIN (
                              SELECT institution_id, invoice_id,
                                     SUM(CASE WHEN status = 'captured' THEN amount ELSE 0 END) AS captured
                              FROM fee_payments
                              GROUP BY institution_id, invoice_id
                          ) p ON p.invoice_id = fi.id AND p.institution_id = fi.institution_id
                          WHERE ABS(fi.paid_amount - COALESCE(p.captured, 0)) > 0.009",
            ],
            [
                'code' => 'status_math_mismatch',
                'label' => 'Invoice status disagrees with its financial amounts',
                'severity' => 'fail',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('status=', fi.status, ', total=', FORMAT(fi.total_amount, 2), ', paid=', FORMAT(fi.paid_amount, 2)) AS detail,
                                 ABS(fi.total_amount - fi.paid_amount) AS delta
                          FROM fee_invoices fi
                          WHERE fi.status NOT IN ('cancelled', 'exempted')
                            AND (
                                (fi.status = 'paid' AND fi.paid_amount + 0.009 < fi.total_amount)
                                OR (fi.status = 'partial' AND (fi.paid_amount <= 0 OR fi.paid_amount + 0.009 >= fi.total_amount))
                                OR (fi.status IN ('unpaid', 'overdue') AND fi.paid_amount > 0.009)
                            )",
            ],
            [
                'code' => 'overdue_status_mismatch',
                'label' => 'Invoice due-date status is inconsistent',
                'severity' => 'warn',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('status=', fi.status, ', due_date=', fi.due_date) AS detail,
                                 GREATEST(fi.total_amount - fi.paid_amount, 0) AS delta
                          FROM fee_invoices fi
                          WHERE fi.paid_amount <= 0.009
                            AND (
                                (fi.status = 'unpaid' AND fi.due_date < CURDATE())
                                OR (fi.status = 'overdue' AND (fi.due_date IS NULL OR fi.due_date >= CURDATE()))
                            )",
            ],
            [
                'code' => 'header_overpaid',
                'label' => 'Invoice header paid amount exceeds total amount',
                'severity' => 'fail',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('total=', FORMAT(fi.total_amount, 2), ', paid=', FORMAT(fi.paid_amount, 2)) AS detail,
                                 fi.paid_amount - fi.total_amount AS delta
                          FROM fee_invoices fi
                          WHERE fi.status NOT IN ('cancelled', 'exempted')
                            AND fi.paid_amount - fi.total_amount > 0.009",
            ],
            [
                'code' => 'missing_invoice_items',
                'label' => 'Invoices without line-item classification',
                'severity' => 'warn',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('fee_plan_id=', COALESCE(fi.fee_plan_id, 0)) AS detail,
                                 fi.total_amount AS delta
                          FROM fee_invoices fi
                          LEFT JOIN fee_invoice_items fii ON fii.invoice_id = fi.id
                              AND fii.institution_id = fi.institution_id
                          WHERE fii.id IS NULL",
            ],
            [
                'code' => 'item_total_mismatch',
                'label' => 'Invoice total differs from net line-item total',
                'severity' => 'warn',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('header=', FORMAT(fi.total_amount, 2), ', item_net=', FORMAT(i.item_net, 2)) AS detail,
                                 ABS(fi.total_amount - i.item_net) AS delta
                          FROM fee_invoices fi
                          JOIN (
                              SELECT institution_id, invoice_id,
                                     SUM(amount - discount_amount) AS item_net
                              FROM fee_invoice_items
                              GROUP BY institution_id, invoice_id
                          ) i ON i.invoice_id = fi.id AND i.institution_id = fi.institution_id
                          WHERE ABS(fi.total_amount - i.item_net) > 0.009",
            ],
            [
                'code' => 'item_paid_mismatch',
                'label' => 'Invoice paid amount differs from line-item paid total',
                'severity' => 'warn',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('header=', FORMAT(fi.paid_amount, 2), ', item_paid=', FORMAT(i.item_paid, 2)) AS detail,
                                 ABS(fi.paid_amount - i.item_paid) AS delta
                          FROM fee_invoices fi
                          JOIN (
                              SELECT institution_id, invoice_id, SUM(paid_amount) AS item_paid
                              FROM fee_invoice_items
                              GROUP BY institution_id, invoice_id
                          ) i ON i.invoice_id = fi.id AND i.institution_id = fi.institution_id
                          WHERE ABS(fi.paid_amount - i.item_paid) > 0.009",
            ],
            [
                'code' => 'item_discount_mismatch',
                'label' => 'Invoice discount differs from line-item discount total',
                'severity' => 'warn',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('header=', FORMAT(fi.discount_amount, 2), ', item_discount=', FORMAT(i.item_discount, 2)) AS detail,
                                 ABS(fi.discount_amount - i.item_discount) AS delta
                          FROM fee_invoices fi
                          JOIN (
                              SELECT institution_id, invoice_id, SUM(discount_amount) AS item_discount
                              FROM fee_invoice_items
                              GROUP BY institution_id, invoice_id
                          ) i ON i.invoice_id = fi.id AND i.institution_id = fi.institution_id
                          WHERE ABS(fi.discount_amount - i.item_discount) > 0.009",
            ],
            [
                'code' => 'plan_invoice_without_assignment',
                'label' => 'Package invoice has no matching fee-plan assignment',
                'severity' => 'warn',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('student_id=', fi.student_id, ', fee_plan_id=', fi.fee_plan_id) AS detail,
                                 fi.total_amount AS delta
                          FROM fee_invoices fi
                          LEFT JOIN student_fee_plan_assignments sfpa
                            ON sfpa.institution_id = fi.institution_id
                           AND sfpa.student_id = fi.student_id
                           AND sfpa.fee_plan_id = fi.fee_plan_id
                          WHERE fi.fee_plan_id IS NOT NULL
                            AND fi.status NOT IN ('cancelled', 'exempted')
                            AND sfpa.id IS NULL",
            ],
            [
                'code' => 'broken_installment_group',
                'label' => 'Installment group count or numbering is incomplete',
                'severity' => 'fail',
                'sql' => "SELECT MIN(fi.id) AS record_id, fi.institution_id,
                                 CONCAT('group_id=', fi.installment_group_id, ', rows=', COUNT(*), ', expected=', MAX(fi.installment_count)) AS detail,
                                 ABS(COUNT(*) - MAX(fi.installment_count)) AS delta
                          FROM fee_invoices fi
                          WHERE fi.installment_group_id IS NOT NULL
                          GROUP BY fi.institution_id, fi.installment_group_id
                          HAVING COUNT(*) <> MAX(fi.installment_count)
                              OR MIN(fi.installment_no) <> 1
                              OR MAX(fi.installment_no) <> MAX(fi.installment_count)
                              OR COUNT(DISTINCT fi.installment_no) <> COUNT(*)",
            ],
            [
                'code' => 'duplicate_package_slot',
                'label' => 'Multiple active invoices occupy the same package installment slot',
                'severity' => 'fail',
                'sql' => "SELECT MIN(fi.id) AS record_id, fi.institution_id,
                                 CONCAT('student_id=', fi.student_id, ', plan=', fi.fee_plan_id, ', year=', COALESCE(fi.academic_year_no, 0), ', installment=', COALESCE(fi.installment_no, 0), ', rows=', COUNT(*)) AS detail,
                                 SUM(fi.total_amount) AS delta
                          FROM fee_invoices fi
                          WHERE fi.fee_plan_id IS NOT NULL
                            AND fi.status NOT IN ('cancelled', 'exempted')
                          GROUP BY fi.institution_id, fi.student_id, fi.fee_plan_id,
                                   COALESCE(fi.academic_year_no, 0), COALESCE(fi.installment_no, 0)
                          HAVING COUNT(*) > 1",
            ],
            [
                'code' => 'package_assignment_billing_mismatch',
                'label' => 'Issued package gross exceeds the active assigned package',
                'severity' => 'warn',
                'sql' => "SELECT expected.assignment_id AS record_id, expected.institution_id,
                                 CONCAT(
                                     'student_id=', expected.student_id,
                                     ', plan=', expected.fee_plan_id,
                                     ', expected_gross=', FORMAT(expected.expected_gross, 2),
                                     ', invoiced_gross=', FORMAT(COALESCE(actual.invoiced_gross, 0), 2),
                                     ', package_payable=', FORMAT(COALESCE(actual.package_payable, 0), 2),
                                     ', captured=', FORMAT(COALESCE(actual.captured_paid, 0), 2),
                                     ', remaining=', FORMAT(GREATEST(COALESCE(actual.package_payable, 0) - COALESCE(actual.captured_paid, 0), 0), 2)
                                 ) AS detail,
                                 ABS(expected.expected_gross - COALESCE(actual.invoiced_gross, 0)) AS delta
                          FROM (
                              SELECT MIN(a.id) AS assignment_id, a.institution_id, a.session_id,
                                     a.student_id, GROUP_CONCAT(DISTINCT a.fee_plan_id ORDER BY a.fee_plan_id) AS fee_plan_id,
                                     COALESCE(SUM(pi.amount), 0) AS expected_gross
                              FROM student_fee_plan_assignments a
                              LEFT JOIN fee_plan_items pi
                                ON pi.plan_id = a.fee_plan_id
                               AND (a.academic_year_no IS NULL OR pi.academic_year_no IS NULL OR pi.academic_year_no = a.academic_year_no)
                              WHERE a.status = 'active'
                              GROUP BY a.institution_id, a.session_id, a.student_id
                          ) expected
                          JOIN (
                              SELECT package_invoice.institution_id, package_invoice.session_id, package_invoice.student_id,
                                     COALESCE(SUM(items.invoice_gross), 0) AS invoiced_gross,
                                     COALESCE(SUM(package_invoice.total_amount), 0) AS package_payable,
                                     COALESCE(SUM(payments.captured_paid), 0) AS captured_paid,
                                     SUM(package_invoice.is_modern) AS modern_invoice_count
                              FROM (
                                  SELECT DISTINCT fi.id, fi.institution_id, fi.session_id, fi.student_id, fi.total_amount, 1 AS is_modern
                                  FROM fee_invoices fi
                                  JOIN student_fee_plan_assignments linked_assignment
                                    ON linked_assignment.institution_id = fi.institution_id
                                   AND linked_assignment.student_id = fi.student_id
                                   AND (linked_assignment.session_id <=> fi.session_id)
                                   AND linked_assignment.fee_plan_id = fi.fee_plan_id
                                   AND linked_assignment.status = 'active'
                                   AND (linked_assignment.academic_year_no IS NULL OR fi.academic_year_no IS NULL OR linked_assignment.academic_year_no = fi.academic_year_no)
                                  WHERE fi.status NOT IN ('cancelled', 'exempted')
                                  UNION ALL
                                  SELECT fi.id, fi.institution_id, fi.session_id, fi.student_id, fi.total_amount, 0 AS is_modern
                                  FROM fee_invoices fi
                                  WHERE fi.fee_plan_id IS NULL
                                    AND fi.status NOT IN ('cancelled', 'exempted')
                                    AND fi.title REGEXP '^[0-9]+(st|nd|rd|th)[[:space:]]+Year[[:space:]]*-[[:space:]]*(Admission[[:space:]]*&[[:space:]]*Tuition([[:space:]]+Fee)?|Fee[[:space:]]+Package|([0-9]+(st|nd|rd|th)[[:space:]]+)?Installment|Outstanding[[:space:]]+Package[[:space:]]+Balance)$'
                              ) package_invoice
                              LEFT JOIN (
                                  SELECT institution_id, invoice_id, SUM(amount) AS invoice_gross
                                  FROM fee_invoice_items
                                  GROUP BY institution_id, invoice_id
                              ) items ON items.institution_id = package_invoice.institution_id AND items.invoice_id = package_invoice.id
                              LEFT JOIN (
                                  SELECT institution_id, invoice_id,
                                         SUM(CASE WHEN status = 'captured' THEN amount ELSE 0 END) AS captured_paid
                                  FROM fee_payments
                                  GROUP BY institution_id, invoice_id
                              ) payments ON payments.institution_id = package_invoice.institution_id AND payments.invoice_id = package_invoice.id
                              GROUP BY package_invoice.institution_id, package_invoice.session_id, package_invoice.student_id
                              HAVING SUM(package_invoice.is_modern) > 0
                          ) actual
                            ON actual.institution_id = expected.institution_id
                           AND actual.student_id = expected.student_id
                           AND (actual.session_id <=> expected.session_id)
                          WHERE COALESCE(actual.invoiced_gross, 0) - expected.expected_gross > 0.009",
            ],
            [
                'code' => 'standalone_package_item_leakage',
                'label' => 'Standalone invoice contains fee-package line items',
                'severity' => 'fail',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 CONCAT('student_id=', fi.student_id, ', package_items=', COUNT(*), ', title=', fi.title) AS detail,
                                 SUM(fii.amount) AS delta
                          FROM fee_invoices fi
                          JOIN fee_invoice_items fii
                            ON fii.institution_id = fi.institution_id AND fii.invoice_id = fi.id
                          WHERE fi.fee_plan_id IS NULL
                            AND fii.fee_plan_item_id IS NOT NULL
                            AND fii.fee_assignment_id IS NULL
                            AND fi.status NOT IN ('cancelled', 'exempted')
                          GROUP BY fi.id, fi.institution_id, fi.student_id, fi.title",
            ],
            [
                'code' => 'missing_session',
                'label' => 'Invoices without an academic session',
                'severity' => 'warn',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 'session_id=NULL' AS detail, fi.total_amount AS delta
                          FROM fee_invoices fi
                          WHERE fi.session_id IS NULL",
            ],
            [
                'code' => 'missing_token',
                'label' => 'Invoices without a verification token',
                'severity' => 'warn',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 'token missing' AS detail, fi.total_amount AS delta
                          FROM fee_invoices fi
                          WHERE fi.token IS NULL OR fi.token = ''",
            ],
            [
                'code' => 'missing_consumer_number',
                'label' => 'Invoices without a consumer/voucher number',
                'severity' => 'warn',
                'sql' => "SELECT fi.id AS record_id, fi.institution_id,
                                 'consumer_number missing' AS detail, fi.total_amount AS delta
                          FROM fee_invoices fi
                          WHERE fi.consumer_number IS NULL OR fi.consumer_number = ''",
            ],
        ];
    }

    /** @param array<string, string> $definition @return array<string, mixed> */
    private function runCheck(array $definition, int $sampleLimit): array
    {
        $where = $this->institutionId === null ? '' : ' WHERE audit_rows.institution_id = ?';
        $params = $this->institutionId === null ? [] : [$this->institutionId];
        $baseSql = $definition['sql'];

        $totals = $this->fetchOne(
            "SELECT COUNT(*) AS issue_count, COALESCE(SUM(ABS(audit_rows.delta)), 0) AS amount_delta
             FROM ({$baseSql}) audit_rows{$where}",
            $params
        );

        $samples = $this->fetchAll(
            "SELECT audit_rows.record_id, audit_rows.institution_id, audit_rows.detail,
                    audit_rows.delta
             FROM ({$baseSql}) audit_rows{$where}
             ORDER BY audit_rows.institution_id, audit_rows.record_id
             LIMIT ?",
            array_merge($params, [$sampleLimit])
        );

        $count = (int)($totals['issue_count'] ?? 0);
        return [
            'code' => $definition['code'],
            'label' => $definition['label'],
            'severity' => $definition['severity'],
            'result' => $count === 0 ? 'pass' : $definition['severity'],
            'count' => $count,
            'amount_delta' => (float)($totals['amount_delta'] ?? 0),
            'samples' => array_map(static fn(array $row): array => [
                'record_id' => (int)$row['record_id'],
                'institution_id' => (int)$row['institution_id'],
                'detail' => (string)$row['detail'],
                'delta' => (float)$row['delta'],
            ], $samples),
        ];
    }

    /** @param array<int, int> $params @return array<string, mixed> */
    private function fetchOne(string $sql, array $params): array
    {
        $rows = $this->fetchAll($sql, $params);
        return $rows[0] ?? [];
    }

    /** @param array<int, int> $params @return array<int, array<string, mixed>> */
    private function fetchAll(string $sql, array $params): array
    {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Invoice audit query could not be prepared: ' . $this->conn->error);
        }
        if ($params !== []) {
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
        }
        if (!$stmt->execute()) {
            $message = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Invoice audit query failed: ' . $message);
        }
        $result = $stmt->get_result();
        $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $rows;
    }
}
