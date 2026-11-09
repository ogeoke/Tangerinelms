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
$mb = static function (int $bytes): string {
    return number_format($bytes / 1048576, 0, '.', '');
};
?>
<?php
echo '<div class="cc-head">' . getContentHeader($tr('SCORM packages from files'), []) . '<a class="cc-back" href="index.php?r=lms/lomanager/show">&laquo; ' . $tr('Back') . '</a>' . '</div>';
?>

<link rel="stylesheet" href="<?= $e(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator.css') ?>">
<div class="std_block cc-page">
    <p><?= $tr('Turn your videos, audio, PDFs, Word documents, PowerPoint presentations, pictures and text files into a SCORM package. Each file becomes one lesson that tells the LMS when the learner has completed it. You can then add the package to a course straight away, or download it and upload it as a SCORM learning object, like any other SCORM package.') ?></p>

    <form method="post" action="index.php?r=alms/scormconverter/convert" enctype="multipart/form-data" id="sc-form">
        <input type="hidden" name="token" value="<?= $e($token) ?>">

        <p><label for="sc-files"><strong><?= $tr('Files') ?></strong> <?= $tr('(up to {files}, {mb} MB in all; each file becomes one lesson, in this order)', ['{files}' => (int)$maxFiles, '{mb}' => $e($mb($maxBytes))]) ?></label><br>
            <input type="file" name="files[]" id="sc-files" multiple required accept="<?= $e('.' . implode(',.', $extensions)) ?>"></p>

        <p><label for="sc-title"><strong><?= $tr('Name of the package') ?></strong> <?= $tr('(optional)') ?></label><br>
            <input type="text" name="package_title" id="sc-title" class="form-control" maxlength="120" style="max-width:480px"></p>

        <p><label for="sc-titles"><strong><?= $tr('Lesson titles') ?></strong> <?= $tr('(optional: one per line, in the order of the files; a line left empty uses the file name)') ?></label><br>
            <textarea name="titles" id="sc-titles" rows="4" class="form-control" style="max-width:480px"></textarea></p>

        <p><label for="sc-version"><strong><?= $tr('SCORM version') ?></strong></label>
            <select name="version" id="sc-version" class="form-control" style="width:auto;display:inline-block">
                <option value="1.2"<?= $version === '1.2' ? ' selected' : '' ?>><?= $tr('SCORM 1.2 (works almost everywhere)') ?></option>
                <option value="2004"<?= $version === '2004' ? ' selected' : '' ?>><?= $tr('SCORM 2004 4th edition') ?></option>
            </select></p>

        <p><button type="submit" class="forma-button" id="sc-go"><?= $tr('Convert') ?></button>
            <small id="sc-wait" style="display:none"><?= $tr('Converting. Large videos can take several minutes: please keep this page open.') ?></small></p>
    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

    <h3><?= $tr('What happens to each kind of file') ?></h3>
    <table class="table table-striped">
        <thead><tr><th><?= $tr('File') ?></th><th><?= $tr('Becomes') ?></th><th><?= $tr('The learner completes it by') ?></th></tr></thead>
        <tbody>
            <tr><td><?= $tools['transcode'] ? $tr('Video: mp4, webm, ogv, mov, avi, mkv, wmv, flv, 3gp, mpg') : $tr('Video: mp4, webm, ogv') ?></td><td><?= $tools['transcode'] ? $tr('A video player. Other formats are converted to MP4') : $tr('A video player') ?></td><td><?= $tr('Watching at least the set share of it, by playing, not by skipping ahead') ?></td></tr>
            <tr><td><?= $tools['transcode'] ? $tr('Audio: mp3, m4a, ogg, wav, aac, wma, amr') : $tr('Audio: mp3, m4a, ogg, wav, aac') ?></td><td><?= $tr('An audio player') ?></td><td><?= $tr('Listening, the same way') ?></td></tr>
            <tr><td><?= $tr('PDF') ?></td><td><?= $tools['pdfPages'] ? $tr('Page pictures, one page at a time (works on phones)') : $tr('The PDF, shown in the page') ?></td><td><?= $tools['pdfPages'] ? $tr('Going through every page') : $tr('Clicking "I have finished reading" after a short time') ?></td></tr>
            <tr><td><?= $tr('Word (docx)') ?></td><td><?= $tr('A web page with headings, lists, tables and pictures') ?></td><td><?= $tr('Scrolling to the end') ?></td></tr>
            <tr><td><?= $tr('PowerPoint (pptx)') ?></td><td><?= $tr('Slides with their text, tables and pictures (not the design or animations)') ?></td><td><?= $tr('Going through every slide') ?></td></tr>
            <tr><td><?= $tr('Picture: png, jpg, gif, webp') ?></td><td><?= $tr('A page with the picture') ?></td><td><?= $tr('Opening it') ?></td></tr>
            <tr><td><?= $tr('Text (txt)') ?></td><td><?= $tr('A web page') ?></td><td><?= $tr('Scrolling to the end') ?></td></tr>
        </tbody>
    </table>
    <?php if (!$tools['transcode']) { ?>
        <p><small><?= $tr('Video formats other than mp4 and webm, and audio other than mp3, m4a, ogg, wav and aac, need the program ffmpeg on the server, which is not installed here. Convert those files to MP4 or MP3 first.') ?></small></p>
    <?php } ?>
    <p><small><?= $tr('Old Word and PowerPoint files (doc, ppt), spreadsheets and web pages are not accepted. Save them as docx, pptx or PDF first.') ?></small></p>
</div>
<script>
    (function () {
        var form = document.getElementById('sc-form');
        if (form) {
            form.addEventListener('submit', function () {
                var button = document.getElementById('sc-go');
                var wait = document.getElementById('sc-wait');
                window.setTimeout(function () {
                    button.disabled = true;
                    wait.style.display = 'inline';
                }, 0);
            });
        }
    })();
</script>
