<?php

$allowed_department_slugs = ['cse', 'swe', 'ds', 'eee', 'ba', 'economics', 'english', 'law'];
if (!isset($department_slug) || !in_array($department_slug, $allowed_department_slugs, true)) {
    echo '<!-- Invalid department slug for right sidebar -->';
    return;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../admin/config.php';
}

$sidebar_lang = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));
if (!in_array($sidebar_lang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $sidebar_lang = 'en';
}

$sidebar_stmt = mysqli_prepare($conn, "SELECT * FROM department_right_sidebar WHERE department_id = ? LIMIT 1");
mysqli_stmt_bind_param($sidebar_stmt, "s", $department_slug);
mysqli_stmt_execute($sidebar_stmt);
$department_sidebar = mysqli_fetch_assoc(mysqli_stmt_get_result($sidebar_stmt)) ?: [];
mysqli_stmt_close($sidebar_stmt);

$sidebar_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

/* Multilingual value with English fallback. */
$sidebar_translation = static function ($base) use ($department_sidebar, $sidebar_lang) {
    $value = trim((string)($department_sidebar[$base . '_' . $sidebar_lang] ?? ''));
    if ($value === '') $value = trim((string)($department_sidebar[$base . '_en'] ?? ''));
    return $value;
};

$sidebar_name = $sidebar_translation('department_name');
if ($sidebar_name === '') {
    $sidebar_name = $lang['computer_science_engineering'] ?? 'Department';
}

$sidebar_menu = [
    ['label' => $lang['admission'] ?? 'Admission', 'url' => $department_sidebar['admission_url'] ?? 'admission.php'],
    ['label' => $lang['tuition_fee'] ?? 'Tuition Fee', 'url' => $department_sidebar['tuition_fee_url'] ?? 'tuition-fee.php'],
    ['label' => $lang['scholarship'] ?? 'Scholarship', 'url' => $department_sidebar['scholarship_url'] ?? 'scholarship.php'],
    ['label' => $lang['research'] ?? 'Research', 'url' => $department_sidebar['research_url'] ?? 'research.php'],
    ['label' => $lang['all_events'] ?? 'All Events', 'url' => $department_sidebar['events_url'] ?? 'event.php'],
];

$sidebar_social = [
    ['url' => $department_sidebar['facebook_url'] ?? '', 'icon' => 'fa-facebook'],
    ['url' => $department_sidebar['instagram_url'] ?? '', 'icon' => 'fa-instagram'],
    ['url' => $department_sidebar['linkedin_url'] ?? '', 'icon' => 'fa-linkedin'],
    ['url' => $department_sidebar['pinterest_url'] ?? '', 'icon' => 'fa-pinterest'],
    ['url' => $department_sidebar['youtube_url'] ?? '', 'icon' => 'fa-youtube'],
];

$sidebar_event_title = $sidebar_translation('event_title');
if ($sidebar_event_title === '') $sidebar_event_title = $sidebar_name;
$sidebar_event_place = $sidebar_translation('event_place');

// Event top text ("Upcoming New Event / Coming Soon") from admin, one line per Enter.
$sidebar_event_label = $sidebar_translation('event_label');

$sidebar_event_button_url = trim((string)($department_sidebar['event_button_url'] ?? ''));
if ($sidebar_event_button_url === '') $sidebar_event_button_url = 'upcoming-events.php';

/*
 * Event-card background image uploaded from admin/dept-pages-right-side.php.
 * The stored path is relative to the website root, e.g. uploads/department-right-side/file.jpg.
 */
$sidebar_event_image = ltrim(str_replace('\\', '/', trim((string)($department_sidebar['event_image'] ?? ''))), '/');
$sidebar_event_image_url = '';

if ($sidebar_event_image !== '') {
    $sidebar_site_root = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');

    if (is_file($sidebar_site_root . '/' . $sidebar_event_image)) {
        $sidebar_image_path = implode('/', array_map('rawurlencode', explode('/', $sidebar_event_image)));

        // Build a root-relative URL (e.g. /nexora/uploads/...) so the image loads from any page/folder.
        $sidebar_doc_root  = rtrim(str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
        $sidebar_real_root = rtrim(str_replace('\\', '/', (string)realpath($sidebar_site_root)), '/');
        $sidebar_web_base  = null;

        if ($sidebar_doc_root !== '' && stripos($sidebar_real_root, $sidebar_doc_root) === 0) {
            $sidebar_web_base = (string)substr($sidebar_real_root, strlen($sidebar_doc_root));
            if ($sidebar_web_base !== '' && $sidebar_web_base[0] !== '/') $sidebar_web_base = null;
        }

        $sidebar_event_image_url = ($sidebar_web_base !== null)
            ? $sidebar_web_base . '/' . $sidebar_image_path
            : $sidebar_image_path;
    } else {
        echo '<!-- Department sidebar: event image file not found: ' . $sidebar_escape($sidebar_event_image) . ' -->';
    }
}

// 0.75 matches the dark look of the Scholarship page sidebar card.
$sidebar_overlay_opacity = 0.75;

// Inline !important so the theme's default event background cannot override the uploaded image.
$sidebar_event_style = '';
if ($sidebar_event_image_url !== '') {
    $sidebar_overlay = 'rgba(0,0,0,' . $sidebar_overlay_opacity . ')';
    $sidebar_event_style = "background-image: linear-gradient({$sidebar_overlay}, {$sidebar_overlay}), url('" .
        $sidebar_escape($sidebar_event_image_url) . "') !important;" .
        " background-size: cover !important; background-position: center !important; background-repeat: no-repeat !important;";
}
?>

<?php if ($sidebar_event_style !== '' && !defined('DEPT_SIDEBAR_CUSTOM_BG_CSS')): define('DEPT_SIDEBAR_CUSTOM_BG_CSS', true); ?>
<style>
    /* Uploaded background active: clear the theme's default image/dark overlay layers on top of it. */
    .program-event.has-custom-bg::before,
    .program-event.has-custom-bg::after,
    .program-event.has-custom-bg .program-event-content {
        background: transparent !important;
    }
</style>
<?php endif; ?>

<div class="col-lg-4 sticky-coloum-item">
    <div class="program-sidebar">

        <div class="program-curriculum">
            <h6 class="heading-title"><?= $sidebar_escape($lang['program_information'] ?? 'Program Information'); ?></h6>
            <div class="program-menu">
                <ul class="list-unstyled">
                    <?php foreach ($sidebar_menu as $menu): ?>
                        <li>
                            <a href="<?= $sidebar_escape($menu['url']); ?>">
                                <span><i class="fa-light fa-arrow-right"></i></span>
                                <span><?= $sidebar_escape($menu['label']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="program-info">
            <h5><?= $sidebar_escape($lang['department_contact_info'] ?? 'Department Contact Information'); ?></h5>
            <p><?= $sidebar_escape($sidebar_name); ?></p>

            <div class="contact-info">
                <h5><?= $sidebar_escape($lang['contact'] ?? 'Contact'); ?></h5>
                <?php if (!empty($department_sidebar['contact_email'])): ?>
                    <a href="mailto:<?= $sidebar_escape($department_sidebar['contact_email']); ?>"><?= $sidebar_escape($department_sidebar['contact_email']); ?></a>
                <?php endif; ?>
                <?php if (!empty($department_sidebar['contact_phone'])): ?>
                    <a href="tel:<?= $sidebar_escape(preg_replace('/[^0-9+]/', '', $department_sidebar['contact_phone'])); ?>"><?= $sidebar_escape($department_sidebar['contact_phone']); ?></a>
                <?php endif; ?>
            </div>

            <div class="social-info">
                <h5><?= $sidebar_escape($lang['social_info'] ?? 'Social Information'); ?></h5>
                <div class="social-info-link">
                    <?php foreach ($sidebar_social as $social): ?>
                        <?php if (!empty($social['url'])): ?>
                            <a href="<?= $sidebar_escape($social['url']); ?>" target="_blank" rel="noopener noreferrer">
                                <i class="fa-brands <?= $sidebar_escape($social['icon']); ?>"></i>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php if (!isset($department_sidebar['event_enabled']) || (int)$department_sidebar['event_enabled'] === 1): ?>
            <div class="program-event<?= $sidebar_event_style !== '' ? ' has-custom-bg' : ''; ?>"<?= $sidebar_event_style !== '' ? ' style="' . $sidebar_event_style . '"' : ''; ?>>
                <div class="program-event-content">
                    <?php if ($sidebar_event_label !== ''): ?>
                        <?php /* No data-html here, so the site's language JS cannot overwrite the admin text. */ ?>
                        <p style="text-align:center;">
                            <?= nl2br($sidebar_escape($sidebar_event_label), false); ?>
                        </p>
                    <?php else: ?>
                        <p data-html="upcoming_new_event" style="text-align:center;">
                            <?= $sidebar_escape($lang['upcoming_new_event'] ?? 'Upcoming New Event'); ?><br>
                            <?= $sidebar_escape($lang['coming_soon'] ?? 'Coming Soon'); ?>
                        </p>
                    <?php endif; ?>

                    <h4 class="event-title"><?= $sidebar_escape($sidebar_event_title); ?></h4>

                    <div class="single-event-content-meta">
                        <?php if (!empty($department_sidebar['event_time'])): ?>
                            <div class="event-time">
                                <span><i class="fa-sharp fa-thin fa-clock"></i></span>
                                <span><?= $sidebar_escape($department_sidebar['event_time']); ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if ($sidebar_event_place !== ''): ?>
                            <div class="event-place">
                                <span><i class="fa-sharp fa-thin fa-location-dot"></i></span>
                                <span><?= $sidebar_escape($sidebar_event_place); ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($department_sidebar['event_date'])): ?>
                            <div class="event-date">
                                <span><i class="fal fa-calendar"></i></span>
                                <span><?= $sidebar_escape($department_sidebar['event_date']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <a class="rts-theme-btn btn-arrow btn-white" href="<?= $sidebar_escape($sidebar_event_button_url); ?>">
                        <span><?= $sidebar_escape($lang['view_program'] ?? 'View Program'); ?></span>
                        <span><i class="fa-thin fa-arrow-right"></i></span>
                    </a>
                </div>
            </div>
        <?php endif; ?>

    </div>
</div>