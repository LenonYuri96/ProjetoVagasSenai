<?php
/**
 * Otimizador de imagens sob demanda para Raspberry Pi Zero W v1.1 (512MB RAM)
 * Redimensiona imagens grandes (photos, salas, aniversariantes) para no máximo 1280x720
 * e guarda em cache em disco, mantendo os arquivos originais intactos para TVs 4K/FullHD.
 */

require_once dirname(__DIR__, 2) . '/core/config.php';

$allowedTipos = ['photos', 'salas', 'aniversariantes'];
$tipo = $_GET['tipo'] ?? '';
$file = basename($_GET['f'] ?? '');

if (!in_array($tipo, $allowedTipos, true) || $file === '' || strpos($file, '..') !== false) {
    http_response_code(400);
    exit;
}

$uploadsRoot = realpath(UPLOADS_ROOT);
if ($uploadsRoot === false) {
    http_response_code(404);
    exit;
}

$srcPath = realpath($uploadsRoot . '/' . $tipo . '/' . $file);
$expectedDir = realpath($uploadsRoot . '/' . $tipo);

if ($srcPath === false || $expectedDir === false || strpos($srcPath, $expectedDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($srcPath)) {
    http_response_code(404);
    exit;
}

$info = @getimagesize($srcPath);
if ($info === false) {
    http_response_code(415);
    exit;
}

$width = (int)$info[0];
$height = (int)$info[1];
$mime = $info['mime'] ?? 'application/octet-stream';
$maxWidth = 1280;
$maxHeight = 720;

header('Cache-Control: public, max-age=604800');
header('X-Content-Type-Options: nosniff');

if ($mime === 'image/gif' || ($width <= $maxWidth && $height <= $maxHeight) || !function_exists('imagecopyresampled')) {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($srcPath));
    readfile($srcPath);
    exit;
}

$cacheDir = $uploadsRoot . '/cache_pi/' . $tipo;
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0775, true);
}

$ext = ($mime === 'image/png') ? 'png' : (($mime === 'image/webp') ? 'webp' : 'jpg');
$srcMtime = filemtime($srcPath) ?: 0;
$cacheFile = $cacheDir . '/' . pathinfo($file, PATHINFO_FILENAME) . '_' . $maxWidth . 'x' . $maxHeight . '.' . $ext;

if (is_file($cacheFile) && filemtime($cacheFile) >= $srcMtime) {
    $cacheMime = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
    header('Content-Type: ' . $cacheMime);
    header('Content-Length: ' . filesize($cacheFile));
    readfile($cacheFile);
    exit;
}

$srcImg = null;
if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
    $srcImg = @imagecreatefromjpeg($srcPath);
    if ($srcImg && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $exif = @exif_read_data($srcPath);
        $orientation = (int)($exif['Orientation'] ?? 1);
        if ($orientation === 3) {
            $srcImg = imagerotate($srcImg, 180, 0);
        } elseif ($orientation === 6) {
            $srcImg = imagerotate($srcImg, -90, 0);
        } elseif ($orientation === 8) {
            $srcImg = imagerotate($srcImg, 90, 0);
        }
    }
} elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
    $srcImg = @imagecreatefrompng($srcPath);
} elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
    $srcImg = @imagecreatefromwebp($srcPath);
}

if (!$srcImg) {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($srcPath));
    readfile($srcPath);
    exit;
}

$currW = max(1, imagesx($srcImg));
$currH = max(1, imagesy($srcImg));
$ratio = min($maxWidth / $currW, $maxHeight / $currH);

if ($ratio < 1) {
    $newW = max(1, (int)round($currW * $ratio));
    $newH = max(1, (int)round($currH * $ratio));
    $dstImg = imagecreatetruecolor($newW, $newH);
    if ($dstImg) {
        if ($ext === 'png' || $ext === 'webp') {
            @imagealphablending($dstImg, false);
            @imagesavealpha($dstImg, true);
            $transparent = imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
            imagefilledrectangle($dstImg, 0, 0, $newW, $newH, $transparent);
        }
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $currW, $currH);
    } else {
        $dstImg = $srcImg;
    }
} else {
    $dstImg = $srcImg;
}

$saved = false;
if (is_dir($cacheDir) && is_writable($cacheDir)) {
    if ($ext === 'png') {
        $saved = @imagepng($dstImg, $cacheFile, 6);
    } elseif ($ext === 'webp' && function_exists('imagewebp')) {
        $saved = @imagewebp($dstImg, $cacheFile, 82);
    } else {
        $saved = @imagejpeg($dstImg, $cacheFile, 82);
    }
}

$outMime = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
header('Content-Type: ' . $outMime);

if ($saved && is_file($cacheFile)) {
    header('Content-Length: ' . filesize($cacheFile));
    readfile($cacheFile);
} else {
    if ($ext === 'png') {
        imagepng($dstImg, null, 6);
    } elseif ($ext === 'webp' && function_exists('imagewebp')) {
        imagewebp($dstImg, null, 82);
    } else {
        imagejpeg($dstImg, null, 82);
    }
}

if (PHP_VERSION_ID < 80000) {
    if ($dstImg !== $srcImg) @imagedestroy($dstImg);
    @imagedestroy($srcImg);
}
