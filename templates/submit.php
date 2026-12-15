<?php
/** @var array $categories @var array $reasons @var array $declarations @var array $errors @var array $errorFields @var array $old @var bool $dbError @var string $stamp */
use Jsr\Submission;

$v = static fn (string $k, string $default = ''): string => is_string($old[$k] ?? null) ? $old[$k] : $default;
$track = in_array($v('track'), ['rejected', 'idea'], true) ? $v('track') : 'rejected';
$bad = static fn (string $k): string => in_array($k, $errorFields, true) ? ' aria-invalid="true"' : '';
$checked = static fn (bool $on): string => $on ? ' checked' : '';
$sel = static fn (string $k, string $val): string => $v($k) === $val ? ' selected' : '';
$opts = static function (string $field, string $prefix) use ($sel): string {
    $h = '<option value="">' . e(t('sub.choose')) . '</option>';
    foreach (Submission::ENUMS[$field] as $o) {
        $h .= '<option value="' . e($o) . '"' . $sel($field, $o) . '>' . e(t($prefix . $o)) . '</option>';
    }
    return $h;
};
$oldReasons = Submission::strings($old['reasons'] ?? null);
$oldDecl = Submission::strings($old['decl'] ?? null);
?>
<section class="band"><div class="wrap narrow">
 <h1><?= e(t('sub.title')) ?></h1>
 <p class="meta"><?= e(t('sub.intro')) ?></p>

 <?php if ($errors): ?>
  <div class="notice alert block" role="alert" tabindex="-1" id="formErrors">
   <b><?= e(t('sub.errors')) ?></b>
   <ul><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
  </div>
 <?php endif; ?>

 <?php if ($dbError): ?>
  <p class="notice" role="alert"><?= e(t('home.db_error')) ?></p>
 <?php elseif (!$categories): ?>
  <p class="empty"><?= e(t('sub.closed')) ?></p>
 <?php else: ?>
 <form class="form" id="sf" method="post" action="<?= e(lurl('/submit')) ?>" enctype="multipart/form-data" data-track="<?= e($track) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="form_stamp" value="<?= e($stamp) ?>">
  <input type="hidden" name="MAX_FILE_SIZE" value="<?= Submission::PDF_MAX ?>">
  <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>

  <fieldset>
   <legend><?= e(t('sub.track')) ?></legend>
   <label class="ck"><input type="radio" name="track" value="rejected"<?= $checked($track === 'rejected') ?>> <span><b><?= e(t('track.rejected')) ?></b>: <?= e(t('sub.track_rejected')) ?></span></label>
   <label class="ck"><input type="radio" name="track" value="idea"<?= $checked($track === 'idea') ?>> <span><b><?= e(t('track.idea')) ?></b>: <?= e(t('sub.track_idea')) ?></span></label>
   <label><?= e(t('sub.why')) ?>
    <textarea name="why_publish" required maxlength="3000" dir="auto"<?= $bad('why_publish') ?>><?= e($v('why_publish')) ?></textarea>
    <span class="h" data-show="rejected"><?= e(t('sub.why_h_rejected')) ?></span>
    <span class="h" data-show="idea"><?= e(t('sub.why_h_idea')) ?></span>
   </label>
  </fieldset>

  <fieldset>
   <legend><?= e(t('sub.paper')) ?></legend>
   <label><?= e(t('sub.title_ar')) ?><input name="title_ar" dir="rtl" lang="ar" required maxlength="300" value="<?= e($v('title_ar')) ?>"<?= $bad('title_ar') ?>></label>
   <label><?= e(t('sub.title_en')) ?><input name="title_en" dir="ltr" lang="en" required maxlength="300" value="<?= e($v('title_en')) ?>"<?= $bad('title_en') ?>></label>
   <div class="two">
    <label><?= e(t('sub.category')) ?>
     <select name="category" required<?= $bad('category') ?>>
      <option value=""><?= e(t('sub.choose')) ?></option>
      <?php foreach ($categories as $c): ?><option value="<?= e($c['slug']) ?>"<?= $sel('category', $c['slug']) ?>><?= e(loc($c, 'name')) ?></option><?php endforeach; ?>
     </select></label>
    <label><?= e(t('sub.language')) ?>
     <select name="language" required<?= $bad('language') ?>>
      <?php foreach (Submission::ENUMS['language'] as $l): ?><option value="<?= $l ?>"<?= $sel('language', $l) ?>><?= e(t('langname.' . $l)) ?></option><?php endforeach; ?>
     </select></label>
   </div>
   <span class="h"><?= e(t('sub.both_langs')) ?></span>
   <label><?= e(t('sub.abstract_ar')) ?><textarea name="abstract_ar" dir="rtl" lang="ar" required data-words="150-300"<?= $bad('abstract_ar') ?>><?= e($v('abstract_ar')) ?></textarea><span class="h"><?= e(t('sub.words', ['min' => 150, 'max' => 300])) ?> <output class="wc"></output></span></label>
   <label><?= e(t('sub.abstract_en')) ?><textarea name="abstract_en" dir="ltr" lang="en" required data-words="150-300"<?= $bad('abstract_en') ?>><?= e($v('abstract_en')) ?></textarea><span class="h"><?= e(t('sub.words', ['min' => 150, 'max' => 300])) ?> <output class="wc"></output></span></label>
   <div class="two">
    <label><?= e(t('sub.keywords')) ?><input name="keywords" required maxlength="300" dir="auto" placeholder="<?= e(t('sub.keywords_h')) ?>" value="<?= e($v('keywords')) ?>"<?= $bad('keywords') ?>></label>
    <label><?= e(t('sub.rtype')) ?><select name="research_type" required<?= $bad('research_type') ?>><?= $opts('research_type', 'rtype.') ?></select></label>
   </div>
   <label><?= e(t('sub.file')) ?><input type="file" name="file" accept="application/pdf,.pdf" required<?= $bad('file') ?>><span class="h"><?= e(t('sub.file_h')) ?></span></label>
  </fieldset>

  <fieldset>
   <legend><?= e(t('sub.ai')) ?></legend>
   <label><?= e(t('sub.ai_level')) ?><select name="ai_level" required<?= $bad('ai_level') ?>><?= $opts('ai_level', 'ai.') ?></select></label>
   <label><?= e(t('sub.ai_tools')) ?><input name="ai_tools" maxlength="300" dir="auto" value="<?= e($v('ai_tools')) ?>"<?= $bad('ai_tools') ?>><span class="h"><?= e(t('sub.ai_tools_h')) ?></span></label>
   <label class="ck"><input type="checkbox" name="ai_logs_kept" value="1"<?= $checked($v('ai_logs_kept') === '1') ?>> <?= e(t('sub.ai_logs')) ?></label>
  </fieldset>

  <fieldset data-show="rejected">
   <legend><?= e(t('sub.rejection')) ?></legend>
   <p class="h"><?= e(t('sub.rejection_h')) ?></p>
   <div class="two">
    <label><?= e(t('sub.venue_type')) ?><select name="venue_type"<?= $bad('venue_type') ?>><?= $opts('venue_type', 'venue.') ?></select></label>
    <label><?= e(t('sub.stage')) ?><select name="rejection_stage"<?= $bad('rejection_stage') ?>><?= $opts('rejection_stage', 'stage.') ?></select></label>
   </div>
   <div class="two">
    <label><?= e(t('sub.venue_name')) ?><input name="venue_name" maxlength="200" dir="auto" value="<?= e($v('venue_name')) ?>"<?= $bad('venue_name') ?>></label>
    <label><?= e(t('sub.rejected_on')) ?><input type="date" name="rejected_on" max="<?= gmdate('Y-m-d') ?>" value="<?= e($v('rejected_on')) ?>"<?= $bad('rejected_on') ?>></label>
   </div>
   <label class="ck"><input type="checkbox" name="hide_venue" value="1"<?= $checked($v('hide_venue') === '1') ?>> <?= e(t('sub.hide_venue')) ?></label>
   <fieldset class="inner"<?= $bad('reasons') ?>>
    <legend><?= e(t('sub.reasons')) ?></legend>
    <span class="h"><?= e(t('sub.reasons_h')) ?></span>
    <div class="checks">
     <?php foreach ($reasons as $r): ?><label class="ck"><input type="checkbox" name="reasons[]" value="<?= e($r['code']) ?>"<?= $checked(in_array($r['code'], $oldReasons, true)) ?>> <?= e(loc($r, 'label')) ?></label><?php endforeach; ?>
    </div>
   </fieldset>
   <label><?= e(t('sub.summary')) ?><textarea name="rejection_summary" dir="auto" data-words="100-500"<?= $bad('rejection_summary') ?>><?= e($v('rejection_summary')) ?></textarea><span class="h"><?= e(t('sub.summary_h')) ?> <output class="wc"></output></span></label>
   <label><?= e(t('sub.lessons')) ?><textarea name="lessons" dir="auto" maxlength="3000"><?= e($v('lessons')) ?></textarea><span class="h"><?= e(t('sub.lessons_h')) ?></span></label>
   <label><?= e(t('sub.proof')) ?><input type="file" name="proof" accept="application/pdf,image/png,image/jpeg,.pdf,.png,.jpg,.jpeg"<?= $bad('proof') ?>><span class="h"><?= e(t('sub.proof_h')) ?></span></label>
  </fieldset>

  <fieldset data-show="idea">
   <legend><?= e(t('sub.idea')) ?></legend>
   <p class="h notice"><?= e(t('sub.idea_h')) ?></p>
   <label><?= e(t('sub.idea_sentence')) ?><input name="idea_sentence" maxlength="200" dir="auto" value="<?= e($v('idea_sentence')) ?>"<?= $bad('idea_sentence') ?>><span class="h"><?= e(t('sub.idea_sentence_h')) ?></span></label>
   <label><?= e(t('sub.core_idea')) ?><textarea name="core_idea" maxlength="3000" dir="auto"<?= $bad('core_idea') ?>><?= e($v('core_idea')) ?></textarea><span class="h"><?= e(t('sub.core_idea_h')) ?></span></label>
   <label><?= e(t('sub.expected')) ?><textarea name="expected_rejection" maxlength="3000" dir="auto"<?= $bad('expected_rejection') ?>><?= e($v('expected_rejection')) ?></textarea><span class="h"><?= e(t('sub.expected_h')) ?></span></label>
   <label><?= e(t('sub.limits')) ?><textarea name="limitations" maxlength="3000" dir="auto"<?= $bad('limitations') ?>><?= e($v('limitations')) ?></textarea></label>
   <label><?= e(t('sub.test_plan')) ?><textarea name="test_plan" maxlength="3000" dir="auto"><?= e($v('test_plan')) ?></textarea><span class="h"><?= e(t('sub.test_plan_h')) ?></span></label>
  </fieldset>

  <fieldset>
   <legend><?= e(t('sub.author')) ?></legend>
   <div class="two">
    <label><?= e(t('sub.name')) ?><input name="author_name" required maxlength="120" dir="auto" autocomplete="name" value="<?= e($v('author_name')) ?>"<?= $bad('author_name') ?>></label>
    <label><?= e(t('sub.affiliation')) ?><input name="affiliation" required maxlength="200" dir="auto" autocomplete="organization" value="<?= e($v('affiliation')) ?>"<?= $bad('affiliation') ?>></label>
   </div>
   <div class="two">
    <label><?= e(t('sub.email')) ?><input type="email" name="author_email" required maxlength="190" dir="ltr" autocomplete="email" value="<?= e($v('author_email')) ?>"<?= $bad('author_email') ?>><span class="h"><?= e(t('sub.email_h')) ?></span></label>
    <label><?= e(t('sub.orcid')) ?><input name="orcid" dir="ltr" maxlength="19" pattern="\d{4}-\d{4}-\d{4}-\d{3}[\dXx]" placeholder="0000-0000-0000-0000" value="<?= e($v('orcid')) ?>"<?= $bad('orcid') ?>><span class="h"><?= e(t('sub.orcid_h')) ?></span></label>
   </div>
   <label class="ck"><input type="checkbox" name="show_author" value="1"<?= $checked(!$old || $v('show_author') === '1') ?>> <span><?= e(t('sub.show_author')) ?><br><span class="h"><?= e(t('sub.show_author_h')) ?></span></span></label>
   <label><?= e(t('sub.coauthors')) ?><textarea name="coauthors" class="short" dir="auto" placeholder="<?= e(t('sub.coauthors_ph')) ?>"<?= $bad('coauthors') ?>><?= e($v('coauthors')) ?></textarea><span class="h"><?= e(t('sub.coauthors_h')) ?></span></label>
  </fieldset>

  <fieldset>
   <legend><?= e(t('sub.ethics')) ?></legend>
   <div class="two">
    <label><?= e(t('sub.human')) ?><select name="human_subjects" required<?= $bad('human_subjects') ?>>
     <option value=""><?= e(t('sub.choose')) ?></option><option value="0"<?= $sel('human_subjects', '0') ?>><?= e(t('sub.no')) ?></option><option value="1"<?= $sel('human_subjects', '1') ?>><?= e(t('sub.yes')) ?></option>
    </select></label>
    <label><?= e(t('sub.ethics_ref')) ?><input name="ethics_ref" maxlength="120" dir="auto" value="<?= e($v('ethics_ref')) ?>"<?= $bad('ethics_ref') ?>><span class="h"><?= e(t('sub.ethics_ref_h')) ?></span></label>
   </div>
   <label><?= e(t('sub.coi')) ?><input name="coi" required maxlength="300" dir="auto" placeholder="<?= e(t('sub.coi_h')) ?>" value="<?= e($v('coi')) ?>"<?= $bad('coi') ?>></label>
   <label><?= e(t('sub.data_url')) ?><input type="url" name="data_url" maxlength="255" dir="ltr" placeholder="https://" value="<?= e($v('data_url')) ?>"<?= $bad('data_url') ?>></label>
   <label><?= e(t('sub.license')) ?><select name="license" required>
    <?php foreach (Submission::ENUMS['license'] as $l): ?><option value="<?= e($l) ?>"<?= $sel('license', $l) ?>><?= e($l) ?></option><?php endforeach; ?>
   </select></label>
  </fieldset>

  <fieldset<?= $bad('decl') ?>>
   <legend><?= e(t('sub.decls')) ?></legend>
   <p class="h"><?= e(t('sub.decls_h')) ?></p>
   <?php foreach ($declarations as $d): ?>
    <label class="ck"<?= $d['track'] !== 'all' ? ' data-show="' . e($d['track']) . '"' : '' ?>>
     <input type="checkbox" name="decl[]" value="<?= (int) $d['id'] ?>"<?= $checked(in_array((string) $d['id'], $oldDecl, true)) ?>>
     <span><?php if ($d['track'] !== 'all'): ?><b><?= e(t('sub.decl_track_' . $d['track'])) ?>:</b> <?php endif; ?><?= e(loc($d, 'text')) ?></span>
    </label>
   <?php endforeach; ?>
   <label><?= e(t('sub.signature')) ?><input name="signature" required maxlength="120" dir="auto" value="<?= e($v('signature')) ?>"<?= $bad('signature') ?>><span class="h"><?= e(t('sub.signature_h')) ?></span></label>
  </fieldset>

  <div><button class="btn p" type="submit"><?= e(t('sub.send')) ?></button></div>
 </form>
 <?php endif; ?>
</div></section>
