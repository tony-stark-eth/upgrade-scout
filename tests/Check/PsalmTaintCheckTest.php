<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Check;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Check\PsalmTaintCheck;
use UpgradeScout\Process\ProcessResult;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;
use UpgradeScout\Support\ArrayReader;
use UpgradeScout\Support\Counter;
use UpgradeScout\Tests\Support\Factory;
use UpgradeScout\Tests\Support\FakeCommandRunner;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(PsalmTaintCheck::class)]
#[UsesClass(CheckResult::class)]
#[UsesClass(CheckStatus::class)]
#[UsesClass(Table::class)]
#[UsesClass(Counter::class)]
#[UsesClass(ArrayReader::class)]
#[UsesClass(ProcessResult::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(ScanContext::class)]
#[UsesClass(Factory::class)]
#[UsesClass(FakeCommandRunner::class)]
final class PsalmTaintCheckTest extends TestCase
{
    use TempDirectories;

    public function testName(): void
    {
        self::assertSame('psalm-taint', new PsalmTaintCheck(new FakeCommandRunner())->name());
    }

    public function testSkippedWithoutInstalledVendor(): void
    {
        $runner = new FakeCommandRunner();
        $root = $this->tempProject([
            'vendor/composer/installed.json' => '{}',
        ]);
        $context = Factory::context(Factory::project(root: $root), $this->tempDir());

        $result = new PsalmTaintCheck($runner)->run($context);

        self::assertSame(CheckStatus::Skipped, $result->status);
        self::assertSame([], $runner->calls());
    }

    public function testReportsTaintedFlowsFromRealToolOutput(): void
    {
        $root = $this->projectWithVendor();
        $dir = $this->tempDir();
        $runner = new FakeCommandRunner([FakeCommandRunner::ok(Factory::fixture('psalm-taint.json'))]);
        $context = Factory::context(Factory::project(root: $root), $dir);

        $result = new PsalmTaintCheck($runner)->run($context);

        self::assertSame(CheckStatus::Ok, $result->status);
        self::assertSame('3 tainted data flows of 3 types.', $result->summary);
        self::assertSame([
            'tainted_flows' => 3,
            'taint_types' => 3,
        ], $result->metrics);
        self::assertSame(['TaintedHtml', 1], $result->tables[0]->rows[0]);
        self::assertCount(3, $result->tables[1]->rows);
        self::assertSame('TaintedHtml', $result->tables[1]->rows[0][0]);
        self::assertSame('src/Controller/UserController.php:43', $result->tables[1]->rows[0][1]);
        self::assertCount(1, $result->hints);
        self::assertStringContainsString('3 dangerous sinks (TaintedHtml, TaintedShell, TaintedTextWithQuotes)', $result->hints[0]);
        self::assertFileExists($dir . '/raw/psalm-taint.json');
        self::assertSame($root, $runner->calls()[0]['workingDirectory']);
        self::assertContains('--taint-analysis', $runner->calls()[0]['command']);
        self::assertContains('--root=' . $root, $runner->calls()[0]['command']);
    }

    public function testIssuesThatAreNotTaintsAreIgnored(): void
    {
        $json = '[{"type": "UndefinedClass", "file_name": "a.php", "line_from": 1, "message": "x"},'
            . '{"type": "TaintedSql", "file_name": "b.php", "line_from": 3, "message": "sql"}]';
        $context = Factory::context(Factory::project(root: $this->projectWithVendor()), $this->tempDir());

        $result = new PsalmTaintCheck(new FakeCommandRunner([FakeCommandRunner::ok("Scanning files...\n" . $json)]))->run($context);

        self::assertSame('1 tainted data flows of 1 types.', $result->summary);
        self::assertSame([['TaintedSql', 'b.php:3', 'sql']], $result->tables[1]->rows);
    }

    public function testNoFindings(): void
    {
        $context = Factory::context(Factory::project(root: $this->projectWithVendor()), $this->tempDir());

        $result = new PsalmTaintCheck(new FakeCommandRunner([FakeCommandRunner::ok('[]')]))->run($context);

        self::assertSame(CheckStatus::Ok, $result->status);
        self::assertSame('0 tainted data flows of 0 types.', $result->summary);
        self::assertSame([], $result->hints);
    }

    public function testNoOutputFails(): void
    {
        $context = Factory::context(Factory::project(root: $this->projectWithVendor()), $this->tempDir());

        $result = new PsalmTaintCheck(new FakeCommandRunner([new ProcessResult(1, 'oops', 'fatal')]))->run($context);

        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertSame('Psalm produced no result: fatal', $result->summary);
    }

    public function testTimeoutFailsEvenWithPartialOutput(): void
    {
        $context = Factory::context(Factory::project(root: $this->projectWithVendor()), $this->tempDir());

        $result = new PsalmTaintCheck(new FakeCommandRunner([new ProcessResult(124, '[]', '', true)]))->run($context);

        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertSame('Psalm produced no result: timed out', $result->summary);
    }

    public function testGeneratedConfigEscapesPaths(): void
    {
        $root = $this->projectWithVendor();
        $dir = $this->tempDir();
        $project = Factory::project(root: $root, sourceDirs: [$root . '/a&b'], excludeDirs: [$root . '/gen']);

        new PsalmTaintCheck(new FakeCommandRunner([FakeCommandRunner::ok('[]')]))->run(Factory::context($project, $dir));

        $config = (string) file_get_contents($dir . '/work/psalm.xml');
        self::assertStringContainsString('<directory name="' . $root . '/a&amp;b" />', $config);
        self::assertStringContainsString('<directory name="' . $root . '/vendor" />', $config);
        self::assertStringContainsString('<directory name="' . $root . '/gen" />', $config);
        self::assertStringContainsString('cacheDirectory="' . $dir . '/work/psalm-cache"', $config);
        self::assertNotFalse(simplexml_load_string($config), 'the generated config is well-formed XML');
    }

    private function projectWithVendor(): string
    {
        return $this->tempProject([
            'vendor/autoload.php' => '<?php',
        ]);
    }
}
