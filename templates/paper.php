<?php
/** @var array $p one public paper from Catalog::paper() */
use Jsr\Lang;

$isIdea = $p['track'] === 'idea';
$lang = Lang::current();
$otherTitle = $lang === 'ar' ? $p['title_en'] : $p['title_ar'];
$venue = ($p['hide_venue'] || !$p['venue_name'])
    ? ($p['venue_type'] ? t('venue.' . $p['venue_type']) : t('paper.venue_hidden'))
    : $p['venue_name'];
$authors = array_column($p['author_names'], 'name');
$catName = loc(['name_ar' => $p['cat_ar'], 'name_en' => $p['cat_en']], 'name');
$mismatch = $p['language'] !== $lang;
$published = substr((string) $p['published_at'], 0, 10);
?>
<article class="band"><div class="wrap grid paper">
 <div>
  <p class="meta"><a href="<?= e(lurl('/')) ?>#papers"><?= $lang === 'ar' ? '→' : '←' ?> <?= e(t('paper.back')) ?></a></p>
  <div class="row">
   <span class="badge big<?= $isIdea ? ' idea' : '' ?>"><?= e(t('track.' . $p['track'])) ?></span>
   <a class="tag" href="<?= e(lurl('/') . '?cat=' . rawurlencode($p['cat_slug'])) ?>#papers"><?= e($catName) ?></a>
   <span class="tag"><?= e(t('langname.' . $p['language'])) ?></span>
  </div>
  <?php if (!empty($p['is_demo'])): ?><p class="demo-stamp big"><?= e(t('demo.stamp')) ?></p><?php endif; ?>
  <h1 dir="auto"><?= e(loc($p, 'title')) ?></h1>
  <?php if (!empty($p['is_demo'])): ?><p class="demo-note" role="note"><?= e(t('demo.note')) ?></p><?php endif; ?>
  <?php if ($otherTitle): ?><p class="sec" lang="<?= $lang === 'ar' ? 'en' : 'ar' ?>" dir="auto"><?= e($otherTitle) ?></p><?php endif; ?>
  <?php if ($isIdea && $p['idea_sentence']): ?><p class="idea-line" dir="auto"><?= e($p['idea_sentence']) ?></p><?php endif; ?>
  <p class="meta">
   <span class="ref" dir="ltr"><?= e($p['ref_code']) ?></span>
   <span dir="auto"><?= e($authors ? implode(t('list.sep'), $authors) : t('paper.author_hidden')) ?></span>
   <time datetime="<?= e($published) ?>"><?= e(t('paper.published', ['date' => fmt_date($p['published_at'])])) ?></time>
   <span><?= e(t('paper.views', ['n' => (int) $p['views']])) ?></span>
  </p>

  <div class="notice block" role="note">
   <b><?= e(t('paper.notice')) ?></b>
   <?= e($isIdea ? t('paper.notice_idea') : t('paper.notice_rejected', ['venue' => $venue, 'stage' => $p['rejection_stage'] ? t('stage.' . $p['rejection_stage']) : '—'])) ?>
   <a href="<?= e(lurl('/disclaimer')) ?>"><?= e(t('paper.full_disclaimer')) ?></a>
  </div>
  <?php if ($p['cat_health'] || $p['extra_notice'] === 'medical'): ?>
   <div class="notice block alert" role="note"><b><?= e(t('paper.health_notice')) ?></b> <?= e(t('paper.health_text')) ?></div>
  <?php endif; ?>
  <?php if (in_array($p['extra_notice'], ['financial', 'legal'], true)): ?>
   <div class="notice block alert" role="note"><b><?= e(t('paper.' . $p['extra_notice'] . '_notice')) ?></b> <?= e(t('paper.' . $p['extra_notice'] . '_text')) ?></div>
  <?php endif; ?>

  <h2><?= e(t('paper.abstract')) ?></h2>
  <p dir="auto" class="prose"><?= nl2br(e(loc($p, 'abstract'))) ?></p>

  <?php if ($mismatch): ?><p class="meta"><?= e(t('paper.orig_lang', ['lang' => t('langname.' . $p['language'])])) ?></p><?php endif; ?>

  <div class="box">
   <h3><?= e(t($isIdea ? 'paper.why_idea_track' : 'paper.why_rejected_track')) ?></h3>
   <p dir="auto"><?= nl2br(e($p['why_publish'])) ?></p>
  </div>

  <?php if ($isIdea): ?>
   <?php if ($p['core_idea']): ?><h2><?= e(t('paper.core_idea')) ?></h2><p dir="auto" class="prose"><?= nl2br(e($p['core_idea'])) ?></p><?php endif; ?>
   <?php if ($p['expected_rejection']): ?><h2><?= e(t('paper.why_not_submitted')) ?></h2><p dir="auto" class="prose"><?= nl2br(e($p['expected_rejection'])) ?></p><?php endif; ?>
   <?php if ($p['limitations']): ?><h2><?= e(t('paper.limitations')) ?></h2><ul class="reasons"><li dir="auto"><?= nl2br(e($p['limitations'])) ?></li></ul><?php endif; ?>
   <?php if ($p['test_plan']): ?><div class="box"><h3><?= e(t('paper.test_plan')) ?></h3><p dir="auto"><?= nl2br(e($p['test_plan'])) ?></p></div><?php endif; ?>
  <?php else: ?>
   <h2><?= e(t('paper.why_rejected')) ?></h2>
   <?php if ($p['reasons']): ?><ul class="reasons"><?php foreach ($p['reasons'] as $r): ?><li><?= e(loc($r, 'label')) ?></li><?php endforeach; ?></ul><?php endif; ?>
   <?php if ($p['rejection_summary']): ?><p dir="auto" class="prose"><?= nl2br(e($p['rejection_summary'])) ?></p><?php endif; ?>
   <?php if ($p['lessons']): ?><div class="box"><h3><?= e(t('paper.lessons')) ?></h3><p dir="auto"><?= nl2br(e($p['lessons'])) ?></p></div><?php endif; ?>
  <?php endif; ?>

  <?php if ($p['editor_note']): ?><div class="box"><h3><?= e(t('paper.editor_note')) ?></h3><p dir="auto"><?= nl2br(e($p['editor_note'])) ?></p></div><?php endif; ?>

  <?php if ($p['keywords']): ?><p class="meta"><b><?= e(t('paper.keywords')) ?>:</b> <span dir="auto"><?= e($p['keywords']) ?></span></p><?php endif; ?>

  <div class="row actions">
   <?php if (!empty($p['has_pdf'])): ?><a class="btn p" href="<?= e(lurl('/paper/' . $p['ref_code'] . '/pdf')) ?>" type="application/pdf"><?= e(t('paper.pdf')) ?></a><?php endif; ?>
   <a class="btn" href="<?= e(lurl('/paper/' . $p['ref_code'] . '/report')) ?>" rel="nofollow"><?= e(t('paper.report')) ?></a>
  </div>

  <div class="box cite">
   <h3><?= e(t('paper.cite')) ?></h3>
   <p dir="auto"><?= e($authors ? implode(t('list.sep'), $authors) : t('paper.author_hidden')) ?> (<?= e(substr($published, 0, 4)) ?>). <?= e(loc($p, 'title')) ?>. [<?= e(t($isIdea ? 'paper.cite_idea' : 'paper.cite_rejected')) ?>]. Journal of Synthetic Research, <span dir="ltr"><?= e($p['ref_code']) ?></span>.</p>
  </div>
 </div>

 <aside class="side">
  <div class="box">
   <h3><?= e(t('paper.ai')) ?></h3>
   <p><b><?= e(t('ai.' . $p['ai_level'])) ?></b>
   <?php if ($p['ai_tools']): ?><br><?= e(t('paper.ai_tools')) ?> <span dir="auto"><?= e($p['ai_tools']) ?></span><?php endif; ?>
   <?php if ($p['ai_logs_kept']): ?><br><span class="h"><?= e(t('paper.ai_logs')) ?></span><?php endif; ?></p>
  </div>
  <div class="box">
   <h3><?= e(t('paper.details')) ?></h3>
   <p><?= e(t('paper.type')) ?> <?= e(t('rtype.' . $p['research_type'])) ?><br>
   <?= e(t('paper.license')) ?> <span dir="ltr"><?= e($p['license']) ?></span><br>
   <?= e(t('paper.ethics')) ?> <span dir="auto"><?= e($p['ethics_ref'] ?: t('paper.not_applicable')) ?></span><br>
   <?= e(t('paper.coi')) ?> <span dir="auto"><?= e($p['coi']) ?></span>
   <?php if ($p['data_url'] && preg_match('#^https?://#i', $p['data_url'])): ?><br><?= e(t('paper.data')) ?> <a href="<?= e($p['data_url']) ?>" rel="nofollow noopener ugc" target="_blank" dir="ltr"><?= e(parse_url($p['data_url'], PHP_URL_HOST) ?: $p['data_url']) ?></a><?php endif; ?></p>
  </div>
 </aside>
</div></article>

<dialog id="ack" class="dlg" data-track="<?= e($p['track']) ?>" aria-labelledby="ackTitle" aria-describedby="ackText">
 <h2 id="ackTitle"><?= e(t('paper.ack_title')) ?></h2>
 <p id="ackText"><?= e(t($isIdea ? 'paper.ack_text_idea' : 'paper.ack_text_rejected')) ?></p>
 <label class="ck"><input type="checkbox" id="ackCheck"> <?= e(t('paper.ack_check')) ?></label>
 <div class="row">
  <button class="btn p" type="button" id="ackOk" disabled><?= e(t('paper.ack_continue')) ?></button>
  <a class="btn" href="<?= e(lurl('/')) ?>"><?= e(t('paper.ack_back')) ?></a>
 </div>
</dialog>
