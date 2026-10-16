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
}
