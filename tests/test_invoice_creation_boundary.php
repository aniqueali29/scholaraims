<?php
/**
 * Regression guard: live application invoice creation belongs to FeeInvoiceService.
 * Migration/import tooling is intentionally outside this runtime boundary.
 */

$root = dirname(__DIR__);
$scanRoots = ['includes', 'student_management', 'registration-portal', 'auth'];
$violations = [];

foreach ($scanRoots as $scanRoot) {
    $directory = $root . DIRECTORY_SEPARATOR . $scanRoot;
    if (!is_dir($directory)) {
        continue;
    }

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
    foreach ($files as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }

        $path = $file->getPathname();
        $normalized = str_replace('\\', '/', $path);
        if (str_ends_with($normalized, '/includes/FeeInvoiceService.php') || str_contains($normalized, '/includes/migrations/')) {
            continue;
        }

        $source = file_get_contents($path);
        if ($source !== false && preg_match('/INSERT\s+(?:IGNORE\s+)?INTO\s+`?fee_invoices`?/i', $source)) {
            $violations[] = substr($normalized, strlen(str_replace('\\', '/', $root)) + 1);
        }
    }
}

if ($violations) {
    fwrite(STDERR, "FAIL: Direct fee_invoices INSERT found outside FeeInvoiceService:\n - " . implode("\n - ", $violations) . PHP_EOL);
    exit(1);
}

$invoiceFiles = [
    $root . '/student_management/views/fees/invoices_header.php',
    $root . '/student_management/views/fees/invoices_modals.php',
    $root . '/student_management/assets/js/fee_invoices.js',
    $root . '/student_management/fees.php',
];
foreach ($invoiceFiles as $invoiceFile) {
    $source = file_get_contents($invoiceFile);
    if ($source !== false && (str_contains($source, 'create_admission_form_voucher') || str_contains($source, 'show-admission-voucher-modal'))) {
        fwrite(STDERR, 'FAIL: Admission form-voucher creation leaked into the Invoice page: ' . $invoiceFile . PHP_EOL);
        exit(1);
    }
}

$invoiceServiceSource = file_get_contents($root . '/includes/FeeInvoiceService.php');
if ($invoiceServiceSource === false
    || preg_match('/\$amountMode\s*===\s*[\'\"]scheduled[\'\"].*?\$dueDate\s*=\s*\(string\)\s*\$assignment\[[\'\"]next_due_date[\'\"]\]/s', $invoiceServiceSource)) {
    fwrite(STDERR, "FAIL: Scheduled package billing silently replaces the due date submitted by the invoice form.\n");
    exit(1);
}

echo "PASS: All live application invoice creation routes through FeeInvoiceService.\n";
echo "PASS: Admission form-voucher creation remains outside the Invoice page.\n";
echo "PASS: Package challans preserve the due date shown and submitted by the invoice form.\n";
