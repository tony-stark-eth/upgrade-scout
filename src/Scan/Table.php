<?php

declare(strict_types=1);

namespace UpgradeScout\Scan;

final readonly class Table
{
    /**
     * @param list<string>                 $headers
     * @param list<list<string|int|float>> $rows
     */
    public function __construct(
        public string $title,
        public array $headers,
        public array $rows,
    ) {
    }

    /**
     * @return array{title: string, headers: list<string>, rows: list<list<string|int|float>>}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'headers' => $this->headers,
            'rows' => $this->rows,
        ];
    }
}
