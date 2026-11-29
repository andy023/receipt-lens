<?php

declare(strict_types=1);

namespace ReceiptLens\Extraction;

/**
 * Immagine pronta per il modello: JPEG in memoria, orientata e ridimensionata.
 */
final readonly class PreprocessedImage
{
    public function __construct(
        public string $jpegBytes,
        public int $width,
        public int $height,
        public string $sourceMimeType,
        public string $backend,
    ) {
    }

    public function base64(): string
    {
        return base64_encode($this->jpegBytes);
    }
}
