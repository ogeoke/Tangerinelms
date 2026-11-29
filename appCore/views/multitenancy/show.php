<?php
/* Subscription Packages, base Super Admin: the package catalogue and the Course Library add-on. */
include_once __DIR__ . '/_ui.php';
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$packages = is_array($packages ?? null) ? $packages : [];
$limit = static fn ($v) => (int) $v === -1 ? 'Unlimited' : number_format((int) $v);
$activeCount = count(array_filter($packages, static fn ($p) => !empty($p['is_active'])));
$lib = $courseLibrary ?? [];
?>
<div class="mt">
  <?php echo getContentHeader('Subscription packages', [['label' => 'Subscriptions'], ['label' => 'Subscription Packages']], 'The plans tenants can subscribe to, their limits and prices.', [
    ['label' => 'Course library', 'type' => 'button', 'class' => 'mt-btn', 'icon' => '<i data-lucide="book-open" aria-hidden="true"></i>', 'attributes' => ['type' => 'button', 'data-bs-toggle' => 'modal', 'data-bs-target' => '#courseLibraryModal']],
    ['label' => 'New package', 'url' => 'index.php?r=adm/multitenancy/create_package', 'class' => 'mt-btn mt-btn--primary', 'icon' => '<i data-lucide="plus" aria-hidden="true"></i>'],
]); ?>

  <section class="mt-stats" aria-label="Summary">
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="package" aria-hidden="true"></i></span><div><div class="mt-stat__label">Packages</div><div class="mt-stat__value"><?php echo count($packages); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="circle-check" aria-hidden="true"></i></span><div><div class="mt-stat__label">Active</div><div class="mt-stat__value"><?php echo $activeCount; ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="circle-pause" aria-hidden="true"></i></span><div><div class="mt-stat__label">Inactive</div><div class="mt-stat__value"><?php echo count($packages) - $activeCount; ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="library" aria-hidden="true"></i></span><div><div class="mt-stat__label">Course library</div><div class="mt-stat__value"><?php echo !empty($lib['active']) ? $e($model->formatCurrency($lib['price'] ?? 0)) : 'Off'; ?></div></div></div>
  </section>

  <section class="mt-card mt-card--flush" aria-labelledby="mt-packages-title">
    <div class="mt-card__head"><h2 id="mt-packages-title"><i data-lucide="layers" aria-hidden="true"></i>All packages</h2></div>
    <?php if (!$packages) { ?>
    <div class="mt-card__body"><div class="mt-empty mt-empty--lg"><i data-lucide="package" aria-hidden="true"></i>No packages yet.<a href="index.php?r=adm/multitenancy/create_package" class="mt-btn mt-btn--primary"><i data-lucide="plus" aria-hidden="true"></i>Create the first package</a></div></div>
    <?php } else { ?>
    <div class="mt-table-wrap">
      <table class="mt-table">
        <thead>
          <tr>
            <th scope="col">Package</th>
            <th scope="col" class="mt-num">Monthly price</th>
            <th scope="col" class="mt-num">Annual discount</th>
            <th scope="col" class="mt-num">Users</th>
            <th scope="col" class="mt-num">Admins</th>
            <th scope="col" class="mt-num">Courses</th>
            <th scope="col">Status</th>
            <th scope="col" class="mt-col-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($packages as $package) { ?>
          <tr>
            <td><span class="mt-strong"><?php echo $e($package['name']); ?></span>
              <?php if (!empty($package['is_trial'])) { ?> <span class="mt-badge mt-badge--info">Trial</span><?php } ?></td>
            <td class="mt-num"><?php echo ($package['hide_price'] || empty($package['monthly_price'])) ? '<span class="mt-muted">–</span>' : $e($model->formatCurrency($package['monthly_price'])); ?></td>
            <td class="mt-num"><?php echo empty($package['annual_discount']) ? '<span class="mt-muted">–</span>' : $e(rtrim(rtrim(number_format($package['annual_discount'], 2), '0'), '.')) . '%'; ?></td>
            <td class="mt-num"><?php echo $limit($package['active_users_limit']); ?></td>
            <td class="mt-num"><?php echo $limit($package['admin_accounts_limit']); ?></td>
            <td class="mt-num"><?php echo $limit($package['course_limit']); ?></td>
            <td><?php echo $package['is_active'] ? '<span class="mt-badge mt-badge--success">Active</span>' : '<span class="mt-badge">Inactive</span>'; ?></td>
            <td class="mt-col-actions">
              <div class="mt-actions">
                <a href="index.php?r=adm/multitenancy/edit_package&amp;id=<?php echo (int) $package['id']; ?>" class="mt-icon-btn" title="Edit package" aria-label="Edit <?php echo $e($package['name']); ?>"><i data-lucide="pencil" aria-hidden="true"></i></a>
                <?php if (!$package['is_trial']) { ?>
                <a href="index.php?r=adm/multitenancy/delete_package&amp;id=<?php echo (int) $package['id']; ?>" class="mt-icon-btn mt-icon-btn--danger js-delete-package" data-name="<?php echo $e($package['name']); ?>" title="Delete package" aria-label="Delete <?php echo $e($package['name']); ?>"><i data-lucide="trash-2" aria-hidden="true"></i></a>
                <?php } ?>
              </div>
            </td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </section>
</div>

<!-- Course Library Modal -->
<div class="modal fade" id="courseLibraryModal" tabindex="-1" aria-labelledby="courseLibraryModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content mt" style="display:block;gap:0;border:0;border-radius:14px;overflow:hidden">
      <div class="mt-card__head">
        <div>
          <h2 id="courseLibraryModalLabel"><i data-lucide="book-open" aria-hidden="true"></i>Course library</h2>
          <p class="mt-sub">An add-on tenants can buy for access to the shared course library.</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <?php echo Form::openForm('course_library_form', 'index.php?r=adm/multitenancy/save_course_library', false, false); ?>
        <div class="mt-card__body mt-form">
          <div class="mt-form-grid">
            <div class="mt-field">
              <label for="courseLibraryPrice">Price</label>
              <input type="number" class="mt-input" id="courseLibraryPrice" name="price" min="0" step="0.01" value="<?php echo $e($lib['price'] ?? '0'); ?>" required>
            </div>
            <div class="mt-field">
              <label for="courseLibraryCourseCount">Number of courses</label>
              <input type="number" class="mt-input" id="courseLibraryCourseCount" name="course_count" min="0" value="<?php echo $e($lib['course_count'] ?? '1000'); ?>" required>
            </div>
          </div>
          <div class="mt-field">
            <label for="courseLibraryDescription">Description</label>
            <textarea class="mt-input" id="courseLibraryDescription" name="description" rows="4" maxlength="500"><?php echo $e($lib['description'] ?? ''); ?></textarea>
            <p class="mt-hint">Up to 500 characters. Shown to tenants on their packages page.</p>
          </div>
          <input type="hidden" name="active" value="0">
          <label class="mt-toggle" for="courseLibraryActive">
            <span class="mt-toggle__text">Active<small>Tenants can buy the course library</small></span>
            <input type="checkbox" class="mt-switch" id="courseLibraryActive" name="active" value="1"<?php echo !empty($lib['active']) ? ' checked' : ''; ?>>
          </label>
        </div>
        <div class="mt-card__head" style="border-top:1px solid var(--mt-border);border-bottom:0;justify-content:flex-end">
          <button type="button" class="mt-btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="mt-btn mt-btn--primary"><i data-lucide="save" aria-hidden="true"></i>Save</button>
        </div>
      <?php echo Form::closeForm(); ?>
    </div>
  </div>
</div>

<script>
  document.addEventListener('click', function (e) {
    var a = e.target.closest('.js-delete-package');
    if (!a) { return; }
    e.preventDefault();
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };
    var go = function () { window.location.href = a.href; };
    if (!window.Swal) { if (confirm('Delete this package?')) { go(); } return; }
    Swal.fire({
      title: 'Delete package?',
      html: 'Delete <strong>' + esc(a.dataset.name) + '</strong>? Tenants can no longer subscribe to it.',
      icon: 'warning', showCancelButton: true, focusCancel: true, reverseButtons: true,
      confirmButtonText: 'Delete package',
      confirmButtonColor: getComputedStyle(document.querySelector('.mt')).getPropertyValue('--mt-danger').trim() || '#dc2626'
    }).then(function (r) { if (r.isConfirmed) { go(); } });
  });
  if (window.lucide) { window.lucide.createIcons(); }
</script>
