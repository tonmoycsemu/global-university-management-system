<?php
/* Student portal: Student Financial Statement (all semesters, PDF with QR). */
include("admin/config.php");
if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}
require_once __DIR__ . '/result-api.php';
require_once __DIR__ . '/admin/enroll-lib.php';
en_ensure_schema($conn);

try {
    $student = nxr_current_student();
    if (!$student) throw new RuntimeException('No student record.');
    en_send_statement($conn, $student, 'student');
} catch (Throwable $e) {
    error_log('[financial-statement] ' . $e->getMessage());
    um_flash('error', nxr_t('en_stmt_fail', 'The financial statement is available once you have at least one semester enrollment.'));
    header('Location: course-enrollment.php');
    exit();
}
