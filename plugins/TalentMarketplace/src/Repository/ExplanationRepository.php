<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/** AI-worded explanations, kept so a second visit to a vacancy costs no tokens. Valid only while the profile and the vacancy are unchanged. */
class ExplanationRepository extends SqlRepository
{
    public function get(int $userId, int $opportunityId, string $profileHash, int $opportunityVersion): ?string
    {
        $row = $this->row('SELECT text FROM tm_explanation WHERE id_user = ' . $userId . ' AND id_opportunity = ' . $opportunityId
            . ' AND profile_hash = ' . $this->q($profileHash) . ' AND opp_version = ' . $opportunityVersion . TenantScope::andWhere());

        return $row ? (string)$row['text'] : null;
    }

    public function put(int $userId, int $opportunityId, string $profileHash, int $opportunityVersion, string $text): void
    {
        $text = mb_substr($text, 0, 1500);
        $this->exec('DELETE FROM tm_explanation WHERE id_user = ' . $userId . ' AND id_opportunity = ' . $opportunityId . TenantScope::andWhere());
        $this->exec('INSERT INTO tm_explanation (tenant_id, id_user, id_opportunity, profile_hash, opp_version, text, created_at) VALUES ('
            . TenantScope::id() . ', ' . $userId . ', ' . $opportunityId . ', ' . $this->q($profileHash) . ', ' . $opportunityVersion . ', ' . $this->q($text) . ', ' . $this->now() . ')');
    }

    /** every explanation of an employee (when they withdraw their consent) */
    public function forget(int $userId): void
    {
        $this->exec('DELETE FROM tm_explanation WHERE id_user = ' . $userId . TenantScope::andWhere());
    }
}
