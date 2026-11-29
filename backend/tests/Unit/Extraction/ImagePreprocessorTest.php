<?php

declare(strict_types=1);

namespace ReceiptLens\Tests\Unit\Extraction;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReceiptLens\Extraction\Exception\ImagePreprocessingException;
use ReceiptLens\Extraction\ImagePreprocessor;

/**
 * Le immagini vengono generate al volo: nessun file di ricevuta reale nel repository.
 */
final class ImagePreprocessorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/rlens_test_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function backends(): iterable
    {
        yield 'gd' => [ImagePreprocessor::BACKEND_GD];
        if (extension_loaded('imagick')) {
            yield 'imagick' => [ImagePreprocessor::BACKEND_IMAGICK];
        }
    }

    private function createPng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 10, 10, 50, 50, (int) imagecolorallocate($image, 0, 0, 0));
        $path = $this->dir . '/input.png';
        imagepng($image, $path);

        return $path;
    }

    #[DataProvider('backends')]
    public function testResizesToMaxSideAndConvertsToJpeg(string $backend): void
    {
        $result = (new ImagePreprocessor(400, $backend))->process($this->createPng(1000, 2000));

        self::assertSame(200, $result->width);
        self::assertSame(400, $result->height);
        self::assertSame('image/png', $result->sourceMimeType);
        self::assertSame($backend, $result->backend);
        self::assertStringStartsWith("\xFF\xD8\xFF", $result->jpegBytes);
    }

    #[DataProvider('backends')]
    public function testDoesNotUpscaleAndFlattensTransparencyOnWhite(string $backend): void
    {
        $result = (new ImagePreprocessor(1600, $backend))->process($this->createPng(300, 200));

        self::assertSame([300, 200], [$result->width, $result->height]);
        $decoded = imagecreatefromstring($result->jpegBytes);
        self::assertNotFalse($decoded);
        $rgb = imagecolorsforindex($decoded, (int) imagecolorat($decoded, 200, 150));
        self::assertGreaterThan(245, $rgb['red'], 'lo sfondo trasparente deve diventare bianco');
    }

    #[DataProvider('backends')]
    public function testLeavesNoTemporaryFiles(string $backend): void
    {
        $before = glob(sys_get_temp_dir() . '/rlens_*') ?: [];
        (new ImagePreprocessor(400, $backend))->process($this->createPng(800, 600));
        $after = glob(sys_get_temp_dir() . '/rlens_*') ?: [];

        self::assertSame($before, $after);
    }

    public function testRejectsUnsupportedFormat(): void
    {
        $path = $this->dir . '/note.txt';
        file_put_contents($path, 'non sono un\'immagine');

        $this->expectException(ImagePreprocessingException::class);
        (new ImagePreprocessor())->process($path);
    }

    public function testRejectsMissingFile(): void
    {
        $this->expectException(ImagePreprocessingException::class);
        (new ImagePreprocessor())->process($this->dir . '/inesistente.jpg');
    }

    public function testCleansUpTemporaryFilesOnFailure(): void
    {
        $path = $this->dir . '/rotto.pdf';
        file_put_contents($path, "%PDF-1.4\nnon valido");
        $before = glob(sys_get_temp_dir() . '/rlens_*') ?: [];

        try {
            (new ImagePreprocessor())->process($path);
            self::fail('Eccezione attesa');
        } catch (ImagePreprocessingException) {
            self::assertSame($before, glob(sys_get_temp_dir() . '/rlens_*') ?: []);
        }
    }
}
