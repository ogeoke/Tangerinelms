<?php

namespace Plugin\Gamification\Install;

/** Outcome of SchemaInstaller::install(). */
final class InstallReport
{
    public const PREFLIGHT = 'preflight';
    public const STATEMENT = 'statement';
    public const VERIFY = 'verify';
    public const DONE = 'done';

    public bool $ok;
    /** Where it stopped: preflight (nothing executed), statement, verify, or done. */
    public string $stage;
    /** @var string[] */
    public array $problems;
    /** Statements executed successfully. */
    public int $executed;

    private function __construct(bool $ok, string $stage, array $problems, int $executed)
    {
        $this->ok = $ok;
        $this->stage = $stage;
        $this->problems = $problems;
        $this->executed = $executed;
    }

    public static function succeeded(int $executed): self
    {
        return new self(true, self::DONE, [], $executed);
    }

    public static function failed(string $stage, array $problems, int $executed = 0): self
    {
        return new self(false, $stage, array_values($problems), $executed);
    }

    /** @return string[] messages for the Plugin Manager / logs */
    public function messages(): array
    {
        if ($this->ok) {
            return [];
        }
        $head = [
            self::PREFLIGHT => 'Gamification was not installed: the database already contains learning_gamification_* tables that are not a version of this plugin\'s schema. Nothing was changed.',
            self::STATEMENT => 'Gamification installation stopped at the first failing statement (' . $this->executed . ' statements had run).',
            self::VERIFY => 'Gamification installation finished but the schema is incomplete.',
        ][$this->stage];
        $tail = 'See Docs/gamification-plan.md, "Installation, upgrade and recovery", or run: php plugins/Gamification/tools/schema.php check';
        return array_merge([$head], $this->stage === self::PREFLIGHT ? self::perTable($this->problems) : $this->problems, [$tail]);
    }

    /**
     * One line per table ("<table>: id is BIGINT UNSIGNED, expected INT
     * (signed); missing columns: a, b") - the full list stays in $problems.
     *
     * @return string[]
     */
    private static function perTable(array $problems): array
    {
        $tables = [];
        foreach ($problems as $problem) {
            if (!preg_match('/^(\w+): (.*)$/', $problem, $m)) {
                $tables[$problem] = [];
                continue;
            }
            [, $table, $what] = $m;
            if (preg_match('/^column (\w+) is missing/', $what, $c)) {
                $tables[$table]['missing'][] = $c[1];
            } else {
                $tables[$table]['other'][] = rtrim($what, '.');
            }
        }
        $out = [];
        foreach ($tables as $table => $parts) {
            if ($parts === []) {
                $out[] = $table;
                continue;
            }
            $bits = $parts['other'] ?? [];
            if (!empty($parts['missing'])) {
                $bits[] = 'missing columns: ' . implode(', ', $parts['missing']);
            }
            $out[] = $table . ': ' . implode('; ', $bits) . '.';
        }
        return $out;
    }
}
