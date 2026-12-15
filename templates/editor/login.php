<?php /** @var array $errors @var string $email */ ?>
<section class="band"><div class="wrap narrow">
 <h1><?= e(t('ed.login_title')) ?></h1>
 <p class="meta"><?= e(t('ed.login_intro')) ?></p>
 <?php if ($errors): ?><div class="notice alert block" role="alert"><?php foreach ($errors as $m): ?><p><?= e($m) ?></p><?php endforeach; ?></div><?php endif; ?>
 <form class="form" method="post" action="<?= e(lurl('/editor/login')) ?>">
  <?= csrf_field() ?>
  <label><?= e(t('ed.email')) ?><input type="email" name="email" dir="ltr" required autocomplete="username" maxlength="190" value="<?= e($email) ?>"></label>
  <label><?= e(t('ed.password')) ?><input type="password" name="password" dir="ltr" required autocomplete="current-password" maxlength="200"></label>
  <p><button class="btn p" type="submit"><?= e(t('ed.login_btn')) ?></button></p>
  <p class="meta"><?= e(t('ed.login_forgot')) ?></p>
 </form>
</div></section>
