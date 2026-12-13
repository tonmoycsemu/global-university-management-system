<?php
include("config.php");
if (session_status() === PHP_SESSION_NONE) { session_start(); }

const PG_LANGS  = ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];
const PG_LEVELS = ['undergraduate', 'graduate'];
const PG_PAGE_FIELDS    = ['home_label', 'page_title', 'intro_title', 'intro_text', 'list_title', 'view_details'];
const PG_SECTION_FIELDS = ['title', 'content'];
const PG_DEGREE_FIELDS  = ['title'];

$pgIsAjax = isset($_GET['ajax']) || $_SERVER['REQUEST_METHOD'] === 'POST';

if (!isset($_SESSION['admin_id'])) {
    if ($pgIsAjax) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Session expired. Please login again.']);
        exit();
    }
    header("Location: login.php");
    exit();
}

/* ---- find the mysqli connection created by config.php ---- */
$progDb = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link', 'connection', 'dbh', 'mysql'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) { $progDb = $$__v; break; }
}
if (!$progDb) { die('programs.php: no mysqli connection variable found in config.php (expected $conn / $con / $db / $mysqli).'); }
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$progDb->set_charset('utf8mb4');

if (empty($_SESSION['pg_csrf'])) { $_SESSION['pg_csrf'] = bin2hex(random_bytes(16)); }
$PG_CSRF = $_SESSION['pg_csrf'];

/* ================= helpers ================= */
function pg_json(array $d, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
}

function pg_q(mysqli $db, string $sql, string $types = '', array $params = []): array {
    $st = $db->prepare($sql);
    if ($types !== '') { $st->bind_param($types, ...$params); }
    $st->execute();
    $res  = $st->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $out  = ['rows' => $rows, 'id' => $st->insert_id, 'affected' => $st->affected_rows];
    $st->close();
    return $out;
}

function pg_level(): string {
    $l = $_POST['level'] ?? $_GET['level'] ?? '';
    if (!in_array($l, PG_LEVELS, true)) { throw new Exception('Invalid level.'); }
    return $l;
}

function pg_tr_post(): array {
    return (isset($_POST['tr']) && is_array($_POST['tr'])) ? $_POST['tr'] : [];
}

function pg_require_en(array $tr, array $fields): void {
    foreach ($fields as $f) {
        if (trim((string)($tr['en'][$f] ?? '')) === '') { throw new Exception('English "' . $f . '" is required.'); }
    }
}

function pg_upsert_tr(mysqli $db, string $table, string $fk, int $id, array $fields, array $post): void {
    $cols = implode(',', $fields);
    $ph   = implode(',', array_fill(0, count($fields) + 2, '?'));
    $upd  = implode(',', array_map(fn($f) => "$f=VALUES($f)", $fields));
    $sql  = "INSERT INTO $table ($fk,lang,$cols) VALUES ($ph) ON DUPLICATE KEY UPDATE $upd";
    foreach (array_keys(PG_LANGS) as $lang) {
        $vals = [$id, $lang];
        foreach ($fields as $f) { $vals[] = trim((string)($post[$lang][$f] ?? '')); }
        pg_q($db, $sql, 'is' . str_repeat('s', count($fields)), $vals);
    }
}

function pg_upload(string $field, string $existing = ''): string {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) { return $existing; }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) { throw new Exception('Image upload failed (code ' . $f['error'] . ').'); }
    if ($f['size'] > 5 * 1024 * 1024) { throw new Exception('Image must be smaller than 5 MB.'); }
    $info = @getimagesize($f['tmp_name']);
    $map  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$info || !isset($map[$info[2]])) { throw new Exception('Only JPG, PNG, WEBP or GIF images are allowed.'); }
    $dir = dirname(__DIR__) . '/uploads/programs/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) { throw new Exception('Cannot create upload folder.'); }
    $name = 'prog_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $map[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) { throw new Exception('Could not save the uploaded image.'); }
    return 'uploads/programs/' . $name;
}

function pg_unlink_uploaded(string $path): void {
    if ((strpos($path, 'uploads/programs/') === 0 || strpos($path, 'uploads/prog_') === 0 || strpos($path, 'assets/images/programs/') === 0) && strpos($path, '..') === false) {
        $full = dirname(__DIR__) . '/' . $path;
        if (is_file($full)) { @unlink($full); }
    }
}

function pg_clean_link(string $l): string {
    $l = trim($l);
    if ($l !== '' && preg_match('/^\s*(javascript|data|vbscript):/i', $l)) { throw new Exception('Invalid link.'); }
    return $l;
}

function pg_table(string $type): string {
    if ($type === 'section') { return 'prog_sections'; }
    if ($type === 'degree')  { return 'prog_degrees'; }
    throw new Exception('Invalid type.');
}

function pg_load(mysqli $db, string $level): array {
    $page = ['main_image' => '', 'breadcrumb_image' => '', 'tr' => new stdClass()];
    $pg = pg_q($db, "SELECT id, main_image, breadcrumb_image FROM prog_pages WHERE level=?", 's', [$level])['rows'][0] ?? null;
    if ($pg) {
        $page['main_image'] = $pg['main_image'];
        $page['breadcrumb_image'] = $pg['breadcrumb_image'];
        $tr = [];
        foreach (pg_q($db, "SELECT * FROM prog_page_tr WHERE page_id=?", 'i', [$pg['id']])['rows'] as $r) { $tr[$r['lang']] = $r; }
        $page['tr'] = (object)$tr;
    }

    $sections = pg_q($db, "SELECT id,status,sort_order FROM prog_sections WHERE level=? ORDER BY sort_order,id", 's', [$level])['rows'];
    $str = [];
    foreach (pg_q($db, "SELECT t.* FROM prog_section_tr t JOIN prog_sections s ON s.id=t.section_id WHERE s.level=?", 's', [$level])['rows'] as $r) {
        $str[(int)$r['section_id']][$r['lang']] = $r;
    }
    foreach ($sections as &$s) { $s['id'] = (int)$s['id']; $s['status'] = (int)$s['status']; $s['tr'] = (object)($str[$s['id']] ?? []); }
    unset($s);

    $degrees = pg_q($db, "SELECT id,image,link,status,sort_order FROM prog_degrees WHERE level=? ORDER BY sort_order,id", 's', [$level])['rows'];
    $dtr = [];
    foreach (pg_q($db, "SELECT t.* FROM prog_degree_tr t JOIN prog_degrees d ON d.id=t.degree_id WHERE d.level=?", 's', [$level])['rows'] as $r) {
        $dtr[(int)$r['degree_id']][$r['lang']] = $r;
    }
    foreach ($degrees as &$d) { $d['id'] = (int)$d['id']; $d['status'] = (int)$d['status']; $d['tr'] = (object)($dtr[$d['id']] ?? []); }
    unset($d);

    return ['page' => $page, 'sections' => $sections, 'degrees' => $degrees];
}

function pg_handle(mysqli $db): void {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        pg_json(['ok' => true] + pg_load($db, pg_level()));
    }
    if (!hash_equals($_SESSION['pg_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        throw new Exception('Security token expired. Please reload the page.');
    }
    $tr = pg_tr_post();

    switch ($_POST['action'] ?? '') {

        case 'save_page':
            $level = pg_level();
            pg_require_en($tr, ['page_title']);
            pg_q($db, "INSERT IGNORE INTO prog_pages (level) VALUES (?)", 's', [$level]);
            $row = pg_q($db, "SELECT id, main_image, breadcrumb_image FROM prog_pages WHERE level=?", 's', [$level])['rows'][0];
            $img = pg_upload('image', $row['main_image']);
            $bc  = pg_upload('breadcrumb_image', $row['breadcrumb_image']);
            if ($img !== $row['main_image']) { pg_unlink_uploaded($row['main_image']); }
            if ($bc !== $row['breadcrumb_image']) { pg_unlink_uploaded($row['breadcrumb_image']); }
            pg_q($db, "UPDATE prog_pages SET main_image=?, breadcrumb_image=? WHERE id=?", 'ssi', [$img, $bc, $row['id']]);
            pg_upsert_tr($db, 'prog_page_tr', 'page_id', (int)$row['id'], PG_PAGE_FIELDS, $tr);
            pg_json(['ok' => true]);

        case 'save_section':
            $level = pg_level();
            $id = (int)($_POST['id'] ?? 0);
            $status = isset($_POST['status']) ? 1 : 0;
            pg_require_en($tr, PG_SECTION_FIELDS);
            if ($id === 0) {
                $max = (int)(pg_q($db, "SELECT COALESCE(MAX(sort_order),0) m FROM prog_sections WHERE level=?", 's', [$level])['rows'][0]['m'] ?? 0);
                $id = pg_q($db, "INSERT INTO prog_sections (level,sort_order,status) VALUES (?,?,?)", 'sii', [$level, $max + 1, $status])['id'];
            } else {
                pg_q($db, "UPDATE prog_sections SET status=? WHERE id=? AND level=?", 'iis', [$status, $id, $level]);
            }
            pg_upsert_tr($db, 'prog_section_tr', 'section_id', $id, PG_SECTION_FIELDS, $tr);
            pg_json(['ok' => true]);

        case 'save_degree':
            $level = pg_level();
            $id = (int)($_POST['id'] ?? 0);
            $status = isset($_POST['status']) ? 1 : 0;
            $link = pg_clean_link((string)($_POST['link'] ?? ''));
            pg_require_en($tr, PG_DEGREE_FIELDS);
            if ($id === 0) {
                $img = pg_upload('image', '');
                if ($img === '') { throw new Exception('Please choose an image for the degree card.'); }
                $max = (int)(pg_q($db, "SELECT COALESCE(MAX(sort_order),0) m FROM prog_degrees WHERE level=?", 's', [$level])['rows'][0]['m'] ?? 0);
                $id = pg_q($db, "INSERT INTO prog_degrees (level,image,link,sort_order,status) VALUES (?,?,?,?,?)", 'sssii', [$level, $img, $link, $max + 1, $status])['id'];
            } else {
                $old = pg_q($db, "SELECT image FROM prog_degrees WHERE id=? AND level=?", 'is', [$id, $level])['rows'][0]['image'] ?? null;
                if ($old === null) { throw new Exception('Degree not found.'); }
                $img = pg_upload('image', $old);
                if ($img !== $old) { pg_unlink_uploaded($old); }
                pg_q($db, "UPDATE prog_degrees SET image=?, link=?, status=? WHERE id=?", 'ssii', [$img, $link, $status, $id]);
            }
            pg_upsert_tr($db, 'prog_degree_tr', 'degree_id', $id, PG_DEGREE_FIELDS, $tr);
            pg_json(['ok' => true]);

        case 'delete_section':
            $id = (int)($_POST['id'] ?? 0);
            pg_q($db, "DELETE FROM prog_section_tr WHERE section_id=?", 'i', [$id]);
            pg_q($db, "DELETE FROM prog_sections WHERE id=?", 'i', [$id]);
            pg_json(['ok' => true]);

        case 'delete_degree':
            $id = (int)($_POST['id'] ?? 0);
            $old = pg_q($db, "SELECT image FROM prog_degrees WHERE id=?", 'i', [$id])['rows'][0]['image'] ?? '';
            pg_q($db, "DELETE FROM prog_degree_tr WHERE degree_id=?", 'i', [$id]);
            pg_q($db, "DELETE FROM prog_degrees WHERE id=?", 'i', [$id]);
            if ($old !== '') { pg_unlink_uploaded($old); }
            pg_json(['ok' => true]);

        case 'toggle':
            $t = pg_table((string)($_POST['type'] ?? ''));
            $id = (int)($_POST['id'] ?? 0);
            pg_q($db, "UPDATE $t SET status = 1 - status WHERE id=?", 'i', [$id]);
            $st = (int)(pg_q($db, "SELECT status FROM $t WHERE id=?", 'i', [$id])['rows'][0]['status'] ?? 0);
            pg_json(['ok' => true, 'status' => $st]);

        case 'reorder':
            $t = pg_table((string)($_POST['type'] ?? ''));
            $ids = json_decode((string)($_POST['ids'] ?? '[]'), true);
            if (!is_array($ids)) { throw new Exception('Invalid order.'); }
            foreach (array_values($ids) as $i => $id) {
                pg_q($db, "UPDATE $t SET sort_order=? WHERE id=?", 'ii', [$i + 1, (int)$id]);
            }
            pg_json(['ok' => true]);
    }
    throw new Exception('Unknown action.');
}

/* ---- auto-migration: breadcrumb_image column ---- */
try {
    $__has = (int)pg_q($progDb, "SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='prog_pages' AND COLUMN_NAME='breadcrumb_image'")['rows'][0]['c'];
    if (!$__has) { $progDb->query("ALTER TABLE prog_pages ADD COLUMN breadcrumb_image VARCHAR(255) NOT NULL DEFAULT '' AFTER main_image"); }
    $progDb->query("UPDATE prog_pages SET breadcrumb_image='assets/images/banner/breadcrumb.jpg' WHERE breadcrumb_image=''");
} catch (Throwable $e) { /* tables not imported yet */ }

if ($pgIsAjax) {
    try { pg_handle($progDb); }
    catch (Throwable $e) { pg_json(['ok' => false, 'error' => $e->getMessage()], 400); }
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Programs Management</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">
  <link rel="stylesheet" href="css/bootstrap.min.css">

  <style>
  html,
  body {
    background: #fff !important;
  }

  .content-wrapper,
  .main-panel,
  .page-body-wrapper {
    background: #fff !important;
  }

  .pg,
  .pg-modal,
  .pg-toasts {
    --ink: #0f172a;
    --mut: #64748b;
    --line: #e6eaf2;
    --bg: #f4f6fb;
    --acc: #4f46e5;
    --acc2: #7c3aed;
    --ok: #16a34a;
    --bad: #dc2626;
  }

  .pg-modal *,
  .pg-toasts * {
    box-sizing: border-box;
  }

  .pg-modal h3,
  .pg-modal p {
    margin: 0;
  }

  .pg-modal button {
    font-family: inherit;
    cursor: pointer;
  }

  .pg {
    --ink: #0f172a;
    --mut: #64748b;
    --line: #e6eaf2;
    --bg: #f4f6fb;
    --acc: #4f46e5;
    --acc2: #7c3aed;
    --ok: #16a34a;
    --bad: #dc2626;
    font-family: Inter, "Segoe UI", system-ui, -apple-system, sans-serif;
    color: var(--ink);
    max-width: 1200px;
    margin: 0 auto;
  }

  .pg * {
    box-sizing: border-box;
  }

  .pg h1,
  .pg h2,
  .pg h3,
  .pg p {
    margin: 0;
  }

  .pg button {
    font-family: inherit;
    cursor: pointer;
  }

  /* hero */
  .pg-hero {
    background: linear-gradient(120deg, var(--acc) 0%, var(--acc2) 100%);
    color: #fff;
    border-radius: 20px;
    padding: 26px 28px;
    display: flex;
    flex-wrap: wrap;
    gap: 18px;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 14px 34px rgba(79, 70, 229, .28);
    position: relative;
    overflow: hidden;
  }

  .pg-hero::after {
    content: "";
    position: absolute;
    right: -60px;
    top: -80px;
    width: 240px;
    height: 240px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .1);
  }

  .pg-hero h1 {
    font-size: 24px;
    font-weight: 800;
    letter-spacing: -.3px;
  }

  .pg-hero p {
    opacity: .88;
    font-size: 14px;
    margin-top: 6px;
    max-width: 520px;
    line-height: 1.5;
  }

  .pg-hero-actions {
    display: flex;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
    position: relative;
    z-index: 1;
  }

  .pg-seg {
    display: inline-flex;
    background: rgba(255, 255, 255, .18);
    padding: 4px;
    border-radius: 14px;
    backdrop-filter: blur(6px);
  }

  .pg-seg button {
    border: 0;
    background: transparent;
    color: #fff;
    font-weight: 700;
    font-size: 13.5px;
    padding: 10px 16px;
    border-radius: 11px;
    transition: .2s;
  }

  .pg-seg button i {
    margin-right: 6px;
  }

  .pg-seg button.active {
    background: #fff;
    color: var(--acc);
    box-shadow: 0 4px 12px rgba(0, 0, 0, .15);
  }

  /* stats */
  .pg-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin: 18px 0;
  }

  .pg-stat {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 16px 18px;
    display: flex;
    align-items: center;
    gap: 14px;
    box-shadow: 0 2px 10px rgba(15, 23, 42, .04);
  }

  .pg-stat .ic {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 18px;
    color: #fff;
    flex: none;
  }

  .pg-stat .ic.a {
    background: linear-gradient(135deg, #6366f1, #8b5cf6);
  }

  .pg-stat .ic.b {
    background: linear-gradient(135deg, #0ea5e9, #06b6d4);
  }

  .pg-stat .ic.c {
    background: linear-gradient(135deg, #10b981, #22c55e);
  }

  .pg-stat b {
    display: block;
    font-size: 22px;
    font-weight: 800;
    line-height: 1.1;
  }

  .pg-stat span {
    font-size: 12.5px;
    color: var(--mut);
    font-weight: 600;
  }

  /* tabs */
  .pg-tabs {
    display: flex;
    gap: 6px;
    background: #fff;
    border: 1px solid var(--line);
    padding: 6px;
    border-radius: 16px;
    width: max-content;
    max-width: 100%;
    overflow-x: auto;
    margin-bottom: 18px;
  }

  .pg-tabs button {
    border: 0;
    background: transparent;
    color: var(--mut);
    font-weight: 700;
    font-size: 14px;
    padding: 10px 18px;
    border-radius: 11px;
    white-space: nowrap;
    transition: .2s;
  }

  .pg-tabs button i {
    margin-right: 7px;
  }

  .pg-tabs button:hover {
    color: var(--ink);
  }

  .pg-tabs button.active {
    background: #eef0ff;
    color: var(--acc);
  }

  /* cards */
  .pg-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 18px;
    box-shadow: 0 4px 18px rgba(15, 23, 42, .05);
    overflow: hidden;
  }

  .pg-card-h {
    padding: 20px 24px 4px;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: flex-start;
    flex-wrap: wrap;
  }

  .pg-card-h h3 {
    font-size: 18px;
    font-weight: 800;
  }

  .pg-card-h p {
    color: var(--mut);
    font-size: 13.5px;
    margin-top: 4px;
  }

  .pg-card-b {
    padding: 18px 24px 24px;
  }

  .pg-card-f {
    padding: 16px 24px;
    border-top: 1px solid var(--line);
    background: #fafbff;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
  }

  .pg-grid2 {
    display: grid;
    grid-template-columns: 300px 1fr;
    gap: 28px;
    padding: 18px 24px 24px;
  }

  /* buttons */
  .pg-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: 1px solid transparent;
    border-radius: 12px;
    padding: 10px 18px;
    font-weight: 700;
    font-size: 13.5px;
    transition: .2s;
    text-decoration: none !important;
  }

  .pg-btn-primary {
    background: linear-gradient(120deg, var(--acc), var(--acc2));
    color: #fff !important;
    box-shadow: 0 8px 18px rgba(79, 70, 229, .28);
  }

  .pg-btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 12px 22px rgba(79, 70, 229, .34);
  }

  .pg-btn-primary[disabled] {
    opacity: .6;
    pointer-events: none;
  }

  .pg-btn-ghost {
    background: #fff;
    border-color: var(--line);
    color: var(--ink) !important;
  }

  .pg-btn-ghost:hover {
    background: #f4f6fb;
  }

  .pg-btn-light {
    background: rgba(255, 255, 255, .95);
    color: var(--acc) !important;
  }

  .pg-btn-light:hover {
    background: #fff;
    transform: translateY(-1px);
  }

  .pg-btn-danger {
    background: var(--bad);
    color: #fff !important;
  }

  .pg-ib {
    width: 36px;
    height: 36px;
    display: inline-grid;
    place-items: center;
    border-radius: 10px;
    border: 1px solid var(--line);
    background: #fff;
    color: var(--mut);
    transition: .2s;
  }

  .pg-ib:hover {
    color: var(--acc);
    border-color: #c7cbff;
    background: #f5f6ff;
  }

  .pg-ib.del:hover {
    color: var(--bad);
    border-color: #fecaca;
    background: #fff5f5;
  }

  /* forms */
  .pg-f {
    display: block;
    margin-bottom: 16px;
  }

  .pg-f > span {
    display: block;
    font-size: 12.5px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 7px;
  }

  .pg-f b {
    color: var(--bad);
  }

  .pg-in {
    width: 100%;
    border: 1.5px solid var(--line);
    border-radius: 12px;
    padding: 11px 14px;
    font-size: 14px;
    color: var(--ink);
    background: #fff;
    transition: .15s;
    font-family: inherit;
    line-height: 1.55;
  }

  .pg-in:focus {
    outline: none;
    border-color: var(--acc);
    box-shadow: 0 0 0 4px rgba(79, 70, 229, .12);
  }

  textarea.pg-in {
    resize: vertical;
  }

  .pg-hint {
    display: block;
    font-size: 12px;
    color: var(--mut);
    margin-top: 6px;
  }

  .pg-lbl {
    font-size: 12.5px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 8px;
  }

  /* language tabs */
  .pg-lt {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    margin-bottom: 16px;
    padding-bottom: 14px;
    border-bottom: 1px dashed var(--line);
  }

  .pg-lt button {
    border: 1.5px solid var(--line);
    background: #fff;
    border-radius: 999px;
    padding: 7px 14px;
    font-size: 13px;
    font-weight: 700;
    color: var(--mut);
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: .15s;
  }

  .pg-lt button:hover {
    border-color: #c7cbff;
    color: var(--acc);
  }

  .pg-lt button.active {
    background: var(--acc);
    border-color: var(--acc);
    color: #fff;
  }

  .pg-lt .dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #cbd5e1;
  }

  .pg-lt button.filled .dot {
    background: var(--ok);
  }

  .pg-lt button.active .dot {
    box-shadow: 0 0 0 2px rgba(255, 255, 255, .5);
  }

  .pg-lp {
    display: none;
  }

  .pg-lp.active {
    display: block;
    animation: pgFade .2s ease;
  }

  @keyframes pgFade {
    from {
      opacity: 0;
      transform: translateY(4px);
    }
    to {
      opacity: 1;
      transform: none;
    }
  }

  /* image box */
  .pg-img {
    border: 2px dashed #d5d9ea;
    border-radius: 16px;
    padding: 12px;
    background: #fafbff;
    text-align: center;
  }

  .pg-img img,
  .pg-ph {
    width: 100%;
    height: 170px;
    object-fit: cover;
    border-radius: 11px;
    display: block;
    background: #eef0f7;
    margin-bottom: 12px;
  }

  .pg-ph {
    display: grid;
    place-items: center;
    color: #a3a9c2;
    font-size: 34px;
  }

  /* sections list */
  .pg-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 18px 24px 24px;
  }

  .pg-row {
    display: flex;
    align-items: center;
    gap: 14px;
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 12px 14px;
    transition: .15s;
  }

  .pg-row:hover {
    border-color: #c7cbff;
    box-shadow: 0 6px 16px rgba(79, 70, 229, .08);
  }

  .pg-row.dragging,
  .pg-dc.dragging {
    opacity: .45;
  }

  .pg-grip {
    color: #b4bacf;
    cursor: grab;
    padding: 0 4px;
  }

  .pg-num {
    width: 30px;
    height: 30px;
    border-radius: 9px;
    background: #eef0ff;
    color: var(--acc);
    font-weight: 800;
    font-size: 13px;
    display: grid;
    place-items: center;
    flex: none;
  }

  .pg-row-main {
    flex: 1;
    min-width: 0;
  }

  .pg-row-main strong {
    display: block;
    font-size: 14.5px;
  }

  .pg-row-main small {
    display: block;
    color: var(--mut);
    font-size: 12.5px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin-top: 2px;
  }

  .pg-chip {
    font-size: 11.5px;
    font-weight: 800;
    padding: 5px 10px;
    border-radius: 999px;
    background: #ecfdf5;
    color: #047857;
    white-space: nowrap;
  }

  .pg-chip.warn {
    background: #fff7ed;
    color: #c2410c;
  }

  .pg-act {
    display: flex;
    gap: 6px;
    align-items: center;
  }

  /* switch */
  .pg-sw {
    position: relative;
    width: 46px;
    height: 26px;
    flex: none;
    display: inline-block;
    margin: 0;
    vertical-align: middle;
  }

  .pg-sw input {
    opacity: 0;
    width: 0;
    height: 0;
    position: absolute;
  }

  .pg-sw i {
    position: absolute;
    inset: 0;
    background: #cbd5e1;
    border-radius: 999px;
    transition: .2s;
    cursor: pointer;
  }

  .pg-sw i::before {
    content: "";
    position: absolute;
    left: 3px;
    top: 3px;
    width: 20px;
    height: 20px;
    background: #fff;
    border-radius: 50%;
    transition: .2s;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
  }

  .pg-sw input:checked + i {
    background: var(--ok);
  }

  .pg-sw input:checked + i::before {
    transform: translateX(20px);
  }

  /* degree grid */
  .pg-dgrid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 18px;
    padding: 18px 24px 24px;
  }

  .pg-dc {
    border: 1px solid var(--line);
    border-radius: 16px;
    overflow: hidden;
    background: #fff;
    transition: .2s;
  }

  .pg-dc:hover {
    box-shadow: 0 12px 26px rgba(15, 23, 42, .1);
    transform: translateY(-2px);
  }

  .pg-dc .th {
    position: relative;
  }

  .pg-dc .th img {
    width: 100%;
    height: 150px;
    object-fit: cover;
    display: block;
    background: #eef0f7;
  }

  .pg-dc .th .pg-chip {
    position: absolute;
    top: 10px;
    left: 10px;
    background: rgba(255, 255, 255, .95);
  }

  .pg-dc .th .pg-chip.off {
    background: #fee2e2;
    color: #b91c1c;
  }

  .pg-dc .bd {
    padding: 14px 16px;
  }

  .pg-dc .bd strong {
    display: block;
    font-size: 14.5px;
    min-height: 40px;
    line-height: 1.4;
  }

  .pg-dc .bd small {
    display: block;
    color: var(--mut);
    margin: 6px 0 12px;
    font-size: 12px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .pg-dc .ft {
    display: flex;
    align-items: center;
    justify-content: space-between;
  }

  .pg-empty {
    text-align: center;
    padding: 50px 20px;
    color: var(--mut);
  }

  .pg-empty i {
    font-size: 34px;
    color: #c7cbe0;
    display: block;
    margin-bottom: 12px;
  }

  /* modal */
  .pg-modal {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, .55);
    backdrop-filter: blur(3px);
    z-index: 2000;
    display: none;
    align-items: flex-start;
    justify-content: center;
    padding: 5vh 16px;
    overflow-y: auto;
  }

  .pg-modal.open {
    display: flex;
  }

  .pg-mbox {
    background: #fff;
    width: 100%;
    max-width: 760px;
    border-radius: 20px;
    box-shadow: 0 30px 70px rgba(0, 0, 0, .3);
    animation: pgPop .22s ease;
    font-family: Inter, "Segoe UI", system-ui, sans-serif;
    color: #0f172a;
  }

  .pg-mbox.sm {
    max-width: 430px;
  }

  @keyframes pgPop {
    from {
      opacity: 0;
      transform: translateY(14px) scale(.98);
    }
    to {
      opacity: 1;
      transform: none;
    }
  }

  .pg-mh {
    padding: 20px 24px;
    border-bottom: 1px solid #e6eaf2;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .pg-mh h3 {
    margin: 0;
    font-size: 18px;
    font-weight: 800;
  }

  .pg-mb {
    padding: 22px 24px;
  }

  .pg-mf {
    padding: 16px 24px;
    border-top: 1px solid #e6eaf2;
    background: #fafbff;
    border-radius: 0 0 20px 20px;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
  }

  .pg-check {
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 700;
    font-size: 14px;
    line-height: 26px;
    height: 26px;
    margin-top: 8px;
  }

  /* toast */
  .pg-toasts {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 3000;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }

  .pg-toast {
    background: #0f172a;
    color: #fff;
    padding: 13px 18px;
    border-radius: 13px;
    font-size: 14px;
    font-weight: 600;
    display: flex;
    gap: 10px;
    align-items: center;
    box-shadow: 0 14px 30px rgba(0, 0, 0, .25);
    opacity: 0;
    transform: translateY(10px);
    transition: .28s;
    max-width: 360px;
  }

  .pg-toast.show {
    opacity: 1;
    transform: none;
  }

  .pg-toast.ok i {
    color: #4ade80;
  }

  .pg-toast.err i {
    color: #f87171;
  }

  .pg-loading {
    text-align: center;
    padding: 60px;
    color: var(--mut);
    font-weight: 600;
  }

  @media (max-width: 860px) {
    .pg-stats {
      grid-template-columns: 1fr;
    }

    .pg-grid2 {
      grid-template-columns: 1fr;
    }

    .pg-row {
      flex-wrap: wrap;
    }

    .pg-row-main {
      flex-basis: 60%;
    }
  }
</style>


</head>
<body>
  <div class="container-scroller">
    <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
      <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">

        <a class="navbar-brand brand-logo me-5" href="index.html">
          <img src="images/nexora-logo.png" class="me-2" alt="logo"/>
        </a>

        <a class="navbar-brand brand-logo-mini" href="index.html">
          <img src="images/logo-mini.png" alt="logo"/>
        </a>
      </div>

      <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
        <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
          <span class="ti-view-list"></span>
        </button>


        <ul class="navbar-nav navbar-nav-right">
          <li class="nav-item nav-profile dropdown">
            <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
            
            </div>
          </li>
        </ul>

        <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
          <span class="ti-view-list"></span>
        </button>
      </div>
    </nav>


    <div class="container-fluid page-body-wrapper">
        <!-- Sidebar -->
        <?php include __DIR__ . '/partials/sidebar.php'; ?>

      <div class="main-panel">
        <div class="content-wrapper">
          <div class="pg" id="pgApp">

            <div class="pg-hero">
              <div>
                <h1>Programs Management</h1>
                <p>Control the Undergraduate &amp; Graduate program pages: page text, content sections and degree cards, all with 5-language translations.</p>
              </div>
              <div class="pg-hero-actions">
                <div class="pg-seg" id="levelSeg">
                  <button type="button" data-level="undergraduate" class="active"><i class="fa-solid fa-user-graduate"></i>Undergraduate</button>
                  <button type="button" data-level="graduate"><i class="fa-solid fa-graduation-cap"></i>Graduate</button>
                </div>
                <a class="pg-btn pg-btn-light" id="previewLink" href="../undergraduate-programs.php" target="_blank"><i class="fa-solid fa-arrow-up-right-from-square"></i>View page</a>
              </div>
            </div>

            <div class="pg-stats" id="pgStats"></div>

            <div class="pg-tabs" id="mainTabs">
              <button type="button" data-tab="page" class="active"><i class="fa-solid fa-pen-ruler"></i>Page Content</button>
              <button type="button" data-tab="sections"><i class="fa-solid fa-layer-group"></i>Content Sections</button>
              <button type="button" data-tab="degrees"><i class="fa-solid fa-award"></i>Degree Programs</button>
            </div>

            <div id="pgView"><div class="pg-loading"><i class="fa-solid fa-circle-notch fa-spin"></i> Loading...</div></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal -->
  <div class="pg-modal" id="pgModal">
    <form class="pg-mbox" id="pgModalBox" enctype="multipart/form-data" autocomplete="off">
      <div class="pg-mh"><h3 id="pgMTitle"></h3><button type="button" class="pg-ib" data-close="1"><i class="fa-solid fa-xmark"></i></button></div>
      <div class="pg-mb" id="pgMBody"></div>
      <div class="pg-mf"><button type="button" class="pg-btn pg-btn-ghost" data-close="1">Cancel</button><button type="submit" class="pg-btn pg-btn-primary" id="pgMSave">Save</button></div>
    </form>
  </div>
  <div class="pg-toasts" id="pgToasts"></div>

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
(function () {
  const LANGS = <?= json_encode(PG_LANGS, JSON_UNESCAPED_UNICODE) ?>;
  const CSRF  = <?= json_encode($PG_CSRF) ?>;
  const KEYS  = Object.keys(LANGS);

  const PAGE_FIELDS = [
    { k: 'home_label',   label: 'Breadcrumb "Home" label' },
    { k: 'page_title',   label: 'Page title (breadcrumb + banner heading)', req: 1 },
    { k: 'intro_title',  label: 'Introduction title' },
    { k: 'intro_text',   label: 'Introduction text', type: 'textarea', rows: 6 },
    { k: 'list_title',   label: 'Degree list heading' },
    { k: 'view_details', label: '"View Details" button text' }
  ];
  const SECTION_FIELDS = [
    { k: 'title',   label: 'Section heading', req: 1 },
    { k: 'content', label: 'Content', type: 'textarea', rows: 9, req: 1, hint: 'Leave a blank line to start a new paragraph.' }
  ];
  const DEGREE_FIELDS = [{ k: 'title', label: 'Degree title', req: 1 }];

  const $  = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const trv = (tr, l, f) => ((tr && tr[l]) || {})[f] || '';

  let level = 'undergraduate', tab = 'page', data = null, modalSave = null;

  /* ---------- api ---------- */
  async function api(action, fd) {
    fd.append('action', action); fd.append('csrf', CSRF);
    const r = await fetch('programs.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    let j; try { j = await r.json(); } catch (e) { throw new Error('Server returned an invalid response.'); }
    if (!j.ok) throw new Error(j.error || 'Request failed');
    return j;
  }
  async function load() {
    const r = await fetch('programs.php?ajax=data&level=' + level, { credentials: 'same-origin' });
    const j = await r.json();
    if (!j.ok) { $('#pgView').innerHTML = '<div class="pg-empty"><i class="fa-solid fa-triangle-exclamation"></i>' + esc(j.error) + '</div>'; return; }
    data = j; render();
  }
  function toast(msg, type) {
    type = type || 'ok';
    const t = document.createElement('div');
    t.className = 'pg-toast ' + type;
    t.innerHTML = '<i class="fa-solid ' + (type === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation') + '"></i><span>' + esc(msg) + '</span>';
    $('#pgToasts').appendChild(t);
    setTimeout(() => t.classList.add('show'), 10);
    setTimeout(() => { t.classList.remove('show'); setTimeout(() => t.remove(), 300); }, 3400);
  }

  /* ---------- language fields ---------- */
  function fieldHtml(f, lang, val) {
    const name = 'tr[' + lang + '][' + f.k + ']';
    const lab = esc(f.label) + (f.req && lang === 'en' ? ' <b>*</b>' : '');
    const inp = f.type === 'textarea'
      ? '<textarea class="pg-in" name="' + name + '" rows="' + (f.rows || 4) + '">' + esc(val) + '</textarea>'
      : '<input class="pg-in" type="text" name="' + name + '" value="' + esc(val) + '">';
    return '<label class="pg-f"><span>' + lab + '</span>' + inp + (f.hint ? '<small class="pg-hint">' + esc(f.hint) + '</small>' : '') + '</label>';
  }
  function langFields(group, fields, tr) {
    const tabs = '<div class="pg-lt" data-group="' + group + '">' + KEYS.map((k, i) =>
      '<button type="button" data-lang="' + k + '" class="' + (i ? '' : 'active') + '"><span>' + esc(LANGS[k]) + '</span><i class="dot"></i></button>').join('') + '</div>';
    const panes = KEYS.map((k, i) =>
      '<div class="pg-lp ' + (i ? '' : 'active') + '" data-group="' + group + '" data-lang="' + k + '">' +
      fields.map(f => fieldHtml(f, k, trv(tr, k, f.k))).join('') + '</div>').join('');
    return tabs + panes;
  }
  function refreshDots(root) {
    $$('.pg-lt', root).forEach(bar => {
      const g = bar.dataset.group;
      $$('button', bar).forEach(b => {
        const pane = $('.pg-lp[data-group="' + g + '"][data-lang="' + b.dataset.lang + '"]', root);
        const filled = pane && $$('input,textarea', pane).some(i => i.value.trim() !== '');
        b.classList.toggle('filled', !!filled);
      });
    });
  }
  document.addEventListener('click', e => {
    const b = e.target.closest('.pg-lt button');
    if (!b) return;
    const bar = b.parentElement, g = bar.dataset.group, root = bar.parentElement;
    $$('button', bar).forEach(x => x.classList.toggle('active', x === b));
    $$('.pg-lp[data-group="' + g + '"]', root).forEach(p => p.classList.toggle('active', p.dataset.lang === b.dataset.lang));
  });
  document.addEventListener('input', e => { if (e.target.closest('.pg-lp')) refreshDots(e.target.closest('form') || document); });

  /* ---------- modal ---------- */
  const modal = $('#pgModal'), mform = $('#pgModalBox');
  function openModal(title, body, onSave, small, saveLabel, danger) {
    $('#pgMTitle').textContent = title;
    $('#pgMBody').innerHTML = body;
    mform.classList.toggle('sm', !!small);
    const sb = $('#pgMSave');
    sb.textContent = saveLabel || 'Save';
    sb.className = 'pg-btn ' + (danger ? 'pg-btn-danger' : 'pg-btn-primary');
    modalSave = onSave; modal.classList.add('open'); refreshDots(mform);
    bindFilePreview(mform);
  }
  function closeModal() { modal.classList.remove('open'); modalSave = null; }
  modal.addEventListener('mousedown', e => { if (e.target === modal) closeModal(); });
  modal.addEventListener('click', e => { if (e.target.closest('[data-close]')) closeModal(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });
  mform.addEventListener('submit', async e => {
    e.preventDefault();
    if (!modalSave) return;
    const btn = $('#pgMSave'); btn.setAttribute('disabled', 1);
    try { await modalSave(new FormData(mform)); } catch (err) { toast(err.message, 'err'); }
    btn.removeAttribute('disabled');
  });
  function confirmBox(msg, fn) {
    openModal('Please confirm', '<p style="margin:0;color:#475569;line-height:1.6">' + esc(msg) + '</p>', async () => { await fn(); closeModal(); }, true, 'Delete', true);
  }

  function bindFilePreview(root) {
    $$('input[type=file]', root).forEach(inp => {
      inp.addEventListener('change', () => {
        const f = inp.files[0]; if (!f) return;
        const box = inp.closest('.pg-img'); let img = $('img', box);
        if (!img) { const ph = $('.pg-ph', box); img = document.createElement('img'); ph.replaceWith(img); }
        img.src = URL.createObjectURL(f);
      });
    });
  }
  function imgBox(path, label, field) {
    return '<div class="pg-img">' +
      (path ? '<img src="../' + esc(path) + '" alt="">' : '<div class="pg-ph"><i class="fa-regular fa-image"></i></div>') +
      '<label class="pg-btn pg-btn-ghost" style="cursor:pointer"><i class="fa-solid fa-cloud-arrow-up"></i>' + esc(label || 'Choose image') + '<input type="file" name="' + (field || 'image') + '" accept="image/*" hidden></label>' +
      '</div><small class="pg-hint">JPG, PNG, WEBP or GIF, max 5 MB</small>';
  }

  /* ---------- render ---------- */
  function coverage() {
    let have = 0, total = 0;
    KEYS.forEach(l => {
      PAGE_FIELDS.forEach(f => { total++; if (trv(data.page.tr, l, f.k).trim()) have++; });
      data.sections.forEach(s => SECTION_FIELDS.forEach(f => { total++; if (trv(s.tr, l, f.k).trim()) have++; }));
      data.degrees.forEach(d => { total++; if (trv(d.tr, l, 'title').trim()) have++; });
    });
    return total ? Math.round(have * 100 / total) : 0;
  }
  function renderStats() {
    const sa = data.sections.filter(s => s.status).length, da = data.degrees.filter(d => d.status).length;
    $('#pgStats').innerHTML =
      '<div class="pg-stat"><div class="ic a"><i class="fa-solid fa-layer-group"></i></div><div><b>' + sa + '<small style="font-size:14px;color:#94a3b8"> / ' + data.sections.length + '</small></b><span>Active sections</span></div></div>' +
      '<div class="pg-stat"><div class="ic b"><i class="fa-solid fa-award"></i></div><div><b>' + da + '<small style="font-size:14px;color:#94a3b8"> / ' + data.degrees.length + '</small></b><span>Active degree cards</span></div></div>' +
      '<div class="pg-stat"><div class="ic c"><i class="fa-solid fa-language"></i></div><div><b>' + coverage() + '%</b><span>Translation coverage (5 languages)</span></div></div>';
  }
  function render() {
    renderStats();
    $('#previewLink').href = '../' + level + '-programs.php';
    $$('#mainTabs button').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
    if (tab === 'page') renderPage(); else if (tab === 'sections') renderSections(); else renderDegrees();
  }

  function renderPage() {
    const p = data.page;
    $('#pgView').innerHTML =
      '<form id="pageForm" class="pg-card" enctype="multipart/form-data">' +
      '<div class="pg-card-h"><div><h3>Page content</h3><p>Breadcrumb, banner heading and the introduction block of the public page.</p></div></div>' +
      '<div class="pg-grid2"><div><div class="pg-lbl">Breadcrumb background image</div>' + imgBox(p.breadcrumb_image, 'Change background', 'breadcrumb_image') + '<div class="pg-lbl" style="margin-top:20px">Main image</div>' + imgBox(p.main_image, 'Change image', 'image') + '</div>' +
      '<div>' + langFields('page', PAGE_FIELDS, p.tr) + '</div></div>' +
      '<div class="pg-card-f"><button class="pg-btn pg-btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i>Save changes</button></div></form>';
    const f = $('#pageForm');
    refreshDots(f); bindFilePreview(f);
    f.addEventListener('submit', async e => {
      e.preventDefault();
      const btn = $('button[type=submit]', f); btn.setAttribute('disabled', 1);
      try { const fd = new FormData(f); fd.append('level', level); await api('save_page', fd); toast('Page content saved'); await load(); }
      catch (err) { toast(err.message, 'err'); }
      btn.removeAttribute('disabled');
    });
  }

  function excerpt(s) { return trv(s.tr, 'en', 'content').replace(/\s+/g, ' ').slice(0, 130); }
  function renderSections() {
    const rows = data.sections.map((s, i) => {
      const done = KEYS.filter(l => trv(s.tr, l, 'title').trim() && trv(s.tr, l, 'content').trim()).length;
      return '<div class="pg-row" draggable="true" data-id="' + s.id + '">' +
        '<span class="pg-grip"><i class="fa-solid fa-grip-vertical"></i></span><span class="pg-num">' + (i + 1) + '</span>' +
        '<div class="pg-row-main"><strong>' + esc(trv(s.tr, 'en', 'title')) + '</strong><small>' + esc(excerpt(s)) + '</small></div>' +
        '<span class="pg-chip ' + (done < 5 ? 'warn' : '') + '"><i class="fa-solid fa-language"></i> ' + done + '/5</span>' +
        '<div class="pg-act"><label class="pg-sw" title="Show on website"><input type="checkbox" data-act="toggle" data-type="section" data-id="' + s.id + '"' + (s.status ? ' checked' : '') + '><i></i></label>' +
        '<button type="button" class="pg-ib" data-act="edit-section" data-id="' + s.id + '" title="Edit"><i class="fa-solid fa-pen"></i></button>' +
        '<button type="button" class="pg-ib del" data-act="del-section" data-id="' + s.id + '" title="Delete"><i class="fa-solid fa-trash"></i></button></div></div>';
    }).join('');
    $('#pgView').innerHTML = '<div class="pg-card"><div class="pg-card-h"><div><h3>Content sections</h3><p>Drag to reorder. Each section is a heading and text block shown in this order on the page.</p></div>' +
      '<button type="button" class="pg-btn pg-btn-primary" data-act="add-section"><i class="fa-solid fa-plus"></i>Add section</button></div>' +
      (rows ? '<div class="pg-list" id="sortSections">' + rows + '</div>' : '<div class="pg-empty"><i class="fa-regular fa-folder-open"></i>No sections yet. Import programs.sql or add one.</div>') + '</div>';
    enableSort($('#sortSections'), 'section');
  }
  function renderDegrees() {
    const cards = data.degrees.map(d => {
      const done = KEYS.filter(l => trv(d.tr, l, 'title').trim()).length;
      return '<div class="pg-dc" draggable="true" data-id="' + d.id + '"><div class="th"><img src="../' + esc(d.image) + '" alt="" onerror="this.style.opacity=.3">' +
        '<span class="pg-chip ' + (d.status ? '' : 'off') + '">' + (d.status ? 'Visible' : 'Hidden') + '</span></div>' +
        '<div class="bd"><strong>' + esc(trv(d.tr, 'en', 'title')) + '</strong><small><i class="fa-solid fa-link"></i> ' + esc(d.link || 'no link') + '</small>' +
        '<div class="ft"><span class="pg-chip ' + (done < 5 ? 'warn' : '') + '"><i class="fa-solid fa-language"></i> ' + done + '/5</span><div class="pg-act">' +
        '<label class="pg-sw"><input type="checkbox" data-act="toggle" data-type="degree" data-id="' + d.id + '"' + (d.status ? ' checked' : '') + '><i></i></label>' +
        '<button type="button" class="pg-ib" data-act="edit-degree" data-id="' + d.id + '"><i class="fa-solid fa-pen"></i></button>' +
        '<button type="button" class="pg-ib del" data-act="del-degree" data-id="' + d.id + '"><i class="fa-solid fa-trash"></i></button></div></div></div></div>';
    }).join('');
    $('#pgView').innerHTML = '<div class="pg-card"><div class="pg-card-h"><div><h3>Degree programs</h3><p>Cards shown in the degree list. Drag to reorder.</p></div>' +
      '<button type="button" class="pg-btn pg-btn-primary" data-act="add-degree"><i class="fa-solid fa-plus"></i>Add degree</button></div>' +
      (cards ? '<div class="pg-dgrid" id="sortDegrees">' + cards + '</div>' : '<div class="pg-empty"><i class="fa-solid fa-award"></i>No degree cards yet.</div>') + '</div>';
    enableSort($('#sortDegrees'), 'degree');
  }

  /* ---------- drag sort ---------- */
  function enableSort(box, type) {
    if (!box) return;
    const sel = type === 'section' ? '.pg-row' : '.pg-dc';
    let drag = null;
    box.addEventListener('dragstart', e => {
      const it = e.target.closest(sel); if (!it) return;
      drag = it; it.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', it.dataset.id);
    });
    box.addEventListener('dragover', e => {
      if (!drag) return; e.preventDefault();
      const over = e.target.closest(sel); if (!over || over === drag) return;
      const r = over.getBoundingClientRect();
      const before = type === 'section' ? e.clientY < r.top + r.height / 2 : e.clientX < r.left + r.width / 2;
      box.insertBefore(drag, before ? over : over.nextSibling);
    });
    box.addEventListener('dragend', async () => {
      if (!drag) return; drag.classList.remove('dragging'); drag = null;
      const ids = $$(sel, box).map(x => +x.dataset.id);
      const fd = new FormData(); fd.append('type', type); fd.append('ids', JSON.stringify(ids));
      try { await api('reorder', fd); toast('Order updated'); await load(); } catch (err) { toast(err.message, 'err'); }
    });
  }

  /* ---------- section / degree editors ---------- */
  function editSection(id) {
    const s = id ? data.sections.find(x => x.id == id) : { id: 0, status: 1, tr: {} };
    openModal(id ? 'Edit section' : 'Add section',
      '<input type="hidden" name="id" value="' + s.id + '">' + langFields('section', SECTION_FIELDS, s.tr) +
      '<div class="pg-check"><label class="pg-sw"><input type="checkbox" name="status" value="1"' + (s.status ? ' checked' : '') + '><i></i></label>Show on website</div>',
      async fd => { fd.append('level', level); await api('save_section', fd); closeModal(); toast('Section saved'); await load(); });
  }
  function editDegree(id) {
    const d = id ? data.degrees.find(x => x.id == id) : { id: 0, status: 1, image: '', link: '', tr: {} };
    openModal(id ? 'Edit degree' : 'Add degree',
      '<input type="hidden" name="id" value="' + d.id + '">' +
      '<div style="display:grid;grid-template-columns:230px 1fr;gap:22px"><div><div class="pg-lbl">Card image' + (id ? '' : ' <b style="color:#dc2626">*</b>') + '</div>' + imgBox(d.image) + '</div>' +
      '<div><label class="pg-f"><span>"View Details" link</span><input class="pg-in" name="link" value="' + esc(d.link) + '" placeholder="department-cse.php"></label>' +
      langFields('degree', DEGREE_FIELDS, d.tr) +
      '<div class="pg-check"><label class="pg-sw"><input type="checkbox" name="status" value="1"' + (d.status ? ' checked' : '') + '><i></i></label>Show on website</div></div></div>',
      async fd => { fd.append('level', level); await api('save_degree', fd); closeModal(); toast('Degree saved'); await load(); });
  }

  /* ---------- events ---------- */
  document.addEventListener('click', e => {
    const lv = e.target.closest('#levelSeg button');
    if (lv) { level = lv.dataset.level; $$('#levelSeg button').forEach(b => b.classList.toggle('active', b === lv)); $('#pgView').innerHTML = '<div class="pg-loading"><i class="fa-solid fa-circle-notch fa-spin"></i></div>'; load(); return; }
    const tb = e.target.closest('#mainTabs button');
    if (tb) { tab = tb.dataset.tab; render(); return; }
    const a = e.target.closest('[data-act]'); if (!a || a.type === 'checkbox') return;
    const id = a.dataset.id, act = a.dataset.act;
    if (act === 'add-section') editSection(0);
    else if (act === 'edit-section') editSection(id);
    else if (act === 'add-degree') editDegree(0);
    else if (act === 'edit-degree') editDegree(id);
    else if (act === 'del-section') confirmBox('Delete this section and all its translations? This cannot be undone.', async () => {
      const fd = new FormData(); fd.append('id', id); await api('delete_section', fd); toast('Section deleted'); await load(); });
    else if (act === 'del-degree') confirmBox('Delete this degree card and all its translations? This cannot be undone.', async () => {
      const fd = new FormData(); fd.append('id', id); await api('delete_degree', fd); toast('Degree deleted'); await load(); });
  });
  document.addEventListener('change', async e => {
    const t = e.target.closest('input[data-act=toggle]'); if (!t) return;
    const fd = new FormData(); fd.append('type', t.dataset.type); fd.append('id', t.dataset.id);
    try { await api('toggle', fd); toast('Status updated'); await load(); }
    catch (err) { t.checked = !t.checked; toast(err.message, 'err'); }
  });

  load();
})();
</script>

</body>

</html>