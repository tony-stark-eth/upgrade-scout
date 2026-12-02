<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Support;

use DateTimeImmutable;
use Symfony\Component\Filesystem\Filesystem;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Scan\ScanContext;

/**
 * Builds the value objects the tests need without repeating twelve constructor arguments.
 */
final class Factory
{
    /**
     * @param array<string, string> $packages
     * @param list<string>          $abandoned
     * @param list<string>          $sourceDirs
     * @param list<string>          $excludeDirs
     * @param list<string>          $required
     * @param array<string, string> $namespaces
     */
    public static function project(
        string $root = '/project',
        string $name = 'acme/app',
        ?string $phpConstraint = '>=7.2',
        ?string $phpVersion = '7.2',
        array $packages = [],
        array $abandoned = [],
        array $required = [],
        array $sourceDirs = [],
        array $excludeDirs = [],
        array $namespaces = [],
        bool $hasLock = true,
        bool $hasVendor = true,
    ): ProjectInfo {
        return new ProjectInfo(
            $root,
            $name,
            $phpConstraint,
            $phpVersion,
            $packages,
            $abandoned,
            $required,
            $sourceDirs === [] ? [$root . '/src'] : $sourceDirs,
            $excludeDirs,
            $namespaces,
            $hasLock,
            $hasVendor,
        );
    }

    /**
     * @param list<string> $phpstanLevels
     */
    public static function context(
        ProjectInfo $project,
        string $baseDir,
        array $phpstanLevels = ['0', '5', 'max'],
        string $today = '2026-12-02',
        string $targetPhp = '8.5',
    ): ScanContext {
        new Filesystem()->mkdir([$baseDir . '/work', $baseDir . '/raw']);

        return new ScanContext(
            $project,
            '/tools',
            $baseDir . '/work',
            $baseDir . '/raw',
            $targetPhp,
            $phpstanLevels,
            60,
            new DateTimeImmutable($today),
        );
    }

    public static function fixture(string $name): string
    {
        $content = file_get_contents(__DIR__ . '/../Fixtures/output/' . $name);

        return $content === false ? '' : $content;
    }
}
