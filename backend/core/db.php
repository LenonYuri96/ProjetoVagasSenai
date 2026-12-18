<?php
require_once __DIR__ . '/config.php';

function getDB(bool $ensureSchema = true) {
    static $pdo = null;
    if ($pdo === null) {
        if (defined('DB_ENV_ERROR') && DB_ENV_ERROR !== '') {
            senaiJsonResponse(['success' => false, 'error' => DB_ENV_ERROR], 500);
        }

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ];

        $portPart = (defined('DB_PORT') && DB_PORT !== '' && DB_PORT !== '3306') ? ';port=' . DB_PORT : '';
        $dsn = "mysql:host=" . DB_HOST . $portPart . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            if (DB_NAME !== '' && ((int)($e->errorInfo[1] ?? 0) === 1049 || strpos($e->getMessage(), '1049') !== false)) {
                try {
                    $rootPdo = new PDO("mysql:host=" . DB_HOST . $portPart . ";charset=utf8mb4", DB_USER, DB_PASS, $options);
                    $dbSafe = str_replace('`', '``', DB_NAME);
                    $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbSafe}` DEFAULT CHARACTER SET utf8mb4 DEFAULT COLLATE utf8mb4_unicode_ci");
                    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                } catch (PDOException $e2) {
                    $debug = senaiEnv('APP_DEBUG', '0') === '1';
                    senaiJsonResponse([
                        'success' => false,
                        'error' => $debug ? ('Erro ao criar/conectar no banco: ' . $e2->getMessage()) : 'Erro ao inicializar banco de dados.'
                    ], 500);
                }
            } else {
                $debug = senaiEnv('APP_DEBUG', '0') === '1';
                senaiJsonResponse([
                    'success' => false,
                    'error' => $debug ? ('Erro de conexão: ' . $e->getMessage()) : 'Erro de conexão com o banco de dados. Verifique o .env.'
                ], 500);
            }
        }

        if ($ensureSchema) {
            senaiEnsureDir(BACKEND_CACHE_DIR);
            $schemaFlag = BACKEND_CACHE_DIR . '/.schema_ready_v9';
            if (!is_file($schemaFlag)) {
                criarTabelas($pdo);
                @file_put_contents($schemaFlag, '1');
            }
        }
    }
    return $pdo;
}

function criarTabelas(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS usuarios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            usuario VARCHAR(50) UNIQUE NOT NULL,
            senha VARCHAR(255) NOT NULL,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS midias (
            id INT AUTO_INCREMENT PRIMARY KEY,
            arquivo VARCHAR(255) NOT NULL,
            tipo ENUM('image','video') NOT NULL,
            display_time INT DEFAULT 5,
            ocultar_pi TINYINT(1) NOT NULL DEFAULT 0,
            tamanho_bytes BIGINT UNSIGNED DEFAULT NULL,
            uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS avisos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titulo VARCHAR(120) NOT NULL DEFAULT 'COMUNICADO IMPORTANTE',
            mensagem TEXT NOT NULL,
            prioridade ENUM('info','warning','urgent') NOT NULL DEFAULT 'warning',
            exibir_ticker TINYINT(1) NOT NULL DEFAULT 1,
            fixar_tela TINYINT(1) NOT NULL DEFAULT 0,
            display_time INT NOT NULL DEFAULT 12,
            inicio_em DATETIME NOT NULL,
            fim_em DATETIME NOT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS salas_ensalamento (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sala VARCHAR(80) NOT NULL,
            curso VARCHAR(150) NOT NULL,
            instrutor VARCHAR(120) NOT NULL,
            turno VARCHAR(50) NOT NULL DEFAULT 'Noite',
            status ENUM('normal','substituicao','alterada','livre') NOT NULL DEFAULT 'normal',
            ordem INT NOT NULL DEFAULT 0,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS salas_config (
            id INT PRIMARY KEY DEFAULT 1,
            modo ENUM('lista','imagem','ambos') NOT NULL DEFAULT 'lista',
            titulo_painel VARCHAR(120) NOT NULL DEFAULT 'MAPA DE SALAS E LABORATÓRIOS',
            imagem_arquivo VARCHAR(255) DEFAULT NULL,
            display_time INT NOT NULL DEFAULT 14,
            filtrar_turno TINYINT(1) NOT NULL DEFAULT 0,
            atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        INSERT IGNORE INTO salas_config (id, modo, titulo_painel, display_time, filtrar_turno)
        VALUES (1, 'lista', 'MAPA DE SALAS E LABORATÓRIOS', 14, 0)
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS aniversariantes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nome VARCHAR(120) NOT NULL,
            setor_cargo VARCHAR(120) NOT NULL DEFAULT 'Equipe SENAI',
            dia TINYINT UNSIGNED NOT NULL,
            mes TINYINT UNSIGNED NOT NULL,
            foto VARCHAR(255) DEFAULT NULL,
            mensagem TEXT DEFAULT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_mes_dia (mes, dia)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS aniversariantes_config (
            id INT PRIMARY KEY DEFAULT 1,
            titulo VARCHAR(120) NOT NULL DEFAULT 'ANIVERSARIANTES DO MÊS',
            display_time INT NOT NULL DEFAULT 12,
            atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        INSERT IGNORE INTO aniversariantes_config (id, titulo, display_time)
        VALUES (1, 'ANIVERSARIANTES DO MÊS', 12)
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS eventos_calendario (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titulo VARCHAR(140) NOT NULL,
            categoria VARCHAR(60) NOT NULL DEFAULT 'Evento',
            data_evento DATE NOT NULL,
            descricao VARCHAR(255) DEFAULT NULL,
            exibir_ticker TINYINT(1) NOT NULL DEFAULT 1,
            exibir_slide TINYINT(1) NOT NULL DEFAULT 1,
            display_time INT NOT NULL DEFAULT 10,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_data_evento (data_evento)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cipa_config (
            id INT PRIMARY KEY DEFAULT 1,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            data_ultimo_acidente DATE NOT NULL DEFAULT '2026-01-01',
            recorde_dias INT NOT NULL DEFAULT 0,
            epi_semana VARCHAR(180) NOT NULL DEFAULT 'Óculos de Proteção, Protetor Auricular e Calçado de Segurança',
            nr_destaque VARCHAR(140) NOT NULL DEFAULT 'NR-12 • Segurança em Máquinas e Equipamentos',
            dica_seguranca VARCHAR(255) NOT NULL DEFAULT 'Antes de iniciar qualquer atividade em oficina ou laboratório, inspecione seus EPIs e realize o checklist da máquina.',
            exibir_ticker TINYINT(1) NOT NULL DEFAULT 1,
            display_time INT NOT NULL DEFAULT 12,
            atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        INSERT IGNORE INTO cipa_config (id, ativo, data_ultimo_acidente, recorde_dias)
        VALUES (1, 1, '2026-01-01', 0)
    ");

    $defaultHorarios = json_encode([
        ['label' => 'Intervalo Manhã', 'tipo' => 'intervalo', 'inicio' => '09:30', 'fim' => '09:50', 'mensagem' => 'Intervalo do turno da Manhã em andamento.'],
        ['label' => 'Troca de Turno (Manhã → Tarde)', 'tipo' => 'troca', 'inicio' => '11:45', 'fim' => '13:15', 'mensagem' => 'Troca de turno: encerramento da Manhã e recepção das turmas da Tarde.'],
        ['label' => 'Intervalo Tarde', 'tipo' => 'intervalo', 'inicio' => '15:30', 'fim' => '15:50', 'mensagem' => 'Intervalo do turno da Tarde em andamento.'],
        ['label' => 'Troca de Turno (Tarde → Noite)', 'tipo' => 'troca', 'inicio' => '17:45', 'fim' => '19:00', 'mensagem' => 'Troca de turno: bem-vindos alunos do turno da Noite!'],
        ['label' => 'Intervalo Noite', 'tipo' => 'intervalo', 'inicio' => '20:40', 'fim' => '21:00', 'mensagem' => 'Intervalo do turno da Noite em andamento.'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS turnos_intervalos_config (
            id INT PRIMARY KEY DEFAULT 1,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            horarios_json TEXT NOT NULL,
            exibir_slide TINYINT(1) NOT NULL DEFAULT 1,
            exibir_ticker TINYINT(1) NOT NULL DEFAULT 1,
            display_time INT NOT NULL DEFAULT 10,
            atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $stmtInt = $pdo->prepare("
        INSERT IGNORE INTO turnos_intervalos_config (id, ativo, horarios_json, exibir_slide, exibir_ticker, display_time)
        VALUES (1, 1, ?, 1, 1, 10)
    ");
    $stmtInt->execute([$defaultHorarios]);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS tv_devices (
            device_id VARCHAR(64) PRIMARY KEY,
            device_name VARCHAR(100) NOT NULL DEFAULT 'TV Principal',
            client_mode VARCHAR(20) NOT NULL DEFAULT 'normal',
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent VARCHAR(255) DEFAULT NULL,
            app_version VARCHAR(32) DEFAULT NULL,
            last_seen DATETIME NOT NULL,
            first_seen DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS unidade_fechada_config (
            id INT PRIMARY KEY DEFAULT 1,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            inicio VARCHAR(5) NOT NULL DEFAULT '23:00',
            fim VARCHAR(5) NOT NULL DEFAULT '05:30',
            domingo_fechado TINYINT(1) NOT NULL DEFAULT 1,
            sabado_fechado TINYINT(1) NOT NULL DEFAULT 0,
            titulo VARCHAR(140) NOT NULL DEFAULT 'SENAI UBERABA • UNIDADE EM REPOUSO',
            mensagem VARCHAR(255) NOT NULL DEFAULT 'Atividades encerradas no momento. Retornamos no próximo turno!',
            atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        INSERT IGNORE INTO unidade_fechada_config (id, ativo, inicio, fim, domingo_fechado, sabado_fechado)
        VALUES (1, 1, '23:00', '05:30', 1, 0)
    ");


    $pdo->exec("
        CREATE TABLE IF NOT EXISTS funcionarios_destaque (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nome VARCHAR(120) NOT NULL,
            cargo_setor VARCHAR(120) NOT NULL DEFAULT 'Equipe SENAI',
            categoria VARCHAR(80) NOT NULL DEFAULT 'Inovação Tecnológica',
            titulo_inovacao VARCHAR(150) NOT NULL,
            o_que_foi_feito TEXT NOT NULL,
            como_funciona TEXT NOT NULL,
            impacto VARCHAR(255) DEFAULT NULL,
            periodo VARCHAR(60) DEFAULT NULL,
            foto VARCHAR(255) DEFAULT NULL,
            display_time INT NOT NULL DEFAULT 15,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS conheca_colaboradores (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nome VARCHAR(120) NOT NULL,
            cargo_area VARCHAR(120) NOT NULL DEFAULT 'Instrutor SENAI',
            especialidade VARCHAR(140) DEFAULT NULL,
            aniversario VARCHAR(20) DEFAULT NULL,
            tempo_senai VARCHAR(50) DEFAULT NULL,
            clube_coracao VARCHAR(80) DEFAULT NULL,
            hobby VARCHAR(150) DEFAULT NULL,
            gostos VARCHAR(180) DEFAULT NULL,
            curiosidade VARCHAR(220) DEFAULT NULL,
            frase_alunos VARCHAR(255) DEFAULT NULL,
            foto VARCHAR(255) DEFAULT NULL,
            display_time INT NOT NULL DEFAULT 13,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS projetos_alunos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titulo VARCHAR(150) NOT NULL,
            curso_turma VARCHAR(140) NOT NULL DEFAULT 'Curso Técnico SENAI',
            equipe VARCHAR(220) NOT NULL,
            evento VARCHAR(100) NOT NULL DEFAULT 'Mundo SENAI / TCC',
            problema_resolve TEXT NOT NULL,
            foto VARCHAR(255) DEFAULT NULL,
            display_time INT NOT NULL DEFAULT 14,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS mural_vagas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titulo_vaga VARCHAR(140) NOT NULL,
            empresa VARCHAR(120) NOT NULL,
            tipo VARCHAR(60) NOT NULL DEFAULT 'Estágio',
            curso_area VARCHAR(140) NOT NULL DEFAULT 'Área Técnica',
            requisitos VARCHAR(255) DEFAULT NULL,
            contato VARCHAR(180) NOT NULL,
            validade DATE DEFAULT NULL,
            foto VARCHAR(255) DEFAULT NULL,
            display_time INT NOT NULL DEFAULT 14,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS desafio_5s (
            id INT AUTO_INCREMENT PRIMARY KEY,
            local_oficina VARCHAR(120) NOT NULL,
            pontuacao TINYINT UNSIGNED NOT NULL DEFAULT 100,
            selo VARCHAR(80) NOT NULL DEFAULT 'Padrão Ouro 5S',
            semana_ref VARCHAR(60) NOT NULL DEFAULT 'Semana Atual',
            observacao VARCHAR(255) DEFAULT NULL,
            foto VARCHAR(255) DEFAULT NULL,
            display_time INT NOT NULL DEFAULT 12,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS palavras_tecnicas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            termo VARCHAR(100) NOT NULL,
            categoria VARCHAR(80) NOT NULL DEFAULT 'Indústria & Qualidade',
            definicao VARCHAR(280) NOT NULL,
            exemplo VARCHAR(220) DEFAULT NULL,
            display_time INT NOT NULL DEFAULT 11,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    if ((int)$pdo->query("SELECT COUNT(*) FROM palavras_tecnicas")->fetchColumn() === 0) {
        $seedWords = [
            ['Poka-Yoke', 'Qualidade & Produção', 'Dispositivo ou método à prova de erros que impede a montagem ou operação incorreta antes que o defeito aconteça.', 'Ex.: Conector USB-C ou gabarito que só encaixa na posição correta.', 11],
            ['Setup SMED', 'Manutenção & Processos', 'Técnica de Troca Rápida de Ferramentas para reduzir ao máximo o tempo em que a máquina fica parada entre lotes.', 'Ex.: Deixar moldes e chaves pré-ajustados fora da máquina antes da troca.', 11],
            ['Bloqueio LOTO', 'Segurança (NR-10 / NR-12)', 'Lockout/Tagout: travamento mecânico com cadeado e etiqueta na fonte de energia para evitar religamento acidental na manutenção.', 'Ex.: Cadeado individual do técnico travando a chave geral do torno CNC.', 11],
            ['Kaizen', 'Melhoria Contínua', 'Filosofia japonesa de melhorar processos continuamente com pequenas mudanças práticas no dia a dia da oficina.', 'Ex.: Organizar ferramentas em painel de sombras para achar tudo em 3 segundos.', 11],
        ];
        $wStmt = $pdo->prepare("INSERT INTO palavras_tecnicas (termo, categoria, definicao, exemplo, display_time, ativo) VALUES (?, ?, ?, ?, ?, 1)");
        foreach ($seedWords as $sw) {
            $wStmt->execute($sw);
        }
    }

    // Garante compatibilidade caso tabelas antigas já existam sem as colunas novas
    foreach ([
        "ALTER TABLE salas_config ADD COLUMN filtrar_turno TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE aniversariantes MODIFY COLUMN mensagem TEXT DEFAULT NULL",
        "ALTER TABLE avisos ADD COLUMN fixar_tela TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE midias ADD COLUMN ocultar_pi TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE midias ADD COLUMN tamanho_bytes BIGINT UNSIGNED DEFAULT NULL",
    ] as $alterSql) {
        try {
            $pdo->exec($alterSql);
        } catch (Throwable $e) {
        }
    }

    $stmt = $pdo->query("SELECT COUNT(*) FROM usuarios");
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
    @file_put_contents(BACKEND_CACHE_DIR . '/.schema_ready_v9', '1');

    $created = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    return [
        'dropped' => $dropped,
        'created' => $created,
    ];
}