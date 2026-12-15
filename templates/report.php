<?php /** @var array $p @var array $errors @var array $old @var bool $sent @var array $reasons */ ?>
<section class="band"><div class="wrap narrow">
 <h1><?= e(t('rep.title')) ?></h1>
 <p class="meta"><?= e(t('rep.paper')) ?> <a href="<?= e(lurl('/paper/' . $p['ref_code'])) ?>" dir="auto"><?= e(loc($p, 'title')) ?></a> <span class="ref" dir="ltr"><?= e($p['ref_code']) ?></span></p>
 <?php if ($sent): ?>
  <p class="notice ok block" role="status"><?= e(t('rep.thanks')) ?></p>
 <?php else: ?>
  <p><?= e(t('rep.intro')) ?></p>
  <?php if ($errors): ?>
   <div class="notice alert block" role="alert"><b><?= e(t('sub.errors')) ?></b><ul><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <form class="form" method="post" action="<?= e(lurl('/paper/' . $p['ref_code'] . '/report')) ?>">
   <?= csrf_field() ?>
   <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
   <fieldset>
    <legend><?= e(t('rep.reason')) ?></legend>
    <?php foreach ($reasons as $r): ?>
     <label class="ck"><input type="radio" name="reason" value="<?= e($r) ?>" required<?= ($old['reason'] ?? '') === $r ? ' checked' : '' ?>> <?= e(t('rep.r_' . $r)) ?></label>
    <?php endforeach; ?>
   </fieldset>
   <label><?= e(t('rep.details')) ?><textarea name="details" required maxlength="5000" dir="auto"><?= e($old['details'] ?? '') ?></textarea><span class="h"><?= e(t('rep.details_h')) ?></span></label>
   <label><?= e(t('rep.email')) ?><input type="email" name="email" maxlength="190" dir="ltr" autocomplete="email" value="<?= e($old['email'] ?? '') ?>"><span class="h"><?= e(t('rep.email_h')) ?></span></label>
   <div><button class="btn p" type="submit"><?= e(t('rep.send')) ?></button></div>
  </form>
 <?php endif; ?>
</div></section>
