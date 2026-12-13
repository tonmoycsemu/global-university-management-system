<?php
if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../admin/config.php';
}

$ofResult = (isset($conn) && $conn instanceof mysqli)
    ? mysqli_query($conn, "SELECT * FROM others_footer_settings WHERE id=1 LIMIT 1")
    : false;

$of = ($ofResult && mysqli_num_rows($ofResult))
    ? mysqli_fetch_assoc($ofResult)
    : [];

// A saved row is required: the text lives in the database only.
$ofHasRow = !empty($of);

$ofDefault = [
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

$of = array_merge($ofDefault, $of);

if (!function_exists('of_front_e')) {
    function of_front_e($v) {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$ofLang = strtolower(
    (string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en')
);

if (!in_array($ofLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $ofLang = 'en';
}

if (!function_exists('of_front_text')) {
    /* Text from the database: the visitor's language, then English. */
    function of_front_text($key, $row, $code) {
        $saved = trim((string)($row[$key . '_' . $code] ?? ''));

        if ($saved === '') {
            $saved = trim((string)($row[$key . '_en'] ?? ''));
        }

        return of_front_e($saved);
    }
}
// Dynamic Footer Location
$ofLocation = trim((string)($of['location_value_' . $ofLang] ?? ''));
if ($ofLocation === '') {
    $ofLocation = trim((string)($of['location_value_en'] ?? ''));
}

// Dynamic Footer Logo
$ofLogo = !empty($of['logo_path'])
    ? $of['logo_path']
    : 'assets/images/logo/logo__white.svg';
if (!$ofHasRow) {
    echo '<!-- others_footer_settings: no saved row. Save it once in admin/others-footer.php -->';
}

if ($ofHasRow && $of['status'] === 'Active'):
?>

<footer class="footer v__1">
    <div class="container">
        <div class="row g-5">

            <div class="col-lg-4 col-md-6 col-sm-6">
                <div class="footer__widget">
                    <div class="footer__widget--logo" style="width: 160px; height: 54px;">
                        <a href="index.php">
                            <img
                                src="<?= of_front_e($ofLogo) ?>"
                                alt="Nexora University Logo" 
                            >
                        </a>
                    </div>

                    <p class="footer__widget--description">
                        <?= of_front_text('footer_description', $of, $ofLang) ?>
                    </p>

                    <?php if ($ofLocation !== ''): ?>
                    <div class="footer__widget--contact">
                        <p class="footer__contact-location">
                            <i class="fa-solid fa-location-dot"></i>
                            <?= of_front_e($ofLocation) ?>
                        </p>
                    </div>
                    <?php endif; ?>
                    
                    <div class="footer__widget--social">
                        <ul class="social">
                            <li class="social__link">
                                <a href="<?= of_front_e($of['facebook_url']) ?>" aria-label="Facebook">
                                    <i class="fa-brands fa-facebook"></i>
                                </a>
                            </li>

                            <li class="social__link">
                                <a href="<?= of_front_e($of['instagram_url']) ?>" aria-label="Instagram">
                                    <i class="fa-brands fa-instagram"></i>
                                </a>
                            </li>

                            <li class="social__link">
                                <a href="<?= of_front_e($of['linkedin_url']) ?>" aria-label="LinkedIn">
                                    <i class="fa-brands fa-linkedin"></i>
                                </a>
                            </li>

                            <li class="social__link">
                                <a href="<?= of_front_e($of['youtube_url']) ?>" aria-label="YouTube">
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
                        <?= of_front_text('our_campus', $of, $ofLang) ?>
                    </h6>

                    <div class="footer__widget--menu">
                        <ul>
                            <li>
                                <a href="<?= of_front_e($of['campus_academic_overview_url']) ?>">
                                    <?= of_front_text('academic_overview', $of, $ofLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= of_front_e($of['campus_athletics_url']) ?>">
                                    <?= of_front_text('athletics', $of, $ofLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= of_front_e($of['campus_life_url']) ?>">
                                    <?= of_front_text('campus_life', $of, $ofLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= of_front_e($of['campus_research_url']) ?>">
                                    <?= of_front_text('research', $of, $ofLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= of_front_e($of['campus_academic_areas_url']) ?>">
                                    <?= of_front_text('academic_areas', $of, $ofLang) ?>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-lg-2 col-md-6 col-sm-6">
                <div class="footer__widget">
                    <h6 class="footer__widget--title">
                        <?= of_front_text('quick_links', $of, $ofLang) ?>
                    </h6>

                    <div class="footer__widget--menu">
                        <ul>
                            <li>
                                <a href="<?= of_front_e($of['quick_about_url']) ?>">
                                    <?= of_front_text('about_university', $of, $ofLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= of_front_e($of['quick_tuition_url']) ?>">
                                    <?= of_front_text('tuition_fee', $of, $ofLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= of_front_e($of['quick_alumni_url']) ?>">
                                    <?= of_front_text('alumni', $of, $ofLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= of_front_e($of['quick_staff_url']) ?>">
                                    <?= of_front_text('staff', $of, $ofLang) ?>
                                </a>
                            </li>

                            <li>
                                <a href="<?= of_front_e($of['quick_events_url']) ?>">
                                    <?= of_front_text('all_events', $of, $ofLang) ?>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 col-md-6 col-sm-6">
                <div class="footer__widget">
                    <h6 class="footer__widget--title">
                        <?= of_front_text('quick_button', $of, $ofLang) ?>
                    </h6>

                    <div class="footer__widget--button">
                        <a href="<?= of_front_e($of['applying_url']) ?>" class="cta__button active">
                            <?= of_front_text('applying', $of, $ofLang) ?>
                        </a>

                        <a href="<?= of_front_e($of['scholarship_url']) ?>" class="cta__button">
                            <?= of_front_text('scholarship', $of, $ofLang) ?>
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
                        <?= of_front_text('copyright', $of, $ofLang) ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>
<?php include __DIR__ . '/chat-widget.php'; /* website AI assistant */ ?>
