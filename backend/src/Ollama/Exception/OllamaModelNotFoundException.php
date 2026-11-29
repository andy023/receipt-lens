<?php

declare(strict_types=1);

namespace ReceiptLens\Ollama\Exception;

/**
 * Il modello richiesto non è installato in Ollama (ollama pull <modello>).
 */
final class OllamaModelNotFoundException extends OllamaException
{
}
