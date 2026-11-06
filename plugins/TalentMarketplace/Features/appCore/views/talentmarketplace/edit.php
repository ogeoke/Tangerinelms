<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$v = $vacancy ?: ['id' => 0, 'title' => '', 'description' => '', 'id_fncrole' => 0, 'department_code' => '', 'start_date' => '', 'end_date' => '', 'apply_by' => '', 'places_total' => 1, 'status' => 'draft'];
$isNew = (int)($v['id'] ?? 0) === 0;
$tmTab = 'show';
$message = ['text' => '', 'failed' => false];
echo getContentHeader($isNew ? $t('New vacancy') : $t('Edit vacancy'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=adm/talentmarketplace/show'], ['label' => $isNew ? $t('New vacancy') : $t('Edit vacancy'), 'url' => '#']], $t('A vacancy is for one of the company roles of your company.'));
include __DIR__ . '/_nav.php';

$rows = $requirements;
for ($i = 0; $i < 3; ++$i) {
    $rows[] = ['id_competence' => 0, 'min_score' => null, 'importance' => 'required', 'source' => 'manual'];
}
$competenceOptions = static function (int $selected) use ($competences, $e): string {
    $out = '<option value="">-</option>';
    foreach ($competences as $c) {
        $out .= '<option value="' . (int)$c['id'] . '"' . ((int)$c['id'] === $selected ? ' selected' : '') . '>' . $e($c['name']) . '</option>';
    }

    return $out;
};
?>
<div class="tm-page">
    <?php foreach ($notes as $note): ?>
        <div class="tm-flash <?= $failed ? 'tm-flash--error' : 'tm-flash--ok' ?>" role="status"><?= $e($note) ?></div>
    <?php endforeach; ?>

    <form method="post" action="index.php?r=adm/talentmarketplace/save" class="tm-form">
        <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
        <input type="hidden" name="id" value="<?= (int)($v['id'] ?? 0) ?>">

        <div class="tm-field">
            <label for="tm-title"><?= $e($t('Title')) ?></label>
            <input id="tm-title" type="text" name="title" maxlength="200" required value="<?= $e($v['title']) ?>">
        </div>

        <div class="tm-field">
            <label for="tm-role"><?= $e($t('Company role')) ?></label>
            <?php if (!$roles): ?>
                <p class="tm-note"><?= $e($t('Your company has no company roles yet.')) ?></p>
            <?php endif; ?>
            <select id="tm-role" name="id_fncrole" required>
                <option value=""><?= $e($t('Choose a company role')) ?></option>
                <?php foreach ($roles as $r): ?>
                    <option value="<?= (int)$r['id'] ?>"<?= (int)$v['id_fncrole'] === (int)$r['id'] ? ' selected' : '' ?>><?= $e($r['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="tm-hint">
                <?= $e($t('Only existing company roles can be chosen.')) ?>
                <a href="<?= $e($rolesUrl) ?>"><?= $e($t('Can\'t find the role? Create it in Company Roles first.')) ?></a>
            </p>
            <button type="submit" name="do" value="prefill" class="forma-button forma-button--border" formnovalidate><?= $e($t('Load the requirements of this role')) ?></button>
        </div>

        <div class="tm-field tm-field--wide">
            <label for="tm-description"><?= $e($t('Description')) ?></label>
            <textarea id="tm-description" name="description" rows="10" class="tinymce_simple"><?= $e(\Plugin\TalentMarketplace\Support\Text::rich($v['description'])) ?></textarea>
            <?php if ($aiAvailable): ?>
                <details class="tm-draft">
                    <summary><?= $e($t('Write a draft with AI')) ?></summary>
                    <label for="tm-brief"><?= $e($t('A few lines about the vacancy (no personal data)')) ?></label>
                    <textarea id="tm-brief" name="brief" rows="3" maxlength="1000"></textarea>
                    <button type="submit" name="do" value="draft" class="forma-button forma-button--border" formnovalidate><?= $e($t('Draft it')) ?></button>
                    <p class="tm-hint"><?= $e($t('AI writes a draft and suggests competences. You read and change it before saving.')) ?></p>
                </details>
            <?php endif; ?>
        </div>

        <div class="tm-grid">
            <div class="tm-field">
                <label for="tm-places"><?= $e($t('Places')) ?></label>
                <input id="tm-places" type="number" name="places_total" min="1" max="1000" required value="<?= (int)$v['places_total'] ?>">
            </div>
            <div class="tm-field">
                <label for="tm-dept"><?= $e($t('Department (optional)')) ?></label>
                <input id="tm-dept" type="text" name="department_code" maxlength="50" value="<?= $e($v['department_code']) ?>">
            </div>
            <div class="tm-field">
                <label for="tm-start"><?= $e($t('Expected start date')) ?></label>
                <input id="tm-start" type="date" name="start_date" value="<?= $e($v['start_date']) ?>">
            </div>
            <div class="tm-field">
                <label for="tm-end"><?= $e($t('End date (fixed-term roles)')) ?></label>
                <input id="tm-end" type="date" name="end_date" value="<?= $e($v['end_date']) ?>">
            </div>
            <div class="tm-field">
                <label for="tm-apply"><?= $e($t('Apply by')) ?></label>
                <input id="tm-apply" type="date" name="apply_by" value="<?= $e($v['apply_by']) ?>">
            </div>
        </div>

        <fieldset class="tm-field">
            <legend><?= $e($t('Requirements')) ?></legend>
            <p class="tm-hint"><?= $e($t('A competence, the lowest score that counts (empty = any), and whether it is required or only preferred. Employees who have no information about a competence are not counted as lacking it.')) ?></p>
            <div class="tm-table-wrap"><table class="tm-table tm-requirements" id="tm-requirements">
                <thead><tr><th><?= $e($t('Competence')) ?></th><th><?= $e($t('Minimum score')) ?></th><th><?= $e($t('Importance')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <select name="req_competence[]"><?= $competenceOptions((int)$r['id_competence']) ?></select>
                            <input type="hidden" name="req_source[]" value="<?= $e($r['source']) ?>">
                        </td>
                        <td><input type="number" name="req_min[]" min="0" max="100000" step="any" value="<?= $r['min_score'] === null ? '' : $e($r['min_score']) ?>"></td>
                        <td>
                            <select name="req_importance[]">
                                <option value="required"<?= $r['importance'] === 'required' ? ' selected' : '' ?>><?= $e($t('Required')) ?></option>
                                <option value="preferred"<?= $r['importance'] === 'preferred' ? ' selected' : '' ?>><?= $e($t('Preferred')) ?></option>
                            </select>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <button type="button" class="forma-button forma-button--border" id="tm-add-row"><?= $e($t('Add another requirement')) ?></button>
        </fieldset>

        <div class="tm-form-actions">
            <button type="submit" name="do" value="save" class="forma-button forma-button--active"><?= $e($t('Save')) ?></button>
            <a class="forma-button forma-button--border" href="index.php?r=adm/talentmarketplace/show"><?= $e($t('Back')) ?></a>
        </div>
    </form>
    <?php if (!empty($vacancy) && $vacancy['id'] > 0 && !empty($showRecommended)): ?>
        <?php $panelRoute = 'edit'; include __DIR__ . '/_recommended.php'; ?>
    <?php endif; ?>
</div>
