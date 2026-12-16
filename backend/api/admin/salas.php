<?php
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__, 2) . '/core/auth_guard.php';
require_once dirname(__DIR__, 2) . '/core/config.php';
require_once dirname(__DIR__, 2) . '/core/db.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $config = $pdo->query("SELECT * FROM salas_config WHERE id = 1")->fetch() ?: [
            'modo' => 'lista',
            'titulo_painel' => 'MAPA DE SALAS E LABORATÓRIOS',
            'imagem_arquivo' => null,
            'display_time' => 14,
            'filtrar_turno' => 0
        ];

        $salas = $pdo->query("
            SELECT * FROM salas_ensalamento
            ORDER BY ordem ASC, turno ASC, sala ASC
        ")->fetchAll();

        if (!empty($config['imagem_arquivo'])) {
            $resMedia = senaiResolveMedia('salas', $config['imagem_arquivo'], true);
            $config['imagem_exists'] = (bool)$resMedia['exists'];
            $config['imagem_url'] = $resMedia['url'];
        } else {
            $config['imagem_exists'] = false;
            $config['imagem_url'] = null;
        }
        echo json_encode(['success' => true, 'config' => $config, 'salas' => $salas]);
        exit;
    }

    if ($method === 'POST') {
        if (!empty($_FILES['sala_imagem'])) {
            $file = $_FILES['sala_imagem'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Falha no recebimento do arquivo.']);
                exit;
            }

            $mime = mime_content_type($file['tmp_name']);
            $allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (!in_array($mime, $allowed)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Use apenas JPG, PNG ou WEBP.']);
                exit;
            }

            $uploadDir = UPLOADS_ROOT . '/salas/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }

            $ext = ($mime === 'image/jpeg') ? 'jpg' : (($mime === 'image/webp') ? 'webp' : 'png');
            $filename = 'mapa_salas_' . time() . '.' . $ext;

            if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Erro ao gravar imagem na pasta uploads/salas.']);
                exit;
            }
            senaiBackupUpload('salas', $filename, $uploadDir . $filename);

            $old = $pdo->query("SELECT imagem_arquivo FROM salas_config WHERE id = 1")->fetchColumn();
            if ($old) {
                senaiDeleteUpload('salas', $old);
            }

            $setModo = $_POST['modo'] ?? null;
            if (in_array($setModo, ['lista', 'imagem', 'ambos'])) {
                $stmt = $pdo->prepare("UPDATE salas_config SET imagem_arquivo = ?, modo = ? WHERE id = 1");
                $stmt->execute([$filename, $setModo]);
            } else {
                $stmt = $pdo->prepare("UPDATE salas_config SET imagem_arquivo = ? WHERE id = 1");
                $stmt->execute([$filename]);
            }

            echo json_encode([
                'success' => true,
                'imagem_arquivo' => $filename,
                'message' => 'Imagem do Mapa de Salas salva com sucesso!'
            ]);
            exit;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $action = $input['action'] ?? 'save_sala';

        if ($action === 'update_config') {
            $modo = in_array($input['modo'] ?? '', ['lista', 'imagem', 'ambos']) ? $input['modo'] : 'lista';
            $titulo = trim($input['titulo_painel'] ?? 'MAPA DE SALAS E LABORATÓRIOS');
            $displayTime = max(5, min(60, (int)($input['display_time'] ?? 14)));
            $filtrarTurno = !empty($input['filtrar_turno']) ? 1 : 0;

            $stmt = $pdo->prepare("UPDATE salas_config SET modo = ?, titulo_painel = ?, display_time = ?, filtrar_turno = ? WHERE id = 1");
            $stmt->execute([$modo, $titulo ?: 'MAPA DE SALAS E LABORATÓRIOS', $displayTime, $filtrarTurno]);

            echo json_encode(['success' => true, 'message' => 'Configuração do Mapa de Salas atualizada!']);
            exit;
        }

        if ($action === 'delete_imagem') {
            $uploadDir = UPLOADS_ROOT . '/salas/';
            $old = $pdo->query("SELECT imagem_arquivo FROM salas_config WHERE id = 1")->fetchColumn();
            if ($old) {
                senaiDeleteUpload('salas', $old);
            }
            $pdo->exec("UPDATE salas_config SET imagem_arquivo = NULL WHERE id = 1");
            echo json_encode(['success' => true, 'message' => 'Imagem do mapa removida.']);
            exit;
        }

        if ($action === 'delete_sala') {
            $id = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM salas_ensalamento WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Sala removida da grade.']);
            exit;
        }

        if ($action === 'toggle_sala') {
            $id = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE salas_ensalamento SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true]);
            exit;
        }

        $id = (int)($input['id'] ?? 0);
        $sala = trim($input['sala'] ?? '');
        $curso = trim($input['curso'] ?? '');
        $instrutor = trim($input['instrutor'] ?? '');
        $turno = trim($input['turno'] ?? 'Noite');
        $status = in_array($input['status'] ?? '', ['normal', 'substituicao', 'alterada', 'livre'])
            ? $input['status']
            : 'normal';
        $ordem = (int)($input['ordem'] ?? 0);

        if ($sala === '' || $curso === '' || $instrutor === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Informe Sala, Curso e Instrutor.']);
            exit;
        }

        if ($id > 0) {
            $stmt = $pdo->prepare("
                UPDATE salas_ensalamento
                SET sala = ?, curso = ?, instrutor = ?, turno = ?, status = ?, ordem = ?
                WHERE id = ?
            ");
            $stmt->execute([$sala, $curso, $instrutor, $turno, $status, $ordem, $id]);
            echo json_encode(['success' => true, 'message' => 'Sala atualizada com sucesso!']);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO salas_ensalamento (sala, curso, instrutor, turno, status, ordem, ativo)
                VALUES (?, ?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([$sala, $curso, $instrutor, $turno, $status, $ordem]);
            echo json_encode(['success' => true, 'message' => 'Sala adicionada ao mapa!']);
        }
        exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro no módulo de salas: ' . $e->getMessage()]);
}
