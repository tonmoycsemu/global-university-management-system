<?php

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../admin/config.php';
}

$nfResult = (isset($conn) && $conn instanceof mysqli)
    ? mysqli_query($conn, "SELECT * FROM notice_footer_settings WHERE id=1 LIMIT 1")
    : false;

$nf = ($nfResult && mysqli_num_rows($nfResult))
    ? mysqli_fetch_assoc($nfResult)
    : [];

// A saved row is required: the text lives in the database only.
$nfHasRow = !empty($nf);

$nfDefault = [
    'status'                       => 'Active',
    'facebook_url'                 => 'javascript:void(0);',
    'instagram_url'                => 'javascript:void(0);',
    'linkedin_url'                 => 'javascript:void(0);',
    'youtube_url'                  => 'javascript:void(0);',
    'campus_academic_overview_url' => 'academic-overview.php',
    'campus_athletics_url'         => 'athletics.php',
    'campus_life_url'              => 'campus-life.php',
    'campus_research_url'          => 'research.php',
    'campus_academic_areas_url'    => 'academic-area.php',
    'quick_about_url'              => 'about.php',
    'quick_tuition_url'            => 'tuition-fee.php',
    'quick_alumni_url'             => 'alumni.php',
    'quick_staff_url'              => 'staff.php',
    'quick_events_url'             => 'event.php',
    'applying_url'                 => 'admission.php',
    'scholarship_url'              => 'scholarship.php',
    'logo_path' => ''
];

$nf = array_merge($nfDefault, $nf);

if (!function_exists('nf_front_e')) {
    function nf_front_e($v) {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$nfLang = strtolower(
    (string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en')
);

if (!in_array($nfLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $nfLang = 'en';
}

if (!function_exists('nf_front_text')) {
    /* Text from the database: the visitor's language, then English. */
    function nf_front_text($key, $row, $code) {
        $saved = trim((string)($row[$key . '_' . $code] ?? ''));

        if ($saved === '') {
            $saved = trim((string)($row[$key . '_en'] ?? ''));
        }

        return nf_front_e($saved);
    }
}
// Dynamic Footer Location
$nfLocation = trim((string)($nf['location_value_' . $nfLang] ?? ''));
if ($nfLocation === '') {
    $nfLocation = trim((string)($nf['location_value_en'] ?? ''));
}

// Dynamic Footer Logo
$nfLogo = !empty($nf['logo_path'])
    ? $nf['logo_path']
    : 'assets/images/logo/logo__white.svg';
if (!$nfHasRow) {
    echo '<!-- notice_footer_settings: no saved row. Save it once in admin/notice-footer.php -->';
}

if ($nfHasRow && $nf['status'] === 'Active'):
?>

<footer class="footer v__1">
    <div class="container">
        <div class="row g-5">

            <div class="col-lg-4 col-md-6 col-sm-6">
                <div class="footer__widget">
                    <div class="footer__widget--logo" style="width: 160px; height: 54px;">
                        <a href="index.php">
                            <img
                                src="<?= nf_front_e($nfLogo) ?>"
                                alt="Nexora University Logo" 
                            >
                        </a>
                    </div>

                    <p class="footer__widget--description">
                        <?= nf_front_text('footer_description', $nf, $nfLang) ?>
                    </p>

                    <?php if ($nfLocation !== ''): ?>
                    <div class="footer__widget--contact">
                        <p class="footer__contact-location">
                            <i class="fa-solid fa-location-dot"></i>
                            <?= nf_front_e($nfLocation) ?>
                        </p>
                    </div>
                    <?php endif; ?>
                    
                    <div class="footer__widget--social">
                        <ul class="social">
                            <li class="social__link">
                                <a href="<?= nf_front_e($nf['facebook_url']) ?>" aria-label="Facebook">
                                    <i class="fa-brands fa-facebook"></i>
                                </a>
                            </li>

                            <li class="social__link">
                                <a href="<?= nf_front_e($nf['instagram_url']) ?>" aria-label="Instagram">
                                    <i class="fa-brands fa-instagram"></i>
                                </a>
                            </li>

                            <li class="social__link">
                                <a href="<?= nf_front_e($nf['linkedin_url']) ?>" aria-label="LinkedIn">
                                    <i class="fa-brands fa-linkedin"></i>
                                </a>
                            </li>

                            <li class="social__link">
                                <a href="<?= nf_front_e($nf['youtube_url']) ?>" aria-label="YouTube">
                                    <i class="fa-brands fa-youtube"></i>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 col-md-6 col-sm-6">
                <div class="footer__widget">
                    <h6 class="footer__widget--title">
                        <?= nf_front_text('our_campus', $nf, $nfLang) ?>
                    </h6>

                    <div class="footer__widget--menu">
                        <ul>
                            <li>
                                <a href="<?= nf_front_e($nf['campus_academic_overview_url']) ?>">
                                    <?= nf_front_text('academic_overview', $nf, $nfLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= nf_front_e($nf['campus_athletics_url']) ?>">
                                    <?= nf_front_text('athletics', $nf, $nfLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= nf_front_e($nf['campus_life_url']) ?>">
                                    <?= nf_front_text('campus_life', $nf, $nfLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= nf_front_e($nf['campus_research_url']) ?>">
                                    <?= nf_front_text('research', $nf, $nfLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= nf_front_e($nf['campus_academic_areas_url']) ?>">
                                    <?= nf_front_text('academic_areas', $nf, $nfLang) ?>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-lg-2 col-md-6 col-sm-6">
                <div class="footer__widget">
                    <h6 class="footer__widget--title">
                        <?= nf_front_text('quick_links', $nf, $nfLang) ?>
                    </h6>

                    <div class="footer__widget--menu">
                        <ul>
                            <li>
                                <a href="<?= nf_front_e($nf['quick_about_url']) ?>">
                                    <?= nf_front_text('about_university', $nf, $nfLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= nf_front_e($nf['quick_tuition_url']) ?>">
                                    <?= nf_front_text('tuition_fee', $nf, $nfLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= nf_front_e($nf['quick_alumni_url']) ?>">
                                    <?= nf_front_text('alumni', $nf, $nfLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= nf_front_e($nf['quick_staff_url']) ?>">
                                    <?= nf_front_text('staff', $nf, $nfLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= nf_front_e($nf['quick_events_url']) ?>">
                                    <?= nf_front_text('all_events', $nf, $nfLang) ?>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 col-md-6 col-sm-6">
                <div class="footer__widget">
                    <h6 class="footer__widget--title">
                        <?= nf_front_text('quick_button', $nf, $nfLang) ?>
                    </h6>

                    <div class="footer__widget--button">
                        <a href="<?= nf_front_e($nf['applying_url']) ?>" class="cta__button active">
                            <?= nf_front_text('applying', $nf, $nfLang) ?>
                        </a>

                        <a href="<?= nf_front_e($nf['scholarship_url']) ?>" class="cta__button">
                            <?= nf_front_text('scholarship', $nf, $nfLang) ?>
                        </a>
                    </div>
                </div>
            </div>

        </div>
    </div>
</footer>

<div class="copyright">
    <div class="container">
        <div class="row">
            <div class="col-sm-12">
                <div class="copyright__wrapper">
                    <p data-html="copyright_text">
                        <?= nf_front_text('copyright', $nf, $nfLang) ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>
<?php include __DIR__ . '/chat-widget.php'; /* website AI assistant */ ?>
