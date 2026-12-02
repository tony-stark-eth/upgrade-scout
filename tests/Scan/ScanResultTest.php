<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Scan;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanResult;
use UpgradeScout\Scan\Table;
use UpgradeScout\Tests\Support\Factory;

#[CoversClass(ScanResult::class)]
#[UsesClass(CheckResult::class)]
#[UsesClass(CheckStatus::class)]
#[UsesClass(Table::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(Factory::class)]
final class ScanResultTest extends TestCase
{
    public function testHintsAreMergedInCheckOrder(): void
    {
        $result = new ScanResult(Factory::project(), '8.5', '2026-12-02', [
            new CheckResult('a', 'A', CheckStatus::Ok, 's', hints: ['one', 'two']),
            new CheckResult('b', 'B', CheckStatus::Ok, 's'),
            new CheckResult('c', 'C', CheckStatus::Ok, 's', hints: ['three']),
        ]);

        self::assertSame(['one', 'two', 'three'], $result->hints());
    }

    public function testNoChecksNoHints(): void
    {
        self::assertSame([], new ScanResult(Factory::project(), '8.5', '2026-12-02', [])->hints());
    }

    public function testToArray(): void
    {
        $check = new CheckResult('a', 'A', CheckStatus::Failed, 's', hints: ['h']);
        $result = new ScanResult(Factory::project(name: 'acme/x', phpConstraint: '^8.1', phpVersion: '8.1'), '8.5', '2026-12-02', [$check]);

        self::assertSame(
            [
                'project' => 'acme/x',
                'date' => '2026-12-02',
                'php' => [
                    'constraint' => '^8.1',
                    'analysed_as' => '8.1',
                    'target' => '8.5',
                ],
                'hints' => ['h'],
                'checks' => [$check->toArray()],
            ],
            $result->toArray(),
        );
    }
}
