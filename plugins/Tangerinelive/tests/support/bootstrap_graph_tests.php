<?php

/**
 * Shared bootstrap for tests that exercise MicrosoftGraphClient/TeamsProvider/
 * OrganizerResolver end-to-end (Phase 2.1 §13-17). These classes call a
 * handful of app-global functions/classes (sql_query(), ApplicationLogger)
 * that only exist inside a full FormaLMS request — this file provides
 * minimal, deterministic stand-ins so the classes under test can run in a
 * bare PHPUnit process, consistent with this repo's existing testing
 * precedent (Tangerine365Logger's tests also avoid needing a live app).
 *
 * sql_query()/sql_fetch_assoc() back a tiny in-memory table specifically for
 * learning_tangerinelive_graph_token_cache (the only table these tests'
 * classes actually touch), because GraphTokenCache genuinely persisting
 * within a test — exactly like it does within one real HTTP request — is
 * what makes a single MicrosoftGraphClient instance only authenticate once
 * even across several subsequent request() calls; an "always miss" stub
 * would make every Graph call re-authenticate and desync tests' queued fake
 * responses from reality. The INSERT branch also faithfully returns false
 * when the key already exists, so GraphTokenCache::set()'s
 * insert-then-fall-back-to-update path (the concurrency fix — see
 * GraphTokenCache.php) is exercised the same way a real UNIQUE constraint
 * would exercise it. Reset between tests with reset_test_token_cache_store().
 *
 * Any other table (e.g. ProviderConfigStore's) isn't backed here — none of
 * the Graph-focused test files touch it.
 *
 * Require this file ONCE per test process before requiring any Tangerinelive
 * lib class — every consuming test file guards its require with
 * require_once, so it's safe to require from multiple test files.
 */

if (!defined('IN_TANGERINE365')) {
    define('IN_TANGERINE365', true);
}

if (!isset($GLOBALS['__test_token_cache_store'])) {
    $GLOBALS['__test_token_cache_store'] = [];
}

if (!function_exists('reset_test_token_cache_store')) {
    function reset_test_token_cache_store(): void
    {
        $GLOBALS['__test_token_cache_store'] = [];
    }
}

if (!function_exists('sql_query')) {
    /**
     * @return array{rows: array<int, array<string, string>>}|false
     */
    function sql_query($query, $conn = false)
    {
        $table = 'learning_tangerinelive_graph_token_cache';
        if (strpos($query, $table) === false) {
            return false;
        }

        if (preg_match("/WHERE cache_key = '([^']*)'/", $query, $m) !== 1) {
            return false;
        }
        $key = $m[1];

        if (strpos($query, 'SELECT') === 0) {
            if (!isset($GLOBALS['__test_token_cache_store'][$key])) {
                return ['rows' => []];
            }

            return ['rows' => [$GLOBALS['__test_token_cache_store'][$key]]];
        }

        if (strpos($query, 'INSERT INTO') === 0) {
            if (isset($GLOBALS['__test_token_cache_store'][$key])) {
                return false; // simulates a UNIQUE(cache_key) constraint violation
            }
            preg_match("/VALUES \('[^']*', '([^']*)', '([^']*)'\)/", $query, $vm);
            $GLOBALS['__test_token_cache_store'][$key] = [
                'access_token' => $vm[1] ?? '',
                'expires_at' => $vm[2] ?? '',
            ];

            return ['rows' => []];
        }

        if (strpos($query, 'UPDATE') === 0) {
            preg_match("/access_token = '([^']*)', expires_at = '([^']*)'/", $query, $vm);
            $GLOBALS['__test_token_cache_store'][$key] = [
                'access_token' => $vm[1] ?? '',
                'expires_at' => $vm[2] ?? '',
            ];

            return ['rows' => []];
        }

        if (strpos($query, 'DELETE FROM') === 0) {
            unset($GLOBALS['__test_token_cache_store'][$key]);

            return ['rows' => []];
        }

        return false;
    }
}

if (!function_exists('sql_fetch_assoc')) {
    function sql_fetch_assoc($result)
    {
        if (!is_array($result) || empty($result['rows'])) {
            return false;
        }

        return array_shift($result['rows']);
    }
}

if (!function_exists('sanitizeData')) {
    function sanitizeData($str)
    {
        return $str;
    }
}

if (!class_exists('ApplicationLogger')) {
    class ApplicationLogger
    {
        /** @var array<int, array{message: string, context: array}> */
        public static $calls = [];

        public static function logError(string $message, array $context = []): bool
        {
            self::$calls[] = ['message' => $message, 'context' => $context];

            return true;
        }

        public static function resetCalls(): void
        {
            self::$calls = [];
        }
    }
}
