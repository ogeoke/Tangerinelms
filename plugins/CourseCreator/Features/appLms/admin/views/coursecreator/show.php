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
$unanswered = $unanswered ?? null;
$section = $section ?? '';        // questions or faqs: opened from a test or an FAQ of the course; the page then shows only that part
$testId = (int)($testId ?? 0);
$faqId = (int)($faqId ?? 0);
$kinds = ['questions' => $tr('Test questions'), 'outline' => $tr('Description and outline'), 'course' => $tr('Whole course'), 'faqs' => $tr('FAQ answers')];
$statusText = ['draft' => $tr('Draft'), 'used' => $tr('Used'), 'discarded' => $tr('Discarded'), 'creating' => $tr('Creating')];
$courseName = $overview !== null ? (string)$overview['course']['name'] : '';
// no trail of pages: like the built-in learning object pages, a title and a Back link
$ccInto = (int)($into ?? 0);
$ccMode = (string)($mode ?? '');
$ccBackUrl = 'index.php?r=lms/lomanager/show';
if ($overview !== null) {
    $ccTitle = $e($courseName) . ' - ' . $tr('AI help');
    if ($section === '' && (int)$courseId > 0) {
        $ccBackUrl = 'index.php?r=alms/coursecreator/show&into=' . (int)$courseId;   // back to the choice
    }
} elseif ($ccInto > 0) {
    if ($ccMode === 'course') {
        $ccTitle = $tr('AI SCORM course') . ' - ' . $e($intoName);
        $ccBackUrl = 'index.php?r=alms/coursecreator/show&into=' . $ccInto;
    } else {
        $ccTitle = $tr('SCORM Builder') . ' - ' . $e($intoName);
    }
} else {
    $ccTitle = $tr('Plan a new course with AI');
}
echo '<div class="cc-head">' . getContentHeader($ccTitle, []) . '<a class="cc-back" href="' . $e($ccBackUrl) . '">&laquo; ' . $tr('Back') . '</a></div>';
?>
<link rel="stylesheet" href="<?= $e(\FormaLms\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator.css') ?>">
<div class="std_block cc-page">

<?php if ($overview === null && $ccInto > 0 && $ccMode !== 'course') { ?>
    <?php // what to make in this course: the SCORM Builder first asks, then goes on ?>
    <p><?= $tr('What do you want to make in "{course}"? Choose one, then follow the steps. Nothing is added to the course until you confirm.', ['{course}' => $e($intoName)]) ?></p>
    <div class="cc-choice">
        <a class="cc-choice__card" href="index.php?r=alms/coursecreator/show&amp;into=<?= $ccInto ?>&amp;mode=course">
            <strong><?= $tr('AI SCORM course') ?></strong>
            <span><?= $tr('Describe the course and the AI plans modules and lessons. You edit them like in a course authoring tool, and they are added to this course as one SCORM package.') ?></span>
            <em><?= $tr('Start') ?> &rsaquo;</em>
        </a>
        <a class="cc-choice__card" href="index.php?r=alms/coursecreator/show&amp;course_id=<?= $ccInto ?>">
            <strong><?= $tr('AI test') ?></strong>
            <span><?= $tr('The AI writes test questions from the lessons of this course, or from text you paste. You edit them, and they become a test in this course.') ?></span>
            <em><?= $tr('Start') ?> &rsaquo;</em>
        </a>
    </div>
<?php } elseif ($overview === null) { ?>
    <?php if ((int)($into ?? 0) > 0) { ?>
        <p><strong><?= $tr('Lessons for the course "{course}"', ['{course}' => $e($intoName)]) ?></strong> <?= $tr('Describe what the lessons should teach. The AI plans them, you edit them like in a course authoring tool, and they are added to this course as one SCORM package. Nothing is added until you press the button at the end.') ?></p>
    <?php } ?>
    <p><?= $tr('The AI plans a whole new course for you to edit: title, description, objectives, modules and lessons. Everything it writes is a draft. You read it, change it, and only then create the course. For a course you already have, open its test or FAQ: each has an AI button.') ?></p>
    <?php if ($canCreate) { ?>
        <section class="cc-section">
            <h2><?= $tr('Describe the course') ?></h2>
            <form method="post" action="index.php?r=alms/coursecreator/newcourse" id="cc-newcourse">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <?php if ((int)($into ?? 0) > 0) { ?><input type="hidden" name="into_course" value="<?= (int)$into ?>"><?php } ?>
                <p><label for="cc-brief"><strong><?= $tr('What is the course about?') ?></strong> <?= $tr('What should people be able to do after it?') ?></label></p>
                <textarea name="brief" id="cc-brief" rows="4" class="form-control" maxlength="2000" required></textarea>
                <div class="cc-row">
                    <label><?= $tr('Who is it for?') ?> <input type="text" name="audience" class="form-control" style="width:320px" maxlength="120" placeholder="<?= $ta('for example: new warehouse staff') ?>"></label>
                    <label><?= $tr('Level') ?>
                        <select name="level" class="form-control" style="width:auto">
                            <?php foreach ($courseLevels as $level) { ?>
                                <option value="<?= $e($level) ?>"<?= $level === 'intermediate' ? ' selected' : '' ?>><?= $e(ucfirst($level)) ?></option>
                            <?php } ?>
                        </select>
                    </label>
                    <label><?= $tr('Modules') ?> <input type="number" name="modules" value="3" min="1" max="10" class="form-control" style="width:90px"></label>
                    <label><?= $tr('Lessons in each') ?> <input type="number" name="lessons" value="3" min="1" max="5" class="form-control" style="width:90px"></label>
                </div>
                <p><label for="cc-material"><strong><?= $tr('Your own material') ?></strong> <?= $tr('(optional, up to 20,000 characters). If you paste text here, the course follows it and does not add facts from outside. If you leave it empty the AI writes from general knowledge, so check the facts.') ?></label></p>
                <textarea name="material" id="cc-material" rows="5" class="form-control" maxlength="20000"></textarea>
                <p style="margin-top:12px"><button type="submit" class="forma-button"><?= $tr('Plan the course') ?></button></p>
                <p class="cc-note"><?= $tr('First you get a plan (title, modules, lesson titles) that you can change. The lessons are written next, one at a time. The course is created only when you click Create.') ?></p>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        </section>

        <?php if ($openCourses) { ?>
            <section class="cc-section">
                <h2><?= $tr('Your course drafts in progress') ?></h2>
                <ul>
                    <?php foreach ($openCourses as $d) { ?>
                        <li><a href="index.php?r=alms/coursecreator/course&amp;id=<?= (int)$d['id'] ?>"><?= $tr('Draft {n}', ['{n}' => (int)$d['id']]) ?></a> <small>(<?= $e($d['created_at']) ?>)</small></li>
                    <?php } ?>
                </ul>
            </section>
        <?php } ?>
    <?php } else { ?>
        <p><em><?= $tr('You are not allowed to add courses, so you cannot plan a new one here.') ?></em></p>
    <?php } ?>
<?php } else { ?>
    <?php if ($section === 'questions') { ?>
        <p><?= $tr('The AI writes test questions from the lessons you choose. They are drafts: you read them, tick the ones you want, and they are added to the test you came from.') ?></p>
    <?php } elseif ($section === 'faqs') { ?>
        <p><?= $tr('The AI drafts answers for the questions learners asked that the course could not answer. They are drafts: you read them, tick the ones you want, and they are added to the FAQ you came from.') ?></p>
    <?php } else { ?>
        <p><?= $tr('The AI helps with this course: test questions or answers for the questions learners asked that the course could not answer. Everything it writes is a draft. You read it, change it, and only then use it.') ?></p>
    <?php } ?>

    <?php if ($section !== 'faqs') { ?>
    <form method="post" action="index.php?r=alms/coursecreator/questions" id="cc-form">
        <input type="hidden" name="token" value="<?= $e($token) ?>">
        <input type="hidden" name="test_id" value="<?= $testId ?>">
        <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">

        <section class="cc-section" id="cc-material-section">
            <h2><?= $tr('1. Material') ?></h2>
            <?php if (!$overview['lessons']) { ?>
                <p><em><?= $tr('This course has no lessons the SCORM Builder can read. Paste some text below instead.') ?></em></p>
            <?php } else { ?>
                <p><?= $tr('Tick the lessons to write from. Lessons that are hidden or not yet published can be used. Tests and polls are never read.') ?></p>
                <ul style="list-style:none;padding-left:0">
                    <?php foreach ($overview['lessons'] as $lesson) { ?>
                        <li><label><input type="checkbox" name="lessons[]" value="<?= (int)$lesson['id'] ?>"> <?= $e($lesson['title']) ?> <small>(<?= $e($lesson['type'] === 'htmlpage' ? $tr('page') : ($lesson['type'] === 'scormorg' ? $tr('SCORM, titles only') : $tr('file'))) ?>)</small></label></li>
                    <?php } ?>
                </ul>
            <?php } ?>
            <p><label for="cc-pasted"><strong><?= $tr('Or paste text') ?></strong> <?= $tr('(optional, up to 20,000 characters; it is used only for this draft and is not kept)') ?></label></p>
            <textarea name="pasted" id="cc-pasted" rows="6" class="form-control" maxlength="20000"></textarea>
        </section>

        <section class="cc-section" id="cc-questions">
            <h2><?= $tr('2. Test questions') ?></h2>
            <div class="cc-row">
                <label><?= $tr('Questions') ?> <input type="number" name="count" value="5" min="3" max="30" class="form-control" style="width:90px"></label>
                <label><?= $tr('Level') ?>
                    <select name="level" class="form-control" style="width:auto">
                        <?php foreach ($levels as $level) { ?>
                            <option value="<?= $e($level) ?>"<?= $level === 'medium' ? ' selected' : '' ?>><?= $e(ucfirst($level)) ?></option>
                        <?php } ?>
                    </select>
                </label>
            </div>
            <p class="cc-row"><strong><?= $tr('Kinds of question') ?></strong>
                <label><input type="checkbox" name="types[]" value="single" checked> <?= $tr('One right answer') ?></label>
                <label><input type="checkbox" name="types[]" value="multiple" checked> <?= $tr('Several right answers') ?></label>
                <label><input type="checkbox" name="types[]" value="truefalse" checked> <?= $tr('True or false') ?></label>
                <button type="submit" class="forma-button"><?= $tr('Draft test questions') ?></button>
            </p>
            <p class="cc-note"><?= $tr('Drafting can take up to a minute. The AI can make mistakes: check every question and every claim against your material. A test is made only when you choose to, and it is hidden until you open it.') ?></p>
        </section>

    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
    <?php } ?>

    <?php if ($unanswered !== null && $section !== 'questions') { ?>
        <section class="cc-section" id="cc-faqs">
            <h2><?= $tr('4. FAQ from learners\' questions') ?></h2>
            <?php if (!$unanswered['keeping']) { ?>
                <p><em><?= $tr('The course help is not keeping the questions it could not answer. A super administrator can turn this on (Knowledge AI Assistant settings, "Keep unanswered questions"). Until then nothing is kept.') ?></em></p>
            <?php } elseif (!$unanswered['questions']) { ?>
                <p><em><?= $tr('None are waiting.') ?></em> <span class="cc-note"><?= $tr('Questions the course help cannot answer from this course are kept without the name of who asked, with e-mail addresses, telephone numbers, web addresses and long numbers taken out, for') ?> <?= (int)$unanswered['days'] ?> <?= $tr('days.') ?></span></p>
            <?php } else { ?>
                <form method="post" action="index.php?r=alms/coursecreator/faqs" id="cc-faqs-form">
                    <input type="hidden" name="token" value="<?= $e($token) ?>">
                    <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">
                    <input type="hidden" name="faq_id" value="<?= $faqId ?>">
                    <p class="cc-note"><?= $tr('These are kept without the name of who asked, with e-mail addresses, telephone numbers, web addresses and long numbers taken out, and are deleted after {days} days. The most asked come first.', ['{days}' => (int)$unanswered['days']]) ?></p>
                    <table class="table table-striped">
                        <thead><tr><th></th><th><?= $tr('Question') ?></th><th><?= $tr('Asked') ?></th><th><?= $tr('Last asked') ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($unanswered['questions'] as $q) { ?>
                            <tr>
                                <td><input type="checkbox" name="q[]" value="<?= (int)$q['id'] ?>" aria-label="<?= $ta('Choose this question') ?>"></td>
                                <td><?= $e($q['question']) ?></td>
                                <td><?= (int)$q['times'] === 1 ? $tr('1 time') : $tr('{n} times', ['{n}' => (int)$q['times']]) ?></td>
                                <td><?= $e($q['last_seen']) ?></td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                    <?php if ($unanswered['total'] > count($unanswered['questions'])) { ?><p class="cc-note"><?= $tr('Showing the first {shown} of {total}.', ['{shown}' => count($unanswered['questions']), '{total}' => (int)$unanswered['total']]) ?></p><?php } ?>
                    <p>
                        <button type="submit" class="forma-button"><?= $tr('Draft FAQ answers for the ticked questions') ?></button>
                        <button type="submit" class="forma-button forma-button--border" formaction="index.php?r=alms/coursecreator/dismissquestions" onclick="return confirm(<?= $trjs('Set the ticked questions aside? They will not be shown again.') ?>);"><?= $tr('Set the ticked questions aside') ?></button>
                    </p>
                    <p class="cc-note"><?= $tr('The AI answers only from the lessons of this course. Where the lessons do not answer a question, it says so and leaves it for you. At most {max} questions are drafted at a time.', ['{max}' => (int)\Plugin\CourseCreator\Service\CourseCreatorService::MAX_FAQ_QUESTIONS]) ?></p>
                <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
            <?php } ?>
        </section>
    <?php } ?>

    <?php if ($section === '') { ?>
    <section class="cc-section">
        <h2><?= $tr('Earlier drafts') ?></h2>
        <?php if (!$overview['drafts']) { ?>
            <p><em><?= $tr('None yet.') ?></em></p>
        <?php } else { ?>
            <table class="table table-striped">
                <thead><tr><th>#</th><th><?= $tr('What') ?></th><th><?= $tr('Status') ?></th><th><?= $tr('Made') ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($overview['drafts'] as $d) { ?>
                    <tr>
                        <td><?= (int)$d['id'] ?></td>
                        <td><?= $e($kinds[$d['kind']] ?? $d['kind']) ?></td>
                        <td><?= $e($statusText[$d['status']] ?? $d['status']) ?></td>
                        <td><?= $e($d['created_at']) ?></td>
                        <td><a href="index.php?r=alms/coursecreator/draft&amp;id=<?= (int)$d['id'] ?>"><?= $tr('Open') ?></a></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </section>
    <?php } ?>
<?php } ?>
</div>
