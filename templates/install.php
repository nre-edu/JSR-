<?php
/** @var bool $dbOk @var array $pending @var bool $adminExists */
$errors = $errors ?? [];
$old = $old ?? [];
?>
<section class="band"><div class="wrap narrow">
 <h1><?= e(t('install.title')) ?></h1>
 <p class="meta"><?= e(t('install.intro')) ?></p>

 <?php if (!empty($done)): ?>
  <div class="notice ok" role="status">
   <p><b><?= e(t('install.done')) ?></b>
   <?= e($applied ? t('install.applied', ['list' => implode(', ', $applied)]) : t('install.applied_none')) ?>
   <?php if (!empty($adminCreated)): ?> <?= e(t('install.admin_created')) ?><?php endif; ?></p>
   <p><b><?= e(t('install.remove_token')) ?></b></p>
  </div>
 <?php endif; ?>

 <?php foreach ($errors as $err): ?>
  <p class="err" role="alert"><?= e(t($err)) ?></p>
 <?php endforeach; ?>
 <?php if (!empty($detail)): ?><pre><?= e($detail) ?></pre><?php endif; ?>

 <?php if (!$dbOk): ?>
  <p class="notice" role="alert"><?= e(t('install.db_fail')) ?></p>
 <?php elseif (empty($done)): ?>
  <div class="box">
   <?php if ($pending): ?>
    <h3><?= e(t('install.pending')) ?></h3>
    <ul dir="ltr"><?php foreach ($pending as $m): ?><li><code><?= e($m) ?></code></li><?php endforeach; ?></ul>
   <?php else: ?>
    <p><?= e(t('install.none_pending')) ?></p>
   <?php endif; ?>
   <?php if ($adminExists): ?><p><?= e(t('install.admin_exists')) ?></p><?php endif; ?>
  </div>

  <?php if ($pending || !$adminExists): ?>
  <form method="post" action="<?= e(url('/install')) ?>" class="form" autocomplete="off">
   <?= csrf_field() ?>
   <label><?= e(t('install.token')) ?>
    <input type="password" name="token" required dir="ltr" autocomplete="off"></label>
   <?php if (!$adminExists): ?>
   <fieldset>
    <legend><?= e(t('install.admin_title')) ?></legend>
    <label><?= e(t('install.admin_name')) ?><input name="admin_name" required maxlength="120" value="<?= e($old['name'] ?? '') ?>"></label>
    <label><?= e(t('install.admin_email')) ?><input type="email" name="admin_email" required dir="ltr" maxlength="190" value="<?= e($old['email'] ?? '') ?>"></label>
    <label><?= e(t('install.admin_password')) ?><input type="password" name="admin_password" required minlength="12" dir="ltr" autocomplete="new-password">
     <span class="h"><?= e(t('install.admin_password_hint')) ?></span></label>
   </fieldset>
   <?php endif; ?>
   <div><button class="btn p" type="submit"><?= e(t($adminExists ? 'install.submit_migrate' : 'install.submit')) ?></button></div>
  </form>
  <?php endif; ?>
 <?php endif; ?>
</div></section>
