<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Scan;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Tool;
use UpgradeScout\Tests\Support\Factory;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(ScanContext::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(Tool::class)]
#[UsesClass(Factory::class)]
final class ScanContextTest extends TestCase
{
    use TempDirectories;

    public function testPaths(): void
    {
        $context = Factory::context(Factory::project(), $this->tempDir());

        self::assertSame('/tools/phpstan/vendor/bin/phpstan', $context->bin(Tool::PhpStan));
        self::assertSame(
            '/tools/dependency-analyser/vendor/bin/composer-dependency-analyser',
            $context->bin(Tool::DependencyAnalyser),
        );
        self::assertSame('/tools/phpstan/vendor/phpstan/rules.neon', $context->toolFile(Tool::PhpStan, 'phpstan/rules.neon'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function targets(): iterable
    {
        yield 'minor' => ['8.5', 80500];
        yield 'with patch' => ['8.4.2', 80400];
        yield 'major only' => ['9', 90000];
    }

    #[DataProvider('targets')]
    public function testTargetPhpId(string $target, int $expected): void
    {
        $context = Factory::context(Factory::project(), $this->tempDir(), targetPhp: $target);

        self::assertSame($expected, $context->targetPhpId());
    }

    public function testSaveRawAndWriteWorkFile(): void
    {
        $dir = $this->tempDir();
        $context = Factory::context(Factory::project(), $dir);

        $context->saveRaw('out.json', '{}');
        $path = $context->writeWorkFile('config.neon', 'level: 0');

        self::assertSame('{}', file_get_contents($dir . '/raw/out.json'));
        self::assertSame($dir . '/work/config.neon', $path);
        self::assertSame('level: 0', file_get_contents($path));
    }
}
