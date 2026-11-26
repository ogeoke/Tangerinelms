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

function mycompetences(&$url)
{
    checkPerm('view');

    $html = '';
    $html .= useNewUi()
        ? getContentHeader(Lang::t('_MYCOMPETENCES', 'menu_over'), [['label' => 'Achievements'], ['label' => Lang::t('_MYCOMPETENCES', 'menu_over')]], 'Skills you have gained by completing courses.')
        : getTitleArea(is1Gov() ? Lang::t('_MYCOMPETENCES', 'menu_over') : Lang::t('_COMPETENCES'), 'competences');
    $html .= '<div class="std_block">';

    $cmodel = new CompetencesAdm();
    $fmodel = new FunctionalrolesAdm();
    $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

    $ucomps = $cmodel->getUserCompetences($id_user);
    $rcomps = $fmodel->getUserRequiredCompetences($id_user);

    $ucomps_info = $cmodel->getCompetencesInfo(array_keys($ucomps));
    $language = Lang::get();
    $_typologies = $cmodel->getCompetenceTypologies();
    $_types = $cmodel->getCompetenceTypes();
    $icon_actv = '<span class="ico-only subs_actv"><i data-lucide="circle-check" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_COMPETENCE_OBTAINED', 'competences') . '</span></span>';
    $icon_req = '<span class="ico-only subs_actv"><i data-lucide="circle-check" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_MANDATORY', 'competences') . '</span></span>';

    if (useNewUi()) {
        // 1Gov: skills dashboard (summary, filters, cards with details) from the same records
        require_once _lms_ . '/lib/lib.onegov_learner.php';
        $og = OneGovLearner::skills((int) $id_user, (array) $ucomps, (array) $ucomps_info, (array) $rcomps);
        ob_start();
        include __DIR__ . '/_onegov_skills.php';
        $html .= ob_get_clean() . '</div>';
        cout($html, 'content');

        return;
    }

    //*******************

    $has_no_competences = empty($ucomps_info);

    if ($has_no_competences) {
        $html .= '<div class="d-flex flex-column align-items-center justify-content-center text-center" style="padding: 60px 20px;">'
                . '<span class="d-flex align-items-center justify-content-center rounded-circle mb-20" style="width: 90px; height: 90px; background-color: var(--color-primary-light);">'
                . '<i data-lucide="badge-check" style="width: 40px; height: 40px; color: var(--color-primary);"></i>'
                . '</span>'
                . '<h4 class="text-dark mb-10">' . Lang::t('_NO_COMPETENCES_FOUND', 'competences', [], false, 'No competences yet') . '</h4>'
                . '<p class="text-fade mb-0" style="max-width: 420px;">' . Lang::t('_NO_COMPETENCES_FOUND_DESC', 'competences', [], false, 'You haven\'t earned any competences yet. Your achieved competences will appear here as you progress through your learning.') . '</p>'
                . '</div>';
    } else {
        require_once _base_ . '/lib/lib.table.php';
        $table = new Table(Tangerine365\lib\Get::sett('visuItem'), Lang::t('_COMPETENCES'), Lang::t('_COMPETENCES'));

        $style_h = ['', '', 'image', 'image', 'image', 'image', 'image'];
        $label_h = [
            Lang::t('_NAME', 'competences'),
            Lang::t('_TYPOLOGY', 'competences'),
            Lang::t('_TYPE', 'standard'),
            Lang::t('_SCORE', 'competences'),
            Lang::t('_DATE_LAST_COMPLETE', 'subscribe'),
            Lang::t('_COMPETENCES_REQUIRED', 'competences'),
        ];

        $table->addHead($label_h, $style_h);

        foreach ($ucomps_info as $id_competence => $cinfo) {
            $line = [];

            $line[] = $cinfo->langs[$language]['name'];
            $line[] = $_typologies[$cinfo->typology];
            $line[] = $_types[$cinfo->type];
            $line[] = ($cinfo->type == 'score' ? '<b>' . $ucomps[$id_competence]->score_got . '</b>' : $icon_actv);
            $line[] = Format::date($ucomps[$id_competence]->last_assign_date, 'datetime');
            $line[] = array_key_exists($id_competence, $rcomps) ? $icon_req : '';

            $table->addBody($line);
        }

        $html .= $table->getTable();
    }

    $html .= '</div>';

    $html .= Form::openForm('beck_url', 'index.php');
    $html .= Form::openButtonSpace($has_no_competences ? 'form_elem_button text-center' : false);
    $html .= Form::getButton('closebtn', 'close', Lang::t('_CLOSE', 'standard'),'forma-button forma-button-v1');
    $html .= Form::closeButtonSpace();
    $html .= Form::closeform();

    cout($html, 'content');
}

// ================================================================================

function mycompetencesDispatch($op)
{
    require_once _base_ . '/lib/lib.urlmanager.php';
    $url = UrlManager::getInstance('competences');
    $url->setStdQuery('modname=mycompetences&op=mycompetences');

    switch ($op) {
        case 'mycompetences':
        default:
            mycompetences($url);
    }
}
