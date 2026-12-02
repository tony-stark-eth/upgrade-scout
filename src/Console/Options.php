<?php

declare(strict_types=1);

namespace UpgradeScout\Console;

/**
 * Console input values are "mixed". These helpers turn them into what a command needs.
 */
final readonly class Options
{
    public static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    public static function list(mixed $value): array
    {
        return array_values(array_filter(
            array_map(trim(...), explode(',', self::string($value))),
            static fn (string $item): bool => $item !== '',
        ));
    }
}
