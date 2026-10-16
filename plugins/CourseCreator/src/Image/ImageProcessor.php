<?php

namespace Plugin\CourseCreator\Image;

/**
 * Makes any picture that comes in (from the AI or uploaded by the author) into a plain JPEG of a sensible size. The file is read as a picture
 * and drawn again, so nothing else that a file can carry (embedded scripts, location data, other formats) survives. Only real PNG, JPEG and WebP
 * pictures are accepted: the file's name and the type the browser claims are not looked at.
 */
final class ImageProcessor
{
    public const MAX_INPUT_BYTES = 8000000;
    public const MAX_SIDE = 8000;
    public const MAX_PIXELS = 40000000;
    public const MIN_SIDE = 32;
    public const OUT_WIDTH = 1280;

    /**
     * @return array bytes (JPEG), width, height
     *
     * @throws \InvalidArgumentException with a message for the author
     */
    public static function normalize(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_INPUT_BYTES) {
            throw new \InvalidArgumentException('The picture must be a file of up to ' . (int)(self::MAX_INPUT_BYTES / 1000000) . ' MB.');
        }
        $info = @getimagesizefromstring($bytes);
        if (!is_array($info) || !in_array($info['mime'] ?? '', ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw new \InvalidArgumentException('Only PNG, JPEG or WebP pictures can be used.');
        }
        [$width, $height] = $info;
        if ($width < self::MIN_SIDE || $height < self::MIN_SIDE) {
            throw new \InvalidArgumentException('The picture is too small to use.');
        }
        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            throw new \InvalidArgumentException('The picture is too large to use. Use one of up to ' . self::MAX_SIDE . ' pixels on a side.');
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            throw new \RuntimeException('Pictures cannot be processed on this server (the PHP GD extension is missing).');
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new \InvalidArgumentException('That file could not be read as a picture.');
        }
        $newWidth = min($width, self::OUT_WIDTH);
        $newHeight = max(1, (int)round($height * $newWidth / $width));
        $target = imagecreatetruecolor($newWidth, $newHeight);
        // transparent parts become white, so the lesson page shows the picture the same on any background
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        ob_start();
        imagejpeg($target, null, 82);
        $jpeg = (string)ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);
        if ($jpeg === '') {
            throw new \RuntimeException('The picture could not be prepared.');
        }

        return ['bytes' => $jpeg, 'width' => $newWidth, 'height' => $newHeight];
    }

    /** places a TrueType font may be found (a font is used when there is one; otherwise the plain font built into the picture library, drawn larger) */
    private const FONTS = [
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf', '/usr/share/fonts/liberation/LiberationSans-Bold.ttf', '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
        '/Library/Fonts/Arial Bold.ttf', 'C:/Windows/Fonts/arialbd.ttf', 'C:/Windows/Fonts/arial.ttf',
    ];

    /** @var string|null a font file to use instead of looking for one (for tests; an empty string forces the built-in font) */
    public static $font = null;

    /**
     * Burns a label into the bottom right corner of a picture, on a dark strip so that it reads on any picture: "AI Generated" on every picture the AI
     * made, so that nobody takes it for a photograph. The label is part of the pixels, so it goes wherever the picture goes.
     *
     * @param string $jpeg a picture (as made by normalize())
     *
     * @return string the JPEG with the label
     */
    public static function watermark(string $jpeg, string $label = 'AI Generated'): string
    {
        $image = @imagecreatefromstring($jpeg);
        if ($image === false) {
            throw new \RuntimeException('The picture could not be marked.');
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $textHeight = max(14, (int)round($height * 0.045));
        $pad = (int)round($textHeight * 0.45);
        $margin = (int)round($textHeight * 0.5);
        $font = self::font();
        if ($font !== null) {
            $size = $textHeight * 0.72;
            $box = imagettfbbox($size, 0, $font, $label);
            $textWidth = (int)abs($box[2] - $box[0]);
            $realHeight = (int)abs($box[7] - $box[1]);
        } else {
            // the built-in font is 9 by 15 pixels: it is drawn small and made larger
            $textWidth = (int)round(strlen($label) * 9 * $textHeight / 15);
            $realHeight = $textHeight;
        }
        $boxW = $textWidth + 2 * $pad;
        $boxH = $realHeight + 2 * $pad;
        $x1 = max(0, $width - $margin - $boxW);
        $y1 = max(0, $height - $margin - $boxH);
        imagealphablending($image, true);
        imagefilledrectangle($image, $x1, $y1, min($width - 1, $x1 + $boxW), min($height - 1, $y1 + $boxH), imagecolorallocatealpha($image, 0, 0, 0, 38));
        $white = imagecolorallocate($image, 255, 255, 255);
        if ($font !== null) {
            imagettftext($image, $size, 0, $x1 + $pad, $y1 + $pad + $realHeight - (int)round($realHeight * 0.18), $white, $font, $label);
        } else {
            $small = imagecreatetruecolor(strlen($label) * 9, 15);
            imagefill($small, 0, 0, imagecolorallocate($small, 0, 0, 0));
            imagestring($small, 5, 0, 0, $label, imagecolorallocate($small, 255, 255, 255));
            // the white of the small drawing is the text: it is put on the picture where the drawing is not black
            $scaled = imagecreatetruecolor($textWidth, $textHeight);
            imagecopyresampled($scaled, $small, 0, 0, 0, 0, $textWidth, $textHeight, strlen($label) * 9, 15);
            for ($px = 0; $px < $textWidth; ++$px) {
                for ($py = 0; $py < $textHeight; ++$py) {
                    $strength = (imagecolorat($scaled, $px, $py) & 0xFF) / 255;
                    if ($strength > 0.25) {
                        imagesetpixel($image, $x1 + $pad + $px, $y1 + $pad + $py, imagecolorallocatealpha($image, 255, 255, 255, (int)round(127 * (1 - min(1, $strength * 1.2)))));
                    }
                }
            }
            imagedestroy($small);
            imagedestroy($scaled);
        }
        ob_start();
        imagejpeg($image, null, 85);
        $out = (string)ob_get_clean();
        imagedestroy($image);
        if ($out === '') {
            throw new \RuntimeException('The picture could not be marked.');
        }

        return $out;
    }

    private static function font(): ?string
    {
        if (!function_exists('imagettftext') || !function_exists('imagettfbbox')) {
            return null;
        }
        foreach (self::$font !== null ? [self::$font] : self::FONTS as $path) {
            if ($path !== '' && is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }
}
