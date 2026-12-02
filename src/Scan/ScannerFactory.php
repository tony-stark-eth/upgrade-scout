<?php

declare(strict_types=1);

namespace UpgradeScout\Scan;

use UpgradeScout\Check\DependencyCheck;
use UpgradeScout\Check\InventoryCheck;
use UpgradeScout\Check\LifecycleCheck;
use UpgradeScout\Check\PatternCheck;
use UpgradeScout\Check\PhpStanCheck;
use UpgradeScout\Check\PsalmTaintCheck;
use UpgradeScout\Check\RectorCheck;
use UpgradeScout\Pattern\Pattern;
use UpgradeScout\Pattern\PatternScanner;
use UpgradeScout\Process\CommandRunner;

final readonly class ScannerFactory
{
    public static function create(string $appDir, CommandRunner $runner): Scanner
    {
        return new Scanner([
            new InventoryCheck(),
            new LifecycleCheck($appDir . '/resources/lifecycle.json'),
            new PatternCheck(new PatternScanner(self::patterns($appDir))),
            new DependencyCheck($runner),
            new PhpStanCheck($runner),
            new RectorCheck($runner),
            new PsalmTaintCheck($runner),
        ]);
    }

    /**
     * @return list<Pattern>
     */
    public static function patterns(string $appDir): array
    {
        $patterns = require $appDir . '/resources/patterns.php';
        if (! is_array($patterns)) {
            return [];
        }

        return array_values(array_filter($patterns, static fn (mixed $pattern): bool => $pattern instanceof Pattern));
    }
}
