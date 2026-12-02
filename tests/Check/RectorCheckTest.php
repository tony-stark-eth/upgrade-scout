<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Check;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Check\RectorCheck;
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

#[CoversClass(RectorCheck::class)]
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
final class RectorCheckTest extends TestCase
{
    use TempDirectories;

    public function testName(): void
    {
        self::assertSame('rector', new RectorCheck(new FakeCommandRunner())->name());
    }

    public function testSummarisesTheDryRunOfRealToolOutput(): void
    {
        $dir = $this->tempDir();
        $runner = new FakeCommandRunner([FakeCommandRunner::ok("Some warning first\n" . Factory::fixture('rector.json'))]);
        $context = Factory::context(Factory::project(), $dir);

        $result = new RectorCheck($runner)->run($context);

        self::assertSame(CheckStatus::Ok, $result->status);
        self::assertSame(
            [
                'changed_files' => 4,
                'rule_applications' => 14,
                'distinct_rules' => 9,
                'unprocessable_files' => 0,
            ],
            $result->metrics,
        );
        self::assertSame(
            '4 files would change towards PHP 8.5 through 14 rule applications. 0 files could not be processed.',
            $result->summary,
        );
        self::assertCount(1, $result->hints);
        self::assertStringContainsString('rewrite 4 files towards PHP 8.5', $result->hints[0]);
        self::assertSame(['ClassPropertyAssignToConstructorPromotionRector', 3], $result->tables[0]->rows[0]);
        self::assertCount(9, $result->tables[0]->rows);
        self::assertFileExists($dir . '/raw/rector.json');
        self::assertContains('--dry-run', $runner->calls()[0]['command']);
        self::assertSame($dir . '/work', $runner->calls()[0]['workingDirectory']);
    }

    public function testNothingToChange(): void
    {
        $json = '{"totals": {"changed_files": 0, "errors": 2}, "file_diffs": [{"file": "a.php", "applied_rectors": []}]}';
        $context = Factory::context(Factory::project(), $this->tempDir());

        $result = new RectorCheck(new FakeCommandRunner([FakeCommandRunner::ok($json)]))->run($context);

        self::assertSame([], $result->hints);
        self::assertSame(2, $result->metrics['unprocessable_files']);
        self::assertSame([], $result->tables[0]->rows);
    }

    public function testRuleWithoutNamespaceKeepsItsName(): void
    {
        $json = '{"totals": {"changed_files": 1, "errors": 0}, "file_diffs": [{"file": "a.php", "applied_rectors": ["PlainRule"]}]}';
        $context = Factory::context(Factory::project(), $this->tempDir());

        $result = new RectorCheck(new FakeCommandRunner([FakeCommandRunner::ok($json)]))->run($context);

        self::assertSame([['PlainRule', 1]], $result->tables[0]->rows);
        self::assertSame([['a.php', 1]], $result->tables[1]->rows);
    }

    public function testFatalErrorsAreReported(): void
    {
        $json = '{"fatal_errors": ["Cannot load", "config"]}';
        $context = Factory::context(Factory::project(), $this->tempDir());

        $result = new RectorCheck(new FakeCommandRunner([FakeCommandRunner::ok($json)]))->run($context);

        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertSame('Rector produced no result: Cannot load config', $result->summary);
    }

    public function testMissingTotalsFallBackToTheErrorOutput(): void
    {
        $context = Factory::context(Factory::project(), $this->tempDir());

        $result = new RectorCheck(new FakeCommandRunner([new ProcessResult(1, '', 'segfault')]))->run($context);

        self::assertSame('Rector produced no result: segfault', $result->summary);
    }

    public function testTimeoutFails(): void
    {
        $context = Factory::context(Factory::project(), $this->tempDir());

        $result = new RectorCheck(new FakeCommandRunner([new ProcessResult(124, '', '', true)]))->run($context);

        self::assertSame('Rector produced no result: timed out', $result->summary);
    }

    public function testGeneratedConfigWithVendor(): void
    {
        $root = $this->tempProject([
            'vendor/.keep' => '',
        ]);
        $dir = $this->tempDir();
        $project = Factory::project(root: $root, sourceDirs: [$root . '/src'], excludeDirs: [$root . '/gen'], hasVendor: true);

        new RectorCheck(new FakeCommandRunner([FakeCommandRunner::ok('{}')]))->run(Factory::context($project, $dir));

        $config = (string) file_get_contents($dir . '/work/rector.php');
        self::assertStringContainsString("chdir('" . $root . "');", $config);
        self::assertStringContainsString("'" . $root . "/src'", $config);
        self::assertStringContainsString("'" . $root . "/gen'", $config);
        self::assertStringContainsString('->withPhpVersion(80500)', $config);
        self::assertStringContainsString('->withComposerBased(twig: true, doctrine: true, phpunit: true, symfony: true)', $config);
        self::assertStringContainsString("'" . $root . "/vendor'", $config);
        self::assertStringContainsString($dir . '/work/rector-cache', $config);
    }

    public function testGeneratedConfigWithoutVendor(): void
    {
        $dir = $this->tempDir();
        $project = Factory::project(root: '/does/not/exist', hasVendor: false);

        new RectorCheck(new FakeCommandRunner([FakeCommandRunner::ok('{}')]))->run(Factory::context($project, $dir));

        $config = (string) file_get_contents($dir . '/work/rector.php');
        self::assertStringNotContainsString('withComposerBased', $config);
        self::assertStringContainsString('->withAutoloadPaths(array (', $config);
    }
}
