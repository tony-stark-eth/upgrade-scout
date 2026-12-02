<?php

declare(strict_types=1);

namespace UpgradeScout\Scan;

/**
 * The external analysers. Each one is installed in its own Composer project under tools/:
 * PHPStan treats the vendor directory it runs from as a source of classes, so a shared
 * vendor would let the scanner's dependencies answer for the scanned project's.
 */
enum Tool: string
{
    case PhpStan = 'phpstan';
    case Rector = 'rector';
    case Psalm = 'psalm';
    case DependencyAnalyser = 'dependency-analyser';

    public function binary(): string
    {
        return match ($this) {
            self::DependencyAnalyser => 'composer-dependency-analyser',
            self::PhpStan, self::Rector, self::Psalm => $this->value,
        };
    }
}
