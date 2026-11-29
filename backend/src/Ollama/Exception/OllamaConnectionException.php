<?php

declare(strict_types=1);

namespace ReceiptLens\Ollama\Exception;

/**
 * Ollama non raggiungibile (servizio spento, URL errato, connessione rifiutata).
 */
final class OllamaConnectionException extends OllamaException
{
}
