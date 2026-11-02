<?php
/**
 * ScholarAIMS - Centralized Standalone Voucher Print Renderer
 *
 * Owns the printable HTML document envelope:
 * - HTML5 doctype, head, title, base href, favicon, print stylesheets
 * - Single vs Bulk body classes and actions
 * - Script execution, print triggers, broken logo fallback
 * - CSP nonce support
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}

// 1. Determine print mode (single vs bulk)
if (!isset($is_bulk)) {
    $is_bulk = !empty($invoices) || (!empty($vouchers) && count($vouchers) > 1);
}

// 2. Normalize vouchers collection
if (!isset($vouchers)) {
    if (!empty($invoices)) {
        $vouchers = $invoices;
    } elseif (!empty($data)) {
        $vouchers = [
            [
                'data' => $data,
                'bank_name' => $bank_name ?? 'Any Scheduled Bank',
                'acc_title' => $acc_title ?? ($institution['institution_name'] ?? ''),
                'acc_num' => $acc_num ?? '-------------------',
                'logo_src' => $logo_src ?? '',
                'amount_in_words' => $amount_in_words ?? '',
                'copies' => $copies ?? ['Bank Copy', 'Office Copy', 'Student/Cust File Copy', 'Student/Customer Copy'],
                'items' => $items ?? [],
                'line_item_padding' => $line_item_padding ?? 5,
            ]
        ];
    } else {
        $vouchers = [];
    }
}

// 3. Resolve Document Title & Meta
$firstVoucherData = !empty($vouchers[0]['data']) ? $vouchers[0]['data'] : ($vouchers[0] ?? []);
$isAdmissionFormVoucher = !empty($firstVoucherData['voucher_no'])
    && (strpos((string)$firstVoucherData['voucher_no'], 'FORM-') === 0 || strpos((string)$firstVoucherData['voucher_no'], 'AF-') === 0);
if (empty($documentTitle)) {
    if (!empty($pageTitle)) {
        $documentTitle = $pageTitle;
    } elseif (!empty($is_bulk)) {
        $documentTitle = 'Bulk Print Challans (' . count($vouchers) . ')';
    } elseif ($isAdmissionFormVoucher) {
        $documentTitle = 'Admission Form Voucher - ' . (string)$firstVoucherData['voucher_no'];
    } elseif (!empty($firstVoucherData['invoice_id'])) {
        $documentTitle = 'Bank Voucher - ' . (int)$firstVoucherData['invoice_id'];
    } else {
        $documentTitle = 'Bank Voucher';
    }
}

$portalBaseUrl = $portalBaseUrl ?? (getAppBaseUrl() . 'student_management/');
$printChallanCssVersion = (int)@filemtime(dirname(__DIR__, 2) . '/assets/css/print_challan.css');
$printChallanJsVersion = (int)@filemtime(dirname(__DIR__, 2) . '/assets/js/print_challan.js');
$appShellCssVersion = function_exists('getAssetVersion') ? getAssetVersion() : (int)@filemtime(dirname(__DIR__, 2) . '/assets/css/app_shell.css');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars((string)$documentTitle, ENT_QUOTES, 'UTF-8'); ?></title>
    <?php if (!empty($challan_invoice_id)): ?>
        <meta name="challan-invoice-id" content="<?php echo (int)$challan_invoice_id; ?>">
    <?php elseif (empty($is_bulk) && !empty($firstVoucherData['invoice_id']) && !$isAdmissionFormVoucher): ?>
        <meta name="challan-invoice-id" content="<?php echo (int)$firstVoucherData['invoice_id']; ?>">
    <?php endif; ?>
    <base href="<?php echo htmlspecialchars($portalBaseUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php include dirname(__DIR__, 3) . '/includes/favicons.php'; ?>
    <?php if (!empty($is_bulk)): ?>
        <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo $appShellCssVersion; ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/css/print_challan.css?v=<?php echo $printChallanCssVersion; ?>">
    <?php if (!empty($autoDownload)): ?>
        <script src="assets/vendors/pdfmake/pdfmake.min.js" nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>"></script>
        <script src="assets/vendors/pdfmake/vfs_fonts.js" nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>"></script>
    <?php endif; ?>
    <?php if (empty($is_bulk)): ?>
        <style nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
            @media print {
                body.single-challan-print .page-container {
                    page-break-after: auto !important;
                    break-after: auto !important;
                }
            }
        </style>
    <?php endif; ?>
</head>
<body class="<?php echo !empty($is_bulk) ? 'bulk-challan-print' : 'single-challan-print'; ?>">
    <?php if (!empty($autoDownload)): ?>
        <span id="autoDownloadVoucher" data-filename="voucher-<?php echo (int)($challan_invoice_id ?? $firstVoucherData['invoice_id'] ?? 0); ?>.pdf" hidden></span>
    <?php endif; ?>
    <?php if (!empty($is_bulk)): ?>
        <div class="bulk-print-actions">
            <button id="printBtn" type="button">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/><path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/></svg>
                Print All (<?php echo count($vouchers); ?>)
            </button>
            <?php foreach ($vouchers as $v):
                $vData = $v['data'] ?? $v;
                $vToken = (string)($vData['token'] ?? ($v['token'] ?? ''));
                if (!empty($vToken)):
            ?>
                <a class="bulk-open-link" href="<?php echo htmlspecialchars(rtrim(getAppBaseUrl(), '/') . '/print-challan?token=' . rawurlencode($vToken), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                    Open Voucher #<?php echo htmlspecialchars((string)($vData['display_voucher_number'] ?? $vData['consumer_number'] ?? $vData['voucher_no'] ?? $vData['invoice_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                </a>
            <?php endif; endforeach; ?>
        </div>
    <?php else: ?>
        <button id="downloadBtn" type="button">
            <svg class="print-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/>
                <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/>
            </svg>
            Download PDF
        </button>
    <?php endif; ?>

    <?php
    foreach ($vouchers as $voucherIndex => $voucherItem):
        $data              = $voucherItem['data'] ?? $voucherItem;
        $bank_name         = $voucherItem['bank_name'] ?? ($data['bank_name'] ?? ($bank_name ?? 'Any Scheduled Bank'));
        $acc_title         = $voucherItem['acc_title'] ?? ($data['account_title'] ?? ($data['acc_title'] ?? ($acc_title ?? ($institution['institution_name'] ?? ''))));
        $acc_num           = $voucherItem['acc_num'] ?? ($data['account_number'] ?? ($data['acc_num'] ?? ($acc_num ?? '-------------------')));
        $logo_src          = $voucherItem['logo_src'] ?? ($data['resolved_logo_src'] ?? ($data['logo_src'] ?? ($logo_src ?? '')));
        $amount_in_words   = $voucherItem['amount_in_words'] ?? ($data['amount_in_words'] ?? ($amount_in_words ?? ''));
        $copies            = $voucherItem['copies'] ?? ($copies ?? ['Bank Copy', 'Office Copy', 'Student/Cust File Copy', 'Student/Customer Copy']);
        $items             = $voucherItem['items'] ?? ($data['items'] ?? ($items ?? []));
        $line_item_padding = (int)($voucherItem['line_item_padding'] ?? ($data['challan_line_padding'] ?? ($line_item_padding ?? 5)));
        $voucher_index     = $voucherIndex;

        include __DIR__ . '/print_challan_template.php';
    endforeach;
    ?>

    <script src="assets/js/print_challan.js?v=<?php echo $printChallanJsVersion; ?>" nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>"></script>
</body>
</html>
