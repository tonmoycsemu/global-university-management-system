<?php
/* =====================================================================
   Official transcript with QR verification
   - Every issued transcript gets a number like NXT-2026-1A2B3C4D
   - The transcript data is saved with the number (snapshot), so the
     verify page always shows what the paper said on the day of issue
   - If the student's results have not changed, the same number is
     reused (no new number for every download)
   Used by: transcript-pdf.php (student), admin/transcripts.php (admin),
            verify.php (public check)
   ===================================================================== */

require_once dirname(__DIR__) . '/admin/config.php';
require_once dirname(__DIR__) . '/result-api.php';
require_once __DIR__ . '/exam/lib.php';   // NxPdf, NxQr, exam_site_url(), ex_row(), ex_rows(), ex_exec()

const TR_PREFIX = 'NXT';

/* Creates the table the first time it is needed. */
function tr_ensure_schema($conn)
{
    static $done = false;
    if ($done) return;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `student_documents` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `doc_no` VARCHAR(24) NOT NULL,
        `kind` VARCHAR(20) NOT NULL DEFAULT 'transcript',
        `student_ref` INT NOT NULL,
        `student_code` VARCHAR(50) NOT NULL,
        `snapshot` MEDIUMTEXT NOT NULL,
        `data_hash` CHAR(64) NOT NULL,
        `issued_at` DATETIME NOT NULL,
        `issued_by` VARCHAR(120) NOT NULL DEFAULT 'student',
        `download_count` INT NOT NULL DEFAULT 0,
        `revoked` TINYINT(1) NOT NULL DEFAULT 0,
        `revoked_at` DATETIME NULL,
        `revoke_reason` VARCHAR(255) NULL,
        UNIQUE KEY `u_doc_no` (`doc_no`),
        KEY `k_student` (`student_ref`, `data_hash`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

/* The student's published record, always in English (the official language of the paper). */
function tr_snapshot(array $s)
{
    $t = nxr_transcript((int)$s['id'], 0, 'en');
    $lvl = ($s['level'] ?? 'UG') === 'PG' ? 'PG' : 'UG';
    $sems = [];
    foreach ($t['semesters'] as $m) {
        $courses = [];
        foreach ($m['courses'] as $c) {
            $courses[] = [
                'code'   => (string)$c['course_code'],
                'title'  => (string)$c['course_title'],
                'credit' => nxr_fmt_credit((float)$c['credit']),
                'grade'  => (string)$c['grade'],
                'gp'     => number_format((float)$c['grade_point'], 2),
            ];
        }
        $sems[] = [
            'label'   => $lvl . '-' . (int)$m['semester_no'],
            'session' => (string)$m['session'],
            'gpa'     => number_format((float)$m['gpa'], 2),
            'cgpa'    => number_format((float)$m['cgpa'], 2),
            'credits' => nxr_fmt_credit((float)$m['credits']),
            'courses' => $courses,
        ];
    }
    return [
        'student' => [
            'name'       => (string)$s['full_name'],
            'student_id' => (string)$s['student_id'],
            'reg_no'     => (string)($s['reg_no'] ?? ''),
            'batch'      => (string)($s['batch'] ?? ''),
            'department' => nxr_dept_label((string)$s['department_id'], 'en'),
            'program'    => nxr_program_label((string)$s['department_id'], (string)$s['program'], 'en'),
            'level'      => $lvl === 'PG' ? 'Postgraduate' : 'Undergraduate',
            'status'     => (string)($s['academic_status'] ?: 'Active'),
        ],
        'semesters' => $sems,
        'summary' => [
            'completed' => (int)$t['completed'],
            'credits'   => nxr_fmt_credit((float)$t['credits_earned']),
            'cgpa'      => number_format((float)$t['cgpa'], 2),
            'letter'    => (string)$t['letter'],
        ],
    ];
}

function tr_hash(array $snap)
{
    return hash('sha256', json_encode($snap, JSON_UNESCAPED_UNICODE));
}

function tr_new_doc_no($conn)
{
    for ($i = 0; $i < 5; $i++) {
        $no = TR_PREFIX . '-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        if (!ex_row($conn, 'SELECT id FROM student_documents WHERE doc_no = ?', 's', [$no])) return $no;
    }
    throw new RuntimeException('Could not create a document number.');
}

/* Returns the transcript row for this student: the last valid one if the results did not change,
   otherwise a new one. Throws when the student has no published result yet. */
function tr_issue($conn, array $student, $issuedBy = 'student')
{
    tr_ensure_schema($conn);
    $snap = tr_snapshot($student);
    if (!$snap['semesters']) throw new RuntimeException('No published results yet.');
    $hash = tr_hash($snap);
    $same = ex_row(
        $conn,
        'SELECT * FROM student_documents WHERE student_ref = ? AND kind = ? AND data_hash = ? AND revoked = 0 ORDER BY id DESC LIMIT 1',
        'iss',
        [(int)$student['id'], 'transcript', $hash]
    );
    if ($same) return $same;

    $no = tr_new_doc_no($conn);
    ex_exec(
        $conn,
        'INSERT INTO student_documents (doc_no, kind, student_ref, student_code, snapshot, data_hash, issued_at, issued_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        'ssisssss',
        [$no, 'transcript', (int)$student['id'], (string)$student['student_id'], json_encode($snap, JSON_UNESCAPED_UNICODE), $hash, date('Y-m-d H:i:s'), substr((string)$issuedBy, 0, 120)]
    );
    return ex_row($conn, 'SELECT * FROM student_documents WHERE doc_no = ?', 's', [$no]);
}

function tr_find($conn, $docNo)
{
    tr_ensure_schema($conn);
    return ex_row($conn, 'SELECT * FROM student_documents WHERE doc_no = ?', 's', [strtoupper(trim((string)$docNo))]);
}

/* true when the student's current published results differ from the paper */
function tr_is_outdated($conn, array $doc)
{
    try {
        $s = ex_row($conn, 'SELECT * FROM students WHERE id = ?', 'i', [(int)$doc['student_ref']]);
        return $s ? tr_hash(tr_snapshot($s)) !== $doc['data_hash'] : false;
    } catch (Throwable $e) {
        return false;
    }
}

function tr_count_download($conn, array $doc)
{
    ex_exec($conn, 'UPDATE student_documents SET download_count = download_count + 1 WHERE id = ?', 'i', [(int)$doc['id']]);
}

/* ---------------------------------------------------------------- PDF */

/* writes $s at x,y; shrinks the font (down to $min pt), then cuts with "..." so it fits in $w mm */
function tr_fit(NxPdf $p, $x, $y, $w, $s, $family, $style, $size, $min = 7, $align = 'L')
{
    $s = (string)$s;
    for ($sz = $size; $sz >= $min; $sz -= 0.5) {
        $p->setFont($family, $style, $sz);
        if ($p->width($s) <= $w) break;
    }
    if ($p->width($s) > $w) {
        while ($s !== '' && $p->width($s . '...') > $w) $s = mb_substr($s, 0, -1, 'UTF-8');
        $s = rtrim($s) . '...';
    }
    if ($align === 'R') return $p->textRight($x + $w, $y, $s);
    if ($align === 'C') return $p->textCenter($y, $s, $x, $w);
    return $p->text($x, $y, $s);
}

/* Logo, signature and seal: the ones uploaded in Admin > Results > Semester-wise Result > Transcript design.
   Only PNG and JPEG can go into the PDF; anything else falls back to the built-in files. */
function tr_art($key)
{
    $root = dirname(__DIR__) . '/';
    $a = nxr_assets();
    $rel = (string)($a[$key] ?? '');
    $ok = function ($rel) use ($root) {
        return $rel !== '' && is_file($root . $rel) && in_array(@getimagesize($root . $rel)[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true);
    };
    if ($key === 'show_seal') return ($a['show_seal'] ?? '1') !== '0';
    if ($ok($rel)) return $root . $rel;
    $fallback = ['transcript_logo' => 'assets/images/exam/logo-cert.jpg', 'signature_image' => 'assets/images/exam/sign-cert.jpg'][$key] ?? '';
    return $ok($fallback) ? $root . $fallback : '';
}

/* image fitted inside a box (keeps the ratio); $align: 'C' centre, 'B' bottom-centre */
function tr_place(NxPdf $p, $file, $x, $y, $bw, $bh, $align = 'C')
{
    if ($file === '') return;
    $sz = NxPdf::imageSize($file);
    if (!$sz || !$sz[0] || !$sz[1]) return;
    $w = $bw;
    $h = $bw * $sz[1] / $sz[0];
    if ($h > $bh) { $h = $bh; $w = $bh * $sz[0] / $sz[1]; }
    $ix = $x + ($bw - $w) / 2;
    $iy = $align === 'B' ? $y + $bh - $h : $y + ($bh - $h) / 2;
    $p->image($file, $ix, $iy, $w, $h);
}

function tr_page(NxPdf $p, $docNo, $pageNo, $total = 0)
{
    $p->addPage();
    $p->setDrawColor(15, 29, 58)->setLineWidth(1.2)->rect(8, 8, 194, 281);
    $p->setDrawColor(201, 155, 50)->setLineWidth(0.4)->rect(11, 11, 188, 275);
    $p->setTextColor(120)->setFont('helvetica', '', 7.5)->textCenter(283, 'Document No: ' . $docNo . '   |   Page ' . $pageNo . ($total ? ' of ' . $total : ''));
    if ($pageNo === 1) {
        tr_place($p, tr_art('transcript_logo'), 65, 15, 80, 36);
        $p->setTextColor(15, 29, 58)->setFont('times', 'B', 21)->textCenter(58, 'Official Academic Transcript');
        $p->setTextColor(120, 98, 40)->setFont('helvetica', '', 10.5)->textCenter(65, 'Office of the Controller of Examinations - Nexora University');
        $p->setDrawColor(201, 155, 50)->setLineWidth(0.5)->line(60, 69, 150, 69);
        return 76;
    }
    $p->setTextColor(15, 29, 58)->setFont('times', 'B', 12)->text(18, 22, 'Nexora University - Official Academic Transcript');
    $p->setTextColor(100)->setFont('helvetica', '', 8)->textRight(192, 22, 'continued');
    $p->setDrawColor(201, 155, 50)->setLineWidth(0.4)->line(18, 25, 192, 25);
    return 33;
}

function tr_sem_head(NxPdf $p, $y, array $m, $cont)
{
    $p->setFillColor(244, 246, 251)->setDrawColor(211, 218, 230)->setLineWidth(0.3)->rect(18, $y, 174, 8, 'FD');
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 10)->text(22, $y + 5.6, 'Semester ' . $m['label'] . ($cont ? ' (continued)' : ''));
    $p->setTextColor(60)->setFont('helvetica', '', 8.5)->textRight(189, $y + 5.6, 'Session: ' . $m['session'] . '     GPA: ' . $m['gpa'] . '     CGPA: ' . $m['cgpa']);
    $y += 13;
    $p->setTextColor(100)->setFont('helvetica', 'B', 7.5);
    $p->textRight(27, $y, '#');
    $p->text(31, $y, 'COURSE CODE');
    $p->text(57, $y, 'COURSE TITLE');
    $p->textRight(150, $y, 'CREDIT');
    $p->textCenter($y, 'GRADE', 152, 16);
    $p->textRight(189, $y, 'GRADE POINT');
    $p->setDrawColor(201, 155, 50)->setLineWidth(0.3)->line(20, $y + 1.8, 190, $y + 1.8);
    return $y + 6.5;
}

/* PDF bytes of an issued transcript (built from the saved snapshot).
   Built twice: the first run only counts the pages for "Page x of y". */
function tr_pdf($conn, array $doc, $total = 0)
{
    if (!$total) {
        $GLOBALS['tr_pages'] = 0;
        tr_pdf($conn, $doc, -1);
        return tr_pdf($conn, $doc, (int)$GLOBALS['tr_pages']);
    }
    if ($total < 0) $total = 0;
    $snap = json_decode((string)$doc['snapshot'], true) ?: [];
    $st = $snap['student'] ?? [];
    $no = $doc['doc_no'];
    $p = new NxPdf();
    $p->setTitle('Official Academic Transcript - ' . $no);
    $page = 1;
    $y = tr_page($p, $no, $page, $total);

    /* student details */
    $rows = [
        ['Student Name', $st['name'] ?? '', 'Student ID', $st['student_id'] ?? ''],
        ['Department', $st['department'] ?? '', 'Registration No.', ($st['reg_no'] ?? '') !== '' ? $st['reg_no'] : '-'],
        ['Program', $st['program'] ?? '', 'Batch', ($st['batch'] ?? '') !== '' ? $st['batch'] : '-'],
        ['Level', $st['level'] ?? '', 'Academic Status', $st['status'] ?? ''],
    ];
    $p->setFillColor(250, 251, 253)->setDrawColor(221, 226, 234)->setLineWidth(0.3)->rect(18, $y, 174, 30, 'FD');
    $ry = $y + 7;
    foreach ($rows as $r) {
        $p->setTextColor(100)->setFont('helvetica', '', 8)->text(22, $ry, $r[0]);
        $p->setTextColor(20)->setFont('helvetica', 'B', 9.5);
        tr_fit($p, 49, $ry, 56, $r[1], 'helvetica', 'B', 9.5);
        $p->setTextColor(100)->setFont('helvetica', '', 8)->text(110, $ry, $r[2]);
        $p->setTextColor(20);
        tr_fit($p, 138, $ry, 52, $r[3], 'helvetica', 'B', 9.5);
        $ry += 6.6;
    }
    $y += 38;

    /* semesters */
    $limit = 272;
    foreach ($snap['semesters'] ?? [] as $m) {
        $need = 13 + 6.5 + count($m['courses']) * 5.6;
        if ($y + $need > $limit + 5.6 && ($need <= $limit - 40 || $y + 13 + 6.5 + 2 * 5.6 > $limit)) { $y = tr_page($p, $no, ++$page, $total); }
        $y = tr_sem_head($p, $y, $m, false);
        foreach ($m['courses'] as $i => $c) {
            if ($y > $limit) {
                $y = tr_page($p, $no, ++$page, $total);
                $y = tr_sem_head($p, $y, $m, true);
            }
            $p->setTextColor(30)->setFont('helvetica', '', 9);
            $p->textRight(27, $y, (string)($i + 1));
            tr_fit($p, 31, $y, 24, $c['code'], 'helvetica', '', 9);
            tr_fit($p, 57, $y, 80, $c['title'], 'helvetica', '', 9);
            $p->setFont('helvetica', '', 9)->textRight(150, $y, $c['credit']);
            $p->setFont('helvetica', 'B', 9)->textCenter($y, $c['grade'], 152, 16);
            $p->setFont('helvetica', '', 9)->textRight(189, $y, $c['gp']);
            $y += 5.6;
        }
        $y += 4;
    }

    /* summary + grading scale + signature block (needs the bottom of a page) */
    if ($y > 196) { $y = tr_page($p, $no, ++$page, $total); }
    $sum = $snap['summary'] ?? [];
    $boxes = [['COMPLETED SEMESTERS', $sum['completed'] ?? 0], ['CREDITS EARNED', $sum['credits'] ?? 0], ['CGPA', $sum['cgpa'] ?? '0.00'], ['FINAL GRADE', $sum['letter'] ?? '-']];
    foreach ($boxes as $i => $b) {
        $bx = 18 + $i * 44;
        $p->setFillColor(252, 248, 240)->setDrawColor(221, 210, 180)->setLineWidth(0.3)->rect($bx, $y, 42, 18, 'FD');
        $p->setTextColor(110)->setFont('helvetica', '', 7)->textCenter($y + 6, $b[0], $bx, 42);
        $p->setTextColor(122, 16, 38)->setFont('helvetica', 'B', 14)->textCenter($y + 14, (string)$b[1], $bx, 42);
    }
    $y += 25;
    $p->setTextColor(90)->setFont('helvetica', '', 7.5);
    $y = $p->paragraph(18, $y, 174, 4, 'Grading scale: A+ 80-100 (4.00), A 75-79 (3.75), A- 70-74 (3.50), B+ 65-69 (3.25), B 60-64 (3.00), B- 55-59 (2.75), C+ 50-54 (2.50), C 45-49 (2.25), D 40-44 (2.00), F below 40 (0.00), I Incomplete (0.00).');
    $p->paragraph(18, $y, 174, 4, 'This transcript lists the results published up to the date of issue. Any alteration makes it invalid. Its authenticity can be checked by scanning the QR code or by entering the document number on the verification page.');

    $url = exam_verify_url($conn, $no);
    $p->qr(NxQr::matrix($url, 'M'), 20, 236, 30);
    $p->setTextColor(60)->setFont('helvetica', '', 8)->text(20, 270, 'Scan to verify, or open:');
    $p->setFont('helvetica', '', 7.5)->text(20, 274, $url);
    $p->setFont('helvetica', 'B', 9)->setTextColor(15, 29, 58)->text(56, 244, 'Document No: ' . $no);
    $p->setFont('helvetica', '', 9)->setTextColor(60)->text(56, 250, 'Issued: ' . date('j F Y', strtotime($doc['issued_at'])));
    if (tr_art('show_seal')) tr_place($p, tr_art('seal_image'), 113, 232, 25, 25);
    tr_place($p, tr_art('signature_image'), 142, 234, 46, 19, 'B');
    $p->setDrawColor(120)->setLineWidth(0.3)->line(140, 254, 190, 254);
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 9.5)->textCenter(259, 'Controller of Examinations', 140, 50);
    $p->setTextColor(90)->setFont('helvetica', '', 8.5)->textCenter(264, 'Nexora University', 140, 50);

    $GLOBALS['tr_pages'] = $page;
    return $p->output();
}

/* sends the PDF to the browser */
function tr_send_pdf($conn, array $doc)
{
    $pdf = tr_pdf($conn, $doc);
    tr_count_download($conn, $doc);
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="transcript-' . $doc['doc_no'] . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}
