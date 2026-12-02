<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Check;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Check\PatternCheck;
use UpgradeScout\Pattern\LanguageConstruct;
use UpgradeScout\Pattern\Pattern;
use UpgradeScout\Pattern\PatternMatcher;
use UpgradeScout\Pattern\PatternScan;
use UpgradeScout\Pattern\PatternScanner;
use UpgradeScout\Pattern\PatternUsage;
use UpgradeScout\Pattern\PatternVisitor;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;
use UpgradeScout\Support\Counter;
use UpgradeScout\Tests\Support\Factory;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(PatternCheck::class)]
#[UsesClass(CheckResult::class)]
#[UsesClass(CheckStatus::class)]
#[UsesClass(Table::class)]
#[UsesClass(PatternScanner::class)]
#[UsesClass(PatternScan::class)]
#[UsesClass(PatternUsage::class)]
#[UsesClass(PatternMatcher::class)]
#[UsesClass(PatternVisitor::class)]
#[UsesClass(Pattern::class)]
#[UsesClass(LanguageConstruct::class)]
#[UsesClass(Counter::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(ScanContext::class)]
#[UsesClass(Factory::class)]
final class PatternCheckTest extends TestCase
{
    use TempDirectories;

    public function testName(): void
    {
        self::assertSame('patterns', new PatternCheck(new PatternScanner([]))->name());
    }

    public function testReportsCandidatesAndHintsForTheThreeMostFrequent(): void
    {
        $root = $this->tempProject([
            'a.php' => '<?php f1(); f1(); f1(); f1(); f2(); f2(); f2(); f3(); f3(); f4();',
            'b.php' => '<?php f1(); f2();',
            'broken.php' => '<?php function (',
        ]);
        $context = Factory::context(Factory::project(root: $root, sourceDirs: [$root]), $this->tempDir());
        $scanner = new PatternScanner([
            new Pattern('p1', 'One', 'vendor/one', 'thing one', functions: ['f1']),
            new Pattern('p2', 'Two', 'vendor/two', 'thing two', functions: ['f2']),
            new Pattern('p3', 'Three', 'vendor/three', 'thing three', functions: ['f3']),
            new Pattern('p4', 'Four', 'vendor/four', 'thing four', functions: ['f4']),
        ]);

        $result = new PatternCheck($scanner)->run($context);

        self::assertSame(CheckStatus::Ok, $result->status);
        self::assertSame('4 replaceable patterns found in 3 files (1 files could not be parsed).', $result->summary);
        self::assertSame([
            'patterns_found' => 4,
            'scanned_files' => 3,
            'unparsable_files' => 1,
        ], $result->metrics);
        self::assertSame(
            ['One', 'vendor/one (thing one)', 5, 2, 'a.php (4)'],
            $result->tables[0]->rows[0],
        );
        self::assertCount(4, $result->tables[0]->rows);
        self::assertCount(3, $result->hints);
        self::assertSame(
            'Strangler candidate "One": 5 occurrences in 2 files. Wrap it behind vendor/one in the new code zone and move callers over file by file.',
            $result->hints[0],
        );
    }

    public function testNothingFound(): void
    {
        $root = $this->tempProject([
            'a.php' => '<?php $a = 1;',
        ]);
        $context = Factory::context(Factory::project(root: $root, sourceDirs: [$root]), $this->tempDir());

        $result = new PatternCheck(new PatternScanner([new Pattern('p', 'P', 'c', 'r', functions: ['nope'])]))->run($context);

        self::assertSame('0 replaceable patterns found in 1 files (0 files could not be parsed).', $result->summary);
        self::assertSame([], $result->hints);
        self::assertSame([], $result->tables[0]->rows);
    }
}
