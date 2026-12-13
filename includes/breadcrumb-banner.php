<?php
/**
 * Dynamic breadcrumb banner helper (frontend + admin).
 *
 * Tables (admin page creates them automatically, no manual SQL needed):
 *   breadcrumb_banner_pages         : one row per page (image)
 *   breadcrumb_banner_translations  : crumb text + title per page per language
 *                                     (page_key '__global' holds the "Home" label)
 */

if (!defined('BB_DEFAULT_IMAGE')) {
    define('BB_DEFAULT_IMAGE', 'assets/images/banner/breadcrumb.jpg');
}
if (!defined('BB_LANGS')) {
    define('BB_LANGS', ['en', 'bn', 'es', 'fr', 'ru']);
}

function bb_e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function bb_current_lang(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $l = $_SESSION['lang'] ?? 'en';
    return in_array($l, BB_LANGS, true) ? $l : 'en';
}

/** Create tables if they do not exist (called from the admin page). */
function bb_ensure_tables(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS `breadcrumb_banner_pages` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `page_key` varchar(80) NOT NULL,
        `page_label` varchar(150) NOT NULL,
        `file_name` varchar(150) NOT NULL DEFAULT '',
        `image_path` varchar(500) NOT NULL DEFAULT '',
        `sort_order` int(11) NOT NULL DEFAULT 0,
        `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_page_key` (`page_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS `breadcrumb_banner_translations` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `page_key` varchar(80) NOT NULL,
        `language_code` varchar(5) NOT NULL,
        `crumb_text` varchar(255) NOT NULL DEFAULT '',
        `title` varchar(255) NOT NULL DEFAULT '',
        `home_text` varchar(100) NOT NULL DEFAULT '',
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_page_lang` (`page_key`,`language_code`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

/**
 * Banner data for one page in one language.
 * Text order: selected language -> English -> $fallback (e.g. text from another DB table).
 */
function bb_get(mysqli $conn, string $pageKey, ?string $lang = null, array $fallback = []): array
{
    $lang = $lang ?: bb_current_lang();
    $out = [
        'image' => BB_DEFAULT_IMAGE,
        'home'  => (string)($fallback['home'] ?? ''),
        'crumb' => (string)($fallback['crumb'] ?? ''),
        'title' => (string)($fallback['title'] ?? ''),
    ];

    try {
        $stmt = $conn->prepare("SELECT image_path FROM breadcrumb_banner_pages WHERE page_key=? LIMIT 1");
        $stmt->bind_param('s', $pageKey);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row && trim((string)$row['image_path']) !== '') {
            $out['image'] = $row['image_path'];
        }

        $keys = [$pageKey, '__global'];
        $langs = array_values(array_unique([$lang, 'en']));
        $rows = [];
        $stmt = $conn->prepare("SELECT page_key, language_code, crumb_text, title, home_text
                                FROM breadcrumb_banner_translations
                                WHERE page_key IN (?, ?) AND language_code IN (?, ?)");
        $l2 = $langs[1] ?? $langs[0];
        $stmt->bind_param('ssss', $keys[0], $keys[1], $langs[0], $l2);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[$r['page_key']][$r['language_code']] = $r;
        }
        $stmt->close();

        $pick = function (string $key, string $col) use ($rows, $lang) {
            foreach ([$lang, 'en'] as $l) {
                $v = trim((string)($rows[$key][$l][$col] ?? ''));
                if ($v !== '') return $v;
            }
            return '';
        };

        if (($v = $pick($pageKey, 'crumb_text')) !== '') $out['crumb'] = $v;
        if (($v = $pick($pageKey, 'title')) !== '')      $out['title'] = $v;
        if (($v = $pick('__global', 'home_text')) !== '') $out['home']  = $v;
    } catch (Throwable $e) {
        // tables not created yet -> keep defaults
    }

    return $out;
}

/** Prints the breadcrumb banner section (same markup as the old static one). */
function bb_render(mysqli $conn, string $pageKey, array $fallback = []): void
{
    $b = bb_get($conn, $pageKey, null, $fallback);
    ?>
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url('<?= bb_e($b['image']) ?>');">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item">
                                <a href="index.php"><?= bb_e($b['home']) ?></a>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page">
                                <?= bb_e($b['crumb']) ?>
                            </li>
                        </ul>
                        <h2 class="section-title"><?= bb_e($b['title']) ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <?php
}
