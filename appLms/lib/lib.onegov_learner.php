<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Read-only learner figures for the 1Gov learner screens (dashboard overview, course cards).
 * Only called on 1Gov; every query reads existing tables and is bounded by the learner.
 */
class OneGovLearner
{
    /** courseuser.status: 0 subscribed, 1 in progress, 2 completed, 4 suspended (excluded, as in My Courses). */
    public static function overview(int $idUser): array
    {
        $byStatus = [0 => 0, 1 => 0, 2 => 0];
        $re = sql_query('SELECT status, COUNT(*) FROM %lms_courseuser WHERE idUser = ' . $idUser . ' AND waiting = 0 AND status <> 4 GROUP BY status');
        while ($re && ([$status, $count] = sql_fetch_row($re))) {
            $byStatus[(int) $status] = ($byStatus[(int) $status] ?? 0) + (int) $count;
        }

        [$certificates] = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_certificate_assign WHERE id_user = ' . $idUser)) ?: [0];

        return [
            'totalCourses' => array_sum($byStatus),
            'inProgress' => $byStatus[1],
            'completed' => $byStatus[2],
            'certificates' => (int) $certificates,
            // the same source as the dashboard's Hours Spent chart, so the two agree
            'secondsThisWeek' => (int) (getWeeklyTimeChartData($idUser)['total_seconds'] ?? 0),
        ];
    }

    /** Time spent and last visit per course (tracksession), for the given courses only: [idCourse => ['seconds' => int, 'last' => ?string]]. */
    public static function activityPerCourse(int $idUser, array $courseIds): array
    {
        $ids = array_filter(array_map('intval', $courseIds));
        if ($ids === []) {
            return [];
        }
        $out = [];
        $re = sql_query('SELECT idCourse, SUM(' . sql_gettime_difference('enterTime', 'lastTime') . '), MAX(lastTime) FROM %lms_tracksession'
            . ' WHERE idUser = ' . $idUser . ' AND idCourse IN (' . implode(',', $ids) . ') GROUP BY idCourse');
        while ($re && ([$idCourse, $seconds, $last] = sql_fetch_row($re))) {
            $out[(int) $idCourse] = ['seconds' => max(0, (int) $seconds), 'last' => $last ?: null];
        }

        return $out;
    }

    /** "0h 19m", as on the 1Gov designs. */
    public static function duration(int $seconds): string
    {
        return intdiv($seconds, 3600) . 'h ' . intdiv($seconds % 3600, 60) . 'm';
    }

    /** Category name (last segment of the category path) per id, for course chips: [idCategory => name]. */
    public static function categoryNames(array $categoryIds): array
    {
        $ids = array_filter(array_map('intval', $categoryIds));
        if (!$ids) {
            return [];
        }
        $names = [];
        $re = sql_query('SELECT idCategory, path FROM %lms_category WHERE idCategory IN (' . implode(',', array_unique($ids)) . ')');
        while ($re && ([$id, $path] = sql_fetch_row($re))) {
            $name = trim(strrchr('/' . $path, '/'), "/ \t");
            if ($name !== '' && $name !== 'root') { // the tree root has no meaningful name
                $names[(int) $id] = $name;
            }
        }

        return $names;
    }

    /**
     * 1Gov Curricula: the learner's courses of one learning path in path order, with the same rules as
     * appLms/views/coursepath/coursepath.php: a course is locked until every course in its path
     * prerequisites is completed (courseuser.status = _CUS_END), entry goes through Man_Course::canEnterCourse,
     * and the current activity is the first enrolled course that is neither completed nor locked.
     * Path courses the learner is not enrolled on are listed as "not enrolled" (they count in the path total).
     *
     * @param array $enrolled CoursepathLms::getCoursepathCourseDetails() rows of this path, in path order
     */
    public static function coursepathSteps(int $idUser, int $idPath, array $enrolled): array
    {
        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.subscribe.php';

        $rows = array_values($enrolled);
        $enrolledIds = array_map('intval', array_column($rows, 'idCourse'));

        // path courses without an enrolment (getCoursepathCourseDetails joins courseuser, so it skips them)
        $re = sql_query('SELECT c.idCourse, c.name, c.course_type, cpc.prerequisites, cpc.sequence'
            . ' FROM %lms_coursepath_courses AS cpc JOIN %lms_course AS c ON c.idCourse = cpc.id_item'
            . ' WHERE cpc.id_path = ' . $idPath
            . ($enrolledIds ? ' AND cpc.id_item NOT IN (' . implode(',', $enrolledIds) . ')' : ''));
        while ($re && ($row = sql_fetch_assoc($re))) {
            $row['status'] = null;
            $rows[] = $row;
        }
        // path order; PHP's sort is stable, so equal sequences keep the order the model returned
        usort($rows, static fn ($a, $b) => (int) $a['sequence'] <=> (int) $b['sequence']);

        // per-user access data, the same columns the legacy view passes to canEnterCourse
        $access = [];
        if ($enrolledIds) {
            $re = sql_query('SELECT c.idCourse, c.course_type, c.idCategory, c.code, c.name, c.description, c.difficult, c.status AS course_status, c.course_edition,'
                . ' c.max_num_subscribe, c.create_date, c.direct_play, c.img_othermaterial, c.course_demo, c.use_logo_in_courselist, c.img_course, c.lang_code,'
                . ' c.course_vote, c.date_begin, c.date_end, c.valid_time, c.show_result, c.userStatusOp,'
                . ' cu.status AS user_status, cu.level, cu.date_inscr, cu.date_first_access, cu.date_complete, cu.waiting'
                . ' FROM %lms_course AS c JOIN %lms_courseuser AS cu ON c.idCourse = cu.idCourse'
                . ' WHERE cu.idUser = ' . $idUser . ' AND c.idCourse IN (' . implode(',', $enrolledIds) . ')');
            while ($re && ($row = sql_fetch_assoc($re))) {
                $access[(int) $row['idCourse']] = $row;
            }
        }

        // completion of every prerequisite course, in one query
        $prereqIds = [];
        foreach ($rows as $row) {
            foreach (explode(',', (string) $row['prerequisites']) as $id) {
                if ((int) $id > 0) {
                    $prereqIds[(int) $id] = true;
                }
            }
        }
        $completed = [];
        $names = array_column($rows, 'name', 'idCourse');
        if ($prereqIds) {
            $ids = implode(',', array_keys($prereqIds));
            $re = sql_query('SELECT idCourse FROM %lms_courseuser WHERE idUser = ' . $idUser . ' AND status = ' . _CUS_END . ' AND idCourse IN (' . $ids . ')');
            while ($re && ([$id] = sql_fetch_row($re))) {
                $completed[(int) $id] = true;
            }
            $missing = array_diff(array_keys($prereqIds), array_map('intval', array_keys($names)));
            if ($missing) {
                $re = sql_query('SELECT idCourse, name FROM %lms_course WHERE idCourse IN (' . implode(',', $missing) . ')');
                while ($re && ([$id, $name] = sql_fetch_row($re))) {
                    $names[$id] = $name;
                }
            }
        }

        $steps = [];
        $current = null;
        foreach ($rows as $row) {
            $id = (int) $row['idCourse'];
            $required = array_values(array_filter(array_map('intval', explode(',', (string) $row['prerequisites']))));
            $pending = array_values(array_filter($required, static fn ($r) => empty($completed[$r])));
            $isEnrolled = $row['status'] !== null;
            $status = $isEnrolled ? (int) $row['status'] : null;

            if (!$isEnrolled) {
                $state = 'not_enrolled';
            } elseif ($status === _CUS_END) {
                $state = 'completed';
            } elseif ($pending) {
                $state = 'locked';
            } elseif ($status === _CUS_BEGIN) {
                $state = 'in_progress';
            } else {
                $state = 'not_started';
            }

            $info = $access[$id] ?? null;
            $entry = ($isEnrolled && $info) ? Man_Course::canEnterCourse($info, $idPath) : ['can' => false, 'reason' => ''];
            $begin = $info && strtotime((string) $info['date_begin']) > 0 ? date('d M Y', strtotime($info['date_begin'])) : '';
            $end = $info && strtotime((string) $info['date_end']) > 0 ? date('d M Y', strtotime($info['date_end'])) : '';

            $step = [
                'id' => $id,
                'name' => $row['name'],
                'type' => $row['course_type'],
                'state' => $state,
                'can' => (bool) $entry['can'] && $state !== 'locked',
                'reason' => (string) $entry['reason'],
                'url' => 'index.php?modname=course&op=aula&idCourse=' . $id,
                'requires' => array_map(static fn ($r) => trim((string) ($names[$r] ?? ('#' . $r))), $required),
                'pending' => count($pending),
                'begin' => $begin,
                'end' => $end,
            ];
            if ($current === null && in_array($state, ['in_progress', 'not_started'], true)) {
                $current = count($steps);
            }
            $steps[] = $step;
        }

        return ['steps' => $steps, 'current' => $current];
    }

    /**
     * 1Gov My Skills: the learner's acquired competences (CompetencesAdm::getUserCompetences, score_got > 0) with
     * their category, description and award history, plus the competences their current courses will award.
     * Read-only. Award history comes from competence_track (course_finish rows carry the course).
     *
     * @param array $ucomps      CompetencesAdm::getUserCompetences()
     * @param array $ucompsInfo  CompetencesAdm::getCompetencesInfo(array_keys($ucomps))
     * @param array $required    FunctionalrolesAdm::getUserRequiredCompetences() ([id_competence => [id_fncrole => obj]])
     */
    public static function skills(int $idUser, array $ucomps, array $ucompsInfo, array $required): array
    {
        require_once _lms_ . '/lib/lib.subscribe.php';
        $lang = Lang::get();
        $pick = static function (array $langs, string $field) use ($lang): string {
            $value = trim((string) ($langs[$lang][$field] ?? ''));
            if ($value === '') {
                foreach ($langs as $l) {
                    if (trim((string) ($l[$field] ?? '')) !== '') {
                        return trim((string) $l[$field]);
                    }
                }
            }

            return $value;
        };
        $plain = static fn ($html) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8')));

        // category names
        $catIds = array_filter(array_unique(array_map(static fn ($c) => (int) $c->id_category, $ucompsInfo)));
        $categories = [];
        $categoryNames = static function (array $ids) use (&$categories, $lang) {
            $ids = array_diff(array_filter(array_map('intval', $ids)), array_keys($categories));
            if (!$ids) {
                return;
            }
            $re = sql_query('SELECT id_category, lang_code, name FROM %lms_competence_category_lang WHERE id_category IN (' . implode(',', $ids) . ')');
            while ($re && ([$id, $code, $name] = sql_fetch_row($re))) {
                if (trim((string) $name) !== '' && (!isset($categories[(int) $id]) || $code === $lang)) {
                    $categories[(int) $id] = trim($name);
                }
            }
        };
        $categoryNames($catIds);

        // award history: every operation on these competences for this user, newest first
        $history = [];
        $courseIds = [];
        if ($ucompsInfo) {
            $re = sql_query('SELECT id_competence, operation, id_course, date_assignment, score_assigned FROM %lms_competence_track'
                . ' WHERE id_user = ' . $idUser . ' AND id_competence IN (' . implode(',', array_keys($ucompsInfo)) . ')'
                . ' ORDER BY date_assignment DESC, id_track DESC');
            while ($re && ($row = sql_fetch_assoc($re))) {
                $history[(int) $row['id_competence']][] = $row;
                if ((int) $row['id_course'] > 0) {
                    $courseIds[(int) $row['id_course']] = true;
                }
            }
        }

        // skills the learner's unfinished courses will award (enrolled, not completed), not yet acquired
        $upcoming = [];
        $re = sql_query('SELECT cc.id_competence, cc.id_course, cc.score FROM %lms_competence_course cc'
            . ' JOIN %lms_courseuser cu ON cu.idCourse = cc.id_course AND cu.idUser = ' . $idUser
            . ' WHERE cu.status IN (' . _CUS_SUBSCRIBED . ',' . _CUS_BEGIN . ') AND cu.waiting = 0');
        while ($re && ([$idComp, $idCourse, $score] = sql_fetch_row($re))) {
            if (!isset($ucomps[(int) $idComp])) {
                $upcoming[(int) $idComp][] = (int) $idCourse;
                $courseIds[(int) $idCourse] = true;
            }
        }

        $courseNames = [];
        if ($courseIds) {
            $re = sql_query('SELECT idCourse, name FROM %lms_course WHERE idCourse IN (' . implode(',', array_keys($courseIds)) . ')');
            while ($re && ([$id, $name] = sql_fetch_row($re))) {
                $courseNames[(int) $id] = trim($name);
            }
        }

        $typologies = (new CompetencesAdm())->getCompetenceTypologies();
        $recentSince = strtotime('-90 days');
        $skills = [];
        foreach ($ucompsInfo as $id => $info) {
            $id = (int) $id;
            $events = [];
            foreach ($history[$id] ?? [] as $row) {
                $events[] = [
                    'operation' => $row['operation'],
                    'course' => (int) $row['id_course'] > 0 ? ($courseNames[(int) $row['id_course']] ?? '') : '',
                    'id_course' => (int) $row['id_course'],
                    'date' => $row['date_assignment'],
                    'score' => (float) $row['score_assigned'],
                ];
            }
            $sources = [];
            foreach ($events as $e) {
                if ($e['operation'] === 'course_finish' && $e['course'] !== '') {
                    $sources[$e['id_course']] = $e['course'];
                }
            }
            $date = (string) $ucomps[$id]->last_assign_date;
            $req = $required[$id] ?? null;
            $skills[] = [
                'id' => $id,
                'name' => $pick($info->langs ?? [], 'name') ?: ('#' . $id),
                'description' => $plain($pick($info->langs ?? [], 'description')),
                'category' => $categories[(int) $info->id_category] ?? '',
                'typology' => (string) $info->typology,
                'typology_label' => $typologies[$info->typology] ?? ucfirst((string) $info->typology),
                'is_score' => $info->type === 'score',
                'score' => (float) $ucomps[$id]->score_got,
                'date' => strtotime($date) > 0 ? $date : '',
                'recent' => strtotime($date) >= $recentSince,
                'sources' => $sources,
                'events' => $events,
                'required' => $req !== null,
                'required_score' => $req ? max(array_map(static fn ($r) => (float) $r->score, (array) $req)) : 0,
            ];
        }

        $upcomingSkills = [];
        if ($upcoming) {
            $info = (new CompetencesAdm())->getCompetencesInfo(array_keys($upcoming)) ?: [];
            $categoryNames(array_map(static fn ($c) => (int) $c->id_category, $info));
            foreach ($info as $id => $c) {
                $upcomingSkills[] = [
                    'id' => (int) $id,
                    'name' => $pick($c->langs ?? [], 'name') ?: ('#' . $id),
                    'category' => $categories[(int) $c->id_category] ?? '',
                    'courses' => array_values(array_filter(array_map(static fn ($cid) => $courseNames[$cid] ?? '', array_unique($upcoming[$id])))),
                    'course_ids' => array_values(array_unique($upcoming[$id])),
                ];
            }
            usort($upcomingSkills, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        }

        // newest first by default
        usort($skills, static fn ($a, $b) => strcmp($b['date'], $a['date']) ?: strcasecmp($a['name'], $b['name']));

        $awardingCourses = [];
        foreach ($skills as $sk) {
            $awardingCourses += $sk['sources'];
        }

        return [
            'skills' => $skills,
            'upcoming' => $upcomingSkills,
            'stats' => [
                'total' => count($skills),
                'categories' => count(array_unique(array_filter(array_column($skills, 'category')))),
                'recent' => count(array_filter($skills, static fn ($sk) => $sk['recent'])),
                'courses' => count($awardingCourses),
            ],
        ];
    }
}
