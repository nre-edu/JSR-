<?php /** @var string $ref */ ?>
<section class="band"><div class="wrap narrow">
 <h1><?= e(t('sub.thanks_title')) ?></h1>
 <p class="notice ok block" role="status"><?= e(t('sub.thanks', ['ref' => $ref])) ?></p>
 <p><a class="btn" href="<?= e(lurl('/')) ?>"><?= e(t('error.back_home')) ?></a></p>
</div></section>
