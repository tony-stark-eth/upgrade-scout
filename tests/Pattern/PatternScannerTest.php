<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Pattern;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Pattern\LanguageConstruct;
use UpgradeScout\Pattern\Pattern;
use UpgradeScout\Pattern\PatternMatcher;
use UpgradeScout\Pattern\PatternScan;
use UpgradeScout\Pattern\PatternScanner;
use UpgradeScout\Pattern\PatternUsage;
use UpgradeScout\Pattern\PatternVisitor;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Project\ProjectInspector;
use UpgradeScout\Support\ArrayReader;
use UpgradeScout\Support\Counter;
use UpgradeScout\Tests\Support\Factory;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(PatternScanner::class)]
#[CoversClass(PatternScan::class)]
#[CoversClass(PatternUsage::class)]
#[UsesClass(PatternMatcher::class)]
#[UsesClass(PatternVisitor::class)]
#[UsesClass(Pattern::class)]
#[UsesClass(LanguageConstruct::class)]
#[UsesClass(Counter::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(ProjectInspector::class)]
#[UsesClass(ArrayReader::class)]
#[UsesClass(Factory::class)]
final class PatternScannerTest extends TestCase
{
    use TempDirectories;

    public function testScansTheFixtureProject(): void
    {
        $project = new ProjectInspector()->inspect(__DIR__ . '/../Fixtures/legacy-app');
        $scanner = new PatternScanner([
            new Pattern('db', 'Database', 'doctrine/dbal', 'connection', functions: ['mysqli_*']),
            new Pattern('super', 'Superglobals', 'symfony/http-foundation', 'Request', superglobals: ['_GET']),
            new Pattern('never', 'Never', 'x', 'y', functions: ['this_function_does_not_exist']),
        ]);

        $scan = $scanner->scan($project);

        self::assertSame(4, $scan->scannedFiles);
        self::assertSame(0, $scan->unparsableFiles);
        self::assertSame(['db', 'super'], array_map(static fn (PatternUsage $usage): string => $usage->pattern->id, $scan->usages));
        self::assertGreaterThanOrEqual(2, $scan->usages[0]->occurrences);
        self::assertSame(['src/Controller/UserController.php'], array_keys($scan->usages[0]->files));
    }

    public function testCountsUnparsableFilesAndHonoursExcludes(): void
    {
        $root = $this->tempProject([
            'a.php' => "<?php\nfoo(); foo(); \$_GET['x'];\n",
            'b.inc' => "<?php\nfoo();\n",
            'broken.php' => "<?php\nfoo(); function (\n",
            'skip/c.php' => "<?php\nfoo();\n",
            'notes.txt' => 'foo();',
        ]);
        $project = Factory::project(root: $root, sourceDirs: [$root], excludeDirs: [$root . '/skip']);
        $scanner = new PatternScanner([
            new Pattern('b-second', 'B', 'c', 'r', superglobals: ['_GET']),
            new Pattern('a-first', 'A', 'c', 'r', functions: ['foo']),
            new Pattern('a-tie', 'T', 'c', 'r', superglobals: ['_GET']),
        ]);

        $scan = $scanner->scan($project);

        self::assertSame(3, $scan->scannedFiles);
        self::assertSame(1, $scan->unparsableFiles);
        self::assertCount(3, $scan->usages);

        [$first, $second, $third] = $scan->usages;
        self::assertSame('a-first', $first->pattern->id);
        self::assertSame(3, $first->occurrences);
        self::assertSame([
            'a.php' => 2,
            'b.inc' => 1,
        ], $first->files);
        self::assertSame('a-tie', $second->pattern->id, 'equal counts are ordered by id');
        self::assertSame('b-second', $third->pattern->id);
    }

    public function testProjectWithoutPatternsFindsNothing(): void
    {
        $root = $this->tempProject([
            'a.php' => '<?php foo();',
        ]);

        $scan = new PatternScanner([])->scan(Factory::project(root: $root, sourceDirs: [$root]));

        self::assertSame(1, $scan->scannedFiles);
        self::assertSame([], $scan->usages);
    }
}
