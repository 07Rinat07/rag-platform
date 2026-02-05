<?php

declare(strict_types=1);

namespace App\Domain\Embedding\ValueObjects;

final class SimilarityResult
{
    private int $chunkId;
    private float $score;

    public function __construct(
        int $chunkId,
        float $score,
    ) {
        $this->chunkId = $chunkId;
        $this->score = $score;
    }

    public function chunkId(): int
    {
        return $this->chunkId;
    }

    public function score(): float
    {
        return $this->score;
    }
}
