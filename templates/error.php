<?php /** @var string $title @var string $message @var int $code */ ?>
<section class="band"><div class="wrap narrow">
 <p class="code" dir="ltr"><?= (int) $code ?></p>
 <h1><?= e($title) ?></h1>
 <p><?= e($message) ?></p>
 <p><a class="btn p" href="<?= e(lurl('/')) ?>"><?= e(t('error.back_home')) ?></a></p>
</div></section>
