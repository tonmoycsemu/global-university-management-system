<?php
/* Student portal: download the official transcript (PDF with QR code). */
include("admin/config.php");

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/includes/transcript-lib.php';

try {
    $student = nxr_current_student();
    if (!$student) throw new RuntimeException('No student record.');
    $doc = tr_issue($conn, $student, 'student');
    tr_send_pdf($conn, $doc);
} catch (Throwable $e) {
    error_log('[transcript-pdf] ' . $e->getMessage());
    $_SESSION['tr_flash'] = 'The transcript is not available yet. It can be downloaded once at least one semester result is published.';
    header('Location: student-results.php');
    exit();
}
