<?php

declare(strict_types=1);

namespace ReceiptLens\Ollama;

/**
 * Risposta di /api/chat con il contenuto già decodificato come JSON.
 */
final readonly class ChatResponse
{
    /**
     * @param array<string, mixed> $data contenuto del messaggio decodificato
     */
    public function __construct(
        public array $data,
        public string $rawContent,
        public string $model,
        public ?int $totalDurationNs = null,
        public ?int $promptEvalCount = null,
        public ?int $evalCount = null,
    ) {
    }
}
