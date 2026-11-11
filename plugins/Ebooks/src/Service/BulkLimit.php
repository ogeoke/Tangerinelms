<?php

namespace Plugin\Ebooks\Service;

/**
 * The most books that one "Bulk upload" may add. The screen sends the books one by one, all with the same batch code; this counts them per batch (kept in the
 * session of the administrator), so the limit holds even when the screen is bypassed. It is a convenience limit, not a security one: an administrator can start
 * another batch.
 */
final class BulkLimit
{
    public const MAX = 10;
    private const KEEP = 20;

    /**
     * Counts one more book for the batch; false when the batch already has the most it may have.
     *
     * @param array $store the place the counts are kept (the session)
     */
    public static function take(array &$store, string $batch, int $max = self::MAX): bool
    {
        $batch = preg_replace('/[^A-Za-z0-9_-]/', '', $batch);
        if ($batch === '' || strlen($batch) > 64) {
            return false;
        }
        $count = (int)($store[$batch] ?? 0);
        if ($count >= $max) {
            return false;
        }
        unset($store[$batch]);
        $store[$batch] = $count + 1;   // the most recently used batch is last
        if (count($store) > self::KEEP) {
            $store = array_slice($store, -self::KEEP, null, true);
        }

        return true;
    }

    /** gives the book back when it could not be added, so a refused file does not use up a place */
    public static function release(array &$store, string $batch): void
    {
        $batch = preg_replace('/[^A-Za-z0-9_-]/', '', $batch);
        if (isset($store[$batch]) && $store[$batch] > 0) {
            --$store[$batch];
        }
    }
}
