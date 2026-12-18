#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Script unificado para aplicar melhorias no projeto SENAI Totem / TV:
  1. Compatibilidade do .env (caminhos atuais e legados) em backend/core/config.php
  2. Retorno JSON seguro de erro 500 em backend/api/tv/feed.php
  3. Função resetarBancoDados() + .schema_ready_v8 em backend/core/db.php
  4. Diagnóstico real de HTTP 500, backoff e bloqueio de file:// nos players JS
  5. Criação de schema.sql (tabelas novas) e reset_db.php (reiniciar banco) na raiz
"""

from datetime import datetime
from pathlib import Path
import shutil
import sys


def read_text_preserve_eol(path: Path):
    raw = path.read_bytes()
    has_crlf = b"\r\n" in raw
    text = raw.decode("utf-8")
    return text.replace("\r\n", "\n"), ("\r\n" if has_crlf else "\n")


def write_text_preserve_eol(path: Path, text: str, eol: str):
    if eol == "\r\n":
        text = text.replace("\n", "\r\n")
    path.write_bytes(text.encode("utf-8"))


def backup_file(root: Path, backup_dir: Path, rel_path: str):
    src = root / rel_path
    if not src.is_file():
        return
    dst = backup_dir / rel_path
    dst.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(src, dst)


def apply_patch(root: Path, backup_dir: Path, rel_path: str, patches: list):
    target = root / rel_path
    if not target.is_file():
        print(f"[ERRO] Arquivo não encontrado: {rel_path}")
        return False

    content, eol = read_text_preserve_eol(target)
    original = content
    changes_made = 0

    for name, old_block, new_block, already_marker in patches:
        if already_marker in content:
            print(f"[SKIP] {rel_path} -> '{name}' já aplicado.")
            continue

        if old_block not in content:
            print(f"[AVISO] {rel_path} -> bloco esperado para '{name}' não encontrado.")
            continue

        content = content.replace(old_block, new_block, 1)
        changes_made += 1
        print(f"[OK] {rel_path} -> '{name}' aplicado.")

    if content != original and changes_made > 0:
        backup_file(root, backup_dir, rel_path)
        write_text_preserve_eol(target, content, eol)
        return True

    return False


def write_root_file(root: Path, backup_dir: Path, rel_path: str, content: str):
    target = root / rel_path
    if target.is_file():
        existing, eol = read_text_preserve_eol(target)
        if existing.strip() == content.strip():
            print(f"[SKIP] {rel_path} já está atualizado.")
            return False
        backup_file(root, backup_dir, rel_path)
        write_text_preserve_eol(target, content, eol)
        print(f"[OK] {rel_path} atualizado (backup salvo).")
        return True

    target.write_bytes(content.encode("utf-8"))
    print(f"[OK] {rel_path} criado na raiz.")
    return True


SCHEMA_SQL = r"""-- ============================================================================
-- SCHEMA OFICIAL DO BANCO DE DADOS — PAINEL SENAI (TODAS AS TABELAS NOVAS)
-- Charset: utf8mb4 | Engine: InnoDB
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `usuarios` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `usuario` VARCHAR(50) UNIQUE NOT NULL,
    `senha` VARCHAR(255) NOT NULL,
    `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `midias` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `arquivo` VARCHAR(255) NOT NULL,
    `tipo` ENUM('image','video') NOT NULL,
    `display_time` INT DEFAULT 5,
    `ocultar_pi` TINYINT(1) NOT NULL DEFAULT 0,
    `tamanho_bytes` BIGINT UNSIGNED DEFAULT NULL,
    `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `avisos` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `titulo` VARCHAR(120) NOT NULL DEFAULT 'COMUNICADO IMPORTANTE',
    `mensagem` TEXT NOT NULL,
    `prioridade` ENUM('info','warning','urgent') NOT NULL DEFAULT 'warning',
    `exibir_ticker` TINYINT(1) NOT NULL DEFAULT 1,
    `fixar_tela` TINYINT(1) NOT NULL DEFAULT 0,
    `display_time` INT NOT NULL DEFAULT 12,
    `inicio_em` DATETIME NOT NULL,
    `fim_em` DATETIME NOT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `salas_ensalamento` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `sala` VARCHAR(80) NOT NULL,
    `curso` VARCHAR(150) NOT NULL,
    `instrutor` VARCHAR(120) NOT NULL,
    `turno` VARCHAR(50) NOT NULL DEFAULT 'Noite',
    `status` ENUM('normal','substituicao','alterada','livre') NOT NULL DEFAULT 'normal',
    `ordem` INT NOT NULL DEFAULT 0,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `atualizado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `salas_config` (
    `id` INT PRIMARY KEY DEFAULT 1,
    `modo` ENUM('lista','imagem','ambos') NOT NULL DEFAULT 'lista',
    `titulo_painel` VARCHAR(120) NOT NULL DEFAULT 'MAPA DE SALAS E LABORATÓRIOS',
    `imagem_arquivo` VARCHAR(255) DEFAULT NULL,
    `display_time` INT NOT NULL DEFAULT 14,
    `filtrar_turno` TINYINT(1) NOT NULL DEFAULT 0,
    `atualizado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `salas_config` (`id`, `modo`, `titulo_painel`, `display_time`, `filtrar_turno`)
VALUES (1, 'lista', 'MAPA DE SALAS E LABORATÓRIOS', 14, 0);

CREATE TABLE IF NOT EXISTS `aniversariantes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nome` VARCHAR(120) NOT NULL,
    `setor_cargo` VARCHAR(120) NOT NULL DEFAULT 'Equipe SENAI',
    `dia` TINYINT UNSIGNED NOT NULL,
    `mes` TINYINT UNSIGNED NOT NULL,
    `foto` VARCHAR(255) DEFAULT NULL,
    `mensagem` TEXT DEFAULT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_mes_dia` (`mes`, `dia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `aniversariantes_config` (
    `id` INT PRIMARY KEY DEFAULT 1,
    `titulo` VARCHAR(120) NOT NULL DEFAULT 'ANIVERSARIANTES DO MÊS',
    `display_time` INT NOT NULL DEFAULT 12,
    `atualizado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `aniversariantes_config` (`id`, `titulo`, `display_time`)
VALUES (1, 'ANIVERSARIANTES DO MÊS', 12);

CREATE TABLE IF NOT EXISTS `eventos_calendario` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `titulo` VARCHAR(140) NOT NULL,
    `categoria` VARCHAR(60) NOT NULL DEFAULT 'Evento',
    `data_evento` DATE NOT NULL,
    `descricao` VARCHAR(255) DEFAULT NULL,
    `exibir_ticker` TINYINT(1) NOT NULL DEFAULT 1,
    `exibir_slide` TINYINT(1) NOT NULL DEFAULT 1,
    `display_time` INT NOT NULL DEFAULT 10,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_data_evento` (`data_evento`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cipa_config` (
    `id` INT PRIMARY KEY DEFAULT 1,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `data_ultimo_acidente` DATE NOT NULL DEFAULT '2026-01-01',
    `recorde_dias` INT NOT NULL DEFAULT 0,
    `epi_semana` VARCHAR(180) NOT NULL DEFAULT 'Óculos de Proteção, Protetor Auricular e Calçado de Segurança',
    `nr_destaque` VARCHAR(140) NOT NULL DEFAULT 'NR-12 • Segurança em Máquinas e Equipamentos',
    `dica_seguranca` VARCHAR(255) NOT NULL DEFAULT 'Antes de iniciar qualquer atividade em oficina ou laboratório, inspecione seus EPIs e realize o checklist da máquina.',
    `exibir_ticker` TINYINT(1) NOT NULL DEFAULT 1,
    `display_time` INT NOT NULL DEFAULT 12,
    `atualizado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `cipa_config` (`id`, `ativo`, `data_ultimo_acidente`, `recorde_dias`)
VALUES (1, 1, '2026-01-01', 0);

CREATE TABLE IF NOT EXISTS `turnos_intervalos_config` (
    `id` INT PRIMARY KEY DEFAULT 1,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `horarios_json` TEXT NOT NULL,
    `exibir_slide` TINYINT(1) NOT NULL DEFAULT 1,
    `exibir_ticker` TINYINT(1) NOT NULL DEFAULT 1,
    `display_time` INT NOT NULL DEFAULT 10,
    `atualizado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `turnos_intervalos_config` (`id`, `ativo`, `horarios_json`, `exibir_slide`, `exibir_ticker`, `display_time`)
VALUES (
    1,
    1,
    '[{"label":"Intervalo Manhã","tipo":"intervalo","inicio":"09:30","fim":"09:50","mensagem":"Intervalo do turno da Manhã em andamento."},{"label":"Troca de Turno (Manhã → Tarde)","tipo":"troca","inicio":"11:45","fim":"13:15","mensagem":"Troca de turno: encerramento da Manhã e recepção das turmas da Tarde."},{"label":"Intervalo Tarde","tipo":"intervalo","inicio":"15:30","fim":"15:50","mensagem":"Intervalo do turno da Tarde em andamento."},{"label":"Troca de Turno (Tarde → Noite)","tipo":"troca","inicio":"17:45","fim":"19:00","mensagem":"Troca de turno: bem-vindos alunos do turno da Noite!"},{"label":"Intervalo Noite","tipo":"intervalo","inicio":"20:40","fim":"21:00","mensagem":"Intervalo do turno da Noite em andamento."}]',
    1,
    1,
    10
);

CREATE TABLE IF NOT EXISTS `tv_devices` (
    `device_id` VARCHAR(64) PRIMARY KEY,
    `device_name` VARCHAR(100) NOT NULL DEFAULT 'TV Principal',
    `client_mode` VARCHAR(20) NOT NULL DEFAULT 'normal',
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `app_version` VARCHAR(32) DEFAULT NULL,
    `last_seen` DATETIME NOT NULL,
    `first_seen` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `unidade_fechada_config` (
    `id` INT PRIMARY KEY DEFAULT 1,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `inicio` VARCHAR(5) NOT NULL DEFAULT '23:00',
    `fim` VARCHAR(5) NOT NULL DEFAULT '05:30',
    `domingo_fechado` TINYINT(1) NOT NULL DEFAULT 1,
    `sabado_fechado` TINYINT(1) NOT NULL DEFAULT 0,
    `titulo` VARCHAR(140) NOT NULL DEFAULT 'SENAI UBERABA • UNIDADE EM REPOUSO',
    `mensagem` VARCHAR(255) NOT NULL DEFAULT 'Atividades encerradas no momento. Retornamos no próximo turno!',
    `atualizado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `unidade_fechada_config` (`id`, `ativo`, `inicio`, `fim`, `domingo_fechado`, `sabado_fechado`)
VALUES (1, 1, '23:00', '05:30', 1, 0);

SET FOREIGN_KEY_CHECKS = 1;
-- Nota: Ao acessar index.php ou executar reset_db.php, o usuário 'admin' é criado automaticamente
-- usando ADMIN_DEFAULT_PASS do arquivo .env (padrão: Senai@2026) caso a tabela usuarios esteja vazia.
"""


RESET_DB_PHP = r"""<?php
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
"""


def main():
    root = Path(__file__).resolve().parent
    if not (root / "backend").is_dir() or not (root / "tv").is_dir():
        root = Path.cwd()

    if not (root / "backend").is_dir() or not (root / "tv").is_dir():
        print("[ERRO] Execute este script na raiz do projeto (onde ficam as pastas 'backend/' e 'tv/').")
        sys.exit(1)

    timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
    backup_dir = root / f".backup_melhorias_{timestamp}"

    print(f"Projeto detectado em: {root}")
    print("-" * 65)

    # ------------------------------------------------------------------
    # 1. backend/core/config.php
    # ------------------------------------------------------------------
    config_patches = [
        (
            "Incluir caminhos legados do .env (admin/.env e admin/php/.env)",
            """        $candidates = [
            dirname(__DIR__, 2) . '/.env', // Raiz do projeto (ex: /Totem/.env)
            dirname(__DIR__, 1) . '/.env', // /Totem/admin/.env
            __DIR__ . '/.env',             // /Totem/admin/php/.env
            dirname(__DIR__, 3) . '/.env', // Um nível acima do projeto (fora da webroot)
        ];""",
            """        $candidates = [
            dirname(__DIR__, 2) . '/.env',           // Raiz do projeto (ex: /Totem/.env)
            dirname(__DIR__, 1) . '/.env',           // /Totem/backend/.env
            __DIR__ . '/.env',                       // /Totem/backend/core/.env
            dirname(__DIR__, 2) . '/admin/.env',     // Legado: /Totem/admin/.env
            dirname(__DIR__, 2) . '/admin/php/.env', // Legado: /Totem/admin/php/.env
            dirname(__DIR__, 3) . '/.env',           // Um nível acima do projeto (fora da webroot)
        ];""",
            "dirname(__DIR__, 2) . '/admin/.env'",
        )
    ]

    # ------------------------------------------------------------------
    # 2. backend/core/db.php
    # ------------------------------------------------------------------
    db_patches = [
        (
            "Permitir getDB(false) e atualizar flag .schema_ready_v8",
            """function getDB() {""",
            """function getDB(bool $ensureSchema = true) {""",
            "function getDB(bool $ensureSchema = true)",
        ),
        (
            "Usar .schema_ready_v8 condicionado a $ensureSchema",
            """        senaiEnsureDir(BACKEND_CACHE_DIR);
        $schemaFlag = BACKEND_CACHE_DIR . '/.schema_ready_v7';
        if (!is_file($schemaFlag)) {
            criarTabelas($pdo);
            @file_put_contents($schemaFlag, '1');
        }""",
            """        if ($ensureSchema) {
            senaiEnsureDir(BACKEND_CACHE_DIR);
            $schemaFlag = BACKEND_CACHE_DIR . '/.schema_ready_v8';
            if (!is_file($schemaFlag)) {
                criarTabelas($pdo);
                @file_put_contents($schemaFlag, '1');
            }
        }""",
            ".schema_ready_v8",
        ),
        (
            "Adicionar função resetarBancoDados() em backend/core/db.php",
            """    $stmt = $pdo->query("SELECT COUNT(*) FROM usuarios");
    $count = $stmt->fetchColumn();
    if ($count == 0) {
        $defaultPass = senaiEnv('ADMIN_DEFAULT_PASS', 'Senai@2026') ?: 'Senai@2026';
        $senhaHash = password_hash($defaultPass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO usuarios (usuario, senha) VALUES (?, ?)");
        $stmt->execute(['admin', $senhaHash]);
    }
}""",
            """    $stmt = $pdo->query("SELECT COUNT(*) FROM usuarios");
    $count = $stmt->fetchColumn();
    if ($count == 0) {
        $defaultPass = senaiEnv('ADMIN_DEFAULT_PASS', 'Senai@2026') ?: 'Senai@2026';
        $senhaHash = password_hash($defaultPass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO usuarios (usuario, senha) VALUES (?, ?)");
        $stmt->execute(['admin', $senhaHash]);
    }
}

function resetarBancoDados(PDO $pdo, bool $clearCache = false): array {
    $dropped = [];
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
    try {
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $tbl) {
            $safeTbl = str_replace('`', '``', (string)$tbl);
            $pdo->exec("DROP TABLE IF EXISTS `{$safeTbl}`");
            $dropped[] = (string)$tbl;
        }
    } finally {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    }

    foreach (glob(BACKEND_CACHE_DIR . '/.schema_ready_*') ?: [] as $flagFile) {
        if (is_file($flagFile)) {
            @unlink($flagFile);
        }
    }

    if ($clearCache) {
        foreach (glob(BACKEND_CACHE_DIR . '/*.json') ?: [] as $jsonFile) {
            if (is_file($jsonFile)) {
                @unlink($jsonFile);
            }
        }
    }

    criarTabelas($pdo);
    senaiEnsureDir(BACKEND_CACHE_DIR);
    @file_put_contents(BACKEND_CACHE_DIR . '/.schema_ready_v8', '1');

    $created = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    return [
        'dropped' => $dropped,
        'created' => $created,
    ];
}""",
            "function resetarBancoDados(",
        ),
    ]

    # ------------------------------------------------------------------
    # 3. backend/api/tv/feed.php
    # ------------------------------------------------------------------
    feed_patches = [
        (
            "Garantir JSON válido no erro 500",
            """} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}""",
            """} catch (Throwable $e) {
    http_response_code(500);
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $json = json_encode(['success' => false, 'error' => $e->getMessage()], $flags);
    echo $json !== false ? $json : '{"success":false,"error":"Erro interno no feed.php"}';
}""",
            "JSON_INVALID_UTF8_SUBSTITUTE",
        )
    ]

    # ------------------------------------------------------------------
    # 4. tv/js/tv_player_pi.js
    # ------------------------------------------------------------------
    pi_patches = [
        (
            "Bloquear URLs file:/javascript:/vbscript: em getLocalUrl",
            """  getLocalUrl(path) {
    if (!path) return "";
    if (/^(https?:|\\/\\/)/i.test(path)) return path;
    if (this.basePath && path.indexOf(this.basePath) === 0) return path;
    const clean = path.replace(/^\\/+/, "");
    return this.basePath ? this.basePath + clean : "/" + clean;
  }""",
            """  getLocalUrl(path) {
    if (!path) return "";
    const raw = String(path).trim();
    if (/^(?:file|javascript|vbscript):/i.test(raw)) return "";
    if (/^(https?:|\\/\\/)/i.test(raw)) return raw;
    if (this.basePath && raw.indexOf(this.basePath) === 0) return raw;
    const clean = raw.replace(/^\\/+/, "");
    return this.basePath ? this.basePath + clean : "/" + clean;
  }""",
            "/^(?:file|javascript|vbscript):/i.test(raw)",
        ),
        (
            "Exibir erro real retornado pelo feed.php",
            """      const res = await this.fetchWithTimeout(
        url,
        {
          cache: "no-store",
          headers: { Pragma: "no-cache", "Cache-Control": "no-cache" },
        },
        8000,
      );
      if (!res.ok) throw new Error("Falha ao consultar tv_data.php");

      const data = await res.json();
      const rtt = this.getMonotonicMs() - reqStart;
      this.hasSyncedNetworkOnce = true;""",
            """      const res = await this.fetchWithTimeout(
        url,
        {
          cache: "no-store",
          headers: { Pragma: "no-cache", "Cache-Control": "no-cache" },
        },
        8000,
      );
      if (!res.ok) {
        let serverDetail = "";
        try {
          const errText = await res.text();
          try {
            const errJson = JSON.parse(errText);
            serverDetail = errJson.error || errJson.message || errText;
          } catch (_) {
            serverDetail = errText.slice(0, 200);
          }
        } catch (_) {}
        throw new Error(
          "HTTP " + res.status + (serverDetail ? " - " + serverDetail : ""),
        );
      }

      const data = await res.json();
      const rtt = this.getMonotonicMs() - reqStart;
      this.hasSyncedNetworkOnce = true;
      this.initialRetryDelay = 5000;""",
            "this.initialRetryDelay = 5000;",
        ),
        (
            "Logar erro de feed.php e aplicar backoff no retry inicial",
            """    } catch (error) {
      console.warn("Erro ao sincronizar tv_data.php:", error.message);
      if (!this.hasSyncedNetworkOnce && this.compiledQueue.length === 0) {
        this.loadOfflineCacheIfEmpty();
      }
      if (this.previousLocalHash === "" && !this.initialRetryTimeout) {
        this.initialRetryTimeout = setTimeout(() => {
          this.initialRetryTimeout = null;
          this.syncLocalContent();
        }, 5000);
      }
    } finally {""",
            """    } catch (error) {
      console.warn("Erro ao sincronizar feed.php:", error.message);
      if (!this.hasSyncedNetworkOnce && this.compiledQueue.length === 0) {
        this.loadOfflineCacheIfEmpty();
      }
      if (this.previousLocalHash === "" && !this.initialRetryTimeout) {
        this.initialRetryDelay = Math.min(
          30000,
          Math.round((this.initialRetryDelay || 5000) * 1.5),
        );
        this.initialRetryTimeout = setTimeout(() => {
          this.initialRetryTimeout = null;
          this.syncLocalContent();
        }, this.initialRetryDelay);
      }
    } finally {""",
            "Erro ao sincronizar feed.php:",
        ),
    ]

    # ------------------------------------------------------------------
    # 5. tv/js/tv_player.js
    # ------------------------------------------------------------------
    tv_patches = [
        (
            "Bloquear URLs file:/javascript:/vbscript: em getLocalUrl",
            """  getLocalUrl(path) {
    if (!path) return "";
    if (/^(https?:|\\/\\/)/i.test(path)) return path;
    if (this.basePath && path.startsWith(this.basePath)) return path;
    const clean = path.replace(/^\\/+/, "");
    return this.basePath ? this.basePath + clean : "/" + clean;
  }""",
            """  getLocalUrl(path) {
    if (!path) return "";
    const raw = String(path).trim();
    if (/^(?:file|javascript|vbscript):/i.test(raw)) return "";
    if (/^(https?:|\\/\\/)/i.test(raw)) return raw;
    if (this.basePath && raw.startsWith(this.basePath)) return raw;
    const clean = raw.replace(/^\\/+/, "");
    return this.basePath ? this.basePath + clean : "/" + clean;
  }""",
            "/^(?:file|javascript|vbscript):/i.test(raw)",
        ),
        (
            "Exibir erro real retornado pelo feed.php",
            """      const res = await fetch(url, {
        cache: "no-store",
        headers: { Pragma: "no-cache", "Cache-Control": "no-cache" },
      });
      if (!res.ok) throw new Error("Falha ao consultar tv_data.php");""",
            """      const res = await fetch(url, {
        cache: "no-store",
        headers: { Pragma: "no-cache", "Cache-Control": "no-cache" },
      });
      if (!res.ok) {
        let serverDetail = "";
        try {
          const errText = await res.text();
          try {
            const errJson = JSON.parse(errText);
            serverDetail = errJson.error || errJson.message || errText;
          } catch (_) {
            serverDetail = errText.slice(0, 200);
          }
        } catch (_) {}
        throw new Error(
          `HTTP ${res.status}${serverDetail ? " - " + serverDetail : ""}`,
        );
      }""",
            'let serverDetail = "";',
        ),
        (
            "Atualizar mensagem de log para feed.php",
            """    } catch (error) {
      console.warn("Erro ao sincronizar tv_data.php:", error.message);
    } finally {""",
            """    } catch (error) {
      console.warn("Erro ao sincronizar feed.php:", error.message);
    } finally {""",
            "Erro ao sincronizar feed.php:",
        ),
    ]

    # ------------------------------------------------------------------
    # 6. tv/js/drops_engine.js
    # ------------------------------------------------------------------
    drops_patches = [
        (
            "Bloquear URLs file:/javascript:/vbscript: em resolveAsset",
            """  resolveAsset(path) {
    if (!path) return null;
    if (/^(https?:|\\/\\/|data:)/i.test(path)) {
      return this.proxyMediaUrl(path);
    }
    if (typeof window.getLocalUrl === "function") {
      return window.getLocalUrl(path);
    }
    const cleanPath = path.replace(/^\\/+/, "");
    if (window.location.pathname.includes("/tv/") || window.location.pathname.includes("/user/")) {
      return `../${cleanPath}`;
    }
    return `./${cleanPath}`;
  }""",
            """  resolveAsset(path) {
    if (!path) return null;
    const raw = String(path).trim();
    if (/^(?:file|javascript|vbscript):/i.test(raw)) return null;
    if (/^(https?:|\\/\\/|data:)/i.test(raw)) {
      return this.proxyMediaUrl(raw);
    }
    if (typeof window.getLocalUrl === "function") {
      return window.getLocalUrl(raw);
    }
    const cleanPath = raw.replace(/^\\/+/, "");
    if (window.location.pathname.includes("/tv/") || window.location.pathname.includes("/user/")) {
      return `../${cleanPath}`;
    }
    return `./${cleanPath}`;
  }""",
            "/^(?:file|javascript|vbscript):/i.test(raw)",
        )
    ]

    modified_count = 0
    for rel_path, plist in [
        ("backend/core/config.php", config_patches),
        ("backend/core/db.php", db_patches),
        ("backend/api/tv/feed.php", feed_patches),
        ("tv/js/tv_player_pi.js", pi_patches),
        ("tv/js/tv_player.js", tv_patches),
        ("tv/js/drops_engine.js", drops_patches),
    ]:
        if apply_patch(root, backup_dir, rel_path, plist):
            modified_count += 1

    # Cria/atualiza arquivos na raiz
    if write_root_file(root, backup_dir, "schema.sql", SCHEMA_SQL):
        modified_count += 1
    if write_root_file(root, backup_dir, "reset_db.php", RESET_DB_PHP):
        modified_count += 1

    print("-" * 65)
    if modified_count > 0:
        print(f"Concluído! {modified_count} arquivo(s) atualizado(s)/criado(s).")
        if backup_dir.exists():
            print(f"Backup salvo em: {backup_dir}")
    else:
        print("Nenhuma modificação necessária (arquivos já estão atualizados).")

    # Diagnóstico rápido do .env local
    env_locations = [
        root / ".env",
        root / "backend" / ".env",
        root / "backend" / "core" / ".env",
        root / "admin" / ".env",
        root / "admin" / "php" / ".env",
        root.parent / ".env",
    ]
    found_envs = [str(p) for p in env_locations if p.is_file()]
    print("\nVerificação do arquivo .env:")
    if found_envs:
        for env_p in found_envs:
            print(f"  [ENCONTRADO] {env_p}")
    else:
        print("  [ATENÇÃO] Nenhum arquivo .env encontrado localmente.")
        print("  Garanta que exista o .env no servidor em /Totem/.env com DB_HOST, DB_USER, DB_PASS e DB_NAME.")


if __name__ == "__main__":
    main()