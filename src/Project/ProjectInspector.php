<?php

declare(strict_types=1);

namespace UpgradeScout\Project;

use Composer\Semver\Semver;
use Throwable;
use UpgradeScout\Support\ArrayReader;

final readonly class ProjectInspector
{
    private const array PHP_MINORS = [
        '5.3', '5.4', '5.5', '5.6', '7.0', '7.1', '7.2', '7.3', '7.4',
        '8.0', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6',
    ];

    private const array FALLBACK_SOURCE_DIRS = ['src', 'app', 'lib', 'includes', 'classes', 'application'];

    private const array EXCLUDED_DIRS = ['vendor', 'node_modules', 'var', 'cache', 'tmp', 'storage', '.git'];

    public function inspect(string $root): ProjectInfo
    {
        $root = rtrim($root, '/');
        $composer = $this->readJson($root . '/composer.json');
        $lock = $this->readJson($root . '/composer.lock');

        $packages = [];
        $abandoned = [];
        foreach ([...$lock->children('packages'), ...$lock->children('packages-dev')] as $package) {
            $packages[$package->string('name')] = ltrim($package->string('version'), 'v');
            if ($package->has('abandoned') && ($package->bool('abandoned') || $package->string('abandoned') !== '')) {
                $abandoned[] = $package->string('name');
            }
        }

        ksort($packages);
        sort($abandoned);

        $phpConstraint = $composer->child('require')->has('php') ? $composer->child('require')->string('php') : null;
        $platformPhp = $composer->child('config')->child('platform')->string('php');

        [$sourceDirs, $excludeDirs] = $this->sourceDirs($root, $composer);

        return new ProjectInfo(
            root: $root,
            name: $composer->string('name', basename($root)),
            phpConstraint: $phpConstraint,
            phpVersion: $this->phpVersion($phpConstraint, $platformPhp),
            packages: $packages,
            abandoned: $abandoned,
            required: array_values(array_filter(
                $composer->child('require')->keys(),
                static fn (string $name): bool => str_contains($name, '/'),
            )),
            sourceDirs: $sourceDirs,
            excludeDirs: $excludeDirs,
            namespaces: $this->namespaces($composer),
            hasLock: ! $lock->isEmpty(),
            hasVendor: is_file($root . '/vendor/composer/installed.json'),
        );
    }

    private function readJson(string $file): ArrayReader
    {
        $content = is_file($file) ? file_get_contents($file) : false;

        return ArrayReader::fromJson($content === false ? '' : $content);
    }

    private function phpVersion(?string $constraint, string $platformPhp): ?string
    {
        if (preg_match('/^(\d+\.\d+)/', $platformPhp, $match) === 1) {
            return $match[1];
        }

        if ($constraint === null) {
            return null;
        }

        foreach (self::PHP_MINORS as $minor) {
            try {
                if (Semver::satisfies($minor . '.99', $constraint)) {
                    return $minor;
                }
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * @return array{list<string>, list<string>}
     */
    private function sourceDirs(string $root, ArrayReader $composer): array
    {
        $candidates = [];
        $autoload = $composer->child('autoload');
        foreach (['psr-4', 'psr-0'] as $standard) {
            foreach ($autoload->child($standard)->keys() as $prefix) {
                $paths = $autoload->child($standard)->strings($prefix);
                $single = $autoload->child($standard)->string($prefix);
                array_push($candidates, ...($paths !== [] ? $paths : [$single]));
            }
        }

        array_push($candidates, ...$autoload->strings('classmap'));

        $dirs = $this->existingDirs($root, $candidates);
        if ($dirs === []) {
            $dirs = $this->existingDirs($root, self::FALLBACK_SOURCE_DIRS);
        }

        $excludes = [];
        if ($dirs === [] || in_array($root, $dirs, true)) {
            $dirs = [$root];
            $excludes = $this->existingDirs($root, self::EXCLUDED_DIRS);
        }

        return [$this->withoutNested($dirs), $excludes];
    }

    /**
     * @param list<string> $candidates
     *
     * @return list<string>
     */
    private function existingDirs(string $root, array $candidates): array
    {
        $dirs = [];
        foreach ($candidates as $candidate) {
            $relative = trim($candidate, '/');
            $path = $relative === '' || $relative === '.' ? $root : $root . '/' . $relative;
            if (is_dir($path)) {
                $dirs[$path] = true;
            }
        }

        return array_keys($dirs);
    }

    /**
     * @param list<string> $dirs
     *
     * @return list<string>
     */
    private function withoutNested(array $dirs): array
    {
        sort($dirs);
        $kept = [];
        foreach ($dirs as $dir) {
            foreach ($kept as $parent) {
                if (str_starts_with($dir, $parent . '/')) {
                    continue 2;
                }
            }

            $kept[] = $dir;
        }

        return $kept;
    }

    /**
     * @return array<string, string>
     */
    private function namespaces(ArrayReader $composer): array
    {
        $psr4 = $composer->child('autoload')->child('psr-4');
        $namespaces = [];
        foreach ($psr4->keys() as $prefix) {
            $paths = $psr4->strings($prefix);
            $namespaces[$prefix] = trim($paths[0] ?? $psr4->string($prefix), '/');
        }

        return $namespaces;
    }
}
