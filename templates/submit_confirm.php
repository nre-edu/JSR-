<?php /** @var ?array $p @var bool $done */ ?>
<section class="band"><div class="wrap narrow">
 <h1><?= e(t('sub.confirm_title')) ?></h1>
 <?php if ($done): ?>
  <p class="notice ok block" role="status"><?= e(t('sub.confirm_done')) ?></p>
  <p><a class="btn" href="<?= e(lurl('/')) ?>"><?= e(t('error.back_home')) ?></a></p>
 <?php elseif ($p): ?>
  <p class="box" dir="auto"><b><?= e(loc($p, 'title')) ?></b> <span dir="ltr">(<?= e($p['ref_code']) ?>)</span></p>
  <p><?= e(t('sub.confirm_text')) ?></p>
  <form method="post" action=""><?= csrf_field() ?><button class="btn p" type="submit"><?= e(t('sub.confirm_btn')) ?></button></form>
 <?php else: ?>
  <p class="notice block" role="alert"><?= e(t('sub.confirm_invalid', ['days' => Jsr\Submission::CONFIRM_DAYS])) ?></p>
  <p><a class="btn" href="<?= e(lurl('/submit')) ?>"><?= e(t('nav.submit')) ?></a></p>
 <?php endif; ?>
</div></section>
