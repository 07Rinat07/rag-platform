<?php

declare(strict_types=1);

namespace App\Domain\Shared\Contracts;

interface AIClientInterface
{
    /**
     * @return list<float>
     */
    public function embed(string $text): array;

    /**
     * @param list<array<string, mixed>> $messages
     */
    public function chat(array $messages): string;
}
