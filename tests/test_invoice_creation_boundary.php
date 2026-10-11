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

echo "PASS: All live application invoice creation routes through FeeInvoiceService.\n";
