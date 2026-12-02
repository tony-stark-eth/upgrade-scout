<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Check;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Check\InventoryCheck;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;
use UpgradeScout\Tests\Support\Factory;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(InventoryCheck::class)]
#[UsesClass(CheckResult::class)]
#[UsesClass(CheckStatus::class)]
#[UsesClass(Table::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(ScanContext::class)]
#[UsesClass(Factory::class)]
final class InventoryCheckTest extends TestCase
{
    use TempDirectories;

    public function testName(): void
    {
        self::assertSame('inventory', new InventoryCheck()->name());
    }

    public function testCountsFilesLinesAndToolingAndGivesHints(): void
    {
        $root = $this->tempProject([
            'src/A.php' => "<?php\necho 1;\n",
            'src/page.phtml' => 'x',
            'src/skip/B.php' => "<?php\n",
            'src/readme.txt' => 'ignored',
            'tests/FooTest.php' => '<?php',
            'tests/helper.php' => '<?php',
            'phpunit.xml.dist' => '',
            '.github/workflows/ci.yml' => '',
        ]);
        $project = Factory::project(
            root: $root,
            phpConstraint: null,
            phpVersion: null,
            packages: [
                'a/b' => '1.0.0',
            ],
            required: ['a/b'],
            sourceDirs: [$root . '/src'],
            excludeDirs: [$root . '/src/skip'],
            hasVendor: false,
        );

        $result = new InventoryCheck()->run(Factory::context($project, $this->tempDir()));

        self::assertSame(CheckStatus::Ok, $result->status);
        self::assertSame('2 PHP files with 4 lines, 1 locked packages, 1 test files.', $result->summary);
        self::assertSame(
            [
                'php_constraint' => 'not declared',
                'php_analysed_as' => 'unknown',
                'php_files' => 2,
                'php_lines' => 4,
                'locked_packages' => 1,
                'direct_requirements' => 1,
                'test_files' => 1,
                'vendor_installed' => 'no',
            ],
            $result->metrics,
        );
        self::assertSame([['src', 2, 4]], $result->tables[0]->rows);
        self::assertContains(['PHPUnit', 'phpunit.xml.dist'], $result->tables[1]->rows);
        self::assertContains(['CI', '.github/workflows'], $result->tables[1]->rows);
        self::assertContains(['Rector', 'missing'], $result->tables[1]->rows);
        self::assertCount(2, $result->hints);
        self::assertStringContainsString('composer install', $result->hints[0]);
        self::assertStringStartsWith('No end-to-end test setup found', $result->hints[1]);
    }

    public function testEndToEndToolingIsDetectedThroughLockedPackages(): void
    {
        $root = $this->tempProject([
            'src/A.php' => '<?php',
        ]);
        $project = Factory::project(
            root: $root,
            packages: [
                'symfony/panther' => '2.1.0',
            ],
            sourceDirs: [$root . '/src'],
            hasVendor: true,
        );

        $result = new InventoryCheck()->run(Factory::context($project, $this->tempDir()));

        self::assertContains(['End-to-end tests', 'symfony/panther'], $result->tables[1]->rows);
        self::assertSame([], $result->hints);
    }

    public function testWholeProjectDirectoryIsShownAsDot(): void
    {
        $root = $this->tempProject([
            'a.php' => '<?php',
        ]);
        $project = Factory::project(root: $root, phpConstraint: '>=7.2', phpVersion: '7.2', sourceDirs: [$root]);

        $result = new InventoryCheck()->run(Factory::context($project, $this->tempDir()));

        self::assertSame([['.', 1, 1]], $result->tables[0]->rows);
        self::assertSame('>=7.2', $result->metrics['php_constraint']);
        self::assertSame('7.2', $result->metrics['php_analysed_as']);
        self::assertSame(0, $result->metrics['test_files']);
    }

    public function testNoHintsWhenVendorAndEndToEndTestsExist(): void
    {
        $root = $this->tempProject([
            'src/A.php' => '<?php',
            'playwright.config.ts' => '',
            'Tests/BarCest.php' => '',
        ]);
        $project = Factory::project(root: $root, sourceDirs: [$root . '/src'], hasVendor: true);

        $result = new InventoryCheck()->run(Factory::context($project, $this->tempDir()));

        self::assertSame([], $result->hints);
        self::assertSame('yes', $result->metrics['vendor_installed']);
        self::assertSame(1, $result->metrics['test_files']);
    }
}
