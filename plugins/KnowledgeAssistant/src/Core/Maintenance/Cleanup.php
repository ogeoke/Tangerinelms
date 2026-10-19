<?php

namespace Plugin\KnowledgeAssistant\Core\Maintenance;

use Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget;
use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\KnowledgeAssistant\Core\Unanswered\UnansweredStore;

/**
 * The scheduled cleanup of what the AI plugins keep (run once a day by the LMS scheduler, "AI Maintenance Task"): what is kept for a number of days is
 * deleted when the days are over even if nobody uses the assistant any more, and the counters that only matter for a day or a month are tidied.
 * It deletes by age only and keeps nothing of what it deletes. A step that fails does not stop the others; its message is in the result.
 *
 * An AI plugin that keeps data has its own Plugin\<Name>\Maintenance\Cleanup class (a Cleanable); the ones of the plugins that are active are run after this
 * plugin's own, found by their folder, so this plugin names none of them.
 */
class Cleanup extends SqlRepository implements Cleanable
{
    private const CHUNK = 20000;

    /** @var callable|null tells whether a plugin is active (the plugin manager's answer; a test gives its own) */
    private $isActive;

    public function __construct(?callable $isActive = null)
    {
        $this->isActive = $isActive;
    }

    /**
     * @return array [steps => [name => how many], problems => [name => message]]
     */
    public function run(): array
    {
        $steps = [];
        $problems = [];
        $own = [
            'unanswered_questions' => function (): int { return (new UnansweredStore())->purgeAll(); },
            'learner_day_totals' => function (): int { return LearnerBudget::forgetBefore(2); },
            'rate_limit_windows' => function (): int { return $this->rateWindows(); },
            'usage_detail' => function (): int { return $this->usageDetail(); },
        ];
        foreach ($own as $name => $step) {
            $this->attempt($name, $step, $steps, $problems);
        }
        foreach ($this->plugins() as $plugin) {
            // a plugin that is not active (or whose answer cannot be had) is left alone; what it deletes is in its own result
            $this->attempt($plugin, function () use ($plugin) {
                $class = $this->classOf($plugin);

                return $this->active($plugin) && is_subclass_of($class, Cleanable::class) ? (new $class())->run() : null;
            }, $steps, $problems);
        }

        return ['steps' => $steps, 'problems' => $problems];
    }

    /** a one-line account for the scheduler log: counts only */
    public static function summary(array $result): string
    {
        $parts = [];
        foreach ($result['steps'] as $name => $done) {
            $parts[] = $name . ': ' . (is_array($done) ? implode(', ', array_map(static function ($k, $v) { return $k . ' ' . $v; }, array_keys($done), $done)) : $done);
        }
        foreach ($result['problems'] as $name => $message) {
            $parts[] = $name . ' FAILED: ' . $message;
        }

        return implode('; ', $parts) ?: 'nothing to do';
    }

    /** @param callable $step returns a count, an array of counts, or null when there was nothing to run */
    private function attempt(string $name, callable $step, array &$steps, array &$problems): void
    {
        try {
            $done = $step();
            if ($done !== null) {
                $steps[$name] = $done;
            }
        } catch (\Throwable $e) {
            $problems[$name] = mb_substr($e->getMessage(), 0, 160);
        }
    }

    private function active(string $plugin): bool
    {
        if ($this->isActive !== null) {
            return (bool)($this->isActive)($plugin);
        }
        if (!class_exists('PluginManager') || !\PluginManager::is_plugin_active($plugin)) {
            return false;
        }
        $file = _plugins_ . '/' . $plugin . '/Plugin.php';
        if (is_file($file)) {
            require_once $file;
        }

        return class_exists($this->classOf($plugin));
    }

    /** @return string[] the plugins that have a cleanup, by folder name */
    private function plugins(): array
    {
        $names = [];
        foreach (glob(_plugins_ . '/*/src/Maintenance/Cleanup.php') ?: [] as $file) {
            $name = basename(dirname($file, 3));
            $names[] = $name;
        }
        sort($names);

        return $names;
    }

    private function classOf(string $plugin): string
    {
        return 'Plugin\\' . $plugin . '\\Maintenance\\Cleanup';
    }

    /** the one-minute, one-hour and one-day windows of the learner limits are over after a day */
    private function rateWindows(): int
    {
        sql_query('DELETE FROM aicore_rate_limits WHERE window_started_at < ' . $this->q(date('Y-m-d H:i:s', time() - 2 * 86400)));

        return (int)sql_affected_rows();
    }

    /**
     * What each AI call cost, call by call, is only wanted for a while (knowledgeassistant_usage_keep_months, 13 by default: a year and a month, so the same month of last year
     * can be compared; 0 = keep for ever). The monthly totals the allowance uses are kept, they are one row a month.
     */
    private function usageDetail(): int
    {
        $months = Settings::int('usage_keep_months', 13, 0, 120);
        if ($months <= 0) {
            return 0;
        }
        $cut = date('Y-m-01 00:00:00', strtotime('-' . $months . ' months'));

        return $this->deleteInChunks('aicore_usage', 'created_at < ' . $this->q($cut));
    }

    /** a very large table is deleted from in pieces, so the database is not held up by one huge statement */
    private function deleteInChunks(string $table, string $where, int $maxRounds = 200): int
    {
        $total = 0;
        $mssql = function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql';
        for ($i = 0; $i < $maxRounds; $i++) {
            sql_query($mssql ? 'DELETE TOP (' . self::CHUNK . ') FROM ' . $table . ' WHERE ' . $where : 'DELETE FROM ' . $table . ' WHERE ' . $where . ' LIMIT ' . self::CHUNK);
            $n = (int)sql_affected_rows();
            $total += $n;
            if ($n < self::CHUNK) {
                break;
            }
        }

        return $total;
    }
}
