<?php

declare(strict_types=1);

namespace ReceiptLens\Extraction;

use ReceiptLens\Domain\ExtractionMetadata;
use ReceiptLens\Domain\ReceiptData;
use ReceiptLens\Ollama\OllamaClient;

/**
 * Pipeline: preprocessing immagine → Ollama (structured output) → mapping in ReceiptData.
 */
final class OllamaReceiptExtractor implements ReceiptExtractor
{
    public const USER_PROMPT = 'Estrai i dati da questo documento secondo le istruzioni. '
        . 'Rispondi solo con il JSON richiesto.';

    public function __construct(
        private readonly ImagePreprocessor $preprocessor,
        private readonly OllamaClient $client,
        private readonly ReceiptMapper $mapper,
        private readonly string $systemPrompt,
    ) {
    }

    public static function loadPrompt(string $path): string
    {
        $prompt = is_file($path) ? file_get_contents($path) : false;
        if ($prompt === false || trim($prompt) === '') {
            throw new \RuntimeException(sprintf('Prompt di estrazione non trovato o vuoto: %s', $path));
        }

        return $prompt;
    }

    public function extract(string $filePath): ReceiptData
    {
        $start = hrtime(true);

        $image = $this->preprocessor->process($filePath);
        $preprocessMs = intdiv(hrtime(true) - $start, 1_000_000);

        $response = $this->client->chat(
            $this->systemPrompt,
            self::USER_PROMPT,
            [$image->base64()],
            ReceiptSchema::definition(),
        );

        $data = $this->mapper->map($response->data);

        return $data->withMetadata(new ExtractionMetadata(
            extractor: 'ollama',
            model: $response->model,
            durationMs: intdiv(hrtime(true) - $start, 1_000_000),
            rawResponse: $response->rawContent,
            details: [
                'image_backend' => $image->backend,
                'source_mime_type' => $image->sourceMimeType,
                'image_width' => $image->width,
                'image_height' => $image->height,
                'preprocess_ms' => $preprocessMs,
                'prompt_tokens' => $response->promptEvalCount,
                'output_tokens' => $response->evalCount,
            ],
        ));
    }
}
