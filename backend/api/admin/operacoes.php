<?php
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__, 2) . '/core/auth_guard.php';
require_once dirname(__DIR__, 2) . '/core/db.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $nowSql = date('Y-m-d H:i:s');
        $todayStr = date('Y-m-d');
        $todayDt = new DateTimeImmutable($todayStr);

        $cipa = $pdo->query("SELECT * FROM cipa_config WHERE id = 1")->fetch() ?: [
            'ativo' => 1,
            'data_ultimo_acidente' => $todayStr,
            'recorde_dias' => 0,
            'epi_semana' => 'Óculos de Proteção, Protetor Auricular e Calçado de Segurança',
            'nr_destaque' => 'NR-12 • Segurança em Máquinas e Equipamentos',
            'dica_seguranca' => 'Antes de iniciar qualquer atividade em oficina ou laboratório, inspecione seus EPIs.',
            'exibir_ticker' => 1,
            'display_time' => 12,
        ];
        $lastDt = new DateTimeImmutable($cipa['data_ultimo_acidente'] ?: $todayStr);
        $cipa['dias_sem_acidentes'] = $lastDt > $todayDt ? 0 : (int)$todayDt->diff($lastDt)->days;
        $cipa['recorde_efetivo'] = max((int)($cipa['recorde_dias'] ?? 0), $cipa['dias_sem_acidentes']);

        $eventos = $pdo->query("
            SELECT * FROM eventos_calendario
            ORDER BY data_evento ASC, id DESC
        ")->fetchAll();
        foreach ($eventos as &$ev) {
            $evDt = new DateTimeImmutable($ev['data_evento']);
            $diff = (int)$todayDt->diff($evDt)->format('%r%a');
            $ev['dias_restantes'] = $diff;
        }
        unset($ev);

        $intCfg = $pdo->query("SELECT * FROM turnos_intervalos_config WHERE id = 1")->fetch() ?: [
            'ativo' => 1,
            'horarios_json' => '[]',
            'exibir_slide' => 1,
            'exibir_ticker' => 1,
            'display_time' => 10,
        ];
        $intCfg['horarios'] = json_decode($intCfg['horarios_json'] ?? '[]', true) ?: [];

        $devicesRaw = $pdo->query("SELECT * FROM tv_devices ORDER BY last_seen DESC")->fetchAll();
        $nowTs = strtotime($nowSql);
        $unidadeFechada = $pdo->query("SELECT * FROM unidade_fechada_config WHERE id = 1")->fetch() ?: [
            'ativo' => 1,
            'inicio' => '23:00',
            'fim' => '05:30',
            'domingo_fechado' => 1,
            'sabado_fechado' => 0,
            'titulo' => 'SENAI UBERABA • UNIDADE EM REPOUSO',
            'mensagem' => 'Atividades encerradas no momento. Retornamos no próximo turno!',
        ];

        $devices = [];
        foreach ($devicesRaw as $dev) {
            $lastTs = strtotime($dev['last_seen']);
            $secondsAgo = max(0, $nowTs - $lastTs);
            $devices[] = [
                'device_id' => $dev['device_id'],
                'device_name' => $dev['device_name'],
                'client_mode' => $dev['client_mode'],
                'ip_address' => $dev['ip_address'],
                'app_version' => $dev['app_version'],
                'last_seen' => $dev['last_seen'],
                'seconds_ago' => $secondsAgo,
                'online' => ($secondsAgo <= 70),
            ];
        }

        echo json_encode([
            'success' => true,
            'server_now' => $nowSql,
            'cipa' => $cipa,
            'eventos' => $eventos,
            'unidade_fechada' => $unidadeFechada,
            'intervalos' => $intCfg,
            'devices' => $devices,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $action = $input['action'] ?? '';

        // --- CIPA ---
        if ($action === 'save_cipa') {
            $ativo = !empty($input['ativo']) ? 1 : 0;
            $dataUlt = trim($input['data_ultimo_acidente'] ?? date('Y-m-d'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataUlt)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Data do último acidente inválida.']);
                exit;
            }
            $recorde = max(0, (int)($input['recorde_dias'] ?? 0));
            $epi = trim($input['epi_semana'] ?? 'Óculos de Proteção, Protetor Auricular e Calçado de Segurança');
            $nr = trim($input['nr_destaque'] ?? 'NR-12 • Segurança em Máquinas e Equipamentos');
            $dica = trim($input['dica_seguranca'] ?? 'Inspecione seus EPIs antes de operar máquinas.');
            $ticker = !empty($input['exibir_ticker']) ? 1 : 0;
            $tempo = max(5, min(60, (int)($input['display_time'] ?? 12)));

            $stmt = $pdo->prepare("
                UPDATE cipa_config
                SET ativo = ?, data_ultimo_acidente = ?, recorde_dias = ?, epi_semana = ?,
                    nr_destaque = ?, dica_seguranca = ?, exibir_ticker = ?, display_time = ?
                WHERE id = 1
            ");
            $stmt->execute([$ativo, $dataUlt, $recorde, $epi, $nr, $dica, $ticker, $tempo]);
            echo json_encode(['success' => true, 'message' => 'Painel CIPA / Segurança atualizado com sucesso!']);
            exit;
        }

        if ($action === 'reset_cipa_today') {
            $todayStr = date('Y-m-d');
            $todayDt = new DateTimeImmutable($todayStr);
            $row = $pdo->query("SELECT data_ultimo_acidente, recorde_dias FROM cipa_config WHERE id = 1")->fetch();
            $recordeAtual = (int)($row['recorde_dias'] ?? 0);
            if ($row && !empty($row['data_ultimo_acidente'])) {
                $lastDt = new DateTimeImmutable($row['data_ultimo_acidente']);
                $streak = $lastDt > $todayDt ? 0 : (int)$todayDt->diff($lastDt)->days;
                $recordeAtual = max($recordeAtual, $streak);
            }
            $stmt = $pdo->prepare("UPDATE cipa_config SET data_ultimo_acidente = ?, recorde_dias = ? WHERE id = 1");
            $stmt->execute([$todayStr, $recordeAtual]);
            echo json_encode(['success' => true, 'message' => "Contagem CIPA reiniciada para hoje (recorde salvo: {$recordeAtual} dias)."]);
            exit;
        }

        // --- EVENTOS / CALENDÁRIO ---
        if ($action === 'save_evento') {
            $id = (int)($input['id'] ?? 0);
            $titulo = trim($input['titulo'] ?? '');
            $categoria = trim($input['categoria'] ?? 'Evento');
            $dataEv = trim($input['data_evento'] ?? '');
            $desc = trim($input['descricao'] ?? '');
            $ticker = !empty($input['exibir_ticker']) ? 1 : 0;
            $slide = !empty($input['exibir_slide']) ? 1 : 0;
            $tempo = max(5, min(60, (int)($input['display_time'] ?? 10)));

            if ($titulo === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataEv)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Informe o nome do evento e uma data válida.']);
                exit;
            }

            if ($id > 0) {
                $stmt = $pdo->prepare("
                    UPDATE eventos_calendario
                    SET titulo = ?, categoria = ?, data_evento = ?, descricao = ?,
                        exibir_ticker = ?, exibir_slide = ?, display_time = ?
                    WHERE id = ?
                ");
                $stmt->execute([$titulo, $categoria ?: 'Evento', $dataEv, $desc ?: null, $ticker, $slide, $tempo, $id]);
                echo json_encode(['success' => true, 'message' => 'Evento atualizado!']);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO eventos_calendario (titulo, categoria, data_evento, descricao, exibir_ticker, exibir_slide, display_time, ativo)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $stmt->execute([$titulo, $categoria ?: 'Evento', $dataEv, $desc ?: null, $ticker, $slide, $tempo]);
                echo json_encode(['success' => true, 'message' => 'Evento adicionado ao calendário da TV!']);
            }
            exit;
        }

        if ($action === 'toggle_evento') {
            $id = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE eventos_calendario SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true]);
            exit;
        }

        if ($action === 'delete_evento') {
            $id = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM eventos_calendario WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Evento removido.']);
            exit;
        }

        // --- UNIDADE FECHADA ---
        if ($action === 'save_unidade_fechada') {
            $ativo = !empty($input['ativo']) ? 1 : 0;
            $inicio = trim((string)($input['inicio'] ?? '23:00'));
            $fim = trim((string)($input['fim'] ?? '05:30'));
            if (!preg_match('/^\d{2}:\d{2}$/', $inicio)) $inicio = '23:00';
            if (!preg_match('/^\d{2}:\d{2}$/', $fim)) $fim = '05:30';
            $dom = !empty($input['domingo_fechado']) ? 1 : 0;
            $sab = !empty($input['sabado_fechado']) ? 1 : 0;
            $titulo = mb_substr(trim((string)($input['titulo'] ?? 'SENAI UBERABA • UNIDADE EM REPOUSO')), 0, 140, 'UTF-8');
            $msg = mb_substr(trim((string)($input['mensagem'] ?? 'Atividades encerradas no momento.')), 0, 255, 'UTF-8');

            $stmt = $pdo->prepare("
                UPDATE unidade_fechada_config
                SET ativo = ?, inicio = ?, fim = ?, domingo_fechado = ?, sabado_fechado = ?, titulo = ?, mensagem = ?
                WHERE id = 1
            ");
            $stmt->execute([$ativo, $inicio, $fim, $dom, $sab, $titulo ?: 'SENAI UBERABA • UNIDADE EM REPOUSO', $msg]);
            echo json_encode(['success' => true, 'message' => 'Modo Unidade Fechada salvo!']);
            exit;
        }

        // --- INTERVALOS / TROCA DE TURNO ---
        if ($action === 'save_intervalos') {
            $ativo = !empty($input['ativo']) ? 1 : 0;
            $exibirSlide = !empty($input['exibir_slide']) ? 1 : 0;
            $exibirTicker = !empty($input['exibir_ticker']) ? 1 : 0;
            $tempo = max(5, min(60, (int)($input['display_time'] ?? 10)));
            $rawList = $input['horarios'] ?? [];
            $cleanList = [];

            if (is_array($rawList)) {
                foreach ($rawList as $w) {
                    $label = trim((string)($w['label'] ?? ''));
                    $tipo = ($w['tipo'] ?? '') === 'troca' ? 'troca' : 'intervalo';
                    $inicio = trim((string)($w['inicio'] ?? ''));
                    $fim = trim((string)($w['fim'] ?? ''));
                    $msg = trim((string)($w['mensagem'] ?? ''));
                    if ($label === '' || !preg_match('/^\d{2}:\d{2}$/', $inicio) || !preg_match('/^\d{2}:\d{2}$/', $fim)) {
                        continue;
                    }
                    if ($fim <= $inicio) {
                        continue;
                    }
                    $cleanList[] = [
                        'label' => mb_substr($label, 0, 80, 'UTF-8'),
                        'tipo' => $tipo,
                        'inicio' => $inicio,
                        'fim' => $fim,
                        'mensagem' => mb_substr($msg !== '' ? $msg : ($label . ' em andamento.'), 0, 200, 'UTF-8'),
                    ];
                }
            }

            $stmt = $pdo->prepare("
                UPDATE turnos_intervalos_config
                SET ativo = ?, horarios_json = ?, exibir_slide = ?, exibir_ticker = ?, display_time = ?
                WHERE id = 1
            ");
            $stmt->execute([
                $ativo,
                json_encode($cleanList, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $exibirSlide,
                $exibirTicker,
                $tempo,
            ]);
            echo json_encode(['success' => true, 'message' => 'Horários de Intervalo e Troca de Turno salvos!']);
            exit;
        }

        // --- TV DEVICES (HEARTBEAT) ---
        if ($action === 'rename_device') {
            $devId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($input['device_id'] ?? ''));
            $name = trim((string)($input['device_name'] ?? ''));
            if ($devId !== '' && $name !== '') {
                $stmt = $pdo->prepare("UPDATE tv_devices SET device_name = ? WHERE device_id = ?");
                $stmt->execute([mb_substr($name, 0, 100, 'UTF-8'), $devId]);
            }
            echo json_encode(['success' => true, 'message' => 'Nome da TV atualizado!']);
            exit;
        }

        if ($action === 'delete_device') {
            $devId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($input['device_id'] ?? ''));
            if ($devId !== '') {
                $stmt = $pdo->prepare("DELETE FROM tv_devices WHERE device_id = ?");
                $stmt->execute([$devId]);
            }
            echo json_encode(['success' => true, 'message' => 'Dispositivo removido da lista.']);
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Ação desconhecida.']);
        exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro na API de Operações: ' . $e->getMessage()]);
}
