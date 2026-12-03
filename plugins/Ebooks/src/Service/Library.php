<?php

namespace Plugin\Ebooks\Service;

use Plugin\Ebooks\Repository\BookRepository;
use Plugin\Ebooks\Repository\CategoryRepository;
use Plugin\Ebooks\Repository\FavouriteRepository;
use Plugin\Ebooks\Repository\ProgressRepository;

/**
 * What a learner sees: every published book of their company, with where they are in it, whether it is a favourite and whether it is assigned to them
 * (required reading, with a due date). Everybody sees every published book; the assignment only adds "required" and a due date.
 */
final class Library
{
    private $books;
    private $progress;
    private $favourites;
    private $assignments;
    private $categories;

    public function __construct(?BookRepository $books = null, ?ProgressRepository $progress = null, ?FavouriteRepository $favourites = null, ?Assignments $assignments = null, ?CategoryRepository $categories = null)
    {
        $this->books = $books ?: new BookRepository();
        $this->progress = $progress ?: new ProgressRepository();
        $this->favourites = $favourites ?: new FavouriteRepository();
        $this->assignments = $assignments ?: new Assignments();
        $this->categories = $categories ?: new CategoryRepository();
    }

    /**
     * @param int $categoryId 0 = every category
     * @return array ['books' => [], 'assigned' => [], 'continue' => [], 'favourites' => [], 'categories' => [], 'search' => string, 'category' => int]
     */
    public function forUser(int $userId, string $search = '', int $categoryId = 0, ?string $today = null): array
    {
        $today = $today ?? date('Y-m-d');
        $progress = $this->progress->ofUser($userId);
        $favourites = array_flip($this->favourites->ofUser($userId));
        $assigned = array_flip($this->assignments->bookIdsFor($userId));
        $needle = mb_strtolower(trim($search));
        $all = [];
        foreach ($this->books->listPublished() as $b) {
            $p = $progress[$b['id']] ?? null;
            $b['progress'] = $p ? ['position' => $p['position'], 'total' => $p['total'], 'percent' => $p['percent'], 'finished' => $p['finished_at'] !== '', 'lastReadAt' => (string)$p['last_read_at']] : null;
            $b['favourite'] = isset($favourites[$b['id']]);
            $b['assigned'] = isset($assigned[$b['id']]);
            $finished = $p !== null && $p['finished_at'] !== '';
            $b['overdue'] = $b['assigned'] && !$finished && $b['due_date'] !== '' && $b['due_date'] < $today;
            $all[] = $b;
        }
        $filtered = array_values(array_filter($all, static function (array $b) use ($needle, $categoryId): bool {
            if ($categoryId > 0 && (int)$b['category_id'] !== $categoryId) {
                return false;
            }

            return $needle === '' || mb_strpos(mb_strtolower($b['title'] . ' ' . $b['author']), $needle) !== false;
        }));
        $continue = array_values(array_filter($all, static function (array $b): bool {
            return $b['progress'] !== null && !$b['progress']['finished'];
        }));
        usort($continue, static function (array $a, array $b): int {
            return strcmp($b['progress']['lastReadAt'], $a['progress']['lastReadAt']);
        });
        $required = array_values(array_filter($all, static function (array $b): bool {
            return $b['assigned'] && !($b['progress']['finished'] ?? false);
        }));
        usort($required, static function (array $a, array $b): int {
            return ($a['due_date'] === '' ? '9999-99-99' : $a['due_date']) <=> ($b['due_date'] === '' ? '9999-99-99' : $b['due_date']);
        });

        return [
            'books' => $filtered,
            'assigned' => $required,
            'continue' => array_slice($continue, 0, 8),
            'favourites' => array_values(array_filter($all, static function (array $b): bool {
                return $b['favourite'];
            })),
            'categories' => $this->categories->all(),
            'search' => $search,
            'category' => $categoryId,
        ];
    }

    /** one published book as this learner sees it, or null */
    public function bookFor(int $userId, int $bookId, ?string $today = null): ?array
    {
        foreach ($this->forUser($userId, '', 0, $today)['books'] as $b) {
            if ($b['id'] === $bookId) {
                return $b;
            }
        }

        return null;
    }
}
