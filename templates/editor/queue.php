<?php /** @var array $papers @var array $counts @var string $status @var int $openReports */ ?>
<section class="band"><div class="wrap">
 <h1><?= e(t('ed.queue_title')) ?></h1>
 <p class="meta"><?= e(t('ed.hello', ['name' => $editor['name']])) ?> · <?= e(t('ed.role_' . $editor['role'])) ?></p>
 <?php if ($openReports): ?><p class="notice block"><a href="<?= e(lurl('/editor/reports')) ?>"><?= e(t('ed.open_reports', ['n' => $openReports])) ?></a></p><?php endif; ?>
 <nav class="chips" aria-label="<?= e(t('ed.by_status')) ?>">
  <?php foreach ($counts as $st => $n): ?>
   <a class="chip<?= $st === $status ? ' on' : '' ?>" href="<?= e(lurl('/editor') . '?status=' . $st) ?>"<?= $st === $status ? ' aria-current="page"' : '' ?>><?= e(t('ed.st_' . $st)) ?> <b><?= (int) $n ?></b></a>
  <?php endforeach; ?>
 </nav>
 <?php if (!$papers): ?>
  <p class="empty"><?= e(t('ed.queue_empty')) ?></p>
 <?php else: ?>
 <div class="tbl-wrap"><table class="tbl">
  <thead><tr><th><?= e(t('ed.col_ref')) ?></th><th><?= e(t('ed.col_title')) ?></th><th><?= e(t('ed.col_track')) ?></th><th><?= e(t('ed.col_field')) ?></th><th><?= e(t('ed.col_date')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($papers as $p): ?>
   <tr>
    <td dir="ltr"><a href="<?= e(lurl('/editor/paper/' . $p['id'])) ?>"><?= e($p['ref_code']) ?></a></td>
    <td dir="auto"><?= e(loc($p, 'title')) ?><?php if ((int) $p['open_reports']): ?> <span class="badge"><?= e(t('ed.reported')) ?></span><?php endif; ?></td>
    <td><?= e(t('track.' . $p['track'])) ?></td>
    <td><?= e(loc($p, 'name')) ?><?php if ((int) $p['needs_chief_approval']): ?> · <?= e(t('ed.chief_needed')) ?><?php endif; ?></td>
    <td dir="ltr"><?= e(substr((string) $p['submitted_at'], 0, 10)) ?></td>
   </tr>
  <?php endforeach; ?>
  </tbody>
 </table></div>
 <?php endif; ?>
</div></section>
