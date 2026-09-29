<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Services\BadgeArtworkStorage;

/**
 * Badge artwork uploads: every accepted type round-trips and is re-encoded;
 * every hostile upload is refused before anything is written.
 */
final class BadgeArtworkStorageTest extends TestCase
{
    private string $root;
    private string $tmp;

    protected function setUp(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is needed to build the test images.');
        }
        $base = sys_get_temp_dir() . '/gmf-art-' . bin2hex(random_bytes(4));
        $this->root = $base . '/files';
        $this->tmp = $base . '/tmp';
        mkdir($this->root, 0777, true);
        mkdir($this->tmp, 0777, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            exec('rm -rf ' . escapeshellarg(dirname($this->root)));
        }
    }

    private function storage(?int $tenant = 7, bool $uploaded = true): BadgeArtworkStorage
    {
        return new BadgeArtworkStorage($this->root, $tenant, static fn(string $path): bool => $uploaded);
    }

    /** A real image of the given type as bytes. */
    private static function image(string $type, int $w = 64, int $h = 64): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, imagecolorallocate($im, 30, 120, 200));
        ob_start();
        match ($type) {
            'png' => imagepng($im),
            'jpeg' => imagejpeg($im),
            'webp' => imagewebp($im),
            'gif' => imagegif($im),
            'bmp' => imagebmp($im),
        };
        return (string)ob_get_clean();
    }

    /** A $_FILES entry for $bytes uploaded under $name. */
    private function upload(string $name, string $bytes, int $error = UPLOAD_ERR_OK): array
    {
        $path = $this->tmp . '/php' . bin2hex(random_bytes(6));
        file_put_contents($path, $bytes);
        return ['name' => $name, 'type' => 'image/png', 'tmp_name' => $path, 'error' => $error, 'size' => strlen($bytes)];
    }

    private function storedFiles(): array
    {
        $dir = $this->root . BadgeArtworkStorage::DIRECTORY;
        return is_dir($dir) ? array_values(array_filter(glob($dir . '/*/*'), static fn($f) => !str_ends_with($f, 'index.html'))) : [];
    }

    // ------------------------------------------------------------------ accepted

    public static function acceptedImages(): array
    {
        return [
            'png' => ['trophy-art.png', 'png', 'png', 'image/png'],
            'jpeg (.jpg)' => ['Badge Photo.JPG', 'jpeg', 'jpg', 'image/jpeg'],
            'jpeg (.jpeg)' => ['medal.jpeg', 'jpeg', 'jpg', 'image/jpeg'],
            'webp' => ['star.webp', 'webp', 'webp', 'image/webp'],
        ];
    }

    #[DataProvider('acceptedImages')]
    public function testValidImagesAreStoredUnderAGeneratedNameAndReencoded(string $name, string $type, string $ext, string $mime): void
    {
        $path = $this->storage(7)->store($this->upload($name, self::image($type)), 42);
        $this->assertMatchesRegularExpression('#^/appLms/gamification/badges/t7/badge-42-[0-9a-f]{16}\.' . $ext . '$#', $path);
        $file = $this->root . $path;
        $this->assertFileExists($file);
        $this->assertSame($mime, (new \finfo(FILEINFO_MIME_TYPE))->file($file));
        $this->assertStringNotContainsString(pathinfo($name, PATHINFO_FILENAME), $path, 'the client name is never used');
        $this->assertFileExists($this->root . BadgeArtworkStorage::DIRECTORY . '/t7/index.html', 'no directory listing');
        $this->assertSame('/files' . $path, $this->storage(7)->url($path, '/files'));
    }

    public function testTenantsGetSeparateFoldersAndCannotTouchEachOthersFiles(): void
    {
        $a = $this->storage(7)->store($this->upload('a.png', self::image('png')), 1);
        $e = $this->storage(null)->store($this->upload('e.png', self::image('png')), 1);
        $this->assertStringStartsWith('/appLms/gamification/badges/main/', $e);
        $this->assertNull($this->storage(8)->url($a, '/files'), 'another tenant\'s path is not served');
        $this->storage(8)->remove($a);
        $this->storage(null)->remove($a);
        $this->assertFileExists($this->root . $a, 'another tenant cannot delete it');
        $this->storage(7)->remove($a);
        $this->assertFileDoesNotExist($this->root . $a);
    }

    public function testUrlFallsBackForMissingOrForeignPaths(): void
    {
        $s = $this->storage(7);
        foreach ([null, '/appLms/gamification/badges/t7/badge-1-0123456789abcdef.png', '/../../config.php', '/appLms/gamification/badges/t7/../../../../config.php', 'https://evil.example/x.png', '/appLms/gamification/badges/t7/badge-1-0123456789abcdef.php'] as $path) {
            $this->assertNull($s->url($path, '/files'), (string)$path);
        }
        $s->remove('/../../config.php');
        $this->addToAssertionCount(1);
    }

    public function testEmbeddedPayloadIsDroppedByReencoding(): void
    {
        // Metadata-style payload inside a PNG chunk: a tEXt chunk with a harmless marker.
        $png = self::image('png');
        $chunk = 'tEXtComment' . "\0" . 'gmf-payload-marker';
        $withChunk = substr($png, 0, 33) . pack('N', strlen($chunk) - 4) . $chunk . pack('N', crc32($chunk)) . substr($png, 33);
        $path = $this->storage()->store($this->upload('meta.png', $withChunk), 3);
        $this->assertStringNotContainsString('gmf-payload-marker', (string)file_get_contents($this->root . $path));
    }

    // ------------------------------------------------------------------ refused

    public static function hostileUploads(): array
    {
        $php = "<?php system(\$_GET['c']); ?>";
        $html = '<html><body><script>alert(document.cookie)</script></body></html>';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="10" height="10"/></svg>';
        return [
            'PHP renamed to .png' => ['shell.png', fn() => $php],
            'HTML renamed to .jpg' => ['page.jpg', fn() => $html],
            'SVG renamed to .png' => ['vector.png', fn() => $svg],
            'SVG as .svg' => ['vector.svg', fn() => $svg],
            'GIF (unsupported)' => ['anim.gif', fn() => self::image('gif')],
            'BMP renamed to .png' => ['bitmap.png', fn() => self::image('bmp')],
            'PHP file' => ['shell.php', fn() => $php],
            'double extension .php.png' => ['shell.php.png', fn() => self::image('png')],
            'double extension .html.jpg' => ['x.html.jpg', fn() => self::image('jpeg')],
            'double extension .phtml.webp' => ['x.phtml.webp', fn() => self::image('webp')],
            'no extension' => ['badge', fn() => self::image('png')],
            'traversal ../' => ['../../config.png', fn() => self::image('png')],
            'traversal backslash' => ['..\\..\\x.png', fn() => self::image('png')],
            'folder in name' => ['uploads/x.png', fn() => self::image('png')],
            'NUL byte' => ["x.php\0.png", fn() => self::image('png')],
            'JPEG named .png' => ['mismatch.png', fn() => self::image('jpeg')],
            'PNG named .webp' => ['mismatch.webp', fn() => self::image('png')],
            'malformed PNG' => ['broken.png', fn() => "\x89PNG\r\n\x1a\n" . str_repeat("\0garbage", 40)],
            'truncated JPEG' => ['half.jpg', fn() => substr(self::image('jpeg'), 0, 20)],
            'PNG + appended PHP (polyglot)' => ['poly.png', fn() => self::image('png') . $php],
            'JPEG + appended script' => ['poly.jpg', fn() => self::image('jpeg') . '<script>alert(1)</script>'],
            'oversized (> 1 MB)' => ['big.png', fn() => self::image('png') . str_repeat("\0", BadgeArtworkStorage::MAX_BYTES)],
            'too small (8 px)' => ['tiny.png', fn() => self::image('png', 8, 8)],
            'too wide (3000 px)' => ['wide.png', fn() => self::image('png', 3000, 20)],
            'empty file' => ['empty.png', fn() => ''],
        ];
    }

    #[DataProvider('hostileUploads')]
    public function testHostileUploadsAreRefusedAndNothingIsWritten(string $name, \Closure $bytes): void
    {
        try {
            $this->storage()->store($this->upload($name, $bytes()), 5);
            $this->fail('accepted ' . $name);
        } catch (CatalogException $e) {
            $this->assertSame(CatalogException::INVALID, $e->status());
            $this->assertArrayHasKey('artwork', $e->fields());
        }
        $this->assertSame([], $this->storedFiles(), 'nothing stored');
    }

    public function testUploadErrorsAndNonUploadsAreRefused(): void
    {
        $cases = [
            [$this->upload('a.png', self::image('png'), UPLOAD_ERR_INI_SIZE), true, 'too large'],
            [$this->upload('a.png', self::image('png'), UPLOAD_ERR_FORM_SIZE), true, 'too large'],
            [$this->upload('a.png', self::image('png'), UPLOAD_ERR_PARTIAL), true, 'failed'],
            [$this->upload('a.png', self::image('png')), false, 'could not be read'],   // not an HTTP upload (e.g. a server path)
            [['name' => 'a.png', 'tmp_name' => ['x'], 'error' => [0]], true, 'could not be read'],
            [['name' => 'a.png', 'tmp_name' => '/etc/passwd', 'error' => 0], false, 'could not be read'],
            ['not-an-array', true, 'could not be read'],
        ];
        foreach ($cases as [$file, $uploaded, $expected]) {
            try {
                $this->storage(7, $uploaded)->store($file, 1);
                $this->fail('accepted');
            } catch (CatalogException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }
        $this->assertSame([], $this->storedFiles());
    }
}
