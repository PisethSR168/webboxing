<?php
declare(strict_types=1);

/* Shared modern shell (sidebar + topbar) for the manager and staff panels. */

function wbPanelEsc(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function wbPanelLogoUrl(array $hotel): string
{
    $i = (string)($hotel['image'] ?? '');
    if ($i === '') return '';
    return preg_match('~^https?://~i', $i) ? $i : '../uploads/hotels/' . rawurlencode(basename($i));
}

function wbPanelAvatarUrl(?string $avatar): string
{
    $a = trim((string)$avatar);
    if ($a === '') return '';
    if (preg_match('~^https?://~i', $a)) return $a;
    $file = dirname(__DIR__) . '/uploads/avatars/' . basename($a);
    if (!is_file($file)) return '';
    return '../uploads/avatars/' . rawurlencode(basename($a)) . '?v=' . filemtime($file);
}

function wbPanelAvatarHtml(?string $avatar, string $name, int $size = 36): string
{
    $url = wbPanelAvatarUrl($avatar);
    $px = (int)$size;
    if ($url !== '') {
        return '<img src="' . wbPanelEsc($url) . '" alt="" style="width:' . $px . 'px;height:' . $px . 'px;border-radius:50%;object-fit:cover;flex:none">';
    }
    $initial = mb_strtoupper(mb_substr(trim($name) ?: 'U', 0, 1));
    return '<span style="width:' . $px . 'px;height:' . $px . 'px;border-radius:50%;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;display:inline-grid;place-items:center;font-weight:800;font-size:' . (int)round($px * .42) . 'px;flex:none">' . wbPanelEsc($initial) . '</span>';
}

/**
 * $c = [title, subtitle, role_label, hotel(array), user(array), menu(array<section, array<file,[icon,label]>>), profile_url]
 */
function wbPanelStart(array $c): void
{
    $page = basename((string)($_SERVER['PHP_SELF'] ?? ''));
    $hotel = $c['hotel'] ?? [];
    $user = $c['user'] ?? [];
    $logo = wbPanelLogoUrl($hotel);
    $css = __DIR__ . '/../assets/css/panel-modern.css';
    $ver = is_file($css) ? (string)filemtime($css) : '1';
    $e = 'wbPanelEsc';
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($c['title'] ?? '') ?> · We Booking <?= $e($c['role_label'] ?? '') ?></title>
<script>try{var t=localStorage.getItem('wb-theme');if(t)document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="../assets/css/panel-modern.css?v=<?= $e($ver) ?>">
</head>
<body>
<div class="wb-shell" id="wbShell">
  <aside class="wb-side" id="wbSide">
    <a class="wb-brand" href="dashboard.php"><img src="../assets/images/Logo-app.png" alt="" onerror="this.style.display='none'"><span>We Booking</span></a>
    <div class="wb-hotel">
      <?php if ($logo !== ''): ?><img src="<?= $e($logo) ?>" alt="Hotel logo"><?php else: ?><span class="ph"><i class="fa-solid fa-hotel"></i></span><?php endif; ?>
      <div style="min-width:0"><small><?= $e($c['role_label'] ?? '') ?> · Hotel</small><strong><?= $e($hotel['name'] ?? 'No hotel assigned') ?></strong></div>
    </div>
    <nav class="wb-nav">
      <?php foreach (($c['menu'] ?? []) as $section => $items): ?>
        <h6><?= $e($section) ?></h6>
        <?php foreach ($items as $url => [$icon, $label]): ?>
          <a class="<?= $page === $url ? 'active' : '' ?>" href="<?= $e($url) ?>"><i class="fa-solid <?= $e($icon) ?>"></i><?= $e($label) ?></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <h6>Session</h6>
      <a class="logout" href="../auth/logout.php"><i class="fa-solid fa-arrow-right-from-bracket"></i>Logout</a>
    </nav>
  </aside>
  <div class="wb-scrim" onclick="document.getElementById('wbShell').classList.remove('open')"></div>
  <main class="wb-main">
    <header class="wb-top">
      <div class="left">
        <button class="wb-burger" type="button" aria-label="Menu" onclick="document.getElementById('wbShell').classList.toggle('open')"><i class="fa-solid fa-bars"></i></button>
        <div><h1><?= $e($c['title'] ?? '') ?></h1><?php if (!empty($c['subtitle'])): ?><p><?= $e($c['subtitle']) ?></p><?php endif; ?></div>
      </div>
      <div class="wb-actions">
        <button class="wb-icon-btn" type="button" id="wbTheme" aria-label="Toggle dark mode" title="Light / dark"><i class="fa-solid fa-circle-half-stroke"></i></button>
        <a class="wb-user" href="<?= $e($c['profile_url'] ?? 'profile.php') ?>">
          <?= wbPanelAvatarHtml($user['avatar_url'] ?? '', (string)($user['name'] ?? 'U'), 34) ?>
          <span class="t"><?= $e($user['name'] ?? $user['email'] ?? 'User') ?><small><?= $e($c['role_label'] ?? '') ?></small></span>
        </a>
      </div>
    </header>
    <div class="wb-content">
<?php
}

function wbPanelEnd(): void
{
    ?>
    </div>
  </main>
</div>
<script>
document.getElementById('wbTheme').addEventListener('click',function(){
  var r=document.documentElement,n=r.getAttribute('data-theme')==='dark'?'light':'dark';
  r.setAttribute('data-theme',n);try{localStorage.setItem('wb-theme',n)}catch(e){}
});
</script>
</body>
</html>
<?php
}
