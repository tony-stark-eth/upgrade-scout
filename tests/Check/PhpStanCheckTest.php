<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Check;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Check\PhpStanCheck;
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

#[CoversClass(PhpStanCheck::class)]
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
final class PhpStanCheckTest extends TestCase
{
    use TempDirectories;

    public function testName(): void
    {
        self::assertSame('phpstan', new PhpStanCheck(new FakeCommandRunner())->name());
    }

    public function testMeasuresTheLevelLadderFromRealToolOutput(): void
    {
        $dir = $this->tempDir();
        $runner = new FakeCommandRunner([
            FakeCommandRunner::ok(Factory::fixture('phpstan-level-0.json')),
            FakeCommandRunner::ok(Factory::fixture('phpstan-level-5.json')),
            FakeCommandRunner::ok(Factory::fixture('phpstan-level-max.json')),
        ]);
        $context = Factory::context(Factory::project(), $dir);

        $result = new PhpStanCheck($runner)->run($context);

        self::assertSame(CheckStatus::Ok, $result->status);
        self::assertSame(
            [
                'errors_lowest_level' => 0,
                'errors_highest_level' => 51,
                'deprecated_usages' => 3,
                'dead_code_candidates' => 12,
            ],
            $result->metrics,
        );
        self::assertSame(
            'Level 0: 0 errors. Level max: 51 errors. 3 deprecated usages, 12 dead-code candidates.',
            $result->summary,
        );
        self::assertSame([['0', 0, 0, 0], ['5', 2, 2, 0], ['max', 51, 4, 0]], $result->tables[0]->rows);
        self::assertSame('Most frequent error types at level max', $result->tables[1]->title);
        self::assertSame(['missingType.return', 13], $result->tables[1]->rows[0]);
        self::assertSame('Deprecated usages', $result->tables[3]->title);
        self::assertSame(['function.deprecated', 2], $result->tables[3]->rows[0]);
        self::assertCount(1, $result->hints, 'only the deprecation hint: level 0 has no errors');
        self::assertFileExists($dir . '/raw/phpstan-level-0.json');
        self::assertFileExists($dir . '/raw/phpstan-level-max.json');
        self::assertCount(3, $runner->calls());
        self::assertContains('--error-format=json', $runner->calls()[0]['command']);
        self::assertContains('--configuration=' . $dir . '/work/phpstan-5.neon', $runner->calls()[1]['command']);
    }

    public function testErrorsAtTheLowestLevelGiveAHintAndTopFiles(): void
    {
        $runner = new FakeCommandRunner([
            FakeCommandRunner::ok('{"files": {"/project/src/A.php": {"messages": [{"message": "m", "identifier": "x.y"}]}}}'),
            FakeCommandRunner::ok(Factory::fixture('phpstan-level-max.json')),
        ]);
        $context = Factory::context(Factory::project(), $this->tempDir(), ['0', 'max']);

        $result = new PhpStanCheck($runner)->run($context);

        self::assertCount(1, $result->hints);
        self::assertStringContainsString('level 0 already reports 1 errors in 1 files', $result->hints[0]);
        self::assertCount(3, $result->tables, 'no deprecation table without deprecations');
        self::assertSame('Files with most errors at level 0', $result->tables[2]->title);
        self::assertCount(1, $result->tables[2]->rows);
    }

    public function testNoDefectHintWhenTheLowestMeasuredLevelIsAbove2(): void
    {
        $runner = new FakeCommandRunner([
            FakeCommandRunner::ok(Factory::fixture('phpstan-level-5.json')),
            FakeCommandRunner::ok(Factory::fixture('phpstan-level-max.json')),
        ]);
        $context = Factory::context(Factory::project(), $this->tempDir(), ['5', 'max']);

        $result = new PhpStanCheck($runner)->run($context);

        self::assertSame(2, $result->metrics['errors_lowest_level']);
        self::assertSame([], $result->hints);
    }

    public function testToolErrorsAndMissingIdentifiersAreCounted(): void
    {
        $json = '{"files": {"/project/src/A.php": {"messages": [{"message": "m"}]}}, "errors": ["could not parse"]}';
        $context = Factory::context(Factory::project(), $this->tempDir(), ['3']);

        $result = new PhpStanCheck(new FakeCommandRunner([FakeCommandRunner::ok($json)]))->run($context);

        self::assertSame([['3', 1, 1, 1]], $result->tables[0]->rows);
        self::assertSame([['unknown', 1]], $result->tables[1]->rows);
        self::assertSame([['src/A.php', 1]], $result->tables[2]->rows);
    }

    public function testFailedRunsMakeTheCheckFailedButKeepTheLadder(): void
    {
        $runner = new FakeCommandRunner([
            FakeCommandRunner::ok(Factory::fixture('phpstan-level-0.json')),
            new ProcessResult(1, '', 'crashed hard'),
            new ProcessResult(124, '', '', true),
        ]);
        $context = Factory::context(Factory::project(), $this->tempDir());

        $result = new PhpStanCheck($runner)->run($context);

        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertStringContainsString('Failed runs: Level 5: crashed hard | Level max: timed out', $result->summary);
        self::assertCount(1, $result->tables[0]->rows);
    }

    public function testNoResultAtAllFails(): void
    {
        $runner = new FakeCommandRunner([new ProcessResult(1, 'not json', 'broken'), new ProcessResult(1, '', '')]);
        $context = Factory::context(Factory::project(), $this->tempDir(), ['0', '5']);

        $result = new PhpStanCheck($runner)->run($context);

        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertSame('PHPStan produced no result. Level 0: broken | Level 5: ', $result->summary);
        self::assertSame([], $result->tables);
    }

    public function testConfigOfTheFirstRunIncludesTheExtraRulesAndTheProjectSettings(): void
    {
        $root = $this->tempProject([
            'vendor/.keep' => '',
        ]);
        $dir = $this->tempDir();
        $project = Factory::project(
            root: $root,
            phpVersion: '7.2',
            sourceDirs: [$root . "/it's"],
            excludeDirs: [$root . '/generated'],
        );
        $runner = new FakeCommandRunner([FakeCommandRunner::ok('{"files": {}}'), FakeCommandRunner::ok('{"files": {}}')]);

        new PhpStanCheck($runner)->run(Factory::context($project, $dir, ['0', '5']));

        $first = (string) file_get_contents($dir . '/work/phpstan-0.neon');
        $second = (string) file_get_contents($dir . '/work/phpstan-5.neon');

        self::assertStringContainsString("includes:\n    - '/tools/phpstan/vendor/phpstan/phpstan-deprecation-rules/rules.neon'", $first);
        self::assertStringContainsString("'/tools/phpstan/vendor/shipmonk/dead-code-detector/rules.neon'", $first);
        self::assertStringContainsString('level: 0', $first);
        self::assertStringContainsString('phpVersion: 70200', $first);
        self::assertStringContainsString("- '" . $root . "/it''s'", $first);
        self::assertStringContainsString("excludePaths:\n        analyse:\n            - '" . $root . "/generated'", $first);
        self::assertStringContainsString("scanDirectories:\n        - '" . $root . "/vendor'", $first);
        self::assertStringContainsString("composerAutoloaderProjectPaths:\n        - '" . $root . "'", $first);
        self::assertStringNotContainsString('includes:', $second);
        self::assertStringContainsString('level: 5', $second);
    }

    public function testConfigWithoutOptionalSettings(): void
    {
        $dir = $this->tempDir();
        $project = Factory::project(root: '/does/not/exist', phpVersion: null);

        new PhpStanCheck(new FakeCommandRunner([FakeCommandRunner::ok('{"files": {}}')]))->run(Factory::context($project, $dir, ['0']));

        $config = (string) file_get_contents($dir . '/work/phpstan-0.neon');
        self::assertStringNotContainsString('phpVersion', $config);
        self::assertStringNotContainsString('excludePaths', $config);
        self::assertStringNotContainsString('scanDirectories', $config);
    }
}
