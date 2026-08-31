<?php
require_once __DIR__ . '/cli_only.php';
/**
 * Vendor Assets Downloader for ScholarAIMS
 */

$vendorsBase = __DIR__ . '/../student_management/assets/vendors';

$filesToDownload = [
    // Sortable
    'sortable/Sortable.min.js' => 'https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.14.0/Sortable.min.js',
    
    // HTML5 QR Code
    'html5-qrcode/html5-qrcode.min.js' => 'https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js',
    
    // QRCodeJS
    'qrcode/qrcode.min.js' => 'https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js',
    
    // JSZip
    'jszip/jszip.min.js' => 'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js',
    
    // pdfmake
    'pdfmake/pdfmake.min.js' => 'https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/pdfmake.min.js',
    'pdfmake/vfs_fonts.js' => 'https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/vfs_fonts.js',
    
    // DataTables
    'datatables/jquery.dataTables.min.js' => 'https://cdn.jsdelivr.net/npm/datatables.net@1.13.6/js/jquery.dataTables.min.js',
    'datatables/dataTables.bootstrap5.min.js' => 'https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.6/js/dataTables.bootstrap5.min.js',
    'datatables/dataTables.bootstrap5.min.css' => 'https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.6/css/dataTables.bootstrap5.min.css',
    'datatables/dataTables.buttons.min.js' => 'https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/dataTables.buttons.min.js',
    'datatables/buttons.bootstrap5.min.js' => 'https://cdn.jsdelivr.net/npm/datatables.net-buttons-bs5@2.4.2/js/buttons.bootstrap5.min.js',
    'datatables/buttons.bootstrap5.min.css' => 'https://cdn.jsdelivr.net/npm/datatables.net-buttons-bs5@2.4.2/css/buttons.bootstrap5.min.css',
    'datatables/buttons.html5.min.js' => 'https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.html5.min.js',
    'datatables/buttons.print.min.js' => 'https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.print.min.js',
    
    // Tabler Icons
    'tabler-icons/tabler-icons.min.css' => 'https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.47.0/tabler-icons.min.css',
    'tabler-icons/fonts/tabler-icons.woff2' => 'https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.47.0/fonts/tabler-icons.woff2',
    'tabler-icons/fonts/tabler-icons.woff' => 'https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.47.0/fonts/tabler-icons.woff',
    'tabler-icons/fonts/tabler-icons.ttf' => 'https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.47.0/fonts/tabler-icons.ttf',
    
    // Font Awesome 6.7.2
    'font-awesome-6/css/all.min.css' => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css',
    'font-awesome-6/webfonts/fa-solid-900.woff2' => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/webfonts/fa-solid-900.woff2',
    'font-awesome-6/webfonts/fa-solid-900.ttf' => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/webfonts/fa-solid-900.ttf',
    'font-awesome-6/webfonts/fa-regular-400.woff2' => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/webfonts/fa-regular-400.woff2',
    'font-awesome-6/webfonts/fa-regular-400.ttf' => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/webfonts/fa-regular-400.ttf',
    'font-awesome-6/webfonts/fa-brands-400.woff2' => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/webfonts/fa-brands-400.woff2',
    'font-awesome-6/webfonts/fa-brands-400.ttf' => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/webfonts/fa-brands-400.ttf',
];

echo "Downloading vendor assets into $vendorsBase...\n";

foreach ($filesToDownload as $relPath => $url) {
    $targetPath = $vendorsBase . '/' . $relPath;
    $targetDir = dirname($targetPath);
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0777, true);
    }
    
    echo "Fetching $relPath ... ";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
    $content = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    
    if ($httpCode === 200 && !empty($content)) {
        file_put_contents($targetPath, $content);
        echo "OK (" . strlen($content) . " bytes)\n";
    } else {
        echo "FAILED (HTTP $httpCode, $err)\n";
    }
}

echo "Vendoring complete.\n";
