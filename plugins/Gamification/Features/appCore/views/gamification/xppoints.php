<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-grid gmf-grid--sidebar">
    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Terminology</h3><p>Change how points are named across every admin and learner screen.</p></div></div>
        <form data-gmf-settings-form>
            <div class="gmf-field-row">
                <div class="gmf-field"><label>Singular name</label><input type="text" name="xp_singular" value="<?= gmf_e($terminology['singular']) ?>"></div>
                <div class="gmf-field"><label>Plural name</label><input type="text" name="xp_plural" value="<?= gmf_e($terminology['plural']) ?>"></div>
                <div class="gmf-field"><label>Symbol (optional)</label><input type="text" name="xp_symbol" value="<?= gmf_e($terminology['symbol']) ?>" placeholder="e.g. $"></div>
            </div>
            <div class="gmf-field"><label>Preset</label>
                <select id="gmf-xp-preset">
                    <option>XP</option><option>Points</option><option>Coins</option><option>Credits</option><option>Stars</option>
                </select>
                <small>Choosing a preset fills the fields above &mdash; you can still edit them freely.</small>
            </div>
            <p><span class="gmf-muted">Live preview:</span> <strong data-gmf-terminology-preview style="font-size:20px;"></strong></p>
            <button class="gmf-btn" type="submit">Save Terminology</button>
        </form>
    </section>
    <aside class="gmf-card">
        <div class="gmf-card__header"><div><h3>Manual Adjustments</h3><p>Award or deduct XP for a specific learner.</p></div></div>
        <p class="gmf-muted" style="font-size:13px;">Manual XP adjustments are made from a learner's own profile so the reason is recorded against their history.</p>
        <a class="gmf-btn gmf-btn--outline gmf-btn--block" href="index.php?r=adm/gamification/learners"><i data-lucide="user-cog" aria-hidden="true"></i> Go to Learners</a>
    </aside>
</div>
<script>
document.getElementById('gmf-xp-preset').addEventListener('change', function () {
    var presets = { XP: ['XP', 'XP', ''], Points: ['Point', 'Points', 'pt'], Coins: ['Coin', 'Coins', ''], Credits: ['Credit', 'Credits', ''], Stars: ['Star', 'Stars', ''] };
    var values = presets[this.value];
    if (!values) return;
    var form = this.closest('form');
    form.querySelector('[name="xp_singular"]').value = values[0];
    form.querySelector('[name="xp_plural"]').value = values[1];
    form.querySelector('[name="xp_symbol"]').value = values[2];
    form.querySelector('[name="xp_plural"]').dispatchEvent(new Event('input'));
});
</script>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
