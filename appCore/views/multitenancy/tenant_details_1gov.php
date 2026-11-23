<?php
/*
 * Tenant Management details, 1Gov: no subscriptions, packages or plugin access there (every tenant has every active
 * plugin). The tenant's details and its deletion, laid out with the 1Gov tokens.
 */
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$name = UsermanagementAdm::displayName($tenant['title'] ?? '');
$words = preg_split('/\s+/', trim((string) $name)) ?: [];
$initials = mb_strtoupper(mb_substr($words[0] ?? '', 0, 1) . mb_substr($words[1] ?? '', 0, 1)) ?: '?';
$admin = $tenant['admin_user'] ?? null;
$users = isset($tenant['user_count']) ? (int) $tenant['user_count'] : null;
$courses = (int) ($tenant['total_courses'] ?? 0);
$lastActivity = !empty($tenant['last_activity']) ? Format::date($tenant['last_activity'], 'datetime') : 'Never';
$created = !empty($tenant['created_at']) ? Format::date($tenant['created_at'], 'date') : '–';
$in = $insights ?? [];
$num = static fn ($k) => number_format((int) ($in[$k] ?? 0));
$rate = !empty($in['enrolments']) ? round($in['completions'] * 100 / $in['enrolments']) . '%' : '–';
$when = static fn ($d) => !empty($d) ? Format::date($d, 'datetime') : 'Never';
// audit user ids look like /TAN000015/jane.doe: show the username only
$who = static fn ($u) => basename((string) $u) ?: 'System';
?>
<style>
/* scoped to this page; colours, radii and type come from the 1Gov tokens */
.og-tenant { display: grid; gap: 1.25rem; color: var(--og-foreground, #18181b); }
.og-tenant__card { padding: 1.25rem 1.5rem; border: 1px solid var(--og-border, #e4e4e7); border-radius: var(--og-radius-xl, 14px); background: var(--og-card, #fff); box-shadow: var(--og-shadow-sm, 0 1px 2px rgb(0 0 0 / .05)); }
.og-tenant__head { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; }
.og-tenant__avatar { display: grid; place-items: center; flex: none; width: 3.25rem; height: 3.25rem; border-radius: var(--og-radius-lg, 12px); background: color-mix(in srgb, var(--og-primary, #177248) 12%, transparent); color: var(--og-primary, #177248); font-size: 1.125rem; font-weight: var(--og-weight-semibold, 600); }
.og-tenant__title { flex: 1 1 16rem; min-width: 0; }
.og-tenant__title h1 { margin: 0; font-size: 1.375rem; font-weight: var(--og-weight-semibold, 600); line-height: 1.25; }
.og-tenant__meta { display: flex; flex-wrap: wrap; gap: .5rem .875rem; align-items: center; margin-top: .375rem; color: var(--og-muted-foreground, #71717a); font-size: var(--og-text-sm, .875rem); }
.og-tenant__chip { padding: .125rem .5rem; border-radius: 999px; background: var(--og-muted, #f4f4f5); color: var(--og-foreground, #18181b); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .75rem; }
.og-tenant__meta a { display: inline-flex; gap: .25rem; align-items: center; color: var(--og-primary, #177248); text-decoration: none; }
.og-tenant__meta a:hover { text-decoration: underline; }
.og-tenant__meta svg, .og-tenant__meta i { width: .875rem; height: .875rem; }
.og-tenant__btn { display: inline-flex; gap: .375rem; align-items: center; min-height: 2.5rem; padding: 0 1rem; border: 1px solid var(--og-border, #e4e4e7); border-radius: var(--og-radius, 10px); background: var(--og-card, #fff); color: var(--og-foreground, #18181b); font-size: var(--og-text-sm, .875rem); font-weight: var(--og-weight-medium, 500); text-decoration: none; cursor: pointer; }
.og-tenant__btn:hover { background: var(--og-muted, #f4f4f5); color: var(--og-foreground, #18181b); }
.og-tenant__btn svg, .og-tenant__btn i { width: 1rem; height: 1rem; }
.og-tenant__btn--danger { border-color: var(--og-destructive, #ef4444); background: var(--og-destructive, #ef4444); color: #fff; }
.og-tenant__btn--danger:hover { background: color-mix(in srgb, var(--og-destructive, #ef4444) 88%, #000); color: #fff; }
.og-tenant__stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
.og-tenant__stat { display: flex; gap: .875rem; align-items: center; }
.og-tenant__stat-icon { display: grid; place-items: center; flex: none; width: 2.5rem; height: 2.5rem; border-radius: var(--og-radius, 10px); background: var(--og-muted, #f4f4f5); color: var(--og-muted-foreground, #71717a); }
.og-tenant__stat-icon svg, .og-tenant__stat-icon i { width: 1.125rem; height: 1.125rem; }
.og-tenant__stat-label { color: var(--og-muted-foreground, #71717a); font-size: var(--og-text-xs, .75rem); }
.og-tenant__stat-value { font-size: 1.125rem; font-weight: var(--og-weight-semibold, 600); line-height: 1.3; }
.og-tenant__grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; }
.og-tenant__card h2 { display: flex; gap: .5rem; align-items: center; margin: 0 0 1rem; font-size: var(--og-text-base, 1rem); font-weight: var(--og-weight-semibold, 600); }
.og-tenant__card h2 svg, .og-tenant__card h2 i { width: 1.125rem; height: 1.125rem; color: var(--og-muted-foreground, #71717a); }
.og-tenant__rows { display: grid; grid-template-columns: max-content 1fr; gap: .625rem 1.5rem; margin: 0; font-size: var(--og-text-sm, .875rem); }
.og-tenant__rows dt { color: var(--og-muted-foreground, #71717a); font-weight: var(--og-weight-normal, 400); }
.og-tenant__rows dd { min-width: 0; margin: 0; overflow-wrap: anywhere; }
.og-tenant__rows a { color: var(--og-primary, #177248); }
.og-tenant__empty { margin: 0; padding: .875rem 1rem; border-radius: var(--og-radius, 10px); background: var(--og-muted, #f4f4f5); color: var(--og-muted-foreground, #71717a); font-size: var(--og-text-sm, .875rem); }
.og-tenant__stats--small .og-tenant__stat-value { font-size: 1rem; }
.og-tenant__people { display: grid; gap: .5rem; margin: 0; padding: 0; list-style: none; font-size: var(--og-text-sm, .875rem); }
.og-tenant__people li { display: flex; gap: .75rem; align-items: center; justify-content: space-between; }
.og-tenant__people span:first-child { min-width: 0; overflow-wrap: anywhere; }
.og-tenant__people small { display: block; color: var(--og-muted-foreground, #71717a); }
.og-tenant__badge { flex: none; padding: .125rem .5rem; border-radius: 999px; background: var(--og-muted, #f4f4f5); font-size: .75rem; white-space: nowrap; }
.og-tenant__badge--sa { background: color-mix(in srgb, var(--og-primary, #177248) 12%, transparent); color: var(--og-primary, #177248); }
.og-tenant__note { margin: 1rem 0 0; color: var(--og-muted-foreground, #71717a); font-size: var(--og-text-sm, .875rem); }
.og-tenant__table-wrap { overflow-x: auto; }
.og-tenant__table { width: 100%; border-collapse: collapse; font-size: var(--og-text-sm, .875rem); }
.og-tenant__table th { padding: .5rem .75rem; border-bottom: 1px solid var(--og-border, #e4e4e7); color: var(--og-muted-foreground, #71717a); font-weight: var(--og-weight-medium, 500); text-align: left; white-space: nowrap; }
.og-tenant__table td { padding: .625rem .75rem; border-bottom: 1px solid var(--og-border, #e4e4e7); vertical-align: top; }
.og-tenant__table tr:last-child td { border-bottom: 0; }
.og-tenant__table td:first-child, .og-tenant__table td:nth-child(2) { white-space: nowrap; }
.og-tenant__dot { display: inline-block; width: .5rem; height: .5rem; margin-right: .375rem; border-radius: 50%; background: var(--og-success, #16a34a); }
.og-tenant__dot--warning { background: var(--og-warning, #f59e0b); }
.og-tenant__dot--error { background: var(--og-destructive, #ef4444); }
.og-tenant__danger { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between; border-color: color-mix(in srgb, var(--og-destructive, #ef4444) 35%, transparent); }
.og-tenant__danger h2 { margin-bottom: .25rem; color: var(--og-destructive, #ef4444); }
.og-tenant__danger h2 svg, .og-tenant__danger h2 i { color: var(--og-destructive, #ef4444); }
.og-tenant__danger p { margin: 0; max-width: 42rem; color: var(--og-muted-foreground, #71717a); font-size: var(--og-text-sm, .875rem); }
@media (max-width: 1100px) { .og-tenant__stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 720px) { .og-tenant__grid, .og-tenant__stats { grid-template-columns: 1fr; } .og-tenant__card { padding: 1rem; } }
</style>

<div class="og-tenant">
  <section class="og-tenant__card og-tenant__head" aria-labelledby="og-tenant-name">
    <div class="og-tenant__avatar" aria-hidden="true"><?php echo $e($initials); ?></div>
    <div class="og-tenant__title">
      <h1 id="og-tenant-name"><?php echo $e($name); ?></h1>
      <div class="og-tenant__meta">
        <span class="og-tenant__chip" title="Organization code"><?php echo $e($tenant['orgCode'] ?? ''); ?></span>
        <?php if (!empty($tenant['tenant_url'])) { ?>
        <a href="<?php echo $e($tenant['tenant_url']); ?>" target="_blank" rel="noopener"><i data-lucide="globe" aria-hidden="true"></i><?php echo $e($tenant['domain'] ?? $tenant['tenant_url']); ?><span class="visually-hidden"> (opens in a new tab)</span></a>
        <?php } ?>
        <span>Tenant ID <?php echo (int) $tenant['orgId']; ?></span>
      </div>
    </div>
    <a href="index.php?r=adm/multitenancy/tenants" class="og-tenant__btn"><i data-lucide="chevron-left" aria-hidden="true"></i>Back to tenants</a>
  </section>

  <section class="og-tenant__stats" aria-label="Tenant summary">
    <div class="og-tenant__card og-tenant__stat"><span class="og-tenant__stat-icon"><i data-lucide="users" aria-hidden="true"></i></span><div><div class="og-tenant__stat-label">Users</div><div class="og-tenant__stat-value"><?php echo $users === null ? '–' : number_format($users); ?></div></div></div>
    <div class="og-tenant__card og-tenant__stat"><span class="og-tenant__stat-icon"><i data-lucide="book-open" aria-hidden="true"></i></span><div><div class="og-tenant__stat-label">Courses</div><div class="og-tenant__stat-value"><?php echo number_format($courses); ?></div></div></div>
    <div class="og-tenant__card og-tenant__stat"><span class="og-tenant__stat-icon"><i data-lucide="activity" aria-hidden="true"></i></span><div><div class="og-tenant__stat-label">Last activity</div><div class="og-tenant__stat-value"><?php echo $e($lastActivity); ?></div></div></div>
    <div class="og-tenant__card og-tenant__stat"><span class="og-tenant__stat-icon"><i data-lucide="calendar" aria-hidden="true"></i></span><div><div class="og-tenant__stat-label">Created</div><div class="og-tenant__stat-value"><?php echo $e($created); ?></div></div></div>
  </section>

  <div class="og-tenant__grid">
    <section class="og-tenant__card" aria-labelledby="og-tenant-admin">
      <h2 id="og-tenant-admin"><i data-lucide="user-cog" aria-hidden="true"></i>Tenant admin</h2>
      <?php if ($admin) { ?>
      <dl class="og-tenant__rows">
        <dt>Name</dt><dd><?php echo $e(trim(($admin['firstname'] ?? '') . ' ' . ($admin['lastname'] ?? ''))); ?></dd>
        <dt>Username</dt><dd><?php echo $e($admin['username'] ?? ''); ?></dd>
        <dt>Email</dt><dd><?php echo !empty($admin['email']) ? '<a href="mailto:' . $e($admin['email']) . '">' . $e($admin['email']) . '</a>' : '–'; ?></dd>
        <dt>User ID</dt><dd><?php echo (int) ($admin['idst'] ?? 0); ?></dd>
      </dl>
      <?php } else { ?>
      <p class="og-tenant__empty">No admin user is linked to this tenant.</p>
      <?php } ?>
    </section>

    <section class="og-tenant__card" aria-labelledby="og-tenant-catalogue">
      <h2 id="og-tenant-catalogue"><i data-lucide="library" aria-hidden="true"></i>Course catalogue</h2>
      <?php if (!empty($tenant['catalogue'])) { ?>
      <dl class="og-tenant__rows">
        <dt>Catalogue</dt><dd><?php echo $e($tenant['catalogue']['name'] ?? ''); ?></dd>
        <dt>Courses</dt><dd><?php echo number_format($courses); ?></dd>
        <dt>Catalogue ID</dt><dd><?php echo (int) ($tenant['catalogue']['idCatalogue'] ?? 0); ?></dd>
      </dl>
      <?php } else { ?>
      <p class="og-tenant__empty">This tenant has no course catalogue yet.</p>
      <?php } ?>
    </section>
  </div>

  <section aria-labelledby="og-tenant-learning">
    <h2 id="og-tenant-learning" class="visually-hidden">Learning activity</h2>
    <div class="og-tenant__stats og-tenant__stats--small">
      <div class="og-tenant__card og-tenant__stat"><span class="og-tenant__stat-icon"><i data-lucide="user-check" aria-hidden="true"></i></span><div><div class="og-tenant__stat-label">Active in last 30 days</div><div class="og-tenant__stat-value"><?php echo $num('active_30d'); ?></div></div></div>
      <div class="og-tenant__card og-tenant__stat"><span class="og-tenant__stat-icon"><i data-lucide="clipboard-list" aria-hidden="true"></i></span><div><div class="og-tenant__stat-label">Enrolments</div><div class="og-tenant__stat-value"><?php echo $num('enrolments'); ?></div></div></div>
      <div class="og-tenant__card og-tenant__stat"><span class="og-tenant__stat-icon"><i data-lucide="circle-check" aria-hidden="true"></i></span><div><div class="og-tenant__stat-label">Completions</div><div class="og-tenant__stat-value"><?php echo $num('completions'); ?> <small class="og-tenant__stat-label">(<?php echo $e($rate); ?>)</small></div></div></div>
      <div class="og-tenant__card og-tenant__stat"><span class="og-tenant__stat-icon"><i data-lucide="award" aria-hidden="true"></i></span><div><div class="og-tenant__stat-label">Certificates issued</div><div class="og-tenant__stat-value"><?php echo $num('certificates'); ?></div></div></div>
    </div>
  </section>

  <div class="og-tenant__grid">
    <section class="og-tenant__card" aria-labelledby="og-tenant-people">
      <h2 id="og-tenant-people"><i data-lucide="shield-check" aria-hidden="true"></i>Administrators (<?php echo count($in['admins'] ?? []); ?>)</h2>
      <?php if (!empty($in['admins'])) { ?>
      <ul class="og-tenant__people">
        <?php foreach ($in['admins'] as $a) { $sa = $a['onegov_permission'] !== 'Administrator'; ?>
        <li><span><?php echo $e(trim($a['firstname'] . ' ' . $a['lastname']) ?: basename((string) $a['userid'])); ?><small><?php echo $e($a['email']); ?></small></span>
          <span class="og-tenant__badge<?php echo $sa ? ' og-tenant__badge--sa' : ''; ?>"><?php echo $e($a['onegov_permission']); ?></span></li>
        <?php } ?>
      </ul>
      <?php } else { ?>
      <p class="og-tenant__empty">No one from this tenant has signed in with an admin role yet.</p>
      <?php } ?>
      <p class="og-tenant__note">Sub-nodes under the tenant's base node: <strong><?php echo $num('sub_nodes'); ?></strong></p>
    </section>

    <section class="og-tenant__card" aria-labelledby="og-tenant-sso">
      <h2 id="og-tenant-sso"><i data-lucide="key-round" aria-hidden="true"></i>1Gov sign-in</h2>
      <dl class="og-tenant__rows">
        <dt>1Gov tenant</dt><dd><?php echo $e($tenant['domain'] ?? '–'); ?></dd>
        <dt>Users linked to 1Gov</dt><dd><?php echo $num('sso_users'); ?><?php echo $users ? ' of ' . number_format($users) : ''; ?></dd>
        <dt>Last 1Gov sign-in</dt><dd><?php echo $e($when($in['last_sso'] ?? null)); ?></dd>
        <?php if (!empty($tenant['tenant_url'])) { ?><dt>Sign-in address</dt><dd><a href="<?php echo $e($tenant['tenant_url']); ?>" target="_blank" rel="noopener"><?php echo $e($tenant['tenant_url']); ?></a></dd><?php } ?>
      </dl>
    </section>
  </div>

  <section class="og-tenant__card" aria-labelledby="og-tenant-audit">
    <h2 id="og-tenant-audit"><i data-lucide="scroll-text" aria-hidden="true"></i>Recent audit events</h2>
    <?php if (!empty($in['audit'])) { ?>
    <div class="og-tenant__table-wrap">
      <table class="og-tenant__table">
        <thead><tr><th scope="col">When</th><th scope="col">User</th><th scope="col">Event</th><th scope="col">Details</th></tr></thead>
        <tbody>
          <?php foreach ($in['audit'] as $ev) { $sev = in_array($ev['severity'], ['warning', 'error'], true) ? $ev['severity'] : 'success'; ?>
          <tr>
            <td><?php echo $e($when($ev['created_at'])); ?></td>
            <td><?php echo $e($who($ev['userid'])); ?></td>
            <td><span class="og-tenant__dot og-tenant__dot--<?php echo $sev; ?>" aria-hidden="true"></span><?php echo $e($ev['action']); ?></td>
            <td><?php echo $e(strip_tags(explode('<br>', (string) $ev['detail'])[0])); ?></td>
          </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } else { ?>
    <p class="og-tenant__empty">No audit events recorded for this tenant yet.</p>
    <?php } ?>
  </section>

  <section class="og-tenant__card og-tenant__danger" aria-labelledby="og-tenant-delete">
    <div>
      <h2 id="og-tenant-delete"><i data-lucide="triangle-alert" aria-hidden="true"></i>Delete tenant</h2>
      <p>Permanently removes <?php echo $e($name); ?>, its <?php echo $users === null ? '' : number_format($users) . ' '; ?>users, its courses and its settings. This cannot be undone, and it is recorded in the audit log.</p>
    </div>
    <form id="deleteTenantForm" method="post" action="index.php?r=adm/multitenancy/delete_tenant">
      <input type="hidden" name="orgId" value="<?php echo (int) $tenant['orgId']; ?>">
      <input type="hidden" name="authentic_request" value="<?php echo $e(\Util::getSignature()); ?>">
      <button type="button" class="og-tenant__btn og-tenant__btn--danger" onclick="confirmDeleteTenant()"><i data-lucide="trash-2" aria-hidden="true"></i>Delete tenant</button>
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
        + '<ul><li>All its users (<?php echo $users === null ? 0 : $users; ?>)</li><li>All its courses and learning objects</li><li>All its settings</li></ul>'
        + '<p class="text-danger mb-0"><strong>This cannot be undone.</strong></p></div>',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Delete tenant',
      cancelButtonText: 'Cancel',
      confirmButtonColor: getComputedStyle(document.documentElement).getPropertyValue('--og-destructive').trim() || '#d33',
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
