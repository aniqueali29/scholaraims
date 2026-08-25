<?php
/**
 * favicon_icon.php
 * Serves the institution's custom favicon, or outputs a
 * clean SVG demo icon when none is uploaded.
 *
 * Uses SVG (served from a real URL — full browser support).
 * No GD / imagefilledpolygon compatibility issues.
 */

// Suppress any stray output (errors, notices, etc.)
ob_start();

$faviconFile = null;

try {
    // Moved to includes/ folder, so path to connection is one level up
    require_once __DIR__ . '/../connection/db_config.php';

    if (isset($conn) && $conn instanceof mysqli) {
        $stmt = $conn->prepare("SELECT favicon_path FROM institutions LIMIT 1");
        $stmt?->execute();
        $res = $stmt ? $stmt->get_result() : null;
        if ($res && $row = $res->fetch_assoc()) {
            if (!empty($row['favicon_path'])) {
                // favicon_path is relative to system root
                $candidate = __DIR__ . '/../' . $row['favicon_path'];
                if (file_exists($candidate)) {
                    $faviconFile = $candidate;
                }
            }
        }
        $stmt?->close();
    }
} catch (Throwable $e) {
    // DB unavailable — fall through to demo icon
}

// Discard any stray output before serving image
ob_end_clean();

// ── Serve uploaded favicon ─────────────────────────────────────
if ($faviconFile) {
    $ext = strtolower(pathinfo($faviconFile, PATHINFO_EXTENSION));
    $mimeMap = [
        'ico'  => 'image/x-icon',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'svg'  => 'image/svg+xml',
    ];
    $mime = $mimeMap[$ext] ?? 'image/png';

    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=3600');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($faviconFile)) . ' GMT');
    readfile($faviconFile);
    exit;
}

// ── No custom favicon: serve ScholarAims default PNG icon ──────────
$defaultFavicon = __DIR__ . '/../student_management/assets/img/scholaraims_favicon.png';
if (file_exists($defaultFavicon)) {
    header('Content-Type: image/png');
    header('Cache-Control: public, max-age=86400');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($defaultFavicon)) . ' GMT');
    readfile($defaultFavicon);
} else {
    // Ultimate fallback as SVG if PNG also missing (safety first)
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64"><rect width="64" height="64" rx="14" ry="14" fill="#4361ee"/><polygon points="32,13 55,25 32,37 9,25" fill="white" opacity="0.95"/></svg>';
    header('Content-Type: image/svg+xml');
    echo trim($svg);
}
exit;
