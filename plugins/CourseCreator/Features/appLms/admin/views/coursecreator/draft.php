<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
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
$isQuestions = $draft['kind'] === 'questions';
$isCourse = $draft['kind'] === 'course';
$isFaqs = $draft['kind'] === 'faqs';
$content = $draft['content'];
$back = 'index.php?r=alms/coursecreator/show&amp;course_id=' . (int)$draft['course_id'];
echo '<div class="cc-head">' . getContentHeader($isCourse ? $tr('Course made from a draft') : ($isFaqs ? $tr('Draft FAQ answers') : ($isQuestions ? $tr('Draft test questions') : $tr('Draft description and outline'))), []) . '<a class="cc-back" href="index.php?r=lms/lomanager/show">&laquo; ' . $tr('Back') . '</a>' . '</div>';
$statusText = ['draft' => $tr('Draft'), 'used' => $tr('Used'), 'discarded' => $tr('Discarded'), 'creating' => $tr('Creating')];
?>
<link rel="stylesheet" href="<?= $e(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator.css') ?>">
<div class="std_block cc-page">
    <p>
        <?= $tr('Course:') ?> <strong><?= $e($draft['course']['name']) ?></strong> &middot; <?= $tr('Status:') ?> <strong><?= $e($statusText[$draft['status']] ?? $draft['status']) ?></strong> &middot; <?= $tr('Made:') ?> <?= $e($draft['created_at']) ?>
        <?php if (!empty($draft['sources']['lessons'])) { ?>
            <br><?= $tr('Written from:') ?> <?= $e(implode(', ', $draft['sources']['lessons'])) ?><?= !empty($draft['sources']['pasted']) ? ' ' . $tr('and pasted text') : '' ?>
        <?php } elseif (!empty($draft['sources']['pasted'])) { ?>
            <br><?= $tr('Written from pasted text') ?>
        <?php } ?>
    </p>
    <?php if (!empty($draft['sources']['skipped'])) { ?>
        <p><small><?= $tr('Not used:') ?> <?= $e(implode('; ', array_map(static function ($title, $note) {
            return $title . ' (' . $note . ')';
        }, array_keys($draft['sources']['skipped']), $draft['sources']['skipped']))) ?></small></p>
    <?php } ?>

    <?php if ($isCourse) { ?>
        <?php if ($draft['course_id'] > 0 && !empty($content['into_course'])) { ?>
            <?php // lessons added to a course that already existed: its learning objects are where to go next, not the administration of the course ?>
            <p><?= $tr('These lessons were added to the course as one SCORM package, at the end of its learning objects.') ?></p>
            <p><a class="forma-button" href="index.php?r=lms/lomanager/show"><?= $tr('Go to the learning objects') ?></a></p>
        <?php } elseif ($draft['course_id'] > 0) { ?>
            <p><?= $tr('The course was created in preparation status, closed to learners. Open it in the course administration to check it, add tests and other material, set the dates and open it when it is ready.') ?></p>
            <p><a class="forma-button" href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$draft['course_id'] ?>"><?= $tr('Open the course') ?></a></p>
        <?php } ?>
        <h3><?= $e($content['title']) ?></h3>
        <?php foreach (preg_split('/\n\s*\n/', (string)$content['description']) ?: [] as $paragraph) { ?>
            <p><?= $e(trim($paragraph)) ?></p>
        <?php } ?>
        <h4><?= $tr('Learning objectives') ?></h4>
        <ul><?php foreach ($content['objectives'] as $objective) { ?><li><?= $e($objective) ?></li><?php } ?></ul>
        <h4><?= $tr('Modules and lessons') ?></h4>
        <ol>
            <?php foreach ($content['modules'] as $module) { ?>
                <li><?= $e($module['title']) ?>
                    <ul><?php foreach ($module['lessons'] as $lesson) { ?><li><?= $e($lesson['title']) ?><?= trim((string)$lesson['body']) === '' ? ' <small>(' . $tr('not written') . ')</small>' : '' ?></li><?php } ?></ul>
                </li>
            <?php } ?>
        </ol>
        <p><a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>"><?= $tr('Download the whole text') ?></a></p>
        <?php if (!empty($scorm)) { ?>
            <form method="post" action="index.php?r=alms/coursecreator/exportscorm">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
                <p>
                    <label><?= $tr('SCORM version') ?>
                        <select name="scorm_version" class="form-control" style="width:auto;display:inline-block">
                            <option value="1.2"><?= $tr('SCORM 1.2') ?></option>
                            <option value="2004"><?= $tr('SCORM 2004') ?></option>
                        </select>
                    </label>
                    <button type="submit" class="forma-button forma-button--border"><?= $tr('Export as a SCORM package') ?></button>
                    <small><?= $tr('For download, or to add to another course. Nothing is created in the LMS.') ?></small>
                </p>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <?php } ?>
    <?php } elseif ($isFaqs) { ?>
        <?php $addable = !empty($canAddToTest) && $draft['course_id'] > 0 && $draft['status'] === 'draft'; ?>
        <p><strong><?= $tr('This is a draft written by an AI.') ?></strong> <?= $tr('It can be wrong. Every answer is written only from the lessons of the course: check each one against them before you use it.') ?></p>
        <?php if (!empty($content['faq_made'])) { ?>
            <p><strong><?= $tr('Already put in an FAQ:') ?></strong>
                <?php foreach ($content['faq_made'] as $made) { ?>"<?= $e($made['title']) ?>" (<?= (int)$made['items'] === 1 ? $tr('1 question') : $tr('{n} questions', ['{n}' => (int)$made['items']]) ?>, <?= $e($made['at']) ?>)&nbsp; <?php } ?>
                <a href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$draft['course_id'] ?>"><?= $tr('Open the course') ?></a></p>
        <?php } ?>
        <form method="post" action="index.php?r=alms/coursecreator/addtofaq"<?= !empty($content['faq_made']) ? ' onsubmit="return confirm(' . $trjs('These answers were already put in an FAQ. Make another new FAQ with them?') . ');"' : '' ?>>
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
            <h3><?= $tr('Answered from the course material') ?></h3>
            <?php $any = false; foreach ($content['faqs'] as $i => $f) { if (!$f['covered']) { continue; } $any = true; ?>
                <div class="cc-choice">
                    <p><?php if ($addable) { ?><label><input type="checkbox" name="f[]" value="<?= (int)$i ?>" checked> <?php } ?><strong><?= $e($f['question']) ?></strong><?php if ($addable) { ?></label><?php } ?>
                        <small>(<?= (int)$f['times'] === 1 ? $tr('asked 1 time') : $tr('asked {n} times', ['{n}' => (int)$f['times']]) ?>)</small></p>
                    <p <?= $addable ? 'class="cc-choice-body"' : '' ?>><?= nl2br($e($f['answer'])) ?></p>
                    <?php if ($f['lessons']) { ?><p <?= $addable ? 'class="cc-choice-body"' : '' ?>><small><?= $tr('From:') ?> <?= $e(implode(', ', $f['lessons'])) ?></small></p><?php } ?>
                </div>
            <?php } ?>
            <?php if (!$any) { ?><p><em><?= $tr('None of the questions is answered by the course material.') ?></em></p><?php } ?>
            <h3><?= $tr('Not answered by the course material: a person has to answer these') ?></h3>
            <?php $none = true; foreach ($content['faqs'] as $f) { if ($f['covered']) { continue; } $none = false; ?>
                <p>&bull; <?= $e($f['question']) ?> <small>(<?= (int)$f['times'] === 1 ? $tr('asked 1 time') : $tr('asked {n} times', ['{n}' => (int)$f['times']]) ?>)</small></p>
            <?php } ?>
            <?php if ($none) { ?><p><em><?= $tr('None.') ?></em></p><?php } ?>
            <?php if ($addable && $any) { ?>
                <?php if (!empty($content['target'])) { ?>
                <div class="cc-box">
                    <p><strong><?= $tr('Add the ticked answers to this FAQ') ?></strong></p>
                    <p><small><?= $tr('They are added at the end of the FAQ you came from. Nothing else of the FAQ is changed. Read the answers before you use them.') ?></small></p>
                    <button type="submit" class="forma-button"><?= $tr('Add the ticked answers to the FAQ') ?></button>
                </div>
                <?php } else { ?>
                <div class="cc-box">
                    <p><strong><?= $tr('Put the ticked answers in an FAQ') ?></strong></p>
                    <p><label for="cc-faqtitle"><?= $tr('Title of the new FAQ') ?></label>
                        <input type="text" name="title" id="cc-faqtitle" class="form-control" maxlength="120" style="width:60%" value="<?= $e($tr('FAQ: {course}', ['{course}' => $draft['course']['name']])) ?>"></p>
                    <p><small>A <em><?= $tr('new') ?></em> <?= $tr('FAQ is made in this course; an FAQ that exists is never changed. Open it in the course afterwards and read the answers.') ?></small></p>
                    <button type="submit" class="forma-button"><?= $tr('Make a new FAQ with the ticked answers') ?></button>
                </div>
                <?php } ?>
            <?php } elseif ($any && $draft['course_id'] > 0 && $draft['status'] === 'draft') { ?>
                <p><small><?= $tr('You do not have the permission to change courses, so the answers cannot be put in an FAQ. You can still download them.') ?></small></p>
            <?php } ?>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <p><a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>"><?= $tr('Download text') ?></a></p>
    <?php } elseif ($isQuestions) { ?>
        <p><strong><?= $tr('This is a draft written by an AI.') ?></strong> <?= $tr('It can be wrong. Check it against your material before you use it.') ?></p>
        <?php $addable = !empty($canAddToTest) && $draft['course_id'] > 0 && $draft['status'] === 'draft'; ?>
        <?php if (!empty($content['tests'])) { ?>
            <p><strong><?= $tr('Already put in a test:') ?></strong>
                <?php foreach ($content['tests'] as $made) { ?>"<?= $e($made['title']) ?>" (<?= (int)$made['questions'] === 1 ? $tr('1 question') : $tr('{n} questions', ['{n}' => (int)$made['questions']]) ?>, <?= $e($made['at']) ?>)&nbsp; <?php } ?>
                <a href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$draft['course_id'] ?>"><?= $tr('Open the course') ?></a></p>
        <?php } ?>
        <form method="post" action="index.php?r=alms/coursecreator/addtotest"<?= !empty($content['tests']) ? ' onsubmit="return confirm(' . $trjs('These questions were already put in a test. Make another new test with them?') . ');"' : '' ?>>
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
            <?php foreach (\Plugin\CourseCreator\Test\Questions::ofDraft($content) as $i => $q) { ?>
                <div class="cc-choice">
                    <p><?php if ($addable) { ?><label><input type="checkbox" name="q[]" value="<?= (int)$i ?>" checked> <?php } ?><strong><?= $i + 1 ?>. <?= $q['question'] ?></strong><?php if ($addable) { ?></label><?php } ?></p>
                    <?php if ($q['type'] === 'match') { ?>
                        <ul style="margin-bottom:4px"><?php foreach ($q['options'] as $k => $option) { ?><li><?= $option ?> &rarr; <?= $q['matches'][$k] ?? '' ?></li><?php } ?></ul>
                    <?php } elseif ($q['type'] === 'truefalse') { ?>
                        <ol type="A" style="margin-bottom:4px"><?php foreach ([0 => $tr('True'), 1 => $tr('False')] as $k => $word) { ?><li<?= in_array($k, $q['correct'], true) ? ' class="cc-correct"' : '' ?>><?= $e($word) ?><?= in_array($k, $q['correct'], true) ? ' &nbsp;&#10003; ' . $tr('correct') : '' ?></li><?php } ?></ol>
                    <?php } else { ?>
                    <ol type="A" style="margin-bottom:4px">
                        <?php foreach ($q['options'] as $k => $option) { ?>
                            <li<?= in_array($k, $q['correct'], true) ? ' class="cc-correct"' : '' ?>><?= $option ?><?= in_array($k, $q['correct'], true) ? ' &nbsp;&#10003; ' . $tr('correct') : '' ?></li>
                        <?php } ?>
                    </ol>
                    <?php } ?>
                    <?php if ($q['explanation'] !== '') { ?><small><?= $tr('Why:') ?> <?= $q['explanation'] ?></small><?php } ?>
                </div>
            <?php } ?>
            <?php if ($addable) { ?>
                <?php if (!empty($content['target'])) { ?>
                <div class="cc-box">
                    <p><strong><?= $tr('Add the ticked questions to this test') ?></strong></p>
                    <p><small><?= $tr('They are added at the end of the test you came from. Nothing else of the test is changed: its options, its visibility and its other questions stay as they are. They are single answer questions, one correct answer each, and the explanation is the comment of the right answer.') ?></small></p>
                    <button type="submit" class="forma-button"><?= $tr('Add the ticked questions to the test') ?></button>
                </div>
                <?php } else { ?>
                <div class="cc-box">
                    <p><strong><?= $tr('Put the ticked questions in a test') ?></strong></p>
                    <p><label for="cc-testtitle"><?= $tr('Title of the new test') ?></label>
                        <input type="text" name="title" id="cc-testtitle" class="form-control" maxlength="120" style="width:60%" value="<?= $e($tr('Test: {course}', ['{course}' => $draft['course']['name']])) ?>"></p>
                    <p><small>A <em><?= $tr('new') ?></em> <?= $tr('test is made in this course; a test that exists is never changed. The AI only wrote the questions: they are single answer questions, one correct answer each, and the explanation is the comment of the right answer. Every option of the test (time, points, how questions are shown, feedback, pages) is left as the LMS makes a new test, for you to set.') ?></small></p>
                    <button type="submit" class="forma-button"><?= $tr('Make a new test with the ticked questions') ?></button>
                </div>
                <?php } ?>
            <?php } elseif ($draft['course_id'] > 0 && $draft['status'] === 'draft') { ?>
                <p><small><?= $tr('You do not have the permission to change courses, so the questions cannot be put in a test. You can still download them.') ?></small></p>
            <?php } ?>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <p>
            <a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>&amp;format=csv"><?= $tr('Download CSV') ?></a>
            <a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>&amp;format=txt"><?= $tr('Download text') ?></a>
        </p>
    <?php } else { ?>
        <p><strong><?= $tr('This is a draft written by an AI.') ?></strong> <?= $tr('It can be wrong. Check it against your material before you use it.') ?></p>
        <h3><?= $tr('Description') ?></h3>
        <?php foreach (preg_split('/\n\s*\n/', (string)$content['description']) ?: [] as $paragraph) { ?>
            <p><?= $e(trim($paragraph)) ?></p>
        <?php } ?>
        <h3><?= $tr('Learning objectives') ?></h3>
        <ul><?php foreach ($content['objectives'] as $objective) { ?><li><?= $e($objective) ?></li><?php } ?></ul>
        <h3><?= $tr('Outline') ?></h3>
        <ol>
            <?php foreach ($content['outline'] as $module) { ?>
                <li><?= $e($module['title']) ?>
                    <?php if ($module['points']) { ?><ul><?php foreach ($module['points'] as $point) { ?><li><?= $e($point) ?></li><?php } ?></ul><?php } ?>
                </li>
            <?php } ?>
        </ol>
        <p><a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>"><?= $tr('Download text') ?></a></p>

        <?php if ($draft['status'] !== 'discarded') { ?>
            <form method="post" action="index.php?r=alms/coursecreator/apply" onsubmit="return confirm(<?= $trjs('Replace the description of this course with this draft? The old description is kept in the audit log.') ?>);">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
                <p><label><input type="checkbox" name="with_objectives" value="1" checked> <?= $tr('Add the learning objectives to the description') ?></label></p>
                <button type="submit" class="forma-button"><?= $tr('Use as the course description') ?></button>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <?php } ?>
    <?php } ?>

    <hr>
    <p>
        <a href="<?= $back ?>"><?= $tr('&laquo; Back') ?></a>
        <?php if ($draft['status'] !== 'discarded' && !$isCourse) { ?>
            <form method="post" action="index.php?r=alms/coursecreator/discard" style="display:inline" onsubmit="return confirm(<?= $trjs('Discard this draft?') ?>);">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
                <button type="submit" class="forma-button forma-button--border"><?= $tr('Discard this draft') ?></button>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <?php } ?>
    </p>
</div>
