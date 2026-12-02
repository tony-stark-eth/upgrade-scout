<?php

declare(strict_types=1);

use Symplify\EasyCodingStandard\Config\ECSConfig;

// Coding standard for the new zone only. Reformatting the legacy zone would bury every
// later change in whitespace noise.
return ECSConfig::configure()
    ->withPaths([
        __DIR__ . '/{{new_dir}}',
        __DIR__ . '/tests',
    ])
    ->withRootFiles()
    ->withPreparedSets(psr12: true, common: true, cleanCode: true);
