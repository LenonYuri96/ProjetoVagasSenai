<?php
require_once dirname(__DIR__, 2) . '/core/auth_guard.php';
require_once dirname(__DIR__, 2) . '/core/db.php';
require_once dirname(__DIR__, 2) . '/core/config.php';

try {
    $pdo = getDB();
    $stmt = $pdo->query("SELECT id, arquivo, tipo, display_time, ocultar_pi, tamanho_bytes, uploaded_at FROM midias ORDER BY uploaded_at DESC");
    $midias = [];

    while ($row = $stmt->fetch()) {
        $subDir = ($row['tipo'] === 'image') ? 'photos' : 'videos';
        $resolved = senaiResolveMedia($subDir, $row['arquivo'], true);

        $sizeBytes = $row['tamanho_bytes'] !== null ? (int)$row['tamanho_bytes'] : null;
        if ($sizeBytes === null && $resolved['exists'] && $resolved['path'] && is_file($resolved['path'])) {
            $sizeBytes = (int)filesize($resolved['path']);
        }

        $midias[] = [
            'id' => (int)$row['id'],
            'file' => $row['arquivo'],
            'type' => $row['tipo'],
            'url' => $resolved['url'],
            'exists' => (bool)$resolved['exists'],
            'display_time' => (int)$row['display_time'],
            'ocultar_pi' => (int)($row['ocultar_pi'] ?? 0),
            'size_bytes' => $sizeBytes,
            'uploaded_at' => $row['uploaded_at']
        ];
    }

    senaiJsonResponse($midias);
} catch (Throwable $e) {
    senaiJsonResponse(['error' => 'Erro ao listar mídias: ' . $e->getMessage()], 500);
}
