<?php
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__, 2) . '/core/auth_guard.php';
require_once dirname(__DIR__, 2) . '/core/config.php';
require_once dirname(__DIR__, 2) . '/core/db.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

function handlePessoaPhotoUpload(string $fieldName, string $prefix): ?string
{
    if (empty($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    $mime = @mime_content_type($_FILES[$fieldName]['tmp_name']) ?: '';
    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!isset($mimeToExt[$mime])) {
        throw new RuntimeException('Formato de imagem inválido. Use JPG, PNG, WEBP ou GIF.');
    }

    $uploadDir = UPLOADS_ROOT . '/pessoas/';
    senaiEnsureDir($uploadDir);

    $filename = $prefix . '_' . time() . '_' . mt_rand(100, 999) . '.' . $mimeToExt[$mime];
    if (!move_uploaded_file($_FILES[$fieldName]['tmp_name'], $uploadDir . $filename)) {
        throw new RuntimeException('Erro ao gravar foto no servidor.');
    }
    senaiBackupUpload('pessoas', $filename, $uploadDir . $filename);
    return $filename;
}

function attachPhotoMeta(array $rows): array
{
    foreach ($rows as &$r) {
        if (!empty($r['foto'])) {
            $res = senaiResolveMedia('pessoas', $r['foto'], true);
            $r['foto_exists'] = (bool)$res['exists'];
            $r['foto_url'] = $res['url'];
        } else {
            $r['foto_exists'] = false;
            $r['foto_url'] = null;
        }
    }
    unset($r);
    return $rows;
}

try {
    if ($method === 'GET') {
        $destaques = attachPhotoMeta($pdo->query("SELECT * FROM funcionarios_destaque ORDER BY ativo DESC, id DESC")->fetchAll());
        $conheca   = attachPhotoMeta($pdo->query("SELECT * FROM conheca_colaboradores ORDER BY ativo DESC, id DESC")->fetchAll());
        $projetos  = attachPhotoMeta($pdo->query("SELECT * FROM projetos_alunos ORDER BY ativo DESC, id DESC")->fetchAll());
        $vagas     = attachPhotoMeta($pdo->query("SELECT * FROM mural_vagas ORDER BY ativo DESC, id DESC")->fetchAll());
        $desafio5s = attachPhotoMeta($pdo->query("SELECT * FROM desafio_5s ORDER BY ativo DESC, pontuacao DESC, id DESC")->fetchAll());
        $palavras  = $pdo->query("SELECT * FROM palavras_tecnicas ORDER BY ativo DESC, id DESC")->fetchAll();

        echo json_encode([
            'success'    => true,
            'destaques'  => $destaques,
            'conheca'    => $conheca,
            'projetos'   => $projetos,
            'vagas'      => $vagas,
            'desafio_5s' => $desafio5s,
            'palavras'   => $palavras,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($method === 'POST') {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $isJson = stripos($contentType, 'application/json') !== false;
        $input = $isJson ? (json_decode(file_get_contents('php://input'), true) ?: []) : $_POST;
        $action = $input['action'] ?? '';

        // ==================== 1. FUNCIONÁRIO DESTAQUE ====================
        if ($action === 'save_destaque') {
            $id = (int)($input['id'] ?? 0);
            $nome = trim((string)($input['nome'] ?? ''));
            $cargoSetor = trim((string)($input['cargo_setor'] ?? 'Equipe SENAI'));
            $categoria = trim((string)($input['categoria'] ?? 'Inovação Tecnológica'));
            $tituloInovacao = trim((string)($input['titulo_inovacao'] ?? ''));
            $oQueFoiFeito = trim((string)($input['o_que_foi_feito'] ?? ''));
            $comoFunciona = trim((string)($input['como_funciona'] ?? ''));
            $impacto = trim((string)($input['impacto'] ?? ''));
            $periodo = trim((string)($input['periodo'] ?? ''));
            $displayTime = max(6, min(60, (int)($input['display_time'] ?? 15)));

            if ($nome === '' || $tituloInovacao === '' || $oQueFoiFeito === '') {
                senaiJsonResponse(['success' => false, 'message' => 'Informe Nome, Inovação e O que foi feito.'], 400);
            }

            $foto = handlePessoaPhotoUpload('foto', 'destaque');

            if ($id > 0) {
                if ($foto) {
                    $old = $pdo->prepare("SELECT foto FROM funcionarios_destaque WHERE id = ?");
                    $old->execute([$id]);
                    if ($oldFoto = $old->fetchColumn()) senaiDeleteUpload('pessoas', $oldFoto);

                    $stmt = $pdo->prepare("
                        UPDATE funcionarios_destaque
                        SET nome = ?, cargo_setor = ?, categoria = ?, titulo_inovacao = ?,
                            o_que_foi_feito = ?, como_funciona = ?, impacto = ?, periodo = ?,
                            foto = ?, display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$nome, $cargoSetor, $categoria, $tituloInovacao, $oQueFoiFeito, $comoFunciona, $impacto ?: null, $periodo ?: null, $foto, $displayTime, $id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE funcionarios_destaque
                        SET nome = ?, cargo_setor = ?, categoria = ?, titulo_inovacao = ?,
                            o_que_foi_feito = ?, como_funciona = ?, impacto = ?, periodo = ?,
                            display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$nome, $cargoSetor, $categoria, $tituloInovacao, $oQueFoiFeito, $comoFunciona, $impacto ?: null, $periodo ?: null, $displayTime, $id]);
                }
                senaiJsonResponse(['success' => true, 'message' => 'Funcionário Destaque atualizado!']);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO funcionarios_destaque
                        (nome, cargo_setor, categoria, titulo_inovacao, o_que_foi_feito, como_funciona, impacto, periodo, foto, display_time, ativo)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $stmt->execute([$nome, $cargoSetor, $categoria, $tituloInovacao, $oQueFoiFeito, $comoFunciona, $impacto ?: null, $periodo ?: null, $foto, $displayTime]);
                senaiJsonResponse(['success' => true, 'message' => 'Funcionário Destaque publicado na TV!']);
            }
        }

        if ($action === 'toggle_destaque') {
            $pdo->prepare("UPDATE funcionarios_destaque SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?")->execute([(int)($input['id'] ?? 0)]);
            senaiJsonResponse(['success' => true]);
        }

        if ($action === 'delete_destaque') {
            $id = (int)($input['id'] ?? 0);
            $old = $pdo->prepare("SELECT foto FROM funcionarios_destaque WHERE id = ?");
            $old->execute([$id]);
            if ($f = $old->fetchColumn()) senaiDeleteUpload('pessoas', $f);
            $pdo->prepare("DELETE FROM funcionarios_destaque WHERE id = ?")->execute([$id]);
            senaiJsonResponse(['success' => true, 'message' => 'Funcionário Destaque removido.']);
        }

        // ==================== 2. CONHEÇA O INSTRUTOR / FUNCIONÁRIO ====================
        if ($action === 'save_conheca') {
            $id = (int)($input['id'] ?? 0);
            $nome = trim((string)($input['nome'] ?? ''));
            $cargoArea = trim((string)($input['cargo_area'] ?? 'Instrutor SENAI'));
            $especialidade = trim((string)($input['especialidade'] ?? ''));
            $aniversario = trim((string)($input['aniversario'] ?? ''));
            $tempoSenai = trim((string)($input['tempo_senai'] ?? ''));
            $clubeCoracao = trim((string)($input['clube_coracao'] ?? ''));
            $hobby = trim((string)($input['hobby'] ?? ''));
            $gostos = trim((string)($input['gostos'] ?? ''));
            $curiosidade = trim((string)($input['curiosidade'] ?? ''));
            $fraseAlunos = trim((string)($input['frase_alunos'] ?? ''));
            $displayTime = max(6, min(60, (int)($input['display_time'] ?? 13)));

            if ($nome === '') {
                senaiJsonResponse(['success' => false, 'message' => 'Informe o nome do colaborador.'], 400);
            }

            $foto = handlePessoaPhotoUpload('foto', 'conheca');

            if ($id > 0) {
                if ($foto) {
                    $old = $pdo->prepare("SELECT foto FROM conheca_colaboradores WHERE id = ?");
                    $old->execute([$id]);
                    if ($oldFoto = $old->fetchColumn()) senaiDeleteUpload('pessoas', $oldFoto);

                    $stmt = $pdo->prepare("
                        UPDATE conheca_colaboradores
                        SET nome = ?, cargo_area = ?, especialidade = ?, aniversario = ?, tempo_senai = ?,
                            clube_coracao = ?, hobby = ?, gostos = ?, curiosidade = ?, frase_alunos = ?,
                            foto = ?, display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$nome, $cargoArea, $especialidade ?: null, $aniversario ?: null, $tempoSenai ?: null, $clubeCoracao ?: null, $hobby ?: null, $gostos ?: null, $curiosidade ?: null, $fraseAlunos ?: null, $foto, $displayTime, $id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE conheca_colaboradores
                        SET nome = ?, cargo_area = ?, especialidade = ?, aniversario = ?, tempo_senai = ?,
                            clube_coracao = ?, hobby = ?, gostos = ?, curiosidade = ?, frase_alunos = ?,
                            display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$nome, $cargoArea, $especialidade ?: null, $aniversario ?: null, $tempoSenai ?: null, $clubeCoracao ?: null, $hobby ?: null, $gostos ?: null, $curiosidade ?: null, $fraseAlunos ?: null, $displayTime, $id]);
                }
                senaiJsonResponse(['success' => true, 'message' => 'Perfil "Conheça" atualizado!']);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO conheca_colaboradores
                        (nome, cargo_area, especialidade, aniversario, tempo_senai, clube_coracao, hobby, gostos, curiosidade, frase_alunos, foto, display_time, ativo)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $stmt->execute([$nome, $cargoArea, $especialidade ?: null, $aniversario ?: null, $tempoSenai ?: null, $clubeCoracao ?: null, $hobby ?: null, $gostos ?: null, $curiosidade ?: null, $fraseAlunos ?: null, $foto, $displayTime]);
                senaiJsonResponse(['success' => true, 'message' => 'Perfil "Conheça" publicado na TV!']);
            }
        }

        if ($action === 'toggle_conheca') {
            $pdo->prepare("UPDATE conheca_colaboradores SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?")->execute([(int)($input['id'] ?? 0)]);
            senaiJsonResponse(['success' => true]);
        }

        if ($action === 'delete_conheca') {
            $id = (int)($input['id'] ?? 0);
            $old = $pdo->prepare("SELECT foto FROM conheca_colaboradores WHERE id = ?");
            $old->execute([$id]);
            if ($f = $old->fetchColumn()) senaiDeleteUpload('pessoas', $f);
            $pdo->prepare("DELETE FROM conheca_colaboradores WHERE id = ?")->execute([$id]);
            senaiJsonResponse(['success' => true, 'message' => 'Perfil removido.']);
        }

        // ==================== 3. PROJETO DE ALUNOS EM DESTAQUE ====================
        if ($action === 'save_projeto') {
            $id = (int)($input['id'] ?? 0);
            $titulo = trim((string)($input['titulo'] ?? ''));
            $cursoTurma = trim((string)($input['curso_turma'] ?? ''));
            $equipe = trim((string)($input['equipe'] ?? ''));
            $evento = trim((string)($input['evento'] ?? 'Mundo SENAI / TCC'));
            $problemaResolve = trim((string)($input['problema_resolve'] ?? ''));
            $displayTime = max(6, min(60, (int)($input['display_time'] ?? 14)));

            if ($titulo === '' || $equipe === '' || $problemaResolve === '') {
                senaiJsonResponse(['success' => false, 'message' => 'Informe Projeto, Equipe e Problema resolvido.'], 400);
            }

            $foto = handlePessoaPhotoUpload('foto', 'projeto');

            if ($id > 0) {
                if ($foto) {
                    $old = $pdo->prepare("SELECT foto FROM projetos_alunos WHERE id = ?");
                    $old->execute([$id]);
                    if ($oldFoto = $old->fetchColumn()) senaiDeleteUpload('pessoas', $oldFoto);

                    $stmt = $pdo->prepare("
                        UPDATE projetos_alunos
                        SET titulo = ?, curso_turma = ?, equipe = ?, evento = ?, problema_resolve = ?, foto = ?, display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$titulo, $cursoTurma ?: 'Curso Técnico SENAI', $equipe, $evento, $problemaResolve, $foto, $displayTime, $id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE projetos_alunos
                        SET titulo = ?, curso_turma = ?, equipe = ?, evento = ?, problema_resolve = ?, display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$titulo, $cursoTurma ?: 'Curso Técnico SENAI', $equipe, $evento, $problemaResolve, $displayTime, $id]);
                }
                senaiJsonResponse(['success' => true, 'message' => 'Projeto de Alunos atualizado!']);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO projetos_alunos (titulo, curso_turma, equipe, evento, problema_resolve, foto, display_time, ativo)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $stmt->execute([$titulo, $cursoTurma ?: 'Curso Técnico SENAI', $equipe, $evento, $problemaResolve, $foto, $displayTime]);
                senaiJsonResponse(['success' => true, 'message' => 'Projeto de Alunos publicado na TV!']);
            }
        }

        if ($action === 'toggle_projeto') {
            $pdo->prepare("UPDATE projetos_alunos SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?")->execute([(int)($input['id'] ?? 0)]);
            senaiJsonResponse(['success' => true]);
        }

        if ($action === 'delete_projeto') {
            $id = (int)($input['id'] ?? 0);
            $old = $pdo->prepare("SELECT foto FROM projetos_alunos WHERE id = ?");
            $old->execute([$id]);
            if ($f = $old->fetchColumn()) senaiDeleteUpload('pessoas', $f);
            $pdo->prepare("DELETE FROM projetos_alunos WHERE id = ?")->execute([$id]);
            senaiJsonResponse(['success' => true, 'message' => 'Projeto removido.']);
        }

        // ==================== 4. MURAL DE VAGAS & ESTÁGIOS ====================
        if ($action === 'save_vaga') {
            $id = (int)($input['id'] ?? 0);
            $tituloVaga = trim((string)($input['titulo_vaga'] ?? ''));
            $empresa = trim((string)($input['empresa'] ?? ''));
            $tipo = trim((string)($input['tipo'] ?? 'Estágio'));
            $cursoArea = trim((string)($input['curso_area'] ?? ''));
            $requisitos = trim((string)($input['requisitos'] ?? ''));
            $contato = trim((string)($input['contato'] ?? ''));
            $validade = trim((string)($input['validade'] ?? ''));
            if ($validade !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validade)) {
                $validade = '';
            }
            $displayTime = max(6, min(60, (int)($input['display_time'] ?? 14)));

            if ($tituloVaga === '' || $empresa === '' || $contato === '') {
                senaiJsonResponse(['success' => false, 'message' => 'Informe Vaga, Empresa e Contato para candidatura.'], 400);
            }

            $foto = handlePessoaPhotoUpload('foto', 'vaga');

            if ($id > 0) {
                if ($foto) {
                    $old = $pdo->prepare("SELECT foto FROM mural_vagas WHERE id = ?");
                    $old->execute([$id]);
                    if ($oldFoto = $old->fetchColumn()) senaiDeleteUpload('pessoas', $oldFoto);

                    $stmt = $pdo->prepare("
                        UPDATE mural_vagas
                        SET titulo_vaga = ?, empresa = ?, tipo = ?, curso_area = ?, requisitos = ?, contato = ?, validade = ?, foto = ?, display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$tituloVaga, $empresa, $tipo, $cursoArea ?: 'Todas as áreas técnicas', $requisitos ?: null, $contato, $validade ?: null, $foto, $displayTime, $id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE mural_vagas
                        SET titulo_vaga = ?, empresa = ?, tipo = ?, curso_area = ?, requisitos = ?, contato = ?, validade = ?, display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$tituloVaga, $empresa, $tipo, $cursoArea ?: 'Todas as áreas técnicas', $requisitos ?: null, $contato, $validade ?: null, $displayTime, $id]);
                }
                senaiJsonResponse(['success' => true, 'message' => 'Vaga atualizada!']);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO mural_vagas (titulo_vaga, empresa, tipo, curso_area, requisitos, contato, validade, foto, display_time, ativo)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $stmt->execute([$tituloVaga, $empresa, $tipo, $cursoArea ?: 'Todas as áreas técnicas', $requisitos ?: null, $contato, $validade ?: null, $foto, $displayTime]);
                senaiJsonResponse(['success' => true, 'message' => 'Vaga adicionada ao Mural da TV!']);
            }
        }

        if ($action === 'toggle_vaga') {
            $pdo->prepare("UPDATE mural_vagas SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?")->execute([(int)($input['id'] ?? 0)]);
            senaiJsonResponse(['success' => true]);
        }

        if ($action === 'delete_vaga') {
            $id = (int)($input['id'] ?? 0);
            $old = $pdo->prepare("SELECT foto FROM mural_vagas WHERE id = ?");
            $old->execute([$id]);
            if ($f = $old->fetchColumn()) senaiDeleteUpload('pessoas', $f);
            $pdo->prepare("DELETE FROM mural_vagas WHERE id = ?")->execute([$id]);
            senaiJsonResponse(['success' => true, 'message' => 'Vaga removida.']);
        }

        // ==================== 5. DESAFIO 5S DAS OFICINAS ====================
        if ($action === 'save_5s') {
            $id = (int)($input['id'] ?? 0);
            $local = trim((string)($input['local_oficina'] ?? ''));
            $pontuacao = max(0, min(100, (int)($input['pontuacao'] ?? 100)));
            $selo = trim((string)($input['selo'] ?? 'Padrão Ouro 5S'));
            $semana = trim((string)($input['semana_ref'] ?? 'Semana Atual'));
            $obs = trim((string)($input['observacao'] ?? ''));
            $displayTime = max(6, min(60, (int)($input['display_time'] ?? 12)));

            if ($local === '') {
                senaiJsonResponse(['success' => false, 'message' => 'Informe o nome da Oficina ou Laboratório.'], 400);
            }

            $foto = handlePessoaPhotoUpload('foto', '5s');

            if ($id > 0) {
                if ($foto) {
                    $old = $pdo->prepare("SELECT foto FROM desafio_5s WHERE id = ?");
                    $old->execute([$id]);
                    if ($oldFoto = $old->fetchColumn()) senaiDeleteUpload('pessoas', $oldFoto);

                    $stmt = $pdo->prepare("
                        UPDATE desafio_5s
                        SET local_oficina = ?, pontuacao = ?, selo = ?, semana_ref = ?, observacao = ?, foto = ?, display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$local, $pontuacao, $selo, $semana, $obs ?: null, $foto, $displayTime, $id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE desafio_5s
                        SET local_oficina = ?, pontuacao = ?, selo = ?, semana_ref = ?, observacao = ?, display_time = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$local, $pontuacao, $selo, $semana, $obs ?: null, $displayTime, $id]);
                }
                senaiJsonResponse(['success' => true, 'message' => 'Registro do Desafio 5S atualizado!']);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO desafio_5s (local_oficina, pontuacao, selo, semana_ref, observacao, foto, display_time, ativo)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $stmt->execute([$local, $pontuacao, $selo, $semana, $obs ?: null, $foto, $displayTime]);
                senaiJsonResponse(['success' => true, 'message' => 'Oficina adicionada ao Desafio 5S!']);
            }
        }

        if ($action === 'toggle_5s') {
            $pdo->prepare("UPDATE desafio_5s SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?")->execute([(int)($input['id'] ?? 0)]);
            senaiJsonResponse(['success' => true]);
        }

        if ($action === 'delete_5s') {
            $id = (int)($input['id'] ?? 0);
            $old = $pdo->prepare("SELECT foto FROM desafio_5s WHERE id = ?");
            $old->execute([$id]);
            if ($f = $old->fetchColumn()) senaiDeleteUpload('pessoas', $f);
            $pdo->prepare("DELETE FROM desafio_5s WHERE id = ?")->execute([$id]);
            senaiJsonResponse(['success' => true, 'message' => 'Registro 5S removido.']);
        }

        // ==================== 6. PALAVRA TÉCNICA DO DIA ====================
        if ($action === 'save_palavra') {
            $id = (int)($input['id'] ?? 0);
            $termo = trim((string)($input['termo'] ?? ''));
            $categoria = trim((string)($input['categoria'] ?? 'Indústria & Qualidade'));
            $definicao = trim((string)($input['definicao'] ?? ''));
            $exemplo = trim((string)($input['exemplo'] ?? ''));
            $displayTime = max(6, min(60, (int)($input['display_time'] ?? 11)));

            if ($termo === '' || $definicao === '') {
                senaiJsonResponse(['success' => false, 'message' => 'Informe o Termo Técnico e a Explicação.'], 400);
            }

            if ($id > 0) {
                $stmt = $pdo->prepare("
                    UPDATE palavras_tecnicas
                    SET termo = ?, categoria = ?, definicao = ?, exemplo = ?, display_time = ?
                    WHERE id = ?
                ");
                $stmt->execute([$termo, $categoria, $definicao, $exemplo ?: null, $displayTime, $id]);
                senaiJsonResponse(['success' => true, 'message' => 'Palavra Técnica atualizada!']);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO palavras_tecnicas (termo, categoria, definicao, exemplo, display_time, ativo)
                    VALUES (?, ?, ?, ?, ?, 1)
                ");
                $stmt->execute([$termo, $categoria, $definicao, $exemplo ?: null, $displayTime]);
                senaiJsonResponse(['success' => true, 'message' => 'Palavra Técnica adicionada!']);
            }
        }

        if ($action === 'toggle_palavra') {
            $pdo->prepare("UPDATE palavras_tecnicas SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?")->execute([(int)($input['id'] ?? 0)]);
            senaiJsonResponse(['success' => true]);
        }

        if ($action === 'delete_palavra') {
            $id = (int)($input['id'] ?? 0);
            $pdo->prepare("DELETE FROM palavras_tecnicas WHERE id = ?")->execute([$id]);
            senaiJsonResponse(['success' => true, 'message' => 'Palavra Técnica removida.']);
        }

        senaiJsonResponse(['success' => false, 'message' => 'Ação desconhecida.'], 400);
    }
} catch (Throwable $e) {
    senaiJsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}
