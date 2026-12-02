<?php

declare(strict_types=1);

namespace UpgradeScout\Pattern;

final readonly class PatternUsage
{
    /**
     * @param array<string, int> $files relative file => occurrences, most affected first
     */
    public function __construct(
        public Pattern $pattern,
        public int $occurrences,
        public array $files,
    ) {
    }
}
