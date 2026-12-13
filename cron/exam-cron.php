<?php

require __DIR__ . '/../admin/config.php';
require __DIR__ . '/../includes/exam/lib.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    $key = (string)exam_cfg('cron_key', '');
    if ($key === '' || $key === 'change-this-to-a-long-random-text' || !hash_equals($key, (string)($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit("Forbidden: set 'cron_key' in includes/exam/config.php and call this page with ?key=...\n");
    }
}

$sent24 = $sent1 = 0;
$now = time();

/* 24-hour reminder: exam within the next 24 hours */
foreach (ex_rows(
    $conn,
    "SELECT b.*, s.slot_start, s.meet_link FROM exam_bookings b JOIN exam_slots s ON s.id = b.slot_id
     WHERE b.status = 'booked' AND b.reminded_24h = 0 AND s.slot_start > ? AND s.slot_start <= ?",
    'ss',
    [date('Y-m-d H:i:s', $now + 3600), date('Y-m-d H:i:s', $now + 86400)]
) as $b) {
    if (exam_mail_reminder($conn, $b, 'tomorrow')) {
        ex_exec($conn, 'UPDATE exam_bookings SET reminded_24h = 1 WHERE id = ?', 'i', [(int)$b['id']]);
        $sent24++;
    }
}

/* 1-hour reminder */
foreach (ex_rows(
    $conn,
    "SELECT b.*, s.slot_start, s.meet_link FROM exam_bookings b JOIN exam_slots s ON s.id = b.slot_id
     WHERE b.status = 'booked' AND b.reminded_1h = 0 AND s.slot_start > ? AND s.slot_start <= ?",
    'ss',
    [date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 3600)]
) as $b) {
    if (exam_mail_reminder($conn, $b, 'in less than 1 hour')) {
        ex_exec($conn, 'UPDATE exam_bookings SET reminded_1h = 1, reminded_24h = 1 WHERE id = ?', 'i', [(int)$b['id']]);
        $sent1++;
    }
}

/* exams left open (browser closed): mark them and send the certificate */
$closed = exam_finish_expired($conn);

echo date('Y-m-d H:i:s') . " reminders 24h: $sent24, 1h: $sent1, unfinished exams closed: $closed\n";
