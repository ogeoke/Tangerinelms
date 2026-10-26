<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/** Vacancies ("opportunities" in the table names) of the current tenant. Every query is limited to it, including the ones by id. */
class OpportunityRepository extends SqlRepository
{
    public const STATUSES = ['draft', 'published', 'closed', 'filled', 'cancelled'];

    private const COLUMNS = 'o.id, o.title, o.description, o.id_fncrole, o.role_name, o.department_code, o.start_date, o.end_date, o.apply_by, o.places_total, o.places_taken, o.status, o.created_by, o.version, o.created_at, o.updated_at, o.published_at';

    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = $this->row('SELECT ' . self::COLUMNS . ' FROM tm_opportunity o WHERE o.id = ' . $id . TenantScope::andWhere('o'));

        return $row ? $this->shape($row) : null;
    }

    /** @return array[] all vacancies of the tenant for the HR screens, newest first; $status '' = all */
    public function listForHr(string $status = '', int $limit = 200): array
    {
        $where = $status !== '' && in_array($status, self::STATUSES, true) ? ' AND o.status = ' . $this->q($status) : '';

        return array_map([$this, 'shape'], $this->rows(
            'SELECT ' . self::COLUMNS . ', (SELECT COUNT(*) FROM tm_application a WHERE a.id_opportunity = o.id' . TenantScope::andWhere('a') . ') AS applications'
            . ' FROM tm_opportunity o WHERE 1 = 1' . $where . TenantScope::andWhere('o') . ' ORDER BY o.id DESC ' . sql_get_limit($limit, 0)
        ));
    }

    /** @return array[] the vacancies an employee may see and apply for: published, not past their deadline, places left */
    public function listOpen(?string $today = null, int $limit = 300): array
    {
        $today = $today ?? date('Y-m-d');

        return array_map([$this, 'shape'], $this->rows(
            'SELECT ' . self::COLUMNS . ' FROM tm_opportunity o WHERE o.status = \'published\' AND o.places_taken < o.places_total'
            . ' AND (o.apply_by IS NULL OR o.apply_by >= ' . $this->q($today) . ')' . TenantScope::andWhere('o') . ' ORDER BY o.id DESC ' . sql_get_limit($limit, 0)
        ));
    }

    /** @return int the new id, 0 on failure */
    public function create(array $d, int $by): int
    {
        return $this->insert(
            'INSERT INTO tm_opportunity (tenant_id, title, description, id_fncrole, role_name, department_code, start_date, end_date, apply_by, places_total, places_taken, status, created_by, version, created_at) VALUES ('
            . TenantScope::id() . ', ' . $this->q($d['title']) . ', ' . $this->q($d['description']) . ', ' . (int)$d['id_fncrole'] . ', ' . $this->q($d['role_name']) . ', '
            . ($d['department_code'] === '' ? 'NULL' : $this->q($d['department_code'])) . ', ' . $this->qDate($d['start_date']) . ', ' . $this->qDate($d['end_date']) . ', ' . $this->qDate($d['apply_by']) . ', '
            . (int)$d['places_total'] . ", 0, 'draft', " . $by . ', 1, ' . $this->now() . ')'
        );
    }

    /** Changes the content of a vacancy and raises its version, so stored explanations for it are no longer used. */
    public function update(int $id, array $d): bool
    {
        $this->exec(
            'UPDATE tm_opportunity SET title = ' . $this->q($d['title']) . ', description = ' . $this->q($d['description']) . ', id_fncrole = ' . (int)$d['id_fncrole'] . ', role_name = ' . $this->q($d['role_name'])
            . ', department_code = ' . ($d['department_code'] === '' ? 'NULL' : $this->q($d['department_code'])) . ', start_date = ' . $this->qDate($d['start_date']) . ', end_date = ' . $this->qDate($d['end_date'])
            . ', apply_by = ' . $this->qDate($d['apply_by']) . ', places_total = ' . (int)$d['places_total'] . ', version = version + 1, updated_at = ' . $this->now()
            . ' WHERE id = ' . $id . TenantScope::andWhere()
        );

        return $this->affected() > 0;
    }

    /** Moves a vacancy from one of the given statuses to a new one; false when it was not in any of them (or is not of this tenant). */
    public function setStatus(int $id, array $from, string $to): bool
    {
        $in = implode(',', array_map([$this, 'q'], $from));
        $this->exec('UPDATE tm_opportunity SET status = ' . $this->q($to) . ', updated_at = ' . $this->now()
            . ($to === 'published' ? ', published_at = ' . $this->now() : '')
            . ' WHERE id = ' . $id . ' AND status IN (' . $in . ')' . TenantScope::andWhere());

        return $this->affected() > 0;
    }

    /**
     * Takes one place, atomically: succeeds only while places are left, so two people cannot be selected for the last place.
     * When it takes the last one, the vacancy becomes "filled".
     */
    public function takePlace(int $id): bool
    {
        $this->exec('UPDATE tm_opportunity SET places_taken = places_taken + 1 WHERE id = ' . $id . ' AND places_taken < places_total' . TenantScope::andWhere());
        if ($this->affected() < 1) {
            return false;
        }
        $this->exec('UPDATE tm_opportunity SET status = \'filled\' WHERE id = ' . $id . ' AND places_taken >= places_total AND status = \'published\'' . TenantScope::andWhere());

        return true;
    }

    /** Gives a place back (a selected person was moved to another status); a filled vacancy is open again. */
    public function releasePlace(int $id): void
    {
        $this->exec('UPDATE tm_opportunity SET places_taken = places_taken - 1 WHERE id = ' . $id . ' AND places_taken > 0' . TenantScope::andWhere());
        $this->exec('UPDATE tm_opportunity SET status = \'published\' WHERE id = ' . $id . ' AND status = \'filled\' AND places_taken < places_total' . TenantScope::andWhere());
    }

    // ---- requirements

    /** @return array [['id_competence' => int, 'min_score' => float|null, 'importance' => string, 'source' => string]] */
    public function requirements(int $opportunityId): array
    {
        return array_map(static function (array $r): array {
            return [
                'id_competence' => (int)$r['id_competence'],
                'min_score' => $r['min_score'] === null ? null : (float)$r['min_score'],
                'importance' => (string)$r['importance'] === 'preferred' ? 'preferred' : 'required',
                'source' => (string)$r['source'],
            ];
        }, $this->rows('SELECT id_competence, min_score, importance, source FROM tm_opportunity_competence WHERE id_opportunity = ' . $opportunityId . TenantScope::andWhere() . ' ORDER BY id'));
    }

    /** Replaces the requirements of a vacancy. The caller has checked that every competence belongs to the tenant. */
    public function replaceRequirements(int $opportunityId, array $rows): void
    {
        $this->exec('DELETE FROM tm_opportunity_competence WHERE id_opportunity = ' . $opportunityId . TenantScope::andWhere());
        foreach ($rows as $r) {
            $this->exec(
                'INSERT INTO tm_opportunity_competence (tenant_id, id_opportunity, id_competence, min_score, importance, source) VALUES ('
                . TenantScope::id() . ', ' . $opportunityId . ', ' . (int)$r['id_competence'] . ', ' . ($r['min_score'] === null ? 'NULL' : (float)$r['min_score']) . ', '
                . $this->q($r['importance'] === 'preferred' ? 'preferred' : 'required') . ', ' . $this->q((string)($r['source'] ?? 'manual')) . ')'
            );
        }
    }

    private function shape(array $row): array
    {
        $row['id'] = (int)$row['id'];
        foreach (['id_fncrole', 'places_total', 'places_taken', 'created_by', 'version'] as $k) {
            $row[$k] = (int)$row[$k];
        }
        if (isset($row['applications'])) {
            $row['applications'] = (int)$row['applications'];
        }
        foreach (['start_date', 'end_date', 'apply_by'] as $k) {
            $row[$k] = $row[$k] === null ? '' : substr((string)$row[$k], 0, 10);
        }
        $row['department_code'] = (string)($row['department_code'] ?? '');
        $row['description'] = (string)($row['description'] ?? '');

        return $row;
    }
}
