<?php
/** @var array $categories @var array $filters @var array $result @var array $counts @var bool $dbError @var bool $filtered */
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
  <h2 id="papers"><?= e(t('home.published')) ?></h2>
  <?php if ($dbError): ?>
   <p class="notice" role="alert"><?= e(t('home.db_error')) ?></p>
  <?php else: ?>
   <p class="meta"><?= e(t('home.count', $counts)) ?></p>
   <?php
   $f = $filters;
   // Build a filter URL that keeps the other filters and resets the page.
   $fu = static function (array $change) use ($f): string {
       $q = array_filter(array_merge(['track' => $f['track'], 'plang' => $f['plang'], 'cat' => $f['cat'], 'q' => $f['q']], $change), static fn ($v) => $v !== '' && $v !== null && $v !== 1);
       return lurl('/') . ($q ? '?' . http_build_query($q) : '') . '#papers';
   };
   $chip = static fn (string $href, string $label, bool $on): string =>
       '<a class="chip' . ($on ? ' on' : '') . '" href="' . e($href) . '"' . ($on ? ' aria-current="true"' : '') . '>' . $label . '</a>';
   ?>
   <form class="search" method="get" action="<?= e(lurl('/')) ?>#papers" role="search">
    <?php foreach (['track', 'plang', 'cat'] as $k): if ($f[$k] !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e($f[$k]) ?>"><?php endif; endforeach; ?>
    <label class="sr" for="q"><?= e(t('filter.search')) ?></label>
    <input id="q" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e(t('filter.search')) ?>" maxlength="100" dir="auto">
    <button class="btn" type="submit"><?= e(t('filter.search_btn')) ?></button>
   </form>
   <nav class="filters" aria-label="<?= e(t('filter.label')) ?>">
    <div class="cats">
     <?= $chip($fu(['track' => '']), e(t('filter.all_tracks')), $f['track'] === '') ?>
     <?= $chip($fu(['track' => 'rejected']), e(t('track.rejected')), $f['track'] === 'rejected') ?>
     <?= $chip($fu(['track' => 'idea']), e(t('track.idea')), $f['track'] === 'idea') ?>
    </div>
    <div class="cats">
     <?= $chip($fu(['plang' => '']), e(t('filter.all_langs')), $f['plang'] === '') ?>
     <?= $chip($fu(['plang' => 'ar']), e(t('filter.lang_ar')), $f['plang'] === 'ar') ?>
     <?= $chip($fu(['plang' => 'en']), e(t('filter.lang_en')), $f['plang'] === 'en') ?>
    </div>
    <div class="cats">
     <?= $chip($fu(['cat' => '']), e(t('filter.all_cats')), $f['cat'] === '') ?>
     <?php foreach ($categories as $c): ?>
      <?= $chip($fu(['cat' => $c['slug']]), e(loc($c, 'name')) . ' <b>' . (int) $c['papers'] . '</b>', $f['cat'] === $c['slug']) ?>
     <?php endforeach; ?>
    </div>
   </nav>
   <?php if ($filtered): ?>
    <p class="meta" role="status"><span><?= e(t('filter.results', ['n' => $result['total']])) ?></span> <a href="<?= e(lurl('/')) ?>#papers"><?= e(t('filter.clear')) ?></a></p>
   <?php endif; ?>

   <?php if (!$result['items']): ?>
    <p class="empty"><?= e(t($counts['total'] ? 'filter.none' : 'home.empty')) ?></p>
   <?php else: ?>
    <ul class="list">
    <?php foreach ($result['items'] as $p): ?>
     <li class="pc">
      <div class="pc-top">
       <span class="badge<?= $p['track'] === 'idea' ? ' idea' : '' ?>"><?= e(t('track.' . $p['track'])) ?></span>
       <?php if (!empty($p['is_demo'])): ?><span class="demo-stamp"><?= e(t('demo.stamp')) ?></span><?php endif; ?>
      </div>
      <h3 dir="auto"><a href="<?= e(lurl('/paper/' . $p['ref_code'])) ?>"><?= e(loc($p, 'title')) ?></a></h3>
      <?php if ($p['track'] === 'idea' && $p['idea_sentence']): ?><p class="lead" dir="auto"><?= e($p['idea_sentence']) ?></p><?php endif; ?>
      <p class="abs" dir="auto"><?= e(mb_strimwidth(loc($p, 'abstract'), 0, 260, '…')) ?></p>
      <p class="meta">
       <span><?= e(loc(['name_ar' => $p['cat_ar'], 'name_en' => $p['cat_en']], 'name')) ?></span>
       <span><?= e(t($langLabel[$p['language']] ?? 'paper.lang_other')) ?></span>
       <time datetime="<?= e(substr((string) $p['published_at'], 0, 10)) ?>"><?= e(fmt_date($p['published_at'])) ?></time>
       <span class="ref" dir="ltr"><?= e($p['ref_code']) ?></span>
       <?php if ($p['track'] === 'idea'): ?><span><?= e(t('card.never_submitted')) ?></span>
       <?php elseif ($p['reasons']): ?><span><?= e(t('card.rejected_for', ['list' => implode(t('list.sep'), array_map(static fn ($r) => loc($r, 'label'), $p['reasons']))])) ?></span><?php endif; ?>
      </p>
     </li>
    <?php endforeach; ?>
    </ul>
    <?php if ($result['pages'] > 1): ?>
     <nav class="pager" aria-label="<?= e(t('pager.label')) ?>">
      <?php if ($result['page'] > 1): ?><a class="btn" rel="prev" href="<?= e(str_replace('#papers', '', $fu([])) . (str_contains($fu([]), '?') ? '&' : '?') . 'page=' . ($result['page'] - 1)) ?>#papers"><?= e(t('pager.prev')) ?></a><?php endif; ?>
      <span><?= e(t('pager.page', ['n' => $result['page'], 'total' => $result['pages']])) ?></span>
      <?php if ($result['page'] < $result['pages']): ?><a class="btn" rel="next" href="<?= e(str_replace('#papers', '', $fu([])) . (str_contains($fu([]), '?') ? '&' : '?') . 'page=' . ($result['page'] + 1)) ?>#papers"><?= e(t('pager.next')) ?></a><?php endif; ?>
     </nav>
    <?php endif; ?>
   <?php endif; ?>
  <?php endif; ?>
 </div>
 <aside class="side">
  <div class="box">
   <h3><?= e(t('home.how_title')) ?></h3>
   <ol><li><?= e(t('home.how_1')) ?></li><li><?= e(t('home.how_2')) ?></li><li><?= e(t('home.how_3')) ?></li><li><?= e(t('home.how_4')) ?></li></ol>
  </div>
 </aside>
</div></section>
