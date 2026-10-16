<?php

namespace Plugin\CourseCreator\Content;

use Plugin\AiCore\Support\SqlRepository;
use Plugin\CourseCreator\Draft\CourseDraft;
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

    public function __construct(?ImageStore $images = null)
    {
        $this->images = $images ?: new ImageStore();
    }

    /**
     * @param array $draft the course draft; with 'draft_id', the pictures of its lessons are put in the lessons
     *
     * @return array course_id, failed (titles of lessons that could not be added), images_failed (pictures that could not be added; their lessons were made without)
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
        $failed = $this->lessons($courseId, $draft, $userId);

        return ['course_id' => $courseId, 'failed' => $failed, 'images_failed' => $this->imagesFailed];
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

    /** @return string[] titles of the lessons that could not be added */
    private function lessons(int $courseId, array $draft, int $userId): array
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
                    $html = LessonHtml::withPictures((string)$lesson['body'], $this->pictures($draft, $lesson, $courseId));
                    $html = trim(strip_tags($html)) !== '' ? $html : $html . '<p>' . CourseDraft::PLACEHOLDER . '</p>';
                    if (!sql_query('INSERT INTO %lms_htmlpage (title, textof, author) VALUES (' . $this->q($lesson['title']) . ', ' . $this->q($html) . ', ' . $userId . ')')) {
                        throw new \RuntimeException('page');
                    }
                    $pageId = (int)sql_insert_id();
                    $organisation->addItem($folderId, $lesson['title'], 'htmlpage', $pageId, '0', '0', $userId, '1.0', '_DIFFICULT_MEDIUM', '', '', '', '', date('Y-m-d H:i:s'));
                } catch (\Throwable $e) {
                    $failed[] = $lesson['title'];
                }
            }
        }

        return $failed;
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

    private function load(): void
    {
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.manmenu.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.course.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/organization/orglib.php');
        if (!class_exists('CourseAlms', false)) {
            require_once \FormaLms\lib\Forma::inc(_lms_ . '/admin/models/CourseAlms.php');
        }
    }
}
