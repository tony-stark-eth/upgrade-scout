<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Console;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use UpgradeScout\Check\DependencyCheck;
use UpgradeScout\Check\InventoryCheck;
use UpgradeScout\Check\LifecycleCheck;
use UpgradeScout\Check\PatternCheck;
use UpgradeScout\Check\PhpStanCheck;
use UpgradeScout\Check\PsalmTaintCheck;
use UpgradeScout\Check\RectorCheck;
use UpgradeScout\Console\Options;
use UpgradeScout\Console\ScanCommand;
use UpgradeScout\Pattern\LanguageConstruct;
use UpgradeScout\Pattern\Pattern;
use UpgradeScout\Pattern\PatternMatcher;
use UpgradeScout\Pattern\PatternScan;
use UpgradeScout\Pattern\PatternScanner;
use UpgradeScout\Pattern\PatternUsage;
use UpgradeScout\Pattern\PatternVisitor;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Project\ProjectInspector;
use UpgradeScout\Report\MarkdownReport;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Scanner;
use UpgradeScout\Scan\ScannerFactory;
use UpgradeScout\Scan\ScanResult;
use UpgradeScout\Scan\Table;
use UpgradeScout\Support\ArrayReader;
use UpgradeScout\Support\Counter;
use UpgradeScout\Tests\Support\FakeCommandRunner;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(ScanCommand::class)]
#[UsesClass(Options::class)]
#[UsesClass(Scanner::class)]
#[UsesClass(ScannerFactory::class)]
#[UsesClass(ScanResult::class)]
#[UsesClass(ScanContext::class)]
#[UsesClass(CheckResult::class)]
#[UsesClass(CheckStatus::class)]
#[UsesClass(Table::class)]
#[UsesClass(MarkdownReport::class)]
#[UsesClass(ProjectInspector::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(InventoryCheck::class)]
#[UsesClass(LifecycleCheck::class)]
#[UsesClass(PatternCheck::class)]
#[UsesClass(DependencyCheck::class)]
#[UsesClass(PhpStanCheck::class)]
#[UsesClass(RectorCheck::class)]
#[UsesClass(PsalmTaintCheck::class)]
#[UsesClass(PatternScanner::class)]
#[UsesClass(PatternScan::class)]
#[UsesClass(PatternUsage::class)]
#[UsesClass(PatternMatcher::class)]
#[UsesClass(PatternVisitor::class)]
#[UsesClass(Pattern::class)]
#[UsesClass(LanguageConstruct::class)]
#[UsesClass(ArrayReader::class)]
#[UsesClass(Counter::class)]
#[UsesClass(FakeCommandRunner::class)]
final class ScanCommandTest extends TestCase
{
    use TempDirectories;

    public function testScansTheFixtureWithTheToolFreeChecksAndWritesTheReports(): void
    {
        $out = $this->tempDir() . '/out';
        $tester = $this->tester();

        $status = $tester->execute([
            'project' => $this->fixture(),
            '--output' => $out,
            '--work-dir' => $this->tempDir(),
            '--only' => 'inventory, lifecycle,patterns',
            '--target-php' => '8.4',
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('Report written to ' . $out . '/report.md', $tester->getDisplay());
        $markdown = (string) file_get_contents($out . '/report.md');
        self::assertStringContainsString('# Upgrade report: acme/legacy-app', $markdown);
        self::assertStringContainsString('upgrade target PHP 8.4', $markdown);

        $json = json_decode((string) file_get_contents($out . '/report.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        self::assertSame('acme/legacy-app', $json['project']);
        self::assertIsArray($json['checks']);
        self::assertCount(3, $json['checks']);
        self::assertDirectoryExists($out . '/raw');
    }

    public function testUsesTheDefaultTargetPhpAndWorkDirectory(): void
    {
        $out = $this->tempDir();
        $tester = $this->tester();

        $status = $tester->execute([
            'project' => $this->fixture(),
            '--output' => $out,
            '--only' => 'lifecycle',
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertMatchesRegularExpression('/upgrade target PHP \d+\.\d+\./', (string) file_get_contents($out . '/report.md'));
    }

    public function testRejectsAProjectWithoutComposerJson(): void
    {
        $tester = $this->tester();

        $status = $tester->execute([
            'project' => $this->tempDir(),
            '--output' => $this->tempDir(),
        ]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('composer.json', $tester->getDisplay());
    }

    public function testRejectsUnknownChecks(): void
    {
        $tester = $this->tester();

        $status = $tester->execute([
            'project' => $this->fixture(),
            '--output' => $this->tempDir(),
            '--only' => 'inventory,nonsense',
        ]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('Unknown checks: nonsense.', $tester->getDisplay());
    }

    private function fixture(): string
    {
        return __DIR__ . '/../Fixtures/legacy-app';
    }

    private function tester(): CommandTester
    {
        $appDir = dirname(__DIR__, 2);

        return new CommandTester(new ScanCommand(
            ScannerFactory::create($appDir, new FakeCommandRunner()),
            new ProjectInspector(),
            new MarkdownReport(),
            $appDir,
        ));
    }
}
