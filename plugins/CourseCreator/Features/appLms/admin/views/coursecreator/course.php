<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$c = $draft['content'];
$counts = \Plugin\CourseCreator\Draft\CourseDraft::counts($c);
?>
<h1>Draft course: <?= $e($c['title']) ?></h1>
<hr>

<div class="std_block">
    <p><strong>This is a draft written by an AI. It can be wrong.</strong> Change anything you like: titles, descriptions, lesson text. Remove what you do not want, add what is missing. Nothing exists in the LMS until you click <em>Create the course</em>, and then it is created closed, in preparation status, so learners cannot see it. You can go on editing it afterwards in the course administration.</p>
    <p>
        <?= (int)$counts['modules'] ?> modules, <?= (int)$counts['lessons'] ?> lessons, <?= (int)$counts['written'] ?> with text.
        <?php if (!empty($draft['sources']['pasted'])) { ?>
            Following the material you pasted.
        <?php } else { ?>
            <strong>No source material:</strong> the AI writes from general knowledge, so check the facts.
        <?php } ?>
        Lessons without text are created with a note that they are not written yet.<?php if (!empty($counts['images'])) { ?> <?= (int)$counts['images'] ?> with a picture.<?php } ?>
    </p>

    <form method="post" action="index.php?r=alms/coursecreator/savecourse" id="cc-courseform" enctype="multipart/form-data"<?= \Plugin\AiCore\Support\Settings::streamingEnabled() ? ' data-stream="1"' : '' ?>>
        <input type="hidden" name="token" value="<?= $e($token) ?>">
        <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
        <?php /* the first submit button is what the Enter key presses: make it a plain Save, never a call to the AI */ ?>
        <button type="submit" style="position:absolute;left:-9999px" tabindex="-1" aria-hidden="true">Save</button>

        <h3>The course</h3>
        <p><label for="cc-title"><strong>Title</strong></label>
            <input type="text" name="title" id="cc-title" class="form-control" maxlength="120" value="<?= $e($c['title']) ?>"></p>
        <p><label for="cc-description"><strong>Description</strong> (shown in the course catalogue; blank line between paragraphs)</label>
            <textarea name="description" id="cc-description" rows="6" class="form-control" maxlength="1500"><?= $e($c['description']) ?></textarea></p>
        <p><label for="cc-objectives"><strong>Learning objectives</strong> (one per line)</label>
            <textarea name="objectives" id="cc-objectives" rows="5" class="form-control"><?= $e(implode("\n", $c['objectives'])) ?></textarea></p>

        <h3>Modules and lessons</h3>
        <p><small>In a lesson, a line that starts with <code>## </code> is a heading, a line that starts with <code>- </code> is a list item, and <code>**word**</code> is bold. Tick <em>Remove</em> and save to take a module or lesson out. To add a lesson, type its title in an empty box of the module and save.</small></p>

        <?php foreach ($c['modules'] as $mi => $module) { ?>
            <fieldset style="border:1px solid #ccc;padding:12px 16px;margin-bottom:18px">
                <legend style="width:auto;font-size:16px;padding:0 6px">Module <?= $mi + 1 ?></legend>
                <p>
                    <input type="text" name="modules[<?= $mi ?>][title]" class="form-control" maxlength="120" value="<?= $e($module['title']) ?>" style="width:70%;display:inline-block" aria-label="Module <?= $mi + 1 ?> title">
                    <label style="margin-left:12px"><input type="checkbox" name="modules[<?= $mi ?>][remove]" value="1"> Remove this module</label>
                </p>
                <?php foreach ($module['lessons'] as $li => $lesson) { ?>
                    <div id="l<?= $mi ?>-<?= $li ?>" style="border-top:1px solid #eee;padding-top:10px;margin-top:10px">
                        <p>
                            <strong><?= $mi + 1 ?>.<?= $li + 1 ?></strong>
                            <input type="text" name="modules[<?= $mi ?>][lessons][<?= $li ?>][title]" class="form-control" maxlength="120" value="<?= $e($lesson['title']) ?>" style="width:65%;display:inline-block" aria-label="Lesson <?= $mi + 1 ?>.<?= $li + 1 ?> title">
                            <label style="margin-left:12px"><input type="checkbox" name="modules[<?= $mi ?>][lessons][<?= $li ?>][remove]" value="1"> Remove</label>
                        </p>
                        <p><input type="text" name="modules[<?= $mi ?>][lessons][<?= $li ?>][summary]" class="form-control" maxlength="300" value="<?= $e($lesson['summary']) ?>" placeholder="What this lesson teaches (in one sentence)" aria-label="Summary of lesson <?= $mi + 1 ?>.<?= $li + 1 ?>"></p>
                        <p><textarea name="modules[<?= $mi ?>][lessons][<?= $li ?>][body]" rows="<?= $lesson['body'] === '' ? 3 : 12 ?>" class="form-control" aria-label="Text of lesson <?= $mi + 1 ?>.<?= $li + 1 ?>" placeholder="The text of the lesson. Write it yourself, or let the AI write it."><?= $e($lesson['body']) ?></textarea></p>
                        <?php $image = $lesson['image'] ?? null; $slot = $mi . '-' . $li; ?>
                        <div style="background:#f7f7f7;border:1px solid #e3e3e3;padding:10px 12px;margin-bottom:10px">
                            <strong>Picture for this lesson</strong>
                            <?php if ($image) { ?>
                                <input type="hidden" name="modules[<?= $mi ?>][lessons][<?= $li ?>][image_key]" value="<?= $e($image['key']) ?>">
                                <input type="hidden" name="modules[<?= $mi ?>][lessons][<?= $li ?>][image_source]" value="<?= $e($image['source']) ?>">
                                <p><img src="index.php?r=alms/coursecreator/image&amp;id=<?= (int)$draft['id'] ?>&amp;k=<?= $e($image['key']) ?>" alt="<?= $e($image['alt']) ?>" style="max-width:320px;height:auto;border:1px solid #ccc;display:block">
                                    <small><?= $image['source'] === 'ai' ? 'Made by AI. AI pictures can be wrong or odd: look at it before you use it.' : 'Uploaded by you.' ?></small></p>
                                <p><label>What a person who cannot see it reads (alt text)<br>
                                    <input type="text" name="modules[<?= $mi ?>][lessons][<?= $li ?>][image_alt]" class="form-control" maxlength="300" value="<?= $e($image['alt']) ?>"></label></p>
                            <?php } else { ?>
                                <p><small>No picture yet. The lesson is made without one unless you add one.</small></p>
                            <?php } ?>
                            <?php if (!empty($images)) { ?>
                                <p><label>What the AI picture should show<br>
                                    <input type="text" name="modules[<?= $mi ?>][lessons][<?= $li ?>][image_subject]" class="form-control" maxlength="300" value="<?= $e($image['subject'] ?? '') ?>" placeholder="<?= $e(\Plugin\CourseCreator\Image\ImagePrompt::suggest($lesson['title'], (string)$lesson['summary'])) ?>"></label>
                                    <small>Leave it empty to use the lesson summary. Only this and the lesson title are sent to the picture service, not the lesson text. The AI is told to put no text or real people in the picture.</small></p>
                                <button type="submit" name="image_make" value="<?= $slot ?>" class="btn btn-default btn-sm" onclick="this.textContent='Making the picture, this takes up to a minute...';"><?= $image ? 'Make another picture with AI (replaces this one)' : 'Make a picture with AI' ?></button>
                            <?php } else { ?>
                                <p><small>AI pictures are not available (no picture key is set in AI Core). You can still upload your own.</small></p>
                            <?php } ?>
                            <p style="margin-top:8px"><label>Or use your own (PNG, JPEG or WebP)
                                <input type="file" name="image_file[<?= $slot ?>]" accept="image/png,image/jpeg,image/webp"></label>
                                <button type="submit" name="image_upload" value="<?= $slot ?>" class="btn btn-default btn-sm">Use this file</button>
                                <?php if ($image) { ?>
                                    <button type="submit" name="image_remove" value="<?= $slot ?>" class="btn btn-link btn-sm">Remove the picture</button>
                                <?php } ?>
                            </p>
                        </div>
                        <p><button type="submit" name="write" value="<?= $mi ?>-<?= $li ?>" class="btn btn-default btn-sm"><?= $lesson['body'] === '' ? 'Write this lesson with AI' : 'Write it again with AI (replaces the text above)' ?></button></p>
                    </div>
                <?php } ?>
                <p style="margin-top:12px"><small>Add lessons to this module:</small><br>
                    <?php for ($n = 0; $n < 2; ++$n) { ?>
                        <input type="text" name="modules[<?= $mi ?>][new_lessons][]" class="form-control" maxlength="120" placeholder="Title of a new lesson" style="width:50%;display:inline-block;margin-bottom:4px" aria-label="New lesson title">
                    <?php } ?>
                </p>
            </fieldset>
        <?php } ?>

        <p><label for="cc-newmodule"><strong>Add a module</strong></label>
            <input type="text" name="new_module_title" id="cc-newmodule" class="form-control" maxlength="120" placeholder="Title of a new module (add its lessons after saving)" style="width:50%"></p>

        <hr>
        <p>
            <button type="submit" class="btn btn-default">Save my changes</button>
            <button type="submit" name="create" value="1" class="btn btn-primary" onclick="return confirm('Create this course now? It is made closed, in preparation status, and you can keep editing it in the course administration.');">Create the course</button>
        </p>
        <p><small>Saving keeps your edits in this draft. Writing a lesson with AI saves your other edits first.</small></p>
        <?php if (!empty($scorm)) { ?>
            <p>
                <label>SCORM version
                    <select name="scorm_version" class="form-control" style="width:auto;display:inline-block">
                        <option value="1.2">SCORM 1.2</option>
                        <option value="2004">SCORM 2004</option>
                    </select>
                </label>
                <button type="submit" name="export" value="1" class="btn btn-default">Export as a SCORM package</button>
                <small>Makes a SCORM package of the lessons that have text, with your edits, for download or to add to a course. Nothing is created in the LMS. The pictures are not in this package; they are added when you create the course.</small>
            </p>
        <?php } ?>
    </form>

    <p>
        <a href="index.php?r=alms/coursecreator/show">&laquo; Back</a>
        &middot; <a href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>">Download as text</a>
    </p>
    <form method="post" action="index.php?r=alms/coursecreator/discard" onsubmit="return confirm('Discard this draft? The text is deleted from the draft.');">
        <input type="hidden" name="token" value="<?= $e($token) ?>">
        <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
        <button type="submit" class="btn btn-link">Discard this draft</button>
    </form>
</div>
<script src="<?= $e(\FormaLms\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator-stream.js?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator-stream.js') ?>" defer></script>
