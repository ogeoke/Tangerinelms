<?php
/*
 * Confirmation before the base Super Administrator moves users of another organization into the node's organization
 * (OrgnodeAccessProcessor::setAccessList()). Params: $idOrg, $selection (users), $moves (describeMoves()), $staying.
 */
$e = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$movable = array_values(array_filter($moves['users'], static fn ($u) => !$u['taken']));
$blocked = array_values(array_filter($moves['users'], static fn ($u) => $u['taken']));
$backUrl = 'index.php?r=adm/userselector/show&instance=orgnode&tab_filters[]=user&id=' . (int) $idOrg;
$count = count($movable);
$sameNode = $moves['node'] === $moves['organization'];

echo getTitleArea([
    'index.php?r=adm/usermanagement/show' => Lang::t('_USERS', 'standard'),
    'Move users to another organization',
]);
?>
<style>
/* scoped to this page; colours and radii come from the 1Gov tokens, with neutral fallbacks elsewhere */
/* the page panel (.std_block) is the card: no second frame inside it */
.og-move { padding: .5rem .25rem .25rem; color: var(--og-foreground, #18181b); }
.og-move__notice { display: flex; gap: .75rem; align-items: flex-start; margin: 0 0 1.5rem; padding: .875rem 1rem; border: 1px solid color-mix(in srgb, var(--og-warning, #f59f0a) 35%, transparent); border-radius: var(--og-radius, 10px); background: var(--og-warning-soft, rgb(245 159 10 / .12)); font-size: var(--og-text-sm, .875rem); line-height: 1.55; }
.og-move__notice svg, .og-move__notice i { flex: none; width: 1.125rem; height: 1.125rem; margin-top: .125rem; color: color-mix(in srgb, var(--og-warning, #f59f0a) 80%, #000); }
.og-move__notice strong { font-weight: var(--og-weight-semibold, 600); }
.og-move__notice p { margin: 0; }
.og-move__notice p + p { margin-top: .25rem; color: var(--og-muted-foreground, #71717a); }
.og-move__title { margin: 0 0 .75rem; font-size: var(--og-text-base, 1rem); font-weight: var(--og-weight-semibold, 600); }
.og-move__scroll { overflow-x: auto; border: 1px solid var(--og-border, #e4e4e7); border-radius: var(--og-radius, 10px); }
.og-move table { width: 100%; margin: 0; border-collapse: collapse; font-size: var(--og-text-sm, .875rem); }
.og-move th { padding: .625rem 1rem; border-bottom: 1px solid var(--og-border, #e4e4e7); background: var(--og-muted, #f4f4f5); color: var(--og-muted-foreground, #71717a); font-size: var(--og-text-xs, .75rem); font-weight: var(--og-weight-semibold, 600); text-align: left; text-transform: uppercase; letter-spacing: .03em; white-space: nowrap; }
.og-move td { padding: .875rem 1rem; border-bottom: 1px solid var(--og-border, #e4e4e7); vertical-align: top; }
.og-move tbody tr:last-child td { border-bottom: 0; }
.og-move__muted { display: block; color: var(--og-muted-foreground, #71717a); font-size: var(--og-text-xs, .75rem); }
.og-move__name { font-weight: var(--og-weight-medium, 500); }
.og-move__code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .8125rem; }
.og-move__new { display: block; margin-top: .125rem; font-weight: var(--og-weight-semibold, 600); }
.og-move__note { display: flex; gap: .5rem; align-items: center; margin: 1rem 0 0; color: var(--og-muted-foreground, #71717a); font-size: var(--og-text-sm, .875rem); }
.og-move__note svg, .og-move__note i { flex: none; width: 1rem; height: 1rem; color: var(--og-success, #16a34a); }
.og-move__blocked { margin: 1rem 0 0; padding: .75rem 1rem; border-radius: var(--og-radius, 10px); background: var(--og-muted, #f4f4f5); font-size: var(--og-text-sm, .875rem); }
.og-move__actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-top: 1.5rem; padding-top: 1.25rem; border-top: 1px solid var(--og-border, #e4e4e7); }
.og-move__actions .btn { display: inline-flex; align-items: center; gap: .375rem; min-height: 2.5rem; padding: 0 1rem; border-radius: var(--og-radius, 10px); font-size: var(--og-text-sm, .875rem); font-weight: var(--og-weight-medium, 500); }
.og-move__actions .btn svg, .og-move__actions .btn i { width: 1rem; height: 1rem; }
.og-move__actions .og-move__cancel { margin-left: auto; color: var(--og-muted-foreground, #71717a); text-decoration: none; }
.og-move__actions .og-move__cancel:hover { color: var(--og-foreground, #18181b); }
@media (max-width: 640px) {
  .og-move { padding: .25rem 0 0; }
  .og-move__actions .btn { flex: 1 1 100%; justify-content: center; }
  .og-move__actions .og-move__cancel { margin-left: 0; }
}
</style>

<div class="std_block">
  <div class="og-move">
    <div class="og-move__notice" role="alert">
      <i data-lucide="triangle-alert" aria-hidden="true"></i>
      <div>
        <p><strong><?php echo $count === 1 ? '1 selected user belongs' : $count . ' selected users belong'; ?> to another organization.</strong></p>
        <p>
          Assigning them to <strong><?php echo $e($moves['node']); ?></strong>
          moves them to <?php echo $sameNode ? 'that organization' : '<strong>' . $e($moves['organization']) . '</strong>'; ?>.
          They are removed from the nodes of their current organization, and the organization code in their username changes.
        </p>
      </div>
    </div>

    <?php if ($movable) { ?>
    <h2 class="og-move__title"><?php echo $count === 1 ? 'User to move' : 'Users to move'; ?></h2>
    <div class="og-move__scroll">
      <table id="move_users_table">
        <caption class="visually-hidden">Users that will be moved</caption>
        <thead>
          <tr>
            <th scope="col">User</th>
            <th scope="col">Current organization</th>
            <th scope="col">Removed from</th>
            <th scope="col">Username</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($movable as $user) { ?>
          <tr>
            <td><span class="og-move__name"><?php echo $e($user['name'] ?: $user['username']); ?></span><span class="og-move__muted"><?php echo $e($user['email']); ?></span></td>
            <td><?php echo $e($user['organization']); ?></td>
            <td><?php echo $user['nodes'] ? implode('<br>', array_map($e, $user['nodes'])) : '<span class="og-move__muted">No node</span>'; ?></td>
            <td class="og-move__code">
              <span class="og-move__muted"><?php echo $e($user['username']); ?></span>
              <span class="og-move__new"><span aria-hidden="true">&rarr; </span><span class="visually-hidden">becomes </span><?php echo $e($user['new_username']); ?></span>
            </td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>

    <?php if ($blocked) { ?>
    <p class="og-move__blocked" role="status">
      <strong>Not moved:</strong> the username is already used in <?php echo $e($moves['organization']); ?>, so these users will not be assigned:
      <?php echo implode(', ', array_map(static fn ($u) => $e($u['username'] . ' (' . $u['organization'] . ')'), $blocked)); ?>
    </p>
    <?php } ?>

    <?php if ($staying > 0) { ?>
    <p class="og-move__note">
      <i data-lucide="circle-check" aria-hidden="true"></i>
      <?php echo $staying === 1 ? 'The other selected user is' : 'The other ' . (int) $staying . ' selected users are'; ?> already in <?php echo $e($moves['organization']); ?> and will be assigned as usual.
    </p>
    <?php } ?>

    <?php
    echo Form::openForm('confirm_move_users_form', 'index.php?r=adm/userselector/associate', '');
    echo Form::getHidden('instance', 'instance', 'orgnode');
    echo Form::getHidden('id', 'id', (int) $idOrg);
    echo Form::getHidden('selected', 'selected', implode(',', array_map('intval', $selection)));
    echo Form::getHidden('excluded', 'excluded', '');
    echo Form::getHidden('allselection', 'allselection', '');
    ?>
    <div class="og-move__actions">
      <?php if ($movable) { ?>
      <button type="submit" name="move_users" value="confirm" class="btn btn-primary">
        <i data-lucide="arrow-right-left" aria-hidden="true"></i>
        Move <?php echo $count === 1 ? '1 user' : $count . ' users'; ?> and assign
      </button>
      <?php } ?>
      <button type="submit" name="move_users" value="keep" class="btn btn-outline-primary">Assign only users already in <?php echo $e($moves['organization']); ?></button>
      <a href="<?php echo $e($backUrl); ?>" class="og-move__cancel">Cancel</a>
    </div>
    <?php echo Form::closeForm(); ?>
  </div>
</div>
<script>if (window.lucide) { window.lucide.createIcons(); }</script>
