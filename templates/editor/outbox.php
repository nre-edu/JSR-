<?php /** @var array $mails @var bool $enabled @var ?string $flash */ ?>
<section class="band"><div class="wrap narrow">
 <h1><?= e(t('ed.outbox_title')) ?></h1>
 <p class="meta"><?= e(t($enabled ? 'ed.outbox_on' : 'ed.outbox_off')) ?></p>
 <?php if (!$mails): ?><p class="empty"><?= e(t('ed.outbox_empty')) ?></p><?php endif; ?>
 <?php foreach ($mails as $m): ?>
  <article class="pc">
   <p class="meta"><span dir="ltr"><?= e($m['created_at']) ?></span><?= $m['ref_code'] ? ' · <span dir="ltr">' . e($m['ref_code']) . '</span>' : '' ?> · <?= e(t('ed.ms_' . $m['status'])) ?></p>
   <p><b><?= e(t('ed.mail_to')) ?></b> <span dir="ltr"><?= e($m['to_email']) ?></span></p>
   <p><b><?= e(t('ed.mail_subject')) ?></b> <span dir="auto"><?= e($m['subject']) ?></span></p>
   <details><summary><?= e(t('ed.mail_body')) ?></summary><pre class="mail" dir="auto"><?= e($m['body']) ?></pre></details>
   <form method="post" action="<?= e(lurl('/editor/outbox/' . $m['id'])) ?>"><?= csrf_field() ?><button class="btn" type="submit"><?= e(t('ed.mail_done')) ?></button></form>
  </article>
 <?php endforeach; ?>
</div></section>
