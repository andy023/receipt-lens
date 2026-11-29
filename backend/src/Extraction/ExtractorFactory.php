<?php

declare(strict_types=1);

namespace ReceiptLens\Extraction;

use ReceiptLens\Config\Settings;
use ReceiptLens\Ollama\OllamaClient;

final class ExtractorFactory
{
    public static function ollama(Settings $settings): OllamaReceiptExtractor
    {
        return new OllamaReceiptExtractor(
            new ImagePreprocessor($settings->imageMaxSide, $settings->imageBackend),
            new OllamaClient(
                $settings->ollamaUrl,
                $settings->ollamaModel,
                $settings->ollamaTimeout,
                $settings->ollamaNumCtx,
                $settings->ollamaThink,
            ),
            new ReceiptMapper($settings->defaultCurrency),
            OllamaReceiptExtractor::loadPrompt($settings->promptPath),
        );
    }
}
