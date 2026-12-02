<?php

declare(strict_types=1);

namespace UpgradeScout\Pattern;

final readonly class PatternScan
{
    /**
     * @param list<PatternUsage> $usages most frequent first, patterns without occurrence left out
     */
    public function __construct(
        public int $scannedFiles,
        public int $unparsableFiles,
        public array $usages,
    ) {
    }
}
