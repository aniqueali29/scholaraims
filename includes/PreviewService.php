<?php
/**
 * ScholarAIMS - Unified Document & Data Preview Service
 * Thin domain service for preparing interactive document & data previews.
 */

require_once(__DIR__ . '/FeeService.php');

class PreviewService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    /**
     * Resolve Preview Payload for Whitelisted Sources
     */
    public function resolvePreviewData(string $source, string $docType, array $params, string $institutionName): ?array {
        // Whitelist allowed sources (scoped to invoices for phase 1)
        $allowedSources = ['invoices'];
        if (!in_array($source, $allowedSources, true)) {
            return null;
        }

        $docType = strtolower($docType);
        if (!in_array($docType, ['pdf', 'csv'], true)) {
            return null;
        }

        switch ($source) {
            case 'invoices':
                return $this->resolveInvoicesData($docType, $params, $institutionName);
            default:
                return null;
        }
    }

    /**
     * Resolve Invoices Preview Payload
     */
    private function resolveInvoicesData(string $docType, array $params, string $institutionName): array {
        $feeService = new FeeService($this->conn, $this->institutionId);
        $invoices = $feeService->getInvoicesForExport($params, 2000);

        $totalAmount = 0.0;
        $totalPaid = 0.0;
        foreach ($invoices as $inv) {
            $totalAmount += floatval($inv['total_amount'] ?? 0);
            $totalPaid += floatval($inv['paid_amount'] ?? 0);
        }
        $totalBalance = max(0, $totalAmount - $totalPaid);

        // Columns definition for CSV spreadsheet grid preview
        $columns = [
            ['key' => 'id', 'label' => 'Ref ID'],
            ['key' => 'consumer_number', 'label' => 'Consumer #'],
            ['key' => 'session_name', 'label' => 'Session'],
            ['key' => 'title', 'label' => 'Fee Title'],
            ['key' => 'student_name', 'label' => 'Student Name'],
            ['key' => 'class_name', 'label' => 'Class'],
            ['key' => 'prog_name', 'label' => 'Technology / Dept'],
            ['key' => 'total_amount', 'label' => 'Total Amount', 'type' => 'currency'],
            ['key' => 'paid_amount', 'label' => 'Paid Amount', 'type' => 'currency'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'status'],
            ['key' => 'due_date', 'label' => 'Due Date', 'type' => 'date'],
            ['key' => 'created_at', 'label' => 'Created Date', 'type' => 'datetime']
        ];

        return [
            'source' => 'invoices',
            'doc_type' => $docType,
            'title' => 'Fee Invoices Report',
            'subtitle' => 'Financial Records & Payment Summary',
            'institution_name' => $institutionName,
            'filename' => 'fee_invoices_export_' . date('Y-m-d_His'),
            'columns' => $columns,
            'rows' => $invoices,
            'total_records' => count($invoices),
            'metrics' => [
                'total_amount' => $totalAmount,
                'total_paid' => $totalPaid,
                'total_balance' => $totalBalance
            ],
            'filters' => $params
        ];
    }
}
