<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

require_once _lms_ . '/admin/models/AnalyticsAlms.php';

/**
 * Report > Learner engagement, Course effectiveness and Skills gap.
 */
class AnalyticsAlmsController extends AlmsController
{
    // tables on screen; the export always has every row
    const MAX_ROWS_ON_SCREEN = 500;

    /** @var AnalyticsAlms */
    protected $model;

    public function init()
    {
        parent::init();
        checkPerm('view', false, 'analytics', 'lms');
        $this->model = new AnalyticsAlms();
    }

    /**
     * How learners use the LMS: logins, sessions, busy days and hours, overdue learners who went quiet.
     */
    public function engagementTask()
    {
        $filter = $this->analyticsFilter();
        $data = $this->model->getEngagement($filter['days'], $filter['idOrg']);

        $this->render('engagement', [
            'filter' => $filter,
            'data' => $data,
            'idle' => array_slice($data['idle'], 0, self::MAX_ROWS_ON_SCREEN),
            'idle_total' => count($data['idle']),
            'departments' => $this->model->getDepartmentOptions(),
            'periods' => $this->periods(),
            'inactive_days' => AnalyticsMath::INACTIVE_DAYS,
        ]);
    }

    /**
     * Enrolled, started and completed per course, scores, tests and certificates; the courses that need attention first.
     */
    public function effectivenessTask()
    {
        $filter = $this->analyticsFilter();
        $data = $this->model->getCourseEffectiveness($filter['days'], $filter['idOrg'], $filter['idCourse']);

        $this->render('effectiveness', [
            'filter' => $filter,
            'data' => $data,
            'courses' => array_slice($data['courses'], 0, self::MAX_ROWS_ON_SCREEN),
            'courses_total' => count($data['courses']),
            'lowest' => AnalyticsMath::lowestCompletion($data['courses']),
            'departments' => $this->model->getDepartmentOptions(),
            'course_options' => $this->model->getCourses(),
            'periods' => $this->periods(),
            'min_enrolled' => AnalyticsMath::MIN_ENROLLED,
        ]);
    }

    /**
     * What learners want to develop against what the catalogue teaches.
     */
    public function skillsTask()
    {
        $this->refuseSkillsOn1Gov();
        $filter = $this->analyticsFilter();
        $available = $this->model->skillsAvailable();
        $data = $available ? $this->model->getSkillsGap($filter['idOrg']) : ['learners' => 0, 'skills' => [], 'catalogue' => 0];

        $this->render('skills', [
            'filter' => $filter,
            'available' => $available,
            'data' => $data,
            'skills' => array_slice($data['skills'], 0, self::MAX_ROWS_ON_SCREEN),
            'departments' => $this->model->getDepartmentOptions(),
        ]);
    }

    /**
     * Export of one of the three pages, as .xlsx or .csv.
     */
    public function exportTask()
    {
        require_once _base_ . '/lib/lib.download.php';

        $what = Tangerine365\lib\Get::req('what', DOTY_STRING, 'engagement');
        $format = Tangerine365\lib\Get::req('format', DOTY_STRING, 'xlsx') === 'csv' ? 'csv' : 'xlsx';
        $filter = $this->analyticsFilter();
        $t = function ($key, $default) {
            return Lang::t($key, 'report', [], false, $default);
        };

        if ($what === 'effectiveness') {
            $title = $t('_ANALYTICS_EFFECTIVENESS', 'Course effectiveness');
            $head = [Lang::t('_COURSE', 'standard'), $t('_ANALYTICS_ENROLLED', 'Enrolled'), $t('_ANALYTICS_STARTED', 'Started'),
                $t('_COMPLIANCE_COMPLETED', 'Completed'), $t('_ANALYTICS_START_RATE', 'Start rate (%)'), $t('_COMPLIANCE_COMPLETION_RATE', 'Completion rate (%)'),
                $t('_ANALYTICS_AVG_DAYS', 'Average days to complete'), $t('_COMPLIANCE_AVG_SCORE', 'Average score'),
                $t('_ANALYTICS_TEST_PASS_RATE', 'Test pass rate (%)'), $t('_ANALYTICS_ATTEMPTS', 'Test attempts'), $t('_ANALYTICS_CERTIFICATES', 'Certificates')];
            $lines = [];
            foreach ($this->model->getCourseEffectiveness($filter['days'], $filter['idOrg'], $filter['idCourse'])['courses'] as $c) {
                $lines[] = [$c['name'], $c['enrolled'], $c['started'], $c['completed'], $c['start_rate'], $c['completion_rate'],
                    self::cell($c['avg_days']), self::cell($c['avg_score']), self::cell($c['test_pass_rate']), $c['attempts'], $c['certificates']];
            }
        } elseif ($what === 'skills') {
            $this->refuseSkillsOn1Gov();
            $title = $t('_ANALYTICS_SKILLS', 'Skills gap');
            $head = [$t('_ANALYTICS_SKILL', 'Skill'), $t('_ANALYTICS_WANTED', 'Learners who want to develop it'), $t('_ANALYTICS_HAVE', 'Learners who have it'),
                $t('_ANALYTICS_LEVELS', 'By level'), $t('_ANALYTICS_COURSES', 'Matching courses')];
            $lines = [];
            if ($this->model->skillsAvailable()) {
                foreach ($this->model->getSkillsGap($filter['idOrg'])['skills'] as $s) {
                    $lines[] = [$s['skill'], $s['wanted'], $s['have'], AnalyticsMath::levelsText($s['levels']), $s['courses']];
                }
            }
        } else {
            $title = $t('_ANALYTICS_ENGAGEMENT', 'Learner engagement');
            $head = [Lang::t('_USERNAME', 'standard'), Lang::t('_NAME', 'standard'), $t('_ANALYTICS_OVERDUE_COURSES', 'Overdue courses'),
                $t('_COMPLIANCE_DAYS_OVERDUE', 'Days overdue'), $t('_ANALYTICS_LAST_ACTIVITY', 'Last activity'), $t('_ANALYTICS_DAYS_IDLE', 'Days without activity')];
            $lines = [];
            foreach ($this->model->getOverdueIdleLearners($filter['idOrg']) as $l) {
                $lines[] = [$l['userid'], $l['name'], $l['courses'], $l['max_days_overdue'], $l['last_activity'] ?? '', $l['idle_days'] ?? ''];
            }
        }

        $filename = preg_replace('/[^A-Za-z0-9]+/', '_', $title) . '_' . date('Y-m-d');
        if ($format === 'csv') {
            sendStrAsFile(AnalyticsMath::toCsv($head, $lines), $filename . '.csv');
        }

        require_once _lms_ . '/lib/lib.xlsx.php';
        sendStrAsFile(report_html_to_xlsx(AnalyticsMath::toHtmlTable($title, $head, $lines), $title), $filename . '.xlsx');
    }

    /**
     * @return array days (period), idOrg (department), idCourse
     */
    /** 1Gov does not use the Skills gap page (its menu entry is hidden in CoreMenu). */
    protected function refuseSkillsOn1Gov()
    {
        if (is1Gov()) {
            http_response_code(404);
            accessDenied();
        }
    }

    protected function analyticsFilter()
    {
        return [
            'days' => AnalyticsMath::period(Tangerine365\lib\Get::req('days', DOTY_INT, AnalyticsMath::DEFAULT_PERIOD)),
            'idOrg' => Tangerine365\lib\Get::req('idOrg', DOTY_INT, 0),
            'idCourse' => Tangerine365\lib\Get::req('idCourse', DOTY_INT, 0),
        ];
    }

    /**
     * @return array days => label
     */
    protected function periods()
    {
        $periods = [];
        foreach (AnalyticsMath::PERIODS as $days) {
            $periods[$days] = Lang::t('_ANALYTICS_LAST_DAYS', 'report', ['[days]' => $days], false, 'Last [days] days');
        }

        return $periods;
    }

    protected static function cell($value)
    {
        return $value === null ? '' : $value;
    }
}
