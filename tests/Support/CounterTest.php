<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Support;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Support\Counter;

#[CoversClass(Counter::class)]
final class CounterTest extends TestCase
{
    public function testEmptyCounter(): void
    {
        $counter = new Counter();

        self::assertSame(0, $counter->total());
        self::assertSame(0, $counter->distinct());
        self::assertSame([], $counter->top());
    }

    public function testAddAccumulatesPerKey(): void
    {
        $counter = new Counter();
        $counter->add('a');
        $counter->add('a');
        $counter->add('b', 5);

        self::assertSame(7, $counter->total());
        self::assertSame(2, $counter->distinct());
    }

    public function testTopSortsByCountThenKey(): void
    {
        $counter = new Counter();
        $counter->add('b', 2);
        $counter->add('a', 2);
        $counter->add('c', 9);
        $counter->add('d');

        self::assertSame([
            'c' => 9,
            'a' => 2,
            'b' => 2,
            'd' => 1,
        ], $counter->top());
    }

    public function testTopWithLimit(): void
    {
        $counter = new Counter();
        $counter->add('a', 3);
        $counter->add('b', 2);
        $counter->add('c', 1);

        self::assertSame([
            'a' => 3,
            'b' => 2,
        ], $counter->top(2));
        self::assertSame([], $counter->top(0));
    }
}
