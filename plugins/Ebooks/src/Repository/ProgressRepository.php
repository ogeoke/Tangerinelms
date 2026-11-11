<?php

namespace Plugin\Ebooks\Repository;

use Plugin\Ebooks\Support\SqlRepository;
use Plugin\Ebooks\Support\TenantScope;

/** Where each person is in each book. One row for each person and book. */
final class ProgressRepository extends SqlRepository
{
    public function of(int $userId, int $bookId): ?array
    {
        $row = $this->row('SELECT * FROM ebk_progress WHERE user_id = ' . $userId . ' AND book_id = ' . $bookId . TenantScope::andWhere());

        return $row ? $this->shape($row) : null;
    }

    /** @return array book id => progress row, for one person */
    public function ofUser(int $userId): array
    {
        $out = [];
        foreach ($this->rows('SELECT * FROM ebk_progress WHERE user_id = ' . $userId . TenantScope::andWhere()) as $row) {
            $out[(int)$row['book_id']] = $this->shape($row);
        }

        return $out;
    }

    /**
     * Saves where the person is. $position is the page or chapter (1 to $total); the percent is worked out here, never taken from the browser. Reaching the
     * last page or chapter finishes the book (once; reading an earlier page later does not undo it). Never moves the percent backwards for a finished book.
     *
     * @return array the row as it is now
     */
    public function save(int $userId, int $bookId, int $position, int $total): array
    {
        $total = max(1, $total);
        $position = min(max(1, $position), $total);
        $percent = $total <= 1 ? 100 : (int)round(($position - 1) / ($total - 1) * 100);
        $old = $this->of($userId, $bookId);
        if ($old === null) {
            $this->exec(
                'INSERT INTO ebk_progress (tenant_id, book_id, user_id, position, total, percent, started_at, last_read_at, finished_at) VALUES ('
                . TenantScope::id() . ', ' . $bookId . ', ' . $userId . ', ' . $position . ', ' . $total . ', ' . $percent . ', ' . $this->now() . ', ' . $this->now() . ', ' . ($position >= $total ? $this->now() : 'NULL') . ')'
            );
        } else {
            $finished = $old['finished_at'] !== '' || $position >= $total;
            $this->exec(
                'UPDATE ebk_progress SET position = ' . $position . ', total = ' . $total . ', percent = ' . ($finished && $old['finished_at'] !== '' ? max($percent, (int)$old['percent']) : $percent)
                . ', last_read_at = ' . $this->now() . ($old['finished_at'] === '' && $position >= $total ? ', finished_at = ' . $this->now() : '')
                . ' WHERE user_id = ' . $userId . ' AND book_id = ' . $bookId . TenantScope::andWhere()
            );
        }

        return $this->of($userId, $bookId);
    }

    /** the person says they have finished (a book with no way to tell where they are) */
    public function markFinished(int $userId, int $bookId, int $total): array
    {
        $this->save($userId, $bookId, max(1, $total), max(1, $total));

        return $this->of($userId, $bookId);
    }

    /**
     * The readers of one book, for the administrators: the person, where they are, when they last read and when they finished.
     *
     * @return array[]
     */
    public function readersOf(int $bookId): array
    {
        $rows = $this->rows(
            'SELECT p.user_id, p.position, p.total, p.percent, p.started_at, p.last_read_at, p.finished_at, u.userid, u.firstname, u.lastname FROM ebk_progress p'
            . ' LEFT JOIN core_user u ON u.idst = p.user_id WHERE p.book_id = ' . $bookId . TenantScope::andWhere('p') . ' ORDER BY p.last_read_at DESC'
        );
        $out = [];
        foreach ($rows as $r) {
            $name = trim((string)$r['firstname'] . ' ' . (string)$r['lastname']);
            $out[] = [
                'user_id' => (int)$r['user_id'],
                'name' => $name !== '' ? $name : ltrim((string)$r['userid'], '/'),
                'username' => ltrim((string)$r['userid'], '/'),
                'position' => (int)$r['position'],
                'total' => (int)$r['total'],
                'percent' => (int)$r['percent'],
                'started_at' => (string)$r['started_at'],
                'last_read_at' => (string)$r['last_read_at'],
                'finished_at' => $r['finished_at'] === null ? '' : (string)$r['finished_at'],
            ];
        }

        return $out;
    }

    private function shape(array $row): array
    {
        foreach (['book_id', 'user_id', 'position', 'total', 'percent'] as $k) {
            $row[$k] = (int)$row[$k];
        }
        $row['finished_at'] = $row['finished_at'] === null ? '' : (string)$row['finished_at'];

        return $row;
    }
}
