<?php

namespace Plugin\Gamification\OpenBadges;

/**
 * "Baking" (Open Badges 3.0, Badge Baking): the credential travels inside the badge image. For PNG it is an iTXt chunk
 * with the keyword "openbadgecredential", uncompressed, holding the credential - here the compact VC-JWT - placed
 * right after IHDR. A PNG that already carries one gets it replaced, never a second one.
 */
final class PngBaker
{
    public const KEYWORD = 'openbadgecredential';
    private const SIGNATURE = "\x89PNG\r\n\x1a\n";

    public static function bake(string $png, string $credential): string
    {
        $chunks = self::chunks($png);
        $out = self::SIGNATURE;
        foreach ($chunks as [$type, $data]) {
            if ($type === 'iTXt' && strpos($data, self::KEYWORD . "\0") === 0) {
                continue; // an earlier credential: replaced below
            }
            $out .= self::chunk($type, $data);
            if ($type === 'IHDR') {
                // keyword, NUL, compression flag 0, method 0, empty language tag NUL, empty translated keyword NUL, text
                $out .= self::chunk('iTXt', self::KEYWORD . "\0\0\0\0\0" . $credential);
            }
        }
        return $out;
    }

    /** The credential baked into a PNG, or null. */
    public static function extract(string $png): ?string
    {
        foreach (self::chunks($png) as [$type, $data]) {
            if ($type === 'iTXt' && strpos($data, self::KEYWORD . "\0") === 0) {
                return substr($data, strlen(self::KEYWORD) + 5);
            }
        }
        return null;
    }

    /** @return list<array{0: string, 1: string}> */
    private static function chunks(string $png): array
    {
        if (strncmp($png, self::SIGNATURE, 8) !== 0) {
            throw new \InvalidArgumentException('Not a PNG image.');
        }
        $chunks = [];
        $pos = 8;
        $len = strlen($png);
        while ($pos + 12 <= $len) {
            $size = unpack('N', substr($png, $pos, 4))[1];
            $type = substr($png, $pos + 4, 4);
            if ($pos + 12 + $size > $len) {
                throw new \InvalidArgumentException('Truncated PNG image.');
            }
            $chunks[] = [$type, substr($png, $pos + 8, $size)];
            $pos += 12 + $size;
            if ($type === 'IEND') {
                break;
            }
        }
        return $chunks;
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
