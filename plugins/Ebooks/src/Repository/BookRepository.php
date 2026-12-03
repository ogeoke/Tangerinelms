<?php

namespace Plugin\Ebooks\Repository;

use Plugin\Ebooks\Support\SqlRepository;
use Plugin\Ebooks\Support\TenantScope;

/** The books of the signed-in person's company. Every query carries the tenant, including the ones that load one row by its id. */
final class BookRepository extends SqlRepository
{
    public const STATUSES = ['draft', 'published'];
    public const FORMATS = ['pdf', 'epub'];

    private const COLUMNS = 'b.id, b.title, b.author, b.description, b.category_id, b.format, b.file_key, b.original_name, b.size_bytes, b.pages, b.cover_key, b.status, b.allow_download, b.watermark, b.due_date, b.created_by, b.created_at, b.updated_at, b.published_at';

    public function find(int $id): ?array
    {
        $row = $this->row('SELECT ' . self::COLUMNS . ', c.name AS category_name FROM ebk_book b LEFT JOIN ebk_category c ON c.id = b.category_id AND c.tenant_id = b.tenant_id WHERE b.id = ' . $id . TenantScope::andWhere('b'));

        return $row ? $this->shape($row) : null;
    }

    /** a published book, or null (what a learner may open) */
    public function findPublished(int $id): ?array
    {
        $book = $this->find($id);

        return $book !== null && $book['status'] === 'published' ? $book : null;
    }

    /**
     * Every book with its readers, for the administrators: how many people started and how many finished.
     *
     * @return array[]
     */
    public function listForAdmin(string $search = '', string $status = '', int $limit = 1000): array
    {
        $where = '';
        if ($status !== '' && in_array($status, self::STATUSES, true)) {
            $where .= ' AND b.status = ' . $this->q($status);
        }
        $search = trim($search);
        if ($search !== '') {
            $like = $this->q('%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%');
            $where .= ' AND (b.title LIKE ' . $like . ' OR b.author LIKE ' . $like . ')';
        }

        return array_map([$this, 'shape'], $this->rows(
            'SELECT ' . self::COLUMNS . ', c.name AS category_name,'
            . ' (SELECT COUNT(*) FROM ebk_progress p WHERE p.book_id = b.id' . TenantScope::andWhere('p') . ') AS readers,'
            . ' (SELECT COUNT(*) FROM ebk_progress p WHERE p.book_id = b.id AND p.finished_at IS NOT NULL' . TenantScope::andWhere('p') . ') AS finished'
            . ' FROM ebk_book b LEFT JOIN ebk_category c ON c.id = b.category_id AND c.tenant_id = b.tenant_id WHERE 1 = 1' . $where . TenantScope::andWhere('b')
            . ' ORDER BY b.id DESC ' . sql_get_limit($limit, 0)
        ));
    }

    /** @return array[] the published books, newest first (the library) */
    public function listPublished(int $limit = 2000): array
    {
        return array_map([$this, 'shape'], $this->rows(
            'SELECT ' . self::COLUMNS . ', c.name AS category_name FROM ebk_book b LEFT JOIN ebk_category c ON c.id = b.category_id AND c.tenant_id = b.tenant_id'
            . " WHERE b.status = 'published'" . TenantScope::andWhere('b') . ' ORDER BY b.published_at DESC, b.id DESC ' . sql_get_limit($limit, 0)
        ));
    }

    public function add(array $d, int $by): int
    {
        return $this->insert(
            'INSERT INTO ebk_book (tenant_id, title, author, description, category_id, format, file_key, original_name, size_bytes, pages, cover_key, status, allow_download, watermark, due_date, created_by, created_at, updated_at, published_at) VALUES ('
            . TenantScope::id() . ', ' . $this->q($d['title']) . ', ' . $this->q($d['author']) . ', ' . $this->q($d['description']) . ', ' . ($d['category_id'] ? (int)$d['category_id'] : 'NULL') . ', '
            . $this->q($d['format']) . ', ' . $this->q($d['file_key']) . ', ' . $this->q($d['original_name']) . ', ' . (int)$d['size_bytes'] . ', ' . ($d['pages'] ? (int)$d['pages'] : 'NULL') . ', '
            . ($d['cover_key'] ? $this->q($d['cover_key']) : 'NULL') . ', ' . $this->q($d['status']) . ', ' . ($d['allow_download'] ? 1 : 0) . ', ' . ($d['watermark'] ? 1 : 0) . ', ' . $this->qDate($d['due_date']) . ', '
            . (int)$by . ', ' . $this->now() . ', ' . $this->now() . ', ' . ($d['status'] === 'published' ? $this->now() : 'NULL') . ')'
        );
    }

    /** the details an administrator may change */
    public function updateDetails(int $id, array $d): bool
    {
        $this->exec(
            'UPDATE ebk_book SET title = ' . $this->q($d['title']) . ', author = ' . $this->q($d['author']) . ', description = ' . $this->q($d['description']) . ', category_id = ' . ($d['category_id'] ? (int)$d['category_id'] : 'NULL')
            . ', allow_download = ' . ($d['allow_download'] ? 1 : 0) . ', watermark = ' . ($d['watermark'] ? 1 : 0) . ', due_date = ' . $this->qDate($d['due_date']) . ', updated_at = ' . $this->now()
            . ' WHERE id = ' . $id . TenantScope::andWhere()
        );

        return true;
    }

    /** a book of this company that came from a file with this name and size (used to refuse the same file twice in a batch) */
    public function findDuplicate(string $originalName, int $size): ?array
    {
        $row = $this->row('SELECT id, title FROM ebk_book WHERE original_name = ' . $this->q($originalName) . ' AND size_bytes = ' . $size . TenantScope::andWhere() . ' ' . sql_get_limit(1, 0));

        return $row ? ['id' => (int)$row['id'], 'title' => (string)$row['title']] : null;
    }

    public function setCategory(int $id, ?int $categoryId): void
    {
        $this->exec('UPDATE ebk_book SET category_id = ' . ($categoryId ? (int)$categoryId : 'NULL') . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id . TenantScope::andWhere());
    }

    /** a new file for the book (the progress of the readers stays, but their position is brought back inside the new length by the reader) */
    public function replaceFile(int $id, array $f): void
    {
        $this->exec(
            'UPDATE ebk_book SET format = ' . $this->q($f['format']) . ', file_key = ' . $this->q($f['file_key']) . ', original_name = ' . $this->q($f['original_name']) . ', size_bytes = ' . (int)$f['size_bytes']
            . ', pages = ' . ($f['pages'] ? (int)$f['pages'] : 'NULL') . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id . TenantScope::andWhere()
        );
    }

    public function setCover(int $id, ?string $key): void
    {
        $this->exec('UPDATE ebk_book SET cover_key = ' . ($key === null ? 'NULL' : $this->q($key)) . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id . TenantScope::andWhere());
    }

    public function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        $this->exec(
            'UPDATE ebk_book SET status = ' . $this->q($status) . ', updated_at = ' . $this->now()
            . ($status === 'published' ? ', published_at = COALESCE(published_at, ' . $this->now() . ')' : '') . ' WHERE id = ' . $id . TenantScope::andWhere()
        );

        return true;
    }

    /** removes the book and what hangs on it (progress, favourites, assignments); the caller deletes the files */
    public function delete(int $id): void
    {
        foreach (['ebk_progress', 'ebk_favourite', 'ebk_assignment'] as $table) {
            $this->exec('DELETE FROM ' . $table . ' WHERE book_id = ' . $id . TenantScope::andWhere());
        }
        $this->exec('DELETE FROM ebk_book WHERE id = ' . $id . TenantScope::andWhere());
    }

    /** the bytes the books of this company use */
    public function usedBytes(): int
    {
        $row = $this->row('SELECT COALESCE(SUM(size_bytes), 0) AS bytes FROM ebk_book WHERE 1 = 1' . TenantScope::andWhere());

        return $row ? (int)$row['bytes'] : 0;
    }

    private function shape(array $row): array
    {
        $row['id'] = (int)$row['id'];
        foreach (['category_id', 'pages'] as $k) {
            $row[$k] = $row[$k] === null ? null : (int)$row[$k];
        }
        foreach (['size_bytes', 'created_by', 'allow_download', 'watermark'] as $k) {
            $row[$k] = (int)$row[$k];
        }
        foreach (['readers', 'finished'] as $k) {
            if (isset($row[$k])) {
                $row[$k] = (int)$row[$k];
            }
        }
        $row['description'] = (string)($row['description'] ?? '');
        $row['due_date'] = $row['due_date'] === null ? '' : substr((string)$row['due_date'], 0, 10);
        $row['category_name'] = (string)($row['category_name'] ?? '');

        return $row;
    }
}
