<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Check;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Check\DependencyCheck;
use UpgradeScout\Process\ProcessResult;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;
use UpgradeScout\Support\Counter;
use UpgradeScout\Tests\Support\Factory;
use UpgradeScout\Tests\Support\FakeCommandRunner;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(DependencyCheck::class)]
#[UsesClass(CheckResult::class)]
#[UsesClass(CheckStatus::class)]
#[UsesClass(Table::class)]
#[UsesClass(Counter::class)]
#[UsesClass(ProcessResult::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(ScanContext::class)]
#[UsesClass(Factory::class)]
#[UsesClass(FakeCommandRunner::class)]
final class DependencyCheckTest extends TestCase
{
    use TempDirectories;

    public function testName(): void
    {
        self::assertSame('dependencies', new DependencyCheck(new FakeCommandRunner())->name());
    }

    public function testSkippedWithoutVendor(): void
    {
        $runner = new FakeCommandRunner();
        $context = Factory::context(Factory::project(hasVendor: false), $this->tempDir());

        $result = new DependencyCheck($runner)->run($context);

        self::assertSame(CheckStatus::Skipped, $result->status);
        self::assertSame([], $runner->calls());
    }

    public function testReportsShadowAndUnusedDependencies(): void
    {
        $dir = $this->tempDir();
        $runner = new FakeCommandRunner([FakeCommandRunner::ok(Factory::fixture('composer-dependency-analyser.xml'))]);
        $context = Factory::context(Factory::project(), $dir);

        $result = new DependencyCheck($runner)->run($context);

        self::assertSame(CheckStatus::Ok, $result->status);
        self::assertSame('2 dependency issues: 1 shadow dependencies, 1 unused dependencies.', $result->summary);
        self::assertSame([
            'issues' => 2,
            'shadow_dependencies' => 1,
            'unused_dependencies' => 1,
        ], $result->metrics);
        self::assertCount(2, $result->hints);
        self::assertSame(
            ['shadow dependencies', 'symfony/mime', 'Symfony\Component\Mime\Address src/Controller/UserController.php:35'],
            $result->tables[0]->rows[0],
        );
        self::assertSame(['unused dependencies', 'symfony/yaml', ''], $result->tables[0]->rows[1]);
        self::assertFileExists($dir . '/raw/composer-dependency-analyser.xml');
        self::assertSame(60, $runner->calls()[0]['timeoutSeconds']);
        self::assertContains('/project/composer.json', $runner->calls()[0]['command']);
        self::assertSame('/tools/dependency-analyser/vendor/bin/composer-dependency-analyser', $runner->calls()[0]['command'][0]);
    }

    public function testOnlyUnusedDependenciesGiveOnlyTheUnusedHint(): void
    {
        $xml = '<testsuites><testsuite name="unused dependencies"><testcase name="a/b"/></testsuite></testsuites>';
        $context = Factory::context(Factory::project(), $this->tempDir());

        $result = new DependencyCheck(new FakeCommandRunner([FakeCommandRunner::ok($xml)]))->run($context);

        self::assertCount(1, $result->hints);
        self::assertStringContainsString('not used', $result->hints[0]);
    }

    public function testNoIssues(): void
    {
        $context = Factory::context(Factory::project(), $this->tempDir());

        $result = new DependencyCheck(new FakeCommandRunner([FakeCommandRunner::ok('<testsuites></testsuites>')]))->run($context);

        self::assertSame(CheckStatus::Ok, $result->status);
        self::assertSame('Declared and used dependencies match.', $result->summary);
        self::assertSame([], $result->hints);
        self::assertSame([
            'issues' => 0,
        ], $result->metrics);
    }

    public function testUnparsableOutputFailsWithTheErrorOutput(): void
    {
        $context = Factory::context(Factory::project(), $this->tempDir());
        $runner = new FakeCommandRunner([new ProcessResult(255, 'garbage', 'it broke')]);

        $result = new DependencyCheck($runner)->run($context);

        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertSame('The dependency analyser produced no result: it broke', $result->summary);
    }

    public function testTimeoutFails(): void
    {
        $context = Factory::context(Factory::project(), $this->tempDir());
        $runner = new FakeCommandRunner([new ProcessResult(124, '', '', true)]);

        $result = new DependencyCheck($runner)->run($context);

        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertStringEndsWith('timed out', $result->summary);
    }
}
