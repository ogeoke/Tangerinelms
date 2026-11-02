<?php
$isNew = empty($course);
echo getContentHeader($isNew ? 'Add a free course' : 'Edit a free course', [
    ['label' => 'Content Marketplace'],
    ['label' => 'Free course library', 'url' => 'index.php?r=alms/marketplace/library'],
    ['label' => $isNew ? 'New course' : (string) $course['title']],
]);
$tab = 'library';
$e = static function ($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$v = static function (string $k) use ($course): string { return htmlspecialchars((string) ($course[$k] ?? ''), ENT_QUOTES, 'UTF-8'); };
?>
<div id="marketplace" class="mp">
    <?php include __DIR__ . '/_tabs.php'; ?>
    <form method="post" enctype="multipart/form-data" action="index.php?r=alms/marketplace/librarySave" class="mp-panel mp-form">
        <input type="hidden" name="authentic_request" value="<?php echo $e(Util::getSignature()); ?>">
        <?php if (!$isNew) { ?><input type="hidden" name="id" value="<?php echo (int) $course['id']; ?>"><?php } ?>

        <label for="title">Title</label>
        <input type="text" id="title" name="title" class="form-control" maxlength="255" required value="<?php echo $v('title'); ?>">

        <label for="summary">Short description <small>(one or two sentences, shown on the card; at most 500 characters)</small></label>
        <textarea id="summary" name="summary" class="form-control" rows="2" maxlength="500"><?php echo $v('summary'); ?></textarea>

        <label for="description">Description <small>(what the learner will get; a blank line starts a new paragraph)</small></label>
        <textarea id="description" name="description" class="form-control" rows="7"><?php echo $v('description'); ?></textarea>

        <div class="row">
            <div class="col-md-4"><label for="category">Category</label><input type="text" id="category" name="category" class="form-control" maxlength="100" value="<?php echo $v('category'); ?>" placeholder="for example Compliance"></div>
            <div class="col-md-4"><label for="hours">Hours of training</label><input type="number" id="hours" name="hours" class="form-control" min="0" max="999" step="0.5" value="<?php echo $v('hours'); ?>"></div>
            <div class="col-md-4"><label for="language">Language</label><input type="text" id="language" name="language" class="form-control" maxlength="20" value="<?php echo $v('language'); ?>" placeholder="en"></div>
        </div>

        <label for="terms">Terms of use <small>(shown to the client before it adds the course, for example "Free to use inside your organisation")</small></label>
        <textarea id="terms" name="terms" class="form-control" rows="2" maxlength="500"><?php echo $v('terms'); ?></textarea>

        <label for="package"><?php echo $isNew ? 'SCORM package (.zip)' : 'A new SCORM package (.zip) <small>leave empty to keep the one that is there (version ' . (int) $course['version'] . ')</small>'; ?></label>
        <input type="file" id="package" name="package" accept=".zip" <?php echo $isNew ? 'required' : ''; ?>>
        <p class="mp-note">It must be a zip with <code>imsmanifest.xml</code> at its top (the output of the SCORM Builder, Storyline and the like). A new package raises the version.</p>

        <label for="image">Picture <small>(JPG, PNG or GIF, up to 3 MB; shown on the card and in the course catalogue of the client)</small></label>
        <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/gif">

        <div class="mp-actions" style="margin-top:16px">
            <button type="submit" class="forma-button">Save</button>
            <a class="forma-button forma-button-v1" href="index.php?r=alms/marketplace/library">Cancel</a>
        </div>
    </form>
</div>
