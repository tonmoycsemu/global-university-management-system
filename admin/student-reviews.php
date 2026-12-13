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

/* Student reviews */
$SR_PAGE = 'student-reviews.php';
$SR_PER_PAGE = 20;

/* ---------- Helpers ---------- */
function sr_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function sr_csrf()
{
    if (empty($_SESSION['sr_csrf'])) $_SESSION['sr_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['sr_csrf'];
}

function sr_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . sr_e(sr_csrf()) . '">';
}

function sr_flash($type, $text)
{
    $_SESSION['sr_flash'] = ['type' => $type, 'text' => $text];
}

function sr_back($query = '')
{
    global $SR_PAGE;
    header('Location: ' . $SR_PAGE . ($query !== '' ? '?' . $query : ''));
    exit();
}

function sr_rows($conn, $sql, $types = '', array $params = [])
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
function sr_exec($conn, $sql, $types = '', array $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    $ok = mysqli_stmt_execute($stmt);
    $count = $ok ? mysqli_stmt_affected_rows($stmt) : false;
    mysqli_stmt_close($stmt);
    return $count;
}

function sr_cut($text, $max)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string)$text));
    if (!function_exists('mb_strlen')) return strlen($text) > $max ? substr($text, 0, $max) . '…' : $text;
    return mb_strlen($text, 'UTF-8') > $max ? rtrim(mb_substr($text, 0, $max, 'UTF-8')) . '…' : $text;
}

/* Up to two initials from the name (works for any language). */
function sr_initials($name)
{
    $parts = preg_split('/\s+/u', trim((string)$name), -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) $out .= function_exists('mb_substr') ? mb_substr($p, 0, 1, 'UTF-8') : substr($p, 0, 1);
    if ($out === '') return '?';
    return function_exists('mb_strtoupper') ? mb_strtoupper($out, 'UTF-8') : strtoupper($out);
}

function sr_full_date($value)
{
    $time = strtotime((string)$value);
    return $time ? date('j M Y, g:i A', $time) : (string)$value;
}

/* Short date for the list. The day checks come from MySQL so they match the stored time. */
function sr_short_date(array $row)
{
    $time = strtotime((string)$row['submitted_at']);
    if (!$time) return '';
    if ((int)$row['is_today']) return date('g:i A', $time);
    if ((int)$row['is_yesterday']) return 'Yesterday';
    return (int)$row['this_year'] ? date('j M', $time) : date('j M Y', $time);
}

function sr_reply_subject($subject)
{
    $subject = trim((string)$subject);
    return $subject !== '' ? 'Re: ' . $subject : 'Your message to Nexora University';
}

/* Opens a Gmail reply in a new tab, with the student's message quoted below. */
function sr_gmail(array $row)
{
    $email = trim((string)$row['student_email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return '';
    $quote = sr_cut_lines((string)$row['message'], 1500);
    $body = "\n\n\nOn " . sr_full_date($row['submitted_at']) . ', ' . trim((string)$row['student_name']) . " wrote:\n> "
        . str_replace("\n", "\n> ", $quote);
    return 'https://mail.google.com/mail/?' . http_build_query([
        'view' => 'cm',
        'fs' => 1,
        'to' => $email,
        'su' => sr_reply_subject($row['subject']),
        'body' => $body,
    ], '', '&', PHP_QUERY_RFC3986);
}

/* Keeps line breaks, trims very long text so the link stays short enough for the browser. */
function sr_cut_lines($text, $max)
{
    $text = trim(str_replace(["\r\n", "\r"], "\n", (string)$text));
    if (!function_exists('mb_strlen')) return strlen($text) > $max ? substr($text, 0, $max) . '...' : $text;
    return mb_strlen($text, 'UTF-8') > $max ? rtrim(mb_substr($text, 0, $max, 'UTF-8')) . '...' : $text;
}

/* Filters from a query array; anything unknown is dropped. */
function sr_filters(array $in)
{
    $q = trim((string)($in['q'] ?? ''));
    return [
        'q' => function_exists('mb_substr') ? mb_substr($q, 0, 100, 'UTF-8') : substr($q, 0, 100),
        'page' => max(1, (int)($in['page'] ?? 1)),
    ];
}

function sr_query(array $f, array $change = [])
{
    $f = array_merge($f, $change);
    $out = [];
    if ((string)$f['q'] !== '') $out['q'] = $f['q'];
    if ((int)$f['page'] > 1) $out['page'] = (int)$f['page'];
    if (!empty($f['id'])) $out['id'] = (int)$f['id'];
    return http_build_query($out);
}

function sr_where(array $f, &$types, &$params)
{
    $types = '';
    $params = [];
    if ($f['q'] === '') return '';
    $like = '%' . addcslashes($f['q'], '\\%_') . '%';
    $types = 'ssss';
    $params = [$like, $like, $like, $like];
    return ' WHERE (student_name LIKE ? OR student_email LIKE ? OR subject LIKE ? OR message LIKE ?)';
}

$srFilters = sr_filters($_GET);

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    parse_str((string)($_POST['back'] ?? ''), $backIn);
    $back = sr_query(sr_filters(is_array($backIn) ? $backIn : []));
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(sr_csrf(), $_POST['csrf'])) {
        sr_flash('danger', 'Your session expired. Please try again.');
        sr_back($back);
    }
    $action = (string)($_POST['action'] ?? '');

    switch ($action) {
        /* ----- delete one review ----- */
        case 'delete':
            $id = (int)($_POST['id'] ?? 0);
            $row = $id > 0 ? sr_rows($conn, "SELECT student_name, subject FROM student_reviews WHERE id = ?", 'i', [$id]) : [];
            $ok = $row ? sr_exec($conn, "DELETE FROM student_reviews WHERE id = ? LIMIT 1", 'i', [$id]) : false;
            sr_flash($ok ? 'success' : 'danger', $ok
                ? 'The review from ' . $row[0]['student_name'] . ' was deleted.'
                : 'The review could not be deleted. It may already be gone.');
            sr_back($back);

        /* ----- delete the selected reviews ----- */
        case 'bulk_delete':
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), function ($v) { return $v > 0; })));
            if (!$ids) {
                sr_flash('danger', 'Select at least one review first.');
                sr_back($back);
            }
            $ids = array_slice($ids, 0, 1000);
            $in = implode(', ', array_fill(0, count($ids), '?'));
            $ok = sr_exec($conn, "DELETE FROM student_reviews WHERE id IN ($in)", str_repeat('i', count($ids)), $ids);
            sr_flash($ok !== false ? 'success' : 'danger', $ok !== false
                ? ($ok === 1 ? '1 review deleted.' : $ok . ' reviews deleted.')
                : 'The reviews could not be deleted. Try again.');
            sr_back($back);

        default:
            sr_flash('danger', 'Unknown action.');
            sr_back($back);
    }
}

/* ---------- Load ---------- */
$srFlash = $_SESSION['sr_flash'] ?? null;
unset($_SESSION['sr_flash']);

$srDbError = '';
if (!@mysqli_query($conn, "SELECT 1 FROM student_reviews LIMIT 1")) {
    $srDbError = 'The table student_reviews was not found in the database.';
}

$srAll = 0;
$srTotal = 0;
$srPages = 1;
$srRows = [];
$srOpen = null;
$srAsked = (int)($_GET['id'] ?? 0);
$srSameEmail = [];

if ($srDbError === '') {
    $r = sr_rows($conn, "SELECT COUNT(*) AS n FROM student_reviews");
    $srAll = (int)($r[0]['n'] ?? 0);

    $where = sr_where($srFilters, $types, $params);
    $r = sr_rows($conn, "SELECT COUNT(*) AS n FROM student_reviews" . $where, $types, $params);
    $srTotal = (int)($r[0]['n'] ?? 0);
    $srPages = max(1, (int)ceil($srTotal / $SR_PER_PAGE));
    if ($srFilters['page'] > $srPages) $srFilters['page'] = $srPages;
    $offset = ($srFilters['page'] - 1) * $SR_PER_PAGE;

    $cols = "id, student_name, student_email, subject, message, submitted_at,
             DATE(submitted_at) = CURDATE() AS is_today,
             DATE(submitted_at) = CURDATE() - INTERVAL 1 DAY AS is_yesterday,
             YEAR(submitted_at) = YEAR(CURDATE()) AS this_year";
    $srRows = sr_rows($conn, "SELECT $cols FROM student_reviews" . $where . " ORDER BY submitted_at DESC, id DESC LIMIT " . (int)$SR_PER_PAGE . " OFFSET " . (int)$offset, $types, $params);

    /* The review shown in the reader: the one asked for, or the newest in the list. */
    if ($srAsked > 0) {
        foreach ($srRows as $row) if ((int)$row['id'] === $srAsked) $srOpen = $row;
        if (!$srOpen) $srOpen = sr_rows($conn, "SELECT $cols FROM student_reviews WHERE id = ?", 'i', [$srAsked])[0] ?? null;
    }
    if (!$srOpen && $srRows) $srOpen = $srRows[0];

    /* How many reviews each email has sent (for "N messages from this email"). */
    $emails = array_values(array_unique(array_merge(array_column($srRows, 'student_email'), $srOpen ? [$srOpen['student_email']] : [])));
    if ($emails) {
        $in = implode(', ', array_fill(0, count($emails), '?'));
        foreach (sr_rows($conn, "SELECT student_email, COUNT(*) AS n FROM student_reviews WHERE student_email IN ($in) GROUP BY student_email", str_repeat('s', count($emails)), $emails) as $r) {
            $srSameEmail[strtolower($r['student_email'])] = (int)$r['n'];
        }
    }
}

$srQuery = sr_query($srFilters);
$srFrom = $srTotal ? ($srFilters['page'] - 1) * $SR_PER_PAGE + 1 : 0;
$srTo = min($srTotal, $srFilters['page'] * $SR_PER_PAGE);

/* Everything the reader needs for the reviews on this page (the page swaps them without reloading). */
$srData = [];
foreach (array_merge($srRows, $srOpen ? [$srOpen] : []) as $row) {
    $srData[(int)$row['id']] = [
        'id' => (int)$row['id'],
        'name' => (string)$row['student_name'],
        'initials' => sr_initials($row['student_name']),
        'email' => (string)$row['student_email'],
        'subject' => (string)$row['subject'],
        'message' => (string)$row['message'],
        'date' => sr_full_date($row['submitted_at']),
        'gmail' => sr_gmail($row),
        'same' => $srSameEmail[strtolower((string)$row['student_email'])] ?? 1,
        'sameLink' => $SR_PAGE . '?' . http_build_query(['q' => (string)$row['student_email']]),
        'link' => $SR_PAGE . '?' . sr_query($srFilters, ['id' => (int)$row['id']]),
    ];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Student Reviews</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Cormorant+Garamond:wght@600;700&display=swap" rel="stylesheet">

  <style>
  /* ===== Student reviews admin (sr-*): same look as the notice and subscriber pages ===== */
  .main-panel .content-wrapper {
    padding-left: 14px !important;
    padding-right: 14px !important;
  }

  .sr {
    --ink: #2a1218;
    --slate: #8a7a7f;
    --rule: #eadfd8;
    --board: #f6ece4;
    --paper: #fff;
    --maroon: #8f1a40;
    --maroon-ink: #6b0f2b;
    --danger: #b42318;
    --serif: Georgia, "Times New Roman", Times, serif;
    max-width: 1240px;
    margin: 0 auto;
    color: var(--ink);
    font-size: 14.5px;
  }

  .sr *,
  .sr *::before,
  .sr *::after {
    box-sizing: border-box;
  }

  .sr :focus-visible {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
  }

  .sr [hidden] {
    display: none !important;
  }

  .sr-visually-hidden {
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

  /* page header */
  .sr-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    flex-wrap: wrap;
    padding: 6px 2px 22px;
    border-bottom: 1px solid var(--rule);
    margin-bottom: 22px;
  }

  .sr-head h1 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 34px;
    line-height: 1.15;
    margin: 0 0 8px;
    letter-spacing: -.01em;
  }

  .sr-head p {
    margin: 0;
    color: var(--slate);
    max-width: 62ch;
    line-height: 1.55;
  }

  .sr-head .sr-total {
    color: var(--slate);
    font-size: 14px;
  }

  .sr-head .sr-total b {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 26px;
    color: var(--ink);
    margin-right: 4px;
    font-variant-numeric: tabular-nums;
  }

  /* buttons */
  .sr-btn {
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

  .sr-btn:hover {
    text-decoration: none;
  }

  .sr-btn.primary {
    background: var(--maroon);
    color: #fff;
  }

  .sr-btn.primary:hover {
    background: var(--maroon-ink);
    color: #fff;
  }

  .sr-btn.ghost {
    background: var(--paper);
    color: var(--ink);
    border-color: var(--rule);
  }

  .sr-btn.ghost:hover {
    border-color: #cdb9ad;
    color: var(--ink);
  }

  .sr-btn.quiet {
    color: var(--slate);
    padding: 0 12px;
  }

  .sr-btn.quiet:hover {
    color: var(--ink);
    background: var(--board);
  }

  .sr-btn.quiet.danger {
    background: transparent;
    color: var(--danger);
  }

  .sr-btn.quiet.danger:hover {
    background: #fdf3f2;
  }

  .sr-btn.danger {
    background: var(--danger);
    color: #fff;
  }

  .sr-btn.danger:hover {
    background: #912018;
  }

  .sr-btn.small {
    height: 36px;
    padding: 0 12px;
    font-size: 13.5px;
  }

  /* messages */
  .sr-flash {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    border-radius: 8px;
    padding: 12px 14px;
    margin: 0 0 20px;
    font-weight: 600;
    border: 1px solid;
  }

  .sr-flash.ok {
    background: #f0f8f3;
    border-color: #b7dfc6;
    color: #17573a;
  }

  .sr-flash.err {
    background: #fdf3f2;
    border-color: #f3c3bd;
    color: #912018;
  }

  .sr-flash button {
    margin-left: auto;
    border: 0;
    background: transparent;
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    color: inherit;
  }

  /* two panes: list and reader */
  .sr-box {
    background: var(--paper);
    border: 1px solid var(--rule);
    border-radius: 12px;
  }

  .sr-desk {
    display: grid;
    grid-template-columns: minmax(320px, 410px) minmax(0, 1fr);
    gap: 20px;
    align-items: start;
  }

  /* list */
  .sr-list {
    padding: 16px 0 10px;
    overflow: hidden;
  }

  .sr-search {
    position: relative;
    display: flex;
    gap: 8px;
    padding: 0 16px 12px;
  }

  .sr-search i {
    position: absolute;
    left: 28px;
    top: 13px;
    color: #a89a9e;
    font-size: 13px;
    pointer-events: none;
  }

  .sr-search input {
    flex: 1;
    min-width: 0;
    height: 36px;
    border: 1px solid var(--rule);
    border-radius: 8px;
    padding: 0 10px 0 32px;
    background: #fff;
    color: var(--ink);
    font-size: 14px;
  }

  .sr-search input:focus {
    outline: none;
    border-color: var(--maroon);
    box-shadow: 0 0 0 3px rgba(143, 26, 64, .14);
  }

  .sr-bar {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 44px;
    padding: 4px 16px 4px 12px;
    border-top: 1px solid var(--rule);
    border-bottom: 1px solid var(--rule);
  }

  .sr-bar.picking {
    background: #fdf3f6;
    border-color: #f0d6df;
  }

  .sr-bar-info {
    color: var(--slate);
    font-size: 13px;
    font-variant-numeric: tabular-nums;
  }

  .sr-bar-count {
    font-weight: 700;
    color: var(--maroon);
    font-size: 13.5px;
  }

  .sr-bar [data-sr-delete-many] {
    margin-left: auto;
  }

  .sr-check {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    margin: 0;
    cursor: pointer;
    flex: none;
  }

  .sr-check input {
    width: 16px;
    height: 16px;
    margin: 0;
    accent-color: var(--maroon);
    cursor: pointer;
  }

  .sr-items {
    list-style: none;
    margin: 0;
    padding: 0;
    max-height: calc(100vh - 330px);
    min-height: 240px;
    overflow-y: auto;
  }

  .sr-item {
    display: grid;
    grid-template-columns: 40px minmax(0, 1fr);
    align-items: start;
    border-bottom: 1px solid #f1e8e2;
    position: relative;
  }

  .sr-item .sr-check {
    margin: 12px 0 0 12px;
  }

  .sr-item-link {
    display: block;
    padding: 12px 16px 13px 4px;
    color: inherit;
    text-decoration: none;
  }

  .sr-item-link:hover {
    text-decoration: none;
    color: inherit;
  }

  .sr-item:hover {
    background: #fffdfb;
  }

  .sr-item.is-open {
    background: #fdf3f6;
  }

  .sr-item.is-open::before {
    content: "";
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 3px;
    background: var(--maroon);
  }

  .sr-item.is-picked {
    background: #fdf3f6;
  }

  .sr-item-top {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 10px;
  }

  .sr-item-name {
    font-weight: 700;
    color: var(--ink);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .sr-item-top time {
    flex: none;
    color: var(--slate);
    font-size: 12.5px;
    font-variant-numeric: tabular-nums;
  }

  .sr-item-subject {
    display: block;
    margin-top: 2px;
    font-family: var(--serif);
    font-size: 15.5px;
    color: var(--ink);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .sr-item.is-open .sr-item-subject {
    color: var(--maroon);
  }

  .sr-item-text {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    margin-top: 3px;
    color: var(--slate);
    font-size: 13px;
    line-height: 1.5;
  }

  .sr-pages {
    display: flex;
    justify-content: center;
    gap: 4px;
    padding: 12px 16px 4px;
    flex-wrap: wrap;
  }

  .sr-page {
    min-width: 34px;
    height: 34px;
    padding: 0 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    border: 1px solid var(--rule);
    color: var(--ink);
    font-weight: 700;
    font-size: 13px;
    text-decoration: none;
    font-variant-numeric: tabular-nums;
  }

  .sr-page:hover {
    border-color: #cdb9ad;
    color: var(--ink);
    text-decoration: none;
  }

  .sr-page.current {
    background: var(--maroon);
    border-color: var(--maroon);
    color: #fff;
  }

  .sr-page.gap {
    border: 0;
    color: var(--slate);
    min-width: 18px;
    padding: 0;
  }

  /* reader: reads like a letter */
  .sr-reader {
    position: sticky;
    top: 90px;
    padding: 30px 34px 26px;
    min-height: 420px;
  }

  .sr-back {
    display: none;
    align-items: center;
    gap: 8px;
    color: var(--slate);
    font-weight: 700;
    text-decoration: none;
    margin: 0 0 16px;
  }

  .sr-back:hover {
    color: var(--ink);
    text-decoration: none;
  }

  .sr-subject {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 28px;
    line-height: 1.25;
    margin: 0 0 20px;
    overflow-wrap: anywhere;
  }

  .sr-from {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 0 0 20px;
    border-bottom: 1px solid var(--rule);
  }

  .sr-from b {
    display: block;
    font-size: 15.5px;
  }

  .sr-from-line {
    display: flex;
    gap: 6px 14px;
    flex-wrap: wrap;
    margin-top: 2px;
    font-size: 13.5px;
    color: var(--slate);
  }

  .sr-from-line span {
    overflow-wrap: anywhere;
  }

  .sr-avatar {
    flex: none;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #fbeaf0;
    color: var(--maroon);
    font-family: var(--serif);
    font-size: 17px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }

  .sr-message {
    padding: 22px 0 8px;
    font-size: 15.5px;
    line-height: 1.75;
    color: #4a3a3f;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    max-width: 72ch;
  }

  .sr-same {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 10px 0 0;
    font-size: 13.5px;
    font-weight: 700;
    color: var(--maroon);
    text-decoration: none;
  }

  .sr-same:hover {
    text-decoration: underline;
    color: var(--maroon-ink);
  }

  .sr-reader-f {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    align-items: center;
    margin-top: 24px;
    padding-top: 18px;
    border-top: 1px solid var(--rule);
  }

  .sr-reader-f [data-sr-delete] {
    margin-left: auto;
  }

  /* empty states */
  .sr-empty {
    padding: 46px 16px 40px;
    text-align: center;
    color: var(--slate);
    line-height: 1.6;
  }

  .sr-empty.small {
    padding: 30px 16px;
  }

  .sr-empty i {
    display: block;
    font-size: 26px;
    color: #d9cbc2;
    margin-bottom: 12px;
  }

  .sr-empty b {
    display: block;
    color: var(--ink);
    font-size: 16px;
    margin-bottom: 4px;
  }

  .sr-empty a {
    color: var(--maroon);
    font-weight: 700;
  }

  /* delete dialog */
  .sr-dialog {
    border: 0;
    border-radius: 12px;
    padding: 24px;
    width: min(460px, calc(100% - 32px));
    box-shadow: 0 24px 60px rgba(107, 15, 43, .25);
    color: var(--ink);
  }

  .sr-dialog::backdrop {
    background: rgba(0, 0, 0, .45);
  }

  .sr-dialog h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 22px;
    margin: 0 0 8px;
  }

  .sr-dialog p {
    color: var(--slate);
    margin: 0 0 6px;
    line-height: 1.55;
  }

  .sr-dialog .what {
    font-weight: 700;
    color: var(--ink);
    margin: 10px 0 14px;
    overflow-wrap: anywhere;
  }

  .sr-dialog-f {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 20px;
  }

  /* one column: the list, or the open review with a way back */
  @media (max-width: 991px) {
    .sr-desk {
      grid-template-columns: 1fr;
    }

    .sr-items {
      max-height: none;
      min-height: 0;
    }

    .sr-reader {
      position: static;
      padding: 22px 20px;
      min-height: 0;
    }

    .sr-desk:not(.is-reading) .sr-reader {
      display: none;
    }

    .sr-desk.is-reading .sr-list {
      display: none;
    }

    .sr-back {
      display: inline-flex;
    }

    .sr-subject {
      font-size: 24px;
    }

    .sr-reader-f [data-sr-delete] {
      margin-left: 0;
    }
  }

  /* ===== Nexora theme: maroon + gold + cream, serif headings (same tokens as the curriculum pages) ===== */
  .content-wrapper {
    background: #fff !important;
  }

  .sr {
    --serif: 'Cormorant Garamond', Georgia, serif;
    --gold: #c9a46a;
    --grad-hero: linear-gradient(120deg, #5e0b27 0%, #8f1a40 55%, #b3264f 100%);
    --grad-accent: linear-gradient(135deg, #6b0f2b, #a31d49);
    font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  }

  .sr-head {
    position: relative;
    overflow: hidden;
    align-items: center;
    border: 0;
    border-radius: 26px;
    padding: 28px 30px;
    margin-bottom: 20px;
    color: #fff;
    background: repeating-linear-gradient(135deg, rgba(255, 255, 255, .045) 0 2px, transparent 2px 16px), var(--grad-hero);
    box-shadow: 0 22px 44px -20px rgba(107, 15, 43, .6);
  }

  .sr-head::before,
  .sr-head::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, .08);
    pointer-events: none;
  }

  .sr-head::before {
    width: 280px;
    height: 280px;
    right: -60px;
    top: -110px;
  }

  .sr-head::after {
    width: 180px;
    height: 180px;
    right: 150px;
    bottom: -110px;
  }

  .sr-head > * {
    position: relative;
    z-index: 1;
  }

  .sr-head h1 {
    font-weight: 700;
    font-size: 38px;
    line-height: 1.1;
    letter-spacing: 0;
    color: #fff;
  }

  .sr-head p {
    color: rgba(255, 255, 255, .84);
  }

  .sr-head .sr-total {
    color: rgba(255, 255, 255, .85);
    background: rgba(255, 255, 255, .14);
    border: 1px solid rgba(255, 255, 255, .28);
    padding: 8px 18px;
    border-radius: 999px;
  }

  .sr-head .sr-total b {
    color: #fff;
    font-weight: 700;
    font-size: 30px;
    font-variant-numeric: lining-nums tabular-nums;
    font-feature-settings: "lnum" 1;
  }

  .sr-box {
    border-radius: 22px;
    border-color: #eadfd8;
    box-shadow: 0 6px 18px -12px rgba(107, 15, 43, .18);
  }

  .sr-btn {
    border-radius: 12px;
  }

  .sr-btn.primary {
    background: var(--grad-accent);
    border-bottom: 3px solid var(--gold);
    box-shadow: 0 12px 22px -12px rgba(107, 15, 43, .7);
  }

  .sr-btn.primary:hover {
    background: var(--grad-accent);
    filter: brightness(1.07);
  }

  .sr-search input {
    border-radius: 10px;
  }

  .sr-page {
    border-radius: 10px;
  }

  .sr-item-subject {
    font-weight: 700;
    font-size: 17px;
  }

  .sr-subject,
  .sr-dialog h2 {
    font-weight: 700;
    letter-spacing: 0;
  }

  .sr-avatar {
    font-weight: 700;
  }

  .sr-dialog {
    border-radius: 26px;
    box-shadow: 0 30px 70px -20px rgba(0, 0, 0, .4);
  }

  @media (max-width: 767px) {
    .sr-head {
      padding: 22px 20px;
    }

    .sr-head h1 {
      font-size: 28px;
    }
  }

  /* ===== Hero: blush-cream gradient + gold rings + dots (Scholarship Portal look) ===== */
  .sr-head {
    color: var(--ink);
    border: 1px solid #f0dcd3;
    background: radial-gradient(circle at 100% 0, transparent 0 300px, rgba(201, 164, 106, .38) 301px 303px, transparent 304px 372px, rgba(201, 164, 106, .30) 373px 375px, transparent 376px), linear-gradient(120deg, #f6dde0 0%, #fbeeea 42%, #fdf5ef 70%, #f4e2c9 100%);
    box-shadow: 0 22px 44px -28px rgba(107, 15, 43, .35);
  }

  .sr-head::before {
    width: 230px;
    height: 230px;
    border-radius: 40px;
    right: -50px;
    bottom: -100px;
    top: auto;
    transform: rotate(32deg);
    background: linear-gradient(135deg, rgba(238, 200, 184, .6), rgba(238, 200, 184, .18));
  }

  .sr-head::after {
    width: 96px;
    height: 250px;
    right: 190px;
    top: 24px;
    bottom: auto;
    border-radius: 0;
    background: radial-gradient(circle, rgba(143, 26, 64, .2) 0 3px, transparent 3.6px) 0 0/48px 50px;
  }

  .sr-head h1 {
    color: #2a1218;
  }

  .sr-head p {
    color: #6b5a60;
  }

  .sr-head .sr-total {
    color: #6b5a60;
    background: rgba(255, 255, 255, .75);
    border: 1px solid rgba(143, 26, 64, .2);
  }

  .sr-head .sr-total b {
    color: #8f1a40;
  }

  @media (max-width: 767px) {
    .sr-head::after {
      display: none;
    }

    .sr-head::before {
      width: 170px;
      height: 170px;
      right: -60px;
      bottom: -80px;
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
          <div class="sr">

            <header class="sr-head">
              <div>
                <h1>Student reviews</h1>
                <p>Reviews and questions students send with the review form on the website. Open one to read it in full and reply by email.</p>
              </div>
              <?php if (!$srDbError && $srAll > 0): ?>
                <p class="sr-total"><b><?= (int)$srAll ?></b> <?= $srAll === 1 ? 'review' : 'reviews' ?> in total</p>
              <?php endif; ?>
            </header>

            <?php if ($srFlash): ?>
              <div class="sr-flash <?= $srFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                <i class="fa-solid <?= $srFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <span><?= sr_e($srFlash['text']) ?></span>
                <button type="button" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
              </div>
            <?php endif; ?>

            <?php if ($srDbError): ?>
              <div class="sr-flash err"><i class="fa-solid fa-database"></i> <span><?= sr_e($srDbError) ?></span></div>
            <?php elseif ($srAll === 0): ?>
              <div class="sr-box sr-empty">
                <i class="fa-regular fa-comments" aria-hidden="true"></i>
                <b>No reviews yet</b>
                When a student sends the review form on the website, the message shows up here.
              </div>
            <?php else: ?>

            <div class="sr-desk<?= $srAsked > 0 && $srOpen ? ' is-reading' : '' ?>" data-sr-desk>

              <!-- ===== List ===== -->
              <section class="sr-box sr-list" aria-label="Reviews">
                <form method="get" class="sr-search" role="search" data-sr-filter>
                  <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                  <label class="sr-visually-hidden" for="srQ">Search reviews</label>
                  <input type="search" id="srQ" name="q" value="<?= sr_e($srFilters['q']) ?>" placeholder="Search name, email, subject or text" maxlength="100" autocomplete="off">
                  <button type="submit" class="sr-btn ghost small">Search</button>
                </form>

                <div class="sr-bar" data-sr-bar>
                  <label class="sr-check" title="Select every review on this page">
                    <input type="checkbox" data-sr-all aria-label="Select every review on this page"<?= $srRows ? '' : ' disabled' ?>>
                  </label>
                  <span class="sr-bar-info" data-sr-info>
                    <?php if ($srTotal): ?>
                      <?= $srFilters['q'] !== '' ? (int)$srTotal . ' found' : 'Showing ' . (int)$srFrom . '–' . (int)$srTo . ' of ' . (int)$srTotal ?>
                    <?php else: ?>
                      Nothing found
                    <?php endif; ?>
                  </span>
                  <span class="sr-bar-count" data-sr-count hidden></span>
                  <button type="button" class="sr-btn quiet danger small" data-sr-delete-many hidden><i class="fa-solid fa-trash"></i> Delete</button>
                </div>

                <?php if (!$srRows): ?>
                  <div class="sr-empty small">
                    <b>No review matches "<?= sr_e($srFilters['q']) ?>"</b>
                    Try another word or <a href="<?= sr_e($SR_PAGE) ?>">show every review</a>.
                  </div>
                <?php else: ?>
                  <ul class="sr-items">
                    <?php foreach ($srRows as $row): $isOpen = $srOpen && (int)$srOpen['id'] === (int)$row['id']; ?>
                      <li class="sr-item<?= $isOpen ? ' is-open' : '' ?>" data-sr-item="<?= (int)$row['id'] ?>">
                        <label class="sr-check">
                          <input type="checkbox" name="ids[]" value="<?= (int)$row['id'] ?>" form="srBulk" data-sr-pick aria-label="Select the review from <?= sr_e($row['student_name']) ?>">
                        </label>
                        <a class="sr-item-link" href="<?= sr_e($srData[(int)$row['id']]['link']) ?>" data-sr-open="<?= (int)$row['id'] ?>"<?= $isOpen ? ' aria-current="true"' : '' ?>>
                          <span class="sr-item-top">
                            <span class="sr-item-name"><?= sr_e($row['student_name']) ?></span>
                            <time datetime="<?= sr_e($row['submitted_at']) ?>"><?= sr_e(sr_short_date($row)) ?></time>
                          </span>
                          <span class="sr-item-subject"><?= sr_e($row['subject'] !== '' ? $row['subject'] : 'No subject') ?></span>
                          <span class="sr-item-text"><?= sr_e(sr_cut($row['message'], 110)) ?></span>
                        </a>
                      </li>
                    <?php endforeach; ?>
                  </ul>

                  <?php if ($srPages > 1): ?>
                    <nav class="sr-pages" aria-label="Pages">
                      <?php
                        $p = $srFilters['page'];
                        $link = function ($n) use ($srFilters, $SR_PAGE) { $qs = sr_query($srFilters, ['page' => $n]); return sr_e($SR_PAGE . ($qs !== '' ? '?' . $qs : '')); };
                        $show = array_unique(array_filter([1, $p - 1, $p, $p + 1, $srPages], function ($n) use ($srPages) { return $n >= 1 && $n <= $srPages; }));
                        sort($show);
                      ?>
                      <?php if ($p > 1): ?><a class="sr-page" href="<?= $link($p - 1) ?>" aria-label="Previous page"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
                      <?php $last = 0; foreach ($show as $n): ?>
                        <?php if ($n - $last > 1): ?><span class="sr-page gap">…</span><?php endif; ?>
                        <?php if ($n === $p): ?>
                          <span class="sr-page current" aria-current="page"><?= $n ?></span>
                        <?php else: ?>
                          <a class="sr-page" href="<?= $link($n) ?>"><?= $n ?></a>
                        <?php endif; ?>
                      <?php $last = $n; endforeach; ?>
                      <?php if ($p < $srPages): ?><a class="sr-page" href="<?= $link($p + 1) ?>" aria-label="Next page"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
                    </nav>
                  <?php endif; ?>
                <?php endif; ?>
              </section>

              <!-- ===== Reader ===== -->
              <article class="sr-box sr-reader" id="sr-reader" aria-live="polite" data-sr-reader>
                <?php if ($srOpen): $o = $srData[(int)$srOpen['id']]; ?>
                  <a class="sr-back" href="<?= sr_e($SR_PAGE . ($srQuery !== '' ? '?' . $srQuery : '')) ?>" data-sr-back><i class="fa-solid fa-arrow-left"></i> All reviews</a>
                  <h2 class="sr-subject" data-f="subject"><?= sr_e($o['subject'] !== '' ? $o['subject'] : 'No subject') ?></h2>
                  <div class="sr-from">
                    <span class="sr-avatar" aria-hidden="true" data-f="initials"><?= sr_e($o['initials']) ?></span>
                    <div>
                      <b data-f="name"><?= sr_e($o['name']) ?></b>
                      <span class="sr-from-line">
                        <span data-f="email"><?= sr_e($o['email']) ?></span>
                        <time data-f="date"><?= sr_e($o['date']) ?></time>
                      </span>
                    </div>
                  </div>
                  <div class="sr-message" data-f="message"><?= sr_e($o['message']) ?></div>
                  <a class="sr-same" href="<?= sr_e($o['sameLink']) ?>" data-f="same"<?= $o['same'] > 1 ? '' : ' hidden' ?>>
                    <i class="fa-regular fa-envelope" aria-hidden="true"></i> <span><?= (int)$o['same'] ?> reviews from this email</span>
                  </a>
                  <div class="sr-reader-f">
                    <a class="sr-btn primary" href="<?= sr_e($o['gmail']) ?>" target="_blank" rel="noopener" data-f="reply"<?= $o['gmail'] !== '' ? '' : ' hidden' ?>><i class="fa-solid fa-reply"></i> Reply in Gmail</a>
                    <button type="button" class="sr-btn ghost" data-sr-copy><i class="fa-regular fa-copy"></i> <span>Copy email</span></button>
                    <button type="button" class="sr-btn quiet danger" data-sr-delete="<?= (int)$o['id'] ?>"><i class="fa-solid fa-trash"></i> Delete</button>
                  </div>
                <?php else: ?>
                  <div class="sr-empty small"><b>Nothing to read</b>Choose a review from the list.</div>
                <?php endif; ?>
              </article>
            </div>

            <!-- Forms used by the delete buttons -->
            <form method="post" id="srBulk">
              <?= sr_csrf_field() ?>
              <input type="hidden" name="action" value="bulk_delete">
              <input type="hidden" name="back" value="<?= sr_e($srQuery) ?>">
            </form>
            <form method="post" id="srDeleteOne">
              <?= sr_csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="">
              <input type="hidden" name="back" value="<?= sr_e($srQuery) ?>">
            </form>

            <dialog class="sr-dialog" id="srConfirm" aria-labelledby="srConfirmTitle">
              <h2 id="srConfirmTitle">Delete review?</h2>
              <p class="what" data-sr-what></p>
              <p>The message is removed for good and cannot be brought back.</p>
              <div class="sr-dialog-f">
                <button type="button" class="sr-btn quiet" data-sr-cancel>Cancel</button>
                <button type="button" class="sr-btn danger" data-sr-ok><i class="fa-solid fa-trash"></i> Delete</button>
              </div>
            </dialog>

            <script type="application/json" id="srData"><?= json_encode($srData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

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

  <?php if (!$srDbError && $srAll > 0): ?>
  <script>
    /* Student reviews: open a review without reloading, selection, delete dialog, search */
    (function () {
      "use strict";
      const desk = document.querySelector("[data-sr-desk]");
      const reader = document.querySelector("[data-sr-reader]");
      const dataEl = document.getElementById("srData");
      let DATA = {};
      try { DATA = JSON.parse(dataEl ? dataEl.textContent : "{}") || {}; } catch (e) { DATA = {}; }
      let current = Number((reader && reader.querySelector("[data-sr-delete]") && reader.querySelector("[data-sr-delete]").dataset.srDelete) || 0);

      /* ---------- search ---------- */
      const search = document.getElementById("srQ");
      const send = f => (typeof f.requestSubmit === "function" ? f.requestSubmit() : f.submit());
      document.querySelectorAll("[data-sr-filter]").forEach(f => f.addEventListener("submit", () => {
        Array.from(f.elements).forEach(el => { if (el.name && el.value === "") el.disabled = true; });
      }));
      if (search) search.addEventListener("search", () => { if (search.value === "" && search.defaultValue !== "") send(search.form); });

      /* ---------- reader ---------- */
      const field = name => reader && reader.querySelector('[data-f="' + name + '"]');
      const oneColumn = () => window.matchMedia("(max-width: 991px)").matches;

      function show(id, push) {
        const r = DATA[id];
        if (!r || !reader) return false;
        field("subject").textContent = r.subject || "No subject";
        field("initials").textContent = r.initials;
        field("name").textContent = r.name;
        field("email").textContent = r.email;
        field("date").textContent = r.date;
        field("message").textContent = r.message;
        const same = field("same");
        same.hidden = !(r.same > 1);
        same.href = r.sameLink;
        same.querySelector("span").textContent = r.same + " reviews from this email";
        const reply = field("reply");
        reply.hidden = !r.gmail;
        if (r.gmail) reply.href = r.gmail;
        reader.querySelector("[data-sr-delete]").dataset.srDelete = r.id;
        copyLabel.textContent = "Copy email";
        current = r.id;

        document.querySelectorAll("[data-sr-item]").forEach(li => {
          const on = Number(li.dataset.srItem) === r.id;
          li.classList.toggle("is-open", on);
          const a = li.querySelector("[data-sr-open]");
          if (on) a.setAttribute("aria-current", "true"); else a.removeAttribute("aria-current");
        });
        desk.classList.add("is-reading");
        if (push) history.pushState({ sr: r.id }, "", r.link);
        if (oneColumn()) window.scrollTo({ top: desk.getBoundingClientRect().top + window.scrollY - 90 });
        return true;
      }

      document.querySelectorAll("[data-sr-open]").forEach(a => a.addEventListener("click", e => {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return;
        if (show(Number(a.dataset.srOpen), true)) e.preventDefault();
      }));

      const back = document.querySelector("[data-sr-back]");
      if (back) back.addEventListener("click", e => {
        if (!oneColumn()) return;
        e.preventDefault();
        desk.classList.remove("is-reading");
        history.pushState({ sr: 0 }, "", back.href);
        const li = document.querySelector('[data-sr-item="' + current + '"]');
        if (li) li.scrollIntoView({ block: "center" });
      });

      window.addEventListener("popstate", () => {
        const id = Number(new URLSearchParams(location.search).get("id") || 0);
        if (id && DATA[id]) show(id, false);
        else if (oneColumn()) desk.classList.remove("is-reading");
      });

      /* ---------- copy email ---------- */
      const copyBtn = document.querySelector("[data-sr-copy]");
      const copyLabel = copyBtn ? copyBtn.querySelector("span") : { textContent: "" };
      if (copyBtn) copyBtn.addEventListener("click", () => {
        const email = field("email").textContent.trim();
        const done = () => { copyLabel.textContent = "Copied"; setTimeout(() => { copyLabel.textContent = "Copy email"; }, 1800); };
        if (navigator.clipboard && window.isSecureContext) {
          navigator.clipboard.writeText(email).then(done, () => window.prompt("Copy the email:", email));
        } else {
          window.prompt("Copy the email:", email);
        }
      });

      /* ---------- selection ---------- */
      const all = document.querySelector("[data-sr-all]");
      const picks = Array.from(document.querySelectorAll("[data-sr-pick]"));
      const bar = document.querySelector("[data-sr-bar]");
      const info = document.querySelector("[data-sr-info]");
      const count = document.querySelector("[data-sr-count]");
      const many = document.querySelector("[data-sr-delete-many]");
      function sync() {
        const n = picks.filter(p => p.checked).length;
        picks.forEach(p => p.closest("li").classList.toggle("is-picked", p.checked));
        if (all) {
          all.checked = n > 0 && n === picks.length;
          all.indeterminate = n > 0 && n < picks.length;
        }
        bar.classList.toggle("picking", n > 0);
        info.hidden = n > 0;
        count.hidden = many.hidden = n === 0;
        count.textContent = n + " selected";
      }
      if (all) all.addEventListener("change", () => { picks.forEach(p => { p.checked = all.checked; }); sync(); });
      picks.forEach(p => p.addEventListener("change", sync));
      window.addEventListener("pageshow", sync);
      sync();

      /* ---------- delete dialog ---------- */
      const dialog = document.getElementById("srConfirm");
      const title = dialog.querySelector("h2");
      const what = dialog.querySelector("[data-sr-what]");
      const ok = dialog.querySelector("[data-sr-ok]");
      let run = null;
      function ask(heading, text, action, opener) {
        title.textContent = heading;
        what.textContent = text;
        run = action;
        dialog.returnFocusTo = opener;
        if (typeof dialog.showModal === "function") {
          dialog.showModal();
          dialog.querySelector("[data-sr-cancel]").focus();
        } else if (window.confirm(heading + "\n" + text)) {
          action();
        }
      }
      ok.addEventListener("click", () => { ok.disabled = true; if (run) run(); });
      dialog.querySelector("[data-sr-cancel]").addEventListener("click", () => dialog.close());
      dialog.addEventListener("click", e => { if (e.target === dialog) dialog.close(); });
      dialog.addEventListener("close", () => { ok.disabled = false; if (dialog.returnFocusTo) dialog.returnFocusTo.focus(); });

      const delOne = reader && reader.querySelector("[data-sr-delete]");
      if (delOne) delOne.addEventListener("click", () => {
        const r = DATA[Number(delOne.dataset.srDelete)];
        if (!r) return;
        ask("Delete review?", r.name + " — " + (r.subject || "No subject"), () => {
          const f = document.getElementById("srDeleteOne");
          f.elements.id.value = r.id;
          f.submit();
        }, delOne);
      });

      if (many) many.addEventListener("click", () => {
        const chosen = picks.filter(p => p.checked);
        if (!chosen.length) return;
        const names = chosen.map(p => (DATA[Number(p.value)] || {}).name || "");
        const text = names.length <= 3 ? names.join(", ") : names.slice(0, 3).join(", ") + " and " + (names.length - 3) + " more";
        ask(chosen.length === 1 ? "Delete 1 review?" : "Delete " + chosen.length + " reviews?", text, () => {
          document.getElementById("srBulk").submit();
        }, many);
      });
    })();
  </script>
  <?php endif; ?>
</body>

</html>