<?php

declare(strict_types=1);

namespace ReceiptLens\Ollama\Exception;

/**
 * La richiesta a Ollama ha superato OLLAMA_TIMEOUT.
 */
final class OllamaTimeoutException extends OllamaException
{
}
