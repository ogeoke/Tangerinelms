<?php
/** @var string $lang language being edited */
/** @var string[] $languages */
/** @var array $data current field values */
/** @var string $imageUrl */
/** @var bool $isSaved false while the language still uses the home web page */
/** @var bool $canEdit */
/** @var string[] $errors */
/** @var string $notice */
require_once _base_ . '/lib/lib.editor.php';

$h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$v = static fn (string $field) => $h($data[$field] ?? '');
$disabled = $canEdit ? '' : ' disabled';

echo getContentHeader(
    'Welcome Page',
    [['label' => 'Contents'], ['label' => 'Welcome Page']],
    'What learners see on their Welcome tab.'
);
?>
<style>
    .wp-page { max-width: 1100px; }
    .wp-page .wp-card { background: var(--theme-surface, #fff); border: 1px solid var(--theme-border, #e5e7eb); border-radius: 12px; padding: 24px; }
    .wp-page .wp-card + .wp-card { margin-top: 20px; }
    .wp-page .wp-card h2 { font-size: 16px; font-weight: 600; margin: 0 0 4px; }
    .wp-page .wp-card .wp-sub { font-size: 13px; color: var(--theme-muted, #6b7280); margin: 0 0 18px; }
    .wp-page .form-label { font-weight: 600; }
    .wp-page .form-text { font-size: 12px; }
    .wp-page .wp-image { aspect-ratio: 1 / 1; border-radius: 10px; background: var(--theme-surface-muted, #f3f4f6) center / cover no-repeat; display: flex; align-items: center; justify-content: center; color: var(--theme-muted, #9ca3af); border: 1px dashed var(--theme-border, #d1d5db); }
    .wp-page .wp-image.has-image { border-style: solid; }
    .wp-page .wp-lang { display: flex; gap: 10px; align-items: center; margin-bottom: 20px; }
    .wp-page .wp-lang select { width: auto; min-width: 180px; }
    .wp-page .wp-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; }
    .wp-page .tox-tinymce { border-radius: 8px; }
</style>

<div class="wp-page">
    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach ($errors as $error) {
                echo '<div>' . $h($error) . '</div>';
            } ?>
        </div>
    <?php endif; ?>
    <?php if ($notice !== ''): ?>
        <div class="alert alert-success" role="status"><?php echo $h($notice); ?></div>
    <?php endif; ?>
    <?php if (!$isSaved): ?>
        <div class="alert alert-info" role="note">
            This language has no Welcome Page content yet, so learners still see the home web page.
            The form below is prefilled from that page: review it, then save to switch learners to this layout.
        </div>
    <?php endif; ?>

    <?php if (count($languages) > 1): ?>
        <form class="wp-lang" method="get" action="index.php">
            <input type="hidden" name="r" value="adm/welcomepage/show">
            <label class="form-label mb-0" for="wp-lang">Language</label>
            <select class="form-control form-select" id="wp-lang" name="lang" onchange="this.form.submit()">
                <?php foreach ($languages as $code): ?>
                    <option value="<?php echo $h($code); ?>"<?php echo $code === $lang ? ' selected' : ''; ?>><?php echo $h(ucfirst($code)); ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php endif; ?>

    <?php echo Form::openForm('welcome_form', 'index.php?r=adm/welcomepage/save', 'wp-form', 'post', 'multipart/form-data'); ?>
    <input type="hidden" name="lang" value="<?php echo $h($lang); ?>">

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="wp-card">
                <h2>Image</h2>
                <p class="wp-sub">Shown beside the text, and above it on phones. A square photo works best.</p>
                <div class="wp-image<?php echo $imageUrl !== '' ? ' has-image' : ''; ?>" id="wp-image-preview"
                     <?php echo $imageUrl !== '' ? 'style="background-image:url(\'' . $h($imageUrl) . '\')"' : ''; ?>>
                    <?php echo $imageUrl === '' ? '<i data-lucide="image" aria-hidden="true"></i>' : ''; ?>
                </div>
                <div class="mt-3">
                    <label class="form-label" for="wp-image-file"><?php echo $imageUrl !== '' ? 'Replace image' : 'Upload image'; ?></label>
                    <input class="form-control" type="file" id="wp-image-file" name="image_file" accept="image/png,image/jpeg,image/webp,image/gif"<?php echo $disabled; ?>>
                    <div class="form-text">PNG, JPG, WebP or GIF.</div>
                </div>
                <?php if ($imageUrl !== ''): ?>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="wp-remove-image" name="remove_image" value="1"<?php echo $disabled; ?>>
                        <label class="form-check-label" for="wp-remove-image">Remove the image</label>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="wp-card">
                <h2>Text</h2>
                <p class="wp-sub">The layout, fonts and colours come from the platform theme.</p>

                <div class="mb-3">
                    <label class="form-label" for="wp-heading">Heading</label>
                    <input class="form-control" type="text" id="wp-heading" name="heading" maxlength="255" value="<?php echo $v('heading'); ?>" placeholder="e.g. Welcome to the Learning Portal"<?php echo $disabled; ?>>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="wp-greeting">Greeting <span class="text-muted fw-normal">(optional)</span></label>
                    <input class="form-control" type="text" id="wp-greeting" name="greeting" maxlength="255" value="<?php echo $v('greeting'); ?>" placeholder="e.g. Dear Valued Colleague,"<?php echo $disabled; ?>>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="wp-body">Message</label>
                    <?php echo loadHtmlEditor('welcome_form', 'wp-body', 'body', (string) ($data['body'] ?? ''), false, false, true); ?>
                    <div class="form-text">Paragraphs, bold, italic, lists and links are kept. Other formatting and pasted images are removed on save.</div>
                </div>
                <div class="mb-0">
                    <label class="form-label" for="wp-signoff">Sign-off <span class="text-muted fw-normal">(optional)</span></label>
                    <input class="form-control" type="text" id="wp-signoff" name="signoff" maxlength="255" value="<?php echo $v('signoff'); ?>" placeholder="e.g. Welcome aboard and happy learning!"<?php echo $disabled; ?>>
                </div>
            </div>

            <div class="wp-card">
                <h2>Buttons <span class="text-muted fw-normal">(optional)</span></h2>
                <p class="wp-sub">Up to two links under the message. The first is shown as the main button.</p>
                <?php foreach ([1 => 'e.g. Browse courses', 2 => 'e.g. My courses'] as $n => $hint): ?>
                    <div class="row g-2<?php echo $n === 1 ? ' mb-3' : ''; ?>">
                        <div class="col-md-5">
                            <label class="form-label" for="wp-b<?php echo $n; ?>-label">Button <?php echo $n; ?> label</label>
                            <input class="form-control" type="text" id="wp-b<?php echo $n; ?>-label" name="button<?php echo $n; ?>_label" maxlength="100" value="<?php echo $v("button{$n}_label"); ?>" placeholder="<?php echo $hint; ?>"<?php echo $disabled; ?>>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="wp-b<?php echo $n; ?>-url">Link</label>
                            <input class="form-control" type="text" id="wp-b<?php echo $n; ?>-url" name="button<?php echo $n; ?>_url" maxlength="500" value="<?php echo $v("button{$n}_url"); ?>" placeholder="index.php?r=lms/catalog/show or https://…"<?php echo $disabled; ?>>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($canEdit): ?>
                <div class="wp-actions">
                    <a class="btn btn-outline-secondary" href="../appLms/index.php?r=lms/home/welcome" target="_blank" rel="noopener">View learner page</a>
                    <button type="submit" class="btn btn-primary">Save welcome page</button>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php echo Form::closeForm(); ?>
</div>
<script>
    (function () {
        var input = document.getElementById('wp-image-file');
        var preview = document.getElementById('wp-image-preview');
        if (!input || !preview) return;
        input.addEventListener('change', function () {
            var file = input.files && input.files[0];
            if (!file) return;
            preview.style.backgroundImage = 'url(' + URL.createObjectURL(file) + ')';
            preview.classList.add('has-image');
            preview.innerHTML = '';
        });
    })();
</script>
