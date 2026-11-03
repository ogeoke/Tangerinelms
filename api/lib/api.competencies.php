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

use Tangerine365\lib\Tangerine365User;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Competencies API for mobile applications.
 */
class Competencies_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
    }

    /**
     * Get the list of competencies attained by the authenticated user.
     *
     * Route: GET /api/competencies
     *
     * Reuses the existing CompetencesAdm model
     * (getUserCompetences, getCompetenceInfo).
     *
     * @param array $params Request parameters
     * @return array Competencies data
     */
    public function index($params)
    {
        try {
            $currentUser = Tangerine365User::getCurrentUser();
            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return ['success' => false, 'message' => 'User is not authenticated'];
            }

            $idst = $currentUser->getIdSt();

            require_once _adm_ . '/models/CompetencesAdm.php';
            $model = new CompetencesAdm();

            $competences = $model->getUserCompetences($idst, false);

            $list = [];
            foreach (($competences ?: []) as $id_competence => $data) {
                $info = $model->getCompetenceInfo($id_competence);
                $langs = !empty($info) && !empty($info->langs) ? $info->langs : [];

                $lang = \Lang::get();
                $name = $langs[$lang]['name'] ?? '';
                $description = $langs[$lang]['description'] ?? '';

                if ($name === '') {
                    foreach ($langs as $langItem) {
                        if (!empty($langItem['name'])) {
                            $name = $langItem['name'];
                            $description = $langItem['description'];
                            break;
                        }
                    }
                }

                $list[] = [
                    'id' => (int)$id_competence,
                    'id_competence' => (int)$id_competence,
                    'name' => $name ?: ('Competence ' . $id_competence),
                    'category' => !empty($info) && !empty($info->id_category)
                        ? (string)$model->getCategoryName((int)$info->id_category, \Lang::get())
                        : null,
                    'level' => null,
                    'score' => (float)$data->score_got,
                    'dateAttained' => !empty($data->last_assign_date) ? date(DATE_ATOM, strtotime($data->last_assign_date)) : null,
                    'description' => $description,
                    'score_got' => (float)$data->score_got,
                    'last_assign_date' => !empty($data->last_assign_date) ? $data->last_assign_date : null,
                    'type' => !empty($info) ? $info->type : null,
                    'typology' => !empty($info) ? $info->typology : null,
                ];
            }

            return [
                'success' => true,
                'message' => 'Competencies fetched successfully',
                'data' => [
                    'attained_count' => count($list),
                    'competencies' => $list,
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }
}
