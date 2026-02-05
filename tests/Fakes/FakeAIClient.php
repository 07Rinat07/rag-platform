<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Domain\Shared\Contracts\AIClientInterface;

final class FakeAIClient implements AIClientInterface
{
    /**
     * @var list<string>
     */
    public array $embeddedInputs = [];

    /**
     * @var list<list<array<string, mixed>>>
     */
    public array $chatInputs = [];

    public int $embedCalls = 0;

    public int $chatCalls = 0;

    /**
     * @var array<string, list<float>>
     */
    private array $embeddingsByInput = [];

    /**
     * @var list<string>
     */
    private array $queuedChatResponses = [];

    /**
     * @var list<float>
     */
    private array $defaultEmbedding = [0.11, 0.22, 0.33];

    private string $defaultChatResponse = 'fake-answer';

    /**
     * @param list<float> $vector
     */
    public function setEmbeddingForInput(string $input, array $vector): void
    {
        $this->embeddingsByInput[$input] = $vector;
    }

    /**
     * @param list<float> $vector
     */
    public function setDefaultEmbedding(array $vector): void
    {
        $this->defaultEmbedding = $vector;
    }

    public function queueChatResponse(string $response): void
    {
        $this->queuedChatResponses[] = $response;
    }

    public function setDefaultChatResponse(string $response): void
    {
        $this->defaultChatResponse = $response;
    }

    /**
     * @return list<float>
     */
    public function embed(string $text): array
    {
        $this->embedCalls++;
        $this->embeddedInputs[] = $text;

        return $this->embeddingsByInput[$text] ?? $this->defaultEmbedding;
    }

    /**
     * @param list<array<string, mixed>> $messages
     */
    public function chat(array $messages): string
    {
        $this->chatCalls++;
        $this->chatInputs[] = $messages;

        if ($this->queuedChatResponses !== []) {
            return array_shift($this->queuedChatResponses);
        }

        return $this->defaultChatResponse;
    }
}
