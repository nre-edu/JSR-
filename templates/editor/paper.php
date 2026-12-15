<?php
/** @var array $p @var array $authors @var array $reasons @var array $decls @var array $log @var array $reports @var array $actions @var array $errors @var ?string $flash @var array $old */
use Jsr\Editorial;

$isIdea = $p['track'] === 'idea';
$o = static fn (string $k, string $d = ''): string => is_string($old[$k] ?? null) ? $old[$k] : $d;
$oldChecks = Jsr\Submission::strings($old['checklist'] ?? null);
$row = static function (string $label, ?string $value, bool $ltr = false): string {
    if ($value === null || $value === '') {
        return '';
    }
    return '<dt>' . e(rtrim($label, ' *')) . '</dt><dd' . ($ltr ? ' dir="ltr"' : ' dir="auto"') . '>' . nl2br(e($value)) . '</dd>';
};
?>
<section class="band"><div class="wrap">
 <p class="meta"><a href="<?= e(lurl('/editor') . '?status=' . $p['status']) ?>"><?= e(t('ed.back')) ?></a></p>
 <h1 dir="auto"><?= e(loc($p, 'title')) ?></h1>
 <p class="meta">
  <span dir="ltr"><?= e($p['ref_code']) ?></span>
  <span class="badge<?= $isIdea ? ' idea' : '' ?>"><?= e(t('track.' . $p['track'])) ?></span>
  <span><?= e(t('ed.status')) ?>: <b><?= e(t('ed.st_' . $p['status'])) ?></b></span>
  <span><?= e(loc(['name_ar' => $p['cat_ar'], 'name_en' => $p['cat_en']], 'name')) ?><?= (int) $p['needs_chief_approval'] ? ' · ' . e(t('ed.chief_needed')) : '' ?></span>
  <span><?= e(t('ed.submitted')) ?> <span dir="ltr"><?= e((string) $p['submitted_at']) ?></span></span>
  <?php if ($p['status'] === 'approved'): ?><a href="<?= e(lurl('/paper/' . $p['ref_code'])) ?>"><?= e(t('ed.view_public')) ?></a><?php endif; ?>
 </p>
 <?php if ($flash): ?><p class="notice ok block" role="status"><?= e($flash) ?></p><?php endif; ?>

 <div class="ed-grid">
 <div>
  <div class="box"><h2><?= e(rtrim(t('sub.why'), ' *')) ?></h2><p dir="auto"><?= nl2br(e($p['why_publish'])) ?></p></div>

  <h2><?= e(t('ed.files')) ?></h2>
  <p class="actions">
   <?php if ($p['file_path']): ?><a class="btn" href="<?= e(lurl('/editor/paper/' . $p['id'] . '/file/file')) ?>"><?= e(t('ed.file_paper')) ?></a><?php endif; ?>
   <?php if ($p['proof_path']): ?><a class="btn" href="<?= e(lurl('/editor/paper/' . $p['id'] . '/file/proof')) ?>"><?= e(t('ed.file_proof')) ?></a><?php endif; ?>
   <?php if ($p['reviews_path']): ?><a class="btn" href="<?= e(lurl('/editor/paper/' . $p['id'] . '/file/reviews')) ?>"><?= e(t('ed.file_reviews')) ?></a><?php endif; ?>
   <?php if (!$p['file_path'] && !$p['proof_path'] && !$p['reviews_path']): ?><span class="meta"><?= e(t('ed.no_files')) ?></span><?php endif; ?>
  </p>
  <p class="meta"><?= e(t('ed.files_h')) ?></p>

  <h2><?= e(t('sub.paper')) ?></h2>
  <dl class="dl">
   <?= $row(t('sub.title_ar'), $p['title_ar']) ?>
   <?= $row(t('sub.title_en'), $p['title_en'], true) ?>
   <?= $row(t('sub.language'), t('langname.' . $p['language'])) ?>
   <?= $row(t('sub.rtype'), t('rtype.' . $p['research_type'])) ?>
   <?= $row(t('sub.keywords'), $p['keywords']) ?>
   <?= $row(t('sub.abstract_ar'), $p['abstract_ar']) ?>
   <?= $row(t('sub.abstract_en'), $p['abstract_en'], true) ?>
  </dl>

  <h2><?= e(t($isIdea ? 'sub.idea' : 'sub.rejection')) ?></h2>
  <dl class="dl">
  <?php if ($isIdea): ?>
   <?= $row(t('sub.idea_sentence'), $p['idea_sentence']) ?>
   <?= $row(t('sub.core_idea'), $p['core_idea']) ?>
   <?= $row(t('sub.expected'), $p['expected_rejection']) ?>
   <?= $row(t('sub.limits'), $p['limitations']) ?>
   <?= $row(t('sub.test_plan'), $p['test_plan']) ?>
  <?php else: ?>
   <?= $row(t('sub.venue_type'), $p['venue_type'] ? t('venue.' . $p['venue_type']) : null) ?>
   <?= $row(t('sub.venue_name'), $p['venue_name'] . ((int) $p['hide_venue'] ? ' (' . t('ed.hidden_public') . ')' : '')) ?>
   <?= $row(t('sub.rejected_on'), $p['rejected_on'], true) ?>
   <?= $row(t('sub.stage'), $p['rejection_stage'] ? t('stage.' . $p['rejection_stage']) : null) ?>
   <?= $row(t('ed.reasons'), implode(t('list.sep'), array_map(static fn ($r) => loc($r, 'label'), $reasons))) ?>
   <?= $row(t('sub.summary'), $p['rejection_summary']) ?>
  <?php endif; ?>
   <?= $row(t('sub.lessons'), $p['lessons']) ?>
  </dl>

  <h2><?= e(t('sub.ai')) ?></h2>
  <dl class="dl">
   <?= $row(t('sub.ai_level'), t('ai.' . $p['ai_level'])) ?>
   <?= $row(t('sub.ai_tools'), $p['ai_tools']) ?>
   <?= $row(t('ed.ai_logs'), t((int) $p['ai_logs_kept'] ? 'ed.yes' : 'ed.no')) ?>
  </dl>

  <h2><?= e(t('ed.authors')) ?></h2>
  <ul class="plain">
  <?php foreach ($authors as $a): ?>
   <li dir="auto"><b><?= e($a['name']) ?></b><?= $a['affiliation'] ? ' · ' . e($a['affiliation']) : '' ?> · <span dir="ltr"><?= e($a['email']) ?></span><?= $a['orcid'] ? ' · <span dir="ltr">ORCID ' . e($a['orcid']) . '</span>' : '' ?>
    · <?= e((int) $a['is_corresponding'] ? t('ed.corresponding') : ($a['consented_at'] ? t('ed.consented') : t('ed.not_consented'))) ?></li>
  <?php endforeach; ?>
  </ul>
  <p class="meta"><?= e((int) $p['show_author'] ? t('ed.show_author') : t('ed.hide_author')) ?> · <?= e(rtrim(t('sub.signature'), ' *')) ?>: <span dir="auto"><?= e($p['signature']) ?></span></p>

  <h2><?= e(t('sub.ethics')) ?></h2>
  <dl class="dl">
   <?= $row(t('sub.human'), t((int) $p['human_subjects'] ? 'ed.yes' : 'ed.no')) ?>
   <?= $row(t('sub.ethics_ref'), $p['ethics_ref']) ?>
   <?= $row(t('sub.coi'), $p['coi']) ?>
   <?= $row(t('sub.data_url'), $p['data_url'], true) ?>
   <?= $row(t('sub.license'), $p['license'], true) ?>
  </dl>

  <details><summary><?= e(t('ed.decls', ['n' => count($decls)])) ?></summary>
   <ol><?php foreach ($decls as $d): ?><li><?= e(loc($d, 'text')) ?> <span class="meta" dir="ltr">(<?= e($d['code']) ?> v<?= (int) $d['version'] ?>, <?= e($d['accepted_at']) ?>)</span></li><?php endforeach; ?></ol>
  </details>

  <?php if ($reports): ?>
  <h2><?= e(t('ed.paper_reports')) ?></h2>
  <ul class="plain"><?php foreach ($reports as $r): ?><li><b><?= e(t('rep.r_' . $r['reason'])) ?></b> · <?= e(t('ed.rs_' . $r['status'])) ?> · <span dir="ltr"><?= e($r['created_at']) ?></span><br><span dir="auto"><?= nl2br(e((string) $r['details'])) ?></span></li><?php endforeach; ?></ul>
  <?php endif; ?>

  <?php if ($log): ?>
  <h2><?= e(t('ed.log')) ?></h2>
  <ul class="plain"><?php foreach ($log as $l): ?><li><span dir="ltr"><?= e($l['created_at']) ?></span> · <?= e($l['name']) ?> · <b><?= e(t('ed.act_' . $l['action'])) ?></b><?= $l['note'] ? '<br><span dir="auto">' . nl2br(e($l['note'])) . '</span>' : '' ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
 </div>

 <aside>
  <form class="form box sticky" method="post" action="<?= e(lurl('/editor/paper/' . $p['id'])) ?>">
   <?= csrf_field() ?>
   <h2><?= e(t('ed.decision')) ?></h2>
   <?php if ($errors): ?><div class="notice alert" role="alert"><?php foreach ($errors as $m): ?><p><?= e($m) ?></p><?php endforeach; ?></div><?php endif; ?>
   <?php if (!$actions): ?>
    <p class="meta"><?= e(t('ed.no_actions')) ?></p>
   <?php else: ?>
   <?php if (in_array('approved', $actions, true) || in_array($p['status'], ['pending', 'escalated', 'revision'], true)): ?>
   <fieldset class="checks">
    <legend><?= e(t('ed.checklist')) ?></legend>
    <p class="meta"><?= e(t('ed.checklist_h')) ?></p>
    <?php foreach (Editorial::CHECKLIST as $i => $c): ?>
     <label class="ck"><input type="checkbox" name="checklist[]" value="<?= e($c['key']) ?>"<?= in_array($c['key'], $oldChecks, true) ? ' checked' : '' ?>> <span><?= $i + 1 ?>. <?= e(Editorial::checklistLabel($c['key'], $p['track'])) ?><?= $c['required'] ? ' *' : '' ?></span></label>
    <?php endforeach; ?>
   </fieldset>
   <?php endif; ?>
   <label><?= e(t('ed.extra_notice')) ?>
    <select name="extra_notice"><?php foreach (Editorial::NOTICES as $n): ?><option value="<?= e($n) ?>"<?= $o('extra_notice', $p['extra_notice']) === $n ? ' selected' : '' ?>><?= e(t('ed.notice_' . $n)) ?></option><?php endforeach; ?></select>
   </label>
   <label><?= e(t('ed.public_note')) ?><textarea name="editor_note" maxlength="3000" dir="auto"><?= e($o('editor_note', (string) $p['editor_note'])) ?></textarea><span class="h"><?= e(t('ed.public_note_h')) ?></span></label>
   <label><?= e(t('ed.internal_note')) ?><textarea name="internal_note" maxlength="5000" dir="auto"><?= e($o('internal_note', (string) $p['editor_internal_note'])) ?></textarea><span class="h"><?= e(t('ed.internal_note_h')) ?></span></label>
   <fieldset>
    <legend><?= e(t('ed.action')) ?></legend>
    <?php foreach ($actions as $a): ?>
     <label class="ck"><input type="radio" name="action" value="<?= e($a) ?>" required<?= $o('action') === $a ? ' checked' : '' ?>> <span><b><?= e(t('ed.act_' . $a)) ?></b>: <?= e(t('ed.act_' . $a . '_h')) ?></span></label>
    <?php endforeach; ?>
   </fieldset>
   <p><button class="btn p" type="submit"><?= e(t('ed.save_decision')) ?></button></p>
   <?php endif; ?>
  </form>
 </aside>
 </div>
</div></section>
