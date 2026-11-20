<?php

namespace Plugin\Gamification\Sharing;

use Plugin\Gamification\Services\BadgeArtworkStorage;

/**
 * The picture a shared badge link shows on LinkedIn, X, Facebook and WhatsApp: a 1200x630 PNG (the size they all
 * expect) with the badge's emblem - its artwork when it has one, else its icon on its rarity colour - "Badge earned",
 * the badge's name and the issuer. It never shows the learner: the post itself comes from them.
 *
 * Made once per link with GD and kept as a static file next to the badge artwork
 * (files/appLms/gamification/badges/<tenant>/share/<token>.png), so social sites fetch it like any image. Removed
 * when the learner stops sharing.
 */
final class BadgeShareImage
{
    private const WIDTH = 1200;
    private const HEIGHT = 630;
    /** the rarity tones (BadgeOptions) as RGB */
    private const TONES = [
        'green' => [22, 163, 74], 'blue' => [37, 99, 235], 'purple' => [124, 58, 237], 'orange' => [234, 88, 12],
        'amber' => [217, 119, 6], 'pink' => [219, 39, 119], 'cyan' => [8, 145, 178], 'red' => [220, 38, 38],
        'yellow' => [202, 138, 4], 'slate' => [100, 116, 139],
    ];

    private string $filesRoot;
    private string $tenantDir;
    private ?int $tenantId;

    public function __construct(string $filesRoot, ?int $tenantId)
    {
        $this->filesRoot = rtrim($filesRoot, '/');
        $this->tenantId = $tenantId;
        $this->tenantDir = $tenantId === null ? 'main' : 't' . $tenantId;
    }

    public static function forTenant(?int $tenantId): self
    {
        return new self(_files_, $tenantId);
    }

    /** The picture's path under the files folder (what its public URL ends with). */
    public function relativePath(string $token): string
    {
        return '/appLms/gamification/badges/' . $this->tenantDir . '/share/' . $token . '.png';
    }

    /**
     * Makes the picture for a link when it does not exist yet. False when GD or its fonts are missing; the page then
     * simply has no picture.
     *
     * @param array{token: string, badge: string, tone: string, icon: string, image_path: ?string} $view BadgeShareService::publicView()
     */
    public function ensure(array $view, string $issuer): bool
    {
        if (!preg_match(BadgeShareService::TOKEN_PATTERN, $view['token'])) {
            return false;
        }
        $file = $this->filesRoot . $this->relativePath($view['token']);
        if (is_file($file)) {
            return true;
        }
        $bold = _base_ . '/templates/standard/static/fonts/OpenSans-ExtraBold.ttf';
        $semibold = _base_ . '/templates/standard/static/fonts/OpenSans-Semibold.ttf';
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext') || !is_file($bold) || !is_file($semibold)) {
            return false;
        }

        $img = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imageantialias($img, true);
        [$r, $g, $b] = self::TONES[$view['tone']] ?? self::TONES['blue'];
        $tone = imagecolorallocate($img, $r, $g, $b);
        $tint = imagecolorallocate($img, (int)(255 - (255 - $r) * .12), (int)(255 - (255 - $g) * .12), (int)(255 - (255 - $b) * .12));
        $white = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 17, 24, 39);
        $soft = imagecolorallocate($img, 75, 85, 99);
        imagefilledrectangle($img, 0, 0, self::WIDTH, self::HEIGHT, $white);
        imagefilledrectangle($img, 0, 0, 470, self::HEIGHT, $tint);
        imagefilledrectangle($img, 0, self::HEIGHT - 14, self::WIDTH, self::HEIGHT, $tone);

        // the emblem: a ring in the badge's colour holding its artwork, or its icon in white
        $cx = 235;
        $cy = 300;
        imagefilledellipse($img, $cx, $cy, 330, 330, $tone);
        imagefilledellipse($img, $cx, $cy, 290, 290, $white);
        imagefilledellipse($img, $cx, $cy, 270, 270, $tone);
        if (!$this->pasteArtwork($img, $view['image_path'] ?? null, $cx, $cy, 200)) {
            $this->drawIcon($img, (string)($view['icon'] ?? ''), $cx, $cy, 170, $white);
        }

        // the text: what it is, the badge, who issued it
        $x = 540;
        imagettftext($img, 24, 0, $x, 170, $tone, $bold, 'BADGE EARNED');
        $y = 250;
        foreach (array_slice(self::wrap($view['badge'], $bold, 50, 600), 0, 3) as $line) {
            imagettftext($img, 50, 0, $x, $y, $ink, $bold, $line);
            $y += 70;
        }
        foreach (array_slice(self::wrap('Issued by ' . $issuer, $semibold, 26, 600), 0, 2) as $line) {
            imagettftext($img, 26, 0, $x, $y + 20, $soft, $semibold, $line);
            $y += 40;
        }

        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            imagedestroy($img);
            return false;
        }
        $ok = imagepng($img, $file, 6);
        imagedestroy($img);
        return $ok;
    }

    /**
     * The badge itself as a square 600x600 PNG - the emblem and its name - for Open Badges (the Achievement's image,
     * and the image a credential is baked into). Kept per badge and per look (name, colour, icon, artwork), so a changed
     * badge gets a new picture. Returns its path under the files folder, or null when GD or the fonts are missing.
     */
    public function ensureEmblem(int $badgeId, string $name, string $tone, string $icon, ?string $imagePath): ?string
    {
        $look = sha1($name . '|' . $tone . '|' . $icon . '|' . $imagePath);
        $relative = '/appLms/gamification/badges/' . $this->tenantDir . '/ob/badge-' . $badgeId . '-' . substr($look, 0, 10) . '.png';
        $file = $this->filesRoot . $relative;
        if (is_file($file)) {
            return $relative;
        }
        $bold = _base_ . '/templates/standard/static/fonts/OpenSans-ExtraBold.ttf';
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext') || !is_file($bold)) {
            return null;
        }
        $img = imagecreatetruecolor(600, 600);
        imageantialias($img, true);
        [$r, $g, $b] = self::TONES[$tone] ?? self::TONES['blue'];
        $color = imagecolorallocate($img, $r, $g, $b);
        $white = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 17, 24, 39);
        imagefilledrectangle($img, 0, 0, 600, 600, $white);
        imagefilledellipse($img, 300, 240, 360, 360, $color);
        imagefilledellipse($img, 300, 240, 316, 316, $white);
        imagefilledellipse($img, 300, 240, 294, 294, $color);
        if (!$this->pasteArtwork($img, $imagePath, 300, 240, 220)) {
            $this->drawIcon($img, $icon, 300, 240, 190, $white);
        }
        $y = 485;
        foreach (array_slice(self::wrap($name, $bold, 34, 540), 0, 2) as $line) {
            $box = imagettfbbox(34, 0, $bold, $line);
            imagettftext($img, 34, 0, (int)(300 - ($box[2] - $box[0]) / 2), $y, $ink, $bold, $line);
            $y += 48;
        }
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            imagedestroy($img);
            return null;
        }
        $ok = imagepng($img, $file, 6);
        imagedestroy($img);
        return $ok ? $relative : null;
    }

    public function remove(string $token): void
    {
        if (preg_match(BadgeShareService::TOKEN_PATTERN, $token)) {
            @unlink($this->filesRoot . $this->relativePath($token));
        }
    }

    /** Draws the badge's uploaded artwork (PNG or JPEG) centred in a $size square; false when there is none to draw. */
    private function pasteArtwork($img, ?string $path, int $cx, int $cy, int $size): bool
    {
        if ($path === null || !BadgeArtworkStorage::forTenant($this->tenantId)->owns($path)) {
            return false;
        }
        $file = $this->filesRoot . $path;
        $type = is_file($file) ? (@getimagesize($file)[2] ?? null) : null;
        $src = $type === IMAGETYPE_PNG ? @imagecreatefrompng($file) : ($type === IMAGETYPE_JPEG ? @imagecreatefromjpeg($file) : false);
        if (!$src) {
            return false;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = $size / max($w, $h, 1);
        $dw = (int)round($w * $scale);
        $dh = (int)round($h * $scale);
        imagecopyresampled($img, $src, $cx - intdiv($dw, 2), $cy - intdiv($dh, 2), 0, 0, $dw, $dh, $w, $h);
        imagedestroy($src);
        return true;
    }

    /** The badge's Lucide icon in white, or a star when the icon is unknown (or its shapes file is missing). */
    private function drawIcon($img, string $icon, int $cx, int $cy, int $size, int $white): void
    {
        if (!IconRenderer::draw($img, $icon, $cx, $cy, $size, [255, 255, 255])) {
            imagefilledpolygon($img, self::star($cx, $cy, (int)($size * .54), (int)($size * .22)), $white);
        }
    }

    /** The points of a five-pointed star, for imagefilledpolygon. */
    private static function star(int $cx, int $cy, int $outer, int $inner): array
    {
        $points = [];
        for ($i = 0; $i < 10; $i++) {
            $radius = $i % 2 === 0 ? $outer : $inner;
            $angle = -M_PI / 2 + $i * M_PI / 5;
            $points[] = (int)round($cx + $radius * cos($angle));
            $points[] = (int)round($cy + $radius * sin($angle));
        }
        return $points;
    }

    /** Words in lines no wider than $width pixels at this font and size. */
    private static function wrap(string $text, string $font, int $size, int $width): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            $box = imagettfbbox($size, 0, $font, $try);
            if ($line !== '' && $box[2] - $box[0] > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines;
    }
}
