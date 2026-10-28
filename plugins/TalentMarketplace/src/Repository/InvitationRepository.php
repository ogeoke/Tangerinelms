<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/** Who HR invited to apply for a vacancy, and when: one invitation per employee and vacancy, so nobody gets the same e-mail twice. */
class InvitationRepository extends SqlRepository
{
    /** @return array [id_user => 'Y-m-d H:i:s'] the invitations of a vacancy */
    public function ofOpportunity(int $opportunityId): array
    {
        $out = [];
        foreach ($this->rows('SELECT id_user, invited_at FROM tm_invitation WHERE id_opportunity = ' . $opportunityId . TenantScope::andWhere()) as $r) {
            $out[(int)$r['id_user']] = (string)$r['invited_at'];
        }

        return $out;
    }

    public function has(int $opportunityId, int $userId): bool
    {
        return $this->row('SELECT id FROM tm_invitation WHERE id_opportunity = ' . $opportunityId . ' AND id_user = ' . $userId . TenantScope::andWhere()) !== null;
    }

    /** @return bool false when the employee was already invited */
    public function record(int $opportunityId, int $userId, int $by): bool
    {
        if ($this->has($opportunityId, $userId)) {
            return false;
        }

        return (bool)$this->exec(
            'INSERT INTO tm_invitation (tenant_id, id_opportunity, id_user, invited_by, invited_at) VALUES ('
            . TenantScope::id() . ', ' . $opportunityId . ', ' . $userId . ', ' . $by . ', ' . $this->now() . ')'
        );
    }
}
