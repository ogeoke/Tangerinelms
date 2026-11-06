<?php

namespace Tangerine365\lib\CvImport;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * Routes the CV import actions of the profile page:
 *   cv_upload  consent + file picker      cv_review  read the CV, show values to confirm
 *   cv_save    save what was confirmed    cv_delete  delete the CV-imported data
 *   cv_edit    edit skills and career preferences by hand    cv_update  save those edits
 */
final class CvImportController
{
    public const ACTIONS = ['cv_upload', 'cv_review', 'cv_save', 'cv_delete', 'cv_edit', 'cv_update'];

    /**
     * @param callable $url fn(string $action): string builds the profile page url for an action
     *
     * @return array|null ['html' => string, 'show_profile' => bool] or null when $ap is not a CV action
     */
    public static function handle(string $ap, int $idUser, callable $url, string $backUrl): ?array
    {
        if (!in_array($ap, self::ACTIONS, true)) {
            return null;
        }
        // a user can only import into their own profile
        if ($idUser <= 0 || $idUser !== (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) {
            return ['html' => \getErrorUi('You can only update your own profile.'), 'show_profile' => true];
        }
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        // only the two pages that just show a form may be opened with a plain link; everything else must be a POST
        if (!in_array($ap, ['cv_upload', 'cv_edit'], true) && !$isPost) {
            return ['html' => '', 'show_profile' => true];
        }

        switch ($ap) {
            case 'cv_edit':
                return ['html' => CvImportView::editPage(
                    CvImportService::getSkills($idUser),
                    CvImportService::getPref($idUser),
                    CvImportService::options($idUser),
                    $url('cv_update'),
                    $backUrl
                ), 'show_profile' => false];

            case 'cv_update':
                if (!CvImportService::saveSkillsAndPrefs($idUser, $_POST)) {
                    return ['html' => \getErrorUi('Your skills could not be saved. Please try again.'), 'show_profile' => true];
                }

                return ['html' => \getResultUi('Your skills and career preferences were updated.'), 'show_profile' => true];

            case 'cv_upload':
                return ['html' => CvImportView::uploadPage($url('cv_review'), CvImportService::hasConsent($idUser), $backUrl, '', AiExtractor::isAvailable()), 'show_profile' => false];

            case 'cv_review':
                // with the AI reader on, the CV text goes to the AI provider, so consent is needed on every upload
                $aiOn = AiExtractor::isAvailable();
                if (!CvImportService::hasConsent($idUser) || $aiOn) {
                    if (empty($_POST['cv_consent'])) {
                        return ['html' => CvImportView::uploadPage($url('cv_review'), CvImportService::hasConsent($idUser), $backUrl, 'Please tick the consent box to continue.', $aiOn), 'show_profile' => false];
                    }
                    CvImportService::recordConsent($idUser);
                }
                try {
                    $proposal = CvImportService::analyseUpload($idUser, $_FILES['cv'] ?? []);
                } catch (CvImportException $e) {
                    return ['html' => CvImportView::uploadPage($url('cv_review'), true, $backUrl, $e->getMessage(), $aiOn), 'show_profile' => false];
                }

                return ['html' => CvImportView::reviewPage($proposal, CvImportService::options($idUser), $url('cv_save'), $backUrl), 'show_profile' => false];

            case 'cv_save':
                if (!CvImportService::saveConfirmed($idUser, $_POST)) {
                    return ['html' => \getErrorUi('Your CV details could not be saved. Please try again.'), 'show_profile' => true];
                }

                return ['html' => \getResultUi('Your profile was updated from your CV.'), 'show_profile' => true];

            case 'cv_delete':
                $ok = CvImportService::deleteAll($idUser);

                return ['html' => $ok ? \getResultUi('Your CV data was deleted.') : \getErrorUi('Your CV data could not be deleted.'), 'show_profile' => true];
        }

        return null;
    }
}
