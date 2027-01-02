<?php

namespace App\Services;

/** Shared by all requests in a single pass, including metadata and permission lookups. */
final class InsightBudget
{
    private readonly int $start;

    private readonly float $wallStart;

    private int $requests = 0;

    /** @var array<string, true> */
    private array $limited = [];

    public function __construct(private readonly int $seconds, private readonly int $maxRequests)
    {
        $this->start = hrtime(true);
        $this->wallStart = (float) now()->format('U.u');
    }

    public function elapsed(): float
    {
        return max((hrtime(true) - $this->start) / 1e9, (float) now()->format('U.u') - $this->wallStart);
    }

    public function requests(): int
    {
        return $this->requests;
    }

    public function exhausted(): bool
    {
        return $this->requests >= $this->maxRequests || $this->seconds - $this->elapsed() < 0.5;
    }

    public function startRequest(): ?float
    {
        $remaining = $this->seconds - $this->elapsed();
        if ($this->requests >= $this->maxRequests || $remaining < 0.5) {
            return null;
        }

        $this->requests++;

        return min(5.0, $remaining);
    }

    public function limit(#[\SensitiveParameter] string $token): void
    {
        $this->limited[hash('sha256', $token)] = true;
    }

    public function limited(#[\SensitiveParameter] string $token): bool
    {
        return isset($this->limited[hash('sha256', $token)]);
    }
}
