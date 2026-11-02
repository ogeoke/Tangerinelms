<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
// Rewards administration: the create / edit form and the reward catalogue. Everything is validated again on the
// server (RewardCatalogService); images are stored privately and shown through the protected image route.
$val = static function (string $key, $default = '') use ($old, $edit) {
    if ($old !== null && array_key_exists($key, $old)) {
        return $old[$key];
    }
    return $edit !== null && array_key_exists($key, $edit) ? ($edit[$key] ?? $default) : $default;
};
$err = static fn(string $key): string => isset($errors[$key]) ? '<p class="gmf-field-error" role="alert">' . gmf_e($errors[$key]) . '</p>' : '';
$elig = $edit !== null && $edit['eligibility_json'] !== null ? (json_decode((string)$edit['eligibility_json'], true) ?: []) : [];
$minLevel = $old !== null ? ($old['min_level'] ?? '') : ($elig['min_level'] ?? '');
$challengeOnly = $old !== null ? !empty($old['challenge_only']) : ($edit !== null && $edit['points_cost'] === null);
$isActive = $old !== null ? !empty($old['active']) : ($edit === null ? true : (bool)(int)$edit['is_active']);
$autoApprove = $old !== null ? !empty($old['auto_approve']) : ($edit !== null && (int)$edit['auto_approve'] === 1);
$dateOnly = static fn($v): string => $v === null || $v === '' ? '' : substr((string)$v, 0, 10);
$hasImage = $edit !== null && !empty($edit['image_path']);
$imageUrl = $hasImage ? \Plugin\Gamification\Services\RewardImageRoute::reward('adm', (int)$edit['id'], $edit['image_hash']) : '';
$editing = $edit !== null;
?>
<div class="gmf-rw">
<?php if (!empty($flash)): ?>
    <div class="gmf-notice gmf-notice--<?= $flash['type'] === 'error' ? 'error' : 'success' ?>" role="status"><?= gmf_e($flash['message']) ?></div>
<?php endif; ?>

<dialog class="gmf-rw-modal" id="gmf-rw-modal" data-gmf-rw-modal aria-labelledby="gmf-reward-form-title"<?= ($editing || $old !== null || !empty($error)) ? ' data-open="1"' : '' ?>>
    <div class="gmf-rw-modal__box">
        <header class="gmf-rw-modal__head">
            <div><h3 id="gmf-reward-form-title" data-gmf-rw-modal-title><?= $editing ? 'Edit reward' : 'Create a reward' ?></h3>
                <p data-gmf-rw-modal-sub>Configure a reward learners can redeem with points or earn through challenges.</p></div>
            <button type="button" class="gmf-rw-modal__close" data-gmf-rw-modal-close aria-label="Close"><i data-lucide="x" aria-hidden="true"></i></button>
        </header>
        <div class="gmf-rw-modal__body">
            <div class="gmf-notice gmf-notice--error" role="alert" data-gmf-rw-modal-error<?= empty($error) ? ' hidden' : '' ?>><?= gmf_e((string)($error ?? '')) ?></div>
    <form id="gmf-reward-form-el" method="post" action="index.php?r=adm/gamification/rewards" enctype="multipart/form-data" data-gmf-reward-form data-max-bytes="<?= (int)($imageMaxMb * 1048576) ?>" novalidate>
        <input type="hidden" name="authentic_request" value="<?= gmf_e($csrfToken) ?>">
        <input type="hidden" name="op" value="save">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
        <div class="gmf-rw-grid">
            <div class="gmf-rw-col">
                <div class="gmf-field"><label for="gmf-rw-name">Name <span class="gmf-required" aria-hidden="true">*</span></label>
                    <input type="text" id="gmf-rw-name" name="name" maxlength="150" required placeholder="Enter reward name" value="<?= gmf_e($val('name')) ?>" data-gmf-rw-count="gmf-rw-name-count">
                    <span class="gmf-rw-count" id="gmf-rw-name-count" aria-hidden="true">0/150</span><?= $err('name') ?></div>
                <div class="gmf-field"><label for="gmf-rw-desc">Description</label>
                    <textarea id="gmf-rw-desc" name="description" rows="3" maxlength="1000" placeholder="Describe the reward and any important details." data-gmf-rw-count="gmf-rw-desc-count"><?= gmf_e($val('description')) ?></textarea>
                    <span class="gmf-rw-count" id="gmf-rw-desc-count" aria-hidden="true">0/1000</span><?= $err('description') ?></div>
                <div class="gmf-field"><label for="gmf-rw-type">Type <span class="gmf-required" aria-hidden="true">*</span></label>
                    <select id="gmf-rw-type" name="reward_type" data-gmf-reward-type>
                        <?php foreach ($types as $key => $label): ?><option value="<?= gmf_e($key) ?>"<?= $val('reward_type', 'physical') === $key ? ' selected' : '' ?>><?= gmf_e($label) ?></option><?php endforeach; ?>
                    </select><?= $err('reward_type') ?></div>
                <div class="gmf-rw-inline">
                    <div class="gmf-field"><label for="gmf-rw-cost">Points required</label>
                        <input type="number" id="gmf-rw-cost" name="points_cost" min="1" step="1" inputmode="numeric" placeholder="e.g. 50" value="<?= gmf_e($val('points_cost')) ?>" data-gmf-reward-cost><?= $err('points_cost') ?></div>
                    <label class="gmf-rw-check"><input type="checkbox" name="challenge_only" value="1" data-gmf-reward-challenge-only<?= $challengeOnly ? ' checked' : '' ?>><span>Challenge reward only</span>
                        <i data-lucide="info" aria-hidden="true" title="Not redeemable with points; it can only be given as a challenge gift."></i></label>
                </div>
                <div class="gmf-field"><label for="gmf-rw-stock">Stock</label>
                    <input type="number" id="gmf-rw-stock" name="stock_remaining" min="0" step="1" inputmode="numeric" placeholder="e.g. 10" value="<?= gmf_e($val('stock_remaining')) ?>">
                    <small>Leave blank for unlimited.</small><?= $err('stock_remaining') ?></div>
                <div class="gmf-field"><label for="gmf-rw-level">Minimum level</label>
                    <input type="number" id="gmf-rw-level" name="min_level" min="1" step="1" inputmode="numeric" placeholder="e.g. 1" value="<?= gmf_e($minLevel) ?>">
                    <small>Learners below this level can't redeem it.</small><?= $err('min_level') ?></div>
                <div class="gmf-field"><label for="gmf-rw-from">Available from</label>
                    <input type="date" id="gmf-rw-from" name="available_from" value="<?= gmf_e($dateOnly($val('available_from'))) ?>"><?= $err('available_from') ?></div>
            </div>

            <div class="gmf-rw-col">
                <div class="gmf-field gmf-rw-image">
                    <span class="gmf-rw-label" id="gmf-rw-image-label">Image</span>
                    <div class="gmf-rw-image__row">
                        <label class="gmf-rw-drop" for="gmf-rw-image" data-gmf-reward-drop>
                            <i data-lucide="upload" aria-hidden="true"></i>
                            <strong>Click to upload an image</strong>
                            <small>PNG, JPEG or WebP, up to <?= gmf_e((string)$imageMaxMb) ?> MB.</small>
                            <span class="gmf-btn gmf-btn--ghost gmf-btn--sm" aria-hidden="true">Choose file</span>
                        </label>
                        <input type="file" id="gmf-rw-image" name="image" accept="image/png,image/jpeg,image/webp" class="gmf-rw-file" data-gmf-reward-file aria-labelledby="gmf-rw-image-label">
                        <div class="gmf-rw-preview" data-gmf-reward-preview-box<?= $hasImage ? '' : ' hidden' ?>>
                            <img src="<?= gmf_e($imageUrl) ?>" alt="Reward image preview" data-gmf-reward-preview<?= $hasImage ? '' : ' hidden' ?>>
                            <button type="button" class="gmf-rw-preview__remove" data-gmf-reward-clear aria-label="Remove the image"><i data-lucide="trash-2" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <input type="checkbox" name="image_remove" value="1" hidden data-gmf-reward-remove>
                    <p class="gmf-field-error" data-gmf-reward-file-error hidden role="alert"></p>
                    <?= $err('image') ?>
                </div>
                <div class="gmf-field" data-gmf-reward-course hidden><label for="gmf-rw-course">Course <span class="gmf-rw-hint">(required for course type)</span></label>
                    <select id="gmf-rw-course" name="course_id"><option value="">Select a course</option>
                        <?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (string)$val('course_id') === (string)$c['id'] ? ' selected' : '' ?>><?= gmf_e($c['name']) ?></option><?php endforeach; ?>
                    </select><?= $err('course_id') ?></div>
                <div class="gmf-field"><label for="gmf-rw-limit">Limit per learner</label>
                    <input type="number" id="gmf-rw-limit" name="max_per_learner" min="1" step="1" inputmode="numeric" placeholder="e.g. 1" value="<?= gmf_e($val('max_per_learner')) ?>">
                    <small>Leave blank for no limit.</small><?= $err('max_per_learner') ?></div>
                <div class="gmf-field"><label for="gmf-rw-instructions">Collection, delivery or fulfilment instructions</label>
                    <textarea id="gmf-rw-instructions" name="instructions" rows="4" maxlength="1000" placeholder="Enter collection, delivery or fulfilment instructions for learners." data-gmf-rw-count="gmf-rw-instr-count"><?= gmf_e($val('instructions')) ?></textarea>
                    <span class="gmf-rw-count" id="gmf-rw-instr-count" aria-hidden="true">0/1000</span><?= $err('instructions') ?></div>
                <div class="gmf-field"><label for="gmf-rw-until">Available until</label>
                    <input type="date" id="gmf-rw-until" name="available_until" value="<?= gmf_e($dateOnly($val('available_until'))) ?>"><?= $err('available_until') ?></div>
            </div>
        </div>
        <div class="gmf-rw-switches">
            <label class="gmf-rw-check"><input type="checkbox" name="active" value="1"<?= $isActive ? ' checked' : '' ?>><span>Active</span></label>
            <label class="gmf-rw-check" data-gmf-reward-auto hidden><input type="checkbox" name="auto_approve" value="1"<?= $autoApprove ? ' checked' : '' ?>><span>Approve course requests automatically</span></label>
        </div>
    </form>
        </div>
        <footer class="gmf-rw-modal__foot" data-gmf-rw-modal-foot>
            <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-rw-modal-cancel>Cancel</button>
            <button type="submit" class="gmf-btn" form="gmf-reward-form-el" data-gmf-rw-submit><?= $editing ? 'Save changes' : 'Create reward' ?></button>
        </footer>
        <div class="gmf-rw-modal__discard" data-gmf-rw-discard hidden role="alertdialog" aria-label="Discard changes?">
            <strong>Discard your changes?</strong><span>What you entered will be lost.</span>
            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-rw-keep>Keep editing</button>
            <button type="button" class="gmf-btn gmf-btn--sm gmf-btn--danger" data-gmf-rw-discard-yes>Discard</button>
        </div>
    </div>
</dialog>

<section class="gmf-card gmf-rw-card" aria-labelledby="gmf-reward-list-title" data-gmf-rw-catalogue>
    <div class="gmf-rw-head">
        <h3 class="gmf-rw-card__title" id="gmf-reward-list-title">Reward catalogue</h3>
        <button type="button" class="gmf-btn" data-gmf-rw-open="create"><i data-lucide="plus" aria-hidden="true"></i> Add reward</button>
    </div>
    <div class="gmf-rw-toolbar">
        <label class="gmf-search-field gmf-rw-search"><i data-lucide="search" aria-hidden="true"></i>
            <input type="search" placeholder="Search rewards..." aria-label="Search rewards" autocomplete="off" data-gmf-rw-search></label>
        <div class="gmf-rw-filter"><label for="gmf-rw-f-type">Type</label>
            <select id="gmf-rw-f-type" data-gmf-rw-filter="type"><option value="">All types</option>
                <?php foreach ($types as $key => $label): ?><option value="<?= gmf_e($key) ?>"><?= gmf_e($label) ?></option><?php endforeach; ?></select></div>
        <div class="gmf-rw-filter"><label for="gmf-rw-f-status">Status</label>
            <select id="gmf-rw-f-status" data-gmf-rw-filter="status"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option><option value="archived">Archived</option></select></div>
        <div class="gmf-rw-filter"><label for="gmf-rw-f-avail">Availability</label>
            <select id="gmf-rw-f-avail" data-gmf-rw-filter="availability"><option value="">All</option><option value="available">Available now</option><option value="scheduled">Scheduled</option><option value="ended">Ended</option><option value="out_of_stock">Out of stock</option></select></div>
    </div>
    <?php if (!$rewards): ?>
        <?php gmf_empty_state('gift', 'No rewards yet', 'Create your first reward above. Nothing is added for you.'); ?>
    <?php else: ?>
    <div class="gmf-rw-table-wrap">
        <table class="gmf-rw-table" data-gmf-rw-table>
            <thead><tr><th scope="col">Image</th><th scope="col">Name</th><th scope="col">Type</th><th scope="col">Points</th><th scope="col">Stock</th><th scope="col">Limit / learner</th><th scope="col">Status</th><th scope="col"><span class="gmf-sr-only">Actions</span></th></tr></thead>
            <tbody>
            <?php foreach ($rewards as $r): $archived = $r['archived_at'] !== null; $statusKey = strtolower($r['status_label']); ?>
                <tr data-gmf-rw-row data-gmf-rw-config="<?= gmf_e(json_encode($r['config'], JSON_UNESCAPED_UNICODE)) ?>" data-type="<?= gmf_e($r['reward_type']) ?>" data-status="<?= gmf_e($statusKey) ?>" data-availability="<?= gmf_e($r['availability']) ?>" data-search="<?= gmf_e(mb_strtolower($r['name'] . ' ' . (string)$r['description'])) ?>">
                    <td data-label="Image"><?php if ($r['image_url']): ?><img class="gmf-rw-thumb" src="<?= gmf_e($r['image_url']) ?>" alt="" width="40" height="40" loading="lazy"><?php else: ?><span class="gmf-rw-thumb gmf-rw-thumb--empty"><i data-lucide="gift" aria-hidden="true"></i></span><?php endif; ?></td>
                    <td data-label="Name"><strong><?= gmf_e($r['name']) ?></strong><span class="gmf-rw-sub"><?= gmf_e((string)$r['description']) ?></span></td>
                    <td data-label="Type"><?= gmf_e($types[$r['reward_type']] ?? $r['reward_type']) ?></td>
                    <td data-label="Points"><?= $r['points_cost'] === null ? 'Challenge only' : number_format((int)$r['points_cost']) ?></td>
                    <td data-label="Stock"><?= $r['stock_remaining'] === null ? 'Unlimited' : number_format((int)$r['stock_remaining']) ?><?= $r['waiting'] ? '<span class="gmf-rw-sub">' . (int)$r['waiting'] . ' waiting</span>' : '' ?></td>
                    <td data-label="Limit / learner"><?= $r['max_per_learner'] === null ? '&mdash;' : (int)$r['max_per_learner'] ?></td>
                    <td data-label="Status"><span class="gmf-rw-status gmf-rw-status--<?= gmf_e($statusKey) ?>"><?= gmf_e($r['status_label']) ?></span></td>
                    <td data-label="Actions" class="gmf-rw-actions-cell">
                        <?php if ($archived): ?><span class="gmf-muted-ink" title="Archived rewards keep their redemption history">Archived</span>
                        <?php else: ?>
                        <a class="gmf-btn gmf-btn--ghost gmf-btn--sm" href="index.php?r=adm/gamification/rewards&amp;edit=<?= (int)$r['id'] ?>" data-gmf-rw-edit>Edit</a>
                        <details class="gmf-rw-menu" data-gmf-rw-menu>
                            <summary class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" aria-label="More actions for <?= gmf_e($r['name']) ?>"><i data-lucide="ellipsis" aria-hidden="true"></i></summary>
                            <div class="gmf-rw-menu__list" role="menu">
                                <form method="post" action="index.php?r=adm/gamification/rewards"><input type="hidden" name="authentic_request" value="<?= gmf_e($csrfToken) ?>"><input type="hidden" name="op" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="active" value="<?= (int)$r['is_active'] ? '0' : '1' ?>"><button type="submit" role="menuitem"><?= (int)$r['is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
                                <form method="post" action="index.php?r=adm/gamification/rewards" data-gmf-confirm="Archive <?= gmf_e($r['name']) ?>? It disappears from the learner catalogue; existing requests keep their details."><input type="hidden" name="authentic_request" value="<?= gmf_e($csrfToken) ?>"><input type="hidden" name="op" value="archive"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button type="submit" role="menuitem" class="is-danger">Archive</button></form>
                            </div>
                        </details>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-rw-empty hidden><?php gmf_empty_state('search-x', 'No rewards found', 'Try a different search or filter.'); ?></div>
    <div class="gmf-rw-footer">
        <label class="gmf-rw-perpage">Rows per page <select data-gmf-rw-perpage aria-label="Rows per page"><option>10</option><option>25</option><option>50</option></select></label>
        <span data-gmf-rw-count-label aria-live="polite"></span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Rewards pagination" data-gmf-rw-pager></nav>
    </div>
    <?php endif; ?>
</section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
