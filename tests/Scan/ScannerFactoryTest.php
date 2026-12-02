<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Scan;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Check\DependencyCheck;
use UpgradeScout\Check\InventoryCheck;
use UpgradeScout\Check\LifecycleCheck;
use UpgradeScout\Check\PatternCheck;
use UpgradeScout\Check\PhpStanCheck;
use UpgradeScout\Check\PsalmTaintCheck;
use UpgradeScout\Check\RectorCheck;
use UpgradeScout\Pattern\LanguageConstruct;
use UpgradeScout\Pattern\Pattern;
use UpgradeScout\Pattern\PatternScanner;
use UpgradeScout\Scan\Scanner;
use UpgradeScout\Scan\ScannerFactory;
use UpgradeScout\Tests\Support\FakeCommandRunner;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(ScannerFactory::class)]
#[UsesClass(Scanner::class)]
#[UsesClass(InventoryCheck::class)]
#[UsesClass(LifecycleCheck::class)]
#[UsesClass(PatternCheck::class)]
#[UsesClass(DependencyCheck::class)]
#[UsesClass(PhpStanCheck::class)]
#[UsesClass(RectorCheck::class)]
#[UsesClass(PsalmTaintCheck::class)]
#[UsesClass(PatternScanner::class)]
#[UsesClass(Pattern::class)]
#[UsesClass(LanguageConstruct::class)]
#[UsesClass(FakeCommandRunner::class)]
final class ScannerFactoryTest extends TestCase
{
    use TempDirectories;

    public function testCreatesAllSevenChecks(): void
    {
        $scanner = ScannerFactory::create(dirname(__DIR__, 2), new FakeCommandRunner());

        self::assertSame(
            ['inventory', 'lifecycle', 'patterns', 'dependencies', 'phpstan', 'rector', 'psalm-taint'],
            $scanner->checkNames(),
        );
    }

    public function testShippedPatternCatalogueIsValid(): void
    {
        $patterns = ScannerFactory::patterns(dirname(__DIR__, 2));

        self::assertNotSame([], $patterns);
        $ids = array_map(static fn (Pattern $pattern): string => $pattern->id, $patterns);
        self::assertSame($ids, array_values(array_unique($ids)), 'pattern ids must be unique');
    }

    public function testPatternsThatAreNotPatternsAreDropped(): void
    {
        $appDir = $this->tempProject([
            'resources/patterns.php' => "<?php\nreturn [new \\UpgradeScout\\Pattern\\Pattern('a', 't', 'c', 'r'), 'junk', 5];\n",
        ]);

        $patterns = ScannerFactory::patterns($appDir);

        self::assertCount(1, $patterns);
        self::assertSame('a', $patterns[0]->id);
    }

    public function testCatalogueThatIsNoArrayIsIgnored(): void
    {
        $appDir = $this->tempProject([
            'resources/patterns.php' => "<?php\nreturn 'nope';\n",
        ]);

        self::assertSame([], ScannerFactory::patterns($appDir));
    }
}
