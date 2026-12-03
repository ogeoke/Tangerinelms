<?php

namespace Plugin\Ebooks\Repository;

use Plugin\Ebooks\Support\SqlRepository;
use Plugin\Ebooks\Support\TenantScope;

/** The categories of the company's books. */
final class CategoryRepository extends SqlRepository
{
    /** @return array[] id, name, sort_order, books (how many books are in it), by name */
    public function all(): array
    {
        $rows = $this->rows(
            'SELECT c.id, c.name, c.sort_order, (SELECT COUNT(*) FROM ebk_book b WHERE b.category_id = c.id' . TenantScope::andWhere('b') . ') AS books'
            . ' FROM ebk_category c WHERE 1 = 1' . TenantScope::andWhere('c') . ' ORDER BY c.sort_order, c.name'
        );
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['sort_order'] = (int)$r['sort_order'];
            $r['books'] = (int)$r['books'];
        }

        return $rows;
    }

    public function find(int $id): ?array
    {
        $row = $this->row('SELECT id, name FROM ebk_category WHERE id = ' . $id . TenantScope::andWhere());

        return $row ? ['id' => (int)$row['id'], 'name' => (string)$row['name']] : null;
    }

    public function exists(int $id): bool
    {
        return $this->find($id) !== null;
    }

    public function byName(string $name): ?array
    {
        $row = $this->row('SELECT id, name FROM ebk_category WHERE name = ' . $this->q($name) . TenantScope::andWhere());

        return $row ? ['id' => (int)$row['id'], 'name' => (string)$row['name']] : null;
    }

    /** @return int the new id, 0 when the name is empty or already there */
    public function add(string $name): int
    {
        $name = trim(mb_substr($name, 0, 150));
        if ($name === '' || $this->byName($name) !== null) {
            return 0;
        }

        return $this->insert('INSERT INTO ebk_category (tenant_id, name, sort_order, created_at) VALUES (' . TenantScope::id() . ', ' . $this->q($name) . ', 0, ' . $this->now() . ')');
    }

    public function rename(int $id, string $name): bool
    {
        $name = trim(mb_substr($name, 0, 150));
        $other = $this->byName($name);
        if ($name === '' || ($other !== null && $other['id'] !== $id) || !$this->exists($id)) {
            return false;
        }
        $this->exec('UPDATE ebk_category SET name = ' . $this->q($name) . ' WHERE id = ' . $id . TenantScope::andWhere());

        return true;
    }

    /** removes the category; its books stay, without a category */
    public function delete(int $id): void
    {
        $this->exec('UPDATE ebk_book SET category_id = NULL WHERE category_id = ' . $id . TenantScope::andWhere());
        $this->exec('DELETE FROM ebk_category WHERE id = ' . $id . TenantScope::andWhere());
    }
}
