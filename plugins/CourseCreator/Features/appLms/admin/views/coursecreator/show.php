<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$unanswered = $unanswered ?? null;
$kinds = ['questions' => 'Test questions', 'outline' => 'Description and outline', 'course' => 'Whole course', 'faqs' => 'FAQ answers'];
$courseName = $overview !== null ? (string)$overview['course']['name'] : '';
if ($overview !== null) {
    echo getContentHeader($e($courseName) . ' - AI help', [
        ['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=alms/course/show'],
        ['label' => 'Learning object management', 'url' => 'index.php?r=lms/lomanager/show'],
    ]);
} else {
    echo getContentHeader('Plan a new course with AI', [
        ['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=alms/course/show'],
    ]);
}
?>
<link rel="stylesheet" href="<?= $e(\FormaLms\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator.css') ?>">
<div class="std_block cc-page">

<?php if ($overview === null) { ?>
    <p>The AI plans a whole new course for you to edit: title, description, objectives, modules and lessons. Everything it writes is a draft. You read it, change it, and only then create the course. For a course you already have, open its content and use <strong>Create new</strong>: the AI entries are at the end of the list.</p>
    <?php if ($canCreate) { ?>
        <section class="cc-section">
            <h2>Describe the course</h2>
            <form method="post" action="index.php?r=alms/coursecreator/newcourse" id="cc-newcourse">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <p><label for="cc-brief"><strong>What is the course about?</strong> What should people be able to do after it?</label></p>
                <textarea name="brief" id="cc-brief" rows="4" class="form-control" maxlength="2000" required></textarea>
                <div class="cc-row">
                    <label>Who is it for? <input type="text" name="audience" class="form-control" style="width:320px" maxlength="120" placeholder="for example: new warehouse staff"></label>
                    <label>Level
                        <select name="level" class="form-control" style="width:auto">
                            <?php foreach ($courseLevels as $level) { ?>
                                <option value="<?= $e($level) ?>"<?= $level === 'intermediate' ? ' selected' : '' ?>><?= $e(ucfirst($level)) ?></option>
                            <?php } ?>
                        </select>
                    </label>
                    <label>Modules <input type="number" name="modules" value="3" min="1" max="10" class="form-control" style="width:90px"></label>
                    <label>Lessons in each <input type="number" name="lessons" value="3" min="1" max="5" class="form-control" style="width:90px"></label>
                </div>
                <p><label for="cc-material"><strong>Your own material</strong> (optional, up to 20,000 characters). If you paste text here, the course follows it and does not add facts from outside. If you leave it empty the AI writes from general knowledge, so check the facts.</label></p>
                <textarea name="material" id="cc-material" rows="5" class="form-control" maxlength="20000"></textarea>
                <p style="margin-top:12px"><button type="submit" class="forma-button">Plan the course</button></p>
                <p class="cc-note">First you get a plan (title, modules, lesson titles) that you can change. The lessons are written next, one at a time. The course is created only when you click Create.</p>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        </section>

        <?php if ($openCourses) { ?>
            <section class="cc-section">
                <h2>Your course drafts in progress</h2>
                <ul>
                    <?php foreach ($openCourses as $d) { ?>
                        <li><a href="index.php?r=alms/coursecreator/course&amp;id=<?= (int)$d['id'] ?>">Draft <?= (int)$d['id'] ?></a> <small>(<?= $e($d['created_at']) ?>)</small></li>
                    <?php } ?>
                </ul>
            </section>
        <?php } ?>
    <?php } else { ?>
        <p><em>You are not allowed to add courses, so you cannot plan a new one here.</em></p>
    <?php } ?>
<?php } else { ?>
    <p>The AI helps with this course: test questions, a description with objectives and an outline, or answers for the questions learners asked that the course could not answer. Everything it writes is a draft. You read it, change it, and only then use it.</p>

    <form method="post" action="index.php?r=alms/coursecreator/questions" id="cc-form">
        <input type="hidden" name="token" value="<?= $e($token) ?>">
        <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">

        <section class="cc-section" id="cc-material-section">
            <h2>1. Material</h2>
            <?php if (!$overview['lessons']) { ?>
                <p><em>This course has no lessons the Course Creator can read. Paste some text below instead.</em></p>
            <?php } else { ?>
                <p>Tick the lessons to write from. Lessons that are hidden or not yet published can be used. Tests and polls are never read.</p>
                <ul style="list-style:none;padding-left:0">
                    <?php foreach ($overview['lessons'] as $lesson) { ?>
                        <li><label><input type="checkbox" name="lessons[]" value="<?= (int)$lesson['id'] ?>"> <?= $e($lesson['title']) ?> <small>(<?= $e($lesson['type'] === 'htmlpage' ? 'page' : ($lesson['type'] === 'scormorg' ? 'SCORM, titles only' : 'file')) ?>)</small></label></li>
                    <?php } ?>
                </ul>
            <?php } ?>
            <p><label for="cc-pasted"><strong>Or paste text</strong> (optional, up to 20,000 characters; it is used only for this draft and is not kept)</label></p>
            <textarea name="pasted" id="cc-pasted" rows="6" class="form-control" maxlength="20000"></textarea>
        </section>

        <section class="cc-section" id="cc-questions">
            <h2>2. Test questions</h2>
            <div class="cc-row">
                <label>Questions <input type="number" name="count" value="5" min="3" max="30" class="form-control" style="width:90px"></label>
                <label>Level
                    <select name="level" class="form-control" style="width:auto">
                        <?php foreach ($levels as $level) { ?>
                            <option value="<?= $e($level) ?>"<?= $level === 'medium' ? ' selected' : '' ?>><?= $e(ucfirst($level)) ?></option>
                        <?php } ?>
                    </select>
                </label>
                <button type="submit" class="forma-button">Draft test questions</button>
            </div>
            <p class="cc-note">Drafting can take up to a minute. The AI can make mistakes: check every question and every claim against your material. A test is made only when you choose to, and it is hidden until you open it.</p>
        </section>

        <section class="cc-section" id="cc-outline">
            <h2>3. Description and outline</h2>
            <p>A course description, learning objectives and an outline, from the material above.</p>
            <button type="submit" class="forma-button forma-button--border" formaction="index.php?r=alms/coursecreator/outline">Draft description, objectives and outline</button>
        </section>
    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

    <?php if ($unanswered !== null) { ?>
        <section class="cc-section" id="cc-faqs">
            <h2>4. FAQ from learners' questions</h2>
            <?php if (!$unanswered['keeping']) { ?>
                <p><em>The course help is not keeping the questions it could not answer. A super administrator can turn this on (Knowledge AI Assistant settings, "Keep unanswered questions"). Until then nothing is kept.</em></p>
            <?php } elseif (!$unanswered['questions']) { ?>
                <p><em>None are waiting.</em> <span class="cc-note">Questions the course help cannot answer from this course are kept without the name of who asked, with e-mail addresses, telephone numbers, web addresses and long numbers taken out, for <?= (int)$unanswered['days'] ?> days.</span></p>
            <?php } else { ?>
                <form method="post" action="index.php?r=alms/coursecreator/faqs" id="cc-faqs-form">
                    <input type="hidden" name="token" value="<?= $e($token) ?>">
                    <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">
                    <p class="cc-note">These are kept without the name of who asked, with e-mail addresses, telephone numbers, web addresses and long numbers taken out, and are deleted after <?= (int)$unanswered['days'] ?> days. The most asked come first.</p>
                    <table class="table table-striped">
                        <thead><tr><th></th><th>Question</th><th>Asked</th><th>Last asked</th></tr></thead>
                        <tbody>
                        <?php foreach ($unanswered['questions'] as $q) { ?>
                            <tr>
                                <td><input type="checkbox" name="q[]" value="<?= (int)$q['id'] ?>" aria-label="Choose this question"></td>
                                <td><?= $e($q['question']) ?></td>
                                <td><?= (int)$q['times'] ?> time<?= (int)$q['times'] === 1 ? '' : 's' ?></td>
                                <td><?= $e($q['last_seen']) ?></td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                    <?php if ($unanswered['total'] > count($unanswered['questions'])) { ?><p class="cc-note">Showing the first <?= count($unanswered['questions']) ?> of <?= (int)$unanswered['total'] ?>.</p><?php } ?>
                    <p>
                        <button type="submit" class="forma-button">Draft FAQ answers for the ticked questions</button>
                        <button type="submit" class="forma-button forma-button--border" formaction="index.php?r=alms/coursecreator/dismissquestions" onclick="return confirm('Set the ticked questions aside? They will not be shown again.');">Set the ticked questions aside</button>
                    </p>
                    <p class="cc-note">The AI answers only from the lessons of this course. Where the lessons do not answer a question, it says so and leaves it for you. At most <?= (int)\Plugin\CourseCreator\Service\CourseCreatorService::MAX_FAQ_QUESTIONS ?> questions are drafted at a time.</p>
                <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
            <?php } ?>
        </section>
    <?php } ?>

    <section class="cc-section">
        <h2>Earlier drafts</h2>
        <?php if (!$overview['drafts']) { ?>
            <p><em>None yet.</em></p>
        <?php } else { ?>
            <table class="table table-striped">
                <thead><tr><th>#</th><th>What</th><th>Status</th><th>Made</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($overview['drafts'] as $d) { ?>
                    <tr>
                        <td><?= (int)$d['id'] ?></td>
                        <td><?= $e($kinds[$d['kind']] ?? $d['kind']) ?></td>
                        <td><?= $e($d['status']) ?></td>
                        <td><?= $e($d['created_at']) ?></td>
                        <td><a href="index.php?r=alms/coursecreator/draft&amp;id=<?= (int)$d['id'] ?>">Open</a></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </section>
<?php } ?>
</div>
