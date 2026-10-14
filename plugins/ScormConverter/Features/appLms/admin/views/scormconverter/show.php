<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$mb = static function (int $bytes): string {
    return number_format($bytes / 1048576, 0, '.', '');
};
?>
<h1>SCORM Converter</h1>
<hr>

<div class="std_block">
    <p>Turn your videos, audio, PDFs, Word documents, PowerPoint presentations, pictures and text files into a SCORM package. Each file becomes one lesson that tells the LMS when the learner has completed it. Download the package, then upload it to a course as a SCORM learning object, like any other SCORM package.</p>

    <form method="post" action="index.php?r=alms/scormconverter/convert" enctype="multipart/form-data" id="sc-form">
        <input type="hidden" name="token" value="<?= $e($token) ?>">

        <p><label for="sc-files"><strong>Files</strong> (up to <?= (int)$maxFiles ?>, <?= $e($mb($maxBytes)) ?> MB in all; each file becomes one lesson, in this order)</label><br>
            <input type="file" name="files[]" id="sc-files" multiple required accept="<?= $e('.' . implode(',.', $extensions)) ?>"></p>

        <p><label for="sc-title"><strong>Name of the package</strong> (optional)</label><br>
            <input type="text" name="package_title" id="sc-title" class="form-control" maxlength="120" style="max-width:480px"></p>

        <p><label for="sc-titles"><strong>Lesson titles</strong> (optional: one per line, in the order of the files; a line left empty uses the file name)</label><br>
            <textarea name="titles" id="sc-titles" rows="4" class="form-control" style="max-width:480px"></textarea></p>

        <p><label for="sc-version"><strong>SCORM version</strong></label>
            <select name="version" id="sc-version" class="form-control" style="width:auto;display:inline-block">
                <option value="1.2"<?= $version === '1.2' ? ' selected' : '' ?>>SCORM 1.2 (works almost everywhere)</option>
                <option value="2004"<?= $version === '2004' ? ' selected' : '' ?>>SCORM 2004 4th edition</option>
            </select></p>

        <p><button type="submit" class="btn btn-primary" id="sc-go">Convert</button>
            <small id="sc-wait" style="display:none">Converting. Large videos can take several minutes: please keep this page open.</small></p>
    </form>

    <h3>What happens to each kind of file</h3>
    <table class="table table-striped">
        <thead><tr><th>File</th><th>Becomes</th><th>The learner completes it by</th></tr></thead>
        <tbody>
            <tr><td>Video: mp4, webm, ogv<?= $tools['transcode'] ? ', mov, avi, mkv, wmv, flv, 3gp, mpg' : '' ?></td><td>A video player<?= $tools['transcode'] ? '. Other formats are converted to MP4' : '' ?></td><td>Watching at least the set share of it, by playing, not by skipping ahead</td></tr>
            <tr><td>Audio: mp3, m4a, ogg, wav, aac<?= $tools['transcode'] ? ', wma, amr' : '' ?></td><td>An audio player</td><td>Listening, the same way</td></tr>
            <tr><td>PDF</td><td><?= $tools['pdfPages'] ? 'Page pictures, one page at a time (works on phones)' : 'The PDF, shown in the page' ?></td><td><?= $tools['pdfPages'] ? 'Going through every page' : 'Clicking "I have finished reading" after a short time' ?></td></tr>
            <tr><td>Word (docx)</td><td>A web page with headings, lists, tables and pictures</td><td>Scrolling to the end</td></tr>
            <tr><td>PowerPoint (pptx)</td><td>Slides with their text, tables and pictures (not the design or animations)</td><td>Going through every slide</td></tr>
            <tr><td>Picture: png, jpg, gif, webp</td><td>A page with the picture</td><td>Opening it</td></tr>
            <tr><td>Text (txt)</td><td>A web page</td><td>Scrolling to the end</td></tr>
        </tbody>
    </table>
    <?php if (!$tools['transcode']) { ?>
        <p><small>Video formats other than mp4 and webm, and audio other than mp3, m4a, ogg, wav and aac, need the program ffmpeg on the server, which is not installed here. Convert those files to MP4 or MP3 first.</small></p>
    <?php } ?>
    <p><small>Old Word and PowerPoint files (doc, ppt), spreadsheets and web pages are not accepted. Save them as docx, pptx or PDF first.</small></p>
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
