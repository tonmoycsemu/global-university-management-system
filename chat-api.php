<?php

ob_start();
ini_set('display_errors', '0');
require __DIR__ . '/admin/config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$CFG = require __DIR__ . '/includes/exam/config.php';
$AI = $CFG['ai'] ?? [];

function chat_out($data, $status = 200)
{
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function chat_rows($conn, $sql)
{
    $out = [];
    try {
        $res = mysqli_query($conn, $sql);
        while ($res && ($r = mysqli_fetch_assoc($res))) $out[] = $r;
    } catch (Throwable $e) {}
    return $out;
}
function chat_clean($s) { return trim(preg_replace('/\s+/u', ' ', strip_tags((string)$s))); }


function chat_knowledge($conn)
{
    $topics = [];
    $md = (string)@file_get_contents(__DIR__ . '/includes/chat-knowledge.md');
    $md = explode('<!-- SITE-CONTENT-BELOW', $md, 2)[0];   /* only the hand-written part; the site content below the marker is picked per question */
    $md = preg_replace('/<!--.*?-->/s', '', $md);
    foreach (preg_split('/^## /m', $md) as $i => $part) {
        if ($i === 0) continue;
        $lines = explode("\n", $part, 2);
        $topics[trim($lines[0])] = trim($lines[1] ?? '');
    }

    $t = [];
    foreach (chat_rows($conn, "SELECT * FROM scholarship_cards WHERE status = 'Active' ORDER BY section, sort_order") as $r) {
        $t[] = '- ' . chat_clean($r['title_en']) . ' (' . chat_clean($r['section']) . '): ' . chat_clean($r['amount_en']) . '. Eligibility: ' . chat_clean($r['eligibility_en']) . ' How to apply: ' . chat_clean($r['application_en']);
    }
    if ($t) $topics['Scholarships offered (live list)'] = implode("\n", $t);
    $t = array_map(function ($r) { return '- ' . chat_clean($r['item_text_en']); }, chat_rows($conn, 'SELECT item_text_en FROM scholarship_requirement_items ORDER BY sort_order'));
    if ($t) $topics['Scholarship requirements'] = implode("\n", $t);
    $t = array_map(function ($r) { return 'Q: ' . chat_clean($r['question_en']) . "\nA: " . chat_clean($r['answer_en']); }, chat_rows($conn, "SELECT question_en, answer_en FROM scholarship_faqs WHERE status = 'Active' ORDER BY sort_order"));
    if ($t) $topics['Scholarship FAQ'] = implode("\n", $t);

    $t = array_map(function ($r) { return '- ' . chat_clean($r['text_en']); }, chat_rows($conn, "SELECT text_en FROM admission_requirements WHERE status = 'Active' ORDER BY sort_order"));
    if ($t) $topics['Admission requirements'] = implode("\n", $t);
    $t = array_map(function ($r) { return '- ' . chat_clean($r['event_en']) . ': early ' . chat_clean($r['early_en']) . ', regular ' . chat_clean($r['regular_en']); }, chat_rows($conn, "SELECT * FROM admission_deadlines WHERE status = 'Active' ORDER BY sort_order"));
    if ($t) $topics['Admission deadlines'] = implode("\n", $t);
    $t = array_map(function ($r) { return '- ' . chat_clean($r['event_name']) . ': September intake ' . chat_clean($r['september_intake']) . ', January intake ' . chat_clean($r['january_intake']); }, chat_rows($conn, 'SELECT * FROM intake_deadlines ORDER BY sort_order'));
    if ($t) $topics['Intake dates and deadlines'] = implode("\n", $t);
    $t = array_map(function ($r) { return '- (' . chat_clean($r['level']) . ') ' . chat_clean($r['requirement_text']); }, chat_rows($conn, 'SELECT * FROM intake_requirements ORDER BY level, sort_order'));
    if ($t) $topics['Intake requirements'] = implode("\n", $t);

    $t = [];
    foreach (chat_rows($conn, "SELECT r.label_en, r.in_state, r.out_state, g.name_en AS grp, tb.tab_label_en AS tab FROM tuition_rows r
        LEFT JOIN tuition_groups g ON g.id = r.group_id LEFT JOIN tuition_tables tb ON tb.id = r.table_id WHERE r.row_type = 'charge' ORDER BY r.table_id, r.group_id, r.sort_order") as $r) {
        $t[] = '- ' . chat_clean($r['tab']) . ' / ' . chat_clean($r['grp']) . ' / ' . chat_clean($r['label_en']) . ': ' . number_format((float)$r['in_state'], 2) . ' (in-state), ' . number_format((float)$r['out_state'], 2) . ' (out-of-state)';
    }
    if ($t) $topics['Tuition fee table (amounts as on the Tuition page)'] = implode("\n", $t);

    $prog = ['bachelor' => [], 'master' => []];
    foreach (chat_rows($conn, "SELECT level, value_en FROM portal_options WHERE kind = 'program' AND status = 'Active' ORDER BY sort_order") as $r) $prog[$r['level']][] = chat_clean($r['value_en']);
    $intakes = array_map(function ($r) { return chat_clean($r['value_en']); }, chat_rows($conn, "SELECT value_en FROM portal_options WHERE kind = 'intake' AND status = 'Active' ORDER BY sort_order"));
    $fee = chat_rows($conn, "SELECT value FROM portal_settings WHERE setting_key = 'fee_usd'");
    $topics['Programs open for application'] = 'Bachelor: ' . implode('; ', $prog['bachelor']) . "\nMaster: " . implode('; ', $prog['master'])
        . ($intakes ? "\nOpen intakes: " . implode(', ', $intakes) : '');
    if ($fee) $topics['Application fee'] = 'The online application fee is US$ ' . chat_clean($fee[0]['value']) . '. It is paid in the [International Admission Portal](portal/index.php) at the last step of the application, in your own currency (cards, bKash, Nagad, Rocket and other wallets). Bachelor applicants can book the entrance exam after paying.';

    $t = [];
    foreach (chat_rows($conn, 'SELECT type, title, subtitle, extra FROM contact_info ORDER BY sort_order') as $r) $t[] = '- ' . ucfirst($r['type']) . ': ' . chat_clean($r['title'] . ' ' . $r['subtitle'] . ' ' . $r['extra']);
    foreach (chat_rows($conn, 'SELECT title, address, phone, email FROM campus_contacts') as $r) $t[] = '- Campus ' . chat_clean($r['title']) . ': ' . chat_clean($r['address']) . ', phone ' . chat_clean($r['phone']) . ', email ' . chat_clean($r['email']);
    $pc = chat_rows($conn, "SELECT setting_key, value FROM portal_settings WHERE setting_key IN ('contact_email','contact_phone')");
    foreach ($pc as $r) if (trim($r['value']) !== '') $t[] = '- International admission office ' . str_replace('contact_', '', $r['setting_key']) . ': ' . chat_clean($r['value']);
    if ($t) $topics['Contact details'] = implode("\n", $t);
    return $topics;
}


function chat_site_topics()
{
    $topics = [];
    $md = (string)@file_get_contents(__DIR__ . '/includes/chat-knowledge.md');
    $md = explode('<!-- SITE-CONTENT-BELOW', $md, 2)[1] ?? '';
    $md = preg_replace('/^[^\n]*-->/', '', $md, 1);  
    foreach (preg_split('/^## /m', $md) as $i => $part) {
        if ($i === 0) continue;
        $lines = explode("\n", $part, 2);
        $topics[trim($lines[0])] = trim($lines[1] ?? '');
    }
    return $topics;
}
function chat_terms($text)
{
    static $stop = null, $syn = null;
    if ($stop === null) {
        $stop = array_flip(['the', 'an', 'is', 'are', 'to', 'of', 'and', 'or', 'in', 'on', 'for', 'how', 'what', 'who', 'which', 'where', 'when', 'tell', 'about', 'me', 'my', 'do', 'does', 'can', 'you', 'please', 'with', 'it', 'be', 'at', 'by', 'any', 'have', 'has', 'there', 'this', 'that', 'ki', 'kivabe', 'kemon', 'ami', 'amar', 'jante', 'chai', 'bolo', 'kore', 'korbo', 'hobe', 'ache', 'koto', 'kon', 'kara', 'er', 'te', 'ta']);
        $syn = [
            'shikkhok' => 'faculty member designation', 'sikkhok' => 'faculty member designation', 'teacher' => 'faculty member designation', 'professor' => 'faculty member designation', 'lecturer' => 'faculty member designation', 'sir' => 'faculty member',
            'bibhag' => 'department', 'department' => 'department overview', 'subject' => 'department programs', 'course' => 'course curriculum courses credits', 'syllabus' => 'course curriculum courses credits', 'curriculum' => 'course curriculum courses credits', 'credit' => 'credits curriculum',
            'dean' => 'head faculty', 'head' => 'head faculty', 'hostel' => 'housing dining campus life', 'dining' => 'housing dining campus life', 'housing' => 'housing dining campus life', 'khela' => 'athletics sports recreation', 'sports' => 'athletics sports recreation', 'sport' => 'athletics sports recreation',
            'itihas' => 'history', 'notice' => 'notice announcements notice board', 'news' => 'notice announcements blog', 'seminar' => 'event', 'research' => 'research centers institutes', 'gobeshona' => 'research', 'alumni' => 'alumni reunion',
            'staff' => 'administrative staff', 'office' => 'administrative staff contact', 'phone' => 'phone contact', 'email' => 'email contact',
        ];
    }
    $out = [];
    foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string)$text, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) as $w) {
        if (isset($stop[$w]) || mb_strlen($w) < 2) continue;
        $out[$w] = 1;
        if (mb_strlen($w) > 4 && substr($w, -1) === 's') $out[substr($w, 0, -1)] = 1;
        if (isset($syn[$w])) foreach (explode(' ', $syn[$w]) as $s) $out[$s] = 1;
    }
    return array_keys($out);
}

function chat_pick($site, $msg, $history, $maxTopics = 10, $maxChars = 26000)
{
    $terms = chat_terms($msg);
    if (count($terms) < 3) {
        for ($i = count($history) - 1; $i >= 0; $i--) {
            if (($history[$i]['role'] ?? '') === 'user') { $terms = array_values(array_unique(array_merge($terms, chat_terms($history[$i]['text']))));  break; }
        }
    }
    if (!$terms) return [];
    $scores = [];
    foreach ($site as $title => $text) {
        $tt = mb_strtolower($title, 'UTF-8');
        $tx = mb_strtolower($text, 'UTF-8');
        $s = 0;
        foreach ($terms as $w) {
            if (mb_strlen($w) <= 3) {
                $re = '/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?![\p{L}\p{N}])/u';
                if (preg_match($re, $tt)) $s += 10;
                $s += min(3, (int)preg_match_all($re, $tx));
            } else {
                if (mb_strpos($tt, $w) !== false) $s += 8;
                $s += min(3, substr_count($tx, $w));
            }
        }
        if ($s > 0) $scores[$title] = $s;
    }
    arsort($scores);
    $out = [];
    $used = 0;
    foreach (array_keys($scores) as $title) {
        if (count($out) >= $maxTopics) break;
        $len = mb_strlen($site[$title]);
        if ($used + $len > $maxChars && $out) continue;
        $out[$title] = $site[$title];
        $used += $len;
    }
    return $out;
}

function chat_keyword_answer($topics, $q)
{
    $syn = [
        'bhorti' => 'admission apply', 'vorti' => 'admission apply', 'apply' => 'apply application admission', 'brritti' => 'scholarship', 'britti' => 'scholarship',
        'taka' => 'fee tuition payment', 'khoroch' => 'fee tuition', 'fee' => 'fee tuition payment', 'porikkha' => 'exam entrance', 'exam' => 'exam entrance',
        'test' => 'exam entrance', 'slot' => 'slot booking exam', 'schedule' => 'reschedule slot booking', 'date' => 'date deadline slot', 'login' => 'login password portal',
        'password' => 'password login forgot', 'result' => 'result certificate score', 'certificate' => 'certificate result verification', 'visa' => 'visa acceptance letter',
        'face' => 'face camera verification', 'camera' => 'camera face webcam', 'deadline' => 'deadline intake', 'contact' => 'contact email phone', 'program' => 'programs bachelor master',
        'subject' => 'programs bachelor master', 'cse' => 'cse engineering exam programs', 'llb' => 'llb law exam programs', 'scholarship' => 'scholarship scholarships',
    ];
    $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($q, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
    $stop = array_flip(['the', 'a', 'an', 'is', 'are', 'to', 'of', 'and', 'or', 'in', 'on', 'for', 'how', 'what', 'i', 'my', 'me', 'do', 'can', 'about', 'ki', 'kivabe', 'kemon', 'ami', 'amar', 'jante', 'chai', 'bolo', 'please', 'with', 'it', 'be', 'kore', 'korbo', 'hobe']);
    $terms = [];
    foreach ($words as $w) {
        if (isset($stop[$w]) || mb_strlen($w) < 2) continue;
        $terms[] = $w;
        if (isset($syn[$w])) foreach (explode(' ', $syn[$w]) as $s) $terms[] = $s;
    }
    if (!$terms) return null;
    /* pairs of neighbouring words ("application fee") count extra */
    $plain = array_values(array_filter($words, function ($w) use ($stop) { return !isset($stop[$w]) && mb_strlen($w) >= 2; }));
    $pairs = [];
    for ($i = 0; $i + 1 < count($plain); $i++) $pairs[] = $plain[$i] . ' ' . $plain[$i + 1];
    $scores = [];
    foreach ($topics as $title => $text) {
        $tt = mb_strtolower($title, 'UTF-8');
        $tx = mb_strtolower($text, 'UTF-8');
        $s = 0;
        foreach (array_unique($terms) as $w) {
            if (mb_strpos($tt, $w) !== false) $s += 8;
            $s += min(3, substr_count($tx, $w));
        }
        foreach ($pairs as $pp) if (mb_strpos($tx, $pp) !== false || mb_strpos($tt, $pp) !== false) $s += 10;
        if ($s > 0) $scores[$title] = $s;
    }
    if (!$scores) return null;
    arsort($scores);
    $best = array_slice(array_keys($scores), 0, 2);
    if (count($best) === 2 && $scores[$best[1]] < $scores[$best[0]] * 0.6) $best = [$best[0]];
    $out = [];
    foreach ($best as $t) {
        $text = $topics[$t];
        $lines = explode("\n", $text);
        if (count($lines) > 6) {
            $keep = array_values(array_filter($lines, function ($l) use ($terms) {
                $l = mb_strtolower($l, 'UTF-8');
                foreach ($terms as $w) if (mb_strlen($w) >= 3 && mb_strpos($l, $w) !== false) return true;
                return false;
            }));
            if ($keep) $text = implode("\n", array_slice($keep, 0, 8));
        }
        $out[] = '**' . $t . "**\n" . $text;
    }
    return implode("\n\n", $out);
}

/* ---------- AI providers ---------- */
function chat_http($url, $headers, $body)
{
    if (!function_exists('curl_init')) return [0, null];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string)$res, true)];
}

function chat_ai($AI, $system, $history, $msg)
{
    $provider = strtolower((string)($AI['provider'] ?? 'none'));
    $key = trim((string)($AI['api_key'] ?? ''));
    if ($key === '' || !in_array($provider, ['gemini', 'groq'], true)) return null;
    if ($provider === 'gemini') {
        $model = $AI['model'] ?: 'gemini-2.5-flash';
        $contents = [];
        foreach ($history as $h) $contents[] = ['role' => $h['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $h['text']]]];
        $contents[] = ['role' => 'user', 'parts' => [['text' => $msg]]];
        [$code, $j] = chat_http(
            'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent',
            ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
            ['system_instruction' => ['parts' => [['text' => $system]]], 'contents' => $contents, 'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 700]]
        );
        if ($code !== 200) { error_log('[chat] Gemini HTTP ' . $code . ' ' . json_encode($j['error']['message'] ?? '')); return null; }
        $parts = $j['candidates'][0]['content']['parts'] ?? [];
        return trim(implode('', array_map(function ($p) { return $p['text'] ?? ''; }, $parts))) ?: null;
    }
    $model = $AI['model'] ?: 'llama-3.1-8b-instant';
    $messages = [['role' => 'system', 'content' => $system]];
    foreach ($history as $h) $messages[] = ['role' => $h['role'] === 'assistant' ? 'assistant' : 'user', 'content' => $h['text']];
    $messages[] = ['role' => 'user', 'content' => $msg];
    [$code, $j] = chat_http('https://api.groq.com/openai/v1/chat/completions', ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
        ['model' => $model, 'messages' => $messages, 'temperature' => 0.3, 'max_tokens' => 700]);
    if ($code !== 200) { error_log('[chat] Groq HTTP ' . $code . ' ' . json_encode($j['error']['message'] ?? '')); return null; }
    return trim((string)($j['choices'][0]['message']['content'] ?? '')) ?: null;
}

/* ---------- request ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || strpos(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json') !== 0) chat_out(['message' => 'Bad request.'], 400);
$d = json_decode((string)file_get_contents('php://input', false, null, 0, 40000), true);
$msg = trim((string)($d['message'] ?? ''));
if ($msg === '' || mb_strlen($msg) > 800) chat_out(['message' => 'Please write a shorter question (up to 800 characters).'], 400);

/* simple limit per visitor address (portal_throttle table of the portal) */
$ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
$max = (int)($AI['max_per_10min'] ?? 20);
try {
    mysqli_query($conn, 'DELETE FROM portal_throttle WHERE hit_at < ' . (time() - 600));
    $st = mysqli_prepare($conn, "SELECT COUNT(*) FROM portal_throttle WHERE ip = ? AND action = 'chat'");
    mysqli_stmt_bind_param($st, 's', $ip);
    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $n);
    mysqli_stmt_fetch($st);
    mysqli_stmt_close($st);
    if ($max > 0 && $n >= $max) chat_out(['message' => 'You have sent many messages. Please wait a few minutes.'], 429);
    $now = time();
    $st = mysqli_prepare($conn, "INSERT INTO portal_throttle (ip, action, hit_at) VALUES (?, 'chat', ?)");
    mysqli_stmt_bind_param($st, 'si', $ip, $now);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
} catch (Throwable $e) {}

$history = [];
foreach (array_slice(is_array($d['history'] ?? null) ? $d['history'] : [], -8) as $h) {
    if (!is_array($h) || !isset($h['text'])) continue;
    $history[] = ['role' => ($h['role'] ?? '') === 'assistant' ? 'assistant' : 'user', 'text' => mb_substr((string)$h['text'], 0, 1200)];
}

$topics = chat_knowledge($conn);
$site = chat_site_topics();
$kb = '';
foreach ($topics as $t => $x) $kb .= "## $t\n$x\n\n";
foreach (chat_pick($site, $msg, $history) as $t => $x) $kb .= "## $t\n$x\n\n";
$system = "You are the friendly assistant on the website of Nexora University. Answer questions about the university, admission, the international passport portal, the online entrance exam, scholarships, tuition, programs, intakes and contact.\n"
    . "Rules:\n- Use ONLY the knowledge below. If the answer is not there, say you do not know and point to the Contact page (contact.php) or the admission office. Never invent fees, dates, scholarships or rules.\n"
    . "- Reply in the language of the user's last message (English, Bangla script, or Banglish = Bangla written in Latin letters).\n"
    . "- If the user writes Banglish (for example \"bhorti hote koto taka lagbe?\" or \"scholarship ache ki?\"), you MUST answer in Banglish, never in English. Keep names, amounts and page names as they are. If the user writes in Bangla script, answer in Bangla script.\n"
    . "- Be short and clear: 2-6 sentences or a short list. Include the most useful page link as a markdown link with the relative URL from the knowledge, e.g. [Scholarships](scholarship.php).\n"
    . "- Never ask for or repeat passwords, codes or card numbers. You cannot see any student's personal data or application status; tell them to log in to the portal for that.\n\n"
    . "KNOWLEDGE:\n" . $kb;

$answer = chat_ai($AI, $system, $history, $msg);
$mode = 'ai';
if ($answer === null) {
    $mode = 'search';
    $answer = chat_keyword_answer(array_merge($topics, $site), $msg)
        ?? "Sorry, I could not find that. Try asking about admission, the entrance exam, scholarships, tuition fees, programs or the student portal, or use the [Contact page](contact.php).";
}
chat_out(['answer' => $answer, 'mode' => $mode]);