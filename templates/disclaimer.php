<section class="band"><div class="wrap narrow prose-page">
 <h1><?= e(t('disc.title')) ?></h1>
 <p class="meta"><?= e(t('disc.draft')) ?></p>
 <?php foreach (['nature', 'idea', 'editor', 'resp', 'reliance', 'liability', 'ads', 'report', 'law'] as $k): ?>
  <h2 id="<?= e($k) ?>"><?= e(t('disc.' . $k . '_h')) ?></h2>
  <p><?= e(t('disc.' . $k)) ?></p>
 <?php endforeach; ?>
</div></section>
