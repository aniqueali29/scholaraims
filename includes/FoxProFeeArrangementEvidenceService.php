<?php
declare(strict_types=1);

/**
 * Pure classifier for legacy FoxPro annual-fee evidence.
 *
 * Database and DBF access stay in the migration tool. This class only decides
 * what the supplied source/payment evidence proves, so it is deterministic and
 * easy to test without touching financial records.
 */
final class FoxProFeeArrangementEvidenceService {
    private const YEAR_SLOTS = [
        1 => [1, 2, 3, 10, 13, 14],
        2 => [4, 5, 6, 11],
        3 => [7, 8, 9, 12],
    ];

    public function analyze(array $record, int $academicYear, array $importedSlots): array {
        if (!isset(self::YEAR_SLOTS[$academicYear])) {
            return $this->invalid('Academic year must be between 1 and 3.');
        }

        $contract = $this->money($record["AMOUNTA{$academicYear}"] ?? 0);
        $refund = $this->money($record["RET_AMOUN{$academicYear}"] ?? 0);
        if ($contract <= 0) {
            return $this->invalid("FoxPro AMOUNTA{$academicYear} is empty or zero.");
        }

        $sourceSlots = [];
        foreach (self::YEAR_SLOTS[$academicYear] as $slot) {
            $amount = $this->money($record["AMOUNT{$slot}"] ?? 0);
            $voucher = trim((string)($record["V_NO{$slot}"] ?? ''));
            $paidFlag = $this->truthy($record["AM{$slot}"] ?? '');
            if ($amount <= 0 || (!$paidFlag && $voucher === '')) {
                continue;
            }
            $sourceSlots[$slot] = [
                'amount' => $amount,
                'voucher' => $voucher,
                'due_date' => $this->dateValue($record["DATE{$slot}"] ?? ''),
                'paid_date' => $this->dateValue($record["DA{$slot}"] ?? ''),
            ];
        }

        $errors = [];
        $importedTotal = 0.0;
        foreach ($sourceSlots as $slot => $source) {
            $matches = $importedSlots[$slot] ?? [];
            if (count($matches) !== 1) {
                $errors[] = "Installment {$slot} has " . count($matches) . ' imported captured-payment matches; expected exactly one.';
                continue;
            }
            $match = $matches[0];
            $amount = $this->money($match['amount'] ?? 0);
            if (($match['status'] ?? '') !== 'captured') {
                $errors[] = "Installment {$slot} import is not captured.";
            }
            if (abs($amount - $source['amount']) > 0.009) {
                $errors[] = "Installment {$slot} amount differs between FoxPro and ScholarAIMS.";
            }
            if ((int)($match['academic_year_no'] ?? 0) !== $academicYear) {
                $errors[] = "Installment {$slot} is linked to academic year " . (int)($match['academic_year_no'] ?? 0) . " instead of {$academicYear}.";
            }
            $importedTotal += $amount;
        }
        $yearSlots = array_fill_keys(self::YEAR_SLOTS[$academicYear], true);
        foreach ($importedSlots as $slot => $matches) {
            if (!isset($yearSlots[(int)$slot])) continue;
            if (!isset($sourceSlots[(int)$slot]) && $matches) {
                $errors[] = "ScholarAIMS has imported installment {$slot}, but the matching FoxPro paid slot is absent.";
            }
        }

        $paid = $this->money(array_sum(array_column($sourceSlots, 'amount')));
        $balance = $this->money($contract - $paid - $refund);
        if ($paid + $refund > $contract + 0.009) {
            $errors[] = 'FoxPro paid/refund evidence exceeds the annual contract.';
        }
        if (abs($importedTotal - $paid) > 0.009) {
            $errors[] = 'Imported captured total does not match the FoxPro paid-slot total.';
        }

        $slotAmounts = array_column($sourceSlots, 'amount');
        [$recurring, $repeatCount] = $this->mode($slotAmounts);
        $remark = trim((string)($record['REM'] ?? ''));
        $concession = trim((string)($record['CONCESSION'] ?? ''));
        $hasConcession = $concession !== '' && strcasecmp($concession, 'none') !== 0;

        $classification = 'contract_only';
        $decision = null;
        $scheduleProven = false;
        if (!$errors && abs($balance) <= 0.009 && abs($refund) > 0.009) {
            $classification = 'verified_closed_with_refund';
        } elseif (!$errors && abs($balance) <= 0.009) {
            $classification = count($sourceSlots) <= 1 ? 'verified_closed_one_time' : 'verified_closed_installments';
            $decision = count($sourceSlots) <= 1 ? 'one_time' : 'installments';
            $scheduleProven = true;
        } elseif (!$errors && $balance > 0.009 && count($sourceSlots) >= 2 && $repeatCount >= 2) {
            $classification = 'verified_open_installment_pattern';
            $decision = 'installments';
            $scheduleProven = true;
        } elseif (!$errors && $balance > 0.009 && preg_match('/\binstal+l?ment\b/i', $remark)) {
            $classification = 'verified_open_installment_remark';
            $decision = 'installments';
        } elseif (!$errors && $balance > 0.009 && $sourceSlots) {
            $classification = 'verified_contract_arrangement_unknown';
        } elseif (!$errors && $balance > 0.009) {
            $classification = 'verified_contract_no_payment_pattern';
        }

        return [
            'valid' => !$errors,
            'classification' => $errors ? 'import_mismatch' : $classification,
            'proposed_decision' => $errors ? null : $decision,
            'contract_amount' => $contract,
            'source_paid_total' => $paid,
            'imported_paid_total' => $this->money($importedTotal),
            'refund_total' => $refund,
            'outstanding_amount' => max(0.0, $balance),
            'source_paid_slot_count' => count($sourceSlots),
            'source_paid_slots' => array_keys($sourceSlots),
            'recurring_amount' => $repeatCount >= 2 ? $recurring : null,
            'recurring_evidence_count' => $repeatCount,
            'schedule_proven' => $scheduleProven,
            'has_source_concession' => $hasConcession,
            'source_concession' => $concession,
            'source_remark' => $remark,
            'errors' => $errors,
        ];
    }

    private function invalid(string $error): array {
        return [
            'valid' => false,
            'classification' => 'invalid_source',
            'proposed_decision' => null,
            'contract_amount' => 0.0,
            'source_paid_total' => 0.0,
            'imported_paid_total' => 0.0,
            'refund_total' => 0.0,
            'outstanding_amount' => 0.0,
            'source_paid_slot_count' => 0,
            'source_paid_slots' => [],
            'recurring_amount' => null,
            'recurring_evidence_count' => 0,
            'schedule_proven' => false,
            'has_source_concession' => false,
            'source_concession' => '',
            'source_remark' => '',
            'errors' => [$error],
        ];
    }

    private function truthy(mixed $value): bool {
        return in_array(strtoupper(trim((string)$value)), ['T', 'Y', '1', '.T.'], true);
    }

    private function money(mixed $value): float {
        return round((float)$value, 2);
    }

    private function dateValue(mixed $value): ?string {
        $value = preg_replace('/\D/', '', trim((string)$value));
        if (strlen($value) !== 8 || $value === '00000000') return null;
        return substr($value, 0, 4) . '-' . substr($value, 4, 2) . '-' . substr($value, 6, 2);
    }

    private function mode(array $amounts): array {
        if (!$amounts) return [null, 0];
        $counts = [];
        foreach ($amounts as $amount) {
            $key = number_format((float)$amount, 2, '.', '');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        arsort($counts, SORT_NUMERIC);
        $amount = (float)array_key_first($counts);
        return [$amount, (int)reset($counts)];
    }
}
