<?php
include("admin/config.php");
include("includes/language.php");
require_once __DIR__ . '/includes/auth-helper.php';

$T = function ($key, $vars = []) use ($conn) { return ah(at($conn, 'register', $key, $vars)); };

function reg_exists($conn, $sid, $email) {
    $st = mysqli_prepare($conn, "SELECT 1 FROM student_accounts WHERE student_id=? OR email=? LIMIT 1");
    mysqli_stmt_bind_param($st, "ss", $sid, $email);
    mysqli_stmt_execute($st);
    mysqli_stmt_store_result($st);
    $a = mysqli_stmt_num_rows($st) > 0;
    mysqli_stmt_close($st);
    if ($a) return true;

    $st = mysqli_prepare($conn, "SELECT 1 FROM student_registration_requests WHERE (student_id=? OR email=?) AND status='Pending' LIMIT 1");
    mysqli_stmt_bind_param($st, "ss", $sid, $email);
    mysqli_stmt_execute($st);
    mysqli_stmt_store_result($st);
    $b = mysqli_stmt_num_rows($st) > 0;
    mysqli_stmt_close($st);
    return $b;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if (!auth_csrf_ok()) {
        auth_flash('error', 'register', 'err_csrf');
        auth_redirect('register.php');
    }

    /* ---- step 1: details -> send code ---- */
    if ($act === 'register') {
        unset($_SESSION['reg_done']);
        $name  = trim((string)($_POST['full_name'] ?? ''));
        $sid   = trim((string)($_POST['student_id'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $pw    = (string)($_POST['password'] ?? '');
        $pw2   = (string)($_POST['confirm_password'] ?? '');
        $_SESSION['reg_form'] = ['full_name' => $name, 'student_id' => $sid, 'email' => $email, 'phone' => $phone];

        $err = null;
        if ($name === '' || $sid === '' || $email === '' || $phone === '' || $pw === '') $err = 'err_required';
        elseif (mb_strlen($name) < 3 || mb_strlen($name) > 150)                          $err = 'err_name';
        elseif (!preg_match('/^[A-Za-z0-9\-\/]{3,30}$/', $sid))                           $err = 'err_sid';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150)      $err = 'err_email';
        elseif (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone))                            $err = 'err_phone';
        elseif ($pw !== $pw2)                                                             $err = 'err_pw_mismatch';
        elseif (!auth_pw_ok($pw, $email, $sid))                                           $err = 'err_pw_weak';
        elseif (reg_exists($conn, $sid, $email))                                          $err = 'err_taken';

        if ($err) {
            auth_flash('error', 'register', $err);
            auth_redirect('register.php');
        }

        $_SESSION['reg'] = [
            'full_name' => $name, 'student_id' => $sid, 'email' => $email,
            'phone' => $phone, 'pw_hash' => password_hash($pw, PASSWORD_DEFAULT),
        ];
        unset($_SESSION['reg_form']);

        $res = auth_otp_issue($conn, 'register', $email, $name, 'register', $wait);
        if ($res === 'too_many' || $res === 'mail') {
            unset($_SESSION['reg']);
            auth_flash('error', 'register', $res === 'mail' ? 'err_mail' : 'err_too_many');
        }
        auth_redirect('register.php');
    }

    /* ---- step 2: verify the code -> save the request for the university ---- */
    if ($act === 'verify') {
        $reg = $_SESSION['reg'] ?? null;
        if (!$reg) {
            auth_flash('error', 'register', 'err_session');
            auth_redirect('register.php');
        }
        $r = auth_otp_verify($conn, 'register', $reg['email'], $_POST['otp'] ?? '');
        if (!$r['ok']) {
            $map = ['format' => 'err_otp_format', 'expired' => 'err_otp_expired', 'locked' => 'err_otp_locked', 'invalid' => 'err_otp_invalid'];
            auth_flash('error', 'register', $map[$r['error']], ['left' => $r['left'] ?? 0]);
            auth_redirect('register.php');
        }

        if (reg_exists($conn, $reg['student_id'], $reg['email'])) {
            unset($_SESSION['reg']);
            auth_flash('error', 'register', 'err_taken');
            auth_redirect('register.php');
        }

        $lang_now = auth_lang();
        $st = mysqli_prepare($conn, "INSERT INTO student_registration_requests (full_name, student_id, email, phone, password, status, lang, email_verified_at) VALUES (?,?,?,?,?, 'Pending', ?, NOW())");
        mysqli_stmt_bind_param($st, "ssssss", $reg['full_name'], $reg['student_id'], $reg['email'], $reg['phone'], $reg['pw_hash'], $lang_now);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);

        unset($_SESSION['reg']);
        $_SESSION['reg_done'] = 1;
        auth_redirect('register.php');
    }

    /* ---- resend ---- */
    if ($act === 'resend') {
        $reg = $_SESSION['reg'] ?? null;
        if (!$reg) {
            auth_flash('error', 'register', 'err_session');
            auth_redirect('register.php');
        }
        $res = auth_otp_issue($conn, 'register', $reg['email'], $reg['full_name'], 'register', $wait);
        if ($res === 'ok')            auth_flash('success', 'register', 'msg_code_sent');
        elseif ($res === 'wait')      auth_flash('error', 'register', 'err_wait', ['seconds' => $wait]);
        elseif ($res === 'too_many')  auth_flash('error', 'register', 'err_too_many');
        else                          auth_flash('error', 'register', 'err_mail');
        auth_redirect('register.php');
    }

    if ($act === 'restart') {
        unset($_SESSION['reg'], $_SESSION['reg_done'], $_SESSION['reg_form']);
        auth_redirect('register.php');
    }
    auth_redirect('register.php');
}

$flash = auth_flash_pop();
$form  = $_SESSION['reg_form'] ?? [];
unset($_SESSION['reg_form']);
$reg   = $_SESSION['reg'] ?? null;
$step  = !empty($_SESSION['reg_done']) ? 'done' : ($reg ? 'otp' : 'form');
$cool  = $reg ? auth_otp_cooldown_left($conn, 'register', $reg['email']) : 0;
?>

<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $T('page_title'); ?> | Nexora University</title>
    <link rel="shortcut icon" type="image/x-icon" href="assets/images/fav.png">
    <!-- animate css -->
    <link rel="stylesheet" href="assets/css/plugins/animate.min.css">
    <!-- fontawesome 6.4.2 -->
    <link rel="stylesheet" href="assets/css/plugins/fontawesome.min.css">
    <!-- Reacthemes Icon Css -->
    <link rel="stylesheet" href="assets/fonts/css/rt_icon.css">
    <!-- bootstrap min css -->
    <link rel="stylesheet" href="assets/css/vendor/bootstrap.min.css">
    <!-- swiper Css 10.2.0 -->
    <link rel="stylesheet" href="assets/css/plugins/swiper.min.css">
    <!-- Bootstrap 5.0.2 -->
    <link rel="stylesheet" href="assets/css/vendor/magnific-popup.css">
    <!-- metismenu scss -->
    <link rel="stylesheet" href="assets/css/vendor/metismenu.css">
    <!-- nice select js -->
    <link rel="stylesheet" href="assets/css/plugins/nice-select.css">
    <link rel="stylesheet" href="assets/css/plugins/jquery-ui.css">
    <!-- custom style css -->
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
/* =========================
   NAV + HEADER FIX
========================= */
.header__wrapper {
    align-items: center;
}

.navigation__menu > ul {
    display: flex;
    align-items: center;
    flex-wrap: nowrap;
    gap: 50px;
}

.navigation__menu--item__link {
    white-space: nowrap;
    font-size: 15px;
}

.translate__lang ul li a {
    white-space: nowrap;
}

/* =========================
   SUBMENU BASE STYLE
========================= */
.navigation__menu,
.navigation__menu > ul,
.navigation__menu > ul > li,
.submenu.sub__style li {
    position: relative;
}

.submenu.sub__style {
    min-width: 260px;
    width: max-content;
    white-space: nowrap;
    background: #fff !important;
    z-index: 9999;
    padding: 14px 0;
    box-shadow: none !important;
}

.submenu.sub__style li {
    min-width: 100%;
    background: #fff !important;
}

.submenu.sub__style li a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    white-space: nowrap;
    background: transparent !important;
    box-shadow: none !important;
    text-shadow: none !important;
    filter: none !important;
}

/* =========================
   LEVEL POSITIONING
========================= */
.navigation__menu > ul > li > .submenu.sub__style {
    position: absolute;
    top: 100%;
    left: 0;
}

.submenu.sub__style li > .submenu.sub__style {
    position: absolute;
    left: 100%;
    top: -2px;
}

.submenu.sub__style li > .submenu.sub__style li > .submenu.sub__style {
    left: 100%;
    top: -2px;
}

/* =========================
   REMOVE THEME EXTRA EFFECT
========================= */
.submenu.sub__style::before,
.submenu.sub__style::after,
.submenu.sub__style li::before,
.submenu.sub__style li::after,
.submenu.sub__style li a::before {
    display: none !important;
    content: none !important;
    box-shadow: none !important;
}

/* =========================
   NO HOVER SHADOW / NO GREY BLOCK
========================= */
.submenu.sub__style li:hover > a {
    background: transparent !important;
    box-shadow: none !important;
}

/* =========================
   CLEAN UNDERLINE ANIMATION
========================= */
.submenu.sub__style li > a {
    position: relative;
    padding-bottom: 6px;
}

.submenu.sub__style li > a::after {
    content: "";
    position: absolute;
    left: 0;
    bottom: 2px;
    width: 0;
    height: 1px;
    background: #e7b7c1;
    transition: width 0.25s ease;
    box-shadow: none !important;
}

.submenu.sub__style li:hover > a::after,
.submenu.sub__style li.active > a::after,
.submenu.sub__style li.current > a::after {
    width: 100%;
}

.program-event .rts-theme-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;

    background: #fff;
    padding: 12px 18px;
    border-radius: 4px;

    transform: none !important;
}

.program-event .rts-theme-btn * {
    transform: none !important;
}
</style>

    <link rel="stylesheet" href="assets/css/auth-pages.css">
</head>

<body>
    <!-- =========================
         HEADER START
    ========================== -->
    <header class="header v__5 header__sticky">
        <div class="container-fluid">
            <div class="row">
                <div class="col-xl-12">
                    <div class="header__wrapper">

                        <!-- Logo -->
                        <div class="header__logo">
                            <a class="header__logo--link" href="index.php">
                                <img src="assets/images/logo/logo-color.png" alt="nexora" style="width: 160px; height: 90px;">
                            </a>
                        </div>

                        <!-- Main Menu -->
                        <div class="header__menu">
                            <div class="navigation">
                                <nav class="navigation__menu">
                                    <ul>
                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="index.php">
                                                <?= $lang['home']; ?>
                                            </a>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['about']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="about.php"><?= $lang['about_university']; ?></a></li>
                                                <li><a href="athletics.php"><?= $lang['athletics']; ?></a></li>

                                                <li class="has-child has-arrow">
                                                    <a href="javascript:void(0);"><?= $lang['faculty']; ?></a>
                                                    <ul class="submenu sub__style">
                                                        <li>
                                                            <a class="mobile-menu-link" href="faculty-members.php">
                                                                <?= $lang['faculty_members']; ?>
                                                            </a>
                                                        </li>

                                                        <li class="has-child has-arrow">
                                                            <a href="javascript:void(0);"><?= $lang['departments']; ?></a>
                                                            <ul class="submenu sub__style">
                                                                <li><a class="mobile-menu-link" href="department-cse.php"><?= $lang['cse']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-swe.php"><?= $lang['swe']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-ds.php"><?= $lang['ds']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-eee.php"><?= $lang['eee']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-bba.php"><?= $lang['bba']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-economics.php"><?= $lang['economics']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-english.php"><?= $lang['english']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-law.php"><?= $lang['law']; ?></a></li>
                                                            </ul>
                                                        </li>
                                                    </ul>
                                                </li>

                                                <li><a href="staff.php"><?= $lang['staff']; ?></a></li>
                                                <li><a href="research.php"><?= $lang['research']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['academics']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="academic-overview.php"><?= $lang['academic_overview']; ?></a></li>
                                                <li><a href="admission.php"><?= $lang['admission']; ?></a></li>

                                                <li class="has-child has-arrow">
                                                    <a href="javascript:void(0);"><?= $lang['programs']; ?></a>
                                                    <ul class="submenu sub__style">
                                                        <li><a href="undergraduate-programs.php"><?= $lang['undergraduate']; ?></a></li>
                                                        <li><a href="graduate-programs.php"><?= $lang['graduate']; ?></a></li>
                                                    </ul>
                                                </li>

                                                <li><a href="academic-area.php"><?= $lang['academic_areas']; ?></a></li>
                                                <li><a href="tuition-fee.php"><?= $lang['tuition_fee']; ?></a></li>
                                                <li><a href="scholarship.php"><?= $lang['scholarship']; ?></a></li>
                                                <li><a href="campus-life.php"><?= $lang['campus_life']; ?></a></li>
                                                <li><a href="alumni.php"><?= $lang['alumni']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['result']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="result-undergraduate.php"><?= $lang['undergraduate']; ?></a></li>
                                                <li><a href="result-graduate.php"><?= $lang['graduate']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['events']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="event.php"><?= $lang['all_events']; ?></a></li>
                                                <li><a href="upcoming-events.php"><?= $lang['upcoming_events']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="blog.php"><?= $lang['blog']; ?></a>
                                        </li>

                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="contact.php"><?= $lang['contact']; ?></a>
                                        </li>

                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="login.php"><?= $lang['login']; ?></a>
                                        </li>
                                    </ul>
                                </nav>
                            </div>
                        </div>

                        <!-- Header Right -->
                        <div class="header__right">
                            <div class="header__right--item">
                                <div class="lang__trigger" id="langSwitcher">
                                    <span class="selected__lang" id="currentLang">English</span>
                                    <i class="fa-light fa-globe"></i>

                                    <div class="translate__lang">
                                        <ul> 
                                            <li><a href="#" onclick="changeLanguage('en')">English</a></li>
                                            <li><a href="#" onclick="changeLanguage('bn')">Bengali</a></li>
                                            <li><a href="#" onclick="changeLanguage('fr')">French</a></li>
                                            <li><a href="#" onclick="changeLanguage('es')">Spanish</a></li>
                                            <li><a href="#" onclick="changeLanguage('ru')">Russian</a></li> 
                                        </ul>
                                    </div>
                                </div>

                                <div class="search__trigger" id="search-btn">
                                    <i class="fa-sharp fa-light fa-magnifying-glass"></i>
                                </div>

                                <div class="menu__trigger" id="menu-btn">
                                    <img src="assets/images/icon/menu__bar-2.svg" alt="bar" />
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </header>
    <!-- =========================
         HEADER END
    ========================== -->


    <!-- BREADCRUMB AREA -->
    <?php require_once __DIR__ . '/includes/breadcrumb-banner.php'; ?>
    <?php bb_render($conn, 'register'); ?>
    <!-- BREADCRUMB AREA END -->

    <!-- Register Section -->
    <section class="ax">
        <div class="container">
            <div class="ax-shell">
                <aside class="ax-side">
                    <div class="ax-side-icon"><i class="fa-solid fa-user-plus"></i></div>
                    <h2><?= $T('title'); ?></h2>
                    <p><?= $T('subtitle'); ?></p>
                    <?= auth_steps_html($conn, 'register', ['step_details', 'step_verify', 'step_approval'], $step === 'form' ? 1 : ($step === 'otp' ? 2 : 3)); ?>
                </aside>

                <div class="ax-main">
                <?php if ($step === 'done'): ?>
                    <div class="ax-done">
                        <div class="ax-done-icon"><i class="fa-solid fa-hourglass-half"></i></div>
                        <h3><?= $T('done_title'); ?></h3>
                        <p class="ax-sub"><?= $T('done_text'); ?></p>
                        <a class="ax-btn ax-btn-primary" href="login.php"><?= $T('back_login'); ?></a>
                    </div>

                <?php elseif ($step === 'otp'): ?>
                    <h3><?= $T('otp_title'); ?></h3>
                    <p class="ax-sub"><?= $T('otp_sub', ['email' => auth_mask_email($reg['email']), 'minutes' => AUTH_OTP_MINUTES]); ?></p>
                    <?= auth_alert_html($conn, $flash); ?>

                    <form method="POST" action="register.php" data-once>
                        <?= auth_csrf_field(); ?>
                        <input type="hidden" name="action" value="verify">
                        <div class="ax-field">
                            <label for="otp"><?= $T('otp_label'); ?></label>
                            <input class="ax-input ax-otp" type="text" id="otp" name="otp" data-otp inputmode="numeric"
                                   autocomplete="one-time-code" maxlength="6" placeholder="••••••" required autofocus>
                        </div>
                        <button type="submit" class="ax-btn ax-btn-primary"><?= $T('btn_verify'); ?> <i class="fa-solid fa-check"></i></button>
                    </form>

                    <div class="ax-split">
                        <form method="POST" action="register.php">
                            <?= auth_csrf_field(); ?>
                            <input type="hidden" name="action" value="resend">
                            <button type="submit" class="ax-btn ax-btn-ghost" data-resend-btn><i class="fa-solid fa-rotate-right"></i> <?= $T('btn_resend'); ?></button>
                        </form>
                        <form method="POST" action="register.php">
                            <?= auth_csrf_field(); ?>
                            <input type="hidden" name="action" value="restart">
                            <button type="submit" class="ax-btn ax-btn-ghost"><i class="fa-solid fa-pen"></i> <?= $T('btn_start_over'); ?></button>
                        </form>
                    </div>
                    <div class="ax-count" data-countdown="<?= (int)$cool; ?>" data-tpl="<?= $T('resend_in', ['seconds' => '{seconds}']); ?>"></div>

                <?php else: ?>
                    <h3><?= $T('title'); ?></h3>
                    <p class="ax-sub"><?= $T('subtitle'); ?></p>
                    <?= auth_alert_html($conn, $flash); ?>

                    <form method="POST" action="register.php" autocomplete="on" data-once>
                        <?= auth_csrf_field(); ?>
                        <input type="hidden" name="action" value="register">
                        <div class="ax-grid">
                            <div class="ax-field full">
                                <label for="full_name"><?= $T('full_name_label'); ?></label>
                                <input class="ax-input" type="text" id="full_name" name="full_name" maxlength="150" autocomplete="name"
                                       value="<?= ah($form['full_name'] ?? ''); ?>" placeholder="<?= $T('full_name_ph'); ?>" required>
                            </div>
                            <div class="ax-field">
                                <label for="student_id"><?= $T('student_id_label'); ?></label>
                                <input class="ax-input" type="text" id="student_id" name="student_id" maxlength="30"
                                       value="<?= ah($form['student_id'] ?? ''); ?>" placeholder="<?= $T('student_id_ph'); ?>" required>
                            </div>
                            <div class="ax-field">
                                <label for="phone"><?= $T('phone_label'); ?></label>
                                <input class="ax-input" type="tel" id="phone" name="phone" maxlength="20" autocomplete="tel"
                                       value="<?= ah($form['phone'] ?? ''); ?>" placeholder="<?= $T('phone_ph'); ?>" required>
                            </div>
                            <div class="ax-field full">
                                <label for="email"><?= $T('email_label'); ?></label>
                                <input class="ax-input" type="email" id="email" name="email" maxlength="150" autocomplete="email"
                                       value="<?= ah($form['email'] ?? ''); ?>" placeholder="<?= $T('email_ph'); ?>" required>
                            </div>
                            <div class="ax-field full">
                                <label for="password"><?= $T('password_label'); ?></label>
                                <div class="ax-pw">
                                    <input class="ax-input" type="password" id="password" name="password" maxlength="72" autocomplete="new-password"
                                           placeholder="<?= $T('password_ph'); ?>" data-pw-meter="pwBox" required>
                                    <button type="button" class="ax-pw-toggle" data-pw-toggle
                                            data-show="<?= $T('show'); ?>" data-hide="<?= $T('hide'); ?>"><?= $T('show'); ?></button>
                                </div>
                                <div id="pwBox" data-weak="<?= $T('strength_weak'); ?>" data-fair="<?= $T('strength_fair'); ?>"
                                     data-good="<?= $T('strength_good'); ?>" data-strong="<?= $T('strength_strong'); ?>">
                                    <div class="ax-meter" data-level="0"><span></span><span></span><span></span><span></span></div>
                                    <div class="ax-meter-label"><?= $T('strength_label'); ?>: <b>—</b></div>
                                    <div class="ax-rules"><?= $T('pw_rules'); ?></div>
                                </div>
                            </div>
                            <div class="ax-field full">
                                <label for="confirm_password"><?= $T('confirm_password_label'); ?></label>
                                <div class="ax-pw">
                                    <input class="ax-input" type="password" id="confirm_password" name="confirm_password" maxlength="72" autocomplete="new-password"
                                           placeholder="<?= $T('confirm_password_ph'); ?>" required>
                                    <button type="button" class="ax-pw-toggle" data-pw-toggle
                                            data-show="<?= $T('show'); ?>" data-hide="<?= $T('hide'); ?>"><?= $T('show'); ?></button>
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="ax-btn ax-btn-primary"><?= $T('btn'); ?> <i class="fa-solid fa-paper-plane"></i></button>
                    </form>

                    <div class="ax-foot"><?= $T('have_account'); ?> <a href="login.php"><?= $T('login_link'); ?></a></div>
                <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer Part -->
    <?php include __DIR__ . '/includes/others-footer.php'; ?>

    <!-- Offcanvas Menu Part -->
    <?php include __DIR__ . '/includes/offcanvas-menu.php'; ?>


    <!-- Search Area -->
    <div class="search-input-area">
        <div class="container">
            <div class="search-input-inner">
                <div class="input-div">
                    <input class="search-input autocomplete ui-autocomplete-input" type="text" data-placeholder="search_placeholder" placeholder="Search by keyword or #" autocomplete="off">
                    <button><i class="far fa-search"></i></button>
                </div>
            </div>
        </div>
        <div id="close" class="search-close-icon">
            <i class="far fa-times"></i>
        </div>
    </div>

    <!-- Back To Top -->
    <div class="progress-wrap">
        <svg class="progress-circle svg-content" width="100%" height="100%" viewBox="-1 -1 102 102">
            <path
                d="M50,1 a49,49 0 0,1 0,98 a49,49 0 0,1 0,-98"
                style="transition: stroke-dashoffset 10ms linear 0s; stroke-dasharray: 307.919, 307.919; stroke-dashoffset: 307.919;"
            ></path>
        </svg>
    </div>

    <!-- rts back to top end -->
    <div id="anywhere-home" class=""></div>


    <!-- scripts -->
    <!-- jquery js -->
    <script src="assets/js/vendor/jquery.min.js"></script>
    <!-- bootstrap 5.0.2 -->
    <script src="assets/js/plugins/bootstrap.min.js"></script>
    <!-- jquery ui js -->
    <script src="assets/js/vendor/jquery-ui.js"></script>
    <!-- wow js -->
    <script src="assets/js/vendor/waw.js"></script>
    <!-- mobile menu -->
    <script src="assets/js/vendor/metismenu.js"></script>
    <!-- magnific popup -->
    <script src="assets/js/vendor/magnifying-popup.js"></script>
    <!-- swiper JS 10.2.0 -->
    <script src="assets/js/plugins/swiper.js"></script>
    <!-- counterup -->
    <script src="assets/js/plugins/counterup.js"></script>
    <script src="assets/js/vendor/waypoint.js"></script>
    <script src="assets/js/plugins/jarallax.min.js"></script>
    <!-- isotop mesonary -->
    <script src="assets/js/plugins/isotop.js"></script>
    <script src="assets/js/plugins/imagesloaded.pkgd.min.js"></script>
    <script src="assets/js/plugins/sticky-sidebar.js"></script>
    <script src="assets/js/plugins/resize-sensor.js"></script>
    <script src="assets/js/plugins/twinmax.js"></script>
    <!-- dymanic Contact Form -->
    <script src="assets/js/plugins/contact.form.js"></script>
    <script src="assets/js/plugins/nice-select.min.js"></script>
    <!-- main Js -->
    <script src="assets/js/main.js"></script>
    <script src="assets/js/global-search.js"></script>
    <script>
    function changeLanguage(lang){
        fetch("set-language.php", {
            method: "POST",
            headers: {"Content-Type":"application/x-www-form-urlencoded"},
            body: "lang=" + lang
        }).then(function(){
            location.reload();
        });
    }
    </script>

    <script src="assets/js/auth-pages.js"></script>
</body>

</html>