<?php
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__, 2) . '/core/auth_guard.php';
require_once dirname(__DIR__, 2) . '/core/db.php';
require_once dirname(__DIR__, 2) . '/services/weather_alerts.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $now = date('Y-m-d H:i:s');
        $rows = $pdo->query("SELECT * FROM avisos ORDER BY id DESC")->fetchAll();

        foreach ($rows as &$row) {
            if ((int)$row['ativo'] === 0) {
                $row['estado'] = 'pausado';
            } elseif ($row['inicio_em'] > $now) {
                $row['estado'] = 'agendado';
            } elseif ($row['fim_em'] < $now) {
                $row['estado'] = 'expirado';
            } else {
                $row['estado'] = 'ativo';
            }
        }

        $forceDc = isset($_GET['refresh_dc']) && $_GET['refresh_dc'] === '1';
        $dcConfig = getDefesaCivilConfig();
        $dcAlerts = getDefesaCivilAlerts($forceDc);

        echo json_encode([
            'success' => true,
            'data' => $rows,
            'server_now' => $now,
            'defesa_civil_config' => $dcConfig,
            'defesa_civil_ativos' => $dcAlerts,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $action = $input['action'] ?? 'save';

        if ($action === 'save_defesa_civil') {
            $savedCfg = saveDefesaCivilConfig([
                'ativo' => !empty($input['ativo']),
                'ibge' => $input['ibge'] ?? '3170107',
                'cidade' => $input['cidade'] ?? 'Uberaba',
                'exibir_ticker' => !empty($input['exibir_ticker']),
                'display_time' => $input['display_time'] ?? 14,
                'travar_alerta_severo' => !empty($input['travar_alerta_severo']),
            ]);
            $dcAlerts = getDefesaCivilAlerts(true);

            echo json_encode([
                'success' => true,
                'message' => 'Configuração Defesa Civil / INMET salva! Alertas ativos encontrados: ' . count($dcAlerts),
                'defesa_civil_config' => $savedCfg,
                'defesa_civil_ativos' => $dcAlerts,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($action === 'delete') {
            $id = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM avisos WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Aviso excluído com sucesso.']);
            exit;
        }

        if ($action === 'toggle') {
            $id = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE avisos SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Status do aviso alterado.']);
            exit;
        }

        if ($action === 'toggle_fixar') {
            $id = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE avisos SET fixar_tela = IF(fixar_tela = 1, 0, 1) WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Modo Trava de Tela alterado.']);
            exit;
        }

        $id = (int)($input['id'] ?? 0);
        $titulo = trim($input['titulo'] ?? 'COMUNICADO IMPORTANTE');
        $mensagem = trim($input['mensagem'] ?? '');
        $prioridade = in_array($input['prioridade'] ?? '', ['info', 'warning', 'urgent'])
            ? $input['prioridade']
            : 'warning';
        $exibirTicker = !empty($input['exibir_ticker']) ? 1 : 0;
        $fixarTela = !empty($input['fixar_tela']) ? 1 : 0;
        $displayTime = max(5, min(60, (int)($input['display_time'] ?? 12)));

        $inicio = str_replace('T', ' ', trim($input['inicio_em'] ?? ''));
        $fim    = str_replace('T', ' ', trim($input['fim_em'] ?? ''));
        if (strlen($inicio) === 16) $inicio .= ':00';
        if (strlen($fim) === 16) $fim .= ':00';

        if ($mensagem === '' || $inicio === '' || $fim === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Preencha a mensagem, data inicial e data final.']);
            exit;
        }

        if ($fim < $inicio) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'O prazo final não pode ser menor que o inicial.']);
            exit;
        }

        if ($id > 0) {
            $stmt = $pdo->prepare("
                UPDATE avisos
                SET titulo = ?, mensagem = ?, prioridade = ?, exibir_ticker = ?, fixar_tela = ?, display_time = ?, inicio_em = ?, fim_em = ?
                WHERE id = ?
            ");
            $stmt->execute([$titulo, $mensagem, $prioridade, $exibirTicker, $fixarTela, $displayTime, $inicio, $fim, $id]);
            echo json_encode(['success' => true, 'message' => 'Aviso atualizado com sucesso!']);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO avisos (titulo, mensagem, prioridade, exibir_ticker, fixar_tela, display_time, inicio_em, fim_em, ativo)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([$titulo, $mensagem, $prioridade, $exibirTicker, $fixarTela, $displayTime, $inicio, $fim]);
            echo json_encode(['success' => true, 'message' => 'Aviso programado publicado com sucesso!']);
        }
        exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro ao processar aviso: ' . $e->getMessage()]);
}