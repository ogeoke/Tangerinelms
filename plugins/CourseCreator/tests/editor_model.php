<?php
// Usage: php plugins/CourseCreator/tests/editor_model.php
// What the lesson editor does to a course draft (Draft\Editor): lesson ids, the blocks of a lesson (also from an older text lesson), its pictures, videos
// and files, the removal of what no block uses, and the saving of the outline. No database, no files, no browser.

define('IN_TANGERINE365', 1);
spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\CourseCreator\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

use Plugin\CourseCreator\Blocks\Blocks;
use Plugin\CourseCreator\Draft\CourseDraft;
use Plugin\CourseCreator\Draft\Editor;

$passed = 0;
$failed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        ++$passed;
    } else {
        ++$failed;
        echo "FAIL: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

$I1 = '1111111111111111';
$I2 = '2222222222222222';
$V1 = '3333333333333333';
$F1 = '4444444444444444';
$long = str_repeat('Words that make a lesson long enough to count as written. ', 3);

$draft = ['title' => 'Safety', 'description' => 'A course.', 'objectives' => ['a', 'b', 'c'], 'modules' => [
    ['title' => 'Module one', 'lessons' => [
        ['title' => 'Evacuation', 'summary' => 'How to leave.', 'body' => "## Exits\n\nUse the **nearest** exit.\n\n- walk\n- do not run\n\nMeet at the point.", 'images' => [['key' => $I1, 'alt' => 'A door', 'subject' => '', 'source' => 'upload', 'after' => 1], ['key' => '', 'alt' => '', 'subject' => 'empty place', 'source' => 'ai', 'after' => 0]], 'files' => [['key' => $F1, 'name' => 'Plan', 'ext' => 'pdf', 'file' => 'plan.pdf', 'size' => 900]]],
        ['title' => 'Alarms', 'summary' => '', 'body' => ''],
    ]],
    ['title' => 'Module two', 'lessons' => [['title' => 'Fire', 'summary' => '', 'body' => $long]]],
]];

// --- ids
$d = Editor::ensureIds($draft);
$lids = [$d['modules'][0]['lessons'][0]['lid'], $d['modules'][0]['lessons'][1]['lid'], $d['modules'][1]['lessons'][0]['lid']];
check('ids: every lesson gets a valid, different id', count(array_unique($lids)) === 3 && count(array_filter($lids, [Editor::class, 'validLessonId'])) === 3);
check('ids: an id a lesson has is kept', Editor::ensureIds($d) === $d);
$dup = $draft;
$dup['modules'][0]['lessons'][0]['lid'] = 'abcdef01';
$dup['modules'][0]['lessons'][1]['lid'] = 'abcdef01';
$dup = Editor::ensureIds($dup);
check('ids: a repeated id is made different', $dup['modules'][0]['lessons'][0]['lid'] !== $dup['modules'][0]['lessons'][1]['lid']);
check('ids: find gives the place of a lesson', Editor::find($d, $lids[2]) === [1, 0] && Editor::find($d, 'ffffffff') === null && Editor::find($d, '') === null);
check('rev: starts at 0 and goes up by one', Editor::rev($draft) === 0 && Editor::rev(Editor::bump(Editor::bump($draft))) === 2);

// --- an older lesson read as blocks
$lesson = $d['modules'][0]['lessons'][0];
$blocks = Editor::lessonBlocks($lesson);
check('older lesson: heading, text, list, text, with the picture after the first block and the file at the end', array_column($blocks, 'type') === ['heading', 'image', 'text', 'list', 'text', 'file'], json_encode(array_column($blocks, 'type')));
check('older lesson: the picture block keeps its key and alt', $blocks[1]['key'] === $I1 && $blocks[1]['alt'] === 'A door');
check('older lesson: the file block keeps its key and name', $blocks[5]['key'] === $F1 && $blocks[5]['name'] === 'Plan');
check('older lesson: a place for an AI picture that was never made is not a block', count(array_filter($blocks, static function ($b) { return $b['type'] === 'image'; })) === 1);
check('older lesson: bold text keeps its bold', strpos($blocks[2]['html'], '<strong>nearest</strong>') !== false);
check('older lesson: an empty lesson has no blocks', Editor::lessonBlocks($d['modules'][0]['lessons'][1]) === []);
$first = Editor::lessonBlocks($lesson);
$withBlocks = $lesson;
$withBlocks['blocks'] = $first;
check('older lesson: once a lesson has blocks they are the lesson (reading again gives the same)', Editor::lessonBlocks($withBlocks) === $first);
$withBlocks['blocks'] = [];
check('a lesson whose blocks were all removed stays empty (it is not read from its text again)', Editor::lessonBlocks($withBlocks) === []);
$tampered = $lesson;
$tampered['blocks'] = [['type' => 'image', 'key' => 'ffffffffffffffff'], ['type' => 'video', 'source' => 'upload', 'key' => $I1]];
$t = Editor::lessonBlocks($tampered);
check('reading blocks: a key the lesson does not have is not trusted', $t[0]['key'] === '' && $t[1]['key'] === '');

// --- media of a lesson
$m = Editor::mediaKeys($lesson);
check('media: the keys of the pictures (not the empty places), videos and files', $m['image'] === [$I1] && $m['video'] === [] && $m['file'] === [$F1], json_encode($m));
$lesson2 = Editor::addMedia($lesson, 'video', ['key' => $V1, 'name' => 'tour.mp4', 'ext' => 'webm', 'size' => 5000]);
$lesson2 = Editor::addMedia($lesson2, 'image', ['key' => $I2, 'alt' => 'x']);
check('media: addMedia registers a video, a picture', Editor::mediaKeys($lesson2)['video'] === [$V1] && Editor::mediaKeys($lesson2)['image'] === [$I1, $I2] && Editor::videos($lesson2)[0]['ext'] === 'webm');
check('media: a video with a bad key or other fields is not listed', Editor::videos(['videos' => [['key' => '../x'], ['key' => 'zz'], 'junk', ['key' => $V1, 'ext' => 'exe', 'size' => '12']]]) === [['key' => $V1, 'name' => '', 'ext' => 'mp4', 'size' => 12, 'orphan_since' => 0]]);

// --- saving the blocks of a lesson
$now = 1000000;
$send = [
    ['id' => 'a0000001', 'type' => 'heading', 'text' => 'New title', 'level' => 2],
    ['id' => 'a0000002', 'type' => 'text', 'html' => 'Hello <b>there</b> <script>x()</script>'],
    ['id' => 'a0000003', 'type' => 'video', 'source' => 'upload', 'key' => $V1],
    ['id' => 'a0000004', 'type' => 'image', 'key' => $I2, 'alt' => 'two'],
];
[$saved, $gone] = Editor::setLesson($lesson2, 'Evacuation v2', 'Short.', $send, $now);
check('save: the blocks are rebuilt (the script is gone)', array_column($saved['blocks'], 'type') === ['heading', 'text', 'video', 'image'] && strpos($saved['blocks'][1]['html'], 'script') === false);
check('save: title and summary are set', $saved['title'] === 'Evacuation v2' && $saved['summary'] === 'Short.');
check('save: the plain text of the lesson follows the blocks', strpos($saved['body'], '## New title') === 0 && strpos($saved['body'], 'Hello there') !== false);
check('save: a picture and a file that no block uses are marked, not removed yet', empty($gone['image']) && empty($gone['file']) && Editor::mediaKeys($saved)['image'] === [$I1, $I2] && Editor::mediaKeys($saved)['file'] === [$F1]);
$orph = array_values(array_filter($saved['images'], static function ($r) use ($I1) { return $r['key'] === $I1; }))[0];
check('save: the mark is the time it was first found unused', $orph['orphan_since'] === $now);
[$saved2, $gone2] = Editor::setLesson($saved, null, null, $send, $now + 60);
$orph2 = array_values(array_filter($saved2['images'], static function ($r) use ($I1) { return $r['key'] === $I1; }))[0];
check('save: the mark is not moved by a later save, nothing is removed before the time is up', $orph2['orphan_since'] === $now && empty($gone2['image']) && empty($gone2['file']));
[$saved3, $gone3] = Editor::setLesson($saved2, null, null, $send, $now + Editor::ORPHAN_SECONDS + 1);
check('save: after the time is up the unused picture and file are removed and reported', $gone3['image'] === [$I1] && $gone3['file'] === [$F1] && Editor::mediaKeys($saved3)['image'] === [$I2] && Editor::mediaKeys($saved3)['file'] === [], json_encode($gone3));
$undo = $send;
$undo[] = ['id' => 'a0000005', 'type' => 'image', 'key' => $I1, 'alt' => 'back'];
[$saved4, $gone4] = Editor::setLesson($saved, null, null, $undo, $now + 120);
check('save: a block that uses the picture again (an undo) clears its mark and the picture is kept', empty($gone4['image']) && !isset(array_values(array_filter($saved4['images'], static function ($r) use ($I1) { return $r['key'] === $I1; }))[0]['orphan_since']) && (array_column($saved4['blocks'], 'key', 'id')['a0000005'] ?? '') === $I1);
[$saved5] = Editor::setLesson($lesson2, null, null, [['type' => 'image', 'key' => $I2, 'id' => 'a0000009']], $now);
check('save: a title that is not given is kept; an empty title is not allowed', $saved5['title'] === 'Evacuation' && Editor::setLesson($lesson2, '   ', null, [], $now)[0]['title'] === 'Evacuation');
check('save: a title is made safe for the LMS (no quotes, no tags)', Editor::setLesson($lesson2, "<b>It's \"x\"</b>", null, [], $now)[0]['title'] === 'It’s ”x”');
[$none] = Editor::setLesson($lesson2, null, null, [], $now);
check('save: no blocks gives an empty text', $none['blocks'] === [] && $none['body'] === '');
check('save: an old single "image" field is dropped', !array_key_exists('image', Editor::setLesson(['title' => 't', 'image' => ['key' => $I1]] + $lesson2, null, null, [], $now)[0]));
$bigBlocks = array_fill(0, 60, ['type' => 'text', 'html' => str_repeat('word ', 1200)]);
check('save: the plain text is at most the draft limit', mb_strlen(Editor::setLesson($lesson2, null, null, $bigBlocks, $now)[0]['body']) <= CourseDraft::MAX_BODY);

// --- the outline
$o = Editor::outline($d);
check('outline: title, modules and lessons with their ids and whether they are written', $o['title'] === 'Safety' && count($o['modules']) === 2 && $o['modules'][0]['lessons'][0]['lid'] === $lids[0] && $o['modules'][0]['lessons'][0]['written'] === true && $o['modules'][0]['lessons'][1]['written'] === false && $o['modules'][1]['lessons'][0]['written'] === true);
check('outline: it carries no lesson content', strpos(json_encode($o), 'nearest') === false);
$post = [
    'title' => 'Safety at work', 'description' => "Line one.\n\nIt's \"quoted\".", 'objectives' => "- one\n2. two\n\none\nthree",
    'modules' => [
        ['title' => 'Module two renamed', 'lessons' => [['lid' => $lids[2], 'title' => 'Fire (moved up)', 'summary' => 'Burns.'], ['lid' => '', 'title' => 'Brand new', 'summary' => '']]],
        ['title' => 'Module one', 'lessons' => [['lid' => $lids[0], 'title' => 'Evacuation', 'summary' => 'How to leave.']]],
    ],
];
[$r, $removed] = Editor::restructure($d, $post);
check('restructure: the modules and lessons are in the order sent', array_column($r['modules'], 'title') === ['Module two renamed', 'Module one'] && array_column($r['modules'][0]['lessons'], 'title') === ['Fire (moved up)', 'Brand new']);
check('restructure: a lesson that moved keeps all its content', $r['modules'][0]['lessons'][0]['body'] === $long && $r['modules'][0]['lessons'][0]['lid'] === $lids[2] && $r['modules'][1]['lessons'][0]['images'][0]['key'] === $I1 && $r['modules'][1]['lessons'][0]['files'][0]['key'] === $F1);
check('restructure: a lesson with no known id is new and empty, with its own id', $r['modules'][0]['lessons'][1]['body'] === '' && Editor::validLessonId($r['modules'][0]['lessons'][1]['lid']) && !in_array($r['modules'][0]['lessons'][1]['lid'], $lids, true));
[$mine] = Editor::restructure($d, ['modules' => [['title' => 'M', 'lessons' => [['lid' => 'c0ffee01', 'title' => 'Made in the editor'], ['lid' => 'c0ffee01', 'title' => 'Same id twice'], ['lid' => $lids[0], 'title' => 'Evacuation']]]]]);
check('restructure: a new lesson keeps the valid id the editor gave it; the same id twice is taken once; a lesson\'s own id is not taken for a new one', $mine['modules'][0]['lessons'][0]['lid'] === 'c0ffee01' && $mine['modules'][0]['lessons'][1]['lid'] !== 'c0ffee01' && Editor::validLessonId($mine['modules'][0]['lessons'][1]['lid']) && $mine['modules'][0]['lessons'][2]['lid'] === $lids[0] && $mine['modules'][0]['lessons'][2]['body'] !== '');
check('restructure: a lesson that is not sent is removed and its media are reported', Editor::find($r, $lids[1]) === null && $removed === ['image' => [], 'video' => [], 'file' => []]);
[$r2, $removed2] = Editor::restructure($d, ['modules' => [['title' => 'Only', 'lessons' => [['lid' => $lids[1], 'title' => 'Alarms']]]]]);
check('restructure: removing the lesson that has media reports its picture and file', $removed2['image'] === [$I1] && $removed2['file'] === [$F1] && count($r2['modules']) === 1, json_encode($removed2));
check('restructure: title, description and objectives are made safe', $r['title'] === 'Safety at work' && $r['description'] === "Line one.\n\nIt’s ”quoted”." && $r['objectives'] === ['one', 'two', 'three'], json_encode([$r['description'], $r['objectives']]));
[$keep] = Editor::restructure($d, ['modules' => [['title' => 'M', 'lessons' => [['lid' => $lids[0], 'title' => 'T']]]]]);
check('restructure: fields that are not sent are not changed', $keep['title'] === 'Safety' && $keep['description'] === 'A course.' && $keep['objectives'] === ['a', 'b', 'c']);
[$twice] = Editor::restructure($d, ['modules' => [['title' => 'M', 'lessons' => [['lid' => $lids[0], 'title' => 'First'], ['lid' => $lids[0], 'title' => 'Again']]]]]);
check('restructure: one lesson id sent twice makes one lesson and one new', count($twice['modules'][0]['lessons']) === 2 && $twice['modules'][0]['lessons'][0]['body'] !== '' && $twice['modules'][0]['lessons'][1]['body'] === '');
$many = ['modules' => array_fill(0, 30, ['title' => 'm', 'lessons' => array_fill(0, 30, ['lid' => '', 'title' => 'l'])])];
[$big] = Editor::restructure($d, $many);
check('restructure: at most 10 modules and 8 lessons in each', count($big['modules']) === CourseDraft::MAX_MODULES && count($big['modules'][0]['lessons']) === CourseDraft::MAX_LESSONS);
[$junk] = Editor::restructure($d, ['modules' => ['x', 5, null, ['title' => '', 'lessons' => ['y', ['title' => '']]]]]);
check('restructure: junk entries are skipped; empty titles become placeholders', count($junk['modules']) === 1 && $junk['modules'][0]['title'] === 'Untitled module' && $junk['modules'][0]['lessons'][0]['title'] === 'Untitled lesson');
check('restructure: a lesson title is made safe', Editor::restructure($d, ['modules' => [['title' => 'M', 'lessons' => [['lid' => '', 'title' => "<i>It's</i>"]]]]])[0]['modules'][0]['lessons'][0]['title'] === 'It’s');

// --- a text the AI wrote
$aiLesson = Editor::addMedia(Editor::addMedia($lesson, 'video', ['key' => $V1, 'name' => 'v', 'ext' => 'mp4', 'size' => 9]), 'image', ['key' => $I2]);
$aiLesson['blocks'] = [['id' => 'd0000001', 'type' => 'text', 'html' => 'old text'], ['id' => 'd0000002', 'type' => 'video', 'source' => 'upload', 'key' => $V1], ['id' => 'd0000003', 'type' => 'image', 'key' => $I2], ['id' => 'd0000004', 'type' => 'tabs', 'items' => [['title' => 'T', 'html' => 'h']]], ['id' => 'd0000005', 'type' => 'divider']];
$aiText = "## New heading\n\nA new **paragraph**.\n\n- one\n- two";
$written = Editor::withAiText($aiLesson, $aiText);
check('ai text: the text blocks are the new text; the video, picture and tabs the author made stay after it', array_column($written['blocks'], 'type') === ['heading', 'text', 'list', 'video', 'image', 'tabs'], json_encode(array_column($written['blocks'], 'type')));
check('ai text: the old text and the divider are gone, the media blocks keep their keys', strpos(json_encode($written['blocks']), 'old text') === false && Blocks::usedMedia($written['blocks'])['video'] === [$V1] && Blocks::usedMedia($written['blocks'])['image'] === [$I2]);
check('ai text: the lesson\'s plain text is the text the AI wrote', $written['body'] === $aiText);
check('ai text: a text lesson with no blocks yet gets its blocks from the AI text (its picture stays)', array_column(Editor::withAiText($lesson, $aiText)['blocks'], 'type') === ['heading', 'text', 'list', 'image', 'file']);

// the whole round: a draft written by the AI as text, opened, edited, saved, and read again
$opened = Editor::ensureIds($draft);
$ls = $opened['modules'][0]['lessons'][0];
[$ls] = Editor::setLesson($ls, null, null, Editor::lessonBlocks($ls), $now);
check('round trip: opening a text lesson and saving it again keeps its picture and its file in use', Blocks::usedMedia($ls['blocks'])['image'] === [$I1] && Blocks::usedMedia($ls['blocks'])['file'] === [$F1] && empty(array_filter($ls['images'], static function ($r) { return !empty($r['orphan_since']); })));

echo $failed === 0 ? "all editor model checks passed ($passed)\n" : "$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
