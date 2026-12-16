<?php
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/core/config.php';
senaiEnsureDir(BACKEND_CACHE_DIR);

define('DEFESA_CIVIL_CONFIG_FILE', BACKEND_CACHE_DIR . '/defesa_civil_config.json');
define('DEFESA_CIVIL_CACHE_FILE', BACKEND_CACHE_DIR . '/cache_defesa_civil.json');
define('DEFESA_CIVIL_CACHE_TTL', 600); // 10 minutos

function getDefesaCivilConfig(): array
{
    $defaults = [
        'ativo' => true,
        'ibge' => '3170107', // Uberaba - MG
        'cidade' => 'Uberaba',
        'exibir_ticker' => true,
        'display_time' => 14,
        'travar_alerta_severo' => true,
    ];

    if (is_file(DEFESA_CIVIL_CONFIG_FILE)) {
        $raw = json_decode((string)@file_get_contents(DEFESA_CIVIL_CONFIG_FILE), true);
        if (is_array($raw)) {
            return array_merge($defaults, $raw);
        }
    }
    return $defaults;
}

function saveDefesaCivilConfig(array $newCfg): array
{
    $current = getDefesaCivilConfig();
    $ibge = preg_replace('/\D+/', '', (string)($newCfg['ibge'] ?? $current['ibge']));
    if (strlen($ibge) !== 7) {
        $ibge = $current['ibge'];
    }

    $cidade = trim((string)($newCfg['cidade'] ?? $current['cidade']));
    if ($cidade === '') {
        $cidade = $current['cidade'];
    }

    $merged = [
        'ativo' => isset($newCfg['ativo']) ? (bool)$newCfg['ativo'] : (bool)$current['ativo'],
        'ibge' => $ibge,
        'cidade' => $cidade,
        'exibir_ticker' => isset($newCfg['exibir_ticker']) ? (bool)$newCfg['exibir_ticker'] : (bool)$current['exibir_ticker'],
        'display_time' => max(6, min(60, (int)($newCfg['display_time'] ?? $current['display_time']))),
        'travar_alerta_severo' => isset($newCfg['travar_alerta_severo']) ? (bool)$newCfg['travar_alerta_severo'] : (bool)($current['travar_alerta_severo'] ?? true),
    ];

    @file_put_contents(
        DEFESA_CIVIL_CONFIG_FILE,
        json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
    @unlink(DEFESA_CIVIL_CACHE_FILE);

    return $merged;
}

function dcNormalizeText(string $text): string
{
    $table = [
        'á'=>'a','à'=>'a','ã'=>'a','â'=>'a','ä'=>'a',
        'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
        'ó'=>'o','ò'=>'o','õ'=>'o','ô'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u',
        'ç'=>'c','ñ'=>'n',
        'Á'=>'a','À'=>'a','Ã'=>'a','Â'=>'a','Ä'=>'a',
        'É'=>'e','È'=>'e','Ê'=>'e','Ë'=>'e',
        'Í'=>'i','Ì'=>'i','Î'=>'i','Ï'=>'i',
        'Ó'=>'o','Ò'=>'o','Õ'=>'o','Ô'=>'o','Ö'=>'o',
        'Ú'=>'u','Ù'=>'u','Û'=>'u','Ü'=>'u',
        'Ç'=>'c','Ñ'=>'n'
    ];
    return mb_strtolower(trim(strtr($text, $table)), 'UTF-8');
}

function dcFlattenField($val): string
{
    if (is_string($val)) {
        return trim(strip_tags($val));
    }
    if (is_array($val)) {
        $parts = [];
        array_walk_recursive($val, static function ($item) use (&$parts) {
            if (is_scalar($item)) {
                $s = trim(strip_tags((string)$item));
                if ($s !== '') {
                    $parts[] = $s;
                }
            }
        });
        return implode(' ', array_unique($parts));
    }
    return '';
}

function dcAlertMatchesMunicipio(array $aviso, string $ibge, string $cidade): bool
{
    $haystackRaw = dcFlattenField([
        $aviso['geocodes'] ?? '',
        $aviso['geocodigos'] ?? '',
        $aviso['municipios'] ?? '',
    ]);

    if ($ibge !== '' && strpos($haystackRaw, $ibge) !== false) {
        return true;
    }

    if ($cidade !== '') {
        $cidadeNorm = dcNormalizeText($cidade);
        $hayNorm = dcNormalizeText($haystackRaw);
        if ($cidadeNorm !== '' && preg_match('/\b' . preg_quote($cidadeNorm, '/') . '\b/u', $hayNorm)) {
            return true;
        }
    }

    return false;
}

function dcParseDateSql(?string $rawDate, int $fallbackTs): string
{
    if ($rawDate) {
        $ts = strtotime($rawDate);
        if ($ts !== false) {
            return date('Y-m-d H:i:s', $ts);
        }
    }
    return date('Y-m-d H:i:s', $fallbackTs);
}

function getDefesaCivilAlerts(bool $forceRefresh = false): array
{
    $cfg = getDefesaCivilConfig();
    if (empty($cfg['ativo'])) {
        return [];
    }

    $nowTs = time();
    $nowSql = date('Y-m-d H:i:s', $nowTs);

    if (!$forceRefresh && is_file(DEFESA_CIVIL_CACHE_FILE)) {
        $age = $nowTs - (filemtime(DEFESA_CIVIL_CACHE_FILE) ?: 0);
        if ($age < DEFESA_CIVIL_CACHE_TTL) {
            $cached = json_decode((string)@file_get_contents(DEFESA_CIVIL_CACHE_FILE), true);
            if (is_array($cached)) {
                return array_values(array_filter($cached, static function ($a) use ($nowSql) {
                    return isset($a['inicio_em'], $a['fim_em'])
                        && $a['inicio_em'] <= $nowSql
                        && $a['fim_em'] >= $nowSql;
                }));
            }
        }
    }

    $ch = curl_init('https://apiprevmet3.inmet.gov.br/avisos/ativos');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_ENCODING => '',
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json, text/plain, */*',
            'Accept-Language: pt-BR,pt;q=0.9',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            'Referer: https://alertas2.inmet.gov.br/',
        ],
    ]);

    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (is_resource($ch) || (is_object($ch) && PHP_VERSION_ID < 80500)) {
        curl_close($ch);
    }

    if ($httpCode !== 200 || !$raw) {
        if (is_file(DEFESA_CIVIL_CACHE_FILE)) {
            $stale = json_decode((string)@file_get_contents(DEFESA_CIVIL_CACHE_FILE), true);
            if (is_array($stale)) {
                return array_values(array_filter($stale, static function ($a) use ($nowSql) {
                    return isset($a['inicio_em'], $a['fim_em'])
                        && $a['inicio_em'] <= $nowSql
                        && $a['fim_em'] >= $nowSql;
                }));
            }
        }
        return [];
    }

    $json = json_decode($raw, true);
    if (!is_array($json)) {
        return [];
    }

    $rawAlerts = array_merge(
        is_array($json['hoje'] ?? null) ? $json['hoje'] : [],
        is_array($json['futuro'] ?? null) ? $json['futuro'] : []
    );

    $result = [];
    $seenIds = [];

    foreach ($rawAlerts as $aviso) {
        if (!is_array($aviso)) {
            continue;
        }
        if (!dcAlertMatchesMunicipio($aviso, (string)$cfg['ibge'], (string)$cfg['cidade'])) {
            continue;
        }

        $idRaw = (string)($aviso['id_aviso'] ?? $aviso['id'] ?? md5(json_encode($aviso)));
        if (isset($seenIds[$idRaw])) {
            continue;
        }
        $seenIds[$idRaw] = true;

        $inicioSql = dcParseDateSql($aviso['data_inicio'] ?? $aviso['inicio'] ?? null, $nowTs);
        $fimSql = dcParseDateSql($aviso['data_fim'] ?? $aviso['fim'] ?? null, $nowTs + 21600);

        $descricao = trim((string)($aviso['descricao'] ?? $aviso['evento'] ?? 'Alerta Meteorológico'));
        $severidade = trim((string)($aviso['severidade'] ?? 'Perigo Potencial'));
        $sevNorm = dcNormalizeText($severidade);
        $cor = strtoupper(trim((string)($aviso['aviso_cor'] ?? '')));

        $isUrgent = strpos($sevNorm, 'grande perigo') !== false
            || $sevNorm === 'perigo'
            || (strpos($sevNorm, 'perigo') !== false && strpos($sevNorm, 'potencial') === false)
            || in_array($cor, ['#FF9900', '#FFA500', '#FF0000', '#E53935'], true);

        $prioridade = $isUrgent ? 'urgent' : 'warning';

        $riscos = dcFlattenField($aviso['riscos'] ?? '');
        $instrucoes = dcFlattenField($aviso['instrucoes'] ?? '');

        $msgParts = ["{$descricao} ({$severidade}) em {$cfg['cidade']}."];
        if ($riscos !== '') {
            $msgParts[] = "Riscos: {$riscos}";
        }
        if ($instrucoes !== '') {
            $msgParts[] = "Defesa Civil: {$instrucoes}";
        }

        $mensagem = preg_replace('/\s+/', ' ', implode(' ', $msgParts));
        if (mb_strlen($mensagem, 'UTF-8') > 420) {
            $mensagem = mb_substr($mensagem, 0, 417, 'UTF-8') . '...';
        }

        $result[] = [
            'id' => 'inmet_' . $idRaw,
            'titulo' => 'DEFESA CIVIL • ' . mb_strtoupper($descricao, 'UTF-8'),
            'mensagem' => $mensagem,
            'prioridade' => $prioridade,
            'exibir_ticker' => !empty($cfg['exibir_ticker']) ? 1 : 0,
            'display_time' => (int)$cfg['display_time'],
            'inicio_em' => $inicioSql,
            'fim_em' => $fimSql,
            'fixar_tela' => (!empty($cfg['travar_alerta_severo']) && $prioridade === 'urgent') ? 1 : 0,
            'origem' => 'defesa_civil_inmet',
            'severidade' => $severidade,
        ];
    }

    @file_put_contents(
        DEFESA_CIVIL_CACHE_FILE,
        json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );

    return array_values(array_filter($result, static function ($a) use ($nowSql) {
        return $a['inicio_em'] <= $nowSql && $a['fim_em'] >= $nowSql;
    }));
}