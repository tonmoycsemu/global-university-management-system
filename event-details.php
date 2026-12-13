<?php
include("admin/config.php");
include("includes/language.php");

/* EVENT DETAILS (DB driven : 5 language) */
$evLang = $_SESSION['lang'] ?? 'en';
if (!in_array($evLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $evLang = 'en';
}

$evDb = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) {
        $evDb = $$__v;
        break;
    }
}
if (!$evDb) {
    header('Location: event.php');
    exit;
}
$evDb->set_charset('utf8mb4');

function ev_h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function ev_pick($row, $base, $lang)
{ // selected language, English fallback
    $v = isset($row[$base . '_' . $lang]) ? trim((string)$row[$base . '_' . $lang]) : '';
    return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
}

function ev_safe_url($u)
{
    return preg_match('#^https?://#i', (string)$u) ? (string)$u : '';
}

function ev_digits($s, $lang)
{
    return $lang === 'bn'
        ? strtr($s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'])
        : $s;
}

function ev_fmt_date($date, $lang)
{
    $months = [
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        'bn' => ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'],
        'fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
        'es' => ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
        'ru' => ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'],
    ];
    $t = strtotime($date);
    $d = date('j', $t);
    $y = date('Y', $t);
    $m = $months[$lang][(int)date('n', $t) - 1];

    switch ($lang) {
        case 'en':
            $s = "$m $d, $y";
            break;
        case 'es':
            $s = "$d de $m de $y";
            break;
        default:
            $s = "$d $m $y";
    }
    return ev_digits($s, $lang);
}

function ev_fmt_time($time, $lang)
{
    $t = strtotime($time);
    if ($lang === 'en') {
        return date('g:i a', $t);
    }
    if ($lang === 'bn') {
        return ev_digits(date('g:i', $t), 'bn') . ' ' . (date('a', $t) === 'am' ? 'পূর্বাহ্ণ' : 'অপরাহ্ণ');
    }
    return date('H:i', $t);
}

$evId = (int)($_GET['id'] ?? 0);
$ev = $det = null;
$evFeatures = $evSpeakers = $evRelated = [];
$L = [];

try {
    $st = $evDb->prepare("SELECT * FROM web_events WHERE id = ? AND status = 1");
    $st->bind_param('i', $evId);
    $st->execute();
    $ev = $st->get_result()->fetch_assoc();
    $st->close();

    if ($ev) {
        $st = $evDb->prepare("SELECT * FROM web_event_details WHERE event_id = ?");
        $st->bind_param('i', $evId);
        $st->execute();
        $det = $st->get_result()->fetch_assoc() ?: [];
        $st->close();

        $st = $evDb->prepare("SELECT * FROM web_event_features WHERE event_id = ? AND status = 1 ORDER BY sort_order, id");
        $st->bind_param('i', $evId);
        $st->execute();
        $evFeatures = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();

        $st = $evDb->prepare("SELECT * FROM web_event_speakers WHERE event_id = ? AND status = 1 ORDER BY sort_order, id");
        $st->bind_param('i', $evId);
        $st->execute();
        $evSpeakers = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();

        // related : next 3 events after this one (wraps around)
        $so = (int)$ev['sort_order'];
        $st = $evDb->prepare("SELECT id, image, event_date, event_time,
                    COALESCE(NULLIF(title_{$evLang}, ''), title_en)       AS title,
                    COALESCE(NULLIF(location_{$evLang}, ''), location_en) AS location
                FROM web_events WHERE status = 1 AND id <> ?
                ORDER BY CASE WHEN sort_order > ? OR (sort_order = ? AND id > ?) THEN 0 ELSE 1 END, sort_order, id
                LIMIT 3");
        $st->bind_param('iiii', $evId, $so, $so, $evId);
        $st->execute();
        $evRelated = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();

        $r = $evDb->query("SELECT * FROM web_event_labels");
        while ($x = $r->fetch_assoc()) {
            $L[$x['label_key']] = $x;
        }
    }
} catch (Throwable $e) {
    $ev = null; // tables missing / DB error -> back to the list
}

if (!$ev) {
    header('Location: event.php');
    exit;
}

/* breadcrumb banner image */
$evBanner = 'assets/images/banner/breadcrumb.jpg';
try {
    if ($r = $evDb->query("SELECT image FROM web_event_banners WHERE page_key = 'details' LIMIT 1")) {
        $x = $r->fetch_assoc();
        if ($x && $x['image'] !== '' && strpos($x['image'], '..') === false && is_file(__DIR__ . '/' . $x['image'])) {
            $evBanner = $x['image'];
        }
    }
} catch (Throwable $e) {
}

/* short month + View details */
$evMons = [
    'en' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
    'bn' => ['জানু', 'ফেব্রু', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টে', 'অক্টো', 'নভে', 'ডিসে'],
    'fr' => ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'],
    'es' => ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'],
    'ru' => ['янв', 'фев', 'мар', 'апр', 'май', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'],
][$evLang];

$evViewTxt = [
    'en' => 'View details',
    'bn' => 'বিস্তারিত দেখুন',
    'fr' => 'Voir les détails',
    'es' => 'Ver detalles',
    'ru' => 'Подробнее'
][$evLang];

function ev_l($key)
{
    global $L, $evLang;
    if (!isset($L[$key])) {
        return $key;
    }
    $v = trim((string)$L[$key]['label_' . $evLang]);
    return $v !== '' ? $v : (string)$L[$key]['label_en'];
}

$evTitle    = ev_pick($ev, 'title', $evLang);
$evLocation = ev_pick($ev, 'location', $evLang);
$evImage    = (!empty($det['image'])) ? $det['image'] : $ev['image'];
$evAbout    = ev_pick($det, 'about', $evLang);
$evVenue    = ev_pick($det, 'venue', $evLang);
$evAddress  = ev_pick($det, 'address', $evLang);
$evStart    = date('Y-m-d\TH:i:s', strtotime($ev['event_date'] . ' ' . $ev['event_time']));
$evCrumb    = mb_strimwidth($evTitle, 0, 60, '…', 'UTF-8');
$evMap      = (!empty($det['map_embed']) && strpos($det['map_embed'], 'https://www.google.com/maps/embed?') === 0) ? $det['map_embed'] : '';
$evWeb      = trim((string)($det['website'] ?? ''));
$evWebHref  = $evWeb === '' ? '' : (preg_match('#^https?://#i', $evWeb) ? $evWeb : 'https://' . $evWeb);
$evSocial   = [
    'fa-facebook'  => ev_safe_url($det['facebook']  ?? ''),
    'fa-instagram' => ev_safe_url($det['instagram'] ?? ''),
    'fa-linkedin'  => ev_safe_url($det['linkedin']  ?? ''),
    'fa-pinterest' => ev_safe_url($det['pinterest'] ?? ''),
    'fa-youtube'   => ev_safe_url($det['youtube']   ?? ''),
];
$evBook     = trim((string)($det['book_url'] ?? ''));
$evBookHref = ($evBook !== '' && (preg_match('#^https?://#i', $evBook) || preg_match('#^[A-Za-z0-9_\-./?=&\#]+$#', $evBook))) ? $evBook : 'javascript:void(0);';

/* ---- booking (modal form -> event-book.php) ---- */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['ev_book_csrf'])) {
    $_SESSION['ev_book_csrf'] = bin2hex(random_bytes(16));
}

$evExternalBook = preg_match('#^https?://#i', $evBook) ? $evBook : '';
$evTotal        = (int)($det['total_slots'] ?? 0);
$evBooked       = (int)($det['booked_slots'] ?? 0);
$evLeft         = $evTotal > 0 ? max(0, $evTotal - $evBooked) : null;
$evSold         = ($evTotal > 0 && $evLeft <= 0);

/* event already started */
$evEnded = false;
try {
    $st = $evDb->prepare("SELECT (TIMESTAMP(event_date, event_time) <= NOW()) FROM web_events WHERE id = ?");
    $st->bind_param('i', $evId);
    $st->execute();
    $st->bind_result($__past);
    $st->fetch();
    $st->close();
    $evEnded = ((int)$__past === 1);
} catch (Throwable $e) {
    $evEnded = false;
}

$evMaxSeat = $evLeft === null ? 5 : max(1, min(5, $evLeft));
$evBk      = [
    'en' => [
        'title'  => 'Book your seat',
        'sub'    => 'Fill in your details. No account needed.',
        'name'   => 'Full name',
        'email'  => 'Email address',
        'phone'  => 'Phone number',
        'sid'    => 'Student ID (optional)',
        'seats'  => 'Seats',
        'submit' => 'Confirm booking',
        'cancel' => 'Close',
        'closed' => 'Booking closed',
        'sold'   => 'Sold out',
        'left'   => '%s seats left',
        'ok'     => 'Booking received!',
        'okmsg'  => 'Your seat is reserved. Please keep your booking code and show it at the entrance.',
        'code'   => 'Your booking code',
        'copy'   => 'Copy code',
        'copied' => 'Copied',
        'wait'   => 'Please wait...',
        'done'   => 'Done',
        'net'    => 'Network error. Please try again.'
    ],
    'bn' => [
        'title'  => 'আপনার আসন বুক করুন',
        'sub'    => 'নিচের তথ্য দিন। কোনো অ্যাকাউন্ট লাগবে না।',
        'name'   => 'পূর্ণ নাম',
        'email'  => 'ইমেইল ঠিকানা',
        'phone'  => 'ফোন নম্বর',
        'sid'    => 'স্টুডেন্ট আইডি (ঐচ্ছিক)',
        'seats'  => 'আসন সংখ্যা',
        'submit' => 'বুকিং নিশ্চিত করুন',
        'cancel' => 'বন্ধ করুন',
        'closed' => 'বুকিং বন্ধ',
        'sold'   => 'আসন শেষ',
        'left'   => '%sটি আসন বাকি',
        'ok'     => 'বুকিং গ্রহণ করা হয়েছে!',
        'okmsg'  => 'আপনার আসন সংরক্ষিত হয়েছে। বুকিং কোডটি সংরক্ষণ করুন এবং প্রবেশের সময় দেখান।',
        'code'   => 'আপনার বুকিং কোড',
        'copy'   => 'কোড কপি করুন',
        'copied' => 'কপি হয়েছে',
        'wait'   => 'অপেক্ষা করুন...',
        'done'   => 'ঠিক আছে',
        'net'    => 'নেটওয়ার্ক সমস্যা। আবার চেষ্টা করুন।'
    ],
    'fr' => [
        'title'  => 'Réservez votre place',
        'sub'    => 'Renseignez vos informations. Aucun compte requis.',
        'name'   => 'Nom complet',
        'email'  => 'Adresse e-mail',
        'phone'  => 'Numéro de téléphone',
        'sid'    => "Numéro d'étudiant (facultatif)",
        'seats'  => 'Places',
        'submit' => 'Confirmer la réservation',
        'cancel' => 'Fermer',
        'closed' => 'Réservations closes',
        'sold'   => 'Complet',
        'left'   => '%s places restantes',
        'ok'     => 'Réservation reçue !',
        'okmsg'  => "Votre place est réservée. Conservez votre code et présentez-le à l'entrée.",
        'code'   => 'Votre code de réservation',
        'copy'   => 'Copier le code',
        'copied' => 'Copié',
        'wait'   => 'Veuillez patienter...',
        'done'   => 'Terminé',
        'net'    => 'Erreur réseau. Veuillez réessayer.'
    ],
    'es' => [
        'title'  => 'Reserva tu plaza',
        'sub'    => 'Completa tus datos. No necesitas cuenta.',
        'name'   => 'Nombre completo',
        'email'  => 'Correo electrónico',
        'phone'  => 'Número de teléfono',
        'sid'    => 'ID de estudiante (opcional)',
        'seats'  => 'Plazas',
        'submit' => 'Confirmar reserva',
        'cancel' => 'Cerrar',
        'closed' => 'Reservas cerradas',
        'sold'   => 'Agotado',
        'left'   => 'Quedan %s plazas',
        'ok'     => '¡Reserva recibida!',
        'okmsg'  => 'Tu plaza está reservada. Guarda tu código y preséntalo en la entrada.',
        'code'   => 'Tu código de reserva',
        'copy'   => 'Copiar código',
        'copied' => 'Copiado',
        'wait'   => 'Espera...',
        'done'   => 'Listo',
        'net'    => 'Error de red. Inténtalo de nuevo.'
    ],
    'ru' => [
        'title'  => 'Забронируйте место',
        'sub'    => 'Заполните данные. Аккаунт не нужен.',
        'name'   => 'Полное имя',
        'email'  => 'Электронная почта',
        'phone'  => 'Номер телефона',
        'sid'    => 'Студенческий ID (необязательно)',
        'seats'  => 'Места',
        'submit' => 'Подтвердить бронь',
        'cancel' => 'Закрыть',
        'closed' => 'Бронирование закрыто',
        'sold'   => 'Мест нет',
        'left'   => 'Осталось мест: %s',
        'ok'     => 'Бронь принята!',
        'okmsg'  => 'Ваше место забронировано. Сохраните код и покажите его на входе.',
        'code'   => 'Ваш код брони',
        'copy'   => 'Скопировать код',
        'copied' => 'Скопировано',
        'wait'   => 'Подождите...',
        'done'   => 'Готово',
        'net'    => 'Ошибка сети. Повторите попытку.'
    ],
][$evLang];
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <!-- Meta -->
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Nexora University | <?= ev_h($evCrumb); ?></title>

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

        /* =========================
           EVENT DETAILS FIX
           put at end of style.css
        ========================= */

        /* info row spacing */
        .rts-event-details .event-sidebar .event-information .single-info .info-repeat {
          display: flex;
          align-items: center;
          justify-content: space-between;
          gap: 18px;
          padding: 22px 0;
        }

        .rts-event-details .event-sidebar .event-information .single-info .info-repeat:not(:last-child) {
          border-bottom: 1px solid #eee;
          margin-bottom: 0;
        }

        /* left side */
        .rts-event-details .event-sidebar .event-information .single-info .info-repeat .left-side {
          display: flex;
          align-items: center;
          gap: 16px;
          flex: 1;
          min-width: 0;
        }

        /* ONLY first span = icon circle */
        .rts-event-details .event-sidebar .event-information .single-info .info-repeat .left-side span:first-child {
          width: 58px;
          height: 58px;
          min-width: 58px;
          border: 1px solid var(--rt-primary-2);
          border-radius: 50%;
          display: inline-flex;
          align-items: center;
          justify-content: center;
          background: transparent;
        }

        /* icon */
        .rts-event-details .event-sidebar .event-information .single-info .info-repeat .left-side span:first-child i {
          font-size: 22px;
          color: var(--rt-primary-1);
          line-height: 1;
        }

        /* second span = normal text label */
        .rts-event-details .event-sidebar .event-information .single-info .info-repeat .left-side span:last-child {
          width: auto;
          height: auto;
          min-width: unset;
          border: 0;
          border-radius: 0;
          display: inline-block;
          background: transparent;
          font-size: 18px;
          line-height: 1.4;
          color: var(--rt-body);
          white-space: normal;
        }

        /* right side value */
        .rts-event-details .event-sidebar .event-information .single-info .info-repeat .right-side {
          margin-left: auto;
          text-align: right;
          flex-shrink: 0;
        }

        .rts-event-details .event-sidebar .event-information .single-info .info-repeat .right-side .desc {
          font-size: 20px;
          line-height: 1.4;
          font-weight: 500;
          color: #4b5563;
        }

        .rts-event-details .event-sidebar .event-information .single-info .info-repeat .right-side .desc.price {
          font-size: 28px;
          font-weight: 700;
          color: var(--rt-secondary);
        }

        /* button */
        .rts-event-details .event-sidebar .event-information .book-button .rts-theme-btn {
          width: 100%;
          max-width: 100%;
          margin-top: 30px;
          min-height: 58px;
          display: inline-flex;
          align-items: center;
          justify-content: center;
          transform: none !important;
        }

        .rts-event-details .event-sidebar .event-information .book-button .rts-theme-btn * {
          transform: none !important;
        }

        /* countdown wrapper */
        .rts-event-details .event-sidebar .event-information .event-count-down {
          margin-top: 32px;
          display: grid;
          grid-template-columns: repeat(4, 1fr);
          gap: 14px;
          align-items: stretch;
          justify-content: stretch;
        }

        /* FIX oval issue */
        .rts-event-details .event-sidebar .event-information .event-count-down .count-item {
          width: 100%;
          aspect-ratio: 1 / 1;
          min-width: 0;
          height: auto;
          border-radius: 50%;
          border: 1px solid var(--rt-primary-2);
          display: flex;
          align-items: center;
          justify-content: center;
          padding: 8px;
        }

        /* remove default p margin */
        .rts-event-details .event-sidebar .event-information .event-count-down .count-item p {
          margin: 0;
          text-align: center;
          font-size: 13px;
          color: var(--rt-primary);
          text-transform: capitalize;
          line-height: 1.1;
        }

        /* number */
        .rts-event-details .event-sidebar .event-information .event-count-down .count-item p span:first-child {
          display: block;
          font-size: 24px;
          font-weight: 700;
          color: var(--rt-primary);
          font-family: var(--font-primary);
          margin-bottom: 4px;
          line-height: 1;
        }

        /* label */
        .rts-event-details .event-sidebar .event-information .event-count-down .count-item p span:last-child {
          display: block;
          font-size: 14px;
          font-weight: 500;
          color: var(--rt-primary);
          line-height: 1.1;
          margin: 0;
        }

        /* responsive */
        @media (max-width: 991px) {
          .rts-event-details .event-sidebar .event-information .event-count-down {
            grid-template-columns: repeat(2, 1fr);
          }
        }

        @media (max-width: 575px) {
          .rts-event-details .event-sidebar .event-information {
            padding: 24px 18px;
          }

          .rts-event-details .event-sidebar .event-information .single-info .info-repeat {
            gap: 12px;
            padding: 18px 0;
          }

          .rts-event-details .event-sidebar .event-information .single-info .info-repeat .left-side span:first-child {
            width: 48px;
            height: 48px;
            min-width: 48px;
          }

          .rts-event-details .event-sidebar .event-information .single-info .info-repeat .left-side span:last-child {
            font-size: 16px;
          }

          .rts-event-details .event-sidebar .event-information .single-info .info-repeat .right-side .desc {
            font-size: 17px;
          }

          .rts-event-details .event-sidebar .event-information .single-info .info-repeat .right-side .desc.price {
            font-size: 22px;
          }
        }

            /* ==========================
           EVENT CARD EQUAL HEIGHT FIX
        ========================== */

        .rts-event .row {
            align-items: stretch;
        }

        .rts-event .col-lg-4 {
            display: flex;
        }

        .single-event {
            width: 100%;
            height: 100%;
        }

        .single-event__content {
            height: 100%;
            display: flex;
            flex-direction: column;
        }


        /* Image same size */

        .event__thumb {
            height: 260px;
            overflow: hidden;
        }

        .event__thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }


        /* Content area */

        .event__meta {
            flex: 1;
            display: flex;
            flex-direction: column;
        }


        /* Title same height */

        .event__title {
            min-height: 85px;
        }


        /* Location always bottom */

        .event-place {
            margin-top: auto;
            min-height: 40px;
            display: flex;
            align-items: center;
        }


        /* Mobile */

        @media(max-width:768px){

            .event__thumb {
                height: 220px;
            }

            .event__title {
                min-height: auto;
            }

        }

        .single-feature {
            position: relative !important;
            padding-left: 35px !important;
            margin-bottom: 30px !important;
        }

        .single-feature::before {
            content: "➜" !important;
            position: absolute !important;
            left: 0 !important;
            top: 0 !important;
            color: #b0002a !important;
            font-size: 18px !important;
            display: block !important;
        }

        .feature-heading {
            display: block !important;
            margin-bottom: 10px !important;
            font-size: 18px !important;
            font-weight: 600 !important;
        }

        .feature-description {
            margin: 0 !important;
            line-height: 1.8 !important;
        }

        .single-feature {
            padding-left: 32px;
            margin-bottom: 25px;
        }

        /* ==========================
           EVENT DETAILS - NEW LOOK
        ========================== */
        :root {
          --evc-red: #b5002d;
          --evc-dark: #14161c;
        }

        .rts-event-details .event-details__content--thumb {
          margin-bottom: 36px;
        }

        .rts-event-details .event-details__content--thumb img {
          width: 100%;
          height: auto !important;
          aspect-ratio: 3 / 2;
          object-fit: cover;
          border-radius: 24px;
          box-shadow: 0 24px 55px rgba(20, 22, 28, .22);
          display: block;
        }

        .rts-event-details .event-details__content--text .description {
          line-height: 1.85;
        }

        .rts-event-details .event-details__content--feature {
          display: grid;
          gap: 18px;
          margin-top: 34px;
        }

        .rts-event-details .single-feature {
          background: #fff;
          border: 1px solid #f0e3e6;
          border-left: 5px solid var(--evc-red);
          border-radius: 16px;
          padding: 22px 26px;
          box-shadow: 0 10px 28px rgba(20, 22, 28, .07);
          margin: 0 !important;
        }

        .rts-event-details .single-feature::before {
          display: none !important;
        }

        .rts-event-details .feature-heading {
          color: var(--evc-dark);
          font-weight: 700;
          margin-bottom: 8px;
        }

        .rts-event-details .event-sidebar .event-information {
          background: #fff;
          border: 1px solid #f0e3e6 !important;
          border-radius: 24px;
          box-shadow: 0 18px 46px rgba(20, 22, 28, .12);
          overflow: hidden;
        }

        .rts-event-details .event-sidebar .event-information .event-count-down .count-item {
          background: linear-gradient(160deg, #4a0a1a, #14161c);
          border-radius: 16px;
          border: 0;
        }

        .rts-event-details .event-sidebar .event-information .event-count-down .count-item p,
        .rts-event-details .event-sidebar .event-information .event-count-down .count-item p span {
          color: #fff !important;
        }

        .rts-event-details .event-sidebar .event-information .book-button .rts-theme-btn {
          border-radius: 999px;
        }

        /* related events = same poster cards as event.php */
        .evc-grid {
          display: grid;
          grid-template-columns: repeat(3, 1fr);
          gap: 40px 30px;
        }

        .evc-card {
          position: relative;
          display: flex;
          flex-direction: column;
          border-radius: 22px;
          background: #fff;
          box-shadow: 0 12px 34px rgba(20, 22, 28, .10);
          transition: transform .35s ease, box-shadow .35s ease;
        }

        .evc-card:hover {
          transform: translateY(-8px);
          box-shadow: 0 26px 50px rgba(181, 0, 45, .20);
        }

        .evc-img {
          display: block;
          position: relative;
          aspect-ratio: 3 / 2;
          border-radius: 22px 22px 0 0;
          overflow: hidden;
          background: #1a0c12;
        }

        .evc-img img {
          width: 100%;
          height: 100%;
          object-fit: cover;
          display: block;
          transition: transform .6s ease;
        }

        .evc-card:hover .evc-img img {
          transform: scale(1.06);
        }

        .evc-stamp {
          position: absolute;
          z-index: 2;
          left: 22px;
          top: 0;
          transform: translateY(-50%);
          width: 64px;
          padding: 9px 0 8px;
          border-radius: 16px;
          background: var(--evc-red);
          color: #fff;
          text-align: center;
          line-height: 1;
          box-shadow: 0 10px 22px rgba(181, 0, 45, .35);
        }

        .evc-stamp b {
          display: block;
          font-size: 25px;
        }

        .evc-stamp small {
          display: block;
          margin-top: 4px;
          font-size: 11px;
          font-weight: 700;
          text-transform: uppercase;
          opacity: .92;
        }

        .evc-year {
          position: absolute;
          z-index: 2;
          right: 20px;
          top: 0;
          transform: translateY(-50%);
          padding: 7px 15px;
          border-radius: 999px;
          background: #fff;
          color: var(--evc-red);
          border: 1px solid rgba(181, 0, 45, .25);
          font-size: 13px;
          font-weight: 700;
          box-shadow: 0 8px 18px rgba(20, 22, 28, .12);
        }

        .evc-body {
          flex: 1;
          display: flex;
          flex-direction: column;
          padding: 46px 24px 24px;
        }

        .evc-title {
          margin: 0 0 16px;
          font-size: 20px;
          line-height: 1.4;
          min-height: 84px;
        }

        .evc-title a {
          color: var(--evc-dark);
          display: -webkit-box;
          -webkit-line-clamp: 3;
          -webkit-box-orient: vertical;
          overflow: hidden;
          transition: color .25s;
        }

        .evc-title a:hover {
          color: var(--evc-red);
        }

        .evc-meta {
          display: flex;
          flex-wrap: wrap;
          gap: 8px;
          margin-bottom: 20px;
        }

        .evc-meta span {
          display: inline-flex;
          align-items: center;
          gap: 7px;
          padding: 7px 13px;
          border-radius: 999px;
          background: #f6eef0;
          color: #444;
          font-size: 13px;
        }

        .evc-meta i {
          color: var(--evc-red);
        }

        .evc-more {
          margin-top: auto;
          display: inline-flex;
          align-items: center;
          gap: 8px;
          font-weight: 600;
          color: var(--evc-red);
        }

        .evc-more i {
          transition: transform .25s;
        }

        .evc-more:hover i {
          transform: translateX(5px);
        }

        @media (max-width: 991px) {
          .evc-grid {
            grid-template-columns: repeat(2, 1fr);
          }
        }

        @media (max-width: 600px) {
          .evc-grid {
            grid-template-columns: 1fr;
          }
        }

        /* ==========================
           BOOKING MODAL
        ========================== */
        .bkm-left {
          margin: 10px 0 0;
          text-align: center;
          font-size: 14px;
          font-weight: 600;
          color: var(--evc-red, #b5002d);
        }

        .bkm-overlay {
          position: fixed;
          inset: 0;
          z-index: 99999;
          display: none;
          align-items: center;
          justify-content: center;
          padding: 18px;
          background: rgba(15, 16, 21, .62);
          backdrop-filter: blur(4px);
          -webkit-backdrop-filter: blur(4px);
        }

        .bkm-overlay.open {
          display: flex;
        }

        .bkm-box {
          position: relative;
          width: 100%;
          max-width: 520px;
          max-height: 92vh;
          overflow-y: auto;
          background: #fff;
          border-radius: 24px;
          box-shadow: 0 30px 80px rgba(0, 0, 0, .35);
          animation: bkmIn .28s ease;
        }

        @keyframes bkmIn {
          from {
            opacity: 0;
            transform: translateY(18px) scale(.97);
          }

          to {
            opacity: 1;
            transform: none;
          }
        }

        .bkm-head {
          padding: 28px 30px 22px;
          color: #fff;
          background: radial-gradient(circle at 90% 0%, #6a0f26, #1a0c12 70%);
          border-radius: 24px 24px 0 0;
        }

        .bkm-head h4 {
          margin: 0 0 6px;
          color: #fff;
          font-size: 24px;
        }

        .bkm-head p {
          margin: 0;
          color: rgba(255, 255, 255, .78);
          font-size: 14.5px;
        }

        .bkm-event {
          margin-top: 14px;
          padding: 8px 14px;
          border-radius: 12px;
          background: rgba(255, 255, 255, .1);
          font-size: 13.5px;
          line-height: 1.4;
        }

        .bkm-x {
          position: absolute;
          top: 14px;
          right: 16px;
          width: 36px;
          height: 36px;
          border: 0;
          border-radius: 50%;
          background: rgba(255, 255, 255, .16);
          color: #fff;
          font-size: 22px;
          line-height: 1;
          cursor: pointer;
        }

        .bkm-x:hover {
          background: rgba(255, 255, 255, .3);
        }

        .bkm-form {
          padding: 24px 30px 30px;
          display: grid;
          gap: 16px;
        }

        .bkm-row {
          display: grid;
          grid-template-columns: 1fr 1fr;
          gap: 14px;
        }

        .bkm-field label {
          display: block;
          margin-bottom: 6px;
          font-size: 13px;
          font-weight: 600;
          color: #333;
        }

        .bkm-field input,
        .bkm-field select {
          width: 100%;
          height: 48px;
          padding: 0 14px;
          border: 1px solid #ddd;
          border-radius: 12px;
          background: #fff;
          font-size: 15px;
          outline: 0;
          transition: border-color .2s, box-shadow .2s;
        }

        .bkm-field input:focus,
        .bkm-field select:focus {
          border-color: #b5002d;
          box-shadow: 0 0 0 4px rgba(181, 0, 45, .12);
        }

        .bkm-field.err input,
        .bkm-field.err select {
          border-color: #e11d48;
        }

        .bkm-hp {
          position: absolute !important;
          left: -9999px !important;
          opacity: 0;
          height: 0;
          overflow: hidden;
        }

        .bkm-msg {
          display: none;
          padding: 11px 14px;
          border-radius: 12px;
          background: #fff1f2;
          color: #be123c;
          font-size: 14px;
        }

        .bkm-msg.show {
          display: block;
        }

        .bkm-submit {
          height: 52px;
          border: 0;
          border-radius: 999px;
          background: #b5002d;
          color: #fff;
          font-size: 16px;
          font-weight: 700;
          cursor: pointer;
          transition: background .2s, transform .2s;
        }

        .bkm-submit:hover {
          background: #8f0023;
          transform: translateY(-2px);
        }

        .bkm-submit[disabled] {
          opacity: .65;
          cursor: wait;
          transform: none;
        }

        .bkm-ok {
          display: none;
          padding: 34px 30px 32px;
          text-align: center;
        }

        .bkm-ok.show {
          display: block;
        }

        .bkm-tick {
          width: 76px;
          height: 76px;
          margin: 0 auto 16px;
          border-radius: 50%;
          background: #dcfce7;
          color: #16a34a;
          display: flex;
          align-items: center;
          justify-content: center;
          font-size: 36px;
        }

        .bkm-ok h4 {
          margin: 0 0 8px;
          font-size: 24px;
        }

        .bkm-ok p {
          margin: 0 0 18px;
          color: #555;
        }

        .bkm-code {
          display: inline-block;
          padding: 12px 26px;
          border: 2px dashed #b5002d;
          border-radius: 14px;
          background: #fff5f7;
          color: #b5002d;
          font-size: 28px;
          font-weight: 800;
          letter-spacing: 2px;
        }

        .bkm-ok .bkm-actions {
          margin-top: 20px;
          display: flex;
          gap: 10px;
          justify-content: center;
          flex-wrap: wrap;
        }

        .bkm-ok button {
          height: 46px;
          padding: 0 24px;
          border-radius: 999px;
          border: 1px solid #b5002d;
          background: #fff;
          color: #b5002d;
          font-weight: 700;
          cursor: pointer;
        }

        .bkm-ok button.solid {
          background: #b5002d;
          color: #fff;
        }

        @media (max-width: 520px) {
          .bkm-row {
            grid-template-columns: 1fr;
          }

          .bkm-head,
          .bkm-form {
            padding-left: 20px;
            padding-right: 20px;
          }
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
        BREADCRUMB AREA START
    ========================== -->
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url(<?= ev_h($evBanner); ?>);">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item">
                                <a href="index.php"><?= ev_h(ev_l('home')); ?></a>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page"><?= ev_h($evCrumb); ?></li>
                        </ul>
                        <h2 class="section-title"><?= ev_h($evTitle); ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- =========================
         BREADCRUMB AREA END
    ========================== -->

    <!-- =========================
         EVENT DETAILS START
    ========================== -->
    <div class="rts-event-details pt--120">
        <div class="container">
            <div class="row justify-content-md-center justify-content-start">
                <div class="col-lg-7 col-md-10">
                    <div class="event-details">
                        <div class="event-details__content">

                            <div class="event-details__content--thumb">
                                <img src="<?= ev_h($evImage); ?>" alt="<?= ev_h($evTitle); ?>" />
                            </div>

                            <?php if ($evAbout !== ''): ?>
                            <div class="event-details__content--text">
                                <div class="rts-section">
                                    <h4 class="rts-section-title"><?= ev_h(ev_l('about_event')); ?></h4>
                                    <?php foreach (preg_split('/\R{2,}/', $evAbout) as $para): if (trim($para) === '') continue; ?>
                                    <p class="description"><?= nl2br(ev_h(trim($para))); ?></p>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if ($evFeatures): ?>
                            <div class="event-details__content--feature">
                                <?php foreach ($evFeatures as $f): ?>
                                <div class="single-feature">
                                    <p class="feature-heading"><?= ev_h(ev_pick($f, 'heading', $evLang)); ?></p>
                                    <p class="feature-description"><?= nl2br(ev_h(ev_pick($f, 'description', $evLang))); ?></p>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>

                <!-- Sidebar -->
                <div class="col-lg-5 col-md-10">
                    <div class="event-sidebar">

                        <!-- Event Information -->
                        <div class="event-information">
                            <h5 class="rts-section-title"><?= ev_h(ev_l('event_information')); ?></h5>

                            <div class="single-info">
                                <?php if (trim((string)($det['cost'] ?? '')) !== ''): ?>
                                <div class="info-repeat">
                                    <div class="left-side">
                                        <span><i class="fa-light fa-money-check-dollar"></i></span>
                                        <span><?= ev_h(ev_l('cost')); ?>:</span>
                                    </div>
                                    <div class="right-side">
                                        <span class="desc price"><?= ev_h($det['cost']); ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <div class="info-repeat">
                                    <div class="left-side">
                                        <span><i class="fa-regular fa-calendar-week"></i></span>
                                        <span><?= ev_h(ev_l('date')); ?>:</span>
                                    </div>
                                    <div class="right-side">
                                        <span class="desc"><?= ev_h(ev_fmt_date($ev['event_date'], $evLang)); ?></span>
                                    </div>
                                </div>

                                <div class="info-repeat">
                                    <div class="left-side">
                                        <span><i class="fa-thin fa-users"></i></span>
                                        <span><?= ev_h(ev_l('total_slot')); ?>:</span>
                                    </div>
                                    <div class="right-side">
                                        <span class="desc"><?= ev_h(ev_digits((string)(int)($det['total_slots'] ?? 0), $evLang)); ?></span>
                                    </div>
                                </div>

                                <div class="info-repeat">
                                    <div class="left-side">
                                        <span><i class="fa-regular fa-lock"></i></span>
                                        <span><?= ev_h(ev_l('booked_slot')); ?>:</span>
                                    </div>
                                    <div class="right-side">
                                        <span class="desc" id="evBookedCnt"><?= ev_h(ev_digits((string)(int)($det['booked_slots'] ?? 0), $evLang)); ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="book-button">
                                <?php if ($evEnded): ?>
                                    <a href="javascript:void(0);" class="rts-theme-btn primary" id="evBookBtn" aria-disabled="true" style="opacity:.55;pointer-events:none;cursor:not-allowed"><?= ev_h($evBk['closed']); ?></a>
                                <?php elseif ($evSold): ?>
                                    <a href="javascript:void(0);" class="rts-theme-btn primary" id="evBookBtn" style="opacity:.55;pointer-events:none"><?= ev_h($evBk['sold']); ?></a>
                                <?php elseif ($evExternalBook !== ''): ?>
                                    <a href="<?= ev_h($evExternalBook); ?>" class="rts-theme-btn primary" target="_blank" rel="noopener"><?= ev_h(ev_l('book_now')); ?></a>
                                <?php else: ?>
                                    <a href="javascript:void(0);" class="rts-theme-btn primary" id="evBookBtn" data-bkm-open><?= ev_h(ev_l('book_now')); ?></a>
                                    <?php if ($evLeft !== null && $evLeft <= 10): ?>
                                        <p class="bkm-left"><?= ev_h(sprintf($evBk['left'], ev_digits((string)$evLeft, $evLang))); ?></p>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <div class="event-count-down">
                                <div class="count-item">
                                    <p><span id="evDay">00</span><span><?= ev_h(ev_l('day')); ?></span></p>
                                </div>
                                <div class="count-item">
                                    <p><span id="evHour">00</span><span><?= ev_h(ev_l('hours')); ?></span></p>
                                </div>
                                <div class="count-item">
                                    <p><span id="evMinute">00</span><span><?= ev_h(ev_l('minute')); ?></span></p>
                                </div>
                                <div class="count-item">
                                    <p><span id="evSecond">00</span><span><?= ev_h(ev_l('second')); ?></span></p>
                                </div>
                            </div>

                            <div class="event-timeout rt-center mt--20">
                                <div id="evTimeout"></div>
                            </div>

                            <!-- old theme countdown ids (hidden): main.js likes to find them, our own countdown is the one above -->
                            <div style="display:none" aria-hidden="true">
                                <span id="day"></span><span id="hour"></span><span id="minute"></span><span id="second"></span><div id="timeout"></div>
                            </div>
                        </div>

                        <!-- Event Venue -->
                        <?php if ($evVenue !== '' || $evAddress !== '' || trim((string)($det['phone'] ?? '')) !== '' || $evWeb !== ''): ?>
                        <div class="event-venue mt--50">
                            <h5 class="rts-section-title"><?= ev_h(ev_l('event_venue')); ?></h5>

                            <div class="event-venu-information">
                                <div class="single-info">
                                    <?php if ($evVenue !== ''): ?>
                                    <div class="info-repeat">
                                        <div class="left-side bold"><?= ev_h(ev_l('venue')); ?>:</div>
                                        <div class="right-side"><span class="desc"><?= ev_h($evVenue); ?></span></div>
                                    </div>
                                    <?php endif; ?>

                                    <?php if ($evAddress !== ''): ?>
                                    <div class="info-repeat">
                                        <div class="left-side bold"><?= ev_h(ev_l('location')); ?>:</div>
                                        <div class="right-side"><span class="desc location"><?= ev_h($evAddress); ?></span></div>
                                    </div>
                                    <?php endif; ?>

                                    <?php if (trim((string)($det['phone'] ?? '')) !== ''): ?>
                                    <div class="info-repeat">
                                        <div class="left-side bold"><?= ev_h(ev_l('phone_number')); ?></div>
                                        <div class="right-side">
                                            <span class="desc"><a href="tel:<?= ev_h(preg_replace('/[^0-9+]/', '', $det['phone'])); ?>"><?= ev_h($det['phone']); ?></a></span>
                                        </div>
                                    </div>
                                    <?php endif; ?>

                                    <?php if ($evWeb !== '' || array_filter($evSocial)): ?>
                                    <div class="info-repeat">
                                        <div class="left-side bold"><?= ev_h(ev_l('website')); ?>:</div>
                                        <div class="right-side">
                                            <span class="desc">
                                                <?php if ($evWeb !== ''): ?>
                                                <a href="<?= ev_h($evWebHref); ?>" target="_blank" rel="noopener"><?= ev_h($evWeb); ?></a>
                                                <?php endif; ?>
                                                <?php if (array_filter($evSocial)): ?>
                                                <span class="social-links">
                                                    <?php foreach ($evSocial as $icon => $url): if ($url === '') continue; ?>
                                                    <a href="<?= ev_h($url); ?>" target="_blank" rel="noopener"><i class="fa-brands <?= $icon; ?>"></i></a>
                                                    <?php endforeach; ?>
                                                </span>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                    </div>
                </div>
                <!-- Sidebar End -->

            </div>

            <?php if ($evMap !== ''): ?>
            <div class="row">
                <div class="event-location mt--60">
                    <div class="rts-section">
                        <h3 class="rts-section-title"><?= ev_h($evLocation); ?></h3>
                    </div>
                </div>

                <div class="col-12">
                    <div class="event-location-map">
                        <iframe
                            class="event-location-map-iframe"
                            src="<?= ev_h($evMap); ?>"
                            style="border:0;"
                            allowfullscreen=""
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                        ></iframe>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
    <!-- =========================
        EVENT DETAILS END
    ========================== -->

    <?php if ($evSpeakers): ?>
    <!-- =========================
         EVENT SPEAKER START
    ========================== -->
    <div class="rts-event-speaker mt--40">
        <div class="container">
            <div class="row">
                <div class="rts-section">
                    <h3 class="rts-section-title"><?= ev_h(ev_l('event_speakers')); ?></h3>
                </div>
            </div>

            <div class="row g-5">
                <?php foreach ($evSpeakers as $sp):
                    $spName = ev_pick($sp, 'name', $evLang);
                    $spLinks = [
                        'fa-skype'     => ev_safe_url($sp['skype'] ?? ''),
                        'fa-linkedin'  => ev_safe_url($sp['linkedin'] ?? ''),
                        'fa-facebook'  => ev_safe_url($sp['facebook'] ?? ''),
                    ];
                ?>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <div class="event-speaker">
                        <div class="event-speaker__details">
                            <div class="speaker-thumb">
                                <img src="<?= ev_h($sp['image']); ?>" alt="<?= ev_h($spName); ?>" />
                                <?php if (array_filter($spLinks)): ?>
                                <div class="speaker-social-link">
                                    <?php foreach ($spLinks as $icon => $url): if ($url === '') continue; ?>
                                    <a href="<?= ev_h($url); ?>" target="_blank" rel="noopener"><i class="fa-brands <?= $icon; ?>"></i></a>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div class="speaker-meta">
                                <h5 class="speaker__name"><a href="javascript:void(0);"><?= ev_h($spName); ?></a></h5>
                                <span class="designation"><?= ev_h(ev_pick($sp, 'designation', $evLang)); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <!-- =========================
         EVENT SPEAKER END
    ========================== -->
    <?php endif; ?>

    <?php if ($evRelated): ?>
    <!-- =========================
         RELATED EVENT START
    ========================== -->
    <div class="rts-event rts-section-padding">
        <div class="container">
            <div class="row">
                <div class="rts-section mb--40">
                    <h3 class="rts-section-title"><?= ev_h(ev_l('related_event')); ?></h3>
                </div>
            </div>

            <div class="evc-grid">
                <?php foreach ($evRelated as $rel):
                    $relTs = strtotime($rel['event_date']);
                    $relHref = 'event-details.php?id=' . (int)$rel['id'];
                ?>
                <article class="evc-card">
                    <a class="evc-img" href="<?= $relHref; ?>">
                        <img src="<?= ev_h($rel['image']); ?>" alt="<?= ev_h($rel['title']); ?>" loading="lazy" />
                    </a>
                    <div class="evc-stamp"><b><?= ev_digits(date('d', $relTs), $evLang); ?></b><small><?= ev_h($evMons[(int)date('n', $relTs) - 1]); ?></small></div>
                    <span class="evc-year"><?= ev_digits(date('Y', $relTs), $evLang); ?></span>
                    <div class="evc-body">
                        <h5 class="evc-title"><a href="<?= $relHref; ?>"><?= ev_h($rel['title']); ?></a></h5>
                        <div class="evc-meta">
                            <span><i class="fa-sharp fa-thin fa-clock"></i><?= ev_h(ev_fmt_time($rel['event_time'], $evLang)); ?></span>
                            <span><i class="fa-sharp fa-thin fa-location-dot"></i><?= ev_h($rel['location']); ?></span>
                        </div>
                        <a class="evc-more" href="<?= $relHref; ?>"><?= ev_h($evViewTxt); ?> <i class="fa-regular fa-arrow-right"></i></a>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <!-- =========================
         RELATED EVENT END
    ========================== -->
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

    <div id="anywhere-home" class=""></div>

    <!-- =========================
         SCRIPTS
    ========================== -->
    <script src="assets/js/vendor/jquery.min.js"></script>
    <script src="assets/js/plugins/bootstrap.min.js"></script>
    <script src="assets/js/vendor/jquery-ui.js"></script>
    <script src="assets/js/vendor/waw.js"></script>
    <script src="assets/js/vendor/metismenu.js"></script>
    <script src="assets/js/vendor/magnifying-popup.js"></script>
    <script src="assets/js/plugins/swiper.js"></script>
    <script src="assets/js/plugins/counterup.js"></script>
    <script src="assets/js/vendor/waypoint.js"></script>
    <script src="assets/js/plugins/jarallax.min.js"></script>
    <script src="assets/js/plugins/isotop.js"></script>
    <script src="assets/js/plugins/imagesloaded.pkgd.min.js"></script>
    <script src="assets/js/plugins/sticky-sidebar.js"></script>
    <script src="assets/js/plugins/resize-sensor.js"></script>
    <script src="assets/js/plugins/twinmax.js"></script>
    <script src="assets/js/plugins/contact.form.js"></script>
    <script src="assets/js/plugins/nice-select.min.js"></script>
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
        <!-- Event countdown (DB date + time) -->
    <script>
    (function () {
        var target = new Date(<?= json_encode($evStart); ?>).getTime();
        var endedText = <?= json_encode(ev_l('event_ended'), JSON_UNESCAPED_UNICODE); ?>;
        var lang = <?= json_encode($evLang); ?>;
        var el = {
            d: document.getElementById('evDay'), h: document.getElementById('evHour'),
            m: document.getElementById('evMinute'), s: document.getElementById('evSecond'),
            t: document.getElementById('evTimeout')
        };
        if (!el.d || isNaN(target)) return;

        function num(n) {
            var s = n < 10 ? '0' + n : String(n);
            return lang === 'bn' ? s.replace(/[0-9]/g, function (c) { return '০১২৩৪৫৬৭৮৯'.charAt(c); }) : s;
        }
        function tick() {
            var diff = target - Date.now();
            if (diff <= 0) {
                el.d.textContent = el.h.textContent = el.m.textContent = el.s.textContent = num(0);
                if (el.t) el.t.textContent = endedText;
                return false;
            }
            var sec = Math.floor(diff / 1000);
            el.d.textContent = num(Math.floor(sec / 86400));
            el.h.textContent = num(Math.floor(sec % 86400 / 3600));
            el.m.textContent = num(Math.floor(sec % 3600 / 60));
            el.s.textContent = num(sec % 60);
            return true;
        }
        if (tick()) { var timer = setInterval(function () { if (!tick()) clearInterval(timer); }, 1000); }
    })();
    </script>

    <?php if (!$evEnded && !$evSold && $evExternalBook === ''): ?>
    <!-- BOOKING MODAL -->
    <div class="bkm-overlay" id="bkmOverlay" aria-hidden="true">
        <div class="bkm-box" role="dialog" aria-modal="true" aria-labelledby="bkmTitle">
            <div class="bkm-head">
                <button type="button" class="bkm-x" data-bkm-close aria-label="<?= ev_h($evBk['cancel']); ?>">&times;</button>
                <h4 id="bkmTitle"><?= ev_h($evBk['title']); ?></h4>
                <p><?= ev_h($evBk['sub']); ?></p>
                <div class="bkm-event"><strong><?= ev_h($evTitle); ?></strong><br><?= ev_h(ev_fmt_date($ev['event_date'], $evLang)); ?> &middot; <?= ev_h(ev_fmt_time($ev['event_time'], $evLang)); ?></div>
            </div>
            <form class="bkm-form" id="bkmForm" novalidate autocomplete="on">
                <input type="hidden" name="event_id" value="<?= (int)$ev['id']; ?>">
                <input type="hidden" name="csrf" value="<?= ev_h($_SESSION['ev_book_csrf']); ?>">
                <input type="hidden" name="lang" value="<?= ev_h($evLang); ?>">
                <div class="bkm-hp" aria-hidden="true"><label>Leave empty<input type="text" name="nx_hp_trap" tabindex="-1" autocomplete="new-password" data-lpignore="true" data-1p-ignore></label></div>
                <div class="bkm-field"><label for="bkName"><?= ev_h($evBk['name']); ?></label><input type="text" id="bkName" name="name" maxlength="120" required autocomplete="name"></div>
                <div class="bkm-row">
                    <div class="bkm-field"><label for="bkEmail"><?= ev_h($evBk['email']); ?></label><input type="email" id="bkEmail" name="email" maxlength="160" required autocomplete="email"></div>
                    <div class="bkm-field"><label for="bkPhone"><?= ev_h($evBk['phone']); ?></label><input type="tel" id="bkPhone" name="phone" maxlength="25" required autocomplete="tel"></div>
                </div>
                <div class="bkm-row">
                    <div class="bkm-field"><label for="bkSid"><?= ev_h($evBk['sid']); ?></label><input type="text" id="bkSid" name="student_id" maxlength="40"></div>
                    <div class="bkm-field"><label for="bkSeats"><?= ev_h($evBk['seats']); ?></label>
                        <select id="bkSeats" name="seats"><?php for ($n = 1; $n <= $evMaxSeat; $n++): ?><option value="<?= $n; ?>"><?= ev_h(ev_digits((string)$n, $evLang)); ?></option><?php endfor; ?></select>
                    </div>
                </div>
                <div class="bkm-msg" id="bkmMsg" role="alert"></div>
                <button type="submit" class="bkm-submit" id="bkmSubmit"><?= ev_h($evBk['submit']); ?></button>
            </form>
            <div class="bkm-ok" id="bkmOk">
                <div class="bkm-tick"><i class="fa-solid fa-check"></i></div>
                <h4><?= ev_h($evBk['ok']); ?></h4>
                <p><?= ev_h($evBk['okmsg']); ?></p>
                <div class="bkm-code" id="bkmCode">NX-00000</div>
                <div class="bkm-actions">
                    <button type="button" id="bkmCopy"><?= ev_h($evBk['copy']); ?></button>
                    <button type="button" class="solid" data-bkm-close><?= ev_h($evBk['done']); ?></button>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        var T = <?= json_encode(['wait' => $evBk['wait'], 'submit' => $evBk['submit'], 'copied' => $evBk['copied'], 'copy' => $evBk['copy'], 'net' => $evBk['net'], 'sold' => $evBk['sold']], JSON_UNESCAPED_UNICODE); ?>;
        var BN = <?= $evLang === 'bn' ? 'true' : 'false'; ?>;
        var ov = document.getElementById('bkmOverlay'), form = document.getElementById('bkmForm');
        var msg = document.getElementById('bkmMsg'), btn = document.getElementById('bkmSubmit');
        var ok = document.getElementById('bkmOk'), codeEl = document.getElementById('bkmCode');
        function digits(n) { n = String(n); return BN ? n.replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'.charAt(d); }) : n; }
        function open() { ov.classList.add('open'); ov.setAttribute('aria-hidden', 'false'); document.body.style.overflow = 'hidden'; setTimeout(function () { var f = document.getElementById('bkName'); if (f) f.focus(); }, 80); }
        function close() { ov.classList.remove('open'); ov.setAttribute('aria-hidden', 'true'); document.body.style.overflow = ''; }
        document.querySelectorAll('[data-bkm-open]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); open(); }); });
        document.querySelectorAll('[data-bkm-close]').forEach(function (b) { b.addEventListener('click', close); });
        ov.addEventListener('mousedown', function (e) { if (e.target === ov) close(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && ov.classList.contains('open')) close(); });
        function showMsg(t, field) {
            msg.textContent = t; msg.classList.add('show');
            form.querySelectorAll('.bkm-field').forEach(function (f) { f.classList.remove('err'); });
            if (field) { var el = form.querySelector('[name="' + field + '"]'); if (el && el.parentNode) { el.parentNode.classList.add('err'); el.focus(); } }
        }
        form.addEventListener('submit', function (e) {
            e.preventDefault(); msg.classList.remove('show');
            btn.disabled = true; btn.textContent = T.wait;
            fetch('event-book.php', { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    btn.disabled = false; btn.textContent = T.submit;
                    if (!d.ok) {
                        if (d.debug) { console.error('Booking error:', d.debug); }
                        showMsg(d.message || T.net, d.field);
                        if (d.soldout) { var b = document.getElementById('evBookBtn'); if (b) { b.textContent = T.sold; b.style.opacity = '.55'; b.style.pointerEvents = 'none'; } }
                        return;
                    }
                    form.style.display = 'none'; ok.classList.add('show'); codeEl.textContent = d.code;
                    var c = document.getElementById('evBookedCnt'); if (c && typeof d.booked !== 'undefined') c.textContent = digits(d.booked);
                    if (d.soldout) { var b2 = document.getElementById('evBookBtn'); if (b2) { b2.textContent = T.sold; b2.style.opacity = '.55'; b2.style.pointerEvents = 'none'; } }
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
    <?php endif; ?>
    </body>

</html>