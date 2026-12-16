<?php
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__, 2) . '/core/auth_guard.php';
require_once dirname(__DIR__, 2) . '/core/config.php';
require_once dirname(__DIR__, 2) . '/core/db.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

function saveBase64BirthdayPhoto($base64Data) {
    if (!is_string($base64Data) || !preg_match('/^data:image\/(jpeg|jpg|png|webp|gif);base64,(.+)$/i', $base64Data, $m)) {
        return null;
    }
    $raw = base64_decode($m[2], true);
    if ($raw === false || strlen($raw) < 200 || strlen($raw) > 2 * 1024 * 1024) {
        return null;
    }
    $imgInfo = @getimagesizefromstring($raw);
    if ($imgInfo === false) {
        return null;
    }

    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $mime = $imgInfo['mime'] ?? '';
    if (!isset($mimeToExt[$mime])) {
        return null;
    }

    $uploadDir = UPLOADS_ROOT . '/aniversariantes/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $filename = 'aniv_intranet_' . time() . '_' . mt_rand(100, 999) . '.' . $mimeToExt[$mime];
    if (@file_put_contents($uploadDir . $filename, $raw) !== false) {
        senaiBackupUpload('aniversariantes', $filename, $uploadDir . $filename);
        return $filename;
    }
    return null;
}

try {
    if ($method === 'GET') {
        $mesFiltro = isset($_GET['mes']) && $_GET['mes'] !== '' ? (int)$_GET['mes'] : 0;

        $config = $pdo->query("SELECT * FROM aniversariantes_config WHERE id = 1")->fetch() ?: [
            'titulo' => 'ANIVERSARIANTES DO MÊS',
            'display_time' => 12
        ];

        if ($mesFiltro >= 1 && $mesFiltro <= 12) {
            $stmt = $pdo->prepare("SELECT * FROM aniversariantes WHERE mes = ? ORDER BY dia ASC, nome ASC");
            $stmt->execute([$mesFiltro]);
            $lista = $stmt->fetchAll();
        } else {
            $lista = $pdo->query("SELECT * FROM aniversariantes ORDER BY mes ASC, dia ASC, nome ASC")->fetchAll();
        }

        foreach ($lista as &$item) {
            if (!empty($item['foto'])) {
                $resMedia = senaiResolveMedia('aniversariantes', $item['foto'], true);
                $item['foto_exists'] = (bool)$resMedia['exists'];
                $item['foto_url'] = $resMedia['url'];
            } else {
                $item['foto_exists'] = false;
                $item['foto_url'] = null;
            }
        }
        unset($item);

        echo json_encode([
            'success' => true,
            'mes_atual' => (int)date('n'),
            'dia_atual' => (int)date('j'),
            'config' => $config,
            'data' => $lista
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($method === 'POST') {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $isJson = stripos($contentType, 'application/json') !== false;
        $input = $isJson ? (json_decode(file_get_contents('php://input'), true) ?: []) : $_POST;

        $action = $input['action'] ?? 'save';

        if ($action === 'update_config') {
            $titulo = trim($input['titulo'] ?? 'ANIVERSARIANTES DO MÊS');
            $displayTime = max(5, min(60, (int)($input['display_time'] ?? 12)));
            $stmt = $pdo->prepare("UPDATE aniversariantes_config SET titulo = ?, display_time = ? WHERE id = 1");
            $stmt->execute([$titulo ?: 'ANIVERSARIANTES DO MÊS', $displayTime]);
            echo json_encode(['success' => true, 'message' => 'Configuração de aniversariantes salva!']);
            exit;
        }

        if ($action === 'import_batch') {
            $items = $input['items'] ?? [];
            if (!is_array($items) || count($items) === 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Nenhum registro enviado para importação.']);
                exit;
            }

            $checkStmt = $pdo->prepare("
                SELECT id, foto FROM aniversariantes
                WHERE LOWER(TRIM(nome)) = LOWER(?) AND dia = ? AND mes = ?
                LIMIT 1
            ");
            $updateNoPhotoStmt = $pdo->prepare("
                UPDATE aniversariantes SET setor_cargo = ?, ativo = 1 WHERE id = ?
            ");
            $updateWithPhotoStmt = $pdo->prepare("
                UPDATE aniversariantes SET setor_cargo = ?, foto = ?, ativo = 1 WHERE id = ?
            ");
            $insertStmt = $pdo->prepare("
                INSERT INTO aniversariantes (nome, setor_cargo, dia, mes, foto, mensagem, ativo)
                VALUES (?, ?, ?, ?, ?, NULL, 1)
            ");

            $inserted = 0;
            $updated = 0;
            $photosSaved = 0;

            foreach ($items as $item) {
                $nome = trim((string)($item['nome'] ?? ''));
                $setor = trim((string)($item['setor_cargo'] ?? 'SENAI Uberaba'));
                $dia = (int)($item['dia'] ?? 0);
                $mes = (int)($item['mes'] ?? 0);
                $fotoBase64 = $item['foto_base64'] ?? null;

                if ($nome === '' || $dia < 1 || $dia > 31 || $mes < 1 || $mes > 12) {
                    continue;
                }
                if (mb_strlen($nome, 'UTF-8') > 120) {
                    $nome = mb_substr($nome, 0, 120, 'UTF-8');
                }
                if (mb_strlen($setor, 'UTF-8') > 120) {
                    $setor = mb_substr($setor, 0, 120, 'UTF-8');
                }

                $checkStmt->execute([$nome, $dia, $mes]);
                $existing = $checkStmt->fetch();

                if ($existing) {
                    if (empty($existing['foto']) && !empty($fotoBase64)) {
                        $savedPhoto = saveBase64BirthdayPhoto($fotoBase64);
                        if ($savedPhoto) {
                            $updateWithPhotoStmt->execute([$setor ?: 'SENAI Uberaba', $savedPhoto, $existing['id']]);
                            $photosSaved++;
                        } else {
                            $updateNoPhotoStmt->execute([$setor ?: 'SENAI Uberaba', $existing['id']]);
                        }
                    } else {
                        $updateNoPhotoStmt->execute([$setor ?: 'SENAI Uberaba', $existing['id']]);
                    }
                    $updated++;
                } else {
                    $savedPhoto = !empty($fotoBase64) ? saveBase64BirthdayPhoto($fotoBase64) : null;
                    if ($savedPhoto) $photosSaved++;
                    $insertStmt->execute([$nome, $setor ?: 'SENAI Uberaba', $dia, $mes, $savedPhoto]);
                    $inserted++;
                }
            }

            echo json_encode([
                'success' => true,
                'inserted' => $inserted,
                'updated' => $updated,
                'photos_saved' => $photosSaved,
                'message' => "Importação concluída: {$inserted} novo(s), {$updated} atualizado(s) e {$photosSaved} foto(s) capturada(s)!"
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'toggle') {
            $id = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE aniversariantes SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true]);
            exit;
        }

        if ($action === 'delete') {
            $id = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT foto FROM aniversariantes WHERE id = ?");
            $stmt->execute([$id]);
            $foto = $stmt->fetchColumn();

            if ($foto) {
                senaiDeleteUpload('aniversariantes', $foto);
            }

            $del = $pdo->prepare("DELETE FROM aniversariantes WHERE id = ?");
            $del->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Aniversariante removido.']);
            exit;
        }

        $id = (int)($input['id'] ?? 0);
        $nome = trim($input['nome'] ?? '');
        $setor = trim($input['setor_cargo'] ?? 'Equipe SENAI');
        $mensagem = trim($input['mensagem'] ?? '');
        $dia = (int)($input['dia'] ?? 0);
        $mes = (int)($input['mes'] ?? 0);

        if ($nome === '' || $dia < 1 || $dia > 31 || $mes < 1 || $mes > 12) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Informe nome, dia (1 a 31) e mês (1 a 12) válidos.']);
            exit;
        }

        $fotoNome = null;
        if (!empty($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $mime = mime_content_type($_FILES['foto']['tmp_name']);
            $mimeToExt = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
                'image/gif'  => 'gif',
            ];
            if (!isset($mimeToExt[$mime])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Arquivo inválido. Use JPG, PNG, WEBP ou GIF.']);
                exit;
            }

            $uploadDir = UPLOADS_ROOT . '/aniversariantes/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }

            $fotoNome = 'aniv_' . time() . '_' . mt_rand(100, 999) . '.' . $mimeToExt[$mime];
            if (!move_uploaded_file($_FILES['foto']['tmp_name'], $uploadDir . $fotoNome)) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Erro ao salvar foto/GIF no servidor.']);
                exit;
            }
            senaiBackupUpload('aniversariantes', $fotoNome, $uploadDir . $fotoNome);
        }

        $mensagemFinal = $mensagem !== '' ? $mensagem : null;

        if ($id > 0) {
            if ($fotoNome) {
                $oldStmt = $pdo->prepare("SELECT foto FROM aniversariantes WHERE id = ?");
                $oldStmt->execute([$id]);
                $oldFoto = $oldStmt->fetchColumn();
                if ($oldFoto) {
                    senaiDeleteUpload('aniversariantes', $oldFoto);
                }

                $stmt = $pdo->prepare("
                    UPDATE aniversariantes
                    SET nome = ?, setor_cargo = ?, dia = ?, mes = ?, foto = ?, mensagem = ?
                    WHERE id = ?
                ");
                $stmt->execute([$nome, $setor ?: 'Equipe SENAI', $dia, $mes, $fotoNome, $mensagemFinal, $id]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE aniversariantes
                    SET nome = ?, setor_cargo = ?, dia = ?, mes = ?, mensagem = ?
                    WHERE id = ?
                ");
                $stmt->execute([$nome, $setor ?: 'Equipe SENAI', $dia, $mes, $mensagemFinal, $id]);
            }
            echo json_encode(['success' => true, 'message' => 'Aniversariante atualizado com sucesso!']);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO aniversariantes (nome, setor_cargo, dia, mes, foto, mensagem, ativo)
                VALUES (?, ?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([$nome, $setor ?: 'Equipe SENAI', $dia, $mes, $fotoNome, $mensagemFinal]);
            echo json_encode(['success' => true, 'message' => 'Aniversariante adicionado com sucesso!']);
        }
        exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro no módulo de aniversariantes: ' . $e->getMessage()]);
}
