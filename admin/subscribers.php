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

$SB_PAGE = 'subscribers.php';
$SB_PER_PAGE = 25;
$SB_STATUSES = ['active' => 'Active', 'unsubscribed' => 'Unsubscribed'];
$SB_SOURCES = ['index' => 'Home page', 'notice_details' => 'Notice page', 'student_dashboard' => 'Student dashboard'];

/* ---------- Helpers ---------- */
function sb_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function sb_csrf()
{
    if (empty($_SESSION['sb_csrf'])) $_SESSION['sb_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['sb_csrf'];
}

function sb_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . sb_e(sb_csrf()) . '">';
}

function sb_flash($type, $text)
{
    $_SESSION['sb_flash'] = ['type' => $type, 'text' => $text];
}

function sb_back($query = '')
{
    global $SB_PAGE;
    header('Location: ' . $SB_PAGE . ($query !== '' ? '?' . $query : ''));
    exit();
}

function sb_source_label($source)
{
    global $SB_SOURCES;
    $source = (string)$source;
    return $SB_SOURCES[$source] ?? ucfirst(str_replace('_', ' ', $source));
}

function sb_date($value, $format = 'j M Y, g:i A')
{
    $value = (string)$value;
    if ($value === '' || strpos($value, '0000-00-00') === 0) return '';
    $time = strtotime($value);
    return $time ? date($format, $time) : $value;
}

function sb_rows($conn, $sql, $types = '', array $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return [];
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    if (!mysqli_stmt_execute($stmt)) return [];
    $res = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
    mysqli_stmt_close($stmt);
    return $rows;
}

/* Runs a change. Returns the number of changed rows, or false on error. */
function sb_exec($conn, $sql, $types = '', array $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    $ok = mysqli_stmt_execute($stmt);
    $count = $ok ? mysqli_stmt_affected_rows($stmt) : false;
    mysqli_stmt_close($stmt);
    return $count;
}

/* Filters from a query array; anything unknown is dropped. */
function sb_filters(array $in)
{
    global $SB_STATUSES;
    $status = (string)($in['status'] ?? '');
    $source = (string)($in['source'] ?? '');
    $q = trim((string)($in['q'] ?? ''));
    return [
        'status' => isset($SB_STATUSES[$status]) ? $status : '',
        'source' => preg_match('/^[a-z0-9_]{1,40}$/', $source) ? $source : '',
        'q' => function_exists('mb_substr') ? mb_substr($q, 0, 100, 'UTF-8') : substr($q, 0, 100),
        'page' => max(1, (int)($in['page'] ?? 1)),
    ];
}

/* Query string for a set of filters (empty values and page 1 are left out). */
function sb_query(array $f, array $change = [])
{
    $f = array_merge($f, $change);
    $out = [];
    foreach (['status', 'source', 'q'] as $k) if ((string)$f[$k] !== '') $out[$k] = $f[$k];
    if ((int)$f['page'] > 1) $out['page'] = (int)$f['page'];
    return http_build_query($out);
}

/* WHERE clause for the filters. $skip leaves one filter out (used for the counts on the tabs). */
function sb_where(array $f, &$types, &$params, $skip = '')
{
    global $SB_STATUSES;
    $where = [];
    $types = '';
    $params = [];
    if ($skip !== 'status' && $f['status'] !== '') {
        $where[] = 'status = ?';
        $types .= 's';
        $params[] = $SB_STATUSES[$f['status']];
    }
    if ($skip !== 'source' && $f['source'] !== '') {
        $where[] = 'source_page = ?';
        $types .= 's';
        $params[] = $f['source'];
    }
    if ($f['q'] !== '') {
        $where[] = 'email LIKE ?';
        $types .= 's';
        $params[] = '%' . addcslashes($f['q'], '\\%_') . '%';
    }
    return $where ? ' WHERE ' . implode(' AND ', $where) : '';
}

$sbFilters = sb_filters($_GET);

/* ---------- Newsletter box texts (tables newsletter_settings + newsletter_messages, 5 languages) ---------- */
$SB_LANGS = ['en' => 'English', 'bn' => 'Bengali', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];
$SB_NL_PAGES = ['index' => 'Home page & student dashboard', 'notice_details' => 'Notice page'];
$SB_NL_MESSAGES = ['required' => 'Email is empty', 'invalid' => 'Email is not valid', 'success' => 'Subscribed',
                   'resubscribed' => 'Subscribed again', 'already' => 'Already subscribed', 'failed' => 'Something went wrong'];

/* Saves an uploaded background picture. Returns the new path, $old when nothing was chosen, or false with $err set. */
function sb_upload_bg($field, $old, &$err)
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return $old;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) { $err = 'The picture could not be uploaded.'; return false; }
    if ($f['size'] > 5 * 1024 * 1024) { $err = 'The picture must be 5 MB or smaller.'; return false; }
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) { $err = 'Use a JPG, PNG or WEBP picture.'; return false; }
    $dir = dirname(__DIR__) . '/uploads/newsletter/';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { $err = 'The uploads/newsletter folder could not be created.'; return false; }
    $name = 'newsletter_' . bin2hex(random_bytes(6)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) { $err = 'The picture could not be saved.'; return false; }
    return 'uploads/newsletter/' . $name;
}

function sb_cut($v, $max)
{
    $v = trim((string)$v);
    return function_exists('mb_substr') ? mb_substr($v, 0, $max, 'UTF-8') : substr($v, 0, $max);
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    parse_str((string)($_POST['back'] ?? ''), $backIn);
    $back = sb_query(sb_filters(is_array($backIn) ? $backIn : []));
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(sb_csrf(), $_POST['csrf'])) {
        sb_flash('danger', 'Your session expired. Please try again.');
        sb_back($back);
    }
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        /* ----- one subscriber: Active <-> Unsubscribed ----- */
        case 'status':
            $status = (string)($_POST['status'] ?? '');
            if ($id < 1 || !in_array($status, $SB_STATUSES, true)) {
                sb_flash('danger', 'Choose a valid status.');
                sb_back($back);
            }
            $row = sb_rows($conn, "SELECT email FROM newsletter_subscribers WHERE id = ?", 'i', [$id]);
            if (!$row) {
                sb_flash('danger', 'This subscriber was deleted in the meantime.');
                sb_back($back);
            }
            $ok = sb_exec($conn, "UPDATE newsletter_subscribers SET status = ?, updated_at = NOW() WHERE id = ?", 'si', [$status, $id]);
            sb_flash($ok !== false ? 'success' : 'danger', $ok !== false
                ? $row[0]['email'] . ($status === 'Active' ? ' is active again.' : ' is now unsubscribed.')
                : 'The status could not be changed. Try again.');
            sb_back($back);

        /* ----- delete one subscriber ----- */
        case 'delete':
            $row = $id > 0 ? sb_rows($conn, "SELECT email FROM newsletter_subscribers WHERE id = ?", 'i', [$id]) : [];
            $ok = $row ? sb_exec($conn, "DELETE FROM newsletter_subscribers WHERE id = ? LIMIT 1", 'i', [$id]) : false;
            sb_flash($ok ? 'success' : 'danger', $ok ? $row[0]['email'] . ' was deleted.' : 'The subscriber could not be deleted. It may already be gone.');
            sb_back($back);

        /* ----- several selected subscribers ----- */
        case 'bulk':
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), function ($v) { return $v > 0; })));
            $do = (string)($_POST['do'] ?? '');
            if (!$ids) {
                sb_flash('danger', 'Select at least one subscriber first.');
                sb_back($back);
            }
            $ids = array_slice($ids, 0, 1000);
            $in = implode(', ', array_fill(0, count($ids), '?'));
            $types = str_repeat('i', count($ids));
            $n = count($ids);
            $word = $n === 1 ? '1 subscriber' : $n . ' subscribers';
            if ($do === 'delete') {
                $ok = sb_exec($conn, "DELETE FROM newsletter_subscribers WHERE id IN ($in)", $types, $ids);
                sb_flash($ok !== false ? 'success' : 'danger', $ok !== false ? ($ok === 1 ? '1 subscriber' : $ok . ' subscribers') . ' deleted.' : 'The subscribers could not be deleted. Try again.');
            } elseif ($do === 'active' || $do === 'unsubscribed') {
                $status = $SB_STATUSES[$do];
                $ok = sb_exec($conn, "UPDATE newsletter_subscribers SET status = ?, updated_at = NOW() WHERE id IN ($in)", 's' . $types, array_merge([$status], $ids));
                sb_flash($ok !== false ? 'success' : 'danger', $ok !== false ? $word . ' marked as ' . strtolower($status) . '.' : 'The status could not be changed. Try again.');
            } else {
                sb_flash('danger', 'Choose what to do with the selected subscribers.');
            }
            sb_back($back);

        /* ----- newsletter box of one page ----- */
        case 'nl_settings':
            $page = (string)($_POST['page_key'] ?? '');
            if (!isset($SB_NL_PAGES[$page])) {
                sb_flash('danger', 'Unknown page.');
                sb_back($back);
            }
            $cur = sb_rows($conn, "SELECT bg_image FROM newsletter_settings WHERE page_key = ?", 's', [$page]);
            $oldBg = (string)($cur[0]['bg_image'] ?? '');
            $err = '';
            $bg = (($_POST['bg_default'] ?? '') === '1') ? 'assets/images/newsletter/bg-1.jpg' : sb_upload_bg('bg_image', $oldBg, $err);
            if ($bg === false) {
                sb_flash('danger', $err);
                sb_back($back . ($back !== '' ? '&' : '') . 'nl=' . $page);
            }
            $v = [];
            foreach (array_keys($SB_LANGS) as $l) {
                $v['title_' . $l] = sb_cut($_POST['title_' . $l] ?? '', 500);
                $v['placeholder_' . $l] = sb_cut($_POST['placeholder_' . $l] ?? '', 190);
                $v['button_' . $l] = sb_cut($_POST['button_' . $l] ?? '', 80);
            }
            if ($v['title_en'] === '' || $v['placeholder_en'] === '' || $v['button_en'] === '') {
                sb_flash('danger', 'The English title, placeholder and button text are required.');
                sb_back($back . ($back !== '' ? '&' : '') . 'nl=' . $page);
            }
            $status = (($_POST['nl_status'] ?? '') === 'Inactive') ? 'Inactive' : 'Active';
            $cols = array_keys($v);
            $sql = "INSERT INTO newsletter_settings (page_key, bg_image, status, " . implode(', ', $cols) . ") VALUES (?, ?, ?, " . implode(', ', array_fill(0, count($cols), '?')) . ")
                    ON DUPLICATE KEY UPDATE bg_image = VALUES(bg_image), status = VALUES(status), " . implode(', ', array_map(function ($c) { return "$c = VALUES($c)"; }, $cols));
            $ok = sb_exec($conn, $sql, str_repeat('s', 3 + count($cols)), array_merge([$page, $bg, $status], array_values($v)));
            if ($ok !== false && $bg !== $oldBg && strpos($oldBg, 'uploads/newsletter/') === 0 && strpos($oldBg, '..') === false) {
                @unlink(dirname(__DIR__) . '/' . $oldBg);
            }
            sb_flash($ok !== false ? 'success' : 'danger', $ok !== false ? 'Newsletter box of the ' . strtolower($SB_NL_PAGES[$page]) . ' saved.' : 'The newsletter box could not be saved. Did you run nexora_home_texts.sql?');
            sb_back($back . ($back !== '' ? '&' : '') . 'nl=' . $page);

        /* ----- result messages (shared by both pages) ----- */
        case 'nl_messages':
            $fail = false;
            foreach (array_keys($SB_NL_MESSAGES) as $i => $key) {
                $v = [];
                foreach (array_keys($SB_LANGS) as $l) $v[$l] = sb_cut($_POST['msg'][$key][$l] ?? '', 255);
                if ($v['en'] === '') continue;
                $ok = sb_exec($conn, "INSERT INTO newsletter_messages (msg_key, sort_order, text_en, text_bn, text_fr, text_es, text_ru) VALUES (?, ?, ?, ?, ?, ?, ?)
                                      ON DUPLICATE KEY UPDATE text_en = VALUES(text_en), text_bn = VALUES(text_bn), text_fr = VALUES(text_fr), text_es = VALUES(text_es), text_ru = VALUES(text_ru)",
                              'sisssss', [$key, $i + 1, $v['en'], $v['bn'], $v['fr'], $v['es'], $v['ru']]);
                if ($ok === false) $fail = true;
            }
            sb_flash($fail ? 'danger' : 'success', $fail ? 'Some messages could not be saved. Did you run nexora_home_texts.sql?' : 'Newsletter messages saved.');
            sb_back($back . ($back !== '' ? '&' : '') . 'nl=messages');

        default:
            sb_flash('danger', 'Unknown action.');
            sb_back($back);
    }
}

/* ---------- CSV download (the current filters, every page) ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    $where = sb_where($sbFilters, $types, $params);
    $rows = sb_rows($conn, "SELECT email, source_page, status, subscribed_at, updated_at FROM newsletter_subscribers" . $where . " ORDER BY id DESC", $types, $params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="newsletter-subscribers-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Email', 'Source', 'Status', 'Subscribed at', 'Last change']);
    foreach ($rows as $r) {
        $line = [$r['email'], sb_source_label($r['source_page']), $r['status'], $r['subscribed_at'], $r['updated_at']];
        /* Spreadsheet apps run cells that start with = + - @ as formulas. */
        foreach ($line as &$cell) if (preg_match('/^[=+\-@]/', (string)$cell)) $cell = "'" . $cell;
        unset($cell);
        fputcsv($out, $line);
    }
    fclose($out);
    exit();
}

/* ---------- Load ---------- */
$sbFlash = $_SESSION['sb_flash'] ?? null;
unset($_SESSION['sb_flash']);

$sbDbError = '';
if (!@mysqli_query($conn, "SELECT 1 FROM newsletter_subscribers LIMIT 1")) {
    $sbDbError = 'The table newsletter_subscribers was not found in the database.';
}

$sbAll = 0;
$sbStatusCount = ['' => 0, 'active' => 0, 'unsubscribed' => 0];
$sbSourceList = [];
$sbRows = [];
$sbTotal = 0;
$sbPages = 1;

if ($sbDbError === '') {
    $r = sb_rows($conn, "SELECT COUNT(*) AS n FROM newsletter_subscribers");
    $sbAll = (int)($r[0]['n'] ?? 0);

    /* Tab counts follow the source and search filters. */
    $where = sb_where($sbFilters, $types, $params, 'status');
    foreach (sb_rows($conn, "SELECT status, COUNT(*) AS n FROM newsletter_subscribers" . $where . " GROUP BY status", $types, $params) as $r) {
        $key = array_search($r['status'], $SB_STATUSES, true);
        if ($key !== false) $sbStatusCount[$key] = (int)$r['n'];
        $sbStatusCount[''] += (int)$r['n'];
    }

    /* Pages people subscribed from (the known ones first, then anything else saved in the table). */
    $sbSourceList = $SB_SOURCES;
    foreach (sb_rows($conn, "SELECT DISTINCT source_page FROM newsletter_subscribers ORDER BY source_page") as $r) {
        $s = (string)$r['source_page'];
        if ($s !== '' && !isset($sbSourceList[$s])) $sbSourceList[$s] = sb_source_label($s);
    }

    $where = sb_where($sbFilters, $types, $params);
    $r = sb_rows($conn, "SELECT COUNT(*) AS n FROM newsletter_subscribers" . $where, $types, $params);
    $sbTotal = (int)($r[0]['n'] ?? 0);
    $sbPages = max(1, (int)ceil($sbTotal / $SB_PER_PAGE));
    if ($sbFilters['page'] > $sbPages) $sbFilters['page'] = $sbPages;
    $offset = ($sbFilters['page'] - 1) * $SB_PER_PAGE;
    $sbRows = sb_rows($conn, "SELECT id, email, source_page, status, subscribed_at, updated_at FROM newsletter_subscribers" . $where . " ORDER BY id DESC LIMIT " . (int)$SB_PER_PAGE . " OFFSET " . (int)$offset, $types, $params);
}

$sbNl = [];
foreach (sb_rows($conn, "SELECT * FROM newsletter_settings") as $r) $sbNl[$r['page_key']] = $r;
$sbNlMsg = [];
foreach (sb_rows($conn, "SELECT * FROM newsletter_messages") as $r) $sbNlMsg[$r['msg_key']] = $r;
$sbNlReady = (bool)@mysqli_query($conn, "SELECT 1 FROM newsletter_settings LIMIT 1");
$sbNlOpen = (string)($_GET['nl'] ?? '');

$sbQuery = sb_query($sbFilters);
$sbFrom = $sbTotal ? ($sbFilters['page'] - 1) * $SB_PER_PAGE + 1 : 0;
$sbTo = min($sbTotal, $sbFilters['page'] * $SB_PER_PAGE);
$sbFiltered = $sbFilters['source'] !== '' || $sbFilters['q'] !== '' || $sbFilters['status'] !== '';
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Subscribers</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">

  <style>
/* ===== Subscribers admin (sb-*): same look as the notice admin pages ===== */
.main-panel .content-wrapper {
    padding-left: 14px !important;
    padding-right: 14px !important;
}

.sb {
    --ink: #1c2230;
    --slate: #5d6677;
    --rule: #dde2ea;
    --board: #eef1f5;
    --paper: #fff;
    --maroon: #890c25;
    --maroon-ink: #6c0a1d;
    --on: #1f7a4d;
    --off: #8a93a3;
    --danger: #b42318;
    --serif: Georgia, "Times New Roman", Times, serif;
    max-width: 1240px;
    margin: 0 auto;
    color: var(--ink);
    font-size: 14.5px;
}

.sb *,
.sb *::before,
.sb *::after {
    box-sizing: border-box;
}

.sb :focus-visible {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
}

.sb [hidden] {
    display: none !important;
}

.sb-visually-hidden {
    position: absolute !important;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}

/* Page header */
.sb-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    flex-wrap: wrap;
    padding: 6px 2px 22px;
    border-bottom: 1px solid var(--rule);
    margin-bottom: 22px;
}

.sb-head h1 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 34px;
    line-height: 1.15;
    margin: 0 0 8px;
    letter-spacing: -.01em;
}

.sb-head p {
    margin: 0;
    color: var(--slate);
    max-width: 62ch;
    line-height: 1.55;
}

/* Buttons */
.sb-btn {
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
    background: none;
    transition: background-color .15s ease, border-color .15s ease, color .15s ease;
}

.sb-btn.ghost {
    background: var(--paper);
    color: var(--ink);
    border-color: var(--rule);
}

.sb-btn.ghost:hover {
    border-color: #b9c1cd;
    color: var(--ink);
    text-decoration: none;
}

.sb-btn.soft {
    background: #e8f4ed;
    color: var(--on);
    border-color: #bfe0cc;
}

.sb-btn.soft:hover {
    background: #dcefe3;
}

.sb-btn.quiet {
    color: var(--slate);
    padding: 0 10px;
}

.sb-btn.quiet:hover {
    color: var(--ink);
    background: var(--board);
}

.sb-btn.quiet.danger {
    background: transparent;
    color: var(--danger);
}

.sb-btn.quiet.danger:hover {
    background: #fdf3f2;
}

.sb-btn.danger {
    background: var(--danger);
    color: #fff;
}

.sb-btn.danger:hover {
    background: #912018;
}

.sb-btn.small {
    height: 34px;
    padding: 0 12px;
    font-size: 13px;
}

.sb-filebar {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 10px;
}

.sb-field .sb-filebar .sb-btn,
.sb-filebar .sb-btn {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 38px;
    min-height: 38px;
    margin: 0 !important;
    padding: 0 16px;
    box-sizing: border-box;
    flex: 0 0 auto;
    font-size: 13px;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
    background: var(--paper);
    border: 1px solid var(--rule);
    color: var(--ink);
    border-radius: 8px;
    cursor: pointer;
}

.sb-filebar .sb-btn:hover {
    border-color: #b9c1cd;
    background: var(--board);
}

.sb-filebar .sb-btn i {
    font-size: 13px;
    line-height: 1;
}

.sb-icon {
    width: 34px;
    height: 34px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    border: 1px solid var(--rule);
    background: var(--paper);
    color: var(--slate);
    cursor: pointer;
}

.sb-icon.del:hover {
    color: var(--danger);
    border-color: #f1b6b0;
}

/* Messages */
.sb-flash {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    border-radius: 8px;
    padding: 12px 14px;
    margin: 0 0 20px;
    font-weight: 600;
    border: 1px solid;
}

.sb-flash.ok {
    background: #f0f8f3;
    border-color: #b7dfc6;
    color: #17573a;
}

.sb-flash.err {
    background: #fdf3f2;
    border-color: #f3c3bd;
    color: #912018;
}

.sb-flash button {
    margin-left: auto;
    border: 0;
    background: transparent;
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    color: inherit;
}

/* Folder tabs + filters */
.sb-folder {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 14px;
    flex-wrap: wrap;
}

.sb-tabs {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
}

.sb-tab {
    position: relative;
    bottom: -1px;
    border: 1px solid var(--rule);
    border-bottom: 0;
    background: var(--board);
    color: var(--slate);
    border-radius: 10px 10px 0 0;
    padding: 10px 16px 11px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
}

.sb-tab:hover {
    color: var(--ink);
    text-decoration: none;
}

.sb-tab::before {
    content: "";
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #9aa3b2;
}

.sb-tab[data-status="active"]::before {
    background: var(--on);
}

.sb-tab[data-status="unsubscribed"]::before {
    background: transparent;
    border: 1.5px solid var(--off);
}

.sb-tab span {
    font-size: 12px;
    color: var(--slate);
    background: #fff;
    border: 1px solid var(--rule);
    border-radius: 999px;
    padding: 0 7px;
    line-height: 18px;
    font-variant-numeric: tabular-nums;
}

.sb-tab.active {
    background: var(--paper);
    color: var(--ink);
    z-index: 1;
}

.sb-filter {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
    margin-bottom: 8px;
}

.sb-select {
    height: 40px;
    border: 1px solid var(--rule);
    border-radius: 8px;
    padding: 0 10px;
    background: #fff;
    color: var(--ink);
    font-size: 14px;
}

.sb-search {
    position: relative;
}

.sb-search i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #98a1b0;
    font-size: 13px;
    pointer-events: none;
}

.sb-search input {
    height: 40px;
    width: min(300px, 70vw);
    border: 1px solid var(--rule);
    border-radius: 8px;
    padding: 0 12px 0 34px;
    background: #fff;
    color: var(--ink);
    font-size: 14px;
}

.sb-select:focus,
.sb-search input:focus {
    outline: none;
    border-color: var(--maroon);
    box-shadow: 0 0 0 3px rgba(137, 12, 37, .10);
}

.sb-go {
    height: 40px;
}

.sb-board {
    background: var(--paper);
    border: 1px solid var(--rule);
    border-radius: 0 12px 12px 12px;
    padding: 6px 22px 18px;
}

/* Selection bar */
.sb-bar {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 52px;
    padding: 8px 0;
    border-bottom: 1px solid var(--rule);
    flex-wrap: wrap;
}

.sb-bar.picking {
    background: #fbf6f7;
    margin: 0 -22px;
    padding: 8px 22px;
    border-bottom-color: #efd6dc;
}

.sb-bar-info {
    color: var(--slate);
    font-size: 13.5px;
    font-variant-numeric: tabular-nums;
}

.sb-bar-count {
    font-weight: 700;
    color: var(--maroon);
}

.sb-bar-actions {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
    margin-left: auto;
}

.sb-bar-actions .sb-btn {
    height: 36px;
    font-size: 13.5px;
}

.sb-check {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    margin: 0;
    cursor: pointer;
}

.sb-check input {
    width: 17px;
    height: 17px;
    margin: 0;
    accent-color: var(--maroon);
    cursor: pointer;
}

/* Subscriber table */
.sb-table {
    width: 100%;
    border-collapse: collapse;
}

.sb-table th {
    font-size: 12.5px;
    font-weight: 700;
    color: var(--slate);
    text-align: left;
    padding: 12px 10px;
    border-bottom: 1px solid var(--rule);
    white-space: nowrap;
}

.sb-table td {
    padding: 12px 10px;
    border-bottom: 1px solid #edf0f4;
    vertical-align: middle;
}

.sb-table tbody tr:last-child td {
    border-bottom: 0;
}

.sb-table tbody tr:hover {
    background: #fafbfc;
}

.sb-table tr.is-picked {
    background: #fbf6f7;
}

.sb-table .c-check {
    width: 40px;
    padding-left: 0;
}

.sb-table .c-actions {
    width: 1%;
    white-space: nowrap;
    text-align: right;
    padding-right: 0;
}

.sb-who {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.sb-avatar {
    flex: none;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: #f8e9ec;
    color: var(--maroon);
    font-family: var(--serif);
    font-size: 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.is-off .sb-avatar {
    background: var(--board);
    color: var(--off);
}

.sb-email {
    color: var(--ink);
    font-weight: 700;
    text-decoration: none;
    overflow-wrap: anywhere;
}

.sb-email:hover {
    color: var(--maroon);
    text-decoration: underline;
}

.is-off .sb-email {
    color: var(--slate);
    font-weight: 600;
}

.sb-source {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: var(--slate);
    font-weight: 600;
    font-size: 13.5px;
    white-space: nowrap;
}

.sb-source i {
    font-size: 12px;
    color: #98a1b0;
}

.c-date {
    color: var(--slate);
    font-size: 13.5px;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.sb-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    font-weight: 700;
    font-size: 13px;
}

.sb-status::before {
    content: "";
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.sb-status.on {
    color: var(--on);
}

.sb-status.on::before {
    background: var(--on);
}

.sb-status.off {
    color: var(--off);
}

.sb-status.off::before {
    border: 1.5px solid var(--off);
}

.c-status small {
    display: block;
    color: #98a1b0;
    font-size: 12px;
    margin-top: 2px;
    white-space: nowrap;
}

.sb-inline {
    display: inline;
    margin: 0;
}

.sb-muted {
    color: #98a1b0;
}

/* Empty states */
.sb-empty {
    padding: 46px 10px 40px;
    text-align: center;
    color: var(--slate);
    line-height: 1.6;
}

.sb-empty i {
    display: block;
    font-size: 26px;
    color: #b6bdc9;
    margin-bottom: 12px;
}

.sb-empty b {
    display: block;
    color: var(--ink);
    font-size: 16px;
    margin-bottom: 4px;
}

.sb-empty a {
    color: var(--maroon);
    font-weight: 700;
}

/* Pagination */
.sb-pages {
    display: flex;
    justify-content: flex-end;
    gap: 4px;
    margin-top: 14px;
    flex-wrap: wrap;
}

.sb-page {
    min-width: 36px;
    height: 36px;
    padding: 0 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    border: 1px solid var(--rule);
    color: var(--ink);
    font-weight: 700;
    font-size: 13.5px;
    text-decoration: none;
    font-variant-numeric: tabular-nums;
}

.sb-page:hover {
    border-color: #b9c1cd;
    color: var(--ink);
    text-decoration: none;
}

.sb-page.current {
    background: var(--maroon);
    border-color: var(--maroon);
    color: #fff;
}

.sb-page.gap {
    border: 0;
    color: var(--slate);
    min-width: 20px;
    padding: 0;
}

/* Delete dialog */
.sb-dialog {
    border: 0;
    border-radius: 12px;
    padding: 24px;
    width: min(460px, calc(100% - 32px));
    box-shadow: 0 24px 60px rgba(18, 22, 32, .25);
    color: var(--ink);
}

.sb-dialog::backdrop {
    background: rgba(18, 22, 32, .42);
}

.sb-dialog h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 22px;
    margin: 0 0 8px;
}

.sb-dialog p {
    color: var(--slate);
    margin: 0 0 6px;
    line-height: 1.55;
}

.sb-dialog .what {
    font-weight: 700;
    color: var(--ink);
    margin: 10px 0 14px;
    overflow-wrap: anywhere;
}

.sb-dialog-f {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 20px;
}

/* Newsletter box settings */
.sb-panel {
    background: var(--paper);
    border: 1px solid var(--rule);
    border-radius: 12px;
    margin: 0 0 24px;
}

.sb-panel > summary {
    list-style: none;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 20px;
    font-weight: 700;
}

.sb-panel > summary::-webkit-details-marker {
    display: none;
}

.sb-panel > summary .hint {
    font-weight: 400;
    color: var(--slate);
    font-size: 13.5px;
}

.sb-panel > summary .chev {
    margin-left: auto;
    color: var(--slate);
    transition: transform .2s;
}

.sb-panel[open] > summary .chev {
    transform: rotate(180deg);
}

.sb-panel-body {
    border-top: 1px solid var(--rule);
    padding: 18px 20px 20px;
}

.sb-ptabs,
.sb-ltabs {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}

.sb-ptab,
.sb-ltab {
    border: 1px solid var(--rule);
    background: var(--board);
    color: var(--slate);
    border-radius: 8px;
    padding: 7px 14px;
    font-weight: 700;
    font-size: 13.5px;
    cursor: pointer;
}

.sb-ptab.on,
.sb-ltab.on {
    background: var(--maroon);
    border-color: var(--maroon);
    color: #fff;
}

.sb-ltab {
    padding: 5px 11px;
    font-size: 12.5px;
}

.sb-pane[hidden],
.sb-lpane[hidden] {
    display: none !important;
}

.sb-grid {
    display: grid;
    grid-template-columns: 300px minmax(0, 1fr);
    gap: 22px;
}

.sb-bgprev {
    height: 150px;
    border-radius: 10px;
    background: #f3f4f6 center / cover no-repeat;
    border: 1px solid var(--rule);
    display: flex;
    align-items: flex-end;
    padding: 12px;
    color: #fff;
    font-family: var(--serif);
    font-size: 18px;
    line-height: 1.2;
    text-shadow: 0 1px 3px rgba(0, 0, 0, .5);
}

.sb-field {
    margin-bottom: 12px;
}

.sb-field label {
    display: block;
    font-weight: 700;
    font-size: 13px;
    margin-bottom: 5px;
}

.sb-field input[type=text],
.sb-field textarea {
    width: 100%;
    border: 1px solid var(--rule);
    border-radius: 8px;
    padding: 9px 12px;
    font-size: 14px;
    background: #fff;
    color: var(--ink);
}

.sb-field textarea {
    min-height: 64px;
    resize: vertical;
}

.sb-field input:focus,
.sb-field textarea:focus {
    outline: none;
    border-color: var(--maroon);
    box-shadow: 0 0 0 3px rgba(137, 12, 37, .10);
}

.sb-note {
    font-size: 12.5px;
    color: var(--slate);
    margin-top: 4px;
}

.sb-msgtable {
    width: 100%;
    border-collapse: collapse;
}

.sb-msgtable th {
    font-size: 12.5px;
    color: var(--slate);
    text-align: left;
    padding: 8px;
    border-bottom: 1px solid var(--rule);
}

.sb-msgtable td {
    padding: 6px;
    vertical-align: top;
    border-bottom: 1px solid #edf0f4;
}

.sb-msgtable input {
    width: 100%;
    min-width: 150px;
    border: 1px solid var(--rule);
    border-radius: 7px;
    padding: 7px 9px;
    font-size: 13px;
}

.sb-msgtable td:first-child {
    font-weight: 700;
    font-size: 13px;
    white-space: nowrap;
    padding-top: 13px;
}

/* Responsive: settings grid & mobile subscriber cards */
@media (max-width: 860px) {
    .sb-grid {
        grid-template-columns: 1fr;
    }

    .sb-board {
        padding: 6px 14px 14px;
    }

    .sb-bar.picking {
        margin: 0 -14px;
        padding: 8px 14px;
    }

    .sb-table thead {
        display: none;
    }

    .sb-table,
    .sb-table tbody,
    .sb-table tr,
    .sb-table td {
        display: block;
        width: auto;
    }

    .sb-table tr {
        display: grid;
        grid-template-columns: 32px minmax(0, 1fr);
        column-gap: 8px;
        padding: 12px 0;
        border-bottom: 1px solid #edf0f4;
    }

    .sb-table tbody tr:last-child {
        border-bottom: 0;
    }

    .sb-table td {
        border: 0;
        padding: 2px 0;
    }

    .sb-table .c-check {
        grid-row: 1 / span 4;
        padding-top: 4px;
        width: auto;
    }

    .sb-table td[data-label] {
        display: flex;
        flex-wrap: wrap;
        column-gap: 10px;
        align-items: baseline;
        font-size: 13.5px;
    }

    .sb-table td[data-label]::before {
        content: attr(data-label);
        min-width: 80px;
        color: #98a1b0;
        font-size: 12.5px;
        font-weight: 600;
    }

    .c-status small {
        display: inline;
        margin: 0;
    }

    .sb-table .c-actions {
        grid-column: 2;
        text-align: left;
        padding-top: 8px;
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
          <div class="sb">

            <header class="sb-head">
              <div>
                <h1><i class="fa-solid fa-envelope-open-text menu-icon"></i> Newsletter subscribers</h1>
                <p>People who left their email in the newsletter box on the home page or the notice page.</p>
              </div>
              <?php if (!$sbDbError && $sbAll > 0): ?>
                <a class="sb-btn ghost" href="<?= sb_e($SB_PAGE . '?' . ($sbQuery !== '' ? sb_query($sbFilters, ['page' => 1]) . '&' : '') . 'export=csv') ?>">
                  <i class="fa-solid fa-file-arrow-down"></i> Download CSV
                </a>
              <?php endif; ?>
            </header>

            <?php if ($sbFlash): ?>
              <div class="sb-flash <?= $sbFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                <i class="fa-solid <?= $sbFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <span><?= sb_e($sbFlash['text']) ?></span>
                <button type="button" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
              </div>
            <?php endif; ?>

            <!-- Newsletter box: background, title, placeholder and button of each page, plus the messages, in 5 languages -->
            <details class="sb-panel" <?= $sbNlOpen !== '' ? 'open' : '' ?>>
              <summary>
                <i class="fa-solid fa-envelope-open-text" style="color:var(--maroon)"></i>
                Newsletter box
                <span class="hint">Background picture and texts of the newsletter box on the home page and the notice page</span>
                <i class="fa-solid fa-chevron-down chev"></i>
              </summary>
              <div class="sb-panel-body">
                <?php if (!$sbNlReady): ?>
                  <div class="sb-flash err"><i class="fa-solid fa-database"></i> <span>Run nexora_home_texts.sql in phpMyAdmin first.</span></div>
                <?php else: ?>
                <div class="sb-ptabs" role="tablist">
                  <?php $first = $sbNlOpen !== '' && ($sbNlOpen === 'messages' || isset($SB_NL_PAGES[$sbNlOpen])) ? $sbNlOpen : 'index'; ?>
                  <?php foreach ($SB_NL_PAGES as $pk => $pn): ?>
                    <button type="button" class="sb-ptab<?= $first === $pk ? ' on' : '' ?>" data-sb-ptab="<?= sb_e($pk) ?>"><?= sb_e($pn) ?></button>
                  <?php endforeach; ?>
                  <button type="button" class="sb-ptab<?= $first === 'messages' ? ' on' : '' ?>" data-sb-ptab="messages">Messages</button>
                </div>

                <?php foreach ($SB_NL_PAGES as $pk => $pn): $row = $sbNl[$pk] ?? []; $bg = trim((string)($row['bg_image'] ?? '')) ?: 'assets/images/newsletter/bg-1.jpg'; ?>
                  <form method="post" enctype="multipart/form-data" class="sb-pane" data-sb-pane="<?= sb_e($pk) ?>" <?= $first === $pk ? '' : 'hidden' ?>>
                    <?= sb_csrf_field() ?>
                    <input type="hidden" name="action" value="nl_settings">
                    <input type="hidden" name="page_key" value="<?= sb_e($pk) ?>">
                    <input type="hidden" name="back" value="<?= sb_e($sbQuery) ?>">
                    <input type="hidden" name="bg_default" value="0" data-sb-bgdefault>
                    <div class="sb-grid">
                      <div>
                        <div class="sb-field">
                          <label>Background picture</label>
                          <div class="sb-bgprev" data-sb-bgprev style="background-image:url('../<?= sb_e($bg) ?>')"><?= sb_e($row['title_en'] ?? '') ?></div>
                          <div class="sb-filebar">
                            <label class="sb-btn ghost small sb-choose"><i class="fa-solid fa-upload"></i> Choose picture
                              <input type="file" name="bg_image" accept="image/jpeg,image/png,image/webp" hidden data-sb-bgfile>
                            </label>
                            <button type="button" class="sb-btn quiet small" data-sb-bgreset data-default="../assets/images/newsletter/bg-1.jpg"><i class="fa-solid fa-rotate-left"></i> Default</button>
                          </div>
                          <div class="sb-note">JPG, PNG or WEBP, up to 5 MB. A wide picture (about 1600 × 400) looks best.</div>
                        </div>
                        <div class="sb-field">
                          <label>Show on the <?= sb_e(strtolower($pn)) ?></label>
                          <select name="nl_status" class="sb-select" style="width:100%">
                            <option value="Active"<?= ($row['status'] ?? 'Active') === 'Active' ? ' selected' : '' ?>>Shown</option>
                            <option value="Inactive"<?= ($row['status'] ?? '') === 'Inactive' ? ' selected' : '' ?>>Hidden</option>
                          </select>
                        </div>
                      </div>
                      <div>
                        <div class="sb-ltabs">
                          <?php foreach ($SB_LANGS as $lc => $ln): ?>
                            <button type="button" class="sb-ltab<?= $lc === 'en' ? ' on' : '' ?>" data-sb-ltab="<?= $lc ?>"><?= sb_e($ln) ?></button>
                          <?php endforeach; ?>
                        </div>
                        <?php foreach ($SB_LANGS as $lc => $ln): ?>
                          <div class="sb-lpane" data-sb-lpane="<?= $lc ?>" <?= $lc === 'en' ? '' : 'hidden' ?>>
                            <div class="sb-field"><label>Title (<?= sb_e($ln) ?>)<?= $lc === 'en' ? ' *' : '' ?></label>
                              <textarea name="title_<?= $lc ?>" maxlength="500"<?= $lc === 'en' ? ' required' : '' ?>><?= sb_e($row['title_' . $lc] ?? '') ?></textarea></div>
                            <div class="sb-field"><label>Email box placeholder (<?= sb_e($ln) ?>)<?= $lc === 'en' ? ' *' : '' ?></label>
                              <input type="text" name="placeholder_<?= $lc ?>" maxlength="190" value="<?= sb_e($row['placeholder_' . $lc] ?? '') ?>"<?= $lc === 'en' ? ' required' : '' ?>></div>
                            <div class="sb-field"><label>Button text (<?= sb_e($ln) ?>)<?= $lc === 'en' ? ' *' : '' ?></label>
                              <input type="text" name="button_<?= $lc ?>" maxlength="80" value="<?= sb_e($row['button_' . $lc] ?? '') ?>"<?= $lc === 'en' ? ' required' : '' ?>></div>
                          </div>
                        <?php endforeach; ?>
                        <div class="sb-note">An empty translation shows the English text.</div>
                        <div style="margin-top:14px"><button type="submit" class="sb-btn danger" style="background:var(--maroon)"><i class="fa-regular fa-floppy-disk"></i> Save <?= sb_e(strtolower($pn)) ?> box</button></div>
                      </div>
                    </div>
                  </form>
                <?php endforeach; ?>

                <form method="post" class="sb-pane" data-sb-pane="messages" <?= $first === 'messages' ? '' : 'hidden' ?>>
                  <?= sb_csrf_field() ?>
                  <input type="hidden" name="action" value="nl_messages">
                  <input type="hidden" name="back" value="<?= sb_e($sbQuery) ?>">
                  <p class="sb-note" style="margin:0 0 10px">Shown after someone presses Subscribe, on both pages.</p>
                  <div style="overflow-x:auto">
                    <table class="sb-msgtable">
                      <thead><tr><th>When</th><?php foreach ($SB_LANGS as $ln): ?><th><?= sb_e($ln) ?></th><?php endforeach; ?></tr></thead>
                      <tbody>
                        <?php foreach ($SB_NL_MESSAGES as $mk => $mn): ?>
                          <tr>
                            <td><?= sb_e($mn) ?></td>
                            <?php foreach ($SB_LANGS as $lc => $ln): ?>
                              <td><input type="text" name="msg[<?= sb_e($mk) ?>][<?= $lc ?>]" maxlength="255" value="<?= sb_e($sbNlMsg[$mk]['text_' . $lc] ?? '') ?>"<?= $lc === 'en' ? ' required' : '' ?>></td>
                            <?php endforeach; ?>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                  <div style="margin-top:14px"><button type="submit" class="sb-btn danger" style="background:var(--maroon)"><i class="fa-regular fa-floppy-disk"></i> Save messages</button></div>
                </form>
                <?php endif; ?>
              </div>
            </details>

            <?php if ($sbDbError): ?>
              <div class="sb-flash err"><i class="fa-solid fa-database"></i> <span><?= sb_e($sbDbError) ?></span></div>
            <?php else: ?>

            <!-- Status tabs and filters -->
            <div class="sb-folder">
              <nav class="sb-tabs" aria-label="Status">
                <?php foreach (['' => 'All', 'active' => 'Active', 'unsubscribed' => 'Unsubscribed'] as $key => $name): ?>
                  <a class="sb-tab<?= $sbFilters['status'] === $key ? ' active' : '' ?>" data-status="<?= $key === '' ? 'all' : $key ?>"
                     href="<?= sb_e($SB_PAGE . (($qs = sb_query($sbFilters, ['status' => $key, 'page' => 1])) !== '' ? '?' . $qs : '')) ?>"
                     <?= $sbFilters['status'] === $key ? 'aria-current="page"' : '' ?>>
                    <?= sb_e($name) ?> <span><?= (int)$sbStatusCount[$key] ?></span>
                  </a>
                <?php endforeach; ?>
              </nav>

              <form method="get" class="sb-filter" role="search" data-sb-filter>
                <?php if ($sbFilters['status'] !== ''): ?><input type="hidden" name="status" value="<?= sb_e($sbFilters['status']) ?>"><?php endif; ?>
                <label class="sb-visually-hidden" for="sbSource">Subscribed from</label>
                <select id="sbSource" name="source" class="sb-select" data-sb-autosubmit>
                  <option value="">Every page</option>
                  <?php foreach ($sbSourceList as $key => $name): ?>
                    <option value="<?= sb_e($key) ?>"<?= $sbFilters['source'] === $key ? ' selected' : '' ?>><?= sb_e($name) ?></option>
                  <?php endforeach; ?>
                </select>
                <div class="sb-search">
                  <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                  <label class="sb-visually-hidden" for="sbQ">Search by email</label>
                  <input type="search" id="sbQ" name="q" value="<?= sb_e($sbFilters['q']) ?>" placeholder="Search by email" maxlength="100" autocomplete="off">
                </div>
                <button type="submit" class="sb-btn ghost sb-go">Search</button>
              </form>
            </div>

            <section class="sb-board" aria-label="Subscribers">
              <?php if ($sbAll === 0): ?>
                <div class="sb-empty">
                  <i class="fa-regular fa-envelope-open" aria-hidden="true"></i>
                  <b>No subscribers yet</b>
                  When someone subscribes from the home page or the notice page, the email shows up here.
                </div>
              <?php elseif (!$sbRows): ?>
                <div class="sb-empty">
                  <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                  <b><?= $sbFilters['q'] !== '' ? 'No email matches "' . sb_e($sbFilters['q']) . '"' : 'Nobody in this list' ?></b>
                  Try another search or <a href="<?= sb_e($SB_PAGE) ?>">show every subscriber</a>.
                </div>
              <?php else: ?>

                <!-- Selection bar -->
                <div class="sb-bar" data-sb-bar>
                  <label class="sb-check" title="Select every subscriber on this page">
                    <input type="checkbox" data-sb-all aria-label="Select every subscriber on this page">
                  </label>
                  <span class="sb-bar-info" data-sb-info>
                    Showing <?= (int)$sbFrom ?>–<?= (int)$sbTo ?> of <?= (int)$sbTotal ?>
                  </span>
                  <span class="sb-bar-count" data-sb-count hidden></span>
                  <div class="sb-bar-actions" data-sb-actions hidden>
                    <button type="submit" form="sbBulk" name="do" value="active" class="sb-btn quiet"><i class="fa-solid fa-circle-check"></i> Mark active</button>
                    <button type="submit" form="sbBulk" name="do" value="unsubscribed" class="sb-btn quiet"><i class="fa-solid fa-circle-minus"></i> Mark unsubscribed</button>
                    <button type="button" class="sb-btn quiet danger" data-sb-delete-many><i class="fa-solid fa-trash"></i> Delete</button>
                  </div>
                </div>

                <table class="sb-table">
                  <thead>
                    <tr>
                      <th class="c-check"><span class="sb-visually-hidden">Select</span></th>
                      <th>Email</th>
                      <th>Subscribed from</th>
                      <th>Subscribed on</th>
                      <th>Status</th>
                      <th class="c-actions"><span class="sb-visually-hidden">Actions</span></th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($sbRows as $row):
                      $active = $row['status'] === 'Active';
                      $since = sb_date($row['subscribed_at']);
                      $changed = $row['updated_at'] !== $row['subscribed_at'] ? sb_date($row['updated_at'], 'j M Y') : '';
                      $initial = strtoupper(substr((string)$row['email'], 0, 1));
                    ?>
                      <tr class="<?= $active ? '' : 'is-off' ?>" data-sb-row>
                        <td class="c-check">
                          <label class="sb-check">
                            <input type="checkbox" name="ids[]" value="<?= (int)$row['id'] ?>" form="sbBulk" data-sb-pick aria-label="Select <?= sb_e($row['email']) ?>">
                          </label>
                        </td>
                        <td class="c-email">
                          <div class="sb-who">
                            <span class="sb-avatar" aria-hidden="true"><?= sb_e($initial) ?></span>
                            <a href="mailto:<?= sb_e($row['email']) ?>" class="sb-email"><?= sb_e($row['email']) ?></a>
                          </div>
                        </td>
                        <td class="c-source" data-label="From">
                          <span class="sb-source s-<?= sb_e($row['source_page']) ?>">
                            <i class="fa-solid <?= $row['source_page'] === 'notice_details' ? 'fa-bullhorn' : ($row['source_page'] === 'index' ? 'fa-house' : ($row['source_page'] === 'student_dashboard' ? 'fa-user-graduate' : 'fa-file-lines')) ?>" aria-hidden="true"></i>
                            <?= sb_e(sb_source_label($row['source_page'])) ?>
                          </span>
                        </td>
                        <td class="c-date" data-label="Subscribed"><?= $since !== '' ? sb_e($since) : '<span class="sb-muted">Unknown</span>' ?></td>
                        <td class="c-status" data-label="Status">
                          <span class="sb-status <?= $active ? 'on' : 'off' ?>"><?= sb_e($row['status']) ?></span>
                          <?php if ($changed !== ''): ?><small>changed <?= sb_e($changed) ?></small><?php endif; ?>
                        </td>
                        <td class="c-actions">
                          <form method="post" class="sb-inline">
                            <?= sb_csrf_field() ?>
                            <input type="hidden" name="action" value="status">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <input type="hidden" name="back" value="<?= sb_e($sbQuery) ?>">
                            <input type="hidden" name="status" value="<?= $active ? 'Unsubscribed' : 'Active' ?>">
                            <button type="submit" class="sb-btn small <?= $active ? 'ghost' : 'soft' ?>"><?= $active ? 'Unsubscribe' : 'Reactivate' ?></button>
                          </form>
                          <button type="button" class="sb-icon del" title="Delete" aria-label="Delete <?= sb_e($row['email']) ?>"
                                  data-sb-delete="<?= (int)$row['id'] ?>" data-sb-email="<?= sb_e($row['email']) ?>"><i class="fa-solid fa-trash"></i></button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>

                <?php if ($sbPages > 1): ?>
                  <nav class="sb-pages" aria-label="Pages">
                    <?php
                      $p = $sbFilters['page'];
                      $link = function ($n) use ($sbFilters, $SB_PAGE) { $qs = sb_query($sbFilters, ['page' => $n]); return sb_e($SB_PAGE . ($qs !== '' ? '?' . $qs : '')); };
                      $show = array_unique(array_filter([1, $p - 1, $p, $p + 1, $sbPages], function ($n) use ($sbPages) { return $n >= 1 && $n <= $sbPages; }));
                      sort($show);
                    ?>
                    <?php if ($p > 1): ?><a class="sb-page" href="<?= $link($p - 1) ?>" aria-label="Previous page"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
                    <?php $last = 0; foreach ($show as $n): ?>
                      <?php if ($n - $last > 1): ?><span class="sb-page gap">…</span><?php endif; ?>
                      <?php if ($n === $p): ?>
                        <span class="sb-page current" aria-current="page"><?= $n ?></span>
                      <?php else: ?>
                        <a class="sb-page" href="<?= $link($n) ?>"><?= $n ?></a>
                      <?php endif; ?>
                    <?php $last = $n; endforeach; ?>
                    <?php if ($p < $sbPages): ?><a class="sb-page" href="<?= $link($p + 1) ?>" aria-label="Next page"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
                  </nav>
                <?php endif; ?>

              <?php endif; ?>
            </section>

            <!-- Forms used by the selection bar and the delete dialog -->
            <form method="post" id="sbBulk">
              <?= sb_csrf_field() ?>
              <input type="hidden" name="action" value="bulk">
              <input type="hidden" name="back" value="<?= sb_e($sbQuery) ?>">
            </form>
            <form method="post" id="sbDeleteOne">
              <?= sb_csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="">
              <input type="hidden" name="back" value="<?= sb_e($sbQuery) ?>">
            </form>

            <dialog class="sb-dialog" id="sbConfirm" aria-labelledby="sbConfirmTitle">
              <h2 id="sbConfirmTitle">Delete subscriber?</h2>
              <p class="what" data-sb-what></p>
              <p>The email is removed from the list for good. To stop sending mail but keep the record, use Unsubscribe instead.</p>
              <div class="sb-dialog-f">
                <button type="button" class="sb-btn quiet" data-sb-cancel>Cancel</button>
                <button type="button" class="sb-btn danger" data-sb-ok><i class="fa-solid fa-trash"></i> Delete</button>
              </div>
            </dialog>

            <?php endif; ?>
          </div>
        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div><!-- /.page-body-wrapper -->
  </div><!-- /.container-scroller -->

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
    /* Newsletter box: page tabs, language tabs, picture preview */
    (function () {
      document.querySelectorAll("[data-sb-ptab]").forEach(function (b) {
        b.addEventListener("click", function () {
          document.querySelectorAll("[data-sb-ptab]").forEach(function (x) { x.classList.toggle("on", x === b); });
          document.querySelectorAll("[data-sb-pane]").forEach(function (p) { p.hidden = p.dataset.sbPane !== b.dataset.sbPtab; });
        });
      });
      document.querySelectorAll("[data-sb-pane]").forEach(function (pane) {
        pane.querySelectorAll("[data-sb-ltab]").forEach(function (b) {
          b.addEventListener("click", function () {
            pane.querySelectorAll("[data-sb-ltab]").forEach(function (x) { x.classList.toggle("on", x === b); });
            pane.querySelectorAll("[data-sb-lpane]").forEach(function (p) { p.hidden = p.dataset.sbLpane !== b.dataset.sbLtab; });
          });
        });
        var file = pane.querySelector("[data-sb-bgfile]"), prev = pane.querySelector("[data-sb-bgprev]"),
            reset = pane.querySelector("[data-sb-bgreset]"), def = pane.querySelector("[data-sb-bgdefault]");
        if (file && prev) file.addEventListener("change", function () {
          var f = file.files[0]; if (!f) return;
          if (f.size > 5 * 1024 * 1024) { alert("The picture must be 5 MB or smaller."); file.value = ""; return; }
          var r = new FileReader(); r.onload = function (e) { prev.style.backgroundImage = "url('" + e.target.result + "')"; def.value = "0"; }; r.readAsDataURL(f);
        });
        if (reset) reset.addEventListener("click", function () {
          file.value = ""; def.value = "1"; prev.style.backgroundImage = "url('" + reset.dataset.default + "')";
        });
        /* An English field left empty in a hidden tab would block the save without showing why. */
        pane.addEventListener("invalid", function (e) {
          var lp = e.target.closest("[data-sb-lpane]");
          if (lp && lp.hidden) { var t = pane.querySelector('[data-sb-ltab="' + lp.dataset.sbLpane + '"]'); if (t) t.click(); }
        }, true);
      });
    })();
  </script>

  <?php if (!$sbDbError): ?>
  <script>
    /* Subscribers: selection bar, delete dialog, filters */
    (function () {
      "use strict";

      const send = f => (typeof f.requestSubmit === "function" ? f.requestSubmit() : f.submit());
      /* Choosing a page in the filter shows the list at once. */
      document.querySelectorAll("[data-sb-autosubmit]").forEach(el => el.addEventListener("change", () => send(el.form)));
      /* Empty filters stay out of the address. */
      document.querySelectorAll("[data-sb-filter]").forEach(f => f.addEventListener("submit", () => {
        Array.from(f.elements).forEach(el => { if (el.name && el.value === "") el.disabled = true; });
      }));
      /* Clearing the search box (the small x) shows every email again. */
      const search = document.getElementById("sbQ");
      if (search) search.addEventListener("search", () => { if (search.value === "" && search.defaultValue !== "") send(search.form); });

      const bulk = document.getElementById("sbBulk");
      const one = document.getElementById("sbDeleteOne");
      const dialog = document.getElementById("sbConfirm");
      const all = document.querySelector("[data-sb-all]");
      const picks = Array.from(document.querySelectorAll("[data-sb-pick]"));
      const bar = document.querySelector("[data-sb-bar]");
      const info = document.querySelector("[data-sb-info]");
      const count = document.querySelector("[data-sb-count]");
      const actions = document.querySelector("[data-sb-actions]");

      /* ---------- selection ---------- */
      function sync() {
        const n = picks.filter(p => p.checked).length;
        picks.forEach(p => p.closest("tr").classList.toggle("is-picked", p.checked));
        if (all) {
          all.checked = n > 0 && n === picks.length;
          all.indeterminate = n > 0 && n < picks.length;
        }
        if (!bar) return;
        bar.classList.toggle("picking", n > 0);
        info.hidden = n > 0;
        count.hidden = actions.hidden = n === 0;
        count.textContent = n === 1 ? "1 selected" : n + " selected";
      }
      if (all) all.addEventListener("change", () => { picks.forEach(p => { p.checked = all.checked; }); sync(); });
      picks.forEach(p => p.addEventListener("change", sync));
      /* Back/forward can bring the page back with boxes still ticked. */
      window.addEventListener("pageshow", sync);
      sync();

      /* ---------- delete dialog ---------- */
      if (!dialog) return;
      const title = dialog.querySelector("h2");
      const what = dialog.querySelector("[data-sb-what]");
      const ok = dialog.querySelector("[data-sb-ok]");
      let run = null;

      function ask(heading, text, action, opener) {
        title.textContent = heading;
        what.textContent = text;
        run = action;
        dialog.returnFocusTo = opener;
        if (typeof dialog.showModal === "function") {
          dialog.showModal();
          dialog.querySelector("[data-sb-cancel]").focus();
        } else if (window.confirm(heading + "\n" + text)) {
          action();
        }
      }
      ok.addEventListener("click", () => {
        ok.disabled = true;
        if (run) run();
      });
      dialog.querySelector("[data-sb-cancel]").addEventListener("click", () => dialog.close());
      dialog.addEventListener("click", e => { if (e.target === dialog) dialog.close(); });
      dialog.addEventListener("close", () => {
        ok.disabled = false;
        if (dialog.returnFocusTo) dialog.returnFocusTo.focus();
      });

      document.querySelectorAll("[data-sb-delete]").forEach(btn => btn.addEventListener("click", () => {
        ask("Delete subscriber?", btn.dataset.sbEmail, () => {
          one.elements.id.value = btn.dataset.sbDelete;
          one.submit();
        }, btn);
      }));

      const many = document.querySelector("[data-sb-delete-many]");
      if (many) many.addEventListener("click", () => {
        const chosen = picks.filter(p => p.checked);
        if (!chosen.length) return;
        const emails = chosen.map(p => p.closest("tr").querySelector(".sb-email").textContent.trim());
        const text = emails.length <= 3 ? emails.join(", ") : emails.slice(0, 3).join(", ") + " and " + (emails.length - 3) + " more";
        ask(chosen.length === 1 ? "Delete 1 subscriber?" : "Delete " + chosen.length + " subscribers?", text, () => {
          const field = document.createElement("input");
          field.type = "hidden";
          field.name = "do";
          field.value = "delete";
          bulk.appendChild(field);
          bulk.submit();
        }, many);
      });
    })();
  </script>
  <?php endif; ?>
</body>

</html>