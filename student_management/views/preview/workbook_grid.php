<?php
$previewValue = static function (mixed $value, bool $money): string {
    if ($money && is_numeric($value)) {
        return number_format((float)$value, 2);
    }
    return (string)$value;
};
$financeRowState = static function (array $headers, array $rows): string {
    $states = [];
    foreach ($rows as $row) {
        foreach ($headers as $index => $header) {
            $label = strtolower(trim((string)$header));
            $value = strtolower(trim((string)($row[$index] ?? '')));
            if ($label === 'days overdue' && is_numeric($value) && (float)$value > 0) $states['overdue'] = true;
            if (str_contains($label, 'status') || str_contains($label, 'position') || str_contains($label, 'aging')) {
                if (str_contains($value, 'overdue') || preg_match('/^(1-30|31-60|61-90|90\+)/', $value)) $states['overdue'] = true;
                if (in_array($value, ['paid', 'cleared', 'matched'], true)) $states['paid'] = true;
                if (str_contains($value, 'partial')) $states['partial'] = true;
                if (str_contains($value, 'outstanding') || str_contains($value, 'unpaid') || in_array($value, ['due', 'scheduled'], true)) $states['outstanding'] = true;
            }
            if (in_array($label, ['package balance', 'invoice balance', 'balance receivable'], true) && is_numeric($value)) {
                $states[(float)$value > 0.009 ? 'outstanding' : 'paid'] = true;
            }
        }
    }
    return implode(' ', array_keys($states));
};
?>
<div class="workbook-preview-container">
    <div class="workbook-toolbar d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-2 flex-grow-1 workbook-search-wrapper">
            <div class="position-relative w-100">
                <i class="fas fa-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                <input type="search" class="csv-search-input" id="workbookSearchInput" placeholder="Search the active sheet...">
            </div>
            <span class="badge bg-light text-secondary border px-3 py-2 fw-semibold" id="workbookVisibleRowCount"></span>
        </div>
        <div class="workbook-quick-filters" id="workbookQuickFilters" hidden aria-label="Quick finance filters">
            <?php foreach (['all' => 'All', 'paid' => 'Paid', 'partial' => 'Partial', 'outstanding' => 'Outstanding', 'overdue' => 'Overdue'] as $filterKey => $filterLabel): ?>
                <button type="button" class="workbook-filter-btn<?= $filterKey === 'all' ? ' active' : '' ?>" data-workbook-filter="<?= $filterKey ?>"><?= $filterLabel ?></button>
            <?php endforeach; ?>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-3 px-3 fw-bold" id="btnCopyWorkbookSheet">
                <i class="fas fa-copy me-1"></i> Copy Sheet
            </button>
            <?php if (!empty($workbook_download['action'])): ?>
                <form method="POST" action="<?= htmlspecialchars((string)$workbook_download['action'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="m-0">
                    <?php foreach (($workbook_download['fields'] ?? []) as $fieldName => $fieldValue): ?>
                        <?php foreach ((array)$fieldValue as $value): ?>
                            <input type="hidden" name="<?= htmlspecialchars((string)$fieldName, ENT_QUOTES, 'UTF-8') ?><?= is_array($fieldValue) ? '[]' : '' ?>" value="<?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?>">
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-sm btn-preview-success rounded-3 px-3 fw-bold">
                        <i class="fas fa-download me-1"></i> Download Excel
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="workbook-tabs" role="tablist" aria-label="Workbook sheets">
        <?php foreach ($workbook_sheets as $sheetIndex => $sheet):
            $sheetCount = count($sheet['data'] ?? []);
            if (in_array(($sheet['name'] ?? ''), ['Installment Schedule', 'Installments'], true)) {
                $sheetCount = count(array_filter(
                    $sheet['data'] ?? [],
                    static fn(array $row): bool => ($row[0] ?? '') !== ''
                ));
            }
        ?>
            <button type="button" class="workbook-tab<?= $sheetIndex === 0 ? ' active' : '' ?>" role="tab" aria-selected="<?= $sheetIndex === 0 ? 'true' : 'false' ?>" data-workbook-tab="<?= $sheetIndex ?>">
                <?= htmlspecialchars((string)$sheet['name'], ENT_QUOTES, 'UTF-8') ?>
                <span><?= $sheetCount ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <?php foreach ($workbook_sheets as $sheetIndex => $sheet):
        $moneyColumns = array_flip($sheet['moneyColumns'] ?? []);
        $headers = $sheet['headers'] ?? [];
        $stickyHeaders = array_flip(['S No', 'Student', 'Roll No']);
        $stickyColumnOrders = [];
        foreach ($headers as $columnIndex => $header) {
            if (isset($stickyHeaders[$header])) $stickyColumnOrders[$columnIndex] = count($stickyColumnOrders);
        }
        $data = $sheet['data'] ?? [];
        $compactInstallments = in_array(($sheet['name'] ?? ''), ['Installment Schedule', 'Installments'], true);
        $installmentGroups = [];
        if ($compactInstallments) {
            $currentGroup = -1;
            foreach ($data as $rowIndex => $row) {
                if (($row[0] ?? '') !== '') {
                    $currentGroup++;
                    $installmentGroups[$currentGroup] = [];
                }
                if ($currentGroup >= 0) $installmentGroups[$currentGroup][] = $rowIndex;
            }
        }
        $rowGroups = [];
        foreach ($installmentGroups as $groupIndex => $rowIndexes) {
            foreach ($rowIndexes as $rowIndex) $rowGroups[$rowIndex] = ['id' => $groupIndex, 'size' => count($rowIndexes), 'first' => $rowIndex === $rowIndexes[0]];
        }
        $displayRows = [];
        foreach ($data as $rowIndex => $row) {
            $group = $rowGroups[$rowIndex] ?? null;
            if ($group && !$group['first']) continue;
            $stateRows = $group ? array_map(static fn(int $index): array => $data[$index], $installmentGroups[$group['id']]) : [$row];
            $displayRows[] = ['row' => $row, 'state' => $financeRowState($headers, $stateRows), 'group' => $group];
        }
        $initialRows = array_slice($displayRows, 0, 100);
        $deferredRows = array_slice($displayRows, 100);
    ?>
        <section class="workbook-sheet<?= $sheetIndex === 0 ? ' active' : '' ?>" data-workbook-sheet="<?= $sheetIndex ?>" data-row-count="<?= count($displayRows) ?>"<?= $sheetIndex === 0 ? '' : ' hidden' ?>>
            <div class="workbook-sheet-meta">
                <strong><?= htmlspecialchars((string)$sheet['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                <span><?= htmlspecialchars((string)($sheet['scope'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="workbook-table-wrapper">
                <table class="csv-preview-table workbook-table">
                    <thead><tr>
                        <?php foreach ($headers as $columnIndex => $header): ?>
                            <th class="<?= isset($moneyColumns[$columnIndex]) ? 'text-end ' : '' ?><?= isset($stickyHeaders[$header]) ? 'workbook-sticky-identity workbook-sticky-order-' . $stickyColumnOrders[$columnIndex] : '' ?>"><?= htmlspecialchars((string)$header, ENT_QUOTES, 'UTF-8') ?></th>
                        <?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                        <?php if (!$data): ?>
                            <tr class="workbook-empty-row"><td colspan="<?= max(1, count($headers)) ?>" class="text-center py-5 text-muted">No records match the selected filters.</td></tr>
                        <?php else: foreach ($initialRows as $displayRow): $row = $displayRow['row']; $group = $displayRow['group']; $rowState = $displayRow['state']; ?>
                            <tr data-workbook-state="<?= htmlspecialchars($rowState, ENT_QUOTES, 'UTF-8') ?>"<?= $group ? ' data-installment-group="' . (int)$group['id'] . '"' : '' ?>>
                                <?php foreach ($headers as $columnIndex => $_): ?>
                                    <td class="<?= isset($moneyColumns[$columnIndex]) ? 'text-end font-monospace ' : '' ?><?= isset($stickyHeaders[$headers[$columnIndex]]) ? 'workbook-sticky-identity workbook-sticky-order-' . $stickyColumnOrders[$columnIndex] : '' ?>">
                                        <?php if ($group && $group['first'] && $columnIndex === 0): ?>
                                            <button type="button" class="workbook-group-toggle" data-installment-toggle="<?= (int)$group['id'] ?>" aria-expanded="false" title="Show all installment lines">
                                                <i class="fas fa-chevron-right"></i>
                                                <span><?= htmlspecialchars($previewValue($row[$columnIndex] ?? '', false), ENT_QUOTES, 'UTF-8') ?></span>
                                            </button>
                                            <small class="workbook-group-count"><?= (int)$group['size'] ?> lines</small>
                                        <?php else: ?>
                                            <?= htmlspecialchars($previewValue($row[$columnIndex] ?? '', isset($moneyColumns[$columnIndex])), ENT_QUOTES, 'UTF-8') ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; endif; ?>
                        <?php if (is_array($sheet['total'] ?? null)): ?>
                            <tr class="workbook-total-row">
                                <?php foreach ($headers as $columnIndex => $_): ?>
                                    <td class="<?= isset($moneyColumns[$columnIndex]) ? 'text-end font-monospace ' : '' ?><?= isset($stickyHeaders[$headers[$columnIndex]]) ? 'workbook-sticky-identity workbook-sticky-order-' . $stickyColumnOrders[$columnIndex] : '' ?>"><?= htmlspecialchars($previewValue($sheet['total'][$columnIndex] ?? '', isset($moneyColumns[$columnIndex])), ENT_QUOTES, 'UTF-8') ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($deferredRows): ?>
                <button type="button" class="workbook-load-more" data-workbook-load-more="<?= $sheetIndex ?>">Load more <span>100 / <?= count($displayRows) ?></span></button>
                <script nonce="<?= CSP_NONCE ?>" type="application/json" data-workbook-deferred="<?= $sheetIndex ?>"><?= json_encode(
                    [
                        'rows' => array_column($deferredRows, 'row'),
                        'states' => array_column($deferredRows, 'state'),
                        'groups' => array_column($deferredRows, 'group'),
                        'moneyColumns' => array_values($sheet['moneyColumns'] ?? []),
                    ],
                    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
                ) ?></script>
            <?php endif; ?>
            <?php if ($compactInstallments): ?>
                <?php foreach ($installmentGroups as $groupIndex => $rowIndexes):
                    $detailRows = array_map(static fn(int $rowIndex): array => $data[$rowIndex], array_slice($rowIndexes, 1));
                ?>
                    <script nonce="<?= CSP_NONCE ?>" type="application/json" data-installment-data="<?= (int)$groupIndex ?>"><?= json_encode(
                        [
                            'rows' => $detailRows,
                            'states' => array_map(static fn(array $row): string => $financeRowState($headers, [$row]), $detailRows),
                            'moneyColumns' => array_values($sheet['moneyColumns'] ?? []),
                        ],
                        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
                    ) ?></script>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
