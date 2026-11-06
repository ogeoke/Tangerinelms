<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
// The test builder: the questions of an AI draft, each one editable (the LMS's own TinyMCE for the texts), the options of the test, and the button that
// makes the test in the course (or adds the questions to the test the author came from).
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'coursecreator');
};
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$c = $draft['content'];
$assets = __DIR__ . '/../../../../../assets/';
$base = $e(\Tangerine365\lib\Get::rel_path('base')) . '/plugins/CourseCreator/assets/';
$scripts = ['cce-core.js', 'cce-blocks.js', 'cct.js'];
$texts = [];
foreach ($scripts as $script) {
    $texts += \Plugin\KnowledgeAssistant\Core\Support\Text::forScript($assets . $script, 'coursecreator');
}
$target = (int)($c['target'] ?? 0);
$word = static function (string $key, string $fallback): string {
    $text = (string)\Lang::t($key, 'test');

    return $text !== '' && $text !== $key ? $text : $fallback;
};
$config = [
    'id' => (int)$draft['id'], 'token' => (string)$token, 'signature' => (string)\Util::getSignature(), 'rev' => 0,
    'questions' => \Plugin\CourseCreator\Test\Questions::ofDraft($c),
    'title' => (string)($c['test_title'] ?? ''),
    'defaultTitle' => mb_substr('Test: ' . (string)($draft['course']['name'] ?? ''), 0, 120),
    'options' => (object)($c['test_options'] ?? []),
    'target' => $target,
    'made' => count((array)($c['tests'] ?? [])),
    'maxQuestions' => \Plugin\CourseCreator\Test\Questions::MAX_QUESTIONS,
    'words' => ['true' => $word('_TRUE', 'True'), 'false' => $word('_FALSE', 'False')],
];
echo '<div class="cc-head">' . getContentHeader($target > 0 ? $tr('Questions for the test') : $tr('Build a test'), []) . '<a class="cc-back" href="index.php?r=alms/coursecreator/show&amp;course_id=' . (int)$draft['course_id'] . '">&laquo; ' . $tr('Back') . '</a></div>';
?>
<link rel="stylesheet" href="<?= $base ?>cce.css?v=<?= (int)@filemtime($assets . 'cce.css') ?>">
<p class="ccx-intro"><strong><?= $tr('This is a draft written by an AI. It can be wrong.') ?></strong> <?= $tr('Change anything you like: the questions, the answers, which answer is right. Add the questions you miss and remove the ones you do not want. Nothing exists in the LMS until you click the button at the bottom.') ?></p>
<?php if (!empty($c['tests'])) { ?>
<p class="ccx-intro"><strong><?= $tr('Already put in a test:') ?></strong>
    <?php foreach ($c['tests'] as $made) { ?>"<?= $e($made['title']) ?>" (<?= (int)$made['questions'] === 1 ? $tr('1 question') : $tr('{n} questions', ['{n}' => (int)$made['questions']]) ?>, <?= $e($made['at']) ?>)&nbsp; <?php } ?>
    <a href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$draft['course_id'] ?>"><?= $tr('Open the course') ?></a></p>
<?php } ?>
<div id="ccx" class="ccx" data-config="<?= $e(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)) ?>" data-texts="<?= $e(json_encode($texts, JSON_UNESCAPED_UNICODE)) ?>">
    <div id="ccx-app"><p class="ccx-loading"><?= $tr('Opening the test builder…') ?></p></div>
    <noscript><p class="ccx-error"><?= $tr('The test builder needs JavaScript. Turn it on in your browser and reload the page.') ?></p></noscript>
</div>
<form id="cct-make" method="post" action="index.php?r=alms/coursecreator/addtotest" hidden>
    <input type="hidden" name="token" value="<?= $e($token) ?>">
    <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
    <input type="hidden" name="title" value="">
<?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
<div class="ccx-footbar">
    <nav class="ccx-footlinks" aria-label="<?= $e($tr('Draft')) ?>">
        <a class="ccx-footlink" href="index.php?r=alms/coursecreator/show&amp;course_id=<?= (int)$draft['course_id'] ?>"><?= $tr('&laquo; Back') ?></a>
        <a class="ccx-footlink" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>"><?= $tr('Download text') ?></a>
        <a class="ccx-footlink" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>&amp;format=csv"><?= $tr('Download CSV') ?></a>
    </nav>
    <form method="post" class="ccx-footdiscard" action="index.php?r=alms/coursecreator/discard" onsubmit="return confirm(<?= $e(json_encode($tr('Discard this draft? The text is deleted from the draft.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>);">
        <input type="hidden" name="token" value="<?= $e($token) ?>">
        <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
        <button type="submit" class="ccx-footbtn"><?= $tr('Discard this draft') ?></button>
    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
</div>
<?php foreach ($scripts as $script) { ?>
<script src="<?= $base . $script ?>?v=<?= (int)@filemtime($assets . $script) ?>" defer></script>
<?php } ?>
