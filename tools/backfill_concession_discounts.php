<?php
/**
 * ScholarAIMS — Concession Discount Audit & Backfill Tool
 *
 * Audits and backfills missing discount_amount and discount_reason on fee_invoices
 * and fee_invoice_items for students with active admission concessions
 * (Quarter, Half, Full freeships).
 *
 * Safety Invariants:
 * 1. Preserves tenant scoping with institution_id fail-closed.
 * 2. Only processes students with active, latest student_admissions records.
 * 3. Strictly aligns fee_invoices.session_id with student_admissions.academic_session_id.
 * 4. Derives tuition base SOLELY from the actual invoice's persisted fee_invoice_items.
 *    If fee_plan_id is used, joins through fee_invoice_items.fee_plan_item_id and ONLY
 *    uses items present on that specific invoice (strictly protecting year-filtered,
 *    direct-entry, and selected-item invoices).
 * 5. Never infers from current active fee plan assignments or arbitrary hardcoded fallbacks.
 *    Any invoice where gross/discount cannot be unambiguously derived from its own items
 *    is marked "manual review".
 * 6. In apply mode, ONLY applies updates to "derivable" candidates; "manual review" candidates are skipped.
 * 7. When updating item amounts, detects whether item amount is currently net or gross
 *    to prevent double-incrementing gross amounts.
 * 8. Updates invoices with concurrency & stale-overwrite protection:
 *    WHERE id = ? AND institution_id = ? AND (discount_amount IS NULL OR discount_amount <= 0.001).
 * 9. Never alters cash receipts (paid_amount).
 * 10. Never alters net payable invoice total_amount (which is already net).
 * 11. Defaults to safe dry-run mode unless --apply is explicitly specified.
 *
 * Usage:
 *   php tools/backfill_concession_discounts.php [--dry-run] [--apply] [--institution-id=1] [--session-id=3] [--roll-no=26-ET-58] [--limit=50]
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/../includes/FeeCatalogService.php';

$options = getopt('', [
    'dry-run',
    'apply',
    'institution-id::',
    'session-id::',
    'roll-no::',
    'limit::',
    'help'
]);

if (isset($options['help'])) {
    echo "Usage: php tools/backfill_concession_discounts.php [options]\n";
    echo "Options:\n";
    echo "  --dry-run             Inspect and calculate proposed discounts without modifying DB (default)\n";
    echo "  --apply               Apply proposed discount backfill to database inside transactions\n";
    echo "  --institution-id=ID   Institution ID (default: 1)\n";
    echo "  --session-id=ID       Limit to specific academic session ID\n";
    echo "  --roll-no=ROLL        Limit to specific student roll number\n";
    echo "  --limit=N             Limit number of students processed (default: unlimited)\n";
    echo "  --help                Show this message\n";
    exit(0);
}

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 1;
$sessionId = isset($options['session-id']) ? (int)$options['session-id'] : null;
$rollFilter = isset($options['roll-no']) ? trim((string)$options['roll-no']) : null;
$limit = isset($options['limit']) ? (int)$options['limit'] : null;
$isApply = isset($options['apply']);

echo "===============================================================================\n";
echo "    ScholarAIMS — Concession Discount Audit & Backfill Tool                    \n";
echo "===============================================================================\n";
echo "Mode:           " . ($isApply ? "APPLY (Live Database Modification)" : "DRY-RUN (Safe Inspection Only)") . "\n";
echo "Institution ID: " . $institutionId . "\n";
if ($sessionId) echo "Session ID:     " . $sessionId . "\n";
if ($rollFilter) echo "Roll Filter:    " . $rollFilter . "\n";
if ($limit) echo "Limit:          " . $limit . " students\n";
echo "Timestamp:      " . date('Y-m-d H:i:s') . "\n";
echo "-------------------------------------------------------------------------------\n\n";

global $conn;

// 1. Build query to identify concession students with active & latest admission protection
$whereClauses = [
    "sa.institution_id = ?",
    "sa.status = 'active'",
    "sa.concession_type IN ('Quarter', 'Half', 'Full')",
    // Latest admission safeguard: ignore superseded or historical non-primary admission records
    "sa.id = (
        SELECT MAX(sa2.id)
        FROM student_admissions sa2
        WHERE sa2.student_id = sa.student_id
          AND sa2.institution_id = sa.institution_id
          AND sa2.status = 'active'
    )"
];
$params = [$institutionId];
$types = "i";

if ($sessionId !== null) {
    $whereClauses[] = "sa.academic_session_id = ?";
    $params[] = $sessionId;
    $types .= "i";
}

if ($rollFilter !== null) {
    $whereClauses[] = "sa.roll_number = ?";
    $params[] = $rollFilter;
    $types .= "s";
}

$whereSql = implode(" AND ", $whereClauses);
$sql = "
    SELECT sa.id as admission_id, sa.student_id, sa.roll_number, sa.concession_type,
           sa.academic_session_id, s.name as student_name, t.code as tech_code, t.name as tech_name
    FROM student_admissions sa
    JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
    LEFT JOIN technologies t ON t.id = sa.technology_id
    WHERE {$whereSql}
    ORDER BY sa.academic_session_id DESC, sa.roll_number ASC
";

if ($limit !== null && $limit > 0) {
    $sql .= " LIMIT " . (int)$limit;
}

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

echo "Found " . count($students) . " students with active latest admission concessions.\n\n";

$derivableCandidates = [];
$manualReviewCandidates = [];
$skippedAlreadyDiscounted = 0;
$skippedNoEligibleInvoice = 0;

foreach ($students as $st) {
    $studentId = (int)$st['student_id'];
    $admissionSessionId = (int)$st['academic_session_id'];
    $roll = $st['roll_number'];
    $concType = $st['concession_type'];

    $rate = match($concType) {
        'Quarter' => 0.25,
        'Half'    => 0.50,
        'Full'    => 0.75,
        default   => 0.0
    };

    // 2. Fetch student's invoices strictly scoped to the student's admission session
    $invStmt = $conn->prepare("
        SELECT fi.id, fi.title, fi.fee_plan_id, fi.session_id, fi.total_amount, fi.discount_amount,
               fi.discount_reason, fi.paid_amount, fi.status, fi.late_fee_amount
        FROM fee_invoices fi
        WHERE fi.student_id = ?
          AND fi.institution_id = ?
          AND fi.session_id = ?
        ORDER BY fi.id ASC
    ");
    $invStmt->bind_param("iii", $studentId, $institutionId, $admissionSessionId);
    $invStmt->execute();
    $invoices = $invStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $invStmt->close();

    // Check if any invoice for this session already has discount
    $alreadyDiscounted = false;
    foreach ($invoices as $inv) {
        if ((float)$inv['discount_amount'] > 0.001) {
            $alreadyDiscounted = true;
            break;
        }
    }
    if ($alreadyDiscounted) {
        $skippedAlreadyDiscounted++;
        continue;
    }

    // Find primary tuition/package invoice
    $targetInvoice = null;
    foreach ($invoices as $inv) {
        $title = $inv['title'];
        if (str_contains($title, 'Admission & Tuition') || str_contains($title, 'Tuition Fee') || str_contains($title, 'Tuition & Related')) {
            $targetInvoice = $inv;
            break;
        }
    }
    if (!$targetInvoice) {
        foreach ($invoices as $inv) {
            $title = $inv['title'];
            if (!str_starts_with($title, 'Auxiliary:') && !str_contains($title, 'Transfer Fee') && !str_contains($title, 'Outstanding Package Balance')) {
                $targetInvoice = $inv;
                break;
            }
        }
    }

    if (!$targetInvoice) {
        $skippedNoEligibleInvoice++;
        continue;
    }

    $invId = (int)$targetInvoice['id'];
    $feePlanId = !empty($targetInvoice['fee_plan_id']) ? (int)$targetInvoice['fee_plan_id'] : null;

    // Check if the plan is a scholarship plan (exempt from policy concession)
    if ($feePlanId !== null) {
        $chkPlanStmt = $conn->prepare("SELECT plan_type FROM fee_plans WHERE id = ? AND institution_id = ?");
        $chkPlanStmt->bind_param("ii", $feePlanId, $institutionId);
        $chkPlanStmt->execute();
        $chkPlanRow = $chkPlanStmt->get_result()->fetch_assoc();
        $chkPlanStmt->close();
        if ($chkPlanRow && strtolower((string)$chkPlanRow['plan_type']) === 'scholarship') {
            $manualReviewCandidates[] = [
                'student'          => $st,
                'target_invoice'   => $targetInvoice,
                'items'            => [],
                'inferred_discount'=> 0.0,
                'discount_reason'  => "{$concType} Freeship concession",
                'tuition_gross'    => 0.0,
                'derivation_note'  => "Invoice fee_plan_id #{$feePlanId} is a scholarship package (exempt from policy concession)"
            ];
            continue;
        }
    }

    // 3. Fetch invoice's actual line items joined with fee_plan_items
    $itStmt = $conn->prepare("
        SELECT fii.id, fii.fee_plan_item_id, fii.fee_head_title, fii.category_type,
               fii.amount, fii.discount_amount, fii.paid_amount,
               fpi.label as plan_item_label, fpi.amount as plan_item_amount
        FROM fee_invoice_items fii
        LEFT JOIN fee_plan_items fpi ON fpi.id = fii.fee_plan_item_id
        WHERE fii.invoice_id = ? AND fii.institution_id = ?
        ORDER BY fii.sort_order ASC, fii.id ASC
    ");
    $itStmt->bind_param("ii", $invId, $institutionId);
    $itStmt->execute();
    $items = $itStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itStmt->close();

    // Invariant: Must derive from actual line items present on this invoice!
    $isDerivable = false;
    $inferredDiscount = 0.0;
    $tuitionGross = 0.0;
    $derivationReason = '';
    $itemAllocations = [];
    $preserveItemAmounts = false;

    if (empty($items)) {
        // Invoice has no line items: cannot verify whether items were filtered, skipped for direct entry, or custom-selected
        $derivationReason = "Invoice #{$invId} has no line items; cannot verify whether plan items were year-filtered or custom-selected";
    } else {
        // Check if items already have an allocated discount
        $existingItemDisc = 0.0;
        foreach ($items as $it) {
            $existingItemDisc += (float)$it['discount_amount'];
        }
        if ($existingItemDisc > 0.001) {
            $inferredDiscount = round($existingItemDisc, 2);
            $tuitionGross = (float)$targetInvoice['total_amount'] + $inferredDiscount;
            $isDerivable = true;
            $preserveItemAmounts = true;
            foreach ($items as $it) {
                $itemDiscount = round((float)$it['discount_amount'], 2);
                if ($itemDiscount > 0.001) {
                    $itemAllocations[] = [
                        'id'       => (int)$it['id'],
                        'base'     => max(0.0, (float)$it['amount']),
                        'discount' => $itemDiscount,
                    ];
                }
            }
            $derivationReason = "Derived from invoice line items existing allocated discount ({$inferredDiscount})";
        } else {
            // Filter to tuition items PRESENT ON THIS INVOICE
            $tuitionItems = array_filter($items, function($it) {
                $cat = strtolower((string)($it['category_type'] ?: ($it['plan_item_category'] ?? '')));
                $title = strtolower((string)($it['fee_head_title'] ?: ($it['plan_item_label'] ?? '')));
                return ($cat === 'tuition_academic' || str_contains($title, 'tuition'));
            });

            if (empty($tuitionItems)) {
                $derivationReason = "Invoice line items do not contain an identifiable tuition fee head";
            } else {
                // Sum tuition base from items present on this invoice
                // Prefer plan_item_amount if linked to fee_plan_items, otherwise item amount
                $tuitionGross = 0.0;
                $hasLinkedPlanItem = false;
                foreach ($tuitionItems as $ti) {
                    $itemBase = 0.0;
                    if (!empty($ti['plan_item_amount']) && (float)$ti['plan_item_amount'] > 0) {
                        $itemBase = (float)$ti['plan_item_amount'];
                        $hasLinkedPlanItem = true;
                    } elseif ((float)$ti['amount'] > 0) {
                        $itemBase = (float)$ti['amount'];
                    }
                    if ($itemBase > 0.001) {
                        $tuitionGross += $itemBase;
                        $itemAllocations[] = [
                            'id'       => (int)$ti['id'],
                            'base'     => $itemBase,
                            'discount' => 0.0,
                        ];
                    }
                }

                if ($hasLinkedPlanItem && $tuitionGross > 0.001) {
                    $inferredDiscount = round($tuitionGross * $rate, 2);
                    $isDerivable = true;
                    $derivationReason = "Derived from " . count($tuitionItems) . " tuition item(s) present on invoice joined via fee_plan_item_id (tuition gross {$tuitionGross})";
                } elseif (!$hasLinkedPlanItem) {
                    // Line items have no fee_plan_item_id linkage; cannot safely verify item package boundaries
                    $derivationReason = "Invoice line items lack fee_plan_item_id linkage; requires manual review";
                } else {
                    $derivationReason = "Invoice tuition line items have zero gross amount";
                }
            }
        }
    }

    $candidateRecord = [
        'student'          => $st,
        'target_invoice'   => $targetInvoice,
        'items'            => $items,
        'item_allocations' => $itemAllocations,
        'preserve_item_amounts' => $preserveItemAmounts,
        'inferred_discount'=> $inferredDiscount,
        'discount_reason'  => "{$concType} Freeship concession",
        'tuition_gross'    => $tuitionGross,
        'derivation_note'  => $derivationReason
    ];

    if ($isDerivable && $inferredDiscount > 0.001) {
        $derivableCandidates[] = $candidateRecord;
    } else {
        $manualReviewCandidates[] = $candidateRecord;
    }
}

echo "Audit Findings Summary:\n";
echo "  Derivable Candidates (Safe for Auto-Backfill): " . count($derivableCandidates) . "\n";
echo "  Manual Review Candidates (Excluded from Apply): " . count($manualReviewCandidates) . "\n";
echo "  Skipped (Already has discount):               " . $skippedAlreadyDiscounted . "\n";
echo "  Skipped (No eligible invoice in session):     " . $skippedNoEligibleInvoice . "\n\n";

if (!empty($derivableCandidates)) {
    echo "--- DERIVABLE CANDIDATES (Eligible for Auto-Backfill) ---\n";
    echo sprintf("%-12s | %-7s | %-6s | %-30s | %8s | %8s | %8s | %s\n",
        "Roll No", "Conc", "Inv ID", "Invoice Title", "Current", "Paid", "Proposed", "Derivation Source"
    );
    echo str_repeat("-", 115) . "\n";

    foreach (array_slice($derivableCandidates, 0, 20) as $c) {
        $inv = $c['target_invoice'];
        echo sprintf("%-12s | %-7s | #%-5d | %-30s | %8.2f | %8.2f | %8.2f | %s\n",
            $c['student']['roll_number'],
            $c['student']['concession_type'],
            $inv['id'],
            substr($inv['title'], 0, 30),
            (float)$inv['total_amount'],
            (float)$inv['paid_amount'],
            $c['inferred_discount'],
            substr($c['derivation_note'], 0, 40)
        );
    }
    if (count($derivableCandidates) > 20) {
        echo "... and " . (count($derivableCandidates) - 20) . " more derivable candidates.\n";
    }
    echo "\n";
}

if (!empty($manualReviewCandidates)) {
    echo "--- MANUAL REVIEW CANDIDATES (Requires Manual Staff Inspection) ---\n";
    echo sprintf("%-12s | %-7s | %-6s | %-30s | %8s | %s\n",
        "Roll No", "Conc", "Inv ID", "Invoice Title", "Current", "Reason for Review"
    );
    echo str_repeat("-", 100) . "\n";

    foreach (array_slice($manualReviewCandidates, 0, 15) as $c) {
        $inv = $c['target_invoice'];
        echo sprintf("%-12s | %-7s | #%-5d | %-30s | %8.2f | %s\n",
            $c['student']['roll_number'],
            $c['student']['concession_type'],
            $inv['id'],
            substr($inv['title'], 0, 30),
            (float)$inv['total_amount'],
            $c['derivation_note']
        );
    }
    if (count($manualReviewCandidates) > 15) {
        echo "... and " . (count($manualReviewCandidates) - 15) . " more manual review candidates.\n";
    }
    echo "\n";
}

if (empty($derivableCandidates)) {
    echo "No invoices qualify for automated discount backfill.\n";
    if (!empty($manualReviewCandidates)) {
        echo "Found " . count($manualReviewCandidates) . " candidate(s) requiring manual review.\n";
    }
    exit(0);
}

if (!$isApply) {
    echo "===============================================================================\n";
    echo "DRY-RUN COMPLETE. No database modifications were made.\n";
    echo "Only DERIVABLE candidates (" . count($derivableCandidates) . ") will be updated in apply mode.\n";
    echo "Manual review candidates (" . count($manualReviewCandidates) . ") will be safely skipped.\n";
    echo "To apply these updates, run with the --apply flag:\n";
    echo "  php tools/backfill_concession_discounts.php --apply" . ($sessionId ? " --session-id={$sessionId}" : "") . ($rollFilter ? " --roll-no={$rollFilter}" : "") . "\n";
    echo "===============================================================================\n";
    exit(0);
}

// --- APPLY MODE ---
echo "Executing backfill inside database transaction...\n";

// Concurrency & Stale Overwrite Protection:
// Rechecks that discount_amount has not been populated by another admin or process.
$updInvStmt = $conn->prepare("
    UPDATE fee_invoices
    SET discount_amount = ?, discount_reason = ?
    WHERE id = ?
      AND institution_id = ?
      AND (discount_amount IS NULL OR discount_amount <= 0.001)
");

$updItemWithGrossStmt = $conn->prepare("
    UPDATE fee_invoice_items
    SET amount = amount + ?, discount_amount = ?
    WHERE id = ? AND institution_id = ?
");

$updItemDiscOnlyStmt = $conn->prepare("
    UPDATE fee_invoice_items
    SET discount_amount = ?
    WHERE id = ? AND institution_id = ?
");

$updatedInvoices = 0;
$updatedItems = 0;
$skippedStaleOrLocked = 0;
$skippedAllocationMismatch = 0;

$conn->begin_transaction();
try {
    foreach ($derivableCandidates as $c) {
        $invId = (int)$c['target_invoice']['id'];
        $discount = (float)$c['inferred_discount'];
        $reason = (string)$c['discount_reason'];
        $allocations = $c['item_allocations'] ?? [];
        if (empty($allocations)) {
            $skippedAllocationMismatch++;
            continue;
        }

        $baseSum = (float)array_sum(array_column($allocations, 'base'));
        $allocatedDiscount = 0.0;
        $allocationCount = count($allocations);
        foreach ($allocations as $idx => $allocation) {
            if (!empty($c['preserve_item_amounts'])) {
                $partDiscount = round((float)$allocation['discount'], 2);
            } else {
                $partDiscount = ($idx === $allocationCount - 1)
                    ? round($discount - $allocatedDiscount, 2)
                    : round(($baseSum > 0 ? ((float)$allocation['base'] / $baseSum) : 0.0) * $discount, 2);
            }
            $allocations[$idx]['discount'] = $partDiscount;
            $allocatedDiscount += $partDiscount;
        }
        if (abs($allocatedDiscount - $discount) > 0.01) {
            $skippedAllocationMismatch++;
            continue;
        }

        // 1. Update invoice header with concurrency / stale protection
        $updInvStmt->bind_param("dsii", $discount, $reason, $invId, $institutionId);
        $updInvStmt->execute();

        if ($updInvStmt->affected_rows <= 0) {
            // Invoice was modified or already discounted since dry-run; skip line item updates
            $skippedStaleOrLocked++;
            continue;
        }
        $updatedInvoices++;

        // 2. Update line items
        // Detect whether item amounts in DB are currently net or gross:
        // If item sum matches net total_amount, item amounts are net and need gross increment.
        // If item sum already represents gross (exceeds net total), do NOT add discount to amount!
        $itemSum = (float)array_sum(array_column($c['items'], 'amount'));
        $invNet = (float)$c['target_invoice']['total_amount'];
        $needsGrossIncrement = (abs($itemSum - $invNet) < 0.05);

        foreach ($allocations as $allocation) {
            $itemId = (int)$allocation['id'];
            $itemDiscount = round((float)$allocation['discount'], 2);
            if ($itemDiscount <= 0.001) {
                continue;
            }
            if ($needsGrossIncrement && empty($c['preserve_item_amounts'])) {
                $updItemWithGrossStmt->bind_param("ddii", $itemDiscount, $itemDiscount, $itemId, $institutionId);
                $updItemWithGrossStmt->execute();
            } else {
                $updItemDiscOnlyStmt->bind_param("dii", $itemDiscount, $itemId, $institutionId);
                $updItemDiscOnlyStmt->execute();
            }
            $updatedItems++;
        }
    }

    $conn->commit();

    logAdminAction(
        $conn,
        $institutionId,
        'cli-tool',
        'CONCESSION_DISCOUNT_BACKFILL',
        "Backfilled {$updatedInvoices} invoices with concession discounts. Updated {$updatedItems} items. Skipped stale: {$skippedStaleOrLocked}."
    );

    echo "SUCCESS: Backfill committed successfully!\n";
    echo "  Updated Invoices:        {$updatedInvoices}\n";
    echo "  Updated Items:           {$updatedItems}\n";
    echo "  Skipped (Stale/Locked):  {$skippedStaleOrLocked}\n";
    echo "  Skipped (Alloc Mismatch): {$skippedAllocationMismatch}\n";
    echo "  Net Payable:             Mathematically 100% Preserved\n";
    echo "  Paid Balances:           Mathematically 100% Preserved\n";
} catch (Throwable $e) {
    $conn->rollback();
    echo "ERROR: Backfill rolled back due to exception: " . $e->getMessage() . "\n";
    exit(1);
}
