<?php
// The Course Creator's lesson editor on real databases: the draft kept as JSON (a long lesson with every kind of block and text in many scripts), the
// rev check, the uploads of a picture, a video and a file into real files, what is served back to the author, the clean-up of what no block uses, and the
// separation of administrators and tenants. INVENTED data only; no AI, no browser. Usage (DB_* set): php run_lesson_editor.php
require __DIR__ . '/harness.php';

use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Draft\Editor;
use Plugin\CourseCreator\Image\ImageStore;
use Plugin\CourseCreator\Service\LessonEditor;
use Plugin\CourseCreator\Service\RevisionConflict;

wipe();
Seed::exec('DELETE FROM coursecreator_drafts');
$W = world('m', null);
$god = $W['god'];
$adm = $W['adm'];
set_tenant(null);
set_user($god, ADMIN_GROUP_GODADMIN);
$tmp = sys_get_temp_dir() . '/cc_lesson_editor_' . getmypid();
@mkdir($tmp, 0777, true);
register_shutdown_function(static function () use ($tmp) { exec('rm -rf ' . escapeshellarg($tmp)); Seed::exec('DELETE FROM coursecreator_drafts'); });
$A = 'lesson editor';
$repo = new DraftRepository();
$images = new ImageStore($tmp . '/d', $tmp . '/p');
$now = 7000000;
$editor = new LessonEditor($repo, $images, static function () use (&$now) { return $now; });
$mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat('V', 4000);
$pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF";
$png = (static function () { $im = imagecreatetruecolor(300, 200); imagefill($im, 0, 0, imagecolorallocate($im, 20, 120, 60)); ob_start(); imagepng($im); return (string)ob_get_clean(); })();
$up = static function (string $name, string $bytes) use ($tmp): array {
    $p = $tmp . '/u_' . bin2hex(random_bytes(4));
    file_put_contents($p, $bytes);

    return ['name' => $name, 'tmp_name' => $p, 'size' => strlen($bytes), 'error' => UPLOAD_ERR_OK];
};
$content = ['title' => 'Safety', 'description' => 'A course.', 'objectives' => ['a', 'b', 'c'], 'modules' => [
    ['title' => 'Module one', 'lessons' => [['title' => 'Evacuation', 'summary' => '', 'body' => "## Exits\n\nUse the **nearest** exit.\n\n- walk\n- do not run"], ['title' => 'Alarms', 'summary' => '', 'body' => '']]],
    ['title' => 'Module two', 'lessons' => [['title' => 'Fire', 'summary' => '', 'body' => 'x']]],
]];
$id = $repo->save(0, 'course', $god, $content, ['pasted' => false, 'lessons' => []]);

check($A, 'opening a draft gives lesson ids and keeps them in the database, so they are the same next time', function () use ($editor, $repo, $id, $god) {
    $o = $editor->open($god, $id);
    $row = $repo->find($id)['content'];
    $lids = [$row['modules'][0]['lessons'][0]['lid'] ?? '', $row['modules'][0]['lessons'][1]['lid'] ?? '', $row['modules'][1]['lessons'][0]['lid'] ?? ''];

    return count(array_filter($lids, [Editor::class, 'validLessonId'])) === 3 && $o['outline']['modules'][0]['lessons'][0]['lid'] === $lids[0] && $editor->open($god, $id)['outline'] === $o['outline'] ? true : json_encode($lids);
});
$lid = $repo->find($id)['content']['modules'][0]['lessons'][0]['lid'];
$lid2 = $repo->find($id)['content']['modules'][1]['lessons'][0]['lid'];

$texts = ['Plain English text.', 'Café crème brûlée — “quotes” and ‘marks’', 'Ελληνικά και Русский текст', '日本語のテキスト 中文文本', 'العربية והעברית', 'Zażółć gęślą jaźń', "Line one<br>Line two"];
check($A, 'a long lesson with every kind of block and text in many scripts is saved and read back exactly', function () use ($editor, $repo, $id, $god, $lid, $texts) {
    $blocks = [];
    foreach ($texts as $i => $t) {
        $blocks[] = ['id' => sprintf('b%07d', $i), 'type' => 'text', 'html' => $t . ' <b>bold</b> <a href="https://example.com/?a=1&b=2">link</a>'];
    }
    $blocks[] = ['id' => 'c0000001', 'type' => 'heading', 'text' => 'Ünïcödé heading'];
    $blocks[] = ['id' => 'c0000002', 'type' => 'list', 'style' => 'number', 'items' => ['one', 'two', 'three']];
    $blocks[] = ['id' => 'c0000003', 'type' => 'accordion', 'items' => [['title' => 'T1', 'html' => 'B1'], ['title' => 'T2', 'html' => 'B2']]];
    $blocks[] = ['id' => 'c0000004', 'type' => 'check', 'question' => 'Q?', 'options' => [['text' => 'yes', 'correct' => true], ['text' => 'no', 'correct' => false]], 'explanation' => 'Because'];
    $blocks[] = ['id' => 'c0000005', 'type' => 'video', 'source' => 'link', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Tour', 'caption' => 'Cap'];
    $saved = $editor->saveLesson($god, $id, 0, $lid, 'Évacuation', 'Résumé.', $blocks);
    $back = $repo->find($id)['content']['modules'][0]['lessons'][0];
    foreach ($texts as $i => $t) {
        if (strpos($back['blocks'][$i]['html'], explode('<br>', $t)[0]) === false) {
            return 'block ' . $i . ' came back as ' . $back['blocks'][$i]['html'];
        }
    }

    return $saved['rev'] === 1 && $back['title'] === 'Évacuation' && count($back['blocks']) === count($blocks) && $back['blocks'][11]['provider'] === 'youtube' && $back['blocks'][11]['vid'] === 'dQw4w9WgXcQ' ? true : json_encode(array_column($back['blocks'], 'type'));
});
check($A, 'a lesson of 60 blocks of 5000 characters (about 300 KB of JSON) is kept whole', function () use ($editor, $repo, $id, $god, $lid) {
    $rev = Editor::rev($repo->find($id)['content']);
    $blocks = [];
    for ($i = 0; $i < 60; ++$i) {
        $blocks[] = ['type' => 'text', 'html' => str_repeat(sprintf('Word%02d ', $i), 700)];
    }
    $editor->saveLesson($god, $id, $rev, $lid, null, null, $blocks);
    $back = $repo->find($id)['content']['modules'][0]['lessons'][0]['blocks'];

    return count($back) === 60 && strlen($back[59]['html']) > 4000 && strpos($back[59]['html'], 'Word59') === 0 && strlen(json_encode($back)) > 250000 ? true : count($back) . ' blocks, ' . strlen(json_encode($back)) . ' bytes';
});
check($A, 'a stale rev is refused and the database is not changed', function () use ($editor, $repo, $id, $god, $lid) {
    $before = json_encode($repo->find($id)['content']);
    try {
        $editor->saveLesson($god, $id, 0, $lid, 'Overwritten', null, []);

        return 'not refused';
    } catch (RevisionConflict $e) {
        return json_encode($repo->find($id)['content']) === $before ? true : 'changed';
    }
});
check($A, 'two saves with the right rev one after the other both work, and the rev counts them', function () use ($editor, $repo, $id, $god, $lid) {
    $rev = Editor::rev($repo->find($id)['content']);
    $a = $editor->saveLesson($god, $id, $rev, $lid, null, null, [['type' => 'text', 'html' => 'first']]);
    $b = $editor->saveLesson($god, $id, $a['rev'], $lid, null, null, [['type' => 'text', 'html' => 'second']]);

    return $b['rev'] === $rev + 2 && $repo->find($id)['content']['modules'][0]['lessons'][0]['blocks'][0]['html'] === 'second' ? true : json_encode([$a['rev'], $b['rev']]);
});

// ---- uploads into real files
$media = [];
check($A, 'a picture, a video and a file are kept as files of the draft and listed in the lesson in the database', function () use ($editor, $repo, $id, $god, $lid, $up, $png, $mp4, $pdf, $images, &$media) {
    $media['image'] = $editor->upload($god, $id, $lid, 'image', $up('door.png', $png));
    $media['video'] = $editor->upload($god, $id, $lid, 'video', $up('tour.mp4', $mp4));
    $media['file'] = $editor->upload($god, $id, $lid, 'file', $up('guide.pdf', $pdf));
    $row = $repo->find($id)['content']['modules'][0]['lessons'][0];
    $keys = Editor::mediaKeys($row);

    return in_array($media['image']['key'], $keys['image'], true) && in_array($media['video']['key'], $keys['video'], true) && in_array($media['file']['key'], $keys['file'], true)
        && $images->has($id, $media['image']['key']) && $images->videoPath($id, $media['video']['key'], 'mp4') !== null && $images->readFile($id, $media['file']['key']) === $pdf ? true : json_encode($keys);
});
check($A, 'the media are served back to the author, byte for byte', function () use ($editor, $id, $god, $media, $mp4, $pdf) {
    $i = $editor->media($god, $id, 'image', $media['image']['key']);
    $v = $editor->media($god, $id, 'video', $media['video']['key']);
    $f = $editor->media($god, $id, 'file', $media['file']['key']);

    return substr($i['bytes'], 0, 3) === "\xFF\xD8\xFF" && md5_file($v['path']) === md5($mp4) && $f['bytes'] === $pdf && $f['name'] === 'guide.pdf' ? true : 'wrong';
});
check($A, 'a block that uses them goes into the page the preview shows', function () use ($editor, $repo, $id, $god, $lid, $media) {
    $rev = Editor::rev($repo->find($id)['content']);
    $editor->saveLesson($god, $id, $rev, $lid, null, null, [['id' => 'd0000001', 'type' => 'image', 'key' => $media['image']['key'], 'alt' => 'Door'], ['id' => 'd0000002', 'type' => 'video', 'source' => 'upload', 'key' => $media['video']['key']], ['id' => 'd0000003', 'type' => 'file', 'key' => $media['file']['key'], 'name' => 'Guide']]);
    $html = $editor->preview($god, $id, $lid, static function (string $kind, string $key) { return '/m/' . $kind . '/' . $key; });

    return strpos($html, '/m/image/' . $media['image']['key']) !== false && strpos($html, '/m/video/' . $media['video']['key']) !== false && strpos($html, 'Guide') !== false ? true : substr($html, 0, 300);
});
check($A, 'media nobody uses any more are kept for fifteen minutes (an undo finds them) and then removed from the lesson and from the disk', function () use ($editor, $repo, $id, $god, $lid, $media, $images, &$now) {
    $rev = Editor::rev($repo->find($id)['content']);
    $r = $editor->saveLesson($god, $id, $rev, $lid, null, null, [['id' => 'd0000001', 'type' => 'text', 'html' => 'only text now']]);
    $kept = $images->has($id, $media['image']['key']) && $images->videoPath($id, $media['video']['key'], 'mp4') !== null;
    $now += Editor::ORPHAN_SECONDS + 1;
    $r2 = $editor->saveLesson($god, $id, $r['rev'], $lid, null, null, [['id' => 'd0000001', 'type' => 'text', 'html' => 'only text now']]);
    $row = $repo->find($id)['content']['modules'][0]['lessons'][0];

    return $kept && !$images->has($id, $media['image']['key']) && $images->videoPath($id, $media['video']['key'], 'mp4') === null && $images->readFile($id, $media['file']['key']) === null && empty($row['images']) && empty($row['videos']) && empty($row['files']) ? true : json_encode(array_keys($row));
});
check($A, 'a refused file (a program called .mp4) leaves nothing on the disk or in the database', function () use ($editor, $repo, $id, $god, $lid, $up, $tmp) {
    $before = json_encode($repo->find($id)['content']);
    $files = count(glob($tmp . '/d/' . $id . '/*'));
    try {
        $editor->upload($god, $id, $lid, 'video', $up('x.mp4', 'MZ' . str_repeat('x', 200)));

        return 'accepted';
    } catch (InvalidArgumentException $e) {
        return json_encode($repo->find($id)['content']) === $before && count(glob($tmp . '/d/' . $id . '/*')) === $files ? true : 'left something';
    }
});

// ---- the outline
check($A, 'the outline is saved: a lesson moved to another module keeps its blocks, a new lesson is empty, a lesson left out is removed with its files', function () use ($editor, $repo, $id, $god, $lid, $lid2, $up, $png, $images) {
    $held = $editor->upload($god, $id, $lid2, 'image', $up('a.png', $png));
    $rev = Editor::rev($repo->find($id)['content']);
    $c = $repo->find($id)['content'];
    $alarms = $c['modules'][0]['lessons'][1]['lid'];
    $out = $editor->saveOutline($god, $id, $rev, ['title' => 'Safety at work', 'modules' => [
        ['title' => 'Only module', 'lessons' => [['lid' => $lid, 'title' => 'Évacuation'], ['lid' => 'c0ffee01', 'title' => 'Brand new'], ['lid' => $alarms, 'title' => 'Alarms']]],
    ]]);
    $row = $repo->find($id)['content'];

    return count($row['modules']) === 1 && $row['title'] === 'Safety at work' && Editor::find($row, $lid2) === null && !$images->has($id, $held['key']) && $row['modules'][0]['lessons'][1]['lid'] === 'c0ffee01' && $row['modules'][0]['lessons'][1]['body'] === ''
        && strpos(json_encode($row['modules'][0]['lessons'][0]['blocks']), 'only text now') !== false ? true : json_encode($out['outline']);
});

// ---- who may use it
check($A, 'another administrator\'s draft is not found, and a draft that became a course cannot be edited', function () use ($editor, $repo, $id, $god, $adm, $lid) {
    $notFound = false;
    try {
        $editor->open($adm, $id);
    } catch (RuntimeException $e) {
        $notFound = stripos($e->getMessage(), 'not found') !== false;
    }
    $repo->setStatus($id, 'used');
    $locked = false;
    try {
        $editor->saveLesson($god, $id, 99, $lid, null, null, []);
    } catch (InvalidArgumentException $e) {
        $locked = stripos($e->getMessage(), 'cannot be changed') !== false;
    }
    $repo->setStatus($id, 'draft');

    return $notFound && $locked ? true : json_encode([$notFound, $locked]);
});
check($A, 'a draft of another tenant is not found from the platform, and the platform\'s is not found from the tenant', function () use ($editor, $repo, $content, $god) {
    $platformDraft = $repo->save(0, 'course', $god, $content, ['pasted' => false, 'lessons' => []]);
    set_tenant(5);
    $tenantUser = mkuser('tenant5adm', 5);
    set_user($tenantUser, ADMIN_GROUP_GODADMIN);
    $hidden = false;
    try {
        $editor->open($tenantUser, $platformDraft);
    } catch (RuntimeException $e) {
        $hidden = true;
    }
    $tenantDraft = $repo->save(0, 'course', $tenantUser, $content, ['pasted' => false, 'lessons' => []]);
    $mine = $editor->open($tenantUser, $tenantDraft)['id'] === $tenantDraft;
    set_tenant(null);
    set_user($god, ADMIN_GROUP_GODADMIN);
    $hiddenBack = false;
    try {
        $editor->open($god, $tenantDraft);
    } catch (RuntimeException $e) {
        $hiddenBack = true;
    }

    return $hidden && $mine && $hiddenBack ? true : json_encode([$hidden, $mine, $hiddenBack]);
});

finish(__DIR__ . '/out/run_lesson_editor_' . getDatabaseDriver() . '.json');
