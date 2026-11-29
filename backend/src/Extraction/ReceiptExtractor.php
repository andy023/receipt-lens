<?php

declare(strict_types=1);

namespace ReceiptLens\Extraction;

use ReceiptLens\Domain\ReceiptData;

/**
 * Estrae dati strutturati da un file (immagine o PDF) di ricevuta.
 * Implementazioni: OllamaReceiptExtractor; in futuro un TextractExtractor per i confronti.
 */
interface ReceiptExtractor
{
    public function extract(string $filePath): ReceiptData;
}
