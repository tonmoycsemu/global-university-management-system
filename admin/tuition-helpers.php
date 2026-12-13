<?php

/* ---------- Basics ---------- */
function tf_langs()
{
    return ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];
}

function tf_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function tf_attr_json($data)
{
    return tf_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function tf_date($v)
{
    return !empty($v) ? date('Y-m-d', strtotime($v)) : '—';
}

function tf_lower($v)
{
    $v = trim((string)$v);
    return function_exists('mb_strtolower') ? mb_strtolower($v, 'UTF-8') : strtolower($v);
}

function tf_status($v)
{
    return ($v === 'Inactive') ? 'Inactive' : 'Active';
}

function tf_flash($type, $text)
{
    $_SESSION['tf_flash'] = ['type' => $type, 'text' => $text];
}

function tf_take_flash()
{
    $f = $_SESSION['tf_flash'] ?? null;
    unset($_SESSION['tf_flash']);
    return $f;
}

function tf_back($page, $anchor = '')
{
    header('Location: ' . $page . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function tf_csrf()
{
    if (empty($_SESSION['tf_csrf'])) $_SESSION['tf_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['tf_csrf'];
}

function tf_csrf_ok()
{
    return is_string($_POST['csrf'] ?? null) && hash_equals(tf_csrf(), $_POST['csrf']);
}

/* ---------- Language helpers ---------- */

/* Read "<prefix>_en", "<prefix>_bn", ... from the POST body. */
function tf_post_langs($prefix)
{
    $out = [];
    foreach (array_keys(tf_langs()) as $l) {
        $out[$l] = trim((string)($_POST[$prefix . '_' . $l] ?? ''));
    }
    return $out;
}

/* Pick "<base>_en", "<base>_bn", ... out of a DB row. */
function tf_row_langs(array $row, $base)
{
    $out = [];
    foreach (array_keys(tf_langs()) as $l) {
        $out[$l] = (string)($row[$base . '_' . $l] ?? '');
    }
    return $out;
}

/* ['en' => 'x', 'bn' => 'y'] + 'title'  ->  ['title_en' => 'x', 'title_bn' => 'y'] */
function tf_lang_cols($base, array $values)
{
    $out = [];
    foreach (array_keys(tf_langs()) as $l) $out[$base . '_' . $l] = (string)($values[$l] ?? '');
    return $out;
}

/* Text in one language, falling back to English. */
function tf_t(array $row, $base, $lang)
{
    $v = trim((string)($row[$base . '_' . $lang] ?? ''));
    if ($v === '') $v = trim((string)($row[$base . '_en'] ?? ''));
    return $v;
}

/* BN / FR / ES / RU chips: green = translated, grey = missing (website shows English). */
function tf_chips(array $row, array $bases)
{
    $html = '<span class="tf-chips">';
    foreach (tf_langs() as $l => $name) {
        if ($l === 'en') continue;
        $done = true;
        foreach ($bases as $b) {
            if (trim((string)($row[$b . '_' . $l] ?? '')) === '') $done = false;
        }
        $html .= '<span class="tf-chip ' . ($done ? 'ok' : 'miss') . '" title="' . tf_e($name) . ': '
            . ($done ? 'translated' : 'missing, English is shown') . '">' . strtoupper($l) . '</span>';
    }
    return $html . '</span>';
}

/* Language switch buttons for a .tf-lang-scope block. */
function tf_lang_tabs()
{
    $html = '<div class="tf-lang-tabs" role="tablist">';
    foreach (tf_langs() as $code => $name) {
        $html .= '<button type="button" class="tf-lang-tab' . ($code === 'en' ? ' active' : '') . '" data-lang="' . $code . '">'
            . tf_e($name) . ($code === 'en' ? ' <span class="tf-req">*</span>' : '') . '</button>';
    }
    return $html . '</div>';
}

/* One input per language; only the active language is visible (inside a .tf-lang-scope). */
function tf_lang_input($name, array $values, $class = 'input', $maxlength = 190, $placeholder = '')
{
    $html = '';
    foreach (tf_langs() as $code => $label) {
        $html .= '<input class="' . tf_e($class) . '" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . tf_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '"'
            . ' value="' . tf_e($values[$code] ?? '') . '"'
            . ' placeholder="' . tf_e($code === 'en' ? $placeholder : $label . ' (empty = English)') . '"'
            . ($code === 'en' ? ' required' : '') . '>';
    }
    return $html;
}

function tf_lang_textarea($name, array $values, $class = 'input', $rows = 5, $placeholder = '')
{
    $html = '';
    foreach (tf_langs() as $code => $label) {
        $html .= '<textarea class="' . tf_e($class) . '" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . tf_e($name . '_' . $code) . '" rows="' . (int)$rows . '"'
            . ' placeholder="' . tf_e($code === 'en' ? $placeholder : $label . ' (empty = English)') . '"'
            . ($code === 'en' ? ' required' : '') . '>' . tf_e($values[$code] ?? '') . '</textarea>';
    }
    return $html;
}

/* ---------- Database helpers (PHP 8.1+ throws on SQL errors: always caught here) ---------- */
function tf_exec($conn, $sql, $types = '', array $params = [])
{
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return false;
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

function tf_rows($conn, $sql, $types = '', array $params = [])
{
    $rows = [];
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return [];
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
        }
        mysqli_stmt_close($stmt);
    } catch (Throwable $e) {
        return [];
    }
    return $rows;
}

/* INSERT from a [column => value] map; returns the new id, or false. PHP null is stored as NULL. */
function tf_insert($conn, $table, array $data, array $intCols = [])
{
    $cols = array_keys($data);
    $types = '';
    foreach ($cols as $c) $types .= in_array($c, $intCols, true) ? 'i' : 's';
    $sql = "INSERT INTO `$table` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")";
    if (!tf_exec($conn, $sql, $types, array_values($data))) return false;
    return (int)mysqli_insert_id($conn);
}

function tf_update($conn, $table, array $data, $where, $whereTypes, array $whereParams, array $intCols = [], $touch = true)
{
    $sets = [];
    $types = '';
    foreach (array_keys($data) as $c) {
        $sets[] = "`$c` = ?";
        $types .= in_array($c, $intCols, true) ? 'i' : 's';
    }
    if ($touch) $sets[] = "`updated_at` = NOW()";
    $sql = "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE $where";
    return tf_exec($conn, $sql, $types . $whereTypes, array_merge(array_values($data), $whereParams));
}

/* Returns '' when every tuition table exists, otherwise a message for the admin. */
function tf_check_tables($conn)
{
    foreach (['tuition_page_settings', 'tuition_intro_blocks', 'tuition_tables', 'tuition_groups', 'tuition_rows'] as $t) {
        try {
            $res = mysqli_query($conn, "SELECT 1 FROM `$t` LIMIT 1");
            if (!$res) return "Table `$t` was not found. Import tuition_page_full.sql in phpMyAdmin.";
        } catch (Throwable $e) {
            return "Table `$t` was not found. Import tuition_page_full.sql in phpMyAdmin.";
        }
    }
    return '';
}

/* ---------- Money ---------- */

/* "$7,450.00" / "7450" / "" -> "7450.00" / null. Sets $ok = false for text that is not a number. */
function tf_amount($raw, &$ok)
{
    $ok = true;
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    $clean = str_replace([',', ' ', "\u{00A0}"], '', $raw);
    $clean = preg_replace('/^[^\d\-.]+/u', '', $clean);   // drop a leading currency sign
    if (!preg_match('/^-?\d{1,10}(\.\d{1,2})?$/', $clean)) {
        $ok = false;
        return null;
    }
    return number_format((float)$clean, 2, '.', '');
}

function tf_money($v, $cur = '$')
{
    if ($v === null || $v === '') return '';
    return $cur . number_format((float)$v, 2);
}

/* Sum one amount column of fee rows; null when no row has a number. */
function tf_sum(array $rows, $col)
{
    $sum = null;
    foreach ($rows as $r) {
        if ($r[$col] === null || $r[$col] === '') continue;
        $sum = ($sum ?? 0) + (float)$r[$col];
    }
    return $sum;
}

/* ---------- Settings (row id = 1) ---------- */
function tf_settings_bases($type = '')
{
    $flat = ['flat_title', 'flat_term', 'flat_col_charge', 'flat_col_in', 'flat_col_out', 'flat_total_label', 'flat_other_label'];
    $credit = ['credit_title', 'credit_col_in', 'credit_col_out', 'credit_total_label'];
    if ($type === 'flat') return $flat;
    if ($type === 'credit') return $credit;
    return array_merge($flat, $credit);
}

function tf_settings($conn)
{
    $rows = tf_rows($conn, "SELECT * FROM tuition_page_settings WHERE id = 1 LIMIT 1");
    if ($rows) return $rows[0];

    // Row missing (e.g. deleted by hand): create it again with the default text.
    $d = tf_defaults();
    $data = ['id' => 1, 'currency_symbol' => $d['currency']];
    foreach ($d['settings'] as $base => $values) $data += tf_lang_cols($base, $values);
    tf_insert($conn, 'tuition_page_settings', $data, ['id']);
    $rows = tf_rows($conn, "SELECT * FROM tuition_page_settings WHERE id = 1 LIMIT 1");
    return $rows ? $rows[0] : [];
}

/* Save the language fields of one block (flat / credit) + currency + show/hide. */
function tf_save_settings($conn, $type, array $values, $currency, $status)
{
    $sets = ["`currency_symbol` = ?", "`{$type}_status` = ?", "`{$type}_updated_at` = NOW()"];
    $params = [mb_substr($currency, 0, 10), tf_status($status)];
    foreach (tf_settings_bases($type) as $base) {
        foreach (array_keys(tf_langs()) as $l) {
            $sets[] = "`{$base}_{$l}` = ?";
            $params[] = mb_substr((string)($values[$base][$l] ?? ''), 0, 190);
        }
    }
    return tf_exec($conn, "UPDATE tuition_page_settings SET " . implode(', ', $sets) . " WHERE id = 1",
        str_repeat('s', count($params)), $params);
}

/* ---------- Tables (tabs), groups and rows ---------- */

/* All tabs of one type with their groups / rows, in display order. */
function tf_load_tables($conn, $type)
{
    $tables = [];
    foreach (tf_rows($conn, "SELECT * FROM tuition_tables WHERE type = ? ORDER BY sort_order ASC, id ASC", 's', [$type]) as $t) {
        $t['groups'] = [];
        $t['charges'] = [];
        $t['other'] = [];
        $tables[(int)$t['id']] = $t;
    }
    if (!$tables) return [];

    $ids = implode(',', array_map('intval', array_keys($tables)));
    $groups = [];
    foreach (tf_rows($conn, "SELECT * FROM tuition_groups WHERE table_id IN ($ids) ORDER BY sort_order ASC, id ASC") as $g) {
        $g['rows'] = [];
        $groups[(int)$g['id']] = $g;
    }
    foreach (tf_rows($conn, "SELECT * FROM tuition_rows WHERE table_id IN ($ids) ORDER BY sort_order ASC, id ASC") as $r) {
        $tid = (int)$r['table_id'];
        $gid = (int)($r['group_id'] ?? 0);
        if ($r['row_type'] === 'other') {
            $tables[$tid]['other'][] = $r;
        } elseif ($gid && isset($groups[$gid])) {
            $groups[$gid]['rows'][] = $r;
        } else {
            $tables[$tid]['charges'][] = $r;
        }
    }
    foreach ($groups as $g) {
        $tid = (int)$g['table_id'];
        if (isset($tables[$tid])) $tables[$tid]['groups'][] = $g;
    }
    return $tables;
}

/* Rows for the JS editor: [['label' => [en..ru], 'in' => '7450.00', 'out' => ...], ...] */
function tf_rows_for_js(array $rows)
{
    $out = [];
    foreach ($rows as $r) {
        $out[] = ['label' => tf_row_langs($r, 'label'), 'in' => $r['in_state'], 'out' => $r['out_state']];
    }
    return $out;
}

/* Read a row editor from POST: <prefix>_label_en[], ..., <prefix>_in[], <prefix>_out[].
   Empty lines are skipped. Sets $error for a missing English label or a wrong amount. */
function tf_post_rows($prefix, &$error)
{
    $error = '';
    $langs = array_keys(tf_langs());
    $count = count((array)($_POST[$prefix . '_label_en'] ?? []));
    $rows = [];
    for ($i = 0; $i < $count; $i++) {
        $label = [];
        $any = false;
        foreach ($langs as $l) {
            $label[$l] = trim((string)(($_POST[$prefix . '_label_' . $l] ?? [])[$i] ?? ''));
            if ($label[$l] !== '') $any = true;
        }
        $inRaw = trim((string)(($_POST[$prefix . '_in'] ?? [])[$i] ?? ''));
        $outRaw = trim((string)(($_POST[$prefix . '_out'] ?? [])[$i] ?? ''));
        if (!$any && $inRaw === '' && $outRaw === '') continue;

        if ($label['en'] === '') {
            $error = 'Every fee row needs an English label.';
            return [];
        }
        $in = tf_amount($inRaw, $okIn);
        $out = tf_amount($outRaw, $okOut);
        if (!$okIn || !$okOut) {
            $error = 'Amounts must be numbers, for example 7450 or 7,450.00 (row "' . $label['en'] . '").';
            return [];
        }
        $rows[] = ['label' => $label, 'in' => $in, 'out' => $out];
    }
    return $rows;
}

function tf_insert_rows($conn, $tableId, $groupId, $rowType, array $rows)
{
    $order = 1;
    foreach ($rows as $r) {
        $data = ['table_id' => (int)$tableId, 'group_id' => $groupId ? (int)$groupId : null, 'row_type' => $rowType]
            + tf_lang_cols('label', array_map(function ($v) { return mb_substr((string)$v, 0, 255); }, $r['label']))
            + ['in_state' => $r['in'], 'out_state' => $r['out'], 'sort_order' => $order++];
        if (tf_insert($conn, 'tuition_rows', $data, ['table_id', 'sort_order']) === false) return false;
    }
    return true;
}

/* Delete a tab together with its groups and rows. */
function tf_delete_table($conn, $id, $type)
{
    $id = (int)$id;
    $found = tf_rows($conn, "SELECT id FROM tuition_tables WHERE id = ? AND type = ?", 'is', [$id, $type]);
    if (!$found) return false;
    return tf_exec($conn, "DELETE FROM tuition_rows WHERE table_id = ?", 'i', [$id])
        && tf_exec($conn, "DELETE FROM tuition_groups WHERE table_id = ?", 'i', [$id])
        && tf_exec($conn, "DELETE FROM tuition_tables WHERE id = ?", 'i', [$id]);
}

/* ---------- Reset Default ---------- */
function tf_reset_intro($conn)
{
    if (!tf_exec($conn, "DELETE FROM tuition_intro_blocks")) return false;
    $order = 1;
    foreach (tf_defaults()['intro'] as $b) {
        $data = tf_lang_cols('title', $b['title']) + tf_lang_cols('description', $b['description'])
            + ['sort_order' => $order++, 'status' => 'Active'];
        if (tf_insert($conn, 'tuition_intro_blocks', $data, ['sort_order']) === false) return false;
    }
    return true;
}

/* Put back the default text + tabs of one block ('flat' or 'credit'). */
function tf_reset_type($conn, $type)
{
    $d = tf_defaults();
    $values = [];
    foreach (tf_settings_bases($type) as $base) $values[$base] = $d['settings'][$base];
    tf_settings($conn);   // make sure row id = 1 exists
    if (!tf_save_settings($conn, $type, $values, $d['currency'], 'Active')) return false;

    foreach (tf_rows($conn, "SELECT id FROM tuition_tables WHERE type = ?", 's', [$type]) as $t) {
        if (!tf_delete_table($conn, $t['id'], $type)) return false;
    }
    foreach ($d['tables'] as $t) {
        if ($t['type'] !== $type) continue;
        $tid = tf_insert($conn, 'tuition_tables', ['type' => $type]
            + tf_lang_cols('tab_label', $t['tab_label']) + tf_lang_cols('col_first', $t['col_first'])
            + ['sort_order' => (int)$t['sort_order'], 'status' => 'Active'], ['sort_order']);
        if (!$tid) return false;
        $gOrder = 1;
        foreach ($t['groups'] as $g) {
            $gid = tf_insert($conn, 'tuition_groups', ['table_id' => $tid] + tf_lang_cols('name', $g['name'])
                + ['sort_order' => $gOrder++, 'status' => 'Active'], ['table_id', 'sort_order']);
            if (!$gid || !tf_insert_rows($conn, $tid, $gid, 'charge', tf_fix_default_rows($g['rows']))) return false;
        }
        if (!tf_insert_rows($conn, $tid, null, 'charge', tf_fix_default_rows($t['charges']))) return false;
        if (!tf_insert_rows($conn, $tid, null, 'other', tf_fix_default_rows($t['other']))) return false;
    }
    return true;
}

function tf_fix_default_rows(array $rows)
{
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'label' => $r['label'],
            'in' => $r['in'] === null ? null : number_format((float)$r['in'], 2, '.', ''),
            'out' => $r['out'] === null ? null : number_format((float)$r['out'], 2, '.', ''),
        ];
    }
    return $out;
}

/* ---------- Shared admin UI (row editor, CSS, JS) ---------- */

/* Fee-row editor. Lines are added by JS from the <template>; data-tf-total shows the live total. */
function tf_rows_editor($prefix, $addLabel, $showTotal = false, $minRows = 1)
{
    $line = '<div class="tf-line" data-tf-line><div class="tf-linegrid">'
        . '<div class="field tf-span2"><label>Row label <span class="tf-lang-name" data-tf-lang-name></span></label>';
    foreach (tf_langs() as $code => $label) {
        $line .= '<input class="input" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . $prefix . '_label_' . $code . '[]" maxlength="255" data-key="label.' . $code . '"'
            . ' placeholder="' . tf_e($code === 'en' ? 'e.g. Tuition, 12–20 Credits' : $label . ' (empty = English)') . '">';
    }
    $line .= '</div>'
        . '<div class="field"><label>In-State</label><input class="input" name="' . $prefix . '_in[]" data-key="in" inputmode="decimal" placeholder="0.00"></div>'
        . '<div class="field"><label>Out-of-State</label><input class="input" name="' . $prefix . '_out[]" data-key="out" inputmode="decimal" placeholder="0.00"></div>'
        . '<div class="tf-line-actions">'
        . '<button type="button" class="btn-mini" data-tf-move="-1" title="Move up"><i class="fa-solid fa-arrow-up"></i></button>'
        . '<button type="button" class="btn-mini" data-tf-move="1" title="Move down"><i class="fa-solid fa-arrow-down"></i></button>'
        . '<button type="button" class="btn-mini danger" data-tf-remove title="Remove row"><i class="fa-solid fa-trash"></i></button>'
        . '</div></div></div>';

    $html = '<div class="tf-rows" data-tf-rows="' . tf_e($prefix) . '" data-tf-min="' . (int)$minRows . '">'
        . '<div class="tf-lines"></div>'
        . '<template>' . $line . '</template>'
        . '<div class="tf-rows-foot">'
        . '<button class="btn-mini primary" type="button" data-tf-add="' . tf_e($prefix) . '"><i class="fa-solid fa-plus"></i> ' . tf_e($addLabel) . '</button>';
    if ($showTotal) {
        $html .= '<div class="tf-total" data-tf-total="' . tf_e($prefix) . '"></div>';
    }
    return $html . '</div></div>';
}

/* Delete confirmation modal shared by every page. */
function tf_delete_modal()
{
    return '
  <div class="tf-backdrop" id="tfDelModal" aria-hidden="true">
    <div class="tf-modal tf-modal-sm" role="dialog" aria-modal="true" aria-labelledby="tfDelTitle">
      <form method="post">
        <input type="hidden" name="csrf" value="' . tf_e(tf_csrf()) . '">
        <input type="hidden" name="action" value="">
        <input type="hidden" name="id" value="">
        <div class="tf-modal-h">
          <h3 id="tfDelTitle">Delete</h3>
          <button type="button" class="tf-x" data-tf-close aria-label="Close">&times;</button>
        </div>
        <div class="tf-modal-b">
          আপনি কি নিশ্চিত? এটি স্থায়ীভাবে delete হয়ে যাবে।
          <div class="mini tf-del-name" data-tf-text></div>
        </div>
        <div class="tf-modal-f">
          <button type="button" class="btn btn-light" data-tf-close>Cancel</button>
          <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash"></i> Delete</button>
        </div>
      </form>
    </div>
  </div>';
}

/* Flash message box. */
function tf_flash_html($flash)
{
    if (!$flash) return '';
    $type = $flash['type'] === 'success' ? 'success' : 'danger';
    return '<div class="tf-alert tf-alert-' . $type . '" role="alert"><i class="fa-solid '
        . ($type === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation') . '"></i> '
        . tf_e($flash['text']) . '<button type="button" class="tf-alert-x" onclick="this.parentNode.remove()" aria-label="Close">&times;</button></div>';
}

function tf_ui_css()
{
    return <<<'CSS'
  <style>
    /* ===== Tuition admin: shared UI (5 languages, modals, row editor) ===== */
    .tf-lang-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 16px; padding: 4px; background: #f3f4f6; border-radius: 12px; }
    .tf-lang-tab { border: 0; background: transparent; border-radius: 9px; padding: 8px 14px; font-weight: 700; color: #374151; cursor: pointer; }
    .tf-lang-tab:hover { background: #e5e7eb; }
    .tf-lang-tab.active { background: #fff; color: #111827; box-shadow: 0 2px 8px rgba(16, 24, 40, .10); }
    .tf-req { color: #dc2626; }
    .tf-lang-scope [data-lang-pane][hidden] { display: none !important; }
    .tf-lang-note { font-size: 13px; color: #6b7280; margin: -6px 0 14px; }
    .tf-lang-name { font-weight: 600; color: #6b7280; font-size: 12px; }
    .tf-chips { display: block; }
    .tf-chip { display: inline-block; font-size: 10px; font-weight: 800; letter-spacing: .3px; border-radius: 6px; padding: 2px 6px; margin: 4px 4px 0 0; }
    .tf-chip.ok { background: #dcfce7; color: #166534; }
    .tf-chip.miss { background: #f3f4f6; color: #9ca3af; text-decoration: line-through; }

    .tf-alert { position: relative; border-radius: 12px; padding: 12px 44px 12px 16px; margin: 0 0 18px; font-weight: 600; }
    .tf-alert-success { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
    .tf-alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
    .tf-alert-x { position: absolute; right: 10px; top: 8px; border: 0; background: transparent; font-size: 20px; line-height: 1; cursor: pointer; color: inherit; }

    /* Modal (own class names, so Bootstrap's .modal never interferes) */
    body.tf-modal-open { overflow: hidden !important; }
    .tf-backdrop { position: fixed; inset: 0; background: rgba(2, 6, 23, .55); display: none; align-items: flex-start; justify-content: center; padding: 18px; z-index: 9999; overflow-y: auto; }
    .tf-backdrop.show { display: flex; }
    .tf-modal { width: min(940px, 100%); background: #fff; border-radius: 18px; box-shadow: 0 28px 80px rgba(0, 0, 0, .35); overflow: hidden; margin-top: 40px; max-height: 90vh; display: flex; flex-direction: column; }
    .tf-modal > form { display: flex; flex-direction: column; min-height: 0; max-height: 90vh; margin: 0; }
    .tf-modal-sm { width: min(520px, 100%); }
    .tf-modal-h { padding: 16px 18px; border-bottom: 1px solid #e7edf5; display: flex; justify-content: space-between; gap: 12px; align-items: center; background: #fff; }
    .tf-modal-h h3 { margin: 0; font-size: 18px; font-weight: 900; }
    .tf-modal-h .mini { margin-top: 4px; }
    .tf-x { width: 40px; height: 40px; border-radius: 12px; border: 1px solid #e7edf5; background: #fff; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font-size: 20px; flex: 0 0 auto; }
    .tf-modal-b { padding: 18px; overflow-y: auto; flex: 1 1 auto; }
    .tf-modal-f { padding: 16px 18px; border-top: 1px solid #e7edf5; display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap; background: #fff; }
    .tf-del-name { margin-top: 8px; font-weight: 700; color: #111827; }

    /* Fee-row editor */
    .tf-line { border: 1px solid #e7edf5; border-radius: 14px; padding: 12px; margin-bottom: 10px; background: #fff; }
    .tf-linegrid { display: grid; grid-template-columns: 1.6fr 1fr 1fr auto; gap: 10px; align-items: end; }
    .tf-linegrid .field { display: flex; flex-direction: column; gap: 6px; }
    .tf-linegrid label { font-weight: 800; font-size: 13px; margin: 0; }
    .tf-line-actions { display: flex; gap: 6px; }
    .tf-line-actions .btn-mini { width: 40px; padding: 0; }
    @media (max-width: 980px) { .tf-linegrid { grid-template-columns: 1fr 1fr; } .tf-linegrid .tf-span2 { grid-column: span 2; } }
    .tf-rows-foot { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
    .tf-total { font-weight: 900; color: #111827; background: #f8fafc; border: 1px solid #e7edf5; border-radius: 12px; padding: 9px 14px; }
    .tf-rows .tf-lines:empty::before { content: "No rows yet."; display: block; padding: 14px; border: 1px dashed #cbd5e1; border-radius: 14px; color: #64748b; background: #fbfdff; margin-bottom: 10px; }
    .btn-mini { height: 40px; border-radius: 12px; padding: 0 14px; border: 1px solid #e7edf5; background: #fff; font-weight: 900; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; color: #0f172a; }
    .btn-mini.danger { border-color: #fecaca; color: #991b1b; background: #fff5f5; }
    .btn-mini.primary { border-color: #bfdbfe; color: #1d4ed8; background: #eff6ff; }
    .tf-empty-row td { text-align: center; color: #64748b; padding: 22px !important; }
    .tf-amounts { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .tf-db-error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; border-radius: 14px; padding: 16px 18px; font-weight: 700; }
  </style>
CSS;
}

function tf_ui_js()
{
    return <<<'JS'
  <script>
    /* Tuition admin UI: language tabs, modals, row editor, filters, dataset tabs (no Bootstrap JS needed) */
    (function () {
      "use strict";
      const $ = (sel, root) => (root || document).querySelector(sel);
      const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));
      const LANG_NAMES = { en: "English", bn: "বাংলা", fr: "Français", es: "Español", ru: "Русский" };

      /* ---------- Language tabs ---------- */
      function setLang(scope, lang) {
        if (!scope) return;
        scope.dataset.lang = lang;
        $$(".tf-lang-tab", scope).forEach(t => {
          if (t.closest(".tf-lang-scope") === scope) t.classList.toggle("active", t.dataset.lang === lang);
        });
        $$("[data-lang-pane]", scope).forEach(p => {
          if (p.closest(".tf-lang-scope") === scope) p.hidden = p.dataset.langPane !== lang;
        });
        $$("[data-tf-lang-name]", scope).forEach(n => { n.textContent = "(" + (LANG_NAMES[lang] || lang) + ")"; });
      }
      window.tfSetLang = setLang;

      document.addEventListener("click", function (e) {
        const tab = e.target.closest(".tf-lang-tab");
        if (tab) setLang(tab.closest(".tf-lang-scope"), tab.dataset.lang);
      });

      // A required English field on a hidden language tab: show that tab so the browser can point at it.
      document.addEventListener("invalid", function (e) {
        const pane = e.target.closest ? e.target.closest("[data-lang-pane]") : null;
        if (pane && pane.hidden) setLang(pane.closest(".tf-lang-scope"), pane.dataset.langPane);
      }, true);

      $$(".tf-lang-scope").forEach(s => setLang(s, "en"));

      /* ---------- Row editor ---------- */
      function money(n) {
        return n.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      }
      function num(v) {
        const s = String(v || "").replace(/[^0-9.\-]/g, "");
        if (s === "" || isNaN(parseFloat(s))) return null;
        return parseFloat(s);
      }
      function updateTotal(box) {
        if (!box) return;
        const out = $('[data-tf-total="' + box.dataset.tfRows + '"]', box);
        if (!out) return;
        const cur = (document.body.dataset.currency || "$");
        let a = null, b = null;
        $$("[data-tf-line]", box).forEach(line => {
          const i = num($('[data-key="in"]', line).value), o = num($('[data-key="out"]', line).value);
          if (i !== null) a = (a || 0) + i;
          if (o !== null) b = (b || 0) + o;
        });
        out.textContent = "Total: " + (a === null ? "—" : cur + money(a)) + "  /  " + (b === null ? "—" : cur + money(b));
      }
      function addLine(box, data) {
        const tpl = $("template", box);
        const list = $(".tf-lines", box);
        const frag = tpl.content.cloneNode(true);
        const line = frag.querySelector("[data-tf-line]");
        if (data) {
          $$("[data-key]", line).forEach(inp => {
            const key = inp.dataset.key;
            let v = "";
            if (key.indexOf("label.") === 0) v = (data.label || {})[key.slice(6)] || "";
            else if (data[key] !== null && data[key] !== undefined && data[key] !== "") v = money(parseFloat(data[key]));
            inp.value = v;
          });
        }
        list.appendChild(frag);
        const scope = box.closest(".tf-lang-scope");
        if (scope) setLang(scope, scope.dataset.lang || "en");
        updateTotal(box);
        return line;
      }
      function fillRows(box, rows, minRows) {
        $(".tf-lines", box).innerHTML = "";
        (rows || []).forEach(r => addLine(box, r));
        for (let i = (rows || []).length; i < (minRows || 0); i++) addLine(box, null);
        updateTotal(box);
      }
      document.addEventListener("click", function (e) {
        const add = e.target.closest("[data-tf-add]");
        if (add) {
          const box = add.closest("[data-tf-rows]");
          const line = addLine(box, null);
          const first = line ? $("input:not([hidden])", line) : null;
          if (first) first.focus();
          return;
        }
        const rm = e.target.closest("[data-tf-remove]");
        if (rm) {
          const box = rm.closest("[data-tf-rows]");
          rm.closest("[data-tf-line]").remove();
          updateTotal(box);
          return;
        }
        const mv = e.target.closest("[data-tf-move]");
        if (mv) {
          const line = mv.closest("[data-tf-line]");
          if (mv.dataset.tfMove === "-1" && line.previousElementSibling) line.parentNode.insertBefore(line, line.previousElementSibling);
          if (mv.dataset.tfMove === "1" && line.nextElementSibling) line.parentNode.insertBefore(line.nextElementSibling, line);
        }
      });
      document.addEventListener("input", function (e) {
        if (e.target.matches('[data-key="in"], [data-key="out"]')) updateTotal(e.target.closest("[data-tf-rows]"));
      });

      /* ---------- Modals ---------- */
      function openModal(id, opener) {
        const m = document.getElementById(id);
        if (!m) return;
        const form = $("form", m);
        let fill = null;
        if (opener && opener.dataset.tfFill) {
          try { fill = JSON.parse(opener.dataset.tfFill); } catch (err) { fill = null; }
        }
        if (form) {
          form.reset();
          $$('input[type="hidden"]', form).forEach(h => { if (h.name !== "csrf" && !h.hasAttribute("data-keep")) h.value = h.defaultValue; });
        }
        const title = $("[data-tf-modal-title]", m);
        if (title) title.textContent = (opener && opener.dataset.tfTitle) || title.dataset.tfModalTitle || title.textContent;
        const text = $("[data-tf-text]", m);
        if (text) text.textContent = "";

        $$("[data-tf-rows]", m).forEach(box => {
          const rows = fill && fill.__rows ? fill.__rows[box.dataset.tfRows] : null;
          fillRows(box, rows, rows ? 0 : parseInt(box.dataset.tfMin || "1", 10));
        });
        if (fill) {
          Object.keys(fill).forEach(k => {
            if (k === "__rows") return;
            if (k === "__text") { if (text) text.textContent = fill[k]; return; }
            $$('[name="' + k + '"]', m).forEach(el => {
              if (el.type === "checkbox") el.checked = !!fill[k];
              else el.value = fill[k] === null ? "" : fill[k];
            });
          });
        }
        // "Add" buttons can pre-select the tab that is open in the list (e.g. Add Group -> current tab).
        if (opener && opener.dataset.tfDsField && !(fill && fill.id)) {
          const scope = opener.dataset.tfDsScopeOf;
          const val = activeDs[scope];
          const field = $('[name="' + opener.dataset.tfDsField + '"]', m);
          if (field && val !== undefined) field.value = val;
          const tabBtn = $('[data-tf-ds-scope="' + scope + '"][data-tf-ds="' + val + '"][data-next-order]');
          const order = $('[name="sort_order"]', m);
          if (tabBtn && order) order.value = tabBtn.dataset.nextOrder;
        }
        $$("[data-tf-rows]", m).forEach(updateTotal);
        $$(".tf-lang-scope", m).forEach(s => setLang(s, "en"));

        m.classList.add("show");
        m.setAttribute("aria-hidden", "false");
        document.body.classList.add("tf-modal-open");
        const first = $("input:not([type=hidden]):not([readonly]):not([hidden]), textarea:not([hidden]), select", m);
        if (first) setTimeout(() => first.focus(), 50);
      }
      function closeModal(m) {
        if (!m) return;
        m.classList.remove("show");
        m.setAttribute("aria-hidden", "true");
        if (!$(".tf-backdrop.show")) document.body.classList.remove("tf-modal-open");
      }
      document.addEventListener("click", function (e) {
        const opener = e.target.closest("[data-tf-open]");
        if (opener) { e.preventDefault(); openModal(opener.dataset.tfOpen, opener); return; }
        const closer = e.target.closest("[data-tf-close]");
        if (closer) { closeModal(closer.closest(".tf-backdrop")); return; }
        if (e.target.classList && e.target.classList.contains("tf-backdrop")) closeModal(e.target);
      });
      document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") $$(".tf-backdrop.show").forEach(closeModal);
      });

      /* ---------- Dataset tabs (tab buttons switch the list and the preview together) ---------- */
      const activeDs = {};
      function showDataset(scope, ds) {
        activeDs[scope] = String(ds);
        $$('[data-tf-ds-scope="' + scope + '"][data-tf-ds]').forEach(b => b.classList.toggle("active", b.dataset.tfDs === String(ds)));
        $$('[data-ds-scope="' + scope + '"][data-ds]').forEach(el => { el.hidden = el.dataset.ds !== String(ds); });
        $$("table[data-tf-list]").forEach(t => applyFilter(t.id));
      }
      document.addEventListener("click", function (e) {
        const b = e.target.closest("[data-tf-ds]");
        if (b && b.dataset.tfDsScope) showDataset(b.dataset.tfDsScope, b.dataset.tfDs);
      });

      /* ---------- Search / status filter for list tables ---------- */
      function applyFilter(tableId) {
        const table = document.getElementById(tableId);
        if (!table) return;
        const qEl = $('[data-tf-filter="' + tableId + '"]');
        const sEl = $('[data-tf-status="' + tableId + '"]');
        const q = qEl ? qEl.value.trim().toLowerCase() : "";
        const st = sEl ? sEl.value.toLowerCase() : "all";
        const dsScope = table.dataset.dsScope || "";
        let shown = 0;
        const rows = $$("tbody tr[data-search]", table);
        rows.forEach(r => {
          let ok = (!q || r.dataset.search.indexOf(q) !== -1) && (st === "all" || r.dataset.status === st);
          if (ok && dsScope && activeDs[dsScope] !== undefined && r.dataset.ds !== undefined) ok = r.dataset.ds === activeDs[dsScope];
          r.style.display = ok ? "" : "none";
          if (ok) shown++;
        });
        const empty = $("tbody tr.tf-no-match", table);
        if (empty) empty.style.display = (rows.length && !shown) ? "" : "none";
      }
      $$("[data-tf-filter]").forEach(el => el.addEventListener("input", () => applyFilter(el.dataset.tfFilter)));
      $$("[data-tf-status]").forEach(el => el.addEventListener("change", () => applyFilter(el.dataset.tfStatus)));
      $$("[data-tf-clear]").forEach(el => el.addEventListener("click", () => {
        const id = el.dataset.tfClear;
        const q = $('[data-tf-filter="' + id + '"]'), s = $('[data-tf-status="' + id + '"]');
        if (q) q.value = "";
        if (s) s.value = "all";
        applyFilter(id);
      }));

      // First dataset of every scope is active on load (or the one in the URL hash, e.g. #ds-flat-2).
      const hash = (location.hash || "").replace("#", "");
      const scopes = {};
      $$("[data-tf-ds][data-tf-ds-scope]").forEach(b => { if (!(b.dataset.tfDsScope in scopes)) scopes[b.dataset.tfDsScope] = b.dataset.tfDs; });
      Object.keys(scopes).forEach(scope => {
        const m = hash.match(new RegExp("^ds-" + scope + "-(\\d+)$"));
        const wanted = m && $('[data-tf-ds-scope="' + scope + '"][data-tf-ds="' + m[1] + '"]') ? m[1] : scopes[scope];
        showDataset(scope, wanted);
      });
      $$("table[data-tf-list]").forEach(t => applyFilter(t.id));

      // Preview language switch: also used by the preview tabs inside each language pane.
      document.addEventListener("click", function (e) {
        const p = e.target.closest("[data-tf-prev-tab]");
        if (!p) return;
        const box = p.closest("[data-tf-prev]");
        $$("[data-tf-prev-tab]", box).forEach(b => b.classList.toggle("active", b === p));
        $$("[data-tf-prev-pane]", box).forEach(el => { el.hidden = el.dataset.tfPrevPane !== p.dataset.tfPrevTab; });
      });
    })();
  </script>
JS;
}

/* Default content (same as tuition_page_full.sql). Used by the Reset Default buttons. */
function tf_defaults()
{
    return [
        'currency' => '$',
        'settings' => [
            'flat_title' => ['en' => 'Flat-Rate Tuition', 'bn' => 'ফ্ল্যাট-রেট টিউশন', 'fr' => 'Frais de scolarité forfaitaires', 'es' => 'Matrícula de tarifa fija', 'ru' => 'Обучение по фиксированной ставке'],
            'flat_term' => ['en' => 'Fall 2026 – Spring 2027', 'bn' => 'ফল ২০২৬ – স্প্রিং ২০২৭', 'fr' => 'Automne 2026 – Printemps 2027', 'es' => 'Otoño 2026 – Primavera 2027', 'ru' => 'Осень 2026 – весна 2027'],
            'flat_col_charge' => ['en' => 'Tuition & Fees', 'bn' => 'টিউশন ও ফি', 'fr' => 'Scolarité et frais', 'es' => 'Matrícula y tasas', 'ru' => 'Обучение и сборы'],
            'flat_col_in' => ['en' => 'In-State (per Semester)', 'bn' => 'ইন-স্টেট (প্রতি সেমিস্টার)', 'fr' => 'Résidents (par semestre)', 'es' => 'Residentes (por semestre)', 'ru' => 'Резиденты штата (за семестр)'],
            'flat_col_out' => ['en' => 'Out-of-State (per Semester)', 'bn' => 'আউট-অব-স্টেট (প্রতি সেমিস্টার)', 'fr' => 'Non-résidents (par semestre)', 'es' => 'No residentes (por semestre)', 'ru' => 'Нерезиденты (за семестр)'],
            'flat_total_label' => ['en' => 'Total', 'bn' => 'মোট', 'fr' => 'Total', 'es' => 'Total', 'ru' => 'Итого'],
            'flat_other_label' => ['en' => 'Other Fees per Semester', 'bn' => 'প্রতি সেমিস্টারের অন্যান্য ফি', 'fr' => 'Autres frais par semestre', 'es' => 'Otras tasas por semestre', 'ru' => 'Прочие сборы за семестр'],
            'credit_title' => ['en' => 'Per-Credit Tuition (Undergraduate)', 'bn' => 'প্রতি ক্রেডিট টিউশন (স্নাতক)', 'fr' => 'Frais par crédit (premier cycle)', 'es' => 'Matrícula por crédito (pregrado)', 'ru' => 'Оплата за кредит (бакалавриат)'],
            'credit_col_in' => ['en' => 'In-State (per Credit)', 'bn' => 'ইন-স্টেট (প্রতি ক্রেডিট)', 'fr' => 'Résidents (par crédit)', 'es' => 'Residentes (por crédito)', 'ru' => 'Резиденты штата (за кредит)'],
            'credit_col_out' => ['en' => 'Out-of-State (per Credit)', 'bn' => 'আউট-অব-স্টেট (প্রতি ক্রেডিট)', 'fr' => 'Non-résidents (par crédit)', 'es' => 'No residentes (por crédito)', 'ru' => 'Нерезиденты (за кредит)'],
            'credit_total_label' => ['en' => 'Total per Credit', 'bn' => 'প্রতি ক্রেডিটে মোট', 'fr' => 'Total par crédit', 'es' => 'Total por crédito', 'ru' => 'Итого за кредит'],
        ],
        'intro' => [
            ['title' => ['en' => 'About Tuition & Fees', 'bn' => 'টিউশন ও ফি সম্পর্কে', 'fr' => 'À propos des frais de scolarité', 'es' => 'Acerca de la matrícula y las tasas', 'ru' => 'О стоимости обучения и сборах'],
             'description' => ['en' => 'Tuition rates for the Fall and Spring semesters are approved by the Board of Trustees each July, ahead of the new academic year, while Summer rates are approved in February before the term begins. Registration periods, payment deadlines and other key dates are published in the Academic Calendar.', 'bn' => 'ফল ও স্প্রিং সেমিস্টারের টিউশন হার প্রতি বছর জুলাই মাসে, নতুন শিক্ষাবর্ষ শুরুর আগে, বোর্ড অব ট্রাস্টিজ অনুমোদন করে; আর সামার সেমিস্টারের হার অনুমোদিত হয় ফেব্রুয়ারিতে, সেমিস্টার শুরুর আগে। নিবন্ধনের সময়সূচি, ফি পরিশোধের শেষ তারিখ ও অন্যান্য গুরুত্বপূর্ণ তারিখ একাডেমিক ক্যালেন্ডারে প্রকাশ করা হয়।', 'fr' => 'Les frais de scolarité des semestres d\'automne et de printemps sont approuvés chaque année en juillet par le Conseil d\'administration, avant le début de l\'année universitaire, tandis que les tarifs d\'été sont approuvés en février, avant le début de la session. Les périodes d\'inscription, les dates limites de paiement et les autres dates importantes sont publiées dans le calendrier universitaire.', 'es' => 'Las tarifas de matrícula de los semestres de otoño y primavera las aprueba la Junta de Síndicos cada mes de julio, antes del inicio del año académico, mientras que las tarifas de verano se aprueban en febrero, antes del comienzo del periodo. Los plazos de inscripción, las fechas límite de pago y otras fechas clave se publican en el Calendario Académico.', 'ru' => 'Стоимость обучения на осенний и весенний семестры ежегодно утверждается Попечительским советом в июле, до начала учебного года, а летние тарифы утверждаются в феврале, до начала семестра. Сроки регистрации, крайние даты оплаты и другие важные даты публикуются в академическом календаре.']],
            ['title' => ['en' => 'Undergraduate Students', 'bn' => 'স্নাতক শিক্ষার্থী', 'fr' => 'Étudiants de premier cycle', 'es' => 'Estudiantes de pregrado', 'ru' => 'Студенты бакалавриата'],
             'description' => ['en' => 'Undergraduate students enrolled in 12 to 20 credits in the Fall or Spring semester pay a single flat-rate tuition. Students taking fewer than 12 credits, or more than 20, are charged the per-credit rate for their residency status. Flat-rate tuition does not apply to the Summer term, when all undergraduate courses are charged at a reduced per-credit rate.', 'bn' => 'ফল বা স্প্রিং সেমিস্টারে ১২ থেকে ২০ ক্রেডিটে ভর্তি স্নাতক শিক্ষার্থীরা একটি নির্দিষ্ট ফ্ল্যাট-রেট টিউশন পরিশোধ করে। ১২ ক্রেডিটের কম বা ২০ ক্রেডিটের বেশি নিলে আবাসিক অবস্থা অনুযায়ী প্রতি ক্রেডিট হারে ফি নেওয়া হয়। সামার সেমিস্টারে ফ্ল্যাট-রেট প্রযোজ্য নয়; তখন সব স্নাতক কোর্সে হ্রাসকৃত প্রতি ক্রেডিট হার প্রযোজ্য।', 'fr' => 'Les étudiants de premier cycle inscrits à 12 à 20 crédits au semestre d\'automne ou de printemps paient des frais de scolarité forfaitaires. En dessous de 12 crédits ou au-delà de 20, le tarif par crédit correspondant au statut de résidence s\'applique. Le forfait ne s\'applique pas à la session d\'été, durant laquelle tous les cours de premier cycle sont facturés à un tarif réduit par crédit.', 'es' => 'Los estudiantes de pregrado inscritos en 12 a 20 créditos en el semestre de otoño o primavera pagan una matrícula de tarifa fija. Quienes cursen menos de 12 créditos o más de 20 pagan la tarifa por crédito correspondiente a su condición de residencia. La tarifa fija no se aplica en el periodo de verano, cuando todos los cursos de pregrado se cobran a una tarifa reducida por crédito.', 'ru' => 'Студенты бакалавриата, записанные на 12–20 кредитов в осеннем или весеннем семестре, оплачивают обучение по фиксированной ставке. При записи менее чем на 12 или более чем на 20 кредитов оплата взимается по ставке за кредит в зависимости от статуса резидентства. Фиксированная ставка не действует в летнем семестре: все курсы бакалавриата летом оплачиваются по сниженной ставке за кредит.']],
            ['title' => ['en' => 'Graduate Students', 'bn' => 'স্নাতকোত্তর শিক্ষার্থী', 'fr' => 'Étudiants des cycles supérieurs', 'es' => 'Estudiantes de posgrado', 'ru' => 'Студенты магистратуры'],
             'description' => ['en' => 'Graduate students enrolled in 9 to 15 credits per semester pay the graduate flat rate for their faculty, while part-time graduate study is charged per credit. Scholarships, assistantships and instalment plans are available to eligible students; please contact the Office of Student Finance for guidance.', 'bn' => 'প্রতি সেমিস্টারে ৯ থেকে ১৫ ক্রেডিটে ভর্তি স্নাতকোত্তর শিক্ষার্থীরা নিজ অনুষদের স্নাতকোত্তর ফ্ল্যাট-রেট পরিশোধ করে, আর খণ্ডকালীন স্নাতকোত্তর অধ্যয়নের ফি প্রতি ক্রেডিট হারে নেওয়া হয়। যোগ্য শিক্ষার্থীদের জন্য স্কলারশিপ, অ্যাসিস্ট্যান্টশিপ ও কিস্তিতে পরিশোধের সুযোগ রয়েছে; বিস্তারিত জানতে স্টুডেন্ট ফিন্যান্স অফিসে যোগাযোগ করুন।', 'fr' => 'Les étudiants des cycles supérieurs inscrits à 9 à 15 crédits par semestre paient le forfait de leur faculté, tandis que les études à temps partiel sont facturées par crédit. Des bourses, des assistanats et des plans de paiement échelonné sont proposés aux étudiants admissibles ; pour plus d\'informations, contactez le Bureau des finances étudiantes.', 'es' => 'Los estudiantes de posgrado inscritos en 9 a 15 créditos por semestre pagan la tarifa fija de posgrado de su facultad, mientras que los estudios de posgrado a tiempo parcial se cobran por crédito. Hay becas, ayudantías y planes de pago a plazos para los estudiantes que reúnan los requisitos; para más información, comunícate con la Oficina de Finanzas Estudiantiles.', 'ru' => 'Студенты магистратуры, записанные на 9–15 кредитов в семестр, оплачивают обучение по фиксированной ставке своего факультета, а обучение по неполной программе оплачивается за каждый кредит. Для подходящих студентов доступны стипендии, ассистентские должности и оплата в рассрочку; за подробностями обращайтесь в Отдел студенческих финансов.']],
        ],
        'tables' => [
            [
                'type' => 'flat', 'sort_order' => 1,
                'tab_label' => ['en' => 'Undergraduate Tuition', 'bn' => 'স্নাতক টিউশন', 'fr' => 'Premier cycle', 'es' => 'Matrícula de pregrado', 'ru' => 'Бакалавриат'],
                'col_first' => ['en' => 'Undergraduate – Faculty', 'bn' => 'স্নাতক – অনুষদ', 'fr' => 'Premier cycle – Faculté', 'es' => 'Pregrado – Facultad', 'ru' => 'Бакалавриат – факультет'],
                'groups' => [
                    ['name' => ['en' => 'Faculty of Science & Engineering', 'bn' => 'বিজ্ঞান ও প্রকৌশল অনুষদ', 'fr' => 'Faculté des sciences et de l\'ingénierie', 'es' => 'Facultad de Ciencias e Ingeniería', 'ru' => 'Факультет естественных наук и инженерии'], 'rows' => [
                        ['label' => ['en' => 'Tuition, 12–20 Credits (Full-Time)', 'bn' => 'টিউশন, ১২–২০ ক্রেডিট (পূর্ণকালীন)', 'fr' => 'Scolarité, 12 à 20 crédits (temps plein)', 'es' => 'Matrícula, 12–20 créditos (tiempo completo)', 'ru' => 'Обучение, 12–20 кредитов (очная форма)'], 'in' => 7450.00, 'out' => 12850.00],
                        ['label' => ['en' => 'Education & General Fee', 'bn' => 'শিক্ষা ও সাধারণ ফি', 'fr' => 'Frais d\'enseignement et frais généraux', 'es' => 'Tasa educativa y general', 'ru' => 'Образовательный и общий сбор'], 'in' => 860.00, 'out' => 860.00],
                        ['label' => ['en' => 'Technology & Laboratory Fee', 'bn' => 'প্রযুক্তি ও ল্যাবরেটরি ফি', 'fr' => 'Frais de technologie et de laboratoire', 'es' => 'Tasa de tecnología y laboratorio', 'ru' => 'Сбор за технологии и лаборатории'], 'in' => 320.00, 'out' => 320.00],
                    ]],
                    ['name' => ['en' => 'Faculty of Business & Economics', 'bn' => 'ব্যবসায় ও অর্থনীতি অনুষদ', 'fr' => 'Faculté de gestion et d\'économie', 'es' => 'Facultad de Negocios y Economía', 'ru' => 'Факультет бизнеса и экономики'], 'rows' => [
                        ['label' => ['en' => 'Tuition, 12–20 Credits (Full-Time)', 'bn' => 'টিউশন, ১২–২০ ক্রেডিট (পূর্ণকালীন)', 'fr' => 'Scolarité, 12 à 20 crédits (temps plein)', 'es' => 'Matrícula, 12–20 créditos (tiempo completo)', 'ru' => 'Обучение, 12–20 кредитов (очная форма)'], 'in' => 7250.00, 'out' => 12450.00],
                        ['label' => ['en' => 'Education & General Fee', 'bn' => 'শিক্ষা ও সাধারণ ফি', 'fr' => 'Frais d\'enseignement et frais généraux', 'es' => 'Tasa educativa y general', 'ru' => 'Образовательный и общий сбор'], 'in' => 860.00, 'out' => 860.00],
                        ['label' => ['en' => 'Facilities Fee', 'bn' => 'ফ্যাসিলিটিজ ফি', 'fr' => 'Frais d\'installations', 'es' => 'Tasa de instalaciones', 'ru' => 'Сбор за пользование инфраструктурой'], 'in' => 240.00, 'out' => 240.00],
                    ]],
                    ['name' => ['en' => 'Faculty of Arts & Law', 'bn' => 'কলা ও আইন অনুষদ', 'fr' => 'Faculté des lettres et de droit', 'es' => 'Facultad de Artes y Derecho', 'ru' => 'Факультет гуманитарных наук и права'], 'rows' => [
                        ['label' => ['en' => 'Tuition, 12–20 Credits (Full-Time)', 'bn' => 'টিউশন, ১২–২০ ক্রেডিট (পূর্ণকালীন)', 'fr' => 'Scolarité, 12 à 20 crédits (temps plein)', 'es' => 'Matrícula, 12–20 créditos (tiempo completo)', 'ru' => 'Обучение, 12–20 кредитов (очная форма)'], 'in' => 6980.00, 'out' => 12150.00],
                        ['label' => ['en' => 'Education & General Fee', 'bn' => 'শিক্ষা ও সাধারণ ফি', 'fr' => 'Frais d\'enseignement et frais généraux', 'es' => 'Tasa educativa y general', 'ru' => 'Образовательный и общий сбор'], 'in' => 860.00, 'out' => 860.00],
                        ['label' => ['en' => 'Library & Learning Resources Fee', 'bn' => 'লাইব্রেরি ও শিক্ষা উপকরণ ফি', 'fr' => 'Frais de bibliothèque et de ressources pédagogiques', 'es' => 'Tasa de biblioteca y recursos de aprendizaje', 'ru' => 'Сбор за библиотеку и учебные ресурсы'], 'in' => 210.00, 'out' => 210.00],
                    ]],
                ],
                'charges' => [
                ],
                'other' => [
                    ['label' => ['en' => 'Non-Matriculated Student Fee (if applicable)', 'bn' => 'নন-ম্যাট্রিকুলেটেড শিক্ষার্থী ফি (প্রযোজ্য ক্ষেত্রে)', 'fr' => 'Frais d\'étudiant non inscrit à un programme (le cas échéant)', 'es' => 'Tasa de estudiante no matriculado en un programa (si corresponde)', 'ru' => 'Сбор для слушателей вне программы (при необходимости)'], 'in' => 65.00, 'out' => 65.00],
                ],
            ],
            [
                'type' => 'flat', 'sort_order' => 2,
                'tab_label' => ['en' => 'Graduate Tuition', 'bn' => 'স্নাতকোত্তর টিউশন', 'fr' => 'Cycles supérieurs', 'es' => 'Matrícula de posgrado', 'ru' => 'Магистратура'],
                'col_first' => ['en' => 'Graduate – Faculty', 'bn' => 'স্নাতকোত্তর – অনুষদ', 'fr' => 'Cycles supérieurs – Faculté', 'es' => 'Posgrado – Facultad', 'ru' => 'Магистратура – факультет'],
                'groups' => [
                    ['name' => ['en' => 'Faculty of Science & Engineering', 'bn' => 'বিজ্ঞান ও প্রকৌশল অনুষদ', 'fr' => 'Faculté des sciences et de l\'ingénierie', 'es' => 'Facultad de Ciencias e Ingeniería', 'ru' => 'Факультет естественных наук и инженерии'], 'rows' => [
                        ['label' => ['en' => 'Tuition, 9–15 Credits (Full-Time)', 'bn' => 'টিউশন, ৯–১৫ ক্রেডিট (পূর্ণকালীন)', 'fr' => 'Scolarité, 9 à 15 crédits (temps plein)', 'es' => 'Matrícula, 9–15 créditos (tiempo completo)', 'ru' => 'Обучение, 9–15 кредитов (очная форма)'], 'in' => 9200.00, 'out' => 14600.00],
                        ['label' => ['en' => 'Education & General Fee', 'bn' => 'শিক্ষা ও সাধারণ ফি', 'fr' => 'Frais d\'enseignement et frais généraux', 'es' => 'Tasa educativa y general', 'ru' => 'Образовательный и общий сбор'], 'in' => 920.00, 'out' => 920.00],
                        ['label' => ['en' => 'Technology & Laboratory Fee', 'bn' => 'প্রযুক্তি ও ল্যাবরেটরি ফি', 'fr' => 'Frais de technologie et de laboratoire', 'es' => 'Tasa de tecnología y laboratorio', 'ru' => 'Сбор за технологии и лаборатории'], 'in' => 350.00, 'out' => 350.00],
                    ]],
                    ['name' => ['en' => 'Faculty of Business & Economics', 'bn' => 'ব্যবসায় ও অর্থনীতি অনুষদ', 'fr' => 'Faculté de gestion et d\'économie', 'es' => 'Facultad de Negocios y Economía', 'ru' => 'Факультет бизнеса и экономики'], 'rows' => [
                        ['label' => ['en' => 'Tuition, 9–15 Credits (Full-Time)', 'bn' => 'টিউশন, ৯–১৫ ক্রেডিট (পূর্ণকালীন)', 'fr' => 'Scolarité, 9 à 15 crédits (temps plein)', 'es' => 'Matrícula, 9–15 créditos (tiempo completo)', 'ru' => 'Обучение, 9–15 кредитов (очная форма)'], 'in' => 8950.00, 'out' => 14200.00],
                        ['label' => ['en' => 'Education & General Fee', 'bn' => 'শিক্ষা ও সাধারণ ফি', 'fr' => 'Frais d\'enseignement et frais généraux', 'es' => 'Tasa educativa y general', 'ru' => 'Образовательный и общий сбор'], 'in' => 920.00, 'out' => 920.00],
                        ['label' => ['en' => 'Facilities Fee', 'bn' => 'ফ্যাসিলিটিজ ফি', 'fr' => 'Frais d\'installations', 'es' => 'Tasa de instalaciones', 'ru' => 'Сбор за пользование инфраструктурой'], 'in' => 260.00, 'out' => 260.00],
                    ]],
                    ['name' => ['en' => 'Faculty of Arts & Law', 'bn' => 'কলা ও আইন অনুষদ', 'fr' => 'Faculté des lettres et de droit', 'es' => 'Facultad de Artes y Derecho', 'ru' => 'Факультет гуманитарных наук и права'], 'rows' => [
                        ['label' => ['en' => 'Tuition, 9–15 Credits (Full-Time)', 'bn' => 'টিউশন, ৯–১৫ ক্রেডিট (পূর্ণকালীন)', 'fr' => 'Scolarité, 9 à 15 crédits (temps plein)', 'es' => 'Matrícula, 9–15 créditos (tiempo completo)', 'ru' => 'Обучение, 9–15 кредитов (очная форма)'], 'in' => 8600.00, 'out' => 13750.00],
                        ['label' => ['en' => 'Education & General Fee', 'bn' => 'শিক্ষা ও সাধারণ ফি', 'fr' => 'Frais d\'enseignement et frais généraux', 'es' => 'Tasa educativa y general', 'ru' => 'Образовательный и общий сбор'], 'in' => 920.00, 'out' => 920.00],
                        ['label' => ['en' => 'Library & Learning Resources Fee', 'bn' => 'লাইব্রেরি ও শিক্ষা উপকরণ ফি', 'fr' => 'Frais de bibliothèque et de ressources pédagogiques', 'es' => 'Tasa de biblioteca y recursos de aprendizaje', 'ru' => 'Сбор за библиотеку и учебные ресурсы'], 'in' => 230.00, 'out' => 230.00],
                    ]],
                ],
                'charges' => [
                ],
                'other' => [
                    ['label' => ['en' => 'Thesis Continuation Fee (if applicable)', 'bn' => 'থিসিস কন্টিনিউয়েশন ফি (প্রযোজ্য ক্ষেত্রে)', 'fr' => 'Frais de prolongation de mémoire (le cas échéant)', 'es' => 'Tasa de continuación de tesis (si corresponde)', 'ru' => 'Сбор за продление работы над диссертацией (при необходимости)'], 'in' => 150.00, 'out' => 150.00],
                    ['label' => ['en' => 'Non-Matriculated Student Fee (if applicable)', 'bn' => 'নন-ম্যাট্রিকুলেটেড শিক্ষার্থী ফি (প্রযোজ্য ক্ষেত্রে)', 'fr' => 'Frais d\'étudiant non inscrit à un programme (le cas échéant)', 'es' => 'Tasa de estudiante no matriculado en un programa (si corresponde)', 'ru' => 'Сбор для слушателей вне программы (при необходимости)'], 'in' => 65.00, 'out' => 65.00],
                ],
            ],
            [
                'type' => 'credit', 'sort_order' => 1,
                'tab_label' => ['en' => 'Fall 2026 – Spring 2027', 'bn' => 'ফল ২০২৬ – স্প্রিং ২০২৭', 'fr' => 'Automne 2026 – Printemps 2027', 'es' => 'Otoño 2026 – Primavera 2027', 'ru' => 'Осень 2026 – весна 2027'],
                'col_first' => ['en' => 'Undergraduate – Per-Credit Charges', 'bn' => 'স্নাতক – প্রতি ক্রেডিট ফি', 'fr' => 'Premier cycle – Frais par crédit', 'es' => 'Pregrado – Cargos por crédito', 'ru' => 'Бакалавриат – оплата за кредит'],
                'groups' => [
                ],
                'charges' => [
                    ['label' => ['en' => 'Tuition per Credit', 'bn' => 'প্রতি ক্রেডিট টিউশন', 'fr' => 'Scolarité par crédit', 'es' => 'Matrícula por crédito', 'ru' => 'Обучение за кредит'], 'in' => 650.00, 'out' => 985.00],
                    ['label' => ['en' => 'Education & General Fee per Credit', 'bn' => 'প্রতি ক্রেডিট শিক্ষা ও সাধারণ ফি', 'fr' => 'Frais d\'enseignement et frais généraux par crédit', 'es' => 'Tasa educativa y general por crédito', 'ru' => 'Образовательный и общий сбор за кредит'], 'in' => 72.00, 'out' => 72.00],
                    ['label' => ['en' => 'Technology Fee per Credit', 'bn' => 'প্রতি ক্রেডিট প্রযুক্তি ফি', 'fr' => 'Frais de technologie par crédit', 'es' => 'Tasa de tecnología por crédito', 'ru' => 'Технологический сбор за кредит'], 'in' => 18.00, 'out' => 18.00],
                ],
                'other' => [
                    ['label' => ['en' => 'Non-Matriculated Student Fee, per Semester (if applicable)', 'bn' => 'নন-ম্যাট্রিকুলেটেড শিক্ষার্থী ফি, প্রতি সেমিস্টার (প্রযোজ্য ক্ষেত্রে)', 'fr' => 'Frais d\'étudiant non inscrit à un programme, par semestre (le cas échéant)', 'es' => 'Tasa de estudiante no matriculado, por semestre (si corresponde)', 'ru' => 'Сбор для слушателей вне программы, за семестр (при необходимости)'], 'in' => 65.00, 'out' => 65.00],
                ],
            ],
            [
                'type' => 'credit', 'sort_order' => 2,
                'tab_label' => ['en' => 'Summer 2026', 'bn' => 'সামার ২০২৬', 'fr' => 'Été 2026', 'es' => 'Verano 2026', 'ru' => 'Лето 2026'],
                'col_first' => ['en' => 'Undergraduate – Summer Per-Credit Charges', 'bn' => 'স্নাতক – সামার প্রতি ক্রেডিট ফি', 'fr' => 'Premier cycle – Frais par crédit (été)', 'es' => 'Pregrado – Cargos por crédito (verano)', 'ru' => 'Бакалавриат – оплата за кредит (лето)'],
                'groups' => [
                ],
                'charges' => [
                    ['label' => ['en' => 'Tuition per Credit (Summer Rate)', 'bn' => 'প্রতি ক্রেডিট টিউশন (সামার হার)', 'fr' => 'Scolarité par crédit (tarif d\'été)', 'es' => 'Matrícula por crédito (tarifa de verano)', 'ru' => 'Обучение за кредит (летний тариф)'], 'in' => 585.00, 'out' => 890.00],
                    ['label' => ['en' => 'Education & General Fee per Credit', 'bn' => 'প্রতি ক্রেডিট শিক্ষা ও সাধারণ ফি', 'fr' => 'Frais d\'enseignement et frais généraux par crédit', 'es' => 'Tasa educativa y general por crédito', 'ru' => 'Образовательный и общий сбор за кредит'], 'in' => 72.00, 'out' => 72.00],
                    ['label' => ['en' => 'Technology Fee per Credit', 'bn' => 'প্রতি ক্রেডিট প্রযুক্তি ফি', 'fr' => 'Frais de technologie par crédit', 'es' => 'Tasa de tecnología por crédito', 'ru' => 'Технологический сбор за кредит'], 'in' => 18.00, 'out' => 18.00],
                ],
                'other' => [
                    ['label' => ['en' => 'Non-Matriculated Student Fee, per Semester (if applicable)', 'bn' => 'নন-ম্যাট্রিকুলেটেড শিক্ষার্থী ফি, প্রতি সেমিস্টার (প্রযোজ্য ক্ষেত্রে)', 'fr' => 'Frais d\'étudiant non inscrit à un programme, par semestre (le cas échéant)', 'es' => 'Tasa de estudiante no matriculado, por semestre (si corresponde)', 'ru' => 'Сбор для слушателей вне программы, за семестр (при необходимости)'], 'in' => 65.00, 'out' => 65.00],
                ],
            ],
        ],
    ];
}
