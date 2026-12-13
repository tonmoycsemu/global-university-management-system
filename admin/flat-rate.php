<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

mysqli_set_charset($conn, "utf8mb4");
require_once __DIR__ . '/tuition-helpers.php';

$TF_PAGE = 'flat-rate.php';
$TF_TYPE = 'flat';
$TF_LANGS = tf_langs();
$tfDbError = tf_check_tables($conn);

/* Section text fields */
$FR_FIELDS = [
    'flat_title'       => ['Section title', 'Flat-Rate Tuition', true],
    'flat_term'        => ['Term / Year label', 'Fall 2026 – Spring 2027', false],
    'flat_col_charge'  => ['2nd column header', 'Tuition & Fees', true],
    'flat_col_in'      => ['In-State column header', 'In-State (per Semester)', true],
    'flat_col_out'     => ['Out-of-State column header', 'Out-of-State (per Semester)', true],
    'flat_total_label' => ['Total row label', 'Total', true],
    'flat_other_label' => ['"Other fees" label (left cell)', 'Other Fees per Semester', true],
];

function fr_table_exists($conn, $id)
{
    return (bool)tf_rows($conn, "SELECT id FROM tuition_tables WHERE id = ? AND type = 'flat'", 'i', [(int)$id]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($tfDbError !== '') {
        tf_flash('danger', $tfDbError);
        tf_back($TF_PAGE);
    }
    if (!tf_csrf_ok()) {
        tf_flash('danger', 'Your session expired. Please try again.');
        tf_back($TF_PAGE);
    }

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        /* ----- Section text ----- */
        case 'settings_save':
            $values = [];
            foreach ($FR_FIELDS as $base => $f) {
                $values[$base] = tf_post_langs($base);
                if ($f[2] && $values[$base]['en'] === '') {
                    tf_flash('danger', 'English "' . $f[0] . '" is required.');
                    tf_back($TF_PAGE, 'section');
                }
            }
            $currency = trim((string)($_POST['currency_symbol'] ?? ''));
            $ok = tf_save_settings($conn, $TF_TYPE, $values, $currency === '' ? '$' : $currency, $_POST['flat_status'] ?? 'Active');
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Section text saved.' : 'Could not save the section text.');
            tf_back($TF_PAGE, 'section');

        /* ----- Tabs ----- */
        case 'table_save':
            $tab = tf_post_langs('tab_label');
            $col = tf_post_langs('col_first');
            if ($tab['en'] === '' || $col['en'] === '') {
                tf_flash('danger', 'English tab label and first column header are required.');
                tf_back($TF_PAGE, 'tabs');
            }
            $other = tf_post_rows('other', $rowError);
            if ($rowError !== '') {
                tf_flash('danger', $rowError);
                tf_back($TF_PAGE, 'tabs');
            }
            if ($id > 0 && !fr_table_exists($conn, $id)) {
                tf_flash('danger', 'This tab no longer exists.');
                tf_back($TF_PAGE, 'tabs');
            }
            $data = tf_lang_cols('tab_label', $tab) + tf_lang_cols('col_first', $col) + [
                'sort_order' => max(1, (int)($_POST['sort_order'] ?? 1)),
                'status' => tf_status($_POST['status'] ?? 'Active'),
            ];
            if ($id > 0) {
                $ok = tf_update($conn, 'tuition_tables', $data, "id = ? AND type = 'flat'", 'i', [$id], ['sort_order']);
            } else {
                $id = tf_insert($conn, 'tuition_tables', ['type' => $TF_TYPE] + $data, ['sort_order']);
                $ok = $id !== false;
            }
            $ok = $ok
                && tf_exec($conn, "DELETE FROM tuition_rows WHERE table_id = ? AND row_type = 'other'", 'i', [$id])
                && tf_insert_rows($conn, $id, null, 'other', $other);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Tab saved.' : 'Could not save the tab.');
            tf_back($TF_PAGE, $ok ? 'ds-flat-' . (int)$id : 'tabs');

        case 'table_toggle':
            $ok = tf_exec($conn, "UPDATE tuition_tables
            SET status = IF(status = 'Active', 'Inactive', 'Active'), updated_at = NOW()
            WHERE id = ? AND type = 'flat'", 'i', [$id]);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Tab status updated.' : 'Could not update the status.');
            tf_back($TF_PAGE, 'tabs');

        case 'table_delete':
            $ok = tf_delete_table($conn, $id, $TF_TYPE);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Tab deleted with its faculty groups and rows.' : 'Could not delete the tab.');
            tf_back($TF_PAGE, 'tabs');

        /* ----- Faculty groups ----- */
        case 'group_save':
            $tableId = (int)($_POST['table_id'] ?? 0);
            $name = tf_post_langs('name');
            if (!fr_table_exists($conn, $tableId)) {
                tf_flash('danger', 'Please choose a tab for this group.');
                tf_back($TF_PAGE, 'groups');
            }
            if ($name['en'] === '') {
                tf_flash('danger', 'English faculty / group name is required.');
                tf_back($TF_PAGE, 'ds-flat-' . $tableId);
            }
            $rows = tf_post_rows('charge', $rowError);
            if ($rowError === '' && !$rows) $rowError = 'Add at least one fee row to the group.';
            if ($rowError !== '') {
                tf_flash('danger', $rowError);
                tf_back($TF_PAGE, 'ds-flat-' . $tableId);
            }
            $data = ['table_id' => $tableId] + tf_lang_cols('name', $name) + [
                'sort_order' => max(1, (int)($_POST['sort_order'] ?? 1)),
                'status' => tf_status($_POST['status'] ?? 'Active'),
            ];
            if ($id > 0) {
                $ok = (bool)tf_rows($conn, "SELECT g.id
                FROM tuition_groups g
                JOIN tuition_tables t ON t.id = g.table_id
                WHERE g.id = ? AND t.type = 'flat'", 'i', [$id])
                    && tf_update($conn, 'tuition_groups', $data, 'id = ?', 'i', [$id], ['table_id', 'sort_order']);
            } else {
                $id = tf_insert($conn, 'tuition_groups', $data, ['table_id', 'sort_order']);
                $ok = $id !== false;
            }
            $ok = $ok
                && tf_exec($conn, "DELETE FROM tuition_rows WHERE group_id = ?", 'i', [$id])
                && tf_insert_rows($conn, $tableId, $id, 'charge', $rows);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Faculty group saved.' : 'Could not save the group.');
            tf_back($TF_PAGE, 'ds-flat-' . $tableId);

        case 'group_toggle':
        case 'group_delete':
            $g = tf_rows($conn, "SELECT g.id, g.table_id
            FROM tuition_groups g
            JOIN tuition_tables t ON t.id = g.table_id
            WHERE g.id = ? AND t.type = 'flat'", 'i', [$id]);
            if (!$g) {
                tf_flash('danger', 'This group no longer exists.');
                tf_back($TF_PAGE, 'groups');
            }
            if ($action === 'group_toggle') {
                $ok = tf_exec($conn, "UPDATE tuition_groups
                SET status = IF(status = 'Active', 'Inactive', 'Active'), updated_at = NOW()
                WHERE id = ?", 'i', [$id]);
                tf_flash($ok ? 'success' : 'danger', $ok ? 'Group status updated.' : 'Could not update the status.');
            } else {
                $ok = tf_exec($conn, "DELETE FROM tuition_rows WHERE group_id = ?", 'i', [$id])
                    && tf_exec($conn, "DELETE FROM tuition_groups WHERE id = ?", 'i', [$id]);
                tf_flash($ok ? 'success' : 'danger', $ok ? 'Faculty group deleted.' : 'Could not delete the group.');
            }
            tf_back($TF_PAGE, 'ds-flat-' . (int)$g[0]['table_id']);

        case 'flat_reset':
            $ok = tf_reset_type($conn, $TF_TYPE);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Flat-Rate defaults restored (text, tabs, faculties, rows in 5 languages).' : 'Could not restore the defaults.');
            tf_back($TF_PAGE);

        default:
            tf_flash('danger', 'Unknown action.');
            tf_back($TF_PAGE);
    }
}

$tfFlash = tf_take_flash();
$tfSet = $tfDbError === '' ? tf_settings($conn) : [];
$tfTables = $tfDbError === '' ? tf_load_tables($conn, $TF_TYPE) : [];
$tfCur = trim((string)($tfSet['currency_symbol'] ?? '$'));
if ($tfCur === '') $tfCur = '$';

$tfNextTabOrder = 1;
foreach ($tfTables as $t) $tfNextTabOrder = max($tfNextTabOrder, (int)$t['sort_order'] + 1);

/* Preview of one tab in one language (same rows/columns as the website). */
function fr_preview_table(array $t, array $set, $lang, $cur)
{
    $groups = array_values(array_filter($t['groups'], function ($g) {
        return $g['status'] === 'Active' && $g['rows'];
    }));
    $html = '<table class="tuition-table"><thead><tr>'
        . '<th style="width:26%">' . tf_e(tf_t($t, 'col_first', $lang)) . '</th>'
        . '<th style="width:30%">' . tf_e(tf_t($set, 'flat_col_charge', $lang)) . '</th>'
        . '<th style="width:22%">' . tf_e(tf_t($set, 'flat_col_in', $lang)) . '</th>'
        . '<th style="width:22%">' . tf_e(tf_t($set, 'flat_col_out', $lang)) . '</th>'
        . '</tr></thead><tbody>';
    foreach ($groups as $g) {
        foreach ($g['rows'] as $i => $r) {
            $html .= '<tr>';
            if ($i === 0) $html .= '<td class="faculty" rowspan="' . count($g['rows']) . '">' . tf_e(tf_t($g, 'name', $lang)) . '</td>';
            $html .= '<td>' . tf_e(tf_t($r, 'label', $lang)) . '</td><td>' . tf_e(tf_money($r['in_state'], $cur)) . '</td><td>'
                . tf_e(tf_money($r['out_state'], $cur)) . '</td></tr>';
        }
        $html .= '<tr class="total-row"><td>' . tf_e(tf_t($set, 'flat_total_label', $lang)) . '</td><td></td><td>'
            . tf_e(tf_money(tf_sum($g['rows'], 'in_state'), $cur)) . '</td><td>' . tf_e(tf_money(tf_sum($g['rows'], 'out_state'), $cur)) . '</td></tr>';
    }
    foreach ($t['other'] as $i => $r) {
        $html .= '<tr class="fee-row">';
        if ($i === 0) $html .= '<td rowspan="' . count($t['other']) . '">' . tf_e(tf_t($set, 'flat_other_label', $lang)) . '</td>';
        $html .= '<td>' . tf_e(tf_t($r, 'label', $lang)) . '</td><td>' . tf_e(tf_money($r['in_state'], $cur)) . '</td><td>'
            . tf_e(tf_money($r['out_state'], $cur)) . '</td></tr>';
    }
    if (!$groups && !$t['other']) {
        $html .= '<tr><td colspan="4" class="muted">No active faculty group in this tab yet.</td></tr>';
    }
    return $html . '</tbody></table>';
}
?>

<!DOCTYPE html>
<html lang="en">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <title>Flat Rate</title>
        <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
        <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
        <link rel="stylesheet" href="css/style.css">
        <link rel="shortcut icon" href="images/fav.png" />
        <link rel="stylesheet" href="assets/css/all.min.css">

        <style>
            :root {
                --bg: #f6f8fb;
                --card: #ffffff;
                --text: #0f172a;
                --muted: #64748b;
                --line: #e7edf5;
                --soft: #f1f5f9;
                --primary: #1d4ed8;
                --danger: #dc2626;
                --maroon: #7a0019;
                --maroon2: #8b0c23;
                --shadow: 0 14px 40px rgba(16,24,40,.08);
                --radius: 18px;
                --radius2: 14px;
            }

            * {
                box-sizing: border-box
            }

            body {
                margin: 0;
                font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, "Apple Color Emoji","Segoe UI Emoji";
                color: var(--text);
                background: var(--bg);
            }

            .wrap {
                max-width: 1240px;
                margin: 28px auto;
                padding: 0 18px;
            }

            .card {
                background: var(--card);
                border-radius: var(--radius);
                box-shadow: var(--shadow);
                border: 1px solid rgba(231,237,245,.9);
                overflow: hidden;
            }

            .card-body {
                padding: 26px
            }

            @media (min-width: 992px) {
                .card-body {
                    padding: 34px 38px
                }
            }

            .top {
                display: flex;
                align-items: flex-start;
                justify-content: space-between;
                gap: 16px;
                flex-wrap: wrap;
            }

            h1 {
                margin: 0;
                font-size: 44px;
                line-height: 1.05;
                letter-spacing: -.03em;
                font-weight: 900;
            }

            .sub {
                margin-top: 8px;
                color: var(--muted);
                font-size: 13px;
                display: flex;
                gap: 8px;
                flex-wrap: wrap;
                align-items: center;
            }

            .pill {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                padding: 6px 10px;
                border-radius: 999px;
                border: 1px solid var(--line);
                background: #fff;
            }

            .pill code {
                font-size: 12px;
                color: #b91c1c;
                font-weight: 700
            }

            .actions {
                display: flex;
                gap: 10px;
                flex-wrap: wrap
            }

            .btn {
                border: 0;
                cursor: pointer;
                border-radius: 999px;
                padding: 14px 18px;
                font-weight: 800;
                font-size: 15px;
                display: inline-flex;
                align-items: center;
                gap: 10px;
                box-shadow: 0 12px 22px rgba(0,0,0,.10);
                user-select: none;
            }

            .btn svg {
                width: 18px;
                height: 18px
            }

            .btn-primary {
                background: var(--primary);
                color: #fff
            }

            .btn-danger {
                background: var(--danger);
                color: #fff
            }

            .btn-light {
                background: #fff;
                color: #0f172a;
                border: 1px solid var(--line);
                box-shadow: none;
            }

            .hr {
                border-top: 1px solid var(--line);
                margin: 18px 0 22px
            }

            .grid {
                display: grid;
                grid-template-columns: 1.3fr 1fr;
                gap: 22px;
            }

            @media (max-width: 980px) {
                .grid {
                    grid-template-columns: 1fr
                }
            }

            label {
                font-weight: 800
            }

            .help {
                color: var(--muted);
                font-size: 13px;
                margin-top: 6px
            }

            .row {
                display: grid;
                grid-template-columns: 1fr auto;
                gap: 12px;
                align-items: end
            }

            .input,
            .select {
                width: 100%;
                height: 50px;
                border-radius: 12px;
                border: 1px solid #cfd8e3;
                padding: 0 14px;
                font-size: 16px;
                outline: none;
                background: #fff;
            }

            .select {
                padding-right: 38px
            }

            .btn-square {
                height: 50px;
                border-radius: 12px;
                padding: 0 16px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 10px;
            }

            .btn-square .spin {
                transition: transform .25s ease
            }

            .btn-square:hover .spin {
                transform: rotate(-180deg)
            }

            .tabs {
                display: flex;
                gap: 12px;
                flex-wrap: wrap;
                align-items: center;
                margin-top: 6px;
            }

            .tabbtn {
                border-radius: 0;
                height: 46px;
                padding: 0 22px;
                border: 1px solid var(--maroon2);
                background: #fff;
                color: var(--maroon2);
                font-weight: 900;
                cursor: pointer;
                transition: all .12s ease;
            }

            .tabbtn.active {
                background: var(--maroon2);
                color: #fff;
            }

            .tip {
                display: flex;
                justify-content: flex-end
            }

            .tip .small {
                color: var(--muted);
                font-size: 13px
            }

            .tip b {
                color: #111827
            }

            .tablewrap {
                margin-top: 18px;
                border-radius: var(--radius2);
                overflow: hidden;
                border: 1px solid var(--line);
            }

            table {
                width: 100%;
                border-collapse: collapse;
                background: #fff
            }

            thead th {
                background: #f8fafc;
                padding: 14px 14px;
                text-align: left;
                font-weight: 900;
                border-bottom: 1px solid var(--line);
                font-size: 14px;
                white-space: nowrap;
            }

            tbody td {
                padding: 14px 14px;
                border-top: 1px solid var(--line);
                vertical-align: middle;
            }

            .muted {
                color: var(--muted);
                font-size: 13px
            }

            .badge {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                padding: 7px 12px;
                border-radius: 999px;
                font-weight: 900;
                font-size: 12px;
                white-space: nowrap;
            }

            .badge.active {
                background: #dcfce7;
                color: #065f46
            }

            .badge.inactive {
                background: #fee2e2;
                color: #991b1b
            }

            .btn-icon {
                border: 0;
                width: 42px;
                height: 38px;
                border-radius: 10px;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                color: #fff;
            }

            .btn-icon svg {
                width: 18px;
                height: 18px
            }

            .btn-edit {
                background: #1d4ed8
            }

            .btn-del {
                background: #ef4444
            }

            .preview {
                margin-top: 22px;
                border: 1px solid var(--line);
                border-radius: var(--radius);
                padding: 22px;
                background: #fff;
            }

            .prev-title {
                margin: 0 0 6px;
                font-size: 38px;
                font-weight: 900;
                letter-spacing: -.03em;
            }

            .prev-term {
                color: var(--muted);
                font-size: 12px;
                text-transform: uppercase;
                letter-spacing: .08em;
                margin-bottom: 16px
            }

            .preview-tabs {
                display: flex;
                gap: 12px;
                flex-wrap: wrap;
                margin: 0 0 18px
            }

            .preview-tabs .tabbtn {
                height: 44px
            }

            .tuition-table {
                width: 100%;
                border-collapse: collapse;
                table-layout: fixed;
                border: 1px solid #e6e9ef;
            }

            .tuition-table th {
                background: var(--maroon2);
                color: #fff;
                padding: 14px 12px;
                text-transform: uppercase;
                font-weight: 900;
                font-size: 13px;
                letter-spacing: .02em;
                border-right: 1px solid rgba(255,255,255,.18);
            }

            .tuition-table td {
                padding: 14px 12px;
                border-right: 1px solid #eef2f7;
                border-top: 1px solid #eef2f7;
                text-align: center;
            }

            .tuition-table td.faculty {
                background: #f3f2ff;
                font-weight: 800;
                text-align: center;
            }

            .tuition-table tr.total-row td {
                background: var(--maroon2);
                color: #fff;
                font-weight: 900;
            }

            .tuition-table tr.fee-row td {
                background: #222;
                color: #fff;
                font-weight: 900;
            }

            .formgrid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 12px
            }

            @media (max-width: 880px) {
                .formgrid {
                    grid-template-columns: 1fr
                }
            }

            .field {
                display: flex;
                flex-direction: column;
                gap: 8px
            }

            textarea.input {
                height: auto;
                padding: 12px 14px;
                min-height: 96px;
                resize: vertical
            }

            .section-title {
                margin: 14px 0 10px;
                font-weight: 900
            }

            .lineitem {
                border: 1px solid var(--line);
                border-radius: 14px;
                padding: 12px;
                margin-bottom: 10px;
                background: #fff;
            }

            .linegrid {
                display: grid;
                grid-template-columns: 1.2fr 1fr 1fr 1fr auto;
                gap: 10px;
                align-items: end;
            }

            @media (max-width: 980px) {
                .linegrid {
                    grid-template-columns: 1fr 1fr;
                }

                .linegrid .span2 {
                    grid-column: span 2;
                }
            }

            .mini {
                font-size: 12px;
                color: var(--muted);
                margin-top: 6px
            }

            .btn-mini {
                height: 40px;
                border-radius: 12px;
                padding: 0 14px;
                border: 1px solid var(--line);
                background: #fff;
                font-weight: 900;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
            }

            .btn-mini.danger {
                border-color: #fecaca;
                color: #991b1b;
                background: #fff5f5
            }

            .btn-mini.primary {
                border-color: #bfdbfe;
                color: #1d4ed8;
                background: #eff6ff
            }

            .empty {
                padding: 18px;
                border: 1px dashed #cbd5e1;
                border-radius: 14px;
                color: var(--muted);
                background: #fbfdff;
            }

            /* ===== Page-specific additions ===== */
            .box {
                border: 1px solid var(--line);
                border-radius: var(--radius2);
                padding: 18px;
                background: #fbfcfe
            }

            .box-h {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 12px;
                flex-wrap: wrap;
                margin-bottom: 12px
            }

            .box-h h3 {
                margin: 0;
                font-size: 18px;
                font-weight: 900
            }

            .formgrid3 {
                display: grid;
                grid-template-columns: repeat(3,1fr);
                gap: 12px
            }

            @media (max-width: 980px) {
                .formgrid3 {
                    grid-template-columns: 1fr
                }
            }

            .tf-badge-btn {
                border: 0;
                cursor: pointer
            }

            .table-actions {
                display: flex;
                gap: 6px
            }

            .table-actions form {
                margin: 0
            }

            .tabs .tab-count {
                display: inline-block;
                margin-left: 8px;
                font-size: 11px;
                background: rgba(0,0,0,.08);
                border-radius: 999px;
                padding: 2px 8px
            }

            .tabbtn.active .tab-count {
                background: rgba(255,255,255,.25)
            }

            .tabbtn.is-inactive {
                opacity: .55;
                border-style: dashed
            }

            .group-sub {
                color: var(--muted);
                font-size: 12px;
                margin-top: 3px
            }

            .tf-amounts small {
                color: var(--muted);
                font-weight: 600
            }

            .preview .tf-lang-tabs {
                margin-bottom: 18px
            }

            .tuition-table td.muted {
                text-align: center
            }

            .actions form {
                margin: 0
            }

            .tf-modal .input,
            .tf-modal .select {
                height: 46px
            }

            .main-panel .content-wrapper {
                padding-left: 10px !important;
                padding-right: 10px !important;
            }

            .wrap {
                max-width: 100% !important;
                padding: 0 !important;
            }

            .main-panel .content-wrapper .wrap {
                margin-top: 0 !important;
            }
        </style>

        <?= tf_ui_css() ?>
    </head>

    <body data-currency="<?= tf_e($tfCur) ?>">
        <div class="container-scroller">
            <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
                <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                    <a class="navbar-brand brand-logo me-5" href="index.php">
                        <img src="images/nexora-logo.png" class="me-2" alt="logo" />
                    </a>
                    <a class="navbar-brand brand-logo-mini" href="index.php">
                        <img src="images/logo-mini.png" alt="logo" />
                    </a>
                </div>

                <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
                    <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
                        <span class="fa-solid fa-bars"></span>
                    </button>
                    <ul class="navbar-nav navbar-nav-right">
                        <li class="nav-item nav-profile dropdown">
                            <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
                            </div>
                        </li>
                    </ul>
                    <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
                        <span class="fa-solid fa-bars"></span>
                    </button>
                </div>
            </nav>

            <div class="container-fluid page-body-wrapper">
                <!-- Sidebar -->
                <?php include __DIR__ . '/partials/sidebar.php'; ?>

                <div class="main-panel">
                    <div class="content-wrapper">
                        <div class="wrap">
                            <div class="card">
                                <div class="card-body">
                                    <div class="top">
                                        <div>
                                            <h1><i class="fas fa-money-bill-wave me-2"></i> Flat Rate</h1>
                                        </div>
                                        <div class="actions">
                                            <button class="btn btn-primary" type="button" data-tf-open="tfGroupModal" data-tf-title="Add Faculty Group"
                                                data-tf-ds-field="table_id" data-tf-ds-scope-of="flat" <?= ($tfDbError || !$tfTables) ? 'disabled title="Add a tab first"' : '' ?>>
                                                <svg viewBox="0 0 24 24" fill="none">
                                                    <path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                                                </svg>
                                                Add Group
                                            </button>
                                            <button class="btn btn-light" type="button" data-tf-open="tfTabModal" data-tf-title="Add Tab"
                                                data-tf-fill="<?= tf_attr_json(['sort_order' => $tfNextTabOrder, 'status' => 'Active']) ?>" <?= $tfDbError ? 'disabled' : '' ?>>
                                                <svg viewBox="0 0 24 24" fill="none">
                                                    <path d="M4 6h16M4 12h10M4 18h7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                                                </svg>
                                                Add Tab
                                            </button>
                                            <form method="post" onsubmit="return confirm('Reset Flat-Rate to the default data? All Flat-Rate tabs, faculty groups and rows will be replaced.');">
                                                <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                                                <input type="hidden" name="action" value="flat_reset">
                                                <button class="btn btn-danger" type="submit" <?= $tfDbError ? 'disabled' : '' ?>>
                                                    <svg viewBox="0 0 24 24" fill="none">
                                                        <path d="M3 12a9 9 0 1 0 3-6.7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                                                        <path d="M3 4v5h5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                                                    </svg>
                                                    Reset Default
                                                </button>
                                            </form>
                                        </div>
                                    </div>

                                    <div class="hr"></div>

                                    <?= tf_flash_html($tfFlash) ?>
                                    <?php if ($tfDbError): ?>
                                    <div class="tf-db-error">
                                        <i class="fa-solid fa-database"></i> <?= tf_e($tfDbError) ?>
                                    </div>
                                    <?php else: ?>

                                    <!-- ===== Section text ===== -->
                                    <form method="post" class="box tf-lang-scope" id="section">
                                        <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                                        <input type="hidden" name="action" value="settings_save">
                                        <div class="box-h">
                                            <h3>
                                                <i class="fa-solid fa-heading"></i> Section text
                                            </h3>
                                            <span class="muted">Updated: <?= tf_e(tf_date($tfSet['flat_updated_at'] ?? '')) ?> · <?= tf_chips($tfSet, array_keys(array_filter($FR_FIELDS, function ($f) { return $f[2]; }))) ?></span>
                                        </div>
                                        <?= tf_lang_tabs() ?>
                                        <div class="formgrid">
                                            <?php foreach ($FR_FIELDS as $base => $f): ?>
                                            <div class="field">
                                                <label>
                                                    <?= tf_e($f[0]) ?> <?= $f[2] ? '' : '<span class="muted">(optional)</span>' ?> 
                                                    <span class="tf-lang-name" data-tf-lang-name></span>
                                                </label>
                                                <?php
                                                    $inputs = tf_lang_input($base, tf_row_langs($tfSet, $base), 'input', 190, $f[1]);
                                                    if (!$f[2]) $inputs = str_replace(' required>', '>', $inputs);
                                                    echo $inputs;
                                                ?>
                                            </div>
                                            <?php endforeach; ?>
                                            <div class="field">
                                                <label>Currency symbol <span class="muted">(both tables)</span></label>
                                                <input class="input" name="currency_symbol" maxlength="10" value="<?= tf_e($tfCur) ?>" placeholder="$">
                                            </div>
                                            <div class="field">
                                                <label>Show this block on the website</label>
                                                <select class="select" name="flat_status">
                                                    <option value="Active" <?= ($tfSet['flat_status'] ?? 'Active') === 'Active' ? 'selected' : '' ?>>Show (Active)</option>
                                                    <option value="Inactive" <?= ($tfSet['flat_status'] ?? '') === 'Inactive' ? 'selected' : '' ?>>Hide (Inactive)</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div style="display:flex;justify-content:flex-end;margin-top:14px">
                                            <button class="btn btn-primary" type="submit">
                                                <svg viewBox="0 0 24 24" fill="none">
                                                    <path d="M4 7a2 2 0 0 1 2-2h9l5 5v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7Z" stroke="currentColor" stroke-width="2"/>
                                                    <path d="M8 5v6h8V5" stroke="currentColor" stroke-width="2"/>
                                                </svg>
                                                Save section text
                                            </button>
                                        </div>
                                    </form>

                                    <div style="height:22px"></div>

                                    <!-- ===== Tabs ===== -->
                                    <div id="tabs">
                                        <label>Tabs (datasets)</label>
                                        <div class="tablewrap" style="margin-top:8px">
                                            <table aria-label="Flat rate tabs">
                                                <thead>
                                                    <tr>
                                                        <th style="width:60px">#</th>
                                                        <th>Tab label</th>
                                                        <th>First column header</th>
                                                        <th style="width:150px">Other fees</th>
                                                        <th style="width:80px">Order</th>
                                                        <th style="width:120px">Status</th>
                                                        <th style="width:120px">Updated</th>
                                                        <th style="width:130px">Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php if (!$tfTables): ?>
                                                    <tr class="tf-empty-row">
                                                        <td colspan="8">No tab yet. Click <b>Add Tab</b> (e.g. Undergraduate Tuition).</td>
                                                    </tr>
                                                    <?php endif; ?>
                                                    <?php $n = 0;
                                                        foreach ($tfTables as $t): $n++;
                                                        $fill = ['id' => (int)$t['id'], 'sort_order' => (int)$t['sort_order'], 'status' => $t['status'],
                                                            '__rows' => ['other' => tf_rows_for_js($t['other'])]]
                                                        + tf_lang_cols('tab_label', tf_row_langs($t, 'tab_label')) + tf_lang_cols('col_first', tf_row_langs($t, 'col_first'));
                                                        $isActive = $t['status'] === 'Active';
                                                    ?>
                                                    <tr>
                                                        <td><?= $n ?></td>
                                                        <td>
                                                            <b><?= tf_e($t['tab_label_en']) ?></b>
                                                            <?= tf_chips($t, ['tab_label', 'col_first']) ?>
                                                        </td>
                                                        <td><?= tf_e($t['col_first_en']) ?></td>
                                                        <td class="muted"><?= count($t['other']) ? count($t['other']) . ' row(s)' : '—' ?></td>
                                                        <td><?= (int)$t['sort_order'] ?></td>
                                                        <td>
                                                            <form method="post" style="margin:0">
                                                                <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                                                                <input type="hidden" name="action" value="table_toggle">
                                                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                                                <button type="submit" class="badge tf-badge-btn <?= $isActive ? 'active' : 'inactive' ?>" title="Click to show / hide">
                                                                    <?= $isActive ? '● Active' : '● Inactive' ?>
                                                                </button>
                                                            </form>
                                                        </td>
                                                        <td class="muted"><?= tf_e(tf_date($t['updated_at'])) ?></td>
                                                        <td>
                                                            <div class="table-actions">
                                                                <button class="btn-icon btn-edit" type="button" title="Edit tab" data-tf-open="tfTabModal" data-tf-title="Edit Tab" data-tf-fill="<?= tf_attr_json($fill) ?>">
                                                                    <svg viewBox="0 0 24 24" fill="none"><path d="M4 20h4l10.5-10.5a2.1 2.1 0 0 0-4-4L4 16v4Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                                                                </button>
                                                                <button class="btn-icon btn-del" type="button" title="Delete tab" data-tf-open="tfDelModal"
                                                                    data-tf-fill="<?= tf_attr_json(['action' => 'table_delete', 'id' => (int)$t['id'], '__text' => $t['tab_label_en'] . ' — with ' . count($t['groups']) . ' faculty group(s) and all rows']) ?>">
                                                                    <svg viewBox="0 0 24 24" fill="none"><path d="M6 7h12M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M8 7l1 14h6l1-14" stroke="currentColor" stroke-width="2"/></svg>
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <div style="height:22px"></div>

                                    <!-- ===== Faculty groups ===== -->
                                    <div id="groups">
                                        <div class="grid">
                                            <div>
                                                <label>Active dataset</label>
                                                <div class="tabs" role="tablist" aria-label="Dataset tabs">
                                                    <?php foreach ($tfTables as $t):
                                                        $next = 1;
                                                        foreach ($t['groups'] as $g) $next = max($next, (int)$g['sort_order'] + 1);
                                                    ?>
                                                    <button class="tabbtn<?= $t['status'] === 'Active' ? '' : ' is-inactive' ?>" type="button" data-tf-ds-scope="flat" data-tf-ds="<?= (int)$t['id'] ?>" data-next-order="<?= $next ?>">
                                                        <?= tf_e($t['tab_label_en']) ?><span class="tab-count"><?= count($t['groups']) ?></span>
                                                    </button>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                            <div></div>
                                        </div>

                                        <div style="height:16px"></div>

                                        <div class="grid" style="grid-template-columns:1.3fr 1fr;">
                                            <div>
                                                <label>Search faculty / text</label>
                                                <input class="input" id="frSearch" data-tf-filter="frGroups" placeholder="Search faculty / fee row / amount..."/>
                                            </div>
                                            <div>
                                                <label>Status</label>
                                                <div class="row" style="grid-template-columns:1fr auto;">
                                                    <select class="select" id="frStatusFilter" data-tf-status="frGroups">
                                                        <option value="all">All Status</option>
                                                        <option value="active">Active</option>
                                                        <option value="inactive">Inactive</option>
                                                    </select>
                                                    <button class="btn btn-light btn-square" type="button" data-tf-clear="frGroups">
                                                        <svg class="spin" viewBox="0 0 24 24" fill="none"><path d="M3 12a9 9 0 1 0 3-6.7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M3 4v5h5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                                                        Reset
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="tablewrap">
                                            <table aria-label="Flat rate faculty groups" id="frGroups" data-tf-list data-ds-scope="flat">
                                                <thead>
                                                    <tr>
                                                        <th style="width:60px">#</th>
                                                        <th>Faculty / Group</th>
                                                        <th style="width:230px">Total (In / Out)</th>
                                                        <th style="width:80px">Order</th>
                                                        <th style="width:120px">Status</th>
                                                        <th style="width:120px">Updated</th>
                                                        <th style="width:130px">Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($tfTables as $t): $n = 0; ?>
                                                    <?php if (!$t['groups']): ?>
                                                    <tr data-search="" data-status="active" data-ds="<?= (int)$t['id'] ?>" class="tf-empty-row">
                                                        <td colspan="7">No faculty group in “<?= tf_e($t['tab_label_en']) ?>”. Click <b>Add Group</b>.</td>
                                                    </tr>
                                                    <?php endif; ?>
                                                    <?php foreach ($t['groups'] as $g): $n++;
                                                        $search = [];
                                                        foreach ($TF_LANGS as $l => $ln) $search[] = $g['name_' . $l];
                                                        foreach ($g['rows'] as $r) {
                                                            $search[] = $r['label_en'];
                                                            $search[] = $r['in_state'];
                                                            $search[] = $r['out_state'];
                                                        }
                                                        $fill = ['id' => (int)$g['id'], 'table_id' => (int)$t['id'], 'sort_order' => (int)$g['sort_order'], 'status' => $g['status'],
                                                            'updated_view' => tf_date($g['updated_at']), '__rows' => ['charge' => tf_rows_for_js($g['rows'])]]
                                                        + tf_lang_cols('name', tf_row_langs($g, 'name'));
                                                        $isActive = $g['status'] === 'Active';
                                                        $allRowsDone = true;
                                                        foreach ($g['rows'] as $r) foreach (['bn', 'fr', 'es', 'ru'] as $l) if (trim((string)$r['label_' . $l]) === '') $allRowsDone = false;
                                                    ?>
                                                    <tr data-search="<?= tf_e(tf_lower(implode(' ', $search))) ?>" data-status="<?= $isActive ? 'active' : 'inactive' ?>" data-ds="<?= (int)$t['id'] ?>">
                                                        <td><?= $n ?></td>
                                                        <td>
                                                            <b><?= tf_e($g['name_en']) ?></b>
                                                            <div class="group-sub"><?= count($g['rows']) ?> fee row(s)<?= $allRowsDone ? '' : ' · some row labels are not translated' ?></div>
                                                            <?= tf_chips($g, ['name']) ?>
                                                        </td>
                                                        <td class="tf-amounts"><?= tf_e(tf_money(tf_sum($g['rows'], 'in_state'), $tfCur) ?: '—') ?> <small>/</small> <?= tf_e(tf_money(tf_sum($g['rows'], 'out_state'), $tfCur) ?: '—') ?></td>
                                                        <td><?= (int)$g['sort_order'] ?></td>
                                                        <td>
                                                            <form method="post" style="margin:0">
                                                                <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                                                                <input type="hidden" name="action" value="group_toggle">
                                                                <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                                                                <button type="submit" class="badge tf-badge-btn <?= $isActive ? 'active' : 'inactive' ?>" title="Click to show / hide">
                                                                    <?= $isActive ? '● Active' : '● Inactive' ?>
                                                                </button>
                                                            </form>
                                                        </td>
                                                        <td class="muted"><?= tf_e(tf_date($g['updated_at'])) ?></td>
                                                        <td>
                                                            <div class="table-actions">
                                                                <button class="btn-icon btn-edit" type="button" title="Edit group" data-tf-open="tfGroupModal" data-tf-title="Edit Faculty Group" data-tf-fill="<?= tf_attr_json($fill) ?>">
                                                                    <svg viewBox="0 0 24 24" fill="none"><path d="M4 20h4l10.5-10.5a2.1 2.1 0 0 0-4-4L4 16v4Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                                                                </button>
                                                                <button class="btn-icon btn-del" type="button" title="Delete group" data-tf-open="tfDelModal"
                                                                    data-tf-fill="<?= tf_attr_json(['action' => 'group_delete', 'id' => (int)$g['id'], '__text' => $g['name_en'] . ' (' . $t['tab_label_en'] . ')']) ?>">
                                                                    <svg viewBox="0 0 24 24" fill="none"><path d="M6 7h12M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M8 7l1 14h6l1-14" stroke="currentColor" stroke-width="2"/></svg>
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <?php endforeach; ?>
                                                    <?php endforeach; ?>
                                                    <?php if (!$tfTables): ?>
                                                    <tr class="tf-empty-row"><td colspan="7">Add a tab first, then add faculty groups to it.</td></tr>
                                                    <?php endif; ?>
                                                    <tr class="tf-no-match tf-empty-row" style="display:none"><td colspan="7">No faculty group matches the search.</td></tr>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="muted" style="margin-top:10px">Tip: Edit opens the full group editor (name + fee rows in 5 languages).</div>
                                    </div>

                                    <!-- ===== Frontend preview ===== -->
                                    <h3 class="section-title" style="margin-top:26px">
                                        <i class="fas fa-eye me-2"></i> Frontend Preview (Table)
                                    </h3>
                                    <div class="preview tf-lang-scope">
                                        <?= tf_lang_tabs() ?>
                                        <?php if (($tfSet['flat_status'] ?? 'Active') !== 'Active'): ?>
                                        <div class="tf-alert tf-alert-danger" style="margin-bottom:14px">This block is hidden on the website (Section text → Show = Inactive).</div>
                                        <?php endif; ?>
                                        <?php foreach ($TF_LANGS as $l => $lname): ?>
                                        <div data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                                            <div class="prev-title"><?= tf_e(tf_t($tfSet, 'flat_title', $l)) ?></div>
                                            <div class="prev-term"><?= tf_e(tf_t($tfSet, 'flat_term', $l)) ?></div>
                                            <div class="preview-tabs" aria-label="Preview tabs">
                                                <?php foreach ($tfTables as $t): ?>
                                                <button class="tabbtn<?= $t['status'] === 'Active' ? '' : ' is-inactive' ?>" type="button" data-tf-ds-scope="flat" data-tf-ds="<?= (int)$t['id'] ?>"><?= tf_e(tf_t($t, 'tab_label', $l)) ?></button>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php foreach ($tfTables as $t): ?>
                                            <div class="tablewrap" style="border-radius:0;border:0;overflow:visible;margin-top:0" data-ds-scope="flat" data-ds="<?= (int)$t['id'] ?>">
                                                <?= fr_preview_table($t, $tfSet, $l, $tfCur) ?>
                                                <?php if ($t['status'] !== 'Active'): ?><div class="mini">This tab is Inactive — hidden on the website.</div><?php endif; ?>
                                            </div>
                                            <?php endforeach; ?>
                                            <?php if (!$tfTables): ?><div class="empty">No tab yet.</div><?php endif; ?>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div><!-- /.content-wrapper -->
                </div><!-- /.main-panel -->
            </div>
        </div>

        <!-- ===== Modal: Add / Edit faculty group ===== -->
        <div class="tf-backdrop" id="tfGroupModal" aria-hidden="true">
            <div class="tf-modal" role="dialog" aria-modal="true" aria-labelledby="tfGroupTitle">
                <form method="post" class="tf-lang-scope">
                    <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                    <input type="hidden" name="action" value="group_save">
                    <input type="hidden" name="id" value="">
                    <div class="tf-modal-h">
                        <div>
                            <h3 id="tfGroupTitle" data-tf-modal-title="Add Faculty Group">Add Faculty Group</h3>
                        </div>
                        <button type="button" class="tf-x" data-tf-close aria-label="Close">&times;</button>
                    </div>
                    <div class="tf-modal-b">
                        <?= tf_lang_tabs() ?>
                        <div class="formgrid">
                            <div class="field">
                                <label>Tab <span style="color:#dc2626">*</span></label>
                                <select class="select" name="table_id" required>
                                    <?php foreach ($tfTables as $t): ?>
                                    <option value="<?= (int)$t['id'] ?>"><?= tf_e($t['tab_label_en']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label>Status <span style="color:#dc2626">*</span></label>
                                <select class="select" name="status">
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                            <div class="field">
                                <label>Faculty / Group name <span style="color:#dc2626">*</span> <span class="tf-lang-name" data-tf-lang-name></span></label>
                                <?= tf_lang_input('name', [], 'input', 190, 'Faculty of Science & Engineering') ?>
                            </div>
                            <div class="field">
                                <label>Order <span style="color:#dc2626">*</span></label>
                                <input class="input" name="sort_order" type="number" min="1" value="1" required/>
                            </div>
                        </div>

                        <?= tf_rows_editor('charge', 'Add fee row', true, 3) ?>

                        <div class="formgrid3" style="margin-top:14px">
                            <div class="field">
                                <label>Updated</label>
                                <input class="input" name="updated_view" value="—" readonly/>
                            </div>
                        </div>
                    </div>
                    <div class="tf-modal-f">
                        <button class="btn btn-light" type="button" data-tf-close>Cancel</button>
                        <button class="btn btn-primary" type="submit">
                            <svg viewBox="0 0 24 24" fill="none"><path d="M4 7a2 2 0 0 1 2-2h9l5 5v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7Z" stroke="currentColor" stroke-width="2"/><path d="M8 5v6h8V5" stroke="currentColor" stroke-width="2"/></svg>
                            Save
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ===== Modal: Add / Edit tab ===== -->
        <div class="tf-backdrop" id="tfTabModal" aria-hidden="true">
            <div class="tf-modal" role="dialog" aria-modal="true" aria-labelledby="tfTabTitle">
                <form method="post" class="tf-lang-scope">
                    <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                    <input type="hidden" name="action" value="table_save">
                    <input type="hidden" name="id" value="">
                    <div class="tf-modal-h">
                        <div>
                            <h3 id="tfTabTitle" data-tf-modal-title="Add Tab">Add Tab</h3>
                        </div>
                        <button type="button" class="tf-x" data-tf-close aria-label="Close">&times;</button>
                    </div>
                    <div class="tf-modal-b">
                        <?= tf_lang_tabs() ?>
                        <div class="formgrid">
                            <div class="field">
                                <label>Tab label <span style="color:#dc2626">*</span> <span class="tf-lang-name" data-tf-lang-name></span></label>
                                <?= tf_lang_input('tab_label', [], 'input', 190, 'Undergraduate Tuition') ?>
                            </div>
                            <div class="field">
                                <label>First column header <span style="color:#dc2626">*</span> <span class="tf-lang-name" data-tf-lang-name></span></label>
                                <?= tf_lang_input('col_first', [], 'input', 190, 'Undergraduate – Faculty') ?>
                            </div>
                            <div class="field">
                                <label>Order <span style="color:#dc2626">*</span></label>
                                <input class="input" name="sort_order" type="number" min="1" value="1" required/>
                            </div>
                            <div class="field">
                                <label>Status <span style="color:#dc2626">*</span></label>
                                <select class="select" name="status">
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                        <br>
                        <?= tf_rows_editor('other', 'Add other fee', false, 0) ?>
                    </div>
                    <div class="tf-modal-f">
                        <button class="btn btn-light" type="button" data-tf-close>Cancel</button>
                        <button class="btn btn-primary" type="submit">
                            <svg viewBox="0 0 24 24" fill="none"><path d="M4 7a2 2 0 0 1 2-2h9l5 5v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7Z" stroke="currentColor" stroke-width="2"/><path d="M8 5v6h8V5" stroke="currentColor" stroke-width="2"/></svg>
                            Save
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <?= tf_delete_modal() ?>

        <script src="vendors/base/vendor.bundle.base.js"></script>

        <script src="vendors/chart.js/Chart.min.js"></script>

        <script src="js/jquery.cookie.js" type="text/javascript"></script>

        <script src="js/off-canvas.js"></script>

        <script src="js/hoverable-collapse.js"></script>

        <script src="js/template.js"></script>

        <script src="js/todolist.js"></script>

        <script src="js/dashboard.js"></script>

        <?= tf_ui_js() ?>

        <script>
            document.addEventListener("DOMContentLoaded", function () {
                const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

                toggleLinks.forEach(function (link) {
                    link.addEventListener("click", function (e) {
                        e.preventDefault();

                        const targetSelector = this.getAttribute("href");
                        const targetMenu = document.querySelector(targetSelector);

                        if (!targetMenu) return;

                        const isOpen = targetMenu.classList.contains("show");

                        document.querySelectorAll('#sidebar .submenu.show').forEach(function (menu) {
                            if (menu !== targetMenu) {
                                menu.classList.remove("show");
                            }
                        });

                        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
                            if (item !== link) {
                                item.setAttribute("aria-expanded", "false");
                            }
                        });

                        if (isOpen) {
                            targetMenu.classList.remove("show");
                            this.setAttribute("aria-expanded", "false");
                        } else {
                            targetMenu.classList.add("show");
                            this.setAttribute("aria-expanded", "true");
                        }
                    });
                });
            });
        </script>

    </body>

</html>
