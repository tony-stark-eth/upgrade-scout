<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Check;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Check\LifecycleCheck;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;
use UpgradeScout\Support\ArrayReader;
use UpgradeScout\Tests\Support\Factory;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(LifecycleCheck::class)]
#[UsesClass(CheckResult::class)]
#[UsesClass(CheckStatus::class)]
#[UsesClass(Table::class)]
#[UsesClass(ArrayReader::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(ScanContext::class)]
#[UsesClass(Factory::class)]
final class LifecycleCheckTest extends TestCase
{
    use TempDirectories;

    private const string DATA = <<<'JSON'
        {
          "generated": "2026-12-02",
          "products": {
            "php": [
              {"cycle": "8.4", "eol": "2028-12-31"},
              {"cycle": "8.0", "eol": false},
              {"cycle": "7.2", "eol": "2020-11-30"}
            ],
            "symfony": [{"cycle": "4.4", "eol": "2023-11-30"}],
            "laravel": [{"cycle": "12", "eol": "2027-02-24"}]
          }
        }
        JSON;

    public function testName(): void
    {
        self::assertSame('lifecycle', new LifecycleCheck('/nowhere')->name());
    }

    public function testMissingDataFileFails(): void
    {
        $result = new LifecycleCheck('/nowhere/lifecycle.json')->run($this->context());

        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertStringContainsString('missing or unreadable', $result->summary);
    }

    public function testUnreadableDataFileFails(): void
    {
        $result = $this->check('not json')->run($this->context());

        self::assertSame(CheckStatus::Failed, $result->status);
    }

    public function testExpiredVersionsAbandonedPackagesAndUnknownCycles(): void
    {
        $project = Factory::project(
            phpVersion: '7.2',
            packages: [
                'symfony/console' => '4.4.10',
                'laravel/framework' => '99.1.0',
                'swiftmailer/swiftmailer' => '6.3.0',
            ],
            abandoned: ['swiftmailer/swiftmailer', 'gone/pkg'],
        );

        $result = $this->check(self::DATA)->run($this->context($project));

        self::assertSame(CheckStatus::Ok, $result->status);
        self::assertSame('End-of-life runtime or framework versions: 2 of 3. Abandoned packages: 2.', $result->summary);
        self::assertSame(
            [
                'end_of_life' => 2,
                'abandoned_packages' => 2,
                'lifecycle_data_from' => '2026-12-02',
            ],
            $result->metrics,
        );
        self::assertSame(
            [
                ['PHP', '7.2', '2020-11-30', 'END OF LIFE, no security fixes'],
                ['Symfony (symfony/console)', '4.4.10', '2023-11-30', 'END OF LIFE, no security fixes'],
                ['Laravel (laravel/framework)', '99.1.0', 'unknown', 'not in lifecycle data'],
            ],
            $result->tables[0]->rows,
        );
        self::assertSame(
            [['swiftmailer/swiftmailer', '6.3.0'], ['gone/pkg', '']],
            $result->tables[1]->rows,
        );
        self::assertCount(3, $result->hints);
        self::assertSame('PHP 7.2 has been end-of-life since 2020-11-30: it receives no security fixes.', $result->hints[0]);
        self::assertStringContainsString('(2): swiftmailer/swiftmailer, gone/pkg', $result->hints[2]);
    }

    public function testSupportedVersionCountsDaysLeft(): void
    {
        $result = $this->check(self::DATA)->run($this->context(Factory::project(phpVersion: '8.4.3')));

        self::assertSame(0, $result->metrics['end_of_life']);
        self::assertSame([['PHP', '8.4.3', '2028-12-31', 'supported, 760 days left']], $result->tables[0]->rows);
        self::assertSame([], $result->hints);
        self::assertCount(1, $result->tables);
    }

    public function testCycleWithoutEndOfLifeDate(): void
    {
        $result = $this->check(self::DATA)->run($this->context(Factory::project(phpVersion: '8.0')));

        self::assertSame([['PHP', '8.0', '', 'no end-of-life date published']], $result->tables[0]->rows);
        self::assertSame(0, $result->metrics['end_of_life']);
    }

    public function testFrameworkVersionIsMatchedByMajorWhenTheMinorIsUnknown(): void
    {
        $project = Factory::project(phpVersion: null, packages: [
            'laravel/framework' => '12.5.1',
        ]);

        $result = $this->check(self::DATA)->run($this->context($project));

        self::assertSame('Laravel (laravel/framework)', $result->tables[0]->rows[0][0]);
        self::assertSame('2027-02-24', $result->tables[0]->rows[0][2]);
        self::assertCount(1, $result->tables[0]->rows, 'no PHP row without a PHP version');
    }

    public function testVersionWithoutDotsIsMatchedByMajor(): void
    {
        $project = Factory::project(phpVersion: null, packages: [
            'laravel/framework' => '12',
        ]);

        $result = $this->check(self::DATA)->run($this->context($project));

        self::assertSame('2027-02-24', $result->tables[0]->rows[0][2]);
    }

    public function testNothingToCheck(): void
    {
        $result = $this->check(self::DATA)->run($this->context(Factory::project(phpVersion: null)));

        self::assertSame('End-of-life runtime or framework versions: 0 of 0. Abandoned packages: 0.', $result->summary);
        self::assertSame([], $result->tables[0]->rows);
    }

    private function check(string $data): LifecycleCheck
    {
        $file = $this->tempProject([
            'lifecycle.json' => $data,
        ]) . '/lifecycle.json';

        return new LifecycleCheck($file);
    }

    private function context(?ProjectInfo $project = null): ScanContext
    {
        return Factory::context($project ?? Factory::project(), $this->tempDir());
    }
}
