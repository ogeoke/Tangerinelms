<?php

namespace Tangerine365\lib\CvImport;

use Tangerine365\lib\Helpers\ProfileCards;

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

    /**
     * The "Skills & Career Preferences" card of the profile: skills grouped by level (with the ones the learner wants to
     * develop picked out), the career preferences, and the buttons to edit by hand or from a CV.
     */
    public static function profileSection(int $idUser, bool $isOwner, callable $url): string
    {
        $skills = CvImportService::getSkills($idUser);
        $pref = CvImportService::getPref($idUser);
        $levels = CvImportService::LEVELS;
        $levelNumber = array_flip(array_keys($levels)); // novice 0 ... expert 4

        $actions = '';
        if ($isOwner) {
            // skills can be edited by hand at any time; a CV is only one way to fill them in
            $actions = '<a href="' . $url('cv_edit') . '" class="forma-button btn-sm"><i data-lucide="pencil"></i> '
                . (empty($skills) ? 'Add skills' : 'Edit skills') . '</a>'
                . '<a href="' . $url('cv_upload') . '" class="forma-button forma-button-v1 btn-sm"><i data-lucide="upload"></i> '
                . (empty($skills) ? 'Upload CV' : 'Update from CV') . '</a>';
        }

        // skills, highest level first and then by name; the ones the learner wants to develop are marked
        $ordered = $skills;
        usort($ordered, function ($a, $b) use ($levels, $levelNumber) {
            $la = $levelNumber[isset($levels[$a['level']]) ? $a['level'] : 'intermediate'];
            $lb = $levelNumber[isset($levels[$b['level']]) ? $b['level'] : 'intermediate'];

            return [$lb, mb_strtolower($a['name'])] <=> [$la, mb_strtolower($b['name'])];
        });
        $developing = [];
        $skillsHtml = '';
        foreach ($ordered as $s) {
            $level = isset($levels[$s['level']]) ? $s['level'] : 'intermediate';
            $skillsHtml .= ProfileCards::skill($s['name'], $levels[$level], $levelNumber[$level] + 1, !empty($s['develop']));
            if (!empty($s['develop'])) {
                $developing[] = $s['name'];
            }
        }
        $skillsHtml = $skillsHtml !== ''
            ? '<div class="pf-skills">' . $skillsHtml . '</div>'
            : '<div class="pf-empty"><i data-lucide="sparkles"></i><span>No skills yet.'
                . ($isOwner ? ' Add them with <strong>Add skills</strong>, or upload your CV and we will suggest them.' : '') . '</span></div>';

        // where the learner wants to go
        $career = '';
        if (!empty($pref['desired_role'])) {
            $career .= ProfileCards::field('Desired role', ProfileCards::text($pref['desired_role']));
        }
        if (!empty($pref['desired_department'])) {
            $career .= ProfileCards::field('Desired department',
                ProfileCards::text(SystemVariables::description((string) $pref['desired_department'], 'dept', DisciplineApproval::tenantOfLearner($idUser))));
        }
        if (!empty($pref['learning_goals'])) {
            $career .= ProfileCards::field('Learning goals', ProfileCards::text($pref['learning_goals']), true);
        }
        $careerRows = $career;
        if ($career !== '') {
            $careerHtml = '<div class="pf-panel"><h4 class="pf-panel-title"><i data-lucide="compass"></i>Career preferences</h4>' . ProfileCards::fields($career) . '</div>';
        } elseif ($isOwner) {
            $careerHtml = '<div class="pf-panel"><h4 class="pf-panel-title"><i data-lucide="compass"></i>Career preferences</h4>'
                . '<span class="pf-muted">Tell us the role you are aiming for: it shapes your course recommendations.</span></div>';
        } else {
            $careerHtml = '';
        }

        $body = $skillsHtml . $careerHtml;

        if ($isOwner && (!empty($skills) || $careerRows !== '' || CvImportService::hasConsent($idUser))) {
            $body .= '<div class="pf-foot"><form method="post" action="' . $url('cv_delete') . '" onsubmit="event.preventDefault(); var form = this; confirmAction({ isDelete: true, title: \'Confirm CV data deletion\', message: \'Delete your CV-imported skills, career preferences and consent record?\', confirmText: \'Delete my CV data\', onConfirm: function () { form.submit(); } }); return false;">'
                . \Form::getAuthenticRequest('cv_delete_form')
                . '<button type="submit" class="forma-button__action forma-delete btn-sm"><i data-lucide="trash-2" style="width:.9rem;height:.9rem"></i> Delete my CV data</button></form></div>';
        }

        $subtitle = empty($skills) ? '' : count($skills) . ' skill' . (count($skills) === 1 ? '' : 's')
            . (empty($developing) ? '' : ' · ' . count($developing) . ' to develop');

        return ProfileCards::card('sparkles', 'Skills & Career Preferences', $body, $actions, $subtitle);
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
            . self::row('Discipline', self::select('discipline', $options['discipline'], $f['discipline']) . self::addDisciplineBlock($un['discipline'] ?? '', $options['discipline']), isset($un['discipline']) && Mapper::normalizeDiscipline($un['discipline']) === null ? $note('discipline') : '')
            . self::row('Professional Certification', self::selectMulti('professional_cert', $options['profcert'], $f['professional_cert']), $note('professional_cert'),'Search and select all that apply. Certifications found in your CV are already selected.')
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
            . self::skillsTable(array_map(function ($name) {
                return ['name' => $name, 'level' => 'intermediate', 'develop' => false];
            }, array_values($proposal['skills'])))
            . '<h4 class="mt-4">Career preferences</h4>'
            . self::row('Desired role', '<input type="text" class="form-control" name="desired_role" maxlength="255">')
            . self::row('Desired department', self::select('desired_department', $options['dept'], ''))
            . self::row('Learning goals', '<textarea class="form-control" name="learning_goals" rows="3" maxlength="1000" placeholder="What do you want to learn or achieve next?"></textarea>')
            . \Form::openButtonSpace()
            . \Form::getButton('cv_save', 'cv_save', 'Save')
            . '<a class="forma-button forma-button-v1" href="' . self::e($backUrl) . '">Cancel</a>'
            . \Form::closeButtonSpace()
            . \Form::closeForm()
            . '</div></div>';

        return $html;
    }

    /**
     * When the CV names a field of study that is not in the list. To keep the list from filling up with
     * near-duplicates, the closest existing options are offered first (one click selects one). Adding a
     * new entry is the last resort and always needs a deliberate tick: nothing is added unless the learner
     * chooses to, even when no existing option is close. A new entry is reviewed by an administrator
     * before everyone can use it.
     *
     * @param array $disciplineOptions the discipline options the learner can see (code, description)
     */
    private static function addDisciplineBlock(string $raw, array $disciplineOptions): string
    {
        $name = $raw !== '' ? Mapper::normalizeDiscipline($raw) : null;
        if ($name === null) {
            return '';
        }
        $suggestions = (new Mapper())->suggestDisciplines($name, $disciplineOptions);
        $needsApproval = DisciplineApproval::isAvailable();

        $suggestionHtml = '';
        if (!empty($suggestions)) {
            $suggestionHtml = '<div class="mb-2">Your CV says <strong>' . self::e($name) . '</strong>. Is it close to one of these?'
                . ' <span class="d-inline-flex flex-wrap gap-1 ms-1">';
            foreach ($suggestions as $s) {
                $suggestionHtml .= '<button type="button" class="forma-button forma-button-v1 btn-sm cv-discipline-suggestion" data-code="'
                    . self::e($s['code']) . '">' . self::e($s['description']) . '</button>';
            }
            $suggestionHtml .= '</span></div>';
        }

        $intro = empty($suggestions)
            ? 'Your CV says <strong>' . self::e($name) . '</strong>, which is not in the list and has no close match. '
            : 'None of these fit? ';

        // the box is never ticked for the learner: a new discipline is only added if they choose to
        return '<div id="cv-add-discipline" class="mt-2">' . $suggestionHtml
            . '<div class="form-check"><input class="form-check-input" type="checkbox" name="add_discipline" id="add_discipline" value="1">'
            . '<label class="form-check-label" for="add_discipline">' . $intro . 'Tick to add it as a new discipline'
            . ($needsApproval ? ' (an administrator will review it first; until then only you can see it):' : ' (everyone will be able to choose it):') . '</label></div>'
            . '<input type="text" class="form-control mt-1" name="new_discipline" maxlength="60" value="' . self::e($name) . '" disabled></div>'
            . '<script>(function(){var s=document.querySelector("select[name=discipline]"),b=document.getElementById("cv-add-discipline");'
            . 'if(!s||!b)return;var box=document.getElementById("add_discipline"),txt=b.querySelector("input[name=new_discipline]");'
            . 'function t(){var off=s.value!=="";box.disabled=off;txt.disabled=off||!box.checked;'
            . 'b.querySelectorAll(".form-check,input[type=text]").forEach(function(n){n.style.opacity=off?".5":"1";});}'
            . 's.addEventListener("change",t);box.addEventListener("change",t);'
            . 'b.querySelectorAll(".cv-discipline-suggestion").forEach(function(btn){btn.addEventListener("click",function(){'
            . 's.value=btn.getAttribute("data-code");box.checked=false;s.dispatchEvent(new Event("change"));});});t();})();</script>';
    }

    // ---- editing skills by hand ---------------------------------------------------------------

    public static function editPage(array $skills, array $pref, array $options, string $action, string $backUrl): string
    {
        return \getContentHeader('Edit skills', [
                ['label' => 'User Profile', 'url' => $backUrl],
                ['label' => 'Edit skills'],
            ])
            . '<div class="box"><div class="box-body">'
            . '<p>Change your level for a skill, tick the ones you want to develop, add new skills or remove the ones that no longer apply. '
            . 'Your course recommendations use these. <strong>Nothing changes until you press Save.</strong></p>'
            . \Form::openForm('cv_edit_form', $action)
            . '<h4 class="mt-3">Skills</h4>'
            . self::skillsTable($skills)
            . '<h4 class="mt-4">Career preferences</h4>'
            . self::row('Desired role', '<input type="text" class="form-control" name="desired_role" maxlength="255" value="' . self::e($pref['desired_role']) . '">')
            . self::row('Desired department', self::select('desired_department', $options['dept'], (string) $pref['desired_department']))
            . self::row('Learning goals', '<textarea class="form-control" name="learning_goals" rows="3" maxlength="1000" placeholder="What do you want to learn or achieve next?">' . self::e($pref['learning_goals']) . '</textarea>')
            . \Form::openButtonSpace()
            . \Form::getButton('skills_save', 'skills_save', 'Save')
            . '<a class="forma-button forma-button-v1" href="' . self::e($backUrl) . '">Cancel</a>'
            . \Form::closeButtonSpace()
            . \Form::closeForm()
            . '</div></div>';
    }

    private static function selectMulti(string $name, array $options, array $selected): string
    {
        $id = 'cv_' . $name;
        $html = '<select id="' . self::e($id) . '" class="form-control select2" name="' . self::e($name)
            . '[]" multiple="multiple" data-placeholder="Select Professional Certification" style="width:100%">';
        foreach ($options as $o) {
            $html .= '<option value="' . self::e($o['code']) . '"' . (in_array($o['code'], $selected, true) ? ' selected' : '') . '>'
                . self::e($o['description']) . '</option>';
        }

        return $html . '</select>'
            . '<script>(function(){function init(){var $=window.jQuery,field=$&&$("#' . self::e($id) . '");'
            . 'if(field&&$.fn&&$.fn.select2&&!field.hasClass("select2-hidden-accessible")){'
            . 'field.select2({width:"100%",placeholder:"Select Professional Certification"});}}'
            . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",init,{once:true});}else{init();}})();</script>';
    }

    /** One editable skill row. $key ties the name, level and "develop" boxes of that row together. */
    private static function skillRow(string $key, array $skill): string
    {
        $levelSelect = '<select class="form-control form-control-sm" name="skill_level[' . $key . ']">';
        foreach (CvImportService::LEVELS as $value => $label) {
            $levelSelect .= '<option value="' . $value . '"' . (($skill['level'] ?? 'intermediate') === $value ? ' selected' : '') . '>' . $label . '</option>';
        }
        $levelSelect .= '</select>';

        return '<tr><td><input type="text" class="form-control form-control-sm" name="skill_name[' . $key . ']" maxlength="150" value="' . self::e($skill['name'] ?? '') . '" placeholder="Skill"></td>'
            . '<td>' . $levelSelect . '</td>'
            . '<td><label style="white-space:nowrap;margin:0;display:inline-flex;align-items:center;gap:8px"><input type="checkbox" name="skill_develop[]" value="' . $key . '"' . (!empty($skill['develop']) ? ' checked' : '') . '> I want to develop</label></td>'
            . '<td><button type="button" class="btn btn-link btn-sm text-danger cv-skill-remove" title="Remove">&times;</button></td></tr>';
    }

    /**
     * The skills table, shared by the review page and the edit page: change the level, tick "develop",
     * remove a row, or add a new skill. Always shown (even with no skills) so skills can be added by hand.
     *
     * @param array $skills [['name', 'level', 'develop']]
     */
    private static function skillsTable(array $skills): string
    {
        $rows = '';
        foreach (array_values($skills) as $i => $skill) {
            $rows .= self::skillRow((string) $i, $skill);
        }
        // the template row for "Add a skill"; __K__ is replaced by a new unique key in the browser
        $template = self::skillRow('__K__', ['name' => '', 'level' => 'intermediate', 'develop' => false]);

        // fixed column widths: the skill name does not take all the room, and "I want to develop" stays on one line
        return '<div class="cv-skills-wrap" style="overflow-x:auto"><table class="table table-sm align-middle" style="table-layout:fixed;width:100%;min-width:640px">'
            . '<colgroup><col style="width:44%"><col style="width:20%"><col style="width:28%"><col style="width:8%"></colgroup>'
            . '<thead><tr><th>Skill</th><th>Level</th><th>Develop</th><th></th></tr></thead>'
            . '<tbody id="cv-skills-body">' . $rows . '</tbody></table></div>'
            . '<button type="button" id="cv-skill-add" class="forma-button forma-button-v1 btn-sm">+ Add a skill</button>'
            . '<script type="text/template" id="cv-skill-template">' . $template . '</script>'
            . '<script>(function(){var body=document.getElementById("cv-skills-body"),n=0,'
            . 'tpl=document.getElementById("cv-skill-template").innerHTML;'
            . 'document.getElementById("cv-skill-add").addEventListener("click",function(){n++;'
            . 'var t=document.createElement("tbody");t.innerHTML=tpl.replace(/__K__/g,"n"+n);body.appendChild(t.firstElementChild);'
            . 'var f=body.lastElementChild.querySelector("input[type=text]");if(f)f.focus();});'
            . 'body.addEventListener("click",function(e){if(e.target.classList.contains("cv-skill-remove")){e.target.closest("tr").remove();}});})();</script>';
    }
}
