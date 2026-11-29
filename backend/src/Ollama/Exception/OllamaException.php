<?php

declare(strict_types=1);

namespace ReceiptLens\Ollama\Exception;

use RuntimeException;

/**
 * Errore generico nella comunicazione con Ollama (es. HTTP 5xx). Le sottoclassi coprono i casi specifici.
 */
class OllamaException extends RuntimeException
{
}
