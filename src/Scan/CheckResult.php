<?php

declare(strict_types=1);

namespace UpgradeScout\Scan;

final readonly class CheckResult
{
    /**
     * @param array<string, string|int|float> $metrics key numbers, also the machine-readable result
     * @param list<Table>                     $tables
     * @param list<string>                    $hints   suggested next steps derived from this check
     */
    public function __construct(
        public string $name,
        public string $title,
        public CheckStatus $status,
        public string $summary,
        public array $metrics = [],
        public array $tables = [],
        public array $hints = [],
        public float $seconds = 0.0,
    ) {
    }

    public static function skipped(string $name, string $title, string $reason): self
    {
        return new self($name, $title, CheckStatus::Skipped, $reason);
    }

    public static function failed(string $name, string $title, string $reason): self
    {
        return new self($name, $title, CheckStatus::Failed, $reason);
    }

    public function withSeconds(float $seconds): self
    {
        return new self(
            $this->name,
            $this->title,
            $this->status,
            $this->summary,
            $this->metrics,
            $this->tables,
            $this->hints,
            round($seconds, 1),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'title' => $this->title,
            'status' => $this->status->value,
            'summary' => $this->summary,
            'metrics' => $this->metrics,
            'tables' => array_map(static fn (Table $table): array => $table->toArray(), $this->tables),
            'hints' => $this->hints,
            'seconds' => $this->seconds,
        ];
    }
}
