-- ============================================================================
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
