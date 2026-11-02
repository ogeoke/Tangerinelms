<?php

namespace Plugin\Marketplace\Library;

use Plugin\Marketplace\Support\Db;

/**
 * The tables of the Zercom side: the free courses (marketplace_library_course), the client sites that may read them (marketplace_library_site) and what
 * they downloaded (marketplace_library_download).
 */
final class LibraryRepository
{
    public const STATUSES = ['draft', 'published', 'withdrawn'];

    // ---- courses ----------------------------------------------------------------------------------

    /** @return array[] */
    public function courses(?string $status = null, string $search = '', string $category = '', int $offset = 0, int $limit = 24): array
    {
        $where = $this->filter($status, $search, $category);

        return Db::rows('SELECT * FROM marketplace_library_course' . $where . ' ORDER BY title ASC ' . sql_get_limit(max(1, min(100, $limit)), max(0, $offset), true));
    }

    public function countCourses(?string $status = null, string $search = '', string $category = ''): int
    {
        $row = Db::row('SELECT COUNT(*) AS n FROM marketplace_library_course' . $this->filter($status, $search, $category));

        return (int)($row['n'] ?? 0);
    }

    private function filter(?string $status, string $search, string $category): string
    {
        $w = ['1 = 1'];
        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $w[] = 'status = ' . Db::q($status);
        }
        $search = trim($search);
        if ($search !== '') {
            $like = Db::q('%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%');
            $w[] = '(title LIKE ' . $like . ' OR summary LIKE ' . $like . ' OR category LIKE ' . $like . ')';
        }
        if ($category !== '') {
            $w[] = 'category = ' . Db::q($category);
        }

        return ' WHERE ' . implode(' AND ', $w);
    }

    public function course(int $id): ?array
    {
        return Db::row('SELECT * FROM marketplace_library_course WHERE id = ' . Db::int($id));
    }

    /** @return string[] the categories of the published courses */
    public function categories(): array
    {
        return array_map(static function (array $r): string {
            return (string)$r['category'];
        }, Db::rows("SELECT DISTINCT category FROM marketplace_library_course WHERE status = 'published' AND category IS NOT NULL AND category <> '' ORDER BY category ASC"));
    }

    public function insertCourse(array $c): int
    {
        return Db::insert('INSERT INTO marketplace_library_course (title, summary, description, category, hours, language, image_file, package_file, package_size, package_sha256, version, terms, status, created_by, created_at) VALUES ('
            . Db::q($c['title']) . ', ' . Db::q($c['summary'] ?? null) . ', ' . Db::q($c['description'] ?? null) . ', ' . Db::q($c['category'] ?? null) . ', '
            . (float)($c['hours'] ?? 0) . ', ' . Db::q($c['language'] ?? null) . ', ' . Db::q($c['image_file'] ?? null) . ', ' . Db::q($c['package_file']) . ', '
            . Db::int($c['package_size'] ?? 0) . ', ' . Db::q($c['package_sha256']) . ', 1, ' . Db::q($c['terms'] ?? null) . ", 'draft', "
            . Db::int($c['created_by'] ?? 0) . ', ' . Db::q(Db::now()) . ')');
    }

    public function updateCourse(int $id, array $fields): bool
    {
        $allowed = ['title', 'summary', 'description', 'category', 'hours', 'language', 'image_file', 'package_file', 'package_size', 'package_sha256', 'version', 'terms', 'status', 'published_at'];
        $set = [];
        foreach ($fields as $name => $value) {
            if (!in_array($name, $allowed, true)) {
                continue;
            }
            $set[] = $name . ' = ' . (in_array($name, ['hours'], true) ? (float)$value : (in_array($name, ['package_size', 'version'], true) ? Db::int($value) : Db::q($value)));
        }
        if (!$set) {
            return false;
        }
        $set[] = 'updated_at = ' . Db::q(Db::now());

        return Db::exec('UPDATE marketplace_library_course SET ' . implode(', ', $set) . ' WHERE id = ' . Db::int($id));
    }

    // ---- client sites -----------------------------------------------------------------------------

    /** @return array[] */
    public function sites(): array
    {
        return Db::rows('SELECT s.*, (SELECT COUNT(*) FROM marketplace_library_download d WHERE d.site_id = s.id) AS downloads FROM marketplace_library_site s ORDER BY s.name ASC');
    }

    public function site(int $id): ?array
    {
        return Db::row('SELECT * FROM marketplace_library_site WHERE id = ' . Db::int($id));
    }

    public function insertSite(string $name, string $keyHash, int $by): int
    {
        return Db::insert('INSERT INTO marketplace_library_site (name, key_hash, status, created_by, created_at) VALUES (' . Db::q($name) . ', ' . Db::q($keyHash) . ", 'active', " . Db::int($by) . ', ' . Db::q(Db::now()) . ')');
    }

    public function setSiteStatus(int $id, string $status): bool
    {
        return Db::exec('UPDATE marketplace_library_site SET status = ' . Db::q($status === 'active' ? 'active' : 'blocked') . ' WHERE id = ' . Db::int($id));
    }

    public function touchSite(int $id): void
    {
        Db::exec('UPDATE marketplace_library_site SET last_seen_at = ' . Db::q(Db::now()) . ' WHERE id = ' . Db::int($id));
    }

    // ---- downloads --------------------------------------------------------------------------------

    public function recordDownload(int $siteId, int $courseId, int $version): void
    {
        Db::exec('INSERT INTO marketplace_library_download (site_id, course_id, version, downloaded_at) VALUES (' . Db::int($siteId) . ', ' . Db::int($courseId) . ', ' . Db::int($version) . ', ' . Db::q(Db::now()) . ')');
    }

    /** @return array[] course id => number of downloads and of sites */
    public function downloadCounts(): array
    {
        $out = [];
        foreach (Db::rows('SELECT course_id, COUNT(*) AS downloads, COUNT(DISTINCT site_id) AS sites FROM marketplace_library_download GROUP BY course_id') as $r) {
            $out[(int)$r['course_id']] = ['downloads' => (int)$r['downloads'], 'sites' => (int)$r['sites']];
        }

        return $out;
    }
}
