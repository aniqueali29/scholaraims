<?php
// Auto-detect base path for the assets directory
$scriptFile = $_SERVER['SCRIPT_FILENAME'];
$scriptDir  = dirname($scriptFile);
$docRoot    = $_SERVER['DOCUMENT_ROOT'];

$scriptDirNormalized = str_replace('\\', '/', $scriptDir);
$docRootNormalized   = str_replace('\\', '/', $docRoot);
$relativePath        = str_replace($docRootNormalized, '', $scriptDirNormalized);

$assetPrefix = './';
if      (stripos($relativePath, '/student_management/settings') !== false) { $assetPrefix = '../../'; }
elseif  (stripos($relativePath, '/student_management')          !== false) { $assetPrefix = '../';    }
elseif  (stripos($relativePath, '/php/student_management')      !== false) { $assetPrefix = '../../'; }
elseif  (stripos($relativePath, '/php')                         !== false) { $assetPrefix = '../';    }
elseif  (stripos($relativePath, '/admin')                       !== false) { $assetPrefix = '../';    }
elseif  (stripos($relativePath, '/auth')                        !== false) { $assetPrefix = '../';    }
elseif  (stripos($relativePath, '/docs')                        !== false) { $assetPrefix = '../';    }
elseif  (stripos($relativePath, '/registration-portal')         !== false) { $assetPrefix = '../';    }

// Use a stable version so the browser can cache the favicon.
// We change it only when the favicon file itself changes.
$faviconScript = __DIR__ . '/favicon_icon.php';
$faviconVer    = file_exists($faviconScript) ? filemtime($faviconScript) . '_' . (isset($institution) && !empty($institution['favicon_path']) ? md5($institution['favicon_path']) : '0') : '1';
$faviconBase   = function_exists('getAppBaseUrl') ? getAppBaseUrl() : $assetPrefix;
$faviconUrl    = $faviconBase . 'includes/favicon_icon.php?v=' . $faviconVer;
?>
<link rel="shortcut icon" href="<?php echo $faviconUrl; ?>">
<link rel="icon"          href="<?php echo $faviconUrl; ?>">
<meta name="apple-mobile-web-app-title" content="Students Portal">
