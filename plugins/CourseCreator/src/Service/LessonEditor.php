<?php

namespace Plugin\CourseCreator\Service;

use Plugin\CourseCreator\Attachment\AttachmentPolicy;
use Plugin\CourseCreator\Attachment\VideoPolicy;
use Plugin\CourseCreator\Blocks\BlockRenderer;
use Plugin\CourseCreator\Blocks\Blocks;
use Plugin\CourseCreator\Blocks\Words;
use Plugin\CourseCreator\Draft\CourseDraft;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Draft\Editor;
use Plugin\CourseCreator\Image\ImagePrompt;
use Plugin\CourseCreator\Image\ImageProcessor;
use Plugin\CourseCreator\Image\ImageStore;
use Plugin\CourseCreator\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Core\Audit\AiAudit;
use Plugin\KnowledgeAssistant\Core\Limit\RateLimiter;

/**
 * What the lesson editor asks of the server: the draft with its lessons and blocks, the saving of one lesson or of the outline, and the uploads of pictures,
 * videos and files. Every call is for a draft that belongs to the administrator, has not become a course and is of the current tenant (the draft
 * repository limits every read and write to the tenant). Every save carries the "rev" the editor last saw: when the draft was saved from another window
 * since, the save is refused (RevisionConflict) instead of replacing that work.
 */
class LessonEditor
{
    /** most pictures, videos in one lesson (the files follow the platform's setting) */
    public const MAX_IMAGES = 30;
    public const MAX_VIDEOS = 6;
    /** most bytes of uploaded pictures, videos and files one draft may hold (the disk is not for storing a library) */
    public const MAX_DRAFT_BYTES = 3221225472;

    private $drafts;
    private $images;
    private $clock;

    public function __construct(?DraftRepository $drafts = null, ?ImageStore $images = null, ?callable $clock = null)
    {
        $this->drafts = $drafts ?: new DraftRepository();
        $this->images = $images ?: new ImageStore();
        $this->clock = $clock ?: 'time';
    }

    /** The largest video that can be uploaded, in bytes: the platform's setting, and never more than this server's own upload limit. */
    public static function maxVideoBytes(): int
    {
        $setting = Settings::int('max_video_mb', 100, 1, VideoPolicy::MAX_MB) * 1048576;
        $server = self::serverUploadLimit();

        return $server > 0 ? min($setting, $server) : $setting;
    }

    /** @return int what this server lets one upload be, in bytes (0 when it has no limit) */
    public static function serverUploadLimit(): int
    {
        $limits = array_filter([self::bytes((string)ini_get('upload_max_filesize')), self::bytes((string)ini_get('post_max_size'))], static function ($n) {
            return $n > 0;
        });

        return $limits ? min($limits) : 0;
    }

    /** What the editor needs to start: the draft's number, its rev, the outline and the limits of the uploads. */
    public function open(int $userId, int $draftId): array
    {
        $draft = $this->draft($userId, $draftId);
        $content = $draft['content'];

        return [
            'id' => $draftId, 'rev' => Editor::rev($content), 'outline' => Editor::outline($content), 'limits' => $this->limits(),
            'sources' => !empty($content['sources']['pasted']) || !empty($draft['sources']['pasted']),
        ];
    }

    public function limits(): array
    {
        $fileMax = Settings::int('max_file_mb', 10, 1, AttachmentPolicy::MAX_MB) * 1048576;

        return [
            'image_bytes' => ImageProcessor::MAX_INPUT_BYTES, 'video_bytes' => self::maxVideoBytes(), 'video_server_limit' => self::serverUploadLimit(),
            'file_bytes' => $fileMax, 'files' => Settings::int('max_files', 5, 1, AttachmentPolicy::MAX_FILES), 'images' => self::MAX_IMAGES, 'videos' => self::MAX_VIDEOS,
            'file_kinds' => AttachmentPolicy::kinds(), 'ai_images' => $this->aiImagesAvailable(),
        ];
    }

    /** true when the site can make pictures with AI (a picture key is set) and pictures are not switched off for the SCORM Builder */
    public function aiImagesAvailable(): bool
    {
        if (Settings::get('images', 'on') === 'off') {
            return false;
        }
        try {
            return (new ProviderFactory('coursecreator'))->createImages() !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Makes a picture with AI from the author's description and adds it to the lesson, like an uploaded picture (same limits, same place in the draft).
     * The description is sent to the picture service; it is never written to the audit log.
     *
     * @throws \InvalidArgumentException|\RuntimeException with a plain sentence the author can read
     */
    public function generatePicture(int $userId, int $draftId, string $lid, string $subject, ?RateLimiter $limiter = null): array
    {
        if (Settings::get('images', 'on') === 'off') {
            throw new \RuntimeException('Pictures are switched off for the SCORM Builder.');
        }
        $draft = $this->draft($userId, $draftId);
        [$m, $l] = $this->place($draft['content'], $lid);
        $lesson = $draft['content']['modules'][$m]['lessons'][$l];
        if (count(CourseDraft::pictures($lesson)) >= self::MAX_IMAGES) {
            throw new \InvalidArgumentException('A lesson can have up to ' . self::MAX_IMAGES . ' pictures.');
        }
        $subject = ImagePrompt::subject($subject);
        if ($subject === '') {
            throw new \InvalidArgumentException('Describe the picture first.');
        }
        $generator = (new ProviderFactory('coursecreator'))->createImages();
        if ($generator === null) {
            throw new \RuntimeException('Pictures cannot be made yet. Ask an administrator to set a picture key in AI Core (OpenAI).');
        }
        $limiter = $limiter ?: new RateLimiter('coursecreator_images');
        if (!$limiter->consume($userId, Settings::int('hourly_image_limit', 20, 1, 500), 3600)) {
            throw new \RuntimeException('Too many pictures were requested. Please try again later.');
        }
        $title = (string)($lesson['title'] ?? '');
        $made = $generator->generate(ImagePrompt::build($title, $subject), 'wide');
        $prepared = ImageProcessor::normalize($made->bytes);
        $marked = ImageProcessor::watermark($prepared['bytes']);
        $key = ImageStore::newKey();
        $this->images->put($draftId, $key, $marked);
        $row = ['key' => $key, 'name' => 'AI picture', 'size' => strlen($marked), 'ext' => 'jpg', 'alt' => ImagePrompt::alt('', $subject, $title)];
        // read the draft again: the picture took time to make and the author may have saved other changes meanwhile
        $content = $this->draft($userId, $draftId)['content'];
        $at = Editor::find($content, $lid);
        if ($at === null) {
            $this->sweep($draftId, ['image' => [$key]]);

            throw new \InvalidArgumentException('That lesson is not in the draft any more.');
        }
        $content['modules'][$at[0]]['lessons'][$at[1]] = Editor::addMedia($content['modules'][$at[0]]['lessons'][$at[1]], 'image', $row);
        $content = Editor::bump($content);
        $this->drafts->updateContent($draftId, $content);
        AiAudit::record('Course Creator Image Made', 'Picture made with AI for a lesson', 'course_creator.image_made', 'course', ['course', null, (string)$content['title'], 'Course'], ['Draft' => (string)$draftId, 'Lesson' => ($at[0] + 1) . '.' . ($at[1] + 1), 'Replaced a picture' => 'no'], AiAudit::SUCCESS);

        return $row + ['kind' => 'image', 'rev' => Editor::rev($content)];
    }

    /** One lesson, with its blocks, the media it has, and what its blocks still need. */
    public function lesson(int $userId, int $draftId, string $lid): array
    {
        $content = $this->draft($userId, $draftId)['content'];
        [$m, $l] = $this->place($content, $lid);

        return $this->lessonView($content['modules'][$m]['lessons'][$l], Editor::rev($content));
    }

    /**
     * Saves one lesson: its title, its summary and its blocks.
     *
     * @param int $rev the rev the editor last saw
     *
     * @throws RevisionConflict when the draft was saved from another window since
     */
    public function saveLesson(int $userId, int $draftId, int $rev, string $lid, ?string $title, ?string $summary, $blocks): array
    {
        $draft = $this->draft($userId, $draftId);
        $content = $this->checked($draft['content'], $rev);
        [$m, $l] = $this->place($content, $lid);
        [$lesson, $removed] = Editor::setLesson($content['modules'][$m]['lessons'][$l], $title, $summary, is_array($blocks) ? $blocks : [], (int)($this->clock)());
        $content['modules'][$m]['lessons'][$l] = $lesson;
        $content = Editor::bump($content);
        $this->drafts->updateContent($draftId, $content);
        $this->sweep($draftId, $removed);

        return $this->lessonView($lesson, Editor::rev($content));
    }

    /**
     * Saves the outline: the course's title, description and objectives and the modules and lessons in their order. A lesson that is no longer in it is
     * removed with its media.
     *
     * @throws RevisionConflict
     */
    public function saveOutline(int $userId, int $draftId, int $rev, array $post): array
    {
        $draft = $this->draft($userId, $draftId);
        $content = $this->checked($draft['content'], $rev);
        [$content, $removed] = Editor::restructure($content, $post);
        $content = Editor::bump($content);
        $this->drafts->updateContent($draftId, $content);
        $this->sweep($draftId, $removed);

        return ['rev' => Editor::rev($content), 'outline' => Editor::outline($content)];
    }

    /**
     * Takes a picture, a video or a file that was uploaded into a lesson, checks it (it is read, never trusted by its name) and lists it in the lesson so
     * that a block can use it.
     *
     * @param string $kind   image, video or file
     * @param array  $upload one entry of $_FILES: name, tmp_name, size, error
     *
     * @return array kind, key, name, size, ext, rev
     *
     * @throws \InvalidArgumentException with a plain sentence the author can read
     */
    public function upload(int $userId, int $draftId, string $lid, string $kind, array $upload): array
    {
        $draft = $this->draft($userId, $draftId);
        [$m, $l] = $this->place($draft['content'], $lid);
        $error = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException(self::uploadError($error, $kind));
        }
        $tmp = (string)($upload['tmp_name'] ?? '');
        $name = (string)($upload['name'] ?? '');
        $lesson = $draft['content']['modules'][$m]['lessons'][$l];
        if (self::draftBytes($draft['content']) + max(0, (int)($upload['size'] ?? 0)) > self::MAX_DRAFT_BYTES) {
            throw new \InvalidArgumentException('This course already holds as many uploaded pictures, videos and files as one draft may. Remove some before adding more.');
        }
        $key = ImageStore::newKey();
        $stored = [];
        if ($kind === 'image') {
            if (count(CourseDraft::pictures($lesson)) >= self::MAX_IMAGES) {
                throw new \InvalidArgumentException('A lesson can have up to ' . self::MAX_IMAGES . ' pictures.');
            }
            $bytes = is_file($tmp) ? (string)file_get_contents($tmp, false, null, 0, ImageProcessor::MAX_INPUT_BYTES + 1) : '';
            $prepared = ImageProcessor::normalize($bytes);
            $this->images->put($draftId, $key, $prepared['bytes']);
            $row = ['key' => $key, 'name' => self::title($name, 'picture'), 'size' => strlen($prepared['bytes']), 'ext' => 'jpg', 'alt' => ''];
            $stored = ['image', $key];
        } elseif ($kind === 'video') {
            if (count(Editor::videos($lesson)) >= self::MAX_VIDEOS) {
                throw new \InvalidArgumentException('A lesson can have up to ' . self::MAX_VIDEOS . ' videos.');
            }
            $info = VideoPolicy::inspect($tmp, $name, self::maxVideoBytes());
            $this->images->putVideo($draftId, $key, $info['ext'], $tmp);
            $row = ['key' => $key, 'name' => $info['title'], 'size' => $info['size'], 'ext' => $info['ext']];
            $stored = ['video', $key];
        } elseif ($kind === 'file') {
            $max = Settings::int('max_file_mb', 10, 1, AttachmentPolicy::MAX_MB) * 1048576;
            if (count(CourseDraft::files($lesson)) >= Settings::int('max_files', 5, 1, AttachmentPolicy::MAX_FILES)) {
                throw new \InvalidArgumentException('A lesson can have up to ' . Settings::int('max_files', 5, 1, AttachmentPolicy::MAX_FILES) . ' files.');
            }
            $bytes = is_file($tmp) ? (string)file_get_contents($tmp, false, null, 0, $max + 1) : '';
            $info = AttachmentPolicy::inspect($bytes, $name, $max);
            $siteList = array_map('trim', explode(',', strtolower(trim((string)\Tangerine365\lib\Get::sett('file_upload_whitelist', ''), ','))));
            if ($siteList !== [''] && !in_array($info['ext'], $siteList, true)) {
                throw new \InvalidArgumentException('This site does not accept .' . $info['ext'] . ' files as uploads.');
            }
            $this->images->putFile($draftId, $key, $bytes);
            $row = ['key' => $key, 'name' => $info['title'], 'size' => strlen($bytes), 'ext' => $info['ext'], 'file' => $info['name']];
            $stored = ['file', $key];
        } else {
            throw new \InvalidArgumentException('That kind of file cannot be added to a lesson.');
        }
        // read the draft again: another save may have happened while the file was being checked and stored
        $content = $this->draft($userId, $draftId)['content'];
        $at = Editor::find($content, $lid);
        if ($at === null) {
            $this->sweep($draftId, [$kind => [$key]]);

            throw new \InvalidArgumentException('That lesson is not in the draft any more.');
        }
        $content['modules'][$at[0]]['lessons'][$at[1]] = Editor::addMedia($content['modules'][$at[0]]['lessons'][$at[1]], $kind, $row);
        $content = Editor::bump($content);
        $this->drafts->updateContent($draftId, $content);
        $this->audit($kind, (string)$content['title'], $draftId, $row);

        return $row + ['kind' => $kind, 'rev' => Editor::rev($content)];
    }

    /**
     * A picture, video or file of the draft, for the author's own browser (the draft's media are never at a public address).
     *
     * @return array|null kind, path or bytes, mime, name; null when the draft has no such thing
     */
    public function media(int $userId, int $draftId, string $kind, string $key): ?array
    {
        $content = $this->draft($userId, $draftId)['content'];
        $all = Editor::allMediaKeys($content);
        if (!in_array($key, $all[$kind] ?? [], true)) {
            return null;
        }
        if ($kind === 'image') {
            $bytes = $this->images->read($draftId, $key);

            return $bytes === null ? null : ['bytes' => $bytes, 'mime' => 'image/jpeg', 'name' => $key . '.jpg'];
        }
        if ($kind === 'video') {
            $ext = (string)(Editor::videoRows($content)[$key]['ext'] ?? '');
            $path = $this->images->videoPath($draftId, $key, $ext);

            return $path === null ? null : ['path' => $path, 'mime' => $ext === 'webm' ? 'video/webm' : 'video/mp4', 'name' => $key . '.' . $ext];
        }
        $row = CourseDraft::fileRows($content)[$key] ?? null;
        $bytes = $row === null ? null : $this->images->readFile($draftId, $key);

        return $bytes === null ? null : ['bytes' => $bytes, 'mime' => 'application/octet-stream', 'name' => (string)$row['file']];
    }

    /** The page a lesson's saved blocks make, as a learner will see it; $url gives the address of each picture, video and file. */
    public function preview(int $userId, int $draftId, string $lid, callable $url): string
    {
        $content = $this->draft($userId, $draftId)['content'];
        [$m, $l] = $this->place($content, $lid);

        return BlockRenderer::render(Editor::lessonBlocks($content['modules'][$m]['lessons'][$l]), $url, Words::translated());
    }

    /** a draft of the administrator that can still be changed */
    private function draft(int $userId, int $draftId): array
    {
        $draft = $this->drafts->find($draftId);
        if ($draft === null || $draft['created_by'] !== $userId || $draft['kind'] !== DraftRepository::KIND_COURSE) {
            throw new \RuntimeException('That draft was not found.');
        }
        if ($draft['course_id'] !== 0 || $draft['status'] !== DraftRepository::STATUS_DRAFT) {
            throw new \InvalidArgumentException('This draft cannot be changed any more.');
        }
        $content = is_array($draft['content']) ? $draft['content'] : [];
        $withIds = Editor::ensureIds($content);
        if ($withIds !== $content) {
            // a draft made before the editor existed: its lessons get their ids now and keep them (an id that changed between two calls would be no id)
            $this->drafts->updateContent($draftId, $withIds);
        }
        $draft['content'] = $withIds;

        return $draft;
    }

    private function checked(array $content, int $rev): array
    {
        if ($rev !== Editor::rev($content)) {
            throw new RevisionConflict('This course was changed in another window or tab since you opened it. Reload the page to see the latest version.');
        }

        return $content;
    }

    /** @return array [module, lesson] */
    private function place(array $content, string $lid): array
    {
        $at = Editor::find($content, $lid);
        if ($at === null) {
            throw new \InvalidArgumentException('That lesson is not in the draft.');
        }

        return $at;
    }

    private function lessonView(array $lesson, int $rev): array
    {
        $blocks = Editor::lessonBlocks($lesson);

        return [
            'lid' => (string)$lesson['lid'], 'title' => (string)$lesson['title'], 'summary' => (string)($lesson['summary'] ?? ''), 'rev' => $rev,
            'blocks' => $blocks, 'problems' => Blocks::problems($blocks), 'media' => [
                'image' => array_map(static function ($p) { return ['key' => $p['key'], 'alt' => $p['alt']]; }, array_values(array_filter(CourseDraft::pictures($lesson), static function ($p) { return $p['key'] !== ''; }))),
                'video' => array_map(static function ($v) { return ['key' => $v['key'], 'name' => $v['name'], 'size' => $v['size'], 'ext' => $v['ext']]; }, Editor::videos($lesson)),
                'file' => array_map(static function ($f) { return ['key' => $f['key'], 'name' => $f['name'], 'size' => $f['size'], 'ext' => $f['ext']]; }, CourseDraft::files($lesson)),
            ],
        ];
    }

    /** deletes the stored files of media that were removed from lessons */
    private function sweep(int $draftId, array $removed): void
    {
        foreach ($removed['image'] ?? [] as $key) {
            $this->images->delete($draftId, $key);
        }
        foreach ($removed['video'] ?? [] as $key) {
            $this->images->deleteVideo($draftId, $key);
        }
        foreach ($removed['file'] ?? [] as $key) {
            $this->images->deleteFile($draftId, $key);
        }
    }

    private function audit(string $kind, string $courseName, int $draftId, array $row): void
    {
        $events = ['image' => ['Course Creator Image Uploaded', 'Picture uploaded for a lesson', 'course_creator.image_uploaded'], 'video' => ['Course Creator Video Uploaded', 'Video uploaded for a lesson', 'course_creator.video_uploaded'], 'file' => ['Course Creator File Attached', 'File attached to a lesson', 'course_creator.file_attached']];
        [$action, $summary, $type] = $events[$kind];
        AiAudit::record($action, $summary, $type, 'course', ['course', null, $courseName, 'Course'], ['Draft' => (string)$draftId, 'Kind' => (string)($row['ext'] ?? $kind), 'Size' => (int)($row['size'] ?? 0) . ' bytes'], AiAudit::SUCCESS, []);
    }

    /** the bytes of every picture, video and file the lessons of the draft list (pictures count what they were drawn to, not what was sent) */
    private static function draftBytes(array $content): int
    {
        $total = 0;
        foreach (Editor::videoRows($content) as $video) {
            $total += (int)$video['size'];
        }
        foreach (CourseDraft::fileRows($content) as $file) {
            $total += (int)$file['size'];
        }
        $total += count(Editor::allMediaKeys($content)['image']) * 400000;

        return $total;
    }

    private static function title(string $name, string $fallback): string
    {
        $title = CourseDraft::title(pathinfo(strip_tags($name), PATHINFO_FILENAME));

        return $title !== '' ? mb_substr($title, 0, 80) : $fallback;
    }

    private static function uploadError(int $error, string $kind): string
    {
        switch ($error) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $limit = self::serverUploadLimit();
                if ($limit > 0) {
                    return 'The file is larger than this server accepts (' . VideoPolicy::megabytes($limit) . ' MB). Ask the administrator of the server to raise the PHP limits upload_max_filesize and post_max_size, or use a smaller file.';
                }

                return 'The file is larger than this server accepts. Ask the administrator of the server to raise the PHP limits upload_max_filesize and post_max_size, or use a smaller file.';
            case UPLOAD_ERR_PARTIAL:
                return 'The upload was interrupted. Please try again.';
            case UPLOAD_ERR_NO_FILE:
                return 'No file was sent.';
            default:
                return 'The file could not be received. Please try again.';
        }
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || !preg_match('/^(\d+)\s*([kmg]?)b?$/i', $value, $m)) {
            return 0;
        }
        $n = (int)$m[1];
        switch (strtolower($m[2])) {
            case 'g':
                return $n * 1073741824;
            case 'm':
                return $n * 1048576;
            case 'k':
                return $n * 1024;
        }

        return $n;
    }
}
