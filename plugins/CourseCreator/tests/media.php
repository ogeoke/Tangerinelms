<?php
// Usage: php plugins/CourseCreator/tests/media.php
// The videos of a lesson: which files are accepted (VideoPolicy) and how the draft keeps and publishes them (ImageStore). Real files in a temporary folder;
// no database, no browser.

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

use Plugin\CourseCreator\Attachment\VideoPolicy;
use Plugin\CourseCreator\Image\ImageStore;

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
function refuses(callable $fn, string $contains): bool
{
    try {
        $fn();
    } catch (\InvalidArgumentException $e) {
        return stripos($e->getMessage(), $contains) !== false;
    }

    return false;
}

$tmp = sys_get_temp_dir() . '/cc_media_' . getmypid();
@mkdir($tmp, 0777, true);
register_shutdown_function(static function () use ($tmp) {
    exec('rm -rf ' . escapeshellarg($tmp));
});
$mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("\x00", 2000);
$webm = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04" . str_repeat("\x00", 2000);
$file = static function (string $name, string $bytes) use ($tmp): string {
    file_put_contents($tmp . '/' . $name, $bytes);

    return $tmp . '/' . $name;
};
$MB = 1048576;

// --- which files are accepted
$r = VideoPolicy::inspect($file('a.mp4', $mp4), 'Safety "tour" <b>one</b>.mp4', 10 * $MB);
check('policy: an MP4 is accepted; its title is its name without the end, made safe', $r['ext'] === 'mp4' && $r['title'] === 'Safety tour one' && $r['size'] === strlen($mp4), json_encode($r));
check('policy: a .m4v file with MP4 content is an MP4', VideoPolicy::inspect($file('b.m4v', $mp4), 'b.m4v', $MB)['ext'] === 'mp4');
check('policy: a WebM is accepted', VideoPolicy::inspect($file('c.webm', $webm), 'c.webm', $MB)['ext'] === 'webm');
check('policy: a file that is too large is refused, with the size', refuses(function () use ($file, $mp4, $MB) { VideoPolicy::inspect($file('d.mp4', $mp4), 'd.mp4', 1000); }, 'larger than'));
check('policy: an empty file is refused', refuses(function () use ($file) { VideoPolicy::inspect($file('e.mp4', ''), 'e.mp4', 100 * 1048576); }, 'empty'));
check('policy: a missing file is refused', refuses(function () use ($tmp) { VideoPolicy::inspect($tmp . '/nothing.mp4', 'x.mp4', 1048576); }, 'empty'));
foreach (['movie.avi', 'movie.mov', 'movie.mkv', 'movie.exe', 'movie.php', 'movie', 'movie.mp4.exe', 'movie.html'] as $bad) {
    check("policy: the name $bad is refused", refuses(function () use ($file, $mp4, $bad, $MB) { VideoPolicy::inspect($file('f.bin', $mp4), $bad, $MB); }, 'MP4 and WebM'));
}
check('policy: a program named .mp4 is refused', refuses(function () use ($file, $MB) { VideoPolicy::inspect($file('g.mp4', "MZ\x90\x00\x03" . str_repeat("\x00", 500)), 'g.mp4', $MB); }, 'not an MP4'));
check('policy: a web page named .mp4 is refused', refuses(function () use ($file, $MB) { VideoPolicy::inspect($file('h.mp4', '<html><script>alert(1)</script></html>'), 'h.mp4', $MB); }, 'not an MP4'));
check('policy: a picture in the MP4 container (HEIC, AVIF) is refused', refuses(function () use ($file, $MB) { VideoPolicy::inspect($file('i.mp4', "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00" . str_repeat("\x00", 500)), 'i.mp4', $MB); }, 'not an MP4') && refuses(function () use ($file, $MB) { VideoPolicy::inspect($file('j.mp4', "\x00\x00\x00\x18ftypavif\x00\x00\x00\x00" . str_repeat("\x00", 500)), 'j.mp4', $MB); }, 'not an MP4'));
check('policy: a Matroska file that is not WebM is refused', refuses(function () use ($file, $MB) { VideoPolicy::inspect($file('k.webm', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\x82\x88matroska" . str_repeat("\x00", 500)), 'k.webm', $MB); }, 'not an MP4'));
check('policy: an MP4 named .webm and a WebM named .mp4 are refused', refuses(function () use ($file, $mp4, $MB) { VideoPolicy::inspect($file('l.webm', $mp4), 'l.webm', $MB); }, 'kind of video') && refuses(function () use ($file, $webm, $MB) { VideoPolicy::inspect($file('m.mp4', $webm), 'm.mp4', $MB); }, 'kind of video'));
check('policy: kind() reads only the start of the file', VideoPolicy::kind($mp4) === 'mp4' && VideoPolicy::kind($webm) === 'webm' && VideoPolicy::kind('') === null && VideoPolicy::kind('ftyp') === null);
check('policy: a title that is only quotes becomes "video"', VideoPolicy::inspect($file('n.mp4', $mp4), '"\'.mp4', $MB)['title'] === 'video');
check('policy: a name with a path in it is only a name, the path is not kept', VideoPolicy::inspect($file('o.mp4', $mp4), '../../etc/passwd.mp4', $MB)['title'] === '.. .. etc passwd');

// --- how the draft keeps and publishes a video
$base = $tmp . '/drafts';
$public = $tmp . '/public';
$store = new ImageStore($base, $public);
$K = 'abcdef0123456789';
$K2 = '0123456789abcdef';
$src = $file('src.mp4', $mp4);
$store->putVideo(7, $K, 'mp4', $src);
check('store: the video is kept under its key and kind, a copy of the file', $store->videoPath(7, $K, 'mp4') === $base . '/7/' . $K . '.mp4' && filesize($store->videoPath(7, $K, 'mp4')) === strlen($mp4) && md5_file($store->videoPath(7, $K, 'mp4')) === md5($mp4));
check('store: the same key as the other kind is not there', $store->videoPath(7, $K, 'webm') === null && $store->videoPath(8, $K, 'mp4') === null);
check('store: a bad key, a bad kind or a bad draft is refused', $store->videoPath(7, '../x', 'mp4') === null && $store->videoPath(7, $K, 'exe') === null && $store->videoPath(0, $K, 'mp4') === null);
check('store: putting a bad key, kind or file is refused', (function () use ($store, $src, $K) { foreach ([[7, '../../etc', 'mp4', $src], [7, $K, 'php', $src], [0, $K, 'mp4', $src], [7, $K, 'mp4', '/nonexistent']] as $a) { try { $store->putVideo(...$a); return false; } catch (\InvalidArgumentException $e) { } } return true; })());
check('store: no temporary file is left behind', glob($base . '/7/*.tmp') === []);
$store->putVideo(7, $K2, 'webm', $file('w.webm', $webm));
$store->sweepVideos(7, [$K]);
check('store: sweeping keeps the listed videos and removes the others', $store->videoPath(7, $K, 'mp4') !== null && $store->videoPath(7, $K2, 'webm') === null);
$url = $store->publishVideo(7, $K, 'mp4', 31);
check('store: publishing copies the video into the LMS folder and gives its address', is_file($public . '/ai-31-' . $K . '.mp4') && md5_file($public . '/ai-31-' . $K . '.mp4') === md5($mp4) && substr($url, -strlen('/common/users/ai-31-' . $K . '.mp4')) === '/common/users/ai-31-' . $K . '.mp4', $url);
check('store: publishing a video the draft does not have, or for no course, is refused', (function () use ($store, $K2, $K) { foreach ([[7, $K2, 'webm', 31], [7, $K, 'mp4', 0]] as $a) { try { $store->publishVideo(...$a); return false; } catch (\RuntimeException $e) { } } return true; })());
$store->deleteVideo(7, $K);
check('store: deleting removes the video', $store->videoPath(7, $K, 'mp4') === null);
$store->putVideo(9, $K, 'mp4', $src);
$store->put(9, $K2, 'jpegbytes');
$store->putFile(9, 'aaaaaaaaaaaaaaaa', 'doc');
$store->deleteDraft(9);
check('store: deleting a draft removes its videos, pictures and files and its folder', !is_dir($base . '/9'));

echo $failed === 0 ? "all media checks passed ($passed)\n" : "$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
