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

function clean($conn, $key) {
    return mysqli_real_escape_string($conn, trim($_POST[$key] ?? ""));
}

$hero_message = "";
$app_message = "";

/* HOME PAGE TEXTS (index.php): */
$HPL_LANGS = ['en' => 'English', 'bn' => 'Bengali', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];
$HPL_GROUPS = ['apply' => 'Application form', 'sections' => 'Section headings & tabs'];

function hpl_e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function hpl_rows($conn, $sql, $types = '', array $params = [])
{
    $rows = [];
    try {
        $st = mysqli_prepare($conn, $sql);
        if (!$st) {
            return [];
        }
        if ($types !== '') {
            mysqli_stmt_bind_param($st, $types, ...$params);
        }
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $rows[] = $r;
        }
        mysqli_stmt_close($st);
    } catch (Throwable $e) {
        return [];
    }
    return $rows;
}

function hpl_exec($conn, $sql, $types, array $params)
{
    try {
        $st = mysqli_prepare($conn, $sql);
        if (!$st) {
            return false;
        }
        mysqli_stmt_bind_param($st, $types, ...$params);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

if (empty($_SESSION['hpl_csrf'])) {
    $_SESSION['hpl_csrf'] = bin2hex(random_bytes(16));
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["hpl_save"])) {
    $hplResult = 'saved';
    if (!hash_equals($_SESSION['hpl_csrf'], (string)($_POST['hpl_csrf'] ?? ''))) {
        $hplResult = 'expired';
    } else {
        /* picture above the form */
        $hplOld = (string)(hpl_rows($conn, "SELECT image FROM home_apply_settings WHERE id = 1")[0]['image'] ?? '');
        $hplImage = $hplOld;
        if (($_POST['hpl_image_default'] ?? '') === '1') {
            $hplImage = 'assets/images/feature/admission-form.jpg';
        } elseif (!empty($_FILES['hpl_image']) && ($_FILES['hpl_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['hpl_image'];
            $info = $f['error'] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
            $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
            $dir = dirname(__DIR__) . '/uploads/home/';
            if (!$info || !isset($types[$info[2]]) || $f['size'] > 5 * 1024 * 1024) {
                $hplResult = 'badimage';
            } elseif (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                $hplResult = 'badimage';
            } else {
                $name = 'apply_form_' . bin2hex(random_bytes(6)) . '.' . $types[$info[2]];
                if (move_uploaded_file($f['tmp_name'], $dir . $name)) {
                    $hplImage = 'uploads/home/' . $name;
                } else {
                    $hplResult = 'badimage';
                }
            }
        }
        if ($hplResult === 'saved') {
            if (!hpl_exec($conn, "INSERT INTO home_apply_settings (id, image)
                VALUES (1, ?)
                ON DUPLICATE KEY UPDATE image = VALUES(image)", 's', [$hplImage])) {
                $hplResult = 'dberror';
            } elseif ($hplImage !== $hplOld && strpos($hplOld, 'uploads/home/') === 0 && strpos($hplOld, '..') === false) {
                @unlink(dirname(__DIR__) . '/' . $hplOld);
            }
        }
        /* texts */
        if ($hplResult === 'saved') {
            $known = array_column(hpl_rows($conn, "SELECT label_key FROM home_page_labels"), 'label_key');
            foreach ((array)($_POST['hpl'] ?? []) as $key => $vals) {
                if (!in_array($key, $known, true) || !is_array($vals)) {
                    continue;
                }
                $v = [];
                foreach (array_keys($HPL_LANGS) as $l) {
                    $t = trim((string)($vals[$l] ?? ''));
                    $v[$l] = function_exists('mb_substr') ? mb_substr($t, 0, 2000, 'UTF-8') : substr($t, 0, 2000);
                }
                if ($v['en'] === '') {
                    continue;
                }
                if (!hpl_exec($conn, "UPDATE home_page_labels
                    SET text_en = ?, text_bn = ?, text_fr = ?, text_es = ?, text_ru = ?
                    WHERE label_key = ?",
                    'ssssss', [$v['en'], $v['bn'], $v['fr'], $v['es'], $v['ru'], $key])) $hplResult = 'dberror';
            }
        }
    }
    header('Location: web-home.php?hpl=' . $hplResult . '#home-texts');
    exit();
}
/* BACKGROUND DECOR IMAGES (Campus History line + Apply Now shapes) */
$DECOR_SLOTS = [
    'campus_line'       => ['Campus History: background line',   'uploads/decor/bg-line.svg',          'campus',      'SVG, PNG, WEBP'],
    'apply_1'           => ['Apply Now: left top shape',         'uploads/decor/01.png',               'apply',       'PNG, WEBP, SVG'],
    'apply_2'           => ['Apply Now: left bottom circles',    'uploads/decor/02.png',               'apply',       'PNG, WEBP, SVG'],
    'apply_3'           => ['Apply Now: right top shape',        'uploads/decor/03.png',               'apply',       'PNG, WEBP, SVG'],
    'apply_4'           => ['Apply Now: right bottom shape',     'uploads/decor/04.png',               'apply',       'PNG, WEBP, SVG'],
    'testi_quote'       => ['Testimonial: quote icon',           'assets/images/testimonial/quote.svg',  'testimonial', 'SVG, PNG, WEBP'],
    'testi_play'        => ['Testimonial: video play button',    'assets/images/icon/video-btn.svg',     'testimonial', 'SVG, PNG, WEBP'],
    'campus_play_round' => ['Campus Life: play button circle',   'assets/images/icon/play-round.svg',    'campus',      'SVG, PNG, WEBP'],
    'campus_play_icon'  => ['Campus Life: play button arrow',    'assets/images/icon/play-icon.svg',     'campus',      'SVG, PNG, WEBP'],
];

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["decor_save"])) {
    $decorResult = 'saved';
    if (!hash_equals($_SESSION['hpl_csrf'], (string)($_POST['hpl_csrf'] ?? ''))) {
        $decorResult = 'expired';
    } else {
        $decorDir = dirname(__DIR__) . '/uploads/decor/';
        if (!is_dir($decorDir)) {
            @mkdir($decorDir, 0755, true);
        }
        $decorExt = ['png' => 'png', 'jpg' => 'jpg', 'jpeg' => 'jpg', 'webp' => 'webp', 'gif' => 'gif', 'svg' => 'svg'];
        foreach ($DECOR_SLOTS as $dKey => $dInfo) {
            $dOld = (string)(hpl_rows($conn, "SELECT image
                FROM home_decor_images
                WHERE slot_key = ?", 's', [$dKey])[0]['image'] ?? '');
            $dNew = $dOld !== '' ? $dOld : $dInfo[1];
            $dStatus = isset($_POST['decor_on'][$dKey]) ? 'Active' : 'Inactive';

            if (!empty($_POST['decor_default'][$dKey])) {
                $dNew = $dInfo[1];
            } elseif (!empty($_FILES['decor_file']['name'][$dKey])) {
                $dErr  = $_FILES['decor_file']['error'][$dKey] ?? UPLOAD_ERR_NO_FILE;
                $dTmp  = $_FILES['decor_file']['tmp_name'][$dKey] ?? '';
                $dSize = (int)($_FILES['decor_file']['size'][$dKey] ?? 0);
                $dExt  = strtolower(pathinfo((string)$_FILES['decor_file']['name'][$dKey], PATHINFO_EXTENSION));
                $dOk = $dErr === UPLOAD_ERR_OK && isset($decorExt[$dExt]) && $dSize > 0 && $dSize <= 2 * 1024 * 1024 && is_dir($decorDir);
                if ($dOk && $dExt === 'svg') {
                    $svg = (string)file_get_contents($dTmp);
                    $dOk = stripos($svg, '<svg') !== false
                        && !preg_match('/<script|javascript:|\son[a-z]+\s*=|<foreignObject/i', $svg);
                } elseif ($dOk) {
                    $info = @getimagesize($dTmp);
                    $dOk = $info && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true);
                }
                if ($dOk) {
                    $dName = 'decor_' . $dKey . '_' . bin2hex(random_bytes(6)) . '.' . $decorExt[$dExt];
                    if (move_uploaded_file($dTmp, $decorDir . $dName)) {
                        $dNew = 'uploads/decor/' . $dName;
                    } else {
                        $decorResult = 'badimage';
                    }
                } else {
                    $decorResult = 'badimage';
                }
            }

            if (!hpl_exec($conn,
                "INSERT INTO home_decor_images (slot_key, section_key, label, image, status, sort_order) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE image = VALUES(image), status = VALUES(status)",
                'sssssi', [$dKey, $dInfo[2], $dInfo[0], $dNew, $dStatus, array_search($dKey, array_keys($DECOR_SLOTS)) + 1])) {
                $decorResult = 'dberror';
            } elseif ($dNew !== $dOld && strpos($dOld, 'uploads/decor/decor_') === 0 && strpos($dOld, '..') === false) {
                @unlink(dirname(__DIR__) . '/' . $dOld);   // remove the replaced custom upload (never the default files)
            }
        }
    }
    header('Location: web-home.php?decor=' . $decorResult . '#wh-decor');
    exit();
}
$decorRows = [];
foreach (hpl_rows($conn, "SELECT * FROM home_decor_images") as $dr) {
    $decorRows[$dr['slot_key']] = $dr;
}
$decorReady = (bool)$decorRows;
$decorFlash = [
    'saved'    => ['ok', 'Background decor images saved.'],
    'expired'  => ['err', 'Your session expired. Please try again.'],
    'badimage' => ['err', 'Some image was not saved. Use PNG, JPG, WEBP, GIF or a clean SVG of 2 MB or smaller.'],
    'dberror'  => ['err', 'Could not save. Did you run nexora_decor_images.sql?'],
][$_GET['decor'] ?? ''] ?? null;

$hplImageNow = (string)(hpl_rows($conn, "SELECT image FROM home_apply_settings WHERE id = 1")[0]['image'] ?? '');
if ($hplImageNow === '') {
    $hplImageNow = 'assets/images/feature/admission-form.jpg';
}
$hplLabels = hpl_rows($conn, "SELECT * FROM home_page_labels ORDER BY sort_order, label_key");
$hplReady = (bool)$hplLabels;
$hplFlash = [
    'saved' => ['ok', 'Home page texts saved.'],
    'expired' => ['err', 'Your session expired. Please try again.'],
    'badimage' => ['err', 'Use a JPG, PNG or WEBP picture of 5 MB or smaller.'],
    'dberror' => ['err', 'Could not save. Did you run nexora_home_texts.sql?'],
][$_GET['hpl'] ?? ''] ?? null;

// ===== HERO IMAGE FOLDER =====
$hero_upload_dir = dirname(__DIR__) . "/uploads/hero/";
$hero_db_prefix  = "uploads/hero/";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_slide"])) {
    $slide_id     = intval($_POST["slide_id"] ?? 0);
    $connect_key  = clean($conn, "connect_key");
    $subtitle     = clean($conn, "subtitle");
    $title        = clean($conn, "title");
    $description  = clean($conn, "description");
    $button_text  = clean($conn, "button_text");
    $button_link  = clean($conn, "button_link");
    $effect       = clean($conn, "effect");
    $speed        = intval($_POST["speed"] ?? 1000);
    $delay_ms     = intval($_POST["delay_ms"] ?? 7000);
    $loop_enabled = clean($conn, "loop_enabled") === "1" ? 1 : 0;
    $nav_enabled  = clean($conn, "nav_enabled") === "1" ? 1 : 0;
    $sort_order   = intval($_POST["sort_order"] ?? 1);
    $status       = clean($conn, "status");

    $bg_image = clean($conn, "old_bg_image");

    $hero_error = "";
    $hero_saved_to = "";

    if (!empty($_FILES["bg_image"]["name"])) {
        $hero_up  = $_FILES["bg_image"];
        $hero_ext = strtolower(pathinfo($hero_up["name"], PATHINFO_EXTENSION));

        if ($hero_up["error"] !== UPLOAD_ERR_OK) {
            $hero_error = ($hero_up["error"] === UPLOAD_ERR_INI_SIZE || $hero_up["error"] === UPLOAD_ERR_FORM_SIZE)
                ? "The image is too big. The server allows up to " . ini_get("upload_max_filesize") . "."
                : "The image could not be uploaded (error code " . (int)$hero_up["error"] . ").";
        } elseif (!in_array($hero_ext, ["jpg", "jpeg", "png", "webp", "gif"], true)) {
            $hero_error = "Please use a JPG, PNG, WEBP or GIF image.";
        } else {
            $target_dir = $hero_upload_dir;

            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }

            $filename = time() . "_" . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($hero_up["name"]));

            if (move_uploaded_file($hero_up["tmp_name"], $target_dir . $filename)) {
                $bg_image       = $hero_db_prefix . $filename; // path stored in the database
                $hero_saved_to  = str_replace("\\", "/", $target_dir . $filename);
            } else {
                $hero_error = "Could not save the image. Check that the folder uploads/hero is writable.";
            }
        }
    }

    if ($subtitle !== "" && $title !== "" && $description !== "" && $button_text !== "" && $button_link !== "" && $bg_image !== "") {
        if ($slide_id > 0) {
            $update = "UPDATE hero_slides SET
                connect_key='$connect_key',
                subtitle='$subtitle',
                title='$title',
                description='$description',
                button_text='$button_text',
                button_link='$button_link',
                bg_image='$bg_image',
                effect='$effect',
                speed='$speed',
                delay_ms='$delay_ms',
                loop_enabled='$loop_enabled',
                nav_enabled='$nav_enabled',
                sort_order='$sort_order',
                status='$status',
                updated_at=NOW()
                WHERE id='$slide_id'";
            mysqli_query($conn, $update);
            $hero_message = "Slide updated successfully.";
        } else {
            $insert = "INSERT INTO hero_slides
                (connect_key, subtitle, title, description, button_text, button_link, bg_image, effect, speed, delay_ms, loop_enabled, nav_enabled, sort_order, status, updated_at)
                VALUES
                ('$connect_key', '$subtitle', '$title', '$description', '$button_text', '$button_link', '$bg_image', '$effect', '$speed', '$delay_ms', '$loop_enabled', '$nav_enabled', '$sort_order', '$status', NOW())";
            mysqli_query($conn, $insert);
            $hero_message = "Slide saved successfully.";
        }
    } else {
        $hero_message = "Please fill all required slide fields.";
    }
    if ($hero_saved_to !== "" && $hero_message !== "Please fill all required slide fields.") {
        $hero_message .= " Image saved in: " . $hero_saved_to;
    }
}

if (isset($_GET["delete_slide"])) {
    $delete_slide_id = intval($_GET["delete_slide"]);
    mysqli_query($conn, "DELETE FROM hero_slides WHERE id='$delete_slide_id'");
    header("Location: web-home.php?hero_msg=deleted");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_application_status"])) {
    $application_id = intval($_POST["application_id"] ?? 0);
    $status         = clean($conn, "application_status");

    if ($application_id > 0 && $status !== "") {
        mysqli_query($conn, "UPDATE student_applications
            SET status='$status', updated_at=NOW()
            WHERE id='$application_id'");
        $app_message = "Application status updated successfully.";
    }
}

if (isset($_GET["delete_application"])) {
    $delete_application_id = intval($_GET["delete_application"]);
    mysqli_query($conn, "DELETE FROM student_applications WHERE id='$delete_application_id'");
    header("Location: web-home.php?app_msg=deleted");
    exit();
}

$slides = [];

$hero_legacy_dir = __DIR__ . "/uploads/hero/";
if (is_dir($hero_legacy_dir)) {
    $hero_root_dir = $hero_upload_dir;
    if (!is_dir($hero_root_dir)) {
        @mkdir($hero_root_dir, 0777, true);
    }
    foreach ((glob($hero_legacy_dir . "*") ?: []) as $hero_old_file) {
        $hero_new_file = $hero_root_dir . basename($hero_old_file);
        if (is_file($hero_old_file) && !file_exists($hero_new_file)) {
            @copy($hero_old_file, $hero_new_file);
        }
    }
}

$slide_query = mysqli_query($conn, "SELECT * FROM hero_slides ORDER BY sort_order ASC, id DESC");
if ($slide_query) {
    while ($row = mysqli_fetch_assoc($slide_query)) {
        $slides[] = $row;
    }
}

$applications = [];
$app_query = mysqli_query($conn, "SELECT * FROM student_applications ORDER BY id DESC");
if ($app_query) {
    while ($row = mysqli_fetch_assoc($app_query)) {
        $applications[] = $row;
    }
}

/* CAMPUS LIFE ADMIN */
$campus_message = '';

/* Load current record first */
$campus_admin = [];
$campus_result = mysqli_query($conn, "SELECT *
    FROM campus_life_sections
    WHERE section_key='index#campus-life' LIMIT 1");
if ($campus_result && mysqli_num_rows($campus_result)) {
    $campus_admin = mysqli_fetch_assoc($campus_result);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_campus_section'])) {
    $fields = [
        'title_en','title_bn','title_fr','title_es','title_ru',
        'description_en','description_bn','description_fr','description_es','description_ru',
        'video_url',
        'button_text_en','button_text_bn','button_text_fr','button_text_es','button_text_ru',
        'button_link'
    ];
    $data = [];
    foreach ($fields as $field) {
        $data[$field] = trim($_POST[$field] ?? '');
    }

    $status = isset($_POST['campus_status']) ? 'Active' : 'Inactive';
    $image_path = $campus_admin['image_path'] ?? 'assets/images/feature/campus-2.jpg';

    /* Optional new image upload */
    if (isset($_FILES['campus_image']) && $_FILES['campus_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['campus_image']['error'] !== UPLOAD_ERR_OK) {
            $campus_message = 'Image upload failed. Please choose the image again.';
        } elseif ($_FILES['campus_image']['size'] > 5 * 1024 * 1024) {
            $campus_message = 'Image size must be 5 MB or less.';
        } else {
            $tmp = $_FILES['campus_image']['tmp_name'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $tmp);
            finfo_close($finfo);
            $allowed = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp', 'image/gif'=>'gif'];

            if (!isset($allowed[$mime])) {
                $campus_message = 'Only JPG, PNG, WEBP and GIF images are allowed.';
            } else {
                $upload_dir = __DIR__ . '/../uploads/campus/';
                if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true)) {
                    $campus_message = 'Could not create the campus image upload folder.';
                } else {
                    $filename = 'campus_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                    if (move_uploaded_file($tmp, $upload_dir . $filename)) {
                        $image_path = 'uploads/campus/' . $filename;
                    } else {
                        $campus_message = 'Could not save the uploaded image.';
                    }
                }
            }
        }
    }

    $required = ['title_en','title_bn','title_fr','title_es','title_ru',
        'description_en','description_bn','description_fr','description_es','description_ru',
        'video_url','button_link'];
    $valid = true;
    foreach ($required as $field) {
        if ($data[$field] === '') {
            $valid = false;
            break;
        }
    }

    if ($campus_message === '' && !$valid) {
    $campus_message = 'Please complete all required language fields and media settings.';
} elseif ($campus_message === '') {
    $sql = "INSERT INTO campus_life_sections
        (section_key,title_en,title_bn,title_fr,title_es,title_ru,
         description_en,description_bn,description_fr,description_es,description_ru,
         image_path,video_url,button_text_en,button_text_bn,button_text_fr,button_text_es,button_text_ru,
         button_link,status)
        VALUES ('index#campus-life',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
        title_en=VALUES(title_en),title_bn=VALUES(title_bn),title_fr=VALUES(title_fr),title_es=VALUES(title_es),title_ru=VALUES(title_ru),
        description_en=VALUES(description_en),description_bn=VALUES(description_bn),description_fr=VALUES(description_fr),
        description_es=VALUES(description_es),description_ru=VALUES(description_ru),
        image_path=VALUES(image_path),video_url=VALUES(video_url),
        button_text_en=VALUES(button_text_en),button_text_bn=VALUES(button_text_bn),button_text_fr=VALUES(button_text_fr),
        button_text_es=VALUES(button_text_es),button_text_ru=VALUES(button_text_ru),
        button_link=VALUES(button_link),status=VALUES(status),updated_at=NOW()";

    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {
        mysqli_stmt_bind_param(
            $stmt,
            str_repeat('s', 19),
            $data['title_en'],
            $data['title_bn'],
            $data['title_fr'],
            $data['title_es'],
            $data['title_ru'],
            $data['description_en'],
            $data['description_bn'],
            $data['description_fr'],
            $data['description_es'],
            $data['description_ru'],
            $image_path,
            $data['video_url'],
            $data['button_text_en'],
            $data['button_text_bn'],
            $data['button_text_fr'],
            $data['button_text_es'],
            $data['button_text_ru'],
            $data['button_link'],
            $status
        );

        $campus_message = mysqli_stmt_execute($stmt)
            ? 'Campus Life section updated successfully.'
            : 'Save failed: ' . mysqli_error($conn);

        mysqli_stmt_close($stmt);
    } else {
        $campus_message = 'Could not prepare the save query: ' . mysqli_error($conn);
    }
}

    /* Refresh record after save. */
    $campus_result = mysqli_query($conn, "SELECT *
        FROM campus_life_sections
        WHERE section_key='index#campus-life' LIMIT 1");
    if ($campus_result && mysqli_num_rows($campus_result)) {
        $campus_admin = mysqli_fetch_assoc($campus_result);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_campus_status'])) {
    $newStatus = (($_POST['new_status'] ?? '') === 'Active') ? 'Active' : 'Inactive';
    $stmt = mysqli_prepare($conn, "UPDATE campus_life_sections
        SET status=?, updated_at=NOW()
        WHERE section_key='index#campus-life'");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 's', $newStatus);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $campus_message = 'Campus Life status changed to '.$newStatus.'.';
    }
    $campus_result = mysqli_query($conn, "SELECT *
        FROM campus_life_sections
        WHERE section_key='index#campus-life' LIMIT 1");
    if ($campus_result && mysqli_num_rows($campus_result)) {
        $campus_admin = mysqli_fetch_assoc($campus_result);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_campus_section'])) {
    mysqli_query($conn, "DELETE FROM campus_life_sections WHERE section_key='index#campus-life'");
    $campus_admin = [];
    $campus_message = 'Campus Life section deleted. Save the form again to recreate it.';
}

/* PROGRAM SECTION ADMIN PHP BLOCK */

$program_admin_message = '';
$program_admin_error = '';

function program_admin_escape($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function program_admin_fetch_settings($conn) {
    $result = mysqli_query($conn, "SELECT * FROM program_section_settings WHERE id=1 LIMIT 1");
    if ($result && mysqli_num_rows($result)) {
        return mysqli_fetch_assoc($result);
    }
    return [];
}

function program_admin_fetch_items($conn) {
    $items = [];
    $result = mysqli_query($conn, "SELECT *
        FROM program_section_items
        ORDER BY FIELD(layout_group,'left','middle','right'), sort_order ASC, id ASC");
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = $row;
        }
    }
    return $items;
}

$program_settings = program_admin_fetch_settings($conn);
$program_items = program_admin_fetch_items($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_program_section_settings'])) {
    $langs = ['en','bn','fr','es','ru'];
    $values = [];
    foreach ($langs as $code) {
        $values[$code] = trim($_POST['section_title_'.$code] ?? '');
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO program_section_settings
        (id,section_title_en,section_title_bn,section_title_fr,section_title_es,section_title_ru,status)
        VALUES (1,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
        section_title_en=VALUES(section_title_en),
        section_title_bn=VALUES(section_title_bn),
        section_title_fr=VALUES(section_title_fr),
        section_title_es=VALUES(section_title_es),
        section_title_ru=VALUES(section_title_ru),
        status=VALUES(status)");
    if ($stmt) {
        $section_status = isset($_POST['section_status']) ? 'Active' : 'Inactive';
        mysqli_stmt_bind_param($stmt, 'ssssss',
            $values['en'],$values['bn'],$values['fr'],$values['es'],$values['ru'],$section_status
        );
        if (mysqli_stmt_execute($stmt)) {
            $program_admin_message = 'Program section settings updated successfully.';
        } else {
            $program_admin_error = 'Could not update section settings: '.mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    } else {
        $program_admin_error = 'Could not prepare section settings: '.mysqli_error($conn);
    }
    $program_settings = program_admin_fetch_settings($conn);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_program_item'])) {
    $item_id = (int)($_POST['program_item_id'] ?? 0);
    $item_key = trim($_POST['item_key'] ?? '');
    $layout_group = $_POST['layout_group'] ?? 'middle';
    $allowed_keys = ['scholarship','undergraduate','graduate','tuition_fee','admission_intake'];
    $allowed_groups = ['left','middle','right'];

    if (!in_array($item_key, $allowed_keys, true) || !in_array($layout_group, $allowed_groups, true)) {
        $program_admin_error = 'Invalid program item or layout group.';
    } else {
        $langs = ['en','bn','fr','es','ru'];
        $titles = [];
        $descriptions = [];
        $buttons = [];
        foreach ($langs as $code) {
            $titles[$code] = trim($_POST['title_'.$code] ?? '');
            $descriptions[$code] = trim($_POST['description_'.$code] ?? '');
            $buttons[$code] = trim($_POST['button_text_'.$code] ?? '');
        }
        $link_url = trim($_POST['link_url'] ?? '#');
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        $status = isset($_POST['item_status']) ? 'Active' : 'Inactive';

        $old_icon = trim($_POST['old_icon_path'] ?? '');
        $icon_path = $old_icon;

        if (isset($_FILES['program_icon']) && $_FILES['program_icon']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['program_icon']['error'] !== UPLOAD_ERR_OK) {
                $program_admin_error = 'Image upload failed. Please select the image again.';
            } elseif ($_FILES['program_icon']['size'] > 3 * 1024 * 1024) {
                $program_admin_error = 'Icon/image size must be 3 MB or less.';
            } else {
                $tmp = $_FILES['program_icon']['tmp_name'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $tmp);
                finfo_close($finfo);
                $allowed_mimes = [
                    'image/jpeg'=>'jpg',
                    'image/png'=>'png',
                    'image/webp'=>'webp'
                ];
                $extension = strtolower(pathinfo($_FILES['program_icon']['name'], PATHINFO_EXTENSION));
                if (isset($allowed_mimes[$mime])) {
                    $icon_ext = $allowed_mimes[$mime];
                } elseif ($extension === 'svg' && in_array($mime, ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain'], true)) {
                    $svg = file_get_contents($tmp);
                    if ($svg === false || preg_match('/<\s*(script|foreignObject)\b|\bon[a-z]+\s*=|javascript\s*:|<\!DOCTYPE|<\!ENTITY/i', $svg)) {
                        $program_admin_error = 'The selected SVG contains unsafe content.';
                    } else {
                        $icon_ext = 'svg';
                    }
                } else {
                    $program_admin_error = 'Only SVG, JPG, PNG and WEBP images are allowed.';
                }

                if ($program_admin_error === '') {
                    $upload_dir = __DIR__ . '/../uploads/programs/';
                    if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true)) {
                        $program_admin_error = 'Could not create uploads/programs directory.';
                    } else {
                        $filename = 'program_' . bin2hex(random_bytes(8)) . '.' . $icon_ext;
                        if (move_uploaded_file($tmp, $upload_dir.$filename)) {
                            $icon_path = 'uploads/programs/'.$filename;
                        } else {
                            $program_admin_error = 'Could not save the selected image.';
                        }
                    }
                }
            }
        }

        if ($program_admin_error === '') {
            if ($titles['en'] === '' || $link_url === '' || $icon_path === '') {
                $program_admin_error = 'English title, link URL and icon/image are required.';
            } else {
                if ($item_id > 0) {
                    $sql = "UPDATE program_section_items SET
                        item_key=?, layout_group=?,
                        title_en=?,title_bn=?,title_fr=?,title_es=?,title_ru=?,
                        description_en=?,description_bn=?,description_fr=?,description_es=?,description_ru=?,
                        button_text_en=?,button_text_bn=?,button_text_fr=?,button_text_es=?,button_text_ru=?,
                        link_url=?,icon_path=?,status=?,sort_order=?,updated_at=NOW()
                        WHERE id=?";
                    $stmt = mysqli_prepare($conn, $sql);
                    if ($stmt) {
                        mysqli_stmt_bind_param($stmt, 'ssssssssssssssssssssii',
                            $item_key,$layout_group,
                            $titles['en'],$titles['bn'],$titles['fr'],$titles['es'],$titles['ru'],
                            $descriptions['en'],$descriptions['bn'],$descriptions['fr'],$descriptions['es'],$descriptions['ru'],
                            $buttons['en'],$buttons['bn'],$buttons['fr'],$buttons['es'],$buttons['ru'],
                            $link_url,$icon_path,$status,$sort_order,$item_id
                        );
                    }
                } else {
                    $sql = "INSERT INTO program_section_items
                        (item_key,layout_group,
                        title_en,title_bn,title_fr,title_es,title_ru,
                        description_en,description_bn,description_fr,description_es,description_ru,
                        button_text_en,button_text_bn,button_text_fr,button_text_es,button_text_ru,
                        link_url,icon_path,status,sort_order)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
                    $stmt = mysqli_prepare($conn, $sql);
                    if ($stmt) {
                        mysqli_stmt_bind_param($stmt, 'ssssssssssssssssssssi',
                            $item_key,$layout_group,
                            $titles['en'],$titles['bn'],$titles['fr'],$titles['es'],$titles['ru'],
                            $descriptions['en'],$descriptions['bn'],$descriptions['fr'],$descriptions['es'],$descriptions['ru'],
                            $buttons['en'],$buttons['bn'],$buttons['fr'],$buttons['es'],$buttons['ru'],
                            $link_url,$icon_path,$status,$sort_order
                        );
                    }
                }

                if (!isset($stmt) || !$stmt) {
                    $program_admin_error = 'Could not prepare program item query: '.mysqli_error($conn);
                } else {
                    if (mysqli_stmt_execute($stmt)) {
                        $program_admin_message = $item_id > 0 ? 'Program item updated successfully.' : 'Program item added successfully.';
                    } else {
                        $program_admin_error = 'Save failed: '.mysqli_stmt_error($stmt);
                    }
                    mysqli_stmt_close($stmt);
                }
            }
        }
    }
    $program_items = program_admin_fetch_items($conn);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_program_item'])) {
    $item_id = (int)($_POST['program_item_id'] ?? 0);
    $new_status = (($_POST['new_status'] ?? '') === 'Active') ? 'Active' : 'Inactive';
    $stmt = mysqli_prepare($conn, "UPDATE program_section_items SET status=?, updated_at=NOW() WHERE id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'si', $new_status, $item_id);
        if (mysqli_stmt_execute($stmt)) {
            $program_admin_message = 'Program item status changed to '.$new_status.'.';
        }
        mysqli_stmt_close($stmt);
    }
    $program_items = program_admin_fetch_items($conn);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_program_item'])) {
    $item_id = (int)($_POST['program_item_id'] ?? 0);
    $stmt = mysqli_prepare($conn, "DELETE FROM program_section_items WHERE id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $item_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $program_admin_message = 'Program item deleted.';
    }
    $program_items = program_admin_fetch_items($conn);
}

$program_settings = program_admin_fetch_settings($conn);
$program_items = program_admin_fetch_items($conn);

/* HOMEPAGE SCHOLARSHIP SECTION - ADMIN BACKEND */
// 1. INITIAL SETTINGS

$scholarship_admin_message = '';
$scholarship_admin_error = '';

// 2. HELPER FUNCTIONS

// Escape output
function scholarship_admin_escape($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Fetch scholarship section
function scholarship_admin_fetch($conn)
{
    $result = mysqli_query(
        $conn,
        "SELECT * FROM scholarship_home_section
         ORDER BY id ASC
         LIMIT 1"
    );

    if ($result && mysqli_num_rows($result) > 0) {
        return mysqli_fetch_assoc($result);
    }

    return [];
}

// Load existing scholarship data
$scholarship_admin = scholarship_admin_fetch($conn);

// 3. SAVE / UPDATE SCHOLARSHIP SECTION

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['save_scholarship_section'])
) {
    $section_id = (int)($_POST['scholarship_id'] ?? 0);

    $langs = ['en', 'bn', 'fr', 'es', 'ru'];

    $data = [];

    // Collect multilingual content
    foreach ($langs as $code) {
        $data['title_' . $code] = trim(
            $_POST['title_' . $code] ?? ''
        );

        $data['description_' . $code] = trim(
            $_POST['description_' . $code] ?? ''
        );

        $data['button_text_' . $code] = trim(
            $_POST['button_text_' . $code] ?? ''
        );
    }

    // Button URL
    $button_url = trim(
        $_POST['button_url'] ?? 'scholarship.php'
    );

    // Section status
    $status = isset($_POST['scholarship_status'])
        ? 'Active'
        : 'Inactive';

    // Existing background image
    $image_path = trim(
        $_POST['old_background_image'] ?? ''
    );

    // Validate button URL
    if ($button_url === '') {
        $scholarship_admin_error =
            'Please enter the Know More button URL.';
    }

    // 4. BACKGROUND IMAGE UPLOAD
    if (
        $scholarship_admin_error === '' &&
            isset($_FILES['scholarship_background_image']) &&
            $_FILES['scholarship_background_image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        // Upload error
        if (
            $_FILES['scholarship_background_image']['error']
            !== UPLOAD_ERR_OK
        ) {
            $scholarship_admin_error =
                'Image upload failed. Please select the image again.';
        }

        // Maximum file size: 5MB
        elseif (
            $_FILES['scholarship_background_image']['size']
            > 5 * 1024 * 1024
        ) {
            $scholarship_admin_error =
                'Background image must be 5 MB or less.';
        }

        else {
            $tmp = $_FILES['scholarship_background_image']['tmp_name'];

            // Validate image MIME type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            $mime = finfo_file($finfo, $tmp);

            finfo_close($finfo);

            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowed[$mime])) {
                $scholarship_admin_error =
                    'Only JPG, PNG and WEBP images are allowed.';
            } else {
                // Upload directory
                $upload_dir = __DIR__ . '/../uploads/scholarship/';

                // Create directory if not exists
                if (
                    !is_dir($upload_dir) &&
                        !mkdir($upload_dir, 0755, true)
                ) {
                    $scholarship_admin_error =
                        'Could not create uploads/scholarship directory.';
                } else {
                    // Generate unique filename
                    $filename = 'scholarship_' .
                        bin2hex(random_bytes(8)) .
                        '.' .
                        $allowed[$mime];

                    // Save uploaded image
                    if (
                        move_uploaded_file(
                            $tmp,
                            $upload_dir . $filename
                        )
                    ) {
                        $image_path =
                            'uploads/scholarship/' . $filename;
                    } else {
                        $scholarship_admin_error =
                            'Could not save the selected image.';
                    }
                }
            }
        }
    }

    // 5. VALIDATE AND SAVE SCHOLARSHIP DATA
    if ($scholarship_admin_error === '') {
        // Required English fields
        if (
            $data['title_en'] === '' ||
                $data['description_en'] === ''
        ) {
            $scholarship_admin_error =
                'English title and description are required.';
        } else {
            // UPDATE EXISTING SECTION
            if ($section_id > 0) {
                $sql = "UPDATE scholarship_home_section SET

                    title_en = ?,
                    title_bn = ?,
                    title_fr = ?,
                    title_es = ?,
                    title_ru = ?,

                    description_en = ?,
                    description_bn = ?,
                    description_fr = ?,
                    description_es = ?,
                    description_ru = ?,

                    button_text_en = ?,
                    button_text_bn = ?,
                    button_text_fr = ?,
                    button_text_es = ?,
                    button_text_ru = ?,

                    button_url = ?,
                    background_image = ?,
                    status = ?,

                    updated_at = NOW()

                    WHERE id = ?";

                // INSERT NEW SECTION
            } else {
                $sql = "INSERT INTO scholarship_home_section

                    (
                        title_en,
                        title_bn,
                        title_fr,
                        title_es,
                        title_ru,

                        description_en,
                        description_bn,
                        description_fr,
                        description_es,
                        description_ru,

                        button_text_en,
                        button_text_bn,
                        button_text_fr,
                        button_text_es,
                        button_text_ru,

                        button_url,
                        background_image,
                        status
                    )

                    VALUES (
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?
                    )";
            }

            // 6. PREPARE DATABASE QUERY
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                $scholarship_admin_error =
                    'Database query could not be prepared: ' .
                    mysqli_error($conn);
            } else {
                // UPDATE BIND PARAMETERS
                if ($section_id > 0) {
                    mysqli_stmt_bind_param(
                        $stmt,
                        str_repeat('s', 18) . 'i',

                        $data['title_en'],
                        $data['title_bn'],
                        $data['title_fr'],
                        $data['title_es'],
                        $data['title_ru'],

                        $data['description_en'],
                        $data['description_bn'],
                        $data['description_fr'],
                        $data['description_es'],
                        $data['description_ru'],

                        $data['button_text_en'],
                        $data['button_text_bn'],
                        $data['button_text_fr'],
                        $data['button_text_es'],
                        $data['button_text_ru'],

                        $button_url,
                        $image_path,
                        $status,

                        $section_id
                    );

                    // INSERT BIND PARAMETERS
                } else {
                    mysqli_stmt_bind_param(
                        $stmt,
                        str_repeat('s', 18),

                        $data['title_en'],
                        $data['title_bn'],
                        $data['title_fr'],
                        $data['title_es'],
                        $data['title_ru'],

                        $data['description_en'],
                        $data['description_bn'],
                        $data['description_fr'],
                        $data['description_es'],
                        $data['description_ru'],

                        $data['button_text_en'],
                        $data['button_text_bn'],
                        $data['button_text_fr'],
                        $data['button_text_es'],
                        $data['button_text_ru'],

                        $button_url,
                        $image_path,
                        $status
                    );
                }

                // EXECUTE QUERY
                if (mysqli_stmt_execute($stmt)) {
                    $scholarship_admin_message = $section_id > 0
                        ? 'Scholarship section updated successfully.'
                        : 'Scholarship section added successfully.';
                } else {
                    $scholarship_admin_error =
                        'Save failed: ' . mysqli_stmt_error($stmt);
                }

                mysqli_stmt_close($stmt);
            }
        }
    }

    // Refresh scholarship data
    $scholarship_admin = scholarship_admin_fetch($conn);
}

// 7. ACTIVATE / DEACTIVATE SCHOLARSHIP SECTION
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['toggle_scholarship_section'])
) {
    $section_id = (int)($_POST['scholarship_id'] ?? 0);

    $new_status = (
        ($_POST['new_status'] ?? '') === 'Active'
    ) ? 'Active' : 'Inactive';

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE scholarship_home_section
         SET status = ?, updated_at = NOW()
         WHERE id = ?"
    );

    if ($stmt) {
        mysqli_stmt_bind_param(
            $stmt,
            'si',
            $new_status,
            $section_id
        );

        if (mysqli_stmt_execute($stmt)) {
            $scholarship_admin_message =
                'Scholarship section status changed to ' .
                $new_status . '.';
        } else {
            $scholarship_admin_error =
                'Status update failed: ' .
                mysqli_stmt_error($stmt);
        }

        mysqli_stmt_close($stmt);
    }

    // Refresh data
    $scholarship_admin = scholarship_admin_fetch($conn);
}

// 8. DELETE SCHOLARSHIP SECTION
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['delete_scholarship_section'])
) {
    $section_id = (int)($_POST['scholarship_id'] ?? 0);

    $stmt = mysqli_prepare(
        $conn,
        "DELETE FROM scholarship_home_section
         WHERE id = ?"
    );

    if ($stmt) {
        mysqli_stmt_bind_param(
            $stmt,
            'i',
            $section_id
        );

        if (mysqli_stmt_execute($stmt)) {
            $scholarship_admin_message =
                'Scholarship section deleted.';
        } else {
            $scholarship_admin_error =
                'Delete failed: ' .
                mysqli_stmt_error($stmt);
        }

        mysqli_stmt_close($stmt);
    }

    // Refresh data
    $scholarship_admin = scholarship_admin_fetch($conn);
}

/* APPLY PROCEDURE MANAGEMENT */

// 1. DATABASE & INITIAL SETTINGS
mysqli_set_charset($conn, 'utf8mb4');

$apply_admin_message = '';
$apply_admin_error = '';

// 2. HELPER FUNCTIONS
// Escape output
function apply_admin_escape($v)
{
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Get section settings
function apply_admin_get_settings($conn)
{
    $r = mysqli_query(
        $conn,
        "SELECT * FROM apply_procedure_settings
         WHERE id = 1
         LIMIT 1"
    );

    return ($r && mysqli_num_rows($r))
        ? mysqli_fetch_assoc($r)
        : [];
}

// Get all procedure steps
function apply_admin_get_steps($conn)
{
    $a = [];

    $r = mysqli_query(
        $conn,
        "SELECT * FROM apply_procedure_steps
         ORDER BY sort_order, id"
    );

    if ($r) {
        while ($x = mysqli_fetch_assoc($r)) {
            $a[] = $x;
        }
    }

    return $a;
}

// 3. IMAGE UPLOAD FUNCTION
function apply_admin_upload_image($field, $old, &$error)
{
    // No new image selected
    if (
        !isset($_FILES[$field]) ||
            $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return $old;
    }

    $f = $_FILES[$field];

    // Upload error
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $error = 'Image upload failed.';
        return $old;
    }

    // Maximum file size: 5MB
    if ($f['size'] > 5 * 1024 * 1024) {
        $error = 'Image must be 5 MB or less.';
        return $old;
    }

    // Validate MIME type
    $fi = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($fi, $f['tmp_name']);
    finfo_close($fi);

    $types = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($types[$mime])) {
        $error = 'Only JPG, PNG and WEBP are allowed.';
        return $old;
    }

    // Upload directory
    $dir = dirname(__DIR__) . '/uploads/apply-procedure/';

    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $error = 'Cannot create upload folder.';
        return $old;
    }

    // Generate unique filename
    $name = 'apply_' . bin2hex(random_bytes(8)) . '.' . $types[$mime];

    // Move uploaded file
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        $error = 'Could not save image.';
        return $old;
    }

    return 'uploads/apply-procedure/' . $name;
}

// 3A. ICON UPLOAD FUNCTION
function apply_admin_upload_icon($field, $old, &$error)
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return $old;
    }

    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $error = 'Icon upload failed.';
        return $old;
    }
    if ($f['size'] > 2 * 1024 * 1024) {
        $error = 'Icon must be 2 MB or less.';
        return $old;
    }

    $fi = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $fi ? finfo_file($fi, $f['tmp_name']) : '';
    if ($fi) {
        finfo_close($fi);
    }

    $extension = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $types = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (isset($types[$mime])) {
        $ext = $types[$mime];
    } elseif ($extension === 'svg' && in_array($mime, ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain'], true)) {
        $svg = file_get_contents($f['tmp_name']);
        if ($svg === false || preg_match('/<\s*(script|foreignObject)\b|\bon[a-z]+\s*=|javascript\s*:|<\!DOCTYPE|<\!ENTITY/i', $svg)) {
            $error = 'The selected SVG contains unsafe content.';
            return $old;
        }
        $ext = 'svg';
    } else {
        $error = 'Only SVG, PNG, JPG, JPEG and WEBP icons are allowed.';
        return $old;
    }

    $dir = dirname(__DIR__) . '/uploads/apply-procedure/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $error = 'Cannot create upload folder for icon.';
        return $old;
    }

    $name = 'apply_icon_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        $error = 'Could not save icon.';
        return $old;
    }

    return 'uploads/apply-procedure/' . $name;
}

// 4. SAVE SECTION SETTINGS

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['save_apply_settings'])
) {
    $l = ['en', 'bn', 'fr', 'es', 'ru'];
    $v = [];

    // Collect multilingual data
    foreach ($l as $x) {
        $v['title_' . $x] = trim($_POST['title_' . $x] ?? '');

        $v['description_' . $x] = trim(
            $_POST['description_' . $x] ?? ''
        );
    }

    // Section status
    $status = isset($_POST['apply_section_status'])
        ? 'Active'
        : 'Inactive';

    // English title validation
    if ($v['title_en'] === '') {
        $apply_admin_error = 'English section title is required.';
    } else {
        $q = "INSERT INTO apply_procedure_settings
        (
            id,
            title_en,
            title_bn,
            title_fr,
            title_es,
            title_ru,
            description_en,
            description_bn,
            description_fr,
            description_es,
            description_ru,
            status
        )
        VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)

        ON DUPLICATE KEY UPDATE

            title_en = VALUES(title_en),
            title_bn = VALUES(title_bn),
            title_fr = VALUES(title_fr),
            title_es = VALUES(title_es),
            title_ru = VALUES(title_ru),

            description_en = VALUES(description_en),
            description_bn = VALUES(description_bn),
            description_fr = VALUES(description_fr),
            description_es = VALUES(description_es),
            description_ru = VALUES(description_ru),

            status = VALUES(status)";

        $s = mysqli_prepare($conn, $q);

        if ($s) {
            mysqli_stmt_bind_param(
                $s,
                'sssssssssss',

                $v['title_en'],
                $v['title_bn'],
                $v['title_fr'],
                $v['title_es'],
                $v['title_ru'],

                $v['description_en'],
                $v['description_bn'],
                $v['description_fr'],
                $v['description_es'],
                $v['description_ru'],

                $status
            );

            if (mysqli_stmt_execute($s)) {
                $apply_admin_message = 'Section settings saved.';
            } else {
                $apply_admin_error = mysqli_stmt_error($s);
            }

            mysqli_stmt_close($s);
        } else {
            $apply_admin_error = mysqli_error($conn);
        }
    }
}

// 5. ADD / UPDATE PROCEDURE STEP
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['save_apply_step'])
) {
    $id = (int)($_POST['apply_step_id'] ?? 0);

    $key = trim($_POST['step_key'] ?? 'custom');

    $l = ['en', 'bn', 'fr', 'es', 'ru'];

    $v = [];

    // Collect multilingual step data
    foreach ($l as $x) {
        $v['title_' . $x] = trim(
            $_POST['step_title_' . $x] ?? ''
        );

        $v['description_' . $x] = trim(
            $_POST['step_description_' . $x] ?? ''
        );
    }

    // Upload step image
    $image = apply_admin_upload_image(
        'step_image',
        trim($_POST['old_step_image'] ?? ''),
        $apply_admin_error
    );

    // Icon and link
    $icon = apply_admin_upload_icon(
        'icon_image',
        trim($_POST['old_icon_path'] ?? ''),
        $apply_admin_error
    );

    $link = trim(
        $_POST['step_link'] ?? 'javascript:void(0);'
    );

    // Order and status
    $order = max(1, (int)($_POST['step_order'] ?? 1));

    $status = isset($_POST['step_status'])
        ? 'Active'
        : 'Inactive';

    // Required field validation
    if (
        $apply_admin_error === '' &&
            (
            $v['title_en'] === '' ||
                $v['description_en'] === '' ||
                $image === '' ||
                $icon === '' ||
                $link === ''
        )
    ) {
        $apply_admin_error = 'English title, description, image, icon path and link are required.';
    }

    // Save data if validation passes
    if ($apply_admin_error === '') {
        // UPDATE EXISTING STEP
        if ($id > 0) {
            $q = "UPDATE apply_procedure_steps SET

                step_key = ?,

                title_en = ?,
                title_bn = ?,
                title_fr = ?,
                title_es = ?,
                title_ru = ?,

                description_en = ?,
                description_bn = ?,
                description_fr = ?,
                description_es = ?,
                description_ru = ?,

                image_path = ?,
                icon_path = ?,
                link_url = ?,

                sort_order = ?,
                status = ?

                WHERE id = ?";

            $s = mysqli_prepare($conn, $q);

            if ($s) {
                mysqli_stmt_bind_param(
                    $s,
                    'ssssssssssssssisi',

                    $key,

                    $v['title_en'],
                    $v['title_bn'],
                    $v['title_fr'],
                    $v['title_es'],
                    $v['title_ru'],

                    $v['description_en'],
                    $v['description_bn'],
                    $v['description_fr'],
                    $v['description_es'],
                    $v['description_ru'],

                    $image,
                    $icon,
                    $link,

                    $order,
                    $status,
                    $id
                );
            }

            // INSERT NEW STEP
        } else {
            $q = "INSERT INTO apply_procedure_steps
            (
                step_key,

                title_en,
                title_bn,
                title_fr,
                title_es,
                title_ru,

                description_en,
                description_bn,
                description_fr,
                description_es,
                description_ru,

                image_path,
                icon_path,
                link_url,

                sort_order,
                status
            )

            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $s = mysqli_prepare($conn, $q);

            if ($s) {
                mysqli_stmt_bind_param(
                    $s,
                    'sssssssssssssssi',

                    $key,

                    $v['title_en'],
                    $v['title_bn'],
                    $v['title_fr'],
                    $v['title_es'],
                    $v['title_ru'],

                    $v['description_en'],
                    $v['description_bn'],
                    $v['description_fr'],
                    $v['description_es'],
                    $v['description_ru'],

                    $image,
                    $icon,
                    $link,

                    $order,
                    $status
                );
            }
        }

        // EXECUTE QUERY
        if (empty($s)) {
            $apply_admin_error = mysqli_error($conn);
        } else {
            if (mysqli_stmt_execute($s)) {
                $apply_admin_message = $id
                    ? 'Step updated.'
                    : 'Step added.';
            } else {
                $apply_admin_error = mysqli_stmt_error($s);
            }

            mysqli_stmt_close($s);
        }
    }
}

// 6. ACTIVATE / DEACTIVATE PROCEDURE STEP
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['toggle_apply_step'])
) {
    $id = (int)($_POST['apply_step_id'] ?? 0);

    $status = (
        ($_POST['new_status'] ?? '') === 'Active'
    ) ? 'Active' : 'Inactive';

    $s = mysqli_prepare(
        $conn,
        "UPDATE apply_procedure_steps
         SET status = ?
         WHERE id = ?"
    );

    if ($s) {
        mysqli_stmt_bind_param($s, 'si', $status, $id);

        if (mysqli_stmt_execute($s)) {
            $apply_admin_message = 'Status updated.';
        } else {
            $apply_admin_error = mysqli_stmt_error($s);
        }

        mysqli_stmt_close($s);
    }
}

// 7. DELETE SINGLE PROCEDURE STEP

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['delete_apply_step'])
) {
    $id = (int)($_POST['apply_step_id'] ?? 0);

    $s = mysqli_prepare(
        $conn,
        "DELETE FROM apply_procedure_steps
         WHERE id = ?"
    );

    if ($s) {
        mysqli_stmt_bind_param($s, 'i', $id);

        if (mysqli_stmt_execute($s)) {
            $apply_admin_message = 'Step deleted.';
        } else {
            $apply_admin_error = mysqli_stmt_error($s);
        }

        mysqli_stmt_close($s);
    }
}

// 8. DELETE ENTIRE APPLY PROCEDURE SECTION
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['delete_apply_section'])
) {
    mysqli_begin_transaction($conn);

    // Delete all procedure steps
    $a = mysqli_query(
        $conn,
        "DELETE FROM apply_procedure_steps"
    );

    // Delete section settings
    $b = mysqli_query(
        $conn,
        "DELETE FROM apply_procedure_settings
         WHERE id = 1"
    );

    if ($a && $b) {
        mysqli_commit($conn);

        $apply_admin_message = 'Section deleted.';
    } else {
        mysqli_rollback($conn);

        $apply_admin_error = 'Could not delete section.';
    }
}

// 9. LOAD SECTION SETTINGS & PROCEDURE STEPS
$apply_admin_settings = apply_admin_get_settings($conn);

$apply_admin_steps = apply_admin_get_steps($conn);

/* RESEARCH AREA - ADMIN BACKEND BLOCK */
mysqli_set_charset($conn, 'utf8mb4');
$research_admin_message = '';
$research_admin_error = '';

if (!function_exists('research_admin_e')) {
    function research_admin_e($v) {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('research_admin_upload')) {
    function research_admin_upload($field, $oldPath, &$error, $folder = 'research') {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            return $oldPath;
        }
        $f = $_FILES[$field];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $error = 'Upload failed. Please choose the file again.';
            return $oldPath;
        }
        if ($f['size'] > 5 * 1024 * 1024) {
            $error = 'Image/icon must be 5 MB or less.';
            return $oldPath;
        }
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $fi ? finfo_file($fi, $f['tmp_name']) : '';
        if ($fi) {
            finfo_close($fi);
        }
        $types = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
        if (!isset($types[$mime])) {
            $error = 'Only JPG, PNG, WEBP and GIF files are allowed.';
            return $oldPath;
        }
        $dir = dirname(__DIR__) . '/uploads/' . $folder . '/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $error = 'Could not create uploads/' . $folder . ' directory.';
            return $oldPath;
        }
        $name = 'research_' . bin2hex(random_bytes(8)) . '.' . $types[$mime];
        if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
            $error = 'Could not save uploaded file.';
            return $oldPath;
        }
        return 'uploads/' . $folder . '/' . $name;
    }
}
/* Decorative shape icons: SVG, PNG or WEBP */
if (!function_exists('research_admin_shape')) {
    function research_admin_shape($field, $oldPath, &$error) {
        if (!empty($_POST['remove_' . $field])) {
            $oldPath = '';
        }
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            return $oldPath;
        }
        $f = $_FILES[$field];
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 1024 * 1024) {
            $error = 'Decorative icon upload failed. Maximum size is 1 MB.';
            return $oldPath;
        }
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            $svg = (string)file_get_contents($f['tmp_name']);
            if (stripos($svg, '<svg') === false || preg_match('~<script|<foreignObject|<!ENTITY|javascript:|\son\w+\s*=~i', $svg)) {
                $error = 'This SVG file is not allowed.';
                return $oldPath;
            }
        } else {
            $info = getimagesize($f['tmp_name']);
            $types = ['image/png' => 'png', 'image/webp' => 'webp'];
            if (!$info || !isset($types[$info['mime']])) {
                $error = 'Only SVG, PNG or WEBP icons are allowed.';
                return $oldPath;
            }
            $ext = $types[$info['mime']];
        }
        $dir = dirname(__DIR__) . '/uploads/research/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $error = 'Could not create uploads/research directory.';
            return $oldPath;
        }
        $name = 'research_shape_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
            $error = 'Could not save uploaded file.';
            return $oldPath;
        }
        return 'uploads/research/' . $name;
    }
}
$research_admin_settings = [];
$research_admin_topics = [];
$rq = mysqli_query($conn, "SELECT * FROM research_area_settings WHERE id=1 LIMIT 1");
if ($rq && mysqli_num_rows($rq)) {
    $research_admin_settings = mysqli_fetch_assoc($rq);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_research_settings'])) {
    $langs = ['en','bn','fr','es','ru'];
    $v = [];
    foreach ($langs as $l) {
        foreach (['section_title','description','button_text','manager_role','phone_label','community_text'] as $f) {
            $v[$f.'_'.$l] = trim($_POST[$f.'_'.$l] ?? '');
        }
    }
    $button_link = trim($_POST['button_link'] ?? 'research.php');
    $manager_name = trim($_POST['manager_name'] ?? '');
    $phone_value = trim($_POST['phone_value'] ?? '');
    $status = isset($_POST['research_section_status']) ? 'Active' : 'Inactive';
    $main_image = research_admin_upload('main_image', $research_admin_settings['main_image'] ?? 'assets/images/feature/research-1.jpg', $research_admin_error);
    $manager_image = research_admin_upload('manager_image', $research_admin_settings['manager_image'] ?? 'assets/images/author/01.png', $research_admin_error);
    $phone_icon = research_admin_upload('phone_icon', $research_admin_settings['phone_icon'] ?? 'assets/images/icon/phone.svg', $research_admin_error);
    if ($research_admin_error === '' && ($v['section_title_en'] === '' || $v['description_en'] === '' || $button_link === '' || $manager_name === '' || $phone_value === '')) {
        $research_admin_error = 'Please complete the required English fields, button link, manager name and phone number.';
    }
    if ($research_admin_error === '') {
        $columns = [
            'section_title_en',
            'section_title_bn',
            'section_title_fr',
            'section_title_es',
            'section_title_ru',
            'description_en',
            'description_bn',
            'description_fr',
            'description_es',
            'description_ru',
            'main_image',
            'button_text_en',
            'button_text_bn',
            'button_text_fr',
            'button_text_es',
            'button_text_ru',
            'button_link',
            'manager_name',
            'manager_image',
            'manager_role_en',
            'manager_role_bn',
            'manager_role_fr',
            'manager_role_es',
            'manager_role_ru',
            'phone_value',
            'phone_label_en',
            'phone_label_bn',
            'phone_label_fr',
            'phone_label_es',
            'phone_label_ru',
            'phone_icon',
            'community_text_en',
            'community_text_bn',
            'community_text_fr',
            'community_text_es',
            'community_text_ru',
            'status'
        ];
        $vals = [];
        foreach ($columns as $c) {
            $vals[] = ($c === 'main_image' ? $main_image : ($c === 'manager_image' ? $manager_image : ($c === 'phone_icon' ? $phone_icon : ($c === 'button_link' ? $button_link : ($c === 'manager_name' ? $manager_name : ($c === 'phone_value' ? $phone_value : ($c === 'status' ? $status : ($v[$c] ?? ''))))))));
        }
        $updates = implode(',', array_map(fn($c) => "$c=VALUES($c)", $columns));
        $sql = "INSERT INTO research_area_settings (id,".implode(',', $columns).") VALUES (1,".implode(',', array_fill(0,count($columns),'?')).") ON DUPLICATE KEY UPDATE $updates, updated_at=NOW()";
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            $types = str_repeat('s', count($vals));
            $bind = [$stmt, $types];
            foreach ($vals as $k => $value) {
                $bind[] = &$vals[$k];
            }
            call_user_func_array('mysqli_stmt_bind_param', $bind);
            if (mysqli_stmt_execute($stmt)) {
                $research_admin_message = 'Research Area settings saved successfully.';
            } else {
                $research_admin_error = mysqli_stmt_error($stmt);
            }
            mysqli_stmt_close($stmt);
        } else {
            $research_admin_error = mysqli_error($conn);
        }
    }
    if ($research_admin_error === '') {
        $shapes = [];
        foreach ([1, 2, 3] as $n) {
            $shapes[] = research_admin_shape('shape_' . $n, $research_admin_settings['shape_' . $n] ?? '', $research_admin_error);
        }
        $stmt = mysqli_prepare($conn, "UPDATE research_area_settings SET shape_1=?, shape_2=?, shape_3=? WHERE id=1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'sss', $shapes[0], $shapes[1], $shapes[2]);
            if (!mysqli_stmt_execute($stmt)) {
                $research_admin_error = mysqli_stmt_error($stmt);
            }
            mysqli_stmt_close($stmt);
        } else {
            $research_admin_error = mysqli_error($conn);
        }
        if ($research_admin_error !== '') {
            $research_admin_message = '';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_research_topic'])) {
    $id = (int)($_POST['research_topic_id'] ?? 0);
    $langs = ['en','bn','fr','es','ru'];
    $data = [];
    foreach ($langs as $l) {
        $data['title_'.$l] = trim($_POST['topic_title_'.$l] ?? '');
        $data['description_'.$l] = trim($_POST['topic_description_'.$l] ?? '');
    }
    $order = max(1,(int)($_POST['topic_sort_order'] ?? 1));
    $status = isset($_POST['topic_status']) ? 'Active' : 'Inactive';
    $icon = research_admin_upload('topic_icon', trim($_POST['old_topic_icon'] ?? ''), $research_admin_error);
    if ($research_admin_error === '' && ($data['title_en'] === '' || $data['description_en'] === '' || $icon === '')) {
        $research_admin_error = 'English topic title, description and icon are required.';
    }
    if ($research_admin_error === '') {
        if ($id > 0) {
            $sql = "UPDATE research_area_topics
                SET title_en=?,title_bn=?,title_fr=?,title_es=?,title_ru=?,description_en=?,description_bn=?,description_fr=?,description_es=?,description_ru=?,icon_path=?,sort_order=?,status=?,updated_at=NOW()
                WHERE id=?";
            $stmt = mysqli_prepare($conn,$sql);
            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'sssssssssssisi',
                    $data['title_en'],
                    $data['title_bn'],
                    $data['title_fr'],
                    $data['title_es'],
                    $data['title_ru'],
                    $data['description_en'],
                    $data['description_bn'],
                    $data['description_fr'],
                    $data['description_es'],
                    $data['description_ru'],
                    $icon,
                    $order,
                    $status,
                    $id
                );
            }
        } else {
            $sql = "INSERT INTO research_area_topics (title_en,title_bn,title_fr,title_es,title_ru,description_en,description_bn,description_fr,description_es,description_ru,icon_path,sort_order,status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)";
            $stmt = mysqli_prepare($conn,$sql);
            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'sssssssssssis',
                    $data['title_en'],
                    $data['title_bn'],
                    $data['title_fr'],
                    $data['title_es'],
                    $data['title_ru'],
                    $data['description_en'],
                    $data['description_bn'],
                    $data['description_fr'],
                    $data['description_es'],
                    $data['description_ru'],
                    $icon,
                    $order,
                    $status
                );
            }
        }
        if (empty($stmt)) {
            $research_admin_error = mysqli_error($conn);
        } else {
            if (mysqli_stmt_execute($stmt)) {
                $research_admin_message = $id ? 'Research topic updated.' : 'Research topic added.';
            } else {
                $research_admin_error = mysqli_stmt_error($stmt);
            }
            mysqli_stmt_close($stmt);
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_research_topic'])) {
    $id=(int)($_POST['research_topic_id']??0);
    $status=(($_POST['new_status']??'')==='Active')?'Active':'Inactive';
    $s=mysqli_prepare($conn,"UPDATE research_area_topics SET status=?,updated_at=NOW() WHERE id=?");
    if($s) {
        mysqli_stmt_bind_param($s,'si',$status,$id);
        if(mysqli_stmt_execute($s)) {
            $research_admin_message='Topic status changed to '.$status.'.';
        } else {
            $research_admin_error=mysqli_stmt_error($s);
        }
        mysqli_stmt_close($s);
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_research_topic'])) {
    $id=(int)($_POST['research_topic_id']??0);
    $s=mysqli_prepare($conn,"DELETE FROM research_area_topics WHERE id=?");
    if($s) {
        mysqli_stmt_bind_param($s,'i',$id);
        if(mysqli_stmt_execute($s)) {
            $research_admin_message='Research topic deleted.';
        } else {
            $research_admin_error=mysqli_stmt_error($s);
        }
        mysqli_stmt_close($s);
    }
}
$rq=mysqli_query($conn,"SELECT * FROM research_area_settings WHERE id=1 LIMIT 1");
if($rq && mysqli_num_rows($rq)) {
    $research_admin_settings=mysqli_fetch_assoc($rq);
}
$rq=mysqli_query($conn,"SELECT * FROM research_area_topics ORDER BY sort_order ASC,id ASC");
if($rq) {
    while($rr=mysqli_fetch_assoc($rq)) {
        $research_admin_topics[]=$rr;
    }
}

/* ALUMNI EVENT ADMIN BACKEND */
mysqli_set_charset($conn, 'utf8mb4');
$alumni_admin_message = '';
$alumni_admin_error = '';

if (!function_exists('alumni_admin_e')) {
    function alumni_admin_e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$alumni_admin_settings = ['id' => 1, 'status' => 'Active'];
$alumni_settings_result = mysqli_query($conn, "SELECT * FROM alumni_event_settings WHERE id=1 LIMIT 1");
if ($alumni_settings_result && mysqli_num_rows($alumni_settings_result)) {
    $alumni_admin_settings = mysqli_fetch_assoc($alumni_settings_result);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_alumni_settings'])) {
    $sectionStatus = isset($_POST['alumni_section_status']) ? 'Active' : 'Inactive';
    $stmt = mysqli_prepare($conn, "INSERT INTO alumni_event_settings (id,status)
        VALUES (1,?)
        ON DUPLICATE KEY UPDATE status=VALUES(status),updated_at=NOW()");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 's', $sectionStatus);
        if (mysqli_stmt_execute($stmt)) {
            $alumni_admin_message = 'Alumni Event section settings updated successfully.';
        } else {
            $alumni_admin_error = 'Could not save section settings: ' . mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    } else {
        $alumni_admin_error = 'Could not prepare settings query: ' . mysqli_error($conn);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_alumni_item'])) {
    $id = (int)($_POST['alumni_id'] ?? 0);
    $titles = $descriptions = $locations = [];
    foreach (['en','bn','fr','es','ru'] as $code) {
        $titles[$code] = trim($_POST['alumni_title_'.$code] ?? '');
        $descriptions[$code] = trim($_POST['alumni_description_'.$code] ?? '');
        $locations[$code] = trim($_POST['alumni_location_'.$code] ?? '');
    }
    $eventDate = trim($_POST['alumni_event_date'] ?? '');
    $eventTime = trim($_POST['alumni_event_time'] ?? '');
    $eventUrl = trim($_POST['alumni_event_url'] ?? '');
    $sortOrder = max(1, (int)($_POST['alumni_sort_order'] ?? 1));
    $status = isset($_POST['alumni_status']) ? 'Active' : 'Inactive';
    $dateObject = DateTime::createFromFormat('Y-m-d', $eventDate);

    if ($titles['en'] === '' || !$dateObject || $dateObject->format('Y-m-d') !== $eventDate) {
        $alumni_admin_error = 'English event title and a valid event date are required.';
    } else {
        if ($id > 0) {
            $sql = "UPDATE alumni_event_items
                SET title_en=?,title_bn=?,title_fr=?,title_es=?,title_ru=?,description_en=?,description_bn=?,description_fr=?,description_es=?,description_ru=?,event_date=?,event_time=?,location_en=?,location_bn=?,location_fr=?,location_es=?,location_ru=?,event_url=?,sort_order=?,status=?,updated_at=NOW()
                WHERE id=?";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssssssssssssssssssisi',
                    $titles['en'],$titles['bn'],$titles['fr'],$titles['es'],$titles['ru'],
                    $descriptions['en'],$descriptions['bn'],$descriptions['fr'],$descriptions['es'],$descriptions['ru'],
                    $eventDate,$eventTime,$locations['en'],$locations['bn'],$locations['fr'],$locations['es'],$locations['ru'],
                    $eventUrl,$sortOrder,$status,$id
                );
            }
        } else {
            $sql = "INSERT INTO alumni_event_items (title_en,title_bn,title_fr,title_es,title_ru,description_en,description_bn,description_fr,description_es,description_ru,event_date,event_time,location_en,location_bn,location_fr,location_es,location_ru,event_url,sort_order,status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssssssssssssssssssis',
                    $titles['en'],$titles['bn'],$titles['fr'],$titles['es'],$titles['ru'],
                    $descriptions['en'],$descriptions['bn'],$descriptions['fr'],$descriptions['es'],$descriptions['ru'],
                    $eventDate,$eventTime,$locations['en'],$locations['bn'],$locations['fr'],$locations['es'],$locations['ru'],
                    $eventUrl,$sortOrder,$status
                );
            }
        }
        if (empty($stmt)) {
            $alumni_admin_error = 'Could not prepare event query: ' . mysqli_error($conn);
        } else {
            if (mysqli_stmt_execute($stmt)) {
                $alumni_admin_message = $id > 0 ? 'Alumni Event updated successfully.' : 'Alumni Event added successfully.';
            } else {
                $alumni_admin_error = 'Could not save Alumni Event: ' . mysqli_stmt_error($stmt);
            }
            mysqli_stmt_close($stmt);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_alumni_status'])) {
    $id = (int)($_POST['alumni_id'] ?? 0);
    $newStatus = (($_POST['new_status'] ?? '') === 'Active') ? 'Active' : 'Inactive';
    $stmt = mysqli_prepare($conn, "UPDATE alumni_event_items SET status=?,updated_at=NOW() WHERE id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'si', $newStatus, $id);
        if (mysqli_stmt_execute($stmt)) {
            $alumni_admin_message = 'Alumni Event status changed to '.$newStatus.'.';
        } else {
            $alumni_admin_error = mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_alumni_item'])) {
    $id = (int)($_POST['alumni_id'] ?? 0);
    $stmt = mysqli_prepare($conn, "DELETE FROM alumni_event_items WHERE id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id);
        if (mysqli_stmt_execute($stmt)) {
            $alumni_admin_message = 'Alumni Event deleted successfully.';
        } else {
            $alumni_admin_error = mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    }
}

$alumni_settings_result = mysqli_query($conn, "SELECT * FROM alumni_event_settings WHERE id=1 LIMIT 1");
if ($alumni_settings_result && mysqli_num_rows($alumni_settings_result)) {
    $alumni_admin_settings = mysqli_fetch_assoc($alumni_settings_result);
}
$alumni_admin_items = [];
$alumni_items_result = mysqli_query($conn, "SELECT *
    FROM alumni_event_items
    ORDER BY sort_order ASC,event_date ASC,id ASC");
if ($alumni_items_result) {
    while ($alumni_row = mysqli_fetch_assoc($alumni_items_result)) {
        $alumni_admin_items[] = $alumni_row;
    }
}

/* NOTICE BOARD ADMIN BACKEND BLOCK */
mysqli_set_charset($conn, 'utf8mb4');
$notice_admin_message = '';
$notice_admin_error = '';

if (!function_exists('notice_admin_e')) {
    function notice_admin_e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$notice_admin_settings = [
    'id'=>1,
    'title_en'=>'Notice Board',
    'title_bn'=>'নোটিশ বোর্ড',
    'title_fr'=>'Tableau d’annonces',
    'title_es'=>'Tablón de anuncios',
    'title_ru'=>'Доска объявлений',
    'status'=>'Active'
];
$notice_settings_result = mysqli_query($conn, "SELECT * FROM notice_board_settings WHERE id=1 LIMIT 1");
if ($notice_settings_result && mysqli_num_rows($notice_settings_result)) {
    $notice_admin_settings = mysqli_fetch_assoc($notice_settings_result);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_notice_settings'])) {
    $langs = ['en','bn','fr','es','ru'];
    $titles = [];
    foreach ($langs as $code) {
        $titles[$code] = trim($_POST['notice_section_title_'.$code] ?? '');
    }
    if ($titles['en'] === '') {
        $titles['en'] = 'Notice Board';
    }
    $sectionStatus = isset($_POST['notice_section_status']) ? 'Active' : 'Inactive';
    $stmt = mysqli_prepare($conn, "INSERT INTO notice_board_settings (id,title_en,title_bn,title_fr,title_es,title_ru,status)
        VALUES (1,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE title_en=VALUES(title_en),title_bn=VALUES(title_bn),title_fr=VALUES(title_fr),title_es=VALUES(title_es),title_ru=VALUES(title_ru),status=VALUES(status),updated_at=NOW()");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ssssss', $titles['en'],$titles['bn'],$titles['fr'],$titles['es'],$titles['ru'],$sectionStatus);
        if (mysqli_stmt_execute($stmt)) {
            $notice_admin_message = 'Notice Board settings updated successfully.';
        } else {
            $notice_admin_error = 'Could not save settings: ' . mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    } else {
        $notice_admin_error = 'Could not prepare settings query: ' . mysqli_error($conn);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_notice_item'])) {
    $id = (int)($_POST['notice_id'] ?? 0);
    $category = $_POST['notice_category'] ?? 'latest';
    if (!in_array($category, ['latest','exam','admission'], true)) {
        $category = 'latest';
    }
    $titles = [];
    foreach (['en','bn','fr','es','ru'] as $code) {
        $titles[$code] = trim($_POST['notice_title_'.$code] ?? '');
    }
    $date = trim($_POST['notice_date'] ?? '');
    $detailUrl = trim($_POST['notice_detail_url'] ?? 'notice-details.php');
    $sortOrder = max(1, (int)($_POST['notice_sort_order'] ?? 1));
    $status = isset($_POST['notice_status']) ? 'Active' : 'Inactive';

    $dateValid = DateTime::createFromFormat('Y-m-d', $date);
    if ($notice_admin_error === '' && ($titles['en'] === '' || !$dateValid || $dateValid->format('Y-m-d') !== $date)) {
        $notice_admin_error = 'English notice title and a valid notice date are required.';
    }
    if ($notice_admin_error === '' && $detailUrl === '') {
        $detailUrl = 'notice-details.php';
    }

    if ($notice_admin_error === '') {
        if ($id > 0) {
            $sql = "UPDATE notice_board_items SET
              category=?,
              title_en=?,
              title_bn=?,
              title_fr=?,
              title_es=?,
              title_ru=?,
              notice_date=?,
              detail_url=?,
              sort_order=?,
              status=?,
              updated_at=NOW()
              WHERE id=?";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'ssssssssisi',
                    $category,
                    $titles['en'],
                    $titles['bn'],
                    $titles['fr'],
                    $titles['es'],
                    $titles['ru'],
                    $date,
                    $detailUrl,
                    $sortOrder,
                    $status,
                    $id
                );
            }
        } else {
            $sql = "INSERT INTO notice_board_items
            (category,title_en,title_bn,title_fr,title_es,title_ru,notice_date,detail_url,sort_order,status)
            VALUES (?,?,?,?,?,?,?,?,?,?)";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'ssssssssis',
                    $category,
                    $titles['en'],
                    $titles['bn'],
                    $titles['fr'],
                    $titles['es'],
                    $titles['ru'],
                    $date,
                    $detailUrl,
                    $sortOrder,
                    $status
                );
            }
        }
        if (empty($stmt)) {
            $notice_admin_error = 'Could not prepare notice query: ' . mysqli_error($conn);
        }
        else {
            if (mysqli_stmt_execute($stmt)) {
                $notice_admin_message = $id > 0 ? 'Notice updated successfully.' : 'Notice added successfully.';
            } else {
                $notice_admin_error = 'Could not save notice: ' . mysqli_stmt_error($stmt);
            }
            mysqli_stmt_close($stmt);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_notice_status'])) {
    $id = (int)($_POST['notice_id'] ?? 0);
    $newStatus = (($_POST['new_status'] ?? '') === 'Active') ? 'Active' : 'Inactive';
    $stmt = mysqli_prepare($conn, "UPDATE notice_board_items SET status=?,updated_at=NOW() WHERE id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'si', $newStatus, $id);
        if (mysqli_stmt_execute($stmt)) {
            $notice_admin_message = 'Notice status changed to ' . $newStatus . '.';
        } else {
            $notice_admin_error = mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_notice_item'])) {
    $id = (int)($_POST['notice_id'] ?? 0);
    $stmt = mysqli_prepare($conn, "DELETE FROM notice_board_items WHERE id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id);
        if (mysqli_stmt_execute($stmt)) {
            $notice_admin_message = 'Notice deleted successfully.';
        } else {
            $notice_admin_error = mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    }
}

$notice_settings_result = mysqli_query($conn, "SELECT * FROM notice_board_settings WHERE id=1 LIMIT 1");
if ($notice_settings_result && mysqli_num_rows($notice_settings_result)) {
    $notice_admin_settings = mysqli_fetch_assoc($notice_settings_result);
}
$notice_admin_items = [];
$notice_items_result = mysqli_query($conn, "SELECT *
    FROM notice_board_items
    ORDER BY sort_order ASC, notice_date DESC, id DESC");
if ($notice_items_result) {
    while ($notice_row = mysqli_fetch_assoc($notice_items_result)) {
        $notice_admin_items[] = $notice_row;
    }
}

/* TESTIMONIAL ADMIN BACKEND */
mysqli_set_charset($conn, 'utf8mb4');
$testi_admin_message = '';
$testi_admin_error = '';

if (!function_exists('testi_admin_e')) {
    function testi_admin_e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('testi_admin_upload')) {
    function testi_admin_upload($field, $oldPath, &$error, $folder = 'testimonials') {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            return $oldPath;
        }
        $file = $_FILES[$field];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Image upload failed. Please choose the image again.';
            return $oldPath;
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            $error = 'Image must be 5 MB or less.';
            return $oldPath;
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $types = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
        if (!isset($types[$mime])) {
            $error = 'Only JPG, PNG and WEBP images are allowed.';
            return $oldPath;
        }
        $dir = __DIR__ . '/../uploads/' . $folder . '/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $error = 'Could not create uploads/' . $folder . ' directory.';
            return $oldPath;
        }
        $name = 'testimonial_' . bin2hex(random_bytes(8)) . '.' . $types[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
            $error = 'Could not save the selected image.';
            return $oldPath;
        }
        return 'uploads/' . $folder . '/' . $name;
    }
}

$testi_admin_settings = [
    'id'=>1,
    'title_en'=>'Student Feedback',
    'main_image'=>'assets/images/testimonial/testimonial-big.jpg',
    'video_url'=>'https://www.youtube.com/watch?v=7ahgosTZJHg',
    'status'=>'Active'
];
$testi_settings_q = mysqli_query($conn, "SELECT * FROM testimonial_section_settings WHERE id=1 LIMIT 1");
if ($testi_settings_q && mysqli_num_rows($testi_settings_q)) {
    $testi_admin_settings = mysqli_fetch_assoc($testi_settings_q);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_testimonial_settings'])) {
    $langs = ['en','bn','fr','es','ru'];
    $titles = [];
    foreach ($langs as $l) {
        $titles[$l] = trim($_POST['testi_section_title_'.$l] ?? '');
    }
    if ($titles['en'] === '') {
        $testi_admin_error = 'English section title is required.';
    }
    $mainImage = testi_admin_upload('testi_main_image', $testi_admin_settings['main_image'] ?? 'assets/images/testimonial/testimonial-big.jpg', $testi_admin_error);
    $videoUrl = trim($_POST['testi_video_url'] ?? '');
    $sectionStatus = isset($_POST['testi_section_status']) ? 'Active' : 'Inactive';
    if ($testi_admin_error === '') {
        $sql = "INSERT INTO testimonial_section_settings (id,title_en,title_bn,title_fr,title_es,title_ru,main_image,video_url,status) VALUES (1,?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE title_en=VALUES(title_en),title_bn=VALUES(title_bn),title_fr=VALUES(title_fr),title_es=VALUES(title_es),title_ru=VALUES(title_ru),main_image=VALUES(main_image),video_url=VALUES(video_url),status=VALUES(status),updated_at=NOW()";
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param(
                $stmt,
                'ssssssss',
                $titles['en'],
                $titles['bn'],
                $titles['fr'],
                $titles['es'],
                $titles['ru'],
                $mainImage,
                $videoUrl,
                $sectionStatus
            );
            if (mysqli_stmt_execute($stmt)) {
                $testi_admin_message = 'Testimonial section settings saved.';
            } else {
                $testi_admin_error = mysqli_stmt_error($stmt);
            }
            mysqli_stmt_close($stmt);
        } else {
            $testi_admin_error = mysqli_error($conn);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_testimonial_item'])) {
    $id = (int)($_POST['testimonial_id'] ?? 0);
    $langs = ['en','bn','fr','es','ru'];
    $texts = $names = $positions = [];
    foreach ($langs as $l) {
        $texts[$l] = trim($_POST['testimonial_text_'.$l] ?? '');
        $names[$l] = trim($_POST['student_name_'.$l] ?? '');
        $positions[$l] = trim($_POST['student_position_'.$l] ?? '');
    }
    $rating = (float)($_POST['testimonial_rating'] ?? 4.5);
    if ($rating < 0 || $rating > 5) {
        $rating = 4.5;
    }
    $reviewCount = max(0, (int)($_POST['testimonial_review_count'] ?? 0));
    $sortOrder = max(1, (int)($_POST['testimonial_sort_order'] ?? 1));
    $status = isset($_POST['testimonial_status']) ? 'Active' : 'Inactive';
    $oldImage = trim($_POST['old_testimonial_image'] ?? '');
    $authorImage = testi_admin_upload('testimonial_author_image', $oldImage, $testi_admin_error);
    if ($testi_admin_error === '' && ($texts['en'] === '' || $names['en'] === '')) {
        $testi_admin_error = 'English review text and student name are required.';
    }
    if ($testi_admin_error === '') {
        $values = [
            $texts['en'],$texts['bn'],$texts['fr'],$texts['es'],$texts['ru'],
            $names['en'],$names['bn'],$names['fr'],$names['es'],$names['ru'],
            $positions['en'],$positions['bn'],$positions['fr'],$positions['es'],$positions['ru'],
            $authorImage,$rating,$reviewCount,$sortOrder,$status
        ];
        if ($id > 0) {
            $sql = "UPDATE testimonial_items
                SET testimonial_text_en=?,testimonial_text_bn=?,testimonial_text_fr=?,testimonial_text_es=?,testimonial_text_ru=?,student_name_en=?,student_name_bn=?,student_name_fr=?,student_name_es=?,student_name_ru=?,student_position_en=?,student_position_bn=?,student_position_fr=?,student_position_es=?,student_position_ru=?,author_image=?,rating=?,review_count=?,sort_order=?,status=?,updated_at=NOW()
                WHERE id=?";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssssssssssssssssdiisi',
                    $values[0],$values[1],$values[2],$values[3],$values[4],
                    $values[5],$values[6],$values[7],$values[8],$values[9],
                    $values[10],$values[11],$values[12],$values[13],$values[14],
                    $values[15],$values[16],$values[17],$values[18],$values[19],$id
                );
            }
        } else {
            $sql = "INSERT INTO testimonial_items (testimonial_text_en,testimonial_text_bn,testimonial_text_fr,testimonial_text_es,testimonial_text_ru,student_name_en,student_name_bn,student_name_fr,student_name_es,student_name_ru,student_position_en,student_position_bn,student_position_fr,student_position_es,student_position_ru,author_image,rating,review_count,sort_order,status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) mysqli_stmt_bind_param($stmt, 'ssssssssssssssssdiis',
                $values[0],$values[1],$values[2],$values[3],$values[4],
                $values[5],$values[6],$values[7],$values[8],$values[9],
                $values[10],$values[11],$values[12],$values[13],$values[14],
                $values[15],$values[16],$values[17],$values[18],$values[19]
            );
        }
        if (empty($stmt)) {
            $testi_admin_error = mysqli_error($conn);
        }
        else {
            if (mysqli_stmt_execute($stmt)) {
                $testi_admin_message = $id ? 'Testimonial updated successfully.' : 'Testimonial added successfully.';
            } else {
                $testi_admin_error = mysqli_stmt_error($stmt);
            }
            mysqli_stmt_close($stmt);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_testimonial_status'])) {
    $id = (int)($_POST['testimonial_id'] ?? 0);
    $newStatus = (($_POST['new_status'] ?? '') === 'Active') ? 'Active' : 'Inactive';
    $stmt = mysqli_prepare($conn, "UPDATE testimonial_items SET status=?,updated_at=NOW() WHERE id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'si', $newStatus, $id);
        if (mysqli_stmt_execute($stmt)) {
            $testi_admin_message = 'Testimonial status changed to '.$newStatus.'.';
        } else {
            $testi_admin_error = mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_testimonial_item'])) {
    $id = (int)($_POST['testimonial_id'] ?? 0);
    $stmt = mysqli_prepare($conn, "DELETE FROM testimonial_items WHERE id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id);
        if (mysqli_stmt_execute($stmt)) {
            $testi_admin_message = 'Testimonial deleted.';
        } else {
            $testi_admin_error = mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    }
}

$testi_settings_q = mysqli_query($conn, "SELECT * FROM testimonial_section_settings WHERE id=1 LIMIT 1");
if ($testi_settings_q && mysqli_num_rows($testi_settings_q)) {
    $testi_admin_settings = mysqli_fetch_assoc($testi_settings_q);
}
$testi_admin_items = [];
$testi_items_q = mysqli_query($conn, "SELECT * FROM testimonial_items ORDER BY sort_order ASC,id ASC");
if ($testi_items_q) {
    while ($testi_row = mysqli_fetch_assoc($testi_items_q)) {
        $testi_admin_items[] = $testi_row;
    }
}

/* BLOG ADMIN BACKEND BLOCK */
mysqli_set_charset($conn, 'utf8mb4');

$blog_admin_message = '';
$blog_admin_error = '';

if (!function_exists('blog_admin_e')) {
    function blog_admin_e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$blog_admin_langs = ['en'=>'English', 'bn'=>'বাংলা', 'fr'=>'Français', 'es'=>'Español', 'ru'=>'Русский'];

$blog_admin_settings = [
    'id'=>1,
    'title_en'=>'Latest From Our Blogs',
    'title_bn'=>'আমাদের ব্লগ থেকে সর্বশেষ',
    'title_fr'=>'Derniers articles du blog',
    'title_es'=>'Últimas publicaciones del blog',
    'title_ru'=>'Последние записи блога',
    'description_en'=>'',
    'description_bn'=>'',
    'description_fr'=>'',
    'description_es'=>'',
    'description_ru'=>'',
    'view_all_text_en'=>'View All',
    'view_all_text_bn'=>'সব দেখুন',
    'view_all_text_fr'=>'Voir tout',
    'view_all_text_es'=>'Ver todo',
    'view_all_text_ru'=>'Посмотреть все',
    'view_all_url'=>'blog.php',
    'status'=>'Active'
];

$blog_settings_result = mysqli_query($conn, "SELECT * FROM blog_section_settings WHERE id=1 LIMIT 1");
if ($blog_settings_result && mysqli_num_rows($blog_settings_result)) {
    $blog_admin_settings = mysqli_fetch_assoc($blog_settings_result);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_blog_settings'])) {
    $values = [];
    foreach (['en','bn','fr','es','ru'] as $code) {
        $values['title_'.$code] = trim($_POST['blog_section_title_'.$code] ?? '');
        $values['description_'.$code] = trim($_POST['blog_section_description_'.$code] ?? '');
        $values['view_all_text_'.$code] = trim($_POST['blog_view_all_text_'.$code] ?? '');
    }
    $viewAllUrl = trim($_POST['blog_view_all_url'] ?? 'blog.php');
    $sectionStatus = isset($_POST['blog_section_status']) ? 'Active' : 'Inactive';

    if ($values['title_en'] === '' || $viewAllUrl === '') {
        $blog_admin_error = 'English section title and View All URL are required.';
    } else {
        $sql = "INSERT INTO blog_section_settings
            (id,title_en,title_bn,title_fr,title_es,title_ru,
             description_en,description_bn,description_fr,description_es,description_ru,
             view_all_text_en,view_all_text_bn,view_all_text_fr,view_all_text_es,view_all_text_ru,
             view_all_url,status)
            VALUES (1,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE
             title_en=VALUES(title_en),title_bn=VALUES(title_bn),title_fr=VALUES(title_fr),title_es=VALUES(title_es),title_ru=VALUES(title_ru),
             description_en=VALUES(description_en),description_bn=VALUES(description_bn),description_fr=VALUES(description_fr),description_es=VALUES(description_es),description_ru=VALUES(description_ru),
             view_all_text_en=VALUES(view_all_text_en),view_all_text_bn=VALUES(view_all_text_bn),view_all_text_fr=VALUES(view_all_text_fr),view_all_text_es=VALUES(view_all_text_es),view_all_text_ru=VALUES(view_all_text_ru),
             view_all_url=VALUES(view_all_url),status=VALUES(status),updated_at=NOW()";
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, str_repeat('s', 17),
                $values['title_en'],$values['title_bn'],$values['title_fr'],$values['title_es'],$values['title_ru'],
                $values['description_en'],$values['description_bn'],$values['description_fr'],$values['description_es'],$values['description_ru'],
                $values['view_all_text_en'],$values['view_all_text_bn'],$values['view_all_text_fr'],$values['view_all_text_es'],$values['view_all_text_ru'],
                $viewAllUrl,$sectionStatus
            );
            if (mysqli_stmt_execute($stmt)) {
                $blog_admin_message = 'Blog section settings updated successfully.';
            } else {
                $blog_admin_error = 'Could not save section settings: ' . mysqli_stmt_error($stmt);
            }
            mysqli_stmt_close($stmt);
        } else {
            $blog_admin_error = 'Could not prepare settings query: ' . mysqli_error($conn);
        }
    }
}

/* Settings may have just been saved: read them again. */
$blog_settings_result = mysqli_query($conn, "SELECT * FROM blog_section_settings WHERE id=1 LIMIT 1");
if ($blog_settings_result && mysqli_num_rows($blog_settings_result)) {
    $blog_admin_settings = mysqli_fetch_assoc($blog_settings_result);
}

/* POSTS ON THE HOME PAGE */
$blog_admin_home_posts = [];
$blog_admin_active_total = 0;
$blog_admin_posts_error = '';

try {
    $countResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM blog_page_posts WHERE status='Active'");
    if ($countResult && ($countRow = mysqli_fetch_assoc($countResult))) {
        $blog_admin_active_total = (int)$countRow['total'];
    }

    $postsResult = mysqli_query(
        $conn,
        "SELECT id, title_en, image, published_at
         FROM blog_page_posts
         WHERE status='Active'
         ORDER BY published_at DESC, id ASC
         LIMIT 4"
    );

    while ($postsResult && ($postRow = mysqli_fetch_assoc($postsResult))) {
        $blog_admin_home_posts[] = $postRow;
    }
} catch (Throwable $e) {
    $blog_admin_posts_error = 'The Blog page table (blog_page_posts) was not found. Import blog_page.sql first.';
}

mysqli_set_charset($conn, 'utf8mb4');

$brand_admin_message = '';
$brand_admin_error = '';

if (!function_exists('brand_admin_e')) {
    function brand_admin_e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('brand_admin_upload')) {
    function brand_admin_upload($field, $oldPath, &$error) {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            return $oldPath;
        }

        $file = $_FILES[$field];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Logo upload failed.';
            return $oldPath;
        }
        if ($file['size'] > 3 * 1024 * 1024) {
            $error = 'Logo size must be 3 MB or less.';
            return $oldPath;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        if (isset($allowed[$mime])) {
            $extension = $allowed[$mime];
        } elseif (
            strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) === 'svg' &&
                in_array($mime, ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain'], true)
        ) {
            $svg = file_get_contents($file['tmp_name']);
            if ($svg === false || preg_match('/<\s*(script|foreignObject)\b|\bon[a-z]+\s*=|javascript\s*:|<!DOCTYPE|<!ENTITY/i', $svg)) {
                $error = 'Unsafe SVG file detected.';
                return $oldPath;
            }
            $extension = 'svg';
        } else {
            $error = 'Only SVG, PNG, JPG and WEBP files are allowed.';
            return $oldPath;
        }

        $uploadDirectory = dirname(__DIR__) . '/uploads/brand/';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true)) {
            $error = 'Could not create uploads/brand directory.';
            return $oldPath;
        }

        $fileName = 'brand_' . bin2hex(random_bytes(8)) . '.' . $extension;
        if (!move_uploaded_file($file['tmp_name'], $uploadDirectory . $fileName)) {
            $error = 'Could not save the logo file.';
            return $oldPath;
        }

        return 'uploads/brand/' . $fileName;
    }
}

/* Add or update logo */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_brand_slider'])) {
    $id = (int)($_POST['brand_id'] ?? 0);
    $websiteUrl = trim($_POST['website_url'] ?? '');
    $sortOrder = max(0, (int)($_POST['sort_order'] ?? 1));
    $status = isset($_POST['brand_status']) ? 'Active' : 'Inactive';
    $oldLogo = '';

    if ($id > 0) {
        $stmt = mysqli_prepare($conn, "SELECT logo_image FROM homepage_brand_slider WHERE id = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $existing = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);
            if (!$existing) {
                $brand_admin_error = 'Brand logo record not found.';
            } else {
                $oldLogo = $existing['logo_image'];
            }
        } else {
            $brand_admin_error = 'Could not load the existing logo.';
        }
    }

    $logoPath = brand_admin_upload('logo_image', $oldLogo, $brand_admin_error);

    if ($brand_admin_error === '') {
        if ($logoPath === '') {
            $brand_admin_error = 'Please choose a logo image.';
        } elseif ($id > 0) {
            $stmt = mysqli_prepare($conn, "UPDATE homepage_brand_slider
                SET logo_image = ?, website_url = ?, sort_order = ?, status = ?
                WHERE id = ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssisi', $logoPath, $websiteUrl, $sortOrder, $status, $id);
                if (mysqli_stmt_execute($stmt)) {
                    $brand_admin_message = 'Brand logo updated successfully.';
                } else {
                    $brand_admin_error = 'Could not update the brand logo.';
                }
                mysqli_stmt_close($stmt);
            } else {
                $brand_admin_error = 'Could not prepare the update query.';
            }
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO homepage_brand_slider (logo_image, website_url, sort_order, status)
                VALUES (?, ?, ?, ?)");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssis', $logoPath, $websiteUrl, $sortOrder, $status);
                if (mysqli_stmt_execute($stmt)) {
                    $brand_admin_message = 'Brand logo added successfully.';
                } else {
                    $brand_admin_error = 'Could not add the brand logo.';
                }
                mysqli_stmt_close($stmt);
            } else {
                $brand_admin_error = 'Could not prepare the insert query.';
            }
        }
    }
}

/* Toggle Active / Inactive */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_brand_status'])) {
    $id = (int)($_POST['brand_id'] ?? 0);
    $newStatus = (($_POST['new_status'] ?? '') === 'Active') ? 'Active' : 'Inactive';
    $stmt = mysqli_prepare($conn, "UPDATE homepage_brand_slider SET status = ? WHERE id = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'si', $newStatus, $id);
        if (mysqli_stmt_execute($stmt)) {
            $brand_admin_message = 'Brand status updated.';
        } else {
            $brand_admin_error = 'Could not update brand status.';
        }
        mysqli_stmt_close($stmt);
    }
}

/* Delete logo record */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_brand_slider'])) {
    $id = (int)($_POST['brand_id'] ?? 0);
    $stmt = mysqli_prepare($conn, "DELETE FROM homepage_brand_slider WHERE id = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id);
        if (mysqli_stmt_execute($stmt)) {
            $brand_admin_message = 'Brand logo deleted.';
        } else {
            $brand_admin_error = 'Could not delete the brand logo.';
        }
        mysqli_stmt_close($stmt);
    }
}

/* Load edit record and existing logos */
$brand_admin_edit = null;
if (isset($_GET['edit_brand'])) {
    $id = (int)$_GET['edit_brand'];
    $stmt = mysqli_prepare($conn, "SELECT * FROM homepage_brand_slider WHERE id = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $brand_admin_edit = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
    }
}

$brand_admin_items = [];
$result = mysqli_query($conn, "SELECT * FROM homepage_brand_slider ORDER BY sort_order ASC, id ASC");
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $brand_admin_items[] = $row;
    }
}

    ?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
<title>Home Page &middot; Admin Panel</title>
<link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
<link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
<link rel="stylesheet" href="css/style.css">
<link rel="shortcut icon" href="images/fav.png" />
<link rel="stylesheet" href="assets/css/all.min.css">
<link rel="stylesheet" href="css/bootstrap.min.css">
<link rel="stylesheet" href="css/web-home-modern.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
</head>
<body class="wh-body">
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

        <div class="main-panel wh">
            <div class="content-wrapper">
                <div class="wh-page">
                    <?php
                    $whCount = function ($v) { return is_array($v) ? count($v) : 0; };
                    $whApps = isset($applications) && is_array($applications) ? $applications : [];
                    $whNewApps = count(array_filter($whApps, function ($a) { return in_array(strtolower((string)($a['status'] ?? '')), ['new', 'pending'], true); }));
                    ?>
                    <header class="wh-head">
                        <div>
                            <nav class="wh-crumbs" aria-label="Breadcrumb">
                                <a href="index.php">
                                    <i class="fa-solid fa-house"></i> Dashboard
                                </a>
                                <i class="fa-solid fa-chevron-right"></i>
                                <strong>Home Page</strong>
                            </nav>
                            <h1 class="wh-h1">Home Page</h1>
                            <p class="wh-sub">Everything on the website's home page: hero slider, texts, programs, scholarship, research, alumni, notices, testimonials, blog and brands.</p>
                        </div>

                        <a class="wh-view" href="../index.php" target="_blank" rel="noopener">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> View Home Page
                        </a>
                    </header>

                    <div class="wh-hero">
                        <div class="wh-stats">
                            <div class="wh-stat">
                                <i class="fa-solid fa-sliders"></i>
                                <div>
                                    <b><?= (int)$whCount($slides ?? null) ?></b>
                                    <span>Hero slides</span>
                                </div>
                            </div>

                            <div class="wh-stat">
                                <i class="fa-solid fa-file-lines"></i>
                                <div>
                                    <b><?= count($whApps) ?></b>
                                    <span>Student applications</span>
                                </div>
                            </div>

                            <div class="wh-stat">
                                <i class="fa-solid fa-bell"></i>
                                <div>
                                    <b><?= (int)$whNewApps ?></b>
                                    <span>New applications</span>
                                </div>
                            </div>

                            <div class="wh-stat">
                                <i class="fa-solid fa-table-cells-large"></i>
                                <div>
                                    <b>13</b>
                                    <span>Home page sections</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <nav class="wh-nav" aria-label="Sections">
                        <a href="#wh-hero-slider"><span>1</span> Hero Slider</a>
                        <a href="#home-texts"><span>2</span> Home Texts</a>
                        <a href="#wh-decor"><span>2</span> Decor Images</a>
                        <a href="#wh-applications"><span>3</span> Applications</a>
                        <a href="#wh-campus"><span>4</span> Campus Life</a>
                        <a href="#wh-programs"><span>5</span> Programs</a>
                        <a href="#wh-scholarship"><span>6</span> Scholarship</a>
                        <a href="#wh-apply"><span>7</span> Apply Steps</a>
                        <a href="#researchAreaAdmin"><span>8</span> Research</a>
                        <a href="#wh-alumni"><span>9</span> Alumni</a>
                        <a href="#wh-notice"><span>10</span> Notices</a>
                        <a href="#wh-testimonials"><span>11</span> Testimonials</a>
                        <a href="#wh-blog"><span>12</span> Blog</a>
                        <a href="#brandSliderManagement"><span>13</span> Brands</a>
                    </nav>
                    <div id="wh-hero-slider" data-num="1" class="wh-sec card shadow-sm mb-5">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h4 class="mb-0"><i class="fa-solid fa-sliders me-2"></i>Hero Slider CRUD</h4>
                                <button type="button" id="addSlideBtn" class="btn btn-primary" data-toggle="modal" data-target="#slideModal"><i class="fa fa-plus"></i> Add Slide</button>
                            </div>

                            <?php if ($hero_message !== "") { ?>
                                <div class="alert alert-success"><?php echo $hero_message; ?></div>
                            <?php } ?>
                            <?php if (!empty($hero_error)) { ?>
                                <div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo htmlspecialchars($hero_error); ?></div>
                            <?php } ?>
                            <?php if (isset($_GET["hero_msg"]) && $_GET["hero_msg"] === "deleted") { ?>
                                <div class="alert alert-success">Slide deleted successfully.</div>
                            <?php } ?>

                            <?php
                            $heroSlides = (isset($slides) && is_array($slides)) ? $slides : [];
                            $heroLangCodes = ['en', 'bn', 'fr', 'es', 'ru'];
                            $heroGroups = [];
                            foreach ($heroSlides as $hs) {
                                $heroGroups[(int)$hs['sort_order']][] = $hs;
                            }
                            $heroLangOf = [];
                            foreach ($heroGroups as $hg) {
                                usort($hg, function ($a, $b) { return (int)$a['id'] - (int)$b['id']; });
                                $hOk = (count($hg) === 5);
                                if ($hOk) {
                                    $hOk = preg_match('/[\x{0980}-\x{09FF}]/u', (string)$hg[1]['title'] . (string)$hg[1]['description'])
                                        && preg_match('/[\x{0400}-\x{04FF}]/u', (string)$hg[4]['title'] . (string)$hg[4]['description']);
                                }
                                foreach ($hg as $hi => $hs) {
                                    if ($hOk) {
                                        $heroLangOf[$hs['id']] = $heroLangCodes[$hi];
                                        continue;
                                    }
                                    $ht = $hs['title'] . ' ' . $hs['subtitle'] . ' ' . $hs['description'] . ' ' . $hs['button_text'];
                                    if (preg_match('/[\x{0980}-\x{09FF}]/u', $ht)) {
                                        $hl = 'bn';
                                    } elseif (preg_match('/[\x{0400}-\x{04FF}]/u', $ht)) {
                                        $hl = 'ru';
                                    } elseif (preg_match('/[\x{00F1}\x{00BF}\x{00A1}\x{00E1}\x{00ED}\x{00F3}\x{00FA}]|\b(los|las|para|con|nuestros|futuros)\b/iu', $ht)) {
                                        $hl = 'es';
                                    } elseif (preg_match('/[\x{00E0}\x{00E2}\x{00E7}\x{00E9}\x{00E8}\x{00EA}\x{00EB}\x{00EE}\x{00EF}\x{00F4}\x{00FB}\x{00F9}]|\b(les|des|pour|avec|nos|notre|vos)\b/iu', $ht)) {
                                        $hl = 'fr';
                                    } else {
                                        $hl = 'en';
                                    }
                                    $heroLangOf[$hs['id']] = $hl;
                                }
                            }
                            foreach ($heroSlides as $hs) {
                                if (isset($hs['language'])) {
                                    $hlx = strtolower(substr(trim((string)$hs['language']), 0, 2));
                                    if (in_array($hlx, $heroLangCodes, true)) {
                                        $heroLangOf[$hs['id']] = $hlx;
                                    }
                                }
                            }
                            $heroLangCount = ['en' => 0, 'bn' => 0, 'fr' => 0, 'es' => 0, 'ru' => 0];
                            foreach ($heroLangOf as $hl) {
                                if (isset($heroLangCount[$hl])) {
                                    $heroLangCount[$hl]++;
                                }
                            }
                            ?>
                            <div class="hpl-langs hero-langs" role="tablist">
                                <button type="button" class="hpl-lang hero-lang" data-hero-lang="all">
                                    All <span class="cnt"><?php echo count($heroSlides); ?></span>
                                </button>
                                <button type="button" class="hpl-lang hero-lang on" data-hero-lang="en">
                                    English <span class="cnt"><?php echo (int)$heroLangCount['en']; ?></span>
                                </button>
                                <button type="button" class="hpl-lang hero-lang" data-hero-lang="bn">
                                    বাংলা <span class="cnt"><?php echo (int)$heroLangCount['bn']; ?></span>
                                </button>
                                <button type="button" class="hpl-lang hero-lang" data-hero-lang="fr">
                                    Français <span class="cnt"><?php echo (int)$heroLangCount['fr']; ?></span>
                                </button>
                                <button type="button" class="hpl-lang hero-lang" data-hero-lang="es">
                                    Español <span class="cnt"><?php echo (int)$heroLangCount['es']; ?></span>
                                </button>
                                <button type="button" class="hpl-lang hero-lang" data-hero-lang="ru">
                                    Русский <span class="cnt"><?php echo (int)$heroLangCount['ru']; ?></span>
                                </button>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Title</th>
                                            <th>Connect</th>
                                            <th>Order</th>
                                            <th>Status</th>
                                            <th>Updated</th>
                                            <th>Image</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr id="heroLangEmpty" hidden>
                                            <td colspan="8" class="text-center text-muted py-4">No slides in this language yet.</td>
                                        </tr>

                                        <?php if (count($slides) > 0) { ?>
                                            <?php foreach ($slides as $index => $slide) { ?>
                                                <tr data-hero-lang="<?php echo htmlspecialchars($heroLangOf[$slide['id']] ?? 'en'); ?>">
                                                    <td class="hero-n"><?php echo $index + 1; ?></td>
                                                    <td><?php echo nl2br(htmlspecialchars($slide['title'])); ?></td>
                                                    <td><?php echo htmlspecialchars($slide['connect_key']); ?></td>
                                                    <td><?php echo (int)$slide['sort_order']; ?></td>
                                                    <td>
                                                        <span class="wh-pill s-<?php echo strtolower(htmlspecialchars($slide['status'])); ?>">
                                                            <?php echo htmlspecialchars($slide['status']); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($slide['updated_at']); ?></td>
                                                    <td class="hero-img">
                                                        <img class="hero-thumb" src="../<?php echo htmlspecialchars($slide['bg_image']); ?>" alt="">
                                                    </td>
                                                    <td>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-primary edit-slide-btn"
                                                            data-toggle="modal"
                                                            data-target="#slideModal"
                                                            data-id="<?php echo $slide['id']; ?>"
                                                            data-connect="<?php echo htmlspecialchars($slide['connect_key']); ?>"
                                                            data-subtitle="<?php echo htmlspecialchars($slide['subtitle']); ?>"
                                                            data-title="<?php echo htmlspecialchars($slide['title']); ?>"
                                                            data-description="<?php echo htmlspecialchars($slide['description']); ?>"
                                                            data-button_text="<?php echo htmlspecialchars($slide['button_text']); ?>"
                                                            data-button_link="<?php echo htmlspecialchars($slide['button_link']); ?>"
                                                            data-bg_image="<?php echo htmlspecialchars($slide['bg_image']); ?>"
                                                            data-effect="<?php echo htmlspecialchars($slide['effect']); ?>"
                                                            data-speed="<?php echo (int)$slide['speed']; ?>"
                                                            data-delay="<?php echo (int)$slide['delay_ms']; ?>"
                                                            data-loop="<?php echo (int)$slide['loop_enabled']; ?>"
                                                            data-nav="<?php echo (int)$slide['nav_enabled']; ?>"
                                                            data-order="<?php echo (int)$slide['sort_order']; ?>"
                                                            data-status="<?php echo htmlspecialchars($slide['status']); ?>"
                                                        >
                                                            <i class="fa-solid fa-pen-to-square"></i>
                                                        </button>
                                                        <a
                                                            href="web-home.php?delete_slide=<?php echo $slide['id']; ?>"
                                                            class="btn btn-sm btn-danger"
                                                            onclick="return confirm('Delete this slide?')"
                                                        >
                                                            <i class="fa-solid fa-trash"></i>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php } ?>
                                        <?php } else { ?>
                                            <tr>
                                                <td colspan="8" class="text-center">No slides found.</td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="modal fade" id="slideModal">
                        <div class="modal-dialog modal-xl">
                            <div class="modal-content">
                                <form method="POST" enctype="multipart/form-data">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Save Slide</h5>
                                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                                    </div>

                                    <div class="modal-body">
                                        <input type="hidden" name="slide_id" id="slide_id">
                                        <input type="hidden" name="old_bg_image" id="old_bg_image">

                                        <div class="form-group">
                                            <label>Connect To Section</label>
                                            <select class="form-control" name="connect_key" id="connect_key">
                                                <option value="index#hero">Homepage (Index) - Hero</option>
                                            </select>
                                        </div>

                                        <div class="form-group">
                                            <label>Subtitle</label>
                                            <input type="text" class="form-control" name="subtitle" id="subtitle">
                                        </div>

                                        <div class="form-group">
                                            <label>Main Title</label>
                                            <textarea class="form-control" name="title" id="title"></textarea>
                                        </div>

                                        <div class="form-group">
                                            <label>Description</label>
                                            <textarea class="form-control" name="description" id="description"></textarea>
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group col-md-6">
                                                <label>Button Text</label>
                                                <input type="text" class="form-control" name="button_text" id="button_text">
                                            </div>
                                            <div class="form-group col-md-6">
                                                <label>Button Link</label>
                                                <input type="text" class="form-control" name="button_link" id="button_link">
                                            </div>
                                        </div>

                                        <div class="form-group">
                                            <label>Upload Background Image</label>
                                            <input type="file" name="bg_image" class="form-control">
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group col-md-4">
                                                <label>Effect</label>
                                                <select class="form-control" name="effect" id="effect">
                                                    <option value="fade">fade</option>
                                                    <option value="slide">slide</option>
                                                </select>
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>Speed (ms)</label>
                                                <input type="number" class="form-control" name="speed" id="speed" value="1000">
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>Autoplay Delay (ms)</label>
                                                <input type="number" class="form-control" name="delay_ms" id="delay_ms" value="7000">
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group col-md-4">
                                                <label>Loop</label>
                                                <select class="form-control" name="loop_enabled" id="loop_enabled">
                                                    <option value="0">false</option>
                                                    <option value="1">true</option>
                                                </select>
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>Navigation</label>
                                                <select class="form-control" name="nav_enabled" id="nav_enabled">
                                                    <option value="1">true</option>
                                                    <option value="0">false</option>
                                                </select>
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>Order</label>
                                                <input type="number" class="form-control" name="sort_order" id="sort_order" value="1">
                                            </div>
                                        </div>

                                        <div class="form-group">
                                            <label>Status</label>
                                            <select class="form-control" name="status" id="status">
                                                <option value="Active">Active</option>
                                                <option value="Inactive">Inactive</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="modal-footer">
                                        <button class="btn btn-secondary" data-dismiss="modal" type="button"><i class="fa-solid fa-xmark"></i> Cancel</button>
                                        <button class="btn btn-primary" type="submit" name="save_slide"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- HOME PAGE TEXTS -->
                    <div id="home-texts" data-num="2" class="wh-sec card shadow-sm mb-5">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap" style="gap:10px">
                                <div>
                                    <h4 class="mb-1">
                                        <i class="fa-solid fa-language me-2"></i>Home Page Texts
                                    </h4>
                                    <small class="text-muted">Application form picture, form placeholders and messages, section headings and notice tabs. The menu is not changed here. The newsletter box is in Subscribers.</small>
                                </div>
                            </div>

                            <?php if ($hplFlash): ?>
                                <div class="alert <?= $hplFlash[0] === 'ok' ? 'alert-success' : 'alert-danger' ?>">
                                    <?= hpl_e($hplFlash[1]) ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!$hplReady): ?>
                                <div class="alert alert-warning mb-0">
                                    Run <b>nexora_home_texts.sql</b> in phpMyAdmin first.
                                </div>
                            <?php else: ?>
                                <form method="POST" enctype="multipart/form-data" id="hplForm">
                                    <input type="hidden" name="hpl_csrf" value="<?= hpl_e($_SESSION['hpl_csrf']) ?>">
                                    <input type="hidden" name="hpl_image_default" value="0" id="hplImageDefault">

                                    <div class="hpl-grid">
                                        <div>
                                            <label class="hpl-label">Picture above the application form</label>
                                            <div class="wh-frame">
                                                <div class="wh-frame-img">
                                                    <img src="../<?= hpl_e($hplImageNow) ?>" id="hplPreview" class="hpl-preview" alt="">
                                                    <span class="wh-frame-tag">
                                                        <i class="fa-regular fa-image"></i> Current picture
                                                    </span>
                                                </div>
                                                <div class="wh-frame-bar">
                                                    <div class="d-flex" style="gap:8px">
                                                        <label class="btn btn-outline-secondary btn-sm mb-0">
                                                            <i class="fa-solid fa-upload me-1"></i> Choose picture
                                                            <input type="file" name="hpl_image" id="hplImage" accept="image/jpeg,image/png,image/webp" hidden>
                                                        </label>
                                                        <button type="button" class="btn btn-light btn-sm" id="hplImageReset">
                                                            <i class="fa-solid fa-rotate-left me-1"></i> Default
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <small class="text-muted d-block mt-1">JPG, PNG or WEBP, up to 5 MB.</small>
                                        </div>

                                        <div style="min-width:0">
                                            <div class="hpl-tabs">
                                                <?php foreach ($HPL_GROUPS as $gk => $gn): ?>
                                                    <button type="button" class="hpl-tab<?= $gk === 'apply' ? ' on' : '' ?>" data-hpl-group="<?= $gk ?>">
                                                        <?= hpl_e($gn) ?>
                                                    </button>
                                                <?php endforeach; ?>
                                            </div>

                                            <div class="hpl-langs" role="tablist">
                                                <button type="button" class="hpl-lang on" data-hpl-lang="en">English</button>
                                                <button type="button" class="hpl-lang" data-hpl-lang="bn">Bengali</button>
                                                <button type="button" class="hpl-lang" data-hpl-lang="fr">French</button>
                                                <button type="button" class="hpl-lang" data-hpl-lang="es">Spanish</button>
                                                <button type="button" class="hpl-lang" data-hpl-lang="ru">Russian</button>
                                            </div>

                                            <div class="table-responsive hpl-wrap">
                                                <table class="table table-sm hpl-table mb-0" data-lang="en">
                                                    <thead>
                                                        <tr>
                                                            <th style="width:150px">Text</th>
                                                            <?php foreach ($HPL_LANGS as $ln): ?>
                                                                <th><?= hpl_e($ln) ?></th>
                                                            <?php endforeach; ?>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($hplLabels as $r): ?>
                                                            <tr data-hpl-row="<?= hpl_e($r['grp']) ?>" <?= $r['grp'] === 'apply' ? '' : 'hidden' ?>>
                                                                <td>
                                                                    <b style="font-size:13px">
                                                                        <?= hpl_e(ucfirst(str_replace(['ph_', 'msg_', 'tab_', '_'], ['Placeholder: ', 'Message: ', 'Tab: ', ' '], $r['label_key']))) ?>
                                                                    </b>
                                                                </td>
                                                                <?php foreach ($HPL_LANGS as $lc => $ln): ?>
                                                                    <td>
                                                                        <textarea
                                                                            name="hpl[<?= hpl_e($r['label_key']) ?>][<?= $lc ?>]"
                                                                            rows="1"
                                                                            <?= $lc === 'en' ? ' required' : '' ?>
                                                                        ><?= hpl_e($r['text_' . $lc]) ?></textarea>
                                                                    </td>
                                                                <?php endforeach; ?>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>

                                            <small class="text-muted d-block mt-2">English is required. An empty translation shows the English text.</small>
                                        </div>
                                    </div>

                                    <div class="text-end mt-3">
                                        <button type="submit" name="hpl_save" class="btn btn-primary">
                                            <i class="fa-regular fa-floppy-disk me-1"></i> Save home page texts
                                        </button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- BACKGROUND DECOR IMAGES -->
                    <div id="wh-decor" data-num="2" class="wh-sec card shadow-sm mb-5">
                        <div class="card-body">
                            <div class="mb-3">
                                <h4 class="mb-1">
                                    <i class="fa-solid fa-shapes me-2"></i>Background Decor Images
                                </h4>
                                <small class="text-muted">Soft shapes behind the Apply Now form, the line behind Campus History, and the Testimonial quote and video play icons, and the Campus Life play button (circle + arrow). Files are saved in <b>uploads/decor/</b>. Untick Show to hide one.</small>
                            </div>

                            <?php if ($decorFlash): ?>
                                <div class="alert <?= $decorFlash[0] === 'ok' ? 'alert-success' : 'alert-danger' ?>">
                                    <?= hpl_e($decorFlash[1]) ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!$decorReady): ?>
                                <div class="alert alert-warning mb-0">
                                    Run <b>nexora_decor_images.sql</b> in phpMyAdmin first.
                                </div>
                            <?php else: ?>
                                <form method="POST" enctype="multipart/form-data" id="decorForm">
                                    <input type="hidden" name="hpl_csrf" value="<?= hpl_e($_SESSION['hpl_csrf']) ?>">

                                    <div class="row">
                                        <?php
                                        foreach ($DECOR_SLOTS as $dKey => $dInfo):
                                            $dRow = $decorRows[$dKey] ?? null;
                                            $dImg = ($dRow && trim((string)$dRow['image']) !== '') ? $dRow['image'] : $dInfo[1];
                                            $dOn  = !$dRow || ($dRow['status'] ?? 'Active') === 'Active';
                                        ?>
                                            <div class="col-md-6 col-lg-4 mb-3">
                                                <div class="border rounded p-2 h-100">
                                                    <b style="font-size:13px"><?= hpl_e($dInfo[0]) ?></b>

                                                    <div
                                                        class="d-flex align-items-center justify-content-center mt-2 mb-2 rounded"
                                                        style="height:150px;background:repeating-conic-gradient(#eef0f4 0% 25%,#fff 0% 50%) 50%/16px 16px;overflow:hidden"
                                                    >
                                                        <img
                                                            src="../<?= hpl_e($dImg) ?>?v=<?= (int)@filemtime(dirname(__DIR__) . '/' . $dImg) ?>"
                                                            data-decor-preview="<?= hpl_e($dKey) ?>"
                                                            alt=""
                                                            style="max-width:100%;max-height:100%"
                                                        >
                                                    </div>

                                                    <div class="d-flex flex-wrap align-items-center" style="gap:8px">
                                                        <label class="btn btn-outline-secondary btn-sm mb-0">
                                                            <i class="fa-solid fa-upload me-1"></i> Choose
                                                            <input
                                                                type="file"
                                                                name="decor_file[<?= hpl_e($dKey) ?>]"
                                                                data-decor-file="<?= hpl_e($dKey) ?>"
                                                                accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg"
                                                                hidden
                                                            >
                                                        </label>

                                                        <button
                                                            type="button"
                                                            class="btn btn-light btn-sm"
                                                            data-decor-reset="<?= hpl_e($dKey) ?>"
                                                        >
                                                            <i class="fa-solid fa-rotate-left me-1"></i> Default
                                                        </button>

                                                        <label class="mb-0" style="font-size:13px">
                                                            <input
                                                                type="checkbox"
                                                                name="decor_on[<?= hpl_e($dKey) ?>]"
                                                                value="1"
                                                                <?= $dOn ? 'checked' : '' ?>
                                                            > Show
                                                        </label>
                                                    </div>

                                                    <input
                                                        type="hidden"
                                                        name="decor_default[<?= hpl_e($dKey) ?>]"
                                                        value="0"
                                                        data-decor-default="<?= hpl_e($dKey) ?>"
                                                    >

                                                    <small class="text-muted d-block mt-1"><?= hpl_e($dInfo[3]) ?>, up to 2 MB.</small>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <div class="text-end">
                                        <button type="submit" name="decor_save" class="btn btn-primary">
                                            <i class="fa-regular fa-floppy-disk me-1"></i> Save decor images
                                        </button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div id="wh-applications" data-num="3" class="wh-sec card shadow-sm">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h3 class="mb-0"><i class="fa-solid fa-file-lines me-2"></i>Student Applications</h3>
                            </div>

                            <?php if ($app_message !== "") { ?>
                                <div class="alert alert-success"><?php echo $app_message; ?></div>
                            <?php } ?>
                            <?php if (isset($_GET["app_msg"]) && $_GET["app_msg"] === "deleted") { ?>
                                <div class="alert alert-success">Application deleted successfully.</div>
                            <?php } ?>

                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Applicant</th>
                                            <th>Contact</th>
                                            <th>Location</th>
                                            <th>Zip Code</th>
                                            <th>Subject</th>
                                            <th>Apply Date</th>
                                            <th>Status</th>
                                            <th>Updated</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (count($applications) > 0) { ?>
                                            <?php foreach ($applications as $index => $app) { ?>
                                                <tr>
                                                    <td><?php echo $index + 1; ?></td>
                                                    <td><?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?><br><small><?php echo htmlspecialchars($app['email']); ?></small></td>
                                                    <td><?php echo htmlspecialchars($app['email']); ?><br><small><?php echo htmlspecialchars($app['phone']); ?></small></td>
                                                    <td><?php echo htmlspecialchars($app['city'] . ', ' . $app['country']); ?><br><small><?php echo htmlspecialchars($app['address']); ?></small></td>
                                                    <td><?php echo htmlspecialchars($app['zip_code']); ?></td>
                                                    <td><?php echo htmlspecialchars($app['subject']); ?></td>
                                                    <td><?php echo htmlspecialchars($app['apply_date']); ?></td>
                                                    <td><span class="wh-pill s-<?php echo htmlspecialchars(strtolower(preg_replace('/\s+/', '-', (string)$app['status']))); ?>"><?php echo htmlspecialchars($app['status']); ?></span></td>
                                                    <td><?php echo htmlspecialchars($app['updated_at']); ?></td>
                                                    <td>
                                                        <button
                                                            class="btn btn-sm btn-primary app-view-btn"
                                                            data-toggle="modal"
                                                            data-target="#viewModal"
                                                            data-id="<?php echo $app['id']; ?>"
                                                            data-name="<?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?>"
                                                            data-email="<?php echo htmlspecialchars($app['email']); ?>"
                                                            data-phone="<?php echo htmlspecialchars($app['phone']); ?>"
                                                            data-location="<?php echo htmlspecialchars($app['city'] . ', ' . $app['country']); ?>"
                                                            data-address="<?php echo htmlspecialchars($app['address']); ?>"
                                                            data-zip="<?php echo htmlspecialchars($app['zip_code']); ?>"
                                                            data-subject="<?php echo htmlspecialchars($app['subject']); ?>"
                                                            data-apply_date="<?php echo htmlspecialchars($app['apply_date']); ?>"
                                                            data-status="<?php echo htmlspecialchars($app['status']); ?>"
                                                            data-message="<?php echo htmlspecialchars($app['message']); ?>">
                                                            <i class="fa-solid fa-eye"></i>
                                                        </button>
                                                        <a href="web-home.php?delete_application=<?php echo $app['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this application?')">
                                                            <i class="fa-solid fa-trash"></i>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php } ?>
                                        <?php } else { ?>
                                            <tr><td colspan="10" class="text-center">No applications found.</td></tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="modal fade" id="viewModal" tabindex="-1">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <form method="POST">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Application Details</h5>
                                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                                    </div>

                                    <div class="modal-body">
                                        <input type="hidden" name="application_id" id="application_id">

                                        <p><strong>Applicant:</strong> <span id="v_name"></span></p>
                                        <p><strong>Email:</strong> <span id="v_email"></span></p>
                                        <p><strong>Phone:</strong> <span id="v_phone"></span></p>
                                        <p><strong>Location:</strong> <span id="v_location"></span></p>
                                        <p><strong>Address:</strong> <span id="v_address"></span></p>
                                        <p><strong>Zip Code:</strong> <span id="v_zip"></span></p>
                                        <p><strong>Subject:</strong> <span id="v_subject"></span></p>
                                        <p><strong>Apply Date:</strong> <span id="v_apply_date"></span></p>
                                        <p><strong>Message:</strong> <span id="v_message"></span></p>

                                        <div class="form-group">
                                            <label>Update Status</label>
                                            <select name="application_status" id="application_status" class="form-control">
                                                <option value="New">New</option>
                                                <option value="Reviewed">Reviewed</option>
                                                <option value="Approved">Approved</option>
                                                <option value="Rejected">Rejected</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="modal-footer">
                                        <button class="btn btn-light" type="button" data-dismiss="modal">Close</button>
                                        <button class="btn btn-danger" type="submit" name="update_application_status">Update Status</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                </div>

            </div>

            <div class="container mt-4 mb-5">
                <div id="wh-campus" data-num="4" class="wh-sec card shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
                            <h4 class="mb-0"><i class="fa-solid fa-building-columns me-2"></i>Campus Life Section</h4>
                            <?php if (!empty($campus_admin)): ?>
                                <span class="badge <?= ($campus_admin['status'] ?? '')==='Active'?'bg-success':'bg-secondary'; ?>" id="campusHeaderStatus"><?= htmlspecialchars($campus_admin['status']); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($campus_message)): ?><div class="alert alert-info"><?= htmlspecialchars($campus_message); ?></div><?php endif; ?>

                        <form method="POST" enctype="multipart/form-data" id="campusLifeForm">
                            <div class="campus-lang-tabs" role="tablist">
                                <?php foreach (['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $code=>$label): ?>
                                    <button type="button" class="campus-lang-tab <?= $code==='en'?'active':''; ?>" data-campus-tab="<?= $code; ?>"><?= $label; ?></button>
                                <?php endforeach; ?>
                            </div>

                            <?php foreach (['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $code=>$label):
                                $titleKey='title_'.$code;
                                $descKey='description_'.$code;
                                $buttonKey='button_text_'.$code; ?>
                                <div class="campus-lang-pane <?= $code==='en'?'active':''; ?>" data-campus-pane="<?= $code; ?>">
                                    <div class="form-group mb-3">
                                        <label>Section title (<?= $label; ?>)</label>
                                        <input class="form-control" name="<?= $titleKey; ?>" required value="<?= htmlspecialchars($campus_admin[$titleKey] ?? ''); ?>">
                                    </div>
                                    <div class="form-group mb-3">
                                        <label>Description (<?= $label; ?>)</label>
                                        <textarea class="form-control" rows="5" name="<?= $descKey; ?>" required><?= htmlspecialchars($campus_admin[$descKey] ?? ''); ?></textarea>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label>Button text (<?= $label; ?>)</label>
                                        <input class="form-control" name="<?= $buttonKey; ?>" value="<?= htmlspecialchars($campus_admin[$buttonKey] ?? ''); ?>">
                                    </div>
                                </div>
                            <?php endforeach; ?>

                            <hr>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="campusImageFile">Choose Campus Image</label>
                                    <input type="file" class="form-control" name="campus_image" id="campusImageFile" accept="image/jpeg,image/png,image/webp,image/gif">
                                    <small class="text-muted">JPG, PNG, WEBP or GIF. Maximum 5 MB. Leave empty to keep the current image.</small>
                                    <img
                                        id="campusImagePreview"
                                        class="campus-image-preview"
                                        src="../<?= htmlspecialchars($campus_admin['image_path'] ?? 'assets/images/feature/campus-2.jpg'); ?>"
                                        data-original-src="../<?= htmlspecialchars($campus_admin['image_path'] ?? 'assets/images/feature/campus-2.jpg'); ?>"
                                        alt="Campus image preview">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label>YouTube video URL</label>
                                    <input class="form-control" name="video_url" required value="<?= htmlspecialchars($campus_admin['video_url'] ?? 'https://www.youtube.com/watch?v=Uwq1uiuM_9w'); ?>">
                                    <label class="mt-3">Read More link</label>
                                    <input class="form-control" name="button_link" required value="<?= htmlspecialchars($campus_admin['button_link'] ?? 'campus-life.php'); ?>">

                                    <div class="campus-status-line">
                                        <label class="campus-status-switch" for="campusStatus">
                                            <input type="checkbox" id="campusStatus" name="campus_status" value="1" <?= (($campus_admin['status'] ?? 'Active')==='Active')?'checked':''; ?>>
                                            <span class="campus-status-slider"></span>
                                        </label>
                                        <strong>Section Status</strong>
                                        <span id="campusStatusText" class="badge <?= (($campus_admin['status'] ?? 'Active')==='Active')?'bg-success':'bg-secondary'; ?>"><?= htmlspecialchars($campus_admin['status'] ?? 'Active'); ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <button type="submit" name="save_campus_section" class="btn btn-primary"><i class="fa-solid fa-pen-to-square me-1"></i> Update</button>
                                <button type="reset" class="btn btn-light" id="campusCancelBtn"><i class="fa-solid fa-ban me-1"></i> Cancel</button>
                            </div>
                        </form>

                        <?php if (!empty($campus_admin)): ?>
                            <div class="d-flex flex-wrap gap-2 mt-3 border-top pt-3">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="new_status" value="<?= $campus_admin['status']==='Active'?'Inactive':'Active'; ?>">
                                    <button type="submit" name="toggle_campus_status" class="btn btn-warning" onclick="return confirm('Change Campus Life section status?')">
                                        <i class="fa-solid fa-power-off me-1"></i> <?= $campus_admin['status']==='Active'?'Deactivate':'Activate'; ?>
                                    </button>
                                </form>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Permanently delete this Campus Life section?')">
                                    <button type="submit" name="delete_campus_section" class="btn btn-danger"><i class="fa-solid fa-trash me-1"></i> Delete</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- PROGRAM SECTION ADMIN UI -->
            <div class="container mt-4 mb-5">
                <div id="wh-programs" data-num="5" class="wh-sec card shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
                            <h4 class="mb-0"><i class="fa-solid fa-layer-group me-2"></i>Homepage Program Section</h4>
                            <span class="badge <?= (($program_settings['status'] ?? 'Active') === 'Active') ? 'bg-success' : 'bg-secondary'; ?>">
                                <?= program_admin_escape($program_settings['status'] ?? 'Active'); ?>
                            </span>
                        </div>

                        <?php if ($program_admin_message !== ''): ?>
                            <div class="alert alert-success"><?= program_admin_escape($program_admin_message); ?></div>
                        <?php endif; ?>
                        <?php if ($program_admin_error !== ''): ?>
                            <div class="alert alert-danger"><?= program_admin_escape($program_admin_error); ?></div>
                        <?php endif; ?>

                        <form method="POST" class="border rounded p-3 mb-4">
                            <h5><i class="fa-solid fa-heading me-2"></i>Section Heading</h5>
                            <div class="program-lang-tabs mb-3">
                                <?php foreach (['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $code=>$label): ?>
                                    <button type="button" class="program-lang-tab <?= $code==='en'?'active':''; ?>" data-program-tab="<?= $code; ?>"><?= $label; ?></button>
                                <?php endforeach; ?>
                            </div>
                            <?php foreach (['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $code=>$label): ?>
                                <div class="program-lang-pane <?= $code==='en'?'active':''; ?>" data-program-pane="<?= $code; ?>">
                                    <label>Section title (<?= $label; ?>)</label>
                                    <input class="form-control mb-3" name="section_title_<?= $code; ?>" value="<?= program_admin_escape($program_settings['section_title_'.$code] ?? ''); ?>" <?= $code==='en'?'required':''; ?>>
                                </div>
                            <?php endforeach; ?>
                            <div class="d-flex align-items-center flex-wrap">
                                <label class="program-switch mr-2">
                                    <input type="checkbox" name="section_status" value="1" id="programSectionStatus" <?= (($program_settings['status'] ?? 'Active')==='Active')?'checked':''; ?>>
                                    <span class="program-slider"></span>
                                </label>
                                <strong class="mr-3">Section Status</strong>
                                <span id="programSectionStatusText" class="badge <?= (($program_settings['status'] ?? 'Active')==='Active')?'bg-success':'bg-secondary'; ?>"><?= program_admin_escape($program_settings['status'] ?? 'Active'); ?></span>
                                <button type="submit" name="save_program_section_settings" class="btn btn-primary ml-auto">
                                    <i class="fa-solid fa-floppy-disk"></i> Update Heading
                                </button>
                            </div>
                        </form>

                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
                            <h5 class="mb-2"><i class="fa-solid fa-list me-2"></i>Program Items</h5>
                            <button type="button" class="btn btn-primary mb-2" id="addProgramItemBtn">
                                <i class="fa-solid fa-plus"></i> Add Program Item
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered table-hover align-middle">
                                <thead class="thead-light">
                                    <tr>
                                        <th>#</th><th>Image</th><th>Item</th><th>Layout</th><th>Link</th><th>Order</th><th>Status</th><th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($program_items)): ?>
                                        <?php foreach ($program_items as $i=>$item): ?>
                                            <tr>
                                                <td><?= $i+1; ?></td>
                                                <td><img src="../<?= program_admin_escape($item['icon_path']); ?>" class="program-admin-thumb" alt=""></td>
                                                <td><strong><?= program_admin_escape($item['title_en']); ?></strong><br><small class="text-muted"><?= program_admin_escape($item['item_key']); ?></small></td>
                                                <td><?= program_admin_escape(ucfirst($item['layout_group'])); ?></td>
                                                <td><?= program_admin_escape($item['link_url']); ?></td>
                                                <td><?= (int)$item['sort_order']; ?></td>
                                                <td>
                                                    <span class="badge <?= $item['status']==='Active'?'bg-success':'bg-secondary'; ?>"><?= program_admin_escape($item['status']); ?></span>
                                                </td>
                                                <td class="text-nowrap">
                                                    <button type="button" class="btn btn-sm btn-primary edit-program-item"
                                                        data-id="<?= (int)$item['id']; ?>"
                                                        data-key="<?= program_admin_escape($item['item_key']); ?>"
                                                        data-group="<?= program_admin_escape($item['layout_group']); ?>"
                                                        data-link="<?= program_admin_escape($item['link_url']); ?>"
                                                        data-icon="<?= program_admin_escape($item['icon_path']); ?>"
                                                        data-order="<?= (int)$item['sort_order']; ?>"
                                                        data-status="<?= program_admin_escape($item['status']); ?>"
                                                        <?php foreach (['en','bn','fr','es','ru'] as $code): ?>
                                                            data-title-<?= $code; ?>="<?= program_admin_escape($item['title_'.$code]); ?>"
                                                            data-description-<?= $code; ?>="<?= program_admin_escape($item['description_'.$code]); ?>"
                                                            data-button-<?= $code; ?>="<?= program_admin_escape($item['button_text_'.$code]); ?>"
                                                        <?php endforeach; ?>>
                                                        <i class="fa-solid fa-pen-to-square"></i>
                                                    </button>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('Change this item status?');">
                                                        <input type="hidden" name="program_item_id" value="<?= (int)$item['id']; ?>">
                                                        <input type="hidden" name="new_status" value="<?= $item['status']==='Active'?'Inactive':'Active'; ?>">
                                                        <button type="submit" name="toggle_program_item" class="btn btn-sm btn-warning" title="<?= $item['status']==='Active'?'Deactivate':'Activate'; ?>">
                                                            <i class="fa-solid fa-power-off"></i>
                                                        </button>
                                                    </form>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('Permanently delete this program item?');">
                                                        <input type="hidden" name="program_item_id" value="<?= (int)$item['id']; ?>">
                                                        <button type="submit" name="delete_program_item" class="btn btn-sm btn-danger" title="Delete">
                                                            <i class="fa-solid fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="8" class="text-center">No program items found. Add your first item.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <small class="text-muted">Use layout Left for Scholarship, Middle for Undergraduate/Graduate/Tuition Fee, and Right for Admission Intake.</small>
                    </div>
                </div>
            </div>

            <!-- Add/Edit modal -->
            <div class="modal fade" id="programItemModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog modal-xl" role="document">
                    <div class="modal-content">
                        <form method="POST" enctype="multipart/form-data" id="programItemForm">
                            <div class="modal-header">
                                <h5 class="modal-title" id="programItemModalTitle">Add Program Item</h5>
                                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="program_item_id" id="program_item_id" value="0">
                                <input type="hidden" name="old_icon_path" id="old_icon_path">

                                <div class="form-row">
                                    <div class="form-group col-md-6">
                                        <label>Program Item</label>
                                        <select class="form-control" name="item_key" id="program_item_key" required>
                                            <option value="scholarship">Scholarship</option>
                                            <option value="undergraduate">Undergraduate</option>
                                            <option value="graduate">Graduate</option>
                                            <option value="tuition_fee">Tuition Fee</option>
                                            <option value="admission_intake">Admission Intake</option>
                                        </select>
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label>Layout Position</label>
                                        <select class="form-control" name="layout_group" id="program_layout_group" required>
                                            <option value="left">Left Card</option>
                                            <option value="middle">Middle List</option>
                                            <option value="right">Right Card</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="program-lang-tabs mb-3">
                                    <?php foreach (['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $code=>$label): ?>
                                        <button type="button" class="program-lang-tab <?= $code==='en'?'active':''; ?>" data-program-tab="<?= $code; ?>"><?= $label; ?></button>
                                    <?php endforeach; ?>
                                </div>
                                <?php foreach (['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $code=>$label): ?>
                                    <div class="program-lang-pane <?= $code==='en'?'active':''; ?>" data-program-pane="<?= $code; ?>">
                                        <div class="form-group">
                                            <label>Title (<?= $label; ?>)</label>
                                            <input class="form-control" name="title_<?= $code; ?>" id="program_title_<?= $code; ?>" <?= $code==='en'?'required':''; ?>>
                                        </div>
                                        <div class="form-group">
                                            <label>Description (<?= $label; ?>) <small class="text-muted">Used on Left/Right feature cards</small></label>
                                            <textarea class="form-control" rows="3" name="description_<?= $code; ?>" id="program_description_<?= $code; ?>"></textarea>
                                        </div>
                                        <div class="form-group">
                                            <label>Button Text (<?= $label; ?>) <small class="text-muted">Used on Left/Right feature cards</small></label>
                                            <input class="form-control" name="button_text_<?= $code; ?>" id="program_button_<?= $code; ?>">
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <div class="form-row">
                                    <div class="form-group col-md-6">
                                        <label>Destination URL</label>
                                        <input class="form-control" name="link_url" id="program_link_url" placeholder="e.g. scholarship.php" required>
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>Sort Order</label>
                                        <input type="number" class="form-control" name="sort_order" id="program_sort_order" value="1" min="0">
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>Active Status</label>
                                        <div class="pt-2">
                                            <label class="program-switch">
                                                <input type="checkbox" name="item_status" id="program_item_status" value="1" checked>
                                                <span class="program-slider"></span>
                                            </label>
                                            <span id="programItemStatusText" class="badge bg-success ml-2">Active</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Choose Icon / Image</label>
                                    <input type="file" class="form-control" name="program_icon" id="program_icon_file" accept=".svg,.jpg,.jpeg,.png,.webp,image/svg+xml,image/jpeg,image/png,image/webp">
                                    <small class="text-muted">JPG, PNG, WEBP or SVG. Maximum 3 MB. Leave empty to keep the current image.</small>
                                    <img src="" id="programIconPreview" class="program-image-preview d-none" alt="Selected icon preview">
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" data-dismiss="modal"><i class="fa-solid fa-xmark"></i> Cancel</button>
                                <button type="submit" name="save_program_item" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Update / Save</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- HOMEPAGE SCHOLARSHIP SECTION ADMIN UI -->
            <div class="container mt-4 mb-5">
                <div id="wh-scholarship" data-num="6" class="wh-sec card shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
                            <h4 class="mb-0"><i class="fa-solid fa-graduation-cap mr-2"></i>Homepage Scholarship Section</h4>
                            <?php if (!empty($scholarship_admin)): ?>
                                <span class="badge <?= ($scholarship_admin['status'] ?? '') === 'Active' ? 'bg-success' : 'bg-secondary'; ?>">
                                    <?= scholarship_admin_escape($scholarship_admin['status']); ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($scholarship_admin_message !== ''): ?>
                            <div class="alert alert-success"><?= scholarship_admin_escape($scholarship_admin_message); ?></div>
                        <?php endif; ?>
                        <?php if ($scholarship_admin_error !== ''): ?>
                            <div class="alert alert-danger"><?= scholarship_admin_escape($scholarship_admin_error); ?></div>
                        <?php endif; ?>

                        <form method="POST" enctype="multipart/form-data" id="scholarshipSectionForm" class="border rounded p-3">
                            <input type="hidden" name="scholarship_id" id="scholarship_id" value="<?= (int)($scholarship_admin['id'] ?? 0); ?>">
                            <input type="hidden" name="old_background_image" id="old_background_image" value="<?= scholarship_admin_escape($scholarship_admin['background_image'] ?? ''); ?>">

                            <div class="scholarship-lang-tabs mb-3">
                                <?php foreach (['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $code=>$label): ?>
                                    <button type="button" class="scholarship-lang-tab <?= $code === 'en' ? 'active' : ''; ?>" data-scholarship-tab="<?= $code; ?>"><?= $label; ?></button>
                                <?php endforeach; ?>
                            </div>

                            <?php foreach (['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $code=>$label): ?>
                                <div class="scholarship-lang-pane <?= $code === 'en' ? 'active' : ''; ?>" data-scholarship-pane="<?= $code; ?>">
                                    <div class="form-group">
                                        <label>Section Title (<?= $label; ?>) <?= $code === 'en' ? '<span class="text-danger">*</span>' : ''; ?></label>
                                        <input type="text" class="form-control" name="title_<?= $code; ?>" id="scholarship_title_<?= $code; ?>"
                                            value="<?= scholarship_admin_escape($scholarship_admin['title_'.$code] ?? ''); ?>" <?= $code === 'en' ? 'required' : ''; ?>>
                                    </div>
                                    <div class="form-group">
                                        <label>Description (<?= $label; ?>) <?= $code === 'en' ? '<span class="text-danger">*</span>' : ''; ?></label>
                                        <textarea class="form-control" rows="4" name="description_<?= $code; ?>" id="scholarship_description_<?= $code; ?>" <?= $code === 'en' ? 'required' : ''; ?>><?= scholarship_admin_escape($scholarship_admin['description_'.$code] ?? ''); ?></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label>Button Text (<?= $label; ?>)</label>
                                        <input type="text" class="form-control" name="button_text_<?= $code; ?>" id="scholarship_button_<?= $code; ?>"
                                            value="<?= scholarship_admin_escape($scholarship_admin['button_text_'.$code] ?? ''); ?>">
                                    </div>
                                </div>
                            <?php endforeach; ?>

                            <hr>
                            <div class="form-row">
                                <div class="form-group col-md-8">
                                    <label>Know More Button URL</label>
                                    <input type="text" class="form-control" name="button_url" id="scholarship_button_url"
                                        value="<?= scholarship_admin_escape($scholarship_admin['button_url'] ?? 'scholarship.php'); ?>" required>
                                </div>
                                <div class="form-group col-md-4">
                                    <label>Section Status</label>
                                    <div class="d-flex align-items-center pt-2">
                                        <label class="scholarship-switch mb-0">
                                            <input type="checkbox" name="scholarship_status" id="scholarship_status" value="1"
                                                <?= (($scholarship_admin['status'] ?? 'Active') === 'Active') ? 'checked' : ''; ?>>
                                            <span class="scholarship-slider"></span>
                                        </label>
                                        <span id="scholarshipStatusText" class="badge ml-2 <?= (($scholarship_admin['status'] ?? 'Active') === 'Active') ? 'bg-success' : 'bg-secondary'; ?>">
                                            <?= scholarship_admin_escape($scholarship_admin['status'] ?? 'Active'); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="scholarshipBackgroundFile">Choose Background Image</label>
                                <input type="file" class="form-control" name="scholarship_background_image" id="scholarshipBackgroundFile"
                                    accept="image/jpeg,image/png,image/webp">
                                <small class="text-muted">JPG, PNG or WEBP. Maximum 5 MB. Leave empty to keep the current image.</small>
                                <img
                                    id="scholarshipBackgroundPreview"
                                    class="scholarship-image-preview <?= empty($scholarship_admin['background_image']) ? 'd-none' : ''; ?>"
                                    src="<?= !empty($scholarship_admin['background_image']) ? '../'.scholarship_admin_escape($scholarship_admin['background_image']) : ''; ?>"
                                    data-original-src="<?= !empty($scholarship_admin['background_image']) ? '../'.scholarship_admin_escape($scholarship_admin['background_image']) : ''; ?>"
                                    alt="Scholarship background preview">
                            </div>

                            <div class="d-flex flex-wrap align-items-center mt-4">
                                <button type="submit" name="save_scholarship_section" class="btn btn-primary mr-2">
                                    <i class="fa-solid fa-floppy-disk mr-1"></i> Update / Save
                                </button>
                                <button type="button" class="btn btn-light" id="scholarshipCancelBtn">
                                    <i class="fa-solid fa-xmark mr-1"></i> Cancel
                                </button>
                            </div>
                        </form>

                        <?php if (!empty($scholarship_admin)): ?>
                            <hr>
                            <h5 class="mb-3"><i class="fa-solid fa-list mr-2"></i>Saved Section</h5>
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Title</th><th>Button URL</th><th>Image</th><th>Status</th><th>Updated</th><th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><?= scholarship_admin_escape($scholarship_admin['title_en']); ?></td>
                                            <td><?= scholarship_admin_escape($scholarship_admin['button_url']); ?></td>
                                            <td>
                                                <?php if (!empty($scholarship_admin['background_image'])): ?>
                                                    <img src="../<?= scholarship_admin_escape($scholarship_admin['background_image']); ?>" class="scholarship-table-thumb" alt="">
                                                <?php else: ?>
                                                    <span class="text-muted">Default CSS background</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?= $scholarship_admin['status'] === 'Active' ? 'bg-success' : 'bg-secondary'; ?>">
                                                    <?= scholarship_admin_escape($scholarship_admin['status']); ?>
                                                </span>
                                            </td>
                                            <td><?= scholarship_admin_escape($scholarship_admin['updated_at'] ?? ''); ?></td>
                                            <td class="text-nowrap">
                                                <?php
                                                $scholarship_languages = [
                                                    'en' => 'English',
                                                    'bn' => 'বাংলা',
                                                    'fr' => 'French',
                                                    'es' => 'Spanish',
                                                    'ru' => 'Russian'
                                                ];

                                                foreach ($scholarship_languages as $code => $language):
                                                ?>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-primary scholarship-language-edit mb-1"
                                                    data-lang="<?= $code; ?>"
                                                    title="Edit <?= scholarship_admin_escape($language); ?>">
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                    <?= strtoupper($code); ?>
                                                </button>
                                            <?php endforeach; ?>

                                            <form method="POST" class="d-inline" onsubmit="return confirm('Change Scholarship section status?');">
                                                <input type="hidden" name="scholarship_id" value="<?= (int)$scholarship_admin['id']; ?>">
                                                <input type="hidden" name="new_status" value="<?= $scholarship_admin['status'] === 'Active' ? 'Inactive' : 'Active'; ?>">
                                                <button type="submit" name="toggle_scholarship_section" class="btn btn-sm btn-warning"
                                                    title="<?= $scholarship_admin['status'] === 'Active' ? 'Deactivate' : 'Activate'; ?>">
                                                    <i class="fa-solid fa-power-off"></i>
                                                </button>
                                            </form>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Permanently delete the Scholarship section?');">
                                                <input type="hidden" name="scholarship_id" value="<?= (int)$scholarship_admin['id']; ?>">
                                                <button type="submit" name="delete_scholarship_section" class="btn btn-sm btn-danger" title="Delete">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- APPLY PROCEDURE ADMIN UI: place in admin/web-home.php inside content area -->
            <div class="apply-procedure-admin-wrap my-4">
                <div id="wh-apply" data-num="7" class="wh-sec card shadow-sm">
                    <div class="card-body">
                        <!-- Section Header -->
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4>
                                <i class="fa-solid fa-list-check"></i>
                                Apply Procedure Management
                            </h4>

                            <span class="badge <?= (($apply_admin_settings['status']??'Inactive')==='Active')?'bg-success':'bg-secondary' ?>">
                                <?= apply_admin_escape($apply_admin_settings['status']??'Not Created') ?>
                            </span>

                        </div>

                        <!-- Success / Error Messages -->
                        <?php if($apply_admin_message): ?>
                            <div class="alert alert-success">
                                <?= apply_admin_escape($apply_admin_message) ?>
                            </div>
                        <?php endif; ?>

                        <?php if($apply_admin_error): ?>
                            <div class="alert alert-danger">
                                <?= apply_admin_escape($apply_admin_error) ?>
                            </div>
                        <?php endif; ?>

                        <!-- Section Heading & Description -->
                        <h5>Section Heading & Description</h5>
                        <form method="post">
                            <!-- Language Tabs -->
                            <div class="apply-tabs mb-3">
                                <?php foreach(['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $c=>$n): ?>
                                    <button
                                        type="button"
                                        class="apply-tab <?= $c==='en'?'active':'' ?>"
                                        data-tab="<?= $c ?>"
                                    >
                                        <?= $n ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <!-- Language Content Panes -->
                            <?php foreach(['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $c=>$n): ?>

                                <div class="apply-pane <?= $c==='en'?'active':'' ?>" data-pane="<?= $c ?>">
                                    <label>Title (<?= $n ?>)</label>
                                    <input class="form-control mb-2" name="title_<?= $c ?>"
                                        value="<?= apply_admin_escape($apply_admin_settings['title_'.$c]??'') ?>"
                                        <?= $c==='en'?'required':'' ?>>

                                    <label>Description (<?= $n ?>)</label>
                                    <textarea class="form-control mb-3" rows="2" name="description_<?= $c ?>"
                                        ><?= apply_admin_escape($apply_admin_settings['description_'.$c]??'') ?></textarea>
                                </div>
                            <?php endforeach; ?>

                            <!-- Section Status -->
                            <div class="d-inline-flex align-items-center mr-3" style="gap:10px">
                                <label class="apply-status-switch mb-0"><input type="checkbox" name="apply_section_status" <?= (($apply_admin_settings['status']??'Active')==='Active')?'checked':'' ?>><span class="apply-status-slider"></span></label>
                                <strong>Section Status</strong><span class="wh-state"></span>
                            </div>

                            <!-- Update Section Button -->
                            <button
                                class="btn btn-primary"
                                name="save_apply_settings"
                            >
                                <i class="fa-solid fa-pen-to-square"></i>
                                Update Section
                            </button>

                        </form>

                        <hr>

                        <!-- Procedure Cards Header -->
                        <div class="d-flex justify-content-between align-items-center">

                            <h5>Procedure Cards</h5>

                            <button
                                class="btn btn-primary"
                                type="button"
                                id="addApplyStep"
                            >
                                <i class="fa-solid fa-plus"></i>
                                Add Step
                            </button>

                        </div><br>

                        <!-- Procedure Cards Table -->
                        <div class="table-responsive">

                            <table class="table table-bordered table-hover mt-3">

                                <thead>
                                    <tr>
                                        <th>Order</th>
                                        <th>Image</th>
                                        <th>Title</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach($apply_admin_steps as $st): ?>

                                        <tr>

                                            <td>
                                                <?= (int)$st['sort_order'] ?>
                                            </td>

                                            <td>
                                                <img
                                                    class="apply-thumb"
                                                    src="../<?= apply_admin_escape($st['image_path']) ?>"
                                                    alt=""
                                                >
                                            </td>

                                            <td>
                                                <?= apply_admin_escape($st['title_en']) ?>
                                            </td>

                                            <td>
                                                <span class="badge <?= $st['status']==='Active'?'bg-success':'bg-secondary' ?>">
                                                    <?= apply_admin_escape($st['status']) ?>
                                                </span>
                                            </td>

                                            <td class="text-nowrap">

                                                <!-- Edit Step Button -->
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-primary editApplyStep"

                                                    <?php foreach(['id','step_key','image_path','icon_path','link_url','sort_order','status'] as $k): ?>
                                                        data-<?= str_replace('_','-',$k) ?>="<?= apply_admin_escape($st[$k]) ?>"
                                                    <?php endforeach; ?>

                                                    <?php foreach(['en','bn','fr','es','ru'] as $c): ?>
                                                        data-title-<?= $c ?>="<?= apply_admin_escape($st['title_'.$c]) ?>"
                                                        data-desc-<?= $c ?>="<?= apply_admin_escape($st['description_'.$c]) ?>"
                                                    <?php endforeach; ?>
                                                >

                                                    <i class="fa-solid fa-pen-to-square"></i>

                                                </button>

                                                <!-- Toggle Step Status -->
                                                <form method="post" class="d-inline">

                                                    <input
                                                        type="hidden"
                                                        name="apply_step_id"
                                                        value="<?= (int)$st['id'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="new_status"
                                                        value="<?= $st['status']==='Active'?'Inactive':'Active' ?>"
                                                    >

                                                    <button
                                                        name="toggle_apply_step"
                                                        class="btn btn-sm btn-warning"
                                                        title="Activate / Deactivate"
                                                    >
                                                        <i class="fa-solid fa-power-off"></i>
                                                    </button>

                                                </form>

                                                <!-- Delete Step -->
                                                <form
                                                    method="post"
                                                    class="d-inline"
                                                    onsubmit="return confirm('Delete this step permanently?')"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="apply_step_id"
                                                        value="<?= (int)$st['id'] ?>"
                                                    >

                                                    <button
                                                        name="delete_apply_step"
                                                        class="btn btn-sm btn-danger"
                                                        title="Delete"
                                                    >
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>

                                                </form>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                    <!-- Empty State -->
                                    <?php if(!$apply_admin_steps): ?>

                                        <tr>
                                            <td colspan="5" class="text-center">
                                                No procedure steps found.
                                            </td>
                                        </tr>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>

                        <!-- Delete Entire Section -->
                        <?php if($apply_admin_settings): ?><br>

                            <form
                                method="post"
                                onsubmit="return confirm('Delete the entire section and all cards?')"
                            >

                                <button
                                    class="btn btn-outline-danger"
                                    name="delete_apply_section"
                                >
                                    <i class="fa-solid fa-trash"></i>
                                    Delete Entire Section
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="applyStepModal" tabindex="-1">
                <div class="modal-dialog modal-xl modal-dialog-scrollable">
                    <div class="modal-content">
                        <form method="post" enctype="multipart/form-data" id="applyStepForm">
                            <!-- Modal Header -->
                            <div class="modal-header">
                                <h5 id="applyModalTitle">Add Procedure Step</h5>
                                <button type="button" class="close" data-dismiss="modal">
                                    &times;
                                </button>
                            </div>

                            <!-- Modal Body -->
                            <div class="modal-body">
                                <!-- Hidden Fields -->
                                <input type="hidden" name="apply_step_id" id="apply-id" value="0">
                                <input type="hidden" name="old_step_image" id="apply-old-image">

                                <!-- Language Tabs -->
                                <div class="apply-modal-tabs mb-3">
                                    <?php foreach(['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $c=>$n): ?>
                                        <button type="button" class="apply-modal-tab <?= $c==='en'?'active':'' ?>"
                                            data-mlang="<?= $c ?>">
                                            <?= $n ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Language Content Panes -->
                                <?php foreach(['en'=>'English','bn'=>'বাংলা','fr'=>'Français','es'=>'Español','ru'=>'Русский'] as $c=>$n): ?>
                                    <div class="apply-modal-pane <?= $c==='en'?'active':'' ?>" data-mpane="<?= $c ?>">
                                        <label>Title (<?= $n ?>)</label>
                                        <input class="form-control mb-2" name="step_title_<?= $c ?>" id="apply-title-<?= $c ?>"
                                            <?= $c==='en'?'required':'' ?>>

                                        <label>Description (<?= $n ?>)</label>
                                        <textarea class="form-control mb-3" rows="3" name="step_description_<?= $c ?>"
                                            id="apply-desc-<?= $c ?>"
                                            <?= $c==='en'?'required':'' ?>>                                  
                                    </textarea>
                                    </div>
                                <?php endforeach; ?>

                                <!-- Step Type & Serial / Order -->
                                <div class="row">
                                    <div class="col-md-6">
                                        <label>Step Type</label>
                                        <select class="form-control mb-3" name="step_key" id="apply-key">
                                            <option value="create_account">Create Account</option>
                                            <option value="online_application">Online Application</option>
                                            <option value="program_requirements">Program Requirements</option>
                                            <option value="custom">Custom</option>
                                        </select>
                                    </div>

                                    <div class="col-md-6">
                                        <label>Serial / Order</label>
                                        <input class="form-control mb-3" type="number" min="1" name="step_order" id="apply-order" value="1">
                                    </div>
                                </div>

                                <!-- Step Image Upload -->
                                <label>Choose Image (JPG/PNG/WEBP, max 5MB)</label>

                                <input class="form-control" type="file" name="step_image" id="apply-image" accept="image/jpeg,image/png,image/webp">

                                <img id="apply-preview" class="apply-preview" alt="Selected image preview">

                                <!-- Icon Image Upload -->
                                <div class="form-group mt-3">
                                    <label for="apply-icon-file">
                                        Choose Icon Image (SVG, PNG, JPG, WEBP)
                                    </label>

                                    <input type="file" name="icon_image" id="apply-icon-file" class="form-control" accept=".svg,.png,.jpg,.jpeg,.webp,image/svg+xml,image/png,image/jpeg,image/webp">

                                    <input type="hidden" name="old_icon_path" id="apply-icon" value="">
                                    <small class="text-muted">
                                        Maximum 2 MB. Leave empty to keep the current icon.
                                    </small>

                                    <div class="mt-2">
                                        <img id="apply-icon-preview" src="" alt="Icon Preview" style="display:none;width:75px;height:75px;object-fit:contain;border:1px solid #ddd;border-radius:8px;padding:5px;">
                                    </div>
                                </div>

                                <!-- Link URL -->
                                <label>Link URL</label>
                                <input class="form-control mb-3" name="step_link" id="apply-link" value="javascript:void(0);" required>

                                <!-- Step Status -->
                                <div class="apply-status-wrap">
                                    <label class="apply-status-switch">
                                        <input type="checkbox" name="step_status" id="apply-status" checked>
                                        <span class="apply-status-slider"></span>
                                    </label>

                                    <span id="applyStatusText" class="apply-status-text">
                                        Active
                                    </span>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" data-dismiss="modal">
                                    <i class="fa-solid fa-ban"></i> Cancel
                                </button>
                                <button class="btn btn-primary" name="save_apply_step"><i class="fa-solid fa-pen-to-square"></i> Update / Save
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- RESEARCH AREA ADMIN UI BLOCK: paste inside web-home.php body/content area -->
            <div id="researchAreaAdmin" data-num="8" class="wh-sec card my-4 shadow-sm">
                <!-- Card Header -->
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h4 class="mb-0">
                        <i class="fa-solid fa-microscope mr-2"></i>
                        Research Area Management
                    </h4>
                </div>

                <!-- Card Body -->
                <div class="card-body">

                    <!-- Success Message -->
                    <?php if($research_admin_message): ?>
                        <div class="alert alert-success">
                            <?= research_admin_e($research_admin_message) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Error Message -->
                    <?php if($research_admin_error): ?>
                        <div class="alert alert-danger">
                            <?= research_admin_e($research_admin_error) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Supported Languages -->
                    <?php
                    $rlangs=[
                        'en'=>'English',
                        'bn'=>'বাংলা',
                        'fr'=>'French',
                        'es'=>'Spanish',
                        'ru'=>'Russian'
                    ];
                    ?>

                    <!-- Research Settings Form -->
                    <form
                        method="post"
                        enctype="multipart/form-data"
                        id="researchSettingsForm"
                    >

                        <h5 class="mb-3">Section Content</h5>

                        <!-- Language Tabs -->
                        <ul
                            class="nav nav-tabs research-lang-tabs mb-3"
                            role="tablist"
                        >

                            <?php foreach($rlangs as $lc=>$ln): ?>
                                <li class="nav-item">
                                    <button
                                        type="button"
                                        class="nav-link <?= $lc==='en'?'active':'' ?>"
                                        data-r-tab="settings-<?= $lc ?>"
                                    >
                                        <?= $ln ?>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <!-- Language Content Panes -->
                        <?php foreach($rlangs as $lc=>$ln): ?>

                            <div
                                class="research-lang-pane <?= $lc==='en'?'active':'' ?>"
                                id="settings-<?= $lc ?>"
                            >

                                <!-- Section Title -->
                                <div class="form-group">
                                    <label>
                                        Section Title (<?= $ln ?>)
                                        <?= $lc==='en'?'<span class="text-danger">*</span>':'' ?>
                                    </label>

                                    <input
                                        class="form-control"
                                        name="section_title_<?= $lc ?>"
                                        value="<?= research_admin_e($research_admin_settings['section_title_'.$lc]??'') ?>"
                                        <?= $lc==='en'?'required':'' ?>
                                    >
                                </div>

                                <!-- Section Description -->
                                <div class="form-group">
                                    <label>Section Description (<?= $ln ?>)</label>
                                    <textarea
                                        class="form-control"
                                        rows="3"
                                        name="description_<?= $lc ?>"
                                        ><?= research_admin_e($research_admin_settings['description_'.$lc]??'') ?></textarea>
                                </div>

                                <!-- Join Community Button -->
                                <div class="form-group">
                                    <label>Join Community Button (<?= $ln ?>)</label>
                                    <input
                                        class="form-control"
                                        name="button_text_<?= $lc ?>"
                                        value="<?= research_admin_e($research_admin_settings['button_text_'.$lc]??'') ?>"
                                    >
                                </div>

                                <!-- Research Manager Role -->
                                <div class="form-group">
                                    <label>Research Manager Role (<?= $ln ?>)</label>
                                    <input
                                        class="form-control"
                                        name="manager_role_<?= $lc ?>"
                                        value="<?= research_admin_e($research_admin_settings['manager_role_'.$lc]??'') ?>"
                                    >
                                </div>

                                <!-- Phone Label -->
                                <div class="form-group">
                                    <label>Phone Label (<?= $ln ?>)</label>
                                    <input
                                        class="form-control"
                                        name="phone_label_<?= $lc ?>"
                                        value="<?= research_admin_e($research_admin_settings['phone_label_'.$lc]??'') ?>"
                                    >
                                </div>

                                <!-- Community Background Text -->
                                <div class="form-group">
                                    <label>Community Background Text (<?= $ln ?>)</label>
                                    <input
                                        class="form-control"
                                        name="community_text_<?= $lc ?>"
                                        value="<?= research_admin_e($research_admin_settings['community_text_'.$lc]??'') ?>"
                                    >
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <hr>

                        <!-- Research Images -->
                        <div class="form-row">
                            <!-- Research Main Image -->
                            <div class="form-group col-md-6">
                                <label>Research Main Image</label>

                                <div class="research-file-picker">
                                    <input type="file"
                                        id="researchMainImageFile"
                                        class="research-file-input research-file-preview"
                                        name="main_image"
                                        accept="image/*"
                                        data-preview="#researchMainPreview">

                                    <label for="researchMainImageFile" class="research-browse-btn">
                                        Browse
                                    </label>

                                    <span class="research-file-name">No file chosen</span>
                                </div>

                                <img id="researchMainPreview"
                                    class="research-preview"
                                    src="../<?= research_admin_e($research_admin_settings['main_image']??'assets/images/feature/research-1.jpg') ?>"
                                    alt="Main image preview">
                            </div>

                            <!-- Manager Image -->
                            <div class="form-group col-md-6">
                                <label>Manager Image</label>

                                <div class="research-file-picker">
                                    <input type="file"
                                        id="researchManagerImageFile"
                                        class="research-file-input research-file-preview"
                                        name="manager_image"
                                        accept="image/*"
                                        data-preview="#researchManagerPreview">

                                    <label for="researchManagerImageFile" class="research-browse-btn">
                                        Browse
                                    </label>

                                    <span class="research-file-name">No file chosen</span>
                                </div>

                                <img id="researchManagerPreview"
                                    class="research-preview small-preview"
                                    src="../<?= research_admin_e($research_admin_settings['manager_image']??'assets/images/author/01.png') ?>"
                                    alt="Manager preview">
                            </div>
                        </div>

                        <!-- Button Link, Manager Name & Phone Number -->
                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label>Button Link</label>

                                <input
                                    class="form-control"
                                    name="button_link"
                                    value="<?= research_admin_e($research_admin_settings['button_link']??'research.php') ?>"
                                    required
                                >
                            </div>

                            <div class="form-group col-md-4">
                                <label>Manager Name</label>
                                <input
                                    class="form-control"
                                    name="manager_name"
                                    value="<?= research_admin_e($research_admin_settings['manager_name']??'Jon Pool') ?>"
                                    required
                                >
                            </div>

                            <div class="form-group col-md-4">
                                <label>Phone Number</label>
                                <input
                                    class="form-control"
                                    name="phone_value"
                                    value="<?= research_admin_e($research_admin_settings['phone_value']??'+1012405451') ?>"
                                    required
                                >
                            </div>
                        </div>

                        <!-- Phone Icon Upload -->
                        <div class="form-group">
                            <label>Phone Icon (optional)</label>

                            <div class="research-file-picker">
                                <input type="file"
                                    id="researchPhoneIconFile"
                                    class="research-file-input research-file-preview"
                                    name="phone_icon"
                                    accept="image/*"
                                    data-preview="#researchPhonePreview">

                                <label for="researchPhoneIconFile" class="research-browse-btn">
                                    Browse
                                </label>

                                <span class="research-file-name">No file chosen</span>
                            </div>

                            <img id="researchPhonePreview"
                                class="research-preview icon-preview"
                                src="../<?= research_admin_e($research_admin_settings['phone_icon']??'assets/images/icon/phone.svg') ?>"
                                alt="Phone icon preview">
                        </div>

                        <!-- Decorative Icons -->
                        <div class="form-row">
                            <?php foreach ([1 => 'Icon 1', 2 => 'Icon 2', 3 => 'Icon 3'] as $n => $shapeLabel):
                                $shape = $research_admin_settings['shape_' . $n] ?? '';
                            ?>
                                <div class="form-group col-md-4">
                                    <label><?= $shapeLabel ?></label>
                                    <div class="research-file-picker">
                                        <input type="file" id="researchShape<?= $n ?>" class="research-file-input research-file-preview" name="shape_<?= $n ?>" accept=".svg,.png,.webp" data-preview="#researchShapePreview<?= $n ?>">
                                        <label for="researchShape<?= $n ?>" class="research-browse-btn">Browse</label>
                                        <span class="research-file-name">No file chosen</span>
                                    </div>
                                    <img id="researchShapePreview<?= $n ?>" class="research-preview icon-preview" alt="Icon preview" <?= $shape !== '' ? 'src="../' . research_admin_e($shape) . '"' : 'style="display:none"' ?>>
                                    <?php if ($shape !== ''): ?>
                                        <label class="d-block mt-2"><input type="checkbox" name="remove_shape_<?= $n ?>" value="1"> Remove this icon</label>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Research Section Status -->
                        <div class="research-status-row">
                            <label class="research-switch">
                                <input
                                    type="checkbox"
                                    name="research_section_status"
                                    value="1"
                                    <?= (($research_admin_settings['status']??'Active')==='Active')?'checked':'' ?>
                                >

                                <span class="research-slider"></span>
                            </label>

                            <strong class="research-status-label">Active</strong>
                            <small class="text-muted">
                                Section visibility on homepage
                            </small>
                        </div>

                        <!-- Save Research Settings -->
                        <button
                            class="btn btn-primary mt-3"
                            type="submit"
                            name="save_research_settings"
                        >
                            <i class="fa-solid fa-floppy-disk"></i>
                            Save Section
                        </button>
                    </form><br>

                    <hr class="my-4">

                    <!-- Research Topics Header -->
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">Research Topics</h5>
                        <button
                            class="btn btn-success"
                            type="button"
                            id="researchAddTopic"
                        >
                            <i class="fa-solid fa-plus"></i>
                            Add Topic
                        </button>
                    </div>

                    <!-- Research Topics Table -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover">
                            <thead class="thead-light">
                                <tr>
                                    <th>Icon</th>
                                    <th>English Title</th>
                                    <th>Order</th>
                                    <th>Status</th>
                                    <th style="min-width:170px">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($research_admin_topics as $topic): ?>
                                    <tr>
                                        <!-- Topic Icon -->
                                        <td>
                                            <img
                                                class="research-table-icon"
                                                src="../<?= research_admin_e($topic['icon_path']) ?>"
                                                alt=""
                                            >
                                        </td>

                                        <!-- English Title -->
                                        <td>
                                            <?= research_admin_e($topic['title_en']) ?>
                                        </td>

                                        <!-- Sort Order -->
                                        <td>
                                            <?= (int)$topic['sort_order'] ?>
                                        </td>

                                        <!-- Topic Status -->
                                        <td>
                                            <span class="badge <?= $topic['status']==='Active'?'badge-success':'badge-secondary' ?>">
                                                <?= research_admin_e($topic['status']) ?>
                                            </span>
                                        </td>

                                        <!-- Topic Actions -->
                                        <td>
                                            <!-- Edit Topic -->
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-primary research-edit-topic"
                                                data-topic='<?= research_admin_e(json_encode($topic,JSON_UNESCAPED_UNICODE|JSON_HEX_APOS|JSON_HEX_QUOT)) ?>'
                                                title="Edit"
                                            >
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>

                                            <!-- Toggle Topic Status -->
                                            <form method="post" class="d-inline">

                                                <input
                                                    type="hidden"
                                                    name="research_topic_id"
                                                    value="<?= (int)$topic['id'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="new_status"
                                                    value="<?= $topic['status']==='Active'?'Inactive':'Active' ?>"
                                                >

                                                <button
                                                    name="toggle_research_topic"
                                                    class="btn btn-sm <?= $topic['status']==='Active'?'btn-warning':'btn-success' ?>"
                                                    title="Activate / Deactivate"
                                                >
                                                    <i class="fa-solid fa-power-off"></i>
                                                </button>

                                            </form>

                                            <!-- Delete Topic -->
                                            <form
                                                method="post"
                                                class="d-inline"
                                                onsubmit="return confirm('Delete this research topic permanently?')"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="research_topic_id"
                                                    value="<?= (int)$topic['id'] ?>"
                                                >

                                                <button
                                                    name="delete_research_topic"
                                                    class="btn btn-sm btn-danger"
                                                    title="Delete"
                                                >
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                                <!-- Empty State -->
                                <?php if(!$research_admin_topics): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted">
                                            No research topics added yet.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Research Topic Modal -->
            <div
                class="modal fade"
                id="researchTopicModal"
                tabindex="-1"
                role="dialog"
                aria-hidden="true"
            >

                <div
                    class="modal-dialog modal-lg modal-dialog-scrollable"
                    role="document"
                >

                    <div class="modal-content">
                        <form
                            method="post"
                            enctype="multipart/form-data"
                            id="researchTopicForm"
                        >

                            <!-- Modal Header -->
                            <div class="modal-header">
                                <h5 class="modal-title" id="researchTopicModalTitle">
                                    Add Research Topic
                                </h5>

                                <button
                                    type="button"
                                    class="close"
                                    data-dismiss="modal"
                                >
                                    <span>&times;</span>
                                </button>
                            </div>

                            <!-- Modal Body -->
                            <div class="modal-body">

                                <!-- Hidden Fields -->
                                <input
                                    type="hidden"
                                    name="research_topic_id"
                                    id="researchTopicId"
                                    value="0"
                                >

                                <input
                                    type="hidden"
                                    name="old_topic_icon"
                                    id="researchOldTopicIcon"
                                    value=""
                                >

                                <!-- Language Tabs -->
                                <ul class="nav nav-tabs research-lang-tabs mb-3">
                                    <?php foreach($rlangs as $lc=>$ln): ?>
                                        <li class="nav-item">
                                            <button
                                                type="button"
                                                class="nav-link <?= $lc==='en'?'active':'' ?>"
                                                data-r-tab="topic-<?= $lc ?>"
                                            >
                                                <?= $ln ?>
                                            </button>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>

                                <!-- Language Content Panes -->
                                <?php foreach($rlangs as $lc=>$ln): ?>
                                    <div
                                        class="research-lang-pane <?= $lc==='en'?'active':'' ?>"
                                        id="topic-<?= $lc ?>"
                                    >

                                        <!-- Topic Title -->
                                        <div class="form-group">
                                            <label>Topic Title (<?= $ln ?>)</label>

                                            <input
                                                class="form-control"
                                                name="topic_title_<?= $lc ?>"
                                                id="topic_title_<?= $lc ?>"
                                                <?= $lc==='en'?'required':'' ?>
                                            >
                                        </div>

                                        <!-- Topic Description -->
                                        <div class="form-group">
                                            <label>Topic Description (<?= $ln ?>)</label>
                                            <textarea
                                                class="form-control"
                                                rows="3"
                                                name="topic_description_<?= $lc ?>"
                                                id="topic_description_<?= $lc ?>"
                                                <?= $lc==='en'?'required':'' ?>
                                                ></textarea>
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <!-- Topic Icon, Sort Order & Status -->
                                <div class="form-row">
                                    <div class="form-group col-md-6">

                                        <label>Topic Icon (JPG, PNG, WEBP, GIF)</label>

                                        <div class="research-file-picker">

                                            <input type="file"
                                                id="researchTopicIcon"
                                                class="research-file-input"
                                                name="topic_icon"
                                                accept="image/*">

                                            <label for="researchTopicIcon"
                                                class="research-browse-btn">
                                                Browse
                                            </label>

                                            <span class="research-file-name">
                                                No file chosen
                                            </span>

                                        </div>

                                        <img id="researchTopicPreview"
                                            class="research-preview icon-preview"
                                            alt="Selected icon preview">

                                    </div>

                                    <!-- Sort Order -->
                                    <div class="form-group col-md-3">
                                        <label>Sort Order</label>

                                        <input
                                            type="number"
                                            class="form-control"
                                            name="topic_sort_order"
                                            id="researchTopicOrder"
                                            min="1"
                                            value="1"
                                        >
                                    </div>

                                    <!-- Topic Status -->
                                    <div class="form-group col-md-3">
                                        <label>Status</label>
                                        <div class="research-status-row">
                                            <label class="research-switch">

                                                <input
                                                    type="checkbox"
                                                    name="topic_status"
                                                    id="researchTopicStatus"
                                                    checked
                                                >

                                                <span class="research-slider"></span>
                                            </label>

                                            <strong class="research-status-label">
                                                Active
                                            </strong>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Modal Footer -->
                            <div class="modal-footer">
                                <!-- Cancel Button -->
                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    data-dismiss="modal"
                                >
                                    <i class="fa-solid fa-xmark"></i>
                                    Cancel
                                </button>

                                <!-- Save Topic Button -->
                                <button
                                    type="submit"
                                    name="save_research_topic"
                                    class="btn btn-primary"
                                >
                                    <i class="fa-solid fa-floppy-disk"></i>
                                    Save Topic
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- ALUMNI EVENT -->
            <div id="wh-alumni" data-num="9" class="wh-sec card alumni-admin-card my-4">
                <div class="card-header alumni-admin-heading d-flex flex-wrap align-items-center justify-content-between">
                    <div>
                        <h4 class="mb-1">
                            <i class="fa-solid fa-calendar-days"></i> Alumni Event Management
                        </h4>
                        <small>Manage homepage alumni events in English, Bangla, French, Spanish and Russian.</small>
                    </div>
                    <button type="button" class="btn btn-primary" id="alumniAddNewBtn">
                        <i class="fa-solid fa-plus"></i> Add Event
                    </button>
                </div>

                <div class="card-body">
                    <?php if (!empty($alumni_admin_message)): ?>
                        <div class="alert alert-success">
                            <?= alumni_admin_e($alumni_admin_message) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($alumni_admin_error)): ?>
                        <div class="alert alert-danger">
                            <?= alumni_admin_e($alumni_admin_error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="alumni-settings-panel mb-4">
                        <div class="d-flex align-items-center flex-wrap justify-content-between">
                            <h5 class="mb-0">Section Visibility</h5>
                            <div class="alumni-status-control">
                                <label class="alumni-switch mb-0">
                                    <input
                                        type="checkbox"
                                        name="alumni_section_status"
                                        id="alumniSectionStatus"
                                        value="1"
                                        <?= (($alumni_admin_settings['status'] ?? 'Active') === 'Active') ? 'checked' : '' ?>
                                    >
                                    <span class="alumni-switch-slider"></span>
                                </label>
                                <span
                                    class="alumni-status-text <?= (($alumni_admin_settings['status'] ?? 'Active') === 'Active') ? 'is-active' : 'is-inactive' ?>"
                                    data-alumni-status-for="alumniSectionStatus"
                                >
                                    <?= (($alumni_admin_settings['status'] ?? 'Active') === 'Active') ? 'Active' : 'Inactive' ?>
                                </span>
                            </div>
                        </div>
                        <button type="submit" name="save_alumni_settings" value="1" class="btn btn-success mt-3">
                            <i class="fa-solid fa-floppy-disk"></i> Save Section Settings
                        </button>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover alumni-admin-table">
                            <thead>
                                <tr>
                                    <th style="width:60px">#</th>
                                    <th>Event</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Location</th>
                                    <th>Status</th>
                                    <th style="min-width:150px">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($alumni_admin_items as $index => $item): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td>
                                            <strong><?= alumni_admin_e($item['title_en']) ?></strong>
                                        </td>
                                        <td><?= alumni_admin_e(date('d M Y', strtotime($item['event_date']))) ?></td>
                                        <td><?= alumni_admin_e($item['event_time']) ?></td>
                                        <td><?= alumni_admin_e($item['location_en']) ?></td>
                                        <td>
                                            <span class="alumni-state-pill <?= $item['status'] === 'Active' ? 'is-active' : 'is-inactive' ?>">
                                                <?= alumni_admin_e($item['status']) ?>
                                            </span>
                                        </td>
                                        <td class="alumni-actions">
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-primary alumni-edit-btn"
                                                title="Edit"
                                                data-alumni="<?= alumni_admin_e(json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                                            >
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>

                                            <form method="post" class="d-inline">
                                                <input type="hidden" name="alumni_id" value="<?= (int)$item['id'] ?>">
                                                <input type="hidden" name="new_status" value="<?= $item['status'] === 'Active' ? 'Inactive' : 'Active' ?>">
                                                <button
                                                    type="submit"
                                                    name="toggle_alumni_status"
                                                    value="1"
                                                    class="btn btn-sm <?= $item['status'] === 'Active' ? 'btn-warning' : 'btn-success' ?>"
                                                    title="<?= $item['status'] === 'Active' ? 'Deactivate' : 'Activate' ?>"
                                                >
                                                    <i class="fa-solid fa-power-off"></i>
                                                </button>
                                            </form>

                                            <form
                                                method="post"
                                                class="d-inline"
                                                onsubmit="return confirm('Delete this Alumni Event permanently?')"
                                            >
                                                <input type="hidden" name="alumni_id" value="<?= (int)$item['id'] ?>">
                                                <button
                                                    type="submit"
                                                    name="delete_alumni_item"
                                                    value="1"
                                                    class="btn btn-sm btn-danger"
                                                    title="Delete"
                                                >
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                                <?php if (empty($alumni_admin_items)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">No Alumni Events have been added yet.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="alumniEventModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                    <div class="modal-content">
                        <form method="post" id="alumniEventForm">
                            <div class="modal-header">
                                <h5 class="modal-title" id="alumniModalTitle">Add Alumni Event</h5>
                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>

                            <div class="modal-body">
                                <input type="hidden" name="alumni_id" id="alumniId" value="0">

                                <ul class="nav nav-tabs alumni-language-tabs mb-3">
                                    <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'] as $code => $label): ?>
                                        <li class="nav-item">
                                            <button type="button" class="nav-link <?= $code === 'en' ? 'active' : '' ?>" data-alumni-tab="<?= $code ?>">
                                                <?= $label ?>
                                            </button>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>

                                <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'] as $code => $label): ?>
                                    <div class="alumni-language-pane <?= $code === 'en' ? 'active' : '' ?>" id="alumni-pane-<?= $code ?>">
                                        <div class="form-group">
                                            <label>Event Title (<?= $label ?>) <?= $code === 'en' ? '*' : '' ?></label>
                                            <input
                                                type="text"
                                                class="form-control"
                                                name="alumni_title_<?= $code ?>"
                                                id="alumni_title_<?= $code ?>"
                                                <?= $code === 'en' ? 'required' : '' ?>
                                            >
                                        </div>

                                        <div class="form-group">
                                            <label>Event Description (<?= $label ?>)</label>
                                            <textarea
                                                class="form-control"
                                                rows="2"
                                                name="alumni_description_<?= $code ?>"
                                                id="alumni_description_<?= $code ?>"
                                            ></textarea>
                                        </div>

                                        <div class="form-group">
                                            <label>Location (<?= $label ?>)</label>
                                            <input
                                                type="text"
                                                class="form-control"
                                                name="alumni_location_<?= $code ?>"
                                                id="alumni_location_<?= $code ?>"
                                            >
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <div class="form-row">
                                    <div class="form-group col-md-4">
                                        <label>Event Date *</label>
                                        <input
                                            type="date"
                                            class="form-control"
                                            name="alumni_event_date"
                                            id="alumniEventDate"
                                            required
                                        >
                                    </div>

                                    <div class="form-group col-md-4">
                                        <label>Event Time</label>
                                        <input
                                            type="text"
                                            class="form-control"
                                            name="alumni_event_time"
                                            id="alumniEventTime"
                                            placeholder="10:30 am"
                                        >
                                    </div>

                                    <div class="form-group col-md-4">
                                        <label>Sort Order</label>
                                        <input
                                            type="number"
                                            class="form-control"
                                            name="alumni_sort_order"
                                            id="alumniSortOrder"
                                            min="1"
                                            value="1"
                                        >
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Event URL (optional)</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        name="alumni_event_url"
                                        id="alumniEventUrl"
                                        placeholder="alumni-event-details.php"
                                    >
                                </div>

                                <div class="alumni-status-control mt-2">
                                    <label class="alumni-switch mb-0">
                                        <input type="checkbox" name="alumni_status" id="alumniStatus" value="1" checked>
                                        <span class="alumni-switch-slider"></span>
                                    </label>
                                    <span class="alumni-status-text is-active" data-alumni-status-for="alumniStatus">Active</span>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                                    <i class="fa-solid fa-xmark"></i> Cancel
                                </button>
                                <button type="submit" name="save_alumni_item" value="1" class="btn btn-primary">
                                    <i class="fa-solid fa-floppy-disk"></i> <span id="alumniSaveText">Save Event</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- NOTICE BOARD -->
            <div id="wh-notice" data-num="10" class="wh-sec card notice-admin-card my-4">
                <div class="card-header notice-admin-heading d-flex flex-wrap align-items-center justify-content-between">
                    <div>
                        <h4 class="mb-1">
                            <i class="fa-solid fa-bullhorn mr-2"></i> Notice Board Management
                        </h4>
                        <small>Manage homepage notices in five languages.</small>
                    </div>
                    <button type="button" class="btn btn-primary" id="noticeAddNewBtn">
                        <i class="fa-solid fa-plus"></i> Add Notice
                    </button>
                </div>

                <div class="card-body">
                    <?php if (!empty($notice_admin_message)): ?>
                        <div class="alert alert-success">
                            <?= notice_admin_e($notice_admin_message) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($notice_admin_error)): ?>
                        <div class="alert alert-danger">
                            <?= notice_admin_e($notice_admin_error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="notice-settings-panel mb-4">
                        <div class="d-flex align-items-center justify-content-between flex-wrap mb-3">
                            <h5 class="mb-0">
                                <i class="fa-solid fa-sliders"></i> Section Settings
                            </h5>
                            <div class="notice-status-control">
                                <label class="notice-switch mb-0">
                                    <input
                                        type="checkbox"
                                        name="notice_section_status"
                                        id="noticeSectionStatus"
                                        value="1"
                                        <?= (($notice_admin_settings['status'] ?? 'Active') === 'Active') ? 'checked' : '' ?>
                                    >
                                    <span class="notice-switch-slider"></span>
                                </label>
                                <span
                                    class="notice-status-text <?= (($notice_admin_settings['status'] ?? 'Active') === 'Active') ? 'is-active' : 'is-inactive' ?>"
                                    data-status-for="noticeSectionStatus"
                                >
                                    <?= (($notice_admin_settings['status'] ?? 'Active') === 'Active') ? 'Active' : 'Inactive' ?>
                                </span>
                            </div>
                        </div>

                        <ul class="nav nav-tabs notice-language-tabs mb-3" role="tablist">
                            <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'] as $code => $label): ?>
                                <li class="nav-item">
                                    <button type="button" class="nav-link <?= $code === 'en' ? 'active' : '' ?>" data-notice-tab="settings-<?= $code ?>">
                                        <?= $label ?>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'] as $code => $label): ?>
                            <div class="notice-language-pane <?= $code === 'en' ? 'active' : '' ?>" id="settings-<?= $code ?>">
                                <div class="form-group mb-2">
                                    <label>Section Title (<?= $label ?>)</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        name="notice_section_title_<?= $code ?>"
                                        value="<?= notice_admin_e($notice_admin_settings['title_' . $code] ?? '') ?>"
                                        <?= $code === 'en' ? 'required' : '' ?>
                                    >
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <button type="submit" name="save_notice_settings" value="1" class="btn btn-success mt-2">
                            <i class="fa-solid fa-floppy-disk"></i> Save Section Settings
                        </button>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover notice-admin-table">
                            <thead>
                                <tr>
                                    <th style="width:65px">#</th>
                                    <th>Notice</th>
                                    <th>Category</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th style="min-width:190px">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($notice_admin_items as $index => $item): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td>
                                            <div class="notice-table-title"><?= notice_admin_e($item['title_en']) ?></div>
                                            <?php if (!empty($item['attachment_path'])): ?>
                                                <small class="text-muted">
                                                    <i class="fa-regular fa-image"></i> Image attached
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="notice-category-pill category-<?= notice_admin_e($item['category']) ?>">
                                                <?= ucfirst(notice_admin_e($item['category'])) ?>
                                            </span>
                                        </td>
                                        <td><?= notice_admin_e(date('d M Y', strtotime($item['notice_date']))) ?></td>
                                        <td>
                                            <span class="notice-state-pill <?= $item['status'] === 'Active' ? 'is-active' : 'is-inactive' ?>">
                                                <?= notice_admin_e($item['status']) ?>
                                            </span>
                                        </td>
                                        <td class="notice-actions">
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-primary notice-edit-btn"
                                                title="Edit"
                                                data-notice="<?= notice_admin_e(json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                                            >
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>

                                            <form method="post" class="d-inline">
                                                <input type="hidden" name="notice_id" value="<?= (int)$item['id'] ?>">
                                                <input type="hidden" name="new_status" value="<?= $item['status'] === 'Active' ? 'Inactive' : 'Active' ?>">
                                                <button
                                                    type="submit"
                                                    name="toggle_notice_status"
                                                    value="1"
                                                    class="btn btn-sm <?= $item['status'] === 'Active' ? 'btn-warning' : 'btn-success' ?>"
                                                    title="<?= $item['status'] === 'Active' ? 'Deactivate' : 'Activate' ?>"
                                                >
                                                    <i class="fa-solid fa-power-off"></i>
                                                </button>
                                            </form>

                                            <form
                                                method="post"
                                                class="d-inline"
                                                onsubmit="return confirm('Delete this notice permanently?')"
                                            >
                                                <input type="hidden" name="notice_id" value="<?= (int)$item['id'] ?>">
                                                <button
                                                    type="submit"
                                                    name="delete_notice_item"
                                                    value="1"
                                                    class="btn btn-sm btn-danger"
                                                    title="Delete"
                                                >
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                                <?php if (empty($notice_admin_items)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">No notices have been added yet.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="noticeItemModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                    <div class="modal-content">
                        <form method="post" id="noticeItemForm">
                            <div class="modal-header">
                                <h5 class="modal-title" id="noticeItemModalTitle">Add Notice</h5>
                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>

                            <div class="modal-body">
                                <input type="hidden" name="notice_id" id="noticeId" value="0">

                                <ul class="nav nav-tabs notice-language-tabs mb-3" role="tablist">
                                    <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'] as $code => $label): ?>
                                        <li class="nav-item">
                                            <button type="button" class="nav-link <?= $code === 'en' ? 'active' : '' ?>" data-notice-tab="form-<?= $code ?>">
                                                <?= $label ?>
                                            </button>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>

                                <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'] as $code => $label): ?>
                                    <div class="notice-language-pane <?= $code === 'en' ? 'active' : '' ?>" id="form-<?= $code ?>">
                                        <div class="form-group">
                                            <label>Notice Title (<?= $label ?>) <?= $code === 'en' ? '*' : '' ?></label>
                                            <input
                                                type="text"
                                                class="form-control"
                                                name="notice_title_<?= $code ?>"
                                                id="notice_title_<?= $code ?>"
                                                <?= $code === 'en' ? 'required' : '' ?>
                                            >
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <div class="form-row">
                                    <div class="form-group col-md-4">
                                        <label>Notice Category</label>
                                        <select class="form-control" name="notice_category" id="noticeCategory">
                                            <option value="latest">Latest</option>
                                            <option value="exam">Exam</option>
                                            <option value="admission">Admission</option>
                                        </select>
                                    </div>

                                    <div class="form-group col-md-4">
                                        <label>Notice Date</label>
                                        <input
                                            type="date"
                                            class="form-control"
                                            name="notice_date"
                                            id="noticeDate"
                                            required
                                        >
                                    </div>

                                    <div class="form-group col-md-4">
                                        <label>Sort Order</label>
                                        <input
                                            type="number"
                                            class="form-control"
                                            name="notice_sort_order"
                                            id="noticeSortOrder"
                                            min="1"
                                            value="1"
                                        >
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Detail Page URL</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        name="notice_detail_url"
                                        id="noticeDetailUrl"
                                        value="notice-details.php"
                                        placeholder="notice-details.php"
                                    >
                                </div>

                                <div class="notice-status-control mt-2">
                                    <label class="notice-switch mb-0">
                                        <input type="checkbox" name="notice_status" id="noticeStatus" value="1" checked>
                                        <span class="notice-switch-slider"></span>
                                    </label>
                                    <span class="notice-status-text is-active" data-status-for="noticeStatus">Active</span>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                                    <i class="fa-solid fa-xmark"></i> Cancel
                                </button>
                                <button type="submit" name="save_notice_item" value="1" class="btn btn-primary">
                                    <i class="fa-solid fa-floppy-disk"></i> <span id="noticeSaveButtonText">Save Notice</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- TESTIMONIAL -->
            <div id="wh-testimonials" data-num="11" class="wh-sec card mt-4 testimonial-admin-card">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                        <h4 class="mb-0">
                            <i class="fa-solid fa-comments mr-2"></i>Homepage Testimonials
                        </h4>
                        <span class="badge <?= (($testi_admin_settings['status'] ?? 'Inactive') === 'Active') ? 'badge-success' : 'badge-secondary' ?>">
                            <?= testi_admin_e($testi_admin_settings['status'] ?? 'Not configured') ?>
                        </span>
                    </div>

                    <?php if (!empty($testi_admin_message)): ?>
                        <div class="alert alert-success">
                            <?= testi_admin_e($testi_admin_message) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($testi_admin_error)): ?>
                        <div class="alert alert-danger">
                            <?= testi_admin_e($testi_admin_error) ?>
                        </div>
                    <?php endif; ?>

                    <h5 class="mb-3">Section Settings</h5>
                    <form method="post" enctype="multipart/form-data" id="testiSettingsForm">
                        <div class="testi-tabs mb-3">
                            <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'] as $c => $label): ?>
                                <button type="button" class="testi-tab <?= $c === 'en' ? 'active' : '' ?>" data-tab="<?= $c ?>">
                                    <?= $label ?>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'] as $c => $label): ?>
                            <div class="testi-pane <?= $c === 'en' ? 'active' : '' ?>" data-pane="<?= $c ?>">
                                <label>Section Heading (<?= $label ?>)</label>
                                <input
                                    class="form-control mb-3"
                                    name="testi_section_title_<?= $c ?>"
                                    value="<?= testi_admin_e($testi_admin_settings['title_' . $c] ?? ($c === 'en' ? 'Student Feedback' : '')) ?>"
                                    <?= $c === 'en' ? 'required' : '' ?>
                                >
                            </div>
                        <?php endforeach; ?>

                        <div class="wh-media-row">
                            <div class="wh-media-frame">
                                <img
                                    id="testiMainPreview"
                                    class="testi-image-preview"
                                    src="../<?= testi_admin_e($testi_admin_settings['main_image'] ?? 'assets/images/testimonial/testimonial-big.jpg') ?>"
                                    alt="Main testimonial image preview"
                                >
                            </div>

                            <div class="wh-media-fields">
                                <div class="form-group">
                                    <label>Large Testimonial Image</label>
                                    <input
                                        type="file"
                                        class="form-control"
                                        name="testi_main_image"
                                        id="testiMainImage"
                                        accept="image/jpeg,image/png,image/webp"
                                    >
                                    <small class="text-muted">JPG, PNG or WEBP, maximum 5 MB. Leave empty to keep current image.</small>
                                </div>

                                <div class="form-group">
                                    <label>YouTube Video URL</label>
                                    <input
                                        type="url"
                                        class="form-control"
                                        name="testi_video_url"
                                        value="<?= testi_admin_e($testi_admin_settings['video_url'] ?? '') ?>"
                                        placeholder="https://www.youtube.com/watch?v=..."
                                    >
                                    <small class="text-muted">Leave blank to hide the video link.</small>
                                </div>
                            </div>
                        </div>

                        <div class="testi-status-line">
                            <label class="testi-switch">
                                <input
                                    type="checkbox"
                                    name="testi_section_status"
                                    value="1"
                                    <?= (($testi_admin_settings['status'] ?? 'Active') === 'Active') ? 'checked' : '' ?>
                                >
                                <span class="testi-slider"></span>
                            </label>
                            <strong class="testi-status-text"></strong>
                            <small class="text-muted">Show or hide the complete testimonial section on homepage.</small>
                        </div>

                        <button type="submit" name="save_testimonial_settings" class="btn btn-primary mt-3">
                            <i class="fa-solid fa-pen-to-square mr-1"></i> Update Section
                        </button>
                    </form>
                    <br>

                    <hr class="my-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">Testimonial Items</h5>
                        <button type="button" class="btn btn-primary" id="testiAddNew">
                            <i class="fa-solid fa-plus mr-1"></i> Add Testimonial
                        </button>
                    </div>

                    <form method="post" enctype="multipart/form-data" id="testiItemForm" class="testi-item-form">
                        <input type="hidden" name="testimonial_id" id="testimonial_id" value="0">
                        <input type="hidden" name="old_testimonial_image" id="old_testimonial_image" value="">

                        <div class="testi-tabs mb-3">
                            <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'] as $c => $label): ?>
                                <button type="button" class="testi-tab <?= $c === 'en' ? 'active' : '' ?>" data-tab="item-<?= $c ?>">
                                    <?= $label ?>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <?php foreach (['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'] as $c => $label): ?>
                            <div class="testi-pane <?= $c === 'en' ? 'active' : '' ?>" data-pane="item-<?= $c ?>">
                                <div class="form-group">
                                    <label>Review / Testimonial (<?= $label ?>)</label>
                                    <textarea
                                        class="form-control"
                                        rows="3"
                                        name="testimonial_text_<?= $c ?>"
                                        id="testimonial_text_<?= $c ?>"
                                        <?= $c === 'en' ? 'required' : '' ?>
                                    ></textarea>
                                </div>

                                <div class="form-row">
                                    <div class="form-group col-md-6">
                                        <label>Student Name (<?= $label ?>)</label>
                                        <input
                                            class="form-control"
                                            name="student_name_<?= $c ?>"
                                            id="student_name_<?= $c ?>"
                                            <?= $c === 'en' ? 'required' : '' ?>
                                        >
                                    </div>

                                    <div class="form-group col-md-6">
                                        <label>Student Position (<?= $label ?>)</label>
                                        <input
                                            class="form-control"
                                            name="student_position_<?= $c ?>"
                                            id="student_position_<?= $c ?>"
                                        >
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label>Student Photo</label>
                                <input
                                    type="file"
                                    class="form-control"
                                    name="testimonial_author_image"
                                    id="testiAuthorImage"
                                    accept="image/jpeg,image/png,image/webp"
                                >
                                <small class="text-muted">JPG, PNG or WEBP, max 5 MB.</small>
                                <img id="testiAuthorPreview" class="testi-author-preview d-none" alt="Student photo preview">
                            </div>

                            <div class="form-group col-md-2">
                                <label>Rating (0–5)</label>
                                <input
                                    type="number"
                                    min="0"
                                    max="5"
                                    step="0.1"
                                    class="form-control"
                                    name="testimonial_rating"
                                    id="testimonial_rating"
                                    value="4.5"
                                >
                            </div>

                            <div class="form-group col-md-3">
                                <label>Review Count</label>
                                <input
                                    type="number"
                                    min="0"
                                    class="form-control"
                                    name="testimonial_review_count"
                                    id="testimonial_review_count"
                                    value="112"
                                >
                            </div>

                            <div class="form-group col-md-3">
                                <label>Sort Order</label>
                                <input
                                    type="number"
                                    min="1"
                                    class="form-control"
                                    name="testimonial_sort_order"
                                    id="testimonial_sort_order"
                                    value="1"
                                >
                            </div>
                        </div>

                        <div class="testi-status-line">
                            <label class="testi-switch">
                                <input type="checkbox" name="testimonial_status" id="testimonial_status" value="1" checked>
                                <span class="testi-slider"></span>
                            </label>
                            <strong class="testi-status-text"></strong>
                            <small class="text-muted">Only Active testimonials appear on homepage.</small>
                        </div>

                        <div class="mt-3">
                            <button type="submit" name="save_testimonial_item" class="btn btn-primary">
                                <i class="fa-solid fa-pen-to-square mr-1"></i> <span id="testiSaveLabel">Save Testimonial</span>
                            </button>
                            <button type="button" class="btn btn-light" id="testiCancel">
                                <i class="fa-solid fa-xmark mr-1"></i> Cancel
                            </button>
                        </div>
                    </form>

                    <hr class="my-4">
                    <h5 class="mb-3">Saved Testimonials</h5>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover">
                            <thead class="thead-light">
                                <tr>
                                    <th>Order</th>
                                    <th>Photo</th>
                                    <th>Student</th>
                                    <th>Rating</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($testi_admin_items)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted">No testimonials added yet.</td>
                                    </tr>
                                <?php endif; ?>

                                <?php foreach ($testi_admin_items as $item): ?>
                                    <tr>
                                        <td><?= (int)$item['sort_order'] ?></td>
                                        <td>
                                            <?php if (!empty($item['author_image'])): ?>
                                                <img
                                                    class="testi-table-thumb"
                                                    src="../<?= testi_admin_e($item['author_image']) ?>"
                                                    alt=""
                                                >
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?= testi_admin_e($item['student_name_en']) ?><br>
                                            <small class="text-muted"><?= testi_admin_e(mb_strimwidth($item['testimonial_text_en'], 0, 90, '…')) ?></small>
                                        </td>
                                        <td><?= number_format((float)$item['rating'], 1) ?> / 5</td>
                                        <td>
                                            <form method="post" class="testi-toggle-form">
                                                <input type="hidden" name="testimonial_id" value="<?= (int)$item['id'] ?>">
                                                <input type="hidden" name="new_status" value="<?= $item['status'] === 'Active' ? 'Inactive' : 'Active' ?>">
                                                <input type="hidden" name="toggle_testimonial_status" value="1">
                                                <label class="testi-switch">
                                                    <input type="checkbox" class="testi-row-toggle" <?= $item['status'] === 'Active' ? 'checked' : '' ?>>
                                                    <span class="testi-slider"></span>
                                                </label>
                                                <strong class="testi-row-status <?= $item['status'] === 'Active' ? 'is-active' : 'is-inactive' ?>">
                                                    <?= testi_admin_e($item['status']) ?>
                                                </strong>
                                            </form>
                                        </td>
                                        <td class="text-nowrap">
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-primary testi-edit"
                                                title="Edit"
                                                data-item='<?= testi_admin_e(json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>'
                                            >
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>

                                            <form
                                                method="post"
                                                class="d-inline"
                                                onsubmit="return confirm('Delete this testimonial?');"
                                            >
                                                <input type="hidden" name="testimonial_id" value="<?= (int)$item['id'] ?>">
                                                <button
                                                    type="submit"
                                                    name="delete_testimonial_item"
                                                    class="btn btn-sm btn-danger"
                                                    title="Delete"
                                                >
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- BLOG ADMIN UI BLOCK -->
            <div class="blog-admin-wrap my-4">
                <div id="wh-blog" data-num="12" class="wh-sec card shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
                            <h4 class="mb-2">
                                <i class="fa-solid fa-blog"></i> Homepage Blog Management
                            </h4>
                            <span class="badge <?= (($blog_admin_settings['status'] ?? 'Inactive') === 'Active') ? 'bg-success' : 'bg-secondary' ?>">
                                <?= blog_admin_e($blog_admin_settings['status'] ?? 'Inactive') ?>
                            </span>
                        </div>

                        <?php if ($blog_admin_message): ?>
                            <div class="alert alert-success">
                                <?= blog_admin_e($blog_admin_message) ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($blog_admin_error): ?>
                            <div class="alert alert-danger">
                                <?= blog_admin_e($blog_admin_error) ?>
                            </div>
                        <?php endif; ?>

                        <h5 class="mb-3">Blog Section Settings</h5>
                        <form method="post" class="blog-section-form">
                            <div class="blog-tabs mb-3">
                                <?php foreach ($blog_admin_langs as $code => $label): ?>
                                    <button type="button" class="blog-tab <?= $code === 'en' ? 'active' : '' ?>" data-blog-tab="section-<?= $code ?>">
                                        <?= $label ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <?php foreach ($blog_admin_langs as $code => $label): ?>
                                <div class="blog-pane <?= $code === 'en' ? 'active' : '' ?>" data-blog-pane="section-<?= $code ?>">
                                    <div class="form-group">
                                        <label>Section Title (<?= $label ?>)</label>
                                        <input
                                            class="form-control"
                                            name="blog_section_title_<?= $code ?>"
                                            value="<?= blog_admin_e($blog_admin_settings['title_' . $code] ?? '') ?>"
                                            <?= $code === 'en' ? 'required' : '' ?>
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label>Section Description (<?= $label ?>)</label>
                                        <textarea
                                            class="form-control"
                                            rows="2"
                                            name="blog_section_description_<?= $code ?>"
                                        ><?= blog_admin_e($blog_admin_settings['description_' . $code] ?? '') ?></textarea>
                                    </div>

                                    <div class="form-group">
                                        <label>View All Text (<?= $label ?>)</label>
                                        <input
                                            class="form-control"
                                            name="blog_view_all_text_<?= $code ?>"
                                            value="<?= blog_admin_e($blog_admin_settings['view_all_text_' . $code] ?? '') ?>"
                                        >
                                    </div>
                                </div>
                            <?php endforeach; ?>

                            <div class="form-row">
                                <div class="form-group col-md-8">
                                    <label>View All URL</label>
                                    <input
                                        class="form-control"
                                        name="blog_view_all_url"
                                        value="<?= blog_admin_e($blog_admin_settings['view_all_url'] ?? 'blog.php') ?>"
                                        required
                                    >
                                </div>

                                <div class="form-group col-md-4">
                                    <label>Section Status</label>
                                    <div class="blog-status-line">
                                        <label class="blog-switch">
                                            <input
                                                type="checkbox"
                                                name="blog_section_status"
                                                <?= (($blog_admin_settings['status'] ?? 'Active') === 'Active') ? 'checked' : '' ?>
                                            >
                                            <span class="blog-slider"></span>
                                        </label>
                                        <strong class="blog-status-text">Active</strong>
                                    </div>
                                </div>
                            </div>

                            <button type="submit" name="save_blog_settings" class="btn btn-primary">
                                <i class="fa-solid fa-rotate"></i> Update Section
                            </button>
                        </form>
                        <br>

                        <hr class="my-4">

                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
                            <h5 class="mb-2">
                                Posts on the Home Page <small class="text-muted">(first post large, next three small)</small>
                            </h5>
                            <div class="d-flex flex-wrap mb-2" style="gap:8px">
                                <a href="web-blog.php" class="btn btn-primary">
                                    <i class="fa-solid fa-plus"></i> Add / Edit Blog Posts
                                </a>
                                <a href="web-blog-details.php" class="btn btn-outline-primary">
                                    <i class="fa-solid fa-file-lines"></i> Edit Articles
                                </a>
                            </div>
                        </div>

                        <div class="alert alert-info">
                            <i class="fa-solid fa-circle-info"></i>
                            These posts come from the <strong>Blog page</strong> by themselves: the newest 4 active posts by publish date, in the same order as the Blog page.
                            Add a post or change its date, image or status in <a href="web-blog.php">Blog Page</a> and the home page and the home footer change with it.
                            Each post opens its own article (blog-details.php?id=ID).
                        </div>

                        <?php if ($blog_admin_posts_error !== ''): ?>
                            <div class="alert alert-danger">
                                <?= blog_admin_e($blog_admin_posts_error) ?>
                            </div>
                        <?php endif; ?>

                        <div class="table-responsive">
                            <table class="table table-bordered table-hover blog-posts-table">
                                <thead>
                                    <tr>
                                        <th>Position</th>
                                        <th>Image</th>
                                        <th>Title (English)</th>
                                        <th>Published</th>
                                        <th>Post ID</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($blog_admin_home_posts)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted">
                                                No active posts on the Blog page yet. <a href="web-blog.php">Add a post</a> and it will show here.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($blog_admin_home_posts as $position => $post): ?>
                                            <tr>
                                                <td>
                                                    <?php if ($position === 0): ?>
                                                        <span class="badge bg-primary badge-primary">Large</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary badge-secondary">Small <?= (int)$position ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <img
                                                        src="../<?= blog_admin_e($post['image'] !== '' ? $post['image'] : 'assets/images/blog/01.jpg') ?>"
                                                        class="blog-table-thumb"
                                                        style="width:80px;height:56px;object-fit:cover;border-radius:4px"
                                                        alt=""
                                                    >
                                                </td>
                                                <td><?= blog_admin_e($post['title_en']) ?></td>
                                                <td><?= blog_admin_e(date('M d, Y', strtotime($post['published_at']))) ?></td>
                                                <td>#<?= (int)$post['id'] ?></td>
                                                <td class="blog-action-cell">
                                                    <a
                                                        href="../blog-details.php?id=<?= (int)$post['id'] ?>"
                                                        target="_blank"
                                                        rel="noopener"
                                                        class="btn btn-sm btn-outline-secondary"
                                                        title="View on website"
                                                    >
                                                        <i class="fa-solid fa-eye"></i>
                                                    </a>
                                                    <a
                                                        href="web-blog-details.php?edit=<?= (int)$post['id'] ?>#bdp-editor"
                                                        class="btn btn-sm btn-outline-primary"
                                                        title="Edit article"
                                                    >
                                                        <i class="fa-solid fa-pen-to-square"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <small class="text-muted d-block">Active posts on the Blog page: <?= (int)$blog_admin_active_total ?></small>
                    </div>
                </div>
            </div>
            <!-- BLOG ADMIN UI BLOCK END -->

            <div id="brandSliderManagement" data-num="13" class="wh-sec card shadow-sm my-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h4 class="mb-0">
                        <i class="fa-solid fa-images mr-2"></i> Homepage Brand Slider Management
                    </h4>
                    <span class="badge badge-primary"><?= count($brand_admin_items) ?> Logos</span>
                </div>

                <div class="card-body">
                    <?php if ($brand_admin_message !== ''): ?>
                        <div class="alert alert-success">
                            <?= brand_admin_e($brand_admin_message) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($brand_admin_error !== ''): ?>
                        <div class="alert alert-danger">
                            <?= brand_admin_e($brand_admin_error) ?>
                        </div>
                    <?php endif; ?>

                    <?php
                    $editing = !empty($brand_admin_edit);
                    $brandForm = $brand_admin_edit ?: [];
                    ?>
                    <h5 class="mb-3"><?= $editing ? 'Edit Brand Logo' : 'Add New Brand Logo' ?></h5>

                    <form method="POST" enctype="multipart/form-data" id="brandSliderForm">
                        <input type="hidden" name="brand_id" value="<?= (int)($brandForm['id'] ?? 0) ?>">

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label for="brandLogoFile">Choose Brand Logo</label>
                                <div class="brand-file-picker">
                                    <input
                                        type="file"
                                        name="logo_image"
                                        id="brandLogoFile"
                                        accept=".svg,.png,.jpg,.jpeg,.webp,image/svg+xml,image/png,image/jpeg,image/webp"
                                        <?= $editing ? '' : 'required' ?>
                                    >
                                    <label for="brandLogoFile">
                                        <i class="fa-solid fa-folder-open"></i> Choose File
                                    </label>
                                    <span id="brandLogoFileName"><?= $editing ? brand_admin_e(basename($brandForm['logo_image'])) . ' (current)' : 'No file chosen' ?></span>
                                </div>
                                <small class="text-muted">SVG, PNG, JPG or WEBP. Maximum 3 MB. Leave empty to keep the current logo.</small>
                                <img
                                    id="brandLogoPreview"
                                    class="brand-logo-preview"
                                    alt="Logo preview"
                                    src="<?= $editing ? '../' . brand_admin_e($brandForm['logo_image']) : '' ?>"
                                    style="<?= $editing ? '' : 'display:none' ?>"
                                >
                            </div>

                            <div class="form-group col-md-6">
                                <label for="brandWebsiteUrl">Website URL <small class="text-muted">(optional)</small></label>
                                <input
                                    type="url"
                                    class="form-control"
                                    name="website_url"
                                    id="brandWebsiteUrl"
                                    placeholder="https://example.com"
                                    value="<?= brand_admin_e($brandForm['website_url'] ?? '') ?>"
                                >
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Status</label>
                                    <div class="brand-status-line">
                                        <label class="brand-switch">
                                            <input
                                                type="checkbox"
                                                name="brand_status"
                                                id="brandStatus"
                                                <?= ($brandForm['status'] ?? 'Active') === 'Active' ? 'checked' : '' ?>
                                            >
                                            <span class="brand-slider"></span>
                                        </label>
                                        <strong id="brandStatusText" class="<?= ($brandForm['status'] ?? 'Active') === 'Active' ? 'text-success' : 'text-secondary' ?>">
                                            <?= brand_admin_e($brandForm['status'] ?? 'Active') ?>
                                        </strong>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="brandSortOrder">Sort Order</label>
                                    <input
                                        type="number"
                                        min="0"
                                        class="form-control"
                                        name="sort_order"
                                        id="brandSortOrder"
                                        value="<?= (int)($brandForm['sort_order'] ?? 1) ?>"
                                    >
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap" style="gap:8px">
                            <?php if ($editing): ?>
                                <a class="btn btn-secondary" href="web-home.php#brandSliderManagement">
                                    <i class="fa-solid fa-xmark"></i> Cancel
                                </a>
                            <?php else: ?>
                                <button type="button" class="btn btn-secondary" id="brandFormCancel">
                                    <i class="fa-solid fa-xmark"></i> Cancel
                                </button>
                            <?php endif; ?>

                            <button class="btn btn-primary" type="submit" name="save_brand_slider">
                                <i class="fa-solid <?= $editing ? 'fa-rotate' : 'fa-plus' ?>"></i>
                                <?= $editing ? 'Update Logo' : 'Add Brand Logo' ?>
                            </button>
                        </div>
                    </form>

                    <hr>
                    <h5 class="mb-3">Existing Brand Logos</h5>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover">
                            <thead>
                                <tr>
                                    <th>SL</th>
                                    <th>Logo</th>
                                    <th>Website</th>
                                    <th>Order</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($brand_admin_items)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted">No brand logos added yet.</td>
                                    </tr>
                                <?php endif; ?>

                                <?php foreach ($brand_admin_items as $index => $brand): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td>
                                            <img
                                                class="brand-table-thumb"
                                                src="../<?= brand_admin_e($brand['logo_image']) ?>"
                                                alt="Brand logo"
                                            >
                                        </td>
                                        <td>
                                            <?php if (!empty($brand['website_url'])): ?>
                                                <a href="<?= brand_admin_e($brand['website_url']) ?>" target="_blank" rel="noopener noreferrer">Visit website</a>
                                            <?php else: ?>—<?php endif; ?>
                                        </td>
                                        <td><?= (int)$brand['sort_order'] ?></td>
                                        <td>
                                            <form method="POST" class="brand-row-status-form">
                                                <input type="hidden" name="brand_id" value="<?= (int)$brand['id'] ?>">
                                                <input type="hidden" name="toggle_brand_status" value="1">
                                                <input type="hidden" name="new_status" value="<?= $brand['status'] === 'Active' ? 'Inactive' : 'Active' ?>">
                                                <label class="brand-status-line">
                                                    <span class="brand-switch">
                                                        <input type="checkbox" class="brand-row-toggle" <?= $brand['status'] === 'Active' ? 'checked' : '' ?>>
                                                        <span class="brand-slider"></span>
                                                    </span>
                                                    <strong class="<?= $brand['status'] === 'Active' ? 'text-success' : 'text-secondary' ?>">
                                                        <?= brand_admin_e($brand['status']) ?>
                                                    </strong>
                                                </label>
                                            </form>
                                        </td>
                                        <td class="text-nowrap">
                                            <a class="btn btn-sm btn-info" title="Edit" href="web-home.php?edit_brand=<?= (int)$brand['id'] ?>#brandSliderManagement">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </a>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this brand logo?');">
                                                <input type="hidden" name="brand_id" value="<?= (int)$brand['id'] ?>">
                                                <button class="btn btn-sm btn-danger" type="submit" name="delete_brand_slider" title="Delete">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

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
        var editButtons = document.querySelectorAll(".edit-slide-btn");
        editButtons.forEach(function (btn) {
            btn.addEventListener("click", function () {
                document.getElementById("slide_id").value = this.dataset.id || "";
                document.getElementById("connect_key").value = this.dataset.connect || "index#hero";
                document.getElementById("subtitle").value = this.dataset.subtitle || "";
                document.getElementById("title").value = this.dataset.title || "";
                document.getElementById("description").value = this.dataset.description || "";
                document.getElementById("button_text").value = this.dataset.button_text || "";
                document.getElementById("button_link").value = this.dataset.button_link || "javascript:void(0);";
                document.getElementById("old_bg_image").value = this.dataset.bg_image || "";
                document.getElementById("effect").value = this.dataset.effect || "fade";
                document.getElementById("speed").value = this.dataset.speed || "1000";
                document.getElementById("delay_ms").value = this.dataset.delay || "7000";
                document.getElementById("loop_enabled").value = this.dataset.loop || "0";
                document.getElementById("nav_enabled").value = this.dataset.nav || "1";
                document.getElementById("sort_order").value = this.dataset.order || "1";
                document.getElementById("status").value = this.dataset.status || "Active";

                if (window.jQuery) {
                    $('#slideModal').modal('show');
                }
            });
        });

        var addBtn = document.getElementById("addSlideBtn");
        if (addBtn) {
            addBtn.addEventListener("click", function () {
                document.getElementById("slide_id").value = "";
                document.getElementById("old_bg_image").value = "";
                document.getElementById("connect_key").value = "index#hero";
                document.getElementById("subtitle").value = "";
                document.getElementById("title").value = "";
                document.getElementById("description").value = "";
                document.getElementById("button_text").value = "";
                document.getElementById("button_link").value = "javascript:void(0);";
                document.getElementById("effect").value = "fade";
                document.getElementById("speed").value = "1000";
                document.getElementById("delay_ms").value = "7000";
                document.getElementById("loop_enabled").value = "0";
                document.getElementById("nav_enabled").value = "1";
                document.getElementById("sort_order").value = "1";
                document.getElementById("status").value = "Active";

                if (window.jQuery) {
                    $('#slideModal').modal('show');
                }
            });
        }

        var viewButtons = document.querySelectorAll(".app-view-btn");
        viewButtons.forEach(function (btn) {
            btn.addEventListener("click", function () {
                document.getElementById("application_id").value = this.dataset.id || "";
                document.getElementById("v_name").textContent = this.dataset.name || "";
                document.getElementById("v_email").textContent = this.dataset.email || "";
                document.getElementById("v_phone").textContent = this.dataset.phone || "";
                document.getElementById("v_location").textContent = this.dataset.location || "";
                document.getElementById("v_address").textContent = this.dataset.address || "";
                document.getElementById("v_zip").textContent = this.dataset.zip || "";
                document.getElementById("v_subject").textContent = this.dataset.subject || "";
                document.getElementById("v_apply_date").textContent = this.dataset.apply_date || "";
                document.getElementById("v_message").textContent = this.dataset.message || "";
                document.getElementById("application_status").value = this.dataset.status || "New";

                if (window.jQuery) {
                    $('#viewModal').modal('show');
                }
            });
        });
    });
</script>

<script>
    (function(){
        function hideAll(){
            try { window.jQuery && window.jQuery('.modal').modal('hide'); } catch(e) {}
            document.querySelectorAll('.modal.show').forEach(function(m){
                m.classList.remove('show');
                m.style.display = 'none';
                m.setAttribute('aria-hidden','true');
            });
            document.querySelectorAll('.modal-backdrop').forEach(function(b){ b.remove(); });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('padding-right');
        }

        document.addEventListener('click', function(ev){
            var el = ev.target;
            if(!el) {
                return;
            }
            if(el.closest('[data-dismiss="modal"]') || el.closest('.modal .close')){
                hideAll();
            }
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

                if (!targetMenu) {
                    return;
                }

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
    document.addEventListener('DOMContentLoaded', function () {
        /* Language tabs work independently of Bootstrap's tab plugin/version. */
        const tabButtons = document.querySelectorAll('[data-campus-tab]');
        const panes = document.querySelectorAll('[data-campus-pane]');
        tabButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                const lang = this.getAttribute('data-campus-tab');
                tabButtons.forEach(btn => btn.classList.toggle('active', btn === this));
                panes.forEach(pane => pane.classList.toggle('active', pane.getAttribute('data-campus-pane') === lang));
            });
        });

        /* Show selected local image immediately, before uploading. */
        const fileInput = document.getElementById('campusImageFile');
        const preview = document.getElementById('campusImagePreview');
        const cancelBtn = document.getElementById('campusCancelBtn');
        let previewObjectUrl = null;

        if (fileInput && preview) {
            fileInput.addEventListener('change', function () {
                const file = this.files && this.files[0];
                if (!file) {
                    return;
                }
                if (!['image/jpeg','image/png','image/webp','image/gif'].includes(file.type)) {
                    alert('Please choose a JPG, PNG, WEBP or GIF image.');
                    this.value = '';
                    return;
                }
                if (file.size > 5 * 1024 * 1024) {
                    alert('Image size must be 5 MB or less.');
                    this.value = '';
                    return;
                }
                if (previewObjectUrl) {
                    URL.revokeObjectURL(previewObjectUrl);
                }
                previewObjectUrl = URL.createObjectURL(file);
                preview.src = previewObjectUrl;
            });
        }

        /* Keep the status badge in sync with the switch. */
        const statusSwitch = document.getElementById('campusStatus');
        const statusText = document.getElementById('campusStatusText');
        const headerStatus = document.getElementById('campusHeaderStatus');
        function updateCampusStatus() {
            if (!statusSwitch || !statusText) {
                return;
            }
            const active = statusSwitch.checked;
            statusText.textContent = active ? 'Active' : 'Inactive';
            statusText.className = 'badge ' + (active ? 'bg-success' : 'bg-secondary');
        }
        if (statusSwitch) {
            statusSwitch.addEventListener('change', updateCampusStatus);
        }

        if (cancelBtn) {
            cancelBtn.addEventListener('click', function () {
                setTimeout(function () {
                    if (preview) {
                        preview.src = preview.dataset.originalSrc;
                    }
                    if (fileInput) {
                        fileInput.value = '';
                    }
                    if (previewObjectUrl) {
                        URL.revokeObjectURL(previewObjectUrl);
                        previewObjectUrl = null;
                    }
                    tabButtons.forEach(btn => btn.classList.toggle('active', btn.getAttribute('data-campus-tab') === 'en'));
                    panes.forEach(pane => pane.classList.toggle('active', pane.getAttribute('data-campus-pane') === 'en'));
                    updateCampusStatus();
                    }, 0);
            });
        }
    });
</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Language tabs (works without depending on Bootstrap tab plugins).
        document.querySelectorAll('[data-program-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                var lang = this.getAttribute('data-program-tab');
                var root = this.closest('.modal-body') || this.parentElement.parentElement;
                root.querySelectorAll('[data-program-tab]').forEach(function (t) {
                    t.classList.toggle('active', t === tab);
                });
                root.querySelectorAll('[data-program-pane]').forEach(function (pane) {
                    pane.classList.toggle('active', pane.getAttribute('data-program-pane') === lang);
                });
            });
        });

        var modal = document.getElementById('programItemModal');
        var form = document.getElementById('programItemForm');
        var addButton = document.getElementById('addProgramItemBtn');
        var fileInput = document.getElementById('program_icon_file');
        var preview = document.getElementById('programIconPreview');
        var statusInput = document.getElementById('program_item_status');
        var statusText = document.getElementById('programItemStatusText');
        var objectUrl = null;

        function setModalTab(lang) {
            modal.querySelectorAll('[data-program-tab]').forEach(function (t) {
                t.classList.toggle('active', t.getAttribute('data-program-tab') === lang);
            });
            modal.querySelectorAll('[data-program-pane]').forEach(function (p) {
                p.classList.toggle('active', p.getAttribute('data-program-pane') === lang);
            });
        }

        function resetForm() {
            form.reset();
            document.getElementById('program_item_id').value = '0';
            document.getElementById('old_icon_path').value = '';
            document.getElementById('program_sort_order').value = '1';
            document.getElementById('program_item_status').checked = true;
            document.getElementById('programItemModalTitle').textContent = 'Add Program Item';
            document.getElementById('programIconPreview').src = '';
            document.getElementById('programIconPreview').classList.add('d-none');
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }
            setModalTab('en');
            updateItemStatus();
        }

        function showModal() {
            if (window.jQuery && typeof window.jQuery.fn.modal === 'function') {
                window.jQuery(modal).modal('show');
            } else {
                modal.style.display = 'block';
                modal.classList.add('show');
            }
        }

        function updateItemStatus() {
            if (!statusInput || !statusText) {
                return;
            }
            var active = statusInput.checked;
            statusText.textContent = active ? 'Active' : 'Inactive';
            statusText.className = 'badge ml-2 ' + (active ? 'bg-success' : 'bg-secondary');
        }

        if (addButton) {
            addButton.addEventListener('click', function () {
                resetForm();
                showModal();
            });
        }

        document.querySelectorAll('.edit-program-item').forEach(function (button) {
            button.addEventListener('click', function () {
                resetForm();
                var d = this.dataset;
                document.getElementById('programItemModalTitle').textContent = 'Edit Program Item';
                document.getElementById('program_item_id').value = d.id || '0';
                document.getElementById('program_item_key').value = d.key || 'scholarship';
                document.getElementById('program_layout_group').value = d.group || 'left';
                document.getElementById('program_link_url').value = d.link || '';
                document.getElementById('old_icon_path').value = d.icon || '';
                document.getElementById('program_sort_order').value = d.order || '1';
                statusInput.checked = (d.status || 'Active') === 'Active';
                updateItemStatus();

                ['en','bn','fr','es','ru'].forEach(function (code) {
                    document.getElementById('program_title_' + code).value = d['title' + code.charAt(0).toUpperCase() + code.slice(1)] || '';
                    document.getElementById('program_description_' + code).value = d['description' + code.charAt(0).toUpperCase() + code.slice(1)] || '';
                    document.getElementById('program_button_' + code).value = d['button' + code.charAt(0).toUpperCase() + code.slice(1)] || '';
                });

                if (d.icon) {
                    preview.src = '../' + d.icon;
                    preview.classList.remove('d-none');
                }
                showModal();
            });
        });

        if (fileInput && preview) {
            fileInput.addEventListener('change', function () {
                var file = this.files && this.files[0];
                if (!file) {
                    return;
                }
                var allowed = ['image/svg+xml','image/jpeg','image/png','image/webp'];
                if (!allowed.includes(file.type)) {
                    alert('Choose an SVG, JPG, PNG or WEBP image.');
                    this.value = '';
                    return;
                }
                if (file.size > 3 * 1024 * 1024) {
                    alert('Image size must be 3 MB or less.');
                    this.value = '';
                    return;
                }
                if (objectUrl) {
                    URL.revokeObjectURL(objectUrl);
                }
                objectUrl = URL.createObjectURL(file);
                preview.src = objectUrl;
                preview.classList.remove('d-none');
            });
        }

        if (statusInput) {
            statusInput.addEventListener('change', updateItemStatus);
        }

        var sectionStatus = document.getElementById('programSectionStatus');
        var sectionStatusText = document.getElementById('programSectionStatusText');
        if (sectionStatus && sectionStatusText) {
            sectionStatus.addEventListener('change', function () {
                var active = this.checked;
                sectionStatusText.textContent = active ? 'Active' : 'Inactive';
                sectionStatusText.className = 'badge ' + (active ? 'bg-success' : 'bg-secondary');
            });
        }

        if (modal && window.jQuery) {
            window.jQuery(modal).on('hidden.bs.modal', function () {
                resetForm();
            });
        }
    });

</script>

<script>
    /* Homepage Scholarship Section Admin JS */
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('scholarshipSectionForm');
        if (!form) {
            return;
        }

        const langTabs = document.querySelectorAll('[data-scholarship-tab]');
        const langPanes = document.querySelectorAll('[data-scholarship-pane]');

        langTabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                const lang = this.dataset.scholarshipTab;
                langTabs.forEach(t => t.classList.toggle('active', t === this));
                langPanes.forEach(p => p.classList.toggle('active', p.dataset.scholarshipPane === lang));
            });
        });

        const statusInput = document.getElementById('scholarship_status');
        const statusText = document.getElementById('scholarshipStatusText');

        function updateStatusLabel() {
            if (!statusInput || !statusText) {
                return;
            }
            const active = statusInput.checked;
            statusText.textContent = active ? 'Active' : 'Inactive';
            statusText.classList.toggle('bg-success', active);
            statusText.classList.toggle('bg-secondary', !active);
        }
        if (statusInput) {
            statusInput.addEventListener('change', updateStatusLabel);
        }

        const fileInput = document.getElementById('scholarshipBackgroundFile');
        const preview = document.getElementById('scholarshipBackgroundPreview');
        const originalSrc = preview ? (preview.dataset.originalSrc || '') : '';

        if (fileInput && preview) {
            fileInput.addEventListener('change', function () {
                const file = this.files && this.files[0];
                if (!file) {
                    preview.src = originalSrc;
                    preview.classList.toggle('d-none', !originalSrc);
                    return;
                }
                if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
                    alert('Please select a JPG, PNG or WEBP image.');
                    this.value = '';
                    preview.src = originalSrc;
                    preview.classList.toggle('d-none', !originalSrc);
                    return;
                }
                const reader = new FileReader();
                reader.onload = function (event) {
                    preview.src = event.target.result;
                    preview.classList.remove('d-none');
                };
                reader.readAsDataURL(file);
            });
        }

        const cancelBtn = document.getElementById('scholarshipCancelBtn');
        if (cancelBtn) {
            cancelBtn.addEventListener('click', function () {
                if (!confirm('Discard your unsaved changes?')) {
                    return;
                }
                form.reset();
                if (preview) {
                    preview.src = originalSrc;
                    preview.classList.toggle('d-none', !originalSrc);
                }
                updateStatusLabel();
                langTabs.forEach(t => t.classList.toggle('active', t.dataset.scholarshipTab === 'en'));
                langPanes.forEach(p => p.classList.toggle('active', p.dataset.scholarshipPane === 'en'));
            });
        }

        const editButtons = document.querySelectorAll('.scholarship-language-edit');

        editButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                const lang = this.dataset.lang;

                // Scroll to scholarship form
                form.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });

                // Activate selected language tab
                const selectedTab = document.querySelector(
                    '[data-scholarship-tab="' + lang + '"]'
                );

                if (selectedTab) {
                    selectedTab.click();
                }

                // Focus selected language title
                const selectedInput = document.getElementById(
                    'scholarship_title_' + lang
                );

                if (selectedInput) {
                    setTimeout(function () {
                        selectedInput.focus({ preventScroll: true });
                        }, 400);
                }
            });
        });
    });

</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const $ = window.jQuery;

        // =====================================
        // FORM ELEMENTS
        // =====================================

        const form = document.getElementById('applyStepForm');

        const preview = document.getElementById('apply-preview');
        const file = document.getElementById('apply-image');

        const iconFile = document.getElementById('apply-icon-file');
        const iconPreview = document.getElementById('apply-icon-preview');
        const oldIcon = document.getElementById('apply-icon');

        const applyStatus = document.getElementById('apply-status');
        const applyStatusText = document.getElementById('applyStatusText');

        // =====================================
        // SECTION LANGUAGE TABS
        // =====================================

        document.querySelectorAll('[data-tab]').forEach(b => {
            b.addEventListener('click', function () {
                document.querySelectorAll('.apply-tab').forEach(x =>
                        x.classList.remove('active')
                );

                document.querySelectorAll('.apply-pane').forEach(x =>
                        x.classList.remove('active')
                );

                b.classList.add('active');

                const pane = document.querySelector(
                    '[data-pane="' + b.dataset.tab + '"]'
                );

                if (pane) {
                    pane.classList.add('active');
                }
            });
        });

        // =====================================
        // MODAL LANGUAGE TABS
        // =====================================

        document.querySelectorAll('[data-mlang]').forEach(b => {
            b.addEventListener('click', function () {
                document.querySelectorAll('.apply-modal-tab').forEach(x =>
                        x.classList.remove('active')
                );

                document.querySelectorAll('.apply-modal-pane').forEach(x =>
                        x.classList.remove('active')
                );

                b.classList.add('active');

                const pane = document.querySelector(
                    '[data-mpane="' + b.dataset.mlang + '"]'
                );

                if (pane) {
                    pane.classList.add('active');
                }
            });
        });

        // =====================================
        // ACTIVE / INACTIVE STATUS
        // =====================================

        function updateApplyStatusText() {
            if (!applyStatus || !applyStatusText) {
                return;
            }

            if (applyStatus.checked) {
                applyStatusText.textContent = 'Active';

                applyStatusText.classList.remove('inactive');
                applyStatusText.classList.add('active');
            } else {
                applyStatusText.textContent = 'Inactive';

                applyStatusText.classList.remove('active');
                applyStatusText.classList.add('inactive');
            }
        }

        if (applyStatus) {
            applyStatus.addEventListener('change', updateApplyStatusText);
        }

        // =====================================
        // RESET FORM
        // =====================================

        function reset() {
            if (!form) {
                return;
            }

            form.reset();

            document.getElementById('apply-id').value = '0';

            document.getElementById('apply-old-image').value = '';

            document.getElementById('apply-order').value = '1';

            // Default Active for new step
            if (applyStatus) {
                applyStatus.checked = true;
            }

            // Main image reset
            if (preview) {
                preview.style.display = 'none';
                preview.removeAttribute('src');
            }

            if (file) {
                file.value = '';
            }

            // Icon image reset
            if (iconFile) {
                iconFile.value = '';
            }

            if (iconPreview) {
                iconPreview.style.display = 'none';
                iconPreview.removeAttribute('src');
            }

            if (oldIcon) {
                oldIcon.value = '';
            }

            // Default English tab
            document.querySelectorAll('.apply-modal-tab').forEach(x =>
                    x.classList.toggle('active', x.dataset.mlang === 'en')
            );

            document.querySelectorAll('.apply-modal-pane').forEach(x =>
                    x.classList.toggle('active', x.dataset.mpane === 'en')
            );

            updateApplyStatusText();
        }

        // =====================================
        // ADD PROCEDURE STEP
        // =====================================

        const addButton = document.getElementById('addApplyStep');

        if (addButton) {
            addButton.addEventListener('click', function () {
                reset();

                document.getElementById('applyModalTitle').textContent =
                    'Add Procedure Step';

                $('#applyStepModal').modal('show');
            });
        }

        // =====================================
        // EDIT PROCEDURE STEP
        // =====================================

        document.querySelectorAll('.editApplyStep').forEach(btn => {
            btn.addEventListener('click', function () {
                reset();

                const d = btn.dataset;

                document.getElementById('apply-id').value = d.id || '0';

                document.getElementById('apply-key').value = d.stepKey || '';

                document.getElementById('apply-old-image').value =
                    d.imagePath || '';

                // Existing icon path
                if (oldIcon) {
                    oldIcon.value = d.iconPath || '';
                }

                document.getElementById('apply-link').value =
                    d.linkUrl || '';

                document.getElementById('apply-order').value =
                    d.sortOrder || '1';

                // Load saved status
                if (applyStatus) {
                    applyStatus.checked =
                        ['active', '1', 'true'].includes(
                        String(d.status).toLowerCase()
                    );
                }

                updateApplyStatusText();

                // Load all 5 languages
                ['en', 'bn', 'fr', 'es', 'ru'].forEach(l => {
                    const title = document.getElementById(
                        'apply-title-' + l
                    );

                    const desc = document.getElementById(
                        'apply-desc-' + l
                    );

                    if (title) {
                        title.value = d['title' + l.charAt(0).toUpperCase() + l.slice(1)] || '';
                    }

                    if (desc) {
                        desc.value = d['desc' + l.charAt(0).toUpperCase() + l.slice(1)] || '';
                    }
                });

                // Existing main image
                if (d.imagePath && preview) {
                    preview.src = '../' + d.imagePath;

                    preview.style.display = 'block';
                }

                // Existing icon image
                if (d.iconPath && iconPreview) {
                    iconPreview.src = '../' + d.iconPath;

                    iconPreview.style.display = 'block';
                }

                document.getElementById('applyModalTitle').textContent =
                    'Edit Procedure Step';

                $('#applyStepModal').modal('show');
            });
        });

        // =====================================
        // MAIN IMAGE PREVIEW
        // =====================================

        if (file) {
            file.addEventListener('change', function () {
                const f = this.files[0];

                if (!f) {
                    return;
                }

                const allowed = [
                    'image/jpeg',
                    'image/png',
                    'image/webp'
                ];

                if (!allowed.includes(f.type)) {
                    alert('Select JPG, PNG or WEBP image.');

                    this.value = '';

                    return;
                }

                if (f.size > 5 * 1024 * 1024) {
                    alert('Image size must not exceed 5 MB.');

                    this.value = '';

                    return;
                }

                const reader = new FileReader();

                reader.onload = function (e) {
                    preview.src = e.target.result;

                    preview.style.display = 'block';
                };

                reader.readAsDataURL(f);
            });
        }

        // =====================================
        // ICON IMAGE PREVIEW
        // =====================================

        if (iconFile) {
            iconFile.addEventListener('change', function () {
                const f = this.files[0];

                if (!f) {
                    return;
                }

                const allowed = [
                    'image/svg+xml',
                    'image/png',
                    'image/jpeg',
                    'image/webp'
                ];

                if (!allowed.includes(f.type)) {
                    alert('Select SVG, PNG, JPG or WEBP icon.');

                    this.value = '';

                    return;
                }

                if (f.size > 2 * 1024 * 1024) {
                    alert('Icon size must not exceed 2 MB.');

                    this.value = '';

                    return;
                }

                const reader = new FileReader();

                reader.onload = function (e) {
                    iconPreview.src = e.target.result;

                    iconPreview.style.display = 'block';
                };

                reader.readAsDataURL(f);
            });
        }

        // =====================================
        // INITIAL STATUS
        // =====================================

        updateApplyStatusText();
    });
</script>

<script>
    (function () {
        'use strict';
        document.addEventListener('DOMContentLoaded', function () {
            // Language tabs, scoped separately for section settings and topic modal.
            document.querySelectorAll('[data-r-tab]').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    var group = tab.closest('.card-body, .modal-body');
                    if (!group) {
                        return;
                    }
                    group.querySelectorAll('[data-r-tab]').forEach(function (t) { t.classList.remove('active'); });
                    group.querySelectorAll('.research-lang-pane').forEach(function (p) { p.classList.remove('active'); });
                    tab.classList.add('active');
                    var pane = group.querySelector('#' + CSS.escape(tab.dataset.rTab));
                    if (pane) {
                        pane.classList.add('active');
                    }
                });
            });

            // ========================================
            // CUSTOM BROWSE BUTTON - FILE NAME
            // ========================================

            document.querySelectorAll('.research-file-input').forEach(function (input) {
                input.addEventListener('change', function () {
                    var fileName = this.files && this.files.length
                        ? this.files[0].name
                        : 'No file chosen';

                    var filePicker = this.closest('.research-file-picker');

                    if (filePicker) {
                        var nameElement = filePicker.querySelector('.research-file-name');

                        if (nameElement) {
                            nameElement.textContent = fileName;
                        }
                    }
                });
            });
            // Show the selected image immediately, before upload/save.
            document.querySelectorAll('.research-file-preview').forEach(function (input) {
                input.addEventListener('change', function () { previewFile(input, input.dataset.preview); });
            });
            function previewFile(input, selector) {
                var file = input.files && input.files[0], img = selector ? document.querySelector(selector) : null;
                if (!file || !img) {
                    return;
                }
                if (!file.type.match(/^image\//)) {
                    alert('Please select a valid image file.');

                    input.value = '';

                    var picker = input.closest('.research-file-picker');
                    if (picker) {
                        var nameElement = picker.querySelector('.research-file-name');

                        if (nameElement) {
                            nameElement.textContent = 'No file chosen';
                        }
                    }

                    return;
                }

                var reader = new FileReader();
                reader.onload = function (e) { img.src = e.target.result; img.style.display = 'block'; };
                reader.readAsDataURL(file);
            }

            // Live Active/Inactive label and green active switch.
            document.querySelectorAll('.research-switch input').forEach(function (checkbox) {
                checkbox.addEventListener('change', function () {
                    var label = checkbox.closest('.research-status-row')?.querySelector('.research-status-label');
                    if (label) {
                        label.textContent = checkbox.checked ? 'Active' : 'Inactive';
                        label.classList.toggle('is-inactive', !checkbox.checked);
                    }
                });
                var label = checkbox.closest('.research-status-row')?.querySelector('.research-status-label');
                if (label && !checkbox.checked) {
                    label.classList.add('is-inactive');
                }
            });

            var modal = document.getElementById('researchTopicModal');
            var form = document.getElementById('researchTopicForm');
            function resetTopicForm() {
                if (!form) {
                    return;
                }
                form.reset();
                var topicFileName = document.querySelector(
                    '#researchTopicModal .research-file-name'
                );

                if (topicFileName) {
                    topicFileName.textContent = 'No file chosen';
                }
                document.getElementById('researchTopicId').value = '0';
                document.getElementById('researchOldTopicIcon').value = '';
                document.getElementById('researchTopicOrder').value = '1';
                document.getElementById('researchTopicStatus').checked = true;
                document.getElementById('researchTopicPreview').src = '';
                document.getElementById('researchTopicPreview').style.display = 'none';
                document.getElementById('researchTopicModalTitle').textContent = 'Add Research Topic';
                // Return to English tab for a new item.
                var enTab = modal.querySelector('[data-r-tab="topic-en"]');
                if (enTab) {
                    enTab.click();
                }
            }
            document.getElementById('researchAddTopic')?.addEventListener('click', function () {
                resetTopicForm();
                if (window.jQuery) {
                    window.jQuery(modal).modal('show');
                }
            });
            document.querySelectorAll('.research-edit-topic').forEach(function (button) {
                button.addEventListener('click', function () {
                    resetTopicForm();
                    var data;
                    try { data = JSON.parse(button.dataset.topic); } catch (e) { alert('Could not read this topic.'); return; }
                    document.getElementById('researchTopicId').value = data.id || 0;
                    document.getElementById('researchOldTopicIcon').value = data.icon_path || '';
                    document.getElementById('researchTopicOrder').value = data.sort_order || 1;
                    document.getElementById('researchTopicStatus').checked = data.status === 'Active';
                    ['en','bn','fr','es','ru'].forEach(function (lang) {
                        document.getElementById('topic_title_' + lang).value = data['title_' + lang] || '';
                        document.getElementById('topic_description_' + lang).value = data['description_' + lang] || '';
                    });
                    if (data.icon_path) {
                        var img = document.getElementById('researchTopicPreview');
                        img.src = '../' + data.icon_path;
                        img.style.display = 'block';
                    }
                    document.getElementById('researchTopicModalTitle').textContent = 'Edit Research Topic';
                    if (window.jQuery) {
                        window.jQuery(modal).modal('show');
                    }
                });
            });
            document.getElementById('researchTopicIcon')?.addEventListener('change', function () { previewFile(this, '#researchTopicPreview'); });
        });
    })();

</script>

<script>
    (function ($) {
        'use strict';

        // ----------------------------------
        // STATUS LABEL: ACTIVE / INACTIVE
        // ----------------------------------
        function setStatusLabel(input) {
            if (!input) {
                return;
            }

            var el = document.querySelector(
                '[data-status-for="' + input.id + '"]'
            );

            if (!el) {
                return;
            }

            var active = input.checked;

            el.textContent = active ? 'Active' : 'Inactive';
            el.classList.toggle('is-active', active);
            el.classList.toggle('is-inactive', !active);
        }

        document.querySelectorAll(
            '.notice-switch input[type="checkbox"]'
        ).forEach(function (input) {
            input.addEventListener('change', function () {
                setStatusLabel(input);
            });

            setStatusLabel(input);
        });

        // ----------------------------------
        // LANGUAGE TABS
        // ----------------------------------
        document.querySelectorAll('[data-notice-tab]').forEach(function (button) {
            button.addEventListener('click', function () {
                var tab = button.getAttribute('data-notice-tab');
                var parent = button.closest(
                    '.notice-admin-card, #noticeItemModal'
                );

                if (!parent) {
                    return;
                }

                parent.querySelectorAll('[data-notice-tab]').forEach(function (b) {
                    b.classList.toggle('active', b === button);
                });

                parent.querySelectorAll('.notice-language-pane').forEach(function (pane) {
                    pane.classList.toggle('active', pane.id === tab);
                });
            });
        });

        // ----------------------------------
        // NOTICE FORM ELEMENTS
        // ----------------------------------
        var form = document.getElementById('noticeItemForm');
        var modal = document.getElementById('noticeItemModal');

        var noticeId = document.getElementById('noticeId');
        var noticeStatus = document.getElementById('noticeStatus');

        var addBtn = document.getElementById('noticeAddNewBtn');

        // ----------------------------------
        // RESET FORM: ADD NOTICE
        // ----------------------------------
        function resetForm() {
            if (!form) {
                return;
            }

            form.reset();

            if (noticeId) {
                noticeId.value = '0';
            }

            var modalTitle = document.getElementById('noticeItemModalTitle');
            var saveButtonText = document.getElementById('noticeSaveButtonText');

            if (modalTitle) {
                modalTitle.textContent = 'Add Notice';
            }

            if (saveButtonText) {
                saveButtonText.textContent = 'Save Notice';
            }

            var sortOrder = document.getElementById('noticeSortOrder');
            var detailUrl = document.getElementById('noticeDetailUrl');
            var category = document.getElementById('noticeCategory');

            if (sortOrder) {
                sortOrder.value = '1';
            }

            if (detailUrl) {
                detailUrl.value = 'notice-details.php';
            }

            if (category) {
                category.value = 'latest';
            }

            if (noticeStatus) {
                noticeStatus.checked = true;
                setStatusLabel(noticeStatus);
            }

            // Reset language tabs
            if (modal) {
                modal.querySelectorAll('[data-notice-tab]').forEach(function (b, i) {
                    b.classList.toggle('active', i === 0);
                });

                modal.querySelectorAll('.notice-language-pane').forEach(function (pane) {
                    pane.classList.toggle('active', pane.id === 'form-en');
                });
            }
        }

        // ----------------------------------
        // OPEN ADD NOTICE MODAL
        // ----------------------------------
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                resetForm();

                if (window.jQuery && jQuery.fn.modal) {
                    jQuery('#noticeItemModal').modal('show');
                }
            });
        }

        // ----------------------------------
        // OPEN EDIT NOTICE MODAL
        // ----------------------------------
        document.querySelectorAll('.notice-edit-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                resetForm();

                var item;

                try {
                    item = JSON.parse(
                        button.getAttribute('data-notice') || '{}'
                    );
                } catch (e) {
                    alert('Could not load this notice.');
                    return;
                }

                if (noticeId) {
                    noticeId.value = item.id || 0;
                }

                var modalTitle = document.getElementById('noticeItemModalTitle');
                var saveButtonText = document.getElementById('noticeSaveButtonText');

                if (modalTitle) {
                    modalTitle.textContent = 'Edit Notice';
                }

                if (saveButtonText) {
                    saveButtonText.textContent = 'Update Notice';
                }

                var category = document.getElementById('noticeCategory');
                var date = document.getElementById('noticeDate');
                var sortOrder = document.getElementById('noticeSortOrder');
                var detailUrl = document.getElementById('noticeDetailUrl');

                if (category) {
                    category.value = item.category || 'latest';
                }

                if (date) {
                    date.value = item.notice_date || '';
                }

                if (sortOrder) {
                    sortOrder.value = item.sort_order || 1;
                }

                if (detailUrl) {
                    detailUrl.value = item.detail_url || 'notice-details.php';
                }

                // Five language titles only
                ['en', 'bn', 'fr', 'es', 'ru'].forEach(function (code) {
                    var titleField = document.getElementById(
                        'notice_title_' + code
                    );

                    if (titleField) {
                        titleField.value = item['title_' + code] || '';
                    }
                });

                if (noticeStatus) {
                    noticeStatus.checked = item.status === 'Active';

                    setStatusLabel(noticeStatus);
                }

                if (window.jQuery && jQuery.fn.modal) {
                    jQuery('#noticeItemModal').modal('show');
                }
            });
        });

        // ----------------------------------
        // FORM VALIDATION
        // ----------------------------------
        if (form) {
            form.addEventListener('submit', function (event) {
                var title = document.getElementById('notice_title_en');
                var date = document.getElementById('noticeDate');

                if (
                    !title ||
                        !date ||
                        !title.value.trim() ||
                        !date.value
                ) {
                    event.preventDefault();

                    alert(
                        'Please enter the English notice title and notice date.'
                    );
                }
            });
        }

        // ----------------------------------
        // RESET WHEN MODAL CLOSES
        // ----------------------------------
        if (window.jQuery && modal) {
            jQuery('#noticeItemModal').on(
                'hidden.bs.modal',
                function () {
                    resetForm();
                }
            );
        }
    })(window.jQuery);
</script>

<script>
    (function () {
        'use strict';
        function updateStatus(input) {
            var label = document.querySelector('[data-alumni-status-for="' + input.id + '"]');
            if (!label) {
                return;
            }
            label.textContent = input.checked ? 'Active' : 'Inactive';
            label.classList.toggle('is-active', input.checked);
            label.classList.toggle('is-inactive', !input.checked);
        }
        document.querySelectorAll('.alumni-switch input[type="checkbox"]').forEach(function (input) {
            input.addEventListener('change', function () { updateStatus(input); });
            updateStatus(input);
        });
        document.querySelectorAll('[data-alumni-tab]').forEach(function (button) {
            button.addEventListener('click', function () {
                var code = button.getAttribute('data-alumni-tab');
                var modal = button.closest('#alumniEventModal');
                if (!modal) {
                    return;
                }
                modal.querySelectorAll('[data-alumni-tab]').forEach(function (tab) { tab.classList.toggle('active', tab === button); });
                modal.querySelectorAll('.alumni-language-pane').forEach(function (pane) { pane.classList.toggle('active', pane.id === 'alumni-pane-' + code); });
            });
        });
        var form = document.getElementById('alumniEventForm');
        var modalEl = document.getElementById('alumniEventModal');
        function resetForm() {
            if (!form) {
                return;
            }
            form.reset();
            document.getElementById('alumniId').value = '0';
            document.getElementById('alumniModalTitle').textContent = 'Add Alumni Event';
            document.getElementById('alumniSaveText').textContent = 'Save Event';
            document.getElementById('alumniSortOrder').value = '1';
            document.getElementById('alumniStatus').checked = true;
            modalEl.querySelectorAll('[data-alumni-tab]').forEach(function (tab, index) { tab.classList.toggle('active', index === 0); });
            modalEl.querySelectorAll('.alumni-language-pane').forEach(function (pane) { pane.classList.toggle('active', pane.id === 'alumni-pane-en'); });
            updateStatus(document.getElementById('alumniStatus'));
        }
        var addBtn = document.getElementById('alumniAddNewBtn');
        if (addBtn) addBtn.addEventListener('click', function () {
            resetForm();
            if (window.jQuery && jQuery.fn.modal) {
                jQuery('#alumniEventModal').modal('show');
            }
        });
        document.querySelectorAll('.alumni-edit-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                resetForm();
                var item;
                try { item = JSON.parse(button.getAttribute('data-alumni') || '{}'); }
                catch (error) { alert('Could not load this event.'); return; }
                document.getElementById('alumniId').value = item.id || 0;
                document.getElementById('alumniModalTitle').textContent = 'Edit Alumni Event';
                document.getElementById('alumniSaveText').textContent = 'Update Event';
                document.getElementById('alumniEventDate').value = item.event_date || '';
                document.getElementById('alumniEventTime').value = item.event_time || '';
                document.getElementById('alumniSortOrder').value = item.sort_order || 1;
                document.getElementById('alumniEventUrl').value = item.event_url || '';
                ['en','bn','fr','es','ru'].forEach(function (code) {
                    document.getElementById('alumni_title_' + code).value = item['title_' + code] || '';
                    document.getElementById('alumni_description_' + code).value = item['description_' + code] || '';
                    document.getElementById('alumni_location_' + code).value = item['location_' + code] || '';
                });
                document.getElementById('alumniStatus').checked = (item.status || 'Active') === 'Active';
                updateStatus(document.getElementById('alumniStatus'));
                if (window.jQuery && jQuery.fn.modal) {
                    jQuery('#alumniEventModal').modal('show');
                }
            });
        });
        if (form) form.addEventListener('submit', function (event) {
            if (!document.getElementById('alumni_title_en').value.trim() || !document.getElementById('alumniEventDate').value) {
                event.preventDefault();
                alert('Please enter the English event title and event date.');
            }
        });
        if (window.jQuery && modalEl) {
            jQuery('#alumniEventModal').on('hidden.bs.modal', resetForm);
        }
    })();

</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.testimonial-admin-card .testi-tabs').forEach(function (tabGroup) {
            tabGroup.addEventListener('click', function (event) {
                const btn = event.target.closest('.testi-tab');
                if (!btn) {
                    return;
                }
                const target = btn.dataset.tab;
                tabGroup.querySelectorAll('.testi-tab').forEach(b => b.classList.toggle('active', b === btn));
                const root = tabGroup.closest('form');
                root.querySelectorAll('.testi-pane').forEach(p => p.classList.toggle('active', p.dataset.pane === target));
            });
        });

        function statusLabel(input) {
            const line = input.closest('.testi-status-line');
            if (!line) {
                return;
            }
            const label = line.querySelector('.testi-status-text');
            if (!label) {
                return;
            }
            label.textContent = input.checked ? 'Active' : 'Inactive';
            label.classList.toggle('is-active', input.checked);
            label.classList.toggle('is-inactive', !input.checked);
        }
        document.querySelectorAll('.testi-status-line input[type="checkbox"]').forEach(function (input) {
            statusLabel(input);
            input.addEventListener('change', () => statusLabel(input));
        });

        function previewFile(input, img, circle) {
            if (!input || !img) {
                return;
            }
            input.addEventListener('change', function () {
                const file = this.files && this.files[0];
                if (!file) {
                    return;
                }
                if (!file.type.match(/^image\/(jpeg|png|webp)$/)) {
                    alert('Choose a JPG, PNG or WEBP image.');
                    this.value='';
                    return;
                }
                const reader = new FileReader();
                reader.onload = e => { img.src=e.target.result; img.classList.remove('d-none'); };
                reader.readAsDataURL(file);
            });
        }
        previewFile(document.getElementById('testiMainImage'), document.getElementById('testiMainPreview'));
        previewFile(document.getElementById('testiAuthorImage'), document.getElementById('testiAuthorPreview'));

        const itemForm = document.getElementById('testiItemForm');
        const authorPreview = document.getElementById('testiAuthorPreview');
        function resetItemForm() {
            if (!itemForm) {
                return;
            }
            itemForm.reset();
            document.getElementById('testimonial_id').value='0';
            document.getElementById('old_testimonial_image').value='';
            document.getElementById('testiSaveLabel').textContent='Save Testimonial';
            if (authorPreview) {
                authorPreview.src='';
                authorPreview.classList.add('d-none');
            }
            itemForm.querySelectorAll('.testi-tabs').forEach(group => {
                group.querySelectorAll('.testi-tab').forEach((b,i)=>b.classList.toggle('active',i===0));
                const form=group.closest('form');
                form.querySelectorAll('.testi-pane').forEach((p,i)=>p.classList.toggle('active',i===0));
            });
            const status=itemForm.querySelector('#testimonial_status');
            if(status) {
                statusLabel(status);
            }
            itemForm.scrollIntoView({behavior:'smooth',block:'start'});
        }
        document.getElementById('testiAddNew')?.addEventListener('click', resetItemForm);
        document.getElementById('testiCancel')?.addEventListener('click', resetItemForm);

        document.querySelectorAll('.testi-edit').forEach(function (button) {
            button.addEventListener('click', function () {
                const item=JSON.parse(this.dataset.item || '{}');
                document.getElementById('testimonial_id').value=item.id || 0;
                document.getElementById('old_testimonial_image').value=item.author_image || '';
                ['en','bn','fr','es','ru'].forEach(function(lang){
                    ['testimonial_text','student_name','student_position'].forEach(function(field){
                        const el=document.getElementById(field+'_'+lang);
                        if(el) {
                            el.value=item[field+'_'+lang] || '';
                        }
                    });
                });
                document.getElementById('testimonial_rating').value=item.rating || 4.5;
                document.getElementById('testimonial_review_count').value=item.review_count || 0;
                document.getElementById('testimonial_sort_order').value=item.sort_order || 1;
                const status=document.getElementById('testimonial_status');
                status.checked=item.status==='Active';
                statusLabel(status);
                if(item.author_image) {
                    authorPreview.src='../'+item.author_image;
                    authorPreview.classList.remove('d-none');
                }
                document.getElementById('testiSaveLabel').textContent='Update Testimonial';
                itemForm.querySelectorAll('.testi-tabs').forEach(group=>{group.querySelectorAll('.testi-tab').forEach((b,i)=>b.classList.toggle('active',i===0));group.closest('form').querySelectorAll('.testi-pane').forEach((p,i)=>p.classList.toggle('active',i===0));});
                itemForm.scrollIntoView({behavior:'smooth',block:'start'});
            });
        });

        document.querySelectorAll('.testi-row-toggle').forEach(function(input){
            input.addEventListener('change',function(){
                const form=this.closest('form');
                form.querySelector('[name="new_status"]').value=this.checked?'Active':'Inactive';
                form.submit();
            });
        });
    });

</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Language tabs, scoped to each settings/item form.
        document.querySelectorAll('.blog-tabs').forEach(function (group) {
            group.addEventListener('click', function (event) {
                const button = event.target.closest('[data-blog-tab]');
                if (!button) {
                    return;
                }
                const form = group.closest('form') || group.parentElement;
                const target = button.getAttribute('data-blog-tab');
                group.querySelectorAll('.blog-tab').forEach(b => b.classList.toggle('active', b === button));
                form.querySelectorAll('.blog-pane').forEach(p => p.classList.toggle('active', p.getAttribute('data-blog-pane') === target));
            });
        });

        function setStatusLabel(input) {
            const row = input.closest('.blog-status-line');
            if (!row) {
                return;
            }
            const label = row.querySelector('.blog-status-text');
            if (!label) {
                return;
            }
            label.textContent = input.checked ? 'Active' : 'Inactive';
            label.classList.toggle('is-active', input.checked);
            label.classList.toggle('is-inactive', !input.checked);
        }
        document.querySelectorAll('.blog-status-line input[type="checkbox"]').forEach(function (input) {
            setStatusLabel(input);
            input.addEventListener('change', function () { setStatusLabel(input); });
        });
    });

</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('brandSliderForm');
        const fileInput = document.getElementById('brandLogoFile');
        const preview = document.getElementById('brandLogoPreview');
        const fileName = document.getElementById('brandLogoFileName');
        const status = document.getElementById('brandStatus');
        const statusText = document.getElementById('brandStatusText');
        let previewUrl = null;

        fileInput?.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) {
                return;
            }

            const validMime = ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'];
            const extension = file.name.split('.').pop().toLowerCase();
            if (!validMime.includes(file.type) && extension !== 'svg') {
                alert('Please select an SVG, PNG, JPG or WEBP image.');
                this.value = '';
                return;
            }
            if (file.size > 3 * 1024 * 1024) {
                alert('Logo image must be 3 MB or less.');
                this.value = '';
                return;
            }

            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }
            previewUrl = URL.createObjectURL(file);
            preview.src = previewUrl;
            preview.style.display = 'block';
            fileName.textContent = file.name;
        });

        status?.addEventListener('change', function () {
            statusText.textContent = this.checked ? 'Active' : 'Inactive';
            statusText.className = this.checked ? 'text-success' : 'text-secondary';
        });

        document.querySelectorAll('.brand-row-toggle').forEach(function (toggle) {
            toggle.addEventListener('change', function () {
                this.closest('.brand-row-status-form')?.submit();
            });
        });

        document.getElementById('brandFormCancel')?.addEventListener('click', function () {
            form?.reset();
            if (preview) {
                preview.removeAttribute('src');
                preview.style.display = 'none';
            }
            if (fileName) {
                fileName.textContent = 'No file chosen';
            }
            if (statusText) {
                statusText.textContent = 'Active';
                statusText.className = 'text-success';
            }
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = null;
            }
        });
    });

</script>

<script>
    /* Section navigation: highlight the section in view */
    (function () {
        var links = Array.prototype.slice.call(document.querySelectorAll(".wh-nav a"));
        if (!links.length || !("IntersectionObserver" in window)) {
            return;
        }
        var map = {};
        links.forEach(function (a) { map[a.getAttribute("href").slice(1)] = a; });
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (!en.isIntersecting) {
                    return;
                }
                links.forEach(function (a) { a.classList.remove("active"); });
                var a = map[en.target.id];
                if (a) {
                    a.classList.add("active");
                    /* keep the active link visible inside the menu only (never scroll the page) */
                    var nav = a.parentNode, l = a.offsetLeft, r = l + a.offsetWidth;
                    if (l < nav.scrollLeft) {
                        nav.scrollLeft = l - 8;
                    } else if (r > nav.scrollLeft + nav.clientWidth) {
                        nav.scrollLeft = r - nav.clientWidth + 8;
                    }
                }
            });
            }, { rootMargin: "-30% 0px -60% 0px" });
        Object.keys(map).forEach(function (id) { var el = document.getElementById(id); if (el) io.observe(el); });
        /* click: one smooth scroll to the section, below the top bar and the menu */
        links.forEach(function (a) {
            a.addEventListener("click", function (e) {
                var el = document.getElementById(a.getAttribute("href").slice(1));
                if (!el) {
                    return;
                }
                e.preventDefault();
                var y = el.getBoundingClientRect().top + window.pageYOffset - 150;
                window.scrollTo({ top: y, behavior: "smooth" });
                if (history.replaceState) {
                    history.replaceState(null, "", "#" + el.id);
                }
            });
        });
    })();
</script>

<script>
    /* Home Texts: show English + the chosen language only */
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-hpl-lang]');
        if (!b) {
            return;
        }
        var t = document.querySelector('.hpl-table');
        if (!t) {
            return;
        }
        t.setAttribute('data-lang', b.getAttribute('data-hpl-lang'));
        document.querySelectorAll('[data-hpl-lang]').forEach(function (x) { x.classList.toggle('on', x === b); });
    });
</script>

<script>
    (function () {
        /* 1) one "Choose File" design for every file input (same as the Brand Logo picker) */
        var files = [];
        document.querySelectorAll('.wh input[type=file]').forEach(function (input) {
            if (input.hasAttribute('hidden') || input.closest('.brand-file-picker') || input.closest('.blog-file-picker') || input.parentElement.tagName === 'LABEL') {
                return;
            }
            var wrap = document.createElement('div');
            wrap.className = 'wh-file';
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'wh-file-btn';
            btn.innerHTML = '<i class="fa-solid fa-folder-open"></i> Choose File';
            var name = document.createElement('span');
            name.className = 'wh-file-name';
            name.textContent = 'No file chosen';
            input.parentNode.insertBefore(wrap, input);
            wrap.appendChild(btn);
            wrap.appendChild(name);
            wrap.appendChild(input);
            input.classList.add('wh-file-native');
            wrap.addEventListener('click', function (e) { if (e.target !== input) input.click(); });
            files.push({ input: input, name: name });
        });
        function syncFiles() {
            files.forEach(function (f) {
                f.name.textContent = (f.input.files && f.input.files.length) ? f.input.files[0].name : 'No file chosen';
            });
        }
        document.addEventListener('change', function (e) { if (e.target && e.target.type === 'file') syncFiles(); });
        document.addEventListener('click', function () { setTimeout(syncFiles, 60); });

        /* 2) every switch shows a live Active / Inactive text (green / grey) */
        function stateEl(cb) {
            var el = cb.closest('[class*="switch"]') || cb, d = 0;
            while (el.parentElement && d < 3) {
                el = el.parentElement;
                d++;
                if (el.querySelectorAll('input[type=checkbox]').length > 1) {
                    break;
                }
                var cand = el.querySelectorAll('strong, span, small, b, em');
                for (var i = 0; i < cand.length; i++) {
                    var x = cand[i];
                    if (x.children.length || x.closest('[class*="switch"]')) {
                        continue;
                    }
                    var t = x.textContent.trim().toLowerCase();
                    if (x.matches('[class*="status-text"],[class*="status-label"],.wh-state') || t === 'active' || t === 'inactive') {
                        return x;
                    }
                }
            }
            return null;
        }
        var syncs = [];
        document.querySelectorAll('.wh input[type=checkbox]').forEach(function (cb) {
            var el = stateEl(cb);
            if (!el) {
                if (cb.closest('table')) {
                    return;
                }
                el = document.createElement('span');
                el.className = 'wh-state';
                (cb.closest('[class*="switch"]') || cb).insertAdjacentElement('afterend', el);
            }
            function sync() {
                var on = cb.checked;
                el.textContent = on ? 'Active' : 'Inactive';
                el.classList.toggle('wh-on', on);
                el.classList.toggle('wh-off', !on);
            }
            sync();
            syncs.push(sync);
            cb.addEventListener('change', sync);
        });
        function syncAll() {
            syncs.forEach(function (f) { f(); });
        }
        document.addEventListener('click', function () { setTimeout(syncAll, 80); });
        if (window.jQuery) {
            window.jQuery(document).on('show.bs.modal shown.bs.modal', function () { setTimeout(syncAll, 30); });
        }

        /* 3) Hero Slider: show one language at a time */
        var bar = document.querySelector('.hero-langs');
        if (bar) {
            var rows = [].slice.call(document.querySelectorAll('#wh-hero-slider tbody tr[data-hero-lang]'));
            var empty = document.getElementById('heroLangEmpty');
            var apply = function (l) {
                var n = 0;
                rows.forEach(function (r) {
                    var show = (l === 'all' || r.getAttribute('data-hero-lang') === l);
                    r.hidden = !show;
                    if (show) {
                        n++;
                        var c = r.querySelector('.hero-n');
                        if (c) {
                            c.textContent = n;
                        }
                    }
                });
                if (empty) {
                    empty.hidden = n > 0;
                }
                bar.querySelectorAll('.hero-lang').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-hero-lang') === l); });
            };
            bar.addEventListener('click', function (e) { var b = e.target.closest('.hero-lang'); if (b) apply(b.getAttribute('data-hero-lang')); });
            apply('en');
        }
    })();
</script>

<script>
    (function () {
        var f = document.getElementById("hplForm");
        if (!f) {
            return;
        }
        f.querySelectorAll("[data-hpl-group]").forEach(function (b) {
            b.addEventListener("click", function () {
                f.querySelectorAll("[data-hpl-group]").forEach(function (x) { x.classList.toggle("on", x === b); });
                f.querySelectorAll("[data-hpl-row]").forEach(function (r) { r.hidden = r.dataset.hplRow !== b.dataset.hplGroup; });
            });
        });
        /* An empty English text in the hidden group would block the save without showing why. */
        f.addEventListener("invalid", function (e) {
            var tr = e.target.closest("[data-hpl-row]");
            if (tr && tr.hidden) {
                var t = f.querySelector('[data-hpl-group="' + tr.dataset.hplRow + '"]');
                if (t) {
                    t.click();
                }
            }
            }, true);
        var inp = document.getElementById("hplImage"), prev = document.getElementById("hplPreview"), def = document.getElementById("hplImageDefault");
        inp.addEventListener("change", function () {
            var file = inp.files[0];
            if (!file) {
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                alert("The picture must be 5 MB or smaller.");
                inp.value = "";
                return;
            }
            var r = new FileReader();
            r.onload = function (e) { prev.src = e.target.result; def.value = "0"; };
            r.readAsDataURL(file);
        });
        document.getElementById("hplImageReset").addEventListener("click", function () {
            inp.value = "";
            def.value = "1";
            prev.src = "../assets/images/feature/admission-form.jpg";
        });
    })();
</script>

<script>
    (function () {
        var form = document.getElementById('decorForm');
        if (!form) {
            return;
        }

        form.querySelectorAll('[data-decor-file]').forEach(function (inp) {
            inp.addEventListener('change', function () {
                var k = inp.getAttribute('data-decor-file');
                var f = inp.files && inp.files[0];

                form.querySelector('[data-decor-default="' + k + '"]').value = '0';

                if (f) {
                    form.querySelector('[data-decor-preview="' + k + '"]').src = URL.createObjectURL(f);
                }
            });
        });

        form.querySelectorAll('[data-decor-reset]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var k = btn.getAttribute('data-decor-reset');

                form.querySelector('[data-decor-default="' + k + '"]').value = '1';
                form.querySelector('[data-decor-file="' + k + '"]').value = '';
                btn.textContent = 'Default will be restored on save';
            });
        });
    })();
</script>
</body>

</html>