<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Services\RewardImageStorage;

/** Reward images: the badge pipeline with a 3 MiB cap, a private folder and no public URL. */
final class RewardImageStorageTest extends TestCase
{
    private string $root;
    private string $tmp;

    protected function setUp(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is needed to build the test images.');
        }
        $base = sys_get_temp_dir() . '/gmf-rw-' . bin2hex(random_bytes(4));
        $this->root = $base . '/private';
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

    private function storage(?int $tenant = 7): RewardImageStorage
    {
        return new RewardImageStorage($this->root, $tenant, static fn(string $p): bool => true);
    }

    private static function image(string $type = 'png', int $w = 64, int $h = 64): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, imagecolorallocate($im, 200, 90, 30));
        ob_start();
        match ($type) {
            'png' => imagepng($im), 'jpeg' => imagejpeg($im), 'webp' => imagewebp($im), 'gif' => imagegif($im),
        };
        return (string)ob_get_clean();
    }

    private function upload(string $name, string $bytes): array
    {
        $path = $this->tmp . '/php' . bin2hex(random_bytes(6));
        file_put_contents($path, $bytes);
        return ['name' => $name, 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bytes)];
    }

    public function testStoresPrivatelyUnderAGeneratedNameWithDenyFilesAndNoPublicUrl(): void
    {
        $s = $this->storage(7);
        $path = $s->store($this->upload('gift photo.PNG', self::image()), 12);
        $this->assertMatchesRegularExpression('#^/rewards/t7/reward-12-[0-9a-f]{16}\.png$#', $path);
        $this->assertFileExists($this->root . $path);
        $this->assertStringNotContainsString('gift', $path, 'the client name is never used');
        foreach (['.htaccess', 'web.config', 'index.html'] as $deny) {
            $this->assertFileExists($this->root . '/rewards/' . $deny);
        }
        $this->assertStringContainsString('Require all denied', (string)file_get_contents($this->root . '/rewards/.htaccess'));
        $this->assertNull($s->url($path, '/files'), 'a reward image is never addressed by a public URL');
        $this->assertSame($this->root . $path, $s->file($path));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', (string)$s->hash($path));
        $this->assertNull($this->storage(8)->file($path), 'another tenant cannot resolve it');
        $this->assertNull($s->file('/rewards/t7/../../etc/passwd'));
    }

    public function testTheLimitIsThreeMebibytesAndErrorsAreOnTheImageField(): void
    {
        $this->assertSame(3 * 1048576, RewardImageStorage::MAX_BYTES);
        $big = $this->upload('big.png', self::image('png') . str_repeat("\0", RewardImageStorage::MAX_BYTES));
        try {
            $this->storage()->validate($big);
            $this->fail('an image over the limit is refused');
        } catch (CatalogException $e) {
            $this->assertSame(['image'], array_keys($e->fields()));
            $this->assertStringContainsString('3 MB', $e->getMessage());
        }
        $this->assertNotEmpty($this->storage()->validate($this->upload('ok.png', self::image('png', 640, 480))), 'a normal photo passes');
    }

    /** @dataProvider hostile */
    public function testHostileUploadsAreRefusedAndNothingIsWritten(string $name, string $bytes): void
    {
        try {
            $this->storage()->store($this->upload($name, $bytes), 1);
            $this->fail('refused');
        } catch (CatalogException $e) {
            $this->assertArrayHasKey('image', $e->fields());
        }
        $this->assertSame([], glob($this->root . '/rewards/*/*') ?: []);
    }

    public static function hostile(): array
    {
        $png = self::image('png');
        return [
            'php renamed png' => ['shell.png', "<?php system(\$_GET['c']); ?>"],
            'double extension' => ['x.php.png', $png],
            'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'gif' => ['a.gif', self::image('gif')],
            'png with script payload' => ['p.png', $png . '<script>alert(1)</script>'],
            'extension mismatch' => ['photo.jpg', $png],
            'not an image' => ['doc.png', str_repeat('hello ', 50)],
            'tiny' => ['t.png', self::image('png', 4, 4)],
        ];
    }

    public function testReplaceAndRemoveOnlyTouchThisTenantsFiles(): void
    {
        $s = $this->storage(7);
        $path = $s->store($this->upload('a.png', self::image()), 1);
        $this->storage(8)->remove($path);
        $this->assertFileExists($this->root . $path, 'another tenant cannot delete it');
        $s->remove($path);
        $this->assertFileDoesNotExist($this->root . $path);
    }
}
