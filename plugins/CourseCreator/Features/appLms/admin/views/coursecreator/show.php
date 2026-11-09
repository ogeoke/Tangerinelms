<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'coursecreator');
};
$ta = static function (string $s) use ($tr): string {
    return htmlspecialchars($tr($s), ENT_QUOTES, 'UTF-8');
};
$tipCount = 0;
$tip = static function (string $text) use ($tr, &$tipCount): string {
    $id = 'cc-tip-' . (++$tipCount);

    return '<span class="cc-tipwrap"><span role="button" tabindex="0" class="cc-tip" aria-describedby="' . $id . '" aria-label="' . htmlspecialchars($tr('What is this?'), ENT_QUOTES, 'UTF-8') . '">i</span>'
        . '<span role="tooltip" id="' . $id . '" class="cc-tip__bubble">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span></span>';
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
<link rel="stylesheet" href="<?= $e(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator.css') ?>">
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
    <?php if ($canCreate) { ?>
        <p class="cc-banner"><span class="cc-banner__i" aria-hidden="true">i</span> <?= $tr('AI content is a draft. Review and edit it before adding it to your course.') ?></p>
        <div class="cc-aigrid cc-aigrid--plan">
        <section class="cc-card">
            <h2><?= $tr('Describe the course') ?></h2>
            <form method="post" action="index.php?r=alms/coursecreator/newcourse" id="cc-newcourse">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <?php if ((int)($into ?? 0) > 0) { ?><input type="hidden" name="into_course" value="<?= (int)$into ?>"><?php } ?>
                <label class="cc-field" for="cc-brief"><span class="cc-labeltext"><?= $tr('Course topic and learning outcomes') ?> <?= $tip($tr('What the course is about, and what people should be able to do after it.')) ?></span></label>
                <textarea name="brief" id="cc-brief" rows="3" class="form-control" maxlength="2000" required></textarea>
                <div class="cc-plangrid">
                    <label class="cc-field cc-field--wide"><span class="cc-labeltext"><?= $tr('Who is it for?') ?> <?= $tip($tr('Optional. The AI chooses words and examples that suit these people, for example new staff or managers.')) ?></span> <input type="text" name="audience" class="form-control" maxlength="120" placeholder="<?= $ta('for example: new warehouse staff') ?>"></label>
                    <label class="cc-field"><span class="cc-labeltext"><?= $tr('Level') ?> <?= $tip($tr('How much the learners already know. Beginner explains from the start, Advanced assumes experience.')) ?></span>
                        <select name="level" class="form-control">
                            <?php foreach ($courseLevels as $level) { ?>
                                <option value="<?= $e($level) ?>"<?= $level === 'intermediate' ? ' selected' : '' ?>><?= $e(ucfirst($level)) ?></option>
                            <?php } ?>
                        </select>
                    </label>
                    <label class="cc-field"><span class="cc-labeltext"><?= $tr('Modules') ?> <?= $tip($tr('A module is a group of lessons on one theme. The AI plans this many; you can add, remove or rename them afterwards.')) ?></span> <input type="number" name="modules" value="3" min="1" max="10" class="form-control"></label>
                    <label class="cc-field"><span class="cc-labeltext"><?= $tr('Lessons per module') ?> <?= $tip($tr('How many lessons the AI plans in every module. You write each lesson next, and can change the plan first.')) ?></span> <input type="number" name="lessons" value="3" min="1" max="5" class="form-control"></label>
                </div>
                <label class="cc-check cc-check--lock"><input type="checkbox" name="lock" value="1" checked> <span><span class="cc-labeltext"><?= $tr('Lock the lessons in order') ?> <?= $tip($tr('Learners must finish each lesson before the next one opens, in the menu and with the Next button. They can always go back. You can change this later in the editor.')) ?></span><small><?= $tr('Learners complete lessons in sequence.') ?></small></span></label>
                <p class="cc-paste"><label for="cc-material"><strong><?= $tr('Your source material') ?></strong></label> <span class="cc-pill cc-pill--soft"><?= $tr('Optional') ?></span></p>
                <textarea name="material" id="cc-material" rows="4" class="form-control" maxlength="20000" oninput="document.getElementById('cc-material-count').textContent = this.value.length.toLocaleString('en-US') + ' / 20,000'" placeholder="<?= $ta('Paste reference material for this course...') ?>"></textarea>
                <p class="cc-card__foot"><span><?= $tr('When provided, the course uses only your material. Without it, AI uses general knowledge, so check the facts.') ?></span> <span id="cc-material-count" aria-live="off">0 / 20,000</span></p>
                <p class="cc-actions"><button type="submit" class="forma-button"><?= $tr('Plan the course') ?></button></p>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        </section>

        <aside class="cc-card cc-steps">
            <h2><?= $tr('From plan to SCORM') ?></h2>
            <ol class="cc-steplist">
                <li><span class="cc-stepno">1</span><div><strong><?= $tr('Plan') ?></strong><span><?= $tr('Review the title, description, objectives, modules, and lesson outline.') ?></span></div></li>
                <li><span class="cc-stepno">2</span><div><strong><?= $tr('Edit') ?></strong><span><?= $tr('Write and refine lessons one at a time.') ?></span></div></li>
                <li><span class="cc-stepno">3</span><div><strong><?= $tr('Add to course') ?></strong><span><?= $tr('Add the finished lessons as one SCORM package.') ?></span></div></li>
            </ol>
            <p class="cc-callout cc-callout--ok"><span class="cc-banner__i" aria-hidden="true">&#10003;</span> <span><?= $tr('Nothing is added until you confirm the final action.') ?></span></p>
            <p class="cc-callout cc-callout--info"><span class="cc-banner__i" aria-hidden="true">i</span> <span><?= $tr('For test questions or FAQs in an existing course, use the AI button in the test or FAQ area.') ?></span></p>
        </aside>
        </div>

        <?php if ($openCourses) { ?>
            <section class="cc-card cc-drafts">
                <h2><?= $tr('Your course drafts in progress') ?></h2>
                <ul>
                    <?php foreach ($openCourses as $d) { ?>
                        <li class="cc-draftrow"><a href="index.php?r=alms/coursecreator/course&amp;id=<?= (int)$d['id'] ?>"><?= $tr('Draft {n}', ['{n}' => (int)$d['id']]) ?></a> <small>(<?= $e($d['created_at']) ?>)</small>
                            <form method="post" action="index.php?r=alms/coursecreator/discard" class="cc-inline"><input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><input type="hidden" name="into" value="<?= (int)($into ?? 0) ?>"><button type="submit" class="cc-linkbtn" onclick="return confirm(<?= $trjs('Delete this draft? It cannot be brought back.') ?>);"><?= $tr('Delete') ?></button><?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form></li>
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
    <p class="cc-banner"><span class="cc-banner__i" aria-hidden="true">i</span> <?= $tr('AI content is a draft. Review and edit it before use.') ?></p>
    <form method="post" action="index.php?r=alms/coursecreator/questions" id="cc-form">
        <input type="hidden" name="token" value="<?= $e($token) ?>">
        <input type="hidden" name="test_id" value="<?= $testId ?>">
        <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">

        <div class="cc-aigrid">
        <section class="cc-card" id="cc-material-section">
            <h2><?= $tr('Source material') ?></h2>
            <p class="cc-card__sub"><?= $tr('Choose lessons or paste text. Tests and polls are never read.') ?></p>
            <?php if (!$overview['lessons']) { ?>
                <p><em><?= $tr('This course has no lessons the SCORM Builder can read. Paste some text below instead.') ?></em></p>
            <?php } else { ?>
                <ul class="cc-checks cc-checks--lessons">
                    <?php foreach ($overview['lessons'] as $lesson) { ?>
                        <li><label class="cc-lessonrow"><input type="checkbox" name="lessons[]" value="<?= (int)$lesson['id'] ?>"> <span class="cc-lessonrow__title"><?= $e($lesson['title']) ?></span> <span class="cc-pill"><?= $e($lesson['type'] === 'htmlpage' ? $tr('page') : ($lesson['type'] === 'scormorg' ? $tr('SCORM, titles only') : $tr('file'))) ?></span></label></li>
                    <?php } ?>
                </ul>
                <p class="cc-card__note"><?= $tr('Hidden and unpublished lessons can also be used.') ?></p>
            <?php } ?>
            <p class="cc-paste"><label for="cc-pasted"><strong><?= $tr('Or paste text') ?></strong></label> <span class="cc-pill cc-pill--soft"><?= $tr('Optional') ?></span></p>
            <textarea name="pasted" id="cc-pasted" rows="6" class="form-control" maxlength="20000" placeholder="<?= $ta('Paste reference material for this draft...') ?>"></textarea>
            <p class="cc-card__foot"><span><?= $tr('Used only for this draft. Pasted text is not kept.') ?></span> <span id="cc-count" aria-live="off">0 / 20,000</span></p>
        </section>

        <section class="cc-card" id="cc-questions">
            <h2><?= $tr('Test questions') ?></h2>
            <div class="cc-row">
                <label><span class="cc-labeltext"><?= $tr('Questions') ?> <?= $tip($tr('How many questions the AI drafts, from 3 to 30. You read them all and can remove or change any.')) ?></span> <input type="number" name="count" value="5" min="3" max="30" class="form-control"></label>
                <label><span class="cc-labeltext"><?= $tr('Level') ?> <?= $tip($tr('How hard the questions are. Easy checks that people remember, Hard asks them to apply what they learned.')) ?></span>
                    <select name="level" class="form-control">
                        <?php foreach ($levels as $level) { ?>
                            <option value="<?= $e($level) ?>"<?= $level === 'medium' ? ' selected' : '' ?>><?= $e(ucfirst($level)) ?></option>
                        <?php } ?>
                    </select>
                </label>
            </div>
            <div class="cc-kinds">
                <strong><?= $tr('Question types') ?> <?= $tip($tr('One right answer: choose one. Several right answers: choose all that apply. True or false: decide if a statement is true. Match the pairs: join each item to the one it goes with. Fill the blank: pick the missing word. The AI mixes the kinds you tick.')) ?></strong>
                <div class="cc-kinds__list">
                    <label class="cc-check"><input type="checkbox" name="types[]" value="single" checked> <span><?= $tr('One right answer') ?></span></label>
                    <label class="cc-check"><input type="checkbox" name="types[]" value="multiple" checked> <span><?= $tr('Several right answers') ?></span></label>
                    <label class="cc-check"><input type="checkbox" name="types[]" value="truefalse" checked> <span><?= $tr('True or false') ?></span></label>
                    <label class="cc-check"><input type="checkbox" name="types[]" value="match" checked> <span><?= $tr('Match the pairs') ?></span></label>
                    <label class="cc-check"><input type="checkbox" name="types[]" value="blank" checked> <span><?= $tr('Fill the blank') ?></span></label>
                </div>
            </div>
            <p class="cc-actions"><button type="submit" class="forma-button"><?= $tr('Draft test questions') ?></button></p>
            <p class="cc-card__note"><?= $tr('Drafting can take up to a minute.') ?></p>
            <p class="cc-callout"><span class="cc-banner__i" aria-hidden="true">i</span> <span><?= $tr('AI can make mistakes. Check every question against your material. A test is created only when you choose.') ?></span></p>
        </section>
        </div>
    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
    <?php } ?>

    <?php if ($unanswered !== null && $section !== 'questions') { ?>
        <section class="cc-section cc-faqcard" id="cc-faqs">
            <div class="cc-faqhead"><h2><?= $tr('FAQ from learners\' questions') ?></h2><?php if (!$unanswered['keeping']) { ?><span class="cc-pill cc-pill--soft"><?= $tr('Retention off') ?></span><?php } ?></div>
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

    <?php // no list of earlier drafts here: a draft is a working copy, the course item is what is kept (its Edit lessons button brings the lessons back) ?>
<?php } ?>
<script src="<?= $e(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator.js?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator.js') ?>" defer></script>
</div>
