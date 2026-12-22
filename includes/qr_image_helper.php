<?php

require_once __DIR__ . '/phpqrcode.php';

function scholarAimsQrDataUri(string $data, int $scale = 4, int $margin = 1): string
{
    if ($data === '') {
        return '';
    }

    if (function_exists('imagecreate') && function_exists('imagepng')) {
        ob_start();
        QRcode::png($data, null, QR_ECLEVEL_L, $scale, $margin);
        $png = ob_get_clean();
        return $png ? 'data:image/png;base64,' . base64_encode($png) : '';
    }

    return scholarAimsQrSvgUri($data, $scale, $margin);
}

function scholarAimsQrSvgUri(string $data, int $scale = 8, int $margin = 4): string
{
    $matrix = QRcode::text($data, false, QR_ECLEVEL_L, 1, 0);
    if (empty($matrix)) {
        return '';
    }

    $modules = count($matrix);
    $size = ($modules + ($margin * 2)) * $scale;
    $path = '';
    foreach ($matrix as $y => $row) {
        for ($x = 0, $width = strlen($row); $x < $width; $x++) {
            if ($row[$x] === '1') {
                $path .= 'M' . (($x + $margin) * $scale) . ' ' . (($y + $margin) * $scale)
                    . 'h' . $scale . 'v' . $scale . 'h-' . $scale . 'z';
            }
        }
    }

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size
        . '" viewBox="0 0 ' . $size . ' ' . $size . '" shape-rendering="crispEdges">'
        . '<rect width="100%" height="100%" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}
