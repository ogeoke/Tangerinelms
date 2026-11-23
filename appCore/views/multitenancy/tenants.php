<?php
include_once __DIR__ . '/_ui.php';
if (!isset($tenants) || !is_array($tenants)) { $tenants = []; }
$oneGov = is1Gov(); // 1Gov: no subscriptions or packages
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$since = date('Y-m-d H:i:s', strtotime('-30 days'));
$totalUsers = array_sum(array_map(static fn ($t) => (int) ($t['user_count'] ?? 0), $tenants));
$active30 = count(array_filter($tenants, static fn ($t) => !empty($t['last_activity']) && $t['last_activity'] >= $since));
$subscribed = count(array_filter($tenants, static fn ($t) => !empty($t['package_name']) || !empty($t['is_unmanaged'])));
?>
<input type="hidden" id="tenants_authentic_request" value="<?php echo $e(\Util::getSignature()); ?>" />
<div class="mt">
  <header class="mt-page">
    <div class="mt-page__title">
      <h1>Tenant Management</h1>
      <p>Every organisation on this platform, its users and activity.</p>
    </div>
  </header>

  <section class="mt-stats" aria-label="Summary">
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="building-2" aria-hidden="true"></i></span><div><div class="mt-stat__label">Tenants</div><div class="mt-stat__value"><?php echo number_format(count($tenants)); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="users" aria-hidden="true"></i></span><div><div class="mt-stat__label">Users across tenants</div><div class="mt-stat__value"><?php echo number_format($totalUsers); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="activity" aria-hidden="true"></i></span><div><div class="mt-stat__label">Active in last 30 days</div><div class="mt-stat__value"><?php echo number_format($active30); ?></div></div></div>
    <?php if ($oneGov) { ?>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="moon" aria-hidden="true"></i></span><div><div class="mt-stat__label">Never used</div><div class="mt-stat__value"><?php echo number_format(count(array_filter($tenants, static fn ($t) => empty($t['last_activity'])))); ?></div></div></div>
    <?php } else { ?>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="package-check" aria-hidden="true"></i></span><div><div class="mt-stat__label">With a subscription</div><div class="mt-stat__value"><?php echo number_format($subscribed); ?></div></div></div>
    <?php } ?>
  </section>

  <section class="mt-card mt-card--flush" aria-labelledby="mt-tenants-title">
    <div class="mt-toolbar">
      <h2 id="mt-tenants-title" class="mt-h2" style="margin:0">All tenants</h2>
      <label class="mt-search"><span class="visually-hidden">Search tenants</span><i data-lucide="search" aria-hidden="true"></i>
        <input type="search" class="mt-input" id="mtTenantSearch" placeholder="Search by name, domain or code" autocomplete="off"></label>
    </div>
    <?php if (!$tenants) { ?>
    <div class="mt-card__body"><p class="mt-empty mt-empty--lg"><i data-lucide="building-2" aria-hidden="true"></i>No tenants yet.</p></div>
    <?php } else { ?>
    <div class="mt-table-wrap">
      <table class="mt-table" id="tenantsTable">
        <thead>
          <tr>
            <th scope="col">Tenant</th>
            <th scope="col">Domain</th>
            <?php if (!$oneGov) { ?><th scope="col">Package</th><?php } ?>
            <th scope="col" class="mt-num">Users</th>
            <th scope="col">Created</th>
            <th scope="col">Last activity</th>
            <th scope="col" class="mt-col-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($tenants as $tenant) { $tenantName = UsermanagementAdm::displayName($tenant['title']); ?>
          <tr id="tenant-row-<?php echo (int) $tenant['orgId']; ?>" data-search="<?php echo $e(mb_strtolower($tenantName . ' ' . $tenant['domain'] . ' ' . $tenant['orgCode'] . ' ' . $tenant['orgId'])); ?>">
            <td><a class="mt-strong" href="index.php?r=adm/multitenancy/details&amp;orgId=<?php echo (int) $tenant['orgId']; ?>" style="color:inherit"><?php echo $e($tenantName); ?></a>
              <div class="mt-muted"><?php echo $e($tenant['orgCode']); ?> · ID <?php echo (int) $tenant['orgId']; ?></div></td>
            <td><a href="<?php echo $e($tenant['tenant_url']); ?>" target="_blank" rel="noopener"><?php echo $e($tenant['domain']); ?></a></td>
            <?php if (!$oneGov) { ?>
            <td><?php if (!empty($tenant['is_unmanaged'])) { ?><span class="mt-badge mt-badge--info">Unmanaged</span><?php } elseif (!empty($tenant['package_name'])) { ?><span class="mt-badge mt-badge--success"><?php echo $e($tenant['package_name']); ?></span><?php } else { ?><span class="mt-badge">No subscription</span><?php } ?></td>
            <?php } ?>
            <td class="mt-num"><?php echo number_format((int) $tenant['user_count']); ?></td>
            <td class="mt-nowrap"><?php echo $e(Format::date($tenant['created_at'], 'date')); ?></td>
            <td class="mt-nowrap"><?php echo $tenant['last_activity'] ? $e(Format::date($tenant['last_activity'], 'datetime')) : '<span class="mt-muted">Never</span>'; ?></td>
            <td class="mt-col-actions">
              <div class="mt-actions">
                <a href="index.php?r=adm/multitenancy/details&amp;orgId=<?php echo (int) $tenant['orgId']; ?>" class="mt-icon-btn" title="View details" aria-label="View details of <?php echo $e($tenantName); ?>"><i data-lucide="eye" aria-hidden="true"></i></a>
                <!-- the name travels as data, never inside the onclick JavaScript (a quote in it broke the button) -->
                <button type="button" class="mt-icon-btn mt-icon-btn--danger js-delete-tenant" data-org-id="<?php echo (int) $tenant['orgId']; ?>" data-name="<?php echo $e($tenantName); ?>" title="Delete tenant" aria-label="Delete <?php echo $e($tenantName); ?>"><i data-lucide="trash-2" aria-hidden="true"></i></button>
              </div>
            </td>
          </tr>
        <?php } ?>
          <tr id="mtTenantNoMatch" hidden><td colspan="<?php echo $oneGov ? 6 : 7; ?>"><p class="mt-empty">No tenants match your search.</p></td></tr>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </section>
</div>
<script>
    (function () {
        var box = document.getElementById('mtTenantSearch');
        if (!box) { return; }
        box.addEventListener('input', function () {
            var q = box.value.trim().toLowerCase(), shown = 0;
            document.querySelectorAll('#tenantsTable tbody tr[data-search]').forEach(function (tr) {
                var hit = !q || tr.dataset.search.indexOf(q) !== -1; tr.hidden = !hit; if (hit) { shown++; }
            });
            document.getElementById('mtTenantNoMatch').hidden = shown > 0;
        });
    })();
    // the tenant name goes into dialog HTML: escape it
    function escTenant(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.js-delete-tenant');
        if (b) { confirmDeleteTenant(parseInt(b.dataset.orgId, 10), b.dataset.name); }
    });

    function confirmDeleteTenant(orgId, tenantName) {
        tenantName = escTenant(tenantName);
        Swal.fire({
            title: 'Delete Tenant?',
            html: `<div class="text-left">
               <p>You are about to permanently delete <strong>${tenantName}</strong> and all associated data.</p>
               <p>This includes:</p>
               <ul>
                 <li>All users and their data</li>
                 <li>All courses and learning objects</li>
                 <li>All tenant settings</li>
                 <li>All subscriptions and billing information</li>
               </ul>
               <p class="text-danger"><strong>This action cannot be undone!</strong></p>
               </div>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: getComputedStyle(document.querySelector('.mt')).getPropertyValue('--mt-danger').trim() || '#dc2626',
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'Cancel',
            focusCancel: true,
            reverseButtons: true,
            input: 'text',
            inputLabel: 'Type "DELETE" to confirm:',
            inputPlaceholder: 'DELETE',
            inputValidator: (value) => {
                if (value !== 'DELETE') {
                    return 'You must type DELETE to confirm';
                }
            }
        }).then((result) => {
            if (result.isConfirmed) {
                deleteTenant(orgId, tenantName);
            }
        });
    }

    function deleteTenant(orgId, tenantName) {
        Swal.fire({
            title: 'Deleting Tenant',
            html: `Please wait while we delete <strong>${tenantName}</strong>...`,
            allowOutsideClick: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        const formData = new FormData();
        formData.append('orgId', orgId);
        formData.append('is_ajax', 1);
        formData.append('authentic_request', document.getElementById('tenants_authentic_request').value);

        fetch('index.php?r=adm/multitenancy/delete_tenant', {
            method: 'POST',
            body: formData
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById(`tenant-row-${orgId}`).remove();
                    Swal.fire({
                        title: 'Deleted!',
                        html: `Tenant <strong>${tenantName}</strong> has been deleted.`,
                        icon: 'success',
                        timer: 3000,
                        timerProgressBar: true,
                        customClass: {
                            confirmButton: 'forma-button'
                        },
                        buttonsStyling: false
                    });
                } else {
                    Swal.fire({
                        title: 'Error!',
                        text: data.message || 'Failed to delete tenant',
                        icon: 'error',
                        customClass: {
                            confirmButton: 'forma-button'
                        },
                        buttonsStyling: false
                    });
                }
            })
            .catch(error => {
                Swal.fire({
                    title: 'Error!',
                    text: 'An error occurred while deleting the tenant',
                    icon: 'error',
                    customClass: {
                        confirmButton: 'forma-button'
                    },
                    buttonsStyling: false
                });
            });
    }
    if (window.lucide) { window.lucide.createIcons(); }
</script>
