<?php
/*
 * Department breadcrumb banner (image + Home / label / title) read from the
 * department_breadcrumbs table. Managed in admin > Banner Category > Department Banner.
 *
 * Usage:  $bc = dept_breadcrumb($conn, 'english');
 * Returns already-escaped values: image, home, label, title.
 */
if (!function_exists('dept_breadcrumb')) {
    function dept_breadcrumb($conn, $department_id)
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $lang = $_SESSION['lang'] ?? 'en';
        if (!in_array($lang, ['en', 'bn', 'es', 'fr', 'ru'], true)) {
            $lang = 'en';
        }

        $default_image = 'assets/images/banner/breadcrumb.jpg';
        $row = null;

        try {
            $stmt = mysqli_prepare($conn, "SELECT * FROM department_breadcrumbs WHERE department_id=? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "s", $department_id);
            mysqli_stmt_execute($stmt);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
            mysqli_stmt_close($stmt);
        } catch (Throwable $e) {
            $row = null;
        }

        $pick = function ($field) use ($row, $lang) {
            if (!$row) return '';
            $v = trim((string)($row["crumb_{$field}_{$lang}"] ?? ''));
            if ($v === '') $v = trim((string)($row["crumb_{$field}_en"] ?? ''));
            return $v;
        };

        $image = trim((string)($row['banner_image'] ?? ''));
        if ($image === '') $image = $default_image;
        // keep the value safe inside url('...')
        $image = str_replace([' ', "'", '"', '(', ')'], ['%20', '%27', '%22', '%28', '%29'], $image);

        $h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };

        return [
            'image' => $h($image),
            'home'  => $h($pick('home') !== '' ? $pick('home') : 'Home'),
            'label' => $h($pick('label') !== '' ? $pick('label') : strtoupper($department_id)),
            'title' => $h($pick('title') !== '' ? $pick('title') : strtoupper($department_id)),
        ];
    }
}
