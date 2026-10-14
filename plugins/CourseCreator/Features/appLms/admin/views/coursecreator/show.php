<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$kinds = ['questions' => 'Test questions', 'outline' => 'Description and outline'];
?>
<h1>Course Creator (AI)</h1>
<hr>

<div class="std_block">
    <p>Pick a course and the lessons to write from. The AI drafts test questions, or a description with learning objectives and an outline, using only the text of those lessons. A draft is never put into a test or a course by itself: you read it, then download or use it.</p>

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
    </form>

    <?php if ($overview !== null) { ?>
        <h2><?= $e($overview['course']['name']) ?></h2>

        <form method="post" action="index.php?r=alms/coursecreator/questions" id="cc-form">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">

            <h3>1. Material</h3>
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

            <h3 style="margin-top:20px">2. What to draft</h3>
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
        </form>

        <h3 style="margin-top:30px">Earlier drafts</h3>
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
