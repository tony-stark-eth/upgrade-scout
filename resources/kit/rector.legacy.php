<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

// Legacy zone ({{legacy_dir}}): mechanical PHP upgrades only, never a gate.
// One rule per merge request keeps the diff reviewable:
//
//   vendor/bin/rector process --config rector.legacy.php --dry-run
//   vendor/bin/rector process --config rector.legacy.php --only="Rector\Php54\Rector\Array_\LongArrayToShortArrayRector"
//
// The PHP sets follow the PHP version in composer.json. Raise that version first,
// then apply the rules that became available.
return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/{{legacy_dir}}',
    ])
    ->withCache(__DIR__ . '/var/cache/rector-legacy')
    ->withPhpSets();
