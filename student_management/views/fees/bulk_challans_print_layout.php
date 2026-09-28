<?php
/**
 * ScholarAIMS - Bulk Fee Voucher & Bank Challan Print Layout View Partial
 * Thin compatibility wrapper delegating to centralized voucher_print_document.php.
 */

// Base-path portability compatibility: <base href=
$portalBaseUrl = $portalBaseUrl ?? (getAppBaseUrl() . 'student_management/');
$is_bulk = true;
$vouchers = $vouchers ?? ($invoices ?? []);

include __DIR__ . '/voucher_print_document.php';
