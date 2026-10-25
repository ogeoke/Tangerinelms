<?php

namespace Plugin\KnowledgeAssistant\Core\Topup;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * The bundles of tokens the platform sells (a name, a number of tokens, a price in a currency). Only the platform's super administrator makes them; clients only
 * see the active ones, and the price a client pays is the one in the bundle when they ask (it is copied into their request, so a later change of price never
 * changes what was asked for).
 */
class TokenTiers extends SqlRepository
{
    public const MIN_TOKENS = 1000;
    public const MAX_TOKENS = 100000000000;
    public const MAX_PRICE = 1000000000;

    /** @return array[] id, name, tokens (int), price (float), currency, active (bool), sort (int); the active ones first when $onlyActive is false */
    public function all(bool $onlyActive = false): array
    {
        $rows = $this->rows('SELECT id, name, tokens, price, currency, active, sort_order FROM aicore_token_tiers' . ($onlyActive ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, price, id');

        return array_map([$this, 'shape'], $rows);
    }

    public function find(int $id): ?array
    {
        $row = $this->row('SELECT id, name, tokens, price, currency, active, sort_order FROM aicore_token_tiers WHERE id = ' . (int)$id);

        return $row === null ? null : $this->shape($row);
    }

    /**
     * @param int|null $id null makes a new bundle
     *
     * @throws \InvalidArgumentException with a text for the administrator when something is not valid
     *
     * @return int the id of the bundle
     */
    public function save(?int $id, string $name, string $tokens, string $price, string $currency, bool $active, int $sort): int
    {
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($name)));
        if ($name === '' || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException('Give the bundle a name of up to 80 characters.');
        }
        $tokens = str_replace([',', ' '], '', $tokens);
        if (!preg_match('/^\d{1,12}$/', $tokens) || (int)$tokens < self::MIN_TOKENS || (int)$tokens > self::MAX_TOKENS) {
            throw new \InvalidArgumentException('The number of tokens must be a whole number from 1,000.');
        }
        $price = str_replace([',', ' '], '', $price);
        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $price) || (float)$price <= 0 || (float)$price > self::MAX_PRICE) {
            throw new \InvalidArgumentException('The price must be a number above zero, with at most two decimals.');
        }
        $currency = strtoupper(trim($currency));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new \InvalidArgumentException('The currency is a code of three letters, such as NGN.');
        }
        $sort = max(0, min(9999, $sort));
        if ($id !== null && $id > 0) {
            if ($this->find($id) === null) {
                throw new \InvalidArgumentException('That bundle does not exist.');
            }
            sql_query('UPDATE aicore_token_tiers SET name = ' . $this->q($name) . ', tokens = ' . (int)$tokens . ', price = ' . $price . ', currency = ' . $this->q($currency) . ', active = ' . ($active ? 1 : 0) . ', sort_order = ' . $sort . ', updated_at = ' . $this->now() . ' WHERE id = ' . (int)$id);

            return (int)$id;
        }
        sql_query('INSERT INTO aicore_token_tiers (name, tokens, price, currency, active, sort_order) VALUES (' . $this->q($name) . ', ' . (int)$tokens . ', ' . $price . ', ' . $this->q($currency) . ', ' . ($active ? 1 : 0) . ', ' . $sort . ')');
        $row = $this->row('SELECT MAX(id) AS id FROM aicore_token_tiers');

        return (int)($row['id'] ?? 0);
    }

    /** takes a bundle away; one that was asked for before is only switched off, so the requests that name it stay readable */
    public function remove(int $id): bool
    {
        $used = $this->row('SELECT COUNT(*) AS n FROM aicore_topups WHERE tier_id = ' . (int)$id);
        if ((int)($used['n'] ?? 0) > 0) {
            sql_query('UPDATE aicore_token_tiers SET active = 0 WHERE id = ' . (int)$id);

            return false;
        }
        sql_query('DELETE FROM aicore_token_tiers WHERE id = ' . (int)$id);

        return true;
    }

    private function shape(array $row): array
    {
        return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'tokens' => (int)$row['tokens'], 'price' => (float)$row['price'], 'currency' => (string)$row['currency'], 'active' => (int)$row['active'] === 1, 'sort' => (int)$row['sort_order']];
    }
}
