<?php
require_once dirname(__DIR__, 2) . '/core/session.php';
require_once dirname(__DIR__, 2) . '/core/db.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    senaiJsonResponse(['success' => false, 'message' => 'Método não permitido.'], 405);
}

$now = time();
$attempts = (int)($_SESSION['login_attempts'] ?? 0);
$lockedUntil = (int)($_SESSION['login_locked_until'] ?? 0);

if ($lockedUntil > $now) {
    $wait = $lockedUntil - $now;
    senaiJsonResponse([
        'success' => false,
        'message' => "Muitas tentativas inválidas. Aguarde {$wait}s e tente novamente."
    ], 429);
}

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$usuario = trim((string)($data['usuario'] ?? 'admin'));
$senha = (string)($data['senha'] ?? '');

if ($senha === '') {
    senaiJsonResponse(['success' => false, 'message' => 'Informe a senha.'], 400);
}

try {
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT id, usuario, senha FROM usuarios WHERE usuario = ? LIMIT 1");
    $stmt->execute([$usuario !== '' ? $usuario : 'admin']);
    $user = $stmt->fetch();

    if ($user && password_verify($senha, $user['senha'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user'] = $user['usuario'];
        $_SESSION['LAST_ACTIVITY'] = $now;
        $_SESSION['CREATED'] = $now;
        unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);

        senaiJsonResponse(['success' => true]);
    }

    $attempts++;
    $_SESSION['login_attempts'] = $attempts;
    if ($attempts >= 8) {
        $_SESSION['login_locked_until'] = $now + 60;
        $_SESSION['login_attempts'] = 0;
    }

    senaiJsonResponse(['success' => false, 'message' => 'Senha incorreta.'], 401);
} catch (Throwable $e) {
    senaiJsonResponse(['success' => false, 'message' => 'Erro interno ao autenticar.'], 500);
}
