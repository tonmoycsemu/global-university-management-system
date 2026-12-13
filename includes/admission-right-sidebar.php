<?php
/*
   Admission page right sidebar (5 languages, managed in admin/admission-right-side.php).
   Put this in admission.php in place of the old <div class="col-lg-4 sticky-coloum-item"> ... </div> block:
   <?php include __DIR__ . '/includes/admission-right-sidebar.php'; ?>
*/

if (!isset($conn) || !($conn instanceof mysqli)) {
    $ars_cfg = __DIR__ . '/../admin/config.php';
    if (is_file($ars_cfg)) {
        require_once $ars_cfg;
    }
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    return;
}

$conn->set_charset('utf8mb4');

if (!function_exists('ars_front_e')) {
    function ars_front_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$ars_lc = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));
if (!in_array($ars_lc, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $ars_lc = 'en';
}

// PHP 8.1+ throws when the table is missing: show nothing instead of breaking admission.php.
$ars_s = null;
try {
    $ars_q = $conn->query("SELECT * FROM admission_right_side_settings WHERE id = 1 AND status = 'Active' LIMIT 1");
    $ars_s = ($ars_q && $ars_q->num_rows) ? $ars_q->fetch_assoc() : null;
} catch (Throwable $e) {
    echo '<!-- Admission sidebar: import admission_right_side.sql -->';
    $ars_s = null;
}

if ($ars_s):

    /* Text in the visitor's language, English when the translation is empty. */
    $ars_t = function ($k) use ($ars_s, $ars_lc) {
        $v = trim((string)($ars_s[$k . '_' . $ars_lc] ?? ''));
        return $v !== '' ? $v : trim((string)($ars_s[$k . '_en'] ?? ''));
    };

    /* Links saved in the admin; "#" or empty stays on the page. */
    $ars_url = function ($k, $fallback = '#') use ($ars_s) {
        $v = trim((string)($ars_s[$k] ?? ''));
        return $v !== '' ? $v : $fallback;
    };

    /*
     * Event-card background image uploaded from admin/admission-right-side.php.
     * Stored relative to the website root, e.g. uploads/admission-right-side/file.jpg.
     */
    $ars_bg_image = ltrim(str_replace('\\', '/', trim((string)($ars_s['event_image'] ?? ''))), '/');
    $ars_bg_url = '';

    if ($ars_bg_image !== '') {
        $ars_site_root = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');

        if (is_file($ars_site_root . '/' . $ars_bg_image)) {
            $ars_bg_path = implode('/', array_map('rawurlencode', explode('/', $ars_bg_image)));

            // Root-relative URL (e.g. /unipix/uploads/...) so the image loads from any page/folder.
            $ars_doc_root  = rtrim(str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
            $ars_real_root = rtrim(str_replace('\\', '/', (string)realpath($ars_site_root)), '/');
            $ars_web_base  = null;

            if ($ars_doc_root !== '' && stripos($ars_real_root, $ars_doc_root) === 0) {
                $ars_web_base = (string)substr($ars_real_root, strlen($ars_doc_root));
                if ($ars_web_base !== '' && $ars_web_base[0] !== '/') $ars_web_base = null;
            }

            $ars_bg_url = ($ars_web_base !== null) ? $ars_web_base . '/' . $ars_bg_path : $ars_bg_path;
        } else {
            echo '<!-- Admission sidebar: event image file not found: ' . ars_front_e($ars_bg_image) . ' -->';
        }
    }

    // Dark overlay on top of the uploaded image (0 = none, 1 = black). 0.75 = same as the other sidebars.
    $ars_overlay_opacity = 0.75;

    // Inline !important so the theme's default event background cannot override the uploaded image.
    $ars_bg_style = '';
    if ($ars_bg_url !== '') {
        $ars_overlay = 'rgba(0,0,0,' . $ars_overlay_opacity . ')';
        $ars_bg_style = "background-image: linear-gradient({$ars_overlay}, {$ars_overlay}), url('" . ars_front_e($ars_bg_url) . "') !important;"
            . " background-size: cover !important; background-position: center !important; background-repeat: no-repeat !important;";
    }

    $ars_links = [
        ['admission_label', 'link_admission_url'],
        ['tuition_label', 'link_tuition_url'],
        ['scholarship_label', 'link_scholarship_url'],
        ['research_label', 'link_research_url'],
        ['event_label', 'link_event_url'],
    ];
    $ars_email = trim((string)($ars_s['contact_email'] ?? ''));
    $ars_phone = trim((string)($ars_s['contact_phone'] ?? ''));
    $ars_phone_href = trim((string)($ars_s['phone_url'] ?? ''));
    if ($ars_phone_href === '' && $ars_phone !== '') $ars_phone_href = 'tel:' . preg_replace('/[^0-9+]/', '', $ars_phone);
?>

    <?php if ($ars_bg_style !== '' && !defined('ADMISSION_SIDEBAR_CUSTOM_BG_CSS')): define('ADMISSION_SIDEBAR_CUSTOM_BG_CSS', true); ?>
    <style>
        /* Uploaded background active: clear the theme's default image/dark overlay layers on top of it. */
        .program-event.has-custom-bg::before,
        .program-event.has-custom-bg::after,
        .program-event.has-custom-bg .program-event-content {
            background: transparent !important;
        }
    </style>
    <?php endif; ?>

    <?php if (!defined('ADMISSION_SIDEBAR_CENTER_CSS')): define('ADMISSION_SIDEBAR_CENTER_CSS', true); ?>
    <style>
        /* Admission sidebar: centre the red contact box and the event card text. */
        .program-info.ars-center,
        .program-info.ars-center h5,
        .program-info.ars-center p,
        .program-info.ars-center .contact-info,
        .program-info.ars-center .contact-info a,
        .program-event.ars-center .program-event-content,
        .program-event.ars-center .program-event-content > p,
        .program-event.ars-center .event-title {
            text-align: center !important;
        }

        /* Long text such as "Open for September & January Intake" was justified (big gaps): keep normal spacing. */
        .program-event.ars-center .program-event-content > p {
            text-align-last: center !important;
            word-spacing: normal !important;
        }

        .program-info.ars-center .contact-info a {
            display: block !important;
        }

        .program-event.ars-center .single-event-content-meta {
            justify-content: center !important;
        }

        /* Social Info: heading + icons centred, whatever layout the theme gives these boxes. */
        .program-info.ars-center .social-info {
            display: flex !important;
            flex-direction: column !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            width: 100% !important;
            float: none !important;
        }

        .program-info.ars-center .social-info h5 {
            width: 100% !important;
            text-align: center !important;
        }

        .program-info.ars-center .social-info-link {
            display: flex !important;
            flex-wrap: wrap !important;
            justify-content: center !important;
            align-items: center !important;
            gap: 22px !important;
            width: 100% !important;
            margin-left: auto !important;
            margin-right: auto !important;
            padding-left: 0 !important;
            float: none !important;
        }

        /* Equal spacing on both sides (a one-sided margin would push the icons off-centre). */
        .program-info.ars-center .social-info-link a {
            float: none !important;
            margin-left: 0 !important;
            margin-right: 0 !important;
        }
    </style>
    <?php endif; ?>

    <div class="col-lg-4 sticky-coloum-item">
        <div class="program-sidebar">
            <!-- curriculum -->
            <div class="program-curriculum">
                <h5><?= ars_front_e($ars_t('menu_heading')) ?></h5>
                <div class="program-menu">
                    <ul class="list-unstyled">
                        <?php foreach ($ars_links as $ars_link):
                            $ars_label = $ars_t($ars_link[0]);
                            if ($ars_label === '') continue;
                        ?>
                        <li><a href="<?= ars_front_e($ars_url($ars_link[1])) ?>"><span><i class="fa-light fa-arrow-right"></i></span><span><?= ars_front_e($ars_label) ?></span></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <!-- contact info -->
            <div class="program-info ars-center">
                <h5><?= ars_front_e($ars_t('contact_heading')) ?></h5>
                <?php if ($ars_t('contact_subtitle') !== ''): ?>
                <p><?= ars_front_e($ars_t('contact_subtitle')) ?></p>
                <?php endif; ?>
                <div class="contact-info">
                    <h5><?= ars_front_e($ars_t('contact_label')) ?></h5>
                    <?php if ($ars_email !== ''): ?>
                    <a href="<?= ars_front_e($ars_url('email_url', 'mailto:' . $ars_email)) ?>"><?= ars_front_e($ars_email) ?></a>
                    <?php endif; ?>
                    <?php if ($ars_phone !== ''): ?>
                    <a href="<?= ars_front_e($ars_phone_href) ?>"><?= ars_front_e($ars_phone) ?></a>
                    <?php endif; ?>
                </div>
                <div class="social-info">
                    <h5><?= ars_front_e($ars_t('social_heading')) ?></h5>
                    <div class="social-info-link">
                        <?php foreach (['facebook', 'instagram', 'linkedin', 'pinterest', 'youtube'] as $ars_sn):
                            $ars_href = trim((string)($ars_s[$ars_sn . '_url'] ?? ''));
                            if ($ars_href === '') continue;
                            $ars_external = (bool)preg_match('~^https?://~i', $ars_href);
                        ?>
                        <a href="<?= ars_front_e($ars_href) ?>" aria-label="<?= ucfirst($ars_sn) ?>"<?= $ars_external ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><i class="fa-brands fa-<?= $ars_sn ?>"></i></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- join event -->
            <div class="program-event ars-center<?= $ars_bg_style !== '' ? ' has-custom-bg' : '' ?>"<?= $ars_bg_style !== '' ? ' style="' . $ars_bg_style . '"' : '' ?>>
                <div class="program-event-content">
                    <p><?= ars_front_e($ars_t('event_notice')) ?></p>
                    <h4 class="event-title"><?= ars_front_e($ars_t('event_title')) ?></h4>
                    <div class="single-event-content-meta">
                        <?php if ($ars_t('event_time') !== ''): ?>
                        <div class="event-time">
                            <span><i class="fa-sharp fa-thin fa-clock"></i></span>
                            <span><?= ars_front_e($ars_t('event_time')) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($ars_t('event_place') !== ''): ?>
                        <div class="event-place">
                            <span><i class="fa-sharp fa-thin fa-location-dot"></i></span>
                            <span><?= ars_front_e($ars_t('event_place')) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($ars_t('event_date') !== ''): ?>
                        <div class="event-date">
                            <span><i class="fal fa-calendar"></i></span>
                            <span><?= ars_front_e($ars_t('event_date')) ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                    <a href="<?= ars_front_e($ars_url('event_button_url', 'scholarship.php')) ?>" class="rts-theme-btn with-arrow btn-white lh-100"><?= ars_front_e($ars_t('event_button')) ?>
                    <span><i class="fa-thin fa-arrow-right"></i></span></a>
                </div>
            </div>
        </div>
    </div>

<?php endif; ?>
