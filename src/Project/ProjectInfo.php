<?php

declare(strict_types=1);

namespace UpgradeScout\Project;

final readonly class ProjectInfo
{
    /**
     * @param string|null           $phpVersion  lowest PHP minor the project claims to support, e.g. "7.2"
     * @param array<string, string> $packages    locked package name => version
     * @param list<string>          $abandoned   locked packages flagged as abandoned
     * @param list<string>          $required    direct production requirements
     * @param list<string>          $sourceDirs  absolute paths that hold the project's own code
     * @param list<string>          $excludeDirs absolute paths that must not be analysed
     * @param array<string, string> $namespaces  PSR-4 prefix => first directory (relative)
     */
    public function __construct(
        public string $root,
        public string $name,
        public ?string $phpConstraint,
        public ?string $phpVersion,
        public array $packages,
        public array $abandoned,
        public array $required,
        public array $sourceDirs,
        public array $excludeDirs,
        public array $namespaces,
        public bool $hasLock,
        public bool $hasVendor,
    ) {
    }

    public function phpVersionId(): ?int
    {
        if ($this->phpVersion === null) {
            return null;
        }

        [$major, $minor] = array_map(intval(...), explode('.', $this->phpVersion) + [0, 0]);

        return $major * 10000 + $minor * 100;
    }

    public function packageVersion(string $name): ?string
    {
        return $this->packages[$name] ?? null;
    }

    public function relative(string $path): string
    {
        return str_starts_with($path, $this->root . '/') ? substr($path, strlen($this->root) + 1) : $path;
    }
}
