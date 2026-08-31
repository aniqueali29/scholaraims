<?php
require_once __DIR__ . '/cli_only.php';
/**
 * Script Nonce Auditor
 * Strips PHP blocks prior to regex scanning and categorizes script tags into:
 * 1. Inline script blocks (<script> without src and without nonce) -> High CSP risk if unnonced.
 * 2. External script references (<script src="..."> without explicit nonce) -> Nonced dynamically at runtime via security_headers.php output buffering.
 */
$dir = new RecursiveDirectoryIterator(__DIR__ . '/../student_management/views');
$it = new RecursiveIteratorIterator($dir);

$inlineMissing = [];
$externalMissing = [];

foreach ($it as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    $rawContent = file_get_contents($file->getPathname());
    // Strip PHP expressions so embedded closing tag doesn't stop HTML tag matching
    $contentForScan = preg_replace('/<\?(?:php|=)?.*?\?\>/is', 'PHP_EXPR', $rawContent);
    
    if (preg_match_all('/<script(?![^>]*nonce)[^>]*>/i', $contentForScan, $matches, PREG_OFFSET_CAPTURE)) {
        foreach ($matches[0] as $match) {
            $tag = $match[0];
            $rel = str_replace(realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR, '', realpath($file->getPathname()));
            
            if (stripos($tag, 'src=') === false) {
                $inlineMissing[] = ['file' => $rel, 'tag' => $tag];
            } else {
                $externalMissing[] = ['file' => $rel, 'tag' => $tag];
            }
        }
    }
}

echo "=================================================================\n";
echo " SCHOLARAIMS SCRIPT NONCE AUDIT\n";
echo "=================================================================\n\n";

echo "[1. INLINE SCRIPT BLOCKS WITHOUT NONCE] (High Risk)\n";
echo "  Total: " . count($inlineMissing) . "\n";
if (empty($inlineMissing)) {
    echo "  [PASS] 0 unnonced inline script blocks detected in view templates.\n\n";
} else {
    foreach ($inlineMissing as $m) {
        echo "  - " . $m['file'] . " -> " . $m['tag'] . "\n";
    }
    echo "\n";
}

echo "[2. EXTERNAL SCRIPT TAGS WITHOUT EXPLICIT NONCE] (Handled at runtime via security_headers.php)\n";
echo "  Total: " . count($externalMissing) . "\n";
foreach ($externalMissing as $m) {
    echo "  - " . $m['file'] . " -> " . $m['tag'] . "\n";
}

echo "\n=================================================================\n";
echo " AUDIT COMPLETE: " . count($inlineMissing) . " inline unnonced | " . count($externalMissing) . " external auto-injected\n";
echo "=================================================================\n";
