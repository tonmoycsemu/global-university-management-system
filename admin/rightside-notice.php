<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

mysqli_set_charset($conn, "utf8mb4");

/* Right Side Notice admin  ->  notice-details.php (notice board on the right) */

$RN_PAGE = 'rightside-notice.php';
$RN_CATEGORIES = ['Latest', 'Exam', 'Admission'];
$RN_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/* Notice board texts: admin label and the English default (the translations are in notice_details.sql). */
$RN_LABELS = [
    'sidebar_title' => ['label' => 'Notice board title', 'en' => 'Notice'],
    'tab_latest' => ['label' => 'Tab: Latest', 'en' => 'Latest'],
    'tab_exam' => ['label' => 'Tab: Exam', 'en' => 'Exam'],
    'tab_admission' => ['label' => 'Tab: Admission', 'en' => 'Admission'],
    'empty_latest' => ['label' => 'Empty Latest tab', 'en' => 'No latest notice available.'],
    'empty_exam' => ['label' => 'Empty Exam tab', 'en' => 'No exam notice available.'],
    'empty_admission' => ['label' => 'Empty Admission tab', 'en' => 'No admission notice available.'],
    'months' => ['label' => 'Month names on the date stamps (12, separated by commas)', 'en' => 'Jan, Feb, Mar, Apr, May, Jun, Jul, Aug, Sep, Oct, Nov, Dec'],
    'digits' => ['label' => 'Digits 0 to 9 (used for dates and numbers)', 'en' => '0123456789'],
];

/* ---------- Helpers ---------- */
function rn_langs()
{
    return ['en' => 'English', 'bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];
}

function rn_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function rn_attr_json($data)
{
    return rn_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function rn_lower($v)
{
    return function_exists('mb_strtolower') ? mb_strtolower((string)$v, 'UTF-8') : strtolower((string)$v);
}

function rn_cut($v, $max)
{
    return function_exists('mb_substr') ? mb_substr((string)$v, 0, $max, 'UTF-8') : substr((string)$v, 0, $max);
}

function rn_flash($type, $text)
{
    $_SESSION['rn_flash'] = ['type' => $type, 'text' => $text];
}

function rn_back($anchor = '')
{
    global $RN_PAGE;
    header('Location: ' . $RN_PAGE . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function rn_fail($text, $anchor = '')
{
    rn_flash('danger', $text);
    rn_back($anchor);
}

function rn_csrf()
{
    if (empty($_SESSION['rn_csrf'])) $_SESSION['rn_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['rn_csrf'];
}

function rn_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . rn_e(rn_csrf()) . '">';
}

/* One value per language from the form: name_en, name_bn ... (spaces and line breaks become one space). */
function rn_post_langs($name, $max)
{
    $out = [];
    foreach (array_keys(rn_langs()) as $l) {
        $v = preg_replace('/\s+/u', ' ', trim((string)($_POST[$name . '_' . $l] ?? '')));
        $out[$l] = rn_cut($v, $max);
    }
    return $out;
}

/* Like rn_post_langs, but keeps line breaks (a blank line starts a new paragraph). */
function rn_post_text($name, $max)
{
    $out = [];
    foreach (array_keys(rn_langs()) as $l) {
        $v = str_replace(["\r\n", "\r"], "\n", (string)($_POST[$name . '_' . $l] ?? ''));
        $out[$l] = rn_cut(trim(preg_replace("/\n{3,}/", "\n\n", $v)), $max);
    }
    return $out;
}

/* Text in a language; the column without a suffix is English. */
function rn_t(array $row, $base, $lang)
{
    if ($lang !== 'en') {
        $v = trim((string)($row[$base . '_' . $lang] ?? ''));
        if ($v !== '') return $v;
    }
    return trim((string)($row[$base] ?? ''));
}

/* The 5 values of a notice field for the edit form: title -> title_en ... */
function rn_row_langs(array $row, $base)
{
    $out = [];
    foreach (array_keys(rn_langs()) as $l) $out[$base . '_' . $l] = (string)($row[$l === 'en' ? $base : $base . '_' . $l] ?? '');
    return $out;
}

/* EN BN FR ES RU pips: filled = translated, outline = missing (the website shows English). */
function rn_pips(array $row, array $bases)
{
    $html = '<span class="nb-pips" title="Translations">';
    foreach (rn_langs() as $l => $name) {
        $done = true;
        foreach ($bases as $b) {
            $en = trim((string)($row[$b] ?? ''));
            if ($l === 'en') { if ($en === '' && $b === $bases[0]) $done = false; continue; }
            if ($en !== '' && trim((string)($row[$b . '_' . $l] ?? '')) === '') $done = false;
        }
        $html .= '<span class="nb-pip' . ($done ? ' ok' : '') . '" title="' . rn_e($name) . ($done ? '' : ': missing, English is shown') . '">' . strtoupper($l) . '</span>';
    }
    return $html . '</span>';
}

/* Language switch. Dots show (with JS) whether each language is complete. */
function rn_lang_switch()
{
    $html = '<div class="nb-lang" role="tablist" aria-label="Language">';
    foreach (rn_langs() as $code => $name) {
        $html .= '<button type="button" role="tab" class="nb-seg' . ($code === 'en' ? ' active' : '') . '" data-lang="' . $code . '">'
            . '<i class="dot"></i>' . rn_e($name) . ($code === 'en' ? ' <span class="req">*</span>' : '') . '</button>';
    }
    return $html . '</div>';
}

/* One input (or textarea) per language; only the active language is visible. */
function rn_lang_input($name, array $values, $maxlength, $placeholder = '', $required = true, $textarea = false)
{
    $html = '';
    foreach (rn_langs() as $code => $label) {
        $ph = $code === 'en' ? $placeholder : 'Empty = English is shown';
        $common = ' data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . rn_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '"'
            . ' placeholder="' . rn_e($ph) . '"' . ($code === 'en' && $required ? ' required' : '')
            . ' aria-label="' . rn_e($label) . '"';
        $value = $values[$name . '_' . $code] ?? ($values[$code] ?? '');
        $html .= $textarea
            ? '<textarea class="nb-textarea' . ($textarea === 'short' ? ' short' : '') . '"' . $common . '>' . rn_e($value) . '</textarea>'
            : '<input type="text" class="nb-input"' . $common . ' value="' . rn_e($value) . '">';
    }
    return $html;
}

/* Digits and month names come from the board texts ("digits", "months") of each language. */
function rn_num($value, $lang)
{
    $digits = rn_label('digits', $lang);
    if (!function_exists('mb_strlen') || mb_strlen($digits, 'UTF-8') !== 10) return (string)$value;
    $map = [];
    for ($d = 0; $d <= 9; $d++) $map[(string)$d] = mb_substr($digits, $d, 1, 'UTF-8');
    return strtr((string)$value, $map);
}

function rn_month($code, $lang)
{
    global $RN_MONTHS;
    $names = array_map('trim', explode(',', rn_label('months', $lang)));
    $i = array_search(ucfirst(strtolower(trim((string)$code))), $RN_MONTHS, true);
    if ($i === false || count($names) !== 12 || $names[$i] === '') return (string)$code;
    return $names[$i];
}

function rn_exec($conn, $sql, $types = '', array $params = [])
{
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return false;
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

function rn_rows($conn, $sql, $types = '', array $params = [])
{
    $rows = [];
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return [];
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
        mysqli_stmt_close($stmt);
    } catch (Throwable $e) {
        return [];
    }
    return $rows;
}

/* Save one label row (5 languages). */
function rn_label_save($conn, $key, array $text)
{
    return rn_exec($conn, "INSERT INTO notice_details_labels (label_key, text_en, text_bn, text_fr, text_es, text_ru) VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE text_en = VALUES(text_en), text_bn = VALUES(text_bn), text_fr = VALUES(text_fr), text_es = VALUES(text_es), text_ru = VALUES(text_ru)",
        'ssssss', [$key, $text['en'], $text['bn'], $text['fr'], $text['es'], $text['ru']]);
}

/* ---------- Tables present (and notice_details.sql imported)? ---------- */
$rnDbError = '';
try {
    $rnCheck = mysqli_query($conn, "SHOW COLUMNS FROM right_notices LIKE 'details_ru'");
    if (!$rnCheck || !mysqli_num_rows($rnCheck)) throw new Exception('missing');
    if (!mysqli_query($conn, "SELECT 1 FROM notice_details_labels LIMIT 1")) throw new Exception('missing');
} catch (Throwable $e) {
    $rnDbError = 'The new notice columns were not found. Import notice_details.sql in phpMyAdmin first.';
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($rnDbError !== '') rn_fail($rnDbError);
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(rn_csrf(), $_POST['csrf'])) rn_fail('Your session expired. Please try again.');
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        /* ----- add / edit one notice ----- */
        case 'notice_save':
            $category = (string)($_POST['category'] ?? '');
            $day = (int)($_POST['day'] ?? 0);
            $month = (string)($_POST['month'] ?? '');
            $title = rn_post_langs('title', 1000);
            $details = rn_post_text('details', 10000);
            if (!in_array($category, $RN_CATEGORIES, true)) rn_fail('Choose a category for the notice.', 'rn-list');
            if ($day < 1 || $day > 31) rn_fail('Day must be a number from 1 to 31.', 'rn-list');
            if (!in_array($month, $RN_MONTHS, true)) rn_fail('Choose a month for the notice.', 'rn-list');
            if ($title['en'] === '') rn_fail('Write the English title. It is shown when a translation is empty.', 'rn-list');
            if ($details['en'] === '') {
                foreach (['bn', 'fr', 'es', 'ru'] as $l) {
                    if ($details[$l] !== '') rn_fail('Write the English details first. A translation needs its English text.', 'rn-list');
                }
            }

            $values = [$category, (string)$day, $month, $title['en'], $title['bn'], $title['fr'], $title['es'], $title['ru'],
                       $details['en'], $details['bn'], $details['fr'], $details['es'], $details['ru']];
            $cols = 'category = ?, day = ?, month = ?, title = ?, title_bn = ?, title_fr = ?, title_es = ?, title_ru = ?, details = ?, details_bn = ?, details_fr = ?, details_es = ?, details_ru = ?';
            if ($id > 0) {
                if (!rn_rows($conn, "SELECT id FROM right_notices WHERE id = ?", 'i', [$id])) rn_fail('This notice was deleted in the meantime.', 'rn-list');
                $ok = rn_exec($conn, "UPDATE right_notices SET $cols WHERE id = ?", str_repeat('s', 13) . 'i', array_merge($values, [$id]));
            } else {
                $ok = rn_exec($conn, "INSERT INTO right_notices SET $cols", str_repeat('s', 13), $values);
            }
            rn_flash($ok ? 'success' : 'danger', $ok ? ($id > 0 ? 'Notice saved.' : 'Notice added to the board.') : 'The notice could not be saved. Try again.');
            rn_back('rn-list');

        case 'notice_delete':
            $ok = $id > 0 && rn_exec($conn, "DELETE FROM right_notices WHERE id = ?", 'i', [$id]);
            rn_flash($ok ? 'success' : 'danger', $ok ? 'Notice deleted.' : 'The notice could not be deleted. Try again.');
            rn_back('rn-list');

        /* ----- notice board texts ----- */
        case 'labels_save':
            $all = [];
            foreach ($RN_LABELS as $key => $info) {
                $text = rn_post_langs('label_' . $key, 500);
                if ($text['en'] === '') rn_fail('Write the English text for "' . $info['label'] . '".', 'rn-texts');
                foreach ($text as $l => $v) {
                    if ($v === '') continue;
                    if ($key === 'months' && count(array_filter(array_map('trim', explode(',', $v)), 'strlen')) !== 12) {
                        rn_fail('Month names (' . rn_langs()[$l] . '): write all 12 names, separated by commas.', 'rn-texts');
                    }
                    if ($key === 'digits' && (!function_exists('mb_strlen') || mb_strlen(str_replace(' ', '', $v), 'UTF-8') !== 10)) {
                        rn_fail('Digits (' . rn_langs()[$l] . '): write the 10 digits 0 to 9 without spaces.', 'rn-texts');
                    }
                }
                if ($key === 'digits') $text = array_map(function ($v) { return str_replace(' ', '', $v); }, $text);
                $all[$key] = $text;
            }
            $ok = true;
            foreach ($all as $key => $text) $ok = rn_label_save($conn, $key, $text) && $ok;
            rn_flash($ok ? 'success' : 'danger', $ok ? 'Board texts saved.' : 'The texts could not be saved. Try again.');
            rn_back('rn-texts');

        default:
            rn_fail('Unknown action.');
    }
}

/* ---------- Load ---------- */
$rnFlash = $_SESSION['rn_flash'] ?? null;
unset($_SESSION['rn_flash']);
$RN_LANG_LIST = rn_langs();

$rnNotices = [];
$rnLabels = [];
if ($rnDbError === '') {
    $rnNotices = rn_rows($conn, "SELECT * FROM right_notices ORDER BY id DESC");
    foreach (rn_rows($conn, "SELECT * FROM notice_details_labels") as $r) $rnLabels[$r['label_key']] = $r;
    foreach ($RN_LABELS as $key => $info) {
        if (!isset($rnLabels[$key])) {
            /* A text that is missing from the table gets its English default; translate it below. */
            $empty = ['en' => $info['en'], 'bn' => '', 'fr' => '', 'es' => '', 'ru' => ''];
            rn_label_save($conn, $key, $empty);
            $rnLabels[$key] = ['label_key' => $key, 'text_en' => $info['en'], 'text_bn' => '', 'text_fr' => '', 'text_es' => '', 'text_ru' => ''];
        }
    }
}
$rnBoard = ['Latest' => [], 'Exam' => [], 'Admission' => []];
foreach ($rnNotices as $n) if (isset($rnBoard[$n['category']])) $rnBoard[$n['category']][] = $n;
$rnCount = ['Latest' => count($rnBoard['Latest']), 'Exam' => count($rnBoard['Exam']), 'Admission' => count($rnBoard['Admission'])];
$rnTabKey = ['Latest' => 'tab_latest', 'Exam' => 'tab_exam', 'Admission' => 'tab_admission'];
$rnEmptyKey = ['Latest' => 'empty_latest', 'Exam' => 'empty_exam', 'Admission' => 'empty_admission'];

/* Text of a label in one language (English when empty). */
function rn_label($key, $lang)
{
    global $rnLabels, $RN_LABELS;
    $row = $rnLabels[$key] ?? [];
    $v = trim((string)($row['text_' . $lang] ?? ''));
    if ($v === '') $v = trim((string)($row['text_en'] ?? ''));
    return $v !== '' ? $v : ($RN_LABELS[$key]['en'] ?? $key);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Right Side Notices</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">

  <style>
  .nb {
    --ink: #1c2230;
    --slate: #5d6677;
    --rule: #dde2ea;
    --board: #eef1f5;
    --paper: #fff;
    --maroon: #890c25;
    --maroon-ink: #6c0a1d;
    --latest: #2459b8;
    --exam: #a15c07;
    --admission: #1f7a4d;
    --ok: #1f7a4d;
    --warn: #b45309;
    --serif: Georgia, "Times New Roman", Times, serif;
    max-width: 1240px;
    margin: 0 auto;
    color: var(--ink);
    font-size: 14.5px;
  }

  .nb *,
  .nb *::before,
  .nb *::after {
    box-sizing: border-box;
  }

  .nb :focus-visible {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
  }

  /* page header */
  .nb-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    flex-wrap: wrap;
    padding: 6px 2px 22px;
    border-bottom: 1px solid var(--rule);
    margin-bottom: 22px;
  }

  .nb-head h1 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 34px;
    line-height: 1.15;
    margin: 0 0 8px;
    letter-spacing: -.01em;
  }

  .nb-head p {
    margin: 0;
    color: var(--slate);
    max-width: 62ch;
    line-height: 1.55;
  }

  .nb-head-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
  }

  /* buttons */
  .nb-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 42px;
    padding: 0 18px;
    border-radius: 8px;
    border: 1px solid transparent;
    font-weight: 700;
    font-size: 14px;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
    transition: background-color .15s ease, border-color .15s ease;
  }

  .nb-btn.primary {
    background: var(--maroon);
    color: #fff;
  }

  .nb-btn.primary:hover {
    background: var(--maroon-ink);
    color: #fff;
  }

  .nb-btn.ghost {
    background: var(--paper);
    color: var(--ink);
    border-color: var(--rule);
  }

  .nb-btn.ghost:hover {
    border-color: #b9c1cd;
    color: var(--ink);
  }

  .nb-btn.quiet {
    background: transparent;
    color: var(--slate);
    padding: 0 10px;
  }

  .nb-btn.quiet:hover {
    color: var(--ink);
  }

  .nb-btn.danger {
    background: #b42318;
    color: #fff;
  }

  .nb-btn.danger:hover {
    background: #912018;
  }

  .nb-icon {
    width: 36px;
    height: 36px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    border: 1px solid var(--rule);
    background: var(--paper);
    color: var(--slate);
    cursor: pointer;
    text-decoration: none;
  }

  .nb-icon:hover {
    color: var(--ink);
    border-color: #b9c1cd;
  }

  .nb-icon.del:hover {
    color: #b42318;
    border-color: #f1b6b0;
  }

  /* messages */
  .nb-flash {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    border-radius: 8px;
    padding: 12px 14px;
    margin: 0 0 20px;
    font-weight: 600;
    border: 1px solid;
  }

  .nb-flash.ok {
    background: #f0f8f3;
    border-color: #b7dfc6;
    color: #17573a;
  }

  .nb-flash.err {
    background: #fdf3f2;
    border-color: #f3c3bd;
    color: #912018;
  }

  .nb-flash button {
    margin-left: auto;
    border: 0;
    background: transparent;
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    color: inherit;
  }

  /* panels */
  .nb-panel {
    background: var(--paper);
    border: 1px solid var(--rule);
    border-radius: 12px;
    padding: 22px 24px;
    margin: 0 0 22px;
  }

  .nb-panel[id] {
    scroll-margin-top: 90px;
  }

  .nb-panel-h {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 14px;
    flex-wrap: wrap;
    margin: 0 0 16px;
  }

  .nb-panel-h h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 22px;
    margin: 0 0 4px;
  }

  .nb-panel-h p {
    margin: 0;
    color: var(--slate);
    font-size: 13.5px;
    line-height: 1.5;
  }

  /* folder tabs + list (right side) */
  .nb-folder {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 14px;
    flex-wrap: wrap;
  }

  .nb-tabs {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
  }

  .nb-tab {
    position: relative;
    bottom: -1px;
    border: 1px solid var(--rule);
    border-bottom: 0;
    background: var(--board);
    color: var(--slate);
    border-radius: 10px 10px 0 0;
    padding: 10px 16px 11px;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
  }

  .nb-tab span {
    font-size: 12px;
    font-weight: 700;
    color: var(--slate);
    background: #fff;
    border: 1px solid var(--rule);
    border-radius: 999px;
    padding: 0 7px;
    line-height: 18px;
  }

  .nb-tab::before {
    content: "";
    width: 8px;
    height: 8px;
    border-radius: 2px;
    background: #9aa3b2;
  }

  .nb-tab[data-cat="Latest"]::before {
    background: var(--latest);
  }

  .nb-tab[data-cat="Exam"]::before {
    background: var(--exam);
  }

  .nb-tab[data-cat="Admission"]::before {
    background: var(--admission);
  }

  .nb-tab.active {
    background: var(--paper);
    color: var(--ink);
    z-index: 1;
  }

  .nb-search {
    height: 40px;
    width: min(340px, 100%);
    border: 1px solid var(--rule);
    border-radius: 8px;
    padding: 0 12px;
    margin-bottom: 8px;
    background: #fff;
    color: var(--ink);
  }

  .nb-search:focus {
    outline: none;
    border-color: #9aa3b2;
  }

  .nb-board {
    border-radius: 0 12px 12px 12px;
  }

  .nb-list {
    list-style: none;
    margin: 0;
    padding: 0;
  }

  .nb-row {
    display: grid;
    grid-template-columns: 64px minmax(0, 1fr) auto;
    gap: 18px;
    align-items: center;
    padding: 14px 0;
    border-top: 1px solid var(--rule);
  }

  .nb-row:first-child {
    border-top: 0;
    padding-top: 2px;
  }

  .nb-row-title {
    font-family: var(--serif);
    font-size: 17.5px;
    line-height: 1.35;
    color: var(--ink);
    background: none;
    border: 0;
    padding: 0;
    text-align: left;
    cursor: pointer;
  }

  .nb-row-title:hover {
    color: var(--maroon);
  }

  .nb-row-meta {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 7px;
    color: var(--slate);
    font-size: 12.5px;
  }

  .nb-row-actions {
    display: flex;
    gap: 6px;
  }

  .nb-empty {
    padding: 34px 10px;
    text-align: center;
    color: var(--slate);
  }

  .nb-empty b {
    display: block;
    color: var(--ink);
    font-size: 16px;
    margin-bottom: 6px;
  }

  /* tear-off calendar stamp */
  .nb-stamp {
    width: 58px;
    border-radius: 6px;
    overflow: hidden;
    border: 1px solid #e4c3ca;
    background: #fff;
    text-align: center;
    flex: none;
  }

  .nb-stamp .m {
    display: block;
    background: var(--maroon);
    color: #fff;
    font-size: 11.5px;
    font-weight: 700;
    line-height: 20px;
  }

  .nb-stamp .d {
    display: block;
    font-family: var(--serif);
    font-size: 25px;
    line-height: 36px;
    color: var(--ink);
    font-variant-numeric: tabular-nums;
  }

  /* category tag */
  .nb-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: 700;
    font-size: 12px;
    color: var(--slate);
  }

  .nb-tag::before {
    content: "";
    width: 8px;
    height: 8px;
    border-radius: 2px;
    background: currentColor;
  }

  .nb-tag.Latest {
    color: var(--latest);
  }

  .nb-tag.Exam {
    color: var(--exam);
  }

  .nb-tag.Admission {
    color: var(--admission);
  }

  /* translation pips: filled = translated, outline = English is shown */
  .nb-pips {
    display: inline-flex;
    gap: 3px;
  }

  .nb-pip {
    font-size: 10.5px;
    font-weight: 700;
    line-height: 16px;
    padding: 0 5px;
    border-radius: 4px;
    border: 1px solid var(--rule);
    color: #98a1b0;
    background: #fff;
  }

  .nb-pip.ok {
    background: #e8f4ed;
    border-color: #bfe0cc;
    color: var(--ok);
  }

  .nb-path {
    font-family: inherit;
    color: #8a93a3;
  }

  /* language switch (segments with a dot: green = complete, amber = something missing) */
  .nb-lang {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 2px;
    padding: 3px;
    background: var(--board);
    border-radius: 10px;
  }

  .nb-seg {
    border: 0;
    background: transparent;
    border-radius: 8px;
    padding: 7px 13px;
    font-weight: 700;
    color: var(--slate);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    font-size: 13.5px;
  }

  .nb-seg:hover {
    color: var(--ink);
  }

  .nb-seg.active {
    background: #fff;
    color: var(--ink);
    box-shadow: 0 1px 2px rgba(28, 34, 48, .12);
  }

  .nb-seg i.dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: transparent;
    border: 1.5px solid #b6bdc9;
    display: inline-block;
  }

  .nb-seg i.dot.ok {
    background: var(--ok);
    border-color: var(--ok);
  }

  .nb-seg i.dot.miss {
    background: transparent;
    border-color: var(--warn);
  }

  .nb-seg .req {
    color: #b42318;
  }

  .nb-lang-scope [data-lang-pane][hidden] {
    display: none !important;
  }

  .nb-lang-note {
    color: var(--slate);
    font-size: 12.5px;
    margin: 8px 0 0;
  }

  /* form fields */
  .nb label {
    display: block;
    font-weight: 700;
    font-size: 13px;
    margin: 0 0 6px;
    color: var(--ink);
  }

  .nb label .req {
    color: #b42318;
  }

  .nb label small {
    font-weight: 500;
    color: var(--slate);
  }

  .nb-input,
  .nb-select,
  .nb-textarea {
    width: 100%;
    border: 1px solid #cdd3dc;
    border-radius: 8px;
    background: #fff;
    color: var(--ink);
    font-size: 14.5px;
  }

  .nb-input,
  .nb-select {
    height: 42px;
    padding: 0 12px;
  }

  .nb-textarea {
    min-height: 120px;
    padding: 10px 12px;
    line-height: 1.6;
    resize: vertical;
  }

  .nb-textarea.short {
    min-height: 76px;
  }

  .nb-input:focus,
  .nb-select:focus,
  .nb-textarea:focus {
    outline: none;
    border-color: var(--maroon);
    box-shadow: 0 0 0 3px rgba(137, 12, 37, .10);
  }

  .nb-field {
    margin: 0 0 16px;
  }

  .nb-field:last-child {
    margin-bottom: 0;
  }

  .nb-help {
    color: var(--slate);
    font-size: 12.5px;
    margin-top: 6px;
    line-height: 1.5;
  }

  .nb-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px 18px;
  }

  .nb-grid-date {
    display: grid;
    grid-template-columns: 110px 1fr;
    gap: 12px;
  }

  @media (max-width: 760px) {
    .nb-grid-2 {
      grid-template-columns: 1fr;
    }
  }

  .nb-actions-row {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 18px;
    flex-wrap: wrap;
  }

  /* category picker */
  .nb-cats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
  }

  .nb-cat input {
    position: absolute;
    opacity: 0;
    pointer-events: none;
  }

  .nb-cat span {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 42px;
    border: 1px solid #cdd3dc;
    border-radius: 8px;
    font-weight: 700;
    cursor: pointer;
    color: var(--slate);
  }

  .nb-cat span::before {
    content: "";
    width: 9px;
    height: 9px;
    border-radius: 2px;
    background: currentColor;
  }

  .nb-cat.Latest span {
    color: var(--latest);
  }

  .nb-cat.Exam span {
    color: var(--exam);
  }

  .nb-cat.Admission span {
    color: var(--admission);
  }

  .nb-cat input:checked + span {
    border-color: currentColor;
    box-shadow: inset 0 0 0 1px currentColor;
    background: #fbfcfe;
  }

  .nb-cat input:focus-visible + span {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
  }

  /* slide-over editor */
  body.nb-lock {
    overflow: hidden !important;
  }

  .nb-veil {
    position: fixed;
    inset: 0;
    background: rgba(18, 22, 32, .42);
    z-index: 1040;
    opacity: 0;
    visibility: hidden;
    transition: opacity .2s ease, visibility .2s;
  }

  .nb-veil.show {
    opacity: 1;
    visibility: visible;
  }

  .nb-drawer {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    width: min(640px, 100%);
    background: #fff;
    z-index: 1050;
    display: flex;
    flex-direction: column;
    transform: translateX(100%);
    transition: transform .24s ease;
    box-shadow: -18px 0 50px rgba(18, 22, 32, .18);
  }

  .nb-drawer.show {
    transform: none;
  }

  .nb-drawer > form {
    display: flex;
    flex-direction: column;
    height: 100%;
    margin: 0;
  }

  .nb-drawer-h {
    padding: 20px 24px 16px;
    border-bottom: 1px solid var(--rule);
  }

  .nb-drawer-h h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 24px;
    margin: 0 0 4px;
  }

  .nb-drawer-h p {
    margin: 0 0 14px;
    color: var(--slate);
    font-size: 13px;
  }

  .nb-drawer-b {
    flex: 1;
    overflow-y: auto;
    padding: 20px 24px;
  }

  .nb-drawer-f {
    padding: 14px 24px;
    border-top: 1px solid var(--rule);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
  }

  .nb-x {
    position: absolute;
    top: 16px;
    right: 16px;
    width: 38px;
    height: 38px;
    border-radius: 8px;
    border: 1px solid var(--rule);
    background: #fff;
    font-size: 22px;
    line-height: 1;
    cursor: pointer;
    color: var(--slate);
  }

  .nb-dialog {
    position: fixed;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -46%);
    width: min(460px, calc(100% - 32px));
    background: #fff;
    border-radius: 12px;
    z-index: 1050;
    padding: 24px;
    opacity: 0;
    visibility: hidden;
    transition: opacity .18s ease, transform .18s ease, visibility .18s;
    box-shadow: 0 24px 60px rgba(18, 22, 32, .25);
  }

  .nb-dialog.show {
    opacity: 1;
    visibility: visible;
    transform: translate(-50%, -50%);
  }

  .nb-dialog h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 22px;
    margin: 0 0 8px;
  }

  .nb-dialog p {
    color: var(--slate);
    margin: 0 0 6px;
  }

  .nb-dialog .what {
    font-family: var(--serif);
    font-size: 16px;
    color: var(--ink);
    margin: 10px 0 18px;
  }

  @media (prefers-reduced-motion: reduce) {
    .nb-drawer,
    .nb-veil,
    .nb-dialog {
      transition: none;
    }
  }

  /* board preview (looks like the website sidebar) */
  .nb-split {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(0, .85fr);
    gap: 22px;
    align-items: start;
  }

  @media (max-width: 1100px) {
    .nb-split {
      grid-template-columns: 1fr;
    }
  }

  .nb-site {
    border: 1px solid var(--rule);
    border-radius: 10px;
    padding: 18px;
    background: #fff;
    margin-top: 14px;
  }

  .nb-site h3 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 24px;
    margin: 0 0 12px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--rule);
  }

  .nb-site-tabs {
    display: flex;
    gap: 6px;
    margin: 0 0 14px;
    flex-wrap: wrap;
  }

  .nb-site-tab {
    border: 1px solid var(--rule);
    background: #fff;
    border-radius: 999px;
    padding: 6px 14px;
    font-weight: 700;
    font-size: 13px;
    color: var(--slate);
    cursor: pointer;
  }

  .nb-site-tab.active {
    background: var(--maroon);
    border-color: var(--maroon);
    color: #fff;
  }

  .nb-site-list {
    max-height: 430px;
    overflow: auto;
    padding-right: 4px;
  }

  .nb-site-item {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    padding: 10px 0;
    border-top: 1px solid #eef0f4;
  }

  .nb-site-item:first-child {
    border-top: 0;
  }

  .nb-site-item p {
    margin: 0;
    font-weight: 600;
    line-height: 1.5;
    font-size: 14px;
    color: #2a3242;
  }

  .nb-site-item .nb-stamp {
    width: 52px;
  }

  .nb-site-item .nb-stamp .d {
    font-size: 21px;
    line-height: 30px;
  }

  .nb-site-empty {
    color: var(--slate);
    padding: 12px 0;
  }

  /* left side: notice list */
  .nb-doc {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 150px auto;
    gap: 18px;
    align-items: center;
    padding: 14px 0;
    border-top: 1px solid var(--rule);
  }

  .nb-doc:first-child {
    border-top: 0;
    padding-top: 2px;
  }

  .nb-doc.is-open .nb-row-title {
    color: var(--maroon);
  }

  .nb-doc-date {
    color: var(--slate);
    font-size: 13px;
  }

  .nb-doc-date b {
    display: block;
    color: var(--ink);
    font-weight: 700;
  }

  .nb-flag {
    display: inline-block;
    font-size: 11.5px;
    font-weight: 700;
    color: var(--maroon);
    border: 1px solid #e4c3ca;
    border-radius: 999px;
    padding: 1px 8px;
    margin-left: 8px;
    vertical-align: 2px;
    font-family: system-ui, sans-serif;
  }

  @media (max-width: 760px) {
    .nb-row,
    .nb-doc {
      grid-template-columns: 1fr;
    }

    .nb-row .nb-stamp {
      display: none;
    }
  }

  /* left side: editor workspace */
  .nb-toolbar {
    position: sticky;
    top: 70px;
    z-index: 20;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
    background: #fff;
    border: 1px solid var(--rule);
    border-radius: 12px;
    padding: 10px 12px 10px 18px;
    margin: 0 0 16px;
    box-shadow: 0 6px 18px rgba(28, 34, 48, .06);
  }

  .nb-toolbar h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 20px;
    margin: 0;
  }

  .nb-toolbar h2 small {
    font-family: system-ui, sans-serif;
    font-size: 12.5px;
    color: var(--slate);
    margin-left: 8px;
  }

  .nb-toolbar-r {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
  }

  .nb-work {
    display: grid;
    grid-template-columns: minmax(0, 1.1fr) minmax(330px, .9fr);
    gap: 22px;
    align-items: start;
  }

  @media (max-width: 1100px) {
    .nb-work {
      grid-template-columns: 1fr;
    }
  }

  .nb-part {
    border-top: 1px solid var(--rule);
    padding: 18px 0 4px;
  }

  .nb-part:first-child {
    border-top: 0;
    padding-top: 0;
  }

  .nb-part h3 {
    font-size: 15px;
    font-weight: 800;
    margin: 0 0 4px;
    display: flex;
    align-items: baseline;
    gap: 10px;
  }

  .nb-part h3 small {
    font-weight: 500;
    color: var(--slate);
    font-size: 12.5px;
  }

  .nb-part > p {
    color: var(--slate);
    font-size: 12.5px;
    margin: 0 0 14px;
  }

  .nb-sec {
    display: grid;
    grid-template-columns: 30px minmax(0, 1fr);
    gap: 12px;
    margin: 0 0 18px;
  }

  .nb-sec-n {
    font-family: var(--serif);
    font-size: 22px;
    color: var(--maroon);
    line-height: 38px;
    text-align: center;
  }

  /* paper preview */
  .nb-sheet-wrap {
    position: sticky;
    top: 150px;
    background: var(--board);
    border-radius: 12px;
    padding: 18px;
  }

  @media (max-width: 1100px) {
    .nb-sheet-wrap {
      position: static;
    }
  }

  .nb-sheet-label {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 12.5px;
    color: var(--slate);
    margin: 0 0 10px;
    font-weight: 600;
  }

  .nb-sheet {
    background: #fff;
    border-radius: 4px;
    box-shadow: 0 1px 2px rgba(28, 34, 48, .08), 0 10px 30px rgba(28, 34, 48, .10);
    padding: 30px 30px 34px;
    max-height: calc(100vh - 250px);
    overflow: auto;
  }

  .nb-sheet h4 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 24px;
    line-height: 1.3;
    margin: 0 0 24px;
    color: #111;
  }

  .nb-sheet p {
    margin: 0 0 11px;
    line-height: 1.7;
    color: #333;
    font-size: 14px;
  }

  .nb-sheet img.logo {
    max-height: 42px;
    width: auto;
    display: block;
    margin-bottom: 16px;
  }

  .nb-sheet img.sign {
    max-height: 56px;
    width: auto;
    display: block;
    margin: 2px 0 12px;
  }

  .nb-sheet .dl {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: var(--maroon);
    color: #fff;
    font-weight: 700;
    padding: 11px 18px;
    margin-top: 12px;
    font-size: 14px;
  }

  .nb-sheet .blank {
    color: #98a1b0;
    font-style: italic;
  }

  .main-panel .content-wrapper {
    padding-left: 14px !important;
    padding-right: 14px !important;
  }

  .nb-lang-scope:not([data-nb-track]) .nb-seg i.dot {
    display: none;
  }

  .nb [hidden] {
    display: none !important;
  }

  .nb a.nb-row-title {
    text-decoration: none;
  }

  .nb-input::placeholder,
  .nb-textarea::placeholder {
    color: #a7afbb;
  }

  /* file slots (left notice: logo, signature, download file) */
  .nb-files {
    display: grid;
    gap: 12px;
    margin-top: 14px;
  }

  .nb-file {
    display: grid;
    grid-template-columns: 88px minmax(0, 1fr);
    gap: 16px;
    align-items: start;
    padding: 14px;
    border: 1px solid var(--rule);
    border-radius: 10px;
    background: #fff;
  }

  .nb-file.is-new {
    border-color: #9cc9b3;
    background: #f6fbf8;
  }

  .nb-file.is-removed {
    border-style: dashed;
    background: #fcfcfd;
  }

  .nb-file-thumb {
    width: 88px;
    height: 88px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    color: #98a1b0;
    font-size: 26px;
    border: 1px dashed #c6cdd8;
    background-color: #fff;
    background-image: linear-gradient(45deg, #f1f3f6 25%, transparent 25%, transparent 75%, #f1f3f6 75%), linear-gradient(45deg, #f1f3f6 25%, transparent 25%, transparent 75%, #f1f3f6 75%);
    background-size: 14px 14px;
    background-position: 0 0, 7px 7px;
  }

  .nb-file.has-file .nb-file-thumb {
    border-style: solid;
    border-color: var(--rule);
  }

  .nb-file-thumb img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    display: block;
  }

  .nb-file-thumb.is-pdf {
    background-image: none;
    background-color: var(--board);
  }

  .nb-file.has-file .nb-file-thumb.is-pdf {
    color: var(--maroon);
    background-color: #f8e9ec;
    border-color: #efc9d1;
  }

  .nb-file.is-removed .nb-file-thumb {
    opacity: .45;
  }

  .nb-file-top {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
  }

  .nb .nb-file-label {
    display: inline;
    font-size: 14px;
    margin: 0;
  }

  .nb-file-name {
    color: var(--slate);
    font-size: 13.5px;
    overflow-wrap: anywhere;
  }

  .nb-file.is-new .nb-file-name {
    color: var(--ok);
    font-weight: 600;
  }

  .nb-file.is-removed .nb-file-name {
    color: #b42318;
  }

  .nb-file-hint {
    margin: 4px 0 10px !important;
    color: var(--slate);
    font-size: 13px;
    line-height: 1.5;
  }

  .nb-file-error {
    margin: 0 0 10px !important;
    color: #b42318;
    font-size: 13px;
    font-weight: 600;
  }

  .nb-file-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
  }

  .nb-file-pick {
    position: relative;
    height: 38px;
    padding: 0 14px;
    font-size: 13.5px;
  }

  .nb-file-pick input[type=file] {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    cursor: pointer;
    font-size: 0;
  }

  .nb-file-pick:focus-within {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
  }

  .nb-file-actions .nb-btn.quiet {
    height: 38px;
    font-size: 13.5px;
  }

  .nb .nb-file-remove {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin: 0 0 0 6px;
    font-size: 13.5px;
    color: var(--slate);
    cursor: pointer;
    font-weight: 600;
  }

  .nb .nb-file-remove input {
    flex: none;
    width: 16px;
    height: 16px;
    accent-color: #b42318;
    margin: 0;
  }

  .nb .nb-file-remove:has(input:disabled) {
    opacity: .45;
    cursor: default;
  }

  @media (max-width: 520px) {
    .nb-file {
      grid-template-columns: 64px minmax(0, 1fr);
      gap: 12px;
    }

    .nb-file-thumb {
      width: 64px;
      height: 64px;
    }
  }

  @media (max-width: 760px) {
    .nb-toolbar {
      position: static;
    }
  }
</style>

</head>
<body>
  <div class="container-scroller">
    <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
      <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
        <a class="navbar-brand brand-logo me-5" href="index.php">
          <img src="images/nexora-logo.png" class="me-2" alt="logo"/>
        </a>
        <a class="navbar-brand brand-logo-mini" href="index.php">
          <img src="images/logo-mini.png" alt="logo"/>
        </a>
      </div>

      <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
        <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
          <span class="fa-solid fa-bars"></span>
        </button>
        <ul class="navbar-nav navbar-nav-right">
          <li class="nav-item nav-profile dropdown">
            <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
            </div>
          </li>
        </ul>
        <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
          <span class="fa-solid fa-bars"></span>
        </button>
      </div>
    </nav>

    <div class="container-fluid page-body-wrapper">
        <!-- Sidebar -->
        <?php include __DIR__ . '/partials/sidebar.php'; ?>

      <div class="main-panel">
        <div class="content-wrapper">
          <div class="nb">

            <header class="nb-head">
              <div>
                <h1>Right side notices</h1>
                <p>The short notices on the board beside every notice page. Each one opens its own page with the full text, in the visitor's language.</p>
              </div>
              <?php if (!$rnDbError): ?>
              <div class="nb-head-actions">
                <a class="nb-btn ghost" href="../notice-details.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View page</a>
                <button type="button" class="nb-btn primary" data-nb-open="rnDrawer" data-nb-title="Add notice"
                        data-nb-fill="<?= rn_attr_json(['category' => 'Latest', 'day' => (int)date('j'), 'month' => date('M')]) ?>">
                  <i class="fa-solid fa-plus"></i> Add notice
                </button>
              </div>
              <?php endif; ?>
            </header>

            <?php if ($rnFlash): ?>
              <div class="nb-flash <?= $rnFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                <i class="fa-solid <?= $rnFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <span><?= rn_e($rnFlash['text']) ?></span>
                <button type="button" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
              </div>
            <?php endif; ?>
            <?php if ($rnDbError): ?>
              <div class="nb-flash err"><i class="fa-solid fa-database"></i> <span><?= rn_e($rnDbError) ?></span></div>
            <?php else: ?>

            <!-- ===== The board ===== -->
            <div id="rn-list" style="scroll-margin-top:90px">
              <div class="nb-folder">
                <div class="nb-tabs" role="tablist" aria-label="Category">
                  <button type="button" class="nb-tab active" data-cat="">All <span><?= count($rnNotices) ?></span></button>
                  <?php foreach ($RN_CATEGORIES as $c): ?>
                    <button type="button" class="nb-tab" data-cat="<?= $c ?>"><?= $c ?> <span><?= $rnCount[$c] ?></span></button>
                  <?php endforeach; ?>
                </div>
                <input type="search" class="nb-search" data-nb-search placeholder="Search notices in any language" aria-label="Search notices">
              </div>

              <div class="nb-panel nb-board">
                <?php if (!$rnNotices): ?>
                  <div class="nb-empty"><b>The board is empty</b>Add the first notice and it appears on the website straight away.</div>
                <?php else: ?>
                  <ul class="nb-list" id="rnList">
                    <?php foreach ($rnNotices as $n):
                      $search = [$n['title'], $n['details'] ?? ''];
                      foreach (['bn', 'fr', 'es', 'ru'] as $l) { $search[] = $n['title_' . $l] ?? ''; }
                      $fill = ['id' => (int)$n['id'], 'category' => $n['category'], 'day' => (int)$n['day'], 'month' => $n['month']]
                          + rn_row_langs($n, 'title') + rn_row_langs($n, 'details');
                      $hasDetails = trim((string)($n['details'] ?? '')) !== '';
                    ?>
                      <li class="nb-row" data-search="<?= rn_e(rn_lower(implode(' ', $search))) ?>" data-cat="<?= rn_e($n['category']) ?>">
                        <div class="nb-stamp" aria-hidden="true"><span class="m"><?= rn_e($n['month']) ?></span><span class="d"><?= rn_e($n['day']) ?></span></div>
                        <div>
                          <button type="button" class="nb-row-title" data-nb-open="rnDrawer" data-nb-title="Edit notice" data-nb-fill="<?= rn_attr_json($fill) ?>"><?= rn_e($n['title']) ?></button>
                          <div class="nb-row-meta">
                            <span class="nb-tag <?= rn_e($n['category']) ?>"><?= rn_e($n['category']) ?></span>
                            <?= rn_pips($n, ['title', 'details']) ?>
                            <span><?= $hasDetails ? '<i class="fa-regular fa-file-lines"></i> Full text added' : '<i class="fa-regular fa-file"></i> Title only' ?></span>
                            <span class="nb-path">?id=<?= (int)$n['id'] ?>&amp;type=right</span>
                          </div>
                        </div>
                        <div class="nb-row-actions">
                          <a class="nb-icon" href="../notice-details.php?id=<?= (int)$n['id'] ?>&amp;type=right" target="_blank" rel="noopener" title="Open on the website" aria-label="Open on the website"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                          <button type="button" class="nb-icon" title="Edit" aria-label="Edit" data-nb-open="rnDrawer" data-nb-title="Edit notice" data-nb-fill="<?= rn_attr_json($fill) ?>"><i class="fa-solid fa-pen"></i></button>
                          <button type="button" class="nb-icon del" title="Delete" aria-label="Delete" data-nb-open="rnDelete" data-nb-fill="<?= rn_attr_json(['id' => (int)$n['id'], '__text' => $n['title']]) ?>"><i class="fa-solid fa-trash"></i></button>
                        </div>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                  <div class="nb-empty" data-nb-nomatch hidden><b>No notice matches</b>Try another word or choose All.</div>
                <?php endif; ?>
              </div>
            </div>

            <div class="nb-split">
              <!-- ===== Board texts ===== -->
              <form method="post" class="nb-panel nb-lang-scope" id="rn-texts" data-nb-track>
                <?= rn_csrf_field() ?>
                <input type="hidden" name="action" value="labels_save">
                <div class="nb-panel-h">
                  <div>
                    <h2>Board texts</h2>
                    <p>The board title, the three tab names, the message for an empty tab, and how dates are written in each language.</p>
                  </div>
                  <?= rn_lang_switch() ?>
                </div>
                <div class="nb-grid-2">
                  <?php foreach ($RN_LABELS as $key => $info):
                    $vals = [];
                    foreach (array_keys($RN_LANG_LIST) as $l) $vals[$l] = (string)($rnLabels[$key]['text_' . $l] ?? '');
                  ?>
                    <div>
                      <label><?= rn_e($info['label']) ?> <span class="req">*</span></label>
                      <?= rn_lang_input('label_' . $key, $vals, 500, $info['en']) ?>
                      <?php if ($key === 'months'): ?><div class="nb-help">Twelve names from January to December, separated by commas.</div><?php endif; ?>
                      <?php if ($key === 'digits'): ?><div class="nb-help">The ten digits from 0 to 9, written the way this language writes them.</div><?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="nb-actions-row">
                  <button type="submit" class="nb-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save texts</button>
                </div>
              </form>

              <!-- ===== Preview ===== -->
              <section class="nb-panel nb-lang-scope" aria-label="Preview">
                <div class="nb-panel-h">
                  <div>
                    <h2>On the website</h2>
                    <p>Saved notices, as visitors see the board.</p>
                  </div>
                </div>
                <?= rn_lang_switch() ?>
                <?php foreach ($RN_LANG_LIST as $l => $lname): ?>
                  <div class="nb-site" data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?> data-nb-site>
                    <h3><?= rn_e(rn_label('sidebar_title', $l)) ?></h3>
                    <div class="nb-site-tabs">
                      <?php foreach ($RN_CATEGORIES as $i => $c): ?>
                        <button type="button" class="nb-site-tab<?= $i === 0 ? ' active' : '' ?>" data-site-cat="<?= $c ?>"><?= rn_e(rn_label($rnTabKey[$c], $l)) ?></button>
                      <?php endforeach; ?>
                    </div>
                    <?php foreach ($RN_CATEGORIES as $i => $c): ?>
                      <div class="nb-site-list" data-site-list="<?= $c ?>" <?= $i === 0 ? '' : 'hidden' ?>>
                        <?php if (!$rnBoard[$c]): ?>
                          <div class="nb-site-empty"><?= rn_e(rn_label($rnEmptyKey[$c], $l)) ?></div>
                        <?php endif; ?>
                        <?php foreach ($rnBoard[$c] as $n): ?>
                          <div class="nb-site-item">
                            <div class="nb-stamp"><span class="m"><?= rn_e(rn_month($n['month'], $l)) ?></span><span class="d"><?= rn_e(rn_num($n['day'], $l)) ?></span></div>
                            <p><?= rn_e(rn_t($n, 'title', $l)) ?></p>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endforeach; ?>
              </section>
            </div>

            <?php endif; ?>
          </div>
        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div><!-- /.page-body-wrapper -->
  </div><!-- /.container-scroller -->

  <?php if (!$rnDbError): ?>
  <div class="nb-veil" data-nb-veil></div>

  <!-- ===== Slide-over: add / edit notice ===== -->
  <aside class="nb-drawer nb" id="rnDrawer" role="dialog" aria-modal="true" aria-labelledby="rnDrawerTitle" aria-hidden="true">
    <form method="post" class="nb-lang-scope" data-nb-track>
      <?= rn_csrf_field() ?>
      <input type="hidden" name="action" value="notice_save">
      <input type="hidden" name="id" value="">
      <div class="nb-drawer-h">
        <h2 id="rnDrawerTitle" data-nb-heading>Add notice</h2>
        <p>English is required. Any language left empty shows the English text on the website.</p>
        <?= rn_lang_switch() ?>
        <button type="button" class="nb-x" data-nb-close aria-label="Close">&times;</button>
      </div>
      <div class="nb-drawer-b">
        <div class="nb-field">
          <label>Category</label>
          <div class="nb-cats" role="radiogroup" aria-label="Category">
            <?php foreach ($RN_CATEGORIES as $c): ?>
              <label class="nb-cat <?= $c ?>"><input type="radio" name="category" value="<?= $c ?>" required><span><?= $c ?></span></label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="nb-field">
          <label>Date on the board</label>
          <div class="nb-grid-date">
            <input type="number" class="nb-input" name="day" min="1" max="31" required aria-label="Day" placeholder="20">
            <select class="nb-select" name="month" required aria-label="Month">
              <?php foreach ($RN_MONTHS as $m): ?><option value="<?= $m ?>"><?= $m ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="nb-help">The website writes the day and month in the visitor's language, using the month names and digits under Board texts.</div>
        </div>

        <div class="nb-field">
          <label>Title <span class="req">*</span></label>
          <?= rn_lang_input('title', [], 1000, 'Important Notice: Midterm Examination Schedule for Spring Semester 2024.', true, 'short') ?>
        </div>

        <div class="nb-field">
          <label>Full text <small>(shown when the notice is opened)</small></label>
          <?= rn_lang_input('details', [], 10000, 'What students need to know: dates, place, what to bring, whom to contact.', false, true) ?>
          <div class="nb-help">Leave an empty line to start a new paragraph. If this is empty, the page shows only the title.</div>
        </div>
      </div>
      <div class="nb-drawer-f">
        <button type="button" class="nb-btn quiet" data-nb-close>Cancel</button>
        <button type="submit" class="nb-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save notice</button>
      </div>
    </form>
  </aside>

  <!-- ===== Delete ===== -->
  <div class="nb-dialog nb" id="rnDelete" role="alertdialog" aria-modal="true" aria-labelledby="rnDeleteTitle" aria-hidden="true">
    <form method="post">
      <?= rn_csrf_field() ?>
      <input type="hidden" name="action" value="notice_delete">
      <input type="hidden" name="id" value="">
      <h2 id="rnDeleteTitle">Delete this notice?</h2>
      <p>It disappears from the board in all 5 languages. This cannot be undone.</p>
      <div class="what" data-nb-text></div>
      <div class="nb-actions-row">
        <button type="button" class="nb-btn quiet" data-nb-close>Cancel</button>
        <button type="submit" class="nb-btn danger"><i class="fa-solid fa-trash"></i> Delete notice</button>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <script src="vendors/base/vendor.bundle.base.js"></script>
  <script src="vendors/chart.js/Chart.min.js"></script>
  <script src="js/jquery.cookie.js" type="text/javascript"></script>
  <script src="js/off-canvas.js"></script>
  <script src="js/hoverable-collapse.js"></script>
  <script src="js/template.js"></script>
  <script src="js/todolist.js"></script>
  <script src="js/dashboard.js"></script>
  <script src="js/bootstrap.bundle.min.js"></script>

  <script>
  document.addEventListener("DOMContentLoaded", function () {
    const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

    toggleLinks.forEach(function (link) {
      link.addEventListener("click", function (e) {
        e.preventDefault();

        const targetSelector = this.getAttribute("href");
        const targetMenu = document.querySelector(targetSelector);

        if (!targetMenu) return;

        const isOpen = targetMenu.classList.contains("show");

        document.querySelectorAll('#sidebar .submenu.show').forEach(function (menu) {
          if (menu !== targetMenu) {
            menu.classList.remove("show");
          }
        });

        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
          if (item !== link) {
            item.setAttribute("aria-expanded", "false");
          }
        });

        if (isOpen) {
          targetMenu.classList.remove("show");
          this.setAttribute("aria-expanded", "false");
        } else {
          targetMenu.classList.add("show");
          this.setAttribute("aria-expanded", "true");
        }
      });
    });
  });
</script>

  <script>
    /* Notice admin: language switch with completion dots, slide-over editor, filters */
    (function () {
      "use strict";
      const $ = (s, r) => (r || document).querySelector(s);
      const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
      const LANGS = ["en", "bn", "fr", "es", "ru"];

      /* ---------- language switch ---------- */
      const own = (el, scope) => el.closest(".nb-lang-scope") === scope;
      function setLang(scope, lang) {
        if (!scope) return;
        $$(".nb-seg", scope).forEach(b => { if (own(b, scope)) { b.classList.toggle("active", b.dataset.lang === lang); b.setAttribute("aria-selected", b.dataset.lang === lang ? "true" : "false"); } });
        $$("[data-lang-pane]", scope).forEach(p => { if (own(p, scope)) p.hidden = p.dataset.langPane !== lang; });
        scope.dataset.lang = lang;
        scope.dispatchEvent(new CustomEvent("nb:lang", { detail: lang }));
      }
      window.nbSetLang = setLang;

      /* Fields of one scope grouped by name: {title: {en: el, bn: el ...}} */
      function groups(scope) {
        const g = {};
        $$("input[name], textarea[name]", scope).forEach(el => {
          if (!own(el, scope)) return;
          const m = el.name.match(/^(.+)_(en|bn|fr|es|ru)$/);
          if (!m) return;
          (g[m[1]] = g[m[1]] || {})[m[2]] = el;
        });
        return g;
      }
      /* Dot per language: green = everything that has English is translated, amber = something is missing. */
      function dots(scope) {
        if (!scope.hasAttribute("data-nb-track")) return;
        const g = groups(scope);
        const state = {};
        LANGS.forEach(l => {
          let has = false, miss = false;
          Object.keys(g).forEach(base => {
            const en = g[base].en, el = g[base][l];
            if (!en || !el) return;
            const enVal = en.value.trim();
            if (l === "en") { if (en.required && !enVal) miss = true; if (enVal) has = true; return; }
            if (!enVal) return;
            has = true;
            if (!el.value.trim()) miss = true;
          });
          state[l] = miss ? "miss" : (has ? "ok" : "");
        });
        $$(".nb-seg", scope).forEach(b => {
          if (!own(b, scope)) return;
          const d = $("i.dot", b);
          if (!d) return;
          d.className = "dot" + (state[b.dataset.lang] ? " " + state[b.dataset.lang] : "");
          b.title = state[b.dataset.lang] === "miss" ? (b.dataset.lang === "en" ? "English is required" : "Some text is not translated yet (English is shown)") : "";
        });
      }
      window.nbDots = dots;

      document.addEventListener("click", e => {
        const seg = e.target.closest(".nb-seg");
        if (seg) setLang(seg.closest(".nb-lang-scope"), seg.dataset.lang);
      });
      document.addEventListener("input", e => {
        const scope = e.target.closest && e.target.closest(".nb-lang-scope[data-nb-track]");
        if (scope) { dots(scope); e.target.setCustomValidity && e.target.setCustomValidity(""); }
      });
      /* A required field in a hidden language: show that language first. */
      document.addEventListener("invalid", e => {
        const pane = e.target.closest ? e.target.closest("[data-lang-pane]") : null;
        if (pane && pane.hidden) setLang(pane.closest(".nb-lang-scope"), pane.dataset.langPane);
      }, true);
      /* A translation without its English text is not saved: say so before sending. */
      document.addEventListener("submit", e => {
        const form = e.target;
        const scope = form.matches(".nb-lang-scope[data-nb-track]") ? form : null;
        if (!scope) return;
        const g = groups(scope);
        for (const base of Object.keys(g)) {
          const en = g[base].en;
          if (!en || en.value.trim()) continue;
          if (["bn", "fr", "es", "ru"].some(l => g[base][l] && g[base][l].value.trim())) {
            e.preventDefault();
            setLang(scope, "en");
            en.setCustomValidity("Write the English text first. A translation needs its English text.");
            en.reportValidity();
            return;
          }
        }
      }, true);
      $$(".nb-lang-scope").forEach(s => { setLang(s, "en"); dots(s); });

      /* ---------- slide-over editor and delete dialog ---------- */
      const veil = $("[data-nb-veil]");
      let opener = null;
      function open(id, btn) {
        const box = document.getElementById(id);
        if (!box) return;
        let fill = {};
        try { fill = JSON.parse(btn.dataset.nbFill || "{}"); } catch (err) { fill = {}; }
        const form = $("form", box);
        form.reset();
        $$('input[type="hidden"]', form).forEach(h => { if (h.name === "csrf") return; if (!("orig" in h.dataset)) h.dataset.orig = h.defaultValue; h.value = h.dataset.orig; });
        $$("input, textarea", form).forEach(el => el.setCustomValidity && el.setCustomValidity(""));
        Object.keys(fill).forEach(k => {
          if (k.indexOf("__") === 0) return;
          $$('[name="' + k + '"]', form).forEach(el => {
            if (el.type === "radio") el.checked = el.value === String(fill[k]);
            else el.value = fill[k] === null ? "" : fill[k];
          });
        });
        const head = $("[data-nb-heading]", box);
        if (head && btn.dataset.nbTitle) head.textContent = btn.dataset.nbTitle;
        const text = $("[data-nb-text]", box);
        if (text) text.textContent = fill.__text || "";
        $$(".nb-lang-scope", box).concat(form.matches(".nb-lang-scope") ? [form] : []).forEach(s => { setLang(s, "en"); dots(s); });
        const body = $(".nb-drawer-b", box);
        if (body) body.scrollTop = 0;
        opener = btn;
        box.classList.add("show");
        box.setAttribute("aria-hidden", "false");
        if (veil) veil.classList.add("show");
        document.body.classList.add("nb-lock");
        const first = $(".nb-drawer-b input:not([type=hidden]), .nb-dialog button[type=submit]", box);
        if (first) setTimeout(() => first.focus(), 120);
      }
      function close() {
        $$(".nb-drawer.show, .nb-dialog.show").forEach(b => { b.classList.remove("show"); b.setAttribute("aria-hidden", "true"); });
        if (veil) veil.classList.remove("show");
        document.body.classList.remove("nb-lock");
        if (opener) { opener.focus(); opener = null; }
      }
      document.addEventListener("click", e => {
        const o = e.target.closest("[data-nb-open]");
        if (o) { e.preventDefault(); open(o.dataset.nbOpen, o); return; }
        if (e.target.closest("[data-nb-close]") || e.target === veil) close();
      });
      document.addEventListener("keydown", e => { if (e.key === "Escape" && $(".nb-drawer.show, .nb-dialog.show")) close(); });

      /* ---------- board filter: folder tabs + search ---------- */
      const list = document.getElementById("rnList");
      const search = $("[data-nb-search]");
      let cat = "";
      function filter() {
        if (!list) return;
        const q = search ? search.value.trim().toLowerCase() : "";
        let shown = 0;
        $$(".nb-row", list).forEach(r => {
          const ok = (!cat || r.dataset.cat === cat) && (!q || r.dataset.search.indexOf(q) !== -1);
          r.hidden = !ok;
          if (ok) shown++;
        });
        const none = $("[data-nb-nomatch]");
        if (none) none.hidden = shown > 0;
      }
      $$(".nb-tab").forEach(t => t.addEventListener("click", () => {
        cat = t.dataset.cat || "";
        $$(".nb-tab").forEach(x => x.classList.toggle("active", x === t));
        filter();
      }));
      if (search) search.addEventListener("input", filter);

      /* ---------- website preview: category tabs ---------- */
      $$("[data-nb-site]").forEach(site => {
        $$(".nb-site-tab", site).forEach(t => t.addEventListener("click", () => {
          $$(".nb-site-tab", site).forEach(x => x.classList.toggle("active", x === t));
          $$("[data-site-list]", site).forEach(l => { l.hidden = l.dataset.siteList !== t.dataset.siteCat; });
        }));
      });
    })();
  </script>
</body>

</html>