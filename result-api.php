<?php

require_once __DIR__ . '/admin/config.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!function_exists('nxr_db')) {

    function nxr_db(): mysqli {
        static $db = null;
        if ($db) { return $db; }
        foreach (['conn', 'con', 'db', 'mysqli', 'link', 'connection', 'dbh', 'mysql'] as $v) {
            if (isset($GLOBALS[$v]) && $GLOBALS[$v] instanceof mysqli) { $db = $GLOBALS[$v]; break; }
        }
        if (!$db) { throw new RuntimeException('No database connection.'); }
        $db->set_charset('utf8mb4');
        return $db;
    }

    function nxr_q(string $sql, string $types = '', array $params = []): array {
        $st = nxr_db()->prepare($sql);
        if (!$st) { throw new RuntimeException('Query failed: ' . nxr_db()->error); }
        if ($types !== '') { $st->bind_param($types, ...$params); }
        $st->execute();
        $res  = $st->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $st->close();
        return $rows;
    }

    function nxr_programs(): array {
        return [
            'bsc' => ['B.Sc.', 'UG'], 'bba' => ['BBA', 'UG'], 'bss' => ['BSS', 'UG'], 'ba' => ['B.A.', 'UG'], 'llb' => ['LL.B.', 'UG'],
            'msc' => ['M.Sc.', 'PG'], 'mba' => ['MBA', 'PG'], 'mss' => ['MSS', 'PG'], 'ma' => ['M.A.', 'PG'], 'llm' => ['LL.M.', 'PG'],
        ];
    }

    if (!defined('NXR_LANGS')) { define('NXR_LANGS', ['en', 'bn', 'fr', 'es', 'ru']); }

    /* Current language of the site (same session key the rest of the website uses). */
    function nxr_lang(): string {
        $l = (string)($_SESSION['lang'] ?? 'en');
        return in_array($l, NXR_LANGS, true) ? $l : 'en';
    }

    /* ?lang=xx on a student portal page: remember it and reload the clean URL. */
    function nxr_lang_switch(): void {
        $l = (string)($_GET['lang'] ?? '');
        if ($l === '' || !in_array($l, NXR_LANGS, true)) { return; }
        $_SESSION['lang'] = $l;
        $path = strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?');
        $q = $_GET; unset($q['lang']);
        header('Location: ' . $path . ($q ? '?' . http_build_query($q) : ''));
        exit();
    }

    /* Student portal text from the database, in the current language (falls back to English, then to $default). */
    function nxr_t(string $key, string $default = ''): string {
        static $all = null;
        if ($all === null) {
            $all = [];
            try {
                foreach (nxr_q("SELECT * FROM student_portal_texts") as $r) { $all[$r['text_key']] = $r; }
            } catch (Throwable $e) { /* table not created yet */ }
        }
        $row = $all[$key] ?? null;
        if (!$row) { return $default !== '' ? $default : $key; }
        $v = trim((string)($row['value_' . nxr_lang()] ?? ''));
        if ($v === '') { $v = trim((string)$row['value_en']); }
        return $v !== '' ? $v : ($default !== '' ? $default : $key);
    }

    /* Translate a stored English value (gender, academic status, "Spring 2024"). */
    function nxr_tv(string $value): string {
        $map = ['Male' => 'gender_male', 'Female' => 'gender_female', 'Other' => 'gender_other',
                'Active' => 'status_active', 'Graduated' => 'status_graduated', 'On Leave' => 'status_on_leave', 'Suspended' => 'status_suspended',
                'Undergraduate' => 'level_ug', 'Postgraduate' => 'level_pg'];
        if (isset($map[$value])) { return nxr_t($map[$value], $value); }
        if (preg_match('/^(Spring|Summer|Fall)\s+(\d{4})$/', $value, $m)) {
            return nxr_t('term_' . strtolower($m[1]), $m[1]) . ' ' . $m[2];
        }
        return $value;
    }

    /* ---------- translation helpers for enrollment / fees / routine / exam pages ---------- */

    /* nxr_t() with {placeholders}. Values must already be HTML-safe when the text is printed raw. */
    function nxr_tf(string $key, string $default = '', array $r = []): string {
        $s = nxr_t($key, $default);
        foreach ($r as $k => $v) { $s = str_replace('{' . $k . '}', (string)$v, $s); }
        return $s;
    }

    /* 08 Dec 2026 / Tue, 08 Dec 2026 with month and weekday names in the current language. */
    function nxr_date($ts, bool $weekday = false): string {
        $t = is_numeric($ts) ? (int)$ts : strtotime((string)$ts);
        if (!$t) { return ''; }
        $out = date('d', $t) . ' ' . nxr_t('mon_' . (int)date('n', $t), date('M', $t)) . ' ' . date('Y', $t);
        return $weekday ? nxr_t('wd_' . (int)date('w', $t), date('D', $t)) . ', ' . $out : $out;
    }

    /* 9:00 AM (English, Bangla) or 09:00 (French, Spanish, Russian). */
    function nxr_time($t): string {
        $ts = $t ? strtotime((string)$t) : 0;
        if (!$ts) { return ''; }
        if (in_array(nxr_lang(), ['fr', 'es', 'ru'], true)) { return date('H:i', $ts); }
        return date('g:i', $ts) . ' ' . nxr_t('time_' . strtolower(date('A', $ts)), date('A', $ts));
    }

    function nxr_datetime($t): string {
        $ts = strtotime((string)$t);
        return $ts ? nxr_date($ts) . ', ' . nxr_time(date('H:i:s', $ts)) : '';
    }

    /* "Semester 1 - Spring 2027" / "Spring 2027" in the current language. */
    function nxr_sem_name(string $name): string {
        if (nxr_lang() === 'en') { return $name; }
        if (preg_match('/^Semester\s+(\d+)\s*-\s*(Spring|Summer|Fall)\s+(\d{4})$/i', $name, $m)) {
            return nxr_t('sem_word', 'Semester') . ' ' . $m[1] . ' - ' . nxr_t('term_' . strtolower($m[2]), $m[2]) . ' ' . $m[3];
        }
        if (preg_match('/^Semester\s+(\d+)$/i', $name, $m)) { return nxr_t('sem_word', 'Semester') . ' ' . $m[1]; }
        return nxr_tv($name);
    }

    /* "Room 101" / "CSE Lab 1" in the current language. */
    function nxr_room(string $room): string {
        $room = trim($room);
        if ($room === '' || nxr_lang() === 'en') { return $room; }
        if (preg_match('/^Room\s+(.+)$/i', $room, $m)) { return nxr_t('room_word', 'Room') . ' ' . $m[1]; }
        if (preg_match('/^(.+?)\s+Lab\s+(.+)$/i', $room, $m)) { return $m[1] . ' ' . nxr_t('lab_word', 'Lab') . ' ' . $m[2]; }
        if (preg_match('/^Lab\s+(.+)$/i', $room, $m)) { return nxr_t('lab_word', 'Lab') . ' ' . $m[1]; }
        return $room;
    }

    /* All department courses once: by id and by "department|code". */
    function nxr_courses_map(): array {
        static $map = null;
        if ($map === null) {
            $map = ['id' => [], 'code' => []];
            try {
                foreach (nxr_q("SELECT id, department_id, course_code, name_en, name_bn, name_fr, name_es, name_ru FROM department_courses") as $r) {
                    $map['id'][(int)$r['id']] = $r;
                    $map['code'][strtolower($r['department_id'] . '|' . $r['course_code'])] = $r;
                }
            } catch (Throwable $e) { /* table missing */ }
        }
        return $map;
    }

    function nxr_course_name(?array $c, string $fallback): string {
        $l = nxr_lang();
        if ($c) {
            $v = trim((string)($c['name_' . $l] ?? ''));
            if ($v !== '') { return $v; }
        }
        return $fallback;
    }

    /* Course title of a class_routine / exam_schedule row: own translation, else the department course, else stored title. */
    function nxr_row_course_title(array $row): string {
        $l = nxr_lang();
        $base = (string)($row['course_title'] ?? '');
        if ($l === 'en') { return $base; }
        $v = trim((string)($row['course_title_' . $l] ?? ''));
        if ($v !== '') { return $v; }
        $c = nxr_courses_map()['code'][strtolower(($row['department_id'] ?? '') . '|' . ($row['course_code'] ?? ''))] ?? null;
        return nxr_course_name($c, $base);
    }

    /* Course title of an enrollment item / curriculum row by course id. */
    function nxr_course_title_by_id(int $id, string $fallback): string {
        if (nxr_lang() === 'en') { return $fallback; }
        return nxr_course_name(nxr_courses_map()['id'][$id] ?? null, $fallback);
    }

    /* Teacher name / designation in the current language (faculty_members.translations). */
    function nxr_faculty(?int $id, string $field, string $fallback): string {
        static $rows = null;
        if (nxr_lang() === 'en' || !$id) { return $fallback; }
        if ($rows === null) {
            $rows = [];
            try {
                foreach (nxr_q("SELECT id, name, designation, translations FROM faculty_members") as $r) { $rows[(int)$r['id']] = $r; }
            } catch (Throwable $e) { }
            require_once __DIR__ . '/includes/faculty-i18n.php';
        }
        if (!isset($rows[$id])) { return $fallback; }
        $v = faculty_tr($rows[$id], $field);
        return $v !== '' ? $v : $fallback;
    }

    /* Fee title: own translation, else "Semester fee - <semester>" pattern, else stored title. */
    function nxr_fee_title(array $f): string {
        $l = nxr_lang();
        $t = (string)($f['title'] ?? '');
        if ($l === 'en') { return $t; }
        $v = trim((string)($f['title_' . $l] ?? ''));
        if ($v !== '') { return $v; }
        if (preg_match('/^Semester fee\s*-\s*(.+)$/i', $t, $m)) { return nxr_t('fees_semester_fee', 'Semester fee') . ' - ' . nxr_sem_name($m[1]); }
        return $t;
    }

    /* Fee line label (Tuition, Technology Fee, Scholarship 50% on tuition (REF) ...). */
    function nxr_fee_label(string $label): string {
        $l = nxr_lang();
        if ($l === 'en') { return $label; }
        static $known = ['Tuition' => 'fee_tuition', 'Education & General Fee' => 'fee_edu_general', 'Technology Fee' => 'fee_technology',
                         'Technology & Laboratory Fee' => 'fee_tech_lab', 'Facilities Fee' => 'fee_facilities', 'Library & Learning Resources Fee' => 'fee_library'];
        if (isset($known[$label])) { return nxr_t($known[$label], $label); }
        if (preg_match('/^Scholarship\s+(\d+)%\s+on tuition(?:\s+\((.+)\))?$/i', $label, $m)) {
            return nxr_tf('fee_scholarship_line', $label, ['pct' => $m[1], 'ref' => isset($m[2]) && $m[2] !== '' ? ' (' . $m[2] . ')' : '']);
        }
        static $rows = null;
        if ($rows === null) {
            $rows = [];
            try {
                foreach (nxr_q("SELECT label_en, label_bn, label_fr, label_es, label_ru FROM tuition_rows") as $r) { $rows[strtolower(trim($r['label_en']))] = $r; }
            } catch (Throwable $e) { }
        }
        $r = $rows[strtolower(trim($label))] ?? null;
        return ($r && trim((string)$r['label_' . $l]) !== '') ? $r['label_' . $l] : $label;
    }

    /* Payment method label in the current language. */
    function nxr_method(string $m): string {
        $k = ['credit' => 'm_credit', 'debit' => 'm_debit', 'cash' => 'm_cash', 'bank' => 'm_bank', 'card' => 'm_card', 'mobile' => 'm_mobile'];
        $en = function_exists('en_method_label') ? en_method_label($m) : ucfirst($m);
        return isset($k[$m]) ? nxr_t($k[$m], $en) : $en;
    }

    /* Tuition table name ("Per-credit (Summer)") in the current language. */
    function nxr_rate_table(string $en): string {
        $l = nxr_lang();
        if ($l === 'en' || $en === '') { return $en; }
        try {
            $r = nxr_q("SELECT tab_label_$l AS t FROM tuition_tables WHERE tab_label_en=? LIMIT 1", 's', [$en]);
            if ($r && trim((string)$r[0]['t']) !== '') { return $r[0]['t']; }
        } catch (Throwable $e) { }
        return $en;
    }

    function nxr_departments(string $lang = 'en'): array {
        static $cache = [];
        if (isset($cache[$lang])) { return $cache[$lang]; }
        $col = 'crumb_label_' . (in_array($lang, NXR_LANGS, true) ? $lang : 'en');
        $d = [];
        foreach (nxr_q("SELECT department_id, crumb_label_en, $col AS lbl FROM department_breadcrumbs ORDER BY id") as $r) {
            if (!isset($d[$r['department_id']])) { $d[$r['department_id']] = trim((string)$r['lbl']) !== '' ? $r['lbl'] : $r['crumb_label_en']; }
        }
        return $cache[$lang] = $d;
    }

    function nxr_dept_label(string $id, string $lang = 'en'): string { return nxr_departments($lang)[$id] ?? strtoupper($id); }

    function nxr_program_label(string $dept, string $prog, string $lang = 'en'): string {
        $p = nxr_programs()[$prog][0] ?? strtoupper($prog);
        $d = nxr_dept_label($dept, $lang);
        $pattern = $lang === 'en' ? '{program} in {department}' : nxr_t('program_pattern', '{program} in {department}');
        return strtr($pattern, ['{program}' => $p, '{department}' => $d]);
    }

    /* Number of semesters of a department's UG or PG program (from the curriculum). */
    function nxr_semester_count(string $level): int {
        $codes = array_keys(array_filter(nxr_programs(), fn($p) => $p[1] === $level));
        $in = implode(',', array_fill(0, count($codes), '?'));
        $r = nxr_q("SELECT MAX(c) AS m FROM (SELECT COUNT(*) AS c FROM department_curriculum_semesters WHERE program IN ($in)
                     GROUP BY department_id, program) t", str_repeat('s', count($codes)), $codes);
        return (int)($r[0]['m'] ?? 0) ?: ($level === 'PG' ? 4 : 12);
    }

    function nxr_letter(float $c): string {
        foreach ([[4.0, 'A+'], [3.75, 'A'], [3.5, 'A-'], [3.25, 'B+'], [3.0, 'B'], [2.75, 'B-'], [2.5, 'C+'], [2.25, 'C'], [2.0, 'D']] as $g) {
            if ($c >= $g[0] - 0.00001) { return $g[1]; }
        }
        return 'F';
    }

    function nxr_student_by_code(string $code): ?array {
        $r = nxr_q("SELECT * FROM students WHERE student_id=? LIMIT 1", 's', [$code]);
        return $r[0] ?? null;
    }

    /* Logged-in student: the session may hold the Student ID or the student_accounts row id. */
    function nxr_current_student(): ?array {
        $sid = (string)($_SESSION['student_id'] ?? '');
        if ($sid === '') { return null; }
        $s = nxr_student_by_code($sid);
        if (!$s && ctype_digit($sid)) {
            $acc = nxr_q("SELECT student_id FROM student_accounts WHERE id=? LIMIT 1", 'i', [(int)$sid]);
            if ($acc) { $s = nxr_student_by_code($acc[0]['student_id']); }
        }
        return $s;
    }

    /* All published semesters of a student, each with its courses, GPA and running CGPA. */
    function nxr_transcript(int $studentRef, int $uptoSem = 0, string $lang = 'en'): array {
        $names = [];
        if ($lang !== 'en' && in_array($lang, NXR_LANGS, true)) {
            $dept = nxr_q("SELECT department_id FROM students WHERE id=?", 'i', [$studentRef])[0]['department_id'] ?? '';
            foreach (nxr_q("SELECT course_code, name_$lang AS n FROM department_courses WHERE department_id=?", 's', [$dept]) as $c) {
                if (trim((string)$c['n']) !== '') { $names[strtoupper($c['course_code'])] = $c['n']; }
            }
        }
        $rows = nxr_q("SELECT id, semester_no, session_year FROM student_results
                        WHERE student_ref=? AND status='Published' ORDER BY semester_no", 'i', [$studentRef]);
        $sems = []; $tp = 0.0; $tc = 0.0; $earned = 0.0;
        foreach ($rows as $r) {
            if ($uptoSem && (int)$r['semester_no'] > $uptoSem) { break; }
            $courses = nxr_q("SELECT course_code, course_title, credit, grade, grade_point FROM student_result_courses
                               WHERE result_id=? ORDER BY sort_order, id", 'i', [(int)$r['id']]);
            $cr = 0.0; $pt = 0.0;
            foreach ($courses as &$c) {
                $c['credit'] = (float)$c['credit']; $c['grade_point'] = (float)$c['grade_point'];
                if (isset($names[strtoupper($c['course_code'])])) { $c['course_title'] = $names[strtoupper($c['course_code'])]; }
                $cr += $c['credit']; $pt += $c['credit'] * $c['grade_point'];
                if (!in_array($c['grade'], ['F', 'I'], true)) { $earned += $c['credit']; }
            }
            unset($c);
            $tp += $pt; $tc += $cr;
            $sems[] = [
                'semester_no' => (int)$r['semester_no'],
                'session'     => $r['session_year'],
                'courses'     => $courses,
                'credits'     => $cr,
                'gpa'         => $cr > 0 ? round($pt / $cr, 2) : 0,
                'cgpa'        => $tc > 0 ? round($tp / $tc, 2) : 0,
            ];
        }
        $cgpa = $tc > 0 ? round($tp / $tc, 2) : 0;
        return ['semesters' => $sems, 'completed' => count($sems), 'credits_earned' => $earned,
                'cgpa' => $cgpa, 'letter' => $tc > 0 ? nxr_letter($cgpa) : '-'];
    }

    function nxr_fmt_credit(float $v): string { return fmod($v, 1.0) == 0.0 ? (string)(int)$v : number_format($v, 1); }

    function nxr_h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

    /* Translated text, already HTML-escaped (for echoing inside a page). */
    function nxr_e(string $key, string $default = ''): string { return nxr_h(nxr_t($key, $default)); }

    /* Transcript artwork. Empty settings fall back to the built-in defaults. */
    function nxr_assets(): array {
        static $a = null;
        if ($a !== null) { return $a; }
        $a = ['transcript_logo' => '', 'signature_image' => '', 'seal_image' => '', 'show_seal' => '1'];
        try {
            foreach (nxr_q("SELECT setting_key, value FROM result_settings") as $r) { $a[$r['setting_key']] = trim((string)$r['value']); }
        } catch (Throwable $e) { /* table not created yet: use defaults */ }
        $root = __DIR__ . '/';
        foreach (['transcript_logo', 'signature_image', 'seal_image'] as $k) {
            if ($a[$k] !== '' && !is_file($root . $a[$k])) { $a[$k] = ''; }
        }
        if ($a['signature_image'] === '') { $a['signature_image'] = 'assets/images/transcript/signature-default.png'; }
        if ($a['seal_image'] === '') { $a['seal_image'] = 'assets/images/transcript/seal-default.svg'; }
        return $a;
    }

    /* Logo above the university name: the uploaded image, or the built-in crest. */
    function nxr_logo_html(string $class = 'transcript-crest'): string {
        $logo = nxr_assets()['transcript_logo'];
        if ($logo !== '') {
            return '<img class="' . nxr_h($class) . '" src="' . nxr_h($logo) . '" alt="Nexora University" style="object-fit:contain;width:auto;max-width:240px">';
        }
        return '<svg class="' . nxr_h($class) . '" viewBox="0 0 120 120" xmlns="http://www.w3.org/2000/svg" aria-label="nexora crest">'
             . '<g fill="none" stroke="#7a1026" stroke-width="3"><circle cx="60" cy="60" r="42"/>'
             . '<path d="M30 60c0-16 13-29 30-29s30 13 30 29-13 29-30 29-30-13-30-29z"/></g>'
             . '<path d="M60 28l13 11v15c0 16-9 28-13 31-4-3-13-15-13-31V39l13-11z" fill="#7a1026"/>'
             . '<path d="M60 36v40" stroke="#fff" stroke-width="3"/><path d="M52 50h16" stroke="#fff" stroke-width="3"/></svg>';
    }

    /* Seal + signature shown above the "Controller of Examinations" line. */
    function nxr_sign_html(): string {
        $a = nxr_assets();
        $seal = $a['show_seal'] !== '0'
            ? '<img class="nx-seal" src="' . nxr_h($a['seal_image']) . '" alt="Official seal">' : '';
        return '<div class="nx-sign-art">' . $seal
             . '<img class="nx-signature" src="' . nxr_h($a['signature_image']) . '" alt="Signature"></div>';
    }

    function nxr_sign_css(): string {
        return '<style id="nx-sign-style">'
             . '.nx-sign-art{position:relative;height:112px;min-width:280px;margin-top:6px}'
             . '.nx-sign-art .nx-seal{position:absolute;left:0;bottom:4px;width:98px;height:98px;object-fit:contain;opacity:.9;transform:rotate(-9deg)}'
             . '.nx-sign-art .nx-signature{position:absolute;right:0;bottom:6px;max-width:172px;max-height:72px;object-fit:contain;mix-blend-mode:multiply}'
             . '.transcript-sign .transcript-sign-line{margin-top:0!important}'
             . '@media print{.nx-sign-art .nx-seal,.nx-sign-art .nx-signature{-webkit-print-color-adjust:exact;print-color-adjust:exact}}'
             . '</style>';
    }

    /* Sessions that have at least one published result for this level (for the search form). */
    function nxr_sessions(string $level): array {
        $rows = nxr_q("SELECT DISTINCT r.session_year FROM student_results r JOIN students s ON s.id=r.student_ref
                        WHERE r.status='Published' AND s.level=?", 's', [$level]);
        $list = array_column($rows, 'session_year');
        $order = ['Spring' => 1, 'Summer' => 2, 'Fall' => 3, 'Autumn' => 3, 'Winter' => 4];
        usort($list, function ($a, $b) use ($order) {
            [$ta, $ya] = array_pad(explode(' ', $a, 2), 2, '');
            [$tb, $yb] = array_pad(explode(' ', $b, 2), 2, '');
            return [(int)$yb, $order[$tb] ?? 9] <=> [(int)$ya, $order[$ta] ?? 9];
        });
        return $list;
    }
}

/* ------------------------- public lookup endpoint ------------------------- */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $out = function (array $d, int $code = 200) { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit(); };

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $out(['ok' => false, 'error' => 'POST only.'], 405); }

    /* simple per-session throttle: 15 lookups per 5 minutes */
    $now = time();
    $_SESSION['nxr_hits'] = array_values(array_filter($_SESSION['nxr_hits'] ?? [], fn($t) => $t > $now - 300));
    if (count($_SESSION['nxr_hits']) >= 15) { $out(['ok' => false, 'error' => nxr_t('rp_too_many', 'Too many attempts. Please wait a few minutes and try again.')], 429); }
    $_SESSION['nxr_hits'][] = $now;

    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $in = $_POST; }
    $g = fn($k) => trim((string)($in[$k] ?? ''));
    $lang = nxr_lang();
    $level = $g('level') === 'PG' ? 'PG' : 'UG';
    $sid = $g('student_id'); $reg = $g('reg_no'); $dob = $g('dob'); $batch = $g('batch');
    $dept = $g('department'); $sem = (int)$g('semester'); $session = $g('session');

    if ($sid === '' || $reg === '' || $dob === '' || $dept === '' || $sem < 1 || $session === '') {
        $out(['ok' => false, 'error' => nxr_t('rp_fill_all', 'Please fill in all the fields.')], 422);
    }
    $notFound = ['ok' => false, 'error' => nxr_t('rp_not_found', 'No result found. Please check your information again.')];
    try {
        $s = nxr_student_by_code($sid);
        $norm = fn($v) => preg_replace('/[^a-z0-9]/', '', strtolower((string)$v));
        if (!$s || $s['level'] !== $level || $s['department_id'] !== $dept
            || strcasecmp(trim($s['reg_no']), $reg) !== 0 || (string)$s['dob'] !== $dob
            || ($batch !== '' && $norm($s['batch']) !== $norm($batch))) {
            $out($notFound, 404);
        }
        $res = nxr_q("SELECT session_year FROM student_results WHERE student_ref=? AND semester_no=? AND status='Published'",
                     'ii', [(int)$s['id'], $sem]);
        if (!$res || strcasecmp($res[0]['session_year'], $session) !== 0) { $out($notFound, 404); }

        $t = nxr_transcript((int)$s['id'], $sem, $lang);
        $one = null;
        foreach ($t['semesters'] as $x) { if ($x['semester_no'] === $sem) { $one = $x; } }
        if (!$one) { $out($notFound, 404); }

        $out(['ok' => true, 'student' => [
                'name' => $s['full_name'], 'student_id' => $s['student_id'], 'reg_no' => $s['reg_no'], 'batch' => nxr_tv((string)$s['batch']),
                'department' => nxr_dept_label($s['department_id'], $lang), 'program' => nxr_program_label($s['department_id'], $s['program'], $lang),
                'level' => $level === 'PG' ? nxr_t('rp_pg', 'Graduate') : nxr_t('rp_ug', 'Undergraduate'),
                'academic_status' => nxr_tv((string)$s['academic_status']),
              ],
              'semester' => ['label' => strtr($level === 'PG' ? nxr_t('rp_sem_pg', 'Semester PG-{n}') : nxr_t('rp_sem_ug', 'Semester UG-{n}'), ['{n}' => $sem]),
                             'session' => nxr_tv((string)$one['session']),
                             'gpa' => number_format($one['gpa'], 2), 'courses' => array_map(fn($c) => [
                                 'code' => $c['course_code'], 'title' => $c['course_title'], 'credit' => nxr_fmt_credit($c['credit']),
                                 'grade' => $c['grade'], 'gp' => number_format($c['grade_point'], 2)], $one['courses'])],
              'summary' => ['completed' => $t['completed'], 'credits' => nxr_fmt_credit($t['credits_earned']),
                            'cgpa' => number_format($t['cgpa'], 2), 'letter' => $t['letter']]]);
    } catch (Throwable $e) {
        error_log('[result-api] ' . $e->getMessage());
        $out(['ok' => false, 'error' => nxr_t('rp_unavailable', 'Results are not available right now. Please try again later.')], 500);
    }
}