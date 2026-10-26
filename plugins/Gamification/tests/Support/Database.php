<?php

namespace Plugin\Gamification\Tests\Support;

/**
 * Minimal database client for schema integration tests: runs one statement
 * at a time (as the LMS driver does) against a throwaway database.
 */
interface Database
{
    public function driver(): string;

    /** Runs one statement; returns null on success or the error message. */
    public function exec(string $sql): ?string;

    /** First column of the first row, or null. */
    public function scalar(string $sql);

    /** @return array<int, array<string, mixed>> every row, keyed by column name */
    public function rows(string $sql): array;

    /** Drops the throwaway database. */
    public function drop(): void;
}
