<?php

namespace Plugin\Gamification\Reports;

/**
 * An export's row membership and order, packed (M8a's approach): one entry
 * per row - an optional one-byte kind and a 64-bit id - so 100,000 rows take
 * about 1 MB. Read back in chunks.
 */
final class KeySnapshot
{
    private string $packed = '';
    private int $entry;
    /** @var array<string, int> */
    private array $kinds;

    /** @param list<string> $kinds row kinds (empty = ids only) */
    public function __construct(array $kinds = [])
    {
        $this->kinds = array_flip(array_values($kinds));
        $this->entry = $kinds === [] ? 8 : 9;
    }

    public function add(int $id, string $kind = ''): void
    {
        $this->packed .= $this->kinds === [] ? pack('J', $id) : pack('CJ', $this->kinds[$kind], $id);
    }

    public function size(): int
    {
        return intdiv(strlen($this->packed), $this->entry);
    }

    /**
     * Entries [$offset, $offset + $count).
     *
     * @return list<array{0: string, 1: int}> [kind ('' without kinds), id]
     */
    public function slice(int $offset, int $count): array
    {
        $names = array_flip($this->kinds);
        $out = [];
        foreach (str_split(substr($this->packed, $offset * $this->entry, $count * $this->entry), $this->entry) ?: [] as $raw) {
            if (strlen($raw) !== $this->entry) {
                continue;
            }
            if ($this->kinds === []) {
                $out[] = ['', unpack('Jid', $raw)['id']];
            } else {
                $e = unpack('Ck/Jid', $raw);
                $out[] = [$names[$e['k']], $e['id']];
            }
        }
        return $out;
    }
}
