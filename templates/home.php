<?php
/** @var array $categories @var array $papers @var array $counts @var bool $dbError */
$langLabel = ['ar' => 'paper.lang_ar', 'en' => 'paper.lang_en', 'other' => 'paper.lang_other'];
?>
<section class="band"><div class="wrap hero">
 <div>
  <h1><?= e(t('home.hero_title')) ?></h1>
  <p><?= e(t('home.hero_text')) ?></p>
 </div>
 <div class="ms" aria-hidden="true">
  <svg viewBox="0 0 400 340">
   <g class="sheet">
    <rect x="70" y="30" width="260" height="300" rx="6" class="f-card" transform="rotate(4 200 180)"/>
    <rect x="60" y="20" width="260" height="300" rx="6" class="f-bg s-line" stroke-width="2"/>
    <rect x="88" y="52" width="150" height="12" rx="3" class="f-ink" opacity=".85"/>
    <rect x="88" y="74" width="100" height="8" rx="3" class="f-mute" opacity=".5"/>
    <g class="f-mute" opacity=".28"><rect x="88" y="104" width="204" height="7" rx="3"/><rect x="88" y="120" width="190" height="7" rx="3"/><rect x="88" y="136" width="204" height="7" rx="3"/><rect x="88" y="152" width="160" height="7" rx="3"/><rect x="88" y="240" width="204" height="7" rx="3"/><rect x="88" y="256" width="180" height="7" rx="3"/><rect x="88" y="272" width="196" height="7" rx="3"/></g>
    <polyline points="96,210 130,196 160,204 196,178 230,186 262,160 288,168" class="s-teal" stroke-width="3" fill="none"/>
    <g transform="rotate(-12 210 170)"><g class="stamp">
     <rect x="110" y="128" width="200" height="84" rx="10" fill="none" class="s-red" stroke-width="6"/>
     <rect x="120" y="138" width="180" height="64" rx="6" fill="none" class="s-red" stroke-width="2"/>
     <text x="210" y="178" text-anchor="middle" class="stamp-word f-red"><?= e(t('home.stamp_word')) ?></text>
     <text x="210" y="196" text-anchor="middle" lang="en" class="stamp-sub f-red" textLength="172" lengthAdjust="spacingAndGlyphs"><?= e(t('home.stamp_sub')) ?></text>
    </g></g>
   </g>
  </svg>
 </div>
</div></section>

<section class="band tight"><div class="wrap">
 <h2><?= e(t('home.tracks_title')) ?></h2>
 <div class="tracks">
  <div class="box"><span class="badge"><?= e(t('track.rejected')) ?></span><p><?= e(t('track.rejected_desc')) ?></p></div>
  <div class="box"><span class="badge idea"><?= e(t('track.idea')) ?></span><p><?= e(t('track.idea_desc')) ?></p></div>
 </div>
</div></section>

<section class="band tight"><div class="wrap grid">
 <div>
  <h2><?= e(t('home.published')) ?></h2>
  <?php if ($dbError): ?>
   <p class="notice" role="alert"><?= e(t('home.db_error')) ?></p>
  <?php else: ?>
   <p class="meta"><?= e(t('home.count', $counts)) ?></p>
   <?php if (!$papers): ?>
    <p class="empty"><?= e(t('home.empty')) ?></p>
   <?php else: ?>
    <ul class="list">
    <?php foreach ($papers as $p): ?>
     <li class="pc">
      <span class="badge<?= $p['track'] === 'idea' ? ' idea' : '' ?>"><?= e(t('track.' . $p['track'])) ?></span>
      <h3><?= e(loc($p, 'title')) ?></h3>
      <?php if ($p['track'] === 'idea' && $p['idea_sentence']): ?><p class="lead" dir="auto"><?= e($p['idea_sentence']) ?></p><?php endif; ?>
      <p class="meta">
       <span><?= e(loc(['name_ar' => $p['cat_ar'], 'name_en' => $p['cat_en']], 'name')) ?></span>
       <span><?= e(t($langLabel[$p['language']] ?? 'paper.lang_other')) ?></span>
       <time datetime="<?= e(substr((string) $p['published_at'], 0, 10)) ?>"><?= e(fmt_date($p['published_at'])) ?></time>
       <span class="ref" dir="ltr"><?= e($p['ref_code']) ?></span>
      </p>
     </li>
    <?php endforeach; ?>
    </ul>
   <?php endif; ?>
  <?php endif; ?>
 </div>
 <aside class="side">
  <div class="box">
   <h3><?= e(t('home.categories')) ?></h3>
   <ul class="cats">
   <?php foreach ($categories as $c): ?>
    <li><span class="chip"><?= e(loc($c, 'name')) ?> <b><?= (int) $c['papers'] ?></b></span></li>
   <?php endforeach; ?>
   </ul>
  </div>
  <div class="box">
   <h3><?= e(t('home.how_title')) ?></h3>
   <ol><li><?= e(t('home.how_1')) ?></li><li><?= e(t('home.how_2')) ?></li><li><?= e(t('home.how_3')) ?></li><li><?= e(t('home.how_4')) ?></li></ol>
  </div>
 </aside>
</div></section>
