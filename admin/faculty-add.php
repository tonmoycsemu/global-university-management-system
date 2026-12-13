<?php
include("config.php");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

/* Settings Languages */
const FX_LANGS          = ['bn', 'fr', 'es', 'ru'];
const FX_FACULTY_TR     = ['faculty_name', 'head_name', 'head_designation', 'title_1', 'desc_1', 'title_2', 'desc_2', 'title_3', 'desc_3', 'mission', 'vision'];
const FX_MEMBER_TR      = ['name', 'designation', 'speciality'];
/* Extra profile fields shown on */
const FX_DETAIL_TR      = ['intro', 'biography', 'education', 'expertise', 'courses', 'publications'];
/* Breadcrumb banner texts (table: faculty_page_banners) */
const FX_BANNER_TR      = ['crumb_title', 'crumb_label', 'crumb_home'];
const FX_UPLOAD_DIR     = 'uploads/faculty/';
const FX_MAX_IMAGE_SIZE = 5 * 1024 * 1024;

if (empty($_SESSION['fx_csrf'])) {
    $_SESSION['fx_csrf'] = bin2hex(random_bytes(16));
}

$GLOBALS['fx_new_files'] = [];

function json_response($ok, $message = "", $data = []) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(["ok" => $ok, "message" => $message, "data" => $data], JSON_UNESCAPED_UNICODE);
    exit();
}

/* Read a trimmed text field from POST and check its length. */
function fx_str($key, $max, $label) {
    $v = $_POST[$key] ?? '';
    $v = is_string($v) ? trim($v) : '';
    if ($max > 0 && mb_strlen($v) > $max) {
        json_response(false, "$label is too long (maximum $max characters).");
    }
    return $v;
}

function fx_url($key, $label) {
    $v = fx_str($key, 500, $label);
    if ($v !== '' && !preg_match('#^https?://#i', $v)) {
        json_response(false, "$label must start with http:// or https://");
    }
    return $v;
}

/* Validate + store an uploaded image. */
function fx_save_upload($field, $label) {
    if (empty($_FILES[$field]['name'])) return '';
    $f = $_FILES[$field];

    if ($f['error'] !== UPLOAD_ERR_OK) {
        json_response(false, "$label upload failed. Please try again.");
    }
    if ($f['size'] > FX_MAX_IMAGE_SIZE) {
        json_response(false, "$label must be 5 MB or smaller.");
    }

    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        json_response(false, "Only JPG, JPEG, PNG, WEBP and GIF images are allowed.");
    }
    if (!@getimagesize($f['tmp_name'])) {
        json_response(false, "$label is not a valid image file.");
    }

    $dir = __DIR__ . "/../" . FX_UPLOAD_DIR;
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $filename = "faculty_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . $filename)) {
        json_response(false, "Could not save $label.");
    }

    $rel = FX_UPLOAD_DIR . $filename;
    $GLOBALS['fx_new_files'][] = $rel;
    return $rel;
}

function fx_remove_upload($rel) {
    if ($rel && strpos($rel, FX_UPLOAD_DIR) === 0 && strpos($rel, '..') === false) {
        $file = __DIR__ . "/../" . $rel;
        if (is_file($file)) @unlink($file);
    }
}

/* Merge posted translations */
function fx_build_translations($posted, array $fields, $existingJson) {
    $out = json_decode((string)$existingJson, true);
    if (!is_array($out)) $out = [];
    if (!is_array($posted)) $posted = [];

    foreach (FX_LANGS as $lang) {
        $row = [];
        $any = false;
        foreach ($fields as $f) {
            $v = $posted[$lang][$f] ?? '';
            $v = is_string($v) ? trim($v) : '';
            $row[$f] = $v;
            if ($v !== '') $any = true;
        }
        if ($any) $out[$lang] = $row;
        else unset($out[$lang]);
    }
    return $out ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
}

function fx_fetch_one($conn, $sql, $types, ...$params) {
    $q = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($q, $types, ...$params);
    mysqli_stmt_execute($q);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($q));
}

/* True when the optional table */
function fx_details_table_ok($conn) {
    static $ok = null;
    if ($ok === null) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE 'faculty_member_details'");
        $ok = $r && mysqli_num_rows($r) > 0;
    }
    return $ok;
}

/* Returns a warning string or null. */
function fx_save_details($conn, $memberId, $postedTr) {
    $en = [];
    $any = false;
    foreach (FX_DETAIL_TR as $f) {
        $v = (isset($_POST[$f]) && is_string($_POST[$f])) ? trim($_POST[$f]) : '';
        $en[$f] = $v;
        if ($v !== '') $any = true;
    }
    if (!fx_details_table_ok($conn)) {
        $hasTr = fx_build_translations($postedTr, FX_DETAIL_TR, null) !== null;
        return ($any || $hasTr)
            ? "Profile details were NOT saved: table faculty_member_details does not exist yet. Import faculty_details.sql first."
            : null;
    }
    $old = fx_fetch_one($conn, "SELECT translations FROM faculty_member_details WHERE member_id=?", "i", $memberId);
    $tr  = fx_build_translations($postedTr, FX_DETAIL_TR, $old['translations'] ?? null);
    if (!$any && $tr === null && !$old) return null;

    $stmt = mysqli_prepare($conn, "INSERT INTO faculty_member_details (member_id, intro, biography, education, expertise, courses, publications, translations) VALUES (?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE intro=VALUES(intro), biography=VALUES(biography), education=VALUES(education), expertise=VALUES(expertise), courses=VALUES(courses), publications=VALUES(publications), translations=VALUES(translations)");
    mysqli_stmt_bind_param($stmt, "isssssss", $memberId, $en['intro'], $en['biography'], $en['education'], $en['expertise'], $en['courses'], $en['publications'], $tr);
    mysqli_stmt_execute($stmt);
    return null;
}

/* faculty_page_banners */
function fx_banner_table_ok($conn) {
    static $ok = null;
    if ($ok === null) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE 'faculty_page_banners'");
        $ok = $r && mysqli_num_rows($r) > 0;
    }
    return $ok;
}

/* Returns a warning string or null. */
function fx_save_banner($conn, $pageId, $postedTr, $newImage) {
    $label = (isset($_POST['crumb_label']) && is_string($_POST['crumb_label'])) ? trim($_POST['crumb_label']) : '';
    $home  = (isset($_POST['crumb_home']) && is_string($_POST['crumb_home'])) ? trim($_POST['crumb_home']) : '';
    $title = (isset($_POST['crumb_title']) && is_string($_POST['crumb_title'])) ? trim($_POST['crumb_title']) : '';
    if (mb_strlen($home) > 255 || mb_strlen($label) > 255 || mb_strlen($title) > 255) json_response(false, "Breadcrumb label/title is too long (max 255 characters).");

    if (!fx_banner_table_ok($conn)) {
        $hasTr = fx_build_translations($postedTr, FX_BANNER_TR, null) !== null;
        if ($newImage) fx_remove_upload($newImage);
        return ($label !== '' || $home !== '' || $title !== '' || $newImage || $hasTr)
            ? "Breadcrumb banner was NOT saved: table faculty_page_banners does not exist yet. Import faculty_banner.sql first."
            : null;
    }
    $old   = fx_fetch_one($conn, "SELECT banner_image, translations FROM faculty_page_banners WHERE page_id=?", "i", $pageId);
    $tr    = fx_build_translations($postedTr, FX_BANNER_TR, $old['translations'] ?? null);
    $image = $newImage ?: (string)($old['banner_image'] ?? '');
    // optional "remove banner" checkbox -> go back to the default image
    if (!$newImage && !empty($_POST['banner_remove'])) $image = '';

    $stmt = mysqli_prepare($conn, "INSERT INTO faculty_page_banners (page_id, banner_image, crumb_label, crumb_title, crumb_home, translations) VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE banner_image=VALUES(banner_image), crumb_label=VALUES(crumb_label), crumb_title=VALUES(crumb_title), crumb_home=VALUES(crumb_home), translations=VALUES(translations)");
    mysqli_stmt_bind_param($stmt, "isssss", $pageId, $image, $label, $title, $home, $tr);
    mysqli_stmt_execute($stmt);

    if ($old && !empty($old['banner_image']) && $old['banner_image'] !== $image) fx_remove_upload($old['banner_image']);
    return null;
}

/* ------------------------------------------------------------------
 * AJAX actions
 * ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if (!hash_equals($_SESSION['fx_csrf'], (string)($_POST['csrf'] ?? ''))) {
        json_response(false, "Your session expired. Please reload the page and try again.");
    }

    $action = $_POST['action'];
    $inTransaction = false;

    try {

        /* ---------------- Faculty: save ---------------- */
        if ($action === 'faculty_save') {
            $id               = (int)($_POST['faculty_id'] ?? 0);
            $faculty_name     = fx_str('faculty_name', 255, 'Faculty name');
            $slug             = strtolower(fx_str('slug', 150, 'Slug'));
            $head_name        = fx_str('head_name', 255, 'Head name');
            $head_designation = fx_str('head_designation', 255, 'Designation');
            $title_1          = fx_str('title_1', 255, 'Section 1 title');
            $desc_1           = fx_str('desc_1', 0, 'Section 1 description');
            $title_2          = fx_str('title_2', 255, 'Section 2 title');
            $desc_2           = fx_str('desc_2', 0, 'Section 2 description');
            $title_3          = fx_str('title_3', 255, 'Section 3 title');
            $desc_3           = fx_str('desc_3', 0, 'Section 3 description');
            $mission          = fx_str('mission', 0, 'Mission');
            $vision           = fx_str('vision', 0, 'Vision');
            $postedTr         = (isset($_POST['tr']) && is_array($_POST['tr'])) ? $_POST['tr'] : [];

            if (!$faculty_name || !$slug || !$head_name || !$head_designation) {
                json_response(false, "Faculty name, slug, head name and designation are required (English tab).");
            }
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
                json_response(false, "Slug can only contain lowercase letters, numbers and hyphens (example: faculty-cse).");
            }

            if ($id > 0) {
                $old = fx_fetch_one($conn, "SELECT slug, image_main, image_bottom, translations FROM faculty_pages WHERE id=?", "i", $id);
                if (!$old) json_response(false, "Faculty record not found.");

                $newMain      = fx_save_upload('image_main', 'Main image');
                $newBottom    = fx_save_upload('image_bottom', 'Bottom image');
                $newBanner    = fx_save_upload('banner_image', 'Banner image');
                $image_main   = $newMain ?: $old['image_main'];
                $image_bottom = $newBottom ?: $old['image_bottom'];
                $translations = fx_build_translations($postedTr, FX_FACULTY_TR, $old['translations']);

                mysqli_begin_transaction($conn);
                $inTransaction = true;

                $stmt = mysqli_prepare($conn, "UPDATE faculty_pages
                    SET faculty_name=?, slug=?, head_name=?, head_designation=?, title_1=?, desc_1=?, title_2=?, desc_2=?, title_3=?, desc_3=?, mission=?, vision=?, image_main=?, image_bottom=?, translations=?
                    WHERE id=?");
                mysqli_stmt_bind_param($stmt, "sssssssssssssssi", $faculty_name, $slug, $head_name, $head_designation, $title_1, $desc_1, $title_2, $desc_2, $title_3, $desc_3, $mission, $vision, $image_main, $image_bottom, $translations, $id);
                mysqli_stmt_execute($stmt);

                // keep the members attached when the slug is renamed
                if ($old['slug'] !== $slug) {
                    $m = mysqli_prepare($conn, "UPDATE faculty_members SET faculty_slug=? WHERE faculty_slug=?");
                    mysqli_stmt_bind_param($m, "ss", $slug, $old['slug']);
                    mysqli_stmt_execute($m);
                }

                mysqli_commit($conn);
                $inTransaction = false;

                if ($newMain)   fx_remove_upload($old['image_main']);
                if ($newBottom) fx_remove_upload($old['image_bottom']);

                $warn = fx_save_banner($conn, $id, $postedTr, $newBanner);
                json_response(true, "Faculty updated successfully." . ($warn ? " Warning: $warn" : ""), ["id" => $id]);
            }

            $image_main   = fx_save_upload('image_main', 'Main image');
            $image_bottom = fx_save_upload('image_bottom', 'Bottom image');
            if (!$image_main || !$image_bottom) {
                json_response(false, "Main Image and Bottom Image are required for a new faculty.");
            }
            $newBanner    = fx_save_upload('banner_image', 'Banner image');
            $translations = fx_build_translations($postedTr, FX_FACULTY_TR, null);

            $stmt = mysqli_prepare($conn, "INSERT INTO faculty_pages (faculty_name, slug, head_name, head_designation, title_1, desc_1, title_2, desc_2, title_3, desc_3, mission, vision, image_main, image_bottom, translations) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            mysqli_stmt_bind_param($stmt, "sssssssssssssss", $faculty_name, $slug, $head_name, $head_designation, $title_1, $desc_1, $title_2, $desc_2, $title_3, $desc_3, $mission, $vision, $image_main, $image_bottom, $translations);
            mysqli_stmt_execute($stmt);
            $newId = mysqli_insert_id($conn);
            $warn  = fx_save_banner($conn, $newId, $postedTr, $newBanner);
            json_response(true, "Faculty added successfully." . ($warn ? " Warning: $warn" : ""), ["id" => $newId]);
        }

        /* ---------------- Faculty: delete ---------------- */
        if ($action === 'faculty_delete') {
            $id  = (int)($_POST['faculty_id'] ?? 0);
            $old = fx_fetch_one($conn, "SELECT slug, image_main, image_bottom FROM faculty_pages WHERE id=?", "i", $id);
            if (!$old) json_response(false, "Faculty record not found.");

            $cnt = fx_fetch_one($conn, "SELECT COUNT(*) AS c FROM faculty_members WHERE faculty_slug=?", "s", $old['slug']);
            if ((int)$cnt['c'] > 0) {
                json_response(false, "This faculty still has " . (int)$cnt['c'] . " member(s). Delete or move them first.");
            }

            $stmt = mysqli_prepare($conn, "DELETE FROM faculty_pages WHERE id=?");
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);

            if (fx_banner_table_ok($conn)) {
                $ob = fx_fetch_one($conn, "SELECT banner_image FROM faculty_page_banners WHERE page_id=?", "i", $id);
                $stmt = mysqli_prepare($conn, "DELETE FROM faculty_page_banners WHERE page_id=?");
                mysqli_stmt_bind_param($stmt, "i", $id);
                mysqli_stmt_execute($stmt);
                if ($ob) fx_remove_upload($ob['banner_image']);
            }

            fx_remove_upload($old['image_main']);
            fx_remove_upload($old['image_bottom']);
            json_response(true, "Faculty deleted successfully.");
        }

        /* ---------------- Member: save ---------------- */
        if ($action === 'member_save') {
            $id           = (int)($_POST['member_id'] ?? 0);
            $faculty_slug = fx_str('faculty_slug', 150, 'Faculty');
            $name         = fx_str('name', 255, 'Name');
            $designation  = fx_str('designation', 255, 'Designation');
            $email        = fx_str('email', 255, 'Email');
            $phone        = fx_str('phone', 50, 'Phone');
            $speciality   = fx_str('speciality', 0, 'Speciality');
            $fb           = fx_url('fb', 'Facebook link');
            $li           = fx_url('li', 'LinkedIn link');
            $md           = fx_url('md', 'Medium link');
            $yt           = fx_url('yt', 'YouTube link');
            $status       = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $sortRaw      = isset($_POST['sort_order']) && is_string($_POST['sort_order']) ? trim($_POST['sort_order']) : '';
            $postedTr     = (isset($_POST['tr']) && is_array($_POST['tr'])) ? $_POST['tr'] : [];

            if (!$faculty_slug || !$name || !$designation || !$email || !$phone || !$speciality) {
                json_response(false, "Faculty, name, designation, email, phone and speciality are required (English tab).");
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                json_response(false, "Please enter a valid email address.");
            }
            if (!fx_fetch_one($conn, "SELECT id FROM faculty_pages WHERE slug=?", "s", $faculty_slug)) {
                json_response(false, "Selected faculty does not exist.");
            }

            if ($id > 0) {
                $old = fx_fetch_one($conn, "SELECT image, sort_order, translations FROM faculty_members WHERE id=?", "i", $id);
                if (!$old) json_response(false, "Member not found.");

                $newImg       = fx_save_upload('image', 'Profile image');
                $image        = $newImg ?: $old['image'];
                $sort         = ($sortRaw === '') ? (int)$old['sort_order'] : max(0, (int)$sortRaw);
                $translations = fx_build_translations($postedTr, FX_MEMBER_TR, $old['translations']);

                $stmt = mysqli_prepare($conn, "UPDATE faculty_members
                    SET faculty_slug=?, name=?, designation=?, email=?, phone=?, speciality=?, fb=?, li=?, md=?, yt=?, image=?, status=?, sort_order=?, translations=?
                    WHERE id=?");
                mysqli_stmt_bind_param($stmt, "ssssssssssssisi", $faculty_slug, $name, $designation, $email, $phone, $speciality, $fb, $li, $md, $yt, $image, $status, $sort, $translations, $id);
                mysqli_stmt_execute($stmt);

                if ($newImg) fx_remove_upload($old['image']);
                $warn = fx_save_details($conn, $id, $postedTr);
                json_response(true, "Faculty member updated successfully." . ($warn ? " " . $warn : ""), ["id" => $id]);
            }

            $image = fx_save_upload('image', 'Profile image');
            if (!$image) json_response(false, "Profile image is required for a new member.");

            if ($sortRaw === '') {
                $mx   = fx_fetch_one($conn, "SELECT COALESCE(MAX(sort_order),0) AS m FROM faculty_members WHERE faculty_slug=?", "s", $faculty_slug);
                $sort = (int)$mx['m'] + 1;
            } else {
                $sort = max(0, (int)$sortRaw);
            }
            $translations = fx_build_translations($postedTr, FX_MEMBER_TR, null);

            $stmt = mysqli_prepare($conn, "INSERT INTO faculty_members (faculty_slug, name, designation, email, phone, speciality, fb, li, md, yt, image, status, sort_order, translations) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            mysqli_stmt_bind_param($stmt, "ssssssssssssis", $faculty_slug, $name, $designation, $email, $phone, $speciality, $fb, $li, $md, $yt, $image, $status, $sort, $translations);
            mysqli_stmt_execute($stmt);
            $newId = mysqli_insert_id($conn);
            $warn  = fx_save_details($conn, $newId, $postedTr);
            json_response(true, "Faculty member added successfully." . ($warn ? " " . $warn : ""), ["id" => $newId]);
        }

        /* ---------------- Member: delete ---------------- */
        if ($action === 'member_delete') {
            $id  = (int)($_POST['member_id'] ?? 0);
            $old = fx_fetch_one($conn, "SELECT image FROM faculty_members WHERE id=?", "i", $id);
            if (!$old) json_response(false, "Member not found.");

            $stmt = mysqli_prepare($conn, "DELETE FROM faculty_members WHERE id=?");
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);

            if (fx_details_table_ok($conn)) {
                $stmt = mysqli_prepare($conn, "DELETE FROM faculty_member_details WHERE member_id=?");
                mysqli_stmt_bind_param($stmt, "i", $id);
                mysqli_stmt_execute($stmt);
            }

            fx_remove_upload($old['image']);
            json_response(true, "Faculty member deleted successfully.");
        }

        json_response(false, "Unknown action.");

    } catch (mysqli_sql_exception $e) {
        if ($inTransaction) {
            try {
                mysqli_rollback($conn);
            } catch (Throwable $t) {}
        }
        foreach ($GLOBALS['fx_new_files'] as $rel) fx_remove_upload($rel);
        error_log("faculty-add.php: " . $e->getMessage());
        if ((int)$e->getCode() === 1062) {
            json_response(false, "This slug is already used by another faculty. Please choose a different one.");
        }
        json_response(false, "Database error. Nothing was saved, please try again.");
    }
}

/* ------------------------------------------------------------------
 * Page data
 * ------------------------------------------------------------------ */
function fx_rows($conn, $sql) {
    $rows = [];
    $res = mysqli_query($conn, $sql);
    while ($row = mysqli_fetch_assoc($res)) {
        $tr = json_decode((string)($row['translations'] ?? ''), true);
        $row['tr'] = is_array($tr) ? $tr : new stdClass();
        unset($row['translations']);
        $rows[] = $row;
    }
    return $rows;
}

$faculty_rows = fx_rows($conn, "SELECT * FROM faculty_pages ORDER BY id ASC");
$member_rows  = fx_rows($conn, "SELECT * FROM faculty_members ORDER BY faculty_slug ASC, sort_order ASC, id ASC");

$FX_HAS_DETAILS = fx_details_table_ok($conn);
$details_by_member = [];
if ($FX_HAS_DETAILS) {
    foreach (fx_rows($conn, "SELECT * FROM faculty_member_details") as $dr) {
        $details_by_member[(int)$dr['member_id']] = $dr;
    }
}
foreach ($member_rows as &$mr) {
    $dr = $details_by_member[(int)$mr['id']] ?? null;
    $mr['d'] = $dr ? array_merge(array_intersect_key($dr, array_flip(FX_DETAIL_TR)), ['tr' => $dr['tr']]) : null;
}
unset($mr);

$FX_HAS_BANNER = fx_banner_table_ok($conn);
$banner_by_page = [];
if ($FX_HAS_BANNER) {
    foreach (fx_rows($conn, "SELECT * FROM faculty_page_banners") as $br) {
        $banner_by_page[(int)$br['page_id']] = $br;
    }
}
foreach ($faculty_rows as &$fr) {
    $br = $banner_by_page[(int)$fr['id']] ?? null;
    $fr['b'] = $br ? ['crumb_title' => $br['crumb_title'], 'crumb_label' => $br['crumb_label'], 'crumb_home' => $br['crumb_home'] ?? '', 'banner_image' => $br['banner_image'], 'tr' => $br['tr']] : null;
}
unset($fr);

$FX_JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE;
?>

<!DOCTYPE html>
<html lang="en">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <title>Faculty Manager</title>
        <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
        <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
        <link rel="stylesheet" href="css/style.css">
        <link rel="shortcut icon" href="images/fav.png" />
        <link rel="stylesheet" href="assets/css/all.min.css">

        <style>
            #fx {
                --ink: #0f172a;
                --mute: #64748b;
                --soft: #94a3b8;
                --line: #e6eaf3;
                --bg: #f5f7fc;
                --card: #ffffff;
                --acc: #4f46e5;
                --acc-d: #4338ca;
                --acc-s: #eef0ff;
                --ok: #15803d;
                --ok-s: #e7f6ec;
                --warn: #b45309;
                --warn-s: #fff3dd;
                --bad: #dc2626;
                --bad-s: #fdecec;
                --r: 16px;
                --shadow: 0 1px 2px rgba(15,23,42,.04),0 8px 24px rgba(15,23,42,.06);
                color: var(--ink);
                font: 14px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Noto Sans","Noto Sans Bengali",Arial,sans-serif;
            }

            #fx *,
            #fx *::before,
            #fx *::after {
                box-sizing: border-box
            }

            #fx button {
                font: inherit;
                color: inherit;
                cursor: pointer
            }

            #fx [hidden] {
                display: none !important
            }

            /* ---------- header ---------- */
            #fx .fx-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 16px;
                flex-wrap: wrap;
                margin-bottom: 18px
            }

            #fx .fx-title {
                display: flex;
                align-items: center;
                gap: 14px
            }

            #fx .fx-title__ico {
                width: 46px;
                height: 46px;
                border-radius: 14px;
                display: grid;
                place-items: center;
                color: #fff;
                font-size: 19px;
                background: linear-gradient(135deg,#6366f1,#7c3aed);
                box-shadow: 0 8px 18px rgba(99,102,241,.35)
            }

            #fx .fx-title h1 {
                margin: 0;
                font-size: 22px;
                line-height: 1.2;
                font-weight: 700;
                letter-spacing: -.01em
            }

            #fx .fx-title p {
                margin: 2px 0 0;
                color: var(--mute);
                font-size: 13px
            }

            #fx .fx-stats {
                display: flex;
                gap: 10px;
                flex-wrap: wrap
            }

            #fx .fx-stat {
                background: var(--card);
                border: 1px solid var(--line);
                border-radius: 999px;
                padding: 7px 14px;
                font-size: 13px;
                color: var(--mute);
                display: flex;
                gap: 6px;
                align-items: center
            }

            #fx .fx-stat b {
                color: var(--ink);
                font-size: 15px
            }

            /* ---------- segmented view switch ---------- */
            #fx .fx-seg {
                display: inline-flex;
                gap: 4px;
                padding: 4px;
                background: #e9edf7;
                border-radius: 14px;
                margin-bottom: 18px
            }

            #fx .fx-seg button {
                border: 0;
                background: transparent;
                padding: 9px 18px;
                border-radius: 10px;
                font-weight: 600;
                color: var(--mute);
                display: flex;
                align-items: center;
                gap: 8px;
                transition: .15s
            }

            #fx .fx-seg button.is-on {
                background: var(--card);
                color: var(--acc);
                box-shadow: 0 1px 3px rgba(15,23,42,.12)
            }

            #fx .fx-seg button:not(.is-on):hover {
                color: var(--ink)
            }

            /* ---------- layout ---------- */
            #fx .fx-layout {
                display: grid;
                grid-template-columns: minmax(300px,380px) minmax(0,1fr);
                gap: 20px;
                align-items: start
            }

            @media (max-width:1100px) {
                #fx .fx-layout {
                    grid-template-columns: 1fr
                }
            }

            #fx .fx-panel {
                background: var(--card);
                border: 1px solid var(--line);
                border-radius: var(--r);
                box-shadow: var(--shadow)
            }

            #fx .fx-panel--list {
                position: sticky;
                top: 78px;
                max-height: calc(100vh - 100px);
                display: flex;
                flex-direction: column;
                overflow: hidden
            }

            @media (max-width:1100px) {
                #fx .fx-panel--list {
                    position: static;
                    max-height: none
                }
            }

            #fx .fx-panel__head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                padding: 16px 18px 12px
            }

            #fx .fx-panel__head h2 {
                margin: 0;
                font-size: 15px;
                font-weight: 700;
                display: flex;
                gap: 8px;
                align-items: center
            }

            #fx .fx-panel__head h2 i {
                color: var(--acc)
            }

            #fx .fx-count {
                background: var(--acc-s);
                color: var(--acc);
                border-radius: 999px;
                font-size: 12px;
                font-weight: 700;
                padding: 1px 9px
            }

            #fx .fx-tools {
                padding: 0 18px 12px;
                display: grid;
                gap: 10px
            }

            #fx .fx-list {
                overflow: auto;
                padding: 4px 10px 12px;
                display: grid;
                gap: 6px;
                align-content: start;
                min-height: 80px
            }

            /* ---------- buttons ---------- */
            #fx .fx-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                border: 1px solid transparent;
                border-radius: 12px;
                padding: 9px 16px;
                font-weight: 600;
                font-size: 14px;
                line-height: 1.2;
                transition: .15s;
                white-space: nowrap
            }

            #fx .fx-btn--pri {
                background: var(--acc);
                color: #fff;
                box-shadow: 0 6px 14px rgba(79,70,229,.28)
            }

            #fx .fx-btn--pri:hover {
                background: var(--acc-d)
            }

            #fx .fx-btn--ghost {
                background: #fff;
                border-color: var(--line);
                color: var(--ink)
            }

            #fx .fx-btn--ghost:hover {
                border-color: #cbd3e4;
                background: #f8faff
            }

            #fx .fx-btn--danger {
                background: #fff;
                border-color: #f6c9c9;
                color: var(--bad)
            }

            #fx .fx-btn--danger:hover {
                background: var(--bad-s)
            }

            #fx .fx-btn--sm {
                padding: 7px 12px;
                font-size: 13px;
                border-radius: 10px
            }

            #fx .fx-btn.is-busy {
                pointer-events: none;
                opacity: .75
            }

            #fx .fx-btn.is-busy i {
                animation: fxspin .8s linear infinite
            }

            #fx .fx-iconbtn {
                width: 34px;
                height: 34px;
                border-radius: 10px;
                border: 1px solid transparent;
                background: transparent;
                color: var(--soft);
                display: grid;
                place-items: center;
                transition: .15s
            }

            #fx .fx-iconbtn:hover {
                background: var(--bad-s);
                color: var(--bad)
            }

            @keyframes fxspin {
                to {
                    transform: rotate(360deg)
                }
            }

            /* ---------- inputs ---------- */
            #fx .fx-input,
            #fx .fx-select,
            #fx .fx-textarea {
                width: 100%;
                background: #fff;
                color: var(--ink);
                border: 1px solid #d9dfec;
                border-radius: 12px;
                padding: 0 14px;
                height: 44px;
                font: inherit;
                font-size: 14px;
                transition: border-color .15s,box-shadow .15s;
                outline: none;
                -webkit-text-fill-color: var(--ink)
            }

            #fx .fx-textarea {
                height: auto;
                min-height: 110px;
                padding: 11px 14px;
                resize: vertical;
                line-height: 1.6
            }

            #fx .fx-select {
                appearance: none;
                background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'><path d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round'/></svg>");
                background-repeat: no-repeat;
                background-position: right 14px center;
                padding-right: 38px
            }

            #fx .fx-input::placeholder,
            #fx .fx-textarea::placeholder {
                color: #a3adc2;
                -webkit-text-fill-color: #a3adc2
            }

            #fx .fx-input:focus,
            #fx .fx-select:focus,
            #fx .fx-textarea:focus {
                border-color: #8b85f5;
                box-shadow: 0 0 0 4px rgba(99,102,241,.14)
            }

            #fx .fx-input.is-bad,
            #fx .fx-select.is-bad,
            #fx .fx-textarea.is-bad {
                border-color: var(--bad);
                box-shadow: 0 0 0 4px rgba(220,38,38,.1)
            }

            #fx .fx-search {
                position: relative
            }

            #fx .fx-search i {
                position: absolute;
                left: 14px;
                top: 50%;
                transform: translateY(-50%);
                color: var(--soft);
                font-size: 13px
            }

            #fx .fx-search .fx-input {
                padding-left: 38px;
                background: #f6f8fd;
                border-color: transparent
            }

            #fx .fx-search .fx-input:focus {
                background: #fff;
                border-color: #8b85f5
            }

            #fx label.fx-label,
            #fx .fx-field>label {
                display: block;
                font-size: 13px;
                font-weight: 600;
                margin: 0 0 6px;
                color: #1e293b
            }

            #fx .fx-req {
                color: var(--bad);
                font-style: normal;
                margin-left: 3px
            }

            /* ---------- list items ---------- */
            #fx .fx-item {
                display: flex;
                align-items: center;
                gap: 12px;
                width: 100%;
                text-align: left;
                padding: 10px 12px;
                border-radius: 14px;
                border: 1px solid transparent;
                background: transparent;
                transition: .15s;
                position: relative
            }

            #fx .fx-item:hover {
                background: #f6f8fd
            }

            #fx .fx-item.is-on {
                background: var(--acc-s);
                border-color: #d9dcff
            }

            #fx .fx-thumb {
                flex: none;
                width: 46px;
                height: 46px;
                border-radius: 12px;
                overflow: hidden;
                background: #eef1f8;
                display: grid;
                place-items: center;
                color: var(--soft);
                font-weight: 700
            }

            #fx .fx-thumb img {
                width: 100%;
                height: 100%;
                object-fit: cover;
                object-position: center top;
                display: block
            }

            #fx .fx-item__txt {
                min-width: 0;
                flex: 1;
                display: grid;
                gap: 1px
            }

            #fx .fx-item__txt b {
                font-size: 14px;
                font-weight: 600;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis
            }

            #fx .fx-item__txt small {
                color: var(--mute);
                font-size: 12px;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis
            }

            #fx .fx-chips {
                display: flex;
                gap: 3px;
                margin-top: 4px
            }

            #fx .fx-chip {
                font-style: normal;
                font-size: 9.5px;
                font-weight: 700;
                letter-spacing: .03em;
                padding: 1px 5px;
                border-radius: 6px;
                background: #eef1f8;
                color: var(--soft)
            }

            #fx .fx-chip[data-s="full"] {
                background: var(--ok-s);
                color: var(--ok)
            }

            #fx .fx-chip[data-s="part"] {
                background: var(--warn-s);
                color: var(--warn)
            }

            #fx .fx-empty {
                padding: 30px 14px;
                text-align: center;
                color: var(--mute)
            }

            #fx .fx-empty i {
                display: block;
                font-size: 26px;
                color: #c5cde0;
                margin-bottom: 8px
            }

            #fx .fx-badge {
                font-size: 11px;
                font-weight: 700;
                border-radius: 999px;
                padding: 2px 8px;
                background: #f1f3f9;
                color: var(--mute)
            }

            #fx .fx-badge--off {
                background: var(--bad-s);
                color: var(--bad)
            }

            /* ---------- editor ---------- */
            #fx .fx-editor__head {
                position: sticky;
                top: 64px;
                z-index: 5;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                flex-wrap: wrap;
                padding: 14px 20px;
                background: rgba(255,255,255,.92);
                backdrop-filter: blur(8px);
                border-bottom: 1px solid var(--line);
                border-radius: var(--r) var(--r) 0 0
            }

            #fx .fx-editor__head h2 {
                margin: 0;
                font-size: 17px;
                font-weight: 700
            }

            #fx .fx-editor__head p {
                margin: 0;
                color: var(--mute);
                font-size: 12.5px
            }

            #fx .fx-actions {
                display: flex;
                gap: 8px;
                flex-wrap: wrap
            }

            #fx .fx-editor__body {
                padding: 20px;
                display: grid;
                gap: 18px
            }

            #fx .fx-box {
                border: 1px solid var(--line);
                border-radius: 14px;
                padding: 18px;
                background: #fcfdff
            }

            #fx .fx-box__title {
                margin: 0 0 14px;
                font-size: 13px;
                font-weight: 700;
                letter-spacing: .04em;
                text-transform: uppercase;
                color: var(--mute);
                display: flex;
                gap: 8px;
                align-items: center
            }

            #fx .fx-box__title i {
                color: var(--acc)
            }

            #fx .fx-grid {
                display: grid;
                grid-template-columns: repeat(2,minmax(0,1fr));
                gap: 16px
            }

            #fx .fx-grid .fx-wide {
                grid-column: 1/-1
            }

            @media (max-width:640px) {
                #fx .fx-grid {
                    grid-template-columns: 1fr
                }
            }

            #fx .fx-hint {
                margin: 5px 0 0;
                font-size: 12px;
                color: var(--mute)
            }

            /* ---------- language tabs ---------- */
            #fx .fx-tabs {
                display: flex;
                gap: 6px;
                flex-wrap: wrap;
                margin-bottom: 16px;
                padding: 5px;
                background: #eef1f8;
                border-radius: 14px
            }

            #fx .fx-tab {
                flex: 1 1 auto;
                min-width: 96px;
                border: 0;
                background: transparent;
                border-radius: 10px;
                padding: 9px 12px;
                font-weight: 600;
                color: var(--mute);
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                transition: .15s
            }

            #fx .fx-tab em {
                font-style: normal;
                font-size: 10.5px;
                font-weight: 700;
                opacity: .55
            }

            #fx .fx-tab:hover {
                color: var(--ink)
            }

            #fx .fx-tab.is-on {
                background: #fff;
                color: var(--acc);
                box-shadow: 0 1px 3px rgba(15,23,42,.12)
            }

            #fx .fx-tab__dot {
                width: 8px;
                height: 8px;
                border-radius: 50%;
                background: #cbd3e4;
                flex: none
            }

            #fx .fx-tab__dot[data-s="full"] {
                background: #22c55e
            }

            #fx .fx-tab__dot[data-s="part"] {
                background: #f59e0b
            }

            #fx .fx-pane {
                display: none
            }

            #fx .fx-pane.is-on {
                display: block;
                animation: fxfade .18s ease
            }

            @keyframes fxfade {
                from {
                    opacity: 0;
                    transform: translateY(4px)
                }

                to {
                    opacity: 1;
                    transform: none
                }
            }

            #fx .fx-pane__bar {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                flex-wrap: wrap;
                margin-bottom: 14px;
                padding: 10px 14px;
                background: var(--acc-s);
                border-radius: 12px;
                color: #3730a3;
                font-size: 13px
            }

            #fx .fx-link {
                border: 0;
                background: none;
                color: var(--acc);
                font-weight: 600;
                font-size: 13px;
                padding: 0
            }

            #fx .fx-link:hover {
                text-decoration: underline
            }

            #fx .fx-fields {
                display: grid;
                grid-template-columns: repeat(2,minmax(0,1fr));
                gap: 16px
            }

            #fx .fx-fields .fx-field--wide {
                grid-column: 1/-1
            }

            @media (max-width:640px) {
                #fx .fx-fields {
                    grid-template-columns: 1fr
                }
            }

            #fx .fx-ref {
                font-size: 12px;
                color: var(--mute);
                background: #f3f5fb;
                border-left: 3px solid #cdd3f5;
                border-radius: 6px;
                padding: 5px 9px;
                margin: 0 0 7px;
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden
            }

            #fx .fx-ref.is-empty {
                opacity: .55;
                font-style: italic
            }

            /* ---------- image upload ---------- */
            #fx .fx-drop {
                position: relative;
                display: block;
                height: 200px;
                border: 2px dashed #cfd6ea;
                border-radius: 14px;
                background: #f7f9fe;
                overflow: hidden;
                cursor: pointer;
                transition: .15s
            }

            #fx .fx-drop:hover {
                border-color: #8b85f5;
                background: #f3f3ff
            }

            #fx .fx-drop img {
                position: absolute;
                inset: 0;
                width: 100%;
                height: 100%;
                object-fit: cover;
                object-position: center top;
                display: none
            }

            #fx .fx-drop.is-filled img {
                display: block
            }

            #fx .fx-drop.is-filled {
                border-style: solid;
                border-color: var(--line)
            }

            #fx .fx-drop__ph {
                position: absolute;
                inset: 0;
                display: grid;
                place-content: center;
                justify-items: center;
                gap: 4px;
                text-align: center;
                color: var(--mute);
                padding: 10px
            }

            #fx .fx-drop__ph i {
                font-size: 24px;
                color: var(--acc);
                margin-bottom: 4px
            }

            #fx .fx-drop__ph b {
                color: var(--ink)
            }

            #fx .fx-drop__ph span {
                font-size: 12px
            }

            #fx .fx-drop.is-filled .fx-drop__ph {
                background: rgba(15,23,42,.55);
                color: #fff;
                opacity: 0;
                transition: .15s
            }

            #fx .fx-drop.is-filled .fx-drop__ph i,
            #fx .fx-drop.is-filled .fx-drop__ph b {
                color: #fff
            }

            #fx .fx-drop.is-filled:hover .fx-drop__ph {
                opacity: 1
            }

            #fx .fx-drop--sq {
                height: 260px
            }

            /* ---------- social inputs ---------- */
            #fx .fx-social {
                display: grid;
                gap: 10px
            }

            #fx .fx-ico-in {
                position: relative
            }

            #fx .fx-ico-in>i {
                position: absolute;
                left: 14px;
                top: 50%;
                transform: translateY(-50%);
                color: var(--soft);
                width: 16px;
                text-align: center
            }

            #fx .fx-ico-in .fx-input {
                padding-left: 40px
            }

            /* ---------- toast + dialog ---------- */
            #fxToast {
                position: fixed;
                right: 20px;
                bottom: 20px;
                z-index: 2000;
                display: grid;
                gap: 10px
            }

            .fx-toast {
                min-width: 260px;
                max-width: 380px;
                background: #0f172a;
                color: #fff;
                border-radius: 14px;
                padding: 13px 16px;
                display: flex;
                gap: 10px;
                align-items: flex-start;
                box-shadow: 0 14px 34px rgba(15,23,42,.35);
                font: 14px/1.45 -apple-system,"Segoe UI",Roboto,sans-serif;
                animation: fxin .22s ease
            }

            .fx-toast i {
                margin-top: 2px
            }

            .fx-toast--ok i {
                color: #4ade80
            }

            .fx-toast--err i {
                color: #f87171
            }

            @keyframes fxin {
                from {
                    opacity: 0;
                    transform: translateY(10px)
                }

                to {
                    opacity: 1;
                    transform: none
                }
            }

            dialog.fx-dialog {
                border: 0;
                border-radius: 18px;
                padding: 24px;
                width: min(420px,92vw);
                box-shadow: 0 30px 70px rgba(15,23,42,.35);
                font: 14px/1.55 -apple-system,"Segoe UI",Roboto,sans-serif;
                color: #0f172a
            }

            dialog.fx-dialog::backdrop {
                background: rgba(15,23,42,.45);
                backdrop-filter: blur(3px)
            }

            dialog.fx-dialog h3 {
                margin: 0 0 6px;
                font-size: 17px
            }

            dialog.fx-dialog p {
                margin: 0 0 20px;
                color: #64748b
            }

            dialog.fx-dialog .fx-dialog__ico {
                width: 44px;
                height: 44px;
                border-radius: 12px;
                display: grid;
                place-items: center;
                background: #fdecec;
                color: #dc2626;
                margin-bottom: 14px;
                font-size: 18px
            }

            dialog.fx-dialog .fx-dialog__btns {
                display: flex;
                justify-content: flex-end;
                gap: 10px
            }

            @media (prefers-reduced-motion:reduce) {
                #fx *,
                .fx-toast {
                    animation: none !important;
                    transition: none !important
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

                        <div id="fx">

                            <!-- ============ header ============ -->
                            <div class="fx-head">
                                <div class="fx-title">
                                    <div class="fx-title__ico">
                                        <i class="fa-solid fa-chalkboard-user"></i>
                                    </div>
                                    <div>
                                        <h1>Faculty Manager</h1>
                                        <p>Create faculty pages and members in English, বাংলা, Français, Español and Русский.</p>
                                    </div>
                                </div>
                                <div class="fx-stats">
                                    <span class="fx-stat"><b id="stF">0</b> Faculties</span>
                                    <span class="fx-stat"><b id="stM">0</b> Members</span>
                                    <span class="fx-stat"><b>5</b> Languages</span>
                                </div>
                            </div>

                            <div class="fx-seg" role="tablist">
                                <button type="button" class="is-on" data-view="faculty" role="tab">
                                    <i class="fa-solid fa-building-columns"></i> Faculty pages
                                </button>
                                <button type="button" data-view="members" role="tab">
                                    <i class="fa-solid fa-user-group"></i> Members
                                </button>
                            </div>

                            <!-- ============ FACULTY PAGES ============ -->
                            <section id="viewFaculty">
                                <div class="fx-layout">

                                    <aside class="fx-panel fx-panel--list">
                                        <div class="fx-panel__head">
                                            <h2>
                                                <i class="fa-solid fa-list"></i> Faculties 
                                                <span class="fx-count" id="fCount">0</span>
                                            </h2>
                                            <button type="button" class="fx-btn fx-btn--pri fx-btn--sm" id="fNew">
                                                <i class="fa-solid fa-plus"></i> New
                                            </button>
                                        </div>
                                        <div class="fx-tools">
                                            <div class="fx-search">
                                                <i class="fa-solid fa-magnifying-glass"></i>
                                                <input type="search" class="fx-input" id="fSearch" placeholder="Search faculty or slug…">
                                            </div>
                                        </div>
                                        <div class="fx-list" id="fList"></div>
                                    </aside>

                                    <div class="fx-panel">
                                        <div class="fx-editor__head">
                                            <div>
                                                <h2 id="fTitle">New faculty</h2>
                                                <p id="fSub">Fill the English tab first, then translate.</p>
                                            </div>
                                            <div class="fx-actions">
                                                <button type="button" class="fx-btn fx-btn--danger" id="fDel" hidden>
                                                    <i class="fa-solid fa-trash"></i> Delete
                                                </button>
                                                <button type="button" class="fx-btn fx-btn--pri" id="fSave">
                                                    <i class="fa-solid fa-floppy-disk"></i> Save faculty
                                                </button>
                                            </div>
                                        </div>

                                        <form id="fForm" class="fx-editor__body" autocomplete="off" enctype="multipart/form-data">
                                            <input type="hidden" name="faculty_id" id="f_id" value="">

                                            <div class="fx-box">
                                                <h3 class="fx-box__title">
                                                    <i class="fa-solid fa-sliders"></i> General 
                                                    <span style="font-weight:500;text-transform:none;letter-spacing:0">(same for every language)</span>
                                                </h3>
                                                <div class="fx-grid">
                                                    <div class="fx-wide">
                                                        <label class="fx-label" for="f_slug">Slug (unique) 
                                                            <i class="fx-req">*</i>
                                                        </label>
                                                        <input class="fx-input" type="text" id="f_slug" name="slug" placeholder="faculty-cse">
                                                        <p class="fx-hint">Lowercase letters, numbers and hyphens. Example: faculty-cse, faculty-swe, faculty-ds</p>
                                                    </div>
                                                    <div>
                                                        <label class="fx-label">Main image 
                                                            <i class="fx-req">*</i>
                                                        </label>
                                                        <label class="fx-drop" id="f_drop_main" for="f_image_main">
                                                            <img alt="">
                                                            <div class="fx-drop__ph">
                                                                <i class="fa-solid fa-cloud-arrow-up"></i><b>Upload main image</b>
                                                                <span>JPG, PNG, WEBP, GIF · max 5 MB</span>
                                                            </div>
                                                        </label>
                                                        <input type="file" id="f_image_main" name="image_main" accept="image/*" hidden>
                                                    </div>
                                                    <div>
                                                        <label class="fx-label">Bottom image 
                                                            <i class="fx-req">*</i>
                                                        </label>
                                                        <label class="fx-drop" id="f_drop_bottom" for="f_image_bottom"><img alt="">
                                                            <div class="fx-drop__ph">
                                                                <i class="fa-solid fa-cloud-arrow-up"></i>
                                                                <b>Upload bottom image</b>
                                                                <span>JPG, PNG, WEBP, GIF · max 5 MB</span>
                                                            </div>
                                                        </label>
                                                        <input type="file" id="f_image_bottom" name="image_bottom" accept="image/*" hidden>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="fx-box">
                                                <h3 class="fx-box__title"><i class="fa-solid fa-language"></i> Page content</h3>
                                                <div id="fLang"></div>
                                            </div>

                                            <div class="fx-box">
                                                <h3 class="fx-box__title">
                                                    <i class="fa-solid fa-image"></i> Breadcrumb banner 
                                                    <span style="font-weight:500;text-transform:none;letter-spacing:0">(top banner of this faculty page &amp; its members' details pages)</span>
                                                </h3>
                                                
                                                <div id="bNote" class="fx-empty" style="display:none;margin-bottom:12px">
                                                    <i class="fa-solid fa-triangle-exclamation"></i>Table <b>faculty_page_banners</b> not found. Import <b>faculty_banner.sql</b> to enable saving these fields.
                                                </div>
                                                
                                                <div class="fx-grid" style="margin-bottom:14px">
                                                    <div class="fx-wide">
                                                        <label class="fx-label">Banner image 
                                                            <span style="font-weight:500">(optional, wide image ~1920×500)</span>
                                                        </label>
                                                        <label class="fx-drop" id="f_drop_banner" for="f_image_banner"><img alt="">
                                                            <div class="fx-drop__ph">
                                                                <i class="fa-solid fa-cloud-arrow-up"></i>
                                                                <b>Upload banner image</b>
                                                                <span>JPG, PNG, WEBP, GIF · max 5 MB</span>
                                                            </div>
                                                        </label>
                                                        <input type="file" id="f_image_banner" name="banner_image" accept="image/*" hidden>
                                                        
                                                        <label class="fx-hint" style="display:block;margin-top:6px">
                                                            <input type="checkbox" name="banner_remove" value="1"> Remove uploaded banner (use the default image)
                                                        </label>
                                                        <p class="fx-hint">No upload? The site uses assets/images/banner/breadcrumb-{dept}.jpg if it exists, otherwise the default banner.</p>
                                                    </div>
                                                </div>
                                                <div id="bLang"></div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </section>

                            <!-- ============ MEMBERS ============ -->
                            <section id="viewMembers" hidden>
                                <div class="fx-layout">

                                    <aside class="fx-panel fx-panel--list">
                                        <div class="fx-panel__head">
                                            <h2><i class="fa-solid fa-users"></i> Members <span class="fx-count" id="mCount">0</span></h2>
                                            <button type="button" class="fx-btn fx-btn--pri fx-btn--sm" id="mNew"><i class="fa-solid fa-user-plus"></i> Add</button>
                                        </div>
                                        <div class="fx-tools">
                                            <select class="fx-select" id="mFilter" aria-label="Select faculty"></select>
                                            <div class="fx-search"><i class="fa-solid fa-magnifying-glass"></i>
                                                <input type="search" class="fx-input" id="mSearch" placeholder="Search name, designation, speciality…"></div>
                                        </div>
                                        <div class="fx-list" id="mList"></div>
                                    </aside>

                                    <div class="fx-panel">
                                        <div class="fx-editor__head">
                                            <div>
                                                <h2 id="mTitle">New member</h2>
                                                <p id="mSub">Fill the English tab first, then translate.</p>
                                            </div>
                                            <div class="fx-actions">
                                                <button type="button" class="fx-btn fx-btn--danger" id="mDel" hidden>
                                                    <i class="fa-solid fa-trash"></i> Delete
                                                </button>
                                                <button type="button" class="fx-btn fx-btn--pri" id="mSave">
                                                    <i class="fa-solid fa-floppy-disk"></i> Save member
                                                </button>
                                            </div>
                                        </div>

                                        <form id="mForm" class="fx-editor__body" autocomplete="off" enctype="multipart/form-data">
                                            <input type="hidden" name="member_id" id="m_id" value="">

                                            <div class="fx-box">
                                                <h3 class="fx-box__title">
                                                    <i class="fa-solid fa-sliders"></i> General 
                                                    <span style="font-weight:500;text-transform:none;letter-spacing:0">(same for every language)</span>
                                                </h3>
                                                <div class="fx-grid">
                                                    <div class="fx-wide">
                                                        <label class="fx-label" for="m_faculty_slug">Faculty 
                                                            <i class="fx-req">*</i>
                                                        </label>
                                                        <select class="fx-select" id="m_faculty_slug" name="faculty_slug"></select>
                                                    </div>
                                                    <div>
                                                        <label class="fx-label" for="m_email">Email 
                                                            <i class="fx-req">*</i>
                                                        </label>
                                                        <input class="fx-input" type="email" id="m_email" name="email" placeholder="teacher@university.edu">
                                                    </div>
                                                    <div>
                                                        <label class="fx-label" for="m_phone">Phone 
                                                            <i class="fx-req">*</i>
                                                        </label>
                                                        <input class="fx-input" type="text" id="m_phone" name="phone" placeholder="+1-202-555-0100">
                                                    </div>
                                                    <div>
                                                        <label class="fx-label" for="m_status">Status</label>
                                                        <select class="fx-select" id="m_status" name="status">
                                                            <option value="active">Active (visible)</option>
                                                            <option value="inactive">Inactive (hidden)</option>
                                                        </select>
                                                    </div>
                                                    <div>
                                                        <label class="fx-label" for="m_sort">Display order</label>
                                                        <input class="fx-input" type="number" min="0" id="m_sort" name="sort_order" placeholder="Auto">
                                                    </div>
                                                    <div>
                                                        <label class="fx-label">Profile image <i class="fx-req">*</i></label>
                                                        <label class="fx-drop fx-drop--sq" id="m_drop" for="m_image">
                                                            <img alt="">
                                                            <div class="fx-drop__ph"><i class="fa-solid fa-camera"></i><b>Upload photo</b>
                                                                <span>JPG, PNG, WEBP, GIF · max 5 MB</span>
                                                            </div>
                                                        </label>
                                                        <input type="file" id="m_image" name="image" accept="image/*" hidden>
                                                    </div>
                                                    <div class="fx-social">
                                                        <label class="fx-label" style="margin-bottom:-2px">Social links 
                                                            <span style="font-weight:500;color:var(--mute)">(optional)</span>
                                                        </label>
                                                        <div class="fx-ico-in">
                                                            <i class="fa-brands fa-facebook-f"></i>
                                                            <input class="fx-input" type="url" id="m_fb" name="fb" placeholder="https://facebook.com/…">
                                                        </div>
                                                        <div class="fx-ico-in">
                                                            <i class="fa-brands fa-linkedin-in"></i>
                                                            <input class="fx-input" type="url" id="m_li" name="li" placeholder="https://linkedin.com/in/…">
                                                        </div>
                                                        <div class="fx-ico-in">
                                                            <i class="fa-brands fa-medium"></i>
                                                            <input class="fx-input" type="url" id="m_md" name="md" placeholder="https://medium.com/@…">
                                                        </div>
                                                        <div class="fx-ico-in">
                                                            <i class="fa-brands fa-youtube"></i>
                                                            <input class="fx-input" type="url" id="m_yt" name="yt" placeholder="https://youtube.com/…">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="fx-box">
                                                <h3 class="fx-box__title">
                                                    <i class="fa-solid fa-language"></i> Profile text
                                                </h3>
                                                <div id="mLang"></div>
                                            </div>

                                            <div class="fx-box">
                                                <h3 class="fx-box__title">
                                                    <i class="fa-solid fa-id-card"></i> Profile details 
                                                    <span style="font-weight:500;text-transform:none;letter-spacing:0">(shown on faculty-details.php)</span>
                                                </h3>
                                                <div id="dNote" class="fx-empty" style="display:none;margin-bottom:12px">
                                                    <i class="fa-solid fa-triangle-exclamation"></i>Table <b>faculty_member_details</b> not found. Import <b>faculty_details.sql</b> to enable saving these fields.
                                                </div>
                                                <div id="dLang"></div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </section>

                            <dialog class="fx-dialog" id="fxDialog">
                                <form method="dialog">
                                    <div class="fx-dialog__ico"><i class="fa-solid fa-triangle-exclamation"></i></div>
                                    <h3>Are you sure?</h3>
                                    <p></p>
                                    <div class="fx-dialog__btns">
                                        <button class="fx-btn fx-btn--ghost" value="cancel">Cancel</button>
                                        <button class="fx-btn fx-btn--pri" style="background:var(--bad);box-shadow:none" value="ok" data-ok>Delete</button>
                                    </div>
                                </form>
                            </dialog>
                            <div id="fxToast" aria-live="polite"></div>
                        </div><!-- /#fx -->

                    </div><!-- /.content-wrapper -->
                </div><!-- /.main-panel -->
            </div><!-- /.page-body-wrapper -->
        </div><!-- /.container-scroller -->

        <script src="js/bootstrap.bundle.min.js"></script>

        <script src="vendors/base/vendor.bundle.base.js"></script>

        <script src="vendors/chart.js/Chart.min.js"></script>

        <script src="js/jquery.cookie.js" type="text/javascript"></script>

        <script src="js/off-canvas.js"></script>

        <script src="js/hoverable-collapse.js"></script>

        <script src="js/template.js"></script>

        <script src="js/todolist.js"></script>

        <script src="js/dashboard.js"></script>

        <script>
            (function () {
                'use strict';

                /* ---------- data from PHP ---------- */
                const FACULTIES = <?= json_encode($faculty_rows, $FX_JSON); ?>;
                const MEMBERS   = <?= json_encode($member_rows,  $FX_JSON); ?>;
                const CSRF      = <?= json_encode($_SESSION['fx_csrf']); ?>;
                const HAS_DETAILS = <?= json_encode($FX_HAS_DETAILS); ?>;
                const HAS_BANNER = <?= json_encode($FX_HAS_BANNER); ?>;

                /* ---------- config ---------- */
                const LANGS = [
                    {
                        c: 'en', label: 'English',  short: 'EN'
                    },
                    {
                        c: 'bn', label: 'বাংলা',     short: 'BN'
                    },
                    {
                        c: 'fr', label: 'Français', short: 'FR'
                    },
                    {
                        c: 'es', label: 'Español',  short: 'ES'
                    },
                    {
                        c: 'ru', label: 'Русский',  short: 'RU'
                    }
                ];
                const F_SCHEMA = [
                    {
                        k: 'faculty_name',     label: 'Faculty name',          type: 'text', req: true, ph: 'Faculty of Computer Science and Engineering'
                    },
                    {
                        k: 'head_name',        label: 'Head / Dean name',      type: 'text', req: true, ph: 'Dr. Alexander Bennett'
                    },
                    {
                        k: 'head_designation', label: 'Head designation',      type: 'text', req: true, ph: 'Professor and Head'
                    },
                    {
                        k: 'title_1', label: 'Section 1 · Title',       type: 'text', ph: "It's Your Time Join to Explore"
                    },
                    {
                        k: 'desc_1',  label: 'Section 1 · Description', type: 'area', rows: 4
                    },
                    {
                        k: 'title_2', label: 'Section 2 · Title',       type: 'text', ph: 'Learn to Lead'
                    },
                    {
                        k: 'desc_2',  label: 'Section 2 · Description', type: 'area', rows: 4
                    },
                    {
                        k: 'title_3', label: 'Section 3 · Title',       type: 'text', ph: 'Challenge Yourself to Change the World'
                    },
                    {
                        k: 'desc_3',  label: 'Section 3 · Description', type: 'area', rows: 4
                    },
                    {
                        k: 'mission', label: 'Mission', type: 'area', rows: 4
                    },
                    {
                        k: 'vision',  label: 'Vision',  type: 'area', rows: 4
                    }
                ];
                const M_SCHEMA = [
                    {
                        k: 'name',        label: 'Name',        type: 'text', req: true, ph: 'Dr. John Doe'
                    },
                    {
                        k: 'designation', label: 'Designation', type: 'text', req: true, ph: 'Assistant Professor'
                    },
                    {
                        k: 'speciality',  label: 'Speciality / Research interest', type: 'area', req: true, rows: 4, ph: 'Specializes in … Focuses on …'
                    }
                ];

                const D_SCHEMA = [
                    {
                        k: 'intro',        label: 'Short introduction',                 type: 'area', rows: 3, ph: 'Dr. John Doe serves as … earned a Ph.D. in … and has been teaching since …'
                    },
                    {
                        k: 'biography',    label: 'Biography',                          type: 'area', rows: 6
                    },
                    {
                        k: 'education',    label: 'Education (one item per line)',      type: 'area', rows: 4, ph: 'Ph.D., Computer Science, University name'
                    },
                    {
                        k: 'expertise',    label: 'Areas of expertise (comma separated)', type: 'area', rows: 3
                    },
                    {
                        k: 'courses',      label: 'Courses (one per line)',             type: 'area', rows: 4, ph: 'CSE 1101 Programming Fundamentals'
                    },
                    {
                        k: 'publications', label: 'Publications (one per line)',        type: 'area', rows: 5
                    }
                ];

                /* ---------- tiny helpers ---------- */
                const $  = (s, r = document) => r.querySelector(s);
                const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
                const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
                }[c]));
                const same = (a, b) => Number(a) === Number(b);

                const KEY = 'fx_faculty_state_v1';
                const S = {
                    view: 'faculty', fid: null, mid: null, mfac: ''
                };
                try {
                    Object.assign(S, JSON.parse(sessionStorage.getItem(KEY) || '{}'));
                } catch (e) {}
                const persist = () => {
                    try {
                        sessionStorage.setItem(KEY, JSON.stringify(S));
                    } catch (e) {}
                };

                function toast(msg, type) {
                    const t = document.createElement('div');
                    t.className = 'fx-toast fx-toast--' + (type === 'ok' ? 'ok' : 'err');
                    t.innerHTML = '<i class="fa-solid ' + (type === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation') + '"></i><span>' + esc(msg) + '</span>';
                    $('#fxToast').appendChild(t);
                    setTimeout(() => {
                        t.style.opacity = '0';
                        t.style.transition = 'opacity .3s';
                        setTimeout(() => t.remove(), 300);
                    }, 3800);
                }

                function confirmBox(title, text, okLabel) {
                    return new Promise(resolve => {
                        const d = $('#fxDialog');
                        if (typeof d.showModal !== 'function') {
                            resolve(window.confirm(title + '\n' + text));
                            return;
                        }
                        $('h3', d).textContent = title;
                        $('p', d).textContent = text;
                        $('[data-ok]', d).textContent = okLabel || 'Delete';
                        d.returnValue = '';
                        d.addEventListener('close', () => resolve(d.returnValue === 'ok'), {
                            once: true
                        });
                        d.showModal();
                    });
                }

                async function post(fd, btn) {
                    fd.append('csrf', CSRF);
                    btn && btn.classList.add('is-busy');
                    try {
                        const res = await fetch(location.href.split('#')[0], {
                            method: 'POST', body: fd, credentials: 'same-origin'
                        });
                        const txt = await res.text();
                        try {
                            return JSON.parse(txt);
                        } catch (e) {
                            return {
                                ok: false, message: 'Unexpected server response. Please reload the page and try again.'
                            };
                        }
                    } catch (e) {
                        return {
                            ok: false, message: 'Network error. Please check your connection and try again.'
                        };
                    } finally {
                        btn && btn.classList.remove('is-busy');
                    }
                }

                /* ---------- language completion ---------- */
                function filledCount(rec, schema, code) {
                    let n = 0;
                    schema.forEach(f => {
                        const v = code === 'en' ? rec[f.k] : (rec.tr && rec.tr[code] && rec.tr[code][f.k]);
                        if (String(v ?? '').trim()) n++;
                    });
                    return n;
                }
                const stateOf = (n, total) => n === 0 ? 'none' : (n === total ? 'full' : 'part');
                function chipsHtml(rec, schema) {
                    return '<span class="fx-chips">' + LANGS.map(L => {
                        const n = filledCount(rec, schema, L.c);
                        return '<i class="fx-chip" data-s="' + stateOf(n, schema.length) + '" title="' + esc(L.label) + ': ' + n + '/' + schema.length + ' fields">' + L.short + '</i>';
                    }).join('') + '</span>';
                }

                /* ---------- language tabs form ---------- */
                function LangForm(root, prefix, schema) {
                    const fieldHtml = (L, f) => {
                        const id = prefix + '_' + L.c + '_' + f.k;
                        const name = L.c === 'en' ? f.k : 'tr[' + L.c + '][' + f.k + ']';
                        const ph = L.c === 'en' && f.ph ? ' placeholder="' + esc(f.ph) + '"' : '';
                        const ctl = f.type === 'area'
                            ? '<textarea class="fx-textarea" id="' + id + '" name="' + name + '" rows="' + (f.rows || 4) + '" lang="' + L.c + '"' + ph + '></textarea>'
                            : '<input class="fx-input" type="text" id="' + id + '" name="' + name + '" lang="' + L.c + '"' + ph + '>';
                        return '<div class="fx-field' + (f.type === 'area' ? ' fx-field--wide' : '') + '">'
                        + '<label for="' + id + '">' + esc(f.label) + (L.c === 'en' && f.req ? '<i class="fx-req">*</i>' : '') + '</label>'
                        + (L.c !== 'en' ? '<div class="fx-ref" data-ref="' + f.k + '"></div>' : '')
                        + ctl + '</div>';
                    };

                    root.innerHTML =
                    '<div class="fx-tabs" role="tablist">' + LANGS.map((L, i) =>
                        '<button type="button" class="fx-tab' + (i ? '' : ' is-on') + '" data-lang="' + L.c + '" role="tab"><span class="fx-tab__dot" data-s="none"></span>' + esc(L.label) + '<em>' + L.short + '</em></button>'
                    ).join('') + '</div>' +
                    LANGS.map((L, i) =>
                        '<div class="fx-pane' + (i ? '' : ' is-on') + '" data-pane="' + L.c + '">' +
                        (L.c === 'en' ? '' :
                            '<div class="fx-pane__bar"><span>Translate into <b>' + esc(L.label) + '</b>. Empty fields fall back to English.</span>' +
                            '<button type="button" class="fx-link" data-copy="' + L.c + '"><i class="fa-regular fa-copy"></i> Fill empty short fields from English</button></div>') +
                        '<div class="fx-fields">' + schema.map(f => fieldHtml(L, f)).join('') + '</div></div>'
                    ).join('');

                    const q = (c, k) => root.querySelector('#' + prefix + '_' + c + '_' + k);

                    function refresh() {
                        LANGS.forEach(L => {
                            let n = 0;
                            schema.forEach(f => {
                                if (q(L.c, f.k).value.trim()) n++;
                            });
                            const tab = root.querySelector('.fx-tab[data-lang="' + L.c + '"]');
                            tab.querySelector('.fx-tab__dot').dataset.s = stateOf(n, schema.length);
                            tab.title = n + ' / ' + schema.length + ' fields filled';
                        });
                        schema.forEach(f => {
                            const v = q('en', f.k).value.trim();
                            root.querySelectorAll('.fx-ref[data-ref="' + f.k + '"]').forEach(el => {
                                el.textContent = 'EN · ' + (v || '(empty)');
                                el.title = v;
                                el.classList.toggle('is-empty', !v);
                            });
                        });
                    }
                    function show(code) {
                        $$('.fx-tab', root).forEach(t => t.classList.toggle('is-on', t.dataset.lang === code));
                        $$('.fx-pane', root).forEach(p => p.classList.toggle('is-on', p.dataset.pane === code));
                    }
                    function fill(rec) {
                        LANGS.forEach(L => schema.forEach(f => {
                            let v = '';
                            if (rec) v = L.c === 'en' ? rec[f.k] : (rec.tr && rec.tr[L.c] ? rec.tr[L.c][f.k] : '');
                            q(L.c, f.k).value = v == null ? '' : v;
                            q(L.c, f.k).classList.remove('is-bad');
                        }));
                        refresh();
                        show('en');
                    }
                    function validate() {
                        let first = null;
                        schema.forEach(f => {
                            if (!f.req) return;
                            const el = q('en', f.k), bad = !el.value.trim();
                            el.classList.toggle('is-bad', bad);
                            if (bad && !first) first = el;
                        });
                        if (first) {
                            show('en');
                            first.focus();
                        }
                        return !first;
                    }

                    root.addEventListener('input', e => {
                        e.target.classList.remove('is-bad');
                        refresh();
                    });
                    root.addEventListener('click', e => {
                        const tab = e.target.closest('.fx-tab');
                        if (tab) {
                            show(tab.dataset.lang);
                            return;
                        }
                        const cp = e.target.closest('[data-copy]');
                        if (cp) {
                            const code = cp.dataset.copy;
                            schema.filter(f => f.type === 'text').forEach(f => {
                                const t = q(code, f.k);
                                if (!t.value.trim()) t.value = q('en', f.k).value;
                            });
                            refresh();
                        }
                    });
                    return {
                        fill, refresh, show, validate
                    };
                }

                /* ---------- image drop tiles ---------- */
                function Drop(inputSel, dropSel) {
                    const input = $(inputSel), wrap = $(dropSel), img = $('img', wrap);
                    function set(url) {
                        if (url) {
                            img.src = url;
                            wrap.classList.add('is-filled');
                        } else {
                            img.removeAttribute('src');
                            wrap.classList.remove('is-filled');
                        }
                    }
                    input.addEventListener('change', () => {
                        const file = input.files && input.files[0];
                        if (!file) return;
                        if (file.size > 5 * 1024 * 1024) {
                            toast('Image must be 5 MB or smaller.', 'err');
                            input.value = '';
                            return;
                        }
                        const r = new FileReader();
                        r.onload = e => set(e.target.result);
                        r.readAsDataURL(file);
                    });
                    return {
                        set, input
                    };
                }

                const initials = s => String(s || '?').replace(/^(Dr\.?|Prof\.?|Faculty of)\s+/i, '').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
                const B_SCHEMA = [
                    {
                        k: 'crumb_title', label: 'Banner title (big heading)', type: 'text', ph: 'Faculty of Computer Science and Engineering'
                    },
                    {
                        k: 'crumb_home',  label: 'Breadcrumb first word ("Home")', type: 'text', ph: 'Home'
                    },
                    {
                        k: 'crumb_label', label: 'Breadcrumb word (e.g. "Faculty")', type: 'text', ph: 'Faculty'
                    }
                ];
                const thumb = (path, name) => '<span class="fx-thumb">' + (path ? '<img src="../' + esc(path) + '" alt="" loading="lazy">' : esc(initials(name))) + '</span>';

                /* =========================================================
       FACULTY PAGES
       ========================================================= */
                const fLang = LangForm($('#fLang'), 'f', F_SCHEMA);
                const fMain = Drop('#f_image_main', '#f_drop_main');
                const fBottom = Drop('#f_image_bottom', '#f_drop_bottom');
                const fBanner = Drop('#f_image_banner', '#f_drop_banner');
                const bLang = LangForm($('#bLang'), 'b', B_SCHEMA);
                if (!HAS_BANNER) $('#bNote').style.display = '';
                const memberCount = slug => MEMBERS.filter(m => m.faculty_slug === slug).length;

                function fRenderList() {
                    const q = $('#fSearch').value.toLowerCase().trim();
                    const list = FACULTIES.filter(f => !q || (f.faculty_name + ' ' + f.slug).toLowerCase().includes(q));
                    $('#fCount').textContent = FACULTIES.length;
                    $('#fList').innerHTML = list.length ? list.map(f =>
                        '<button type="button" class="fx-item' + (same(f.id, S.fid) ? ' is-on' : '') + '" data-id="' + Number(f.id) + '">' +
                        thumb(f.image_main, f.faculty_name) +
                        '<span class="fx-item__txt"><b>' + esc(f.faculty_name) + '</b><small>' + esc(f.slug) + ' · ' + memberCount(f.slug) + ' members</small>' + chipsHtml(f, F_SCHEMA) + '</span>' +
                        '</button>').join('')
                        : '<div class="fx-empty"><i class="fa-regular fa-folder-open"></i>No faculty found.</div>';
                }

                function fNewForm() {
                    S.fid = null;
                    persist();
                    $('#fForm').reset();
                    $('#f_id').value = '';
                    fLang.fill(null);
                    bLang.fill(null);
                    fMain.set('');
                    fBottom.set('');
                    fBanner.set('');
                    $('#fTitle').textContent = 'New faculty';
                    $('#fSub').textContent = 'Fill the English tab first, then translate.';
                    $('#fDel').hidden = true;
                    fRenderList();
                }
                function fSelect(id) {
                    const f = FACULTIES.find(x => same(x.id, id));
                    if (!f) return fNewForm();
                    S.fid = Number(f.id);
                    persist();
                    $('#fForm').reset();
                    $('#f_id').value = f.id;
                    $('#f_slug').value = f.slug || '';
                    fLang.fill(f);
                    bLang.fill(f.b || null);
                    fBanner.set(f.b && f.b.banner_image ? '../' + f.b.banner_image : '');
                    fMain.set(f.image_main ? '../' + f.image_main : '');
                    fBottom.set(f.image_bottom ? '../' + f.image_bottom : '');
                    $('#fTitle').textContent = f.faculty_name || 'Edit faculty';
                    $('#fSub').textContent = 'Slug: ' + f.slug + ' · ' + memberCount(f.slug) + ' members';
                    $('#fDel').hidden = false;
                    fRenderList();
                }
                async function fSave() {
                    const btn = $('#fSave');
                    const slugEl = $('#f_slug');
                    slugEl.classList.toggle('is-bad', !slugEl.value.trim());
                    const enOk = fLang.validate();
                    if (!enOk || !slugEl.value.trim()) {
                        if (!enOk) toast('Please fill the required fields on the English tab.', 'err');
                        else {
                            slugEl.focus();
                            toast('Slug is required.', 'err');
                        }
                        return;
                    }
                    const isNew = !$('#f_id').value;
                    if (isNew && (!$('#f_image_main').files[0] || !$('#f_image_bottom').files[0])) {
                        toast('Main image and bottom image are required for a new faculty.', 'err');
                        return;
                    }
                    const fd = new FormData($('#fForm'));
                    fd.append('action', 'faculty_save');
                    const out = await post(fd, btn);
                    toast(out.message, out.ok ? 'ok' : 'err');
                    if (out.ok) {
                        if (out.data && out.data.id) S.fid = Number(out.data.id);
                        persist();
                        setTimeout(() => location.reload(), 700);
                    }
                }
                async function fDelete() {
                    const id = $('#f_id').value;
                    if (!id) return;
                    if (!await confirmBox('Delete this faculty?', 'The faculty page and its images will be removed permanently. This cannot be undone.')) return;
                    const fd = new FormData();
                    fd.append('action', 'faculty_delete');
                    fd.append('faculty_id', id);
                    const out = await post(fd, $('#fDel'));
                    toast(out.message, out.ok ? 'ok' : 'err');
                    if (out.ok) {
                        S.fid = null;
                        persist();
                        setTimeout(() => location.reload(), 700);
                    }
                }

                $('#fList').addEventListener('click', e => {
                    const b = e.target.closest('.fx-item');
                    if (b) fSelect(b.dataset.id);
                });
                $('#fSearch').addEventListener('input', fRenderList);
                $('#fNew').addEventListener('click', fNewForm);
                $('#fSave').addEventListener('click', fSave);
                $('#fDel').addEventListener('click', fDelete);
                $('#fForm').addEventListener('submit', e => e.preventDefault());

                /* =========================================================
       MEMBERS
       ========================================================= */
                const mLang = LangForm($('#mLang'), 'm', M_SCHEMA);
                const mImg = Drop('#m_image', '#m_drop');
                const dLang = LangForm($('#dLang'), 'd', D_SCHEMA);
                if (!HAS_DETAILS) $('#dNote').style.display = '';

                function facOptions() {
                    return FACULTIES.map(f => '<option value="' + esc(f.slug) + '">' + esc(f.faculty_name) + '</option>').join('');
                }

                function mRenderList() {
                    const q = $('#mSearch').value.toLowerCase().trim();
                    const list = MEMBERS.filter(m => m.faculty_slug === S.mfac)
                        .filter(m => !q || (m.name + ' ' + m.designation + ' ' + m.speciality).toLowerCase().includes(q));
                    $('#mCount').textContent = list.length;
                    $('#mList').innerHTML = list.length ? list.map(m =>
                        '<div class="fx-item' + (same(m.id, S.mid) ? ' is-on' : '') + '" data-id="' + Number(m.id) + '" role="button" tabindex="0">' +
                        thumb(m.image, m.name) +
                        '<span class="fx-item__txt"><b>' + esc(m.name) + '</b><small>' + esc(m.designation) + (m.status === 'inactive' ? ' · <span class="fx-badge fx-badge--off">Hidden</span>' : '') + '</small>' + chipsHtml(m, M_SCHEMA) + '</span>' +
                        '<button type="button" class="fx-iconbtn" data-del="' + Number(m.id) + '" title="Delete member" aria-label="Delete member"><i class="fa-solid fa-trash"></i></button>' +
                        '</div>').join('')
                        : '<div class="fx-empty"><i class="fa-regular fa-user"></i>No members in this faculty yet.</div>';
                }

                function mNewForm() {
                    S.mid = null;
                    persist();
                    $('#mForm').reset();
                    $('#m_id').value = '';
                    $('#m_faculty_slug').value = S.mfac;
                    mLang.fill(null);
                    dLang.fill(null);
                    mImg.set('');
                    $('#mTitle').textContent = 'New member';
                    $('#mSub').textContent = 'Fill the English tab first, then translate.';
                    $('#mDel').hidden = true;
                    mRenderList();
                }
                function mSelect(id) {
                    const m = MEMBERS.find(x => same(x.id, id));
                    if (!m) return mNewForm();
                    S.mid = Number(m.id);
                    persist();
                    $('#mForm').reset();
                    $('#m_id').value = m.id;
                    $('#m_faculty_slug').value = m.faculty_slug;
                    $('#m_email').value = m.email || '';
                    $('#m_phone').value = m.phone || '';
                    $('#m_status').value = m.status === 'inactive' ? 'inactive' : 'active';
                    $('#m_sort').value = m.sort_order ?? '';
                    ['fb', 'li', 'md', 'yt'].forEach(k => {
                        $('#m_' + k).value = m[k] || '';
                    });
                    mLang.fill(m);
                    dLang.fill(m.d || null);
                    mImg.set(m.image ? '../' + m.image : '');
                    $('#mTitle').textContent = m.name || 'Edit member';
                    $('#mSub').textContent = m.designation || '';
                    $('#mDel').hidden = false;
                    mRenderList();
                }
                async function mSave() {
                    const btn = $('#mSave');
                    const req = [['#m_email'], ['#m_phone'], ['#m_faculty_slug']];
                    let bad = false;
                    req.forEach(([s]) => {
                        const el = $(s);
                        const b = !el.value.trim();
                        el.classList.toggle('is-bad', b);
                        bad = bad || b;
                    });
                    const enOk = mLang.validate();
                    if (!enOk) {
                        toast('Please fill the required fields on the English tab.', 'err');
                        return;
                    }
                    if (bad) {
                        toast('Faculty, email and phone are required.', 'err');
                        return;
                    }
                    if (!$('#m_id').value && !$('#m_image').files[0]) {
                        toast('Profile image is required for a new member.', 'err');
                        return;
                    }

                    const fd = new FormData($('#mForm'));
                    fd.append('action', 'member_save');
                    const out = await post(fd, btn);
                    toast(out.message, out.ok ? 'ok' : 'err');
                    if (out.ok) {
                        if (out.data && out.data.id) S.mid = Number(out.data.id);
                        S.mfac = $('#m_faculty_slug').value;
                        persist();
                        setTimeout(() => location.reload(), 700);
                    }
                }
                async function mDelete(id) {
                    id = id || $('#m_id').value;
                    if (!id) return;
                    if (!await confirmBox('Delete this member?', 'The member and the profile photo will be removed permanently.')) return;
                    const fd = new FormData();
                    fd.append('action', 'member_delete');
                    fd.append('member_id', id);
                    const out = await post(fd, $('#mDel'));
                    toast(out.message, out.ok ? 'ok' : 'err');
                    if (out.ok) {
                        S.mid = null;
                        persist();
                        setTimeout(() => location.reload(), 700);
                    }
                }

                $('#mList').addEventListener('click', e => {
                    const del = e.target.closest('[data-del]');
                    if (del) {
                        e.stopPropagation();
                        mDelete(del.dataset.del);
                        return;
                    }
                    const row = e.target.closest('.fx-item');
                    if (row) mSelect(row.dataset.id);
                });
                $('#mList').addEventListener('keydown', e => {
                    if ((e.key === 'Enter' || e.key === ' ') && e.target.classList.contains('fx-item')) {
                        e.preventDefault();
                        mSelect(e.target.dataset.id);
                    }
                });
                $('#mSearch').addEventListener('input', mRenderList);
                $('#mFilter').addEventListener('change', () => {
                    S.mfac = $('#mFilter').value;
                    persist();
                    mRenderList();
                    if (!$('#m_id').value) $('#m_faculty_slug').value = S.mfac;
                });
                $('#mNew').addEventListener('click', mNewForm);
                $('#mSave').addEventListener('click', mSave);
                $('#mDel').addEventListener('click', () => mDelete());
                $('#mForm').addEventListener('submit', e => e.preventDefault());
                $$('#m_email,#m_phone,#m_faculty_slug,#f_slug').forEach(el => el.addEventListener('input', () => el.classList.remove('is-bad')));

                /* =========================================================
       VIEW SWITCH + BOOT
       ========================================================= */
                function setView(v) {
                    S.view = v === 'members' ? 'members' : 'faculty';
                    persist();
                    $('#viewFaculty').hidden = S.view !== 'faculty';
                    $('#viewMembers').hidden = S.view !== 'members';
                    $$('.fx-seg button').forEach(b => b.classList.toggle('is-on', b.dataset.view === S.view));
                }
                $$('.fx-seg button').forEach(b => b.addEventListener('click', () => setView(b.dataset.view)));

                $('#stF').textContent = FACULTIES.length;
                $('#stM').textContent = MEMBERS.length;

                $('#mFilter').innerHTML = facOptions();
                $('#m_faculty_slug').innerHTML = facOptions();
                if (!FACULTIES.some(f => f.slug === S.mfac)) S.mfac = FACULTIES.length ? FACULTIES[0].slug : '';
                $('#mFilter').value = S.mfac;

                setView(S.view);
                FACULTIES.some(f => same(f.id, S.fid)) ? fSelect(S.fid) : (FACULTIES.length ? fSelect(FACULTIES[0].id) : fNewForm());
                MEMBERS.some(m => same(m.id, S.mid) && m.faculty_slug === S.mfac) ? mSelect(S.mid) : mNewForm();
            })();
        </script>

        <script>
            /* sidebar accordion (unchanged behaviour) */
            document.addEventListener("DOMContentLoaded", function () {
                const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');
                toggleLinks.forEach(function (link) {
                    link.addEventListener("click", function (e) {
                        e.preventDefault();
                        const targetMenu = document.querySelector(this.getAttribute("href"));
                        if (!targetMenu) return;
                        const isOpen = targetMenu.classList.contains("show");
                        document.querySelectorAll('#sidebar .submenu.show').forEach(function (menu) {
                            if (menu !== targetMenu) menu.classList.remove("show");
                        });
                        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
                            if (item !== link) item.setAttribute("aria-expanded", "false");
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
