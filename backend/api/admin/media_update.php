<?php
require_once dirname(__DIR__, 2) . '/core/auth_guard.php';
require_once dirname(__DIR__, 2) . '/core/db.php';

header('Content-Type: application/json; charset=utf-8');

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $data['action'] ?? 'update_time';
$id = (int)($data['id'] ?? 0);

if ($id <= 0) {
    senaiJsonResponse(['success' => false, 'message' => 'ID inválido'], 400);
}

try {
    $pdo = getDB();
    if ($action === 'toggle_pi') {
        $stmt = $pdo->prepare("UPDATE midias SET ocultar_pi = IF(ocultar_pi = 1, 0, 1) WHERE id = ?");
        $stmt->execute([$id]);
        senaiJsonResponse(['success' => true]);
    }

    $displayTime = max(1, min(300, (int)($data['display_time'] ?? 5)));
    $stmt = $pdo->prepare("UPDATE midias SET display_time = ? WHERE id = ?");
    $stmt->execute([$displayTime, $id]);
    senaiJsonResponse(['success' => true]);
} catch (Throwable $e) {
    senaiJsonResponse(['success' => false, 'message' => 'Erro ao atualizar mídia: ' . $e->getMessage()], 500);
}
