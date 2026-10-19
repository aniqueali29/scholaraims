<?php
/**
 * View Partial: Interactive Spreadsheet Grid for CSV Report Preview
 * 
 * Variables expected:
 * - $columns (array)
 * - $rows (array)
 * - $doc_filename (string)
 * - $total_records (int)
 */
?>
<div class="csv-preview-container">
    <!-- CSV Grid Search & Control Bar -->
    <div class="csv-toolbar d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-2 flex-grow-1 csv-search-wrapper">
            <div class="position-relative w-100">
                <i class="fas fa-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted csv-search-icon"></i>
                <input type="text" class="csv-search-input" id="csvSearchInput" placeholder="Quick search in table rows...">
            </div>
            <span class="badge bg-light text-secondary border px-3 py-2 fw-semibold csv-badge-count" id="csvVisibleRowCount" data-record-label="<?= htmlspecialchars((string)($record_label ?? 'records'), ENT_QUOTES, 'UTF-8') ?>">
                <?= count($rows) ?> <?= htmlspecialchars((string)($record_label ?? 'records'), ENT_QUOTES, 'UTF-8') ?>
            </span>
            <?php if (!empty($record_context)): ?>
                <span class="badge bg-light text-secondary border px-3 py-2 fw-semibold csv-badge-count" id="csvRecordContext">
                    <?= htmlspecialchars((string)$record_context, ENT_QUOTES, 'UTF-8') ?>
                </span>
            <?php endif; ?>
            <span class="badge bg-light text-secondary border px-3 py-2 fw-semibold csv-badge-count">
                <?= count($columns) ?> columns
            </span>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-3 px-3 fw-bold" id="btnCopyCsv" title="Copy table to clipboard">
                <i class="fas fa-copy me-1"></i> Copy Data
            </button>
            <?php if (!empty($server_csv_download['action']) && !empty($server_csv_download['fields'])): ?>
                <form method="POST" action="<?= htmlspecialchars((string)$server_csv_download['action'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="m-0">
                    <?php foreach ($server_csv_download['fields'] as $fieldName => $fieldValue): ?>
                        <input type="hidden" name="<?= htmlspecialchars((string)$fieldName, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string)$fieldValue, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-sm btn-preview-success rounded-3 px-3 fw-bold" title="Download the complete CSV file from the server">
                        <i class="fas fa-download me-1"></i> Download full .CSV
                    </button>
                </form>
            <?php else: ?>
                <button type="button" class="btn btn-sm btn-preview-success rounded-3 px-3 fw-bold" id="btnDownloadCsv" data-filename="<?= htmlspecialchars($doc_filename, ENT_QUOTES, 'UTF-8') ?>" data-csv-notice="<?= htmlspecialchars((string)($csv_notice ?? ''), ENT_QUOTES, 'UTF-8') ?>" title="Download CSV file">
                    <i class="fas fa-download me-1"></i> Download .CSV
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Data Table Wrapper -->
    <div class="csv-table-wrapper">
        <table class="csv-preview-table" id="csvPreviewTable">
            <thead>
                <tr>
                    <?php foreach ($columns as $col): ?>
                        <th class="<?= ($col['type'] ?? '') === 'currency' ? 'text-end' : '' ?>">
                            <?= htmlspecialchars($col['label'], ENT_QUOTES, 'UTF-8') ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= count($columns) ?>" class="text-center py-5 text-muted">
                            <i class="fas fa-table fa-2x mb-2 d-block opacity-25"></i>
                            <?= htmlspecialchars((string)($empty_message ?? 'No dataset records found to display.'), ENT_QUOTES, 'UTF-8') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($columns as $col): 
                                $key = $col['key'];
                                $val = $row[$key] ?? '';
                                $type = $col['type'] ?? 'text';
                            ?>
                                <?php if ($type === 'currency'): ?>
                                    <td class="text-end fw-semibold font-monospace">
                                        <?= number_format(floatval($val), 2) ?>
                                    </td>
                                <?php elseif ($type === 'status'): 
                                    $st = strtolower((string)$val);
                                    $stClass = preg_replace('/[^a-z0-9_-]/', '', $st) ?: 'unpaid';
                                ?>
                                    <td class="text-center">
                                        <span class="preview-status-pill status-<?= htmlspecialchars($stClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(strtoupper($st), ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                <?php elseif ($type === 'date'): ?>
                                    <td><?= htmlspecialchars(formatDisplayDate($val, 'N/A'), ENT_QUOTES, 'UTF-8') ?></td>
                                <?php elseif ($type === 'datetime'): ?>
                                    <td><?= htmlspecialchars(formatDisplayDateTime($val, 'N/A'), ENT_QUOTES, 'UTF-8') ?></td>
                                <?php else: ?>
                                    <td><?= htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8') ?></td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
