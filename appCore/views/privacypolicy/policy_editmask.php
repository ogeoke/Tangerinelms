<?php
/** @var int|null $id_policy set when editing */
/** @var string $name */
/** @var int $is_default */
/** @var array $translations lang_code => html */
$h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$editing = isset($id_policy);
$_langs = \Tangerine365\lib\Tangerine365::langManager()->getAllLanguages(true);
$_current = isset($_langs[Lang::get()]) ? Lang::get() : array_key_first($_langs);
$_list = ['label' => Lang::t('_PRIVACYPOLICIES', 'privacypolicies'), 'url' => 'index.php?r=adm/privacypolicy/show'];

echo getContentHeader(
    $editing ? 'Edit privacy policy' : 'New privacy policy',
    [$_list, ['label' => $editing ? (string) ($name ?? '') : 'New']],
    'The text users must accept, in each platform language.'
);
?>
<style>
    .pp-page { max-width: 1100px; }
    .pp-page .pp-card { background: var(--theme-surface, #fff); border: 1px solid var(--theme-border, #e5e7eb); border-radius: 12px; padding: 24px; }
    .pp-page .pp-card + .pp-card { margin-top: 20px; }
    .pp-page .pp-card h2 { font-size: 16px; font-weight: 600; margin: 0 0 4px; }
    .pp-page .pp-card .pp-sub { font-size: 13px; color: var(--theme-muted, #6b7280); margin: 0 0 18px; }
    .pp-page .form-label { font-weight: 600; }
    .pp-page .form-text { font-size: 12px; }
    .pp-page .form-check { flex-wrap: wrap; }
    .pp-page .form-check .form-text { flex-basis: 100%; margin-top: 0; padding-left: 1.75rem; }
    .pp-page .nav-tabs { margin-bottom: 16px; }
    .pp-page .nav-tabs .nav-link { text-transform: capitalize; }
    .pp-page .tox-tinymce { border-radius: 8px; }
    .pp-page .pp-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; }
</style>

<div class="pp-page">
    <?php echo Form::openForm(
        $editing ? 'mod_policy_form' : 'add_policy_form',
        'index.php?r=adm/privacypolicy/' . ($editing ? 'mod_action' : 'add_action'),
        'pp-form',
        'post',
        '',
        ' onsubmit="if (window.tinymce) tinymce.triggerSave();"'
    ); ?>
        <?php if ($editing): ?>
            <input type="hidden" name="id_policy" value="<?php echo (int) $id_policy; ?>">
        <?php endif; ?>

        <div class="pp-card">
            <h2>Details</h2>
            <p class="pp-sub">Only admins see the name. Users see the policy text below.</p>
            <div class="mb-3">
                <label class="form-label" for="policy_name"><?php echo Lang::t('_NAME', 'standard'); ?></label>
                <input class="form-control" type="text" id="policy_name" name="name" maxlength="255" required
                       value="<?php echo $editing ? $h($name ?? '') : ''; ?>" placeholder="e.g. Default Privacy Policy">
            </div>
            <?php if ($editing): ?>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="is_default" name="is_default" value="1"<?php echo !empty($is_default) ? ' checked' : ''; ?>>
                    <label class="form-check-label" for="is_default"><?php echo Lang::t('_SET_AS_DEFAULT', 'standard'); ?></label>
                    <div class="form-text">Makes this the default policy in place of the current one.</div>
                </div>
                <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" id="reset_policy" name="reset_policy" value="1">
                    <label class="form-check-label" for="reset_policy"><?php echo Lang::t('_RESET_POLICY', 'standard'); ?></label>
                    <div class="form-text">Users who already accepted this policy must accept it again at their next login.</div>
                </div>
            <?php endif; ?>
        </div>

        <div class="pp-card">
            <h2>Policy text</h2>
            <p class="pp-sub">Write the policy in each language. Users see the version for their language.</p>
            <?php if (count($_langs) > 1): ?>
                <ul class="nav nav-tabs" role="tablist">
                    <?php foreach ($_langs as $_code => $_data):
                        $_missing = $editing && trim((string) ($translations[$_code] ?? '')) === ''; ?>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link<?php echo $_code === $_current ? ' active' : ''; ?>"
                                    data-bs-toggle="tab" data-bs-target="#langs_tab_<?php echo $h($_code); ?>" role="tab">
                                <?php echo $h($_code); ?><?php echo $_missing ? ' <span class="text-danger" title="No text yet">*</span>' : ''; ?>
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="tab-content">
                <?php foreach ($_langs as $_code => $_data): ?>
                    <div class="tab-pane<?php echo $_code === $_current ? ' show active' : ''; ?>" id="langs_tab_<?php echo $h($_code); ?>" role="tabpanel">
                        <label class="visually-hidden" for="translation_<?php echo $h($_code); ?>">Policy text (<?php echo $h($_code); ?>)</label>
                        <?php echo loadHtmlEditor('', 'translation_' . $_code, 'translation[' . $_code . ']', $editing ? ($translations[$_code] ?? '') : '', false); ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="pp-actions">
            <a class="btn btn-outline-secondary" href="index.php?r=adm/privacypolicy/show"><?php echo Lang::t('_CANCEL', 'standard'); ?></a>
            <button type="submit" class="btn btn-primary"><?php echo $editing ? 'Save changes' : 'Create policy'; ?></button>
        </div>
    <?php echo Form::closeForm(); ?>
</div>
