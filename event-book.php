<?php

ob_start(); 
include("admin/config.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$lang = $_POST['lang'] ?? ($_SESSION['lang'] ?? 'en');
if (!in_array($lang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $lang = 'en';
}

$M = [
    'en' => [
        'bad'   => 'Invalid request. Please reload the page and try again.',
        'name'  => 'Please enter your full name.',
        'email' => 'Please enter a valid email address.',
        'phone' => 'Please enter a valid phone number.',
        'seats' => 'Please choose the number of seats.',
        'nf'    => 'This event could not be found.',
        'past'  => 'Booking is closed. This event has already started or ended.',
        'full'  => 'Only %d seat(s) are left for this event.',
        'sold'  => 'Sorry, this event is fully booked.',
        'dup'   => 'This email already has a booking for this event.',
        'many'  => 'Too many attempts. Please try again later.',
        'err'   => 'Something went wrong. Please try again.'
    ],
    'bn' => [
        'bad'   => 'অনুরোধটি সঠিক নয়। পেজটি রিলোড করে আবার চেষ্টা করুন।',
        'name'  => 'আপনার পূর্ণ নাম লিখুন।',
        'email' => 'সঠিক ইমেইল ঠিকানা লিখুন।',
        'phone' => 'সঠিক ফোন নম্বর লিখুন।',
        'seats' => 'আসন সংখ্যা নির্বাচন করুন।',
        'past'  => 'বুকিং বন্ধ। ইভেন্টটি শুরু বা শেষ হয়ে গেছে।',
        'nf'    => 'ইভেন্টটি খুঁজে পাওয়া যায়নি।',
        'full'  => 'এই ইভেন্টে মাত্র %dটি আসন বাকি আছে।',
        'sold'  => 'দুঃখিত, এই ইভেন্টের সব আসন বুক হয়ে গেছে।',
        'dup'   => 'এই ইমেইল দিয়ে ইতিমধ্যে এই ইভেন্টে বুকিং করা হয়েছে।',
        'many'  => 'অনেকবার চেষ্টা করা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।',
        'err'   => 'কিছু একটা ভুল হয়েছে। আবার চেষ্টা করুন।'
    ],
    'fr' => [
        'bad'   => 'Requête invalide. Rechargez la page et réessayez.',
        'name'  => 'Veuillez saisir votre nom complet.',
        'email' => 'Veuillez saisir une adresse e-mail valide.',
        'phone' => 'Veuillez saisir un numéro de téléphone valide.',
        'seats' => 'Veuillez choisir le nombre de places.',
        'past'  => 'Réservations closes : l\'événement a déjà commencé ou est terminé.',
        'nf'    => "Cet événement est introuvable.",
        'full'  => 'Il ne reste que %d place(s) pour cet événement.',
        'sold'  => 'Désolé, cet événement est complet.',
        'dup'   => 'Cette adresse e-mail a déjà une réservation pour cet événement.',
        'many'  => 'Trop de tentatives. Réessayez plus tard.',
        'err'   => 'Une erreur est survenue. Veuillez réessayer.'
    ],
    'es' => [
        'bad'   => 'Solicitud no válida. Recarga la página e inténtalo de nuevo.',
        'name'  => 'Introduce tu nombre completo.',
        'email' => 'Introduce un correo electrónico válido.',
        'phone' => 'Introduce un número de teléfono válido.',
        'seats' => 'Elige el número de plazas.',
        'past'  => 'Reservas cerradas: el evento ya comenzó o terminó.',
        'nf'    => 'No se encontró el evento.',
        'full'  => 'Solo quedan %d plaza(s) para este evento.',
        'sold'  => 'Lo sentimos, este evento está completo.',
        'dup'   => 'Este correo ya tiene una reserva para este evento.',
        'many'  => 'Demasiados intentos. Inténtalo más tarde.',
        'err'   => 'Algo salió mal. Inténtalo de nuevo.'
    ],
    'ru' => [
        'bad'   => 'Неверный запрос. Обновите страницу и повторите попытку.',
        'name'  => 'Введите ваше полное имя.',
        'email' => 'Введите корректный адрес электронной почты.',
        'phone' => 'Введите корректный номер телефона.',
        'seats' => 'Выберите количество мест.',
        'past'  => 'Бронирование закрыто: событие уже началось или закончилось.',
        'nf'    => 'Событие не найдено.',
        'full'  => 'Для этого события осталось мест: %d.',
        'sold'  => 'К сожалению, все места на это событие заняты.',
        'dup'   => 'На этот адрес электронной почты уже оформлена бронь на это событие.',
        'many'  => 'Слишком много попыток. Повторите позже.',
        'err'   => 'Произошла ошибка. Повторите попытку.'
    ],
][$lang];

function bk_out($ok, $data = [])
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    echo json_encode(['ok' => $ok] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

function bk_fail($msg, $extra = [])
{
    bk_out(false, ['message' => $msg] + $extra);
}

function bk_migrate($db)
{
    $db->query("CREATE TABLE IF NOT EXISTS web_event_bookings (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        event_type VARCHAR(10) NOT NULL DEFAULT 'event',
        event_id INT UNSIGNED NOT NULL,
        code VARCHAR(24) NOT NULL DEFAULT '',
        name VARCHAR(120) NOT NULL,
        email VARCHAR(160) NOT NULL,
        phone VARCHAR(30) NOT NULL,
        student_id VARCHAR(40) NOT NULL DEFAULT '',
        seats TINYINT UNSIGNED NOT NULL DEFAULT 1,
        lang VARCHAR(5) NOT NULL DEFAULT 'en',
        status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
        ip VARCHAR(45) NOT NULL DEFAULT '',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_type_event_status (event_type, event_id, status),
        KEY idx_email (email),
        KEY idx_ip_time (ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if ($db->query("SHOW COLUMNS FROM web_event_bookings LIKE 'event_type'")->num_rows === 0) {
        $db->query("ALTER TABLE web_event_bookings ADD COLUMN event_type VARCHAR(10) NOT NULL DEFAULT 'event' AFTER id");
        $db->query("ALTER TABLE web_event_bookings ADD KEY idx_type_event_status (event_type, event_id, status)");
    }

    $fk = $db->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'web_event_bookings' AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
    while ($f = $fk->fetch_row()) {
        $db->query("ALTER TABLE web_event_bookings DROP FOREIGN KEY `" . $f[0] . "`");
    }

    /* seat columns on upcoming events */
    foreach (['total_slots', 'booked_slots'] as $c) {
        if ($db->query("SHOW COLUMNS FROM web_upcoming_events LIKE '$c'")->num_rows === 0) {
            $db->query("ALTER TABLE web_upcoming_events ADD COLUMN $c INT NOT NULL DEFAULT 0");
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    bk_fail($M['bad']);
}

/* DB handle */
$db = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) {
        $db = $$__v;
        break;
    }
}
if (!$db) {
    bk_fail($M['err']);
}

$db->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* CSRF + honeypot */
$tok = $_POST['csrf'] ?? '';
if (empty($_SESSION['ev_book_csrf']) || !hash_equals($_SESSION['ev_book_csrf'], (string)$tok)) {
    bk_fail($M['bad']);
}
if (!empty($_POST['nx_hp_trap'])) {
    bk_out(true, ['code' => 'NX-00000', 'fake' => true]); // bots
}

/* Input */
$eventId = (int)($_POST['event_id'] ?? 0);
$type    = (($_POST['type'] ?? 'event') === 'upcoming') ? 'upcoming' : 'event';
$name    = trim(preg_replace('/\s+/u', ' ', (string)($_POST['name'] ?? '')));
$email   = strtolower(trim((string)($_POST['email'] ?? '')));
$phone   = trim((string)($_POST['phone'] ?? ''));
$sid     = trim((string)($_POST['student_id'] ?? ''));
$seats   = (int)($_POST['seats'] ?? 0);

if (mb_strlen($name) < 2 || mb_strlen($name) > 120)                     bk_fail($M['name'],  ['field' => 'name']);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160) bk_fail($M['email'], ['field' => 'email']);
if (!preg_match('/^\+?[0-9][0-9\s\-]{5,20}$/', $phone))                 bk_fail($M['phone'], ['field' => 'phone']);
if ($seats < 1 || $seats > 5)                                           bk_fail($M['seats'], ['field' => 'seats']);

$sid = mb_substr($sid, 0, 40);
$ip  = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

try {
    bk_migrate($db);
    require_once __DIR__ . '/admin/event-archive-lib.php';
    ev_archive_past_upcoming($db);

    /* simple rate limit: 6 bookings */
    $st = $db->prepare("SELECT COUNT(*) FROM web_event_bookings WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)");
    $st->bind_param('s', $ip);
    $st->execute();
    $st->bind_result($recent);
    $st->fetch();
    $st->close();
    if ($recent >= 6) {
        bk_fail($M['many']);
    }

    $db->begin_transaction();

    $total  = 0;
    $hasDet = false;

    if ($type === 'upcoming') {
        $st = $db->prepare("SELECT total_slots FROM web_upcoming_events WHERE id = ? AND status = 1 AND TIMESTAMP(event_date, event_time) > NOW() FOR UPDATE");
        $st->bind_param('i', $eventId);
        $st->execute();
        $st->bind_result($total);
        if (!$st->fetch()) {
            $st->close();
            $db->rollback();
            bk_fail($M['nf']);
        }
        $st->close();
    } else {
        $st = $db->prepare("SELECT (TIMESTAMP(event_date, event_time) <= NOW()) FROM web_events WHERE id = ? AND status = 1 FOR UPDATE");
        $st->bind_param('i', $eventId);
        $st->execute();
        $st->bind_result($isPast);
        if (!$st->fetch()) {
            $st->close();
            $db->rollback();
            bk_fail($M['nf']);
        }
        $st->close();

        if ((int)$isPast === 1) {
            $db->rollback();
            bk_fail($M['past'], ['closed' => true]);
        }

        $st = $db->prepare("SELECT total_slots FROM web_event_details WHERE event_id = ?");
        $st->bind_param('i', $eventId);
        $st->execute();
        $st->bind_result($total);
        if ($st->fetch()) {
            $hasDet = true;
        }
        $st->close();
    }

    $st = $db->prepare("SELECT COALESCE(SUM(seats),0) FROM web_event_bookings WHERE event_type = ? AND event_id = ? AND status IN ('pending','confirmed')");
    $st->bind_param('si', $type, $eventId);
    $st->execute();
    $st->bind_result($booked);
    $st->fetch();
    $st->close();

    $booked = (int)$booked;
    $total  = (int)$total;

    if ($total > 0) {
        $left = $total - $booked;
        if ($left <= 0) {
            $db->rollback();
            bk_fail($M['sold'], ['soldout' => true]);
        }
        if ($seats > $left) {
            $db->rollback();
            bk_fail(sprintf($M['full'], $left), ['field' => 'seats', 'left' => $left]);
        }
    }

    $st = $db->prepare("SELECT COUNT(*) FROM web_event_bookings WHERE event_type = ? AND event_id = ? AND email = ? AND status <> 'cancelled'");
    $st->bind_param('sis', $type, $eventId, $email);
    $st->execute();
    $st->bind_result($dup);
    $st->fetch();
    $st->close();
    if ($dup > 0) {
        $db->rollback();
        bk_fail($M['dup'], ['field' => 'email']);
    }

    $st = $db->prepare("INSERT INTO web_event_bookings (event_type, event_id, name, email, phone, student_id, seats, lang, status, ip) VALUES (?,?,?,?,?,?,?,?,'pending',?)");
    $st->bind_param('sissssiss', $type, $eventId, $name, $email, $phone, $sid, $seats, $lang, $ip);
    $st->execute();
    $bid = $st->insert_id;
    $st->close();

    $code = 'NX-' . str_pad((string)$bid, 5, '0', STR_PAD_LEFT);
    $st   = $db->prepare("UPDATE web_event_bookings SET code = ? WHERE id = ?");
    $st->bind_param('si', $code, $bid);
    $st->execute();
    $st->close();

    $booked += $seats;
    if ($type === 'upcoming') {
        $st = $db->prepare("UPDATE web_upcoming_events SET booked_slots = ? WHERE id = ?");
        $st->bind_param('ii', $booked, $eventId);
        $st->execute();
        $st->close();
    } elseif ($hasDet) {
        $st = $db->prepare("UPDATE web_event_details SET booked_slots = ? WHERE event_id = ?");
        $st->bind_param('ii', $booked, $eventId);
        $st->execute();
        $st->close();
    }

    $db->commit();

    bk_out(true, [
        'code'    => $code,
        'booked'  => $booked,
        'left'    => $total > 0 ? max(0, $total - $booked) : null,
        'soldout' => $total > 0 && $booked >= $total,
    ]);
} catch (Throwable $e) {
    try {
        $db->rollback();
    } catch (Throwable $e2) {
    }
    error_log('event-book.php: ' . $e->getMessage()); // real cause goes to the PHP error log
    $isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    bk_fail($M['err'], $isLocal ? ['debug' => $e->getMessage()] : []);
}