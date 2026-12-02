<?php

declare(strict_types=1);

namespace UpgradeScout\Kit;

final readonly class KitOptions
{
    /**
     * @param string $namespace   PSR-4 prefix shared by both zones, without trailing backslash
     * @param string $legacyDir   relative directory of the existing code, e.g. "src/app"
     * @param string $newDir      relative directory for new code, e.g. "src/app2026"
     * @param string $legacyLevel PHPStan level for the legacy zone
     */
    public function __construct(
        public string $namespace,
        public string $legacyDir,
        public string $newDir,
        public string $legacyLevel,
        public int $maxChangedFiles,
        public string $minModel,
        public string $targetPhp,
    ) {
    }
}
