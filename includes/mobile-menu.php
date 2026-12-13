
<?php
/* Include after database config and language loading:
   <?php include __DIR__ . '/includes/mobile-menu.php'; */
   
if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../admin/config.php';
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    echo '<!-- Mobile menu: database connection unavailable -->';
    return;
}

$conn->set_charset('utf8mb4');

if (!function_exists('mm_front_e')) {
    function mm_front_e($v) {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$mmLang = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));

if (!in_array($mmLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $mmLang = 'en';
}

$mmS = [];

$q = $conn->query("SELECT * FROM mobile_menu_settings WHERE id=1 LIMIT 1");

if ($q && $q->num_rows) {
    $mmS = $q->fetch_assoc();
}

$mmRows = [];

$q = $conn->query("SELECT * FROM mobile_menu_items WHERE status='Active' ORDER BY sort_order,id");

if ($q) {
    while ($x = $q->fetch_assoc()) {
        $mmRows[] = $x;
    }
}

if (!function_exists('mm_render_tree')) {
    function mm_render_tree($rows, $parent, $lc) {

        foreach ($rows as $it) {

            $p = $it['parent_id'] === null ? 0 : (int)$it['parent_id'];

            if ($p !== (int)$parent) {
                continue;
            }

            $id = (int)$it['id'];

            $label = trim((string)($it['label_' . $lc] ?? ''));

            if ($label === '') {
                $label = trim((string)$it['label_en']);
            }

            $has = false;

            foreach ($rows as $ch) {
                if ((int)($ch['parent_id'] ?? 0) === $id) {
                    $has = true;
                    break;
                }
            }

            $url = trim((string)$it['url']);

            $expand = $has || $url === '' || $url === '#' || $url === 'javascript:void(0);';

            // top-level item (Home, Blog, Contact, Login...) ba expandable item => "main"
            // sub-menu er vitorer leaf item => "mobile-menu-link"
            $linkClass = ($expand || (int)$parent === 0) ? 'main' : 'mobile-menu-link';

            echo '<li' . ($expand ? ' class="has-droupdown"' : '') . '><a '
                . 'href="' . ($expand ? 'javascript:void(0);' : mm_front_e($url)) . '" '
                . 'class="' . $linkClass . '">'
                . mm_front_e($label)
                . '</a>';

            if ($has) {
                echo '<ul class="submenu mm-collapse">';

                mm_render_tree($rows, $id, $lc);

                echo '</ul>';
            }

            echo '</li>';
        }
    }
}

$mmGet = function ($key) use ($mmS, $mmLang) {

    $v = trim((string)($mmS[$key . '_' . $mmLang] ?? ''));

    return $v !== '' ? $v : trim((string)($mmS[$key . '_en'] ?? ''));
};

if (($mmS['status'] ?? 'Active') === 'Active'):

    $phone = $mmGet('phone_text');

    $phoneHref = 'tel:' . preg_replace('/[^\d+]/', '', $phone);

?>

<div class="mobile-menu-main">

    <nav class="nav-main mainmenu-nav mt--30">
        <ul class="mainmenu metismenu" id="mobile-menu-active">
            <?php mm_render_tree($mmRows, 0, $mmLang); ?>
        </ul>
    </nav>

    <div class="offcanvase__info--content mt--30">

        <?php if ($phone !== ''): ?>
            <a href="<?= mm_front_e($phoneHref) ?>">
                <span>
                    <i class="fa-sharp fa-light fa-phone"></i>
                </span>
                <?= mm_front_e($mmGet('phone_text')) ?>
            </a>
        <?php endif; ?>

        <?php if ($mmGet('location') !== ''): ?>
            <a href="javascript:void(0);">
                <span>
                    <i class="fa-sharp fa-light fa-location-dot"></i>
                </span>
                <?= mm_front_e($mmGet('location')) ?>
            </a>
        <?php endif; ?>

        <div class="offcanvase__info--content--social">

            <p class="title">
                <?= mm_front_e($mmGet('follow_us')) ?>
            </p>

            <div class="social__links">

                <?php foreach (['facebook', 'instagram', 'linkedin', 'youtube'] as $s): if (!empty($mmS[$s . '_url'])): ?>

                    <a href="<?= mm_front_e($mmS[$s . '_url']) ?>" target="_blank" rel="noopener noreferrer">
                        <i class="fa-brands fa-<?= $s ?>"></i>
                    </a>

                <?php endif; endforeach; ?>

            </div>

        </div>

    </div>

</div>

<?php endif; ?>
