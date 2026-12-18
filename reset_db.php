<?php
/**
 * reset_db.php — Ferramenta para limpar tabelas antigas e reiniciar o banco de dados
 * Cria todas as 12 tabelas novas do Painel SENAI usando backend/core/db.php.
 *
 * Uso via terminal (CLI):
 *   php reset_db.php --confirm
 *   php reset_db.php --confirm --clear-cache
 *
 * Uso via navegador:
 *   Acesse /reset_db.php, informe a senha administrativa e confirme digitando REINICIAR.
 */

require_once __DIR__ . '/backend/core/config.php';
require_once __DIR__ . '/backend/core/db.php';

if (PHP_SAPI === 'cli') {
    $args = $_SERVER['argv'] ?? [];
    if (!in_array('--confirm', $args, true)) {
        fwrite(STDERR, "Uso: php reset_db.php --confirm [--clear-cache]\n");
        exit(1);
    }
    $clearCache = in_array('--clear-cache', $args, true);
    $pdo = getDB(false);
    $result = resetarBancoDados($pdo, $clearCache);
    echo "Tabelas removidas (" . count($result['dropped']) . "): " . implode(', ', $result['dropped']) . "\n";
    echo "Tabelas recriadas (" . count($result['created']) . "): " . implode(', ', $result['created']) . "\n";
    exit(0);
}

require_once __DIR__ . '/backend/core/session.php';

if (empty($_SESSION['reset_csrf'])) {
    $_SESSION['reset_csrf'] = bin2hex(random_bytes(24));
}

$envError = defined('DB_ENV_ERROR') ? DB_ENV_ERROR : '';
$pdo = null;
$dbConnectError = '';
$currentTables = [];

if ($envError === '') {
    try {
        $pdo = getDB(false);
        $currentTables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        $dbConnectError = $e->getMessage();
    }
}

$feedback = null;
$resultInfo = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    $csrf = (string)($_POST['csrf'] ?? '');
    $confirmText = strtoupper(trim((string)($_POST['confirm_text'] ?? '')));
    $senha = (string)($_POST['admin_password'] ?? '');
    $clearCache = !empty($_POST['clear_cache']);

    if (!hash_equals($_SESSION['reset_csrf'], $csrf)) {
        $feedback = ['type' => 'danger', 'msg' => 'Token de segurança inválido. Recarregue a página e tente novamente.'];
    } elseif ($confirmText !== 'REINICIAR') {
        $feedback = ['type' => 'warning', 'msg' => 'Digite exatamente REINICIAR no campo de confirmação.'];
    } elseif ($senha === '') {
        $feedback = ['type' => 'warning', 'msg' => 'Informe a senha administrativa para confirmar o reset.'];
    } else {
        $authenticated = false;
        try {
            $stmt = $pdo->prepare("SELECT senha FROM usuarios WHERE usuario = 'admin' LIMIT 1");
            $stmt->execute();
            $hash = $stmt->fetchColumn();
            if ($hash !== false) {
                $authenticated = password_verify($senha, (string)$hash);
            } else {
                $envAdmin = senaiEnv('ADMIN_DEFAULT_PASS', 'Senai@2026') ?: 'Senai@2026';
                $authenticated = hash_equals($envAdmin, $senha);
            }
        } catch (Throwable $e) {
            // Caso a tabela usuarios ainda não exista ou esteja em formato antigo, valida pelo .env
            $envAdmin = senaiEnv('ADMIN_DEFAULT_PASS', '');
            $authenticated = ($envAdmin !== '' && hash_equals($envAdmin, $senha))
                || (DB_PASS !== '' && hash_equals(DB_PASS, $senha));
        }

        if (!$authenticated) {
            $feedback = ['type' => 'danger', 'msg' => 'Senha incorreta.'];
        } else {
            try {
                $resultInfo = resetarBancoDados($pdo, $clearCache);
                $currentTables = $resultInfo['created'];
                $_SESSION['reset_csrf'] = bin2hex(random_bytes(24));
                $feedback = [
                    'type' => 'success',
                    'msg' => 'Banco de dados reiniciado com sucesso! Todas as tabelas antigas foram limpas e as novas tabelas foram criadas.'
                ];
            } catch (Throwable $e) {
                $feedback = ['type' => 'danger', 'msg' => 'Erro ao reiniciar banco: ' . $e->getMessage()];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reiniciar Banco de Dados - SENAI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #061326 0%, #0b1c36 100%);
            min-height: 100vh;
            color: #0f172a;
            display: flex;
            align-items: center;
            padding: 2rem 1rem;
        }
        .reset-card {
            max-width: 760px;
            width: 100%;
            margin: 0 auto;
            border-radius: 16px;
            overflow: hidden;
            border: 1px solid rgba(255,255,255,.15);
            box-shadow: 0 24px 60px rgba(0,0,0,.45);
        }
        .hazard-strip {
            height: 8px;
            background: repeating-linear-gradient(-45deg, #f59e0b, #f59e0b 14px, #111827 14px, #111827 28px);
        }
    </style>
</head>
<body>
    <div class="card reset-card border-0">
        <div class="hazard-strip"></div>
        <div class="card-header bg-dark text-white p-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h4 class="mb-1 fw-bold"><i class="fas fa-database text-warning me-2"></i>Reiniciar Banco de Dados (SENAI)</h4>
                <small class="text-white-50">Remove todas as tabelas antigas e cria as 12 tabelas novas do sistema.</small>
            </div>
            <a href="./index.php" class="btn btn-sm btn-outline-light">Voltar ao Portal</a>
        </div>
        <div class="card-body p-4 bg-white">
            <?php if ($envError !== ''): ?>
                <div class="alert alert-danger">
                    <strong>Erro no .env:</strong> <?= htmlspecialchars($envError, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php elseif ($dbConnectError !== ''): ?>
                <div class="alert alert-danger">
                    <strong>Erro de conexão com o banco:</strong> <?= htmlspecialchars($dbConnectError, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if ($feedback): ?>
                <div class="alert alert-<?= htmlspecialchars($feedback['type'], ENT_QUOTES, 'UTF-8') ?> fw-semibold">
                    <?= htmlspecialchars($feedback['msg'], ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if ($resultInfo): ?>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="p-3 border rounded bg-light h-100">
                            <h6 class="fw-bold text-danger small text-uppercase mb-2">
                                <i class="fas fa-trash-alt me-1"></i>Tabelas Antigas Removidas (<?= count($resultInfo['dropped']) ?>)
                            </h6>
                            <div class="small font-monospace text-muted">
                                <?= $resultInfo['dropped'] ? htmlspecialchars(implode(', ', $resultInfo['dropped']), ENT_QUOTES, 'UTF-8') : 'Nenhuma tabela anterior existia.' ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 border rounded bg-light h-100">
                            <h6 class="fw-bold text-success small text-uppercase mb-2">
                                <i class="fas fa-check-circle me-1"></i>Novas Tabelas Criadas (<?= count($resultInfo['created']) ?>)
                            </h6>
                            <div class="small font-monospace text-dark">
                                <?= htmlspecialchars(implode(', ', $resultInfo['created']), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="mb-4 p-3 rounded border bg-light">
                <div class="small fw-bold text-uppercase text-muted mb-1">
                    Tabelas atualmente no banco (<?= count($currentTables) ?>):
                </div>
                <div class="small font-monospace text-dark">
                    <?= $currentTables ? htmlspecialchars(implode(', ', $currentTables), ENT_QUOTES, 'UTF-8') : 'Nenhuma tabela encontrada.' ?>
                </div>
            </div>

            <?php if ($pdo instanceof PDO): ?>
                <div class="alert alert-warning small">
                    <i class="fas fa-exclamation-triangle me-1"></i>
                    <strong>Atenção:</strong> esta ação executa <code>DROP TABLE</code> em todas as tabelas existentes no banco configurado no <code>.env</code> (<code><?= htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') ?></code>) e recria a estrutura limpa com os padrões iniciais.
                </div>

                <form method="post" class="row g-3">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['reset_csrf'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="col-md-6">
                        <label for="admin_password" class="form-label fw-bold small text-uppercase">Senha Administrativa</label>
                        <input type="password" class="form-control" id="admin_password" name="admin_password"
                            placeholder="Senha do admin (ou ADMIN_DEFAULT_PASS)" required>
                    </div>

                    <div class="col-md-6">
                        <label for="confirm_text" class="form-label fw-bold small text-uppercase">Confirmação</label>
                        <input type="text" class="form-control font-monospace" id="confirm_text" name="confirm_text"
                            placeholder="Digite REINICIAR" required autocomplete="off">
                    </div>

                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="clear_cache" name="clear_cache" value="1" checked>
                            <label class="form-check-label small fw-semibold" for="clear_cache">
                                Limpar também os caches JSON em <code>backend/cache/</code> (notícias, IA e alertas)
                            </label>
                        </div>
                    </div>

                    <div class="col-12 d-flex justify-content-end gap-2 pt-2">
                        <a href="./admin/index.php" class="btn btn-outline-secondary">Ir para o Admin</a>
                        <button type="submit" class="btn btn-danger fw-bold px-4">
                            <i class="fas fa-rotate me-2"></i>Limpar Tabelas Antigas e Recriar Banco
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
