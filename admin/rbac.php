<?php

const RBAC_ROLES = [
    'admin'      => 'Administrator',
    'admission'  => 'Admission Officer',
    'department' => 'Department Staff',
    'finance'    => 'Finance Staff',
    'faculty'    => 'Faculty / Teacher',
];

const RBAC_PAGES = [
    'index.php' => ['*'], 'security.php' => ['*'], 'logout.php' => ['*'], 'login.php' => ['*'],
    'forgot-password.php' => ['*'], 'reset-password.php' => ['*'],

    /* admission officer */
    'web-apply-ug-list.php' => ['admission'], 'web-apply-pg-list.php' => ['admission'],
    'intl-student-users-list.php' => ['admission'], 'student-registration-requests.php' => ['admission'],
    'student-users-list.php' => ['admission'], 'web-scholarship-applicants.php' => ['admission', 'finance'],
    'leftside-notice.php' => ['admission', 'department'], 'rightside-notice.php' => ['admission', 'department'],

    /* finance */
    'web-payment-list.php' => ['finance'], 'student-fees.php' => ['finance'], 'course-enrollments.php' => ['finance', 'department'],
    'tuitionintro.php' => ['finance'], 'flat-rate.php' => ['finance'], 'per-credit-rate.php' => ['finance'],

    /* department staff */
    'programs.php' => ['department'], 'courses-list.php' => ['department'], '*-curriculum.php' => ['department'],
    'semesters.php' => ['department'], 'routine-manager.php' => ['department', 'faculty'],
    'exam-schedule.php' => ['department', 'faculty'], 'faculty-courses.php' => ['department'],
    'faculty-members.php' => ['department'], 'faculty-add.php' => ['department'], 'staff-edit.php' => ['department'],
    'students-list.php' => ['department', 'admission'],

    /* results: department staff and faculty */
    'students-result-semester.php' => ['department', 'faculty'], 'transcripts.php' => ['department', 'faculty'],
];


const RBAC_MENU = [
    'index.php' => ['Dashboard', 'fa-gauge-high'],
    'web-apply-ug-list.php' => ['Apply UG\'s List', 'fa-graduation-cap'],
    'web-apply-pg-list.php' => ['Apply PG\'s List', 'fa-user-graduate'],
    'intl-student-users-list.php' => ['Intl Users List', 'fa-earth-americas'],
    'student-registration-requests.php' => ['Student Requests', 'fa-user-check'],
    'student-users-list.php' => ['Student Accounts', 'fa-users'],
    'web-scholarship-applicants.php' => ['Scholarship List', 'fa-award'],
    'student-fees.php' => ['Student Fees', 'fa-money-bill-wave'],
    'course-enrollments.php' => ['Course Enrollments', 'fa-book-open-reader'],
    'web-payment-list.php' => ['Payment List', 'fa-credit-card'],
    'tuitionintro.php' => ['Tuition Fees', 'fa-sack-dollar'],
    'programs.php' => ['Programs', 'fa-book'],
    'courses-list.php' => ['Courses', 'fa-book-open'],
    'semesters.php' => ['Semesters', 'fa-calendar-days'],
    'routine-manager.php' => ['Class Routine', 'fa-table-list'],
    'exam-schedule.php' => ['Exam Schedule', 'fa-pen-to-square'],
    'faculty-members.php' => ['Faculty Members', 'fa-chalkboard-user'],
    'faculty-courses.php' => ['Faculty Courses', 'fa-link'],
    'staff-edit.php' => ['Staff', 'fa-people-group'],
    'students-list.php' => ['Students', 'fa-user-graduate'],
    'students-result-semester.php' => ['Results', 'fa-square-poll-vertical'],
    'transcripts.php' => ['Transcripts', 'fa-file-lines'],
    'leftside-notice.php' => ['Notices (left)', 'fa-bullhorn'],
    'rightside-notice.php' => ['Notices (right)', 'fa-bell'],
    'security.php' => ['Security', 'fa-shield-halved'],
    'logout.php' => ['Logout', 'fa-right-from-bracket'],
];

function rbac_roles_for_page($script)
{
    foreach (RBAC_PAGES as $pattern => $roles) {
        if ($pattern === $script || (strpos($pattern, '*') !== false && fnmatch($pattern, $script))) return $roles;
    }
    return [];   /* not listed: admin only */
}

function rbac_can($role, $script)
{
    if ($role === 'admin') return true;
    $roles = rbac_roles_for_page($script);
    return in_array('*', $roles, true) || in_array($role, $roles, true);
}

function rbac_role()
{
    global $RBAC_CURRENT_ROLE;
    return $RBAC_CURRENT_ROLE ?? 'admin';
}

/* ---------- database upgrade (idempotent) ---------- */

function um_col_exists($conn, $table, $col)
{
    $t = mysqli_real_escape_string($conn, $table);
    $c = mysqli_real_escape_string($conn, $col);
    $r = mysqli_query($conn, "SHOW COLUMNS FROM `$t` LIKE '$c'");
    return $r && mysqli_num_rows($r) > 0;
}

function um_table_exists($conn, $table)
{
    $t = mysqli_real_escape_string($conn, $table);
    $r = mysqli_query($conn, "SHOW TABLES LIKE '$t'");
    return $r && mysqli_num_rows($r) > 0;
}

function um_ensure_schema($conn)
{
    if (($_SESSION['um_schema_v'] ?? 0) >= 2) return;
    try {
        if (um_table_exists($conn, 'admins') && !um_col_exists($conn, 'admins', 'role')) {
            mysqli_query($conn, "ALTER TABLE admins ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'admin'");
        }
        if (um_table_exists($conn, 'scholarship_applications') && !um_col_exists($conn, 'scholarship_applications', 'approved_percent')) {
            mysqli_query($conn, "ALTER TABLE scholarship_applications ADD COLUMN approved_percent TINYINT UNSIGNED NULL DEFAULT NULL");
        }
        if (um_table_exists($conn, 'student_result_courses') && !um_col_exists($conn, 'student_result_courses', 'marks')) {
            mysqli_query($conn, "ALTER TABLE student_result_courses ADD COLUMN marks DECIMAL(5,2) NULL DEFAULT NULL");
        }

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS semesters (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            session_year VARCHAR(40) NOT NULL DEFAULT '',
            semester_no TINYINT NULL DEFAULT NULL,
            start_date DATE NULL, end_date DATE NULL,
            status ENUM('upcoming','active','completed') NOT NULL DEFAULT 'upcoming',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS class_routine (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            department_id VARCHAR(50) NOT NULL,
            semester_id INT(11) NULL DEFAULT NULL,
            course_code VARCHAR(100) NOT NULL,
            course_title VARCHAR(255) NOT NULL DEFAULT '',
            faculty_id INT(11) NULL DEFAULT NULL,
            teacher_name VARCHAR(255) NOT NULL DEFAULT '',
            day_of_week ENUM('Sat','Sun','Mon','Tue','Wed','Thu','Fri') NOT NULL,
            start_time TIME NOT NULL, end_time TIME NOT NULL,
            room VARCHAR(60) NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_cr_dept (department_id), KEY idx_cr_sem (semester_id), KEY idx_cr_fac (faculty_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS exam_schedule (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            department_id VARCHAR(50) NOT NULL,
            semester_id INT(11) NULL DEFAULT NULL,
            course_code VARCHAR(100) NOT NULL,
            course_title VARCHAR(255) NOT NULL DEFAULT '',
            exam_type ENUM('Quiz','Midterm','Final','Viva','Other') NOT NULL DEFAULT 'Final',
            exam_date DATE NOT NULL, start_time TIME NOT NULL, end_time TIME NOT NULL,
            room VARCHAR(60) NOT NULL DEFAULT '',
            notes VARCHAR(255) NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_es_dept (department_id), KEY idx_es_sem (semester_id), KEY idx_es_date (exam_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS student_fees (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            student_ref INT(11) NOT NULL,
            semester_id INT(11) NULL DEFAULT NULL,
            title VARCHAR(150) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            due_date DATE NULL,
            created_by VARCHAR(100) NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_sf_student (student_ref)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS fee_payments (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            fee_id INT(11) NOT NULL,
            student_ref INT(11) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            method VARCHAR(20) NOT NULL DEFAULT 'cash',
            card_last4 CHAR(4) NULL DEFAULT NULL,
            txn_ref VARCHAR(40) NOT NULL,
            received_by VARCHAR(100) NOT NULL DEFAULT '',
            note VARCHAR(255) NOT NULL DEFAULT '',
            paid_at DATETIME NOT NULL,
            KEY idx_fp_fee (fee_id), KEY idx_fp_student (student_ref),
            CONSTRAINT fk_fp_fee FOREIGN KEY (fee_id) REFERENCES student_fees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS faculty_courses (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            faculty_id INT(11) NOT NULL,
            course_id INT(11) NOT NULL,
            semester_id INT(11) NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fc (faculty_id, course_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        /* translation columns (Bangla, French, Spanish, Russian) for routine, exam schedule and fees */
        foreach (['class_routine' => ['course_title' => 255], 'exam_schedule' => ['course_title' => 255, 'notes' => 255], 'student_fees' => ['title' => 150]] as $tbl => $cols) {
            if (!um_table_exists($conn, $tbl)) continue;
            foreach ($cols as $c => $len) {
                foreach (['bn', 'fr', 'es', 'ru'] as $l) {
                    if (!um_col_exists($conn, $tbl, $c . '_' . $l)) {
                        mysqli_query($conn, "ALTER TABLE `$tbl` ADD COLUMN `{$c}_{$l}` VARCHAR($len) NULL DEFAULT NULL");
                    }
                }
            }
        }

        $_SESSION['um_schema_v'] = 2;
    } catch (Throwable $e) {
        error_log('[um_ensure_schema] ' . $e->getMessage());
    }
}



function rbac_enforce($conn)
{
    global $RBAC_CURRENT_ROLE;
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (strpos($script, '/admin/') === false) return;            
    if (empty($_SESSION['admin_id'])) return;                    

    um_ensure_schema($conn);

    $role = 'admin';
    $st = @mysqli_prepare($conn, "SELECT role FROM admins WHERE id=? LIMIT 1");
    if ($st) {
        $id = (int) $_SESSION['admin_id'];
        mysqli_stmt_bind_param($st, 'i', $id);
        mysqli_stmt_execute($st);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
        if ($row && isset(RBAC_ROLES[$row['role']])) $role = $row['role'];
        elseif ($row) $role = 'faculty';                          
    }
    $RBAC_CURRENT_ROLE = $role;
    $_SESSION['admin_role'] = $role;

    $page = basename($script);
    if (rbac_can($role, $page)) return;

    http_response_code(403);
    $wantsJson = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
                  || $_SERVER['REQUEST_METHOD'] === 'POST');
    if ($wantsJson && $_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Your role is not allowed to do this.']);
        exit();
    }
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Access denied</title>'
       . '<div style="font:16px/1.6 Arial,sans-serif;max-width:520px;margin:12vh auto;padding:0 20px;text-align:center">'
       . '<h2>Access denied</h2><p>Your role (<b>' . htmlspecialchars(RBAC_ROLES[$role], ENT_QUOTES, 'UTF-8') . '</b>) cannot open this page.</p>'
       . '<p><a href="index.php">Back to dashboard</a></p></div>';
    exit();
}
