<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/** Applications of the current tenant and their history. */
class ApplicationRepository extends SqlRepository
{
    public const STATUSES = ['submitted', 'in_review', 'shortlisted', 'selected', 'declined', 'withdrawn'];

    private const COLUMNS = 'a.id, a.id_opportunity, a.id_user, a.status, a.motivation, a.share_interests, a.match_snapshot, a.applied_at, a.decided_by, a.decided_at, a.decision_note';

    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = $this->row('SELECT ' . self::COLUMNS . ' FROM tm_application a WHERE a.id = ' . $id . TenantScope::andWhere('a'));

        return $row ? $this->shape($row) : null;
    }

    public function findFor(int $opportunityId, int $userId): ?array
    {
        $row = $this->row('SELECT ' . self::COLUMNS . ' FROM tm_application a WHERE a.id_opportunity = ' . $opportunityId . ' AND a.id_user = ' . $userId . TenantScope::andWhere('a'));

        return $row ? $this->shape($row) : null;
    }

    /** @return array[] an employee's own applications with the vacancy's title, newest first */
    public function ofUser(int $userId): array
    {
        return array_map([$this, 'shape'], $this->rows(
            'SELECT ' . self::COLUMNS . ', o.title, o.role_name FROM tm_application a JOIN tm_opportunity o ON o.id = a.id_opportunity AND o.tenant_id = a.tenant_id'
            . ' WHERE a.id_user = ' . $userId . TenantScope::andWhere('a') . ' ORDER BY a.id DESC'
        ));
    }

    /** @return array[] the applications for one vacancy, in the order they came */
    public function ofOpportunity(int $opportunityId): array
    {
        return array_map([$this, 'shape'], $this->rows(
            'SELECT ' . self::COLUMNS . ' FROM tm_application a WHERE a.id_opportunity = ' . $opportunityId . TenantScope::andWhere('a') . ' ORDER BY a.id'
        ));
    }

    public function counts(int $opportunityId): array
    {
        $out = array_fill_keys(self::STATUSES, 0);
        foreach ($this->rows('SELECT status, COUNT(*) AS n FROM tm_application WHERE id_opportunity = ' . $opportunityId . TenantScope::andWhere() . ' GROUP BY status') as $r) {
            $out[(string)$r['status']] = (int)$r['n'];
        }

        return $out;
    }

    public function create(int $opportunityId, int $userId, string $motivation, bool $shareInterests, array $snapshot): int
    {
        $id = $this->insert(
            'INSERT INTO tm_application (tenant_id, id_opportunity, id_user, status, motivation, share_interests, match_snapshot, applied_at) VALUES ('
            . TenantScope::id() . ', ' . $opportunityId . ', ' . $userId . ", 'submitted', " . $this->q($motivation) . ', ' . ($shareInterests ? 1 : 0) . ', '
            . $this->q(json_encode($snapshot, JSON_UNESCAPED_UNICODE)) . ', ' . $this->now() . ')'
        );
        if ($id > 0) {
            $this->addEvent($id, null, 'submitted', $userId, '');
        }

        return $id;
    }

    /** Changes the status when the application is still in $from (so two people cannot both act on it); records the change in the history. */
    public function move(int $id, string $from, string $to, int $actor, string $note): bool
    {
        $this->exec('UPDATE tm_application SET status = ' . $this->q($to) . ', updated_at = ' . $this->now()
            . ($actor > 0 && in_array($to, ['in_review', 'shortlisted', 'selected', 'declined'], true) ? ', decided_by = ' . $actor . ', decided_at = ' . $this->now() . ', decision_note = ' . ($note === '' ? 'NULL' : $this->q(mb_substr($note, 0, 500))) : '')
            . ' WHERE id = ' . $id . ' AND status = ' . $this->q($from) . TenantScope::andWhere());
        if ($this->affected() < 1) {
            return false;
        }
        $this->addEvent($id, $from, $to, $actor, $note);

        return true;
    }

    /** @return array[] the history of an application, oldest first */
    public function events(int $applicationId): array
    {
        return $this->rows('SELECT from_status, to_status, actor_user, note, created_at FROM tm_application_event WHERE id_application = ' . $applicationId . TenantScope::andWhere() . ' ORDER BY id');
    }

    private function addEvent(int $applicationId, ?string $from, string $to, int $actor, string $note): void
    {
        $this->exec('INSERT INTO tm_application_event (tenant_id, id_application, from_status, to_status, actor_user, note, created_at) VALUES ('
            . TenantScope::id() . ', ' . $applicationId . ', ' . ($from === null ? 'NULL' : $this->q($from)) . ', ' . $this->q($to) . ', ' . $actor . ', '
            . ($note === '' ? 'NULL' : $this->q(mb_substr($note, 0, 500))) . ', ' . $this->now() . ')');
    }

    private function shape(array $row): array
    {
        foreach (['id', 'id_opportunity', 'id_user'] as $k) {
            $row[$k] = (int)$row[$k];
        }
        $row['share_interests'] = (int)$row['share_interests'] === 1;
        $row['snapshot'] = $row['match_snapshot'] ? (json_decode((string)$row['match_snapshot'], true) ?: []) : [];
        unset($row['match_snapshot']);

        return $row;
    }
}
