<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Repository\CompanyRoleRepository;
use Plugin\TalentMarketplace\Repository\CompetenceRepository;
use Plugin\TalentMarketplace\Repository\OpportunityRepository;
use Plugin\TalentMarketplace\Support\Audit;
use Plugin\TalentMarketplace\Support\Text;

/**
 * The rules for creating and publishing a vacancy. A vacancy is for an EXISTING company role of the tenant: the role is chosen, never typed or
 * created here (a missing role is created in Company Roles). The role's competences are copied as the starting requirements; the role itself is
 * never changed, and a published vacancy keeps its own copy.
 */
class OpportunityService
{
    private $opportunities;
    private $roles;
    private $competences;

    public function __construct(?OpportunityRepository $opportunities = null, ?CompanyRoleRepository $roles = null, ?CompetenceRepository $competences = null)
    {
        $this->opportunities = $opportunities ?: new OpportunityRepository();
        $this->roles = $roles ?: new CompanyRoleRepository();
        $this->competences = $competences ?: new CompetenceRepository();
    }

    /**
     * @param array $input        title, description, id_fncrole, department_code, start_date, end_date, apply_by, places_total
     * @param array $requirements [['id_competence' => int, 'min_score' => string|float|null, 'importance' => string], ...] as submitted
     *
     * @return array ['ok' => bool, 'errors' => string[], 'data' => cleaned fields, 'requirements' => cleaned rows]
     */
    public function validate(array $input, array $requirements): array
    {
        $errors = [];
        $title = trim(preg_replace('/\s+/u', ' ', (string)($input['title'] ?? '')));
        if (mb_strlen($title, 'UTF-8') < 3 || mb_strlen($title, 'UTF-8') > 200) {
            $errors[] = Text::t('Give the vacancy a title of 3 to 200 characters.');
        }
        $description = \Plugin\TalentMarketplace\Support\Text::rich((string)($input['description'] ?? ''));
        if (mb_strlen($description, 'UTF-8') > 8000) {
            $errors[] = Text::t('The description can have at most 8000 characters.');
        }

        // the role must be one of the tenant's own company roles
        $role = $this->roles->find((int)($input['id_fncrole'] ?? 0));
        if ($role === null) {
            $errors[] = Text::t('Choose one of the company roles. If the role you need is not listed, create it first in Company Roles.');
        }

        $places = (int)($input['places_total'] ?? 0);
        if ($places < 1 || $places > 1000) {
            $errors[] = Text::t('Places must be a number from 1 to 1000.');
        }
        $dates = [];
        foreach (['start_date' => 'start date', 'end_date' => 'end date', 'apply_by' => 'application deadline'] as $key => $label) {
            $value = trim((string)($input[$key] ?? ''));
            if ($value !== '' && !self::isDate($value)) {
                $errors[] = Text::t('The {field} is not a valid date (use YYYY-MM-DD).', ['{field}' => Text::t($label)]);
                $value = '';
            }
            $dates[$key] = $value;
        }
        if ($dates['start_date'] !== '' && $dates['end_date'] !== '' && $dates['end_date'] < $dates['start_date']) {
            $errors[] = Text::t('The end date cannot be before the start date.');
        }
        $department = trim((string)($input['department_code'] ?? ''));
        if (mb_strlen($department, 'UTF-8') > 50) {
            $errors[] = Text::t('The department can have at most 50 characters.');
        }

        $clean = [];
        $seen = [];
        foreach ($requirements as $r) {
            $id = (int)($r['id_competence'] ?? 0);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $min = $r['min_score'] ?? null;
            $min = ($min === null || $min === '') ? null : (is_numeric($min) ? (float)$min : -1.0);
            if ($min !== null && ($min < 0 || $min > 100000)) {
                $errors[] = Text::t('A minimum score must be a number between 0 and 100000, or empty.');
                $min = null;
            }
            $source = (string)($r['source'] ?? 'manual');
            $clean[] = [
                'id_competence' => $id,
                'min_score' => $min !== null && $min > 0 ? $min : null,
                'importance' => ($r['importance'] ?? 'required') === 'preferred' ? 'preferred' : 'required',
                'source' => in_array($source, ['role', 'manual', 'ai'], true) ? $source : 'manual',
            ];
        }
        // every competence must be one of this tenant's (an id of another company is refused, even if it was sent by the browser)
        $names = $this->competences->names(array_column($clean, 'id_competence'));
        foreach ($clean as $r) {
            if (!isset($names[$r['id_competence']])) {
                $errors[] = Text::t('One of the competences is not available in your company.');
                break;
            }
        }
        if (count($clean) > 40) {
            $errors[] = Text::t('A vacancy can have at most 40 requirements.');
        }

        return [
            'ok' => !$errors,
            'errors' => array_values(array_unique($errors)),
            'data' => [
                'title' => $title,
                'description' => $description,
                'id_fncrole' => $role ? $role['id'] : 0,
                'role_name' => $role ? $role['name'] : '',
                'department_code' => $department,
                'start_date' => $dates['start_date'],
                'end_date' => $dates['end_date'],
                'apply_by' => $dates['apply_by'],
                'places_total' => $places,
            ],
            'requirements' => $clean,
        ];
    }

    /** The requirements a company role asks for, to start a vacancy from. */
    public function requirementsFromRole(int $roleId): array
    {
        return array_map(static function (array $c): array {
            return ['id_competence' => $c['id_competence'], 'min_score' => $c['min_score'], 'importance' => 'required', 'source' => 'role'];
        }, $this->roles->competences($roleId));
    }

    /** @return array ['ok' => bool, 'errors' => string[], 'id' => int] */
    public function create(array $input, array $requirements, int $by): array
    {
        $v = $this->validate($input, $requirements);
        if (!$v['ok']) {
            return ['ok' => false, 'errors' => $v['errors'], 'id' => 0];
        }
        $id = $this->opportunities->create($v['data'], $by);
        if ($id <= 0) {
            return ['ok' => false, 'errors' => [Text::t('The vacancy could not be saved.')], 'id' => 0];
        }
        $this->opportunities->replaceRequirements($id, $v['requirements']);
        Audit::record('talent.vacancy_created', 'Vacancy created', 'talent.vacancy_created', 'vacancy', $id, ['Requirements' => (string)count($v['requirements'])]);

        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    public function update(int $id, array $input, array $requirements): array
    {
        $current = $this->opportunities->find($id);
        if ($current === null) {
            return ['ok' => false, 'errors' => [Text::t('That vacancy was not found.')], 'id' => $id];
        }
        if (in_array($current['status'], ['closed', 'cancelled'], true)) {
            return ['ok' => false, 'errors' => [Text::t('A closed or cancelled vacancy cannot be changed.')], 'id' => $id];
        }
        $v = $this->validate($input, $requirements);
        if (!$v['ok']) {
            return ['ok' => false, 'errors' => $v['errors'], 'id' => $id];
        }
        if ($v['data']['places_total'] < $current['places_taken']) {
            return ['ok' => false, 'errors' => [Text::t('There are already {n} people selected, so the places cannot go below that.', ['{n}' => $current['places_taken']])], 'id' => $id];
        }
        $this->opportunities->update($id, $v['data']);
        $this->opportunities->replaceRequirements($id, $v['requirements']);
        Audit::record('talent.vacancy_updated', 'Vacancy updated', 'talent.vacancy_updated', 'vacancy', $id, ['Requirements' => (string)count($v['requirements'])]);

        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    /** A vacancy goes live only with a company role, at least one requirement and a deadline that has not passed. */
    public function publish(int $id): array
    {
        $o = $this->opportunities->find($id);
        if ($o === null) {
            return ['ok' => false, 'errors' => [Text::t('That vacancy was not found.')]];
        }
        $errors = [];
        if ($this->roles->find($o['id_fncrole']) === null) {
            $errors[] = Text::t('The company role of this vacancy no longer exists. Choose another one before publishing.');
        }
        if (!$this->opportunities->requirements($id)) {
            $errors[] = Text::t('Add at least one requirement before publishing.');
        }
        if ($o['apply_by'] !== '' && $o['apply_by'] < date('Y-m-d')) {
            $errors[] = Text::t('The application deadline has already passed.');
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        if (!$this->opportunities->setStatus($id, ['draft', 'closed'], 'published')) {
            return ['ok' => false, 'errors' => [Text::t('Only a draft or a closed vacancy can be published.')]];
        }
        Audit::record('talent.vacancy_published', 'Vacancy published', 'talent.vacancy_published', 'vacancy', $id);

        return ['ok' => true, 'errors' => []];
    }

    public function close(int $id): bool
    {
        $ok = $this->opportunities->setStatus($id, ['published', 'filled'], 'closed');
        if ($ok) {
            Audit::record('talent.vacancy_closed', 'Vacancy closed', 'talent.vacancy_closed', 'vacancy', $id);
        }

        return $ok;
    }

    public function cancel(int $id): bool
    {
        $ok = $this->opportunities->setStatus($id, ['draft', 'published', 'filled', 'closed'], 'cancelled');
        if ($ok) {
            Audit::record('talent.vacancy_cancelled', 'Vacancy cancelled', 'talent.vacancy_cancelled', 'vacancy', $id);
        }

        return $ok;
    }

    /** True when the role's competences are no longer the vacancy's requirements (a notice for HR; nothing changes by itself). */
    public function roleChanged(array $opportunity): bool
    {
        $fromRole = [];
        foreach ($this->roles->competences($opportunity['id_fncrole']) as $c) {
            $fromRole[$c['id_competence']] = $c['min_score'];
        }
        $own = [];
        foreach ($this->opportunities->requirements($opportunity['id']) as $r) {
            if ($r['source'] === 'role') {
                $own[$r['id_competence']] = $r['min_score'];
            }
        }
        ksort($fromRole);
        ksort($own);

        return $fromRole !== $own && (bool)$own;
    }

    private static function isDate(string $value): bool
    {
        return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }
}
