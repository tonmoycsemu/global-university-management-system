<?php

function ev_archive_past_upcoming($db)
{
    static $done = false;
    if ($done || !($db instanceof mysqli)) {
        return 0;
    }
    $done = true;
    $moved = 0;
    try {
        if ($db->query("SHOW TABLES LIKE 'web_upcoming_events'")->num_rows === 0) {
            return 0;
        }
        if ($db->query("SHOW TABLES LIKE 'web_events'")->num_rows === 0) {
            return 0;
        }
        $hasDet = $db->query("SHOW TABLES LIKE 'web_event_details'")->num_rows > 0;
        $hasBk  = $db->query("SHOW TABLES LIKE 'web_event_bookings'")->num_rows > 0;
        foreach (['total_slots', 'booked_slots'] as $c) {
            if ($db->query("SHOW COLUMNS FROM web_upcoming_events LIKE '$c'")->num_rows === 0) {
                $db->query("ALTER TABLE web_upcoming_events ADD COLUMN $c INT NOT NULL DEFAULT 0");
            }
        }

        $res = $db->query("SELECT *
            FROM web_upcoming_events
            WHERE TIMESTAMP(event_date, event_time) <= NOW()
            ORDER BY event_date, event_time, id");
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        if (!$rows) {
            return 0;
        }

        $root = dirname(__DIR__);   // site root (uploads/ lives here)
        foreach ($rows as $u) {
            $db->begin_transaction();
            try {
                /* image: copy into uploads/events so the Events admin page owns it */
                $img = (string)$u['image'];
                $oldFs = ($img !== '' && strpos($img, '..') === false) ? $root . '/' . $img : '';
                if ($oldFs !== '' && is_file($oldFs) && strpos($img, 'uploads/upcoming-events/') === 0) {
                    $dir = $root . '/uploads/events/';
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0755, true);
                    }
                    $ext = strtolower(pathinfo($oldFs, PATHINFO_EXTENSION));
                    $new = 'event_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                    if (is_dir($dir) && @copy($oldFs, $dir . $new)) {
                        $img = 'uploads/events/' . $new;
                        $removeOld = $oldFs;
                    }
                }

                $min = $db->query("SELECT MIN(sort_order) FROM web_events")->fetch_row()[0];
                $sort = ($min === null) ? 0 : ((int)$min - 1);   // lands first in the list; admin can reorder

                $st = $db->prepare("INSERT INTO web_events (image,event_date,event_time,title_en,title_bn,title_fr,title_es,title_ru,location_en,location_bn,location_fr,location_es,location_ru,sort_order,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $st->bind_param('sssssssssssssii', $img, $u['event_date'], $u['event_time'],
                    $u['title_en'], $u['title_bn'], $u['title_fr'], $u['title_es'], $u['title_ru'],
                    $u['location_en'], $u['location_bn'], $u['location_fr'], $u['location_es'], $u['location_ru'],
                    $sort, $u['status']);
                $st->execute();
                $newId = (int)$st->insert_id;
                $st->close();

                $booked = 0;
                if ($hasBk) {
                    $st = $db->prepare("UPDATE web_event_bookings
                        SET event_type = 'event', event_id = ?
                        WHERE event_type = 'upcoming' AND event_id = ?");
                    $st->bind_param('ii', $newId, $u['id']);
                    $st->execute();
                    $st->close();
                    $st = $db->prepare("SELECT COALESCE(SUM(seats),0)
                        FROM web_event_bookings
                        WHERE event_type = 'event' AND event_id = ? AND status IN ('pending','confirmed')");
                    $st->bind_param('i', $newId);
                    $st->execute();
                    $st->bind_result($booked);
                    $st->fetch();
                    $st->close();
                }
                if ($hasDet) {
                    $tot = (int)$u['total_slots'];
                    $bk = (int)$booked;
                    $st = $db->prepare("INSERT INTO web_event_details (event_id, total_slots, booked_slots, venue_en, venue_bn, venue_fr, venue_es, venue_ru) VALUES (?,?,?,?,?,?,?,?)");
                    $st->bind_param('iiisssss', $newId, $tot, $bk, $u['location_en'], $u['location_bn'], $u['location_fr'], $u['location_es'], $u['location_ru']);
                    $st->execute();
                    $st->close();
                }

                $st = $db->prepare("DELETE FROM web_upcoming_events WHERE id = ?");
                $st->bind_param('i', $u['id']);
                $st->execute();
                $st->close();
                $db->commit();
                if (!empty($removeOld) && is_file($removeOld)) {
                    @unlink($removeOld);
                }
                unset($removeOld);
                $moved++;
            } catch (Throwable $e) {
                try {
                    $db->rollback();
                } catch (Throwable $e2) {}
                error_log('event-archive-lib: ' . $e->getMessage());
            }
        }
    } catch (Throwable $e) {
        error_log('event-archive-lib: ' . $e->getMessage());
    }
    return $moved;
}
