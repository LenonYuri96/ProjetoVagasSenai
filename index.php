<?php
// Inicializa o banco de dados e cria tabelas/usuário automaticamente
require_once 'backend/core/db.php';
getDB(); // Isso já cria as tabelas e o usuário admin se não existirem

// Função para obter a versão do arquivo (timestamp da última modificação)
function getFileVersion($file)
{
    if (file_exists($file)) {
        return filemtime($file);
    }
    return time(); // fallback
}

// Caminhos dos arquivos locais
$indexJs = './portal/js/portal.js';
$indexCss = './portal/css/portal.css';
$configJs = './assets/js/app_config.js';
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel de Acesso - SENAI</title>
    <script>
        (function () {
            var search = window.location.search || "";
            if (/[?&]portal=1/i.test(search)) return;

            function isRaspberryOuFraco() {
                var ua = navigator.userAgent || "";
                var plat = navigator.platform || "";

                if (/armv6|armv7|armhf|aarch64|raspbian|raspberry|midori|epiphany|luakit|uzbl|linux.*arm/i.test(ua + " " + plat)) {
                    return true;
                }
                if (/Chromium/i.test(ua) && !/Edg\//i.test(ua)) {
                    return true;
                }
                try {
                    if (navigator.userAgentData && navigator.userAgentData.brands && /Linux/i.test(ua)) {
                        var hasChrom = false, hasChrome = false, hasEdge = false;
                        for (var i = 0; i < navigator.userAgentData.brands.length; i++) {
                            var b = navigator.userAgentData.brands[i].brand || "";
                            if (b === "Chromium") hasChrom = true;
                            if (b === "Google Chrome") hasChrome = true;
                            if (b === "Microsoft Edge") hasEdge = true;
                        }
                        if (hasChrom && !hasChrome && !hasEdge) return true;
                    }
                } catch (e) {}

                var cores = typeof navigator.hardwareConcurrency === "number" ? navigator.hardwareConcurrency : 0;
                var ram = typeof navigator.deviceMemory === "number" ? navigator.deviceMemory : 0;
                if ((cores > 0 && cores <= 2) || (ram > 0 && ram <= 2)) {
                    return true;
                }

                try {
                    var canvas = document.createElement("canvas");
                    var gl = canvas.getContext("webgl") || canvas.getContext("experimental-webgl");
                    if (!gl) return true;
                    var dbg = gl.getExtension("WEBGL_debug_renderer_info");
                    if (dbg) {
                        var renderer = gl.getParameter(dbg.UNMASKED_RENDERER_WEBGL) || "";
                        if (/VC4|V3D|VideoCore|Broadcom|SwiftShader|llvmpipe|softpipe/i.test(renderer)) {
                            return true;
                        }
                    }
                } catch (e) {}

                return false;
            }

            function isHardwarePiOuGpuPi() {
                var ua = navigator.userAgent || "";
                var plat = navigator.platform || "";
                if (/armv6|armv7|armhf|aarch64|raspbian|raspberry|midori|epiphany|luakit|uzbl|linux.*arm/i.test(ua + " " + plat)) {
                    return true;
                }
                try {
                    var canvas = document.createElement("canvas");
                    var gl = canvas.getContext("webgl") || canvas.getContext("experimental-webgl");
                    if (gl) {
                        var dbg = gl.getExtension("WEBGL_debug_renderer_info");
                        if (dbg) {
                            var renderer = gl.getParameter(dbg.UNMASKED_RENDERER_WEBGL) || "";
                            if (/VC4|V3D|VideoCore|Broadcom/i.test(renderer)) return true;
                        }
                    }
                } catch (e) {}
                return false;
            }

            var isKioskParam = /[?&]kiosk=1/i.test(search);
            var isFullscreen = false;
            try {
                isFullscreen =
                    (window.matchMedia && window.matchMedia("(display-mode: fullscreen)").matches) ||
                    (window.screen && Math.abs(window.innerWidth - window.screen.width) <= 4 && Math.abs(window.innerHeight - window.screen.height) <= 4);
            } catch (e) {}

            if (isKioskParam || isHardwarePiOuGpuPi() || (isFullscreen && isRaspberryOuFraco())) {
                window.location.replace("./tv/index.html" + search);
            }
        })();
    </script>

    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- CSS Local com versionamento -->
    <link rel="stylesheet" href="./portal/css/portal.css?v=<?= getFileVersion($indexCss) ?>">
    <link rel="icon" href="./images/favicon.ico" type="image/x-icon">
</head>

<body class="d-flex flex-column min-vh-100">
    <a href="#portal-main" class="visually-hidden-focusable btn btn-warning position-fixed top-0 start-0 m-2 z-3">Pular para o acesso principal</a>
    <div id="a11y-announcer" class="visually-hidden" aria-live="polite" aria-atomic="true"></div>
    <div id="a11y-announcer-urgent" class="visually-hidden" aria-live="assertive" aria-atomic="true"></div>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark shadow-sm">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="./index.php">
                <img src="./assets/images/senai-logo-0.png" alt="Logo SENAI" class="logo py-1"
                    onerror="this.style.display='none'">
            </a>
            <h1 class="navbar-title text-white mb-0 d-none d-md-block fs-4 fw-semibold">Sistema de Gestão de Mídias</h1>
            <div class="ms-auto">
                <button type="button" id="btn-toggle-voice-guide" class="btn btn-sm btn-outline-light me-2" aria-pressed="false" title="Atalho: Alt+V"><i class="fas fa-volume-up me-1" aria-hidden="true"></i><span data-voice-label>Guia por Voz</span></button>
                <span id="clock" class="text-white clock-glow font-monospace" aria-hidden="true"></span>
            </div>
        </div>
    </nav>

    <!-- Conteúdo Principal -->
    <main id="portal-main" tabindex="-1" class="d-flex align-items-center flex-grow-1 py-5">
        <div class="container">
            <div class="access-card text-center fade-in">
                <div class="brand-decorator mb-4 mx-auto"></div>
                <h2 class="welcome-text mb-2">Bem-vindo ao Sistema SENAI</h2>
                <p class="lead text-muted mb-5">Selecione o painel que deseja acessar para continuar</p>

                <div class="options-container d-flex justify-content-center gap-3 flex-wrap">
                    <a href="./tv/index.html" class="btn btn-access btn-user text-white">
                        <i class="fas fa-desktop me-2"></i> Painel de Exibição
                    </a>
                    <button type="button" class="btn btn-access btn-admin text-white" data-bs-toggle="modal"
                        data-bs-target="#adminAuthModal">
                        <i class="fas fa-sliders-h me-2"></i> Área Administrativa
                    </button>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal de Autenticação -->
    <div class="modal fade" id="adminAuthModal" tabindex="-1" aria-labelledby="adminAuthModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-semibold" id="adminAuthModalLabel">
                        <i class="fas fa-lock me-2 text-warning"></i>Acesso Restrito
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Fechar"></button>
                </div>
                <form id="adminLoginForm">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label for="adminPassword" class="form-label text-muted fw-semibold">Senha de Acesso</label>
                            <input type="password" class="form-control form-control-lg text-center" id="adminPassword"
                                placeholder="Digite a senha administrativa" required autocomplete="current-password">
                            <div id="passwordError" class="invalid-feedback text-start" role="alert">
                                Senha incorreta. Tente novamente.
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 px-4 pb-4 pt-0">
                        <button type="button" class="btn btn-outline-secondary px-4 py-2"
                            data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary px-4 py-2">Confirmar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Rodapé -->
    <footer class="user-footer py-3 mt-auto bg-dark">
        <div class="container">
            <div class="row align-items-center text-center text-md-start">
                <div class="col-md-6">
                    <p class="mb-0 text-white-50">
                        <i class="fas fa-copyright me-1"></i> <span id="current-year"></span> SENAI - Sistema de Vagas
                    </p>
                </div>
                <div class="col-md-6 text-md-end mt-2 mt-md-0">
                    <p class="mb-0 text-white-50">Desenvolvido por <strong class="text-white">Lenon Yuri</strong></p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script src="./assets/js/app_config.js?v=<?= getFileVersion($configJs) ?>"></script>
    <script src="./assets/js/a11y_assistant.js?v=<?= getFileVersion("./assets/js/a11y_assistant.js") ?>"></script>
    <script src="./portal/js/portal.js?v=<?= getFileVersion($indexJs) ?>"></script>
</body>

</html>