<?php

declare(strict_types=1);

namespace ReceiptLens\Config;

use InvalidArgumentException;

/**
 * Configurazione applicativa letta dalle variabili d'ambiente (.env).
 */
final readonly class Settings
{
    public function __construct(
        public string $projectRoot,
        public string $ollamaUrl = 'http://localhost:11434',
        public string $ollamaModel = 'qwen3-vl:8b',
        public int $ollamaTimeout = 120,
        public int $ollamaNumCtx = 8192,
        public bool $ollamaThink = false,
        public int $imageMaxSide = 1600,
        public string $imageBackend = 'auto',
        public string $defaultCurrency = 'EUR',
        public string $promptPath = '',
    ) {
    }

    /**
     * @param array<string, mixed> $env tipicamente $_ENV dopo il caricamento di phpdotenv
     */
    public static function fromEnvironment(string $projectRoot, array $env): self
    {
        $get = static function (string $key) use ($env): ?string {
            $value = $env[$key] ?? getenv($key);

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        };

        $imageBackend = strtolower($get('IMAGE_BACKEND') ?? 'auto');
        if (!in_array($imageBackend, ['auto', 'imagick', 'gd'], true)) {
            throw new InvalidArgumentException('IMAGE_BACKEND deve essere auto, imagick o gd');
        }

        return new self(
            projectRoot: $projectRoot,
            ollamaUrl: rtrim($get('OLLAMA_URL') ?? 'http://localhost:11434', '/'),
            ollamaModel: $get('OLLAMA_MODEL') ?? 'qwen3-vl:8b',
            ollamaTimeout: self::positiveInt($get('OLLAMA_TIMEOUT'), 120, 'OLLAMA_TIMEOUT'),
            ollamaNumCtx: self::positiveInt($get('OLLAMA_NUM_CTX'), 8192, 'OLLAMA_NUM_CTX'),
            ollamaThink: filter_var($get('OLLAMA_THINK') ?? 'false', FILTER_VALIDATE_BOOLEAN),
            imageMaxSide: self::positiveInt($get('IMAGE_MAX_SIDE'), 1600, 'IMAGE_MAX_SIDE'),
            imageBackend: $imageBackend,
            defaultCurrency: strtoupper($get('DEFAULT_CURRENCY') ?? 'EUR'),
            promptPath: $get('PROMPT_PATH') ?? $projectRoot . '/backend/resources/prompts/extraction.md',
        );
    }

    private static function positiveInt(?string $value, int $default, string $key): int
    {
        if ($value === null) {
            return $default;
        }
        if (preg_match('/^\d+$/', $value) !== 1 || (int) $value <= 0) {
            throw new InvalidArgumentException(sprintf('%s deve essere un intero positivo, trovato "%s"', $key, $value));
        }

        return (int) $value;
    }
}
