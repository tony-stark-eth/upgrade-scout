<?php

declare(strict_types=1);

namespace UpgradeScout\Scan;

use UpgradeScout\Project\ProjectInfo;

final readonly class ScanResult
{
    /**
     * @param list<CheckResult> $checks
     */
    public function __construct(
        public ProjectInfo $project,
        public string $targetPhp,
        public string $date,
        public array $checks,
    ) {
    }

    /**
     * @return list<string>
     */
    public function hints(): array
    {
        return array_merge(...array_map(static fn (CheckResult $check): array => $check->hints, $this->checks));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'project' => $this->project->name,
            'date' => $this->date,
            'php' => [
                'constraint' => $this->project->phpConstraint,
                'analysed_as' => $this->project->phpVersion,
                'target' => $this->targetPhp,
            ],
            'hints' => $this->hints(),
            'checks' => array_map(static fn (CheckResult $check): array => $check->toArray(), $this->checks),
        ];
    }
}
