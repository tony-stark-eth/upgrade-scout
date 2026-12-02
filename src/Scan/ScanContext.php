<?php

declare(strict_types=1);

namespace UpgradeScout\Scan;

use DateTimeImmutable;
use UpgradeScout\Project\ProjectInfo;

final readonly class ScanContext
{
    /**
     * @param string       $toolsDir      directory with one Composer project per tool
     * @param string       $workDir       writable scratch directory for generated configs and caches
     * @param string       $rawDir        writable directory for unprocessed tool output
     * @param string       $targetPhp     PHP minor the upgrade aims for, e.g. "8.5"
     * @param list<string> $phpstanLevels levels to measure, lowest first
     */
    public function __construct(
        public ProjectInfo $project,
        public string $toolsDir,
        public string $workDir,
        public string $rawDir,
        public string $targetPhp,
        public array $phpstanLevels,
        public int $timeoutSeconds,
        public DateTimeImmutable $today,
    ) {
    }

    public function bin(Tool $tool): string
    {
        return sprintf('%s/%s/vendor/bin/%s', $this->toolsDir, $tool->value, $tool->binary());
    }

    public function toolFile(Tool $tool, string $path): string
    {
        return sprintf('%s/%s/vendor/%s', $this->toolsDir, $tool->value, $path);
    }

    public function targetPhpId(): int
    {
        [$major, $minor] = array_map(intval(...), explode('.', $this->targetPhp) + [0, 0]);

        return $major * 10000 + $minor * 100;
    }

    public function saveRaw(string $file, string $content): void
    {
        file_put_contents($this->rawDir . '/' . $file, $content);
    }

    public function writeWorkFile(string $file, string $content): string
    {
        $path = $this->workDir . '/' . $file;
        file_put_contents($path, $content);

        return $path;
    }
}
