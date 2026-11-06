<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'coursecreator');
};
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$c = $draft['content'];
$assets = __DIR__ . '/../../../../../assets/';
$base = $e(\Tangerine365\lib\Get::rel_path('base')) . '/plugins/CourseCreator/assets/';
$scripts = ['cce-core.js', 'cce-blocks.js', 'cce-app.js'];
// every text the editor's scripts show, in the language of the LMS (a script asks for a text by its English words)
$texts = [];
foreach ($scripts as $script) {
    $texts += \Plugin\KnowledgeAssistant\Core\Support\Text::forScript($assets . $script, 'coursecreator');
}
$config = [
    'id' => (int)$draft['id'], 'rev' => (int)$start['rev'], 'outline' => $start['outline'], 'limits' => $start['limits'], 'token' => (string)$token, 'signature' => (string)\Util::getSignature(),
    'scorm' => !empty($scorm), 'scormCourse' => !empty($scorm), 'into' => (int)($c['into_course'] ?? 0), 'replace' => (int)($c['replace_item'] ?? 0), 'aiWrite' => !empty($aiWrite), 'sources' => !empty($start['sources']),
];
echo '<div class="cc-head">' . getContentHeader($tr('Draft course: {title}', ['{title}' => $e($c['title'])]), []) . '<a class="cc-back" href="index.php?r=lms/lomanager/show">&laquo; ' . $tr('Back') . '</a>' . '</div>';
?>
<link rel="stylesheet" href="<?= $base ?>cce.css?v=<?= (int)@filemtime($assets . 'cce.css') ?>">
<p class="ccx-intro"><strong><?= $tr('This is a draft written by an AI. It can be wrong.') ?></strong> <?php if (!empty($c['replace_item'])) { ?><?= $tr('These are the lessons of an item of the course, opened again. Change anything you like: titles, descriptions, lesson text, pictures. Nothing changes in the course until you click') ?> <em><?= $tr('Update the item in the course') ?></em><?= $tr('. Until then the item stays exactly as it is.') ?><?php } elseif (!empty($c['into_course'])) { ?><?= $tr('Change anything you like: titles, descriptions, lesson text. Remove what you do not want, add what is missing. Nothing is added to the course until you click') ?> <em><?= $tr('Add to the course') ?></em><?= $tr('. The lessons are then added as one SCORM package at the end of the learning objects of the course.') ?><?php } else { ?><?= $tr('Change anything you like: titles, descriptions, lesson text. Remove what you do not want, add what is missing. Nothing exists in the LMS until you click') ?> <em><?= $tr('Create the course') ?></em><?= $tr(', and then it is created closed, in preparation status, so learners cannot see it. You can go on editing it afterwards in the course administration.') ?><?php } ?>
    <?= empty($start['sources']) ? '<strong>' . $tr('No source material:') . '</strong> ' . $tr('the AI writes from general knowledge, so check the facts.') : $tr('Following the material you pasted.') ?></p>
<div id="ccx" class="ccx" data-config="<?= $e(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)) ?>" data-texts="<?= $e(json_encode($texts, JSON_UNESCAPED_UNICODE)) ?>">
    <div id="ccx-app"><p class="ccx-loading"><?= $tr('Opening the editor…') ?></p></div>
    <noscript><p class="ccx-error"><?= $tr('The lesson editor needs JavaScript. Turn it on in your browser and reload the page.') ?></p></noscript>
</div>
<form id="ccx-create-form" method="post" action="index.php?r=alms/coursecreator/editorcreate" hidden>
    <input type="hidden" name="token" value="<?= $e($token) ?>">
    <input type="hidden" name="as" value="scorm">
    <input type="hidden" name="scorm_version" value="1.2">
    <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
<?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
<form id="ccx-export-form" method="post" action="index.php?r=alms/coursecreator/editorexport" hidden>
    <input type="hidden" name="token" value="<?= $e($token) ?>">
    <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
    <input type="hidden" name="scorm_version" value="1.2">
<?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
<div class="ccx-footbar">
    <nav class="ccx-footlinks" aria-label="<?= $e($tr('Draft')) ?>">
        <a class="ccx-footlink" href="index.php?r=alms/coursecreator/show"><?= $tr('&laquo; Back') ?></a>
        <a class="ccx-footlink" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>"><?= $tr('Download as text') ?></a>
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
