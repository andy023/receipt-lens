<?php

declare(strict_types=1);

namespace ReceiptLens\Ollama\Exception;

use Throwable;

/**
 * Ollama ha risposto, ma la risposta (o il contenuto generato dal modello) non è JSON valido.
 */
final class OllamaInvalidResponseException extends OllamaException
{
    public function __construct(
        string $message,
        public readonly ?string $rawResponse = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
