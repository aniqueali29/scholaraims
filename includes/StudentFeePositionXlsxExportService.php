<?php

declare(strict_types=1);

final class StudentFeePositionXlsxExportService
{
    private const POSITION_COLUMNS = [
        'serial' => ['label' => 'S No', 'index' => 0, 'width' => 6, 'group' => 'Student'],
        'student' => ['label' => 'Student', 'index' => 1, 'width' => 25, 'group' => 'Student'],
        'father_name' => ['label' => 'Father / Guardian', 'index' => 2, 'width' => 25, 'group' => 'Student'],
        'roll_no' => ['label' => 'Roll No', 'index' => 3, 'width' => 18, 'group' => 'Student'],
        'program' => ['label' => 'Program', 'index' => 4, 'width' => 22, 'group' => 'Student'],
        'class' => ['label' => 'Class', 'index' => 5, 'width' => 15, 'group' => 'Student'],
        'section' => ['label' => 'Section', 'index' => 6, 'width' => 10, 'group' => 'Student'],
        'shift' => ['label' => 'Shift', 'index' => 7, 'width' => 12, 'group' => 'Student'],
        'fee_category' => ['label' => 'Fee / Discount Type', 'index' => 8, 'width' => 28, 'group' => 'Fee'],
        'annual_fee' => ['label' => 'Total Fee', 'index' => 9, 'width' => 15, 'group' => 'Fee', 'money' => true],
        'discount' => ['label' => 'Discount', 'index' => 10, 'width' => 15, 'group' => 'Fee', 'money' => true],
        'final_fee' => ['label' => 'Fee After Discount', 'index' => 11, 'width' => 18, 'group' => 'Fee', 'money' => true],
        'paid' => ['label' => 'Amount Paid', 'index' => 12, 'width' => 15, 'group' => 'Payment', 'money' => true],
        'due_to_date' => ['label' => 'Expected By Today', 'index' => 13, 'width' => 18, 'group' => 'Payment', 'money' => true],
        'overdue' => ['label' => 'Late Payment', 'index' => 14, 'width' => 15, 'group' => 'Payment', 'money' => true],
        'upcoming' => ['label' => 'Not Yet Due', 'index' => 15, 'width' => 15, 'group' => 'Payment', 'money' => true],
        'remaining' => ['label' => 'Balance Left', 'index' => 16, 'width' => 15, 'group' => 'Payment', 'money' => true],
        'credit' => ['label' => 'Credit', 'index' => 17, 'width' => 12, 'group' => 'Payment', 'money' => true],
        'invoices' => ['label' => 'Invoices', 'index' => 18, 'width' => 10, 'group' => 'Records'],
        'receipts' => ['label' => 'Receipts', 'index' => 19, 'width' => 10, 'group' => 'Records'],
        'position' => ['label' => 'Position', 'index' => 20, 'width' => 13, 'group' => 'Records'],
    ];

    public static function positionColumnGroups(): array
    {
        $groups = [];
        foreach (self::POSITION_COLUMNS as $key => $column) {
            $groups[$column['group']][$key] = $column['label'];
        }
        return $groups;
    }

    public static function defaultPositionColumns(): array
    {
        return ['serial', 'student', 'father_name', 'roll_no', 'program', 'fee_category', 'annual_fee',
            'discount', 'final_fee', 'paid', 'remaining', 'invoices', 'receipts', 'position'];
    }

    public static function download(array $report, string $institutionName, string $sessionName, array $selectedColumns = []): never
    {
        $path = tempnam(sys_get_temp_dir(), 'sa-fee-position-');
        if ($path === false) {
            throw new RuntimeException('Unable to create the Excel export.');
        }

        try {
            self::build($path, $report, $institutionName, $sessionName, $selectedColumns);
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="student-fee-position-' . date('Ymd-His') . '.xlsx"');
            header('Content-Length: ' . filesize($path));
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            readfile($path);
        } finally {
            @unlink($path);
        }
        exit;
    }

    public static function build(string $path, array $report, string $institutionName, string $sessionName, array $selectedColumns = []): void
    {
        if (!class_exists(ZipArchive::class) || !class_exists(XMLWriter::class)) {
            throw new RuntimeException('Excel export requires the PHP ZIP and XMLWriter extensions.');
        }

        $sheets = self::makeSheets($report, $institutionName, $sessionName, $selectedColumns);
        $workDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sa-xlsx-' . bin2hex(random_bytes(6));
        if (!mkdir($workDir, 0700, true) && !is_dir($workDir)) {
            throw new RuntimeException('Unable to prepare the Excel export.');
        }

        $zip = new ZipArchive();
        $zipOpen = false;
        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to package the Excel export.');
            }
            $zipOpen = true;

            foreach ($sheets as $index => $sheet) {
                $sheetPath = $workDir . DIRECTORY_SEPARATOR . 'sheet' . ($index + 1) . '.xml';
                self::writeWorksheet($sheetPath, $sheet);
                $zip->addFile($sheetPath, 'xl/worksheets/sheet' . ($index + 1) . '.xml');
            }

            $zip->addFromString('[Content_Types].xml', self::contentTypes(count($sheets)));
            $zip->addFromString('_rels/.rels', self::rootRelationships());
            $zip->addFromString('xl/workbook.xml', self::workbook($sheets));
            $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelationships(count($sheets)));
            $zip->addFromString('xl/styles.xml', self::styles());
            $zip->addFromString('docProps/core.xml', self::coreProperties());
            $zip->addFromString('docProps/app.xml', self::appProperties($sheets));
            $zip->close();
            $zipOpen = false;
        } finally {
            if ($zipOpen) $zip->close();
            foreach (glob($workDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) @unlink($file);
            @rmdir($workDir);
        }
    }

    private static function makeSheets(array $report, string $institutionName, string $sessionName, array $selectedColumns): array
    {
        $filters = $report['filters'] ?? [];
        $scope = 'Session: ' . $sessionName
            . ' | Date basis: ' . ucfirst((string)($filters['date_basis'] ?? 'issue'))
            . ' | From: ' . (($filters['start_date'] ?? '') ?: 'Any')
            . ' | To: ' . (($filters['end_date'] ?? '') ?: 'Any')
            . ' | Position: ' . ucfirst((string)($filters['status'] ?? 'all'));

        $positionHeaders = array_column(self::POSITION_COLUMNS, 'label');
        $positionRows = [];
        foreach (($report['rows'] ?? []) as $index => $row) {
            $positionRows[] = [
                $index + 1, $row['student_name'], $row['father_name'], $row['roll_no'], $row['technology_name'],
                $row['class_name'], $row['section'], $row['shift'], $row['fee_category'],
                (float)$row['gross_billed'], (float)$row['discount_amount'], (float)$row['net_billed'],
                (float)$row['paid_amount'], (float)$row['due_to_date'], (float)$row['current_arrears'],
                (float)$row['future_amount'], (float)$row['outstanding_amount'], (float)$row['credit_amount'],
                (int)$row['invoice_count'], (int)$row['receipt_count'], strtoupper((string)$row['collection_status']),
            ];
        }
        $totals = $report['totals'] ?? [];
        $positionTotal = ['', 'FILTERED TOTALS', '', '', '', '', '', '', '',
            (float)($totals['gross_billed'] ?? 0), (float)($totals['discount_amount'] ?? 0),
            (float)($totals['net_billed'] ?? 0), (float)($totals['paid_amount'] ?? 0),
            (float)($totals['due_to_date'] ?? 0), (float)($totals['current_arrears'] ?? 0),
            (float)($totals['future_amount'] ?? 0), (float)($totals['outstanding_amount'] ?? 0),
            (float)($totals['credit_amount'] ?? 0), '', '', ''];

        $selectedColumns = array_values(array_unique(array_filter($selectedColumns, static fn(string $key): bool => isset(self::POSITION_COLUMNS[$key]))));
        if (!$selectedColumns) $selectedColumns = array_keys(self::POSITION_COLUMNS);
        $selectedIndexes = array_map(static fn(string $key): int => self::POSITION_COLUMNS[$key]['index'], $selectedColumns);
        $positionHeaders = array_map(static fn(string $key): string => self::POSITION_COLUMNS[$key]['label'], $selectedColumns);
        $positionRows = array_map(static fn(array $row): array => array_map(static fn(int $index): mixed => $row[$index], $selectedIndexes), $positionRows);
        $positionTotal = array_map(static fn(int $index): mixed => $positionTotal[$index], $selectedIndexes);
        $positionWidths = array_map(static fn(string $key): int => self::POSITION_COLUMNS[$key]['width'], $selectedColumns);
        $positionMoneyColumns = [];
        foreach ($selectedColumns as $index => $key) {
            if (!empty(self::POSITION_COLUMNS[$key]['money'])) $positionMoneyColumns[] = $index;
        }

        $paymentRows = [];
        $installmentRows = [];
        foreach (($report['rows'] ?? []) as $row) {
            foreach (($row['receipts'] ?? []) as $receipt) {
                $paymentRows[] = [
                    '#' . (int)$receipt['id'], $row['student_name'], $row['father_name'], $row['roll_no'],
                    $row['technology_name'], '#' . (int)$receipt['invoice_id'], $receipt['payment_date'],
                    ucwords(str_replace('_', ' ', (string)$receipt['payment_method'])),
                    $receipt['transaction_ref'] ?: '', (float)$receipt['amount'],
                ];
            }
            foreach (($row['schedule'] ?? []) as $item) {
                $installmentRows[] = [
                    $row['student_name'], $row['roll_no'], $row['technology_name'], $item['label'],
                    $item['issue_date'] ?? '', $item['due_date'] ?? '', $item['received_date'] ?? '',
                    (float)$item['amount'], (float)$item['paid_amount'], (float)$item['balance_amount'],
                    strtoupper((string)$item['payment_status']),
                ];
            }
        }

        return [
            self::sheet('Fee Position', $institutionName, $scope, $positionHeaders, $positionRows, $positionTotal,
                $positionWidths, $positionMoneyColumns),
            self::sheet('Payments', $institutionName, $scope,
                ['Receipt No', 'Student', 'Father / Guardian', 'Roll No', 'Program', 'Invoice No', 'Received Date', 'Method', 'Reference', 'Amount'],
                $paymentRows, null, [14, 25, 25, 18, 22, 14, 15, 18, 28, 15], [9]),
            self::sheet('Installments', $institutionName, $scope,
                ['Student', 'Roll No', 'Program', 'Fee / Installment', 'Issue Date', 'Due Date', 'Received Date', 'Amount', 'Paid', 'Balance', 'Status'],
                $installmentRows, null, [25, 18, 22, 24, 15, 15, 15, 15, 15, 15, 13], [7, 8, 9]),
        ];
    }

    private static function sheet(string $name, string $institutionName, string $scope, array $headers, array $data, ?array $total, array $widths, array $moneyColumns): array
    {
        return compact('name', 'institutionName', 'scope', 'headers', 'data', 'total', 'widths', 'moneyColumns');
    }

    private static function writeWorksheet(string $path, array $sheet): void
    {
        $xml = new XMLWriter();
        if (!$xml->openUri($path)) throw new RuntimeException('Unable to write an Excel worksheet.');
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

        $lastColumn = self::columnName(count($sheet['headers']));
        $lastDataRow = 5 + count($sheet['data']);
        $lastRow = $lastDataRow + ($sheet['total'] !== null ? 1 : 0);
        $xml->startElement('dimension'); $xml->writeAttribute('ref', 'A1:' . $lastColumn . max(5, $lastRow)); $xml->endElement();
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView'); $xml->writeAttribute('workbookViewId', '0');
        $xml->startElement('pane'); $xml->writeAttribute('ySplit', '5'); $xml->writeAttribute('topLeftCell', 'A6'); $xml->writeAttribute('activePane', 'bottomLeft'); $xml->writeAttribute('state', 'frozen'); $xml->endElement();
        $xml->endElement(); $xml->endElement();

        $xml->startElement('cols');
        foreach ($sheet['widths'] as $i => $width) {
            $xml->startElement('col'); $xml->writeAttribute('min', (string)($i + 1)); $xml->writeAttribute('max', (string)($i + 1)); $xml->writeAttribute('width', (string)$width); $xml->writeAttribute('customWidth', '1'); $xml->endElement();
        }
        $xml->endElement();

        $xml->startElement('sheetData');
        self::writeRow($xml, 1, [$sheet['institutionName']], 1);
        self::writeRow($xml, 2, ['Student Fee Position'], 2);
        self::writeRow($xml, 3, [$sheet['scope']], 6);
        self::writeRow($xml, 5, $sheet['headers'], 3);
        foreach ($sheet['data'] as $offset => $row) {
            self::writeRow($xml, 6 + $offset, $row, 4, $sheet['moneyColumns']);
        }
        if ($sheet['total'] !== null) {
            self::writeRow($xml, $lastRow, $sheet['total'], 7, $sheet['moneyColumns'], 8);
        }
        $xml->endElement();

        $xml->startElement('autoFilter'); $xml->writeAttribute('ref', 'A5:' . $lastColumn . max(5, $lastDataRow)); $xml->endElement();
        $xml->startElement('mergeCells'); $xml->writeAttribute('count', '3');
        foreach ([1, 2, 3] as $row) { $xml->startElement('mergeCell'); $xml->writeAttribute('ref', 'A' . $row . ':' . $lastColumn . $row); $xml->endElement(); }
        $xml->endElement();
        $xml->startElement('pageMargins');
        foreach (['left' => '0.3', 'right' => '0.3', 'top' => '0.5', 'bottom' => '0.5', 'header' => '0.2', 'footer' => '0.2'] as $key => $value) $xml->writeAttribute($key, $value);
        $xml->endElement();
        $xml->startElement('pageSetup'); $xml->writeAttribute('orientation', 'landscape'); $xml->writeAttribute('fitToWidth', '1'); $xml->writeAttribute('fitToHeight', '0'); $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
    }

    private static function writeRow(XMLWriter $xml, int $rowNumber, array $values, int $style, array $moneyColumns = [], ?int $moneyStyle = null): void
    {
        $xml->startElement('row'); $xml->writeAttribute('r', (string)$rowNumber);
        foreach ($values as $index => $value) {
            $cellStyle = in_array($index, $moneyColumns, true) ? ($moneyStyle ?? 5) : $style;
            self::writeCell($xml, self::columnName($index + 1) . $rowNumber, $value, $cellStyle);
        }
        $xml->endElement();
    }

    private static function writeCell(XMLWriter $xml, string $reference, mixed $value, int $style): void
    {
        $xml->startElement('c'); $xml->writeAttribute('r', $reference); $xml->writeAttribute('s', (string)$style);
        if (is_int($value) || is_float($value)) {
            $xml->writeAttribute('t', 'n'); $xml->writeElement('v', (string)$value);
        } else {
            $xml->writeAttribute('t', 'inlineStr'); $xml->startElement('is'); $xml->startElement('t');
            $xml->writeAttribute('xml:space', 'preserve'); $xml->text((string)$value); $xml->endElement(); $xml->endElement();
        }
        $xml->endElement();
    }

    private static function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) { $number--; $name = chr(65 + ($number % 26)) . $name; $number = intdiv($number, 26); }
        return $name;
    }

    private static function contentTypes(int $sheetCount): string
    {
        $sheets = '';
        for ($i = 1; $i <= $sheetCount; $i++) $sheets .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>' . $sheets . '</Types>';
    }

    private static function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>';
    }

    private static function workbook(array $sheets): string
    {
        $items = '';
        foreach ($sheets as $i => $sheet) $items .= '<sheet name="' . htmlspecialchars($sheet['name'], ENT_XML1) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $items . '</sheets><calcPr calcId="0" fullCalcOnLoad="1"/></workbook>';
    }

    private static function workbookRelationships(int $sheetCount): string
    {
        $items = '';
        for ($i = 1; $i <= $sheetCount; $i++) $items .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        $items .= '<Relationship Id="rId' . ($sheetCount + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $items . '</Relationships>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FF17324D"/><name val="Calibri"/></font></fonts><fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF173F73"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF2F6FED"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFEAF1FB"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFD9E2EC"/></left><right style="thin"><color rgb="FFD9E2EC"/></right><top style="thin"><color rgb="FFD9E2EC"/></top><bottom style="thin"><color rgb="FFD9E2EC"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="9"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="3" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="4" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment wrapText="1"/></xf><xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/><xf numFmtId="4" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1"><alignment horizontal="right"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private static function coreProperties(): string
    {
        $time = gmdate('Y-m-d\TH:i:s\Z');
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>ScholarAIMS</dc:creator><cp:lastModifiedBy>ScholarAIMS</cp:lastModifiedBy><dcterms:created xsi:type="dcterms:W3CDTF">' . $time . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $time . '</dcterms:modified></cp:coreProperties>';
    }

    private static function appProperties(array $sheets): string
    {
        $titles = implode('', array_map(static fn(array $sheet): string => '<vt:lpstr>' . htmlspecialchars($sheet['name'], ENT_XML1) . '</vt:lpstr>', $sheets));
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>ScholarAIMS</Application><HeadingPairs><vt:vector size="2" baseType="variant"><vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant><vt:variant><vt:i4>' . count($sheets) . '</vt:i4></vt:variant></vt:vector></HeadingPairs><TitlesOfParts><vt:vector size="' . count($sheets) . '" baseType="lpstr">' . $titles . '</vt:vector></TitlesOfParts></Properties>';
    }
}
