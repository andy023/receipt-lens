<?php

declare(strict_types=1);

namespace ReceiptLens\Extraction;

use finfo;
use GdImage;
use Imagick;
use ImagickException;
use ImagickPixel;
use ReceiptLens\Extraction\Exception\ImagePreprocessingException;
use Throwable;

/**
 * Prepara un'immagine o un PDF per il modello vision:
 * orientamento EXIF, ridimensionamento (lato lungo massimo), conversione JPEG qualità 90.
 * Per i PDF usa la prima pagina a 200 DPI (Imagick, con fallback su pdftoppm).
 * Tutti i file temporanei vengono cancellati, anche in caso di errore.
 */
final class ImagePreprocessor
{
    public const BACKEND_IMAGICK = 'imagick';
    public const BACKEND_GD = 'gd';

    private const JPEG_QUALITY = 90;
    private const PDF_DPI = 200;

    private const IMAGE_MIME_TYPES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/x-ms-bmp', 'image/tiff',
        'image/heic', 'image/heif', 'image/avif',
    ];

    private readonly string $backend;

    /** @var list<string> */
    private array $tempFiles = [];

    /**
     * @param string $backend "auto" (Imagick se disponibile, altrimenti GD), "imagick" o "gd"
     */
    public function __construct(
        private readonly int $maxSide = 1600,
        string $backend = 'auto',
        private readonly string $pdftoppmBinary = 'pdftoppm',
    ) {
        if ($this->maxSide < 1) {
            throw new ImagePreprocessingException('Il lato massimo deve essere positivo');
        }

        $imagickAvailable = extension_loaded('imagick');
        $this->backend = match ($backend) {
            'auto' => $imagickAvailable ? self::BACKEND_IMAGICK : self::BACKEND_GD,
            self::BACKEND_IMAGICK => $imagickAvailable
                ? self::BACKEND_IMAGICK
                : throw new ImagePreprocessingException('Estensione imagick non disponibile'),
            self::BACKEND_GD => self::BACKEND_GD,
            default => throw new ImagePreprocessingException(sprintf('Backend immagini sconosciuto: "%s"', $backend)),
        };

        if ($this->backend === self::BACKEND_GD && !extension_loaded('gd')) {
            throw new ImagePreprocessingException('Né imagick né gd sono disponibili');
        }
    }

    public function backend(): string
    {
        return $this->backend;
    }

    public function process(string $filePath): PreprocessedImage
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new ImagePreprocessingException(sprintf('File non leggibile: %s', $filePath));
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($filePath) ?: 'application/octet-stream';

        try {
            if ($mime === 'application/pdf') {
                $source = $this->rasterizePdf($filePath);
            } elseif (in_array($mime, self::IMAGE_MIME_TYPES, true)) {
                $source = $filePath;
            } else {
                throw new ImagePreprocessingException(sprintf('Formato non supportato: %s', $mime));
            }

            [$bytes, $width, $height] = $this->backend === self::BACKEND_IMAGICK
                ? $this->processWithImagick($source)
                : $this->processWithGd($source);

            return new PreprocessedImage($bytes, $width, $height, $mime, $this->backend);
        } catch (ImagePreprocessingException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ImagePreprocessingException('Preprocessing fallito: ' . $e->getMessage(), 0, $e);
        } finally {
            $this->cleanup();
        }
    }

    /**
     * Restituisce il percorso di un PNG temporaneo con la prima pagina del PDF.
     */
    private function rasterizePdf(string $pdfPath): string
    {
        $imagickError = null;
        if (extension_loaded('imagick')) {
            try {
                return $this->rasterizePdfWithImagick($pdfPath);
            } catch (ImagickException $e) {
                // Spesso la policy di ImageMagick blocca i PDF: si ripiega su pdftoppm.
                $imagickError = $e->getMessage();
            }
        }

        try {
            return $this->rasterizePdfWithPdftoppm($pdfPath);
        } catch (ImagePreprocessingException $e) {
            $suffix = $imagickError !== null ? sprintf(' (Imagick: %s)', $imagickError) : '';
            throw new ImagePreprocessingException($e->getMessage() . $suffix, 0, $e);
        }
    }

    private function rasterizePdfWithImagick(string $pdfPath): string
    {
        $im = new Imagick();
        try {
            $im->setResolution(self::PDF_DPI, self::PDF_DPI);
            $im->readImage($pdfPath . '[0]');
            $im->setImageFormat('png');
            $out = $this->tempPath('.png');
            $im->writeImage($out);

            return $out;
        } finally {
            $im->clear();
        }
    }

    private function rasterizePdfWithPdftoppm(string $pdfPath): string
    {
        $prefix = $this->tempPath('');
        $outFile = $prefix . '.png';
        $this->tempFiles[] = $outFile;

        $command = [
            $this->pdftoppmBinary, '-f', '1', '-l', '1', '-r', (string) self::PDF_DPI, '-png', '-singlefile',
            $pdfPath, $prefix,
        ];
        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new ImagePreprocessingException('Impossibile avviare pdftoppm (installare poppler-utils)');
        }

        stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0 || !is_file($outFile) || filesize($outFile) === 0) {
            throw new ImagePreprocessingException(sprintf(
                'Conversione PDF fallita con pdftoppm (exit %d): %s',
                $exitCode,
                trim($stderr) !== '' ? trim($stderr) : 'nessun output',
            ));
        }

        return $outFile;
    }

    /**
     * @return array{0: string, 1: int, 2: int}
     */
    private function processWithImagick(string $path): array
    {
        $im = new Imagick();
        try {
            $im->readImage($path);
            if ($im->getNumberImages() > 1) {
                $im->setIteratorIndex(0); // GIF/TIFF multi-frame: solo il primo
                $first = $im->getImage();
                $im->clear();
                $im = $first;
            }

            $im->autoOrient();
            $im->setImagePage(0, 0, 0, 0);

            if ($im->getImageAlphaChannel()) {
                $im->setImageBackgroundColor(new ImagickPixel('white'));
                $im = $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            }
            $im->transformImageColorspace(Imagick::COLORSPACE_SRGB);

            [$width, $height] = $this->targetSize($im->getImageWidth(), $im->getImageHeight());
            if ($width !== $im->getImageWidth() || $height !== $im->getImageHeight()) {
                $im->resizeImage($width, $height, Imagick::FILTER_LANCZOS, 1);
            }

            $im->stripImage();
            $im->setImageFormat('jpeg');
            $im->setImageCompression(Imagick::COMPRESSION_JPEG);
            $im->setImageCompressionQuality(self::JPEG_QUALITY);

            return [$im->getImageBlob(), $im->getImageWidth(), $im->getImageHeight()];
        } finally {
            $im->clear();
        }
    }

    /**
     * @return array{0: string, 1: int, 2: int}
     */
    private function processWithGd(string $path): array
    {
        $contents = file_get_contents($path);
        $image = $contents !== false ? @imagecreatefromstring($contents) : false;
        if (!$image instanceof GdImage) {
            throw new ImagePreprocessingException('GD non riesce a leggere l\'immagine (formato non supportato da GD?)');
        }

        $image = $this->applyExifOrientationGd($image, $path);

        $srcW = imagesx($image);
        $srcH = imagesy($image);
        [$width, $height] = $this->targetSize($srcW, $srcH);

        // Sempre su tela truecolor bianca: elimina la trasparenza e converte le palette.
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, $srcW, $srcH);

        $out = $this->tempPath('.jpg');
        if (!imagejpeg($canvas, $out, self::JPEG_QUALITY)) {
            throw new ImagePreprocessingException('Scrittura JPEG fallita');
        }
        $bytes = (string) file_get_contents($out);

        return [$bytes, $width, $height];
    }

    private function applyExifOrientationGd(GdImage $image, string $path): GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated instanceof GdImage) {
                return $rotated;
            }
        }

        return $image;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function targetSize(int $width, int $height): array
    {
        $long = max($width, $height);
        if ($long <= $this->maxSide) {
            return [$width, $height];
        }

        // Aritmetica intera con arrotondamento.
        return [
            max(1, intdiv($width * $this->maxSide + intdiv($long, 2), $long)),
            max(1, intdiv($height * $this->maxSide + intdiv($long, 2), $long)),
        ];
    }

    private function tempPath(string $suffix): string
    {
        $base = tempnam(sys_get_temp_dir(), 'rlens_');
        if ($base === false) {
            throw new ImagePreprocessingException('Impossibile creare un file temporaneo');
        }
        $this->tempFiles[] = $base;
        if ($suffix === '') {
            return $base;
        }
        $path = $base . $suffix;
        $this->tempFiles[] = $path;

        return $path;
    }

    private function cleanup(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];
    }
}
