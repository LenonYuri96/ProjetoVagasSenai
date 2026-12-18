<?php
/**
 * Configuração central — 100% dependente do arquivo .env (sem credenciais hardcoded).
 */

if (!function_exists('senaiLoadEnv')) {
    function senaiLoadEnv(): array
    {
        static $vars = null;
        if ($vars !== null) {
            return $vars;
        }
        $vars = [];

        $candidates = [
            dirname(__DIR__, 2) . '/.env',           // Raiz do projeto (ex: /Totem/.env)
            dirname(__DIR__, 1) . '/.env',           // /Totem/backend/.env
            __DIR__ . '/.env',                       // /Totem/backend/core/.env
            dirname(__DIR__, 2) . '/admin/.env',     // Legado: /Totem/admin/.env
            dirname(__DIR__, 2) . '/admin/php/.env', // Legado: /Totem/admin/php/.env
            dirname(__DIR__, 3) . '/.env',           // Um nível acima do projeto (fora da webroot)
        ];

        foreach ($candidates as $envFile) {
            if (!is_file($envFile) || !is_readable($envFile)) {
                continue;
            }
            $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!is_array($lines)) {
                continue;
            }

            foreach ($lines as $idx => $line) {
                if ($idx === 0) {
                    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
                }
                $line = trim($line);
                if ($line === '' || $line[0] === '#') {
                    continue;
                }
                if (stripos($line, 'export ') === 0) {
                    $line = trim(substr($line, 7));
                }
                $eqPos = strpos($line, '=');
                if ($eqPos === false) {
                    continue;
                }

                $key = trim(substr($line, 0, $eqPos));
                $val = trim(substr($line, $eqPos + 1));

                if ($key === '') {
                    continue;
                }

                if (
                    strlen($val) >= 2 &&
                    (($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
                     ($val[0] === "'" && $val[strlen($val) - 1] === "'"))
                ) {
                    $val = substr($val, 1, -1);
                } else {
                    $hashPos = strpos($val, ' #');
                    if ($hashPos !== false) {
                        $val = trim(substr($val, 0, $hashPos));
                    }
                }

                $vars[$key] = $val;
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
                if (function_exists('putenv')) {
                    @putenv("$key=$val");
                }
            }

            if (!empty($vars)) {
                define('ENV_FILE_LOADED', $envFile);
                break;
            }
        }

        return $vars;
    }
}

$__senaiEnvMap = senaiLoadEnv();

if (!function_exists('senaiEnv')) {
    function senaiEnv(string $key, ?string $default = null): ?string
    {
        $vars = senaiLoadEnv();
        if (array_key_exists($key, $vars)) {
            return $vars[$key];
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string)$_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return (string)$_SERVER[$key];
        }
        $g = getenv($key);
        if ($g !== false && $g !== '') {
            return (string)$g;
        }
        return $default;
    }
}

// Timezone configurável pelo .env (padrão America/Sao_Paulo)
date_default_timezone_set(senaiEnv('APP_TIMEZONE', 'America/Sao_Paulo') ?: 'America/Sao_Paulo');

// Validação estrita: credenciais do banco devem vir do .env
$__missingEnv = [];
foreach (['DB_HOST', 'DB_USER', 'DB_NAME'] as $__reqKey) {
    $__v = senaiEnv($__reqKey);
    if ($__v === null || trim($__v) === '') {
        $__missingEnv[] = $__reqKey;
    }
}
if (senaiEnv('DB_PASS') === null) {
    $__missingEnv[] = 'DB_PASS';
}

if (!defined('DB_ENV_ERROR')) {
    if (!defined('ENV_FILE_LOADED') && !empty($__missingEnv)) {
        define('DB_ENV_ERROR', 'Arquivo .env não encontrado na raiz do projeto.');
    } elseif (!empty($__missingEnv)) {
        define('DB_ENV_ERROR', 'Variáveis obrigatórias ausentes no .env: ' . implode(', ', $__missingEnv));
    } else {
        define('DB_ENV_ERROR', '');
    }
}

if (!defined('DB_HOST')) define('DB_HOST', (string)(senaiEnv('DB_HOST', '') ?? ''));
if (!defined('DB_PORT')) define('DB_PORT', (string)(senaiEnv('DB_PORT', '3306') ?? '3306'));
if (!defined('DB_USER')) define('DB_USER', (string)(senaiEnv('DB_USER', '') ?? ''));
if (!defined('DB_PASS')) define('DB_PASS', (string)(senaiEnv('DB_PASS', '') ?? ''));
if (!defined('DB_NAME')) define('DB_NAME', (string)(senaiEnv('DB_NAME', '') ?? ''));
if (!defined('GEMINI_API_KEY')) define('GEMINI_API_KEY', (string)(senaiEnv('GEMINI_API_KEY', '') ?? ''));

// Caminhos absolutos do projeto (independentes do diretório atual de execução)
if (!defined('PROJECT_ROOT')) define('PROJECT_ROOT', dirname(__DIR__, 2));
if (!defined('BACKEND_CACHE_DIR')) define('BACKEND_CACHE_DIR', dirname(__DIR__) . '/cache');
if (!defined('UPLOADS_ROOT')) define('UPLOADS_ROOT', PROJECT_ROOT . '/uploads');
if (!defined('UPLOAD_DIR_PHOTOS')) define('UPLOAD_DIR_PHOTOS', UPLOADS_ROOT . '/photos/');
if (!defined('UPLOAD_DIR_VIDEOS')) define('UPLOAD_DIR_VIDEOS', UPLOADS_ROOT . '/videos/');
if (!defined('UPLOAD_PERSISTENT_ROOT')) {
    $persistEnv = senaiEnv('UPLOAD_PERSISTENT_ROOT', '');
    define('UPLOAD_PERSISTENT_ROOT', $persistEnv !== '' ? rtrim($persistEnv, '/\\') : dirname(__DIR__, 3) . '/totem_uploads_persistentes');
}

if (!function_exists('senaiJsonResponse')) {
    function senaiJsonResponse(array $payload, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('senaiEnsureDir')) {
    function senaiEnsureDir(string $dir): bool
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return is_dir($dir);
    }
}

if (!function_exists('senaiBackupUpload')) {
    function senaiBackupUpload(string $subDir, string $filename, ?string $sourcePath = null): bool
    {
        $subDir = trim($subDir, '/\\');
        $filename = basename($filename);
        if ($subDir === '' || $filename === '') {
            return false;
        }

        $primary = UPLOADS_ROOT . '/' . $subDir . '/' . $filename;
        $src = ($sourcePath && is_file($sourcePath)) ? $sourcePath : $primary;
        if (!is_file($src)) {
            return false;
        }

        $backupDir = UPLOAD_PERSISTENT_ROOT . '/' . $subDir;
        if (!senaiEnsureDir($backupDir) || !is_writable($backupDir)) {
            return false;
        }

        $dst = $backupDir . '/' . $filename;
        if (is_file($dst) && @filesize($dst) === @filesize($src)) {
            return true;
        }
        return @copy($src, $dst);
    }
}

if (!function_exists('senaiClearPiCache')) {
    function senaiClearPiCache(string $subDir, string $filename): void
    {
        $subDir = trim($subDir, '/\\');
        $baseName = pathinfo(basename($filename), PATHINFO_FILENAME);
        if ($subDir === '' || $baseName === '') {
            return;
        }
        $pattern = UPLOADS_ROOT . '/cache_pi/' . $subDir . '/' . $baseName . '_*';
        foreach (glob($pattern) ?: [] as $cachedFile) {
            if (is_file($cachedFile)) {
                @unlink($cachedFile);
            }
        }
    }
}

if (!function_exists('senaiDeleteUpload')) {
    function senaiDeleteUpload(string $subDir, string $filename): void
    {
        $subDir = trim($subDir, '/\\');
        $filename = basename($filename);
        if ($subDir === '' || $filename === '') {
            return;
        }

        $candidates = [
            UPLOADS_ROOT . '/' . $subDir . '/' . $filename,
            PROJECT_ROOT . '/admin/uploads/' . $subDir . '/' . $filename,
            UPLOAD_PERSISTENT_ROOT . '/' . $subDir . '/' . $filename,
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        senaiClearPiCache($subDir, $filename);
    }
}

if (!function_exists('senaiResolveMedia')) {
    function senaiResolveMedia(string $subDir, string $filename, bool $syncBackup = false): array
    {
        $subDir = trim($subDir, '/\\');
        $filename = basename($filename);
        $defaultRel = 'uploads/' . $subDir . '/' . $filename;

        if ($subDir === '' || $filename === '') {
            return ['exists' => false, 'url' => $defaultRel, 'path' => null];
        }

        $adminDir = UPLOADS_ROOT . '/' . $subDir;
        $adminPath = $adminDir . '/' . $filename;
        if (is_file($adminPath)) {
            if ($syncBackup) {
                senaiBackupUpload($subDir, $filename, $adminPath);
            }
            return ['exists' => true, 'url' => $defaultRel, 'path' => $adminPath];
        }

        $rootPath = PROJECT_ROOT . '/admin/uploads/' . $subDir . '/' . $filename;
        if (is_file($rootPath)) {
            if (senaiEnsureDir($adminDir) && is_writable($adminDir) && @copy($rootPath, $adminPath)) {
                senaiBackupUpload($subDir, $filename, $adminPath);
                return ['exists' => true, 'url' => $defaultRel, 'path' => $adminPath];
            }
            return ['exists' => true, 'url' => 'admin/uploads/' . $subDir . '/' . $filename, 'path' => $rootPath];
        }

        $persistPath = UPLOAD_PERSISTENT_ROOT . '/' . $subDir . '/' . $filename;
        if (is_file($persistPath)) {
            if (senaiEnsureDir($adminDir) && is_writable($adminDir) && @copy($persistPath, $adminPath)) {
                return ['exists' => true, 'url' => $defaultRel, 'path' => $adminPath];
            }
        }

        return ['exists' => false, 'url' => $defaultRel, 'path' => null];
    }
}
