<?php

declare(strict_types=1);

namespace ReceiptLens\Ollama;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;
use JsonException;
use ReceiptLens\Ollama\Exception\OllamaConnectionException;
use ReceiptLens\Ollama\Exception\OllamaException;
use ReceiptLens\Ollama\Exception\OllamaInvalidResponseException;
use ReceiptLens\Ollama\Exception\OllamaModelNotFoundException;
use ReceiptLens\Ollama\Exception\OllamaTimeoutException;

/**
 * Client minimale per POST /api/chat con structured output (parametro "format" = JSON Schema).
 */
final class OllamaClient
{
    private const CURL_TIMEOUT_ERRNO = 28;

    private readonly ClientInterface $http;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly int $timeoutSeconds = 120,
        private readonly int $numCtx = 8192,
        private readonly bool $think = false,
        ?ClientInterface $http = null,
    ) {
        $this->http = $http ?? new Client([
            'base_uri' => rtrim($this->baseUrl, '/') . '/',
            RequestOptions::CONNECT_TIMEOUT => min(10, $this->timeoutSeconds),
            RequestOptions::TIMEOUT => $this->timeoutSeconds,
        ]);
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @param list<string> $imagesBase64 immagini già codificate in base64 (senza prefisso data:)
     * @param array<string, mixed> $schema JSON Schema dell'output
     *
     * @throws OllamaException
     */
    public function chat(string $systemPrompt, string $userPrompt, array $imagesBase64, array $schema): ChatResponse
    {
        $payload = [
            'model' => $this->model,
            'stream' => false,
            'think' => $this->think,
            'format' => $schema,
            'options' => [
                'temperature' => 0,
                'num_ctx' => $this->numCtx,
            ],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt, 'images' => $imagesBase64],
            ],
        ];

        try {
            $response = $this->http->request('POST', 'api/chat', [
                RequestOptions::JSON => $payload,
                RequestOptions::HTTP_ERRORS => true,
            ]);
        } catch (ConnectException $e) {
            throw $this->connectionFailure($e);
        } catch (RequestException $e) {
            throw $this->httpFailure($e);
        } catch (GuzzleException $e) {
            throw new OllamaException('Errore nella richiesta a Ollama: ' . $e->getMessage(), 0, $e);
        }

        $body = (string) $response->getBody();

        return $this->parseBody($body);
    }

    private function parseBody(string $body): ChatResponse
    {
        try {
            $envelope = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new OllamaInvalidResponseException('La risposta di Ollama non è JSON valido', $body, $e);
        }

        $content = is_array($envelope) ? ($envelope['message']['content'] ?? null) : null;
        if (!is_string($content)) {
            throw new OllamaInvalidResponseException('La risposta di Ollama non contiene message.content', $body);
        }

        try {
            $data = json_decode(trim($content), true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException $e) {
            throw new OllamaInvalidResponseException('Il modello non ha restituito JSON valido', $content, $e);
        }

        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw new OllamaInvalidResponseException('Il modello non ha restituito un oggetto JSON', $content);
        }

        return new ChatResponse(
            data: $data,
            rawContent: $content,
            model: is_string($envelope['model'] ?? null) ? $envelope['model'] : $this->model,
            totalDurationNs: is_int($envelope['total_duration'] ?? null) ? $envelope['total_duration'] : null,
            promptEvalCount: is_int($envelope['prompt_eval_count'] ?? null) ? $envelope['prompt_eval_count'] : null,
            evalCount: is_int($envelope['eval_count'] ?? null) ? $envelope['eval_count'] : null,
        );
    }

    private function connectionFailure(ConnectException $e): OllamaException
    {
        $errno = $e->getHandlerContext()['errno'] ?? null;
        if ($errno === self::CURL_TIMEOUT_ERRNO || stripos($e->getMessage(), 'timed out') !== false) {
            return new OllamaTimeoutException(
                sprintf('Timeout dopo %d secondi in attesa di Ollama (%s)', $this->timeoutSeconds, $this->baseUrl),
                0,
                $e,
            );
        }

        return new OllamaConnectionException(
            sprintf('Impossibile connettersi a Ollama su %s: %s', $this->baseUrl, $e->getMessage()),
            0,
            $e,
        );
    }

    private function httpFailure(RequestException $e): OllamaException
    {
        $response = $e->getResponse();
        if ($response === null) {
            return new OllamaConnectionException('Errore di rete verso Ollama: ' . $e->getMessage(), 0, $e);
        }

        $body = (string) $response->getBody();
        $decoded = json_decode($body, true);
        $error = is_array($decoded) && is_string($decoded['error'] ?? null) ? $decoded['error'] : $body;

        if ($response->getStatusCode() === 404 && stripos($error, 'not found') !== false) {
            return new OllamaModelNotFoundException(
                sprintf('Modello "%s" non presente in Ollama. Eseguire: ollama pull %s', $this->model, $this->model),
                404,
                $e,
            );
        }

        return new OllamaException(
            sprintf('Ollama ha risposto HTTP %d: %s', $response->getStatusCode(), $error),
            $response->getStatusCode(),
            $e,
        );
    }
}
