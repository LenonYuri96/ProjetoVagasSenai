<?php
require_once '../backend/core/session.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

function getFileVersion($file)
{
    $fullPath = __DIR__ . '/' . ltrim($file, './');
    return file_exists($fullPath) ? filemtime($fullPath) : time();
}
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SENAI Industrial - Centro de Controle por Setores</title>

    <!-- Bootstrap 5.3.2 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <!-- CSS Industrial do Admin -->
    <link rel="stylesheet" href="./css/admin.css?v=<?= getFileVersion('./css/admin.css') ?>">
    <link rel="icon" href="../assets/images/senai-logo-0.png?v=<?= getFileVersion('../assets/images/senai-logo-0.png') ?>" type="image/png">

    <style>
        .drops-card {
            display: grid;
            grid-template-columns: 1.1fr 1fr;
            background: #090d16;
            color: #ffffff;
            width: 100%;
            height: 100%;
            border-radius: 8px;
            overflow: hidden;
        }

        .drops-image-pane {
            position: relative;
            width: 100%;
            height: 100%;
            overflow: hidden;
            background: #000;
        }

        .drops-image-pane img,
        .drops-image-pane video {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .drops-image-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(90deg, rgba(9, 13, 22, 0) 60%, rgba(9, 13, 22, 1) 100%);
        }

        .drops-info-pane {
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #090d16;
            text-align: left;
        }

        .drops-badge-row {
            display: flex;
            gap: 8px;
            margin-bottom: 0.8rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .drops-main-tag {
            background: linear-gradient(135deg, #045cac 0%, #00a1e4 100%);
            color: #fff;
            padding: 4px 10px;
            font-weight: 800;
            font-size: 0.65rem;
            border-radius: 4px;
            text-transform: uppercase;
        }

        .drops-category-tag {
            background: rgba(255, 255, 255, 0.1);
            color: #e2e8f0;
            padding: 4px 10px;
            font-weight: 700;
            font-size: 0.65rem;
            border-radius: 4px;
            text-transform: uppercase;
        }

        .drops-headline {
            font-size: 1.15rem;
            font-weight: 800;
            line-height: 1.3;
            color: #fff;
            margin-bottom: 0.8rem;
        }

        .drops-summary {
            font-size: 0.82rem;
            color: #94a3b8;
            line-height: 1.5;
            margin-bottom: 1rem;
        }

        .drops-source-row {
            display: flex;
            align-items: center;
            gap: 10px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            padding-top: 0.8rem;
            font-size: 0.75rem;
            color: #64748b;
            margin-top: auto;
        }

        .drops-source-badge {
            background-color: #1e293b;
            color: #cbd5e1;
            padding: 2px 8px;
            border-radius: 4px;
            font-weight: 600;
        }

        .fade-in {
            animation: fadeIn 0.35s ease-in-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(4px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>

    <script src="../assets/js/app_config.js?v=<?= getFileVersion('../assets/js/app_config.js') ?>"></script>
</head>

<body class="admin-body">
    <a href="#main-panel" class="skip-link">Pular para o conteúdo principal (Alt+1 a 6 troca setores)</a>
    <div id="a11y-announcer" class="visually-hidden" aria-live="polite" aria-atomic="true"></div>
    <div id="a11y-announcer-urgent" class="visually-hidden" aria-live="assertive" aria-atomic="true"></div>

    <button id="sidebar-toggle" class="sidebar-toggle" type="button" aria-label="Abrir menu lateral de setores" aria-controls="sidebar" aria-expanded="false">
        <i class="fas fa-bars"></i>
    </button>
    <div id="sidebar-backdrop" class="sidebar-backdrop" aria-hidden="true"></div>

    <div class="admin-layout">
        <!-- Sidebar Industrial -->
        <aside class="sidebar" id="sidebar" aria-label="Navegação lateral por setores">
            <div class="sidebar-header d-flex align-items-center justify-content-between">
                <div>
                    <img src="../assets/images/senai-logo-0.png" alt="Logo SENAI" class="logo mb-2"
                        onerror="this.style.display='none'">
                    <div class="sidebar-tag">PAINEL IHM · SENAI</div>
                </div>
                <a href="../backend/api/auth/logout.php" class="btn btn-outline-light btn-sm" title="Encerrar Sessão" aria-label="Encerrar sessão e sair">
                    <i class="fas fa-sign-out-alt"></i> Sair
                </a>
            </div>

            <div class="sidebar-content px-3 py-4 d-flex flex-column flex-grow-1">
                <div class="sidebar-section-label">Estações por Setor</div>
                <nav class="nav flex-column gap-1 mb-4">
                    <button type="button" class="nav-link active border-0 bg-transparent text-start w-100" data-sector-target="avisos">
                        <span><i class="fas fa-bullhorn me-2 text-warning"></i> Avisos</span>
                        <span class="sidebar-sector-code">S-01</span>
                    </button>
                    <button type="button" class="nav-link border-0 bg-transparent text-start w-100" data-sector-target="salas">
                        <span><i class="fas fa-door-open me-2 text-info"></i> Salas &amp; Cursos</span>
                        <span class="sidebar-sector-code">S-02</span>
                    </button>
                    <button type="button" class="nav-link border-0 bg-transparent text-start w-100" data-sector-target="aniversariantes">
                        <span><i class="fas fa-users me-2 text-warning"></i> Pessoas &amp; Destaques</span>
                        <span class="sidebar-sector-code">S-03</span>
                    </button>
                    <button type="button" class="nav-link border-0 bg-transparent text-start w-100" data-sector-target="midias">
                        <span><i class="fas fa-photo-video me-2 text-success"></i> Mídias &amp; IA</span>
                        <span class="sidebar-sector-code">S-04</span>
                    </button>
                    <button type="button" class="nav-link border-0 bg-transparent text-start w-100" data-sector-target="operacoes">
                        <span><i class="fas fa-hard-hat me-2 text-warning"></i> CIPA, Eventos &amp; TVs</span>
                        <span class="sidebar-sector-code">S-05</span>
                    </button>
                    <button type="button" class="nav-link border-0 bg-transparent text-start w-100" data-sector-target="all">
                        <span><i class="fas fa-th-large me-2 text-light"></i> Ver Tudo</span>
                        <span class="sidebar-sector-code">ALL</span>
                    </button>
                </nav>

                <div class="sidebar-section-label">Acesso Rápido</div>
                <nav class="nav flex-column gap-1 mt-auto">
                    <a class="nav-link" href="../tv/index.html" target="_blank">
                        <span><i class="fas fa-tv me-2 text-success"></i> Abrir Tela da TV</span>
                        <i class="fas fa-external-link-alt small opacity-50"></i>
                    </a>
                    <a class="nav-link" href="../index.php">
                        <span><i class="fas fa-home me-2"></i> Portal Inicial</span>
                    </a>
                </nav>
            </div>
        </aside>

        <!-- Conteúdo Principal -->
        <div class="main-content">
            <header class="industrial-topbar">
                <div>
                    <h1 class="page-title mb-0">
                        <i class="fas fa-industry me-2 text-primary"></i>Centro de Controle SENAI
                    </h1>
                    <small class="text-muted">Escolha seu setor abaixo para publicar rapidamente na TV da unidade</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" id="tv-heartbeat-pill" class="telemetry-pill border-0" data-sector-target="operacoes" title="Ver TVs conectadas em tempo real">
                        <span class="telemetry-dot" id="tv-heartbeat-dot"></span>
                        <span id="tv-heartbeat-text">VERIFICANDO TVs...</span>
                    </button>
                    <a href="../tv/index.html" target="_blank" class="btn btn-sm btn-primary fw-semibold px-3 py-2">
                        <i class="fas fa-tv me-1"></i> Ver TV
                    </a>
                    <button type="button" id="btn-toggle-voice-guide" class="btn btn-sm btn-outline-dark px-3 py-2" aria-pressed="false" title="Atalho: Alt + V">
                        <i class="fas fa-volume-up me-1" aria-hidden="true"></i> <span data-voice-label>Guia por Voz</span>
                    </button>
                    <button type="button" id="btn-speak-sector" class="btn btn-sm btn-outline-primary px-3 py-2" title="Ler todo o setor aberto (Atalho: Alt + L)"><i class="fas fa-book-reader me-1" aria-hidden="true"></i> Ler Tudo</button>
                    <button type="button" id="btn-speak-summary" class="btn btn-sm btn-outline-primary px-3 py-2" title="Ouvir resumo em voz alta (Atalho: Alt + S)">
                        <i class="fas fa-assistive-listening-systems me-1" aria-hidden="true"></i> Resumo
                    </button>
                    <button type="button" id="btn-toggle-contrast" class="btn btn-sm btn-outline-dark px-3 py-2" aria-pressed="false" title="Alto contraste para baixa visão (Atalho: Alt + C)">
                        <i class="fas fa-adjust me-1" aria-hidden="true"></i> Contraste
                    </button>
                    <button class="btn btn-help px-3 py-2" data-bs-toggle="modal" data-bs-target="#helpModal" title="Atalho: Alt + H">
                        <i class="fas fa-question-circle me-1" aria-hidden="true"></i> Ajuda
                    </button>
                </div>
            </header>

            <main id="main-panel" tabindex="-1" class="container-fluid py-4 px-4">
                <!-- ========================================================= -->
                <!-- BARRA DE ESTAÇÕES POR SETOR (MODO FÁCIL PARA 3 SETORES)   -->
                <!-- ========================================================= -->
                <section class="sector-switcher-grid" role="tablist" aria-label="Escolha o setor do painel">
                    <button type="button" class="sector-tab-btn tab-avisos active" data-sector-target="avisos">
                        <div class="sector-tab-icon"><i class="fas fa-bullhorn"></i></div>
                        <div class="sector-tab-meta">
                            <span class="sector-tab-kicker">Setor 01 · Coordenação</span>
                            <span class="sector-tab-title">Avisos com Prazo</span>
                            <span class="sector-tab-sub"><strong id="totalAvisosAtivos">0</strong> no ar agora</span>
                        </div>
                    </button>

                    <button type="button" class="sector-tab-btn tab-salas" data-sector-target="salas">
                        <div class="sector-tab-icon"><i class="fas fa-door-open"></i></div>
                        <div class="sector-tab-meta">
                            <span class="sector-tab-kicker">Setor 02 · Pedagógico</span>
                            <span class="sector-tab-title">Salas &amp; Instrutores</span>
                            <span class="sector-tab-sub">Lista ou Imagem HD</span>
                        </div>
                    </button>

                    <button type="button" class="sector-tab-btn tab-aniv" data-sector-target="aniversariantes">
                        <div class="sector-tab-icon"><i class="fas fa-birthday-cake"></i></div>
                        <div class="sector-tab-meta">
                            <span class="sector-tab-kicker">Setor 03 · RH / Pessoas</span>
                            <span class="sector-tab-title">Pessoas &amp; Destaques</span>
                            <span class="sector-tab-sub">Aniversários, Inovação &amp; Perfil</span>
                        </div>
                    </button>

                    <button type="button" class="sector-tab-btn tab-midias" data-sector-target="midias">
                        <div class="sector-tab-icon"><i class="fas fa-photo-video"></i></div>
                        <div class="sector-tab-meta">
                            <span class="sector-tab-kicker">Setor 04 · Comunicação</span>
                            <span class="sector-tab-title">Mídias &amp; IA</span>
                            <span class="sector-tab-sub">
                                <strong id="totalItems">0</strong> itens (<span id="totalImages">0</span> fotos · <span id="totalVideos">0</span> vídeos)
                            </span>
                        </div>
                    </button>

                    <button type="button" class="sector-tab-btn tab-operacoes" data-sector-target="operacoes">
                        <div class="sector-tab-icon"><i class="fas fa-hard-hat"></i></div>
                        <div class="sector-tab-meta">
                            <span class="sector-tab-kicker">Setor 05 · Operação</span>
                            <span class="sector-tab-title">CIPA, Eventos &amp; TVs</span>
                            <span class="sector-tab-sub"><strong id="totalTvsOnline">0</strong> TV(s) online agora</span>
                        </div>
                    </button>

                    <button type="button" class="sector-tab-btn tab-all" data-sector-target="all">
                        <div class="sector-tab-icon"><i class="fas fa-layer-group"></i></div>
                        <div class="sector-tab-meta">
                            <span class="sector-tab-kicker">Visão Completa</span>
                            <span class="sector-tab-title">Todos os Módulos</span>
                            <span class="sector-tab-sub">Exibir tudo na tela</span>
                        </div>
                    </button>
                </section>

                <!-- ========================================================= -->
                <!-- ESTAÇÃO 1: CENTRAL DE AVISOS PROGRAMADOS                  -->
                <!-- ========================================================= -->
                <div class="sector-panel fade-in" data-sector="avisos">
                    <section id="sec-avisos" class="card industrial-card accent-amber mb-4">
                        <div class="hazard-bar"></div>
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-bullhorn me-2 text-warning"></i>Central de Avisos Programados (Prazo Inicial e Final)
                            </h5>
                            <span class="badge bg-dark text-warning font-monospace">SLIDE + LETREIRO AUTOMÁTICO</span>
                        </div>
                        <div class="card-body p-4">
                            <div class="sector-guide-box">
                                <i class="fas fa-lightbulb text-warning me-2"></i>
                                <strong>Como usar:</strong> Escolha um modelo pronto ou digite o comunicado, defina o horário de início e término e clique em <strong>Publicar Aviso</strong>. Quando o prazo terminar, o aviso sai da TV sozinho.
                            </div>

                            <div class="quick-template-bar">
                                <span class="small fw-bold text-muted text-uppercase me-1">Modelos rápidos:</span>
                                <button type="button" class="btn-template-chip" onclick="window.fillNoticeTemplate('substituicao')">
                                    <i class="fas fa-user-clock me-1"></i>Substituição de Instrutor
                                </button>
                                <button type="button" class="btn-template-chip" onclick="window.fillNoticeTemplate('sala')">
                                    <i class="fas fa-exchange-alt me-1"></i>Troca de Sala
                                </button>
                                <button type="button" class="btn-template-chip" onclick="window.fillNoticeTemplate('urgente')">
                                    <i class="fas fa-exclamation-circle me-1"></i>Aviso Urgente
                                </button>
                            </div>

                            <div id="aviso-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                            <form id="aviso-form" class="row g-3 mb-4">
                                <div class="col-md-4">
                                    <label for="aviso-titulo" class="form-label fw-bold small text-uppercase">Título / Chamada</label>
                                    <input type="text" id="aviso-titulo" class="form-control" value="AVISO IMPORTANTE"
                                        placeholder="Ex: SUBSTITUIÇÃO DE INSTRUTOR" required>
                                </div>
                                <div class="col-md-3">
                                    <label for="aviso-prioridade" class="form-label fw-bold small text-uppercase">Nível / Sinalização</label>
                                    <select id="aviso-prioridade" class="form-select">
                                        <option value="warning" selected>🟠 Atenção (Âmbar SENAI)</option>
                                        <option value="urgent">🔴 Urgente (Alerta Crítico)</option>
                                        <option value="info">🔵 Informativo (Azul Técnico)</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label for="aviso-tempo" class="form-label fw-bold small text-uppercase">Tempo Slide (s)</label>
                                    <input type="number" id="aviso-tempo" class="form-control" value="12" min="5" max="60">
                                </div>
                                <div class="col-md-3 d-flex flex-column justify-content-end gap-1">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="aviso-ticker" checked>
                                        <label class="form-check-label fw-semibold small" for="aviso-ticker">
                                            Exibir no letreiro
                                        </label>
                                    </div>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="aviso-fixar">
                                        <label class="form-check-label fw-bold small text-danger" for="aviso-fixar">
                                            📌 Fixar na TV (Travar Tela)
                                        </label>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <label for="aviso-mensagem" class="form-label fw-bold small text-uppercase">Mensagem do Aviso</label>
                                    <textarea id="aviso-mensagem" rows="3" class="form-control"
                                        placeholder="Ex: ATENÇÃO ALUNOS DA TURMA DE COMPUTAÇÃO GRÁFICA, O INSTRUTOR LENON NÃO COMPARECERÁ HOJE, ENTÃO A AULA SERÁ COM O INSTRUTOR YURI."
                                        required></textarea>
                                </div>

                                <div class="col-md-4">
                                    <label for="aviso-inicio" class="form-label fw-bold small text-uppercase">Prazo Inicial (Data e Hora)</label>
                                    <input type="datetime-local" id="aviso-inicio" class="form-control" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="aviso-fim" class="form-label fw-bold small text-uppercase">Prazo Final (Data e Hora)</label>
                                    <input type="datetime-local" id="aviso-fim" class="form-control" required>
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <button type="submit" class="btn btn-warning fw-bold w-100 py-2">
                                        <i class="fas fa-paper-plane me-2"></i>Publicar Aviso Programado
                                    </button>
                                </div>
                            </form>

                            <!-- INTEGRAÇÃO AUTOMÁTICA DEFESA CIVIL / INMET -->
                            <div class="p-3 mb-4 rounded border bg-light">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                    <div>
                                        <h6 class="fw-bold text-uppercase small mb-0 text-dark">
                                            <i class="fas fa-shield-alt me-2 text-danger"></i>Alertas Automáticos — Defesa Civil / INMET
                                        </h6>
                                        <small class="text-muted">Captura automaticamente alertas meteorológicos oficiais e instruções da Defesa Civil para o município.</small>
                                    </div>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="dc-ativo" checked>
                                        <label class="form-check-label fw-bold small" for="dc-ativo">Monitoramento Ativo</label>
                                    </div>
                                </div>

                                <div class="row g-2 align-items-end mb-3">
                                    <div class="col-md-3">
                                        <label for="dc-cidade" class="form-label fw-bold small text-uppercase">Cidade</label>
                                        <input type="text" id="dc-cidade" class="form-control" value="Uberaba">
                                    </div>
                                    <div class="col-md-3">
                                        <label for="dc-ibge" class="form-label fw-bold small text-uppercase">Código IBGE (7 dígitos)</label>
                                        <input type="text" id="dc-ibge" class="form-control font-monospace" value="3170107" maxlength="7">
                                    </div>
                                    <div class="col-md-2">
                                        <label for="dc-tempo" class="form-label fw-bold small text-uppercase">Tempo (s)</label>
                                        <input type="number" id="dc-tempo" class="form-control" value="14" min="6" max="60">
                                    </div>
                                    <div class="col-md-4 d-flex flex-wrap gap-2">
                                        <div class="d-flex flex-column me-2">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="dc-ticker" checked>
                                                <label class="form-check-label small fw-semibold" for="dc-ticker">Letreiro</label>
                                            </div>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="dc-travar" checked>
                                                <label class="form-check-label small fw-bold text-danger" for="dc-travar">Travar se severo</label>
                                            </div>
                                        </div>
                                        <button type="button" id="btn-save-dc" class="btn btn-dark btn-sm fw-semibold">
                                            <i class="fas fa-save me-1"></i>Salvar
                                        </button>
                                        <button type="button" id="btn-refresh-dc" class="btn btn-outline-danger btn-sm fw-semibold">
                                            <i class="fas fa-sync-alt me-1"></i>Testar Agora
                                        </button>
                                    </div>
                                </div>

                                <div id="dc-ativos-box" class="small"></div>
                            </div>

                            <h6 class="fw-bold text-uppercase small text-muted mb-3">Avisos Cadastrados</h6>
                            <div id="avisos-lista" class="d-flex flex-column gap-3"></div>
                        </div>
                    </section>
                </div>

                <!-- ========================================================= -->
                <!-- ESTAÇÃO 2: MAPA DE SALAS, CURSOS E INSTRUTORES            -->
                <!-- ========================================================= -->
                <div class="sector-panel fade-in" data-sector="salas">
                    <section id="sec-salas" class="card industrial-card accent-cyan mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-door-open me-2 text-primary"></i>Mapa de Salas, Cursos e Instrutores
                            </h5>
                            <span class="badge bg-primary font-monospace">LISTA DINÂMICA OU IMAGEM HD</span>
                        </div>
                        <div class="card-body p-4">
                            <div class="sector-guide-box">
                                <i class="fas fa-info-circle text-primary me-2"></i>
                                <strong>Como usar:</strong> Preencha a tabela de salas à esquerda para exibir o painel automático na TV — ou clique em <strong>Salvar Arte na TV</strong> para transformar sua lista em uma imagem Full HD bonita, ou envie uma imagem pronta à direita.
                            </div>

                            <div id="salas-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                            <div class="row g-3 p-3 mb-4 rounded border bg-light align-items-end">
                                <div class="col-md-4">
                                    <label for="salas-modo" class="form-label fw-bold small text-uppercase">Como exibir na TV?</label>
                                    <select id="salas-modo" class="form-select">
                                        <option value="lista">📋 Lista Escrita (Painel Industrial)</option>
                                        <option value="imagem">🖼️ Imagem Enviada / Arte Gerada</option>
                                        <option value="ambos">🔀 Ambos (Lista + Imagem)</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="salas-titulo-painel" class="form-label fw-bold small text-uppercase">Título do Quadro</label>
                                    <input type="text" id="salas-titulo-painel" class="form-control"
                                        value="MAPA DE SALAS E LABORATÓRIOS">
                                </div>
                                <div class="col-md-2">
                                    <label for="salas-tempo" class="form-label fw-bold small text-uppercase">Tempo (s)</label>
                                    <input type="number" id="salas-tempo" class="form-control" value="14" min="5" max="60">
                                </div>
                                <div class="col-md-2">
                                    <button type="button" id="btn-save-salas-config" class="btn btn-primary fw-bold w-100">
                                        <i class="fas fa-save me-1"></i>Salvar Modo
                                    </button>
                                </div>
                                <div class="col-12 pt-1">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="salas-filtrar-turno">
                                        <label class="form-check-label fw-semibold small" for="salas-filtrar-turno">
                                            Filtrar automaticamente pelo turno atual (Manhã 05h–12h15 · Tarde 12h15–18h · Noite 18h+ e Integral)
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <h6 class="fw-bold text-uppercase small text-muted mb-3">
                                        1. Escrever Lista de Salas / Instrutores
                                    </h6>
                                    <form id="sala-form" class="row g-2 mb-3">
                                        <input type="hidden" id="sala-edit-id" value="">
                                        <div class="col-md-4">
                                            <label for="sala-nome" class="visually-hidden">Sala ou Laboratório</label>
                                            <input type="text" id="sala-nome" class="form-control"
                                                placeholder="Sala / Lab (ex: Lab 03)" aria-label="Sala ou Laboratório" required>
                                        </div>
                                        <div class="col-md-8">
                                            <label for="sala-curso" class="visually-hidden">Curso ou Turma</label>
                                            <input type="text" id="sala-curso" class="form-control"
                                                placeholder="Curso / Turma (ex: Computação Gráfica)" aria-label="Curso ou Turma" required>
                                        </div>
                                        <div class="col-md-5">
                                            <label for="sala-instrutor" class="visually-hidden">Nome do Instrutor</label>
                                            <input type="text" id="sala-instrutor" class="form-control"
                                                placeholder="Instrutor (ex: Yuri)" aria-label="Nome do Instrutor" required>
                                        </div>
                                        <div class="col-md-3">
                                            <label for="sala-turno" class="visually-hidden">Turno da aula</label>
                                            <select id="sala-turno" class="form-select" aria-label="Turno da aula">
                                                <option value="Manhã">Manhã</option>
                                                <option value="Tarde">Tarde</option>
                                                <option value="Noite" selected>Noite</option>
                                                <option value="Integral">Integral</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <select id="sala-status" class="form-select" aria-label="Status da sala">
                                                <option value="normal">🟢 Em Aula</option>
                                                <option value="substituicao">🟠 Substituição</option>
                                                <option value="alterada">🔴 Sala Alterada</option>
                                                <option value="livre">⚪ Disponível</option>
                                            </select>
                                        </div>
                                        <div class="col-12 mt-2">
                                            <button type="submit" class="btn btn-dark fw-semibold w-100">
                                                <i class="fas fa-plus-circle me-2 text-info"></i>Adicionar / Atualizar Sala na Lista
                                            </button>
                                        </div>
                                    </form>

                                    <div class="table-responsive border rounded">
                                        <table class="table table-hover align-middle mb-0 small">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Sala</th>
                                                    <th>Curso</th>
                                                    <th>Instrutor</th>
                                                    <th>Turno</th>
                                                    <th>Status</th>
                                                    <th class="text-end">Ações</th>
                                                </tr>
                                            </thead>
                                            <tbody id="salas-table-body"></tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    <h6 class="fw-bold text-uppercase small text-muted mb-3">
                                        2. Imagem Bonita Automática ou Upload de Arte
                                    </h6>

                                    <div class="room-poster-preview mb-3">
                                        <canvas id="salas-poster-canvas"></canvas>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2 mb-3">
                                        <button type="button" id="btn-gerar-arte-salas"
                                            class="btn btn-outline-primary btn-sm fw-semibold">
                                            <i class="fas fa-wand-magic-sparkles me-1"></i> Atualizar Arte
                                        </button>
                                        <button type="button" id="btn-publicar-arte-salas"
                                            class="btn btn-success btn-sm fw-semibold">
                                            <i class="fas fa-tv me-1"></i> Salvar Arte na TV
                                        </button>
                                        <button type="button" id="btn-baixar-arte-salas"
                                            class="btn btn-outline-dark btn-sm fw-semibold">
                                            <i class="fas fa-download me-1"></i> Baixar PNG
                                        </button>
                                    </div>

                                    <div class="p-3 border rounded bg-light">
                                        <label for="sala-imagem-input" class="form-label fw-bold small text-uppercase">
                                            Ou envie uma imagem pronta do mapa:
                                        </label>
                                        <div class="input-group input-group-sm">
                                            <input type="file" id="sala-imagem-input" aria-label="Selecionar imagem pronta do mapa de salas"
                                                accept="image/png,image/jpeg,image/webp" class="form-control">
                                            <button class="btn btn-primary fw-semibold" type="button"
                                                id="btn-upload-sala-img">Enviar</button>
                                        </div>
                                        <div id="sala-imagem-atual-box" class="mt-3 d-none">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="small fw-semibold text-success">
                                                    <i class="fas fa-check-circle me-1"></i>Imagem ativa no servidor:
                                                </span>
                                                <button type="button" id="btn-remove-sala-img"
                                                    class="btn btn-link btn-sm text-danger p-0">Remover</button>
                                            </div>
                                            <img id="sala-imagem-atual" src="" alt="Mapa de Salas"
                                                class="img-fluid rounded border">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- ========================================================= -->
                <!-- ESTAÇÃO 3: ANIVERSARIANTES DO MÊS                         -->
                <!-- ========================================================= -->
                <div class="sector-panel fade-in" data-sector="aniversariantes">
                    <section id="sec-aniversariantes" class="card industrial-card accent-amber mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-birthday-cake me-2 text-warning"></i>Aniversariantes do Mês
                            </h5>
                            <span class="badge bg-dark text-warning font-monospace" id="aniv-mes-badge">FILTRO AUTOMÁTICO POR MÊS</span>
                        </div>
                        <div class="card-body p-4">
                            <div class="sector-guide-box">
                                <i class="fas fa-birthday-cake text-warning me-2"></i>
                                <strong>Como usar:</strong> Cadastre os aniversariantes com foto ou GIF animado. Na tela geral do mês aparecem todos; no dia exato do aniversário abre uma <strong>tela feliz exclusiva</strong> com a foto/GIF, o nome e as frases enviadas por alunos ou funcionários!
                            </div>

                            <div id="aniv-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                            <div class="row g-3 p-3 mb-4 rounded border bg-light align-items-end">
                                <div class="col-md-7">
                                    <label for="aniv-titulo-painel" class="form-label fw-bold small text-uppercase">Título do Painel na TV</label>
                                    <input type="text" id="aniv-titulo-painel" class="form-control" value="ANIVERSARIANTES DO MÊS">
                                </div>
                                <div class="col-md-2">
                                    <label for="aniv-tempo" class="form-label fw-bold small text-uppercase">Tempo (s)</label>
                                    <input type="number" id="aniv-tempo" class="form-control" value="12" min="5" max="60">
                                </div>
                                <div class="col-md-3">
                                    <button type="button" id="btn-save-aniv-config" class="btn btn-primary fw-bold w-100">
                                        <i class="fas fa-save me-1"></i>Salvar Config
                                    </button>
                                </div>
                            </div>

                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                        <h6 class="fw-bold text-uppercase small text-muted mb-0">Cadastrar / Editar Aniversariante</h6>
                                        <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#intranetImportModal">
                                            <i class="fas fa-file-import me-1"></i> Importar da Intranet FIEMG (Uberaba)
                                        </button>
                                    </div>
                                    <form id="aniv-form" class="row g-2 mb-3">
                                        <input type="hidden" id="aniv-edit-id" value="">
                                        <div class="col-md-6">
                                            <label for="aniv-nome" class="visually-hidden">Nome completo do aniversariante</label>
                                            <input type="text" id="aniv-nome" class="form-control" placeholder="Nome completo (ex: Lenon Yuri)" aria-label="Nome completo do aniversariante" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="aniv-setor" class="visually-hidden">Setor, cargo ou turma</label>
                                            <input type="text" id="aniv-setor" class="form-control" placeholder="Setor / Cargo / Turma (ex: Instrutor TI)" aria-label="Setor, cargo ou turma">
                                        </div>
                                        <div class="col-md-3">
                                            <label for="aniv-dia" class="visually-hidden">Dia do aniversário</label>
                                            <input type="number" id="aniv-dia" class="form-control" placeholder="Dia (1-31)" aria-label="Dia do aniversário (1 a 31)" min="1" max="31" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="aniv-mes" class="visually-hidden">Mês do aniversário</label>
                                            <select id="aniv-mes" class="form-select" aria-label="Mês do aniversário" required>
                                                <option value="1">Janeiro</option>
                                                <option value="2">Fevereiro</option>
                                                <option value="3">Março</option>
                                                <option value="4">Abril</option>
                                                <option value="5">Maio</option>
                                                <option value="6">Junho</option>
                                                <option value="7">Julho</option>
                                                <option value="8">Agosto</option>
                                                <option value="9">Setembro</option>
                                                <option value="10">Outubro</option>
                                                <option value="11">Novembro</option>
                                                <option value="12">Dezembro</option>
                                            </select>
                                        </div>
                                        <div class="col-md-5">
                                            <input type="file" id="aniv-foto" aria-label="Foto ou GIF animado do aniversariante" accept="image/png,image/jpeg,image/webp,image/gif" class="form-control" title="Foto ou GIF animado da pessoa">
                                        </div>
                                        <div class="col-12 mt-2">
                                            <label for="aniv-mensagem" class="form-label fw-bold small text-uppercase mb-1">
                                                Frases de alunos ou funcionários para a tela do dia (uma frase por linha)
                                            </label>
                                            <textarea id="aniv-mensagem" rows="3" class="form-control"
                                                placeholder="Exemplo (1 por linha):
Parabéns professor! Muita saúde e sucesso! — Turma de Computação Gráfica
Feliz aniversário! Que seu novo ciclo seja incrível! — Equipe Pedagógica"></textarea>
                                        </div>
                                        <div class="col-12 mt-2 d-flex gap-2">
                                            <button type="submit" class="btn btn-dark fw-semibold flex-grow-1">
                                                <i class="fas fa-user-plus me-2 text-warning"></i>Salvar Aniversariante
                                            </button>
                                            <button type="button" id="btn-aniv-limpar" class="btn btn-outline-secondary">Limpar</button>
                                        </div>
                                    </form>

                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="small fw-bold text-muted text-uppercase">Lista Cadastrada</span>
                                        <select id="aniv-filtro-mes" aria-label="Filtrar aniversariantes por mês" class="form-select form-select-sm" style="width: 180px;">
                                            <option value="">Todos os meses</option>
                                            <option value="1">Janeiro</option>
                                            <option value="2">Fevereiro</option>
                                            <option value="3">Março</option>
                                            <option value="4">Abril</option>
                                            <option value="5">Maio</option>
                                            <option value="6">Junho</option>
                                            <option value="7">Julho</option>
                                            <option value="8">Agosto</option>
                                            <option value="9">Setembro</option>
                                            <option value="10">Outubro</option>
                                            <option value="11">Novembro</option>
                                            <option value="12">Dezembro</option>
                                        </select>
                                    </div>

                                    <div class="table-responsive border rounded">
                                        <table class="table table-hover align-middle mb-0 small">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Data</th>
                                                    <th>Nome</th>
                                                    <th>Setor / Turma</th>
                                                    <th>Status</th>
                                                    <th class="text-end">Ações</th>
                                                </tr>
                                            </thead>
                                            <tbody id="aniv-table-body"></tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    <h6 class="fw-bold text-uppercase small text-muted mb-3">Prévia / Arte Comemorativa do Mês (1920x1080)</h6>
                                    <div class="room-poster-preview mb-3">
                                        <canvas id="aniv-poster-canvas"></canvas>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" id="btn-gerar-arte-aniv" class="btn btn-outline-primary btn-sm fw-semibold">
                                            <i class="fas fa-sync-alt me-1"></i> Atualizar Arte do Mês
                                        </button>
                                        <button type="button" id="btn-baixar-arte-aniv" class="btn btn-warning btn-sm fw-bold">
                                            <i class="fas fa-download me-1"></i> Baixar Arte PNG
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                    <!-- ========================================================= -->
                    <!-- FUNCIONÁRIO DESTAQUE (INOVAÇÃO & PROJETOS)                -->
                    <!-- ========================================================= -->
                    <section id="sec-funcionario-destaque" class="card industrial-card accent-cyan mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-award me-2 text-primary"></i>Funcionário Destaque (Inovação &amp; Projetos)
                            </h5>
                            <span class="badge bg-primary font-monospace">DESTAQUE NA TV</span>
                        </div>
                        <div class="card-body p-4">
                            <div class="sector-guide-box">
                                <i class="fas fa-lightbulb text-primary me-2"></i>
                                <strong>Como usar:</strong> Reconheça colaboradores que criaram melhorias ou inovações. Preencha nome, foto, selo, o que foi feito, como funciona e o impacto.
                            </div>

                            <div id="destaque-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                            <form id="destaque-form" class="row g-2 mb-4">
                                <input type="hidden" id="dest-edit-id" value="">
                                <div class="col-md-4">
                                    <label for="dest-nome" class="form-label">Nome do Colaborador</label>
                                    <input type="text" id="dest-nome" class="form-control" placeholder="Ex: Carlos Eduardo" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="dest-cargo" class="form-label">Cargo / Setor</label>
                                    <input type="text" id="dest-cargo" class="form-control" placeholder="Ex: Instrutor de Automação">
                                </div>
                                <div class="col-md-4">
                                    <label for="dest-categoria" class="form-label">Selo / Categoria</label>
                                    <select id="dest-categoria" class="form-select">
                                        <option value="Inovação Tecnológica">Inovação Tecnológica</option>
                                        <option value="Melhoria Contínua (Kaizen)">Melhoria Contínua (Kaizen)</option>
                                        <option value="Segurança & CIPA">Segurança &amp; CIPA</option>
                                        <option value="Sustentabilidade">Sustentabilidade</option>
                                        <option value="Atendimento Exemplar">Atendimento Exemplar</option>
                                    </select>
                                </div>
                                <div class="col-md-5">
                                    <label for="dest-titulo" class="form-label">Inovação / Projeto Criado</label>
                                    <input type="text" id="dest-titulo" class="form-control" placeholder="Ex: Painel Didático IoT com Monitoramento Wi-Fi" required>
                                </div>
                                <div class="col-md-3">
                                    <label for="dest-periodo" class="form-label">Período do Destaque</label>
                                    <input type="text" id="dest-periodo" class="form-control" placeholder="Ex: Dezembro/2026 ou Semana 51">
                                </div>
                                <div class="col-md-2">
                                    <label for="dest-tempo" class="form-label">Slide (s)</label>
                                    <input type="number" id="dest-tempo" class="form-control" value="15" min="6" max="60">
                                </div>
                                <div class="col-md-2">
                                    <label for="dest-foto" class="form-label">Foto</label>
                                    <input type="file" id="dest-foto" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif">
                                </div>
                                <div class="col-md-6">
                                    <label for="dest-feito" class="form-label">O que foi feito?</label>
                                    <textarea id="dest-feito" rows="2" class="form-control" placeholder="Ex: Criou uma bancada didática reaproveitando sensores e CLPs do laboratório..." required></textarea>
                                </div>
                                <div class="col-md-6">
                                    <label for="dest-funciona" class="form-label">Como funciona?</label>
                                    <textarea id="dest-funciona" rows="2" class="form-control" placeholder="Ex: Os dados do CLP vão para um painel web onde os alunos analisam falhas em tempo real..." required></textarea>
                                </div>
                                <div class="col-md-8">
                                    <label for="dest-impacto" class="form-label">Impacto / Resultado</label>
                                    <input type="text" id="dest-impacto" class="form-control" placeholder="Ex: Reduziu em 40% o tempo de preparo da bancada">
                                </div>
                                <div class="col-md-4 d-flex align-items-end gap-2">
                                    <button type="submit" class="btn btn-primary fw-bold flex-grow-1">
                                        <i class="fas fa-star me-1"></i>Salvar Destaque
                                    </button>
                                    <button type="button" id="btn-dest-limpar" class="btn btn-outline-secondary">Limpar</button>
                                </div>
                            </form>

                            <div class="table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Colaborador</th>
                                            <th>Inovação / Período</th>
                                            <th>Selo</th>
                                            <th>Status</th>
                                            <th class="text-end">Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="destaque-table-body"></tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <!-- ========================================================= -->
                    <!-- CONHEÇA O INSTRUTOR / FUNCIONÁRIO                         -->
                    <!-- ========================================================= -->
                    <section id="sec-conheca-instrutor" class="card industrial-card accent-green mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-id-card me-2 text-success"></i>Conheça o Instrutor &amp; Funcionário
                            </h5>
                            <span class="badge bg-success font-monospace">PERFIL DA EQUIPE NA TV</span>
                        </div>
                        <div class="card-body p-4">
                            <div class="sector-guide-box">
                                <i class="fas fa-smile-beam text-success me-2"></i>
                                <strong>Como usar:</strong> Mostre quem faz o SENAI acontecer! Cadastre foto, aniversário, clube do coração, tempo de casa, hobbies, gostos, curiosidade e um recado aos alunos.
                            </div>

                            <div id="conheca-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                            <form id="conheca-form" class="row g-2 mb-4">
                                <input type="hidden" id="conheca-edit-id" value="">
                                <div class="col-md-4">
                                    <label for="conheca-nome" class="form-label">Nome</label>
                                    <input type="text" id="conheca-nome" class="form-control" placeholder="Ex: Prof. Lenon Yuri" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="conheca-cargo" class="form-label">Cargo / Área</label>
                                    <input type="text" id="conheca-cargo" class="form-control" placeholder="Ex: Instrutor de TI" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="conheca-especialidade" class="form-label">Área / Especialidade</label>
                                    <input type="text" id="conheca-especialidade" class="form-control" placeholder="Ex: Mecatrônica • CLP e Robótica">
                                </div>
                                <div class="col-md-2">
                                    <label for="conheca-aniv" class="form-label">Aniversário</label>
                                    <input type="text" id="conheca-aniv" class="form-control" placeholder="Ex: 14/05">
                                </div>
                                <div class="col-md-3">
                                    <label for="conheca-tempo-senai" class="form-label">Tempo de SENAI</label>
                                    <input type="text" id="conheca-tempo-senai" class="form-control" placeholder="Ex: No SENAI há 7 anos">
                                </div>
                                <div class="col-md-3">
                                    <label for="conheca-clube" class="form-label">Clube do Coração</label>
                                    <input type="text" id="conheca-clube" class="form-control" placeholder="Ex: Cruzeiro / Atlético / Flamengo">
                                </div>
                                <div class="col-md-4">
                                    <label for="conheca-hobby" class="form-label">Hobby Fora do Trabalho</label>
                                    <input type="text" id="conheca-hobby" class="form-control" placeholder="Ex: Pescaria, ciclismo, café especial">
                                </div>
                                <div class="col-md-4">
                                    <label for="conheca-gostos" class="form-label">Gostos (Música / Filme / Comida)</label>
                                    <input type="text" id="conheca-gostos" class="form-control" placeholder="Ex: Rock clássico • Churrasco • Interestelar">
                                </div>
                                <div class="col-md-4">
                                    <label for="conheca-curiosidade" class="form-label">Curiosidade ("Você sabia?")</label>
                                    <input type="text" id="conheca-curiosidade" class="form-control" placeholder="Ex: Trabalhou 10 anos na indústria automotiva">
                                </div>
                                <div class="col-md-4">
                                    <label for="conheca-frase" class="form-label">Conselho / Frase para os Alunos</label>
                                    <input type="text" id="conheca-frase" class="form-control" placeholder="Ex: A prática transforma teoria em profissão!">
                                </div>
                                <div class="col-md-2">
                                    <label for="conheca-slide-tempo" class="form-label">Slide (s)</label>
                                    <input type="number" id="conheca-slide-tempo" class="form-control" value="13" min="6" max="60">
                                </div>
                                <div class="col-md-4">
                                    <label for="conheca-foto" class="form-label">Foto</label>
                                    <input type="file" id="conheca-foto" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif">
                                </div>
                                <div class="col-md-6 d-flex align-items-end gap-2">
                                    <button type="submit" class="btn btn-success fw-bold flex-grow-1">
                                        <i class="fas fa-user-check me-1"></i>Salvar Perfil "Conheça"
                                    </button>
                                    <button type="button" id="btn-conheca-limpar" class="btn btn-outline-secondary">Limpar</button>
                                </div>
                            </form>

                            <div class="table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Pessoa</th>
                                            <th>Área / Aniversário</th>
                                            <th>Clube &amp; Hobby</th>
                                            <th>Status</th>
                                            <th class="text-end">Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="conheca-table-body"></tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <!-- ========================================================= -->
                    <!-- PROJETO DE ALUNOS EM DESTAQUE (MUNDO SENAI / TCC)         -->
                    <!-- ========================================================= -->
                    <section id="sec-projetos-alunos" class="card industrial-card accent-amber mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-graduation-cap me-2 text-warning"></i>Projeto de Alunos em Destaque (Mundo SENAI / TCC / Grand Prix)
                            </h5>
                            <span class="badge bg-dark text-warning font-monospace">TALENTOS DA UNIDADE</span>
                        </div>
                        <div class="card-body p-4">
                            <div id="projeto-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                            <form id="projeto-form" class="row g-2 mb-4">
                                <input type="hidden" id="proj-edit-id" value="">
                                <div class="col-md-4">
                                    <label for="proj-titulo" class="form-label">Nome do Protótipo / Projeto</label>
                                    <input type="text" id="proj-titulo" class="form-control" placeholder="Ex: Braço Robótico Classificador" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="proj-curso" class="form-label">Curso / Turma</label>
                                    <input type="text" id="proj-curso" class="form-control" placeholder="Ex: Técnico em Mecatrônica • Noite" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="proj-evento" class="form-label">Evento / Edição</label>
                                    <input type="text" id="proj-evento" class="form-control" value="Mundo SENAI / TCC" placeholder="Ex: Grand Prix SENAI">
                                </div>
                                <div class="col-md-5">
                                    <label for="proj-equipe" class="form-label">Alunos / Equipe</label>
                                    <input type="text" id="proj-equipe" class="form-control" placeholder="Ex: Ana, Lucas, Pedro e Mariana" required>
                                </div>
                                <div class="col-md-5">
                                    <label for="proj-foto" class="form-label">Foto da Equipe ou Protótipo</label>
                                    <input type="file" id="proj-foto" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif">
                                </div>
                                <div class="col-md-2">
                                    <label for="proj-tempo" class="form-label">Slide (s)</label>
                                    <input type="number" id="proj-tempo" class="form-control" value="14" min="6" max="60">
                                </div>
                                <div class="col-md-8">
                                    <label for="proj-problema" class="form-label">Qual problema o projeto resolve?</label>
                                    <textarea id="proj-problema" rows="2" class="form-control" placeholder="Ex: Separa peças por cor e tamanho automaticamente usando visão computacional, reduzindo falhas manuais..." required></textarea>
                                </div>
                                <div class="col-md-4 d-flex align-items-end gap-2">
                                    <button type="submit" class="btn btn-warning fw-bold flex-grow-1">
                                        <i class="fas fa-rocket me-1"></i>Salvar Projeto
                                    </button>
                                    <button type="button" id="btn-proj-limpar" class="btn btn-outline-secondary">Limpar</button>
                                </div>
                            </form>

                            <div class="table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Projeto</th>
                                            <th>Curso / Equipe</th>
                                            <th>Evento</th>
                                            <th>Status</th>
                                            <th class="text-end">Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="projeto-table-body"></tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- ========================================================= -->
                <!-- ESTAÇÃO 4: MÍDIAS, UPLOAD, GEMINI IA & PREVIEW            -->
                <!-- ========================================================= -->
                <div class="sector-panel fade-in" data-sector="midias">
                    <section id="sec-upload" class="card industrial-card accent-green mb-4">
                        <div class="industrial-card-header">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-cloud-upload-alt me-2 text-success"></i>Upload de Campanhas (Fotos e Vídeos)
                            </h5>
                        </div>
                        <div class="card-body p-4">
                            <div id="drop-zone" class="drop-zone p-5 text-center mb-4" role="button" tabindex="0" aria-label="Selecionar ou arrastar fotos e vídeos para upload. Pressione Enter para abrir o seletor de arquivos.">
                                <i class="fas fa-cloud-upload-alt fa-3x mb-3 text-primary"></i>
                                <h5 class="fw-semibold text-dark">Arraste e solte seus arquivos aqui</h5>
                                <p class="text-muted mb-3 small">Formatos suportados: JPG, PNG, GIF, MP4, WEBM (Limite: 500MB)</p>
                                <button class="btn btn-outline-primary px-4 py-2" type="button">
                                    <i class="fas fa-folder-open me-2"></i>Selecionar Arquivos
                                </button>
                                <input type="file" id="file-input" name="files[]" multiple class="d-none">
                            </div>

                            <div id="file-preview-list" class="mb-4"></div>

                            <div id="progress-container" class="progress-container d-none mb-4">
                                <div class="d-flex justify-content-between mb-2">
                                    <span class="small fw-semibold text-muted">Progresso do Upload</span>
                                    <span id="progress-percentage" class="small fw-bold text-primary">0%</span>
                                </div>
                                <div class="progress rounded-pill" style="height: 10px;">
                                    <div id="progress-bar"
                                        class="progress-bar progress-bar-striped progress-bar-animated bg-primary"
                                        role="progressbar" style="width: 0%"></div>
                                </div>
                            </div>

                            <button id="upload-btn" class="btn btn-primary w-100 py-3 fw-semibold">
                                <i class="fas fa-upload me-2"></i>Iniciar Upload
                            </button>

                            <div class="mt-3 d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 bg-light rounded border">
                                <div class="d-flex align-items-center gap-2 mb-2 mb-md-0">
                                    <span class="badge bg-primary text-uppercase px-2 py-1" style="letter-spacing: 0.5px;">
                                        <i class="fas fa-microchip me-1"></i> Gemini IA
                                    </span>
                                    <span class="small text-muted">
                                        Gere pílulas de conhecimento industrial automáticas para o Totem
                                    </span>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" id="btn-ai-tip" class="btn btn-outline-primary btn-sm px-3 fw-semibold">
                                        <i class="fas fa-wand-magic-sparkles me-2"></i>Gerar Dica com IA para o Totem
                                    </button>
                                    <button type="button" id="btn-ai-news-refresh" class="btn btn-outline-dark btn-sm px-3 fw-semibold">
                                        <i class="fas fa-newspaper me-2"></i>Buscar Notícias Atuais (IA)
                                    </button>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section id="sec-itens" class="card industrial-card mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-list me-2 text-primary"></i>Itens Carregados
                            </h5>
                            <div class="d-flex gap-2">
                                <div class="input-group" style="width: 240px;">
                                    <input type="text" class="form-control border-end-0" placeholder="Pesquisar..." id="searchInput" aria-label="Pesquisar mídias por nome do arquivo">
                                    <button class="btn btn-outline-secondary border-start-0" type="button">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                                <button class="btn btn-light-custom" id="refreshBtn" title="Atualizar Lista" aria-label="Atualizar lista de mídias">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <div id="feedback-message" class="alert d-none" role="alert"></div>
                            <div id="uploaded-list" class="row g-4"></div>
                        </div>
                    </section>

                    <section id="display-area" class="mt-4 d-none">
                        <div class="card industrial-card">
                            <div class="industrial-card-header">
                                <h5 class="industrial-section-title mb-0">
                                    <i class="fas fa-eye me-2 text-primary"></i>Visualização Prévia
                                </h5>
                            </div>
                            <div class="card-body text-center bg-dark p-0 overflow-hidden">
                                <div class="preview-container"></div>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- ========================================================= -->
                <!-- ESTAÇÃO 5: CIPA, EVENTOS, INTERVALOS & MONITOR DE TVs     -->
                <!-- ========================================================= -->
                <div class="sector-panel fade-in" data-sector="operacoes">
                    <div id="operacoes-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                    <!-- MODO UNIDADE FECHADA (ECONOMIA DE TELA E REDE) -->
                    <section id="sec-unidade-fechada" class="card industrial-card mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-moon me-2 text-primary"></i>Modo "Unidade Fechada" (Madrugada / Fins de Semana)
                            </h5>
                            <span class="badge bg-dark text-info font-monospace">ECONOMIA DE TELA &amp; REDE</span>
                        </div>
                        <div class="card-body p-4">
                            <form id="unidade-fechada-form" class="row g-3 align-items-end">
                                <div class="col-md-2">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="uf-ativo" checked>
                                        <label class="form-check-label fw-bold small" for="uf-ativo">Ativar Repouso</label>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <label for="uf-inicio" class="form-label">Fecha às</label>
                                    <input type="time" id="uf-inicio" class="form-control" value="23:00" required>
                                </div>
                                <div class="col-md-2">
                                    <label for="uf-fim" class="form-label">Reabre às</label>
                                    <input type="time" id="uf-fim" class="form-control" value="05:30" required>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="uf-domingo" checked>
                                        <label class="form-check-label small fw-semibold" for="uf-domingo">Fechado aos Domingos</label>
                                    </div>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="uf-sabado">
                                        <label class="form-check-label small fw-semibold" for="uf-sabado">Fechado aos Sábados</label>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-dark fw-bold w-100">
                                        <i class="fas fa-save me-1 text-info"></i>Salvar Repouso
                                    </button>
                                </div>
                                <div class="col-md-5">
                                    <label for="uf-titulo" class="form-label">Título na Tela Escura</label>
                                    <input type="text" id="uf-titulo" class="form-control" value="SENAI UBERABA • UNIDADE EM REPOUSO">
                                </div>
                                <div class="col-md-7">
                                    <label for="uf-mensagem" class="form-label">Mensagem</label>
                                    <input type="text" id="uf-mensagem" class="form-control" value="Atividades encerradas no momento. Retornamos no próximo turno!">
                                </div>
                            </form>
                        </div>
                    </section>

                    <!-- MONITOR DE TVs ONLINE (HEARTBEAT) -->
                    <section id="sec-tv-devices" class="card industrial-card accent-cyan mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-tv me-2 text-primary"></i>Monitoramento Real de TVs Online (Heartbeat)
                            </h5>
                            <button type="button" id="btn-refresh-devices" class="btn btn-sm btn-outline-primary fw-semibold">
                                <i class="fas fa-sync-alt me-1"></i>Atualizar Status
                            </button>
                        </div>
                        <div class="card-body p-4">
                            <div class="sector-guide-box">
                                <i class="fas fa-heartbeat text-danger me-2"></i>
                                <strong>Como funciona:</strong> Cada TV conectada envia um sinal automático a cada 20s. Para identificar uma TV por local, abra <code>tv/index.html?device=hall&amp;nome=TV%20Hall</code>.
                            </div>
                            <div id="tv-devices-list" class="row g-3"></div>
                        </div>
                    </section>

                    <!-- PAINEL CIPA / SEGURANÇA DO TRABALHO -->
                    <section id="sec-cipa" class="card industrial-card accent-green mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-hard-hat me-2 text-success"></i>Segurança do Trabalho / CIPA (Oficinas e Laboratórios)
                            </h5>
                            <span class="badge bg-success font-monospace">CONTADOR AUTOMÁTICO DE DIAS</span>
                        </div>
                        <div class="card-body p-4">
                            <div class="row g-4 align-items-center mb-4">
                                <div class="col-md-4">
                                    <div class="cipa-admin-counter text-center">
                                        <div class="small text-uppercase fw-bold text-info mb-1">Estamos há</div>
                                        <div class="cipa-admin-days" id="cipa-dias-preview">0</div>
                                        <div class="small fw-semibold text-white-50 mt-1">
                                            dias sem acidentes · Recorde: <strong id="cipa-recorde-preview" class="text-warning">0</strong>d
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <form id="cipa-form" class="row g-2">
                                        <div class="col-md-4">
                                            <label for="cipa-data" class="form-label">Data último acidente</label>
                                            <input type="date" id="cipa-data" class="form-control" required>
                                        </div>
                                        <div class="col-md-3">
                                            <label for="cipa-recorde" class="form-label">Recorde (dias)</label>
                                            <input type="number" id="cipa-recorde" class="form-control" min="0" value="0">
                                        </div>
                                        <div class="col-md-2">
                                            <label for="cipa-tempo" class="form-label">Slide (s)</label>
                                            <input type="number" id="cipa-tempo" class="form-control" min="5" max="60" value="12">
                                        </div>
                                        <div class="col-md-3 d-flex flex-column justify-content-end gap-1">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="cipa-ativo" checked>
                                                <label class="form-check-label small fw-bold" for="cipa-ativo">Ativo na TV</label>
                                            </div>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="cipa-ticker" checked>
                                                <label class="form-check-label small fw-semibold" for="cipa-ticker">Letreiro</label>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="cipa-epi" class="form-label">EPIs Obrigatórios da Semana</label>
                                            <input type="text" id="cipa-epi" class="form-control" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="cipa-nr" class="form-label">Norma / NR em Destaque</label>
                                            <input type="text" id="cipa-nr" class="form-control" required>
                                        </div>
                                        <div class="col-12">
                                            <label for="cipa-dica" class="form-label">Dica de Segurança / Prevenção</label>
                                            <input type="text" id="cipa-dica" class="form-control" required>
                                        </div>
                                        <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                                            <button type="submit" class="btn btn-success fw-bold">
                                                <i class="fas fa-save me-1"></i>Salvar Painel CIPA
                                            </button>
                                            <button type="button" id="btn-cipa-reset" class="btn btn-outline-danger fw-semibold">
                                                <i class="fas fa-redo me-1"></i>Zerar Contador para Hoje
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- CONTAGEM REGRESSIVA DE EVENTOS & CALENDÁRIO -->
                    <section id="sec-eventos" class="card industrial-card accent-amber mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-calendar-alt me-2 text-warning"></i>Contagem Regressiva de Eventos &amp; Calendário Acadêmico
                            </h5>
                            <span class="badge bg-dark text-warning font-monospace">SLIDE + LETREIRO</span>
                        </div>
                        <div class="card-body p-4">
                            <form id="evento-form" class="row g-2 mb-4">
                                <input type="hidden" id="evento-edit-id" value="">
                                <div class="col-md-4">
                                    <label for="evento-titulo" class="form-label">Nome do Evento</label>
                                    <input type="text" id="evento-titulo" class="form-control" placeholder="Ex: Mundo SENAI / Semana de Provas" required>
                                </div>
                                <div class="col-md-3">
                                    <label for="evento-categoria" class="form-label">Categoria</label>
                                    <select id="evento-categoria" class="form-select">
                                        <option value="Evento SENAI">Evento SENAI</option>
                                        <option value="Provas / Avaliações">Provas / Avaliações</option>
                                        <option value="Rematrícula / Prazos">Rematrícula / Prazos</option>
                                        <option value="SIPAT / Segurança">SIPAT / Segurança</option>
                                        <option value="Feriado / Recesso">Feriado / Recesso</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="evento-data" class="form-label">Data do Evento</label>
                                    <input type="date" id="evento-data" class="form-control" required>
                                </div>
                                <div class="col-md-2">
                                    <label for="evento-tempo" class="form-label">Slide (s)</label>
                                    <input type="number" id="evento-tempo" class="form-control" value="10" min="5" max="60">
                                </div>
                                <div class="col-md-7">
                                    <input type="text" id="evento-desc" aria-label="Descrição opcional do evento" class="form-control" placeholder="Descrição curta opcional (ex: Projetos abertos ao público no hall)">
                                </div>
                                <div class="col-md-5 d-flex flex-wrap align-items-center gap-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="evento-slide" checked>
                                        <label class="form-check-label small fw-semibold" for="evento-slide">Slide</label>
                                    </div>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="evento-ticker" checked>
                                        <label class="form-check-label small fw-semibold" for="evento-ticker">Letreiro</label>
                                    </div>
                                    <button type="submit" class="btn btn-warning fw-bold flex-grow-1">
                                        <i class="fas fa-plus-circle me-1"></i>Salvar Evento
                                    </button>
                                    <button type="button" id="btn-evento-limpar" class="btn btn-outline-secondary">Limpar</button>
                                </div>
                            </form>

                            <div class="table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Data</th>
                                            <th>Contagem</th>
                                            <th>Evento</th>
                                            <th>Categoria</th>
                                            <th>Status</th>
                                            <th class="text-end">Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="eventos-table-body"></tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <!-- MODO INTERVALO / TROCA DE TURNO AUTOMÁTICO -->
                    <section id="sec-intervalos" class="card industrial-card mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-stopwatch me-2 text-primary"></i>Modo "Intervalo / Troca de Turno" Automático
                            </h5>
                            <span class="badge bg-primary font-monospace">CRONÔMETRO AO VIVO NA TV</span>
                        </div>
                        <div class="card-body p-4">
                            <div class="sector-guide-box">
                                <i class="fas fa-clock text-primary me-2"></i>
                                <strong>Como funciona:</strong> Nos horários definidos abaixo, a TV exibe automaticamente um card com contagem regressiva até o retorno das aulas e um destaque no letreiro.
                            </div>

                            <form id="intervalos-form">
                                <div class="row g-3 p-3 mb-3 rounded border bg-light align-items-center">
                                    <div class="col-md-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="int-ativo" checked>
                                            <label class="form-check-label fw-bold small" for="int-ativo">Modo Automático Ativo</label>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="int-slide" checked>
                                            <label class="form-check-label fw-semibold small" for="int-slide">Exibir Slide Rápido</label>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="int-ticker" checked>
                                            <label class="form-check-label fw-semibold small" for="int-ticker">Destaque no Letreiro</label>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text fw-bold">Tempo Slide (s)</span>
                                            <input type="number" id="int-tempo" aria-label="Tempo do slide de intervalo em segundos" class="form-control" value="10" min="5" max="60">
                                        </div>
                                    </div>
                                </div>

                                <div id="intervalos-rows" class="d-flex flex-column gap-2 mb-3"></div>

                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" id="btn-add-intervalo" class="btn btn-outline-primary fw-semibold">
                                        <i class="fas fa-plus me-1"></i>Adicionar Janela de Horário
                                    </button>
                                    <button type="submit" class="btn btn-primary fw-bold ms-auto">
                                        <i class="fas fa-save me-1"></i>Salvar Horários de Intervalo / Turno
                                    </button>
                                </div>
                            </form>
                        </div>
                    </section>
                    <!-- ========================================================= -->
                    <!-- MURAL DE VAGAS & ESTÁGIOS (PARCERIAS REGIONAIS)           -->
                    <!-- ========================================================= -->
                    <section id="sec-mural-vagas" class="card industrial-card accent-cyan mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-briefcase me-2 text-primary"></i>Mural de Vagas &amp; Estágios (Parcerias Regionais)
                            </h5>
                            <span class="badge bg-primary font-monospace">CARREIRAS SENAI</span>
                        </div>
                        <div class="card-body p-4">
                            <div id="vaga-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                            <form id="vaga-form" class="row g-2 mb-4">
                                <input type="hidden" id="vaga-edit-id" value="">
                                <div class="col-md-4">
                                    <label for="vaga-titulo" class="form-label">Título da Vaga</label>
                                    <input type="text" id="vaga-titulo" class="form-control" placeholder="Ex: Estágio em Eletrotécnica" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="vaga-empresa" class="form-label">Empresa Parceira</label>
                                    <input type="text" id="vaga-empresa" class="form-control" placeholder="Ex: Indústria Vale do Rio Grande" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="vaga-tipo" class="form-label">Modalidade</label>
                                    <select id="vaga-tipo" class="form-select">
                                        <option value="Estágio">Estágio Técnico</option>
                                        <option value="Jovem Aprendiz">Jovem Aprendiz</option>
                                        <option value="Efetivo (CLT)">Efetivo (CLT)</option>
                                        <option value="Trainee">Trainee</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="vaga-curso" class="form-label">Curso / Área Desejada</label>
                                    <input type="text" id="vaga-curso" class="form-control" placeholder="Ex: Eletrotécnica, Automação ou Mecânica">
                                </div>
                                <div class="col-md-4">
                                    <label for="vaga-contato" class="form-label">Como se candidatar (E-mail / Link / WhatsApp)</label>
                                    <input type="text" id="vaga-contato" class="form-control" placeholder="Ex: Enviar currículo para rh@empresa.com.br" required>
                                </div>
                                <div class="col-md-2">
                                    <label for="vaga-validade" class="form-label">Válida até</label>
                                    <input type="date" id="vaga-validade" class="form-control">
                                </div>
                                <div class="col-md-2">
                                    <label for="vaga-tempo" class="form-label">Slide (s)</label>
                                    <input type="number" id="vaga-tempo" class="form-control" value="14" min="6" max="60">
                                </div>
                                <div class="col-md-5">
                                    <label for="vaga-requisitos" class="form-label">Requisitos / Diferenciais</label>
                                    <input type="text" id="vaga-requisitos" class="form-control" placeholder="Ex: Cursando 2º módulo, disponibilidade manhã/tarde">
                                </div>
                                <div class="col-md-3">
                                    <label for="vaga-foto" class="form-label">Logo / Imagem (Opcional)</label>
                                    <input type="file" id="vaga-foto" class="form-control" accept="image/png,image/jpeg,image/webp">
                                </div>
                                <div class="col-md-4 d-flex align-items-end gap-2">
                                    <button type="submit" class="btn btn-primary fw-bold flex-grow-1">
                                        <i class="fas fa-plus-circle me-1"></i>Salvar Vaga
                                    </button>
                                    <button type="button" id="btn-vaga-limpar" class="btn btn-outline-secondary">Limpar</button>
                                </div>
                            </form>

                            <div class="table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Vaga / Empresa</th>
                                            <th>Modalidade / Área</th>
                                            <th>Validade</th>
                                            <th>Status</th>
                                            <th class="text-end">Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="vaga-table-body"></tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <!-- ========================================================= -->
                    <!-- DESAFIO 5S DAS OFICINAS E LABORATÓRIOS                    -->
                    <!-- ========================================================= -->
                    <section id="sec-desafio-5s" class="card industrial-card accent-green mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-broom me-2 text-success"></i>Desafio 5S das Oficinas e Laboratórios
                            </h5>
                            <span class="badge bg-success font-monospace">PADRÃO OURO 5S</span>
                        </div>
                        <div class="card-body p-4">
                            <div id="5s-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                            <form id="5s-form" class="row g-2 mb-4">
                                <input type="hidden" id="5s-edit-id" value="">
                                <div class="col-md-4">
                                    <label for="5s-local" class="form-label">Oficina / Laboratório</label>
                                    <input type="text" id="5s-local" class="form-control" placeholder="Ex: Oficina de Usinagem CNC" required>
                                </div>
                                <div class="col-md-2">
                                    <label for="5s-pontuacao" class="form-label">Nota (0-100)</label>
                                    <input type="number" id="5s-pontuacao" class="form-control" value="100" min="0" max="100" required>
                                </div>
                                <div class="col-md-3">
                                    <label for="5s-selo" class="form-label">Selo Conquistado</label>
                                    <select id="5s-selo" class="form-select">
                                        <option value="Padrão Ouro 5S">🏆 Padrão Ouro 5S</option>
                                        <option value="Destaque Prata 5S">🥈 Destaque Prata 5S</option>
                                        <option value="Evolução 5S">📈 Evolução 5S</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="5s-semana" class="form-label">Semana / Referência</label>
                                    <input type="text" id="5s-semana" class="form-control" value="Semana Atual" placeholder="Ex: Semana 14 - Dezembro">
                                </div>
                                <div class="col-md-5">
                                    <label for="5s-obs" class="form-label">Destaque / Ponto Forte</label>
                                    <input type="text" id="5s-obs" class="form-control" placeholder="Ex: Bancadas limpas, ferramentas identificadas e EPIs organizados">
                                </div>
                                <div class="col-md-2">
                                    <label for="5s-tempo" class="form-label">Slide (s)</label>
                                    <input type="number" id="5s-tempo" class="form-control" value="12" min="6" max="60">
                                </div>
                                <div class="col-md-2">
                                    <label for="5s-foto" class="form-label">Foto (Opcional)</label>
                                    <input type="file" id="5s-foto" class="form-control" accept="image/png,image/jpeg,image/webp">
                                </div>
                                <div class="col-md-3 d-flex align-items-end gap-2">
                                    <button type="submit" class="btn btn-success fw-bold flex-grow-1">
                                        <i class="fas fa-medal me-1"></i>Salvar 5S
                                    </button>
                                    <button type="button" id="btn-5s-limpar" class="btn btn-outline-secondary">Limpar</button>
                                </div>
                            </form>

                            <div class="table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Oficina / Laboratório</th>
                                            <th>Nota</th>
                                            <th>Selo / Semana</th>
                                            <th>Status</th>
                                            <th class="text-end">Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="5s-table-body"></tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <!-- ========================================================= -->
                    <!-- PALAVRA TÉCNICA DO DIA                                    -->
                    <!-- ========================================================= -->
                    <section id="sec-palavra-tecnica" class="card industrial-card accent-amber mb-4">
                        <div class="industrial-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="industrial-section-title mb-0">
                                <i class="fas fa-book-open me-2 text-warning"></i>Palavra Técnica do Dia
                            </h5>
                            <span class="badge bg-dark text-warning font-monospace">GLOSSÁRIO INDUSTRIAL</span>
                        </div>
                        <div class="card-body p-4">
                            <div id="palavra-feedback" class="alert d-none" role="alert" aria-live="assertive"></div>

                            <form id="palavra-form" class="row g-2 mb-4">
                                <input type="hidden" id="pal-edit-id" value="">
                                <div class="col-md-4">
                                    <label for="pal-termo" class="form-label">Termo Técnico</label>
                                    <input type="text" id="pal-termo" class="form-control" placeholder="Ex: Poka-Yoke / Setup SMED / Torque" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="pal-categoria" class="form-label">Área / Categoria</label>
                                    <input type="text" id="pal-categoria" class="form-control" value="Indústria & Qualidade" placeholder="Ex: Qualidade / Manutenção">
                                </div>
                                <div class="col-md-2">
                                    <label for="pal-tempo" class="form-label">Slide (s)</label>
                                    <input type="number" id="pal-tempo" class="form-control" value="11" min="6" max="60">
                                </div>
                                <div class="col-md-2 d-flex align-items-end gap-1">
                                    <button type="submit" class="btn btn-warning fw-bold flex-grow-1">
                                        <i class="fas fa-save me-1"></i>Salvar
                                    </button>
                                    <button type="button" id="btn-pal-limpar" class="btn btn-outline-secondary">Limpar</button>
                                </div>
                                <div class="col-md-6">
                                    <label for="pal-definicao" class="form-label">Explicação Curta (2 linhas)</label>
                                    <textarea id="pal-definicao" rows="2" class="form-control" placeholder="Ex: Dispositivo à prova de erros que evita falhas de montagem ou operação..." required></textarea>
                                </div>
                                <div class="col-md-6">
                                    <label for="pal-exemplo" class="form-label">Exemplo Prático na Oficina</label>
                                    <textarea id="pal-exemplo" rows="2" class="form-control" placeholder="Ex: Gabarito que impede encaixar a peça invertida na prensa..."></textarea>
                                </div>
                            </form>

                            <div class="table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Termo</th>
                                            <th>Área</th>
                                            <th>Explicação</th>
                                            <th>Status</th>
                                            <th class="text-end">Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="palavra-table-body"></tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </div>
            </main>

            <footer class="bg-white py-3 px-4 border-top mt-auto">
                <div class="container-fluid">
                    <div class="row align-items-center text-center text-md-start">
                        <div class="col-md-6">
                            <p class="mb-0 text-muted small">
                                <i class="fas fa-copyright me-1"></i> <?= date('Y') ?> SENAI - Sistema Industrial de Mídias e Totem
                            </p>
                        </div>
                        <div class="col-md-6 text-md-end mt-2 mt-md-0">
                            <p class="mb-0 text-muted small">
                                Versão 3.1 | Desenvolvido por <strong class="text-secondary">Lenon Yuri</strong>
                            </p>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    <!-- Modal de Ajuda -->
    <div class="modal fade" id="helpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-dark text-white py-3">
                    <h5 class="modal-title"><i class="fas fa-question-circle me-2 text-warning"></i>Guia Rápido por Setor</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-dark small mb-3">
                        <strong><i class="fas fa-universal-access me-1 text-warning" aria-hidden="true"></i> Atalhos de Acessibilidade (Teclado + Leitor de Tela):</strong><br>
                        <code>Alt + 1</code> Avisos · <code>Alt + 2</code> Salas · <code>Alt + 3</code> Aniversariantes · <code>Alt + 4</code> Mídias · <code>Alt + 5</code> CIPA/Eventos/TVs · <code>Alt + 6</code> Ver Tudo<br>
                        <code>Alt + V</code> Ligar/Desligar Guia por Voz · <code>Alt + S</code> Ouvir Resumo do Painel · <code>Alt + C</code> Alto Contraste · <code>Alt + H</code> Abrir Ajuda
                    </div>
                    <div class="accordion" id="helpAccordion">
                        <div class="accordion-item border-0 mb-2 shadow-sm rounded">
                            <h2 class="accordion-header">
                                <button class="accordion-button rounded" type="button" data-bs-toggle="collapse" data-bs-target="#noticesHelp">
                                    <i class="fas fa-bullhorn me-2 text-warning"></i>Setor 01 · Avisos Programados
                                </button>
                            </h2>
                            <div id="noticesHelp" class="accordion-collapse collapse show" data-bs-parent="#helpAccordion">
                                <div class="accordion-body text-muted">
                                    Use os botões de modelo rápido para agilizar. Defina início e fim: fora desse horário o aviso desaparece automaticamente da TV.
                                </div>
                            </div>
                        </div>
                        <div class="accordion-item border-0 mb-2 shadow-sm rounded">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed rounded" type="button" data-bs-toggle="collapse" data-bs-target="#roomsHelp">
                                    <i class="fas fa-door-open me-2 text-primary"></i>Setor 02 · Mapa de Salas &amp; Instrutores
                                </button>
                            </h2>
                            <div id="roomsHelp" class="accordion-collapse collapse" data-bs-parent="#helpAccordion">
                                <div class="accordion-body text-muted">
                                    Cadastre cada sala, curso, instrutor e turno, ou envie uma imagem pronta. Você pode também clicar em <strong>Salvar Arte na TV</strong> para gerar uma imagem Full HD bonita a partir da lista escrita.
                                </div>
                            </div>
                        </div>
                        <div class="accordion-item border-0 mb-2 shadow-sm rounded">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed rounded" type="button" data-bs-toggle="collapse" data-bs-target="#bdayHelp">
                                    <i class="fas fa-birthday-cake me-2 text-warning"></i>Setor 03 · Aniversariantes do Mês
                                </button>
                            </h2>
                            <div id="bdayHelp" class="accordion-collapse collapse" data-bs-parent="#helpAccordion">
                                <div class="accordion-body text-muted">
                                    Cadastre uma única vez com foto ou GIF. Na TV aparece a lista geral do mês e, no dia do aniversário, abre uma tela feliz individual com as frases de alunos e funcionários (1 frase por linha).
                                </div>
                            </div>
                        </div>
                        <div class="accordion-item border-0 shadow-sm rounded">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed rounded" type="button" data-bs-toggle="collapse" data-bs-target="#uploadHelp">
                                    <i class="fas fa-photo-video me-2 text-success"></i>Setor 04 · Mídias &amp; IA
                                </button>
                            </h2>
                            <div id="uploadHelp" class="accordion-collapse collapse" data-bs-parent="#helpAccordion">
                                <div class="accordion-body text-muted">
                                    Envie fotos (JPG, PNG, GIF) ou vídeos (MP4, WEBM) até 500MB, ajuste os segundos das fotos e gere pílulas industriais com Gemini IA.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 bg-light">
                    <button type="button" class="btn btn-primary px-4" data-bs-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de Pré-visualização da Dica da IA -->
    <div class="modal fade" id="aiTipModal" tabindex="-1" aria-labelledby="aiTipModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-dark text-white border-0 py-3">
                    <h5 class="modal-title fw-bold" id="aiTipModalLabel">
                        <i class="fas fa-robot text-primary me-2"></i>Dica do Dia Gerada com IA
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-info border-0 mb-3 small d-flex align-items-center">
                        <i class="fas fa-info-circle me-2 fs-5"></i>
                        <span>Esta pílula informativa foi gerada via Gemini e já está ativa no carrossel do Totem.</span>
                    </div>
                    <div class="card border-0 text-white rounded-3 shadow"
                        style="background: linear-gradient(135deg, #090d16 0%, #031529 100%);">
                        <div class="card-body p-4">
                            <div class="d-flex gap-2 mb-3">
                                <span class="badge" style="background: linear-gradient(135deg, #045cac 0%, #00a1e4 100%); font-size: 0.7rem;">
                                    <i class="fas fa-bolt me-1"></i> DROPS DA INDÚSTRIA
                                </span>
                                <span class="badge bg-secondary" id="modal-ai-category" style="font-size: 0.7rem;">SENAI Conhecimento</span>
                            </div>
                            <h5 class="card-title fw-bold mb-2 text-white" id="modal-ai-title">Título da Dica</h5>
                            <p class="card-text text-light opacity-75 small mb-3" id="modal-ai-summary">Resumo informativo.</p>
                            <div class="border-top border-secondary pt-2 d-flex justify-content-between align-items-center">
                                <span class="badge bg-dark text-light" style="font-size: 0.65rem;">Google AI Studio</span>
                                <span class="text-white-50" style="font-size: 0.7rem;"><i class="far fa-clock me-1"></i>Ao vivo na TV</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 bg-light">
                    <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary px-4" id="modal-btn-regenerate">
                        <i class="fas fa-rotate me-2"></i>Gerar Outra Dica
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Importador Intranet FIEMG (Modo Facil 3 Cliques) -->
    <div class="modal fade" id="intranetImportModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-dark text-white py-3">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-birthday-cake text-warning me-2"></i>Importar Aniversariantes da Intranet (Uberaba)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body p-4">
                    <!-- Passo 1: Favorito magico de 1 clique -->
                    <div class="p-3 mb-3 rounded-3 border border-primary bg-primary bg-opacity-10">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <div class="fw-bold text-primary mb-1">
                                    <i class="fas fa-magic me-1"></i> Jeito Mais Fácil (1 Clique na Barra de Favoritos)
                                </div>
                                <div class="small text-dark">
                                    <strong>Configurar 1 única vez:</strong> mostre a barra de favoritos (<code>Ctrl+Shift+B</code>) e <strong>arraste o botão azul ao lado</strong> até ela.<br>
                                    <strong>Depois, todo mês:</strong> abra os Aniversários na Intranet, escolha o mês e clique nesse favorito — ele traz nomes, cargos e fotos sozinho!
                                </div>
                            </div>
                            <a id="bookmarklet-drag-link" href="#" onclick="alert('Não clique aqui! Arraste este botão azul lá para cima, na barra de favoritos do navegador.'); return false;"
                                class="btn btn-primary fw-bold px-3 py-2 shadow-sm text-nowrap" title="Arraste para a barra de favoritos">
                                🎂 Enviar p/ TV SENAI
                            </a>
                        </div>
                    </div>

                    <!-- Passo 2: Ou carregar arquivo -->
                    <div class="p-3 mb-3 rounded-3 border bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small">
                            <strong>Ou enviar arquivo salvo do computador:</strong>
                            <span class="text-muted">escolha o arquivo <code>.json</code> ou <code>.html</code> (Ctrl+S da Intranet).</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="https://nossaintranet.fiemg.com.br/Aniversarios" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary fw-semibold">
                                <i class="fas fa-external-link-alt me-1"></i> Abrir Intranet
                            </a>
                            <label for="intranet-file-input" class="btn btn-sm btn-dark fw-semibold mb-0">
                                <i class="fas fa-folder-open me-1 text-warning"></i> Escolher Arquivo do PC
                                <input type="file" id="intranet-file-input" accept=".html,.htm,.txt,.csv,.json" class="d-none">
                            </label>
                        </div>
                    </div>

                    <!-- Filtro simples -->
                    <div class="row g-2 align-items-end mb-3">
                        <div class="col-md-8">
                            <label for="intranet-filter-mode" class="form-label fw-bold small text-uppercase mb-1">Quem importar:</label>
                            <select id="intranet-filter-mode" class="form-select">
                                <option value="fidelis" selected>Somente SENAI Uberaba (UBERABA CFP FIDELIS REIS)</option>
                                <option value="uberaba">Todos de Uberaba (SENAI + SESI + Regional)</option>
                                <option value="all">Todos sem filtro</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="button" id="btn-parse-intranet" class="btn btn-warning fw-bold w-100">
                                <i class="fas fa-sync-alt me-1"></i> Atualizar Lista
                            </button>
                        </div>
                    </div>

                    <div id="intranet-import-feedback" class="alert d-none small py-2"></div>

                    <!-- Previa amigavel -->
                    <div id="intranet-preview-box" class="d-none mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-bold text-uppercase text-success">
                                <i class="fas fa-check-circle me-1"></i>Confira abaixo e clique no botão verde "Confirmar e Salvar na TV":
                            </span>
                            <div class="form-check small">
                                <input class="form-check-input" type="checkbox" id="intranet-select-all" checked>
                                <label class="form-check-label" for="intranet-select-all">Marcar todos</label>
                            </div>
                        </div>
                        <div class="table-responsive border rounded" style="max-height: 300px; overflow-y: auto;">
                            <table class="table table-sm table-hover align-middle mb-0 small">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th style="width: 36px;"></th>
                                        <th>Data</th>
                                        <th>Pessoa</th>
                                        <th>Cargo / Unidade</th>
                                    </tr>
                                </thead>
                                <tbody id="intranet-preview-body"></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Opcoes tecnicas recolhidas para nao confundir usuario leigo -->
                    <details class="mt-2">
                        <summary class="small text-muted fw-semibold" style="cursor: pointer;">
                            <i class="fas fa-tools me-1"></i>Opções avançadas (TI) — Colar texto ou usar Console F12
                        </summary>
                        <div class="pt-3">
                            <div class="mb-2">
                                <button type="button" id="btn-copy-intranet-script" class="btn btn-sm btn-outline-dark fw-semibold">
                                    <i class="fas fa-terminal me-1"></i> Copiar Extrator Console (F12)
                                </button>
                            </div>
                            <textarea id="intranet-raw-input" rows="4" class="form-control font-monospace small"
                                placeholder="Cole aqui com Ctrl+V (a lista atualiza sozinha ao colar)..."></textarea>
                        </div>
                    </details>
                </div>
                <div class="modal-footer border-0 p-3 bg-light">
                    <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" id="btn-confirm-intranet-import" class="btn btn-success btn-lg fw-bold px-4" disabled>
                        <i class="fas fa-check-circle me-2"></i>Confirmar e Salvar na TV
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts do Sistema -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../tv/js/drops_engine.js?v=<?= getFileVersion('../tv/js/drops_engine.js') ?>"></script>
    <script src="./js/preview_slideshow.js?v=<?= getFileVersion('./js/preview_slideshow.js') ?>"></script>
    <script src="./js/media_manager.js?v=<?= getFileVersion('./js/media_manager.js') ?>"></script>
    <script src="../assets/js/a11y_assistant.js?v=<?= getFileVersion('../assets/js/a11y_assistant.js') ?>"></script>
    <script src="./js/sector_panels.js?v=<?= getFileVersion('./js/sector_panels.js') ?>"></script>

    <!-- Controlador de Navegação por Setor + Modelos Rápidos -->
    <script>
        (function() {
            const STORAGE_KEY = "senai_admin_sector";
            const sidebar = document.getElementById("sidebar");
            const sidebarToggle = document.getElementById("sidebar-toggle");
            const sidebarBackdrop = document.getElementById("sidebar-backdrop");

            const SECTOR_NAMES = {
                avisos: "Setor 01: Avisos Programados",
                salas: "Setor 02: Mapa de Salas e Instrutores",
                aniversariantes: "Setor 03: Aniversariantes do Mês",
                midias: "Setor 04: Mídias e Inteligência Artificial",
                operacoes: "Setor 05: CIPA, Eventos, Unidade Fechada e TVs",
                all: "Visão Completa: Todos os Módulos",
            };

            function switchSector(target, userTriggered = false) {
                const panels = document.querySelectorAll(".sector-panel");
                const buttons = document.querySelectorAll("[data-sector-target]");

                panels.forEach((panel) => {
                    const sec = panel.getAttribute("data-sector");
                    const visible = target === "all" || sec === target;
                    panel.classList.toggle("is-hidden", !visible);
                    panel.setAttribute("aria-hidden", visible ? "false" : "true");
                });

                buttons.forEach((btn) => {
                    const isActive = btn.getAttribute("data-sector-target") === target;
                    btn.classList.toggle("active", isActive);
                    if (btn.closest(".sector-switcher-grid")) {
                        btn.setAttribute("role", "tab");
                        btn.setAttribute("aria-selected", isActive ? "true" : "false");
                    }
                });

                try {
                    localStorage.setItem(STORAGE_KEY, target);
                } catch (_) {}

                if (sidebar && sidebar.classList.contains("is-open") && sidebarBackdrop) {
                    sidebarBackdrop.click();
                }

                if (userTriggered) {
                    const firstVisibleHeading = document.querySelector(`.sector-panel:not(.is-hidden) .industrial-section-title`);
                    if (firstVisibleHeading) {
                        firstVisibleHeading.setAttribute("tabindex", "-1");
                        firstVisibleHeading.focus({
                            preventScroll: false
                        });
                    }
                    if (window.SenaiA11y) {
                        window.SenaiA11y.announce(`${SECTOR_NAMES[target] || target} aberto.`, {
                            speak: true
                        });
                    }
                }
            }

            document.addEventListener("DOMContentLoaded", () => {
                if (sidebar && sidebarToggle && typeof MutationObserver !== "undefined") {
                    const syncExpanded = () => {
                        sidebarToggle.setAttribute("aria-expanded", sidebar.classList.contains("is-open") ? "true" : "false");
                    };
                    new MutationObserver(syncExpanded).observe(sidebar, { attributes: true, attributeFilter: ["class"] });
                    syncExpanded();
                }

                document.querySelectorAll("[data-sector-target]").forEach((btn) => {
                    btn.addEventListener("click", () => {
                        switchSector(btn.getAttribute("data-sector-target"), true);
                    });
                });

                let saved = "avisos";
                try {
                    saved = localStorage.getItem(STORAGE_KEY) || "avisos";
                } catch (_) {}
                switchSector(saved);
            });

            window.fillNoticeTemplate = function(type) {
                const titulo = document.getElementById("aviso-titulo");
                const prio = document.getElementById("aviso-prioridade");
                const msg = document.getElementById("aviso-mensagem");
                if (!titulo || !prio || !msg) return;

                if (type === "substituicao") {
                    titulo.value = "SUBSTITUIÇÃO DE INSTRUTOR";
                    prio.value = "warning";
                    msg.value = "ATENÇÃO ALUNOS DA TURMA DE [NOME DA TURMA], O INSTRUTOR [NOME] NÃO COMPARECERÁ HOJE. A AULA SERÁ MINISTRADA PELO INSTRUTOR [SUBSTITUTO].";
                } else if (type === "sala") {
                    titulo.value = "ALTERAÇÃO DE SALA";
                    prio.value = "info";
                    msg.value = "ATENÇÃO ALUNOS DA TURMA DE [NOME DA TURMA]: A AULA DE HOJE ACONTECERÁ EXCEPCIONALMENTE NA SALA / LABORATÓRIO [NÚMERO].";
                } else if (type === "urgente") {
                    titulo.value = "COMUNICADO URGENTE";
                    prio.value = "urgent";
                    msg.value = "ATENÇÃO ALUNOS E INSTRUTORES: [ESCREVA AQUI O COMUNICADO URGENTE DA UNIDADE].";
                }
                msg.focus();
            };
        })();
    </script>
</body>

</html>