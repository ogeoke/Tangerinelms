<?php
/*
 * Tenant Management details, every cloud instance.
 * 1Gov: no subscription or plugin access (every tenant has every active plugin); a 1Gov sign-in card instead.
 */
include_once __DIR__ . '/_ui.php';
$oneGov = is1Gov();
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$name = UsermanagementAdm::displayName($tenant['title'] ?? '');
$words = preg_split('/\s+/', trim((string) $name)) ?: [];
$initials = mb_strtoupper(mb_substr($words[0] ?? '', 0, 1) . mb_substr($words[1] ?? '', 0, 1)) ?: '?';
$admin = $tenant['admin_user'] ?? null;
$users = isset($tenant['user_count']) ? (int) $tenant['user_count'] : null;
$courses = (int) ($tenant['total_courses'] ?? 0);
$when = static fn ($d) => !empty($d) ? Format::date($d, 'datetime') : 'Never';
$created = !empty($tenant['created_at']) ? Format::date($tenant['created_at'], 'date') : '–';
$in = $insights ?? [];
$num = static fn ($k) => number_format((int) ($in[$k] ?? 0));
$rate = !empty($in['enrolments']) ? round($in['completions'] * 100 / $in['enrolments']) . '%' : '–';
// audit user ids look like /TAN000015/jane.doe: show the username only
$who = static fn ($u) => basename((string) $u) ?: 'System';
$sub = $tenant['subscription'] ?? null;
$subExpired = $sub && !empty($sub['end_date']) && $sub['end_date'] < date('Y-m-d H:i:s');
$subTone = $subExpired ? 'danger' : (($sub['status'] ?? '') === 'active' ? 'success' : 'warning');
?>
<div class="mt">
  <section class="mt-card mt-page" aria-labelledby="mt-tenant-name">
    <div class="mt-avatar" aria-hidden="true"><?php echo $e($initials); ?></div>
    <div class="mt-page__title">
      <h1 id="mt-tenant-name"><?php echo $e($name); ?></h1>
      <div class="mt-meta">
        <span class="mt-badge mt-badge--mono" title="Organization code"><?php echo $e($tenant['orgCode'] ?? ''); ?></span>
        <?php if (!empty($tenant['tenant_url'])) { ?>
        <a href="<?php echo $e($tenant['tenant_url']); ?>" target="_blank" rel="noopener"><i data-lucide="globe" aria-hidden="true"></i><?php echo $e($tenant['domain'] ?? $tenant['tenant_url']); ?><span class="visually-hidden"> (opens in a new tab)</span></a>
        <?php } ?>
        <span>Tenant ID <?php echo (int) $tenant['orgId']; ?></span>
      </div>
    </div>
    <a href="index.php?r=adm/multitenancy/tenants" class="mt-btn"><i data-lucide="chevron-left" aria-hidden="true"></i>Back to tenants</a>
  </section>

  <section class="mt-stats" aria-label="Tenant summary">
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="users" aria-hidden="true"></i></span><div><div class="mt-stat__label">Users</div><div class="mt-stat__value"><?php echo $users === null ? '–' : number_format($users); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="book-open" aria-hidden="true"></i></span><div><div class="mt-stat__label">Courses</div><div class="mt-stat__value"><?php echo number_format($courses); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="activity" aria-hidden="true"></i></span><div><div class="mt-stat__label">Last activity</div><div class="mt-stat__value"><?php echo $e($when($tenant['last_activity'] ?? null)); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="calendar" aria-hidden="true"></i></span><div><div class="mt-stat__label">Created</div><div class="mt-stat__value"><?php echo $e($created); ?></div></div></div>
  </section>

  <div class="mt-grid">
    <section class="mt-card" aria-labelledby="mt-tenant-admin">
      <h2 id="mt-tenant-admin"><i data-lucide="user-cog" aria-hidden="true"></i>Tenant admin</h2>
      <?php if ($admin) { ?>
      <dl class="mt-rows">
        <dt>Name</dt><dd><?php echo $e(trim(($admin['firstname'] ?? '') . ' ' . ($admin['lastname'] ?? ''))); ?></dd>
        <dt>Username</dt><dd><?php echo $e($admin['username'] ?? ''); ?></dd>
        <dt>Email</dt><dd><?php echo !empty($admin['email']) ? '<a href="mailto:' . $e($admin['email']) . '">' . $e($admin['email']) . '</a>' : '–'; ?></dd>
        <dt>User ID</dt><dd><?php echo (int) ($admin['idst'] ?? 0); ?></dd>
      </dl>
      <?php } else { ?>
      <p class="mt-empty">No admin user is linked to this tenant.</p>
      <?php } ?>
    </section>

    <section class="mt-card" aria-labelledby="mt-tenant-catalogue">
      <h2 id="mt-tenant-catalogue"><i data-lucide="library" aria-hidden="true"></i>Course catalogue</h2>
      <?php if (!empty($tenant['catalogue'])) { ?>
      <dl class="mt-rows">
        <dt>Catalogue</dt><dd><?php echo $e($tenant['catalogue']['name'] ?? ''); ?></dd>
        <dt>Courses</dt><dd><?php echo number_format($courses); ?></dd>
        <dt>Catalogue ID</dt><dd><?php echo (int) ($tenant['catalogue']['idCatalogue'] ?? 0); ?></dd>
      </dl>
      <?php } else { ?>
      <p class="mt-empty">This tenant has no course catalogue yet.</p>
      <?php } ?>
    </section>
  </div>

  <section aria-labelledby="mt-tenant-learning">
    <h2 id="mt-tenant-learning" class="visually-hidden">Learning activity</h2>
    <div class="mt-stats">
      <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="user-check" aria-hidden="true"></i></span><div><div class="mt-stat__label">Active in last 30 days</div><div class="mt-stat__value"><?php echo $num('active_30d'); ?></div></div></div>
      <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="clipboard-list" aria-hidden="true"></i></span><div><div class="mt-stat__label">Enrolments</div><div class="mt-stat__value"><?php echo $num('enrolments'); ?></div></div></div>
      <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="circle-check" aria-hidden="true"></i></span><div><div class="mt-stat__label">Completions</div><div class="mt-stat__value"><?php echo $num('completions'); ?> <small class="mt-stat__label">(<?php echo $e($rate); ?>)</small></div></div></div>
      <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="award" aria-hidden="true"></i></span><div><div class="mt-stat__label">Certificates issued</div><div class="mt-stat__value"><?php echo $num('certificates'); ?></div></div></div>
    </div>
  </section>

  <div class="mt-grid">
    <section class="mt-card" aria-labelledby="mt-tenant-people">
      <h2 id="mt-tenant-people"><i data-lucide="shield-check" aria-hidden="true"></i>Administrators (<?php echo count($in['admins'] ?? []); ?>)</h2>
      <?php if (!empty($in['admins'])) { ?>
      <ul class="mt-people">
        <?php foreach ($in['admins'] as $a) { $role = $a['role'] ?: 'Administrator'; ?>
        <li><span><?php echo $e(trim($a['firstname'] . ' ' . $a['lastname']) ?: basename((string) $a['userid'])); ?><small><?php echo $e($a['email']); ?></small></span>
          <span class="mt-badge<?php echo $role !== 'Administrator' ? ' mt-badge--primary' : ''; ?>"><?php echo $e($role); ?></span></li>
        <?php } ?>
      </ul>
      <?php } else { ?>
      <p class="mt-empty">No administrators found for this tenant.</p>
      <?php } ?>
      <p class="mt-note">Sub-nodes under the tenant's base node: <strong><?php echo $num('sub_nodes'); ?></strong></p>
    </section>

    <?php if ($oneGov) { ?>
    <section class="mt-card" aria-labelledby="mt-tenant-sso">
      <h2 id="mt-tenant-sso"><i data-lucide="key-round" aria-hidden="true"></i>1Gov sign-in</h2>
      <dl class="mt-rows">
        <dt>1Gov tenant</dt><dd><?php echo $e($tenant['domain'] ?? '–'); ?></dd>
        <dt>Users linked to 1Gov</dt><dd><?php echo $num('sso_users'); ?><?php echo $users ? ' of ' . number_format($users) : ''; ?></dd>
        <dt>Last 1Gov sign-in</dt><dd><?php echo $e($when($in['last_sso'] ?? null)); ?></dd>
        <?php if (!empty($tenant['tenant_url'])) { ?><dt>Sign-in address</dt><dd><a href="<?php echo $e($tenant['tenant_url']); ?>" target="_blank" rel="noopener"><?php echo $e($tenant['tenant_url']); ?></a></dd><?php } ?>
      </dl>
    </section>
    <?php } else { ?>
    <section class="mt-card" aria-labelledby="mt-tenant-sub">
      <h2 id="mt-tenant-sub"><i data-lucide="package" aria-hidden="true"></i>Subscription</h2>
      <?php if ($sub) { ?>
      <dl class="mt-rows">
        <dt>Package</dt><dd><?php echo $e($sub['package_name']); ?>
          <?php if ($sub['min_users'] !== null && $sub['max_users'] !== null) { ?><span class="mt-badge"><?php echo (int) $sub['min_users']; ?>–<?php echo (int) $sub['max_users']; ?> users</span><?php } ?></dd>
        <dt>Status</dt><dd><span class="mt-badge mt-badge--<?php echo $subTone; ?>"><?php echo $e($subExpired ? 'Expired' : ucfirst((string) $sub['status'])); ?></span></dd>
        <dt>Started</dt><dd><?php echo $e($when($sub['start_date'] ?? null)); ?></dd>
        <dt>Ends</dt><dd><?php echo !empty($sub['end_date']) ? $e(Format::date($sub['end_date'], 'datetime')) : 'No end date'; ?></dd>
      </dl>
      <?php } else { ?>
      <p class="mt-empty">This tenant has no subscription.</p>
      <?php } ?>
      <p class="mt-note"><a href="index.php?r=adm/multitenancy/subscriptions">Manage tenant subscriptions</a></p>
    </section>
    <?php } ?>
  </div>

  <?php if (!$oneGov && !empty($availablePlugins)) { ?>
  <section class="mt-card" aria-labelledby="mt-tenant-plugins">
    <h2 id="mt-tenant-plugins"><i data-lucide="puzzle" aria-hidden="true"></i>Plugin access</h2>
    <p class="mt-sub" style="margin:-.5rem 0 1rem">Plugins in the tenant's package are always on. Switch on any others to give this tenant access directly.</p>
    <form method="post" action="index.php?r=adm/multitenancy/save_tenant_extra_plugins">
      <input type="hidden" name="orgId" value="<?php echo (int) $tenant['orgId']; ?>">
      <input type="hidden" name="authentic_request" value="<?php echo $e(\Util::getSignature()); ?>">
      <div class="mt-toggles">
        <?php foreach ($availablePlugins as $pluginKey => $pluginLabel) {
            $locked = in_array($pluginKey, $tenantPackagePlugins ?? [], true) || in_array($pluginKey, $requiredPlugins ?? [], true);
            $on = $locked || in_array($pluginKey, $tenantExtraPlugins ?? [], true);
            $id = 'extra_plugin_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $pluginKey); ?>
        <label class="mt-toggle" for="<?php echo $e($id); ?>">
          <span class="mt-toggle__text"><?php echo $e($pluginLabel); ?><small><?php echo $locked ? 'Included in package' : 'Added directly'; ?></small></span>
          <input type="checkbox" class="mt-switch" id="<?php echo $e($id); ?>" name="extra_plugins[]" value="<?php echo $e($pluginKey); ?>"<?php echo $on ? ' checked' : ''; ?><?php echo $locked ? ' disabled' : ''; ?>>
        </label>
        <?php } ?>
      </div>
      <div class="mt-form-actions" style="margin-top:1rem"><button type="submit" class="mt-btn mt-btn--primary"><i data-lucide="save" aria-hidden="true"></i>Save plugin access</button></div>
    </form>
  </section>
  <?php } ?>

  <section class="mt-card" aria-labelledby="mt-tenant-audit">
    <h2 id="mt-tenant-audit"><i data-lucide="scroll-text" aria-hidden="true"></i>Recent audit events</h2>
    <?php if (!empty($in['audit'])) { ?>
    <div class="mt-table-wrap">
      <table class="mt-table">
        <thead><tr><th scope="col">When</th><th scope="col">User</th><th scope="col">Event</th><th scope="col">Details</th></tr></thead>
        <tbody>
          <?php foreach ($in['audit'] as $ev) { $sev = in_array($ev['severity'], ['warning', 'error'], true) ? $ev['severity'] : 'success'; ?>
          <tr>
            <td class="mt-nowrap"><?php echo $e($when($ev['created_at'])); ?></td>
            <td class="mt-nowrap"><?php echo $e($who($ev['userid'])); ?></td>
            <td><span class="mt-dot mt-dot--<?php echo $sev; ?>" aria-hidden="true"></span><?php echo $e($ev['action']); ?></td>
            <td><?php echo $e(strip_tags(explode('<br>', (string) $ev['detail'])[0])); ?></td>
          </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } else { ?>
    <p class="mt-empty">No audit events recorded for this tenant yet.</p>
    <?php } ?>
  </section>

  <section class="mt-card mt-danger" aria-labelledby="mt-tenant-delete">
    <div>
      <h2 id="mt-tenant-delete"><i data-lucide="triangle-alert" aria-hidden="true"></i>Delete tenant</h2>
      <p>Permanently removes <?php echo $e($name); ?>, its <?php echo $users === null ? '' : number_format($users) . ' '; ?>users, its courses and its settings<?php echo $oneGov ? '' : ', and ends its subscription'; ?>. This cannot be undone, and it is recorded in the audit log.</p>
    </div>
    <form id="deleteTenantForm" method="post" action="index.php?r=adm/multitenancy/delete_tenant">
      <input type="hidden" name="orgId" value="<?php echo (int) $tenant['orgId']; ?>">
      <input type="hidden" name="authentic_request" value="<?php echo $e(\Util::getSignature()); ?>">
      <button type="button" class="mt-btn mt-btn--danger" onclick="confirmDeleteTenant()"><i data-lucide="trash-2" aria-hidden="true"></i>Delete tenant</button>
    </form>
  </section>
</div>

<script>
  function confirmDeleteTenant() {
    var name = <?php echo json_encode((string) $name, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };
    Swal.fire({
      title: 'Delete tenant?',
      html: '<div class="text-start"><p>You are about to permanently delete <strong>' + esc(name) + '</strong> and everything in it:</p>'
        + '<ul><li>All its users (<?php echo $users === null ? 0 : $users; ?>)</li><li>All its courses and learning objects</li><li>All its settings</li><?php echo $oneGov ? '' : '<li>Its subscription and billing information</li>'; ?></ul>'
        + '<p class="text-danger mb-0"><strong>This cannot be undone.</strong></p></div>',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Delete tenant',
      cancelButtonText: 'Cancel',
      confirmButtonColor: getComputedStyle(document.querySelector('.mt')).getPropertyValue('--mt-danger').trim() || '#dc2626',
      focusCancel: true,
      reverseButtons: true,
      input: 'text',
      inputLabel: 'Type DELETE to confirm',
      inputPlaceholder: 'DELETE',
      inputValidator: function (value) { if (value !== 'DELETE') { return 'Type DELETE to confirm'; } }
    }).then(function (result) {
      if (result.isConfirmed) { document.getElementById('deleteTenantForm').submit(); }
    });
  }
  if (window.lucide) { window.lucide.createIcons(); }
</script>
