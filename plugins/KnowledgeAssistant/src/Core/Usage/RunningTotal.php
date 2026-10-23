<?php

namespace Plugin\KnowledgeAssistant\Core\Usage;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * A running total of tokens in one row per key (a site and month, a learner and day), so that asking "how much has been used?" reads one row
 * however many AI calls were made. The detail rows stay in aicore_usage; these only make the limit checks quick.
 */
class RunningTotal extends SqlRepository
{
    /** @var string a table with the key columns and a tokens column */
    private $table;
    /** @var string[] the key columns, in order */
    private $columns;

    public function __construct(string $table, array $columns)
    {
        $this->table = $table;
        $this->columns = $columns;
    }

    public function get(array $key): ?int
    {
        $row = $this->row('SELECT tokens FROM ' . $this->table . ' WHERE ' . $this->where($key));

        return $row === null ? null : (int)$row['tokens'];
    }

    /** adds to the total of this key, making the row when it is the first; safe when two calls arrive at the same moment */
    public function add(array $key, int $tokens): void
    {
        $values = [];
        foreach ($this->columns as $column) {
            $values[] = $this->literal($key[$column]);
        }
        $names = implode(', ', $this->columns);
        if (getDatabaseDriver() === 'mssql') {
            $on = [];
            foreach ($this->columns as $i => $column) {
                $on[] = 't.' . $column . ' = s.' . $column;
            }
            sql_query('MERGE ' . $this->table . ' WITH (HOLDLOCK) AS t USING (VALUES (' . implode(', ', $values) . ')) AS s (' . $names . ') ON ' . implode(' AND ', $on)
                . ' WHEN MATCHED THEN UPDATE SET tokens = t.tokens + ' . $tokens
                . ' WHEN NOT MATCHED THEN INSERT (' . $names . ', tokens) VALUES (' . implode(', ', $values) . ', ' . $tokens . ');');

            return;
        }
        sql_query('INSERT INTO ' . $this->table . ' (' . $names . ', tokens) VALUES (' . implode(', ', $values) . ', ' . $tokens . ') ON DUPLICATE KEY UPDATE tokens = tokens + ' . $tokens);
    }

    /** makes the row with a starting total unless it exists (used to count what was recorded before the totals existed) */
    public function start(array $key, int $tokens): void
    {
        if ($this->get($key) !== null) {
            return;
        }
        $values = [];
        foreach ($this->columns as $column) {
            $values[] = $this->literal($key[$column]);
        }
        $names = implode(', ', $this->columns);
        if (getDatabaseDriver() === 'mssql') {
            sql_query('IF NOT EXISTS (SELECT 1 FROM ' . $this->table . ' WHERE ' . $this->where($key) . ') INSERT INTO ' . $this->table . ' (' . $names . ', tokens) VALUES (' . implode(', ', $values) . ', ' . $tokens . ')');

            return;
        }
        sql_query('INSERT IGNORE INTO ' . $this->table . ' (' . $names . ', tokens) VALUES (' . implode(', ', $values) . ', ' . $tokens . ')');
    }

    private function where(array $key): string
    {
        $parts = [];
        foreach ($this->columns as $column) {
            $parts[] = $column . ' = ' . $this->literal($key[$column]);
        }

        return implode(' AND ', $parts);
    }

    private function literal($value): string
    {
        return is_int($value) ? (string)$value : $this->q((string)$value);
    }
}
