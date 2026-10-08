<?php

namespace FormaLms\lib\CvImport;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * HTML for the CV import: the profile section, the consent/upload page and the review page.
 * Every value that reaches the page is escaped.
 */
final class CvImportView
{
    private const FIELD_LABELS = [
        'department' => 'Department',
        'education_level' => 'Education Level',
        'discipline' => 'Discipline',
        'professional_cert' => 'Professional Certification',
        'organization_grade' => 'Organization Grade',
    ];

    private static function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    // ---- profile page section ---------------------------------------------------------------

    public static function profileSection(int $idUser, bool $isOwner, callable $url): string
    {
        $skills = CvImportService::getSkills($idUser);
        $pref = CvImportService::getPref($idUser);
        $levels = CvImportService::LEVELS;

        $actions = '';
        if ($isOwner) {
            $actions = '<a href="' . $url('cv_upload') . '" class="forma-button forma-button-v1 btn-sm float-end">'
                . (empty($skills) ? 'Upload CV' : 'Update from CV') . '</a>';
        }

        $chips = '';
        foreach ($skills as $s) {
            $chips .= '<span class="badge bg-light text-dark border me-1 mb-1" title="' . self::e($levels[$s['level']] ?? '') . '">'
                . self::e($s['name']) . ' <small class="text-muted">' . self::e($levels[$s['level']] ?? '') . '</small>'
                . ($s['develop'] ? ' <small class="text-success">&#9650; developing</small>' : '') . '</span>';
        }
        if ($chips === '') {
            $chips = '<span class="text-muted">No skills yet.' . ($isOwner ? ' Upload your CV to add them.' : '') . '</span>';
        }

        $prefHtml = '';
        foreach (['desired_role' => 'Desired role', 'learning_goals' => 'Learning goals'] as $key => $label) {
            if (!empty($pref[$key])) {
                $prefHtml .= '<div class="row mb-2"><div class="col-5 text-muted">' . $label . '</div><div class="col-7">' . self::e($pref[$key]) . '</div></div>';
            }
        }

        $delete = '';
        if ($isOwner && (!empty($skills) || $prefHtml !== '' || CvImportService::hasConsent($idUser))) {
            $delete = '<form method="post" action="' . $url('cv_delete') . '" class="mt-3" onsubmit="return confirm(\'Delete your CV-imported skills, career preferences and consent record?\');">'
                . \Form::getAuthenticRequest('cv_delete_form')
                . '<button type="submit" class="btn btn-link btn-sm text-danger p-0">Delete my CV data</button></form>';
        }

        return '<div class="box-header with-border py-2 d-flex align-items-center justify-content-between mt-3"><h3>Skills &amp; Career Preferences</h3>'
            . $actions . '</div><div class="box-body pb-0">'
            . '<div class="mb-3">' . $chips . '</div>' . $prefHtml . $delete . '</div>';
    }

    // ---- consent + upload ---------------------------------------------------------------------

    public static function uploadPage(string $action, bool $hasConsent, string $backUrl, string $error = '', bool $aiOn = false): string
    {
        // when the AI reader is on, consent is asked on every upload because the CV text is sent to the AI provider
        $consent = ($hasConsent && !$aiOn)
            ? '<p class="text-muted">You already gave consent to read your CV.</p>'
            : '<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="cv_consent" id="cv_consent" value="1" required>'
            . '<label class="form-check-label" for="cv_consent">I agree that Tangerine365 may read my CV to suggest my profile details and skills. '
            . ($aiOn ? 'The text of my CV, without my email, phone number and links, will be sent to our AI provider to be read. ' : '')
            . 'The file is deleted right after it is read; only what I confirm on the next page is saved, and I can delete it at any time.</label></div>';

        return \getContentHeader('Upload CV', [
                ['label' => 'User Profile', 'url' => $backUrl],
                ['label' => 'Upload CV'],
            ])
            . '<div class="box"><div class="box-body">'
            . ($error !== '' ? \getErrorUi(self::e($error)) : '')
            . '<p>Upload your CV (PDF or DOCX, up to 5&nbsp;MB). We will read your most recent role, education, certifications and skills, '
            . 'and you can review and correct everything before anything is saved.</p>'
            . \Form::openForm('cv_upload_form', $action, false, false, 'multipart/form-data')
            . $consent
            . '<div class="mb-3"><input type="file" class="form-control" name="cv" accept=".pdf,.docx" required></div>'
            . \Form::openButtonSpace()
            . \Form::getButton('cv_read', 'cv_read', 'Read my CV')
            . '<a class="forma-button forma-button-v1" href="' . self::e($backUrl) . '">Cancel</a>'
            . \Form::closeButtonSpace()
            . \Form::closeForm()
            . '</div></div>';
    }

    // ---- review -------------------------------------------------------------------------------

    private static function select(string $name, array $options, string $selected): string
    {
        $html = '<select class="form-control" name="' . $name . '"><option value="">— not set —</option>';
        foreach ($options as $o) {
            $html .= '<option value="' . self::e($o['code']) . '"' . ($o['code'] === $selected ? ' selected' : '') . '>' . self::e($o['description']) . '</option>';
        }

        return $html . '</select>';
    }

    private static function row(string $label, string $control, string $note = '', string $help = ''): string
    {
        return '<div class="row mb-3"><label class="col-sm-3 col-form-label">' . $label . '</label><div class="col-sm-9">' . $control
            . ($help !== '' ? '<div class="form-text">' . self::e($help) . '</div>' : '')
            . ($note !== '' ? '<div class="form-text text-warning">' . $note . '</div>' : '') . '</div></div>';
    }

    public static function reviewPage(array $proposal, array $options, string $action, string $backUrl): string
    {
        $f = $proposal['fields'];
        $un = $proposal['unmatched'];
        $note = function (string $key) use ($un) {
            return isset($un[$key]) ? 'Found in your CV but not in our list: <strong>' . self::e($un[$key]) . '</strong>. Left blank — pick the closest option if one fits.' : '';
        };

        $role = $proposal['current_role'];
        $roleLine = $role && ($role['title'] !== '' || $role['employer'] !== '')
            ? '<p class="mb-3">Most recent role found: <strong>' . self::e($role['title']) . '</strong>'
            . ($role['employer'] !== '' ? ' at ' . self::e($role['employer']) : '')
            . ' (since ' . self::e($role['start']) . ($role['is_current'] ? ', current' : '') . ')</p>'
            : '<p class="text-warning mb-3">We could not find a current role in your CV.</p>';

        $years = '<select class="form-control" name="years_in_org"><option value="">— not set —</option>';
        foreach (Mapper::YEAR_BUCKETS as $b) {
            $years .= '<option' . ($f['years_in_org'] === $b ? ' selected' : '') . '>' . self::e($b) . '</option>';
        }
        $years .= '</select>';

        $html = \getContentHeader('Review your CV details', [
                ['label' => 'User Profile', 'url' => $backUrl],
                ['label' => 'Review CV details'],
            ])
            . '<div class="box"><div class="box-body">'
            . '<p>Check what we found. Change anything that is wrong. <strong>Nothing is saved until you press Save.</strong>'
            . (($proposal['engine'] ?? '') === 'ai' ? ' <span class="text-muted">(Read with the AI assistant.)</span>' : '') . '</p>'
            . $roleLine
            . \Form::openForm('cv_review_form', $action)
            . '<h4 class="mt-3">Personal information</h4>'
            . self::row('Department', self::select('department', $options['dept'], $f['department']), $note('department'))
            . self::row('Education Level', self::select('education_level', $options['edulevel'], $f['education_level']))
            . self::row('Discipline', self::select('discipline', $options['discipline'], $f['discipline']), $note('discipline'))
            . self::row('Professional Certification', self::selectMulti('professional_cert', $options['profcert'], $f['professional_cert']), $note('professional_cert'))
            . (CvImportService::hasOtherCertColumn()
                ? self::row(
                    'Other certifications',
                    '<input type="text" class="form-control" name="other_certifications" maxlength="500" value="' . self::e($f['other_certifications'] ?? '') . '">',
                    '',
                    'Certifications from your CV that are not in the list above. Separate them with a semicolon.'
                )
                : '')
            . self::row('Learning Interest', '<input type="text" class="form-control" name="learning_interest" maxlength="500" value="' . self::e($f['learning_interest']) . '">')
            . self::row('Hobby', '<input type="text" class="form-control" name="hobby" maxlength="255" value="' . self::e($f['hobby']) . '">')
            . self::row('Organization Grade', self::select('organization_grade', $options['orggrade'], $f['organization_grade']))
            . self::row('Years in Organization', $years)
            . '<h4 class="mt-4">Skills</h4><p class="text-muted">Set your level for each skill and tick the ones you want to develop. Remove any that are not right.</p>'
            . self::skillsTable($proposal['skills'])
            . '<h4 class="mt-4">Career preferences</h4>'
            . self::row('Desired role', '<input type="text" class="form-control" name="desired_role" maxlength="255">')
            . self::row('Desired department', self::select('desired_department', $options['dept'], ''))
            . self::row('Learning goals', '<textarea class="form-control" name="learning_goals" rows="3" maxlength="1000" placeholder="What do you want to learn or achieve next?"></textarea>')
            . \Form::openButtonSpace()
            . \Form::getButton('cv_save', 'cv_save', 'Save')
            . '<a class="forma-button forma-button-v1" href="' . self::e($backUrl) . '">Cancel</a>'
            . \Form::closeButtonSpace()
            . \Form::closeForm()
            . '</div></div>'
            . '<script>document.querySelectorAll(".cv-skill-remove").forEach(function(b){b.addEventListener("click",function(){b.closest("tr").remove();});});</script>';

        return $html;
    }

    private static function selectMulti(string $name, array $options, array $selected): string
    {
        $html = '<select class="form-control" name="' . $name . '[]" multiple size="4">';
        foreach ($options as $o) {
            $html .= '<option value="' . self::e($o['code']) . '"' . (in_array($o['code'], $selected, true) ? ' selected' : '') . '>' . self::e($o['description']) . '</option>';
        }

        return $html . '</select>';
    }

    private static function skillsTable(array $skills): string
    {
        if (empty($skills)) {
            return '<p class="text-muted">No skills were found in your CV. You can add them later.</p>';
        }
        $html = '<table class="table table-sm align-middle"><thead><tr><th>Skill</th><th style="width:180px">Level</th><th style="width:130px">Develop</th><th style="width:60px"></th></tr></thead><tbody>';
        foreach (array_values($skills) as $i => $name) {
            $levelSelect = '<select class="form-control form-control-sm" name="skill_level[' . $i . ']">';
            foreach (CvImportService::LEVELS as $key => $label) {
                $levelSelect .= '<option value="' . $key . '"' . ($key === 'intermediate' ? ' selected' : '') . '>' . $label . '</option>';
            }
            $levelSelect .= '</select>';
            $html .= '<tr><td><input type="text" class="form-control form-control-sm" name="skill_name[' . $i . ']" maxlength="150" value="' . self::e($name) . '"></td>'
                . '<td>' . $levelSelect . '</td>'
                . '<td><label><input type="checkbox" name="skill_develop[]" value="' . $i . '"> I want to develop</label></td>'
                . '<td><button type="button" class="btn btn-link btn-sm text-danger cv-skill-remove" title="Remove">&times;</button></td></tr>';
        }

        return $html . '</tbody></table>';
    }
}
