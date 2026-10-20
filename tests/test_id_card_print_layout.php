<?php

function idCardPrintAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$root = dirname(__DIR__);
$controller = (string)file_get_contents($root . '/student_management/id_card_print.php');
$css = (string)file_get_contents($root . '/student_management/assets/css/id_card_print.css');
$layout = (string)file_get_contents($root . '/student_management/views/students/id_card/id_card_print_layout.php');

idCardPrintAssert(str_contains($layout, 'array_chunk($students, 4)'), 'Print output groups four student cards per A4 page');
idCardPrintAssert(str_contains($controller, '$printable_height = (287 * (96 / 25.4)) - 1;'), 'Printable height keeps a one-pixel browser pagination safety allowance');
idCardPrintAssert(str_contains($controller, '$card_print_row_gap = floor(max(0, ($printable_height - (4 * $card_print_height)) / 5) * 10) / 10;'), 'Print engine calculates five equal spaces around four card rows without rounding overflow');
idCardPrintAssert(str_contains($layout, '--card-print-row-gap:'), 'Calculated A4 row spacing is exposed to the print stylesheet');
idCardPrintAssert(preg_match('/\.id-grid\s*\{[\s\S]*?align-content:\s*start;[\s\S]*?row-gap:\s*var\(--card-print-row-gap\);[\s\S]*?height:\s*calc\(287mm - 1px\);[\s\S]*?padding:\s*var\(--card-print-row-gap\) 0;/', $css) === 1, 'Four rows use deterministic equal spacing without print-grid redistribution');
idCardPrintAssert(str_contains($css, 'zoom: var(--card-print-scale, 0.68);') && str_contains($css, 'transform: none;'), 'Card scaling participates in print layout and cannot overflow into another page');
idCardPrintAssert(str_contains($css, '.id-grid + .id-grid') && str_contains($css, 'break-before: page'), 'Every group after four students starts on a new page');

echo "ID card print layout checks passed.\n";
