<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Process;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Process\ProcessResult;
use UpgradeScout\Process\SymfonyCommandRunner;

#[CoversClass(SymfonyCommandRunner::class)]
#[UsesClass(ProcessResult::class)]
final class SymfonyCommandRunnerTest extends TestCase
{
    public function testCapturesOutputAndExitCode(): void
    {
        $result = new SymfonyCommandRunner()->run(
            [PHP_BINARY, '-r', 'fwrite(STDOUT, "out"); fwrite(STDERR, "err"); exit(3);'],
            sys_get_temp_dir(),
            30,
        );

        self::assertSame(3, $result->exitCode);
        self::assertSame('out', $result->stdout);
        self::assertSame('err', $result->stderr);
        self::assertFalse($result->timedOut);
    }

    public function testTimeoutIsReported(): void
    {
        $result = new SymfonyCommandRunner()->run([PHP_BINARY, '-r', 'sleep(10);'], sys_get_temp_dir(), 1);

        self::assertTrue($result->timedOut);
        self::assertSame(124, $result->exitCode);
    }
}
