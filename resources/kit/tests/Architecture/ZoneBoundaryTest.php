<?php

declare(strict_types=1);

namespace {{namespace}}\Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Selector\SelectorInterface;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

/**
 * Both zones share one namespace, so the boundary is drawn by file path.
 * Runs as part of PHPStan (phpat), not PHPUnit.
 */
final class ZoneBoundaryTest
{
    private const string LEGACY_ZONE = '#/{{legacy_dir_regex}}/#';

    private const string NEW_ZONE = '#/{{new_dir_regex}}/#';

    /**
     * Legacy classes the new zone may still use. Every entry is debt with a plan:
     * the list shrinks, it never grows without an approved plan.
     *
     * @var list<class-string>
     */
    private const array BRIDGE = [];

    public function testNewZoneDoesNotDependOnLegacyZone(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::withFilepath(self::NEW_ZONE, true))
            ->shouldNot()
            ->dependOn()
            ->classes(Selector::withFilepath(self::LEGACY_ZONE, true))
            ->excluding(...array_map(
                static fn (string $class): SelectorInterface => Selector::classname($class),
                self::BRIDGE,
            ))
            ->because('new code must not inherit the structure of the legacy zone');
    }
}
