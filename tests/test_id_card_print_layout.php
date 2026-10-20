<?php

function idCardPrintAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$root = dirname(__DIR__);
$css = (string)file_get_contents($root . '/student_management/assets/css/id_card_print.css');
$layout = (string)file_get_contents($root . '/student_management/views/students/id_card/id_card_print_layout.php');

idCardPrintAssert(str_contains($layout, 'array_chunk($students, 4)'), 'Print output groups four student cards per A4 page');
idCardPrintAssert(preg_match('/\.id-grid\s*\{[\s\S]*?align-content:\s*space-evenly;[\s\S]*?height:\s*287mm;/', $css) === 1, 'Four card rows are distributed evenly across the A4 printable height');
idCardPrintAssert(str_contains($css, '.id-grid + .id-grid') && str_contains($css, 'break-before: page'), 'Every group after four students starts on a new page');

echo "ID card print layout checks passed.\n";
