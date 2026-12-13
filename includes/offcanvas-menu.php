<?php
if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../admin/config.php';
}

$ocResult = mysqli_query(
    $conn,
    "SELECT * FROM `offcanvas_settings` WHERE `id` = 1 LIMIT 1"
);

$oc = ($ocResult && mysqli_num_rows($ocResult) > 0)
    ? mysqli_fetch_assoc($ocResult)
    : [];

// A saved row is required: the text lives in the database only.
$ocHasRow = !empty($oc);

$ocDefaults = [
    'status' => 'Active',
    'logo_path' => '',
    'banner_image' => '',
    'apply_url' => 'admission.php',
    'phone_url' => '',
    'facebook_url' => 'javascript:void(0);',
    'instagram_url' => 'javascript:void(0);',
    'linkedin_url' => 'javascript:void(0);',
    'youtube_url' => 'javascript:void(0);'
];

$ocLanguages = ['en', 'bn', 'fr', 'es', 'ru'];
foreach ([
    'offcanvas_description',
    'apply_now',
    'phone_number_value',
    'location_value',
    'follow_us'
] as $baseKey) {
    foreach ($ocLanguages as $code) {
        $ocDefaults[$baseKey . '_' . $code] = '';
    }
}
$oc = array_merge($ocDefaults, $oc);

$ocLang = strtolower((string)(
    $current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'
));
if (!in_array($ocLang, $ocLanguages, true)) {
    $ocLang = 'en';
}

if (!function_exists('oc_front_e')) {
    function oc_front_e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('oc_front_text')) {
    /* Text from the database: the visitor's language, then English. */
    function oc_front_text($baseKey, $row, $langCode) {
        $saved = trim((string)($row[$baseKey . '_' . $langCode] ?? ''));
        if ($saved === '') {
            $saved = trim((string)($row[$baseKey . '_en'] ?? ''));
        }
        return oc_front_e($saved);
    }
}

$ocLogo = !empty($oc['logo_path'])
    ? $oc['logo_path']
    : 'assets/images/logo/logo__five.svg';

$ocBanner = !empty($oc['banner_image'])
    ? $oc['banner_image']
    : 'assets/images/offcanvase.jpg';

$ocPhone = trim((string)($oc['phone_number_value_' . $ocLang] ?? ''));
if ($ocPhone === '') {
    $ocPhone = trim((string)($oc['phone_number_value_en'] ?? ''));
}

$ocLocation = trim((string)($oc['location_value_' . $ocLang] ?? ''));
if ($ocLocation === '') {
    $ocLocation = trim((string)($oc['location_value_en'] ?? ''));
}

$ocPhoneLink = trim((string)$oc['phone_url']);
if ($ocPhoneLink === '') {
    $ocPhoneLink = 'tel:' . preg_replace('/[^0-9+]/', '', $ocPhone);
}

if (!$ocHasRow) {
    echo '<!-- Offcanvas menu: no saved row. Save it once in admin/canvas.php -->';
}

if ($ocHasRow && $oc['status'] === 'Active'):
?>
<!-- ===================== OFFCANVAS MENU START ===================== -->
<div id="side-bar" class="side-bar">
    <button class="close-icon-menu" type="button" aria-label="Close menu">
        <i class="far fa-times"></i>
    </button>

    <div class="inner-main-wrapper-desk">
        <div class="thumbnail">
            <img src="<?= oc_front_e($ocLogo) ?>" alt="nexora-university">
        </div>

        <div class="inner-content">
            <p class="disc">
                <?= oc_front_text('offcanvas_description', $oc, $ocLang) ?>
            </p>

            <div class="offcanvase__banner mt--50">
                <div class="offcanvase__banner--content">
                    <img src="<?= oc_front_e($ocBanner) ?>" alt="offcanvase">
                    <a href="<?= oc_front_e($oc['apply_url']) ?>" class="rts-theme-btn">
                        <?= oc_front_text('apply_now', $oc, $ocLang) ?>
                    </a>
                </div>
            </div>

            <div class="offcanvase__info">
                <div class="offcanvase__info--content">
                    <?php if ($ocPhone !== ''): ?>
                    <a href="<?= oc_front_e($ocPhoneLink) ?>">
                        <span><i class="fa-sharp fa-light fa-phone"></i></span>
                        <?= oc_front_e($ocPhone) ?>
                    </a>
                    <?php endif; ?>

                    <?php if ($ocLocation !== ''): ?>
                    <a href="javascript:void(0);">
                        <span><i class="fa-sharp fa-light fa-location-dot"></i></span>
                        <?= oc_front_e($ocLocation) ?>
                    </a>
                    <?php endif; ?>

                    <div class="offcanvase__info--content--social">
                        <p class="title">
                            <?= oc_front_text('follow_us', $oc, $ocLang) ?>
                        </p>
                        <div class="social__links">
                            <a href="<?= oc_front_e($oc['facebook_url']) ?>" aria-label="Facebook"><i class="fa-brands fa-facebook"></i></a>
                            <a href="<?= oc_front_e($oc['instagram_url']) ?>" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
                            <a href="<?= oc_front_e($oc['linkedin_url']) ?>" aria-label="LinkedIn"><i class="fa-brands fa-linkedin"></i></a>
                            <a href="<?= oc_front_e($oc['youtube_url']) ?>" aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Mobile Menu Start -->
    <?php include __DIR__ . '/mobile-menu.php'; ?>
</div>
<!-- ===================== OFFCANVAS MENU END ===================== -->
<?php endif; ?>