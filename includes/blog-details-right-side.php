<?php

if (!isset($conn) || !($conn instanceof mysqli)) {

    if (is_file(__DIR__ . '/../admin/config.php')) {
        require_once __DIR__ . '/../admin/config.php';
    }

}


if (!isset($conn) || !($conn instanceof mysqli)) {

    echo '<!-- Blog right sidebar: database connection unavailable -->';
    return;

}


$conn->set_charset('utf8mb4');


if (!function_exists('bdrs_front_e')) {

    function bdrs_front_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }

}


$bdrsLang = strtolower(
    (string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en')
);


if (!in_array($bdrsLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $bdrsLang = 'en';
}


$bdrsResult = $conn->query("
    SELECT *
    FROM blog_details_right_side_settings
    WHERE id=1
    AND status='Active'
    LIMIT 1
");


$bdrs = $bdrsResult ? ($bdrsResult->fetch_assoc() ?: []) : [];


$bdrsText = function ($key) use ($bdrs, $bdrsLang) {

    $value = trim((string)($bdrs[$key . '_' . $bdrsLang] ?? ''));

    return $value !== ''
        ? $value
        : trim((string)($bdrs[$key . '_en'] ?? ''));

};


if (!empty($bdrs)):

    $links = [
        ['admission', 'admission.php'],
        ['tuition_fee', 'tuition-fee.php'],
        ['scholarship', 'scholarship.php'],
        ['research', 'research.php'],
        ['all_events', 'event.php']
    ];


    $socials = [
        'facebook'  => 'facebook',
        'instagram' => 'instagram',
        'linkedin'  => 'linkedin',
        'pinterest' => 'pinterest',
        'youtube'   => 'youtube'
    ];


    /*
     * Event-card background image uploaded from admin/blog-details-right-side.php.
     * The stored path is relative to the website root, e.g. uploads/blog-details-right-side/file.jpg.
     */
    $bdrsBgImage = ltrim(str_replace('\\', '/', trim((string)($bdrs['image_path'] ?? ''))), '/');
    $bdrsBgUrl = '';

    if ($bdrsBgImage !== '') {
        $bdrsSiteRoot = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');

        if (is_file($bdrsSiteRoot . '/' . $bdrsBgImage)) {
            $bdrsBgPath = implode('/', array_map('rawurlencode', explode('/', $bdrsBgImage)));

            // Build a root-relative URL (e.g. /nexora/uploads/...) so the image loads from any page/folder.
            $bdrsDocRoot  = rtrim(str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
            $bdrsRealRoot = rtrim(str_replace('\\', '/', (string)realpath($bdrsSiteRoot)), '/');
            $bdrsWebBase  = null;

            if ($bdrsDocRoot !== '' && stripos($bdrsRealRoot, $bdrsDocRoot) === 0) {
                $bdrsWebBase = (string)substr($bdrsRealRoot, strlen($bdrsDocRoot));
                if ($bdrsWebBase !== '' && $bdrsWebBase[0] !== '/') $bdrsWebBase = null;
            }

            $bdrsBgUrl = ($bdrsWebBase !== null)
                ? $bdrsWebBase . '/' . $bdrsBgPath
                : $bdrsBgPath;
        } else {
            echo '<!-- Blog right sidebar: image file not found: ' . bdrs_front_e($bdrsBgImage) . ' -->';
        }
    }

    // 0.75 = same as the department and scholarship sidebars.
    $bdrsOverlayOpacity = 0.75;

    // Inline !important so the theme's default event background cannot override the uploaded image.
    $bdrsBgStyle = '';
    if ($bdrsBgUrl !== '') {
        $bdrsOverlay = 'rgba(0,0,0,' . $bdrsOverlayOpacity . ')';
        $bdrsBgStyle = "background-image: linear-gradient({$bdrsOverlay}, {$bdrsOverlay}), url('" .
            bdrs_front_e($bdrsBgUrl) . "') !important;" .
            " background-size: cover !important; background-position: center !important; background-repeat: no-repeat !important;";
    }

?>

<?php if ($bdrsBgStyle !== '' && !defined('BLOG_SIDEBAR_CUSTOM_BG_CSS')): define('BLOG_SIDEBAR_CUSTOM_BG_CSS', true); ?>
<style>
    .program-event.has-custom-bg::before,
    .program-event.has-custom-bg::after,
    .program-event.has-custom-bg .program-event-content {
        background: transparent !important;
    }
</style>
<?php endif; ?>

<?php if (!defined('BLOG_SIDEBAR_CENTER_CSS')): define('BLOG_SIDEBAR_CENTER_CSS', true); ?>
<style>
    /* Blog details sidebar: centre the red info box and the event card text. */
    .program-info.bdrs-center,
    .program-info.bdrs-center h5,
    .program-info.bdrs-center p,
    .program-info.bdrs-center .contact-info,
    .program-info.bdrs-center .contact-info a,
    .program-event.bdrs-center .program-event-content,
    .program-event.bdrs-center .program-event-content > p {
        text-align: center !important;
    }

    /* Social Info: heading + icons centred, whatever layout the theme gives these boxes. */
    .program-info.bdrs-center .social-info {
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        justify-content: center !important;
        text-align: center !important;
        width: 100% !important;
        float: none !important;
    }

    .program-info.bdrs-center .social-info h5 {
        width: 100% !important;
        text-align: center !important;
    }

    .program-info.bdrs-center .social-info-link {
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
    .program-info.bdrs-center .social-info-link a {
        float: none !important;
        margin-left: 0 !important;
        margin-right: 0 !important;
    }
</style>
<?php endif; ?>


<div class="col-lg-4 col-md-10 sticky-coloum-item">
    <div class="program-sidebar">

        <!-- Program Information -->
        <div class="program-curriculum">
            <h6 class="heading-title">
                <?= bdrs_front_e($bdrsText('program_information')) ?>
            </h6>
            <div class="program-menu">
                <ul class="list-unstyled">
                    <?php foreach ($links as [$key, $url]): ?>
                        <li>
                            <a href="<?= bdrs_front_e($url) ?>">

                                <span>
                                    <i class="fa-light fa-arrow-right"></i>
                                </span>

                                <span>
                                    <?= bdrs_front_e($bdrsText($key)) ?>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>


        <!-- Program Information and Contact -->
        <div class="program-info bdrs-center">
            <h5>
                <?= bdrs_front_e($bdrsText('blog_news')) ?>
            </h5>

            <p>
                <?= bdrs_front_e($bdrsText('nexora_university')) ?>
            </p>

            <!-- Contact Information -->
            <div class="contact-info">
                <h5>
                    <?= bdrs_front_e($bdrsText('contact')) ?>
                </h5>

                <?php if (!empty($bdrs['contact_email'])): ?>
                    <a href="<?= bdrs_front_e($bdrs['email_url'] ?: 'mailto:' . $bdrs['contact_email']) ?>">
                        <?= bdrs_front_e($bdrs['contact_email']) ?>
                    </a>
                <?php endif; ?>

                <?php if (!empty($bdrs['contact_phone'])): ?>
                    <a href="<?= bdrs_front_e($bdrs['phone_url'] ?: 'tel:' . $bdrs['contact_phone']) ?>">
                        <?= bdrs_front_e($bdrs['contact_phone']) ?>
                    </a>
                <?php endif; ?>
            </div>

            <!-- Social Information -->
            <div class="social-info">
                <h5>
                    <?= bdrs_front_e($bdrsText('social_info')) ?>
                </h5>

                <div class="social-info-link">
                    <?php foreach ($socials as $key => $icon): ?>
                        <?php if (!empty($bdrs[$key . '_url'])): ?>

                            <a
                                href="<?= bdrs_front_e($bdrs[$key . '_url']) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <i class="fa-brands fa-<?= bdrs_front_e($icon) ?>"></i>
                            </a>

                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        
        <!-- Program Event / Blog Section -->
        <div class="program-event bdrs-center<?= $bdrsBgStyle !== '' ? ' has-custom-bg' : '' ?>"
            <?php if ($bdrsBgStyle !== ''): ?>
                style="<?= $bdrsBgStyle ?>"
            <?php endif; ?>
        >
            <div class="program-event-content">

                <p>
                    <?= bdrs_front_e($bdrsText('latest_blog_news')) ?>
                </p>

                <h4 class="event-title">
                    <?= bdrs_front_e($bdrsText('research_insights')) ?>
                </h4>

                <!-- Event Metadata -->
                <div class="single-event-content-meta">

                    <div class="event-time">
                        <span>
                            <i class="fa-solid fa-clock"></i>
                        </span>
                        <span>
                            <?= bdrs_front_e($bdrsText('updated_weekly')) ?>
                        </span>
                    </div>

                    <div class="event-place">
                        <span>
                            <i class="fa-solid fa-graduation-cap"></i>
                        </span>
                        <span>
                            <?= bdrs_front_e($bdrsText('campus_name')) ?>
                        </span>
                    </div>

                    <div class="event-date">
                        <span>
                            <i class="fa-solid fa-newspaper"></i>
                        </span>
                        <span>
                            <?= bdrs_front_e($bdrsText('latest_articles')) ?>
                        </span>
                    </div>

                </div>

                <!-- Read Blog Button -->
                <a
                    href="<?= bdrs_front_e($bdrs['button_url'] ?: 'blog.php') ?>"
                    class="rts-theme-btn with-arrow btn-white lh-100"
                >
                    <span class="btn-text">
                        <?= bdrs_front_e($bdrsText('read_blog')) ?>
                    </span>

                    <span class="btn-icon">
                        <i class="fa-thin fa-arrow-right"></i>
                    </span>
                </a>

            </div>
        </div>

    </div>
</div>
<?php endif; ?>