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

$ARS_TABLE      = 'admission_right_side_settings';
$ARS_PAGE       = 'admission-right-side.php';
$ARS_UPLOAD_DIR = dirname(__DIR__) . '/uploads/admission-right-side/';
$ARS_UPLOAD_WEB = 'uploads/admission-right-side/';
$ARS_OVERLAY    = 0.75;

$ARS_LANGS = [
    'en' => 'English',
    'bn' => 'বাংলা',
    'fr' => 'Français',
    'es' => 'Español',
    'ru' => 'Русский',
];

/* Text fields (5 languages) */
$ARS_FIELDS = [
    'menu_heading'      => ['Heading', 'menu', true, 'Admission Contact Info'],
    'admission_label'   => ['Link 1 text', 'menu', false, 'Admission'],
    'tuition_label'     => ['Link 2 text', 'menu', false, 'Tuition Fee'],
    'scholarship_label' => ['Link 3 text', 'menu', false, 'Scholarship'],
    'research_label'    => ['Link 4 text', 'menu', false, 'Research'],
    'event_label'       => ['Link 5 text', 'menu', false, 'Event'],
    'contact_heading'   => ['Heading', 'contact', true, 'Admission Contact Info'],
    'contact_subtitle'  => ['Sub-heading', 'contact', false, 'International Admissions'],
    'contact_label'     => ['"Contact" title', 'contact', true, 'Contact'],
    'social_heading'    => ['"Social Info" title', 'contact', true, 'Social Info:'],
    'event_notice'      => ['Small notice text', 'event', true, 'Open for September & January Intake'],
    'event_title'       => ['Title', 'event', true, 'International Scholarship Opportunities'],
    'event_time'        => ['Time', 'event', false, '10:30 am'],
    'event_place'       => ['Place', 'event', false, 'Yarra Park, UK'],
    'event_date'        => ['Date', 'event', false, 'November 28, 2026'],
    'event_button'      => ['Button text', 'event', true, 'Apply for Scholarship'],
];

$ARS_BOXES = [
    'menu'    => ['Menu box', 'fa-list-ul', 'A link is hidden when its text is empty.'],
    'contact' => ['Contact box (red)', 'fa-address-card', 'Shown in the centre of the red box.'],
    'event'   => ['Event card (dark)', 'fa-calendar-days', 'Empty time / place / date = that line is hidden.'],
];

/* Menu links */
$ARS_LINKS = [
    'link_admission_url'   => 'admission_label',
    'link_tuition_url'     => 'tuition_label',
    'link_scholarship_url' => 'scholarship_label',
    'link_research_url'    => 'research_label',
    'link_event_url'       => 'event_label',
];

$ARS_SOCIAL = [
    'facebook'  => 'Facebook',
    'instagram' => 'Instagram',
    'linkedin'  => 'LinkedIn',
    'pinterest' => 'Pinterest',
    'youtube'   => 'YouTube',
];

/* Default content */
$ARS_DEFAULTS = [
    'contact_email'        => 'nexora.university@info.com',
    'contact_phone'        => '+(61) 485-826-710',
    'email_url'            => 'mailto:nexora.university@info.com',
    'phone_url'            => 'tel:+61485826710',
    'link_admission_url'   => 'admission.php',
    'link_tuition_url'     => 'tuition-fee.php',
    'link_scholarship_url' => 'scholarship.php',
    'link_research_url'    => 'research.php',
    'link_event_url'       => 'event.php',
    'event_button_url'     => 'scholarship.php',
    'facebook_url'         => 'https://www.facebook.com/',
    'instagram_url'        => 'https://www.instagram.com/',
    'linkedin_url'         => 'https://www.linkedin.com/',
    'pinterest_url'        => 'https://www.pinterest.com/',
    'youtube_url'          => 'https://www.youtube.com/',
];

$ARS_DEFAULT_TEXT = [
    'menu_heading'      => ['en' => 'Admission Contact Info', 'bn' => 'ভর্তি যোগাযোগ তথ্য', 'fr' => 'Contacts des admissions', 'es' => 'Información de contacto de admisiones', 'ru' => 'Контакты приёмной комиссии'],
    'admission_label'   => ['en' => 'Admission', 'bn' => 'ভর্তি', 'fr' => 'Admission', 'es' => 'Admisión', 'ru' => 'Поступление'],
    'tuition_label'     => ['en' => 'Tuition Fee', 'bn' => 'টিউশন ফি', 'fr' => 'Frais de scolarité', 'es' => 'Matrícula', 'ru' => 'Стоимость обучения'],
    'scholarship_label' => ['en' => 'Scholarship', 'bn' => 'স্কলারশিপ', 'fr' => 'Bourses', 'es' => 'Becas', 'ru' => 'Стипендии'],
    'research_label'    => ['en' => 'Research', 'bn' => 'গবেষণা', 'fr' => 'Recherche', 'es' => 'Investigación', 'ru' => 'Исследования'],
    'event_label'       => ['en' => 'Event', 'bn' => 'ইভেন্ট', 'fr' => 'Événements', 'es' => 'Eventos', 'ru' => 'События'],
    'contact_heading'   => ['en' => 'Admission Contact Info', 'bn' => 'ভর্তি যোগাযোগ তথ্য', 'fr' => 'Contacts des admissions', 'es' => 'Información de contacto de admisiones', 'ru' => 'Контакты приёмной комиссии'],
    'contact_subtitle'  => ['en' => 'International Admissions', 'bn' => 'আন্তর্জাতিক ভর্তি', 'fr' => 'Admissions internationales', 'es' => 'Admisiones internacionales', 'ru' => 'Международный приём'],
    'contact_label'     => ['en' => 'Contact', 'bn' => 'যোগাযোগ', 'fr' => 'Contact', 'es' => 'Contacto', 'ru' => 'Контакты'],
    'social_heading'    => ['en' => 'Social Info:', 'bn' => 'সোশ্যাল মিডিয়া:', 'fr' => 'Réseaux sociaux :', 'es' => 'Redes sociales:', 'ru' => 'Мы в соцсетях:'],
    'event_notice'      => ['en' => 'Open for September & January Intake', 'bn' => 'সেপ্টেম্বর ও জানুয়ারি ইনটেকে ভর্তি চলছে', 'fr' => 'Inscriptions ouvertes pour les rentrées de septembre et de janvier', 'es' => 'Inscripciones abiertas para septiembre y enero', 'ru' => 'Открыт приём на сентябрьский и январский потоки'],
    'event_title'       => ['en' => 'International Scholarship Opportunities', 'bn' => 'আন্তর্জাতিক স্কলারশিপের সুযোগ', 'fr' => 'Bourses internationales', 'es' => 'Oportunidades de becas internacionales', 'ru' => 'Международные стипендиальные программы'],
    'event_time'        => ['en' => '10:30 am', 'bn' => 'সকাল ১০:৩০', 'fr' => '10 h 30', 'es' => '10:30 a. m.', 'ru' => '10:30'],
    'event_place'       => ['en' => 'Yarra Park, UK', 'bn' => 'ইয়ারা পার্ক, যুক্তরাজ্য', 'fr' => 'Yarra Park, Royaume-Uni', 'es' => 'Yarra Park, Reino Unido', 'ru' => 'Ярра-Парк, Великобритания'],
    'event_date'        => ['en' => 'November 28, 2026', 'bn' => '২৮ নভেম্বর, ২০২৬', 'fr' => '28 novembre 2026', 'es' => '28 de noviembre de 2026', 'ru' => '28 ноября 2026 г.'],
    'event_button'      => ['en' => 'Apply for Scholarship', 'bn' => 'স্কলারশিপের জন্য আবেদন করুন', 'fr' => 'Postuler à une bourse', 'es' => 'Solicitar una beca', 'ru' => 'Подать заявку на стипендию'],
];

/* ---------- Helpers ---------- */
function ars_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function ars_flash($type, $text)
{
    $_SESSION['ars_flash'] = ['type' => $type, 'text' => $text];
}

function ars_back($page)
{
    header('Location: ' . $page);
    exit();
}

function ars_csrf()
{
    if (empty($_SESSION['ars_csrf'])) {
        $_SESSION['ars_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['ars_csrf'];
}

function ars_exec($conn, $sql, $types = '', array $params = [])
{
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return false;
        }
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

/* Text in one language, falling back to English */
function ars_t(array $row, $key, $lang)
{
    $v = trim((string)($row[$key . '_' . $lang] ?? ''));
    return $v !== '' ? $v : trim((string)($row[$key . '_en'] ?? ''));
}

/* Website link: a page of this site */
function ars_url_ok($url, $allowRelative = true)
{
    if ($url === '' || $url === '#') {
        return true;
    }
    if (preg_match('~^https?://[^\s<>"\']+$~i', $url)) {
        return true;
    }
    return $allowRelative
        && preg_match('~^[a-z0-9_\-./?=&%#]+$~i', $url)
        && !preg_match('~^[a-z][a-z0-9+.\-]*:~i', $url);
}

/* Telephone */
function ars_tel_href($phone)
{
    $digits = preg_replace('/[^0-9+]/', '', (string)$phone);
    return $digits === '' ? '' : 'tel:' . $digits;
}

/* Remove a file only if it was uploaded through this page. */
function ars_delete_upload($path, $web)
{
    $path = (string)$path;
    if ($path !== '' && strpos($path, $web) === 0) {
        $disk = dirname(__DIR__) . '/' . $path;
        if (is_file($disk)) {
            @unlink($disk);
        }
    }
}

/* UPDATE */
function ars_update($conn, $table, array $data)
{
    $sets = [];
    foreach (array_keys($data) as $c) {
        $sets[] = "`$c` = ?";
    }
    return ars_exec(
        $conn,
        "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE id = 1",
        str_repeat('s', count($data)),
        array_map('strval', array_values($data))
    );
}

/* Every column with its default value (texts in 5 languages + contact + links). */
function ars_default_columns(array $defaults, array $text, array $langs)
{
    $out = $defaults;
    foreach ($text as $k => $values) {
        foreach (array_keys($langs) as $l) {
            $out[$k . '_' . $l] = $values[$l] ?? '';
        }
    }
    return $out;
}

/* ---------- Load (and create the row if it is missing) ---------- */
$arsDbError = '';
$ars        = [];

try {
    $res = mysqli_query($conn, "SELECT * FROM `$ARS_TABLE` WHERE id = 1 LIMIT 1");
    $ars = ($res && ($row = mysqli_fetch_assoc($res))) ? $row : [];
    if (!$ars) {
        $cols = ars_default_columns($ARS_DEFAULTS, $ARS_DEFAULT_TEXT, $ARS_LANGS);
        ars_exec(
            $conn,
            "INSERT INTO `$ARS_TABLE` (`id`, `" . implode('`, `', array_keys($cols)) . "`) VALUES (1, "
            . implode(', ', array_fill(0, count($cols), '?')) . ")",
            str_repeat('s', count($cols)),
            array_values($cols)
        );
        $res = mysqli_query($conn, "SELECT * FROM `$ARS_TABLE` WHERE id = 1 LIMIT 1");
        $ars = ($res && ($row = mysqli_fetch_assoc($res))) ? $row : [];
    }
} catch (Throwable $e) {
    $ars = [];
}

if (!$ars) {
    $arsDbError = 'Table `' . $ARS_TABLE . '` was not found. Import admission_right_side.sql in phpMyAdmin.';
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
$arsErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($arsDbError !== '') {
        ars_flash('danger', $arsDbError);
        ars_back($ARS_PAGE);
    }

    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(ars_csrf(), $_POST['csrf'])) {
        ars_flash('danger', 'Your session expired. Please try again.');
        ars_back($ARS_PAGE);
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'toggle') {
        $ok = ars_exec($conn, "UPDATE `$ARS_TABLE` SET status = IF(status = 'Active', 'Inactive', 'Active') WHERE id = 1");
        ars_flash(
            $ok ? 'success' : 'danger',
            $ok
                ? (($ars['status'] ?? 'Active') === 'Active' ? 'Sidebar hidden on the website (Inactive).' : 'Sidebar shown on the website (Active).')
                : 'Could not change the status.'
        );
        ars_back($ARS_PAGE);
    }

    if ($action === 'reset') {
        // Texts, contact and links go back to the defaults; the uploaded image is kept.
        $ok = ars_update($conn, $ARS_TABLE, ars_default_columns($ARS_DEFAULTS, $ARS_DEFAULT_TEXT, $ARS_LANGS));
        ars_flash(
            $ok ? 'success' : 'danger',
            $ok ? 'Default content restored (5 languages). The background image was kept.' : 'Could not restore the defaults.'
        );
        ars_back($ARS_PAGE);
    }

    if ($action === 'save') {
        $v = [];

        /* Texts */
        foreach ($ARS_LANGS as $l => $lname) {
            foreach ($ARS_FIELDS as $k => $f) {
                $v[$k . '_' . $l] = trim((string)($_POST[$k . '_' . $l] ?? ''));
                if ($l === 'en' && $f[2] && $v[$k . '_en'] === '') {
                    $arsErrors[] = 'English "' . $ARS_BOXES[$f[1]][0] . ' → ' . $f[0] . '" is required.';
                }
            }
        }

        /* Contact */
        $v['contact_email'] = mb_substr(trim((string)($_POST['contact_email'] ?? '')), 0, 190);
        $v['contact_phone'] = mb_substr(trim((string)($_POST['contact_phone'] ?? '')), 0, 100);
        if ($v['contact_email'] !== '' && !filter_var($v['contact_email'], FILTER_VALIDATE_EMAIL)) {
            $arsErrors[] = 'Please enter a valid email address.';
        }

        // A link that was built automatically from the old email / phone follows the new one.
        $oldEmail = trim((string)($ars['contact_email'] ?? ''));
        $oldPhone = trim((string)($ars['contact_phone'] ?? ''));

        $v['email_url'] = trim((string)($_POST['email_url'] ?? ''));
        if (strcasecmp($v['email_url'], 'mailto:' . $oldEmail) === 0) {
            $v['email_url'] = '';
        }
        if ($v['email_url'] === '' && $v['contact_email'] !== '') {
            $v['email_url'] = 'mailto:' . $v['contact_email'];
        }
        if ($v['email_url'] !== '' && !preg_match('~^mailto:[^\s<>"\']+$~i', $v['email_url']) && !ars_url_ok($v['email_url'], false)) {
            $arsErrors[] = 'Email link must start with mailto: (or leave it empty to build it from the email).';
        }

        $v['phone_url'] = trim((string)($_POST['phone_url'] ?? ''));
        if ($v['phone_url'] === ars_tel_href($oldPhone)) {
            $v['phone_url'] = '';
        }
        if ($v['phone_url'] === '') {
            $v['phone_url'] = ars_tel_href($v['contact_phone']);
        }
        if ($v['phone_url'] !== '' && !preg_match('~^tel:\+?[0-9]+$~', $v['phone_url'])) {
            $arsErrors[] = 'Phone link must look like tel:+61485826710 (or leave it empty to build it from the number).';
        }

        /* Menu links + event button */
        foreach (array_merge(array_keys($ARS_LINKS), ['event_button_url']) as $k) {
            $v[$k] = trim((string)($_POST[$k] ?? ''));
            if (!ars_url_ok($v[$k])) {
                $arsErrors[] = 'Link "' . $v[$k] . '" is not valid. Use a page like admission.php, # or https://...';
            }
        }

        /* Social */
        foreach ($ARS_SOCIAL as $sn => $sname) {
            $v[$sn . '_url'] = trim((string)($_POST[$sn . '_url'] ?? ''));
            if (!ars_url_ok($v[$sn . '_url'], false)) {
                $arsErrors[] = $sname . ' link must start with https:// (or leave it empty to hide the icon).';
            }
        }

        /* Background image */
        $oldImage = (string)($ars['event_image'] ?? '');
        $newImage = $oldImage;
        $uploaded = false;

        if (!$arsErrors && isset($_FILES['event_image']) && $_FILES['event_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f     = $_FILES['event_image'];
            $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if ($f['error'] !== UPLOAD_ERR_OK) {
                $arsErrors[] = 'Image upload failed. Please choose the image again.';
            } elseif ($f['size'] > 5 * 1024 * 1024) {
                $arsErrors[] = 'Image must be 5 MB or smaller.';
            } else {
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
                if (!isset($types[$mime])) {
                    $arsErrors[] = 'Only JPG, PNG and WEBP images are allowed.';
                } else {
                    if (!is_dir($ARS_UPLOAD_DIR)) {
                        @mkdir($ARS_UPLOAD_DIR, 0775, true);
                    }
                    $name = 'admission-sidebar-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $types[$mime];
                    if (is_dir($ARS_UPLOAD_DIR) && is_writable($ARS_UPLOAD_DIR) && move_uploaded_file($f['tmp_name'], $ARS_UPLOAD_DIR . $name)) {
                        $newImage = $ARS_UPLOAD_WEB . $name;
                        $uploaded = true;
                    } else {
                        $arsErrors[] = 'Upload folder is not writable: ' . $ARS_UPLOAD_WEB;
                    }
                }
            }
        } elseif (!empty($_POST['remove_image'])) {
            $newImage = '';
        }

        $v['event_image'] = $newImage;

        if (!$arsErrors) {
            if (ars_update($conn, $ARS_TABLE, $v)) {
                if ($newImage !== $oldImage) {
                    ars_delete_upload($oldImage, $ARS_UPLOAD_WEB);
                }
                ars_flash('success', 'Admission sidebar saved.');
                ars_back($ARS_PAGE);
            }
            $arsErrors[] = 'Could not save the settings. Please try again.';
        }

        if ($uploaded) {
            ars_delete_upload($newImage, $ARS_UPLOAD_WEB); // nothing saved -> drop the new file
        }

        // Show the form again with what was typed.
        $v['event_image'] = $oldImage;
        $ars              = array_merge($ars, $v);
    }
}

$arsFlash = $_SESSION['ars_flash'] ?? null;
unset($_SESSION['ars_flash']);

$arsActive   = ($ars['status'] ?? 'Active') === 'Active';
$arsImage    = trim((string)($ars['event_image'] ?? ''));
$arsImageSrc = $arsImage !== '' && is_file(dirname(__DIR__) . '/' . $arsImage) ? '../' . $arsImage : '';

/* Missing translations per language (for the tab badges). */
$arsMissing = [];
foreach ($ARS_LANGS as $l => $lname) {
    $arsMissing[$l] = 0;
    if ($l === 'en') {
        continue;
    }
    foreach ($ARS_FIELDS as $k => $f) {
        if (trim((string)($ars[$k . '_en'] ?? '')) !== '' && trim((string)($ars[$k . '_' . $l] ?? '')) === '') {
            $arsMissing[$l]++;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Admission Right Side &middot; Admin Panel</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <?php
  $favFile = __DIR__ . '/images/fav.png';
  $favUrl  = 'images/fav.png' . (is_file($favFile) ? '?v=' . filemtime($favFile) : '');
  ?>
  <link rel="icon" type="image/png" href="<?= $favUrl ?>">
  <link rel="shortcut icon" type="image/png" href="<?= $favUrl ?>">
  <link rel="apple-touch-icon" href="<?= $favUrl ?>">
  <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
    /* ===== Modern admin styling (scoped to .bd-*) ===== */
    :root {
      --bd-bg: #ffffff;
      --bd-surface: #fff;
      --bd-border: #e6e9f2;
      --bd-border-strong: #d4d9e6;
      --bd-text: #0f172a;
      --bd-muted: #64748b;
      --bd-primary: #4f46e5;
      --bd-primary-600: #4338ca;
      --bd-primary-soft: #eef0ff;
      --bd-success: #16a34a;
      --bd-danger: #e11d48;
      --bd-radius: 16px;
      --bd-shadow: 0 1px 2px rgba(15, 23, 42, .04), 0 8px 24px -12px rgba(15, 23, 42, .10);
    }

    .main-panel .content-wrapper.bd-wrapper {
      background: var(--bd-bg);
      font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
      color: var(--bd-text);
      padding: 28px 32px 0;
    }

    .bd-page {
      max-width: 1280px;
      margin: 0 auto;
    }

    .bd-page * {
      box-sizing: border-box;
    }

    /* Header */
    .bd-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      gap: 20px;
      flex-wrap: wrap;
      margin-bottom: 24px;
    }

    .bd-crumbs {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 12.5px;
      color: var(--bd-muted);
      margin-bottom: 10px;
      flex-wrap: wrap;
    }

    .bd-crumbs a {
      color: var(--bd-muted);
      text-decoration: none;
    }

    .bd-crumbs a:hover {
      color: var(--bd-primary);
    }

    .bd-crumbs .fa-chevron-right {
      font-size: 9px;
      opacity: .6;
    }

    .bd-crumbs strong {
      color: var(--bd-text);
      font-weight: 600;
    }

    .bd-h1 {
      font-size: 28px;
      font-weight: 700;
      letter-spacing: -.02em;
      margin: 0 0 4px;
      color: var(--bd-text);
    }

    .bd-sub {
      margin: 0;
      color: var(--bd-muted);
      font-size: 14px;
    }

    .bd-status {
      display: flex;
      align-items: center;
      gap: 12px;
      background: var(--bd-surface);
      border: 1px solid var(--bd-border);
      padding: 8px 8px 8px 14px;
      border-radius: 999px;
      box-shadow: var(--bd-shadow);
    }

    .bd-pill {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      font-size: 13px;
      font-weight: 600;
    }

    .bd-dot {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: currentColor;
      position: relative;
    }

    .bd-pill.is-active {
      color: var(--bd-success);
    }

    .bd-pill.is-active .bd-dot::after {
      content: "";
      position: absolute;
      inset: -4px;
      border-radius: 50%;
      background: currentColor;
      opacity: .25;
      animation: bdPulse 1.8s infinite;
    }

    .bd-pill.is-inactive {
      color: var(--bd-danger);
    }

    @keyframes bdPulse {
      0% {
        transform: scale(.6);
        opacity: .4;
      }

      100% {
        transform: scale(1.6);
        opacity: 0;
      }
    }

    .bd-switch-form {
      margin: 0;
    }

    .bd-switch {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      border: 0;
      background: #f1f3f9;
      color: var(--bd-text);
      padding: 6px 14px 6px 8px;
      border-radius: 999px;
      cursor: pointer;
      font-size: 13px;
      font-weight: 600;
      transition: background .2s;
    }

    .bd-switch:hover {
      background: #e7eaf4;
    }

    .bd-switch-track {
      width: 34px;
      height: 20px;
      border-radius: 999px;
      background: #cbd2e1;
      position: relative;
      transition: background .2s;
    }

    .bd-switch-thumb {
      position: absolute;
      top: 2px;
      left: 2px;
      width: 16px;
      height: 16px;
      border-radius: 50%;
      background: #fff;
      box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
      transition: transform .2s;
    }

    .bd-switch.on .bd-switch-track {
      background: var(--bd-success);
    }

    .bd-switch.on .bd-switch-thumb {
      transform: translateX(14px);
    }

    /* Layout */
    .bd-layout {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 380px;
      gap: 24px;
      align-items: start;
    }

    .bd-aside {
      display: flex;
      flex-direction: column;
      gap: 24px;
    }

    @media (max-width: 1199px) {
      .bd-layout {
        grid-template-columns: 1fr;
      }
    }

    /* Cards */
    .bd-card {
      background: var(--bd-surface);
      border: 1px solid var(--bd-border);
      border-radius: var(--bd-radius);
      padding: 24px;
      box-shadow: var(--bd-shadow);
    }

    .bd-card-head {
      display: flex;
      align-items: center;
      gap: 14px;
      margin-bottom: 20px;
    }

    .bd-card-head h2 {
      font-size: 16px;
      font-weight: 700;
      margin: 0;
      color: var(--bd-text);
      letter-spacing: -.01em;
    }

    .bd-card-head p {
      margin: 2px 0 0;
      font-size: 12.5px;
      color: var(--bd-muted);
    }

    .bd-icon {
      width: 42px;
      height: 42px;
      border-radius: 12px;
      display: grid;
      place-items: center;
      font-size: 17px;
      flex: none;
    }

    .bd-icon-blue {
      background: #e0ecff;
      color: #2563eb;
    }

    .bd-icon-violet {
      background: #efe9ff;
      color: #7c3aed;
    }

    .bd-icon-green {
      background: #dcf7e6;
      color: #16a34a;
    }

    .bd-icon-pink {
      background: #ffe4ee;
      color: #e11d48;
    }

    /* Tabs */
    .bd-tabs {
      display: flex;
      gap: 4px;
      padding: 4px;
      background: #f1f3f9;
      border-radius: 12px;
      margin-bottom: 24px;
      overflow-x: auto;
      scrollbar-width: none;
    }

    .bd-tabs::-webkit-scrollbar {
      display: none;
    }

    .bd-tab {
      flex: 1 0 auto;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      border: 0;
      background: transparent;
      padding: 9px 16px;
      border-radius: 9px;
      font-size: 13.5px;
      font-weight: 600;
      color: var(--bd-muted);
      cursor: pointer;
      white-space: nowrap;
      transition: all .15s;
    }

    .bd-tab:hover {
      color: var(--bd-text);
    }

    .bd-tab-code {
      font-size: 10px;
      font-weight: 700;
      letter-spacing: .05em;
      padding: 2px 6px;
      border-radius: 6px;
      background: rgba(15, 23, 42, .07);
    }

    .bd-tab.active {
      background: #fff;
      color: var(--bd-primary);
      box-shadow: 0 1px 3px rgba(15, 23, 42, .12);
    }

    .bd-tab.active .bd-tab-code {
      background: var(--bd-primary-soft);
      color: var(--bd-primary);
    }

    .bdr-panel {
      display: none;
      animation: bdFade .25s ease;
    }

    .bdr-panel.active {
      display: block;
    }

    @keyframes bdFade {
      from {
        opacity: 0;
        transform: translateY(4px);
      }

      to {
        opacity: 1;
        transform: none;
      }
    }

    /* Field groups */
    .bd-group + .bd-group {
      margin-top: 26px;
      padding-top: 24px;
      border-top: 1px dashed var(--bd-border);
    }

    .bd-group-title {
      font-size: 11.5px;
      text-transform: uppercase;
      letter-spacing: .08em;
      color: var(--bd-muted);
      font-weight: 700;
      margin: 0 0 14px;
    }

    .bd-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 16px 18px;
    }

    .bd-stack {
      display: flex;
      flex-direction: column;
      gap: 16px;
    }

    @media (max-width: 767px) {
      .bd-grid {
        grid-template-columns: 1fr;
      }

      .main-panel .content-wrapper.bd-wrapper {
        padding: 20px 14px 0;
      }

      .bd-card {
        padding: 18px;
      }
    }

    /* Inputs */
    .bd-field label {
      display: block;
      font-size: 12.5px;
      font-weight: 600;
      color: #334155;
      margin-bottom: 6px;
    }

    .bd-field input[type=text] {
      width: 100%;
      height: 42px;
      padding: 0 14px;
      border: 1px solid var(--bd-border-strong);
      border-radius: 10px;
      background: #fff;
      font-size: 14px;
      color: var(--bd-text);
      transition: border-color .15s, box-shadow .15s;
      outline: 0;
    }

    .bd-field input[type=text]:hover {
      border-color: #b9c1d4;
    }

    .bd-field input[type=text]:focus {
      border-color: var(--bd-primary);
      box-shadow: 0 0 0 4px rgba(79, 70, 229, .14);
    }

    .bd-input-icon {
      position: relative;
    }

    .bd-input-icon > i {
      position: absolute;
      left: 14px;
      top: 50%;
      transform: translateY(-50%);
      color: #94a3b8;
      font-size: 14px;
      width: 16px;
      text-align: center;
      pointer-events: none;
      transition: color .15s;
    }

    .bd-input-icon input {
      padding-left: 40px !important;
    }

    .bd-input-icon:focus-within > i {
      color: var(--bd-primary);
    }

    .bd-social-facebook:focus-within > i {
      color: #1877f2;
    }

    .bd-social-instagram:focus-within > i {
      color: #e4405f;
    }

    .bd-social-linkedin:focus-within > i {
      color: #0a66c2;
    }

    .bd-social-pinterest:focus-within > i {
      color: #e60023;
    }

    .bd-social-youtube:focus-within > i {
      color: #ff0000;
    }

    /* Dropzone */
    .bd-drop {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      position: relative;
      overflow: hidden;
      min-height: 190px;
      border: 2px dashed var(--bd-border-strong);
      border-radius: 14px;
      background: #fafbff;
      cursor: pointer;
      margin: 0;
      transition: all .2s;
      text-align: center;
    }

    .bd-drop:hover,
    .bd-drop.drag {
      border-color: var(--bd-primary);
      background: var(--bd-primary-soft);
    }

    .bd-drop-empty {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
      color: var(--bd-muted);
      padding: 24px;
    }

    .bd-drop-empty i {
      font-size: 30px;
      color: var(--bd-primary);
      margin-bottom: 8px;
    }

    .bd-drop-empty strong {
      color: var(--bd-text);
      font-size: 14px;
    }

    .bd-drop-empty small {
      font-size: 12px;
    }

    .bd-drop.has-image {
      border-style: solid;
      border-color: var(--bd-border);
      background: #0f172a;
      min-height: 0;
    }

    .bd-preview {
      display: block;
      width: 100%;
      max-height: 260px;
      object-fit: cover;
    }

    .bd-drop-change {
      position: absolute;
      right: 10px;
      bottom: 10px;
      background: rgba(15, 23, 42, .78);
      color: #fff;
      font-size: 12px;
      font-weight: 600;
      padding: 7px 12px;
      border-radius: 8px;
      backdrop-filter: blur(4px);
      opacity: 0;
      transform: translateY(4px);
      transition: all .2s;
    }

    .bd-drop.has-image:hover .bd-drop-change {
      opacity: 1;
      transform: none;
    }

    .bd-filename {
      margin: 10px 2px 0;
      font-size: 12px;
      color: var(--bd-muted);
      word-break: break-all;
    }

    .bd-filename i {
      color: var(--bd-success);
      margin-right: 6px;
    }

    /* Buttons */
    .bd-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      height: 42px;
      padding: 0 20px;
      border: 1px solid transparent;
      border-radius: 10px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      transition: all .15s;
      font-family: inherit;
    }

    .bd-btn-block {
      width: 100%;
      margin-top: 14px;
    }

    .bd-btn-primary {
      background: var(--bd-primary);
      color: #fff;
      box-shadow: 0 6px 16px -6px rgba(79, 70, 229, .6);
    }

    .bd-btn-primary:hover {
      background: var(--bd-primary-600);
      color: #fff;
      transform: translateY(-1px);
    }

    .bd-btn-ghost {
      background: #fff;
      color: #334155;
      border-color: var(--bd-border-strong);
    }

    .bd-btn-ghost:hover {
      background: #f1f3f9;
      color: #0f172a;
    }

    .bd-btn-danger-soft {
      background: #fff1f2;
      color: var(--bd-danger);
      border-color: #fecdd3;
    }

    .bd-btn-danger-soft:hover {
      background: var(--bd-danger);
      color: #fff;
      border-color: var(--bd-danger);
    }

    /* Sticky action bar */
    .bd-actionbar {
      position: sticky;
      bottom: 0;
      z-index: 20;
      margin: 28px -32px 0;
      padding: 14px 32px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      background: rgba(255, 255, 255, .85);
      backdrop-filter: saturate(180%) blur(12px);
      border-top: 1px solid var(--bd-border);
    }

    .bd-actions {
      display: flex;
      gap: 10px;
      margin-left: auto;
    }

    .bd-dirty {
      font-size: 13px;
      font-weight: 600;
      color: #b45309;
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    .bd-dirty i {
      font-size: 8px;
      color: #f59e0b;
    }

    @media (max-width: 767px) {
      .bd-actionbar {
        margin: 24px -14px 0;
        padding: 12px 14px;
      }
    }

    /* Toasts */
    .bd-toasts {
      position: fixed;
      top: 84px;
      right: 24px;
      z-index: 1100;
      display: flex;
      flex-direction: column;
      gap: 10px;
      max-width: calc(100vw - 32px);
    }

    .bd-toast {
      display: flex;
      align-items: center;
      gap: 12px;
      min-width: 280px;
      max-width: 420px;
      padding: 14px 16px;
      border-radius: 12px;
      background: #fff;
      border: 1px solid var(--bd-border);
      box-shadow: 0 12px 32px -8px rgba(15, 23, 42, .25);
      font-size: 14px;
      font-weight: 500;
      animation: bdSlide .35s cubic-bezier(.2, .8, .2, 1);
    }

    .bd-toast > i:first-child {
      font-size: 18px;
    }

    .bd-toast-success {
      border-left: 4px solid var(--bd-success);
    }

    .bd-toast-success > i:first-child {
      color: var(--bd-success);
    }

    .bd-toast-error {
      border-left: 4px solid var(--bd-danger);
    }

    .bd-toast-error > i:first-child {
      color: var(--bd-danger);
    }

    .bd-toast span {
      flex: 1;
    }

    .bd-toast-close {
      border: 0;
      background: transparent;
      font-size: 20px;
      line-height: 1;
      color: var(--bd-muted);
      cursor: pointer;
      padding: 0 2px;
    }

    .bd-toast.leaving {
      opacity: 0;
      transform: translateX(20px);
      transition: all .3s;
    }

    @keyframes bdSlide {
      from {
        opacity: 0;
        transform: translateX(30px);
      }

      to {
        opacity: 1;
        transform: none;
      }
    }

    /* ---- additions for footer / department pages ---- */
    .bd-col {
      display: flex;
      flex-direction: column;
      gap: 24px;
      min-width: 0;
    }

    .bd-span-2 {
      grid-column: 1 / -1;
    }

    .bd-icon-amber {
      background: #fef3c7;
      color: #d97706;
    }

    .bd-field input[type=email],
    .bd-field input[type=url],
    .bd-field textarea {
      width: 100%;
      padding: 0 14px;
      border: 1px solid var(--bd-border-strong);
      border-radius: 10px;
      background: #fff;
      font-size: 14px;
      color: var(--bd-text);
      transition: border-color .15s, box-shadow .15s;
      outline: 0;
      font-family: inherit;
    }

    .bd-field input[type=email],
    .bd-field input[type=url] {
      height: 42px;
    }

    .bd-field textarea {
      padding: 10px 14px;
      line-height: 1.5;
      resize: vertical;
      min-height: 64px;
    }

    .bd-field input[type=email]:hover,
    .bd-field input[type=url]:hover,
    .bd-field textarea:hover {
      border-color: #b9c1d4;
    }

    .bd-field input[type=email]:focus,
    .bd-field input[type=url]:focus,
    .bd-field textarea:focus {
      border-color: var(--bd-primary);
      box-shadow: 0 0 0 4px rgba(79, 70, 229, .14);
    }

    .bd-help {
      display: block;
      margin-top: 6px;
      font-size: 12px;
      color: var(--bd-muted);
      line-height: 1.45;
    }

    .bd-group-title i {
      margin-right: 6px;
      color: var(--bd-primary);
    }

    .bd-drop-dark.has-image {
      background: #0f172a;
    }

    .bd-drop-dark {
      min-height: 150px;
    }

    .bd-preview-logo {
      max-height: 130px;
      width: auto;
      max-width: 80%;
      object-fit: contain;
      padding: 22px 0;
    }

    .of-active {
      color: var(--bd-success);
    }

    .of-inactive {
      color: var(--bd-danger);
    }

    /* Form toggle */
    .bd-toggle {
      display: flex;
      align-items: center;
      gap: 14px;
      cursor: pointer;
      margin: 0 0 4px;
      padding: 12px 14px;
      border: 1px solid var(--bd-border);
      border-radius: 12px;
      background: #fafbff;
    }

    .bd-toggle input {
      position: absolute;
      opacity: 0;
      width: 0;
      height: 0;
    }

    .bd-toggle-track {
      width: 44px;
      height: 26px;
      border-radius: 999px;
      background: #cbd2e1;
      position: relative;
      flex: none;
      transition: background .2s;
    }

    .bd-toggle-thumb {
      position: absolute;
      top: 3px;
      left: 3px;
      width: 20px;
      height: 20px;
      border-radius: 50%;
      background: #fff;
      box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
      transition: transform .2s;
    }

    .bd-toggle input:checked + .bd-toggle-track {
      background: var(--bd-success);
    }

    .bd-toggle input:checked + .bd-toggle-track .bd-toggle-thumb {
      transform: translateX(18px);
    }

    .bd-toggle input:focus-visible + .bd-toggle-track {
      outline: 3px solid rgba(22, 163, 74, .25);
      outline-offset: 2px;
    }

    .bd-toggle-text {
      display: flex;
      flex-direction: column;
      line-height: 1.3;
    }

    .bd-toggle-text strong {
      font-size: 14px;
    }

    .bd-toggle-text small {
      font-size: 12px;
      color: var(--bd-muted);
    }

    .bd-event-fields {
      margin-top: 18px;
      transition: opacity .2s;
    }

    .bd-event-fields.is-off {
      opacity: .45;
    }

    /* Department chips */
    .bd-toolbar {
      display: flex;
      align-items: center;
      gap: 20px;
      flex-wrap: wrap;
      padding: 16px 20px;
      margin-bottom: 24px;
    }

    .bd-toolbar-label {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .bd-toolbar-label strong {
      display: block;
      font-size: 14px;
    }

    .bd-toolbar-label small {
      display: block;
      font-size: 12px;
      color: var(--bd-muted);
    }

    .bd-toolbar .bd-icon {
      width: 38px;
      height: 38px;
      font-size: 15px;
    }

    .bd-chips {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }

    .bd-chip {
      padding: 8px 16px;
      border-radius: 999px;
      border: 1px solid var(--bd-border-strong);
      background: #fff;
      color: #334155;
      font-size: 13.5px;
      font-weight: 600;
      text-decoration: none;
      transition: all .15s;
    }

    .bd-chip:hover {
      border-color: var(--bd-primary);
      color: var(--bd-primary);
      text-decoration: none;
    }

    .bd-chip.active {
      background: var(--bd-primary);
      border-color: var(--bd-primary);
      color: #fff;
      box-shadow: 0 6px 16px -6px rgba(79, 70, 229, .6);
    }

    .bd-chip.active:hover {
      color: #fff;
    }

    /* page-specific additions */
    .bd-icon-red {
      background: #ffe4e6;
      color: #e11d48;
    }

    .bd-hint {
      margin: 12px 2px 0;
      font-size: 12px;
      color: var(--bd-muted);
      line-height: 1.5;
    }

    .bd-mt {
      margin-top: 18px;
    }

    .bd-danger-card {
      border-color: #fecdd3;
    }

    .bd-danger-card .bd-card-head {
      margin-bottom: 16px;
    }

    .bd-btn-flush {
      margin-top: 0;
    }

    /* ---- additions for home / notice footer pages ---- */
    .bd-section-gap {
      margin-top: 24px;
    }

    .bd-muted {
      color: var(--bd-muted);
      font-weight: 500;
      font-size: 13px;
    }

    .bd-field select,
    .bd-field input[type=number] {
      width: 100%;
      height: 42px;
      padding: 0 14px;
      border: 1px solid var(--bd-border-strong);
      border-radius: 10px;
      background: #fff;
      font-size: 14px;
      color: var(--bd-text);
      transition: border-color .15s, box-shadow .15s;
      outline: 0;
      font-family: inherit;
    }

    .bd-field select {
      padding-right: 34px;
      appearance: none;
      -webkit-appearance: none;
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
      background-repeat: no-repeat;
      background-position: right 14px center;
    }

    .bd-field select:hover,
    .bd-field input[type=number]:hover {
      border-color: #b9c1d4;
    }

    .bd-field select:focus,
    .bd-field input[type=number]:focus {
      border-color: var(--bd-primary);
      box-shadow: 0 0 0 4px rgba(79, 70, 229, .14);
    }

    /* Tables */
    .bd-table-wrap {
      overflow-x: auto;
      border: 1px solid var(--bd-border);
      border-radius: 12px;
    }

    .bd-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13.5px;
      min-width: 560px;
    }

    .bd-table th {
      background: #f8fafc;
      color: var(--bd-muted);
      font-size: 11.5px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: .06em;
      text-align: left;
      padding: 12px 14px;
      white-space: nowrap;
    }

    .bd-table td {
      padding: 12px 14px;
      border-top: 1px solid var(--bd-border);
      vertical-align: middle;
      color: var(--bd-text);
    }

    .bd-table tbody tr:hover td {
      background: #fafbff;
    }

    .bd-table tr.is-editing td {
      background: var(--bd-primary-soft);
    }

    .bd-th-actions,
    .bd-td-actions {
      text-align: right;
      white-space: nowrap;
    }

    .bd-td-actions {
      display: table-cell;
    }

    .bd-td-actions > * {
      display: inline-block;
      vertical-align: middle;
      margin-left: 4px;
    }

    .bd-inline {
      display: inline;
      margin: 0;
    }

    .bd-empty {
      text-align: center;
      color: var(--bd-muted);
      padding: 30px 14px !important;
    }

    .bd-empty a {
      color: var(--bd-primary);
      font-weight: 600;
    }

    .bd-url {
      display: inline-block;
      max-width: 220px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      vertical-align: bottom;
      font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
      font-size: 12.5px;
      color: #475569;
    }

    .bd-thumb {
      width: 64px;
      height: 46px;
      object-fit: cover;
      border-radius: 8px;
      border: 1px solid var(--bd-border);
      display: block;
    }

    .bd-tag {
      display: inline-block;
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 12px;
      font-weight: 600;
      white-space: nowrap;
    }

    .bd-tag-blue {
      background: #e0ecff;
      color: #1d4ed8;
    }

    .bd-tag-amber {
      background: #fef3c7;
      color: #b45309;
    }

    .bd-st {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 5px 12px;
      border: 0;
      border-radius: 999px;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      transition: filter .15s;
      font-family: inherit;
    }

    .bd-st:hover {
      filter: brightness(.95);
    }

    .bd-st.on {
      background: #dcfce7;
      color: #15803d;
    }

    .bd-st.off {
      background: #f1f5f9;
      color: #64748b;
    }

    .bd-icon-btn {
      width: 34px;
      height: 34px;
      display: inline-grid;
      place-items: center;
      border-radius: 9px;
      border: 1px solid var(--bd-border-strong);
      background: #fff;
      color: #475569;
      cursor: pointer;
      text-decoration: none;
      transition: all .15s;
      padding: 0;
      font-size: 13px;
    }

    .bd-icon-btn:hover {
      background: var(--bd-primary-soft);
      border-color: var(--bd-primary);
      color: var(--bd-primary);
      text-decoration: none;
    }

    .bd-icon-btn.danger:hover {
      background: #fff1f2;
      border-color: #fecdd3;
      color: var(--bd-danger);
    }

    /* Card head with button, small buttons, misc */
    .bd-card-head .bd-head-btn {
      margin-left: auto;
    }

    .bd-btn-sm {
      height: 36px;
      padding: 0 14px;
      font-size: 13px;
    }

    .bd-hint-top {
      margin: -4px 2px 16px;
    }

    .bd-hint a {
      color: var(--bd-primary);
      font-weight: 600;
    }

    .bd-inline-alert {
      display: flex;
      gap: 10px;
      align-items: center;
      padding: 12px 14px;
      margin-bottom: 14px;
      border-radius: 10px;
      background: #fff1f2;
      border: 1px solid #fecdd3;
      color: #be123c;
      font-size: 13.5px;
    }

    .bd-form-actions {
      display: flex;
      gap: 10px;
      justify-content: flex-end;
      margin-top: 20px;
      flex-wrap: wrap;
    }

    .bd-tabs-sm {
      margin: 18px 0 16px;
      padding: 3px;
    }

    .bd-tabs-sm .bd-tab {
      padding: 7px 12px;
      font-size: 12.5px;
      flex: 1;
    }

    /* Logo preview background switch */
    .bd-seg {
      display: flex;
      align-items: center;
      gap: 6px;
      margin-bottom: 12px;
      font-size: 12px;
      color: var(--bd-muted);
    }

    .bd-seg button {
      border: 1px solid var(--bd-border-strong);
      background: #fff;
      color: #475569;
      border-radius: 8px;
      padding: 4px 12px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
    }

    .bd-seg button.active {
      background: var(--bd-primary);
      border-color: var(--bd-primary);
      color: #fff;
    }

    .bd-drop-logo.has-image {
      background: #f1f5f9;
      min-height: 150px;
    }

    .bd-drop-logo.dark.has-image {
      background: #0f172a;
    }

    .bd-drop-logo {
      min-height: 150px;
    }

    /* ---- additions for canvas / mobile menu / admission pages ---- */
    .bd-sticky {
      position: sticky;
      top: 84px;
    }

    @media (max-width: 1199px) {
      .bd-sticky {
        position: static;
      }
    }

    .bd-header-actions {
      display: flex;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
    }

    .bd-header-actions .bd-switch-form {
      margin: 0;
    }

    .bd-actionbar-inline {
      margin: 4px 0 0;
      padding: 12px 16px;
      bottom: 12px;
      border: 1px solid var(--bd-border);
      border-radius: 14px;
      box-shadow: 0 8px 24px -12px rgba(15, 23, 42, .25);
    }

    @media (max-width: 767px) {
      .bd-actionbar-inline {
        margin: 4px 0 0;
        padding: 12px 14px;
      }
    }

    .bd-group-head {
      display: flex;
      justify-content: space-between;
      align-items: baseline;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 14px;
    }

    .bd-group-head .bd-group-title {
      margin: 0;
    }

    .bd-group-head .bd-help {
      margin: 0;
    }

    .bd-group-flush {
      margin-top: 22px;
    }

    .bd-req {
      color: var(--bd-danger);
      font-weight: 700;
    }

    .bd-opt {
      color: #94a3b8;
      font-weight: 500;
      font-size: 12px;
    }

    .bd-badge {
      display: inline-block;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 700;
      padding: 1px 7px;
      line-height: 1.5;
    }

    .bd-badge-warn {
      background: #fde68a;
      color: #92400e;
    }

    .bd-badge-ok {
      background: #dcfce7;
      color: #166534;
    }

    .bd-badge-req {
      background: rgba(15, 23, 42, .07);
      color: var(--bd-danger);
    }

    .bd-tab.active .bd-badge-warn,
    .bd-tab.active .bd-badge-ok {
      filter: none;
    }

    .bd-toast-list {
      margin: 6px 0 0 16px;
      padding: 0;
      font-size: 13px;
      font-weight: 400;
    }

    .bd-toast span ul {
      list-style: disc;
    }

    .bd-drop-soft.has-image {
      background: #f1f5f9;
      min-height: 120px;
    }

    .bd-note-card .bd-card-head {
      margin-bottom: 12px;
    }

    .bd-branch {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    .bd-branch-icon {
      font-size: 10px;
      color: #94a3b8;
    }

    .bd-img-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
      align-items: start;
    }

    @media (max-width: 767px) {
      .bd-img-row {
        grid-template-columns: 1fr;
      }
    }

    .ars-img-preview {
      width: 100%;
      height: 170px;
      border-radius: 12px;
      border: 1px dashed #bbc7d6;
      background: #3a3a3a center / cover no-repeat;
      position: relative;
      overflow: hidden;
    }

    .ars-img-preview span {
      position: absolute;
      inset: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      font-weight: 600;
      font-size: 13px;
      text-align: center;
      padding: 10px;
    }

    [data-ars-pane][hidden],
    [data-ars-prev][hidden] {
      display: none !important;
    }

    /* Live preview (mirrors the website sidebar) */
    .ars-prev {
      font-family: inherit;
      margin-top: 6px;
    }

    .ars-prev-menu {
      border: 1px solid #e7e7e7;
      background: #fff;
      margin-bottom: 18px;
    }

    .ars-prev-menu h5 {
      font-size: 19px;
      font-weight: 600;
      margin: 0;
      padding: 14px 16px;
      border-bottom: 1px solid #ececec;
      font-family: Georgia, "Times New Roman", serif;
      color: #111;
    }

    .ars-prev-menu ul {
      margin: 0;
      padding: 0;
    }

    .ars-prev-menu li {
      list-style: none;
      border-bottom: 1px solid #f0f0f0;
      padding: 11px 16px;
      font-size: 14px;
      color: #1f2937;
      display: flex;
      gap: 10px;
      align-items: center;
    }

    .ars-prev-menu li:last-child {
      border-bottom: 0;
    }

    .ars-prev-info {
      background: #8b0c23;
      color: #fff;
      padding: 26px 20px;
      text-align: center;
      margin-bottom: 18px;
    }

    .ars-prev-info h5 {
      color: #fff;
      font-family: Georgia, "Times New Roman", serif;
      font-size: 20px;
      margin: 0 0 6px;
    }

    .ars-prev-info .ars-p-sub {
      font-family: Georgia, "Times New Roman", serif;
      font-size: 16px;
      margin: 0 0 18px;
    }

    .ars-prev-info .ars-p-contact h5 {
      font-size: 17px;
      margin-top: 4px;
    }

    .ars-prev-info .ars-p-contact a {
      display: block;
      color: #fff;
      font-size: 14px;
      text-decoration: none;
      margin: 2px 0;
      word-break: break-all;
    }

    .ars-prev-info .ars-p-social {
      margin-top: 18px;
    }

    .ars-prev-info .ars-p-icons {
      display: flex;
      justify-content: center;
      gap: 18px;
      font-size: 18px;
      flex-wrap: wrap;
    }

    .ars-prev-event {
      background: #333 center / cover no-repeat;
      color: #fff;
      padding: 14px;
    }

    .ars-prev-event-inner {
      border: 1px solid rgba(255, 255, 255, .18);
      padding: 22px 18px;
      text-align: center;
    }

    .ars-prev-event .ars-p-notice {
      font-weight: 600;
      font-size: 14px;
      margin: 0 0 14px;
      color: #fff;
    }

    .ars-prev-event h4 {
      color: #fff;
      font-family: Georgia, "Times New Roman", serif;
      font-size: 24px;
      line-height: 1.2;
      margin: 0 0 14px;
    }

    .ars-prev-event .ars-p-meta {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 6px 14px;
      font-size: 13px;
      margin-bottom: 16px;
    }

    .ars-prev-event .ars-p-btn {
      display: inline-block;
      background: #fff;
      color: #111;
      padding: 10px 18px;
      font-weight: 600;
      font-size: 14px;
    }

    .ars-prev-off {
      opacity: .45;
      filter: grayscale(.6);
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
        <div class="content-wrapper bd-wrapper">
          <?php
          $boxIcon = ['menu' => 'fa-list-ul', 'contact' => 'fa-address-card', 'event' => 'fa-calendar-days'];
          $wideKeys = ['event_notice', 'event_title'];
          ?>

          <div class="bd-page">

              <!-- Toasts -->
              <div class="bd-toasts" aria-live="polite">
                  <?php if ($arsFlash): ?>
                      <div class="bd-toast <?= $arsFlash['type'] === 'success' ? 'bd-toast-success' : 'bd-toast-error' ?>" role="<?= $arsFlash['type'] === 'success' ? 'status' : 'alert' ?>">
                          <i class="fa-solid <?= $arsFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                          <span><?= ars_e($arsFlash['text']) ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
                  <?php if ($arsErrors): ?>
                      <div class="bd-toast bd-toast-error" role="alert">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          <span>
                              Nothing was saved. Please fix:
                              <ul class="bd-toast-list"><?php foreach ($arsErrors as $err): ?><li><?= ars_e($err) ?></li><?php endforeach; ?></ul>
                          </span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
              </div>

              <!-- Page header -->
              <header class="bd-header">
                  <div>
                      <nav class="bd-crumbs" aria-label="Breadcrumb">
                          <a href="index.php"><i class="fa-solid fa-house"></i> Dashboard</a>
                          <i class="fa-solid fa-chevron-right"></i>
                          <span>Footer &amp; Right Side</span>
                          <i class="fa-solid fa-chevron-right"></i>
                          <strong>Admission</strong>
                      </nav>
                      <h1 class="bd-h1">Admission Right Side</h1>
                      <p class="bd-sub">Edit the admission page sidebar: menu box, contact box and event card, with a live preview.</p>
                  </div>

                  <?php if (!$arsDbError): ?>
                  <div class="bd-header-actions">
                      <div class="bd-status">
                          <span class="bd-pill <?= $arsActive ? 'is-active' : 'is-inactive' ?>">
                              <span class="bd-dot"></span>
                              <?= $arsActive ? 'Active' : 'Inactive' ?>
                          </span>

                          <form method="post" class="bd-switch-form">
                              <input type="hidden" name="csrf" value="<?= ars_e(ars_csrf()) ?>">
                              <input type="hidden" name="action" value="toggle">
                              <button type="submit" class="bd-switch <?= $arsActive ? 'on' : '' ?>"
                                      role="switch" aria-checked="<?= $arsActive ? 'true' : 'false' ?>"
                                      title="<?= $arsActive ? 'Click to deactivate' : 'Click to activate' ?>">
                                  <span class="bd-switch-track"><span class="bd-switch-thumb"></span></span>
                                  <span class="bd-switch-label"><?= $arsActive ? 'Deactivate' : 'Activate' ?></span>
                              </button>
                          </form>
                      </div>

                      <form method="post" class="bd-switch-form" onsubmit="return confirm('Restore the default texts, contact details and links in all 5 languages? The background image will be kept.');">
                          <input type="hidden" name="csrf" value="<?= ars_e(ars_csrf()) ?>">
                          <input type="hidden" name="action" value="reset">
                          <button type="submit" class="bd-btn bd-btn-danger-soft">
                              <i class="fa-solid fa-rotate-left"></i> Reset Default
                          </button>
                      </form>
                  </div>
                  <?php endif; ?>
              </header>

              <?php if ($arsDbError): ?>
                  <div class="bd-inline-alert"><i class="fa-solid fa-database"></i> <?= ars_e($arsDbError) ?></div>
              <?php endif; ?>

              <?php if (!$arsDbError): ?>
              <div class="bd-layout">

                  <!-- ============ LEFT: form ============ -->
                  <form method="post" enctype="multipart/form-data" id="arsForm" class="bd-col">
                      <input type="hidden" name="csrf" value="<?= ars_e(ars_csrf()) ?>">
                      <input type="hidden" name="action" value="save">

                      <!-- Texts (5 languages) -->
                      <section class="bd-card">
                          <div class="bd-card-head">
                              <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-language"></i></span>
                              <div>
                                  <h2>Content</h2>
                                  <p>English (<span class="bd-req">*</span>) is required. An empty translation shows English on the website.</p>
                              </div>
                          </div>

                          <div class="bd-tabs" role="tablist" aria-label="Languages">
                              <?php foreach ($ARS_LANGS as $l => $lname): ?>
                                  <button type="button" role="tab"
                                      class="bd-tab<?= $l === 'en' ? ' active' : '' ?>"
                                      data-ars-lang="<?= $l ?>"
                                      aria-selected="<?= $l === 'en' ? 'true' : 'false' ?>">
                                      <span class="bd-tab-code"><?= strtoupper($l) ?></span>
                                      <?= ars_e($lname) ?>
                                      <?php if ($l === 'en'): ?>
                                          <span class="bd-badge bd-badge-req">*</span>
                                      <?php elseif ($arsMissing[$l]): ?>
                                          <span class="bd-badge bd-badge-warn" title="Not translated yet (English is shown)"><?= (int)$arsMissing[$l] ?> missing</span>
                                      <?php else: ?>
                                          <span class="bd-badge bd-badge-ok">&#10003;</span>
                                      <?php endif; ?>
                                  </button>
                              <?php endforeach; ?>
                          </div>

                          <?php foreach ($ARS_LANGS as $l => $lname): ?>
                              <div data-ars-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                                  <?php foreach ($ARS_BOXES as $box => $b): ?>
                                      <div class="bd-group">
                                          <div class="bd-group-head">
                                              <h3 class="bd-group-title">
                                                  <i class="fa-solid <?= ars_e($b[1]) ?>"></i> <?= ars_e($b[0]) ?>
                                                  <span class="bd-muted">&middot; <?= ars_e($lname) ?></span>
                                              </h3>
                                              <small class="bd-help"><?= ars_e($b[2]) ?></small>
                                          </div>

                                          <div class="bd-grid">
                                              <?php foreach ($ARS_FIELDS as $k => $f): if ($f[1] !== $box) continue;
                                                  $en = trim((string)($ars[$k . '_en'] ?? ''));
                                              ?>
                                                  <div class="bd-field <?= in_array($k, $wideKeys, true) ? 'bd-span-2' : '' ?>">
                                                      <label for="ars_<?= $k . '_' . $l ?>">
                                                          <?= ars_e($f[0]) ?>
                                                          <?php if ($l === 'en' && $f[2]): ?><span class="bd-req">*</span><?php elseif ($l === 'en'): ?><span class="bd-opt">(optional)</span><?php endif; ?>
                                                      </label>
                                                      <input type="text" id="ars_<?= $k . '_' . $l ?>" name="<?= $k . '_' . $l ?>" data-ars-live="<?= $k ?>" data-lang="<?= $l ?>"
                                                          value="<?= ars_e($ars[$k . '_' . $l] ?? '') ?>"
                                                          placeholder="<?= ars_e($l === 'en' ? $f[3] : ($en !== '' ? 'English: ' . $en : $lname)) ?>"
                                                          <?= ($l === 'en' && $f[2]) ? 'required' : '' ?>>
                                                  </div>
                                              <?php endforeach; ?>
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          <?php endforeach; ?>
                      </section>

                      <!-- Links -->
                      <section class="bd-card">
                          <div class="bd-card-head">
                              <span class="bd-icon bd-icon-amber"><i class="fa-solid fa-link"></i></span>
                              <div>
                                  <h2>Links</h2>
                                  <p>Use a page like admission.php, # or https://&hellip;</p>
                              </div>
                          </div>
                          <div class="bd-grid">
                              <?php $n = 0; foreach ($ARS_LINKS as $col => $labelKey): $n++; ?>
                                  <div class="bd-field">
                                      <label for="ars_<?= $col ?>">Link <?= $n ?> URL <span class="bd-opt">&middot; &ldquo;<?= ars_e($ars[$labelKey . '_en'] ?? '') ?>&rdquo;</span></label>
                                      <div class="bd-input-icon">
                                          <i class="fa-solid fa-link"></i>
                                          <input type="text" id="ars_<?= $col ?>" name="<?= $col ?>" value="<?= ars_e($ars[$col] ?? '') ?>" placeholder="<?= ars_e($ARS_DEFAULTS[$col]) ?>">
                                      </div>
                                  </div>
                              <?php endforeach; ?>
                              <div class="bd-field">
                                  <label for="ars_event_button_url">Event card button URL</label>
                                  <div class="bd-input-icon">
                                      <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                      <input type="text" id="ars_event_button_url" name="event_button_url" value="<?= ars_e($ars['event_button_url'] ?? '') ?>" placeholder="scholarship.php">
                                  </div>
                              </div>
                          </div>
                      </section>

                      <!-- Contact & social -->
                      <section class="bd-card">
                          <div class="bd-card-head">
                              <span class="bd-icon bd-icon-green"><i class="fa-solid fa-address-book"></i></span>
                              <div>
                                  <h2>Contact &amp; Social</h2>
                                  <p>Same for every language. An empty social link hides that icon.</p>
                              </div>
                          </div>

                          <div class="bd-grid">
                              <div class="bd-field">
                                  <label for="ars_contact_email">Email</label>
                                  <div class="bd-input-icon">
                                      <i class="fa-solid fa-envelope"></i>
                                      <input type="email" id="ars_contact_email" name="contact_email" data-ars-shared="contact_email" value="<?= ars_e($ars['contact_email'] ?? '') ?>" placeholder="nexora.university@info.com">
                                  </div>
                              </div>
                              <div class="bd-field">
                                  <label for="ars_contact_phone">Phone (as shown)</label>
                                  <div class="bd-input-icon">
                                      <i class="fa-solid fa-phone"></i>
                                      <input type="text" id="ars_contact_phone" name="contact_phone" data-ars-shared="contact_phone" value="<?= ars_e($ars['contact_phone'] ?? '') ?>" placeholder="+(61) 485-826-710">
                                  </div>
                              </div>
                              <div class="bd-field">
                                  <label for="ars_email_url">Email link <span class="bd-opt">(empty = automatic)</span></label>
                                  <div class="bd-input-icon">
                                      <i class="fa-solid fa-link"></i>
                                      <input type="text" id="ars_email_url" name="email_url" value="<?= ars_e($ars['email_url'] ?? '') ?>" placeholder="mailto:nexora.university@info.com">
                                  </div>
                              </div>
                              <div class="bd-field">
                                  <label for="ars_phone_url">Phone link <span class="bd-opt">(empty = automatic)</span></label>
                                  <div class="bd-input-icon">
                                      <i class="fa-solid fa-link"></i>
                                      <input type="text" id="ars_phone_url" name="phone_url" value="<?= ars_e($ars['phone_url'] ?? '') ?>" placeholder="tel:+61485826710">
                                  </div>
                              </div>
                          </div>

                          <div class="bd-group bd-group-flush">
                              <h3 class="bd-group-title">Social Media</h3>
                              <div class="bd-grid">
                                  <?php foreach ($ARS_SOCIAL as $sn => $sname): ?>
                                      <div class="bd-field">
                                          <label for="ars_<?= $sn ?>_url"><?= ars_e($sname) ?></label>
                                          <div class="bd-input-icon bd-social-<?= $sn ?>">
                                              <i class="fa-brands fa-<?= $sn ?>"></i>
                                              <input type="url" id="ars_<?= $sn ?>_url" name="<?= $sn ?>_url" data-ars-social-input="<?= $sn ?>" value="<?= ars_e($ars[$sn . '_url'] ?? '') ?>" placeholder="https://www.<?= $sn ?>.com/your-page">
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          </div>
                      </section>

                      <!-- Event background -->
                      <section class="bd-card">
                          <div class="bd-card-head">
                              <span class="bd-icon bd-icon-violet"><i class="fa-solid fa-image"></i></span>
                              <div>
                                  <h2>Event Card Background</h2>
                                  <p>JPG, PNG or WEBP &middot; max 5 MB</p>
                              </div>
                          </div>

                          <div class="bd-img-row">
                              <div>
                                  <input type="file" id="arsImage" name="event_image" accept="image/jpeg,image/png,image/webp" hidden>
                                  <label class="bd-btn bd-btn-ghost" for="arsImage">
                                      <i class="fa-solid fa-cloud-arrow-up"></i> Choose image
                                  </label>
                                  <p class="bd-hint">A dark overlay is added automatically, exactly like on the website.</p>

                                  <?php if ($arsImageSrc): ?>
                                      <label class="bd-toggle bd-mt" for="arsRemoveImage">
                                          <input type="checkbox" name="remove_image" value="1" id="arsRemoveImage">
                                          <span class="bd-toggle-track"><span class="bd-toggle-thumb"></span></span>
                                          <span class="bd-toggle-text">
                                              <strong>Remove image</strong>
                                              <small>Use the theme's dark background</small>
                                          </span>
                                      </label>
                                  <?php endif; ?>
                              </div>

                              <div>
                                  <div class="ars-img-preview" id="arsImgPreview" data-current="<?= ars_e($arsImageSrc) ?>"
                                       style="<?= $arsImageSrc ? "background-image:linear-gradient(rgba(0,0,0,{$ARS_OVERLAY}),rgba(0,0,0,{$ARS_OVERLAY})),url('" . ars_e($arsImageSrc) . "')" : '' ?>">
                                      <span><?= $arsImageSrc ? 'Current image (with dark overlay)' : 'No image — theme default dark background' ?></span>
                                  </div>
                              </div>
                          </div>
                      </section>

                      <!-- Sticky action bar -->
                      <div class="bd-actionbar bd-actionbar-inline">
                          <span class="bd-dirty" id="bdrDirty" hidden>
                              <i class="fa-solid fa-circle"></i> Unsaved changes
                          </span>
                          <div class="bd-actions">
                              <a class="bd-btn bd-btn-ghost" href="<?= ars_e($ARS_PAGE) ?>">
                                  <i class="fa-solid fa-xmark"></i> Cancel
                              </a>
                              <button class="bd-btn bd-btn-primary" type="submit">
                                  <i class="fa-solid fa-floppy-disk"></i> Save Settings
                              </button>
                          </div>
                      </div>
                  </form>

                  <!-- ============ RIGHT: live preview ============ -->
                  <aside class="bd-aside bd-sticky">
                      <section class="bd-card">
                          <div class="bd-card-head">
                              <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-eye"></i></span>
                              <div>
                                  <h2>Live Preview</h2>
                                  <p>Updates as you type. Follows the selected language tab.</p>
                              </div>
                          </div>

                          <?php if (!$arsActive): ?>
                              <div class="bd-inline-alert">Inactive: the sidebar is hidden on the website.</div>
                          <?php endif; ?>

                          <?php foreach ($ARS_LANGS as $l => $lname): ?>
                              <div class="ars-prev<?= $arsActive ? '' : ' ars-prev-off' ?>" data-ars-prev="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                                  <div class="ars-prev-menu">
                                      <h5 data-ars-text="menu_heading"><?= ars_e(ars_t($ars, 'menu_heading', $l)) ?></h5>
                                      <ul>
                                          <?php foreach ($ARS_LINKS as $col => $labelKey): $txt = ars_t($ars, $labelKey, $l); ?>
                                              <li data-ars-hide-empty="<?= $labelKey ?>" <?= $txt === '' ? 'hidden' : '' ?>><i class="fa-solid fa-arrow-right"></i><span data-ars-text="<?= $labelKey ?>"><?= ars_e($txt) ?></span></li>
                                          <?php endforeach; ?>
                                      </ul>
                                  </div>
                                  <div class="ars-prev-info">
                                      <h5 data-ars-text="contact_heading"><?= ars_e(ars_t($ars, 'contact_heading', $l)) ?></h5>
                                      <p class="ars-p-sub" data-ars-text="contact_subtitle" data-ars-hide-empty="contact_subtitle" <?= ars_t($ars, 'contact_subtitle', $l) === '' ? 'hidden' : '' ?>><?= ars_e(ars_t($ars, 'contact_subtitle', $l)) ?></p>
                                      <div class="ars-p-contact">
                                          <h5 data-ars-text="contact_label"><?= ars_e(ars_t($ars, 'contact_label', $l)) ?></h5>
                                          <a data-ars-shared-text="contact_email"><?= ars_e($ars['contact_email'] ?? '') ?></a>
                                          <a data-ars-shared-text="contact_phone"><?= ars_e($ars['contact_phone'] ?? '') ?></a>
                                      </div>
                                      <div class="ars-p-social">
                                          <h5 data-ars-text="social_heading"><?= ars_e(ars_t($ars, 'social_heading', $l)) ?></h5>
                                          <div class="ars-p-icons">
                                              <?php foreach ($ARS_SOCIAL as $sn => $sname): ?>
                                                  <i class="fa-brands fa-<?= $sn ?>" data-ars-social="<?= $sn ?>" title="<?= ars_e($sname) ?>" <?= trim((string)($ars[$sn . '_url'] ?? '')) === '' ? 'hidden' : '' ?>></i>
                                              <?php endforeach; ?>
                                          </div>
                                      </div>
                                  </div>
                                  <div class="ars-prev-event" data-ars-event-bg
                                       style="<?= $arsImageSrc ? "background-image:linear-gradient(rgba(0,0,0,{$ARS_OVERLAY}),rgba(0,0,0,{$ARS_OVERLAY})),url('" . ars_e($arsImageSrc) . "')" : '' ?>">
                                      <div class="ars-prev-event-inner">
                                          <p class="ars-p-notice" data-ars-text="event_notice"><?= ars_e(ars_t($ars, 'event_notice', $l)) ?></p>
                                          <h4 data-ars-text="event_title"><?= ars_e(ars_t($ars, 'event_title', $l)) ?></h4>
                                          <div class="ars-p-meta">
                                              <span data-ars-hide-empty="event_time" <?= ars_t($ars, 'event_time', $l) === '' ? 'hidden' : '' ?>><i class="fa-regular fa-clock"></i> <span data-ars-text="event_time"><?= ars_e(ars_t($ars, 'event_time', $l)) ?></span></span>
                                              <span data-ars-hide-empty="event_place" <?= ars_t($ars, 'event_place', $l) === '' ? 'hidden' : '' ?>><i class="fa-solid fa-location-dot"></i> <span data-ars-text="event_place"><?= ars_e(ars_t($ars, 'event_place', $l)) ?></span></span>
                                              <span data-ars-hide-empty="event_date" <?= ars_t($ars, 'event_date', $l) === '' ? 'hidden' : '' ?>><i class="fa-regular fa-calendar"></i> <span data-ars-text="event_date"><?= ars_e(ars_t($ars, 'event_date', $l)) ?></span></span>
                                          </div>
                                          <span class="ars-p-btn"><span data-ars-text="event_button"><?= ars_e(ars_t($ars, 'event_button', $l)) ?></span> <i class="fa-solid fa-arrow-right"></i></span>
                                      </div>
                                  </div>
                              </div>
                          <?php endforeach; ?>
                      </section>
                  </aside>

              </div>
              <?php endif; ?>
          </div>

        </div>
      </div>
    </div><!-- /page-body-wrapper -->
  </div><!-- /container-scroller -->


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
    /* Admission Right Side admin: language tabs + live preview */
    (function () {
      "use strict";
      const form = document.getElementById("arsForm");
      if (!form) return;
      const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));
      const OVERLAY = "rgba(0,0,0,<?= $ARS_OVERLAY ?>)";

      /* ---------- Dirty indicator ---------- */
      const dirty = document.getElementById("bdrDirty");
      function markDirty() { if (dirty) dirty.hidden = false; }
      form.addEventListener("input", markDirty);

      /* ---------- Toasts ---------- */
      $$(".bd-toast").forEach(function (t) {
        function close() { t.classList.add("leaving"); setTimeout(function () { t.remove(); }, 300); }
        t.querySelector(".bd-toast-close").addEventListener("click", close);
        if (t.classList.contains("bd-toast-success")) setTimeout(close, 4500);
      });

      /* ---------- Language tabs (form + preview switch together) ---------- */
      function setLang(lang) {
        $$(".bd-tab[data-ars-lang]").forEach(t => {
          const on = t.dataset.arsLang === lang;
          t.classList.toggle("active", on);
          t.setAttribute("aria-selected", on ? "true" : "false");
        });
        $$("[data-ars-pane]").forEach(p => { p.hidden = p.dataset.arsPane !== lang; });
        $$("[data-ars-prev]").forEach(p => { p.hidden = p.dataset.arsPrev !== lang; });
      }
      $$(".bd-tab[data-ars-lang]").forEach(t => t.addEventListener("click", () => setLang(t.dataset.arsLang)));

      // A required English field on a hidden tab: open that tab so the browser can point at it.
      form.addEventListener("invalid", function (e) {
        const pane = e.target.closest("[data-ars-pane]");
        if (pane && pane.hidden) setLang(pane.dataset.arsPane);
      }, true);

      /* ---------- Live preview ---------- */
      function value(key, lang) {
        const own = form.querySelector('[name="' + key + "_" + lang + '"]');
        const en = form.querySelector('[name="' + key + '_en"]');
        const v = own ? own.value.trim() : "";
        return v !== "" ? v : (en ? en.value.trim() : "");
      }
      function render() {
        $$("[data-ars-prev]").forEach(prev => {
          const lang = prev.dataset.arsPrev;
          $$("[data-ars-text]", prev).forEach(el => { el.textContent = value(el.dataset.arsText, lang); });
          $$("[data-ars-hide-empty]", prev).forEach(el => { el.hidden = value(el.dataset.arsHideEmpty, lang) === ""; });
        });
        $$("[data-ars-shared]", form).forEach(inp => {
          $$('[data-ars-shared-text="' + inp.dataset.arsShared + '"]').forEach(el => { el.textContent = inp.value.trim(); });
        });
        $$("[data-ars-social-input]", form).forEach(inp => {
          $$('[data-ars-social="' + inp.dataset.arsSocialInput + '"]').forEach(el => { el.hidden = inp.value.trim() === ""; });
        });
      }
      form.addEventListener("input", render);
      render();

      /* ---------- Background image preview ---------- */
      const file = document.getElementById("arsImage");
      const box = document.getElementById("arsImgPreview");
      const remove = document.getElementById("arsRemoveImage");
      function setBg(url, note) {
        const css = url ? "linear-gradient(" + OVERLAY + "," + OVERLAY + "),url('" + url + "')" : "";
        box.style.backgroundImage = css;
        box.querySelector("span").textContent = note;
        $$("[data-ars-event-bg]").forEach(el => { el.style.backgroundImage = css; });
      }
      if (file) file.addEventListener("change", function () {
        const f = this.files && this.files[0];
        if (!f) { setBg(box.dataset.current, box.dataset.current ? "Current image (with dark overlay)" : "No image — theme default dark background"); return; }
        if (["image/jpeg", "image/png", "image/webp"].indexOf(f.type) === -1 || f.size > 5 * 1024 * 1024) {
          alert("Please choose a JPG, PNG or WEBP image up to 5 MB.");
          this.value = "";
          return;
        }
        if (remove) remove.checked = false;
        setBg(URL.createObjectURL(f), "New image (saved when you click Save)");
      });
      if (remove) remove.addEventListener("change", function () {
        if (this.checked) { if (file) file.value = ""; setBg("", "Image will be removed when you click Save"); }
        else setBg(box.dataset.current, "Current image (with dark overlay)");
      });
    })();
  </script>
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

  </body>

</html>