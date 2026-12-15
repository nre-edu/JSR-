<?php
/** @var string $content @var string $title @var string $page @var ?array $editor @var ?string $edNav */
use Jsr\Http;
use Jsr\Lang;

$lang = Lang::current();
$other = Lang::other();
$path = Http::path();
$hasPrefix = (bool) preg_match('#^/(ar|en)(/.*)?$#', $path, $pm);
$rest = $hasPrefix ? ($pm[2] ?? '/') : '/';
$switchUrl = lurl($rest === '' ? '/' : $rest, $other);
$query = (string) ($_SERVER['QUERY_STRING'] ?? '');
if ($query !== '' && ($page ?? '') === 'home') {
    $switchUrl .= '?' . $query; // keep the filters when switching language
}
$base = rtrim((string) Jsr\App::config('base_url', ''), '/');
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e(Lang::dir()) ?>" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title ?? '') ?> · <?= e(t('site.name')) ?></title>
<meta name="description" content="<?= e($description ?? t('site.description')) ?>">
<?php if (!empty($noindex)): ?>
<meta name="robots" content="<?= ($page ?? '') === 'home' ? 'noindex,follow' : 'noindex,nofollow' ?>">
<?php elseif ($hasPrefix && $base !== ''): ?>
<link rel="canonical" href="<?= e($base . lurl($rest, $lang)) ?>">
<link rel="alternate" hreflang="ar" href="<?= e($base . lurl($rest, 'ar')) ?>">
<link rel="alternate" hreflang="en" href="<?= e($base . lurl($rest, 'en')) ?>">
<link rel="alternate" hreflang="x-default" href="<?= e($base . url('/')) ?>">
<?php endif; ?>
<script nonce="<?= e(nonce()) ?>">try{document.documentElement.dataset.theme=localStorage.getItem("jsr_theme")==="light"?"light":"dark"}catch(e){}</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@500;700&amp;family=IBM+Plex+Sans+Arabic:wght@400;600&amp;display=swap">
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
</head>
<body class="page-<?= e($page ?? 'page') ?>">
<a class="skip" href="#main"><?= e(t('a11y.skip')) ?></a>
<header>
 <div class="top">
  <a class="logo" href="<?= e(lurl('/')) ?>"><?= e(t('site.name')) ?> <small><span lang="en" dir="ltr"><?= e(t('site.full')) ?></span> · <?= e(t('site.tagline')) ?></small></a>
  <?php if (!empty($editor)): $on = static fn (string $k): string => ($edNav ?? '') === $k ? ' class="on" aria-current="page"' : ''; ?>
  <nav aria-label="<?= e(t('ed.nav')) ?>">
   <a href="<?= e(lurl('/editor')) ?>"<?= $on('queue') ?>><?= e(t('ed.nav_queue')) ?></a>
   <a href="<?= e(lurl('/editor/reports')) ?>"<?= $on('reports') ?>><?= e(t('ed.nav_reports')) ?></a>
   <a href="<?= e(lurl('/editor/outbox')) ?>"<?= $on('outbox') ?>><?= e(t('ed.nav_outbox')) ?></a>
   <?php if ($editor['role'] === 'admin'): ?><a href="<?= e(lurl('/editor/users')) ?>"<?= $on('users') ?>><?= e(t('ed.nav_users')) ?></a><?php endif; ?>
   <a href="<?= e(lurl('/')) ?>"><?= e(t('ed.nav_site')) ?></a>
  </nav>
  <form method="post" action="<?= e(lurl('/editor/logout')) ?>" class="inline"><?= csrf_field() ?><button class="btn" type="submit" title="<?= e($editor['email']) ?>"><?= e(t('ed.logout')) ?></button></form>
  <?php else: ?>
  <nav aria-label="<?= e(t('nav.main')) ?>">
   <a href="<?= e(lurl('/')) ?>"<?= ($page ?? '') === 'home' ? ' class="on" aria-current="page"' : '' ?>><?= e(t('nav.home')) ?></a>
   <a href="<?= e(lurl('/submit')) ?>"<?= ($page ?? '') === 'submit' ? ' class="on" aria-current="page"' : '' ?>><?= e(t('nav.submit')) ?></a>
   <a href="<?= e(lurl('/disclaimer')) ?>"<?= ($page ?? '') === 'disclaimer' ? ' class="on" aria-current="page"' : '' ?>><?= e(t('nav.disclaimer')) ?></a>
  </nav>
  <?php endif; ?>
  <button class="btn" id="themeBtn" type="button" data-light="<?= e(t('theme.to_light')) ?>" data-dark="<?= e(t('theme.to_dark')) ?>"><?= e(t('theme.to_light')) ?></button>
  <a class="btn" id="langBtn" href="<?= e($switchUrl) ?>" lang="<?= e($other) ?>" hreflang="<?= e($other) ?>" aria-label="<?= e(t('lang.switch_label')) ?>"><?= e(t('lang.switch')) ?></a>
 </div>
 <div class="strip"><?= e(t('strip.before')) ?> <b><?= e(t('strip.bold')) ?></b><?= e(t('strip.after')) ?></div>
</header>

<main id="main">
<?= $content ?>
</main>

<footer class="band"><div class="wrap">
 <span><?= e(t('footer.text')) ?></span>
</div></footer>
</body>
</html>
