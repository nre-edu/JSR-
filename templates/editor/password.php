<?php /** @var ?array $row @var array $errors */ ?>
<section class="band"><div class="wrap narrow">
 <h1><?= e(t('ed.pw_title')) ?></h1>
 <?php if ($errors): ?><div class="notice alert block" role="alert"><?php foreach ($errors as $m): ?><p><?= e($m) ?></p><?php endforeach; ?></div><?php endif; ?>
 <?php if ($row): ?>
 <p><?= e(t('ed.pw_for', ['name' => $row['name']])) ?> <span dir="ltr"><?= e($row['email']) ?></span></p>
 <form class="form" method="post" action="">
  <?= csrf_field() ?>
  <input type="email" name="username" value="<?= e($row['email']) ?>" autocomplete="username" hidden>
  <label><?= e(t('ed.pw_new')) ?><input type="password" name="password" dir="ltr" required minlength="12" maxlength="200" autocomplete="new-password"><span class="h"><?= e(t('ed.pw_rule')) ?></span></label>
  <label><?= e(t('ed.pw_confirm')) ?><input type="password" name="confirm" dir="ltr" required minlength="12" maxlength="200" autocomplete="new-password"></label>
  <p><button class="btn p" type="submit"><?= e(t('ed.pw_save')) ?></button></p>
 </form>
 <?php else: ?>
 <p><a class="btn" href="<?= e(lurl('/editor/login')) ?>"><?= e(t('ed.login_btn')) ?></a></p>
 <?php endif; ?>
</div></section>
