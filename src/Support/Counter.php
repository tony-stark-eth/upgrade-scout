<?php

declare(strict_types=1);

namespace UpgradeScout\Support;

/**
 * Counts occurrences by key and returns them most frequent first.
 */
final class Counter
{
    /**
     * @var array<string, int>
     */
    private array $counts = [];

    public function add(string $key, int $amount = 1): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + $amount;
    }

    public function total(): int
    {
        return array_sum($this->counts);
    }

    public function distinct(): int
    {
        return count($this->counts);
    }

    /**
     * @return array<string, int>
     */
    public function top(?int $limit = null): array
    {
        $counts = $this->counts;
        uksort(
            $counts,
            static fn (string $a, string $b): int => [$counts[$b], $a] <=> [$counts[$a], $b],
        );

        return $limit === null ? $counts : array_slice($counts, 0, $limit, true);
    }
}
