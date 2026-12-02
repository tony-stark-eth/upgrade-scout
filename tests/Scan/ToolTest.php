<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Scan;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Scan\Tool;

#[CoversClass(Tool::class)]
final class ToolTest extends TestCase
{
    public function testDependencyAnalyserHasItsOwnBinaryName(): void
    {
        self::assertSame('composer-dependency-analyser', Tool::DependencyAnalyser->binary());
    }

    public function testOtherToolsUseTheirNameAsBinary(): void
    {
        self::assertSame('phpstan', Tool::PhpStan->binary());
        self::assertSame('rector', Tool::Rector->binary());
        self::assertSame('psalm', Tool::Psalm->binary());
    }
}
