<?php
/** @var array $users @var array $categories @var array $errors @var array $old @var ?string $flash @var ?string $inviteLink @var array $me */
use Jsr\Auth;
$o = static fn (string $k): string => (string) ($old[$k] ?? '');
?>
<section class="band"><div class="wrap">
 <h1><?= e(t('ed.users_title')) ?></h1>
 <?php if ($flash): ?><p class="notice ok block" role="status"><?= e($flash) ?></p><?php endif; ?>
 <?php if ($inviteLink): ?><div class="notice block"><p><?= e(t('ed.invite_link')) ?></p><p><input class="copy" readonly dir="ltr" value="<?= e($inviteLink) ?>" aria-label="<?= e(t('ed.invite_link')) ?>"></p></div><?php endif; ?>
 <?php if ($errors): ?><div class="notice alert block" role="alert"><?php foreach ($errors as $m): ?><p><?= e($m) ?></p><?php endforeach; ?></div><?php endif; ?>

 <h2><?= e(t('ed.u_list')) ?></h2>
 <div class="tbl-wrap"><table class="tbl">
  <thead><tr><th><?= e(t('ed.u_name')) ?></th><th><?= e(t('ed.email')) ?></th><th><?= e(t('ed.u_role')) ?></th><th><?= e(t('ed.u_last')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): $self = (int) $u['id'] === (int) $me['id']; ?>
   <tr<?= (int) $u['is_active'] ? '' : ' class="off"' ?>>
    <td dir="auto"><?= e($u['name']) ?><?= (int) $u['is_active'] ? '' : ' · ' . e(t('ed.u_inactive')) ?></td>
    <td dir="ltr"><?= e($u['email']) ?></td>
    <td>
     <?php if ($self): ?><?= e(t('ed.role_' . $u['role'])) ?><?php else: ?>
     <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="op" value="role"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
      <select name="role" aria-label="<?= e(t('ed.u_role')) ?>"><?php foreach (Auth::ROLES as $r): ?><option value="<?= $r ?>"<?= $r === $u['role'] ? ' selected' : '' ?>><?= e(t('ed.role_' . $r)) ?></option><?php endforeach; ?></select>
      <button class="btn" type="submit"><?= e(t('ed.save')) ?></button></form>
     <?php endif; ?>
    </td>
    <td dir="ltr"><?= e((string) ($u['last_login_at'] ?? '—')) ?></td>
    <td class="actions">
     <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="op" value="link"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn" type="submit"><?= e(t('ed.u_reset')) ?></button></form>
     <?php if (!$self): ?>
     <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="op" value="<?= (int) $u['is_active'] ? 'deactivate' : 'activate' ?>"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn" type="submit"><?= e(t((int) $u['is_active'] ? 'ed.u_deactivate' : 'ed.u_activate')) ?></button></form>
     <?php endif; ?>
    </td>
   </tr>
  <?php endforeach; ?>
  </tbody>
 </table></div>

 <h2><?= e(t('ed.u_add')) ?></h2>
 <form class="form box" method="post">
  <?= csrf_field() ?><input type="hidden" name="op" value="create">
  <div class="two">
   <label><?= e(t('ed.u_name')) ?><input name="name" required maxlength="120" dir="auto" value="<?= e($o('name')) ?>"></label>
   <label><?= e(t('ed.email')) ?><input type="email" name="email" required maxlength="190" dir="ltr" value="<?= e($o('email')) ?>"></label>
  </div>
  <label><?= e(t('ed.u_role')) ?><select name="role"><?php foreach (Auth::ROLES as $r): ?><option value="<?= $r ?>"<?= $o('role') === $r ? ' selected' : '' ?>><?= e(t('ed.role_' . $r)) ?></option><?php endforeach; ?></select></label>
  <p class="meta"><?= e(t('ed.u_add_h')) ?></p>
  <p><button class="btn p" type="submit"><?= e(t('ed.u_add_btn')) ?></button></p>
 </form>

 <h2><?= e(t('ed.sections')) ?></h2>
 <p class="meta"><?= e(t('ed.sections_h')) ?></p>
 <form class="form" method="post">
  <?= csrf_field() ?><input type="hidden" name="op" value="sections">
  <div class="tbl-wrap"><table class="tbl">
   <thead><tr><th><?= e(rtrim(t('sub.category'), ' *')) ?></th><th><?= e(t('ed.section_editor')) ?></th><th><?= e(t('ed.chief_needed')) ?></th></tr></thead>
   <tbody>
   <?php foreach ($categories as $c): ?>
    <tr>
     <td><?= e(loc($c, 'name')) ?></td>
     <td><select name="editor[<?= (int) $c['id'] ?>]" aria-label="<?= e(t('ed.section_editor') . ': ' . loc($c, 'name')) ?>">
      <option value=""><?= e(t('ed.no_editor')) ?></option>
      <?php foreach ($users as $u): if (!(int) $u['is_active']) { continue; } ?><option value="<?= (int) $u['id'] ?>"<?= (int) $c['editor_id'] === (int) $u['id'] ? ' selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?>
     </select></td>
     <td><label class="ck"><input type="checkbox" name="chief[]" value="<?= (int) $c['id'] ?>"<?= (int) $c['needs_chief_approval'] ? ' checked' : '' ?>> <span class="sr"><?= e(t('ed.chief_needed')) ?></span></label></td>
    </tr>
   <?php endforeach; ?>
   </tbody>
  </table></div>
  <p><button class="btn p" type="submit"><?= e(t('ed.save')) ?></button></p>
 </form>
</div></section>
