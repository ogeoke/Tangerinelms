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
 * Class DashboardBlockMyskillsLms.
 *
 * "My skills": the skills (competences) of the learner. A skill that the learner's company role asks for is shown with a bar, how much of the asked score the learner has
 * ("75 of 80") and a colour (green when reached, blue from 70%, amber below); the biggest gaps come first. A skill without a requirement is shown with its score only
 * (no bar: the scale of such a score is not known), a skill of the kind "obtained or not" with "Achieved". The block only reads.
 */
class DashboardBlockMyskillsLms extends DashboardBlockLms
{
    public const DEFAULT_MAX_SKILLS = 5;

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

        $form[] = DashboardBlockForm::getFormItem($this, 'max_skills_number', DashboardBlockForm::FORM_TYPE_NUMBER, false);

        return $form;
    }

    public function getViewData()
    {
        $data = $this->getCommonViewData();
        $data['skills'] = $this->getSkills();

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
        return '#';
    }

    public function getRegisteredActions()
    {
        return [];
    }

    private function getSkills(): array
    {
        $idUser = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        if ($idUser <= 0) {
            return ['items' => []];
        }

        $max = (int) (($this->data ?? [])['max_skills_number'] ?? self::DEFAULT_MAX_SKILLS);
        $max = $max > 0 ? min($max, 12) : self::DEFAULT_MAX_SKILLS;
        $lang = addslashes((string) Lang::get());

        // what the company roles of the learner ask for (the highest score when two roles ask for the same skill)
        $required = [];
        $query = 'SELECT fc.id_competence AS id_competence, MAX(fc.score) AS score FROM %adm_fncrole_competence AS fc '
            . "WHERE fc.id_fncrole IN (SELECT gm.idst FROM %adm_group_members AS gm WHERE gm.idstMember = $idUser) GROUP BY fc.id_competence";
        foreach (sql_query($query) ?: [] as $row) {
            $required[(int) $row['id_competence']] = (int) $row['score'];
        }

        // what the learner has
        $owned = [];
        $query = 'SELECT cu.id_competence AS id_competence, cu.score_got AS score_got, c.type AS type FROM %lms_competence_user AS cu '
            . "JOIN %lms_competence AS c ON (c.id_competence = cu.id_competence) WHERE cu.id_user = $idUser";
        foreach (sql_query($query) ?: [] as $row) {
            $owned[(int) $row['id_competence']] = ['got' => (int) $row['score_got'], 'type' => (string) $row['type']];
        }

        $ids = array_unique(array_merge(array_keys($required), array_keys($owned)));
        if (!$ids) {
            return ['items' => []];
        }

        $names = [];
        $query = 'SELECT l.id_competence AS id_competence, l.name AS name FROM %lms_competence_lang AS l '
            . 'WHERE l.id_competence IN (' . implode(',', array_map('intval', $ids)) . ") AND l.lang_code = '$lang'";
        foreach (sql_query($query) ?: [] as $row) {
            $names[(int) $row['id_competence']] = (string) $row['name'];
        }

        $items = [];
        foreach ($ids as $id) {
            if (!isset($names[$id])) {
                continue;
            }
            $got = $owned[$id]['got'] ?? 0;
            $type = $owned[$id]['type'] ?? 'score';
            $req = $required[$id] ?? 0;
            $item = ['name' => $names[$id], 'bar' => false, 'percent' => 0, 'tone' => 'info', 'text' => '', 'note' => '', 'order' => 0.0];
            if ($req > 0) {
                $percent = (int) max(0, min(100, round($got / $req * 100)));
                $item['bar'] = true;
                $item['percent'] = $percent;
                $item['tone'] = $percent >= 100 ? 'success' : ($percent >= 70 ? 'info' : 'warning');
                $item['text'] = str_replace(['[got]', '[required]'], [(string) $got, (string) $req], Lang::t('_DASHBOARD_SKILL_OF_REQUIRED', 'dashboard'));
                $item['note'] = $got >= $req ? Lang::t('_DASHBOARD_SKILL_REACHED', 'dashboard') : str_replace('[points]', (string) ($req - $got), Lang::t('_DASHBOARD_SKILL_POINTS_TO', 'dashboard'));
                $item['order'] = $percent; // the biggest gaps first
            } elseif (isset($owned[$id])) {
                $item['text'] = $type === 'flag' ? Lang::t('_DASHBOARD_SKILL_ACHIEVED', 'dashboard') : str_replace('[got]', (string) $got, Lang::t('_DASHBOARD_SKILL_SCORE', 'dashboard'));
                $item['note'] = Lang::t('_DASHBOARD_SKILL_NO_REQ', 'dashboard');
                $item['order'] = 1000 + (1000 - $got); // after the skills with a requirement, the best first
            } else {
                continue;
            }
            $items[] = $item;
        }

        usort($items, static fn ($a, $b) => $a['order'] <=> $b['order']);

        return ['items' => array_slice($items, 0, $max)];
    }
}