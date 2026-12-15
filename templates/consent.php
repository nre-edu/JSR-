<?php /** @var array $a @var bool $done */ ?>
<section class="band"><div class="wrap narrow">
 <h1><?= e(t('consent.title')) ?></h1>
 <p><?= e(t('consent.hello', ['name' => $a['name']])) ?></p>
 <p class="box" dir="auto"><b><?= e(loc($a, 'title')) ?></b> <span dir="ltr">(<?= e($a['ref_code']) ?>)</span></p>
 <?php if ($done): ?>
  <p class="notice ok" role="status"><?= e(t('consent.done')) ?></p>
 <?php else: ?>
  <p><?= e(t('consent.text')) ?></p>
  <form method="post" action=""><?= csrf_field() ?><button class="btn p" type="submit"><?= e(t('consent.confirm')) ?></button></form>
  <p class="meta"><?= e(t('consent.not_me')) ?></p>
 <?php endif; ?>
</div></section>
