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

$LN_PAGE = 'leftside-notice.php';


$LN_FIELDS = [
    'title' => ['Title', 'input', 1000, 'basic', 'Urgent Admission Notice: Extended Deadline for Submission of Applications'],
    'notice_date' => ['Date (as it should be written)', 'input', 100, 'basic', 'February 14, 2024'],
    'greeting' => ['Greeting', 'input', 255, 'basic', 'Dear Prospective Students,'],
    'subject_line' => ['Subject', 'input', 1000, 'basic', 'Admission Criteria and Requirements for Undergraduate Programs'],
    'intro' => ['Intro paragraph', 'textarea', 10000, 'basic', ''],
    'section1_heading' => ['Section 1 heading', 'input', 255, 'sections', 'Program Offerings'],
    'section1' => ['Section 1 text', 'textarea', 10000, 'sections', ''],
    'section2_heading' => ['Section 2 heading', 'input', 255, 'sections', 'Application Process'],
    'section2' => ['Section 2 text', 'textarea', 10000, 'sections', ''],
    'section3_heading' => ['Section 3 heading', 'input', 255, 'sections', 'Important Dates'],
    'section3' => ['Section 3 text', 'textarea', 10000, 'sections', ''],
    'section4_heading' => ['Section 4 heading', 'input', 255, 'sections', 'Information Session'],
    'section4' => ['Section 4 text', 'textarea', 10000, 'sections', ''],
    'help_text' => ['Help paragraph', 'textarea', 10000, 'closing', ''],
    'closing_text' => ['Closing paragraph', 'textarea', 10000, 'closing', ''],
    'sign_name' => ['Sign name', 'input', 255, 'closing', 'Dr. Adam Smith'],
    'designation' => ['Designation', 'input', 255, 'closing', 'Assistant Professor'],
    'institute' => ['Institute', 'input', 255, 'closing', 'Nexora University'],
    'pdf_text' => ['Download button text', 'input', 100, 'closing', 'Download'],
];
$LN_GROUPS = [
    'basic' => ['fa-circle-info', 'Opening', 'Title, Date, Salutation, and Subject.'],
    'sections' => ['fa-list-ol', 'Sections', 'Heading is optional. If left empty, only the text will be displayed. If the section text is empty, the entire section will be hidden.'],
    'closing' => ['fa-signature', 'Closing and signature', 'The closing text, who signs the notice, and the text on the download button.'],
];

$LN_FILES = [
    'logo' => ['Logo', 'image', 'JPG, PNG, WEBP or SVG, up to 5 MB. Shown at the top of the notice.'],
    'sign_img' => ['Signature', 'image', 'JPG, PNG, WEBP or SVG, up to 5 MB. A PNG with a transparent background looks best.'],
    'pdf_url' => ['Download file', 'pdf', 'PDF, up to 10 MB. Adds a download button under the notice.'],
];
$LN_UPLOAD_DIR = dirname(__DIR__) . '/uploads/notices/';
$LN_UPLOAD_WEB = 'uploads/notices/';


$LN_LABELS_PAGE = [
    'page_title' => ['label' => 'Page title (breadcrumb, browser tab)', 'en' => 'Notice Details'],
    'crumb_home' => ['label' => 'Breadcrumb: Home', 'en' => 'Home'],
    'date_label' => ['label' => '"Date:" label', 'en' => 'Date:'],
    'subject_label' => ['label' => '"Subject:" label', 'en' => 'Subject:'],
    'category_label' => ['label' => '"Category:" label (right side notices)', 'en' => 'Category:'],
    'regards' => ['label' => 'Closing line before the signature', 'en' => 'Best regards,'],
    'download' => ['label' => 'Download button (when the notice has no own text)', 'en' => 'Download'],
    'nf_title' => ['label' => 'Not found: title', 'en' => 'Notice Not Found'],
    'nf_text' => ['label' => 'Not found: message', 'en' => 'No notice found.'],
];
$LN_LABELS_NEWSLETTER = [
    'nl_title' => ['label' => 'Newsletter title', 'en' => 'Don’t Miss Awesome Story From Our Alumni'],
    'nl_placeholder' => ['label' => 'Email box placeholder', 'en' => 'Enter Your mail'],
    'nl_button' => ['label' => 'Button', 'en' => 'Subscribe'],
    'nl_success' => ['label' => 'Message: subscribed', 'en' => 'Subscribed successfully.'],
    'nl_resubscribed' => ['label' => 'Message: subscribed again', 'en' => 'Resubscribed successfully.'],
    'nl_already' => ['label' => 'Message: already subscribed', 'en' => 'Already subscribed.'],
    'nl_required' => ['label' => 'Message: email empty', 'en' => 'Email is required.'],
    'nl_invalid' => ['label' => 'Message: wrong email', 'en' => 'Invalid email.'],
    'nl_failed' => ['label' => 'Message: could not save', 'en' => 'Subscription failed. Please try again.'],
];

/* Section headings filled in for a new notice. */
$LN_DEFAULT_HEADINGS = [
    1 => 'Program Offerings',
    2 => 'Application Process',
    3 => 'Important Dates',
    4 => 'Information Session',
];

/* ---------- Helpers ---------- */
function ln_langs()
{
    return ['en' => 'English', 'bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];
}

function ln_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function ln_attr_json($data)
{
    return ln_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function ln_lower($v)
{
    return function_exists('mb_strtolower') ? mb_strtolower((string)$v, 'UTF-8') : strtolower((string)$v);
}

function ln_cut($v, $max)
{
    return function_exists('mb_substr') ? mb_substr((string)$v, 0, $max, 'UTF-8') : substr((string)$v, 0, $max);
}

function ln_flash($type, $text)
{
    $_SESSION['ln_flash'] = ['type' => $type, 'text' => $text];
}

function ln_back($query = '', $anchor = '')
{
    global $LN_PAGE;
    header('Location: ' . $LN_PAGE . ($query !== '' ? '?' . $query : '') . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function ln_fail($text, $query = '', $anchor = '')
{
    ln_flash('danger', $text);
    ln_back($query, $anchor);
}


function ln_fail_keep($text, $id)
{
    global $LN_FIELDS;
    $keep = [];
    foreach (array_keys($LN_FIELDS) as $f) foreach (array_keys(ln_langs()) as $l) $keep[$f . '_' . $l] = ln_cut((string)($_POST[$f . '_' . $l] ?? ''), 10000);
    $_SESSION['ln_old'] = ['id' => (int)$id, 'values' => $keep];
    ln_fail($text, $id > 0 ? 'edit=' . (int)$id : 'new=1', 'ln-editor');
}

function ln_csrf()
{
    if (empty($_SESSION['ln_csrf'])) $_SESSION['ln_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['ln_csrf'];
}

function ln_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . ln_e(ln_csrf()) . '">';
}

/* One value per language from the form. Inputs: spaces collapse; textareas keep their line breaks. */
function ln_post_langs($name, $max, $multiline)
{
    $out = [];
    foreach (array_keys(ln_langs()) as $l) {
        $v = str_replace(["\r\n", "\r"], "\n", (string)($_POST[$name . '_' . $l] ?? ''));
        $v = $multiline ? trim(preg_replace("/\n{3,}/", "\n\n", $v)) : preg_replace('/\s+/u', ' ', trim($v));
        $out[$l] = ln_cut($v, $max);
    }
    return $out;
}


function ln_col($field, $lang)
{
    return $lang === 'en' ? $field : $field . '_' . $lang;
}


function ln_t(array $row, $field, $lang)
{
    if ($lang !== 'en') {
        $v = trim((string)($row[$field . '_' . $lang] ?? ''));
        if ($v !== '') return $v;
    }
    return trim((string)($row[$field] ?? ''));
}


function ln_pips(array $row, array $fields)
{
    $html = '<span class="nb-pips" title="Translations">';
    foreach (ln_langs() as $l => $name) {
        $missing = 0;
        if ($l === 'en') {
            $missing = trim((string)($row['title'] ?? '')) === '' ? 1 : 0;
        } else {
            foreach ($fields as $f) {
                if (trim((string)($row[$f] ?? '')) === '') continue;
                if (trim((string)($row[$f . '_' . $l] ?? '')) === '') $missing++;
            }
        }
        $html .= '<span class="nb-pip' . ($missing ? '' : ' ok') . '" title="' . ln_e($name)
            . ($missing ? ': ' . $missing . ' text(s) not translated, English is shown' : '') . '">' . strtoupper($l) . '</span>';
    }
    return $html . '</span>';
}


function ln_lang_switch()
{
    $html = '<div class="nb-lang" role="tablist" aria-label="Language">';
    foreach (ln_langs() as $code => $name) {
        $html .= '<button type="button" role="tab" class="nb-seg' . ($code === 'en' ? ' active' : '') . '" data-lang="' . $code . '">'
            . '<i class="dot"></i>' . ln_e($name) . ($code === 'en' ? ' <span class="req">*</span>' : '') . '</button>';
    }
    return $html . '</div>';
}

function ln_lang_input($name, array $values, $maxlength, $placeholder = '', $required = false, $textarea = false)
{
    $html = '';
    foreach (ln_langs() as $code => $label) {
        $ph = $code === 'en' ? $placeholder : 'Empty = English is shown';
        $common = ' data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . ln_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '"'
            . ' placeholder="' . ln_e($ph) . '"' . ($code === 'en' && $required ? ' required' : '')
            . ' aria-label="' . ln_e($label) . '"';
        $value = $values[$code] ?? '';
        $html .= $textarea
            ? '<textarea class="nb-textarea"' . $common . ' rows="4">' . ln_e($value) . '</textarea>'
            : '<input type="text" class="nb-input"' . $common . ' value="' . ln_e($value) . '">';
    }
    return $html;
}


function ln_src($path)
{
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('~^(https?:)?//~i', $path)) return $path;
    return '../' . ltrim($path, '/');
}


function ln_upload($field, $kind, &$error)
{
    global $LN_UPLOAD_DIR, $LN_UPLOAD_WEB;
    $error = '';
    $input = 'file_' . $field;
    if (!isset($_FILES[$input]) || $_FILES[$input]['error'] === UPLOAD_ERR_NO_FILE) return '';
    $f = $_FILES[$input];
    $max = $kind === 'pdf' ? 10 : 5;
    if ($f['error'] === UPLOAD_ERR_INI_SIZE) {
        $error = 'The file is larger than the server allows (upload_max_filesize = ' . ini_get('upload_max_filesize') . ' in php.ini).';
        return '';
    }
    if ($f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > $max * 1024 * 1024) {
        $error = 'The file is larger than ' . $max . ' MB.';
        return '';
    }
    if ($f['error'] !== UPLOAD_ERR_OK) { $error = 'The upload did not finish.'; return ''; }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 2048);
    $ext = '';
    if ($kind === 'pdf') {
        if ($mime === 'application/pdf' && strpos($head, '%PDF') === 0) $ext = 'pdf';
        if ($ext === '') { $error = 'Only PDF files can be used for the download button.'; return ''; }
    } else {
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (isset($types[$mime])) {
            $ext = $types[$mime];
        } elseif (stripos($head, '<svg') !== false && preg_match('/\.svg$/i', (string)$f['name'])) {
            /* SVG is text: refuse anything that could run code when the file is opened on its own. */
            $svg = (string)file_get_contents($f['tmp_name']);
            if (preg_match('/<\s*(script|foreignObject|iframe|embed|object)\b|\bon[a-z]+\s*=|javascript:/i', $svg)) {
                $error = 'This SVG contains scripts and cannot be used. Save it again without scripts or use a PNG.';
                return '';
            }
            $ext = 'svg';
        }
        if ($ext === '') { $error = 'Only JPG, PNG, WEBP or SVG images can be used.'; return ''; }
    }

    if (!is_dir($LN_UPLOAD_DIR)) @mkdir($LN_UPLOAD_DIR, 0775, true);
    if (!is_dir($LN_UPLOAD_DIR) || !is_writable($LN_UPLOAD_DIR)) { $error = 'The folder ' . $LN_UPLOAD_WEB . ' cannot be written to.'; return ''; }
    $name = 'notice-' . str_replace('_', '-', $field) . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $LN_UPLOAD_DIR . $name)) { $error = 'The file could not be saved on the server.'; return ''; }
    return $LN_UPLOAD_WEB . $name;
}


function ln_delete_upload($conn, $path)
{
    global $LN_UPLOAD_WEB;
    $path = (string)$path;
    if ($path === '' || strpos($path, $LN_UPLOAD_WEB) !== 0 || strpos($path, '..') !== false) return;
    if (ln_rows($conn, "SELECT id FROM left_notices WHERE logo = ? OR sign_img = ? OR pdf_url = ? LIMIT 1", 'sss', [$path, $path, $path])) return;
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) @unlink($disk);
}

function ln_exec($conn, $sql, $types = '', array $params = [])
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

function ln_rows($conn, $sql, $types = '', array $params = [])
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

function ln_label_save($conn, $key, array $text)
{
    return ln_exec($conn, "INSERT INTO notice_details_labels (label_key, text_en, text_bn, text_fr, text_es, text_ru) VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE text_en = VALUES(text_en), text_bn = VALUES(text_bn), text_fr = VALUES(text_fr), text_es = VALUES(text_es), text_ru = VALUES(text_ru)",
        'ssssss', [$key, $text['en'], $text['bn'], $text['fr'], $text['es'], $text['ru']]);
}

$lnDbError = '';
try {
    $lnCheck = mysqli_query($conn, "SHOW COLUMNS FROM left_notices LIKE 'section4_heading_ru'");
    if (!$lnCheck || !mysqli_num_rows($lnCheck)) throw new Exception('missing');
    if (!mysqli_query($conn, "SELECT 1 FROM notice_details_labels LIMIT 1")) throw new Exception('missing');
} catch (Throwable $e) {
    $lnDbError = 'The new notice columns were not found. Import notice_details.sql in phpMyAdmin first.';
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($lnDbError !== '') ln_fail($lnDbError);
    /* PHP drops the whole form when the upload is bigger than post_max_size. */
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        ln_fail('The files are larger than the server allows (' . ini_get('post_max_size') . ' in total). Choose smaller files and save again.', '', 'ln-editor');
    }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(ln_csrf(), $_POST['csrf'])) ln_fail('Your session expired. Please try again.');
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        /* ----- add / edit one notice ----- */
        case 'notice_save':
            if ($id > 0 && !ln_rows($conn, "SELECT id FROM left_notices WHERE id = ?", 'i', [$id])) ln_fail('This notice was deleted in the meantime.', '', 'ln-list');
            $data = [];
            foreach ($LN_FIELDS as $field => $info) {
                $vals = ln_post_langs($field, $info[2], $info[1] === 'textarea');
                if ($vals['en'] === '') {
                    if ($field === 'title') ln_fail_keep('Write the English title. It is shown when a translation is empty.', $id);
                    foreach (['bn', 'fr', 'es', 'ru'] as $l) {
                        if ($vals[$l] !== '') ln_fail_keep('Write the English "' . $info[0] . '" first. A translation needs its English text.', $id);
                    }
                }
                foreach ($vals as $l => $v) $data[ln_col($field, $l)] = $v;
            }
            $old = $id > 0 ? (ln_rows($conn, "SELECT logo, sign_img, pdf_url FROM left_notices WHERE id = ?", 'i', [$id])[0] ?? []) : [];
            $uploaded = [];
            foreach ($LN_FILES as $field => $info) {
                $new = ln_upload($field, $info[1], $upErr);
                if ($upErr !== '') {
                    foreach ($uploaded as $u) ln_delete_upload($conn, $u);
                    ln_fail_keep($info[0] . ': ' . $upErr . ' Your text is kept; choose the files again.', $id);
                }
                if ($new !== '') {
                    $uploaded[] = $new;
                    $data[$field] = $new;
                } elseif (!empty($_POST['remove_' . $field])) {
                    $data[$field] = '';
                } else {
                    $data[$field] = (string)($old[$field] ?? '');
                }
            }
            $cols = array_keys($data);
            if ($id > 0) {
                $sets = implode(', ', array_map(function ($c) { return "`$c` = ?"; }, $cols));
                $ok = ln_exec($conn, "UPDATE left_notices SET $sets, updated_at = NOW() WHERE id = ?", str_repeat('s', count($cols)) . 'i', array_merge(array_values($data), [$id]));
                $newId = $id;
            } else {
                $ok = ln_exec($conn, "INSERT INTO left_notices (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")",
                    str_repeat('s', count($cols)), array_values($data));
                $newId = $ok ? (int)mysqli_insert_id($conn) : 0;
            }
            if (!$ok) {
                foreach ($uploaded as $u) ln_delete_upload($conn, $u);
                ln_fail_keep('The notice could not be saved. Try again.', $id);
            }
            foreach ($LN_FILES as $field => $info) {
                if ((string)($old[$field] ?? '') !== $data[$field]) ln_delete_upload($conn, $old[$field] ?? '');
            }
            ln_flash('success', $id > 0 ? 'Notice saved.' : 'Notice added. It now opens first on notice-details.php.');
            ln_back('edit=' . $newId, 'ln-editor');

        case 'notice_delete':
            $files = ln_rows($conn, "SELECT logo, sign_img, pdf_url FROM left_notices WHERE id = ?", 'i', [$id])[0] ?? [];
            $ok = $id > 0 && ln_exec($conn, "DELETE FROM left_notices WHERE id = ?", 'i', [$id]);
            if ($ok) foreach ($files as $file) ln_delete_upload($conn, $file);
            ln_flash($ok ? 'success' : 'danger', $ok ? 'Notice deleted.' : 'The notice could not be deleted. Try again.');
            ln_back('', 'ln-list');

        /* ----- page texts ----- */
        case 'labels_save':
            $all = [];
            foreach ($LN_LABELS_PAGE + $LN_LABELS_NEWSLETTER as $key => $info) {
                $vals = ln_post_langs('label_' . $key, 500, false);
                if ($vals['en'] === '') ln_fail('Write the English text for "' . $info['label'] . '".', '', 'ln-texts');
                $all[$key] = $vals;
            }
            $ok = true;
            foreach ($all as $key => $vals) $ok = ln_label_save($conn, $key, $vals) && $ok;
            ln_flash($ok ? 'success' : 'danger', $ok ? 'Page texts saved.' : 'The page texts could not be saved. Try again.');
            ln_back('', 'ln-texts');

        default:
            ln_fail('Unknown action.');
    }
}

/* ---------- Load ---------- */
$lnFlash = $_SESSION['ln_flash'] ?? null;
unset($_SESSION['ln_flash']);
$LN_LANG_LIST = ln_langs();

$lnNotices = [];
$lnLabels = [];
$lnEdit = null;
if ($lnDbError === '') {
    $lnNotices = ln_rows($conn, "SELECT * FROM left_notices ORDER BY id DESC");
    foreach (ln_rows($conn, "SELECT * FROM notice_details_labels") as $r) $lnLabels[$r['label_key']] = $r;
    foreach ($LN_LABELS_PAGE + $LN_LABELS_NEWSLETTER as $key => $info) {
        if (!isset($lnLabels[$key])) {
            ln_label_save($conn, $key, ['en' => $info['en'], 'bn' => '', 'fr' => '', 'es' => '', 'ru' => '']);
            $lnLabels[$key] = ['label_key' => $key, 'text_en' => $info['en'], 'text_bn' => '', 'text_fr' => '', 'text_es' => '', 'text_ru' => ''];
        }
    }
    $lnEditId = (int)($_GET['edit'] ?? 0);
    if ($lnEditId > 0) {
        $lnEdit = ln_rows($conn, "SELECT * FROM left_notices WHERE id = ?", 'i', [$lnEditId])[0] ?? null;
        if (!$lnEdit) $lnFlash = ['type' => 'danger', 'text' => 'Notice #' . $lnEditId . ' no longer exists. The editor below is ready for a new notice.'];
    }
}
$lnNewestId = $lnNotices ? (int)$lnNotices[0]['id'] : 0;

/* Values of the editor: [field][lang] */
$lnForm = [];
foreach ($LN_FIELDS as $field => $info) {
    foreach (array_keys($LN_LANG_LIST) as $l) {
        if ($lnEdit) {
            $lnForm[$field][$l] = (string)($lnEdit[ln_col($field, $l)] ?? '');
        } elseif (preg_match('/^section(\d)_heading$/', $field, $m)) {
            $lnForm[$field][$l] = $l === 'en' ? ($LN_DEFAULT_HEADINGS[(int)$m[1]] ?? '') : '';
        } else {
            $lnForm[$field][$l] = '';
        }
    }
}
$lnFiles = [];
foreach ($LN_FILES as $field => $info) $lnFiles[$field] = $lnEdit ? trim((string)($lnEdit[$field] ?? '')) : '';


$lnOld = $_SESSION['ln_old'] ?? null;
unset($_SESSION['ln_old']);
if ($lnOld && (int)$lnOld['id'] === ($lnEdit ? (int)$lnEdit['id'] : 0)) {
    foreach ($LN_FIELDS as $field => $info) foreach (array_keys($LN_LANG_LIST) as $l) $lnForm[$field][$l] = (string)($lnOld['values'][$field . '_' . $l] ?? '');
}

/* Text of a page label in one language (English when empty). */
function ln_label($key, $lang)
{
    global $lnLabels, $LN_LABELS_PAGE, $LN_LABELS_NEWSLETTER;
    $row = $lnLabels[$key] ?? [];
    $v = trim((string)($row['text_' . $lang] ?? ''));
    if ($v === '') $v = trim((string)($row['text_en'] ?? ''));
    $all = $LN_LABELS_PAGE + $LN_LABELS_NEWSLETTER;
    return $v !== '' ? $v : ($all[$key]['en'] ?? $key);
}

/* Labels the live preview needs, per language. */
$lnPreviewLabels = [];
foreach (array_keys($LN_LANG_LIST) as $l) {
    foreach (['date_label', 'subject_label', 'regards', 'download'] as $k) $lnPreviewLabels[$l][$k] = ln_label($k, $l);
    $digits = trim((string)($lnLabels['digits']['text_' . $l] ?? ''));
    $lnPreviewLabels[$l]['digits'] = $digits !== '' ? $digits : '0123456789';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Left Side Notices</title>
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
    background-image: linear-gradient(45deg, #f1f3f6 25%, transparent 25%, transparent 75%, #f1f3f6 75%),
      linear-gradient(45deg, #f1f3f6 25%, transparent 25%, transparent 75%, #f1f3f6 75%);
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
                <h1>Left side notices</h1>
                <p>Full notices with greeting, sections and signature. notice-details.php opens the newest one; every notice also has its own link.</p>
              </div>
              <?php if (!$lnDbError): ?>
              <div class="nb-head-actions">
                <a class="nb-btn ghost" href="../notice-details.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View page</a>
                <a class="nb-btn primary" href="<?= ln_e($LN_PAGE) ?>?new=1#ln-editor"><i class="fa-solid fa-plus"></i> New notice</a>
              </div>
              <?php endif; ?>
            </header>

            <?php if ($lnFlash): ?>
              <div class="nb-flash <?= $lnFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                <i class="fa-solid <?= $lnFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <span><?= ln_e($lnFlash['text']) ?></span>
                <button type="button" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
              </div>
            <?php endif; ?>
            <?php if ($lnDbError): ?>
              <div class="nb-flash err"><i class="fa-solid fa-database"></i> <span><?= ln_e($lnDbError) ?></span></div>
            <?php else: ?>

            <!-- ===== Saved notices ===== -->
            <section class="nb-panel" id="ln-list">
              <div class="nb-panel-h">
                <div>
                  <h2>Saved notices</h2>
                </div>
              </div>
              <?php if (!$lnNotices): ?>
                <div class="nb-empty"><b>No notice yet</b>Write the first one in the editor below and save it.</div>
              <?php else: ?>
                <div>
                  <?php foreach ($lnNotices as $n): $isOpen = $lnEdit && (int)$lnEdit['id'] === (int)$n['id']; ?>
                    <div class="nb-doc<?= $isOpen ? ' is-open' : '' ?>">
                      <div>
                        <a class="nb-row-title" href="<?= ln_e($LN_PAGE) ?>?edit=<?= (int)$n['id'] ?>#ln-editor"><?= ln_e($n['title']) ?></a>
                        <?php if ((int)$n['id'] === $lnNewestId): ?><span class="nb-flag" title="notice-details.php without an id opens this notice">Opens first</span><?php endif; ?>
                        <div class="nb-row-meta">
                          <?= ln_pips($n, array_keys($LN_FIELDS)) ?>
                          <span class="nb-path">?type=left&amp;id=<?= (int)$n['id'] ?></span>
                          <?php if ($isOpen): ?><span><i class="fa-solid fa-pen"></i> In the editor</span><?php endif; ?>
                        </div>
                      </div>
                      <div class="nb-doc-date"><b><?= ln_e($n['notice_date'] !== '' && $n['notice_date'] !== null ? $n['notice_date'] : '—') ?></b>Notice #<?= (int)$n['id'] ?></div>
                      <div class="nb-row-actions">
                        <a class="nb-icon" href="../notice-details.php?type=left&amp;id=<?= (int)$n['id'] ?>" target="_blank" rel="noopener" title="Open on the website" aria-label="Open on the website"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                        <a class="nb-icon" href="<?= ln_e($LN_PAGE) ?>?edit=<?= (int)$n['id'] ?>#ln-editor" title="Edit" aria-label="Edit"><i class="fa-solid fa-pen"></i></a>
                        <button type="button" class="nb-icon del" title="Delete" aria-label="Delete" data-nb-open="lnDelete" data-nb-fill="<?= ln_attr_json(['id' => (int)$n['id'], '__text' => $n['title']]) ?>"><i class="fa-solid fa-trash"></i></button>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </section>

            <!-- ===== Editor ===== -->
            <form method="post" enctype="multipart/form-data" class="nb-lang-scope" id="ln-editor" data-nb-track data-ln-editor style="scroll-margin-top:80px">
              <?= ln_csrf_field() ?>
              <input type="hidden" name="action" value="notice_save">
              <input type="hidden" name="id" value="<?= $lnEdit ? (int)$lnEdit['id'] : '' ?>">

              <div class="nb-toolbar">
                <h2><?= $lnEdit ? 'Editing notice #' . (int)$lnEdit['id'] : 'New notice' ?><small><?= $lnEdit ? 'notice-details.php?type=left&amp;id=' . (int)$lnEdit['id'] : 'not saved yet' ?></small></h2>
                <div class="nb-toolbar-r">
                  <?= ln_lang_switch() ?>
                  <?php if ($lnEdit): ?>
                    <a class="nb-btn quiet" href="<?= ln_e($LN_PAGE) ?>#ln-list">Close</a>
                  <?php endif; ?>
                  <button type="submit" class="nb-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save notice</button>
                </div>
              </div>

              <div class="nb-work">
                <div class="nb-panel" style="margin:0">
                  <?php foreach ($LN_GROUPS as $group => $g): ?>
                    <div class="nb-part">
                      <h3><?= ln_e($g[1]) ?></h3>
                      <?php if ($g[2] !== ''): ?><p><?= ln_e($g[2]) ?></p><?php endif; ?>

                      <?php if ($group === 'sections'): ?>
                        <?php for ($n = 1; $n <= 4; $n++): ?>
                          <div class="nb-sec">
                            <div class="nb-sec-n" aria-hidden="true"><?= $n ?></div>
                            <div>
                              <div class="nb-field">
                                <label>Heading</label>
                                <?= ln_lang_input('section' . $n . '_heading', $lnForm['section' . $n . '_heading'], 255, $LN_FIELDS['section' . $n . '_heading'][4]) ?>
                              </div>
                              <div class="nb-field">
                                <label>Text</label>
                                <?= ln_lang_input('section' . $n, $lnForm['section' . $n], 10000, '', false, true) ?>
                              </div>
                            </div>
                          </div>
                        <?php endfor; ?>
                      <?php else: ?>
                        <div class="<?= $group === 'closing' ? 'nb-grid-2' : '' ?>">
                          <?php foreach ($LN_FIELDS as $field => $info): if ($info[3] !== $group) continue;
                            $wide = $info[1] === 'textarea' || in_array($field, ['title', 'subject_line'], true);
                          ?>
                            <div class="nb-field"<?= $group === 'closing' && $wide ? ' style="grid-column:1/-1"' : '' ?>>
                              <label><?= ln_e($info[0]) ?><?= $field === 'title' ? ' <span class="req">*</span>' : '' ?></label>
                              <?= ln_lang_input($field, $lnForm[$field], $info[2], $info[4], $field === 'title', $info[1] === 'textarea') ?>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>

                  <div class="nb-part">
                    <h3>Logo, signature and file <small>same in every language</small></h3>
                    <p>Choose a file from your computer. It is uploaded when you save the notice. An empty slot is hidden on the website.</p>
                    <div class="nb-files">
                    <?php foreach ($LN_FILES as $field => $info):
                      $cur = $lnFiles[$field];
                      $isImg = $info[1] === 'image';
                      $accept = $isImg ? 'image/jpeg,image/png,image/webp,image/svg+xml,.svg' : 'application/pdf,.pdf';
                      $maxMb = $isImg ? 5 : 10;
                    ?>
                      <div class="nb-file<?= $cur !== '' ? ' has-file' : '' ?>" data-ln-file="<?= $field ?>" data-kind="<?= $info[1] ?>" data-max-mb="<?= $maxMb ?>" data-current="<?= ln_e(ln_src($cur)) ?>" data-current-name="<?= ln_e($cur !== '' ? basename($cur) : '') ?>">
                        <div class="nb-file-thumb<?= $isImg ? '' : ' is-pdf' ?>" data-ln-thumb aria-hidden="true">
                          <?php if ($isImg && $cur !== ''): ?>
                            <img src="<?= ln_e(ln_src($cur)) ?>" alt="">
                          <?php else: ?>
                            <i class="fa-regular <?= $isImg ? 'fa-image' : 'fa-file-pdf' ?>"></i>
                          <?php endif; ?>
                        </div>
                        <div class="nb-file-body">
                          <div class="nb-file-top">
                            <label class="nb-file-label" for="ln-file-<?= $field ?>"><?= ln_e($info[0]) ?></label>
                            <span class="nb-file-name" data-ln-name><?= $cur !== '' ? ln_e(basename($cur)) : 'No file' ?></span>
                          </div>
                          <p class="nb-file-hint"><?= ln_e($info[2]) ?></p>
                          <p class="nb-file-error" data-ln-error role="alert" hidden></p>
                          <div class="nb-file-actions">
                            <span class="nb-btn ghost nb-file-pick">
                              <input type="file" id="ln-file-<?= $field ?>" name="file_<?= $field ?>" accept="<?= $accept ?>" data-ln-input>
                              <i class="fa-solid fa-arrow-up-from-bracket"></i> <span data-ln-pick-text><?= $cur !== '' ? 'Replace file' : 'Choose file' ?></span>
                            </span>
                            <button type="button" class="nb-btn quiet" data-ln-undo hidden>Cancel</button>
                            <?php if ($cur !== ''): ?>
                              <?php if (!$isImg): ?><a class="nb-btn quiet" href="<?= ln_e(ln_src($cur)) ?>" target="_blank" rel="noopener">Open</a><?php endif; ?>
                              <label class="nb-file-remove"><input type="checkbox" name="remove_<?= $field ?>" value="1" data-ln-remove> Remove</label>
                            <?php endif; ?>
                          </div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                    </div>
                  </div>
                </div>

                <div class="nb-sheet-wrap">
                  <div class="nb-sheet-label"><span>Preview, as visitors will read it</span><span data-ln-lang-label>English</span></div>
                  <div class="nb-sheet" data-ln-preview></div>
                </div>
              </div>
            </form>

            <!-- ===== Page texts ===== -->
            <form method="post" class="nb-panel nb-lang-scope" id="ln-texts" data-nb-track style="margin-top:22px">
              <?= ln_csrf_field() ?>
              <input type="hidden" name="action" value="labels_save">
              <div class="nb-panel-h">
                <div>
                  <h2>Page texts</h2>
                  <p>Words around the notice, such as the breadcrumb, "Date:" and "Best regards,", and the newsletter box below it. The board texts are on the Right side notices page.</p>
                </div>
                <?= ln_lang_switch() ?>
              </div>
              <?php foreach (['On the notice' => $LN_LABELS_PAGE, 'Newsletter box' => $LN_LABELS_NEWSLETTER] as $groupName => $group): ?>
                <div class="nb-part">
                  <h3><?= ln_e($groupName) ?></h3>
                  <div class="nb-grid-2" style="margin-top:12px">
                    <?php foreach ($group as $key => $info):
                      $vals = [];
                      foreach (array_keys($LN_LANG_LIST) as $l) $vals[$l] = (string)($lnLabels[$key]['text_' . $l] ?? '');
                    ?>
                      <div>
                        <label><?= ln_e($info['label']) ?> <span class="req">*</span></label>
                        <?= ln_lang_input('label_' . $key, $vals, 500, $info['en'], true) ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endforeach; ?>
              <div class="nb-actions-row">
                <button type="submit" class="nb-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save texts</button>
              </div>
            </form>

            <?php endif; ?>
          </div>
        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div><!-- /.page-body-wrapper -->
  </div><!-- /.container-scroller -->

  <?php if (!$lnDbError): ?>
  <div class="nb-veil" data-nb-veil></div>
  <div class="nb-dialog nb" id="lnDelete" role="alertdialog" aria-modal="true" aria-labelledby="lnDeleteTitle" aria-hidden="true">
    <form method="post">
      <?= ln_csrf_field() ?>
      <input type="hidden" name="action" value="notice_delete">
      <input type="hidden" name="id" value="">
      <h2 id="lnDeleteTitle">Delete this notice?</h2>
      <p>It disappears from the website in all 5 languages. This cannot be undone.</p>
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
  <?php if (!$lnDbError): ?>
  <script>
    /* Left side notices: file slots and the live preview in the chosen language (same layout as notice-details.php) */
    (function () {
      "use strict";
      const form = document.querySelector("[data-ln-editor]");
      const sheet = document.querySelector("[data-ln-preview]");
      const langLabel = document.querySelector("[data-ln-lang-label]");
      if (!form || !sheet) return;
      const LABELS = <?= json_encode($lnPreviewLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      const NAMES = <?= json_encode($LN_LANG_LIST, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

      const esc = s => String(s == null ? "" : s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
      const br = s => esc(s).replace(/\n/g, "<br>");
      const val = name => { const el = form.elements[name]; return el ? String(el.value || "").trim() : ""; };
      /* Same rule as the website: the translation, or English when it is empty. */
      const t = (field, lang) => (lang !== "en" && val(field + "_" + lang)) || val(field + "_en");
      /* Numbers in the digits saved for the language (Page texts on the Right side notices page). */
      const num = (n, lang) => {
        const digits = Array.from((LABELS[lang] || LABELS.en).digits || "");
        return digits.length === 10 ? String(n).replace(/\d/g, d => digits[+d]) : String(n);
      };

      /* ---------- file slots ---------- */
      const files = {};
      const TYPES = {
        image: { mime: ["image/jpeg", "image/png", "image/webp", "image/svg+xml"], ext: /\.(jpe?g|png|webp|svg)$/i, msg: "Choose a JPG, PNG, WEBP or SVG image." },
        pdf: { mime: ["application/pdf"], ext: /\.pdf$/i, msg: "Choose a PDF file." }
      };

      form.querySelectorAll("[data-ln-file]").forEach(box => {
        const field = box.dataset.lnFile;
        const kind = box.dataset.kind;
        const maxMb = Number(box.dataset.maxMb) || 5;
        const input = box.querySelector("[data-ln-input]");
        const remove = box.querySelector("[data-ln-remove]");
        const undo = box.querySelector("[data-ln-undo]");
        const thumb = box.querySelector("[data-ln-thumb]");
        const name = box.querySelector("[data-ln-name]");
        const pickText = box.querySelector("[data-ln-pick-text]");
        const error = box.querySelector("[data-ln-error]");
        const current = box.dataset.current || "";
        const currentName = box.dataset.currentName || "";
        let objectUrl = "";

        const showError = msg => { error.textContent = msg; error.hidden = !msg; };
        const icon = () => '<i class="fa-regular ' + (kind === "image" ? "fa-image" : "fa-file-pdf") + '"></i>';

        function paint() {
          const chosen = input.files && input.files[0];
          if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = ""; }
          let src = "", label = "No file", state = "";
          if (chosen) {
            if (kind === "image") objectUrl = URL.createObjectURL(chosen);
            src = kind === "image" ? objectUrl : "#";
            label = chosen.name;
            state = "is-new";
          } else if (current && !(remove && remove.checked)) {
            src = current;
            label = currentName;
          } else if (current) {
            label = currentName + " will be removed";
            state = "is-removed";
          }
          files[field] = src;
          box.classList.toggle("is-new", state === "is-new");
          box.classList.toggle("is-removed", state === "is-removed");
          box.classList.toggle("has-file", src !== "");
          name.textContent = label;
          thumb.innerHTML = kind === "image" && src ? '<img src="' + esc(src) + '" alt="">' : icon();
          if (undo) undo.hidden = !chosen;
          if (pickText) pickText.textContent = chosen || current ? "Replace file" : "Choose file";
          if (remove) {
            if (chosen) remove.checked = false;
            remove.disabled = !!chosen;
          }
        }

        input.addEventListener("change", () => {
          const f = input.files && input.files[0];
          showError("");
          if (f) {
            const okType = TYPES[kind].mime.includes(f.type) || TYPES[kind].ext.test(f.name);
            if (!okType) { showError(TYPES[kind].msg); input.value = ""; }
            else if (f.size > maxMb * 1024 * 1024) { showError("This file is larger than " + maxMb + " MB. Choose a smaller one."); input.value = ""; }
          }
          paint();
          render();
        });
        if (remove) remove.addEventListener("change", () => { paint(); render(); });
        if (undo) undo.addEventListener("click", () => { input.value = ""; showError(""); paint(); render(); input.focus(); });
        paint();
      });

      /* ---------- preview ---------- */
      function render() {
        const lang = form.dataset.lang || "en";
        const L = LABELS[lang] || LABELS.en;
        const colon = lang === "fr" ? " :" : ":";
        if (langLabel) langLabel.textContent = NAMES[lang] || lang;
        const title = t("title", lang);
        let h = "<h4>" + (title ? esc(title) : '<span class="blank">The title appears here</span>') + "</h4>";
        if (files.logo) h += '<img class="logo" src="' + esc(files.logo) + '" alt="">';
        if (t("notice_date", lang)) h += "<p><b>" + esc(L.date_label) + "</b> " + esc(t("notice_date", lang)) + "</p>";
        if (t("greeting", lang)) h += "<p>" + br(t("greeting", lang)) + "</p>";
        if (t("subject_line", lang)) h += "<p><b>" + esc(L.subject_label) + " " + esc(t("subject_line", lang)) + "</b></p>";
        if (t("intro", lang)) h += "<p>" + br(t("intro", lang)) + "</p>";
        for (let n = 1; n <= 4; n++) {
          const text = t("section" + n, lang);
          if (!text) continue;
          const head = t("section" + n + "_heading", lang);
          h += "<p>" + (head ? "<b>" + esc(num(n, lang) + ". " + head + colon) + "</b> " : "") + br(text) + "</p>";
        }
        if (t("help_text", lang)) h += "<p>" + br(t("help_text", lang)) + "</p>";
        if (t("closing_text", lang)) h += "<p>" + br(t("closing_text", lang)) + "</p>";
        const sign = t("sign_name", lang), desig = t("designation", lang), inst = t("institute", lang);
        if (sign || files.sign_img || desig || inst) h += "<p>" + esc(L.regards) + "</p>";
        if (sign) h += "<p><b>" + esc(sign) + "</b></p>";
        if (files.sign_img) h += '<img class="sign" src="' + esc(files.sign_img) + '" alt="">';
        if (desig) h += "<p><b>" + esc(desig) + "</b></p>";
        if (inst) h += "<p><b>" + esc(inst) + "</b></p>";
        if (files.pdf_url) h += '<span class="dl">' + esc(t("pdf_text", lang) || L.download) + ' <i class="fa-regular fa-file-pdf"></i></span>';
        sheet.innerHTML = h;
      }
      form.addEventListener("input", e => { if (!e.target.matches("[data-ln-input],[data-ln-remove]")) render(); });
      form.addEventListener("nb:lang", render);
      render();
    })();
  </script>
  <?php endif; ?>
</body>

</html>