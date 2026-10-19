<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$unanswered = $unanswered ?? null;
$kinds = ['questions' => 'Test questions', 'outline' => 'Description and outline', 'course' => 'Whole course', 'faqs' => 'FAQ answers'];
?>
<h1>Course Creator (AI)</h1>
<hr>

<div class="std_block">
    <p>The AI can plan and write a whole new course, or help with a course you already have: test questions, or a description with learning objectives and an outline. Everything it writes is a draft. You read it, change it, and only then use it.</p>

    <?php if ($canCreate) { ?>
        <h2>Create a new course with AI</h2>
        <form method="post" action="index.php?r=alms/coursecreator/newcourse" id="cc-newcourse">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <p><label for="cc-brief"><strong>What is the course about?</strong> What should people be able to do after it?</label></p>
            <textarea name="brief" id="cc-brief" rows="4" class="form-control" maxlength="2000" required></textarea>
            <p style="margin-top:10px">
                <label>Who is it for? <input type="text" name="audience" class="form-control" style="width:320px;display:inline-block" maxlength="120" placeholder="for example: new warehouse staff"></label>
            </p>
            <p>
                <label>Level
                    <select name="level" class="form-control" style="width:auto;display:inline-block">
                        <?php foreach ($courseLevels as $level) { ?>
                            <option value="<?= $e($level) ?>"<?= $level === 'intermediate' ? ' selected' : '' ?>><?= $e(ucfirst($level)) ?></option>
                        <?php } ?>
                    </select>
                </label>
                &nbsp;
                <label>Modules <input type="number" name="modules" value="3" min="1" max="10" class="form-control" style="width:80px;display:inline-block"></label>
                &nbsp;
                <label>Lessons in each <input type="number" name="lessons" value="3" min="1" max="5" class="form-control" style="width:80px;display:inline-block"></label>
            </p>
            <p><label for="cc-material"><strong>Your own material</strong> (optional, up to 20,000 characters). If you paste text here, the course follows it and does not add facts from outside. If you leave it empty the AI writes from general knowledge, so check the facts.</label></p>
            <textarea name="material" id="cc-material" rows="5" class="form-control" maxlength="20000"></textarea>
            <p style="margin-top:10px"><button type="submit" class="btn btn-primary">Plan the course</button> <small>First you get a plan (title, modules, lesson titles) that you can change. The lessons are written next, one at a time. The course is created only when you click Create.</small></p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

        <?php if ($openCourses) { ?>
            <h3>Your course drafts in progress</h3>
            <ul>
                <?php foreach ($openCourses as $d) { ?>
                    <li><a href="index.php?r=alms/coursecreator/course&amp;id=<?= (int)$d['id'] ?>">Draft <?= (int)$d['id'] ?></a> <small>(<?= $e($d['created_at']) ?>)</small></li>
                <?php } ?>
            </ul>
        <?php } ?>
        <hr>
    <?php } ?>

    <h2>Help with an existing course</h2>
    <form method="get" action="index.php" class="form-inline" style="margin-bottom:20px">
        <input type="hidden" name="r" value="alms/coursecreator/show">
        <label for="cc-course"><strong>Course</strong></label>
        <select name="course_id" id="cc-course" class="form-control" style="min-width:320px" onchange="this.form.submit()">
            <option value="0">Choose a course...</option>
            <?php foreach ($courses as $c) { ?>
                <option value="<?= (int)$c['id'] ?>"<?= (int)$c['id'] === (int)$courseId ? ' selected' : '' ?>><?= $e($c['name']) ?><?= $c['code'] !== '' ? ' (' . $e($c['code']) . ')' : '' ?></option>
            <?php } ?>
        </select>
        <noscript><button type="submit" class="btn btn-primary">Open</button></noscript>
    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

    <?php if ($overview !== null) { ?>
        <h3><?= $e($overview['course']['name']) ?></h3>

        <form method="post" action="index.php?r=alms/coursecreator/questions" id="cc-form">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">

            <h4>1. Material</h4>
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

            <h4 style="margin-top:20px">2. What to draft</h4>
            <p>
                <label>Questions <input type="number" name="count" value="5" min="3" max="30" class="form-control" style="width:80px;display:inline-block"></label>
                &nbsp;
                <label>Level
                    <select name="level" class="form-control" style="width:auto;display:inline-block">
                        <?php foreach ($levels as $level) { ?>
                            <option value="<?= $e($level) ?>"<?= $level === 'medium' ? ' selected' : '' ?>><?= $e(ucfirst($level)) ?></option>
                        <?php } ?>
                    </select>
                </label>
                &nbsp;
                <button type="submit" class="btn btn-primary">Draft test questions</button>
            </p>
            <p>
                <button type="submit" class="btn btn-default" formaction="index.php?r=alms/coursecreator/outline">Draft description, objectives and outline</button>
            </p>
            <p><small>Drafting can take up to a minute. The AI can make mistakes: check every question and every claim against your material.</small></p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

        <?php if ($unanswered !== null) { ?>
            <h4 style="margin-top:30px">Questions learners asked that the course could not answer</h4>
            <?php if (!$unanswered['keeping']) { ?>
                <p><em>The Course Assistant is not keeping these questions. A super administrator can turn this on (AI usage and limits, "Keep unanswered questions"). Until then nothing is kept.</em></p>
            <?php } elseif (!$unanswered['questions']) { ?>
                <p><em>None are waiting.</em> <small>Questions the Course Assistant cannot answer from this course are kept without the name of who asked, with e-mail addresses, telephone numbers, web addresses and long numbers taken out, for <?= (int)$unanswered['days'] ?> days.</small></p>
            <?php } else { ?>
                <form method="post" action="index.php?r=alms/coursecreator/faqs" id="cc-faqs">
                    <input type="hidden" name="token" value="<?= $e($token) ?>">
                    <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">
                    <p><small>These are kept without the name of who asked, with e-mail addresses, telephone numbers, web addresses and long numbers taken out, and are deleted after <?= (int)$unanswered['days'] ?> days. The most asked come first.</small></p>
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
                    <?php if ($unanswered['total'] > count($unanswered['questions'])) { ?><p><small>Showing the first <?= count($unanswered['questions']) ?> of <?= (int)$unanswered['total'] ?>.</small></p><?php } ?>
                    <p>
                        <button type="submit" class="btn btn-primary">Draft FAQ answers for the ticked questions</button>
                        <button type="submit" class="btn btn-default" formaction="index.php?r=alms/coursecreator/dismissquestions" onclick="return confirm('Set the ticked questions aside? They will not be shown again.');">Set the ticked questions aside</button>
                    </p>
                    <p><small>The AI answers only from the lessons of this course. Where the lessons do not answer a question, it says so and leaves it for you. At most <?= (int)\Plugin\CourseCreator\Service\CourseCreatorService::MAX_FAQ_QUESTIONS ?> questions are drafted at a time.</small></p>
                <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
            <?php } ?>
        <?php } ?>

        <h4 style="margin-top:30px">Earlier drafts</h4>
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
    <?php } ?>
</div>
