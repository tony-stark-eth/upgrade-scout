<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Scan;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\Table;

#[CoversClass(CheckResult::class)]
#[UsesClass(Table::class)]
#[UsesClass(CheckStatus::class)]
final class CheckResultTest extends TestCase
{
    public function testSkipped(): void
    {
        $result = CheckResult::skipped('n', 'T', 'because');

        self::assertSame(CheckStatus::Skipped, $result->status);
        self::assertSame('because', $result->summary);
        self::assertSame([], $result->hints);
        self::assertSame(0.0, $result->seconds);
    }

    public function testFailed(): void
    {
        $result = CheckResult::failed('n', 'T', 'boom');

        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertSame('boom', $result->summary);
        self::assertSame('n', $result->name);
        self::assertSame('T', $result->title);
    }

    public function testWithSecondsRoundsAndKeepsEverythingElse(): void
    {
        $table = new Table('t', ['h'], [['r']]);
        $original = new CheckResult('n', 'T', CheckStatus::Ok, 's', [
            'm' => 1,
        ], [$table], ['hint']);

        $timed = $original->withSeconds(1.26);

        self::assertSame(1.3, $timed->seconds);
        self::assertSame(0.0, $original->seconds, 'the original is immutable');
        self::assertSame([
            'm' => 1,
        ], $timed->metrics);
        self::assertSame([$table], $timed->tables);
        self::assertSame(['hint'], $timed->hints);
        self::assertSame(CheckStatus::Ok, $timed->status);
    }

    public function testToArray(): void
    {
        $result = new CheckResult('n', 'T', CheckStatus::Ok, 's', [
            'm' => 1,
        ], [new Table('t', ['h'], [['r']])], ['hint'], 2.0);

        self::assertSame(
            [
                'name' => 'n',
                'title' => 'T',
                'status' => 'ok',
                'summary' => 's',
                'metrics' => [
                    'm' => 1,
                ],
                'tables' => [[
                    'title' => 't',
                    'headers' => ['h'],
                    'rows' => [['r']],
                ]],
                'hints' => ['hint'],
                'seconds' => 2.0,
            ],
            $result->toArray(),
        );
    }
}
