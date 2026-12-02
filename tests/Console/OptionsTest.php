<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Console;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Console\Options;

#[CoversClass(Options::class)]
final class OptionsTest extends TestCase
{
    public function testStringKeepsStringsAndDropsEverythingElse(): void
    {
        self::assertSame('x', Options::string('x'));
        self::assertSame('', Options::string(null));
        self::assertSame('', Options::string(5));
        self::assertSame('', Options::string(['a']));
    }

    public function testListSplitsTrimsAndDropsEmptyItems(): void
    {
        self::assertSame(['a', 'b', 'c'], Options::list(' a, b ,,c,'));
    }

    public function testListOfNothingIsEmpty(): void
    {
        self::assertSame([], Options::list(null));
        self::assertSame([], Options::list(''));
    }
}
