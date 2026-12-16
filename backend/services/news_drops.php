<?php
date_default_timezone_set('America/Sao_Paulo');
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
header('X-LiteSpeed-Cache-Control: no-cache');

require_once __DIR__ . '/gemini_ai.php';

$cacheFile = BACKEND_CACHE_DIR . '/cache_drops_v2.json';
$cacheTime = 1800; // 30 minutos (evita chamadas excessivas ao Gemini e mantém notícias do dia/semana)
$force = isset($_GET['force']) && $_GET['force'] == '1';

if (!$force && file_exists($cacheFile) && (time() - filemtime($cacheFile) < $cacheTime)) {
    $cachedContent = file_get_contents($cacheFile);
    if (!empty($cachedContent) && $cachedContent !== '[]') {
        echo $cachedContent;
        exit;
    }
}

define('MAX_NEWS_AGE_SECONDS', 14 * 86400); // Máximo 14 dias

$politicalBlacklist = [
    'eleicao', 'eleicoes', 'eleitoral', 'eleitorais', 'candidato', 'candidata',
    'candidatos', 'candidatas', 'candidatura', 'campanha eleitoral', 'propaganda eleitoral',
    'pesquisa eleitoral', 'urna eletronica', 'urna', 'tse', 'tre-mg', 'comicio',
    'partido politico', 'partidario', 'partidaria', 'reeleicao', 'deputado', 'deputada',
    'deputados', 'senador', 'senadora', 'senadores', 'vereador', 'vereadores',
    'prefeito', 'prefeita', 'prefeitos', 'coligacao', 'planalto', 'congresso nacional',
    'camara dos deputados', 'senado federal', 'stf', 'cpi', 'polarizacao',
    'governador', 'governadora', 'cassacao', 'parlamentar', 'bancada', 'pleito',
    'voto nulo', 'voto branco', 'santinho'
];

$relevanceKeywords = [
    'senai', 'fiemg', 'sesi', 'iel', 'cni', 'industria', 'industrial',
    'capacitacao', 'educacao profissional', 'curso', 'tecnico', 'tecnologia',
    'inovacao', 'automacao', 'robotica', 'mecanica', 'eletromecanica',
    'eletrotecnica', 'soldagem', 'usinagem', 'manufatura', 'mercado de trabalho',
    'vagas', 'estagio', 'aprendiz', 'competitividade', 'inteligencia artificial',
    'engenharia'
];

$feeds = [
    [
        'url' => 'https://news.google.com/rss/search?q=("SENAI+Uberaba")+when:14d+-eleicao+-politica+-candidato&hl=pt-BR&gl=BR&ceid=BR:pt-419',
        'category' => 'SENAI UBERABA',
        'source' => 'SENAI Uberaba',
        'type' => 'news'
    ],
    [
        'url' => 'https://g1.globo.com/mg/triangulo-mineiro/rss2.xml',
        'category' => 'SENAI UBERABA',
        'source' => 'G1 Triângulo',
        'type' => 'news'
    ],
    [
        'url' => 'https://news.google.com/rss/search?q=("FIEMG"+OR+"FIEMG+Regional"+"Vale+do+Rio+Grande")+when:14d+-eleicao+-politica+-candidato&hl=pt-BR&gl=BR&ceid=BR:pt-419',
        'category' => 'FIEMG',
        'source' => 'FIEMG Regional',
        'type' => 'news'
    ],
    [
        'url' => 'https://news.google.com/rss/search?q=site:instagram.com+("senaiuberaba"+OR+"fiemgoficial")+when:14d+-eleicao+-politica&hl=pt-BR&gl=BR&ceid=BR:pt-419',
        'category' => 'FIEMG',
        'source' => 'Instagram Oficial',
        'type' => 'instagram'
    ],
    [
        'url' => 'https://news.google.com/rss/search?q=("SENAI+Minas+Gerais"+OR+"SENAI+MG")+capacitacao+when:14d+-eleicao+-politica&hl=pt-BR&gl=BR&ceid=BR:pt-419',
        'category' => 'SENAI MG',
        'source' => 'SENAI Minas Gerais',
        'type' => 'news'
    ],
    [
        'url' => 'https://news.google.com/rss/search?q=site:linkedin.com/company/fiemg+when:14d+-eleicao+-politica&hl=pt-BR&gl=BR&ceid=BR:pt-419',
        'category' => 'SENAI MG',
        'source' => 'LinkedIn FIEMG/SENAI',
        'type' => 'linkedin'
    ],
    [
        'url' => 'https://news.google.com/rss/search?q=("SENAI+Nacional"+OR+site:portaldaindustria.com.br+SENAI)+when:14d+-eleicao+-politica&hl=pt-BR&gl=BR&ceid=BR:pt-419',
        'category' => 'SENAI NACIONAL',
        'source' => 'Portal da Indústria',
        'type' => 'news'
    ]
];

function sanitizeAccents(string $string): string
{
    $table = [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
        'Á' => 'a', 'À' => 'a', 'Ã' => 'a', 'Â' => 'a', 'Ä' => 'a',
        'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
        'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
        'Ó' => 'o', 'Ò' => 'o', 'Õ' => 'o', 'Ô' => 'o', 'Ö' => 'o',
        'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
        'Ç' => 'c', 'Ñ' => 'n'
    ];
    return strtr($string, $table);
}

function curlSimpleGet(string $url, int $timeout = 5): string
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 4,
        CURLOPT_ENCODING => '',
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER => ['Accept-Language: pt-BR,pt;q=0.9'],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (PHP_VERSION_ID < 80000 && is_resource($ch)) {
        @call_user_func('curl_close', $ch);
    }
    unset($ch);
    return ($code >= 200 && $code < 400 && is_string($body)) ? $body : '';
}

function classifyFiemgArticleCategory(string $text): string
{
    $norm = mb_strtolower(sanitizeAccents($text), 'UTF-8');
    if (strpos($norm, 'uberaba') !== false || strpos($norm, 'vale do rio grande') !== false) {
        return 'SENAI UBERABA';
    }
    if (strpos($norm, 'senai') !== false) {
        return 'SENAI MG';
    }
    return 'FIEMG';
}

function fetchFiemgPortalNews(array $politicalBlacklist, int $now): array
{
    $collected = [];
    $seenLinks = [];

    // 1) Tenta primeiro via API REST do WordPress (mais rápida e já traz imagem em alta resolução)
    $wpJson = curlSimpleGet('https://www.fiemg.com.br/wp-json/wp/v2/posts?per_page=10&_embed', 4);
    if ($wpJson !== '') {
        $posts = json_decode($wpJson, true);
        if (is_array($posts)) {
            foreach ($posts as $p) {
                if (!is_array($p)) continue;
                $title = html_entity_decode(trim(strip_tags((string)($p['title']['rendered'] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $link = trim((string)($p['link'] ?? ''));
                if ($title === '' || $link === '' || isset($seenLinks[$link])) continue;

                $dateStr = (string)($p['date'] ?? '');
                $ts = $dateStr ? strtotime($dateStr) : $now;
                if (!$ts) $ts = $now;
                if (($now - $ts) > MAX_NEWS_AGE_SECONDS || ($ts - $now) > 86400) continue;

                $excerpt = html_entity_decode(trim(strip_tags((string)($p['excerpt']['rendered'] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $excerpt = preg_replace('/\s+/', ' ', $excerpt);
                if (mb_strlen($excerpt, 'UTF-8') < 15) {
                    $excerpt = 'Confira os detalhes desta notícia oficial publicada no portal da FIEMG.';
                } elseif (mb_strlen($excerpt, 'UTF-8') > 220) {
                    $excerpt = mb_substr($excerpt, 0, 217, 'UTF-8') . '...';
                }

                $norm = mb_strtolower(sanitizeAccents($title . ' ' . $excerpt), 'UTF-8');
                $isPol = false;
                foreach ($politicalBlacklist as $bad) {
                    if (strpos($norm, $bad) !== false) {
                        $isPol = true;
                        break;
                    }
                }
                if ($isPol) continue;

                $img = $p['_embedded']['wp:featuredmedia'][0]['source_url']
                    ?? $p['yoast_head_json']['og_image'][0]['url']
                    ?? null;
                if ($img) {
                    $img = resolveAbsoluteNewsUrl($img, $link);
                    if (!isValidNewsImageUrl($img)) $img = null;
                }

                $seenLinks[$link] = true;
                $collected[] = [
                    'type' => 'news_drop',
                    'title' => $title,
                    'summary' => $excerpt,
                    'image' => $img,
                    'video' => null,
                    'isVideo' => false,
                    'hasVideo' => false,
                    'isInstagram' => false,
                    'isLinkedIn' => false,
                    'category' => classifyFiemgArticleCategory($title . ' ' . $excerpt),
                    'pubDate' => date('d/m/Y', $ts),
                    'source' => 'Portal FIEMG',
                    'link' => $link,
                    'timestamp' => $ts,
                ];
            }
        }
    }

    if (!empty($collected)) {
        return $collected;
    }

    // 2) Fallback: lê diretamente o HTML de https://www.fiemg.com.br/noticias/
    $html = curlSimpleGet('https://www.fiemg.com.br/noticias/', 5);
    if ($html === '') return [];

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_clear_errors();

    $xpath = new DOMXPath($dom);
    $anchors = $xpath->query('//a[contains(@href, "/noticias/")]');
    if (!$anchors) return [];

    foreach ($anchors as $a) {
        if (!($a instanceof DOMElement)) continue;

        $href = trim((string)$a->getAttribute('href'));
        $href = resolveAbsoluteNewsUrl($href, 'https://www.fiemg.com.br/noticias/');
        if (!$href || isset($seenLinks[$href])) continue;

        // Mantém apenas URLs individuais de matéria (ignora /noticias/, /page/, /categoria/)
        if (!preg_match('#^https?://(?:www\.)?fiemg\.com\.br/noticias/([^/?\#]+)/?$#i', $href, $slugMatch)) {
            continue;
        }
        $slug = strtolower($slugMatch[1]);
        if (in_array($slug, ['page', 'categoria', 'tag', 'feed'], true)) continue;

        // Sobe até o card/artigo pai para capturar título, data DD/MM/AAAA e imagem
        $cardNode = $a;
        for ($step = 0; $step < 4 && $cardNode->parentNode; $step++) {
            $cardNode = $cardNode->parentNode;
            $tag = strtolower($cardNode->nodeName ?? '');
            if ($tag === 'article' || $tag === 'li') break;
            if ($cardNode instanceof DOMElement && preg_match('/card|post|news|noticia|item/i', $cardNode->getAttribute('class'))) {
                break;
            }
        }

        $cardText = preg_replace('/\s+/', ' ', trim((string)$cardNode->textContent));
        $ts = $now;
        $pubDate = date('d/m/Y');
        if (preg_match('/\b(\d{2})\/(\d{2})\/(\d{4})\b/', $cardText, $dm)) {
            $parsedTs = strtotime("{$dm[3]}-{$dm[2]}-{$dm[1]} 12:00:00");
            if ($parsedTs) {
                if (($now - $parsedTs) > MAX_NEWS_AGE_SECONDS || ($parsedTs - $now) > 86400) {
                    continue;
                }
                $ts = $parsedTs;
                $pubDate = "{$dm[1]}/{$dm[2]}/{$dm[3]}";
            }
        }

        $title = '';
        $headingNodes = $xpath->query('.//h1 | .//h2 | .//h3 | .//h4', $cardNode);
        if ($headingNodes && $headingNodes->length > 0) {
            $title = trim((string)$headingNodes->item(0)->textContent);
        }
        if ($title === '') {
            $title = trim((string)$a->textContent);
        }
        $title = preg_replace('/^\s*\d{2}\/\d{2}\/\d{4}\s*/', '', preg_replace('/\s+/', ' ', $title));
        $title = html_entity_decode(trim($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (mb_strlen($title, 'UTF-8') < 12) continue;

        $norm = mb_strtolower(sanitizeAccents($title), 'UTF-8');
        $isPol = false;
        foreach ($politicalBlacklist as $bad) {
            if (strpos($norm, $bad) !== false) {
                $isPol = true;
                break;
            }
        }
        if ($isPol) continue;

        $img = null;
        $imgNodes = $xpath->query('.//img', $cardNode);
        if ($imgNodes && $imgNodes->length > 0) {
            $imgEl = $imgNodes->item(0);
            if ($imgEl instanceof DOMElement) {
                $rawSrc = $imgEl->getAttribute('data-src')
                    ?: $imgEl->getAttribute('data-lazy-src')
                    ?: $imgEl->getAttribute('src');
                if ($rawSrc) {
                    $resolved = resolveAbsoluteNewsUrl($rawSrc, 'https://www.fiemg.com.br/');
                    if (isValidNewsImageUrl($resolved)) {
                        $img = $resolved;
                    }
                }
            }
        }

        $seenLinks[$href] = true;
        $collected[] = [
            'type' => 'news_drop',
            'title' => $title,
            'summary' => 'Acompanhe as atualizações e iniciativas oficiais da indústria mineira no portal da FIEMG.',
            'image' => $img,
            'video' => null,
            'isVideo' => false,
            'hasVideo' => false,
            'isInstagram' => false,
            'isLinkedIn' => false,
            'category' => classifyFiemgArticleCategory($title),
            'pubDate' => $pubDate,
            'source' => 'Portal FIEMG',
            'link' => $href,
            'timestamp' => $ts,
        ];

        if (count($collected) >= 10) break;
    }

    return $collected;
}

function fetchFeedsParallel(array $feeds): array
{
    $mh = curl_multi_init();
    $handles = [];
    $results = [];

    foreach ($feeds as $idx => $feedConfig) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $feedConfig['url']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_ENCODING, '');
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_multi_add_handle($mh, $ch);
        $handles[$idx] = $ch;
    }

    $running = null;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running && $status === CURLM_OK) {
            curl_multi_select($mh, 0.2);
        }
    } while ($running > 0 && $status === CURLM_OK);

    foreach ($handles as $idx => $ch) {
        $results[$idx] = curl_multi_getcontent($ch);
        curl_multi_remove_handle($mh, $ch);
        if (PHP_VERSION_ID < 80000 && is_resource($ch)) {
            @call_user_func('curl_close', $ch);
        }
        unset($ch);
    }
    $handles = [];

    curl_multi_close($mh);
    return $results;
}

$now = time();
$articles = fetchFiemgPortalNews($politicalBlacklist, $now);
$seenTitles = [];
foreach ($articles as $art) {
    $seenTitles[mb_strtolower(sanitizeAccents($art['title']), 'UTF-8')] = true;
}

$feedResponses = fetchFeedsParallel($feeds);

foreach ($feeds as $idx => $feedConfig) {
    $xmlData = $feedResponses[$idx] ?? '';
    if (!$xmlData) continue;

    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($xmlData, 'SimpleXMLElement', LIBXML_NOCDATA);
    libxml_clear_errors();
    if (!$xml || !isset($xml->channel->item)) continue;

    foreach ($xml->channel->item as $item) {
        $title = trim((string) $item->title);
        if (empty($title) || mb_strlen($title, 'UTF-8') < 10) continue;

        $pubDateRaw = (string) $item->pubDate;
        $timestamp = $now;
        $pubDate = date('d/m/Y');

        if (!empty($pubDateRaw)) {
            $parsedTs = strtotime($pubDateRaw);
            if ($parsedTs) {
                $ageInSeconds = $now - $parsedTs;
                if ($ageInSeconds > MAX_NEWS_AGE_SECONDS || $ageInSeconds < -86400) {
                    continue;
                }
                $timestamp = $parsedTs;
                $pubDate = date('d/m/Y', $parsedTs);
            }
        }

        $description = trim(strip_tags((string) $item->description));
        $normalizedText = mb_strtolower(sanitizeAccents($title . ' ' . $description), 'UTF-8');

        $isPolitical = false;
        foreach ($politicalBlacklist as $badWord) {
            if (strpos($normalizedText, $badWord) !== false) {
                $isPolitical = true;
                break;
            }
        }
        if ($isPolitical) continue;

        $isRelevant = false;
        foreach ($relevanceKeywords as $goodWord) {
            if (strpos($normalizedText, $goodWord) !== false) {
                $isRelevant = true;
                break;
            }
        }
        if (!$isRelevant && strpos($feedConfig['url'], 'g1.globo.com') !== false) continue;

        $titleClean = html_entity_decode(preg_replace('/\s*[-|]\s*[^-|]+$/', '', $title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalizedTitle = mb_strtolower(sanitizeAccents($titleClean), 'UTF-8');

        if (isset($seenTitles[$normalizedTitle])) continue;
        $seenTitles[$normalizedTitle] = true;

        $category = $feedConfig['category'];
        if (strpos($normalizedText, 'uberaba') !== false) {
            $category = 'SENAI UBERABA';
        } elseif (strpos($normalizedText, 'fiemg') !== false) {
            $category = 'FIEMG';
        } elseif (strpos($normalizedText, 'minas gerais') !== false || strpos($normalizedText, 'senai mg') !== false) {
            $category = 'SENAI MG';
        } elseif (strpos($normalizedText, 'senai') !== false || strpos($normalizedText, 'cni') !== false) {
            $category = 'SENAI NACIONAL';
        }

        $itemLink = trim((string) $item->link);
        $image = null;
        if (isset($item->enclosure) && isset($item->enclosure['url'])) {
            $image = (string) $item->enclosure['url'];
        }
        if (!$image) {
            $mediaNs = $item->children('http://search.yahoo.com/mrss/');
            if (isset($mediaNs->content[0]) && $mediaNs->content[0]->attributes() && isset($mediaNs->content[0]->attributes()->url)) {
                $image = (string) $mediaNs->content[0]->attributes()->url;
            } elseif (isset($mediaNs->thumbnail[0]) && $mediaNs->thumbnail[0]->attributes() && isset($mediaNs->thumbnail[0]->attributes()->url)) {
                $image = (string) $mediaNs->thumbnail[0]->attributes()->url;
            }
        }
        if (!$image) {
            $contentNs = $item->children('http://purl.org/rss/1.0/modules/content/');
            $encodedHtml = isset($contentNs->encoded) ? (string)$contentNs->encoded : '';
            if ($encodedHtml && preg_match('~<img[^>]+src=[\'"]([^\'"]+)[\'"]~i', $encodedHtml, $match)) {
                $image = $match[1];
            }
        }
        if (!$image && isset($item->description)) {
            if (preg_match('~<img[^>]+src=[\'"]([^\'"]+)[\'"]~i', (string) $item->description, $match)) {
                $image = $match[1];
            }
        }
        if ($image) {
            $image = resolveAbsoluteNewsUrl($image, $itemLink);
            if (!isValidNewsImageUrl($image)) {
                $image = null;
            }
        }

        $cleanSummary = html_entity_decode($description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (empty($cleanSummary) || mb_strlen($cleanSummary, 'UTF-8') < 15) {
            $cleanSummary = 'Confira as atualizações e projetos recentes da indústria mineira e nacional.';
        } elseif (mb_strlen($cleanSummary, 'UTF-8') > 220) {
            $cleanSummary = mb_substr($cleanSummary, 0, 217, 'UTF-8') . '...';
        }

        $articles[] = [
            'type' => 'news_drop',
            'title' => $titleClean,
            'summary' => $cleanSummary,
            'image' => $image,
            'video' => null,
            'isVideo' => false,
            'hasVideo' => false,
            'isInstagram' => ($feedConfig['type'] === 'instagram'),
            'isLinkedIn' => ($feedConfig['type'] === 'linkedin'),
            'category' => $category,
            'pubDate' => $pubDate,
            'source' => $feedConfig['source'],
            'link' => $itemLink,
            'timestamp' => $timestamp
        ];
    }
}

// Ordena TODAS as notícias coletadas da mais recente para a mais antiga ANTES de enviar à IA
usort($articles, static function ($a, $b) {
    return ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0);
});

// Gemini busca ativamente na web + faz curadoria/ajuste das notícias coletadas (já busca og:image)
$aiCurated = curateAndSearchNewsWithGemini($articles);
if (is_array($aiCurated) && count($aiCurated) > 0) {
    $articles = $aiCurated;
} else {
    $articles = array_slice($articles, 0, 10);
    foreach ($articles as &$art) {
        unset($art['timestamp']);
    }
    unset($art);
    $articles = enrichNewsImagesParallel($articles);
}

if (empty($articles)) {
    if (file_exists($cacheFile)) {
        $staleCache = file_get_contents($cacheFile);
        if (!empty($staleCache) && $staleCache !== '[]') {
            echo $staleCache;
            exit;
        }
    }

    $today = date('d/m/Y');
    $articles = [
        [
            'type' => 'news_drop',
            'title' => 'Cursos Técnicos e Qualificação Profissional no SENAI Uberaba',
            'summary' => 'Formações práticas em Automação Industrial, Mecatrônica e Eletrotécnica com foco nas demandas regionais.',
            'image' => null,
            'video' => null,
            'isVideo' => false,
            'hasVideo' => false,
            'isInstagram' => false,
            'isLinkedIn' => false,
            'category' => 'SENAI UBERABA',
            'pubDate' => $today,
            'source' => 'SENAI Regional',
            'link' => 'https://www.senaimg.com.br'
        ]
    ];
}

$jsonData = json_encode($articles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
file_put_contents($cacheFile, $jsonData);

echo $jsonData;