<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

// New zone ({{new_dir}}): all quality sets. Must stay clean: `rector process --dry-run` is a gate.
return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/{{new_dir}}',
        __DIR__ . '/tests',
    ])
    ->withCache(__DIR__ . '/var/cache/rector')
    ->withPhpSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        privatization: true,
    )
    ->withComposerBased(twig: true, doctrine: true, phpunit: true, symfony: true)
    ->withImportNames(removeUnusedImports: true);
