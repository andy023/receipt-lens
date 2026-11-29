<?php

declare(strict_types=1);

namespace ReceiptLens\Domain;

use JsonSerializable;

/**
 * Informazioni su come è stato prodotto un ReceiptData (utile per debug e confronti tra estrattori).
 */
final readonly class ExtractionMetadata implements JsonSerializable
{
    /**
     * @param array<string, scalar|null> $details dettagli specifici dell'estrattore (backend immagini, dimensioni, token…)
     */
    public function __construct(
        public string $extractor,
        public ?string $model,
        public int $durationMs,
        public ?string $rawResponse = null,
        public array $details = [],
    ) {
    }

    /**
     * La risposta grezza è esclusa dalla serializzazione: va richiesta esplicitamente.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'extractor' => $this->extractor,
            'model' => $this->model,
            'duration_ms' => $this->durationMs,
            'details' => $this->details,
        ];
    }
}
