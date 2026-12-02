<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Console;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use UpgradeScout\Console\InitCommand;
use UpgradeScout\Console\Options;
use UpgradeScout\Kit\KitGenerator;
use UpgradeScout\Kit\KitOptions;
use UpgradeScout\Pattern\LanguageConstruct;
use UpgradeScout\Pattern\Pattern;
use UpgradeScout\Pattern\PatternMatcher;
use UpgradeScout\Pattern\PatternScan;
use UpgradeScout\Pattern\PatternScanner;
use UpgradeScout\Pattern\PatternUsage;
use UpgradeScout\Pattern\PatternVisitor;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Project\ProjectInspector;
use UpgradeScout\Scan\ScannerFactory;
use UpgradeScout\Support\ArrayReader;
use UpgradeScout\Support\Counter;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(InitCommand::class)]
#[UsesClass(Options::class)]
#[UsesClass(KitGenerator::class)]
#[UsesClass(KitOptions::class)]
#[UsesClass(PatternScanner::class)]
#[UsesClass(PatternScan::class)]
#[UsesClass(PatternUsage::class)]
#[UsesClass(PatternMatcher::class)]
#[UsesClass(PatternVisitor::class)]
#[UsesClass(Pattern::class)]
#[UsesClass(LanguageConstruct::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(ProjectInspector::class)]
#[UsesClass(ScannerFactory::class)]
#[UsesClass(ArrayReader::class)]
#[UsesClass(Counter::class)]
final class InitCommandTest extends TestCase
{
    use TempDirectories;

    public function testWritesTheKitForTheFixtureProject(): void
    {
        $out = $this->tempDir() . '/kit';
        $tester = $this->tester();

        $status = $tester->execute([
            'project' => $this->fixture(),
            '--output' => $out,
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('Kit written to ' . $out, $tester->getDisplay());
        self::assertStringContainsString('Acme', $tester->getDisplay());
        self::assertFileExists($out . '/KIT.md');
        self::assertFileExists($out . '/docs/strangler-candidates.md');
        self::assertStringContainsString('src' . date('Y'), (string) file_get_contents($out . '/phpstan.neon'));
    }

    public function testExplicitOptionsOverrideTheDefaults(): void
    {
        $out = $this->tempDir() . '/kit';
        $tester = $this->tester();

        $status = $tester->execute([
            'project' => $this->fixture(),
            '--output' => $out . '/',
            '--legacy-dir' => '/src/',
            '--new-dir' => 'src/fresh',
            '--namespace' => '\\Shop\\',
            '--legacy-level' => '3',
            '--max-files' => '0',
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('src/fresh (PHPStan max, no baseline)', $tester->getDisplay());
        self::assertStringContainsString('src (PHPStan level 3 with baseline)', $tester->getDisplay());
        self::assertStringContainsString('1 changed files', $tester->getDisplay());
        self::assertStringContainsString('Shop', $tester->getDisplay());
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

    public function testRejectsAMissingLegacyDirectory(): void
    {
        $tester = $this->tester();

        $status = $tester->execute([
            'project' => $this->fixture(),
            '--output' => $this->tempDir(),
            '--legacy-dir' => 'does-not-exist',
        ]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('--legacy-dir', $tester->getDisplay());
    }

    public function testFallsBackToTheFirstSourceDirectoryWithoutPsr4(): void
    {
        $root = $this->tempProject([
            'composer.json' => '{"name": "a/b"}',
            'lib/Foo.php' => '<?php echo 1;',
        ]);
        $out = $this->tempDir() . '/kit';
        $tester = $this->tester();

        $status = $tester->execute([
            'project' => $root,
            '--output' => $out,
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('lib (PHPStan level 5 with baseline)', $tester->getDisplay());
        self::assertStringContainsString('App', $tester->getDisplay());
    }

    public function testWholeProjectRootAsSourceNeedsAnExplicitLegacyDirectory(): void
    {
        $root = $this->tempProject([
            'composer.json' => '{"name": "a/b"}',
            'index.php' => '<?php echo 1;',
        ]);
        $tester = $this->tester();

        $status = $tester->execute([
            'project' => $root,
            '--output' => $this->tempDir(),
        ]);

        self::assertSame(Command::INVALID, $status);
    }

    private function fixture(): string
    {
        return __DIR__ . '/../Fixtures/legacy-app';
    }

    private function tester(): CommandTester
    {
        $appDir = dirname(__DIR__, 2);

        return new CommandTester(new InitCommand(
            new ProjectInspector(),
            new PatternScanner(ScannerFactory::patterns($appDir)),
            new KitGenerator($appDir . '/resources/kit', new Filesystem()),
        ));
    }
}
