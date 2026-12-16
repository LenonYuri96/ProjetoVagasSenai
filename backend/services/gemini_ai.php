<?php
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/core/config.php';
senaiEnsureDir(BACKEND_CACHE_DIR);

if (!defined('GEMINI_API_KEY')) define('GEMINI_API_KEY', '');
if (!defined('GEMINI_MODEL')) define('GEMINI_MODEL', 'gemini-3.5-flash-lite');
if (!defined('GEMINI_MODEL_FALLBACK')) define('GEMINI_MODEL_FALLBACK', 'gemini-3.8-flash');

function executeGeminiRaw($model, array $payload, $timeout = 10)
{
    $url = "https://generativelanguage.googleapis.com/v1beta/models/" . $model . ":generateContent";

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Accept: application/json',
        'x-goog-api-key: ' . GEMINI_API_KEY
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (is_resource($ch) || (is_object($ch) && PHP_VERSION_ID < 80500)) {
        curl_close($ch);
    }

    if ($httpCode !== 200 || !$response) {
        return ['ok' => false, 'http' => $httpCode, 'raw' => null];
    }

    $json = json_decode($response, true);
    return ['ok' => is_array($json), 'http' => $httpCode, 'raw' => $json];
}

function extractGeminiCandidateText(array $raw)
{
    $parts = $raw['candidates'][0]['content']['parts'] ?? [];
    $textParts = [];
    foreach ($parts as $p) {
        if (!empty($p['thought'])) {
            continue;
        }
        if (isset($p['text']) && $p['text'] !== '') {
            $textParts[] = $p['text'];
        }
    }
    $joined = trim(implode("\n", $textParts));
    return $joined !== '' ? $joined : null;
}

function executeGeminiRequest($model, array $payload, $timeout = 10)
{
    $res = executeGeminiRaw($model, $payload, $timeout);
    if (!$res['ok']) {
        return ['ok' => false, 'http' => $res['http'], 'data' => null];
    }

    $text = extractGeminiCandidateText($res['raw']);
    if (!$text) {
        return ['ok' => false, 'http' => $res['http'], 'data' => null];
    }

    $cleanText = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text));
    $decoded = json_decode($cleanText, true);

    return ['ok' => is_array($decoded), 'http' => $res['http'], 'data' => $decoded];
}

function callGeminiStructured($prompt, array $schema, $systemInstruction = '', $temperature = 0.7, $timeout = 10)
{
    if (empty(GEMINI_API_KEY) || strpos(GEMINI_API_KEY, 'SUA_CHAVE') !== false) {
        return null;
    }

    $payload = [
        "contents" => [
            [
                "role" => "user",
                "parts" => [["text" => $prompt]]
            ]
        ],
        "generationConfig" => [
            "temperature" => $temperature,
            "maxOutputTokens" => 3072,
            "responseMimeType" => "application/json",
            "responseSchema" => $schema
        ]
    ];

    if (!empty($systemInstruction)) {
        $payload["systemInstruction"] = [
            "parts" => [["text" => $systemInstruction]]
        ];
    }

    $res = executeGeminiRequest(GEMINI_MODEL, $payload, $timeout);
    if ($res['ok']) {
        return $res['data'];
    }

    $resFallback = executeGeminiRequest(GEMINI_MODEL_FALLBACK, $payload, $timeout);
    if ($resFallback['ok']) {
        return $resFallback['data'];
    }

    return null;
}

/**
 * Busca ativa na Web com Google Search Grounding (sem responseSchema para evitar conflito da API REST)
 */
function callGeminiWithGoogleSearch($prompt, $systemInstruction = '')
{
    if (empty(GEMINI_API_KEY) || strpos(GEMINI_API_KEY, 'SUA_CHAVE') !== false) {
        return null;
    }

    $payload = [
        "contents" => [
            [
                "role" => "user",
                "parts" => [["text" => $prompt]]
            ]
        ],
        "tools" => [
            ["google_search" => new stdClass()]
        ],
        "generationConfig" => [
            "temperature" => 0.2,
            "maxOutputTokens" => 2200
        ]
    ];

    if (!empty($systemInstruction)) {
        $payload["systemInstruction"] = [
            "parts" => [["text" => $systemInstruction]]
        ];
    }

    // Prioriza gemini-3.8-flash para busca ativa com grounding
    $res = executeGeminiRaw(GEMINI_MODEL_FALLBACK, $payload, 11);
    if (!$res['ok']) {
        $res = executeGeminiRaw(GEMINI_MODEL, $payload, 10);
        if (!$res['ok']) {
            return null;
        }
    }

    $text = extractGeminiCandidateText($res['raw']);
    if (!$text) {
        return null;
    }

    $candidate = $res['raw']['candidates'][0] ?? [];
    $sources = [];
    $chunks = $candidate['groundingMetadata']['groundingChunks'] ?? [];
    foreach ($chunks as $chunk) {
        if (!empty($chunk['web']['uri'])) {
            $sources[] = [
                'title' => $chunk['web']['title'] ?? '',
                'uri'   => $chunk['web']['uri']
            ];
        }
    }

    return [
        'text' => $text,
        'sources' => $sources
    ];
}

function resolveAbsoluteNewsUrl($url, $baseUrl)
{
    $url = html_entity_decode(trim((string)$url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($url === '') return '';
    if (strpos($url, '//') === 0) return 'https:' . $url;
    if (preg_match('/^https?:\/\//i', $url)) return $url;

    $parts = @parse_url($baseUrl);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) return '';
    $origin = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');
    if ($url[0] === '/') return $origin . $url;
    return $origin . '/' . ltrim($url, './');
}

function isValidNewsImageUrl($url)
{
    if (!is_string($url) || !preg_match('/^https?:\/\//i', $url)) return false;
    return !preg_match('/(1x1|pixel|spacer|blank|favicon|sprite|\.svg(\?|$)|news\.google\.com|J6_coFbogxhRI9iM864NL|gstatic\.com\/images)/i', $url);
}

function decodeGoogleNewsArticleUrl($url)
{
    if (!preg_match('/news\.google\.com\/(?:rss\/)?articles\/([A-Za-z0-9_-]+)/i', $url, $m)) {
        return $url;
    }

    $token = $m[1];
    $b64 = strtr($token, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) $b64 .= str_repeat('=', 4 - $pad);
    $decoded = @base64_decode($b64, true);

    // Formato antigo com URL direta embutida no protobuf
    if ($decoded !== false && strpos($decoded, 'AU_yqL') === false && preg_match('/https?:\/\/[^\s"\'<>\\x00-\\x1f]+/i', $decoded, $uMatch)) {
        return $uMatch[0];
    }

    // Formato novo (AU_yqL): consulta batchexecute do Google News
    $ch = curl_init('https://news.google.com/articles/' . $token . '?hl=pt-BR&gl=BR&ceid=BR:pt-419');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_ENCODING => '',
        CURLOPT_TIMEOUT => 3,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
    ]);
    $html = curl_exec($ch);
    if (is_resource($ch) || (is_object($ch) && PHP_VERSION_ID < 80500)) {
        curl_close($ch);
    }

    if (!$html) return $url;

    if (preg_match('/data-n-a-sg="([^"]+)"[^>]*data-n-a-ts="([^"]+)"/i', $html, $pm)
        || preg_match('/data-n-a-ts="([^"]+)"[^>]*data-n-a-sg="([^"]+)"/i', $html, $pmRev)) {
        $sg = !empty($pm[1]) ? $pm[1] : $pmRev[2];
        $ts = !empty($pm[2]) ? $pm[2] : $pmRev[1];

        $payload = json_encode([[['Fbv4je', json_encode(['garturlreq', [['X', 'X', ['X', 'X'], null, null, 1, 1, 'BR:pt-419', null, 1, null, null, null, null, null, 0, 1], 'X', 'X', 1, [1, 1, 1], 1, 1, null, 0, 0, null, 0], $token, $ts, $sg]), null, 'generic']]]);
        $ch2 = curl_init('https://news.google.com/_/DotsSplashUi/data/batchexecute');
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => 'f.req=' . urlencode($payload),
            CURLOPT_TIMEOUT => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded;charset=UTF-8'],
        ]);
        $resp = curl_exec($ch2);
        if (is_resource($ch2) || (is_object($ch2) && PHP_VERSION_ID < 80500)) {
            curl_close($ch2);
        }

        if ($resp && preg_match('/\\\\?"garturlres\\\\?",\s*\\\\?"(https?:(?:\\\\\/|[^"\\\\])+)/i', $resp, $um)) {
            $realUrl = str_replace(['\\/', '\\u003d', '\\u0026'], ['/', '=', '&'], $um[1]);
            if (preg_match('/^https?:\/\//i', $realUrl)) {
                return $realUrl;
            }
        }
    }

    return $url;
}

function extractOgImageFromHtml($html, $effectiveUrl)
{
    if (!is_string($html) || $html === '') return null;

    $patterns = [
        '/<meta[^>]+(?:property|name)=["\']og:image(?::secure_url)?["\'][^>]+content=["\']([^"\']+)["\']/i',
        '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']og:image(?::secure_url)?["\']/i',
        '/<meta[^>]+(?:property|name)=["\']twitter:image(?::src)?["\'][^>]+content=["\']([^"\']+)["\']/i',
        '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']twitter:image(?::src)?["\']/i',
        '/<link[^>]+rel=["\']image_src["\'][^>]+href=["\']([^"\']+)["\']/i',
    ];

    foreach ($patterns as $regex) {
        if (preg_match($regex, $html, $m)) {
            $resolved = resolveAbsoluteNewsUrl($m[1], $effectiveUrl);
            if (isValidNewsImageUrl($resolved)) {
                return $resolved;
            }
        }
    }
    return null;
}

function enrichNewsImagesParallel(array $articles)
{
    if (empty($articles)) return $articles;

    foreach ($articles as $idx => $art) {
        $lnk = $art['link'] ?? '';
        if ($lnk && strpos($lnk, 'news.google.com') !== false) {
            $articles[$idx]['link'] = decodeGoogleNewsArticleUrl($lnk);
        }
    }

    $mh = curl_multi_init();
    $handles = [];

    foreach ($articles as $idx => $art) {
        $lnk = $art['link'] ?? '';
        $hasImg = !empty($art['image']) && isValidNewsImageUrl($art['image']);
        $isRedirect = strpos($lnk, 'vertexaisearch.cloud.google.com') !== false;

        if (!$lnk || $lnk === '#' || !preg_match('/^https?:\/\//i', $lnk)) continue;
        if ($hasImg && !$isRedirect) continue;

        $ch = curl_init($lnk);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_ENCODING => '',
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.8'],
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$idx] = $ch;
    }

    if (!empty($handles)) {
        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running && $status === CURLM_OK) {
                curl_multi_select($mh, 0.2);
            }
        } while ($running > 0 && $status === CURLM_OK);

        foreach ($handles as $idx => $ch) {
            $html = curl_multi_getcontent($ch);
            $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: ($articles[$idx]['link'] ?? '');
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($effectiveUrl && strpos($effectiveUrl, 'vertexaisearch.cloud.google.com') === false) {
                $articles[$idx]['link'] = $effectiveUrl;
            }

            if ($httpCode >= 200 && $httpCode < 400 && $html && empty($articles[$idx]['image'])) {
                $ogImg = extractOgImageFromHtml($html, $effectiveUrl);
                if ($ogImg) {
                    $articles[$idx]['image'] = $ogImg;
                }
            }

            curl_multi_remove_handle($mh, $ch);
            if (is_resource($ch) || (is_object($ch) && PHP_VERSION_ID < 80500)) {
                curl_close($ch);
            }
        }
    }

    curl_multi_close($mh);
    return $articles;
}

/**
 * Busca ativa + Curadoria e Ajuste de Notícias Recentes para o Painel TV
 */
function curateAndSearchNewsWithGemini(array $rssArticles)
{
    if (empty(GEMINI_API_KEY) || strpos(GEMINI_API_KEY, 'SUA_CHAVE') !== false) {
        return null;
    }

    @set_time_limit(45);

    $hoje = date('d/m/Y');
    $limite = date('d/m/Y', strtotime('-14 days'));
    $mesesPt = [
        1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril',
        5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto',
        9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro'
    ];
    $mesNome = $mesesPt[(int)date('n')] ?? date('m');
    $anoAtual = date('Y');

    // Etapa 1: Gemini pesquisa ativamente notícias recentes no Google
    $searchPrompt = "Hoje é {$hoje}. Pesquise na web notícias e comunicados RECENTES publicados entre {$limite} e {$hoje} (priorize {$mesNome} de {$anoAtual} e os últimos 7 dias) sobre:\n"
        . "1) SENAI Uberaba / CFP Fidélis Reis / cursos e eventos em Uberaba e Triângulo Mineiro\n"
        . "2) FIEMG e FIEMG Regional Vale do Rio Grande (indústria mineira, economia, eventos recentes)\n"
        . "3) SENAI Minas Gerais (SENAI MG, Trilhas de Futuro, processos seletivos vigentes)\n"
        . "4) SENAI Nacional / CNI (inovação, indústria 4.0, tecnologia industrial)\n\n"
        . "Liste de 6 a 10 notícias reais mais recentes encontradas, informando para cada uma:\n"
        . "- Título original\n"
        . "- Data exata de publicação (DD/MM/AAAA)\n"
        . "- Fonte (site/portal)\n"
        . "- Categoria (SENAI UBERABA, FIEMG, SENAI MG ou SENAI NACIONAL)\n"
        . "- Resumo curto do que aconteceu (2 linhas)\n"
        . "- URL da notícia\n"
        . "NÃO inclua política partidária/eleições nem notícias antigas com mais de 14 dias.";

    $searchSystem = "Você é um jornalista pesquisador do SENAI Uberaba. Só reporte notícias reais e recentes encontradas na busca, com datas verificadas.";
    $webSearchResult = callGeminiWithGoogleSearch($searchPrompt, $searchSystem);

    // Prepara resumo dos feeds RSS já coletados e ordenados
    $rssContextList = array_slice($rssArticles, 0, 14);
    $rssJson = json_encode(array_map(function ($a) {
        return [
            'title' => $a['title'] ?? '',
            'summary' => $a['summary'] ?? '',
            'category' => $a['category'] ?? '',
            'pubDate' => $a['pubDate'] ?? '',
            'source' => $a['source'] ?? '',
            'image' => $a['image'] ?? '',
            'link' => $a['link'] ?? '',
            'isInstagram' => !empty($a['isInstagram']),
            'isLinkedIn' => !empty($a['isLinkedIn']),
        ];
    }, $rssContextList), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $webText = $webSearchResult['text'] ?? 'Sem resultados adicionais da busca web.';
    $webSourcesJson = json_encode($webSearchResult['sources'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // Etapa 2: Curadoria, filtragem de antigas/repetidas e padronização em JSON estruturado
    $schema = [
        "type" => "ARRAY",
        "items" => [
            "type" => "OBJECT",
            "properties" => [
                "title" => ["type" => "STRING"],
                "summary" => ["type" => "STRING"],
                "category" => [
                    "type" => "STRING",
                    "enum" => ["SENAI UBERABA", "SENAI MG", "FIEMG", "SENAI NACIONAL"]
                ],
                "pubDate" => ["type" => "STRING"],
                "source" => ["type" => "STRING"],
                "image" => ["type" => "STRING"],
                "link" => ["type" => "STRING"],
                "isInstagram" => ["type" => "BOOLEAN"],
                "isLinkedIn" => ["type" => "BOOLEAN"]
            ],
            "required" => ["title", "summary", "category", "pubDate", "source", "image", "link", "isInstagram", "isLinkedIn"]
        ]
    ];

    $curatePrompt = "Hoje é {$hoje}. Você é o editor-chefe do painel de TV do SENAI Uberaba.\n"
        . "Abaixo estão:\n"
        . "A) RESULTADOS DA BUSCA ATIVA NA WEB:\n{$webText}\n\n"
        . "FONTES ENCONTRADAS NA WEB:\n{$webSourcesJson}\n\n"
        . "B) NOTÍCIAS DOS FEEDS RSS:\n{$rssJson}\n\n"
        . "REGRAS OBRIGATÓRIAS:\n"
        . "1) Selecione entre 6 e 10 notícias MAIS RECENTES possíveis (entre {$limite} e {$hoje}). Descarte qualquer notícia antiga ou com inscrições que já encerraram antes de {$hoje}.\n"
        . "2) Ordene da MAIS NOVA para a mais antiga.\n"
        . "3) Remova duplicadas sobre o mesmo assunto (ex: não repita várias chamadas sobre o mesmo edital).\n"
        . "4) Ajuste o título para ficar direto e limpo para TV (máx. 95 caracteres, sem nome do portal no final, sem excesso de emojis).\n"
        . "5) Ajuste o resumo para ficar claro, completo e sem corte abrupto (entre 90 e 200 caracteres, frases completas, sem hashtags).\n"
        . "6) 'pubDate' deve estar no formato DD/MM/AAAA.\n"
        . "7) Se a notícia veio do RSS e tiver 'image' válida, mantenha a URL em 'image'; caso contrário deixe '' (string vazia). Em 'link', use a URL real da notícia (do RSS ou de FONTES ENCONTRADAS NA WEB) ou ''. Nunca invente URLs.\n"
        . "8) Zero conteúdo político-partidário.";

    $curated = callGeminiStructured(
        $curatePrompt,
        $schema,
        "Você retorna exclusivamente JSON válido com notícias reais, recentes e bem editadas para painel digital corporativo.",
        0.25,
        10
    );

    if (!is_array($curated) || count($curated) === 0) {
        return null;
    }

    $nowTs = time();
    $maxAge = 15 * 86400; // 15 dias
    $finalList = [];
    $seen = [];

    foreach ($curated as $item) {
        $title = trim((string)($item['title'] ?? ''));
        $summary = trim((string)($item['summary'] ?? ''));
        $pubDate = trim((string)($item['pubDate'] ?? $hoje));
        if ($title === '' || $summary === '') continue;

        // Valida data DD/MM/AAAA
        $ts = $nowTs;
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $pubDate, $m)) {
            $parsedTs = strtotime("{$m[3]}-{$m[2]}-{$m[1]} 12:00:00");
            if ($parsedTs !== false) {
                if (($nowTs - $parsedTs) > $maxAge || ($parsedTs - $nowTs) > 86400) {
                    continue; // descarta se o modelo deixou passar data velha
                }
                $ts = $parsedTs;
            }
        } else {
            $pubDate = $hoje;
        }

        $dedupKey = mb_strtolower(preg_replace('/\s+/', ' ', mb_substr($title, 0, 45, 'UTF-8')), 'UTF-8');
        if (isset($seen[$dedupKey])) continue;
        $seen[$dedupKey] = true;

        $img = html_entity_decode(trim((string)($item['image'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($img !== '' && !isValidNewsImageUrl($img)) {
            $img = '';
        }

        $lnk = html_entity_decode(trim((string)($item['link'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($lnk !== '' && !preg_match('/^https?:\/\//i', $lnk)) {
            $lnk = '#';
        }

        $finalList[] = [
            'type' => 'news_drop',
            'title' => $title,
            'summary' => $summary,
            'image' => $img !== '' ? $img : null,
            'video' => null,
            'isVideo' => false,
            'hasVideo' => false,
            'isInstagram' => !empty($item['isInstagram']),
            'isLinkedIn' => !empty($item['isLinkedIn']),
            'category' => $item['category'] ?? 'SENAI UBERABA',
            'pubDate' => $pubDate,
            'source' => trim((string)($item['source'] ?? 'Gemini Busca Web')),
            'link' => $lnk !== '' ? $lnk : '#',
            'timestamp' => $ts
        ];
    }

    if (empty($finalList)) {
        return null;
    }

    usort($finalList, static function ($a, $b) {
        return ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0);
    });

    // Busca og:image e resolve URLs finais das matérias em paralelo
    $finalList = enrichNewsImagesParallel($finalList);

    return array_map(static function ($row) {
        unset($row['timestamp']);
        return $row;
    }, $finalList);
}

function sanitizeDropIcon($icon)
{
    $icon = trim((string)$icon);
    $map = [
        'cube' => '🧊',
        'sun' => '☀️',
        'cpu' => '🤖',
        'pen-tool' => '📐',
        'bolt' => '⚡',
        'wrench' => '🔧',
        'robot' => '🤖',
        'shield' => '🦺',
        'gear' => '⚙️',
        'settings' => '⚙️',
        'chip' => '🔌',
        'flame' => '🔥',
        'chart' => '📈',
        'lightbulb' => '💡',
    ];
    $lower = strtolower($icon);
    if (isset($map[$lower])) {
        return $map[$lower];
    }
    // Se vier só texto ASCII (ex: nome de ícone em inglês), troca por emoji padrão
    if ($icon === '' || preg_match('/^[a-z0-9_-]+$/i', $icon)) {
        return '✨';
    }
    return $icon;
}

function readJsonHistory($file, $limit = 16)
{
    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true);
        if (is_array($data)) {
            return array_slice($data, -$limit);
        }
    }
    return [];
}

function appendJsonHistory($file, array $items, $limit = 16)
{
    $history = readJsonHistory($file, $limit);
    foreach ($items as $item) {
        if ($item !== '') {
            $history[] = $item;
        }
    }
    $history = array_values(array_slice(array_unique($history), -$limit));
    @file_put_contents($file, json_encode($history, JSON_UNESCAPED_UNICODE));
}

function getExpandedTopicsPool()
{
    return [
        "Programação de CLPs e Linguagem Ladder",
        "Inversores de Frequência e Partida Suave de Motores",
        "Pneumática e Eletropneumática Industrial",
        "Soldagem MIG/MAG, TIG e Ensaios Não Destrutivos",
        "Usinagem CNC e Tolerâncias na Metrologia",
        "Manutenção Preditiva com Análise de Vibração",
        "Termografia Elétrica em Painéis Industriais",
        "Redes Industriais Modbus, Profibus e Profinet",
        "Robótica Colaborativa (Cobots) na Linha de Montagem",
        "Segurança em Máquinas (NR-12) e Cortinas de Luz",
        "Segurança em Instalações Elétricas (NR-10) e Bloqueio LOTO",
        "Impressão 3D e Manufatura Aditiva em Peças de Reposição",
        "Visão Computacional para Controle de Qualidade",
        "Eficiência Energética e Correção de Fator de Potência",
        "Lean Manufacturing, 5S e Redução de Setup (SMED)",
        "Instrumentação Industrial: Sensores Indutivos, Capacitivos e Ópticos",
        "Hidráulica Proporcional em Prensas e Atuadores",
        "Energia Solar Fotovoltaica na Indústria Mineira",
        "Manutenção Autônoma (TPM) no Chão de Fábrica",
        "Internet das Coisas Industrial (IIoT) e Telemetria",
        "Gêmeos Digitais e Simulação de Processos Fabris",
        "Metrologia Dimensional: Paquímetro, Micrômetro e Relógio Comparador",
        "Desenho Técnico CAD 3D e Prototipagem Rápida",
        "Logística 4.0, RFID e Rastreabilidade de Produção"
    ];
}

function getVariedOfflineFallbacks($count = 4)
{
    $pool = [
        [
            "tag_type" => "DESAFIO TÉCNICO",
            "icon" => "⚡",
            "title" => "Para Que Serve o Inversor de Frequência?",
            "summary" => "Controla a velocidade e o torque de motores trifásicos variando a frequência da rede, gerando partida suave e economia de energia.",
            "category" => "SENAI UBERABA"
        ],
        [
            "tag_type" => "INDÚSTRIA 4.0",
            "icon" => "🤖",
            "title" => "Cobots Trabalham Lado a Lado com Pessoas",
            "summary" => "Robôs colaborativos têm sensores de força que param o braço ao menor toque, dispensando grades fechadas em tarefas leves.",
            "category" => "SENAI MG"
        ],
        [
            "tag_type" => "DICA DE OFICINA",
            "icon" => "🔧",
            "title" => "Bloqueio LOTO Salva Vidas na Manutenção",
            "summary" => "Travar e etiquetar disjuntores e válvulas antes de intervir na máquina impede religamentos acidentais durante o serviço.",
            "category" => "FIEMG"
        ],
        [
            "tag_type" => "METROLOGIA",
            "icon" => "📏",
            "title" => "Micrômetro Garante Precisão Centesimal",
            "summary" => "Enquanto o paquímetro lê até 0,02 mm, o micrômetro mede centésimos e milésimos em eixos e peças usinadas em CNC.",
            "category" => "SENAI NACIONAL"
        ],
        [
            "tag_type" => "AUTOMAÇÃO",
            "icon" => "🔌",
            "title" => "Sensores Indutivos Detectam Sem Contato",
            "summary" => "Por campo eletromagnético, identificam peças metálicas na esteira sem desgaste mecânico e com alta velocidade de resposta.",
            "category" => "SENAI UBERABA"
        ],
        [
            "tag_type" => "MANUTENÇÃO",
            "icon" => "🌡️",
            "title" => "Termografia Encontra Falhas Antes da Quebra",
            "summary" => "Câmeras térmicas revelam conexões frouxas e sobrecarga em barramentos elétricos sem precisar desligar a produção.",
            "category" => "SENAI MG"
        ],
        [
            "tag_type" => "QUALIDADE",
            "icon" => "🎯",
            "title" => "Metodologia 5S Organiza o Chão de Fábrica",
            "summary" => "Utilização, organização, limpeza, padronização e disciplina reduzem desperdícios e acidentes nos laboratórios e oficinas.",
            "category" => "FIEMG"
        ],
        [
            "tag_type" => "INOVAÇÃO",
            "icon" => "🖨️",
            "title" => "Impressão 3D Acelera Gabaritos Industriais",
            "summary" => "Polímeros de engenharia impressos em horas substituem suportes usinados em dias, reduzindo custos de prototipagem.",
            "category" => "SENAI NACIONAL"
        ],
        [
            "tag_type" => "PNEUMÁTICA",
            "icon" => "💨",
            "title" => "Unidade Lubrefil Protege Válvulas e Cilindros",
            "summary" => "Filtrar umidade e regular a pressão do ar comprimido evita travamento de atuadores e corrosão interna nas linhas.",
            "category" => "SENAI UBERABA"
        ],
        [
            "tag_type" => "SOLDAGEM",
            "icon" => "🔥",
            "title" => "Gás de Proteção Define Qualidade na MIG/MAG",
            "summary" => "A mistura argônio e CO2 protege a poça de fusão contra oxidação, garantindo cordões uniformes e menos respingos.",
            "category" => "SENAI MG"
        ]
    ];
    shuffle($pool);
    return array_slice($pool, 0, $count);
}

// Só executa as rotas HTTP se gemini.php for chamado diretamente (permite require_once no get_drops.php)
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Cache-Control: post-check=0, pre-check=0', false);
    header('Pragma: no-cache');
    header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
    header('X-LiteSpeed-Cache-Control: no-cache');

    $action = $_GET['action'] ?? 'batch_drops';
    $force = isset($_GET['force']) && $_GET['force'] == '1';

    $horaAtual = (int) date('H');
    if ($horaAtual < 12) {
        $turno = "Manhã (aprendizado prático, metrologia e segurança em oficinas)";
    } elseif ($horaAtual < 18) {
        $turno = "Tarde (projetos integradores, automação, soldagem e laboratórios)";
    } else {
        $turno = "Noite (carreira industrial, gestão da produção e alta tecnologia)";
    }

    $systemBase = "Você é o redator técnico do painel digital do SENAI Uberaba e FIEMG Regional Vale do Rio Grande. "
        . "Seu público são estudantes de cursos técnicos (mecatrônica, automação, eletrotécnica, mecânica, computação gráfica, logística) e instrutores. "
        . "Escreva conteúdo técnico variado, atual, prático e direto. NUNCA repita temas clássicos como relé térmico ou sobrecarga.";

    $injectGeneratedDailyTip = static function (array $items) {
        $tipFile = BACKEND_CACHE_DIR . '/cache_daily_tip.json';
        if (!is_file($tipFile)) return $items;
        $tip = json_decode((string)file_get_contents($tipFile), true);
        if (!is_array($tip) || empty($tip['title']) || empty($tip['summary'])) {
            return $items;
        }
        $tipCard = [
            'tag_type' => 'DICA GERADA',
            'icon'     => '💡',
            'title'    => $tip['title'],
            'summary'  => $tip['summary'],
            'category' => $tip['category'] ?? 'SENAI UBERABA',
        ];
        $normTitle = mb_strtolower(trim($tip['title']), 'UTF-8');
        $filtered = array_values(array_filter($items, static function ($it) use ($normTitle) {
            return mb_strtolower(trim((string)($it['title'] ?? '')), 'UTF-8') !== $normTitle;
        }));
        array_unshift($filtered, $tipCard);
        return array_slice($filtered, 0, 5);
    };

    if ($action === 'batch_drops') {
        $cacheFile = BACKEND_CACHE_DIR . '/cache_batch_drops_v2.json';
        $topicsHistoryFile = BACKEND_CACHE_DIR . '/history_batch_topics.json';
        $titlesHistoryFile = BACKEND_CACHE_DIR . '/history_batch_titles.json';
        $cacheTime = 3600;

        if (!$force && file_exists($cacheFile) && (time() - filemtime($cacheFile) < $cacheTime)) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($cached) && count($cached) > 0) {
                foreach ($cached as &$c) {
                    if (is_array($c)) {
                        $c['icon'] = sanitizeDropIcon($c['icon'] ?? '');
                    }
                }
                unset($c);
                $cached = $injectGeneratedDailyTip($cached);
                echo json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
        }

        $allTopics = getExpandedTopicsPool();
        $recentTopics = readJsonHistory($topicsHistoryFile, 12);
        $availableTopics = array_values(array_diff($allTopics, $recentTopics));
        if (count($availableTopics) < 4) {
            $availableTopics = $allTopics;
        }
        shuffle($availableTopics);
        $chosenTopics = array_slice($availableTopics, 0, 4);

        $recentTitles = readJsonHistory($titlesHistoryFile, 12);
        $avoidTitlesText = !empty($recentTitles)
            ? " NUNCA repita ou parafraseie estes títulos recentes: " . implode(" | ", $recentTitles) . "."
            : "";

        $schema = [
            "type" => "ARRAY",
            "items" => [
                "type" => "OBJECT",
                "properties" => [
                    "tag_type" => ["type" => "STRING"],
                    "icon" => ["type" => "STRING"],
                    "title" => ["type" => "STRING"],
                    "summary" => ["type" => "STRING"],
                    "category" => [
                        "type" => "STRING",
                        "enum" => ["SENAI UBERABA", "SENAI MG", "FIEMG", "SENAI NACIONAL"]
                    ]
                ],
                "required" => ["tag_type", "icon", "title", "summary", "category"]
            ]
        ];

        $prompt = "Gere exatamente 4 cards variados para a TV do SENAI no turno da {$turno} (" . date('d/m/Y H:i') . "). "
            . "Para o campo 'icon', use OBRIGATORIAMENTE 1 único emoji Unicode (ex: ⚡, 🤖, 🔧, ☀️, 🖨️) e NUNCA palavras em inglês como cube, sun ou cpu. "
            . "Use OBRIGATORIAMENTE estes 4 temas sorteados (1 card por tema): "
            . "1) {$chosenTopics[0]} (estilo DESAFIO TÉCNICO: pergunta + resposta objetiva); "
            . "2) {$chosenTopics[1]} (estilo INDÚSTRIA 4.0); "
            . "3) {$chosenTopics[2]} (estilo PROFISSÃO EM ALTA na região de Uberaba / MG); "
            . "4) {$chosenTopics[3]} (estilo DICA DE OFICINA). "
            . "Distribua entre SENAI UBERABA, SENAI MG, FIEMG e SENAI NACIONAL." . $avoidTitlesText;

        $result = callGeminiStructured($prompt, $schema, $systemBase, 0.95);

        if (is_array($result) && count($result) >= 3) {
            foreach ($result as &$r) {
                $r['icon'] = sanitizeDropIcon($r['icon'] ?? '');
            }
            unset($r);

            $newTitles = array_map(fn($r) => $r['title'] ?? '', $result);
            appendJsonHistory($topicsHistoryFile, $chosenTopics, 12);
            appendJsonHistory($titlesHistoryFile, $newTitles, 12);

            file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $result = $injectGeneratedDailyTip($result);
            echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        echo json_encode($injectGeneratedDailyTip(getVariedOfflineFallbacks(4)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'daily_tip') {
        $cacheFile = BACKEND_CACHE_DIR . '/cache_daily_tip.json';
        $historyFile = BACKEND_CACHE_DIR . '/history_daily_tip.json';
        $cacheTime = 21600;

        if ($force) {
            @unlink(BACKEND_CACHE_DIR . '/cache_batch_drops_v2.json');
        }

        if (!$force && file_exists($cacheFile) && (time() - filemtime($cacheFile) < $cacheTime)) {
            $cached = file_get_contents($cacheFile);
            if (!empty($cached) && $cached !== '[]') {
                echo $cached;
                exit;
            }
        }

        $topicsPool = getExpandedTopicsPool();
        $recent = readJsonHistory($historyFile, 12);
        $availableTopics = array_values(array_diff($topicsPool, $recent));
        if (empty($availableTopics)) {
            $availableTopics = $topicsPool;
        }
        $chosenTopic = $availableTopics[array_rand($availableTopics)];

        $categories = ["SENAI UBERABA", "SENAI MG", "FIEMG", "SENAI NACIONAL"];
        $chosenCategory = $categories[array_rand($categories)];

        $schema = [
            "type" => "OBJECT",
            "properties" => [
                "title" => ["type" => "STRING"],
                "summary" => ["type" => "STRING"],
                "category" => ["type" => "STRING", "enum" => $categories]
            ],
            "required" => ["title", "summary", "category"]
        ];

        $prompt = "Gere uma pílula técnica chamativa sobre '{$chosenTopic}' no turno da {$turno}. Categoria: '{$chosenCategory}'.";
        $result = callGeminiStructured($prompt, $schema, $systemBase, 0.95);

        if ($result && !empty($result['title']) && !empty($result['summary'])) {
            appendJsonHistory($historyFile, [$chosenTopic], 12);
            $finalJson = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            file_put_contents($cacheFile, $finalJson);
            echo $finalJson;
            exit;
        }

        $fallbackList = getVariedOfflineFallbacks(1);
        $fallbackTip = [
            "title" => $fallbackList[0]['title'],
            "summary" => $fallbackList[0]['summary'],
            "category" => $fallbackList[0]['category']
        ];
        $fallbackJson = json_encode($fallbackTip, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        file_put_contents($cacheFile, $fallbackJson);
        echo $fallbackJson;
        exit;
    }

    if ($action === 'daily_quiz') {
        $cacheFile = BACKEND_CACHE_DIR . '/cache_daily_quiz.json';
        $cacheTime = 21600;

        if (!$force && file_exists($cacheFile) && (time() - filemtime($cacheFile) < $cacheTime)) {
            $cached = file_get_contents($cacheFile);
            if (!empty($cached) && $cached !== '[]') {
                echo $cached;
                exit;
            }
        }

        $schema = [
            "type" => "OBJECT",
            "properties" => [
                "question" => ["type" => "STRING"],
                "options" => ["type" => "ARRAY", "items" => ["type" => "STRING"]],
                "correct_option" => ["type" => "STRING"],
                "explanation" => ["type" => "STRING"],
                "category" => ["type" => "STRING", "enum" => ["SENAI UBERABA", "SENAI MG"]]
            ],
            "required" => ["question", "options", "correct_option", "explanation", "category"]
        ];

        $prompt = "Crie uma pergunta de múltipla escolha com exatamente 3 opções técnicas de chão de fábrica sobre CLP, pneumática, soldagem ou metrologia para o turno da {$turno}.";
        $result = callGeminiStructured($prompt, $schema, $systemBase, 0.95);

        if (
            $result &&
            !empty($result['question']) &&
            is_array($result['options'] ?? null) &&
            count($result['options']) >= 3 &&
            !empty($result['correct_option']) &&
            in_array($result['correct_option'], $result['options'], true)
        ) {
            $opts = array_slice($result['options'], 0, 3);
            if (!in_array($result['correct_option'], $opts, true)) {
                $opts[2] = $result['correct_option'];
                shuffle($opts);
            }
            $result['options'] = array_values($opts);
            $finalJson = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            file_put_contents($cacheFile, $finalJson);
            echo $finalJson;
            exit;
        }

        $quizFallbackPool = [
            [
                "question" => "Qual instrumento oferece precisão centesimal direta na medição de eixos usinados?",
                "options" => ["Micrômetro Externo", "Trena Metálica", "Esquadro de Aço"],
                "correct_option" => "Micrômetro Externo",
                "explanation" => "O micrômetro utiliza fuso micrométrico com leitura típica de 0,01 mm ou 0,001 mm.",
                "category" => "SENAI UBERABA"
            ],
            [
                "question" => "Na programação de CLPs, qual linguagem utiliza representação gráfica baseada em contatos e bobinas?",
                "options" => ["Linguagem Ladder", "CSS Grid", "SQL Relacional"],
                "correct_option" => "Linguagem Ladder",
                "explanation" => "A linguagem Ladder simula diagramas de comandos elétricos com contatos normalmente abertos/fechados e bobinas.",
                "category" => "SENAI MG"
            ],
            [
                "question" => "Na segurança do trabalho (NR-10), qual procedimento garante que um painel não seja religado durante a manutenção?",
                "options" => ["Bloqueio e Etiquetagem (LOTO)", "Pintura do Gabinete", "Aumento da Tensão Nominal"],
                "correct_option" => "Bloqueio e Etiquetagem (LOTO)",
                "explanation" => "O método Lockout/Tagout trava mecanicamente o seccionamento e identifica o responsável pela intervenção.",
                "category" => "SENAI UBERABA"
            ]
        ];
        echo json_encode($quizFallbackPool[array_rand($quizFallbackPool)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    echo json_encode([
        'status' => 'API Gemini SENAI pronta',
        'api_key_configured' => !empty(GEMINI_API_KEY),
        'model' => GEMINI_MODEL,
        'fallback_model' => GEMINI_MODEL_FALLBACK
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}