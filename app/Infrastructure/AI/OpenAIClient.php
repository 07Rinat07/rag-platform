<?php

declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Domain\Shared\Contracts\AIClientInterface;
use App\Domain\Shared\Exceptions\AIException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

final class OpenAIClient implements AIClientInterface
{
    private string $apiKey;

    private string $baseUrl;

    private string $embeddingModel;

    private string $chatModel;

    private ?int $vectorDimensions;

    private float $timeout;

    private float $connectTimeout;

    private int $retries;

    private int $retrySleepMs;

    public function __construct(
        private readonly Factory $http,
        Repository $config,
    ) {
        $openAi = $config->get('ai.openai', []);

        if (!is_array($openAi)) {
            throw new AIException('Invalid AI configuration. Expected "ai.openai" to be an array.');
        }

        $this->apiKey = (string) ($openAi['api_key'] ?? '');
        $this->baseUrl = rtrim((string) ($openAi['base_url'] ?? 'https://api.openai.com/v1'), '/');
        $this->embeddingModel = (string) ($openAi['embedding_model'] ?? 'text-embedding-3-small');
        $this->chatModel = (string) ($openAi['chat_model'] ?? 'gpt-4o-mini');
        $this->timeout = (float) ($openAi['timeout'] ?? 30);
        $this->connectTimeout = (float) ($openAi['connect_timeout'] ?? 10);
        $this->retries = max(0, (int) ($openAi['retries'] ?? 2));
        $this->retrySleepMs = max(0, (int) ($openAi['retry_sleep_ms'] ?? 250));

        $dimensions = $openAi['vector_dimensions'] ?? null;
        $this->vectorDimensions = is_numeric($dimensions) ? (int) $dimensions : null;
    }

    /**
     * @return list<float>
     */
    public function embed(string $text): array
    {
        $payload = [
            'model' => $this->embeddingModel,
            'input' => $text,
        ];

        if ($this->vectorDimensions !== null && $this->vectorDimensions > 0) {
            $payload['dimensions'] = $this->vectorDimensions;
        }

        $data = $this->request('embeddings', $payload);
        $embedding = $data['data'][0]['embedding'] ?? null;

        if (!is_array($embedding)) {
            throw new AIException('OpenAI embedding response is missing "data[0].embedding".');
        }

        $vector = [];

        foreach ($embedding as $value) {
            if (!is_numeric($value)) {
                throw new AIException('OpenAI embedding contains non-numeric values.');
            }

            $vector[] = (float) $value;
        }

        return $vector;
    }

    /**
     * @param list<array<string, mixed>> $messages
     */
    public function chat(array $messages): string
    {
        $data = $this->request('chat/completions', [
            'model' => $this->chatModel,
            'messages' => $messages,
        ]);

        $content = $data['choices'][0]['message']['content'] ?? null;

        if (is_string($content)) {
            return $content;
        }

        if (is_array($content)) {
            $parts = [];

            foreach ($content as $item) {
                if (is_array($item) && ($item['type'] ?? null) === 'text' && is_string($item['text'] ?? null)) {
                    $parts[] = $item['text'];
                }
            }

            if ($parts !== []) {
                return implode('', $parts);
            }
        }

        throw new AIException('OpenAI chat response is missing "choices[0].message.content".');
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function request(string $endpoint, array $payload): array
    {
        $this->assertConfigured();

        try {
            $response = $this->newRequest()->post($endpoint, $payload);
        } catch (Throwable $exception) {
            throw new AIException('OpenAI request failed before receiving a response.', 0, $exception);
        }

        if (!$response->successful()) {
            throw new AIException(sprintf(
                'OpenAI request failed (%d): %s',
                $response->status(),
                $this->errorMessageFromResponse($response)
            ));
        }

        $decoded = $response->json();

        if (!is_array($decoded)) {
            throw new AIException('OpenAI response is not a valid JSON object.');
        }

        return $decoded;
    }

    private function assertConfigured(): void
    {
        if ($this->apiKey === '') {
            throw new AIException('OpenAI API key is missing. Set OPENAI_API_KEY.');
        }

        if ($this->baseUrl === '') {
            throw new AIException('OpenAI base URL is missing. Set OPENAI_BASE_URL.');
        }
    }

    private function newRequest(): PendingRequest
    {
        return $this->http
            ->acceptJson()
            ->asJson()
            ->baseUrl($this->baseUrl)
            ->withToken($this->apiKey)
            ->connectTimeout($this->connectTimeout)
            ->timeout($this->timeout)
            ->retry($this->retries, $this->retrySleepMs);
    }

    private function errorMessageFromResponse(Response $response): string
    {
        $message = $response->json('error.message');

        if (is_string($message) && $message !== '') {
            return $message;
        }

        $body = trim($response->body());

        if ($body !== '') {
            return $body;
        }

        return 'Unknown error';
    }
}
