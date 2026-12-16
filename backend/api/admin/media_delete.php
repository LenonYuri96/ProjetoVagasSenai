<?php
require_once dirname(__DIR__, 2) . '/core/auth_guard.php';
require_once dirname(__DIR__, 2) . '/core/db.php';
require_once dirname(__DIR__, 2) . '/core/config.php';

header('Content-Type: application/json; charset=utf-8');

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$id = (int)($data['id'] ?? 0);

if ($id <= 0) {
    senaiJsonResponse(['success' => false, 'message' => 'ID inválido'], 400);
}

try {
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT arquivo, tipo FROM midias WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        senaiJsonResponse(['success' => false, 'message' => 'Item não encontrado'], 404);
    }

    $subDir = ($row['tipo'] === 'image') ? 'photos' : 'videos';
    senaiDeleteUpload($subDir, $row['arquivo']);

    $del = $pdo->prepare("DELETE FROM midias WHERE id = ?");
    $del->execute([$id]);

    senaiJsonResponse(['success' => true]);
} catch (Throwable $e) {
    senaiJsonResponse(['success' => false, 'message' => 'Erro ao excluir: ' . $e->getMessage()], 500);
}
