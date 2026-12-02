<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Scan;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Scan\Table;

#[CoversClass(Table::class)]
final class TableTest extends TestCase
{
    public function testToArray(): void
    {
        $table = new Table('Title', ['A', 'B'], [['x', 1], ['y', 2.5]]);

        self::assertSame(
            [
                'title' => 'Title',
                'headers' => ['A', 'B'],
                'rows' => [['x', 1], ['y', 2.5]],
            ],
            $table->toArray(),
        );
    }
}
