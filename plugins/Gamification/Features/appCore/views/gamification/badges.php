<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-page__actions" style="justify-content:flex-end;display:flex;margin-bottom:14px;">
    <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-badge"><i data-lucide="plus" aria-hidden="true"></i> Create Badge</button>
</div>
<div class="gmf-filters">
    <input type="search" placeholder="Search badges&hellip;" aria-label="Search badges">
    <select aria-label="Filter by category"><option>All categories</option><option>Onboarding</option><option>Learning</option><option>Engagement</option><option>Consistency</option><option>Special</option></select>
    <select aria-label="Filter by rarity"><option>All rarities</option><option>Common</option><option>Uncommon</option><option>Rare</option><option>Epic</option><option>Legendary</option></select>
</div>
<div class="gmf-grid gmf-grid--4">
    <?php foreach ($badges as $badge): ?>
        <div class="gmf-card" style="padding:16px;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;">
                <span class="gmf-badge-card__icon" style="margin:0 0 8px;"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span>
                <span class="gmf-chip <?= gmf_rarity_class($badge['rarity']) ?>"><?= gmf_e($badge['rarity']) ?></span>
            </div>
            <div class="gmf-badge-card__name"><?= gmf_e($badge['name']) ?></div>
            <p class="gmf-muted" style="font-size:12.5px;margin:2px 0 10px;"><?= gmf_e($badge['description']) ?></p>
            <p style="font-size:12px;margin:0 0 4px;"><strong>Criteria:</strong> <?= gmf_e($badge['criteria']) ?></p>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;">
                <span class="gmf-xp-pill">+<?= (int)$badge['xp_reward'] ?> XP</span>
                <span class="gmf-chip <?= gmf_status_class($badge['status']) ?>"><?= gmf_e($badge['status']) ?></span>
            </div>
            <p class="gmf-muted" style="font-size:11.5px;margin:10px 0 0;"><?= number_format($badge['earned_count']) ?> learners earned this</p>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--block gmf-btn--sm" style="margin-top:10px;" data-gmf-open-modal="gmf-modal-badge">Edit</button>
        </div>
    <?php endforeach; ?>
</div>

<?php gmf_modal_open('gmf-modal-badge', 'Badge', 'No image is uploaded or persisted in this preview.'); ?>
<form data-gmf-demo-form="Badge saved">
    <div class="gmf-field-row">
        <div class="gmf-field"><label>Name</label><input type="text" placeholder="e.g. Mentor of the Month"></div>
        <div class="gmf-field"><label>Icon (Lucide name)</label><input type="text" value="award"></div>
    </div>
    <div class="gmf-field"><label>Description</label><textarea rows="2"></textarea></div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label>Category</label><input type="text" placeholder="e.g. Learning"></div>
        <div class="gmf-field"><label>Rarity</label><select><option>Common</option><option>Uncommon</option><option>Rare</option><option>Epic</option><option>Legendary</option></select></div>
    </div>
    <div class="gmf-field"><label>Criteria (linked rule)</label>
        <select>
            <?php foreach ($badges as $b): ?><option>Awarded via rule matching &ldquo;<?= gmf_e($b['name']) ?>&rdquo;</option><?php endforeach; ?>
            <option selected>Manual award only</option>
        </select>
    </div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label>XP reward</label><input type="number" min="0" step="10" value="100"></div>
        <div class="gmf-field"><label>Maximum times obtainable</label><input type="number" min="1" value="1"></div>
    </div>
    <div class="gmf-field"><label>Badge artwork</label><input type="file" accept="image/*"><small>Upload is a UI preview only &mdash; nothing is stored in Phase 2.</small></div>
    <div class="gmf-toggle-row"><div><strong>Active</strong><span>Badge can be awarded</span></div><label class="gmf-switch"><input type="checkbox" checked><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
        <button class="gmf-btn" type="submit">Save Badge</button>
    </div>
</form>
<?php gmf_modal_close(); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
