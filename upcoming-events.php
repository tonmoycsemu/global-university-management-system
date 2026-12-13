<?php
include("admin/config.php");
include("includes/language.php");
require_once __DIR__ . '/includes/breadcrumb-banner.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (empty($_SESSION['ev_book_csrf'])) { $_SESSION['ev_book_csrf'] = bin2hex(random_bytes(16)); }

/* Current language */
$uevLang = $_SESSION['lang'] ?? 'en';
if (!in_array($uevLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) { $uevLang = 'en'; }

/* DB handle */
$uevDb = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) { $uevDb = $$__v; break; }
}


/* Date / time formatting (same as event.php) */
if (!function_exists('uev_fmt_date')) {
    function uev_digits($s, $lang) {
        return $lang === 'bn'
            ? strtr($s, ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯'])
            : $s;
    }
    function uev_fmt_date($date, $lang) {
        $months = [
            'en' => ['January','February','March','April','May','June','July','August','September','October','November','December'],
            'bn' => ['জানুয়ারি','ফেব্রুয়ারি','মার্চ','এপ্রিল','মে','জুন','জুলাই','আগস্ট','সেপ্টেম্বর','অক্টোবর','নভেম্বর','ডিসেম্বর'],
            'fr' => ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'],
            'es' => ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'],
            'ru' => ['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'],
        ];
        $t = strtotime($date);
        $d = date('j', $t); $y = date('Y', $t);
        $m = $months[$lang][(int)date('n', $t) - 1];
        switch ($lang) {
            case 'en': $s = "$m $d, $y"; break;
            case 'es': $s = "$d de $m de $y"; break;
            default:   $s = "$d $m $y";
        }
        return uev_digits($s, $lang);
    }
    function uev_fmt_time($time, $lang) {
        $t = strtotime($time);
        if ($lang === 'en') return date('g:i a', $t);
        if ($lang === 'bn') {
            return uev_digits(date('g:i', $t), 'bn') . ' ' . (date('a', $t) === 'am' ? 'পূর্বাহ্ণ' : 'অপরাহ্ণ');
        }
        return date('H:i', $t);
    }
}


if (!function_exists('uev_mon')) {
    /* short month name for the date badge (Bengali month names are kept whole) */
    function uev_mon($date, $lang) {
        $months = [
            'en' => ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
            'bn' => ['জানু','ফেব্রু','মার্চ','এপ্রিল','মে','জুন','জুলাই','আগস্ট','সেপ্টে','অক্টো','নভে','ডিসে'],
            'fr' => ['janv.','févr.','mars','avr.','mai','juin','juil.','août','sept.','oct.','nov.','déc.'],
            'es' => ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'],
            'ru' => ['янв','фев','мар','апр','май','июн','июл','авг','сен','окт','ноя','дек'],
        ];
        return $months[$lang][(int) date('n', strtotime($date)) - 1];
    }
}

/* "Today / Tomorrow / X days left" chip, 5 languages */
if (!function_exists('uev_left')) {
    function uev_left($date, $lang) {
        $n = (int) round((strtotime($date) - strtotime(date('Y-m-d'))) / 86400);
        $t = [
            'en' => ['Today', 'Tomorrow', '%s days left'],
            'bn' => ['আজ', 'আগামীকাল', '%s দিন বাকি'],
            'fr' => ["Aujourd'hui", 'Demain', '%s jours restants'],
            'es' => ['Hoy', 'Mañana', 'Faltan %s días'],
            'ru' => ['Сегодня', 'Завтра', 'Осталось дней: %s'],
        ][$lang];
        if ($n <= 0) return $t[0];
        if ($n === 1) return $t[1];
        return sprintf($t[2], uev_digits((string)$n, $lang));
    }
}

/* headings + countdown labels, 5 languages */
$uevTx = [
    'en' => ['next' => 'Next Event',        'more' => 'More Upcoming Events', 'd' => 'Days',  'h' => 'Hours',  'm' => 'Minutes', 's' => 'Seconds', 'live' => 'Happening now'],
    'bn' => ['next' => 'পরবর্তী ইভেন্ট',     'more' => 'আরও আসন্ন ইভেন্ট',     'd' => 'দিন',   'h' => 'ঘণ্টা',   'm' => 'মিনিট',   's' => 'সেকেন্ড', 'live' => 'এখন চলছে'],
    'fr' => ['next' => 'Prochain événement', 'more' => 'Autres événements à venir', 'd' => 'Jours', 'h' => 'Heures', 'm' => 'Minutes', 's' => 'Secondes', 'live' => 'En cours'],
    'es' => ['next' => 'Próximo evento',     'more' => 'Más próximos eventos', 'd' => 'Días',  'h' => 'Horas',  'm' => 'Minutos', 's' => 'Segundos', 'live' => 'En curso'],
    'ru' => ['next' => 'Ближайшее событие',  'more' => 'Другие предстоящие события', 'd' => 'Дней', 'h' => 'Часов', 'm' => 'Минут', 's' => 'Секунд', 'live' => 'Идёт сейчас'],
][$uevLang];

/* booking texts, 5 languages */
$uevBk = [
 'en' => ['book'=>'Book Now','sold'=>'Sold out','left'=>'%s seats left','title'=>'Book your seat','sub'=>'Fill in your details. No account needed.','name'=>'Full name','email'=>'Email address','phone'=>'Phone number','sid'=>'Student ID (optional)','seats'=>'Seats','submit'=>'Confirm booking','cancel'=>'Close','ok'=>'Booking received!','okmsg'=>'Your seat is reserved. Please keep your booking code and show it at the entrance.','copy'=>'Copy code','copied'=>'Copied','wait'=>'Please wait...','done'=>'Done','net'=>'Network error. Please try again.'],
 'bn' => ['book'=>'বুক করুন','sold'=>'আসন শেষ','left'=>'%sটি আসন বাকি','title'=>'আপনার আসন বুক করুন','sub'=>'নিচের তথ্য দিন। কোনো অ্যাকাউন্ট লাগবে না।','name'=>'পূর্ণ নাম','email'=>'ইমেইল ঠিকানা','phone'=>'ফোন নম্বর','sid'=>'স্টুডেন্ট আইডি (ঐচ্ছিক)','seats'=>'আসন সংখ্যা','submit'=>'বুকিং নিশ্চিত করুন','cancel'=>'বন্ধ করুন','ok'=>'বুকিং গ্রহণ করা হয়েছে!','okmsg'=>'আপনার আসন সংরক্ষিত হয়েছে। বুকিং কোডটি সংরক্ষণ করুন এবং প্রবেশের সময় দেখান।','copy'=>'কোড কপি করুন','copied'=>'কপি হয়েছে','wait'=>'অপেক্ষা করুন...','done'=>'ঠিক আছে','net'=>'নেটওয়ার্ক সমস্যা। আবার চেষ্টা করুন।'],
 'fr' => ['book'=>'Réserver','sold'=>'Complet','left'=>'%s places restantes','title'=>'Réservez votre place','sub'=>'Renseignez vos informations. Aucun compte requis.','name'=>'Nom complet','email'=>'Adresse e-mail','phone'=>'Numéro de téléphone','sid'=>"Numéro d'étudiant (facultatif)",'seats'=>'Places','submit'=>'Confirmer la réservation','cancel'=>'Fermer','ok'=>'Réservation reçue !','okmsg'=>"Votre place est réservée. Conservez votre code et présentez-le à l'entrée.",'copy'=>'Copier le code','copied'=>'Copié','wait'=>'Veuillez patienter...','done'=>'Terminé','net'=>'Erreur réseau. Veuillez réessayer.'],
 'es' => ['book'=>'Reservar','sold'=>'Agotado','left'=>'Quedan %s plazas','title'=>'Reserva tu plaza','sub'=>'Completa tus datos. No necesitas cuenta.','name'=>'Nombre completo','email'=>'Correo electrónico','phone'=>'Número de teléfono','sid'=>'ID de estudiante (opcional)','seats'=>'Plazas','submit'=>'Confirmar reserva','cancel'=>'Cerrar','ok'=>'¡Reserva recibida!','okmsg'=>'Tu plaza está reservada. Guarda tu código y preséntalo en la entrada.','copy'=>'Copiar código','copied'=>'Copiado','wait'=>'Espera...','done'=>'Listo','net'=>'Error de red. Inténtalo de nuevo.'],
 'ru' => ['book'=>'Забронировать','sold'=>'Мест нет','left'=>'Осталось мест: %s','title'=>'Забронируйте место','sub'=>'Заполните данные. Аккаунт не нужен.','name'=>'Полное имя','email'=>'Электронная почта','phone'=>'Номер телефона','sid'=>'Студенческий ID (необязательно)','seats'=>'Места','submit'=>'Подтвердить бронь','cancel'=>'Закрыть','ok'=>'Бронь принята!','okmsg'=>'Ваше место забронировано. Сохраните код и покажите его на входе.','copy'=>'Скопировать код','copied'=>'Скопировано','wait'=>'Подождите...','done'=>'Готово','net'=>'Ошибка сети. Повторите попытку.'],
][$uevLang];
/* seats helper: returns [left|null, soldout, maxPerBooking] */
function uev_seats($ev) {
    $t = (int)($ev['total_slots'] ?? 0); $b = (int)($ev['booked_slots'] ?? 0);
    if ($t <= 0) return [null, false, 5];
    $left = max(0, $t - $b);
    return [$left, $left <= 0, max(1, min(5, $left))];
}

/* Breadcrumb defaults (used until the admin fills them in Breadcrumb Banner -> "Upcoming Events") */
$uevIdx = ['en' => 0, 'bn' => 1, 'fr' => 2, 'es' => 3, 'ru' => 4][$uevLang];
$uevDef = [
    'home'  => ['Home', 'হোম', 'Accueil', 'Inicio', 'Главная'],
    'crumb' => ['Upcoming Events', 'আসন্ন ইভেন্ট', 'Événements à venir', 'Próximos eventos', 'Предстоящие события'],
    'title' => ['Upcoming Events', 'আসন্ন ইভেন্ট', 'Événements à venir', 'Próximos eventos', 'Предстоящие события'],
];
$uevFallback = [
    'home'  => $uevDef['home'][$uevIdx],
    'crumb' => $uevDef['crumb'][$uevIdx],
    'title' => $uevDef['title'][$uevIdx],
];
$uevBb = $uevDb ? bb_get($uevDb, 'upcoming-events', $uevLang, $uevFallback) : ['crumb' => $uevFallback['crumb']];

/* Events whose date + time has passed move to the Events page (and leave this list) */
if ($uevDb) { require_once __DIR__ . '/admin/event-archive-lib.php'; ev_archive_past_upcoming($uevDb); }

/* Upcoming events: active + today or later, nearest first. Empty translation -> English. */
$uevRows = [];
if ($uevDb) {
    try {
        $uevDb->set_charset('utf8mb4');
        foreach (['total_slots', 'booked_slots'] as $__c) {   // seats columns (added with the booking feature)
            if ($uevDb->query("SHOW COLUMNS FROM web_upcoming_events LIKE '$__c'")->num_rows === 0) {
                $uevDb->query("ALTER TABLE web_upcoming_events ADD COLUMN $__c INT NOT NULL DEFAULT 0");
            }
        }
        $sql = "SELECT id, image, event_date, event_time, total_slots, booked_slots,
                       COALESCE(NULLIF(title_{$uevLang}, ''), title_en)       AS title,
                       COALESCE(NULLIF(location_{$uevLang}, ''), location_en) AS location
                FROM web_upcoming_events
                WHERE status = 1 AND TIMESTAMP(event_date, event_time) > NOW()
                ORDER BY event_date ASC, event_time ASC, sort_order ASC, id ASC";
        if ($res = $uevDb->query($sql)) { while ($r = $res->fetch_assoc()) { $uevRows[] = $r; } }
    } catch (Throwable $e) { /* table not created yet -> show Coming Soon */ }
}
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | <?= htmlspecialchars($uevBb['crumb'], ENT_QUOTES, 'UTF-8'); ?></title>
    <!-- Favicon -->
    <link rel="shortcut icon" type="image/x-icon" href="assets/images/fav.png" />

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/plugins/animate.min.css" />
    <link rel="stylesheet" href="assets/css/plugins/fontawesome.min.css" />
    <link rel="stylesheet" href="assets/fonts/css/rt_icon.css" />
    <link rel="stylesheet" href="assets/css/vendor/bootstrap.min.css" />
    <link rel="stylesheet" href="assets/css/plugins/swiper.min.css" />
    <link rel="stylesheet" href="assets/css/vendor/magnific-popup.css" />
    <link rel="stylesheet" href="assets/css/vendor/metismenu.css" />
    <link rel="stylesheet" href="assets/css/plugins/nice-select.css" />
    <link rel="stylesheet" href="assets/css/plugins/jquery-ui.css" />
    <link rel="stylesheet" href="assets/css/style.css" />
    <style>
        /* =========================
           NAV + HEADER FIX
        ========================== */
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
        ========================== */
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
        ========================== */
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
        ========================== */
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
        ========================== */
        .submenu.sub__style li:hover > a {
            background: transparent !important;
            box-shadow: none !important;
        }

        /* =========================
           CLEAN UNDERLINE ANIMATION
        ========================== */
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


        /* ==========================
           UPCOMING EVENTS - NEW LAYOUT
        ========================== */
        :root { --uev-red: #b5002d; --uev-dark: #14161c; --uev-gold: #f7c948; }
        .uev-wrap { padding: 90px 0 110px; background: linear-gradient(180deg, #fff 0%, #fbf6f7 100%); }
        .uev-head { display: flex; align-items: center; gap: 14px; margin: 0 0 28px; }
        .uev-head h3 { margin: 0; font-size: 30px; color: var(--uev-dark); }
        .uev-head::after { content: ""; flex: 1; height: 2px; background: linear-gradient(90deg, rgba(181,0,45,.35), transparent); }
        .uev-tag { display: inline-block; padding: 5px 14px; border-radius: 999px; background: rgba(181,0,45,.1); color: var(--uev-red); font-size: 13px; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; }

        /* featured (next) event */
        .uev-feature { display: grid; grid-template-columns: minmax(0, 1fr); align-items: stretch; border-radius: 28px; overflow: hidden; background: radial-gradient(circle at 85% 10%, #4a0a1a 0%, #1a0c12 55%, #0f1015 100%); box-shadow: 0 30px 70px rgba(20,22,28,.28); margin-bottom: 80px; }
        /* the poster is shown in full at its own proportions: nothing is cropped, no bars around it */
        .uev-feature__img { position: relative; display: flex; align-items: center; min-width: 0; width: 100%; background: #1a0c12; overflow: hidden; }
        .uev-feature__img::before { content: ""; position: absolute; inset: -30px; background: var(--uev-bg) center / cover no-repeat; filter: blur(28px) brightness(.85); }
        .uev-feature__img img { position: relative; z-index: 1; display: block; width: 100%; height: auto; }
        .uev-feature__body { min-width: 0; padding: 32px 36px; color: #fff; display: flex; flex-direction: column; justify-content: center; }
        .uev-feature__body .uev-tag { align-self: flex-start; background: var(--uev-gold); color: #3a2a00; }
        .uev-feature__title { margin: 14px 0 18px; font-size: 27px; line-height: 1.3; color: #fff; overflow-wrap: anywhere; word-break: normal; hyphens: auto; }
        .uev-info { list-style: none; margin: 0 0 22px; padding: 0; display: grid; gap: 10px; }
        .uev-info li { display: flex; align-items: center; gap: 12px; min-width: 0; color: rgba(255,255,255,.88); font-size: 16px; overflow-wrap: anywhere; }
        .uev-info i { width: 34px; height: 34px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: rgba(255,255,255,.1); color: var(--uev-gold); font-size: 15px; flex: none; }
        .uev-count { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
        .uev-count div { padding: 11px 4px; border-radius: 16px; text-align: center; background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.14); }
        .uev-count b { display: block; font-size: 28px; line-height: 1; color: #fff; font-variant-numeric: tabular-nums; }
        .uev-count span { display: block; margin-top: 8px; font-size: clamp(9px, 0.8vw, 12px); letter-spacing: .3px; text-transform: uppercase; color: rgba(255,255,255,.65); overflow-wrap: anywhere; }

        /* wide screens: poster on the left, text on the right. The text column is compact so it is never
           taller than the poster, which means the poster fills its column with no bars (placed after the base rules on purpose) */
        @media (min-width: 1400px) {
            .uev-feature { grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); }
            .uev-feature .uev-feature__body { padding: 22px 32px; }
            .uev-feature .uev-feature__title { margin: 10px 0 12px; font-size: 24px; }
            .uev-feature .uev-info { margin-bottom: 14px; gap: 6px; }
            .uev-feature .uev-info li { margin: 0; padding: 0; line-height: 1.3; }
            .uev-feature .uev-info i { width: 30px; height: 30px; font-size: 14px; }
            .uev-feature .uev-count div { padding: 8px 4px; }
            .uev-feature .uev-count b { font-size: 26px; }
            .uev-feature .uev-book-row { margin-top: 16px; }
        }

        /* grid cards: full poster on top, details below */
        .uev-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 34px 30px; }
        .uev-card { position: relative; min-width: 0; display: flex; flex-direction: column; border-radius: 22px; background: #fff; box-shadow: 0 12px 34px rgba(20,22,28,.10); transition: transform .35s ease, box-shadow .35s ease; }
        .uev-card:hover { transform: translateY(-8px); box-shadow: 0 26px 50px rgba(181,0,45,.20); }
        .uev-card__img { position: relative; border-radius: 22px 22px 0 0; overflow: hidden; background: #1a0c12; }
        .uev-card__img img { width: 100%; height: auto; display: block; transition: transform .6s ease; }
        .uev-stamp { position: absolute; z-index: 2; left: 22px; top: 0; transform: translateY(-50%); margin-top: 0; width: 64px; padding: 9px 0 8px; border-radius: 16px; background: var(--uev-red); color: #fff; text-align: center; line-height: 1; box-shadow: 0 10px 22px rgba(181,0,45,.35); }
        .uev-stamp b { display: block; font-size: 25px; color: #fff; }
        .uev-stamp small { display: block; margin-top: 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; color: rgba(255,255,255,.9); }
        .uev-chip { position: absolute; z-index: 2; right: 20px; top: 0; transform: translateY(-50%); padding: 7px 15px; border-radius: 999px; background: #fff; color: var(--uev-red); border: 1px solid rgba(181,0,45,.25); font-size: 13px; font-weight: 700; box-shadow: 0 8px 18px rgba(20,22,28,.12); }
        .uev-card__body { position: relative; flex: 1; display: flex; flex-direction: column; padding: 44px 24px 24px; }
        .uev-card__title { margin: 0 0 14px; font-size: 20px; line-height: 1.4; color: var(--uev-dark); display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; hyphens: auto; min-height: 56px; }
        /* time + place always on their own line each, so every card has the same rhythm */
        .uev-meta { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; margin-top: 0; }
        .uev-meta span { display: inline-flex; align-items: center; gap: 7px; max-width: 100%; overflow-wrap: anywhere; padding: 7px 13px; border-radius: 999px; background: #f6eef0; color: #444; font-size: 13px; }
        .uev-meta i { color: var(--uev-red); }

        @media (max-width: 991px) {
            .uev-feature__body { padding: 30px 24px 34px; }
            .uev-feature__title { font-size: 24px; }
            .uev-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 600px) {
            .uev-grid { grid-template-columns: minmax(0, 1fr); }
            .uev-count b { font-size: 24px; }
        }


        /* ==========================
           BOOKING BUTTON + MODAL
        ========================== */
        .uev-book-row { margin-top: 22px; display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
        .uev-book-row--card { margin-top: auto; padding-top: 18px; }
        .uev-book { display: inline-flex; align-items: center; gap: 9px; min-height: 46px; max-width: 100%; padding: 0 26px; border: 0; border-radius: 999px; background: var(--uev-red); color: #fff; font-size: 15px; font-weight: 700; cursor: pointer; transition: transform .25s, background .25s, box-shadow .25s; box-shadow: 0 10px 22px rgba(181,0,45,.28); }
        .uev-book:hover { transform: translateY(-2px); background: #8f0023; }
        .uev-book i { transition: transform .25s; }
        .uev-book:hover i { transform: translateX(4px); }
        .uev-book--gold { background: var(--uev-gold); color: #2b1d00; box-shadow: 0 10px 22px rgba(247,201,72,.3); }
        .uev-book--gold:hover { background: #ffd85c; }
        .uev-book.is-off { background: #9ca3af; color: #fff; box-shadow: none; cursor: default; pointer-events: none; }
        .uev-seats-left { font-size: 13.5px; font-weight: 600; color: var(--uev-red); }
        .uev-feature .uev-seats-left { color: var(--uev-gold); }
        .bkm-overlay { position: fixed; inset: 0; z-index: 99999; display: none; align-items: center; justify-content: center; padding: 18px; background: rgba(15,16,21,.62); backdrop-filter: blur(4px); -webkit-backdrop-filter: blur(4px); }
        .bkm-overlay.open { display: flex; }
        .bkm-box { position: relative; width: 100%; max-width: 520px; max-height: 92vh; overflow-y: auto; background: #fff; border-radius: 24px; box-shadow: 0 30px 80px rgba(0,0,0,.35); animation: bkmIn .28s ease; }
        @keyframes bkmIn { from { opacity: 0; transform: translateY(18px) scale(.97); } to { opacity: 1; transform: none; } }
        .bkm-head { padding: 28px 30px 22px; color: #fff; background: radial-gradient(circle at 90% 0%, #6a0f26, #1a0c12 70%); border-radius: 24px 24px 0 0; }
        .bkm-head h4 { margin: 0 0 6px; color: #fff; font-size: 24px; }
        .bkm-head p { margin: 0; color: rgba(255,255,255,.78); font-size: 14.5px; }
        .bkm-event { margin-top: 14px; padding: 8px 14px; border-radius: 12px; background: rgba(255,255,255,.1); font-size: 13.5px; line-height: 1.4; }
        .bkm-x { position: absolute; top: 14px; right: 16px; width: 36px; height: 36px; border: 0; border-radius: 50%; background: rgba(255,255,255,.16); color: #fff; font-size: 22px; line-height: 1; cursor: pointer; }
        .bkm-x:hover { background: rgba(255,255,255,.3); }
        .bkm-form { padding: 24px 30px 30px; display: grid; gap: 16px; }
        .bkm-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .bkm-field label { display: block; margin-bottom: 6px; font-size: 13px; font-weight: 600; color: #333; }
        .bkm-field input, .bkm-field select { width: 100%; height: 48px; padding: 0 14px; border: 1px solid #ddd; border-radius: 12px; background: #fff; font-size: 15px; outline: 0; transition: border-color .2s, box-shadow .2s; }
        .bkm-field input:focus, .bkm-field select:focus { border-color: #b5002d; box-shadow: 0 0 0 4px rgba(181,0,45,.12); }
        .bkm-field.err input, .bkm-field.err select { border-color: #e11d48; }
        .bkm-hp { position: absolute !important; left: -9999px !important; opacity: 0; height: 0; overflow: hidden; }
        .bkm-msg { display: none; padding: 11px 14px; border-radius: 12px; background: #fff1f2; color: #be123c; font-size: 14px; }
        .bkm-msg.show { display: block; }
        .bkm-submit { height: 52px; border: 0; border-radius: 999px; background: #b5002d; color: #fff; font-size: 16px; font-weight: 700; cursor: pointer; transition: background .2s, transform .2s; }
        .bkm-submit:hover { background: #8f0023; transform: translateY(-2px); }
        .bkm-submit[disabled] { opacity: .65; cursor: wait; transform: none; }
        .bkm-ok { display: none; padding: 34px 30px 32px; text-align: center; }
        .bkm-ok.show { display: block; }
        .bkm-tick { width: 76px; height: 76px; margin: 0 auto 16px; border-radius: 50%; background: #dcfce7; color: #16a34a; display: flex; align-items: center; justify-content: center; font-size: 36px; }
        .bkm-ok h4 { margin: 0 0 8px; font-size: 24px; }
        .bkm-ok p { margin: 0 0 18px; color: #555; }
        .bkm-code { display: inline-block; padding: 12px 26px; border: 2px dashed #b5002d; border-radius: 14px; background: #fff5f7; color: #b5002d; font-size: 28px; font-weight: 800; letter-spacing: 2px; }
        .bkm-ok .bkm-actions { margin-top: 20px; display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }
        .bkm-ok button { height: 46px; padding: 0 24px; border-radius: 999px; border: 1px solid #b5002d; background: #fff; color: #b5002d; font-weight: 700; cursor: pointer; }
        .bkm-ok button.solid { background: #b5002d; color: #fff; }
        @media (max-width: 520px) { .bkm-row { grid-template-columns: 1fr; } .bkm-head, .bkm-form { padding-left: 20px; padding-right: 20px; } }

        .coming-soon-wrapper {
    min-height: calc(100vh - 350px);
    display: flex;
    justify-content: center;
    align-items: center;
    text-align: center;
     background-image: url("assets/images/upcoming-bg.png");
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    padding: 80px 20px;
    position: relative;
}


.coming-soon-content {
    width: 100%;
}


.coming-soon-content h1 {
    font-size: 80px;
    font-weight: 700;
    color: #b0002a;
    margin-bottom: 20px;
}


.coming-soon-content p {
    font-size: 20px;
    color: #667085;
    margin-bottom: 35px;
}


.home-btn {
    display: inline-block;
    padding: 14px 40px;
    background: #b0002a;
    color: #fff;
    border-radius: 30px;
    text-decoration: none;
    transition: .3s;
}


.home-btn:hover {
    background: #111;
    color: #fff;
}
    </style>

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
    
    <!-- =========================
         BREADCRUMB AREA START (managed from admin: Breadcrumb Banner -> Upcoming Events)
    ========================== -->
    <?php bb_render($conn, 'upcoming-events', $uevFallback); ?>
    <!-- BREADCRUMB AREA END -->

    <?php if ($uevRows): ?>
    <!-- =========================
         UPCOMING EVENT LIST START
    ========================== -->
    <?php $uevRest = $uevRows; $uevFeat = array_shift($uevRest); ?>
    <div class="uev-wrap">
        <div class="container">

            <!-- Next (featured) event with live countdown -->
            <div class="uev-head"><span class="uev-tag"><?= htmlspecialchars($uevTx['next'], ENT_QUOTES, 'UTF-8'); ?></span></div>
            <article class="uev-feature">
                <div class="uev-feature__img" style="--uev-bg: url('<?= htmlspecialchars($uevFeat['image'], ENT_QUOTES, 'UTF-8'); ?>');">
                    <img src="<?= htmlspecialchars($uevFeat['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($uevFeat['title'], ENT_QUOTES, 'UTF-8'); ?>" />
                </div>
                <div class="uev-feature__body">
                    <span class="uev-tag"><?= htmlspecialchars(uev_left($uevFeat['event_date'], $uevLang), ENT_QUOTES, 'UTF-8'); ?></span>
                    <h2 class="uev-feature__title"><?= htmlspecialchars($uevFeat['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
                    <ul class="uev-info">
                        <li><i class="fal fa-calendar"></i><?= htmlspecialchars(uev_fmt_date($uevFeat['event_date'], $uevLang), ENT_QUOTES, 'UTF-8'); ?></li>
                        <li><i class="fa-sharp fa-thin fa-clock"></i><?= htmlspecialchars(uev_fmt_time($uevFeat['event_time'], $uevLang), ENT_QUOTES, 'UTF-8'); ?></li>
                        <li><i class="fa-sharp fa-thin fa-location-dot"></i><?= htmlspecialchars($uevFeat['location'], ENT_QUOTES, 'UTF-8'); ?></li>
                    </ul>
                    <div class="uev-count" id="uevCount" data-ts="<?= htmlspecialchars($uevFeat['event_date'] . 'T' . $uevFeat['event_time'], ENT_QUOTES, 'UTF-8'); ?>" data-lang="<?= $uevLang; ?>" data-live="<?= htmlspecialchars($uevTx['live'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div><b data-u="d">0</b><span><?= htmlspecialchars($uevTx['d'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                        <div><b data-u="h">0</b><span><?= htmlspecialchars($uevTx['h'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                        <div><b data-u="m">0</b><span><?= htmlspecialchars($uevTx['m'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                        <div><b data-u="s">0</b><span><?= htmlspecialchars($uevTx['s'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                    </div>
                    <?php [$fLeft, $fSold, $fMax] = uev_seats($uevFeat); ?>
                    <div class="uev-book-row">
                        <?php if ($fSold): ?>
                            <span class="uev-book uev-book--gold is-off"><?= htmlspecialchars($uevBk['sold'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php else: ?>
                            <button type="button" class="uev-book uev-book--gold" data-bkm-open data-id="<?= (int)$uevFeat['id']; ?>" data-title="<?= htmlspecialchars($uevFeat['title'], ENT_QUOTES, 'UTF-8'); ?>" data-when="<?= htmlspecialchars(uev_fmt_date($uevFeat['event_date'], $uevLang) . ' · ' . uev_fmt_time($uevFeat['event_time'], $uevLang), ENT_QUOTES, 'UTF-8'); ?>" data-max="<?= (int)$fMax; ?>"><?= htmlspecialchars($uevBk['book'], ENT_QUOTES, 'UTF-8'); ?> <i class="fa-regular fa-arrow-right"></i></button>
                            <?php if ($fLeft !== null && $fLeft <= 10): ?><span class="uev-seats-left"><?= htmlspecialchars(sprintf($uevBk['left'], uev_digits((string)$fLeft, $uevLang)), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </article>

            <?php if ($uevRest): ?>
            <!-- Other upcoming events -->
            <div class="uev-head"><h3><?= htmlspecialchars($uevTx['more'], ENT_QUOTES, 'UTF-8'); ?></h3></div>
            <div class="uev-grid">
                <?php foreach ($uevRest as $ev): ?>
                <article class="uev-card">
                    <div class="uev-card__img">
                        <img src="<?= htmlspecialchars($ev['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($ev['title'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy" />
                    </div>
                    <div class="uev-stamp"><b><?= uev_digits(date('d', strtotime($ev['event_date'])), $uevLang); ?></b><small><?= htmlspecialchars(uev_mon($ev['event_date'], $uevLang), ENT_QUOTES, 'UTF-8'); ?></small></div>
                    <span class="uev-chip"><?= htmlspecialchars(uev_left($ev['event_date'], $uevLang), ENT_QUOTES, 'UTF-8'); ?></span>
                    <div class="uev-card__body">
                        <h4 class="uev-card__title"><?= htmlspecialchars($ev['title'], ENT_QUOTES, 'UTF-8'); ?></h4>
                        <div class="uev-meta">
                            <span><i class="fa-sharp fa-thin fa-clock"></i><?= htmlspecialchars(uev_fmt_time($ev['event_time'], $uevLang), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span><i class="fa-sharp fa-thin fa-location-dot"></i><?= htmlspecialchars($ev['location'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <?php [$cLeft, $cSold, $cMax] = uev_seats($ev); ?>
                        <div class="uev-book-row uev-book-row--card">
                            <?php if ($cSold): ?>
                                <span class="uev-book is-off"><?= htmlspecialchars($uevBk['sold'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php else: ?>
                                <button type="button" class="uev-book" data-bkm-open data-id="<?= (int)$ev['id']; ?>" data-title="<?= htmlspecialchars($ev['title'], ENT_QUOTES, 'UTF-8'); ?>" data-when="<?= htmlspecialchars(uev_fmt_date($ev['event_date'], $uevLang) . ' · ' . uev_fmt_time($ev['event_time'], $uevLang), ENT_QUOTES, 'UTF-8'); ?>" data-max="<?= (int)$cMax; ?>"><?= htmlspecialchars($uevBk['book'], ENT_QUOTES, 'UTF-8'); ?> <i class="fa-regular fa-arrow-right"></i></button>
                                <?php if ($cLeft !== null && $cLeft <= 10): ?><span class="uev-seats-left"><?= htmlspecialchars(sprintf($uevBk['left'], uev_digits((string)$cLeft, $uevLang)), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

        </div>
    </div>
    <script>
    (function () {
        var box = document.getElementById('uevCount');
        if (!box) return;
        var target = new Date(box.getAttribute('data-ts')).getTime();
        var bn = box.getAttribute('data-lang') === 'bn';
        var map = {'0':'০','1':'১','2':'২','3':'৩','4':'৪','5':'৫','6':'৬','7':'৭','8':'৮','9':'৯'};
        function fmt(n, pad) {
            var t = String(n); if (pad && t.length < 2) t = '0' + t;
            return bn ? t.replace(/[0-9]/g, function (d) { return map[d]; }) : t;
        }
        function set(u, v, pad) { var e = box.querySelector('[data-u="' + u + '"]'); if (e) e.textContent = fmt(v, pad); }
        function tick() {
            var diff = Math.max(0, Math.floor((target - Date.now()) / 1000));
            set('d', Math.floor(diff / 86400), false);
            set('h', Math.floor(diff % 86400 / 3600), true);
            set('m', Math.floor(diff % 3600 / 60), true);
            set('s', diff % 60, true);
        }
        tick(); setInterval(tick, 1000);
        /* when the countdown ends, reload once so the event moves to the Events page */
        var rk = 'uevReloaded_' + box.getAttribute('data-ts');
        var chk = setInterval(function () {
            if (target - Date.now() > 0) return;
            clearInterval(chk);
            try { if (sessionStorage.getItem(rk)) return; sessionStorage.setItem(rk, '1'); } catch (e) { return; }
            setTimeout(function () { location.reload(); }, 1500);
        }, 1000);
    })();
    </script>
    <!-- UPCOMING EVENT LIST END -->

    <!-- BOOKING MODAL (shared for every upcoming event) -->
    <div class="bkm-overlay" id="bkmOverlay" aria-hidden="true">
        <div class="bkm-box" role="dialog" aria-modal="true" aria-labelledby="bkmTitle">
            <div class="bkm-head">
                <button type="button" class="bkm-x" data-bkm-close aria-label="<?= htmlspecialchars($uevBk['cancel'], ENT_QUOTES, 'UTF-8'); ?>">&times;</button>
                <h4 id="bkmTitle"><?= htmlspecialchars($uevBk['title'], ENT_QUOTES, 'UTF-8'); ?></h4>
                <p><?= htmlspecialchars($uevBk['sub'], ENT_QUOTES, 'UTF-8'); ?></p>
                <div class="bkm-event"><strong id="bkmEvTitle"></strong><br><span id="bkmEvWhen"></span></div>
            </div>
            <form class="bkm-form" id="bkmForm" novalidate autocomplete="on">
                <input type="hidden" name="event_id" id="bkmEventId" value="0">
                <input type="hidden" name="type" value="upcoming">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['ev_book_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="lang" value="<?= $uevLang; ?>">
                <div class="bkm-hp" aria-hidden="true"><label>Leave empty<input type="text" name="nx_hp_trap" tabindex="-1" autocomplete="new-password" data-lpignore="true" data-1p-ignore></label></div>
                <div class="bkm-field"><label for="bkName"><?= htmlspecialchars($uevBk['name'], ENT_QUOTES, 'UTF-8'); ?></label><input type="text" id="bkName" name="name" maxlength="120" required autocomplete="name"></div>
                <div class="bkm-row">
                    <div class="bkm-field"><label for="bkEmail"><?= htmlspecialchars($uevBk['email'], ENT_QUOTES, 'UTF-8'); ?></label><input type="email" id="bkEmail" name="email" maxlength="160" required autocomplete="email"></div>
                    <div class="bkm-field"><label for="bkPhone"><?= htmlspecialchars($uevBk['phone'], ENT_QUOTES, 'UTF-8'); ?></label><input type="tel" id="bkPhone" name="phone" maxlength="25" required autocomplete="tel"></div>
                </div>
                <div class="bkm-row">
                    <div class="bkm-field"><label for="bkSid"><?= htmlspecialchars($uevBk['sid'], ENT_QUOTES, 'UTF-8'); ?></label><input type="text" id="bkSid" name="student_id" maxlength="40"></div>
                    <div class="bkm-field"><label for="bkSeats"><?= htmlspecialchars($uevBk['seats'], ENT_QUOTES, 'UTF-8'); ?></label><select id="bkSeats" name="seats"></select></div>
                </div>
                <div class="bkm-msg" id="bkmMsg" role="alert"></div>
                <button type="submit" class="bkm-submit" id="bkmSubmit"><?= htmlspecialchars($uevBk['submit'], ENT_QUOTES, 'UTF-8'); ?></button>
            </form>
            <div class="bkm-ok" id="bkmOk">
                <div class="bkm-tick"><i class="fa-solid fa-check"></i></div>
                <h4><?= htmlspecialchars($uevBk['ok'], ENT_QUOTES, 'UTF-8'); ?></h4>
                <p><?= htmlspecialchars($uevBk['okmsg'], ENT_QUOTES, 'UTF-8'); ?></p>
                <div class="bkm-code" id="bkmCode">NX-00000</div>
                <div class="bkm-actions">
                    <button type="button" id="bkmCopy"><?= htmlspecialchars($uevBk['copy'], ENT_QUOTES, 'UTF-8'); ?></button>
                    <button type="button" class="solid" data-bkm-close><?= htmlspecialchars($uevBk['done'], ENT_QUOTES, 'UTF-8'); ?></button>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        var T = <?= json_encode(['wait' => $uevBk['wait'], 'submit' => $uevBk['submit'], 'copied' => $uevBk['copied'], 'copy' => $uevBk['copy'], 'net' => $uevBk['net'], 'sold' => $uevBk['sold']], JSON_UNESCAPED_UNICODE); ?>;
        var BN = <?= $uevLang === 'bn' ? 'true' : 'false'; ?>;
        var ov = document.getElementById('bkmOverlay'), form = document.getElementById('bkmForm');
        var msg = document.getElementById('bkmMsg'), btn = document.getElementById('bkmSubmit');
        var ok = document.getElementById('bkmOk'), codeEl = document.getElementById('bkmCode');
        var seatSel = document.getElementById('bkSeats'), current = null;
        function digits(n) { n = String(n); return BN ? n.replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'.charAt(d); }) : n; }
        function open(trigger) {
            current = trigger;
            document.getElementById('bkmEventId').value = trigger.getAttribute('data-id');
            document.getElementById('bkmEvTitle').textContent = trigger.getAttribute('data-title');
            document.getElementById('bkmEvWhen').textContent = trigger.getAttribute('data-when');
            var max = parseInt(trigger.getAttribute('data-max'), 10) || 5;
            seatSel.innerHTML = '';
            for (var i = 1; i <= max; i++) { var o = document.createElement('option'); o.value = i; o.textContent = digits(i); seatSel.appendChild(o); }
            form.reset(); form.style.display = ''; ok.classList.remove('show'); msg.classList.remove('show');
            btn.disabled = false; btn.textContent = T.submit;
            ov.classList.add('open'); ov.setAttribute('aria-hidden', 'false'); document.body.style.overflow = 'hidden';
            setTimeout(function () { var f = document.getElementById('bkName'); if (f) f.focus(); }, 80);
        }
        function close() { ov.classList.remove('open'); ov.setAttribute('aria-hidden', 'true'); document.body.style.overflow = ''; }
        document.querySelectorAll('[data-bkm-open]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); open(b); }); });
        document.querySelectorAll('[data-bkm-close]').forEach(function (b) { b.addEventListener('click', close); });
        ov.addEventListener('mousedown', function (e) { if (e.target === ov) close(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && ov.classList.contains('open')) close(); });
        function showMsg(t, field) {
            msg.textContent = t; msg.classList.add('show');
            form.querySelectorAll('.bkm-field').forEach(function (f) { f.classList.remove('err'); });
            if (field) { var el = form.querySelector('[name="' + field + '"]'); if (el && el.parentNode) { el.parentNode.classList.add('err'); el.focus(); } }
        }
        function markSold(b) { if (!b) return; var s = document.createElement('span'); s.className = b.className + ' is-off'; s.textContent = T.sold; b.parentNode.replaceChild(s, b); }
        form.addEventListener('submit', function (e) {
            e.preventDefault(); msg.classList.remove('show');
            btn.disabled = true; btn.textContent = T.wait;
            fetch('event-book.php', { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    btn.disabled = false; btn.textContent = T.submit;
                    if (!d.ok) { if (d.debug) { console.error('Booking error:', d.debug); } showMsg(d.message || T.net, d.field); if (d.soldout) { markSold(current); } return; }
                    form.style.display = 'none'; ok.classList.add('show'); codeEl.textContent = d.code;
                    if (d.soldout) { markSold(current); }
                    else if (current && typeof d.left === 'number') { current.setAttribute('data-max', Math.max(1, Math.min(5, d.left))); }
                })
                .catch(function () { btn.disabled = false; btn.textContent = T.submit; showMsg(T.net); });
        });
        document.getElementById('bkmCopy').addEventListener('click', function () {
            var t = codeEl.textContent, self = this;
            function done() { self.textContent = T.copied; setTimeout(function () { self.textContent = T.copy; }, 1600); }
            if (navigator.clipboard) { navigator.clipboard.writeText(t).then(done, done); } else { done(); }
        });
    })();
    </script>
    <?php else: ?>
    <!--Coming Soon Start (shown only when no upcoming event is published)-->
    <div class="coming-soon-wrapper">
        <div class="coming-soon-content">
            <h1><?= $lang['coming_soon']; ?></h1>
            <p style="text-align: center;">
               <?= $lang['coming_soon_text']; ?>
            </p>
            <a href="index.php" class="home-btn">
                <?= $lang['back_home']; ?>
            </a>
        </div>
    </div>
    <!--Coming Soon End-->
    <?php endif; ?>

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
    <div id="anywhere-home" class="">
    </div>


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

</body>

</html>