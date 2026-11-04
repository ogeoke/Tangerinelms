<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\RedemptionRepository;
use Plugin\Gamification\Repositories\RewardRepository;

/**
 * Decides what the protected reward image routes answer (the controllers only
 * send the result). Everything is resolved inside the caller's tenant scope
 * (Db), so another tenant's reward, redemption or award is simply "not found".
 *
 *   reward=<id>       the live catalogue image: learners need an active,
 *                     non-archived reward; admins see any reward in scope.
 *   redemption=<id>   the snapshot image of the caller's own redemption
 *                     (admins: any in scope), whatever the reward's state now.
 *   award=<id>        the same for a challenge gift award.
 *
 * Every failure is the same 404 (no hint whether it exists). A success
 * returns safe headers; the storage path is never part of any answer.
 */
final class RewardImageResponder
{
    private Db $db;
    private RewardImageStorage $images;

    public function __construct(Db $db, RewardImageStorage $images)
    {
        $this->db = $db;
        $this->images = $images;
    }

    /**
     * @param string               $area    'adm' or 'lms'
     * @param int|null             $userId  the signed-in learner (lms)
     * @param array<string, mixed> $query   the request's GET parameters
     * @param string|null          $ifNoneMatch
     * @return array{status: int, headers: array<string, string>, file: ?string}
     */
    public function resolve(string $area, ?int $userId, array $query, ?string $ifNoneMatch = null): array
    {
        $admin = $area === 'adm';
        $path = null;
        $hash = null;
        if (isset($query['reward']) && self::id($query['reward']) !== null) {
            $r = (new RewardRepository($this->db))->find(self::id($query['reward']));
            if ($r !== null && ($admin || ($r['archived_at'] === null && (int)$r['is_active']))) {
                [$path, $hash] = [$r['image_path'], $r['image_hash']];
            }
        } elseif (isset($query['redemption']) && self::id($query['redemption']) !== null) {
            $d = (new RedemptionRepository($this->db))->find(self::id($query['redemption']));
            if ($d !== null && ($admin || ($userId !== null && (int)$d['user_id'] === $userId))) {
                [$path, $hash] = [$d['snap_image_path'], $d['snap_image_hash']];
            }
        } elseif (isset($query['award']) && self::id($query['award']) !== null) {
            $g = (new RedemptionRepository($this->db))->award(self::id($query['award']));
            if ($g !== null && ($admin || ($userId !== null && (int)$g['user_id'] === $userId))) {
                [$path, $hash] = [$g['snap_image_path'], $g['snap_image_hash']];
            }
        }
        $file = $path === null ? null : $this->images->file($path);
        $mime = $file === null ? false : (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        if ($file === null || !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return ['status' => 404, 'headers' => ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'], 'file' => null];
        }
        $etag = '"' . ($hash !== null && preg_match('/^[0-9a-f]{16}$/', (string)$hash) ? $hash : substr(hash_file('sha256', $file), 0, 16)) . '"';
        $headers = [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="reward.' . ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] . '"',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, max-age=3600, must-revalidate',
            'Vary' => 'Cookie',
            'ETag' => $etag,
        ];
        if ($ifNoneMatch !== null && trim($ifNoneMatch) === $etag) {
            return ['status' => 304, 'headers' => $headers, 'file' => null];
        }
        $headers['Content-Length'] = (string)filesize($file);
        return ['status' => 200, 'headers' => $headers, 'file' => $file];
    }

    private static function id($value): ?int
    {
        return is_string($value) && preg_match('/^[1-9]\d{0,9}$/', $value) ? (int)$value : null;
    }
}
