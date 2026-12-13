<?php
include("config.php");
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

/* DB */
$db = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) {
        $db = $$__v;
        break;
    }
}
if (!$db) {
    die('config.php theke mysqli connection pawa jayni (expected variable: $conn).');
}
$db->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$EV_LANGS = ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];

/* Upload folders */
define('EV_DIR_FS',  __DIR__ . '/../uploads/event-details/');
define('EV_DIR_DB',  'uploads/event-details/');
define('EV_SPK_FS',  __DIR__ . '/../uploads/event-speakers/');
define('EV_SPK_DB',  'uploads/event-speakers/');
define('EV_BN_FS',   __DIR__ . '/../uploads/breadcrumb-banner/');
define('EV_BN_DB',   'uploads/breadcrumb-banner/');

/* Old folders */
define('EV_OLD_DIR_FS', __DIR__ . '/../assets/images/campus/event/');
define('EV_OLD_DIR_DB', 'assets/images/campus/event/');
define('EV_OLD_SPK_FS', __DIR__ . '/../assets/images/speaker/');
define('EV_OLD_SPK_DB', 'assets/images/speaker/');
define('EV_OLD_BN_FS',  __DIR__ . '/../assets/images/banner/');
define('EV_OLD_BN_DB',  'assets/images/banner/');

function h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
function ev_flash($type, $text) {
    $_SESSION['ev_flash'] = ['type' => $type, 'text' => $text];
}

if (empty($_SESSION['ev_csrf'])) {
    $_SESSION['ev_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['ev_csrf'];

/* ---- default page labels (en, bn, fr, es, ru) ---- */
function ev_default_labels() {
    return [
        'home' => ['Home', 'হোম', 'Accueil', 'Inicio', 'Главная'],
        'about_event' => ['About The Event', 'ইভেন্ট সম্পর্কে', 'À propos de l\'événement', 'Acerca del evento', 'О мероприятии'],
        'event_information' => ['Event Information', 'ইভেন্টের তথ্য', 'Informations sur l\'événement', 'Información del evento', 'Информация о мероприятии'],
        'cost' => ['Cost', 'খরচ', 'Coût', 'Costo', 'Стоимость'],
        'date' => ['Date', 'তারিখ', 'Date', 'Fecha', 'Дата'],
        'total_slot' => ['Total Slot', 'মোট আসন', 'Places totales', 'Cupos totales', 'Всего мест'],
        'booked_slot' => ['Booked Slot', 'বুক করা আসন', 'Places réservées', 'Cupos reservados', 'Забронировано мест'],
        'book_now' => ['Book Now', 'এখনই বুক করুন', 'Réserver maintenant', 'Reservar ahora', 'Забронировать'],
        'day' => ['Day', 'দিন', 'Jour', 'Día', 'День'],
        'hours' => ['Hours', 'ঘণ্টা', 'Heures', 'Horas', 'Часы'],
        'minute' => ['Minute', 'মিনিট', 'Minute', 'Minuto', 'Минуты'],
        'second' => ['Second', 'সেকেন্ড', 'Seconde', 'Segundo', 'Секунды'],
        'event_ended' => ['This event has ended', 'ইভেন্টটি শেষ হয়েছে', 'Cet événement est terminé', 'Este evento ha finalizado', 'Мероприятие завершено'],
        'event_venue' => ['Event Venue', 'ইভেন্টের স্থান', 'Lieu de l\'événement', 'Lugar del evento', 'Место проведения'],
        'venue' => ['Venue', 'ভেন্যু', 'Lieu', 'Sede', 'Площадка'],
        'location' => ['Location', 'ঠিকানা', 'Adresse', 'Ubicación', 'Адрес'],
        'phone_number' => ['Phone Number', 'ফোন নম্বর', 'Téléphone', 'Teléfono', 'Телефон'],
        'website' => ['Web Site', 'ওয়েবসাইট', 'Site web', 'Sitio web', 'Веб-сайт'],
        'event_speakers' => ['Event Speakers', 'ইভেন্টের বক্তা', 'Intervenants', 'Ponentes del evento', 'Спикеры мероприятия'],
        'related_event' => ['Related Event', 'সম্পর্কিত ইভেন্ট', 'Événements similaires', 'Eventos relacionados', 'Похожие мероприятия'],
    ];
}

/* ---- schema (tables na thakle auto create) ---- */
function ev_ensure_schema($db) {
    $ddl = [
        <<<'SQL'
CREATE TABLE IF NOT EXISTS web_events (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    image       VARCHAR(255) NOT NULL DEFAULT '',
    event_date  DATE NOT NULL,
    event_time  TIME NOT NULL,
    title_en VARCHAR(255) NOT NULL DEFAULT '',
    title_bn VARCHAR(255) NOT NULL DEFAULT '',
    title_fr VARCHAR(255) NOT NULL DEFAULT '',
    title_es VARCHAR(255) NOT NULL DEFAULT '',
    title_ru VARCHAR(255) NOT NULL DEFAULT '',
    location_en VARCHAR(255) NOT NULL DEFAULT '',
    location_bn VARCHAR(255) NOT NULL DEFAULT '',
    location_fr VARCHAR(255) NOT NULL DEFAULT '',
    location_es VARCHAR(255) NOT NULL DEFAULT '',
    location_ru VARCHAR(255) NOT NULL DEFAULT '',
    sort_order  INT NOT NULL DEFAULT 0,
    status      TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_status_sort (status, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS web_event_details (
    event_id     INT UNSIGNED NOT NULL,
    image        VARCHAR(255) NOT NULL DEFAULT '',
    about_en TEXT NULL,
    about_bn TEXT NULL,
    about_fr TEXT NULL,
    about_es TEXT NULL,
    about_ru TEXT NULL,
    cost         VARCHAR(60)  NOT NULL DEFAULT '',
    total_slots  INT NOT NULL DEFAULT 0,
    booked_slots INT NOT NULL DEFAULT 0,
    book_url     VARCHAR(255) NOT NULL DEFAULT '',
    venue_en VARCHAR(255) NOT NULL DEFAULT '',
    venue_bn VARCHAR(255) NOT NULL DEFAULT '',
    venue_fr VARCHAR(255) NOT NULL DEFAULT '',
    venue_es VARCHAR(255) NOT NULL DEFAULT '',
    venue_ru VARCHAR(255) NOT NULL DEFAULT '',
    address_en VARCHAR(500) NOT NULL DEFAULT '',
    address_bn VARCHAR(500) NOT NULL DEFAULT '',
    address_fr VARCHAR(500) NOT NULL DEFAULT '',
    address_es VARCHAR(500) NOT NULL DEFAULT '',
    address_ru VARCHAR(500) NOT NULL DEFAULT '',
    phone        VARCHAR(60)  NOT NULL DEFAULT '',
    website      VARCHAR(255) NOT NULL DEFAULT '',
    facebook     VARCHAR(255) NOT NULL DEFAULT '',
    instagram    VARCHAR(255) NOT NULL DEFAULT '',
    linkedin     VARCHAR(255) NOT NULL DEFAULT '',
    pinterest    VARCHAR(255) NOT NULL DEFAULT '',
    youtube      VARCHAR(255) NOT NULL DEFAULT '',
    map_embed    VARCHAR(1000) NOT NULL DEFAULT '',
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id),
    CONSTRAINT fk_wed_event FOREIGN KEY (event_id) REFERENCES web_events (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS web_event_features (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id   INT UNSIGNED NOT NULL,
    heading_en VARCHAR(255) NOT NULL DEFAULT '',
    heading_bn VARCHAR(255) NOT NULL DEFAULT '',
    heading_fr VARCHAR(255) NOT NULL DEFAULT '',
    heading_es VARCHAR(255) NOT NULL DEFAULT '',
    heading_ru VARCHAR(255) NOT NULL DEFAULT '',
    description_en TEXT NULL,
    description_bn TEXT NULL,
    description_fr TEXT NULL,
    description_es TEXT NULL,
    description_ru TEXT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    status     TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_event (event_id, status, sort_order),
    CONSTRAINT fk_wef_event FOREIGN KEY (event_id) REFERENCES web_events (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS web_event_speakers (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id   INT UNSIGNED NOT NULL,
    image      VARCHAR(255) NOT NULL DEFAULT '',
    name_en VARCHAR(255) NOT NULL DEFAULT '',
    name_bn VARCHAR(255) NOT NULL DEFAULT '',
    name_fr VARCHAR(255) NOT NULL DEFAULT '',
    name_es VARCHAR(255) NOT NULL DEFAULT '',
    name_ru VARCHAR(255) NOT NULL DEFAULT '',
    designation_en VARCHAR(255) NOT NULL DEFAULT '',
    designation_bn VARCHAR(255) NOT NULL DEFAULT '',
    designation_fr VARCHAR(255) NOT NULL DEFAULT '',
    designation_es VARCHAR(255) NOT NULL DEFAULT '',
    designation_ru VARCHAR(255) NOT NULL DEFAULT '',
    skype      VARCHAR(255) NOT NULL DEFAULT '',
    linkedin   VARCHAR(255) NOT NULL DEFAULT '',
    facebook   VARCHAR(255) NOT NULL DEFAULT '',
    sort_order INT NOT NULL DEFAULT 0,
    status     TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_event (event_id, status, sort_order),
    CONSTRAINT fk_wes_event FOREIGN KEY (event_id) REFERENCES web_events (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS web_event_labels (
    label_key VARCHAR(60) NOT NULL,
    label_en VARCHAR(255) NOT NULL DEFAULT '',
    label_bn VARCHAR(255) NOT NULL DEFAULT '',
    label_fr VARCHAR(255) NOT NULL DEFAULT '',
    label_es VARCHAR(255) NOT NULL DEFAULT '',
    label_ru VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (label_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS web_event_banners (
    page_key VARCHAR(30) NOT NULL,
    image    VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (page_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    ];
    foreach ($ddl as $sql) {
        $db->query($sql);
    }

    $st = $db->prepare("INSERT IGNORE INTO web_event_labels
        (label_key, label_en, label_bn, label_fr, label_es, label_ru) VALUES (?,?,?,?,?,?)");
    foreach (ev_default_labels() as $key => $v) {
        $st->bind_param('ssssss', $key, $v[0], $v[1], $v[2], $v[3], $v[4]);
        $st->execute();
    }
    $st->close();
}

/* ---- validation helpers (throw RuntimeException) ---- */
function ev_txt($v, $max) {
    return mb_substr(trim((string)$v), 0, $max);
}

function ev_url_strict($v, $label) {          
    $v = trim((string)$v);
    if ($v === '') {
        return '';
    }
    if (!preg_match('#^https?://#i', $v) || !filter_var($v, FILTER_VALIDATE_URL) || strlen($v) > 255) {
        throw new RuntimeException("$label must be a full link starting with http:// or https://");
    }
    return $v;
}
function ev_website($v) {                      
    $v = trim((string)$v);
    if ($v === '') {
        return '';
    }
    if (!preg_match('#^(https?://)?[A-Za-z0-9.-]+\.[A-Za-z]{2,}(/[^\s]*)?$#', $v) || strlen($v) > 255) {
        throw new RuntimeException('Website is not valid (example: www.unipix.com).');
    }
    return $v;
}
function ev_link($v, $label) {                
    $v = trim((string)$v);
    if ($v === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $v)) {
        return ev_url_strict($v, $label);
    }
    if (!preg_match('#^[A-Za-z0-9_\-./?=&\#]+$#', $v) || strlen($v) > 255) {
        throw new RuntimeException("$label must be an http(s) link or a page like register.php");
    }
    return $v;
}
function ev_map($v) {
    $v = trim((string)$v);
    if ($v === '') {
        return '';
    }
    if (!preg_match('#^https://www\.google\.com/maps/embed\?#', $v) || strlen($v) > 1000) {
        throw new RuntimeException('Map link must be the Google Maps embed URL (starts with https://www.google.com/maps/embed?).');
    }
    return $v;
}

/* ---- image upload */
function ev_upload($f, &$err, $dirFs, $dirDb, $prefix) {
    $err = null;
    if (!is_array($f) || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $err = 'Image upload failed (code ' . (int)$f['error'] . ').';
        return null;
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        $err = 'Image must be 5 MB or smaller.';
        return null;
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $map  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($map[$mime]) || !@getimagesize($f['tmp_name'])) {
        $err = 'Only JPG, PNG or WEBP images are allowed.';
        return null;
    }
    if (!is_dir($dirFs) && !@mkdir($dirFs, 0755, true)) {
        $err = 'Image folder could not be created: ' . $dirDb;
        return null;
    }
    $name = $prefix . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $map[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dirFs . $name)) {
        $err = 'Could not save the uploaded image.';
        return null;
    }
    return $dirDb . $name;
}

/* Breadcrumb banner upload */
function ev_banner_upload($f, &$err) {
    $err = null;
    if (!is_array($f) || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $err = 'Banner upload failed (code ' . (int)$f['error'] . ').';
        return null;
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        $err = 'Banner must be 5 MB or smaller.';
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $map  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($map[$mime]) || !@getimagesize($f['tmp_name'])) {
        $err = 'Only JPG, PNG or WEBP images are allowed.';
        return null;
    }
    if (!is_dir(EV_BN_FS) && !@mkdir(EV_BN_FS, 0755, true)) {
        $err = 'Banner folder could not be created: ' . EV_BN_DB;
        return null;
    }
    $name = 'evbanner_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $map[$mime];
    if (!move_uploaded_file($f['tmp_name'], EV_BN_FS . $name)) {
        $err = 'Could not save the banner.';
        return null;
    }
    return EV_BN_DB . $name;
}
function ev_banner_remove($db, $path) {
    if (!$path) {
        return;
    }
    foreach ([EV_BN_DB => EV_BN_FS, EV_OLD_BN_DB => EV_OLD_BN_FS] as $dbPath => $fsPath) {
        if (strpos($path, $dbPath) !== 0) {
            continue;
        }
        $base = basename($path);
        if (strpos($base, 'evbanner_') !== 0) {
            return;
        }
        $st = $db->prepare("SELECT COUNT(*) FROM web_event_banners WHERE image = ?");
        $st->bind_param('s', $path);
        $st->execute();
        $n = (int)$st->get_result()->fetch_row()[0];
        $st->close();
        if ($n === 0 && is_file($fsPath . $base)) {
            @unlink($fsPath . $base);
        }
        return;
    }
}

function ev_image_in_use($db, $path) {
    $st = $db->prepare("SELECT (SELECT COUNT(*) FROM web_events WHERE image = ?)
                             + (SELECT COUNT(*) FROM web_event_details WHERE image = ?)
                             + (SELECT COUNT(*) FROM web_event_speakers WHERE image = ?)");
    $st->bind_param('sss', $path, $path, $path);
    $st->execute();
    $n = (int)$st->get_result()->fetch_row()[0];
    $st->close();
    return $n > 0;
}

function ev_remove_image($db, $path) {
    if (!$path) {
        return;
    }
    $dirs = [
        EV_DIR_DB     => EV_DIR_FS,
        EV_SPK_DB     => EV_SPK_FS,
        EV_OLD_DIR_DB => EV_OLD_DIR_FS,
        EV_OLD_SPK_DB => EV_OLD_SPK_FS,
    ];
    foreach ($dirs as $dbPath => $fsPath) {
        if (strpos($path, $dbPath) === 0) {
            $base = basename($path);
            if (!preg_match('/^(event|evd|spk)_/', $base)) {
                return;
            }
            if (ev_image_in_use($db, $path)) {
                return;
            }
            if (is_file($fsPath . $base)) {
                @unlink($fsPath . $base);
            }
            return;
        }
    }
}

ev_ensure_schema($db);

/* EVENT DETAILS PAGE : POST ACTIONS */
function ev_one($db, $sql, $types, ...$params) {
    $st = $db->prepare($sql);
    if ($types !== '') {
        $st->bind_param($types, ...$params);
    }
    $st->execute();
    $r = $st->get_result();
    $row = ($r instanceof mysqli_result) ? $r->fetch_assoc() : null;
    $st->close();
    return $row;
}
function ev_exec($db, $sql, $types, ...$params) {
    $st = $db->prepare($sql);
    if ($types !== '') {
        $st->bind_param($types, ...$params);
    }
    $st->execute();
    $st->close();
}
function ev_next_order($db, $table, $eid) {
    $r = ev_one($db, "SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM $table WHERE event_id = ?", 'i', $eid);
    return (int)$r['n'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eid = (int)($_POST['event_id'] ?? 0);
    $anchor = '';
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Session expired. Please reload the page and try again.');
        }
        if (!ev_one($db, "SELECT id FROM web_events WHERE id = ?", 'i', $eid)) {
            throw new RuntimeException('Event not found.');
        }
        ev_exec($db, "INSERT INTO web_event_details (event_id) VALUES (?) ON DUPLICATE KEY UPDATE event_id = event_id", 'i', $eid);

        $action = $_POST['action'] ?? '';
        $status = (($_POST['status'] ?? '1') === '1') ? 1 : 0;

        /* ---- 1. Article + picture ---- */
        if ($action === 'save_article') {
            $anchor = '#sec-article';
            $vals = [];
            foreach ($EV_LANGS as $c => $n) {
                $vals[] = mb_substr(trim((string)($_POST["about_$c"] ?? '')), 0, 6000);
            }
            if ($vals[0] === '') {
                throw new RuntimeException('English article text is required.');
            }

            $cur = ev_one($db, "SELECT image FROM web_event_details WHERE event_id = ?", 'i', $eid);
            $old = $cur['image'];
            $upErr = null;
            $up = ev_upload($_FILES['image'] ?? null, $upErr, EV_DIR_FS, EV_DIR_DB, 'evd_');
            if ($upErr) {
                throw new RuntimeException($upErr);
            }
            $new = $up ?? (!empty($_POST['reset_image']) ? '' : $old);

            ev_exec($db, "UPDATE web_event_details SET about_en=?, about_bn=?, about_fr=?, about_es=?, about_ru=?, image=? WHERE event_id=?",
                'ssssssi', $vals[0], $vals[1], $vals[2], $vals[3], $vals[4], $new, $eid);
            if ($new !== $old) {
                ev_remove_image($db, $old);
            }
            ev_flash('success', 'Article saved.');

        /* ---- 3. Event information ---- */
        } elseif ($action === 'save_info') {
            $anchor = '#sec-info';
            $cost   = ev_txt($_POST['cost'] ?? '', 60);
            $total  = max(0, (int)($_POST['total_slots'] ?? 0));
            $booked = max(0, (int)($_POST['booked_slots'] ?? 0));
            if ($total > 0 && $booked > $total) {
                throw new RuntimeException('Booked slots cannot be more than total slots.');
            }
            $book = ev_link($_POST['book_url'] ?? '', 'Book Now link');
            ev_exec($db, "UPDATE web_event_details SET cost=?, total_slots=?, booked_slots=?, book_url=? WHERE event_id=?",
                'siisi', $cost, $total, $booked, $book, $eid);
            ev_flash('success', 'Event information saved.');

        /* ---- 4. Venue & contact ---- */
        } elseif ($action === 'save_venue') {
            $anchor = '#sec-venue';
            $p = [];
            foreach ($EV_LANGS as $c => $n) {
                $p[] = ev_txt($_POST["venue_$c"] ?? '', 255);
            }
            foreach ($EV_LANGS as $c => $n) {
                $p[] = ev_txt($_POST["address_$c"] ?? '', 500);
            }
            $phone = ev_txt($_POST['phone'] ?? '', 60);
            if (!preg_match('/^[\p{N}+()\-\s.]*$/u', $phone)) {
                throw new RuntimeException('Phone number can only contain digits, + ( ) - and spaces.');
            }
            $p[] = $phone;
            $p[] = ev_website($_POST['website'] ?? '');
            foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 'youtube' => 'YouTube'] as $k => $lab) {
                $p[] = ev_url_strict($_POST[$k] ?? '', $lab . ' link');
            }
            $p[] = ev_map($_POST['map_embed'] ?? '');
            $p[] = $eid;
            ev_exec($db, "UPDATE web_event_details SET
                venue_en=?, venue_bn=?, venue_fr=?, venue_es=?, venue_ru=?,
                address_en=?, address_bn=?, address_fr=?, address_es=?, address_ru=?,
                phone=?, website=?, facebook=?, instagram=?, linkedin=?, pinterest=?, youtube=?, map_embed=?
                WHERE event_id=?", str_repeat('s', 18) . 'i', ...$p);
            ev_flash('success', 'Venue & contact saved.');

        /* ---- 2. Highlights ---- */
        } elseif ($action === 'feature_save') {
            $anchor = '#sec-features';
            $fid = (int)($_POST['fid'] ?? 0);
            $h = [];
            $d = [];
            foreach ($EV_LANGS as $c => $n) {
                $h[] = ev_txt($_POST["heading_$c"] ?? '', 255);
                $d[] = mb_substr(trim((string)($_POST["description_$c"] ?? '')), 0, 2000);
            }
            if ($h[0] === '') {
                throw new RuntimeException('English heading is required.');
            }
            $sortIn = trim((string)($_POST['sort_order'] ?? ''));
            $sort = ($sortIn === '') ? ev_next_order($db, 'web_event_features', $eid) : (int)$sortIn;
            $p = array_merge($h, $d);
            if ($fid === 0) {
                ev_exec($db, "INSERT INTO web_event_features (event_id, heading_en,heading_bn,heading_fr,heading_es,heading_ru,
                        description_en,description_bn,description_fr,description_es,description_ru, sort_order, status)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)", 'i' . str_repeat('s', 10) . 'ii', $eid, ...array_merge($p, [$sort, $status]));
                ev_flash('success', 'Highlight added.');
            } else {
                ev_exec($db, "UPDATE web_event_features SET heading_en=?,heading_bn=?,heading_fr=?,heading_es=?,heading_ru=?,
                        description_en=?,description_bn=?,description_fr=?,description_es=?,description_ru=?, sort_order=?, status=?
                        WHERE id=? AND event_id=?", str_repeat('s', 10) . 'iiii', ...array_merge($p, [$sort, $status, $fid, $eid]));
                ev_flash('success', 'Highlight updated.');
            }
        } elseif ($action === 'feature_toggle') {
            $anchor = '#sec-features';
            ev_exec($db, "UPDATE web_event_features SET status = 1 - status WHERE id=? AND event_id=?", 'ii', (int)($_POST['fid'] ?? 0), $eid);
            ev_flash('success', 'Highlight status changed.');
        } elseif ($action === 'feature_delete') {
            $anchor = '#sec-features';
            ev_exec($db, "DELETE FROM web_event_features WHERE id=? AND event_id=?", 'ii', (int)($_POST['fid'] ?? 0), $eid);
            ev_flash('success', 'Highlight deleted.');

        /* ---- 5. Speakers ---- */
        } elseif ($action === 'speaker_save') {
            $anchor = '#sec-speakers';
            $sid = (int)($_POST['sid'] ?? 0);
            $nm = [];
            $ds = [];
            foreach ($EV_LANGS as $c => $n) {
                $nm[] = ev_txt($_POST["name_$c"] ?? '', 255);
                $ds[] = ev_txt($_POST["designation_$c"] ?? '', 255);
            }
            if ($nm[0] === '') {
                throw new RuntimeException('English name is required.');
            }
            $soc = [ev_url_strict($_POST['skype'] ?? '', 'Skype link'), ev_url_strict($_POST['linkedin'] ?? '', 'LinkedIn link'), ev_url_strict($_POST['facebook'] ?? '', 'Facebook link')];
            $sortIn = trim((string)($_POST['sort_order'] ?? ''));
            $sort = ($sortIn === '') ? ev_next_order($db, 'web_event_speakers', $eid) : (int)$sortIn;

            $upErr = null;
            $up = ev_upload($_FILES['image'] ?? null, $upErr, EV_SPK_FS, EV_SPK_DB, 'spk_');
            if ($upErr) {
                throw new RuntimeException($upErr);
            }

            if ($sid === 0) {
                if (!$up) {
                    throw new RuntimeException('Please choose a photo for the new speaker.');
                }
                ev_exec($db, "INSERT INTO web_event_speakers (event_id, image,
                        name_en,name_bn,name_fr,name_es,name_ru, designation_en,designation_bn,designation_fr,designation_es,designation_ru,
                        skype, linkedin, facebook, sort_order, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                        'is' . str_repeat('s', 13) . 'ii', $eid, $up, ...array_merge($nm, $ds, $soc, [$sort, $status]));
                ev_flash('success', 'Speaker added.');
            } else {
                $old = ev_one($db, "SELECT image FROM web_event_speakers WHERE id=? AND event_id=?", 'ii', $sid, $eid);
                if (!$old) {
                    throw new RuntimeException('Speaker not found.');
                }
                $img = $up ?? $old['image'];
                ev_exec($db, "UPDATE web_event_speakers SET image=?,
                        name_en=?,name_bn=?,name_fr=?,name_es=?,name_ru=?, designation_en=?,designation_bn=?,designation_fr=?,designation_es=?,designation_ru=?,
                        skype=?, linkedin=?, facebook=?, sort_order=?, status=? WHERE id=? AND event_id=?",
                        str_repeat('s', 14) . 'iiii', $img, ...array_merge($nm, $ds, $soc, [$sort, $status, $sid, $eid]));
                if ($up) {
                    ev_remove_image($db, $old['image']);
                }
                ev_flash('success', 'Speaker updated.');
            }
        } elseif ($action === 'speaker_toggle') {
            $anchor = '#sec-speakers';
            ev_exec($db, "UPDATE web_event_speakers SET status = 1 - status WHERE id=? AND event_id=?", 'ii', (int)($_POST['sid'] ?? 0), $eid);
            ev_flash('success', 'Speaker status changed.');
        } elseif ($action === 'speaker_delete') {
            $anchor = '#sec-speakers';
            $sid = (int)($_POST['sid'] ?? 0);
            $old = ev_one($db, "SELECT image FROM web_event_speakers WHERE id=? AND event_id=?", 'ii', $sid, $eid);
            ev_exec($db, "DELETE FROM web_event_speakers WHERE id=? AND event_id=?", 'ii', $sid, $eid);
            if ($old) {
                ev_remove_image($db, $old['image']);
            }
            ev_flash('success', 'Speaker deleted.');

        /* ---- 7. Breadcrumb banner image (shared by all events) ---- */
        } elseif ($action === 'banner_save') {
            $anchor = '#sec-banner';
            $upErr = null;
            $newBn = ev_banner_upload($_FILES['banner'] ?? null, $upErr);
            if ($upErr) {
                throw new RuntimeException($upErr);
            }
            $oldBn = ev_one($db, "SELECT image FROM web_event_banners WHERE page_key = 'details'", '');
            $img = $newBn ?: (string)($oldBn['image'] ?? '');
            if (!$newBn && !empty($_POST['banner_remove'])) {
                $img = '';
            }
            ev_exec($db, "INSERT INTO web_event_banners (page_key, image) VALUES ('details', ?) ON DUPLICATE KEY UPDATE image = VALUES(image)", 's', $img);
            if ($oldBn && $oldBn['image'] !== $img) {
                ev_banner_remove($db, $oldBn['image']);
            }
            ev_flash('success', 'Breadcrumb banner saved.');

        /* ---- 6. Page labels (shared by all events) ---- */
        } elseif ($action === 'labels_save') {
            $anchor = '#sec-labels';
            $st = $db->prepare("INSERT INTO web_event_labels (label_key,label_en,label_bn,label_fr,label_es,label_ru) VALUES (?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE label_en=VALUES(label_en), label_bn=VALUES(label_bn), label_fr=VALUES(label_fr), label_es=VALUES(label_es), label_ru=VALUES(label_ru)");
            foreach (ev_default_labels() as $key => $def) {
                $v = [];
                foreach (array_keys($EV_LANGS) as $i => $c) {
                    $v[] = ev_txt($_POST['lbl'][$key][$c] ?? '', 255);
                }
                if ($v[0] === '') {
                    $v[0] = $def[0];
                }
                $st->bind_param('ssssss', $key, $v[0], $v[1], $v[2], $v[3], $v[4]);
                $st->execute();
            }
            $st->close();
            ev_flash('success', 'Page labels saved.');
        }
    } catch (Throwable $e) {
        ev_flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again.');
    }
    header("Location: web-event-details.php" . ($eid > 0 ? "?id=$eid" : '') . $anchor);
    exit();
}

/* ------------------------------------------------------------------
 * EVENT DETAILS PAGE : DATA
 * ------------------------------------------------------------------ */
$flash = $_SESSION['ev_flash'] ?? null;
unset($_SESSION['ev_flash']);

$allEvents = [];
$res = $db->query("SELECT id, title_en, event_date, event_time FROM web_events ORDER BY sort_order ASC, id ASC");
while ($r = $res->fetch_assoc()) {
    $allEvents[(int)$r['id']] = $r;
}

$eid = (int)($_GET['id'] ?? 0);
if (!isset($allEvents[$eid])) {
    $eid = $allEvents ? (int)array_key_first($allEvents) : 0;
}

$ev = $det = null;
$features = $speakers = [];
if ($eid) {
    $ev  = ev_one($db, "SELECT * FROM web_events WHERE id = ?", 'i', $eid);
    $det = ev_one($db, "SELECT * FROM web_event_details WHERE event_id = ?", 'i', $eid);
    if (!$det) {
        $det = ['image' => '', 'cost' => '', 'total_slots' => 0, 'booked_slots' => 0, 'book_url' => '',
                'phone' => '', 'website' => '', 'facebook' => '', 'instagram' => '', 'linkedin' => '', 'pinterest' => '', 'youtube' => '', 'map_embed' => ''];
        foreach ($EV_LANGS as $c => $n) {
            $det["about_$c"] = '';
            $det["venue_$c"] = '';
            $det["address_$c"] = '';
        }
    }
    $r = $db->query("SELECT * FROM web_event_features WHERE event_id = $eid ORDER BY sort_order ASC, id ASC");
    while ($x = $r->fetch_assoc()) {
        $features[] = $x;
    }
    $r = $db->query("SELECT * FROM web_event_speakers WHERE event_id = $eid ORDER BY sort_order ASC, id ASC");
    while ($x = $r->fetch_assoc()) {
        $speakers[] = $x;
    }
}

$labelRows = [];
$r = $db->query("SELECT * FROM web_event_labels");
while ($x = $r->fetch_assoc()) {
    $labelRows[$x['label_key']] = $x;
}
$labelDefaults = ev_default_labels();
$bnRow = ev_one($db, "SELECT image FROM web_event_banners WHERE page_key = 'details'", '');
$detailsBanner = (string)($bnRow['image'] ?? '');

function ev_tabs_html($langs, $star = true) {
    $o = '<div class="bd-tabs" role="tablist" aria-label="Languages">';
    $first = true;
    foreach ($langs as $c => $n) {
        $o .= '<button type="button" role="tab" class="bd-tab' . ($first ? ' active' : '') . '" data-lc="' . $c . '" aria-selected="' . ($first ? 'true' : 'false') . '">'
            . '<span class="bd-tab-code">' . strtoupper($c) . '</span> ' . h(explode(' (', $n)[0])
            . ($star && $c === 'en' ? ' <span class="bd-req">*</span>' : '') . '<i class="bd-fill"></i></button>';
        $first = false;
    }
    return $o . '</div>';
}
function ev_lang_badges($row, $base, $langs) {
    $o = '<div class="bd-langs">';
    foreach ($langs as $c => $n) {
        if ($c === 'en') {
            continue;
        }
        $miss = trim((string)$row["{$base}_$c"]) === '';
        $o .= '<span class="bd-lang' . ($miss ? ' miss' : '') . '" title="' . h($n) . ($miss ? ' (missing)' : '') . '">' . strtoupper($c) . '</span>';
    }
    return $o . '</div>';
}
$evTitle   = $ev ? $ev['title_en'] : '';
$previewImg = $ev ? ($det['image'] !== '' ? $det['image'] : $ev['image']) : '';
$evTs = $ev ? strtotime($ev['event_date'] . ' ' . $ev['event_time']) : 0;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Event Details Page &middot; Admin Panel</title>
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
            --bd-shadow:
                0 1px 2px rgba(15, 23, 42, 0.04), 0 8px 24px -12px rgba(15, 23, 42, 0.1);
        }
        .main-panel .content-wrapper.bd-wrapper {
            background: var(--bd-bg);
            font-family:
                "Inter",
                system-ui,
                -apple-system,
                "Segoe UI",
                Roboto,
                sans-serif;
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
            opacity: 0.6;
        }
        .bd-crumbs strong {
            color: var(--bd-text);
            font-weight: 600;
        }
        .bd-h1 {
            font-size: 28px;
            font-weight: 700;
            letter-spacing: -0.02em;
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
            opacity: 0.25;
            animation: bdPulse 1.8s infinite;
        }
        .bd-pill.is-inactive {
            color: var(--bd-danger);
        }
        @keyframes bdPulse {
            0% {
                transform: scale(0.6);
                opacity: 0.4;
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
            transition: background 0.2s;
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
            transition: background 0.2s;
        }
        .bd-switch-thumb {
            position: absolute;
            top: 2px;
            left: 2px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
            transition: transform 0.2s;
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
            letter-spacing: -0.01em;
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
            transition: all 0.15s;
        }
        .bd-tab:hover {
            color: var(--bd-text);
        }
        .bd-tab-code {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.05em;
            padding: 2px 6px;
            border-radius: 6px;
            background: rgba(15, 23, 42, 0.07);
        }
        .bd-tab.active {
            background: #fff;
            color: var(--bd-primary);
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12);
        }
        .bd-tab.active .bd-tab-code {
            background: var(--bd-primary-soft);
            color: var(--bd-primary);
        }
        .bdr-panel {
            display: none;
            animation: bdFade 0.25s ease;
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
            letter-spacing: 0.08em;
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
        .bd-field input[type="text"] {
            width: 100%;
            height: 42px;
            padding: 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            background: #fff;
            font-size: 14px;
            color: var(--bd-text);
            transition:
                border-color 0.15s,
                box-shadow 0.15s;
            outline: 0;
        }
        .bd-field input[type="text"]:hover {
            border-color: #b9c1d4;
        }
        .bd-field input[type="text"]:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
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
            transition: color 0.15s;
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
            transition: all 0.2s;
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
            background: rgba(15, 23, 42, 0.78);
            color: #fff;
            font-size: 12px;
            font-weight: 600;
            padding: 7px 12px;
            border-radius: 8px;
            backdrop-filter: blur(4px);
            opacity: 0;
            transform: translateY(4px);
            transition: all 0.2s;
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
            transition: all 0.15s;
            font-family: inherit;
        }
        .bd-btn-block {
            width: 100%;
            margin-top: 14px;
        }
        .bd-btn-primary {
            background: var(--bd-primary);
            color: #fff;
            box-shadow: 0 6px 16px -6px rgba(79, 70, 229, 0.6);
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
            background: rgba(255, 255, 255, 0.85);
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
            box-shadow: 0 12px 32px -8px rgba(15, 23, 42, 0.25);
            font-size: 14px;
            font-weight: 500;
            animation: bdSlide 0.35s cubic-bezier(0.2, 0.8, 0.2, 1);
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
            transition: all 0.3s;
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
            grid-column: 1/-1;
        }
        .bd-icon-amber {
            background: #fef3c7;
            color: #d97706;
        }
        .bd-field input[type="email"],
        .bd-field input[type="url"],
        .bd-field textarea {
            width: 100%;
            padding: 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            background: #fff;
            font-size: 14px;
            color: var(--bd-text);
            transition:
                border-color 0.15s,
                box-shadow 0.15s;
            outline: 0;
            font-family: inherit;
        }
        .bd-field input[type="email"],
        .bd-field input[type="url"] {
            height: 42px;
        }
        .bd-field textarea {
            padding: 10px 14px;
            line-height: 1.5;
            resize: vertical;
            min-height: 64px;
        }
        .bd-field input[type="email"]:hover,
        .bd-field input[type="url"]:hover,
        .bd-field textarea:hover {
            border-color: #b9c1d4;
        }
        .bd-field input[type="email"]:focus,
        .bd-field input[type="url"]:focus,
        .bd-field textarea:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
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
            transition: background 0.2s;
        }
        .bd-toggle-thumb {
            position: absolute;
            top: 3px;
            left: 3px;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
            transition: transform 0.2s;
        }
        .bd-toggle input:checked + .bd-toggle-track {
            background: var(--bd-success);
        }
        .bd-toggle input:checked + .bd-toggle-track .bd-toggle-thumb {
            transform: translateX(18px);
        }
        .bd-toggle input:focus-visible + .bd-toggle-track {
            outline: 3px solid rgba(22, 163, 74, 0.25);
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
            transition: opacity 0.2s;
        }
        .bd-event-fields.is-off {
            opacity: 0.45;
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
            transition: all 0.15s;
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
            box-shadow: 0 6px 16px -6px rgba(79, 70, 229, 0.6);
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
        .bd-field input[type="number"] {
            width: 100%;
            height: 42px;
            padding: 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            background: #fff;
            font-size: 14px;
            color: var(--bd-text);
            transition:
                border-color 0.15s,
                box-shadow 0.15s;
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
        .bd-field input[type="number"]:hover {
            border-color: #b9c1d4;
        }
        .bd-field select:focus,
        .bd-field input[type="number"]:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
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
            letter-spacing: 0.06em;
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
            transition: filter 0.15s;
            font-family: inherit;
        }
        .bd-st:hover {
            filter: brightness(0.95);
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
            transition: all 0.15s;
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
            box-shadow: 0 8px 24px -12px rgba(15, 23, 42, 0.25);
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
            background: rgba(15, 23, 42, 0.07);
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
            border: 1px solid rgba(255, 255, 255, 0.18);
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
            opacity: 0.45;
            filter: grayscale(0.6);
        }

        /* ---- additions for events pages ---- */
        .bd-icon-slate {
            background: #e2e8f0;
            color: #475569;
        }
        .bd-icon-red {
            background: #ffe4e6;
            color: #e11d48;
        }
        .bd-btn-danger {
            background: var(--bd-danger);
            color: #fff;
            box-shadow: 0 6px 16px -6px rgba(225, 29, 72, 0.6);
        }
        .bd-btn-danger:hover {
            background: #be123c;
            color: #fff;
        }
        .bd-nowrap {
            white-space: nowrap;
        }
        .bd-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .bd-stat {
            display: flex;
            align-items: center;
            gap: 14px;
            background: #fff;
            border: 1px solid var(--bd-border);
            border-radius: var(--bd-radius);
            padding: 16px 20px;
            box-shadow: var(--bd-shadow);
        }
        .bd-stat strong {
            display: block;
            font-size: 26px;
            line-height: 1.1;
            letter-spacing: -0.02em;
        }
        .bd-stat span:not(.bd-icon) {
            font-size: 12.5px;
            color: var(--bd-muted);
            font-weight: 500;
        }
        @media (max-width: 640px) {
            .bd-stats {
                grid-template-columns: 1fr;
            }
        }
        .bd-cell-title {
            font-weight: 700;
            line-height: 1.4;
            max-width: 460px;
        }
        .bd-cell-sub {
            color: var(--bd-muted);
            font-size: 12.5px;
            margin-top: 3px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .bd-langs {
            display: flex;
            gap: 5px;
            margin-top: 8px;
            flex-wrap: wrap;
        }
        .bd-lang {
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 6px;
            background: #dcfce7;
            color: #15803d;
        }
        .bd-lang.miss {
            background: #eef0f3;
            color: #94a3b8;
        }
        .bd-avatar {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid var(--bd-border);
            background: #f1f5f9;
            display: block;
        }
        .bd-empty-icon {
            display: block;
            font-size: 34px;
            color: #cbd5e1;
            margin-bottom: 10px;
        }
        .bd-fill {
            display: inline-block;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #cbd5e1;
            margin-left: 2px;
        }
        .bd-tab.filled .bd-fill {
            background: #16a34a;
        }
        .bd-grid-3 {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        .bd-span-3 {
            grid-column: 1/-1;
        }
        @media (max-width: 767px) {
            .bd-grid-3 {
                grid-template-columns: 1fr;
            }
        }
        .bd-field textarea.bd-tall {
            min-height: 260px;
        }
        .bd-check {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 12px;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .bd-check input {
            width: 17px;
            height: 17px;
        }

        /* Side picture box (events) */
        .bd-side {
            border: 1px solid var(--bd-border);
            border-radius: 14px;
            padding: 16px;
            align-self: start;
            background: #fafbff;
        }
        .bd-side h4 {
            margin: 0 0 12px;
            font-size: 14px;
            font-weight: 700;
        }
        .bd-pv {
            width: 100%;
            aspect-ratio: 3/2;
            border-radius: 10px;
            background: #eef1f7;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            font-size: 30px;
            margin-bottom: 12px;
        }
        .bd-pv img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .bd-pv-wide {
            aspect-ratio: 16/5;
        }
        .bd-pv-square {
            aspect-ratio: 1/1;
            max-width: 200px;
            margin-left: auto;
            margin-right: auto;
        }
        .bd-banner-box {
            max-width: 520px;
        }

        /* Segmented radio (Show / Hide) */
        .bd-radio-seg {
            display: flex;
            gap: 4px;
            padding: 4px;
            background: #f1f3f9;
            border-radius: 10px;
            height: 42px;
        }
        .bd-radio-seg label {
            flex: 1;
            margin: 0;
            cursor: pointer;
        }
        .bd-radio-seg input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .bd-radio-seg span {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 100%;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            color: var(--bd-muted);
            transition: all 0.15s;
        }
        .bd-radio-seg input:checked + span {
            background: #fff;
            color: var(--bd-primary);
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12);
        }
        .bd-radio-seg input:focus-visible + span {
            outline: 2px solid var(--bd-primary);
        }

        /* Modals */
        .bd-modal {
            position: fixed;
            inset: 0;
            z-index: 2000;
            display: none;
            align-items: flex-start;
            justify-content: center;
            padding: 5vh 16px;
            background: rgba(15, 23, 42, 0.55);
            overflow-y: auto;
        }
        .bd-modal.open {
            display: flex;
        }
        .bd-dialog {
            background: #fff;
            border-radius: 18px;
            width: 100%;
            max-width: 960px;
            box-shadow: 0 30px 80px rgba(15, 23, 42, 0.35);
            animation: bdIn 0.18s ease-out;
            font-family: "Inter", system-ui, sans-serif;
            color: var(--bd-text);
        }
        .bd-dialog.md {
            max-width: 720px;
        }
        .bd-dialog.sm {
            max-width: 440px;
        }
        @keyframes bdIn {
            from {
                opacity: 0;
                transform: translateY(10px) scale(0.985);
            }
            to {
                opacity: 1;
                transform: none;
            }
        }
        .bd-dialog * {
            box-sizing: border-box;
        }
        .bd-mh {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 18px 26px;
            border-bottom: 1px solid var(--bd-border);
        }
        .bd-mh h3 {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--bd-text);
        }
        .bd-mh .bd-icon {
            width: 38px;
            height: 38px;
            font-size: 15px;
        }
        .bd-x {
            border: 0;
            background: #f1f3f9;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 15px;
            color: #475569;
        }
        .bd-x:hover {
            background: #e2e6f0;
        }
        .bd-mb {
            padding: 24px 26px;
        }
        .bd-mf {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 16px 26px;
            border-top: 1px solid var(--bd-border);
            background: #fafbff;
            border-radius: 0 0 18px 18px;
        }
        .bd-modal-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 260px;
            gap: 24px;
        }
        .bd-modal-row {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-top: 6px;
            padding-top: 20px;
            border-top: 1px dashed var(--bd-border);
        }
        .bd-modal-row-2 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .bd-modal-text {
            margin: 0;
            line-height: 1.6;
            color: #334155;
        }
        @media (max-width: 860px) {
            .bd-modal-grid {
                grid-template-columns: 1fr;
            }
            .bd-modal-row {
                grid-template-columns: 1fr 1fr;
            }
            .bd-mh,
            .bd-mb,
            .bd-mf {
                padding-left: 18px;
                padding-right: 18px;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .bd-dialog {
                animation: none;
            }
        }

        /* Details page: picker, section nav, labels */
        .bd-picker-card {
            padding: 16px 20px;
            margin-bottom: 16px;
        }
        .bd-picker {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }
        .bd-picker-main {
            flex: 1;
            min-width: 240px;
        }
        .bd-picker-main label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--bd-muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin: 0 0 6px;
        }
        .bd-picker-main select {
            width: 100%;
            height: 42px;
            padding: 0 34px 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            background: #fff;
            font-size: 14px;
            font-weight: 600;
            color: var(--bd-text);
            outline: 0;
            appearance: none;
            -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
        }
        .bd-picker-main select:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
        }
        .bd-picker-meta {
            display: flex;
            gap: 16px;
            color: var(--bd-muted);
            font-size: 13px;
            font-weight: 600;
            flex-wrap: wrap;
        }
        .bd-picker-meta i {
            margin-right: 6px;
        }
        .bd-secnav {
            position: sticky;
            top: 70px;
            z-index: 30;
            display: flex;
            gap: 6px;
            padding: 6px;
            margin-bottom: 24px;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: saturate(180%) blur(10px);
            border: 1px solid var(--bd-border);
            border-radius: 14px;
            box-shadow: var(--bd-shadow);
            overflow-x: auto;
            scrollbar-width: none;
        }
        .bd-secnav::-webkit-scrollbar {
            display: none;
        }
        .bd-secnav a {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            text-decoration: none;
            white-space: nowrap;
            transition: all 0.15s;
        }
        .bd-secnav a span {
            display: inline-grid;
            place-items: center;
            width: 20px;
            height: 20px;
            border-radius: 6px;
            background: #eef0f7;
            font-size: 11px;
            font-weight: 700;
        }
        .bd-secnav a:hover {
            background: #f1f3f9;
            color: var(--bd-text);
            text-decoration: none;
        }
        .bd-secnav a.active {
            background: var(--bd-primary-soft);
            color: var(--bd-primary);
        }
        .bd-secnav a.active span {
            background: var(--bd-primary);
            color: #fff;
        }
        .bd-section {
            display: block;
            margin-bottom: 24px;
            scroll-margin-top: 130px;
        }
        .bd-section > .bd-card {
            margin-bottom: 0;
        }
        .bd-card-head h2 .bd-tag {
            margin-left: 8px;
            vertical-align: middle;
            font-size: 11px;
        }
        .bd-card-head p a {
            color: var(--bd-primary);
            font-weight: 600;
        }
        .bd-label-row {
            display: grid;
            grid-template-columns: 220px minmax(0, 1fr);
            gap: 16px;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #f0f2f7;
        }
        .bd-label-row:last-of-type {
            border-bottom: 0;
        }
        .bd-label-row b {
            font-size: 13.5px;
        }
        .bd-label-row small {
            display: block;
            color: var(--bd-muted);
            font-weight: 500;
            margin-top: 2px;
            word-break: break-word;
        }
        .bd-label-row input {
            width: 100%;
            height: 42px;
            padding: 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            font-size: 14px;
            outline: 0;
            font-family: inherit;
        }
        .bd-label-row input:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
        }
        @media (max-width: 767px) {
            .bd-label-row {
                grid-template-columns: 1fr;
            }
        }
        .bd-noevent {
            text-align: center;
            padding: 50px 20px;
        }
        .bd-noevent i {
            font-size: 42px;
            color: #cbd5e1;
            display: block;
            margin-bottom: 12px;
        }
        .bd-noevent p {
            color: var(--bd-muted);
            margin-bottom: 18px;
        }
        .bd-modal .bd-form-actions {
            margin-top: 0;
        }
        .bd-modal .bd-group-flush {
            margin-top: 8px;
            padding-top: 18px;
        }
    </style>
</head>

<body>
    <div class="container-scroller">
        <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
            <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                <a class="navbar-brand brand-logo me-5" href="index.php">
                    <img src="images/nexora-logo.png" class="me-2" alt="logo" />
                </a>
                <a class="navbar-brand brand-logo-mini" href="index.php">
                    <img src="images/logo-mini.png" alt="logo" />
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
                    $short = function ($n) {
                        return explode(' (', $n)[0];
                    };
                    $brandIcons = [
                        'facebook'  => ['Facebook link',  'fa-brands fa-facebook'],
                        'instagram' => ['Instagram link', 'fa-brands fa-instagram'],
                        'linkedin'  => ['LinkedIn link',  'fa-brands fa-linkedin'],
                        'pinterest' => ['Pinterest link', 'fa-brands fa-pinterest'],
                        'youtube'   => ['YouTube link',   'fa-brands fa-youtube'],
                    ];
                    ?>

                    <div class="bd-page">

                        <!-- Toasts -->
                        <div class="bd-toasts" aria-live="polite">
                            <?php if ($flash): ?>
                                <div class="bd-toast <?= $flash['type'] === 'success' ? 'bd-toast-success' : 'bd-toast-error' ?>" role="<?= $flash['type'] === 'success' ? 'status' : 'alert' ?>">
                                    <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                                    <span><?= h($flash['text']) ?></span>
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
                                    <a href="web-events.php">Events</a>
                                    <i class="fa-solid fa-chevron-right"></i>
                                    <strong>Event Details</strong>
                                </nav>
                                <h1 class="bd-h1">Event Details Page</h1>
                                <p class="bd-sub">Article, highlights, information, venue, speakers and labels for one event.</p>
                            </div>

                            <div class="bd-header-actions">
                                <a class="bd-btn bd-btn-ghost" href="web-events.php"><i class="fa-solid fa-arrow-left"></i> Events List</a>
                                <?php if ($eid): ?>
                                    <a class="bd-btn bd-btn-primary" href="../event-details.php?id=<?= (int)$eid ?>" target="_blank" rel="noopener">
                                        <i class="fa-solid fa-eye"></i> Preview
                                    </a>
                                <?php endif; ?>
                            </div>
                        </header>

                        <?php if ($eid): ?>
                            <!-- Event picker + section navigation -->
                            <section class="bd-card bd-picker-card">
                                <div class="bd-picker">
                                    <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-calendar-check"></i></span>
                                    <div class="bd-picker-main">
                                        <label for="evPick">Editing event</label>
                                        <select id="evPick">
                                            <?php foreach ($allEvents as $id => $a): ?>
                                                <option value="<?= (int)$id ?>"<?= $id === $eid ? ' selected' : '' ?>><?= (int)$id ?>. <?= h(mb_strimwidth($a['title_en'], 0, 90, '…', 'UTF-8')) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="bd-picker-meta">
                                        <span><i class="fa-regular fa-calendar"></i> <?= date('M j, Y', $evTs) ?></span>
                                        <span><i class="fa-regular fa-clock"></i> <?= date('g:i a', $evTs) ?></span>
                                    </div>
                                </div>
                            </section>

                            <nav class="bd-secnav" aria-label="Sections">
                                <a href="#sec-article"><span>1</span> Article</a>
                                <a href="#sec-features"><span>2</span> Highlights</a>
                                <a href="#sec-info"><span>3</span> Information</a>
                                <a href="#sec-venue"><span>4</span> Venue &amp; Contact</a>
                                <a href="#sec-speakers"><span>5</span> Speakers</a>
                                <a href="#sec-labels"><span>6</span> Page Labels</a>
                                <a href="#sec-banner"><span>7</span> Banner</a>
                            </nav>
                        <?php endif; ?>

                        <?php if (!$eid): ?>

                        <section class="bd-card">
                            <div class="bd-noevent">
                                <i class="fa-regular fa-calendar-xmark"></i>
                                <p>No events yet. Add an event first, then come back to write its details.</p>
                                <a class="bd-btn bd-btn-primary" href="web-events.php"><i class="fa-solid fa-plus"></i> Go to Events</a>
                            </div>
                        </section>

                        <?php else: ?>

                        <!-- ================= 1. ARTICLE ================= -->
                        <form method="post" action="web-event-details.php" enctype="multipart/form-data" id="sec-article" class="bd-section">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="save_article">
                            <input type="hidden" name="event_id" value="<?= (int)$eid ?>">

                            <section class="bd-card">
                                <div class="bd-card-head">
                                    <span class="bd-icon bd-icon-blue">1</span>
                                    <div><h2>About The Event <span class="bd-tag bd-tag-blue">Article</span></h2><p>The long text and wide picture at the top of the page.</p></div>
                                </div>

                                <div class="bd-modal-grid bd-tabgroup">
                                    <div>
                                        <?= ev_tabs_html($EV_LANGS) ?>
                                        <?php
                                        $first = true;
                                        foreach ($EV_LANGS as $c => $n):
                                        ?>
                                            <div class="bdr-panel<?= $first ? ' active' : '' ?>" data-pane="<?= $c ?>">
                                                <div class="bd-field">
                                                    <label>Article <?= $c === 'en' ? '<span class="bd-req">*</span>' : '' ?> <span class="bd-opt">(<?= h($n) ?>)</span></label>
                                                    <textarea name="about_<?= $c ?>" rows="9" class="bd-tall"><?= h($det["about_$c"]) ?></textarea>
                                                </div>
                                            </div>
                                        <?php $first = false; endforeach; ?>
                                    </div>

                                    <div class="bd-side">
                                        <h4>Wide picture</h4>
                                        <div class="bd-pv"><?php if ($previewImg): ?><img src="../<?= h($previewImg) ?>" alt=""><?php else: ?><i class="fa-regular fa-image"></i><?php endif; ?></div>
                                        <label class="bd-btn bd-btn-ghost bd-btn-block bd-btn-flush" for="artImage"><i class="fa-solid fa-cloud-arrow-up"></i> Choose image</label>
                                        <input type="file" name="image" id="artImage" accept="image/jpeg,image/png,image/webp" data-preview hidden>
                                        <p class="bd-hint">Best size 1200 &times; 800 &middot; JPG, PNG, WEBP &middot; max 5 MB<br>Leave empty to keep the existing image.</p>
                                        <?php if ($det['image'] !== ''): ?>
                                            <label class="bd-check"><input type="checkbox" name="reset_image" value="1"> Use the event list image again</label>
                                        <?php else: ?>
                                            <p class="bd-hint">Now using the event list image.</p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="bd-form-actions"><button class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Article</button></div>
                            </section>
                        </form>

                        <!-- ================= 2. HIGHLIGHTS ================= -->
                        <section class="bd-card bd-section" id="sec-features">
                            <div class="bd-card-head">
                                <span class="bd-icon bd-icon-violet">2</span>
                                <div><h2>Highlights</h2><p><?= count($features) ?> item<?= count($features) === 1 ? '' : 's' ?> shown as a feature list.</p></div>
                                <button type="button" class="bd-btn bd-btn-primary bd-btn-sm bd-head-btn" data-ev-open="evFeatModal"><i class="fa-solid fa-plus"></i> Add Highlight</button>
                            </div>

                            <div class="bd-table-wrap">
                                <table class="bd-table">
                                    <thead><tr><th style="width:48px">#</th><th>Heading</th><th style="width:70px">Order</th><th>Status</th><th class="bd-th-actions">Actions</th></tr></thead>
                                    <tbody>
                                    <?php if (!$features): ?><tr><td colspan="5" class="bd-empty"><i class="fa-solid fa-list-check bd-empty-icon"></i>No highlights yet.</td></tr><?php endif; ?>
                                    <?php foreach ($features as $i => $f): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <div class="bd-cell-title"><?= h($f['heading_en']) ?></div>
                                                <div class="bd-cell-sub"><?= h(mb_strimwidth((string)$f['description_en'], 0, 110, '…', 'UTF-8')) ?></div>
                                                <?= ev_lang_badges($f, 'heading', $EV_LANGS) ?>
                                            </td>
                                            <td><?= (int)$f['sort_order'] ?></td>
                                            <td>
                                                <form method="post" action="web-event-details.php" class="bd-inline">
                                                    <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="feature_toggle">
                                                    <input type="hidden" name="event_id" value="<?= (int)$eid ?>"><input type="hidden" name="fid" value="<?= (int)$f['id'] ?>">
                                                    <button class="bd-st <?= (int)$f['status'] ? 'on' : 'off' ?>" title="Click to change"><i class="fa-solid fa-power-off"></i> <?= (int)$f['status'] ? 'Active' : 'Hidden' ?></button>
                                                </form>
                                            </td>
                                            <td class="bd-td-actions">
                                                <button type="button" class="bd-icon-btn" title="Edit" data-ev-open="evFeatModal" data-ev-json="<?= h(json_encode($f, JSON_UNESCAPED_UNICODE)) ?>"><i class="fa-solid fa-pen"></i></button>
                                                <button type="button" class="bd-icon-btn danger" title="Delete" data-ev-del data-action="feature_delete" data-field="fid" data-id="<?= (int)$f['id'] ?>" data-name="<?= h($f['heading_en']) ?>"><i class="fa-solid fa-trash"></i></button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <!-- ================= 3. INFORMATION ================= -->
                        <form method="post" action="web-event-details.php" id="sec-info" class="bd-section">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="save_info">
                            <input type="hidden" name="event_id" value="<?= (int)$eid ?>">

                            <section class="bd-card">
                                <div class="bd-card-head">
                                    <span class="bd-icon bd-icon-green">3</span>
                                    <div>
                                        <h2>Event Information</h2>
                                        <p>Date: <strong><?= date('F j, Y', $evTs) ?></strong> at <strong><?= date('g:i a', $evTs) ?></strong> (the countdown uses this). Change it from the <a href="web-events.php">Events list</a>.</p>
                                    </div>
                                </div>

                                <div class="bd-grid bd-grid-3">
                                    <div class="bd-field">
                                        <label for="evCost">Cost <span class="bd-opt">(as typed, e.g. $86.00 or Free)</span></label>
                                        <div class="bd-input-icon"><i class="fa-solid fa-tag"></i><input type="text" id="evCost" name="cost" maxlength="60" value="<?= h($det['cost']) ?>"></div>
                                    </div>
                                    <div class="bd-field">
                                        <label for="evTotal">Total slot</label>
                                        <input type="number" id="evTotal" name="total_slots" min="0" step="1" value="<?= (int)$det['total_slots'] ?>">
                                    </div>
                                    <div class="bd-field">
                                        <label for="evBooked">Booked slot</label>
                                        <input type="number" id="evBooked" name="booked_slots" min="0" step="1" value="<?= (int)$det['booked_slots'] ?>">
                                    </div>
                                    <div class="bd-field bd-span-3">
                                        <label for="evBook">Book Now link <span class="bd-opt">(optional)</span></label>
                                        <div class="bd-input-icon"><i class="fa-solid fa-link"></i><input type="text" id="evBook" name="book_url" maxlength="255" placeholder="https://… or register.php" value="<?= h($det['book_url']) ?>"></div>
                                        <small class="bd-help">Leave empty if the button should not open anything yet.</small>
                                    </div>
                                </div>

                                <div class="bd-form-actions"><button class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Information</button></div>
                            </section>
                        </form>

                        <!-- ================= 4. VENUE ================= -->
                        <form method="post" action="web-event-details.php" id="sec-venue" class="bd-section">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="save_venue">
                            <input type="hidden" name="event_id" value="<?= (int)$eid ?>">

                            <section class="bd-card bd-tabgroup">
                                <div class="bd-card-head">
                                    <span class="bd-icon bd-icon-amber">4</span>
                                    <div><h2>Venue &amp; Contact</h2><p>Where the event takes place and how to reach the organizers.</p></div>
                                </div>

                                <?= ev_tabs_html($EV_LANGS, false) ?>
                                <?php
                                $first = true;
                                foreach ($EV_LANGS as $c => $n):
                                ?>
                                    <div class="bdr-panel<?= $first ? ' active' : '' ?>" data-pane="<?= $c ?>">
                                        <div class="bd-grid">
                                            <div class="bd-field">
                                                <label>Venue <span class="bd-opt">(<?= h($n) ?>)</span></label>
                                                <div class="bd-input-icon"><i class="fa-solid fa-building"></i><input type="text" name="venue_<?= $c ?>" maxlength="255" value="<?= h($det["venue_$c"]) ?>"></div>
                                            </div>
                                            <div class="bd-field">
                                                <label>Location / address <span class="bd-opt">(<?= h($n) ?>)</span></label>
                                                <div class="bd-input-icon"><i class="fa-solid fa-location-dot"></i><input type="text" name="address_<?= $c ?>" maxlength="500" value="<?= h($det["address_$c"]) ?>"></div>
                                            </div>
                                        </div>
                                    </div>
                                <?php $first = false; endforeach; ?>

                                <div class="bd-group">
                                    <h3 class="bd-group-title">Contact &amp; links <span class="bd-muted">&middot; same for every language</span></h3>
                                    <div class="bd-grid">
                                        <div class="bd-field">
                                            <label>Phone number</label>
                                            <div class="bd-input-icon"><i class="fa-solid fa-phone"></i><input type="text" name="phone" maxlength="60" value="<?= h($det['phone']) ?>"></div>
                                        </div>
                                        <div class="bd-field">
                                            <label>Website</label>
                                            <div class="bd-input-icon"><i class="fa-solid fa-globe"></i><input type="text" name="website" maxlength="255" placeholder="www.example.com" value="<?= h($det['website']) ?>"></div>
                                        </div>
                                        <?php foreach ($brandIcons as $k => $info): ?>
                                            <div class="bd-field">
                                                <label><?= h($info[0]) ?></label>
                                                <div class="bd-input-icon bd-social-<?= $k ?>"><i class="<?= $info[1] ?>"></i><input type="text" name="<?= $k ?>" maxlength="255" placeholder="https://" value="<?= h($det[$k]) ?>"></div>
                                            </div>
                                        <?php endforeach; ?>
                                        <div class="bd-field bd-span-2">
                                            <label>Google Map embed link</label>
                                            <div class="bd-input-icon"><i class="fa-solid fa-map-location-dot"></i><input type="text" name="map_embed" maxlength="1000" placeholder="https://www.google.com/maps/embed?pb=…" value="<?= h($det['map_embed']) ?>"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="bd-form-actions"><button class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Venue &amp; Contact</button></div>
                            </section>
                        </form>

                        <!-- ================= 5. SPEAKERS ================= -->
                        <section class="bd-card bd-section" id="sec-speakers">
                            <div class="bd-card-head">
                                <span class="bd-icon bd-icon-pink">5</span>
                                <div><h2>Event Speakers</h2><p><?= count($speakers) ?> speaker<?= count($speakers) === 1 ? '' : 's' ?> on this event.</p></div>
                                <button type="button" class="bd-btn bd-btn-primary bd-btn-sm bd-head-btn" data-ev-open="evSpkModal"><i class="fa-solid fa-plus"></i> Add Speaker</button>
                            </div>

                            <div class="bd-table-wrap">
                                <table class="bd-table">
                                    <thead><tr><th style="width:48px">#</th><th style="width:80px">Photo</th><th>Speaker</th><th style="width:70px">Order</th><th>Status</th><th class="bd-th-actions">Actions</th></tr></thead>
                                    <tbody>
                                    <?php if (!$speakers): ?><tr><td colspan="6" class="bd-empty"><i class="fa-solid fa-user-group bd-empty-icon"></i>No speakers yet.</td></tr><?php endif; ?>
                                    <?php foreach ($speakers as $i => $s): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><img class="bd-avatar" src="../<?= h($s['image']) ?>" alt="" loading="lazy"></td>
                                            <td>
                                                <div class="bd-cell-title"><?= h($s['name_en']) ?></div>
                                                <div class="bd-cell-sub"><?= h($s['designation_en']) ?></div>
                                                <?= ev_lang_badges($s, 'name', $EV_LANGS) ?>
                                            </td>
                                            <td><?= (int)$s['sort_order'] ?></td>
                                            <td>
                                                <form method="post" action="web-event-details.php" class="bd-inline">
                                                    <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="speaker_toggle">
                                                    <input type="hidden" name="event_id" value="<?= (int)$eid ?>"><input type="hidden" name="sid" value="<?= (int)$s['id'] ?>">
                                                    <button class="bd-st <?= (int)$s['status'] ? 'on' : 'off' ?>" title="Click to change"><i class="fa-solid fa-power-off"></i> <?= (int)$s['status'] ? 'Active' : 'Hidden' ?></button>
                                                </form>
                                            </td>
                                            <td class="bd-td-actions">
                                                <button type="button" class="bd-icon-btn" title="Edit" data-ev-open="evSpkModal" data-ev-json="<?= h(json_encode($s, JSON_UNESCAPED_UNICODE)) ?>"><i class="fa-solid fa-pen"></i></button>
                                                <button type="button" class="bd-icon-btn danger" title="Delete" data-ev-del data-action="speaker_delete" data-field="sid" data-id="<?= (int)$s['id'] ?>" data-name="<?= h($s['name_en']) ?>"><i class="fa-solid fa-trash"></i></button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <!-- ================= 6. PAGE LABELS ================= -->
                        <form method="post" action="web-event-details.php" id="sec-labels" class="bd-section">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="labels_save">
                            <input type="hidden" name="event_id" value="<?= (int)$eid ?>">

                            <section class="bd-card bd-tabgroup">
                                <div class="bd-card-head">
                                    <span class="bd-icon bd-icon-blue">6</span>
                                    <div><h2>Page Labels <span class="bd-tag bd-tag-amber">All events</span></h2><p>Fixed words used on every event details page.</p></div>
                                </div>

                                <?= ev_tabs_html($EV_LANGS) ?>
                                <?php
                                $first = true;
                                foreach ($EV_LANGS as $c => $n):
                                ?>
                                    <div class="bdr-panel<?= $first ? ' active' : '' ?>" data-pane="<?= $c ?>">
                                        <?php foreach ($labelDefaults as $key => $def):
                                            $val = $labelRows[$key]["label_$c"] ?? $def[array_search($c, array_keys($EV_LANGS))]; ?>
                                            <div class="bd-label-row">
                                                <div><b><?= h(ucwords(str_replace('_', ' ', $key))) ?></b><small><?= h($labelRows[$key]['label_en'] ?? $def[0]) ?></small></div>
                                                <input type="text" name="lbl[<?= h($key) ?>][<?= $c ?>]" maxlength="255" value="<?= h($val) ?>" aria-label="<?= h(ucwords(str_replace('_', ' ', $key))) ?> (<?= h($n) ?>)">
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php $first = false; endforeach; ?>

                                <div class="bd-form-actions"><button class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Page Labels</button></div>
                            </section>
                        </form>

                        <!-- ================= 7. BANNER ================= -->
                        <form method="post" action="web-event-details.php" enctype="multipart/form-data" id="sec-banner" class="bd-section">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="banner_save">
                            <input type="hidden" name="event_id" value="<?= (int)$eid ?>">

                            <section class="bd-card">
                                <div class="bd-card-head">
                                    <span class="bd-icon bd-icon-violet">7</span>
                                    <div><h2>Breadcrumb Banner <span class="bd-tag bd-tag-amber">All events</span></h2><p>Background of the top banner on every event details page. Its texts come from the labels and the event itself.</p></div>
                                </div>

                                <div class="bd-banner-box">
                                    <div class="bd-side">
                                        <h4>Banner image</h4>
                                        <div class="bd-pv bd-pv-wide"><?php if ($detailsBanner !== ''): ?><img src="../<?= h($detailsBanner) ?>" alt=""><?php else: ?><i class="fa-regular fa-image"></i><?php endif; ?></div>
                                        <label class="bd-btn bd-btn-ghost bd-btn-block bd-btn-flush" for="bnImage"><i class="fa-solid fa-cloud-arrow-up"></i> Choose a new banner</label>
                                        <input type="file" name="banner" id="bnImage" accept="image/jpeg,image/png,image/webp" data-preview hidden>
                                        <p class="bd-hint">Wide image ~1920 &times; 500 &middot; JPG, PNG, WEBP &middot; max 5 MB<br>Empty = keep current / default banner.</p>
                                        <?php if ($detailsBanner !== ''): ?>
                                            <label class="bd-check"><input type="checkbox" name="banner_remove" value="1"> Remove banner (use default)</label>
                                        <?php else: ?>
                                            <p class="bd-hint">Now using the default banner (breadcrumb.jpg).</p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="bd-form-actions"><button class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Banner</button></div>
                            </section>
                        </form>

                        <?php endif; ?>
                    </div>

                    <?php if ($eid): ?>
                    <!-- ================= Highlight modal ================= -->
                    <div class="bd-modal" id="evFeatModal" aria-hidden="true" data-add="Add Highlight" data-edit="Edit Highlight">
                        <div class="bd-dialog md" role="dialog" aria-modal="true">
                            <form method="post" action="web-event-details.php" novalidate data-req="heading_en">
                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="feature_save">
                                <input type="hidden" name="event_id" value="<?= (int)$eid ?>"><input type="hidden" name="fid" value="0" data-ev-idfield>

                                <div class="bd-mh">
                                    <h3><span class="bd-icon bd-icon-violet"><i class="fa-solid fa-list-check"></i></span> <span data-ev-title>Add Highlight</span></h3>
                                    <button type="button" class="bd-x" data-ev-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
                                </div>

                                <div class="bd-mb bd-tabgroup">
                                    <?= ev_tabs_html($EV_LANGS) ?>
                                    <?php
                                    $first = true;
                                    foreach ($EV_LANGS as $c => $n):
                                    ?>
                                        <div class="bdr-panel<?= $first ? ' active' : '' ?>" data-pane="<?= $c ?>">
                                            <div class="bd-field">
                                                <label>Heading <?= $c === 'en' ? '<span class="bd-req">*</span>' : '' ?> <span class="bd-opt">(<?= h($n) ?>)</span></label>
                                                <input type="text" name="heading_<?= $c ?>" maxlength="255">
                                            </div>
                                            <div class="bd-field">
                                                <label>Description <span class="bd-opt">(<?= h($n) ?>)</span></label>
                                                <textarea name="description_<?= $c ?>" rows="4"></textarea>
                                            </div>
                                        </div>
                                    <?php $first = false; endforeach; ?>

                                    <div class="bd-modal-row bd-modal-row-2">
                                        <div class="bd-field">
                                            <label>Order <span class="bd-opt">(blank = last)</span></label>
                                            <input type="number" name="sort_order" min="0" step="1" placeholder="Auto">
                                        </div>
                                        <div class="bd-field">
                                            <label>Show on website</label>
                                            <div class="bd-radio-seg">
                                                <label><input type="radio" name="status" value="1" checked><span><i class="fa-solid fa-eye"></i> Show</span></label>
                                                <label><input type="radio" name="status" value="0"><span><i class="fa-solid fa-eye-slash"></i> Hide</span></label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="bd-mf">
                                    <button type="button" class="bd-btn bd-btn-ghost" data-ev-close>Cancel</button>
                                    <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- ================= Speaker modal ================= -->
                    <div class="bd-modal" id="evSpkModal" aria-hidden="true" data-add="Add Speaker" data-edit="Edit Speaker">
                        <div class="bd-dialog" role="dialog" aria-modal="true">
                            <form method="post" action="web-event-details.php" enctype="multipart/form-data" novalidate data-req="name_en" data-need-image>
                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="speaker_save">
                                <input type="hidden" name="event_id" value="<?= (int)$eid ?>"><input type="hidden" name="sid" value="0" data-ev-idfield>

                                <div class="bd-mh">
                                    <h3><span class="bd-icon bd-icon-pink"><i class="fa-solid fa-user-group"></i></span> <span data-ev-title>Add Speaker</span></h3>
                                    <button type="button" class="bd-x" data-ev-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
                                </div>

                                <div class="bd-mb">
                                    <div class="bd-modal-grid bd-tabgroup">
                                        <div>
                                            <?= ev_tabs_html($EV_LANGS) ?>
                                            <?php
                                            $first = true;
                                            foreach ($EV_LANGS as $c => $n):
                                            ?>
                                                <div class="bdr-panel<?= $first ? ' active' : '' ?>" data-pane="<?= $c ?>">
                                                    <div class="bd-field">
                                                        <label>Name <?= $c === 'en' ? '<span class="bd-req">*</span>' : '' ?> <span class="bd-opt">(<?= h($n) ?>)</span></label>
                                                        <input type="text" name="name_<?= $c ?>" maxlength="255">
                                                    </div>
                                                    <div class="bd-field">
                                                        <label>Designation <span class="bd-opt">(<?= h($n) ?>)</span></label>
                                                        <input type="text" name="designation_<?= $c ?>" maxlength="255">
                                                    </div>
                                                </div>
                                            <?php $first = false; endforeach; ?>
                                        </div>

                                        <div class="bd-side">
                                            <h4>Photo</h4>
                                            <div class="bd-pv bd-pv-square"><i class="fa-regular fa-image"></i></div>
                                            <label class="bd-btn bd-btn-ghost bd-btn-block bd-btn-flush" for="spkImage"><i class="fa-solid fa-cloud-arrow-up"></i> Choose a photo</label>
                                            <input type="file" name="image" id="spkImage" accept="image/jpeg,image/png,image/webp" data-preview hidden>
                                            <p class="bd-hint">Square, 600 &times; 600 &middot; JPG, PNG, WEBP &middot; max 5 MB<br>Leave empty to keep the existing photo.</p>
                                        </div>
                                    </div>

                                    <div class="bd-group bd-group-flush">
                                        <h3 class="bd-group-title">Social links</h3>
                                        <div class="bd-grid bd-grid-3">
                                            <div class="bd-field"><label>Skype link</label><div class="bd-input-icon"><i class="fa-brands fa-skype"></i><input type="text" name="skype" maxlength="255" placeholder="https://"></div></div>
                                            <div class="bd-field"><label>LinkedIn link</label><div class="bd-input-icon bd-social-linkedin"><i class="fa-brands fa-linkedin"></i><input type="text" name="linkedin" maxlength="255" placeholder="https://"></div></div>
                                            <div class="bd-field"><label>Facebook link</label><div class="bd-input-icon bd-social-facebook"><i class="fa-brands fa-facebook"></i><input type="text" name="facebook" maxlength="255" placeholder="https://"></div></div>
                                        </div>
                                    </div>

                                    <div class="bd-modal-row bd-modal-row-2">
                                        <div class="bd-field">
                                            <label>Order <span class="bd-opt">(blank = last)</span></label>
                                            <input type="number" name="sort_order" min="0" step="1" placeholder="Auto">
                                        </div>
                                        <div class="bd-field">
                                            <label>Show on website</label>
                                            <div class="bd-radio-seg">
                                                <label><input type="radio" name="status" value="1" checked><span><i class="fa-solid fa-eye"></i> Show</span></label>
                                                <label><input type="radio" name="status" value="0"><span><i class="fa-solid fa-eye-slash"></i> Hide</span></label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="bd-mf">
                                    <button type="button" class="bd-btn bd-btn-ghost" data-ev-close>Cancel</button>
                                    <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- ================= Delete modal ================= -->
                    <div class="bd-modal" id="evDelModal" aria-hidden="true">
                        <div class="bd-dialog sm" role="dialog" aria-modal="true">
                            <form method="post" action="web-event-details.php">
                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="event_id" value="<?= (int)$eid ?>">
                                <input type="hidden" name="action" value=""><input type="hidden" name="" value="" id="evDelId">
                                <div class="bd-mh"><h3><span class="bd-icon bd-icon-red"><i class="fa-solid fa-trash"></i></span> Delete?</h3></div>
                                <div class="bd-mb"><p class="bd-modal-text">You are about to delete <strong id="evDelName"></strong>. This cannot be undone.</p></div>
                                <div class="bd-mf">
                                    <button type="button" class="bd-btn bd-btn-ghost" data-ev-close>Cancel</button>
                                    <button type="submit" class="bd-btn bd-btn-danger"><i class="fa-solid fa-trash"></i> Delete</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>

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
        document.addEventListener('DOMContentLoaded', function () {
            const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

            toggleLinks.forEach(function (link) {
                link.addEventListener('click', function (e) {
                    e.preventDefault();

                    const targetSelector = this.getAttribute('href');
                    const targetMenu = document.querySelector(targetSelector);

                    if (!targetMenu) return;

                    const isOpen = targetMenu.classList.contains('show');

                    document
                        .querySelectorAll('#sidebar .submenu.show')
                        .forEach(function (menu) {
                            if (menu !== targetMenu) {
                                menu.classList.remove('show');
                            }
                        });

                    document
                        .querySelectorAll('#sidebar .menu-toggle')
                        .forEach(function (item) {
                            if (item !== link) {
                                item.setAttribute('aria-expanded', 'false');
                            }
                        });

                    if (isOpen) {
                        targetMenu.classList.remove('show');
                        this.setAttribute('aria-expanded', 'false');
                    } else {
                        targetMenu.classList.add('show');
                        this.setAttribute('aria-expanded', 'true');
                    }
                });
            });
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // ---- Language tabs (each .bd-tabgroup is independent) ----
            function activate(scope, lc) {
                scope.querySelectorAll('.bd-tab[data-lc]').forEach(function (x) {
                    var on = x.dataset.lc === lc;
                    x.classList.toggle('active', on);
                    x.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                scope.querySelectorAll('.bdr-panel').forEach(function (x) {
                    x.classList.toggle('active', x.dataset.pane === lc);
                });
            }
            function dots(scope) {
                scope.querySelectorAll('.bd-tab[data-lc]').forEach(function (t) {
                    var p = scope.querySelector(
                        '.bdr-panel[data-pane="' + t.dataset.lc + '"]',
                    );
                    var f = p && p.querySelector('input[type=text],textarea');
                    t.classList.toggle('filled', !!(f && f.value.trim()));
                });
            }
            document.querySelectorAll('.bd-tabgroup').forEach(function (g) {
                dots(g);
                g.addEventListener('input', function () {
                    dots(g);
                });
            });
            document.querySelectorAll('.bd-tab[data-lc]').forEach(function (b) {
                b.addEventListener('click', function () {
                    activate(b.closest('.bd-tabgroup') || document, b.dataset.lc);
                });
            });

            // ---- Toasts ----
            document.querySelectorAll('.bd-toast').forEach(function (t) {
                function close() {
                    t.classList.add('leaving');
                    setTimeout(function () {
                        t.remove();
                    }, 300);
                }
                t.querySelector('.bd-toast-close').addEventListener('click', close);
                if (t.classList.contains('bd-toast-success')) setTimeout(close, 4500);
            });

            // ---- Modals ----
            function openM(m) {
                m.classList.add('open');
                m.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            }
            function closeAll() {
                document.querySelectorAll('.bd-modal.open').forEach(function (m) {
                    m.classList.remove('open');
                    m.setAttribute('aria-hidden', 'true');
                });
                document.body.style.overflow = '';
            }
            function setPrev(box, src) {
                if (!box) return;
                box.innerHTML = '';
                if (src) {
                    var im = document.createElement('img');
                    im.src = src;
                    im.alt = '';
                    box.appendChild(im);
                } else {
                    box.innerHTML = '<i class="fa-regular fa-image"></i>';
                }
            }
            function setRadio(form, name, value) {
                form.querySelectorAll('input[type=radio][name="' + name + '"]').forEach(
                    function (r) {
                        r.checked = r.value === String(value);
                    },
                );
            }
            document.querySelectorAll('[data-ev-close]').forEach(function (b) {
                b.addEventListener('click', closeAll);
            });
            document.querySelectorAll('.bd-modal').forEach(function (m) {
                m.addEventListener('mousedown', function (e) {
                    if (e.target === m) closeAll();
                });
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') closeAll();
            });

            // ---- Open / fill the highlight and speaker modals ----
            document.querySelectorAll('[data-ev-open]').forEach(function (b) {
                b.addEventListener('click', function () {
                    var m = document.getElementById(b.dataset.evOpen),
                        f = m.querySelector('form');
                    var d = b.dataset.evJson ? JSON.parse(b.dataset.evJson) : null;
                    f.reset();
                    f.querySelector('[data-ev-idfield]').value = d ? d.id : 0;
                    if (d) {
                        f.querySelectorAll(
                            'input[name],textarea[name],select[name]',
                        ).forEach(function (el) {
                            if (el.type === 'file' || el.type === 'hidden') return;
                            if (el.type === 'radio') {
                                el.checked = String(d[el.name]) === el.value;
                                return;
                            }
                            if (d[el.name] !== undefined && d[el.name] !== null)
                                el.value = d[el.name];
                        });
                    }
                    m.querySelector('[data-ev-title]').textContent = d
                        ? m.dataset.edit
                        : m.dataset.add;
                    setPrev(
                        m.querySelector('.bd-pv'),
                        d && d.image ? '../' + d.image : '',
                    );
                    var g = m.querySelector('.bd-tabgroup');
                    if (g) {
                        activate(g, 'en');
                        dots(g);
                    }
                    openM(m);
                });
            });

            // ---- Delete modal (highlight / speaker) ----
            var del = document.getElementById('evDelModal');
            document.querySelectorAll('[data-ev-del]').forEach(function (b) {
                b.addEventListener('click', function () {
                    var f = del.querySelector('form');
                    f.querySelector('input[name=action]').value = b.dataset.action;
                    var idf = document.getElementById('evDelId');
                    idf.name = b.dataset.field;
                    idf.value = b.dataset.id;
                    document.getElementById('evDelName').textContent = b.dataset.name;
                    openM(del);
                });
            });

            // ---- Image preview + size check ----
            document
                .querySelectorAll('input[type=file][data-preview]')
                .forEach(function (inp) {
                    inp.addEventListener('change', function () {
                        var f = inp.files[0];
                        if (!f) return;
                        if (f.size > 5 * 1024 * 1024) {
                            alert('Image must be 5 MB or smaller.');
                            inp.value = '';
                            return;
                        }
                        setPrev(
                            inp.closest('.bd-side').querySelector('.bd-pv'),
                            URL.createObjectURL(f),
                        );
                    });
                });

            // ---- Modal forms: required English field (+ photo for a new speaker) ----
            document.querySelectorAll('form[data-req]').forEach(function (f) {
                f.addEventListener('submit', function (e) {
                    var bad = (f.dataset.req || '').split(',').filter(function (n) {
                        return n && !f.elements[n].value.trim();
                    })[0];
                    if (bad) {
                        e.preventDefault();
                        var g = f.querySelector('.bd-tabgroup');
                        if (g) activate(g, 'en');
                        f.elements[bad].focus();
                        alert(
                            'English ' +
                                (bad.indexOf('name') === 0 ? 'name' : 'heading') +
                                ' is required.',
                        );
                        return;
                    }
                    if (
                        f.hasAttribute('data-need-image') &&
                        f.querySelector('[data-ev-idfield]').value === '0' &&
                        !f.querySelector('input[type=file]').files.length
                    ) {
                        e.preventDefault();
                        alert('Please choose a photo for the new speaker.');
                    }
                });
            });

            // ---- Event picker ----
            var pick = document.getElementById('evPick');
            if (pick)
                pick.addEventListener('change', function () {
                    location.href = 'web-event-details.php?id=' + pick.value;
                });

            // ---- Section nav highlights the section in view ----
            var links = [].slice.call(document.querySelectorAll('.bd-secnav a'));
            if (links.length && 'IntersectionObserver' in window) {
                var map = {};
                links.forEach(function (a) {
                    map[a.getAttribute('href').slice(1)] = a;
                });
                var io = new IntersectionObserver(
                    function (entries) {
                        entries.forEach(function (en) {
                            if (en.isIntersecting) {
                                links.forEach(function (a) {
                                    a.classList.remove('active');
                                });
                                if (map[en.target.id])
                                    map[en.target.id].classList.add('active');
                            }
                        });
                    },
                    { rootMargin: '-35% 0px -55% 0px' },
                );
                Object.keys(map).forEach(function (id) {
                    var el = document.getElementById(id);
                    if (el) io.observe(el);
                });
            }
        });
    </script>
</body>

</html>