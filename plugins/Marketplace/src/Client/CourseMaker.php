<?php

namespace Plugin\Marketplace\Client;

use Plugin\Marketplace\Support\Db;

/**
 * Makes the course of a marketplace order in this LMS, and opens or closes it to learners.
 *
 * The course is saved by the course administration's own insCourse() (so the tenant, the administrator's course list, the course menu and roles, the
 * "course created" event and its audit entry all happen as for a course made by hand). It is made in "preparation" status, closed to enrolment, so no learner
 * can see it until it is opened (setLive). An open course has status "available" and free enrolment, so it shows in the course catalogue.
 */
final class CourseMaker
{
    public const BOX_DESCRIPTION_MAX = 140;

    /** @var callable|null fn(array $params): int the new course id, for tests; replaces the course administration */
    public static $creator = null;

    /** @return int the id of the new course; throws RuntimeException with a message for the administrator */
    public function createPlaceholder(array $info): int
    {
        $code = 'MKT-' . (int)($info['id'] ?? 0) . '-' . substr(bin2hex(random_bytes(4)), 0, 6);
        if (self::$creator !== null) {
            return (int)(self::$creator)(self::params($info, $code, 0, 0));
        }
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.manmenu.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.course.php');
        if (!class_exists('CourseAlms', false)) {
            require_once \FormaLms\lib\Forma::inc(_lms_ . '/admin/models/CourseAlms.php');
        }
        $menus = getAllCustom();
        if (!$menus) {
            throw new \RuntimeException('This LMS has no course menu to give the new course.');
        }
        $languages = \FormaLms\lib\Forma::langManager()->getAllLangCode();
        $index = array_search(\Lang::get(), $languages, true);
        $result = (new \CourseAlms())->insCourse(self::params($info, $code, $index === false ? 0 : (int)$index, (int)key($menus)));
        if (!is_array($result) || !isset($result['res'])) {
            throw new \RuntimeException('The LMS could not create the course (' . (is_array($result) && isset($result['err']) ? $result['err'] : 'unknown reason') . ').');
        }
        $row = Db::row('SELECT idCourse FROM %lms_course WHERE code = ' . Db::q($code) . ' ORDER BY idCourse DESC');
        if ($row === null) {
            throw new \RuntimeException('The course was made but could not be found again. Look for the code ' . $code . ' in the course list.');
        }

        return (int)$row['idCourse'];
    }

    /** Opens the course to learners (it shows in the catalogue, anyone can enrol), or closes it again. */
    public function setLive(int $courseId, bool $live): bool
    {
        if (self::$creator !== null) {
            return true;
        }

        return Db::exec('UPDATE %lms_course SET status = ' . ($live ? 1 : 0) . ', subscribe_method = ' . ($live ? 2 : 0) . ', can_subscribe = ' . ($live ? 1 : 0) . ' WHERE idCourse = ' . Db::int($courseId));
    }

    /** The picture of the course in the catalogue. A picture that cannot be kept never stops the course. */
    public function setPicture(int $courseId, string $bytes, string $mime): bool
    {
        if (self::$creator !== null) {
            return true;
        }
        try {
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'][$mime] ?? null;
            if ($ext === null || $bytes === '') {
                return false;
            }
            $folder = rtrim((string)_files_, '/\\') . '/appLms/' . \FormaLms\lib\Get::sett('pathcourse') . '/';
            if (!is_dir($folder)) {
                return false;
            }
            $name = $courseId . '_marketplace_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
            if (file_put_contents($folder . $name, $bytes) === false) {
                return false;
            }

            return Db::exec('UPDATE %lms_course SET img_course = ' . Db::q($name) . ' WHERE idCourse = ' . Db::int($courseId));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** The text of a course as simple paragraphs of HTML (everything is escaped). */
    public static function html(string $text): string
    {
        $html = '';
        foreach (preg_split('/\R{2,}/u', trim($text)) ?: [] as $p) {
            $p = trim($p);
            if ($p !== '') {
                $html .= '<p>' . nl2br(htmlspecialchars($p, ENT_QUOTES, 'UTF-8'), false) . '</p>';
            }
        }

        return $html;
    }

    /** The values insCourse() reads, set as the "new course" form would send them for a closed course in preparation. */
    public static function params(array $info, string $code, int $languageIndex, int $menuId): array
    {
        $summary = trim((string)preg_replace('/\s+/u', ' ', (string)($info['summary'] ?? '')));
        if ($summary === '') {
            $summary = trim((string)preg_replace('/\s+/u', ' ', (string)($info['description'] ?? '')));
        }
        $box = mb_strlen($summary, 'UTF-8') > self::BOX_DESCRIPTION_MAX ? rtrim(mb_substr($summary, 0, self::BOX_DESCRIPTION_MAX - 3, 'UTF-8')) . '...' : $summary;
        $hours = (float)($info['hours'] ?? 0);

        return [
            'course_code' => $code,
            'course_name' => mb_substr(trim((string)$info['title']), 0, 255, 'UTF-8'),
            'course_descr' => self::html((string)($info['description'] ?? $summary)),
            'course_box_descr' => $box,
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
            'course_medium_time' => $hours > 0 ? (string)(int)round($hours * 60) : '0',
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
}
