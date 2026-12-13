<?php
/* Shared look of the admin login / register / logout / security pages (css/nx-auth.css). */

function nx_icon($name)
{
    $p = [
        'shield' => '<path d="M12 2.5 4.5 5.6v5.7c0 4.7 3.1 8.9 7.5 10.2 4.4-1.3 7.5-5.5 7.5-10.2V5.6L12 2.5Z"/><path d="m8.6 12.1 2.4 2.4 4.5-4.7"/>',
        'lock'   => '<rect x="5" y="10.5" width="14" height="10" rx="2.4"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/><circle cx="12" cy="15.4" r="1.2"/>',
        'user'   => '<circle cx="9.5" cy="8" r="3.6"/><path d="M3 20c.4-3.6 3.1-5.8 6.5-5.8S15.600 16.400 16 20"/><path d="M19 8v6M16 11h6"/>',
        'out'    => '<path d="M9 4H6.5A2.5 2.5 0 0 0 4 6.5v11A2.500 2.500 0 0 0 6.500 20H9"/><path d="M15 8l4 4-4 4M19 12H9"/>',
        'check'  => '<path d="m5 12.500 4.500 4.500L19 7.500"/>',
    ][$name] ?? '';

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/*  $o = [ 'icon'=>'shield', 'heading'=>'', 'intro'=>'', 'steps'=>[..], 'active'=>1, 'done'=>0, 'note'=>'' ]  */
function nx_auth_start($title, array $o, $wide = false)
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');

    $steps = '';
    foreach (($o['steps'] ?? []) as $i => $s) {
        $n   = $i + 1;
        $cls = $n === (int)($o['active'] ?? 1) ? 'on' : ($n <= (int)($o['done'] ?? 0) ? 'done' : '');
        $steps .= '<li class="' . $cls . '"><span class="n">' . ($n <= (int)($o['done'] ?? 0) && $cls !== 'on' ? nx_icon('check') : $n) . '</span>' . h($s) . '</li>';
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?php echo h($title); ?></title>
  <link rel="shortcut icon" href="images/fav.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Inter:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="css/nx-auth.css">
</head>
<body class="nx-auth">
<div class="nx-wrap">
  <aside class="nx-side">
    <div class="nx-side-in">
      <div class="nx-ico"><?php echo nx_icon($o['icon'] ?? 'shield'); ?></div>
      <h1><?php echo h($o['heading'] ?? ''); ?></h1>
      <p class="nx-intro"><?php echo h($o['intro'] ?? ''); ?></p>
      <?php if ($steps) { ?>
        <ol class="nx-steps"><?php echo $steps; ?></ol>
      <?php } ?>
      <?php if (!empty($o['note'])) { ?>
        <div class="nx-note"><?php echo h($o['note']); ?></div>
      <?php } ?>
    </div>
  </aside>

  <main class="nx-main">
    <div style="width:100%;max-width:<?php echo $wide ? 560 : 460; ?>px;position:relative;z-index:1">
      <div class="nx-card<?php echo $wide ? ' wide' : ''; ?>" style="max-width:none">
<?php
}

function nx_auth_end()
{
    ?>
      </div>
      <div class="nx-foot">&copy; <?php echo date('Y'); ?> Nexora University &middot; Administration</div>
    </div>
  </main>
</div>

<script>
document.querySelectorAll('[data-eye]').forEach(function (b) {
  b.addEventListener('click', function () {
    var i = document.getElementById(b.getAttribute('data-eye'));
    if (!i) return;
    i.type = i.type === 'password' ? 'text' : 'password';
    b.setAttribute('aria-label', i.type === 'password' ? 'Show password' : 'Hide password');
  });
});

var c = document.querySelector('[data-autofocus]');
if (c) c.focus();
</script>
</body>
</html>
<?php
}

function nx_eye_button($id)
{
    return '<button type="button" class="eye" data-eye="' . h($id) . '" aria-label="Show password"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.600-7 10-7 10 7 10 7-3.600 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button>';
}