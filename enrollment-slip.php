<?php
/* Student portal: download the Enrollment Slip (PDF with QR) of a confirmed, fully paid enrollment. */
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
    $en = $student ? en_get($conn, (int) ($_GET['id'] ?? 0)) : null;
    if (!$en || (int) $en['student_ref'] !== (int) $student['id']) throw new RuntimeException('Not found.');
    if ($en['fee_id']) $en = en_sync_fee($conn, $en['fee_id']);
    if ($en['status'] !== 'confirmed') {
        um_flash('error', nxr_t('en_slip_after_pay', 'The Enrollment Slip is available after the semester fee is paid in full.'));
        header('Location: course-enrollment.php');
        exit();
    }
    en_send_slip($conn, $en);
} catch (Throwable $e) {
    error_log('[enrollment-slip] ' . $e->getMessage());
    um_flash('error', nxr_t('en_slip_fail', 'The Enrollment Slip could not be created. Please try again.'));
    header('Location: course-enrollment.php');
    exit();
}
