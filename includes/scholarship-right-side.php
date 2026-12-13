<?php

if (!isset($conn) || !($conn instanceof mysqli)) {
    $cfg = __DIR__ . '/../admin/config.php';

    if (is_file($cfg)) {
        require_once $cfg;
    }
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    return;
}

$conn->set_charset('utf8mb4');

if (!function_exists('srs_front_e')) {
    function srs_front_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$lc = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));

if (!in_array($lc, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $lc = 'en';
}

$q = $conn->query("
    SELECT *
    FROM scholarship_right_side_settings
    WHERE id = 1 AND status = 'Active'
    LIMIT 1
");

if ($q && $q->num_rows):
    $s = $q->fetch_assoc();

    $t = function ($k) use ($s, $lc) {
        $v = trim((string)($s[$k . '_' . $lc] ?? ''));

        return $v !== '' ? $v : ($s[$k . '_en'] ?? '');
    };

    /*
     * The stored path is relative to the website root, e.g. uploads/scholarship-right-side/file.jpg.
     */
    $srs_bg_image = ltrim(str_replace('\\', '/', trim((string)($s['event_image'] ?? ''))), '/');
    $srs_bg_url = '';

    if ($srs_bg_image !== '') {
        $srs_site_root = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');

        if (is_file($srs_site_root . '/' . $srs_bg_image)) {
            $srs_bg_path = implode('/', array_map('rawurlencode', explode('/', $srs_bg_image)));

            // Build a root-relative URL (e.g. /nexora/uploads/...) so the image loads from any page/folder.
            $srs_doc_root  = rtrim(str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
            $srs_real_root = rtrim(str_replace('\\', '/', (string)realpath($srs_site_root)), '/');
            $srs_web_base  = null;

            if ($srs_doc_root !== '' && stripos($srs_real_root, $srs_doc_root) === 0) {
                $srs_web_base = (string)substr($srs_real_root, strlen($srs_doc_root));
                if ($srs_web_base !== '' && $srs_web_base[0] !== '/') $srs_web_base = null;
            }

            $srs_bg_url = ($srs_web_base !== null)
                ? $srs_web_base . '/' . $srs_bg_path
                : $srs_bg_path;
        } else {
            echo '<!-- Scholarship sidebar: event image file not found: ' . srs_front_e($srs_bg_image) . ' -->';
        }
    }

    // 0.75 = same as the department pages sidebar.
    $srs_overlay_opacity = 0.75;

    // Inline !important so the theme's default event background cannot override the uploaded image.
    $srs_bg_style = '';
    if ($srs_bg_url !== '') {
        $srs_overlay = 'rgba(0,0,0,' . $srs_overlay_opacity . ')';
        $srs_bg_style = "background-image: linear-gradient({$srs_overlay}, {$srs_overlay}), url('" .
            srs_front_e($srs_bg_url) . "') !important;" .
            " background-size: cover !important; background-position: center !important; background-repeat: no-repeat !important;";
    }
?>

    <?php if ($srs_bg_style !== '' && !defined('SCHOLARSHIP_SIDEBAR_CUSTOM_BG_CSS')): define('SCHOLARSHIP_SIDEBAR_CUSTOM_BG_CSS', true); ?>
    <style>
        /* Uploaded background active: clear the theme's default image/dark overlay layers on top of it. */
        .program-event.has-custom-bg::before,
        .program-event.has-custom-bg::after,
        .program-event.has-custom-bg .program-event-content {
            background: transparent !important;
        }
    </style>
    <?php endif; ?>

    <?php if (!defined('SCHOLARSHIP_SIDEBAR_CENTER_CSS')): define('SCHOLARSHIP_SIDEBAR_CENTER_CSS', true); ?>
    <style>
        /* Scholarship sidebar: centre the red info box and the event card text. */
        .program-info.srs-center,
        .program-info.srs-center h5,
        .program-info.srs-center p,
        .program-info.srs-center .contact-info,
        .program-info.srs-center .contact-info a,
        .program-event.srs-center .program-event-content,
        .program-event.srs-center .program-event-content > p {
            text-align: center !important;
        }

        /* Social Info: heading + icons centred, whatever layout the theme gives these boxes. */
        .program-info.srs-center .social-info {
            display: flex !important;
            flex-direction: column !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            width: 100% !important;
            float: none !important;
        }

        .program-info.srs-center .social-info h5 {
            width: 100% !important;
            text-align: center !important;
        }

        .program-info.srs-center .social-info-link {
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
        .program-info.srs-center .social-info-link a {
            float: none !important;
            margin-left: 0 !important;
            margin-right: 0 !important;
        }
    </style>
    <?php endif; ?>

    <div class="col-lg-4 col-md-11 sticky-coloum-item">
        <div class="program-sidebar">

            <div class="program-curriculum">
                <h6 class="heading-title">
                    <?=srs_front_e($t('program_heading'))?>
                </h6>

                <div class="program-menu">
                    <ul class="list-unstyled">
                        <?php foreach ([
                            ['admission_label', 'admission.php'],
                            ['tuition_label', 'tuition-fee.php'],
                            ['scholarship_label', 'scholarship.php'],
                            ['research_label', 'research.php'],
                            ['event_label', 'event.php']
                        ] as $it):?>
                            <li>
                                <a href="<?=srs_front_e($it[1])?>">
                                    <span>
                                        <i class="fa-light fa-arrow-right"></i>
                                    </span>
                                    <?=srs_front_e($t($it[0]))?>
                                </a>
                            </li>
                        <?php endforeach;?>
                    </ul>
                </div>
            </div>

            <div class="program-info srs-center">
                <h5>
                    <?=srs_front_e($t('contact_heading'))?>
                </h5>

                <p>
                    <?=srs_front_e($t('university_name'))?>
                </p>

                <div class="contact-info">
                    <h5>
                        <?=srs_front_e($t('contact_label'))?>
                    </h5>

                    <?php if (!empty($s['contact_email'])):?>
                        <a href="<?=srs_front_e($s['email_url'] ?: 'mailto:' . $s['contact_email'])?>">
                            <?=srs_front_e($s['contact_email'])?>
                        </a>
                    <?php endif;?>

                    <?php if (!empty($s['contact_phone'])):?>
                        <a href="<?=srs_front_e($s['phone_url'] ?: 'tel:' . $s['contact_phone'])?>">
                            <?=srs_front_e($s['contact_phone'])?>
                        </a>
                    <?php endif;?>
                </div>

                <div class="social-info">
                    <h5>
                        <?=srs_front_e($t('social_heading'))?>
                    </h5>

                    <div class="social-info-link">
                        <?php foreach (['facebook', 'instagram', 'linkedin', 'pinterest', 'youtube'] as $sn):?>
                            <?php if (!empty($s[$sn . '_url'])):?>
                                <a
                                    href="<?=srs_front_e($s[$sn . '_url'])?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <i class="fa-brands fa-<?=$sn?>"></i>
                                </a>
                            <?php endif;?>
                        <?php endforeach;?>
                    </div>
                </div>
            </div>

            <div
                class="program-event srs-center<?= $srs_bg_style !== '' ? ' has-custom-bg' : ''; ?>"
                <?php if ($srs_bg_style !== ''):?>
                    style="<?= $srs_bg_style ?>"
                <?php endif;?>
            >
                <div class="program-event-content">
                    <p>
                        <?=srs_front_e($t('event_accepting'))?>
                    </p>

                    <h4 class="event-title">
                        <?=srs_front_e($t('event_title'))?>
                    </h4>

                    <div class="single-event-content-meta">
                        <div class="event-time">
                            <span>
                                <i class="fa-sharp fa-thin fa-clock"></i>
                            </span>

                            <span>
                                <?=srs_front_e($t('event_time'))?>
                            </span>
                        </div>

                        <div class="event-place">
                            <span>
                                <i class="fa-sharp fa-thin fa-location-dot"></i>
                            </span>

                            <span>
                                <?=srs_front_e($t('event_place'))?>
                            </span>
                        </div>

                        <div class="event-date">
                            <span>
                                <i class="fal fa-calendar"></i>
                            </span>

                            <span>
                                <?=srs_front_e($t('event_date'))?>
                            </span>
                        </div>
                    </div>

                    <a
                        href="<?=srs_front_e($s['event_url'] ?: 'intake.php')?>"
                        class="rts-theme-btn with-arrow btn-white lh-100"
                    >
                        <?=srs_front_e($t('event_button'))?>

                        <span>
                            <i class="fa-thin fa-arrow-right"></i>
                        </span>
                    </a>
                </div>
            </div>

        </div>
    </div>

<?php endif;?>