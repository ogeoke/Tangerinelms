<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'coursecreator');
};
$ta = static function (string $s) use ($tr): string {
    return htmlspecialchars($tr($s), ENT_QUOTES, 'UTF-8');
};
$trjs = static function (string $s) use ($tr): string {
    return htmlspecialchars(json_encode($tr($s), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');   // a text for an onclick="..." attribute
};
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$c = $draft['content'];
$images = $images ?? false;
$maxImages = $maxImages ?? 10;
$maxFiles = $maxFiles ?? 5;
$maxFileMb = $maxFileMb ?? 10;
$counts = \Plugin\CourseCreator\Draft\CourseDraft::counts($c);
echo getContentHeader($tr('Draft course: {title}', ['{title}' => $e($c['title'])]), [
    ['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=alms/course/show'],
    ['label' => $tr('Plan a new course with AI'), 'url' => 'index.php?r=alms/coursecreator/show'],
]);
?>
<link rel="stylesheet" href="<?= $e(\FormaLms\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator.css') ?>">
<div class="std_block cc-page">
    <p><strong><?= $tr('This is a draft written by an AI. It can be wrong.') ?></strong> <?= $tr('Change anything you like: titles, descriptions, lesson text. Remove what you do not want, add what is missing. Nothing exists in the LMS until you click') ?> <em><?= $tr('Create the course') ?></em><?= $tr(', and then it is created closed, in preparation status, so learners cannot see it. You can go on editing it afterwards in the course administration.') ?></p>
    <p>
        <?= $tr('{modules} modules, {lessons} lessons, {written} with text.', ['{modules}' => (int)$counts['modules'], '{lessons}' => (int)$counts['lessons'], '{written}' => (int)$counts['written']]) ?>
        <?php if (!empty($draft['sources']['pasted'])) { ?>
            <?= $tr('Following the material you pasted.') ?>
        <?php } else { ?>
            <strong><?= $tr('No source material:') ?></strong> <?= $tr('the AI writes from general knowledge, so check the facts.') ?>
        <?php } ?>
        <?= $tr('Lessons without text are created with a note that they are not written yet.') ?><?php if (!empty($counts['images'])) { ?> <?= $tr('{n} with a picture.', ['{n}' => (int)$counts['images']]) ?><?php } ?>
    </p>

    <form method="post" action="index.php?r=alms/coursecreator/savecourse" id="cc-courseform" enctype="multipart/form-data"<?= \Plugin\KnowledgeAssistant\Core\Support\Settings::streamingEnabled() ? ' data-stream="1"' : '' ?> data-texts="<?= $e(json_encode(\Plugin\KnowledgeAssistant\Core\Support\Text::forScript(__DIR__ . '/../../../../../assets/coursecreator-pictures.js', 'coursecreator') + \Plugin\KnowledgeAssistant\Core\Support\Text::forScript(__DIR__ . '/../../../../../assets/coursecreator-stream.js', 'coursecreator'), JSON_UNESCAPED_UNICODE)) ?>">
        <input type="hidden" name="token" value="<?= $e($token) ?>">
        <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
        <?php /* the first submit button is what the Enter key presses: make it a plain Save, never a call to the AI */ ?>
        <button type="submit" style="position:absolute;left:-9999px" tabindex="-1" aria-hidden="true"><?= $tr('Save') ?></button>

        <h3><?= $tr('The course') ?></h3>
        <p><label for="cc-title"><strong><?= $tr('Title') ?></strong></label>
            <input type="text" name="title" id="cc-title" class="form-control" maxlength="120" value="<?= $e($c['title']) ?>"></p>
        <p><label for="cc-description"><strong><?= $tr('Description') ?></strong> <?= $tr('(shown in the course catalogue; blank line between paragraphs)') ?></label>
            <textarea name="description" id="cc-description" rows="6" class="form-control" maxlength="1500"><?= $e($c['description']) ?></textarea></p>
        <p><label for="cc-objectives"><strong><?= $tr('Learning objectives') ?></strong> <?= $tr('(one per line)') ?></label>
            <textarea name="objectives" id="cc-objectives" rows="5" class="form-control"><?= $e(implode("\n", $c['objectives'])) ?></textarea></p>

        <h3><?= $tr('Modules and lessons') ?></h3>
        <p><small><?= $tr('In a lesson, a line that starts with') ?> <code>## </code> <?= $tr('is a heading, a line that starts with') ?> <code>- </code> <?= $tr('is a list item, and') ?> <code><?= $tr('**word**') ?></code> <?= $tr('is bold. Tick') ?> <em><?= $tr('Remove') ?></em> <?= $tr('and save to take a module or lesson out. To add a lesson, type its title in an empty box of the module and save.') ?></small></p>

        <?php foreach ($c['modules'] as $mi => $module) { ?>
            <fieldset class="cc-module">
                <legend><?= $tr('Module {n}', ['{n}' => $mi + 1]) ?></legend>
                <p>
                    <input type="text" name="modules[<?= $mi ?>][title]" class="form-control" maxlength="120" value="<?= $e($module['title']) ?>" style="width:70%;display:inline-block" aria-label="<?= $e($tr('Module {p1} title', ['{p1}' => $mi + 1])) ?>">
                    <label style="margin-left:12px"><input type="checkbox" name="modules[<?= $mi ?>][remove]" value="1"> <?= $tr('Remove this module') ?></label>
                </p>
                <?php foreach ($module['lessons'] as $li => $lesson) { ?>
                    <div id="l<?= $mi ?>-<?= $li ?>" class="cc-lesson">
                        <p>
                            <strong><?= $mi + 1 ?>.<?= $li + 1 ?></strong>
                            <input type="text" name="modules[<?= $mi ?>][lessons][<?= $li ?>][title]" class="form-control" maxlength="120" value="<?= $e($lesson['title']) ?>" style="width:65%;display:inline-block" aria-label="<?= $e($tr('Lesson {p1}.{p2} title', ['{p1}' => $mi + 1, '{p2}' => $li + 1])) ?>">
                            <label style="margin-left:12px"><input type="checkbox" name="modules[<?= $mi ?>][lessons][<?= $li ?>][remove]" value="1"> <?= $tr('Remove') ?></label>
                        </p>
                        <p><input type="text" name="modules[<?= $mi ?>][lessons][<?= $li ?>][summary]" class="form-control" maxlength="300" value="<?= $e($lesson['summary']) ?>" placeholder="<?= $ta('What this lesson teaches (in one sentence)') ?>" aria-label="<?= $e($tr('Summary of lesson {p1}.{p2}', ['{p1}' => $mi + 1, '{p2}' => $li + 1])) ?>"></p>
                        <p><textarea name="modules[<?= $mi ?>][lessons][<?= $li ?>][body]" rows="<?= $lesson['body'] === '' ? 3 : 12 ?>" class="form-control" aria-label="<?= $e($tr('Text of lesson {p1}.{p2}', ['{p1}' => $mi + 1, '{p2}' => $li + 1])) ?>" placeholder="<?= $ta('The text of the lesson. Write it yourself, or let the AI write it.') ?>"><?= $e($lesson['body']) ?></textarea></p>
                        <?php
                        $pictures = \Plugin\CourseCreator\Draft\CourseDraft::pictures($lesson);
                        $blocks = \Plugin\CourseCreator\Draft\LessonHtml::blocks((string)$lesson['body']);
                        $empties = count(array_filter($pictures, static function ($p) { return $p['key'] === ''; }));
                        $base = 'modules[' . $mi . '][lessons][' . $li . '][images]';
                        ?>
                        <div class="cc-box">
                            <strong><?= $tr('Pictures for this lesson') ?></strong> <small>(<?= $tr('{n} of up to {max}', ['{n}' => count($pictures), '{max}' => (int)$maxImages]) ?>)</small>
                            <?php if (!$pictures) { ?><p><small><?= $tr('No pictures yet. The lesson is made without any unless you add some.') ?></small></p><?php } ?>
                            <?php foreach ($pictures as $pi => $picture) { $slot = $mi . '-' . $li . '-' . $pi; ?>
                                <div class="cc-picture cc-sep" data-slot="<?= $slot ?>">
                                    <input type="hidden" name="<?= $e($base) ?>[<?= $pi ?>][key]" value="<?= $e($picture['key']) ?>">
                                    <input type="hidden" name="<?= $e($base) ?>[<?= $pi ?>][source]" value="<?= $e($picture['source']) ?>">
                                    <strong><?= $tr('Picture {n}', ['{n}' => $pi + 1]) ?></strong>
                                    <?php if ($picture['key'] !== '') { ?>
                                        <img src="index.php?r=alms/coursecreator/image&amp;id=<?= (int)$draft['id'] ?>&amp;k=<?= $e($picture['key']) ?>" alt="<?= $e($picture['alt']) ?>" style="max-width:320px;height:auto;border:1px solid #ccc;display:block;margin:6px 0">
                                        <small><?= $picture['source'] === 'ai' ? $tr('Made by AI and marked "AI Generated". AI pictures can be wrong or odd: look at it before you use it.') : $tr('Uploaded by you.') ?></small>
                                    <?php } else { ?>
                                        <p class="cc-notmade"><small><?= $tr('Not made yet.') ?></small></p>
                                    <?php } ?>
                                    <p><label><?= $tr('Where it goes in the lesson') ?><br>
                                        <select name="<?= $e($base) ?>[<?= $pi ?>][after]" class="form-control" style="max-width:520px">
                                            <option value="0"<?= $picture['after'] === 0 ? ' selected' : '' ?>><?= $tr('At the top of the lesson') ?></option>
                                            <?php foreach ($blocks as $bi => $html) { $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')); ?>
                                                <option value="<?= $bi + 1 ?>"<?= $picture['after'] === $bi + 1 ? ' selected' : '' ?>><?= $e($tr('After: {text}', ['{text}' => mb_substr($text, 0, 60)])) . (mb_strlen($text) > 60 ? '...' : '') ?></option>
                                            <?php } ?>
                                            <?php if ($picture['after'] > count($blocks)) { ?><option value="<?= (int)$picture['after'] ?>" selected><?= $tr('At the end of the lesson') ?></option><?php } ?>
                                        </select></label></p>
                                    <?php if (!empty($images)) { ?>
                                        <p><label><?= $tr('What the AI picture should show') ?><br>
                                            <input type="text" name="<?= $e($base) ?>[<?= $pi ?>][subject]" class="form-control" maxlength="300" value="<?= $e($picture['subject']) ?>" placeholder="<?= $e(\Plugin\CourseCreator\Image\ImagePrompt::suggest($lesson['title'], (string)$lesson['summary'])) ?>"></label></p>
                                    <?php } else { ?>
                                        <input type="hidden" name="<?= $e($base) ?>[<?= $pi ?>][subject]" value="<?= $e($picture['subject']) ?>">
                                    <?php } ?>
                                    <p><label><?= $tr('What a person who cannot see it reads (alt text)') ?><br>
                                        <input type="text" name="<?= $e($base) ?>[<?= $pi ?>][alt]" class="form-control" maxlength="300" value="<?= $e($picture['alt']) ?>"></label></p>
                                    <?php if (!empty($images)) { ?>
                                        <button type="submit" name="image_make" value="<?= $slot ?>" class="forma-button forma-button--border thin" onclick="this.textContent=<?= $trjs('Making the picture, this takes up to a minute...') ?>;"><?= $picture['key'] !== '' ? $tr('Make another with AI (replaces this one)') : $tr('Make this picture with AI') ?></button>
                                    <?php } ?>
                                    <label style="margin-left:8px"><?= $tr('Or use your own (PNG, JPEG or WebP)') ?> <input type="file" name="image_file[<?= $slot ?>]" accept="image/png,image/jpeg,image/webp"></label>
                                    <button type="submit" name="image_upload" value="<?= $slot ?>" class="forma-button forma-button--border thin"><?= $tr('Use this file') ?></button>
                                    <button type="submit" name="image_remove" value="<?= $slot ?>" class="forma-button forma-button--border thin"><?= $tr('Remove this picture') ?></button>
                                </div>
                            <?php } ?>
                            <p style="margin-top:10px">
                                <?php if (count($pictures) < $maxImages) { ?>
                                    <button type="submit" name="image_add" value="<?= $mi ?>-<?= $li ?>" class="forma-button forma-button--border thin"><?= $tr('Add a picture') ?></button>
                                    <button type="submit" name="image_plan" value="<?= $mi ?>-<?= $li ?>" class="forma-button forma-button--border thin"><?= $tr('Add a picture for each section') ?></button>
                                <?php } ?>
                                <?php if (!empty($images) && $empties > 0) { ?>
                                    <button type="submit" name="image_make_empty" value="<?= $mi ?>-<?= $li ?>" class="forma-button thin" onclick="this.textContent=<?= $trjs('Making the pictures, this takes a minute or two...') ?>;"><?= $tr('Make the empty pictures with AI (up to 4 at a time)') ?></button>
                                <?php } ?>
                            </p>
                            <?php if (empty($images)) { ?><p><small><?= $tr('AI pictures are not available (no picture key is set in AI Core, or they are switched off). You can still upload your own.') ?></small></p>
                            <?php } else { ?><p><small><?= $tr('Only what you write for a picture and the lesson title are sent to the picture service, not the lesson text. Pictures the AI makes carry the words "AI Generated" in the bottom right corner. Adding a place for a picture costs nothing; making one counts against the monthly allowance.') ?></small></p><?php } ?>
                        </div>
                        <?php $attached = \Plugin\CourseCreator\Draft\CourseDraft::files($lesson); $filesBase = 'modules[' . $mi . '][lessons][' . $li . '][files]'; ?>
                        <div class="cc-files cc-box">
                            <strong><?= $tr('Files for learners') ?></strong> <small>(<?= $tr('{n} of up to {max}', ['{n}' => count($attached), '{max}' => (int)$maxFiles]) ?>)</small>
                            <?php if (!$attached) { ?><p><small><?= $tr('No files. Attach a handout, a worksheet or a template and learners can download it from the course, right after this lesson.') ?></small></p><?php } ?>
                            <?php foreach ($attached as $fi => $file) { ?>
                                <div class="cc-sep">
                                    <input type="hidden" name="<?= $e($filesBase) ?>[<?= $fi ?>][key]" value="<?= $e($file['key']) ?>">
                                    <label><?= $tr('Name learners see') ?> <input type="text" name="<?= $e($filesBase) ?>[<?= $fi ?>][name]" class="form-control" style="display:inline-block;max-width:340px" maxlength="80" value="<?= $e($file['name']) ?>"></label>
                                    <small><?= $e($file['file']) ?>, <?= $e(\Plugin\CourseCreator\Attachment\AttachmentPolicy::size($file['size'])) ?></small>
                                    <a href="index.php?r=alms/coursecreator/file&amp;id=<?= (int)$draft['id'] ?>&amp;k=<?= $e($file['key']) ?>" class="forma-button forma-button--border thin"><?= $tr('Download') ?></a>
                                    <button type="submit" name="file_remove" value="<?= $mi ?>-<?= $li ?>-<?= $fi ?>" class="forma-button forma-button--border thin"><?= $tr('Remove this file') ?></button>
                                </div>
                            <?php } ?>
                            <?php if (count($attached) < $maxFiles) { ?>
                                <p style="margin-top:8px"><label><?= $tr('Attach a file') ?> <input type="file" name="lesson_file[<?= $mi ?>-<?= $li ?>]" accept=".pdf,.docx,.xlsx,.pptx,.odt,.ods,.odp,.txt,.csv,.rtf"></label>
                                    <button type="submit" name="file_upload" value="<?= $mi ?>-<?= $li ?>" class="forma-button forma-button--border thin"><?= $tr('Attach this file') ?></button></p>
                            <?php } ?>
                            <p><small><?= $e($tr('Allowed: {kinds}, up to {mb} MB each.', ['{kinds}' => \Plugin\CourseCreator\Attachment\AttachmentPolicy::kinds(), '{mb}' => (int)$maxFileMb])) ?> <?= $tr('Files with macros, scripts or embedded programs are refused. The AI never reads these files and they are never sent to it.') ?><?= !empty($scorm) ? ' ' . $tr('They are not part of a SCORM package.') : '' ?></small></p>
                        </div>
                        <p><button type="submit" name="write" value="<?= $mi ?>-<?= $li ?>" class="forma-button forma-button--border thin"><?= $lesson['body'] === '' ? $tr('Write this lesson with AI') : $tr('Write it again with AI (replaces the text above)') ?></button></p>
                    </div>
                <?php } ?>
                <p style="margin-top:12px"><small><?= $tr('Add lessons to this module:') ?></small><br>
                    <?php for ($n = 0; $n < 2; ++$n) { ?>
                        <input type="text" name="modules[<?= $mi ?>][new_lessons][]" class="form-control" maxlength="120" placeholder="<?= $ta('Title of a new lesson') ?>" style="width:50%;display:inline-block;margin-bottom:4px" aria-label="<?= $ta('New lesson title') ?>">
                    <?php } ?>
                </p>
            </fieldset>
        <?php } ?>

        <p><label for="cc-newmodule"><strong><?= $tr('Add a module') ?></strong></label>
            <input type="text" name="new_module_title" id="cc-newmodule" class="form-control" maxlength="120" placeholder="<?= $ta('Title of a new module (add its lessons after saving)') ?>" style="width:50%"></p>

        <hr>
        <p>
            <button type="submit" class="forma-button forma-button--border"><?= $tr('Save my changes') ?></button>
            <button type="submit" name="create" value="1" class="forma-button" onclick="return confirm(<?= $trjs('Create this course now? It is made closed, in preparation status, and you can keep editing it in the course administration.') ?>);"><?= $tr('Create the course') ?></button>
        </p>
        <p><small><?= $tr('Saving keeps your edits in this draft. Writing a lesson with AI saves your other edits first.') ?></small></p>
        <?php if (!empty($scorm)) { ?>
            <p>
                <label><?= $tr('SCORM version') ?>
                    <select name="scorm_version" class="form-control" style="width:auto;display:inline-block">
                        <option value="1.2"><?= $tr('SCORM 1.2') ?></option>
                        <option value="2004"><?= $tr('SCORM 2004') ?></option>
                    </select>
                </label>
                <button type="submit" name="export" value="1" class="forma-button forma-button--border"><?= $tr('Export as a SCORM package') ?></button>
                <small><?= $tr('Makes a SCORM package of the lessons that have text, with your edits, for download or to add to a course. Nothing is created in the LMS. The pictures are not in this package; they are added when you create the course.') ?></small>
            </p>
        <?php } ?>
    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

    <p>
        <a href="index.php?r=alms/coursecreator/show"><?= $tr('&laquo; Back') ?></a>
        &middot; <a href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>"><?= $tr('Download as text') ?></a>
    </p>
    <form method="post" action="index.php?r=alms/coursecreator/discard" onsubmit="return confirm(<?= $trjs('Discard this draft? The text is deleted from the draft.') ?>);">
        <input type="hidden" name="token" value="<?= $e($token) ?>">
        <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
        <button type="submit" class="forma-button forma-button--border"><?= $tr('Discard this draft') ?></button>
    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
</div>
<script src="<?= $e(\FormaLms\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator-pictures.js?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator-pictures.js') ?>" defer></script>
<script src="<?= $e(\FormaLms\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator-stream.js?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator-stream.js') ?>" defer></script>
