<?php


ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();                                  
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

/* ---------------- Settings ---------------- */

const SEARCH_MIN_CHARS  = 2;
const SEARCH_MAX_RESULT = 30;
const INDEX_TTL         = 600;                
const FETCH_TIMEOUT     = 5;                  

// Pages that must never appear in search 
$excludeFiles = [
    'search-api.php', 'search-results.php', 'set-language.php',
    'logout.php', 'login.php', 'register.php', 'forgot-password.php',
    'result-api.php', 'scholarship-portal.php',
    'blog-details.php', 'event-details.php', 'notice-details.php', 'faculty-details.php', // need ?id=
];
// Any file whose name starts with these is private as well
$excludePrefixes = ['student-', 'result-', 'admin', 'mail', 'auth-'];

/* ---------------- Input ---------------- */

function respond($data) {
    if (ob_get_length()) ob_clean();
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$q = preg_replace('/\s+/u', ' ', $q);
if (mb_strlen($q, 'UTF-8') > 100) $q = mb_substr($q, 0, 100, 'UTF-8');
if (mb_strlen($q, 'UTF-8') < SEARCH_MIN_CHARS) respond([]);

$terms = array_values(array_unique(array_filter(
    explode(' ', mb_strtolower($q, 'UTF-8')),
    function ($t) { return $t !== ''; }
)));

/* ---------------- Language ---------------- */

if (session_status() === PHP_SESSION_NONE) {
    @session_start(['read_and_close' => true]);   // read only, releases the session lock
}
$lang = strtolower(substr((string)($_SESSION['lang'] ?? 'en'), 0, 2));
if (!preg_match('/^[a-z]{2}$/', $lang)) $lang = 'en';

/* ---------------- Text helpers ---------------- */

function normalize_space($s) {
    return trim(preg_replace('/\s+/u', ' ', $s));
}

/** Remove PHP code from a raw .php file (including an unclosed final <?php block). */
function strip_php($src) {
    $src = preg_replace('/<\?(?:php|=)?.*?(?:\?>|\z)/is', ' ', $src);
    return $src;
}

/** HTML -> [title, plain text of the main content]. */
function extract_page($html) {
    if (!is_string($html) || trim($html) === '') return ['', ''];

    if (!preg_match('//u', $html)) {
        $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8, ISO-8859-1');
    }

    $title = '';
    if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
        $title = normalize_space(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    $html = preg_replace('/<!--.*?-->/s', ' ', $html);
    $html = str_replace('<', ' <', $html);          // keep words from different tags apart

    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $xp = new DOMXPath($dom);

    // Elements that are not page content
    $drop = [
        '//script', '//style', '//noscript', '//template', '//svg', '//head',
        '//header', '//footer', '//nav', '//select', '//option', '//button',
        '//input', '//textarea', '//iframe',
        '//*[contains(concat(" ", normalize-space(@class), " "), " search-input-area ")]',
        '//*[contains(@class, "offcanvas")]',
        '//*[contains(@class, "mobile-menu")]',
        '//*[contains(@class, "progress-wrap")]',
        '//*[contains(@class, "breadcrumb")]',
        '//*[@id="anywhere-home"]',
    ];
    foreach ($drop as $query) {
        $nodes = $xp->query($query);
        if (!$nodes) continue;
        for ($i = $nodes->length - 1; $i >= 0; $i--) {
            $n = $nodes->item($i);
            if ($n && $n->parentNode) $n->parentNode->removeChild($n);
        }
    }

    $body = $dom->getElementsByTagName('body')->item(0);
    $text = $body ? $body->textContent : $dom->textContent;
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return [$title, normalize_space($text)];
}

/** Load a page as a visitor sees it. Returns HTML or null. */
function fetch_rendered($fileName) {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') return null;

    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $url    = ($https ? 'https' : 'http') . '://' . $host . $dir . '/' . rawurlencode($fileName);

    $cookie = isset($_SERVER['HTTP_COOKIE']) ? $_SERVER['HTTP_COOKIE'] : '';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,          // a redirect means login / not public
            CURLOPT_TIMEOUT        => FETCH_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_COOKIE         => $cookie,
            CURLOPT_HTTPHEADER     => ['X-Nexora-Indexer: 1'],
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($body !== false && $code === 200) ? $body : null;
    }

    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'timeout'         => FETCH_TIMEOUT,
                'follow_location' => 0,
                'ignore_errors'   => true,
                'header'          => "Cookie: $cookie\r\nX-Nexora-Indexer: 1\r\n",
            ],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $code = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int)$m[1];
        }
        return ($body !== false && $code === 200) ? $body : null;
    }

    return null;
}

/* ---------------- Index ---------------- */

function is_excluded($fileName, $excludeFiles, $excludePrefixes) {
    if (in_array($fileName, $excludeFiles, true)) return true;
    foreach ($excludePrefixes as $p) {
        if (strpos($fileName, $p) === 0) return true;
    }
    return false;
}

function build_index($excludeFiles, $excludePrefixes) {
    $index = [];
    foreach (glob(__DIR__ . '/*.php') as $filePath) {
        $fileName = basename($filePath);
        if (is_excluded($fileName, $excludeFiles, $excludePrefixes)) continue;

        $title = '';
        $text  = '';

        $rendered = fetch_rendered($fileName);
        if ($rendered !== null) {
            list($title, $text) = extract_page($rendered);
        }
        if ($text === '') {                                   // fallback: read the source
            $raw = @file_get_contents($filePath);
            if ($raw === false) continue;
            list($title, $text) = extract_page(strip_php($raw));
        }
        if ($text === '') continue;

        if ($title === '') $title = ucwords(str_replace(['-', '_'], ' ', basename($fileName, '.php')));

        $index[] = ['title' => $title, 'url' => $fileName, 'text' => $text];
    }
    return $index;
}

function load_index($lang, $excludeFiles, $excludePrefixes) {
    $cacheFile = sys_get_temp_dir() . '/nexora_search_index_' . $lang . '_' . md5(__DIR__) . '.json';

    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < INDEX_TTL) {
        $newest = 0;
        foreach (glob(__DIR__ . '/*.php') as $f) $newest = max($newest, (int)filemtime($f));
        if (filemtime($cacheFile) >= $newest) {               // no page changed since
            $data = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($data)) return $data;
        }
    }

    $index = build_index($excludeFiles, $excludePrefixes);
    @file_put_contents($cacheFile, json_encode($index, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $index;
}

/* ---------------- Search ---------------- */

function make_snippet($text, array $terms, $length = 180) {
    $lower = mb_strtolower($text, 'UTF-8');
    $pos = false;
    foreach ($terms as $t) {
        $p = mb_strpos($lower, $t, 0, 'UTF-8');
        if ($p !== false && ($pos === false || $p < $pos)) $pos = $p;
    }
    if ($pos === false) return mb_substr($text, 0, $length, 'UTF-8') . '...';

    $start   = max(0, $pos - 60);
    $snippet = mb_substr($text, $start, $length, 'UTF-8');
    if ($start > 0) $snippet = '...' . $snippet;
    if (($start + $length) < mb_strlen($text, 'UTF-8')) $snippet .= '...';
    return $snippet;
}

$index   = load_index($lang, $excludeFiles, $excludePrefixes);
$qLower  = mb_strtolower($q, 'UTF-8');
$results = [];

foreach ($index as $page) {
    $titleLower = mb_strtolower($page['title'], 'UTF-8');
    $textLower  = mb_strtolower($page['text'], 'UTF-8');
    $hay        = $titleLower . ' ' . $textLower;

    $all = true;
    foreach ($terms as $t) {
        if (mb_strpos($hay, $t, 0, 'UTF-8') === false) { $all = false; break; }
    }
    if (!$all) continue;

    // Relevance score
    $score = 0;
    if ($titleLower === $qLower)                                   $score += 200;
    if (mb_strpos($titleLower, $qLower, 0, 'UTF-8') === 0)         $score += 100;
    elseif (mb_strpos($titleLower, $qLower, 0, 'UTF-8') !== false) $score += 60;
    if (mb_strpos($textLower, $qLower, 0, 'UTF-8') !== false)      $score += 20;
    foreach ($terms as $t) {
        if (mb_strpos($titleLower, $t, 0, 'UTF-8') !== false)      $score += 15;
        $score += min(10, mb_substr_count($textLower, $t, 'UTF-8'));
    }

    $results[] = [
        'title'   => $page['title'],
        'url'     => $page['url'],
        'snippet' => make_snippet($page['text'], $terms),
        '_score'  => $score,
    ];
}

usort($results, function ($a, $b) {
    return ($b['_score'] <=> $a['_score']) ?: strcmp($a['title'], $b['title']);
});

$results = array_slice($results, 0, SEARCH_MAX_RESULT);
foreach ($results as &$r) unset($r['_score']);
unset($r);

respond($results);