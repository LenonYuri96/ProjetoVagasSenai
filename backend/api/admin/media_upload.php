<?php
require_once dirname(__DIR__, 2) . '/core/auth_guard.php';
require_once dirname(__DIR__, 2) . '/core/db.php';
require_once dirname(__DIR__, 2) . '/core/config.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['files'])) {
    senaiJsonResponse(['success' => false, 'message' => 'Nenhum arquivo enviado'], 400);
}

$totalSize = array_sum(array_map('intval', (array)$_FILES['files']['size']));
if ($totalSize <= 0 || $totalSize > 500 * 1024 * 1024) {
    senaiJsonResponse(['success' => false, 'message' => 'Tamanho inválido ou total excede 500MB'], 413);
}

senaiEnsureDir(UPLOAD_DIR_PHOTOS);
senaiEnsureDir(UPLOAD_DIR_VIDEOS);

$allowedImages = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
];
$allowedVideos = [
    'video/mp4'       => 'mp4',
    'video/webm'      => 'webm',
    'video/quicktime' => 'mov',
];

$pdo = getDB();
$uploaded = [];

foreach ($_FILES['files']['name'] as $i => $name) {
    $errCode = (int)($_FILES['files']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode !== UPLOAD_ERR_OK) {
        senaiJsonResponse(['success' => false, 'message' => "Erro no envio de {$name} (código {$errCode})"], 400);
    }

    $tmpName = $_FILES['files']['tmp_name'][$i] ?? '';
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        senaiJsonResponse(['success' => false, 'message' => "Arquivo inválido: {$name}"], 400);
    }

    $mime = @mime_content_type($tmpName) ?: '';
    $baseOriginal = pathinfo(basename((string)$name), PATHINFO_FILENAME);
    $safeBase = preg_replace('/[^a-zA-Z0-9._-]/', '_', $baseOriginal);
    $safeBase = trim($safeBase, '._-') ?: 'midia';

    if (isset($allowedImages[$mime])) {
        $tipo = 'image';
        $subDir = 'photos';
        $ext = $allowedImages[$mime];
        $destDir = UPLOAD_DIR_PHOTOS;
    } elseif (isset($allowedVideos[$mime])) {
        $tipo = 'video';
        $subDir = 'videos';
        $ext = $allowedVideos[$mime];
        $destDir = UPLOAD_DIR_VIDEOS;
    } else {
        senaiJsonResponse(['success' => false, 'message' => "Formato não suportado ({$mime}): {$name}"], 415);
    }

    $newName = time() . '_' . mt_rand(100, 999) . '_' . $safeBase . '.' . $ext;
    $dest = $destDir . $newName;

    if (!move_uploaded_file($tmpName, $dest)) {
        senaiJsonResponse(['success' => false, 'message' => "Falha ao salvar {$name}"], 500);
    }

    senaiBackupUpload($subDir, $newName, $dest);

    $displayTime = ($tipo === 'image') ? 5 : null;
    $sizeBytes = is_file($dest) ? (int)filesize($dest) : (int)($_FILES['files']['size'][$i] ?? 0);

    $stmt = $pdo->prepare("INSERT INTO midias (arquivo, tipo, display_time, tamanho_bytes, ocultar_pi) VALUES (?, ?, ?, ?, 0)");
    $stmt->execute([$newName, $tipo, $displayTime, $sizeBytes]);

    $uploaded[] = [
        'id' => (int)$pdo->lastInsertId(),
        'file' => $newName,
        'type' => $tipo,
        'url' => 'uploads/' . $subDir . '/' . $newName,
        'size_bytes' => $sizeBytes,
    ];
}

senaiJsonResponse([
    'success' => true,
    'message' => 'Upload realizado com sucesso!',
    'uploaded' => $uploaded,
]);
