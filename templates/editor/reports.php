<?php /** @var array $reports @var string $show @var ?string $flash */ ?>
<section class="band"><div class="wrap">
 <h1><?= e(t('ed.reports_title')) ?></h1>
 <p class="meta"><?= e(t('ed.reports_h')) ?></p>
 <?php if ($flash): ?><p class="notice ok block" role="status"><?= e($flash) ?></p><?php endif; ?>
 <nav class="chips">
  <a class="chip<?= $show === 'open' ? ' on' : '' ?>" href="<?= e(lurl('/editor/reports')) ?>"><?= e(t('ed.rs_open')) ?></a>
  <a class="chip<?= $show === 'all' ? ' on' : '' ?>" href="<?= e(lurl('/editor/reports') . '?show=all') ?>"><?= e(t('ed.all')) ?></a>
 </nav>
 <?php if (!$reports): ?><p class="empty"><?= e(t('ed.reports_empty')) ?></p><?php endif; ?>
 <?php foreach ($reports as $r): ?>
  <article class="pc">
   <h3 dir="auto"><a href="<?= e(lurl('/editor/paper/' . $r['pid'])) ?>"><span dir="ltr"><?= e($r['ref_code']) ?></span> · <?= e(loc($r, 'title')) ?></a></h3>
   <p class="meta"><b><?= e(t('rep.r_' . $r['reason'])) ?></b> · <span dir="ltr"><?= e($r['created_at']) ?></span> · <?= e(t('ed.rs_' . $r['status'])) ?><?= $r['handler'] ? ' · ' . e($r['handler']) : '' ?> · <?= e(t('ed.status')) ?>: <?= e(t('ed.st_' . $r['paper_status'])) ?></p>
   <p dir="auto"><?= nl2br(e((string) $r['details'])) ?></p>
   <?php if ($r['reporter_email']): ?><p class="meta"><?= e(t('ed.reporter')) ?>: <span dir="ltr"><?= e($r['reporter_email']) ?></span></p><?php endif; ?>
   <?php if ($r['handling_note']): ?><p class="meta" dir="auto"><?= e(t('ed.handling_note')) ?>: <?= e($r['handling_note']) ?></p><?php endif; ?>
   <form class="form inline-form" method="post" action="<?= e(lurl('/editor/report/' . $r['id'])) ?>">
    <?= csrf_field() ?>
    <label><?= e(t('ed.handling_note')) ?><input name="note" maxlength="3000" dir="auto"></label>
    <select name="status" aria-label="<?= e(t('ed.status')) ?>">
     <?php foreach (['resolved', 'dismissed', 'open'] as $s): ?><option value="<?= $s ?>"<?= $s === $r['status'] ? ' selected' : '' ?>><?= e(t('ed.rs_' . $s)) ?></option><?php endforeach; ?>
    </select>
    <button class="btn" type="submit"><?= e(t('ed.save')) ?></button>
   </form>
   <p class="meta"><?= e(t('ed.report_remove_h')) ?></p>
  </article>
 <?php endforeach; ?>
</div></section>
