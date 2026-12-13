<?php

if (!isset($conn) || !($conn instanceof mysqli)) {
    return;
}

$hf_lang = strtolower(substr((string)($current_lang ?? ($_SESSION['lang'] ?? 'en')), 0, 2));

if (!in_array($hf_lang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $hf_lang = 'en';
}

if (!function_exists('home_footer_e')) {
    function home_footer_e($v) {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('home_footer_val')) {
    function home_footer_val($row, $field, $language, $fallback = '') {
        $key = $field . '_' . $language;

        if (isset($row[$key]) && trim((string)$row[$key]) !== '') {
            return $row[$key];
        }

        $en = $field . '_en';

        return (isset($row[$en]) && trim((string)$row[$en]) !== '') ? $row[$en] : $fallback;
    }
}

/* "January 20, 2024" in the visitor's language. */
if (!function_exists('home_footer_date')) {
    function home_footer_date($value, $language) {
        $ts = strtotime((string)$value);
        if (!$ts) return '';

        $months = [
            'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            'bn' => ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'],
            'fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
            'es' => ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
            'ru' => ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'],
        ];

        $day   = date('j', $ts);
        $month = ($months[$language] ?? $months['en'])[(int)date('n', $ts) - 1];
        $year  = date('Y', $ts);

        switch ($language) {
            case 'bn':
                return strtr($day . ' ' . $month . ' ' . $year, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
            case 'es':
                return $day . ' de ' . $month . ' de ' . $year;
            case 'fr':
            case 'ru':
                return $day . ' ' . $month . ' ' . $year;
            default:
                return $month . ' ' . $day . ', ' . $year;
        }
    }
}

/* ==========================================
   FETCH FOOTER SETTINGS
========================================== */

$hf_settings = null;

try {
    $hf_q = mysqli_query(
        $conn,
        "SELECT * FROM home_footer_settings WHERE id=1 AND status='Active' LIMIT 1"
    );

    if ($hf_q) {
        $hf_settings = mysqli_fetch_assoc($hf_q);
    }
} catch (Throwable $e) {
    $hf_settings = null;
}

if ($hf_settings):

    $hf_campus = [];
    $hf_quick = [];
    $hf_posts = [];

    /* Fetch Footer Links */

    try {
        $hf_lq = mysqli_query(
            $conn,
            "SELECT * FROM home_footer_links
             WHERE status='Active'
             ORDER BY link_group, sort_order, id"
        );

        while ($hf_lq && ($r = mysqli_fetch_assoc($hf_lq))) {
            if ($r['link_group'] === 'campus') {
                $hf_campus[] = $r;
            } else {
                $hf_quick[] = $r;
            }
        }
    } catch (Throwable $e) {
        $hf_campus = [];
        $hf_quick = [];
    }

    /* Recent Posts: the 2 newest active Blog page posts, same order as blog.php.
       A title that repeats is shown only once. */

    try {
        $hf_pq = mysqli_query(
            $conn,
            "SELECT id, title_en, title_bn, title_fr, title_es, title_ru, image, published_at
             FROM blog_page_posts
             WHERE status='Active'
             ORDER BY published_at DESC, id ASC
             LIMIT 50"
        );

        $hf_seen = [];

        while ($hf_pq && ($r = mysqli_fetch_assoc($hf_pq))) {
            $hf_key = trim((string)$r['title_en']);
            $hf_key = function_exists('mb_strtolower') ? mb_strtolower($hf_key, 'UTF-8') : strtolower($hf_key);

            if ($hf_key === '' || isset($hf_seen[$hf_key])) {
                continue;
            }

            $hf_seen[$hf_key] = true;
            $r['post_url'] = 'blog-details.php?id=' . (int)$r['id'];

            if (trim((string)$r['image']) === '') {
                $r['image'] = 'assets/images/blog/01.jpg';
            }

            $hf_posts[] = $r;

            if (count($hf_posts) >= 2) {
                break;
            }
        }
    } catch (Throwable $e) {
        $hf_posts = [];
    }

    /* Footer Logo */

    $hf_logo_src = trim((string)($hf_settings['logo_path'] ?? ''));

    if ($hf_logo_src === '') {
        $hf_logo_src = 'assets/images/logo/logo__white.svg';
    }

?>

<!-- ==========================================
     DYNAMIC HOMEPAGE FOOTER
========================================== -->

<style>
    /* Recent post pictures come from the Blog page, so cut them all to one small square. */
    .rts-footer .rts-post-widget .single-post .blog-thumb {
        display: block;
        flex-shrink: 0;
        overflow: hidden;
    }

    .rts-footer .rts-post-widget .single-post .blog-thumb img {
        display: block;
        width: 85px;
        height: 85px;
        max-width: none;
        object-fit: cover;
    }
</style>

<footer class="rts-footer v_2 pt--100 pb--100">

    <div class="container">
        <div class="row gy-5 gy-lg-0">

            <!-- Footer About & Contact -->

            <div class="col-lg-4 col-md-6 col-sm-6">
                <div class="rts-footer-widget w-320">

                    <a href="index.php" class="d-block rts-footer-logo mb--40" style="width: 160px; height: 54px;">
                        <img src="<?= home_footer_e($hf_logo_src) ?>" alt="nexora">
                    </a>

                    <?php $hf_description = home_footer_val($hf_settings, 'description', $hf_lang); ?>
                    <?php if ($hf_description !== ''): ?>
                        <p class="footer__widget--description">
                            <?= nl2br(home_footer_e($hf_description)) ?>
                        </p>
                    <?php endif; ?>

                    <div class="rts-contact-link">

                        <?php
                        $hf_location = home_footer_val($hf_settings, 'location', $hf_lang);

                        if ($hf_location !== ''):
                        ?>
                            <a href="#">
                                <i class="fa-sharp fa-light fa-location-dot"></i>
                                <?= home_footer_e($hf_location) ?>
                            </a>
                        <?php endif; ?>

                        <?php if (!empty($hf_settings['phone_value'])): ?>
                            <a href="tel:<?= home_footer_e(
                                preg_replace('/[^0-9+]/', '', $hf_settings['phone_value'])
                            ) ?>">
                                <i class="fa-thin fa-phone"></i>
                                <?= home_footer_e($hf_settings['phone_value']) ?>
                            </a>
                        <?php endif; ?>

                    </div>

                </div>
            </div>

            <!-- Our Campus Links -->

            <div class="col-lg-2 col-md-6 col-sm-6">
                <div class="footer__widget">

                    <h6 class="footer__widget--title">
                        <?= home_footer_e(home_footer_val($hf_settings, 'campus_heading', $hf_lang, 'Our Campus')) ?>
                    </h6>

                    <div class="footer__widget--menu">
                        <ul>

                            <?php foreach ($hf_campus as $link): ?>

                                <li>
                                    <a href="<?= home_footer_e($link['url']) ?>">
                                        <?= home_footer_e(home_footer_val($link, 'label', $hf_lang)) ?>
                                    </a>
                                </li>

                            <?php endforeach; ?>

                        </ul>
                    </div>

                </div>
            </div>

            <!-- Quick Links -->

            <div class="col-lg-2 col-md-6 col-sm-6">
                <div class="footer__widget">

                    <h6 class="footer__widget--title">
                        <?= home_footer_e(home_footer_val($hf_settings, 'quick_heading', $hf_lang, 'Quick Links')) ?>
                    </h6>

                    <div class="footer__widget--menu">
                        <ul>

                            <?php foreach ($hf_quick as $link): ?>

                                <li>
                                    <a href="<?= home_footer_e($link['url']) ?>">
                                        <?= home_footer_e(home_footer_val($link, 'label', $hf_lang)) ?>
                                    </a>
                                </li>

                            <?php endforeach; ?>

                        </ul>
                    </div>

                </div>
            </div>

            <!-- Recent Posts (from the Blog page) -->

            <?php if (!empty($hf_posts)): ?>
            <div class="col-lg-4 col-md-6 col-sm-8">
                <div class="rts-footer-widget ml--30">

                    <h6 class="rt-semi">
                        <?= home_footer_e(home_footer_val($hf_settings, 'recent_heading', $hf_lang, 'Recent Posts')) ?>
                    </h6>

                    <div class="rts-post-widget">
                        <ul class="list-unstyled">

                            <?php foreach ($hf_posts as $post): $hf_post_title = home_footer_val($post, 'title', $hf_lang); ?>

                                <li class="single-post">

                                    <a href="<?= home_footer_e($post['post_url']) ?>" class="blog-thumb">
                                        <img src="<?= home_footer_e($post['image']) ?>" alt="<?= home_footer_e($hf_post_title) ?>">
                                    </a>

                                    <div class="post-content">

                                        <span class="rt-date">
                                            <?= home_footer_e(home_footer_date($post['published_at'], $hf_lang)) ?>
                                        </span>

                                        <a href="<?= home_footer_e($post['post_url']) ?>">
                                            <?= home_footer_e($hf_post_title) ?>
                                        </a>

                                    </div>

                                </li>

                            <?php endforeach; ?>

                        </ul>
                    </div>

                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>

</footer>

<!-- ==========================================
     COPYRIGHT SECTION
========================================== -->

<div class="copyright">

    <div class="container">
        <div class="row">

            <div class="col-sm-12">
                <div class="copyright__wrapper">

                    <p>
                        <?= home_footer_e(home_footer_val($hf_settings, 'copyright', $hf_lang)) ?>
                    </p>

                </div>
            </div>

        </div>
    </div>

</div>

<?php endif; ?>
<?php include __DIR__ . '/chat-widget.php'; /* website AI assistant */ ?>
