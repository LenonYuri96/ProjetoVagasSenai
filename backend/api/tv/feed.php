<?php
date_default_timezone_set('America/Sao_Paulo');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
header('X-LiteSpeed-Cache-Control: no-cache');

require_once dirname(__DIR__, 2) . '/core/config.php';
require_once dirname(__DIR__, 2) . '/core/db.php';

function normalizeTurnoLabel($txt) {
    $t = mb_strtolower(trim((string)$txt), 'UTF-8');
    $t = strtr($t, ['ã' => 'a', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    return $t;
}

try {
    $pdo = getDB();
    $now = date('Y-m-d H:i:s');
    $todayStr = date('Y-m-d');
    $todayDt = new DateTimeImmutable($todayStr);
    $mesAtual = (int)date('n');
    $diaAtual = (int)date('j');
    $serverEpochMs = (int)round(microtime(true) * 1000);
    $serverParts = [
        'year'   => (int)date('Y'),
        'month'  => $mesAtual,
        'day'    => $diaAtual,
        'hour'   => (int)date('G'),
        'minute' => (int)date('i'),
        'second' => (int)date('s'),
    ];

    $userDir = PROJECT_ROOT . '/tv';
    $versionFiles = [
        $userDir . '/index.html',
        $userDir . '/display_pi.html',
        $userDir . '/display.html',
        $userDir . '/css/tv_display.css',
        $userDir . '/js/tv_player_pi.js',
        $userDir . '/js/tv_player.js',
        $userDir . '/js/drops_engine.js',
    ];
    $mtimes = [];
    foreach ($versionFiles as $vf) {
        $mtimes[] = is_file($vf) ? filemtime($vf) : 0;
    }
    $appVersion = substr(md5(implode(':', $mtimes)), 0, 12);
$dropsCacheFiles = [
        BACKEND_CACHE_DIR . '/cache_daily_tip.json',
        BACKEND_CACHE_DIR . '/cache_batch_drops_v2.json',
        BACKEND_CACHE_DIR . '/cache_drops_v2.json',
    ];
    $dropsMtimes = [];
    foreach ($dropsCacheFiles as $df) {
        $dropsMtimes[] = is_file($df) ? filemtime($df) : 0;
    }
    $dropsVersion = substr(md5(implode(':', $dropsMtimes)), 0, 12);
    // Heartbeat de TVs conectadas
    $deviceId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['device'] ?? ''));
    if ($deviceId !== '') {
        $deviceId = substr($deviceId, 0, 64);
        $deviceName = trim((string)($_GET['device_name'] ?? ''));
        $deviceName = $deviceName !== '' ? mb_substr($deviceName, 0, 100, 'UTF-8') : ('TV ' . $deviceId);
        $clientMode = ($_GET['mode'] ?? '') === 'pi' ? 'pi' : 'normal';
        $ipAddr = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        try {
            $hbStmt = $pdo->prepare("
                INSERT INTO tv_devices (device_id, device_name, client_mode, ip_address, user_agent, app_version, last_seen, first_seen)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    client_mode = VALUES(client_mode),
                    ip_address = VALUES(ip_address),
                    user_agent = VALUES(user_agent),
                    app_version = VALUES(app_version),
                    last_seen = VALUES(last_seen)
            ");
            $hbStmt->execute([$deviceId, $deviceName, $clientMode, $ipAddr, $ua, $appVersion, $now, $now]);
        } catch (Throwable $hbErr) {
        }
    }

    $reqMode = ($_GET['mode'] ?? '') === 'pi' ? 'pi' : 'normal';
    $midiasStmt = $pdo->query("
        SELECT id, arquivo AS file, tipo AS type, display_time, ocultar_pi, uploaded_at
        FROM midias
        ORDER BY uploaded_at DESC
    ");
    $midias = [];
    foreach ($midiasStmt->fetchAll() as $row) {
        $ocultarPi = (int)($row['ocultar_pi'] ?? 0);
        if ($reqMode === 'pi' && $ocultarPi === 1) {
            continue;
        }
        $subDir = ($row['type'] === 'image') ? 'photos' : 'videos';
        $resolved = senaiResolveMedia($subDir, $row['file'], false);
        if (!$resolved['exists']) {
            continue;
        }
        $midias[] = [
            'id' => (int)$row['id'],
            'file' => $row['file'],
            'type' => $row['type'],
            'url' => $resolved['url'],
            'display_time' => (int)($row['display_time'] ?: 5),
            'ocultar_pi' => $ocultarPi,
            'uploaded_at' => $row['uploaded_at']
        ];
    }

    $avisosStmt = $pdo->prepare("
        SELECT id, titulo, mensagem, prioridade, exibir_ticker, fixar_tela, display_time, inicio_em, fim_em
        FROM avisos
        WHERE ativo = 1
          AND inicio_em <= :now1
          AND fim_em >= :now2
        ORDER BY fixar_tela DESC, FIELD(prioridade, 'urgent', 'warning', 'info'), id DESC
    ");
    $avisosStmt->execute([':now1' => $now, ':now2' => $now]);
    $avisos = $avisosStmt->fetchAll();

    require_once dirname(__DIR__, 2) . '/services/weather_alerts.php';
    $avisosDefesaCivil = getDefesaCivilAlerts(false);
    if (!empty($avisosDefesaCivil)) {
        $avisos = array_merge($avisosDefesaCivil, $avisos);
        $prioOrder = ['urgent' => 0, 'warning' => 1, 'info' => 2];
        usort($avisos, static function ($a, $b) use ($prioOrder) {
            $fa = !empty($a['fixar_tela']) ? 1 : 0;
            $fb = !empty($b['fixar_tela']) ? 1 : 0;
            if ($fa !== $fb) {
                return $fb <=> $fa;
            }
            $pa = $prioOrder[$a['prioridade'] ?? 'warning'] ?? 1;
            $pb = $prioOrder[$b['prioridade'] ?? 'warning'] ?? 1;
            return $pa <=> $pb;
        });
    }

    $salasConfig = $pdo->query("SELECT * FROM salas_config WHERE id = 1")->fetch() ?: [
        'modo' => 'lista',
        'titulo_painel' => 'MAPA DE SALAS E LABORATÓRIOS',
        'imagem_arquivo' => null,
        'display_time' => 14,
        'filtrar_turno' => 0
    ];

    $minDia = $serverParts['hour'] * 60 + $serverParts['minute'];
    if ($minDia >= 300 && $minDia < 735) {
        $turnoAtual = 'Manhã';
    } elseif ($minDia >= 735 && $minDia < 1080) {
        $turnoAtual = 'Tarde';
    } else {
        $turnoAtual = 'Noite';
    }

    $salasAll = $pdo->query("
        SELECT id, sala, curso, instrutor, turno, status
        FROM salas_ensalamento
        WHERE ativo = 1
        ORDER BY ordem ASC, turno ASC, sala ASC
    ")->fetchAll();

    if (!empty($salasConfig['imagem_arquivo'])) {
        $salaMedia = senaiResolveMedia('salas', $salasConfig['imagem_arquivo'], false);
        if ($salaMedia['exists']) {
            $salasConfig['imagem_url'] = $salaMedia['url'];
        } else {
            $salasConfig['imagem_arquivo'] = null;
            $salasConfig['imagem_url'] = null;
        }
    }

    if (!empty($salasConfig['filtrar_turno'])) {
        $turnoNorm = normalizeTurnoLabel($turnoAtual);
        $salas = array_values(array_filter($salasAll, static function ($r) use ($turnoNorm) {
            $rt = normalizeTurnoLabel($r['turno'] ?? '');
            return $rt === $turnoNorm || $rt === 'integral';
        }));
    } else {
        $salas = $salasAll;
    }

    $anivConfig = $pdo->query("SELECT * FROM aniversariantes_config WHERE id = 1")->fetch() ?: [
        'titulo' => 'ANIVERSARIANTES DO MÊS',
        'display_time' => 12
    ];

    $anivStmt = $pdo->prepare("
        SELECT id, nome, setor_cargo, dia, mes, foto, mensagem
        FROM aniversariantes
        WHERE ativo = 1 AND mes = ?
        ORDER BY dia ASC, nome ASC
    ");
    $anivStmt->execute([$mesAtual]);
    $aniversariantes = [];
    foreach ($anivStmt->fetchAll() as $a) {
        $fotoVal = $a['foto'];
        $fotoUrl = null;
        if (!empty($fotoVal)) {
            $anivMedia = senaiResolveMedia('aniversariantes', $fotoVal, false);
            if ($anivMedia['exists']) {
                $fotoUrl = $anivMedia['url'];
            } else {
                $fotoVal = null;
            }
        }
        $aniversariantes[] = [
            'id' => (int)$a['id'],
            'nome' => $a['nome'],
            'setor_cargo' => $a['setor_cargo'],
            'dia' => (int)$a['dia'],
            'mes' => (int)$a['mes'],
            'foto' => $fotoVal,
            'foto_url' => $fotoUrl,
            'mensagem' => $a['mensagem'],
            'is_today' => ((int)$a['dia'] === $diaAtual)
        ];
    }

    // CIPA / Segurança do Trabalho
    $cipaRow = $pdo->query("SELECT * FROM cipa_config WHERE id = 1")->fetch();
    if ($cipaRow && !empty($cipaRow['ativo'])) {
        $lastDt = new DateTimeImmutable($cipaRow['data_ultimo_acidente'] ?: $todayStr);
        $diasSem = $lastDt > $todayDt ? 0 : (int)$todayDt->diff($lastDt)->days;
        $recorde = max((int)($cipaRow['recorde_dias'] ?? 0), $diasSem);
        $cipaPayload = [
            'ativo' => true,
            'dias_sem_acidentes' => $diasSem,
            'recorde_dias' => $recorde,
            'data_ultimo_acidente' => $cipaRow['data_ultimo_acidente'],
            'epi_semana' => $cipaRow['epi_semana'],
            'nr_destaque' => $cipaRow['nr_destaque'],
            'dica_seguranca' => $cipaRow['dica_seguranca'],
            'exibir_ticker' => (int)$cipaRow['exibir_ticker'],
            'display_time' => (int)($cipaRow['display_time'] ?: 12),
        ];
    } else {
        $cipaPayload = ['ativo' => false];
    }

    // Calendário / Eventos futuros
    $evStmt = $pdo->prepare("
        SELECT id, titulo, categoria, data_evento, descricao, exibir_ticker, exibir_slide, display_time
        FROM eventos_calendario
        WHERE ativo = 1 AND data_evento >= ?
        ORDER BY data_evento ASC, id ASC
        LIMIT 8
    ");
    $evStmt->execute([$todayStr]);
    $eventos = [];
    foreach ($evStmt->fetchAll() as $ev) {
        $evDt = new DateTimeImmutable($ev['data_evento']);
        $eventos[] = [
            'id' => (int)$ev['id'],
            'titulo' => $ev['titulo'],
            'categoria' => $ev['categoria'],
            'data_evento' => $ev['data_evento'],
            'descricao' => $ev['descricao'],
            'exibir_ticker' => (int)$ev['exibir_ticker'],
            'exibir_slide' => (int)$ev['exibir_slide'],
            'display_time' => (int)($ev['display_time'] ?: 10),
            'dias_restantes' => (int)$todayDt->diff($evDt)->days,
        ];
    }

    // Modo Intervalo / Troca de Turno
    $intRow = $pdo->query("SELECT * FROM turnos_intervalos_config WHERE id = 1")->fetch();
    $intervalosPayload = [
        'ativo' => $intRow ? !empty($intRow['ativo']) : false,
        'exibir_slide' => $intRow ? (int)$intRow['exibir_slide'] : 1,
        'exibir_ticker' => $intRow ? (int)$intRow['exibir_ticker'] : 1,
        'display_time' => $intRow ? (int)($intRow['display_time'] ?: 10) : 10,
        'horarios' => $intRow ? (json_decode($intRow['horarios_json'] ?? '[]', true) ?: []) : [],
    ];

    $unidadeFechadaRow = $pdo->query("SELECT * FROM unidade_fechada_config WHERE id = 1")->fetch();
    $unidadeFechadaPayload = [
        'ativo' => $unidadeFechadaRow ? !empty($unidadeFechadaRow['ativo']) : false,
        'inicio' => $unidadeFechadaRow['inicio'] ?? '23:00',
        'fim' => $unidadeFechadaRow['fim'] ?? '05:30',
        'domingo_fechado' => $unidadeFechadaRow ? !empty($unidadeFechadaRow['domingo_fechado']) : true,
        'sabado_fechado' => $unidadeFechadaRow ? !empty($unidadeFechadaRow['sabado_fechado']) : false,
        'titulo' => $unidadeFechadaRow['titulo'] ?? 'SENAI UBERABA • UNIDADE EM REPOUSO',
        'mensagem' => $unidadeFechadaRow['mensagem'] ?? 'Atividades encerradas no momento.',
    ];

    // Helper local para resolver foto da pasta pessoas
    $resolvePessoaList = static function (array $rows): array {
        foreach ($rows as &$row) {
            $fotoVal = $row['foto'] ?? null;
            $fotoUrl = null;
            if (!empty($fotoVal)) {
                $resMedia = senaiResolveMedia('pessoas', $fotoVal, false);
                if ($resMedia['exists']) {
                    $fotoUrl = $resMedia['url'];
                } else {
                    $fotoVal = null;
                }
            }
            $row['id'] = (int)$row['id'];
            $row['display_time'] = (int)($row['display_time'] ?: 12);
            $row['foto'] = $fotoVal;
            $row['foto_url'] = $fotoUrl;
        }
        unset($row);
        return $rows;
    };

    $funcionariosDestaque = $resolvePessoaList($pdo->query("
        SELECT id, nome, cargo_setor, categoria, titulo_inovacao, o_que_foi_feito,
               como_funciona, impacto, periodo, foto, display_time
        FROM funcionarios_destaque
        WHERE ativo = 1
        ORDER BY id DESC
        LIMIT 8
    ")->fetchAll());

    $conhecaColaboradores = $resolvePessoaList($pdo->query("
        SELECT id, nome, cargo_area, especialidade, aniversario, tempo_senai, clube_coracao,
               hobby, gostos, curiosidade, frase_alunos, foto, display_time
        FROM conheca_colaboradores
        WHERE ativo = 1
        ORDER BY id DESC
        LIMIT 12
    ")->fetchAll());

    $projetosAlunos = $resolvePessoaList($pdo->query("
        SELECT id, titulo, curso_turma, equipe, evento, problema_resolve, foto, display_time
        FROM projetos_alunos
        WHERE ativo = 1
        ORDER BY id DESC
        LIMIT 8
    ")->fetchAll());

    $vagasStmt = $pdo->prepare("
        SELECT id, titulo_vaga, empresa, tipo, curso_area, requisitos, contato, validade, foto, display_time
        FROM mural_vagas
        WHERE ativo = 1 AND (validade IS NULL OR validade >= ?)
        ORDER BY id DESC
        LIMIT 12
    ");
    $vagasStmt->execute([$todayStr]);
    $muralVagas = $resolvePessoaList($vagasStmt->fetchAll());

    $desafio5s = $resolvePessoaList($pdo->query("
        SELECT id, local_oficina, pontuacao, selo, semana_ref, observacao, foto, display_time
        FROM desafio_5s
        WHERE ativo = 1
        ORDER BY pontuacao DESC, id DESC
        LIMIT 8
    ")->fetchAll());
    foreach ($desafio5s as &$d5) {
        $d5['pontuacao'] = (int)$d5['pontuacao'];
    }
    unset($d5);

    $palavrasTecnicas = $pdo->query("
        SELECT id, termo, categoria, definicao, exemplo, display_time
        FROM palavras_tecnicas
        WHERE ativo = 1
        ORDER BY id DESC
        LIMIT 12
    ")->fetchAll();
    foreach ($palavrasTecnicas as &$pt) {
        $pt['id'] = (int)$pt['id'];
        $pt['display_time'] = (int)($pt['display_time'] ?: 11);
    }
    unset($pt);

    $modoEmergencia = false;
    foreach ($avisos as $av) {
        if (!empty($av['fixar_tela'])) {
            $modoEmergencia = true;
            break;
        }
    }

    $corePayload = [
        'mes_atual' => $mesAtual,
        'modo_emergencia' => $modoEmergencia,
        'unidade_fechada_config' => $unidadeFechadaPayload,
        'dia_atual' => $diaAtual,
        'turno_atual' => $turnoAtual,
        'midias' => $midias,
        'avisos' => $avisos,
        'salas_config' => $salasConfig,
        'salas' => $salas,
        'aniversariantes_config' => $anivConfig,
        'aniversariantes' => $aniversariantes,
        'cipa' => $cipaPayload,
        'eventos' => $eventos,
        'intervalos_config' => $intervalosPayload,
        'funcionarios_destaque' => $funcionariosDestaque,
        'conheca_colaboradores' => $conhecaColaboradores,
        'projetos_alunos' => $projetosAlunos,
        'mural_vagas' => $muralVagas,
        'desafio_5s' => $desafio5s,
        'palavras_tecnicas' => $palavrasTecnicas,
    ];

    $hash = md5(json_encode($corePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    if (isset($_GET['known_hash']) && $_GET['known_hash'] !== '' && $_GET['known_hash'] === $hash) {
        echo json_encode([
            'success' => true,
            'unchanged' => true,
            'hash' => $hash,
            'app_version' => $appVersion,
            'server_time' => $now,
            'server_epoch_ms' => $serverEpochMs,
            'server_parts' => $serverParts,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    echo json_encode(array_merge([
        'success' => true,
        'app_version' => $appVersion,
        'server_time' => $now,
        'server_epoch_ms' => $serverEpochMs,
        'server_parts' => $serverParts,
        'hash' => $hash,
    ], $corePayload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $json = json_encode(['success' => false, 'error' => $e->getMessage()], $flags);
    echo $json !== false ? $json : '{"success":false,"error":"Erro interno no feed.php"}';
}
