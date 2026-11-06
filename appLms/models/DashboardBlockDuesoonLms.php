<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Class DashboardBlockDuesoonLms.
 *
 * "Due soon": what is coming up for the learner in the next 30 days, soonest first: the end date of the courses the learner is subscribed to or taking, the days of the
 * classroom sessions the learner is enrolled in, and the skills (competences) that expire. Each line has a coloured when-label (red from today to tomorrow, amber within a week,
 * blue later). The block only reads.
 */
class DashboardBlockDuesoonLms extends DashboardBlockLms
{
    public const DAYS_AHEAD = 30;
    public const DEFAULT_MAX_ITEMS = 5;

    public function parseConfig($jsonConfig)
    {
        $this->parseBaseConfig($jsonConfig);
    }

    public function getAvailableTypesForBlock()
    {
        return self::ALLOWED_TYPES;
    }

    public function getForm()
    {
        $form = parent::getForm();

        $form[] = DashboardBlockForm::getFormItem($this, 'max_items_number', DashboardBlockForm::FORM_TYPE_NUMBER, false);

        return $form;
    }

    public function getViewData()
    {
        $data = $this->getCommonViewData();
        $data['due'] = $this->getDue();

        return $data;
    }

    public function getViewPath()
    {
        return $this->viewPath;
    }

    public function getViewFile()
    {
        return $this->viewFile;
    }

    public function getLink()
    {
        return 'index.php?r=lms/mycourses/show';
    }

    public function getRegisteredActions()
    {
        return [];
    }

    private function getDue(): array
    {
        $idUser = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId();
        if ($idUser <= 0) {
            return ['items' => []];
        }

        $max = (int) (($this->data ?? [])['max_items_number'] ?? self::DEFAULT_MAX_ITEMS);
        $max = $max > 0 ? min($max, 10) : self::DEFAULT_MAX_ITEMS;

        $today = new DateTimeImmutable('today');
        $until = $today->modify('+' . self::DAYS_AHEAD . ' days')->setTime(23, 59, 59);

        $items = array_merge(
            $this->courseDeadlines($idUser, $today, $until),
            $this->classroomSessions($idUser, $today, $until),
            $this->skillExpiries($idUser, $today, $until)
        );

        usort($items, static fn ($a, $b) => $a['when'] <=> $b['when']);
        $items = array_slice($items, 0, $max);

        foreach ($items as &$item) {
            $days = (int) $today->diff((new DateTimeImmutable($item['when']))->setTime(0, 0))->format('%r%a');
            if ($days <= 0) {
                $label = Lang::t('_DASHBOARD_TODAY', 'dashboard');
                $tone = 'danger';
            } elseif ($days === 1) {
                $label = Lang::t('_DASHBOARD_TOMORROW', 'dashboard');
                $tone = 'danger';
            } elseif ($days <= 7) {
                $label = str_replace('[days]', (string) $days, Lang::t('_DASHBOARD_IN_DAYS', 'dashboard'));
                $tone = 'warning';
            } else {
                $label = (new DateTimeImmutable($item['when']))->format('j M');
                $tone = 'info';
            }
            $item['label'] = $label;
            $item['tone'] = $tone;
            $item['date'] = (new DateTimeImmutable($item['when']))->format('D j M Y' . ($item['time'] ? ', H:i' : ''));
        }
        unset($item);

        return ['items' => $items];
    }

    /** The end date of the e-learning courses the learner is subscribed to or taking. */
    private function courseDeadlines(int $idUser, DateTimeImmutable $today, DateTimeImmutable $until): array
    {
        $query = 'SELECT c.idCourse AS id_course, c.name AS name, c.date_end AS date_end '
            . 'FROM %lms_course AS c JOIN %lms_courseuser AS cu ON (c.idCourse = cu.idCourse) '
            . "WHERE cu.idUser = $idUser AND cu.waiting = 0 AND cu.status IN (0,1) AND c.status IN (1,2) AND c.course_type = 'elearning' "
            . "AND c.date_end >= '" . $today->format('Y-m-d') . "' AND c.date_end <= '" . $until->format('Y-m-d') . "'";
        $items = [];
        $result = sql_query($query);
        foreach ($result ?: [] as $row) {
            $items[] = [
                'kind' => 'course',
                'icon' => 'calendar-clock',
                'title' => stripslashes((string) $row['name']),
                'sub' => Lang::t('_DASHBOARD_DUE_COURSE', 'dashboard'),
                'when' => substr((string) $row['date_end'], 0, 10),
                'time' => false,
                'url' => 'index.php?modname=course&op=aula&idCourse=' . (int) $row['id_course'],
            ];
        }

        return $items;
    }

    /** The days of the classroom sessions the learner is enrolled in. */
    private function classroomSessions(int $idUser, DateTimeImmutable $today, DateTimeImmutable $until): array
    {
        $query = 'SELECT c.idCourse AS id_course, c.name AS name, cdd.date_begin AS date_begin '
            . 'FROM %lms_course_date_day AS cdd '
            . 'JOIN %lms_course_date AS cd ON (cd.id_date = cdd.id_date) '
            . 'JOIN %lms_course AS c ON (c.idCourse = cd.id_course) '
            . "JOIN %lms_course_date_user AS cdu ON (cdu.id_date = cd.id_date AND cdu.id_user = $idUser) "
            . "WHERE cdd.date_begin >= '" . (new DateTimeImmutable('now'))->format('Y-m-d H:i:s') . "' AND cdd.date_begin <= '" . $until->format('Y-m-d H:i:s') . "' "
            . 'AND c.status IN (1,2)';
        $items = [];
        $result = sql_query($query);
        foreach ($result ?: [] as $row) {
            $items[] = [
                'kind' => 'session',
                'icon' => 'users',
                'title' => stripslashes((string) $row['name']),
                'sub' => Lang::t('_DASHBOARD_DUE_SESSION', 'dashboard'),
                'when' => (string) $row['date_begin'],
                'time' => true,
                'url' => 'index.php?modname=course&op=aula&idCourse=' . (int) $row['id_course'],
            ];
        }

        return $items;
    }

    /** The skills (competences) that expire: the date of the last assignment plus the validity (in days) of the competence. */
    private function skillExpiries(int $idUser, DateTimeImmutable $today, DateTimeImmutable $until): array
    {
        $query = 'SELECT cl.name AS name, cu.last_assign_date AS last_assign, c.expiration AS expiration '
            . 'FROM %lms_competence_user AS cu '
            . 'JOIN %lms_competence AS c ON (c.id_competence = cu.id_competence) '
            . 'JOIN %lms_competence_lang AS cl ON (cl.id_competence = c.id_competence AND cl.lang_code = ' . "'" . addslashes(Lang::get()) . "') "
            . "WHERE cu.id_user = $idUser AND c.expiration > 0";
        $items = [];
        $result = sql_query($query);
        foreach ($result ?: [] as $row) {
            if (empty($row['last_assign']) || strtotime((string) $row['last_assign']) <= 0) {
                continue;
            }
            $expires = (new DateTimeImmutable((string) $row['last_assign']))->modify('+' . (int) $row['expiration'] . ' days');
            if ($expires < $today || $expires > $until) {
                continue;
            }
            $items[] = [
                'kind' => 'skill',
                'icon' => 'award',
                'title' => stripslashes((string) $row['name']),
                'sub' => Lang::t('_DASHBOARD_DUE_SKILL', 'dashboard'),
                'when' => $expires->format('Y-m-d'),
                'time' => false,
                'url' => '',
            ];
        }

        return $items;
    }
}