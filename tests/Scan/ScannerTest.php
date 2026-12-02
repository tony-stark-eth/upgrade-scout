<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Scan;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Scan\Check;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Scanner;
use UpgradeScout\Scan\ScanResult;
use UpgradeScout\Tests\Support\Factory;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(Scanner::class)]
#[UsesClass(ScanResult::class)]
#[UsesClass(CheckResult::class)]
#[UsesClass(CheckStatus::class)]
#[UsesClass(ScanContext::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(Factory::class)]
final class ScannerTest extends TestCase
{
    use TempDirectories;

    public function testCheckNames(): void
    {
        $scanner = new Scanner([$this->check('a'), $this->check('b')]);

        self::assertSame(['a', 'b'], $scanner->checkNames());
    }

    public function testRunsAllChecksInOrderAndReportsProgress(): void
    {
        $scanner = new Scanner([$this->check('a'), $this->check('b')]);
        $events = [];

        $result = $scanner->scan(
            $this->context(),
            [],
            static function (string $name) use (&$events): void {
                $events[] = 'start ' . $name;
            },
            static function (CheckResult $check) use (&$events): void {
                $events[] = 'finish ' . $check->name;
            },
        );

        self::assertSame(['start a', 'finish a', 'start b', 'finish b'], $events);
        self::assertSame(['a', 'b'], array_map(static fn (CheckResult $check): string => $check->name, $result->checks));
        self::assertSame('8.5', $result->targetPhp);
        self::assertSame('2026-12-02', $result->date);
        self::assertSame('acme/app', $result->project->name);
    }

    public function testOnlyFiltersChecks(): void
    {
        $scanner = new Scanner([$this->check('a'), $this->check('b'), $this->check('c')]);
        $started = [];

        $result = $scanner->scan(
            $this->context(),
            ['c', 'a'],
            static function (string $name) use (&$started): void {
                $started[] = $name;
            },
            static function (): void {
            },
        );

        self::assertSame(['a', 'c'], $started);
        self::assertCount(2, $result->checks);
    }

    public function testCrashingCheckBecomesAFailedResultAndTheOthersStillRun(): void
    {
        $crashing = self::createStub(Check::class);
        $crashing->method('name')->willReturn('crash');
        $crashing->method('run')->willThrowException(new RuntimeException('boom'));
        $scanner = new Scanner([$crashing, $this->check('after')]);

        $result = $scanner->scan($this->context(), [], static function (): void {
        }, static function (): void {
        });

        self::assertCount(2, $result->checks);
        self::assertSame(CheckStatus::Failed, $result->checks[0]->status);
        self::assertSame('Check crashed: boom', $result->checks[0]->summary);
        self::assertSame('crash', $result->checks[0]->name);
        self::assertSame(CheckStatus::Ok, $result->checks[1]->status);
    }

    public function testDurationIsRecorded(): void
    {
        $scanner = new Scanner([$this->check('a')]);

        $result = $scanner->scan($this->context(), [], static function (): void {
        }, static function (): void {
        });

        self::assertGreaterThanOrEqual(0.0, $result->checks[0]->seconds);
        self::assertLessThan(5.0, $result->checks[0]->seconds);
    }

    private function check(string $name): Check
    {
        $check = self::createStub(Check::class);
        $check->method('name')->willReturn($name);
        $check->method('run')->willReturn(new CheckResult($name, $name, CheckStatus::Ok, 'fine'));

        return $check;
    }

    private function context(): ScanContext
    {
        return Factory::context(Factory::project(), $this->tempDir());
    }
}
