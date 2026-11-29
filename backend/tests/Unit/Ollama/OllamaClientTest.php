<?php

declare(strict_types=1);

namespace ReceiptLens\Tests\Unit\Ollama;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use ReceiptLens\Extraction\ReceiptSchema;
use ReceiptLens\Ollama\Exception\OllamaConnectionException;
use ReceiptLens\Ollama\Exception\OllamaException;
use ReceiptLens\Ollama\Exception\OllamaInvalidResponseException;
use ReceiptLens\Ollama\Exception\OllamaModelNotFoundException;
use ReceiptLens\Ollama\Exception\OllamaTimeoutException;
use ReceiptLens\Ollama\OllamaClient;

/**
 * Nessuna chiamata reale: Guzzle usa un MockHandler.
 */
final class OllamaClientTest extends TestCase
{
    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    /**
     * @param list<mixed> $queue
     */
    private function client(array $queue): OllamaClient
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($this->history));

        return new OllamaClient(
            'http://ollama.test',
            'qwen3-vl:8b',
            30,
            http: new Client(['handler' => $stack, 'base_uri' => 'http://ollama.test/']),
        );
    }

    private function chat(OllamaClient $client): \ReceiptLens\Ollama\ChatResponse
    {
        return $client->chat('sistema', 'utente', ['aW1n'], ReceiptSchema::definition());
    }

    public function testSendsStructuredOutputRequestAndParsesResponse(): void
    {
        $body = (string) file_get_contents(__DIR__ . '/../../fixtures/ollama/chat_response_ok.json');
        $response = $this->chat($this->client([new Response(200, [], $body)]));

        self::assertSame('BAR PASTICCERIA ESEMPIO SNC', $response->data['vendor_name']);
        self::assertSame('qwen3-vl:8b', $response->model);
        self::assertSame(1850, $response->promptEvalCount);
        self::assertSame(412, $response->evalCount);

        $request = $this->history[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/api/chat', $request->getUri()->getPath());

        $payload = json_decode((string) $request->getBody(), true);
        self::assertIsArray($payload);
        self::assertSame('qwen3-vl:8b', $payload['model']);
        self::assertFalse($payload['stream']);
        self::assertFalse($payload['think']);
        self::assertSame(0, $payload['options']['temperature']);
        self::assertSame(ReceiptSchema::definition(), $payload['format']);
        self::assertSame('system', $payload['messages'][0]['role']);
        self::assertSame(['aW1n'], $payload['messages'][1]['images']);
    }

    public function testConnectionRefused(): void
    {
        $error = new ConnectException('cURL error 7: Failed to connect', new Request('POST', 'api/chat'), null, ['errno' => 7]);

        $this->expectException(OllamaConnectionException::class);
        $this->chat($this->client([$error]));
    }

    public function testTimeout(): void
    {
        $error = new ConnectException('cURL error 28: Operation timed out', new Request('POST', 'api/chat'), null, ['errno' => 28]);

        $this->expectException(OllamaTimeoutException::class);
        $this->chat($this->client([$error]));
    }

    public function testModelNotFound(): void
    {
        $response = new Response(404, [], '{"error":"model \"qwen3-vl:8b\" not found, try pulling it first"}');

        $this->expectException(OllamaModelNotFoundException::class);
        $this->chat($this->client([$response]));
    }

    public function testServerErrorIsGenericOllamaException(): void
    {
        try {
            $this->chat($this->client([new Response(500, [], '{"error":"out of memory"}')]));
            self::fail('Eccezione attesa');
        } catch (OllamaException $e) {
            self::assertSame(OllamaException::class, $e::class);
            self::assertStringContainsString('out of memory', $e->getMessage());
        }
    }

    public function testEnvelopeNotJson(): void
    {
        $this->expectException(OllamaInvalidResponseException::class);
        $this->chat($this->client([new Response(200, [], '<html>proxy error</html>')]));
    }

    public function testModelContentNotJsonKeepsRawResponse(): void
    {
        $body = (string) json_encode(['model' => 'qwen3-vl:8b', 'message' => ['content' => 'Ecco i dati: {totale']]);

        try {
            $this->chat($this->client([new Response(200, [], $body)]));
            self::fail('Eccezione attesa');
        } catch (OllamaInvalidResponseException $e) {
            self::assertSame('Ecco i dati: {totale', $e->rawResponse);
        }
    }

    public function testMissingContent(): void
    {
        $this->expectException(OllamaInvalidResponseException::class);
        $this->chat($this->client([new Response(200, [], '{"model":"x","message":{}}')]));
    }
}
