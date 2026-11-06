<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$val = static function (string $name, string $default) use ($values): string {
    return $values[$name] !== '' ? $values[$name] : $default;
};
$tmTab = 'settings';
echo getContentHeader($t('Settings'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=adm/talentmarketplace/show'], ['label' => $t('Settings'), 'url' => '#']], $t('How the marketplace works in your company.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <?php if (!$profileData): ?>
        <div class="tm-flash tm-flash--error"><?= $e($t('The CV import tables are missing, so the marketplace cannot read skills and career interests.')) ?></div>
    <?php endif; ?>
    <form method="post" action="index.php?r=adm/talentmarketplace/savesettings" class="tm-form">
        <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>

        <div class="tm-field">
            <label for="s-enabled"><?= $e($t('Talent Marketplace')) ?></label>
            <select id="s-enabled" name="talentmarketplace_enabled">
                <option value="on"<?= $val('talentmarketplace_enabled', 'off') === 'on' ? ' selected' : '' ?>><?= $e($t('On: employees can see it')) ?></option>
                <option value="off"<?= $val('talentmarketplace_enabled', 'off') !== 'on' ? ' selected' : '' ?>><?= $e($t('Off')) ?></option>
            </select>
        </div>

        <div class="tm-field">
            <label for="s-ai"><?= $e($t('AI wording of explanations')) ?></label>
            <select id="s-ai" name="talentmarketplace_ai_wording">
                <option value="on"<?= $val('talentmarketplace_ai_wording', 'on') === 'on' ? ' selected' : '' ?>><?= $e($t('On')) ?></option>
                <option value="off"<?= $val('talentmarketplace_ai_wording', 'on') !== 'on' ? ' selected' : '' ?>><?= $e($t('Off: plain explanations only')) ?></option>
            </select>
            <p class="tm-hint">
                <?= $e($aiAvailable ? $t('AI is set up on this platform.') : $t('AI is not available right now (switched off, not set up, or the monthly allowance is used). Explanations are plain text.')) ?>
                <?= $e($t('The AI provider, its monthly allowance and its main switch are managed by the platform administrator, not here.')) ?>
            </p>
        </div>

        <div class="tm-grid">
            <div class="tm-field">
                <label for="s-threshold"><?= $e($t('Level a self-declared skill needs to count (%)')) ?></label>
                <input id="s-threshold" type="number" name="talentmarketplace_self_threshold" min="0" max="100" value="<?= $e($val('talentmarketplace_self_threshold', '60')) ?>">
                <p class="tm-hint"><?= $e($t('Novice 20, beginner 40, intermediate 60, advanced 80, expert 100.')) ?></p>
            </div>
            <div class="tm-field">
                <label for="s-wself"><?= $e($t('Credit of a self-declared skill (% of a verified one)')) ?></label>
                <input id="s-wself" type="number" name="talentmarketplace_weight_self" min="0" max="100" value="<?= $e($val('talentmarketplace_weight_self', '50')) ?>">
            </div>
            <div class="tm-field">
                <label for="s-wunk"><?= $e($t('Credit of an unknown skill in the "could reach" figure (%)')) ?></label>
                <input id="s-wunk" type="number" name="talentmarketplace_weight_unknown" min="0" max="100" value="<?= $e($val('talentmarketplace_weight_unknown', '50')) ?>">
            </div>
            <div class="tm-field">
                <label for="s-rnow"><?= $e($t('Succession: confirmed match from which someone is ready now (%)')) ?></label>
                <input id="s-rnow" type="number" name="talentmarketplace_ready_now" min="0" max="100" value="<?= $e($val('talentmarketplace_ready_now', '80')) ?>">
            </div>
            <div class="tm-field">
                <label for="s-rsoon"><?= $e($t('Succession: confirmed match from which someone is ready in about a year (%)')) ?></label>
                <input id="s-rsoon" type="number" name="talentmarketplace_ready_soon" min="0" max="100" value="<?= $e($val('talentmarketplace_ready_soon', '40')) ?>">
                <p class="tm-hint"><?= $e($t('Below this, someone with some of the skills is listed as needing development.')) ?></p>
            </div>
            <div class="tm-field">
                <label for="s-hour"><?= $e($t('AI explanations an employee may ask for per hour')) ?></label>
                <input id="s-hour" type="number" name="talentmarketplace_explain_per_hour" min="1" max="999" value="<?= $e($val('talentmarketplace_explain_per_hour', '20')) ?>">
            </div>
            <div class="tm-field">
                <label for="s-days"><?= $e($t('Days a stored AI explanation is kept (0 = not kept)')) ?></label>
                <input id="s-days" type="number" name="talentmarketplace_explain_days" min="0" max="365" value="<?= $e($val('talentmarketplace_explain_days', '60')) ?>">
            </div>
        </div>

        <div class="tm-form-actions">
            <button type="submit" class="forma-button forma-button--active"><?= $e($t('Save')) ?></button>
        </div>
    </form>
</div>
