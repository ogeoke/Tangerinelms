<?php

namespace Plugin\CourseCreator\Content;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\CourseCreator\Draft\CourseDraft;
use Plugin\CourseCreator\Blocks\BlockRenderer;
use Plugin\CourseCreator\Blocks\Blocks;
use Plugin\CourseCreator\Blocks\Words;
use Plugin\CourseCreator\Draft\Editor;
use Plugin\CourseCreator\Draft\LessonHtml;
use Plugin\CourseCreator\Image\ImageStore;

/**
 * Makes a real course in the LMS from a course draft. It does not write the course tables itself: the course is saved by the
 * course administration's own insCourse() (so the tenant, the administrator's course list, the course menu and roles, the
 * "course created" event and the audit entry all happen as for a course made by hand), and the lessons are added with the
 * LMS's own learning object code (OrgDirDb) as HTML page objects inside one folder per module.
 *
 * The course is made in "preparation" status, closed to enrolment, so no learner can see it until an administrator opens it.
 */
class CourseBuilder extends SqlRepository
{
    public const BOX_DESCRIPTION_MAX = 140;

    private $images;
    private $imagesFailed = 0;
    private $filesFailed = 0;
    /** @var callable|null puts a file into the LMS's lesson files: (path under the LMS files folder, bytes) => bool; a test gives its own */
    private $storeFile;

    public function __construct(?ImageStore $images = null, ?callable $storeFile = null)
    {
        $this->images = $images ?: new ImageStore();
        $this->storeFile = $storeFile;
    }

    /**
     * @param array $draft the course draft; with 'draft_id', the pictures of its lessons are put in the lessons
     *
     * @return array course_id, failed (titles of lessons that could not be added), images_failed (pictures that could not be added; their lessons were made without), files_failed (attached files that could not be added)
     *
     * @throws \RuntimeException when the LMS could not make the course
     */
    public function create(array $draft, int $userId, string $code): array
    {
        $this->load();
        $menus = getAllCustom();
        if (!$menus) {
            throw new \RuntimeException('The LMS has no course menu to give the new course.');
        }
        $languages = \FormaLms\lib\Forma::langManager()->getAllLangCode();
        $index = array_search(\Lang::get(), $languages, true);
        $params = self::params($draft, $code, $index === false ? 0 : (int)$index, (int)key($menus));

        $result = (new \CourseAlms())->insCourse($params);
        if (!is_array($result) || !isset($result['res'])) {
            throw new \RuntimeException('The LMS could not create the course (' . (is_array($result) && isset($result['err']) ? $result['err'] : 'unknown reason') . ').');
        }
        $row = $this->row("SELECT idCourse FROM %lms_course WHERE code = '" . sql_escape_string($code) . "' ORDER BY idCourse DESC");
        if ($row === null) {
            throw new \RuntimeException('The course was created but could not be found again. Look for the code ' . $code . ' in the course list.');
        }
        $courseId = (int)$row['idCourse'];

        $this->imagesFailed = 0;
        $this->filesFailed = 0;
        // a course made as a SCORM course has no lesson pages: its lessons are one SCORM package that the caller adds to the course afterwards
        $failed = ($draft['output'] ?? '') === 'scorm' ? [] : $this->lessons($courseId, $draft, $userId);

        return ['course_id' => $courseId, 'failed' => $failed, 'images_failed' => $this->imagesFailed, 'files_failed' => $this->filesFailed];
    }

    /**
     * The values insCourse() reads, set as the "new course" form would send them for a closed course in preparation.
     *
     * @param int $languageIndex position of the course language in the LMS's language list (insCourse expects the position)
     * @param int $menuId        the course menu to give the course
     */
    public static function params(array $draft, string $code, int $languageIndex, int $menuId): array
    {
        $description = LessonHtml::fromText((string)$draft['description']);
        if (!empty($draft['objectives'])) {
            $description .= '<p>After this course you will be able to:</p><ul>';
            foreach ($draft['objectives'] as $objective) {
                $description .= '<li>' . htmlspecialchars((string)$objective, ENT_QUOTES, 'UTF-8') . '</li>';
            }
            $description .= '</ul>';
        }
        $first = trim((string)preg_replace('/\s+/u', ' ', (string)$draft['description']));
        $box = mb_strlen($first) > self::BOX_DESCRIPTION_MAX ? rtrim(mb_substr($first, 0, self::BOX_DESCRIPTION_MAX - 3)) . '...' : $first;

        return [
            'course_code' => $code,
            'course_name' => CourseDraft::title($draft['title']),
            'course_descr' => $description,
            'course_box_descr' => CourseDraft::title($box),
            'idCategory' => 0,
            'course_lang' => $languageIndex,
            'course_type' => 'elearning',
            'course_edition' => 0,
            'course_status' => 0,
            'course_subs' => 0,
            'can_subscribe' => 0,
            'sub_start_date' => '',
            'sub_end_date' => '',
            'course_date_begin' => '',
            'course_date_end' => '',
            'hour_begin' => ['hour' => '-1', 'quarter' => '-1'],
            'hour_end' => ['hour' => '-1', 'quarter' => '-1'],
            'course_difficult' => 'medium',
            'show_who_online' => 1,
            'course_show_rules' => 0,
            'course_show_level' => [],
            'user_status' => [],
            'credits' => 0,
            'course_prize' => '',
            'course_sponsor_link' => '',
            'course_medium_time' => '0',
            'course_em' => 0,
            'course_day_of' => 0,
            'min_num_subscribe' => 0,
            'max_num_subscribe' => 0,
            'course_quota' => 0,
            'inherit_quota' => 1,
            'advance' => '',
            'auto_unsubscribe' => 0,
            'unsubscribe_date_limit' => '',
            'course_autoregistration_code' => '',
            'is_default_course' => 0,
            'enable_recommendation' => 0,
            'selected_menu' => $menuId,
            'label' => 0,
            'course_progress' => 1,
            'course_time' => 1,
            'use_logo_in_courselist' => 1,
        ];
    }

    /**
     * @return string[] titles of the lessons that could not be added
     *
     * The LMS's own code that puts a learning object into a course (OrgDirDb::addItem) reads the language of "the current course" (the course the person
     * is inside); an administrator who is making a course from the course list is inside none, and it stopped with an error, so the folders were made and
     * no lesson. The new course is made the current one while its lessons are added, and the previous state is put back.
     */
    private function lessons(int $courseId, array $draft, int $userId): array
    {
        $had = array_key_exists('course_descriptor', $GLOBALS);
        $previous = $GLOBALS['course_descriptor'] ?? null;
        if (method_exists('\FormaLms\lib\Forma', 'setCourse')) {
            \FormaLms\lib\Forma::setCourse($courseId);
        }
        try {
            return $this->addLessons($courseId, $draft, $userId);
        } finally {
            if ($had) {
                $GLOBALS['course_descriptor'] = $previous;
            } else {
                unset($GLOBALS['course_descriptor']);
            }
        }
    }

    /** @return string[] titles of the lessons that could not be added */
    private function addLessons(int $courseId, array $draft, int $userId): array
    {
        $organisation = new \OrgDirDb($courseId);
        $failed = [];
        foreach ($draft['modules'] as $module) {
            $organisation->addFolderById(0, $module['title'], $courseId);
            $folder = $this->row("SELECT MAX(idOrg) AS id FROM %lms_organization WHERE idCourse = " . $courseId . " AND objectType = ''");
            $folderId = (int)($folder['id'] ?? 0);
            if ($folderId <= 0) {
                foreach ($module['lessons'] as $lesson) {
                    $failed[] = $lesson['title'];
                }
                continue;
            }
            foreach ($module['lessons'] as $lesson) {
                try {
                    if (is_array($lesson['blocks'] ?? null)) {
                        // a lesson made of blocks: the page the blocks make, with its pictures and videos copied into the LMS's folder for page media
                        $lesson['blocks'] = Editor::lessonBlocks($lesson);
                        // no <style> in the stored lesson: the LMS's own text editor drops it when the lesson is saved there, so the page gets the stylesheet from the plugin (assets/cc-lesson.css, see Event.php)
                        $html = BlockRenderer::render($lesson['blocks'], $this->mediaAddress($draft, $lesson, $courseId), Words::translated(), false);
                        $html = $html !== '' ? $html : '<p>' . CourseDraft::PLACEHOLDER . '</p>';
                    } else {
                        $html = LessonHtml::withPictures((string)$lesson['body'], $this->pictures($draft, $lesson, $courseId));
                        $html = trim(strip_tags($html)) !== '' ? $html : $html . '<p>' . CourseDraft::PLACEHOLDER . '</p>';
                    }
                    if (!sql_query('INSERT INTO %lms_htmlpage (title, textof, author) VALUES (' . $this->q($lesson['title']) . ', ' . $this->q($html) . ', ' . $userId . ')')) {
                        throw new \RuntimeException('page');
                    }
                    $pageId = (int)sql_insert_id();
                    $organisation->addItem($folderId, $lesson['title'], 'htmlpage', $pageId, '0', '0', $userId, '1.0', '_DIFFICULT_MEDIUM', '', '', '', '', date('Y-m-d H:i:s'));
                    $this->files($organisation, $folderId, $courseId, $draft, $lesson, $userId);
                } catch (\Throwable $e) {
                    $failed[] = $lesson['title'];
                }
            }
        }

        return $failed;
    }

    /**
     * The files attached to a lesson become file lessons (the LMS's own "file" learning object) right after the lesson, so a learner downloads them from the
     * course like any other file. A file that cannot be added is counted and left out; the lesson is still made.
     */
    private function files(\OrgDirDb $organisation, int $folderId, int $courseId, array $draft, array $lesson, int $userId): void
    {
        $listed = CourseDraft::files($lesson);
        if (is_array($lesson['blocks'] ?? null)) {
            // a lesson made of blocks: the files its file blocks use (a file the author added and then took out of the lesson is not made a lesson)
            $used = Blocks::usedMedia(Editor::lessonBlocks($lesson))['file'];
            $listed = array_values(array_filter($listed, static function ($f) use ($used) { return in_array($f['key'], $used, true); }));
        }
        foreach ($listed as $file) {
            try {
                $bytes = empty($draft['draft_id']) ? null : $this->images->readFile((int)$draft['draft_id'], $file['key']);
                if ($bytes === null) {
                    throw new \RuntimeException('file');
                }
                $saved = $courseId . '_' . random_int(0, 100) . '_' . time() . '_' . $file['key'] . '_' . $file['file'];
                $path = '/' . (defined('_folder_lms_') ? _folder_lms_ : 'appLms') . '/' . \FormaLms\lib\Get::sett('pathlesson') . $saved;
                if (!$this->put($path, $bytes)) {
                    throw new \RuntimeException('file');
                }
                $title = $file['name'] !== '' ? $file['name'] : $file['file'];
                if (!sql_query('INSERT INTO %lms_materials_lesson (author, title, description, path) VALUES (' . $userId . ', ' . $this->q($title) . ", '', " . $this->q($saved) . ')')) {
                    throw new \RuntimeException('file');
                }
                $itemId = (int)sql_insert_id();
                $organisation->addItem($folderId, $title, 'item', $itemId, '0', '0', $userId, '1.0', '_DIFFICULT_MEDIUM', '', '', '', '', date('Y-m-d H:i:s'));
            } catch (\Throwable $e) {
                ++$this->filesFailed;
            }
        }
    }

    /**
     * Puts a file where the LMS keeps lesson files. A site that stores uploads on another service (the LMS's file service) gets it through the LMS's own
     * upload strategy; a site that stores them on its own disk gets the file written there directly, because the LMS's local upload only takes files that
     * came from a browser upload (move_uploaded_file), which this one did not.
     */
    private function put(string $path, string $bytes): bool
    {
        if ($this->storeFile !== null) {
            return (bool)($this->storeFile)($path, $bytes);
        }
        $strategy = \UploadStrategyFactory::getStrategy();
        if ($strategy instanceof \LocalUploadStrategy) {
            $target = _files_ . $path;
            $dir = dirname($target);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                return false;
            }
            $ok = @file_put_contents($target, $bytes) === strlen($bytes);
            if ($ok) {
                @chmod($target, 0664);
            }

            return $ok;
        }
        $temp = tempnam(sys_get_temp_dir(), 'ccfile');
        try {
            if (@file_put_contents($temp, $bytes) !== strlen($bytes)) {
                return false;
            }
            $result = $strategy->upload($temp, $path);

            return !empty($result['success']);
        } finally {
            @unlink($temp);
        }
    }

    /**
     * The pictures of a lesson, as the HTML to put in its page, by the number of blocks they come after. A picture that cannot be put there is left
     * out and counted (the lesson is still made).
     *
     * @return string[][]
     */
    private function pictures(array $draft, array $lesson, int $courseId): array
    {
        $out = [];
        foreach (CourseDraft::pictures($lesson) as $picture) {
            if ($picture['key'] === '' || empty($draft['draft_id'])) {
                continue;
            }
            try {
                $address = $this->images->publish((int)$draft['draft_id'], $picture['key'], $courseId);
            } catch (\Throwable $e) {
                ++$this->imagesFailed;
                continue;
            }
            $alt = \Plugin\CourseCreator\Image\ImagePrompt::alt($picture['alt'], (string)$picture['subject'], (string)$lesson['title']);
            $out[$picture['after']][] = '<p><img src="' . htmlspecialchars($address, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '" style="max-width:100%;height:auto;"></p>';
        }

        return $out;
    }

    /**
     * The address of each picture and video of a lesson made of blocks, for the renderer: the file is copied into the LMS's folder for page media (a
     * file that cannot be copied is counted and the block is left out; the lesson is still made). A file block gets an empty address: it is made a
     * lesson of its own right after this one (see files()), and the page says so.
     */
    private function mediaAddress(array $draft, array $lesson, int $courseId): callable
    {
        $videos = array_column(Editor::videos($lesson), 'ext', 'key');

        return function (string $kind, string $key) use ($draft, $courseId, $videos): ?string {
            if (empty($draft['draft_id'])) {
                return null;
            }
            try {
                if ($kind === 'image') {
                    return $this->images->publish((int)$draft['draft_id'], $key, $courseId);
                }
                if ($kind === 'video' && isset($videos[$key])) {
                    return $this->images->publishVideo((int)$draft['draft_id'], $key, $videos[$key], $courseId);
                }
                if ($kind === 'file') {
                    return '';
                }
            } catch (\Throwable $e) {
                ++$this->imagesFailed;
            }

            return null;
        };
    }

    private function load(): void
    {
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.manmenu.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.course.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/organization/orglib.php');
        require_once _base_ . '/lib/FsMethod/UploadStrategyFactory.php';
        if (!class_exists('CourseAlms', false)) {
            require_once \FormaLms\lib\Forma::inc(_lms_ . '/admin/models/CourseAlms.php');
        }
    }
}
